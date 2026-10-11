<?php
/**
 * Page Loyers - Émission de factures de loyer avec QR-bill.
 *
 * Actions :
 *  /gerance/loyers/                          → liste des bails actifs + bouton émettre
 *  /gerance/loyers/facture/{bail_id}/?mois=YYYY-MM
 *                                            → affichage HTML imprimable d'une facture
 *
 * @package Gerance
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$action = Gerance_Frontend::current_action();
$id = Gerance_Frontend::current_id();
$base_url = Gerance_Frontend::url( 'loyers' );

// ============================================================
// Helper interne : construire le payload d'une facture pour 1 bail + 1 mois
// ============================================================

function gerance_build_invoice_payload( $bail_id, $mois, $regul_decompte_id = 0 ) {
    $bail = Gerance_DB::get_bail_enrichi( $bail_id );
    if ( ! $bail ) return null;

    $creancier = Gerance_Settings::all();
    if ( empty( $creancier['creancier_iban_qr'] ) ) return null;

    $bien = Gerance_DB::get_row( 'biens', $bail['bien_id'] );
    $immeuble = $bien ? Gerance_DB::get_row( 'immeubles', $bien['immeuble_id'] ) : null;
    $debiteur = Gerance_DB::get_row( 'personnes', $bail['personne_id'] );

    if ( $debiteur && empty( $debiteur['adresse'] ) && $immeuble ) {
        $debiteur['adresse'] = $immeuble['adresse'];
        $debiteur['code_postal'] = $immeuble['code_postal'] ?? '';
        $debiteur['ville'] = $immeuble['ville'] ?? '';
        $debiteur['pays'] = 'CH';
    }

    $loyer = (float) $bail['loyer_mensuel_net'];
    $acompte = (float) $bail['acompte_mensuel_charges'];
    $total_avant = $loyer + $acompte;
    if ( $total_avant <= 0 && ! $regul_decompte_id ) return null;

    // ============================================================
    // Régularisation décompte (optionnelle)
    // ============================================================
    $regularisation = null;
    $solde_applique = 0;
    if ( $regul_decompte_id ) {
        $decompte = Gerance_DB::get_decompte_enrichi( $regul_decompte_id );
        if ( $decompte && in_array( $decompte['statut'], array( 'definitif', 'envoye' ), true ) ) {
            $ligne = Gerance_DB::get_ligne_decompte( $regul_decompte_id, $bail_id );
            if ( $ligne && abs( (float) $ligne['solde'] ) > 0.005 ) {
                $solde = (float) $ligne['solde'];
                // Bornage : si solde négatif et |solde| > total_avant, on borne pour
                // ne jamais produire une facture négative.
                if ( $solde < 0 && abs( $solde ) > $total_avant ) {
                    $solde_applique = -$total_avant; // on déduit jusqu'à 0
                    $reliquat       = $solde - $solde_applique; // < 0, reste en faveur du locataire
                } else {
                    $solde_applique = $solde;
                    $reliquat       = 0;
                }
                $regularisation = array(
                    'decompte'       => $decompte,
                    'solde'          => $solde,
                    'solde_applique' => $solde_applique,
                    'reliquat'       => $reliquat,
                );
            }
        }
    }

    $total = $total_avant + $solde_applique;
    if ( $total <= 0.005 ) $total = 0; // arrondi proprement

    // Référence QRR : standard sauf si régularisation (préfixe distinct pour rapprochement)
    if ( $regularisation ) {
        $qrr = Gerance_QR_Bill::build_qrr_reference(
            20000 + (int) $regul_decompte_id,
            $mois,
            $bail_id
        );
    } else {
        $qrr = Gerance_QR_Bill::build_qrr_reference( $bail_id, $mois );
    }

    $message = $regularisation
        ? 'Loyer ' . $mois . ' + régularisation ' . mysql2date( 'Y', $regularisation['decompte']['date_debut'] )
        : 'Loyer ' . $mois;

    $qr_data = Gerance_QR_Bill::build_qr_data_string( array(
        'iban'      => $creancier['creancier_iban_qr'],
        'creancier' => array(
            'nom'           => $creancier['creancier_nom'],
            'adresse_ligne' => $creancier['creancier_adresse'],
            'code_postal'   => $creancier['creancier_code_postal'],
            'ville'         => $creancier['creancier_ville'],
            'pays'          => $creancier['creancier_pays'],
        ),
        'debiteur'  => array(
            'nom'           => trim( ( $debiteur['prenom'] ?? '' ) . ' ' . ( $debiteur['nom'] ?? '' ) ),
            'adresse_ligne' => $debiteur['adresse'] ?? '',
            'code_postal'   => $debiteur['code_postal'] ?? '',
            'ville'         => $debiteur['ville'] ?? '',
            'pays'          => $debiteur['pays'] ?? 'CH',
        ),
        'montant'   => $total,
        'devise'    => 'CHF',
        'reference' => $qrr,
        'message'   => $message,
    ) );

    return array(
        'bail'           => $bail,
        'mois_concerne'  => $mois,
        'date_emission'  => date( 'Y-m-d' ),
        'creancier'      => $creancier,
        'debiteur'       => $debiteur ?: array(),
        'bien'           => $bien ?: array(),
        'immeuble'       => $immeuble ?: array(),
        'loyer'          => $loyer,
        'acompte'        => $acompte,
        'total'          => $total,
        'total_avant_regul' => $total_avant,
        'regularisation' => $regularisation,
        'qrr'            => $qrr,
        'qr_data'        => $qr_data,
        'message'        => $message,
    );
}

// ============================================================
// Helper interne : construire le payload d'une quittance (facture acquittée)
// pour 1 bail + 1 mois, à partir des encaissements validés rapprochés.
// Retourne null si aucun encaissement validé n'est trouvé pour la période,
// ou si le bail / créancier est introuvable.
// ============================================================

function gerance_build_quittance_payload( $bail_id, $mois, $enc_id = 0 ) {
    $bail = Gerance_DB::get_bail_enrichi( $bail_id );
    if ( ! $bail ) return null;

    $creancier = Gerance_Settings::all();
    $bien      = Gerance_DB::get_row( 'biens', $bail['bien_id'] );
    $immeuble  = $bien ? Gerance_DB::get_row( 'immeubles', $bien['immeuble_id'] ) : null;
    $debiteur  = Gerance_DB::get_row( 'personnes', $bail['personne_id'] );

    if ( $debiteur && empty( $debiteur['adresse'] ) && $immeuble ) {
        $debiteur['adresse']     = $immeuble['adresse'];
        $debiteur['code_postal'] = $immeuble['code_postal'] ?? '';
        $debiteur['ville']       = $immeuble['ville'] ?? '';
        $debiteur['pays']        = 'CH';
    }

    // Récupération des encaissements validés à rapprocher.
    $encaissements = array();
    if ( $enc_id ) {
        $enc = Gerance_DB::get_row( 'encaissements', $enc_id );
        // Sécurité : l'encaissement doit appartenir au bail et être validé.
        if ( $enc && (int) $enc['bail_id'] === (int) $bail_id && $enc['statut'] === 'valide' ) {
            $encaissements = array( $enc );
            if ( ! empty( $enc['mois_concerne'] ) ) {
                $mois = $enc['mois_concerne'];
            }
        }
    } else {
        // Tous les encaissements validés du bail pour le mois concerné.
        $all = Gerance_DB::get_encaissements_enrichis( array(
            'bail_id'       => $bail_id,
            'mois_concerne' => $mois,
            'statut'        => 'valide',
        ) );
        $encaissements = $all ?: array();
    }

    if ( empty( $encaissements ) ) return null;

    // Agrégation des montants reçus + détail des paiements.
    $tot_loyer = 0.0; $tot_acompte = 0.0; $tot_autres = 0.0;
    $paiements = array();
    $date_paiement = '';
    foreach ( $encaissements as $e ) {
        $tot_loyer   += (float) $e['montant_loyer'];
        $tot_acompte += (float) $e['montant_acompte'];
        $tot_autres  += (float) $e['montant_autres'];
        $paiements[] = array(
            'date'      => $e['date_ecriture'],
            'mode'      => $e['mode'] ?? 'virement',
            'reference' => $e['reference_bancaire'] ?? '',
            'montant'   => (float) $e['montant_loyer'] + (float) $e['montant_acompte'] + (float) $e['montant_autres'],
        );
        if ( $e['date_ecriture'] > $date_paiement ) $date_paiement = $e['date_ecriture'];
    }
    $total = $tot_loyer + $tot_acompte + $tot_autres;

    $lignes = array(
        array( 'libelle' => 'Loyer net — ' . Gerance_QR_Bill::mois_label_public( $mois ), 'montant' => $tot_loyer ),
        array( 'libelle' => 'Acompte de charges et accessoires',                            'montant' => $tot_acompte ),
    );
    if ( abs( $tot_autres ) > 0.005 ) {
        $lignes[] = array( 'libelle' => 'Autres montants', 'montant' => $tot_autres );
    }

    // Référence d'affichage : QRR théorique du loyer (cohérente avec la facture émise).
    $reference = Gerance_QR_Bill::format_qrr_for_display(
        Gerance_QR_Bill::build_qrr_reference( $bail_id, $mois )
    );

    return array(
        'bail'          => $bail,
        'mois_concerne' => $mois,
        'date_emission' => date( 'Y-m-d' ),
        'creancier'     => $creancier,
        'debiteur'      => $debiteur ?: array(),
        'bien'          => $bien ?: array(),
        'immeuble'      => $immeuble ?: array(),
        'lignes'        => $lignes,
        'total'         => $total,
        'reference'     => $reference,
        'paiements'     => $paiements,
        'date_paiement' => $date_paiement ?: date( 'Y-m-d' ),
    );
}

// ============================================================
// Action : génération batch (plusieurs baux × plusieurs mois)
// ============================================================

if ( $action === 'batch' ) {
    // Récupérer mois début/fin : soit YYYY-MM directement, soit éclaté en année + mois
    $mois_debut = isset( $_GET['mois_debut'] ) ? sanitize_text_field( $_GET['mois_debut'] ) : '';
    $mois_fin   = isset( $_GET['mois_fin'] )   ? sanitize_text_field( $_GET['mois_fin'] )   : $mois_debut;

    // Si éclaté : annee_debut + mois_debut_num, recomposer
    if ( ! $mois_debut && isset( $_GET['annee_debut'], $_GET['mois_debut_num'] ) ) {
        $mois_debut = sprintf( '%04d-%02d', absint( $_GET['annee_debut'] ), absint( $_GET['mois_debut_num'] ) );
    }
    if ( ! $mois_fin && isset( $_GET['annee_fin'], $_GET['mois_fin_num'] ) ) {
        $mois_fin = sprintf( '%04d-%02d', absint( $_GET['annee_fin'] ), absint( $_GET['mois_fin_num'] ) );
    }

    $bail_ids   = isset( $_GET['bails'] )      ? (array) $_GET['bails']                     : array();
    $bail_ids   = array_map( 'absint', $bail_ids );
    $bail_ids   = array_filter( $bail_ids );

    if ( ! preg_match( '/^\d{4}-(0[1-9]|1[0-2])$/', $mois_debut ) ) {
        Gerance_Flash::error( 'Mois début invalide.' );
        wp_safe_redirect( $base_url );
        exit;
    }
    if ( ! preg_match( '/^\d{4}-(0[1-9]|1[0-2])$/', $mois_fin ) ) $mois_fin = $mois_debut;
    if ( $mois_fin < $mois_debut ) $mois_fin = $mois_debut;
    if ( empty( $bail_ids ) ) {
        Gerance_Flash::error( 'Aucun bail sélectionné pour le batch.' );
        wp_safe_redirect( $base_url );
        exit;
    }

    // Construction de la liste de mois
    $mois_list = array();
    $cursor = new DateTime( $mois_debut . '-01' );
    $stop = new DateTime( $mois_fin . '-01' );
    while ( $cursor <= $stop ) {
        $mois_list[] = $cursor->format( 'Y-m' );
        $cursor->modify( '+1 month' );
        if ( count( $mois_list ) > 24 ) break; // garde-fou : max 24 mois
    }

    // Récupérer les régularisations demandées : tableau bail_id => decompte_id
    $reguls = isset( $_GET['regul'] ) && is_array( $_GET['regul'] ) ? $_GET['regul'] : array();
    $reguls_clean = array();
    foreach ( $reguls as $bid => $did ) {
        $bid = absint( $bid ); $did = absint( $did );
        if ( $bid && $did ) $reguls_clean[ $bid ] = $did;
    }

    // Génération des payloads
    $payloads = array();
    $regul_payloads = array(); // pour rendu 3-pages séparé
    foreach ( $mois_list as $m ) {
        foreach ( $bail_ids as $bid ) {
            // La régularisation ne s'applique QUE sur le 1er mois de la période (pas sur tous)
            $apply_regul = ( $m === $mois_list[0] ) && isset( $reguls_clean[ $bid ] );
            $regul_id = $apply_regul ? $reguls_clean[ $bid ] : 0;

            $p = gerance_build_invoice_payload( $bid, $m, $regul_id );
            if ( ! $p ) continue;

            if ( $apply_regul && ! empty( $p['regularisation'] ) ) {
                $regul_payloads[] = $p; // sera rendu en 3 pages
            } else {
                $payloads[] = $p;
            }
        }
    }

    if ( empty( $payloads ) && empty( $regul_payloads ) ) {
        Gerance_Flash::error( 'Aucune facture générée. Vérifiez les baux sélectionnés et le QR-IBAN créancier.' );
        wp_safe_redirect( $base_url );
        exit;
    }

    // Purge buffers
    while ( ob_get_level() > 0 ) { ob_end_clean(); }

    // Si on a uniquement des régul (1 seul bail, 1 seul mois) : rendu 3-pages dédié
    if ( ! empty( $regul_payloads ) && empty( $payloads ) && count( $regul_payloads ) === 1 ) {
        $rp = $regul_payloads[0];
        echo gerance_render_regularisation_full( $rp );
        exit;
    }

    // Sinon : on rend tout en multi-pages standard (factures normales + factures régularisées)
    // Pour les factures régularisées, on insère lettre + décompte avant la facture.
    $all_payloads = array();
    foreach ( $regul_payloads as $rp ) {
        // On préparera l'insertion via render_invoices_multi étendu, mais plus simple :
        // on génère séparément et on concatène. Pour rester compact, on rend chaque
        // régularisation comme un mini-document 3 pages puis on agrège.
        // → on fait juste passer en multi standard pour la facture, ET on prépend
        // les lettres+décomptes dans une variable séparée.
        $all_payloads[] = $rp;
    }
    $all_payloads = array_merge( $all_payloads, $payloads );
    echo Gerance_QR_Bill::render_invoices_multi( $all_payloads );
    exit;
}

/**
 * Génère le HTML complet de régularisation (lettre + décompte + facture)
 * pour UN bail. Wrapper qui construit les sous-payloads nécessaires.
 */
