<?php
/**
 * Helpers de formulaires du plugin gerance.
 *
 * Gestion CSRF via les nonces WordPress, lecture sanitarisée des champs POST,
 * détection de l'action courante.
 *
 * @package Gerance
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Gerance_Form {

    const NONCE_FIELD = 'gerance_nonce';

    /**
     * Émet un champ caché contenant le nonce pour une action donnée.
     *
     * @param string $action Nom de l'action (ex: 'save_immeuble')
     */
    public static function nonce_field( $action ) {
        wp_nonce_field( 'gerance_' . $action, self::NONCE_FIELD );
    }

    /**
     * Vérifie le nonce de la requête courante.
     *
     * Si invalide, ajoute un flash d'erreur et redirige vers la page passée
     * en paramètre. Sinon, retourne true.
     *
     * @param string $action      Nom de l'action
     * @param string $redirect_to URL de redirection en cas d'échec
     */
    public static function verify_nonce( $action, $redirect_to ) {
        $nonce = isset( $_POST[ self::NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ) : '';
        if ( ! wp_verify_nonce( $nonce, 'gerance_' . $action ) ) {
            Gerance_Flash::error( 'Jeton de sécurité invalide ou expiré. Veuillez réessayer.' );
            wp_safe_redirect( $redirect_to );
            exit;
        }
        return true;
    }

    /**
     * Indique si la requête courante est un POST.
     */
    public static function is_post() {
        return isset( $_SERVER['REQUEST_METHOD'] ) && strtoupper( $_SERVER['REQUEST_METHOD'] ) === 'POST';
    }

    /**
     * Récupère un champ POST sanitarisé (texte simple).
     */
    public static function post( $key, $default = '' ) {
        if ( ! isset( $_POST[ $key ] ) ) {
            return $default;
        }
        return sanitize_text_field( wp_unslash( $_POST[ $key ] ) );
    }

    /**
     * Récupère un champ POST en texte multilignes.
     */
    public static function post_textarea( $key, $default = '' ) {
        if ( ! isset( $_POST[ $key ] ) ) {
            return $default;
        }
        return sanitize_textarea_field( wp_unslash( $_POST[ $key ] ) );
    }

    /**
     * Récupère un champ POST email.
     */
    public static function post_email( $key, $default = '' ) {
        if ( ! isset( $_POST[ $key ] ) ) {
            return $default;
        }
        $value = sanitize_email( wp_unslash( $_POST[ $key ] ) );
        return $value ?: $default;
    }

    /**
     * Récupère un entier.
     */
    public static function post_int( $key, $default = 0 ) {
        if ( ! isset( $_POST[ $key ] ) || $_POST[ $key ] === '' ) {
            return $default;
        }
        return (int) $_POST[ $key ];
    }

    /**
     * Récupère un décimal (CHF). Convertit virgules en points, retourne null
     * si vide.
     */
    public static function post_decimal( $key, $default = null ) {
        if ( ! isset( $_POST[ $key ] ) ) {
            return $default;
        }
        return self::to_decimal( wp_unslash( $_POST[ $key ] ), $default );
    }

    /**
     * Convertit une valeur brute (chaîne) en float suisse-tolérant :
     * accepte la virgule décimale et les séparateurs de milliers
     * (espace, espace insécable, apostrophe). Retourne $default si vide/invalide.
     */
    public static function to_decimal( $raw, $default = null ) {
        $raw = trim( (string) $raw );
        if ( $raw === '' ) {
            return $default;
        }
        $clean = str_replace( array( ' ', "'", "\xc2\xa0" ), '', $raw );
        $clean = str_replace( ',', '.', $clean );
        if ( ! is_numeric( $clean ) ) {
            return $default;
        }
        return (float) $clean;
    }

    /**
     * Récupère une date au format Y-m-d, retourne null si vide ou invalide.
     */
    public static function post_date( $key, $default = null ) {
        if ( ! isset( $_POST[ $key ] ) ) {
            return $default;
        }
        $raw = trim( (string) wp_unslash( $_POST[ $key ] ) );
        if ( $raw === '' ) {
            return $default;
        }
        $ts = strtotime( $raw );
        if ( $ts === false ) {
            return $default;
        }
        return gmdate( 'Y-m-d', $ts );
    }

    /**
     * Récupère une case à cocher : 1 si présent, 0 sinon.
     */
    public static function post_checkbox( $key ) {
        return isset( $_POST[ $key ] ) && $_POST[ $key ] !== '' ? 1 : 0;
    }

    /**
     * Échappe pour un attribut value="..."
     */
    public static function val( $value ) {
        if ( $value === null ) return '';
        return esc_attr( (string) $value );
    }

    /**
     * Échappe pour un textarea.
     */
    public static function ta( $value ) {
        if ( $value === null ) return '';
        return esc_textarea( (string) $value );
    }

    /**
     * Marqueur 'selected' si $value === $current (pour <option>).
     */
    public static function selected( $value, $current ) {
        return (string) $value === (string) $current ? ' selected' : '';
    }

    /**
     * Marqueur 'checked' si $value équivaut à $current.
     */
    public static function checked( $value, $current ) {
        return (int) $value === (int) $current ? ' checked' : '';
    }

    /**
     * Affiche un message d'erreur dans un formulaire si un champ donné a
     * échoué.
     *
     * @param array  $errors    Tableau ['champ' => 'message']
     * @param string $field_key Nom du champ
     */
    public static function field_error( $errors, $field_key ) {
        if ( ! empty( $errors[ $field_key ] ) ) {
            echo '<div class="invalid-feedback d-block">' . esc_html( $errors[ $field_key ] ) . '</div>';
        }
    }

    /**
     * Classe CSS d'un champ : ajoute 'is-invalid' si erreur sur ce champ.
     */
    public static function field_class( $errors, $field_key, $base = 'form-control' ) {
        $class = $base;
        if ( ! empty( $errors[ $field_key ] ) ) {
            $class .= ' is-invalid';
        }
        return $class;
    }
}
