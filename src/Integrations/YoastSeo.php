<?php
/**
 * Cooked Yoast SEO Support
 *
 * @package     Cooked
 * @subpackage  Yoast SEO Support
 * @since       1.8.8
 */

namespace Cooked\Integrations;

use Cooked\Blocks\PostRecipes;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * YoastSeo Class
 *
 * This class handles Yoast SEO support.
 *
 * @since 1.8.8
 */
class YoastSeo {

    /**
     * Whether the recipe variables are registered.
     *
     * @var bool
     */
    private $variable_registered = false;

    /**
     * Registers the Yoast SEO integration.
     */
    public function __construct() {
        if ( ! $this->variable_registered ) {
            add_action( 'wpseo_register_extra_replacements', [ $this, 'cooked_register_extra_yoast_variables' ] );
        }

        add_filter( 'wpseo_canonical', [ $this, 'modify_browse_page_canonical_url' ], 20 );
        add_filter( 'wpseo_canonical', [ $this, 'modify_recipe_canonical_url' ], 20, 2 );
        add_filter( 'cooked_post_is_indexable', [ $this, 'is_post_indexable' ], 10, 2 );
        add_filter( 'wpseo_sitemap_entry', [ $this, 'filter_sitemap_entry' ], 10, 3 );
    }

    /**
     * Adds Cooked variables to Yoast SEO.
     *
     * @return void
     */
    public function cooked_register_extra_yoast_variables() {
        wpseo_register_var_replacement( '%%cooked_recipe_category%%', [ $this, 'get_cooked_recipe_category' ], 'advanced', __( 'Current recipe category being viewed.', 'cooked' ) );
        $this->variable_registered = true;
    }

    /**
     * Retrieves the current recipe category.
     *
     * @return string
     */
    public function get_cooked_recipe_category() {
        global $wp_query;

        if ( isset( $wp_query->query['cp_recipe_category'] ) && taxonomy_exists( 'cp_recipe_category' ) && term_exists( $wp_query->query['cp_recipe_category'], 'cp_recipe_category' ) ) {
            $cooked_term = get_term_by( 'slug', $wp_query->query['cp_recipe_category'], 'cp_recipe_category' );

            if ( ! empty( $cooked_term ) && $cooked_term->name ) {
                return $cooked_term->name;
            }
        }

        return '';
    }

    /**
     * Points the canonical URL of Browse page filters at the filtered URL.
     *
     * @param string $canonical_url Canonical URL.
     * @return string
     */
    public function modify_browse_page_canonical_url( $canonical_url ) {
        global $_cooked_settings, $wp_query;

        if ( ! is_page() ) {
            return $canonical_url;
        }

        $browse_page_id = \Cooked_Multilingual::get_browse_page_id();

        // Only modify for browse page with category.
        if ( $browse_page_id && is_page( $browse_page_id ) &&
            isset( $wp_query->query['cp_recipe_category'] ) &&
            taxonomy_exists( 'cp_recipe_category' ) &&
            term_exists( $wp_query->query['cp_recipe_category'], 'cp_recipe_category' ) ) {

            // Build the canonical URL based on permalink structure.
            if ( get_option( 'permalink_structure' ) ) {
                $new_canonical = \Cooked_Multilingual::add_url_path( (string) get_permalink( $browse_page_id ), $_cooked_settings['recipe_category_permalink'] . '/' . $wp_query->query['cp_recipe_category'] );
            } else {
                $new_canonical = add_query_arg( 'cp_recipe_category', $wp_query->query['cp_recipe_category'], (string) get_permalink( $browse_page_id ) );
            }

            return $new_canonical;
        }

        return $canonical_url;
    }

    /**
     * Points the canonical URL of a recipe that was created in a post at that post, unless the
     * recipe has its own canonical URL in Yoast SEO.
     *
     * @since 2.0.0
     * @param string      $canonical_url Canonical URL.
     * @param object|null $presentation  Yoast's data of the page.
     * @return string
     */
    public function modify_recipe_canonical_url( $canonical_url, $presentation = null ) {
        $model = $presentation->model ?? null;
        if ( ! $model || 'post' !== $model->object_type || 'cp_recipe' !== $model->object_sub_type || $model->canonical ) {
            return $canonical_url;
        }

        $recipe = get_post( (int) $model->object_id );

        return $recipe ? PostRecipes::canonical_url( $canonical_url, $recipe ) : $canonical_url;
    }

    /**
     * Whether Yoast SEO lets search engines index a post.
     *
     * @since 2.0.0
     * @param bool     $indexable Whether the post can be indexed.
     * @param \WP_Post $post      Post.
     * @return bool
     */
    public function is_post_indexable( $indexable, $post ) {
        // 1 is noindex, 2 is index, and 0 is the default of the post type.
        $noindex = (int) \WPSEO_Meta::get_value( 'meta-robots-noindex', $post->ID );

        return $indexable && ( $noindex ? 1 !== $noindex : ! \WPSEO_Options::get( 'noindex-' . $post->post_type, false ) );
    }

    /**
     * Leaves a recipe out of the sitemap when its canonical URL is the post it was created in.
     *
     * @since 2.0.0
     * @param array<string, mixed>|false $url  Sitemap entry.
     * @param string                     $type Type of the entry.
     * @param \WP_Post                   $post Post, or another object for other types.
     * @return array<string, mixed>|false
     */
    public function filter_sitemap_entry( $url, $type, $post ) {
        if ( 'post' !== $type || 'cp_recipe' !== get_post_type( $post->ID ) || \WPSEO_Meta::get_value( 'canonical', $post->ID ) ) {
            return $url;
        }

        return PostRecipes::post_url( $post->ID ) ? false : $url;
    }
}
