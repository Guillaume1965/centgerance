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
    'reprise'       => 'Reprise de gérance',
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
            'libelle'            => Gerance_Form::post( 'libelle' ),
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

    // -- Reprise de gérance : création groupée d'encaissements --------
    // Déclare des loyers/acomptes déjà encaissés par une ancienne gérance,
    // sans ligne bancaire (mode « reprise »), pour reconstituer le compte
    // de gestion sur une période antérieure à la reprise.
    if ( $action === 'reprise' ) {
        Gerance_Form::verify_nonce( 'reprise_enc', $base_url );

        $date_reprise = Gerance_Form::post_date( 'date_reprise' );
        if ( empty( $date_reprise ) ) $date_reprise = date( 'Y-m-d' );
        $note_reprise = Gerance_Form::post( 'note_reprise' );
        if ( $note_reprise === '' ) $note_reprise = 'Reprise de gérance';

        // Lignes soumises : tableau indexé par clé "bail-YYYY-MM".
        $lignes = isset( $_POST['ligne'] ) && is_array( $_POST['ligne'] ) ? $_POST['ligne'] : array();
        $selection = isset( $_POST['sel'] ) && is_array( $_POST['sel'] ) ? array_map( 'strval', (array) $_POST['sel'] ) : array();
        $selection = array_flip( $selection );

        $nb_ok = 0; $nb_skip = 0; $somme = 0.0;
        foreach ( $lignes as $cle => $l ) {
            // Ne traiter que les lignes cochées
            if ( ! isset( $selection[ (string) $cle ] ) ) continue;

            $bail_id = isset( $l['bail_id'] ) ? absint( $l['bail_id'] ) : 0;
            $mois    = isset( $l['mois'] ) ? sanitize_text_field( $l['mois'] ) : '';
            if ( ! $bail_id || ! preg_match( '/^\d{4}-(0[1-9]|1[0-2])$/', $mois ) ) { $nb_skip++; continue; }

            $loyer   = Gerance_Form::to_decimal( $l['loyer'] ?? '0' );
            $acompte = Gerance_Form::to_decimal( $l['acompte'] ?? '0' );
            $loyer   = $loyer === null ? 0 : (float) $loyer;
            $acompte = $acompte === null ? 0 : (float) $acompte;
            if ( $loyer <= 0 && $acompte <= 0 ) { $nb_skip++; continue; }

            // Garde-fou anti-doublon : ne pas recréer si un encaissement validé
            // existe déjà pour ce bail + ce mois.
            $deja = Gerance_DB::get_encaissements_enrichis( array(
                'bail_id'       => $bail_id,
                'mois_concerne' => $mois,
                'statut'        => 'valide',
            ) );
            if ( ! empty( $deja ) ) { $nb_skip++; continue; }

            $data = array(
                'bail_id'            => $bail_id,
                'date_ecriture'      => $date_reprise,
                'date_valeur_banque' => null,
                'mois_concerne'      => $mois,
                'montant_loyer'      => $loyer,
                'montant_acompte'    => $acompte,
                'montant_autres'     => 0,
                'mode'               => 'reprise',
                'reference_bancaire' => null,
                'note'               => $note_reprise,
                'statut'             => 'valide',
            );
            $errors = Gerance_Validator::encaissement( $data );
            if ( empty( $errors ) ) {
                Gerance_DB::insert( 'encaissements', $data );
                $nb_ok++;
                $somme += $loyer + $acompte;
            } else {
                $nb_skip++;
            }
        }

        if ( $nb_ok > 0 ) {
            Gerance_Flash::success( sprintf(
                '%d encaissement(s) de reprise enregistré(s) (total %s CHF)%s.',
                $nb_ok,
                number_format( $somme, 2, ',', "\xc2\xa0" ),
                $nb_skip ? sprintf( ' — %d ligne(s) ignorée(s) : déjà saisie(s), non cochée(s) ou montant nul', $nb_skip ) : ''
            ) );
        } else {
            Gerance_Flash::error( 'Aucun encaissement de reprise créé (lignes non cochées, déjà saisies ou montants nuls).' );
        }
        wp_safe_redirect( $base_url );
        exit;
    }

    // -- Écriture libre par locataire (encaissement/remboursement divers) -----
    // Tout mouvement ponctuel rattaché à un bail, hors loyer mensuel standard :
    // acompte de charges supplémentaire, complément/solde de décompte à encaisser,
    // ou remboursement au locataire (montant sortant).
    if ( $action === 'libre' ) {
        Gerance_Form::verify_nonce( 'ecriture_libre', $base_url );

        $bail_id  = Gerance_Form::post_int( 'bail_id' );
        $type     = Gerance_Form::post( 'type_ecriture', 'autre_encaissement' );
        $montant  = Gerance_Form::post_decimal( 'montant', 0 );
        $montant  = $montant === null ? 0 : abs( (float) $montant ); // saisi positif, le sens vient du type
        $libelle  = Gerance_Form::post( 'libelle' );

        // Mapping type → champ + signe
        $data = array(
            'bail_id'            => $bail_id,
            'date_ecriture'      => Gerance_Form::post_date( 'date_ecriture' ),
            'date_valeur_banque' => Gerance_Form::post_date( 'date_valeur_banque' ),
            'mois_concerne'      => Gerance_Form::post( 'mois_concerne' ),
            'montant_loyer'      => 0,
            'montant_acompte'    => 0,
            'montant_autres'     => 0,
            'mode'               => Gerance_Form::post( 'mode', 'virement' ),
            'reference_bancaire' => Gerance_Form::post( 'reference_bancaire' ),
            'libelle'            => $libelle,
            'note'               => Gerance_Form::post_textarea( 'note' ),
            'statut'             => Gerance_Form::post( 'statut', 'valide' ),
        );

        switch ( $type ) {
            case 'acompte_supplement':
                // Acompte de charges encaissé en plus → entre dans le décompte annuel
                $data['montant_acompte'] = $montant;
                break;
            case 'remboursement':
                // Montant rendu au locataire → sortant (négatif dans « autres »)
                $data['montant_autres'] = -$montant;
                break;
            case 'autre_encaissement':
            default:
                // Complément / solde de charges à payer, frais divers → entrant
                $data['montant_autres'] = $montant;
                break;
        }

        if ( empty( $data['date_ecriture'] ) ) $data['date_ecriture'] = date( 'Y-m-d' );
        if ( empty( $data['date_valeur_banque'] ) ) $data['date_valeur_banque'] = null;

        $errors = Gerance_Validator::encaissement( $data );
        if ( $libelle === '' ) {
            $errors['libelle'] = 'Un libellé est requis pour une écriture libre.';
        }

        if ( empty( $errors ) ) {
            $new_id = Gerance_DB::insert( 'encaissements', $data );
            Gerance_Flash::success( 'Écriture libre enregistrée.' );
            $return_bail = isset( $_POST['return_to_bail'] ) ? (int) $_POST['return_to_bail'] : 0;
            if ( $return_bail ) {
                wp_safe_redirect( Gerance_Frontend::url( 'baux', 'modifier', $return_bail ) );
            } else {
                wp_safe_redirect( Gerance_Frontend::url( 'encaissements', 'modifier', $new_id ) );
            }
            exit;
        }
        // En cas d'erreur : on retombe sur l'écran de saisie en réaffichant les valeurs.
        $libre_errors = $errors;
        $libre_values = array(
            'bail_id'       => $bail_id,
            'type_ecriture' => $type,
            'montant'       => $montant,
            'date_ecriture' => $data['date_ecriture'],
            'mois_concerne' => $data['mois_concerne'],
            'mode'          => $data['mode'],
            'reference_bancaire' => $data['reference_bancaire'],
            'libelle'       => $libelle,
            'note'          => $data['note'],
            'statut'        => $data['statut'],
        );
    }
}

