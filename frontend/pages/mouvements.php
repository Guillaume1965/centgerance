<?php
/**
 * Page Mouvements de gestion - écritures libres hors loyer et hors facture.
 *
 * Produits/charges divers (recovery assurance, remboursement fournisseur,
 * frais divers) et mouvements de trésorerie propriétaire (prélèvements, apports),
 * rattachés à un immeuble ou transversaux. Alimentent le compte de gestion.
 *
 * Actions :
 *  /gerance/mouvements/                  → liste filtrable
 *  /gerance/mouvements/nouveau/          → formulaire création
 *  /gerance/mouvements/modifier/{id}/    → formulaire édition
 *  /gerance/mouvements/supprimer/{id}/   → POST suppression
 *
 * @package Gerance
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$action   = Gerance_Frontend::current_action();
$id       = Gerance_Frontend::current_id();
$base_url = Gerance_Frontend::url( 'mouvements' );

$types_mvt = Gerance_DB::types_mouvement();

$modes_mvt = array(
    'virement'     => 'Virement',
    'chq'          => 'Chèque',
    'cash'         => 'Espèces',
    'lsv'          => 'LSV / e-bill',
    'compensation' => 'Compensation',
    'autre'        => 'Autre',
);
$statuts_mvt = array(
    'valide'     => 'Validé',
    'a_verifier' => 'À vérifier',
    'annule'     => 'Annulé',
);

// ============================================================
// Traitement POST
// ============================================================
if ( Gerance_Form::is_post() ) {

    // Suppression
    if ( $action === 'supprimer' && $id ) {
        Gerance_Form::verify_nonce( 'delete_mvt_' . $id, $base_url );
        Gerance_DB::delete( 'mouvements', $id );
        Gerance_Flash::success( 'Mouvement supprimé.' );
        wp_safe_redirect( $base_url );
        exit;
    }

    // Création / édition
    if ( in_array( $action, array( 'nouveau', 'modifier' ), true ) ) {
        $nonce_action = $action === 'nouveau' ? 'save_mvt_new' : 'save_mvt_' . $id;
        Gerance_Form::verify_nonce( $nonce_action, $base_url );

        $data = array(
            'immeuble_id'   => Gerance_Form::post_int( 'immeuble_id' ),
            'date_ecriture' => Gerance_Form::post_date( 'date_ecriture' ),
            'type'          => Gerance_Form::post( 'type', 'produit' ),
            'libelle'       => Gerance_Form::post( 'libelle' ),
            'montant'       => Gerance_Form::to_decimal( Gerance_Form::post( 'montant' ), 0 ),
            'mode'          => Gerance_Form::post( 'mode', 'virement' ),
            'reference'     => Gerance_Form::post( 'reference' ),
            'note'          => Gerance_Form::post_textarea( 'note' ),
            'statut'        => Gerance_Form::post( 'statut', 'valide' ),
        );
        if ( empty( $data['immeuble_id'] ) ) $data['immeuble_id'] = null;
        $data['montant'] = $data['montant'] === null ? 0 : abs( (float) $data['montant'] );
        if ( ! in_array( $data['mode'], array_keys( $modes_mvt ), true ) ) $data['mode'] = 'virement';

        $errors = Gerance_Validator::mouvement( $data );

        if ( empty( $errors ) ) {
            if ( $action === 'nouveau' ) {
                $new_id = Gerance_DB::insert( 'mouvements', $data );
                Gerance_Flash::success( 'Mouvement enregistré.' );
                wp_safe_redirect( Gerance_Frontend::url( 'mouvements', 'modifier', $new_id ) );
            } else {
                Gerance_DB::update( 'mouvements', $id, $data );
                Gerance_Flash::success( 'Mouvement mis à jour.' );
                wp_safe_redirect( Gerance_Frontend::url( 'mouvements', 'modifier', $id ) );
            }
            exit;
        }
    }
}

// ============================================================
// Dispatch affichage : formulaire
// ============================================================
if ( $action === 'nouveau' || ( $action === 'modifier' && $id ) ) {
    $is_new = ( $action === 'nouveau' );

    if ( $is_new ) {
        $entity = array(
            'immeuble_id'   => isset( $_GET['immeuble'] ) ? absint( $_GET['immeuble'] ) : 0,
            'date_ecriture' => date( 'Y-m-d' ),
            'type'          => isset( $_GET['type'] ) && isset( $types_mvt[ $_GET['type'] ] ) ? sanitize_key( $_GET['type'] ) : 'produit',
            'libelle'       => '',
            'montant'       => '',
            'mode'          => 'virement',
            'reference'     => '',
            'note'          => '',
            'statut'        => 'valide',
        );
    } else {
        $entity = Gerance_DB::get_row( 'mouvements', $id );
        if ( ! $entity ) {
            Gerance_Flash::error( 'Mouvement introuvable.' );
            wp_safe_redirect( $base_url );
            exit;
        }
    }
    if ( isset( $data ) && is_array( $data ) ) {
        $entity = array_merge( $entity, $data );
    }
    $errors    = isset( $errors ) ? $errors : array();
    $immeubles = Gerance_DB::get_immeubles();
    ?>

    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="mb-0"><?php echo $is_new ? 'Nouveau mouvement de gestion' : 'Modifier le mouvement'; ?></h2>
        <a href="<?php echo esc_url( $base_url ); ?>" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> Retour
        </a>
    </div>

    <div class="alert alert-info">
        Écriture libre hors loyer et hors facture fournisseur. <strong>Produit</strong> et
        <strong>charge diverse</strong> impactent le résultat du compte de gestion ; un
        <strong>prélèvement</strong> ou un <strong>apport</strong> propriétaire n'affecte que la
        trésorerie (neutre au résultat). Le montant se saisit toujours en positif.
    </div>

    <form method="post" action="<?php echo esc_url( Gerance_Frontend::url( 'mouvements', $action, $is_new ? null : $id ) ); ?>">
        <?php Gerance_Form::nonce_field( $is_new ? 'save_mvt_new' : 'save_mvt_' . $id ); ?>

        <div class="card">
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Type d'écriture <span class="text-danger">*</span></label>
                        <select name="type" class="form-select <?php echo Gerance_Form::field_class( $errors, 'type', '' ); ?>">
                            <?php foreach ( $types_mvt as $val => $meta ) :
                                $sens = $meta['sens'] === 'entree' ? 'entrée (+)' : 'sortie (−)';
                                $res  = $meta['resultat'] ? 'impacte le résultat' : 'trésorerie, neutre au résultat';
                            ?>
                                <option value="<?php echo esc_attr( $val ); ?>" <?php echo Gerance_Form::selected( $val, $entity['type'] ); ?>>
                                    <?php echo esc_html( $meta['label'] . ' — ' . $sens . ', ' . $res ); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php Gerance_Form::field_error( $errors, 'type' ); ?>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Immeuble</label>
                        <select name="immeuble_id" class="form-select">
                            <option value="">— Transversal (aucun immeuble) —</option>
                            <?php foreach ( $immeubles as $im ) : ?>
                                <option value="<?php echo (int) $im['id']; ?>" <?php echo Gerance_Form::selected( $im['id'], $entity['immeuble_id'] ); ?>>
                                    <?php echo esc_html( $im['nom'] ); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Montant (CHF) <span class="text-danger">*</span></label>
                        <input type="text" inputmode="decimal" name="montant"
                               value="<?php echo Gerance_Form::val( $entity['montant'] ); ?>"
                               class="form-control text-end <?php echo Gerance_Form::field_class( $errors, 'montant', '' ); ?>"
                               placeholder="0.00">
                        <?php Gerance_Form::field_error( $errors, 'montant' ); ?>
                        <small class="text-muted">Toujours positif.</small>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Date d'écriture <span class="text-danger">*</span></label>
                        <input type="date" name="date_ecriture"
                               value="<?php echo Gerance_Form::val( $entity['date_ecriture'] ); ?>"
                               class="form-control <?php echo Gerance_Form::field_class( $errors, 'date_ecriture', '' ); ?>">
                        <?php Gerance_Form::field_error( $errors, 'date_ecriture' ); ?>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Statut</label>
                        <select name="statut" class="form-select">
                            <?php foreach ( $statuts_mvt as $val => $lab ) : ?>
                                <option value="<?php echo esc_attr( $val ); ?>" <?php echo Gerance_Form::selected( $val, $entity['statut'] ); ?>>
                                    <?php echo esc_html( $lab ); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-12">
                        <label class="form-label">Libellé <span class="text-danger">*</span></label>
                        <input type="text" name="libelle" maxlength="255"
                               value="<?php echo Gerance_Form::val( $entity['libelle'] ); ?>"
                               class="form-control <?php echo Gerance_Form::field_class( $errors, 'libelle', '' ); ?>"
                               placeholder="Ex. : recovery sinistre AXA, prélèvement propriétaire, remboursement Viteos...">
                        <?php Gerance_Form::field_error( $errors, 'libelle' ); ?>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Mode</label>
                        <select name="mode" class="form-select">
                            <?php foreach ( $modes_mvt as $val => $lab ) : ?>
                                <option value="<?php echo esc_attr( $val ); ?>" <?php echo Gerance_Form::selected( $val, $entity['mode'] ); ?>>
                                    <?php echo esc_html( $lab ); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Référence</label>
                        <input type="text" name="reference" maxlength="100"
                               value="<?php echo Gerance_Form::val( $entity['reference'] ); ?>"
                               class="form-control" placeholder="N° de transaction, dossier sinistre...">
                    </div>

                    <div class="col-12">
                        <label class="form-label">Note</label>
                        <textarea name="note" rows="2" class="form-control"><?php echo Gerance_Form::ta( $entity['note'] ); ?></textarea>
                    </div>
                </div>
            </div>
        </div>

        <div class="gerance-form-actions mt-3">
            <button type="submit" class="btn btn-primary">
                <i class="bi bi-check-lg"></i> Enregistrer
            </button>
            <a href="<?php echo esc_url( $base_url ); ?>" class="btn btn-outline-secondary">Annuler</a>
            <?php if ( ! $is_new ) : ?>
                <form method="post" action="<?php echo esc_url( Gerance_Frontend::url( 'mouvements', 'supprimer', $id ) ); ?>"
                      class="d-inline"
                      onsubmit="return confirm('Supprimer définitivement ce mouvement ?');">
                    <?php Gerance_Form::nonce_field( 'delete_mvt_' . $id ); ?>
                    <button type="submit" class="btn btn-outline-danger ms-2">
                        <i class="bi bi-trash"></i> Supprimer
                    </button>
                </form>
            <?php endif; ?>
        </div>
    </form>

    <?php
    return;
}

// ============================================================
// Liste
// ============================================================
$f_immeuble = isset( $_GET['immeuble'] ) ? absint( $_GET['immeuble'] ) : 0;
$f_type     = isset( $_GET['type'] ) && isset( $types_mvt[ $_GET['type'] ] ) ? sanitize_key( $_GET['type'] ) : '';
$f_annee    = isset( $_GET['annee'] ) ? absint( $_GET['annee'] ) : 0;

$filtres = array( 'statut' => '' );
if ( $f_immeuble ) $filtres['immeuble_id'] = $f_immeuble;
if ( $f_type )     $filtres['type'] = $f_type;
if ( $f_annee )    $filtres['annee'] = $f_annee;

$mouvements = Gerance_DB::get_mouvements_enrichis( $filtres );
$immeubles  = Gerance_DB::get_immeubles();
$annee_c    = (int) date( 'Y' );
$annees     = range( $annee_c, $annee_c - 4 );

// Totaux affichés (sur la sélection courante)
$tot = array( 'produit' => 0, 'charge' => 0, 'prelevement' => 0, 'apport' => 0 );
foreach ( $mouvements as $m ) {
    if ( $m['statut'] === 'valide' && isset( $tot[ $m['type'] ] ) ) {
        $tot[ $m['type'] ] += (float) $m['montant'];
    }
}
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h2 class="mb-0">Mouvements de gestion</h2>
    <a href="<?php echo esc_url( Gerance_Frontend::url( 'mouvements', 'nouveau' ) ); ?>" class="btn btn-primary">
        <i class="bi bi-plus-lg"></i> Nouveau mouvement
    </a>
</div>

<div class="alert alert-info">
    Écritures libres hors loyer et hors facture fournisseur : produits divers (recovery
    d'assurance, remboursement fournisseur…), charges diverses, et mouvements de trésorerie
    propriétaire (prélèvements et apports). Produits et charges impactent le résultat du compte
    de gestion ; prélèvements et apports sont neutres au résultat.
</div>

<form method="get" action="<?php echo esc_url( $base_url ); ?>" class="card mb-3">
    <div class="card-body">
        <div class="row g-3 align-items-end">
            <div class="col-md-4">
                <label class="form-label mb-1 fw-bold">Immeuble</label>
                <select name="immeuble" class="form-select" onchange="this.form.submit();">
                    <option value="0">— Tous —</option>
                    <?php foreach ( $immeubles as $im ) : ?>
                        <option value="<?php echo (int) $im['id']; ?>" <?php selected( $f_immeuble, (int) $im['id'] ); ?>>
                            <?php echo esc_html( $im['nom'] ); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label mb-1 fw-bold">Type</label>
                <select name="type" class="form-select" onchange="this.form.submit();">
                    <option value="">— Tous —</option>
                    <?php foreach ( $types_mvt as $val => $meta ) : ?>
                        <option value="<?php echo esc_attr( $val ); ?>" <?php selected( $f_type, $val ); ?>>
                            <?php echo esc_html( $meta['label'] ); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label mb-1 fw-bold">Année</label>
                <select name="annee" class="form-select" onchange="this.form.submit();">
                    <option value="0">— Toutes —</option>
                    <?php foreach ( $annees as $a ) : ?>
                        <option value="<?php echo $a; ?>" <?php selected( $f_annee, $a ); ?>><?php echo $a; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
    </div>
</form>

<div class="row g-2 mb-3">
    <div class="col-6 col-md-3">
        <div class="card text-center"><div class="card-body py-2">
            <div class="text-muted small">Produits divers</div>
            <div class="fw-bold text-success">+<?php echo number_format( $tot['produit'], 2, ',', "\xc2\xa0" ); ?></div>
        </div></div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card text-center"><div class="card-body py-2">
            <div class="text-muted small">Charges diverses</div>
            <div class="fw-bold text-danger">−<?php echo number_format( $tot['charge'], 2, ',', "\xc2\xa0" ); ?></div>
        </div></div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card text-center"><div class="card-body py-2">
            <div class="text-muted small">Prélèvements</div>
            <div class="fw-bold text-danger">−<?php echo number_format( $tot['prelevement'], 2, ',', "\xc2\xa0" ); ?></div>
        </div></div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card text-center"><div class="card-body py-2">
            <div class="text-muted small">Apports</div>
            <div class="fw-bold text-success">+<?php echo number_format( $tot['apport'], 2, ',', "\xc2\xa0" ); ?></div>
        </div></div>
    </div>
</div>

<?php if ( empty( $mouvements ) ) : ?>
    <div class="alert alert-info">
        Aucun mouvement enregistré<?php echo ( $f_immeuble || $f_type || $f_annee ) ? ' pour ces filtres' : ''; ?>.
    </div>
<?php else : ?>
    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Immeuble</th>
                        <th>Type</th>
                        <th>Libellé</th>
                        <th class="text-end">Montant</th>
                        <th>Mode</th>
                        <th>Statut</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ( $mouvements as $m ) :
                        $meta = $types_mvt[ $m['type'] ] ?? array( 'label' => $m['type'], 'sens' => 'entree', 'resultat' => true );
                        $signe = $meta['sens'] === 'entree' ? '+' : '−';
                        $mt_cls = $meta['sens'] === 'entree' ? 'text-success' : 'text-danger';
                        $type_badge = in_array( $m['type'], array( 'produit', 'apport' ), true ) ? 'bg-success-subtle text-success-emphasis' : 'bg-danger-subtle text-danger-emphasis';
                        $st_cls = $m['statut'] === 'valide' ? 'bg-success' : ( $m['statut'] === 'annule' ? 'bg-secondary' : 'bg-warning text-dark' );
                    ?>
                        <tr class="<?php echo $m['statut'] === 'annule' ? 'opacity-50' : ''; ?>">
                            <td><?php echo esc_html( mysql2date( 'd.m.Y', $m['date_ecriture'] ) ); ?></td>
                            <td><?php echo esc_html( $m['immeuble_nom'] ?: '—' ); ?></td>
                            <td><span class="badge <?php echo $type_badge; ?> border"><?php echo esc_html( $meta['label'] ); ?></span></td>
                            <td>
                                <?php echo esc_html( $m['libelle'] ); ?>
                                <?php if ( ! $meta['resultat'] ) : ?>
                                    <span class="badge bg-light text-dark border ms-1" title="N'affecte que la trésorerie">trésorerie</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end fw-bold <?php echo $mt_cls; ?>">
                                <?php echo $signe . number_format( (float) $m['montant'], 2, ',', "\xc2\xa0" ); ?>
                            </td>
                            <td><?php echo esc_html( $modes_mvt[ $m['mode'] ] ?? $m['mode'] ); ?></td>
                            <td><span class="badge <?php echo $st_cls; ?>"><?php echo esc_html( $statuts_mvt[ $m['statut'] ] ?? $m['statut'] ); ?></span></td>
                            <td class="text-end">
                                <a href="<?php echo esc_url( Gerance_Frontend::url( 'mouvements', 'modifier', $m['id'] ) ); ?>"
                                   class="btn btn-sm btn-outline-primary">
                                    <i class="bi bi-pencil"></i>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>
