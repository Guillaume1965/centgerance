<?php
/**
 * Désinstallation du plugin 100gérance.
 *
 * Ce fichier est exécuté UNIQUEMENT lorsque l'utilisateur clique sur
 * "Supprimer" dans wp-admin → Extensions (pas à la simple désactivation).
 *
 * IMPORTANT : par défaut on ne touche PAS aux données, pour éviter
 * une perte accidentelle. La suppression complète des tables doit être
 * activée explicitement via l'option WP gerance_confirm_purge_on_uninstall.
 *
 * @package CentGerance
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

// Sauf si l'utilisateur a explicitement demandé la suppression des données,
// les tables sont CONSERVÉES pour ne pas perdre les données métier.
$confirm_purge = get_option( 'gerance_confirm_purge_on_uninstall' );
if ( ! $confirm_purge ) {
    return;
}

global $wpdb;
$prefix = $wpdb->prefix . 'gerance_';

// Ordre de suppression respectant les FK potentielles
$tables = array(
    'sinistres_pieces',
    'sinistres_courriers',
    'sinistres',
    'lettres_historique',
    'lettres_modeles',
    'decomptes_lignes',
    'decomptes',
    'factures_imputations',
    'factures',
    'encaissements',
    'baux_avenants',
    'baux',
    'cles_repartition_lignes',
    'cles_repartition',
    'postes_charges_lignes',
    'postes_charges',
    'fournisseurs',
    'personnes',
    'biens',
    'immeubles',
    'assurances',
    'exercices',
    'mouvements',
    // v1.1.0
    'comptes_reglages',
    'comptes_membres',
    'comptes',
    'journal',
);

foreach ( $tables as $t ) {
    $wpdb->query( "DROP TABLE IF EXISTS {$prefix}{$t}" );
}

// Options du plugin
delete_option( 'gerance_db_version' );
delete_option( 'gerance_confirm_purge_on_uninstall' );
delete_option( 'gerance_reglages_migres' );

// Options de configuration créancier
delete_option( 'gerance_creancier_nom' );
delete_option( 'gerance_creancier_adresse' );
delete_option( 'gerance_creancier_code_postal' );
delete_option( 'gerance_creancier_ville' );
delete_option( 'gerance_creancier_pays' );
delete_option( 'gerance_creancier_iban_qr' );
delete_option( 'gerance_autorite_conciliation_defaut' );
