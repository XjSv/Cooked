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
     * Option of sites that had the "Measurement System Switcher" setting on before 2.0: the built-in
     * templates show the units dropdown there. Not saved as templates of the site, or those would
     * no longer change with Cooked, or when Cooked Pro is updated or turned on later.
     */
    const UNITS_OPTION = 'cooked_units_dropdown';

    /**
     * Template used when the site has not chosen one and Cooked Pro is off: a new site. The update
     * to 2.0.0 chooses one for every site that has recipes.
     */
    const FALLBACK = 'modern';

    /**
     * Key of the template that Cooked Pro adds.
     */
    const PRO = 'pro';

    /**
     * Built-in templates with the ingredients beside the directions, for the drawings of a template.
     */
    const WITH_COLUMNS = [ self::FALLBACK, self::PRO ];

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
     * The templates that come with Cooked, and the one of Cooked Pro while it is active.
     *
     * @return array<string, array{name: string, content: string}> Templates by key.
     */
    private static function built_in() {
        $templates = [
            'modern'  => [
                'name'    => __( 'Modern', 'cooked' ),
                'content' => \Cooked_Recipes::modern_content(),
            ],
            'classic' => [
                'name'    => __( 'Classic', 'cooked' ),
                'content' => \Cooked_Recipes::default_content(),
            ],
        ];

        /**
         * Filters the built-in recipe templates. One that is no longer added keeps its recipes: they
         * show their own layout, or the site template, until it is back.
         *
         * @since 2.0.0
         * @param array<string, array{name: string, content: string}> $templates Templates by key.
         */
        $templates = (array) apply_filters( 'cooked_built_in_templates', $templates ) + $templates;

        if ( get_option( self::UNITS_OPTION ) ) {
            foreach ( $templates as $key => $template ) {
                $templates[ $key ]['content'] = self::with_units_dropdown( $template['content'] );
            }
        }

        return $templates;
    }

    /**
     * Adds the units dropdown after the servings of a layout that has no units item yet.
     *
     * @param string $layout Layout.
     * @return string
     */
    public static function with_units_dropdown( $layout ) {
        if ( preg_match( '/\[cooked-info\b[^\]]*(?<![\w-])units(?:_dropdown)?(?![\w-])/', $layout ) ) {
            return $layout;
        }

        return (string) preg_replace_callback(
            '/\[cooked-info(?![\w-])([^\]]*)\]/',
            static function ( $shortcode ) {
                if ( preg_match( '/\b(?:left|right|include)\s*=/', $shortcode[1] ) ) {
                    return (string) preg_replace( '/\b((?:left|right|include)\s*=\s*["\']?[^"\']*(?<![\w-]))servings(?![\w-])/', '$1servings,units_dropdown', $shortcode[0] );
                }

                // Without a list, [cooked-info] shows its default items, except the excluded ones.
                $excluded = shortcode_parse_atts( $shortcode[1] )['exclude'] ?? '';
                $defaults = apply_filters( 'cooked_default_info_array', array_fill_keys( [ 'author', 'difficulty', 'servings', 'prep_time', 'rest_time', 'cook_time', 'total_time', 'taxonomies' ], '' ) );
                $items    = array_values( array_diff( array_keys( $defaults ), array_map( 'trim', explode( ',', $excluded ) ) ) );
                $position = array_search( 'servings', $items, true );
                if ( false === $position ) {
                    return $shortcode[0];
                }

                array_splice( $items, $position + 1, 0, 'units_dropdown' );
                $style = shortcode_parse_atts( $shortcode[1] )['style'] ?? '';
                return '[cooked-info' . ( 'modern' === $style ? ' style="modern"' : '' ) . ' include="' . implode( ',', $items ) . '"]';
            },
            $layout
        );
    }

    /**
     * Adds the rest time after the prep time, or before the cook time, of a layout that has no rest time yet.
     *
     * @param string $layout Layout.
     * @return string
     */
    public static function with_rest_time( $layout ) {
        if ( preg_match( '/\[cooked-info\b[^\]]*(?<![\w-])rest_time(?![\w-])/', $layout ) ) {
            return $layout;
        }

        $replacements = [
            'prep_time' => 'prep_time,rest_time',
            'cook_time' => 'rest_time,cook_time',
        ];
        foreach ( $replacements as $item => $items ) {
            $changed = preg_replace( '/(\[cooked-info(?![\w-])[^\]]*\b(?:left|right|include)\s*=\s*["\']?[^"\'\]]*(?<![\w-]))' . $item . '(?![\w-])/', '$1' . $items, $layout );
            if ( is_string( $changed ) && $changed !== $layout ) {
                return $changed;
            }
        }

        return $layout;
    }

    /**
     * The post of a saved template.
     *
     * @param string $key Template key.
     * @return \WP_Post|null
     */
    private static function saved_post( $key ) {
        // As an array, or an attachment with the same slug could be found instead.
        $post = '' === $key ? null : get_page_by_path( $key, OBJECT, [ self::POST_TYPE ] );

        return $post instanceof \WP_Post && 'publish' === $post->post_status ? $post : null;
    }

    /**
     * Get a template by its key.
     *
     * @param string $key Template key.
     * @return array{key: string, name: string, content: string}|null Null when there is no such template.
     */
    public static function get( $key ) {
        $post = self::saved_post( $key );
        if ( $post ) {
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
     * Whether a template comes with Cooked.
     *
     * @param string $key Template key.
     * @return bool
     */
    public static function is_built_in( $key ) {
        return isset( self::built_in()[ $key ] );
    }

    /**
     * Whether a template is saved on this site. A built-in template is once it was edited.
     *
     * @param string $key Template key.
     * @return bool
     */
    public static function is_saved( $key ) {
        return null !== self::saved_post( $key );
    }

    /**
     * Saves a template.
     *
     * @param string $name    Template name.
     * @param string $content Layout.
     * @param string $key     Key of the template to change, or empty to add one.
     * @return string|false The template's key, or false when it could not be saved.
     */
    public static function save( $name, $content, $key = '' ) {
        $template = [
            'post_type'    => self::POST_TYPE,
            'post_status'  => 'publish',
            'post_title'   => $name,
            'post_content' => $content,
        ];

        if ( '' !== $key ) {
            // Without it, WordPress makes a new key from the name.
            $template['post_name'] = $key;
            $saved                 = self::saved_post( $key );
            if ( $saved ) {
                $template['ID'] = $saved->ID;
            }
            $post_id = $saved ? wp_update_post( wp_slash( $template ) ) : wp_insert_post( wp_slash( $template ) );
        } else {
            add_filter( 'wp_unique_post_slug_is_bad_flat_slug', [ __CLASS__, 'is_reserved_key' ], 10, 3 );
            try {
                $post_id = wp_insert_post( wp_slash( $template ) );
            } finally {
                remove_filter( 'wp_unique_post_slug_is_bad_flat_slug', [ __CLASS__, 'is_reserved_key' ] );
            }
        }

        return $post_id ? (string) get_post_field( 'post_name', $post_id ) : false;
    }

    /**
     * Keeps a new template from getting the key of a built-in one, also of Cooked Pro's while that is
     * off, or the value for customized recipes.
     *
     * @param bool   $is_reserved Whether the key cannot be used.
     * @param string $key         Template key.
     * @param string $post_type   Post type.
     * @return bool
     */
    public static function is_reserved_key( $is_reserved, $key, $post_type ) {
        return $is_reserved || ( self::POST_TYPE === $post_type && ( in_array( $key, [ self::CUSTOM, self::PRO ], true ) || self::is_built_in( $key ) ) );
    }

    /**
     * Deletes a saved template. For a built-in template, this restores the original.
     *
     * @param string $key Template key.
     * @return bool Whether it was deleted.
     */
    public static function delete( $key ) {
        $post = self::saved_post( $key );

        return $post && wp_delete_post( $post->ID, true );
    }

    /**
     * The recipes that follow a template, in every status.
     *
     * @param string $key Template key, or self::CUSTOM for the customized recipes.
     * @return string[] Recipe IDs.
     */
    public static function recipe_ids( $key ) {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- One query for any number of recipes.
        return $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s", self::META_KEY, $key ) );
    }

    /**
     * Lets every recipe that follows one template follow another.
     *
     * @param string $from Template key.
     * @param string $to   Template key.
     * @return bool False when the recipes could not be changed.
     */
    public static function move_recipes( $from, $to ) {
        global $wpdb;

        $recipe_ids = self::recipe_ids( $from );
        if ( ! $recipe_ids ) {
            return true;
        }

        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery -- One query for any number of recipes; the caches are cleared below.
        $updated = $wpdb->update(
            $wpdb->postmeta,
            [ 'meta_value' => $to ],
            [
                'meta_key'   => self::META_KEY,
                'meta_value' => $from,
            ]
        );
        // phpcs:enable

        wp_cache_delete_multiple( $recipe_ids, 'post_meta' );
        wp_cache_set_posts_last_changed();

        return false !== $updated;
    }

    /**
     * How many recipes follow each template. Customized recipes are counted under self::CUSTOM.
     *
     * @param bool $with_trash Whether to count recipes in the trash too.
     * @return array<string|int, int> Numbers of recipes by template key.
     */
    public static function usage( $with_trash = false ) {
        global $wpdb;

        // Without the trash, these are the recipes the recipe list counts under "All".
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- WordPress has no function to count posts by a meta value.
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT m.meta_value AS template, COUNT( DISTINCT p.ID ) AS recipes FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = %s AND p.post_type = 'cp_recipe' AND p.post_status NOT IN ( 'auto-draft', %s ) GROUP BY m.meta_value",
                self::META_KEY,
                $with_trash ? 'auto-draft' : 'trash'
            )
        );

        return array_map( 'intval', array_column( (array) $rows, 'recipes', 'template' ) );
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
     * The saved templates that no recipe follows, not even one in the trash, and new ones do not
     * start with. Not the built-in ones, nor Cooked Pro's while that is off.
     *
     * @return array<string|int, string> Names by template key.
     */
    public static function unused() {
        $unused = array_diff_key( self::names(), self::usage( true ), self::built_in(), [ self::PRO => '' ] );
        unset( $unused[ self::site_template()['key'] ] );

        return $unused;
    }

    /**
     * Key of the template for sites that have not chosen one, also offered to the others: Cooked
     * Pro's while it is active, because Modern has none of Pro's parts.
     *
     * @return string
     */
    public static function recommended_key() {
        return self::is_built_in( self::PRO ) ? self::PRO : self::FALLBACK;
    }

    /**
     * The site template: new recipes follow it, and so do recipes without a layout.
     *
     * @return array{key: string, name: string, content: string}
     */
    public static function site_template() {
        $template = self::get( (string) get_option( self::SITE_OPTION, '' ) );
        if ( ! $template ) {
            /**
             * A built-in template always exists.
             *
             * @var array{key: string, name: string, content: string} $template
             */
            $template = self::get( self::recommended_key() );
        }

        return $template;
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
     * Shows a recipe with another template until the returned filter is removed from
     * 'cooked_single_recipe_settings' (priority 5).
     *
     * @param int                                               $recipe_id Recipe ID.
     * @param array{key: string, name: string, content: string} $template  Template.
     * @return callable The filter.
     */
    public static function show_with( $recipe_id, $template ) {
        $filter = static function ( $recipe_settings, $settings_id ) use ( $recipe_id, $template ) {
            if ( (int) $settings_id === $recipe_id ) {
                $recipe_settings['content'] = $template['content'];
            }
            return $recipe_settings;
        };
        add_filter( 'cooked_single_recipe_settings', $filter, 5, 2 );

        return $filter;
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

        // Keeps the site template when Cooked Pro is turned on later. Sites from before 2.0 get theirs from the update.
        if ( false === get_option( self::SITE_OPTION ) && version_compare( get_option( 'cooked_settings_version', '1.0.0' ), '2.0.0', '>=' ) ) {
            update_option( self::SITE_OPTION, self::site_template()['key'] );
        }
    }
}
