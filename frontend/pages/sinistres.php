<?php
/**
 * Page Sinistres — Gestion des dossiers sinistres.
 *
 * Actions :
 *  /gerance/sinistres/                    → liste
 *  /gerance/sinistres/nouveau/            → formulaire création
 *  /gerance/sinistres/modifier/{id}/      → édition + détails dossier
 *  /gerance/sinistres/supprimer/{id}/     → POST suppression
 *  /gerance/sinistres/piece-upload/{id}/  → POST upload pièce
 *  /gerance/sinistres/piece-delete/{id}/  → POST suppression pièce
 *  /gerance/sinistres/courrier-add/{id}/  → POST ajout courrier (lien lettre)
 *
 * @package Gerance
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$action = Gerance_Frontend::current_action();
$id = Gerance_Frontend::current_id();
$base_url = Gerance_Frontend::url( 'sinistres' );

$types_sinistre = array(
    'degat_eau'    => 'Dégât d\'eau',
    'incendie'     => 'Incendie',
    'vol'          => 'Vol / cambriolage',
    'vandalisme'   => 'Vandalisme',
    'bris_glace'   => 'Bris de glace',
    'tempete'      => 'Tempête / grêle',
    'rc_tiers'     => 'Responsabilité civile (tiers lésé)',
    'rc_locataire' => 'Responsabilité civile (locataire fautif)',
    'electrique'   => 'Panne électrique / surchauffe',
    'chauffage'    => 'Panne chauffage',
    'autre'        => 'Autre',
);
$statuts_sinistre = array(
    'ouvert'      => array( 'label' => 'Ouvert', 'cls' => 'bg-warning text-dark' ),
    'declare'     => array( 'label' => 'Déclaré à l\'assureur', 'cls' => 'bg-info' ),
    'instruction' => array( 'label' => 'En instruction', 'cls' => 'bg-primary' ),
    'expertise'   => array( 'label' => 'Expertise en cours', 'cls' => 'bg-primary' ),
    'accepte'     => array( 'label' => 'Pris en charge', 'cls' => 'bg-success' ),
    'partiel'     => array( 'label' => 'Pris en charge partiellement', 'cls' => 'bg-success' ),
    'refuse'      => array( 'label' => 'Refusé', 'cls' => 'bg-danger' ),
    'conteste'    => array( 'label' => 'En contestation', 'cls' => 'bg-danger' ),
    'clos'        => array( 'label' => 'Clos', 'cls' => 'bg-secondary' ),
);
$types_piece = array(
    'photo'      => 'Photo des dommages',
    'devis'      => 'Devis de remise en état',
    'facture'    => 'Facture de réparation',
    'expertise'  => 'Rapport d\'expertise',
    'plainte'    => 'Plainte pénale',
    'temoignage' => 'Témoignage',
    'courrier'   => 'Courrier reçu',
    'autre'      => 'Autre',
);

// ============================================================
// Traitements POST
// ============================================================

if ( Gerance_Form::is_post() ) {

    // -- Suppression dossier ---
    if ( $action === 'supprimer' && $id ) {
        Gerance_Form::verify_nonce( 'delete_sinistre_' . $id, $base_url );
        global $wpdb;
        Gerance_DB::delete_where( 'sinistres_courriers', array( 'sinistre_id' => $id ) );
        Gerance_DB::delete_where( 'sinistres_pieces', array( 'sinistre_id' => $id ) );
        Gerance_DB::delete( 'sinistres', $id );
        Gerance_Flash::success( 'Dossier sinistre supprimé.' );
        wp_safe_redirect( $base_url );
        exit;
    }

    // -- Upload de pièce ---
    if ( $action === 'piece-upload' && $id ) {
        Gerance_Form::verify_nonce( 'upload_piece_' . $id, Gerance_Frontend::url( 'sinistres', 'modifier', $id ) );
        if ( ! empty( $_FILES['piece_fichier']['tmp_name'] ) ) {
            $up = gerance_uploads_dir();
            $sub = $up . '/sinistres/' . $id;
            if ( ! is_dir( $sub ) ) wp_mkdir_p( $sub );

            // Utilisation de wp_handle_upload() pour passer par les sécurités WordPress
            // (vérification MIME, anti-malware, sanitization).
            // Redirection de l'upload vers notre sous-dossier dédié via filter.
            if ( ! function_exists( 'wp_handle_upload' ) ) {
                require_once ABSPATH . 'wp-admin/includes/file.php';
            }
            $custom_dir = function( $dirs ) use ( $sub ) {
                $dirs['path'] = $sub;
                $dirs['url']  = '';
                $dirs['subdir'] = '';
                return $dirs;
            };
            add_filter( 'upload_dir', $custom_dir );
            $upload_overrides = array(
                'test_form' => false,
                'mimes'     => array(
                    'pdf'  => 'application/pdf',
                    'jpg|jpeg' => 'image/jpeg',
                    'png'  => 'image/png',
                    'doc'  => 'application/msword',
                    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                ),
            );
            $movefile = wp_handle_upload( $_FILES['piece_fichier'], $upload_overrides );
            remove_filter( 'upload_dir', $custom_dir );

            if ( $movefile && empty( $movefile['error'] ) ) {
                $orig_name = sanitize_file_name( $_FILES['piece_fichier']['name'] );
                Gerance_DB::insert( 'sinistres_pieces', array(
                    'sinistre_id'    => $id,
                    'type'           => Gerance_Form::post( 'type', 'autre' ),
                    'libelle'        => Gerance_Form::post( 'libelle', $orig_name ),
                    'fichier_chemin' => $movefile['file'],
                    'fichier_mime'   => $movefile['type'] ?? '',
                    'fichier_taille' => (int) ( $_FILES['piece_fichier']['size'] ?? 0 ),
                    'date_piece'     => Gerance_Form::post_date( 'date_piece' ) ?: date( 'Y-m-d' ),
                    'montant'        => Gerance_Form::post( 'montant' ) ? (float) Gerance_Form::post( 'montant' ) : null,
                    'note'           => Gerance_Form::post_textarea( 'note' ),
                ) );
                Gerance_Flash::success( 'Pièce jointe ajoutée.' );
            } else {
                $err_msg = $movefile['error'] ?? 'Échec du téléversement.';
                Gerance_Flash::error( 'Échec du téléversement : ' . esc_html( $err_msg ) );
            }
        }
        wp_safe_redirect( Gerance_Frontend::url( 'sinistres', 'modifier', $id ) . '#pieces' );
        exit;
    }

    // -- Suppression d'une pièce ---
    if ( $action === 'piece-delete' && $id ) {
        Gerance_Form::verify_nonce( 'delete_piece_' . $id, $base_url );
        $piece = Gerance_DB::get_row( 'sinistres_pieces', $id );
        if ( $piece ) {
            $sinistre_id = (int) $piece['sinistre_id'];
            if ( ! empty( $piece['fichier_chemin'] ) && file_exists( $piece['fichier_chemin'] ) ) {
                @unlink( $piece['fichier_chemin'] );
            }
            Gerance_DB::delete( 'sinistres_pieces', $id );
            Gerance_Flash::success( 'Pièce supprimée.' );
            wp_safe_redirect( Gerance_Frontend::url( 'sinistres', 'modifier', $sinistre_id ) . '#pieces' );
            exit;
        }
        wp_safe_redirect( $base_url );
        exit;
    }

    // -- Création / Modification dossier ---
    if ( $action === 'nouveau' || ( $action === 'modifier' && $id ) ) {
        $is_new = $action === 'nouveau';
        Gerance_Form::verify_nonce( $is_new ? 'save_sinistre_new' : 'save_sinistre_' . $id, $base_url );

        $data = array(
            'reference_interne'    => Gerance_Form::post( 'reference_interne' ),
            'reference_assureur'   => Gerance_Form::post( 'reference_assureur' ),
            'type'                 => Gerance_Form::post( 'type', 'autre' ),
            'immeuble_id'          => Gerance_Form::post_int( 'immeuble_id' ) ?: null,
            'bien_id'              => Gerance_Form::post_int( 'bien_id' ) ?: null,
            'bail_id'              => Gerance_Form::post_int( 'bail_id' ) ?: null,
            'assureur_nom'         => Gerance_Form::post( 'assureur_nom' ),
            'assureur_adresse'     => Gerance_Form::post_textarea( 'assureur_adresse' ),
            'n_police'             => Gerance_Form::post( 'n_police' ),
            'date_survenance'      => Gerance_Form::post_date( 'date_survenance' ),
            'date_constat'         => Gerance_Form::post_date( 'date_constat' ),
            'date_declaration'     => Gerance_Form::post_date( 'date_declaration' ),
            'titre'                => Gerance_Form::post( 'titre' ),
            'description'          => Gerance_Form::post_textarea( 'description' ),
            'cause_presumee'       => Gerance_Form::post_textarea( 'cause_presumee' ),
            'circonstances'        => Gerance_Form::post_textarea( 'circonstances' ),
            'tiers_responsable'    => Gerance_Form::post( 'tiers_responsable' ),
            'tiers_assurance'      => Gerance_Form::post( 'tiers_assurance' ),
            'estimation_dommages'  => Gerance_Form::post( 'estimation_dommages' ) ? (float) Gerance_Form::post( 'estimation_dommages' ) : null,
            'franchise'            => Gerance_Form::post( 'franchise' ) ? (float) Gerance_Form::post( 'franchise' ) : null,
            'montant_remboursement' => Gerance_Form::post( 'montant_remboursement' ) ? (float) Gerance_Form::post( 'montant_remboursement' ) : null,
            'reste_a_charge'       => Gerance_Form::post( 'reste_a_charge' ) ? (float) Gerance_Form::post( 'reste_a_charge' ) : null,
            'statut'               => Gerance_Form::post( 'statut', 'ouvert' ),
            'notes'                => Gerance_Form::post_textarea( 'notes' ),
        );

        $errors = array();
        if ( empty( $data['titre'] ) ) $errors['titre'] = 'Titre/résumé requis.';
        if ( empty( $data['date_survenance'] ) ) $errors['date_survenance'] = 'Date de survenance requise.';

        // Référence interne auto si vide : SIN-AAAAMMDD-NN
        if ( $is_new && empty( $data['reference_interne'] ) ) {
            $base_ref = 'SIN-' . date( 'Ymd', strtotime( $data['date_survenance'] ?: 'now' ) );
            global $wpdb;
            $existing = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(*) FROM " . Gerance_DB::table( 'sinistres' ) . " WHERE reference_interne LIKE %s" . Gerance_Tenant::clause(),
                $base_ref . '%'
            ) );
            $data['reference_interne'] = $base_ref . '-' . str_pad( $existing + 1, 2, '0', STR_PAD_LEFT );
        }

        if ( empty( $errors ) ) {
            if ( $is_new ) {
                $new_id = Gerance_DB::insert( 'sinistres', $data );
                Gerance_Flash::success( 'Dossier sinistre créé. Référence : ' . $data['reference_interne'] );
                wp_safe_redirect( Gerance_Frontend::url( 'sinistres', 'modifier', $new_id ) );
                exit;
            } else {
                Gerance_DB::update( 'sinistres', $id, $data );
                Gerance_Flash::success( 'Dossier mis à jour.' );
                wp_safe_redirect( Gerance_Frontend::url( 'sinistres', 'modifier', $id ) );
                exit;
            }
        }
    }
}

// ============================================================
// Action : nouveau / modifier
// ============================================================

if ( $action === 'nouveau' || ( $action === 'modifier' && $id ) ) {
    $is_new = $action === 'nouveau';
    if ( $is_new ) {
        $sinistre = array(
            'reference_interne' => '', 'reference_assureur' => '', 'type' => 'autre',
            'immeuble_id' => null, 'bien_id' => null, 'bail_id' => null,
            'assureur_nom' => '', 'assureur_adresse' => '', 'n_police' => '',
            'date_survenance' => date( 'Y-m-d' ), 'date_constat' => date( 'Y-m-d' ), 'date_declaration' => '',
            'titre' => '', 'description' => '', 'cause_presumee' => '', 'circonstances' => '',
            'tiers_responsable' => '', 'tiers_assurance' => '',
            'estimation_dommages' => null, 'franchise' => null,
            'montant_remboursement' => null, 'reste_a_charge' => null,
            'statut' => 'ouvert', 'notes' => '',
        );
    } else {
        $sinistre = Gerance_DB::get_row( 'sinistres', $id );
        if ( ! $sinistre ) {
            Gerance_Flash::error( 'Dossier introuvable.' );
            wp_safe_redirect( $base_url );
            exit;
        }
    }
    if ( isset( $data ) && is_array( $data ) ) {
        $sinistre = array_merge( $sinistre, $data );
    }
    $errors = isset( $errors ) ? $errors : array();

    $immeubles = Gerance_DB::get_rows( 'immeubles', array(), 'nom ASC' );
    $biens = Gerance_DB::get_rows( 'biens', array(), 'n_interne ASC' );
    $baux = Gerance_DB::get_rows( 'baux', array(), 'date_entree DESC' );

    // Pièces et courriers liés (si existant)
    $pieces = array(); $courriers = array();
    if ( ! $is_new ) {
        global $wpdb;
        $pieces = $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM " . Gerance_DB::table( 'sinistres_pieces' ) . " WHERE sinistre_id = %d" . Gerance_Tenant::clause() . " ORDER BY date_piece DESC, id DESC", $id
        ), ARRAY_A );
        $courriers = $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM " . Gerance_DB::table( 'sinistres_courriers' ) . " WHERE sinistre_id = %d" . Gerance_Tenant::clause() . " ORDER BY date_courrier DESC, id DESC", $id
        ), ARRAY_A );
    }

    $form_action = $is_new ? Gerance_Frontend::url( 'sinistres', 'nouveau' ) : Gerance_Frontend::url( 'sinistres', 'modifier', $id );
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h2 class="mb-0">
        <?php echo $is_new ? 'Nouveau dossier sinistre' : 'Dossier : ' . esc_html( $sinistre['titre'] ); ?>
        <?php if ( ! $is_new ) :
            $st = $statuts_sinistre[ $sinistre['statut'] ] ?? array( 'label' => $sinistre['statut'], 'cls' => 'bg-secondary' );
        ?>
            <span class="badge <?php echo esc_attr( $st['cls'] ); ?> ms-2 align-middle" style="font-size: 0.5em;">
                <?php echo esc_html( $st['label'] ); ?>
            </span>
            <small class="text-muted ms-2"><code><?php echo esc_html( $sinistre['reference_interne'] ); ?></code></small>
        <?php endif; ?>
    </h2>
    <a href="<?php echo esc_url( $base_url ); ?>" class="btn btn-sm btn-outline-secondary">
        <i class="bi bi-arrow-left"></i> Retour à la liste
    </a>
</div>

<form method="post" action="<?php echo esc_url( $form_action ); ?>">
    <?php Gerance_Form::nonce_field( $is_new ? 'save_sinistre_new' : 'save_sinistre_' . $id ); ?>

    <ul class="nav nav-tabs mb-3" role="tablist">
        <li class="nav-item"><a class="nav-link active" data-bs-toggle="tab" href="#tab-info">Informations</a></li>
        <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#tab-assurance">Assurance</a></li>
        <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#tab-description">Description</a></li>
        <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#tab-financier">Financier</a></li>
        <?php if ( ! $is_new ) : ?>
            <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#tab-pieces">Pièces (<?php echo count( $pieces ); ?>)</a></li>
            <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#tab-courriers">Courriers (<?php echo count( $courriers ); ?>)</a></li>
        <?php endif; ?>
    </ul>

    <div class="tab-content">

        <!-- TAB : INFOS -->
        <div id="tab-info" class="tab-pane fade show active">
            <div class="card mb-3">
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-8">
                            <label class="form-label">Titre / Résumé court <span class="text-danger">*</span></label>
                            <input type="text" name="titre" required maxlength="255"
                                   value="<?php echo Gerance_Form::val( $sinistre['titre'] ); ?>"
                                   class="form-control <?php echo Gerance_Form::field_class( $errors, 'titre', '' ); ?>"
                                   placeholder="Ex : Dégât d'eau cuisine 1er étage, infiltration plafond">
                            <?php Gerance_Form::field_error( $errors, 'titre' ); ?>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Type de sinistre</label>
                            <select name="type" class="form-select">
                                <?php foreach ( $types_sinistre as $k => $v ) : ?>
                                    <option value="<?php echo esc_attr( $k ); ?>" <?php echo Gerance_Form::selected( $k, $sinistre['type'] ); ?>>
                                        <?php echo esc_html( $v ); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Date de survenance <span class="text-danger">*</span></label>
                            <input type="date" name="date_survenance" required
                                   value="<?php echo Gerance_Form::val( $sinistre['date_survenance'] ); ?>"
                                   class="form-control <?php echo Gerance_Form::field_class( $errors, 'date_survenance', '' ); ?>">
                            <?php Gerance_Form::field_error( $errors, 'date_survenance' ); ?>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Date de constat</label>
                            <input type="date" name="date_constat"
                                   value="<?php echo Gerance_Form::val( $sinistre['date_constat'] ); ?>"
                                   class="form-control">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Date de déclaration à l'assureur</label>
                            <input type="date" name="date_declaration"
                                   value="<?php echo Gerance_Form::val( $sinistre['date_declaration'] ); ?>"
                                   class="form-control">
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Immeuble concerné</label>
                            <select name="immeuble_id" class="form-select">
                                <option value="">— Aucun —</option>
                                <?php foreach ( $immeubles as $im ) : ?>
                                    <option value="<?php echo (int) $im['id']; ?>" <?php echo Gerance_Form::selected( $im['id'], $sinistre['immeuble_id'] ); ?>>
                                        <?php echo esc_html( $im['nom'] ); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Bien spécifique</label>
                            <select name="bien_id" class="form-select">
                                <option value="">— Aucun —</option>
                                <?php foreach ( $biens as $b ) : ?>
                                    <option value="<?php echo (int) $b['id']; ?>" <?php echo Gerance_Form::selected( $b['id'], $sinistre['bien_id'] ); ?>>
                                        <?php echo esc_html( $b['designation'] ); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Bail concerné (si locataire impliqué)</label>
                            <select name="bail_id" class="form-select">
                                <option value="">— Aucun —</option>
                                <?php foreach ( $baux as $ba ) :
                                    $bail_label = '#' . $ba['id'];
                                    $bien_ba = Gerance_DB::get_row( 'biens', $ba['bien_id'] );
                                    if ( $bien_ba ) $bail_label = $bien_ba['designation'] ?? $bail_label;
                                ?>
                                    <option value="<?php echo (int) $ba['id']; ?>" <?php echo Gerance_Form::selected( $ba['id'], $sinistre['bail_id'] ); ?>>
                                        <?php echo esc_html( $bail_label ); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Référence interne</label>
                            <input type="text" name="reference_interne"
                                   value="<?php echo Gerance_Form::val( $sinistre['reference_interne'] ); ?>"
                                   class="form-control"
                                   placeholder="Auto-générée : SIN-YYYYMMDD-NN">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Statut</label>
                            <select name="statut" class="form-select">
                                <?php foreach ( $statuts_sinistre as $k => $info ) : ?>
                                    <option value="<?php echo esc_attr( $k ); ?>" <?php echo Gerance_Form::selected( $k, $sinistre['statut'] ); ?>>
                                        <?php echo esc_html( $info['label'] ); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-12">
                            <label class="form-label">Notes internes (non transmises)</label>
                            <textarea name="notes" rows="2" class="form-control"><?php echo Gerance_Form::ta( $sinistre['notes'] ); ?></textarea>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- TAB : ASSURANCE -->
        <div id="tab-assurance" class="tab-pane fade">
            <div class="card mb-3">
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Compagnie d'assurance</label>
                            <input type="text" name="assureur_nom"
                                   value="<?php echo Gerance_Form::val( $sinistre['assureur_nom'] ); ?>"
                                   class="form-control"
                                   placeholder="Ex : nom de votre compagnie d'assurance">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Numéro de police</label>
                            <input type="text" name="n_police"
                                   value="<?php echo Gerance_Form::val( $sinistre['n_police'] ); ?>"
                                   class="form-control">
                        </div>

                        <div class="col-12">
                            <label class="form-label">Adresse de l'assureur (pour les courriers)</label>
                            <textarea name="assureur_adresse" rows="3" class="form-control"
                                      placeholder="Service sinistres&#10;Rue Untel 12&#10;1000 Lausanne"><?php echo Gerance_Form::ta( $sinistre['assureur_adresse'] ); ?></textarea>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Référence attribuée par l'assureur</label>
                            <input type="text" name="reference_assureur"
                                   value="<?php echo Gerance_Form::val( $sinistre['reference_assureur'] ); ?>"
                                   class="form-control"
                                   placeholder="Réf. communiquée après déclaration">
                        </div>

                        <hr class="my-3">
                        <h6 class="text-muted">Tiers impliqués (si applicable)</h6>
                        <div class="col-md-6">
                            <label class="form-label">Tiers responsable</label>
                            <input type="text" name="tiers_responsable"
                                   value="<?php echo Gerance_Form::val( $sinistre['tiers_responsable'] ); ?>"
                                   class="form-control"
                                   placeholder="Nom, fonction (entrepreneur, voisin, etc.)">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Assurance du tiers</label>
                            <input type="text" name="tiers_assurance"
                                   value="<?php echo Gerance_Form::val( $sinistre['tiers_assurance'] ); ?>"
                                   class="form-control"
                                   placeholder="Compagnie + n° police si connus">
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- TAB : DESCRIPTION -->
        <div id="tab-description" class="tab-pane fade">
            <div class="card mb-3">
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">Description des dommages</label>
                            <textarea name="description" rows="6" class="form-control"
                                      placeholder="Décrire précisément : nature des dommages, localisation, étendue, éléments touchés..."><?php echo Gerance_Form::ta( $sinistre['description'] ); ?></textarea>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Cause présumée</label>
                            <textarea name="cause_presumee" rows="3" class="form-control"
                                      placeholder="Origine probable du sinistre (rupture canalisation, court-circuit, geste de tiers...)"><?php echo Gerance_Form::ta( $sinistre['cause_presumee'] ); ?></textarea>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Circonstances</label>
                            <textarea name="circonstances" rows="3" class="form-control"
                                      placeholder="Comment le sinistre a été découvert, qui était présent, contexte particulier..."><?php echo Gerance_Form::ta( $sinistre['circonstances'] ); ?></textarea>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- TAB : FINANCIER -->
        <div id="tab-financier" class="tab-pane fade">
            <div class="card mb-3">
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label">Estimation initiale des dommages (CHF)</label>
                            <input type="number" step="0.01" name="estimation_dommages"
                                   value="<?php echo $sinistre['estimation_dommages'] !== null ? esc_attr( $sinistre['estimation_dommages'] ) : ''; ?>"
                                   class="form-control text-end">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Franchise (CHF)</label>
                            <input type="number" step="0.01" name="franchise"
                                   value="<?php echo $sinistre['franchise'] !== null ? esc_attr( $sinistre['franchise'] ) : ''; ?>"
                                   class="form-control text-end">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Remboursement reçu (CHF)</label>
                            <input type="number" step="0.01" name="montant_remboursement"
                                   value="<?php echo $sinistre['montant_remboursement'] !== null ? esc_attr( $sinistre['montant_remboursement'] ) : ''; ?>"
                                   class="form-control text-end">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Reste à charge propriétaire (CHF)</label>
                            <input type="number" step="0.01" name="reste_a_charge"
                                   value="<?php echo $sinistre['reste_a_charge'] !== null ? esc_attr( $sinistre['reste_a_charge'] ) : ''; ?>"
                                   class="form-control text-end">
                        </div>
                    </div>
                    <div class="alert alert-info small mt-3 mb-0">
                        Astuce : <strong>reste à charge = franchise + (estimation − remboursement)</strong> si le remboursement couvre tout sauf la franchise.
                    </div>
                </div>
            </div>
        </div>

        <?php if ( ! $is_new ) : ?>
        <!-- TAB : PIÈCES -->
        <div id="tab-pieces" class="tab-pane fade">
            <div class="card mb-3">
                <div class="card-header"><strong>Pièces jointes au dossier</strong></div>
                <?php if ( empty( $pieces ) ) : ?>
                    <div class="card-body">
                        <p class="text-muted mb-0">Aucune pièce jointe pour ce dossier. Ajoutez-en via le formulaire ci-dessous.</p>
                    </div>
                <?php else : ?>
                    <div class="table-responsive">
                        <table class="table table-sm mb-0 align-middle">
                            <thead>
                                <tr>
                                    <th>Type</th>
                                    <th>Libellé</th>
                                    <th>Date</th>
                                    <th class="text-end">Montant</th>
                                    <th>Fichier</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ( $pieces as $p ) : ?>
                                    <tr>
                                        <td><span class="badge bg-secondary"><?php echo esc_html( $types_piece[ $p['type'] ] ?? $p['type'] ); ?></span></td>
                                        <td><?php echo esc_html( $p['libelle'] ); ?>
                                            <?php if ( $p['note'] ) : ?>
                                                <div class="small text-muted"><?php echo esc_html( $p['note'] ); ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo $p['date_piece'] ? esc_html( mysql2date( 'd.m.Y', $p['date_piece'] ) ) : '—'; ?></td>
                                        <td class="text-end"><?php echo $p['montant'] !== null ? number_format( (float) $p['montant'], 2, ',', "\xc2\xa0" ) : '—'; ?></td>
                                        <td>
                                            <small class="text-muted"><?php echo esc_html( basename( $p['fichier_chemin'] ?? '' ) ); ?></small>
                                            <?php if ( $p['fichier_taille'] ) : ?>
                                                <span class="small text-muted">(<?php echo size_format( $p['fichier_taille'] ); ?>)</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end">
                                            <form method="post" action="<?php echo esc_url( Gerance_Frontend::url( 'sinistres', 'piece-delete', $p['id'] ) ); ?>"
                                                  style="display:inline-block;"
                                                  onsubmit="return confirm('Supprimer cette pièce ?');">
                                                <?php Gerance_Form::nonce_field( 'delete_piece_' . $p['id'] ); ?>
                                                <button type="submit" class="btn btn-sm btn-outline-danger">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Formulaire d'ajout de pièce (POST direct, pas dans le form parent) -->
            <div class="card mb-3">
                <div class="card-header"><strong><i class="bi bi-paperclip"></i> Ajouter une pièce</strong></div>
                <div class="card-body">
                    <p class="text-muted small">Joindre photo, devis, facture, expertise, plainte pénale, etc. Limite 10 Mo par pièce.</p>
                    <p class="alert alert-warning small mb-0">
                        Note : ce formulaire d'upload doit être soumis séparément du formulaire de dossier ci-dessus.
                        Pour ajouter une pièce, <a href="#upload-piece-form" onclick="document.getElementById('upload-piece-form').scrollIntoView();return false;">cliquez ici</a>.
                    </p>
                </div>
            </div>
        </div>

        <!-- TAB : COURRIERS -->
        <div id="tab-courriers" class="tab-pane fade">
            <div class="card mb-3">
                <div class="card-header"><strong>Courriers échangés</strong></div>
                <?php if ( empty( $courriers ) ) : ?>
                    <div class="card-body">
                        <p class="text-muted mb-0">Aucun courrier enregistré pour ce dossier. Utilisez les modèles de courriers sinistres dans la section <strong>Lettres-types > Sinistres</strong> pour générer une déclaration, un suivi ou une contestation. L'historique des courriers générés est automatiquement tracé dans la table dédiée.</p>
                    </div>
                <?php else : ?>
                    <ul class="list-group list-group-flush">
                        <?php foreach ( $courriers as $c ) : ?>
                            <li class="list-group-item">
                                <div class="d-flex justify-content-between">
                                    <div>
                                        <strong><?php echo esc_html( $c['objet'] ); ?></strong>
                                        <div class="small text-muted">
                                            <?php echo $c['date_courrier'] ? esc_html( mysql2date( 'd.m.Y', $c['date_courrier'] ) ) : '—'; ?>
                                            · <?php echo esc_html( $c['sens'] === 'envoye' ? 'Envoyé' : 'Reçu' ); ?>
                                            · <?php echo esc_html( $c['modele_slug'] ); ?>
                                        </div>
                                    </div>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <div class="card-footer text-center">
                    <a href="<?php echo esc_url( Gerance_Frontend::url( 'lettres' ) ); ?>" class="btn btn-sm btn-primary">
                        <i class="bi bi-envelope-paper"></i> Aller aux Lettres-types &gt; Sinistres
                    </a>
                </div>
            </div>
        </div>
        <?php endif; ?>

    </div>

    <div class="d-flex gap-2 mb-3">
        <button type="submit" class="btn btn-primary">
            <i class="bi bi-save"></i> <?php echo $is_new ? 'Créer le dossier' : 'Enregistrer'; ?>
        </button>
        <a href="<?php echo esc_url( $base_url ); ?>" class="btn btn-outline-secondary">Retour</a>

        <?php if ( ! $is_new ) : ?>
            <div class="ms-auto">
                <form method="post" action="<?php echo esc_url( Gerance_Frontend::url( 'sinistres', 'supprimer', $id ) ); ?>"
                      style="display:inline-block;"
                      onsubmit="return confirm('Supprimer définitivement ce dossier et tous ses éléments liés ?');">
                    <?php Gerance_Form::nonce_field( 'delete_sinistre_' . $id ); ?>
                    <button type="submit" class="btn btn-outline-danger">
                        <i class="bi bi-trash"></i> Supprimer le dossier
                    </button>
                </form>
            </div>
        <?php endif; ?>
    </div>
</form>

<?php if ( ! $is_new ) : ?>
    <!-- Formulaire séparé pour upload de pièce (multipart) -->
    <div id="upload-piece-form" class="card mb-3">
        <div class="card-header"><strong><i class="bi bi-cloud-upload"></i> Téléverser une pièce</strong></div>
        <div class="card-body">
            <form method="post" enctype="multipart/form-data"
                  action="<?php echo esc_url( Gerance_Frontend::url( 'sinistres', 'piece-upload', $id ) ); ?>">
                <?php Gerance_Form::nonce_field( 'upload_piece_' . $id ); ?>
                <div class="row g-3 align-items-end">
                    <div class="col-md-3">
                        <label class="form-label">Type</label>
                        <select name="type" class="form-select form-select-sm">
                            <?php foreach ( $types_piece as $k => $v ) : ?>
                                <option value="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $v ); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Libellé</label>
                        <input type="text" name="libelle" class="form-control form-control-sm" placeholder="Optionnel — sinon nom de fichier">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Date</label>
                        <input type="date" name="date_piece" value="<?php echo date( 'Y-m-d' ); ?>" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Montant si applicable (CHF)</label>
                        <input type="number" step="0.01" name="montant" class="form-control form-control-sm text-end">
                    </div>
                    <div class="col-md-9">
                        <label class="form-label">Fichier (max 10 Mo)</label>
                        <input type="file" name="piece_fichier" required class="form-control form-control-sm">
                    </div>
                    <div class="col-md-3">
                        <button type="submit" class="btn btn-primary w-100">
                            <i class="bi bi-upload"></i> Téléverser
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<?php
    return;
}

// ============================================================
// Liste des dossiers sinistres
// ============================================================

global $wpdb;
$sinistres = $wpdb->get_results(
    "SELECT s.*, im.nom AS immeuble_nom, b.designation AS bien_designation
       FROM " . Gerance_DB::table( 'sinistres' ) . " s
       LEFT JOIN " . Gerance_DB::table( 'immeubles' ) . " im ON im.id = s.immeuble_id
       LEFT JOIN " . Gerance_DB::table( 'biens' ) . " b ON b.id = s.bien_id
      WHERE " . Gerance_Tenant::cond( 's' ) . "
      ORDER BY s.date_survenance DESC, s.id DESC",
    ARRAY_A
);
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h2 class="mb-0">Dossiers sinistres</h2>
    <a href="<?php echo esc_url( Gerance_Frontend::url( 'sinistres', 'nouveau' ) ); ?>" class="btn btn-primary">
        <i class="bi bi-plus-lg"></i> Nouveau dossier
    </a>
</div>

<?php if ( empty( $sinistres ) ) : ?>
    <div class="alert alert-info">
        Aucun dossier sinistre enregistré.
        <a href="<?php echo esc_url( Gerance_Frontend::url( 'sinistres', 'nouveau' ) ); ?>">Créer le premier dossier</a>.
    </div>
<?php else : ?>
    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead>
                    <tr>
                        <th>Référence</th>
                        <th>Date</th>
                        <th>Type</th>
                        <th>Titre</th>
                        <th>Immeuble / Bien</th>
                        <th class="text-end">Estimation</th>
                        <th>Statut</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ( $sinistres as $s ) :
                        $st = $statuts_sinistre[ $s['statut'] ] ?? array( 'label' => $s['statut'], 'cls' => 'bg-secondary' );
                    ?>
                        <tr>
                            <td><code class="small"><?php echo esc_html( $s['reference_interne'] ); ?></code>
                                <?php if ( $s['reference_assureur'] ) : ?>
                                    <div class="small text-muted">Ass: <?php echo esc_html( $s['reference_assureur'] ); ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?php echo $s['date_survenance'] ? esc_html( mysql2date( 'd.m.Y', $s['date_survenance'] ) ) : '—'; ?></td>
                            <td><span class="badge bg-light text-dark"><?php echo esc_html( $types_sinistre[ $s['type'] ] ?? $s['type'] ); ?></span></td>
                            <td>
                                <a href="<?php echo esc_url( Gerance_Frontend::url( 'sinistres', 'modifier', $s['id'] ) ); ?>">
                                    <strong><?php echo esc_html( $s['titre'] ); ?></strong>
                                </a>
                            </td>
                            <td>
                                <?php if ( $s['immeuble_nom'] ) : ?>
                                    <?php echo esc_html( $s['immeuble_nom'] ); ?>
                                <?php endif; ?>
                                <?php if ( $s['bien_designation'] ) : ?>
                                    <div class="small text-muted"><?php echo esc_html( $s['bien_designation'] ); ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="text-end"><?php echo $s['estimation_dommages'] !== null ? number_format( (float) $s['estimation_dommages'], 2, ',', "\xc2\xa0" ) : '—'; ?></td>
                            <td><span class="badge <?php echo esc_attr( $st['cls'] ); ?>"><?php echo esc_html( $st['label'] ); ?></span></td>
                            <td class="text-end">
                                <a href="<?php echo esc_url( Gerance_Frontend::url( 'sinistres', 'modifier', $s['id'] ) ); ?>"
                                   class="btn btn-sm btn-outline-primary">
                                    <i class="bi bi-folder2-open"></i>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>