function gerance_render_regularisation_full( $facture_payload ) {
    $regul = $facture_payload['regularisation'];
    $decompte_enrichi = Gerance_DB::get_decompte_enrichi( $regul['decompte']['id'] );

    // Recalculer le décompte pour avoir les détails par bail
    $result = Gerance_Decompte_Engine::compute( $decompte_enrichi['immeuble_id'], $decompte_enrichi['date_debut'], $decompte_enrichi['date_fin'] );

    $bail_id = (int) $facture_payload['bail']['id'];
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
        // Garde-fou : on retombe sur la facture seule
        return Gerance_QR_Bill::render_invoice_html( $facture_payload );
    }

    // Compléter adresse du débiteur dans bail_data si vide
    if ( $bail_data['personne'] && empty( $bail_data['personne']['adresse'] ) ) {
        $bail_data['personne']['adresse']     = $decompte_enrichi['immeuble_adresse'] ?? '';
        $bail_data['personne']['code_postal'] = $decompte_enrichi['immeuble_code_postal'] ?? '';
        $bail_data['personne']['ville']       = $decompte_enrichi['immeuble_ville'] ?? '';
        $bail_data['personne']['pays']        = 'CH';
    }

    return Gerance_QR_Bill::render_document_regularisation_complet( array(
        'creancier'        => $facture_payload['creancier'],
        'debiteur'         => $facture_payload['debiteur'],
        'bien'             => $facture_payload['bien'],
        'immeuble'         => array(
            'nom'         => $decompte_enrichi['immeuble_nom'],
            'adresse'     => $decompte_enrichi['immeuble_adresse'],
            'code_postal' => $decompte_enrichi['immeuble_code_postal'],
            'ville'       => $decompte_enrichi['immeuble_ville'],
        ),
        'decompte'         => $regul['decompte'],
        'decompte_enrichi' => $decompte_enrichi,
        'bail_data'        => $bail_data,
        'bien_data'        => $bien_data,
        'solde'            => $regul['solde'],
        'solde_applique'   => $regul['solde_applique'],
        'reliquat'         => $regul['reliquat'],
        'mois_facture'     => $facture_payload['mois_concerne'],
        'total_facture_avant' => $facture_payload['total_avant_regul'],
        'total_facture_apres' => $facture_payload['total'],
        'facture_payload'  => $facture_payload,
    ) );
}

