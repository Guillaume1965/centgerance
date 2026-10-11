=== 100gérance ===
Contributors: guillaume1965
Donate link: https://100gerance.com/soutenir.html
Tags: immobilier, suisse, qr-bill, locatif, gestion locative
Requires at least: 6.0
Tested up to: 6.7
Requires PHP: 8.0
Stable tag: 1.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Plugin libre de gestion immobilière pour propriétaires suisses : QR-factures de loyer, encaissements CAMT 053, décomptes annuels, lettres-types CO.

== Description ==

**100gérance** est un plugin WordPress libre destiné aux propriétaires fonciers suisses qui souhaitent gérer eux-mêmes leur bien immobilier locatif, sans recourir à une régie professionnelle.

L'outil couvre l'ensemble du cycle de gestion locative conforme au droit suisse, depuis la création du référentiel (immeubles, biens, locataires) jusqu'à l'export Excel pour la déclaration fiscale, en passant par l'émission des QR-factures de loyer, le rapprochement bancaire automatique via les fichiers CAMT 053 des banques, les décomptes annuels de charges avec clés de répartition, les lettres-types conformes au Code des obligations (Art. 257d, 269d, formules cantonales) et la gestion des sinistres.

= Fonctionnalités principales =

* **Référentiel complet** : immeubles, biens, locataires, garants, fournisseurs
* **Baux** : génération de contrats A4 conformes Art. 253 ss CO, avenants, résiliations, téléversement de baux signés externes
* **QR-factures de loyer** : conformes Swiss Payment Standards v2.2, avec référence QRR
* **Document Ordre permanent** : génération d'un document A4 imprimable pour le locataire, avec référence SCOR ISO 11649 stable
* **Encaissements** : import et parsing CAMT 053 (toutes banques suisses), rapprochement automatique par référence
* **Décomptes annuels de charges** : ventilation par clés de répartition (surface, nombre de pièces, libre)
* **Lettres-types** : 21 modèles préchargés conformes au CO (rappels, mises en demeure, résiliations, hausses, baisses, sinistres, fournisseurs)
* **Sinistres** : déclaration, suivi, courriers à l'assurance, pièces jointes
* **Export Excel** : génération de tableaux pour la déclaration fiscale

= Pour qui ? =

Petits propriétaires suisses (1 à quelques immeubles) qui :

* trouvent que les frais de régie (5 à 8 % des loyers) sont disproportionnés par rapport au service rendu
* veulent garder la maîtrise de leur bien et de leurs relations avec les locataires
* sont à l'aise pour suivre un mode d'emploi clair

= Spécificités suisses prises en charge =

* QR-bill v2.2 (Swiss Payment Standards SIX)
* Parsing CAMT 053 (ISO 20022) pour toutes les banques suisses
* Référence QRR (27 chiffres + check digit mod-10 récursif SIX)
* Référence SCOR (ISO 11649 avec checksum mod-97)
* Articles du CO sur le bail à loyer (Art. 253 ss, 257d, 269d, 266c, etc.)
* Formules officielles cantonales pour résiliations et hausses
* Décomptes de charges conformes aux usages suisses

= Données locales et confidentialité =

Toutes les données restent **chez vous**, sur votre serveur WordPress. Aucune connexion à un service externe. Aucun tracking. Aucun modèle commercial caché.

* Pas d'inscription requise
* Pas d'envoi de données vers des serveurs tiers
* Code source intégralement disponible, lisible et modifiable

= External services =

This plugin does not connect to any external service. All data remains on the user's WordPress installation. No telemetry, no tracking, no third-party API calls.

== Installation ==

1. Téléverser le ZIP via **Extensions → Ajouter → Téléverser une extension**
2. Activer le plugin
3. Aller dans **100gérance → Paramètres → Créancier** et renseigner vos coordonnées et IBAN
4. Créer un premier immeuble dans **100gérance → Immeubles**
5. Ajouter les biens (lots) dans cet immeuble
6. Ajouter vos locataires dans **100gérance → Personnes**
7. Créer vos premiers baux

Le mode d'emploi complet est inclus dans le plugin (menu **100gérance → Mode d'emploi**). Une démonstration en ligne est aussi disponible sur https://100gerance.com.

= Prérequis techniques =

