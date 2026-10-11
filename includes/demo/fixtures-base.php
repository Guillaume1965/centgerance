<?php
/**
 * Jeu de données de démonstration — socle (v1.2.0).
 *
 * Immeuble fictif « Maison de la Gare » à La Chaux-de-Fonds : 6 lots,
 * 7 locataires (dont un ancien), baux, clés de répartition, fournisseurs,
 * factures imputées, poste de charge « Chauffage », exercices, encaissements
 * mensuels sur ~20 mois, mouvements de gestion, paramètres du créancier.
 *
 * Toutes les dates sont relatives à la date du jour : l'exercice courant est
 * l'année civile en cours (Y), l'exercice clos est Y-1. Le jeu reste donc
 * cohérent quelle que soit la date de réinitialisation.
 *
 * Toutes les personnes, sociétés, IBAN et références sont fictifs.
 * L'IBAN et le QR-IBAN sont les exemples officiels de la documentation SIX.
 *
 * Appelé par Gerance_Demo::reset() avec le compte courant = compte 1.
 * Retourne les identifiants créés (pour les enrichissements du plugin
 * demo-parcours via gerance_demo_after_reset).
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

function gerance_demo_fixtures_base( $compte_id ) {
    $today = current_time( 'Y-m-d' );
    $Y     = (int) substr( $today, 0, 4 );
    $M     = (int) substr( $today, 5, 2 );
    $Y1    = $Y - 1;
    $Y2    = $Y - 2;
    $ids   = array( 'compte_id' => $compte_id, 'Y' => $Y, 'today' => $today, 'biens' => array(), 'personnes' => array(), 'baux' => array(), 'fournisseurs' => array(), 'cles' => array(), 'factures' => array() );

    // ------------------------------------------------------------
    // Paramètres du compte (créancier QR-facture)
    // ------------------------------------------------------------
    Gerance_Settings::set( 'creancier_nom',         'Famille Exemple' );
    Gerance_Settings::set( 'creancier_adresse',     'Rue de la Gare 27' );
    Gerance_Settings::set( 'creancier_code_postal', '2300' );
    Gerance_Settings::set( 'creancier_ville',       'La Chaux-de-Fonds' );
    Gerance_Settings::set( 'creancier_pays',        'CH' );
    Gerance_Settings::set( 'creancier_iban',        'CH93 0076 2011 6238 5295 7' );
    Gerance_Settings::set( 'creancier_iban_qr',     'CH44 3199 9123 0008 8901 2' );
    Gerance_Settings::set( 'autorite_conciliation_defaut', "Autorité régionale de conciliation en matière de baux\nRue de la Promenade 20\n2300 La Chaux-de-Fonds" );

    // ------------------------------------------------------------
    // Immeuble
    // ------------------------------------------------------------
    $immeuble_id = Gerance_DB::insert( 'immeubles', array(
        'nom'                 => 'Maison de la Gare',
        'adresse'             => 'Rue de la Gare 27',
        'code_postal'         => '2300',
        'ville'               => 'La Chaux-de-Fonds',
        'pays'                => 'Suisse',
        'n_parcelle'          => '4712',
        'valeur_ecap'         => 2450000,
        'indice_ecap'         => '128.4',
        'n_police_ecap'       => 'ECAP-2300-4712',
        'date_construction'   => '1927',
        'surface_totale_m2'   => 620,
        'exercice_mois_debut' => 1,
        'exercice_jour_debut' => 1,
        'frais_gestion_taux'  => 1.50,
        'proprietaires'       => 'Famille Exemple (propriété par étages : Anne et Jean Exemple)',
        'notes'               => "Immeuble de démonstration : toutes les données sont fictives.\nChauffage central au mazout, 6 lots, arcade commerciale au rez.",
        'visible'             => 1,
    ) );
    $ids['immeuble_id'] = $immeuble_id;

    Gerance_DB::replace_exercices_immeuble( $immeuble_id, array(
        array( 'date_debut' => "$Y2-01-01", 'date_fin' => "$Y2-12-31", 'libelle' => "Exercice $Y2" ),
        array( 'date_debut' => "$Y1-01-01", 'date_fin' => "$Y1-12-31", 'libelle' => "Exercice $Y1" ),
        array( 'date_debut' => "$Y-01-01",  'date_fin' => "$Y-12-31",  'libelle' => "Exercice $Y" ),
    ) );

    // ------------------------------------------------------------
    // Lots
    // ------------------------------------------------------------
    $biens_def = array(
        'arcade' => array( 'n_interne' => '01', 'designation' => 'Arcade commerciale (rez)',         'type' => 'commercial', 'etage' => 'Rez',  'surface_m2' => 85, 'nb_pieces' => null ),
        'a1o'    => array( 'n_interne' => '02', 'designation' => 'Appartement 3,5 pièces — 1er ouest', 'type' => 'logement',   'etage' => '1er',  'surface_m2' => 78, 'nb_pieces' => 3.5 ),
        'a1e'    => array( 'n_interne' => '03', 'designation' => 'Appartement 4,5 pièces — 1er est',   'type' => 'logement',   'etage' => '1er',  'surface_m2' => 95, 'nb_pieces' => 4.5 ),
        'a2o'    => array( 'n_interne' => '04', 'designation' => 'Appartement 3,5 pièces — 2e ouest',  'type' => 'logement',   'etage' => '2e',   'surface_m2' => 78, 'nb_pieces' => 3.5 ),
        'a2e'    => array( 'n_interne' => '05', 'designation' => 'Appartement 4,5 pièces — 2e est',    'type' => 'logement',   'etage' => '2e',   'surface_m2' => 95, 'nb_pieces' => 4.5 ),
        'studio' => array( 'n_interne' => '06', 'designation' => 'Studio sous les combles',           'type' => 'logement',   'etage' => '3e',   'surface_m2' => 42, 'nb_pieces' => 1.5 ),
    );
    foreach ( $biens_def as $k => $b ) {
        $b['immeuble_id'] = $immeuble_id;
        $ids['biens'][ $k ] = Gerance_DB::insert( 'biens', $b );
    }
    $B = $ids['biens'];

    // ------------------------------------------------------------
    // Clés de répartition
    // ------------------------------------------------------------
    $surf_tot = array_sum( array_column( $biens_def, 'surface_m2' ) );
    $cle_surf = Gerance_DB::insert( 'cles_repartition', array(
        'immeuble_id' => $immeuble_id, 'nom' => 'Surfaces (m²)', 'code' => 'SURF',
        'description' => 'Répartition au prorata des surfaces louées (chauffage, eau chaude, entretien).',
        'date_effet'  => "$Y2-01-01",
    ) );
    $lignes = array();
    foreach ( $biens_def as $k => $b ) {
        $lignes[ $B[ $k ] ] = round( $b['surface_m2'] * 100 / $surf_tot, 4 );
    }
    // Ajuster l'arrondi pour totaliser 100 %
    $diff = round( 100 - array_sum( $lignes ), 4 );
    $lignes[ $B['a1e'] ] = round( $lignes[ $B['a1e'] ] + $diff, 4 );
    Gerance_DB::replace_lignes_cle( $cle_surf, $lignes );

    $cle_egal = Gerance_DB::insert( 'cles_repartition', array(
        'immeuble_id' => $immeuble_id, 'nom' => 'Parts égales', 'code' => 'EGAL',
        'description' => 'Un sixième par lot (électricité des communs, conciergerie, déneigement).',
        'date_effet'  => "$Y2-01-01",
    ) );
    $lignes = array();
    foreach ( $B as $k => $id ) $lignes[ $id ] = 16.6667;
    $lignes[ $B['arcade'] ] = 16.6665;
    Gerance_DB::replace_lignes_cle( $cle_egal, $lignes );
    $ids['cles'] = array( 'surf' => $cle_surf, 'egal' => $cle_egal );

    // ------------------------------------------------------------
    // Personnes
    // ------------------------------------------------------------
    $pers_def = array(
        'boulangerie' => array( 'nom' => 'Boulangerie Au Bon Pain Sàrl', 'prenom' => '', 'adresse' => 'Rue de la Gare 27', 'telephone' => '032 968 00 11', 'email' => 'contact@aubonpain.example', 'role' => 'locataire', 'notes' => 'Contact : Mme Sophie Perret, gérante.' ),
        'rossi'       => array( 'nom' => 'Rossi', 'prenom' => 'Marco', 'adresse' => 'Rue de la Gare 27', 'telephone' => '079 555 01 02', 'email' => 'marco.rossi@example.ch', 'date_naissance' => '1984-06-12', 'role' => 'locataire' ),
        'dasilva'     => array( 'nom' => 'Da Silva', 'prenom' => 'Ana', 'adresse' => 'Rue de la Gare 27', 'telephone' => '078 555 03 04', 'email' => 'ana.dasilva@example.ch', 'date_naissance' => '1979-11-03', 'role' => 'locataire' ),
        'muller'      => array( 'nom' => 'Müller', 'prenom' => 'Thomas', 'adresse' => 'Rue de la Gare 27', 'telephone' => '076 555 05 06', 'email' => 'thomas.mueller@example.ch', 'date_naissance' => '1991-02-27', 'role' => 'locataire', 'notes' => 'Paiements souvent en retard depuis le printemps.' ),
        'nguyen'      => array( 'nom' => 'Nguyen', 'prenom' => 'Linh', 'adresse' => 'Rue de la Gare 27', 'telephone' => '077 555 07 08', 'email' => 'linh.nguyen@example.ch', 'date_naissance' => '1995-09-18', 'role' => 'locataire' ),
        'bernasconi'  => array( 'nom' => 'Bernasconi', 'prenom' => 'Luca', 'adresse' => 'Rue de la Gare 27', 'telephone' => '079 555 09 10', 'email' => 'luca.bernasconi@example.ch', 'date_naissance' => '2001-04-05', 'role' => 'locataire' ),
        'favre'       => array( 'nom' => 'Favre', 'prenom' => 'Pierre', 'adresse' => 'Chemin des Tilleuls 4', 'code_postal' => '2400', 'ville' => 'Le Locle', 'telephone' => '032 555 11 12', 'email' => 'pierre.favre@example.ch', 'date_naissance' => '1962-08-21', 'role' => 'ancien_locataire', 'notes' => 'Parti au 30 avril ' . $Y . ' (départ à la retraite au Locle).' ),
    );
    foreach ( $pers_def as $k => $p ) {
        $p = array_merge( array( 'code_postal' => '2300', 'ville' => 'La Chaux-de-Fonds', 'pays' => 'Suisse' ), $p );
        $ids['personnes'][ $k ] = Gerance_DB::insert( 'personnes', $p );
    }
    $P = $ids['personnes'];

    // ------------------------------------------------------------
    // Baux
    // ------------------------------------------------------------
    $bail_common = array(
        'solde_report_provision' => 0, 'indexation_ispc' => 0, 'statut' => 'actif',
        'duree_initiale_mois' => 12, 'renouvellement_tacite' => 1, 'preavis_mois' => 3,
        'terme_resiliation' => '31 mars, 30 juin, 30 septembre', 'taux_hypothecaire_reference' => 1.50,
        'garantie_banque' => 'Banque Cantonale Neuchâteloise — compte de garantie de loyer',
    );
    $baux_def = array(
        'boulangerie' => array( 'bien' => 'arcade', 'date_entree' => "$Y2-04-01", 'loyer' => 1850, 'acompte' => 250, 'garantie' => 5550, 'preavis_mois' => 6, 'duree_initiale_mois' => 60, 'terme_resiliation' => '31 mars', 'conditions_particulieres' => "Usage : boulangerie-pâtisserie avec tea-room.\nHoraires d'ouverture : 6 h – 19 h. Enseigne autorisée en façade." ),
        'rossi'       => array( 'bien' => 'a1o',    'date_entree' => ( $Y - 4 ) . '-10-01', 'loyer' => 1250, 'acompte' => 180, 'garantie' => 3750 ),
        'dasilva'     => array( 'bien' => 'a1e',    'date_entree' => ( $Y - 3 ) . '-07-01', 'loyer' => 1480, 'acompte' => 220, 'garantie' => 4440 ),
        'muller'      => array( 'bien' => 'a2o',    'date_entree' => "$Y2-02-01", 'loyer' => 1230, 'acompte' => 180, 'garantie' => 3690 ),
        'favre'       => array( 'bien' => 'a2e',    'date_entree' => ( $Y - 9 ) . '-04-01', 'date_sortie' => "$Y-04-30", 'loyer' => 1450, 'acompte' => 200, 'garantie' => 4350, 'statut' => 'resilie' ),
        'nguyen'      => array( 'bien' => 'a2e',    'date_entree' => "$Y-05-01", 'loyer' => 1520, 'acompte' => 220, 'garantie' => 4560 ),
        'bernasconi'  => array( 'bien' => 'studio', 'date_entree' => "$Y1-09-01", 'loyer' => 850, 'acompte' => 120, 'garantie' => 2550 ),
    );
    foreach ( $baux_def as $k => $d ) {
        $row = array_merge( $bail_common, array(
            'bien_id'                 => $B[ $d['bien'] ],
            'personne_id'             => $P[ $k ],
            'date_entree'             => $d['date_entree'],
            'date_sortie'             => $d['date_sortie'] ?? null,
            'loyer_mensuel_net'       => $d['loyer'],
            'acompte_mensuel_charges' => $d['acompte'],
            'garantie_montant'        => $d['garantie'],
        ) );
        foreach ( array( 'statut', 'preavis_mois', 'duree_initiale_mois', 'terme_resiliation', 'conditions_particulieres' ) as $f ) {
            if ( isset( $d[ $f ] ) ) $row[ $f ] = $d[ $f ];
        }
        $ids['baux'][ $k ] = Gerance_DB::insert( 'baux', $row );
    }
    $L = $ids['baux'];

    // Avenant : hausse de loyer Rossi au 1er avril Y-1 (1'200 → 1'250)
    Gerance_DB::insert( 'baux_avenants', array(
        'bail_id' => $L['rossi'], 'date_avenant' => "$Y1-04-01", 'nature' => 'hausse_loyer',
        'nouveau_loyer' => 1250, 'nouvel_acompte' => 180,
        'motif' => 'Hausse de loyer notifiée sur formule officielle le 15 décembre ' . $Y2 . ' (rénovation de la cuisine).',
    ) );

    // ------------------------------------------------------------
    // Fournisseurs
    // ------------------------------------------------------------
    $four_def = array(
        'elec'      => array( 'raison_sociale' => "Énergies de l'Arc SA",              'type' => 'electricite', 'adresse' => 'Rue du Progrès 12', 'code_postal' => '2300', 'ville' => 'La Chaux-de-Fonds', 'telephone' => '032 555 20 20', 'email' => 'clients@energies-arc.example', 'iban' => 'CH15 0900 0000 1234 5678 9', 'n_client' => '400 123 456' ),
        'eau'       => array( 'raison_sociale' => 'Commune de La Chaux-de-Fonds — Service des eaux', 'type' => 'eau', 'adresse' => 'Rue du Rocher 1', 'code_postal' => '2300', 'ville' => 'La Chaux-de-Fonds', 'n_client' => 'EAU-4712' ),
        'chauffage' => array( 'raison_sociale' => 'Chauffage & Sanitaires Dubois SA',   'type' => 'chauffage',   'adresse' => 'Rue des Entrepôts 8', 'code_postal' => '2300', 'ville' => 'La Chaux-de-Fonds', 'telephone' => '032 555 30 30', 'email' => 'info@dubois-chauffage.example', 'iban' => 'CH21 0483 5012 3456 7800 0' ),
        'mazout'    => array( 'raison_sociale' => 'Combustibles du Jura Sàrl',          'type' => 'chauffage',   'adresse' => 'Route de Biaufond 3', 'code_postal' => '2300', 'ville' => 'La Chaux-de-Fonds', 'telephone' => '032 555 31 31' ),
        'nettoyage' => array( 'raison_sociale' => 'Propre-Net Nettoyages Sàrl',         'type' => 'entretien',   'adresse' => 'Rue Numa-Droz 55', 'code_postal' => '2300', 'ville' => 'La Chaux-de-Fonds', 'telephone' => '079 555 40 40', 'email' => 'contact@propre-net.example' ),
        'jardin'    => array( 'raison_sociale' => 'Jardins & Neige Sàrl',               'type' => 'entretien',   'adresse' => 'Chemin des Monts 9', 'code_postal' => '2300', 'ville' => 'La Chaux-de-Fonds', 'telephone' => '079 555 41 41' ),
        'assurance' => array( 'raison_sociale' => 'Assurances du Doubs SA',             'type' => 'assurance',   'adresse' => 'Avenue Léopold-Robert 60', 'code_postal' => '2300', 'ville' => 'La Chaux-de-Fonds', 'telephone' => '032 555 50 50', 'email' => 'sinistres@assurances-doubs.example', 'n_client' => 'POL-77-4412' ),
        'menuiserie'=> array( 'raison_sociale' => 'Menuiserie Jaquet & Fils',           'type' => 'travaux',     'adresse' => 'Rue de la Serre 102', 'code_postal' => '2300', 'ville' => 'La Chaux-de-Fonds', 'telephone' => '032 555 60 60' ),
        'commune'   => array( 'raison_sociale' => 'Ville de La Chaux-de-Fonds — Taxes', 'type' => 'taxes',       'adresse' => 'Rue de la Serre 23', 'code_postal' => '2300', 'ville' => 'La Chaux-de-Fonds' ),
        'ramonage'  => array( 'raison_sociale' => 'Ramonage Vuille',                    'type' => 'chauffage',   'adresse' => 'Rue du Nord 170', 'code_postal' => '2300', 'ville' => 'La Chaux-de-Fonds', 'telephone' => '079 555 70 70' ),
    );
    foreach ( $four_def as $k => $f ) {
        $f['pays'] = 'Suisse';
        $ids['fournisseurs'][ $k ] = Gerance_DB::insert( 'fournisseurs', $f );
    }
    $F = $ids['fournisseurs'];

    // ------------------------------------------------------------
    // Factures (Y-1 complet + Y jusqu'à aujourd'hui)
    // ------------------------------------------------------------
    $n_fact = 0;
    $facture = function ( $four, $date, $ttc, $cat, $imputs, $extra = array() ) use ( &$ids, &$n_fact, $F, $immeuble_id, $today ) {
        if ( $date > $today ) return 0;
        $paid = ( strtotime( $date ) < strtotime( $today ) - 25 * 86400 );
        $row  = array_merge( array(
            'fournisseur_id' => $F[ $four ],
            'immeuble_id'    => $immeuble_id,
            'date_facture'   => $date,
            'date_echeance'  => date( 'Y-m-d', strtotime( $date . ' +30 days' ) ),
            'date_paiement'  => $paid ? date( 'Y-m-d', strtotime( $date . ' +' . ( 12 + ( crc32( $date ) % 15 ) ) . ' days' ) ) : null,
            'montant_ttc'    => $ttc,
            'categorie'      => $cat,
            'statut'         => $paid ? 'payee' : 'en_attente',
        ), $extra );
        $id = Gerance_DB::insert( 'factures', $row );
        if ( ! $id ) return 0;
        foreach ( $imputs as &$im ) {
            $im['montant_calcule'] = round( $ttc * $im['pourcentage'] / 100, 2 );
        }
        unset( $im );
        Gerance_DB::replace_imputations_facture( $id, $imputs );
        $ids['factures'][] = $id;
        $n_fact++;
        return $id;
    };
    $cs = $ids['cles']['surf'];
    $ce = $ids['cles']['egal'];

    for ( $y = $Y1; $y <= $Y; $y++ ) {
        // Électricité des communs — trimestrielle, flux, récupérable (parts égales)
        foreach ( array( 1 => array( '01-01', '03-31', 412.60 ), 2 => array( '04-01', '06-30', 298.15 ), 3 => array( '07-01', '09-30', 251.40 ), 4 => array( '10-01', '12-31', 437.90 ) ) as $q => $d ) {
            $date = date( 'Y-m-d', strtotime( "$y-{$d[1]} +12 days" ) );
            $facture( 'elec', $date, $d[2] + ( $y === $Y ? 11.35 : 0 ), 'electricite', array(
                array( 'libelle' => 'Électricité communs (cage d\'escalier, buanderie, chaufferie)', 'pourcentage' => 100, 'recuperable' => 1, 'cle_repartition_id' => $ce, 'periode_debut' => "$y-{$d[0]}", 'periode_fin' => "$y-{$d[1]}" ),
            ), array( 'n_facture' => "EA-$y-" . ( 1000 + $q * 37 ) ) );
        }
        // Eau — semestrielle, flux, récupérable (surfaces)
        foreach ( array( array( '01-01', '06-30', 1864.30 ), array( '07-01', '12-31', 1791.75 ) ) as $i => $d ) {
            $date = date( 'Y-m-d', strtotime( "$y-{$d[1]} +20 days" ) );
            $facture( 'eau', $date, $d[2], 'eau', array(
                array( 'libelle' => 'Eau et épuration', 'pourcentage' => 100, 'recuperable' => 1, 'cle_repartition_id' => $cs, 'periode_debut' => "$y-{$d[0]}", 'periode_fin' => "$y-{$d[1]}" ),
            ), array( 'n_facture' => "EAU-$y-" . ( $i + 1 ) ) );
        }
        // Nettoyage des communs — mensuel, récupérable (parts égales)
        for ( $m = 1; $m <= 12; $m++ ) {
            $date = sprintf( '%d-%02d-28', $y, $m );
            $facture( 'nettoyage', $date, 290.00, 'entretien', array(
                array( 'libelle' => 'Nettoyage cage d\'escalier et communs', 'pourcentage' => 100, 'recuperable' => 1, 'cle_repartition_id' => $ce ),
            ), array( 'n_facture' => sprintf( 'PN-%d-%02d', $y, $m ) ) );
        }
        // Déneigement — hiver, récupérable
        $facture( 'jardin', "$y-03-15", 680.00, 'entretien', array(
            array( 'libelle' => 'Déneigement et salage (déc.–mars)', 'pourcentage' => 100, 'recuperable' => 1, 'cle_repartition_id' => $ce ),
        ), array( 'n_facture' => "JN-$y-07" ) );
        // Entretien jardin — non récupérable partiellement (50 % récupérable)
        $facture( 'jardin', "$y-06-10", 540.00, 'entretien', array(
            array( 'libelle' => 'Entretien des extérieurs (tonte, taille)', 'pourcentage' => 100, 'recuperable' => 1, 'cle_repartition_id' => $ce ),
        ), array( 'n_facture' => "JN-$y-19" ) );
        // Assurance bâtiment — annuelle, NON récupérable ; RC immeuble 100 % non récupérable
        $facture( 'assurance', "$y-01-08", 3120.00, 'assurance', array(
            array( 'libelle' => 'Assurance bâtiment (incendie, dégâts d\'eau)', 'pourcentage' => 82, 'recuperable' => 0 ),
            array( 'libelle' => 'Responsabilité civile immeuble', 'pourcentage' => 18, 'recuperable' => 0 ),
        ), array( 'n_facture' => "POL-77-4412/$y" ) );
        // Taxes communales — non récupérable (impôt foncier) + récupérable (déchets)
        $facture( 'commune', "$y-02-20", 2260.00, 'taxes', array(
            array( 'libelle' => 'Impôt foncier', 'pourcentage' => 75, 'recuperable' => 0 ),
            array( 'libelle' => 'Taxe de base déchets', 'pourcentage' => 25, 'recuperable' => 1, 'cle_repartition_id' => $ce ),
        ), array( 'n_facture' => "TX-$y-4712" ) );
    }
    // Travaux ponctuels (non récupérables)
    $facture( 'menuiserie', "$Y1-05-14", 2890.00, 'travaux', array(
        array( 'libelle' => 'Remplacement porte palière app. 04', 'pourcentage' => 100, 'recuperable' => 0 ),
    ), array( 'n_facture' => "MJ-$Y1-233", 'bien_id' => $B['a2o'] ) );
    $facture( 'chauffage', "$Y-03-18", 1240.00, 'travaux', array(
        array( 'libelle' => 'Réparation fuite colonne montante 1er est (sinistre)', 'pourcentage' => 100, 'recuperable' => 0 ),
    ), array( 'n_facture' => "DUB-$Y-0417", 'bien_id' => $B['a1e'], 'notes' => 'Refacturé à l\'assurance (sinistre dégât d\'eau).' ) );
    $facture( 'menuiserie', "$Y-05-06", 1560.00, 'amelioration', array(
        array( 'libelle' => 'Rafraîchissement app. 05 avant relocation (peinture, parquet)', 'pourcentage' => 100, 'recuperable' => 0 ),
    ), array( 'n_facture' => "MJ-$Y-118", 'bien_id' => $B['a2e'] ) );
    $ids['n_factures'] = $n_fact;

    // ------------------------------------------------------------
    // Poste de charge « Chauffage » (facture équivalente) — Y-1 clos, Y en cours
    // ------------------------------------------------------------
    foreach ( array( $Y1 => 1.0, $Y => 0.55 ) as $y => $coef ) {
        $poste_id = Gerance_DB::insert( 'postes_charges', array(
            'immeuble_id' => $immeuble_id, 'nom' => "Chauffage et eau chaude $y", 'code' => "CHF-$y",
            'date_charge' => "$y-12-31", 'cle_repartition_id' => $cs, 'ordre' => 1,
            'description' => 'Combustible, ramonage, entretien du brûleur, électricité de la chaufferie et frais administratifs (art. 257b CO / OBLF art. 5).',
        ) );
        $lignes = array(
            array( 'libelle' => 'Mazout — livraison de janvier (4\'800 l)',   'reference' => "CJ-$y-0112", 'montant' => 4512.00 ),
            array( 'libelle' => 'Mazout — livraison de septembre (5\'200 l)', 'reference' => "CJ-$y-0931", 'montant' => 4784.00 ),
            array( 'libelle' => 'Ramonage et contrôle des fumées',           'reference' => "RV-$y-58",   'montant' => 245.00 ),
            array( 'libelle' => 'Service annuel du brûleur',                 'reference' => "DUB-$y-1182", 'montant' => 486.00 ),
            array( 'libelle' => 'Électricité chaufferie (pompe, brûleur)',   'reference' => 'compteur séparé', 'montant' => 312.40 ),
            array( 'libelle' => 'Frais administratifs 3 %',                  'reference' => '',            'montant' => 310.18 ),
        );
        if ( $coef < 1 ) {
            $lignes = array_slice( $lignes, 0, 1 );
            $lignes[0]['montant'] = 4720.00;
            $lignes[] = array( 'libelle' => 'Ramonage (printemps)', 'reference' => "RV-$y-21", 'montant' => 245.00 );
        }
        Gerance_DB::replace_lignes_poste( $poste_id, $lignes );
        $ids['postes'][ $y ] = $poste_id;
    }

    // ------------------------------------------------------------
    // Encaissements mensuels (depuis janvier Y-1)
    // ------------------------------------------------------------
    $n_enc = 0;
    $cur_month = sprintf( '%d-%02d', $Y, $M );
    foreach ( $baux_def as $k => $d ) {
        $start = max( $d['date_entree'], "$Y1-01-01" );
        $end   = isset( $d['date_sortie'] ) ? $d['date_sortie'] : $today;
        $ym    = substr( $start, 0, 7 );
        while ( $ym <= substr( $end, 0, 7 ) && $ym <= $cur_month ) {
            list( $yy, $mm ) = array_map( 'intval', explode( '-', $ym ) );
            $jour = 1 + ( crc32( $k . $ym ) % 4 );
            // Scénarios : Müller ne paie pas le mois courant (retard) et a
            // payé juin avec 3 semaines de retard ; le mois courant n'est
            // encaissé que si l'on est après le 5.
            $skip = false;
            if ( $k === 'muller' && $ym === $cur_month ) $skip = true;
            if ( $ym === $cur_month && (int) substr( $today, 8, 2 ) < 5 ) $skip = true;
            if ( ! $skip ) {
                $date = sprintf( '%d-%02d-%02d', $yy, $mm, $jour );
                if ( $k === 'muller' && $ym === "$Y-06" ) $date = "$Y-06-24";
                if ( $k === 'muller' && $ym === "$Y-07" ) $date = "$Y-07-19";
                $libelle = ( $k === 'boulangerie' ? 'AU BON PAIN SARL' : mb_strtoupper( $pers_def[ $k ]['prenom'] . ' ' . $pers_def[ $k ]['nom'] ) ) . ' LOYER ' . sprintf( '%02d.%d', $mm, $yy );
                Gerance_DB::insert( 'encaissements', array(
                    'bail_id'            => $L[ $k ],
                    'date_ecriture'      => $date,
                    'date_valeur_banque' => $date,
                    'mois_concerne'      => $ym,
                    'montant_loyer'      => $d['loyer'],
                    'montant_acompte'    => $d['acompte'],
                    'montant_autres'     => 0,
                    'mode'               => $k === 'bernasconi' ? 'lsv' : 'virement',
                    'reference_bancaire' => 'RF' . substr( md5( $k . $ym ), 0, 10 ),
                    'libelle'            => $libelle,
                    'statut'             => 'valide',
                ) );
                $n_enc++;
            }
            $ym = date( 'Y-m', strtotime( $ym . '-01 +1 month' ) );
        }
    }
    $ids['n_encaissements'] = $n_enc;

    // ------------------------------------------------------------
    // Mouvements de gestion
    // ------------------------------------------------------------
    $mouv = array(
        array( "$Y1-03-31", 'prelevement', 'Prélèvement propriétaires — 1er trimestre', 9000.00 ),
        array( "$Y1-06-30", 'prelevement', 'Prélèvement propriétaires — 2e trimestre', 9000.00 ),
        array( "$Y1-09-30", 'prelevement', 'Prélèvement propriétaires — 3e trimestre', 9000.00 ),
        array( "$Y1-12-31", 'prelevement', 'Prélèvement propriétaires — 4e trimestre', 9000.00 ),
        array( "$Y1-11-05", 'produit',     'Location salle de réunion (arcade) — événement communal', 350.00 ),
        array( "$Y-01-15",  'charge',      'Frais bancaires — tenue de compte ' . $Y1, 96.00 ),
        array( "$Y-03-31",  'prelevement', 'Prélèvement propriétaires — 1er trimestre', 9500.00 ),
        array( "$Y-04-22",  'produit',     'Remboursement assurance — sinistre dégât d\'eau (acompte)', 3000.00 ),
        array( "$Y-06-30",  'prelevement', 'Prélèvement propriétaires — 2e trimestre', 9500.00 ),
        array( "$Y-05-02",  'produit',     'Restitution garantie Favre — retenue pour nettoyage', 180.00 ),
    );
    foreach ( $mouv as $m ) {
        if ( $m[0] > $today ) continue;
        Gerance_DB::insert( 'mouvements', array(
            'immeuble_id' => $immeuble_id, 'date_ecriture' => $m[0], 'type' => $m[1], 'libelle' => $m[2],
            'montant' => $m[3], 'mode' => 'virement', 'statut' => 'valide',
        ) );
    }

    // ------------------------------------------------------------
    // Assurances (référentiel)
    // ------------------------------------------------------------
    $ids['assurance_id'] = Gerance_DB::insert( 'assurances', array(
        'immeuble_id' => $immeuble_id, 'type' => 'batiment', 'compagnie' => 'Assurances du Doubs SA',
        'n_police' => 'POL-77-4412', 'periode_debut' => "$Y2-01-01", 'periode_fin' => ( $Y + 2 ) . '-12-31',
        'prime_annuelle' => 3120.00, 'valeur_assuree' => 2450000, 'echeance_renouvellement' => '31 décembre', 'statut' => 'actif',
        'notes' => 'Bâtiment + RC immeuble. Franchise dégâts d\'eau : CHF 500.',
    ) );

    return $ids;
}
