<?php
/**
 * Page Accueil du plugin gerance.
 *
 * Vue d'ensemble : raccourcis vers les actions quotidiennes,
 * compteurs synthétiques, état système, progression du développement.
 *
 * @package Gerance
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$immeuble = Gerance_DB::get_immeuble_courant();
$nb_immeubles    = Gerance_DB::count( 'immeubles' );
$nb_biens        = Gerance_DB::count( 'biens' );
$nb_personnes    = Gerance_DB::count( 'personnes' );
$nb_baux_actifs  = Gerance_DB::count( 'baux', array( 'statut' => 'actif' ) );
$nb_fournisseurs = Gerance_DB::count( 'fournisseurs' );
$nb_factures     = Gerance_DB::count( 'factures' );
$nb_cles         = Gerance_DB::count( 'cles_repartition' );
$nb_encaissements = Gerance_DB::count( 'encaissements', array( 'statut' => 'valide' ) );
$nb_decomptes    = Gerance_DB::count( 'decomptes' );
?>

<div class="gerance-header mb-3">
    <h1 class="mb-1">Accueil</h1>
    <p class="text-muted mb-0">
        <?php if ( $immeuble ) : ?>
            <strong><?php echo esc_html( $immeuble['nom'] ); ?></strong>
            <?php if ( ! empty( $immeuble['adresse'] ) ) : ?>
                &mdash; <?php echo esc_html( $immeuble['adresse'] ); ?>
            <?php endif; ?>
        <?php else : ?>
            Aucun immeuble configuré. <a href="<?php echo esc_url( Gerance_Frontend::url( 'immeubles', 'nouveau' ) ); ?>">Créer le premier immeuble</a>.
        <?php endif; ?>
    </p>
</div>

<!-- Raccourcis quotidiens -->
<div class="row g-3 mb-4">
    <div class="col-md-3">
        <a href="<?php echo esc_url( Gerance_Frontend::url( 'loyers' ) ); ?>" class="card text-decoration-none h-100 border-primary">
            <div class="card-body text-center">
                <i class="bi bi-cash-coin display-6 text-primary"></i>
                <h5 class="mt-2 mb-1">Facturer loyers</h5>
                <small class="text-muted">Émettre les bulletins QR du mois</small>
            </div>
        </a>
    </div>
    <div class="col-md-3">
        <a href="<?php echo esc_url( Gerance_Frontend::url( 'banque' ) ); ?>" class="card text-decoration-none h-100 border-success">
            <div class="card-body text-center">
                <i class="bi bi-bank display-6 text-success"></i>
                <h5 class="mt-2 mb-1">Import banque</h5>
                <small class="text-muted">Rapprocher un relevé CAMT 053</small>
            </div>
        </a>
    </div>
    <div class="col-md-3">
        <a href="<?php echo esc_url( Gerance_Frontend::url( 'factures', 'nouveau' ) ); ?>" class="card text-decoration-none h-100 border-warning">
            <div class="card-body text-center">
                <i class="bi bi-receipt display-6 text-warning"></i>
                <h5 class="mt-2 mb-1">Saisir facture</h5>
                <small class="text-muted">Enregistrer une facture fournisseur</small>
            </div>
        </a>
    </div>
    <div class="col-md-3">
        <a href="<?php echo esc_url( Gerance_Frontend::url( 'comptabilite' ) ); ?>" class="card text-decoration-none h-100 border-info">
            <div class="card-body text-center">
                <i class="bi bi-graph-up display-6 text-info"></i>
                <h5 class="mt-2 mb-1">Tableau de bord</h5>
                <small class="text-muted">Compte d'exploitation et suivi</small>
            </div>
        </a>
    </div>
</div>

<!-- Compteurs synthétiques -->
<div class="gerance-section mb-4">
    <h2 class="h5 mb-3"><i class="bi bi-list-ul"></i> Référentiel et opérations</h2>
    <div class="gerance-cards">
        <a href="<?php echo esc_url( Gerance_Frontend::url( 'immeubles' ) ); ?>" class="gerance-card gerance-card-link">
            <div class="gerance-card-label">Immeubles</div>
            <div class="gerance-card-value"><?php echo (int) $nb_immeubles; ?></div>
        </a>
        <a href="<?php echo esc_url( Gerance_Frontend::url( 'biens' ) ); ?>" class="gerance-card gerance-card-link">
            <div class="gerance-card-label">Biens</div>
            <div class="gerance-card-value"><?php echo (int) $nb_biens; ?></div>
        </a>
        <a href="<?php echo esc_url( Gerance_Frontend::url( 'baux' ) ); ?>" class="gerance-card gerance-card-link">
            <div class="gerance-card-label">Baux actifs</div>
            <div class="gerance-card-value"><?php echo (int) $nb_baux_actifs; ?></div>
        </a>
        <a href="<?php echo esc_url( Gerance_Frontend::url( 'personnes' ) ); ?>" class="gerance-card gerance-card-link">
            <div class="gerance-card-label">Personnes</div>
            <div class="gerance-card-value"><?php echo (int) $nb_personnes; ?></div>
        </a>
        <a href="<?php echo esc_url( Gerance_Frontend::url( 'fournisseurs' ) ); ?>" class="gerance-card gerance-card-link">
            <div class="gerance-card-label">Fournisseurs</div>
            <div class="gerance-card-value"><?php echo (int) $nb_fournisseurs; ?></div>
        </a>
        <a href="<?php echo esc_url( Gerance_Frontend::url( 'factures' ) ); ?>" class="gerance-card gerance-card-link">
            <div class="gerance-card-label">Factures</div>
            <div class="gerance-card-value"><?php echo (int) $nb_factures; ?></div>
        </a>
        <a href="<?php echo esc_url( Gerance_Frontend::url( 'encaissements' ) ); ?>" class="gerance-card gerance-card-link">
            <div class="gerance-card-label">Encaissements</div>
            <div class="gerance-card-value"><?php echo (int) $nb_encaissements; ?></div>
        </a>
        <a href="<?php echo esc_url( Gerance_Frontend::url( 'decomptes' ) ); ?>" class="gerance-card gerance-card-link">
            <div class="gerance-card-label">Décomptes</div>
            <div class="gerance-card-value"><?php echo (int) $nb_decomptes; ?></div>
        </a>
        <a href="<?php echo esc_url( Gerance_Frontend::url( 'cles' ) ); ?>" class="gerance-card gerance-card-link">
            <div class="gerance-card-label">Clés de répartition</div>
            <div class="gerance-card-value"><?php echo (int) $nb_cles; ?></div>
        </a>
    </div>
</div>

<!-- État système -->
<div class="gerance-section mb-4">
    <h2 class="h5 mb-3"><i class="bi bi-shield-check"></i> État du système</h2>
    <table class="table table-sm">
        <tbody>
            <tr>
                <td style="width:40%;">Plugin chargé</td>
                <td>
                    <span class="badge bg-success">v<?php echo esc_html( GERANCE_VERSION ); ?></span>
                    <span class="text-muted small ms-2">DB : v<?php echo esc_html( get_option( 'gerance_db_version' ) ); ?></span>
                </td>
            </tr>
            <tr>
                <td>Tables SQL</td>
                <td>
                    <?php
                    global $wpdb;
                    $tables_attendues = array(
                        'immeubles', 'biens', 'personnes', 'fournisseurs',
                        'baux', 'baux_avenants',
                        'encaissements', 'factures', 'factures_imputations',
                        'cles_repartition', 'cles_repartition_lignes',
                        'decomptes', 'decomptes_lignes',
                        'assurances',
                        'lettres_modeles', 'lettres_historique',
                        'sinistres', 'sinistres_courriers', 'sinistres_pieces',
                        'exercices', 'mouvements', 'postes_charges', 'postes_charges_lignes',
                        'comptes', 'comptes_membres', 'comptes_reglages', 'journal',
                    );
                    $manquantes = array();
                    foreach ( $tables_attendues as $t ) {
                        $name = GERANCE_TABLE_PREFIX . $t;
                        $exists = $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $name ) );
                        if ( ! $exists ) $manquantes[] = $t;
                    }
                    if ( empty( $manquantes ) ) {
                        echo '<span class="badge bg-success">' . count( $tables_attendues ) . ' tables OK</span>';
                    } else {
                        echo '<span class="badge bg-danger">Manquantes : ' . esc_html( implode( ', ', $manquantes ) ) . '</span>';
                    }
                    ?>
                </td>
            </tr>
            <tr>
                <td>Dossier d'uploads</td>
                <td>
                    <?php
                    $up = gerance_uploads_dir();
                    if ( is_writable( $up ) ) {
                        echo '<span class="badge bg-success">OK</span> <code class="small">' . esc_html( $up ) . '</code>';
                    } else {
                        echo '<span class="badge bg-warning text-dark">Non accessible en écriture</span>';
                    }
                    ?>
                </td>
            </tr>
            <tr>
                <td>QR-IBAN créancier</td>
                <td>
                    <?php
                    $qr_iban = Gerance_Settings::get( 'creancier_iban_qr' );
                    if ( $qr_iban && Gerance_Settings::is_qr_iban( $qr_iban ) ) {
                        echo '<span class="badge bg-success">QR-IBAN valide</span> <code class="small">' .
                             esc_html( Gerance_QR_Bill::format_iban_for_display( $qr_iban ) ) . '</code>';
                    } elseif ( $qr_iban ) {
                        echo '<span class="badge bg-warning text-dark">Pas un QR-IBAN</span>';
                    } else {
                        echo '<span class="badge bg-danger">Non configuré</span>';
                    }
                    ?>
                </td>
            </tr>
        </tbody>
    </table>
</div>

<?php
// Notice de soutien discrète, en bas de page.
// Affiche seulement si au moins un moyen de don est configuré (constantes GERANCE_DONATE_*).
$has_paypal = ! empty( GERANCE_DONATE_PAYPAL_URL );
$has_twint  = ! empty( GERANCE_DONATE_TWINT_QR_URL );
$has_page   = ! empty( GERANCE_DONATE_PAGE_URL );
if ( apply_filters( 'gerance_show_dons', $has_paypal || $has_twint || $has_page ) ) : // v1.2.0 — démo et portail masquent le bloc
?>
<div class="alert alert-light border d-flex align-items-center justify-content-between small mt-4 mb-0" role="alert">
    <span>
        <i class="bi bi-heart-fill text-danger"></i>
        <strong><?php echo esc_html( GERANCE_BRAND_NAME ); ?></strong> est libre et gratuit.
        Si ce plugin vous fait économiser des frais de régie et que vous souhaitez encourager son développement, vous pouvez faire un don.
    </span>
    <a href="<?php echo esc_url( Gerance_Frontend::url( 'apropos' ) ); ?>" class="btn btn-sm btn-outline-success ms-3">
        <i class="bi bi-heart"></i> Soutenir
    </a>
</div>
<?php endif; ?>
