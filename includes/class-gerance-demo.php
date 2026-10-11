<?php
/**
 * Mode démonstration (v1.2.0)
 *
 * Transforme une installation autonome de 100gérance en site de
 * démonstration public : tout visiteur qui arrive sur /gerance/ (ou sur
 * n'importe quelle URL avec ?demo=auto) est connecté automatiquement sous
 * un utilisateur WordPress dédié « demo », membre du compte 1, et peut
 * tout essayer. Un bandeau signale le mode ; les données sont fictives et
 * remises à zéro chaque nuit à 04 h 00 (fuseau du site) par un cron WP.
 *
 * Le jeu de données de base (immeuble, lots, locataires, baux, factures,
 * encaissements, clés, postes, exercices) vit dans includes/demo/. Le
 * plugin compagnon « centgerance-demo-parcours » enrichit ensuite le jeu
 * (décompte établi, lettres, sinistre…) via l'action
 * gerance_demo_after_reset.
 *
 * Le mode démo est incompatible avec le mode portail (compagnon SaaS) :
 * il est ignoré si Gerance_Tenant::saas_mode() est vrai.
 *
 * Réglages (options WP) :
 *   gerance_demo_mode        1/0 — actif
 *   gerance_demo_code        code d'accès facultatif (vide = accès libre)
 *   gerance_demo_last_reset  horodatage de la dernière réinitialisation
 * Constante wp-config facultative : GERANCE_DEMO_MODE (true force le mode).
 *
 * @package Gerance
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Gerance_Demo {

    const USER_LOGIN   = 'demo';
    const ROLE         = 'gerance_demo';
    const CRON_HOOK    = 'gerance_demo_daily_reset';
    const COOKIE       = 'gerance_demo_acces';
    const OPT_MODE     = 'gerance_demo_mode';
    const OPT_CODE     = 'gerance_demo_code';
    const OPT_LAST     = 'gerance_demo_last_reset';
    const RESET_HOUR   = 4;

    public static function boot() {
        add_action( 'init', array( __CLASS__, 'register_role' ), 5 );
        add_action( 'init', array( __CLASS__, 'ensure_cron' ), 20 );
        add_action( self::CRON_HOOK, array( __CLASS__, 'cron_reset' ) );
        add_action( 'template_redirect', array( __CLASS__, 'auto_login' ), 0 );
        add_action( 'admin_init', array( __CLASS__, 'block_admin' ), 1 );
        add_filter( 'show_admin_bar', array( __CLASS__, 'hide_admin_bar' ), 99 );
        add_filter( 'gerance_body_class', array( __CLASS__, 'body_class' ) );
        add_action( 'gerance_body_top', array( __CLASS__, 'banner' ) );
        add_action( 'wp_head', array( __CLASS__, 'noindex' ), 1 );
        add_filter( 'gerance_nav_sections', array( __CLASS__, 'nav' ), 20 );
        add_filter( 'gerance_show_dons', function ( $show ) { return self::active() ? false : $show; } );
        add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ) );
        add_action( 'admin_notices', array( __CLASS__, 'admin_notice' ) );
        add_filter( 'wp_mail', array( __CLASS__, 'block_mail' ), 99 );
        add_filter( 'lostpassword_user_data', array( __CLASS__, 'block_lostpassword' ), 10, 2 );
        add_filter( 'allowed_redirect_hosts', array( __CLASS__, 'allowed_hosts' ) );
    }

    // ------------------------------------------------------------
    // État
    // ------------------------------------------------------------

    /** Le mode démo est-il actif (et applicable) ? */
    public static function active() {
        if ( class_exists( 'Gerance_Tenant' ) && Gerance_Tenant::saas_mode() ) {
            return false;
        }
        if ( defined( 'GERANCE_DEMO_MODE' ) && GERANCE_DEMO_MODE ) {
            return true;
        }
        return (bool) get_option( self::OPT_MODE, 0 );
    }

    /** L'utilisateur courant est-il le visiteur démo ? */
    public static function is_demo_user( $user_id = null ) {
        $user_id = $user_id ?: get_current_user_id();
        return $user_id && $user_id === (int) self::user_id();
    }

    /** ID de l'utilisateur WP « demo » (créé au besoin). */
    public static function user_id() {
        static $id = null;
        if ( $id !== null ) return $id;
        $u = get_user_by( 'login', self::USER_LOGIN );
        if ( $u ) {
            $id = (int) $u->ID;
            return $id;
        }
        $id = 0;
        return 0;
    }

    /** Crée ou remet à jour l'utilisateur démo. */
    public static function ensure_user() {
        self::register_role();
        $u = get_user_by( 'login', self::USER_LOGIN );
        if ( ! $u ) {
            $uid = wp_insert_user( array(
                'user_login'   => self::USER_LOGIN,
                'user_pass'    => wp_generate_password( 40, true, true ),
                'user_email'   => 'demo@' . self::host_for_mail(),
                'display_name' => 'Visiteur démo',
                'first_name'   => 'Visiteur',
                'last_name'    => 'Démo',
                'role'         => self::ROLE,
            ) );
            if ( is_wp_error( $uid ) ) {
                return 0;
            }
            $u = get_user_by( 'id', $uid );
        } else {
            $u->set_role( self::ROLE );
        }
        // Membre du compte 1 (écriture) — nécessaire en mode portail-like,
        // sans effet en autonome (le compte 1 est implicite).
        if ( class_exists( 'Gerance_Tenant' ) && Gerance_Tenant::compte( Gerance_Tenant::COMPTE_DEFAUT ) ) {
            Gerance_Tenant::add_member( Gerance_Tenant::COMPTE_DEFAUT, (int) $u->ID, Gerance_Tenant::ROLE_COLLABORATEUR );
        }
        return (int) $u->ID;
    }

    private static function host_for_mail() {
        $h = wp_parse_url( home_url(), PHP_URL_HOST );
        return $h ? $h : 'example.invalid';
    }

    public static function register_role() {
        if ( ! get_role( self::ROLE ) ) {
            add_role( self::ROLE, 'Visiteur démo 100gérance', array( 'read' => true, 'gerance_access' => true ) );
        }
    }

    /** Active / désactive le mode. */
    public static function set_active( $on ) {
        update_option( self::OPT_MODE, $on ? 1 : 0 );
        if ( $on ) {
            self::ensure_user();
            self::ensure_cron();
            if ( ! get_option( self::OPT_LAST ) ) {
                self::reset();
            }
        } else {
            wp_clear_scheduled_hook( self::CRON_HOOK );
        }
    }

    // ------------------------------------------------------------
    // Connexion automatique du visiteur
    // ------------------------------------------------------------

    public static function auto_login() {
        if ( ! self::active() ) {
            return;
        }
        $is_app  = (bool) get_query_var( 'gerance_page' );
        $wants   = isset( $_GET['demo'] );
        if ( ! $is_app && ! $wants ) {
            return;
        }
        if ( is_user_logged_in() ) {
            // Nettoyage de ?demo=… dans l'URL une fois connecté.
            if ( $wants ) {
                self::redirect_clean();
            }
            return;
        }
        // Code d'accès facultatif
        $code = trim( (string) get_option( self::OPT_CODE, '' ) );
        if ( $code !== '' ) {
            $given = isset( $_GET['demo'] ) ? trim( (string) wp_unslash( $_GET['demo'] ) ) : '';
            $ok    = ( $given !== '' && $given !== 'auto' && hash_equals( $code, $given ) )
                  || ( isset( $_COOKIE[ self::COOKIE ] ) && hash_equals( self::cookie_value( $code ), (string) $_COOKIE[ self::COOKIE ] ) );
            if ( ! $ok ) {
                self::render_code_page();
                exit;
            }
            setcookie( self::COOKIE, self::cookie_value( $code ), time() + DAY_IN_SECONDS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), true );
        }
        $uid = self::user_id() ?: self::ensure_user();
        if ( ! $uid ) {
            return;
        }
        wp_set_current_user( $uid );
        wp_set_auth_cookie( $uid, false, is_ssl() );
        self::redirect_clean();
    }

    private static function cookie_value( $code ) {
        return hash_hmac( 'sha256', $code, wp_salt( 'auth' ) );
    }

    private static function redirect_clean() {
        $target = get_query_var( 'gerance_page' )
            ? remove_query_arg( 'demo' )
            : home_url( '/' . GERANCE_FRONTEND_SLUG . '/' );
        wp_safe_redirect( $target );
        exit;
    }

    private static function render_code_page() {
        status_header( 200 );
        nocache_headers();
        $err = isset( $_GET['demo'] ) && $_GET['demo'] !== 'auto';
        echo '<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>Démonstration — ' . esc_html( GERANCE_BRAND_NAME ) . '</title>'
           . '<style>body{font-family:system-ui,sans-serif;background:#f1f5f9;margin:0;display:flex;min-height:100vh;align-items:center;justify-content:center}form{background:#fff;padding:32px;border-radius:12px;box-shadow:0 4px 24px rgba(0,0,0,.08);width:min(92vw,380px)}h1{font-size:20px;margin:0 0 8px}p{color:#475569;margin:0 0 16px;font-size:14px}input{width:100%;box-sizing:border-box;padding:10px;border:1px solid #cbd5e1;border-radius:8px;font-size:16px}button{margin-top:12px;width:100%;padding:10px;border:0;border-radius:8px;background:#FF6B1A;color:#fff;font-size:16px;font-weight:600}.err{color:#b91c1c}</style></head><body>'
           . '<form method="get" action="' . esc_url( home_url( '/' . GERANCE_FRONTEND_SLUG . '/' ) ) . '"><h1>Démonstration ' . esc_html( GERANCE_BRAND_NAME ) . '</h1>'
           . '<p>Cette démonstration est protégée par un code d\'accès.</p>'
           . ( $err ? '<p class="err">Code incorrect.</p>' : '' )
           . '<input type="text" name="demo" placeholder="Code d\'accès" autofocus autocomplete="off"><button type="submit">Entrer</button></form></body></html>';
    }

    // ------------------------------------------------------------
    // Garde-fous pour l'utilisateur démo
    // ------------------------------------------------------------

    public static function block_admin() {
        if ( self::is_demo_user() && ! wp_doing_ajax() ) {
            wp_safe_redirect( home_url( '/' . GERANCE_FRONTEND_SLUG . '/' ) );
            exit;
        }
    }

    public static function hide_admin_bar( $show ) {
        return self::is_demo_user() ? false : $show;
    }

    /** Aucun e-mail réel ne part de la session démo. */
    public static function block_mail( $args ) {
        if ( self::active() && self::is_demo_user() ) {
            $args['to'] = array();
        }
        return $args;
    }

    public static function block_lostpassword( $user_data, $errors ) {
        if ( $user_data && isset( $user_data->user_login ) && $user_data->user_login === self::USER_LOGIN ) {
            $errors->add( 'demo', 'Ce compte est un compte de démonstration.' );
            return false;
        }
        return $user_data;
    }

    /** Autorise la redirection vers le site commercial / le portail à la sortie. */
    public static function allowed_hosts( $hosts ) {
        if ( ! self::active() ) return $hosts;
        foreach ( array( self::exit_url(), self::signup_url() ) as $u ) {
            $h = wp_parse_url( $u, PHP_URL_HOST );
            if ( $h && ! in_array( $h, $hosts, true ) ) $hosts[] = $h;
        }
        return $hosts;
    }

    public static function noindex() {
        if ( self::active() ) {
            echo '<meta name="robots" content="noindex, nofollow">' . "\n";
        }
    }

    // ------------------------------------------------------------
    // Bandeau + navigation
    // ------------------------------------------------------------

    public static function body_class( $classes ) {
        if ( self::active() ) {
            $classes[] = 'gerance-demo';
        }
        return $classes;
    }

    public static function banner( $page ) {
        if ( ! self::active() ) {
            return;
        }
        $quit = wp_logout_url( self::exit_url() );
        echo '<div class="gerance-demo-banner" role="status"><span class="gerance-demo-banner-txt"><i class="bi bi-flask"></i> <strong>Mode démonstration</strong> · données fictives · tout est modifiable · réinitialisation chaque nuit à ' . self::RESET_HOUR . ' h</span>'
           . '<span class="gerance-demo-banner-links"><a href="' . esc_url( self::signup_url() ) . '">Créer mon compte</a><a href="' . esc_url( $quit ) . '">Quitter la démo</a></span></div>';
    }

    public static function nav( $sections ) {
        if ( ! self::active() ) return $sections;
        foreach ( $sections as $k => $s ) {
            if ( empty( $s['items'] ) ) continue;
            $sections[ $k ]['items'] = array_values( array_filter( $s['items'], function ( $it ) {
                return empty( $it['highlight'] ) && ( $it['label'] ?? '' ) !== 'Soutenir';
            } ) );
        }
        return $sections;
    }

    /** URL d'inscription au portail (surchargeable). */
    public static function signup_url() {
        return apply_filters( 'gerance_demo_signup_url', 'https://portail.100gerance.com/gerance/inscription/' );
    }

    /** Où va le visiteur qui quitte la démo. */
    public static function exit_url() {
        return apply_filters( 'gerance_demo_exit_url', 'https://www.100gerance.com/' );
    }

    // ------------------------------------------------------------
    // Cron 04 h 00
    // ------------------------------------------------------------

    public static function ensure_cron() {
        if ( ! self::active() ) {
            return;
        }
        if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
            wp_schedule_event( self::next_run_ts(), 'daily', self::CRON_HOOK );
        }
    }

    /** Prochain 04 h 00 dans le fuseau du site, en timestamp UTC. */
    public static function next_run_ts() {
        $tz  = wp_timezone();
        $now = new DateTime( 'now', $tz );
        $run = new DateTime( 'today', $tz );
        $run->setTime( self::RESET_HOUR, 0, 0 );
        if ( $run <= $now ) {
            $run->modify( '+1 day' );
        }
        return $run->getTimestamp();
    }

    public static function cron_reset() {
        if ( self::active() ) {
            self::reset();
        }
    }

    // ------------------------------------------------------------
    // Réinitialisation : purge du compte 1 + jeu de données
    // ------------------------------------------------------------

    /**
     * Remet le compte de démonstration (compte 1) à l'état initial.
     * Retourne un résumé (compteurs) pour l'écran d'administration.
     */
    public static function reset() {
        global $wpdb;
        @set_time_limit( 300 );
        $compte_id = Gerance_Tenant::COMPTE_DEFAUT;

        $prev = Gerance_Tenant::enter( $compte_id );

        // 1. Purge des tables métier du compte 1
        foreach ( Gerance_Installer::tenant_tables() as $t ) {
            $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . Gerance_DB::table( $t ) . ' WHERE compte_id = %d', $compte_id ) ); // gerance-scan: ok
        }
        $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . Gerance_DB::table( 'comptes_reglages' ) . ' WHERE compte_id = %d', $compte_id ) ); // gerance-scan: ok
        Gerance_Settings::flush_cache();

        // 2. Fichiers du compte 1
        $dir = gerance_uploads_dir( $compte_id );
        self::rrmdir_contents( $dir );

        // 3. Compte 1 : nom + statut
        $wpdb->update( Gerance_DB::table( 'comptes' ), array( 'nom' => 'Démonstration — Famille Exemple', 'statut' => 'actif', 'plan' => 'autonome' ), array( 'id' => $compte_id ) ); // gerance-scan: ok

        // 4. Utilisateur démo (mot de passe régénéré à chaque reset)
        $uid = self::ensure_user();
        if ( $uid ) {
            wp_set_password( wp_generate_password( 40, true, true ), $uid );
        }

        // 5. Modèles de lettres + jeu de données de base
        Gerance_Installer::seed_lettres_modeles( $compte_id );
        require_once GERANCE_PLUGIN_DIR . 'includes/demo/fixtures-base.php';
        $ids = gerance_demo_fixtures_base( $compte_id );

        // 6. Enrichissements (plugin demo-parcours…)
        do_action( 'gerance_demo_after_reset', $compte_id, $ids );

        Gerance_Tenant::leave( $prev );
        update_option( self::OPT_LAST, current_time( 'mysql' ) );
        if ( class_exists( 'Gerance_Tenant' ) ) {
            Gerance_Tenant::log( 'demo_reset', '', 0, 'Réinitialisation du jeu de démonstration' );
        }
        return $ids;
    }

    private static function rrmdir_contents( $dir ) {
        if ( ! is_dir( $dir ) ) return;
        foreach ( scandir( $dir ) as $f ) {
            if ( $f === '.' || $f === '..' ) continue;
            $p = $dir . $f;
            if ( is_dir( $p ) ) {
                self::rrmdir_contents( $p . '/' );
                @rmdir( $p );
            } else {
                @unlink( $p );
            }
        }
    }

    // ------------------------------------------------------------
    // Écran d'administration (Réglages → Démonstration 100gérance)
    // ------------------------------------------------------------

    public static function admin_menu() {
        add_options_page( 'Démonstration 100gérance', 'Démo 100gérance', 'manage_options', 'gerance-demo', array( __CLASS__, 'admin_page' ) );
    }

    public static function admin_notice() {
        if ( ! self::active() || ! current_user_can( 'manage_options' ) ) return;
        $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
        if ( $screen && $screen->id === 'settings_page_gerance-demo' ) return;
        echo '<div class="notice notice-warning"><p><strong>100gérance — mode démonstration actif.</strong> Les données du compte 1 sont fictives et effacées chaque nuit à ' . self::RESET_HOUR . ' h. <a href="' . esc_url( admin_url( 'options-general.php?page=gerance-demo' ) ) . '">Réglages</a></p></div>';
    }

    public static function admin_page() {
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Accès refusé.' );
        $msg = '';
        if ( isset( $_POST['gerance_demo_action'] ) && check_admin_referer( 'gerance_demo_admin' ) ) {
            $a = sanitize_key( $_POST['gerance_demo_action'] );
            if ( $a === 'save' ) {
                update_option( self::OPT_CODE, sanitize_text_field( wp_unslash( $_POST['gerance_demo_code'] ?? '' ) ) );
                self::set_active( ! empty( $_POST['gerance_demo_mode'] ) );
                $msg = 'Réglages enregistrés.';
            } elseif ( $a === 'reset' ) {
                $ids = self::reset();
                $msg = 'Jeu de démonstration réinitialisé (' . count( $ids['biens'] ?? array() ) . ' lots, ' . count( $ids['baux'] ?? array() ) . ' baux, ' . (int) ( $ids['n_encaissements'] ?? 0 ) . ' encaissements, ' . (int) ( $ids['n_factures'] ?? 0 ) . ' factures).';
            }
        }
        $saas   = class_exists( 'Gerance_Tenant' ) && Gerance_Tenant::saas_mode();
        $forced = defined( 'GERANCE_DEMO_MODE' ) && GERANCE_DEMO_MODE;
        $on     = self::active();
        $next   = wp_next_scheduled( self::CRON_HOOK );
        $last   = get_option( self::OPT_LAST );
        $tz     = wp_timezone();
        $fmt    = function ( $ts ) use ( $tz ) { $d = new DateTime( '@' . $ts ); $d->setTimezone( $tz ); return $d->format( 'd.m.Y H:i' ); };
        echo '<div class="wrap"><h1>Démonstration 100gérance</h1>';
        if ( $msg ) echo '<div class="notice notice-success"><p>' . esc_html( $msg ) . '</p></div>';
        if ( $saas ) echo '<div class="notice notice-error"><p>Le compagnon SaaS (mode portail) est actif : le mode démonstration est désactivé sur cette installation.</p></div>';
        echo '<p>Le mode démonstration connecte automatiquement tout visiteur de <code>' . esc_html( home_url( '/' . GERANCE_FRONTEND_SLUG . '/' ) ) . '</code> (ou de toute URL avec <code>?demo=auto</code>) sous l\'utilisateur <code>demo</code>, avec un jeu de données fictif sur le compte 1, remis à zéro chaque nuit à ' . self::RESET_HOUR . ' h (fuseau du site : ' . esc_html( $tz->getName() ) . ').</p>';
        echo '<form method="post"><input type="hidden" name="gerance_demo_action" value="save">';
        wp_nonce_field( 'gerance_demo_admin' );
        echo '<table class="form-table"><tr><th>Mode démonstration</th><td><label><input type="checkbox" name="gerance_demo_mode" value="1" ' . checked( $on, true, false ) . ( $forced || $saas ? ' disabled' : '' ) . '> Actif</label>'
           . ( $forced ? ' <em>(forcé par la constante GERANCE_DEMO_MODE)</em>' : '' ) . '</td></tr>'
           . '<tr><th>Code d\'accès</th><td><input type="text" name="gerance_demo_code" value="' . esc_attr( get_option( self::OPT_CODE, '' ) ) . '" class="regular-text"><p class="description">Facultatif. Vide = accès libre. Sinon le visiteur doit arriver avec <code>?demo=&lt;code&gt;</code> ou le saisir (cookie 24 h).</p></td></tr>'
           . '<tr><th>Dernière réinitialisation</th><td>' . ( $last ? esc_html( $last ) : '—' ) . '</td></tr>'
           . '<tr><th>Prochaine réinitialisation</th><td>' . ( $next ? esc_html( $fmt( $next ) ) : '— (mode inactif)' ) . '</td></tr>'
           . '<tr><th>Utilisateur démo</th><td>' . ( self::user_id() ? '<code>demo</code> (ID ' . self::user_id() . ')' : '— (créé à l\'activation)' ) . '</td></tr>'
           . '<tr><th>Lien de démonstration</th><td><code>' . esc_html( home_url( '/' . GERANCE_FRONTEND_SLUG . '/?demo=auto' ) ) . '</code></td></tr></table>';
        submit_button( 'Enregistrer' );
        echo '</form>';
        echo '<hr><form method="post" onsubmit="return confirm(\'Effacer toutes les données du compte 1 et recharger le jeu de démonstration ?\');"><input type="hidden" name="gerance_demo_action" value="reset">';
        wp_nonce_field( 'gerance_demo_admin' );
        echo '<p><strong>Attention :</strong> la réinitialisation efface <em>toutes</em> les données du compte 1 (immeubles, baux, factures, fichiers…).</p>';
        submit_button( 'Réinitialiser maintenant', 'delete', 'submit', false );
        echo '</form></div>';
    }
}
