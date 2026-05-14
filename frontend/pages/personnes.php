<?php
/**
 * Page Personnes - CRUD (locataires, anciens locataires, contacts).
 *
 * @package Gerance
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$action = Gerance_Frontend::current_action();
$id = Gerance_Frontend::current_id();
$base_url = Gerance_Frontend::url( 'personnes' );

$roles = array(
    'locataire'        => 'Locataire',
    'ancien_locataire' => 'Ancien locataire',
    'proprietaire'     => 'Propriétaire',
    'contact'          => 'Contact',
    'autre'            => 'Autre',
);

// ============================================================
// POST
// ============================================================

if ( Gerance_Form::is_post() ) {

    if ( $action === 'supprimer' && $id ) {
        Gerance_Form::verify_nonce( 'delete_personne_' . $id, $base_url );

        $personne = Gerance_DB::get_row( 'personnes', $id );
        if ( ! $personne ) {
            Gerance_Flash::error( 'Personne introuvable.' );
            wp_safe_redirect( $base_url );
            exit;
        }

        $nb_baux = Gerance_DB::count_baux_personne( $id );
        if ( $nb_baux > 0 ) {
            Gerance_Flash::error( 'Impossible de supprimer cette personne : ' . $nb_baux . ' bail/baux lié(s). Vous pouvez modifier son rôle en « ancien locataire ».' );
            wp_safe_redirect( Gerance_Frontend::url( 'personnes', 'modifier', $id ) );
            exit;
        }

        Gerance_DB::delete( 'personnes', $id );
        Gerance_Flash::success( 'Personne « ' . trim( $personne['prenom'] . ' ' . $personne['nom'] ) . ' » supprimée.' );
        wp_safe_redirect( $base_url );
        exit;
    }

    if ( in_array( $action, array( 'nouveau', 'modifier' ), true ) ) {
        $nonce_action = $action === 'nouveau' ? 'save_personne_new' : 'save_personne_' . $id;
        Gerance_Form::verify_nonce( $nonce_action, $base_url );

        $data = array(
            'nom'             => Gerance_Form::post( 'nom' ),
            'prenom'          => Gerance_Form::post( 'prenom' ),
            'adresse'         => Gerance_Form::post( 'adresse' ),
            'code_postal'     => Gerance_Form::post( 'code_postal' ),
            'ville'           => Gerance_Form::post( 'ville' ),
            'pays'            => Gerance_Form::post( 'pays' ),
            'telephone'       => Gerance_Form::post( 'telephone' ),
            'email'           => Gerance_Form::post_email( 'email' ),
            'date_naissance'  => Gerance_Form::post_date( 'date_naissance' ),
            'n_avs'           => Gerance_Form::post( 'n_avs' ),
            'role'            => Gerance_Form::post( 'role', 'locataire' ),
            'notes'           => Gerance_Form::post_textarea( 'notes' ),
        );

        $errors = Gerance_Validator::personne( $data );

        if ( empty( $errors ) ) {
            if ( $action === 'nouveau' ) {
                $new_id = Gerance_DB::insert( 'personnes', $data );
                if ( $new_id ) {
                    Gerance_Flash::success( 'Personne « ' . trim( $data['prenom'] . ' ' . $data['nom'] ) . ' » créée.' );
                    wp_safe_redirect( Gerance_Frontend::url( 'personnes', 'modifier', $new_id ) );
                    exit;
                }
                Gerance_Flash::error( 'Échec de la création.' );
            } else {
                Gerance_DB::update( 'personnes', $id, $data );
                Gerance_Flash::success( 'Fiche mise à jour.' );
                wp_safe_redirect( Gerance_Frontend::url( 'personnes', 'modifier', $id ) );
                exit;
            }
        }
    }
}

// ============================================================
// Formulaire
// ============================================================

if ( $action === 'nouveau' || $action === 'modifier' ) {

    if ( $action === 'modifier' ) {
        $personne = Gerance_DB::get_row( 'personnes', $id );
        if ( ! $personne ) {
            Gerance_Flash::error( 'Personne introuvable.' );
            wp_safe_redirect( $base_url );
            exit;
        }
        if ( ! empty( $data ) ) {
            $personne = array_merge( $personne, $data );
        }
        $page_title = 'Modifier la fiche';
    } else {
        $personne = isset( $data ) ? $data : array(
            'nom' => '', 'prenom' => '', 'adresse' => '', 'code_postal' => '',
            'ville' => '', 'pays' => '', 'telephone' => '', 'email' => '',
            'date_naissance' => '', 'n_avs' => '', 'role' => 'locataire', 'notes' => '',
        );
        $page_title = 'Nouvelle personne';
    }
    if ( ! isset( $errors ) ) $errors = array();

    $nb_baux = $action === 'modifier' ? Gerance_DB::count_baux_personne( $id ) : 0;
?>

<div class="gerance-header">
    <h1><?php echo esc_html( $page_title ); ?></h1>
    <p class="gerance-subtitle">
        <a href="<?php echo esc_url( $base_url ); ?>"><i class="bi bi-arrow-left"></i> Retour à la liste</a>
    </p>
</div>

<form method="post" class="gerance-form" novalidate>
    <?php Gerance_Form::nonce_field( $action === 'nouveau' ? 'save_personne_new' : 'save_personne_' . $id ); ?>

    <div class="gerance-section">
        <h2>Identité</h2>
        <div class="row g-3">
            <div class="col-md-5">
                <label class="form-label">Nom <span class="text-danger">*</span></label>
                <input type="text" name="nom" required maxlength="150"
                       value="<?php echo Gerance_Form::val( $personne['nom'] ); ?>"
                       class="<?php echo esc_attr( Gerance_Form::field_class( $errors, 'nom' ) ); ?>">
                <?php Gerance_Form::field_error( $errors, 'nom' ); ?>
            </div>
            <div class="col-md-4">
                <label class="form-label">Prénom</label>
                <input type="text" name="prenom" maxlength="150"
                       value="<?php echo Gerance_Form::val( $personne['prenom'] ); ?>"
                       class="form-control">
            </div>
            <div class="col-md-3">
                <label class="form-label">Rôle</label>
                <select name="role" class="form-select">
                    <?php foreach ( $roles as $val => $lab ) : ?>
                        <option value="<?php echo esc_attr( $val ); ?>"
                                <?php echo Gerance_Form::selected( $val, $personne['role'] ); ?>>
                            <?php echo esc_html( $lab ); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label">Date de naissance</label>
                <input type="date" name="date_naissance"
                       value="<?php echo Gerance_Form::val( $personne['date_naissance'] ); ?>"
                       class="form-control">
            </div>
            <div class="col-md-4">
                <label class="form-label">N° AVS</label>
                <input type="text" name="n_avs" maxlength="20"
                       value="<?php echo Gerance_Form::val( $personne['n_avs'] ); ?>"
                       class="form-control" placeholder="756.XXXX.XXXX.XX">
            </div>
        </div>
    </div>

    <div class="gerance-section">
        <h2>Coordonnées</h2>
        <div class="row g-3">
            <div class="col-md-7">
                <label class="form-label">Adresse</label>
                <input type="text" name="adresse"
                       value="<?php echo Gerance_Form::val( $personne['adresse'] ); ?>"
                       class="form-control">
            </div>
            <div class="col-md-2">
                <label class="form-label">NPA</label>
                <input type="text" name="code_postal"
                       value="<?php echo Gerance_Form::val( $personne['code_postal'] ); ?>"
                       class="form-control">
            </div>
            <div class="col-md-3">
                <label class="form-label">Ville</label>
                <input type="text" name="ville"
                       value="<?php echo Gerance_Form::val( $personne['ville'] ); ?>"
                       class="form-control">
            </div>
            <div class="col-md-4">
                <label class="form-label">Pays</label>
                <input type="text" name="pays"
                       value="<?php echo Gerance_Form::val( $personne['pays'] ); ?>"
                       class="form-control">
            </div>
            <div class="col-md-4">
                <label class="form-label">Téléphone</label>
                <input type="tel" name="telephone"
                       value="<?php echo Gerance_Form::val( $personne['telephone'] ); ?>"
                       class="form-control">
            </div>
            <div class="col-md-4">
                <label class="form-label">Email</label>
                <input type="email" name="email"
                       value="<?php echo Gerance_Form::val( $personne['email'] ); ?>"
                       class="<?php echo esc_attr( Gerance_Form::field_class( $errors, 'email' ) ); ?>">
                <?php Gerance_Form::field_error( $errors, 'email' ); ?>
            </div>
        </div>
    </div>

    <div class="gerance-section">
        <h2>Notes</h2>
        <textarea name="notes" rows="3" class="form-control"><?php echo Gerance_Form::ta( $personne['notes'] ); ?></textarea>
    </div>

    <div class="gerance-form-actions">
        <button type="submit" class="btn btn-primary">
            <i class="bi bi-check2"></i> Enregistrer
        </button>
        <a href="<?php echo esc_url( $base_url ); ?>" class="btn btn-light">Annuler</a>
    </div>
</form>

<?php if ( $action === 'modifier' ) : ?>
    <div class="gerance-section gerance-section-danger">
        <h2>Zone sensible</h2>
        <?php if ( $nb_baux === 0 ) : ?>
            <p>Aucun bail lié à cette personne.</p>
            <form method="post"
                  action="<?php echo esc_url( Gerance_Frontend::url( 'personnes', 'supprimer', $id ) ); ?>"
                  style="display:inline">
                <?php Gerance_Form::nonce_field( 'delete_personne_' . $id ); ?>
                <button type="submit" class="btn btn-outline-danger"
                        data-confirm="Supprimer définitivement cette personne ?">
                    <i class="bi bi-trash"></i> Supprimer
                </button>
            </form>
        <?php else : ?>
            <p class="text-muted">
                <strong><?php echo (int) $nb_baux; ?></strong> bail/baux lié(s). Suppression bloquée.
                <br>Pour archiver, modifiez son rôle en « ancien locataire ».
            </p>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php
    return;
}

// ============================================================
// Liste
// ============================================================

$filtre_role = isset( $_GET['role'] ) ? sanitize_key( $_GET['role'] ) : '';
$where = array();
if ( $filtre_role && isset( $roles[ $filtre_role ] ) ) {
    $where['role'] = $filtre_role;
}
$personnes = Gerance_DB::get_rows( 'personnes', $where, 'nom ASC, prenom ASC' );
?>

<div class="gerance-header">
    <h1>Locataires &amp; contacts</h1>
    <p class="gerance-subtitle">Toutes les personnes connues du système.</p>
</div>

<div class="gerance-toolbar">
    <a href="<?php echo esc_url( Gerance_Frontend::url( 'personnes', 'nouveau' ) ); ?>" class="btn btn-primary">
        <i class="bi bi-plus-lg"></i> Nouvelle personne
    </a>

    <form method="get" action="<?php echo esc_url( $base_url ); ?>" class="gerance-toolbar-filter">
        <label class="me-2 small text-muted">Rôle :</label>
        <select name="role" class="form-select form-select-sm" onchange="this.form.submit()">
            <option value="">Tous</option>
            <?php foreach ( $roles as $val => $lab ) : ?>
                <option value="<?php echo esc_attr( $val ); ?>"
                        <?php echo Gerance_Form::selected( $val, $filtre_role ); ?>>
                    <?php echo esc_html( $lab ); ?>
                </option>
            <?php endforeach; ?>
        </select>
    </form>
</div>

<div class="gerance-section">
    <?php if ( empty( $personnes ) ) : ?>
        <p class="text-muted mb-0">Aucune personne. <a href="<?php echo esc_url( Gerance_Frontend::url( 'personnes', 'nouveau' ) ); ?>">Créer une fiche</a>.</p>
    <?php else : ?>
        <table class="gerance-table">
            <thead>
                <tr>
                    <th>Nom</th>
                    <th>Rôle</th>
                    <th>Ville</th>
                    <th>Contact</th>
                    <th class="text-end">Baux</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ( $personnes as $p ) :
                    $url_edit = Gerance_Frontend::url( 'personnes', 'modifier', $p['id'] );
                    $label_role = isset( $roles[ $p['role'] ] ) ? $roles[ $p['role'] ] : $p['role'];
                    $badge_role = $p['role'] === 'locataire' ? 'bg-primary'
                        : ($p['role'] === 'ancien_locataire' ? 'bg-secondary' : 'bg-light text-dark');
                ?>
                    <tr>
                        <td>
                            <a href="<?php echo esc_url( $url_edit ); ?>">
                                <strong><?php echo esc_html( trim( $p['prenom'] . ' ' . $p['nom'] ) ); ?></strong>
                            </a>
                        </td>
                        <td><span class="badge <?php echo esc_attr( $badge_role ); ?>"><?php echo esc_html( $label_role ); ?></span></td>
                        <td><?php echo esc_html( trim( $p['code_postal'] . ' ' . $p['ville'] ) ); ?></td>
                        <td class="small">
                            <?php if ( $p['telephone'] ) echo '<i class="bi bi-telephone"></i> ' . esc_html( $p['telephone'] ); ?>
                            <?php if ( $p['telephone'] && $p['email'] ) echo '<br>'; ?>
                            <?php if ( $p['email'] ) echo '<i class="bi bi-envelope"></i> ' . esc_html( $p['email'] ); ?>
                        </td>
                        <td class="text-end"><?php echo (int) Gerance_DB::count_baux_personne( $p['id'] ); ?></td>
                        <td class="text-end">
                            <a href="<?php echo esc_url( $url_edit ); ?>" class="btn btn-sm btn-outline-secondary">
                                <i class="bi bi-pencil"></i>
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>
