<?php
/**
 * Editor blocks
 *
 * @package     Cooked
 * @subpackage  Blocks
 * @since       2.0.0
 */

namespace Cooked\Blocks;

use Cooked\Frontend\Enqueues;
use Cooked\Frontend\RecipeEmbed;
use Cooked\Recipe\Templates;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Blocks Class
 *
 * Registers Cooked's blocks. Their source is in blocks-src/, compiled to assets/blocks/.
 *
 * @since 2.0.0
 */
class Blocks {

    /**
     * Block category in the inserter.
     */
    const CATEGORY = 'cooked';

    /**
     * Registers the hooks.
     */
    public function __construct() {
        add_action( 'init', [ __CLASS__, 'register' ] );
        add_filter( 'block_categories_all', [ __CLASS__, 'add_category' ] );
        add_action( 'enqueue_block_assets', [ __CLASS__, 'editor_styles' ] );
        add_action( 'enqueue_block_editor_assets', [ __CLASS__, 'editor_data' ] );
        add_action( 'rest_api_init', [ RecipeField::class, 'register' ] );
        add_action( 'rest_api_init', [ PostRecipes::class, 'register_route' ] );
        add_action( 'transition_post_status', [ PostRecipes::class, 'publish_with_post' ], 10, 3 );
    }

    /**
     * Registers every compiled block with its render method and translations.
     *
     * @return void
     */
    public static function register() {
        $path     = COOKED_DIR . 'assets/blocks';
        $manifest = $path . '/blocks-manifest.php';

        wp_register_block_metadata_collection( $path, $manifest );

        foreach ( array_map( 'strval', array_keys( require $manifest ) ) as $block ) {
            $render = [ __CLASS__, 'render_' . str_replace( '-', '_', $block ) ];

            register_block_type_from_metadata( $path . '/' . $block, [ 'render_callback' => $render ] );

            // Without a path, WordPress skips the bundled translations when it finds a language pack.
            wp_set_script_translations( generate_block_asset_handle( 'cooked/' . $block, 'editorScript' ), 'cooked', COOKED_DIR . 'languages' );
        }
    }

    /**
     * The Recipe block: a full recipe, as [cooked-recipe] shows it.
     *
     * @param array<string, mixed> $attributes Block attributes.
     * @return string
     */
    public static function render_recipe( $attributes ) {
        if ( is_admin() ) {
            return '';
        }

        $output = RecipeEmbed::render( (int) ( $attributes['id'] ?? 0 ), (string) ( $attributes['layout'] ?? '' ), self::is_preview() );

        return $output ? '<div ' . get_block_wrapper_attributes() . '>' . $output . '</div>' : '';
    }

    /**
     * Whether a block is rendered for its writer: in the editor, or in the preview of a post.
     *
     * @return bool
     */
    private static function is_preview() {
        $route = $GLOBALS['wp']->query_vars['rest_route'] ?? '';

        return is_preview() || ( is_string( $route ) && false !== strpos( $route, '/wp/v2/block-renderer/' ) );
    }

    /**
     * Loads the front-end styles in the editor, for the previews of the blocks.
     *
     * @return void
     */
    public static function editor_styles() {
        if ( ! is_admin() ) {
            return;
        }

        Enqueues::enqueue_styles();
        Enqueues::enqueue_colors();
    }

    /**
     * Passes the recipe templates, the choices of the recipe form and the Dark Mode setting to the block scripts.
     *
     * @return void
     */
    public static function editor_data() {
        $templates = [];
        foreach ( Templates::names() as $key => $name ) {
            $templates[] = [
                'value' => (string) $key,
                'label' => $name,
            ];
        }

        // As lists: JavaScript sorts an object with numeric keys.
        $measurements = [];
        foreach ( \Cooked_Measurements::get() as $key => $measurement ) {
            $measurements[] = [
                'value' => (string) $key,
                'label' => html_entity_decode( $measurement['plural_abbr'], ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
            ];
        }

        $levels = [];
        foreach ( \Cooked_Recipes::difficulty_levels() as $level => $name ) {
            $levels[] = [
                'value' => (string) $level,
                'label' => $name,
            ];
        }

        $settings = \Cooked_Settings::get();
        $data     = [
            'templates'        => $templates,
            'darkMode'         => \Cooked_Settings::normalize_dark_mode( $settings['dark_mode'] ?? 'off' ),
            'measurements'     => $measurements,
            'difficultyLevels' => $levels,
            'canCreate'        => current_user_can( 'edit_cooked_recipes' ) && current_user_can( 'edit_posts' ),
            'editUrl'          => admin_url( 'post.php?action=edit&post=' ),
            'ajaxUrl'          => admin_url( 'admin-ajax.php' ),
            'bulkAddNonce'     => wp_create_nonce( 'cooked_bulk_add' ),
        ];

        wp_add_inline_script(
            generate_block_asset_handle( 'cooked/recipe', 'editorScript' ),
            'window.cookedBlocks = ' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';',
            'before'
        );
    }

    /**
     * Adds the Cooked category to the inserter.
     *
     * @param array<int, array<string, mixed>> $categories Block categories.
     * @return array<int, array<string, mixed>>
     */
    public static function add_category( $categories ) {
        $categories[] = [
            'slug'  => self::CATEGORY,
            'title' => __( 'Cooked', 'cooked' ),
            'icon'  => null,
        ];

        return $categories;
    }
}
