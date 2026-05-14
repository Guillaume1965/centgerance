<?php
/**
 * Couche d'accès données du plugin gerance.
 *
 * Fournit des méthodes utilitaires pour accéder aux tables custom.
 *
 * @package Gerance
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Gerance_DB {

    /**
     * Retourne le nom complet d'une table custom.
     *
     * @param string $name Nom court (ex: 'immeubles', 'biens', 'baux')
     * @return string Nom complet préfixé
     */
    public static function table( $name ) {
        return GERANCE_TABLE_PREFIX . $name;
    }

    /**
     * Récupère une ligne par son ID.
     */
    public static function get_row( $table, $id ) {
        global $wpdb;
        $t = self::table( $table );
        return $wpdb->get_row(
            $wpdb->prepare( "SELECT * FROM $t WHERE id = %d", $id ),
            ARRAY_A
        );
    }

    /**
     * Récupère toutes les lignes d'une table avec filtres optionnels.
     *
     * @param string $table Nom court de la table
     * @param array $where Conditions ['col' => 'val', ...]
     * @param string $order_by Tri (ex: 'nom ASC')
     * @return array
     */
    public static function get_rows( $table, $where = array(), $order_by = 'id ASC' ) {
        global $wpdb;
        $t = self::table( $table );

        $sql = "SELECT * FROM $t";
        $params = array();

        if ( ! empty( $where ) ) {
            $clauses = array();
            foreach ( $where as $col => $val ) {
                $clauses[] = "`$col` = %s";
                $params[] = $val;
            }
            $sql .= " WHERE " . implode( ' AND ', $clauses );
        }

        $sql .= " ORDER BY $order_by";

        if ( empty( $params ) ) {
            return $wpdb->get_results( $sql, ARRAY_A );
        }
        return $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A );
    }

    /**
     * Retourne la liste des noms de colonnes d'une table (sans préfixe).
     * Met le résultat en cache statique pour éviter de requêter à chaque appel.
     *
     * @param string $table Nom court (sans préfixe).
     * @return array<string>
     */
    public static function get_columns( $table ) {
        static $cache = array();
        if ( isset( $cache[ $table ] ) ) {
            return $cache[ $table ];
        }
        global $wpdb;
        $t = self::table( $table );
        $cols = $wpdb->get_col( "SHOW COLUMNS FROM $t" );
        $cache[ $table ] = is_array( $cols ) ? $cols : array();
        return $cache[ $table ];
    }

    /**
     * Filtre un tableau de données pour ne conserver que les clés qui
     * correspondent à des colonnes réelles de la table cible.
     * Permet d'éviter les erreurs SQL « Unknown column » lors d'imports
     * où le seed contient des champs orphelins.
     *
     * @param string $table Nom court.
     * @param array  $data  Données à filtrer.
     * @return array{kept: array, dropped: array<string>}
     */
    public static function filter_to_columns( $table, $data ) {
        $cols = self::get_columns( $table );
        if ( empty( $cols ) ) {
            return array( 'kept' => $data, 'dropped' => array() );
        }
        $kept = array();
        $dropped = array();
        foreach ( $data as $key => $value ) {
            if ( in_array( $key, $cols, true ) ) {
                $kept[ $key ] = $value;
            } else {
                $dropped[] = $key;
            }
        }
        return array( 'kept' => $kept, 'dropped' => $dropped );
    }

    /**
     * Insère une ligne et retourne l'ID inséré.
     */
    public static function insert( $table, $data ) {
        global $wpdb;
        $t = self::table( $table );
        $result = $wpdb->insert( $t, $data );
        if ( $result === false ) {
            return false;
        }
        return (int) $wpdb->insert_id;
    }

    /**
     * Met à jour une ligne par ID.
     */
    public static function update( $table, $id, $data ) {
        global $wpdb;
        $t = self::table( $table );
        return $wpdb->update( $t, $data, array( 'id' => $id ) );
    }

    /**
     * Supprime une ligne par ID.
     */
    public static function delete( $table, $id ) {
        global $wpdb;
        $t = self::table( $table );
        return $wpdb->delete( $t, array( 'id' => $id ) );
    }

    /**
     * Compte les lignes d'une table avec filtres optionnels.
     */
    public static function count( $table, $where = array() ) {
        global $wpdb;
        $t = self::table( $table );

        $sql = "SELECT COUNT(*) FROM $t";
        $params = array();

        if ( ! empty( $where ) ) {
            $clauses = array();
            foreach ( $where as $col => $val ) {
                $clauses[] = "`$col` = %s";
                $params[] = $val;
            }
            $sql .= " WHERE " . implode( ' AND ', $clauses );
        }

        if ( empty( $params ) ) {
            return (int) $wpdb->get_var( $sql );
        }
        return (int) $wpdb->get_var( $wpdb->prepare( $sql, $params ) );
    }

    /**
     * Récupère la liste des immeubles visibles (actifs).
     */
    public static function get_immeubles( $only_visible = true ) {
        $where = $only_visible ? array( 'visible' => 1 ) : array();
        return self::get_rows( 'immeubles', $where, 'nom ASC' );
    }

    /**
     * Retourne le premier immeuble visible (utile pour les contextes multi-immeubles).
     */
    public static function get_immeuble_courant() {
        $rows = self::get_immeubles( true );
        return ! empty( $rows ) ? $rows[0] : null;
    }

    /**
     * Récupère les biens d'un immeuble.
     */
    public static function get_biens( $immeuble_id ) {
        return self::get_rows( 'biens', array( 'immeuble_id' => $immeuble_id ), 'n_interne ASC' );
    }

    /**
     * Récupère les baux actifs d'un bien.
     */
    public static function get_baux_actifs_bien( $bien_id ) {
        global $wpdb;
        $t = self::table( 'baux' );
        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM $t WHERE bien_id = %d AND statut = 'actif' ORDER BY date_entree DESC",
                $bien_id
            ),
            ARRAY_A
        );
    }

    /**
     * Récupère les clés de répartition d'un immeuble.
     */
    public static function get_cles_repartition( $immeuble_id ) {
        return self::get_rows( 'cles_repartition', array( 'immeuble_id' => $immeuble_id ), 'nom ASC' );
    }

    /**
     * Vérifie qu'une clé de répartition somme à 100 %.
     *
     * @return float Somme actuelle (devrait être 100.0000)
     */
    public static function somme_cle_repartition( $cle_id ) {
        global $wpdb;
        $t = self::table( 'cles_repartition_lignes' );
        $sum = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT SUM(pourcentage) FROM $t WHERE cle_id = %d",
                $cle_id
            )
        );
        return $sum !== null ? (float) $sum : 0.0;
    }

    /**
     * Récupère les lignes d'une clé de répartition (cle_id => bien_id => %).
     *
     * @return array Tableau associatif [bien_id => pourcentage]
     */
    public static function get_lignes_cle( $cle_id ) {
        global $wpdb;
        $t = self::table( 'cles_repartition_lignes' );
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT bien_id, pourcentage FROM $t WHERE cle_id = %d",
                $cle_id
            ),
            ARRAY_A
        );
        $out = array();
        foreach ( $rows as $r ) {
            $out[ (int) $r['bien_id'] ] = (float) $r['pourcentage'];
        }
        return $out;
    }

    /**
     * Remplace l'intégralité des lignes d'une clé de répartition.
     *
     * @param int   $cle_id   ID de la clé
     * @param array $lignes   ['bien_id' => pourcentage]
     */
    public static function replace_lignes_cle( $cle_id, $lignes ) {
        global $wpdb;
        $t = self::table( 'cles_repartition_lignes' );
        $wpdb->delete( $t, array( 'cle_id' => (int) $cle_id ), array( '%d' ) );
        foreach ( $lignes as $bien_id => $pct ) {
            if ( (float) $pct <= 0 ) continue;
            $wpdb->insert(
                $t,
                array(
                    'cle_id'      => (int) $cle_id,
                    'bien_id'     => (int) $bien_id,
                    'pourcentage' => (float) $pct,
                ),
                array( '%d', '%d', '%f' )
            );
        }
    }

    // ============================================================
    // Comptages de dépendances (pour garde-fous de suppression)
    // ============================================================

    /**
     * Nombre de biens rattachés à un immeuble.
     */
    public static function count_biens_immeuble( $immeuble_id ) {
        return self::count( 'biens', array( 'immeuble_id' => $immeuble_id ) );
    }

    /**
     * Nombre de clés de répartition rattachées à un immeuble.
     */
    public static function count_cles_immeuble( $immeuble_id ) {
        return self::count( 'cles_repartition', array( 'immeuble_id' => $immeuble_id ) );
    }

    /**
     * Nombre de factures rattachées à un immeuble.
     */
    public static function count_factures_immeuble( $immeuble_id ) {
        return self::count( 'factures', array( 'immeuble_id' => $immeuble_id ) );
    }

    /**
     * Nombre de baux (tous statuts) liés à un bien.
     */
    public static function count_baux_bien( $bien_id ) {
        return self::count( 'baux', array( 'bien_id' => $bien_id ) );
    }

    /**
     * Nombre de factures rattachées à un bien.
     */
    public static function count_factures_bien( $bien_id ) {
        return self::count( 'factures', array( 'bien_id' => $bien_id ) );
    }

    /**
     * Nombre de lignes de clé de répartition citant un bien.
     */
    public static function count_lignes_cles_bien( $bien_id ) {
        return self::count( 'cles_repartition_lignes', array( 'bien_id' => $bien_id ) );
    }

    /**
     * Nombre de baux (tous statuts) liés à une personne.
     */
    public static function count_baux_personne( $personne_id ) {
        return self::count( 'baux', array( 'personne_id' => $personne_id ) );
    }

    /**
     * Nombre de factures émises par un fournisseur.
     */
    public static function count_factures_fournisseur( $fournisseur_id ) {
        return self::count( 'factures', array( 'fournisseur_id' => $fournisseur_id ) );
    }

    /**
     * Nombre d'imputations de factures utilisant une clé de répartition.
     */
    public static function count_imputations_cle( $cle_id ) {
        return self::count( 'factures_imputations', array( 'cle_repartition_id' => $cle_id ) );
    }

    // ============================================================
    // Suppression cascade des lignes d'une clé de répartition
    // ============================================================

    /**
     * Supprime toutes les lignes d'une clé puis la clé elle-même.
     */
    public static function delete_cle_with_lignes( $cle_id ) {
        global $wpdb;
        $lignes = self::table( 'cles_repartition_lignes' );
        $cles = self::table( 'cles_repartition' );
        $wpdb->delete( $lignes, array( 'cle_id' => (int) $cle_id ), array( '%d' ) );
        return $wpdb->delete( $cles, array( 'id' => (int) $cle_id ), array( '%d' ) );
    }

    // ============================================================
    // Listes ordonnées pour menus déroulants
    // ============================================================

    /**
     * Personnes triées par nom puis prénom.
     */
    public static function get_personnes_triees() {
        return self::get_rows( 'personnes', array(), 'nom ASC, prenom ASC' );
    }

    /**
     * Fournisseurs triés par raison sociale.
     */
    public static function get_fournisseurs_tries() {
        return self::get_rows( 'fournisseurs', array(), 'raison_sociale ASC' );
    }

    // ============================================================
    // v0.3.0 — Helpers Baux & Encaissements
    // ============================================================

    /**
     * Récupère un bail avec les libellés joints (bien, immeuble, personne).
     * Retourne un tableau enrichi ou null.
     */
    public static function get_bail_enrichi( $bail_id ) {
        global $wpdb;
        $tb = self::table( 'baux' );
        $tbi = self::table( 'biens' );
        $tim = self::table( 'immeubles' );
        $tp = self::table( 'personnes' );
        $sql = "SELECT b.*,
                       bi.designation AS bien_designation, bi.n_interne AS bien_n_interne,
                       bi.immeuble_id AS bien_immeuble_id,
                       im.nom AS immeuble_nom,
                       p.nom AS personne_nom, p.prenom AS personne_prenom
                  FROM $tb b
                  LEFT JOIN $tbi bi ON bi.id = b.bien_id
                  LEFT JOIN $tim im ON im.id = bi.immeuble_id
                  LEFT JOIN $tp p ON p.id = b.personne_id
                 WHERE b.id = %d";
        return $wpdb->get_row( $wpdb->prepare( $sql, (int) $bail_id ), ARRAY_A );
    }

    /**
     * Récupère tous les baux avec libellés joints.
     * $filtres : array{ statut?: string, bien_id?: int, immeuble_id?: int, personne_id?: int }
     */
    public static function get_baux_enrichis( $filtres = array() ) {
        global $wpdb;
        $tb = self::table( 'baux' );
        $tbi = self::table( 'biens' );
        $tim = self::table( 'immeubles' );
        $tp = self::table( 'personnes' );

        $where = array();
        $params = array();
        if ( ! empty( $filtres['statut'] ) ) {
            $where[] = 'b.statut = %s';
            $params[] = $filtres['statut'];
        }
        if ( ! empty( $filtres['bien_id'] ) ) {
            $where[] = 'b.bien_id = %d';
            $params[] = (int) $filtres['bien_id'];
        }
        if ( ! empty( $filtres['immeuble_id'] ) ) {
            $where[] = 'bi.immeuble_id = %d';
            $params[] = (int) $filtres['immeuble_id'];
        }
        if ( ! empty( $filtres['personne_id'] ) ) {
            $where[] = 'b.personne_id = %d';
            $params[] = (int) $filtres['personne_id'];
        }
        $where_sql = $where ? ( 'WHERE ' . implode( ' AND ', $where ) ) : '';

        $sql = "SELECT b.*,
                       bi.designation AS bien_designation, bi.n_interne AS bien_n_interne,
                       bi.immeuble_id AS bien_immeuble_id,
                       im.nom AS immeuble_nom,
                       p.nom AS personne_nom, p.prenom AS personne_prenom
                  FROM $tb b
                  LEFT JOIN $tbi bi ON bi.id = b.bien_id
                  LEFT JOIN $tim im ON im.id = bi.immeuble_id
                  LEFT JOIN $tp p ON p.id = b.personne_id
                  $where_sql
                 ORDER BY (b.statut = 'actif') DESC, b.date_entree DESC";
        if ( $params ) {
            return $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A );
        }
        return $wpdb->get_results( $sql, ARRAY_A );
    }

    /**
     * Tous les baux d'un bien (tous statuts).
     */
    public static function get_baux_bien( $bien_id ) {
        return self::get_rows( 'baux', array( 'bien_id' => $bien_id ), 'date_entree DESC' );
    }

    /**
     * Vérifie si un bail actif existe déjà pour un bien sur une période,
     * en excluant un bail donné (lors de modifications).
     * Retourne le bail conflictuel ou null.
     */
    public static function find_bail_actif_chevauchant( $bien_id, $date_entree, $date_sortie = null, $exclude_id = 0 ) {
        global $wpdb;
        $t = self::table( 'baux' );
        $date_sortie_sql = $date_sortie ? $date_sortie : '9999-12-31';
        $sql = "SELECT * FROM $t
                 WHERE bien_id = %d
                   AND statut = 'actif'
                   AND id <> %d
                   AND date_entree <= %s
                   AND COALESCE(date_sortie, '9999-12-31') >= %s
                 LIMIT 1";
        $row = $wpdb->get_row(
            $wpdb->prepare( $sql, (int) $bien_id, (int) $exclude_id, $date_sortie_sql, $date_entree ),
            ARRAY_A
        );
        return $row ?: null;
    }

    /**
     * Nombre d'encaissements liés à un bail.
     */
    public static function count_encaissements_bail( $bail_id ) {
        return self::count( 'encaissements', array( 'bail_id' => $bail_id ) );
    }

    /**
     * Liste des encaissements d'un bail, triés date écriture DESC.
     */
    public static function get_encaissements_bail( $bail_id ) {
        return self::get_rows( 'encaissements', array( 'bail_id' => $bail_id ), 'date_ecriture DESC, id DESC' );
    }

    /**
     * Récupère les encaissements enrichis avec infos bail/bien/personne.
     */
    public static function get_encaissements_enrichis( $filtres = array() ) {
        global $wpdb;
        $te = self::table( 'encaissements' );
        $tb = self::table( 'baux' );
        $tbi = self::table( 'biens' );
        $tp = self::table( 'personnes' );

        $where = array();
        $params = array();
        if ( ! empty( $filtres['bail_id'] ) ) {
            $where[] = 'e.bail_id = %d';
            $params[] = (int) $filtres['bail_id'];
        }
        if ( ! empty( $filtres['mois_concerne'] ) ) {
            $where[] = 'e.mois_concerne = %s';
            $params[] = $filtres['mois_concerne'];
        }
        if ( ! empty( $filtres['statut'] ) ) {
            $where[] = 'e.statut = %s';
            $params[] = $filtres['statut'];
        }
        if ( ! empty( $filtres['annee'] ) ) {
            $where[] = 'YEAR(e.date_ecriture) = %d';
            $params[] = (int) $filtres['annee'];
        }
        $where_sql = $where ? ( 'WHERE ' . implode( ' AND ', $where ) ) : '';

        $sql = "SELECT e.*,
                       b.bien_id, b.personne_id,
                       bi.designation AS bien_designation, bi.n_interne AS bien_n_interne,
                       p.nom AS personne_nom, p.prenom AS personne_prenom
                  FROM $te e
                  LEFT JOIN $tb b ON b.id = e.bail_id
                  LEFT JOIN $tbi bi ON bi.id = b.bien_id
                  LEFT JOIN $tp p ON p.id = b.personne_id
                  $where_sql
                 ORDER BY e.date_ecriture DESC, e.id DESC";
        if ( $params ) {
            return $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A );
        }
        return $wpdb->get_results( $sql, ARRAY_A );
    }

    /**
     * Totaux d'encaissements pour un bail (loyer + acompte + autres séparément).
     * Optionnellement filtré par année.
     */
    public static function totaux_encaissements_bail( $bail_id, $annee = null ) {
        global $wpdb;
        $t = self::table( 'encaissements' );
        $sql = "SELECT
                  COALESCE(SUM(montant_loyer), 0) AS total_loyer,
                  COALESCE(SUM(montant_acompte), 0) AS total_acompte,
                  COALESCE(SUM(montant_autres), 0) AS total_autres,
                  COUNT(*) AS nb
                FROM $t
                WHERE bail_id = %d AND statut = 'valide'";
        $params = array( (int) $bail_id );
        if ( $annee ) {
            $sql .= " AND YEAR(date_ecriture) = %d";
            $params[] = (int) $annee;
        }
        $row = $wpdb->get_row( $wpdb->prepare( $sql, $params ), ARRAY_A );
        return $row ?: array( 'total_loyer' => 0, 'total_acompte' => 0, 'total_autres' => 0, 'nb' => 0 );
    }

    /**
     * Génère l'échéancier mensuel théorique d'un bail entre date_entree et
     * min(date_sortie, aujourd'hui). Retourne un tableau de strings YYYY-MM.
     */
    public static function echeancier_bail( $bail ) {
        if ( empty( $bail['date_entree'] ) ) return array();
        $start = new DateTime( $bail['date_entree'] );
        $end = ! empty( $bail['date_sortie'] )
            ? new DateTime( $bail['date_sortie'] )
            : new DateTime( 'today' );
        if ( $end < $start ) return array();
        $mois = array();
        $cursor = new DateTime( $start->format( 'Y-m-01' ) );
        $stop = new DateTime( $end->format( 'Y-m-01' ) );
        while ( $cursor <= $stop ) {
            $mois[] = $cursor->format( 'Y-m' );
            $cursor->modify( '+1 month' );
        }
        return $mois;
    }

    // ============================================================
    // v0.3.3 — Helpers Factures fournisseurs & imputations
    // ============================================================

    /**
     * Récupère une facture enrichie avec fournisseur, immeuble et bien joints.
     */
    public static function get_facture_enrichie( $facture_id ) {
        global $wpdb;
        $tf = self::table( 'factures' );
        $tfo = self::table( 'fournisseurs' );
        $tim = self::table( 'immeubles' );
        $tbi = self::table( 'biens' );
        $sql = "SELECT f.*,
                       fo.raison_sociale AS fournisseur_nom, fo.type AS fournisseur_type,
                       im.nom AS immeuble_nom,
                       bi.designation AS bien_designation, bi.n_interne AS bien_n_interne
                  FROM $tf f
                  LEFT JOIN $tfo fo ON fo.id = f.fournisseur_id
                  LEFT JOIN $tim im ON im.id = f.immeuble_id
                  LEFT JOIN $tbi bi ON bi.id = f.bien_id
                 WHERE f.id = %d";
        return $wpdb->get_row( $wpdb->prepare( $sql, (int) $facture_id ), ARRAY_A );
    }

    /**
     * Liste des factures enrichies.
     * $filtres : array{ fournisseur_id?: int, immeuble_id?: int, statut?: string,
     *                   annee?: int, recherche?: string }
     */
    public static function get_factures_enrichies( $filtres = array() ) {
        global $wpdb;
        $tf = self::table( 'factures' );
        $tfo = self::table( 'fournisseurs' );
        $tim = self::table( 'immeubles' );
        $tbi = self::table( 'biens' );

        $where = array();
        $params = array();
        if ( ! empty( $filtres['fournisseur_id'] ) ) {
            $where[] = 'f.fournisseur_id = %d';
            $params[] = (int) $filtres['fournisseur_id'];
        }
        if ( ! empty( $filtres['immeuble_id'] ) ) {
            $where[] = 'f.immeuble_id = %d';
            $params[] = (int) $filtres['immeuble_id'];
        }
        if ( ! empty( $filtres['statut'] ) ) {
            $where[] = 'f.statut = %s';
            $params[] = $filtres['statut'];
        }
        if ( ! empty( $filtres['annee'] ) ) {
            $where[] = 'YEAR(f.date_facture) = %d';
            $params[] = (int) $filtres['annee'];
        }
        if ( ! empty( $filtres['recherche'] ) ) {
            $where[] = '(f.n_facture LIKE %s OR f.notes LIKE %s OR fo.raison_sociale LIKE %s)';
            $like = '%' . $wpdb->esc_like( $filtres['recherche'] ) . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }
        $where_sql = $where ? ( 'WHERE ' . implode( ' AND ', $where ) ) : '';

        $sql = "SELECT f.*,
                       fo.raison_sociale AS fournisseur_nom, fo.type AS fournisseur_type,
                       im.nom AS immeuble_nom,
                       bi.designation AS bien_designation, bi.n_interne AS bien_n_interne
                  FROM $tf f
                  LEFT JOIN $tfo fo ON fo.id = f.fournisseur_id
                  LEFT JOIN $tim im ON im.id = f.immeuble_id
                  LEFT JOIN $tbi bi ON bi.id = f.bien_id
                  $where_sql
                 ORDER BY f.date_facture DESC, f.id DESC";
        if ( $params ) {
            return $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A );
        }
        return $wpdb->get_results( $sql, ARRAY_A );
    }

    /**
     * Nombre d'imputations d'une facture.
     */
    public static function count_imputations_facture( $facture_id ) {
        return self::count( 'factures_imputations', array( 'facture_id' => $facture_id ) );
    }

    /**
     * Récupère les imputations d'une facture (triées par ordre).
     */
    public static function get_imputations_facture( $facture_id ) {
        global $wpdb;
        $t = self::table( 'factures_imputations' );
        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM $t WHERE facture_id = %d ORDER BY ordre ASC, id ASC",
                (int) $facture_id
            ),
            ARRAY_A
        );
    }

    /**
     * Remplace toutes les imputations d'une facture par un nouveau jeu.
     *
     * @param int   $facture_id
     * @param array $imputations Liste d'arrays normalisés (libelle, pourcentage,
     *                           recuperable, cle_repartition_id, montant_calcule)
     */
    public static function replace_imputations_facture( $facture_id, $imputations ) {
        global $wpdb;
        $t = self::table( 'factures_imputations' );
        $wpdb->delete( $t, array( 'facture_id' => (int) $facture_id ), array( '%d' ) );
        $ordre = 1;
        foreach ( $imputations as $imp ) {
            $row = array(
                'facture_id'         => (int) $facture_id,
                'libelle'            => $imp['libelle'] ?? '',
                'pourcentage'        => (float) ( $imp['pourcentage'] ?? 0 ),
                'recuperable'        => ! empty( $imp['recuperable'] ) ? 1 : 0,
                'montant_calcule'    => (float) ( $imp['montant_calcule'] ?? 0 ),
                'ordre'              => $ordre,
            );
            if ( ! empty( $imp['cle_repartition_id'] ) ) {
                $row['cle_repartition_id'] = (int) $imp['cle_repartition_id'];
            }
            $wpdb->insert( $t, $row );
            $ordre++;
        }
    }

    /**
     * Supprime une facture et toutes ses imputations.
     */
    public static function delete_facture_with_imputations( $facture_id ) {
        global $wpdb;
        $wpdb->delete( self::table( 'factures_imputations' ), array( 'facture_id' => (int) $facture_id ), array( '%d' ) );
        return $wpdb->delete( self::table( 'factures' ), array( 'id' => (int) $facture_id ), array( '%d' ) );
    }

    /**
     * Somme des pourcentages des imputations d'une facture.
     */
    public static function somme_imputations( $facture_id ) {
        global $wpdb;
        $t = self::table( 'factures_imputations' );
        $somme = $wpdb->get_var(
            $wpdb->prepare( "SELECT COALESCE(SUM(pourcentage), 0) FROM $t WHERE facture_id = %d", (int) $facture_id )
        );
        return round( (float) $somme, 4 );
    }

    /**
     * Totaux factures (TTC, HT, montant non imputé) pour des filtres donnés.
     * Pratique pour le tableau de bord et les listes.
     */
    public static function totaux_factures( $filtres = array() ) {
        global $wpdb;
        $tf = self::table( 'factures' );

        $where = array();
        $params = array();
        if ( ! empty( $filtres['immeuble_id'] ) ) {
            $where[] = 'immeuble_id = %d';
            $params[] = (int) $filtres['immeuble_id'];
        }
        if ( ! empty( $filtres['annee'] ) ) {
            $where[] = 'YEAR(date_facture) = %d';
            $params[] = (int) $filtres['annee'];
        }
        if ( ! empty( $filtres['statut'] ) ) {
            $where[] = 'statut = %s';
            $params[] = $filtres['statut'];
        }
        $where_sql = $where ? ( 'WHERE ' . implode( ' AND ', $where ) ) : '';

        $sql = "SELECT
                  COUNT(*) AS nb,
                  COALESCE(SUM(montant_ttc), 0) AS total_ttc,
                  COALESCE(SUM(montant_ht), 0) AS total_ht
                FROM $tf $where_sql";
        if ( $params ) {
            $row = $wpdb->get_row( $wpdb->prepare( $sql, $params ), ARRAY_A );
        } else {
            $row = $wpdb->get_row( $sql, ARRAY_A );
        }
        return $row ?: array( 'nb' => 0, 'total_ttc' => 0, 'total_ht' => 0 );
    }

    // ============================================================
    // v0.5.0 — Helpers Décomptes annuels
    // ============================================================

    /**
     * Liste des décomptes enrichie avec nom immeuble joint.
     */
    public static function get_decomptes_enrichis( $filtres = array() ) {
        global $wpdb;
        $td = self::table( 'decomptes' );
        $tim = self::table( 'immeubles' );

        $where = array();
        $params = array();
        if ( ! empty( $filtres['immeuble_id'] ) ) {
            $where[] = 'd.immeuble_id = %d';
            $params[] = (int) $filtres['immeuble_id'];
        }
        if ( ! empty( $filtres['annee'] ) ) {
            $where[] = 'YEAR(d.date_debut) = %d';
            $params[] = (int) $filtres['annee'];
        }
        $where_sql = $where ? ( 'WHERE ' . implode( ' AND ', $where ) ) : '';

        $sql = "SELECT d.*, im.nom AS immeuble_nom
                  FROM $td d
                  LEFT JOIN $tim im ON im.id = d.immeuble_id
                  $where_sql
                 ORDER BY d.date_debut DESC, d.id DESC";
        if ( $params ) {
            return $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A );
        }
        return $wpdb->get_results( $sql, ARRAY_A );
    }

    /**
     * Récupère un décompte avec immeuble joint.
     */
    public static function get_decompte_enrichi( $id ) {
        global $wpdb;
        $td = self::table( 'decomptes' );
        $tim = self::table( 'immeubles' );
        $sql = "SELECT d.*, im.nom AS immeuble_nom, im.adresse AS immeuble_adresse,
                       im.code_postal AS immeuble_code_postal, im.ville AS immeuble_ville
                  FROM $td d
                  LEFT JOIN $tim im ON im.id = d.immeuble_id
                 WHERE d.id = %d";
        return $wpdb->get_row( $wpdb->prepare( $sql, (int) $id ), ARRAY_A );
    }

    /**
     * Supprime un décompte et toutes ses lignes.
     */
    public static function delete_decompte_with_lignes( $id ) {
        global $wpdb;
        $wpdb->delete( self::table( 'decomptes_lignes' ), array( 'decompte_id' => (int) $id ), array( '%d' ) );
        return $wpdb->delete( self::table( 'decomptes' ), array( 'id' => (int) $id ), array( '%d' ) );
    }

    /**
     * Lignes d'un décompte (par bien).
     */
    public static function get_lignes_decompte( $decompte_id ) {
        global $wpdb;
        $t = self::table( 'decomptes_lignes' );
        $tb = self::table( 'biens' );
        $tba = self::table( 'baux' );
        $tp = self::table( 'personnes' );
        $sql = "SELECT l.*,
                       b.designation AS bien_designation, b.n_interne AS bien_n_interne, b.etage AS bien_etage,
                       p.nom AS personne_nom, p.prenom AS personne_prenom
                  FROM $t l
                  LEFT JOIN $tb b ON b.id = l.bien_id
                  LEFT JOIN $tba ba ON ba.id = l.bail_id
                  LEFT JOIN $tp p ON p.id = ba.personne_id
                 WHERE l.decompte_id = %d
                 ORDER BY b.n_interne ASC, l.id ASC";
        return $wpdb->get_results( $wpdb->prepare( $sql, (int) $decompte_id ), ARRAY_A );
    }

    /**
     * Remplace les lignes d'un décompte par un nouveau jeu (recalcul).
     */
    public static function replace_lignes_decompte( $decompte_id, $lignes ) {
        global $wpdb;
        $t = self::table( 'decomptes_lignes' );
        $wpdb->delete( $t, array( 'decompte_id' => (int) $decompte_id ), array( '%d' ) );
        foreach ( $lignes as $l ) {
            $row = array(
                'decompte_id'             => (int) $decompte_id,
                'bien_id'                 => (int) $l['bien_id'],
                'bail_id'                 => isset( $l['bail_id'] ) ? (int) $l['bail_id'] : null,
                'jours_occupation'        => (int) ( $l['jours_occupation'] ?? 0 ),
                'total_charges_calculees' => (float) ( $l['total_charges_calculees'] ?? 0 ),
                'total_acomptes_verses'   => (float) ( $l['total_acomptes_verses'] ?? 0 ),
                'solde'                   => (float) ( $l['solde'] ?? 0 ),
                'detail_calcul'           => isset( $l['detail_calcul'] ) ? wp_json_encode( $l['detail_calcul'] ) : null,
            );
            $wpdb->insert( $t, $row );
        }
    }

    /**
     * Factures avec leurs imputations récupérables sur une période, pour un immeuble.
     * Retourne un tableau de factures enrichies avec sous-tableau 'imputations_recuperables'.
     */
    public static function get_factures_recuperables_periode( $immeuble_id, $date_debut, $date_fin ) {
        global $wpdb;
        $tf = self::table( 'factures' );
        $tfi = self::table( 'factures_imputations' );
        $tfo = self::table( 'fournisseurs' );

        // 1. Toutes les factures de la période, soit rattachées à l'immeuble,
        //    soit transversales (immeuble_id NULL) MAIS avec imputation rattachée
        //    à une clé de répartition de cet immeuble.
        $sql_factures = "SELECT f.*, fo.raison_sociale AS fournisseur_nom
                           FROM $tf f
                           LEFT JOIN $tfo fo ON fo.id = f.fournisseur_id
                          WHERE f.statut IN ('payee', 'partielle')
                            AND f.date_facture BETWEEN %s AND %s
                            AND (
                                f.immeuble_id = %d
                                OR EXISTS (
                                    SELECT 1 FROM $tfi i
                                    LEFT JOIN " . self::table( 'cles_repartition' ) . " c ON c.id = i.cle_repartition_id
                                    WHERE i.facture_id = f.id AND c.immeuble_id = %d
                                )
                            )
                          ORDER BY f.date_facture ASC, f.id ASC";
        $factures = $wpdb->get_results(
            $wpdb->prepare( $sql_factures, $date_debut, $date_fin, $immeuble_id, $immeuble_id ),
            ARRAY_A
        );

        if ( empty( $factures ) ) return array();

        // 2. Pour chaque facture, charger ses imputations récupérables
        foreach ( $factures as &$f ) {
            $f['imputations_recuperables'] = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT i.* FROM $tfi i WHERE i.facture_id = %d AND i.recuperable = 1 ORDER BY i.ordre ASC, i.id ASC",
                    (int) $f['id']
                ),
                ARRAY_A
            );
        }
        unset( $f );
        return $factures;
    }

    /**
     * Tous les baux qui ont chevauché une période donnée pour un bien.
     * Retourne array de baux enrichis (avec nom locataire).
     */
    public static function get_baux_periode_bien( $bien_id, $date_debut, $date_fin ) {
        global $wpdb;
        $tb = self::table( 'baux' );
        $tp = self::table( 'personnes' );
        $sql = "SELECT b.*, p.nom AS personne_nom, p.prenom AS personne_prenom
                  FROM $tb b
                  LEFT JOIN $tp p ON p.id = b.personne_id
                 WHERE b.bien_id = %d
                   AND b.date_entree <= %s
                   AND ( b.date_sortie IS NULL OR b.date_sortie >= %s )
                 ORDER BY b.date_entree ASC";
        return $wpdb->get_results(
            $wpdb->prepare( $sql, (int) $bien_id, $date_fin, $date_debut ),
            ARRAY_A
        );
    }

    /**
     * Somme des acomptes versés (montant_acompte) d'un bail entre 2 dates.
     * Compte uniquement les encaissements avec statut 'valide'.
     */
    public static function sum_acomptes_bail_periode( $bail_id, $date_debut, $date_fin ) {
        global $wpdb;
        $t = self::table( 'encaissements' );
        $sql = "SELECT COALESCE(SUM(montant_acompte), 0)
                  FROM $t
                 WHERE bail_id = %d
                   AND statut = 'valide'
                   AND date_ecriture BETWEEN %s AND %s";
        return (float) $wpdb->get_var(
            $wpdb->prepare( $sql, (int) $bail_id, $date_debut, $date_fin )
        );
    }

    /**
     * Récupère les décomptes (statut definitif ou envoye) qui ont une ligne
     * non nulle pour un bail donné. Utilisé pour proposer une régularisation
     * lors de l'émission d'une facture de loyer mensuelle.
     */
    public static function get_decomptes_applicables_pour_bail( $bail_id ) {
        global $wpdb;
        $td = self::table( 'decomptes' );
        $tdl = self::table( 'decomptes_lignes' );
        $tim = self::table( 'immeubles' );
        $sql = "SELECT d.*, im.nom AS immeuble_nom,
                       dl.solde AS ligne_solde,
                       dl.jours_occupation AS ligne_jours,
                       dl.total_charges_calculees AS ligne_charges,
                       dl.total_acomptes_verses AS ligne_acomptes,
                       dl.id AS ligne_id
                  FROM $td d
                  INNER JOIN $tdl dl ON dl.decompte_id = d.id AND dl.bail_id = %d
                  LEFT JOIN $tim im ON im.id = d.immeuble_id
                 WHERE d.statut IN ('definitif', 'envoye')
                   AND dl.solde != 0
                 ORDER BY d.date_fin DESC, d.id DESC";
        return $wpdb->get_results( $wpdb->prepare( $sql, (int) $bail_id ), ARRAY_A );
    }

    /**
     * Récupère une ligne de décompte précise pour un (décompte, bail).
     */
    public static function get_ligne_decompte( $decompte_id, $bail_id ) {
        global $wpdb;
        $t = self::table( 'decomptes_lignes' );
        return $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM $t WHERE decompte_id = %d AND bail_id = %d LIMIT 1",
                (int) $decompte_id, (int) $bail_id
            ),
            ARRAY_A
        );
    }

    // ============================================================
    // v0.6.0 — Helpers Compte d'exploitation & Tableau de bord
    // ============================================================

    /**
     * Récapitulatif des encaissements par bail sur une période.
     * Retourne pour chaque bail actif/ayant chevauché la période :
     * total_du_attendu, total_encaisse, nb_mois_attendu, nb_mois_paye, retard.
     *
     * @param int    $immeuble_id (0 = tous)
     * @param string $date_debut YYYY-MM-DD
     * @param string $date_fin   YYYY-MM-DD
     * @return array
     */
    public static function recap_encaissements_par_bail( $immeuble_id, $date_debut, $date_fin ) {
        global $wpdb;
        $tba = self::table( 'baux' );
        $tb  = self::table( 'biens' );
        $tp  = self::table( 'personnes' );
        $te  = self::table( 'encaissements' );

        // 1. Baux qui ont chevauché la période
        $where = array( 'ba.date_entree <= %s', '(ba.date_sortie IS NULL OR ba.date_sortie >= %s)' );
        $params = array( $date_fin, $date_debut );
        if ( $immeuble_id ) {
            $where[] = 'b.immeuble_id = %d';
            $params[] = (int) $immeuble_id;
        }
        $where_sql = 'WHERE ' . implode( ' AND ', $where );

        $sql = "SELECT ba.*,
                       b.designation AS bien_designation, b.n_interne AS bien_n_interne, b.immeuble_id,
                       p.nom AS personne_nom, p.prenom AS personne_prenom
                  FROM $tba ba
                  LEFT JOIN $tb b ON b.id = ba.bien_id
                  LEFT JOIN $tp p ON p.id = ba.personne_id
                  $where_sql
                  ORDER BY b.n_interne ASC, ba.date_entree ASC";
        $baux = $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A );

        $debut_ts = strtotime( $date_debut );
        $fin_ts   = strtotime( $date_fin );

        $rows = array();
        foreach ( $baux as $b ) {
            // Période active du bail sur la période de référence
            $bd = max( $debut_ts, strtotime( $b['date_entree'] ) );
            $bf = $b['date_sortie'] ? min( $fin_ts, strtotime( $b['date_sortie'] ) ) : $fin_ts;
            if ( $bf < $bd ) continue;

            // Nombre de mois "attendus" (= mois calendaires couverts)
            $start = new DateTime( date( 'Y-m-01', $bd ) );
            $stop  = new DateTime( date( 'Y-m-01', $bf ) );
            $diff  = $start->diff( $stop );
            $nb_mois = $diff->y * 12 + $diff->m + 1;

            $loyer  = (float) $b['loyer_mensuel_net'];
            $acompte = (float) $b['acompte_mensuel_charges'];
            $mensuel = $loyer + $acompte;
            $total_du = round( $mensuel * $nb_mois, 2 );

            // Encaissements valides reçus sur la période effective du bail
            $encaisse_loyer = (float) $wpdb->get_var( $wpdb->prepare(
                "SELECT COALESCE(SUM(montant_loyer), 0) FROM $te
                  WHERE bail_id = %d AND statut = 'valide' AND date_ecriture BETWEEN %s AND %s",
                $b['id'], date( 'Y-m-d', $bd ), date( 'Y-m-d', $bf )
            ) );
            $encaisse_acompte = (float) $wpdb->get_var( $wpdb->prepare(
                "SELECT COALESCE(SUM(montant_acompte), 0) FROM $te
                  WHERE bail_id = %d AND statut = 'valide' AND date_ecriture BETWEEN %s AND %s",
                $b['id'], date( 'Y-m-d', $bd ), date( 'Y-m-d', $bf )
            ) );
            $encaisse_autres = (float) $wpdb->get_var( $wpdb->prepare(
                "SELECT COALESCE(SUM(montant_autres), 0) FROM $te
                  WHERE bail_id = %d AND statut = 'valide' AND date_ecriture BETWEEN %s AND %s",
                $b['id'], date( 'Y-m-d', $bd ), date( 'Y-m-d', $bf )
            ) );
            $total_encaisse = round( $encaisse_loyer + $encaisse_acompte + $encaisse_autres, 2 );

            // Nombre de mois marqués comme payés (encaissement valide avec mois_concerne renseigné)
            $nb_mois_payes = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(DISTINCT mois_concerne) FROM $te
                  WHERE bail_id = %d AND statut = 'valide' AND mois_concerne IS NOT NULL AND mois_concerne != ''",
                $b['id']
            ) );

            // Date du dernier encaissement
            $dernier_paiement = $wpdb->get_var( $wpdb->prepare(
                "SELECT MAX(date_ecriture) FROM $te WHERE bail_id = %d AND statut = 'valide'",
                $b['id']
            ) );

            // Retard
            $retard = round( $total_du - $total_encaisse, 2 );

            $rows[] = array(
                'bail'             => $b,
                'periode_debut'    => date( 'Y-m-d', $bd ),
                'periode_fin'      => date( 'Y-m-d', $bf ),
                'mensuel'          => $mensuel,
                'loyer_mensuel'    => $loyer,
                'acompte_mensuel'  => $acompte,
                'nb_mois_attendu'  => $nb_mois,
                'total_du'         => $total_du,
                'total_encaisse'   => $total_encaisse,
                'encaisse_loyer'   => $encaisse_loyer,
                'encaisse_acompte' => $encaisse_acompte,
                'encaisse_autres'  => $encaisse_autres,
                'nb_mois_payes'    => $nb_mois_payes,
                'dernier_paiement' => $dernier_paiement,
                'retard'           => $retard,
                'statut_paiement'  => self::diagnostic_paiement( $retard, $mensuel, $dernier_paiement, $bf ),
            );
        }
        return $rows;
    }

    /**
     * Diagnostic verbal du statut de paiement.
     */
    private static function diagnostic_paiement( $retard, $mensuel, $dernier_paiement, $fin_ts_periode ) {
        if ( abs( $retard ) < 0.01 ) return 'a_jour';
        if ( $retard < -0.01 ) return 'avance';
        // retard > 0
        if ( $mensuel > 0 ) {
            $mois_retard = $retard / $mensuel;
            if ( $mois_retard < 0.5 ) return 'retard_leger';
            if ( $mois_retard < 1.5 ) return 'retard_1_mois';
            if ( $mois_retard < 3 )   return 'retard_2_3_mois';
            return 'retard_grave';
        }
        return 'retard_leger';
    }

    /**
     * Compte d'exploitation simplifié pour un immeuble sur une période.
     *
     * @return array {
     *   recettes_loyers,
     *   recettes_acomptes,
     *   recettes_autres,
     *   recettes_total,
     *   charges_recuperables,
     *   charges_non_recuperables,
     *   charges_total,
     *   resultat_brut,
     *   factures_par_categorie,
     * }
     */
    public static function compte_exploitation( $immeuble_id, $date_debut, $date_fin ) {
        global $wpdb;
        $te = self::table( 'encaissements' );
        $tba = self::table( 'baux' );
        $tb = self::table( 'biens' );
        $tf = self::table( 'factures' );
        $tfi = self::table( 'factures_imputations' );
        $tfo = self::table( 'fournisseurs' );

        // 1. Recettes : encaissements des baux dont les biens sont dans cet immeuble
        $recettes_sql = "SELECT
                COALESCE(SUM(e.montant_loyer), 0) AS total_loyer,
                COALESCE(SUM(e.montant_acompte), 0) AS total_acompte,
                COALESCE(SUM(e.montant_autres), 0) AS total_autres
              FROM $te e
              INNER JOIN $tba ba ON ba.id = e.bail_id
              INNER JOIN $tb b ON b.id = ba.bien_id
              WHERE b.immeuble_id = %d
                AND e.statut = 'valide'
                AND e.date_ecriture BETWEEN %s AND %s";
        $recettes = $wpdb->get_row( $wpdb->prepare( $recettes_sql, $immeuble_id, $date_debut, $date_fin ), ARRAY_A );

        $recettes_loyers   = (float) $recettes['total_loyer'];
        $recettes_acomptes = (float) $recettes['total_acompte'];
        $recettes_autres   = (float) $recettes['total_autres'];

        // 2. Charges : factures payées ou partielles rattachées à l'immeuble
        // Pour chaque facture, on ventile via imputations en récupérable / non récupérable
        $factures_sql = "SELECT f.*, fo.raison_sociale AS fournisseur_nom, fo.type AS fournisseur_type
              FROM $tf f
              LEFT JOIN $tfo fo ON fo.id = f.fournisseur_id
              WHERE f.statut IN ('payee', 'partielle')
                AND f.date_facture BETWEEN %s AND %s
                AND (
                    f.immeuble_id = %d
                    OR EXISTS (
                        SELECT 1 FROM $tfi i
                        LEFT JOIN " . self::table( 'cles_repartition' ) . " c ON c.id = i.cle_repartition_id
                        WHERE i.facture_id = f.id AND c.immeuble_id = %d
                    )
                )";
        $factures = $wpdb->get_results( $wpdb->prepare( $factures_sql, $date_debut, $date_fin, $immeuble_id, $immeuble_id ), ARRAY_A );

        $charges_recuperables = 0;
        $charges_non_recuperables = 0;
        $factures_par_categorie = array(); // type fournisseur => array(ttc, recup, non_recup)

        foreach ( $factures as $f ) {
            $imps = $wpdb->get_results( $wpdb->prepare(
                "SELECT * FROM $tfi WHERE facture_id = %d", $f['id']
            ), ARRAY_A );

            $ttc = (float) $f['montant_ttc'];
            $f_recup = 0; $f_non_recup = 0;
            $total_pct = 0;
            foreach ( $imps as $i ) {
                $montant = round( $ttc * (float) $i['pourcentage'] / 100, 2 );
                $total_pct += (float) $i['pourcentage'];
                if ( $i['recuperable'] ) {
                    $f_recup += $montant;
                } else {
                    $f_non_recup += $montant;
                }
            }
            // Si imputations < 100 %, le reste est par défaut "non-récupérable" (charge propriétaire)
            if ( $total_pct < 99.99 ) {
                $reste = round( $ttc * ( 100 - $total_pct ) / 100, 2 );
                $f_non_recup += $reste;
            } elseif ( empty( $imps ) ) {
                // Aucune imputation : tout en non-récupérable par défaut
                $f_non_recup += $ttc;
            }

            $charges_recuperables += $f_recup;
            $charges_non_recuperables += $f_non_recup;

            $cat = $f['fournisseur_type'] ?? 'autre';
            if ( ! isset( $factures_par_categorie[ $cat ] ) ) {
                $factures_par_categorie[ $cat ] = array( 'ttc' => 0, 'recup' => 0, 'non_recup' => 0, 'nb' => 0 );
            }
            $factures_par_categorie[ $cat ]['ttc'] += $ttc;
            $factures_par_categorie[ $cat ]['recup'] += $f_recup;
            $factures_par_categorie[ $cat ]['non_recup'] += $f_non_recup;
            $factures_par_categorie[ $cat ]['nb']++;
        }

        $recettes_total = $recettes_loyers + $recettes_acomptes + $recettes_autres;
        $charges_total  = $charges_recuperables + $charges_non_recuperables;
        $resultat_brut  = $recettes_total - $charges_non_recuperables; // les recup sont neutres (= acomptes - charges récup)

        return array(
            'recettes_loyers'         => $recettes_loyers,
            'recettes_acomptes'       => $recettes_acomptes,
            'recettes_autres'         => $recettes_autres,
            'recettes_total'          => $recettes_total,
            'charges_recuperables'    => $charges_recuperables,
            'charges_non_recuperables' => $charges_non_recuperables,
            'charges_total'           => $charges_total,
            'resultat_brut'           => $resultat_brut,
            'nb_factures'             => count( $factures ),
            'factures_par_categorie'  => $factures_par_categorie,
        );
    }
}
