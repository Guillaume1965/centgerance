<?php
/**
 * Classe Gerance_Settings.
 *
 * Réglages du compte courant (créancier, QR-IBAN, autorité de conciliation…).
 * Depuis 1.1.0 : stockés PAR COMPTE dans la table comptes_reglages (cf. plus bas).
 * Avant 1.1.0 : options WordPress globales préfixées 'gerance_' (migrées).
 *
 * @package Gerance
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Gerance_Settings {

    const OPTION_PREFIX = 'gerance_';

    /**
     * Liste des champs gérés, avec valeurs par défaut.
     */
    public static function fields() {
        return array(
            // Créancier (= émetteur des factures de loyer)
            'creancier_nom'         => '',
            'creancier_adresse'     => '',
            'creancier_code_postal' => '',
            'creancier_ville'       => '',
            'creancier_pays'        => 'CH',
            'creancier_iban'        => '',
            'creancier_iban_qr'     => '', // QR-IBAN (commence par CH ou LI, dans plage 30000-31999)
            // Référence cantonale (pour les modèles de lettres)
            'autorite_conciliation_defaut' => '',
            // Note explicative affichée à côté du « solde de provision reporté »
            // dans les décomptes et lettres de régularisation (ex. origine du report).
            'report_provision_note' => 'Provisions de l\'exercice précédent reprises de la gérance sortante.',
            // Bloc soutien / dons (affiché dans la page À propos)
            'don_paypal_url'        => '',
            'don_twint_image_url'   => '',
            'don_twint_legend'      => '',
            'don_iban'              => '',
            'don_iban_titulaire'    => '',
        );
    }

    // ============================================================
    // v1.1.0 — Stockage PAR COMPTE (table comptes_reglages).
    //
    // L'API publique (get / set / all / update_from_post) est inchangée :
    // les pages, le moteur de lettres et le QR-bill ne voient aucune
    // différence. Seul le magasin change : wp_options (global, 1.0.x) →
    // une ligne (compte_id, clé, valeur). La migration 1.0.x → 1.1.0 recopie
    // les anciennes options dans le compte 1 (Gerance_Installer).
    // ============================================================

    /** Cache par requête : [compte_id => [clé => valeur]]. */
    private static $cache = array();

    private static function load( $compte_id ) {
        if ( isset( self::$cache[ $compte_id ] ) ) return self::$cache[ $compte_id ];
        global $wpdb;
        $t = GERANCE_TABLE_PREFIX . 'comptes_reglages';
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT cle, valeur FROM $t WHERE compte_id = %d", $compte_id
        ), ARRAY_A );
        $out = array();
        foreach ( (array) $rows as $r ) {
            $out[ $r['cle'] ] = maybe_unserialize( $r['valeur'] );
        }
        self::$cache[ $compte_id ] = $out;
        return $out;
    }

    /** Vide le cache (tests, import). */
    public static function flush_cache() {
        self::$cache = array();
    }

    /**
     * Valeur brute stockée pour le compte courant, ou null si absente.
     */
    private static function raw( $key ) {
        $cid = (int) Gerance_Tenant::id();
        if ( ! $cid ) return null;
        $vals = self::load( $cid );
        return array_key_exists( $key, $vals ) ? $vals[ $key ] : null;
    }

    /**
     * Récupère une option (avec fallback sur la valeur par défaut).
     * Le 2e paramètre $default permet de surcharger la valeur par défaut.
     */
    public static function get( $key, $default = null ) {
        $defaults = self::fields();
        $val = self::raw( $key );
        if ( ! array_key_exists( $key, $defaults ) ) {
            return $val !== null ? $val : $default;
        }
        if ( $val !== null && $val !== '' ) return $val;
        // Si valeur vide en DB et default explicite fourni, l'utiliser
        if ( $default !== null && ( $val === null || $val === '' ) ) return $default;
        return $defaults[ $key ];
    }

    /**
     * Met à jour une option du compte courant.
     */
    public static function set( $key, $value ) {
        $defaults = self::fields();
        if ( ! array_key_exists( $key, $defaults ) ) return false;
        return self::set_raw( $key, $value );
    }

    /**
     * Écrit une clé quelconque (utilisé aussi par le compagnon pour ses
     * propres réglages de compte, ex. logo, identités).
     */
    public static function set_raw( $key, $value ) {
        global $wpdb;
        $cid = (int) Gerance_Tenant::id();
        if ( ! $cid ) return false;
        $t = GERANCE_TABLE_PREFIX . 'comptes_reglages';
        $r = $wpdb->query( $wpdb->prepare(
            "INSERT INTO $t (compte_id, cle, valeur) VALUES (%d, %s, %s)
             ON DUPLICATE KEY UPDATE valeur = VALUES(valeur)",
            $cid, $key, maybe_serialize( $value )
        ) );
        unset( self::$cache[ $cid ] );
        return $r !== false;
    }

    /**
     * Récupère toutes les valeurs sous forme de tableau associatif.
     */
    public static function all() {
        $out = array();
        foreach ( array_keys( self::fields() ) as $k ) {
            $out[ $k ] = self::get( $k );
        }
        return $out;
    }

    /**
     * Met à jour plusieurs options depuis un tableau (typiquement $_POST).
     */
    public static function update_from_post( $post ) {
        $changed = 0;
        $textarea_fields = array( 'creancier_adresse', 'autorite_conciliation_defaut' );
        foreach ( array_keys( self::fields() ) as $k ) {
            if ( isset( $post[ $k ] ) ) {
                if ( in_array( $k, $textarea_fields, true ) ) {
                    $val = sanitize_textarea_field( wp_unslash( $post[ $k ] ) );
                } else {
                    $val = sanitize_text_field( wp_unslash( $post[ $k ] ) );
                }
                // Normalisation IBAN
                if ( in_array( $k, array( 'creancier_iban', 'creancier_iban_qr', 'don_iban' ), true ) ) {
                    $val = Gerance_Validator::normalize_iban( $val );
                }
                if ( self::set( $k, $val ) ) $changed++;
            }
        }
        return $changed;
    }

    /**
     * Vérifie qu'un QR-IBAN suisse est syntaxiquement valide pour QR-bill.
     * QR-IBAN : positions 5-9 (IID = institution ID) doivent être entre 30000 et 31999.
     */
    public static function is_qr_iban( $iban ) {
        $iban = preg_replace( '/\s+/', '', strtoupper( (string) $iban ) );
        if ( ! preg_match( '/^CH\d{19}$/', $iban ) && ! preg_match( '/^LI\d{19}$/', $iban ) ) {
            return false;
        }
        $iid = substr( $iban, 4, 5 );
        return ( (int) $iid >= 30000 && (int) $iid <= 31999 );
    }

    /**
     * Validation IBAN classique (CH ou LI, longueur 21).
     */
    public static function is_valid_iban_ch( $iban ) {
        $iban = preg_replace( '/\s+/', '', strtoupper( (string) $iban ) );
        return (bool) preg_match( '/^(CH|LI)\d{19}$/', $iban );
    }
}
