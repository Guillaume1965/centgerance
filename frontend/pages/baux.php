<?php
/**
 * Page Baux - CRUD complet.
 *
 * Actions :
 *  /gerance/baux/                  → liste filtrable (statut, immeuble, bien)
 *  /gerance/baux/nouveau/          → formulaire création (GET ou POST)
 *  /gerance/baux/modifier/{id}/    → formulaire édition
 *  /gerance/baux/supprimer/{id}/   → POST suppression (garde-fou encaissements)
 *  /gerance/baux/resilier/{id}/    → POST changement statut → 'resilie' avec date_sortie
 *  /gerance/baux/voir/{id}/        → fiche détaillée (échéancier + encaissements)
 *
 * @package Gerance
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$action = Gerance_Frontend::current_action();
$id = Gerance_Frontend::current_id();
$base_url = Gerance_Frontend::url( 'baux' );

$statuts_bail = array(
    'actif'    => 'Actif',
    'resilie'  => 'Résilié',
    'archive'  => 'Archivé',
);

$modes_paiement = array(
    'virement'      => 'Virement',
    'chq'           => 'Chèque',
    'cash'          => 'Espèces',
    'lsv'           => 'LSV / e-bill',
    'compensation'  => 'Compensation',
    'autre'         => 'Autre',
);

// ============================================================
// Action génération bail (HTML A4 imprimable)
// ============================================================

if ( $action === 'generer' && $id ) {
    $bail = Gerance_DB::get_bail_enrichi( $id );
    if ( ! $bail ) {
        Gerance_Flash::error( 'Bail introuvable.' );
        wp_safe_redirect( $base_url );
        exit;
    }
    $bien     = Gerance_DB::get_row( 'biens', $bail['bien_id'] );
    $immeuble = $bien ? Gerance_DB::get_row( 'immeubles', $bien['immeuble_id'] ) : array();
    $debiteur = Gerance_DB::get_row( 'personnes', $bail['personne_id'] );

    // Récupérer les clauses sélectionnées depuis _GET, sinon defaults
    $clauses_actives = array();
    if ( isset( $_GET['clauses'] ) && is_array( $_GET['clauses'] ) ) {
        foreach ( $_GET['clauses'] as $slug ) {
            $clauses_actives[] = sanitize_key( $slug );
        }
    } else {
        // Defaults : prendre toutes les clauses marquées default=true
        foreach ( Gerance_Bail_Generator::clauses_disponibles() as $slug => $c ) {
            if ( $c['default'] ) $clauses_actives[] = $slug;
        }
    }

    while ( ob_get_level() > 0 ) { ob_end_clean(); }
    echo Gerance_Bail_Generator::render_html( array(
        'bail'            => $bail,
        'bien'            => $bien ?: array(),
        'immeuble'        => $immeuble ?: array(),
        'debiteur'        => $debiteur ?: array(),
        'creancier'       => Gerance_Settings::all(),
        'clauses_actives' => $clauses_actives,
    ) );
    exit;
}

// ============================================================
// Action génération document "Ordre permanent" (HTML A4 imprimable)
// ============================================================

if ( $action === 'ordre-permanent' && $id ) {
    $bail = Gerance_DB::get_bail_enrichi( $id );
    if ( ! $bail ) {
        Gerance_Flash::error( 'Bail introuvable.' );
        wp_safe_redirect( $base_url );
        exit;
    }

    // Garde-fou : l'IBAN classique du créancier doit être configuré
    $creancier_iban = trim( (string) Gerance_Settings::get( 'creancier_iban' ) );
    if ( empty( $creancier_iban ) ) {
        Gerance_Flash::error( 'L\'IBAN classique du créancier n\'est pas configuré. Renseignez-le dans Paramètres → Créancier avant de générer un document d\'ordre permanent.' );
        wp_safe_redirect( Gerance_Frontend::url( 'parametres' ) );
        exit;
    }

    $bien     = Gerance_DB::get_row( 'biens', $bail['bien_id'] );
    $immeuble = $bien ? Gerance_DB::get_row( 'immeubles', $bien['immeuble_id'] ) : array();
    $debiteur = Gerance_DB::get_row( 'personnes', $bail['personne_id'] );

    while ( ob_get_level() > 0 ) { ob_end_clean(); }
    echo Gerance_Ordre_Permanent::render_html( array(
        'bail'      => $bail,
        'bien'      => $bien ?: array(),
        'immeuble'  => $immeuble ?: array(),
        'debiteur'  => $debiteur ?: array(),
        'creancier' => Gerance_Settings::all(),
    ) );
    exit;
}

// ============================================================
// Traitement des POST
// ============================================================

if ( Gerance_Form::is_post() ) {

    // -- Suppression ----------------------------------------
    if ( $action === 'supprimer' && $id ) {
        Gerance_Form::verify_nonce( 'delete_bail_' . $id, $base_url );

        $bail = Gerance_DB::get_row( 'baux', $id );
        if ( ! $bail ) {
            Gerance_Flash::error( 'Bail introuvable.' );
            wp_safe_redirect( $base_url );
            exit;
        }

        $nb_enc = Gerance_DB::count_encaissements_bail( $id );
        if ( $nb_enc > 0 ) {
            Gerance_Flash::error(
                'Impossible de supprimer ce bail : ' . $nb_enc . ' encaissement(s) y est/sont rattaché(s). ' .
                'Vous pouvez résilier le bail ou supprimer d\'abord les encaissements.'
            );
            wp_safe_redirect( Gerance_Frontend::url( 'baux', 'modifier', $id ) );
            exit;
        }

        Gerance_DB::delete( 'baux', $id );
        Gerance_Flash::success( 'Bail supprimé.' );
        wp_safe_redirect( $base_url );
        exit;
    }

    // -- Résiliation rapide ---------------------------------
    if ( $action === 'resilier' && $id ) {
        Gerance_Form::verify_nonce( 'resilier_bail_' . $id, $base_url );

        $date_sortie = Gerance_Form::post_date( 'date_sortie' );
        if ( empty( $date_sortie ) ) {
            Gerance_Flash::error( 'La date de sortie est obligatoire pour résilier.' );
            wp_safe_redirect( Gerance_Frontend::url( 'baux', 'modifier', $id ) );
            exit;
        }

        $bail = Gerance_DB::get_row( 'baux', $id );
        if ( ! $bail ) {
            Gerance_Flash::error( 'Bail introuvable.' );
            wp_safe_redirect( $base_url );
            exit;
        }
        if ( $date_sortie < $bail['date_entree'] ) {
            Gerance_Flash::error( 'La date de sortie doit être postérieure à la date d\'entrée (' . mysql2date( 'd.m.Y', $bail['date_entree'] ) . ').' );
            wp_safe_redirect( Gerance_Frontend::url( 'baux', 'modifier', $id ) );
            exit;
        }

        Gerance_DB::update( 'baux', $id, array(
            'statut'      => 'resilie',
            'date_sortie' => $date_sortie,
        ) );
        Gerance_Flash::success( 'Bail résilié au ' . mysql2date( 'd.m.Y', $date_sortie ) . '.' );
        wp_safe_redirect( Gerance_Frontend::url( 'baux', 'modifier', $id ) );
        exit;
    }

    // -- Création / modification ----------------------------
    if ( in_array( $action, array( 'nouveau', 'modifier' ), true ) ) {
        $nonce_action = $action === 'nouveau' ? 'save_bail_new' : 'save_bail_' . $id;
        Gerance_Form::verify_nonce( $nonce_action, $base_url );

        $data = array(
            'bien_id'                  => Gerance_Form::post_int( 'bien_id' ),
            'personne_id'              => Gerance_Form::post_int( 'personne_id' ),
            'date_entree'              => Gerance_Form::post_date( 'date_entree' ),
            'date_sortie'              => Gerance_Form::post_date( 'date_sortie' ),
            'loyer_mensuel_net'        => Gerance_Form::post_decimal( 'loyer_mensuel_net' ),
            'acompte_mensuel_charges'  => Gerance_Form::post_decimal( 'acompte_mensuel_charges' ),
            'solde_report_provision'   => (float) Gerance_Form::post_decimal( 'solde_report_provision' ),
            'solde_report_date'        => Gerance_Form::post_date( 'solde_report_date' ) ?: null,
            'garantie_montant'         => Gerance_Form::post_decimal( 'garantie_montant' ),
            'garantie_banque'          => Gerance_Form::post( 'garantie_banque' ),
            'indexation_ispc'          => Gerance_Form::post_checkbox( 'indexation_ispc' ),
            'indice_reference'         => Gerance_Form::post( 'indice_reference' ),
            'conditions_particulieres' => Gerance_Form::post_textarea( 'conditions_particulieres' ),
            'statut'                   => Gerance_Form::post( 'statut', 'actif' ),
        );

        // Si statut != resilie, on force date_sortie à NULL (sauf en archive)
        if ( $data['statut'] === 'actif' ) {
            $data['date_sortie'] = null;
        }

        $errors = Gerance_Validator::bail( $data );

        // Garde-fou : pas de chevauchement avec un autre bail actif sur le même bien
        if ( empty( $errors ) && $data['statut'] === 'actif' && ! empty( $data['bien_id'] ) && ! empty( $data['date_entree'] ) ) {
            $exclude_id = ( $action === 'modifier' ) ? (int) $id : 0;
            $conflit = Gerance_DB::find_bail_actif_chevauchant(
                (int) $data['bien_id'],
                $data['date_entree'],
                $data['date_sortie'],
                $exclude_id
            );
            if ( $conflit ) {
                $errors['bien_id'] = 'Un autre bail actif (du ' . mysql2date( 'd.m.Y', $conflit['date_entree'] ) .
                    ( $conflit['date_sortie'] ? ' au ' . mysql2date( 'd.m.Y', $conflit['date_sortie'] ) : '' ) .
                    ') existe déjà pour ce bien. Résiliez-le d\'abord.';
            }
        }

        if ( empty( $errors ) ) {
            // Normaliser les décimaux nuls
            foreach ( array( 'loyer_mensuel_net', 'acompte_mensuel_charges' ) as $k ) {
                if ( $data[ $k ] === null || $data[ $k ] === '' ) $data[ $k ] = 0;
            }
            if ( $action === 'nouveau' ) {
                $new_id = Gerance_DB::insert( 'baux', $data );
                Gerance_Flash::success( 'Bail créé.' );
                wp_safe_redirect( Gerance_Frontend::url( 'baux', 'modifier', $new_id ) );
                exit;
            } else {
                Gerance_DB::update( 'baux', $id, $data );
                Gerance_Flash::success( 'Bail mis à jour.' );
                wp_safe_redirect( Gerance_Frontend::url( 'baux', 'modifier', $id ) );
                exit;
            }
        }
        // Si erreurs : on continue pour afficher le formulaire
    }

    // -- Upload du PDF signé du bail ---------------
    if ( $action === 'pdf-upload' && $id ) {
        Gerance_Form::verify_nonce( 'upload_bail_pdf_' . $id, Gerance_Frontend::url( 'baux', 'modifier', $id ) );
        if ( ! empty( $_FILES['bail_pdf']['tmp_name'] ) ) {
            $up  = gerance_uploads_dir();
            $sub = $up . '/baux/' . $id;
            if ( ! is_dir( $sub ) ) wp_mkdir_p( $sub );

            // Utilisation de wp_handle_upload() pour passer par les sécurités WordPress.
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
                'mimes'     => array( 'pdf' => 'application/pdf' ),
            );
            $movefile = wp_handle_upload( $_FILES['bail_pdf'], $upload_overrides );
            remove_filter( 'upload_dir', $custom_dir );

            if ( $movefile && empty( $movefile['error'] ) ) {
                Gerance_DB::update( 'baux', $id, array(
                    'pdf_signe_chemin' => $movefile['file'],
                    'pdf_signe_taille' => (int) ( $_FILES['bail_pdf']['size'] ?? 0 ),
                    'pdf_signe_date'   => current_time( 'mysql' ),
                ) );
                Gerance_Flash::success( 'PDF signé téléversé.' );
            } else {
                $err_msg = $movefile['error'] ?? 'Échec du téléversement.';
                Gerance_Flash::error( 'Échec du téléversement : ' . esc_html( $err_msg ) );
            }
        }
        wp_safe_redirect( Gerance_Frontend::url( 'baux', 'modifier', $id ) );
        exit;
    }

    // -- Suppression du PDF signé -----------------
    if ( $action === 'pdf-delete' && $id ) {
        Gerance_Form::verify_nonce( 'delete_bail_pdf_' . $id, $base_url );
        $bail = Gerance_DB::get_row( 'baux', $id );
        if ( $bail && ! empty( $bail['pdf_signe_chemin'] ) && file_exists( $bail['pdf_signe_chemin'] ) ) {
            @unlink( $bail['pdf_signe_chemin'] );
        }
        Gerance_DB::update( 'baux', $id, array(
            'pdf_signe_chemin' => null,
            'pdf_signe_taille' => null,
            'pdf_signe_date'   => null,
        ) );
        Gerance_Flash::success( 'PDF signé retiré.' );
        wp_safe_redirect( Gerance_Frontend::url( 'baux', 'modifier', $id ) );
        exit;
    }

    // -- Avenants : création ----------------------
    if ( $action === 'avenant-add' && $id ) {
        Gerance_Form::verify_nonce( 'add_avenant_' . $id, Gerance_Frontend::url( 'baux', 'modifier', $id ) );
        $data = array(
            'bail_id'         => $id,
            'date_avenant'    => Gerance_Form::post_date( 'date_avenant' ) ?: date( 'Y-m-d' ),
            'nature'          => Gerance_Form::post( 'nature', 'autre' ),
            'nouveau_loyer'   => Gerance_Form::post( 'nouveau_loyer' ) ? (float) Gerance_Form::post( 'nouveau_loyer' ) : null,
            'nouvel_acompte'  => Gerance_Form::post( 'nouvel_acompte' ) ? (float) Gerance_Form::post( 'nouvel_acompte' ) : null,
            'motif'           => Gerance_Form::post_textarea( 'motif' ),
        );
        if ( ! empty( $_FILES['avenant_doc']['tmp_name'] ) ) {
            $up = gerance_uploads_dir();
            $sub = $up . '/baux/' . $id . '/avenants';
            if ( ! is_dir( $sub ) ) wp_mkdir_p( $sub );

            // Utilisation de wp_handle_upload() pour passer par les sécurités WordPress.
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
                    'pdf'      => 'application/pdf',
                    'doc'      => 'application/msword',
                    'docx'     => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                    'jpg|jpeg' => 'image/jpeg',
                    'png'      => 'image/png',
                ),
            );
            $movefile = wp_handle_upload( $_FILES['avenant_doc'], $upload_overrides );
            remove_filter( 'upload_dir', $custom_dir );

            if ( $movefile && empty( $movefile['error'] ) ) {
                $data['document_path'] = $movefile['file'];
            }
        }
        Gerance_DB::insert( 'baux_avenants', $data );

        // Si nouveau loyer ou acompte renseigné, mettre à jour le bail
        if ( $data['nouveau_loyer'] !== null ) {
            Gerance_DB::update( 'baux', $id, array( 'loyer_mensuel_net' => $data['nouveau_loyer'] ) );
        }
        if ( $data['nouvel_acompte'] !== null ) {
            Gerance_DB::update( 'baux', $id, array( 'acompte_mensuel_charges' => $data['nouvel_acompte'] ) );
        }
        Gerance_Flash::success( 'Avenant ajouté.' );
        wp_safe_redirect( Gerance_Frontend::url( 'baux', 'modifier', $id ) . '#avenants' );
        exit;
    }

    // -- Avenants : suppression -------------------
    if ( $action === 'avenant-delete' && $id ) {
        Gerance_Form::verify_nonce( 'delete_avenant_' . $id, $base_url );
        $av = Gerance_DB::get_row( 'baux_avenants', $id );
        if ( $av ) {
            if ( ! empty( $av['document_path'] ) && file_exists( $av['document_path'] ) ) {
                @unlink( $av['document_path'] );
            }
            Gerance_DB::delete( 'baux_avenants', $id );
            Gerance_Flash::success( 'Avenant supprimé.' );
            wp_safe_redirect( Gerance_Frontend::url( 'baux', 'modifier', $av['bail_id'] ) . '#avenants' );
            exit;
        }
        wp_safe_redirect( $base_url );
        exit;
    }
}

// ============================================================
// Dispatch affichage
// ============================================================

if ( $action === 'nouveau' || ( in_array( $action, array( 'modifier', 'voir' ), true ) && $id ) ) {
    $is_new = ( $action === 'nouveau' );
    $is_view = ( $action === 'voir' );

    if ( $is_new ) {
        $entity = array(
            'id' => 0,
            'bien_id'                  => isset( $_GET['bien_id'] ) ? absint( $_GET['bien_id'] ) : 0,
            'personne_id'              => isset( $_GET['personne_id'] ) ? absint( $_GET['personne_id'] ) : 0,
            'date_entree'              => '',
            'date_sortie'              => '',
            'loyer_mensuel_net'        => '',
            'acompte_mensuel_charges'  => '',
            'solde_report_provision'   => '',
            'solde_report_date'        => '',
            'garantie_montant'         => '',
            'garantie_banque'          => '',
            'indexation_ispc'          => 0,
            'indice_reference'         => '',
            'conditions_particulieres' => '',
            'statut'                   => 'actif',
        );
    } else {
        $entity = Gerance_DB::get_row( 'baux', $id );
        if ( ! $entity ) {
            Gerance_Flash::error( 'Bail introuvable.' );
            wp_safe_redirect( $base_url );
            exit;
        }
    }

    // Repopulation après erreurs validation
    if ( isset( $data ) && is_array( $data ) ) {
        $entity = array_merge( $entity, $data );
    }
    $errors = isset( $errors ) ? $errors : array();

    // Données pour les selects
    $immeubles = Gerance_DB::get_rows( 'immeubles', array(), 'nom ASC' );
    $biens = Gerance_DB::get_rows( 'biens', array(), 'immeuble_id ASC, designation ASC' );
    $personnes = Gerance_DB::get_personnes_triees();

    // Index immeuble pour groupes
    $idx_immeubles = array();
    foreach ( $immeubles as $im ) { $idx_immeubles[ (int) $im['id'] ] = $im['nom']; }

    $nonce_action = $is_new ? 'save_bail_new' : 'save_bail_' . $id;
    $form_url = $is_new
        ? Gerance_Frontend::url( 'baux', 'nouveau' )
        : Gerance_Frontend::url( 'baux', 'modifier', $id );
    ?>

    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="mb-0">
            <?php echo $is_new ? 'Nouveau bail' : 'Modifier le bail'; ?>
            <?php if ( ! $is_new && ! empty( $entity['statut'] ) ) :
                $cls = $entity['statut'] === 'actif' ? 'bg-success' : ( $entity['statut'] === 'resilie' ? 'bg-secondary' : 'bg-light text-dark' );
            ?>
                <span class="badge <?php echo $cls; ?> ms-2 align-middle" style="font-size: 0.5em;">
                    <?php echo esc_html( $statuts_bail[ $entity['statut'] ] ?? $entity['statut'] ); ?>
                </span>
            <?php endif; ?>
        </h2>
        <a href="<?php echo esc_url( $base_url ); ?>" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> Retour à la liste
        </a>
    </div>

    <?php if ( ! empty( $errors ) ) : ?>
        <div class="alert alert-danger">Le formulaire contient des erreurs. Vérifiez les champs ci-dessous.</div>
    <?php endif; ?>

    <form method="post" action="<?php echo esc_url( $form_url ); ?>" class="gerance-form">
        <?php Gerance_Form::nonce_field( $nonce_action ); ?>

        <div class="card mb-3">
            <div class="card-header">Bien et locataire</div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Bien loué <span class="text-danger">*</span></label>
                        <select name="bien_id" required
                                class="form-select <?php echo Gerance_Form::field_class( $errors, 'bien_id', '' ); ?>">
                            <option value="">— Sélectionner —</option>
                            <?php
                            // Groupé par immeuble
                            $current_imm = null;
                            foreach ( $biens as $b ) :
                                $imm_id = (int) $b['immeuble_id'];
                                if ( $imm_id !== $current_imm ) {
                                    if ( $current_imm !== null ) echo '</optgroup>';
                                    echo '<optgroup label="' . esc_attr( $idx_immeubles[ $imm_id ] ?? '—' ) . '">';
                                    $current_imm = $imm_id;
                                }
                            ?>
                                <option value="<?php echo (int) $b['id']; ?>"
                                    <?php echo Gerance_Form::selected( $b['id'], $entity['bien_id'] ); ?>>
                                    <?php
                                    $label = $b['designation'];
                                    if ( ! empty( $b['n_interne'] ) ) $label .= ' (' . $b['n_interne'] . ')';
                                    echo esc_html( $label );
                                    ?>
                                </option>
                            <?php endforeach;
                            if ( $current_imm !== null ) echo '</optgroup>';
                            ?>
                        </select>
                        <?php Gerance_Form::field_error( $errors, 'bien_id' ); ?>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Locataire <span class="text-danger">*</span></label>
                        <select name="personne_id" required
                                class="form-select <?php echo Gerance_Form::field_class( $errors, 'personne_id', '' ); ?>">
                            <option value="">— Sélectionner —</option>
                            <?php
                            $roles_labels = array(
                                'locataire' => 'locataire',
                                'ancien_locataire' => 'ancien locataire',
                                'proprietaire' => 'propriétaire',
                                'contact' => 'contact',
                                'autre' => 'autre',
                            );
                            foreach ( $personnes as $p ) :
                                $nom_complet = trim( $p['nom'] . ' ' . $p['prenom'] );
                                $role_lab = $roles_labels[ $p['role'] ] ?? $p['role'];
                            ?>
                                <option value="<?php echo (int) $p['id']; ?>"
                                    <?php echo Gerance_Form::selected( $p['id'], $entity['personne_id'] ); ?>>
                                    <?php echo esc_html( $nom_complet . ' — ' . $role_lab ); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php Gerance_Form::field_error( $errors, 'personne_id' ); ?>
                        <div class="form-text">
                            Pas encore créé ?
                            <a href="<?php echo esc_url( Gerance_Frontend::url( 'personnes', 'nouveau' ) ); ?>">Ajouter une personne</a>.
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header">Dates et statut</div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label">Date d'entrée <span class="text-danger">*</span></label>
                        <input type="date" name="date_entree" required
                               value="<?php echo Gerance_Form::val( $entity['date_entree'] ); ?>"
                               class="form-control <?php echo Gerance_Form::field_class( $errors, 'date_entree', '' ); ?>">
                        <?php Gerance_Form::field_error( $errors, 'date_entree' ); ?>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Date de sortie</label>
                        <input type="date" name="date_sortie"
                               value="<?php echo Gerance_Form::val( $entity['date_sortie'] ); ?>"
                               class="form-control <?php echo Gerance_Form::field_class( $errors, 'date_sortie', '' ); ?>">
                        <?php Gerance_Form::field_error( $errors, 'date_sortie' ); ?>
                        <div class="form-text">Laisser vide pour un bail à durée indéterminée.</div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Statut</label>
                        <select name="statut" class="form-select">
                            <?php foreach ( $statuts_bail as $val => $lab ) : ?>
                                <option value="<?php echo esc_attr( $val ); ?>"
                                    <?php echo Gerance_Form::selected( $val, $entity['statut'] ); ?>>
                                    <?php echo esc_html( $lab ); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header">Loyer et charges</div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label">Loyer mensuel net (CHF)</label>
                        <input type="text" inputmode="decimal" name="loyer_mensuel_net"
                               value="<?php echo Gerance_Form::val( $entity['loyer_mensuel_net'] ); ?>"
                               class="form-control text-end <?php echo Gerance_Form::field_class( $errors, 'loyer_mensuel_net', '' ); ?>"
                               placeholder="0.00">
                        <?php Gerance_Form::field_error( $errors, 'loyer_mensuel_net' ); ?>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Acompte mensuel charges (CHF)</label>
                        <input type="text" inputmode="decimal" name="acompte_mensuel_charges"
                               value="<?php echo Gerance_Form::val( $entity['acompte_mensuel_charges'] ); ?>"
                               class="form-control text-end <?php echo Gerance_Form::field_class( $errors, 'acompte_mensuel_charges', '' ); ?>"
                               placeholder="0.00">
                        <?php Gerance_Form::field_error( $errors, 'acompte_mensuel_charges' ); ?>
                    </div>
                    <div class="col-md-4 d-flex align-items-end">
                        <div class="form-text fs-6">
                            <strong>Total mensuel attendu :</strong>
                            <span id="bail-total-mensuel" class="ms-1">—</span>
                        </div>
                    </div>
                </div>
                <div class="row g-3 mt-1">
                    <div class="col-md-4">
                        <label class="form-label">Solde de provision reporté (CHF)</label>
                        <input type="text" inputmode="decimal" name="solde_report_provision"
                               value="<?php echo Gerance_Form::val( $entity['solde_report_provision'] ); ?>"
                               class="form-control text-end <?php echo Gerance_Form::field_class( $errors, 'solde_report_provision', '' ); ?>"
                               placeholder="0.00">
                        <?php Gerance_Form::field_error( $errors, 'solde_report_provision' ); ?>
                        <div class="form-text">
                            Solde de provisions apporté au démarrage de la gestion. Positif = crédit
                            en faveur du locataire (réduit son solde) ; négatif = arriéré reporté.
                        </div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Date d'effet du report</label>
                        <input type="date" name="solde_report_date"
                               value="<?php echo Gerance_Form::val( $entity['solde_report_date'] ); ?>"
                               class="form-control <?php echo Gerance_Form::field_class( $errors, 'solde_report_date', '' ); ?>">
                        <?php Gerance_Form::field_error( $errors, 'solde_report_date' ); ?>
                        <div class="form-text">
                            Le report est appliqué au décompte dont la période contient cette date
                            (typiquement le début de votre premier exercice). Laisser vide si aucun report.
                        </div>
                    </div>
                </div>
                <div class="row g-3 mt-1">
                    <div class="col-md-6">
                        <div class="form-check">
                            <input type="checkbox" name="indexation_ispc" value="1"
                                   id="indexation_ispc"
                                   class="form-check-input"
                                   <?php echo Gerance_Form::checked( 1, $entity['indexation_ispc'] ); ?>>
                            <label for="indexation_ispc" class="form-check-label">
                                Loyer indexé à l'ISPC (Indice Suisse des Prix à la Consommation)
                            </label>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Indice de référence</label>
                        <input type="text" name="indice_reference" maxlength="20"
                               value="<?php echo Gerance_Form::val( $entity['indice_reference'] ); ?>"
                               class="form-control"
                               placeholder="Ex. 105.4 (déc. 2020 = 100)">
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header">Garantie</div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label">Montant garantie (CHF)</label>
                        <input type="text" inputmode="decimal" name="garantie_montant"
                               value="<?php echo Gerance_Form::val( $entity['garantie_montant'] ); ?>"
                               class="form-control text-end <?php echo Gerance_Form::field_class( $errors, 'garantie_montant', '' ); ?>"
                               placeholder="0.00">
                        <?php Gerance_Form::field_error( $errors, 'garantie_montant' ); ?>
                    </div>
                    <div class="col-md-8">
                        <label class="form-label">Banque / institution</label>
                        <input type="text" name="garantie_banque" maxlength="255"
                               value="<?php echo Gerance_Form::val( $entity['garantie_banque'] ); ?>"
                               class="form-control"
                               placeholder="Ex. Banque Cantonale Neuchâteloise, n° de compte garantie">
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header">Conditions particulières</div>
            <div class="card-body">
                <textarea name="conditions_particulieres" rows="4" class="form-control"
                          placeholder="Clauses spéciales, accessoires inclus, restrictions, etc."><?php echo Gerance_Form::ta( $entity['conditions_particulieres'] ); ?></textarea>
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
                    <i class="bi bi-trash"></i> Supprimer ce bail
                </button>
            <?php endif; ?>
        </div>
    </form>

    <?php if ( ! $is_new ) : ?>
        <form id="gerance-delete-form-<?php echo (int) $id; ?>"
              method="post"
              action="<?php echo esc_url( Gerance_Frontend::url( 'baux', 'supprimer', $id ) ); ?>"
              style="display:none;"
              onsubmit="return confirm('Supprimer définitivement ce bail ?\n\nCette action est irréversible et bloquée si des encaissements y sont rattachés.');">
            <?php Gerance_Form::nonce_field( 'delete_bail_' . $id ); ?>
        </form>

        <?php
        // ----------------------------------------------------
        // Section : Résiliation rapide (si encore actif)
        // ----------------------------------------------------
        if ( $entity['statut'] === 'actif' ) : ?>
            <div class="card mb-3">
                <div class="card-header bg-light">
                    <i class="bi bi-x-circle"></i> Résilier ce bail
                </div>
                <div class="card-body">
                    <form method="post" action="<?php echo esc_url( Gerance_Frontend::url( 'baux', 'resilier', $id ) ); ?>"
                          class="row g-2 align-items-end"
                          onsubmit="return confirm('Confirmer la résiliation du bail à la date indiquée ?');">
                        <?php Gerance_Form::nonce_field( 'resilier_bail_' . $id ); ?>
                        <div class="col-md-4">
                            <label class="form-label mb-1">Date de sortie effective</label>
                            <input type="date" name="date_sortie" required class="form-control">
                        </div>
                        <div class="col-md-auto">
                            <button type="submit" class="btn btn-warning">
                                <i class="bi bi-x-circle"></i> Résilier
                            </button>
                        </div>
                        <div class="col">
                            <small class="text-muted">
                                Le statut passera à « Résilié » avec la date renseignée.
                                Modifiez plutôt le formulaire ci-dessus si la résiliation est rétroactive ou si vous voulez changer d'autres champs.
                            </small>
                        </div>
                    </form>
                </div>
            </div>
        <?php endif; ?>

        <?php
        // ----------------------------------------------------
        // Section : PDF signé du bail
        // ----------------------------------------------------
        $a_pdf_signe = ! empty( $entity['pdf_signe_chemin'] ) && file_exists( $entity['pdf_signe_chemin'] );
        ?>
        <div class="card mb-3" id="pdf-signe">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-file-earmark-pdf"></i> Bail signé (PDF original)</span>
            </div>
            <div class="card-body">
                <?php if ( $a_pdf_signe ) : ?>
                    <p class="mb-2">
                        <i class="bi bi-check-circle-fill text-success"></i>
                        PDF signé téléversé
                        <?php if ( ! empty( $entity['pdf_signe_taille'] ) ) : ?>
                            (<?php echo size_format( $entity['pdf_signe_taille'] ); ?>)
                        <?php endif; ?>
                        <?php if ( ! empty( $entity['pdf_signe_date'] ) ) : ?>
                            — téléversé le <?php echo esc_html( mysql2date( 'd.m.Y H:i', $entity['pdf_signe_date'] ) ); ?>
                        <?php endif; ?>
                    </p>
                    <p class="text-muted small mb-2">
                        Fichier : <code><?php echo esc_html( basename( $entity['pdf_signe_chemin'] ) ); ?></code>
                    </p>
                    <form method="post" action="<?php echo esc_url( Gerance_Frontend::url( 'baux', 'pdf-delete', $id ) ); ?>"
                          style="display:inline-block;"
                          onsubmit="return confirm('Retirer le PDF signé ?');">
                        <?php Gerance_Form::nonce_field( 'delete_bail_pdf_' . $id ); ?>
                        <button type="submit" class="btn btn-sm btn-outline-danger">
                            <i class="bi bi-trash"></i> Retirer ce PDF
                        </button>
                    </form>
                <?php else : ?>
                    <p class="text-muted">Aucun PDF signé téléversé pour ce bail.</p>
                <?php endif; ?>

                <hr>
                <h6>Téléverser le PDF signé du bail</h6>
                <form method="post" enctype="multipart/form-data"
                      action="<?php echo esc_url( Gerance_Frontend::url( 'baux', 'pdf-upload', $id ) ); ?>"
                      class="row g-2 align-items-end">
                    <?php Gerance_Form::nonce_field( 'upload_bail_pdf_' . $id ); ?>
                    <div class="col-md-8">
                        <input type="file" name="bail_pdf" accept="application/pdf,.pdf" required class="form-control form-control-sm">
                        <small class="text-muted">PDF uniquement, max 10 Mo. Le précédent fichier sera remplacé.</small>
                    </div>
                    <div class="col-md-4">
                        <button type="submit" class="btn btn-primary w-100">
                            <i class="bi bi-upload"></i> Téléverser
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <?php
        // ----------------------------------------------------
        // Section : Générer un bail libre A4
        // ----------------------------------------------------
        $clauses = Gerance_Bail_Generator::clauses_disponibles();
        ?>
        <div class="card mb-3" id="generer-bail">
            <div class="card-header"><span><i class="bi bi-file-earmark-text"></i> Générer un bail libre A4</span></div>
            <div class="card-body">
                <p class="text-muted small">
                    Génère un contrat de bail libre conforme au droit suisse (Art. 253 ss CO).
                    À utiliser si vous n'utilisez pas le formulaire ASLOCA/USPI.
                    Vous pouvez activer ou désactiver chaque clause individuellement.
                </p>
                <form method="get" action="<?php echo esc_url( Gerance_Frontend::url( 'baux', 'generer', $id ) ); ?>" target="_blank">
                    <div class="row g-2 mb-3">
                        <?php foreach ( $clauses as $slug => $c ) : ?>
                            <div class="col-md-6">
                                <div class="form-check">
                                    <input type="checkbox" name="clauses[]" value="<?php echo esc_attr( $slug ); ?>"
                                           id="cl-<?php echo esc_attr( $slug ); ?>"
                                           class="form-check-input"
                                           <?php echo $c['default'] ? 'checked' : ''; ?>
                                           <?php echo $c['fige'] ? '' : ''; ?>>
                                    <label for="cl-<?php echo esc_attr( $slug ); ?>" class="form-check-label small">
                                        <?php echo esc_html( $c['label'] ); ?>
                                        <?php if ( ! $c['default'] ) : ?>
                                            <span class="badge bg-light text-muted small ms-1">optionnel</span>
                                        <?php endif; ?>
                                    </label>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-printer"></i> Générer le bail (PDF imprimable)
                    </button>
                </form>
                <div class="alert alert-info small mt-3 mb-0">
                    <strong>Important :</strong> ce bail libre doit être signé en deux exemplaires originaux.
                    Pour toute notification ultérieure (résiliation, hausse de loyer), utilisez les formulaires officiels du canton (Art. 266l al. 2 CO).
                </div>
            </div>
        </div>

        <?php
        // ----------------------------------------------------
        // Section : Document "Ordre permanent" pour le locataire
        // ----------------------------------------------------
        ?>
        <div class="card mb-3" id="ordre-permanent">
            <div class="card-header"><span><i class="bi bi-arrow-repeat"></i> Document « Ordre permanent » pour le locataire</span></div>
            <div class="card-body">
                <p class="text-muted small">
                    Génère un document A4 imprimable destiné au locataire, contenant toutes les informations
                    nécessaires pour mettre en place un <strong>ordre permanent</strong> dans son e-banking :
                    coordonnées du bailleur, IBAN, montant mensuel, référence SCOR (ISO 11649) stable
                    et mode d'emploi des principales banques suisses.
                </p>
                <p class="text-muted small mb-3">
                    <strong>Avantage pour vous :</strong> le locataire vire automatiquement chaque mois,
                    et la référence SCOR permet à 100gérance d'identifier le bail lors du rapprochement
                    bancaire CAMT 053. Plus de loyers en retard pour cause d'oubli.
                </p>
                <a href="<?php echo esc_url( Gerance_Frontend::url( 'baux', 'ordre-permanent', $id ) ); ?>"
                   target="_blank" class="btn btn-primary">
                    <i class="bi bi-file-earmark-text"></i> Générer le document
                </a>
                <span class="text-muted small ms-2">
                    Date d'exécution suggérée : le <strong>25 du mois</strong>
                </span>
            </div>
        </div>

        <?php
        // ----------------------------------------------------
        // Section : Avenants au bail
        // ----------------------------------------------------
        global $wpdb;
        $avenants = $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM " . Gerance_DB::table( 'baux_avenants' ) . " WHERE bail_id = %d" . Gerance_Tenant::clause() . " ORDER BY date_avenant DESC, id DESC", $id
        ), ARRAY_A );

        $natures_avenants = array(
            'hausse_loyer'        => 'Hausse de loyer',
            'baisse_loyer'        => 'Baisse de loyer',
            'modif_acompte'       => 'Modification de l\'acompte',
            'indexation'          => 'Indexation IPC',
            'taux_hypothecaire'   => 'Adaptation taux hypothécaire',
            'changement_locataire' => 'Changement de locataire',
            'modif_objet'         => 'Modification de l\'objet loué',
            'modif_garantie'      => 'Modification de la garantie',
            'autre'               => 'Autre',
        );
        ?>
        <div class="card mb-3" id="avenants">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-pencil-square"></i> Avenants au bail (<?php echo count( $avenants ); ?>)</span>
            </div>
            <?php if ( empty( $avenants ) ) : ?>
                <div class="card-body">
                    <p class="text-muted mb-0">Aucun avenant enregistré pour ce bail.</p>
                </div>
            <?php else : ?>
                <div class="table-responsive">
                    <table class="table table-sm mb-0 align-middle">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Nature</th>
                                <th class="text-end">Nouveau loyer</th>
                                <th class="text-end">Nouvel acompte</th>
                                <th>Motif</th>
                                <th>Document</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ( $avenants as $av ) : ?>
                                <tr>
                                    <td><?php echo esc_html( mysql2date( 'd.m.Y', $av['date_avenant'] ) ); ?></td>
                                    <td><span class="badge bg-light text-dark"><?php echo esc_html( $natures_avenants[ $av['nature'] ] ?? $av['nature'] ); ?></span></td>
                                    <td class="text-end"><?php echo $av['nouveau_loyer'] !== null ? number_format( (float) $av['nouveau_loyer'], 2, ',', "\xc2\xa0" ) : '—'; ?></td>
                                    <td class="text-end"><?php echo $av['nouvel_acompte'] !== null ? number_format( (float) $av['nouvel_acompte'], 2, ',', "\xc2\xa0" ) : '—'; ?></td>
                                    <td><?php echo esc_html( wp_trim_words( $av['motif'] ?? '', 15 ) ); ?></td>
                                    <td>
                                        <?php if ( ! empty( $av['document_path'] ) ) : ?>
                                            <code class="small"><?php echo esc_html( basename( $av['document_path'] ) ); ?></code>
                                        <?php else : ?>
                                            —
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end">
                                        <form method="post" action="<?php echo esc_url( Gerance_Frontend::url( 'baux', 'avenant-delete', $av['id'] ) ); ?>"
                                              style="display:inline-block;"
                                              onsubmit="return confirm('Supprimer cet avenant ?');">
                                            <?php Gerance_Form::nonce_field( 'delete_avenant_' . $av['id'] ); ?>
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
            <div class="card-footer">
                <details>
                    <summary><strong>+ Ajouter un avenant</strong></summary>
                    <form method="post" enctype="multipart/form-data"
                          action="<?php echo esc_url( Gerance_Frontend::url( 'baux', 'avenant-add', $id ) ); ?>"
                          class="row g-2 align-items-end mt-2">
                        <?php Gerance_Form::nonce_field( 'add_avenant_' . $id ); ?>
                        <div class="col-md-3">
                            <label class="form-label small">Date de l'avenant</label>
                            <input type="date" name="date_avenant" value="<?php echo date( 'Y-m-d' ); ?>" required class="form-control form-control-sm">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small">Nature</label>
                            <select name="nature" class="form-select form-select-sm">
                                <?php foreach ( $natures_avenants as $k => $v ) : ?>
                                    <option value="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $v ); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small">Nouveau loyer (CHF)</label>
                            <input type="number" step="0.01" name="nouveau_loyer" class="form-control form-control-sm text-end">
                            <small class="text-muted">Si renseigné, met à jour le bail</small>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small">Nouvel acompte (CHF)</label>
                            <input type="number" step="0.01" name="nouvel_acompte" class="form-control form-control-sm text-end">
                        </div>
                        <div class="col-12">
                            <label class="form-label small">Motif</label>
                            <textarea name="motif" rows="2" class="form-control form-control-sm"
                                      placeholder="Référence formule officielle, justificatif, contexte..."></textarea>
                        </div>
                        <div class="col-md-9">
                            <label class="form-label small">Document associé (formule officielle, accord écrit)</label>
                            <input type="file" name="avenant_doc" accept="application/pdf,image/*" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-3">
                            <button type="submit" class="btn btn-primary w-100">
                                <i class="bi bi-plus-lg"></i> Ajouter
                            </button>
                        </div>
                    </form>
                </details>
            </div>
        </div>

        <?php
        // ----------------------------------------------------
        // Section : Encaissements liés + échéancier
        // ----------------------------------------------------
        $encs = Gerance_DB::get_encaissements_bail( $id );
        $totaux_annee = Gerance_DB::totaux_encaissements_bail( $id, (int) date( 'Y' ) );
        $echeancier = Gerance_DB::echeancier_bail( $entity );
        $mois_payes = array();
        foreach ( $encs as $e ) {
            if ( ! empty( $e['mois_concerne'] ) && $e['statut'] === 'valide' ) {
                $mois_payes[ $e['mois_concerne'] ] = true;
            }
        }
        ?>
        <div class="card mb-3">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-arrow-down-circle"></i> Encaissements (<?php echo count( $encs ); ?>)</span>
                <a href="<?php echo esc_url( Gerance_Frontend::url( 'encaissements', 'nouveau' ) . '?bail_id=' . (int) $id ); ?>"
                   class="btn btn-sm btn-primary">
                    <i class="bi bi-plus-lg"></i> Saisir un encaissement
                </a>
            </div>
            <div class="card-body">
                <?php if ( $totaux_annee['nb'] > 0 ) : ?>
                    <div class="row g-2 mb-3">
                        <div class="col">
                            <div class="border rounded p-2">
                                <div class="text-muted small">Loyer reçu <?php echo (int) date( 'Y' ); ?></div>
                                <div class="fw-bold"><?php echo number_format( (float) $totaux_annee['total_loyer'], 2, ',', "\xc2\xa0" ); ?> CHF</div>
                            </div>
                        </div>
                        <div class="col">
                            <div class="border rounded p-2">
                                <div class="text-muted small">Acomptes reçus <?php echo (int) date( 'Y' ); ?></div>
                                <div class="fw-bold"><?php echo number_format( (float) $totaux_annee['total_acompte'], 2, ',', "\xc2\xa0" ); ?> CHF</div>
                            </div>
                        </div>
                        <div class="col">
                            <div class="border rounded p-2">
                                <div class="text-muted small">Autres <?php echo (int) date( 'Y' ); ?></div>
                                <div class="fw-bold"><?php echo number_format( (float) $totaux_annee['total_autres'], 2, ',', "\xc2\xa0" ); ?> CHF</div>
                            </div>
                        </div>
                        <div class="col">
                            <div class="border rounded p-2 bg-light">
                                <div class="text-muted small">Total <?php echo (int) date( 'Y' ); ?></div>
                                <div class="fw-bold">
                                    <?php
                                    $tot = (float) $totaux_annee['total_loyer'] + (float) $totaux_annee['total_acompte'] + (float) $totaux_annee['total_autres'];
                                    echo number_format( $tot, 2, ',', "\xc2\xa0" );
                                    ?> CHF
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ( ! empty( $echeancier ) ) : ?>
                    <h6 class="mt-2 mb-2">Échéancier mensuel</h6>
                    <div class="d-flex flex-wrap gap-1 mb-3">
                        <?php foreach ( $echeancier as $mc ) :
                            $paye = isset( $mois_payes[ $mc ] );
                        ?>
                            <span class="badge <?php echo $paye ? 'bg-success' : 'bg-warning text-dark'; ?>"
                                  title="<?php echo $paye ? 'Encaissement enregistré' : 'En attente'; ?>">
                                <?php echo esc_html( $mc ); ?>
                                <?php echo $paye ? '✓' : '·'; ?>
                            </span>
                        <?php endforeach; ?>
                    </div>
                    <small class="text-muted">
                        Vert = encaissement saisi pour ce mois. Jaune = en attente.
                        Le rapprochement se fait sur le champ « mois concerné » de l'encaissement.
                    </small>
                <?php endif; ?>

                <?php if ( ! empty( $encs ) ) : ?>
                    <div class="table-responsive mt-3">
                        <table class="table table-sm mb-0">
                            <thead>
                                <tr>
                                    <th>Date écriture</th>
                                    <th>Mois</th>
                                    <th class="text-end">Loyer</th>
                                    <th class="text-end">Acompte</th>
                                    <th class="text-end">Autres</th>
                                    <th>Mode</th>
                                    <th>Statut</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ( $encs as $e ) : ?>
                                    <tr>
                                        <td><?php echo esc_html( mysql2date( 'd.m.Y', $e['date_ecriture'] ) ); ?></td>
                                        <td><?php echo esc_html( $e['mois_concerne'] ?: '—' ); ?></td>
                                        <td class="text-end"><?php echo number_format( (float) $e['montant_loyer'], 2, ',', "\xc2\xa0" ); ?></td>
                                        <td class="text-end"><?php echo number_format( (float) $e['montant_acompte'], 2, ',', "\xc2\xa0" ); ?></td>
                                        <td class="text-end"><?php echo number_format( (float) $e['montant_autres'], 2, ',', "\xc2\xa0" ); ?></td>
                                        <td><?php echo esc_html( $modes_paiement[ $e['mode'] ] ?? $e['mode'] ); ?></td>
                                        <td>
                                            <?php
                                            $cls = $e['statut'] === 'valide' ? 'bg-success'
                                                 : ( $e['statut'] === 'annule' ? 'bg-secondary' : 'bg-warning text-dark' );
                                            ?>
                                            <span class="badge <?php echo $cls; ?>"><?php echo esc_html( $e['statut'] ); ?></span>
                                        </td>
                                        <td class="text-end">
                                            <a href="<?php echo esc_url( Gerance_Frontend::url( 'encaissements', 'modifier', $e['id'] ) ); ?>"
                                               class="btn btn-sm btn-outline-primary">
                                                <i class="bi bi-pencil"></i>
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else : ?>
                    <p class="text-muted mb-0">Aucun encaissement saisi pour ce bail.</p>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <script>
    (function(){
        var loyer = document.querySelector('input[name="loyer_mensuel_net"]');
        var acompte = document.querySelector('input[name="acompte_mensuel_charges"]');
        var out = document.getElementById('bail-total-mensuel');
        if (!loyer || !acompte || !out) return;
        function parseNum(v) {
            if (!v) return 0;
            v = String(v).replace(/[\s'\u00a0]/g, '').replace(',', '.');
            var n = parseFloat(v);
            return isNaN(n) ? 0 : n;
        }
        function recompute() {
            var t = parseNum(loyer.value) + parseNum(acompte.value);
            out.textContent = t.toFixed(2).replace('.', ',') + ' CHF';
        }
        loyer.addEventListener('input', recompute);
        acompte.addEventListener('input', recompute);
        recompute();
    })();
    </script>

    <?php
    return;
}

// ============================================================
// Liste des baux
// ============================================================

$filtres = array();
$f_statut = isset( $_GET['statut'] ) ? sanitize_key( $_GET['statut'] ) : '';
$f_immeuble = isset( $_GET['immeuble_id'] ) ? absint( $_GET['immeuble_id'] ) : 0;
$f_bien = isset( $_GET['bien_id'] ) ? absint( $_GET['bien_id'] ) : 0;
if ( $f_statut && isset( $statuts_bail[ $f_statut ] ) ) $filtres['statut'] = $f_statut;
if ( $f_immeuble ) $filtres['immeuble_id'] = $f_immeuble;
if ( $f_bien ) $filtres['bien_id'] = $f_bien;

$baux = Gerance_DB::get_baux_enrichis( $filtres );
$immeubles = Gerance_DB::get_rows( 'immeubles', array(), 'nom ASC' );

// Comptage par statut (sans tenir compte des autres filtres pour les onglets)
$nb_actifs = Gerance_DB::count( 'baux', array( 'statut' => 'actif' ) );
$nb_resilies = Gerance_DB::count( 'baux', array( 'statut' => 'resilie' ) );
$nb_archives = Gerance_DB::count( 'baux', array( 'statut' => 'archive' ) );
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h2 class="mb-0">Baux</h2>
    <a href="<?php echo esc_url( Gerance_Frontend::url( 'baux', 'nouveau' ) ); ?>" class="btn btn-primary">
        <i class="bi bi-plus-lg"></i> Nouveau bail
    </a>
</div>

<ul class="nav nav-pills mb-3">
    <li class="nav-item">
        <a class="nav-link <?php echo $f_statut === '' ? 'active' : ''; ?>"
           href="<?php echo esc_url( $base_url ); ?>">
            Tous <span class="badge bg-light text-dark ms-1"><?php echo $nb_actifs + $nb_resilies + $nb_archives; ?></span>
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?php echo $f_statut === 'actif' ? 'active' : ''; ?>"
           href="<?php echo esc_url( add_query_arg( 'statut', 'actif', $base_url ) ); ?>">
            Actifs <span class="badge bg-success ms-1"><?php echo $nb_actifs; ?></span>
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?php echo $f_statut === 'resilie' ? 'active' : ''; ?>"
           href="<?php echo esc_url( add_query_arg( 'statut', 'resilie', $base_url ) ); ?>">
            Résiliés <span class="badge bg-secondary ms-1"><?php echo $nb_resilies; ?></span>
        </a>
    </li>
    <?php if ( $nb_archives > 0 ) : ?>
        <li class="nav-item">
            <a class="nav-link <?php echo $f_statut === 'archive' ? 'active' : ''; ?>"
               href="<?php echo esc_url( add_query_arg( 'statut', 'archive', $base_url ) ); ?>">
                Archivés <span class="badge bg-light text-dark ms-1"><?php echo $nb_archives; ?></span>
            </a>
        </li>
    <?php endif; ?>
</ul>

<?php if ( count( $immeubles ) > 1 ) : ?>
    <div class="gerance-toolbar mb-3">
        <form method="get" action="<?php echo esc_url( $base_url ); ?>" class="gerance-toolbar-filter">
            <?php if ( $f_statut ) : ?>
                <input type="hidden" name="statut" value="<?php echo esc_attr( $f_statut ); ?>">
            <?php endif; ?>
            <label class="form-label me-2 mb-0">Immeuble :</label>
            <select name="immeuble_id" class="form-select form-select-sm" style="max-width: 280px;"
                    onchange="this.form.submit();">
                <option value="">— Tous —</option>
                <?php foreach ( $immeubles as $im ) : ?>
                    <option value="<?php echo (int) $im['id']; ?>"
                        <?php echo Gerance_Form::selected( $im['id'], $f_immeuble ); ?>>
                        <?php echo esc_html( $im['nom'] ); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>
<?php endif; ?>

<?php if ( empty( $baux ) ) : ?>
    <div class="alert alert-info">
        <?php if ( $f_statut || $f_immeuble || $f_bien ) : ?>
            Aucun bail ne correspond aux filtres appliqués.
        <?php else : ?>
            Aucun bail n'est encore enregistré.
            <a href="<?php echo esc_url( Gerance_Frontend::url( 'baux', 'nouveau' ) ); ?>">Créer le premier bail</a>.
        <?php endif; ?>
    </div>
<?php else : ?>
    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Bien</th>
                        <th>Locataire</th>
                        <th>Entrée</th>
                        <th>Sortie</th>
                        <th class="text-end">Loyer net</th>
                        <th class="text-end">Acompte</th>
                        <th>Statut</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ( $baux as $b ) :
                        $cls = $b['statut'] === 'actif' ? 'bg-success'
                             : ( $b['statut'] === 'resilie' ? 'bg-secondary' : 'bg-light text-dark' );
                        $nom_loc = trim( ( $b['personne_nom'] ?? '' ) . ' ' . ( $b['personne_prenom'] ?? '' ) );
                    ?>
                        <tr>
                            <td>
                                <a href="<?php echo esc_url( Gerance_Frontend::url( 'baux', 'modifier', $b['id'] ) ); ?>">
                                    <strong><?php echo esc_html( $b['bien_designation'] ?? '—' ); ?></strong>
                                </a>
                                <?php if ( ! empty( $b['immeuble_nom'] ) ) : ?>
                                    <div class="text-muted small"><?php echo esc_html( $b['immeuble_nom'] ); ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?php echo esc_html( $nom_loc ?: '—' ); ?></td>
                            <td><?php echo esc_html( mysql2date( 'd.m.Y', $b['date_entree'] ) ); ?></td>
                            <td>
                                <?php echo $b['date_sortie'] ? esc_html( mysql2date( 'd.m.Y', $b['date_sortie'] ) ) : '<span class="text-muted">—</span>'; ?>
                            </td>
                            <td class="text-end"><?php echo number_format( (float) $b['loyer_mensuel_net'], 2, ',', "\xc2\xa0" ); ?></td>
                            <td class="text-end"><?php echo number_format( (float) $b['acompte_mensuel_charges'], 2, ',', "\xc2\xa0" ); ?></td>
                            <td><span class="badge <?php echo $cls; ?>"><?php echo esc_html( $statuts_bail[ $b['statut'] ] ?? $b['statut'] ); ?></span></td>
                            <td class="text-end">
                                <a href="<?php echo esc_url( Gerance_Frontend::url( 'baux', 'modifier', $b['id'] ) ); ?>"
                                   class="btn btn-sm btn-outline-primary" title="Modifier / voir">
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
