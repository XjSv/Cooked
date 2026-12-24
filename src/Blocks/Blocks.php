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
use Cooked\Frontend\Shortcodes;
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
     * The script and the style of all blocks. One script, because the blocks of a recipe share its unsaved changes.
     */
    const EDITOR_SCRIPT = 'cooked-blocks';
    const EDITOR_STYLE  = 'cooked-blocks-editor';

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
        add_action( 'wp_footer', [ RecipeEmbed::class, 'print_parts_schema' ] );
        add_action( 'transition_post_status', [ PostRecipes::class, 'publish_with_post' ], 10, 3 );
        add_filter( 'get_canonical_url', [ PostRecipes::class, 'canonical_url' ], 20, 2 );
    }

    /**
     * Registers the block script with its translations, and every compiled block with its render method.
     *
     * @return void
     */
    public static function register() {
        $path     = COOKED_DIR . 'assets/blocks';
        $manifest = $path . '/blocks-manifest.php';
        $asset    = require $path . '/index.asset.php';

        wp_register_script( self::EDITOR_SCRIPT, COOKED_URL . 'assets/blocks/index.js', $asset['dependencies'], $asset['version'], true );
        // Without a path, WordPress skips the bundled translations when it finds a language pack.
        wp_set_script_translations( self::EDITOR_SCRIPT, 'cooked', COOKED_DIR . 'languages' );

        wp_register_style( self::EDITOR_STYLE, COOKED_URL . 'assets/blocks/index.css', [], $asset['version'] );
        wp_style_add_data( self::EDITOR_STYLE, 'rtl', 'replace' );

        wp_register_block_metadata_collection( $path, $manifest );

        foreach ( array_map( 'strval', array_keys( require $manifest ) ) as $block ) {
            $render = [ __CLASS__, 'render_' . str_replace( '-', '_', $block ) ];

            register_block_type_from_metadata( $path . '/' . $block, [ 'render_callback' => $render ] );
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
     * The Recipe Ingredients block, as [cooked-ingredients].
     *
     * @param array<string, mixed> $attributes Block attributes.
     * @return string
     */
    public static function render_recipe_ingredients( $attributes ) {
        return self::render_part(
            'ingredients',
            'cooked-ingredients',
            $attributes,
            [
                'checkboxes'  => empty( $attributes['checkboxes'] ) ? 'false' : 'true',
                'show_header' => empty( $attributes['showHeading'] ) ? 'false' : 'true',
            ]
        );
    }

    /**
     * The Recipe Directions block, as [cooked-directions].
     *
     * @param array<string, mixed> $attributes Block attributes.
     * @return string
     */
    public static function render_recipe_directions( $attributes ) {
        return self::render_part(
            'directions',
            'cooked-directions',
            $attributes,
            [
                'numbers'     => empty( $attributes['numbers'] ) ? 'false' : 'true',
                'show_header' => empty( $attributes['showHeading'] ) ? 'false' : 'true',
            ]
        );
    }

    /**
     * The Recipe Details block, as [cooked-info].
     *
     * @param array<string, mixed> $attributes Block attributes.
     * @return string
     */
    public static function render_recipe_details( $attributes ) {
        // Without any, the shortcode would show all of them.
        $details = array_map( 'sanitize_key', (array) ( $attributes['details'] ?? [] ) );
        if ( ! $details ) {
            return '';
        }

        return self::render_part( 'details', 'cooked-info', $attributes, [ 'include' => implode( ',', $details ) ] );
    }

    /**
     * The Nutrition Facts block, as [cooked-nutrition].
     *
     * @param array<string, mixed> $attributes Block attributes.
     * @return string
     */
    public static function render_recipe_nutrition( $attributes ) {
        $display = $attributes['display'] ?? 'label';

        return self::render_part( 'nutrition', 'cooked-nutrition', $attributes, 'tiles' === $display ? [ 'style' => 'tiles' ] : [] );
    }

    /**
     * The Recipe Notes block, as [cooked-notes].
     *
     * @param array<string, mixed> $attributes Block attributes.
     * @return string
     */
    public static function render_recipe_notes( $attributes ) {
        return self::render_part( 'notes', 'cooked-notes', $attributes, [ 'show_header' => empty( $attributes['showHeading'] ) ? 'false' : 'true' ] );
    }

    /**
     * The Recipe Gallery block, as [cooked-gallery]. An option that is not set follows the recipe.
     *
     * @param array<string, mixed> $attributes Block attributes.
     * @return string
     */
    public static function render_recipe_gallery( $attributes ) {
        $options = [];
        foreach ( [ 'nav', 'ratio', 'fit', 'loop', 'autoplay' ] as $name ) {
            // The values that the shortcode knows only have these characters.
            $value = preg_replace( '#[^a-z0-9/]#', '', (string) ( $attributes[ $name ] ?? '' ) );
            if ( $value ) {
                $options[ $name ] = $value;
            }
        }

        return self::render_part( 'gallery', 'cooked-gallery', $attributes, $options );
    }

    /**
     * The Cooking Timer block, as [cooked-timer].
     *
     * @param array<string, mixed> $attributes Block attributes.
     * @return string
     */
    public static function render_timer( $attributes ) {
        global $shortcode_tags;

        $time = [];
        foreach ( [ 'hours', 'minutes', 'seconds' ] as $unit ) {
            $time[ $unit ] = max( 0, (float) ( $attributes[ $unit ] ?? 0 ) );
        }
        if ( is_admin() || ! array_sum( $time ) || ! isset( $shortcode_tags['cooked-timer'] ) ) {
            return '';
        }

        $label = trim( (string) ( $attributes['label'] ?? '' ) );
        if ( '' === $label ) {
            $seconds = (int) ( $time['hours'] * HOUR_IN_SECONDS + $time['minutes'] * MINUTE_IN_SECONDS + $time['seconds'] );
            $hours   = intdiv( $seconds, HOUR_IN_SECONDS );
            $length  = ( $hours ? $hours . ':' : '' ) . gmdate( 'i:s', $seconds );
            /* translators: %s: length of a timer, such as 05:00 or 1:30:00 */
            $label = sprintf( __( 'Timer: %s', 'cooked' ), $length );
        }

        // WordPress runs the shortcodes in a block's output, so a bracket in the text is encoded.
        $label = str_replace( [ '[', ']' ], [ '&#91;', '&#93;' ], esc_html( $label ) );

        return '<div ' . get_block_wrapper_attributes() . '>' . call_user_func( $shortcode_tags['cooked-timer'], $time, $label, 'cooked-timer' ) . '</div>';
    }

    /**
     * Renders a part of a recipe in its own element, which Jump to Recipe can go to.
     *
     * @param string                $part       Block name without "cooked/recipe-".
     * @param string                $tag        Shortcode.
     * @param array<string, mixed>  $attributes Block attributes.
     * @param array<string, string> $options    Shortcode attributes.
     * @return string
     */
    private static function render_part( $part, $tag, $attributes, $options ) {
        if ( is_admin() ) {
            return '';
        }

        $recipe_id = (int) ( $attributes['id'] ?? 0 );
        $output    = RecipeEmbed::render_part( $recipe_id, $tag, $options, self::is_preview() );
        if ( '' === trim( $output ) ) {
            return '';
        }

        $wrapper = get_block_wrapper_attributes(
            [
                'id'    => 'cooked-recipe-' . $recipe_id . '-' . $part,
                'class' => 'cooked-recipe-part',
            ]
        );

        return '<div ' . $wrapper . '>' . $output . '</div>';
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

        $ratios = [];
        foreach ( Shortcodes::gallery_ratios() as $ratio => $name ) {
            $ratios[] = [
                'value' => $ratio,
                'label' => $name,
            ];
        }

        $settings = \Cooked_Settings::get();
        $data     = [
            'templates'        => $templates,
            'darkMode'         => \Cooked_Settings::normalize_dark_mode( $settings['dark_mode'] ?? 'off' ),
            'measurements'     => $measurements,
            'difficultyLevels' => $levels,
            'galleryRatios'    => $ratios,
            'canCreate'        => current_user_can( 'edit_cooked_recipes' ) && current_user_can( 'edit_posts' ),
            'editUrl'          => admin_url( 'post.php?action=edit&post=' ),
            'ajaxUrl'          => admin_url( 'admin-ajax.php' ),
            'bulkAddNonce'     => wp_create_nonce( 'cooked_bulk_add' ),
        ];

        wp_add_inline_script(
            self::EDITOR_SCRIPT,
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
