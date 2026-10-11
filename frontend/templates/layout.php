<?php
/**
 * Layout principal du plugin gerance.
 *
 * Variables disponibles :
 * - $current_page (string) : page courante
 * - $current_action (string) : action courante
 * - $current_id (int|null) : id courant
 * - $current_user_name (string) : nom de l'utilisateur connecté
 *
 * @package Gerance
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$page_file = Gerance_Frontend::page_file( $current_page );
$logout_url = Gerance_Auth::logout_url();

/**
 * Définition des entrées de navigation, regroupées en sections.
 */
$nav_sections = array(
    array(
        'titre' => null,
        'items' => array(
            array( 'slug' => 'dashboard', 'label' => 'Accueil', 'icon' => 'bi-house' ),
        ),
    ),
    array(
        'titre' => 'Référentiel',
        'items' => array(
            array( 'slug' => 'immeubles',    'label' => 'Immeubles',           'icon' => 'bi-buildings' ),
            array( 'slug' => 'biens',        'label' => 'Biens',               'icon' => 'bi-house-door' ),
            array( 'slug' => 'personnes',    'label' => 'Locataires & contacts','icon' => 'bi-people' ),
            array( 'slug' => 'fournisseurs', 'label' => 'Fournisseurs',        'icon' => 'bi-truck' ),
            array( 'slug' => 'cles',         'label' => 'Clés de répartition', 'icon' => 'bi-pie-chart' ),
            array( 'slug' => 'postes',       'label' => 'Postes de charge',    'icon' => 'bi-collection' ),
        ),
    ),
    array(
        'titre' => 'Opérations',
        'items' => array(
            array( 'slug' => 'baux',          'label' => 'Baux',          'icon' => 'bi-file-text' ),
            array( 'slug' => 'loyers',        'label' => 'Facturer loyers', 'icon' => 'bi-cash-coin' ),
            array( 'slug' => 'encaissements', 'label' => 'Encaissements', 'icon' => 'bi-arrow-down-circle' ),
            array( 'slug' => 'mouvements',    'label' => 'Mouvements de gestion', 'icon' => 'bi-cash-stack' ),
            array( 'slug' => 'banque',        'label' => 'Import banque', 'icon' => 'bi-bank' ),
            array( 'slug' => 'factures',      'label' => 'Factures',      'icon' => 'bi-receipt' ),
            array( 'slug' => 'sinistres',     'label' => 'Sinistres',     'icon' => 'bi-shield-exclamation' ),
            array( 'slug' => 'lettres',       'label' => 'Lettres-types', 'icon' => 'bi-envelope-paper' ),
        ),
    ),
    array(
        'titre' => 'Annuel',
        'items' => array(
            array( 'slug' => 'decomptes',    'label' => 'Décomptes',     'icon' => 'bi-calculator' ),
            array( 'slug' => 'comptabilite', 'label' => 'Tableau de bord', 'icon' => 'bi-graph-up' ),
            array( 'slug' => 'export',       'label' => 'Export Excel',  'icon' => 'bi-file-earmark-spreadsheet' ),
        ),
    ),
    array(
        'titre' => 'Système',
        'items' => array(
            array( 'slug' => 'parametres', 'label' => 'Paramètres', 'icon' => 'bi-gear' ),
            array( 'slug' => 'apropos',    'label' => 'À propos',   'icon' => 'bi-info-circle' ),
            array( 'slug' => 'apropos',    'label' => 'Soutenir',   'icon' => 'bi-heart', 'highlight' => true ),
        ),
    ),
);
// v1.1.1 — le compagnon SaaS ajoute/retire des entrées (Mon compte, Soutenir…)
$nav_sections = apply_filters( 'gerance_nav_sections', $nav_sections );
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo esc_html( GERANCE_BRAND_NAME ); ?> &mdash; <?php echo esc_html( ucfirst( $current_page ) ); ?></title>
    <link rel="stylesheet" href="<?php echo esc_url( GERANCE_PLUGIN_URL . 'frontend/assets/css/gerance.css?v=' . GERANCE_VERSION ); ?>">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <script src="https://unpkg.com/htmx.org@1.9.10"></script>
</head>
<body class="<?php echo esc_attr( implode( ' ', array_merge( array( 'gerance-body' ), (array) apply_filters( 'gerance_body_class', array(), $current_page ) ) ) ); ?>">
<?php do_action( 'gerance_body_top', $current_page ); ?>

