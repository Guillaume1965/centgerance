<?php
/**
 * Page Décomptes annuels.
 *
 * Actions :
 *  /gerance/decomptes/                  → liste
 *  /gerance/decomptes/nouveau/          → formulaire création
 *  /gerance/decomptes/modifier/{id}/    → affichage du décompte calculé
 *  /gerance/decomptes/recalculer/{id}/  → POST recalcul
 *  /gerance/decomptes/supprimer/{id}/   → POST suppression
 *
 * @package Gerance
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$action = Gerance_Frontend::current_action();
$id = Gerance_Frontend::current_id();
$base_url = Gerance_Frontend::url( 'decomptes' );

$statuts_decompte = array(
    'brouillon' => 'Brouillon',
    'definitif' => 'Définitif',
    'envoye'    => 'Envoyé',
);

// ============================================================
// Action : PDF/HTML imprimable du décompte d'un bail
// ============================================================

if ( $action === 'pdf' && $id ) {
    $decompte = Gerance_DB::get_decompte_enrichi( $id );
    if ( ! $decompte ) {
        Gerance_Flash::error( 'Décompte introuvable.' );
        wp_safe_redirect( $base_url );
        exit;
    }
    $bail_id = isset( $_GET['bail'] ) ? absint( $_GET['bail'] ) : 0;
    if ( ! $bail_id ) {
        Gerance_Flash::error( 'Bail non spécifié.' );
        wp_safe_redirect( Gerance_Frontend::url( 'decomptes', 'modifier', $id ) );
        exit;
    }
    $include_qr = isset( $_GET['qr'] ) && $_GET['qr'] === '1';

    // Recalculer le décompte pour avoir toutes les données
    $result = Gerance_Decompte_Engine::compute( $decompte['immeuble_id'], $decompte['date_debut'], $decompte['date_fin'] );
    if ( isset( $result['error'] ) ) {
        Gerance_Flash::error( 'Erreur calcul : ' . $result['error'] );
        wp_safe_redirect( $base_url );
        exit;
    }

    // Trouver le bail dans les résultats
    $bail_data = null;
    $bien_data = null;
    foreach ( $result['biens'] as $bid => $bdata ) {
        foreach ( $bdata['baux'] as $b ) {
            if ( (int) $b['bail']['id'] === $bail_id ) {
                $bail_data = $b;
                $bien_data = $bdata;
                break 2;
            }
        }
    }
    if ( ! $bail_data ) {
        Gerance_Flash::error( 'Bail introuvable dans ce décompte.' );
        wp_safe_redirect( Gerance_Frontend::url( 'decomptes', 'modifier', $id ) );
        exit;
    }

    // Compléter l'adresse débiteur si manquante (cas locataire en place)
    $debiteur = $bail_data['personne'];
    if ( $debiteur && empty( $debiteur['adresse'] ) ) {
        $debiteur['adresse'] = $decompte['immeuble_adresse'] ?? '';
        $debiteur['code_postal'] = $decompte['immeuble_code_postal'] ?? '';
        $debiteur['ville'] = $decompte['immeuble_ville'] ?? '';
        $debiteur['pays'] = 'CH';
        $bail_data['personne'] = $debiteur;
    }

    while ( ob_get_level() > 0 ) { ob_end_clean(); }
    echo Gerance_QR_Bill::render_decompte_bail_html( array(
        'decompte'        => $decompte,
        'bail_data'       => $bail_data,
        'bien_data'       => $bien_data,
        'creancier'       => Gerance_Settings::all(),
        'immeuble'        => array(
            'nom'         => $decompte['immeuble_nom'],
            'adresse'     => $decompte['immeuble_adresse'],
            'code_postal' => $decompte['immeuble_code_postal'],
            'ville'       => $decompte['immeuble_ville'],
        ),
        'include_qr_bill' => $include_qr,
    ) );
    exit;
}

// ============================================================
// Traitement POST
// ============================================================

if ( Gerance_Form::is_post() ) {

    // -- Suppression ---------------------------------------
    if ( $action === 'supprimer' && $id ) {
        Gerance_Form::verify_nonce( 'delete_decompte_' . $id, $base_url );
        $d = Gerance_DB::get_row( 'decomptes', $id );
        if ( ! $d ) {
            Gerance_Flash::error( 'Décompte introuvable.' );
            wp_safe_redirect( $base_url );
            exit;
        }
        Gerance_DB::delete_decompte_with_lignes( $id );
        Gerance_Flash::success( 'Décompte supprimé.' );
        wp_safe_redirect( $base_url );
        exit;
    }

    // -- Recalcul ------------------------------------------
    if ( $action === 'recalculer' && $id ) {
        Gerance_Form::verify_nonce( 'recalc_decompte_' . $id, $base_url );
        $d = Gerance_DB::get_row( 'decomptes', $id );
        if ( ! $d ) {
            Gerance_Flash::error( 'Décompte introuvable.' );
            wp_safe_redirect( $base_url );
            exit;
        }
        $result = Gerance_Decompte_Engine::compute( $d['immeuble_id'], $d['date_debut'], $d['date_fin'] );
        if ( isset( $result['error'] ) ) {
            Gerance_Flash::error( 'Erreur calcul : ' . $result['error'] );
            wp_safe_redirect( $base_url );
            exit;
        }
        $lignes = Gerance_Decompte_Engine::compute_to_lignes( $result );
        Gerance_DB::replace_lignes_decompte( $id, $lignes );
        Gerance_DB::update( 'decomptes', $id, array(
            'date_generation'         => current_time( 'mysql' ),
            'total_charges_periode'   => $result['totaux']['total_factures_ttc'],
            'total_recuperable'       => $result['totaux']['total_recuperable'],
        ) );
        Gerance_Flash::success( 'Décompte recalculé. ' . count( $lignes ) . ' ligne(s) générée(s).' );
        wp_safe_redirect( Gerance_Frontend::url( 'decomptes', 'modifier', $id ) );
        exit;
    }

    // -- Création ------------------------------------------
    if ( $action === 'nouveau' ) {
        Gerance_Form::verify_nonce( 'save_decompte_new', $base_url );
        $data = array(
            'immeuble_id' => Gerance_Form::post_int( 'immeuble_id' ),
            'date_debut'  => Gerance_Form::post_date( 'date_debut' ),
            'date_fin'    => Gerance_Form::post_date( 'date_fin' ),
            'statut'      => 'brouillon',
            'notes'       => Gerance_Form::post_textarea( 'notes' ),
        );
        $errors = Gerance_Validator::decompte( $data );

        if ( empty( $errors ) ) {
            $new_id = Gerance_DB::insert( 'decomptes', $data );
            // Calcul immédiat
            $result = Gerance_Decompte_Engine::compute( $data['immeuble_id'], $data['date_debut'], $data['date_fin'] );
            if ( ! isset( $result['error'] ) ) {
                $lignes = Gerance_Decompte_Engine::compute_to_lignes( $result );
                Gerance_DB::replace_lignes_decompte( $new_id, $lignes );
                Gerance_DB::update( 'decomptes', $new_id, array(
                    'date_generation'       => current_time( 'mysql' ),
                    'total_charges_periode' => $result['totaux']['total_factures_ttc'],
                    'total_recuperable'     => $result['totaux']['total_recuperable'],
                ) );
            }
            Gerance_Flash::success( 'Décompte créé et calculé.' );
            wp_safe_redirect( Gerance_Frontend::url( 'decomptes', 'modifier', $new_id ) );
            exit;
        }
    }

    // -- Modification statut/notes -------------------------
    if ( $action === 'modifier' && $id ) {
        Gerance_Form::verify_nonce( 'save_decompte_' . $id, $base_url );
        $data = array(
            'statut' => Gerance_Form::post( 'statut', 'brouillon' ),
            'notes'  => Gerance_Form::post_textarea( 'notes' ),
        );
        Gerance_DB::update( 'decomptes', $id, $data );
        Gerance_Flash::success( 'Décompte mis à jour.' );
        wp_safe_redirect( Gerance_Frontend::url( 'decomptes', 'modifier', $id ) );
        exit;
    }
}

// ============================================================
// Affichage : formulaire création
// ============================================================

if ( $action === 'nouveau' ) {
    $immeubles = Gerance_DB::get_rows( 'immeubles', array(), 'nom ASC' );
    $entity = array(
        'immeuble_id' => count( $immeubles ) === 1 ? (int) $immeubles[0]['id'] : 0,
        'date_debut'  => date( 'Y' ) . '-01-01',
        'date_fin'    => date( 'Y' ) . '-12-31',
        'notes'       => '',
    );
    if ( isset( $data ) && is_array( $data ) ) {
        $entity = array_merge( $entity, $data );
    }
    $errors = isset( $errors ) ? $errors : array();
    ?>

    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="mb-0">Nouveau décompte annuel</h2>
        <a href="<?php echo esc_url( $base_url ); ?>" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> Retour
        </a>
    </div>

    <?php if ( ! empty( $errors ) ) : ?>
        <div class="alert alert-danger">Le formulaire contient des erreurs.</div>
    <?php endif; ?>

    <form method="post" action="<?php echo esc_url( Gerance_Frontend::url( 'decomptes', 'nouveau' ) ); ?>" class="gerance-form">
        <?php Gerance_Form::nonce_field( 'save_decompte_new' ); ?>
        <div class="card mb-3">
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Immeuble <span class="text-danger">*</span></label>
                        <select name="immeuble_id" required class="form-select <?php echo Gerance_Form::field_class( $errors, 'immeuble_id', '' ); ?>">
                            <option value="">— Sélectionner —</option>
                            <?php foreach ( $immeubles as $im ) : ?>
                                <option value="<?php echo (int) $im['id']; ?>"
                                    <?php echo Gerance_Form::selected( $im['id'], $entity['immeuble_id'] ); ?>>
                                    <?php echo esc_html( $im['nom'] ); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php Gerance_Form::field_error( $errors, 'immeuble_id' ); ?>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Date de début <span class="text-danger">*</span></label>
                        <input type="date" name="date_debut" required
                               value="<?php echo Gerance_Form::val( $entity['date_debut'] ); ?>"
                               class="form-control <?php echo Gerance_Form::field_class( $errors, 'date_debut', '' ); ?>">
                        <?php Gerance_Form::field_error( $errors, 'date_debut' ); ?>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Date de fin <span class="text-danger">*</span></label>
                        <input type="date" name="date_fin" required
                               value="<?php echo Gerance_Form::val( $entity['date_fin'] ); ?>"
                               class="form-control <?php echo Gerance_Form::field_class( $errors, 'date_fin', '' ); ?>">
                        <?php Gerance_Form::field_error( $errors, 'date_fin' ); ?>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Notes</label>
                        <textarea name="notes" rows="2" class="form-control"
                                  placeholder="Observations sur ce décompte (méthode, événements particuliers...)"><?php echo Gerance_Form::ta( $entity['notes'] ); ?></textarea>
                    </div>
                </div>
                <div class="alert alert-info mt-3 mb-0 small">
                    <strong>Période standard :</strong> exercice civil 01.01 → 31.12.
                    Pour un exercice de chauffe (01.07 → 30.06), adaptez les dates.
                    Le calcul est lancé immédiatement après création et tient compte de l'occupation
                    réelle de chaque locataire (prorata temporis).
                </div>
            </div>
        </div>
        <div class="gerance-form-actions">
            <button type="submit" class="btn btn-primary">
                <i class="bi bi-calculator"></i> Créer et calculer
            </button>
            <a href="<?php echo esc_url( $base_url ); ?>" class="btn btn-outline-secondary">Annuler</a>
        </div>
    </form>

    <?php
    return;
}

// ============================================================
// Affichage : page d'un décompte (calcul détaillé)
// ============================================================

if ( $action === 'modifier' && $id ) {
    $decompte = Gerance_DB::get_decompte_enrichi( $id );
    if ( ! $decompte ) {
        Gerance_Flash::error( 'Décompte introuvable.' );
        wp_safe_redirect( $base_url );
        exit;
    }
    // Recalcul à la volée pour affichage (sans persister)
    $result = Gerance_Decompte_Engine::compute( $decompte['immeuble_id'], $decompte['date_debut'], $decompte['date_fin'] );
    ?>

    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="mb-0">
            Décompte <?php echo esc_html( mysql2date( 'Y', $decompte['date_debut'] ) ); ?> — <?php echo esc_html( $decompte['immeuble_nom'] ); ?>
            <?php
            $cls = $decompte['statut'] === 'definitif' ? 'bg-success' : ( $decompte['statut'] === 'envoye' ? 'bg-info' : 'bg-warning text-dark' );
            ?>
            <span class="badge <?php echo $cls; ?> ms-2 align-middle" style="font-size: 0.5em;">
                <?php echo esc_html( $statuts_decompte[ $decompte['statut'] ] ?? $decompte['statut'] ); ?>
            </span>
        </h2>
        <a href="<?php echo esc_url( $base_url ); ?>" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> Retour à la liste
        </a>
    </div>

    <!-- Bandeau infos + actions -->
    <div class="card mb-3">
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-3">
                    <div class="text-muted small">Période</div>
                    <div class="fw-bold"><?php echo esc_html( mysql2date( 'd.m.Y', $decompte['date_debut'] ) ); ?> → <?php echo esc_html( mysql2date( 'd.m.Y', $decompte['date_fin'] ) ); ?></div>
                    <div class="small text-muted"><?php echo (int) $result['periode']['jours']; ?> jours</div>
                </div>
                <div class="col-md-3">
                    <div class="text-muted small">Total factures TTC</div>
                    <div class="fw-bold"><?php echo number_format( $result['totaux']['total_factures_ttc'], 2, ',', "\xc2\xa0" ); ?> CHF</div>
                    <div class="small text-muted"><?php echo count( $result['factures'] ); ?> facture(s)</div>
                </div>
                <div class="col-md-3">
                    <div class="text-muted small">Charges récupérables</div>
                    <div class="fw-bold"><?php echo number_format( $result['totaux']['total_recuperable'], 2, ',', "\xc2\xa0" ); ?> CHF</div>
                </div>
                <div class="col-md-3">
                    <div class="text-muted small">Solde locataires net</div>
                    <div class="fw-bold <?php echo $result['totaux']['total_solde_locataires'] >= 0 ? 'text-success' : 'text-danger'; ?>">
                        <?php
                        $sld = $result['totaux']['total_solde_locataires'];
                        echo ( $sld >= 0 ? '+' : '' ) . number_format( $sld, 2, ',', "\xc2\xa0" );
                        ?> CHF
                    </div>
                    <div class="small text-muted">
                        Acomptes versés : <?php echo number_format( $result['totaux']['total_acomptes'], 2, ',', "\xc2\xa0" ); ?> CHF
                    </div>
                </div>
            </div>

            <hr>

            <form method="post" action="<?php echo esc_url( Gerance_Frontend::url( 'decomptes', 'recalculer', $id ) ); ?>"
                  class="d-inline-block me-2"
                  onsubmit="return confirm('Recalculer le décompte avec les données actuelles ?');">
                <?php Gerance_Form::nonce_field( 'recalc_decompte_' . $id ); ?>
                <button type="submit" class="btn btn-sm btn-primary">
                    <i class="bi bi-arrow-clockwise"></i> Recalculer
                </button>
            </form>

            <form method="post" action="<?php echo esc_url( Gerance_Frontend::url( 'decomptes', 'modifier', $id ) ); ?>"
                  class="d-inline-flex gap-2 align-items-center">
                <?php Gerance_Form::nonce_field( 'save_decompte_' . $id ); ?>
                <select name="statut" class="form-select form-select-sm" style="width:auto;">
                    <?php foreach ( $statuts_decompte as $val => $lab ) : ?>
                        <option value="<?php echo esc_attr( $val ); ?>"
                            <?php echo Gerance_Form::selected( $val, $decompte['statut'] ); ?>>
                            <?php echo esc_html( $lab ); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-sm btn-outline-secondary">Changer statut</button>
            </form>

            <button type="button" class="btn btn-sm btn-outline-danger float-end"
                    onclick="document.getElementById('delete-decompte-form').submit();">
                <i class="bi bi-trash"></i> Supprimer
            </button>
            <form id="delete-decompte-form" method="post"
                  action="<?php echo esc_url( Gerance_Frontend::url( 'decomptes', 'supprimer', $id ) ); ?>"
                  style="display:none;"
                  onsubmit="return confirm('Supprimer définitivement ce décompte ?');">
                <?php Gerance_Form::nonce_field( 'delete_decompte_' . $id ); ?>
            </form>
        </div>
    </div>

    <?php if ( empty( $result['factures'] ) ) : ?>
        <div class="alert alert-warning">
            <strong>Aucune facture récupérable trouvée pour cette période.</strong>
            Vérifiez que les factures fournisseurs sont bien saisies avec des imputations <em>récupérables</em>
            et un statut « Payée » ou « Partielle ».
        </div>
    <?php else : ?>

    <!-- ============================================================ -->
    <!-- Synthèse par bien                                            -->
    <!-- ============================================================ -->
    <div class="card mb-3">
        <div class="card-header"><strong><i class="bi bi-building"></i> Synthèse par bien</strong></div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead>
                    <tr>
                        <th>Bien</th>
                        <th>Locataire</th>
                        <th class="text-end">Jours</th>
                        <th class="text-end">Prorata</th>
                        <th class="text-end">Charges totales bien</th>
                        <th class="text-end">Part locataire</th>
                        <th class="text-end">Acomptes versés</th>
                        <th class="text-end">Solde</th>
                        <th class="text-end" style="width:90px;">PDF</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ( $result['biens'] as $bid => $bdata ) :
                        $rowspan = max( 1, count( $bdata['baux'] ) );
                        if ( empty( $bdata['baux'] ) ) :
                    ?>
                        <tr>
                            <td>
                                <strong><?php echo esc_html( $bdata['bien']['designation'] ); ?></strong>
                                <?php if ( ! empty( $bdata['bien']['n_interne'] ) ) : ?>
                                    <div class="text-muted small"><?php echo esc_html( $bdata['bien']['n_interne'] ); ?></div>
                                <?php endif; ?>
                            </td>
                            <td colspan="6" class="text-muted">
                                <em>Aucun locataire sur la période</em>
                                <?php if ( $bdata['total_charges'] > 0 ) : ?>
                                    — charges <?php echo number_format( $bdata['total_charges'], 2, ',', "\xc2\xa0" ); ?> CHF à la charge du propriétaire
                                <?php endif; ?>
                            </td>
                            <td class="text-end text-muted">—</td>
                            <td class="text-end">—</td>
                        </tr>
                    <?php else :
                            $first = true;
                            foreach ( $bdata['baux'] as $b ) :
                                $nom_loc = trim( ( $b['personne']['prenom'] ?? '' ) . ' ' . ( $b['personne']['nom'] ?? '' ) );
                                $solde_cls = $b['solde'] > 0 ? 'text-danger fw-bold' : ( $b['solde'] < 0 ? 'text-success fw-bold' : '' );
                    ?>
                        <tr>
                            <?php if ( $first ) : ?>
                                <td rowspan="<?php echo $rowspan; ?>" style="vertical-align: top;">
                                    <strong><?php echo esc_html( $bdata['bien']['designation'] ); ?></strong>
                                    <?php if ( ! empty( $bdata['bien']['n_interne'] ) ) : ?>
                                        <div class="text-muted small"><?php echo esc_html( $bdata['bien']['n_interne'] ); ?></div>
                                    <?php endif; ?>
                                    <div class="small mt-1">
                                        Total charges : <strong><?php echo number_format( $bdata['total_charges'], 2, ',', "\xc2\xa0" ); ?></strong> CHF
                                    </div>
                                </td>
                            <?php endif; ?>
                            <td>
                                <?php echo esc_html( $nom_loc ?: '—' ); ?>
                                <div class="text-muted small">
                                    <?php echo esc_html( mysql2date( 'd.m', $b['periode_bail_debut'] ) ); ?> → <?php echo esc_html( mysql2date( 'd.m.Y', $b['periode_bail_fin'] ) ); ?>
                                </div>
                            </td>
                            <td class="text-end"><?php echo (int) $b['jours_occupation']; ?></td>
                            <td class="text-end"><?php echo number_format( $b['prorata'] * 100, 1, ',', '' ); ?> %</td>
                            <?php if ( $first ) : ?>
                                <td rowspan="<?php echo $rowspan; ?>" class="text-end" style="vertical-align: top;">
                                    <?php echo number_format( $bdata['total_charges'], 2, ',', "\xc2\xa0" ); ?>
                                </td>
                            <?php endif; ?>
                            <td class="text-end fw-bold"><?php echo number_format( $b['part_charges'], 2, ',', "\xc2\xa0" ); ?></td>
                            <td class="text-end"><?php echo number_format( $b['acomptes_verses'], 2, ',', "\xc2\xa0" ); ?></td>
                            <td class="text-end <?php echo $solde_cls; ?>">
                                <?php
                                $signe = $b['solde'] > 0 ? '+' : '';
                                echo $signe . number_format( $b['solde'], 2, ',', "\xc2\xa0" );
                                ?>
                            </td>
                            <td class="text-end">
                                <?php $pdf_url = Gerance_Frontend::url( 'decomptes', 'pdf', $id ) . '?bail=' . (int) $b['bail']['id']; ?>
                                <div class="btn-group btn-group-sm">
                                    <a href="<?php echo esc_url( $pdf_url ); ?>" target="_blank"
                                       class="btn btn-sm btn-outline-primary" title="Décompte locataire (sans QR-bill)">
                                        <i class="bi bi-file-earmark-text"></i>
                                    </a>
                                    <?php if ( $b['solde'] > 0 ) : ?>
                                        <a href="<?php echo esc_url( $pdf_url . '&qr=1' ); ?>" target="_blank"
                                           class="btn btn-sm btn-outline-success" title="Décompte locataire avec QR-bill">
                                            <i class="bi bi-qr-code"></i>
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php
                                $first = false;
                            endforeach;
                        endif;
                    endforeach; ?>
                </tbody>
                <tfoot>
                    <tr class="table-light">
                        <th colspan="4" class="text-end">TOTAUX</th>
                        <th class="text-end"><?php echo number_format( $result['totaux']['total_recuperable'], 2, ',', "\xc2\xa0" ); ?></th>
                        <th class="text-end">—</th>
                        <th class="text-end"><?php echo number_format( $result['totaux']['total_acomptes'], 2, ',', "\xc2\xa0" ); ?></th>
                        <th class="text-end <?php echo $result['totaux']['total_solde_locataires'] >= 0 ? 'text-danger' : 'text-success'; ?>">
                            <?php
                            $tsld = $result['totaux']['total_solde_locataires'];
                            echo ( $tsld >= 0 ? '+' : '' ) . number_format( $tsld, 2, ',', "\xc2\xa0" );
                            ?>
                        </th>
                        <th></th>
                    </tr>
                </tfoot>
            </table>
        </div>
        <div class="card-footer small text-muted">
            <strong>Lecture :</strong> Solde positif = locataire doit un complément. Solde négatif = trop-perçu à rembourser.
            Le prorata est calculé sur la base des jours d'occupation réels du bail dans la période.
        </div>
    </div>

    <!-- ============================================================ -->
    <!-- Détail des factures imputées                                  -->
    <!-- ============================================================ -->
    <div class="card mb-3">
        <div class="card-header"><strong><i class="bi bi-receipt"></i> Détail des charges par bien</strong></div>
        <div class="card-body">
            <?php foreach ( $result['biens'] as $bid => $bdata ) :
                if ( empty( $bdata['details'] ) ) continue; ?>
                <div class="mb-4">
                    <h5 class="border-bottom pb-2">
                        <?php echo esc_html( $bdata['bien']['designation'] ); ?>
                        <small class="text-muted">— <?php echo number_format( $bdata['total_charges'], 2, ',', "\xc2\xa0" ); ?> CHF</small>
                    </h5>
                    <div class="table-responsive">
                        <table class="table table-sm">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Fournisseur</th>
                                    <th>Libellé imputation</th>
                                    <th class="text-end">Facture TTC</th>
                                    <th class="text-end">% impu.</th>
                                    <th>Clé</th>
                                    <th class="text-end">% clé</th>
                                    <th class="text-end">Charge bien</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ( $bdata['details'] as $d ) : ?>
                                    <tr>
                                        <td><?php echo esc_html( mysql2date( 'd.m.Y', $d['date'] ) ); ?></td>
                                        <td><?php echo esc_html( $d['fournisseur'] ); ?>
                                            <?php if ( $d['n_facture'] ) : ?>
                                                <code class="ms-1 small"><?php echo esc_html( $d['n_facture'] ); ?></code>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo esc_html( $d['libelle'] ); ?></td>
                                        <td class="text-end"><?php echo number_format( $d['montant_total'], 2, ',', "\xc2\xa0" ); ?></td>
                                        <td class="text-end"><?php echo number_format( $d['pct_imputation'], 2, ',', '' ); ?>%</td>
                                        <td><?php echo esc_html( $d['cle_nom'] ); ?></td>
                                        <td class="text-end"><?php echo number_format( $d['pct_cle'], 2, ',', '' ); ?>%</td>
                                        <td class="text-end fw-bold"><?php echo number_format( $d['montant_bien'], 2, ',', "\xc2\xa0" ); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <?php endif; ?>

    <div class="alert alert-info small">
        <strong>v0.5.0 — Phase 5 (calcul) :</strong> ce décompte est calculé à la volée à chaque consultation
        pour rester synchronisé avec tes factures et encaissements. Les valeurs persistées en base sont mises à jour
        à chaque clic sur <em>Recalculer</em>.
        Le module de génération PDF par locataire arrivera en v0.5.1.
    </div>

    <?php
    return;
}

// ============================================================
// Liste des décomptes
// ============================================================

$decomptes = Gerance_DB::get_decomptes_enrichis();
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h2 class="mb-0">Décomptes annuels</h2>
    <a href="<?php echo esc_url( Gerance_Frontend::url( 'decomptes', 'nouveau' ) ); ?>" class="btn btn-primary">
        <i class="bi bi-plus-lg"></i> Nouveau décompte
    </a>
</div>

<?php if ( empty( $decomptes ) ) : ?>
    <div class="alert alert-info">
        Aucun décompte enregistré.
        <a href="<?php echo esc_url( Gerance_Frontend::url( 'decomptes', 'nouveau' ) ); ?>">Créer le premier décompte</a>.
    </div>
<?php else : ?>
    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead>
                    <tr>
                        <th>Période</th>
                        <th>Immeuble</th>
                        <th>Statut</th>
                        <th class="text-end">Total facturé TTC</th>
                        <th class="text-end">Récupérable</th>
                        <th>Générée le</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ( $decomptes as $d ) :
                        $cls = $d['statut'] === 'definitif' ? 'bg-success' : ( $d['statut'] === 'envoye' ? 'bg-info' : 'bg-warning text-dark' );
                    ?>
                        <tr>
                            <td>
                                <a href="<?php echo esc_url( Gerance_Frontend::url( 'decomptes', 'modifier', $d['id'] ) ); ?>">
                                    <strong>
                                        <?php echo esc_html( mysql2date( 'd.m.Y', $d['date_debut'] ) ); ?>
                                        → <?php echo esc_html( mysql2date( 'd.m.Y', $d['date_fin'] ) ); ?>
                                    </strong>
                                </a>
                            </td>
                            <td><?php echo esc_html( $d['immeuble_nom'] ); ?></td>
                            <td><span class="badge <?php echo $cls; ?>"><?php echo esc_html( $statuts_decompte[ $d['statut'] ] ?? $d['statut'] ); ?></span></td>
                            <td class="text-end"><?php echo $d['total_charges_periode'] !== null ? number_format( (float) $d['total_charges_periode'], 2, ',', "\xc2\xa0" ) : '—'; ?></td>
                            <td class="text-end"><?php echo $d['total_recuperable'] !== null ? number_format( (float) $d['total_recuperable'], 2, ',', "\xc2\xa0" ) : '—'; ?></td>
                            <td><?php echo $d['date_generation'] ? esc_html( mysql2date( 'd.m.Y H:i', $d['date_generation'] ) ) : '<span class="text-muted">—</span>'; ?></td>
                            <td class="text-end">
                                <a href="<?php echo esc_url( Gerance_Frontend::url( 'decomptes', 'modifier', $d['id'] ) ); ?>"
                                   class="btn btn-sm btn-outline-primary">
                                    <i class="bi bi-eye"></i>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>
