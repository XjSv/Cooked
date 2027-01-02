<?php
/**
 * CSV Import Handler
 *
 * @package     Cooked
 * @subpackage  CSV Import
 * @since       1.13.0
 */

namespace Cooked\Import;

/**
 * Exit if accessed directly
 */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * CsvImport Class
 *
 * This class handles the import of recipes from CSV files.
 *
 * @since 1.13.0
 */
class CsvImport {

    /**
     * Parse and import recipes from CSV file
     *
     * @param string $file_path Path to the CSV file.
     * @return array<string, mixed> Results with the success count, errors and ingredients with a range as amount.
     */
    public static function import_from_file( $file_path ) {
        global $_cooked_settings;

        $results = [
            'success'  => 0,
            'errors'   => [],
            'warnings' => [],
            'total'    => 0,
        ];

        if ( ! file_exists( $file_path ) ) {
            $results['errors'][] = __( 'CSV file not found.', 'cooked' );
            return $results;
        }

        /**
         * Open and parse CSV file
         */
        $handle = fopen( $file_path, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- CSV row streaming.
        if ( false === $handle ) {
            $results['errors'][] = __( 'Could not open CSV file.', 'cooked' );
            return $results;
        }

        // Skip the byte-order mark that Excel writes in "CSV UTF-8" files.
        if ( "\xEF\xBB\xBF" !== fread( $handle, 3 ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- CSV row streaming.
            rewind( $handle );
        }

        /**
         * Read header row
         */
        // The escape character is passed explicitly (PHP 8.4 deprecates the default); '\\' is
        // the previous default, so parsing is unchanged.
        $headers = fgetcsv( $handle, null, ',', '"', '\\' );
        // A blank first line reads as [ null ].
        if ( ! is_array( $headers ) || [ null ] === $headers ) {
            $results['errors'][] = __( 'CSV file is empty or invalid.', 'cooked' );
            fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- CSV row streaming.
            return $results;
        }

        /**
         * Normalize headers (trim and lowercase)
         */
        $headers = array_map(
            function ( $header ) {
                return strtolower( trim( (string) $header ) );
            },
            $headers
        );

        /**
         * Check for required title column
         */
        if ( ! in_array( 'title', $headers, true ) ) {
            $results['errors'][] = __( 'CSV file must contain a "title" column.', 'cooked' );
            fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- CSV row streaming.
            return $results;
        }

        $row_number = 1;
        while ( is_array( $row = fgetcsv( $handle, null, ',', '"', '\\' ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition -- Standard fgetcsv loop.
            ++$row_number;
            ++$results['total'];

            /**
             * Skip empty rows
             */
            if ( empty( array_filter( $row ) ) ) {
                continue;
            }

            /**
             * Map row data to headers
             */
            $data = [];
            foreach ( $headers as $index => $header ) {
                $data[ $header ] = isset( $row[ $index ] ) ? trim( $row[ $index ] ) : '';
            }

            /**
             * Import this recipe
             */
            try {
                $import_result = self::import_recipe( $data, $row_number );
                if ( $import_result['success'] ) {
                    ++$results['success'];
                    if ( '' !== $import_result['ranges'] ) {
                        /* translators: 1: CSV row number, 2: recipe title and ingredients */
                        $results['warnings'][] = sprintf( __( 'Row %1$d: %2$s', 'cooked' ), $row_number, $import_result['ranges'] );
                    }
                } else {
                    $error_msg = isset( $import_result['error'] ) ? $import_result['error'] : sprintf(
                        /* translators: %d: row number */
                        __( 'Row %1$d: Unknown error', 'cooked' ),
                        $row_number
                    );
                    $results['errors'][] = $error_msg;

                    if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                        // phpcs:disable WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Debug logging behind WP_DEBUG.
                        error_log( 'Cooked CSV Import Error Row ' . $row_number . ': ' . $error_msg );
                        // phpcs:enable WordPress.PHP.DevelopmentFunctions.error_log_error_log
                    }
                }
            } catch ( \Throwable $e ) {
                $error_msg = $e->getMessage();
                /* translators: 1: CSV row number, 2: error message */
                $results['errors'][] = sprintf( __( 'Row %1$d: %2$s', 'cooked' ), $row_number, $error_msg );

                if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                    // phpcs:disable WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Debug logging behind WP_DEBUG.
                    error_log( 'Cooked CSV Import Exception Row ' . $row_number . ': ' . $error_msg );
                    error_log( 'Stack trace: ' . $e->getTraceAsString() );
                    // phpcs:enable WordPress.PHP.DevelopmentFunctions.error_log_error_log
                }
            }
        }

        fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- CSV row streaming.
        return $results;
    }

    /**
     * Import a single recipe from CSV data
     *
     * @param array<string, string> $data       Recipe data from CSV row.
     * @param int                   $row_number Row number for error reporting.
     * @return array<string, mixed> Result with success status and error message if any.
     * @throws \Throwable Any error while the recipe is saved.
     */
    public static function import_recipe( $data, $row_number = 0 ) {
        /**
         * Validate required fields
         */
        if ( empty( $data['title'] ) ) {
            return [
                'success' => false,
                'error'   => sprintf(
                    /* translators: %d: row number */
                    __( 'Row %1$d: Title is required', 'cooked' ),
                    $row_number
                ),
            ];
        }

        /**
         * Create new recipe post
         */
        $new_recipe = [
            'post_type'    => 'cp_recipe',
            'post_status'  => 'draft',
            'post_title'   => sanitize_text_field( $data['title'] ),
            'post_content' => '',
            'post_author'  => get_current_user_id(),
        ];

        $recipe_id = wp_insert_post( wp_slash( $new_recipe ), true );
        if ( is_wp_error( $recipe_id ) ) {
            return [
                'success' => false,
                'error'   => sprintf(
                    /* translators: 1: row number, 2: error message */
                    __( 'Row %1$d: %2$s', 'cooked' ),
                    $row_number,
                    $recipe_id->get_error_message()
                ),
            ];
        }

        try {
            return self::save_recipe_data( $recipe_id, $data, $row_number );
        } catch ( \Throwable $e ) {
            // Running the import again would create a second copy next to a half-finished one.
            wp_delete_post( $recipe_id, true );
            throw $e;
        }
    }

    /**
     * Saves the data of an imported recipe.
     *
     * @since 2.0.0
     * @param int                   $recipe_id  New recipe ID.
     * @param array<string, string> $data       Recipe data from CSV row.
     * @param int                   $row_number Row number for error reporting.
     * @return array<string, mixed> Result with success status and error message if any.
     */
    private static function save_recipe_data( $recipe_id, $data, $row_number ) {
        /**
         * Prepare recipe meta
         */
        $recipe_meta                    = [];
        $recipe_meta['cooked_version']  = COOKED_VERSION;
        $recipe_meta['excerpt']         = isset( $data['excerpt'] ) ? sanitize_text_field( $data['excerpt'] ) : '';
        $recipe_meta['seo_description'] = isset( $data['seo_description'] ) ? sanitize_text_field( $data['seo_description'] ) : ( isset( $data['excerpt'] ) ? sanitize_text_field( $data['excerpt'] ) : '' );
        $recipe_meta['notes']           = isset( $data['notes'] ) ? wp_kses_post( $data['notes'] ) : '';

        /**
         * Difficulty level
         */
        $difficulty_level = isset( $data['difficulty_level'] ) ? intval( $data['difficulty_level'] ) : 0;
        if ( $difficulty_level < 1 || $difficulty_level > 3 ) {
            $difficulty_level = 0;
        }
        $recipe_meta['difficulty_level'] = $difficulty_level;

        /**
         * Times
         */
        $recipe_meta['prep_time']  = isset( $data['prep_time'] ) ? intval( $data['prep_time'] ) : 0;
        $recipe_meta['rest_time']  = isset( $data['rest_time'] ) ? intval( $data['rest_time'] ) : 0;
        $recipe_meta['cook_time']  = isset( $data['cook_time'] ) ? intval( $data['cook_time'] ) : 0;
        $recipe_meta['total_time'] = $recipe_meta['prep_time'] + $recipe_meta['rest_time'] + $recipe_meta['cook_time'];
        if ( isset( $data['total_time'] ) && ! empty( $data['total_time'] ) ) {
            $recipe_meta['total_time'] = intval( $data['total_time'] );
        }

        /**
         * Parse ingredients
         */
        $recipe_meta['ingredients'] = [];
        if ( ! empty( $data['ingredients'] ) ) {
            $recipe_meta['ingredients'] = self::parse_ingredients( $data['ingredients'], \Cooked_Measurements::get() );
        }

        /**
         * Parse directions
         */
        $recipe_meta['directions'] = [];
        if ( ! empty( $data['directions'] ) ) {
            $directions = explode( '|', $data['directions'] );
            foreach ( $directions as $direction_string ) {
                $direction_string = trim( $direction_string );
                if ( empty( $direction_string ) ) {
                    continue;
                }

                /**
                 * Check if it's a section heading (starts with #)
                 */
                if ( strpos( $direction_string, '#' ) === 0 ) {
                    $recipe_meta['directions'][] = [
                        'section_heading_name' => trim( $direction_string, '#' ),
                    ];
                    continue;
                }

                $recipe_meta['directions'][] = [
                    'content' => wp_kses_post( $direction_string ),
                ];
            }
        }

        /**
         * Nutrition data
         */
        $recipe_meta['nutrition'] = [];
        if ( isset( $data['servings'] ) && preg_match( '/[1-9]/', $data['servings'] ) ) {
            $recipe_meta['nutrition']['servings'] = (string) \Cooked_Measurements::servings_number( sanitize_text_field( $data['servings'] ) );
        }
        if ( isset( $data['calories'] ) && ! empty( $data['calories'] ) ) {
            $recipe_meta['nutrition']['calories'] = intval( $data['calories'] );
        }

        /**
         * Save recipe meta
         */
        $recipe_meta = \Cooked_Recipe_Meta::meta_cleanup( $recipe_meta );
        if ( ! update_post_meta( $recipe_id, '_recipe_settings', wp_slash( $recipe_meta ) ) ) {
            wp_delete_post( $recipe_id, true );
            return [
                'success' => false,
                'error'   => sprintf(
                    /* translators: 1: row number, 2: error message */
                    __( 'Row %1$d: %2$s', 'cooked' ),
                    $row_number,
                    __( 'The recipe could not be saved.', 'cooked' )
                ),
            ];
        }
        \Cooked\Recipe\Templates::set_for_recipe( $recipe_id, \Cooked\Recipe\Templates::site_template()['key'] );

        /**
         * Update post excerpt
         */
        $recipe_excerpt = ! empty( $recipe_meta['excerpt'] ) ? $recipe_meta['excerpt'] : get_the_title( $recipe_id );
        $seo_content    = apply_filters( 'cooked_seo_recipe_content', '<h2>' . wp_kses_post( \Cooked_Recipe_Meta::without_shortcodes( $recipe_excerpt ) ) . '</h2><h3>' . __( 'Ingredients', 'cooked' ) . '</h3>[cooked-ingredients checkboxes=false]<h3>' . __( 'Directions', 'cooked' ) . '</h3>[cooked-directions numbers=false]' );
        $seo_content    = \Cooked_Recipe_Meta::render_seo_content( $seo_content, $recipe_meta );

        $should_update_content = apply_filters( 'cooked_should_update_post_content', true, $recipe_id );
        if ( $should_update_content ) {
            wp_update_post(
                [
                    'ID'           => $recipe_id,
                    'post_excerpt' => wp_slash( $recipe_excerpt ),
                    'post_content' => wp_slash( $seo_content ),
                ]
            );
        } else {
            wp_update_post(
                [
                    'ID'           => $recipe_id,
                    'post_excerpt' => wp_slash( $recipe_excerpt ),
                ]
            );
        }

        /**
         * Handle taxonomies
         */
        if ( ! empty( $data['categories'] ) && taxonomy_exists( 'cp_recipe_category' ) ) {
            $categories   = array_map( 'trim', explode( ',', $data['categories'] ) );
            $category_ids = [];
            foreach ( $categories as $category_name ) {
                $category_name = sanitize_text_field( $category_name );
                if ( ! empty( $category_name ) ) {
                    $term = get_term_by( 'name', $category_name, 'cp_recipe_category' );
                    if ( ! $term ) {
                        $term = wp_insert_term( $category_name, 'cp_recipe_category' );
                        if ( ! is_wp_error( $term ) ) {
                            $category_ids[] = $term['term_id'];
                        }
                    } else {
                        $category_ids[] = $term->term_id;
                    }
                }
            }
            if ( ! empty( $category_ids ) ) {
                wp_set_object_terms( $recipe_id, $category_ids, 'cp_recipe_category' );
            }
        }

        if ( defined( 'COOKED_PRO_VERSION' ) ) {
            if ( ! empty( $data['cuisine'] ) && taxonomy_exists( 'cp_recipe_cuisine' ) ) {
                $cuisines    = array_map( 'trim', explode( ',', $data['cuisine'] ) );
                $cuisine_ids = [];
                foreach ( $cuisines as $cuisine_name ) {
                    $cuisine_name = sanitize_text_field( $cuisine_name );
                    if ( ! empty( $cuisine_name ) ) {
                        $term = get_term_by( 'name', $cuisine_name, 'cp_recipe_cuisine' );
                        if ( ! $term ) {
                            $term = wp_insert_term( $cuisine_name, 'cp_recipe_cuisine' );
                            if ( ! is_wp_error( $term ) ) {
                                $cuisine_ids[] = $term['term_id'];
                            }
                        } else {
                            $cuisine_ids[] = $term->term_id;
                        }
                    }
                }
                if ( ! empty( $cuisine_ids ) ) {
                    wp_set_object_terms( $recipe_id, $cuisine_ids, 'cp_recipe_cuisine' );
                }
            }

            if ( ! empty( $data['cooking_method'] ) && taxonomy_exists( 'cp_recipe_cooking_method' ) ) {
                $cooking_methods    = array_map( 'trim', explode( ',', $data['cooking_method'] ) );
                $cooking_method_ids = [];
                foreach ( $cooking_methods as $cooking_method_name ) {
                    $cooking_method_name = sanitize_text_field( $cooking_method_name );
                    if ( ! empty( $cooking_method_name ) ) {
                        $term = get_term_by( 'name', $cooking_method_name, 'cp_recipe_cooking_method' );
                        if ( ! $term ) {
                            $term = wp_insert_term( $cooking_method_name, 'cp_recipe_cooking_method' );
                            if ( ! is_wp_error( $term ) ) {
                                $cooking_method_ids[] = $term['term_id'];
                            }
                        } else {
                            $cooking_method_ids[] = $term->term_id;
                        }
                    }
                }
                if ( ! empty( $cooking_method_ids ) ) {
                    wp_set_object_terms( $recipe_id, $cooking_method_ids, 'cp_recipe_cooking_method' );
                }
            }

            if ( ! empty( $data['diet'] ) && taxonomy_exists( 'cp_recipe_diet' ) ) {
                $diets    = array_map( 'trim', explode( ',', $data['diet'] ) );
                $diet_ids = [];
                foreach ( $diets as $diet_name ) {
                    $diet_name = sanitize_text_field( $diet_name );
                    if ( empty( $diet_name ) ) {
                        continue;
                    }
                    /**
                     * The cp_recipe_diet taxonomy is restricted to Schema.org RestrictedDiet values - only assign existing terms
                     */
                    $term = get_term_by( 'name', $diet_name, 'cp_recipe_diet' );

                    if ( $term ) {
                        $diet_ids[] = $term->term_id;
                    }
                }
                if ( ! empty( $diet_ids ) ) {
                    wp_set_object_terms( $recipe_id, $diet_ids, 'cp_recipe_diet' );
                }
            }

            if ( ! empty( $data['tags'] ) && taxonomy_exists( 'cp_recipe_tags' ) ) {
                $tags    = array_map( 'trim', explode( ',', $data['tags'] ) );
                $tag_ids = [];
                foreach ( $tags as $tag_name ) {
                    if ( ! empty( $tag_name ) ) {
                        $term = get_term_by( 'name', $tag_name, 'cp_recipe_tags' );
                        if ( ! $term ) {
                            $term = wp_insert_term( $tag_name, 'cp_recipe_tags' );
                            if ( ! is_wp_error( $term ) ) {
                                $tag_ids[] = $term['term_id'];
                            }
                        } else {
                            $tag_ids[] = $term->term_id;
                        }
                    }
                }
                if ( ! empty( $tag_ids ) ) {
                    wp_set_object_terms( $recipe_id, $tag_ids, 'cp_recipe_tags' );
                }
            }
        }

        return [
            'success'   => true,
            'recipe_id' => $recipe_id,
            'ranges'    => \Cooked_Measurements::range_report( $data['title'], $recipe_meta['ingredients'] ?? [] ),
        ];
    }

    /**
     * Match a measurement string to a measurement key (see Measurements::match()).
     *
     * @param string               $measurement_string The measurement string from CSV.
     * @param array<string, mixed> $measurements Full measurements array.
     * @return string|false The measurement key or false if not found
     */
    private static function match_measurement( $measurement_string, $measurements ) {
        return \Cooked_Measurements::match( $measurement_string, $measurements );
    }

    /**
     * Parse the ingredients column.
     *
     * Parts are separated by "|". An ingredient is "amount|measurement|name" (the measurement may
     * be blank), "amount|name" or "name", and "#Text" is a section heading. "||" after an
     * ingredient starts a substitute in the same format, and "|||" an ingredient with a blank
     * amount and measurement. "||||" and only a name is a substitute with a blank amount and
     * measurement. Any other longer run is a blank ingredient, which is skipped. A part that is not
     * an amount is a name of its own, unless a known measurement and a name follow it
     * ("half|cup|Sugar"). An unknown measurement stays as words at the start of the name.
     *
     * "4|Eggs|Salt" has the same shape as "4|large|Eggs", so it is one ingredient ("4 Eggs Salt").
     * "4||Eggs|Salt" is two.
     *
     * @param string               $value        Ingredients column.
     * @param array<string, mixed> $measurements Full measurements array.
     * @return array<int, array<string, mixed>>
     */
    private static function parse_ingredients( $value, $measurements ) {
        $ingredients = [];
        $parts       = array_map( 'trim', explode( '|', $value ) );
        $num_parts   = count( $parts );
        $i           = 0;

        while ( $i < $num_parts ) {
            if ( '' === $parts[ $i ] ) {
                ++$i;
                continue;
            }

            if ( strpos( $parts[ $i ], '#' ) === 0 ) {
                $ingredients[] = [
                    'section_heading_name' => trim( $parts[ $i ], '#' ),
                ];
                ++$i;
                continue;
            }

            $ingredient_parts = self::ingredient_parts_at( $parts, $i, $measurements );
            $ingredient       = self::parse_ingredient_parts( $ingredient_parts, $measurements );
            $i               += count( $ingredient_parts );

            $substitutions = [];
            while ( $i < $num_parts ) {
                $next = $i;
                while ( $next < $num_parts && '' === $parts[ $next ] ) {
                    ++$next;
                }

                $blanks = $next - $i;
                if ( ! in_array( $blanks, [ 1, 3 ], true ) || $next >= $num_parts || strpos( $parts[ $next ], '#' ) === 0 ) {
                    break;
                }

                $sub_parts = self::ingredient_parts_at( $parts, $next, $measurements );
                if ( 3 === $blanks && count( $sub_parts ) > 1 ) {
                    break;
                }

                $substitute      = self::parse_ingredient_parts( $sub_parts, $measurements );
                $substitutions[] = [
                    'amount'      => $substitute['amount'],
                    'measurement' => $substitute['measurement'],
                    'name'        => $substitute['name'],
                ];

                $i = $next + count( $sub_parts );
            }

            if ( $substitutions ) {
                $ingredient = \Cooked_Recipes::with_substitutions( $ingredient, $substitutions );
            }

            $ingredients[] = $ingredient;
        }

        return $ingredients;
    }

    /**
     * The parts of the one ingredient or substitute that starts at an index (see parse_ingredients()).
     *
     * @param array<int, string>   $parts        All parts of the column.
     * @param int                  $index        Index of its first part, which is not blank.
     * @param array<string, mixed> $measurements Full measurements array.
     * @return non-empty-array<int, string> One (name), two (amount, name) or three parts (amount, measurement, name).
     */
    private static function ingredient_parts_at( $parts, $index, $measurements ) {
        $first  = $parts[ $index ];
        $second = isset( $parts[ $index + 1 ] ) ? $parts[ $index + 1 ] : '';
        $third  = isset( $parts[ $index + 2 ] ) ? $parts[ $index + 2 ] : '';

        $number     = '[\d\x{00BC}-\x{00BE}\x{2150}-\x{215E}]';
        $is_number  = '/^' . $number . '(?:.*' . $number . ')?$/u';
        $can_follow = function ( $part ) use ( $is_number ) {
            return '' !== $part && strpos( $part, '#' ) !== 0 && ! preg_match( $is_number, $part );
        };

        // "about 2" is an amount too.
        $is_amount = preg_match( $is_number, $first ) || preg_match( '/\s' . $number . '+$/u', $first );

        if ( $can_follow( $third ) && ( self::match_measurement( $second, $measurements ) || ( $is_amount && ( '' === $second || $can_follow( $second ) ) ) ) ) {
            return [ $first, $second, $third ];
        }

        if ( $is_amount && $can_follow( $second ) ) {
            return [ $first, $second ];
        }

        return [ $first ];
    }

    /**
     * Parse ingredient parts into ingredient array
     *
     * @param array<int|string, mixed> $parts Ingredient parts (amount, measurement, name, etc.).
     * @param array<string, mixed>     $measurements Full measurements array.
     * @return ($parts is non-empty-array ? array<string, mixed> : false) Ingredient array, or false without parts.
     */
    private static function parse_ingredient_parts( $parts, $measurements ) {
        if ( empty( $parts ) ) {
            return false;
        }

        $ingredient = [
            'amount'          => '',
            'measurement'     => '',
            'name'            => '',
            'url'             => '',
            'description'     => '',
            'sub_amount'      => '',
            'sub_measurement' => '',
            'sub_name'        => '',
        ];

        if ( count( $parts ) >= 3 ) {
            /**
             * Format: amount|measurement|name
             */
            $ingredient = array_merge(
                $ingredient,
                \Cooked_Measurements::import_ingredient_parts( sanitize_text_field( $parts[0] ), sanitize_text_field( $parts[1] ), sanitize_text_field( $parts[2] ), $measurements )
            );
            if ( isset( $parts[3] ) ) {
                $ingredient['description'] = sanitize_text_field( $parts[3] );
            }
        } elseif ( count( $parts ) === 2 ) {
            /**
             * Format: amount|name (no measurement)
             */
            $ingredient['amount'] = sanitize_text_field( $parts[0] );
            $ingredient['name']   = sanitize_text_field( $parts[1] );
        } else {
            /**
             * Format: name only
             */
            $ingredient['name'] = sanitize_text_field( $parts[0] );
        }

        return $ingredient;
    }
}