<?php if ( in_array( $current_page, apply_filters( 'gerance_public_pages', array( 'login' ) ), true ) ) : ?>
    <main class="gerance-login-wrap">
        <?php include $page_file; ?>
    </main>
<?php else : ?>
    <div class="gerance-app">

        <aside class="gerance-sidebar">
            <div class="gerance-brand">
                <i class="bi bi-buildings"></i>
                <span><?php echo esc_html( GERANCE_BRAND_NAME ); ?></span>
            </div>

            <nav class="gerance-nav">
                <?php foreach ( $nav_sections as $section ) : ?>
                    <?php if ( ! empty( $section['titre'] ) ) : ?>
                        <div class="gerance-nav-section"><?php echo esc_html( $section['titre'] ); ?></div>
                    <?php endif; ?>
                    <?php foreach ( $section['items'] as $item ) :
                        $classes = array();
                        if ( $current_page === $item['slug'] ) $classes[] = 'active';
                        if ( ! empty( $item['highlight'] ) ) $classes[] = 'gerance-nav-highlight';
                        $cls_attr = implode( ' ', $classes );
                    ?>
                        <a href="<?php echo esc_url( Gerance_Frontend::url( $item['slug'] ) ); ?>"
                           class="<?php echo esc_attr( $cls_attr ); ?>">
                            <i class="bi <?php echo esc_attr( $item['icon'] ); ?>"></i>
                            <?php echo esc_html( $item['label'] ); ?>
                        </a>
                    <?php endforeach; ?>
                <?php endforeach; ?>
            </nav>

            <?php
            // v1.1.0 — Compte courant (nom) et sélecteur si l'utilisateur
            // appartient à plusieurs comptes. Le compagnon SaaS peut enrichir
            // ce bloc via gerance_sidebar_compte.
            $gerance_compte = Gerance_Tenant::compte();
            $gerance_memberships = Gerance_Tenant::memberships( get_current_user_id() );
            if ( $gerance_compte && ( Gerance_Tenant::saas_mode() || count( $gerance_memberships ) > 1 ) ) : ?>
            <div class="gerance-compte" style="padding:8px 16px;font-size:.85em;opacity:.9">
                <?php if ( count( $gerance_memberships ) > 1 ) : ?>
                    <form method="post" action="<?php echo esc_url( Gerance_Frontend::url( 'dashboard' ) ); ?>">
                        <?php wp_nonce_field( 'gerance_switch_compte' ); ?>
                        <select name="gerance_switch_compte" onchange="this.form.submit()" style="width:100%">
                            <?php foreach ( $gerance_memberships as $cid => $crole ) :
                                $c = Gerance_Tenant::compte( $cid ); if ( ! $c ) continue; ?>
                                <option value="<?php echo (int) $cid; ?>" <?php selected( $cid, (int) $gerance_compte['id'] ); ?>><?php echo esc_html( $c['nom'] ); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </form>
                <?php else : ?>
                    <i class="bi bi-building"></i> <?php echo esc_html( $gerance_compte['nom'] ); ?>
                <?php endif; ?>
                <?php do_action( 'gerance_sidebar_compte', $gerance_compte ); ?>
            </div>
            <?php endif; ?>
            <div class="gerance-user">
                <div class="gerance-user-info">
                    <i class="bi bi-person-circle"></i>
                    <span><?php echo esc_html( $current_user_name ); ?></span>
                </div>
                <a href="<?php echo esc_url( $logout_url ); ?>" class="gerance-logout" title="Se déconnecter">
                    <i class="bi bi-box-arrow-right"></i>
                </a>
            </div>
        </aside>

        <main class="gerance-main">
            <?php include GERANCE_PLUGIN_DIR . 'frontend/templates/partials/flash.php'; ?>
            <?php
            if ( file_exists( $page_file ) ) {
                include $page_file;
            } else {
                echo '<div class="alert alert-danger">Page introuvable.</div>';
            }
            ?>
        </main>

    </div>
<?php endif; ?>

<script src="<?php echo esc_url( GERANCE_PLUGIN_URL . 'frontend/assets/js/gerance.js?v=' . GERANCE_VERSION ); ?>"></script>
</body>
</html>