// ============================================================
// Action : génération d'une facture pour un bail + mois donné
// ============================================================

if ( $action === 'facture' && $id ) {
    $bail = Gerance_DB::get_bail_enrichi( $id );
    if ( ! $bail ) {
        Gerance_Flash::error( 'Bail introuvable.' );
        wp_safe_redirect( $base_url );
        exit;
    }

    // Mois concerné : GET param sinon mois courant
    $mois = isset( $_GET['mois'] ) ? sanitize_text_field( $_GET['mois'] ) : date( 'Y-m' );
    if ( ! preg_match( '/^\d{4}-(0[1-9]|1[0-2])$/', $mois ) ) {
        $mois = date( 'Y-m' );
    }

    // Récupérer les coordonnées créancier (settings)
    $creancier = Gerance_Settings::all();
    if ( empty( $creancier['creancier_iban_qr'] ) ) {
        Gerance_Flash::error( 'Aucun QR-IBAN créancier configuré. Renseignez-le dans Paramètres avant d\'émettre une facture.' );
        wp_safe_redirect( Gerance_Frontend::url( 'parametres' ) );
        exit;
    }

    // Bien et immeuble
    $bien = Gerance_DB::get_row( 'biens', $bail['bien_id'] );
    $immeuble = $bien ? Gerance_DB::get_row( 'immeubles', $bien['immeuble_id'] ) : null;

    // Débiteur (locataire)
    $debiteur = Gerance_DB::get_row( 'personnes', $bail['personne_id'] );

    // Si l'adresse du débiteur n'est pas renseignée, on prend l'adresse du bien
    // (situation normale pour un locataire actif logé)
    if ( $debiteur && empty( $debiteur['adresse'] ) && $immeuble ) {
        $debiteur['adresse'] = $immeuble['adresse'];
        $debiteur['code_postal'] = $immeuble['code_postal'] ?? '';
        $debiteur['ville'] = $immeuble['ville'] ?? '';
        $debiteur['pays'] = 'CH';
    }

    // Montants
    $loyer = (float) $bail['loyer_mensuel_net'];
    $acompte = (float) $bail['acompte_mensuel_charges'];
    $total = $loyer + $acompte;

    if ( $total <= 0 ) {
        Gerance_Flash::error( 'Le total de ce bail est nul (loyer et acompte à 0). Aucune facture ne peut être émise.' );
        wp_safe_redirect( $base_url );
        exit;
    }

    // Référence QRR
    $qrr = Gerance_QR_Bill::build_qrr_reference( $id, $mois );

    // Chaîne QR (pour usage futur, encodage graphique)
    $qr_data = Gerance_QR_Bill::build_qr_data_string( array(
        'iban'      => $creancier['creancier_iban_qr'],
        'creancier' => array(
            'nom'         => $creancier['creancier_nom'],
            'adresse_ligne'  => $creancier['creancier_adresse'],
            'code_postal' => $creancier['creancier_code_postal'],
            'ville'       => $creancier['creancier_ville'],
            'pays'        => $creancier['creancier_pays'],
        ),
        'debiteur'  => array(
            'nom'         => trim( ( $debiteur['prenom'] ?? '' ) . ' ' . ( $debiteur['nom'] ?? '' ) ),
            'adresse_ligne'  => $debiteur['adresse'] ?? '',
            'code_postal' => $debiteur['code_postal'] ?? '',
            'ville'       => $debiteur['ville'] ?? '',
            'pays'        => $debiteur['pays'] ?? 'CH',
        ),
        'montant'   => $total,
        'devise'    => 'CHF',
        'reference' => $qrr,
        'message'   => 'Loyer ' . $mois,
    ) );

    // Stocker la chaîne QR dans le HTML en commentaire (pour debug + future intégration)
    // Avant l'output, on purge tout buffer
    while ( ob_get_level() > 0 ) { ob_end_clean(); }

    $html = Gerance_QR_Bill::render_invoice_html( array(
        'bail'          => $bail,
        'mois_concerne' => $mois,
        'date_emission' => date( 'Y-m-d' ),
        'creancier'     => $creancier,
        'debiteur'      => $debiteur ?: array(),
        'bien'          => $bien ?: array(),
        'immeuble'      => $immeuble ?: array(),
        'loyer'         => $loyer,
        'acompte'       => $acompte,
        'total'         => $total,
        'qrr'           => $qrr,
        'qr_data'       => $qr_data,
        'message'       => 'Loyer ' . $mois,
    ) );

    // Ajouter en HTML un commentaire avec la chaîne QR pour debug
    $html = str_replace( '</body>', "<!-- QR-data:\n" . esc_html( $qr_data ) . "\n-->\n</body>", $html );

    echo $html;
    exit;
}

