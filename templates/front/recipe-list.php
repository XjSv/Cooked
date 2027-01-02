<?php
/**
 * Recipe list template
 *
 * @package     Cooked
 * @subpackage  Templates
 * @since       1.0.0
 * @version     2.0.0
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Public globals shared with Cooked Pro and theme templates.

global $recipes, $recipe, $_cooked_settings, $recipe_args, $current_recipe_page, $atts, $list_id_counter, $shortcode_tags;

$atts['layout'] = ( ! isset( $atts['layout'] ) || ( isset( $atts['layout'] ) && ! $atts['layout'] ) ? ( isset( $_cooked_settings['recipe_list_style'] ) ? $_cooked_settings['recipe_list_style'] : [ 'grid' => 'Cooked_Recipes' ] ) : $atts['layout'] );

$cooked_author_template_override = false;
$cooked_is_author_page           = ( ( ! isset( $atts['skip_heading'] ) && ! empty( $recipes ) && isset( $recipe_args['author_name'] ) && $recipe_args['author_name'] ) || ( ! isset( $atts['skip_heading'] ) && ! empty( $recipes ) && isset( $recipe_args['author'] ) && $recipe_args['author'] ) ? true : false );

if ( $cooked_is_author_page ) :

	$cooked_first_recipe = current( $recipes );
	$cooked_recipe_id    = $cooked_first_recipe['id'];
	$recipe              = get_post( $cooked_recipe_id );
	$cooked_author       = Cooked_Users::get( $recipe->post_author );

	// Developers: You can override the author's template page with your own if needed.
	$cooked_author_template_override = apply_filters( 'cooked_author_template_override', false, $cooked_author );

endif;

// START 'cooked_author_template_override' Filter.
if ( $cooked_author_template_override ) :

	echo wp_kses_post( $cooked_author_template_override );

else :

	$cooked_child_taxonomies = false;

	if ( $cooked_is_author_page ) :

        $cooked_hide_avatars = ( isset( $_cooked_settings['hide_author_avatars'][0] ) && 'hidden' === $_cooked_settings['hide_author_avatars'][0] ? true : false );
        echo '<div class="cooked-author-list-heading' . ( $cooked_hide_avatars ? ' cooked-no-avatar' : '' ) . '">';
            echo ( isset( $cooked_author['profile_photo'] ) && $cooked_author['profile_photo'] ? ( ! $cooked_hide_avatars ? '<span class="cooked-author-avatar">' . wp_kses_post( $cooked_author['profile_photo'] ) . '</span>' : '' ) : '' );
            /* translators: referring to the author (ex: Recipes by John Smith) */
			echo '<strong class="cooked-meta-title">' . sprintf( esc_html__( 'Recipes by %s', 'cooked' ), esc_html( $cooked_author['name'] ) ) . '</strong>';
            $cooked_browse_page_id = Cooked_Multilingual::get_browse_page_id();
            echo ( $cooked_browse_page_id ? '<br><a href="' . esc_url( get_permalink( $cooked_browse_page_id ) ) . '">' . esc_html__( 'View all recipes', 'cooked' ) . '</a>' : '' );
        echo '</div>';

	elseif ( 'true' === $atts['search'] ) :

		$cooked_size          = ( rest_sanitize_boolean( $atts['compact'] ) ? ' compact="true"' : false );
        $cooked_hide_browse   = ( rest_sanitize_boolean( $atts['hide_browse'] ) ? ' hide_browse="true"' : false );
        $cooked_hide_sorting  = ( rest_sanitize_boolean( $atts['hide_sorting'] ) ? ' hide_sorting="true"' : false );
		$cooked_inline_browse = ( rest_sanitize_boolean( $atts['inline_browse'] ) ? ' inline_browse="true"' : false );

        echo do_shortcode( '[cooked-search' . esc_attr( $cooked_size . $cooked_hide_browse . $cooked_hide_sorting . $cooked_inline_browse ) . ']' );

	endif;

    if ( isset( $recipe_args['tax_query'][0]['terms'][0], $recipe_args['tax_query'][0]['taxonomy'] ) ) :
        $cooked_taxonomy_shortcodes = [
            'cp_recipe_category'       => 'cooked-categories',
            'cp_recipe_cooking_method' => 'cooked-cooking-methods',
            'cp_recipe_cuisine'        => 'cooked-cuisines',
            'cp_recipe_tags'           => 'cooked-tags',
            'cp_recipe_diet'           => 'cooked-diets',
        ];
        $taxonomy                   = $recipe_args['tax_query'][0]['taxonomy'];
        if ( isset( $cooked_taxonomy_shortcodes[ $taxonomy ] ) ) :
            $cooked_term_ids      = Cooked_Recipes::existing_term_ids( $taxonomy, $recipe_args['tax_query'][0]['terms'][0] );
            $cooked_shortcode_tag = $cooked_taxonomy_shortcodes[ $taxonomy ];
            if ( $cooked_term_ids && isset( $shortcode_tags[ $cooked_shortcode_tag ] ) ) :
                $cooked_child_taxonomies = call_user_func(
                    $shortcode_tags[ $cooked_shortcode_tag ],
                    [ 'child_of' => $cooked_term_ids[0] ]
                );
            endif;
        endif;
    endif;

	if ( $cooked_child_taxonomies ) :
		echo wp_kses_post( $cooked_child_taxonomies );
	endif;

    $cooked_recipe_count = 0;

    if ( ! empty( $recipes ) ) :
        foreach ( $recipes as $cooked_recipe_key => $cooked_recipe_item ) :
            if ( 'raw' !== $cooked_recipe_key ) :
                ++$cooked_recipe_count;
            endif;
        endforeach;
    endif;

    // All matching recipes the visitor can get to, not only the ones on this page.
    $cooked_recipe_total = 'true' === $atts['pagination'] && isset( $recipes['raw'] ) ? max( (int) $recipes['raw']->found_posts, $cooked_recipe_count ) : $cooked_recipe_count;

    $cooked_default_filters = Cooked_Recipes::active_default_filters( $recipe_args );

    echo '<div class="cooked-recipe-results" data-cooked-results data-cooked-recipe-count="' . esc_attr( $cooked_recipe_count ) . '" data-cooked-recipe-total="' . esc_attr( $cooked_recipe_total ) . '"' . ( $cooked_default_filters ? ' data-cooked-default-filters="' . esc_attr( wp_json_encode( $cooked_default_filters ) ) . '"' : '' ) . '>';

    if ( $cooked_is_author_page || 'true' !== $atts['search'] ) :
        echo \Cooked_Recipes::search_box_state(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped while the search form is built.
    endif;

    echo \Cooked_Recipes::filter_chips( $recipe_args, $atts ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped while the chips are built.

    if ( ( ! empty( $recipes ) && ! isset( $recipes['raw'] ) && count( $recipes ) >= 1 ) || ( ! empty( $recipes ) && isset( $recipes['raw'] ) && count( $recipes ) > 1 ) ) :

		++$list_id_counter;
		$cooked_recipe_list_style = apply_filters( 'cooked_recipe_list_style', [ 'grid' => 'Cooked_Recipes' ], $atts['layout'] );
		$cooked_list_style        = key( $cooked_recipe_list_style );
		$cooked_ls_method         = 'list_style_' . esc_attr( $cooked_list_style );
		$cooked_ls_class          = current( $cooked_recipe_list_style );

		echo '<section id="cooked-recipe-list-' . intval( $list_id_counter ) . '" class="cooked-clearfix cooked-recipe-' . esc_attr( $cooked_list_style ) . ' cooked-recipe-loader' . ( isset( $atts['columns'] ) && $atts['columns'] ? ' cooked-columns-' . esc_attr( $atts['columns'] ) : '' ) . '">';

		foreach ( $recipes as $cooked_key => $recipe ) :
			if ( 'raw' === $cooked_key ) :
				continue;
			endif;

			$cooked_ls_class::$cooked_ls_method( $atts );
		endforeach;

		echo '</section>';

		if ( 'true' === $atts['pagination'] ) :
			echo wp_kses_post( Cooked_Recipes::pagination( $recipes['raw'], $recipe_args ) );
		endif;

		wp_enqueue_script( 'cooked-appear' );

	else :
		$cooked_post_type_obj = get_post_type_object( 'cp_recipe' );
		echo '<p class="cooked-none-found">' . wp_kses_post( $cooked_post_type_obj->labels->not_found ) . '</p>';
	endif;

    echo '</div>';

endif;
// END 'cooked_author_template_override' Filter.
