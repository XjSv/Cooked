<?php
/**
 * Cooked Related Recipes
 *
 * @package     Cooked
 * @subpackage  Related Recipes
 * @since       1.12.0
 */

namespace Cooked\Recipe;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * RelatedRecipes Class
 *
 * Handles related recipes via a single on-demand WP_Query: recipes sharing at least
 * one term in any enabled taxonomy (categories, cuisines, cooking methods, tags, diets),
 * ordered randomly. No caching or pre-calculation.
 *
 * @since 1.12.0
 */
class RelatedRecipes {

    /**
     * Get default shortcode attributes.
     *
     * @return array<string, mixed>
     */
    public static function get_default_atts() {
        $default_atts = [
            'id'                    => false,
            'include_ids'           => false,
            'title'                 => __( 'Related Recipes', 'cooked' ),
            'limit'                 => 4,
            'columns'               => 2,
            'hide_image'            => false,
            'hide_excerpt'          => false,
            'hide_author'           => false,
            'match_categories'      => true,
            'match_cuisines'        => true,
            'match_cooking_methods' => true,
            'match_tags'            => true,
            'match_diets'           => true,
        ];

        /**
         * Filter default attributes for the related recipes shortcode.
         *
         * @since 1.12.0
         *
         * @param array $default_atts Default shortcode attributes.
         */
        return apply_filters( 'cooked_related_recipes_default_atts', $default_atts );
    }

    /**
     * Get related recipes (on-demand query, no cache).
     * Uses all enabled taxonomies with OR relation and orderby rand.
     *
     * @param int                  $recipe_id Recipe ID.
     * @param array<string, mixed> $atts      Shortcode attributes.
     * @return array<int, array{id: int}>
     */
    public static function get_related_recipes( $recipe_id, $atts ) {
        // A recipe that is not published (draft, pending) only for users who can read it.
        $source_recipe = \Cooked_Recipes::get( $recipe_id, true, false, false, false, current_user_can( 'read_post', $recipe_id ) ? 'any' : 'publish' );
        if ( empty( $source_recipe ) ) {
            return [];
        }

        return self::find_related_recipes( $source_recipe, $atts );
    }

    /**
     * Find related recipes: pinned include_ids first, then one WP_Query with
     * tax_query (all taxonomies OR) and orderby rand to fill remaining slots.
     *
     * @param array<string, mixed> $source_recipe Source recipe data.
     * @param array<string, mixed> $atts          Shortcode attributes.
     * @return array<int, array{id: int}>
     */
    public static function find_related_recipes( $source_recipe, $atts ) {
        $recipe_id   = $source_recipe['id'];
        $limit       = isset( $atts['limit'] ) ? max( 1, (int) $atts['limit'] ) : 4;
        $include_ids = array_slice( self::parse_include_ids( $atts, $recipe_id ), 0, $limit );
        $remaining   = $limit - count( $include_ids );
        $related_ids = [];

        if ( $remaining > 0 ) {
            $clauses       = [];
            $taxonomy_atts = [
                'cp_recipe_category'       => 'match_categories',
                'cp_recipe_cuisine'        => 'match_cuisines',
                'cp_recipe_cooking_method' => 'match_cooking_methods',
                'cp_recipe_tags'           => 'match_tags',
                'cp_recipe_diet'           => 'match_diets',
            ];
            foreach ( $taxonomy_atts as $taxonomy => $att_key ) {
                if ( ! isset( $atts[ $att_key ] ) || ! wp_validate_boolean( $atts[ $att_key ] ) ) {
                    continue;
                }
                $terms = self::get_recipe_terms( $recipe_id, $taxonomy );
                if ( ! empty( $terms ) ) {
                    $clauses[] = [
						'taxonomy' => $taxonomy,
						'field'    => 'term_id',
						'terms'    => $terms,
					];
                }
            }

            if ( empty( $clauses ) && empty( $include_ids ) ) {
                return [];
            }

            if ( ! empty( $clauses ) ) {
                $query_args = [
                    'post_type'      => 'cp_recipe',
                    'post_status'    => 'publish',
                    'post__not_in'   => array_merge( [ $recipe_id ], $include_ids ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- Small list: this recipe and the ones already picked.
                    'posts_per_page' => $remaining,
                    'orderby'        => 'rand',
                    'fields'         => 'ids',
                    'tax_query'      => array_merge( [ 'relation' => 'OR' ], $clauses ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Related recipes share terms.
                ];

                $current_language = false;
                if ( class_exists( 'Cooked_Multilingual' ) && \Cooked_Multilingual::is_multilingual_active() ) {
                    $current_language = \Cooked_Multilingual::get_current_language();
                }
                $query_args = apply_filters( 'cooked_related_recipes_query_args', $query_args, $current_language );

                $query       = new \WP_Query( $query_args );
                $related_ids = ! empty( $query->posts ) ? $query->posts : [];
                wp_reset_postdata();
            }
        }

        $result = [];
        foreach ( array_merge( $include_ids, $related_ids ) as $id ) {
            $result[] = [ 'id' => $id instanceof \WP_Post ? $id->ID : (int) $id ];
        }

        /**
         * Filter the related recipe IDs before return.
         *
         * @since 1.12.0
         *
         * @param array $result        Array of [ 'id' => int ].
         * @param array $source_recipe Source recipe data.
         * @param array $atts         Shortcode attributes.
         */
        return apply_filters( 'cooked_related_recipes_result', $result, $source_recipe, $atts );
    }

    /**
     * Parse include_ids into unique IDs of published recipes, excluding the source recipe.
     *
     * @param array<string, mixed> $atts      Shortcode attributes.
     * @param int                  $recipe_id Source recipe ID.
     * @return int[]
     */
    private static function parse_include_ids( $atts, $recipe_id ) {
        if ( empty( $atts['include_ids'] ) ) {
            return [];
        }

        $raw = $atts['include_ids'];
        if ( ! is_array( $raw ) ) {
            $raw = explode( ',', str_replace( ' ', '', (string) $raw ) );
        }

        $ids       = [];
        $recipe_id = (int) $recipe_id;
        foreach ( $raw as $id ) {
            $id = absint( $id );
            if ( ! $id || $id === $recipe_id || in_array( $id, $ids, true ) ) {
                continue;
            }
            $included = get_post( $id );
            if ( ! $included || 'cp_recipe' !== $included->post_type || 'publish' !== $included->post_status ) {
                continue;
            }
            $ids[] = $id;
        }

        return $ids;
    }

    /**
     * Get recipe term IDs for a taxonomy.
     *
     * @param int    $recipe_id Recipe ID.
     * @param string $taxonomy  Taxonomy name.
     * @return int[]
     */
    public static function get_recipe_terms( $recipe_id, $taxonomy ) {
        if ( ! taxonomy_exists( $taxonomy ) ) {
            return [];
        }
        $terms = wp_get_object_terms( $recipe_id, $taxonomy, [ 'fields' => 'ids' ] );
        return is_wp_error( $terms ) ? [] : $terms;
    }
}
