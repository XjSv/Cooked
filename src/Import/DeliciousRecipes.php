<?php
/**
 * Delicious Recipe Import Class
 *
 * @package     Cooked_Delicious_Recipes
 * @subpackage  Cooked_Delicious_Recipes / Core
 * @since       1.8.2
 */

namespace Cooked\Import;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * DeliciousRecipes Class
 *
 * This class handles the Delicious Recipes import functionality.
 *
 * @since 1.8.2
 */
class DeliciousRecipes {

    /**
     * The import type.
     *
     * @since 1.8.2
     * @access public
     * @var string
     */
    public $import_type = 'delicious_recipes';

    /**
     * The constructor.
     *
     * @since 1.8.2
     * @access public
     */
    public function __construct() {}

    /**
     * Get Delicious Recipes.
     *
     * @since 1.8.2
     * @access public
     * @return int[] Recipe post IDs.
     */
    public static function get_recipes() {
        $delicious_recipes = [];

        $args = [
            'post_type'      => 'recipe',
            'posts_per_page' => -1,
            'post_status'    => 'any',
            'fields'         => 'ids',
            'meta_query'     => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Admin-only import lookup.
                [
                    'key'     => 'delicious_recipes_metadata',
                    'compare' => 'EXISTS',
                ],
            ],
        ];

        $_recipes = new \WP_Query( $args );

        if ( ! empty( $_recipes->posts ) ) {
            foreach ( $_recipes->posts as $rid ) {
                $delicious_recipes[] = $rid instanceof \WP_Post ? $rid->ID : (int) $rid;
            }
        }

