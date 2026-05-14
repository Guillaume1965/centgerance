<?php
/**
 * Classe Gerance_Settings.
 *
 * Helper d'accès aux options WordPress propres au plugin gerance.
 * Les options sont stockées via update_option / get_option avec préfixe
 * 'gerance_' pour éviter toute collision.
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
            // Bloc soutien / dons (affiché dans la page À propos)
            'don_paypal_url'        => '',
            'don_twint_image_url'   => '',
            'don_twint_legend'      => '',
            'don_iban'              => '',
            'don_iban_titulaire'    => '',
        );
    }

    /**
     * Récupère une option (avec fallback sur la valeur par défaut).
     * Le 2e paramètre $default permet de surcharger la valeur par défaut.
     */
    public static function get( $key, $default = null ) {
        $defaults = self::fields();
        if ( ! array_key_exists( $key, $defaults ) ) {
            // Champ inconnu : on lit quand même l'option si elle existe
            $val = get_option( self::OPTION_PREFIX . $key, null );
            return $val !== null ? $val : $default;
        }
        $val = get_option( self::OPTION_PREFIX . $key, null );
        if ( $val !== null && $val !== '' ) return $val;
        // Si valeur vide en DB et default explicite fourni, l'utiliser
        if ( $default !== null && ( $val === null || $val === '' ) ) return $default;
        return $defaults[ $key ];
    }

    /**
     * Met à jour une option.
     */
    public static function set( $key, $value ) {
        $defaults = self::fields();
        if ( ! array_key_exists( $key, $defaults ) ) return false;
        return update_option( self::OPTION_PREFIX . $key, $value );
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
