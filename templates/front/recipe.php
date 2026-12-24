<?php
/**
 * Recipe template
 *
 * @package     Cooked
 * @subpackage  Templates
 * @since       1.0.0
 * @version     2.0.0
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Public globals shared with Cooked Pro and theme templates.

global $post, $recipe, $recipe_settings, $cooked_timer_identifier;

if ( empty( $recipe_settings ) ) :
	$cooked_recipe_id = $post->ID;
	$recipe           = get_post( $cooked_recipe_id );
	$recipe_settings  = Cooked_Recipes::get_settings( $cooked_recipe_id );
else :
	$cooked_recipe_id = $recipe_settings['id'];
	$recipe           = get_post( $cooked_recipe_id );
	$recipe_settings  = Cooked_Recipes::get_settings( $cooked_recipe_id );
endif;

$cooked_recipe_content = ( isset( $recipe_settings['content'] ) ? $recipe_settings['content'] : \Cooked\Recipe\Templates::site_template()['content'] );
$cooked_recipe_content = apply_filters( 'cooked_pre_recipe_content', $cooked_recipe_content, $cooked_recipe_id );

global $cooked_recipe_layout_content;
$cooked_recipe_layout_content = $cooked_recipe_content;

$cooked_is_preview = \Cooked\Frontend\RecipeEmbed::is_preview();

if ( ( is_feed() && ! is_admin() ) || ( is_singular() && ! is_admin() ) || $cooked_is_preview ) :
	// Cooked_SEO::print_page_schema() prints the schema of the page's own recipe.
	if ( ! $cooked_is_preview && ( ! is_singular( 'cp_recipe' ) || get_queried_object_id() !== (int) $cooked_recipe_id ) ) :
		$cooked_recipe_seo_content = Cooked_SEO::json_ld( $recipe_settings );
	endif;

	$cooked_timer_identifier = 0;

	global $wp_embed;
	$cooked_recipe_content = $wp_embed->autoembed( $cooked_recipe_content );
else :
 	$cooked_recipe_content = strip_shortcodes( $cooked_recipe_content );
endif;

echo wp_kses_post( apply_filters( 'cooked_recipe_content', $cooked_recipe_content, $cooked_recipe_id ) );

if ( ! empty( $cooked_recipe_seo_content ) ) {
	echo $cooked_recipe_seo_content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON-LD from wp_json_encode.
}
