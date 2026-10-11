<?php
/**
 * Page Paramètres.
 *
 * Configuration du créancier (nom, adresse, QR-IBAN) pour la génération
 * des QR-factures de loyer et des courriers.
 *
 * @package CentGerance
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$action = Gerance_Frontend::current_action();
$base_url = Gerance_Frontend::url( 'parametres' );

// ============================================================
// Traitement POST : enregistrement coordonnées créancier
// ============================================================

if ( Gerance_Form::is_post() && $action === 'creancier' ) {
    Gerance_Form::verify_nonce( 'gerance_save_creancier', $base_url );
    $changed = Gerance_Settings::update_from_post( $_POST );
    // Validation IBAN QR
    $qr_iban = Gerance_Settings::get( 'creancier_iban_qr' );
    if ( ! empty( $qr_iban ) && ! Gerance_Settings::is_qr_iban( $qr_iban ) ) {
        Gerance_Flash::warning(
            'L\'IBAN renseigné n\'est PAS un QR-IBAN suisse (positions 5-9 hors plage 30000–31999). ' .
            'Les factures avec référence QRR ne fonctionneront pas avec cet IBAN. ' .
            'Demandez un QR-IBAN à votre banque (Postfinance, banque cantonale, etc.) — il est distinct de l\'IBAN classique.'
        );
    } else {
        Gerance_Flash::success( 'Coordonnées créancier enregistrées (' . $changed . ' champ' . ( $changed > 1 ? 's' : '' ) . ' mis à jour).' );
    }
    wp_safe_redirect( $base_url );
    exit;
}

if ( Gerance_Form::is_post() && $action === 'localisation' ) {
    Gerance_Form::verify_nonce( 'gerance_save_localisation', $base_url );
    $changed = Gerance_Settings::update_from_post( $_POST );
    Gerance_Flash::success( 'Localisation enregistrée.' );
    wp_safe_redirect( $base_url );
    exit;
}

if ( Gerance_Form::is_post() && $action === 'soutien' ) {
    Gerance_Form::verify_nonce( 'gerance_save_soutien', $base_url );
    $changed = Gerance_Settings::update_from_post( $_POST );
    Gerance_Flash::success( 'Configuration du bloc soutien enregistrée.' );
    wp_safe_redirect( $base_url );
    exit;
}

// ============================================================
// Données pour affichage
// ============================================================

$nb_immeubles    = Gerance_DB::count( 'immeubles' );
$nb_biens        = Gerance_DB::count( 'biens' );
$nb_personnes    = Gerance_DB::count( 'personnes' );
$nb_fournisseurs = Gerance_DB::count( 'fournisseurs' );
$nb_cles         = Gerance_DB::count( 'cles_repartition' );
$nb_baux         = Gerance_DB::count( 'baux' );
$nb_factures     = Gerance_DB::count( 'factures' );
$nb_total_referentiel = $nb_immeubles + $nb_biens + $nb_personnes + $nb_fournisseurs + $nb_cles + $nb_baux + $nb_factures;
?>

<h2 class="mb-3">Paramètres</h2>

<?php
// Données pour le formulaire créancier
$creancier_data = Gerance_Settings::all();
$qr_iban_status = '';
if ( ! empty( $creancier_data['creancier_iban_qr'] ) ) {
    $qr_iban_status = Gerance_Settings::is_qr_iban( $creancier_data['creancier_iban_qr'] )
        ? '<span class="badge bg-success">QR-IBAN valide</span>'
        : '<span class="badge bg-warning text-dark">⚠ Pas un QR-IBAN (positions 5-9 hors plage 30000–31999)</span>';
}
?>

<!-- ============================================================
     Bloc Créancier (pour QR-factures de loyer)
     ============================================================ -->
<div class="card mb-3">
    <div class="card-header"><strong><i class="bi bi-person-badge"></i> Coordonnées créancier</strong> <small class="text-muted ms-2">utilisées sur les factures de loyer émises</small></div>
    <div class="card-body">
        <form method="post" action="<?php echo esc_url( Gerance_Frontend::url( 'parametres', 'creancier' ) ); ?>" class="row g-3">
            <?php Gerance_Form::nonce_field( 'gerance_save_creancier' ); ?>

            <div class="col-md-6">
                <label class="form-label">Nom ou raison sociale</label>
                <input type="text" name="creancier_nom" maxlength="70"
                       value="<?php echo esc_attr( $creancier_data['creancier_nom'] ); ?>"
                       class="form-control"
                       placeholder="Ex. Guillaume Leroyer">
            </div>
            <div class="col-md-6">
                <label class="form-label">Adresse <small class="text-muted">(plusieurs lignes possibles)</small></label>
                <textarea name="creancier_adresse" rows="2" maxlength="140"
                          class="form-control"><?php echo esc_textarea( $creancier_data['creancier_adresse'] ); ?></textarea>
            </div>
            <div class="col-md-3">
                <label class="form-label">Code postal</label>
                <input type="text" name="creancier_code_postal" maxlength="16"
                       value="<?php echo esc_attr( $creancier_data['creancier_code_postal'] ); ?>"
                       class="form-control">
            </div>
            <div class="col-md-6">
                <label class="form-label">Ville</label>
                <input type="text" name="creancier_ville" maxlength="35"
                       value="<?php echo esc_attr( $creancier_data['creancier_ville'] ); ?>"
                       class="form-control">
            </div>
            <div class="col-md-3">
                <label class="form-label">Pays (ISO 2)</label>
                <input type="text" name="creancier_pays" maxlength="2"
                       value="<?php echo esc_attr( $creancier_data['creancier_pays'] ); ?>"
                       class="form-control"
                       placeholder="CH">
            </div>

            <div class="col-md-6">
                <label class="form-label">IBAN classique <small class="text-muted">(optionnel)</small></label>
                <input type="text" name="creancier_iban" maxlength="34"
                       value="<?php echo esc_attr( $creancier_data['creancier_iban'] ); ?>"
                       class="form-control"
                       placeholder="CH00 0000 0000 0000 0000 0">
                <div class="form-text">Pour référence et factures sans QRR.</div>
            </div>
            <div class="col-md-6">
                <label class="form-label">
                    QR-IBAN <span class="text-danger">*</span>
                    <?php if ( $qr_iban_status ) echo ' ' . $qr_iban_status; ?>
                </label>
                <input type="text" name="creancier_iban_qr" maxlength="34"
                       value="<?php echo esc_attr( $creancier_data['creancier_iban_qr'] ); ?>"
                       class="form-control"
                       placeholder="CH00 3000 0000 0000 0000 0">
                <div class="form-text">
                    QR-IBAN suisse (positions 5-9 entre 30000 et 31999). Délivré par votre banque, distinct de l'IBAN classique.
                    <strong>Obligatoire pour émettre des factures avec référence QRR.</strong>
                </div>
            </div>

            <div class="col-12">
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-check-lg"></i> Enregistrer les coordonnées créancier
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ============================================================
     Bloc Localisation
     ============================================================ -->
<div class="card mb-3">
    <div class="card-header">
        <strong><i class="bi bi-geo-alt"></i> Localisation</strong>
    </div>
    <div class="card-body">
        <p class="text-muted small">
            Personnalise les références cantonales utilisées dans les modèles de lettres
            (notamment l'autorité de conciliation en matière de baux à loyer).
        </p>
        <form method="post" action="<?php echo esc_url( Gerance_Frontend::url( 'parametres', 'localisation' ) ); ?>">
            <?php Gerance_Form::nonce_field( 'gerance_save_localisation' ); ?>
            <div class="mb-3">
                <label class="form-label">Autorité de conciliation par défaut</label>
                <textarea name="autorite_conciliation_defaut" rows="4" class="form-control"
                          placeholder="Autorité régionale de conciliation en matière de baux à loyer&#10;[Rue, n°]&#10;[CP, Ville]"><?php echo Gerance_Form::ta( Gerance_Settings::get( 'autorite_conciliation_defaut' ) ); ?></textarea>
                <div class="form-text">
                    Adresse complète de l'autorité de conciliation du canton/district où se situent vos biens.
                    Cette adresse est insérée automatiquement dans les modèles de lettres qui le nécessitent
                    (résiliation, mise en demeure, etc.).
                </div>
            </div>
            <div class="mb-3">
                <label class="form-label">Note « solde de provision reporté »</label>
                <input type="text" name="report_provision_note" maxlength="180" class="form-control"
                       value="<?php echo esc_attr( Gerance_Settings::get( 'report_provision_note' ) ); ?>">
                <div class="form-text">
                    Texte explicatif affiché à côté du « solde de provision reporté » sur les décomptes et
                    lettres de régularisation — par ex. « Chiffres 2025 reportés par Bolliger Immobilier SA ».
                </div>
            </div>
            <button type="submit" class="btn btn-primary">
                <i class="bi bi-check-lg"></i> Enregistrer la localisation
            </button>
        </form>
    </div>
</div>

<!-- ============================================================
     Bloc Soutien (dons configurables)
     ============================================================ -->
<div class="card mb-3">
    <div class="card-header">
        <strong><i class="bi bi-heart"></i> Soutien au plugin (optionnel)</strong>
    </div>
    <div class="card-body">
        <p class="text-muted small">
            Configurez les coordonnées de don affichées dans la page <a href="<?php echo esc_url( Gerance_Frontend::url( 'apropos' ) ); ?>">À propos</a>.
            Laissez tous les champs vides pour masquer entièrement le bloc soutien.
        </p>
        <form method="post" action="<?php echo esc_url( Gerance_Frontend::url( 'parametres', 'soutien' ) ); ?>" class="row g-3">
            <?php Gerance_Form::nonce_field( 'gerance_save_soutien' ); ?>

            <div class="col-md-6">
                <label class="form-label">URL PayPal.me ou bouton don</label>
                <input type="url" name="don_paypal_url"
                       value="<?php echo Gerance_Form::val( Gerance_Settings::get( 'don_paypal_url' ) ); ?>"
                       class="form-control"
                       placeholder="https://paypal.me/votre-identifiant">
                <small class="text-muted">Ex : https://paypal.me/votre-identifiant</small>
            </div>

            <div class="col-md-6">
                <label class="form-label">URL de l'image QR TWINT</label>
                <input type="url" name="don_twint_image_url"
                       value="<?php echo Gerance_Form::val( Gerance_Settings::get( 'don_twint_image_url' ) ); ?>"
                       class="form-control"
                       placeholder="https://votre-site.ch/wp-content/uploads/twint-qr.png">
                <small class="text-muted">
                    Téléversez votre QR TWINT statique dans Médias WordPress puis copiez son URL ici.
                </small>
            </div>

            <div class="col-12">
                <label class="form-label">Légende sous le QR TWINT</label>
                <input type="text" name="don_twint_legend"
                       value="<?php echo Gerance_Form::val( Gerance_Settings::get( 'don_twint_legend' ) ); ?>"
                       class="form-control"
                       maxlength="100"
                       placeholder="Ex : Scanner avec votre app TWINT">
            </div>

            <div class="col-md-6">
                <label class="form-label">IBAN pour virement (optionnel)</label>
                <input type="text" name="don_iban"
                       value="<?php echo Gerance_Form::val( Gerance_Settings::get( 'don_iban' ) ); ?>"
                       class="form-control"
                       placeholder="CH00 0000 0000 0000 0000 0">
            </div>

            <div class="col-md-6">
                <label class="form-label">Titulaire du compte</label>
                <input type="text" name="don_iban_titulaire"
                       value="<?php echo Gerance_Form::val( Gerance_Settings::get( 'don_iban_titulaire' ) ); ?>"
                       class="form-control"
                       placeholder="Prénom Nom">
            </div>

            <div class="col-12">
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-check-lg"></i> Enregistrer le bloc soutien
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ============================================================
     Bloc Référentiel
     ============================================================ -->
<div class="card mb-3">
    <div class="card-header">Référentiel</div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-6 col-lg-4">
                <div class="d-flex align-items-center justify-content-between border rounded p-3">
                    <div>
                        <div class="text-muted small">Immeubles</div>
                        <div class="fs-4 fw-bold"><?php echo (int) $nb_immeubles; ?></div>
                    </div>
                    <a href="<?php echo esc_url( Gerance_Frontend::url( 'immeubles' ) ); ?>" class="btn btn-sm btn-outline-primary">
                        Gérer
                    </a>
                </div>
            </div>
            <div class="col-md-6 col-lg-4">
                <div class="d-flex align-items-center justify-content-between border rounded p-3">
                    <div>
                        <div class="text-muted small">Biens</div>
                        <div class="fs-4 fw-bold"><?php echo (int) $nb_biens; ?></div>
                    </div>
                    <a href="<?php echo esc_url( Gerance_Frontend::url( 'biens' ) ); ?>" class="btn btn-sm btn-outline-primary">
                        Gérer
                    </a>
                </div>
            </div>
            <div class="col-md-6 col-lg-4">
                <div class="d-flex align-items-center justify-content-between border rounded p-3">
                    <div>
                        <div class="text-muted small">Personnes</div>
                        <div class="fs-4 fw-bold"><?php echo (int) $nb_personnes; ?></div>
                    </div>
                    <a href="<?php echo esc_url( Gerance_Frontend::url( 'personnes' ) ); ?>" class="btn btn-sm btn-outline-primary">
                        Gérer
                    </a>
                </div>
            </div>
            <div class="col-md-6 col-lg-4">
                <div class="d-flex align-items-center justify-content-between border rounded p-3">
                    <div>
                        <div class="text-muted small">Fournisseurs</div>
                        <div class="fs-4 fw-bold"><?php echo (int) $nb_fournisseurs; ?></div>
                    </div>
                    <a href="<?php echo esc_url( Gerance_Frontend::url( 'fournisseurs' ) ); ?>" class="btn btn-sm btn-outline-primary">
                        Gérer
                    </a>
                </div>
            </div>
            <div class="col-md-6 col-lg-4">
                <div class="d-flex align-items-center justify-content-between border rounded p-3">
                    <div>
                        <div class="text-muted small">Clés de répartition</div>
                        <div class="fs-4 fw-bold"><?php echo (int) $nb_cles; ?></div>
                    </div>
                    <a href="<?php echo esc_url( Gerance_Frontend::url( 'cles' ) ); ?>" class="btn btn-sm btn-outline-primary">
                        Gérer
                    </a>
                </div>
            </div>
            <div class="col-md-6 col-lg-4">
                <div class="d-flex align-items-center justify-content-between border rounded p-3">
                    <div>
                        <div class="text-muted small">Baux</div>
                        <div class="fs-4 fw-bold"><?php echo (int) $nb_baux; ?></div>
                    </div>
                    <a href="<?php echo esc_url( Gerance_Frontend::url( 'baux' ) ); ?>" class="btn btn-sm btn-outline-primary">
                        Gérer
                    </a>
                </div>
            </div>
            <div class="col-md-6 col-lg-4">
                <div class="d-flex align-items-center justify-content-between border rounded p-3">
                    <div>
                        <div class="text-muted small">Factures fournisseurs</div>
                        <div class="fs-4 fw-bold"><?php echo (int) $nb_factures; ?></div>
                    </div>
                    <a href="<?php echo esc_url( Gerance_Frontend::url( 'factures' ) ); ?>" class="btn btn-sm btn-outline-primary">
                        Gérer
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ============================================================
     Bloc Informations techniques
     ============================================================ -->
<div class="card mb-3">
    <div class="card-header">Informations techniques</div>
    <div class="card-body">
        <dl class="row mb-0">
            <dt class="col-sm-4">Version du plugin</dt>
            <dd class="col-sm-8"><code><?php echo esc_html( GERANCE_VERSION ); ?></code></dd>

            <dt class="col-sm-4">Version base de données</dt>
            <dd class="col-sm-8"><code><?php echo esc_html( get_option( 'gerance_db_version', '—' ) ); ?></code></dd>

            <dt class="col-sm-4">Préfixe tables SQL</dt>
            <dd class="col-sm-8"><code><?php echo esc_html( GERANCE_TABLE_PREFIX ); ?></code></dd>

            <dt class="col-sm-4">Dossier d'uploads</dt>
            <dd class="col-sm-8"><code><?php echo esc_html( gerance_uploads_dir() ); ?></code></dd>

            <dt class="col-sm-4">Authentification</dt>
            <dd class="col-sm-8">
                <span class="badge bg-secondary">WordPress (wp-login)</span>
            </dd>
        </dl>
    </div>
</div>
