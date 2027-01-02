<?php
/**
 * WP Recipe Maker Import Class
 *
 * @package     Cooked_Recipe_Maker_Recipes
 * @subpackage  Cooked_Recipe_Maker_Recipes / Core
 * @since       1.11.2
 */

namespace Cooked\Import;

use Cooked\Blocks\PostRecipes;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cooked_Recipe_Maker Class
 *
 * This class handles the Delicious Recipes import functionality.
 *
 * @since 1.11.2
 */
class RecipeMaker {

    /**
     * The import type.
     *
     * @since 1.11.2
     * @access public
     * @var string
     */
    public $import_type = 'wp_recipe_maker';

    /**
     * The constructor.
     *
     * @since 1.11.2
     * @access public
     */
    public function __construct() {}

    /**
     * Get Delicious Recipes.
     *
     * @since 1.11.2
     * @access public
     * @return int[] Recipe post IDs.
     */
    public static function get_recipes() {
        $wp_recipe_maker_recipes = [];

        $args = [
            'post_type'      => 'wprm_recipe',
            'posts_per_page' => -1,
            'post_status'    => 'any',
            'fields'         => 'ids',
            'meta_query'     => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Admin-only import lookup.
                [
                    'key'     => 'wprm_type',
                    'value'   => 'food',
                    'compare' => '=',
                ],
            ],
        ];

        $_recipes = new \WP_Query( $args );

        if ( ! empty( $_recipes->posts ) ) {
            foreach ( $_recipes->posts as $rid ) {
                $wp_recipe_maker_recipes[] = $rid instanceof \WP_Post ? $rid->ID : (int) $rid;
            }
        }

