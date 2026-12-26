<?php
/**
 * Abilities that read recipes
 *
 * @package     Cooked
 * @subpackage  Abilities
 * @since       2.0.0
 */

namespace Cooked\Abilities;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * RecipeReader Class
 *
 * @since 2.0.0
 */
class RecipeReader {

    /**
     * Most terms listed per taxonomy.
     */
    const MAX_TERMS = 200;

    /**
     * A recipe the current user may open, with the same checks as the recipe page.
     *
     * @param mixed $recipe_id Recipe ID.
     * @return \WP_Post|null
     */
    public static function readable( $recipe_id ) {
        $recipe_id = is_scalar( $recipe_id ) ? absint( $recipe_id ) : 0;
        $post      = $recipe_id ? get_post( $recipe_id ) : null;
        if ( ! $post || 'cp_recipe' !== $post->post_type ) {
            return null;
        }

        // Recipes in the trash and auto-drafts have no page.
        $status = get_post_status_object( $post->post_status );
        if ( ! $status || ! empty( $status->internal ) ) {
            return null;
        }

        return \Cooked_Recipes::status_is_readable( $post ) && \Cooked_Recipes::visitor_can_view( $post->ID ) ? $post : null;
    }

    /**
     * The error for a recipe that does not exist or that the user may not open. It is the same for
     * both, so it does not tell which IDs exist.
     *
     * @return \WP_Error
     */
    public static function not_found() {
        return new \WP_Error( 'cooked_recipe_not_found', __( 'There is no recipe with this ID that you can open.', 'cooked' ), [ 'status' => 404 ] );
    }

    /**
     * Runs the cooked/get-recipe ability.
     *
     * @param array<string, mixed> $input Input.
     * @return array<string, mixed>|\WP_Error
     */
    public static function get( $input ) {
        $post = self::readable( $input['id'] ?? 0 );
        if ( ! $post ) {
            return self::not_found();
        }

        $settings = (array) \Cooked_Recipes::get_settings( $post->ID );
        $recipe   = self::recipe( $post, $settings );

        $recipe['ingredients'] = self::with_view(
            $settings,
            '',
            '',
            static function () use ( $settings, $recipe ) {
                return self::written_ingredients( $settings, $recipe['can_edit'] );
            }
        );

        return $recipe;
    }

    /**
     * Runs the cooked/get-recipe-scaled ability.
     *
     * @param array<string, mixed> $input Input.
     * @return array<string, mixed>|\WP_Error
     */
    public static function get_scaled( $input ) {
        $post = self::readable( $input['id'] ?? 0 );
        if ( ! $post ) {
            return self::not_found();
        }

        $settings = (array) \Cooked_Recipes::get_settings( $post->ID );
        $recipe   = self::recipe( $post, $settings );
        $servings = isset( $input['servings'] ) ? (float) $input['servings'] : (float) $recipe['servings'];
        $system   = self::system( $input );

        $recipe['original_servings']  = $recipe['servings'];
        $recipe['servings']           = $servings;
        $recipe['measurement_system'] = $system ? $system : 'original';
        $recipe['ingredients']        = self::with_view(
            $settings,
            $servings,
            $system,
            static function () use ( $settings ) {
                return self::shown_ingredients( $settings );
            }
        );

        return $recipe;
    }

    /**
     * The measurement system to convert to, or '' to keep the units.
     *
     * @param array<string, mixed> $input Input.
     * @return string metric, imperial or ''.
     */
    public static function system( $input ) {
        $system = $input['measurement_system'] ?? '';

        return in_array( $system, [ 'metric', 'imperial' ], true ) ? $system : '';
    }

