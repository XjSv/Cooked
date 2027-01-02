<?php
/**
 * Abilities that write recipe drafts
 *
 * @package     Cooked
 * @subpackage  Abilities
 * @since       2.0.0
 */

namespace Cooked\Abilities;

use Cooked\Recipe\Templates;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * RecipeWriter Class
 *
 * Only ever writes drafts. A published, scheduled or private recipe is refused, not turned into a
 * draft: that would take it off the site.
 *
 * @since 2.0.0
 */
class RecipeWriter {

    /**
     * Statuses of the recipes that can be changed.
     */
    const EDITABLE_STATUSES = [ 'draft', 'pending' ];

    /**
     * Runs the cooked/create-recipe-draft ability.
     *
     * @param array<string, mixed> $input Input.
     * @return array<string, mixed>|\WP_Error
     * @throws \Throwable Any error while the recipe is saved.
     */
    public static function create( $input ) {
        $title = self::title( $input );
        if ( is_wp_error( $title ) ) {
            return $title;
        }

        $settings = self::settings( $input, [] );
        if ( is_wp_error( $settings ) ) {
            return $settings;
        }

        $terms = self::term_changes( $input, 0 );
        if ( is_wp_error( $terms ) ) {
            return $terms;
        }

        $recipe_id = wp_insert_post(
            wp_slash(
                [
                    'post_type'   => 'cp_recipe',
                    'post_status' => 'draft',
                    'post_title'  => $title,
                    'post_author' => get_current_user_id(),
                ]
            ),
            true
        );
        if ( is_wp_error( $recipe_id ) ) {
            return $recipe_id;
        }

        try {
            self::set_terms( $recipe_id, $terms );
            Templates::set_for_recipe( $recipe_id, Templates::site_template()['key'] );
            \Cooked\Plugin::instance()->recipe_meta->save_settings( $recipe_id, $settings );
        } catch ( \Throwable $e ) {
            // The agent would try again and leave a second copy next to a half-finished one.
            wp_delete_post( $recipe_id, true );
            throw $e;
        }

        return self::result( $recipe_id );
    }

    /**
     * Runs the cooked/update-recipe ability.
     *
     * @param array<string, mixed> $input Input.
     * @return array<string, mixed>|\WP_Error
     */
    public static function update( $input ) {
        $post = RecipeReader::readable( $input['id'] ?? 0 );
        if ( ! $post ) {
            return RecipeReader::not_found();
        }

        if ( ! current_user_can( 'edit_post', $post->ID ) ) {
            return new \WP_Error( 'cooked_recipe_forbidden', __( 'You are not allowed to edit this recipe.', 'cooked' ), [ 'status' => 403 ] );
        }

        if ( ! in_array( $post->post_status, self::EDITABLE_STATUSES, true ) ) {
            return new \WP_Error( 'cooked_recipe_not_draft', __( 'Only recipes that are a draft or waiting for review can be changed. Published, scheduled and private recipes have to be edited in WordPress.', 'cooked' ), [ 'status' => 409 ] );
        }

        $stored = get_post_meta( $post->ID, '_recipe_settings', true );
        $stored = is_array( $stored ) ? $stored : [];
        if ( ! isset( $stored['cooked_version'] ) && \Cooked_Recipes::get_c2_recipe_meta( $post->ID ) ) {
            return new \WP_Error( 'cooked_recipe_outdated', __( 'This recipe is from an old version of Cooked. Open it in WordPress and save it once, then try again.', 'cooked' ), [ 'status' => 409 ] );
        }

        $settings = self::settings( $input, $stored );
        if ( is_wp_error( $settings ) ) {
            return $settings;
        }

        $terms = self::term_changes( $input, $post->ID );
        if ( is_wp_error( $terms ) ) {
            return $terms;
        }

        $changes = [];
        if ( 'draft' !== $post->post_status ) {
            $changes['post_status'] = 'draft';
        }
        if ( isset( $input['title'] ) ) {
            $title = self::title( $input );
            if ( is_wp_error( $title ) ) {
                return $title;
            }
            $changes['post_title'] = $title;
        }

        if ( $changes ) {
            $updated = wp_update_post( wp_slash( [ 'ID' => $post->ID ] + $changes ), true );
            if ( is_wp_error( $updated ) ) {
                return $updated;
            }
        }

        self::set_terms( $post->ID, $terms );
        \Cooked\Plugin::instance()->recipe_meta->save_settings( $post->ID, $settings, true );

        return self::result( $post->ID );
    }

