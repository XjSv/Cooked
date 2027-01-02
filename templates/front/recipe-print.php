<?php
/**
 * Recipe print template
 *
 * @package     Cooked
 * @subpackage  Templates
 * @since       1.0.0
 * @version     2.0.0
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Public globals shared with Cooked Pro and theme templates.

global $post, $recipe_settings;

?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<?php wp_head(); ?>
	<meta name="robots" content="noindex,nofollow">
</head>
<body>
<?php

$recipe_settings = Cooked_Recipes::get_settings( $post->ID );

do_action( 'cooked_before_print_recipe' );

Cooked_Recipes::print_logo();

Cooked_Functions::print_options();

echo '<h1 id="printTitle">' . esc_html( get_the_title() ) . '</h1>';
echo wp_kses_post( wpautop( do_shortcode( Cooked_Recipes::print_content() ) ) );

Cooked_Functions::print_options_js();

do_action( 'cooked_after_print_recipe' );

wp_footer();

?>
</body>
</html>
