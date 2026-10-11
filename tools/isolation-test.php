<?php
/**
 * Test d'isolation entre comptes — 100gérance ≥ 1.1.0.
 *
 * Usage : wp eval-file wp-content/plugins/centgerance/tools/isolation-test.php
 *        (sur une base de TEST : crée deux comptes, deux utilisateurs et
 *         des données, puis les supprime).
 *
 * Scénario : le compte A crée des données ; le compte B tente de les lire,
 * les modifier, les supprimer par leurs identifiants. Toute fuite = échec.
 * Code de sortie 1 en cas d'échec.
 */

if ( ! defined( 'ABSPATH' ) ) {
    echo "À lancer via WP-CLI : wp eval-file …/tools/isolation-test.php\n";
    exit( 1 );
}

$GLOBALS['iso_fails'] = 0;
$GLOBALS['iso_n'] = 0;
function iso_assert( $cond, $label ) {
    $GLOBALS['iso_n']++;
    if ( $cond ) {
        echo "  ok   $label\n";
    } else {
        $GLOBALS['iso_fails']++;
        echo "  FAIL $label\n";
    }
}
function iso_as( $user_id ) {
    wp_set_current_user( $user_id );
    Gerance_Tenant::reset();
    Gerance_Settings::flush_cache();
}

echo "== Préparation ==\n";
$ua = wp_insert_user( array( 'user_login' => 'iso_a_' . wp_rand( 1000, 9999 ), 'user_pass' => wp_generate_password(), 'role' => 'subscriber' ) );
$ub = wp_insert_user( array( 'user_login' => 'iso_b_' . wp_rand( 1000, 9999 ), 'user_pass' => wp_generate_password(), 'role' => 'subscriber' ) );
$ca = Gerance_Tenant::create( 'Compte A', $ua );
$cb = Gerance_Tenant::create( 'Compte B', $ub );
echo "  comptes A=$ca B=$cb, users A=$ua B=$ub\n";

// ---- A crée ses données ----
iso_as( $ua );
iso_assert( Gerance_Tenant::id() === $ca, 'A est dans le compte A' );
iso_assert( Gerance_Auth::is_authorized(), 'A est autorisé (membre)' );
Gerance_Installer::seed_lettres_modeles( $ca );
Gerance_Settings::set( 'creancier_nom', 'Créancier A' );
Gerance_Settings::set( 'creancier_iban_qr', 'CH4431999123000889012' );

$im = Gerance_DB::insert( 'immeubles', array( 'nom' => 'Immeuble A', 'adresse' => 'Rue A 1', 'code_postal' => '2300', 'ville' => 'LCDF' ) );
$bi = Gerance_DB::insert( 'biens', array( 'immeuble_id' => $im, 'n_interne' => 'A1', 'designation' => 'Appartement A' ) );
$pe = Gerance_DB::insert( 'personnes', array( 'nom' => 'LocataireA', 'prenom' => 'Anna' ) );
$fo = Gerance_DB::insert( 'fournisseurs', array( 'raison_sociale' => 'FournisseurA' ) );
$ba = Gerance_DB::insert( 'baux', array( 'bien_id' => $bi, 'personne_id' => $pe, 'date_entree' => '2025-01-01', 'loyer_mensuel_net' => 1000, 'acompte_mensuel_charges' => 100 ) );
$en = Gerance_DB::insert( 'encaissements', array( 'bail_id' => $ba, 'date_ecriture' => '2026-01-05', 'mois_concerne' => '2026-01', 'montant_loyer' => 1000, 'montant_acompte' => 100 ) );
$fa = Gerance_DB::insert( 'factures', array( 'fournisseur_id' => $fo, 'immeuble_id' => $im, 'date_facture' => '2026-01-15', 'montant_ttc' => 400, 'statut' => 'payee' ) );
Gerance_DB::replace_imputations_facture( $fa, array( array( 'libelle' => 'Gaz', 'pourcentage' => 100, 'recuperable' => 1, 'montant_calcule' => 400 ) ) );
$cl = Gerance_DB::insert( 'cles_repartition', array( 'immeuble_id' => $im, 'nom' => 'Clé A', 'code' => 'A' ) );
Gerance_DB::replace_lignes_cle( $cl, array( $bi => 100 ) );
$po = Gerance_DB::insert( 'postes_charges', array( 'immeuble_id' => $im, 'nom' => 'Chauffage', 'date_charge' => '2026-03-01', 'cle_repartition_id' => $cl ) );
Gerance_DB::replace_lignes_poste( $po, array( array( 'libelle' => 'Mazout', 'montant' => 300 ) ) );
$de = Gerance_DB::insert( 'decomptes', array( 'immeuble_id' => $im, 'date_debut' => '2026-01-01', 'date_fin' => '2026-12-31' ) );
Gerance_DB::replace_lignes_decompte( $de, array( array( 'bien_id' => $bi, 'bail_id' => $ba, 'solde' => 12.5 ) ) );
$si = Gerance_DB::insert( 'sinistres', array( 'reference_interne' => 'SIN-ISO-01', 'titre' => 'Sinistre A' ) );
$lm = Gerance_DB::insert( 'lettres_modeles', array( 'slug' => 'perso-a', 'titre' => 'Lettre A', 'corps' => 'x' ) );
$mv = Gerance_DB::insert( 'mouvements', array( 'immeuble_id' => $im, 'date_ecriture' => '2026-02-01', 'type' => 'produit', 'montant' => 50 ) );
$ex = Gerance_DB::replace_exercices_immeuble( $im, array( array( 'date_debut' => '2026-01-01', 'date_fin' => '2026-12-31' ) ) );

