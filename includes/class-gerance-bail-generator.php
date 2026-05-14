<?php
/**
 * Classe Gerance_Bail_Generator.
 *
 * Moteur de génération du contrat de bail à loyer en HTML A4 imprimable.
 *
 * Conformité légale :
 *   - Art. 253 ss CO (bail à loyer suisse)
 *   - Art. 257 ss CO (obligations du bailleur et du locataire)
 *   - Art. 266a ss CO (extinction du bail)
 *   - Art. 269 ss CO (loyer et adaptation)
 *
 * NB : ce document est un bail libre (non formulaire ASLOCA/USPI).
 * Pour les notifications ultérieures (résiliation, hausse), les formulaires
 * officiels cantonaux restent obligatoires (Art. 266l al. 2 CO).
 *
 * @package Gerance
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Gerance_Bail_Generator {

    /**
     * Catalogue des clauses standards activables/désactivables.
     */
    public static function clauses_disponibles() {
        return array(
            'objet_bail' => array(
                'label'   => 'Article 1 — Objet du bail',
                'default' => true,
                'fige'    => true,
                'texte'   => "Le bailleur loue au locataire qui accepte, à titre d'habitation principale, le logement décrit ci-après, dans l'immeuble sis à {{immeuble_adresse}}, {{immeuble_code_postal}} {{immeuble_ville}}.\n\n"
                           . "Désignation : {{bien_designation}}\n"
                           . "Étage : {{bien_etage}}\n"
                           . "Numéro interne : {{bien_n_interne}}\n\n"
                           . "Le locataire reconnaît avoir visité les locaux et les accepter dans l'état où ils se trouvent, sous réserve des défauts qui seraient consignés à l'inventaire d'entrée.",
            ),
            'duree' => array(
                'label'   => 'Article 2 — Durée et renouvellement',
                'default' => true,
                'fige'    => true,
                'texte'   => "Le bail prend effet le {{date_entree}} et est conclu pour une durée initiale de {{duree_initiale_mois}} mois.\n\n"
                           . "À l'expiration de la durée initiale, le bail se renouvelle tacitement de mois en mois aux mêmes conditions, sauf résiliation donnée par l'une des parties dans les formes et délais légaux.\n\n"
                           . "Conformément à l'article 266c CO, chaque partie peut résilier le bail moyennant un préavis de {{preavis_mois}} mois pour la prochaine échéance contractuelle, soit le {{terme_resiliation}} de chaque année.",
            ),
            'loyer' => array(
                'label'   => 'Article 3 — Loyer et acomptes de charges',
                'default' => true,
                'fige'    => true,
                'texte'   => "Le loyer mensuel net est fixé à {{loyer_net}} CHF.\n"
                           . "Un acompte mensuel pour charges et accessoires est fixé à {{acompte_charges}} CHF.\n"
                           . "Le montant total mensuel à payer est ainsi de {{mensuel_total}} CHF.\n\n"
                           . "Le loyer et l'acompte sont payables d'avance, au plus tard le 1er de chaque mois, sur le compte du bailleur indiqué à l'article 4 ci-après.\n\n"
                           . "Le bail s'inscrit dans un contexte où le taux hypothécaire de référence applicable à la date de conclusion est de {{taux_hypothecaire_reference}} %. Toute modification ultérieure ouvrira droit à l'une ou l'autre partie de demander l'adaptation du loyer conformément à l'article 269d CO et à l'ordonnance OBLF.",
            ),
            'paiement' => array(
                'label'   => 'Article 4 — Modalités de paiement',
                'default' => true,
                'fige'    => true,
                'texte'   => "Le loyer et les acomptes sont versés sur le compte suivant :\n\n"
                           . "Bénéficiaire : {{creancier_nom}}\n"
                           . "{{creancier_adresse}}\n"
                           . "{{creancier_code_postal}} {{creancier_ville}}\n"
                           . "IBAN : {{creancier_iban}}\n\n"
                           . "Le bailleur transmet chaque mois un bulletin de versement QR-facture au locataire. À défaut, ce dernier doit néanmoins respecter l'échéance du 1er du mois.\n\n"
                           . "En cas de paiement tardif, le bailleur se réserve le droit d'exiger un intérêt moratoire au taux légal et de procéder selon l'article 257d CO (mise en demeure et éventuelle résiliation extraordinaire).",
            ),
            'garantie' => array(
                'label'   => 'Article 5 — Garantie de loyer',
                'default' => true,
                'fige'    => false,
                'texte'   => "Le locataire constitue une garantie de loyer d'un montant de {{caution_montant}} CHF, correspondant à {{garantie_mois_equiv}} mois de loyer net (ou {{garantie_mois_brut}} mois loyer + acompte).\n\n"
                           . "Conformément à l'article 257e CO, cette garantie est déposée sur un compte bancaire d'épargne ou de dépôt au nom du locataire auprès d'une banque suisse, dans un délai de 30 jours dès la prise d'effet du bail.\n\n"
                           . "Banque dépositaire pressentie : {{garantie_banque}}\n\n"
                           . "La banque ne peut restituer cette garantie qu'avec l'accord écrit des deux parties ou en vertu d'un commandement de payer définitif ou d'un jugement exécutoire.",
            ),
            'destination' => array(
                'label'   => 'Article 6 — Destination des locaux',
                'default' => true,
                'fige'    => true,
                'texte'   => "Les locaux sont loués à usage exclusif d'habitation principale du locataire et des personnes vivant en ménage commun avec lui.\n\n"
                           . "Toute affectation différente, même partielle (sous-location, exercice d'une activité commerciale, etc.), nécessite l'accord écrit préalable du bailleur. Le bailleur ne refusera pas son consentement sans motif sérieux, conformément à l'article 262 CO.",
            ),
            'entretien' => array(
                'label'   => 'Article 7 — Entretien et menues réparations',
                'default' => true,
                'fige'    => true,
                'texte'   => "Le bailleur s'engage à délivrer la chose dans un état approprié à l'usage convenu et à l'entretenir dans cet état (Art. 256 CO).\n\n"
                           . "Le locataire est tenu :\n"
                           . "  • d'user de la chose avec soin (Art. 257f CO) ;\n"
                           . "  • de signaler sans retard tout défaut, dégât ou nécessité de réparation, par écrit (Art. 257g CO) ;\n"
                           . "  • d'effectuer à ses frais les menues réparations courantes (joints, prises électriques, ampoules, tuyaux d'écoulement débouchés, etc.) ne dépassant pas, à dire d'expert, environ 150 CHF par intervention ;\n"
                           . "  • d'utiliser raisonnablement les installations de chauffage, eau, électricité, gaz, ventilation et autres équipements.",
            ),
            'modifications' => array(
                'label'   => 'Article 8 — Modifications apportées par le locataire',
                'default' => true,
                'fige'    => true,
                'texte'   => "Toute modification ou rénovation des locaux loués nécessite l'accord écrit préalable du bailleur (Art. 260a CO).\n\n"
                           . "À la fin du bail, le locataire doit restituer les locaux dans leur état d'origine, sauf accord contraire. Le bailleur peut exiger le rétablissement de l'état antérieur à la charge du locataire, ou conserver les améliorations sans indemnisation, selon les cas.\n\n"
                           . "Les travaux d'entretien ou de rénovation entrepris par le bailleur sont tolérés par le locataire dans la mesure du raisonnable. Si ces travaux affectent significativement l'usage, le locataire peut prétendre à une réduction de loyer proportionnelle conformément à l'article 259d CO.",
            ),
            'animaux' => array(
                'label'   => 'Article 9 — Animaux domestiques',
                'default' => false,
                'fige'    => false,
                'texte'   => "La détention d'animaux dans les locaux loués est {{statut_animaux}}.\n\n"
                           . "Le locataire qui détient un animal s'engage à veiller à ce qu'il ne cause ni nuisances aux autres occupants de l'immeuble, ni dégâts aux locaux. En cas de manquement répété, le bailleur peut révoquer son autorisation par avis écrit.\n\n"
                           . "Conditions particulières : {{conditions_animaux}}",
            ),
            'tabac' => array(
                'label'   => 'Article 10 — Tabac et substances',
                'default' => false,
                'fige'    => true,
                'texte'   => "Le locataire est invité à veiller à l'aération régulière des locaux. En cas de tabagisme intensif laissant des traces durables (jaunissement, odeurs), les frais de remise en état (peinture, nettoyage approfondi) sont à la charge du locataire à la fin du bail.\n\n"
                           . "Les espaces communs de l'immeuble (cage d'escalier, hall, couloirs) sont des zones non-fumeur.",
            ),
            'reglement' => array(
                'label'   => 'Article 11 — Règlement de maison et copropriété',
                'default' => true,
                'fige'    => true,
                'texte'   => "Le locataire prend connaissance du règlement de maison et/ou du règlement d'administration et de jouissance de la propriété par étages (s'il y a lieu), annexés au présent bail dont ils font partie intégrante.\n\n"
                           . "Il s'engage à les respecter et à veiller à ce que les personnes vivant en ménage commun avec lui et ses visiteurs en fassent de même.\n\n"
                           . "Le règlement peut être modifié par le bailleur dans le respect des droits du locataire. Toute modification substantielle sera notifiée par écrit avec un préavis raisonnable.",
            ),
            'assurances_locataire' => array(
                'label'   => 'Article 12 — Assurances à la charge du locataire',
                'default' => true,
                'fige'    => true,
                'texte'   => "Le locataire s'engage à souscrire et à maintenir en vigueur pendant toute la durée du bail :\n"
                           . "  • une assurance responsabilité civile privée couvrant notamment les risques locatifs (dégâts d'eau, incendie causé par négligence, etc.) ;\n"
                           . "  • une assurance ménage couvrant ses propres biens mobiliers contre les risques usuels (incendie, vol, dégâts d'eau).\n\n"
                           . "Une attestation d'assurance pourra être demandée à l'entrée et lors de tout changement de police. Le défaut d'assurance constitue une faute du locataire engageant sa pleine responsabilité.",
            ),
            'sous_location' => array(
                'label'   => 'Article 13 — Sous-location',
                'default' => true,
                'fige'    => true,
                'texte'   => "Conformément à l'article 262 CO, le locataire peut sous-louer tout ou partie du logement avec le consentement écrit du bailleur, qui ne peut refuser que pour les motifs prévus par la loi.\n\n"
                           . "Toute sous-location sans accord préalable constitue une violation grave des obligations contractuelles et peut donner lieu à une résiliation extraordinaire selon l'article 257f CO.",
            ),
            'visite_locaux' => array(
                'label'   => 'Article 14 — Droit de visite du bailleur',
                'default' => true,
                'fige'    => true,
                'texte'   => "Le bailleur ou son représentant peut visiter les locaux loués, après avoir convenu d'un rendez-vous avec le locataire, dans les cas suivants :\n"
                           . "  • inspection périodique (entretien, vérification de l'état des installations) ;\n"
                           . "  • lors d'une mise en location en cas de résiliation (présentation à de futurs candidats) ;\n"
                           . "  • lorsqu'un sinistre justifie une intervention urgente.\n\n"
                           . "Le locataire ne peut s'opposer sans motif valable à ces visites. Le bailleur veille à respecter la vie privée du locataire et à ne pas entraver son usage paisible des locaux (Art. 257h CO).",
            ),
            'restitution' => array(
                'label'   => 'Article 15 — Restitution des locaux',
                'default' => true,
                'fige'    => true,
                'texte'   => "À l'expiration du bail, le locataire restitue les locaux dans l'état dans lequel il les a reçus, à l'exception de l'usure normale due au temps et à un usage conforme.\n\n"
                           . "Un état des lieux de sortie sera établi contradictoirement entre les parties. Le procès-verbal sera signé par les deux parties.\n\n"
                           . "Le locataire remet l'intégralité des clés, badges, télécommandes et autres moyens d'accès qui lui ont été confiés à l'entrée. Toute clé manquante sera remplacée à ses frais, avec le cas échéant remplacement complet du cylindre si la sécurité est compromise.\n\n"
                           . "Conformément à l'article 267a CO, le bailleur doit signaler les défauts apparents lors de la restitution ; à défaut, les locaux sont réputés acceptés en l'état.",
            ),
            'cas_litiges' => array(
                'label'   => 'Article 16 — For et droit applicable',
                'default' => true,
                'fige'    => true,
                'texte'   => "Le présent contrat est soumis au droit suisse, en particulier aux articles 253 ss du Code des obligations.\n\n"
                           . "En cas de litige, les parties s'engagent à saisir préalablement l'autorité de conciliation compétente du lieu où se trouve la chose louée, conformément aux articles 200 ss CPC.\n\n"
                           . "À défaut d'accord en conciliation, le for judiciaire est celui du lieu de situation de la chose louée.",
            ),
            'conditions_particulieres' => array(
                'label'   => 'Article 17 — Conditions particulières',
                'default' => false,
                'fige'    => false,
                'texte'   => "{{conditions_particulieres}}",
            ),
        );
    }

    /**
     * Génère le HTML A4 du contrat de bail.
     *
     * @param array $payload {
     *   bail: array (avec bien, personne enrichis),
     *   bien: array,
     *   immeuble: array,
     *   debiteur: array (locataire),
     *   creancier: array (settings),
     *   clauses_actives: array<string> (slugs des clauses à inclure),
     *   variables_libres: array<string,string> (override),
     * }
     */
    public static function render_html( $payload ) {
        $bail      = $payload['bail'];
        $bien      = $payload['bien'] ?? array();
        $immeuble  = $payload['immeuble'] ?? array();
        $debiteur  = $payload['debiteur'] ?? array();
        $creancier = $payload['creancier'];
        $clauses_actives = $payload['clauses_actives'] ?? array_keys( self::clauses_disponibles() );

        // Construire le contexte de variables
        $ctx = self::build_context( $payload );

        // Si surcharges fournies, appliquer
        if ( ! empty( $payload['variables_libres'] ) ) {
            foreach ( $payload['variables_libres'] as $k => $v ) {
                $ctx[ $k ] = $v;
            }
        }

        $titre = 'Contrat de bail à loyer';
        $debiteur_name = trim( ( $debiteur['prenom'] ?? '' ) . ' ' . ( $debiteur['nom'] ?? '' ) );

        ob_start();
        ?><!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<title>Bail — <?php echo esc_html( $debiteur_name ); ?></title>
<style>
@page { size: A4 portrait; margin: 0; }
* { box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
html, body { margin: 0; padding: 0; background: #e5e7eb; font-family: "Times New Roman", Times, serif; color: #000; font-size: 11pt; line-height: 1.5; }
@media print { html, body { background: #fff; } .no-print { display: none !important; } }

.bail-page { width: 210mm; min-height: 297mm; margin: 0 auto 15mm; background: #fff; box-shadow: 0 4px 12px rgba(0,0,0,0.15); padding: 25mm 22mm; }
.bail-page:not(:last-child) { page-break-after: always; break-after: page; }
.bail-page:last-child { margin-bottom: 0; }
@media print { .bail-page { box-shadow: none; margin: 0; } }

.title-block { text-align: center; margin-bottom: 18mm; }
.title-block h1 { font-size: 20pt; font-weight: bold; margin: 0 0 4mm; letter-spacing: 1px; }
.title-block .sous-titre { font-size: 11pt; color: #444; font-style: italic; }

.parties-block { margin-bottom: 12mm; }
.partie {
    background: #f8fafc; border: 0.3mm solid #cbd5e1; border-radius: 1mm;
    padding: 4mm 5mm; margin-bottom: 4mm; font-size: 10.5pt;
}
.partie .role { text-transform: uppercase; font-weight: bold; font-size: 9.5pt; color: #444; letter-spacing: 0.8px; margin-bottom: 1mm; }
.partie .nom { font-weight: bold; font-size: 11.5pt; }
.partie .details { color: #444; }
.parties-conn { text-align: center; font-weight: bold; margin: 3mm 0; font-style: italic; }

.preambule {
    margin: 8mm 0;
    padding: 4mm 6mm;
    background: #fffbeb; border-left: 0.8mm solid #f59e0b;
    font-size: 10pt; line-height: 1.4;
}

.article {
    margin-bottom: 6mm; page-break-inside: avoid;
}
.article h2 {
    font-size: 12pt; font-weight: bold; margin: 0 0 2mm;
    border-bottom: 0.3mm solid #94a3b8; padding-bottom: 1mm;
}
.article .corps {
    text-align: justify; white-space: pre-line;
}

.signatures-block { margin-top: 18mm; page-break-inside: avoid; }
.signatures-block .ville-date { text-align: right; margin-bottom: 12mm; font-style: italic; }
.signature-row { display: flex; gap: 20mm; }
.signature-col { flex: 1; }
.signature-col .role { font-weight: bold; margin-bottom: 2mm; }
.signature-col .nom { font-size: 10pt; color: #555; margin-bottom: 12mm; }
.signature-line { border-bottom: 0.3mm solid #000; height: 16mm; margin-bottom: 2mm; }
.signature-col .legend { font-size: 9pt; color: #777; font-style: italic; }

.footer {
    position: fixed; bottom: 8mm; left: 0; right: 0;
    text-align: center; font-size: 8pt; color: #999;
}
@media print { .footer { position: fixed; } }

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
    <strong>Contrat de bail</strong> · <?php echo esc_html( $debiteur_name ); ?>
    · <?php echo esc_html( $bien['designation'] ?? '' ); ?>
    <button onclick="window.print()">Imprimer / Enregistrer en PDF</button>
    <a href="javascript:history.back()">Retour</a>
    <span class="info">Le bail doit être signé par les deux parties pour entrer en vigueur</span>
</div>

<div class="bail-page">
    <div class="title-block">
        <h1>Contrat de bail à loyer</h1>
        <div class="sous-titre">Logement d'habitation — Articles 253 ss du Code des obligations</div>
    </div>

    <div class="parties-block">
        <div class="partie">
            <div class="role">Entre, le bailleur</div>
            <div class="nom"><?php echo esc_html( $ctx['creancier_nom'] ); ?></div>
            <div class="details">
                <?php echo nl2br( esc_html( $ctx['creancier_adresse'] ) ); ?><br>
                <?php echo esc_html( $ctx['creancier_code_postal'] . ' ' . $ctx['creancier_ville'] ); ?>
            </div>
        </div>

        <div class="parties-conn">ET</div>

        <div class="partie">
            <div class="role">D'autre part, le locataire</div>
            <div class="nom"><?php echo esc_html( $debiteur_name ?: '[à compléter]' ); ?></div>
            <div class="details">
                <?php if ( ! empty( $debiteur['adresse'] ) ) : ?>
                    <?php echo nl2br( esc_html( $debiteur['adresse'] ) ); ?><br>
                    <?php echo esc_html( ( $debiteur['code_postal'] ?? '' ) . ' ' . ( $debiteur['ville'] ?? '' ) ); ?><br>
                <?php endif; ?>
                <?php if ( ! empty( $debiteur['email'] ) ) : ?>
                    Email : <?php echo esc_html( $debiteur['email'] ); ?><br>
                <?php endif; ?>
                <?php if ( ! empty( $debiteur['telephone'] ) ) : ?>
                    Tél. : <?php echo esc_html( $debiteur['telephone'] ); ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="preambule">
        Il a été convenu et arrêté ce qui suit, dans le respect des dispositions impératives du Code des obligations
        et des règles particulières applicables au bail à loyer, le présent contrat constituant l'expression complète
        de la volonté des parties.
    </div>

    <?php
    // Articles
    $catalogue = self::clauses_disponibles();
    $i = 1;
    foreach ( $clauses_actives as $slug ) {
        if ( ! isset( $catalogue[ $slug ] ) ) continue;
        $clause = $catalogue[ $slug ];
        $corps = Gerance_Lettre_Engine::appliquer_variables( $clause['texte'], $ctx );
        // Sauter les clauses entièrement vides après remplacement (utile pour Article 17 vide)
        if ( trim( $corps ) === '' ) continue;
        ?>
        <div class="article">
            <h2><?php echo esc_html( $clause['label'] ); ?></h2>
            <div class="corps"><?php echo esc_html( $corps ); ?></div>
        </div>
        <?php
        $i++;
    }
    ?>

    <div class="signatures-block">
        <div class="ville-date">
            Fait à <?php echo esc_html( $ctx['creancier_ville'] ); ?>, le <?php echo esc_html( date_i18n( 'd.m.Y' ) ); ?>, en deux exemplaires originaux.
        </div>
        <div class="signature-row">
            <div class="signature-col">
                <div class="role">Le bailleur</div>
                <div class="nom"><?php echo esc_html( $ctx['creancier_nom'] ); ?></div>
                <div class="signature-line"></div>
                <div class="legend">(signature)</div>
            </div>
            <div class="signature-col">
                <div class="role">Le locataire</div>
                <div class="nom"><?php echo esc_html( $debiteur_name ?: '[à compléter]' ); ?></div>
                <div class="signature-line"></div>
                <div class="legend">(signature)</div>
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
     * Construit le contexte de variables à partir du payload.
     */
    private static function build_context( $payload ) {
        $bail      = $payload['bail'];
        $bien      = $payload['bien'] ?? array();
        $immeuble  = $payload['immeuble'] ?? array();
        $debiteur  = $payload['debiteur'] ?? array();
        $creancier = $payload['creancier'];

        $loyer   = (float) ( $bail['loyer_mensuel_net'] ?? 0 );
        $acompte = (float) ( $bail['acompte_mensuel_charges'] ?? 0 );
        $caution = (float) ( $bail['garantie_montant'] ?? 0 );
        $mensuel = $loyer + $acompte;

        return array(
            'creancier_nom'         => $creancier['creancier_nom'] ?? '',
            'creancier_adresse'     => $creancier['creancier_adresse'] ?? '',
            'creancier_code_postal' => $creancier['creancier_code_postal'] ?? '',
            'creancier_ville'       => $creancier['creancier_ville'] ?? '',
            'creancier_iban'        => Gerance_QR_Bill::format_iban_for_display( $creancier['creancier_iban_qr'] ?? '' ),

            'immeuble_nom'          => $immeuble['nom'] ?? '',
            'immeuble_adresse'      => $immeuble['adresse'] ?? '',
            'immeuble_code_postal'  => $immeuble['code_postal'] ?? '',
            'immeuble_ville'        => $immeuble['ville'] ?? '',

            'bien_designation'      => $bien['designation'] ?? '[à compléter]',
            'bien_etage'            => $bien['etage'] ?? '—',
            'bien_n_interne'        => $bien['n_interne'] ?? '—',

            'date_entree'           => $bail['date_entree'] ? mysql2date( 'd.m.Y', $bail['date_entree'] ) : '[à compléter]',
            'duree_initiale_mois'   => $bail['duree_initiale_mois'] ?? 12,
            'preavis_mois'          => $bail['preavis_mois'] ?? 3,
            'terme_resiliation'     => $bail['terme_resiliation'] ?? '30 septembre ou 31 mars',

            'loyer_net'             => number_format( $loyer, 2, '.', "'" ),
            'acompte_charges'       => number_format( $acompte, 2, '.', "'" ),
            'mensuel_total'         => number_format( $mensuel, 2, '.', "'" ),
            'caution_montant'       => number_format( $caution, 2, '.', "'" ),
            'garantie_mois_equiv'   => $loyer > 0 ? round( $caution / $loyer, 1 ) : '—',
            'garantie_mois_brut'    => $mensuel > 0 ? round( $caution / $mensuel, 1 ) : '—',
            'garantie_banque'       => $bail['garantie_banque'] ?? '[à compléter avant signature]',
            'taux_hypothecaire_reference' => $bail['taux_hypothecaire_reference'] ?? '[à compléter]',
            'conditions_particulieres' => $bail['conditions_particulieres'] ?? '',

            'statut_animaux'        => '[autorisée / non autorisée — à compléter]',
            'conditions_animaux'    => '[à compléter si applicable]',
        );
    }
}
