<?php
/**
 * Page Immeubles - CRUD.
 *
 * Actions supportées :
 *  /gerance/immeubles/                    → liste
 *  /gerance/immeubles/nouveau/            → formulaire création (GET) ou POST
 *  /gerance/immeubles/modifier/{id}/      → formulaire édition (GET) ou POST
 *  /gerance/immeubles/supprimer/{id}/     → POST suppression (avec garde-fous)
 *
 * @package Gerance
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$action = Gerance_Frontend::current_action();
$id = Gerance_Frontend::current_id();
$base_url = Gerance_Frontend::url( 'immeubles' );

// ============================================================
// Traitement des POST (création, modification, suppression)
// ============================================================

if ( Gerance_Form::is_post() ) {

    // -- Suppression ----------------------------------------
    if ( $action === 'supprimer' && $id ) {
        Gerance_Form::verify_nonce( 'delete_immeuble_' . $id, $base_url );

        $immeuble = Gerance_DB::get_row( 'immeubles', $id );
        if ( ! $immeuble ) {
            Gerance_Flash::error( 'Immeuble introuvable.' );
            wp_safe_redirect( $base_url );
            exit;
        }

        $nb_biens = Gerance_DB::count_biens_immeuble( $id );
        $nb_cles = Gerance_DB::count_cles_immeuble( $id );
        $nb_factures = Gerance_DB::count_factures_immeuble( $id );

        if ( $nb_biens > 0 || $nb_cles > 0 || $nb_factures > 0 ) {
            $msg = 'Impossible de supprimer cet immeuble : ';
            $deps = array();
            if ( $nb_biens > 0 ) $deps[] = $nb_biens . ' bien(s)';
            if ( $nb_cles > 0 ) $deps[] = $nb_cles . ' clé(s) de répartition';
            if ( $nb_factures > 0 ) $deps[] = $nb_factures . ' facture(s)';
            $msg .= implode( ', ', $deps ) . ' lié(s).';
            Gerance_Flash::error( $msg );
            wp_safe_redirect( Gerance_Frontend::url( 'immeubles', 'modifier', $id ) );
            exit;
        }

        Gerance_DB::replace_exercices_immeuble( $id, array() ); // purge exercices explicites
        Gerance_DB::delete( 'immeubles', $id );
        Gerance_Flash::success( 'Immeuble « ' . $immeuble['nom'] . ' » supprimé.' );
        wp_safe_redirect( $base_url );
        exit;
    }

    // -- Création / modification ----------------------------
    if ( in_array( $action, array( 'nouveau', 'modifier' ), true ) ) {
        $nonce_action = $action === 'nouveau' ? 'save_immeuble_new' : 'save_immeuble_' . $id;
        Gerance_Form::verify_nonce( $nonce_action, $base_url );

        $data = array(
            'nom'                => Gerance_Form::post( 'nom' ),
            'adresse'            => Gerance_Form::post( 'adresse' ),
            'code_postal'        => Gerance_Form::post( 'code_postal' ),
            'ville'              => Gerance_Form::post( 'ville' ),
            'pays'               => Gerance_Form::post( 'pays', 'Suisse' ),
            'n_parcelle'         => Gerance_Form::post( 'n_parcelle' ),
            'valeur_ecap'        => Gerance_Form::post_decimal( 'valeur_ecap' ),
            'indice_ecap'        => Gerance_Form::post( 'indice_ecap' ),
            'n_police_ecap'      => Gerance_Form::post( 'n_police_ecap' ),
            'date_construction'  => Gerance_Form::post( 'date_construction' ),
            'surface_totale_m2'  => Gerance_Form::post_decimal( 'surface_totale_m2' ),
            'exercice_mois_debut' => Gerance_Form::post_int( 'exercice_mois_debut' ) ?: 1,
            'exercice_jour_debut' => Gerance_Form::post_int( 'exercice_jour_debut' ) ?: 1,
            'frais_gestion_taux'  => (float) Gerance_Form::post_decimal( 'frais_gestion_taux' ),
            'proprietaires'      => Gerance_Form::post_textarea( 'proprietaires' ),
            'notes'              => Gerance_Form::post_textarea( 'notes' ),
            'visible'            => Gerance_Form::post_checkbox( 'visible' ),
        );

        $errors = Gerance_Validator::immeuble( $data );

        // Exercices explicites soumis (facultatifs). Chaque ligne non vide doit
        // porter les deux dates, cohérentes. Aucune ligne => mode ancre répétée.
        $ex_raw = isset( $_POST['ex'] ) && is_array( $_POST['ex'] ) ? $_POST['ex'] : array();
        $exercices_post = array();
        foreach ( $ex_raw as $row ) {
            $ed = isset( $row['date_debut'] ) ? sanitize_text_field( wp_unslash( $row['date_debut'] ) ) : '';
            $ef = isset( $row['date_fin'] )   ? sanitize_text_field( wp_unslash( $row['date_fin'] ) )   : '';
            $lib = isset( $row['libelle'] )   ? sanitize_text_field( wp_unslash( $row['libelle'] ) )     : '';
            $ed = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $ed ) ? $ed : '';
            $ef = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $ef ) ? $ef : '';
            if ( ! $ed && ! $ef && $lib === '' ) continue; // ligne vide ignorée
            if ( ! $ed || ! $ef ) {
                $errors['exercices'] = 'Chaque exercice renseigné doit porter une date de début ET de fin.';
            } elseif ( $ef < $ed ) {
                $errors['exercices'] = 'La fin d\'un exercice doit être postérieure ou égale à son début.';
            }
            $exercices_post[] = array( 'date_debut' => $ed, 'date_fin' => $ef, 'libelle' => $lib );
        }
        // Chevauchements entre exercices explicites (sur les lignes complètes).
        if ( empty( $errors['exercices'] ) ) {
            $complets = array_values( array_filter( $exercices_post, function ( $e ) { return $e['date_debut'] && $e['date_fin']; } ) );
            usort( $complets, function ( $a, $b ) { return strcmp( $a['date_debut'], $b['date_debut'] ); } );
            for ( $k = 1; $k < count( $complets ); $k++ ) {
                if ( $complets[ $k ]['date_debut'] <= $complets[ $k - 1 ]['date_fin'] ) {
                    $errors['exercices'] = 'Deux exercices se chevauchent : ' . $complets[ $k - 1 ]['date_debut'] . '→' . $complets[ $k - 1 ]['date_fin'] . ' et ' . $complets[ $k ]['date_debut'] . '→' . $complets[ $k ]['date_fin'] . '.';
                    break;
                }
            }
        }

        if ( empty( $errors ) ) {
            if ( $action === 'nouveau' ) {
                $new_id = Gerance_DB::insert( 'immeubles', $data );
                if ( $new_id ) {
                    Gerance_DB::replace_exercices_immeuble( $new_id, $exercices_post );
                    Gerance_Flash::success( 'Immeuble « ' . $data['nom'] . ' » créé.' );
                    wp_safe_redirect( Gerance_Frontend::url( 'immeubles', 'modifier', $new_id ) );
                    exit;
                }
                $err = Gerance_DB::last_error();
                Gerance_Flash::error( is_wp_error( $err ) ? $err->get_error_message() : 'Échec de la création.' );
            } else {
                Gerance_DB::update( 'immeubles', $id, $data );
                Gerance_DB::replace_exercices_immeuble( $id, $exercices_post );
                Gerance_Flash::success( 'Immeuble « ' . $data['nom'] . ' » mis à jour.' );
                wp_safe_redirect( Gerance_Frontend::url( 'immeubles', 'modifier', $id ) );
                exit;
            }
        }
        // Si erreurs : on tombe dans le rendu du formulaire (avec $errors et $data en mémoire)
    }
}

// ============================================================
// Dispatch GET (formulaire ou liste)
// ============================================================

if ( $action === 'nouveau' || $action === 'modifier' ) {
    // -- Préparation des données pour le formulaire --
    if ( $action === 'modifier' ) {
        $immeuble = Gerance_DB::get_row( 'immeubles', $id );
        if ( ! $immeuble ) {
            Gerance_Flash::error( 'Immeuble introuvable.' );
            wp_safe_redirect( $base_url );
            exit;
        }
        // Si POST en erreur, $data écrasera $immeuble pour repopulation
        if ( ! empty( $data ) ) {
            $immeuble = array_merge( $immeuble, $data );
        }
        $page_title = 'Modifier l\'immeuble';
    } else {
        // Création : valeurs par défaut
        $immeuble = isset( $data ) ? $data : array(
            'nom' => '', 'adresse' => '', 'code_postal' => '', 'ville' => '',
            'pays' => 'Suisse', 'n_parcelle' => '', 'valeur_ecap' => '',
            'indice_ecap' => '', 'n_police_ecap' => '', 'date_construction' => '',
            'surface_totale_m2' => '', 'proprietaires' => '', 'notes' => '',
            'exercice_mois_debut' => 1, 'exercice_jour_debut' => 1,
            'frais_gestion_taux' => 1.5,
            'visible' => 1,
        );
        $page_title = 'Nouvel immeuble';
    }
    if ( ! isset( $errors ) ) $errors = array();

    // Garde-fous pour affichage info
    $nb_biens = $action === 'modifier' ? Gerance_DB::count_biens_immeuble( $id ) : 0;
    $nb_cles = $action === 'modifier' ? Gerance_DB::count_cles_immeuble( $id ) : 0;
    $nb_factures = $action === 'modifier' ? Gerance_DB::count_factures_immeuble( $id ) : 0;
    $peut_supprimer = ( $nb_biens === 0 && $nb_cles === 0 && $nb_factures === 0 );
?>

<div class="gerance-header">
    <h1><?php echo esc_html( $page_title ); ?></h1>
    <p class="gerance-subtitle">
        <a href="<?php echo esc_url( $base_url ); ?>"><i class="bi bi-arrow-left"></i> Retour à la liste</a>
    </p>
</div>

<form method="post" class="gerance-form" novalidate>
    <?php Gerance_Form::nonce_field( $action === 'nouveau' ? 'save_immeuble_new' : 'save_immeuble_' . $id ); ?>

    <div class="gerance-section">
        <h2>Identification</h2>
        <div class="row g-3">
            <div class="col-md-8">
                <label class="form-label">Nom <span class="text-danger">*</span></label>
                <input type="text" name="nom" required maxlength="255"
                       value="<?php echo Gerance_Form::val( $immeuble['nom'] ); ?>"
                       class="<?php echo esc_attr( Gerance_Form::field_class( $errors, 'nom' ) ); ?>">
                <?php Gerance_Form::field_error( $errors, 'nom' ); ?>
                <div class="form-text">Ex : « Immeuble du Lac 12 » ou « Locatif Pierre-Long »</div>
            </div>
            <div class="col-md-4">
                <label class="form-label">N° parcelle</label>
                <input type="text" name="n_parcelle"
                       value="<?php echo Gerance_Form::val( $immeuble['n_parcelle'] ); ?>"
                       class="form-control">
            </div>
        </div>
    </div>

    <div class="gerance-section">
        <h2>Adresse</h2>
        <div class="row g-3">
            <div class="col-12">
                <label class="form-label">Rue</label>
                <input type="text" name="adresse"
                       value="<?php echo Gerance_Form::val( $immeuble['adresse'] ); ?>"
                       class="form-control" placeholder="Rue du Lac 12">
            </div>
            <div class="col-md-3">
                <label class="form-label">NPA</label>
                <input type="text" name="code_postal"
                       value="<?php echo Gerance_Form::val( $immeuble['code_postal'] ); ?>"
                       class="form-control" placeholder="2300">
            </div>
            <div class="col-md-5">
                <label class="form-label">Ville</label>
                <input type="text" name="ville"
                       value="<?php echo Gerance_Form::val( $immeuble['ville'] ); ?>"
                       class="form-control" placeholder="La Chaux-de-Fonds">
            </div>
            <div class="col-md-4">
                <label class="form-label">Pays</label>
                <input type="text" name="pays"
                       value="<?php echo Gerance_Form::val( $immeuble['pays'] ); ?>"
                       class="form-control">
            </div>
        </div>
    </div>

    <div class="gerance-section">
        <h2>Caractéristiques</h2>
        <div class="row g-3">
            <div class="col-md-3">
                <label class="form-label">Année de construction</label>
                <input type="text" name="date_construction" maxlength="10"
                       value="<?php echo Gerance_Form::val( $immeuble['date_construction'] ); ?>"
                       class="form-control" placeholder="1908">
            </div>
            <div class="col-md-3">
                <label class="form-label">Surface totale (m²)</label>
                <input type="text" name="surface_totale_m2" inputmode="decimal"
                       value="<?php echo Gerance_Form::val( $immeuble['surface_totale_m2'] ); ?>"
                       class="<?php echo esc_attr( Gerance_Form::field_class( $errors, 'surface_totale_m2' ) ); ?>">
                <?php Gerance_Form::field_error( $errors, 'surface_totale_m2' ); ?>
            </div>

            <div class="col-md-6">
                <label class="form-label">Début de l'exercice de charges</label>
                <?php
                $ex_mois = isset( $immeuble['exercice_mois_debut'] ) ? (int) $immeuble['exercice_mois_debut'] : 1;
                $ex_jour = isset( $immeuble['exercice_jour_debut'] ) ? (int) $immeuble['exercice_jour_debut'] : 1;
                if ( $ex_mois < 1 || $ex_mois > 12 ) $ex_mois = 1;
                if ( $ex_jour < 1 || $ex_jour > 31 ) $ex_jour = 1;
                $mois_noms = array( 1 => 'janvier', 'février', 'mars', 'avril', 'mai', 'juin',
                    'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre' );
                ?>
                <div class="row g-2">
                    <div class="col-5">
                        <div class="input-group">
                            <span class="input-group-text">Le</span>
                            <input type="number" name="exercice_jour_debut" min="1" max="31" step="1"
                                   value="<?php echo (int) $ex_jour; ?>"
                                   class="form-control text-end <?php echo esc_attr( Gerance_Form::field_class( $errors, 'exercice_jour_debut' ) ); ?>">
                        </div>
                        <?php Gerance_Form::field_error( $errors, 'exercice_jour_debut' ); ?>
                    </div>
                    <div class="col-7">
                        <select name="exercice_mois_debut"
                                class="form-select <?php echo esc_attr( Gerance_Form::field_class( $errors, 'exercice_mois_debut', '' ) ); ?>">
                            <?php foreach ( $mois_noms as $num => $lbl ) : ?>
                                <option value="<?php echo (int) $num; ?>" <?php echo Gerance_Form::selected( $num, $ex_mois ); ?>>
                                    <?php echo esc_html( ucfirst( $lbl ) ); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php Gerance_Form::field_error( $errors, 'exercice_mois_debut' ); ?>
                    </div>
                </div>
                <div class="form-text">
                    Point de départ de la période annuelle de charges (l'année est ignorée).
                    Ex. <strong>1<sup>er</sup> juillet</strong> pour un exercice de chauffe 01.07 → 30.06.
                    Laisser au <strong>1<sup>er</sup> janvier</strong> pour un exercice civil.
                    Les décomptes proposeront automatiquement cette période.
                </div>
            </div>

            <div class="col-md-6">
                <label class="form-label">Frais de gestion (%)</label>
                <?php $fg_taux = isset( $immeuble['frais_gestion_taux'] ) ? (float) $immeuble['frais_gestion_taux'] : 1.5; ?>
                <div class="input-group">
                    <input type="text" name="frais_gestion_taux" inputmode="decimal"
                           value="<?php echo esc_attr( rtrim( rtrim( number_format( $fg_taux, 2, '.', '' ), '0' ), '.' ) ); ?>"
                           class="form-control text-end <?php echo esc_attr( Gerance_Form::field_class( $errors, 'frais_gestion_taux' ) ); ?>">
                    <span class="input-group-text">%</span>
                </div>
                <?php Gerance_Form::field_error( $errors, 'frais_gestion_taux' ); ?>
                <div class="form-text">
                    Ajouté au décompte comme poste « Frais de gestion », calculé en pourcentage
                    des charges récupérables de chaque bien. <strong>0</strong> pour désactiver.
                </div>
            </div>
        </div>
    </div>

    <?php
    // Exercices explicites : repopulation POST > enregistrés > vide.
    if ( isset( $exercices_post ) && ! empty( $errors ) ) {
        $exercices_form = $exercices_post;
    } elseif ( $action === 'modifier' && $id ) {
        $exercices_form = Gerance_DB::get_exercices_immeuble( $id );
    } else {
        $exercices_form = array();
    }
    // Aperçu des exercices résolus (état enregistré) pour orienter la saisie.
    $apercu = null;
    if ( $action === 'modifier' && ! empty( $immeuble['id'] ) ) {
        $apercu = array(
            'etablir' => Gerance_DB::exercice_a_etablir( $immeuble ),
            'courant' => Gerance_DB::exercice_courant_periode( $immeuble ),
            'suivant' => Gerance_DB::exercice_suivant( $immeuble ),
        );
    }
    $ap_fmt = function ( $p ) {
        $j = (int) round( ( strtotime( $p['fin'] ) - strtotime( $p['debut'] ) ) / 86400 ) + 1;
        $s = date( 'd.m.Y', strtotime( $p['debut'] ) ) . ' → ' . date( 'd.m.Y', strtotime( $p['fin'] ) );
        $s .= $p['explicite'] ? ' · explicite' : ' · ancre';
        if ( $j < 360 ) $s .= ' · ' . $j . " j (pont)";
        return $s;
    };
    ?>
    <div class="gerance-section">
        <h2>Exercices de charges</h2>
        <?php if ( $apercu ) : ?>
        <div class="alert alert-light border small mb-3">
            <div class="fw-semibold mb-1">État actuel (résolu)</div>
            <div>N-1 · à établir : <code><?php echo esc_html( $ap_fmt( $apercu['etablir'] ) ); ?></code></div>
            <div>N&nbsp;&nbsp; · en cours&nbsp;&nbsp;&nbsp;: <code><?php echo esc_html( $ap_fmt( $apercu['courant'] ) ); ?></code></div>
            <div>N+1 · suivant&nbsp;&nbsp;&nbsp;: <code><?php echo esc_html( $ap_fmt( $apercu['suivant'] ) ); ?></code></div>
        </div>
        <?php endif; ?>

        <p class="form-text mt-0">
            Laisser <strong>vide</strong> pour suivre l'ancre ci-dessus, répétée chaque année (comportement par défaut).
            Renseigner des exercices explicites pour <strong>recaler</strong> la période : l'exercice
            <strong>en cours (N)</strong> peut faire <strong>moins de 12 mois</strong> (pont d'ajustement), et le dernier
            exercice que vous posez <strong>(N+1)</strong> devient la norme récurrente ensuite. Les exercices doivent être
            contigus et sans chevauchement.
        </p>
        <?php Gerance_Form::field_error( $errors, 'exercices' ); ?>

        <table class="table table-sm align-middle gerance-ex-table">
            <thead>
                <tr>
                    <th style="width:34%;">Libellé (facultatif)</th>
                    <th style="width:28%;">Début</th>
                    <th style="width:28%;">Fin</th>
                    <th style="width:10%;"></th>
                </tr>
            </thead>
            <tbody id="gerance-ex-tbody">
                <?php foreach ( $exercices_form as $i => $ex ) : ?>
                    <tr class="gerance-ex-row">
                        <td><input type="text" name="ex[<?php echo (int) $i; ?>][libelle]"
                                   value="<?php echo esc_attr( $ex['libelle'] ?? '' ); ?>"
                                   class="form-control form-control-sm" placeholder="Ex. Pont de recalage"></td>
                        <td><input type="date" name="ex[<?php echo (int) $i; ?>][date_debut]"
                                   value="<?php echo esc_attr( $ex['date_debut'] ?? '' ); ?>"
                                   class="form-control form-control-sm"></td>
                        <td><input type="date" name="ex[<?php echo (int) $i; ?>][date_fin]"
                                   value="<?php echo esc_attr( $ex['date_fin'] ?? '' ); ?>"
                                   class="form-control form-control-sm"></td>
                        <td class="text-center">
                            <button type="button" class="btn btn-sm btn-outline-danger gerance-ex-remove" title="Supprimer">
                                <i class="bi bi-x-lg"></i>
                            </button>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <button type="button" class="btn btn-sm btn-outline-primary" id="gerance-ex-add">
            <i class="bi bi-plus-lg"></i> Ajouter un exercice
        </button>
        <script>
        (function(){
            var tbody = document.getElementById('gerance-ex-tbody');
            var addBtn = document.getElementById('gerance-ex-add');
            if (!tbody || !addBtn) return;
            function attach(tr){
                var rm = tr.querySelector('.gerance-ex-remove');
                if (rm) rm.addEventListener('click', function(){ tr.remove(); });
            }
            addBtn.addEventListener('click', function(){
                var i = tbody.querySelectorAll('tr.gerance-ex-row').length;
                var tr = document.createElement('tr');
                tr.className = 'gerance-ex-row';
                tr.innerHTML =
                    '<td><input type="text" name="ex[' + i + '][libelle]" class="form-control form-control-sm" placeholder="Ex. Pont de recalage"></td>' +
                    '<td><input type="date" name="ex[' + i + '][date_debut]" class="form-control form-control-sm"></td>' +
                    '<td><input type="date" name="ex[' + i + '][date_fin]" class="form-control form-control-sm"></td>' +
                    '<td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger gerance-ex-remove"><i class="bi bi-x-lg"></i></button></td>';
                tbody.appendChild(tr);
                attach(tr);
            });
            tbody.querySelectorAll('tr.gerance-ex-row').forEach(attach);
        })();
        </script>
    </div>

    <div class="gerance-section">
        <h2>Assurance ECAP</h2>
        <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label">Valeur ECAP (CHF)</label>
                <input type="text" name="valeur_ecap" inputmode="decimal"
                       value="<?php echo Gerance_Form::val( $immeuble['valeur_ecap'] ); ?>"
                       class="<?php echo esc_attr( Gerance_Form::field_class( $errors, 'valeur_ecap' ) ); ?>">
                <?php Gerance_Form::field_error( $errors, 'valeur_ecap' ); ?>
            </div>
            <div class="col-md-3">
                <label class="form-label">Indice</label>
                <input type="text" name="indice_ecap"
                       value="<?php echo Gerance_Form::val( $immeuble['indice_ecap'] ); ?>"
                       class="form-control">
            </div>
            <div class="col-md-5">
                <label class="form-label">N° de police</label>
                <input type="text" name="n_police_ecap"
                       value="<?php echo Gerance_Form::val( $immeuble['n_police_ecap'] ); ?>"
                       class="form-control">
            </div>
        </div>
    </div>

    <div class="gerance-section">
        <h2>Propriétaires &amp; notes</h2>
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label">Propriétaires</label>
                <textarea name="proprietaires" rows="3" class="form-control"
                          placeholder="Ex : Guillaume Leroyer (50 %)&#10;Tang Lu (50 %)"><?php echo Gerance_Form::ta( $immeuble['proprietaires'] ); ?></textarea>
                <div class="form-text">Information libre — quote-parts informatives uniquement.</div>
            </div>
            <div class="col-md-6">
                <label class="form-label">Notes</label>
                <textarea name="notes" rows="3" class="form-control"><?php echo Gerance_Form::ta( $immeuble['notes'] ); ?></textarea>
            </div>
            <div class="col-12">
                <div class="form-check">
                    <input type="checkbox" name="visible" value="1" id="visible"
                           class="form-check-input"<?php echo Gerance_Form::checked( 1, isset( $immeuble['visible'] ) ? $immeuble['visible'] : 1 ); ?>>
                    <label for="visible" class="form-check-label">Immeuble actif (visible dans les listes)</label>
                </div>
            </div>
        </div>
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
                  action="<?php echo esc_url( Gerance_Frontend::url( 'immeubles', 'supprimer', $id ) ); ?>"
                  style="display:inline">
                <?php Gerance_Form::nonce_field( 'delete_immeuble_' . $id ); ?>
                <button type="submit" class="btn btn-outline-danger"
                        data-confirm="Supprimer définitivement cet immeuble ?">
                    <i class="bi bi-trash"></i> Supprimer cet immeuble
                </button>
            </form>
        <?php else : ?>
            <p class="text-muted">
                Suppression bloquée :
                <?php $deps = array();
                if ( $nb_biens > 0 ) $deps[] = '<strong>' . $nb_biens . '</strong> bien(s)';
                if ( $nb_cles > 0 ) $deps[] = '<strong>' . $nb_cles . '</strong> clé(s) de répartition';
                if ( $nb_factures > 0 ) $deps[] = '<strong>' . $nb_factures . '</strong> facture(s)';
                echo wp_kses_post( implode( ', ', $deps ) );
                ?> rattaché(e)(s).
                <br>Décochez « actif » pour le retirer des listes sans supprimer les données.
            </p>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php
    return;
}

// ============================================================
// Vue liste (action vide ou inconnue)
// ============================================================

$immeubles = Gerance_DB::get_rows( 'immeubles', array(), 'nom ASC' );
?>

<div class="gerance-header">
    <h1>Immeubles</h1>
    <p class="gerance-subtitle">Liste des immeubles gérés.</p>
</div>

<div class="gerance-toolbar">
    <a href="<?php echo esc_url( Gerance_Frontend::url( 'immeubles', 'nouveau' ) ); ?>" class="btn btn-primary">
        <i class="bi bi-plus-lg"></i> Nouvel immeuble
    </a>
</div>

<div class="gerance-section">
    <?php if ( empty( $immeubles ) ) : ?>
        <p class="text-muted mb-0">Aucun immeuble enregistré. <a href="<?php echo esc_url( Gerance_Frontend::url( 'immeubles', 'nouveau' ) ); ?>">Commencer la saisie</a>.</p>
    <?php else : ?>
        <table class="gerance-table">
            <thead>
                <tr>
                    <th>Nom</th>
                    <th>Adresse</th>
                    <th class="text-end">Biens</th>
                    <th class="text-end">Clés</th>
                    <th>État</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ( $immeubles as $im ) :
                    $url_edit = Gerance_Frontend::url( 'immeubles', 'modifier', $im['id'] );
                ?>
                    <tr>
                        <td><a href="<?php echo esc_url( $url_edit ); ?>"><strong><?php echo esc_html( $im['nom'] ); ?></strong></a></td>
                        <td>
                            <?php
                            $addr_parts = array_filter( array(
                                $im['adresse'],
                                trim( $im['code_postal'] . ' ' . $im['ville'] ),
                            ) );
                            echo esc_html( implode( ' — ', $addr_parts ) );
                            ?>
                        </td>
                        <td class="text-end"><?php echo (int) Gerance_DB::count_biens_immeuble( $im['id'] ); ?></td>
                        <td class="text-end"><?php echo (int) Gerance_DB::count_cles_immeuble( $im['id'] ); ?></td>
                        <td>
                            <?php if ( (int) $im['visible'] === 1 ) : ?>
                                <span class="badge bg-success">actif</span>
                            <?php else : ?>
                                <span class="badge bg-secondary">archivé</span>
                            <?php endif; ?>
                        </td>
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
