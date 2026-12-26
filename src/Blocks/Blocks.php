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
use Cooked\Frontend\Roundup;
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
     * What related recipes can have in common, by the name in the shortcode's "match_" attributes.
     */
    private const RELATED_TAXONOMIES = [
        'categories'      => 'cp_recipe_category',
        'cuisines'        => 'cp_recipe_cuisine',
        'cooking_methods' => 'cp_recipe_cooking_method',
        'tags'            => 'cp_recipe_tags',
        'diets'           => 'cp_recipe_diet',
    ];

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
        add_action( 'wp_footer', [ Roundup::class, 'print_schema' ] );
        add_action( 'transition_post_status', [ PostRecipes::class, 'publish_with_post' ], 10, 3 );
        add_action( PostRecipes::PUBLISH_EVENT, [ PostRecipes::class, 'publish_drafts' ], 10, 2 );
        add_filter( 'get_canonical_url', [ PostRecipes::class, 'canonical_url' ], 20, 2 );
        add_filter( 'wp_sitemaps_posts_query_args', [ PostRecipes::class, 'sitemap_query_args' ], 10, 2 );
        add_filter( 'do_shortcode_tag', [ RecipeEmbed::class, 'mark_part' ], 10, 3 );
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

        $recipe_id = (int) ( $attributes['id'] ?? 0 );

        return self::wrap( RecipeEmbed::render( $recipe_id, (string) ( $attributes['layout'] ?? '' ), self::shows_unpublished( $recipe_id ) ) );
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
            ] + self::look( $attributes )
        );
    }

    /**
     * The Recipe Directions block, as [cooked-directions].
     *
     * @param array<string, mixed> $attributes Block attributes.
     * @return string
     */
    public static function render_recipe_directions( $attributes ) {
        $options = [];
        if ( 'right' === ( $attributes['media'] ?? '' ) ) {
            $options['media'] = 'right';
        }
        if ( ! empty( $attributes['mediaToggle'] ) ) {
            $options['media_toggle'] = 'true';
        }

        return self::render_part(
            'directions',
            'cooked-directions',
            $attributes,
            [
                'numbers'     => empty( $attributes['numbers'] ) ? 'false' : 'true',
                'show_header' => empty( $attributes['showHeading'] ) ? 'false' : 'true',
            ] + self::look( $attributes ) + $options
        );
    }

    /**
     * The style option of a block that has two looks. `style` itself is a block attribute of WordPress.
     *
     * @param array<string, mixed> $attributes Block attributes.
     * @return array<string, string>
     */
    private static function look( $attributes ) {
        return 'modern' === ( $attributes['look'] ?? '' ) ? [ 'style' => 'modern' ] : [];
    }

    /**
     * The Recipe Details block, as [cooked-info].
     *
     * @param array<string, mixed> $attributes Block attributes.
     * @return string
     */
    public static function render_recipe_details( $attributes ) {
        // Without any, the shortcode would show all of them.
        $details = array_map( 'sanitize_key', wp_parse_list( $attributes['details'] ?? [] ) );
        if ( ! $details ) {
            return '';
        }

        return self::render_part( 'details', 'cooked-info', $attributes, [ 'include' => implode( ',', $details ) ] + self::look( $attributes ) );
    }

    /**
     * The Nutrition Facts block, as [cooked-nutrition].
     *
     * @param array<string, mixed> $attributes Block attributes.
     * @return string
     */
    public static function render_recipe_nutrition( $attributes ) {
        $options = [];
        if ( 'tiles' === ( $attributes['display'] ?? 'label' ) ) {
            $options['style'] = 'tiles';
            if ( isset( $attributes['tiles'] ) ) {
                // An empty list would show the usual numbers.
                $options['show'] = $attributes['tiles'] ? implode( ',', array_map( 'sanitize_key', wp_parse_list( $attributes['tiles'] ) ) ) : 'none';
            }
            if ( ! ( $attributes['fullLabel'] ?? true ) ) {
                $options['full_label'] = 'false';
            }
        }

        return self::render_part( 'nutrition', 'cooked-nutrition', $attributes, $options );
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
     * The Recipe Buttons block, as [cooked-jump-to-recipe] and [cooked-print-recipe].
     *
     * @param array<string, mixed> $attributes Block attributes.
     * @return string
     */
    public static function render_recipe_buttons( $attributes ) {
        $recipe  = empty( $attributes['id'] ) ? [] : [ 'id' => (int) $attributes['id'] ];
        $buttons = [];
        if ( ! empty( $attributes['showJump'] ) ) {
            $buttons[] = self::run_shortcode( 'cooked-jump-to-recipe', $recipe + [ 'text' => $attributes['jumpText'] ?? '' ] );
        }
        if ( ! empty( $attributes['showPrint'] ) ) {
            $buttons[] = self::run_shortcode( 'cooked-print-recipe', $recipe + [ 'text' => $attributes['printText'] ?? '' ] );
        }

        return self::wrap( implode( ' ', array_filter( $buttons ) ) );
    }

    /**
     * The Recipe Card block, as [cooked-recipe-card].
     *
     * @param array<string, mixed> $attributes Block attributes.
     * @return string
     */
    public static function render_recipe_card( $attributes ) {
        $atts = [
            'id'    => (int) ( $attributes['id'] ?? 0 ),
            'style' => $attributes['style'] ?? '',
            'width' => $attributes['width'] ?? '',
        ];

        return self::wrap( self::run_shortcode( 'cooked-recipe-card', $atts + self::hidden_parts( $attributes, [ 'image', 'title', 'excerpt', 'author' ] ) ) );
    }

    /**
     * The Recipe List block, as [cooked-recipe-list].
     *
     * @param array<string, mixed> $attributes Block attributes.
     * @return string
     */
    public static function render_recipe_list( $attributes ) {
        $atts = [
            'recipes' => implode( ',', wp_parse_id_list( $attributes['recipes'] ?? [] ) ),
            'orderby' => $attributes['orderby'] ?? 'date',
            'show'    => max( 1, (int) ( $attributes['show'] ?? 5 ) ),
            'width'   => $attributes['width'] ?? '',
        ];

        return self::wrap( self::run_shortcode( 'cooked-recipe-list', $atts + self::hidden_parts( $attributes, [ 'image', 'author' ] ) ) );
    }

    /**
     * The Browse Recipes block, as [cooked-browse].
     *
     * @param array<string, mixed> $attributes Block attributes.
     * @return string
     */
    public static function render_browse( $attributes ) {
        $atts = [
            'category'   => (int) ( $attributes['category'] ?? 0 ),
            'show'       => max( 0, (int) ( $attributes['show'] ?? 0 ) ),
            'columns'    => (int) ( $attributes['columns'] ?? 3 ),
            'search'     => empty( $attributes['showSearch'] ) ? 'false' : 'true',
            'pagination' => empty( $attributes['showPagination'] ) ? 'false' : 'true',
        ] + self::search_options( $attributes ) + self::hidden_parts( $attributes, [ 'excerpt' ] );

        $sort = explode( '_', $attributes['sort'] ?? '' );
        if ( isset( $sort[1] ) ) {
            // The list ignores the visitor's choice when it has an order of its own.
            $atts = [
                'orderby'      => $sort[0],
                'order'        => $sort[1],
                'hide_sorting' => 'true',
            ] + $atts;
        }

        /**
         * Filters the attributes that the Browse Recipes block passes to [cooked-browse].
         *
         * @since 2.0.0
         * @param array<string, mixed> $atts       Shortcode attributes.
         * @param array<string, mixed> $attributes Block attributes.
         */
        $atts = (array) apply_filters( 'cooked_browse_block_atts', $atts, $attributes );

        return self::wrap( self::run_shortcode( 'cooked-browse', $atts ) );
    }

    /**
     * The Recipe Search block, as [cooked-search].
     *
     * @param array<string, mixed> $attributes Block attributes.
     * @return string
     */
    public static function render_search( $attributes ) {
        return self::wrap( self::run_shortcode( 'cooked-search', self::search_options( $attributes ) ) );
    }

    /**
     * The Recipe Categories block, as [cooked-categories].
     *
     * @param array<string, mixed> $attributes Block attributes.
     * @return string
     */
    public static function render_categories( $attributes ) {
        $atts = [
            'style'      => $attributes['style'] ?? 'block',
            'child_of'   => (int) ( $attributes['childOf'] ?? 0 ),
            'hide_empty' => empty( $attributes['showEmpty'] ) ? 'true' : 'false',
        ];

        return self::wrap( self::run_shortcode( 'cooked-categories', $atts ) );
    }

    /**
     * The Related Recipes block, as [cooked-related-recipes]. Without a recipe, it is for the recipe page it is on.
     *
     * @param array<string, mixed> $attributes Block attributes.
     * @return string
     */
    public static function render_related_recipes( $attributes ) {
        $recipe_id = (int) ( $attributes['id'] ?? 0 );
        if ( ! $recipe_id && 'cp_recipe' !== get_post_type() ) {
            return '';
        }

        $atts = [
            'id'          => $recipe_id,
            'include_ids' => implode( ',', wp_parse_id_list( $attributes['include'] ?? [] ) ),
            'limit'       => (int) ( $attributes['limit'] ?? 4 ),
            'columns'     => (int) ( $attributes['columns'] ?? 2 ),
        ] + self::hidden_parts( $attributes, [ 'image', 'excerpt', 'author' ] );

        if ( isset( $attributes['title'] ) ) {
            $atts['title'] = $attributes['title'];
        }
        foreach ( array_diff( array_keys( self::RELATED_TAXONOMIES ), wp_parse_list( $attributes['match'] ?? array_keys( self::RELATED_TAXONOMIES ) ) ) as $name ) {
            $atts[ 'match_' . $name ] = 'false';
        }

        return self::wrap( self::run_shortcode( 'cooked-related-recipes', $atts ) );
    }

    /**
     * The Recipe Roundup block, as [cooked-roundup].
     *
     * @param array<string, mixed> $attributes Block attributes.
     * @return string
     */
    public static function render_roundup( $attributes ) {
        if ( is_admin() ) {
            return '';
        }

        $items = [];
        foreach ( (array) ( $attributes['items'] ?? [] ) as $item ) {
            $items[] = [
                'id'   => (int) ( $item['id'] ?? 0 ),
                'note' => wpautop( wp_kses_post( (string) ( $item['note'] ?? '' ) ) ),
            ];
        }

        return self::wrap( Roundup::render( $items, [ 'numbers' => ! empty( $attributes['numbers'] ) ] + self::hidden_parts( $attributes, [ 'image', 'excerpt', 'author' ] ) ) );
    }

    /**
     * The options of the search box.
     *
     * @param array<string, mixed> $attributes Block attributes.
     * @return array<string, string>
     */
    private static function search_options( $attributes ) {
        return [
            'hide_browse'   => empty( $attributes['showFilters'] ) ? 'true' : 'false',
            'hide_sorting'  => empty( $attributes['showSorting'] ) ? 'true' : 'false',
            'inline_browse' => empty( $attributes['showFilters'] ) || empty( $attributes['inlineFilters'] ) ? 'false' : 'true',
            'compact'       => empty( $attributes['compact'] ) ? 'false' : 'true',
        ];
    }

    /**
     * The "hide" attributes of a shortcode for the parts that are switched off in its block.
     *
     * @param array<string, mixed> $attributes Block attributes.
     * @param string[]             $parts      Parts, such as "image" for showImage and hide_image.
     * @return array<string, string>
     */
    private static function hidden_parts( $attributes, $parts ) {
        $hidden = [];
        foreach ( $parts as $part ) {
            if ( empty( $attributes[ 'show' . ucfirst( $part ) ] ) ) {
                $hidden[ 'hide_' . $part ] = 'true';
            }
        }

        return $hidden;
    }

    /**
     * Runs a shortcode with attributes that can hold any text. Also used by Cooked Pro's blocks.
     *
     * @param string               $tag  Shortcode.
     * @param array<string, mixed> $atts Shortcode attributes.
     * @return string
     */
    public static function run_shortcode( $tag, $atts ) {
        global $shortcode_tags;

        return is_admin() || ! isset( $shortcode_tags[ $tag ] ) ? '' : (string) call_user_func( $shortcode_tags[ $tag ], $atts, null, $tag );
    }

    /**
     * Puts the output of a shortcode in the block's element. Also used by Cooked Pro's blocks.
     *
     * @param string $output HTML.
     * @return string
     */
    public static function wrap( $output ) {
        if ( '' === trim( $output ) ) {
            return '';
        }

        return '<div ' . get_block_wrapper_attributes() . '>' . self::encode_shortcodes( $output ) . '</div>';
    }

    /**
     * Encodes the opening brackets in HTML. WordPress runs the shortcodes in a block's output, also
     * those in the text of a recipe.
     *
     * @param string $html HTML.
     * @return string
     */
    private static function encode_shortcodes( $html ) {
        return (string) preg_replace_callback(
            '#<(script|style)\b.*?</\1>|\[#is',
            static function ( $found ) {
                return '[' === $found[0] ? '&#91;' : $found[0];
            },
            $html
        );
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
        $output    = RecipeEmbed::render_part( $recipe_id, $tag, $options, self::shows_unpublished( $recipe_id ) );
        if ( '' === trim( $output ) ) {
            return '';
        }

        $wrapper = get_block_wrapper_attributes(
            [
                'id'    => 'cooked-recipe-' . $recipe_id . '-' . $part,
                'class' => 'cooked-recipe-part',
            ]
        );

        return '<div ' . $wrapper . '>' . self::encode_shortcodes( $output ) . '</div>';
    }

    /**
     * Whether a block can show a recipe that is not published: to its writer, in the editor or in the
     * preview of a post, and a new recipe in the post it was created in.
     *
     * @param int $recipe_id Recipe ID.
     * @return bool
     */
    private static function shows_unpublished( $recipe_id ) {
        $route = $GLOBALS['wp']->query_vars['rest_route'] ?? '';

        return is_preview() || ( is_string( $route ) && false !== strpos( $route, '/wp/v2/block-renderer/' ) ) || PostRecipes::shows_draft( $recipe_id );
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

        $related = [];
        foreach ( self::RELATED_TAXONOMIES as $name => $taxonomy ) {
            $taxonomy = get_taxonomy( $taxonomy );
            if ( $taxonomy ) {
                $related[] = [
                    'value' => $name,
                    'label' => $taxonomy->label,
                ];
            }
        }

        $nutrients = [];
        foreach ( \Cooked_Measurements::nutrient_names() as $slug => $name ) {
            $nutrients[] = [
                'value' => $slug,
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
            'relatedBy'        => $related,
            'nutrients'        => $nutrients,
            'moreDetails'      => [],
            'canCreate'        => current_user_can( 'edit_cooked_recipes' ) && current_user_can( 'edit_posts' ),
            'editUrl'          => admin_url( 'post.php?action=edit&post=' ),
            'ajaxUrl'          => admin_url( 'admin-ajax.php' ),
            'bulkAddNonce'     => wp_create_nonce( 'cooked_bulk_add' ),
        ];

        /**
         * Filters the data for Cooked's block scripts.
         *
         * To add choices to the Recipe Details block, add them to "moreDetails" as [ 'value' => 'rating', 'label' => 'Rating' ].
         * The value is a name that [cooked-info] knows, see cooked_available_info_shortcode_methods.
         *
         * @since 2.0.0
         * @param array<string, mixed> $data Data, passed to the script as window.cookedBlocks.
         */
        $data = apply_filters( 'cooked_block_editor_data', $data );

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
