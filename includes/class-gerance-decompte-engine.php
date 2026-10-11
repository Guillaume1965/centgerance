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

        // 1b. Postes de charge (« factures équivalentes ») de la période :
        //     charges agrégées à la main, ventilées via leur clé de répartition.
        $postes_charges = Gerance_DB::get_postes_charges_periode( $immeuble_id, $date_debut, $date_fin );

        // Agrégat de répartition par poste (« table de répartition »).
        // Clé = identifiant de poste : 'cle:<id>' (regroupement par clé de
        // répartition), 'direct' (rattachement direct sans clé), 'frais_gestion'.
        $postes_agg = array();

        // 2. Biens de l'immeuble
        $biens = Gerance_DB::get_rows( 'biens', array( 'immeuble_id' => $immeuble_id ), 'n_interne ASC' );

        // 3. Initialiser les structures bien → charges
        $biens_data = array();
        foreach ( $biens as $b ) {
            $biens_data[ (int) $b['id'] ] = array(
                'bien'          => $b,
                'total_charges' => 0.0,
                'details'       => array(),  // détail facture par facture (audit, replié à l'affichage)
                'postes'        => array(),  // ventilation par poste (clé) : [key => {nom, code, ordre, total}]
                'baux'          => array(),
                'part_non_occupee' => 0.0,
            );
        }

        // 4. Ventiler chaque imputation de facture
        foreach ( $factures as $f ) {
            foreach ( $f['imputations_recuperables'] as $imp ) {
                $montant_brut = round( (float) $f['montant_ttc'] * (float) $imp['pourcentage'] / 100.0, 2 );

                // Prorata temporis : fraction de la période de couverture de
                // l'imputation qui tombe dans la période du décompte. Facteur 1.0
                // pour une charge ponctuelle (sans période, rattachée à la date de
                // facture) ; fraction des jours de chevauchement pour une charge de
                // flux (eau/gaz/élec facturées pour une période de consommation).
                $pr = self::prorata_temporel( $imp, $f['date_facture'], $date_debut, $date_fin );
                if ( $pr['facteur'] <= 0 ) continue; // imputation hors de cette période
                $montant_impute = round( $montant_brut * $pr['facteur'], 2 );

                // Suffixe descriptif de couverture (affiché dans le détail du décompte).
                $couv_suffix = '';
                if ( $pr['debut'] && $pr['fin'] ) {
                    $couv_suffix = ' · couv. ' . date( 'd.m.y', strtotime( $pr['debut'] ) )
                                 . '→' . date( 'd.m.y', strtotime( $pr['fin'] ) )
                                 . ' (' . number_format( $pr['facteur'] * 100, 1, '.', '' ) . '%)';
                }

                if ( ! empty( $imp['cle_repartition_id'] ) ) {
                    // Ventiler selon la clé.
                    // get_lignes_cle() renvoie [bien_id => pourcentage_float].
                    $cle = Gerance_DB::get_row( 'cles_repartition', $imp['cle_repartition_id'] );
                    $lignes_cle = Gerance_DB::get_lignes_cle( $imp['cle_repartition_id'] );
                    $somme_cle = array_sum( $lignes_cle );
                    if ( $somme_cle <= 0 ) continue; // clé vide ou brouillon

                    foreach ( $lignes_cle as $bid => $pct ) {
                        $bid = (int) $bid;
                        if ( ! isset( $biens_data[ $bid ] ) ) continue; // bien hors immeuble
                        $part = round( $montant_impute * (float) $pct / $somme_cle, 2 );
                        $biens_data[ $bid ]['total_charges'] += $part;

                        // Poste = clé de répartition ; sous-poste = libellé de l'imputation.
                        $grp_key = 'cle:' . (int) $imp['cle_repartition_id'];
                        $grp_nom = $cle['nom'] ?? '';
                        $grp_code = $cle['code'] ?? '';
                        $sous_nom = ( $imp['libelle'] !== '' ) ? $imp['libelle'] : 'Divers';
                        $sous_key = 's:' . md5( strtolower( trim( $sous_nom ) ) );
                        self::accumuler_poste( $biens_data[ $bid ]['postes'], $grp_key, $grp_nom, $grp_code, 100, $sous_key, $sous_nom, $part );

                        $biens_data[ $bid ]['details'][] = array(
                            'date'           => $f['date_facture'],
                            'fournisseur'    => $f['fournisseur_nom'] ?? '',
                            'n_facture'      => $f['n_facture'] ?? '',
                            'libelle'        => $imp['libelle'] . $couv_suffix,
                            'poste_id'       => -1,
                            'poste_nom'      => $grp_nom,
                            'montant_total'  => (float) $f['montant_ttc'],
                            'pct_imputation' => (float) $imp['pourcentage'],
                            'montant_impute' => $montant_impute,
                            'montant_impute_brut' => $montant_brut,
                            'periode_couv_debut'  => $pr['debut'],
                            'periode_couv_fin'    => $pr['fin'],
                            'prorata_temps'       => $pr['facteur'],
                            'cle_nom'        => $grp_nom,
                            'pct_cle'        => round( (float) $pct / $somme_cle * 100, 4 ),
                            'montant_bien'   => $part,
                        );
                        self::accumuler_poste( $postes_agg, $grp_key, $grp_nom, $grp_code, 100, $sous_key, $sous_nom, $part );
                    }
                } elseif ( ! empty( $f['bien_id'] ) && isset( $biens_data[ (int) $f['bien_id'] ] ) ) {
                    // Pas de clé mais facture rattachée à un bien spécifique
                    $bid = (int) $f['bien_id'];
                    $biens_data[ $bid ]['total_charges'] += $montant_impute;

                    $grp_key = 'direct';
                    $grp_nom = 'Charges directes (sans clé)';
                    $sous_nom = ( $imp['libelle'] !== '' ) ? $imp['libelle'] : 'Divers';
                    $sous_key = 's:' . md5( strtolower( trim( $sous_nom ) ) );
                    self::accumuler_poste( $biens_data[ $bid ]['postes'], $grp_key, $grp_nom, '', 8000, $sous_key, $sous_nom, $montant_impute );

                    $biens_data[ $bid ]['details'][] = array(
                        'date'           => $f['date_facture'],
                        'fournisseur'    => $f['fournisseur_nom'] ?? '',
                        'n_facture'      => $f['n_facture'] ?? '',
                        'libelle'        => $imp['libelle'] . ' (rattachement direct)' . $couv_suffix,
                        'poste_id'       => -1,
                        'poste_nom'      => $grp_nom,
                        'montant_total'  => (float) $f['montant_ttc'],
                        'pct_imputation' => (float) $imp['pourcentage'],
                        'montant_impute' => $montant_impute,
                        'montant_impute_brut' => $montant_brut,
                        'periode_couv_debut'  => $pr['debut'],
                        'periode_couv_fin'    => $pr['fin'],
                        'prorata_temps'       => $pr['facteur'],
                        'cle_nom'        => '—',
                        'pct_cle'        => 100,
                        'montant_bien'   => $montant_impute,
                    );
                    self::accumuler_poste( $postes_agg, $grp_key, $grp_nom, '', 8000, $sous_key, $sous_nom, $montant_impute );
                }
                // Sinon : ligne impossible à ventiler (warning à afficher dans l'UI)
            }
        }

        // 4b. Ventiler chaque poste de charge (facture équivalente) :
        //     montant = somme des lignes ; ventilation = clé désignée.
        foreach ( $postes_charges as $p ) {
            $montant_poste = round( (float) $p['montant'], 2 );
            if ( $montant_poste == 0.0 ) continue;

            $poste_id   = (int) $p['id'];
            $poste_nom  = $p['nom'];
            $poste_code = $p['code'];
            $poste_ordre = (int) $p['ordre'];

            // Sans clé : non ventilable vers les locataires → ignoré du décompte.
            if ( empty( $p['cle_repartition_id'] ) ) continue;

            $cle = Gerance_DB::get_row( 'cles_repartition', $p['cle_repartition_id'] );
            $lignes_cle = Gerance_DB::get_lignes_cle( $p['cle_repartition_id'] );
            $somme_cle = array_sum( $lignes_cle );
            if ( $somme_cle <= 0 ) continue; // clé vide ou brouillon

            foreach ( $lignes_cle as $bid => $pct ) {
                $bid = (int) $bid;
                if ( ! isset( $biens_data[ $bid ] ) ) continue; // bien hors immeuble
                $part = round( $montant_poste * (float) $pct / $somme_cle, 2 );
                $biens_data[ $bid ]['total_charges'] += $part;

                // Poste = clé de répartition (unifié avec les factures de même clé) ;
                // sous-poste = nom du poste de charge.
                $grp_key = 'cle:' . (int) $p['cle_repartition_id'];
                $grp_nom = $cle['nom'] ?? ( $p['cle_nom'] ?? $poste_nom );
                $grp_code = $cle['code'] ?? '';
                $sous_nom = ( $poste_nom !== '' ) ? $poste_nom : 'Divers';
                $sous_key = 's:' . md5( strtolower( trim( $sous_nom ) ) );
                self::accumuler_poste( $biens_data[ $bid ]['postes'], $grp_key, $grp_nom, $grp_code, 100, $sous_key, $sous_nom, $part );

                $biens_data[ $bid ]['details'][] = array(
                    'date'           => $p['date_charge'],
                    'fournisseur'    => 'Poste de charge',
                    'n_facture'      => $poste_code,
                    'libelle'        => $poste_nom,
                    'poste_id'       => $poste_id,
                    'poste_nom'      => $poste_nom,
                    'montant_total'  => $montant_poste,
                    'pct_imputation' => 100.0,
                    'montant_impute' => $montant_poste,
                    'cle_nom'        => $grp_nom,
                    'pct_cle'        => round( (float) $pct / $somme_cle * 100, 4 ),
                    'montant_bien'   => $part,
                );
                self::accumuler_poste( $postes_agg, $grp_key, $grp_nom, $grp_code, 100, $sous_key, $sous_nom, $part );
            }
        }

        // 4c. Frais de gestion : taux % (paramétrable par immeuble, défaut 1,5 %)
        //     appliqué à la base des charges récupérables de CHAQUE bien, ajouté
        //     avant le prorata locataire (donc réparti au jour d'occupation comme
        //     le reste des charges). Constitue un poste « Frais de gestion (X %) ».
        $taux_gestion = isset( $immeuble['frais_gestion_taux'] ) ? (float) $immeuble['frais_gestion_taux'] : 0.0;
        $taux_gestion = max( 0.0, min( 100.0, $taux_gestion ) );
        $total_frais_gestion = 0.0;
        if ( $taux_gestion > 0 ) {
            $taux_disp = rtrim( rtrim( number_format( $taux_gestion, 2, '.', '' ), '0' ), '.' );
            $gest_nom  = 'Frais de gestion (' . $taux_disp . ' %)';
            foreach ( $biens_data as $bid => &$bd_g ) {
                $base = (float) $bd_g['total_charges'];
                if ( $base <= 0 ) continue;
                $frais = round( $base * $taux_gestion / 100.0, 2 );
                if ( $frais == 0.0 ) continue;
                $bd_g['total_charges'] = round( $bd_g['total_charges'] + $frais, 2 );
                self::accumuler_poste( $bd_g['postes'], 'frais_gestion', $gest_nom, 'GEST', 9500, 'frais_gestion', $gest_nom, $frais );
                $bd_g['details'][] = array(
                    'date'           => $date_fin,
                    'fournisseur'    => 'Frais de gestion',
                    'n_facture'      => '',
                    'libelle'        => $gest_nom . ' — ' . $taux_disp . ' % de ' . number_format( $base, 2, '.', '' ) . ' CHF',
                    'poste_id'       => 0,
                    'poste_nom'      => $gest_nom,
                    'montant_total'  => $frais,
                    'pct_imputation' => $taux_gestion,
                    'montant_impute' => $frais,
                    'cle_nom'        => '(base charges du bien)',
                    'pct_cle'        => 100,
                    'montant_bien'   => $frais,
                );
                self::accumuler_poste( $postes_agg, 'frais_gestion', $gest_nom, 'GEST', 9500, 'frais_gestion', $gest_nom, $frais );
                $total_frais_gestion = round( $total_frais_gestion + $frais, 2 );
            }
            unset( $bd_g );
        }

        // 5. Pour chaque bien : récupérer les baux qui ont chevauché la période,
        //    calculer jours d'occupation, prorata, part de charges, acomptes versés, solde.
        $total_acomptes = 0;
        $total_solde_locataires = 0;
        $total_solde_report = 0.0;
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

                // Solde de provision reporté : crédit/débit de provisions apporté
                // au démarrage de la gestion. Appliqué au décompte dont la période
                // contient la date d'effet (positif = crédit locataire, réduit le
                // solde dû ; négatif = le locataire devait déjà, augmente le solde).
                $solde_report = 0.0;
                $srd = $b['solde_report_date'] ?? null;
                if ( $srd && $srd >= $date_debut && $srd <= $date_fin ) {
                    $solde_report = round( (float) ( $b['solde_report_provision'] ?? 0 ), 2 );
                }

                $solde = round( $part_charges - $acomptes - $solde_report, 2 );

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
                    'solde_report'     => $solde_report,
                    'solde'            => $solde,
                );
                $total_acomptes += $acomptes;
                $total_solde_report += $solde_report;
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
            $ttc = (float) $f['montant_ttc'];
            $pct_cumul   = 0.0; // Σ pourcentage des imputations récup. retenues
            $pct_pondere = 0.0; // Σ pourcentage × facteur (pour prorata pondéré)
            foreach ( $f['imputations_recuperables'] as $imp ) {
                $pr = self::prorata_temporel( $imp, $f['date_facture'], $date_debut, $date_fin );
                if ( $pr['facteur'] <= 0 ) continue; // hors période
                $pct = (float) $imp['pourcentage'];
                $total_recuperable += round( $ttc * $pct / 100 * $pr['facteur'], 2 );
                $pct_cumul   += $pct;
                $pct_pondere += $pct * $pr['facteur'];
            }
            // Base TTC retenue pour la période = TTC × prorata pondéré des
            // imputations récupérables. Une facture de flux ne compte ainsi que
            // pour la fraction de sa période de couverture qui tombe dans le décompte.
            if ( $pct_cumul > 0 ) {
                $total_factures_ttc += round( $ttc * $pct_pondere / $pct_cumul, 2 );
            }
        }
        // Ajouter les postes de charge ventilés (clé valide) aux totaux.
        foreach ( $postes_charges as $p ) {
            $mp = round( (float) $p['montant'], 2 );
            if ( $mp == 0.0 || empty( $p['cle_repartition_id'] ) ) continue;
            $lignes_cle = Gerance_DB::get_lignes_cle( $p['cle_repartition_id'] );
            if ( array_sum( $lignes_cle ) <= 0 ) continue;
            $total_factures_ttc += $mp;
            $total_recuperable  += $mp;
        }

        // Trier l'agrégat : ordre croissant puis nom ; le bucket « Factures
        // fournisseurs » (id -1, ordre 9000) se range donc après les postes.
        $postes_list = array_values( $postes_agg );
        usort( $postes_list, function ( $a, $b ) {
            if ( $a['ordre'] !== $b['ordre'] ) return $a['ordre'] <=> $b['ordre'];
            return strcmp( $a['nom'], $b['nom'] );
        } );

        return array(
            'immeuble'  => $immeuble,
            'periode'   => array(
                'date_debut' => $date_debut,
                'date_fin'   => $date_fin,
                'jours'      => $jours_periode,
            ),
            'factures'  => $factures,
            'biens'     => $biens_data,
            'postes'    => $postes_list,
            'totaux'    => array(
                'total_factures_ttc'     => $total_factures_ttc,
                'total_base_recuperable' => $total_recuperable,
                'total_frais_gestion'    => $total_frais_gestion,
                'total_recuperable'      => round( $total_recuperable + $total_frais_gestion, 2 ),
                'taux_frais_gestion'     => $taux_gestion,
                'total_acomptes'         => $total_acomptes,
                'total_solde_report'     => round( $total_solde_report, 2 ),
                'total_solde_locataires' => $total_solde_locataires,
            ),
        );
    }

    /**
     * Prorata temporis d'une imputation dans une période de décompte.
     *
     * Deux régimes :
     *   • Charge PONCTUELLE (imputation sans période de couverture valide) :
     *     rattachée à la date de facture. Facteur 1.0 si la facture est datée dans
     *     la période, 0.0 sinon.
     *   • Charge de FLUX (période [periode_debut, periode_fin] renseignée) : facteur
     *     = jours de chevauchement (couverture ∩ décompte) / jours de couverture.
     *     Une facture couvrant 01.08.N→31.07.N+1 rapporte ainsi sa part 08→12 au
     *     décompte N et sa part 01→07 au décompte N+1.
     *
     * @param array  $imp          Imputation (peut porter periode_debut / periode_fin).
     * @param string $date_facture YYYY-MM-DD
     * @param string $p_debut      Début de la période de décompte (YYYY-MM-DD).
     * @param string $p_fin        Fin de la période de décompte (YYYY-MM-DD).
     * @return array { facteur: float(0..1), debut: string|null, fin: string|null }
     *               debut/fin = bornes de couverture (null si charge ponctuelle).
     */
    private static function prorata_temporel( $imp, $date_facture, $p_debut, $p_fin ) {
        $cd = ! empty( $imp['periode_debut'] ) ? $imp['periode_debut'] : null;
        $cf = ! empty( $imp['periode_fin'] )   ? $imp['periode_fin']   : null;

        // Pas de période de couverture valide → charge ponctuelle.
        if ( ! $cd || ! $cf || $cf < $cd ) {
            $dans_periode = ( $date_facture >= $p_debut && $date_facture <= $p_fin );
            return array( 'facteur' => $dans_periode ? 1.0 : 0.0, 'debut' => null, 'fin' => null );
        }

        // Chevauchement [couverture] ∩ [décompte].
        $ov_debut = ( $cd > $p_debut ) ? $cd : $p_debut;
        $ov_fin   = ( $cf < $p_fin )   ? $cf : $p_fin;
        if ( $ov_fin < $ov_debut ) {
            return array( 'facteur' => 0.0, 'debut' => $cd, 'fin' => $cf );
        }

        $jours_couv = (int) round( ( strtotime( $cf ) - strtotime( $cd ) ) / 86400 ) + 1;
        $jours_ov   = (int) round( ( strtotime( $ov_fin ) - strtotime( $ov_debut ) ) / 86400 ) + 1;
        $facteur    = $jours_couv > 0 ? $jours_ov / $jours_couv : 0.0;

        return array( 'facteur' => $facteur, 'debut' => $cd, 'fin' => $cf );
    }

    /**
     * Accumule un montant dans un agrégat de répartition à DEUX niveaux :
     * poste (niveau 1) → sous-poste (niveau 2). Utilisé aussi bien pour
     * l'agrégat global que pour la ventilation par bien (même structure).
     *
     * Structure produite : $agg[$pkey] = {
     *   poste_id, nom, code, ordre, total,
     *   sous: { $skey => { nom, total } }
     * }
     */
    private static function accumuler_poste( &$agg, $pkey, $pnom, $pcode, $pordre, $skey, $snom, $montant ) {
        $pkey = (string) $pkey;
        if ( ! isset( $agg[ $pkey ] ) ) {
            $agg[ $pkey ] = array(
                'poste_id' => $pkey,
                'nom'      => $pnom,
                'code'     => $pcode,
                'ordre'    => (int) $pordre,
                'total'    => 0.0,
                'sous'     => array(),
            );
        }
        $agg[ $pkey ]['total'] = round( $agg[ $pkey ]['total'] + (float) $montant, 2 );

        $skey = (string) $skey;
        if ( ! isset( $agg[ $pkey ]['sous'][ $skey ] ) ) {
            $agg[ $pkey ]['sous'][ $skey ] = array( 'nom' => $snom, 'total' => 0.0 );
        }
        $agg[ $pkey ]['sous'][ $skey ]['total'] = round( $agg[ $pkey ]['sous'][ $skey ]['total'] + (float) $montant, 2 );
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
                        'postes_bien'          => $bdata['postes'],
                        'total_charges_bien'   => $bdata['total_charges'],
                        'solde_report'         => (float) ( $b['solde_report'] ?? 0 ),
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
                        'postes_bien'            => $bdata['postes'],
                        'total_charges_bien'     => $bdata['total_charges'],
                        'note'                   => 'Aucun bail actif sur la période — charges à la charge du propriétaire',
                    ),
                );
            }
        }
        return $lignes;
    }
}
