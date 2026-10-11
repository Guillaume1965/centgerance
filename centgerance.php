<?php
/**
 * Plugin Name: 100gérance
 * Plugin URI: https://100gerance.com/
 * Description: Gestion immobilière pour les propriétaires suisses qui se passent de régie : immeubles, biens, baux, encaissements, QR-factures, décomptes annuels, lettres-types conformes au droit suisse, sinistres, génération de baux libres. 100gérance = sans gérance.
 * Version:     1.2.0
 * Author: Guillaume Leroyer
 * Author URI: https://leroyer.net/
 * Text Domain: centgerance
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 8.0
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * 100gérance est un logiciel libre — vous pouvez le redistribuer et/ou le
 * modifier selon les termes de la GNU General Public License telle que publiée
 * par la Free Software Foundation, soit la version 2 de la Licence, soit (à
 * votre choix) toute version ultérieure.
 *
 * Ce logiciel est distribué dans l'espoir qu'il sera utile, mais SANS AUCUNE
 * GARANTIE ; sans même la garantie tacite de QUALITÉ MARCHANDE ou de CONFORMITÉ
 * À UNE UTILISATION PARTICULIÈRE. Voir la GNU General Public License pour plus
 * de détails.
 *
 * Si ce plugin vous est utile, vous pouvez soutenir son auteur par un don
 * sur https://100gerance.com/soutenir
 *
 * @package CentGerance
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// ============================================================
// Constantes du plugin
// ============================================================

define( 'GERANCE_VERSION', '1.2.0' );
define( 'GERANCE_PLUGIN_FILE', __FILE__ );
define( 'GERANCE_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'GERANCE_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'GERANCE_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
define( 'GERANCE_DB_VERSION', '1.1.0' );

// Préfixe des tables MySQL : {wp_prefix}gerance_
// Modifiable via la constante GERANCE_TABLE_NAMESPACE dans wp-config.php
// (utile pour installer plusieurs instances sur le même WordPress)
global $wpdb;
$gerance_ns = defined( 'GERANCE_TABLE_NAMESPACE' ) ? GERANCE_TABLE_NAMESPACE : 'gerance_';
define( 'GERANCE_TABLE_PREFIX', $wpdb->prefix . $gerance_ns );

// Slug du frontend (URL : monsite.ch/gerance/...)
// Modifiable via la constante GERANCE_FRONTEND_SLUG_OVERRIDE dans wp-config.php
define( 'GERANCE_FRONTEND_SLUG', defined( 'GERANCE_FRONTEND_SLUG_OVERRIDE' ) ? GERANCE_FRONTEND_SLUG_OVERRIDE : 'gerance' );

// ============================================================
// Identité & dons (à personnaliser par l'auteur du plugin)
// ============================================================

// Identité affichée à l'utilisateur final
define( 'GERANCE_BRAND_NAME', '100gérance' );
define( 'GERANCE_BRAND_TAGLINE', 'La gestion immobilière sans gérance' );
define( 'GERANCE_BRAND_URL', 'https://100gerance.com/' );

// Liens de don (configurer ces constantes pour activer les dons).
// Mettre à '' pour désactiver le canal correspondant.
// L'utilisateur peut éventuellement surcharger dans wp-config.php.
if ( ! defined( 'GERANCE_DONATE_PAYPAL_URL' ) ) {
    // Ex: https://www.paypal.com/paypalme/guillaume — vide pour l'instant
    define( 'GERANCE_DONATE_PAYPAL_URL', 'https://www.paypal.com/paypalme/gleroyer' );
}
if ( ! defined( 'GERANCE_DONATE_TWINT_QR_URL' ) ) {
    // TWINT n'est pas utilisé pour les dons de 100gérance (les CGU TWINT
    // restreignent l'usage pour les particuliers à grande échelle). PayPal
    // est privilégié. Laisser cette constante vide pour ne pas afficher TWINT.
    define( 'GERANCE_DONATE_TWINT_QR_URL', '' );
}
if ( ! defined( 'GERANCE_DONATE_PAGE_URL' ) ) {
    // Page web "Soutenir le projet" (centralise les modalités)
    define( 'GERANCE_DONATE_PAGE_URL', 'https://100gerance.com/soutenir' );
}

// ============================================================
// Chargement des classes
// ============================================================

require_once GERANCE_PLUGIN_DIR . 'includes/class-gerance-tenant.php';
require_once GERANCE_PLUGIN_DIR . 'includes/class-gerance-installer.php';
require_once GERANCE_PLUGIN_DIR . 'includes/class-gerance-auth.php';
require_once GERANCE_PLUGIN_DIR . 'includes/class-gerance-db.php';
require_once GERANCE_PLUGIN_DIR . 'includes/class-gerance-flash.php';
require_once GERANCE_PLUGIN_DIR . 'includes/class-gerance-form.php';
require_once GERANCE_PLUGIN_DIR . 'includes/class-gerance-validator.php';
require_once GERANCE_PLUGIN_DIR . 'includes/class-gerance-settings.php';
require_once GERANCE_PLUGIN_DIR . 'includes/class-gerance-qr-encoder.php';
require_once GERANCE_PLUGIN_DIR . 'includes/class-gerance-qrbill.php';
require_once GERANCE_PLUGIN_DIR . 'includes/class-gerance-decompte-engine.php';
require_once GERANCE_PLUGIN_DIR . 'includes/class-gerance-camt053-parser.php';
require_once GERANCE_PLUGIN_DIR . 'includes/class-gerance-xlsx-writer.php';
require_once GERANCE_PLUGIN_DIR . 'includes/class-gerance-lettre-engine.php';
require_once GERANCE_PLUGIN_DIR . 'includes/class-gerance-bail-generator.php';
require_once GERANCE_PLUGIN_DIR . 'includes/class-gerance-ordre-permanent.php';
require_once GERANCE_PLUGIN_DIR . 'includes/class-gerance-frontend.php';
require_once GERANCE_PLUGIN_DIR . 'includes/class-gerance-demo.php';

// ============================================================
// Hooks d'activation / désactivation
// ============================================================

register_activation_hook( __FILE__, array( 'Gerance_Installer', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Gerance_Installer', 'deactivate' ) );

// ============================================================
// Initialisation du plugin
// ============================================================

add_action( 'plugins_loaded', 'gerance_init' );

function gerance_init() {
    // Vérification de la version de la base, mise à jour si nécessaire
    Gerance_Installer::maybe_upgrade();

    // Initialisation du frontend (routage + rendu)
    Gerance_Frontend::get_instance();

    // v1.2.0 — mode démonstration (site de démo public, reset nocturne)
    Gerance_Demo::boot();
}

// ============================================================
// Fonctions utilitaires globales
// ============================================================

/**
 * Racine des uploads du plugin (tous comptes) : uploads/gerance/.
 * Réservée à l'installeur et aux migrations.
 */
