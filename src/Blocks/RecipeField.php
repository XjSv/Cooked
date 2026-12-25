<?php
/**
 * Recipe settings in the REST API
 *
 * @package     Cooked
 * @subpackage  Blocks
 * @since       2.0.0
 */

namespace Cooked\Blocks;

use Cooked\Abilities\RecipeReader;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * RecipeField Class
 *
 * The cooked_recipe field of a recipe, with which the blocks read and save the recipe's settings.
 * Ingredients and directions are lists of items with a "key": JavaScript would sort an object with
 * numeric keys.
 *
 * @since 2.0.0
 */
class RecipeField {

    /**
     * Name of the field.
     */
    const NAME = 'cooked_recipe';

    /**
     * Name of the read-only field with the post a recipe was created in, its state and who has it open.
     */
    const INFO = 'cooked_recipe_info';

    /**
     * Settings whose items have their own keys.
     */
    const LISTS = [ 'ingredients', 'directions' ];

    /**
     * Adds the fields to the recipes in the REST API.
     *
     * @return void
     */
    public static function register() {
        $list = [
            'type'  => 'array',
            'items' => [ 'type' => 'object' ],
        ];
        $text = [ 'type' => [ 'string', 'number' ] ];

        register_rest_field(
            'cp_recipe',
            self::NAME,
            [
                'get_callback'    => [ __CLASS__, 'get' ],
                'update_callback' => [ __CLASS__, 'update' ],
                'schema'          => [
                    'description' => __( 'Recipe settings, for users who can edit the recipe. Settings that are not submitted stay as they are.', 'cooked' ),
                    'type'        => [ 'object', 'null' ],
                    'context'     => [ 'edit' ],
                    'properties'  => array_fill_keys( self::LISTS, $list ) + array_fill_keys( [ 'excerpt', 'notes', 'seo_description', 'difficulty_level', 'prep_time', 'rest_time', 'cook_time', 'total_time' ], $text ),
                ],
            ]
        );

        register_rest_field(
            'cp_recipe',
            self::INFO,
            [
                'get_callback' => [ __CLASS__, 'info' ],
                'schema'       => [
                    'description' => __( 'The post the recipe was created in and the user who is editing it, for users who can edit the recipe.', 'cooked' ),
                    'type'        => [ 'object', 'null' ],
                    'context'     => [ 'edit' ],
                    'readonly'    => true,
                    'properties'  => [
                        'post'         => [ 'type' => 'integer' ],
                        'is_new'       => [ 'type' => 'boolean' ],
                        'members_only' => [ 'type' => 'boolean' ],
                        'locked_by'    => [ 'type' => 'string' ],
                    ],
                ],
            ]
        );
    }

    /**
     * The post a recipe was created in (0 for none) and whether only members can read that post,
     * whether the recipe has never been published, and the name of another user who has it open in the
     * recipe editor. Null when the user cannot edit the recipe.
     *
     * @param array<string, mixed> $recipe  Recipe in the response.
     * @param string               $name    Field name.
     * @param \WP_REST_Request     $request Request.
     * @return array{post: int, is_new: bool, members_only: bool, locked_by: string}|null
     */
    public static function info( $recipe, $name, $request ) {
        $recipe_id = (int) ( $recipe['id'] ?? get_the_ID() );
        if ( 'edit' !== $request['context'] || ! current_user_can( 'edit_post', $recipe_id ) ) {
            return null;
        }

        if ( ! function_exists( 'wp_check_post_lock' ) ) {
            require_once ABSPATH . 'wp-admin/includes/post.php';
        }
        $user_id = wp_check_post_lock( $recipe_id );
        $user    = $user_id ? get_userdata( $user_id ) : false;

        $post_id = (int) get_post_meta( $recipe_id, PostRecipes::META_KEY, true );

        return [
            'post'         => $post_id,
            'is_new'       => PostRecipes::is_new( get_post( $recipe_id ) ),
            'members_only' => \Cooked_Recipes::membership_restricted( $post_id, 0 ),
            'locked_by'    => $user ? $user->display_name : '',
        ];
    }

