<?php
/**
 * Recipe editor: Layout tab
 *
 * Included by cooked_render_recipe_fields(), which provides $post_id and $recipe_settings. The
 * template the recipe follows, or its own layout, then the shortcodes that show the recipe
 * elsewhere.
 *
 * @package     Cooked
 * @subpackage  Admin
 * @since       2.0.0
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="cooked-recipe-fields">
    <?php include COOKED_DIR . 'templates/admin/parts/recipe-template.php'; ?>
</div>

<?php
require COOKED_DIR . 'templates/admin/frame/recipe-shortcodes.php';