* WordPress 6.0 ou supérieur
* PHP 8.0 ou supérieur
* MySQL 5.7+ ou MariaDB 10.3+
* Extension PHP bcmath recommandée (mais non obligatoire, fallback prévu)
* Aucune dépendance externe (pas de Composer, pas de npm, pas de CDN)

== Frequently Asked Questions ==

= Le plugin est-il vraiment gratuit et sans contrepartie ? =

Oui. Distribué sous licence GPL v2, vous pouvez l'utiliser, le modifier et le redistribuer librement. Aucun abonnement, aucun freemium, aucun upsell. Si vous le souhaitez, vous pouvez soutenir le développement par un don volontaire via la page À propos du plugin, mais rien n'y oblige.

= Mes données sont-elles transmises quelque part ? =

Non. Toutes les données sont stockées dans les tables wp_gerance_* de votre propre base de données WordPress. Le plugin ne se connecte à aucun serveur externe. Aucune télémétrie, aucun tracking.

= 100gérance est-il adapté à mon usage si j'ai un seul appartement ? =

Oui, parfaitement. Le plugin est conçu pour les petits propriétaires (1 immeuble = 1 appartement, ou plus). Aucune fonctionnalité n'est verrouillée selon le nombre de biens.

= Mon e-banking PostFinance / UBS / Raiffeisen / BCV / BCN est-il compatible ? =

Oui. Le plugin lit les fichiers CAMT 053 au format ISO 20022, qui est le standard utilisé par toutes les banques suisses depuis 2018. Si votre banque vous permet de télécharger les relevés CAMT 053 depuis votre e-banking, 100gérance pourra les importer.

= Puis-je utiliser 100gérance pour un bail commercial ? =

Oui. Le plugin gère les baux d'habitation comme les baux commerciaux. Les modèles de lettres-types couvrent les deux cas.

= La référence QRR change chaque mois, c'est normal ? =

Oui. La QRR identifie la facture (un mois donné, un bail donné). Pour un paiement permanent qui doit identifier toujours le même bail, utilisez plutôt le document Ordre permanent qui génère une référence SCOR (ISO 11649) stable dans le temps.

= Le plugin fonctionne-t-il en allemand ou italien ? =

L'interface actuelle est en français. Les modèles de lettres-types sont en français. La traduction allemande et italienne est prévue dans une future version si la demande est suffisante.

= Que se passe-t-il si je désinstalle le plugin ? =

Par défaut, vos données sont **préservées** : les tables wp_gerance_* restent en base. Si vous souhaitez les supprimer définitivement, une option dédiée est disponible dans les paramètres avancés.

== Screenshots ==

1. Tableau de bord : vue d'ensemble des biens, baux actifs et impayés du mois
2. Liste des baux avec leur statut
3. Émission d'une QR-facture de loyer
4. Document Ordre permanent généré pour un locataire (référence SCOR ISO 11649)
5. Import CAMT 053 et rapprochement automatique
6. Décompte annuel de charges avec clés de répartition
7. Gestion des sinistres avec suivi assurance
8. Modèles de lettres-types conformes au CO

== Changelog ==

