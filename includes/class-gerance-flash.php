<?php
/**
 * Messages flash du plugin gerance.
 *
 * Stocke des messages temporaires (succès, erreur, info, warning) entre
 * deux requêtes via un transient WordPress lié à l'utilisateur courant.
 *
 * Usage typique : après un POST de formulaire, on enregistre le résultat
 * (success ou error), on redirige, et la page suivante affiche le flash.
 *
 * @package Gerance
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Gerance_Flash {

    /**
     * Durée de vie d'un message flash (secondes).
     */
    const TTL = 60;

    /**
     * Niveaux supportés (correspondent aux classes Bootstrap).
     */
    const SUCCESS = 'success';
    const ERROR = 'danger';
    const WARNING = 'warning';
    const INFO = 'info';

    /**
     * Retourne la clé du transient pour l'utilisateur courant.
     */
    private static function key() {
        $uid = get_current_user_id();
        return 'gerance_flash_' . (int) $uid;
    }

    /**
     * Ajoute un message flash.
     *
     * @param string $message Texte du message
     * @param string $level   success | danger | warning | info
     */
    public static function add( $message, $level = self::INFO ) {
        $key = self::key();
        $messages = get_transient( $key );
        if ( ! is_array( $messages ) ) {
            $messages = array();
        }
        $messages[] = array(
            'message' => (string) $message,
            'level'   => (string) $level,
        );
        set_transient( $key, $messages, self::TTL );
    }

    /**
     * Helpers de niveau pour économiser les paramètres.
     */
    public static function success( $message ) {
        self::add( $message, self::SUCCESS );
    }

    public static function error( $message ) {
        self::add( $message, self::ERROR );
    }

    public static function warning( $message ) {
        self::add( $message, self::WARNING );
    }

    public static function info( $message ) {
        self::add( $message, self::INFO );
    }

    /**
     * Récupère et purge les messages en attente.
     *
     * @return array Liste de ['message' => ..., 'level' => ...]
     */
    public static function consume() {
        $key = self::key();
        $messages = get_transient( $key );
        delete_transient( $key );
        return is_array( $messages ) ? $messages : array();
    }
}