iso_assert( $im && $bi && $pe && $ba && $en && $fa && $cl && $po && $de && $si && $lm && $mv, 'A a créé ses données' );
$rowA = Gerance_DB::get_row( 'immeubles', $im );
iso_assert( $rowA && (int) $rowA['compte_id'] === $ca, 'compte_id imposé à la création' );
iso_assert( count( Gerance_DB::get_baux_enrichis() ) === 1, 'A voit son bail' );
iso_assert( Gerance_Settings::get( 'creancier_nom' ) === 'Créancier A', 'A lit son créancier' );
$ce_a = Gerance_DB::compte_exploitation( $im, '2026-01-01', '2026-12-31' );
iso_assert( (float) $ce_a['recettes_loyers'] === 1000.0 && (float) $ce_a['charges_recuperables'] === 400.0, 'A : compte d\'exploitation correct' );

// ---- B tente d'accéder ----
echo "== Compte B contre les données de A ==\n";
iso_as( $ub );
iso_assert( Gerance_Tenant::id() === $cb, 'B est dans le compte B' );

$tables = array(
    'immeubles' => $im, 'biens' => $bi, 'personnes' => $pe, 'fournisseurs' => $fo, 'baux' => $ba,
    'encaissements' => $en, 'factures' => $fa, 'cles_repartition' => $cl, 'postes_charges' => $po,
    'decomptes' => $de, 'sinistres' => $si, 'lettres_modeles' => $lm, 'mouvements' => $mv,
);
foreach ( $tables as $t => $id ) {
    iso_assert( Gerance_DB::get_row( $t, $id ) === null, "get_row($t, $id) → null" );
    iso_assert( Gerance_DB::count( $t ) === 0, "count($t) = 0" );
    iso_assert( count( Gerance_DB::get_rows( $t ) ) === 0, "get_rows($t) vide" );
    iso_assert( Gerance_DB::update( $t, $id, array( 'cree_le' => '2000-01-01 00:00:00' ) ) === 0, "update($t, $id) sans effet" );
}
iso_assert( Gerance_DB::get_bail_enrichi( $ba ) === null, 'get_bail_enrichi → null' );
iso_assert( count( Gerance_DB::get_baux_enrichis() ) === 0, 'get_baux_enrichis vide' );
iso_assert( count( Gerance_DB::get_encaissements_enrichis() ) === 0, 'get_encaissements_enrichis vide' );
iso_assert( count( Gerance_DB::get_encaissements_bail( $ba ) ) === 0, 'get_encaissements_bail vide' );
iso_assert( Gerance_DB::get_facture_enrichie( $fa ) === null, 'get_facture_enrichie → null' );
iso_assert( count( Gerance_DB::get_factures_enrichies() ) === 0, 'get_factures_enrichies vide' );
iso_assert( count( Gerance_DB::get_imputations_facture( $fa ) ) === 0, 'get_imputations_facture vide' );
iso_assert( Gerance_DB::somme_imputations( $fa ) === 0.0, 'somme_imputations = 0' );
iso_assert( count( Gerance_DB::get_lignes_cle( $cl ) ) === 0, 'get_lignes_cle vide' );
iso_assert( Gerance_DB::somme_cle_repartition( $cl ) === 0.0, 'somme_cle_repartition = 0' );
iso_assert( count( Gerance_DB::get_lignes_poste( $po ) ) === 0, 'get_lignes_poste vide' );
iso_assert( Gerance_DB::somme_lignes_poste( $po ) === 0.0, 'somme_lignes_poste = 0' );
iso_assert( count( Gerance_DB::get_postes_charges_periode( $im, '2026-01-01', '2026-12-31' ) ) === 0, 'get_postes_charges_periode vide' );
iso_assert( Gerance_DB::get_decompte_enrichi( $de ) === null, 'get_decompte_enrichi → null' );
iso_assert( count( Gerance_DB::get_decomptes_enrichis() ) === 0, 'get_decomptes_enrichis vide' );
iso_assert( count( Gerance_DB::get_lignes_decompte( $de ) ) === 0, 'get_lignes_decompte vide' );
iso_assert( Gerance_DB::get_ligne_decompte( $de, $ba ) === null, 'get_ligne_decompte → null' );
iso_assert( count( Gerance_DB::get_decomptes_applicables_pour_bail( $ba ) ) === 0, 'get_decomptes_applicables_pour_bail vide' );
iso_assert( count( Gerance_DB::get_factures_recuperables_periode( $im, '2026-01-01', '2026-12-31' ) ) === 0, 'get_factures_recuperables_periode vide' );
iso_assert( count( Gerance_DB::get_baux_periode_bien( $bi, '2026-01-01', '2026-12-31' ) ) === 0, 'get_baux_periode_bien vide' );
iso_assert( Gerance_DB::sum_acomptes_bail_periode( $ba, '2026-01-01', '2026-12-31' ) === 0.0, 'sum_acomptes_bail_periode = 0' );
$tot = Gerance_DB::totaux_encaissements_bail( $ba );
iso_assert( (int) $tot['nb'] === 0, 'totaux_encaissements_bail = 0' );
iso_assert( count( Gerance_DB::recap_encaissements_par_bail( 0, '2026-01-01', '2026-12-31' ) ) === 0, 'recap_encaissements_par_bail vide' );
$ce_b = Gerance_DB::compte_exploitation( $im, '2026-01-01', '2026-12-31' );
iso_assert( (float) $ce_b['recettes_total'] === 0.0 && (float) $ce_b['charges_total'] === 0.0, 'compte_exploitation de B vide' );
iso_assert( count( Gerance_DB::get_mouvements_enrichis() ) === 0, 'get_mouvements_enrichis vide' );
iso_assert( count( Gerance_DB::get_exercices_immeuble( $im ) ) === 0, 'get_exercices_immeuble vide' );
iso_assert( Gerance_DB::find_bail_actif_chevauchant( $bi, '2025-06-01' ) === null, 'find_bail_actif_chevauchant → null' );
iso_assert( count( Gerance_DB::get_baux_actifs_bien( $bi ) ) === 0, 'get_baux_actifs_bien vide' );
$tf = Gerance_DB::totaux_factures();
iso_assert( (int) $tf['nb'] === 0, 'totaux_factures = 0' );
iso_assert( Gerance_Settings::get( 'creancier_nom' ) === '', 'B ne lit pas le créancier de A' );
iso_assert( Gerance_Tenant::count_immeubles() === 0, 'count_immeubles(B) = 0' );

