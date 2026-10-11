<?php
/**
 * Page Export Excel — Génération de fichiers .xlsx pour fiscaliste/comptable.
 *
 * Actions :
 *  /gerance/export/                  → formulaire de paramétrage
 *  /gerance/export/download/         → POST, génère et streame le fichier
 *
 * Contenu du fichier produit (5 feuilles) :
 *  - Compte d'exploitation : recettes / charges / résultat
 *  - Suivi locataires : par bail avec retards
 *  - Ventilation charges : par catégorie fournisseur
 *  - Journal encaissements : toutes les écritures de la période
 *  - Journal factures : toutes les factures de la période
 *
 * @package Gerance
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$action = Gerance_Frontend::current_action();
$base_url = Gerance_Frontend::url( 'export' );

$immeubles = Gerance_DB::get_rows( 'immeubles', array(), 'nom ASC' );
$annee_courante = (int) date( 'Y' );
$annees_dispo = range( $annee_courante - 3, $annee_courante + 1 );

// ============================================================
// POST download
// ============================================================

if ( Gerance_Form::is_post() && $action === 'download' ) {
    Gerance_Form::verify_nonce( 'gerance_export_xlsx', $base_url );

    $immeuble_id = Gerance_Form::post_int( 'immeuble_id' );
    $annee = Gerance_Form::post_int( 'annee', $annee_courante );
    if ( ! $immeuble_id ) {
        Gerance_Flash::error( 'Sélectionnez un immeuble.' );
        wp_safe_redirect( $base_url );
        exit;
    }

    $immeuble = Gerance_DB::get_row( 'immeubles', $immeuble_id );
    if ( ! $immeuble ) {
        Gerance_Flash::error( 'Immeuble introuvable.' );
        wp_safe_redirect( $base_url );
        exit;
    }

    $date_debut = $annee . '-01-01';
    $date_fin   = $annee . '-12-31';

    $writer = new Gerance_XLSX_Writer();

    // ============================================================
    // Feuille 1 : Compte d'exploitation
    // ============================================================
    $exploitation = Gerance_DB::compte_exploitation( $immeuble_id, $date_debut, $date_fin );
    $rows = array();
    $rows[] = array(
        array( 'value' => "Compte d'exploitation $annee — " . $immeuble['nom'], 'type' => 'header' ),
        array( 'value' => 'Montant (CHF)', 'type' => 'header' ),
    );
    $rows[] = array( 'Loyers nets encaissés', array( 'value' => $exploitation['recettes_loyers'], 'type' => 'money' ) );
    $rows[] = array( 'Acomptes charges encaissés', array( 'value' => $exploitation['recettes_acomptes'], 'type' => 'money' ) );
    $rows[] = array( 'Autres recettes', array( 'value' => $exploitation['recettes_autres'], 'type' => 'money' ) );
    $rows[] = array( 'TOTAL RECETTES', array( 'value' => $exploitation['recettes_total'], 'type' => 'money' ) );
    $rows[] = array( '', '' ); // ligne vide
    $rows[] = array( 'Charges récupérables (refacturées via décompte)', array( 'value' => $exploitation['charges_recuperables'], 'type' => 'money' ) );
    $rows[] = array( 'Charges non récupérables (à charge propriétaire)', array( 'value' => $exploitation['charges_non_recuperables'], 'type' => 'money' ) );
    $rows[] = array( 'TOTAL CHARGES', array( 'value' => $exploitation['charges_total'], 'type' => 'money' ) );
    $rows[] = array( '', '' );
    $rows[] = array( 'RÉSULTAT BRUT D\'EXPLOITATION', array( 'value' => $exploitation['resultat_brut'], 'type' => 'money' ) );
    $rows[] = array( '(Recettes − charges non récupérables)', '' );
    $writer->add_sheet( 'Compte exploitation', $rows, array( 55, 22 ) );

    // ============================================================
    // Feuille 2 : Suivi locataires
    // ============================================================
    $recap_baux = Gerance_DB::recap_encaissements_par_bail( $immeuble_id, $date_debut, $date_fin );
    $rows = array();
    $rows[] = array(
        array( 'value' => 'Bien', 'type' => 'header' ),
        array( 'value' => 'Locataire', 'type' => 'header' ),
        array( 'value' => 'Période début', 'type' => 'header' ),
        array( 'value' => 'Période fin', 'type' => 'header' ),
        array( 'value' => 'Loyer/mois', 'type' => 'header' ),
        array( 'value' => 'Acompte/mois', 'type' => 'header' ),
        array( 'value' => 'Total/mois', 'type' => 'header' ),
        array( 'value' => 'Nb mois', 'type' => 'header' ),
        array( 'value' => 'Attendu', 'type' => 'header' ),
        array( 'value' => 'Encaissé', 'type' => 'header' ),
        array( 'value' => 'Solde', 'type' => 'header' ),
        array( 'value' => 'Dernier paiement', 'type' => 'header' ),
        array( 'value' => 'Statut', 'type' => 'header' ),
    );
    $statuts_labels = array(
        'a_jour' => 'À jour', 'avance' => 'Avance',
        'retard_leger' => 'Retard léger', 'retard_1_mois' => 'Retard ~1 mois',
        'retard_2_3_mois' => 'Retard 2-3 mois', 'retard_grave' => 'Retard grave',
    );
    foreach ( $recap_baux as $r ) {
        $nom_loc = trim( ( $r['bail']['personne_prenom'] ?? '' ) . ' ' . ( $r['bail']['personne_nom'] ?? '' ) );
        $rows[] = array(
            $r['bail']['bien_designation'] ?? '—',
            $nom_loc ?: '—',
            array( 'value' => $r['periode_debut'], 'type' => 'date' ),
            array( 'value' => $r['periode_fin'], 'type' => 'date' ),
            array( 'value' => $r['loyer_mensuel'], 'type' => 'money' ),
            array( 'value' => $r['acompte_mensuel'], 'type' => 'money' ),
            array( 'value' => $r['mensuel'], 'type' => 'money' ),
            array( 'value' => $r['nb_mois_attendu'], 'type' => 'number' ),
            array( 'value' => $r['total_du'], 'type' => 'money' ),
            array( 'value' => $r['total_encaisse'], 'type' => 'money' ),
            array( 'value' => $r['retard'], 'type' => 'money' ),
            $r['dernier_paiement'] ? array( 'value' => $r['dernier_paiement'], 'type' => 'date' ) : '',
            $statuts_labels[ $r['statut_paiement'] ] ?? $r['statut_paiement'],
        );
    }
    $writer->add_sheet( 'Suivi locataires', $rows, array( 28, 25, 12, 12, 12, 12, 12, 8, 14, 14, 12, 14, 18 ) );

    // ============================================================
    // Feuille 3 : Ventilation charges par catégorie
    // ============================================================
    $types_labels = array(
        'eau' => 'Eau / canalisations', 'electricite' => 'Électricité',
        'chauffage' => 'Chauffage / mazout', 'gaz' => 'Gaz',
        'telecom' => 'Télécom', 'entretien' => 'Entretien / nettoyage',
        'travaux' => 'Travaux / artisan', 'assurance' => 'Assurance',
        'taxes' => 'Taxes / commune / canton', 'gerance' => 'Régie / gérance',
        'banque' => 'Banque', 'autre' => 'Autre',
    );
    $rows = array();
    $rows[] = array(
        array( 'value' => 'Catégorie fournisseur', 'type' => 'header' ),
        array( 'value' => 'Nb factures', 'type' => 'header' ),
        array( 'value' => 'Total TTC', 'type' => 'header' ),
        array( 'value' => 'Récupérable', 'type' => 'header' ),
        array( 'value' => 'Non récupérable', 'type' => 'header' ),
        array( 'value' => '% du total', 'type' => 'header' ),
    );
    $cats = $exploitation['factures_par_categorie'];
    uasort( $cats, function( $a, $b ) { return $b['ttc'] <=> $a['ttc']; } );
    $total_ttc_all = max( array_sum( array_column( $cats, 'ttc' ) ), 0.01 );
    foreach ( $cats as $type => $data ) {
        $rows[] = array(
            $types_labels[ $type ] ?? $type,
            array( 'value' => $data['nb'], 'type' => 'number' ),
            array( 'value' => $data['ttc'], 'type' => 'money' ),
            array( 'value' => $data['recup'], 'type' => 'money' ),
            array( 'value' => $data['non_recup'], 'type' => 'money' ),
            array( 'value' => $data['ttc'] / $total_ttc_all * 100, 'type' => 'percent' ),
        );
    }
    $rows[] = array(
        'TOTAL',
        array( 'value' => $exploitation['nb_factures'], 'type' => 'number' ),
        array( 'value' => $exploitation['charges_total'], 'type' => 'money' ),
        array( 'value' => $exploitation['charges_recuperables'], 'type' => 'money' ),
        array( 'value' => $exploitation['charges_non_recuperables'], 'type' => 'money' ),
        array( 'value' => 100, 'type' => 'percent' ),
    );
    $writer->add_sheet( 'Ventilation charges', $rows, array( 30, 12, 14, 14, 16, 12 ) );

    // ============================================================
    // Feuille 4 : Journal encaissements
    // ============================================================
    global $wpdb;
    $te = Gerance_DB::table( 'encaissements' );
    $tba = Gerance_DB::table( 'baux' );
    $tb = Gerance_DB::table( 'biens' );
    $tp = Gerance_DB::table( 'personnes' );
    $encaissements = $wpdb->get_results( $wpdb->prepare(
        "SELECT e.*, ba.id AS bail_id_check,
                b.designation AS bien_designation, b.n_interne AS bien_n_interne,
                p.nom AS personne_nom, p.prenom AS personne_prenom
           FROM $te e
           INNER JOIN $tba ba ON ba.id = e.bail_id
           INNER JOIN $tb b ON b.id = ba.bien_id
           LEFT JOIN $tp p ON p.id = ba.personne_id
          WHERE b.immeuble_id = %d" . Gerance_Tenant::clause( 'e' ) . "
            AND e.date_ecriture BETWEEN %s AND %s
          ORDER BY e.date_ecriture ASC, e.id ASC", $immeuble_id, $date_debut, $date_fin
    ), ARRAY_A );

    $rows = array();
    $rows[] = array(
        array( 'value' => 'Date écriture', 'type' => 'header' ),
        array( 'value' => 'Mois concerné', 'type' => 'header' ),
        array( 'value' => 'Bien', 'type' => 'header' ),
        array( 'value' => 'Locataire', 'type' => 'header' ),
        array( 'value' => 'Loyer', 'type' => 'header' ),
        array( 'value' => 'Acompte', 'type' => 'header' ),
        array( 'value' => 'Autres', 'type' => 'header' ),
        array( 'value' => 'Total', 'type' => 'header' ),
        array( 'value' => 'Mode', 'type' => 'header' ),
        array( 'value' => 'Réf. bancaire', 'type' => 'header' ),
        array( 'value' => 'Statut', 'type' => 'header' ),
        array( 'value' => 'Note', 'type' => 'header' ),
    );
    foreach ( $encaissements as $e ) {
        $nom_loc = trim( ( $e['personne_prenom'] ?? '' ) . ' ' . ( $e['personne_nom'] ?? '' ) );
        $total = (float) $e['montant_loyer'] + (float) $e['montant_acompte'] + (float) $e['montant_autres'];
        $rows[] = array(
            array( 'value' => $e['date_ecriture'], 'type' => 'date' ),
            $e['mois_concerne'] ?: '',
            $e['bien_designation'] ?? '—',
            $nom_loc ?: '—',
            array( 'value' => (float) $e['montant_loyer'], 'type' => 'money' ),
            array( 'value' => (float) $e['montant_acompte'], 'type' => 'money' ),
            array( 'value' => (float) $e['montant_autres'], 'type' => 'money' ),
            array( 'value' => $total, 'type' => 'money' ),
            $e['mode'],
            $e['reference_bancaire'] ?? '',
            $e['statut'],
            $e['note'] ?? '',
        );
    }
    $writer->add_sheet( 'Journal encaissements', $rows, array( 12, 10, 25, 22, 12, 12, 12, 12, 10, 30, 10, 40 ) );

    // ============================================================
    // Feuille 5 : Journal factures
    // ============================================================
    $tf = Gerance_DB::table( 'factures' );
    $tfo = Gerance_DB::table( 'fournisseurs' );
    $tfi = Gerance_DB::table( 'factures_imputations' );
    $factures = $wpdb->get_results( $wpdb->prepare(
        "SELECT f.*, fo.raison_sociale AS fournisseur_nom, fo.type AS fournisseur_type
           FROM $tf f
           LEFT JOIN $tfo fo ON fo.id = f.fournisseur_id
          WHERE f.date_facture BETWEEN %s AND %s" . Gerance_Tenant::clause( 'f' ) . "
            AND (
                f.immeuble_id = %d
                OR EXISTS (
                    SELECT 1 FROM $tfi i
                    LEFT JOIN " . Gerance_DB::table( 'cles_repartition' ) . " c ON c.id = i.cle_repartition_id
                    WHERE i.facture_id = f.id AND c.immeuble_id = %d" . Gerance_Tenant::clause( 'i' ) . "
                )
            )
          ORDER BY f.date_facture ASC, f.id ASC", $date_debut, $date_fin, $immeuble_id, $immeuble_id
    ), ARRAY_A );

    $rows = array();
    $rows[] = array(
        array( 'value' => 'Date facture', 'type' => 'header' ),
        array( 'value' => 'Fournisseur', 'type' => 'header' ),
        array( 'value' => 'Catégorie', 'type' => 'header' ),
        array( 'value' => 'N° facture', 'type' => 'header' ),
        array( 'value' => 'HT', 'type' => 'header' ),
        array( 'value' => 'TVA %', 'type' => 'header' ),
        array( 'value' => 'TTC', 'type' => 'header' ),
        array( 'value' => 'Statut', 'type' => 'header' ),
        array( 'value' => 'Date paiement', 'type' => 'header' ),
        array( 'value' => 'Notes', 'type' => 'header' ),
    );
    foreach ( $factures as $f ) {
        $rows[] = array(
            array( 'value' => $f['date_facture'], 'type' => 'date' ),
            $f['fournisseur_nom'] ?? '—',
            $types_labels[ $f['fournisseur_type'] ?? 'autre' ] ?? '—',
            $f['n_facture'] ?? '',
            array( 'value' => $f['montant_ht'] !== null ? (float) $f['montant_ht'] : 0, 'type' => 'money' ),
            $f['tva_taux'] !== null ? array( 'value' => (float) $f['tva_taux'], 'type' => 'number' ) : '',
            array( 'value' => (float) $f['montant_ttc'], 'type' => 'money' ),
            $f['statut'],
            $f['date_paiement'] ? array( 'value' => $f['date_paiement'], 'type' => 'date' ) : '',
            $f['notes'] ?? '',
        );
    }
    $writer->add_sheet( 'Journal factures', $rows, array( 12, 30, 22, 18, 12, 8, 14, 12, 14, 40 ) );

    // Streamer le download
    $filename = 'gerance-' . sanitize_title( $immeuble['nom'] ) . '-' . $annee . '.xlsx';
    $writer->stream_download( $filename );
    exit;
}

// ============================================================
// Formulaire
// ============================================================

$default_immeuble_id = ( count( $immeubles ) === 1 ) ? (int) $immeubles[0]['id'] : 0;
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h2 class="mb-0">Export Excel</h2>
</div>

<div class="card mb-3">
    <div class="card-body">
        <h5 class="mb-3"><i class="bi bi-file-earmark-spreadsheet"></i> Générer un fichier .xlsx</h5>
        <p class="text-muted">
            Génère un fichier Excel contenant 5 feuilles d'analyse pour la période sélectionnée :
        </p>
        <ul class="text-muted small">
            <li><strong>Compte d'exploitation</strong> : recettes, charges, résultat brut</li>
            <li><strong>Suivi locataires</strong> : retards, statuts, encaissements par bail</li>
            <li><strong>Ventilation charges</strong> : répartition par catégorie de fournisseur</li>
            <li><strong>Journal encaissements</strong> : toutes les écritures de la période</li>
            <li><strong>Journal factures</strong> : toutes les factures de la période</li>
        </ul>

        <form method="post" action="<?php echo esc_url( Gerance_Frontend::url( 'export', 'download' ) ); ?>" class="row g-3 align-items-end mt-3">
            <?php Gerance_Form::nonce_field( 'gerance_export_xlsx' ); ?>

            <div class="col-md-5">
                <label class="form-label">Immeuble</label>
                <select name="immeuble_id" class="form-select" required>
                    <?php if ( count( $immeubles ) !== 1 ) : ?>
                        <option value="">— Sélectionner —</option>
                    <?php endif; ?>
                    <?php foreach ( $immeubles as $im ) : ?>
                        <option value="<?php echo (int) $im['id']; ?>"
                            <?php echo Gerance_Form::selected( $im['id'], $default_immeuble_id ); ?>>
                            <?php echo esc_html( $im['nom'] ); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-3">
                <label class="form-label">Exercice</label>
                <select name="annee" class="form-select">
                    <?php foreach ( $annees_dispo as $a ) : ?>
                        <option value="<?php echo (int) $a; ?>"
                            <?php echo Gerance_Form::selected( $a, $annee_courante ); ?>>
                            <?php echo (int) $a; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-4">
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-download"></i> Télécharger le fichier Excel
                </button>
            </div>
        </form>
    </div>
</div>

<div class="alert alert-info small">
    <strong>Conseil pour votre fiscaliste :</strong> ce fichier reprend tous les éléments comptables nécessaires à la déclaration des revenus locatifs (recettes brutes, charges propriétaire déductibles, résultat net). Le format Excel est compatible avec Microsoft Excel, LibreOffice Calc, Numbers (Mac) et Google Sheets.
</div>
