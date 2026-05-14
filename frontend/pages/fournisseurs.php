<?php
/**
 * Page Fournisseurs - CRUD.
 *
 * @package Gerance
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$action = Gerance_Frontend::current_action();
$id = Gerance_Frontend::current_id();
$base_url = Gerance_Frontend::url( 'fournisseurs' );

$types_fournisseur = array(
    'eau'             => 'Eau / canalisations',
    'electricite'     => 'Électricité',
    'chauffage'       => 'Chauffage / mazout',
    'gaz'             => 'Gaz',
    'telecom'         => 'Télécom',
    'entretien'       => 'Entretien / nettoyage',
    'travaux'         => 'Travaux / artisan',
    'assurance'       => 'Assurance',
    'taxes'           => 'Taxes / commune / canton',
    'gerance'         => 'Régie / gérance',
    'banque'          => 'Banque',
    'autre'           => 'Autre',
);

// ============================================================
// POST
// ============================================================

if ( Gerance_Form::is_post() ) {

    if ( $action === 'supprimer' && $id ) {
        Gerance_Form::verify_nonce( 'delete_fournisseur_' . $id, $base_url );

        $f = Gerance_DB::get_row( 'fournisseurs', $id );
        if ( ! $f ) {
            Gerance_Flash::error( 'Fournisseur introuvable.' );
            wp_safe_redirect( $base_url );
            exit;
        }

        $nb_factures = Gerance_DB::count_factures_fournisseur( $id );
        if ( $nb_factures > 0 ) {
            Gerance_Flash::error( 'Impossible de supprimer ce fournisseur : ' . $nb_factures . ' facture(s) liée(s).' );
            wp_safe_redirect( Gerance_Frontend::url( 'fournisseurs', 'modifier', $id ) );
            exit;
        }

        Gerance_DB::delete( 'fournisseurs', $id );
        Gerance_Flash::success( 'Fournisseur « ' . $f['raison_sociale'] . ' » supprimé.' );
        wp_safe_redirect( $base_url );
        exit;
    }

    if ( in_array( $action, array( 'nouveau', 'modifier' ), true ) ) {
        $nonce_action = $action === 'nouveau' ? 'save_fournisseur_new' : 'save_fournisseur_' . $id;
        Gerance_Form::verify_nonce( $nonce_action, $base_url );

        $iban_raw = Gerance_Form::post( 'iban' );

        $data = array(
            'raison_sociale' => Gerance_Form::post( 'raison_sociale' ),
            'adresse'        => Gerance_Form::post( 'adresse' ),
            'code_postal'    => Gerance_Form::post( 'code_postal' ),
            'ville'          => Gerance_Form::post( 'ville' ),
            'pays'           => Gerance_Form::post( 'pays', 'Suisse' ),
            'telephone'      => Gerance_Form::post( 'telephone' ),
            'email'          => Gerance_Form::post_email( 'email' ),
            'iban'           => Gerance_Validator::normalize_iban( $iban_raw ),
            'n_tva'          => Gerance_Form::post( 'n_tva' ),
            'type'           => Gerance_Form::post( 'type' ),
            'site_web'       => esc_url_raw( Gerance_Form::post( 'site_web' ) ),
            'n_client'       => Gerance_Form::post( 'n_client' ),
            'notes'          => Gerance_Form::post_textarea( 'notes' ),
        );

        $errors = Gerance_Validator::fournisseur( $data );

        if ( empty( $errors ) ) {
            if ( $action === 'nouveau' ) {
                $new_id = Gerance_DB::insert( 'fournisseurs', $data );
                if ( $new_id ) {
                    Gerance_Flash::success( 'Fournisseur « ' . $data['raison_sociale'] . ' » créé.' );
                    wp_safe_redirect( Gerance_Frontend::url( 'fournisseurs', 'modifier', $new_id ) );
                    exit;
                }
                Gerance_Flash::error( 'Échec de la création.' );
            } else {
                Gerance_DB::update( 'fournisseurs', $id, $data );
                Gerance_Flash::success( 'Fiche fournisseur mise à jour.' );
                wp_safe_redirect( Gerance_Frontend::url( 'fournisseurs', 'modifier', $id ) );
                exit;
            }
        }
    }
}

// ============================================================
// Formulaire
// ============================================================

if ( $action === 'nouveau' || $action === 'modifier' ) {

    if ( $action === 'modifier' ) {
        $f = Gerance_DB::get_row( 'fournisseurs', $id );
        if ( ! $f ) {
            Gerance_Flash::error( 'Fournisseur introuvable.' );
            wp_safe_redirect( $base_url );
            exit;
        }
        if ( ! empty( $data ) ) {
            $f = array_merge( $f, $data );
        }
        $page_title = 'Modifier le fournisseur';
    } else {
        $f = isset( $data ) ? $data : array(
            'raison_sociale' => '', 'adresse' => '', 'code_postal' => '', 'ville' => '',
            'pays' => 'Suisse', 'telephone' => '', 'email' => '', 'iban' => '',
            'n_tva' => '', 'type' => '', 'site_web' => '', 'n_client' => '', 'notes' => '',
        );
        $page_title = 'Nouveau fournisseur';
    }
    if ( ! isset( $errors ) ) $errors = array();

    $nb_factures = $action === 'modifier' ? Gerance_DB::count_factures_fournisseur( $id ) : 0;
?>

<div class="gerance-header">
    <h1><?php echo esc_html( $page_title ); ?></h1>
    <p class="gerance-subtitle">
        <a href="<?php echo esc_url( $base_url ); ?>"><i class="bi bi-arrow-left"></i> Retour à la liste</a>
    </p>
</div>

<form method="post" class="gerance-form" novalidate>
    <?php Gerance_Form::nonce_field( $action === 'nouveau' ? 'save_fournisseur_new' : 'save_fournisseur_' . $id ); ?>

    <div class="gerance-section">
        <h2>Identification</h2>
        <div class="row g-3">
            <div class="col-md-8">
                <label class="form-label">Raison sociale <span class="text-danger">*</span></label>
                <input type="text" name="raison_sociale" required maxlength="255"
                       value="<?php echo Gerance_Form::val( $f['raison_sociale'] ); ?>"
                       class="<?php echo esc_attr( Gerance_Form::field_class( $errors, 'raison_sociale' ) ); ?>">
                <?php Gerance_Form::field_error( $errors, 'raison_sociale' ); ?>
            </div>
            <div class="col-md-4">
                <label class="form-label">Catégorie</label>
                <select name="type" class="form-select">
                    <option value="">— Non classé —</option>
                    <?php foreach ( $types_fournisseur as $val => $lab ) : ?>
                        <option value="<?php echo esc_attr( $val ); ?>"
                                <?php echo Gerance_Form::selected( $val, $f['type'] ); ?>>
                            <?php echo esc_html( $lab ); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
    </div>

    <div class="gerance-section">
        <h2>Adresse</h2>
        <div class="row g-3">
            <div class="col-md-7">
                <label class="form-label">Rue</label>
                <input type="text" name="adresse"
                       value="<?php echo Gerance_Form::val( $f['adresse'] ); ?>"
                       class="form-control">
            </div>
            <div class="col-md-2">
                <label class="form-label">NPA</label>
                <input type="text" name="code_postal"
                       value="<?php echo Gerance_Form::val( $f['code_postal'] ); ?>"
                       class="form-control">
            </div>
            <div class="col-md-3">
                <label class="form-label">Ville</label>
                <input type="text" name="ville"
                       value="<?php echo Gerance_Form::val( $f['ville'] ); ?>"
                       class="form-control">
            </div>
            <div class="col-md-4">
                <label class="form-label">Pays</label>
                <input type="text" name="pays"
                       value="<?php echo Gerance_Form::val( $f['pays'] ); ?>"
                       class="form-control">
            </div>
        </div>
    </div>

    <div class="gerance-section">
        <h2>Contact</h2>
        <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label">Téléphone</label>
                <input type="tel" name="telephone"
                       value="<?php echo Gerance_Form::val( $f['telephone'] ); ?>"
                       class="form-control">
            </div>
            <div class="col-md-4">
                <label class="form-label">Email</label>
                <input type="email" name="email"
                       value="<?php echo Gerance_Form::val( $f['email'] ); ?>"
                       class="<?php echo esc_attr( Gerance_Form::field_class( $errors, 'email' ) ); ?>">
                <?php Gerance_Form::field_error( $errors, 'email' ); ?>
            </div>
            <div class="col-md-4">
                <label class="form-label">Site web</label>
                <input type="url" name="site_web"
                       value="<?php echo Gerance_Form::val( $f['site_web'] ); ?>"
                       class="form-control" placeholder="https://...">
            </div>
        </div>
    </div>

    <div class="gerance-section">
        <h2>Données administratives</h2>
        <div class="row g-3">
            <div class="col-md-5">
                <label class="form-label">IBAN</label>
                <input type="text" name="iban"
                       value="<?php echo Gerance_Form::val( $f['iban'] ); ?>"
                       class="<?php echo esc_attr( Gerance_Form::field_class( $errors, 'iban' ) ); ?>"
                       placeholder="CH00 0000 0000 0000 0000 0">
                <?php Gerance_Form::field_error( $errors, 'iban' ); ?>
                <div class="form-text">Saisi pour traçabilité ; jamais utilisé pour automatiser des paiements.</div>
            </div>
            <div class="col-md-3">
                <label class="form-label">N° TVA</label>
                <input type="text" name="n_tva"
                       value="<?php echo Gerance_Form::val( $f['n_tva'] ); ?>"
                       class="form-control" placeholder="CHE-...">
            </div>
            <div class="col-md-4">
                <label class="form-label">N° client</label>
                <input type="text" name="n_client"
                       value="<?php echo Gerance_Form::val( $f['n_client'] ); ?>"
                       class="form-control">
            </div>
        </div>
    </div>

    <div class="gerance-section">
        <h2>Notes</h2>
        <textarea name="notes" rows="3" class="form-control"><?php echo Gerance_Form::ta( $f['notes'] ); ?></textarea>
    </div>

    <div class="gerance-form-actions">
        <button type="submit" class="btn btn-primary">
            <i class="bi bi-check2"></i> Enregistrer
        </button>
        <a href="<?php echo esc_url( $base_url ); ?>" class="btn btn-light">Annuler</a>
    </div>
</form>

<?php if ( $action === 'modifier' ) : ?>
    <div class="gerance-section gerance-section-danger">
        <h2>Zone sensible</h2>
        <?php if ( $nb_factures === 0 ) : ?>
            <p>Aucune facture liée à ce fournisseur.</p>
            <form method="post"
                  action="<?php echo esc_url( Gerance_Frontend::url( 'fournisseurs', 'supprimer', $id ) ); ?>"
                  style="display:inline">
                <?php Gerance_Form::nonce_field( 'delete_fournisseur_' . $id ); ?>
                <button type="submit" class="btn btn-outline-danger"
                        data-confirm="Supprimer définitivement ce fournisseur ?">
                    <i class="bi bi-trash"></i> Supprimer
                </button>
            </form>
        <?php else : ?>
            <p class="text-muted">
                <strong><?php echo (int) $nb_factures; ?></strong> facture(s) liée(s). Suppression bloquée.
            </p>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php
    return;
}

// ============================================================
// Liste
// ============================================================

$filtre_type = isset( $_GET['type'] ) ? sanitize_key( $_GET['type'] ) : '';
$where = array();
if ( $filtre_type && isset( $types_fournisseur[ $filtre_type ] ) ) {
    $where['type'] = $filtre_type;
}
$fournisseurs = Gerance_DB::get_rows( 'fournisseurs', $where, 'raison_sociale ASC' );
?>

<div class="gerance-header">
    <h1>Fournisseurs</h1>
    <p class="gerance-subtitle">Prestataires émetteurs de factures (artisans, services, taxes, assurances…).</p>
</div>

<div class="gerance-toolbar">
    <a href="<?php echo esc_url( Gerance_Frontend::url( 'fournisseurs', 'nouveau' ) ); ?>" class="btn btn-primary">
        <i class="bi bi-plus-lg"></i> Nouveau fournisseur
    </a>

    <form method="get" action="<?php echo esc_url( $base_url ); ?>" class="gerance-toolbar-filter">
        <label class="me-2 small text-muted">Catégorie :</label>
        <select name="type" class="form-select form-select-sm" onchange="this.form.submit()">
            <option value="">Toutes</option>
            <?php foreach ( $types_fournisseur as $val => $lab ) : ?>
                <option value="<?php echo esc_attr( $val ); ?>"
                        <?php echo Gerance_Form::selected( $val, $filtre_type ); ?>>
                    <?php echo esc_html( $lab ); ?>
                </option>
            <?php endforeach; ?>
        </select>
    </form>
</div>

<div class="gerance-section">
    <?php if ( empty( $fournisseurs ) ) : ?>
        <p class="text-muted mb-0">Aucun fournisseur. <a href="<?php echo esc_url( Gerance_Frontend::url( 'fournisseurs', 'nouveau' ) ); ?>">Créer une fiche</a>.</p>
    <?php else : ?>
        <table class="gerance-table">
            <thead>
                <tr>
                    <th>Raison sociale</th>
                    <th>Catégorie</th>
                    <th>Localité</th>
                    <th>Contact</th>
                    <th class="text-end">Factures</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ( $fournisseurs as $f ) :
                    $url_edit = Gerance_Frontend::url( 'fournisseurs', 'modifier', $f['id'] );
                    $label_type = $f['type'] && isset( $types_fournisseur[ $f['type'] ] )
                        ? $types_fournisseur[ $f['type'] ] : '—';
                ?>
                    <tr>
                        <td><a href="<?php echo esc_url( $url_edit ); ?>"><strong><?php echo esc_html( $f['raison_sociale'] ); ?></strong></a></td>
                        <td class="small"><?php echo esc_html( $label_type ); ?></td>
                        <td><?php echo esc_html( trim( $f['code_postal'] . ' ' . $f['ville'] ) ); ?></td>
                        <td class="small">
                            <?php if ( $f['telephone'] ) echo '<i class="bi bi-telephone"></i> ' . esc_html( $f['telephone'] ); ?>
                            <?php if ( $f['telephone'] && $f['email'] ) echo '<br>'; ?>
                            <?php if ( $f['email'] ) echo '<i class="bi bi-envelope"></i> ' . esc_html( $f['email'] ); ?>
                        </td>
                        <td class="text-end"><?php echo (int) Gerance_DB::count_factures_fournisseur( $f['id'] ); ?></td>
                        <td class="text-end">
                            <a href="<?php echo esc_url( $url_edit ); ?>" class="btn btn-sm btn-outline-secondary">
                                <i class="bi bi-pencil"></i>
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>