// Écritures croisées
Gerance_DB::replace_imputations_facture( $fa, array() ); // tenterait de vider les imputations de A
iso_as( $ua );
iso_assert( count( Gerance_DB::get_imputations_facture( $fa ) ) === 1, 'B n\'a pas pu vider les imputations de A' );
iso_as( $ub );
Gerance_DB::replace_lignes_cle( $cl, array() );
Gerance_DB::delete_cle_with_lignes( $cl );
Gerance_DB::delete_facture_with_imputations( $fa );
Gerance_DB::delete_decompte_with_lignes( $de );
Gerance_DB::delete_poste_with_lignes( $po );
Gerance_DB::replace_exercices_immeuble( $im, array() );
foreach ( $tables as $t => $id ) {
    Gerance_DB::delete( $t, $id );
}
iso_as( $ua );
foreach ( $tables as $t => $id ) {
    iso_assert( Gerance_DB::get_row( $t, $id ) !== null, "A retrouve $t/$id intact" );
}
iso_assert( count( Gerance_DB::get_lignes_cle( $cl ) ) === 1, 'lignes de clé de A intactes' );
iso_assert( count( Gerance_DB::get_exercices_immeuble( $im ) ) === 1, 'exercices de A intacts' );
iso_assert( Gerance_Settings::get( 'creancier_nom' ) === 'Créancier A', 'réglages de A intacts' );

