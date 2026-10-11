<?php
/**
 * Couche « compte » (tenant) du plugin 100gérance — v1.1.0.
 *
 * Toutes les données métier portent une colonne compte_id. Cette classe est
 * LE point de résolution du compte courant et LA source des clauses SQL de
 * cloisonnement. Rien d'autre dans le plugin ne décide « à qui appartient
 * quoi ».
 *
 * Deux régimes, sans changement de code :
 *
 *  • Installation autonome (pas de compagnon SaaS) : un seul compte,
 *    GERANCE_COMPTE_DEFAUT (= 1), créé automatiquement à la mise à jour.
 *    Tout utilisateur autorisé (Gerance_Auth) travaille dans ce compte.
 *    Comportement identique aux versions 1.0.x.
 *
 *  • Portail multi-comptes (compagnon centgerance-saas présent) : le
 *    compagnon répond au filtre `gerance_saas_mode` (true) ; le compte
 *    courant est alors résolu depuis la table des membres — et UNIQUEMENT
 *    depuis elle. Un utilisateur sans appartenance n'a aucun compte (0) et
 *    n'accède à rien.
 *
 * Règle absolue (leçon NutriPatient 1.13.17) : les murs sont ici, dans le
 * cœur. Si le compagnon disparaît, le cloisonnement reste : le repli n'est
 * jamais « tout le monde voit tout » mais « chacun reste dans son compte ».
 *
 * @package CentGerance
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Gerance_Tenant {

    /** Identifiant du compte unique d'une installation autonome. */
    const COMPTE_DEFAUT = 1;

    /** Rôles de membre d'un compte. */
    const ROLE_PROPRIETAIRE = 'proprietaire';
    const ROLE_COLLABORATEUR = 'collaborateur';
    const ROLE_LECTURE       = 'lecture';

    /** Cache de résolution pour la requête courante. */
    private static $resolved = null;
    private static $override = null;

    /**
     * Mode portail multi-comptes ? Décidé par le compagnon via filtre.
     * En autonome : false.
     */
    public static function saas_mode() {
        return (bool) apply_filters( 'gerance_saas_mode', false );
    }

    /**
     * Identifiant du compte courant (0 = aucun compte → aucun accès).
     *
     * Résolution, dans l'ordre :
     *  1. surcharge explicite posée par enter() (import, admin plateforme,
     *     tâches système) ;
     *  2. filtre `gerance_tenant_id` (le compagnon peut imposer sa résolution,
     *     p. ex. « compte visité » par l'admin plateforme, journalisé) ;
     *  3. appartenance en base (table comptes_membres) : compte mémorisé en
     *     user_meta s'il en fait partie, sinon la première appartenance ;
     *  4. autonome uniquement : COMPTE_DEFAUT.
     *
     * Jamais lu depuis un paramètre HTTP.
     */
    public static function id() {
        if ( self::$override !== null ) {
            return (int) self::$override;
        }
        if ( self::$resolved !== null ) {
            return self::$resolved;
        }

        $id = 0;
        $user_id = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;

        $filtered = apply_filters( 'gerance_tenant_id', null, $user_id );
        if ( $filtered !== null ) {
            $id = (int) $filtered;
        } elseif ( $user_id > 0 ) {
            $memberships = self::memberships( $user_id );
            if ( ! empty( $memberships ) ) {
                $pref = (int) get_user_meta( $user_id, 'gerance_compte_courant', true );
                $id = ( $pref && isset( $memberships[ $pref ] ) ) ? $pref : (int) array_key_first( $memberships );
            } elseif ( ! self::saas_mode() ) {
                $id = self::COMPTE_DEFAUT;
            }
        } elseif ( ! self::saas_mode() && ( defined( 'WP_CLI' ) && WP_CLI ) ) {
            // Ligne de commande en autonome (maintenance, tests) : compte unique.
            $id = self::COMPTE_DEFAUT;
        }

        self::$resolved = $id;
        return $id;
    }

    /**
     * Force le compte courant pour la suite de la requête (import d'un
     * compte, opérations plateforme). Retourne l'ancienne surcharge pour
     * restauration par leave().
     */
    public static function enter( $compte_id ) {
        $prev = self::$override;
        self::$override = (int) $compte_id;
        return $prev;
    }

    public static function leave( $prev = null ) {
        self::$override = $prev;
    }

    /** Vide le cache de résolution (après changement d'appartenance). */
    public static function reset() {
        self::$resolved = null;
    }

    /**
     * Clause SQL de cloisonnement, à concaténer après un WHERE existant.
     * L'identifiant est un entier maîtrisé par le plugin : interpolation sûre.
     *
     * @param string $alias Alias de table (ex. 'b') ; vide = colonne nue.
     * @return string " AND b.compte_id = 3 "
     */
    public static function clause( $alias = '' ) {
        $col = $alias !== '' ? $alias . '.compte_id' : 'compte_id';
        return ' AND ' . $col . ' = ' . (int) self::id() . ' ';
    }

    /**
     * Même chose sans le AND initial, pour démarrer un WHERE.
     */
    public static function cond( $alias = '' ) {
        $col = $alias !== '' ? $alias . '.compte_id' : 'compte_id';
        return $col . ' = ' . (int) self::id();
    }

    /**
     * Vérifie qu'une ligne (tableau associatif) appartient au compte courant.
     */
    public static function owns( $row ) {
        if ( ! is_array( $row ) || ! isset( $row['compte_id'] ) ) {
            return false;
        }
        return (int) $row['compte_id'] === (int) self::id();
    }

    // ============================================================
    // Comptes et membres
    // ============================================================

    /**
     * Appartenances d'un utilisateur : [compte_id => role].
     */
    public static function memberships( $user_id ) {
        global $wpdb;
        $t = GERANCE_TABLE_PREFIX . 'comptes_membres';
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT compte_id, role FROM $t WHERE user_id = %d AND actif = 1 ORDER BY compte_id ASC",
            (int) $user_id
        ), ARRAY_A );
        $out = array();
        foreach ( (array) $rows as $r ) {
            $out[ (int) $r['compte_id'] ] = $r['role'];
        }
        return $out;
    }

    /**
     * Rôle de l'utilisateur courant dans le compte courant.
     * En autonome sans ligne de membre : propriétaire (comportement 1.0.x).
     */
    public static function role( $user_id = null ) {
        $user_id = $user_id ?: get_current_user_id();
        $m = self::memberships( $user_id );
        $cid = self::id();
        if ( isset( $m[ $cid ] ) ) {
            return $m[ $cid ];
        }
        return ( ! self::saas_mode() && $cid === self::COMPTE_DEFAUT ) ? self::ROLE_PROPRIETAIRE : '';
    }

    public static function can_write() {
        return in_array( self::role(), array( self::ROLE_PROPRIETAIRE, self::ROLE_COLLABORATEUR ), true );
    }

    public static function can_manage() {
        return self::role() === self::ROLE_PROPRIETAIRE;
    }

    /**
     * Fiche du compte courant (ou d'un compte donné).
     */
    public static function compte( $compte_id = null ) {
        global $wpdb;
        $compte_id = $compte_id === null ? self::id() : (int) $compte_id;
        if ( ! $compte_id ) return null;
        $t = GERANCE_TABLE_PREFIX . 'comptes';
        return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE id = %d", $compte_id ), ARRAY_A );
    }

    /**
     * Crée un compte et retourne son id. Le propriétaire est ajouté comme membre.
     */
    public static function create( $nom, $owner_user_id = 0, $extra = array() ) {
        global $wpdb;
        $t = GERANCE_TABLE_PREFIX . 'comptes';
        $data = array_merge( array(
            'nom'              => (string) $nom,
            'statut'           => 'actif',
            'plan'             => 'gratuit',
            'plan_expire'      => null,
            'quota_immeubles'  => 1,
            'owner_user_id'    => (int) $owner_user_id,
        ), $extra );
        $wpdb->insert( $t, $data ); // gerance-scan: ok (table comptes)
        $id = (int) $wpdb->insert_id;
        if ( $id && $owner_user_id ) {
            self::add_member( $id, $owner_user_id, self::ROLE_PROPRIETAIRE );
        }
        do_action( 'gerance_compte_created', $id, $data );
        return $id;
    }

    public static function add_member( $compte_id, $user_id, $role = self::ROLE_COLLABORATEUR ) {
        global $wpdb;
        $t = GERANCE_TABLE_PREFIX . 'comptes_membres';
        $exists = $wpdb->get_var( $wpdb->prepare(
            "SELECT id FROM $t WHERE compte_id = %d AND user_id = %d", (int) $compte_id, (int) $user_id
        ) );
        if ( $exists ) {
            $wpdb->update( $t, array( 'role' => $role, 'actif' => 1 ), array( 'id' => (int) $exists ) ); // gerance-scan: ok (membres)
        } else {
            $wpdb->insert( $t, array(
                'compte_id' => (int) $compte_id,
                'user_id'   => (int) $user_id,
                'role'      => $role,
                'actif'     => 1,
            ) );
        }
        self::reset();
        return true;
    }

    public static function remove_member( $compte_id, $user_id ) {
        global $wpdb;
        $t = GERANCE_TABLE_PREFIX . 'comptes_membres';
        $wpdb->delete( $t, array( 'compte_id' => (int) $compte_id, 'user_id' => (int) $user_id ) );
        self::reset();
    }

    /**
     * Mémorise le compte courant d'un utilisateur multi-comptes.
     * Refusé s'il n'en est pas membre.
     */
    public static function switch_to( $compte_id, $user_id = null ) {
        $user_id = $user_id ?: get_current_user_id();
        $m = self::memberships( $user_id );
        if ( ! isset( $m[ (int) $compte_id ] ) ) return false;
        update_user_meta( $user_id, 'gerance_compte_courant', (int) $compte_id );
        self::reset();
        return true;
    }

    /**
     * Nombre d'immeubles du compte (base des quotas). TOUS les immeubles,
     * visibles ou non : masquer un immeuble ne libère pas de quota.
     */
    public static function count_immeubles( $compte_id = null ) {
        global $wpdb;
        $compte_id = $compte_id === null ? self::id() : (int) $compte_id;
        $t = GERANCE_TABLE_PREFIX . 'immeubles';
        return (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM $t WHERE compte_id = %d", $compte_id
        ) );
    }

    // ============================================================
    // Journal
    // ============================================================

    /**
     * Journalise une action métier dans le compte courant.
     */
    public static function log( $action, $table = '', $objet_id = 0, $detail = '' ) {
        global $wpdb;
        $t = GERANCE_TABLE_PREFIX . 'journal';
        if ( is_array( $detail ) || is_object( $detail ) ) {
            $detail = wp_json_encode( $detail );
        }
        $wpdb->insert( $t, array(
            'compte_id' => (int) self::id(),
            'user_id'   => (int) get_current_user_id(),
            'action'    => substr( (string) $action, 0, 60 ),
            'objet_table' => substr( (string) $table, 0, 60 ),
            'objet_id'  => (int) $objet_id,
            'detail'    => (string) $detail,
            'ip'        => substr( (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ), 0, 45 ),
            'cree_le'   => current_time( 'mysql' ),
        ) );
    }
}
