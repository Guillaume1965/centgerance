<?php
/**
 * Page Login du plugin 100gérance.
 *
 * Si l'utilisateur est déjà connecté, le redirige vers le dashboard.
 * Sinon, redirige vers wp-login.
 *
 * @package CentGerance
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Si déjà connecté, retour au dashboard
if ( Gerance_Auth::is_authorized() ) {
    wp_safe_redirect( Gerance_Frontend::url( 'dashboard' ) );
    exit;
}

$redirect_to = Gerance_Frontend::url( 'dashboard' );
$login_url = Gerance_Auth::login_url( $redirect_to );
?>
<div class="gerance-login-card">
    <div class="gerance-brand-large">
        <i class="bi bi-buildings"></i>
        <h1><?php echo esc_html( GERANCE_BRAND_NAME ); ?></h1>
    </div>
    <p class="text-muted">Gestion immobilière &mdash; accès réservé</p>

    <div class="d-grid gap-2 mt-4">
        <a href="<?php echo esc_url( $login_url ); ?>" class="btn btn-primary btn-lg">
            <i class="bi bi-shield-lock"></i> Se connecter
        </a>
    </div>

    <p class="text-muted mt-4 small">
        Cet espace est strictement réservé aux utilisateurs autorisés.
    </p>
</div>