    /**
     * Runs the cooked/search-recipes ability.
     *
     * @param array<string, mixed>|null $input Input.
     * @return array<string, mixed>|\WP_Error
     */
    public static function search( $input ) {
        $input      = (array) $input;
        $status     = $input['status'] ?? 'publish';
        $per_page   = min( 50, max( 1, absint( $input['per_page'] ?? 10 ) ) );
        $page       = max( 1, absint( $input['page'] ?? 1 ) );
        $edits_all  = current_user_can( 'edit_others_posts' );
        $only_mine  = wp_validate_boolean( $input['mine'] ?? false ) || ( 'publish' !== $status && ! $edits_all );
        $tax_query  = self::tax_query( (array) ( $input['term_ids'] ?? [] ) );
        $query_args = [
            'post_type'      => 'cp_recipe',
            'post_status'    => $status,
            'posts_per_page' => -1,
            'orderby'        => [
                'date' => 'DESC',
                'ID'   => 'DESC',
            ],
        ] + \Cooked_Recipes::search_query_args( (string) ( $input['search'] ?? '' ) );

        if ( is_wp_error( $tax_query ) ) {
            return $tax_query;
        }

        if ( $tax_query ) {
            $query_args['tax_query'] = $tax_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Recipe filters by term.
        }

        if ( $only_mine ) {
            $query_args['author'] = get_current_user_id();
        } elseif ( ! $edits_all ) {
            $query_args['has_password'] = false;
        }

        $ids       = array_map( 'intval', (array) \Cooked_Recipes::get( $query_args, false, true ) );
        $opens_all = $edits_all && current_user_can( 'edit_published_posts' ) && current_user_can( 'edit_private_posts' ) && current_user_can( 'read_private_posts' );
        if ( ! $opens_all && ( $edits_all || $only_mine || \Cooked_Recipes::search_needs_membership_checks() ) ) {
            $ids = self::only_readable( $ids );
        }

        $recipes = [];
        $on_page = array_slice( $ids, ( $page - 1 ) * $per_page, $per_page );
        _prime_post_caches( $on_page );
        foreach ( $on_page as $id ) {
            $post = self::readable( $id );
            if ( $post ) {
                $recipes[] = array_diff_key(
                    self::recipe( $post, (array) \Cooked_Recipes::get_settings( $id ) ),
                    array_flip( [ 'directions', 'nutrition', 'notes', 'seo_description', 'allergens' ] )
                );
            }
        }

        return [
            'recipes'     => $recipes,
            'total'       => count( $ids ),
            'total_pages' => (int) ceil( count( $ids ) / $per_page ),
        ];
    }

    /**
     * Leaves out the recipes the user cannot open, so that the total matches the pages.
     *
     * @param int[] $ids Recipe IDs.
     * @return int[]
     */
    private static function only_readable( $ids ) {
        if ( \Cooked_Recipes::search_needs_membership_checks() ) {
            /** This filter is documented in src/Recipe/Recipes.php */
            $ids = array_slice( $ids, 0, max( 0, (int) apply_filters( 'cooked_membership_search_limit', 1000 ) ) );
        }

        $allowed = [];
        foreach ( array_chunk( $ids, 100 ) as $chunk ) {
            _prime_post_caches( $chunk );
            foreach ( $chunk as $id ) {
                if ( self::readable( $id ) ) {
                    $allowed[] = $id;
                }
            }
        }

        return $allowed;
    }

    /**
     * Finds recipe terms by ID.
     *
     * @param mixed[] $term_ids Term IDs.
     * @return \WP_Term[]|\WP_Error
     */
    public static function find_terms( $term_ids ) {
        $terms = [];
        foreach ( $term_ids as $term_id ) {
            $term = is_scalar( $term_id ) ? get_term( absint( $term_id ) ) : null;
            if ( ! $term instanceof \WP_Term || ! array_key_exists( $term->taxonomy, \Cooked_Taxonomies::get() ) ) {
                return new \WP_Error( 'cooked_term_not_found', __( 'One of the term IDs is not a recipe term. Get them from cooked/list-taxonomies.', 'cooked' ), [ 'status' => 400 ] );
            }
            $terms[] = $term;
        }

        return $terms;
    }

    /**
     * The taxonomy query for recipes that have all of the given terms.
     *
     * @param mixed[] $term_ids Term IDs.
     * @return array<int|string, mixed>|\WP_Error
     */
    private static function tax_query( $term_ids ) {
        $terms = self::find_terms( array_unique( $term_ids, SORT_REGULAR ) );
        if ( is_wp_error( $terms ) ) {
            return $terms;
        }

        $tax_query = [];
        foreach ( $terms as $term ) {
            $tax_query[] = [
                'taxonomy' => $term->taxonomy,
                'field'    => 'term_id',
                'terms'    => [ $term->term_id ],
            ];
        }

        return $tax_query ? [ 'relation' => 'AND' ] + $tax_query : [];
    }

