<?php
/**
 * Recipe editor: the shortcode lists on the Layout tab
 *
 * Included by frame/recipe-layout.php, with $post_id and $recipe_settings. The shortcodes that show
 * this recipe anywhere on the site (once it is saved). The blocks of the layout itself are in the
 * editor above (Cooked\Admin\LayoutEditor), and the timer is on the Directions tab. The 1.x
 * reference is classic/recipe-shortcodes.php.
 *
 * @package     Cooked
 * @subpackage  Admin
 * @since       2.0.0
 */

defined( 'ABSPATH' ) || exit;

$cooked_shortcode_groups = \Cooked\Admin\LayoutEditor::shortcodes( empty( $recipe_settings ) ? 0 : intval( $post_id ) );
unset( $cooked_shortcode_groups['template'], $cooked_shortcode_groups['directions'] );
?>
<div class="cooked-recipe-fields cooked-shortcodes-fields">

    <?php do_action( 'cooked_recipe_shortcodes_before' ); ?>

    <?php include COOKED_DIR . 'templates/admin/parts/shortcode-groups.php'; ?>

    <?php do_action( 'cooked_recipe_shortcodes_after' ); ?>

</div>
