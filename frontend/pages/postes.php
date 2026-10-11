<?php
/**
 * Page Postes de charge — « factures équivalentes » autonomes.
 *
 * Actions :
 *  /gerance/postes/                    → liste (filtre par immeuble)
 *  /gerance/postes/nouveau/            → formulaire création
 *  /gerance/postes/modifier/{id}/      → formulaire édition
 *  /gerance/postes/supprimer/{id}/     → POST suppression (poste + lignes)
 *
 * Un poste de charge est une charge agrégée saisie à la main : un tableau de
 * lignes (libellé / référence / montant) dont la SOMME est ventilée entre les
 * biens via une clé de répartition. Aucune facture fournisseur n'est requise.
 * Le moteur de décompte le traite exactement comme une facture : montant =
 * somme des lignes, ventilation = clé désignée. Ex. « Chauffage » = combustible
 * + ramonage + entretien brûleur + électricité pompe-brûleur + frais admin.
 *
 * @package Gerance
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$action = Gerance_Frontend::current_action();
$id = Gerance_Frontend::current_id();
$base_url = Gerance_Frontend::url( 'postes' );

/**
 * Normalise un montant saisi (virgule, apostrophe suisse, espaces) en float.
 */
$normalize_montant = function ( $raw ) {
    $clean = str_replace( array( ' ', "'", "\xc2\xa0", "\xe2\x80\xaf" ), '', (string) $raw );
    $clean = str_replace( ',', '.', $clean );
    $clean = trim( $clean );
    return ( $clean === '' || ! is_numeric( $clean ) ) ? 0.0 : (float) $clean;
};

// ============================================================
// Traitement des POST
// ============================================================

if ( Gerance_Form::is_post() ) {

    // -- Suppression ----------------------------------------
    if ( $action === 'supprimer' && $id ) {
        Gerance_Form::verify_nonce( 'delete_poste_' . $id, $base_url );

        $poste = Gerance_DB::get_row( 'postes_charges', $id );
        if ( ! $poste ) {
            Gerance_Flash::error( 'Poste introuvable.' );
            wp_safe_redirect( $base_url );
            exit;
        }

        Gerance_DB::delete_poste_with_lignes( $id );
        Gerance_Flash::success( 'Poste « ' . $poste['nom'] . ' » supprimé.' );
        wp_safe_redirect( $base_url );
        exit;
    }

    // -- Création / modification ----------------------------
    if ( in_array( $action, array( 'nouveau', 'modifier' ), true ) ) {
        $nonce_action = $action === 'nouveau' ? 'save_poste_new' : 'save_poste_' . $id;
        Gerance_Form::verify_nonce( $nonce_action, $base_url );

        $cle_id = Gerance_Form::post_int( 'cle_repartition_id' );

        $data = array(
            'immeuble_id'        => Gerance_Form::post_int( 'immeuble_id' ),
            'nom'                => Gerance_Form::post( 'nom' ),
            'code'               => Gerance_Form::post( 'code' ),
            'date_charge'        => Gerance_Form::post_date( 'date_charge' ),
            'cle_repartition_id' => $cle_id ? $cle_id : null,
            'ordre'              => Gerance_Form::post_int( 'ordre' ),
            'description'        => Gerance_Form::post_textarea( 'description' ),
        );

        // Lignes du poste (tableau ligne[idx][libelle|reference|montant])
        $lignes_raw = isset( $_POST['ligne'] ) && is_array( $_POST['ligne'] ) ? wp_unslash( $_POST['ligne'] ) : array();
        $lignes = array();
        foreach ( $lignes_raw as $row ) {
            $libelle = isset( $row['libelle'] ) ? sanitize_text_field( $row['libelle'] ) : '';
            $reference = isset( $row['reference'] ) ? sanitize_text_field( $row['reference'] ) : '';
            $montant = isset( $row['montant'] ) ? $normalize_montant( $row['montant'] ) : 0.0;
            // On ignore les lignes totalement vides
            if ( $libelle === '' && $reference === '' && $montant == 0.0 ) {
                continue;
            }
            $lignes[] = array(
                'libelle'   => $libelle,
                'reference' => $reference,
                'montant'   => $montant,
            );
        }

        $errors = Gerance_Validator::poste_charge( $data );

        if ( empty( $errors ) ) {
            $somme = 0.0;
            foreach ( $lignes as $l ) { $somme += $l['montant']; }
            $somme = round( $somme, 2 );

            if ( $action === 'nouveau' ) {
                $new_id = Gerance_DB::insert( 'postes_charges', $data );
                Gerance_DB::replace_lignes_poste( $new_id, $lignes );
                Gerance_Flash::success(
                    'Poste « ' . $data['nom'] . ' » créé — ' . count( $lignes ) . ' ligne(s), total ' .
                    number_format( $somme, 2, ',', "\xc2\xa0" ) . ' CHF.'
                );
                wp_safe_redirect( Gerance_Frontend::url( 'postes', 'modifier', $new_id ) );
                exit;
            } else {
                Gerance_DB::update( 'postes_charges', $id, $data );
                Gerance_DB::replace_lignes_poste( $id, $lignes );
                Gerance_Flash::success(
                    'Poste mis à jour — total ' . number_format( $somme, 2, ',', "\xc2\xa0" ) . ' CHF.'
                );
                wp_safe_redirect( Gerance_Frontend::url( 'postes', 'modifier', $id ) );
                exit;
            }
        }
        // Si erreurs : on réaffiche le formulaire (data + errors + lignes locales)
    }
}

