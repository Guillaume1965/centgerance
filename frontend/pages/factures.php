<?php
/**
 * Page Factures fournisseurs - CRUD avec imputations multi-lignes et scan PDF.
 *
 * Actions :
 *  /gerance/factures/                  → liste filtrable
 *  /gerance/factures/nouveau/          → formulaire création
 *  /gerance/factures/modifier/{id}/    → formulaire édition (+ imputations + scan)
 *  /gerance/factures/supprimer/{id}/   → POST suppression cascade (imputations)
 *  /gerance/factures/scan/{id}/        → téléchargement du PDF scan
 *
 * Imputations : chaque facture peut être ventilée en plusieurs lignes
 * (libellé + % + recuperable + clé de répartition optionnelle). Somme idéale
 * = 100 % mais on tolère brouillon (signalé dans la liste avec badge).
 *
 * @package Gerance
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$action = Gerance_Frontend::current_action();
$id = Gerance_Frontend::current_id();
$base_url = Gerance_Frontend::url( 'factures' );

$statuts_facture = array(
    'en_attente' => 'En attente',
    'payee'      => 'Payée',
    'partielle'  => 'Partiellement payée',
    'contestee'  => 'Contestée',
    'annulee'    => 'Annulée',
);

// ============================================================
// Téléchargement scan PDF (action GET)
// ============================================================

if ( $action === 'scan' && $id ) {
    $facture = Gerance_DB::get_row( 'factures', $id );
    if ( $facture && ! empty( $facture['scan_path'] ) ) {
        $full = gerance_uploads_dir() . ltrim( $facture['scan_path'], '/' );
        if ( file_exists( $full ) ) {
            // Purge buffers (sinon le PDF sort corrompu)
            while ( ob_get_level() > 0 ) { ob_end_clean(); }
            header( 'Content-Type: application/pdf' );
            header( 'Content-Disposition: inline; filename="facture-' . (int) $id . '.pdf"' );
            header( 'Content-Length: ' . filesize( $full ) );
            readfile( $full );
            exit;
        }
    }
    Gerance_Flash::error( 'Scan introuvable.' );
    wp_safe_redirect( $base_url );
    exit;
}

// ============================================================
// Helper : traitement upload PDF
// ============================================================

function gerance_factures_handle_upload( $facture_id, &$flash_msg = '' ) {
    if ( empty( $_FILES['scan_pdf']['name'] ) ) return null;
    if ( $_FILES['scan_pdf']['error'] === UPLOAD_ERR_NO_FILE ) return null;
    if ( $_FILES['scan_pdf']['error'] !== UPLOAD_ERR_OK ) {
        $flash_msg = 'Erreur upload (code ' . (int) $_FILES['scan_pdf']['error'] . ').';
        return null;
    }
    // Type MIME : PDF only
    $mime = '';
    if ( function_exists( 'finfo_open' ) ) {
        $f = finfo_open( FILEINFO_MIME_TYPE );
        if ( $f ) {
            $mime = finfo_file( $f, $_FILES['scan_pdf']['tmp_name'] );
            finfo_close( $f );
        }
    }
    if ( $mime && $mime !== 'application/pdf' ) {
        $flash_msg = 'Fichier refusé : seul le format PDF est accepté (' . esc_html( $mime ) . ').';
        return null;
    }
    // Taille max 10 Mo
    if ( $_FILES['scan_pdf']['size'] > 10 * 1024 * 1024 ) {
        $flash_msg = 'Fichier refusé : taille maximale 10 Mo.';
        return null;
    }
    // Stockage : factures/YYYY/MM/facture-{id}-{timestamp}.pdf
    $year = date( 'Y' );
    $month = date( 'm' );
    $dir = gerance_uploads_dir() . 'factures/' . $year . '/' . $month . '/';
    if ( ! file_exists( $dir ) ) {
        wp_mkdir_p( $dir );
        // .htaccess pour bloquer l'accès direct au dossier
        @file_put_contents( gerance_uploads_dir() . 'factures/.htaccess', "Order deny,allow\nDeny from all\n" );
    }

    // Utilisation de wp_handle_upload() pour passer par les sécurités WordPress.
    if ( ! function_exists( 'wp_handle_upload' ) ) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
    }
    $custom_dir = function( $dirs ) use ( $dir ) {
        $dirs['path'] = rtrim( $dir, '/' );
        $dirs['url']  = '';
        $dirs['subdir'] = '';
        return $dirs;
    };
    add_filter( 'upload_dir', $custom_dir );
    $upload_overrides = array(
        'test_form' => false,
        'mimes'     => array( 'pdf' => 'application/pdf' ),
    );
    $movefile = wp_handle_upload( $_FILES['scan_pdf'], $upload_overrides );
    remove_filter( 'upload_dir', $custom_dir );

    if ( ! $movefile || ! empty( $movefile['error'] ) ) {
        $flash_msg = 'Erreur de stockage du fichier : ' . ( $movefile['error'] ?? 'erreur inconnue' );
        return null;
    }
    // Renvoi du chemin relatif à gerance_uploads_dir
    $full_path = $movefile['file'];
    $relative_path = ltrim( str_replace( gerance_uploads_dir(), '', $full_path ), '/' );
    return $relative_path;
}

// ============================================================
// Traitement POST
// ============================================================

if ( Gerance_Form::is_post() ) {

    // -- Suppression ----------------------------------------
    if ( $action === 'supprimer' && $id ) {
        Gerance_Form::verify_nonce( 'delete_facture_' . $id, $base_url );
        $facture = Gerance_DB::get_row( 'factures', $id );
        if ( ! $facture ) {
            Gerance_Flash::error( 'Facture introuvable.' );
            wp_safe_redirect( $base_url );
            exit;
        }
        // Suppression du scan physique si présent
        if ( ! empty( $facture['scan_path'] ) ) {
            $full = gerance_uploads_dir() . ltrim( $facture['scan_path'], '/' );
            if ( file_exists( $full ) ) @unlink( $full );
        }
        Gerance_DB::delete_facture_with_imputations( $id );
        Gerance_Flash::success( 'Facture supprimée (avec ses imputations).' );
        wp_safe_redirect( $base_url );
        exit;
    }

    // -- Création / modification ----------------------------
    if ( in_array( $action, array( 'nouveau', 'modifier' ), true ) ) {
        $nonce_action = $action === 'nouveau' ? 'save_facture_new' : 'save_facture_' . $id;
        Gerance_Form::verify_nonce( $nonce_action, $base_url );

        $data = array(
            'fournisseur_id' => Gerance_Form::post_int( 'fournisseur_id' ),
            'immeuble_id'    => Gerance_Form::post_int( 'immeuble_id' ),
            'bien_id'        => Gerance_Form::post_int( 'bien_id' ),
            'n_facture'      => Gerance_Form::post( 'n_facture' ),
            'date_facture'   => Gerance_Form::post_date( 'date_facture' ),
            'date_echeance'  => Gerance_Form::post_date( 'date_echeance' ),
            'date_paiement'  => Gerance_Form::post_date( 'date_paiement' ),
            'montant_ht'     => Gerance_Form::post_decimal( 'montant_ht' ),
            'tva_taux'       => Gerance_Form::post_decimal( 'tva_taux' ),
            'montant_ttc'    => Gerance_Form::post_decimal( 'montant_ttc' ),
            'categorie'      => Gerance_Form::post( 'categorie' ),
            'statut'         => Gerance_Form::post( 'statut', 'en_attente' ),
            'notes'          => Gerance_Form::post_textarea( 'notes' ),
        );
        // Catégorie laissée vide : on hérite du type du fournisseur (comportement
        // par défaut historique), tout en autorisant une catégorie propre à la facture.
        if ( empty( $data['categorie'] ) && ! empty( $data['fournisseur_id'] ) ) {
            $fo = Gerance_DB::get_row( 'fournisseurs', (int) $data['fournisseur_id'] );
            if ( $fo && ! empty( $fo['type'] ) ) {
                $data['categorie'] = $fo['type'];
            }
        }
        // Nullifier les champs vides optionnels
        if ( empty( $data['immeuble_id'] ) ) $data['immeuble_id'] = null;
        if ( empty( $data['bien_id'] ) )     $data['bien_id'] = null;
        if ( empty( $data['date_echeance'] ) ) $data['date_echeance'] = null;
        if ( empty( $data['date_paiement'] ) ) $data['date_paiement'] = null;
        if ( $data['montant_ht'] === null || $data['montant_ht'] === '' ) $data['montant_ht'] = null;
        if ( $data['tva_taux'] === null || $data['tva_taux'] === '' ) $data['tva_taux'] = null;

        // Récupérer les imputations soumises
        $imps_raw = isset( $_POST['imp'] ) && is_array( $_POST['imp'] ) ? $_POST['imp'] : array();
        $imputations = array();
        foreach ( $imps_raw as $row ) {
            $libelle = isset( $row['libelle'] ) ? sanitize_text_field( wp_unslash( $row['libelle'] ) ) : '';
            $pct_raw = isset( $row['pourcentage'] ) ? $row['pourcentage'] : '';
            $pct_clean = str_replace( array( ',', "'", ' ', "\xc2\xa0" ), array( '.', '', '', '' ), (string) $pct_raw );
            $pct = ( $pct_clean === '' ) ? 0.0 : (float) $pct_clean;
            if ( $libelle === '' && $pct <= 0 ) continue; // ligne vide ignorée
            $pd_raw = isset( $row['periode_debut'] ) ? sanitize_text_field( wp_unslash( $row['periode_debut'] ) ) : '';
            $pf_raw = isset( $row['periode_fin'] )   ? sanitize_text_field( wp_unslash( $row['periode_fin'] ) )   : '';
            $pd = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $pd_raw ) ? $pd_raw : '';
            $pf = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $pf_raw ) ? $pf_raw : '';
            $imp = array(
                'libelle'        => $libelle,
                'pourcentage'    => $pct,
                'recuperable'    => ! empty( $row['recuperable'] ) ? 1 : 0,
                'cle_repartition_id' => ! empty( $row['cle_repartition_id'] ) ? (int) $row['cle_repartition_id'] : null,
                'periode_debut'  => $pd,
                'periode_fin'    => $pf,
            );
            $imp['montant_calcule'] = round( ( $pct / 100.0 ) * (float) $data['montant_ttc'], 2 );
            $imputations[] = $imp;
        }

        $errors = Gerance_Validator::facture( $data );

        // Valider chaque imputation (au moins une non vide souhaitée si TTC > 0)
        $somme_imp = 0;
        foreach ( $imputations as $i => $imp ) {
            $imp_errors = Gerance_Validator::imputation_ligne( $imp );
            if ( ! empty( $imp_errors ) ) {
                foreach ( $imp_errors as $field => $msg ) {
                    $errors[ 'imp_' . $i . '_' . $field ] = '[ligne ' . ( $i + 1 ) . '] ' . $msg;
                }
            }
            $somme_imp += $imp['pourcentage'];
        }
        $somme_imp = round( $somme_imp, 4 );

        if ( empty( $errors ) ) {
            // Insert/update
            if ( $action === 'nouveau' ) {
                $new_id = Gerance_DB::insert( 'factures', $data );
                $facture_id = $new_id;
            } else {
                Gerance_DB::update( 'factures', $id, $data );
                $facture_id = $id;
            }

            // Upload scan si présent
            $flash_upload = '';
            $scan_rel = gerance_factures_handle_upload( $facture_id, $flash_upload );
            if ( $scan_rel ) {
                // Supprimer ancien scan si remplacement
                $old = Gerance_DB::get_row( 'factures', $facture_id );
                if ( ! empty( $old['scan_path'] ) ) {
                    $oldfull = gerance_uploads_dir() . ltrim( $old['scan_path'], '/' );
                    if ( file_exists( $oldfull ) ) @unlink( $oldfull );
                }
                Gerance_DB::update( 'factures', $facture_id, array( 'scan_path' => $scan_rel ) );
            } elseif ( $flash_upload ) {
                Gerance_Flash::warning( $flash_upload );
            }

            // Imputations
            Gerance_DB::replace_imputations_facture( $facture_id, $imputations );

            $is_valide = abs( $somme_imp - 100.0 ) < 0.0001;
            if ( empty( $imputations ) ) {
                Gerance_Flash::warning( 'Facture enregistrée sans imputation. Ajoutez au moins une ligne pour la rendre utilisable.' );
            } elseif ( $is_valide ) {
                Gerance_Flash::success( 'Facture enregistrée. Imputations à 100,00 %.' );
            } else {
                Gerance_Flash::warning(
                    'Facture enregistrée en brouillon (imputations à ' .
                    number_format( $somme_imp, 2, ',', "\xc2\xa0" ) . ' %).'
                );
            }
            wp_safe_redirect( Gerance_Frontend::url( 'factures', 'modifier', $facture_id ) );
            exit;
        }
        // Sinon : affichage avec $errors + $data
    }
}

// ============================================================
// Affichage : formulaire création / édition
// ============================================================

if ( $action === 'nouveau' || ( $action === 'modifier' && $id ) ) {
    $is_new = ( $action === 'nouveau' );

    if ( $is_new ) {
        $entity = array(
            'id'             => 0,
            'fournisseur_id' => 0,
            'immeuble_id'    => 0,
            'bien_id'        => 0,
            'n_facture'      => '',
            'date_facture'   => '',
            'date_echeance'  => '',
            'date_paiement'  => '',
            'montant_ht'     => '',
            'tva_taux'       => '',
            'montant_ttc'    => '',
            'categorie'      => '',
            'statut'         => 'en_attente',
            'notes'          => '',
            'scan_path'      => '',
        );
        $imputations_db = array();
    } else {
        $entity = Gerance_DB::get_row( 'factures', $id );
        if ( ! $entity ) {
            Gerance_Flash::error( 'Facture introuvable.' );
            wp_safe_redirect( $base_url );
            exit;
        }
        $imputations_db = Gerance_DB::get_imputations_facture( $id );
    }

    if ( isset( $data ) && is_array( $data ) ) {
        $entity = array_merge( $entity, $data );
    }
    // Imputations : POST en cours sinon DB
    $imputations_form = isset( $imputations ) ? $imputations : $imputations_db;
    $errors = isset( $errors ) ? $errors : array();

    // Données pour selects
    $fournisseurs = Gerance_DB::get_fournisseurs_tries();
    $immeubles    = Gerance_DB::get_rows( 'immeubles', array(), 'nom ASC' );
    $cles         = Gerance_DB::get_rows( 'cles_repartition', array(), 'nom ASC' );
    // Map clés -> nom immeuble pour affichage groupé
    $imm_map = array();
    foreach ( $immeubles as $im ) { $imm_map[ (int) $im['id'] ] = $im['nom']; }

    $nonce_action = $is_new ? 'save_facture_new' : 'save_facture_' . $id;
    $form_url = $is_new
        ? Gerance_Frontend::url( 'factures', 'nouveau' )
        : Gerance_Frontend::url( 'factures', 'modifier', $id );
    ?>

    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="mb-0">
            <?php echo $is_new ? 'Nouvelle facture' : 'Modifier la facture'; ?>
            <?php if ( ! $is_new && ! empty( $entity['statut'] ) ) :
                $cls = $entity['statut'] === 'payee' ? 'bg-success'
                     : ( $entity['statut'] === 'en_attente' ? 'bg-warning text-dark'
                     : ( in_array( $entity['statut'], array( 'contestee', 'annulee' ), true ) ? 'bg-danger' : 'bg-secondary' ) );
            ?>
                <span class="badge <?php echo $cls; ?> ms-2 align-middle" style="font-size: 0.5em;">
                    <?php echo esc_html( $statuts_facture[ $entity['statut'] ] ?? $entity['statut'] ); ?>
                </span>
            <?php endif; ?>
        </h2>
        <a href="<?php echo esc_url( $base_url ); ?>" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> Retour à la liste
        </a>
    </div>

    <?php if ( ! empty( $errors ) ) :
        // Les erreurs de lignes d'imputation (clés « imp_… ») n'ont pas d'ancrage
        // inline dédié : on les liste explicitement pour qu'elles soient visibles.
        $imp_msgs = array();
        foreach ( $errors as $k => $m ) {
            if ( strpos( (string) $k, 'imp_' ) === 0 ) $imp_msgs[] = $m;
        }
    ?>
        <div class="alert alert-danger">
            <div>Le formulaire contient des erreurs. Vérifiez les champs signalés ci-dessous.</div>
            <?php if ( $imp_msgs ) : ?>
                <ul class="mb-0 mt-2">
                    <?php foreach ( $imp_msgs as $m ) : ?>
                        <li><?php echo esc_html( $m ); ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <form method="post" action="<?php echo esc_url( $form_url ); ?>" class="gerance-form" enctype="multipart/form-data">
        <?php Gerance_Form::nonce_field( $nonce_action ); ?>

        <div class="card mb-3">
            <div class="card-header">Identification</div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Fournisseur <span class="text-danger">*</span></label>
                        <select name="fournisseur_id" id="facture-fournisseur" required
                                class="form-select <?php echo Gerance_Form::field_class( $errors, 'fournisseur_id', '' ); ?>">
                            <option value="">— Sélectionner —</option>
                            <?php foreach ( $fournisseurs as $f ) : ?>
                                <option value="<?php echo (int) $f['id']; ?>"
                                    data-type="<?php echo esc_attr( $f['type'] ?? '' ); ?>"
                                    <?php echo Gerance_Form::selected( $f['id'], $entity['fournisseur_id'] ); ?>>
                                    <?php echo esc_html( $f['raison_sociale'] ); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php Gerance_Form::field_error( $errors, 'fournisseur_id' ); ?>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Catégorie de charge</label>
                        <select name="categorie" id="facture-categorie" class="form-select">
                            <option value="">— Automatique (type du fournisseur) —</option>
                            <?php foreach ( Gerance_DB::categories_charge() as $val => $lab ) : ?>
                                <option value="<?php echo esc_attr( $val ); ?>"
                                    <?php echo Gerance_Form::selected( $val, $entity['categorie'] ?? '' ); ?>>
                                    <?php echo esc_html( $lab ); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text">Nature réelle de la dépense (un fournisseur multi-fluides comme Viteos peut relever de l'eau, du gaz, de l'électricité selon la facture). Si laissée sur « Automatique », le type du fournisseur est repris.</div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">N° facture</label>
                        <input type="text" name="n_facture" maxlength="100"
                               value="<?php echo Gerance_Form::val( $entity['n_facture'] ); ?>"
                               class="form-control">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Statut</label>
                        <select name="statut" class="form-select">
                            <?php foreach ( $statuts_facture as $val => $lab ) : ?>
                                <option value="<?php echo esc_attr( $val ); ?>"
                                    <?php echo Gerance_Form::selected( $val, $entity['statut'] ); ?>>
                                    <?php echo esc_html( $lab ); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Immeuble (rattachement principal)</label>
                        <select name="immeuble_id" class="form-select">
                            <option value="">— Aucun (facture transversale ou privée) —</option>
                            <?php foreach ( $immeubles as $im ) : ?>
                                <option value="<?php echo (int) $im['id']; ?>"
                                    <?php echo Gerance_Form::selected( $im['id'], $entity['immeuble_id'] ); ?>>
                                    <?php echo esc_html( $im['nom'] ); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text">Optionnel. La ventilation détaillée se fait via les imputations ci-dessous.</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header">Dates et montants</div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label">Date facture <span class="text-danger">*</span></label>
                        <input type="date" name="date_facture" required
                               value="<?php echo Gerance_Form::val( $entity['date_facture'] ); ?>"
                               class="form-control <?php echo Gerance_Form::field_class( $errors, 'date_facture', '' ); ?>">
                        <?php Gerance_Form::field_error( $errors, 'date_facture' ); ?>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Échéance</label>
                        <input type="date" name="date_echeance"
                               value="<?php echo Gerance_Form::val( $entity['date_echeance'] ); ?>"
                               class="form-control <?php echo Gerance_Form::field_class( $errors, 'date_echeance', '' ); ?>">
                        <?php Gerance_Form::field_error( $errors, 'date_echeance' ); ?>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Date paiement</label>
                        <input type="date" name="date_paiement"
                               value="<?php echo Gerance_Form::val( $entity['date_paiement'] ); ?>"
                               class="form-control <?php echo Gerance_Form::field_class( $errors, 'date_paiement', '' ); ?>">
                        <?php Gerance_Form::field_error( $errors, 'date_paiement' ); ?>
                    </div>
                    <div class="col-md-3"></div>

                    <div class="col-md-3">
                        <label class="form-label">Montant HT (CHF)</label>
                        <input type="text" inputmode="decimal" name="montant_ht" id="fact-ht"
                               value="<?php echo Gerance_Form::val( $entity['montant_ht'] ); ?>"
                               class="form-control text-end <?php echo Gerance_Form::field_class( $errors, 'montant_ht', '' ); ?>"
                               placeholder="0.00">
                        <?php Gerance_Form::field_error( $errors, 'montant_ht' ); ?>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">TVA (%)</label>
                        <input type="text" inputmode="decimal" name="tva_taux" id="fact-tva"
                               value="<?php echo Gerance_Form::val( $entity['tva_taux'] ); ?>"
                               class="form-control text-end <?php echo Gerance_Form::field_class( $errors, 'tva_taux', '' ); ?>"
                               placeholder="8.1">
                        <?php Gerance_Form::field_error( $errors, 'tva_taux' ); ?>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Montant TTC (CHF) <span class="text-danger">*</span></label>
                        <input type="text" inputmode="decimal" name="montant_ttc" id="fact-ttc" required
                               value="<?php echo Gerance_Form::val( $entity['montant_ttc'] ); ?>"
                               class="form-control text-end fw-bold <?php echo Gerance_Form::field_class( $errors, 'montant_ttc', '' ); ?>"
                               placeholder="0.00">
                        <?php Gerance_Form::field_error( $errors, 'montant_ttc' ); ?>
                    </div>
                    <div class="col-md-4 d-flex align-items-end">
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="fact-calc-ttc">
                            ← Calculer TTC depuis HT + TVA
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Imputations</span>
                <span>
                    Somme :
                    <strong id="fact-imp-sum" class="gerance-pct-sum">0,00 %</strong>
                    <span class="text-muted">(cible : 100,00 %)</span>
                    &nbsp;·&nbsp;
                    Total imputé : <strong id="fact-imp-total" class="text-end">0,00 CHF</strong>
                </span>
            </div>
            <div class="card-body p-0">
                <table class="table mb-0 gerance-imp-table">
                    <thead>
                        <tr>
                            <th style="width:22%;">Libellé</th>
                            <th style="width:8%;" class="text-end">%</th>
                            <th style="width:10%;" class="text-end">Montant</th>
                            <th style="width:8%;" class="text-center">Récup.</th>
                            <th style="width:17%;">Clé de répartition</th>
                            <th style="width:15%;" class="text-center" title="Charge de flux : période de consommation couverte. Laisser vide pour une charge ponctuelle (rattachée à la date de facture).">Couverture — début</th>
                            <th style="width:15%;" class="text-center">Couverture — fin</th>
                            <th style="width:5%;"></th>
                        </tr>
                    </thead>
                    <tbody id="fact-imp-tbody">
                        <?php
                        if ( empty( $imputations_form ) ) {
                            // Une ligne vide pré-remplie à 100% pour faciliter le cas simple
                            $imputations_form = array(
                                array(
                                    'libelle' => '',
                                    'pourcentage' => 100,
                                    'recuperable' => 0,
                                    'cle_repartition_id' => null,
                                ),
                            );
                        }
                        foreach ( $imputations_form as $i => $imp ) :
                            $pct = (float) ( $imp['pourcentage'] ?? 0 );
                            $pct_disp = $pct > 0 ? rtrim( rtrim( number_format( $pct, 4, '.', '' ), '0' ), '.' ) : '';
                            if ( $pct_disp === '' ) $pct_disp = '0';
                            $err_libelle = isset( $errors[ 'imp_' . $i . '_libelle' ] );
                            $err_pct     = isset( $errors[ 'imp_' . $i . '_pourcentage' ] );
                            $err_periode = isset( $errors[ 'imp_' . $i . '_periode' ] );
                        ?>
                            <tr class="gerance-imp-row">
                                <td>
                                    <input type="text" name="imp[<?php echo $i; ?>][libelle]"
                                           value="<?php echo esc_attr( $imp['libelle'] ?? '' ); ?>"
                                           class="form-control form-control-sm<?php echo $err_libelle ? ' is-invalid' : ''; ?>"
                                           placeholder="Ex. Part charges">
                                </td>
                                <td>
                                    <div class="input-group input-group-sm">
                                        <input type="text" inputmode="decimal"
                                               name="imp[<?php echo $i; ?>][pourcentage]"
                                               value="<?php echo esc_attr( $pct_disp ); ?>"
                                               class="form-control text-end gerance-imp-pct<?php echo $err_pct ? ' is-invalid' : ''; ?>">
                                        <span class="input-group-text">%</span>
                                    </div>
                                </td>
                                <td class="text-end gerance-imp-amount align-middle">—</td>
                                <td class="text-center align-middle">
                                    <input type="checkbox" name="imp[<?php echo $i; ?>][recuperable]" value="1"
                                           class="form-check-input"
                                           <?php echo Gerance_Form::checked( 1, $imp['recuperable'] ?? 0 ); ?>>
                                </td>
                                <td>
                                    <select name="imp[<?php echo $i; ?>][cle_repartition_id]" class="form-select form-select-sm">
                                        <option value="">— Aucune —</option>
                                        <?php foreach ( $cles as $c ) :
                                            $cle_label = $c['nom'];
                                            if ( ! empty( $c['code'] ) ) $cle_label .= ' (' . $c['code'] . ')';
                                            if ( isset( $imm_map[ (int) $c['immeuble_id'] ] ) ) $cle_label .= ' — ' . $imm_map[ (int) $c['immeuble_id'] ];
                                        ?>
                                            <option value="<?php echo (int) $c['id']; ?>"
                                                <?php echo Gerance_Form::selected( $c['id'], $imp['cle_repartition_id'] ?? 0 ); ?>>
                                                <?php echo esc_html( $cle_label ); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                <td>
                                    <input type="date" name="imp[<?php echo $i; ?>][periode_debut]"
                                           value="<?php echo esc_attr( $imp['periode_debut'] ?? '' ); ?>"
                                           class="form-control form-control-sm<?php echo $err_periode ? ' is-invalid' : ''; ?>">
                                </td>
                                <td>
                                    <input type="date" name="imp[<?php echo $i; ?>][periode_fin]"
                                           value="<?php echo esc_attr( $imp['periode_fin'] ?? '' ); ?>"
                                           class="form-control form-control-sm<?php echo $err_periode ? ' is-invalid' : ''; ?>">
                                </td>
                                <td class="text-center align-middle">
                                    <button type="button" class="btn btn-sm btn-outline-danger gerance-imp-remove" title="Supprimer cette ligne">
                                        <i class="bi bi-x-lg"></i>
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <div class="card-footer">
                    <button type="button" class="btn btn-sm btn-outline-primary" id="fact-imp-add">
                        <i class="bi bi-plus-lg"></i> Ajouter une ligne d'imputation
                    </button>
                    <small class="text-muted ms-2">
                        Libellé descriptif. Récupérable = à refacturer aux locataires via décompte annuel.
                        Clé de répartition = pour ventiler ce montant entre biens lors du décompte.
                        <strong>Couverture</strong> = période de consommation d'une charge de flux (eau, gaz, électricité) :
                        la charge est alors répartie <em>prorata temporis</em> entre tous les décomptes que la période
                        chevauche. Laisser vide pour une charge ponctuelle (rattachée à la date de facture).
                    </small>
                </div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header">Scan PDF</div>
            <div class="card-body">
                <?php if ( ! empty( $entity['scan_path'] ) ) : ?>
                    <div class="alert alert-info d-flex align-items-center gap-3 mb-3">
                        <i class="bi bi-file-earmark-pdf fs-3"></i>
                        <div class="flex-grow-1">
                            <strong>Scan attaché</strong><br>
                            <a href="<?php echo esc_url( Gerance_Frontend::url( 'factures', 'scan', $id ) ); ?>" target="_blank">
                                Ouvrir le PDF
                            </a>
                            <span class="text-muted small ms-2"><?php echo esc_html( $entity['scan_path'] ); ?></span>
                        </div>
                    </div>
                    <label class="form-label">Remplacer par un nouveau scan</label>
                <?php else : ?>
                    <label class="form-label">Téléverser un scan PDF</label>
                <?php endif; ?>
                <input type="file" name="scan_pdf" accept="application/pdf,.pdf" class="form-control">
                <div class="form-text">PDF uniquement, max 10 Mo. Le fichier remplace le scan existant s'il y en a un.</div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header">Notes</div>
            <div class="card-body">
                <textarea name="notes" rows="3" class="form-control"
                          placeholder="Description de la prestation, observations, sinistre lié…"><?php echo Gerance_Form::ta( $entity['notes'] ); ?></textarea>
            </div>
        </div>

        <div class="gerance-form-actions">
            <button type="submit" class="btn btn-primary">
                <i class="bi bi-check-lg"></i> Enregistrer
            </button>
            <a href="<?php echo esc_url( $base_url ); ?>" class="btn btn-outline-secondary">Annuler</a>

            <?php if ( ! $is_new ) : ?>
                <button type="button"
                        class="btn btn-outline-danger ms-auto"
                        onclick="document.getElementById('gerance-delete-form-<?php echo (int) $id; ?>').submit();">
                    <i class="bi bi-trash"></i> Supprimer cette facture
                </button>
            <?php endif; ?>
        </div>
    </form>

    <?php if ( ! $is_new ) : ?>
        <form id="gerance-delete-form-<?php echo (int) $id; ?>"
              method="post"
              action="<?php echo esc_url( Gerance_Frontend::url( 'factures', 'supprimer', $id ) ); ?>"
              style="display:none;"
              onsubmit="return confirm('Supprimer définitivement cette facture, ses imputations et son scan PDF ?\n\nCette action est irréversible.');">
            <?php Gerance_Form::nonce_field( 'delete_facture_' . $id ); ?>
        </form>
    <?php endif; ?>

    <script>
    (function(){
        // Suggestion de catégorie depuis le type du fournisseur.
        // Ne s'applique que si la catégorie est encore sur « Automatique »
        // (valeur vide) : un choix manuel n'est jamais écrasé.
        var fSel = document.getElementById('facture-fournisseur');
        var cSel = document.getElementById('facture-categorie');
        if (fSel && cSel) {
            fSel.addEventListener('change', function(){
                if (cSel.value !== '') return; // choix manuel préservé
                var opt = fSel.options[fSel.selectedIndex];
                var type = opt ? (opt.getAttribute('data-type') || '') : '';
                if (type) {
                    var has = Array.prototype.some.call(cSel.options, function(o){ return o.value === type; });
                    if (has) cSel.value = type;
                }
            });
        }
    })();
    (function(){
        var tbody = document.getElementById('fact-imp-tbody');
        var addBtn = document.getElementById('fact-imp-add');
        var sumEl = document.getElementById('fact-imp-sum');
        var totEl = document.getElementById('fact-imp-total');
        var ttcInput = document.getElementById('fact-ttc');
        var htInput  = document.getElementById('fact-ht');
        var tvaInput = document.getElementById('fact-tva');
        var calcBtn  = document.getElementById('fact-calc-ttc');

        // Cles options HTML (pour cloner dans nouvelle ligne)
        var clesOptions = (function(){
            var first = tbody.querySelector('select[name$="[cle_repartition_id]"]');
            return first ? first.innerHTML : '<option value="">— Aucune —</option>';
        })();

        function parseNum(v) {
            if (!v) return 0;
            v = String(v).replace(/[\s'\u00a0]/g, '').replace(',', '.');
            var n = parseFloat(v);
            return isNaN(n) ? 0 : n;
        }
        function formatCHF(n) {
            return n.toFixed(2).replace('.', ',') + '\u00a0CHF';
        }
        function formatPct(n) {
            return n.toFixed(2).replace('.', ',') + '\u00a0%';
        }

        function recompute() {
            var ttc = parseNum(ttcInput.value);
            var totalPct = 0;
            var totalImp = 0;
            tbody.querySelectorAll('tr.gerance-imp-row').forEach(function(tr){
                var pctInput = tr.querySelector('.gerance-imp-pct');
                var amountCell = tr.querySelector('.gerance-imp-amount');
                var pct = parseNum(pctInput.value);
                var amount = (pct / 100) * ttc;
                totalPct += pct;
                totalImp += amount;
                amountCell.textContent = pct > 0 ? formatCHF(amount) : '—';
            });
            var ok = Math.abs(totalPct - 100) < 0.0001;
            sumEl.textContent = formatPct(totalPct);
            sumEl.classList.toggle('gerance-pct-ok', ok);
            sumEl.classList.toggle('gerance-pct-ko', !ok);
            totEl.textContent = formatCHF(totalImp);
        }

        function attachRowEvents(tr) {
            var pctInput = tr.querySelector('.gerance-imp-pct');
            if (pctInput) {
                pctInput.addEventListener('input', recompute);
                pctInput.addEventListener('blur', recompute);
            }
            var rmBtn = tr.querySelector('.gerance-imp-remove');
            if (rmBtn) {
                rmBtn.addEventListener('click', function(){
                    tr.remove();
                    recompute();
                });
            }
        }

        // Indexation des lignes (pour name[i][...])
        function nextIndex() {
            return tbody.querySelectorAll('tr.gerance-imp-row').length;
        }

        addBtn.addEventListener('click', function(){
            var i = nextIndex();
            var tr = document.createElement('tr');
            tr.className = 'gerance-imp-row';
            tr.innerHTML =
                '<td><input type="text" name="imp[' + i + '][libelle]" class="form-control form-control-sm" placeholder="Libellé"></td>' +
                '<td><div class="input-group input-group-sm">' +
                '  <input type="text" inputmode="decimal" name="imp[' + i + '][pourcentage]" value="0" class="form-control text-end gerance-imp-pct">' +
                '  <span class="input-group-text">%</span></div></td>' +
                '<td class="text-end gerance-imp-amount align-middle">—</td>' +
                '<td class="text-center align-middle">' +
                '  <input type="checkbox" name="imp[' + i + '][recuperable]" value="1" class="form-check-input"></td>' +
                '<td><select name="imp[' + i + '][cle_repartition_id]" class="form-select form-select-sm">' + clesOptions + '</select></td>' +
                '<td><input type="date" name="imp[' + i + '][periode_debut]" class="form-control form-control-sm"></td>' +
                '<td><input type="date" name="imp[' + i + '][periode_fin]" class="form-control form-control-sm"></td>' +
                '<td class="text-center align-middle"><button type="button" class="btn btn-sm btn-outline-danger gerance-imp-remove"><i class="bi bi-x-lg"></i></button></td>';
            tbody.appendChild(tr);
            attachRowEvents(tr);
            recompute();
        });

        // Init : attacher events aux lignes existantes
        tbody.querySelectorAll('tr.gerance-imp-row').forEach(attachRowEvents);
        ttcInput.addEventListener('input', recompute);
        ttcInput.addEventListener('blur', recompute);

        // Bouton "Calculer TTC depuis HT + TVA"
        if (calcBtn) {
            calcBtn.addEventListener('click', function(){
                var ht = parseNum(htInput.value);
                var tva = parseNum(tvaInput.value);
                if (ht > 0 && tva >= 0) {
                    var ttc = ht * (1 + tva / 100);
                    ttcInput.value = ttc.toFixed(2);
                    recompute();
                }
            });
        }

        recompute();
    })();
    </script>

    <?php
    return;
}

// ============================================================
// Liste des factures
// ============================================================

$filtres = array();
$f_fournisseur = isset( $_GET['fournisseur_id'] ) ? absint( $_GET['fournisseur_id'] ) : 0;
$f_immeuble    = isset( $_GET['immeuble_id'] ) ? absint( $_GET['immeuble_id'] ) : 0;
$f_statut      = isset( $_GET['statut'] ) ? sanitize_key( $_GET['statut'] ) : '';
$f_annee       = isset( $_GET['annee'] ) ? absint( $_GET['annee'] ) : 0;
$f_recherche   = isset( $_GET['q'] ) ? sanitize_text_field( $_GET['q'] ) : '';
if ( $f_fournisseur ) $filtres['fournisseur_id'] = $f_fournisseur;
if ( $f_immeuble )    $filtres['immeuble_id']    = $f_immeuble;
if ( $f_statut && isset( $statuts_facture[ $f_statut ] ) ) $filtres['statut'] = $f_statut;
if ( $f_annee )       $filtres['annee']          = $f_annee;
if ( $f_recherche )   $filtres['recherche']      = $f_recherche;

$factures = Gerance_DB::get_factures_enrichies( $filtres );
$fournisseurs = Gerance_DB::get_fournisseurs_tries();
$immeubles    = Gerance_DB::get_rows( 'immeubles', array(), 'nom ASC' );
$totaux       = Gerance_DB::totaux_factures( $filtres );

// Années disponibles
global $wpdb;
$annees_dispo = $wpdb->get_col(
    "SELECT DISTINCT YEAR(date_facture) AS y FROM " . Gerance_DB::table( 'factures' ) . " WHERE " . Gerance_Tenant::cond() . " ORDER BY y DESC"
);

// Comptage par statut
$nb_par_statut = array();
foreach ( array_keys( $statuts_facture ) as $s ) {
    $nb_par_statut[ $s ] = Gerance_DB::count( 'factures', array( 'statut' => $s ) );
}
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h2 class="mb-0">Factures fournisseurs</h2>
    <a href="<?php echo esc_url( Gerance_Frontend::url( 'factures', 'nouveau' ) ); ?>" class="btn btn-primary">
        <i class="bi bi-plus-lg"></i> Nouvelle facture
    </a>
</div>

<ul class="nav nav-pills mb-3 flex-wrap">
    <li class="nav-item">
        <a class="nav-link <?php echo $f_statut === '' ? 'active' : ''; ?>" href="<?php echo esc_url( $base_url ); ?>">
            Toutes <span class="badge bg-light text-dark ms-1"><?php echo array_sum( $nb_par_statut ); ?></span>
        </a>
    </li>
    <?php foreach ( $statuts_facture as $s_val => $s_lab ) :
        if ( $nb_par_statut[ $s_val ] === 0 && $f_statut !== $s_val ) continue;
        $cls_badge = $s_val === 'payee' ? 'bg-success'
                    : ( $s_val === 'en_attente' ? 'bg-warning text-dark'
                    : ( in_array( $s_val, array( 'contestee', 'annulee' ), true ) ? 'bg-danger' : 'bg-secondary' ) );
    ?>
        <li class="nav-item">
            <a class="nav-link <?php echo $f_statut === $s_val ? 'active' : ''; ?>"
               href="<?php echo esc_url( add_query_arg( 'statut', $s_val, $base_url ) ); ?>">
                <?php echo esc_html( $s_lab ); ?>
                <span class="badge <?php echo $cls_badge; ?> ms-1"><?php echo (int) $nb_par_statut[ $s_val ]; ?></span>
            </a>
        </li>
    <?php endforeach; ?>
</ul>

<div class="gerance-toolbar mb-3">
    <form method="get" action="<?php echo esc_url( $base_url ); ?>" class="row g-2 align-items-end mb-0 w-100">
        <?php if ( $f_statut ) : ?>
            <input type="hidden" name="statut" value="<?php echo esc_attr( $f_statut ); ?>">
        <?php endif; ?>
        <div class="col-md-3">
            <label class="form-label mb-1 small">Fournisseur</label>
            <select name="fournisseur_id" class="form-select form-select-sm" onchange="this.form.submit();">
                <option value="">— Tous —</option>
                <?php foreach ( $fournisseurs as $f ) : ?>
                    <option value="<?php echo (int) $f['id']; ?>"
                        <?php echo Gerance_Form::selected( $f['id'], $f_fournisseur ); ?>>
                        <?php echo esc_html( $f['raison_sociale'] ); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php if ( count( $immeubles ) > 1 ) : ?>
            <div class="col-md-3">
                <label class="form-label mb-1 small">Immeuble</label>
                <select name="immeuble_id" class="form-select form-select-sm" onchange="this.form.submit();">
                    <option value="">— Tous —</option>
                    <?php foreach ( $immeubles as $im ) : ?>
                        <option value="<?php echo (int) $im['id']; ?>"
                            <?php echo Gerance_Form::selected( $im['id'], $f_immeuble ); ?>>
                            <?php echo esc_html( $im['nom'] ); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>
        <div class="col-md-2">
            <label class="form-label mb-1 small">Année</label>
            <select name="annee" class="form-select form-select-sm" onchange="this.form.submit();">
                <option value="">— Toutes —</option>
                <?php foreach ( $annees_dispo as $y ) : ?>
                    <option value="<?php echo (int) $y; ?>"
                        <?php echo Gerance_Form::selected( $y, $f_annee ); ?>>
                        <?php echo (int) $y; ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label mb-1 small">Recherche</label>
            <input type="text" name="q" placeholder="N° facture, notes, fournisseur"
                   value="<?php echo esc_attr( $f_recherche ); ?>"
                   class="form-control form-control-sm">
        </div>
        <div class="col-md-1 d-flex gap-1">
            <button type="submit" class="btn btn-sm btn-outline-secondary">OK</button>
            <?php if ( $f_fournisseur || $f_immeuble || $f_annee || $f_recherche ) : ?>
                <a href="<?php echo esc_url( $base_url . ( $f_statut ? '?statut=' . urlencode( $f_statut ) : '' ) ); ?>" class="btn btn-sm btn-link" title="Réinitialiser">×</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<?php if ( ! empty( $factures ) ) : ?>
    <div class="row g-2 mb-3">
        <div class="col-md-4">
            <div class="border rounded p-2">
                <div class="text-muted small">Nombre de factures</div>
                <div class="fw-bold"><?php echo (int) $totaux['nb']; ?></div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="border rounded p-2">
                <div class="text-muted small">Total HT</div>
                <div class="fw-bold"><?php echo number_format( (float) $totaux['total_ht'], 2, ',', "\xc2\xa0" ); ?> CHF</div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="border rounded p-2 bg-light">
                <div class="text-muted small">Total TTC</div>
                <div class="fw-bold"><?php echo number_format( (float) $totaux['total_ttc'], 2, ',', "\xc2\xa0" ); ?> CHF</div>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php if ( empty( $factures ) ) : ?>
    <div class="alert alert-info">
        <?php if ( $f_fournisseur || $f_immeuble || $f_statut || $f_annee || $f_recherche ) : ?>
            Aucune facture ne correspond aux filtres.
        <?php else : ?>
            Aucune facture n'est encore enregistrée.
            <a href="<?php echo esc_url( Gerance_Frontend::url( 'factures', 'nouveau' ) ); ?>">Saisir la première</a>.
        <?php endif; ?>
    </div>
<?php else : ?>
    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Fournisseur</th>
                        <th>N° facture</th>
                        <th>Immeuble</th>
                        <th class="text-end">TTC</th>
                        <th>Statut</th>
                        <th class="text-center">Imp.</th>
                        <th class="text-center">PDF</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ( $factures as $f ) :
                        $cls = $f['statut'] === 'payee' ? 'bg-success'
                             : ( $f['statut'] === 'en_attente' ? 'bg-warning text-dark'
                             : ( in_array( $f['statut'], array( 'contestee', 'annulee' ), true ) ? 'bg-danger' : 'bg-secondary' ) );
                        $somme_imp = Gerance_DB::somme_imputations( $f['id'] );
                        $imp_ok = abs( $somme_imp - 100.0 ) < 0.0001;
                        $nb_imp = Gerance_DB::count_imputations_facture( $f['id'] );
                    ?>
                        <tr>
                            <td><?php echo esc_html( mysql2date( 'd.m.Y', $f['date_facture'] ) ); ?></td>
                            <td>
                                <a href="<?php echo esc_url( Gerance_Frontend::url( 'factures', 'modifier', $f['id'] ) ); ?>">
                                    <strong><?php echo esc_html( $f['fournisseur_nom'] ?? '—' ); ?></strong>
                                </a>
                                <?php
                                    $cat_key = ! empty( $f['categorie'] ) ? $f['categorie'] : ( $f['fournisseur_type'] ?? '' );
                                    if ( $cat_key ) :
                                        $cat_labels = Gerance_DB::categories_charge();
                                ?>
                                    <span class="badge bg-light text-dark border ms-1"><?php echo esc_html( $cat_labels[ $cat_key ] ?? $cat_key ); ?></span>
                                <?php endif; ?>
                                <?php if ( ! empty( $f['notes'] ) ) : ?>
                                    <div class="text-muted small">
                                        <?php echo esc_html( wp_trim_words( $f['notes'], 10, '…' ) ); ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ( ! empty( $f['n_facture'] ) ) : ?>
                                    <code><?php echo esc_html( $f['n_facture'] ); ?></code>
                                <?php else : ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo esc_html( $f['immeuble_nom'] ?? '—' ); ?></td>
                            <td class="text-end fw-bold"><?php echo number_format( (float) $f['montant_ttc'], 2, ',', "\xc2\xa0" ); ?></td>
                            <td><span class="badge <?php echo $cls; ?>"><?php echo esc_html( $statuts_facture[ $f['statut'] ] ?? $f['statut'] ); ?></span></td>
                            <td class="text-center">
                                <?php if ( $nb_imp === 0 ) : ?>
                                    <span class="badge bg-secondary" title="Aucune imputation">0</span>
                                <?php elseif ( $imp_ok ) : ?>
                                    <span class="badge bg-success" title="<?php echo (int) $nb_imp; ?> ligne(s), somme 100 %"><?php echo (int) $nb_imp; ?> ✓</span>
                                <?php else : ?>
                                    <span class="badge bg-warning text-dark" title="<?php echo (int) $nb_imp; ?> ligne(s), somme <?php echo number_format( $somme_imp, 2, ',', "\xc2\xa0" ); ?> %"><?php echo (int) $nb_imp; ?> ⚠</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <?php if ( ! empty( $f['scan_path'] ) ) : ?>
                                    <a href="<?php echo esc_url( Gerance_Frontend::url( 'factures', 'scan', $f['id'] ) ); ?>"
                                       target="_blank"
                                       title="Ouvrir le PDF">
                                        <i class="bi bi-file-earmark-pdf-fill text-danger fs-5"></i>
                                    </a>
                                <?php else : ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <a href="<?php echo esc_url( Gerance_Frontend::url( 'factures', 'modifier', $f['id'] ) ); ?>"
                                   class="btn btn-sm btn-outline-primary">
                                    <i class="bi bi-pencil"></i>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>