// ============================================================
// Écran : Écriture libre par locataire
//   /gerance/encaissements/libre/?bail_id=..
// Encaissement/remboursement ponctuel hors loyer mensuel standard.
// ============================================================

if ( $action === 'libre' ) {

    $errors = isset( $libre_errors ) ? $libre_errors : array();
    $v = isset( $libre_values ) ? $libre_values : array(
        'bail_id'            => isset( $_GET['bail_id'] ) ? absint( $_GET['bail_id'] ) : 0,
        'type_ecriture'      => 'autre_encaissement',
        'montant'            => '',
        'date_ecriture'      => date( 'Y-m-d' ),
        'mois_concerne'      => '',
        'mode'               => 'virement',
        'reference_bancaire' => '',
        'libelle'            => '',
        'note'               => '',
        'statut'             => 'valide',
    );

    $baux = Gerance_DB::get_baux_enrichis();

    $types_ecriture = array(
        'autre_encaissement' => 'Encaissement divers — le locataire paie (complément / solde de charges, frais…)',
        'acompte_supplement' => 'Acompte de charges supplémentaire — encaissé, entre dans le décompte annuel',
        'remboursement'      => 'Remboursement au locataire — montant rendu (trop-perçu, solde en sa faveur)',
    );
    ?>

    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="mb-0">Écriture libre</h2>
        <a href="<?php echo esc_url( $base_url ); ?>" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> Retour aux encaissements
        </a>
    </div>

    <div class="alert alert-info">
        Enregistre un mouvement ponctuel rattaché à un locataire, hors loyer mensuel :
        acompte de charges supplémentaire, complément ou solde de décompte à encaisser, ou
        <strong>remboursement</strong> au locataire. Le montant se saisit toujours en positif ;
        le sens (entrant ou sortant) est déterminé par le type d'écriture. Ces écritures
        n'affectent pas le suivi de retard de loyer.
    </div>

    <form method="post" action="<?php echo esc_url( Gerance_Frontend::url( 'encaissements', 'libre' ) ); ?>">
        <?php Gerance_Form::nonce_field( 'ecriture_libre' ); ?>

        <div class="card">
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Bail / locataire <span class="text-danger">*</span></label>
                        <select name="bail_id" class="form-select <?php echo Gerance_Form::field_class( $errors, 'bail_id', '' ); ?>">
                            <option value="">— Sélectionner —</option>
                            <?php foreach ( $baux as $b ) :
                                $nom = trim( ( $b['personne_prenom'] ?? '' ) . ' ' . ( $b['personne_nom'] ?? '' ) );
                                $lbl = ( $nom ?: '—' ) . ' · ' . ( $b['bien_designation'] ?? '' )
                                     . ( ! empty( $b['immeuble_nom'] ) ? ' (' . $b['immeuble_nom'] . ')' : '' );
                            ?>
                                <option value="<?php echo (int) $b['id']; ?>" <?php echo Gerance_Form::selected( (int) $b['id'], (int) $v['bail_id'] ); ?>>
                                    <?php echo esc_html( $lbl ); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php Gerance_Form::field_error( $errors, 'bail_id' ); ?>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Type d'écriture <span class="text-danger">*</span></label>
                        <select name="type_ecriture" class="form-select">
                            <?php foreach ( $types_ecriture as $val => $lab ) : ?>
                                <option value="<?php echo esc_attr( $val ); ?>" <?php echo Gerance_Form::selected( $val, $v['type_ecriture'] ); ?>>
                                    <?php echo esc_html( $lab ); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Montant (CHF) <span class="text-danger">*</span></label>
                        <input type="text" inputmode="decimal" name="montant"
                               value="<?php echo Gerance_Form::val( $v['montant'] ); ?>"
                               class="form-control text-end <?php echo Gerance_Form::field_class( $errors, 'montant_loyer', '' ); ?>"
                               placeholder="0.00">
                        <?php Gerance_Form::field_error( $errors, 'montant_loyer' ); ?>
                        <small class="text-muted">Toujours positif.</small>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Date d'écriture <span class="text-danger">*</span></label>
                        <input type="date" name="date_ecriture"
                               value="<?php echo Gerance_Form::val( $v['date_ecriture'] ); ?>"
                               class="form-control">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Mois concerné</label>
                        <input type="text" name="mois_concerne" maxlength="7"
                               value="<?php echo Gerance_Form::val( $v['mois_concerne'] ); ?>"
                               class="form-control <?php echo Gerance_Form::field_class( $errors, 'mois_concerne', '' ); ?>"
                               placeholder="AAAA-MM (facultatif)">
                        <?php Gerance_Form::field_error( $errors, 'mois_concerne' ); ?>
                    </div>

                    <div class="col-12">
                        <label class="form-label">Libellé <span class="text-danger">*</span></label>
                        <input type="text" name="libelle" maxlength="255"
                               value="<?php echo Gerance_Form::val( $v['libelle'] ); ?>"
                               class="form-control <?php echo Gerance_Form::field_class( $errors, 'libelle', '' ); ?>"
                               placeholder="Ex. : remboursement solde décompte 2025, acompte de charges supplémentaire...">
                        <?php Gerance_Form::field_error( $errors, 'libelle' ); ?>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Mode</label>
                        <select name="mode" class="form-select">
                            <?php foreach ( $modes_paiement as $val => $lab ) : ?>
                                <option value="<?php echo esc_attr( $val ); ?>" <?php echo Gerance_Form::selected( $val, $v['mode'] ); ?>>
                                    <?php echo esc_html( $lab ); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Référence</label>
                        <input type="text" name="reference_bancaire" maxlength="100"
                               value="<?php echo Gerance_Form::val( $v['reference_bancaire'] ); ?>"
                               class="form-control">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Statut</label>
                        <select name="statut" class="form-select">
                            <?php foreach ( $statuts_enc as $val => $lab ) : ?>
                                <option value="<?php echo esc_attr( $val ); ?>" <?php echo Gerance_Form::selected( $val, $v['statut'] ); ?>>
                                    <?php echo esc_html( $lab ); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-12">
                        <label class="form-label">Note</label>
                        <textarea name="note" rows="2" class="form-control"><?php echo Gerance_Form::ta( $v['note'] ); ?></textarea>
                    </div>
                </div>
            </div>
        </div>

        <div class="gerance-form-actions mt-3">
            <button type="submit" class="btn btn-primary">
                <i class="bi bi-check-lg"></i> Enregistrer l'écriture
            </button>
            <a href="<?php echo esc_url( $base_url ); ?>" class="btn btn-outline-secondary">Annuler</a>
        </div>
    </form>

    <?php
    return;
}