        return $wp_recipe_maker_recipes;
    }

    /**
     * Import Delicious Recipes.
     *
     * @since 1.11.2
     * @access public
     * @param int $id Recipe ID to import.
     * @return array{status: bool, message: string, ranges?: string} Whether the recipe was imported, the error if not, and the ingredients with a range as amount.
     * @throws \Throwable Any error while the recipe is saved.
     */
    public static function import_recipe( $id ) {
        $post = get_post( $id );

        // Create new cp_recipe post.
        $new_cp_recipe                   = [];
        $new_cp_recipe['post_type']      = 'cp_recipe';
        $new_cp_recipe['post_status']    = 'draft';
        $new_cp_recipe['post_title']     = isset( $post->post_title ) ? sanitize_text_field( $post->post_title ) : '';
        $new_cp_recipe['post_content']   = isset( $post->post_content ) ? sanitize_text_field( $post->post_content ) : '';
        $new_cp_recipe['post_author']    = isset( $post->post_author ) ? absint( $post->post_author ) : 0;
        $new_cp_recipe['post_excerpt']   = isset( $post->post_excerpt ) ? sanitize_text_field( $post->post_excerpt ) : '';
        $new_cp_recipe['ping_status']    = isset( $post->ping_status ) ? sanitize_text_field( $post->ping_status ) : '';
        $new_cp_recipe['comment_status'] = isset( $post->comment_status ) ? sanitize_text_field( $post->comment_status ) : '';

        $new_recipe_id = wp_insert_post( wp_slash( $new_cp_recipe ), true );
        if ( is_wp_error( $new_recipe_id ) ) {
            return [
                'status'  => false,
                'message' => __( 'Error importing WP Recipe Maker recipe.', 'cooked' ),
            ];
        }

        try {
            return self::save_recipe_data( $new_recipe_id, $id, $post );
        } catch ( \Throwable $e ) {
            // Running the import again would create a second copy next to a half-finished one.
            wp_delete_post( $new_recipe_id, true );
            throw $e;
        }
    }

    /**
     * Saves the data of an imported recipe.
     *
     * @since 2.0.0
     * @param int           $new_recipe_id New recipe ID.
     * @param int           $id            Source recipe ID.
     * @param \WP_Post|null $post          Source recipe.
     * @return array{status: bool, message: string, ranges?: string} Whether the recipe was saved, the error if not, and the ingredients with a range as amount.
     */
    private static function save_recipe_data( $new_recipe_id, $id, $post ) {
        $post_meta  = get_post_custom( $id );
        $wprm_notes = isset( $post_meta['wprm_notes'][0] ) ? \Cooked_Functions::safe_unserialize( $post_meta['wprm_notes'][0] ) : '';

        // Insert new post meta data.
        $new_cp_recipe_meta                    = [];
        $new_cp_recipe_meta['cooked_version']  = COOKED_VERSION;
        $new_cp_recipe_meta['excerpt']         = isset( $post->post_content ) ? sanitize_text_field( $post->post_content ) : '';
        $new_cp_recipe_meta['seo_description'] = isset( $post->post_content ) ? sanitize_text_field( $post->post_content ) : '';
        $new_cp_recipe_meta['notes']           = ! empty( $wprm_notes ) ? wp_kses_post( $wprm_notes ) : '';

        $new_cp_recipe_meta['difficulty_level'] = 1;
        $new_cp_recipe_meta['prep_time']        = isset( $post_meta['wprm_prep_time'][0] ) ? (int) $post_meta['wprm_prep_time'][0] : 0;
        $new_cp_recipe_meta['cook_time']        = isset( $post_meta['wprm_cook_time'][0] ) ? (int) $post_meta['wprm_cook_time'][0] : 0;
        $new_cp_recipe_meta['rest_time']        = self::custom_minutes( $post_meta );
        $new_cp_recipe_meta['total_time']       = isset( $post_meta['wprm_total_time'][0] ) ? max( 0, (int) $post_meta['wprm_total_time'][0] ) : 0;
        if ( ! $new_cp_recipe_meta['total_time'] ) {
            $new_cp_recipe_meta['total_time'] = $new_cp_recipe_meta['prep_time'] + $new_cp_recipe_meta['rest_time'] + $new_cp_recipe_meta['cook_time'];
        }

        // Recipe Ingredients.
        $recipeIngredients                 = isset( $post_meta['wprm_ingredients'][0] ) ? \Cooked_Functions::safe_unserialize( $post_meta['wprm_ingredients'][0] ) : [];
        $recipeIngredients                 = is_array( $recipeIngredients ) ? $recipeIngredients : [];
        $new_cp_recipe_meta['ingredients'] = [];

        $measurements = \Cooked_Measurements::get();

        if ( ! empty( $recipeIngredients ) ) {
            foreach ( $recipeIngredients as $section ) {
                // Check if this is a section with a name.
                if ( isset( $section['name'] ) && ! empty( $section['name'] ) ) {
                    $new_cp_recipe_meta['ingredients'][] = [
                        'section_heading_name' => $section['name'],
                    ];
                }

                // Process ingredients in this section.
                if ( isset( $section['ingredients'] ) && ! empty( $section['ingredients'] ) ) {
                    foreach ( $section['ingredients'] as $ingredient ) {
                        // WP Recipe Maker units are free text ("cups", "tbsp."): map them to Cooked's.
                        $parts = \Cooked_Measurements::import_ingredient_parts(
                            ! empty( $ingredient['amount'] ) ? $ingredient['amount'] : '',
                            ! empty( $ingredient['unit'] ) ? $ingredient['unit'] : '',
                            ! empty( $ingredient['name'] ) ? $ingredient['name'] : '',
                            $measurements
                        );

                        $new_cp_recipe_meta['ingredients'][] = [
                            'amount'          => $parts['amount'],
                            'measurement'     => $parts['measurement'],
                            'name'            => $parts['name'],
                            'url'             => '',
                            'description'     => ( ! empty( $ingredient['notes'] ) ? $ingredient['notes'] : '' ),
                            'sub_amount'      => '',
                            'sub_measurement' => '',
                            'sub_name'        => '',
                        ];
                    }
                }
            }
        }

        // Recipe Instructions.
        $recipeInstructions               = isset( $post_meta['wprm_instructions'][0] ) ? \Cooked_Functions::safe_unserialize( $post_meta['wprm_instructions'][0] ) : [];
        $recipeInstructions               = is_array( $recipeInstructions ) ? $recipeInstructions : [];
        $new_cp_recipe_meta['directions'] = [];

        if ( ! empty( $recipeInstructions ) ) {
            foreach ( $recipeInstructions as $section ) {
                // Check if this is a section with a name.
                if ( isset( $section['name'] ) && ! empty( $section['name'] ) ) {
                    $new_cp_recipe_meta['directions'][] = [
                        'section_heading_name' => $section['name'],
                    ];
                }

                // Process instructions in this section.
                if ( isset( $section['instructions'] ) && ! empty( $section['instructions'] ) ) {
                    foreach ( $section['instructions'] as $instruction ) {
                        $new_cp_recipe_meta['directions'][] = [
                            'image'   => isset( $instruction['image'] ) && 0 !== $instruction['image'] ? $instruction['image'] : '',
                            'content' => isset( $instruction['text'] ) ? $instruction['text'] : '',
                        ];
                    }
                }
            }
        }

        // Gallery.
        $videoGalleryVids              = isset( $post_meta['wprm_video_embed'][0] ) ? $post_meta['wprm_video_embed'][0] : '';
        $new_cp_recipe_meta['gallery'] = [
            'type'      => 'cooked',
            'video_url' => $videoGalleryVids,
            'items'     => [],
        ];

        $servings = sanitize_text_field( $post_meta['wprm_servings'][0] ?? '' );

        // WP Recipe Maker shows its default unit when the recipe has none.
        $serving_size = ! empty( $post_meta['wprm_nutrition_serving_size'][0] ) ? $post_meta['wprm_nutrition_serving_size'][0] : '';
        if ( $serving_size ) {
            $wprm_settings = get_option( 'wprm_settings', [] );
            $serving_unit  = ! empty( $post_meta['wprm_nutrition_serving_unit'][0] ) ? $post_meta['wprm_nutrition_serving_unit'][0] : ( $wprm_settings['nutrition_default_serving_unit'] ?? 'g' );
            $serving_size  = trim( sanitize_text_field( $serving_size . ' ' . trim( $serving_unit ) ) );
        }

        // Nutrition Data.
        $new_cp_recipe_meta['nutrition']['serving_size'] = $serving_size;
        $new_cp_recipe_meta['nutrition']['servings']     = preg_match( '/[1-9]/', $servings ) ? (string) \Cooked_Measurements::servings_number( $servings ) : '';
        // WP Recipe Maker also stores calories from fat, vitamins D, E, K, B6 and B12, thiamin,
        // riboflavin, niacin, folate, biotin, pantothenic acid, phosphorus, iodine, magnesium,
        // zinc and more; Cooked has no nutrition fields for those, so they are not imported.
        $new_cp_recipe_meta['nutrition']['calories']    = isset( $post_meta['wprm_nutrition_calories'][0] ) ? sanitize_text_field( $post_meta['wprm_nutrition_calories'][0] ) : '';
        $new_cp_recipe_meta['nutrition']['fat']         = isset( $post_meta['wprm_nutrition_fat'][0] ) ? sanitize_text_field( $post_meta['wprm_nutrition_fat'][0] ) : '';
        $new_cp_recipe_meta['nutrition']['sat_fat']     = isset( $post_meta['wprm_nutrition_saturated_fat'][0] ) ? sanitize_text_field( $post_meta['wprm_nutrition_saturated_fat'][0] ) : '';
        $new_cp_recipe_meta['nutrition']['trans_fat']   = isset( $post_meta['wprm_nutrition_trans_fat'][0] ) ? sanitize_text_field( $post_meta['wprm_nutrition_trans_fat'][0] ) : '';
        $new_cp_recipe_meta['nutrition']['cholesterol'] = isset( $post_meta['wprm_nutrition_cholesterol'][0] ) ? sanitize_text_field( $post_meta['wprm_nutrition_cholesterol'][0] ) : '';
        $new_cp_recipe_meta['nutrition']['sodium']      = isset( $post_meta['wprm_nutrition_sodium'][0] ) ? sanitize_text_field( $post_meta['wprm_nutrition_sodium'][0] ) : '';
        $new_cp_recipe_meta['nutrition']['potassium']   = isset( $post_meta['wprm_nutrition_potassium'][0] ) ? sanitize_text_field( $post_meta['wprm_nutrition_potassium'][0] ) : '';
        $new_cp_recipe_meta['nutrition']['carbs']       = isset( $post_meta['wprm_nutrition_carbohydrates'][0] ) ? sanitize_text_field( $post_meta['wprm_nutrition_carbohydrates'][0] ) : '';
        $new_cp_recipe_meta['nutrition']['fiber']       = isset( $post_meta['wprm_nutrition_fiber'][0] ) ? sanitize_text_field( $post_meta['wprm_nutrition_fiber'][0] ) : '';
        $new_cp_recipe_meta['nutrition']['sugars']      = isset( $post_meta['wprm_nutrition_sugar'][0] ) ? sanitize_text_field( $post_meta['wprm_nutrition_sugar'][0] ) : '';
        $new_cp_recipe_meta['nutrition']['protein']     = isset( $post_meta['wprm_nutrition_protein'][0] ) ? sanitize_text_field( $post_meta['wprm_nutrition_protein'][0] ) : '';
        $new_cp_recipe_meta['nutrition']['vitamin_a']   = isset( $post_meta['wprm_nutrition_vitamin_a'][0] ) ? sanitize_text_field( $post_meta['wprm_nutrition_vitamin_a'][0] ) : '';
        $new_cp_recipe_meta['nutrition']['vitamin_c']   = isset( $post_meta['wprm_nutrition_vitamin_c'][0] ) ? sanitize_text_field( $post_meta['wprm_nutrition_vitamin_c'][0] ) : '';
        $new_cp_recipe_meta['nutrition']['calcium']     = isset( $post_meta['wprm_nutrition_calcium'][0] ) ? sanitize_text_field( $post_meta['wprm_nutrition_calcium'][0] ) : '';
        $new_cp_recipe_meta['nutrition']['iron']        = isset( $post_meta['wprm_nutrition_iron'][0] ) ? sanitize_text_field( $post_meta['wprm_nutrition_iron'][0] ) : '';

        // Insert new post meta data.
        if ( ! update_post_meta( $new_recipe_id, '_recipe_settings', wp_slash( $new_cp_recipe_meta ) ) ) {
            wp_delete_post( $new_recipe_id, true );
            return [
                'status'  => false,
                'message' => __( 'Error importing WP Recipe Maker recipe.', 'cooked' ),
            ];
        }
        \Cooked\Recipe\Templates::set_for_recipe( $new_recipe_id, \Cooked\Recipe\Templates::site_template()['key'] );
        update_post_meta( $new_recipe_id, Import::SOURCE_META_KEY, 'wp_recipe_maker:' . (int) $id );

        // Updte the _thumbnail_id meta.
        $thumbnail_id = get_post_meta( $id, '_thumbnail_id', true );
        update_post_meta( $new_recipe_id, '_thumbnail_id', $thumbnail_id );

        // Copy comments from old recipe to new recipe.
        Import::copy_comments( $id, $new_recipe_id );

        // WP Recipe Maker counts the ratings in comments on the recipe and on the post that shows it.
        $parent_id = (int) get_post_meta( $id, 'wprm_parent_post_id', true );
        Import::import_votes( array_filter( [ $id, $parent_id ] ), $new_recipe_id, 'wprm-comment-rating' );

        // Search engines keep showing the post, as with WP Recipe Maker.
        if ( $parent_id ) {
            update_post_meta( $new_recipe_id, PostRecipes::META_KEY, $parent_id );
        }

        // Insert recipe taxonomies. Create the terms if they don't exist.
        $recipe_taxonomies_mapping = [
            'wprm_course'  => 'cp_recipe_category',
            'wprm_cuisine' => 'cp_recipe_cuisine',
            'wprm_keyword' => 'cp_recipe_tags',
        ];

        $wp_recipe_maker_taxonomies = get_object_taxonomies( 'wprm_recipe' );
        if ( ! empty( $wp_recipe_maker_taxonomies ) ) {
            foreach ( $wp_recipe_maker_taxonomies as $taxonomy ) {
                if ( isset( $recipe_taxonomies_mapping[ $taxonomy ] ) ) {
                    $terms = wp_get_object_terms( $id, $taxonomy, [ 'fields' => 'all' ] );

                    if ( ! empty( $terms ) && ! is_wp_error( $terms ) ) {
                        $new_terms = [];

                        foreach ( $terms as $term_id ) {
                            $term = get_term( $term_id );
                            if ( ! $term instanceof \WP_Term ) {
                                continue;
                            }

                            $term_exists = term_exists( $term->name, $recipe_taxonomies_mapping[ $taxonomy ] );

                            if ( ! $term_exists ) {
                                $new_term = wp_insert_term( $term->name, $recipe_taxonomies_mapping[ $taxonomy ] );
                                if ( is_wp_error( $new_term ) ) {
                                    continue;
                                }

                                $new_term_id = (int) $new_term['term_id'];
                            } else {
                                $new_term_id = (int) $term_exists['term_id'];
                            }

                            $new_terms[] = $new_term_id;
                        }

                        wp_set_object_terms( $new_recipe_id, $new_terms, $recipe_taxonomies_mapping[ $taxonomy ], true );

                        // Update the term count.
                        wp_update_term_count( $new_terms, $recipe_taxonomies_mapping[ $taxonomy ] );
                    }
                }
            }
        }

        return [
            'status'  => true,
            'message' => '',
            'ranges'  => \Cooked_Measurements::range_report( isset( $post->post_title ) ? $post->post_title : '', $new_cp_recipe_meta['ingredients'] ),
        ];
    }

    /**
     * Adds up the custom times of a recipe, such as resting or marinating.
     *
     * @since 2.0.0
     * @param array<string[]>|false $post_meta Meta of the source recipe.
     * @return int Minutes.
     */
    private static function custom_minutes( $post_meta ) {
        // A list since WP Recipe Maker 20, which also keeps the first one in the older field.
        $times = isset( $post_meta['wprm_custom_times'][0] ) ? \Cooked_Functions::safe_unserialize( $post_meta['wprm_custom_times'][0] ) : [];
        if ( is_array( $times ) && $times ) {
            return (int) array_sum( array_map( 'intval', array_column( $times, 'time' ) ) );
        }

        return isset( $post_meta['wprm_custom_time'][0] ) ? max( 0, (int) $post_meta['wprm_custom_time'][0] ) : 0;
    }
}
