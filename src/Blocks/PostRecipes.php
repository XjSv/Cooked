<?php
/**
 * Recipes created in a post
 *
 * @package     Cooked
 * @subpackage  Blocks
 * @since       2.0.0
 */

namespace Cooked\Blocks;

use Cooked\Recipe\Templates;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * PostRecipes Class
 *
 * Creates a recipe for the post it is written in, and publishes it together with that post.
 *
 * @since 2.0.0
 */
class PostRecipes {

    /**
     * Post meta key with the ID of the post a recipe was created in. Only create() writes it:
     * publishing that post also publishes the recipe.
     */
    const META_KEY = '_cooked_parent_post';

    /**
     * Registers the route that creates a recipe.
     *
     * @return void
     */
    public static function register_route() {
        register_rest_route(
            'cooked/v2',
            '/post-recipes',
            [
                'methods'             => 'POST',
                'callback'            => [ __CLASS__, 'create' ],
                'permission_callback' => [ __CLASS__, 'can_create' ],
                'args'                => [
                    'post' => [
                        'description' => __( 'ID of the post the recipe is created in.', 'cooked' ),
                        'type'        => 'integer',
                        'minimum'     => 1,
                        'required'    => true,
                    ],
                ],
            ]
        );
    }

    /**
     * Whether the user can create a recipe in the post.
     *
     * @param \WP_REST_Request $request Request.
     * @return true|\WP_Error
     */
    public static function can_create( $request ) {
        if ( current_user_can( 'edit_cooked_recipes' ) && current_user_can( 'edit_posts' ) && current_user_can( 'edit_post', (int) $request['post'] ) ) {
            return true;
        }

        return new \WP_Error( 'cooked_recipe_forbidden', __( 'You are not allowed to create a recipe in this post.', 'cooked' ), [ 'status' => rest_authorization_required_code() ] );
    }

    /**
     * Creates an empty recipe in a post. It is an auto-draft, which WordPress deletes after a week
     * unless it is saved.
     *
     * @param \WP_REST_Request $request Request.
     * @return \WP_REST_Response|\WP_Error
     */
    public static function create( $request ) {
        $post_id = (int) $request['post'];
        if ( 'cp_recipe' === get_post_type( $post_id ) ) {
            return new \WP_Error( 'cooked_invalid_post', __( 'A recipe cannot be created in another recipe.', 'cooked' ), [ 'status' => 400 ] );
        }

        $recipe_id = wp_insert_post(
            [
                'post_type'   => 'cp_recipe',
                'post_status' => 'auto-draft',
                'post_title'  => __( 'Auto Draft' ), // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- The title WordPress gives an auto-draft, which its editor clears.
                'post_author' => get_current_user_id(),
                'meta_input'  => [ self::META_KEY => $post_id ],
            ],
            true
        );
        if ( is_wp_error( $recipe_id ) ) {
            return $recipe_id;
        }

        Templates::set_for_recipe( $recipe_id, Templates::site_template()['key'] );

        return new \WP_REST_Response( [ 'id' => $recipe_id ], 201 );
    }

    /**
     * Publishes the draft recipes that were created in a post and are still in it, when the post
     * is published.
     *
     * @param string   $new_status New post status.
     * @param string   $old_status Old post status.
     * @param \WP_Post $post       Post.
     * @return void
     */
    public static function publish_with_post( $new_status, $old_status, $post ) {
        if ( 'publish' !== $new_status || 'publish' === $old_status || 'cp_recipe' === $post->post_type ) {
            return;
        }

        foreach ( \Cooked_Recipes::embedded_recipe_ids( $post->post_content ) as $recipe_id ) {
            // Anyone can put any recipe in a post, so only the post it was created in counts.
            if ( (int) get_post_meta( $recipe_id, self::META_KEY, true ) !== (int) $post->ID ) {
                continue;
            }

            if ( 'cp_recipe' === get_post_type( $recipe_id ) && 'draft' === get_post_status( $recipe_id ) ) {
                wp_update_post(
                    [
                        'ID'          => $recipe_id,
                        'post_status' => 'publish',
                    ]
                );
            }
        }
    }
}