// ============================================================
// Écran : Reprise de gérance (saisie groupée)
//   /gerance/encaissements/reprise/?immeuble=..&annee_debut=..&mois_debut_num=..&..
// Génère la grille des loyers/acomptes à déclarer comme encaissés (mode reprise)
// sur une période antérieure à la reprise, sans ligne bancaire.
// ============================================================

if ( $action === 'reprise' ) {

    $immeubles = Gerance_DB::get_immeubles();
    $f_immeuble = isset( $_GET['immeuble'] ) ? absint( $_GET['immeuble'] ) : 0;

    // Composition des mois début / fin (année + mois éclatés, avec valeurs par défaut)
    $annee_c = (int) date( 'Y' );
    $ad = isset( $_GET['annee_debut'] )    ? absint( $_GET['annee_debut'] )    : $annee_c;
    $md = isset( $_GET['mois_debut_num'] ) ? absint( $_GET['mois_debut_num'] ) : 1;
    $af = isset( $_GET['annee_fin'] )      ? absint( $_GET['annee_fin'] )      : $annee_c;
    $mf = isset( $_GET['mois_fin_num'] )   ? absint( $_GET['mois_fin_num'] )   : (int) date( 'n' );
    if ( $md < 1 || $md > 12 ) $md = 1;
    if ( $mf < 1 || $mf > 12 ) $mf = 12;
    $mois_debut = sprintf( '%04d-%02d', $ad, $md );
    $mois_fin   = sprintf( '%04d-%02d', $af, $mf );
    if ( $mois_fin < $mois_debut ) { $mois_fin = $mois_debut; $af = $ad; $mf = $md; }

    // Liste des mois de la période (garde-fou : 18 mois max)
    $mois_list = array();
    $cursor = new DateTime( $mois_debut . '-01' );
    $stop   = new DateTime( $mois_fin . '-01' );
    while ( $cursor <= $stop ) {
        $mois_list[] = $cursor->format( 'Y-m' );
        $cursor->modify( '+1 month' );
        if ( count( $mois_list ) > 18 ) break;
    }

    $date_reprise = isset( $_GET['date_reprise'] ) ? sanitize_text_field( $_GET['date_reprise'] ) : date( 'Y-m-d' );
    if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date_reprise ) ) $date_reprise = date( 'Y-m-d' );
    $note_reprise = isset( $_GET['note_reprise'] ) ? sanitize_text_field( $_GET['note_reprise'] ) : 'Reprise de gérance';

    // Baux concernés (tous statuts : un bail résilié a pu être actif sur la période)
    $filtres_baux = array();
    if ( $f_immeuble ) $filtres_baux['immeuble_id'] = $f_immeuble;
    $baux = Gerance_DB::get_baux_enrichis( $filtres_baux );

    $mois_fr = array(
        1 => 'Janvier', 2 => 'Février', 3 => 'Mars', 4 => 'Avril', 5 => 'Mai', 6 => 'Juin',
        7 => 'Juillet', 8 => 'Août', 9 => 'Septembre', 10 => 'Octobre', 11 => 'Novembre', 12 => 'Décembre',
    );
    $annees_dispo = range( $annee_c - 3, $annee_c + 1 );

    // Construction des lignes (bail × mois actif), avec détection des doublons déjà saisis
    $grille = array();
    $nb_lignes_new = 0;
    foreach ( $baux as $b ) {
        $entree = $b['date_entree'] ?? null;
        $sortie = ! empty( $b['date_sortie'] ) ? $b['date_sortie'] : null;
        foreach ( $mois_list as $m ) {
            $premier = $m . '-01';
            $dernier = date( 'Y-m-t', strtotime( $premier ) );
            // Bail actif ce mois-là ?
            if ( $entree && $entree > $dernier ) continue;
            if ( $sortie && $sortie < $premier ) continue;

            $deja = Gerance_DB::get_encaissements_enrichis( array(
                'bail_id'       => $b['id'],
                'mois_concerne' => $m,
                'statut'        => 'valide',
            ) );
            $deja_saisi = ! empty( $deja );
            if ( ! $deja_saisi ) $nb_lignes_new++;

            $grille[] = array(
                'cle'         => $b['id'] . '-' . $m,
                'bail_id'     => (int) $b['id'],
                'mois'        => $m,
                'locataire'   => trim( ( $b['personne_prenom'] ?? '' ) . ' ' . ( $b['personne_nom'] ?? '' ) ),
                'bien'        => $b['bien_designation'] ?? '',
                'immeuble'    => $b['immeuble_nom'] ?? '',
                'loyer'       => (float) $b['loyer_mensuel_net'],
                'acompte'     => (float) $b['acompte_mensuel_charges'],
                'deja_saisi'  => $deja_saisi,
            );
        }
    }
    ?>

    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="mb-0">Reprise de gérance — saisie groupée</h2>
        <a href="<?php echo esc_url( $base_url ); ?>" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> Retour aux encaissements
        </a>
    </div>

    <div class="alert alert-info">
        Déclare comme <strong>encaissés</strong> les loyers et acomptes de charges déjà perçus par une
        ancienne gérance, <strong>sans ligne bancaire</strong> sur votre compte (mode « Reprise de gérance »).
        Indispensable pour reconstituer un compte de gestion complet lors d'une reprise en cours d'exercice.
        Les mois déjà saisis (encaissement validé existant) sont signalés et décochés pour éviter les doublons.
    </div>

    <!-- Sélecteur de période / immeuble (GET → réactualise la grille) -->
    <form method="get" action="<?php echo esc_url( Gerance_Frontend::url( 'encaissements', 'reprise' ) ); ?>" class="card mb-3">
        <div class="card-body">
            <div class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label class="form-label mb-1 fw-bold">Immeuble</label>
                    <select name="immeuble" class="form-select">
                        <option value="0">— Tous —</option>
                        <?php foreach ( $immeubles as $im ) : ?>
                            <option value="<?php echo (int) $im['id']; ?>" <?php selected( $f_immeuble, (int) $im['id'] ); ?>>
                                <?php echo esc_html( $im['nom'] ); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label mb-1 fw-bold">Du mois de</label>
                    <div class="d-flex gap-2">
                        <select name="mois_debut_num" class="form-select">
                            <?php foreach ( $mois_fr as $n => $lib ) : ?>
                                <option value="<?php echo $n; ?>" <?php selected( $md, $n ); ?>><?php echo $lib; ?></option>
                            <?php endforeach; ?>
                        </select>
                        <select name="annee_debut" class="form-select" style="max-width:100px;">
                            <?php foreach ( $annees_dispo as $a ) : ?>
                                <option value="<?php echo $a; ?>" <?php selected( $ad, $a ); ?>><?php echo $a; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="col-md-3">
                    <label class="form-label mb-1 fw-bold">Au mois de <small class="text-muted fw-normal">(inclus)</small></label>
                    <div class="d-flex gap-2">
                        <select name="mois_fin_num" class="form-select">
                            <?php foreach ( $mois_fr as $n => $lib ) : ?>
                                <option value="<?php echo $n; ?>" <?php selected( $mf, $n ); ?>><?php echo $lib; ?></option>
                            <?php endforeach; ?>
                        </select>
                        <select name="annee_fin" class="form-select" style="max-width:100px;">
                            <?php foreach ( $annees_dispo as $a ) : ?>
                                <option value="<?php echo $a; ?>" <?php selected( $af, $a ); ?>><?php echo $a; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="col-md-3">
                    <button type="submit" class="btn btn-outline-primary w-100">
                        <i class="bi bi-arrow-repeat"></i> Actualiser la grille
                    </button>
                </div>
            </div>
        </div>
    </form>

    <?php if ( empty( $grille ) ) : ?>
        <div class="alert alert-warning">
            Aucun bail actif sur la période sélectionnée<?php echo $f_immeuble ? ' pour cet immeuble' : ''; ?>.
        </div>
    <?php else : ?>

    <!-- Grille de reprise (POST → création groupée) -->
    <form method="post" action="<?php echo esc_url( Gerance_Frontend::url( 'encaissements', 'reprise' ) ); ?>">
        <?php Gerance_Form::nonce_field( 'reprise_enc' ); ?>

        <div class="card mb-3">
            <div class="card-body">
                <div class="row g-3 align-items-end">
                    <div class="col-md-4">
                        <label class="form-label mb-1 fw-bold">Date d'écriture (date de reprise)</label>
                        <input type="date" name="date_reprise" value="<?php echo esc_attr( $date_reprise ); ?>" class="form-control">
                        <small class="text-muted">Appliquée à toutes les lignes. Doit tomber dans l'exercice du compte de gestion visé.</small>
                    </div>
                    <div class="col-md-8">
                        <label class="form-label mb-1 fw-bold">Libellé / note</label>
                        <input type="text" name="note_reprise" maxlength="255" value="<?php echo esc_attr( $note_reprise ); ?>" class="form-control">
                    </div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <strong><i class="bi bi-list-check"></i> Lignes à reprendre (<?php echo (int) $nb_lignes_new; ?> nouvelle(s))</strong>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="rep-all">Tout cocher</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="rep-none">Tout décocher</button>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-hover mb-0 align-middle">
                    <thead>
                        <tr>
                            <th style="width:40px;" class="text-center">
                                <input type="checkbox" id="rep-master" class="form-check-input" checked>
                            </th>
                            <th>Locataire / bien</th>
                            <th>Mois</th>
                            <th class="text-end" style="width:130px;">Loyer net</th>
                            <th class="text-end" style="width:130px;">Acompte charges</th>
                            <th class="text-end" style="width:120px;">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ( $grille as $g ) :
                            $cle = $g['cle'];
                            $total_ligne = $g['loyer'] + $g['acompte'];
                        ?>
                            <tr class="<?php echo $g['deja_saisi'] ? 'table-secondary' : ''; ?>">
                                <td class="text-center">
                                    <input type="checkbox" name="sel[]" value="<?php echo esc_attr( $cle ); ?>"
                                           class="form-check-input rep-check"
                                           <?php echo $g['deja_saisi'] ? '' : 'checked'; ?>>
                                </td>
                                <td>
                                    <strong><?php echo esc_html( $g['locataire'] ?: '—' ); ?></strong>
                                    <div class="text-muted small">
                                        <?php echo esc_html( $g['bien'] ); ?>
                                        <?php echo $g['immeuble'] ? ' · ' . esc_html( $g['immeuble'] ) : ''; ?>
                                    </div>
                                    <?php if ( $g['deja_saisi'] ) : ?>
                                        <span class="badge bg-secondary">Déjà saisi</span>
                                    <?php endif; ?>
                                    <input type="hidden" name="ligne[<?php echo esc_attr( $cle ); ?>][bail_id]" value="<?php echo (int) $g['bail_id']; ?>">
                                    <input type="hidden" name="ligne[<?php echo esc_attr( $cle ); ?>][mois]" value="<?php echo esc_attr( $g['mois'] ); ?>">
                                </td>
                                <td><?php echo esc_html( Gerance_QR_Bill::mois_label_public( $g['mois'] ) ); ?></td>
                                <td class="text-end">
                                    <input type="text" inputmode="decimal"
                                           name="ligne[<?php echo esc_attr( $cle ); ?>][loyer]"
                                           value="<?php echo esc_attr( number_format( $g['loyer'], 2, '.', '' ) ); ?>"
                                           class="form-control form-control-sm text-end rep-amount">
                                </td>
                                <td class="text-end">
                                    <input type="text" inputmode="decimal"
                                           name="ligne[<?php echo esc_attr( $cle ); ?>][acompte]"
                                           value="<?php echo esc_attr( number_format( $g['acompte'], 2, '.', '' ) ); ?>"
                                           class="form-control form-control-sm text-end rep-amount">
                                </td>
                                <td class="text-end fw-bold rep-total"><?php echo number_format( $total_ligne, 2, ',', "\xc2\xa0" ); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="card-footer d-flex justify-content-between align-items-center">
                <span class="text-muted small">
                    Total sélectionné : <strong id="rep-grand-total">—</strong>
                </span>
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-check2-circle"></i> Enregistrer les encaissements de reprise
                </button>
            </div>
        </div>
    </form>

    <script>
    (function(){
        var master = document.getElementById('rep-master');
        var checks = document.querySelectorAll('.rep-check');
        function parseNum(v){ if(!v) return 0; v=String(v).replace(/[\s'\u00a0]/g,'').replace(',','.'); var n=parseFloat(v); return isNaN(n)?0:n; }
        function recompute(){
            var grand = 0;
            document.querySelectorAll('tbody tr').forEach(function(tr){
                var chk = tr.querySelector('.rep-check');
                var amts = tr.querySelectorAll('.rep-amount');
                var tot = 0;
                amts.forEach(function(a){ tot += parseNum(a.value); });
                var cell = tr.querySelector('.rep-total');
                if (cell) cell.textContent = tot.toFixed(2).replace('.', ',');
                if (chk && chk.checked) grand += tot;
            });
            var gt = document.getElementById('rep-grand-total');
            if (gt) gt.textContent = grand.toFixed(2).replace('.', ',') + ' CHF';
        }
        if (master) master.addEventListener('change', function(){ checks.forEach(function(c){ c.checked = master.checked; }); recompute(); });
        var bAll = document.getElementById('rep-all'), bNone = document.getElementById('rep-none');
        if (bAll) bAll.addEventListener('click', function(){ checks.forEach(function(c){ c.checked = true; }); if(master) master.checked = true; recompute(); });
        if (bNone) bNone.addEventListener('click', function(){ checks.forEach(function(c){ c.checked = false; }); if(master) master.checked = false; recompute(); });
        document.querySelectorAll('.rep-amount').forEach(function(i){ i.addEventListener('input', recompute); });
        checks.forEach(function(c){ c.addEventListener('change', recompute); });
        recompute();
    })();
    </script>

    <?php endif; ?>

    <?php
    return;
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
            'libelle'            => '',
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
                        <label class="form-label">Libellé</label>
                        <input type="text" name="libelle" maxlength="255"
                               value="<?php echo Gerance_Form::val( $entity['libelle'] ?? '' ); ?>"
                               class="form-control"
                               placeholder="Ex. : acompte de charges supplémentaire, remboursement solde décompte 2025...">
                        <small class="text-muted">Intitulé de l'écriture (utile surtout pour les écritures libres et remboursements).</small>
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
      WHERE " . Gerance_Tenant::cond() . "
      ORDER BY y DESC"
);
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h2 class="mb-0">Encaissements</h2>
    <div class="d-flex gap-2">
        <a href="<?php echo esc_url( Gerance_Frontend::url( 'encaissements', 'reprise' ) ); ?>" class="btn btn-outline-primary">
            <i class="bi bi-arrow-left-right"></i> Reprise de gérance
        </a>
        <a href="<?php echo esc_url( Gerance_Frontend::url( 'encaissements', 'libre' ) ); ?>" class="btn btn-outline-primary">
            <i class="bi bi-pencil-square"></i> Écriture libre
        </a>
        <a href="<?php echo esc_url( Gerance_Frontend::url( 'encaissements', 'nouveau' ) ); ?>" class="btn btn-primary">
            <i class="bi bi-plus-lg"></i> Nouvel encaissement
        </a>
    </div>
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
                                <?php if ( ! empty( $e['libelle'] ) ) : ?>
                                    <div class="small"><em><?php echo esc_html( $e['libelle'] ); ?></em></div>
                                <?php endif; ?>
                                <?php if ( (float) $e['montant_autres'] < -0.005 ) : ?>
                                    <span class="badge bg-info text-dark">Remboursement</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end"><?php echo number_format( (float) $e['montant_loyer'], 2, ',', "\xc2\xa0" ); ?></td>
                            <td class="text-end"><?php echo number_format( (float) $e['montant_acompte'], 2, ',', "\xc2\xa0" ); ?></td>
                            <td class="text-end <?php echo (float) $e['montant_autres'] < -0.005 ? 'text-danger' : ''; ?>"><?php echo number_format( (float) $e['montant_autres'], 2, ',', "\xc2\xa0" ); ?></td>
                            <td class="text-end fw-bold <?php echo $tot < -0.005 ? 'text-danger' : ''; ?>"><?php echo number_format( $tot, 2, ',', "\xc2\xa0" ); ?></td>
                            <td><?php echo esc_html( $modes_paiement[ $e['mode'] ] ?? $e['mode'] ); ?></td>
                            <td><span class="badge <?php echo $cls; ?>"><?php echo esc_html( $statuts_enc[ $e['statut'] ] ?? $e['statut'] ); ?></span></td>
                            <td class="text-end">
                                <div class="btn-group btn-group-sm" role="group">
                                    <?php if ( $e['statut'] === 'valide' && ! empty( $e['bail_id'] ) ) : ?>
                                        <a href="<?php echo esc_url( add_query_arg( 'enc', (int) $e['id'], Gerance_Frontend::url( 'loyers', 'quittance', $e['bail_id'] ) ) ); ?>"
                                           target="_blank"
                                           class="btn btn-sm btn-outline-success"
                                           title="Éditer la quittance (facture acquittée) de cet encaissement">
                                            <i class="bi bi-receipt"></i>
                                        </a>
                                    <?php endif; ?>
                                    <a href="<?php echo esc_url( Gerance_Frontend::url( 'encaissements', 'modifier', $e['id'] ) ); ?>"
                                       class="btn btn-sm btn-outline-primary">
                                        <i class="bi bi-pencil"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>
