<?php
/**
 * Affichage des messages flash en haut de la zone de contenu.
 *
 * Inclus depuis layout.php juste avant l'inclusion de la page.
 *
 * @package Gerance
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$messages = Gerance_Flash::consume();
if ( empty( $messages ) ) {
    return;
}
?>
<div class="gerance-flash">
    <?php foreach ( $messages as $m ) :
        $level = isset( $m['level'] ) ? $m['level'] : 'info';
        $msg = isset( $m['message'] ) ? $m['message'] : '';
    ?>
        <div class="alert alert-<?php echo esc_attr( $level ); ?>" role="alert">
            <?php echo esc_html( $msg ); ?>
        </div>
    <?php endforeach; ?>
</div>
