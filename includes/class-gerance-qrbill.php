<?php
/**
 * Classe Gerance_QR_Bill.
 *
 * Génère le HTML d'une facture de loyer A4 conforme à la norme Swiss QR-bill v2.2
 * (SIX Interbank Clearing) avec section paiement et récépissé.
 *
 * Le QR Code lui-même (datamatrix swiss-cross) n'est pas encore rendu en
 * graphique : un placeholder visuel est dessiné à l'emplacement exact
 * (46×46 mm). La référence QRR et la chaîne de données QR sont en revanche
 * calculées correctement et affichées en clair en bas de page pour permettre
 * une saisie manuelle dans une app bancaire en attendant le QR graphique.
 *
 * Référence SIX : "Implementation Guidelines QR-bill v2.2" (2022).
 *
 * @package Gerance
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Gerance_QR_Bill {

    /**
     * Calcule le chiffre de contrôle modulo 10 récursif (norme SIX QRR).
     *
     * Algorithme : table de transition Mod 10 récursif définie par SIX.
     * Source : "Implementation Guidelines QR-bill" annexe.
     *
     * @param string $digits 26 chiffres
     * @return int Chiffre de contrôle (0-9)
     */
    public static function mod10_recursive_check_digit( $digits ) {
        // Table Mod 10 récursif (norme SIX)
        $table = array(
            array( 0, 9, 4, 6, 8, 2, 7, 1, 3, 5 ),
            array( 9, 4, 6, 8, 2, 7, 1, 3, 5, 0 ),
            array( 4, 6, 8, 2, 7, 1, 3, 5, 0, 9 ),
            array( 6, 8, 2, 7, 1, 3, 5, 0, 9, 4 ),
            array( 8, 2, 7, 1, 3, 5, 0, 9, 4, 6 ),
            array( 2, 7, 1, 3, 5, 0, 9, 4, 6, 8 ),
            array( 7, 1, 3, 5, 0, 9, 4, 6, 8, 2 ),
            array( 1, 3, 5, 0, 9, 4, 6, 8, 2, 7 ),
            array( 3, 5, 0, 9, 4, 6, 8, 2, 7, 1 ),
            array( 5, 0, 9, 4, 6, 8, 2, 7, 1, 3 ),
        );
        $carry = 0;
        $digits = preg_replace( '/[^0-9]/', '', (string) $digits );
        $len = strlen( $digits );
        for ( $i = 0; $i < $len; $i++ ) {
            $d = (int) $digits[ $i ];
            $carry = $table[ $carry ][ $d ];
        }
        // Le chiffre de contrôle est celui qui ramène le carry à 0
        $inverse = array( 0, 9, 8, 7, 6, 5, 4, 3, 2, 1 );
        return $inverse[ $carry ];
    }

    /**
     * Construit une référence QRR de 27 chiffres.
     *
     * Composition : 26 chiffres utiles + 1 chiffre de contrôle mod10 récursif.
     * On encode : YYYYMM (6) + bail_id (8 zéro-paddés) + N° séquence (12 zéro-paddés)
     *           = 26 chiffres
     *
     * @param int    $bail_id     ID du bail
     * @param string $mois_concerne Format AAAA-MM
     * @param int    $sequence    Numéro de séquence (par défaut 1)
     * @return string 27 chiffres
     */
    public static function build_qrr_reference( $bail_id, $mois_concerne, $sequence = 1 ) {
        $mois = preg_replace( '/[^0-9]/', '', $mois_concerne ); // YYYYMM
        $mois = str_pad( substr( $mois, 0, 6 ), 6, '0', STR_PAD_RIGHT );
        $bail = str_pad( (string) (int) $bail_id, 8, '0', STR_PAD_LEFT );
        $seq  = str_pad( (string) (int) $sequence, 12, '0', STR_PAD_LEFT );
        $base = $mois . $bail . $seq;
        $base = substr( $base, 0, 26 );
        $check = self::mod10_recursive_check_digit( $base );
        return $base . $check;
    }

    /**
     * Formate une référence QRR pour affichage (groupes de 5+5+5+5+5+2 depuis la droite).
     * Exemple : 21 00000 00000 03139 47143 00901 → "21 00000 00000 03139 47143 00901 7"
     */
    public static function format_qrr_for_display( $qrr ) {
        $qrr = preg_replace( '/[^0-9]/', '', (string) $qrr );
        $len = strlen( $qrr );
        if ( $len === 0 ) return '';
        // Grouper par 5 depuis la droite
        $rev = strrev( $qrr );
        $parts = str_split( $rev, 5 );
        $parts = array_map( 'strrev', $parts );
        return implode( ' ', array_reverse( $parts ) );
    }

    /**
     * Formate un IBAN pour affichage par groupes de 4.
     */
    public static function format_iban_for_display( $iban ) {
        $iban = preg_replace( '/\s+/', '', strtoupper( (string) $iban ) );
        return trim( implode( ' ', str_split( $iban, 4 ) ) );
    }

    /**
     * Construit la chaîne de données Swiss QR Code (à encoder dans le QR graphique).
     *
     * Format SIX QR-bill v2.2 : 35 champs séparés par CRLF.
     * Réf. : "Implementation Guidelines QR-bill v2.2" section 4.2.1.
     *
     * @param array $payload {
     *   iban: string (QR-IBAN obligatoire pour référence QRR)
     *   creancier: array{ nom, adresse_ligne, code_postal, ville, pays }
     *   debiteur:  array{ nom, adresse_ligne, code_postal, ville, pays }
     *   montant:   float
     *   devise:    string (CHF / EUR)
     *   reference: string (27 chiffres QRR)
     *   message:   string (libellé visible, max 140 chars)
     * }
     * @return string
     */
    public static function build_qr_data_string( $payload ) {
        // SIX Implementation Guidelines QR-bill v2.2 §3.3 :
        // séparateur d'éléments = LF (0x0A) UNIQUEMENT, jamais CRLF.
        $eol = "\n";
        $lines = array();

        // QRType (000)
        $lines[] = 'SPC';
        // Version (010)
        $lines[] = '0200';
        // Coding Type (020)
        $lines[] = '1';
        // CdtrInf - IBAN (030)
        $lines[] = preg_replace( '/\s+/', '', strtoupper( $payload['iban'] ?? '' ) );
        // CdtrInf - Cdtr (031-038) : 7 lignes
        $c = $payload['creancier'] ?? array();
        $lines[] = 'S'; // structured address
        $lines[] = self::truncate( $c['nom'] ?? '', 70 );
        $lines[] = self::truncate( $c['adresse_ligne'] ?? '', 70 );
        $lines[] = self::truncate( $c['numero_maison'] ?? '', 16 );
        $lines[] = self::truncate( $c['code_postal'] ?? '', 16 );
        $lines[] = self::truncate( $c['ville'] ?? '', 35 );
        $lines[] = self::truncate( $c['pays'] ?? 'CH', 2 );
        // UltmtCdtrInf - 7 lignes (toujours vides, deprecated v2.2)
        for ( $i = 0; $i < 7; $i++ ) $lines[] = '';
        // CcyAmt - Amt (040)
        $montant = isset( $payload['montant'] ) ? number_format( (float) $payload['montant'], 2, '.', '' ) : '';
        $lines[] = $montant;
        // CcyAmt - Ccy (041)
        $lines[] = $payload['devise'] ?? 'CHF';
        // UltmtDbtr (050-057) : 7 lignes
        $d = $payload['debiteur'] ?? array();
        if ( ! empty( $d['nom'] ) ) {
            $lines[] = 'S';
            $lines[] = self::truncate( $d['nom'], 70 );
            $lines[] = self::truncate( $d['adresse_ligne'] ?? '', 70 );
            $lines[] = self::truncate( $d['numero_maison'] ?? '', 16 );
            $lines[] = self::truncate( $d['code_postal'] ?? '', 16 );
            $lines[] = self::truncate( $d['ville'] ?? '', 35 );
            $lines[] = self::truncate( $d['pays'] ?? 'CH', 2 );
        } else {
            for ( $i = 0; $i < 7; $i++ ) $lines[] = '';
        }
        // RmtInf - Tp (060)
        $ref = preg_replace( '/[^0-9]/', '', $payload['reference'] ?? '' );
        $lines[] = $ref ? 'QRR' : 'NON';
        // RmtInf - Ref (061)
        $lines[] = $ref;
        // RmtInf - Ustrd (062)
        $lines[] = self::truncate( $payload['message'] ?? '', 140 );
        // Trailer (063)
        $lines[] = 'EPD';
        // RmtInf - StrdBkgInf (064)
        $lines[] = '';

        return implode( $eol, $lines );
    }

    private static function truncate( $s, $max ) {
        $s = (string) $s;
        if ( mb_strlen( $s ) <= $max ) return $s;
        return mb_substr( $s, 0, $max );
    }

    /**
     * Génère le HTML A4 complet de la facture de loyer avec QR-bill.
     *
     * @param array $payload {
     *   bail: array (bail enrichi)
     *   mois_concerne: string 'YYYY-MM'
     *   date_emission: string YYYY-MM-DD
     *   creancier: array (Gerance_Settings::all())
     *   debiteur:  array{ nom, prenom, adresse, code_postal, ville, pays }
     *   bien:      array (designation, etage, n_interne)
     *   immeuble:  array (nom, adresse, code_postal, ville)
     *   loyer:     float
     *   acompte:   float
     *   total:     float
     *   qrr:       string (27 chiffres)
     *   qr_data:   string (chaîne complète pour le QR Code)
     * }
     * @return string HTML complet (avec DOCTYPE, prêt à imprimer).
     */
    public static function render_invoice_html( $payload ) {
        $mois_label = self::format_mois_label( $payload['mois_concerne'] );
        $iban_disp = self::format_iban_for_display( $payload['creancier']['creancier_iban_qr'] ?? '' );
        $qrr_disp  = self::format_qrr_for_display( $payload['qrr'] );
        $montant_disp = number_format( (float) $payload['total'], 2, '.', ' ' );
        $debiteur_html = self::format_address_html( $payload['debiteur'] );
        $creancier_html = self::format_creancier_address_html( $payload['creancier'] );
        $debiteur_name = trim( ( $payload['debiteur']['prenom'] ?? '' ) . ' ' . ( $payload['debiteur']['nom'] ?? '' ) );
        $qr_payload = $payload['qr_data'] ?? '';
        $qr_svg = Gerance_QR_Encoder::encode_to_svg( $qr_payload, 46, true );

        ob_start();
        ?><!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<title>Facture loyer <?php echo esc_html( $mois_label ); ?> — <?php echo esc_html( $debiteur_name ); ?></title>
<style>
@page { size: A4 portrait; margin: 0; }
* { box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
html, body { margin: 0; padding: 0; background: #e5e7eb; font-family: "Helvetica Neue", Helvetica, Arial, sans-serif; color: #000; }
@media print { html, body { background: #fff; } .no-print { display: none !important; } .invoice-page { height: auto !important; min-height: 0 !important; overflow: visible !important; box-shadow: none; margin: 0; } .invoice-page + .invoice-page { page-break-before: always; break-before: page; } .invoice-layout, .invoice-layout td.cell-top { height: auto !important; } }

/* ============================================================
   Page A4 : table HTML pour layout robuste à l'impression
   ============================================================ */
.invoice-page {
    width: 210mm;
    height: 297mm;
    margin: 0 auto;
    background: #fff;
    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
    overflow: hidden;
    position: relative;
}
@media screen {
    .invoice-page + .invoice-page { margin-top: 15mm; }
}
@media print {
    .invoice-page { box-shadow: none; margin: 0; }
    /* La dernière page : 1mm de moins pour éviter qu'un arrondi de pixels
       ne génère une 31e page blanche (overflow hidden masque ce 1mm) */
    .invoice-page:last-child {
        height: 280mm;
        page-break-after: avoid;
        break-after: avoid;
    }
    html, body { height: auto; }
}
.invoice-layout {
    width: 210mm;
    height: 297mm;
    border-collapse: collapse;
    table-layout: fixed;
}
.invoice-layout td.cell-top {
    vertical-align: top;
    padding: 18mm 20mm 5mm 20mm;
    height: 192mm;
}
.invoice-layout td.cell-qrbill {
    vertical-align: top;
    height: 105mm;
    padding: 0;
    border-top: 0.25mm dashed #555;
}

/* ============================================================
   Partie haute : entête + adresses + détail
   ============================================================ */
.invoice-header {
    width: 100%;
    margin-bottom: 12mm;
}
.invoice-header .creancier {
    font-size: 9.5pt;
    line-height: 1.35;
}
.invoice-header .creancier .nom { font-weight: bold; font-size: 11pt; }
.invoice-header .recipient {
    margin-top: 8mm;
    margin-left: 105mm;
    font-size: 11pt;
    line-height: 1.4;
    min-height: 28mm;
}

.invoice-title { font-size: 18pt; font-weight: bold; margin: 4mm 0 2mm; }
.invoice-subtitle { font-size: 11pt; color: #555; margin-bottom: 8mm; }

.meta-table { width: 100%; margin-bottom: 8mm; font-size: 10pt; border-collapse: collapse; }
.meta-table td { padding: 1.5mm 0; vertical-align: top; }
.meta-table .lbl { color: #555; width: 32mm; }
.meta-table .lbl2 { color: #555; padding-left: 15mm; width: 28mm; }

.details-table { width: 100%; border-collapse: collapse; margin-bottom: 6mm; font-size: 10.5pt; }
.details-table th, .details-table td { padding: 3mm 2mm; border-bottom: 0.3mm solid #888; text-align: left; }
.details-table th { background: #f0f0f0; font-weight: bold; font-size: 9.5pt; text-transform: uppercase; letter-spacing: 0.3px; }
.details-table .num { text-align: right; font-variant-numeric: tabular-nums; }
.details-table .total-row td { font-weight: bold; font-size: 12pt; border-bottom: none; border-top: 0.6mm solid #000; padding-top: 4mm; }

.instructions { font-size: 8.5pt; color: #555; line-height: 1.4; margin-top: 10mm; padding-top: 4mm; border-top: 0.2mm solid #ccc; }

/* ============================================================
   QR-bill : section paiement Swiss QR-bill v2.2
   Structure : table 2 colonnes (récépissé 62mm + paiement 148mm)
   ============================================================ */
.qrbill-table {
    width: 210mm;
    height: 105mm;
    border-collapse: collapse;
    table-layout: fixed;
    font-family: "Helvetica Neue", Helvetica, Arial, sans-serif;
    color: #000;
}
.qrbill-receipt {
    width: 62mm;
    height: 105mm;
    padding: 5mm;
    border-right: 0.25mm dashed #555;
    vertical-align: top;
    font-size: 8pt;
    line-height: 1.2;
}
.qrbill-payment {
    width: 148mm;
    height: 105mm;
    padding: 5mm;
    vertical-align: top;
    font-size: 10pt;
    line-height: 1.2;
}
.qrbill-title { font-weight: bold; font-size: 11pt; margin: 0 0 5mm; }
.qrbill-receipt .qrbill-title { font-size: 11pt; }
.qrbill-payment .qrbill-title { font-size: 11pt; }

.qr-label { font-weight: bold; font-size: 6pt; text-transform: uppercase; margin: 2.5mm 0 0.5mm; color: #000; }
.qr-value { font-size: 8pt; line-height: 1.2; }
.qrbill-payment .qr-label { font-size: 8pt; }
.qrbill-payment .qr-value { font-size: 10pt; }

/* Bloc QR + montants en payment */
.payment-inner { width: 100%; border-collapse: collapse; }
.payment-inner td.left { width: 51mm; vertical-align: top; padding-right: 5mm; }
.payment-inner td.right { vertical-align: top; }
.qr-image-wrapper { width: 46mm; height: 46mm; margin: 0 0 3mm 0; }
.qr-image-wrapper svg { width: 46mm; height: 46mm; display: block; }
.amount-row { display: flex; gap: 8mm; margin-top: 2mm; }
.amount-row > div .qr-label { margin-top: 0; }

/* Récépissé : bloc bas (montant + point de dépôt) */
.receipt-amount-row { margin-top: 4mm; display: flex; gap: 5mm; }
.receipt-deposit { text-align: right; font-size: 6pt; border-top: 0.1mm solid #888; padding-top: 1mm; margin-top: 8mm; }

/* ============================================================
   Toolbar (visible à l'écran uniquement)
   ============================================================ */
.print-toolbar {
    position: fixed; top: 0; left: 0; right: 0;
    background: #1f2937; color: white; padding: 10px 16px;
    display: flex; gap: 10px; align-items: center; z-index: 9999;
    font-size: 14px;
}
.print-toolbar button, .print-toolbar a {
    background: #3b82f6; color: white; border: none;
    padding: 6px 14px; border-radius: 4px; cursor: pointer;
    text-decoration: none; font-size: 14px;
}
.print-toolbar a { background: transparent; border: 1px solid #6b7280; }
.print-toolbar .info { color: #9ca3af; font-size: 12px; margin-left: auto; }
body.has-toolbar { padding-top: 56px; padding-bottom: 30px; }
@media print { body.has-toolbar { padding: 0; } }
</style>
<script>
/* Impression : aucun script — toute mutation DOM pendant window.print() fait
   capturer une page blanche sur Safari. La mise en page est 100% CSS. */
</script>
</head>
<body class="has-toolbar">

<div class="print-toolbar no-print">
    <strong>Facture loyer</strong> · <?php echo esc_html( $mois_label ); ?>
    · <?php echo esc_html( $debiteur_name ); ?>
    <button type="button" onclick="this.blur();setTimeout(function(){window.print();},250);">Imprimer / Enregistrer en PDF</button>
    <a href="javascript:history.back()">Retour</a>
    <span class="info">Ctrl/Cmd+P puis « Enregistrer au format PDF »</span>
</div>

<div class="invoice-page">
<table class="invoice-layout"><tbody>

<!-- ============================================================ -->
<!-- Cellule HAUTE : contenu facture                              -->
<!-- ============================================================ -->
<tr>
<td class="cell-top">

    <div class="invoice-header">
        <div class="creancier">
            <div class="nom"><?php echo esc_html( $payload['creancier']['creancier_nom'] ?? '' ); ?></div>
            <?php echo nl2br( esc_html( $payload['creancier']['creancier_adresse'] ?? '' ) ); ?><br>
            <?php echo esc_html( ( $payload['creancier']['creancier_code_postal'] ?? '' ) . ' ' . ( $payload['creancier']['creancier_ville'] ?? '' ) ); ?>
        </div>

        <div class="recipient">
            <?php echo $debiteur_html; ?>
        </div>
    </div>

    <div class="invoice-title">Facture de loyer</div>
    <div class="invoice-subtitle">Période concernée : <?php echo esc_html( $mois_label ); ?></div>

    <table class="meta-table">
        <tr>
            <td class="lbl">Date d'émission</td>
            <td><?php echo esc_html( mysql2date( 'd.m.Y', $payload['date_emission'] ) ); ?></td>
            <td class="lbl2">Référence</td>
            <td><?php echo esc_html( $qrr_disp ); ?></td>
        </tr>
        <tr>
            <td class="lbl">Bien loué</td>
            <td colspan="3">
                <?php echo esc_html( $payload['bien']['designation'] ?? '' ); ?>
                <?php if ( ! empty( $payload['bien']['etage'] ) ) : ?>
                    — <?php echo esc_html( $payload['bien']['etage'] ); ?>
                <?php endif; ?>
            </td>
        </tr>
        <tr>
            <td class="lbl">Adresse</td>
            <td colspan="3">
                <?php echo esc_html( ( $payload['immeuble']['adresse'] ?? '' ) . ', ' . ( $payload['immeuble']['code_postal'] ?? '' ) . ' ' . ( $payload['immeuble']['ville'] ?? '' ) ); ?>
            </td>
        </tr>
    </table>

    <table class="details-table">
        <thead>
            <tr>
                <th>Description</th>
                <th class="num" style="width:40mm;">Montant (CHF)</th>
            </tr>
        </thead>
        <tbody>
            <?php if ( (float) $payload['loyer'] > 0 ) : ?>
            <tr>
                <td>Loyer net — <?php echo esc_html( $mois_label ); ?></td>
                <td class="num"><?php echo number_format( (float) $payload['loyer'], 2, ',', "\xc2\xa0" ); ?></td>
            </tr>
            <?php endif; ?>
            <?php if ( (float) $payload['acompte'] > 0 ) : ?>
            <tr>
                <td>Acompte mensuel pour charges et accessoires</td>
                <td class="num"><?php echo number_format( (float) $payload['acompte'], 2, ',', "\xc2\xa0" ); ?></td>
            </tr>
            <?php endif; ?>
            <?php if ( ! empty( $payload['regularisation'] ) ) :
                $regul = $payload['regularisation'];
                $reg_montant = (float) $regul['solde_applique'];
                $reg_annee = mysql2date( 'Y', $regul['decompte']['date_debut'] );
                $reg_label = $reg_montant > 0
                    ? 'Régularisation décompte ' . $reg_annee . ' (complément)'
                    : 'Régularisation décompte ' . $reg_annee . ' (remboursement)';
            ?>
            <tr style="background:#fef3c7;">
                <td>
                    <?php echo esc_html( $reg_label ); ?>
                    <?php if ( ! empty( $regul['reliquat'] ) && abs( $regul['reliquat'] ) > 0.01 ) : ?>
                        <div class="text-muted small" style="font-size:8.5pt;color:#666;">
                            (solde initial <?php echo number_format( abs( (float) $regul['solde'] ), 2, ',', "\xc2\xa0" ); ?> CHF, reliquat
                            <?php echo number_format( abs( (float) $regul['reliquat'] ), 2, ',', "\xc2\xa0" ); ?> CHF reporté)
                        </div>
                    <?php endif; ?>
                </td>
                <td class="num">
                    <?php echo ( $reg_montant >= 0 ? '+ ' : '− ' ) . number_format( abs( $reg_montant ), 2, ',', "\xc2\xa0" ); ?>
                </td>
            </tr>
            <?php endif; ?>
            <tr class="total-row">
                <td>Total dû au <?php echo esc_html( self::format_echeance_label( $payload['mois_concerne'] ) ); ?></td>
                <td class="num"><?php echo number_format( (float) $payload['total'], 2, ',', "\xc2\xa0" ); ?></td>
            </tr>
        </tbody>
    </table>

    <div class="instructions">
        Le règlement est attendu d'avance, au plus tard le 1er jour du mois concerné.
        Pour le paiement, utilisez le bulletin QR-facture ci-dessous (scan dans votre app bancaire)
        ou saisissez manuellement les informations en mentionnant la référence indiquée.
        Pour toute question, contactez le bailleur aux coordonnées en en-tête.
    </div>

</td>
</tr>

<!-- ============================================================ -->
<!-- Cellule BASSE : Swiss QR-bill section paiement (105mm)       -->
<!-- ============================================================ -->
<tr>
<td class="cell-qrbill">

<table class="qrbill-table"><tbody><tr>

<!-- Récépissé (62mm) -->
<td class="qrbill-receipt">
    <div class="qrbill-title">Récépissé</div>

    <div class="qr-label">Compte / Payable à</div>
    <div class="qr-value"><?php echo esc_html( $iban_disp ); ?></div>
    <div class="qr-value"><?php echo $creancier_html; ?></div>

    <?php if ( ! empty( $payload['qrr'] ) ) : ?>
        <div class="qr-label">Référence</div>
        <div class="qr-value"><?php echo esc_html( $qrr_disp ); ?></div>
    <?php endif; ?>

    <div class="qr-label">Payable par</div>
    <div class="qr-value"><?php echo $debiteur_html; ?></div>

    <div class="receipt-amount-row">
        <div>
            <div class="qr-label">Monnaie</div>
            <div class="qr-value">CHF</div>
        </div>
        <div>
            <div class="qr-label">Montant</div>
            <div class="qr-value"><?php echo esc_html( $montant_disp ); ?></div>
        </div>
    </div>

    <div class="receipt-deposit">Point de dépôt</div>
</td>

<!-- Section paiement (148mm) -->
<td class="qrbill-payment">
    <div class="qrbill-title">Section paiement</div>

    <table class="payment-inner"><tbody><tr>
        <td class="left">
            <div class="qr-image-wrapper">
                <?php echo $qr_svg; ?>
            </div>
            <div class="amount-row">
                <div>
                    <div class="qr-label">Monnaie</div>
                    <div class="qr-value">CHF</div>
                </div>
                <div>
                    <div class="qr-label">Montant</div>
                    <div class="qr-value" style="font-weight:bold;"><?php echo esc_html( $montant_disp ); ?></div>
                </div>
            </div>
        </td>
        <td class="right">
            <div class="qr-label">Compte / Payable à</div>
            <div class="qr-value"><?php echo esc_html( $iban_disp ); ?></div>
            <div class="qr-value"><?php echo $creancier_html; ?></div>

            <?php if ( ! empty( $payload['qrr'] ) ) : ?>
                <div class="qr-label">Référence</div>
                <div class="qr-value"><?php echo esc_html( $qrr_disp ); ?></div>
            <?php endif; ?>

            <?php if ( ! empty( $payload['message'] ) ) : ?>
                <div class="qr-label">Informations supplémentaires</div>
                <div class="qr-value"><?php echo esc_html( $payload['message'] ); ?></div>
            <?php endif; ?>

            <div class="qr-label">Payable par</div>
            <div class="qr-value"><?php echo $debiteur_html; ?></div>
        </td>
    </tr></tbody></table>

</td>

</tr></tbody></table>

</td>
</tr>

</tbody></table>
</div>

</body>
</html>
        <?php
        return ob_get_clean();
    }

    /**
     * Génère un HTML multi-pages A4 (1 facture = 1 page).
     * Chaque facture utilise le même template que render_invoice_html() mais
     * sans répéter le DOCTYPE / styles, en imprimant N divs .invoice-page.
     *
     * @param array $payloads Liste de payloads (cf. render_invoice_html)
     * @return string HTML complet
     */
    public static function render_invoices_multi( $payloads ) {
        if ( empty( $payloads ) ) return '';

        $nb = count( $payloads );

        // On utilise la méthode existante pour la 1ère facture (qui produit
        // un HTML complet avec <!DOCTYPE>, <html>, <head>, <body>) puis on
        // injecte les pages suivantes avant </body>.
        $first = self::render_invoice_html( $payloads[0] );

        // Adapter le titre de l'onglet et la barre toolbar
        $titre_batch = 'Bulletins de loyer — ' . $nb . ' facture' . ( $nb > 1 ? 's' : '' );
        $first = preg_replace( '#<title>.*?</title>#s', '<title>' . esc_html( $titre_batch ) . '</title>', $first, 1 );

        // Remplacer le contenu de la toolbar (1ère occurrence)
        $toolbar_replacement = '<div class="print-toolbar no-print">' .
            '<strong>Émission batch</strong> · ' . esc_html( $nb ) . ' bulletin' . ( $nb > 1 ? 's' : '' ) .
            '<button type="button" onclick="this.blur();setTimeout(function(){window.print();},250);">Imprimer / Enregistrer tous en PDF</button>' .
            '<a href="javascript:history.back()">Retour</a>' .
            '<span class="info">Ctrl/Cmd+P puis « Enregistrer au format PDF »</span>' .
            '</div>';
        $first = preg_replace( '#<div class="print-toolbar no-print">.*?</div>#s', $toolbar_replacement, $first, 1 );

        // Construire les pages suivantes
        $extra_pages = '';
        for ( $i = 1; $i < $nb; $i++ ) {
            $page_html = self::render_invoice_html( $payloads[ $i ] );
            // Extraire uniquement le <div class="invoice-page"> ... </div>
            if ( preg_match( '#(<div class="invoice-page">.*?</div>\s*</body>)#s', $page_html, $m ) ) {
                // On garde tout sauf le </body> final
                $extra_pages .= str_replace( '</body>', '', $m[1] );
            }
        }

        // Insérer les pages supplémentaires juste avant </body>
        $first = str_replace( '</body>', $extra_pages . '</body>', $first );

        return $first;
    }

    /**
     * Génère le HTML A4 d'une quittance de loyer (facture acquittée) pour 1 bail.
     *
     * Atteste qu'un loyer (et/ou acompte) a été encaissé pour une période donnée.
     * Reprend l'aspect « feuille A4 » des factures de loyer mais SANS QR-bill
     * (le règlement étant déjà intervenu) : la page est occupée en pleine hauteur,
     * avec un tampon « ACQUITTÉE », le détail des montants reçus, le ou les
     * paiements rapprochés et un emplacement de signature du bailleur.
     *
     * @param array $payload {
     *   bail: array, mois_concerne: 'YYYY-MM', date_emission: 'Y-m-d',
     *   creancier: array (Gerance_Settings::all()), debiteur: array,
     *   bien: array, immeuble: array,
     *   lignes: array de array('libelle'=>string,'montant'=>float),
     *   total: float, reference: string (affichage),
     *   paiements: array de array('date'=>'Y-m-d','mode'=>string,'reference'=>string,'montant'=>float),
     *   date_paiement: 'Y-m-d' (date du dernier paiement, pour l'attestation)
     * }
     * @return string HTML
     */
    public static function render_quittance_html( $payload ) {
        $mois_label     = self::format_mois_label( $payload['mois_concerne'] );
        $debiteur_html  = self::format_address_html( $payload['debiteur'] );
        $debiteur_name  = trim( ( $payload['debiteur']['prenom'] ?? '' ) . ' ' . ( $payload['debiteur']['nom'] ?? '' ) );
        $lignes         = $payload['lignes'] ?? array();
        $paiements      = $payload['paiements'] ?? array();
        $total          = (float) ( $payload['total'] ?? 0 );
        $reference_disp = $payload['reference'] ?? '';
        $date_paiement  = $payload['date_paiement'] ?? $payload['date_emission'];

        $modes_labels = array(
            'virement'     => 'Virement bancaire',
            'chq'          => 'Chèque',
            'cash'         => 'Espèces',
            'lsv'          => 'LSV / e-bill',
            'compensation' => 'Compensation',
            'reprise'      => 'Reprise de gérance',
            'autre'        => 'Autre',
        );

        ob_start();
        ?><!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<title>Quittance de loyer <?php echo esc_html( $mois_label ); ?> — <?php echo esc_html( $debiteur_name ); ?></title>
<style>
@page { size: A4 portrait; margin: 0; }
* { box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
html, body { margin: 0; padding: 0; background: #e5e7eb; font-family: "Helvetica Neue", Helvetica, Arial, sans-serif; color: #000; }
@media print { html, body { background: #fff; } .no-print { display: none !important; } .invoice-page { height: auto !important; min-height: 0 !important; overflow: visible !important; box-shadow: none; margin: 0; } .invoice-page + .invoice-page { page-break-before: always; break-before: page; } .invoice-layout, .invoice-layout td.cell-top { height: auto !important; } }

.invoice-page {
    width: 210mm;
    height: 297mm;
    margin: 0 auto;
    background: #fff;
    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
    overflow: hidden;
    position: relative;
}
@media print {
    .invoice-page { box-shadow: none; margin: 0; height: 280mm; page-break-after: avoid; break-after: avoid; }
    html, body { height: auto; }
}
.invoice-pad { padding: 18mm 20mm; position: relative; height: 100%; }

.invoice-header { width: 100%; margin-bottom: 12mm; }
.invoice-header .creancier { font-size: 9.5pt; line-height: 1.35; }
.invoice-header .creancier .nom { font-weight: bold; font-size: 11pt; }
.invoice-header .recipient { margin-top: 8mm; margin-left: 105mm; font-size: 11pt; line-height: 1.4; min-height: 28mm; }

.invoice-title { font-size: 18pt; font-weight: bold; margin: 4mm 0 2mm; }
.invoice-subtitle { font-size: 11pt; color: #555; margin-bottom: 8mm; }

.meta-table { width: 100%; margin-bottom: 8mm; font-size: 10pt; border-collapse: collapse; }
.meta-table td { padding: 1.5mm 0; vertical-align: top; }
.meta-table .lbl { color: #555; width: 32mm; }
.meta-table .lbl2 { color: #555; padding-left: 15mm; width: 28mm; }

.details-table { width: 100%; border-collapse: collapse; margin-bottom: 6mm; font-size: 10.5pt; }
.details-table th, .details-table td { padding: 3mm 2mm; border-bottom: 0.3mm solid #888; text-align: left; }
.details-table th { background: #f0f0f0; font-weight: bold; font-size: 9.5pt; text-transform: uppercase; letter-spacing: 0.3px; }
.details-table .num { text-align: right; font-variant-numeric: tabular-nums; }
.details-table .total-row td { font-weight: bold; font-size: 12pt; border-bottom: none; border-top: 0.6mm solid #000; padding-top: 4mm; }

/* Tampon ACQUITTÉE */
.paid-stamp {
    position: absolute;
    top: 40mm; right: 22mm;
    border: 1.2mm solid #15803d;
    color: #15803d;
    font-weight: 800;
    font-size: 26pt;
    letter-spacing: 2px;
    padding: 3mm 8mm;
    border-radius: 3mm;
    transform: rotate(-12deg);
    text-transform: uppercase;
    opacity: 0.88;
}

/* Bloc paiement reçu */
.payment-box { margin-top: 4mm; border: 0.3mm solid #15803d; border-radius: 2mm; background: #f0fdf4; padding: 4mm 5mm; font-size: 10pt; }
.payment-box .pb-title { font-weight: bold; color: #15803d; font-size: 10.5pt; margin-bottom: 2mm; }
.payment-box table { width: 100%; border-collapse: collapse; font-size: 9.5pt; }
.payment-box td { padding: 1mm 0; vertical-align: top; }
.payment-box .pb-lbl { color: #555; width: 38mm; }

.legal-note { font-size: 8.5pt; color: #555; line-height: 1.4; margin-top: 10mm; padding-top: 4mm; border-top: 0.2mm solid #ccc; }

.sign-block { margin-top: 16mm; width: 100%; }
.sign-block .sign-right { width: 70mm; margin-left: auto; text-align: center; }
.sign-block .sign-line { border-top: 0.3mm solid #000; margin-top: 16mm; padding-top: 1.5mm; font-size: 9pt; color: #333; }
.sign-block .sign-meta { font-size: 9pt; color: #555; margin-bottom: 2mm; }

.print-toolbar {
    position: fixed; top: 0; left: 0; right: 0;
    background: #1f2937; color: white; padding: 10px 16px;
    display: flex; gap: 10px; align-items: center; z-index: 9999; font-size: 14px;
}
.print-toolbar button, .print-toolbar a {
    background: #3b82f6; color: white; border: none;
    padding: 6px 14px; border-radius: 4px; cursor: pointer; text-decoration: none; font-size: 14px;
}
.print-toolbar a { background: transparent; border: 1px solid #6b7280; }
.print-toolbar .info { color: #9ca3af; font-size: 12px; margin-left: auto; }
body.has-toolbar { padding-top: 56px; padding-bottom: 30px; }
@media print { body.has-toolbar { padding: 0; } }
</style>
</head>
<body class="has-toolbar">

<div class="print-toolbar no-print">
    <strong>Quittance de loyer</strong> · <?php echo esc_html( $mois_label ); ?>
    · <?php echo esc_html( $debiteur_name ); ?>
    <button type="button" onclick="this.blur();setTimeout(function(){window.print();},250);">Imprimer / Enregistrer en PDF</button>
    <a href="javascript:history.back()">Retour</a>
    <span class="info">Ctrl/Cmd+P puis « Enregistrer au format PDF »</span>
</div>

<div class="invoice-page">
<div class="invoice-pad">

    <div class="paid-stamp">Acquittée</div>

    <div class="invoice-header">
        <div class="creancier">
            <div class="nom"><?php echo esc_html( $payload['creancier']['creancier_nom'] ?? '' ); ?></div>
            <?php echo nl2br( esc_html( $payload['creancier']['creancier_adresse'] ?? '' ) ); ?><br>
            <?php echo esc_html( ( $payload['creancier']['creancier_code_postal'] ?? '' ) . ' ' . ( $payload['creancier']['creancier_ville'] ?? '' ) ); ?>
        </div>
        <div class="recipient">
            <?php echo $debiteur_html; ?>
        </div>
    </div>

    <div class="invoice-title">Quittance de loyer</div>
    <div class="invoice-subtitle">Facture acquittée — période concernée : <?php echo esc_html( $mois_label ); ?></div>

    <table class="meta-table">
        <tr>
            <td class="lbl">Date d'émission</td>
            <td><?php echo esc_html( mysql2date( 'd.m.Y', $payload['date_emission'] ) ); ?></td>
            <td class="lbl2">Référence</td>
            <td><?php echo esc_html( $reference_disp ); ?></td>
        </tr>
        <tr>
            <td class="lbl">Bien loué</td>
            <td colspan="3">
                <?php echo esc_html( $payload['bien']['designation'] ?? '' ); ?>
                <?php if ( ! empty( $payload['bien']['etage'] ) ) : ?>
                    — <?php echo esc_html( $payload['bien']['etage'] ); ?>
                <?php endif; ?>
            </td>
        </tr>
        <tr>
            <td class="lbl">Adresse</td>
            <td colspan="3">
                <?php echo esc_html( ( $payload['immeuble']['adresse'] ?? '' ) . ', ' . ( $payload['immeuble']['code_postal'] ?? '' ) . ' ' . ( $payload['immeuble']['ville'] ?? '' ) ); ?>
            </td>
        </tr>
    </table>

    <table class="details-table">
        <thead>
            <tr>
                <th>Description</th>
                <th class="num" style="width:40mm;">Montant (CHF)</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ( $lignes as $ligne ) :
                if ( abs( (float) $ligne['montant'] ) < 0.005 ) continue; ?>
            <tr>
                <td><?php echo esc_html( $ligne['libelle'] ); ?></td>
                <td class="num"><?php echo number_format( (float) $ligne['montant'], 2, ',', "\xc2\xa0" ); ?></td>
            </tr>
            <?php endforeach; ?>
            <tr class="total-row">
                <td>Total acquitté pour <?php echo esc_html( $mois_label ); ?></td>
                <td class="num"><?php echo number_format( $total, 2, ',', "\xc2\xa0" ); ?></td>
            </tr>
        </tbody>
    </table>

    <div class="payment-box">
        <div class="pb-title">✓ Paiement reçu</div>
        <table>
            <?php if ( count( $paiements ) === 1 ) :
                $p = $paiements[0]; ?>
                <tr>
                    <td class="pb-lbl">Reçu le</td>
                    <td><?php echo esc_html( mysql2date( 'd.m.Y', $p['date'] ) ); ?></td>
                </tr>
                <tr>
                    <td class="pb-lbl">Mode de paiement</td>
                    <td><?php echo esc_html( $modes_labels[ $p['mode'] ] ?? $p['mode'] ); ?></td>
                </tr>
                <?php if ( ! empty( $p['reference'] ) ) : ?>
                <tr>
                    <td class="pb-lbl">Référence du paiement</td>
                    <td><?php echo esc_html( $p['reference'] ); ?></td>
                </tr>
                <?php endif; ?>
            <?php else : ?>
                <tr>
                    <td class="pb-lbl">Paiements rapprochés</td>
                    <td>
                        <?php foreach ( $paiements as $p ) : ?>
                            <?php echo esc_html( mysql2date( 'd.m.Y', $p['date'] ) ); ?> —
                            <?php echo esc_html( $modes_labels[ $p['mode'] ] ?? $p['mode'] ); ?> :
                            <?php echo number_format( (float) $p['montant'], 2, ',', "\xc2\xa0" ); ?> CHF<br>
                        <?php endforeach; ?>
                    </td>
                </tr>
            <?php endif; ?>
            <tr>
                <td class="pb-lbl">Montant total reçu</td>
                <td><strong><?php echo number_format( $total, 2, ',', "\xc2\xa0" ); ?> CHF</strong></td>
            </tr>
        </table>
    </div>

    <div class="legal-note">
        La présente quittance atteste la réception du montant indiqué pour la période concernée
        et vaut reçu au sens de l'art. 88 al. 1 CO. Elle n'emporte aucune renonciation aux prétentions
        relatives à d'autres périodes ou au décompte annuel des charges. À conserver comme justificatif de paiement.
    </div>

    <div class="sign-block">
        <div class="sign-right">
            <div class="sign-meta">
                <?php echo esc_html( ( $payload['immeuble']['ville'] ?? $payload['creancier']['creancier_ville'] ?? '' ) ); ?>,
                le <?php echo esc_html( mysql2date( 'd.m.Y', $payload['date_emission'] ) ); ?>
            </div>
            <div class="sign-line">
                Le bailleur — <?php echo esc_html( $payload['creancier']['creancier_nom'] ?? '' ); ?>
            </div>
        </div>
    </div>

</div>
</div>

</body>
</html>
        <?php
        return ob_get_clean();
    }

    /** Accesseur public du libellé de mois (« janvier 2026 »). */
    public static function mois_label_public( $mois ) {
        return self::format_mois_label( $mois );
    }

    private static function format_mois_label( $mois ) {
        $mois_noms = array(
            '01' => 'janvier', '02' => 'février', '03' => 'mars', '04' => 'avril',
            '05' => 'mai', '06' => 'juin', '07' => 'juillet', '08' => 'août',
            '09' => 'septembre', '10' => 'octobre', '11' => 'novembre', '12' => 'décembre',
        );
        if ( ! preg_match( '/^(\d{4})-(\d{2})$/', $mois, $m ) ) return $mois;
        return ( $mois_noms[ $m[2] ] ?? $m[2] ) . ' ' . $m[1];
    }

    private static function format_echeance_label( $mois ) {
        // L'échéance du loyer est traditionnellement le 1er du mois concerné
        if ( ! preg_match( '/^(\d{4})-(\d{2})$/', $mois, $m ) ) return '—';
        return '1er ' . self::format_mois_label( $mois );
    }

    private static function format_address_html( $d ) {
        $nom = trim( ( $d['prenom'] ?? '' ) . ' ' . ( $d['nom'] ?? '' ) );
        $html = '<strong>' . esc_html( $nom ) . '</strong>';
        if ( ! empty( $d['adresse'] ) ) {
            $html .= '<br>' . nl2br( esc_html( $d['adresse'] ) );
        }
        $cp_ville = trim( ( $d['code_postal'] ?? '' ) . ' ' . ( $d['ville'] ?? '' ) );
        if ( $cp_ville !== '' ) {
            $html .= '<br>' . esc_html( $cp_ville );
        }
        return $html;
    }

    private static function format_creancier_address_html( $c ) {
        $html = esc_html( $c['creancier_nom'] ?? '' );
        if ( ! empty( $c['creancier_adresse'] ) ) {
            $html .= '<br>' . nl2br( esc_html( $c['creancier_adresse'] ) );
        }
        $cp_ville = trim( ( $c['creancier_code_postal'] ?? '' ) . ' ' . ( $c['creancier_ville'] ?? '' ) );
        if ( $cp_ville !== '' ) {
            $html .= '<br>' . esc_html( $cp_ville );
        }
        return $html;
    }

    /**
     * Génère le HTML A4 du décompte annuel pour UN bail (1 locataire).
     *
     * Reprend l'aspect "feuille A4" des factures de loyer mais sans QR-bill
     * (puisque c'est un détail comptable, pas un bulletin de paiement).
     * Si solde > 0, propose un QR-bill en bas pour règlement direct.
     * Si solde < 0, mention "remboursement par virement".
     *
     * @param array $payload {
     *   decompte: array (décompte enrichi),
     *   bail_data: array (1 entrée de baux dans compute() : bail, personne, jours, prorata, part_charges, acomptes, solde, periode_bail_debut/fin),
     *   bien_data: array (compute()['biens'][bid] : bien, total_charges, details),
     *   creancier: array (Gerance_Settings::all()),
     *   immeuble: array,
     *   include_qr_bill: bool (générer QR-bill pour solde positif)
     * }
     * @return string HTML
     */
    public static function render_decompte_bail_html( $payload ) {
        $decompte    = $payload['decompte'];
        $bail_data   = $payload['bail_data'];
        $bien_data   = $payload['bien_data'];
        $creancier   = $payload['creancier'];
        $immeuble    = $payload['immeuble'];
        $bail        = $bail_data['bail'];
        $personne    = $bail_data['personne'];
        $debiteur    = $personne;
        $include_qr  = ! empty( $payload['include_qr_bill'] ) && $bail_data['solde'] > 0;

        $debiteur_html  = self::format_address_html( $debiteur ?: array() );
        $creancier_html = self::format_creancier_address_html( $creancier );
        $debiteur_name  = trim( ( $debiteur['prenom'] ?? '' ) . ' ' . ( $debiteur['nom'] ?? '' ) );

        $debut_label = mysql2date( 'd.m.Y', $decompte['date_debut'] );
        $fin_label   = mysql2date( 'd.m.Y', $decompte['date_fin'] );
        $annee_label = mysql2date( 'Y', $decompte['date_debut'] );

        $solde = (float) $bail_data['solde'];
        $solde_abs = abs( $solde );
        $solde_label = $solde > 0 ? 'À payer par le locataire' : ( $solde < 0 ? 'À rembourser par le bailleur' : 'Équilibré' );
        $solde_cls = $solde > 0 ? 'solde-positif' : ( $solde < 0 ? 'solde-negatif' : 'solde-zero' );

        // Préparer QR si solde positif et include_qr
        $qr_svg = '';
        $qrr = '';
        $iban_disp = '';
        if ( $include_qr ) {
            // Référence QRR distincte : DEC + decompte_id + bail_id
            $qrr = self::build_qrr_reference(
                10000 + (int) $decompte['id'],          // prefixe différencié
                date( 'Y-m', strtotime( $decompte['date_fin'] ) ),
                (int) $bail['id']
            );
            $iban_disp = self::format_iban_for_display( $creancier['creancier_iban_qr'] ?? '' );
            $qr_data = self::build_qr_data_string( array(
                'iban'      => $creancier['creancier_iban_qr'] ?? '',
                'creancier' => array(
                    'nom'           => $creancier['creancier_nom'] ?? '',
                    'adresse_ligne' => $creancier['creancier_adresse'] ?? '',
                    'code_postal'   => $creancier['creancier_code_postal'] ?? '',
                    'ville'         => $creancier['creancier_ville'] ?? '',
                    'pays'          => $creancier['creancier_pays'] ?? 'CH',
                ),
                'debiteur'  => array(
                    'nom'           => $debiteur_name,
                    'adresse_ligne' => $debiteur['adresse'] ?? '',
                    'code_postal'   => $debiteur['code_postal'] ?? '',
                    'ville'         => $debiteur['ville'] ?? '',
                    'pays'          => $debiteur['pays'] ?? 'CH',
                ),
                'montant'   => $solde_abs,
                'devise'    => 'CHF',
                'reference' => $qrr,
                'message'   => 'Solde décompte ' . $annee_label,
            ) );
            $qr_svg = Gerance_QR_Encoder::encode_to_svg( $qr_data, 46, true );
        }

        ob_start();
        ?><!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<title>Décompte <?php echo esc_html( $annee_label ); ?> — <?php echo esc_html( $debiteur_name ); ?></title>
<style>
@page { size: A4 portrait; margin: 0; }
* { box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
html, body { margin: 0; padding: 0; background: #e5e7eb; font-family: "Helvetica Neue", Helvetica, Arial, sans-serif; color: #000; font-size: 10pt; }
@media print { html, body { background: #fff; } .no-print { display: none !important; } .invoice-page { height: auto !important; min-height: 0 !important; overflow: visible !important; box-shadow: none; margin: 0; } .invoice-page + .invoice-page { page-break-before: always; break-before: page; } .invoice-layout, .invoice-layout td.cell-top { height: auto !important; } }

.invoice-page { width: 210mm; height: 297mm; margin: 0 auto; background: #fff; box-shadow: 0 4px 12px rgba(0,0,0,0.15); overflow: hidden; position: relative; }
@media screen { .invoice-page + .invoice-page { margin-top: 15mm; } }
@media print { .invoice-page { box-shadow: none; margin: 0; } .invoice-page:last-child { height: 280mm; page-break-after: avoid; break-after: avoid; } html, body { height: auto; } }

.invoice-layout { width: 210mm; height: 297mm; border-collapse: collapse; table-layout: fixed; }
.invoice-layout td.cell-top { vertical-align: top; padding: 18mm 20mm 14mm 20mm; <?php echo $include_qr ? 'height: 192mm;' : ''; ?> }
.invoice-layout td.cell-qrbill { vertical-align: top; height: 105mm; padding: 0; border-top: 0.25mm dashed #555; }

.invoice-header { width: 100%; margin-bottom: 10mm; }
.creancier { font-size: 9.5pt; line-height: 1.35; }
.creancier .nom { font-weight: bold; font-size: 11pt; }
.recipient { margin-top: 8mm; margin-left: 105mm; font-size: 11pt; line-height: 1.4; min-height: 28mm; }

.title { font-size: 18pt; font-weight: bold; margin: 4mm 0 2mm; }
.subtitle { font-size: 11pt; color: #555; margin-bottom: 6mm; }

.synthese-box { background: #f8fafc; border: 0.3mm solid #cbd5e1; border-radius: 2mm; padding: 4mm 5mm; margin-bottom: 6mm; }
.synthese-box table { width: 100%; border-collapse: collapse; }
.synthese-box td { padding: 1mm 0; vertical-align: top; font-size: 10pt; }
.synthese-box td.lbl { color: #555; width: 65mm; }
.synthese-box td.val { font-variant-numeric: tabular-nums; }
.synthese-box td.val .num { text-align: right; }
.synthese-final td { font-weight: bold; font-size: 11pt; border-top: 0.5mm solid #000; padding-top: 3mm; }

.solde-positif { color: #b91c1c; }
.solde-negatif { color: #15803d; }
.solde-zero    { color: #555; }

.charges-table { width: 100%; border-collapse: collapse; margin-bottom: 6mm; font-size: 8.5pt; }
.charges-table th, .charges-table td { padding: 1.8mm 2mm; border-bottom: 0.2mm solid #ddd; text-align: left; vertical-align: top; }
.charges-table th { background: #f0f0f0; font-weight: bold; font-size: 8pt; text-transform: uppercase; letter-spacing: 0.3px; }
.charges-table .num { text-align: right; font-variant-numeric: tabular-nums; }
.charges-table .total-bien td { font-weight: bold; border-top: 0.4mm solid #000; border-bottom: none; padding-top: 2.5mm; background: #fafafa; }

.instructions { font-size: 8.5pt; color: #555; line-height: 1.4; margin-top: 6mm; padding-top: 3mm; border-top: 0.2mm solid #ccc; }

/* QR-bill (réutilise styles facture) */
.qrbill-table { width: 210mm; height: 105mm; border-collapse: collapse; table-layout: fixed; }
.qrbill-receipt { width: 62mm; height: 105mm; padding: 5mm; border-right: 0.25mm dashed #555; vertical-align: top; font-size: 8pt; line-height: 1.2; }
.qrbill-payment { width: 148mm; height: 105mm; padding: 5mm; vertical-align: top; font-size: 10pt; line-height: 1.2; }
.qrbill-title { font-weight: bold; font-size: 11pt; margin: 0 0 5mm; }
.qr-label { font-weight: bold; font-size: 6pt; text-transform: uppercase; margin: 2.5mm 0 0.5mm; }
.qr-value { font-size: 8pt; line-height: 1.2; }
.qrbill-payment .qr-label { font-size: 8pt; }
.qrbill-payment .qr-value { font-size: 10pt; }
.payment-inner { width: 100%; border-collapse: collapse; }
.payment-inner td.left { width: 51mm; vertical-align: top; padding-right: 5mm; }
.payment-inner td.right { vertical-align: top; }
.qr-image-wrapper { width: 46mm; height: 46mm; margin: 0 0 3mm 0; }
.qr-image-wrapper svg { width: 46mm; height: 46mm; display: block; }
.amount-row { display: flex; gap: 8mm; margin-top: 2mm; }
.receipt-amount-row { margin-top: 4mm; display: flex; gap: 5mm; }
.receipt-deposit { text-align: right; font-size: 6pt; border-top: 0.1mm solid #888; padding-top: 1mm; margin-top: 8mm; }

.print-toolbar { position: fixed; top: 0; left: 0; right: 0; background: #1f2937; color: white; padding: 10px 16px; display: flex; gap: 10px; align-items: center; z-index: 9999; font-size: 14px; }
.print-toolbar button, .print-toolbar a { background: #3b82f6; color: white; border: none; padding: 6px 14px; border-radius: 4px; cursor: pointer; text-decoration: none; font-size: 14px; }
.print-toolbar a { background: transparent; border: 1px solid #6b7280; }
.print-toolbar .info { color: #9ca3af; font-size: 12px; margin-left: auto; }
body.has-toolbar { padding-top: 56px; padding-bottom: 30px; }
@media print { body.has-toolbar { padding: 0; } }
</style>
<script>
/* Impression : aucun script — toute mutation DOM pendant window.print() fait
   capturer une page blanche sur Safari. La mise en page est 100% CSS. */
</script>
</head>
<body class="has-toolbar">

<div class="print-toolbar no-print">
    <strong>Décompte <?php echo esc_html( $annee_label ); ?></strong>
    · <?php echo esc_html( $debiteur_name ); ?>
    <button type="button" onclick="this.blur();setTimeout(function(){window.print();},250);">Imprimer / Enregistrer en PDF</button>
    <a href="javascript:history.back()">Retour</a>
    <span class="info">Ctrl/Cmd+P puis « Enregistrer au format PDF »</span>
</div>

<div class="invoice-page">
<table class="invoice-layout"><tbody>

<tr>
<td class="cell-top">

    <div class="invoice-header">
        <div class="creancier">
            <div class="nom"><?php echo esc_html( $creancier['creancier_nom'] ?? '' ); ?></div>
            <?php echo nl2br( esc_html( $creancier['creancier_adresse'] ?? '' ) ); ?><br>
            <?php echo esc_html( ( $creancier['creancier_code_postal'] ?? '' ) . ' ' . ( $creancier['creancier_ville'] ?? '' ) ); ?>
        </div>
        <div class="recipient"><?php echo $debiteur_html; ?></div>
    </div>

    <div class="title">Décompte annuel des charges</div>
    <div class="subtitle">
        Période : du <?php echo esc_html( $debut_label ); ?> au <?php echo esc_html( $fin_label ); ?>
        · Bien : <?php echo esc_html( $bien_data['bien']['designation'] ?? '' ); ?>
        <?php if ( ! empty( $bien_data['bien']['etage'] ) ) : ?> — <?php echo esc_html( $bien_data['bien']['etage'] ); ?><?php endif; ?>
    </div>

    <!-- Bloc synthèse -->
    <div class="synthese-box">
        <table>
            <tr>
                <td class="lbl">Total charges récupérables du bien</td>
                <td class="val"><div class="num"><?php echo number_format( $bien_data['total_charges'], 2, ',', "\xc2\xa0" ); ?> CHF</div></td>
            </tr>
            <tr>
                <td class="lbl">
                    Période d'occupation du locataire<br>
                    <small style="color:#888;">
                        <?php echo esc_html( mysql2date( 'd.m.Y', $bail_data['periode_bail_debut'] ) ); ?>
                        → <?php echo esc_html( mysql2date( 'd.m.Y', $bail_data['periode_bail_fin'] ) ); ?>
                    </small>
                </td>
                <td class="val">
                    <div class="num">
                        <?php echo (int) $bail_data['jours_occupation']; ?> jours
                        (<?php echo number_format( $bail_data['prorata'] * 100, 1, ',', '' ); ?> %)
                    </div>
                </td>
            </tr>
            <tr>
                <td class="lbl">Quote-part locataire (prorata temporis)</td>
                <td class="val"><div class="num"><?php echo number_format( $bail_data['part_charges'], 2, ',', "\xc2\xa0" ); ?> CHF</div></td>
            </tr>
            <tr>
                <td class="lbl">Acomptes mensuels versés sur la période</td>
                <td class="val"><div class="num">− <?php echo number_format( $bail_data['acomptes_verses'], 2, ',', "\xc2\xa0" ); ?> CHF</div></td>
            </tr>
            <?php $sb_report = (float) ( $bail_data['solde_report'] ?? 0 ); if ( abs( $sb_report ) > 0.001 ) : ?>
            <tr>
                <td class="lbl">Solde de provision reporté<?php if ( ! empty( $creancier['report_provision_note'] ) ) : ?><br><small style="color:#888;"><?php echo esc_html( $creancier['report_provision_note'] ); ?></small><?php endif; ?></td>
                <td class="val"><div class="num"><?php echo ( $sb_report >= 0 ? '− ' : '+ ' ) . number_format( abs( $sb_report ), 2, ',', "\xc2\xa0" ); ?> CHF</div></td>
            </tr>
            <?php endif; ?>
            <tr class="synthese-final">
                <td><?php echo esc_html( $solde_label ); ?></td>
                <td class="val">
                    <div class="num <?php echo $solde_cls; ?>">
                        <?php
                        if ( $solde > 0 ) echo '+ ';
                        elseif ( $solde < 0 ) echo '− ';
                        echo number_format( $solde_abs, 2, ',', "\xc2\xa0" );
                        ?> CHF
                    </div>
                </td>
            </tr>
        </table>
    </div>

    <!-- Répartition par poste de charge (poste → sous-poste) -->
    <table class="charges-table">
        <thead>
            <tr>
                <th>Répartition des charges par poste</th>
                <th class="num">Charge du bien (CHF)</th>
            </tr>
        </thead>
        <tbody>
            <?php
            $rp_postes = isset( $bien_data['postes'] ) ? $bien_data['postes'] : array();
            uasort( $rp_postes, function ( $a, $b ) {
                if ( $a['ordre'] !== $b['ordre'] ) return $a['ordre'] <=> $b['ordre'];
                return strcmp( $a['nom'], $b['nom'] );
            } );
            foreach ( $rp_postes as $pk => $pp ) :
                $rp_sous = isset( $pp['sous'] ) ? $pp['sous'] : array();
                uasort( $rp_sous, function ( $a, $b ) { return strcmp( $a['nom'], $b['nom'] ); } );
            ?>
                <tr>
                    <td><strong><?php echo esc_html( $pp['nom'] ); ?></strong></td>
                    <td class="num"><strong><?php echo number_format( (float) $pp['total'], 2, ',', "\xc2\xa0" ); ?></strong></td>
                </tr>
                <?php foreach ( $rp_sous as $sp ) : ?>
                    <tr>
                        <td style="padding-left:8mm; color:#555;">└ <?php echo esc_html( $sp['nom'] ); ?></td>
                        <td class="num" style="color:#555;"><?php echo number_format( (float) $sp['total'], 2, ',', "\xc2\xa0" ); ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endforeach; ?>
            <tr class="total-bien">
                <td class="num">Total charges récupérables du bien</td>
                <td class="num"><?php echo number_format( $bien_data['total_charges'], 2, ',', "\xc2\xa0" ); ?> CHF</td>
            </tr>
        </tbody>
    </table>

    <div style="font-size:9pt; color:#555; margin:2mm 0 5mm;">
        Les pièces justificatives (factures et quittances) sont à votre disposition sur simple demande.
    </div>

    <div class="instructions">
        <?php if ( $solde > 0 ) : ?>
            <strong>Modalités de règlement :</strong>
            Le solde de <?php echo number_format( $solde_abs, 2, ',', "\xc2\xa0" ); ?> CHF est à régler dans les 30 jours suivant la réception du présent décompte.
            <?php if ( $include_qr ) : ?>
                Utilisez le bulletin QR-facture ci-dessous (scan dans votre app bancaire) ou saisissez manuellement les coordonnées de paiement.
            <?php else : ?>
                Le règlement sera intégré à votre prochaine facture de loyer, ou peut être effectué par virement à l'IBAN du bailleur.
            <?php endif; ?>
        <?php elseif ( $solde < 0 ) : ?>
            <strong>Trop-perçu en votre faveur :</strong>
            Le montant de <?php echo number_format( $solde_abs, 2, ',', "\xc2\xa0" ); ?> CHF vous sera remboursé par virement bancaire,
            ou pourra être déduit de votre prochaine facture de loyer selon entente.
        <?php else : ?>
            <strong>Décompte équilibré :</strong>
            Vos acomptes mensuels ont parfaitement couvert votre quote-part des charges récupérables sur la période.
            Aucune régularisation n'est nécessaire.
        <?php endif; ?>
        <br><br>
        <em>Ce décompte est établi sur la base des factures fournisseurs récupérables imputées au bien selon les clés de répartition en vigueur,
        et appliquant un prorata temporis selon la durée effective d'occupation. Pour toute question, contactez le bailleur.</em>
    </div>

</td>
</tr>

<?php if ( $include_qr ) : ?>
<!-- ============================================================ -->
<!-- QR-bill pour règlement du solde                              -->
<!-- ============================================================ -->
<tr>
<td class="cell-qrbill">
<table class="qrbill-table"><tbody><tr>
<td class="qrbill-receipt">
    <div class="qrbill-title">Récépissé</div>
    <div class="qr-label">Compte / Payable à</div>
    <div class="qr-value"><?php echo esc_html( $iban_disp ); ?></div>
    <div class="qr-value"><?php echo $creancier_html; ?></div>
    <div class="qr-label">Référence</div>
    <div class="qr-value"><?php echo esc_html( self::format_qrr_for_display( $qrr ) ); ?></div>
    <div class="qr-label">Payable par</div>
    <div class="qr-value"><?php echo $debiteur_html; ?></div>
    <div class="receipt-amount-row">
        <div><div class="qr-label">Monnaie</div><div class="qr-value">CHF</div></div>
        <div><div class="qr-label">Montant</div><div class="qr-value"><?php echo number_format( $solde_abs, 2, '.', ' ' ); ?></div></div>
    </div>
    <div class="receipt-deposit">Point de dépôt</div>
</td>
<td class="qrbill-payment">
    <div class="qrbill-title">Section paiement</div>
    <table class="payment-inner"><tbody><tr>
        <td class="left">
            <div class="qr-image-wrapper"><?php echo $qr_svg; ?></div>
            <div class="amount-row">
                <div><div class="qr-label">Monnaie</div><div class="qr-value">CHF</div></div>
                <div><div class="qr-label">Montant</div><div class="qr-value" style="font-weight:bold;"><?php echo number_format( $solde_abs, 2, '.', ' ' ); ?></div></div>
            </div>
        </td>
        <td class="right">
            <div class="qr-label">Compte / Payable à</div>
            <div class="qr-value"><?php echo esc_html( $iban_disp ); ?></div>
            <div class="qr-value"><?php echo $creancier_html; ?></div>
            <div class="qr-label">Référence</div>
            <div class="qr-value"><?php echo esc_html( self::format_qrr_for_display( $qrr ) ); ?></div>
            <div class="qr-label">Informations supplémentaires</div>
            <div class="qr-value">Solde décompte <?php echo esc_html( $annee_label ); ?></div>
            <div class="qr-label">Payable par</div>
            <div class="qr-value"><?php echo $debiteur_html; ?></div>
        </td>
    </tr></tbody></table>
</td>
</tr></tbody></table>
</td>
</tr>
<?php endif; ?>

</tbody></table>
</div>

</body>
</html>
        <?php
        return ob_get_clean();
    }

    // ============================================================
    // v0.5.3 — Workflow régularisation (lettre + décompte + facture)
    // ============================================================

    /**
     * Génère le HTML A4 de la lettre d'accompagnement de régularisation.
     * Cette lettre est généralement la page 1 du document 3-pages envoyé au locataire
     * (lettre + décompte détaillé + facture de loyer régularisée).
     *
     * @param array $payload {
     *   creancier: array,
     *   debiteur: array (avec adresse),
     *   bien: array,
     *   immeuble: array,
     *   decompte: array (decompte enrichi),
     *   solde: float (solde initial du décompte, signé : >0 locataire doit, <0 bailleur doit),
     *   solde_applique: float (montant effectivement intégré à la facture du mois, signé pareil),
     *   reliquat: float (>0 si solde négatif borné, à reporter sur mois suivants),
     *   mois_facture: string YYYY-MM,
     *   total_facture_avant: float (loyer + acompte),
     *   total_facture_apres: float (avec régularisation appliquée),
     * }
     */
    public static function render_lettre_regularisation_html( $payload ) {
        $creancier = $payload['creancier'];
        $debiteur  = $payload['debiteur'];
        $decompte  = $payload['decompte'];
        $solde         = (float) $payload['solde'];
        $solde_applique = (float) $payload['solde_applique'];
        $reliquat      = (float) ( $payload['reliquat'] ?? 0 );

        $debiteur_name = trim( ( $debiteur['prenom'] ?? '' ) . ' ' . ( $debiteur['nom'] ?? '' ) );
        $debiteur_html = self::format_address_html( $debiteur ?: array() );

        $annee_decompte = mysql2date( 'Y', $decompte['date_debut'] );
        $mois_label     = self::format_mois_label( $payload['mois_facture'] );
        $date_jour      = date_i18n( 'd.m.Y' );
        $ville_creancier = $creancier['creancier_ville'] ?? '';

        $solde_abs  = abs( $solde );
        $sa_abs     = abs( $solde_applique );
        $reliquat_abs = abs( $reliquat );

        ob_start();
        ?><!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<title>Régularisation décompte <?php echo esc_html( $annee_decompte ); ?> — <?php echo esc_html( $debiteur_name ); ?></title>
<style>
@page { size: A4 portrait; margin: 0; }
* { box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
html, body { margin: 0; padding: 0; background: #e5e7eb; font-family: "Helvetica Neue", Helvetica, Arial, sans-serif; color: #000; font-size: 11pt; line-height: 1.5; }
@media print { html, body { background: #fff; } .no-print { display: none !important; } .invoice-page { height: auto !important; min-height: 0 !important; overflow: visible !important; box-shadow: none; margin: 0; } .invoice-page + .invoice-page { page-break-before: always; break-before: page; } .invoice-layout, .invoice-layout td.cell-top { height: auto !important; } }
.invoice-page { width: 210mm; height: 297mm; margin: 0 auto; background: #fff; box-shadow: 0 4px 12px rgba(0,0,0,0.15); overflow: hidden; position: relative; }
@media screen { .invoice-page + .invoice-page { margin-top: 15mm; } }
@media print { .invoice-page { box-shadow: none; margin: 0; } .invoice-page:last-child { height: 280mm; page-break-after: avoid; break-after: avoid; } html, body { height: auto; } }
.letter { padding: 28mm 25mm 25mm 25mm; }
.creancier { font-size: 10pt; line-height: 1.35; margin-bottom: 12mm; }
.creancier .nom { font-weight: bold; font-size: 11.5pt; }
.recipient { margin-left: 105mm; min-height: 30mm; font-size: 11pt; }
.lieu-date { margin: 10mm 0 8mm 105mm; font-size: 11pt; }
.objet { font-weight: bold; font-size: 11pt; margin: 6mm 0 8mm; padding-bottom: 2mm; border-bottom: 0.4mm solid #000; }
.salutation { margin-bottom: 5mm; }
.body p { margin: 0 0 4mm; text-align: justify; }
.signature { margin-top: 18mm; }
.signature-nom { font-weight: bold; }
.recap-box { background: #f8fafc; border: 0.3mm solid #cbd5e1; border-radius: 2mm; padding: 4mm 5mm; margin: 4mm 0; font-size: 10pt; }
.recap-box table { width: 100%; }
.recap-box td { padding: 0.8mm 0; }
.recap-box td.num { text-align: right; font-variant-numeric: tabular-nums; }
.recap-box .total td { font-weight: bold; border-top: 0.3mm solid #94a3b8; padding-top: 2mm; }
.print-toolbar { position: fixed; top: 0; left: 0; right: 0; background: #1f2937; color: white; padding: 10px 16px; display: flex; gap: 10px; align-items: center; z-index: 9999; font-size: 14px; }
.print-toolbar button, .print-toolbar a { background: #3b82f6; color: white; border: none; padding: 6px 14px; border-radius: 4px; cursor: pointer; text-decoration: none; font-size: 14px; }
.print-toolbar a { background: transparent; border: 1px solid #6b7280; }
body.has-toolbar { padding-top: 56px; padding-bottom: 30px; }
@media print { body.has-toolbar { padding: 0; } }
</style>
<script>
/* Impression : aucun script — toute mutation DOM pendant window.print() fait
   capturer une page blanche sur Safari. La mise en page est 100% CSS. */
</script>
</head>
<body class="has-toolbar">

<div class="print-toolbar no-print">
    <strong>Régularisation</strong> · <?php echo esc_html( $debiteur_name ); ?> · décompte <?php echo esc_html( $annee_decompte ); ?>
    <button type="button" onclick="this.blur();setTimeout(function(){window.print();},250);">Imprimer / Enregistrer en PDF</button>
    <a href="javascript:history.back()">Retour</a>
</div>

<div class="invoice-page">
    <div class="letter">
        <div class="creancier">
            <div class="nom"><?php echo esc_html( $creancier['creancier_nom'] ?? '' ); ?></div>
            <?php echo nl2br( esc_html( $creancier['creancier_adresse'] ?? '' ) ); ?><br>
            <?php echo esc_html( ( $creancier['creancier_code_postal'] ?? '' ) . ' ' . ( $creancier['creancier_ville'] ?? '' ) ); ?>
        </div>

        <div class="recipient"><?php echo $debiteur_html; ?></div>

        <div class="lieu-date"><?php echo esc_html( $ville_creancier ); ?>, le <?php echo esc_html( $date_jour ); ?></div>

        <div class="objet">
            Objet : régularisation du décompte de charges <?php echo esc_html( $annee_decompte ); ?>
            <?php if ( $solde > 0 ) : ?>
                — complément à percevoir
            <?php elseif ( $solde < 0 ) : ?>
                — remboursement en votre faveur
            <?php endif; ?>
        </div>

        <div class="salutation"><?php echo $debiteur['prenom'] ? 'Cher ' . esc_html( $debiteur['prenom'] ) : 'Madame, Monsieur'; ?>,</div>

        <div class="body">
            <p>
                Nous avons procédé au décompte annuel des charges récupérables de l'immeuble pour la période
                du <?php echo esc_html( mysql2date( 'd.m.Y', $decompte['date_debut'] ) ); ?>
                au <?php echo esc_html( mysql2date( 'd.m.Y', $decompte['date_fin'] ) ); ?>.
                Le détail complet du décompte figure ci-joint ; les pièces justificatives (factures et quittances) sont à votre disposition sur simple demande.
            </p>

            <?php if ( $solde > 0 ) : ?>
                <p>
                    Après comparaison entre votre quote-part des charges récupérables (calculée
                    <em>prorata temporis</em> selon votre durée d'occupation effective) et le total des acomptes mensuels que vous avez versés sur la période,
                    il apparaît un <strong>solde de <?php echo number_format( $solde_abs, 2, ',', "\xc2\xa0" ); ?>&nbsp;CHF en notre faveur</strong>.
                </p>
                <p>
                    Conformément à l'usage, ce montant
                    <?php if ( abs( $reliquat ) < 0.01 ) : ?>
                        est intégré à votre prochaine facture de loyer du mois de <?php echo esc_html( $mois_label ); ?>, ci-jointe.
                    <?php else : ?>
                        est intégré <strong>partiellement</strong> à votre facture du mois de <?php echo esc_html( $mois_label ); ?>
                        (à hauteur de <?php echo number_format( $sa_abs, 2, ',', "\xc2\xa0" ); ?>&nbsp;CHF) ;
                        le solde restant de <?php echo number_format( $reliquat_abs, 2, ',', "\xc2\xa0" ); ?>&nbsp;CHF sera reporté sur les mois suivants.
                    <?php endif; ?>
                </p>
            <?php elseif ( $solde < 0 ) : ?>
                <p>
                    Après comparaison entre votre quote-part des charges récupérables (calculée
                    <em>prorata temporis</em> selon votre durée d'occupation effective) et le total des acomptes mensuels que vous avez versés sur la période,
                    il apparaît un <strong>trop-perçu de <?php echo number_format( $solde_abs, 2, ',', "\xc2\xa0" ); ?>&nbsp;CHF en votre faveur</strong>.
                </p>
                <p>
                    Conformément à l'usage, ce montant est déduit
                    <?php if ( abs( $reliquat ) < 0.01 ) : ?>
                        de votre prochaine facture de loyer du mois de <?php echo esc_html( $mois_label ); ?>, ci-jointe.
                    <?php else : ?>
                        <strong>partiellement</strong> de votre facture du mois de <?php echo esc_html( $mois_label ); ?>
                        (à hauteur de <?php echo number_format( $sa_abs, 2, ',', "\xc2\xa0" ); ?>&nbsp;CHF) ;
                        le solde restant de <?php echo number_format( $reliquat_abs, 2, ',', "\xc2\xa0" ); ?>&nbsp;CHF sera déduit des mois suivants
                        ou pourra être remboursé par virement bancaire selon votre préférence.
                    <?php endif; ?>
                </p>
            <?php endif; ?>

            <div class="recap-box">
                <table>
                    <tr>
                        <td>Facture de loyer <?php echo esc_html( $mois_label ); ?> (loyer + acompte)</td>
                        <td class="num"><?php echo number_format( (float) $payload['total_facture_avant'], 2, ',', "\xc2\xa0" ); ?>&nbsp;CHF</td>
                    </tr>
                    <tr>
                        <td>
                            <?php if ( $solde > 0 ) : ?>
                                Régularisation décompte <?php echo esc_html( $annee_decompte ); ?> (complément)
                            <?php else : ?>
                                Régularisation décompte <?php echo esc_html( $annee_decompte ); ?> (remboursement)
                            <?php endif; ?>
                        </td>
                        <td class="num">
                            <?php echo ( $solde_applique >= 0 ? '+ ' : '− ' ) . number_format( $sa_abs, 2, ',', "\xc2\xa0" ); ?>&nbsp;CHF
                        </td>
                    </tr>
                    <tr class="total">
                        <td>Total facturé pour <?php echo esc_html( $mois_label ); ?></td>
                        <td class="num"><?php echo number_format( (float) $payload['total_facture_apres'], 2, ',', "\xc2\xa0" ); ?>&nbsp;CHF</td>
                    </tr>
                </table>
            </div>

            <p>
                Le bulletin QR-facture joint reprend ce nouveau montant total. Aucune démarche supplémentaire n'est requise
                de votre part : il vous suffit de scanner le code avec votre application bancaire ou de saisir manuellement les coordonnées indiquées.
            </p>

            <p>
                Nous restons à votre disposition pour tout complément d'information concernant le détail du décompte ci-joint.
            </p>

            <p>Nous vous adressons, <?php echo $debiteur['prenom'] ? 'cher ' . esc_html( $debiteur['prenom'] ) : 'Madame, Monsieur'; ?>, nos cordiales salutations.</p>
        </div>

        <div class="signature">
            <div class="signature-nom"><?php echo esc_html( $creancier['creancier_nom'] ?? '' ); ?></div>
        </div>
    </div>
</div>

</body>
</html>
        <?php
        return ob_get_clean();
    }

    /**
     * Génère le document complet de régularisation : lettre + décompte + facture régularisée.
     * Retourne un HTML 3 pages A4.
     *
     * @param array $payload Voir composition dans loyers.php (handler batch avec regul).
     * @return string HTML complet
     */
    public static function render_document_regularisation_complet( $payload ) {
        // Page 1 : lettre
        $lettre = self::render_lettre_regularisation_html( $payload );

        // Page 2 : décompte détaillé locataire (sans QR-bill car c'est dans la page 3)
        $decompte_html = self::render_decompte_bail_html( array(
            'decompte'        => $payload['decompte_enrichi'],
            'bail_data'       => $payload['bail_data'],
            'bien_data'       => $payload['bien_data'],
            'creancier'       => $payload['creancier'],
            'immeuble'        => $payload['immeuble'],
            'include_qr_bill' => false,
        ) );

        // Page 3 : facture de loyer régularisée (le payload facture contient déjà la ligne régul + nouveau total)
        $facture_html = self::render_invoice_html( $payload['facture_payload'] );

        // Extraire .invoice-page de chaque HTML
        $extract = function ( $html ) {
            if ( preg_match( '#<div class="invoice-page">.*?</div>\s*</body>#s', $html, $m ) ) {
                return preg_replace( '#</body>\s*$#', '', $m[0] );
            }
            return '';
        };
        $page1 = $extract( $lettre );
        $page2 = $extract( $decompte_html );
        $page3 = $extract( $facture_html );

        // On part de la base "facture" (qui a déjà tous les styles QR) et on prépose les 2 autres pages
        $debiteur_name = trim( ( $payload['debiteur']['prenom'] ?? '' ) . ' ' . ( $payload['debiteur']['nom'] ?? '' ) );
        $annee_label   = mysql2date( 'Y', $payload['decompte_enrichi']['date_debut'] );
        $titre = 'Régularisation décompte ' . $annee_label . ' — ' . $debiteur_name;

        $base = $facture_html;
        // Remplacer le titre
        $base = preg_replace( '#<title>.*?</title>#s', '<title>' . esc_html( $titre ) . '</title>', $base, 1 );
        // Remplacer la toolbar
        $toolbar = '<div class="print-toolbar no-print">' .
            '<strong>Régularisation</strong> · ' . esc_html( $debiteur_name ) . ' · décompte ' . esc_html( $annee_label ) .
            ' (3 pages : lettre + décompte + facture)' .
            '<button type="button" onclick="this.blur();setTimeout(function(){window.print();},250);">Imprimer / Enregistrer en PDF</button>' .
            '<a href="javascript:history.back()">Retour</a>' .
            '</div>';
        $base = preg_replace( '#<div class="print-toolbar no-print">.*?</div>#s', $toolbar, $base, 1 );

        // Remplacer la zone .invoice-page existante par : page1 + page2 + page3
        $combined = $page1 . $page2 . $page3;
        $base = preg_replace( '#<div class="invoice-page">.*?</div>\s*(?=</body>)#s', $combined, $base, 1 );

        return $base;
    }

    // ============================================================
    // Lettre de régularisation annuelle — autoportante (pilotée décompte)
    // ============================================================

    /**
     * Lettre de régularisation annuelle des charges, indépendante du workflow
     * d'intégration au loyer. Reprend la synthèse du calcul (quote-part, acomptes,
     * report, solde) et gère les trois issues :
     *   - solde > 0 : solde à payer → bulletin QR (joint via le décompte), ou virement à l'IBAN du bailleur ;
     *   - solde < 0 : trop-perçu → à-valoir sur le prochain loyer, ou virement si le locataire le préfère ;
     *   - solde = 0 : équilibré.
     *
     * @param array $payload { decompte, bail_data, bien_data, creancier, immeuble }
     * @return string HTML A4 complet (une page lettre)
     */
    public static function render_lettre_regularisation_annuelle_html( $payload ) {
        $creancier = $payload['creancier'];
        $bail_data = $payload['bail_data'];
        $bien_data = $payload['bien_data'];
        $decompte  = $payload['decompte'];
        $debiteur  = $bail_data['personne'] ?? array();

        $debiteur_name = trim( ( $debiteur['prenom'] ?? '' ) . ' ' . ( $debiteur['nom'] ?? '' ) );
        $debiteur_html = self::format_address_html( $debiteur ?: array() );

        $annee_label = mysql2date( 'Y', $decompte['date_debut'] );
        $date_jour   = date_i18n( 'd.m.Y' );
        $ville_cr    = $creancier['creancier_ville'] ?? '';

        $part      = (float) ( $bail_data['part_charges'] ?? 0 );
        $acomptes  = (float) ( $bail_data['acomptes_verses'] ?? 0 );
        $report    = (float) ( $bail_data['solde_report'] ?? 0 );
        $prorata   = (float) ( $bail_data['prorata'] ?? 1 );
        $jours     = (int) ( $bail_data['jours_occupation'] ?? 0 );
        $solde     = (float) ( $bail_data['solde'] ?? 0 );
        $solde_abs = abs( $solde );
        $iban_disp = self::format_iban_for_display( $creancier['creancier_iban_qr'] ?? '' );
        $salut     = ! empty( $debiteur['prenom'] ) ? 'Madame, Monsieur' : 'Madame, Monsieur';

        ob_start();
        ?><!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<title>Régularisation <?php echo esc_html( $annee_label ); ?> — <?php echo esc_html( $debiteur_name ); ?></title>
<style>
@page { size: A4 portrait; margin: 0; }
* { box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
html, body { margin: 0; padding: 0; background: #e5e7eb; font-family: "Helvetica Neue", Helvetica, Arial, sans-serif; color: #000; font-size: 11pt; line-height: 1.5; }
@media print { html, body { background: #fff; } .no-print { display: none !important; } .invoice-page { height: auto !important; min-height: 0 !important; overflow: visible !important; box-shadow: none; margin: 0; } .invoice-page + .invoice-page { page-break-before: always; break-before: page; } .invoice-layout, .invoice-layout td.cell-top { height: auto !important; } }
.invoice-page { width: 210mm; height: 297mm; margin: 0 auto; background: #fff; box-shadow: 0 4px 12px rgba(0,0,0,0.15); overflow: hidden; position: relative; }
@media screen { .invoice-page + .invoice-page { margin-top: 15mm; } }
@media print { .invoice-page { box-shadow: none; margin: 0; } html, body { height: auto; } }
.letter { padding: 15mm 24mm 12mm 24mm; line-height: 1.35; }
.creancier { font-size: 10pt; line-height: 1.3; margin-bottom: 6mm; }
.creancier .nom { font-weight: bold; font-size: 11.5pt; }
.recipient { margin-left: 105mm; min-height: 22mm; font-size: 11pt; }
.lieu-date { margin: 4mm 0 5mm 105mm; font-size: 11pt; }
.objet { font-weight: bold; font-size: 11pt; margin: 3mm 0 4mm; padding-bottom: 2mm; border-bottom: 0.4mm solid #000; }
.salutation { margin-bottom: 2.5mm; }
.reg-body p { margin: 0 0 2.4mm; text-align: justify; }
.recap-box { background: #f8fafc; border: 0.3mm solid #cbd5e1; border-radius: 2mm; padding: 2.5mm 5mm; margin: 3.5mm 0; font-size: 10.5pt; }
.recap-box table { width: 100%; border-collapse: collapse; }
.recap-box td { padding: 0.5mm 0; }
.recap-box td.num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
.recap-box .total td { font-weight: bold; border-top: 0.3mm solid #94a3b8; padding-top: 2mm; font-size: 11.5pt; }
.signature { margin-top: 7mm; }
.signature-nom { font-weight: bold; }
.print-toolbar { position: fixed; top: 0; left: 0; right: 0; background: #1f2937; color: white; padding: 10px 16px; display: flex; gap: 10px; align-items: center; z-index: 9999; font-size: 14px; }
.print-toolbar button, .print-toolbar a { background: #3b82f6; color: white; border: none; padding: 6px 14px; border-radius: 4px; cursor: pointer; text-decoration: none; font-size: 14px; }
.print-toolbar a { background: transparent; border: 1px solid #6b7280; }
body.has-toolbar { padding-top: 56px; padding-bottom: 30px; }
@media print { body.has-toolbar { padding: 0; } }
</style>
</head>
<body class="has-toolbar">

<div class="print-toolbar no-print">
    <strong>Lettre de régularisation</strong> · <?php echo esc_html( $debiteur_name ); ?> · décompte <?php echo esc_html( $annee_label ); ?>
    <button type="button" onclick="this.blur();setTimeout(function(){window.print();},250);">Imprimer / Enregistrer en PDF</button>
    <a href="javascript:history.back()">Retour</a>
</div>

<div class="invoice-page">
    <div class="letter">
        <div class="creancier">
            <div class="nom"><?php echo esc_html( $creancier['creancier_nom'] ?? '' ); ?></div>
            <?php echo nl2br( esc_html( $creancier['creancier_adresse'] ?? '' ) ); ?><br>
            <?php echo esc_html( ( $creancier['creancier_code_postal'] ?? '' ) . ' ' . ( $creancier['creancier_ville'] ?? '' ) ); ?>
        </div>

        <div class="recipient"><?php echo $debiteur_html; ?></div>

        <div class="lieu-date"><?php echo esc_html( $ville_cr ); ?>, le <?php echo esc_html( $date_jour ); ?></div>

        <div class="objet">
            Objet : régularisation du décompte de charges <?php echo esc_html( $annee_label ); ?>
            <?php if ( $solde > 0 ) : ?>— solde à percevoir<?php elseif ( $solde < 0 ) : ?>— en votre faveur<?php endif; ?>
        </div>

        <div class="salutation"><?php echo esc_html( $salut ); ?>,</div>

        <div class="reg-body">
            <p>
                Nous avons établi le décompte annuel des charges récupérables de l'immeuble
                <?php echo esc_html( $payload['immeuble']['nom'] ?? '' ); ?> pour la période
                du <?php echo esc_html( mysql2date( 'd.m.Y', $decompte['date_debut'] ) ); ?>
                au <?php echo esc_html( mysql2date( 'd.m.Y', $decompte['date_fin'] ) ); ?>,
                concernant votre logement (<?php echo esc_html( $bien_data['bien']['designation'] ?? '' ); ?>).
                Le détail de la répartition par poste figure sur le décompte joint à la présente ;
                les pièces justificatives (factures et quittances) sont à votre disposition sur simple demande.
            </p>

            <div class="recap-box">
                <table>
                    <tr>
                        <td>
                            Votre quote-part des charges
                            <?php if ( $prorata < 0.9999 ) : ?>(<em>prorata temporis</em> : <?php echo (int) $jours; ?> jours · <?php echo number_format( $prorata * 100, 1, ',', '' ); ?> %)<?php endif; ?>
                        </td>
                        <td class="num"><?php echo number_format( $part, 2, ',', "\xc2\xa0" ); ?>&nbsp;CHF</td>
                    </tr>
                    <tr>
                        <td>./. Acomptes de charges versés sur la période</td>
                        <td class="num">− <?php echo number_format( $acomptes, 2, ',', "\xc2\xa0" ); ?>&nbsp;CHF</td>
                    </tr>
                    <?php if ( abs( $report ) > 0.001 ) : ?>
                    <tr>
                        <td>./. Solde de provision reporté<?php if ( ! empty( $creancier['report_provision_note'] ) ) : ?><br><small style="color:#777; font-size:8.5pt;"><?php echo esc_html( $creancier['report_provision_note'] ); ?></small><?php endif; ?></td>
                        <td class="num"><?php echo ( $report >= 0 ? '− ' : '+ ' ) . number_format( abs( $report ), 2, ',', "\xc2\xa0" ); ?>&nbsp;CHF</td>
                    </tr>
                    <?php endif; ?>
                    <tr class="total">
                        <td><?php echo $solde > 0 ? 'Solde à votre charge' : ( $solde < 0 ? 'Solde en votre faveur' : 'Décompte équilibré' ); ?></td>
                        <td class="num"><?php echo number_format( $solde_abs, 2, ',', "\xc2\xa0" ); ?>&nbsp;CHF</td>
                    </tr>
                </table>
            </div>

            <?php if ( $solde > 0 ) : ?>
                <p>
                    Il en résulte un <strong>solde de <?php echo number_format( $solde_abs, 2, ',', "\xc2\xa0" ); ?>&nbsp;CHF à votre charge</strong>.
                    Un <strong>bulletin de versement QR</strong> figure sur le décompte ci-joint : il vous suffit de le scanner
                    avec votre application bancaire. Le règlement est attendu dans les 30 jours.
                </p>
                <?php if ( $iban_disp ) : ?>
                <p>
                    Si vous préférez un virement manuel, notre compte est le suivant :
                    <strong><?php echo esc_html( $iban_disp ); ?></strong>
                    (<?php echo esc_html( $creancier['creancier_nom'] ?? '' ); ?>), avec la mention « Solde décompte <?php echo esc_html( $annee_label ); ?> ».
                </p>
                <?php endif; ?>
            <?php elseif ( $solde < 0 ) : ?>
                <p>
                    Il en résulte un <strong>trop-perçu de <?php echo number_format( $solde_abs, 2, ',', "\xc2\xa0" ); ?>&nbsp;CHF en votre faveur</strong>.
                    Sauf avis contraire de votre part, ce montant sera <strong>porté à valoir sur votre prochain loyer</strong>.
                </p>
                <p>
                    Si vous préférez un <strong>remboursement par virement bancaire</strong>, nous vous remercions de nous
                    communiquer vos coordonnées bancaires (IBAN) ; nous procéderons alors au versement dans les meilleurs délais.
                </p>
            <?php else : ?>
                <p>
                    Vos acomptes de charges ont exactement couvert votre quote-part sur la période :
                    <strong>aucune régularisation n'est nécessaire</strong>.
                </p>
            <?php endif; ?>

            <?php
            // Proposition d'ajustement des provisions : on compare l'acompte
            // mensuel ACTUEL au montant SUGGÉRÉ (charges réelles annualisées / 12).
            // Le sens (hausse ou baisse) découle de cette comparaison — pas du
            // signe de l'écart de période — et rien ne s'affiche si le montant
            // suggéré est identique à l'acompte actuel.
            $acompte_actuel  = (float) ( $bail_data['bail']['acompte_mensuel_charges'] ?? 0 );
            $charge_annuelle = ( $jours > 0 ) ? ( $part * 365.0 / $jours ) : $part; // annualisation si occupation partielle
            $suggest         = round( ( $charge_annuelle / 12 ) / 5 ) * 5;           // arrondi à 5 CHF
            $ecart_periode   = $part - $acomptes;
            if ( abs( $ecart_periode ) > 100 && abs( $suggest - $acompte_actuel ) >= 5 ) :
                $hausse = ( $suggest > $acompte_actuel );
            ?>
            <p>
                <?php if ( $hausse ) : ?>
                    Vos acomptes de charges<?php if ( $acompte_actuel > 0 ) : ?> actuels (<?php echo number_format( $acompte_actuel, 2, ',', "\xc2\xa0" ); ?>&nbsp;CHF/mois)<?php endif; ?>
                    ne couvrent pas entièrement vos charges effectives (écart de <?php echo number_format( abs( $ecart_periode ), 2, ',', "\xc2\xa0" ); ?>&nbsp;CHF sur la période).
                    Afin d'éviter un solde important lors du prochain décompte, nous vous proposons de <strong>porter</strong>
                    votre acompte mensuel de charges à environ <strong><?php echo number_format( $suggest, 0, ',', "\xc2\xa0" ); ?>&nbsp;CHF</strong>.
                <?php else : ?>
                    Vos acomptes de charges actuels (<?php echo number_format( $acompte_actuel, 2, ',', "\xc2\xa0" ); ?>&nbsp;CHF/mois)
                    dépassent sensiblement vos charges effectives (écart de <?php echo number_format( abs( $ecart_periode ), 2, ',', "\xc2\xa0" ); ?>&nbsp;CHF sur la période).
                    Si vous le souhaitez, nous pouvons <strong>réduire</strong> votre acompte mensuel de charges
                    à environ <strong><?php echo number_format( $suggest, 0, ',', "\xc2\xa0" ); ?>&nbsp;CHF</strong>.
                <?php endif; ?>
                Cet ajustement reste indicatif et sans incidence sur le présent décompte.
            </p>
            <?php endif; ?>

            <p>Nous restons à votre disposition pour tout complément d'information relatif au décompte joint.</p>
            <p>Nous vous prions d'agréer, <?php echo esc_html( $salut ); ?>, l'expression de nos salutations distinguées.</p>

            <div class="signature">
                <div class="signature-nom"><?php echo esc_html( $creancier['creancier_nom'] ?? '' ); ?></div>
            </div>
        </div>
    </div>
</div>

</body>
</html>
        <?php
        return ob_get_clean();
    }

    /**
     * Dossier de régularisation annuelle = lettre + décompte détaillé (avec
     * bulletin QR uniquement si un solde est dû par le locataire). Document A4
     * imprimable / PDF en une seule sortie.
     *
     * @param array $payload { decompte, bail_data, bien_data, creancier, immeuble }
     */
    public static function render_regularisation_annuelle_dossier_html( $payload ) {
        $solde = (float) ( $payload['bail_data']['solde'] ?? 0 );

        $lettre = self::render_lettre_regularisation_annuelle_html( $payload );
        $decompte_html = self::render_decompte_bail_html( array(
            'decompte'        => $payload['decompte'],
            'bail_data'       => $payload['bail_data'],
            'bien_data'       => $payload['bien_data'],
            'creancier'       => $payload['creancier'],
            'immeuble'        => $payload['immeuble'],
            'include_qr_bill' => ( $solde > 0 ), // bulletin QR seulement si solde à payer
        ) );

        $extract = function ( $html ) {
            if ( preg_match( '#<div class="invoice-page">.*?</div>\s*</body>#s', $html, $m ) ) {
                return preg_replace( '#</body>\s*$#', '', $m[0] );
            }
            return '';
        };
        $page_lettre   = $extract( $lettre );
        $page_decompte = $extract( $decompte_html );

        $debiteur = $payload['bail_data']['personne'] ?? array();
        $debiteur_name = trim( ( $debiteur['prenom'] ?? '' ) . ' ' . ( $debiteur['nom'] ?? '' ) );
        $annee_label   = mysql2date( 'Y', $payload['decompte']['date_debut'] );
        $titre = 'Régularisation ' . $annee_label . ' — ' . $debiteur_name;

        // Base = décompte (porte les styles QR) ; on y injecte les styles de la
        // lettre puis on prépose la page lettre devant la page décompte.
        $base = $decompte_html;
        if ( preg_match( '#<style>(.*?)</style>#s', $lettre, $ms ) ) {
            $base = preg_replace( '#</head>#', "<style>\n" . $ms[1] . "\n</style>\n</head>", $base, 1 );
        }
        $base = preg_replace( '#<title>.*?</title>#s', '<title>' . esc_html( $titre ) . '</title>', $base, 1 );

        $toolbar = '<div class="print-toolbar no-print">'
            . '<strong>Régularisation</strong> · ' . esc_html( $debiteur_name ) . ' · décompte ' . esc_html( $annee_label )
            . ( $solde > 0 ? ' (lettre + décompte + bulletin QR)' : ' (lettre + décompte)' )
            . '<button type="button" onclick="this.blur();setTimeout(function(){window.print();},250);">Imprimer / Enregistrer en PDF</button>'
            . '<a href="javascript:history.back()">Retour</a>'
            . '</div>';
        if ( strpos( $base, 'print-toolbar' ) !== false ) {
            $base = preg_replace( '#<div class="print-toolbar no-print">.*?</div>#s', $toolbar, $base, 1 );
        } else {
            $base = preg_replace( '#<body([^>]*)>#', '<body$1 class="has-toolbar">' . $toolbar, $base, 1 );
        }

        $combined = $page_lettre . $page_decompte;
        $base = preg_replace( '#<div class="invoice-page">.*?</div>\s*(?=</body>)#s', $combined, $base, 1 );

        return $base;
    }

}