// ============================================================
// Dispatcher d'affichage
// ============================================================

if ( $action === 'nouveau' || ( $action === 'modifier' && $id ) ) {
    // -- Formulaire --
    $is_new = ( $action === 'nouveau' );

    $immeubles = Gerance_DB::get_rows( 'immeubles', array(), 'nom ASC' );

    if ( $is_new ) {
        $def_imm = isset( $_GET['immeuble_id'] ) ? absint( $_GET['immeuble_id'] ) : 0;
        // Un seul immeuble : on le pré-sélectionne pour que clés et exercices
        // se chargent immédiatement (pas de sauvegarde intermédiaire requise).
        if ( ! $def_imm && count( $immeubles ) === 1 ) {
            $def_imm = (int) $immeubles[0]['id'];
        }
        $entity = array(
            'id'                 => 0,
            'immeuble_id'        => $def_imm,
            'nom'                => '',
            'code'               => '',
            'date_charge'        => '',
            'cle_repartition_id' => 0,
            'ordre'              => 0,
            'description'        => '',
        );
        $lignes_db = array();
    } else {
        $entity = Gerance_DB::get_row( 'postes_charges', $id );
        if ( ! $entity ) {
            Gerance_Flash::error( 'Poste introuvable.' );
            wp_safe_redirect( $base_url );
            exit;
        }
        $lignes_db = Gerance_DB::get_lignes_poste( $id );
    }

    // Repopulation après erreurs validation
    if ( isset( $data ) && is_array( $data ) ) {
        $entity = array_merge( $entity, $data );
    }
    $errors = isset( $errors ) ? $errors : array();
    // Lignes à afficher : POST en cours sinon DB
    $lignes_form = isset( $lignes ) ? $lignes : $lignes_db;

    // Immeuble courant (objet) pour calculer clés + exercices
    $immeuble_courant = null;
    foreach ( $immeubles as $im ) {
        if ( (int) $im['id'] === (int) $entity['immeuble_id'] ) { $immeuble_courant = $im; break; }
    }

    // Clés de répartition de l'immeuble sélectionné
    $cles_immeuble = array();
    if ( $immeuble_courant ) {
        $cles_immeuble = Gerance_DB::get_rows(
            'cles_repartition',
            array( 'immeuble_id' => (int) $entity['immeuble_id'] ),
            'nom ASC'
        );
    }

    // Exercices proposés (calendrier explicite de l'immeuble, ou ancre répétée
    // à défaut). L'option stocke la date de début de l'exercice dans date_charge ;
    // c'est ce qui rattache le poste au bon décompte.
    $exercice_options = array();   // [ ['debut','fin','explicite','libelle'] ... ]
    $exercice_selected = '';        // date_charge sélectionnée
    if ( $immeuble_courant ) {
        $exercice_options = Gerance_DB::exercices_calendrier( $immeuble_courant, 5, 2 );

        // Sélection : exercice qui contient la date_charge enregistrée,
        // sinon exercice à établir (N-1) en création.
        $dc = $entity['date_charge'];
        if ( $dc ) {
            $sel = Gerance_DB::exercice_pour_date( $immeuble_courant, strtotime( $dc ) );
            $exercice_selected = $sel['debut'];
            // Garantir la présence de l'exercice du poste dans les options.
            $present = false;
            foreach ( $exercice_options as $c ) {
                if ( $c['debut'] === $sel['debut'] ) { $present = true; break; }
            }
            if ( ! $present ) array_unshift( $exercice_options, $sel );
        } elseif ( $is_new ) {
            $der = Gerance_DB::exercice_a_etablir( $immeuble_courant );
            $exercice_selected = $der['debut'];
        }
    }

    $nonce_action = $is_new ? 'save_poste_new' : 'save_poste_' . $id;
    $form_url = $is_new
        ? Gerance_Frontend::url( 'postes', 'nouveau' )
        : Gerance_Frontend::url( 'postes', 'modifier', $id );

    // Total courant (pour l'affichage initial)
    $total_init = 0.0;
    foreach ( $lignes_form as $l ) { $total_init += (float) $l['montant']; }
    ?>

    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="mb-0">
            <?php echo $is_new ? 'Nouveau poste de charge' : 'Modifier le poste'; ?>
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

    <div class="alert alert-info">
        <i class="bi bi-info-circle"></i>
        Un <strong>poste de charge</strong> est une facture équivalente : vous saisissez ses
        <strong>lignes de frais</strong> (libellé, référence, montant) plus bas, et la <strong>somme</strong>
        est répartie entre les biens via une <strong>clé de répartition</strong>. Choisissez l'<strong>exercice</strong>
        auquel ce poste se rattache : il apparaîtra automatiquement dans le décompte de cette période.
    </div>

    <form method="post" action="<?php echo esc_url( $form_url ); ?>" class="gerance-form">
        <?php Gerance_Form::nonce_field( $nonce_action ); ?>

        <div class="card mb-3">
            <div class="card-header">Identification</div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Immeuble <span class="text-danger">*</span></label>
                        <?php
                        $immeuble_locked = ( ! $is_new && ! empty( $lignes_db ) );
                        $immeuble_fige   = ( count( $immeubles ) === 1 ); // un seul immeuble : pas de choix
                        $reload_new      = Gerance_Frontend::url( 'postes', 'nouveau' );
                        ?>
                        <?php if ( $immeuble_locked || $immeuble_fige ) :
                            $imm_label = $immeuble_courant ? $immeuble_courant['nom'] : ( $immeubles[0]['nom'] ?? '' );
                            $imm_id    = $immeuble_courant ? (int) $immeuble_courant['id'] : (int) ( $immeubles[0]['id'] ?? 0 );
                        ?>
                            <input type="text" class="form-control" value="<?php echo esc_attr( $imm_label ); ?>" readonly>
                            <input type="hidden" name="immeuble_id" value="<?php echo (int) $imm_id; ?>">
                            <?php if ( $immeuble_locked && ! $immeuble_fige ) : ?>
                                <div class="form-text">Verrouillé : des lignes sont déjà saisies.</div>
                            <?php endif; ?>
                        <?php elseif ( $is_new ) : ?>
                            <select name="immeuble_id" required
                                    class="form-select <?php echo Gerance_Form::field_class( $errors, 'immeuble_id', '' ); ?>"
                                    onchange="if(this.value){window.location.href='<?php echo esc_js( $reload_new ); ?>?immeuble_id='+encodeURIComponent(this.value);}">
                                <option value="">— Sélectionner un immeuble —</option>
                                <?php foreach ( $immeubles as $im ) : ?>
                                    <option value="<?php echo (int) $im['id']; ?>"
                                        <?php echo Gerance_Form::selected( $im['id'], $entity['immeuble_id'] ); ?>>
                                        <?php echo esc_html( $im['nom'] ); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text">Le choix de l'immeuble charge ses clés et ses exercices.</div>
                        <?php else : ?>
                            <select name="immeuble_id" required
                                    class="form-select <?php echo Gerance_Form::field_class( $errors, 'immeuble_id', '' ); ?>">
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
                        <label class="form-label">Nom du poste <span class="text-danger">*</span></label>
                        <input type="text" name="nom"
                               value="<?php echo Gerance_Form::val( $entity['nom'] ); ?>"
                               class="form-control <?php echo Gerance_Form::field_class( $errors, 'nom' ); ?>"
                               maxlength="150" required placeholder="Ex. Chauffage">
                        <?php echo Gerance_Form::field_error( $errors, 'nom' ); ?>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Exercice de charges</label>
                        <?php if ( ! $immeuble_courant ) : ?>
                            <input type="text" class="form-control" value="" placeholder="Sélectionnez d'abord un immeuble" disabled>
                            <div class="form-text">Disponible après le choix de l'immeuble.</div>
                        <?php else : ?>
                            <select name="date_charge" class="form-select">
                                <option value="">— Non rattaché (n'apparaît dans aucun décompte) —</option>
                                <?php foreach ( $exercice_options as $p ) :
                                    $lbl = mysql2date( 'd.m.Y', $p['debut'] ) . ' → ' . mysql2date( 'd.m.Y', $p['fin'] );
                                    $nb_jours = (int) round( ( strtotime( $p['fin'] ) - strtotime( $p['debut'] ) ) / 86400 ) + 1;
                                    if ( ! empty( $p['libelle'] ) ) $lbl .= ' — ' . $p['libelle'];
                                    if ( $nb_jours < 360 ) $lbl .= ' [pont ' . $nb_jours . ' j]';
                                ?>
                                    <option value="<?php echo esc_attr( $p['debut'] ); ?>"
                                        <?php echo Gerance_Form::selected( $p['debut'], $exercice_selected ); ?>>
                                        <?php echo esc_html( $lbl ); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text">
                                Période à laquelle se rattachent ces charges. La liste suit le début d'exercice
                                de l'immeuble (réglable dans <a href="<?php echo esc_url( Gerance_Frontend::url( 'immeubles' ) ); ?>" target="_blank">sa fiche</a>).
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Clé de répartition</label>
                        <?php if ( ! $immeuble_courant ) : ?>
                            <input type="text" class="form-control" value="" placeholder="Sélectionnez d'abord un immeuble" disabled>
                        <?php elseif ( empty( $cles_immeuble ) ) : ?>
                            <input type="text" class="form-control" value="" placeholder="Aucune clé pour cet immeuble" disabled>
                            <div class="form-text">
                                <a href="<?php echo esc_url( Gerance_Frontend::url( 'cles', 'nouveau' ) . '?immeuble_id=' . (int) $entity['immeuble_id'] ); ?>" target="_blank">Créer une clé de répartition</a>
                                pour pouvoir ventiler ce poste.
                            </div>
                        <?php else : ?>
                            <select name="cle_repartition_id" class="form-select">
                                <option value="">— Aucune (non ventilé) —</option>
                                <?php foreach ( $cles_immeuble as $c ) : ?>
                                    <option value="<?php echo (int) $c['id']; ?>"
                                        <?php echo Gerance_Form::selected( $c['id'], $entity['cle_repartition_id'] ); ?>>
                                        <?php echo esc_html( $c['nom'] ); ?>
                                        <?php if ( ! empty( $c['code'] ) ) echo ' (' . esc_html( $c['code'] ) . ')'; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text">Distribue la somme des lignes entre les biens.</div>
                        <?php endif; ?>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label">Code / compte <span class="text-muted">(facultatif)</span></label>
                        <input type="text" name="code"
                               value="<?php echo Gerance_Form::val( $entity['code'] ); ?>"
                               class="form-control" maxlength="50"
                               placeholder="Ex. 300">
                    </div>

                    <div class="col-md-9">
                        <label class="form-label">Description <span class="text-muted">(facultatif)</span></label>
                        <textarea name="description" rows="1"
                                  class="form-control"><?php echo Gerance_Form::ta( $entity['description'] ); ?></textarea>
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Composition du poste</span>
                <span>
                    Total :
                    <strong id="gerance-poste-total" class="gerance-pct-ok">
                        <?php echo number_format( $total_init, 2, ',', "\xc2\xa0" ); ?>&nbsp;CHF
                    </strong>
                </span>
            </div>
            <div class="card-body p-0">
                <table class="table mb-0" id="gerance-poste-table">
                    <thead>
                        <tr>
                            <th>Libellé</th>
                            <th style="width: 200px;">Référence</th>
                            <th style="width: 180px;" class="text-end">Montant</th>
                            <th style="width: 50px;"></th>
                        </tr>
                    </thead>
                    <tbody id="gerance-poste-rows">
                        <?php
                        $render_rows = $lignes_form;
                        if ( empty( $render_rows ) ) {
                            // Une ligne vide par défaut pour démarrer
                            $render_rows = array( array( 'libelle' => '', 'reference' => '', 'montant' => '' ) );
                        }
                        foreach ( $render_rows as $i => $l ) :
                            $m = ( $l['montant'] === '' || $l['montant'] === null ) ? '' : rtrim( rtrim( number_format( (float) $l['montant'], 2, '.', '' ), '0' ), '.' );
                        ?>
                            <tr>
                                <td>
                                    <input type="text" name="ligne[<?php echo (int) $i; ?>][libelle]"
                                           value="<?php echo esc_attr( $l['libelle'] ); ?>"
                                           class="form-control form-control-sm" placeholder="Ex. Combustible">
                                </td>
                                <td>
                                    <input type="text" name="ligne[<?php echo (int) $i; ?>][reference]"
                                           value="<?php echo esc_attr( $l['reference'] ); ?>"
                                           class="form-control form-control-sm" placeholder="N° pièce / facture">
                                </td>
                                <td>
                                    <div class="input-group input-group-sm">
                                        <input type="text" name="ligne[<?php echo (int) $i; ?>][montant]"
                                               value="<?php echo esc_attr( $m ); ?>"
                                               class="form-control text-end gerance-poste-montant"
                                               inputmode="decimal" placeholder="0.00">
                                        <span class="input-group-text">CHF</span>
                                    </div>
                                </td>
                                <td class="text-center">
                                    <button type="button" class="btn btn-sm btn-outline-danger gerance-poste-del" title="Supprimer la ligne">
                                        <i class="bi bi-x-lg"></i>
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="2">
                                <button type="button" class="btn btn-sm btn-outline-primary" id="gerance-poste-add">
                                    <i class="bi bi-plus-lg"></i> Ajouter une ligne
                                </button>
                            </td>
                            <td class="text-end fw-bold">
                                <strong id="gerance-poste-total-foot"><?php echo number_format( $total_init, 2, ',', "\xc2\xa0" ); ?>&nbsp;CHF</strong>
                            </td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            <div class="card-footer small text-muted">
                Chaque ligne est un frais (libellé, référence facultative, montant). C'est la <strong>somme</strong> du poste
                qui est ventilée par la clé de répartition lors du décompte — aucune facture à saisir séparément.
            </div>
        </div>

        <div class="gerance-form-actions">
            <button type="submit" class="btn btn-primary">
                <i class="bi bi-check-lg"></i> Enregistrer
            </button>
            <a href="<?php echo esc_url( $base_url ); ?>" class="btn btn-outline-secondary">Annuler</a>

            <?php if ( ! $is_new ) : ?>
                <button type="button"
                        class="btn btn-outline-danger ms-auto"
                        onclick="document.getElementById('gerance-delete-form-<?php echo (int) $id; ?>').submit();">
                    <i class="bi bi-trash"></i> Supprimer ce poste
                </button>
            <?php endif; ?>
        </div>
    </form>

    <?php if ( ! $is_new ) : ?>
        <form id="gerance-delete-form-<?php echo (int) $id; ?>"
              method="post"
              action="<?php echo esc_url( Gerance_Frontend::url( 'postes', 'supprimer', $id ) ); ?>"
              style="display:none;"
              onsubmit="return confirm('Supprimer définitivement ce poste de charge et ses lignes ?');">
            <?php Gerance_Form::nonce_field( 'delete_poste_' . $id ); ?>
        </form>
    <?php endif; ?>

    <script>
    (function(){
        var tbody = document.getElementById('gerance-poste-rows');
        var addBtn = document.getElementById('gerance-poste-add');
        var totals = [
            document.getElementById('gerance-poste-total'),
            document.getElementById('gerance-poste-total-foot')
        ].filter(Boolean);
        var rowIndex = tbody ? tbody.querySelectorAll('tr').length : 0;

        function parseVal(v) {
            if (!v) return 0;
            v = String(v).replace(/[\s'\u00a0]/g, '').replace(',', '.');
            var n = parseFloat(v);
            return isNaN(n) ? 0 : n;
        }
        function fmt(n) {
            return n.toFixed(2).replace('.', ',').replace(/\B(?=(\d{3})+(?!\d))/g, '\u00a0') + '\u00a0CHF';
        }
        function recompute() {
            var total = 0;
            tbody.querySelectorAll('.gerance-poste-montant').forEach(function(inp){
                total += parseVal(inp.value);
            });
            totals.forEach(function(el){ el.textContent = fmt(total); });
        }
        function wireRow(tr) {
            var del = tr.querySelector('.gerance-poste-del');
            if (del) del.addEventListener('click', function(){
                if (tbody.querySelectorAll('tr').length > 1) {
                    tr.remove();
                } else {
                    // Ne jamais laisser zéro ligne : on vide la dernière
                    tr.querySelectorAll('input').forEach(function(i){ i.value=''; });
                }
                recompute();
            });
            var m = tr.querySelector('.gerance-poste-montant');
            if (m) { m.addEventListener('input', recompute); m.addEventListener('blur', recompute); }
        }
        tbody.querySelectorAll('tr').forEach(wireRow);
        if (addBtn) addBtn.addEventListener('click', function(){
            var tr = document.createElement('tr');
            tr.innerHTML =
                '<td><input type="text" name="ligne['+rowIndex+'][libelle]" class="form-control form-control-sm" placeholder="Ex. Ramonage"></td>' +
                '<td><input type="text" name="ligne['+rowIndex+'][reference]" class="form-control form-control-sm" placeholder="N° pièce / facture"></td>' +
                '<td><div class="input-group input-group-sm"><input type="text" name="ligne['+rowIndex+'][montant]" class="form-control text-end gerance-poste-montant" inputmode="decimal" placeholder="0.00"><span class="input-group-text">CHF</span></div></td>' +
                '<td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger gerance-poste-del" title="Supprimer la ligne"><i class="bi bi-x-lg"></i></button></td>';
            tbody.appendChild(tr);
            wireRow(tr);
            rowIndex++;
            var first = tr.querySelector('input');
            if (first) first.focus();
        });
        recompute();
    })();
    </script>

    <?php
    return;
}

// ============================================================
// Liste des postes
// ============================================================

$filter_immeuble = isset( $_GET['immeuble_id'] ) ? absint( $_GET['immeuble_id'] ) : 0;
$postes = Gerance_DB::get_postes_charges( $filter_immeuble );

$immeubles = Gerance_DB::get_rows( 'immeubles', array(), 'nom ASC' );
$immeubles_map = array();
foreach ( $immeubles as $im ) { $immeubles_map[ (int) $im['id'] ] = $im; }

$cles_map = array();
foreach ( Gerance_DB::get_rows( 'cles_repartition', array(), 'nom ASC' ) as $c ) {
    $cles_map[ (int) $c['id'] ] = $c['nom'];
}
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h2 class="mb-0">Postes de charge</h2>
    <a href="<?php echo esc_url( Gerance_Frontend::url( 'postes', 'nouveau' ) ); ?>" class="btn btn-primary">
        <i class="bi bi-plus-lg"></i> Nouveau poste
    </a>
</div>

<p class="text-muted">
    Un poste de charge est une <em>facture équivalente</em> : un tableau de frais
    (libellé, référence, montant) dont la somme est ventilée par une clé de
    répartition, sans saisir de facture fournisseur. Ex. <em>Chauffage</em> =
    combustible + ramonage + entretien brûleur + électricité pompe-brûleur +
    frais administratifs. Les postes dont la date de référence tombe dans la
    période sont repris automatiquement par le décompte.
</p>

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

<?php if ( empty( $postes ) ) : ?>
    <div class="alert alert-info">
        <?php if ( $filter_immeuble ) : ?>
            Aucun poste pour cet immeuble.
        <?php else : ?>
            Aucun poste de charge n'est encore défini.
        <?php endif; ?>
        <a href="<?php echo esc_url( Gerance_Frontend::url( 'postes', 'nouveau' ) ); ?>">
            Créer le premier poste
        </a>.
    </div>
<?php else : ?>
    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th style="width:70px;">Compte</th>
                        <th>Poste</th>
                        <th>Immeuble</th>
                        <th>Date</th>
                        <th>Clé</th>
                        <th class="text-end">Lignes</th>
                        <th class="text-end">Total</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ( $postes as $p ) :
                        $pid = (int) $p['id'];
                        $lignes_p = Gerance_DB::get_lignes_poste( $pid );
                        $nb = count( $lignes_p );
                        $total = 0.0;
                        foreach ( $lignes_p as $lp ) { $total += (float) $lp['montant']; }
                        $imm = isset( $immeubles_map[ (int) $p['immeuble_id'] ] )
                            ? $immeubles_map[ (int) $p['immeuble_id'] ]['nom']
                            : '—';
                        $cle_nom = ! empty( $p['cle_repartition_id'] ) && isset( $cles_map[ (int) $p['cle_repartition_id'] ] )
                            ? $cles_map[ (int) $p['cle_repartition_id'] ]
                            : '';
                    ?>
                        <tr>
                            <td>
                                <?php if ( ! empty( $p['code'] ) ) : ?>
                                    <code><?php echo esc_html( $p['code'] ); ?></code>
                                <?php else : ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <a href="<?php echo esc_url( Gerance_Frontend::url( 'postes', 'modifier', $pid ) ); ?>">
                                    <?php echo esc_html( $p['nom'] ); ?>
                                </a>
                            </td>
                            <td><?php echo esc_html( $imm ); ?></td>
                            <td>
                                <?php if ( ! empty( $p['date_charge'] ) ) : ?>
                                    <?php echo esc_html( mysql2date( 'd.m.Y', $p['date_charge'] ) ); ?>
                                <?php else : ?>
                                    <span class="text-muted" title="Sans date : non repris dans les décomptes">—</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ( $cle_nom ) : ?>
                                    <span class="badge bg-light text-dark"><i class="bi bi-pie-chart"></i> <?php echo esc_html( $cle_nom ); ?></span>
                                <?php else : ?>
                                    <span class="badge bg-warning text-dark">non ventilé</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end"><?php echo (int) $nb; ?></td>
                            <td class="text-end fw-bold"><?php echo number_format( $total, 2, ',', "\xc2\xa0" ); ?></td>
                            <td class="text-end">
                                <a href="<?php echo esc_url( Gerance_Frontend::url( 'postes', 'modifier', $pid ) ); ?>"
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
