<?php
/**
 * Single recipe template
 *
 * @package     Cooked
 * @subpackage  Templates
 * @since       1.0.0
 * @version     2.0.0
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Public globals shared with Cooked Pro and theme templates.

global $recipe, $recipe_settings, $recipe_classes, $_cooked_settings;

if ( ! is_array( $recipe ) ) {
	return false;
}

$cooked_recipe_array = $recipe;
$cooked_recipe_post  = get_post( $recipe['id'] );
$recipe_settings     = Cooked_Recipes::card_settings( $recipe );
$recipe_classes      = ! $recipe_classes ? apply_filters( 'cooked_single_recipe_classes', [ 'cooked-recipe', 'has-post-thumbnail' ], $recipe ) : apply_filters( 'cooked_single_recipe_classes', $recipe_classes, $recipe );
$recipe              = $cooked_recipe_array;

// A password-protected or members-only recipe keeps its excerpt private.
$cooked_show_excerpt = in_array( 'excerpt', $_cooked_settings['recipe_info_display_options'], true ) && ! empty( $recipe_settings['excerpt'] ) && Cooked_Recipes::visitor_can_view( $recipe['id'] );
$cooked_show_excerpt = $cooked_show_excerpt && isset( $args['hide_excerpt'] ) && ! rest_sanitize_boolean( $args['hide_excerpt'] );

if ( is_array( $recipe_classes ) && ! empty( $recipe_classes ) ) {
	array_walk( $recipe_classes, 'esc_attr' );
} else {
	$recipe_classes = [];
}

echo '<article class="' . esc_attr( implode( ' ', $recipe_classes ) ) . ' cooked-recipe-card cooked-recipe-card-modern-centered">';

    do_action( 'cooked_recipe_grid_before_recipe', $recipe );

    do_action( 'cooked_recipe_grid_before_image', $recipe );

    // The image link repeats the title link below: hidden from screen readers and the tab order
    // (it has no text of its own, so it would be an unnamed link).
    echo has_post_thumbnail( $recipe['id'] ) ? '<a href="' . esc_url( get_permalink( $recipe['id'] ) ) . '" class="cooked-recipe-card-image" style="background-image:url(' . esc_url( get_the_post_thumbnail_url( $recipe['id'], 'cooked-medium' ) ) . ');" aria-hidden="true" tabindex="-1"></a>' : '<span class="cooked-recipe-image-empty"></span>';

    do_action( 'cooked_recipe_grid_after_image', $recipe );

    echo '<span class="cooked-recipe-card-content">';

        do_action( 'cooked_recipe_grid_before_name', $recipe );

        echo '<a href="' . esc_url( get_permalink( $recipe['id'] ) ) . '" class="cooked-recipe-card-title">' . esc_html( $recipe_settings['title'] ) . '</a>';

        do_action( 'cooked_recipe_grid_after_name', $recipe );

// A recipe whose author no longer exists (or never had one) shows no byline.
$cooked_show_author = in_array( 'author', $_cooked_settings['recipe_info_display_options'], true ) && ! empty( $recipe['author']['name'] );

if ( $cooked_show_author && ! $cooked_show_excerpt ) :
	echo '<span class="cooked-recipe-card-sep"></span>';
        endif;

        do_action( 'cooked_recipe_grid_before_author', $recipe );

if ( $cooked_show_author ) :
	echo '<span class="cooked-recipe-card-author">';
		$cooked_author = $recipe['author'];
		/* translators: referring to the author (ex: By John Smith) */
		echo wp_kses_post( sprintf( __( 'By %s', 'cooked' ), '<strong>' . esc_html( $cooked_author['name'] ) . '</strong>' ) );
	echo '</span>';
        endif;

        do_action( 'cooked_recipe_grid_after_author', $recipe );

if ( $cooked_show_excerpt ) :
	echo '<span class="cooked-recipe-card-sep"></span>';
        endif;

        do_action( 'cooked_recipe_grid_before_excerpt', $recipe );

if ( $cooked_show_excerpt ) :
	echo '<span class="cooked-recipe-card-excerpt">' . wp_kses_post( $recipe_settings['excerpt'] ) . '</span>';
        endif;

        do_action( 'cooked_recipe_grid_after_excerpt', $recipe );

    echo '</span>';

    do_action( 'cooked_recipe_grid_after_recipe', $recipe );

echo '</article>';
