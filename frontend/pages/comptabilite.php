<?php
/**
 * Page Comptabilité — Tableau de bord financier.
 *
 * Vues :
 *  - Compte d'exploitation par immeuble (recettes / charges / résultat brut)
 *  - Récap encaissements par locataire avec détection d'impayés
 *  - Ventilation des charges par catégorie de fournisseur
 *
 * Filtres : immeuble, année.
 *
 * @package Gerance
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$action = Gerance_Frontend::current_action();
$base_url = Gerance_Frontend::url( 'comptabilite' );

// ============================================================
// Filtres
// ============================================================

$immeubles = Gerance_DB::get_rows( 'immeubles', array(), 'nom ASC' );

$f_immeuble = isset( $_GET['immeuble_id'] ) ? absint( $_GET['immeuble_id'] ) : 0;
if ( ! $f_immeuble && count( $immeubles ) === 1 ) {
    $f_immeuble = (int) $immeubles[0]['id'];
}
$f_annee = isset( $_GET['annee'] ) ? absint( $_GET['annee'] ) : (int) date( 'Y' );
$annee_courante = (int) date( 'Y' );
$annees_dispo = range( $annee_courante - 3, $annee_courante + 1 );

$date_debut = $f_annee . '-01-01';
$date_fin   = $f_annee . '-12-31';

// Calculs
$exploitation = null;
$recap_baux   = array();
if ( $f_immeuble ) {
    $exploitation = Gerance_DB::compte_exploitation( $f_immeuble, $date_debut, $date_fin );
    $recap_baux   = Gerance_DB::recap_encaissements_par_bail( $f_immeuble, $date_debut, $date_fin );
}

// Labels & helpers UI
$types_fournisseur_labels = Gerance_DB::categories_charge();
$statuts_paiement_labels = array(
    'a_jour'         => array( 'label' => 'À jour',          'cls' => 'bg-success' ),
    'avance'         => array( 'label' => 'Avance',          'cls' => 'bg-info' ),
    'retard_leger'   => array( 'label' => 'Retard léger',    'cls' => 'bg-warning text-dark' ),
    'retard_1_mois'  => array( 'label' => 'Retard ~1 mois',  'cls' => 'bg-warning text-dark' ),
    'retard_2_3_mois' => array( 'label' => 'Retard 2-3 mois', 'cls' => 'bg-danger' ),
    'retard_grave'   => array( 'label' => 'Retard grave',    'cls' => 'bg-danger' ),
);
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h2 class="mb-0">Tableau de bord financier</h2>
</div>

<!-- Filtres -->
<div class="card mb-3">
    <div class="card-body py-2">
        <form method="get" action="<?php echo esc_url( $base_url ); ?>" class="row g-2 align-items-end mb-0">
            <?php if ( count( $immeubles ) > 1 ) : ?>
                <div class="col-md-4">
                    <label class="form-label mb-1 small">Immeuble</label>
                    <select name="immeuble_id" class="form-select form-select-sm" onchange="this.form.submit();">
                        <option value="0">— Sélectionner un immeuble —</option>
                        <?php foreach ( $immeubles as $im ) : ?>
                            <option value="<?php echo (int) $im['id']; ?>"
                                <?php echo Gerance_Form::selected( $im['id'], $f_immeuble ); ?>>
                                <?php echo esc_html( $im['nom'] ); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php else : ?>
                <input type="hidden" name="immeuble_id" value="<?php echo (int) $f_immeuble; ?>">
                <div class="col-md-4">
                    <label class="form-label mb-1 small">Immeuble</label>
                    <div class="fw-bold pt-1"><?php echo esc_html( $immeubles[0]['nom'] ?? '—' ); ?></div>
                </div>
            <?php endif; ?>
            <div class="col-md-3">
                <label class="form-label mb-1 small">Exercice</label>
                <select name="annee" class="form-select form-select-sm" onchange="this.form.submit();">
                    <?php foreach ( $annees_dispo as $a ) : ?>
                        <option value="<?php echo (int) $a; ?>"
                            <?php echo Gerance_Form::selected( $a, $f_annee ); ?>>
                            <?php echo (int) $a; ?> (01.01 → 31.12)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-5 text-muted small">
                Période d'analyse : <strong><?php echo esc_html( mysql2date( 'd.m.Y', $date_debut ) ); ?></strong>
                au <strong><?php echo esc_html( mysql2date( 'd.m.Y', $date_fin ) ); ?></strong>
            </div>
        </form>
    </div>
</div>

<?php if ( ! $f_immeuble ) : ?>
    <div class="alert alert-info">Sélectionnez un immeuble pour afficher son tableau de bord financier.</div>
    <?php return; ?>
<?php endif; ?>

<!-- ============================================================ -->
<!-- Compte d'exploitation                                        -->
<!-- ============================================================ -->
<div class="card mb-3">
    <div class="card-header bg-light">
        <strong><i class="bi bi-graph-up-arrow"></i> Compte d'exploitation <?php echo (int) $f_annee; ?></strong>
    </div>
    <div class="card-body">
        <div class="row g-3">
            <!-- RECETTES -->
            <div class="col-md-6">
                <h5 class="text-success mb-2"><i class="bi bi-arrow-down-circle"></i> Recettes</h5>
                <table class="table table-sm">
                    <tbody>
                        <tr>
                            <td>Loyers nets encaissés</td>
                            <td class="text-end fw-bold"><?php echo number_format( $exploitation['recettes_loyers'], 2, ',', "\xc2\xa0" ); ?></td>
                        </tr>
                        <tr>
                            <td>Acomptes charges encaissés</td>
                            <td class="text-end"><?php echo number_format( $exploitation['recettes_acomptes'], 2, ',', "\xc2\xa0" ); ?></td>
                        </tr>
                        <?php if ( $exploitation['recettes_autres'] > 0 ) : ?>
                            <tr>
                                <td>Autres recettes</td>
                                <td class="text-end"><?php echo number_format( $exploitation['recettes_autres'], 2, ',', "\xc2\xa0" ); ?></td>
                            </tr>
                        <?php endif; ?>
                        <?php if ( ! empty( $exploitation['produits_divers'] ) ) : ?>
                            <tr>
                                <td>Produits divers <small class="text-muted">(mouvements de gestion)</small></td>
                                <td class="text-end"><?php echo number_format( $exploitation['produits_divers'], 2, ',', "\xc2\xa0" ); ?></td>
                            </tr>
                        <?php endif; ?>
                        <tr class="table-light fw-bold">
                            <td>Total recettes</td>
                            <td class="text-end text-success"><?php echo number_format( $exploitation['recettes_total'], 2, ',', "\xc2\xa0" ); ?> CHF</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- CHARGES -->
            <div class="col-md-6">
                <h5 class="text-danger mb-2"><i class="bi bi-arrow-up-circle"></i> Charges</h5>
                <table class="table table-sm">
                    <tbody>
                        <tr>
                            <td>Charges récupérables <small class="text-muted">(refacturées via décompte)</small></td>
                            <td class="text-end"><?php echo number_format( $exploitation['charges_recuperables'], 2, ',', "\xc2\xa0" ); ?></td>
                        </tr>
                        <tr>
                            <td>Charges non récupérables <small class="text-muted">(à charge propriétaire)</small></td>
                            <td class="text-end fw-bold"><?php echo number_format( $exploitation['charges_non_recuperables'], 2, ',', "\xc2\xa0" ); ?></td>
                        </tr>
                        <?php if ( ! empty( $exploitation['charges_diverses'] ) ) : ?>
                            <tr>
                                <td><small class="text-muted ps-3">dont charges diverses (mouvements de gestion)</small></td>
                                <td class="text-end"><small class="text-muted"><?php echo number_format( $exploitation['charges_diverses'], 2, ',', "\xc2\xa0" ); ?></small></td>
                            </tr>
                        <?php endif; ?>
                        <tr class="table-light fw-bold">
                            <td>Total charges</td>
                            <td class="text-end text-danger"><?php echo number_format( $exploitation['charges_total'], 2, ',', "\xc2\xa0" ); ?> CHF</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <hr>

        <!-- RESULTAT BRUT -->
        <div class="row">
            <div class="col-md-6 offset-md-3">
                <div class="border rounded p-3 text-center <?php echo $exploitation['resultat_brut'] >= 0 ? 'bg-success bg-opacity-10' : 'bg-danger bg-opacity-10'; ?>">
                    <div class="text-muted small">Résultat brut d'exploitation</div>
                    <div class="fs-3 fw-bold <?php echo $exploitation['resultat_brut'] >= 0 ? 'text-success' : 'text-danger'; ?>">
                        <?php echo ( $exploitation['resultat_brut'] >= 0 ? '+ ' : '− ' ) . number_format( abs( $exploitation['resultat_brut'] ), 2, ',', "\xc2\xa0" ); ?> CHF
                    </div>
                    <div class="small text-muted mt-1">Recettes − charges non récupérables</div>
                </div>
            </div>
        </div>

        <?php if ( ! empty( $exploitation['prelevements'] ) || ! empty( $exploitation['apports'] ) ) : ?>
        <div class="row mt-3">
            <div class="col-md-8 offset-md-2">
                <div class="border rounded p-3">
                    <div class="text-muted small mb-2"><i class="bi bi-cash-stack"></i> Trésorerie propriétaire <span class="text-muted">(hors résultat)</span></div>
                    <div class="d-flex justify-content-between"><span>Apports propriétaire</span><span class="text-success">+ <?php echo number_format( $exploitation['apports'], 2, ',', "\xc2\xa0" ); ?></span></div>
                    <div class="d-flex justify-content-between"><span>Prélèvements propriétaire</span><span class="text-danger">− <?php echo number_format( $exploitation['prelevements'], 2, ',', "\xc2\xa0" ); ?></span></div>
                    <hr class="my-2">
                    <div class="d-flex justify-content-between fw-bold">
                        <span>Variation de trésorerie nette</span>
                        <span class="<?php echo $exploitation['tresorerie_nette'] >= 0 ? 'text-success' : 'text-danger'; ?>">
                            <?php echo ( $exploitation['tresorerie_nette'] >= 0 ? '+ ' : '− ' ) . number_format( abs( $exploitation['tresorerie_nette'] ), 2, ',', "\xc2\xa0" ); ?> CHF
                        </span>
                    </div>
                    <div class="small text-muted mt-1">Résultat brut + apports − prélèvements. Les prélèvements et apports n'affectent pas le résultat d'exploitation.</div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <div class="alert alert-secondary mt-3 mb-0 small">
            <strong>Lecture :</strong> les <em>charges récupérables</em> sont neutres dans le résultat (elles sont normalement
            couvertes par les acomptes versés et la régularisation du décompte annuel). Le résultat brut reflète donc la rentabilité
            propre du propriétaire (recettes totales − charges qui restent à sa charge).
        </div>
    </div>
</div>

<!-- ============================================================ -->
<!-- Ventilation des charges par catégorie                        -->
<!-- ============================================================ -->
<?php if ( ! empty( $exploitation['factures_par_categorie'] ) ) : ?>
    <div class="card mb-3">
        <div class="card-header bg-light">
            <strong><i class="bi bi-pie-chart"></i> Ventilation des charges par catégorie</strong>
        </div>
        <div class="table-responsive">
            <table class="table table-sm mb-0 align-middle">
                <thead>
                    <tr>
                        <th>Catégorie fournisseur</th>
                        <th class="text-end">Nb factures</th>
                        <th class="text-end">Total TTC</th>
                        <th class="text-end">dont récupérable</th>
                        <th class="text-end">dont non récupérable</th>
                        <th class="text-end" style="width:200px;">Répartition</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    // Trier par TTC décroissant
                    $cats = $exploitation['factures_par_categorie'];
                    uasort( $cats, function( $a, $b ) { return $b['ttc'] <=> $a['ttc']; } );
                    $total_ttc_all = max( array_sum( array_column( $cats, 'ttc' ) ), 0.01 );
                    foreach ( $cats as $type => $data ) :
                        $pct = $data['ttc'] / $total_ttc_all * 100;
                        $label = $types_fournisseur_labels[ $type ] ?? $type;
                        $pct_recup = $data['ttc'] > 0 ? $data['recup'] / $data['ttc'] * 100 : 0;
                    ?>
                        <tr>
                            <td><strong><?php echo esc_html( $label ); ?></strong></td>
                            <td class="text-end"><?php echo (int) $data['nb']; ?></td>
                            <td class="text-end fw-bold"><?php echo number_format( $data['ttc'], 2, ',', "\xc2\xa0" ); ?></td>
                            <td class="text-end text-success"><?php echo number_format( $data['recup'], 2, ',', "\xc2\xa0" ); ?></td>
                            <td class="text-end text-danger"><?php echo number_format( $data['non_recup'], 2, ',', "\xc2\xa0" ); ?></td>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <div class="progress flex-grow-1" style="height: 8px;">
                                        <div class="progress-bar bg-success" style="width: <?php echo esc_attr( $pct_recup ); ?>%"></div>
                                        <div class="progress-bar bg-danger" style="width: <?php echo esc_attr( 100 - $pct_recup ); ?>%"></div>
                                    </div>
                                    <span class="small text-muted" style="min-width:40px;text-align:right;"><?php echo number_format( $pct, 1, ',', '' ); ?>%</span>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr class="table-light fw-bold">
                        <td>TOTAL</td>
                        <td class="text-end"><?php echo (int) $exploitation['nb_factures']; ?></td>
                        <td class="text-end"><?php echo number_format( $exploitation['charges_total'], 2, ',', "\xc2\xa0" ); ?></td>
                        <td class="text-end text-success"><?php echo number_format( $exploitation['charges_recuperables'], 2, ',', "\xc2\xa0" ); ?></td>
                        <td class="text-end text-danger"><?php echo number_format( $exploitation['charges_non_recuperables'], 2, ',', "\xc2\xa0" ); ?></td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
<?php endif; ?>

<!-- ============================================================ -->
<!-- Récap par locataire (impayés / à jour)                       -->
<!-- ============================================================ -->
<div class="card mb-3">
    <div class="card-header bg-light">
        <strong><i class="bi bi-people"></i> Suivi des paiements par locataire</strong>
    </div>
    <?php if ( empty( $recap_baux ) ) : ?>
        <div class="card-body">
            <p class="mb-0 text-muted">Aucun bail actif sur cette période.</p>
        </div>
    <?php else : ?>
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead>
                    <tr>
                        <th>Bien</th>
                        <th>Locataire</th>
                        <th class="text-end">Mensuel</th>
                        <th class="text-end">Mois échus</th>
                        <th class="text-end">Dû à ce jour</th>
                        <th class="text-end">Encaissé</th>
                        <th class="text-end">Solde</th>
                        <th>Dernier paiement</th>
                        <th>Statut</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $total_attendu = 0;
                    $total_encaisse = 0;
                    $total_retard = 0;
                    foreach ( $recap_baux as $r ) :
                        $nom_loc = trim( ( $r['bail']['personne_prenom'] ?? '' ) . ' ' . ( $r['bail']['personne_nom'] ?? '' ) );
                        $statut  = $r['statut_paiement'];
                        $st_info = $statuts_paiement_labels[ $statut ] ?? array( 'label' => $statut, 'cls' => 'bg-secondary' );
                        $retard_cls = $r['retard'] > 0.01 ? 'text-danger fw-bold' : ( $r['retard'] < -0.01 ? 'text-success' : '' );
                        $total_attendu  += $r['total_du'];
                        $total_encaisse += $r['encaisse_loyer_acompte'];
                        $total_retard   += $r['retard'];
                    ?>
                        <tr>
                            <td>
                                <strong><?php echo esc_html( $r['bail']['bien_designation'] ?? '—' ); ?></strong>
                                <?php if ( ! empty( $r['bail']['bien_n_interne'] ) ) : ?>
                                    <div class="text-muted small"><?php echo esc_html( $r['bail']['bien_n_interne'] ); ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php echo esc_html( $nom_loc ?: '—' ); ?>
                                <div class="text-muted small">
                                    <?php echo esc_html( mysql2date( 'd.m.Y', $r['periode_debut'] ) ); ?> →
                                    <?php echo esc_html( mysql2date( 'd.m.Y', $r['periode_fin'] ) ); ?>
                                </div>
                            </td>
                            <td class="text-end">
                                <?php echo number_format( $r['mensuel'], 2, ',', "\xc2\xa0" ); ?>
                                <div class="text-muted small"><?php echo number_format( $r['loyer_mensuel'], 2, ',', "\xc2\xa0" ); ?> + <?php echo number_format( $r['acompte_mensuel'], 2, ',', "\xc2\xa0" ); ?></div>
                            </td>
                            <td class="text-end">
                                <?php echo (int) $r['nb_mois_attendu']; ?><?php
                                    if ( isset( $r['nb_mois_periode'] ) && (int) $r['nb_mois_periode'] !== (int) $r['nb_mois_attendu'] ) : ?><span class="text-muted small"> / <?php echo (int) $r['nb_mois_periode']; ?></span><?php endif; ?>
                            </td>
                            <td class="text-end"><?php echo number_format( $r['total_du'], 2, ',', "\xc2\xa0" ); ?></td>
                            <td class="text-end">
                                <?php echo number_format( $r['encaisse_loyer_acompte'], 2, ',', "\xc2\xa0" ); ?>
                                <?php if ( abs( (float) $r['encaisse_autres'] ) > 0.005 ) :
                                    $div = (float) $r['encaisse_autres'];
                                    $div_cls = $div < 0 ? 'text-success' : 'text-muted';
                                ?>
                                    <div class="small <?php echo $div_cls; ?>">
                                        divers <?php echo ( $div >= 0 ? '+' : '−' ) . number_format( abs( $div ), 2, ',', "\xc2\xa0" ); ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="text-end <?php echo $retard_cls; ?>">
                                <?php
                                $signe = $r['retard'] > 0 ? '+' : ( $r['retard'] < 0 ? '−' : '' );
                                echo $signe . number_format( abs( $r['retard'] ), 2, ',', "\xc2\xa0" );
                                ?>
                            </td>
                            <td>
                                <?php if ( $r['dernier_paiement'] ) : ?>
                                    <?php echo esc_html( mysql2date( 'd.m.Y', $r['dernier_paiement'] ) ); ?>
                                <?php else : ?>
                                    <span class="text-muted">aucun</span>
                                <?php endif; ?>
                            </td>
                            <td><span class="badge <?php echo esc_attr( $st_info['cls'] ); ?>"><?php echo esc_html( $st_info['label'] ); ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr class="table-light fw-bold">
                        <td colspan="4" class="text-end">TOTAUX</td>
                        <td class="text-end"><?php echo number_format( $total_attendu, 2, ',', "\xc2\xa0" ); ?></td>
                        <td class="text-end"><?php echo number_format( $total_encaisse, 2, ',', "\xc2\xa0" ); ?></td>
                        <td class="text-end <?php echo $total_retard > 0.01 ? 'text-danger' : ( $total_retard < -0.01 ? 'text-success' : '' ); ?>">
                            <?php
                            $signe = $total_retard > 0 ? '+' : ( $total_retard < 0 ? '−' : '' );
                            echo $signe . number_format( abs( $total_retard ), 2, ',', "\xc2\xa0" );
                            ?>
                        </td>
                        <td colspan="2"></td>
                    </tr>
                </tfoot>
            </table>
        </div>
        <div class="card-footer small text-muted">
            <strong>Solde positif</strong> = montant manquant (locataire en retard) ·
            <strong>Solde négatif</strong> = locataire en avance sur ses versements.
            Le statut est déterminé automatiquement selon l'ampleur du retard par rapport au mensuel attendu.
            Le loyer étant payable d'avance, le montant « dû à ce jour » s'arrête au mois courant :
            sur un exercice en cours, seuls les loyers déjà échus sont réclamés (colonne « Mois échus » /
            nombre de mois de la période). Un exercice clos est calculé sur sa période complète.
            Les écritures libres (ligne « divers » : frais, remboursements, soldes de charges) sont exclues
            du calcul de retard de loyer et affichées séparément.
        </div>
    <?php endif; ?>
</div>
