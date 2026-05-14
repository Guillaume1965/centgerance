<?php
/**
 * Classe Gerance_Decompte_Engine.
 *
 * Moteur de calcul d'un décompte annuel de charges récupérables :
 *
 *   1. Pour chaque facture de la période avec imputation `recuperable=1`,
 *      calculer la part imputée (montant_ttc × pourcentage / 100).
 *   2. Si l'imputation porte une clé de répartition : ventiler entre biens
 *      selon les pourcentages de la clé.
 *      Sinon : si la facture est rattachée à un bien spécifique, tout va à
 *      ce bien ; sinon la ligne est ignorée (impossible de ventiler).
 *   3. Pour chaque bien : on a un total de charges récupérables sur l'année.
 *   4. Pour chaque bail qui a chevauché la période : calculer le nombre de
 *      jours d'occupation effective (intersection bail × période). Le
 *      locataire paye sa quote-part = total_bien × (jours_occupation / jours_periode).
 *   5. Le solde locataire = part charges − somme des acomptes versés.
 *      Si solde > 0 : locataire doit un complément.
 *      Si solde < 0 : locataire a payé trop, à rembourser.
 *
 * Retour de compute() : structure complète permettant l'affichage détaillé
 * et la génération du PDF par bien.
 *
 * @package Gerance
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Gerance_Decompte_Engine {

    /**
     * Calcule le décompte complet pour un immeuble sur une période.
     *
     * @param int    $immeuble_id
     * @param string $date_debut Format YYYY-MM-DD
     * @param string $date_fin   Format YYYY-MM-DD
     * @return array {
     *   immeuble: array,
     *   periode: { date_debut, date_fin, jours },
     *   factures: array (factures sources avec imputations),
     *   biens: array<int, {
     *     bien: array,
     *     total_charges: float,
     *     details: array (postes de charges détaillés),
     *     baux: array<int, {
     *       bail: array,
     *       personne: array,
     *       jours_occupation: int,
     *       prorata: float (0..1),
     *       part_charges: float,
     *       acomptes_verses: float,
     *       solde: float,
     *     }>,
     *     part_non_occupee: float (à charge du propriétaire),
     *   }>,
     *   totaux: { total_factures_ttc, total_recuperable, total_acomptes, total_solde_locataires }
     * }
     */
    public static function compute( $immeuble_id, $date_debut, $date_fin ) {
        $immeuble = Gerance_DB::get_row( 'immeubles', $immeuble_id );
        if ( ! $immeuble ) {
            return array( 'error' => 'Immeuble introuvable' );
        }

        $debut_ts = strtotime( $date_debut );
        $fin_ts   = strtotime( $date_fin );
        $jours_periode = (int) round( ( $fin_ts - $debut_ts ) / 86400 ) + 1;

        // 1. Factures avec imputations récupérables
        $factures = Gerance_DB::get_factures_recuperables_periode( $immeuble_id, $date_debut, $date_fin );

        // 2. Biens de l'immeuble
        $biens = Gerance_DB::get_rows( 'biens', array( 'immeuble_id' => $immeuble_id ), 'n_interne ASC' );

        // 3. Initialiser les structures bien → charges
        $biens_data = array();
        foreach ( $biens as $b ) {
            $biens_data[ (int) $b['id'] ] = array(
                'bien'          => $b,
                'total_charges' => 0.0,
                'details'       => array(),  // [{libelle, fournisseur, montant_impute, montant_bien, cle_nom}]
                'baux'          => array(),
                'part_non_occupee' => 0.0,
            );
        }

        // 4. Ventiler chaque imputation
        foreach ( $factures as $f ) {
            foreach ( $f['imputations_recuperables'] as $imp ) {
                $montant_impute = round( (float) $f['montant_ttc'] * (float) $imp['pourcentage'] / 100.0, 2 );

                if ( ! empty( $imp['cle_repartition_id'] ) ) {
                    // Ventiler selon la clé
                    $cle = Gerance_DB::get_row( 'cles_repartition', $imp['cle_repartition_id'] );
                    $lignes_cle = Gerance_DB::get_lignes_cle( $imp['cle_repartition_id'] );
                    $somme_cle = 0;
                    foreach ( $lignes_cle as $lc ) { $somme_cle += (float) $lc['pourcentage']; }
                    if ( $somme_cle <= 0 ) continue; // clé vide ou brouillon

                    foreach ( $lignes_cle as $lc ) {
                        $bid = (int) $lc['bien_id'];
                        if ( ! isset( $biens_data[ $bid ] ) ) continue; // bien hors immeuble
                        $part = round( $montant_impute * (float) $lc['pourcentage'] / $somme_cle, 2 );
                        $biens_data[ $bid ]['total_charges'] += $part;
                        $biens_data[ $bid ]['details'][] = array(
                            'date'           => $f['date_facture'],
                            'fournisseur'    => $f['fournisseur_nom'] ?? '',
                            'n_facture'      => $f['n_facture'] ?? '',
                            'libelle'        => $imp['libelle'],
                            'montant_total'  => (float) $f['montant_ttc'],
                            'pct_imputation' => (float) $imp['pourcentage'],
                            'montant_impute' => $montant_impute,
                            'cle_nom'        => $cle['nom'] ?? '',
                            'pct_cle'        => round( (float) $lc['pourcentage'] / $somme_cle * 100, 4 ),
                            'montant_bien'   => $part,
                        );
                    }
                } elseif ( ! empty( $f['bien_id'] ) && isset( $biens_data[ (int) $f['bien_id'] ] ) ) {
                    // Pas de clé mais facture rattachée à un bien spécifique
                    $bid = (int) $f['bien_id'];
                    $biens_data[ $bid ]['total_charges'] += $montant_impute;
                    $biens_data[ $bid ]['details'][] = array(
                        'date'           => $f['date_facture'],
                        'fournisseur'    => $f['fournisseur_nom'] ?? '',
                        'n_facture'      => $f['n_facture'] ?? '',
                        'libelle'        => $imp['libelle'] . ' (rattachement direct)',
                        'montant_total'  => (float) $f['montant_ttc'],
                        'pct_imputation' => (float) $imp['pourcentage'],
                        'montant_impute' => $montant_impute,
                        'cle_nom'        => '—',
                        'pct_cle'        => 100,
                        'montant_bien'   => $montant_impute,
                    );
                }
                // Sinon : ligne impossible à ventiler (warning à afficher dans l'UI)
            }
        }

        // 5. Pour chaque bien : récupérer les baux qui ont chevauché la période,
        //    calculer jours d'occupation, prorata, part de charges, acomptes versés, solde.
        $total_acomptes = 0;
        $total_solde_locataires = 0;
        foreach ( $biens_data as $bid => &$bdata ) {
            $baux = Gerance_DB::get_baux_periode_bien( $bid, $date_debut, $date_fin );
            $jours_occupes_cumules = 0;

            foreach ( $baux as $b ) {
                // Intersection bail × période
                $bail_debut = max( $debut_ts, strtotime( $b['date_entree'] ) );
                $bail_fin   = $b['date_sortie']
                    ? min( $fin_ts, strtotime( $b['date_sortie'] ) )
                    : $fin_ts;
                if ( $bail_fin < $bail_debut ) continue;
                $jours_occupation = (int) round( ( $bail_fin - $bail_debut ) / 86400 ) + 1;
                $jours_occupes_cumules += $jours_occupation;

                $prorata = $jours_occupation / $jours_periode;
                $part_charges = round( $bdata['total_charges'] * $prorata, 2 );
                $acomptes = Gerance_DB::sum_acomptes_bail_periode(
                    $b['id'],
                    date( 'Y-m-d', $bail_debut ),
                    date( 'Y-m-d', $bail_fin )
                );
                $solde = round( $part_charges - $acomptes, 2 );

                $personne = Gerance_DB::get_row( 'personnes', $b['personne_id'] );

                $bdata['baux'][] = array(
                    'bail'             => $b,
                    'personne'         => $personne,
                    'periode_bail_debut' => date( 'Y-m-d', $bail_debut ),
                    'periode_bail_fin'   => date( 'Y-m-d', $bail_fin ),
                    'jours_occupation' => $jours_occupation,
                    'prorata'          => $prorata,
                    'part_charges'     => $part_charges,
                    'acomptes_verses'  => $acomptes,
                    'solde'            => $solde,
                );
                $total_acomptes += $acomptes;
                $total_solde_locataires += $solde;
            }

            // Part non occupée du bien (à charge du propriétaire)
            $jours_non_occupes = max( 0, $jours_periode - $jours_occupes_cumules );
            $bdata['part_non_occupee'] = round( $bdata['total_charges'] * $jours_non_occupes / $jours_periode, 2 );
        }
        unset( $bdata );

        // Totaux globaux
        $total_factures_ttc = 0;
        $total_recuperable = 0;
        foreach ( $factures as $f ) {
            $total_factures_ttc += (float) $f['montant_ttc'];
            foreach ( $f['imputations_recuperables'] as $imp ) {
                $total_recuperable += round( (float) $f['montant_ttc'] * (float) $imp['pourcentage'] / 100, 2 );
            }
        }

        return array(
            'immeuble'  => $immeuble,
            'periode'   => array(
                'date_debut' => $date_debut,
                'date_fin'   => $date_fin,
                'jours'      => $jours_periode,
            ),
            'factures'  => $factures,
            'biens'     => $biens_data,
            'totaux'    => array(
                'total_factures_ttc'     => $total_factures_ttc,
                'total_recuperable'      => $total_recuperable,
                'total_acomptes'         => $total_acomptes,
                'total_solde_locataires' => $total_solde_locataires,
            ),
        );
    }

    /**
     * Convertit le résultat de compute() en lignes prêtes à stocker dans
     * la table decomptes_lignes (1 ligne par bail).
     */
    public static function compute_to_lignes( $result ) {
        $lignes = array();
        if ( empty( $result['biens'] ) ) return $lignes;
        foreach ( $result['biens'] as $bid => $bdata ) {
            foreach ( $bdata['baux'] as $b ) {
                $lignes[] = array(
                    'bien_id'                 => $bid,
                    'bail_id'                 => (int) $b['bail']['id'],
                    'jours_occupation'        => (int) $b['jours_occupation'],
                    'total_charges_calculees' => (float) $b['part_charges'],
                    'total_acomptes_verses'   => (float) $b['acomptes_verses'],
                    'solde'                   => (float) $b['solde'],
                    'detail_calcul'           => array(
                        'details_charges_bien' => $bdata['details'],
                        'total_charges_bien'   => $bdata['total_charges'],
                        'prorata'              => $b['prorata'],
                        'periode_bail_debut'   => $b['periode_bail_debut'],
                        'periode_bail_fin'     => $b['periode_bail_fin'],
                    ),
                );
            }
            // Ligne fantôme pour la part non occupée (bien sans bail sur cette portion)
            if ( empty( $bdata['baux'] ) && $bdata['total_charges'] > 0 ) {
                $lignes[] = array(
                    'bien_id'                 => $bid,
                    'bail_id'                 => null,
                    'jours_occupation'        => 0,
                    'total_charges_calculees' => 0,
                    'total_acomptes_verses'   => 0,
                    'solde'                   => 0,
                    'detail_calcul'           => array(
                        'details_charges_bien'   => $bdata['details'],
                        'total_charges_bien'     => $bdata['total_charges'],
                        'note'                   => 'Aucun bail actif sur la période — charges à la charge du propriétaire',
                    ),
                );
            }
        }
        return $lignes;
    }
}