    /**
     * The terms to save, for the taxonomies in which they change.
     *
     * @param array<string, mixed> $input     Input.
     * @param int                  $recipe_id Recipe ID, or 0 for a new recipe.
     * @return array<string, int[]>|\WP_Error Term IDs by taxonomy.
     */
    private static function term_changes( $input, $recipe_id ) {
        if ( ! isset( $input['term_ids'] ) ) {
            return [];
        }

        $terms = RecipeReader::find_terms( (array) $input['term_ids'] );
        if ( is_wp_error( $terms ) ) {
            return $terms;
        }

        $changes = [];
        foreach ( array_filter( array_keys( \Cooked_Taxonomies::get() ), 'taxonomy_exists' ) as $name ) {
            $wanted  = array_unique( wp_list_pluck( wp_list_filter( $terms, [ 'taxonomy' => $name ] ), 'term_id' ) );
            $current = $recipe_id ? wp_get_object_terms( $recipe_id, $name, [ 'fields' => 'ids' ] ) : [];
            $current = is_array( $current ) ? $current : [];
            if ( ! array_diff( $wanted, $current ) && ! array_diff( $current, $wanted ) ) {
                continue;
            }

            $taxonomy = get_taxonomy( $name );
            if ( ! $taxonomy || ! current_user_can( $taxonomy->cap->assign_terms ) ) {
                return new \WP_Error( 'cooked_terms_forbidden', __( 'You are not allowed to change these terms of the recipe.', 'cooked' ), [ 'status' => 403 ] );
            }
            $changes[ $name ] = array_values( $wanted );
        }

        return $changes;
    }

    /**
     * Saves the terms of a recipe.
     *
     * @param int                  $recipe_id Recipe ID.
     * @param array<string, int[]> $changes   Term IDs by taxonomy.
     * @return void
     */
    private static function set_terms( $recipe_id, $changes ) {
        foreach ( $changes as $taxonomy => $term_ids ) {
            wp_set_object_terms( $recipe_id, $term_ids, $taxonomy );
        }
    }

    /**
     * What the abilities return about a saved recipe.
     *
     * @param int $recipe_id Recipe ID.
     * @return array<string, mixed>
     */
    private static function result( $recipe_id ) {
        $post = get_post( $recipe_id );

        return [
            'id'          => $recipe_id,
            'title'       => $post ? RecipeReader::title( $post ) : '',
            'status'      => $post ? $post->post_status : '',
            'edit_url'    => (string) get_edit_post_link( $recipe_id, 'raw' ),
            'preview_url' => (string) get_preview_post_link( $recipe_id ),
        ];
    }

    /**
     * The sanitized title.
     *
     * @param array<string, mixed> $input Input.
     * @return string|\WP_Error
     */
    private static function title( $input ) {
        $title = \Cooked_Recipe_Meta::meta_cleanup( [ 'post_title' => self::string( $input, 'title' ) ] )['post_title'];

        return '' !== trim( wp_strip_all_tags( $title ) ) ? $title : self::invalid( __( 'The recipe needs a title.', 'cooked' ) );
    }

