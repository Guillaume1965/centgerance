<?php
/**
 * Page Clés de répartition - CRUD avec matrice biens×% et validation 100%.
 *
 * Actions :
 *  /gerance/cles/                    → liste (filtre par immeuble)
 *  /gerance/cles/nouveau/            → formulaire création
 *  /gerance/cles/modifier/{id}/      → formulaire édition
 *  /gerance/cles/supprimer/{id}/     → POST suppression (garde-fou imputations)
 *
 * Une clé = un objet rattaché à un immeuble qui définit comment ventiler
 * une charge entre les biens. La matrice (bien_id → pourcentage) est stockée
 * dans la table cles_repartition_lignes. La somme doit valoir 100,0000 %.
 * Tolérance : on permet l'enregistrement en mode brouillon (somme ≠ 100)
 * mais on signale clairement le statut dans la liste.
 *
 * @package Gerance
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$action = Gerance_Frontend::current_action();
$id = Gerance_Frontend::current_id();
$base_url = Gerance_Frontend::url( 'cles' );

// ============================================================
// Traitement des POST
// ============================================================

if ( Gerance_Form::is_post() ) {

    // -- Suppression ----------------------------------------
    if ( $action === 'supprimer' && $id ) {
        Gerance_Form::verify_nonce( 'delete_cle_' . $id, $base_url );

        $cle = Gerance_DB::get_row( 'cles_repartition', $id );
        if ( ! $cle ) {
            Gerance_Flash::error( 'Clé introuvable.' );
            wp_safe_redirect( $base_url );
            exit;
        }

        $nb_imp = Gerance_DB::count_imputations_cle( $id );
        if ( $nb_imp > 0 ) {
            Gerance_Flash::error(
                'Impossible de supprimer cette clé : ' . $nb_imp .
                ' imputation(s) de facture(s) y font référence.'
            );
            wp_safe_redirect( Gerance_Frontend::url( 'cles', 'modifier', $id ) );
            exit;
        }

        Gerance_DB::delete_cle_with_lignes( $id );
        Gerance_Flash::success( 'Clé « ' . $cle['nom'] . ' » supprimée.' );
        wp_safe_redirect( $base_url );
        exit;
    }

    // -- Création / modification ----------------------------
    if ( in_array( $action, array( 'nouveau', 'modifier' ), true ) ) {
        $nonce_action = $action === 'nouveau' ? 'save_cle_new' : 'save_cle_' . $id;
        Gerance_Form::verify_nonce( $nonce_action, $base_url );

        $data = array(
            'immeuble_id'       => Gerance_Form::post_int( 'immeuble_id' ),
            'nom'               => Gerance_Form::post( 'nom' ),
            'code'              => Gerance_Form::post( 'code' ),
            'description'       => Gerance_Form::post_textarea( 'description' ),
            'date_effet'        => Gerance_Form::post_date( 'date_effet' ),
            'date_obsolescence' => Gerance_Form::post_date( 'date_obsolescence' ),
        );

        // Récupérer les pourcentages saisis (tableau bien_id => pct)
        $pcts_raw = isset( $_POST['pct'] ) && is_array( $_POST['pct'] ) ? $_POST['pct'] : array();
        $lignes = array();
        foreach ( $pcts_raw as $bien_id => $pct_str ) {
            $bien_id = absint( $bien_id );
            if ( ! $bien_id ) continue;
            // Normalisation décimal : virgule → point, apostrophe/espaces dégagées
            $clean = str_replace( array( ',', "'", ' ', "\xc2\xa0" ), array( '.', '', '', '' ), (string) $pct_str );
            $clean = trim( $clean );
            $val = ( $clean === '' ) ? 0.0 : (float) $clean;
            // On ne stocke que les lignes > 0 pour éviter le bruit
            if ( $val > 0 ) {
                $lignes[ $bien_id ] = $val;
            }
        }

        $errors = Gerance_Validator::cle_repartition( $data );
        $somme = 0.0;
        foreach ( $lignes as $v ) { $somme += $v; }
        $somme = round( $somme, 4 );

        if ( empty( $errors ) ) {
            if ( $action === 'nouveau' ) {
                $new_id = Gerance_DB::insert( 'cles_repartition', $data );
                Gerance_DB::replace_lignes_cle( $new_id, $lignes );
                $is_valide = abs( $somme - 100.0 ) < 0.0001;
                if ( $is_valide ) {
                    Gerance_Flash::success( 'Clé « ' . $data['nom'] . ' » créée. Somme = 100,00 %.' );
                } else {
                    Gerance_Flash::warning(
                        'Clé « ' . $data['nom'] . ' » enregistrée en brouillon (somme = ' .
                        number_format( $somme, 2, ',', "\xc2\xa0" ) . ' %).'
                    );
                }
                wp_safe_redirect( Gerance_Frontend::url( 'cles', 'modifier', $new_id ) );
                exit;
            } else {
                Gerance_DB::update( 'cles_repartition', $id, $data );
                Gerance_DB::replace_lignes_cle( $id, $lignes );
                $is_valide = abs( $somme - 100.0 ) < 0.0001;
                if ( $is_valide ) {
                    Gerance_Flash::success( 'Clé mise à jour. Somme = 100,00 %.' );
                } else {
                    Gerance_Flash::warning(
                        'Clé mise à jour en brouillon (somme = ' .
                        number_format( $somme, 2, ',', "\xc2\xa0" ) . ' %).'
                    );
                }
                wp_safe_redirect( Gerance_Frontend::url( 'cles', 'modifier', $id ) );
                exit;
            }
        }
        // Si erreurs : on continue pour afficher le formulaire (data + errors + lignes locales)
    }
}

// ============================================================
// Dispatcher d'affichage
// ============================================================

if ( $action === 'nouveau' || ( $action === 'modifier' && $id ) ) {
    // -- Formulaire --
    $is_new = ( $action === 'nouveau' );

    if ( $is_new ) {
        $entity = array(
            'id'                => 0,
            'immeuble_id'       => isset( $_GET['immeuble_id'] ) ? absint( $_GET['immeuble_id'] ) : 0,
            'nom'               => '',
            'code'              => '',
            'description'       => '',
            'date_effet'        => '',
            'date_obsolescence' => '',
        );
        $lignes_db = array();
    } else {
        $entity = Gerance_DB::get_row( 'cles_repartition', $id );
        if ( ! $entity ) {
            Gerance_Flash::error( 'Clé introuvable.' );
            wp_safe_redirect( $base_url );
            exit;
        }
        // Charger les lignes existantes : array bien_id => pct
        $rows = Gerance_DB::get_lignes_cle( $id );
        $lignes_db = array();
        foreach ( $rows as $r ) {
            $lignes_db[ (int) $r['bien_id'] ] = (float) $r['pourcentage'];
        }
    }

    // Repopulation après erreurs validation
    if ( isset( $data ) && is_array( $data ) ) {
        $entity = array_merge( $entity, $data );
    }
    $errors = isset( $errors ) ? $errors : array();
    // Lignes à afficher : POST en cours sinon DB
    $lignes_form = isset( $lignes ) ? $lignes : $lignes_db;

    $immeubles = Gerance_DB::get_rows( 'immeubles', array(), 'nom ASC' );

    // Liste des biens : tous ceux de l'immeuble sélectionné (si défini)
    $biens_immeuble = array();
    if ( ! empty( $entity['immeuble_id'] ) ) {
        $biens_immeuble = Gerance_DB::get_rows(
            'biens',
            array( 'immeuble_id' => (int) $entity['immeuble_id'] ),
            'designation ASC'
        );
    }

    $nonce_action = $is_new ? 'save_cle_new' : 'save_cle_' . $id;
    $form_url = $is_new
        ? Gerance_Frontend::url( 'cles', 'nouveau' )
        : Gerance_Frontend::url( 'cles', 'modifier', $id );
    ?>

    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="mb-0">
            <?php echo $is_new ? 'Nouvelle clé de répartition' : 'Modifier la clé'; ?>
        </h2>
        <a href="<?php echo esc_url( $base_url ); ?>" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> Retour à la liste
        </a>
    </div>

    <?php if ( ! empty( $errors ) ) : ?>
        <div class="alert alert-danger">
            Le formulaire contient des erreurs. Vérifiez les champs ci-dessous.
        </div>
    <?php endif; ?>

    <form method="post" action="<?php echo esc_url( $form_url ); ?>" class="gerance-form">
        <?php Gerance_Form::nonce_field( $nonce_action ); ?>

        <div class="card mb-3">
            <div class="card-header">Identification</div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Immeuble <span class="text-danger">*</span></label>
                        <?php
                        // Cas 1 : on modifie une clé qui a déjà des lignes → verrouillé
                        $immeuble_locked = ( ! $is_new && ! empty( $lignes_db ) );
                        // Cas 2 : un seul immeuble dans la base → affichage en lecture seule
                        $immeuble_unique = ( count( $immeubles ) === 1 && $is_new );
                        ?>
                        <?php if ( $immeuble_locked ) :
                            $imm_label = '';
                            foreach ( $immeubles as $im ) {
                                if ( (int) $im['id'] === (int) $entity['immeuble_id'] ) {
                                    $imm_label = $im['nom'];
                                    break;
                                }
                            }
                        ?>
                            <input type="text" class="form-control" value="<?php echo esc_attr( $imm_label ); ?>" readonly>
                            <input type="hidden" name="immeuble_id" value="<?php echo (int) $entity['immeuble_id']; ?>">
                            <div class="form-text">L'immeuble ne peut plus être modifié une fois des biens imputés.</div>
                        <?php elseif ( $immeuble_unique ) :
                            $imm_unique = $immeubles[0];
                        ?>
                            <input type="text" class="form-control" value="<?php echo esc_attr( $imm_unique['nom'] ); ?>" readonly>
                            <input type="hidden" name="immeuble_id" value="<?php echo (int) $imm_unique['id']; ?>">
                            <div class="form-text">
                                Seul immeuble enregistré pour l'instant.
                                <a href="<?php echo esc_url( Gerance_Frontend::url( 'immeubles', 'nouveau' ) ); ?>">Créer un autre immeuble</a>.
                            </div>
                        <?php else : ?>
                            <select name="immeuble_id" required
                                    class="form-select <?php echo Gerance_Form::field_class( $errors, 'immeuble_id', '' ); ?>">
                                <option value="">— Sélectionner un immeuble —</option>
                                <?php foreach ( $immeubles as $im ) : ?>
                                    <option value="<?php echo (int) $im['id']; ?>"
                                        <?php echo Gerance_Form::selected( $im['id'], $entity['immeuble_id'] ); ?>>
                                        <?php echo esc_html( $im['nom'] ); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        <?php endif; ?>
                        <?php Gerance_Form::field_error( $errors, 'immeuble_id' ); ?>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Nom de la clé <span class="text-danger">*</span></label>
                        <input type="text" name="nom"
                               value="<?php echo Gerance_Form::val( $entity['nom'] ); ?>"
                               class="form-control <?php echo Gerance_Form::field_class( $errors, 'nom' ); ?>"
                               maxlength="150" required>
                        <?php echo Gerance_Form::field_error( $errors, 'nom' ); ?>
                        <div class="form-text">Ex. « Surface chauffée », « Eau chaude », « Frais administratifs »</div>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Code interne</label>
                        <input type="text" name="code"
                               value="<?php echo Gerance_Form::val( $entity['code'] ); ?>"
                               class="form-control <?php echo Gerance_Form::field_class( $errors, 'code' ); ?>"
                               maxlength="50"
                               placeholder="Ex. SURF, EC, ADM">
                        <?php echo Gerance_Form::field_error( $errors, 'code' ); ?>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label">Date d'effet</label>
                        <input type="date" name="date_effet"
                               value="<?php echo Gerance_Form::val( $entity['date_effet'] ); ?>"
                               class="form-control">
                    </div>

                    <div class="col-md-3">
                        <label class="form-label">Date d'obsolescence</label>
                        <input type="date" name="date_obsolescence"
                               value="<?php echo Gerance_Form::val( $entity['date_obsolescence'] ); ?>"
                               class="form-control">
                    </div>

                    <div class="col-12">
                        <label class="form-label">Description</label>
                        <textarea name="description" rows="2"
                                  class="form-control"><?php echo Gerance_Form::ta( $entity['description'] ); ?></textarea>
                    </div>
                </div>
            </div>
        </div>

        <?php if ( empty( $entity['immeuble_id'] ) ) : ?>
            <div class="alert alert-info">
                Sélectionnez un immeuble et enregistrez une première fois pour pouvoir saisir la matrice de répartition.
            </div>
        <?php elseif ( empty( $biens_immeuble ) ) : ?>
            <div class="alert alert-warning">
                Aucun bien n'est encore défini pour cet immeuble.
                <a href="<?php echo esc_url( Gerance_Frontend::url( 'biens', 'nouveau' ) . '?immeuble_id=' . (int) $entity['immeuble_id'] ); ?>">
                    Créer un premier bien
                </a>.
            </div>
        <?php else : ?>
            <div class="card mb-3">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>Matrice de répartition</span>
                    <span>
                        Somme actuelle :
                        <strong id="gerance-pct-sum" class="gerance-pct-sum">0,00 %</strong>
                        <span class="text-muted">(cible : 100,00 %)</span>
                    </span>
                </div>
                <div class="card-body p-0">
                    <table class="table mb-0 gerance-table-cle">
                        <thead>
                            <tr>
                                <th>Bien</th>
                                <th>Type</th>
                                <th style="width: 200px;" class="text-end">Pourcentage</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ( $biens_immeuble as $b ) :
                                $bid = (int) $b['id'];
                                $pct = isset( $lignes_form[ $bid ] ) ? $lignes_form[ $bid ] : '';
                                $pct_display = ( $pct === '' || $pct === null ) ? '' : number_format( (float) $pct, 4, '.', '' );
                                // Nettoyer les zéros de fin pour l'affichage
                                if ( $pct_display !== '' ) {
                                    $pct_display = rtrim( rtrim( $pct_display, '0' ), '.' );
                                    if ( $pct_display === '' ) $pct_display = '0';
                                }
                            ?>
                                <tr>
                                    <td>
                                        <strong><?php echo esc_html( $b['designation'] ); ?></strong>
                                        <?php if ( ! empty( $b['etage'] ) ) : ?>
                                            <span class="text-muted">— <?php echo esc_html( $b['etage'] ); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td><span class="badge bg-light text-dark"><?php echo esc_html( $b['type'] ); ?></span></td>
                                    <td>
                                        <div class="input-group input-group-sm">
                                            <input type="text"
                                                   name="pct[<?php echo $bid; ?>]"
                                                   value="<?php echo esc_attr( $pct_display ); ?>"
                                                   class="form-control text-end gerance-pct-input"
                                                   inputmode="decimal"
                                                   placeholder="0">
                                            <span class="input-group-text">%</span>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="2" class="text-end fw-bold">Total</td>
                                <td class="text-end">
                                    <strong id="gerance-pct-sum-foot" class="gerance-pct-sum">0,00 %</strong>
                                </td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                <div class="card-footer text-muted small">
                    Laissez vide ou indiquez 0 pour un bien non concerné.
                    Une clé dont la somme ≠ 100 % est enregistrée en <em>brouillon</em>
                    et ne pourra pas être utilisée dans un décompte.
                </div>
            </div>
        <?php endif; ?>

        <div class="gerance-form-actions">
            <button type="submit" class="btn btn-primary">
                <i class="bi bi-check-lg"></i> Enregistrer
            </button>
            <a href="<?php echo esc_url( $base_url ); ?>" class="btn btn-outline-secondary">Annuler</a>

            <?php if ( ! $is_new ) : ?>
                <span class="ms-auto"></span>
                <button type="button"
                        class="btn btn-outline-danger ms-auto"
                        onclick="document.getElementById('gerance-delete-form-<?php echo (int) $id; ?>').submit();">
                    <i class="bi bi-trash"></i> Supprimer cette clé
                </button>
            <?php endif; ?>
        </div>
    </form>

    <?php if ( ! $is_new ) : ?>
        <form id="gerance-delete-form-<?php echo (int) $id; ?>"
              method="post"
              action="<?php echo esc_url( Gerance_Frontend::url( 'cles', 'supprimer', $id ) ); ?>"
              style="display:none;"
              onsubmit="return confirm('Supprimer définitivement cette clé de répartition ?');">
            <?php Gerance_Form::nonce_field( 'delete_cle_' . $id ); ?>
        </form>
    <?php endif; ?>

    <script>
    (function(){
        var inputs = document.querySelectorAll('.gerance-pct-input');
        var sumEls = [
            document.getElementById('gerance-pct-sum'),
            document.getElementById('gerance-pct-sum-foot')
        ].filter(Boolean);

        function parseVal(v) {
            if (!v) return 0;
            // Tolérer virgule, apostrophe suisse, espaces
            v = String(v).replace(/[\s'\u00a0]/g, '').replace(',', '.');
            var n = parseFloat(v);
            return isNaN(n) ? 0 : n;
        }

        function formatPct(n) {
            return n.toFixed(2).replace('.', ',') + '\u00a0%';
        }

        function recompute() {
            var total = 0;
            inputs.forEach(function(inp){
                total += parseVal(inp.value);
            });
            var ok = Math.abs(total - 100) < 0.0001;
            sumEls.forEach(function(el){
                el.textContent = formatPct(total);
                el.classList.remove('gerance-pct-ok', 'gerance-pct-ko');
                el.classList.add(ok ? 'gerance-pct-ok' : 'gerance-pct-ko');
            });
        }

        inputs.forEach(function(inp){
            inp.addEventListener('input', recompute);
            inp.addEventListener('blur', recompute);
        });
        recompute();
    })();
    </script>

    <?php
    return;
}

// ============================================================
// Liste des clés
// ============================================================

$filter_immeuble = isset( $_GET['immeuble_id'] ) ? absint( $_GET['immeuble_id'] ) : 0;
$where = array();
if ( $filter_immeuble ) {
    $where['immeuble_id'] = $filter_immeuble;
}

$cles = Gerance_DB::get_rows( 'cles_repartition', array(
    'where'    => $where,
    'order_by' => 'nom',
) );

$immeubles = Gerance_DB::get_rows( 'immeubles', array( 'order_by' => 'nom' ) );
$immeubles_map = array();
foreach ( $immeubles as $im ) { $immeubles_map[ (int) $im['id'] ] = $im; }
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h2 class="mb-0">Clés de répartition</h2>
    <a href="<?php echo esc_url( Gerance_Frontend::url( 'cles', 'nouveau' ) ); ?>" class="btn btn-primary">
        <i class="bi bi-plus-lg"></i> Nouvelle clé
    </a>
</div>

<?php if ( ! empty( $immeubles ) ) : ?>
    <div class="gerance-toolbar mb-3">
        <form method="get" action="<?php echo esc_url( $base_url ); ?>" class="gerance-toolbar-filter">
            <label class="form-label me-2 mb-0">Filtrer par immeuble :</label>
            <select name="immeuble_id" class="form-select form-select-sm" style="max-width: 280px;"
                    onchange="this.form.submit();">
                <option value="">— Tous —</option>
                <?php foreach ( $immeubles as $im ) : ?>
                    <option value="<?php echo (int) $im['id']; ?>"
                        <?php echo Gerance_Form::selected( $im['id'], $filter_immeuble ); ?>>
                        <?php echo esc_html( $im['nom'] ); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <noscript><button class="btn btn-sm btn-outline-secondary ms-2">Appliquer</button></noscript>
        </form>
    </div>
<?php endif; ?>

<?php if ( empty( $cles ) ) : ?>
    <div class="alert alert-info">
        <?php if ( $filter_immeuble ) : ?>
            Aucune clé pour cet immeuble.
        <?php else : ?>
            Aucune clé de répartition n'est encore enregistrée.
        <?php endif; ?>
        <a href="<?php echo esc_url( Gerance_Frontend::url( 'cles', 'nouveau' ) ); ?>">
            Créer la première clé
        </a>.
    </div>
<?php else : ?>
    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Nom</th>
                        <th>Code</th>
                        <th>Immeuble</th>
                        <th class="text-end">Somme</th>
                        <th>Statut</th>
                        <th>Effet</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ( $cles as $c ) :
                        $cid = (int) $c['id'];
                        $rows = Gerance_DB::get_lignes_cle( $cid );
                        $somme = 0.0;
                        foreach ( $rows as $r ) { $somme += (float) $r['pourcentage']; }
                        $somme = round( $somme, 4 );
                        $is_valide = abs( $somme - 100.0 ) < 0.0001;
                        $imm = isset( $immeubles_map[ (int) $c['immeuble_id'] ] )
                            ? $immeubles_map[ (int) $c['immeuble_id'] ]['nom']
                            : '—';
                    ?>
                        <tr>
                            <td>
                                <a href="<?php echo esc_url( Gerance_Frontend::url( 'cles', 'modifier', $cid ) ); ?>">
                                    <?php echo esc_html( $c['nom'] ); ?>
                                </a>
                                <?php if ( ! empty( $c['description'] ) ) : ?>
                                    <div class="text-muted small">
                                        <?php echo esc_html( wp_trim_words( $c['description'], 12, '…' ) ); ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ( ! empty( $c['code'] ) ) : ?>
                                    <code><?php echo esc_html( $c['code'] ); ?></code>
                                <?php else : ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo esc_html( $imm ); ?></td>
                            <td class="text-end">
                                <span class="<?php echo $is_valide ? 'gerance-pct-ok' : 'gerance-pct-ko'; ?>">
                                    <?php echo number_format( $somme, 2, ',', "\xc2\xa0" ); ?>&nbsp;%
                                </span>
                            </td>
                            <td>
                                <?php if ( $is_valide ) : ?>
                                    <span class="badge bg-success">valide</span>
                                <?php else : ?>
                                    <span class="badge bg-warning text-dark">brouillon</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ( ! empty( $c['date_effet'] ) ) : ?>
                                    <?php echo esc_html( mysql2date( 'd.m.Y', $c['date_effet'] ) ); ?>
                                <?php else : ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <a href="<?php echo esc_url( Gerance_Frontend::url( 'cles', 'modifier', $cid ) ); ?>"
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