// B crée un doublon de slug / référence (autorisé : unicité par compte)
iso_as( $ub );
$lm_b = Gerance_DB::insert( 'lettres_modeles', array( 'slug' => 'perso-a', 'titre' => 'Lettre B', 'corps' => 'y' ) );
$si_b = Gerance_DB::insert( 'sinistres', array( 'reference_interne' => 'SIN-ISO-01', 'titre' => 'Sinistre B' ) );
iso_assert( $lm_b && $si_b, 'unicité slug / référence par compte (pas globale)' );
$rowB = Gerance_DB::get_row( 'lettres_modeles', $lm_b );
iso_assert( $rowB && (int) $rowB['compte_id'] === $cb, 'ligne de B dans le compte B' );
// insert avec compte_id forgé
$forged = Gerance_DB::insert( 'personnes', array( 'nom' => 'Forge', 'compte_id' => $ca ) );
$rowF = Gerance_DB::get_row( 'personnes', $forged );
iso_assert( $rowF && (int) $rowF['compte_id'] === $cb, 'compte_id forgé à l\'insertion ignoré' );

// Utilisateur sans compte
echo "== Utilisateur sans appartenance ==\n";
$uc = wp_insert_user( array( 'user_login' => 'iso_c_' . wp_rand( 1000, 9999 ), 'user_pass' => wp_generate_password(), 'role' => 'subscriber' ) );
iso_as( $uc );
add_filter( 'gerance_saas_mode', '__return_true' );
Gerance_Tenant::reset();
iso_assert( Gerance_Tenant::id() === 0, 'mode portail : sans appartenance → compte 0' );
iso_assert( ! Gerance_Auth::is_authorized(), 'mode portail : sans appartenance → non autorisé' );
iso_assert( count( Gerance_DB::get_rows( 'immeubles' ) ) === 0, 'compte 0 : aucune ligne' );
iso_assert( Gerance_DB::insert( 'immeubles', array( 'nom' => 'X' ) ) === false, 'compte 0 : insertion refusée' );
remove_filter( 'gerance_saas_mode', '__return_true' );
Gerance_Tenant::reset();

// ---- Nettoyage ----
echo "== Nettoyage ==\n";
global $wpdb;
foreach ( Gerance_Installer::tenant_tables() as $t ) {
    $wpdb->query( $wpdb->prepare( "DELETE FROM " . GERANCE_TABLE_PREFIX . $t . " WHERE compte_id IN (%d, %d)", $ca, $cb ) ); // gerance-scan: ok
}
foreach ( array( 'comptes_reglages', 'comptes_membres', 'journal' ) as $t ) {
    $wpdb->query( $wpdb->prepare( "DELETE FROM " . GERANCE_TABLE_PREFIX . $t . " WHERE compte_id IN (%d, %d)", $ca, $cb ) );
}
$wpdb->query( $wpdb->prepare( "DELETE FROM " . GERANCE_TABLE_PREFIX . "comptes WHERE id IN (%d, %d)", $ca, $cb ) );
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $ua ); wp_delete_user( $ub ); wp_delete_user( $uc );

$n = $GLOBALS['iso_n']; $fails = $GLOBALS['iso_fails'];
echo "\n$n assertions, $fails échec(s).\n";
exit( $fails ? 1 : 0 );
