<?php
/**
 * Gestion authentification du plugin 100gérance.
 *
 * Utilise l'authentification WordPress standard (wp-login.php).
 *
 * Restriction : seuls les utilisateurs WP autorisés (rôle administrator
 * ou capability spécifique gerance_access) peuvent accéder au plugin.
 *
 * @package CentGerance
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Gerance_Auth {

    /**
     * Vérifie si l'utilisateur courant est connecté et autorisé.
     *
     * @return bool
     */
    public static function is_authorized() {
        if ( ! is_user_logged_in() ) {
            return false;
        }

        $user = wp_get_current_user();
        if ( ! $user || $user->ID === 0 ) {
            return false;
        }

        // Critère d'autorisation : admin OU capability spécifique
        if ( user_can( $user, 'administrator' ) ) {
            return true;
        }
        if ( user_can( $user, 'gerance_access' ) ) {
            return true;
        }

        return false;
    }

    /**
     * URL de connexion (wp-login standard).
     *
     * @param string $redirect_to URL de redirection après login
     * @return string
     */
    public static function login_url( $redirect_to = '' ) {
        if ( empty( $redirect_to ) ) {
            $redirect_to = home_url( '/' . GERANCE_FRONTEND_SLUG . '/' );
        }
        return wp_login_url( $redirect_to );
    }

    /**
     * URL de déconnexion.
     */
    public static function logout_url( $redirect_to = '' ) {
        if ( empty( $redirect_to ) ) {
            $redirect_to = home_url( '/' );
        }
        return wp_logout_url( $redirect_to );
    }

    /**
     * Redirige vers la page de login si non autorisé.
     */
    public static function require_auth() {
        if ( ! self::is_authorized() ) {
            $current_url = ( is_ssl() ? 'https://' : 'http://' ) . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
            wp_safe_redirect( self::login_url( $current_url ) );
            exit;
        }
    }
}