function gerance_uploads_base_dir() {
    $upload = wp_upload_dir();
    $dir = trailingslashit( $upload['basedir'] ) . 'gerance/';
    if ( ! file_exists( $dir ) ) {
        wp_mkdir_p( $dir );
    }
    return $dir;
}

/**
 * Dossier d'uploads DU COMPTE COURANT : uploads/gerance/c{compte_id}/.
 * v1.1.0 — chaque compte a son arborescence ; aucun fichier n'est servi
 * directement par le serveur web (.htaccess), seulement via les pages du
 * plugin après contrôle d'appartenance.
 */
function gerance_uploads_dir( $compte_id = null ) {
    $compte_id = $compte_id === null ? Gerance_Tenant::id() : (int) $compte_id;
    $dir = gerance_uploads_base_dir() . 'c' . (int) $compte_id . '/';
    if ( ! file_exists( $dir ) ) {
        wp_mkdir_p( $dir );
    }
    return $dir;
}

/**
 * URL du dossier d'uploads du compte courant. Conservée pour compatibilité :
 * l'accès direct est refusé par .htaccess depuis 1.1.0.
 */
function gerance_uploads_url( $compte_id = null ) {
    $compte_id = $compte_id === null ? Gerance_Tenant::id() : (int) $compte_id;
    $upload = wp_upload_dir();
    return trailingslashit( $upload['baseurl'] ) . 'gerance/c' . (int) $compte_id . '/';
}

/**
 * Log technique dans error_log si WP_DEBUG est actif.
 */
function gerance_log( $message ) {
    if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
        if ( is_array( $message ) || is_object( $message ) ) {
            error_log( '[gerance] ' . print_r( $message, true ) );
        } else {
            error_log( '[gerance] ' . $message );
        }
    }
}
