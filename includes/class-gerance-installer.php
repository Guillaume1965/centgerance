<?php
/**
 * Installeur du plugin gerance.
 *
 * Crée les tables MySQL à l'activation, gère les mises à jour ultérieures.
 * v1.1.0 : modèle multi-comptes (compte_id sur toutes les tables métier).
 *
 * @package Gerance
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Gerance_Installer {

    /**
     * Hook d'activation : créé les tables si elles n'existent pas.
     */
    public static function activate() {
        self::create_tables();
        self::create_uploads_dir();
        self::migrate_to_comptes();
        update_option( 'gerance_db_version', GERANCE_DB_VERSION );
        // Pré-remplissage des options par défaut si pas encore définies
        self::seed_default_settings();
        self::seed_lettres_modeles( Gerance_Tenant::COMPTE_DEFAUT );
    }

    /**
     * Pré-remplit les options par défaut au premier déploiement.
     * Ne touche pas aux valeurs déjà saisies par l'utilisateur.
     * Pour la version publique : toutes les valeurs sont vides par défaut
     * et doivent être saisies par l'utilisateur dans Paramètres.
     */
    private static function seed_default_settings() {
        $defaults = array(
            'gerance_creancier_nom'         => '',
            'gerance_creancier_adresse'     => '',
            'gerance_creancier_code_postal' => '',
            'gerance_creancier_ville'       => '',
            'gerance_creancier_pays'        => 'CH',
            'gerance_creancier_iban_qr'     => '',
        );
        foreach ( $defaults as $key => $value ) {
            if ( get_option( $key, '__unset__' ) === '__unset__' ) {
                update_option( $key, $value );
            }
        }
    }

    /**
     * Hook de désactivation : ne supprime rien (les données restent).
     */
    public static function deactivate() {
        // Volontairement vide : on ne supprime pas les données à la désactivation.
        // Pour effacer toutes les données, désinstaller le plugin (uninstall.php).
    }

    /**
     * Vérifie si une mise à jour de la base est nécessaire.
     */
    public static function maybe_upgrade() {
        $installed = get_option( 'gerance_db_version' );
        if ( $installed !== GERANCE_DB_VERSION ) {
            self::create_tables();
            self::create_uploads_dir();
            self::migrate_to_comptes();
            update_option( 'gerance_db_version', GERANCE_DB_VERSION );
            self::seed_default_settings();
            self::seed_lettres_modeles( Gerance_Tenant::COMPTE_DEFAUT );
        }
    }

    /**
     * Crée le dossier d'uploads dédié.
     */
    private static function create_uploads_dir() {
        $dir = gerance_uploads_base_dir();

        // v1.1.0 — Aucun accès direct : les fichiers (scans, PDF de baux,
        // pièces de sinistres) sont servis par les pages du plugin après
        // contrôle du compte. Syntaxes Apache 2.2 et 2.4.
        $htaccess = $dir . '.htaccess';
        $rules = "Options -Indexes\n"
               . "<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n"
               . "<IfModule !mod_authz_core.c>\n  Order deny,allow\n  Deny from all\n</IfModule>\n";
        if ( ! file_exists( $htaccess ) || strpos( (string) file_get_contents( $htaccess ), 'Require all denied' ) === false ) {
            file_put_contents( $htaccess, $rules );
        }

        // index.html vide pour empêcher le listage
        $index = $dir . 'index.html';
        if ( ! file_exists( $index ) ) {
            file_put_contents( $index, '' );
        }
    }

    /**
     * Crée toutes les tables du plugin.
     *
     * Utilise dbDelta() de WordPress qui gère création + mises à jour intelligemment.
     */
    private static function create_tables() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset_collate = $wpdb->get_charset_collate();
        $prefix = GERANCE_TABLE_PREFIX;

        // ============================================================
        // Domaine : Référentiel
        // ============================================================

        // Table : immeubles
        $sql = "CREATE TABLE {$prefix}immeubles (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            compte_id INT UNSIGNED NOT NULL DEFAULT 1,
            nom VARCHAR(255) NOT NULL,
            adresse VARCHAR(255) NOT NULL DEFAULT '',
            code_postal VARCHAR(20) NOT NULL DEFAULT '',
            ville VARCHAR(100) NOT NULL DEFAULT '',
            pays VARCHAR(100) NOT NULL DEFAULT 'Suisse',
            n_parcelle VARCHAR(50) NOT NULL DEFAULT '',
            valeur_ecap DECIMAL(12,2) NULL DEFAULT NULL,
            indice_ecap VARCHAR(20) NULL DEFAULT NULL,
            n_police_ecap VARCHAR(100) NULL DEFAULT NULL,
            date_construction VARCHAR(10) NULL DEFAULT NULL,
            surface_totale_m2 DECIMAL(8,2) NULL DEFAULT NULL,
            exercice_mois_debut TINYINT UNSIGNED NOT NULL DEFAULT 1,
            exercice_jour_debut TINYINT UNSIGNED NOT NULL DEFAULT 1,
            frais_gestion_taux DECIMAL(5,2) NOT NULL DEFAULT 1.50,
            proprietaires TEXT NULL,
            notes TEXT NULL,
            visible TINYINT(1) NOT NULL DEFAULT 1,
            cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            modifie_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY compte_id (compte_id),
            KEY visible (visible)
        ) $charset_collate;";
        dbDelta( $sql );

        // Table : exercices explicites d'un immeuble (calendrier de charges).
        // Chaque ligne fige une période concrète [date_debut, date_fin]. En
        // l'absence de toute ligne, l'immeuble suit son ancre (exercice_mois_debut
        // / exercice_jour_debut), 12 mois, répétée à l'infini. Dès qu'au moins une
        // ligne existe, le calendrier est piloté par ces exercices explicites :
        // au-delà du dernier, on tuile 12 mois depuis sa fin (nouvelle norme) ;
        // en deçà du premier, on tuile 12 mois se terminant la veille de son début.
        // Un exercice explicite peut faire MOINS de 12 mois (pont de recalage).
        $sql = "CREATE TABLE {$prefix}exercices (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            compte_id INT UNSIGNED NOT NULL DEFAULT 1,
            immeuble_id INT UNSIGNED NOT NULL,
            date_debut DATE NOT NULL,
            date_fin DATE NOT NULL,
            libelle VARCHAR(150) NOT NULL DEFAULT '',
            notes TEXT NULL,
            cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            modifie_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY compte_id (compte_id),
            KEY immeuble_id (immeuble_id),
            KEY date_debut (date_debut)
        ) $charset_collate;";
        dbDelta( $sql );

        // Table : biens
        $sql = "CREATE TABLE {$prefix}biens (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            compte_id INT UNSIGNED NOT NULL DEFAULT 1,
            immeuble_id INT UNSIGNED NOT NULL,
            n_interne VARCHAR(50) NOT NULL DEFAULT '',
            designation VARCHAR(255) NOT NULL,
            type VARCHAR(50) NOT NULL DEFAULT 'logement',
            etage VARCHAR(20) NULL DEFAULT NULL,
            surface_m2 DECIMAL(8,2) NULL DEFAULT NULL,
            nb_pieces DECIMAL(3,1) NULL DEFAULT NULL,
            est_residence_proprietaire TINYINT(1) NOT NULL DEFAULT 0,
            notes TEXT NULL,
            cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            modifie_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY compte_id (compte_id),
            KEY immeuble_id (immeuble_id),
            KEY type (type)
        ) $charset_collate;";
        dbDelta( $sql );

        // Table : personnes (locataires, anciens locataires, contacts divers)
        $sql = "CREATE TABLE {$prefix}personnes (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            compte_id INT UNSIGNED NOT NULL DEFAULT 1,
            nom VARCHAR(150) NOT NULL,
            prenom VARCHAR(150) NOT NULL DEFAULT '',
            adresse VARCHAR(255) NULL DEFAULT NULL,
            code_postal VARCHAR(20) NULL DEFAULT NULL,
            ville VARCHAR(100) NULL DEFAULT NULL,
            pays VARCHAR(100) NULL DEFAULT NULL,
            telephone VARCHAR(50) NULL DEFAULT NULL,
            email VARCHAR(150) NULL DEFAULT NULL,
            date_naissance DATE NULL DEFAULT NULL,
            n_avs VARCHAR(20) NULL DEFAULT NULL,
            role VARCHAR(30) NOT NULL DEFAULT 'locataire',
            notes TEXT NULL,
            cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            modifie_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY compte_id (compte_id),
            KEY role (role),
            KEY nom (nom)
        ) $charset_collate;";
        dbDelta( $sql );

        // Table : fournisseurs (émetteurs des factures)
        $sql = "CREATE TABLE {$prefix}fournisseurs (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            compte_id INT UNSIGNED NOT NULL DEFAULT 1,
            raison_sociale VARCHAR(255) NOT NULL,
            adresse VARCHAR(255) NULL DEFAULT NULL,
            code_postal VARCHAR(20) NULL DEFAULT NULL,
            ville VARCHAR(100) NULL DEFAULT NULL,
            pays VARCHAR(100) NULL DEFAULT 'Suisse',
            telephone VARCHAR(50) NULL DEFAULT NULL,
            email VARCHAR(150) NULL DEFAULT NULL,
            iban VARCHAR(50) NULL DEFAULT NULL,
            n_tva VARCHAR(50) NULL DEFAULT NULL,
            type VARCHAR(50) NULL DEFAULT NULL,
            site_web VARCHAR(255) NULL DEFAULT NULL,
            n_client VARCHAR(100) NULL DEFAULT NULL,
            notes TEXT NULL,
            cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            modifie_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY compte_id (compte_id),
            KEY type (type),
            KEY raison_sociale (raison_sociale)
        ) $charset_collate;";
        dbDelta( $sql );

        // ============================================================
        // Domaine : Baux et occupation
        // ============================================================

        // Table : baux
        $sql = "CREATE TABLE {$prefix}baux (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            compte_id INT UNSIGNED NOT NULL DEFAULT 1,
            bien_id INT UNSIGNED NOT NULL,
            personne_id INT UNSIGNED NOT NULL,
            date_entree DATE NOT NULL,
            date_sortie DATE NULL DEFAULT NULL,
            loyer_mensuel_net DECIMAL(10,2) NOT NULL DEFAULT 0,
            acompte_mensuel_charges DECIMAL(10,2) NOT NULL DEFAULT 0,
            solde_report_provision DECIMAL(10,2) NOT NULL DEFAULT 0,
            solde_report_date DATE NULL DEFAULT NULL,
            garantie_montant DECIMAL(10,2) NULL DEFAULT NULL,
            garantie_banque VARCHAR(255) NULL DEFAULT NULL,
            indexation_ispc TINYINT(1) NOT NULL DEFAULT 0,
            indice_reference VARCHAR(20) NULL DEFAULT NULL,
            conditions_particulieres TEXT NULL,
            statut VARCHAR(20) NOT NULL DEFAULT 'actif',
            duree_initiale_mois SMALLINT UNSIGNED NULL DEFAULT NULL,
            renouvellement_tacite TINYINT(1) NOT NULL DEFAULT 1,
            preavis_mois TINYINT UNSIGNED NOT NULL DEFAULT 3,
            terme_resiliation VARCHAR(100) NULL DEFAULT NULL,
            taux_hypothecaire_reference DECIMAL(4,2) NULL DEFAULT NULL,
            clauses_json LONGTEXT NULL,
            pdf_signe_chemin VARCHAR(500) NULL DEFAULT NULL,
            pdf_signe_taille INT UNSIGNED NULL DEFAULT NULL,
            pdf_signe_date DATETIME NULL DEFAULT NULL,
            cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            modifie_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY compte_id (compte_id),
            KEY bien_id (bien_id),
            KEY personne_id (personne_id),
            KEY statut (statut),
            KEY date_entree (date_entree)
        ) $charset_collate;";
        dbDelta( $sql );

        // Table : avenants aux baux
        $sql = "CREATE TABLE {$prefix}baux_avenants (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            compte_id INT UNSIGNED NOT NULL DEFAULT 1,
            bail_id INT UNSIGNED NOT NULL,
            date_avenant DATE NOT NULL,
            nature VARCHAR(50) NOT NULL,
            nouveau_loyer DECIMAL(10,2) NULL DEFAULT NULL,
            nouvel_acompte DECIMAL(10,2) NULL DEFAULT NULL,
            motif TEXT NULL,
            document_path VARCHAR(500) NULL DEFAULT NULL,
            cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY compte_id (compte_id),
            KEY bail_id (bail_id),
            KEY date_avenant (date_avenant)
        ) $charset_collate;";
        dbDelta( $sql );

        // ============================================================
        // Domaine : Flux financiers
        // ============================================================

        // Table : encaissements (loyers et acomptes reçus)
        $sql = "CREATE TABLE {$prefix}encaissements (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            compte_id INT UNSIGNED NOT NULL DEFAULT 1,
            bail_id INT UNSIGNED NOT NULL,
            date_ecriture DATE NOT NULL,
            date_valeur_banque DATE NULL DEFAULT NULL,
            mois_concerne VARCHAR(7) NULL DEFAULT NULL,
            montant_loyer DECIMAL(10,2) NOT NULL DEFAULT 0,
            montant_acompte DECIMAL(10,2) NOT NULL DEFAULT 0,
            montant_autres DECIMAL(10,2) NOT NULL DEFAULT 0,
            mode VARCHAR(30) NOT NULL DEFAULT 'virement',
            reference_bancaire VARCHAR(100) NULL DEFAULT NULL,
            libelle VARCHAR(255) NULL DEFAULT NULL,
            note TEXT NULL,
            statut VARCHAR(20) NOT NULL DEFAULT 'valide',
            cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            modifie_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY compte_id (compte_id),
            KEY bail_id (bail_id),
            KEY date_ecriture (date_ecriture),
            KEY mois_concerne (mois_concerne),
            KEY statut (statut)
        ) $charset_collate;";
        dbDelta( $sql );

        // Table : mouvements (écritures de gestion libres, hors loyer et hors
        // facture fournisseur : produits/charges divers et mouvements de
        // trésorerie propriétaire — prélèvements et apports).
        $sql = "CREATE TABLE {$prefix}mouvements (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            compte_id INT UNSIGNED NOT NULL DEFAULT 1,
            immeuble_id INT UNSIGNED NULL DEFAULT NULL,
            date_ecriture DATE NOT NULL,
            type VARCHAR(20) NOT NULL DEFAULT 'produit',
            libelle VARCHAR(255) NOT NULL DEFAULT '',
            montant DECIMAL(10,2) NOT NULL DEFAULT 0,
            mode VARCHAR(30) NOT NULL DEFAULT 'virement',
            reference VARCHAR(100) NULL DEFAULT NULL,
            note TEXT NULL,
            statut VARCHAR(20) NOT NULL DEFAULT 'valide',
            cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            modifie_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY compte_id (compte_id),
            KEY immeuble_id (immeuble_id),
            KEY date_ecriture (date_ecriture),
            KEY type (type),
            KEY statut (statut)
        ) $charset_collate;";
        dbDelta( $sql );

        // Table : factures
        $sql = "CREATE TABLE {$prefix}factures (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            compte_id INT UNSIGNED NOT NULL DEFAULT 1,
            fournisseur_id INT UNSIGNED NOT NULL,
            immeuble_id INT UNSIGNED NULL DEFAULT NULL,
            bien_id INT UNSIGNED NULL DEFAULT NULL,
            n_facture VARCHAR(100) NULL DEFAULT NULL,
            date_facture DATE NOT NULL,
            date_echeance DATE NULL DEFAULT NULL,
            date_paiement DATE NULL DEFAULT NULL,
            montant_ht DECIMAL(10,2) NULL DEFAULT NULL,
            tva_taux DECIMAL(5,2) NULL DEFAULT NULL,
            montant_ttc DECIMAL(10,2) NOT NULL DEFAULT 0,
            categorie VARCHAR(50) NULL DEFAULT NULL,
            statut VARCHAR(20) NOT NULL DEFAULT 'en_attente',
            scan_path VARCHAR(500) NULL DEFAULT NULL,
            notes TEXT NULL,
            cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            modifie_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY compte_id (compte_id),
            KEY fournisseur_id (fournisseur_id),
            KEY immeuble_id (immeuble_id),
            KEY bien_id (bien_id),
            KEY date_facture (date_facture),
            KEY statut (statut)
        ) $charset_collate;";
        dbDelta( $sql );

        // Table : lignes d'imputation des factures
        $sql = "CREATE TABLE {$prefix}factures_imputations (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            compte_id INT UNSIGNED NOT NULL DEFAULT 1,
            facture_id INT UNSIGNED NOT NULL,
            libelle VARCHAR(255) NOT NULL DEFAULT '',
            pourcentage DECIMAL(7,4) NOT NULL DEFAULT 0,
            recuperable TINYINT(1) NOT NULL DEFAULT 0,
            cle_repartition_id INT UNSIGNED NULL DEFAULT NULL,
            montant_calcule DECIMAL(10,2) NOT NULL DEFAULT 0,
            periode_debut DATE NULL DEFAULT NULL,
            periode_fin DATE NULL DEFAULT NULL,
            ordre INT UNSIGNED NOT NULL DEFAULT 0,
            cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY compte_id (compte_id),
            KEY facture_id (facture_id),
            KEY cle_repartition_id (cle_repartition_id),
            KEY periode_debut (periode_debut),
            KEY periode_fin (periode_fin)
        ) $charset_collate;";
        dbDelta( $sql );

        // ============================================================
        // Domaine : Clés de répartition
        // ============================================================

        // Table : clés de répartition
        $sql = "CREATE TABLE {$prefix}cles_repartition (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            compte_id INT UNSIGNED NOT NULL DEFAULT 1,
            immeuble_id INT UNSIGNED NOT NULL,
            nom VARCHAR(150) NOT NULL,
            code VARCHAR(50) NOT NULL DEFAULT '',
            description TEXT NULL,
            date_effet DATE NULL DEFAULT NULL,
            date_obsolescence DATE NULL DEFAULT NULL,
            cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            modifie_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY compte_id (compte_id),
            KEY immeuble_id (immeuble_id),
            KEY code (code)
        ) $charset_collate;";
        dbDelta( $sql );

        // Table : lignes de clé de répartition (un % par bien)
        $sql = "CREATE TABLE {$prefix}cles_repartition_lignes (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            compte_id INT UNSIGNED NOT NULL DEFAULT 1,
            cle_id INT UNSIGNED NOT NULL,
            bien_id INT UNSIGNED NOT NULL,
            pourcentage DECIMAL(7,4) NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            KEY compte_id (compte_id),
            UNIQUE KEY uniq_cle_bien (cle_id, bien_id),
            KEY cle_id (cle_id),
            KEY bien_id (bien_id)
        ) $charset_collate;";
        dbDelta( $sql );

        // ============================================================
        // Domaine : Postes de charge
        // ============================================================

        // Table : postes de charge — « facture équivalente » autonome qui agrège
        // plusieurs frais saisis à la main (lignes libellé/référence/montant) et
        // distribue leur somme via une clé de répartition, sans qu'aucune facture
        // fournisseur n'ait à être saisie. Ex. « Chauffage » = combustible +
        // ramonage + entretien brûleur + électricité pompe-brûleur + frais admin.
        $sql = "CREATE TABLE {$prefix}postes_charges (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            compte_id INT UNSIGNED NOT NULL DEFAULT 1,
            immeuble_id INT UNSIGNED NOT NULL,
            nom VARCHAR(150) NOT NULL,
            code VARCHAR(50) NOT NULL DEFAULT '',
            date_charge DATE NULL DEFAULT NULL,
            cle_repartition_id INT UNSIGNED NULL DEFAULT NULL,
            ordre INT UNSIGNED NOT NULL DEFAULT 0,
            description TEXT NULL,
            cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            modifie_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY compte_id (compte_id),
            KEY immeuble_id (immeuble_id),
            KEY code (code),
            KEY date_charge (date_charge),
            KEY cle_repartition_id (cle_repartition_id)
        ) $charset_collate;";
        dbDelta( $sql );

        // Table : lignes d'un poste de charge (un frais = libellé + référence + montant)
        $sql = "CREATE TABLE {$prefix}postes_charges_lignes (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            compte_id INT UNSIGNED NOT NULL DEFAULT 1,
            poste_id INT UNSIGNED NOT NULL,
            libelle VARCHAR(255) NOT NULL DEFAULT '',
            reference VARCHAR(100) NOT NULL DEFAULT '',
            montant DECIMAL(10,2) NOT NULL DEFAULT 0,
            ordre INT UNSIGNED NOT NULL DEFAULT 0,
            cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY compte_id (compte_id),
            KEY poste_id (poste_id)
        ) $charset_collate;";
        dbDelta( $sql );

        // ============================================================
        // Domaine : Décomptes annuels
        // ============================================================

        // Table : décomptes (un par exercice annuel)
        $sql = "CREATE TABLE {$prefix}decomptes (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            compte_id INT UNSIGNED NOT NULL DEFAULT 1,
            immeuble_id INT UNSIGNED NOT NULL,
            date_debut DATE NOT NULL,
            date_fin DATE NOT NULL,
            date_generation DATETIME NULL DEFAULT NULL,
            statut VARCHAR(20) NOT NULL DEFAULT 'brouillon',
            total_charges_periode DECIMAL(12,2) NULL DEFAULT NULL,
            total_recuperable DECIMAL(12,2) NULL DEFAULT NULL,
            notes TEXT NULL,
            cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            modifie_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY compte_id (compte_id),
            KEY immeuble_id (immeuble_id),
            KEY date_debut (date_debut),
            KEY statut (statut)
        ) $charset_collate;";
        dbDelta( $sql );

        // Table : lignes de décompte (un par bail/bien)
        $sql = "CREATE TABLE {$prefix}decomptes_lignes (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            compte_id INT UNSIGNED NOT NULL DEFAULT 1,
            decompte_id INT UNSIGNED NOT NULL,
            bail_id INT UNSIGNED NULL DEFAULT NULL,
            bien_id INT UNSIGNED NOT NULL,
            jours_occupation INT UNSIGNED NOT NULL DEFAULT 0,
            total_charges_calculees DECIMAL(10,2) NOT NULL DEFAULT 0,
            total_acomptes_verses DECIMAL(10,2) NOT NULL DEFAULT 0,
            solde DECIMAL(10,2) NOT NULL DEFAULT 0,
            detail_calcul LONGTEXT NULL,
            pdf_path VARCHAR(500) NULL DEFAULT NULL,
            PRIMARY KEY (id),
            KEY compte_id (compte_id),
            KEY decompte_id (decompte_id),
            KEY bail_id (bail_id),
            KEY bien_id (bien_id)
        ) $charset_collate;";
        dbDelta( $sql );

        // ============================================================
        // Domaine : Assurances
        // ============================================================

        // Table : polices d'assurance
        $sql = "CREATE TABLE {$prefix}assurances (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            compte_id INT UNSIGNED NOT NULL DEFAULT 1,
            immeuble_id INT UNSIGNED NOT NULL,
            type VARCHAR(50) NOT NULL,
            compagnie VARCHAR(150) NOT NULL,
            n_police VARCHAR(100) NOT NULL DEFAULT '',
            periode_debut DATE NULL DEFAULT NULL,
            periode_fin DATE NULL DEFAULT NULL,
            prime_annuelle DECIMAL(10,2) NULL DEFAULT NULL,
            valeur_assuree DECIMAL(12,2) NULL DEFAULT NULL,
            echeance_renouvellement VARCHAR(50) NULL DEFAULT NULL,
            statut VARCHAR(20) NOT NULL DEFAULT 'actif',
            notes TEXT NULL,
            cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            modifie_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY compte_id (compte_id),
            KEY immeuble_id (immeuble_id),
            KEY type (type),
            KEY statut (statut)
        ) $charset_collate;";
        dbDelta( $sql );

        // ============================================================
        // v0.7.0 — Lettres-types : modèles et historique
        // ============================================================

        // Table : modèles de lettres (templates CRUD)
        $sql = "CREATE TABLE {$prefix}lettres_modeles (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            compte_id INT UNSIGNED NOT NULL DEFAULT 1,
            slug VARCHAR(80) NOT NULL,
            categorie VARCHAR(50) NOT NULL DEFAULT 'autre',
            titre VARCHAR(200) NOT NULL,
            description TEXT NULL,
            objet VARCHAR(255) NOT NULL DEFAULT '',
            corps LONGTEXT NOT NULL,
            mentions_legales TEXT NULL,
            recommande TINYINT(1) NOT NULL DEFAULT 0,
            ordre SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            actif TINYINT(1) NOT NULL DEFAULT 1,
            cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            modifie_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY compte_id (compte_id),
            UNIQUE KEY uniq_compte_slug (compte_id,slug),
            KEY categorie (categorie),
            KEY actif (actif)
        ) $charset_collate;";
        dbDelta( $sql );

        // Table : historique des lettres envoyées
        $sql = "CREATE TABLE {$prefix}lettres_historique (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            compte_id INT UNSIGNED NOT NULL DEFAULT 1,
            modele_id INT UNSIGNED NULL DEFAULT NULL,
            modele_slug VARCHAR(80) NOT NULL DEFAULT '',
            bail_id INT UNSIGNED NULL DEFAULT NULL,
            personne_id INT UNSIGNED NULL DEFAULT NULL,
            destinataire_nom VARCHAR(200) NOT NULL DEFAULT '',
            objet VARCHAR(255) NOT NULL DEFAULT '',
            corps_genere LONGTEXT NULL,
            variables_json TEXT NULL,
            mode_envoi VARCHAR(30) NOT NULL DEFAULT 'pdf',
            date_envoi DATE NULL DEFAULT NULL,
            statut VARCHAR(20) NOT NULL DEFAULT 'genere',
            note TEXT NULL,
            cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY compte_id (compte_id),
            KEY modele_id (modele_id),
            KEY bail_id (bail_id),
            KEY personne_id (personne_id),
            KEY date_envoi (date_envoi)
        ) $charset_collate;";
        dbDelta( $sql );

        // ============================================================
        // v0.8.0 — Sinistres : dossiers + courriers liés + pièces jointes
        // ============================================================

        // Table : dossier sinistre (1 par incident)
        $sql = "CREATE TABLE {$prefix}sinistres (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            compte_id INT UNSIGNED NOT NULL DEFAULT 1,
            reference_interne VARCHAR(50) NOT NULL DEFAULT '',
            reference_assureur VARCHAR(100) NOT NULL DEFAULT '',
            type VARCHAR(50) NOT NULL DEFAULT 'autre',
            immeuble_id INT UNSIGNED NULL DEFAULT NULL,
            bien_id INT UNSIGNED NULL DEFAULT NULL,
            bail_id INT UNSIGNED NULL DEFAULT NULL,
            assurance_id INT UNSIGNED NULL DEFAULT NULL,
            assureur_nom VARCHAR(150) NOT NULL DEFAULT '',
            assureur_adresse TEXT NULL,
            n_police VARCHAR(100) NOT NULL DEFAULT '',
            date_survenance DATE NULL DEFAULT NULL,
            date_constat DATE NULL DEFAULT NULL,
            date_declaration DATE NULL DEFAULT NULL,
            titre VARCHAR(255) NOT NULL DEFAULT '',
            description LONGTEXT NULL,
            cause_presumee TEXT NULL,
            circonstances TEXT NULL,
            tiers_responsable VARCHAR(255) NOT NULL DEFAULT '',
            tiers_assurance VARCHAR(255) NOT NULL DEFAULT '',
            estimation_dommages DECIMAL(10,2) NULL DEFAULT NULL,
            franchise DECIMAL(10,2) NULL DEFAULT NULL,
            montant_remboursement DECIMAL(10,2) NULL DEFAULT NULL,
            reste_a_charge DECIMAL(10,2) NULL DEFAULT NULL,
            statut VARCHAR(30) NOT NULL DEFAULT 'ouvert',
            notes TEXT NULL,
            cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            modifie_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY compte_id (compte_id),
            UNIQUE KEY uniq_compte_ref (compte_id,reference_interne),
            KEY immeuble_id (immeuble_id),
            KEY bien_id (bien_id),
            KEY bail_id (bail_id),
            KEY assurance_id (assurance_id),
            KEY statut (statut),
            KEY date_survenance (date_survenance)
        ) $charset_collate;";
        dbDelta( $sql );

        // Table : courriers échangés autour d'un sinistre
        $sql = "CREATE TABLE {$prefix}sinistres_courriers (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            compte_id INT UNSIGNED NOT NULL DEFAULT 1,
            sinistre_id INT UNSIGNED NOT NULL,
            sens VARCHAR(20) NOT NULL DEFAULT 'envoye',
            date_courrier DATE NULL DEFAULT NULL,
            modele_slug VARCHAR(80) NOT NULL DEFAULT '',
            objet VARCHAR(255) NOT NULL DEFAULT '',
            corps LONGTEXT NULL,
            variables_json TEXT NULL,
            mode_envoi VARCHAR(30) NOT NULL DEFAULT 'pdf',
            note TEXT NULL,
            cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY compte_id (compte_id),
            KEY sinistre_id (sinistre_id),
            KEY date_courrier (date_courrier)
        ) $charset_collate;";
        dbDelta( $sql );

        // Table : pièces jointes du dossier sinistre (photos, devis, factures, expertises)
        $sql = "CREATE TABLE {$prefix}sinistres_pieces (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            compte_id INT UNSIGNED NOT NULL DEFAULT 1,
            sinistre_id INT UNSIGNED NOT NULL,
            type VARCHAR(50) NOT NULL DEFAULT 'autre',
            libelle VARCHAR(255) NOT NULL DEFAULT '',
            fichier_chemin VARCHAR(500) NULL DEFAULT NULL,
            fichier_url VARCHAR(500) NULL DEFAULT NULL,
            fichier_mime VARCHAR(100) NULL DEFAULT NULL,
            fichier_taille INT UNSIGNED NULL DEFAULT NULL,
            date_piece DATE NULL DEFAULT NULL,
            montant DECIMAL(10,2) NULL DEFAULT NULL,
            note TEXT NULL,
            cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY compte_id (compte_id),
            KEY sinistre_id (sinistre_id),
            KEY type (type)
        ) $charset_collate;";
        dbDelta( $sql );

        // ============================================================
        // v1.1.0 — Comptes (tenants), membres, réglages par compte, journal
        // ============================================================

        $sql = "CREATE TABLE {$prefix}comptes (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            nom VARCHAR(200) NOT NULL DEFAULT '',
            statut VARCHAR(20) NOT NULL DEFAULT 'actif',
            plan VARCHAR(30) NOT NULL DEFAULT 'gratuit',
            plan_expire DATETIME NULL DEFAULT NULL,
            quota_immeubles INT UNSIGNED NOT NULL DEFAULT 1,
            owner_user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            notes TEXT NULL,
            cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            modifie_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY statut (statut),
            KEY owner_user_id (owner_user_id)
        ) $charset_collate;";
        dbDelta( $sql );

        $sql = "CREATE TABLE {$prefix}comptes_membres (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            compte_id INT UNSIGNED NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            role VARCHAR(20) NOT NULL DEFAULT 'collaborateur',
            actif TINYINT(1) NOT NULL DEFAULT 1,
            cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_compte_user (compte_id,user_id),
            KEY user_id (user_id)
        ) $charset_collate;";
        dbDelta( $sql );

        $sql = "CREATE TABLE {$prefix}comptes_reglages (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            compte_id INT UNSIGNED NOT NULL,
            cle VARCHAR(80) NOT NULL,
            valeur LONGTEXT NULL,
            modifie_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_compte_cle (compte_id,cle)
        ) $charset_collate;";
        dbDelta( $sql );

        $sql = "CREATE TABLE {$prefix}journal (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            compte_id INT UNSIGNED NOT NULL DEFAULT 0,
            user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            action VARCHAR(60) NOT NULL DEFAULT '',
            objet_table VARCHAR(60) NOT NULL DEFAULT '',
            objet_id INT UNSIGNED NOT NULL DEFAULT 0,
            detail TEXT NULL,
            ip VARCHAR(45) NOT NULL DEFAULT '',
            cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY compte_date (compte_id,cree_le),
            KEY user_id (user_id)
        ) $charset_collate;";
        dbDelta( $sql );

        // Index UNIQUE globaux devenus composites (dbDelta ajoute mais ne
        // supprime jamais un index) : on retire les anciens à la main.
        self::drop_index_if_exists( $prefix . 'lettres_modeles', 'slug' );
        self::drop_index_if_exists( $prefix . 'sinistres', 'reference_interne' );
    }

    /**
     * Supprime un index s'il existe (idempotent, compatible MySQL ancien).
     */
    private static function drop_index_if_exists( $table, $index ) {
        global $wpdb;
        $exists = $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM information_schema.STATISTICS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND INDEX_NAME = %s",
            $table, $index
        ) );
        if ( $exists ) {
            $wpdb->query( "ALTER TABLE `$table` DROP INDEX `$index`" );
        }
    }

    /**
     * Liste des tables métier portant compte_id (nom court).
     */
    public static function tenant_tables() {
        return array(
            'immeubles', 'exercices', 'biens', 'personnes', 'fournisseurs',
            'baux', 'baux_avenants', 'encaissements', 'mouvements',
            'factures', 'factures_imputations',
            'cles_repartition', 'cles_repartition_lignes',
            'postes_charges', 'postes_charges_lignes',
            'decomptes', 'decomptes_lignes', 'assurances',
            'lettres_modeles', 'lettres_historique',
            'sinistres', 'sinistres_courriers', 'sinistres_pieces',
        );
    }

    /**
     * v1.1.0 — Migration d'une installation 1.0.x vers le modèle « comptes ».
     *
     * Idempotente. Une installation autonome devient le compte 1 :
     *   1. création du compte 1 (nom = créancier ou nom du site) ;
     *   2. compte_id = 1 sur toutes les lignes existantes (la colonne est
     *      créée avec DEFAULT 1 par dbDelta, ceci couvre un ancien défaut) ;
     *   3. réglages gerance_* de wp_options recopiés dans comptes_reglages ;
     *   4. fichiers uploads/gerance/* déplacés dans uploads/gerance/c1/ ;
     *   5. les administrateurs WordPress deviennent membres propriétaires
     *      du compte 1 (les autres utilisateurs autorisés y accèdent via
     *      le repli autonome de Gerance_Tenant).
     */
    public static function migrate_to_comptes() {
        global $wpdb;
        $tc = GERANCE_TABLE_PREFIX . 'comptes';
        $defaut = Gerance_Tenant::COMPTE_DEFAUT;

        $exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $tc WHERE id = %d", $defaut ) );
        if ( ! $exists ) {
            $nom = get_option( 'gerance_creancier_nom', '' );
            if ( $nom === '' ) $nom = get_bloginfo( 'name' );
            $wpdb->query( $wpdb->prepare(
                "INSERT INTO $tc (id, nom, statut, plan, quota_immeubles, owner_user_id) VALUES (%d, %s, 'actif', 'autonome', 999999, 0)",
                $defaut, (string) $nom
            ) );
        }

        // 2. compte_id sur les lignes orphelines (0 ou NULL)
        foreach ( self::tenant_tables() as $short ) {
            $t = GERANCE_TABLE_PREFIX . $short;
            $wpdb->query( $wpdb->prepare(
                "UPDATE $t SET compte_id = %d WHERE compte_id IS NULL OR compte_id = 0", $defaut
            ) );
        }

        // 3. réglages → comptes_reglages (une seule fois)
        if ( ! get_option( 'gerance_reglages_migres' ) ) {
            $tr = GERANCE_TABLE_PREFIX . 'comptes_reglages';
            foreach ( array_keys( Gerance_Settings::fields() ) as $key ) {
                $val = get_option( 'gerance_' . $key, null );
                if ( $val === null || $val === '' ) continue;
                $wpdb->query( $wpdb->prepare(
                    "INSERT INTO $tr (compte_id, cle, valeur) VALUES (%d, %s, %s)
                     ON DUPLICATE KEY UPDATE valeur = VALUES(valeur)",
                    $defaut, $key, maybe_serialize( $val )
                ) );
            }
            update_option( 'gerance_reglages_migres', GERANCE_DB_VERSION, false );
        }

        // 4. fichiers → sous-dossier du compte 1
        self::migrate_uploads_to_compte( $defaut );

        // 5. administrateurs → membres propriétaires
        $tm = GERANCE_TABLE_PREFIX . 'comptes_membres';
        $admins = get_users( array( 'role' => 'administrator', 'fields' => 'ID' ) );
        foreach ( (array) $admins as $uid ) {
            $wpdb->query( $wpdb->prepare(
                "INSERT IGNORE INTO $tm (compte_id, user_id, role, actif) VALUES (%d, %d, 'proprietaire', 1)",
                $defaut, (int) $uid
            ) );
        }
    }

    /**
     * Déplace le contenu historique de uploads/gerance/ dans uploads/gerance/c{id}/.
     * Idempotent : ne touche pas aux dossiers de compte (cN) déjà présents.
     */
    private static function migrate_uploads_to_compte( $compte_id ) {
        $upload = wp_upload_dir();
        $base = trailingslashit( $upload['basedir'] ) . 'gerance/';
        if ( ! is_dir( $base ) ) return;
        $target = $base . 'c' . (int) $compte_id . '/';
        if ( ! is_dir( $target ) ) wp_mkdir_p( $target );
        foreach ( scandir( $base ) as $entry ) {
            if ( $entry === '.' || $entry === '..' ) continue;
            if ( preg_match( '/^c\d+$/', $entry ) ) continue;
            if ( in_array( $entry, array( '.htaccess', 'index.html' ), true ) ) continue;
            $src = $base . $entry;
            $dst = $target . $entry;
            if ( file_exists( $dst ) ) continue;
            @rename( $src, $dst );
        }

        // Chemins absolus stockés en base (PDF de baux, avenants, pièces de
        // sinistres) : on les fait suivre. Idempotent (REPLACE ne touche pas
        // un chemin déjà sous cN/).
        global $wpdb;
        $old = $base;
        $new = $target;
        foreach ( array(
            array( 'baux', 'pdf_signe_chemin' ),
            array( 'baux_avenants', 'document_path' ),
            array( 'sinistres_pieces', 'fichier_chemin' ),
        ) as $tc ) {
            $t = GERANCE_TABLE_PREFIX . $tc[0];
            $col = $tc[1];
            $wpdb->query( $wpdb->prepare(
                "UPDATE $t SET $col = REPLACE($col, %s, %s) WHERE compte_id = %d AND $col LIKE %s AND $col NOT LIKE %s",
                $old, $new, (int) $compte_id, $wpdb->esc_like( $old ) . '%', $wpdb->esc_like( $new ) . '%'
            ) );
        }
        $upload_url = trailingslashit( $upload['baseurl'] ) . 'gerance/';
        $t = GERANCE_TABLE_PREFIX . 'sinistres_pieces';
        $wpdb->query( $wpdb->prepare(
            "UPDATE $t SET fichier_url = REPLACE(fichier_url, %s, %s) WHERE compte_id = %d AND fichier_url LIKE %s AND fichier_url NOT LIKE %s",
            $upload_url, $upload_url . 'c' . (int) $compte_id . '/', (int) $compte_id,
            $wpdb->esc_like( $upload_url ) . '%', $wpdb->esc_like( $upload_url . 'c' ) . '%'
        ) );
    }

    /**
     * Pré-remplit les modèles de lettres au premier déploiement.
     * Idempotent : ne touche pas aux modèles existants (l'utilisateur peut les éditer).
     * N'ajoute un modèle que s'il n'existe pas déjà avec ce slug.
     */
    public static function seed_lettres_modeles( $compte_id = null ) {
        global $wpdb;
        $table = GERANCE_TABLE_PREFIX . 'lettres_modeles';
        $compte_id = $compte_id === null ? Gerance_Tenant::id() : (int) $compte_id;
        if ( ! $compte_id ) return;

        $modeles = self::default_lettres_modeles();
        foreach ( $modeles as $m ) {
            $exists = $wpdb->get_var( $wpdb->prepare(
                "SELECT id FROM $table WHERE compte_id = %d AND slug = %s LIMIT 1", $compte_id, $m['slug']
            ) );
            if ( $exists ) continue;
            $m['compte_id'] = $compte_id;
            $wpdb->insert( $table, $m );
        }
    }

    /**
     * Catalogue des modèles par défaut (livraison v0.7.0 : 3 lettres impayés).
     */
    private static function default_lettres_modeles() {
        return array(
            // ============================================================
            // 1) RAPPEL AMIABLE DE LOYER IMPAYÉ
            // ============================================================
            array(
                'slug'        => 'rappel_loyer_amiable',
                'categorie'   => 'impayes',
                'titre'       => 'Rappel amiable de loyer impayé',
                'description' => '1ère relance courtoise envoyée environ 10-15 jours après l\'échéance impayée.',
                'objet'       => 'Rappel : loyer du mois de {{mois_concerne}} en suspens',
                'recommande'  => 0,
                'ordre'       => 10,
                'corps'       => "Cher {{civilite}} {{locataire_prenom}},\n\n"
                               . "Sauf erreur ou versement croisé avec ce courrier, nous n'avons pas reçu à ce jour le règlement de votre loyer du mois de {{mois_concerne}}, pour un montant total de {{montant_du}} CHF (loyer net {{loyer_net}} CHF + acompte de charges {{acompte_charges}} CHF).\n\n"
                               . "Nous vous prions de bien vouloir régulariser cette situation dans les meilleurs délais, en utilisant le bulletin QR-facture qui vous a été remis, ou par virement direct à l'IBAN {{creancier_iban}}.\n\n"
                               . "Si le règlement nous est parvenu entre-temps, nous vous remercions de considérer ce courrier comme nul et non avenu.\n\n"
                               . "Pour toute difficulté ou question, n'hésitez pas à nous contacter directement afin que nous puissions examiner ensemble la situation.\n\n"
                               . "Nous vous adressons nos cordiales salutations.",
                'mentions_legales' => null,
            ),

            // ============================================================
            // 2) MISE EN DEMEURE (Art. 257d CO)
            // ============================================================
            array(
                'slug'        => 'mise_en_demeure_257d',
                'categorie'   => 'impayes',
                'titre'       => 'Mise en demeure de payer (Art. 257d CO)',
                'description' => 'Mise en demeure formelle avec délai minimum de 30 jours et menace de résiliation. À envoyer en recommandé après un rappel amiable resté sans effet. Indispensable pour pouvoir ensuite résilier le bail pour défaut de paiement.',
                'objet'       => 'Mise en demeure de payer — Art. 257d CO',
                'recommande'  => 1,
                'ordre'       => 20,
                'corps'       => "Cher {{civilite}} {{locataire_prenom}},\n\n"
                               . "Malgré notre précédent rappel, nous constatons qu'à ce jour les loyers et acomptes de charges suivants restent impayés :\n\n"
                               . "{{detail_impaye}}\n\n"
                               . "Total dû : {{montant_du}} CHF.\n\n"
                               . "Par la présente, nous vous mettons formellement en demeure, conformément à l'article 257d du Code des obligations, de vous acquitter de l'intégralité de cette somme dans un délai de TRENTE JOURS à compter de la réception du présent courrier, soit au plus tard le {{date_limite_paiement}}.\n\n"
                               . "Le règlement peut être effectué par virement à l'IBAN {{creancier_iban}}, en mentionnant impérativement votre nom et la période concernée.\n\n"
                               . "À défaut de paiement dans le délai imparti, nous nous réservons le droit de résilier votre bail conformément à l'article 257d alinéa 2 CO, avec un préavis minimal de trente jours pour la fin d'un mois, sans préjudice de toute autre action légale.\n\n"
                               . "Nous espérons toutefois que vous saurez régulariser cette situation rapidement et restons à votre disposition si vous souhaitez convenir d'un arrangement de paiement.\n\n"
                               . "Nous vous adressons nos salutations distinguées.",
                'mentions_legales' => "Envoi recommandé. Conservez la preuve d'envoi et l'accusé de réception.\n"
                               . "Référence légale : Art. 257d CO (Code des obligations suisse).\n"
                               . "Le délai de 30 jours court à compter de la réception effective de la lettre par le locataire, pas de son envoi.",
            ),

            // ============================================================
            // 3) RÉSILIATION EXTRAORDINAIRE POUR DÉFAUT DE PAIEMENT
            // ============================================================
            array(
                'slug'        => 'resiliation_extraordinaire_257d',
                'categorie'   => 'impayes',
                'titre'       => 'Résiliation extraordinaire pour défaut de paiement (Art. 257d al. 2 CO)',
                'description' => 'Résiliation du bail après échec de la mise en demeure 257d. Préavis minimum 30 jours pour la fin d\'un mois. À envoyer en recommandé. ATTENTION : doit obligatoirement utiliser la formule officielle cantonale agréée pour être valide.',
                'objet'       => 'Résiliation du bail pour défaut de paiement — Art. 257d al. 2 CO',
                'recommande'  => 1,
                'ordre'       => 30,
                'corps'       => "Cher {{civilite}} {{locataire_prenom}},\n\n"
                               . "Par lettre recommandée du {{date_mise_en_demeure}}, nous vous avons mis en demeure de régler les loyers et acomptes impayés s'élevant à {{montant_du}} CHF, en vous accordant un délai de trente jours.\n\n"
                               . "À ce jour, le délai est échu et le paiement intégral n'est toujours pas parvenu sur notre compte.\n\n"
                               . "En conséquence, et en application de l'article 257d alinéa 2 du Code des obligations, NOUS RÉSILIONS PAR LA PRÉSENTE votre bail portant sur l'objet :\n\n"
                               . "{{bien_designation}}\n"
                               . "{{immeuble_adresse}}\n"
                               . "{{immeuble_code_postal}} {{immeuble_ville}}\n\n"
                               . "AVEC EFFET AU {{date_fin_bail}}.\n\n"
                               . "Vous voudrez bien restituer les locaux dans un état conforme à l'inventaire de sortie au plus tard à cette date, et nous remettre l'intégralité des clés.\n\n"
                               . "Cette résiliation ne dispense pas du paiement intégral des arriérés, ni des loyers échus jusqu'à la libération effective des locaux. Nous nous réservons par ailleurs tous nos droits, notamment quant aux dommages-intérêts éventuels.\n\n"
                               . "Vous disposez de la faculté de contester cette résiliation devant l'autorité de conciliation compétente dans un délai de trente jours à compter de la réception du présent congé, conformément à l'article 273 al. 1 CO.\n\n"
                               . "L'autorité de conciliation compétente est la suivante :\n"
                               . "{{autorite_conciliation}}\n\n"
                               . "Nous vous adressons nos salutations distinguées.",
                'mentions_legales' => "ATTENTION — VALIDITÉ FORMELLE\n"
                               . "Pour être pleinement valide, la résiliation doit OBLIGATOIREMENT être notifiée sur la formule officielle agréée par le canton (Art. 266l al. 2 CO).\n"
                               . "À demander auprès de l'autorité cantonale compétente (en Suisse romande, généralement le Service de la consommation, le Bureau de conciliation, ou auprès de votre régie). Chaque canton dispose de sa propre formule.\n"
                               . "À chaque conjoint (Art. 266n CO) : si le bail porte sur le logement de la famille, la résiliation doit être notifiée séparément à chacun des conjoints.\n"
                               . "Envoi obligatoirement en recommandé. Conservez la preuve d'envoi.",
            ),

            // ============================================================
            // INFORMATION — AJUSTEMENT DES PÉRIODES DE DÉCOMPTE DE CHARGES
            // ============================================================
            array(
                'slug'        => 'info_ajustement_periode_charges',
                'categorie'   => 'autre',
                'titre'       => 'Information — ajustement des périodes de décompte de charges',
                'description' => 'Courrier explicatif lors de la reprise en gestion directe : transition de la période de décompte des charges (12 mois de l\'ancienne gérance → un décompte de recadrage sur 11 mois → périodes annuelles décalées d\'un mois). Modèle informatif, entêtes auto-remplies.',
                'objet'       => 'Ajustement des périodes de décompte des charges — {{immeuble_nom}}',
                'recommande'  => 0,
                'ordre'       => 90,
                'corps'       => "Madame, Monsieur,\n\n"
                               . "Depuis la reprise en gestion directe de l'immeuble {{immeuble_nom}}, nous simplifions le décompte des charges et souhaitons vous en informer en toute transparence.\n\n"
                               . "Jusqu'à présent, les charges de votre logement ({{bien_designation}}) étaient décomptées sur une période de douze mois, telle qu'établie par l'ancienne gérance.\n\n"
                               . "Afin d'aligner nos décomptes sur les périodes réelles de facturation de nos fournisseurs — en particulier les relevés Viteos (chauffage, eau, électricité) —, le prochain décompte de charges portera exceptionnellement sur onze mois. Cet ajustement unique nous permet de travailler sur des chiffres réels, sans recourir à des calculs de proratisation complexes et sources d'erreurs.\n\n"
                               . "Par la suite, les décomptes reprendront un rythme annuel normal de douze mois, simplement décalé d'un mois par rapport aux périodes actuelles.\n\n"
                               . "Vos acomptes mensuels de charges restent inchangés : seule la période de référence du décompte est adaptée. Aucune démarche n'est requise de votre part.\n\n"
                               . "Nous restons à votre disposition pour tout complément d'information.\n\n"
                               . "Nous vous prions d'agréer, Madame, Monsieur, l'expression de nos salutations distinguées.",
                'mentions_legales' => null,
            ),

            // ============================================================
            // PHASE 7.1 — MODIFICATIONS DE LOYER
            // ============================================================

            // 4) HAUSSE DE LOYER
            array(
                'slug'        => 'hausse_loyer',
                'categorie'   => 'loyer',
                'titre'       => 'Notification de hausse de loyer (formule officielle)',
                'description' => 'Avis de majoration du loyer. Préavis minimum 10 jours avant le début du délai de résiliation (Art. 269d CO). ATTENTION : doit obligatoirement utiliser la formule officielle cantonale agréée.',
                'objet'       => 'Notification de majoration du loyer dès le {{date_prise_effet}}',
                'recommande'  => 1,
                'ordre'       => 40,
                'corps'       => "Cher {{civilite}} {{locataire_prenom}},\n\n"
                               . "Conformément à l'article 269d du Code des obligations, nous vous notifions par la présente une majoration du loyer mensuel net de votre logement :\n\n"
                               . "{{bien_designation}}\n"
                               . "{{immeuble_adresse}} — {{immeuble_code_postal}} {{immeuble_ville}}\n\n"
                               . "Loyer actuel : {{loyer_net}} CHF par mois\n"
                               . "Nouveau loyer : {{nouveau_loyer}} CHF par mois\n"
                               . "Différence : + {{difference}} CHF par mois\n\n"
                               . "Cette majoration prendra effet à compter du {{date_prise_effet}}.\n\n"
                               . "MOTIVATION DE LA HAUSSE :\n\n"
                               . "{{motivation_hausse}}\n\n"
                               . "Vous disposez du droit de contester cette majoration devant l'autorité de conciliation compétente dans un délai de TRENTE JOURS à compter de la réception du présent avis (Art. 270b CO).\n\n"
                               . "L'autorité de conciliation compétente est :\n"
                               . "{{autorite_conciliation}}\n\n"
                               . "À défaut de contestation dans ce délai, la majoration sera réputée acceptée.\n\n"
                               . "Nous vous adressons nos salutations distinguées.",
                'mentions_legales' => "ATTENTION — FORMULE OFFICIELLE OBLIGATOIRE\n"
                               . "Une majoration de loyer notifiée par lettre simple est NULLE. Vous DEVEZ utiliser la formule officielle cantonale agréée (Art. 269d al. 1 + Art. 266l al. 2 CO).\n"
                               . "À demander à l'autorité cantonale compétente.\n"
                               . "Préavis : minimum 10 jours avant le début du délai de résiliation (en pratique, 4 mois et 10 jours avant la prochaine échéance pour un bail de logement avec délai trimestriel).\n"
                               . "Motivation : la cause de la hausse (travaux, hausse charges, adaptation taux hypothécaire, etc.) DOIT être indiquée précisément, sous peine de nullité.\n"
                               . "Envoi obligatoirement en recommandé.",
            ),

            // 5) BAISSE DE LOYER
            array(
                'slug'        => 'baisse_loyer',
                'categorie'   => 'loyer',
                'titre'       => 'Notification de baisse de loyer',
                'description' => 'Avis de diminution du loyer (suite à une demande du locataire, baisse du taux hypothécaire, etc.). Pas de formule officielle obligatoire mais préavis recommandé.',
                'objet'       => 'Notification de baisse de loyer dès le {{date_prise_effet}}',
                'recommande'  => 0,
                'ordre'       => 50,
                'corps'       => "Cher {{civilite}} {{locataire_prenom}},\n\n"
                               . "Faisant suite à {{contexte_baisse}}, nous avons le plaisir de vous informer d'une diminution du loyer mensuel net de votre logement :\n\n"
                               . "{{bien_designation}}\n"
                               . "{{immeuble_adresse}} — {{immeuble_code_postal}} {{immeuble_ville}}\n\n"
                               . "Loyer actuel : {{loyer_net}} CHF par mois\n"
                               . "Nouveau loyer : {{nouveau_loyer}} CHF par mois\n"
                               . "Différence : − {{difference}} CHF par mois\n\n"
                               . "Cette diminution prendra effet à compter du {{date_prise_effet}}.\n\n"
                               . "Vos prochaines factures mensuelles seront établies au nouveau montant. Aucune démarche n'est requise de votre part.\n\n"
                               . "Nous vous adressons nos cordiales salutations.",
                'mentions_legales' => "La baisse de loyer ne requiert pas la formule officielle (à la différence de la hausse).\n"
                               . "Toutefois, si la baisse est consentie en réponse à une demande formelle du locataire, conservez la trace écrite de l'accord.\n"
                               . "Si la baisse résulte d'un mouvement automatique (taux hypothécaire), notez précisément la base de calcul pour pouvoir la justifier en cas de futur litige.",
            ),

            // 6) MODIFICATION DE L'ACOMPTE DE CHARGES
            array(
                'slug'        => 'modification_acompte_charges',
                'categorie'   => 'loyer',
                'titre'       => 'Notification de modification de l\'acompte de charges',
                'description' => 'Ajustement de l\'acompte mensuel suite à un décompte annuel (hausse ou baisse). Pas de formule officielle obligatoire si la part du loyer net est inchangée.',
                'objet'       => 'Ajustement de l\'acompte mensuel de charges dès le {{date_prise_effet}}',
                'recommande'  => 0,
                'ordre'       => 60,
                'corps'       => "Cher {{civilite}} {{locataire_prenom}},\n\n"
                               . "Suite au décompte annuel des charges de l'exercice {{annee_decompte}}, nous constatons que vos acomptes mensuels actuels ne correspondent plus à la charge effective. Aussi, nous procédons à un ajustement de votre acompte mensuel pour charges et accessoires :\n\n"
                               . "{{bien_designation}}\n"
                               . "{{immeuble_adresse}} — {{immeuble_code_postal}} {{immeuble_ville}}\n\n"
                               . "Acompte actuel : {{acompte_charges}} CHF par mois\n"
                               . "Nouvel acompte : {{nouveau_acompte}} CHF par mois\n"
                               . "Différence : {{difference_signed}} CHF par mois\n\n"
                               . "Le loyer net reste inchangé à {{loyer_net}} CHF par mois.\n"
                               . "Votre nouvelle facture mensuelle totale sera ainsi de {{nouveau_total}} CHF.\n\n"
                               . "Cet ajustement prendra effet à compter du {{date_prise_effet}}.\n\n"
                               . "Cette modification vise uniquement à ajuster les provisions mensuelles à la réalité des charges. Le décompte annuel continuera de régulariser les éventuels écarts.\n\n"
                               . "Nous restons à votre disposition pour toute question.\n\n"
                               . "Nous vous adressons nos cordiales salutations.",
                'mentions_legales' => "L'ajustement de l'acompte (sans modification du loyer net) ne nécessite généralement pas de formule officielle.\n"
                               . "Cependant, certains cantons et tribunaux exigent la formule officielle pour TOUTE modification du contenu du bail. En cas de doute, utiliser la formule officielle par prudence.\n"
                               . "Préavis recommandé : 1 à 2 mois avant la prise d'effet.\n"
                               . "Si la hausse de l'acompte est conséquente, joindre une copie du décompte annuel pour justifier l'ajustement.",
            ),

            // 7) HAUSSE TAUX HYPOTHÉCAIRE
            array(
                'slug'        => 'hausse_taux_hypothecaire',
                'categorie'   => 'loyer',
                'titre'       => 'Avis d\'augmentation suite à hausse du taux hypothécaire',
                'description' => 'Cas particulier de hausse de loyer motivée par une augmentation du taux hypothécaire de référence (Art. 13 OBLF). Formule officielle obligatoire.',
                'objet'       => 'Adaptation du loyer suite à la hausse du taux hypothécaire de référence',
                'recommande'  => 1,
                'ordre'       => 70,
                'corps'       => "Cher {{civilite}} {{locataire_prenom}},\n\n"
                               . "Le taux hypothécaire de référence publié par l'Office fédéral du logement (OFL) a été relevé, passant de {{taux_ancien}} % à {{taux_nouveau}} %.\n\n"
                               . "Conformément à l'article 13 de l'Ordonnance sur le bail à loyer (OBLF) et aux articles 269 ss du Code des obligations, cette hausse autorise une adaptation proportionnelle du loyer.\n\n"
                               . "En conséquence, nous adaptons le loyer mensuel net de votre logement :\n\n"
                               . "{{bien_designation}}\n"
                               . "{{immeuble_adresse}} — {{immeuble_code_postal}} {{immeuble_ville}}\n\n"
                               . "Loyer actuel : {{loyer_net}} CHF par mois\n"
                               . "Nouveau loyer : {{nouveau_loyer}} CHF par mois\n"
                               . "Différence : + {{difference}} CHF par mois (soit {{pct_hausse}} %)\n\n"
                               . "Cette adaptation prendra effet à compter du {{date_prise_effet}}.\n\n"
                               . "BASE DE CALCUL :\n"
                               . "Taux ancien : {{taux_ancien}} %\n"
                               . "Taux nouveau : {{taux_nouveau}} %\n"
                               . "Hausse autorisée par 1/4 de point : ~3 %\n"
                               . "{{detail_calcul}}\n\n"
                               . "Vous disposez du droit de contester cette adaptation devant l'autorité de conciliation compétente dans un délai de TRENTE JOURS à compter de la réception du présent avis (Art. 270b CO).\n\n"
                               . "Autorité de conciliation :\n"
                               . "{{autorite_conciliation}}\n\n"
                               . "Nous vous adressons nos salutations distinguées.",
                'mentions_legales' => "FORMULE OFFICIELLE OBLIGATOIRE — comme toute hausse de loyer.\n"
                               . "Préavis : minimum 10 jours avant le début du délai de résiliation.\n"
                               . "Vérifier le taux de référence applicable au moment de la conclusion ou de la dernière adaptation du loyer.\n"
                               . "Hausse autorisée : environ 3 % par quart de point d'augmentation du taux. En cas de baisse passée non répercutée, déduire d'abord ces baisses dues.\n"
                               . "Conserver le détail du calcul (taux historiques, dates, adaptations antérieures) en cas de contestation.",
            ),

            // ============================================================
            // PHASE 7.2 — VIE DU BAIL
            // ============================================================

            // 8) LETTRE DE BIENVENUE NOUVEAU LOCATAIRE
            array(
                'slug'        => 'bienvenue_nouveau_locataire',
                'categorie'   => 'bail',
                'titre'       => 'Lettre de bienvenue nouveau locataire',
                'description' => 'Courrier d\'accueil cordial envoyé peu avant l\'entrée du nouveau locataire dans les locaux. Rappelle la date d\'état des lieux d\'entrée et les informations pratiques.',
                'objet'       => 'Bienvenue dans votre nouveau logement',
                'recommande'  => 0,
                'ordre'       => 80,
                'corps'       => "Cher {{civilite}} {{locataire_prenom}},\n\n"
                               . "Nous avons le plaisir de vous souhaiter la bienvenue dans votre nouveau logement :\n\n"
                               . "{{bien_designation}}\n"
                               . "{{immeuble_adresse}} — {{immeuble_code_postal}} {{immeuble_ville}}\n\n"
                               . "ÉTAT DES LIEUX D'ENTRÉE\n\n"
                               . "Nous procéderons ensemble à l'état des lieux d'entrée le :\n"
                               . "{{date_edl_entree}} à {{heure_edl_entree}}\n\n"
                               . "Lors de cet état des lieux, nous établirons un inventaire précis du logement (parois, sols, équipements). Ce document signé par les deux parties servira de référence à la sortie. Nous vous remettrons également les clés du logement.\n\n"
                               . "Nous vous prions d'apporter une pièce d'identité.\n\n"
                               . "INFORMATIONS PRATIQUES\n\n"
                               . "Loyer mensuel net : {{loyer_net}} CHF\n"
                               . "Acompte mensuel charges : {{acompte_charges}} CHF\n"
                               . "Total mensuel : {{mensuel_total}} CHF\n"
                               . "Échéance : 1er de chaque mois\n\n"
                               . "Nous vous remettrons lors de l'état des lieux les bulletins de versement QR pour les premiers mois.\n\n"
                               . "Pour toute urgence (panne, dégât d'eau, etc.), vous pourrez nous contacter directement à l'adresse ou au numéro indiqués sur votre bail. Pour les sinistres assurance, l'assurance bâtiment de l'immeuble est gérée par nos soins ; vous devrez en revanche souscrire votre propre assurance responsabilité civile et ménage.\n\n"
                               . "Nous nous réjouissons de vous accueillir et restons à votre disposition pour toute question.\n\n"
                               . "Nous vous adressons nos cordiales salutations et formons les meilleurs vœux pour cette nouvelle étape.",
                'mentions_legales' => "Préparer l'état des lieux d'entrée : grille vierge, appareil photo, plan du logement.\n"
                               . "Rappeler au locataire la nécessité d'une assurance RC + ménage. Lui demander une copie de l'attestation lors de l'EDL.\n"
                               . "Remettre clés contre signature d'un reçu (nombre exact de clés, badges, télécommandes).",
            ),

            // 9) CONFIRMATION D'ÉTAT DES LIEUX
            array(
                'slug'        => 'confirmation_edl',
                'categorie'   => 'edl',
                'titre'       => 'Confirmation d\'état des lieux',
                'description' => 'Courrier accompagnant l\'état des lieux signé (entrée ou sortie). Rappelle les défauts constatés et les éventuels travaux à réaliser.',
                'objet'       => 'Confirmation de l\'état des lieux du {{date_edl}}',
                'recommande'  => 0,
                'ordre'       => 90,
                'corps'       => "Cher {{civilite}} {{locataire_prenom}},\n\n"
                               . "Faisant suite à notre rencontre du {{date_edl}}, nous vous adressons en annexe le procès-verbal d'état des lieux {{type_edl}} de votre logement :\n\n"
                               . "{{bien_designation}}\n"
                               . "{{immeuble_adresse}} — {{immeuble_code_postal}} {{immeuble_ville}}\n\n"
                               . "Ce document récapitule l'état du logement à la date de l'inspection. Veuillez le relire attentivement et nous le retourner signé dans un délai de DIX JOURS si vous n'y voyez pas d'objection.\n\n"
                               . "À défaut de retour signé dans ce délai, et conformément à l'usage, l'inventaire sera réputé accepté en l'état.\n\n"
                               . "{{observations_edl}}\n\n"
                               . "{{travaux_a_realiser}}\n\n"
                               . "Pour toute question ou observation complémentaire, n'hésitez pas à nous contacter.\n\n"
                               . "Nous vous adressons nos cordiales salutations.",
                'mentions_legales' => "L'état des lieux écrit, signé par les deux parties, est la preuve essentielle en cas de litige sur l'état du logement.\n"
                               . "Le locataire dispose d'un délai de signalement raisonnable (généralement 10 jours) pour faire remonter des défauts non vus à l'EDL d'entrée (Art. 256, 258 CO).\n"
                               . "Pour l'EDL de sortie : conserver photos datées, factures de remise en état, et documenter précisément ce qui relève de l'usure normale (à charge du bailleur) vs l'usage anormal/dommages (à charge du locataire).",
            ),

            // 10) RESTITUTION CAUTION
            array(
                'slug'        => 'restitution_caution',
                'categorie'   => 'bail',
                'titre'       => 'Restitution de la caution avec décompte final',
                'description' => 'Courrier de restitution de la caution après la sortie du locataire et l\'état des lieux de sortie. Détaille les éventuelles retenues.',
                'objet'       => 'Restitution de la garantie de loyer — décompte final',
                'recommande'  => 0,
                'ordre'       => 100,
                'corps'       => "Cher {{civilite}} {{locataire_prenom}},\n\n"
                               . "Faisant suite à la fin de votre bail au {{date_fin_bail}} concernant le logement :\n\n"
                               . "{{bien_designation}}\n"
                               . "{{immeuble_adresse}} — {{immeuble_code_postal}} {{immeuble_ville}}\n\n"
                               . "et à l'état des lieux de sortie effectué le {{date_edl_sortie}}, nous vous adressons par la présente le décompte final relatif à la restitution de votre garantie de loyer.\n\n"
                               . "DÉCOMPTE FINAL\n\n"
                               . "Caution versée à l'origine : {{caution_montant}} CHF\n\n"
                               . "Retenues éventuelles :\n"
                               . "{{detail_retenues}}\n\n"
                               . "Sous-total retenues : {{total_retenues}} CHF\n\n"
                               . "MONTANT À RESTITUER : {{montant_restitution}} CHF\n\n"
                               . "Ce montant vous sera versé par virement bancaire dans un délai de 10 jours sur le compte que vous voudrez bien nous communiquer (IBAN + titulaire).\n\n"
                               . "{{commentaire_libre}}\n\n"
                               . "Si la caution était déposée sur un compte bancaire à votre nom (compte bloqué de garantie de loyer), nous procéderons à la libération du compte auprès de l'établissement bancaire. Vous récupérerez le solde plus les intérêts directement de la banque.\n\n"
                               . "Nous vous remercions pour la durée passée dans nos locaux et vous adressons nos cordiales salutations.",
                'mentions_legales' => "La restitution doit intervenir dans un délai raisonnable (en pratique : 1 à 3 mois après la sortie, selon l'avancement des éventuelles réparations).\n"
                               . "Si la caution est sur un compte bancaire bloqué (Art. 257e CO) : le bailleur ne peut prélever sans accord du locataire OU jugement OU sentence arbitrale OU passage devant l'autorité de conciliation.\n"
                               . "Si la caution est versée en main du bailleur : prudence — toute retenue doit être justifiée par devis/factures de remise en état.\n"
                               . "Distinguer scrupuleusement : USURE NORMALE (à charge du bailleur, pas de retenue) vs DOMMAGES / USAGE ANORMAL (à charge du locataire, retenue justifiée).",
            ),

            // 11) RÉSILIATION ORDINAIRE (3 mois à l'échéance)
            array(
                'slug'        => 'resiliation_ordinaire',
                'categorie'   => 'bail',
                'titre'       => 'Résiliation ordinaire du bail (3 mois à l\'échéance)',
                'description' => 'Congé donné par le bailleur sans motif de défaut, à respecter le préavis contractuel ou légal (généralement 3 mois pour la prochaine échéance). Formule officielle obligatoire.',
                'objet'       => 'Résiliation ordinaire de votre bail au {{date_fin_bail}}',
                'recommande'  => 1,
                'ordre'       => 110,
                'corps'       => "Cher {{civilite}} {{locataire_prenom}},\n\n"
                               . "Par la présente, nous vous notifions la résiliation ordinaire de votre bail portant sur :\n\n"
                               . "{{bien_designation}}\n"
                               . "{{immeuble_adresse}} — {{immeuble_code_postal}} {{immeuble_ville}}\n\n"
                               . "Conformément aux termes du bail et aux dispositions légales applicables (Art. 266c CO pour un bail de logement), votre bail prendra fin au {{date_fin_bail}}, soit avec un préavis de {{preavis_mois}} mois à la prochaine échéance contractuelle.\n\n"
                               . "MOTIVATION DE LA RÉSILIATION\n\n"
                               . "{{motivation_resiliation}}\n\n"
                               . "MODALITÉS DE LIBÉRATION\n\n"
                               . "Vous voudrez bien restituer les locaux dans un état conforme à votre état des lieux d'entrée, en tenant compte de l'usure normale, au plus tard à la date d'échéance ci-dessus indiquée.\n\n"
                               . "L'état des lieux de sortie sera fixé d'un commun accord. Nous vous remercions de bien vouloir nous proposer plusieurs créneaux dans les semaines précédant la date de fin de bail.\n\n"
                               . "Nous procéderons à la remise des clés et au décompte de votre garantie de loyer suivant cet état des lieux.\n\n"
                               . "DROIT DE CONTESTATION\n\n"
                               . "Vous disposez du droit de contester cette résiliation, ainsi que de demander une prolongation du bail (Art. 272 ss CO), devant l'autorité de conciliation compétente, dans un délai de TRENTE JOURS à compter de la réception du présent congé.\n\n"
                               . "Autorité de conciliation :\n"
                               . "{{autorite_conciliation}}\n\n"
                               . "Nous vous adressons nos salutations distinguées.",
                'mentions_legales' => "ATTENTION — FORMULE OFFICIELLE OBLIGATOIRE\n"
                               . "Pour un bail de logement (par opposition à un bail commercial), la résiliation par le bailleur DOIT être notifiée sur la formule officielle agréée par le canton (Art. 266l al. 2 CO).\n"
                               . "À demander à l'autorité cantonale compétente.\n"
                               . "Préavis légal : 3 mois pour la fin d'un terme contractuel (Art. 266c CO).\n"
                               . "Art. 266n CO : pour un logement de famille, notification SÉPARÉE à chaque conjoint, sous peine de nullité.\n"
                               . "La résiliation ne nécessite pas d'être motivée par écrit, MAIS le bailleur DOIT pouvoir indiquer le motif à la demande du locataire (Art. 271 CO). Sinon, la résiliation peut être annulée pour abus.\n"
                               . "Envoi obligatoirement en recommandé.",
            ),

            // 12) RAPPEL RESPECT DU RÈGLEMENT DE MAISON
            array(
                'slug'        => 'rappel_reglement_maison',
                'categorie'   => 'reglement',
                'titre'       => 'Rappel de respect du règlement de maison',
                'description' => 'Courrier amiable pour rappeler une règle du règlement de maison (bruit, escaliers, déchets, animaux, etc.) suite à des écarts constatés. Préalable à une mise en demeure formelle si récidive.',
                'objet'       => 'Rappel concernant le respect du règlement de l\'immeuble',
                'recommande'  => 0,
                'ordre'       => 120,
                'corps'       => "Cher {{civilite}} {{locataire_prenom}},\n\n"
                               . "Nous nous permettons de vous adresser ce courrier suite à des observations concernant le respect du règlement de maison de l'immeuble :\n\n"
                               . "{{immeuble_adresse}} — {{immeuble_code_postal}} {{immeuble_ville}}\n\n"
                               . "FAITS OBSERVÉS\n\n"
                               . "{{description_faits}}\n\n"
                               . "Nous attirons votre attention sur le fait que ce type de comportement, signalé par {{source_signalement}}, perturbe la vie en communauté de l'immeuble et n'est pas conforme au règlement applicable, dont une copie vous a été remise lors de la signature de votre bail.\n\n"
                               . "RAPPEL DES RÈGLES APPLICABLES\n\n"
                               . "{{regles_concernees}}\n\n"
                               . "Nous comptons sur votre compréhension et votre coopération pour que cette situation ne se reproduise pas. Nous sommes convaincus qu'un simple rappel suffira.\n\n"
                               . "Si toutefois ces faits venaient à se répéter, nous serions contraints d'envisager des mesures plus formelles (mise en demeure, voire résiliation pour violation grave des devoirs du locataire au sens des Art. 257f et 266g CO).\n\n"
                               . "Nous restons à votre disposition pour en discuter de vive voix si vous le souhaitez. Une rencontre permet souvent de désamorcer les malentendus.\n\n"
                               . "Nous vous adressons nos cordiales salutations.",
                'mentions_legales' => "Ce courrier est UN RAPPEL AMIABLE, pas une mise en demeure formelle.\n"
                               . "En cas de récidive, passer à une mise en demeure formelle écrite avec délai (Art. 257f al. 3 CO) avant d'envisager une résiliation extraordinaire.\n"
                               . "Documenter scrupuleusement les faits (dates, heures, témoins, photos si pertinent) pour pouvoir les invoquer plus tard si besoin.\n"
                               . "Respecter la vie privée du locataire et la proportionnalité de la réaction. Un dialogue de voisinage règle souvent plus efficacement qu'un courrier.",
            ),

            // ============================================================
            // PHASE 8.0 — SINISTRES / ASSURANCES
            // ============================================================

            // 13) DÉCLARATION DE SINISTRE
            array(
                'slug'        => 'sinistre_declaration',
                'categorie'   => 'sinistres',
                'titre'       => 'Déclaration de sinistre à l\'assurance',
                'description' => 'Déclaration initiale d\'un sinistre auprès de l\'assureur bâtiment, RC, dégâts d\'eau, vol, etc. À envoyer dans les meilleurs délais après la survenance, en règle générale 5 à 14 jours selon la police.',
                'objet'       => 'Déclaration de sinistre — Police n° {{n_police}} — {{type_sinistre}}',
                'recommande'  => 0,
                'ordre'       => 200,
                'corps'       => "Madame, Monsieur,\n\n"
                               . "Nous avons l'obligation de vous déclarer le sinistre suivant, survenu sur un bien couvert par la police n° {{n_police}} dont nous sommes titulaires.\n\n"
                               . "RÉFÉRENCES DU CONTRAT\n\n"
                               . "Compagnie : {{assureur_nom}}\n"
                               . "Police n° : {{n_police}}\n"
                               . "Souscripteur : {{creancier_nom}}\n"
                               . "Objet assuré : {{bien_designation}}\n"
                               . "Adresse : {{immeuble_adresse}}, {{immeuble_code_postal}} {{immeuble_ville}}\n\n"
                               . "DESCRIPTION DU SINISTRE\n\n"
                               . "Date et heure de survenance : {{date_survenance}}\n"
                               . "Date de constat : {{date_constat}}\n"
                               . "Type de sinistre : {{type_sinistre}}\n\n"
                               . "Description des faits et des dommages :\n\n"
                               . "{{description_sinistre}}\n\n"
                               . "Cause présumée :\n\n"
                               . "{{cause_presumee}}\n\n"
                               . "Circonstances :\n\n"
                               . "{{circonstances}}\n\n"
                               . "TIERS IMPLIQUÉS\n\n"
                               . "{{tiers_implications}}\n\n"
                               . "ESTIMATION INITIALE DES DOMMAGES\n\n"
                               . "Estimation provisoire : {{estimation_dommages}} CHF (à confirmer par devis).\n\n"
                               . "PIÈCES JOINTES\n\n"
                               . "Nous joignons à la présente :\n"
                               . "{{liste_pieces_jointes}}\n\n"
                               . "Nous tenons à votre disposition toute pièce ou information complémentaire qui vous serait nécessaire pour l'instruction du dossier. Nous restons également disponibles pour une expertise sur place dans les meilleurs délais.\n\n"
                               . "Nous vous remercions de bien vouloir nous accuser réception de la présente déclaration et de nous communiquer la référence interne attribuée à ce dossier.\n\n"
                               . "Nous vous adressons nos salutations distinguées.",
                'mentions_legales' => "DÉLAI DE DÉCLARATION\n"
                               . "Vérifier la police : la plupart imposent une déclaration dans un délai bref après connaissance du sinistre (5 à 14 jours selon les compagnies). Un retard injustifié peut entraîner réduction voire refus de la prestation (Art. 38 LCA).\n\n"
                               . "PIÈCES À JOINDRE\n"
                               . "• Photos datées des dommages (au moins 5-10 prises sous différents angles)\n"
                               . "• Croquis de localisation si pertinent\n"
                               . "• Devis de remise en état (au moins 2 si possible)\n"
                               . "• Factures de réparations urgentes déjà engagées\n"
                               . "• Plainte pénale si vol/vandalisme (avec n° de référence)\n"
                               . "• Témoignages si disponibles\n\n"
                               . "MESURES CONSERVATOIRES\n"
                               . "Le souscripteur a un devoir de sauvegarde (Art. 61 LCA) : prendre les mesures urgentes pour limiter l'aggravation des dommages (réparation d'urgence, sécurisation, déshumidification, etc.), même avant l'accord de l'assureur. Conserver toutes les factures.\n\n"
                               . "RECOMMANDÉ\n"
                               . "Pour les sinistres importants (>5'000 CHF), envoi en recommandé avec accusé de réception. Pour les petits sinistres, courrier simple suffit généralement.",
            ),

            // 14) DEMANDE D'INTERVENTION / DEVIS PRÉVENTIF
            array(
                'slug'        => 'sinistre_demande_intervention',
                'categorie'   => 'sinistres',
                'titre'       => 'Demande d\'intervention ou de devis (préventif)',
                'description' => 'Avant qu\'un dommage ne survienne, ou pour évaluer une situation à risque (toiture fragile, canalisation suspecte, installation vieillissante). Demande à un artisan ou à l\'assureur d\'évaluer la situation.',
                'objet'       => 'Demande d\'intervention sur le bien sis {{immeuble_adresse}}',
                'recommande'  => 0,
                'ordre'       => 210,
                'corps'       => "Madame, Monsieur,\n\n"
                               . "Dans le cadre de l'entretien et de la prévention des risques liés au bien immobilier dont nous sommes propriétaires, nous souhaitons solliciter votre intervention sur la situation suivante :\n\n"
                               . "BIEN CONCERNÉ\n\n"
                               . "{{bien_designation}}\n"
                               . "{{immeuble_adresse}} — {{immeuble_code_postal}} {{immeuble_ville}}\n\n"
                               . "SITUATION OBSERVÉE\n\n"
                               . "{{description_situation}}\n\n"
                               . "DEMANDE\n\n"
                               . "{{demande_specifique}}\n\n"
                               . "Nous souhaitons vivement éviter qu'une situation à risque évolue en sinistre déclaré. Aussi, nous vous prions de bien vouloir nous proposer un rendez-vous dans les meilleurs délais en vue d'une inspection sur place.\n\n"
                               . "Nous restons à votre disposition pour convenir d'une date et nous engageons à vous donner accès au bien dans le respect des dispositions applicables aux locataires en place.\n\n"
                               . "Nous vous remercions de l'attention que vous porterez à cette demande et vous adressons nos cordiales salutations.",
                'mentions_legales' => "Conserver une copie de la demande et de la réponse reçue (devis, rapport). Ces pièces serviront en cas de sinistre ultérieur à démontrer la diligence du propriétaire (Art. 256 CO : devoir d'entretien du bailleur).\n"
                               . "Si le locataire en place doit être prévenu pour donner accès au bien, lui adresser un courrier séparé avec un préavis raisonnable (minimum 7 à 10 jours sauf urgence).",
            ),

            // 15) SUIVI DE SINISTRE / DEMANDE DE PIÈCES
            array(
                'slug'        => 'sinistre_suivi',
                'categorie'   => 'sinistres',
                'titre'       => 'Suivi de sinistre — relance ou transmission de pièces',
                'description' => 'Courrier de relance auprès de l\'assureur, ou transmission de pièces complémentaires demandées (devis, factures, expertise contradictoire, plainte pénale).',
                'objet'       => 'Sinistre n° {{reference_assureur}} — {{objet_courrier}}',
                'recommande'  => 0,
                'ordre'       => 220,
                'corps'       => "Madame, Monsieur,\n\n"
                               . "Nous nous référons à notre dossier de sinistre référencé ci-dessus, déclaré le {{date_declaration}}.\n\n"
                               . "{{contenu_courrier}}\n\n"
                               . "Nous restons à votre disposition pour toute information complémentaire et vous remercions de bien vouloir nous tenir informés de l'avancement du dossier.\n\n"
                               . "Nous vous adressons nos cordiales salutations.",
                'mentions_legales' => "USAGE TYPE 1 — RELANCE\n"
                               . "Si pas de réponse après 30 jours, première relance polie. Si pas de réponse après 60 jours, relance plus ferme avec rappel des délais légaux (Art. 41 LCA : indemnité due 4 semaines après réception de tous les éléments).\n\n"
                               . "USAGE TYPE 2 — TRANSMISSION DE PIÈCES\n"
                               . "Indiquer précisément quelles pièces sont transmises et en quoi elles répondent à la demande de l'assureur. Conserver une copie.\n\n"
                               . "USAGE TYPE 3 — INFORMATION COMPLÉMENTAIRE\n"
                               . "Préciser tout fait nouveau (aggravation, intervention urgente, nouvelle estimation).\n\n"
                               . "Toujours faire référence à la référence de sinistre attribuée par l'assureur pour faciliter le traitement.",
            ),

            // 16) CONTESTATION DE DÉCISION
            array(
                'slug'        => 'sinistre_contestation',
                'categorie'   => 'sinistres',
                'titre'       => 'Contestation de décision de l\'assureur',
                'description' => 'Refus de prise en charge, sous-évaluation des dommages, exclusion contestée, etc. Courrier de contestation argumenté avant éventuelle saisine de l\'Ombudsman de l\'assurance privée ou action judiciaire.',
                'objet'       => 'Contestation de votre décision du {{date_decision}} — Sinistre n° {{reference_assureur}}',
                'recommande'  => 1,
                'ordre'       => 230,
                'corps'       => "Madame, Monsieur,\n\n"
                               . "Nous accusons réception de votre courrier du {{date_decision}} concernant le sinistre référencé ci-dessus, par lequel vous nous communiquez votre décision dont nous prenons bonne note.\n\n"
                               . "Nous nous permettons toutefois de contester cette décision pour les motifs suivants :\n\n"
                               . "RAPPEL DES FAITS\n\n"
                               . "{{rappel_faits}}\n\n"
                               . "MOTIFS DE CONTESTATION\n\n"
                               . "{{motifs_contestation}}\n\n"
                               . "ÉLÉMENTS JUSTIFICATIFS NOUVEAUX OU RAPPELÉS\n\n"
                               . "{{elements_justificatifs}}\n\n"
                               . "DEMANDE\n\n"
                               . "Au vu de ce qui précède, nous vous prions de bien vouloir réexaminer ce dossier et nous communiquer une décision modifiée dans un délai de TRENTE JOURS à compter de la réception du présent courrier.\n\n"
                               . "À défaut de réponse satisfaisante dans ce délai, nous nous réservons le droit de saisir l'Ombudsman de l'assurance privée et de la SUVA, ou de porter l'affaire devant la juridiction civile compétente, conformément aux articles 39 ss LCA et 84 ss CPC.\n\n"
                               . "Nous vous adressons nos salutations distinguées.",
                'mentions_legales' => "RECOMMANDÉ OBLIGATOIRE pour garder une preuve d'envoi.\n\n"
                               . "OMBUDSMAN DE L'ASSURANCE PRIVÉE ET DE LA SUVA\n"
                               . "Service gratuit et indépendant de médiation. À saisir avant action judiciaire pour bénéficier d'un avis impartial.\n"
                               . "Adresse : Case postale 1063, 8024 Zurich\n"
                               . "Web : https://www.ombudsman-assurance.ch/fr\n\n"
                               . "AVANT DE CONTESTER\n"
                               . "Vérifier : les conditions générales applicables à votre police, les exclusions invoquées, les jurisprudences récentes sur des cas similaires. Pour les contestations importantes (>10'000 CHF), s'adjoindre les conseils d'un avocat spécialisé en droit des assurances.\n\n"
                               . "DÉLAI DE PRESCRIPTION\n"
                               . "Art. 46 LCA : 2 ans à compter de la survenance du fait d'où naît l'obligation. Interrompre la prescription en cas de discussion prolongée (poursuites, action en justice).",
            ),

            // ============================================================
            // PHASE 8.2 — COURRIERS FOURNISSEURS / ADMINISTRATION
            // ============================================================

            // 17) RÉCLAMATION / CONTESTATION DE FACTURE FOURNISSEUR
            array(
                'slug'        => 'reclamation_facture_fournisseur',
                'categorie'   => 'tiers',
                'titre'       => 'Réclamation / contestation de facture fournisseur',
                'description' => 'Lettre à un fournisseur (artisan, énergéticien, télécom, etc.) pour contester tout ou partie d\'une facture (prestation non réalisée, erreur de tarif, double facturation, etc.). À envoyer dans un délai raisonnable après réception (en règle générale 30 jours).',
                'objet'       => 'Contestation de votre facture n° {{n_facture_contestee}} du {{date_facture}}',
                'recommande'  => 0,
                'ordre'       => 300,
                'corps'       => "Madame, Monsieur,\n\n"
                               . "Nous accusons réception de votre facture référencée ci-dessus, d'un montant de {{montant_facture}} CHF.\n\n"
                               . "Après examen, nous nous permettons de la contester pour les motifs suivants :\n\n"
                               . "{{motifs_contestation_facture}}\n\n"
                               . "DEMANDE\n\n"
                               . "{{demande_correction}}\n\n"
                               . "Dans l'attente de votre réponse, nous suspendons le paiement de la portion contestée. Le montant non litigieux, soit {{montant_non_conteste}} CHF, sera réglé selon les conditions habituelles.\n\n"
                               . "Nous vous prions de bien vouloir nous adresser, dans un délai de QUINZE JOURS, une facture rectificative ou les justificatifs détaillés des prestations facturées.\n\n"
                               . "Nous restons à votre disposition pour toute discussion permettant un règlement amiable de ce désaccord.\n\n"
                               . "Nous vous adressons nos salutations distinguées.",
                'mentions_legales' => "DÉLAI DE CONTESTATION\n"
                               . "Selon l'Art. 6 CO, un silence prolongé peut valoir acceptation tacite. Contester promptement (idéalement dans les 30 jours suivant réception) pour préserver ses droits.\n\n"
                               . "PAIEMENT PARTIEL\n"
                               . "Régler la partie non contestée pour démontrer la bonne foi et éviter toute action en poursuites sur ce volet.\n\n"
                               . "CONSERVATION DES PIÈCES\n"
                               . "Conserver une copie de la facture contestée, du présent courrier, et de toute correspondance ultérieure. En cas de litige judiciaire, ces pièces sont essentielles.",
            ),

            // 18) RÉSILIATION DE CONTRAT (énergie, télécom, etc.)
            array(
                'slug'        => 'resiliation_contrat_fournisseur',
                'categorie'   => 'tiers',
                'titre'       => 'Résiliation de contrat fournisseur',
                'description' => 'Résiliation d\'un abonnement ou contrat (électricité, télécom, internet, assurance, abonnement entretien, etc.). Respecter le préavis contractuel ou légal selon le type de contrat.',
                'objet'       => 'Résiliation du contrat n° {{n_contrat}} avec effet au {{date_fin_contrat}}',
                'recommande'  => 1,
                'ordre'       => 310,
                'corps'       => "Madame, Monsieur,\n\n"
                               . "Par la présente, nous vous notifions la résiliation du contrat référencé ci-dessus, à compter du {{date_fin_contrat}}, conformément aux conditions générales et au préavis applicable.\n\n"
                               . "RÉFÉRENCES DU CONTRAT\n\n"
                               . "Numéro de contrat / client : {{n_contrat}}\n"
                               . "Objet du contrat : {{objet_contrat}}\n"
                               . "Adresse de fourniture : {{adresse_fourniture}}\n\n"
                               . "MOTIF DE LA RÉSILIATION\n\n"
                               . "{{motif_resiliation}}\n\n"
                               . "MODALITÉS\n\n"
                               . "Nous vous prions de bien vouloir :\n"
                               . "  • nous adresser une confirmation écrite de cette résiliation et de sa date d'effet ;\n"
                               . "  • nous communiquer les modalités de retour des équipements éventuellement mis à disposition ;\n"
                               . "  • établir un décompte final et restituer toute caution ou avance encore détenue ;\n"
                               . "  • cesser tout prélèvement automatique à compter de la date d'effet.\n\n"
                               . "Pour le règlement final, vous pouvez utiliser nos coordonnées habituelles ou nous contacter en cas de besoin.\n\n"
                               . "Nous vous adressons nos salutations distinguées.",
                'mentions_legales' => "RECOMMANDÉ CONSEILLÉ pour conserver une preuve d'envoi et de date.\n\n"
                               . "PRÉAVIS\n"
                               . "Vérifier les conditions générales du contrat. Préavis typiques :\n"
                               . "  • Électricité / gaz : 1 à 3 mois selon le fournisseur\n"
                               . "  • Télécom / internet : 1 à 2 mois (souvent à la prochaine échéance annuelle)\n"
                               . "  • Assurance : 3 mois pour la fin du contrat (Art. 35a LCA pour résiliation ordinaire)\n"
                               . "  • Contrat d'entretien : variable, lire la clause de résiliation\n\n"
                               . "RECONDUCTION TACITE\n"
                               . "Beaucoup de contrats se reconduisent automatiquement faute de résiliation. Notifier dans les délais pour éviter une reconduction non souhaitée.\n\n"
                               . "ÉQUIPEMENTS\n"
                               . "Pour les contrats télécom ou TV, l'équipement (modem, box) doit souvent être retourné dans les 14-30 jours sous peine de pénalité. Conserver le récépissé d'envoi.",
            ),

            // 19) DEMANDE DE DEVIS OU D'INTERVENTION
            array(
                'slug'        => 'demande_devis_intervention',
                'categorie'   => 'tiers',
                'titre'       => 'Demande de devis ou d\'intervention',
                'description' => 'Demande adressée à un artisan ou prestataire pour une intervention (entretien, réparation, rénovation). Précise le périmètre, contraintes, et délais.',
                'objet'       => 'Demande de devis pour {{nature_intervention}}',
                'recommande'  => 0,
                'ordre'       => 320,
                'corps'       => "Madame, Monsieur,\n\n"
                               . "Nous souhaitons solliciter votre intervention pour la prestation suivante, sur un bien immobilier dont nous sommes propriétaires.\n\n"
                               . "LIEU D'INTERVENTION\n\n"
                               . "{{lieu_intervention}}\n\n"
                               . "DESCRIPTION DE LA PRESTATION SOUHAITÉE\n\n"
                               . "{{description_intervention}}\n\n"
                               . "CONTRAINTES PARTICULIÈRES\n\n"
                               . "{{contraintes}}\n\n"
                               . "DÉLAI SOUHAITÉ\n\n"
                               . "{{delai_souhaite}}\n\n"
                               . "DEMANDE\n\n"
                               . "Nous vous prions de bien vouloir nous faire parvenir, dans la mesure du possible :\n"
                               . "  • un devis détaillé (description, métré, prix unitaires, total HT, TVA, total TTC) ;\n"
                               . "  • les délais d'exécution prévisibles ;\n"
                               . "  • les conditions de garantie applicables à vos prestations ;\n"
                               . "  • vos disponibilités pour une visite préalable si vous le jugez nécessaire.\n\n"
                               . "Pour toute question ou pour convenir d'un rendez-vous, n'hésitez pas à nous contacter directement.\n\n"
                               . "Nous vous adressons nos cordiales salutations et restons dans l'attente de votre retour.",
                'mentions_legales' => "Demander idéalement 2 à 3 devis comparatifs avant d'engager des travaux >5'000 CHF.\n"
                               . "Le devis est gratuit sauf mention contraire (Art. 374 CO).\n"
                               . "Conserver les devis reçus, ils servent de référence en cas de litige ultérieur sur l'exécution ou le prix final.",
            ),

            // 20) MISE EN DEMEURE DE FOURNISSEUR POUR NON-EXÉCUTION
            array(
                'slug'        => 'mise_en_demeure_fournisseur',
                'categorie'   => 'tiers',
                'titre'       => 'Mise en demeure de fournisseur pour non-exécution',
                'description' => 'Sommation formelle à un fournisseur, artisan ou prestataire de respecter ses engagements (livraison en retard, prestation défectueuse, malfaçon, etc.). Préalable à une éventuelle action contentieuse (Art. 102 ss CO).',
                'objet'       => 'Mise en demeure — Contrat / Commande n° {{n_commande}}',
                'recommande'  => 1,
                'ordre'       => 330,
                'corps'       => "Madame, Monsieur,\n\n"
                               . "Nous nous référons au contrat / à la commande référencé(e) ci-dessus, conclu(e) le {{date_contrat}}, portant sur {{objet_prestation}}.\n\n"
                               . "CONSTAT\n\n"
                               . "{{description_manquement}}\n\n"
                               . "RAPPEL\n\n"
                               . "Nous vous rappelons que, conformément à nos accords et aux articles 102 et suivants du Code des obligations, vous êtes tenu(e) à une exécution conforme et dans les délais convenus de vos prestations.\n\n"
                               . "MISE EN DEMEURE\n\n"
                               . "Par la présente, NOUS VOUS METTONS FORMELLEMENT EN DEMEURE d'exécuter vos obligations contractuelles, soit :\n\n"
                               . "{{prestation_attendue}}\n\n"
                               . "et ce dans un délai de {{delai_execution}} à compter de la réception du présent courrier, soit au plus tard le {{date_limite}}.\n\n"
                               . "CONSÉQUENCES\n\n"
                               . "À défaut d'exécution conforme dans ce délai, nous nous réservons expressément le droit :\n"
                               . "  • de résilier le contrat pour inexécution (Art. 107 CO) ;\n"
                               . "  • de faire exécuter la prestation par un tiers à vos frais ;\n"
                               . "  • de réclamer des dommages-intérêts pour le préjudice subi ;\n"
                               . "  • de retenir ou réduire le prix convenu en application des règles sur la garantie des défauts.\n\n"
                               . "Nous espérons toutefois que la présente mise en demeure ne sera pas nécessaire et que vous procéderez à l'exécution attendue dans les meilleurs délais.\n\n"
                               . "Nous vous adressons nos salutations distinguées.",
                'mentions_legales' => "RECOMMANDÉ OBLIGATOIRE pour fixer la date de mise en demeure.\n\n"
                               . "ART. 102 CO\n"
                               . "La mise en demeure rend le débiteur responsable du cas fortuit et fait courir les intérêts moratoires.\n\n"
                               . "ART. 107 CO — RÉSOLUTION POUR INEXÉCUTION\n"
                               . "Après mise en demeure et fixation d'un délai supplémentaire raisonnable, le créancier peut :\n"
                               . "  1. exiger l'exécution et des dommages-intérêts pour retard ;\n"
                               . "  2. renoncer à l'exécution et exiger des dommages-intérêts négatifs ;\n"
                               . "  3. se départir du contrat (résolution avec restitution des prestations).\n\n"
                               . "DÉLAI SUPPLÉMENTAIRE\n"
                               . "Le délai doit être raisonnable au regard de la nature de la prestation (5 à 30 jours typiquement). Trop court = inopposable.\n\n"
                               . "Pour les enjeux >5'000 CHF, consulter un avocat avant tout courrier formel.",
            ),

            // 21) COURRIER À L'ADMINISTRATION
            array(
                'slug'        => 'courrier_administration',
                'categorie'   => 'tiers',
                'titre'       => 'Courrier à l\'administration (commune, ECAP, SCAV, etc.)',
                'description' => 'Modèle générique pour adresser un courrier à une administration cantonale ou communale (demande d\'information, recours, demande d\'autorisation, signalement). À adapter au contexte précis.',
                'objet'       => '{{objet_administratif}}',
                'recommande'  => 0,
                'ordre'       => 340,
                'corps'       => "Madame, Monsieur,\n\n"
                               . "{{introduction}}\n\n"
                               . "EXPOSÉ\n\n"
                               . "{{expose_situation}}\n\n"
                               . "DEMANDE\n\n"
                               . "{{demande_administrative}}\n\n"
                               . "PIÈCES JOINTES\n\n"
                               . "{{pieces_jointes}}\n\n"
                               . "Nous vous prions de bien vouloir traiter notre demande dans les meilleurs délais et restons à votre disposition pour toute information complémentaire.\n\n"
                               . "Nous vous adressons, Madame, Monsieur, nos salutations distinguées.",
                'mentions_legales' => "INSTANCES SUISSES TYPIQUES\n\n"
                               . "COMMUNE\n"
                               . "  Contrôle des habitants, services techniques, urbanisme, taxes locales.\n\n"
                               . "ECA / ECAP / ECABS (Établissement cantonal d'assurance des bâtiments)\n"
                               . "  Pour les sinistres bâtiment et éléments naturels (varie selon les cantons).\n\n"
                               . "BUREAU CANTONAL DE CONCILIATION EN MATIÈRE DE BAIL\n"
                               . "  Compétent pour toute contestation locataire/bailleur. Saisine obligatoire avant action judiciaire dans la plupart des cas (Art. 200 ss CPC).\n\n"
                               . "AUTRES SERVICES CANTONAUX\n"
                               . "  Selon le canton : Service de la consommation, du logement, registre foncier, etc.\n"
                               . "  Pour les formules officielles de résiliation et de hausse de loyer, consulter le service cantonal compétent ou votre régie.\n\n"
                               . "RECOURS\n"
                               . "En cas de recours administratif, vérifier les délais de recours (généralement 30 jours dès la réception de la décision) et le for compétent.\n\n"
                               . "RECOMMANDÉ\n"
                               . "Tout courrier important à l'administration (demande, recours, contestation) gagne à être envoyé en recommandé.",
            ),
        );
    }
}