    /**
     * Runs the cooked/list-taxonomies ability.
     *
     * @param array<string, mixed>|null $input Input.
     * @return array<string, mixed>|\WP_Error
     */
    public static function list_taxonomies( $input ) {
        $input      = (array) $input;
        $taxonomies = array_filter( array_keys( \Cooked_Taxonomies::get() ), 'taxonomy_exists' );

        if ( isset( $input['taxonomy'] ) ) {
            $taxonomies = array_intersect( $taxonomies, [ $input['taxonomy'] ] );
            if ( ! $taxonomies ) {
                return new \WP_Error( 'cooked_taxonomy_not_found', __( 'This is not a recipe taxonomy of this site.', 'cooked' ), [ 'status' => 404 ] );
            }
        }

        $list = [];
        foreach ( $taxonomies as $name ) {
            $taxonomy = get_taxonomy( $name );
            $terms    = get_terms(
                [
                    'taxonomy'   => $name,
                    // Names of terms that only unpublished recipes have are not public.
                    'hide_empty' => ! current_user_can( 'edit_posts' ),
                    'orderby'    => 'count',
                    'order'      => 'DESC',
                    'number'     => self::MAX_TERMS,
                    'search'     => (string) ( $input['search'] ?? '' ),
                ]
            );
            if ( ! $taxonomy || ! is_array( $terms ) ) {
                continue;
            }

            $list[] = [
                'taxonomy' => $name,
                'label'    => self::decode( $taxonomy->labels->name ),
                'terms'    => array_map(
                    static function ( $term ) {
                        return [
                            'id'      => $term->term_id,
                            'name'    => self::decode( $term->name ),
                            'slug'    => $term->slug,
                            'parent'  => $term->parent,
                            'recipes' => (int) $term->count,
                        ];
                    },
                    $terms
                ),
            ];
        }

        return [ 'taxonomies' => $list ];
    }

    /**
     * What an ability returns about a recipe, without its ingredients.
     *
     * @param \WP_Post             $post     Recipe.
     * @param array<string, mixed> $settings Recipe settings from get_settings().
     * @return array<string, mixed>
     */
    private static function recipe( $post, $settings ) {
        global $_cooked_settings;

        $can_edit  = current_user_can( 'edit_post', $post->ID );
        $shown     = (array) ( $_cooked_settings['recipe_info_display_options'] ?? [] );
        $level     = absint( $settings['difficulty_level'] ?? 0 );
        $levels    = \Cooked_Recipes::difficulty_levels();
        $nutrition = isset( $settings['nutrition'] ) && is_array( $settings['nutrition'] ) ? $settings['nutrition'] : [];

        $recipe = [
            'id'       => $post->ID,
            'title'    => self::title( $post ),
            'status'   => $post->post_status,
            'url'      => (string) get_permalink( $post ),
            'can_edit' => $can_edit,
            'date'     => $post->post_date,
            'image'    => (string) get_the_post_thumbnail_url( $post, 'large' ),
            'servings' => \Cooked_Measurements::servings_number( $nutrition['servings'] ?? 1 ),
        ];

        // Each field, with the toggle that shows it on recipe pages.
        $fields = [
            'author'           => [ 'author', self::decode( $settings['author']['name'] ?? '' ) ],
            'excerpt'          => [ 'excerpt', self::text( $settings['excerpt'] ?? '', $can_edit ) ],
            'notes'            => [ 'notes', self::text( $settings['notes'] ?? '', $can_edit ) ],
            'difficulty'       => [ 'difficulty_level', $level ],
            'difficulty_label' => [ 'difficulty_level', self::decode( $levels[ $level ] ?? '' ) ],
            'prep_time'        => [ 'timing_prep', \Cooked_Measurements::normalize_minutes( $settings['prep_time'] ?? 0 ) ],
            'rest_time'        => [ 'timing_rest', \Cooked_Measurements::normalize_minutes( $settings['rest_time'] ?? 0 ) ],
            'cook_time'        => [ 'timing_cook', \Cooked_Measurements::normalize_minutes( $settings['cook_time'] ?? 0 ) ],
            'total_time'       => [ 'timing_total', \Cooked_Measurements::normalize_minutes( $settings['total_time'] ?? 0 ) ],
            'terms'            => [ 'taxonomies', self::terms( $post->ID ) ],
        ];
        foreach ( $fields as $name => list( $toggle, $value ) ) {
            if ( $can_edit || in_array( $toggle, $shown, true ) ) {
                $recipe[ $name ] = $value;
            }
        }

        if ( $can_edit ) {
            $recipe['edit_url']        = (string) get_edit_post_link( $post->ID, 'raw' );
            $recipe['seo_description'] = (string) ( $settings['seo_description'] ?? '' );
        }

        $facts = array_filter(
            array_intersect_key( $nutrition, Abilities::nutrition_fields() ),
            static function ( $fact ) {
                return is_scalar( $fact ) && '' !== (string) $fact;
            }
        );

        // An object also when it is empty: as an array it would become a JSON list.
        $recipe['nutrition']  = (object) array_map( 'strval', $facts );
        $recipe['allergens']  = \Cooked_Allergens::sanitize_selected( $settings['allergens'] ?? [] );
        $recipe['directions'] = self::directions( $settings, $can_edit );

        return $recipe;
    }