// ============================================================
// Action : génération d'une quittance de loyer (facture acquittée)
//   /gerance/loyers/quittance/{bail_id}/?mois=YYYY-MM
//   /gerance/loyers/quittance/{bail_id}/?enc={encaissement_id}
// ============================================================

if ( $action === 'quittance' && $id ) {
    $bail = Gerance_DB::get_bail_enrichi( $id );
    if ( ! $bail ) {
        Gerance_Flash::error( 'Bail introuvable.' );
        wp_safe_redirect( $base_url );
        exit;
    }

    $enc_id = isset( $_GET['enc'] ) ? absint( $_GET['enc'] ) : 0;

    $mois = isset( $_GET['mois'] ) ? sanitize_text_field( $_GET['mois'] ) : date( 'Y-m' );
    if ( ! preg_match( '/^\d{4}-(0[1-9]|1[0-2])$/', $mois ) ) {
        $mois = date( 'Y-m' );
    }

    $payload = gerance_build_quittance_payload( $id, $mois, $enc_id );

    if ( ! $payload ) {
        // Pas d'encaissement validé rapproché : une quittance certifie un paiement reçu,
        // on invite donc à saisir l'encaissement correspondant d'abord.
        Gerance_Flash::error(
            'Aucun encaissement validé n\'est enregistré pour ce bail sur la période '
            . esc_html( Gerance_QR_Bill::mois_label_public( $mois ) )
            . '. Saisissez d\'abord l\'encaissement reçu, puis rééditez la quittance.'
        );
        wp_safe_redirect( add_query_arg( 'bail_id', (int) $id, Gerance_Frontend::url( 'encaissements', 'nouveau' ) ) );
        exit;
    }

    while ( ob_get_level() > 0 ) { ob_end_clean(); }
    echo Gerance_QR_Bill::render_quittance_html( $payload );
    exit;
}

