<?php
/**
 * Classe Gerance_Lettre_Engine.
 *
 * Moteur de génération de lettres à partir des modèles stockés en DB.
 * Gère :
 *  - le remplacement des variables {{xxx}} dans le corps du modèle,
 *  - le pré-remplissage automatique à partir d'un bail (locataire, montants...),
 *  - le rendu HTML A4 imprimable avec en-tête créancier + signature,
 *  - le rendu texte brut pour copie/email.
 *
 * @package Gerance
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Gerance_Lettre_Engine {

    /**
     * Liste de toutes les variables disponibles dans les modèles, avec leur description.
     * Utilisée pour l'aide à la saisie dans l'admin CRUD.
     */
    public static function variables_disponibles() {
        return array(
            'creancier' => array(
                'creancier_nom'         => 'Nom du bailleur',
                'creancier_adresse'     => 'Adresse complète du bailleur',
                'creancier_code_postal' => 'Code postal du bailleur',
                'creancier_ville'       => 'Ville du bailleur',
                'creancier_iban'        => 'IBAN (QR-IBAN) du bailleur',
            ),
            'locataire' => array(
                'civilite'              => 'Monsieur / Madame (à choisir avant impression)',
                'locataire_nom'         => 'Nom de famille du locataire',
                'locataire_prenom'      => 'Prénom du locataire',
                'locataire_nom_complet' => 'Prénom + Nom du locataire',
                'locataire_adresse'     => 'Adresse postale du locataire',
                'locataire_code_postal' => 'Code postal du locataire',
                'locataire_ville'       => 'Ville du locataire',
            ),
            'bien' => array(
                'bien_designation'      => 'Désignation du bien (ex: Appt. 3 pièces 2e étage)',
                'bien_etage'            => 'Étage du bien',
                'bien_n_interne'        => 'Numéro interne du bien',
                'immeuble_nom'          => 'Nom de l\'immeuble',
                'immeuble_adresse'      => 'Adresse de l\'immeuble',
                'immeuble_code_postal'  => 'Code postal de l\'immeuble',
                'immeuble_ville'        => 'Ville de l\'immeuble',
            ),
            'bail' => array(
                'loyer_net'             => 'Loyer mensuel net (CHF)',
                'acompte_charges'       => 'Acompte mensuel pour charges (CHF)',
                'mensuel_total'         => 'Total mensuel loyer + acompte (CHF)',
                'date_entree'           => 'Date d\'entrée du bail',
                'date_sortie'           => 'Date de sortie du bail (si applicable)',
                'caution_montant'       => 'Montant de la caution (CHF)',
            ),
            'contextuel' => array(
                'date_jour'             => 'Date du jour (rédaction)',
                'lieu_date'             => 'Lieu + date du jour (ex: Lausanne, le 14.05.2026)',
                'mois_concerne'         => 'Mois en lettres (ex: juillet 2026) — à compléter',
                'montant_du'            => 'Montant total dû (CHF) — à compléter',
                'date_limite_paiement'  => 'Date limite de paiement (J+30) — à compléter',
                'date_mise_en_demeure'  => 'Date de la mise en demeure précédente — à compléter',
                'date_fin_bail'         => 'Date d\'effet de la résiliation — à compléter',
                'detail_impaye'         => 'Détail ligne par ligne des impayés — à compléter',
                'autorite_conciliation' => 'Adresse complète de l\'autorité de conciliation — à compléter',
            ),
            'modif_loyer' => array(
                'date_prise_effet'      => 'Date d\'effet de la modification (ex: 01.10.2026) — à compléter',
                'nouveau_loyer'         => 'Nouveau loyer mensuel net (CHF) — à compléter',
                'nouveau_acompte'       => 'Nouvel acompte mensuel (CHF) — à compléter',
                'nouveau_total'         => 'Nouveau total mensuel (CHF) — à compléter',
                'difference'            => 'Différence en valeur absolue (CHF) — à compléter',
                'difference_signed'     => 'Différence signée (+ ou −) (CHF) — à compléter',
                'motivation_hausse'     => 'Motivation détaillée de la hausse — à compléter',
                'contexte_baisse'       => 'Contexte de la baisse (demande locataire, taux hyp, etc.) — à compléter',
                'annee_decompte'        => 'Année du décompte de référence — à compléter',
                'taux_ancien'           => 'Ancien taux hypothécaire de référence (%) — à compléter',
                'taux_nouveau'          => 'Nouveau taux hypothécaire de référence (%) — à compléter',
                'pct_hausse'            => 'Pourcentage de hausse appliqué — à compléter',
                'detail_calcul'         => 'Détail du calcul de l\'adaptation — à compléter',
            ),
            'edl_bail' => array(
                'date_edl_entree'       => 'Date de l\'état des lieux d\'entrée — à compléter',
                'heure_edl_entree'      => 'Heure de l\'état des lieux d\'entrée — à compléter',
                'date_edl'              => 'Date de l\'état des lieux — à compléter',
                'date_edl_sortie'       => 'Date de l\'état des lieux de sortie — à compléter',
                'type_edl'              => 'Type d\'EDL (d\'entrée / de sortie) — à compléter',
                'observations_edl'      => 'Observations particulières sur l\'EDL — à compléter',
                'travaux_a_realiser'    => 'Travaux/remises en état à effectuer — à compléter',
                'detail_retenues'       => 'Détail des retenues sur caution — à compléter',
                'total_retenues'        => 'Total des retenues (CHF) — à compléter',
                'montant_restitution'   => 'Montant net à restituer (CHF) — à compléter',
                'commentaire_libre'     => 'Commentaire libre — à compléter',
                'preavis_mois'          => 'Nombre de mois de préavis (généralement 3) — à compléter',
                'motivation_resiliation' => 'Motif de la résiliation (peut rester général) — à compléter',
                'description_faits'     => 'Description des faits observés — à compléter',
                'source_signalement'    => 'Source du signalement (voisin, régie, etc.) — à compléter',
                'regles_concernees'     => 'Rappel des règles concernées — à compléter',
            ),
            'sinistres' => array(
                'assureur_nom'          => 'Nom de la compagnie d\'assurance — à compléter',
                'n_police'              => 'Numéro de police d\'assurance — à compléter',
                'reference_assureur'    => 'Référence sinistre attribuée par l\'assureur — à compléter',
                'date_survenance'       => 'Date et heure de survenance du sinistre — à compléter',
                'date_constat'          => 'Date de constat du sinistre — à compléter',
                'date_declaration'      => 'Date de la déclaration initiale — à compléter',
                'date_decision'         => 'Date de la décision contestée — à compléter',
                'type_sinistre'         => 'Type de sinistre (dégât d\'eau, vol, incendie, RC, etc.) — à compléter',
                'description_sinistre'  => 'Description détaillée du sinistre et des dommages — à compléter',
                'cause_presumee'        => 'Cause présumée du sinistre — à compléter',
                'circonstances'         => 'Circonstances dans lesquelles le sinistre est survenu — à compléter',
                'tiers_implications'    => 'Tiers impliqués (responsable identifié, assurance, etc.) — à compléter',
                'estimation_dommages'   => 'Estimation provisoire des dommages (CHF) — à compléter',
                'liste_pieces_jointes'  => 'Liste des pièces jointes à la déclaration — à compléter',
                'description_situation' => 'Description d\'une situation à risque (préventif) — à compléter',
                'demande_specifique'    => 'Demande précise (visite, devis, expertise) — à compléter',
                'objet_courrier'        => 'Objet bref du courrier de suivi — à compléter',
                'contenu_courrier'      => 'Contenu du courrier de suivi/transmission — à compléter',
                'rappel_faits'          => 'Rappel des faits dans contestation — à compléter',
                'motifs_contestation'   => 'Motifs argumentés de la contestation — à compléter',
                'elements_justificatifs' => 'Éléments justificatifs nouveaux ou rappelés — à compléter',
            ),
            'tiers' => array(
                'destinataire_nom'        => 'Nom de la société/personne destinataire — à compléter',
                'destinataire_adresse'    => 'Adresse complète du destinataire — à compléter',
                'n_facture_contestee'     => 'Numéro de facture contestée — à compléter',
                'date_facture'            => 'Date de la facture contestée — à compléter',
                'montant_facture'         => 'Montant de la facture (CHF) — à compléter',
                'motifs_contestation_facture' => 'Motifs détaillés de la contestation — à compléter',
                'demande_correction'      => 'Demande de correction ou de justificatifs — à compléter',
                'montant_non_conteste'    => 'Montant non contesté qui sera payé (CHF) — à compléter',
                'n_contrat'               => 'Numéro de contrat ou de client — à compléter',
                'objet_contrat'           => 'Objet du contrat (fourniture, prestation) — à compléter',
                'adresse_fourniture'      => 'Adresse de fourniture du contrat — à compléter',
                'date_fin_contrat'        => 'Date d\'effet de la résiliation — à compléter',
                'motif_resiliation'       => 'Motif de la résiliation (déménagement, etc.) — à compléter',
                'nature_intervention'     => 'Nature de l\'intervention demandée — à compléter',
                'lieu_intervention'       => 'Adresse / lieu d\'intervention — à compléter',
                'description_intervention' => 'Description détaillée des travaux/prestations — à compléter',
                'contraintes'             => 'Contraintes particulières (horaires, accès) — à compléter',
                'delai_souhaite'          => 'Délai d\'exécution souhaité — à compléter',
                'n_commande'              => 'Numéro de commande ou de contrat — à compléter',
                'date_contrat'            => 'Date de signature du contrat — à compléter',
                'objet_prestation'        => 'Objet de la prestation contractée — à compléter',
                'description_manquement'  => 'Description du manquement constaté — à compléter',
                'prestation_attendue'     => 'Détail de la prestation attendue — à compléter',
                'delai_execution'         => 'Délai supplémentaire accordé (15 jours typique) — à compléter',
                'date_limite'             => 'Date limite d\'exécution — à compléter',
                'objet_administratif'     => 'Objet du courrier administratif — à compléter',
                'introduction'            => 'Phrase d\'introduction au courrier administratif — à compléter',
                'expose_situation'        => 'Exposé de la situation/des faits — à compléter',
                'demande_administrative'  => 'Demande précise à l\'administration — à compléter',
                'pieces_jointes'          => 'Liste des pièces jointes — à compléter',
            ),
        );
    }

    /**
     * Construit le contexte de variables auto-remplies à partir d'un bail.
     */
    public static function contexte_depuis_bail( $bail_id ) {
        $ctx = array();

        if ( $bail_id ) {
            $bail = Gerance_DB::get_bail_enrichi( $bail_id );
            if ( $bail ) {
                $personne = Gerance_DB::get_row( 'personnes', $bail['personne_id'] );
                $bien = Gerance_DB::get_row( 'biens', $bail['bien_id'] );
                $immeuble = $bien ? Gerance_DB::get_row( 'immeubles', $bien['immeuble_id'] ) : null;

                if ( $personne ) {
                    $ctx['locataire_nom']         = $personne['nom'] ?? '';
                    $ctx['locataire_prenom']      = $personne['prenom'] ?? '';
                    $ctx['locataire_nom_complet'] = trim( ( $personne['prenom'] ?? '' ) . ' ' . ( $personne['nom'] ?? '' ) );
                    $ctx['locataire_adresse']     = $personne['adresse'] ?? '';
                    $ctx['locataire_code_postal'] = $personne['code_postal'] ?? '';
                    $ctx['locataire_ville']       = $personne['ville'] ?? '';
                    // Civilité par défaut (à éditer)
                    $ctx['civilite']              = 'Madame, Monsieur';
                    // Si l'adresse perso est vide, utiliser celle du bien
                    if ( empty( $ctx['locataire_adresse'] ) && $immeuble ) {
                        $ctx['locataire_adresse']     = $immeuble['adresse'] ?? '';
                        $ctx['locataire_code_postal'] = $immeuble['code_postal'] ?? '';
                        $ctx['locataire_ville']       = $immeuble['ville'] ?? '';
                    }
                }

                if ( $bien ) {
                    $ctx['bien_designation'] = $bien['designation'] ?? '';
                    $ctx['bien_etage']       = $bien['etage'] ?? '';
                    $ctx['bien_n_interne']   = $bien['n_interne'] ?? '';
                }

                if ( $immeuble ) {
                    $ctx['immeuble_nom']         = $immeuble['nom'] ?? '';
                    $ctx['immeuble_adresse']     = $immeuble['adresse'] ?? '';
                    $ctx['immeuble_code_postal'] = $immeuble['code_postal'] ?? '';
                    $ctx['immeuble_ville']       = $immeuble['ville'] ?? '';
                }

                $ctx['loyer_net']       = number_format( (float) $bail['loyer_mensuel_net'], 2, '.', '' );
                $ctx['acompte_charges'] = number_format( (float) $bail['acompte_mensuel_charges'], 2, '.', '' );
                $ctx['mensuel_total']   = number_format( (float) $bail['loyer_mensuel_net'] + (float) $bail['acompte_mensuel_charges'], 2, '.', '' );
                $ctx['date_entree']     = $bail['date_entree'] ? mysql2date( 'd.m.Y', $bail['date_entree'] ) : '';
                $ctx['date_sortie']     = $bail['date_sortie'] ? mysql2date( 'd.m.Y', $bail['date_sortie'] ) : '';
                $ctx['caution_montant'] = number_format( (float) ( $bail['garantie_montant'] ?? ( $bail['caution_montant'] ?? 0 ) ), 2, '.', "'" );
            }
        }

        // Variables créancier (depuis settings)
        $creancier = Gerance_Settings::all();
        $ctx['creancier_nom']         = $creancier['creancier_nom'] ?? '';
        $ctx['creancier_adresse']     = $creancier['creancier_adresse'] ?? '';
        $ctx['creancier_code_postal'] = $creancier['creancier_code_postal'] ?? '';
        $ctx['creancier_ville']       = $creancier['creancier_ville'] ?? '';
        $ctx['creancier_iban']        = Gerance_QR_Bill::format_iban_for_display( $creancier['creancier_iban_qr'] ?? '' );

        // Variables contextuelles auto
        $ctx['date_jour']  = date_i18n( 'd.m.Y' );
        $ctx['lieu_date']  = ( $creancier['creancier_ville'] ?? '' ) . ', le ' . date_i18n( 'd.m.Y' );

        // Valeurs par défaut pour variables à compléter manuellement
        $ctx['mois_concerne']         = '';
        $ctx['montant_du']            = '';
        $ctx['date_limite_paiement']  = '';
        $ctx['date_mise_en_demeure']  = '';
        $ctx['date_fin_bail']         = '';
        $ctx['detail_impaye']         = '';
        $ctx['autorite_conciliation'] = Gerance_Settings::get( 'autorite_conciliation_defaut', '' );
        if ( empty( $ctx['autorite_conciliation'] ) ) {
            $ctx['autorite_conciliation'] = "Autorité régionale de conciliation en matière de baux à loyer\n[adresse à compléter dans Paramètres]";
        }

        return $ctx;
    }

    /**
     * Étend un contexte avec les variables d'un dossier sinistre.
     * Utilisé pour les courriers d'assurance (déclaration, suivi, contestation, etc.)
     */
    public static function enrichir_avec_sinistre( $ctx, $sinistre_id ) {
        if ( ! $sinistre_id ) return $ctx;
        $sinistre = Gerance_DB::get_row( 'sinistres', $sinistre_id );
        if ( ! $sinistre ) return $ctx;

        // Si pas de bail spécifié mais le sinistre est lié à un bail, enrichir aussi
        if ( ! empty( $sinistre['bail_id'] ) && empty( $ctx['locataire_nom_complet'] ) ) {
            $ctx_bail = self::contexte_depuis_bail( $sinistre['bail_id'] );
            $ctx = array_merge( $ctx_bail, $ctx );
        }

        // Si pas d'immeuble mais sinistre rattaché, idem
        if ( empty( $ctx['immeuble_adresse'] ) && ! empty( $sinistre['immeuble_id'] ) ) {
            $immeuble = Gerance_DB::get_row( 'immeubles', $sinistre['immeuble_id'] );
            if ( $immeuble ) {
                $ctx['immeuble_nom']         = $immeuble['nom'] ?? '';
                $ctx['immeuble_adresse']     = $immeuble['adresse'] ?? '';
                $ctx['immeuble_code_postal'] = $immeuble['code_postal'] ?? '';
                $ctx['immeuble_ville']       = $immeuble['ville'] ?? '';
            }
        }
        if ( empty( $ctx['bien_designation'] ) && ! empty( $sinistre['bien_id'] ) ) {
            $bien = Gerance_DB::get_row( 'biens', $sinistre['bien_id'] );
            if ( $bien ) {
                $ctx['bien_designation'] = $bien['designation'] ?? '';
                $ctx['bien_etage']       = $bien['etage'] ?? '';
                $ctx['bien_n_interne']   = $bien['n_interne'] ?? '';
            }
        }

        // Données du dossier sinistre
        $ctx['assureur_nom']        = $sinistre['assureur_nom'] ?? '';
        $ctx['n_police']            = $sinistre['n_police'] ?? '';
        $ctx['reference_assureur']  = $sinistre['reference_assureur'] ?? '';
        $ctx['date_survenance']     = $sinistre['date_survenance'] ? mysql2date( 'd.m.Y', $sinistre['date_survenance'] ) : '';
        $ctx['date_constat']        = $sinistre['date_constat'] ? mysql2date( 'd.m.Y', $sinistre['date_constat'] ) : '';
        $ctx['date_declaration']    = $sinistre['date_declaration'] ? mysql2date( 'd.m.Y', $sinistre['date_declaration'] ) : '';
        $types_sinistre = array(
            'degat_eau' => 'Dégât d\'eau', 'incendie' => 'Incendie', 'vol' => 'Vol / cambriolage', 'vandalisme' => 'Vandalisme',
            'bris_glace' => 'Bris de glace', 'tempete' => 'Tempête / grêle', 'rc_tiers' => 'Responsabilité civile (tiers lésé)',
            'rc_locataire' => 'Responsabilité civile (locataire fautif)', 'electrique' => 'Panne électrique / surchauffe',
            'chauffage' => 'Panne chauffage', 'autre' => 'Autre',
        );
        $ctx['type_sinistre']       = $types_sinistre[ $sinistre['type'] ?? '' ] ?? ( $sinistre['type'] ?? '' );
        $ctx['description_sinistre'] = $sinistre['description'] ?? '';
        $ctx['cause_presumee']      = $sinistre['cause_presumee'] ?? '';
        $ctx['circonstances']       = $sinistre['circonstances'] ?? '';
        $ctx['estimation_dommages'] = $sinistre['estimation_dommages'] !== null
            ? number_format( (float) $sinistre['estimation_dommages'], 2, '.', '' ) : '';

        // Tiers
        $tiers_str = '';
        if ( ! empty( $sinistre['tiers_responsable'] ) ) {
            $tiers_str = 'Tiers responsable identifié : ' . $sinistre['tiers_responsable'];
            if ( ! empty( $sinistre['tiers_assurance'] ) ) {
                $tiers_str .= ' (couvert par : ' . $sinistre['tiers_assurance'] . ')';
            }
        } else {
            $tiers_str = 'Aucun tiers responsable identifié à ce stade.';
        }
        $ctx['tiers_implications'] = $tiers_str;

        // Adresser le courrier à l'assureur (override destinataire)
        if ( ! empty( $sinistre['assureur_nom'] ) ) {
            $ctx['locataire_nom_complet'] = $sinistre['assureur_nom'];
            $ctx['locataire_nom']         = $sinistre['assureur_nom'];
            $ctx['locataire_prenom']      = '';
            if ( ! empty( $sinistre['assureur_adresse'] ) ) {
                // Parser l'adresse multi-lignes (rue / cp+ville)
                $lignes = array_filter( array_map( 'trim', explode( "\n", $sinistre['assureur_adresse'] ) ) );
                $ctx['locataire_adresse']     = implode( "\n", $lignes );
                $ctx['locataire_code_postal'] = '';
                $ctx['locataire_ville']       = '';
            }
        }

        return $ctx;
    }

    /**
     * Remplace les variables {{xxx}} dans un texte par les valeurs du contexte.
     * Si une variable n'est pas trouvée, elle est laissée telle quelle (avec un
     * surlignage si demandé via $highlight_missing).
     */
    public static function appliquer_variables( $texte, $contexte, $highlight_missing = false ) {
        return preg_replace_callback(
            '/\{\{([a-z_0-9]+)\}\}/i',
            function( $matches ) use ( $contexte, $highlight_missing ) {
                $key = $matches[1];
                if ( isset( $contexte[ $key ] ) && $contexte[ $key ] !== '' ) {
                    return $contexte[ $key ];
                }
                if ( $highlight_missing ) {
                    return '[' . $key . ']';
                }
                return $matches[0];
            },
            $texte
        );
    }

    /**
     * Détecte les variables encore non remplies dans un texte.
     */
    public static function variables_manquantes( $texte ) {
        $matches = array();
        preg_match_all( '/\{\{([a-z_0-9]+)\}\}/i', $texte, $matches );
        return array_unique( $matches[1] );
    }

    /**
     * Rendu HTML A4 d'une lettre.
     *
     * @param array $payload {
     *   modele: array (row de gerance_lettres_modeles),
     *   contexte: array (variables → valeurs),
     *   include_signature_block: bool (par défaut true),
     * }
     */
    public static function render_html( $payload ) {
        $modele   = $payload['modele'];
        $ctx      = $payload['contexte'];
        $include_signature = $payload['include_signature_block'] ?? true;

        $objet  = self::appliquer_variables( $modele['objet'] ?? '', $ctx );
        $corps  = self::appliquer_variables( $modele['corps'] ?? '', $ctx );
        $titre  = $modele['titre'];

        // Adresse destinataire : priorité aux variables génériques tiers (destinataire_*)
        // sinon fallback sur le locataire (cas standard locataire/sinistre)
        if ( ! empty( $ctx['destinataire_nom'] ) ) {
            $destinataire_html = esc_html( $ctx['destinataire_nom'] );
            if ( ! empty( $ctx['destinataire_adresse'] ) ) {
                $destinataire_html .= '<br>' . nl2br( esc_html( $ctx['destinataire_adresse'] ) );
            }
        } else {
            $destinataire_html = esc_html( $ctx['locataire_nom_complet'] ?? '' );
            if ( ! empty( $ctx['locataire_adresse'] ) ) {
                $destinataire_html .= '<br>' . nl2br( esc_html( $ctx['locataire_adresse'] ) );
            }
            $cp_ville = trim( ( $ctx['locataire_code_postal'] ?? '' ) . ' ' . ( $ctx['locataire_ville'] ?? '' ) );
            if ( $cp_ville !== '' ) {
                $destinataire_html .= '<br>' . esc_html( $cp_ville );
            }
        }

        ob_start();
        ?><!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<title><?php echo esc_html( $titre ); ?> — <?php echo esc_html( $ctx['locataire_nom_complet'] ?? '' ); ?></title>
<style>
@page { size: A4 portrait; margin: 0; }
* { box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
html, body { margin: 0; padding: 0; background: #e5e7eb; font-family: "Helvetica Neue", Helvetica, Arial, sans-serif; color: #000; font-size: 11pt; line-height: 1.5; }
@media print { html, body { background: #fff; height: auto; } .no-print { display: none !important; } .invoice-page { height: auto !important; min-height: 0 !important; overflow: visible !important; box-shadow: none; margin: 0; } .invoice-page + .invoice-page { page-break-before: always; break-before: page; } }
.invoice-page { width: 210mm; min-height: 297mm; margin: 0 auto; background: #fff; box-shadow: 0 4px 12px rgba(0,0,0,0.15); overflow: hidden; }
@media print { .invoice-page { box-shadow: none; } }
.letter { padding: 28mm 25mm 25mm 25mm; }
.creancier { font-size: 10pt; line-height: 1.35; margin-bottom: 12mm; }
.creancier .nom { font-weight: bold; font-size: 11.5pt; }
.recipient { margin-left: 105mm; min-height: 30mm; font-size: 11pt; line-height: 1.4; }
.lieu-date { margin: 10mm 0 8mm 105mm; font-size: 11pt; }
.objet { font-weight: bold; font-size: 11pt; margin: 6mm 0 8mm; padding-bottom: 2mm; border-bottom: 0.4mm solid #000; }
.body { white-space: pre-line; text-align: justify; }
.recommande-bandeau {
    display: inline-block; padding: 1mm 3mm; background: #dc2626; color: #fff;
    font-size: 9pt; font-weight: bold; letter-spacing: 0.5px;
    margin-bottom: 4mm; text-transform: uppercase;
}
.signature { margin-top: 14mm; }
.signature-nom { font-weight: bold; }
.signature-line { display: inline-block; width: 60mm; border-bottom: 0.2mm solid #555; height: 8mm; }
.legal-notes {
    margin-top: 14mm; padding: 4mm; background: #fef3c7; border-left: 0.8mm solid #d97706;
    font-size: 9pt; line-height: 1.4; color: #5a3a00;
    white-space: pre-line;
}
.legal-notes strong { color: #92400e; }
.print-toolbar { position: fixed; top: 0; left: 0; right: 0; background: #1f2937; color: white; padding: 10px 16px; display: flex; gap: 10px; align-items: center; z-index: 9999; font-size: 14px; }
.print-toolbar button, .print-toolbar a { background: #3b82f6; color: white; border: none; padding: 6px 14px; border-radius: 4px; cursor: pointer; text-decoration: none; font-size: 14px; }
.print-toolbar a { background: transparent; border: 1px solid #6b7280; }
.print-toolbar .info { color: #9ca3af; font-size: 12px; margin-left: auto; }
body.has-toolbar { padding-top: 56px; padding-bottom: 30px; }
@media print { body.has-toolbar { padding: 0; } .print-toolbar { display: none; } }
</style>
</head>
<body class="has-toolbar">

<div class="print-toolbar no-print">
    <strong><?php echo esc_html( $titre ); ?></strong>
    · <?php echo esc_html( $ctx['locataire_nom_complet'] ?? '' ); ?>
    <button type="button" onclick="this.blur();setTimeout(function(){window.print();},250);">Imprimer / Enregistrer en PDF</button>
    <a href="javascript:history.back()">Retour</a>
    <span class="info">Ctrl/Cmd+P puis « Enregistrer au format PDF »</span>
</div>

<div class="invoice-page">
    <div class="letter">
        <div class="creancier">
            <div class="nom"><?php echo esc_html( $ctx['creancier_nom'] ?? '' ); ?></div>
            <?php echo nl2br( esc_html( $ctx['creancier_adresse'] ?? '' ) ); ?><br>
            <?php echo esc_html( ( $ctx['creancier_code_postal'] ?? '' ) . ' ' . ( $ctx['creancier_ville'] ?? '' ) ); ?>
        </div>

        <div class="recipient"><?php echo $destinataire_html; ?></div>

        <div class="lieu-date"><?php echo esc_html( $ctx['lieu_date'] ?? '' ); ?></div>

        <?php if ( ! empty( $modele['recommande'] ) ) : ?>
            <div class="recommande-bandeau">Envoi recommandé</div>
        <?php endif; ?>

        <div class="objet">Objet : <?php echo esc_html( $objet ); ?></div>

        <div class="body"><?php echo esc_html( $corps ); ?></div>

        <?php if ( $include_signature ) : ?>
            <div class="signature">
                <div class="signature-nom"><?php echo esc_html( $ctx['creancier_nom'] ?? '' ); ?></div>
                <div class="signature-line"></div>
            </div>
        <?php endif; ?>

        <?php if ( ! empty( $modele['mentions_legales'] ) ) : ?>
            <div class="legal-notes no-print">
                <strong>⚠ Notes pour le bailleur (non imprimées) :</strong>
                <?php echo esc_html( $modele['mentions_legales'] ); ?>
            </div>
        <?php endif; ?>
    </div>
</div>

</body>
</html>
        <?php
        return ob_get_clean();
    }

    /**
     * Rendu texte brut pour copie email.
     */
    public static function render_texte( $payload ) {
        $modele = $payload['modele'];
        $ctx    = $payload['contexte'];

        $objet  = self::appliquer_variables( $modele['objet'] ?? '', $ctx );
        $corps  = self::appliquer_variables( $modele['corps'] ?? '', $ctx );

        $output  = "Objet : " . $objet . "\n";
        $output .= str_repeat( '-', 60 ) . "\n\n";
        $output .= $corps . "\n\n";
        $output .= ( $ctx['creancier_nom'] ?? '' ) . "\n";
        return $output;
    }
}