    /**
     * The title of a recipe: as it is stored for users who can edit it, so that it can be saved
     * again, and as the site shows it for everyone else.
     *
     * @param \WP_Post $post Recipe.
     * @return string
     */
    public static function title( $post ) {
        return current_user_can( 'edit_post', $post->ID ) ? self::decode( $post->post_title ) : wp_strip_all_tags( self::decode( get_the_title( $post ) ) );
    }

    /**
     * The terms of a recipe.
     *
     * @param int $recipe_id Recipe ID.
     * @return array<int, array<string, mixed>>
     */
    private static function terms( $recipe_id ) {
        $list = [];
        foreach ( array_keys( \Cooked_Taxonomies::get() ) as $taxonomy ) {
            $terms = get_the_terms( $recipe_id, $taxonomy );
            foreach ( is_array( $terms ) ? $terms : [] as $term ) {
                $list[] = [
                    'taxonomy' => $taxonomy,
                    'id'       => $term->term_id,
                    'name'     => self::decode( $term->name ),
                ];
            }
        }

        return $list;
    }

    /**
     * The steps and section headings of a recipe.
     *
     * @param array<string, mixed> $settings Recipe settings.
     * @param bool                 $can_edit Whether the user can edit the recipe.
     * @return array<int, array<string, mixed>>
     */
    private static function directions( $settings, $can_edit ) {
        $list = [];
        foreach ( self::items( $settings, 'directions' ) as $key => $direction ) {
            $item = $can_edit ? [ 'key' => (string) $key ] : [];
            if ( ! empty( $direction['section_heading_name'] ) ) {
                $item['heading'] = self::text( $direction['section_heading_name'], $can_edit );
            } elseif ( empty( $direction['content'] ) && empty( $direction['image'] ) && empty( $direction['video'] ) ) {
                continue;
            } else {
                $item['text'] = self::text( $direction['content'] ?? '', $can_edit );
                if ( ! empty( $direction['image'] ) && is_scalar( $direction['image'] ) ) {
                    $item['image'] = (string) wp_get_attachment_image_url( absint( $direction['image'] ), 'large' );
                }
                if ( ! empty( $direction['video'] ) ) {
                    $item['video'] = \Cooked_Recipes::direction_video_url( $direction['video'] );
                }
            }
            $list[] = $item;
        }

        return $list;
    }

    /**
     * The ingredients and section headings as they are written. The fields are the ones the
     * abilities that write drafts take.
     *
     * @param array<string, mixed> $settings Recipe settings.
     * @param bool                 $can_edit Whether the user can edit the recipe.
     * @return array<int, array<string, mixed>>
     */
    private static function written_ingredients( $settings, $can_edit ) {
        $fields = static function ( $item ) use ( $can_edit ) {
            return [
                'amount' => self::decode( $item['amount'] ?? '' ),
                'unit'   => (string) ( $item['measurement'] ?? '' ),
                'name'   => self::text( $item['name'] ?? '', $can_edit ),
            ];
        };

        $list = [];
        foreach ( self::items( $settings, 'ingredients' ) as $key => $ingredient ) {
            $item = $can_edit ? [ 'key' => (string) $key ] : [];
            if ( ! empty( $ingredient['section_heading_name'] ) ) {
                $item['heading'] = self::text( $ingredient['section_heading_name'], $can_edit );
            } elseif ( ! empty( $ingredient['name'] ) ) {
                $item += $fields( $ingredient ) + [
                    'substitutions' => array_map( $fields, \Cooked_Recipes::ingredient_substitutions( $ingredient ) ),
                    'text'          => \Cooked_SEO::plain_text( (string) \Cooked_Recipes::single_ingredient( $ingredient, false, true ) ),
                ];
            } else {
                continue;
            }
            $list[] = $item;
        }

        return $list;
    }

