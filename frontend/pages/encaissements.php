<?php
/**
 * Page Encaissements - CRUD complet.
 *
 * Actions :
 *  /gerance/encaissements/                  → liste filtrable
 *  /gerance/encaissements/nouveau/          → formulaire création
 *  /gerance/encaissements/modifier/{id}/    → formulaire édition
 *  /gerance/encaissements/supprimer/{id}/   → POST suppression
 *
 * @package Gerance
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$action = Gerance_Frontend::current_action();
$id = Gerance_Frontend::current_id();
$base_url = Gerance_Frontend::url( 'encaissements' );

$modes_paiement = array(
    'virement'      => 'Virement',
    'chq'           => 'Chèque',
    'cash'          => 'Espèces',
    'lsv'           => 'LSV / e-bill',
    'compensation'  => 'Compensation',
    'autre'         => 'Autre',
);

$statuts_enc = array(
    'valide'     => 'Validé',
    'a_verifier' => 'À vérifier',
    'annule'     => 'Annulé',
);

// ============================================================
// Traitement POST
// ============================================================

if ( Gerance_Form::is_post() ) {

    // -- Suppression ----------------------------------------
    if ( $action === 'supprimer' && $id ) {
        Gerance_Form::verify_nonce( 'delete_enc_' . $id, $base_url );
        $enc = Gerance_DB::get_row( 'encaissements', $id );
        if ( ! $enc ) {
            Gerance_Flash::error( 'Encaissement introuvable.' );
            wp_safe_redirect( $base_url );
            exit;
        }
        Gerance_DB::delete( 'encaissements', $id );
        Gerance_Flash::success( 'Encaissement supprimé.' );
        // Si on venait d'un bail, y retourner
        $back = isset( $_POST['return_to_bail'] ) ? (int) $_POST['return_to_bail'] : 0;
        if ( $back ) {
            wp_safe_redirect( Gerance_Frontend::url( 'baux', 'modifier', $back ) );
        } else {
            wp_safe_redirect( $base_url );
        }
        exit;
    }

    // -- Création / modification ----------------------------
    if ( in_array( $action, array( 'nouveau', 'modifier' ), true ) ) {
        $nonce_action = $action === 'nouveau' ? 'save_enc_new' : 'save_enc_' . $id;
        Gerance_Form::verify_nonce( $nonce_action, $base_url );

        $data = array(
            'bail_id'            => Gerance_Form::post_int( 'bail_id' ),
            'date_ecriture'      => Gerance_Form::post_date( 'date_ecriture' ),
            'date_valeur_banque' => Gerance_Form::post_date( 'date_valeur_banque' ),
            'mois_concerne'      => Gerance_Form::post( 'mois_concerne' ),
            'montant_loyer'      => Gerance_Form::post_decimal( 'montant_loyer' ),
            'montant_acompte'    => Gerance_Form::post_decimal( 'montant_acompte' ),
            'montant_autres'     => Gerance_Form::post_decimal( 'montant_autres' ),
            'mode'               => Gerance_Form::post( 'mode', 'virement' ),
            'reference_bancaire' => Gerance_Form::post( 'reference_bancaire' ),
            'note'               => Gerance_Form::post_textarea( 'note' ),
            'statut'             => Gerance_Form::post( 'statut', 'valide' ),
        );

        // Normalisation des décimaux nuls
        foreach ( array( 'montant_loyer', 'montant_acompte', 'montant_autres' ) as $k ) {
            if ( $data[ $k ] === null || $data[ $k ] === '' ) $data[ $k ] = 0;
        }
        if ( empty( $data['date_valeur_banque'] ) ) $data['date_valeur_banque'] = null;

        $errors = Gerance_Validator::encaissement( $data );

        if ( empty( $errors ) ) {
            if ( $action === 'nouveau' ) {
                $new_id = Gerance_DB::insert( 'encaissements', $data );
                Gerance_Flash::success( 'Encaissement enregistré.' );
                $return_bail = isset( $_POST['return_to_bail'] ) ? (int) $_POST['return_to_bail'] : 0;
                if ( $return_bail ) {
                    wp_safe_redirect( Gerance_Frontend::url( 'baux', 'modifier', $return_bail ) );
                } else {
                    wp_safe_redirect( Gerance_Frontend::url( 'encaissements', 'modifier', $new_id ) );
                }
                exit;
            } else {
                Gerance_DB::update( 'encaissements', $id, $data );
                Gerance_Flash::success( 'Encaissement mis à jour.' );
                wp_safe_redirect( Gerance_Frontend::url( 'encaissements', 'modifier', $id ) );
                exit;
            }
        }
    }
}

// ============================================================
// Dispatch affichage
// ============================================================

if ( $action === 'nouveau' || ( $action === 'modifier' && $id ) ) {
    $is_new = ( $action === 'nouveau' );

    if ( $is_new ) {
        $entity = array(
            'id' => 0,
            'bail_id'            => isset( $_GET['bail_id'] ) ? absint( $_GET['bail_id'] ) : 0,
            'date_ecriture'      => date( 'Y-m-d' ),
            'date_valeur_banque' => '',
            'mois_concerne'      => '',
            'montant_loyer'      => '',
            'montant_acompte'    => '',
            'montant_autres'     => '',
            'mode'               => 'virement',
            'reference_bancaire' => '',
            'note'               => '',
            'statut'             => 'valide',
        );

        // Si on vient d'un bail, pré-remplir les montants attendus
        if ( $entity['bail_id'] ) {
            $bail_pre = Gerance_DB::get_row( 'baux', $entity['bail_id'] );
            if ( $bail_pre ) {
                $entity['montant_loyer'] = $bail_pre['loyer_mensuel_net'];
                $entity['montant_acompte'] = $bail_pre['acompte_mensuel_charges'];
                $entity['mois_concerne'] = date( 'Y-m' );
            }
        }
    } else {
        $entity = Gerance_DB::get_row( 'encaissements', $id );
        if ( ! $entity ) {
            Gerance_Flash::error( 'Encaissement introuvable.' );
            wp_safe_redirect( $base_url );
            exit;
        }
    }

    if ( isset( $data ) && is_array( $data ) ) {
        $entity = array_merge( $entity, $data );
    }
    $errors = isset( $errors ) ? $errors : array();

    // Liste des baux avec libellés
    $baux = Gerance_DB::get_baux_enrichis();

    // Bail de retour si on est arrivé depuis sa fiche
    $return_to_bail = isset( $_GET['bail_id'] ) ? absint( $_GET['bail_id'] ) : 0;

    $nonce_action = $is_new ? 'save_enc_new' : 'save_enc_' . $id;
    $form_url = $is_new
        ? Gerance_Frontend::url( 'encaissements', 'nouveau' )
        : Gerance_Frontend::url( 'encaissements', 'modifier', $id );
    ?>

    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="mb-0"><?php echo $is_new ? 'Nouvel encaissement' : 'Modifier l\'encaissement'; ?></h2>
        <?php if ( $return_to_bail ) : ?>
            <a href="<?php echo esc_url( Gerance_Frontend::url( 'baux', 'modifier', $return_to_bail ) ); ?>"
               class="btn btn-sm btn-outline-secondary">
                <i class="bi bi-arrow-left"></i> Retour au bail
            </a>
        <?php else : ?>
            <a href="<?php echo esc_url( $base_url ); ?>" class="btn btn-sm btn-outline-secondary">
                <i class="bi bi-arrow-left"></i> Retour à la liste
            </a>
        <?php endif; ?>
    </div>

    <?php if ( ! empty( $errors ) ) : ?>
        <div class="alert alert-danger">Le formulaire contient des erreurs. Vérifiez les champs ci-dessous.</div>
    <?php endif; ?>

    <form method="post" action="<?php echo esc_url( $form_url ); ?>" class="gerance-form">
        <?php Gerance_Form::nonce_field( $nonce_action ); ?>
        <?php if ( $return_to_bail ) : ?>
            <input type="hidden" name="return_to_bail" value="<?php echo (int) $return_to_bail; ?>">
        <?php endif; ?>

        <div class="card mb-3">
            <div class="card-header">Bail et date</div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Bail <span class="text-danger">*</span></label>
                        <select name="bail_id" required
                                class="form-select <?php echo Gerance_Form::field_class( $errors, 'bail_id', '' ); ?>">
                            <option value="">— Sélectionner —</option>
                            <?php foreach ( $baux as $b ) :
                                $label = trim( ( $b['personne_nom'] ?? '' ) . ' ' . ( $b['personne_prenom'] ?? '' ) );
                                $label .= ' — ' . ( $b['bien_designation'] ?? '?' );
                                if ( ! empty( $b['bien_n_interne'] ) ) $label .= ' (' . $b['bien_n_interne'] . ')';
                                if ( $b['statut'] !== 'actif' ) $label .= ' [' . $b['statut'] . ']';
                            ?>
                                <option value="<?php echo (int) $b['id']; ?>"
                                    <?php echo Gerance_Form::selected( $b['id'], $entity['bail_id'] ); ?>>
                                    <?php echo esc_html( $label ); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php Gerance_Form::field_error( $errors, 'bail_id' ); ?>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label">Date d'écriture <span class="text-danger">*</span></label>
                        <input type="date" name="date_ecriture" required
                               value="<?php echo Gerance_Form::val( $entity['date_ecriture'] ); ?>"
                               class="form-control <?php echo Gerance_Form::field_class( $errors, 'date_ecriture', '' ); ?>">
                        <?php Gerance_Form::field_error( $errors, 'date_ecriture' ); ?>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label">Date valeur banque</label>
                        <input type="date" name="date_valeur_banque"
                               value="<?php echo Gerance_Form::val( $entity['date_valeur_banque'] ); ?>"
                               class="form-control">
                        <div class="form-text">Si différente de l'écriture.</div>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label">Mois concerné</label>
                        <input type="text" name="mois_concerne" maxlength="7"
                               value="<?php echo Gerance_Form::val( $entity['mois_concerne'] ); ?>"
                               class="form-control <?php echo Gerance_Form::field_class( $errors, 'mois_concerne', '' ); ?>"
                               placeholder="AAAA-MM">
                        <?php Gerance_Form::field_error( $errors, 'mois_concerne' ); ?>
                        <div class="form-text">Format : 2026-07. Sert au rapprochement avec l'échéancier.</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header">Ventilation</div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label">Loyer (CHF)</label>
                        <input type="text" inputmode="decimal" name="montant_loyer"
                               value="<?php echo Gerance_Form::val( $entity['montant_loyer'] ); ?>"
                               class="form-control text-end gerance-enc-amount <?php echo Gerance_Form::field_class( $errors, 'montant_loyer', '' ); ?>"
                               placeholder="0.00">
                        <?php Gerance_Form::field_error( $errors, 'montant_loyer' ); ?>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Acompte charges (CHF)</label>
                        <input type="text" inputmode="decimal" name="montant_acompte"
                               value="<?php echo Gerance_Form::val( $entity['montant_acompte'] ); ?>"
                               class="form-control text-end gerance-enc-amount <?php echo Gerance_Form::field_class( $errors, 'montant_acompte', '' ); ?>"
                               placeholder="0.00">
                        <?php Gerance_Form::field_error( $errors, 'montant_acompte' ); ?>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Autres (CHF)</label>
                        <input type="text" inputmode="decimal" name="montant_autres"
                               value="<?php echo Gerance_Form::val( $entity['montant_autres'] ); ?>"
                               class="form-control text-end gerance-enc-amount <?php echo Gerance_Form::field_class( $errors, 'montant_autres', '' ); ?>"
                               placeholder="0.00">
                        <?php Gerance_Form::field_error( $errors, 'montant_autres' ); ?>
                        <div class="form-text">Arriérés, frais, remboursements.</div>
                    </div>
                    <div class="col-md-3 d-flex flex-column justify-content-end">
                        <div class="border rounded p-2 bg-light text-end">
                            <div class="text-muted small">Total reçu</div>
                            <div class="fw-bold fs-5" id="enc-total">0,00 CHF</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header">Mode et référence</div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label">Mode de paiement</label>
                        <select name="mode" class="form-select">
                            <?php foreach ( $modes_paiement as $val => $lab ) : ?>
                                <option value="<?php echo esc_attr( $val ); ?>"
                                    <?php echo Gerance_Form::selected( $val, $entity['mode'] ); ?>>
                                    <?php echo esc_html( $lab ); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label">Référence bancaire</label>
                        <input type="text" name="reference_bancaire" maxlength="100"
                               value="<?php echo Gerance_Form::val( $entity['reference_bancaire'] ); ?>"
                               class="form-control"
                               placeholder="N° de transaction, libellé virement...">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Statut</label>
                        <select name="statut" class="form-select">
                            <?php foreach ( $statuts_enc as $val => $lab ) : ?>
                                <option value="<?php echo esc_attr( $val ); ?>"
                                    <?php echo Gerance_Form::selected( $val, $entity['statut'] ); ?>>
                                    <?php echo esc_html( $lab ); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Note</label>
                        <textarea name="note" rows="2" class="form-control"><?php echo Gerance_Form::ta( $entity['note'] ); ?></textarea>
                    </div>
                </div>
            </div>
        </div>

        <div class="gerance-form-actions">
            <button type="submit" class="btn btn-primary">
                <i class="bi bi-check-lg"></i> Enregistrer
            </button>
            <?php if ( $return_to_bail ) : ?>
                <a href="<?php echo esc_url( Gerance_Frontend::url( 'baux', 'modifier', $return_to_bail ) ); ?>"
                   class="btn btn-outline-secondary">Annuler</a>
            <?php else : ?>
                <a href="<?php echo esc_url( $base_url ); ?>" class="btn btn-outline-secondary">Annuler</a>
            <?php endif; ?>

            <?php if ( ! $is_new ) : ?>
                <button type="button"
                        class="btn btn-outline-danger ms-auto"
                        onclick="document.getElementById('gerance-delete-form-<?php echo (int) $id; ?>').submit();">
                    <i class="bi bi-trash"></i> Supprimer
                </button>
            <?php endif; ?>
        </div>
    </form>

    <?php if ( ! $is_new ) : ?>
        <form id="gerance-delete-form-<?php echo (int) $id; ?>"
              method="post"
              action="<?php echo esc_url( Gerance_Frontend::url( 'encaissements', 'supprimer', $id ) ); ?>"
              style="display:none;"
              onsubmit="return confirm('Supprimer définitivement cet encaissement ?');">
            <?php Gerance_Form::nonce_field( 'delete_enc_' . $id ); ?>
            <?php if ( ! empty( $entity['bail_id'] ) ) : ?>
                <input type="hidden" name="return_to_bail" value="<?php echo (int) $entity['bail_id']; ?>">
            <?php endif; ?>
        </form>
    <?php endif; ?>

    <script>
    (function(){
        var inputs = document.querySelectorAll('.gerance-enc-amount');
        var out = document.getElementById('enc-total');
        if (!out) return;
        function parseNum(v) {
            if (!v) return 0;
            v = String(v).replace(/[\s'\u00a0]/g, '').replace(',', '.');
            var n = parseFloat(v);
            return isNaN(n) ? 0 : n;
        }
        function recompute() {
            var t = 0;
            inputs.forEach(function(i){ t += parseNum(i.value); });
            out.textContent = t.toFixed(2).replace('.', ',') + ' CHF';
        }
        inputs.forEach(function(i){ i.addEventListener('input', recompute); });
        recompute();
    })();
    </script>

    <?php
    return;
}

// ============================================================
// Liste des encaissements
// ============================================================

$filtres = array();
$f_bail = isset( $_GET['bail_id'] ) ? absint( $_GET['bail_id'] ) : 0;
$f_mois = isset( $_GET['mois_concerne'] ) ? sanitize_text_field( $_GET['mois_concerne'] ) : '';
$f_annee = isset( $_GET['annee'] ) ? absint( $_GET['annee'] ) : 0;
$f_statut = isset( $_GET['statut'] ) ? sanitize_key( $_GET['statut'] ) : '';
if ( $f_bail ) $filtres['bail_id'] = $f_bail;
if ( $f_mois ) $filtres['mois_concerne'] = $f_mois;
if ( $f_annee ) $filtres['annee'] = $f_annee;
if ( $f_statut && isset( $statuts_enc[ $f_statut ] ) ) $filtres['statut'] = $f_statut;

$encs = Gerance_DB::get_encaissements_enrichis( $filtres );
$baux_liste = Gerance_DB::get_baux_enrichis();

// Calcul des totaux affichés
$tot_loyer = 0; $tot_acompte = 0; $tot_autres = 0;
foreach ( $encs as $e ) {
    if ( $e['statut'] === 'valide' ) {
        $tot_loyer += (float) $e['montant_loyer'];
        $tot_acompte += (float) $e['montant_acompte'];
        $tot_autres += (float) $e['montant_autres'];
    }
}

// Liste des années disponibles
global $wpdb;
$annees_dispo = $wpdb->get_col(
    "SELECT DISTINCT YEAR(date_ecriture) AS y
       FROM " . Gerance_DB::table( 'encaissements' ) . "
      ORDER BY y DESC"
);
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h2 class="mb-0">Encaissements</h2>
    <a href="<?php echo esc_url( Gerance_Frontend::url( 'encaissements', 'nouveau' ) ); ?>" class="btn btn-primary">
        <i class="bi bi-plus-lg"></i> Nouvel encaissement
    </a>
</div>

<div class="gerance-toolbar mb-3">
    <form method="get" action="<?php echo esc_url( $base_url ); ?>" class="row g-2 align-items-end mb-0 w-100">
        <div class="col-md-4">
            <label class="form-label mb-1 small">Bail</label>
            <select name="bail_id" class="form-select form-select-sm" onchange="this.form.submit();">
                <option value="">— Tous —</option>
                <?php foreach ( $baux_liste as $b ) :
                    $label = trim( ( $b['personne_nom'] ?? '' ) . ' ' . ( $b['personne_prenom'] ?? '' ) );
                    $label .= ' — ' . ( $b['bien_designation'] ?? '?' );
                ?>
                    <option value="<?php echo (int) $b['id']; ?>"
                        <?php echo Gerance_Form::selected( $b['id'], $f_bail ); ?>>
                        <?php echo esc_html( $label ); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label mb-1 small">Mois concerné</label>
            <input type="text" name="mois_concerne" placeholder="AAAA-MM"
                   value="<?php echo esc_attr( $f_mois ); ?>"
                   class="form-control form-control-sm">
        </div>
        <div class="col-md-2">
            <label class="form-label mb-1 small">Année écriture</label>
            <select name="annee" class="form-select form-select-sm" onchange="this.form.submit();">
                <option value="">— Toutes —</option>
                <?php foreach ( $annees_dispo as $y ) : ?>
                    <option value="<?php echo (int) $y; ?>"
                        <?php echo Gerance_Form::selected( $y, $f_annee ); ?>>
                        <?php echo (int) $y; ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label mb-1 small">Statut</label>
            <select name="statut" class="form-select form-select-sm" onchange="this.form.submit();">
                <option value="">— Tous —</option>
                <?php foreach ( $statuts_enc as $val => $lab ) : ?>
                    <option value="<?php echo esc_attr( $val ); ?>"
                        <?php echo Gerance_Form::selected( $val, $f_statut ); ?>>
                        <?php echo esc_html( $lab ); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2 d-flex gap-1">
            <button type="submit" class="btn btn-sm btn-outline-secondary">Filtrer</button>
            <?php if ( $f_bail || $f_mois || $f_annee || $f_statut ) : ?>
                <a href="<?php echo esc_url( $base_url ); ?>" class="btn btn-sm btn-link">Réinitialiser</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<?php if ( ! empty( $encs ) ) : ?>
    <div class="row g-2 mb-3">
        <div class="col-md-3">
            <div class="border rounded p-2">
                <div class="text-muted small">Loyer (validés)</div>
                <div class="fw-bold"><?php echo number_format( $tot_loyer, 2, ',', "\xc2\xa0" ); ?> CHF</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="border rounded p-2">
                <div class="text-muted small">Acomptes (validés)</div>
                <div class="fw-bold"><?php echo number_format( $tot_acompte, 2, ',', "\xc2\xa0" ); ?> CHF</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="border rounded p-2">
                <div class="text-muted small">Autres (validés)</div>
                <div class="fw-bold"><?php echo number_format( $tot_autres, 2, ',', "\xc2\xa0" ); ?> CHF</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="border rounded p-2 bg-light">
                <div class="text-muted small">Total filtre courant</div>
                <div class="fw-bold"><?php echo number_format( $tot_loyer + $tot_acompte + $tot_autres, 2, ',', "\xc2\xa0" ); ?> CHF</div>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php if ( empty( $encs ) ) : ?>
    <div class="alert alert-info">
        <?php if ( $f_bail || $f_mois || $f_annee || $f_statut ) : ?>
            Aucun encaissement ne correspond aux filtres.
        <?php else : ?>
            Aucun encaissement n'est encore enregistré.
            <a href="<?php echo esc_url( Gerance_Frontend::url( 'encaissements', 'nouveau' ) ); ?>">Saisir le premier</a>.
        <?php endif; ?>
    </div>
<?php else : ?>
    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Écriture</th>
                        <th>Mois</th>
                        <th>Bail</th>
                        <th class="text-end">Loyer</th>
                        <th class="text-end">Acompte</th>
                        <th class="text-end">Autres</th>
                        <th class="text-end">Total</th>
                        <th>Mode</th>
                        <th>Statut</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ( $encs as $e ) :
                        $tot = (float) $e['montant_loyer'] + (float) $e['montant_acompte'] + (float) $e['montant_autres'];
                        $nom_loc = trim( ( $e['personne_nom'] ?? '' ) . ' ' . ( $e['personne_prenom'] ?? '' ) );
                        $cls = $e['statut'] === 'valide' ? 'bg-success'
                             : ( $e['statut'] === 'annule' ? 'bg-secondary' : 'bg-warning text-dark' );
                    ?>
                        <tr>
                            <td><?php echo esc_html( mysql2date( 'd.m.Y', $e['date_ecriture'] ) ); ?></td>
                            <td><?php echo esc_html( $e['mois_concerne'] ?: '—' ); ?></td>
                            <td>
                                <a href="<?php echo esc_url( Gerance_Frontend::url( 'baux', 'modifier', $e['bail_id'] ) ); ?>">
                                    <?php echo esc_html( $nom_loc ?: '—' ); ?>
                                </a>
                                <div class="text-muted small"><?php echo esc_html( $e['bien_designation'] ?? '' ); ?></div>
                            </td>
                            <td class="text-end"><?php echo number_format( (float) $e['montant_loyer'], 2, ',', "\xc2\xa0" ); ?></td>
                            <td class="text-end"><?php echo number_format( (float) $e['montant_acompte'], 2, ',', "\xc2\xa0" ); ?></td>
                            <td class="text-end"><?php echo number_format( (float) $e['montant_autres'], 2, ',', "\xc2\xa0" ); ?></td>
                            <td class="text-end fw-bold"><?php echo number_format( $tot, 2, ',', "\xc2\xa0" ); ?></td>
                            <td><?php echo esc_html( $modes_paiement[ $e['mode'] ] ?? $e['mode'] ); ?></td>
                            <td><span class="badge <?php echo $cls; ?>"><?php echo esc_html( $statuts_enc[ $e['statut'] ] ?? $e['statut'] ); ?></span></td>
                            <td class="text-end">
                                <a href="<?php echo esc_url( Gerance_Frontend::url( 'encaissements', 'modifier', $e['id'] ) ); ?>"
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