        return $delicious_recipes;
    }

    /**
     * Import Delicious Recipes.
     *
     * @since 1.8.2
     * @access public
     * @param int $id Recipe ID to import.
     * @return array{status: bool, message: string, ranges?: string} Whether the recipe was imported, the error if not, and the ingredients with a range as amount.
     * @throws \Throwable Any error while the recipe is saved.
     */
    public static function import_recipe( $id ) {
        $post             = get_post( $id );
        $post_meta        = get_post_custom( $id );
        $delicious_recipe = isset( $post_meta['delicious_recipes_metadata'][0] ) ? \Cooked_Functions::safe_unserialize( $post_meta['delicious_recipes_metadata'][0] ) : [];
        if ( ! is_array( $delicious_recipe ) ) {
            $delicious_recipe = [];
        }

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
                'message' => __( 'Error importing WP Delicious recipe.', 'cooked' ),
            ];
        }

        try {
            return self::save_recipe_data( $new_recipe_id, $id, $delicious_recipe, $post );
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
     * @param int                  $new_recipe_id    New recipe ID.
     * @param int                  $id               Source recipe ID.
     * @param array<string, mixed> $delicious_recipe WP Delicious recipe data.
     * @param \WP_Post|null        $post             Source recipe.
     * @return array{status: bool, message: string, ranges?: string} Whether the recipe was saved, the error if not, and the ingredients with a range as amount.
     */
    private static function save_recipe_data( $new_recipe_id, $id, $delicious_recipe, $post ) {
        global $_cooked_settings;

        if ( isset( $_cooked_settings['default_content'] ) ) {
            $default_content = wp_unslash( $_cooked_settings['default_content'] );
        } else {
            $default_content = \Cooked_Recipes::default_content();
        }

        // Insert new post meta data.
        $new_cp_recipe_meta                    = [];
        $new_cp_recipe_meta['cooked_version']  = COOKED_VERSION;
        $new_cp_recipe_meta['content']         = $default_content;
        $new_cp_recipe_meta['excerpt']         = isset( $delicious_recipe['recipeDescription'] ) ? sanitize_text_field( $delicious_recipe['recipeDescription'] ) : '';
        $new_cp_recipe_meta['seo_description'] = isset( $delicious_recipe['recipeDescription'] ) ? sanitize_text_field( $delicious_recipe['recipeDescription'] ) : '';
        $new_cp_recipe_meta['notes']           = isset( $delicious_recipe['recipeNotes'] ) ? wp_kses_post( $delicious_recipe['recipeNotes'] ) : '';

        // Convert beginner, intermediate, advanced to 1, 2, 3.
        $difficulty_levels                      = [
            'beginner'     => 1,
            'intermediate' => 2,
            'advanced'     => 3,
        ];
        $new_cp_recipe_meta['difficulty_level'] = isset( $delicious_recipe['difficultyLevel'] ) && isset( $difficulty_levels[ $delicious_recipe['difficultyLevel'] ] ) ? $difficulty_levels[ $delicious_recipe['difficultyLevel'] ] : 1;

        $new_cp_recipe_meta['prep_time']  = self::minutes( $delicious_recipe, 'prepTime' );
        $new_cp_recipe_meta['cook_time']  = self::minutes( $delicious_recipe, 'cookTime' );
        $new_cp_recipe_meta['rest_time']  = self::minutes( $delicious_recipe, 'restTime' );
        $new_cp_recipe_meta['total_time'] = $new_cp_recipe_meta['prep_time'] + $new_cp_recipe_meta['cook_time'] + $new_cp_recipe_meta['rest_time'];

        // Recipe Ingredients.
        $recipeIngredients                 = isset( $delicious_recipe['recipeIngredients'] ) ? $delicious_recipe['recipeIngredients'] : [];
        $new_cp_recipe_meta['ingredients'] = [];

        if ( ! empty( $recipeIngredients ) ) {
            $measurements = \Cooked_Measurements::get();

            // Each section: its title (if any), then its ingredients.
            foreach ( $recipeIngredients as $section ) {
                if ( ! empty( $section['sectionTitle'] ) ) {
                    $new_cp_recipe_meta['ingredients'][] = [
                        'section_heading_name' => $section['sectionTitle'],
                    ];
                }

                $section_ingredients = isset( $section['ingredients'] ) && is_array( $section['ingredients'] ) ? $section['ingredients'] : [];
                foreach ( $section_ingredients as $ingredient ) {
                    // WP Delicious units are free text ("cups", "tbsp."): map them to Cooked's.
                    $parts = \Cooked_Measurements::import_ingredient_parts(
                        ! empty( $ingredient['quantity'] ) ? $ingredient['quantity'] : '',
                        ! empty( $ingredient['unit'] ) ? $ingredient['unit'] : '',
                        ! empty( $ingredient['ingredient'] ) ? $ingredient['ingredient'] : '',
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

        // Recipe Instructions.
        $recipeInstructions               = isset( $delicious_recipe['recipeInstructions'] ) ? $delicious_recipe['recipeInstructions'] : [];
        $new_cp_recipe_meta['directions'] = [];

        if ( ! empty( $recipeInstructions ) ) {
            // Each section: its title (if any), then its steps.
            foreach ( $recipeInstructions as $section ) {
                if ( ! empty( $section['sectionTitle'] ) ) {
                    $new_cp_recipe_meta['directions'][] = [
                        'section_heading_name' => $section['sectionTitle'],
                    ];
                }

                $steps = isset( $section['instruction'] ) && is_array( $section['instruction'] ) ? $section['instruction'] : [];
                foreach ( $steps as $step ) {
                    $new_cp_recipe_meta['directions'][] = [
                        'image'   => isset( $step['image'] ) ? $step['image'] : '',
                        'content' => isset( $step['instruction'] ) ? $step['instruction'] : '',
                    ];
                }
            }
        }

        // Gallery.
        $imageGalleryImages = isset( $delicious_recipe['imageGalleryImages'] ) ? $delicious_recipe['imageGalleryImages'] : [];
        $videoGalleryVids   = isset( $delicious_recipe['videoGalleryVids'] ) ? $delicious_recipe['videoGalleryVids'] : [];

        $video_url = '';
        if ( ! empty( $videoGalleryVids ) ) {
            if ( 'youtube' === $videoGalleryVids[0]['vidType'] ) {
                $video_url = 'https://www.youtube.com/watch?v=' . $videoGalleryVids[0]['vidID'];
            }

            if ( 'vimeo' === $videoGalleryVids[0]['vidType'] ) {
                $video_url = 'https://vimeo.com/' . $videoGalleryVids[0]['vidID'];
            }
        }

        $new_cp_recipe_meta['gallery'] = [
            'type'      => 'cooked',
            'video_url' => $video_url,
            'items'     => [],
        ];

        if ( ! empty( $imageGalleryImages ) ) {
            foreach ( $imageGalleryImages as $image ) {
                $new_cp_recipe_meta['gallery']['items'][] = $image['imageID'];
            }
        }

        // Nutrition Data.
        $new_cp_recipe_meta['nutrition']['serving_size']     = isset( $delicious_recipe['servingSize'] ) ? absint( $delicious_recipe['servingSize'] ) : '';
        $new_cp_recipe_meta['nutrition']['servings']         = isset( $delicious_recipe['servings'] ) ? absint( $delicious_recipe['servings'] ) : '';
        $new_cp_recipe_meta['nutrition']['calories']         = isset( $delicious_recipe['calories'] ) ? sanitize_text_field( $delicious_recipe['calories'] ) : '';
        $new_cp_recipe_meta['nutrition']['calories_fat']     = isset( $delicious_recipe['caloriesFromFat'] ) ? sanitize_text_field( $delicious_recipe['caloriesFromFat'] ) : '';
        $new_cp_recipe_meta['nutrition']['fat']              = isset( $delicious_recipe['totalFat'] ) ? sanitize_text_field( $delicious_recipe['totalFat'] ) : '';
        $new_cp_recipe_meta['nutrition']['sat_fat']          = isset( $delicious_recipe['saturatedFat'] ) ? sanitize_text_field( $delicious_recipe['saturatedFat'] ) : '';
        $new_cp_recipe_meta['nutrition']['trans_fat']        = isset( $delicious_recipe['transFat'] ) ? sanitize_text_field( $delicious_recipe['transFat'] ) : '';
        $new_cp_recipe_meta['nutrition']['cholesterol']      = isset( $delicious_recipe['cholesterol'] ) ? sanitize_text_field( $delicious_recipe['cholesterol'] ) : '';
        $new_cp_recipe_meta['nutrition']['sodium']           = isset( $delicious_recipe['sodium'] ) ? sanitize_text_field( $delicious_recipe['sodium'] ) : '';
        $new_cp_recipe_meta['nutrition']['potassium']        = isset( $delicious_recipe['potassium'] ) ? sanitize_text_field( $delicious_recipe['potassium'] ) : '';
        $new_cp_recipe_meta['nutrition']['carbs']            = isset( $delicious_recipe['totalCarbohydrate'] ) ? sanitize_text_field( $delicious_recipe['totalCarbohydrate'] ) : '';
        $new_cp_recipe_meta['nutrition']['fiber']            = isset( $delicious_recipe['dietaryFiber'] ) ? sanitize_text_field( $delicious_recipe['dietaryFiber'] ) : '';
        $new_cp_recipe_meta['nutrition']['sugars']           = isset( $delicious_recipe['sugars'] ) ? sanitize_text_field( $delicious_recipe['sugars'] ) : '';
        $new_cp_recipe_meta['nutrition']['protein']          = isset( $delicious_recipe['protein'] ) ? sanitize_text_field( $delicious_recipe['protein'] ) : '';
        $new_cp_recipe_meta['nutrition']['vitamin_a']        = isset( $delicious_recipe['vitaminA'] ) ? sanitize_text_field( $delicious_recipe['vitaminA'] ) : '';
        $new_cp_recipe_meta['nutrition']['vitamin_c']        = isset( $delicious_recipe['vitaminC'] ) ? sanitize_text_field( $delicious_recipe['vitaminC'] ) : '';
        $new_cp_recipe_meta['nutrition']['calcium']          = isset( $delicious_recipe['calcium'] ) ? sanitize_text_field( $delicious_recipe['calcium'] ) : '';
        $new_cp_recipe_meta['nutrition']['iron']             = isset( $delicious_recipe['iron'] ) ? sanitize_text_field( $delicious_recipe['iron'] ) : '';
        $new_cp_recipe_meta['nutrition']['vitamin_d']        = isset( $delicious_recipe['vitaminD'] ) ? sanitize_text_field( $delicious_recipe['vitaminD'] ) : '';
        $new_cp_recipe_meta['nutrition']['vitamin_e']        = isset( $delicious_recipe['vitaminE'] ) ? sanitize_text_field( $delicious_recipe['vitaminE'] ) : '';
        $new_cp_recipe_meta['nutrition']['vitamin_k']        = isset( $delicious_recipe['vitaminK'] ) ? sanitize_text_field( $delicious_recipe['vitaminK'] ) : '';
        $new_cp_recipe_meta['nutrition']['thiamin']          = isset( $delicious_recipe['thiamin'] ) ? sanitize_text_field( $delicious_recipe['thiamin'] ) : '';
        $new_cp_recipe_meta['nutrition']['riboflavin']       = isset( $delicious_recipe['riboflavin'] ) ? sanitize_text_field( $delicious_recipe['riboflavin'] ) : '';
        $new_cp_recipe_meta['nutrition']['niacin']           = isset( $delicious_recipe['niacin'] ) ? sanitize_text_field( $delicious_recipe['niacin'] ) : '';
        $new_cp_recipe_meta['nutrition']['vitamin_b6']       = isset( $delicious_recipe['vitaminB6'] ) ? sanitize_text_field( $delicious_recipe['vitaminB6'] ) : '';
        $new_cp_recipe_meta['nutrition']['folate']           = isset( $delicious_recipe['folate'] ) ? sanitize_text_field( $delicious_recipe['folate'] ) : '';
        $new_cp_recipe_meta['nutrition']['vitamin_b12']      = isset( $delicious_recipe['vitaminB12'] ) ? sanitize_text_field( $delicious_recipe['vitaminB12'] ) : '';
        $new_cp_recipe_meta['nutrition']['biotin']           = isset( $delicious_recipe['biotin'] ) ? sanitize_text_field( $delicious_recipe['biotin'] ) : '';
        $new_cp_recipe_meta['nutrition']['pantothenic_acid'] = isset( $delicious_recipe['pantothenicAcid'] ) ? sanitize_text_field( $delicious_recipe['pantothenicAcid'] ) : '';
        $new_cp_recipe_meta['nutrition']['phosphorus']       = isset( $delicious_recipe['phosphorus'] ) ? sanitize_text_field( $delicious_recipe['phosphorus'] ) : '';
        $new_cp_recipe_meta['nutrition']['iodine']           = isset( $delicious_recipe['iodine'] ) ? sanitize_text_field( $delicious_recipe['iodine'] ) : '';
        $new_cp_recipe_meta['nutrition']['magnesium']        = isset( $delicious_recipe['magnesium'] ) ? sanitize_text_field( $delicious_recipe['magnesium'] ) : '';
        $new_cp_recipe_meta['nutrition']['zinc']             = isset( $delicious_recipe['zinc'] ) ? sanitize_text_field( $delicious_recipe['zinc'] ) : '';
        $new_cp_recipe_meta['nutrition']['selenium']         = isset( $delicious_recipe['selenium'] ) ? sanitize_text_field( $delicious_recipe['selenium'] ) : '';
        $new_cp_recipe_meta['nutrition']['copper']           = isset( $delicious_recipe['copper'] ) ? sanitize_text_field( $delicious_recipe['copper'] ) : '';
        $new_cp_recipe_meta['nutrition']['manganese']        = isset( $delicious_recipe['manganese'] ) ? sanitize_text_field( $delicious_recipe['manganese'] ) : '';
        $new_cp_recipe_meta['nutrition']['chromium']         = isset( $delicious_recipe['chromium'] ) ? sanitize_text_field( $delicious_recipe['chromium'] ) : '';
        $new_cp_recipe_meta['nutrition']['molybdenum']       = isset( $delicious_recipe['molybdenum'] ) ? sanitize_text_field( $delicious_recipe['molybdenum'] ) : '';
        $new_cp_recipe_meta['nutrition']['chloride']         = isset( $delicious_recipe['chloride'] ) ? sanitize_text_field( $delicious_recipe['chloride'] ) : '';

        // Insert new post meta data.
        if ( ! update_post_meta( $new_recipe_id, '_recipe_settings', wp_slash( $new_cp_recipe_meta ) ) ) {
            wp_delete_post( $new_recipe_id, true );
            return [
                'status'  => false,
                'message' => __( 'Error importing WP Delicious recipe.', 'cooked' ),
            ];
        }

        // Updte the _thumbnail_id meta.
        $thumbnail_id = get_post_meta( $id, '_thumbnail_id', true );
        update_post_meta( $new_recipe_id, '_thumbnail_id', $thumbnail_id );

        // Copy comments from old recipe to new recipe.
        $ratings  = [];
        $comments = get_comments( [ 'post_id' => $id ] );
        if ( ! empty( $comments ) ) {
            foreach ( $comments as $comment ) {
                $commentdata = [
                    'comment_post_ID'      => $new_recipe_id,
                    'comment_author'       => $comment->comment_author,
                    'comment_author_email' => $comment->comment_author_email,
                    'comment_author_url'   => $comment->comment_author_url,
                    'comment_content'      => $comment->comment_content,
                    'comment_type'         => $comment->comment_type,
                    'comment_parent'       => (int) $comment->comment_parent,
                    'user_id'              => (int) $comment->user_id,
                    'comment_author_IP'    => $comment->comment_author_IP,
                    'comment_agent'        => $comment->comment_agent,
                    'comment_date'         => $comment->comment_date,
                    'comment_approved'     => $comment->comment_approved,
                ];
                wp_insert_comment( $commentdata );

                // Rating are stored in the wp_commentmeta table with the key: 'rating'.
                $rating = get_comment_meta( $comment->comment_ID, 'rating', true );
                if ( ! empty( $rating ) ) {
                    $ratings[] = $rating;
                }
            }
        }

        // Insert recipe ratings meta data.
        $rating_sum     = array_sum( $ratings );
        $rating_average = 0;
        if ( $rating_sum > 0 ) {
            $rating_average = number_format( $rating_sum / count( $ratings ), 1 );
        }
        update_post_meta( $new_recipe_id, '_recipe_rating', $rating_average );

        // Insert recipe likes and wishlist meta data.
        $likes = get_post_meta( $id, '_recipe_likes', true );
        update_post_meta( $new_recipe_id, '_recipe_favorites', $likes );

        // Insert recipe taxonomies. Create the terms if they don't exist.
        $recipe_taxonomies_mapping = [
            'recipe-course'         => 'cp_recipe_category',
            'recipe-cuisine'        => 'cp_recipe_cuisine',
            'recipe-cooking-method' => 'cp_recipe_cooking_method',
            'recipe-tag'            => 'cp_recipe_tags',
            'recipe-dietary'        => 'cp_recipe_diet',
        ];

        $delicious_recipes_taxonomies = get_object_taxonomies( 'recipe' );
        if ( ! empty( $delicious_recipes_taxonomies ) ) {
            foreach ( $delicious_recipes_taxonomies as $taxonomy ) {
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
     * A WP Delicious time in minutes. Its unit is "min" or "hour"; without one it is minutes.
     *
     * @since 2.0.0
     * @param array<string, mixed> $delicious_recipe WP Delicious recipe data.
     * @param string               $field            Time field, such as "prepTime".
     * @return int
     */
    private static function minutes( $delicious_recipe, $field ) {
        $time = isset( $delicious_recipe[ $field ] ) ? (float) \Cooked_Measurements::normalize_minutes( $delicious_recipe[ $field ] ) : 0;
        $unit = isset( $delicious_recipe[ $field . 'Unit' ] ) ? $delicious_recipe[ $field . 'Unit' ] : 'min';

        return (int) round( 'hour' === $unit ? $time * 60 : $time );
    }
}
