<?php
/**
 * Recipe Templates
 *
 * @package     Cooked
 * @subpackage  Recipe Templates
 * @since       2.0.0
 */

namespace Cooked\Recipe;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Templates Class
 *
 * A recipe follows a named template, or keeps its own layout. The built-in templates are code;
 * a saved template is a post, and one with a built-in template's key replaces it.
 *
 * @since 2.0.0
 */
class Templates {

    /**
     * Post type of the saved templates: the title is the name, the content the layout and the
     * post name the template's key.
     */
    const POST_TYPE = 'cp_recipe_template';

    /**
     * Recipe meta with the key of the template it follows.
     */
    const META_KEY = '_cooked_template';

    /**
     * Value of that meta when the recipe has its own layout.
     */
    const CUSTOM = 'custom';

    /**
     * Option with the key of the site template.
     */
    const SITE_OPTION = 'cooked_site_template';

    /**
     * Template used when the site has not chosen one.
     */
    const FALLBACK = 'classic';

    /**
     * Registers the template hooks.
     */
    public function __construct() {
        add_action( 'init', [ $this, 'register_post_type' ] );
    }

    /**
     * Registers the post type of the saved templates. It has no screens of its own.
     *
     * @return void
     */
    public function register_post_type() {
        // Every way to change a template, XML-RPC included, needs the template capability.
        $capabilities = array_fill_keys(
            [ 'edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts', 'delete_posts', 'publish_posts', 'read_private_posts', 'create_posts' ],
            'edit_cooked_default_template'
        );

        register_post_type(
            self::POST_TYPE,
            [
                'labels'       => [
                    'name'          => __( 'Recipe Templates', 'cooked' ),
                    'singular_name' => __( 'Recipe Template', 'cooked' ),
                ],
                'public'       => false,
                'rewrite'      => false,
                'query_var'    => false,
                'supports'     => [ 'title', 'editor' ],
                'capabilities' => $capabilities,
                'map_meta_cap' => false,
            ]
        );
    }

    /**
     * The templates that come with Cooked.
     *
     * @return array<string, array{name: string, content: string}> Templates by key.
     */
    private static function built_in() {
        return [
            'classic' => [
                'name'    => __( 'Classic', 'cooked' ),
                'content' => \Cooked_Recipes::default_content(),
            ],
        ];
    }

    /**
     * Get a template by its key.
     *
     * @param string $key Template key.
     * @return array{key: string, name: string, content: string}|null Null when there is no such template.
     */
    public static function get( $key ) {
        if ( '' === $key ) {
            return null;
        }

        // As an array, or an attachment with the same slug could be found instead.
        $post = get_page_by_path( $key, OBJECT, [ self::POST_TYPE ] );
        if ( $post instanceof \WP_Post && 'publish' === $post->post_status ) {
            return [
                'key'     => $post->post_name,
                'name'    => $post->post_title,
                'content' => $post->post_content,
            ];
        }

        $built_in = self::built_in();
        return isset( $built_in[ $key ] ) ? [ 'key' => $key ] + $built_in[ $key ] : null;
    }

    /**
     * The names of all templates, the built-in ones first.
     *
     * @return array<string|int, string> Names by template key.
     */
    public static function names() {
        $names = [];
        foreach ( self::built_in() as $key => $template ) {
            $names[ $key ] = $template['name'];
        }

        $posts = get_posts(
            [
                'post_type'      => self::POST_TYPE,
                'post_status'    => 'publish',
                'posts_per_page' => -1,
                'orderby'        => 'title',
                'order'          => 'ASC',
            ]
        );
        foreach ( $posts as $post ) {
            $names[ $post->post_name ] = $post->post_title;
        }

        return $names;
    }

    /**
     * The site template: new recipes follow it, and so do recipes without a layout.
     *
     * @return array{key: string, name: string, content: string}
     */
    public static function site_template() {
        $template = self::get( (string) get_option( self::SITE_OPTION, '' ) );

        return $template ? $template : [ 'key' => self::FALLBACK ] + self::built_in()[ self::FALLBACK ];
    }

    /**
     * The template a recipe follows.
     *
     * @param int $recipe_id Recipe ID.
     * @return array{key: string, name: string, content: string}|null Null when the recipe has its own layout, or none.
     */
    public static function for_recipe( $recipe_id ) {
        $key = get_post_meta( $recipe_id, self::META_KEY, true );

        return is_string( $key ) ? self::get( $key ) : null;
    }

    /**
     * Sets the template a recipe follows. An unknown template changes nothing.
     *
     * @param int    $recipe_id Recipe ID.
     * @param string $key       Template key, or self::CUSTOM for the recipe's own layout.
     * @return void
     */
    public static function set_for_recipe( $recipe_id, $key ) {
        if ( self::CUSTOM !== $key ) {
            $template = self::get( $key );
            if ( ! $template ) {
                return;
            }
            $key = $template['key'];
        }

        update_post_meta( $recipe_id, self::META_KEY, $key );
    }
}
