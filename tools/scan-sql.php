<?php
/**
 * Contrôle statique de cloisonnement — 100gérance ≥ 1.1.0.
 *
 * Usage : php tools/scan-sql.php [racine du plugin]
 *
 * Parcourt tous les fichiers PHP et signale toute instruction SQL touchant
 * une table gerance_* (SELECT / UPDATE / DELETE / $wpdb->delete / insert /
 * update) qui ne mentionne ni compte_id, ni Gerance_Tenant::cond/clause,
 * ni Gerance_DB::tc/tid dans la même instruction. Les fichiers de
 * l'installeur, des tests et des outils sont exclus, ainsi que les tables
 * non cloisonnées (comptes, comptes_membres, comptes_reglages, journal).
 *
 * Code de sortie 1 si une instruction suspecte est trouvée : à brancher
 * dans le smoke test de livraison. Une instruction légitimement non
 * cloisonnée se marque avec le commentaire  // gerance-scan: ok  sur la
 * ligne de départ.
 */

$root = isset( $argv[1] ) ? rtrim( $argv[1], '/' ) : dirname( __DIR__ );
$exclude_files = array( 'class-gerance-installer.php', 'scan-sql.php', 'isolation-test.php', 'uninstall.php' );
$unscoped = array( 'comptes', 'comptes_membres', 'comptes_reglages', 'journal', 'identites', 'identites_alertes', 'invitations' );

$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root ) );
$suspects = array();
$checked = 0;
foreach ( $it as $file ) {
    if ( $file->getExtension() !== 'php' ) continue;
    if ( in_array( $file->getFilename(), $exclude_files, true ) ) continue;
    $lines = file( $file->getPathname() );
    $n = count( $lines );
    for ( $i = 0; $i < $n; $i++ ) {
        $l = $lines[ $i ];
        $is_sql = preg_match( '/\b(SELECT|UPDATE|DELETE)\b/', $l ) && preg_match( '/(FROM|UPDATE|INTO|JOIN)\b/', $l . ( $lines[ $i + 1 ] ?? '' ) );
        $is_wpdb = preg_match( '/\$wpdb->(delete|insert|update|replace)\s*\(/', $l );
        if ( ! $is_sql && ! $is_wpdb ) continue;
        // Instruction = de cette ligne jusqu'au premier ";" de fin de ligne
        $stmt = '';
        for ( $j = $i; $j < min( $n, $i + 40 ); $j++ ) {
            $stmt .= $lines[ $j ];
            if ( preg_match( '/;\s*$/', $lines[ $j ] ) ) break;
        }
        // Touche-t-elle une table gerance ?
        $touches = preg_match( '/GERANCE_TABLE_PREFIX|Gerance_DB::table\(|gerance_[a-z_]+|\$t[a-z]*\b|\$table\b|\$lignes\b|\$cles\b/', $stmt );
        if ( ! $touches ) continue;
        if ( preg_match( '/table\(\s*\'(' . implode( '|', $unscoped ) . ')\'/', $stmt ) ) continue;
        if ( preg_match( '/PREFIX \s*\.\s*["\']?(' . implode( '|', $unscoped ) . ')\b/', $stmt ) ) continue;
        if ( preg_match( '/\{\$p\}(' . implode( '|', $unscoped ) . ')\b/', $stmt ) ) continue;
        if ( preg_match( '/information_schema|SHOW TABLES|SHOW COLUMNS|wp_options|\$wpdb->options|\$wpdb->users/', $stmt ) ) continue;
        if ( strpos( $l, 'gerance-scan: ok' ) !== false ) continue;
        if ( $i > 0 && strpos( $lines[ $i - 1 ], 'gerance-scan: ok' ) !== false ) continue;
        $checked++;
        if ( preg_match( '/compte_id|Gerance_Tenant::(cond|clause)|self::tc\(|self::tid\(|Gerance_DB::tc\(|Gerance_DB::tid\(/', $stmt ) ) continue;
        $suspects[] = str_replace( $root . '/', '', $file->getPathname() ) . ':' . ( $i + 1 ) . '  ' . trim( $l );
    }
}
echo "Instructions SQL contrôlées : $checked\n";
if ( $suspects ) {
    echo "SUSPECTES (sans cloisonnement compte_id) :\n";
    foreach ( $suspects as $s ) echo "  - $s\n";
    exit( 1 );
}
echo "OK — aucune instruction non cloisonnée.\n";
exit( 0 );