= 1.2.0 =
* Mode démonstration (Réglages → Démo 100gérance, ou constante GERANCE_DEMO_MODE) : tout visiteur de /gerance/ ou de ?demo=auto est connecté sous l'utilisateur dédié « demo » (rôle gerance_demo, sans accès à wp-admin, aucun e-mail émis), bandeau « Mode démonstration », remise à zéro du compte 1 chaque nuit à 4 h (cron gerance_demo_daily_reset, fuseau du site), code d'accès facultatif, bouton « Réinitialiser maintenant »
* Jeu de données de démonstration (includes/demo/fixtures-base.php) : immeuble « Maison de la Gare » (6 lots, 7 locataires, baux, avenant, 2 clés, 10 fournisseurs, ~40 factures imputées, postes Chauffage, 3 exercices, ~120 encaissements, mouvements, créancier QR) ; dates relatives à l'année en cours ; action gerance_demo_after_reset pour les enrichissements (plugin centgerance-demo-parcours)
* Nouveaux points d'accroche : gerance_body_class, gerance_body_top (bandeau), gerance_show_dons (bloc dons du tableau de bord), gerance_demo_signup_url, gerance_demo_exit_url
* Lettres-types : {{caution_montant}} lisait une colonne inexistante (toujours 0.00) — lit désormais garantie_montant ; {{type_sinistre}} affiche le libellé (« Dégât d'eau ») et non le code
* Incompatible avec le mode portail (le mode démo est ignoré si le compagnon SaaS est actif) ; compagnons appariés en 1.2.x
* Aucun changement de schéma (GERANCE_DB_VERSION inchangé)

= 1.1.1 =
* Points d'accroche pour le compagnon 100gérance SaaS 1.1 : filtre gerance_page_file (une page peut être fournie ou remplacée par un autre plugin — login, inscription, mon compte), gerance_public_pages (pages sans authentification), gerance_nav_sections (navigation)
* Quota : Gerance_Tenant::count_immeubles() compte TOUS les immeubles du compte (masquer un immeuble ne libère plus de quota)
* tools/scan-sql.php : tables de plateforme du compagnon (identites, invitations) reconnues comme non cloisonnées
* Aucun changement de schéma (GERANCE_DB_VERSION inchangé)

= 1.1.0 =
* ARCHITECTURE — Modèle multi-comptes (préparation du portail SaaS). Toutes les tables métier portent une colonne compte_id ; nouvelles tables comptes, comptes_membres, comptes_reglages, journal. Une installation existante devient automatiquement le compte 1 : aucune action, aucun changement de comportement, aucune perte
* Cloisonnement dans le cœur (classe Gerance_Tenant) : Gerance_DB filtre chaque lecture, écriture et suppression sur le compte courant ; l'accès à une ligne par identifiant (get_row/update/delete) exige l'appartenance au compte (fermeture IDOR). Les requêtes explicites (baux enrichis, décomptes, compte d'exploitation, récapitulatif des encaissements, export, CAMT, sinistres…) sont toutes cloisonnées ; contrôle statique tools/scan-sql.php
* Réglages (créancier, QR-IBAN, autorité de conciliation, note de report…) stockés PAR COMPTE (table comptes_reglages) — API Gerance_Settings inchangée ; les anciennes options gerance_* sont recopiées dans le compte 1 à la mise à jour. Le QR-bill utilise donc automatiquement le créancier du compte
* Fichiers : arborescence par compte uploads/gerance/c{id}/ ; les fichiers existants sont déplacés dans c1/ et les chemins en base (PDF de baux, avenants, pièces de sinistres) suivent. Accès direct par URL refusé (.htaccess « Require all denied ») : les scans sont servis par le plugin après contrôle du compte
* Modèles de lettres et références de sinistres : unicité par compte (index composites), seed des lettres-types par compte
* Membres et rôles : propriétaire / collaborateur / lecture (la lecture seule bloque toute soumission de formulaire) ; sélecteur de compte dans la barre latérale pour un utilisateur membre de plusieurs comptes ; les administrateurs WordPress deviennent propriétaires du compte 1
* Points d'accroche pour le compagnon SaaS : filtres gerance_saas_mode, gerance_tenant_id, gerance_is_authorized, gerance_before_insert (quotas), actions gerance_after_insert/update/delete, gerance_before_render, gerance_sidebar_compte, gerance_compte_created. Sans compagnon : rien ne change pour l'utilisateur
* Journal (table journal) et helper Gerance_Tenant::log()
* Outils de test : tools/isolation-test.php (wp eval-file, 115 assertions : un compte B ne lit, ne modifie et ne supprime rien du compte A) et tools/http-sweep.sh (balayage des routes /gerance/* par identifiants connecté comme B)
* GERANCE_DB_VERSION → 1.1.0 (vrai changement de schéma)

= 1.0.31 =
* Lettre de régularisation — correctif proposition d'ajustement des provisions : le sens (hausse / baisse) découle désormais de la comparaison entre l'acompte mensuel ACTUEL et le montant suggéré, et non plus du signe de l'écart de période. Un locataire sur-provisionné se voit donc proposer une BAISSE. Aucun paragraphe si le montant suggéré est identique à l'acompte actuel
* Impression des lettres-types : même correctif que pour les décomptes (bouton d'impression qui différe window.print, et CSS d'impression sans overflow:hidden) — elles ne sortent plus blanches

= 1.0.30 =
* Nouveau courrier type « Information — ajustement des périodes de décompte de charges » (dans Lettres-types) : explique au locataire la transition des périodes de charges (12 mois de l'ancienne gérance → un décompte de recadrage sur 11 mois aligné sur les factures Viteos → périodes annuelles décalées d'un mois). Entêtes (expéditeur, destinataire, date) remplies automatiquement
* Le modèle est ajouté au catalogue par défaut (seed idempotent rejoué à la mise à jour)

= 1.0.29 =
* Impression : le bouton « Imprimer / Enregistrer en PDF » diffère désormais l'appel window.print() (et défocalise le bouton) — contournement d'un bug Safari où l'impression déclenchée par un bouton sort blanche alors que Cmd+P fonctionne
* Retour à la hauteur automatique de la table de décompte (annule le calage QR fixe de 1.0.28 qui pouvait regénérer un rendu blanc). Le calage du QR en pied de page sera repris une fois l'impression fiabilisée

= 1.0.28 =
* Correctif PDF blanc (cause réelle identifiée) : le bouton « Imprimer / Enregistrer en PDF » déclenchait window.print(), et un script beforeprint modifiait la mise en page juste avant l'impression — ce que Safari capture en page blanche. Ce script (devenu inutile) est supprimé : la mise en page est 100 % CSS
* Décompte : marge basse augmentée (le texte ne touche plus le bord bas)
* Décompte / facture : le bulletin de versement QR est de nouveau ancré en pied de page
* Nouveau réglage (Paramètres › Localisation) : « Note solde de provision reporté », affichée à côté du report sur les décomptes et lettres (ex. « Chiffres 2025 reportés par Bolliger Immobilier SA »)

= 1.0.27 =
* Correctif impression (suite 1.0.26) : la pagination découpait les documents n'importe comment (pages blanches intercalées, contenu à cheval). Le saut de page est désormais placé AVANT chaque nouveau document (page-break-before) au lieu d'après, ce qui supprime les pages blanches
* Lettre de régularisation resserrée (marges, interlignes, espacements) pour tenir sur une seule page ; le décompte détaillé commence proprement sur la page suivante

= 1.0.26 =
* Correctif majeur : les documents PDF (décompte, décompte+QR, lettre de régularisation) s'imprimaient blancs via « Imprimer / Enregistrer en PDF » alors qu'ils étaient corrects à l'écran. Cause : conteneur pleine hauteur en overflow:hidden (rendu vide à l'impression sur certains navigateurs). Correctif CSS d'impression appliqué à tous les documents
* Lettre de régularisation : les pièces justificatives (factures et quittances) sont désormais indiquées comme « à disposition sur simple demande » et non plus jointes à la présente
* Lettre de régularisation : si l'écart entre charges effectives et acomptes versés dépasse 100 CHF sur la période, la lettre propose un ajustement de l'acompte mensuel de charges (montant suggéré, à la hausse ou à la baisse)

= 1.0.25 =
* Nouveau : génération des lettres de régularisation annuelle des charges. Depuis la table des soldes d'un décompte, bouton « Lettre » par locataire produisant un dossier A4 imprimable (lettre + décompte détaillé)
* La lettre reprend la synthèse du calcul : quote-part des charges (prorata temporis), acomptes versés, solde de provision reporté le cas échéant, et solde net
* Solde à payer par le locataire : un bulletin de versement QR est joint (sur la page décompte), avec l'IBAN du bailleur en alternative pour un virement manuel
* Solde en faveur du locataire : avis que le trop-perçu sera porté à valoir sur le prochain loyer, ou remboursé par virement si le locataire communique ses coordonnées bancaires
* Décompte équilibré : mention qu'aucune régularisation n'est nécessaire
* Aucun changement de schéma

= 1.0.24 =
* Correctif : la page de modification d'un bail était mal cadrée (contenu débordant sous la barre latérale). Une balise du bloc « indexation ISPC » avait été rompue lors de l'ajout des champs de report en 1.0.22 ; structure rétablie
* Aucun changement fonctionnel ni de schéma

= 1.0.23 =
* Décompte PDF locataire : la répartition est désormais présentée par POSTE → SOUS-POSTE (chauffage → gaz, ramonage… ; eau ; électricité ; frais de gestion), à la place de la liste facture par facture
* Bloc synthèse : ajout de la ligne « Solde de provision reporté » lorsqu'un report s'applique
* Mention « Les justificatifs (factures et pièces) sont joints à la présente » ajoutée au décompte PDF
* Affichage uniquement, aucun changement de schéma (GERANCE_DB_VERSION inchangé)

= 1.0.22 =
* Décompte hiérarchisé à deux niveaux, à la manière d'une table de répartition : POSTE (clé de répartition : chauffage, eau, électricité) → SOUS-POSTE (le libellé de chaque ligne d'imputation : gaz, ramonage, entretien… ; les postes de charge apparaissent sous leur nom). Rendu dans la répartition globale ET par bien
* Nouveau : solde de provision reporté par bail (montant + date d'effet), pour amorcer la gestion en propre. Intégré au décompte dont la période contient la date d'effet, en colonne distincte « Report provision », déduit comme les acomptes (positif = crédit locataire ; négatif = arriéré reporté)
* Mention « Les justificatifs (factures et pièces) sont joints à la présente » ajoutée au décompte et à la lettre de régularisation
* Totaux : ajout du total des soldes de provision reportés
* Migration de schéma : colonnes solde_report_provision / solde_report_date sur baux (dbDelta automatique, GERANCE_DB_VERSION → 1.0.22)

= 1.0.21 =
* Correctif : les provisions de charges des locataires sont désormais correctement reportées sur le décompte. Elles sont rattachées à la période par leur MOIS CONCERNÉ (mois dû) et non par la date d'écriture
* Résout le cas de la reprise de gérance : les provisions encaissées par l'ancienne régie portent toutes la date de reprise mais un mois concerné correct — elles étaient auparavant exclues du décompte
* Repli sur la date d'écriture pour les encaissements sans mois concerné
* Pas de changement de schéma (GERANCE_DB_VERSION inchangé)

= 1.0.20 =
* Décompte présenté par POSTE de charge (eau, chauffage, électricité…) plutôt que par facture : chaque poste regroupe les charges d'une même clé de répartition, factures fournisseurs et postes de charge confondus
* Ventilation par poste affichée aussi au niveau de chaque bien ; le détail facture par facture reste consultable (replié)
* Nouveau : frais de gestion en pourcentage paramétrable par immeuble (défaut 1,5 %, 0 pour désactiver), ajoutés au décompte comme poste « Frais de gestion », calculés sur les charges récupérables de chaque bien et répartis au prorata d'occupation comme le reste
* Totaux enrichis : base récupérable, frais de gestion, total récupérable (base + frais)
* Migration de schéma : colonne frais_gestion_taux sur immeubles (dbDelta automatique, GERANCE_DB_VERSION → 1.0.20)
* Périmètre inchangé : n'affecte que le décompte de charges vers les locataires, pas l'exercice fiscal ni le compte d'exploitation

= 1.0.19 =
* Correctif ergonomie : les erreurs de lignes d'imputation (couverture, pourcentage, libellé) sont désormais visibles — messages listés dans la bannière d'erreur et champ fautif surligné en rouge sur la ligne concernée
* Auparavant, une période de couverture incohérente (fin antérieure au début) bloquait l'enregistrement sans indiquer quelle ligne corriger
* Pas de changement de schéma (GERANCE_DB_VERSION inchangé)

= 1.0.18 =
* Nouveau : calendrier d'exercices explicites par immeuble — table `exercices` (date de début / fin, libellé), éditée dans la fiche immeuble
* Recalage de période : possibilité de définir un exercice de transition (N) de moins de 12 mois (pont d'ajustement) ; le dernier exercice explicite posé (N+1) devient la norme récurrente ensuite
* Résolution par tuilage 12 mois : au-delà du dernier exercice explicite, tuilage depuis sa fin ; en deçà du premier, tuilage finissant la veille de son début ; contiguïté garantie sans trou ni chevauchement
* Sans aucun exercice explicite : comportement inchangé (ancre jour/mois répétée annuellement)
* Décomptes et postes de charge : auto-proposition et listes d'exercices désormais pilotées par le calendrier explicite (rôles N-1 « à établir », N « en cours », N+1 « suivant »)
* Aperçu résolu (N-1 / N / N+1) affiché dans la fiche immeuble pour orienter la saisie
* Migration de schéma : nouvelle table exercices (dbDelta automatique, GERANCE_DB_VERSION → 1.0.18)

= 1.0.17 =
* Nouveau : période de couverture (consommation) par ligne d'imputation de facture — deux bornes de date optionnelles
* Charges de flux (eau, gaz, électricité) : la charge est répartie prorata temporis entre tous les décomptes que sa période de couverture chevauche. Une facture émise en février pour 01.08→31.07 alimente ainsi le décompte de l'année N (part 08→12) ET celui de N+1 (part 01→07), sans double saisie
* Charges ponctuelles (ramonage, contrat d'entretien) : couverture laissée vide → rattachement à la date de facture, comportement inchangé et rétrocompatible
* Plusieurs périodes sur une même facture : possible via plusieurs lignes d'imputation à fenêtres distinctes (deux tranches, rattrapage, changement de période de référence — fenêtre plus courte que 12 mois supportée)
* Sélection des factures d'un décompte fondée sur le chevauchement de couverture (et non plus la seule date de facture) ; totaux du décompte proratisés pour réconcilier avec la ventilation par bien
* Périmètre : la proratisation temporelle s'applique au décompte de charges récupérables ; le compte d'exploitation continue de comptabiliser la facture à sa date
* Migration de schéma : colonnes periode_debut / periode_fin sur factures_imputations (dbDelta automatique, GERANCE_DB_VERSION → 1.0.17)

= 1.0.16 =
* Nouveau : page « Mouvements de gestion » (écritures libres hors loyer et hors facture fournisseur), rattachées à un immeuble ou transversales
* Quatre types : produit / encaissement divers (recovery assurance, remboursement fournisseur…), charge diverse, prélèvement propriétaire (compte immeuble → privé), apport propriétaire
* Intégration au compte de gestion : produits et charges divers impactent le résultat ; prélèvements et apports sont neutres au résultat et suivis dans un bloc « Trésorerie propriétaire » (variation de trésorerie nette)
* Migration de schéma : nouvelle table mouvements (dbDelta automatique, GERANCE_DB_VERSION → 1.0.16)

= 1.0.15 =
* Nouveau : catégorie de charge par facture (nature réelle de la dépense), indépendante du type du fournisseur — un fournisseur multi-fluides comme Viteos peut être imputé à l'eau, au gaz, à l'électricité ou au chauffage selon la facture
* Le champ propose par défaut le type du fournisseur (repris automatiquement si laissé sur « Automatique »), mais reste librement modifiable : électricité, gaz, eau, chauffage, entretien, travaux/réparations, amélioration/plus-value, etc.
* Le compte de gestion regroupe désormais les charges par catégorie de la facture (repli sur le type du fournisseur pour les factures antérieures)
* Liste des catégories centralisée (source unique partagée par fournisseurs, factures et compte de gestion) ; ajout de « Amélioration / plus-value » et libellé « Travaux / réparations »
* La catégorie s'affiche en liste des factures ; migration de schéma : ajout de la colonne factures.categorie (dbDelta automatique, GERANCE_DB_VERSION → 1.0.15)

= 1.0.14 =
* Nouveau : écriture libre par locataire (Encaissements → Écriture libre) pour tout mouvement ponctuel hors loyer mensuel — acompte de charges supplémentaire encaissé, complément ou solde de décompte à encaisser, et remboursement au locataire (montant sortant)
* Le montant se saisit toujours en positif ; le sens (entrant/sortant) découle du type d'écriture. L'acompte de charges supplémentaire alimente le décompte annuel ; les remboursements sont stockés en négatif
* Nouveau champ « Libellé » sur les encaissements (colonne libelle), affiché dans la liste ; badge « Remboursement » et montants négatifs signalés en rouge
* Le suivi de retard du compte de gestion est désormais basé uniquement sur les loyers et acomptes récurrents : les écritures libres (frais, remboursements, soldes de charges) sont exclues du calcul de retard et affichées séparément (ligne « divers »)
* Migration de schéma : ajout de la colonne encaissements.libelle (appliquée automatiquement à l'activation / au chargement via dbDelta ; GERANCE_DB_VERSION → 1.0.14)

= 1.0.13 =
* Correction du suivi des paiements (compte de gestion) : le montant « dû » n'était pas calculé selon la date mais sur le loyer annuel complet de la période, faisant apparaître tout locataire « en retard » dès le 1er janvier
* Le loyer étant payable d'avance, l'« attendu » est désormais borné au mois courant : sur un exercice en cours, seuls les loyers déjà échus sont réclamés ; un exercice clos reste calculé sur sa période complète
* Colonnes clarifiées : « Mois échus » (avec rappel du nombre de mois de la période) et « Dû à ce jour » ; les avances (paiements anticipés) restent créditées et affichées comme telles
* Aucun changement de schéma

= 1.0.12 =
* Nouveau : mode de paiement « Reprise de gérance » pour déclarer des loyers et acomptes de charges comme encaissés sans ligne bancaire correspondante (loyers déjà perçus par une ancienne gérance)
* Nouveau : écran de saisie groupée « Reprise de gérance » (Encaissements → Reprise de gérance) : sélection immeuble + période, grille des loyers/acomptes pré-remplie par bail et par mois, montants éditables, création en un clic ; les mois déjà saisis sont détectés et décochés pour éviter les doublons
* Les encaissements de reprise (statut validé) alimentent automatiquement le compte de gestion et le décompte annuel, le champ « mode » restant purement descriptif
* Ajout d'un utilitaire Gerance_Form::to_decimal() (parsing décimal suisse-tolérant) réutilisé par post_decimal()
* Aucun changement de schéma par rapport à 1.0.10 (le mode « reprise » réutilise la colonne existante)

= 1.0.11 =
* Nouveau : édition d'une quittance de loyer (facture acquittée) pour un bail donné, document A4 imprimable sans QR-bill, avec tampon « Acquittée », détail des montants reçus, paiement(s) rapproché(s) et emplacement de signature du bailleur (art. 88 al. 1 CO)
* La quittance s'appuie sur les encaissements validés : bouton « Quittance » par bail dans Loyers (mois sélectionné) et par encaissement validé dans Encaissements
* Si aucun encaissement validé n'existe pour la période, redirection vers la saisie de l'encaissement (la quittance certifie un paiement effectivement reçu)
* Aucun changement de schéma par rapport à 1.0.10

= 1.0.10 =
* Clarification de la création d'un poste de charge : la « date de référence » est remplacée par un sélecteur d'« Exercice de charges » lisible (ex. 01.07.2024 → 30.06.2025), calé sur le début d'exercice de l'immeuble
* Avec un seul immeuble, ses clés et exercices se chargent immédiatement (plus besoin d'enregistrer une première fois)
* Suppression du champ « Ordre » du formulaire (tri par nom), ajout d'un encart explicatif et de liens directs pour créer une clé manquante
* Aucun changement de schéma par rapport à 1.0.9

= 1.0.9 =
* Nouveauté : période d'exercice de charges décorrélée de l'année civile, configurable par immeuble
* Fiche immeuble : nouveau champ « Début de l'exercice de charges » (jour + mois, ex. 1er juillet pour un exercice de chauffe 01.07 → 30.06)
* Décompte annuel : les dates proposées suivent désormais le dernier exercice clôturé de l'immeuble selon sa configuration ; changer d'immeuble réajuste automatiquement la période (modifiable à la main)
* Migration de schéma : deux colonnes ajoutées à la table immeubles (exercice_mois_debut, exercice_jour_debut), appliquées automatiquement (dbDelta). Immeubles existants : exercice civil par défaut (1er janvier)

= 1.0.8 =
* Nouveauté : postes de charge (« factures équivalentes ») — créez une charge agrégée en remplissant un simple tableau de lignes (libellé, référence, montant), sans saisir de facture fournisseur
* La somme des lignes est ventilée entre les biens via une clé de répartition, exactement comme une facture
* Cas d'usage type : « Chauffage » = combustible + ramonage + entretien brûleur + électricité pompe-brûleur + frais administratifs, distribué par la clé chauffage
* Nouvelle page « Postes de charge » (menu Référentiel) : nom, code/compte, date de référence (rattachement à l'exercice), clé de répartition, tableau de lignes avec total en direct
* Décompte annuel : les postes dont la date de référence tombe dans la période sont repris automatiquement ; nouvelle section « Répartition par poste de charge » façon table de répartition (compte, poste, charges récupérables, part en %)
* Correction au passage : le pourcentage de clé affiché dans le détail des charges du décompte (variable de boucle erronée)
* Migration de schéma : nouvelles tables postes_charges et postes_charges_lignes, appliquées automatiquement (dbDelta) au chargement. Aucune donnée existante modifiée

= 1.0.7 =
* **Correction critique** : QR codes Swiss QR-bill désormais lisibles par toutes les apps eBanking (PostFinance, UBS, Raiffeisen, banques cantonales, Twint, etc.)
* Encodeur QR ISO/IEC 18004 : correction de l'ordre du polynôme générateur Reed-Solomon (était little-endian, devait être big-endian)
* Encodeur QR : correction du placement des bits de format information (LSB-first selon ISO §7.9.2, le plugin faisait MSB-first)
* Encodeur QR : correction du placement des bits de version information (LSB-first selon ISO §7.10) — corrige tous les payloads > 122 octets (versions QR ≥ 7), donc en pratique TOUS les QR-bill réels
* Builder QR-bill : séparateur de champs ramené à LF seul (était CRLF) conformément aux SIX Implementation Guidelines QR-bill v2.2 §3.3
* Aucun changement de schéma DB, aucune migration nécessaire — mise à jour totalement transparente

= 1.0.6 =
* Remplacement de tous les usages de move_uploaded_file() par wp_handle_upload() pour passer par les sécurités WordPress (vérification MIME, anti-malware, sanitization)
* Conformité aux Plugin Review Guidelines WordPress.org
* Aucun changement fonctionnel pour l'utilisateur

= 1.0.5 =
* Nouveauté : génération du document Ordre permanent pour le locataire
* Document A4 imprimable avec coordonnées, montant ventilé, référence SCOR ISO 11649 stable
* Mode d'emploi pas-à-pas pour PostFinance, UBS, Raiffeisen, BCV, BCN
* Algorithme SCOR (ISO 11649) avec checksum mod-97, validé contre la spec officielle
* Référence stable permettant le rapprochement automatique des virements permanents via CAMT 053
* Documentation : nouveau chapitre 9.4 dans le manuel, tableau comparatif QRR vs SCOR dans 4.4

= 1.0.4 =
* Correction du calcul de la somme des pourcentages dans la liste des clés de répartition (affichait 0,00 %)
* Correction du formulaire d'édition des clés : repeuplage correct des lignes existantes
* Correction du moteur de décompte annuel : ventilation des charges via clé de répartition désormais correcte
* Suppression de warnings PHP sur la page Clés

= 1.0.3 =
* Correction d'affichage des clés de répartition (appel get_rows mal formé qui empêchait l'affichage)

= 1.0.2 =
* Retrait de notes de version internes (encarts de développement)
* Nettoyage de commentaires PHP de développement

= 1.0.1 =
* Première release publique

== Upgrade Notice ==

= 1.0.10 =
Création d'un poste de charge clarifiée : sélecteur d'exercice lisible au lieu d'une date, chargement immédiat des clés pour un immeuble unique, formulaire allégé. Aucun changement de schéma.

= 1.0.9 =
Nouveauté : début d'exercice de charges configurable par immeuble (ex. 01.07), décorrélé de l'année civile. Les décomptes proposent automatiquement le bon exercice. Migration de schéma automatique au chargement ; immeubles existants en exercice civil par défaut.

= 1.0.8 =
Nouveauté : postes de charge (« factures équivalentes »). Saisissez une charge agrégée sous forme d'un tableau de lignes (libellé/référence/montant) dont la somme est ventilée par une clé de répartition, sans saisir de facture. Idéal pour le chauffage. Migration de schéma automatique au chargement ; aucune donnée existante modifiée.

= 1.0.7 =
Correction critique : QR codes Swiss QR-bill désormais lisibles par les apps eBanking. Mise à jour fortement recommandée pour tout utilisateur émettant des QR-factures de loyer.

= 1.0.6 =
Mise en conformité aux Plugin Review Guidelines WordPress.org : tous les uploads passent maintenant par wp_handle_upload() pour bénéficier des sécurités WordPress natives. Aucun changement fonctionnel.

= 1.0.5 =
Nouvelle fonctionnalité : document Ordre permanent pour les locataires. Vos données existantes sont préservées.

= 1.0.4 =
Correction importante : les clés de répartition affichaient des warnings PHP et un total à 0 %. Mise à jour recommandée.

= 1.0.3 =
Correction de l'affichage de la page Clés de répartition. Mise à jour recommandée.
