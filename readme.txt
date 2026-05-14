=== 100gérance ===
Contributors: leroyer
Donate link: https://100gerance.com/soutenir
Tags: immobilier, suisse, qr-bill, bail, locataire, propriétaire, régie, swiss
Requires at least: 6.0
Tested up to: 6.5
Requires PHP: 8.0
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

La gestion immobilière sans gérance. Plugin pour les propriétaires suisses qui gèrent eux-mêmes leur(s) bien(s).

== Description ==

**100gérance** est un plugin WordPress libre et gratuit qui permet aux propriétaires suisses de gérer eux-mêmes leur(s) immeuble(s) sans passer par une régie professionnelle.

Couvrant l'ensemble du cycle de gestion locative :

* **Référentiel** : immeubles, biens, locataires, fournisseurs, clés de répartition
* **Baux** : génération de bail libre A4 conforme aux Art. 253 ss CO (17 clauses configurables), téléversement du PDF signé, suivi des avenants
* **Loyers** : QR-factures Swiss QR-bill v2.2 — émission unitaire ou batch sur période
* **Encaissements** : saisie manuelle ou import CAMT 053 (relevé bancaire ISO 20022) avec rapprochement automatique par référence QRR
* **Factures fournisseurs** : imputations multi-lignes, ventilation par clés de répartition
* **Décomptes annuels** : calcul prorata temporis, génération du décompte par locataire, régularisation
* **Tableau de bord financier** : compte d'exploitation, suivi des impayés
* **Lettres-types** : 21 modèles paramétrables conformes au droit suisse (rappels, mises en demeure 257d CO, résiliations, courriers fournisseurs et administration)
* **Sinistres** : dossiers avec pièces jointes, 4 courriers types
* **Export Excel** : feuilles prêtes pour le fiscaliste

= Pourquoi 100gérance ? =

Confier la gestion d'un immeuble à une régie coûte typiquement entre 4 % et 8 % des revenus locatifs annuels. Pour un petit immeuble de 5 lots à 1 200 CHF/mois, cela représente entre 2 880 et 5 760 CHF par an.

100gérance = sans gérance. Un bon outil vaut mieux qu'une mauvaise régie.

= Compatibilité bancaire =

Le QR Code généré respecte la spécification Swiss QR-bill v2.2 publiée par SIX. Compatible avec toutes les banques suisses (Postfinance, UBS, Raiffeisen, BCN, banques cantonales).

== Installation ==

1. Téléversez le ZIP via **Extensions → Ajouter → Téléverser une extension**
2. Activez le plugin
3. Allez dans **100gérance → Paramètres** pour configurer vos coordonnées de bailleur et votre QR-IBAN
4. Créez votre/vos immeuble(s), les biens, les locataires (personnes), puis les baux
5. Émettez vos premières QR-factures dans **Opérations → Facturer loyers**

= Prérequis =

* WordPress ≥ 6.0
* PHP ≥ 8.0
* Un QR-IBAN suisse (distinct de l'IBAN classique, à demander à votre banque)

== Frequently Asked Questions ==

= Le plugin gère-t-il tous les cantons suisses ? =

Le plugin est conforme au droit suisse fédéral (Code des obligations, LCA, CPC). Cependant, le droit du bail varie selon les cantons, notamment pour les formules officielles de résiliation et de hausse de loyer (Art. 266l al. 2 CO). Ces formules doivent être obtenues auprès de votre canton.

= Le plugin remplace-t-il un conseil juridique ? =

Non. Les modèles de courriers et baux sont des points de départ. En cas de litige ou de doute, consultez un avocat spécialisé en droit immobilier.

= Puis-je utiliser le plugin commercialement ? =

Oui, sous licence GPL v2. Vous pouvez l'utiliser pour gérer plusieurs immeubles, dans un contexte professionnel comme personnel.

= Comment migrer depuis une régie existante ? =

Le plugin permet de saisir manuellement tout l'historique nécessaire (baux actifs, encaissements, factures fournisseurs). Une fonction d'import CAMT 053 facilite le rapprochement bancaire.

= Le plugin envoie-t-il des données quelque part ? =

Non. Toutes vos données restent sur votre WordPress. Aucun appel à un service externe (pas de tracking, pas de télémétrie, pas de mise à jour automatique).

== Screenshots ==

1. Tableau de bord : compte d'exploitation et suivi des impayés
2. Émission batch de QR-factures pour plusieurs locataires sur une période
3. QR-bill généré conformément à la spec Swiss QR-bill v2.2
4. Lettres-types : 21 modèles paramétrables conformes au droit suisse
5. Génération d'un bail libre A4 avec clauses configurables
6. Module sinistres : dossier avec pièces jointes et courriers

== Changelog ==

= 1.0.0 — 2026 =
* Première version publique
* 16 modules fonctionnels livrés
* QR-bill Swiss v2.2 conforme spec SIX
* 21 lettres-types
* Module bail (génération + cycle de vie)
* Module sinistres
* Import CAMT 053
* Export Excel
* Sous licence GPL v2

== Upgrade Notice ==

= 1.0.0 =
Première version publique de 100gérance. Plugin libre et gratuit pour la gestion immobilière par les propriétaires suisses.