// ============================================================
// Liste : tous les baux actifs + actions
// ============================================================

$baux = Gerance_DB::get_baux_enrichis( array( 'statut' => 'actif' ) );
$creancier = Gerance_Settings::all();
$has_qr_iban = ! empty( $creancier['creancier_iban_qr'] );

// Mois sélectionné (filtre principal)
$mois_courant = isset( $_GET['mois'] ) ? sanitize_text_field( $_GET['mois'] ) : date( 'Y-m' );
if ( ! preg_match( '/^\d{4}-(0[1-9]|1[0-2])$/', $mois_courant ) ) {
    $mois_courant = date( 'Y-m' );
}

// Pour chaque bail, vérifier si un encaissement existe déjà pour ce mois
$encaisses_mois = array();
global $wpdb;
$rows = $wpdb->get_results(
    $wpdb->prepare(
        "SELECT bail_id, COUNT(*) AS nb
           FROM " . Gerance_DB::table( 'encaissements' ) . "
          WHERE mois_concerne = %s AND statut = 'valide'" . Gerance_Tenant::clause() . "
          GROUP BY bail_id",
        $mois_courant
    ),
    ARRAY_A
);
foreach ( $rows as $r ) {
    $encaisses_mois[ (int) $r['bail_id'] ] = (int) $r['nb'];
}
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h2 class="mb-0">Émission des factures de loyer</h2>
    <a href="<?php echo esc_url( Gerance_Frontend::url( 'parametres' ) ); ?>" class="btn btn-sm btn-outline-secondary">
        <i class="bi bi-gear"></i> Paramètres créancier
    </a>
