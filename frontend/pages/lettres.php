<?php
/**
 * Page Lettres-types.
 *
 * Actions :
 *  /gerance/lettres/                       → liste des modèles
 *  /gerance/lettres/nouveau/               → créer modèle
 *  /gerance/lettres/modifier/{id}/         → éditer modèle
 *  /gerance/lettres/supprimer/{id}/        → POST supprimer modèle
 *  /gerance/lettres/generer/{id}/?bail=X   → formulaire de génération (variables à compléter)
 *  /gerance/lettres/render/{id}/?bail=X    → rendu HTML A4
 *  /gerance/lettres/texte/{id}/?bail=X     → rendu texte brut
 *  /gerance/lettres/historique/            → historique des lettres générées
 *
 * @package Gerance
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$action = Gerance_Frontend::current_action();
$id = Gerance_Frontend::current_id();
$base_url = Gerance_Frontend::url( 'lettres' );

$categories = array(
    'impayes'      => 'Impayés / contentieux',
    'loyer'        => 'Modification de loyer',
    'bail'         => 'Vie du bail',
    'edl'          => 'États des lieux',
    'reglement'    => 'Règlement de maison',
    'sinistres'    => 'Sinistres / assurances',
    'tiers'        => 'Fournisseurs / administration',
    'autre'        => 'Autre',
);

// ============================================================
// POST handlers
// ============================================================

if ( Gerance_Form::is_post() ) {
    if ( $action === 'supprimer' && $id ) {
        Gerance_Form::verify_nonce( 'delete_lettre_' . $id, $base_url );
        Gerance_DB::delete( 'lettres_modeles', $id );
        Gerance_Flash::success( 'Modèle supprimé.' );
        wp_safe_redirect( $base_url );
        exit;
    }

    if ( $action === 'nouveau' ) {
        Gerance_Form::verify_nonce( 'save_lettre_new', $base_url );
        $data = array(
            'slug'             => sanitize_title( Gerance_Form::post( 'slug', '' ) ),
            'categorie'        => Gerance_Form::post( 'categorie', 'autre' ),
            'titre'            => Gerance_Form::post( 'titre' ),
            'description'      => Gerance_Form::post_textarea( 'description' ),
            'objet'            => Gerance_Form::post( 'objet' ),
            'corps'            => Gerance_Form::post_textarea( 'corps' ),
            'mentions_legales' => Gerance_Form::post_textarea( 'mentions_legales' ),
            'recommande'       => Gerance_Form::post_int( 'recommande' ) ? 1 : 0,
            'ordre'            => Gerance_Form::post_int( 'ordre', 100 ),
            'actif'            => Gerance_Form::post_int( 'actif', 1 ) ? 1 : 0,
        );
        // Validation simple
        $errors = array();
        if ( empty( $data['titre'] ) ) $errors['titre'] = 'Titre requis.';
        if ( empty( $data['slug'] ) ) $data['slug'] = sanitize_title( $data['titre'] );
        if ( empty( $data['corps'] ) ) $errors['corps'] = 'Corps requis.';
        // Slug unique
        if ( empty( $errors ) ) {
            global $wpdb;
            $exists = $wpdb->get_var( $wpdb->prepare(
                "SELECT id FROM " . Gerance_DB::table( 'lettres_modeles' ) . " WHERE slug = %s LIMIT 1",
                $data['slug']
            ) );
            if ( $exists ) {
                $errors['slug'] = 'Ce slug est déjà utilisé.';
            }
        }
        if ( empty( $errors ) ) {
            $new_id = Gerance_DB::insert( 'lettres_modeles', $data );
            Gerance_Flash::success( 'Modèle créé.' );
            wp_safe_redirect( Gerance_Frontend::url( 'lettres', 'modifier', $new_id ) );
            exit;
        }
    }

    if ( $action === 'modifier' && $id ) {
        Gerance_Form::verify_nonce( 'save_lettre_' . $id, $base_url );
        $data = array(
            'categorie'        => Gerance_Form::post( 'categorie', 'autre' ),
            'titre'            => Gerance_Form::post( 'titre' ),
            'description'      => Gerance_Form::post_textarea( 'description' ),
            'objet'            => Gerance_Form::post( 'objet' ),
            'corps'            => Gerance_Form::post_textarea( 'corps' ),
            'mentions_legales' => Gerance_Form::post_textarea( 'mentions_legales' ),
            'recommande'       => Gerance_Form::post_int( 'recommande' ) ? 1 : 0,
            'ordre'            => Gerance_Form::post_int( 'ordre', 100 ),
            'actif'            => Gerance_Form::post_int( 'actif', 1 ) ? 1 : 0,
        );
        $errors = array();
        if ( empty( $data['titre'] ) ) $errors['titre'] = 'Titre requis.';
        if ( empty( $data['corps'] ) ) $errors['corps'] = 'Corps requis.';

        if ( empty( $errors ) ) {
            Gerance_DB::update( 'lettres_modeles', $id, $data );
            Gerance_Flash::success( 'Modèle mis à jour.' );
            wp_safe_redirect( Gerance_Frontend::url( 'lettres', 'modifier', $id ) );
            exit;
        }
    }
}

// ============================================================
// Action render : HTML A4
// ============================================================

if ( $action === 'render' && $id ) {
    $modele = Gerance_DB::get_row( 'lettres_modeles', $id );
    if ( ! $modele || ! $modele['actif'] ) {
        Gerance_Flash::error( 'Modèle introuvable ou inactif.' );
        wp_safe_redirect( $base_url );
        exit;
    }

    $bail_id = isset( $_GET['bail'] ) ? absint( $_GET['bail'] ) : 0;
    $sinistre_id = isset( $_GET['sinistre'] ) ? absint( $_GET['sinistre'] ) : 0;
    $ctx = Gerance_Lettre_Engine::contexte_depuis_bail( $bail_id );
    if ( $sinistre_id ) { $ctx = Gerance_Lettre_Engine::enrichir_avec_sinistre( $ctx, $sinistre_id ); }

    // Override depuis les paramètres GET (variables saisies manuellement)
    if ( isset( $_GET['vars'] ) && is_array( $_GET['vars'] ) ) {
        foreach ( $_GET['vars'] as $k => $v ) {
            $k = sanitize_key( $k );
            $ctx[ $k ] = wp_unslash( sanitize_textarea_field( $v ) );
        }
    }

    // Tracer dans l'historique
    Gerance_DB::insert( 'lettres_historique', array(
        'modele_id'        => $modele['id'],
        'modele_slug'      => $modele['slug'],
        'bail_id'          => $bail_id ?: null,
        'personne_id'      => null,
        'destinataire_nom' => $ctx['locataire_nom_complet'] ?? '',
        'objet'            => Gerance_Lettre_Engine::appliquer_variables( $modele['objet'] ?? '', $ctx ),
        'corps_genere'     => Gerance_Lettre_Engine::appliquer_variables( $modele['corps'] ?? '', $ctx ),
        'variables_json'   => wp_json_encode( $ctx ),
        'mode_envoi'       => 'pdf',
        'statut'           => 'genere',
    ) );

    while ( ob_get_level() > 0 ) { ob_end_clean(); }
    echo Gerance_Lettre_Engine::render_html( array(
        'modele'   => $modele,
        'contexte' => $ctx,
    ) );
    exit;
}

// ============================================================
// Action texte : version texte brut
// ============================================================

if ( $action === 'texte' && $id ) {
    $modele = Gerance_DB::get_row( 'lettres_modeles', $id );
    if ( ! $modele ) {
        Gerance_Flash::error( 'Modèle introuvable.' );
        wp_safe_redirect( $base_url );
        exit;
    }
    $bail_id = isset( $_GET['bail'] ) ? absint( $_GET['bail'] ) : 0;
    $sinistre_id = isset( $_GET['sinistre'] ) ? absint( $_GET['sinistre'] ) : 0;
    $ctx = Gerance_Lettre_Engine::contexte_depuis_bail( $bail_id );
    if ( $sinistre_id ) { $ctx = Gerance_Lettre_Engine::enrichir_avec_sinistre( $ctx, $sinistre_id ); }
    if ( isset( $_GET['vars'] ) && is_array( $_GET['vars'] ) ) {
        foreach ( $_GET['vars'] as $k => $v ) {
            $k = sanitize_key( $k );
            $ctx[ $k ] = wp_unslash( sanitize_textarea_field( $v ) );
        }
    }
    $texte = Gerance_Lettre_Engine::render_texte( array( 'modele' => $modele, 'contexte' => $ctx ) );
    ?>
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="mb-0">Version texte — <?php echo esc_html( $modele['titre'] ); ?></h2>
        <a href="<?php echo esc_url( $base_url ); ?>" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> Retour aux modèles
        </a>
    </div>
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <strong>Texte copiable pour email</strong>
            <button type="button" class="btn btn-sm btn-primary" onclick="navigator.clipboard.writeText(document.getElementById('texte-content').innerText); this.innerHTML='<i class=\'bi bi-check\'></i> Copié !'">
                <i class="bi bi-clipboard"></i> Copier
            </button>
        </div>
        <div class="card-body">
            <pre id="texte-content" style="background:#f8fafc;padding:18px;border-radius:6px;white-space:pre-wrap;font-family:monospace;font-size:13px;line-height:1.5;"><?php echo esc_html( $texte ); ?></pre>
        </div>
    </div>
    <?php
    return;
}

// ============================================================
// Action generer : formulaire pour compléter les variables manquantes
// ============================================================

if ( $action === 'generer' && $id ) {
    $modele = Gerance_DB::get_row( 'lettres_modeles', $id );
    if ( ! $modele ) {
        Gerance_Flash::error( 'Modèle introuvable.' );
        wp_safe_redirect( $base_url );
        exit;
    }

    $bail_id = isset( $_GET['bail'] ) ? absint( $_GET['bail'] ) : 0;
    $sinistre_id = isset( $_GET['sinistre'] ) ? absint( $_GET['sinistre'] ) : 0;
    $ctx = Gerance_Lettre_Engine::contexte_depuis_bail( $bail_id );
    if ( $sinistre_id ) { $ctx = Gerance_Lettre_Engine::enrichir_avec_sinistre( $ctx, $sinistre_id ); }

    // Détecter les variables manquantes dans le corps + objet
    $vars_dans_modele = Gerance_Lettre_Engine::variables_manquantes( $modele['corps'] . ' ' . $modele['objet'] );

    // Liste tous les baux pour le sélecteur
    global $wpdb;
    $tba = Gerance_DB::table( 'baux' );
    $tb  = Gerance_DB::table( 'biens' );
    $tp  = Gerance_DB::table( 'personnes' );
    $baux = $wpdb->get_results(
        "SELECT ba.id, ba.statut, b.designation, p.nom, p.prenom
           FROM $tba ba
           LEFT JOIN $tb b ON b.id = ba.bien_id
           LEFT JOIN $tp p ON p.id = ba.personne_id
          WHERE ba.statut = 'actif'
          ORDER BY p.nom ASC", ARRAY_A );

    $vars_libelles = array();
    foreach ( Gerance_Lettre_Engine::variables_disponibles() as $cat => $vs ) {
        foreach ( $vs as $k => $lib ) $vars_libelles[ $k ] = $lib;
    }
    ?>

    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="mb-0">Générer : <?php echo esc_html( $modele['titre'] ); ?></h2>
        <a href="<?php echo esc_url( $base_url ); ?>" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> Retour aux modèles
        </a>
    </div>

    <?php if ( ! empty( $modele['mentions_legales'] ) ) : ?>
        <div class="alert alert-warning">
            <strong><i class="bi bi-exclamation-triangle"></i> À lire attentivement avant impression :</strong>
            <pre style="white-space:pre-line;margin:8px 0 0;font-family:inherit;"><?php echo esc_html( $modele['mentions_legales'] ); ?></pre>
        </div>
    <?php endif; ?>

    <?php $is_tiers = ( $modele['categorie'] === 'tiers' ); ?>

    <?php if ( ! $is_tiers ) : ?>
    <!-- Étape 1 : sélection du bail (formulaire GET qui recharge cette même page avec ?bail=X) -->
    <div class="card mb-3">
        <div class="card-header"><strong>Étape 1 — Sélection du destinataire</strong></div>
        <div class="card-body">
            <form method="get" action="<?php echo esc_url( Gerance_Frontend::url( 'lettres', 'generer', $id ) ); ?>" class="row g-3 align-items-end">
                <?php if ( $sinistre_id ) : ?>
                    <input type="hidden" name="sinistre" value="<?php echo (int) $sinistre_id; ?>">
                <?php endif; ?>
                <div class="col-md-8">
                    <label class="form-label fw-bold">
                        <?php echo $sinistre_id ? 'Locataire à mentionner (optionnel pour courriers d\'assurance)' : 'Locataire (bail actif)'; ?>
                    </label>
                    <select name="bail" class="form-select"<?php echo $sinistre_id ? '' : ' required'; ?>>
                        <option value="">— <?php echo $sinistre_id ? 'Sans locataire lié' : 'Sélectionner un bail'; ?> —</option>
                        <?php foreach ( $baux as $b ) :
                            $lab = trim( ( $b['prenom'] ?? '' ) . ' ' . ( $b['nom'] ?? '' ) );
                            if ( ! empty( $b['designation'] ) ) $lab .= ' — ' . $b['designation'];
                        ?>
                            <option value="<?php echo (int) $b['id']; ?>" <?php selected( $bail_id, $b['id'] ); ?>>
                                <?php echo esc_html( $lab ); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="bi bi-arrow-right-circle"></i> <?php echo $sinistre_id ? 'Continuer' : 'Charger ce destinataire'; ?>
                    </button>
                </div>
            </form>

            <?php if ( $bail_id ) : ?>
                <div class="alert alert-info py-2 mt-3 mb-0 small">
                    <strong>Destinataire chargé :</strong> <?php echo esc_html( $ctx['locataire_nom_complet'] ?? '?' ); ?>
                    <?php if ( ! empty( $ctx['locataire_adresse'] ) ) : ?>
                        — <?php echo esc_html( $ctx['locataire_adresse'] ); ?>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <?php else : ?>
    <!-- Catégorie tiers : pas de sélection de bail, destinataire saisi librement dans l'étape 2 -->
    <div class="alert alert-info">
        <strong><i class="bi bi-building"></i> Courrier vers un tiers (fournisseur ou administration)</strong>
        — saisissez le destinataire et les variables ci-dessous, puis générez le PDF.
    </div>
    <?php endif; ?>

    <?php if ( $is_tiers || $bail_id || $sinistre_id ) : ?>

    <!-- Étape 2 : compléter les variables et générer -->
    <form method="get" action="<?php echo esc_url( Gerance_Frontend::url( 'lettres', 'render', $id ) ); ?>" target="_blank">
        <input type="hidden" name="bail" value="<?php echo (int) $bail_id; ?>">
        <?php if ( $sinistre_id ) : ?>
            <input type="hidden" name="sinistre" value="<?php echo (int) $sinistre_id; ?>">
        <?php endif; ?>

        <?php
        // Détecter automatiquement les variables à compléter :
        // toute variable dans le modèle dont le libellé descriptif se termine par "— à compléter"
        $vars_manuelles = array();
        foreach ( Gerance_Lettre_Engine::variables_disponibles() as $cat => $vars ) {
            foreach ( $vars as $k => $lib ) {
                if ( strpos( $lib, 'à compléter' ) !== false || $k === 'civilite' ) {
                    $vars_manuelles[] = $k;
                }
            }
        }
        $vars_a_completer = array_intersect( $vars_dans_modele, $vars_manuelles );
        ?>

        <?php if ( ! empty( $vars_a_completer ) ) : ?>
        <div class="card mt-3 mb-3">
            <div class="card-header"><strong>Variables à compléter ou ajuster</strong></div>
            <div class="card-body">
                <div class="row g-3">
                    <?php foreach ( $vars_a_completer as $v ) :
                        $libelle = $vars_libelles[ $v ] ?? $v;
                        $val = $ctx[ $v ] ?? '';
                        $textarea_vars = array(
                            'detail_impaye', 'autorite_conciliation',
                            'motivation_hausse', 'motivation_resiliation',
                            'detail_calcul', 'detail_retenues',
                            'observations_edl', 'travaux_a_realiser',
                            'description_faits', 'regles_concernees',
                            'commentaire_libre',
                            // Sinistres
                            'description_sinistre', 'cause_presumee', 'circonstances',
                            'tiers_implications', 'liste_pieces_jointes',
                            'description_situation', 'demande_specifique',
                            'contenu_courrier', 'rappel_faits', 'motifs_contestation',
                            'elements_justificatifs',
                            // Tiers
                            'destinataire_adresse', 'motifs_contestation_facture',
                            'demande_correction', 'motif_resiliation',
                            'description_intervention', 'contraintes',
                            'description_manquement', 'prestation_attendue',
                            'introduction', 'expose_situation',
                            'demande_administrative', 'pieces_jointes',
                        );
                        $is_textarea = in_array( $v, $textarea_vars, true );
                    ?>
                        <div class="col-md-6">
                            <label class="form-label small">
                                <code><?php echo esc_html( $v ); ?></code>
                                — <?php echo esc_html( $libelle ); ?>
                            </label>
                            <?php if ( $is_textarea ) : ?>
                                <textarea name="vars[<?php echo esc_attr( $v ); ?>]" rows="3" class="form-control"><?php echo esc_textarea( $val ); ?></textarea>
                            <?php elseif ( $v === 'civilite' ) : ?>
                                <select name="vars[civilite]" class="form-select">
                                    <option value="Madame, Monsieur" <?php selected( $val, 'Madame, Monsieur' ); ?>>Madame, Monsieur</option>
                                    <option value="Monsieur" <?php selected( $val, 'Monsieur' ); ?>>Monsieur</option>
                                    <option value="Madame" <?php selected( $val, 'Madame' ); ?>>Madame</option>
                                </select>
                            <?php else : ?>
                                <input type="text" name="vars[<?php echo esc_attr( $v ); ?>]"
                                       value="<?php echo esc_attr( $val ); ?>"
                                       class="form-control">
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <div class="d-flex gap-2 mb-3">
            <button type="submit" class="btn btn-primary">
                <i class="bi bi-printer"></i> Générer le PDF A4
            </button>
            <button type="submit" formaction="<?php echo esc_url( Gerance_Frontend::url( 'lettres', 'texte', $id ) ); ?>"
                    formtarget="_self" class="btn btn-outline-primary">
                <i class="bi bi-clipboard"></i> Version texte (email)
            </button>
        </div>
    </form>

    <!-- Aperçu corps -->
    <div class="card mb-3">
        <div class="card-header">
            <strong>Aperçu du corps</strong> (variables remplacées, [variable_manquante] surlignée)
        </div>
        <div class="card-body">
            <div style="white-space:pre-line;font-family:Georgia,serif;line-height:1.6;">
                <strong>Objet :</strong> <?php echo esc_html( Gerance_Lettre_Engine::appliquer_variables( $modele['objet'], $ctx, true ) ); ?>
            </div>
            <hr>
            <div style="white-space:pre-line;font-family:Georgia,serif;line-height:1.6;"><?php echo esc_html( Gerance_Lettre_Engine::appliquer_variables( $modele['corps'], $ctx, true ) ); ?></div>
        </div>
    </div>

    <?php endif; ?>

    <?php
    return;
}

// ============================================================
// Action nouveau / modifier : éditeur de modèle
// ============================================================

if ( $action === 'nouveau' || ( $action === 'modifier' && $id ) ) {
    $is_new = $action === 'nouveau';
    if ( ! $is_new ) {
        $modele = Gerance_DB::get_row( 'lettres_modeles', $id );
        if ( ! $modele ) {
            Gerance_Flash::error( 'Modèle introuvable.' );
            wp_safe_redirect( $base_url );
            exit;
        }
    } else {
        $modele = array(
            'slug' => '', 'categorie' => 'autre', 'titre' => '', 'description' => '',
            'objet' => '', 'corps' => '', 'mentions_legales' => '',
            'recommande' => 0, 'ordre' => 100, 'actif' => 1,
        );
    }
    if ( isset( $data ) && is_array( $data ) ) {
        $modele = array_merge( $modele, $data );
    }
    $errors = isset( $errors ) ? $errors : array();
    $form_action = $is_new
        ? Gerance_Frontend::url( 'lettres', 'nouveau' )
        : Gerance_Frontend::url( 'lettres', 'modifier', $id );
    ?>

    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="mb-0">
            <?php echo $is_new ? 'Nouveau modèle' : 'Modifier modèle'; ?>
            <?php if ( ! $is_new ) : ?>
                <small class="text-muted">— <?php echo esc_html( $modele['titre'] ); ?></small>
            <?php endif; ?>
        </h2>
        <a href="<?php echo esc_url( $base_url ); ?>" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> Retour
        </a>
    </div>

    <form method="post" action="<?php echo esc_url( $form_action ); ?>" class="row g-3">
        <?php Gerance_Form::nonce_field( $is_new ? 'save_lettre_new' : 'save_lettre_' . $id ); ?>

        <div class="col-md-8">
            <div class="card">
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-8">
                            <label class="form-label">Titre <span class="text-danger">*</span></label>
                            <input type="text" name="titre" required
                                   value="<?php echo Gerance_Form::val( $modele['titre'] ); ?>"
                                   class="form-control <?php echo Gerance_Form::field_class( $errors, 'titre', '' ); ?>">
                            <?php Gerance_Form::field_error( $errors, 'titre' ); ?>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Catégorie</label>
                            <select name="categorie" class="form-select">
                                <?php foreach ( $categories as $k => $v ) : ?>
                                    <option value="<?php echo esc_attr( $k ); ?>" <?php echo Gerance_Form::selected( $k, $modele['categorie'] ); ?>>
                                        <?php echo esc_html( $v ); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <?php if ( $is_new ) : ?>
                        <div class="col-12">
                            <label class="form-label">Slug technique <small class="text-muted">(laisser vide pour auto-générer depuis le titre)</small></label>
                            <input type="text" name="slug" pattern="[a-z0-9_]+"
                                   value="<?php echo Gerance_Form::val( $modele['slug'] ); ?>"
                                   class="form-control <?php echo Gerance_Form::field_class( $errors, 'slug', '' ); ?>">
                            <?php Gerance_Form::field_error( $errors, 'slug' ); ?>
                        </div>
                        <?php endif; ?>

                        <div class="col-12">
                            <label class="form-label">Description <small class="text-muted">(usage interne, non imprimée)</small></label>
                            <textarea name="description" rows="2" class="form-control"><?php echo Gerance_Form::ta( $modele['description'] ); ?></textarea>
                        </div>

                        <div class="col-12">
                            <label class="form-label">Objet du courrier <span class="text-danger">*</span></label>
                            <input type="text" name="objet" required
                                   value="<?php echo Gerance_Form::val( $modele['objet'] ); ?>"
                                   class="form-control">
                            <small class="text-muted">Variables disponibles ci-contre (à droite).</small>
                        </div>

                        <div class="col-12">
                            <label class="form-label">Corps du courrier <span class="text-danger">*</span></label>
                            <textarea name="corps" rows="18" class="form-control font-monospace" style="font-size:13px;line-height:1.5;"><?php echo Gerance_Form::ta( $modele['corps'] ); ?></textarea>
                            <?php Gerance_Form::field_error( $errors, 'corps' ); ?>
                            <small class="text-muted">Utiliser <code>{{nom_variable}}</code> pour les insertions automatiques. Les sauts de ligne sont préservés.</small>
                        </div>

                        <div class="col-12">
                            <label class="form-label">Mentions légales / avertissements <small class="text-muted">(affichées au bailleur uniquement, non imprimées)</small></label>
                            <textarea name="mentions_legales" rows="4" class="form-control"><?php echo Gerance_Form::ta( $modele['mentions_legales'] ); ?></textarea>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Ordre d'affichage</label>
                            <input type="number" name="ordre" value="<?php echo (int) $modele['ordre']; ?>" class="form-control">
                        </div>
                        <div class="col-md-4">
                            <div class="form-check mt-4">
                                <input type="checkbox" name="recommande" value="1" id="recommande"
                                       <?php checked( $modele['recommande'], 1 ); ?>
                                       class="form-check-input">
                                <label for="recommande" class="form-check-label">Envoi recommandé</label>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-check mt-4">
                                <input type="checkbox" name="actif" value="1" id="actif"
                                       <?php checked( $modele['actif'], 1 ); ?>
                                       class="form-check-input">
                                <label for="actif" class="form-check-label">Modèle actif</label>
                            </div>
                        </div>
                    </div>

                    <hr>
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-save"></i> <?php echo $is_new ? 'Créer le modèle' : 'Enregistrer'; ?>
                    </button>
                    <?php if ( ! $is_new ) : ?>
                        <a href="<?php echo esc_url( Gerance_Frontend::url( 'lettres', 'generer', $id ) ); ?>"
                           class="btn btn-success">
                            <i class="bi bi-printer"></i> Générer ce modèle
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Sidebar variables -->
        <div class="col-md-4">
            <div class="card">
                <div class="card-header"><strong>Variables disponibles</strong></div>
                <div class="card-body p-2" style="max-height: 600px; overflow-y: auto;">
                    <?php foreach ( Gerance_Lettre_Engine::variables_disponibles() as $cat => $vars ) : ?>
                        <h6 class="mt-2 mb-1 small text-uppercase text-muted"><?php echo esc_html( $cat ); ?></h6>
                        <table class="table table-sm mb-2">
                            <tbody>
                                <?php foreach ( $vars as $key => $lib ) : ?>
                                    <tr>
                                        <td style="width:50%;"><code class="small">{{<?php echo esc_html( $key ); ?>}}</code></td>
                                        <td class="small text-muted"><?php echo esc_html( $lib ); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </form>

    <?php
    return;
}

// ============================================================
// Liste des modèles
// ============================================================

$modeles = Gerance_DB::get_rows( 'lettres_modeles', array(), 'ordre ASC, titre ASC' );

// Grouper par catégorie
$par_cat = array();
foreach ( $modeles as $m ) {
    $par_cat[ $m['categorie'] ][] = $m;
}
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h2 class="mb-0">Lettres-types locataires</h2>
    <a href="<?php echo esc_url( Gerance_Frontend::url( 'lettres', 'nouveau' ) ); ?>" class="btn btn-primary">
        <i class="bi bi-plus-lg"></i> Nouveau modèle
    </a>
</div>

<?php if ( empty( $modeles ) ) : ?>
    <div class="alert alert-info">
        Aucun modèle de lettre. <a href="<?php echo esc_url( Gerance_Frontend::url( 'lettres', 'nouveau' ) ); ?>">Créer le premier modèle</a>.
    </div>
<?php else : ?>
    <?php foreach ( $categories as $cat_slug => $cat_label ) :
        if ( empty( $par_cat[ $cat_slug ] ) ) continue;
    ?>
        <div class="card mb-3">
            <div class="card-header bg-light">
                <strong><?php echo esc_html( $cat_label ); ?></strong>
                <span class="badge bg-secondary ms-2"><?php echo count( $par_cat[ $cat_slug ] ); ?></span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover mb-0 align-middle">
                    <thead>
                        <tr>
                            <th>Titre</th>
                            <th>Objet</th>
                            <th class="text-center">Recommandé</th>
                            <th class="text-center">Actif</th>
                            <th class="text-end" style="width:200px;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ( $par_cat[ $cat_slug ] as $m ) : ?>
                            <tr>
                                <td>
                                    <strong><?php echo esc_html( $m['titre'] ); ?></strong>
                                    <?php if ( ! empty( $m['description'] ) ) : ?>
                                        <div class="text-muted small"><?php echo esc_html( wp_trim_words( $m['description'], 25 ) ); ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-muted small"><?php echo esc_html( $m['objet'] ); ?></td>
                                <td class="text-center">
                                    <?php if ( $m['recommande'] ) : ?>
                                        <span class="badge bg-danger">R</span>
                                    <?php else : ?>
                                        —
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <?php if ( $m['actif'] ) : ?>
                                        <i class="bi bi-check-circle-fill text-success"></i>
                                    <?php else : ?>
                                        <i class="bi bi-x-circle text-muted"></i>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <a href="<?php echo esc_url( Gerance_Frontend::url( 'lettres', 'generer', $m['id'] ) ); ?>"
                                       class="btn btn-sm btn-success" title="Générer ce courrier">
                                        <i class="bi bi-printer"></i>
                                    </a>
                                    <a href="<?php echo esc_url( Gerance_Frontend::url( 'lettres', 'modifier', $m['id'] ) ); ?>"
                                       class="btn btn-sm btn-outline-primary" title="Modifier le modèle">
                                        <i class="bi bi-pencil"></i>
                                    </a>
                                    <form method="post" action="<?php echo esc_url( Gerance_Frontend::url( 'lettres', 'supprimer', $m['id'] ) ); ?>"
                                          style="display:inline-block;"
                                          onsubmit="return confirm('Supprimer définitivement ce modèle ?');">
                                        <?php Gerance_Form::nonce_field( 'delete_lettre_' . $m['id'] ); ?>
                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="Supprimer">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endforeach; ?>
<?php endif; ?>

<div class="alert alert-info small mb-0">
    <strong>v0.7.0 — Phase 7 (lettres-types) :</strong>
    Cette livraison inclut les 3 modèles « impayés » prioritaires (rappel amiable, mise en demeure 257d CO, résiliation extraordinaire).
    Les 9 autres modèles (modifications de loyer, vie du bail, EDL, restitution caution, etc.) suivront en v0.7.1 et v0.7.2.
    Vous pouvez d'ores et déjà créer vos propres modèles ou modifier ceux existants — tout est éditable.
</div>