    /**
     * The settings of a recipe, null when the user cannot edit them here.
     *
     * @param array<string, mixed> $recipe  Recipe in the response.
     * @param string               $name    Field name.
     * @param \WP_REST_Request     $request Request.
     * @return array<string, mixed>|null
     */
    public static function get( $recipe, $name, $request ) {
        $recipe_id = (int) ( $recipe['id'] ?? get_the_ID() );

        // Older versions of WordPress also list recipes in the "edit" context that the user can only read.
        if ( 'edit' !== $request['context'] || ! current_user_can( 'edit_post', $recipe_id ) ) {
            return null;
        }

        $settings = self::stored( $recipe_id );

        return null === $settings ? null : self::prepare( $settings );
    }

    /**
     * Saves the submitted settings that differ from the stored ones. WordPress has checked that the
     * user can edit the recipe.
     *
     * @param array<string, mixed>|null $submitted Submitted settings.
     * @param \WP_Post                  $post      Recipe.
     * @return true|\WP_Error
     */
    public static function update( $submitted, $post ) {
        if ( ! is_array( $submitted ) ) {
            return true;
        }

        $stored = self::stored( $post->ID );
        if ( null === $stored ) {
            return self::outdated();
        }

        // Saving an unchanged text again would remove its HTML for users who may not add any.
        $current = self::prepare( $stored );
        foreach ( $submitted as $key => $value ) {
            if ( array_key_exists( $key, $current ) && $current[ $key ] === $value ) {
                unset( $submitted[ $key ] );
            }
        }

        foreach ( self::LISTS as $list ) {
            if ( isset( $submitted[ $list ] ) ) {
                $submitted[ $list ] = self::with_keys( $submitted[ $list ] );
            }
        }

        // The layout belongs to the recipe editor.
        unset( $submitted['content'] );
        $submitted['cooked_version'] = COOKED_VERSION;

        \Cooked\Plugin::instance()->recipe_meta->save_settings( $post->ID, $submitted, true );

        return true;
    }

    /**
     * The error for a recipe that only an old version of Cooked saved.
     *
     * @return \WP_Error
     */
    public static function outdated() {
        return new \WP_Error( 'cooked_recipe_outdated', __( 'This recipe is from an old version of Cooked. Open it in the recipe editor and save it once, then try again.', 'cooked' ), [ 'status' => 409 ] );
    }

    /**
     * The stored settings of a recipe, null when only an old version of Cooked saved it.
     *
     * @param int $recipe_id Recipe ID.
     * @return array<string, mixed>|null
     */
    public static function stored( $recipe_id ) {
        $settings = get_post_meta( $recipe_id, '_recipe_settings', true );
        $settings = is_array( $settings ) ? $settings : [];

        return ! isset( $settings['cooked_version'] ) && \Cooked_Recipes::get_c2_recipe_meta( $recipe_id ) ? null : $settings;
    }

    /**
     * Turns stored settings into the value of the field.
     *
     * @param array<string, mixed> $settings Stored settings.
     * @return array<string, mixed>
     */
    private static function prepare( $settings ) {
        unset( $settings['content'], $settings['cooked_version'] );
        if ( ! current_user_can( 'edit_others_posts' ) ) {
            unset( $settings['guest_name'], $settings['guest_email'] );
        }

        foreach ( $settings as $name => $value ) {
            if ( ! is_array( $value ) ) {
                $settings[ $name ] = is_scalar( $value ) ? (string) $value : '';
            }
        }

        foreach ( self::LISTS as $list ) {
            $items = [];
            foreach ( RecipeReader::items( $settings, $list ) as $key => $item ) {
                $items[] = [ 'key' => (string) $key ] + $item;
            }
            $settings[ $list ] = $items;
        }

        return $settings;
    }

    /**
     * Turns a submitted list into items by key. Items without a key of their own get a new one.
     *
     * @param array<int, array<string, mixed>> $submitted Submitted items.
     * @return array<int|string, array<string, mixed>>
     */
    private static function with_keys( $submitted ) {
        $keys = [];
        foreach ( $submitted as $index => $item ) {
            $key = isset( $item['key'] ) && is_scalar( $item['key'] ) ? sanitize_key( (string) $item['key'] ) : '';

            $keys[ $index ] = in_array( $key, $keys, true ) ? '' : $key;
        }

        $items = [];
        foreach ( $submitted as $index => $item ) {
            $key = $keys[ $index ];
            while ( '' === $key ) {
                $new = 'a' . wp_rand( 1000000, 9999999 );
                $key = isset( $items[ $new ] ) || in_array( $new, $keys, true ) ? '' : $new;
            }

            unset( $item['key'] );
            $items[ $key ] = $item;
        }

        return $items;
    }
}