</div>

<?php if ( ! $has_qr_iban ) : ?>
    <div class="alert alert-warning">
        <strong>QR-IBAN créancier non configuré.</strong>
        Renseignez votre QR-IBAN dans <a href="<?php echo esc_url( Gerance_Frontend::url( 'parametres' ) ); ?>">Paramètres</a>
        (section « Créancier ») avant d'émettre des factures.
        Un QR-IBAN est un IBAN dont le code institution (positions 5-9) se situe entre 30000 et 31999 ; il est délivré par votre banque
        sur demande, distinct de l'IBAN classique.
    </div>
<?php else : ?>
    <div class="alert alert-info py-2 mb-3">
        <small>
            <strong>Créancier :</strong> <?php echo esc_html( $creancier['creancier_nom'] ); ?>
            · QR-IBAN <code><?php echo esc_html( Gerance_QR_Bill::format_iban_for_display( $creancier['creancier_iban_qr'] ) ); ?></code>
        </small>
    </div>
<?php endif; ?>

<?php
// Préparer les mois en français pour les selects
$mois_fr = array(
    1 => 'Janvier', 2 => 'Février', 3 => 'Mars', 4 => 'Avril',
    5 => 'Mai', 6 => 'Juin', 7 => 'Juillet', 8 => 'Août',
    9 => 'Septembre', 10 => 'Octobre', 11 => 'Novembre', 12 => 'Décembre',
);
$annee_courante = (int) date( 'Y' );
$annees_dispo = range( $annee_courante - 1, $annee_courante + 3 );
$mois_default = isset( $_GET['mois'] ) ? $_GET['mois'] : date( 'Y-m' );
if ( ! preg_match( '/^(\d{4})-(\d{2})$/', $mois_default, $mm ) ) {
    $mois_default = date( 'Y-m' );
    $annee_default = (int) date( 'Y' );
    $mois_num_default = (int) date( 'm' );
} else {
    $annee_default = (int) $mm[1];
    $mois_num_default = (int) $mm[2];
}
?>

<!-- ============================================================ -->
<!-- Bloc principal : sélection période + baux + bouton émettre  -->
<!-- ============================================================ -->
<?php if ( empty( $baux ) ) : ?>
    <div class="alert alert-info">
        Aucun bail actif. <a href="<?php echo esc_url( Gerance_Frontend::url( 'baux', 'nouveau' ) ); ?>">Créer un bail</a>.
    </div>