    /**
     * Turns the input into recipe settings, as the recipe editor submits them. They are sanitized
     * when they are saved.
     *
     * @param array<string, mixed> $input  Input.
     * @param array<string, mixed> $stored Stored recipe settings.
     * @return array<string, mixed>|\WP_Error
     */
    private static function settings( $input, $stored ) {
        $settings = [ 'cooked_version' => COOKED_VERSION ];

        foreach ( [ 'excerpt', 'notes', 'seo_description' ] as $field ) {
            if ( isset( $input[ $field ] ) ) {
                $settings[ $field ] = self::string( $input, $field );
            }
        }

        if ( isset( $input['difficulty'] ) ) {
            $settings['difficulty_level'] = self::string( $input, 'difficulty' );
        }

        if ( isset( $input['allergens'] ) ) {
            $settings['allergens'] = \Cooked_Allergens::sanitize_selected( $input['allergens'] );
        }

        if ( isset( $input['nutrition'] ) || isset( $input['servings'] ) ) {
            $nutrition = array_intersect_key( (array) ( $input['nutrition'] ?? [] ), Abilities::nutrition_fields() );
            foreach ( array_keys( $nutrition ) as $field ) {
                $nutrition[ $field ] = self::string( $nutrition, $field );
            }
            if ( isset( $input['servings'] ) ) {
                $nutrition['servings'] = self::string( $input, 'servings' );
            }
            $settings['nutrition'] = $nutrition + ( isset( $stored['nutrition'] ) && is_array( $stored['nutrition'] ) ? $stored['nutrition'] : [] );
        }

        foreach ( [ 'ingredients', 'directions' ] as $list ) {
            if ( isset( $input[ $list ] ) ) {
                $items = self::items( (array) $input[ $list ], RecipeReader::items( $stored, $list ), $list );
                if ( is_wp_error( $items ) ) {
                    return $items;
                }
                $settings[ $list ] = $items;
            }
        }

        return $settings + self::times( $input, $stored );
    }

    /**
     * The submitted times. The total time follows the others, unless it is submitted too or was
     * set to something else before.
     *
     * @param array<string, mixed> $input  Input.
     * @param array<string, mixed> $stored Stored recipe settings.
     * @return array<string, int|float>
     */
    private static function times( $input, $stored ) {
        $minutes = static function ( $times, $field ) {
            return \Cooked_Measurements::normalize_minutes( $times[ $field ] ?? 0 );
        };

        $times  = [];
        $before = 0;
        $after  = 0;
        foreach ( [ 'prep_time', 'rest_time', 'cook_time' ] as $field ) {
            $before += $minutes( $stored, $field );
            if ( isset( $input[ $field ] ) ) {
                $times[ $field ] = $minutes( $input, $field );
            }
            $after += $times[ $field ] ?? $minutes( $stored, $field );
        }

        $total = $minutes( $stored, 'total_time' );
        if ( isset( $input['total_time'] ) ) {
            $times['total_time'] = $minutes( $input, 'total_time' );
        } elseif ( $times && ( ! $total || abs( $total - $before ) < 0.001 ) ) {
            $times['total_time'] = $after;
        }

        return $times;
    }

    /**
     * Turns submitted ingredients or directions into the format the recipe editor submits. An item
     * with the key of a stored one keeps the stored fields it does not replace.
     *
     * @param mixed[]                                 $submitted Submitted items.
     * @param array<int|string, array<string, mixed>> $stored    Stored items.
     * @param string                                  $type      ingredients or directions.
     * @return array<int|string, array<string, mixed>>|\WP_Error
     */
    private static function items( $submitted, $stored, $type ) {
        $items = [];
        foreach ( array_values( $submitted ) as $index => $item ) {
            $item = is_array( $item ) ? $item : [];
            $key  = sanitize_key( self::string( $item, 'key' ) );
            while ( '' === $key || isset( $items[ $key ] ) ) {
                $new = 'a' . wp_rand( 1000000, 9999999 );
                $key = isset( $stored[ $new ] ) ? '' : $new;
            }

            $kept       = $stored[ $key ] ?? [];
            $is_heading = '' !== trim( self::string( $item, 'heading' ) );
            if ( empty( $kept['section_heading_name'] ) === $is_heading ) {
                $kept = [];
            }

            if ( $is_heading ) {
                $new_item = [ 'section_heading_name' => self::string( $item, 'heading' ) ] + $kept + [ 'section_heading_element' => 'div' ];
            } else {
                $new_item = 'ingredients' === $type ? self::ingredient( $item, $kept ) : self::direction( $item, $kept );
            }

            $both = $is_heading && isset( $item[ 'ingredients' === $type ? 'name' : 'text' ] );
            if ( $both || ! $new_item ) {
                return self::invalid(
                    sprintf(
                        /* translators: 1: position in the list, 2: name of the list, 3: field that is missing */
                        __( 'Item %1$d of %2$s needs either a %3$s or a heading.', 'cooked' ),
                        $index + 1,
                        $type,
                        'ingredients' === $type ? 'name' : 'text'
                    )
                );
            }
            if ( is_wp_error( $new_item ) ) {
                return $new_item;
            }

            $items[ $key ] = $new_item;
        }

        return $items;
    }

