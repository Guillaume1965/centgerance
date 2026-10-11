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

        // Critère d'autorisation : admin OU capability spécifique OU
        // membre d'au moins un compte (v1.1.0). Le compagnon SaaS peut
        // affiner via le filtre gerance_is_authorized.
        $ok = user_can( $user, 'administrator' ) || user_can( $user, 'gerance_access' );
        if ( ! $ok ) {
            $ok = ! empty( Gerance_Tenant::memberships( $user->ID ) );
        }
        $ok = (bool) apply_filters( 'gerance_is_authorized', $ok, $user );
        if ( ! $ok ) {
            return false;
        }

        // Sans compte courant, rien n'est accessible (portail : utilisateur
        // sans appartenance ; autonome : impossible, repli sur le compte 1).
        return Gerance_Tenant::id() > 0;
    }

    /**
     * L'utilisateur courant peut-il écrire dans le compte courant ?
     * (rôle propriétaire ou collaborateur ; « lecture » = consultation seule)
     */
    public static function can_write() {
        return Gerance_Tenant::can_write();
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

    /**
     * Retourne le nom d'affichage de l'utilisateur connecté.
     * Utilise le display_name WordPress, sinon le nickname, sinon le login.
     *
     * @return string Nom d'affichage, ou chaîne vide si non connecté.
     */
    public static function current_user_display_name() {
        if ( ! is_user_logged_in() ) {
            return '';
        }
        $user = wp_get_current_user();
        if ( ! $user || ! $user->exists() ) {
            return '';
        }
        // Priorité : display_name → nickname → user_login
        if ( ! empty( $user->display_name ) ) {
            return $user->display_name;
        }
        if ( ! empty( $user->nickname ) ) {
            return $user->nickname;
        }
        return $user->user_login;
    }
}
