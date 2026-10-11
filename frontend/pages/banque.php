<?php
/**
 * Page Banque - Import CAMT 053 et rapprochement automatique.
 *
 * Workflow :
 *  1. /gerance/banque/ → page d'accueil avec upload XML
 *  2. POST upload → parse + match → stocke en transient → redirige vers prévisualisation
 *  3. /gerance/banque/preview/ → tableau des écritures avec choix bail/mois pour chaque ligne
 *  4. POST validate → crée les encaissements en base
 *
 * @package Gerance
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$action = Gerance_Frontend::current_action();
$base_url = Gerance_Frontend::url( 'banque' );

// ============================================================
// POST : upload du fichier XML CAMT 053
// ============================================================

if ( Gerance_Form::is_post() && $action === '' ) {
    Gerance_Form::verify_nonce( 'gerance_upload_camt', $base_url );

    if ( empty( $_FILES['camt_file']['tmp_name'] ) ) {
        Gerance_Flash::error( 'Aucun fichier sélectionné.' );
        wp_safe_redirect( $base_url );
        exit;
    }

    if ( $_FILES['camt_file']['size'] > 10 * 1024 * 1024 ) {
        Gerance_Flash::error( 'Fichier trop volumineux (max 10 Mo).' );
        wp_safe_redirect( $base_url );
        exit;
    }

    $xml_content = file_get_contents( $_FILES['camt_file']['tmp_name'] );
    if ( empty( $xml_content ) ) {
        Gerance_Flash::error( 'Fichier vide ou illisible.' );
        wp_safe_redirect( $base_url );
        exit;
    }

    $parsed = Gerance_CAMT053_Parser::parse( $xml_content );
    if ( ! empty( $parsed['errors'] ) ) {
        foreach ( $parsed['errors'] as $err ) Gerance_Flash::error( $err );
        wp_safe_redirect( $base_url );
        exit;
    }
    if ( empty( $parsed['entries'] ) ) {
        Gerance_Flash::warning( 'Aucune écriture trouvée dans le fichier.' );
        wp_safe_redirect( $base_url );
        exit;
    }

    // Matcher les entrées
    $entries_matched = Gerance_CAMT053_Parser::match_entries( $parsed['entries'] );

    // Stocker en transient (TTL 30 min) pour traitement à l'étape suivante
    $token = wp_generate_password( 16, false );
    set_transient(
        'gerance_camt_' . $token,
        array(
            'meta'     => $parsed['meta'],
            'entries'  => $entries_matched,
            'filename' => $_FILES['camt_file']['name'],
        ),
        30 * MINUTE_IN_SECONDS
    );

    wp_safe_redirect( add_query_arg( 'tok', $token, Gerance_Frontend::url( 'banque', 'preview' ) ) );
    exit;
}

// ============================================================
// POST : validation des encaissements à créer
// ============================================================

if ( Gerance_Form::is_post() && $action === 'preview' ) {
    Gerance_Form::verify_nonce( 'gerance_validate_camt', $base_url );
    $token = isset( $_POST['tok'] ) ? sanitize_key( $_POST['tok'] ) : '';
    $stored = get_transient( 'gerance_camt_' . $token );
    if ( ! $stored ) {
        Gerance_Flash::error( 'Session expirée. Veuillez recharger le fichier.' );
        wp_safe_redirect( $base_url );
        exit;
    }

    $rows = isset( $_POST['row'] ) && is_array( $_POST['row'] ) ? $_POST['row'] : array();
    $nb_imported = 0;
    $nb_skipped = 0;
    foreach ( $stored['entries'] as $idx => $entry ) {
        if ( $entry['sens'] !== 'CRDT' ) { $nb_skipped++; continue; }
        if ( ! empty( $entry['match']['encaissement_existant_id'] ) ) { $nb_skipped++; continue; }
        if ( ! isset( $rows[ $idx ] ) ) { $nb_skipped++; continue; }
        $row = $rows[ $idx ];
        if ( empty( $row['import'] ) ) { $nb_skipped++; continue; }

        $bail_id = absint( $row['bail_id'] ?? 0 );
        if ( ! $bail_id ) { $nb_skipped++; continue; }

        $mois = sanitize_text_field( $row['mois_concerne'] ?? '' );
        if ( ! preg_match( '/^\d{4}-(0[1-9]|1[0-2])$/', $mois ) ) $mois = null;

        $loyer   = (float) ( $row['montant_loyer'] ?? 0 );
        $acompte = (float) ( $row['montant_acompte'] ?? 0 );
        $autres  = (float) ( $row['montant_autres'] ?? 0 );

        $data = array(
            'bail_id'             => $bail_id,
            'date_ecriture'       => $entry['date_valeur'] ?? date( 'Y-m-d' ),
            'date_valeur_banque'  => $entry['date_valeur'] ?? null,
            'mois_concerne'       => $mois,
            'montant_loyer'       => $loyer,
            'montant_acompte'     => $acompte,
            'montant_autres'      => $autres,
            'mode'                => 'virement',
            'reference_bancaire'  => $entry['reference_qrr'] ?? '',
            'note'                => 'Import CAMT 053 — ' . ( $entry['debiteur_nom'] ?? 'inconnu' )
                                     . ( $entry['reference_ustrd'] ? ' — ' . $entry['reference_ustrd'] : '' ),
            'statut'              => 'valide',
        );
        Gerance_DB::insert( 'encaissements', $data );
        $nb_imported++;
    }

    delete_transient( 'gerance_camt_' . $token );
    Gerance_Flash::success( "Import terminé : $nb_imported encaissement(s) créé(s), $nb_skipped ligne(s) ignorée(s)." );
    wp_safe_redirect( Gerance_Frontend::url( 'encaissements' ) );
    exit;
}

// ============================================================
// Page preview (après upload)
// ============================================================

if ( $action === 'preview' ) {
    $token = isset( $_GET['tok'] ) ? sanitize_key( $_GET['tok'] ) : '';
    $stored = get_transient( 'gerance_camt_' . $token );
    if ( ! $stored ) {
        Gerance_Flash::error( 'Session expirée ou jeton invalide. Veuillez recharger le fichier.' );
        wp_safe_redirect( $base_url );
        exit;
    }

    // Tous les baux pour les selects
    global $wpdb;
    $baux = $wpdb->get_results(
        "SELECT ba.*, b.designation AS bien_designation, p.nom AS personne_nom, p.prenom AS personne_prenom
           FROM " . Gerance_DB::table( 'baux' ) . " ba
           LEFT JOIN " . Gerance_DB::table( 'biens' ) . " b ON b.id = ba.bien_id
           LEFT JOIN " . Gerance_DB::table( 'personnes' ) . " p ON p.id = ba.personne_id
          WHERE " . Gerance_Tenant::cond( 'ba' ) . "
          ORDER BY p.nom ASC, p.prenom ASC", ARRAY_A );

    $meta = $stored['meta'];
    $entries = $stored['entries'];

    // Comptage stats
    $nb_match_haute = 0; $nb_match_moyenne = 0; $nb_match_basse = 0; $nb_no_match = 0;
    $nb_debit = 0; $nb_existant = 0;
    foreach ( $entries as $e ) {
        if ( $e['sens'] !== 'CRDT' ) { $nb_debit++; continue; }
        if ( ! empty( $e['match']['encaissement_existant_id'] ) ) { $nb_existant++; continue; }
        switch ( $e['match']['confiance'] ) {
            case 'haute':   $nb_match_haute++; break;
            case 'moyenne': $nb_match_moyenne++; break;
            case 'basse':   $nb_match_basse++; break;
            default:        $nb_no_match++; break;
        }
    }
    ?>

    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="mb-0">Prévisualisation import CAMT 053</h2>
        <a href="<?php echo esc_url( $base_url ); ?>" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> Annuler et recharger
        </a>
    </div>

    <div class="card mb-3">
        <div class="card-body py-2">
            <div class="row g-3 small">
                <div class="col-md-3"><strong>Fichier :</strong> <code><?php echo esc_html( $stored['filename'] ); ?></code></div>
                <div class="col-md-3"><strong>Compte :</strong> <code><?php echo esc_html( $meta['iban_compte'] ?? '?' ); ?></code> (<?php echo esc_html( $meta['devise_compte'] ?? '?' ); ?>)</div>
                <div class="col-md-3"><strong>Période :</strong> <?php echo esc_html( $meta['periode_debut'] ?? '?' ); ?> → <?php echo esc_html( $meta['periode_fin'] ?? '?' ); ?></div>
                <div class="col-md-3"><strong>Écritures :</strong> <?php echo (int) $meta['nb_entries']; ?></div>
            </div>
            <hr class="my-2">
            <div class="d-flex flex-wrap gap-2 small">
                <span class="badge bg-success">Match haute confiance : <?php echo $nb_match_haute; ?></span>
                <span class="badge bg-warning text-dark">Match moyen : <?php echo $nb_match_moyenne; ?></span>
                <span class="badge bg-info">Match basse confiance : <?php echo $nb_match_basse; ?></span>
                <span class="badge bg-secondary">Sans match : <?php echo $nb_no_match; ?></span>
                <span class="badge bg-light text-dark">Déjà importé : <?php echo $nb_existant; ?></span>
                <span class="badge bg-light text-dark">Débit : <?php echo $nb_debit; ?></span>
            </div>
        </div>
    </div>

    <form method="post" action="<?php echo esc_url( Gerance_Frontend::url( 'banque', 'preview' ) ); ?>">
        <?php Gerance_Form::nonce_field( 'gerance_validate_camt' ); ?>
        <input type="hidden" name="tok" value="<?php echo esc_attr( $token ); ?>">

        <div class="card mb-3">
            <div class="card-header d-flex justify-content-between align-items-center">
                <strong>Lignes à importer</strong>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="check-all-haute">Cocher hautes confiances</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="check-all">Tout cocher</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="uncheck-all">Tout décocher</button>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead>
                        <tr>
                            <th style="width:40px;" class="text-center">
                                <input type="checkbox" id="master-check" class="form-check-input">
                            </th>
                            <th>Date / Sens</th>
                            <th>Montant</th>
                            <th>Débiteur / Référence</th>
                            <th>Bail à imputer</th>
                            <th>Mois concerné</th>
                            <th>Ventilation (loyer / acompte / autres)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ( $entries as $idx => $e ) :
                            $m = $e['match'];
                            $is_credit = $e['sens'] === 'CRDT';
                            $is_existant = ! empty( $m['encaissement_existant_id'] );
                            $row_cls = '';
                            if ( ! $is_credit ) $row_cls = 'table-secondary';
                            elseif ( $is_existant ) $row_cls = 'table-light text-muted';
                            elseif ( $m['confiance'] === 'haute' )  $row_cls = 'table-success';
                            elseif ( $m['confiance'] === 'moyenne' ) $row_cls = 'table-warning';
                            elseif ( $m['confiance'] === 'basse' )   $row_cls = 'table-info';
                            $is_importable = $is_credit && ! $is_existant;
                            $checked_default = $is_importable && $m['confiance'] === 'haute';
                        ?>
                            <tr class="<?php echo esc_attr( $row_cls ); ?>">
                                <td class="text-center">
                                    <?php if ( $is_importable ) : ?>
                                        <input type="checkbox" name="row[<?php echo $idx; ?>][import]" value="1"
                                               class="form-check-input importable-check"
                                               data-confiance="<?php echo esc_attr( $m['confiance'] ); ?>"
                                               <?php echo $checked_default ? 'checked' : ''; ?>>
                                    <?php else : ?>
                                        —
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php echo esc_html( $e['date_valeur'] ?: '?' ); ?>
                                    <div class="small">
                                        <?php if ( $e['sens'] === 'CRDT' ) : ?>
                                            <span class="badge bg-success">+ Crédit</span>
                                        <?php else : ?>
                                            <span class="badge bg-danger">− Débit</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td class="text-end fw-bold">
                                    <?php echo number_format( $e['montant'], 2, ',', "\xc2\xa0" ); ?>
                                    <div class="small text-muted"><?php echo esc_html( $e['devise'] ?? '' ); ?></div>
                                </td>
                                <td>
                                    <strong><?php echo esc_html( $e['debiteur_nom'] ?? '—' ); ?></strong>
                                    <?php if ( $e['reference_qrr'] ) : ?>
                                        <div class="small"><code><?php echo esc_html( $e['reference_qrr'] ); ?></code></div>
                                    <?php endif; ?>
                                    <?php if ( $e['reference_ustrd'] ) : ?>
                                        <div class="small text-muted"><em><?php echo esc_html( $e['reference_ustrd'] ); ?></em></div>
                                    <?php endif; ?>
                                    <?php if ( $m['raison'] ) : ?>
                                        <div class="small fst-italic" style="color: #475569;">→ <?php echo esc_html( $m['raison'] ); ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ( ! $is_importable ) : ?>
                                        <span class="text-muted small">—</span>
                                    <?php else : ?>
                                        <select name="row[<?php echo $idx; ?>][bail_id]" class="form-select form-select-sm">
                                            <option value="">— Choisir —</option>
                                            <?php foreach ( $baux as $b ) :
                                                $lab = trim( ( $b['personne_prenom'] ?? '' ) . ' ' . ( $b['personne_nom'] ?? '' ) );
                                                if ( ! empty( $b['bien_designation'] ) ) $lab .= ' — ' . $b['bien_designation'];
                                                $sel = ( $m['bail_id'] && (int) $m['bail_id'] === (int) $b['id'] ) ? 'selected' : '';
                                            ?>
                                                <option value="<?php echo (int) $b['id']; ?>" <?php echo $sel; ?>>
                                                    <?php echo esc_html( $lab ); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ( $is_importable ) : ?>
                                        <input type="text" name="row[<?php echo $idx; ?>][mois_concerne]"
                                               value="<?php echo esc_attr( $m['mois_concerne'] ?? '' ); ?>"
                                               placeholder="YYYY-MM"
                                               pattern="\d{4}-(0[1-9]|1[0-2])"
                                               class="form-control form-control-sm"
                                               style="max-width: 110px;">
                                    <?php else : ?>
                                        —
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ( $is_importable ) : ?>
                                        <div class="d-flex gap-1">
                                            <input type="number" name="row[<?php echo $idx; ?>][montant_loyer]" step="0.01"
                                                   value="<?php echo esc_attr( number_format( $m['decompte_propose']['loyer'], 2, '.', '' ) ); ?>"
                                                   class="form-control form-control-sm text-end" style="max-width: 80px;"
                                                   title="Loyer">
                                            <input type="number" name="row[<?php echo $idx; ?>][montant_acompte]" step="0.01"
                                                   value="<?php echo esc_attr( number_format( $m['decompte_propose']['acompte'], 2, '.', '' ) ); ?>"
                                                   class="form-control form-control-sm text-end" style="max-width: 80px;"
                                                   title="Acompte charges">
                                            <input type="number" name="row[<?php echo $idx; ?>][montant_autres]" step="0.01"
                                                   value="<?php echo esc_attr( number_format( $m['decompte_propose']['autres'], 2, '.', '' ) ); ?>"
                                                   class="form-control form-control-sm text-end" style="max-width: 80px;"
                                                   title="Autres (régul, etc.)">
                                        </div>
                                    <?php else : ?>
                                        —
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="card-footer d-flex justify-content-between align-items-center">
                <small class="text-muted">
                    Cocher les lignes à importer. Les matches haute confiance sont pré-cochés.
                </small>
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-check-lg"></i> Importer les lignes cochées
                </button>
            </div>
        </div>
    </form>

    <script>
    (function(){
        var master = document.getElementById('master-check');
        var checks = document.querySelectorAll('.importable-check');
        if (master) master.addEventListener('change', function(){
            checks.forEach(function(c){ c.checked = master.checked; });
        });
        document.getElementById('check-all').addEventListener('click', function(){
            checks.forEach(function(c){ c.checked = true; });
            if (master) master.checked = true;
        });
        document.getElementById('uncheck-all').addEventListener('click', function(){
            checks.forEach(function(c){ c.checked = false; });
            if (master) master.checked = false;
        });
        document.getElementById('check-all-haute').addEventListener('click', function(){
            checks.forEach(function(c){
                c.checked = c.dataset.confiance === 'haute';
            });
        });
    })();
    </script>

    <?php
    return;
}

// ============================================================
// Page d'accueil : formulaire upload
// ============================================================
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h2 class="mb-0">Import CAMT 053</h2>
</div>

<div class="card mb-3">
    <div class="card-body">
        <h5 class="mb-3"><i class="bi bi-cloud-upload"></i> Téléverser un relevé bancaire</h5>
        <p class="text-muted">
            Importez un fichier XML au format <strong>CAMT 053</strong> (ISO 20022) téléchargé depuis votre e-banking
            (Postfinance, UBS, BCN, Raiffeisen, etc.). Les virements reçus seront automatiquement rapprochés
            avec vos factures émises grâce aux références QRR.
        </p>

        <form method="post" action="<?php echo esc_url( $base_url ); ?>" enctype="multipart/form-data">
            <?php Gerance_Form::nonce_field( 'gerance_upload_camt' ); ?>
            <div class="row g-3 align-items-end">
                <div class="col-md-8">
                    <label class="form-label">Fichier CAMT 053 (.xml)</label>
                    <input type="file" name="camt_file" accept=".xml,application/xml,text/xml" class="form-control" required>
                    <small class="text-muted">Maximum 10 Mo. Le fichier n'est pas stocké : seules les écritures rapprochées et validées sont enregistrées.</small>
                </div>
                <div class="col-md-4">
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-upload"></i> Analyser le fichier
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header bg-light"><strong><i class="bi bi-info-circle"></i> Comment ça marche ?</strong></div>
    <div class="card-body">
        <ol class="mb-0">
            <li>Connectez-vous à votre e-banking (Postfinance, banque cantonale, etc.).</li>
            <li>Téléchargez le relevé du mois (ou trimestre) au format <strong>CAMT 053 (.xml)</strong> — option généralement appelée « Relevé électronique », « ISO 20022 » ou « eBill ».</li>
            <li>Importez le fichier ici → le système analyse automatiquement chaque écriture.</li>
            <li>Pour les virements reçus avec une référence QRR émise par ce plugin (factures de loyer, décomptes), le bail et le mois sont identifiés automatiquement.</li>
            <li>Pour les virements sans référence (paiements manuels), le système tente un match par nom de débiteur.</li>
            <li>Vous validez la prévisualisation → les encaissements sont créés automatiquement, marqués comme valides, prêts à apparaître dans le suivi par locataire.</li>
        </ol>
        <hr>
        <p class="mb-0 small text-muted">
            <strong>Pas de doublons</strong> : si une écriture avec une référence QRR identique a déjà été importée, elle est signalée comme « déjà importée » et exclue automatiquement.
            <strong>Débits ignorés</strong> : seuls les crédits (CRDT = virements reçus) sont proposés à l'import.
        </p>
    </div>
</div>