<?php else : ?>

    <form method="get" action="<?php echo esc_url( Gerance_Frontend::url( 'loyers', 'batch' ) ); ?>" target="_blank" id="gerance-batch-form">

        <div class="card mb-3">
            <div class="card-header bg-light">
                <strong><i class="bi bi-calendar3"></i> Période à facturer</strong>
            </div>
            <div class="card-body">
                <div class="row g-3 align-items-end">
                    <div class="col-md-5">
                        <label class="form-label mb-1 fw-bold">Du mois de</label>
                        <div class="d-flex gap-2">
                            <select name="mois_debut_num" class="form-select" style="max-width: 160px;">
                                <?php foreach ( $mois_fr as $num => $lib ) : ?>
                                    <option value="<?php echo $num; ?>" <?php selected( $num, $mois_num_default ); ?>>
                                        <?php echo $lib; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <select name="annee_debut" class="form-select" style="max-width: 100px;">
                                <?php foreach ( $annees_dispo as $a ) : ?>
                                    <option value="<?php echo $a; ?>" <?php selected( $a, $annee_default ); ?>>
                                        <?php echo $a; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="col-md-5">
                        <label class="form-label mb-1 fw-bold">Jusqu'au mois de <small class="text-muted fw-normal">(inclus)</small></label>
                        <div class="d-flex gap-2">
                            <select name="mois_fin_num" class="form-select" style="max-width: 160px;">
                                <?php foreach ( $mois_fr as $num => $lib ) : ?>
                                    <option value="<?php echo $num; ?>" <?php selected( $num, $mois_num_default ); ?>>
                                        <?php echo $lib; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <select name="annee_fin" class="form-select" style="max-width: 100px;">
                                <?php foreach ( $annees_dispo as $a ) : ?>
                                    <option value="<?php echo $a; ?>" <?php selected( $a, $annee_default ); ?>>
                                        <?php echo $a; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="col-md-2 d-flex flex-column gap-2">
                        <button type="submit" class="btn btn-primary <?php echo ! $has_qr_iban ? 'disabled' : ''; ?>"
                                <?php echo ! $has_qr_iban ? 'disabled' : ''; ?>>
                            <i class="bi bi-printer-fill"></i> Émettre
                        </button>
                    </div>
                </div>

                <div class="row g-2 mt-2">
                    <div class="col-12">
                        <div class="d-flex gap-2 align-items-center">
                            <small class="text-muted">Raccourcis :</small>
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-preset="current">Ce mois</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-preset="next">Mois prochain</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-preset="quarter">Trimestre en cours</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-preset="semester">Semestre en cours</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-preset="year">Année <?php echo $annee_courante; ?></button>
                            <span class="text-muted small ms-auto">Max 24 mois consécutifs.</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <strong><i class="bi bi-people"></i> Locataires à facturer (<?php echo count( $baux ); ?>)</strong>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="batch-select-all">Tout cocher</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="batch-select-none">Tout décocher</button>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-hover mb-0 align-middle">
                    <thead>
                        <tr>
                            <th style="width:40px;" class="text-center">
                                <input type="checkbox" id="batch-master-check" class="form-check-input" checked>
                            </th>
                            <th>Bien</th>
                            <th>Locataire</th>
                            <th class="text-end">Loyer</th>
                            <th class="text-end">Acompte</th>
                            <th class="text-end">Total / mois</th>
                            <th>Régularisation</th>
                            <th class="text-end" style="width:90px;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ( $baux as $b ) :
                            $total_mois = (float) $b['loyer_mensuel_net'] + (float) $b['acompte_mensuel_charges'];
                            $nom_loc = trim( ( $b['personne_prenom'] ?? '' ) . ' ' . ( $b['personne_nom'] ?? '' ) );
                            $decomptes_applicables = Gerance_DB::get_decomptes_applicables_pour_bail( $b['id'] );
                        ?>
                            <tr>
                                <td class="text-center">
                                    <input type="checkbox" name="bails[]" value="<?php echo (int) $b['id']; ?>"
                                           class="form-check-input batch-bail-check" checked>
                                </td>
                                <td>
                                    <strong><?php echo esc_html( $b['bien_designation'] ?? '—' ); ?></strong>
                                    <?php if ( ! empty( $b['immeuble_nom'] ) ) : ?>
                                        <div class="text-muted small"><?php echo esc_html( $b['immeuble_nom'] ); ?></div>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo esc_html( $nom_loc ?: '—' ); ?></td>
                                <td class="text-end"><?php echo number_format( (float) $b['loyer_mensuel_net'], 2, ',', "\xc2\xa0" ); ?></td>
                                <td class="text-end"><?php echo number_format( (float) $b['acompte_mensuel_charges'], 2, ',', "\xc2\xa0" ); ?></td>
                                <td class="text-end fw-bold"><?php echo number_format( $total_mois, 2, ',', "\xc2\xa0" ); ?></td>
                                <td>
                                    <?php if ( ! empty( $decomptes_applicables ) ) : ?>
                                        <select name="regul[<?php echo (int) $b['id']; ?>]" class="form-select form-select-sm">
                                            <option value="">— Sans régularisation —</option>
                                            <?php foreach ( $decomptes_applicables as $da ) :
                                                $solde = (float) $da['ligne_solde'];
                                                $annee_da = mysql2date( 'Y', $da['date_debut'] );
                                                $sens = $solde > 0 ? 'à payer' : 'remb.';
                                                $label_da = 'Décompte ' . $annee_da . ' : ' .
                                                    ( $solde >= 0 ? '+' : '−' ) .
                                                    number_format( abs( $solde ), 2, ',', "\xc2\xa0" ) . ' CHF (' . $sens . ')';
                                            ?>
                                                <option value="<?php echo (int) $da['id']; ?>"><?php echo esc_html( $label_da ); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <small class="text-muted">Appliquée sur le 1<sup>er</sup> mois de la période</small>
                                    <?php else : ?>
                                        <span class="text-muted small">—</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <div class="btn-group btn-group-sm" role="group">
                                        <a href="<?php echo esc_url( add_query_arg( 'mois', $mois_default, Gerance_Frontend::url( 'loyers', 'facture', $b['id'] ) ) ); ?>"
                                           target="_blank"
                                           class="btn btn-sm btn-outline-secondary <?php echo ! $has_qr_iban ? 'disabled' : ''; ?>"
                                           <?php echo ! $has_qr_iban ? 'aria-disabled="true" tabindex="-1"' : ''; ?>
                                           title="Voir la facture QR pour le 1er mois sélectionné">
                                            <i class="bi bi-eye"></i>
                                        </a>
                                        <a href="<?php echo esc_url( add_query_arg( 'mois', $mois_default, Gerance_Frontend::url( 'loyers', 'quittance', $b['id'] ) ) ); ?>"
                                           target="_blank"
                                           class="btn btn-sm btn-outline-success"
                                           title="Éditer une quittance (facture acquittée) pour le 1er mois sélectionné, à partir des encaissements validés">
                                            <i class="bi bi-receipt"></i>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="card-footer small text-muted">
                Le bouton <strong>Émettre</strong> ouvre tous les bulletins cochés dans un nouvel onglet (1 facture = 1 page A4).
                Ctrl/Cmd+P pour enregistrer le tout en un PDF multi-pages.
            </div>
        </div>
    </form>

    <script>
    (function(){
        // Cocher / décocher tout
        var master = document.getElementById('batch-master-check');
        var checks = document.querySelectorAll('.batch-bail-check');
        if (master) master.addEventListener('change', function(){
            checks.forEach(function(c){ c.checked = master.checked; });
        });
        var btnAll = document.getElementById('batch-select-all');
        var btnNone = document.getElementById('batch-select-none');
        if (btnAll) btnAll.addEventListener('click', function(){
            checks.forEach(function(c){ c.checked = true; });
            if (master) master.checked = true;
        });
        if (btnNone) btnNone.addEventListener('click', function(){
            checks.forEach(function(c){ c.checked = false; });
            if (master) master.checked = false;
        });

        // Presets de période
        function setMois(annee, mois, prefix) {
            var sa = document.querySelector('select[name="annee_' + prefix + '"]');
            var sm = document.querySelector('select[name="mois_' + prefix + '_num"]');
            if (sa) sa.value = annee;
            if (sm) sm.value = mois;
        }
        document.querySelectorAll('[data-preset]').forEach(function(btn){
            btn.addEventListener('click', function(){
                var p = btn.getAttribute('data-preset');
                var now = new Date();
                var y = now.getFullYear();
                var m = now.getMonth() + 1;
                if (p === 'current') {
                    setMois(y, m, 'debut');
                    setMois(y, m, 'fin');
                } else if (p === 'next') {
                    var ny = m === 12 ? y + 1 : y;
                    var nm = m === 12 ? 1 : m + 1;
                    setMois(ny, nm, 'debut');
                    setMois(ny, nm, 'fin');
                } else if (p === 'quarter') {
                    var qstart = Math.floor((m - 1) / 3) * 3 + 1;
                    setMois(y, qstart, 'debut');
                    setMois(y, qstart + 2, 'fin');
                } else if (p === 'semester') {
                    var sstart = m <= 6 ? 1 : 7;
                    setMois(y, sstart, 'debut');
                    setMois(y, sstart + 5, 'fin');
                } else if (p === 'year') {
                    setMois(y, 1, 'debut');
                    setMois(y, 12, 'fin');
                }
            });
        });
    })();
    </script>

    <div class="alert alert-success mt-3 small">
        <strong>QR Code graphique :</strong> embarqué dans chaque bulletin (ISO 18004, niveau M).
        Scannez avec votre app bancaire pour vérifier que les coordonnées de paiement sont correctement reconnues.
    </div>
<?php endif; ?>
