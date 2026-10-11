<?php
/**
 * Classe Gerance_Ordre_Permanent.
 *
 * Génère un document A4 imprimable destiné au locataire, lui permettant
 * de mettre en place un ordre permanent dans son e-banking pour payer
 * automatiquement son loyer chaque mois.
 *
 * Caractéristiques du document :
 *   - Coordonnées bancaires du bailleur (priorité QR-IBAN, fallback IBAN classique)
 *   - Référence SCOR (ISO 11649) stable pour identifier le bail à chaque virement
 *   - Montant ventilé (loyer net + acompte charges)
 *   - Mode d'emploi pour les banques suisses principales
 *
 * La référence SCOR permet ensuite au moteur de rapprochement CAMT 053
 * d'identifier automatiquement de quel bail provient chaque virement permanent.
 *
 * @package Gerance
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Gerance_Ordre_Permanent {

    /**
     * Jour du mois recommandé pour l'exécution de l'ordre permanent.
     * Le 25 donne une marge confortable de 5-6 jours pour que les fonds
     * arrivent avant le 1er du mois suivant, tout en restant après les
     * dates de salaire habituelles en Suisse (25 ou fin de mois).
     */
    const JOUR_EXECUTION = 25;

    /**
     * Calcule une référence SCOR conforme à la norme ISO 11649.
     *
     * Format final : "RF" + 2 chiffres checksum + référence libre (max 21 chars).
     * Exemple : "RF18BAIL42LEFEBVRE"
     *
     * Algorithme :
     *   1. Construire la référence libre (alphanumérique, sans espaces)
     *   2. Concaténer ref_libre + "RF00"
     *   3. Convertir chaque lettre en chiffre (A=10, B=11, ..., Z=35)
     *   4. Calculer le grand nombre mod 97
     *   5. Checksum = 98 - reste
     *
     * @param int    $bail_id      ID du bail
     * @param string $personne_nom Nom du locataire (sera tronqué et nettoyé)
     * @return string Référence SCOR formatée (ex: "RF18BAIL42LEFEBVRE")
     */
    public static function compute_scor_reference( $bail_id, $personne_nom ) {
        // 1. Construire la référence libre
        //    Format: BAIL{id}{NOM_PROPRE}
        $bail_id_str = (string) intval( $bail_id );

        // Nettoyage du nom : majuscules, lettres seulement, max 14 chars
        $nom_propre = self::sanitize_for_scor( $personne_nom );
        $nom_propre = substr( $nom_propre, 0, 14 ); // garder de la marge pour BAIL + id

        $ref_libre = 'BAIL' . $bail_id_str . $nom_propre;
        // Sécurité : tronquer à 21 caractères maximum (norme ISO 11649)
        $ref_libre = substr( $ref_libre, 0, 21 );

        // 2. Construire la chaîne pour calcul mod-97
        //    ref_libre + RF + 00 (placeholder checksum)
        $check_str = $ref_libre . 'RF00';

        // 3. Convertir lettres en chiffres
        $numeric = '';
        $len = strlen( $check_str );
        for ( $i = 0; $i < $len; $i++ ) {
            $c = $check_str[ $i ];
            if ( ctype_digit( $c ) ) {
                $numeric .= $c;
            } elseif ( ctype_upper( $c ) ) {
                // A=10, B=11, ..., Z=35
                $numeric .= ( ord( $c ) - ord( 'A' ) + 10 );
            }
            // Les autres caractères sont ignorés (mais devraient avoir été nettoyés)
        }

        // 4. Calcul mod 97 sur un grand nombre (utilisation de bcmod si possible)
        if ( function_exists( 'bcmod' ) ) {
            $remainder = (int) bcmod( $numeric, '97' );
        } else {
            // Fallback : calcul mod 97 manuel chunk par chunk
            $remainder = 0;
            $chunk_len = strlen( $numeric );
            $pos = 0;
            while ( $pos < $chunk_len ) {
                $take = 9 - strlen( (string) $remainder );
                if ( $take < 1 ) $take = 1;
                $chunk = (string) $remainder . substr( $numeric, $pos, $take );
                $pos += $take;
                $remainder = ( (int) $chunk ) % 97;
            }
        }

        // 5. Checksum
        $checksum = 98 - $remainder;
        if ( $checksum < 10 ) {
            $checksum_str = '0' . $checksum;
        } else {
            $checksum_str = (string) $checksum;
        }

        return 'RF' . $checksum_str . $ref_libre;
    }

    /**
     * Nettoie une chaîne pour usage SCOR : enlève accents, espaces, ponctuation.
     * Conserve uniquement les lettres et chiffres ASCII en majuscules.
     */
    private static function sanitize_for_scor( $str ) {
        // Remplacer les accents (translit ASCII)
        $str = remove_accents( $str );
        // Majuscules
        $str = mb_strtoupper( $str, 'UTF-8' );
        // Garder seulement [A-Z0-9]
        $str = preg_replace( '/[^A-Z0-9]/', '', $str );
        return $str;
    }

    /**
     * Formate la référence SCOR en groupes de 4 caractères pour affichage humain.
     * Exemple: "RF18BAIL42LEFEBVRE" → "RF18 BAIL 42LE FEBV RE"
     */
    public static function format_scor_for_display( $scor ) {
        $clean = preg_replace( '/\s+/', '', $scor );
        return trim( chunk_split( $clean, 4, ' ' ) );
    }

    /**
     * Récupère l'IBAN classique du créancier pour l'ordre permanent.
     *
     * Note : on utilise l'IBAN classique et non le QR-IBAN, car l'ordre
     * permanent n'utilise pas le système de référence QR du standard
     * Swiss QR-bill. La référence SCOR (ISO 11649) suffit pour identifier
     * le bail lors du rapprochement bancaire.
     */
    public static function get_iban_to_use( $creancier ) {
        $iban = isset( $creancier['creancier_iban'] ) ? trim( $creancier['creancier_iban'] ) : '';
        return array(
            'value' => $iban,
            'label' => 'IBAN',
        );
    }

    /**
     * Formate un IBAN en groupes de 4 caractères pour lisibilité.
     * Exemple: "CH9300762011623852957" → "CH93 0076 2011 6238 5295 7"
     */
    public static function format_iban_for_display( $iban ) {
        $clean = preg_replace( '/\s+/', '', $iban );
        return trim( chunk_split( $clean, 4, ' ' ) );
    }

    /**
     * Génère le HTML A4 imprimable du document d'ordre permanent.
     *
     * @param array $payload {
     *     @type array $bail      Données du bail (loyer_mensuel_net, acompte_mensuel_charges, etc.)
     *     @type array $bien      Données du bien (designation, etage, n_interne, etc.)
     *     @type array $immeuble  Données de l'immeuble (nom, adresse, code_postal, ville)
     *     @type array $debiteur  Données du locataire (nom, prenom)
     *     @type array $creancier Coordonnées du bailleur (nom, adresse, code_postal, ville, iban, iban_qr)
     *     @type int   $jour_execution Jour du mois recommandé pour l'exécution (1-28)
     * }
     * @return string HTML complet (avec <html>, <head>, <body>)
     */
    public static function render_html( $payload ) {
        $bail      = $payload['bail'];
        $bien      = $payload['bien'] ?? array();
        $immeuble  = $payload['immeuble'] ?? array();
        $debiteur  = $payload['debiteur'] ?? array();
        $creancier = $payload['creancier'] ?? array();
        $jour_exec = self::JOUR_EXECUTION;

        // Calcul du total à virer
        $loyer_net  = (float) ( $bail['loyer_mensuel_net'] ?? 0 );
        $acompte    = (float) ( $bail['acompte_mensuel_charges'] ?? 0 );
        $total      = $loyer_net + $acompte;

        // Construction de la référence SCOR
        $nom_locataire = trim( ( $debiteur['nom'] ?? '' ) . ' ' . ( $debiteur['prenom'] ?? '' ) );
        $scor = self::compute_scor_reference( $bail['id'], $debiteur['nom'] ?? 'LOCATAIRE' );
        $scor_display = self::format_scor_for_display( $scor );

        // IBAN à utiliser
        $iban_info = self::get_iban_to_use( $creancier );
        $iban_display = self::format_iban_for_display( $iban_info['value'] );

        // Helper pour formater montants en CHF
        $fmt_chf = function( $montant ) {
            return number_format( $montant, 2, '.', "'" );
        };

        // Désignation complète du bien
        $bien_desc = trim(
            ( $bien['designation'] ?? '' )
            . ( ! empty( $bien['n_interne'] ) ? ' — n° ' . $bien['n_interne'] : '' )
        );

        ob_start();
        ?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Ordre permanent — <?php echo esc_html( $nom_locataire ); ?></title>
    <style>
        @page {
            size: A4;
            margin: 18mm 20mm;
        }
        * { box-sizing: border-box; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Helvetica Neue", Arial, sans-serif;
            font-size: 10.5pt;
            line-height: 1.5;
            color: #1F2937;
            margin: 0;
            padding: 0;
        }
        .header {
            border-bottom: 3px solid #FF6B1A;
            padding-bottom: 12pt;
            margin-bottom: 16pt;
        }
        .header h1 {
            color: #FF6B1A;
            font-size: 22pt;
            margin: 0 0 4pt 0;
            font-weight: 700;
        }
        .header .subtitle {
            color: #6B7280;
            font-size: 11pt;
            margin: 0;
        }
        .bail-info {
            background: #FFF4ED;
            border-left: 3px solid #FF6B1A;
            padding: 10pt 14pt;
            margin-bottom: 16pt;
            font-size: 10pt;
        }
        .bail-info p {
            margin: 0 0 2pt 0;
        }
        .bail-info strong {
            color: #C04E00;
        }
        h2 {
            color: #1F2937;
            font-size: 12.5pt;
            margin: 18pt 0 8pt 0;
            border-bottom: 1px solid #E5E7EB;
            padding-bottom: 4pt;
        }
        .info-grid {
            display: grid;
            grid-template-columns: 38mm 1fr;
            row-gap: 5pt;
            column-gap: 12pt;
            margin: 8pt 0 14pt 0;
        }
        .info-label {
            color: #6B7280;
            font-size: 9.5pt;
        }
        .info-value {
            color: #1F2937;
            font-weight: 500;
        }
        .iban-box {
            font-family: "SF Mono", Monaco, "Courier New", monospace;
            font-size: 11pt;
            font-weight: 700;
            background: #F9FAFB;
            padding: 6pt 10pt;
            border-radius: 3pt;
            display: inline-block;
            letter-spacing: 0.5pt;
        }
        .scor-box {
            font-family: "SF Mono", Monaco, "Courier New", monospace;
            font-size: 12pt;
            font-weight: 700;
            background: #FFF4ED;
            color: #C04E00;
            padding: 8pt 14pt;
            border: 2px solid #FF6B1A;
            border-radius: 4pt;
            display: inline-block;
            letter-spacing: 0.5pt;
        }
        .amount-table {
            width: 100%;
            margin: 8pt 0 14pt 0;
            border-collapse: collapse;
        }
        .amount-table td {
            padding: 4pt 0;
        }
        .amount-table .label {
            color: #6B7280;
        }
        .amount-table .value {
            text-align: right;
            font-family: "SF Mono", Monaco, "Courier New", monospace;
            font-weight: 500;
        }
        .amount-table .total {
            border-top: 1.5px solid #1F2937;
            padding-top: 6pt;
            font-weight: 700;
            font-size: 12pt;
            color: #FF6B1A;
        }
        .banks-list {
            margin-top: 10pt;
        }
        .bank {
            margin-bottom: 9pt;
            padding-left: 12pt;
            border-left: 2px solid #E5E7EB;
        }
        .bank strong {
            color: #1F2937;
            display: block;
            font-size: 10pt;
        }
        .bank em {
            color: #6B7280;
            font-style: normal;
            font-size: 9pt;
        }
        .footer {
            margin-top: 24pt;
            padding-top: 10pt;
            border-top: 1px solid #E5E7EB;
            font-size: 8.5pt;
            color: #6B7280;
            text-align: center;
        }
        .note {
            background: #FEF3C7;
            border: 1px solid #FBBF24;
            border-radius: 3pt;
            padding: 8pt 12pt;
            margin: 10pt 0;
            font-size: 9.5pt;
            color: #78350F;
        }
        @media print {
            body { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        }
        .print-btn {
            position: fixed;
            top: 12px;
            right: 12px;
            background: #FF6B1A;
            color: white;
            border: none;
            padding: 10px 18px;
            border-radius: 4px;
            font-size: 14px;
            cursor: pointer;
            font-weight: 600;
            box-shadow: 0 2px 8px rgba(0,0,0,0.15);
        }
        @media print {
            .print-btn { display: none; }
        }
    </style>
</head>
<body>
    <button class="print-btn" onclick="window.print()">🖨️ Imprimer / Enregistrer PDF</button>

    <div class="header">
        <h1>Ordre permanent</h1>
        <p class="subtitle">Informations bancaires pour le paiement automatique du loyer</p>
    </div>

    <div class="bail-info">
        <p><strong>Locataire :</strong> <?php echo esc_html( $nom_locataire ); ?></p>
        <p><strong>Bien loué :</strong> <?php echo esc_html( $bien_desc ); ?>
            <?php if ( ! empty( $immeuble['adresse'] ) ) : ?>
                — <?php echo esc_html( $immeuble['adresse'] ); ?>,
                <?php echo esc_html( $immeuble['code_postal'] . ' ' . $immeuble['ville'] ); ?>
            <?php endif; ?>
        </p>
        <p><strong>Date d'entrée :</strong> <?php echo esc_html( date( 'd.m.Y', strtotime( $bail['date_entree'] ?? 'now' ) ) ); ?></p>
    </div>

    <h2>Bénéficiaire</h2>
    <div class="info-grid">
        <span class="info-label">Nom :</span>
        <span class="info-value"><?php echo esc_html( $creancier['creancier_nom'] ?? '' ); ?></span>

        <span class="info-label">Adresse :</span>
        <span class="info-value">
            <?php echo esc_html( $creancier['creancier_adresse'] ?? '' ); ?><br>
            <?php echo esc_html( ( $creancier['creancier_code_postal'] ?? '' ) . ' ' . ( $creancier['creancier_ville'] ?? '' ) ); ?>
        </span>

        <span class="info-label"><?php echo esc_html( $iban_info['label'] ); ?> :</span>
        <span class="info-value">
            <span class="iban-box"><?php echo esc_html( $iban_display ); ?></span>
        </span>
    </div>

    <h2>Détails du virement permanent</h2>

    <table class="amount-table">
        <tr>
            <td class="label">Loyer mensuel net</td>
            <td class="value">CHF <?php echo $fmt_chf( $loyer_net ); ?></td>
        </tr>
        <?php if ( $acompte > 0 ) : ?>
        <tr>
            <td class="label">Acompte mensuel de charges</td>
            <td class="value">CHF <?php echo $fmt_chf( $acompte ); ?></td>
        </tr>
        <?php endif; ?>
        <tr class="total">
            <td>Montant total mensuel à virer</td>
            <td class="value">CHF <?php echo $fmt_chf( $total ); ?></td>
        </tr>
    </table>

    <div class="info-grid">
        <span class="info-label">Périodicité :</span>
        <span class="info-value">Mensuelle (chaque mois civil)</span>

        <span class="info-label">Date d'exécution :</span>
        <span class="info-value">
            Le <strong><?php echo $jour_exec; ?> de chaque mois</strong>
            <span style="color: #6B7280; font-size: 9.5pt;">
                (pour que les fonds arrivent avant le 1<sup>er</sup>)
            </span>
        </span>

        <span class="info-label">Référence à indiquer :</span>
        <span class="info-value">
            <span class="scor-box"><?php echo esc_html( $scor_display ); ?></span>
            <br>
            <span style="color: #6B7280; font-size: 9pt; margin-top: 4pt; display: inline-block;">
                Référence stable au format ISO 11649. À recopier exactement.
            </span>
        </span>

        <span class="info-label">Communication :</span>
        <span class="info-value">
            Loyer — <?php echo esc_html( $bien_desc ); ?>
            <span style="color: #9CA3AF; font-size: 9pt;">(facultatif)</span>
        </span>
    </div>

    <div class="note">
        <strong>⚠️ Important :</strong> recopiez la référence ci-dessus
        <strong>exactement</strong> dans votre ordre permanent. Elle permet
        au bailleur d'identifier automatiquement vos virements mensuels et
        évite tout risque de litige sur un paiement non rapproché.
    </div>

    <h2>Comment mettre en place l'ordre permanent</h2>

    <p style="margin-top: 4pt;">Connectez-vous à votre e-banking et cherchez la rubrique <em>« Ordres permanents »</em>, <em>« Standing orders »</em> ou <em>« Daueraufträge »</em>. Vous y trouverez un formulaire à remplir avec les informations ci-dessus.</p>

    <div class="banks-list">
        <div class="bank">
            <strong>PostFinance e-finance</strong>
            <em>Menu : Paiements → Ordre permanent → Nouvel ordre permanent</em>
        </div>
        <div class="bank">
            <strong>UBS / UBS key4</strong>
            <em>Menu : Paiements → Ordres permanents → Créer un nouvel ordre</em>
        </div>
        <div class="bank">
            <strong>Raiffeisen e-Banking</strong>
            <em>Menu : Paiements → Ordres permanents → Nouveau</em>
        </div>
        <div class="bank">
            <strong>Banque Cantonale Vaudoise (BCV)</strong>
            <em>Menu : Paiements → Ordres permanents</em>
        </div>
        <div class="bank">
            <strong>Banque Cantonale de Neuchâtel (BCN)</strong>
            <em>Menu : Paiements → Ordres permanents → Saisir</em>
        </div>
        <div class="bank">
            <strong>Autres banques cantonales (BCGE, BCF, BCJ, etc.)</strong>
            <em>Cherchez la rubrique « Ordres permanents » dans votre interface e-banking</em>
        </div>
        <div class="bank">
            <strong>Banques en ligne (Revolut, Neon, Yuh, Zak)</strong>
            <em>Section « Paiements récurrents » ou « Standing orders »</em>
        </div>
    </div>

    <div class="footer">
        Document généré le <?php echo esc_html( date( 'd.m.Y' ) ); ?> par 100gérance —
        Bail n° <?php echo esc_html( $bail['id'] ); ?> —
        Ce document n'a pas valeur d'engagement contractuel
    </div>
</body>
</html>
        <?php
        return ob_get_clean();
    }
}