    /**
     * Turns a submitted step into the format the recipe editor submits.
     *
     * @param array<string, mixed> $item Submitted step.
     * @param array<string, mixed> $kept Stored step.
     * @return array<string, mixed> Empty when the step has no text, photo or video.
     */
    private static function direction( $item, $kept ) {
        if ( isset( $item['text'] ) ) {
            $kept['content'] = self::string( $item, 'text' );
        }

        return '' !== trim( self::string( $kept, 'content' ) ) || ! empty( $kept['image'] ) || ! empty( $kept['video'] ) ? $kept : [];
    }

    /**
     * Turns a submitted ingredient into the format the recipe editor submits.
     *
     * @param array<string, mixed> $item Submitted ingredient.
     * @param array<string, mixed> $kept Stored ingredient.
     * @return array<string, mixed>|\WP_Error Empty when the ingredient has no name.
     */
    private static function ingredient( $item, $kept ) {
        $parts = self::parts( $item, $kept );
        if ( ! $parts || is_wp_error( $parts ) ) {
            return $parts;
        }
        $ingredient = $parts + $kept;

        if ( isset( $item['substitutions'] ) ) {
            $substitutions = [];
            foreach ( (array) $item['substitutions'] as $substitution ) {
                $parts = self::parts( is_array( $substitution ) ? $substitution : [], [] );
                if ( ! $parts || is_wp_error( $parts ) ) {
                    return $parts;
                }
                $substitutions[] = $parts;
            }
            $ingredient = \Cooked_Recipes::with_substitutions( $ingredient, $substitutions );
        }

        return $ingredient;
    }

    /**
     * The amount, unit and name of an ingredient or substitute.
     *
     * @param array<string, mixed> $item Submitted fields.
     * @param array<string, mixed> $kept Stored fields, for those that are not submitted.
     * @return array{}|array{amount: string, measurement: string, name: string}|\WP_Error Empty without a name.
     */
    private static function parts( $item, $kept ) {
        $name = self::string( isset( $item['name'] ) ? $item : $kept, 'name' );
        if ( '' === trim( wp_strip_all_tags( $name ) ) ) {
            return [];
        }

        $amount = trim( self::string( isset( $item['amount'] ) ? $item : $kept, 'amount' ) );
        if ( isset( $item['amount'] ) && ! self::is_amount( $amount ) ) {
            return self::invalid(
                sprintf(
                    /* translators: 1: the amount that was entered, 2: ingredient name */
                    __( 'The amount "%1$s" of "%2$s" is not one number. Use a number such as 2, 0.5 or 1 1/2, and put ranges and words in the name.', 'cooked' ),
                    $amount,
                    $name
                )
            );
        }

        return \Cooked_Measurements::import_ingredient_parts(
            $amount,
            isset( $item['unit'] ) ? self::string( $item, 'unit' ) : self::string( $kept, 'measurement' ),
            $name
        );
    }

    /**
     * Whether an amount is empty or one number: 2, 0.5, 1/2, 1 1/2 or ½.
     *
     * @param string $amount Amount.
     * @return bool
     */
    private static function is_amount( $amount ) {
        $amount   = RecipeReader::decode( $amount );
        $fraction = '(?:\d+\/0*[1-9]\d*|[\x{00BC}-\x{00BE}\x{2150}-\x{215E}])';

        return '' === $amount || 1 === preg_match( '/^(?:\d+(?:[.,]\d+)*|[.,]\d+|(?:\d+\s+)?' . $fraction . '|\d+[\x{00BC}-\x{00BE}\x{2150}-\x{215E}])$/u', $amount );
    }

    /**
     * A field as a string.
     *
     * @param array<string, mixed> $values Values.
     * @param string               $field  Field.
     * @return string
     */
    private static function string( $values, $field ) {
        $value = $values[ $field ] ?? '';

        // PHP 7 writes the decimal point of the current locale.
        return is_float( $value ) ? str_replace( ',', '.', (string) $value ) : ( is_scalar( $value ) ? (string) $value : '' );
    }

    /**
     * The error for input that cannot be saved.
     *
     * @param string $message Message.
     * @return \WP_Error
     */
    private static function invalid( $message ) {
        return new \WP_Error( 'cooked_invalid_recipe', $message, [ 'status' => 400 ] );
    }
}