    /**
     * The ingredients and section headings with the amounts the recipe page shows.
     *
     * @param array<string, mixed> $settings Recipe settings.
     * @return array<int, array<string, mixed>>
     */
    private static function shown_ingredients( $settings ) {
        $fields = static function ( $item ) {
            $display = \Cooked_Recipes::display_amount( $item );

            return [
                'amount'  => $display['decimal'] ? self::decode( $display['amount'] ) : '',
                'decimal' => $display['decimal'],
                'unit'    => self::decode( $display['unit'] ),
                'name'    => \Cooked_SEO::plain_text( (string) $item['name'] ),
            ];
        };

        $list = [];
        foreach ( self::items( $settings, 'ingredients' ) as $ingredient ) {
            if ( ! empty( $ingredient['section_heading_name'] ) ) {
                $list[] = [ 'heading' => \Cooked_SEO::plain_text( (string) $ingredient['section_heading_name'] ) ];
            } elseif ( ! empty( $ingredient['name'] ) ) {
                $list[] = $fields( $ingredient ) + [
                    'substitutions' => array_map( $fields, \Cooked_Recipes::ingredient_substitutions( $ingredient ) ),
                    'text'          => \Cooked_SEO::plain_text( (string) \Cooked_Recipes::single_ingredient( $ingredient, false, true ) ),
                ];
            }
        }

        return $list;
    }

    /**
     * Runs a callback with the servings and units of a visitor, which the amounts depend on.
     *
     * @param array<string, mixed> $settings Recipe settings.
     * @param float|string         $servings Servings, or '' for those of the recipe.
     * @param string               $system   metric, imperial, or '' for the units of the recipe.
     * @param callable             $callback Callback.
     * @return mixed The callback's result.
     */
    private static function with_view( $settings, $servings, $system, $callback ) {
        global $recipe_settings, $wp_query;

        $previous_settings = $recipe_settings;
        $previous_vars     = $wp_query->query_vars;

        // PHP 7 writes the decimal point of the current locale.
        set_query_var( 'servings', str_replace( ',', '.', (string) $servings ) );
        set_query_var( 'measurement_system', $system );
        $recipe_settings = $settings; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Public global shared with Cooked Pro and theme templates.

        try {
            return $callback();
        } finally {
            $recipe_settings      = $previous_settings; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Public global shared with Cooked Pro and theme templates.
            $wp_query->query_vars = $previous_vars;
        }
    }

    /**
     * The entries of a recipe's ingredients or directions.
     *
     * @param array<string, mixed> $settings Recipe settings.
     * @param string               $name     ingredients or directions.
     * @return array<int|string, array<string, mixed>>
     */
    public static function items( $settings, $name ) {
        return isset( $settings[ $name ] ) && is_array( $settings[ $name ] ) ? array_filter( $settings[ $name ], 'is_array' ) : [];
    }

    /**
     * A recipe's text: as it is stored for users who can edit it, so that it can be saved again,
     * and as plain text for everyone else.
     *
     * @param mixed $text     Text.
     * @param bool  $can_edit Whether the user can edit the recipe.
     * @return string
     */
    private static function text( $text, $can_edit ) {
        $text = is_scalar( $text ) ? (string) $text : '';

        return $can_edit ? $text : \Cooked_SEO::plain_text( $text );
    }

    /**
     * Turns HTML entities into characters.
     *
     * @param mixed $text Text.
     * @return string
     */
    public static function decode( $text ) {
        return is_scalar( $text ) ? html_entity_decode( (string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : '';
    }
}
