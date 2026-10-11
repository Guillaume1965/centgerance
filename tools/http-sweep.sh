#!/usr/bin/env bash
# Balayage HTTP d'isolation — 100gérance ≥ 1.1.0
#
# Usage : tools/http-sweep.sh <base_url> <login_B> <mdp_B> <marqueur_A> [id_max]
#
#   base_url    : URL du site (ex. http://127.0.0.1:8089)
#   login_B/mdp : un utilisateur membre du compte B UNIQUEMENT
#   marqueur_A  : une chaîne qui n'existe que dans les données du compte A
#                 (nom d'immeuble, nom de locataire…)
#   id_max      : identifiants 1..id_max balayés (défaut 30)
#
# Ouvre, connecté comme B, chaque page /gerance/<page>/<action>/<id> et
# vérifie (1) aucune erreur PHP fatale, (2) le marqueur de A n'apparaît
# jamais. Code de sortie 1 en cas de fuite ou d'erreur 500.
set -u
BASE="${1:?base_url}"; LOGIN="${2:?login}"; PASS="${3:?mdp}"; MARK="${4:?marqueur}"; MAX="${5:-30}"
JAR=$(mktemp)
trap 'rm -f "$JAR"' EXIT

curl -s -c "$JAR" -b "$JAR" -o /dev/null "$BASE/wp-login.php"
curl -s -c "$JAR" -b "$JAR" -o /dev/null -d "log=$LOGIN&pwd=$PASS&wp-submit=Se+connecter&redirect_to=$BASE/gerance/&testcookie=1" "$BASE/wp-login.php"
code=$(curl -s -b "$JAR" -o /dev/null -w "%{http_code}" "$BASE/gerance/")
if [ "$code" != "200" ]; then echo "Connexion échouée ($code)"; exit 2; fi

PAGES="dashboard immeubles biens personnes fournisseurs baux encaissements loyers factures cles postes decomptes lettres sinistres mouvements banque comptabilite export parametres apropos"
ACTIONS="voir modifier detail imprimer scan facture quittance pdf decompte lettre supprimer"
leaks=0; errors=0; n=0
for p in $PAGES; do
  for a in "" $ACTIONS; do
    for id in $(seq 1 "$MAX"); do
      if [ -z "$a" ]; then url="$BASE/gerance/$p/"; [ "$id" -gt 1 ] && continue; else url="$BASE/gerance/$p/$a/$id/"; fi
      n=$((n+1))
      out=$(curl -s -b "$JAR" -w "\n__CODE__%{http_code}" "$url")
      code="${out##*__CODE__}"
      body="${out%__CODE__*}"
      if [ "$code" = "500" ] || echo "$body" | grep -q "Fatal error"; then errors=$((errors+1)); echo "ERREUR $code $url"; fi
      if echo "$body" | grep -q -- "$MARK"; then leaks=$((leaks+1)); echo "FUITE   $url"; fi
    done
  done
done
echo "$n requêtes, $leaks fuite(s), $errors erreur(s)."
[ "$leaks" -eq 0 ] && [ "$errors" -eq 0 ] && exit 0 || exit 1
