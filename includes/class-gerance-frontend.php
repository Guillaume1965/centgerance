<?php
/**
 * Routeur frontend du plugin gerance.
 *
 * Intercepte les URL /gerance/* et affiche les pages du plugin
 * indépendamment du thème WordPress et de wp-admin.
 *
 * @package Gerance
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Gerance_Frontend {

    private static $instance = null;
    private $current_page = 'dashboard';
    private $current_action = '';
    private $current_id = null;

    /**
     * Singleton.
     */
    public static function get_instance() {
        if ( self::$instance === null ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        // Ajout de la rewrite rule
        add_action( 'init', array( $this, 'add_rewrite_rules' ) );

        // Ajout du query var
        add_filter( 'query_vars', array( $this, 'add_query_vars' ) );

        // Interception de la requête
        add_action( 'template_redirect', array( $this, 'handle_request' ), 1 );

        // Flush rewrite à l'activation
        register_activation_hook( GERANCE_PLUGIN_FILE, array( $this, 'flush_rewrite' ) );
    }

    /**
     * Ajoute les rewrite rules pour capter /gerance/ et ses sous-pages.
     */
    public function add_rewrite_rules() {
        $slug = GERANCE_FRONTEND_SLUG;
        add_rewrite_rule(
            '^' . $slug . '/?$',
            'index.php?gerance_page=dashboard',
            'top'
        );
        add_rewrite_rule(
            '^' . $slug . '/([^/]+)/?$',
            'index.php?gerance_page=$matches[1]',
            'top'
        );
        add_rewrite_rule(
            '^' . $slug . '/([^/]+)/([^/]+)/?$',
            'index.php?gerance_page=$matches[1]&gerance_action=$matches[2]',
            'top'
        );
        add_rewrite_rule(
            '^' . $slug . '/([^/]+)/([^/]+)/([^/]+)/?$',
            'index.php?gerance_page=$matches[1]&gerance_action=$matches[2]&gerance_id=$matches[3]',
            'top'
        );
    }

    /**
     * Déclare les query vars.
     */
    public function add_query_vars( $vars ) {
        $vars[] = 'gerance_page';
        $vars[] = 'gerance_action';
        $vars[] = 'gerance_id';
        return $vars;
    }

    /**
     * Flush rewrite rules à l'activation.
     */
    public function flush_rewrite() {
        $this->add_rewrite_rules();
        flush_rewrite_rules();
    }

    /**
     * Intercepte la requête et affiche la page du plugin si pertinent.
     */
    public function handle_request() {
        $page = get_query_var( 'gerance_page' );
        if ( empty( $page ) ) {
            return; // Pas une URL du plugin, on laisse WordPress faire son travail
        }

        // Validation : nom de page doit être alphanumérique avec tirets
        if ( ! preg_match( '/^[a-z0-9-]+$/', $page ) ) {
            wp_die( 'Page invalide.', 'gerance', array( 'response' => 404 ) );
        }

        $this->current_page = $page;
        $this->current_action = sanitize_key( get_query_var( 'gerance_action' ) );
        $id_raw = get_query_var( 'gerance_id' );
        $this->current_id = $id_raw !== '' && $id_raw !== null ? (int) $id_raw : null;

        // Auth obligatoire sauf pour les pages publiques (login ; le
        // compagnon SaaS en ajoute : inscription, confirmation, mot de passe)
        $public_pages = apply_filters( 'gerance_public_pages', array( 'login' ) );
        if ( ! in_array( $page, $public_pages, true ) ) {
            Gerance_Auth::require_auth();

            // v1.1.0 — Changement de compte courant (sélecteur de la barre latérale)
            if ( isset( $_POST['gerance_switch_compte'] ) && wp_verify_nonce( $_POST['_wpnonce'] ?? '', 'gerance_switch_compte' ) ) {
                Gerance_Tenant::switch_to( (int) $_POST['gerance_switch_compte'] );
                self::redirect( self::url( 'dashboard' ) );
            }

            // v1.1.0 — Rôle « lecture » : aucune écriture. Gate central sur
            // toute soumission de formulaire (les pages traitent $_POST).
            if ( ! empty( $_POST ) && ! Gerance_Auth::can_write() ) {
                Gerance_Flash::error( 'Votre accès à ce compte est en lecture seule.' );
                self::redirect( self::url( $page ) );
            }

            // Point d'extension du compagnon (onboarding, compte suspendu…)
            do_action( 'gerance_before_render', $page, $this->current_action, $this->current_id );
        }

        // Désactiver le cache éventuel
        nocache_headers();

        // Charger la page
        $this->render_page( $page );
        exit;
    }

    /**
     * Affiche une page du plugin via le template layout.
     *
     * On démarre un output buffer AVANT le rendu HTML pour permettre aux pages
     * d'appeler wp_safe_redirect() après traitement POST sans déclencher
     * l'erreur "Cannot modify header information - headers already sent".
     * Si une page fait wp_safe_redirect()+exit, PHP enverra les headers
     * (dont Location:) avant de flusher le buffer ; le navigateur suivra le
     * redirect et le HTML bufferisé sera ignoré.
     */
    /**
     * Résout le fichier d'une page : le compagnon peut fournir ou remplacer
     * une page via le filtre gerance_page_file (chemin absolu ou '').
     */
    public static function page_file( $page ) {
        $file = GERANCE_PLUGIN_DIR . 'frontend/pages/' . $page . '.php';
        $override = apply_filters( 'gerance_page_file', '', $page );
        if ( $override && file_exists( $override ) ) {
            return $override;
        }
        return $file;
    }

    private function render_page( $page ) {
        $page_file = self::page_file( $page );

        if ( ! file_exists( $page_file ) ) {
            status_header( 404 );
            $page_file = GERANCE_PLUGIN_DIR . 'frontend/pages/dashboard.php';
            $this->current_page = 'dashboard';
        }

        // Variables disponibles dans le template
        $current_page = $this->current_page;
        $current_action = $this->current_action;
        $current_id = $this->current_id;
        $current_user_name = Gerance_Auth::current_user_display_name();

        // Output buffering : indispensable pour que wp_safe_redirect()
        // fonctionne après le début du rendu HTML.
        ob_start();

        // Le layout fait l'inclusion de la page
        include GERANCE_PLUGIN_DIR . 'frontend/templates/layout.php';

        // Flush du buffer si on n'a pas été redirigé entre temps.
        if ( ob_get_level() > 0 ) {
            ob_end_flush();
        }
    }

    /**
     * Helper : redirige proprement en purgeant les output buffers en cours.
     *
     * À utiliser depuis les pages au lieu de wp_safe_redirect() + exit
     * quand on veut garantir que le HTML déjà bufferisé n'est pas envoyé.
     * En pratique, le simple couple wp_safe_redirect() + exit fonctionne
     * aussi grâce au ob_start() de render_page(), mais ce helper supprime
     * proprement le HTML pour éviter tout warning Apache éventuel.
     */
    public static function redirect( $url ) {
        while ( ob_get_level() > 0 ) {
            ob_end_clean();
        }
        wp_safe_redirect( $url );
        exit;
    }

    /**
     * Helper : URL d'une section du plugin.
     */
    public static function url( $page = 'dashboard', $action = '', $id = null ) {
        $url = home_url( '/' . GERANCE_FRONTEND_SLUG . '/' . $page . '/' );
        if ( ! empty( $action ) ) {
            $url .= $action . '/';
        }
        if ( $id !== null ) {
            $url .= $id . '/';
        }
        return $url;
    }

    /**
     * Helper : retourne le nom de la page courante.
     */
    public static function current_page() {
        $instance = self::get_instance();
        return $instance->current_page;
    }

    /**
     * Helper : retourne l'action courante.
     */
    public static function current_action() {
        $instance = self::get_instance();
        return $instance->current_action;
    }

    /**
     * Helper : retourne l'id courant (entier ou null).
     */
    public static function current_id() {
        $instance = self::get_instance();
        return $instance->current_id;
    }
}
