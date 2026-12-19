<?php
/**
 * Recipe list template
 *
 * @package     Cooked
 * @subpackage  Templates
 * @since       1.0.0
 */

defined( 'ABSPATH' ) || exit;

global $recipes, $recipe, $_cooked_settings, $recipe_args, $current_recipe_page, $atts, $list_id_counter, $shortcode_tags;

$atts['layout'] = ( ! isset( $atts['layout'] ) || ( isset( $atts['layout'] ) && ! $atts['layout'] ) ? ( isset( $_cooked_settings['recipe_list_style'] ) ? $_cooked_settings['recipe_list_style'] : [ 'grid' => 'Cooked_Recipes' ] ) : $atts['layout'] );

$author_template_override = false;
$is_author_page           = ( ( ! isset( $atts['skip_heading'] ) && ! empty( $recipes ) && isset( $recipe_args['author_name'] ) && $recipe_args['author_name'] ) || ( ! isset( $atts['skip_heading'] ) && ! empty( $recipes ) && isset( $recipe_args['author'] ) && $recipe_args['author'] ) ? true : false );

if ( $is_author_page ) :

	$first_recipe = current( $recipes );
	$recipe_id    = $first_recipe['id'];
	$recipe       = get_post( $recipe_id );
	$author       = Cooked_Users::get( $recipe->post_author );

	// Developers: You can override the author's template page with your own if needed.
	$author_template_override = apply_filters( 'cooked_author_template_override', false, $author );

endif;

// START 'cooked_author_template_override' Filter.
if ( $author_template_override ) :

	echo wp_kses_post( $author_template_override );

else :

	$child_taxonomies = false;

	if ( $is_author_page ) :

        $hide_avatars = ( isset( $_cooked_settings['hide_author_avatars'][0] ) && 'hidden' === $_cooked_settings['hide_author_avatars'][0] ? true : false );
        echo '<div class="cooked-author-list-heading' . ( $hide_avatars ? ' cooked-no-avatar' : '' ) . '">';
            echo ( isset( $author['profile_photo'] ) && $author['profile_photo'] ? ( ! $hide_avatars ? '<span class="cooked-author-avatar">' . wp_kses_post( $author['profile_photo'] ) . '</span>' : '' ) : '' );
            /* translators: referring to the author (ex: Recipes by John Smith) */
			echo '<strong class="cooked-meta-title">' . sprintf( esc_html__( 'Recipes by %s', 'cooked' ), esc_html( $author['name'] ) ) . '</strong>';
            $browse_page_id = Cooked_Multilingual::get_browse_page_id();
            echo ( $browse_page_id ? '<br><a href="' . esc_url( get_permalink( $browse_page_id ) ) . '">' . esc_html__( 'View all recipes', 'cooked' ) . '</a>' : '' );
        echo '</div>';

	elseif ( 'true' === $atts['search'] ) :

		$size          = ( rest_sanitize_boolean( $atts['compact'] ) ? ' compact="true"' : false );
        $hide_browse   = ( rest_sanitize_boolean( $atts['hide_browse'] ) ? ' hide_browse="true"' : false );
        $hide_sorting  = ( rest_sanitize_boolean( $atts['hide_sorting'] ) ? ' hide_sorting="true"' : false );
		$inline_browse = ( rest_sanitize_boolean( $atts['inline_browse'] ) ? ' inline_browse="true"' : false );

        echo do_shortcode( '[cooked-search' . esc_attr( $size . $hide_browse . $hide_sorting . $inline_browse ) . ']' );

	endif;

    if ( isset( $recipe_args['tax_query'][0]['terms'][0], $recipe_args['tax_query'][0]['taxonomy'] ) ) :
        $taxonomy_shortcodes = [
            'cp_recipe_category'       => 'cooked-categories',
            'cp_recipe_cooking_method' => 'cooked-cooking-methods',
            'cp_recipe_cuisine'        => 'cooked-cuisines',
            'cp_recipe_tags'           => 'cooked-tags',
            'cp_recipe_diet'           => 'cooked-diets',
        ];
        $taxonomy            = $recipe_args['tax_query'][0]['taxonomy'];
        if ( isset( $taxonomy_shortcodes[ $taxonomy ] ) ) :
            $term_ids      = Cooked_Recipes::existing_term_ids( $taxonomy, $recipe_args['tax_query'][0]['terms'][0] );
            $shortcode_tag = $taxonomy_shortcodes[ $taxonomy ];
            if ( $term_ids && isset( $shortcode_tags[ $shortcode_tag ] ) ) :
                $child_taxonomies = call_user_func(
                    $shortcode_tags[ $shortcode_tag ],
                    [ 'child_of' => $term_ids[0] ]
                );
            endif;
        endif;
    endif;

	if ( $child_taxonomies ) :
		echo wp_kses_post( $child_taxonomies );
	endif;

    $recipe_count = 0;

    if ( ! empty( $recipes ) ) :
        foreach ( $recipes as $recipe_key => $recipe_item ) :
            if ( 'raw' !== $recipe_key ) :
                ++$recipe_count;
            endif;
        endforeach;
    endif;

    echo '<div class="cooked-recipe-results" data-cooked-results data-cooked-recipe-count="' . esc_attr( $recipe_count ) . '">';

    echo \Cooked_Recipes::filter_chips( $recipe_args, $atts ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped while the chips are built.

    if ( ( ! empty( $recipes ) && ! isset( $recipes['raw'] ) && count( $recipes ) >= 1 ) || ( ! empty( $recipes ) && isset( $recipes['raw'] ) && count( $recipes ) > 1 ) ) :

		++$list_id_counter;
		$recipe_list_style = apply_filters( 'cooked_recipe_list_style', [ 'grid' => 'Cooked_Recipes' ], $atts['layout'] );
		$list_style        = key( $recipe_list_style );
		$ls_method         = 'list_style_' . esc_attr( $list_style );
		$ls_class          = current( $recipe_list_style );

		echo '<section id="cooked-recipe-list-' . intval( $list_id_counter ) . '" class="cooked-clearfix cooked-recipe-' . esc_attr( $list_style ) . ' cooked-recipe-loader' . ( isset( $atts['columns'] ) && $atts['columns'] ? ' cooked-columns-' . esc_attr( $atts['columns'] ) : '' ) . '">';

		foreach ( $recipes as $key => $recipe ) :
			if ( 'raw' === $key ) :
				continue;
			endif;

			$ls_class::$ls_method( $atts );
		endforeach;

		echo '</section>';

		if ( 'true' === $atts['pagination'] ) :
			echo wp_kses_post( Cooked_Recipes::pagination( $recipes['raw'], $recipe_args ) );
		endif;

		wp_enqueue_script( 'cooked-appear' );

	else :
		$post_type_obj = get_post_type_object( 'cp_recipe' );
		echo '<p class="cooked-none-found">' . wp_kses_post( $post_type_obj->labels->not_found ) . '</p>';
	endif;

    echo '</div>';

endif;
// END 'cooked_author_template_override' Filter.
