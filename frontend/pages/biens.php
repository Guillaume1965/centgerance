<?php
/**
 * Page Biens - CRUD.
 *
 * Actions :
 *  /gerance/biens/                    → liste (filtrable par immeuble)
 *  /gerance/biens/nouveau/            → formulaire création
 *  /gerance/biens/modifier/{id}/      → formulaire édition
 *  /gerance/biens/supprimer/{id}/     → POST suppression
 *
 * @package Gerance
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$action = Gerance_Frontend::current_action();
$id = Gerance_Frontend::current_id();
$base_url = Gerance_Frontend::url( 'biens' );

$types_bien = array(
    'logement'   => 'Logement',
    'commercial' => 'Local commercial',
    'cave'       => 'Cave',
    'parking'    => 'Parking',
    'galetas'    => 'Galetas',
    'autre'      => 'Autre',
);

// ============================================================
// Traitement POST
// ============================================================

if ( Gerance_Form::is_post() ) {

    if ( $action === 'supprimer' && $id ) {
        Gerance_Form::verify_nonce( 'delete_bien_' . $id, $base_url );

        $bien = Gerance_DB::get_row( 'biens', $id );
        if ( ! $bien ) {
            Gerance_Flash::error( 'Bien introuvable.' );
            wp_safe_redirect( $base_url );
            exit;
        }

        $nb_baux = Gerance_DB::count_baux_bien( $id );
        $nb_factures = Gerance_DB::count_factures_bien( $id );
        $nb_lignes_cles = Gerance_DB::count_lignes_cles_bien( $id );

        if ( $nb_baux > 0 || $nb_factures > 0 || $nb_lignes_cles > 0 ) {
            $msg = 'Impossible de supprimer ce bien : ';
            $deps = array();
            if ( $nb_baux > 0 ) $deps[] = $nb_baux . ' bail/baux';
            if ( $nb_factures > 0 ) $deps[] = $nb_factures . ' facture(s)';
            if ( $nb_lignes_cles > 0 ) $deps[] = $nb_lignes_cles . ' ligne(s) de clé de répartition';
            $msg .= implode( ', ', $deps ) . ' lié(e)(s).';
            Gerance_Flash::error( $msg );
            wp_safe_redirect( Gerance_Frontend::url( 'biens', 'modifier', $id ) );
            exit;
        }

        Gerance_DB::delete( 'biens', $id );
        Gerance_Flash::success( 'Bien « ' . $bien['designation'] . ' » supprimé.' );
        wp_safe_redirect( $base_url );
        exit;
    }

    if ( in_array( $action, array( 'nouveau', 'modifier' ), true ) ) {
        $nonce_action = $action === 'nouveau' ? 'save_bien_new' : 'save_bien_' . $id;
        Gerance_Form::verify_nonce( $nonce_action, $base_url );

        $data = array(
            'immeuble_id'                  => Gerance_Form::post_int( 'immeuble_id' ),
            'n_interne'                    => Gerance_Form::post( 'n_interne' ),
            'designation'                  => Gerance_Form::post( 'designation' ),
            'type'                         => Gerance_Form::post( 'type', 'logement' ),
            'etage'                        => Gerance_Form::post( 'etage' ),
            'surface_m2'                   => Gerance_Form::post_decimal( 'surface_m2' ),
            'nb_pieces'                    => Gerance_Form::post_decimal( 'nb_pieces' ),
            'est_residence_proprietaire'   => Gerance_Form::post_checkbox( 'est_residence_proprietaire' ),
            'notes'                        => Gerance_Form::post_textarea( 'notes' ),
        );

        $errors = Gerance_Validator::bien( $data );

        if ( empty( $errors ) ) {
            if ( $action === 'nouveau' ) {
                $new_id = Gerance_DB::insert( 'biens', $data );
                if ( $new_id ) {
                    Gerance_Flash::success( 'Bien « ' . $data['designation'] . ' » créé.' );
                    wp_safe_redirect( Gerance_Frontend::url( 'biens', 'modifier', $new_id ) );
                    exit;
                }
                Gerance_Flash::error( 'Échec de la création.' );
            } else {
                Gerance_DB::update( 'biens', $id, $data );
                Gerance_Flash::success( 'Bien « ' . $data['designation'] . ' » mis à jour.' );
                wp_safe_redirect( Gerance_Frontend::url( 'biens', 'modifier', $id ) );
                exit;
            }
        }
    }
}

// ============================================================
// Formulaire (création / édition)
// ============================================================

if ( $action === 'nouveau' || $action === 'modifier' ) {

    $immeubles_disponibles = Gerance_DB::get_rows( 'immeubles', array(), 'nom ASC' );

    if ( empty( $immeubles_disponibles ) ) {
        echo '<div class="alert alert-warning"><strong>Aucun immeuble configuré.</strong> Vous devez d\'abord créer un immeuble : <a href="' . esc_url( Gerance_Frontend::url( 'immeubles', 'nouveau' ) ) . '">créer un immeuble</a>.</div>';
        return;
    }

    if ( $action === 'modifier' ) {
        $bien = Gerance_DB::get_row( 'biens', $id );
        if ( ! $bien ) {
            Gerance_Flash::error( 'Bien introuvable.' );
            wp_safe_redirect( $base_url );
            exit;
        }
        if ( ! empty( $data ) ) {
            $bien = array_merge( $bien, $data );
        }
        $page_title = 'Modifier le bien';
    } else {
        // Préselection : immeuble passé en query string ?immeuble_id=X, sinon premier visible
        $preselect = isset( $_GET['immeuble_id'] ) ? (int) $_GET['immeuble_id'] : 0;
        if ( ! $preselect ) {
            $imm_courant = Gerance_DB::get_immeuble_courant();
            $preselect = $imm_courant ? (int) $imm_courant['id'] : (int) $immeubles_disponibles[0]['id'];
        }
        $bien = isset( $data ) ? $data : array(
            'immeuble_id' => $preselect,
            'n_interne' => '', 'designation' => '', 'type' => 'logement',
            'etage' => '', 'surface_m2' => '', 'nb_pieces' => '',
            'est_residence_proprietaire' => 0, 'notes' => '',
        );
        $page_title = 'Nouveau bien';
    }
    if ( ! isset( $errors ) ) $errors = array();

    $nb_baux = $action === 'modifier' ? Gerance_DB::count_baux_bien( $id ) : 0;
    $nb_factures = $action === 'modifier' ? Gerance_DB::count_factures_bien( $id ) : 0;
    $nb_lignes_cles = $action === 'modifier' ? Gerance_DB::count_lignes_cles_bien( $id ) : 0;
    $peut_supprimer = ( $nb_baux === 0 && $nb_factures === 0 && $nb_lignes_cles === 0 );
?>

<div class="gerance-header">
    <h1><?php echo esc_html( $page_title ); ?></h1>
    <p class="gerance-subtitle">
        <a href="<?php echo esc_url( $base_url ); ?>"><i class="bi bi-arrow-left"></i> Retour à la liste</a>
    </p>
</div>

<form method="post" class="gerance-form" novalidate>
    <?php Gerance_Form::nonce_field( $action === 'nouveau' ? 'save_bien_new' : 'save_bien_' . $id ); ?>

    <div class="gerance-section">
        <h2>Identification</h2>
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label">Immeuble <span class="text-danger">*</span></label>
                <?php if ( count( $immeubles_disponibles ) === 1 ) :
                    $imm_unique = $immeubles_disponibles[0];
                ?>
                    <input type="text"
                           class="form-control"
                           value="<?php echo esc_attr( $imm_unique['nom'] ); ?>"
                           readonly>
                    <input type="hidden" name="immeuble_id" value="<?php echo (int) $imm_unique['id']; ?>">
                    <div class="form-text">
                        Seul immeuble enregistré pour l'instant.
                        <a href="<?php echo esc_url( Gerance_Frontend::url( 'immeubles', 'nouveau' ) ); ?>">
                            Créer un autre immeuble
                        </a>.
                    </div>
                <?php else : ?>
                    <select name="immeuble_id" required
                            class="<?php echo esc_attr( Gerance_Form::field_class( $errors, 'immeuble_id', 'form-select' ) ); ?>">
                        <option value="">— Sélectionner un immeuble —</option>
                        <?php foreach ( $immeubles_disponibles as $im ) : ?>
                            <option value="<?php echo (int) $im['id']; ?>"
                                    <?php echo Gerance_Form::selected( $im['id'], $bien['immeuble_id'] ); ?>>
                                <?php echo esc_html( $im['nom'] ); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>
                <?php Gerance_Form::field_error( $errors, 'immeuble_id' ); ?>
            </div>
            <div class="col-md-3">
                <label class="form-label">N° interne</label>
                <input type="text" name="n_interne" maxlength="50"
                       value="<?php echo Gerance_Form::val( $bien['n_interne'] ); ?>"
                       class="form-control" placeholder="Ex : A, B, RDC-1...">
            </div>
            <div class="col-md-3">
                <label class="form-label">Type</label>
                <select name="type" class="form-select">
                    <?php foreach ( $types_bien as $val => $lab ) : ?>
                        <option value="<?php echo esc_attr( $val ); ?>"
                                <?php echo Gerance_Form::selected( $val, $bien['type'] ); ?>>
                            <?php echo esc_html( $lab ); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12">
                <label class="form-label">Désignation <span class="text-danger">*</span></label>
                <input type="text" name="designation" required maxlength="255"
                       value="<?php echo Gerance_Form::val( $bien['designation'] ); ?>"
                       class="<?php echo esc_attr( Gerance_Form::field_class( $errors, 'designation' ) ); ?>"
                       placeholder="Ex : Appartement 3 pièces 2e étage Est">
                <?php Gerance_Form::field_error( $errors, 'designation' ); ?>
            </div>
        </div>
    </div>

    <div class="gerance-section">
        <h2>Caractéristiques</h2>
        <div class="row g-3">
            <div class="col-md-3">
                <label class="form-label">Étage</label>
                <input type="text" name="etage" maxlength="20"
                       value="<?php echo Gerance_Form::val( $bien['etage'] ); ?>"
                       class="form-control" placeholder="2e">
            </div>
            <div class="col-md-3">
                <label class="form-label">Surface (m²)</label>
                <input type="text" name="surface_m2" inputmode="decimal"
                       value="<?php echo Gerance_Form::val( $bien['surface_m2'] ); ?>"
                       class="<?php echo esc_attr( Gerance_Form::field_class( $errors, 'surface_m2' ) ); ?>">
                <?php Gerance_Form::field_error( $errors, 'surface_m2' ); ?>
            </div>
            <div class="col-md-3">
                <label class="form-label">Nb pièces</label>
                <input type="text" name="nb_pieces" inputmode="decimal"
                       value="<?php echo Gerance_Form::val( $bien['nb_pieces'] ); ?>"
                       class="<?php echo esc_attr( Gerance_Form::field_class( $errors, 'nb_pieces' ) ); ?>"
                       placeholder="3.5">
                <?php Gerance_Form::field_error( $errors, 'nb_pieces' ); ?>
            </div>
            <div class="col-md-3 d-flex align-items-end">
                <div class="form-check">
                    <input type="checkbox" name="est_residence_proprietaire" value="1" id="est_res"
                           class="form-check-input"<?php echo Gerance_Form::checked( 1, $bien['est_residence_proprietaire'] ); ?>>
                    <label for="est_res" class="form-check-label">Résidence propriétaire</label>
                </div>
            </div>
        </div>
    </div>

    <div class="gerance-section">
        <h2>Notes</h2>
        <textarea name="notes" rows="3" class="form-control"><?php echo Gerance_Form::ta( $bien['notes'] ); ?></textarea>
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
        <?php if ( $peut_supprimer ) : ?>
            <p>Aucune dépendance détectée. La suppression est définitive.</p>
            <form method="post"
                  action="<?php echo esc_url( Gerance_Frontend::url( 'biens', 'supprimer', $id ) ); ?>"
                  style="display:inline">
                <?php Gerance_Form::nonce_field( 'delete_bien_' . $id ); ?>
                <button type="submit" class="btn btn-outline-danger"
                        data-confirm="Supprimer définitivement ce bien ?">
                    <i class="bi bi-trash"></i> Supprimer ce bien
                </button>
            </form>
        <?php else : ?>
            <p class="text-muted">
                Suppression bloquée :
                <?php $deps = array();
                if ( $nb_baux > 0 ) $deps[] = '<strong>' . $nb_baux . '</strong> bail/baux';
                if ( $nb_factures > 0 ) $deps[] = '<strong>' . $nb_factures . '</strong> facture(s)';
                if ( $nb_lignes_cles > 0 ) $deps[] = '<strong>' . $nb_lignes_cles . '</strong> ligne(s) de clé de répartition';
                echo wp_kses_post( implode( ', ', $deps ) );
                ?> lié(e)(s).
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

$immeubles = Gerance_DB::get_rows( 'immeubles', array(), 'nom ASC' );
$filtre_immeuble = isset( $_GET['immeuble_id'] ) ? (int) $_GET['immeuble_id'] : 0;

if ( $filtre_immeuble ) {
    $biens = Gerance_DB::get_biens( $filtre_immeuble );
} else {
    $biens = Gerance_DB::get_rows( 'biens', array(), 'immeuble_id ASC, n_interne ASC' );
}

// Index pour affichage rapide nom d'immeuble
$idx_immeubles = array();
foreach ( $immeubles as $im ) {
    $idx_immeubles[ (int) $im['id'] ] = $im['nom'];
}
?>

<div class="gerance-header">
    <h1>Biens</h1>
    <p class="gerance-subtitle">Lots de l'ensemble des immeubles.</p>
</div>

<div class="gerance-toolbar">
    <a href="<?php echo esc_url( Gerance_Frontend::url( 'biens', 'nouveau' ) ); ?>" class="btn btn-primary">
        <i class="bi bi-plus-lg"></i> Nouveau bien
    </a>

    <?php if ( count( $immeubles ) >= 1 ) : ?>
        <form method="get" action="<?php echo esc_url( $base_url ); ?>" class="gerance-toolbar-filter">
            <label class="me-2 small text-muted">Filtrer par immeuble :</label>
            <select name="immeuble_id" class="form-select form-select-sm" style="max-width: 280px;" onchange="this.form.submit()">
                <option value="0">— Tous les immeubles —</option>
                <?php foreach ( $immeubles as $im ) : ?>
                    <option value="<?php echo (int) $im['id']; ?>"
                            <?php echo Gerance_Form::selected( $im['id'], $filtre_immeuble ); ?>>
                        <?php echo esc_html( $im['nom'] ); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <?php if ( $filtre_immeuble ) : ?>
                <a href="<?php echo esc_url( $base_url ); ?>" class="btn btn-sm btn-link ms-1" title="Réinitialiser le filtre">×</a>
            <?php endif; ?>
        </form>
    <?php endif; ?>
</div>

<div class="gerance-section">
    <?php if ( empty( $biens ) ) : ?>
        <p class="text-muted mb-0">Aucun bien. <a href="<?php echo esc_url( Gerance_Frontend::url( 'biens', 'nouveau' ) ); ?>">Créer un bien</a>.</p>
    <?php else : ?>
        <table class="gerance-table">
            <thead>
                <tr>
                    <th>N°</th>
                    <th>Désignation</th>
                    <th>Type</th>
                    <th>Étage</th>
                    <th class="text-end">Surface</th>
                    <th class="text-end">Pièces</th>
                    <?php if ( ! $filtre_immeuble && count( $immeubles ) > 1 ) : ?>
                        <th>Immeuble</th>
                    <?php endif; ?>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ( $biens as $b ) :
                    $url_edit = Gerance_Frontend::url( 'biens', 'modifier', $b['id'] );
                ?>
                    <tr>
                        <td><code><?php echo esc_html( $b['n_interne'] ); ?></code></td>
                        <td><a href="<?php echo esc_url( $url_edit ); ?>"><?php echo esc_html( $b['designation'] ); ?></a>
                            <?php if ( (int) $b['est_residence_proprietaire'] === 1 ) : ?>
                                <span class="badge bg-info ms-2">Résidence propriétaire</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php echo esc_html( isset( $types_bien[ $b['type'] ] ) ? $types_bien[ $b['type'] ] : $b['type'] ); ?>
                        </td>
                        <td><?php echo esc_html( $b['etage'] ); ?></td>
                        <td class="text-end">
                            <?php echo $b['surface_m2'] !== null ? esc_html( rtrim( rtrim( number_format( (float) $b['surface_m2'], 2, '.', "'" ), '0' ), '.' ) . ' m²' ) : '—'; ?>
                        </td>
                        <td class="text-end">
                            <?php echo $b['nb_pieces'] !== null ? esc_html( rtrim( rtrim( number_format( (float) $b['nb_pieces'], 1, '.', '' ), '0' ), '.' ) ) : '—'; ?>
                        </td>
                        <?php if ( ! $filtre_immeuble && count( $immeubles ) > 1 ) : ?>
                            <td class="small text-muted"><?php echo esc_html( $idx_immeubles[ (int) $b['immeuble_id'] ] ?? '—' ); ?></td>
                        <?php endif; ?>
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
