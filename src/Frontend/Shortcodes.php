<?php
/**
 * Cooked Shortcodes
 *
 * @package     Cooked
 * @subpackage  Shortcodes
 * @since       1.0.0
 */

namespace Cooked\Frontend;

use Cooked\Blocks\PostRecipes;
use Cooked\Recipe\StepAmounts;
use Cooked\System\TemplateLoader;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Public globals shared with Cooked Pro and theme templates.

/**
 * Shortcodes Class
 *
 * This class handles the settings creation and contains functions for retreiving those settings.
 *
 * @since 1.0.0
 */
class Shortcodes {

    /**
     * Shortcodes that show part of the current recipe.
     *
     * @var string[]
     */
    private const RECIPE_ONLY_TAGS = [
        'cooked-title',
        'cooked-gallery',
        'cooked-image',
        'cooked-info',
        'cooked-excerpt',
        'cooked-notes',
        'cooked-ingredients',
        'cooked-directions',
        'cooked-nutrition',
    ];

    /**
     * Recipes with a Cook Mode button on this page, by recipe ID.
     *
     * @var array<int, int>
     */
    private static $cook_mode_recipes = [];

    /**
     * Registers the shortcodes.
     */
    public function __construct() {
        // Allow shortcodes in widgets.
        add_filter( 'widget_text', 'do_shortcode' );

        // Site-Wide.
        add_shortcode( 'cooked-browse', [ $this, 'cooked_browse_shortcode' ] );
        add_shortcode( 'cooked-search', [ $this, 'cooked_search_shortcode' ] );
        add_shortcode( 'cooked-recipe', [ $this, 'cooked_recipe_shortcode' ] );
        add_shortcode( 'cooked-categories', [ $this, 'cooked_categories_shortcode' ] );
        add_shortcode( 'cooked-recipe-list', [ $this, 'cooked_recipe_list_shortcode' ] );
        add_shortcode( 'cooked-recipe-card', [ $this, 'cooked_recipe_card_shortcode' ] );
        add_shortcode( 'cooked-related-recipes', [ $this, 'cooked_related_recipes_shortcode' ] );
        add_shortcode( 'cooked-jump-to-recipe', [ $this, 'cooked_jump_to_recipe_shortcode' ] );
        add_shortcode( 'cooked-print-recipe', [ $this, 'cooked_print_recipe_shortcode' ] );
        add_shortcode( 'cooked-roundup', [ $this, 'cooked_roundup_shortcode' ] );
        // Only has a meaning in a roundup, which reads its items itself.
        add_shortcode( 'cooked-roundup-item', '__return_empty_string' );

        if ( shortcode_exists( 'timer' ) ) :
            add_shortcode( 'cooked-timer', [ $this, 'cooked_timer' ] );
        else :
            add_shortcode( 'cooked-timer', [ $this, 'cooked_timer' ] );
            add_shortcode( 'timer', [ $this, 'cooked_timer' ] );
        endif;

        // Recipe-Only.
        add_shortcode( 'cooked-title', [ $this, 'cooked_title_shortcode' ] );
        add_shortcode( 'cooked-gallery', [ $this, 'cooked_gallery_shortcode' ] );
        add_shortcode( 'cooked-image', [ $this, 'cooked_image_shortcode' ] );
        add_shortcode( 'cooked-info', [ $this, 'cooked_info_shortcode' ] );
        add_shortcode( 'cooked-excerpt', [ $this, 'cooked_excerpt_shortcode' ] );
        add_shortcode( 'cooked-notes', [ $this, 'cooked_notes_shortcode' ] );
        add_shortcode( 'cooked-ingredients', [ $this, 'cooked_ingredients_shortcode' ] );
        add_shortcode( 'cooked-directions', [ $this, 'cooked_directions_shortcode' ] );
        add_shortcode( 'cooked-nutrition', [ $this, 'cooked_nutrition_shortcode' ] );
        add_shortcode( 'cooked-columns', [ $this, 'cooked_columns_shortcode' ] );

        // Add preprocessing filter for shortcodes for Elementor, Divi, and other builders compatibility.
        add_filter( 'pre_do_shortcode_tag', [ $this, 'preprocess_shortcode' ], 10, 4 );

        // After page builder popups (10), before the footer scripts (20).
        add_action( 'wp_footer', [ __CLASS__, 'print_cook_mode' ], 15 );
    }

    /**
     * Loads the recipe a shortcode shows when nothing else has, and only for that shortcode.
     *
     * @since 1.0.0
     * @param mixed                                                         $output The shortcode output.
     * @param string                                                        $tag    The shortcode tag.
     * @param array<string, string>|string                                  $attr   The shortcode attributes.
     * @param array{string, string, string, string, string, string, string} $m The shortcode's regular expression match.
     * @return mixed
     */
    public function preprocess_shortcode( $output, $tag, $attr, $m ) {
        // Tags to skip.
        $skip_tags = [
            'cooked-search',
            'cooked-browse',
            'cooked-timer',
            'cooked-recipe',
            'cooked-recipe-list',
            'cooked-recipe-card',
            'cooked-related-recipes',
            'cooked-jump-to-recipe',
            'cooked-print-recipe',
            'cooked-roundup',
            'cooked-roundup-item',
            'cooked-categories',
            'cooked-cuisines',
            'cooked-cooking-methods',
            'cooked-diets',
            'cooked-tags',
        ];

        // Only process for Cooked shortcodes.
        if ( strpos( $tag, 'cooked-' ) === false || in_array( $tag, $skip_tags, true ) ) {
            return $output;
        }

        // [cooked-nutrition id="..."] loads and checks its own recipe.
        if ( 'cooked-nutrition' === $tag && ! empty( $attr['id'] ) ) {
            return $output;
        }

        global $recipe, $recipe_settings, $post;

        $post_id        = isset( $post->ID ) ? (int) $post->ID : 0;
        $is_recipe_post = $post_id && 'cp_recipe' === get_post_type( $post_id );
        $is_recipe_tag  = in_array( $tag, self::RECIPE_ONLY_TAGS, true );
        $loaded         = null;

        // A recipe that is not published only shows its own shortcodes, in a preview.
        $requested_id = $is_recipe_tag && is_array( $attr ) && isset( $attr['id'] ) ? absint( $attr['id'] ) : 0;
        $current_id   = ! empty( $recipe_settings['id'] ) ? (int) $recipe_settings['id'] : $post_id;

        if ( $requested_id && $requested_id !== $current_id ) {
            $loaded = self::published_recipe( $requested_id );
            if ( ! $loaded ) {
                return '';
            }
        } elseif ( empty( $recipe_settings ) ) {
            if ( $is_recipe_post ) {
                $loaded = self::published_recipe( $post_id );
            } elseif ( ! is_front_page() ) {
                // In a page builder, outside a recipe, the first recipe found is used as a sample.
                $loaded = current_user_can( 'edit_cooked_recipes' ) ? self::sample_recipe() : null;

                if ( ! $loaded && $is_recipe_tag ) {
                    return '';
                }
            }
        }

        // The next shortcode may be for another recipe, for example in a page builder's list.
        if ( $loaded ) {
            $previous        = [ $recipe, $recipe_settings, $post ];
            $recipe_settings = $loaded;

            try {
                return do_shortcode_tag( $m ); // phpcs:ignore Generic.PHP.ForbiddenFunctions.Found -- Runs the matched shortcode again with its recipe loaded; do_shortcode() would parse it a second time.
            } finally {
                list( $recipe, $recipe_settings, $post ) = $previous; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Puts back the post the shortcode started with.
            }
        }

        // The title stays visible, as WordPress does for protected posts.
        if ( 'cooked-title' === $tag || ! $is_recipe_tag ) {
            return $output;
        }

        $recipe_id = ! empty( $recipe_settings['id'] ) ? (int) $recipe_settings['id'] : ( $is_recipe_post ? $post_id : 0 );
        if ( ! $recipe_id || ( 'cooked-info' === $tag && self::is_recipe_card( $recipe_id ) ) ) {
            return $output;
        }

        return \Cooked_Recipes::visitor_can_view( $recipe_id ) ? $output : '';
    }

    /**
     * A published recipe's settings.
     *
     * @since 2.0.0
     * @param int $recipe_id Recipe ID.
     * @return array<string, mixed>|null
     */
    private static function published_recipe( $recipe_id ) {
        if ( 'cp_recipe' !== get_post_type( $recipe_id ) || 'publish' !== get_post_status( $recipe_id ) ) {
            return null;
        }

        return array_merge( (array) \Cooked_Recipes::get_settings( $recipe_id ), [ 'id' => $recipe_id ] );
    }

    /**
     * The first published recipe by name.
     *
     * @since 2.0.0
     * @return array<string, mixed>|null
     */
    private static function sample_recipe() {
        global $post;

        $current_post = $post;
        $sample       = \Cooked_Recipes::get(
            [
                'post_type'      => 'cp_recipe',
                'post_status'    => 'publish',
                'posts_per_page' => 1,
                'orderby'        => 'name',
                'order'          => 'ASC',
                'has_password'   => false,
            ],
            true
        );
        $post         = $current_post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The query resets it to the main query's post.

        return $sample ? $sample : null;
    }

    /**
     * Whether a recipe list is currently rendering this recipe's card.
     *
     * @since 2.0.0
     * @param int $recipe_id Recipe ID.
     * @return bool
     */
    private static function is_recipe_card( $recipe_id ) {
        global $recipe;

        // Cards use an array, the recipe page uses a post.
        return is_array( $recipe ) && isset( $recipe['id'] ) && (int) $recipe['id'] === $recipe_id;
    }

    /**
     * [cooked-search]: the recipe search box.
     *
     * @param array<int|string, mixed>|string $atts    Shortcode attributes.
     * @return string
     */
    public function cooked_search_shortcode( $atts ) {
        // Shortcode Attributes.
        $options = shortcode_atts(
            [
                'compact'       => false,
                'hide_browse'   => false,
                'hide_sorting'  => false,
                'inline_browse' => false,
            ],
            (array) $atts
        );

        return (string) \Cooked_Recipes::recipe_search_box( array_map( 'rest_sanitize_boolean', $options ) );
    }

    /**
     * [timer]: a cooking timer link.
     *
     * @param array<int|string, mixed>|string $atts    Shortcode attributes.
     * @param string|null                     $content Content between the shortcode tags.
     * @return string
     */
    public function cooked_timer( $atts, $content = null ) {
        global $cooked_timer_identifier, $recipe_settings;

        // Shortcode Attributes.
        $atts = shortcode_atts(
            [
                'seconds' => 0,
                'minutes' => 0,
                'length'  => 0, // Deprecated, left here for backwards compatibility with 2.x.
                'hours'   => 0,
                'desc'    => '',
            ],
            (array) $atts
        );

        $seconds       = floatval( $atts['seconds'] );
        $minutes_value = floatval( $atts['minutes'] );
        $minutes       = $minutes_value ? $minutes_value * 60 : floatval( $atts['length'] ) * 60;
        $hours         = floatval( $atts['hours'] ) * 60 * 60;
        $seconds       = $seconds + $minutes + $hours;

        $content = (string) $content;
        $desc    = '' !== (string) $atts['desc'] ? wp_strip_all_tags( (string) $atts['desc'] ) : wp_strip_all_tags( $content );

        if ( ! $cooked_timer_identifier ) {
            $cooked_timer_identifier = 1;
        } else {
            ++$cooked_timer_identifier;
        }

        // The counter starts again for each recipe on the page.
        $recipe_id = ! empty( $recipe_settings['id'] ) ? (int) $recipe_settings['id'] : 0;
        $timer_id  = md5( $seconds . $desc . $content ) . '_' . $recipe_id . '_' . $cooked_timer_identifier;

        wp_enqueue_script( 'cooked-timer' );

        return '<span class="cooked-timer"><a role="button" tabindex="0" aria-label="' . esc_attr( $desc ) . '" data-timer-id="' . esc_attr( $timer_id ) . '" data-seconds="' . esc_attr( $seconds ) . '" data-desc="' . esc_attr( $desc ) . '">' . wp_kses_post( $content ) . '<i class="cooked-icon cooked-icon-clock" aria-hidden="true"></i></a></span>';
    }

    /**
     * [cooked-browse]: the browsable recipe list with search.
     *
     * @param array<int|string, mixed>|string $sc_atts Shortcode attributes.
     * @return string
     */
    public function cooked_browse_shortcode( $sc_atts ) {
        global $_cooked_settings;

        if ( isset( $_cooked_settings['advanced'] ) && ! empty( $_cooked_settings['advanced'] ) && in_array( 'disable_public_recipes', $_cooked_settings['advanced'], true ) ) {
            /* translators: referring to the bottom of the Settings page. */
            return current_user_can( 'edit_cooked_settings' ) ? wpautop( sprintf( __( 'Public recipes are currently disabled. You can change this at the bottom of the %s page.', 'cooked' ), '<a href="' . trailingslashit( esc_url( admin_url() ) ) . 'admin.php?page=cooked_settings" target="_blank">' . __( 'Settings', 'cooked' ) . '</a>' ) ) : '';
        }

        if ( is_admin() ) {
			return '';
        }

        $author_query_var = sanitize_key( get_query_var( 'recipe_author', false ) );
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display-only browse author filter.
        if ( ! $author_query_var && isset( $_GET['recipe_author'] ) ) {
            $author_query_var = sanitize_key( wp_unslash( $_GET['recipe_author'] ) );
        }
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        // Shortcode Attributes.
        $atts = shortcode_atts(
            apply_filters(
                'cooked_browse_shortcode_default_attributes',
                [
					'category'      => false,
					'order'         => false,
					'orderby'       => false,
					'show'          => false,
					'search'        => 'true',
					'pagination'    => 'true',
					'columns'       => 3,
					'layout'        => false,
					'author'        => $author_query_var,
					'compact'       => false,
					'hide_browse'   => false,
					'hide_sorting'  => false,
					'exclude'       => false, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- A shortcode attribute, not a query argument.
					'inline_browse' => false,
					'hide_excerpt'  => false,
				]
            ),
            (array) $sc_atts
        );

        return (string) \Cooked_Recipes::list_view( $atts );
    }

    /**
     * [cooked-recipe-card]: a single recipe card.
     *
     * @param array<int|string, mixed>|string $atts    Shortcode attributes.
     * @return string
     */
    public function cooked_recipe_card_shortcode( $atts ) {
        if ( is_admin() ) {
			return '';
        }

        // Shortcode Attributes.
        $atts = shortcode_atts(
            [
				'id'           => false,
				'category'     => false,
				'width'        => false,
				'style'        => false,
				'hide_total'   => false,
				'hide_image'   => false,
				'hide_title'   => false,
				'hide_excerpt' => false,
				'hide_author'  => false,
			],
            (array) $atts
        );

        $recipe_id    = intval( $atts['id'] );
        $category_id  = intval( $atts['category'] );
        $width        = \Cooked_Functions::sanitize_text_field( $atts['width'] );
        $valid_styles = [ 'centered', 'modern', 'modern-centered' ];
        $style        = in_array( $atts['style'], $valid_styles, true ) ? $atts['style'] : false;
        $hide_image   = rest_sanitize_boolean( $atts['hide_image'] );
        $hide_total   = rest_sanitize_boolean( $atts['hide_total'] );
        $hide_title   = rest_sanitize_boolean( $atts['hide_title'] );
        $hide_excerpt = rest_sanitize_boolean( $atts['hide_excerpt'] );
        $hide_author  = rest_sanitize_boolean( $atts['hide_author'] );

        ob_start();

        if ( $recipe_id ) {
            echo wp_kses_post( (string) \Cooked_Recipes::card( $recipe_id, $width, $hide_image, $hide_title, $hide_excerpt, $hide_author, $style ) );
        } elseif ( $category_id ) {
            echo wp_kses_post( (string) \Cooked_Taxonomies::card( $category_id, $width, $hide_image, $hide_total, $style ) );
        }

        return (string) ob_get_clean();
    }

    /**
     * [cooked-categories]: recipe category blocks or a list.
     *
     * @param array<int|string, mixed>|string $atts    Shortcode attributes.
     * @return string
     */
    public function cooked_categories_shortcode( $atts ) {
        if ( is_admin() ) {
			return '';
        }

        // Shortcode Attributes.
        $atts = shortcode_atts(
            [
				'hide_empty' => true,
				'child_of'   => false,
				'style'      => 'block',
			],
            (array) $atts
        );

        $hide_empty   = \Cooked_Functions::sanitize_text_field( $atts['hide_empty'] );
        $child_of     = \Cooked_Functions::sanitize_text_field( $atts['child_of'] );
        $valid_styles = [ 'block', 'list' ];
        $style        = in_array( $atts['style'], $valid_styles, true ) ? $atts['style'] : 'block';
        $parents_only = $child_of ? false : true;

        ob_start();

        $categories_array = \Cooked_Settings::terms_array( 'cp_recipe_category', false, false, $hide_empty, $parents_only, $child_of );
        if ( ! empty( $categories_array ) ) {
            echo 'list' === $style ? '<div class="cooked-recipe-term-list">' : '<div class="cooked-recipe-term-grid cooked-clearfix">';
			foreach ( $categories_array as $key => $val ) {
				\Cooked_Taxonomies::single_taxonomy_block( $key, $style );
			}
            echo '</div>';
        }

        return (string) ob_get_clean();
    }

    /**
     * [cooked-recipe-list]: a compact list of recipes.
     *
     * @param array<int|string, mixed>|string $atts    Shortcode attributes.
     * @return string
     */
    public function cooked_recipe_list_shortcode( $atts ) {
        if ( is_admin() ) {
			return '';
        }

        // Shortcode Attributes.
        $atts = shortcode_atts(
            [
				'orderby'     => 'date',
				'width'       => '100%',
				'recipes'     => false,
				'show'        => 5,
				'hide_image'  => false,
				'hide_author' => false,
			],
			(array) $atts
        );

        $recipes     = \Cooked_Functions::sanitize_text_field( $atts['recipes'] );
        $orderby     = \Cooked_Functions::sanitize_text_field( $atts['orderby'] );
        $show        = \Cooked_Functions::sanitize_text_field( $atts['show'] );
        $width       = \Cooked_Functions::sanitize_text_field( $atts['width'] );
        $hide_image  = rest_sanitize_boolean( $atts['hide_image'] );
        $hide_author = rest_sanitize_boolean( $atts['hide_author'] );

        if ( $recipes ) {
            $recipes = explode( ',', (string) preg_replace( '/\s+/', '', $recipes ) );
        }

        ob_start();

        \Cooked_Recipes::recipe_list( $orderby, $show, $recipes, $width, $hide_image, $hide_author );

        return (string) ob_get_clean();
    }

    /**
     * [cooked-recipe]: embeds a full recipe.
     *
     * @param array<int|string, mixed>|string $atts    Shortcode attributes.
     * @return string
     */
    public function cooked_recipe_shortcode( $atts ) {
        if ( is_admin() ) {
			return '';
        }

        // Shortcode Attributes.
        $atts = shortcode_atts(
            [
				'id'     => false,
				'layout' => '',
			],
            (array) $atts
        );

        return RecipeEmbed::render( intval( $atts['id'] ), (string) $atts['layout'] );
    }

    /**
     * [cooked-jump-to-recipe]: a link to a recipe further down the page.
     *
     * @since 2.0.0
     * @param array<int|string, mixed>|string $atts    Shortcode attributes.
     * @return string
     */
    public function cooked_jump_to_recipe_shortcode( $atts ) {
        if ( is_admin() || is_feed() ) {
            return '';
        }

        // Shortcode Attributes.
        $atts = shortcode_atts(
            [
                'id'   => false,
                'text' => '',
            ],
            (array) $atts
        );

        // Only the part of the post that is on this page.
        $targets   = self::jump_targets( get_the_content() );
        $recipe_id = $atts['id'] ? absint( $atts['id'] ) : (int) key( $targets );
        if ( ! isset( $targets[ $recipe_id ] ) ) {
            return '';
        }

        $text = '' !== trim( (string) $atts['text'] ) ? (string) $atts['text'] : __( 'Jump to Recipe', 'cooked' );

        return '<span class="cooked-jump-to-recipe"><a href="#' . esc_attr( $targets[ $recipe_id ] ) . '"><i class="cooked-icon cooked-icon-angle-down" aria-hidden="true"></i><span class="cooked-action-label">' . esc_html( $text ) . '</span></a></span>';
    }

    /**
     * [cooked-print-recipe]: a print button for a recipe.
     *
     * Without an ID: the current recipe, otherwise the first recipe in the post.
     *
     * @since 2.0.0
     * @param array<int|string, mixed>|string $atts    Shortcode attributes.
     * @return string
     */
    public function cooked_print_recipe_shortcode( $atts ) {
        global $recipe_settings;

        if ( is_admin() ) {
            return '';
        }

        // Shortcode Attributes.
        $atts = shortcode_atts(
            [
                'id'   => false,
                'text' => '',
            ],
            (array) $atts
        );

        $current_post = get_post();
        $is_disabled  = \Cooked_Recipes::public_recipes_disabled();
        $recipe_ids   = [];
        if ( $current_post ) {
            // With public recipes disabled, only a page that embeds the full recipe can print it.
            $recipe_ids = self::only_published( $is_disabled ? \Cooked_Recipes::embedded_recipe_ids( $current_post->post_content ) : \Cooked_Recipes::shown_recipe_ids( $current_post->post_content ) );
        }

        if ( $atts['id'] ) {
            $recipe_id = absint( $atts['id'] );
        } elseif ( ! empty( $recipe_settings['id'] ) ) {
            $recipe_id = (int) $recipe_settings['id'];
        } elseif ( $current_post && 'cp_recipe' === $current_post->post_type ) {
            $recipe_id = $current_post->ID;
        } else {
            $recipe_id = (int) reset( $recipe_ids );
        }

        if ( ! $recipe_id || 'cp_recipe' !== get_post_type( $recipe_id ) || ! \Cooked_Recipes::status_is_readable( $recipe_id ) || ! \Cooked_Recipes::visitor_can_view( $recipe_id ) ) {
            return '';
        }

        if ( $is_disabled && ! in_array( $recipe_id, $recipe_ids, true ) ) {
            return '';
        }

        $text = '' !== trim( (string) $atts['text'] ) ? (string) $atts['text'] : __( 'Print', 'cooked' );

        return self::print_button( $recipe_id, $current_post ? $current_post->ID : 0, $text );
    }

    /**
     * [cooked-roundup]: a numbered list of recipe cards, from "recipes" or from [cooked-roundup-item] with a note.
     *
     * @since 2.0.0
     * @param array<int|string, mixed>|string $atts    Shortcode attributes.
     * @param string|null                     $content Shortcode content.
     * @return string
     */
    public function cooked_roundup_shortcode( $atts, $content = null ) {
        if ( is_admin() ) {
            return '';
        }

        // Shortcode Attributes.
        $atts = shortcode_atts(
            [
                'recipes'      => '',
                'numbers'      => true,
                'hide_image'   => false,
                'hide_excerpt' => false,
                'hide_author'  => false,
            ],
            (array) $atts
        );

        $items = [];
        foreach ( wp_parse_id_list( (string) $atts['recipes'] ) as $recipe_id ) {
            $items[] = [
                'id'   => $recipe_id,
                'note' => '',
            ];
        }

        // Not WordPress's own pattern: that one takes the next item for the note of an item that is not closed.
        preg_match_all( '#\[cooked-roundup-item(?![\w-])([^\]]*)\](?:((?:(?!\[cooked-roundup-item).)*?)\[/cooked-roundup-item\])?#s', (string) $content, $matches, PREG_SET_ORDER );
        foreach ( $matches as $match ) {
            $item_atts = (array) shortcode_parse_atts( $match[1] );
            // WordPress adds paragraphs before it runs shortcodes, so a note can start or end with half of one.
            $note    = (string) preg_replace( '#^(?:\s|</p>|<br\s*/?>)+|(?:\s|<p>|<br\s*/?>)+$#', '', $match[2] ?? '' );
            $items[] = [
                'id'   => absint( $item_atts['id'] ?? 0 ),
                'note' => do_shortcode( shortcode_unautop( wpautop( $note ) ) ),
            ];
        }

        unset( $atts['recipes'] );

        return Roundup::render( $items, array_map( 'rest_sanitize_boolean', $atts ) );
    }

    /**
     * The element to jump to for each recipe that content shows: the full recipe, or else its first part block.
     *
     * @param string $content Content.
     * @return array<int, string> Element IDs by recipe ID, in the order of the content.
     */
    private static function jump_targets( $content ) {
        $targets = [];
        foreach ( \Cooked_Recipes::recipes_in_content( $content ) as $found ) {
            if ( 'recipe' === $found['part'] ) {
                $targets[ $found['id'] ] = 'cooked-recipe-embed-' . $found['id'];
            } elseif ( $found['is_block'] && ! isset( $targets[ $found['id'] ] ) ) {
                $targets[ $found['id'] ] = 'cooked-recipe-' . $found['id'] . '-' . $found['part'];
            }
        }

        $published = self::only_published( array_keys( $targets ) );

        return array_filter(
            $targets,
            static function ( $recipe_id ) use ( $published ) {
                return in_array( $recipe_id, $published, true ) || PostRecipes::shows_draft( $recipe_id );
            },
            ARRAY_FILTER_USE_KEY
        );
    }

    /**
     * The IDs that are published recipes.
     *
     * @param int[] $recipe_ids Recipe IDs.
     * @return int[]
     */
    private static function only_published( $recipe_ids ) {
        return array_values(
            array_filter(
                $recipe_ids,
                static function ( $recipe_id ) {
                    return 'cp_recipe' === get_post_type( $recipe_id ) && 'publish' === get_post_status( $recipe_id );
                }
            )
        );
    }

    /**
     * [cooked-gallery]: the recipe's gallery (Cooked or a gallery plugin).
     *
     * @param array<int|string, mixed>|string $atts    Shortcode attributes.
     * @return string
     */
    public function cooked_gallery_shortcode( $atts ) {
        global $recipe_settings;

        $gallery_options = [];
        if ( isset( $recipe_settings['gallery'] ) && isset( $recipe_settings['gallery']['type'] ) && 'cooked' === $recipe_settings['gallery']['type'] ) {
            $gallery_options = self::gallery_options( $recipe_settings['gallery'], is_array( $atts ) ? $atts : [] );
        }

        if ( isset( $recipe_settings['gallery'] ) && isset( $recipe_settings['gallery']['type'] ) ) :

            switch ( $recipe_settings['gallery']['type'] ) :

                case 'cooked':
                    if ( ( isset( $recipe_settings['gallery']['items'] ) && ! empty( $recipe_settings['gallery']['items'] ) ) || ( isset( $recipe_settings['gallery']['video_url'] ) && $recipe_settings['gallery']['video_url'] ) ) :
                        return self::cooked_gallery_html( $recipe_settings, $gallery_options );
                    endif;

                    break;

                case 'envira':
                    if ( empty( $recipe_settings['gallery']['envira'] ) || ! shortcode_exists( 'envira-gallery' ) ) :
                        return '';
                    endif;
                    return '<div class="cooked-recipe-gallery-envira">' . do_shortcode( '[envira-gallery id="' . intval( $recipe_settings['gallery']['envira'] ) . '"]' ) . '</div>';

                case 'soliloquy':
                    if ( empty( $recipe_settings['gallery']['soliloquy'] ) || ! shortcode_exists( 'soliloquy' ) ) :
                        return '';
                    endif;
                    return '<div class="cooked-recipe-gallery-soliloquy">' . do_shortcode( '[soliloquy id="' . intval( $recipe_settings['gallery']['soliloquy'] ) . '"]' ) . '</div>';

                case 'revslider':
                    if ( empty( $recipe_settings['gallery']['revslider'] ) ) :
                        return '';
                    endif;
                    // A bracket or quote would end the shortcode early.
                    if ( preg_match( '/[\[\]"\'<>&]/', (string) $recipe_settings['gallery']['revslider'] ) ) :
                        return '';
                    endif;
                    $revslider_alias = esc_attr( $recipe_settings['gallery']['revslider'] );
                    if ( shortcode_exists( 'sr7' ) ) :
                        $revslider_shortcode = '[sr7 alias="' . $revslider_alias . '"]';
                    elseif ( shortcode_exists( 'rev_slider' ) ) :
                        $revslider_shortcode = '[rev_slider alias="' . $revslider_alias . '"]';
                    else :
                        return '';
                    endif;
                    return '<div class="cooked-recipe-gallery-revslider">' . do_shortcode( $revslider_shortcode ) . '</div>';

            endswitch;

        endif;

        return '';
    }

    /**
     * The Cooked gallery's options: the cooked_recipe_gallery_options defaults, then the
     * recipe's own style from the Gallery tab, then the shortcode's attributes.
     *
     * @since 2.0.0
     * @param array<string, mixed>     $gallery The recipe's gallery settings.
     * @param array<int|string, mixed> $atts    Shortcode attributes.
     * @return array<string, string>
     */
    private static function gallery_options( $gallery, $atts ) {
        $gallery_options = apply_filters(
            'cooked_recipe_gallery_options',
            [
                'data-fit'              => 'cover',
                'data-nav'              => 'dots',
                'data-width'            => '100%',
                'data-loop'             => 'true',
                'data-allowfullscreen'  => 'true',
                'data-ratio'            => '800/600',
                'data-thumbmargin'      => '10',
                'data-thumbborderwidth' => '5', // No longer used (the current thumbnail has a thin ring); kept for filters that set it.
                'data-swipe'            => 'true',
                'data-thumbheight'      => '75',
                'data-thumbwidth'       => '75',
            ]
        );

        // The recipe's style (Gallery tab). Unset values keep the defaults above.
        $styles = [
            'dots'   => 'dots',
            'thumbs' => 'thumbs',
            'none'   => 'false',
        ];
        if ( isset( $gallery['style'] ) && is_string( $gallery['style'] ) && isset( $styles[ $gallery['style'] ] ) ) {
            $gallery_options['data-nav'] = $styles[ $gallery['style'] ];
        }
        if ( isset( $gallery['loop'] ) && in_array( (string) $gallery['loop'], [ '0', '1' ], true ) ) {
            $gallery_options['data-loop'] = '1' === (string) $gallery['loop'] ? 'true' : 'false';
        }
        // data-autoplay is the interval in milliseconds (cooked-gallery.js); 0 is off.
        if ( isset( $gallery['autoplay'] ) && in_array( (string) $gallery['autoplay'], [ '0', '1' ], true ) ) {
            $gallery_options['data-autoplay'] = '1' === (string) $gallery['autoplay'] ? '5000' : '0';
        }
        if ( isset( $gallery['ratio'] ) && in_array( $gallery['ratio'], array_keys( self::gallery_ratios() ), true ) ) {
            $gallery_options['data-ratio'] = $gallery['ratio'];
        }
        if ( isset( $gallery['fit'] ) && in_array( $gallery['fit'], [ 'cover', 'contain' ], true ) ) {
            $gallery_options['data-fit'] = $gallery['fit'];
        }

        // Shortcode attributes win.
        $switches         = [
            'data-loop'            => [ 'false', 'true' ],
            'data-allowfullscreen' => [ 'false', 'true' ],
            'data-swipe'           => [ 'false', 'true' ],
            'data-autoplay'        => [ '0', '5000' ],
        ];
        $gallery_options += [ 'data-autoplay' => '0' ];
        foreach ( $gallery_options as $opt_name => $opt_value ) {
            $att = $atts[ str_replace( 'data-', '', $opt_name ) ] ?? '';
            if ( isset( $switches[ $opt_name ] ) ) {
                $word = strtolower( trim( (string) $att ) );
                if ( in_array( $word, [ '0', 'false', 'no', 'off' ], true ) ) {
                    $att = $switches[ $opt_name ][0];
                } elseif ( in_array( $word, [ '1', 'true', 'yes', 'on' ], true ) ) {
                    $att = $switches[ $opt_name ][1];
                }
                if ( '' !== $att ) {
                    $gallery_options[ $opt_name ] = $att;
                }
            } elseif ( $att ) {
                $gallery_options[ $opt_name ] = $att;
            }
        }

        return $gallery_options;
    }

    /**
     * The recipe's gallery style for the Gallery tab's fields, with defaults for unset or invalid
     * values (the same values gallery_options() accepts).
     *
     * @since 2.0.0
     * @param array<string, mixed> $gallery The recipe's gallery settings.
     * @return array{style: string, ratio: string, fit: string, loop: bool, autoplay: bool}
     */
    public static function gallery_style_values( $gallery ) {
        $gallery = is_array( $gallery ) ? $gallery : [];
        return [
            'style'    => isset( $gallery['style'] ) && in_array( $gallery['style'], [ 'dots', 'thumbs', 'none' ], true ) ? $gallery['style'] : 'dots',
            'ratio'    => isset( $gallery['ratio'] ) && is_string( $gallery['ratio'] ) && array_key_exists( $gallery['ratio'], self::gallery_ratios() ) ? $gallery['ratio'] : '4/3',
            'fit'      => isset( $gallery['fit'] ) && 'contain' === $gallery['fit'] ? 'contain' : 'cover',
            'loop'     => ! isset( $gallery['loop'] ) || '0' !== (string) $gallery['loop'],
            'autoplay' => isset( $gallery['autoplay'] ) && '1' === (string) $gallery['autoplay'],
        ];
    }

    /**
     * Gallery shapes offered on the Gallery tab, ratio => label.
     *
     * @since 2.0.0
     * @return array<string, string>
     */
    public static function gallery_ratios() {
        return [
            '4/3'  => __( 'Standard (4:3)', 'cooked' ),
            '3/2'  => __( 'Photo (3:2)', 'cooked' ),
            '16/9' => __( 'Wide (16:9)', 'cooked' ),
            '1/1'  => __( 'Square (1:1)', 'cooked' ),
        ];
    }

    /**
     * The Cooked gallery for given gallery settings, as the recipe would show it: for the
     * Gallery tab's preview.
     *
     * @since 2.0.0
     * @param array<string, mixed> $gallery Gallery settings (items, video_url and the style).
     * @param string               $title   Caption for a video slide.
     * @return string
     */
    public static function gallery_preview_html( $gallery, $title = '' ) {
        $gallery['type'] = 'cooked';
        return self::cooked_gallery_html(
            [
                'gallery' => $gallery,
                'title'   => $title,
            ],
            self::gallery_options( $gallery, [] )
        );
    }

    /**
     * Render the built-in recipe gallery: a slider with dots or thumbnails, and PhotoSwipe
     * to view images fullscreen.
     *
     * $options are the cooked_recipe_gallery_options (data-fit, data-nav, data-width,
     * data-ratio, data-loop, data-allowfullscreen, data-swipe, data-autoplay and the
     * data-thumb* sizes), already merged with the shortcode attributes. Shortcode
     * attributes come from post authors, so every option is validated here.
     *
     * @since 2.0.0
     * @param array<string, mixed>  $recipe_settings The recipe settings.
     * @param array<string, string> $options         Gallery options.
     * @return string
     */
    private static function cooked_gallery_html( $recipe_settings, $options ) {
        $option = function ( $key, $fallback ) use ( $options ) {
            return isset( $options[ 'data-' . $key ] ) ? strtolower( trim( (string) $options[ 'data-' . $key ] ) ) : $fallback;
        };

        $nav = $option( 'nav', 'dots' );
        $nav = in_array( $nav, [ 'dots', 'thumbs' ], true ) ? $nav : 'false';

        $fit = str_replace( 'scaledown', 'scale-down', $option( 'fit', 'cover' ) );
        $fit = in_array( $fit, [ 'cover', 'contain', 'scale-down', 'none' ], true ) ? $fit : 'cover';

        $ratio = $option( 'ratio', '800/600' );
        if ( preg_match( '#^(\d+(?:\.\d+)?)\s*[/:]\s*(\d+(?:\.\d+)?)$#', $ratio, $r ) && (float) $r[2] > 0 ) {
            $ratio = $r[1] . ' / ' . $r[2];
        } elseif ( is_numeric( $ratio ) && (float) $ratio > 0 ) {
            $ratio = (float) $ratio . ' / 1';
        } else {
            $ratio = '4 / 3';
        }

        $width = $option( 'width', '100%' );
        $width = preg_match( '#^\d+(?:\.\d+)?(px|%)?$#', $width, $w ) ? ( empty( $w[1] ) ? $width . 'px' : $width ) : '100%';

        $loop            = 'false' !== $option( 'loop', 'true' );
        $allowfullscreen = 'false' !== $option( 'allowfullscreen', 'true' );
        $swipe           = 'false' !== $option( 'swipe', 'true' );
        $autoplay        = $option( 'autoplay', 'false' );
        $autoplay        = ( 'true' === $autoplay ? 5000 : ( ctype_digit( $autoplay ) ? (int) $autoplay : 0 ) );

        $styles = [
            '--cooked-gallery-ratio:' . $ratio,
            '--cooked-gallery-fit:' . $fit,
            '--cooked-gallery-thumb-width:' . absint( $option( 'thumbwidth', '75' ) ) . 'px',
            '--cooked-gallery-thumb-height:' . absint( $option( 'thumbheight', '75' ) ) . 'px',
            '--cooked-gallery-thumb-margin:' . absint( $option( 'thumbmargin', '10' ) ) . 'px',
        ];
        // Only a width the shortcode asks for: an inline max-width: 100% would override the
        // theme's content width (block themes) and stretch the gallery across the page.
        if ( '100%' !== $width ) {
            array_unshift( $styles, 'max-width:' . $width );
        }

        $slides = [];

        $video_embed = ! empty( $recipe_settings['gallery']['video_url'] ) ? self::gallery_video_embed_url( $recipe_settings['gallery']['video_url'] ) : false;
        $video_slide = false;
        if ( $video_embed ) {
            $title       = isset( $recipe_settings['title'] ) ? $recipe_settings['title'] : '';
            $video_slide = [
                'type'    => 'video',
                'embed'   => $video_embed,
                'url'     => $recipe_settings['gallery']['video_url'],
                'caption' => $title,
            ];
        }

        if ( $video_slide && ! apply_filters( 'cooked_gallery_video_last_option', false ) ) {
            $slides[] = $video_slide;
        }

        $gallery_items = ! empty( $recipe_settings['gallery']['items'] ) ? apply_filters( 'cooked_gallery_items_output', $recipe_settings['gallery']['items'] ) : [];
        foreach ( (array) $gallery_items as $item ) {
            if ( ! \Cooked_Functions::attachment_is_image( $item ) ) {
                continue;
            }
            $full = wp_get_attachment_image_src( $item, 'full' );
            $full = is_array( $full ) ? $full : [ wp_get_attachment_url( $item ), 0, 0 ];
            if ( empty( $full[0] ) ) {
                continue;
            }
            // WordPress does not know the size of an SVG, and the full-screen view needs one.
            if ( empty( $full[1] ) || empty( $full[2] ) ) {
                $full[1] = 1600;
                $full[2] = 1200;
            }
            $slides[] = [
                'type'    => 'image',
                'id'      => (int) $item,
                'full'    => $full,
                'caption' => get_the_title( $item ),
            ];
        }

        if ( $video_slide && apply_filters( 'cooked_gallery_video_last_option', false ) ) {
            $slides[] = $video_slide;
        }

        if ( empty( $slides ) ) {
            return '';
        }

        $count = count( $slides );
        $html  = '<div class="cooked-gallery" role="region" aria-roledescription="' . esc_attr__( 'carousel', 'cooked' ) . '" aria-label="' . esc_attr__( 'Recipe gallery', 'cooked' ) . '"';
        $html .= ' data-nav="' . esc_attr( $nav ) . '" data-loop="' . ( $loop ? 'true' : 'false' ) . '" data-allowfullscreen="' . ( $allowfullscreen ? 'true' : 'false' ) . '"';
        $html .= ' data-swipe="' . ( $swipe ? 'true' : 'false' ) . '" data-autoplay="' . esc_attr( (string) $autoplay ) . '" style="' . esc_attr( implode( ';', $styles ) ) . '">';
        $html .= '<div class="cooked-gallery-stage">';
        $html .= '<div class="cooked-gallery-track">';

        foreach ( $slides as $index => $slide ) {
            /* translators: 1: slide number, 2: number of slides. */
            $label = sprintf( __( '%1$d of %2$d', 'cooked' ), $index + 1, $count );
            $html .= '<figure class="cooked-gallery-slide cooked-gallery-slide-' . esc_attr( $slide['type'] ) . '" role="group" aria-roledescription="' . esc_attr__( 'slide', 'cooked' ) . '" aria-label="' . esc_attr( $label ) . '"';

            if ( 'video' === $slide['type'] ) {
                $html .= ' data-video-embed="' . esc_url( $slide['embed'] ) . '">';
                $html .= '<button type="button" class="cooked-gallery-play has-background has-text-color" aria-label="' . esc_attr__( 'Play video', 'cooked' ) . '"><span class="cooked-gallery-play-icon" aria-hidden="true"></span></button>';
                $html .= '<noscript><a href="' . esc_url( $slide['url'] ) . '">' . esc_html__( 'Watch the video', 'cooked' ) . '</a></noscript>';
            } else {
                $html .= '>';
                $html .= '<a class="cooked-gallery-image" href="' . esc_url( $slide['full'][0] ) . '" data-pswp-width="' . absint( $slide['full'][1] ) . '" data-pswp-height="' . absint( $slide['full'][2] ) . '" data-caption="' . esc_attr( $slide['caption'] ) . '">';
                $html .= \Cooked_Functions::attachment_image(
                    $slide['id'],
                    [ 900, 900 ],
                    [
						'alt'     => $slide['caption'],
						'loading' => 0 === $index ? 'eager' : 'lazy',
					]
                );
                $html .= '</a>';
            }

            if ( '' !== (string) $slide['caption'] ) {
                $html .= '<figcaption class="cooked-gallery-caption">' . esc_html( $slide['caption'] ) . '</figcaption>';
            }

            $html .= '</figure>';
        }

        $html .= '</div>';

        if ( $count > 1 ) {
            $html .= '<button type="button" class="cooked-gallery-arrow cooked-gallery-prev has-background has-text-color" aria-label="' . esc_attr__( 'Previous slide', 'cooked' ) . '"><i class="cooked-icon cooked-icon-angle-left" aria-hidden="true"></i></button>';
            $html .= '<button type="button" class="cooked-gallery-arrow cooked-gallery-next has-background has-text-color" aria-label="' . esc_attr__( 'Next slide', 'cooked' ) . '"><i class="cooked-icon cooked-icon-angle-right" aria-hidden="true"></i></button>';
        }

        $html .= '</div>';

        if ( $count > 1 && 'false' !== $nav ) {
            $html .= '<div class="cooked-gallery-nav cooked-gallery-nav-' . esc_attr( $nav ) . '">';
            foreach ( $slides as $index => $slide ) {
                /* translators: %d: slide number. */
                $html .= '<button type="button" class="cooked-gallery-nav-item has-background has-text-color" data-slide="' . (int) $index . '" aria-label="' . esc_attr( sprintf( __( 'Go to slide %d', 'cooked' ), $index + 1 ) ) . '">';
                if ( 'thumbs' === $nav ) {
                    $html .= 'image' === $slide['type'] ? \Cooked_Functions::attachment_image(
                        $slide['id'],
                        'thumbnail',
                        [
							'alt'     => '',
							'loading' => 'lazy',
						]
                    ) : '<span class="cooked-gallery-play-icon" aria-hidden="true"></span>';
                }
                $html .= '</button>';
            }
            $html .= '</div>';
        }

        $html .= '</div>';

        wp_enqueue_style( 'cooked-photoswipe' );
        wp_enqueue_script( 'cooked-gallery' );

        return $html;
    }

    /**
     * Turn a YouTube or Vimeo URL into its embed URL. The player is only loaded when the
     * visitor presses play.
     *
     * @since 2.0.0
     * @param string $url Video URL.
     * @return string|false Embed URL, or false for an unsupported URL.
     */
    public static function gallery_video_embed_url( $url ) {
        $parts = wp_parse_url( trim( (string) $url ) );
        if ( empty( $parts['host'] ) ) {
            return false;
        }

        $host = strtolower( (string) preg_replace( '#^(www\.|m\.)#i', '', $parts['host'] ) );
        $path = isset( $parts['path'] ) ? $parts['path'] : '';
        $id   = '';

        if ( 'youtu.be' === $host ) {
            $id = trim( $path, '/' );
        } elseif ( in_array( $host, [ 'youtube.com', 'youtube-nocookie.com' ], true ) ) {
            if ( preg_match( '#^/(?:shorts|embed|live|v)/([^/?]+)#', $path, $m ) ) {
                $id = $m[1];
            } elseif ( ! empty( $parts['query'] ) ) {
                parse_str( $parts['query'], $query );
                $id = isset( $query['v'] ) && is_string( $query['v'] ) ? $query['v'] : '';
            }
        } elseif ( in_array( $host, [ 'vimeo.com', 'player.vimeo.com' ], true ) ) {
            if ( preg_match( '#/(\d+)(?:/|$)#', $path, $m ) ) {
                return 'https://player.vimeo.com/video/' . $m[1];
            }
            return false;
        } else {
            return false;
        }

        return preg_match( '#^[A-Za-z0-9_-]{6,20}$#', $id ) ? 'https://www.youtube-nocookie.com/embed/' . $id : false;
    }

    /**
     * [cooked-info]: the recipe info bar (author, times, servings, ...).
     *
     * `style` is `classic` (the look before 2.0.0, the default) or `modern`.
     *
     * @param array<int|string, mixed>|string $atts    Shortcode attributes.
     * @return string
     */
    public function cooked_info_shortcode( $atts ) {
        global $recipe, $recipe_settings, $_cooked_settings;

        if ( ! isset( $recipe_settings['id'] ) && isset( $recipe->ID ) ) :
            $recipe_settings['id'] = $recipe->ID;
        elseif ( ! isset( $recipe_settings['id'] ) ) :
            global $post;
            $recipe_settings['id'] = $post->ID;
        endif;

        // Shortcode Attributes.
        $atts = shortcode_atts(
            [
				'left'    => false,
				'right'   => false,
				'include' => false,
				'exclude' => false, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- A shortcode attribute, not a query argument.
				'style'   => 'classic',
			],
            (array) $atts
        );

        $style   = 'modern' === $atts['style'] ? 'modern' : 'classic';
        $left    = $atts['left'] ? array_map( 'trim', explode( ',', \Cooked_Functions::sanitize_text_field( $atts['left'] ) ) ) : false;
        $right   = $atts['right'] ? array_map( 'trim', explode( ',', \Cooked_Functions::sanitize_text_field( $atts['right'] ) ) ) : false;
        $include = $atts['include'] ? array_map( 'trim', explode( ',', \Cooked_Functions::sanitize_text_field( $atts['include'] ) ) ) : false;
        $exclude = $atts['exclude'] ? array_map( 'trim', explode( ',', \Cooked_Functions::sanitize_text_field( $atts['exclude'] ) ) ) : false;

        $default_info_array = apply_filters(
            'cooked_default_info_array',
            [
				'author'     => __( 'Author', 'cooked' ),
				'difficulty' => __( 'Difficulty', 'cooked' ),
				'servings'   => __( 'Yields', 'cooked' ),
				'prep_time'  => __( 'Prep Time', 'cooked' ),
				'rest_time'  => __( 'Rest Time', 'cooked' ),
				'cook_time'  => __( 'Cook Time', 'cooked' ),
				'total_time' => __( 'Total Time', 'cooked' ),
				'taxonomies' => ! empty( $_cooked_settings['recipe_taxonomies'] ) ? $_cooked_settings['recipe_taxonomies'] : [],
			]
        );

        if ( $left ) :
            // Left Content.
            foreach ( $left as $val ) :
                $info_array['left'][ $val ] = isset( $default_info_array[ $val ] ) ? $default_info_array[ $val ] : '';
            endforeach;
            if ( $right ) :
                // Right Content.
                foreach ( $right as $val ) :
                    $info_array['right'][ $val ] = isset( $default_info_array[ $val ] ) ? $default_info_array[ $val ] : '';
                endforeach;
            endif;
        elseif ( $right ) :
            // Right Content.
            foreach ( $right as $val ) :
                $info_array['right'][ $val ] = isset( $default_info_array[ $val ] ) ? $default_info_array[ $val ] : '';
            endforeach;
        elseif ( $include ) :
            // Include Content (left).
            foreach ( $include as $val ) :
                $info_array[ $val ] = isset( $default_info_array[ $val ] ) ? $default_info_array[ $val ] : '';
            endforeach;
        elseif ( $exclude ) :
            // Exclude Content (left).
            $info_array = $default_info_array;
            foreach ( $exclude as $val ) :
                unset( $info_array[ $val ] );
            endforeach;
        else :
            $info_array = $default_info_array;
        endif;

        ob_start();

        if ( ! empty( $info_array ) ) :

            $available_methods = apply_filters(
                'cooked_available_info_shortcode_methods',
                [
					'cooked_info_author'          => 'Cooked_Recipes',
					'cooked_info_difficulty'      => 'Cooked_Recipes',
					'cooked_info_servings'        => 'Cooked_Recipes',
					'cooked_info_servings_toggle' => 'Cooked_Recipes',
					'cooked_info_units'           => 'Cooked_Recipes',
					'cooked_info_units_dropdown'  => 'Cooked_Recipes',
					'cooked_info_print'           => 'Cooked_Recipes',
					'cooked_info_cook_mode'       => 'Cooked_Recipes',
					'cooked_info_fullscreen'      => 'Cooked_Recipes',
					'cooked_info_prep_time'       => 'Cooked_Recipes',
					'cooked_info_rest_time'       => 'Cooked_Recipes',
					'cooked_info_cook_time'       => 'Cooked_Recipes',
					'cooked_info_total_time'      => 'Cooked_Recipes',
					'cooked_info_taxonomies'      => 'Cooked_Recipes',
				]
            );

            if ( isset( $info_array['left'] ) && ! empty( $info_array['left'] ) ) :
                echo '<section class="cooked-left">';
				foreach ( $info_array['left'] as $name => $val ) :
					$function = 'cooked_info_' . $name;
					if ( array_key_exists( $function, $available_methods ) ) :
						$class = ( 'Cooked_Recipes' === $available_methods[ $function ] ? $this : $available_methods[ $function ] );
						if ( method_exists( $class, $function ) ) :
							$class::$function( $recipe_settings, $style );
                            endif;
                        endif;
                    endforeach;
                echo '</section>';

                if ( isset( $info_array['right'] ) && ! empty( $info_array['right'] ) ) :
                    echo '<section class="cooked-right">';
					foreach ( $info_array['right'] as $name => $val ) :
						$function = 'cooked_info_' . $name;
						if ( array_key_exists( $function, $available_methods ) ) :
							$class = ( 'Cooked_Recipes' === $available_methods[ $function ] ? $this : $available_methods[ $function ] );
							if ( method_exists( $class, $function ) ) :
								$class::$function( $recipe_settings, $style );
                                endif;
                            endif;
                        endforeach;
                    echo '</section>';
                endif;

            elseif ( isset( $info_array['right'] ) && ! empty( $info_array['right'] ) ) :

                echo '<section class="cooked-right">';
				foreach ( $info_array['right'] as $name => $val ) :
					$function = 'cooked_info_' . $name;
					if ( array_key_exists( $function, $available_methods ) ) :
						$class = ( 'Cooked_Recipes' === $available_methods[ $function ] ? $this : $available_methods[ $function ] );
						if ( method_exists( $class, $function ) ) :
							$class::$function( $recipe_settings, $style );
                            endif;
                        endif;
                    endforeach;
                echo '</section>';

            else :

                foreach ( $info_array as $name => $val ) :
                    $function = 'cooked_info_' . $name;
                    if ( array_key_exists( $function, $available_methods ) ) :
                        $class = ( 'Cooked_Recipes' === $available_methods[ $function ] ? $this : $available_methods[ $function ] );
                        if ( method_exists( $class, $function ) ) :
                            $class::$function( $recipe_settings, $style );
                        endif;
                    endif;
                endforeach;

            endif;

        endif;

        $cooked_info_html = ob_get_clean();

        if ( $cooked_info_html ) :
            // Allow the servings switcher's <select> for this one call only; left in place it
            // would loosen every later KSES call.
            add_filter( 'wp_kses_allowed_html', [ $this, 'cooked_kses_servings_switcher' ] );
            $cooked_info_html = '<div class="cooked-recipe-info' . ( 'modern' === $style ? ' cooked-recipe-info-modern' : '' ) . ' cooked-clearfix">' . wp_kses_post( $cooked_info_html ) . '</div>';
            remove_filter( 'wp_kses_allowed_html', [ $this, 'cooked_kses_servings_switcher' ] );
            $cooked_info_html = apply_filters( 'cooked_info_shortcode_output', $cooked_info_html, $recipe_settings );
            return $cooked_info_html;
        endif;

        return '';
    }

    /**
     * Allows the servings switcher's <select> through KSES.
     *
     * @param array<string, mixed> $tags Allowed tags and attributes.
     * @return array<string, mixed>
     */
    public function cooked_kses_servings_switcher( $tags ) {
        $tags['select'] = [
            'name'       => true,
            'id'         => true,
            'class'      => true,
            'aria-label' => true,
        ];
        $tags['option'] = [
            'value'    => true,
            'selected' => true,
        ];
        $tags['input']  = [
            'type'       => true,
            'id'         => true,
            'name'       => true,
            'class'      => true,
            'value'      => true,
            'min'        => true,
            'step'       => true,
            'inputmode'  => true,
            'checked'    => true,
            'aria-label' => true,
        ];
        return $tags;
    }

    /**
     * Outputs the recipe author for [cooked-info].
     *
     * @return void
     */
    public static function cooked_info_author() {
        global $recipe_settings, $_cooked_settings;

        if ( in_array( 'author', $_cooked_settings['recipe_info_display_options'], true ) ) {
            $browse_page_id  = \Cooked_Multilingual::get_browse_page_id();
            $front_page_id   = get_option( 'page_on_front' );
            $browse_page_url = $browse_page_id ? get_permalink( $browse_page_id ) : false;
            $author          = ! empty( $recipe_settings['author'] ) ? $recipe_settings['author'] : false;

            if ( ! empty( $author['id'] ) && ! empty( $browse_page_id ) ) {
                // Generate author slug from user_nicename, fallback to user ID if nicename is empty.
                if ( ! empty( $author['user_nicename'] ) ) {
                    $author_slug = rawurlencode( sanitize_title( $author['user_nicename'] ) );
                } else {
                    // Fallback to user ID if user_nicename is empty or missing.
                    $author_slug = $author['id'];
                }

                $permalink = (int) $front_page_id !== (int) $browse_page_id && get_option( 'permalink_structure' ) ?
                                esc_url( \Cooked_Multilingual::add_url_path( (string) $browse_page_url, $_cooked_settings['recipe_author_permalink'] . '/' . trailingslashit( $author_slug ) ) ) :
                                esc_url( trailingslashit( get_home_url() ) . 'index.php?page_id=' . $browse_page_id . '&recipe_author=' . $author['id'] );

                $permalink = apply_filters( 'cooked_author_permalink', $permalink, $author['id'], $author_slug );
            } else {
                $permalink = false;
            }

            $author_links = isset( $_cooked_settings['disable_author_links'][0] ) && 'disabled' === $_cooked_settings['disable_author_links'][0] ? false : true;
            $clickable    = ( isset( $_cooked_settings['advanced'] ) && ! empty( $_cooked_settings['advanced'] ) && in_array( 'disable_public_recipes', $_cooked_settings['advanced'], true ) ) || ! $author_links ? false : true;
            $hide_avatars = isset( $_cooked_settings['hide_author_avatars'][0] ) && 'hidden' === $_cooked_settings['hide_author_avatars'][0] ? true : false;

            echo '<span class="cooked-author' . ( $hide_avatars ? ' cooked-no-avatar' : '' ) . '">';
                echo ! $hide_avatars ? '<span class="cooked-author-avatar">' . ( ! empty( $author ) ? wp_kses_post( $author['profile_photo'] ) : '' ) . '</span>' : '';
                echo '<strong class="cooked-meta-title">' . esc_html__( 'Author', 'cooked' ) . '</strong>' . ( $clickable && $permalink ? '<a href="' . esc_url( $permalink ) . '">' : '' ) . ( ! empty( $author ) ? esc_html( $author['name'] ) : '' ) . ( $clickable && $permalink ? '</a>' : '' );
            echo '</span>';

            wp_reset_postdata();
        }
    }

    /**
     * Outputs the difficulty level for [cooked-info].
     *
     * @param array<string, mixed> $recipe Recipe settings.
     * @return void
     */
    public static function cooked_info_difficulty( $recipe ) {
        global $_cooked_settings;

        if ( in_array( 'difficulty_level', $_cooked_settings['recipe_info_display_options'], true ) && isset( $recipe['difficulty_level'] ) && $recipe['difficulty_level'] ) {
            $dl_html = '<span class="cooked-difficulty-level"><strong class="cooked-meta-title">' . esc_html__( 'Difficulty', 'cooked' ) . '</strong>' . \Cooked_Recipes::difficulty_level( $recipe['difficulty_level'] ) . '</span>';
            echo wp_kses_post( apply_filters( 'cooked_show_difficulty_level', $dl_html, $recipe['difficulty_level'] ) );
        }
    }

    /**
     * Outputs the servings switcher for [cooked-info].
     *
     * @param array<string, mixed> $recipe Recipe settings.
     * @param string               $style  `classic` or `modern`.
     * @return void
     */
    public static function cooked_info_servings( $recipe, $style = 'classic' ) {
        global $_cooked_settings;

        if ( in_array( 'servings', $_cooked_settings['recipe_info_display_options'], true ) ) {
            $servings = \Cooked_Measurements::servings_number( $recipe['nutrition']['servings'] ?? 1 );
            \Cooked_Recipes::serving_size_switcher( $servings, $style );
        }
    }

    /**
     * Outputs the servings multiplier toggle for [cooked-info].
     *
     * @since 2.0.0
     * @param array<string, mixed> $recipe Recipe settings.
     * @return void
     */
    public static function cooked_info_servings_toggle( $recipe ) {
        global $_cooked_settings;

        if ( in_array( 'servings', $_cooked_settings['recipe_info_display_options'], true ) ) {
            $servings = \Cooked_Measurements::servings_number( $recipe['nutrition']['servings'] ?? 1 );
            \Cooked_Recipes::servings_toggle( $servings );
        }
    }

    /**
     * Outputs the measurement system toggle for [cooked-info].
     *
     * @since 2.0.0
     * @return void
     */
    public static function cooked_info_units() {
        \Cooked_Recipes::measurement_system_switcher( 'toggle' );
    }

    /**
     * Outputs the measurement system dropdown for [cooked-info].
     *
     * @since 2.0.0
     * @return void
     */
    public static function cooked_info_units_dropdown() {
        \Cooked_Recipes::measurement_system_switcher();
    }

    /**
     * Outputs the print button for [cooked-info].
     *
     * @return void
     */
    public static function cooked_info_print() {
        global $recipe_settings;

        $recipe_id = isset( $recipe_settings['id'] ) ? absint( $recipe_settings['id'] ) : 0;
        if ( ! $recipe_id ) {
            return;
        }

        echo wp_kses_post( self::print_button( $recipe_id, get_queried_object_id(), __( 'Print', 'cooked' ) ) );
    }

    /**
     * A print button, or an empty string when there is no page to print from.
     *
     * @param int    $recipe_id Recipe ID.
     * @param int    $page_id   The page that embeds the recipe.
     * @param string $text      Button text.
     * @return string
     */
    private static function print_button( $recipe_id, $page_id, $text ) {
        if ( is_feed() ) {
            return '';
        }

        // A draft that only its post shows has no print page for visitors.
        if ( ! \Cooked_Recipes::status_is_readable( $recipe_id ) ) {
            return '';
        }

        $servings   = (float) esc_html( get_query_var( 'servings', false ) );
        $query_args = [
            'servings' => ! empty( $servings ) ? $servings : false,
        ];

        $measurement_system = get_query_var( 'measurement_system', '' );
        if ( 'metric' === $measurement_system || 'imperial' === $measurement_system ) {
            $query_args['measurement_system'] = $measurement_system;
        }

        // With public recipes disabled, the recipe prints from the page that embeds it.
        if ( \Cooked_Recipes::public_recipes_disabled() ) {
            $base_url = $page_id ? get_permalink( $page_id ) : '';
            if ( ! $base_url ) {
                return '';
            }
            $query_args['cooked_print'] = $recipe_id;
        } else {
            $base_url            = get_permalink( $recipe_id );
            $query_args['print'] = 1;
        }

        return '<span class="cooked-print"><a target="_blank" rel="nofollow" href="' . esc_url( add_query_arg( $query_args, $base_url ) ) . '" class="cooked-print-icon"><i class="cooked-icon cooked-icon-print" aria-hidden="true"></i><span class="cooked-action-label">' . esc_html( $text ) . '</span></a></span>';
    }

    /**
     * Outputs the Cook Mode button for [cooked-info].
     *
     * @return void
     */
    public static function cooked_info_cook_mode() {
        self::cook_mode_button( 'cooked-fsm-button', 'cooked-icon-cooked-icon', __( 'Cook Mode', 'cooked' ) );
    }

    /**
     * Prints a button that opens the Cook Mode view.
     *
     * @param string $button_class Class of the button.
     * @param string $icon         Class of the icon.
     * @param string $label        Button text.
     * @return void
     */
    private static function cook_mode_button( $button_class, $icon, $label ) {
        global $recipe_settings;

        echo '<span role="button" tabindex="0" class="' . esc_attr( $button_class ) . '" data-recipe-id="' . esc_attr( $recipe_settings['id'] ) . '"><i class="cooked-icon ' . esc_attr( $icon ) . '" aria-hidden="true"></i><span class="cooked-action-label">' . esc_html( $label ) . '</span></span>';
        wp_enqueue_script( 'cooked-nosleep' );

        $recipe_id                             = (int) $recipe_settings['id'];
        self::$cook_mode_recipes[ $recipe_id ] = $recipe_id;
    }

    /**
     * Prints the Cook Mode view of every recipe that has a Cook Mode button on the page.
     *
     * A template element keeps this second copy of the recipe out of the page until it is opened.
     *
     * @since 2.0.0
     * @return void
     */
    public static function print_cook_mode() {
        global $recipe_settings;

        $previous_settings = $recipe_settings;

        foreach ( self::$cook_mode_recipes as $recipe_id ) {
            $markup = \Cooked_Recipes::get_fsm_markup( $recipe_id, (array) \Cooked_Recipes::get_settings( $recipe_id ) );

            if ( $markup ) {
                echo '<template id="cooked-fsm-template-' . esc_attr( (string) $recipe_id ) . '">' . wp_kses_post( $markup ) . '</template>';
            }
        }

        $recipe_settings = $previous_settings;
    }

    /**
     * Outputs the full-screen button for [cooked-info]. It opens the same view as Cook Mode.
     *
     * @return void
     */
    public static function cooked_info_fullscreen() {
        self::cook_mode_button( 'cooked-fsm-button cooked-fullscreen-button', 'cooked-icon-fullscreen', __( 'Fullscreen', 'cooked' ) );
    }

    /**
     * Outputs the prep time for [cooked-info].
     *
     * @param array<string, mixed> $recipe Recipe settings.
     * @return void
     */
    public static function cooked_info_prep_time( $recipe ) {
        global $_cooked_settings;

        if ( ! empty( $_cooked_settings['recipe_info_display_options'] ) && in_array( 'timing_prep', $_cooked_settings['recipe_info_display_options'], true ) ) {
            $prep_time = isset( $recipe['prep_time'] ) ? \Cooked_Measurements::normalize_minutes( $recipe['prep_time'] ) : 0;
            echo $prep_time ? '<span class="cooked-prep-time cooked-time"><span class="cooked-time-icon"><i class="cooked-icon cooked-icon-clock"></i></span><strong class="cooked-meta-title">' . esc_html__( 'Prep Time', 'cooked' ) . '</strong>' . wp_kses_post( (string) \Cooked_Measurements::time_format( $prep_time ) ) . '</span>' : '';
        }
    }

    /**
     * Outputs the rest time for [cooked-info].
     *
     * @param array<string, mixed> $recipe Recipe settings.
     * @return void
     */
    public static function cooked_info_rest_time( $recipe ) {
        global $_cooked_settings;

        if ( ! empty( $_cooked_settings['recipe_info_display_options'] ) && in_array( 'timing_rest', $_cooked_settings['recipe_info_display_options'], true ) ) {
            $rest_time = isset( $recipe['rest_time'] ) ? \Cooked_Measurements::normalize_minutes( $recipe['rest_time'] ) : 0;
            echo $rest_time ? '<span class="cooked-rest-time cooked-time"><span class="cooked-time-icon"><i class="cooked-icon cooked-icon-clock"></i></span><strong class="cooked-meta-title">' . esc_html__( 'Rest Time', 'cooked' ) . '</strong>' . wp_kses_post( (string) \Cooked_Measurements::time_format( $rest_time ) ) . '</span>' : '';
        }
    }

    /**
     * Outputs the cook time for [cooked-info].
     *
     * @param array<string, mixed> $recipe Recipe settings.
     * @return void
     */
    public static function cooked_info_cook_time( $recipe ) {
        global $_cooked_settings;

        if ( ! empty( $_cooked_settings['recipe_info_display_options'] ) && in_array( 'timing_cook', $_cooked_settings['recipe_info_display_options'], true ) ) {
            $cook_time = isset( $recipe['cook_time'] ) ? \Cooked_Measurements::normalize_minutes( $recipe['cook_time'] ) : 0;
            echo $cook_time ? '<span class="cooked-cook-time cooked-time"><span class="cooked-time-icon"><i class="cooked-icon cooked-icon-clock"></i></span><strong class="cooked-meta-title">' . esc_html__( 'Cook Time', 'cooked' ) . '</strong>' . wp_kses_post( (string) \Cooked_Measurements::time_format( $cook_time ) ) . '</span>' : '';
        }
    }

    /**
     * Outputs the total time for [cooked-info].
     *
     * @param array<string, mixed> $recipe Recipe settings.
     * @return void
     */
    public static function cooked_info_total_time( $recipe ) {
        global $_cooked_settings;

        if ( ! empty( $_cooked_settings['recipe_info_display_options'] ) && in_array( 'timing_total', $_cooked_settings['recipe_info_display_options'], true ) ) {
            $total_time = isset( $recipe['total_time'] ) ? \Cooked_Measurements::normalize_minutes( $recipe['total_time'] ) : 0;

            if ( $total_time ) {
                echo '<span class="cooked-total-time cooked-time"><span class="cooked-time-icon"><i class="cooked-icon cooked-icon-clock"></i></span><strong class="cooked-meta-title">' . esc_html__( 'Total Time', 'cooked' ) . '</strong>' . wp_kses_post( (string) \Cooked_Measurements::time_format( $total_time ) ) . '</span>';
            } else {
                $prep_time = isset( $recipe['prep_time'] ) ? \Cooked_Measurements::normalize_minutes( $recipe['prep_time'] ) : 0;
                $cook_time = isset( $recipe['cook_time'] ) ? \Cooked_Measurements::normalize_minutes( $recipe['cook_time'] ) : 0;
                $rest_time = isset( $recipe['rest_time'] ) ? \Cooked_Measurements::normalize_minutes( $recipe['rest_time'] ) : 0;

                if ( $prep_time && $cook_time ) {
                    $total_time = $prep_time + $rest_time + $cook_time;
                    echo $total_time ? '<span class="cooked-total-time cooked-time"><span class="cooked-time-icon"><i class="cooked-icon cooked-icon-clock"></i></span><strong class="cooked-meta-title">' . esc_html__( 'Total Time', 'cooked' ) . '</strong>' . wp_kses_post( (string) \Cooked_Measurements::time_format( $total_time ) ) . '</span>' : '';
                }
            }
        }
    }

    /**
     * Outputs the recipe categories for [cooked-info].
     *
     * @return void
     */
    public static function cooked_info_taxonomies() {
        global $recipe_settings, $_cooked_settings, $clickable;

        $clickable = isset( $_cooked_settings['advanced'] ) && ! empty( $_cooked_settings['advanced'] ) && in_array( 'disable_public_recipes', $_cooked_settings['advanced'], true ) ? false : true;

        if ( ! empty( $_cooked_settings['recipe_info_display_options'] ) && in_array( 'taxonomies', $_cooked_settings['recipe_info_display_options'], true ) ) :

            global $recipe_terms_list;
            $recipe_terms_list = '';

            do_action( 'cooked_info_taxonomies_shortcode_before', $recipe_settings );

            if ( ! empty( $_cooked_settings['recipe_taxonomies'] ) && in_array( 'cp_recipe_category', $_cooked_settings['recipe_taxonomies'], true ) ) :
                if ( $clickable ) :
                    $category_list      = get_the_term_list( $recipe_settings['id'], 'cp_recipe_category', '<span class="cooked-taxonomy cooked-category"><strong class="cooked-meta-title">' . __( 'Category', 'cooked' ) . '</strong>', ', ', '</span>' );
                    $recipe_terms_list .= is_string( $category_list ) ? $category_list : '';
                else :
                    $recipe_terms = wp_get_object_terms( $recipe_settings['id'], 'cp_recipe_category' );
                    if ( ! empty( $recipe_terms ) && ! is_wp_error( $recipe_terms ) ) :
                        $recipe_terms_list .= '<span class="cooked-taxonomy cooked-category"><strong class="cooked-meta-title">' . __( 'Category', 'cooked' ) . '</strong>' . implode( ', ', array_map( 'esc_html', wp_list_pluck( $recipe_terms, 'name' ) ) ) . '</span>';
                    endif;
                endif;
            endif;

            do_action( 'cooked_info_taxonomies_shortcode_after', $recipe_settings );

            if ( $recipe_terms_list ) :
                echo wp_kses_post( $recipe_terms_list );
            endif;

        endif;
    }

    /**
     * [cooked-excerpt]: the recipe excerpt.
     *
     * @return string
     */
    public function cooked_excerpt_shortcode() {
        global $_cooked_settings, $recipe_settings;

        if ( isset( $_cooked_settings['recipe_info_display_options'] ) && is_array( $_cooked_settings['recipe_info_display_options'] ) && in_array( 'excerpt', $_cooked_settings['recipe_info_display_options'], true ) ) {
            ob_start();

            if ( isset( $recipe_settings['excerpt'] ) && $recipe_settings['excerpt'] ) {
                $excerpt = \Cooked_Recipes::format_content( $recipe_settings['excerpt'] );
                echo '<div class="cooked-recipe-excerpt cooked-clearfix">' . do_shortcode( $excerpt ) . '</div>';
            }

            return (string) ob_get_clean();
        }

        return '';
    }

    /**
     * [cooked-notes]: the recipe notes.
     *
     * @param array<int|string, mixed>|string $atts    Shortcode attributes.
     * @return string
     */
    public function cooked_notes_shortcode( $atts ) {
        global $_cooked_settings, $recipe_settings;

        // Shortcode Attributes.
        $atts = shortcode_atts(
            [
				'show_header' => false,
			],
            (array) $atts
        );

        $show_header = \Cooked_Functions::sanitize_text_field( $atts['show_header'] );
        $show_header = ! $show_header || 'false' === $show_header ? false : $show_header;

        if ( isset( $_cooked_settings['recipe_info_display_options'] ) && is_array( $_cooked_settings['recipe_info_display_options'] ) && in_array( 'notes', $_cooked_settings['recipe_info_display_options'], true ) ) {
            ob_start();

            if ( isset( $recipe_settings['notes'] ) && ! empty( $recipe_settings['notes'] ) ) {
                $notes       = \Cooked_Recipes::format_content( $recipe_settings['notes'] );
                $show_header = $show_header ? '<div class="cooked-heading">' . esc_html__( 'Notes', 'cooked' ) . '</div>' : '';

                echo '<div class="cooked-recipe-notes cooked-clearfix">';
                echo wp_kses_post( $show_header );
                echo do_shortcode( $notes );
                echo '</div>';
            }

            return (string) ob_get_clean();
        }

        return '';
    }

    /**
     * [cooked-title]: the recipe title.
     *
     * @return string
     */
    public function cooked_title_shortcode() {
        global $recipe, $recipe_settings;

        if ( ! isset( $recipe_settings['id'] ) ) {
            $recipe_settings['id'] = $recipe->ID;
        }

        return esc_html( get_the_title( $recipe_settings['id'] ) );
    }

    /**
     * [cooked-image]: the featured image.
     *
     * @return string
     */
    public function cooked_image_shortcode() {
        global $recipe, $recipe_settings;

        if ( ! isset( $recipe_settings['id'] ) ) :
            $recipe_settings['id'] = $recipe->ID;
        endif;

        $recipe = get_post( $recipe_settings['id'] );
        wp_reset_postdata();

        ob_start();

        if ( has_post_thumbnail( $recipe ) ) :
            echo '<div class="cooked-post-featured-image">';
                echo get_the_post_thumbnail( $recipe, 'cooked-large' );
            echo '</div>';
        endif;

        return (string) ob_get_clean();
    }

    /**
     * [cooked-ingredients]: the ingredient list.
     *
     * `style="modern"` shows it as a panel. Content between [cooked-ingredients] and
     * [/cooked-ingredients], such as a [cooked-info], comes between the heading and the list.
     *
     * @param array<int|string, mixed>|string $atts    Shortcode attributes.
     * @param string|null                     $content Layout between the two tags.
     * @return string
     */
    public function cooked_ingredients_shortcode( $atts, $content = null ) {
        global $recipe_settings;

        // Shortcode Attributes.
        $atts = shortcode_atts(
            [
				'checkboxes'  => true,
				'show_header' => false,
				'style'       => 'classic',
			],
            (array) $atts
        );

        $checkboxes = \Cooked_Functions::sanitize_text_field( $atts['checkboxes'] );
        $checkboxes = ! $checkboxes || 'false' === $checkboxes ? false : $checkboxes;

        ob_start();

        do_action( 'cooked_ingredients_shortcode_before', $recipe_settings );

        if ( isset( $recipe_settings['ingredients'] ) && ! empty( $recipe_settings['ingredients'] ) ) :
            $remember = $checkboxes && self::can_remember_progress();

            echo '<div class="cooked-recipe-ingredients' . ( 'modern' === $atts['style'] ? ' cooked-recipe-ingredients-modern' : '' ) . '"' . ( $remember ? ' data-recipe-id="' . esc_attr( (string) $recipe_settings['id'] ) . '"' : '' ) . '>';
            if ( rest_sanitize_boolean( $atts['show_header'] ) ) {
                echo '<h2 class="cooked-block-title">' . esc_html__( 'Ingredients', 'cooked' ) . '</h2>';
            }
            echo self::inner_content( (string) $content ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Part of the layout; its shortcodes escape their output.
			foreach ( $recipe_settings['ingredients'] as $key => $ing ) :
				\Cooked_Recipes::single_ingredient( $ing, $checkboxes, false, $remember ? (string) $key : '' );
                endforeach;
            if ( $remember ) {
                self::clear_progress_button();
            }
            echo '</div>';
        endif;

        do_action( 'cooked_ingredients_shortcode_after', $recipe_settings );

        return (string) ob_get_clean();
    }

    /**
     * [cooked-directions]: the directions.
     *
     * `media` puts a step's image and video `below` its text or to the `right` of it.
     * `media_toggle` adds a switch that hides them.
     *
     * @param array<int|string, mixed>|string $atts    Shortcode attributes.
     * @return string
     */
    public function cooked_directions_shortcode( $atts ) {
        global $recipe_settings, $_cooked_settings;

        // Shortcode Attributes.
        $atts = shortcode_atts(
            apply_filters(
                'cooked_directions_shortcode_atts',
                [
					'numbers'      => true,
					'show_header'  => false,
					'style'        => 'classic',
					'media'        => 'below',
					'media_toggle' => false,
				]
            ),
            (array) $atts
        );

        $step    = 0;
        $numbers = \Cooked_Functions::sanitize_text_field( $atts['numbers'] );
        $numbers = ! $numbers || 'false' === $numbers ? false : $numbers;

        $amp       = rest_sanitize_boolean( (string) ( $atts['amp'] ?? '' ) );
        $checkable = $numbers
            && ! $amp
            && isset( $_cooked_settings['direction_checkboxes'] ) && is_array( $_cooked_settings['direction_checkboxes'] )
            && in_array( 'enabled', $_cooked_settings['direction_checkboxes'], true );

        $atts['checkable'] = $checkable;
        $remember          = $checkable && self::can_remember_progress();

        // Both need the page's styles and script.
        $has_page             = ! $amp && ! is_feed();
        $atts['media']        = $has_page && 'right' === ( $atts['media'] ?? '' ) ? 'right' : 'below';
        $atts['media_toggle'] = $has_page && rest_sanitize_boolean( (string) ( $atts['media_toggle'] ?? '' ) );

        ob_start();

        if ( isset( $recipe_settings['directions'] ) && ! empty( $recipe_settings['directions'] ) ) {
            ob_start();
			foreach ( StepAmounts::directions( $recipe_settings ) as $key => $dir ) {
				$atts['key'] = $remember ? (string) $key : '';

				if ( ! isset( $dir['section_heading_name'] ) ) {
					++$step;
					$number = $numbers ? $step : false;
				} else {
					$number = 0;
				}

				\Cooked_Recipes::single_direction( $dir, $number, false, $step, $atts );
			}
            $steps_html = (string) ob_get_clean();

            $is_modern  = 'modern' === ( $atts['style'] ?? '' );
            $has_title  = rest_sanitize_boolean( (string) ( $atts['show_header'] ?? '' ) );
            $has_toggle = $atts['media_toggle'] && false !== strpos( $steps_html, 'class="cooked-dir-media"' );
            $has_head   = $has_toggle || ( $is_modern && ( $has_title || $checkable ) );
            $classes    = 'cooked-recipe-directions'
                . ( $is_modern ? ' cooked-recipe-directions-modern' : '' )
                . ( $checkable ? ' cooked-directions-checkable' : '' )
                . ( 'right' === $atts['media'] ? ' cooked-directions-media-right' : '' );

            if ( false !== strpos( $steps_html, 'class="cooked-dir-zoom"' ) ) {
                wp_enqueue_style( 'cooked-photoswipe' );
                wp_enqueue_script( 'cooked-gallery' );
            }

            echo '<div class="' . esc_attr( $classes ) . '"' . ( $remember ? ' data-recipe-id="' . esc_attr( (string) $recipe_settings['id'] ) . '"' : '' ) . '>';
            if ( $has_head ) {
                echo '<div class="cooked-directions-head">';
            }
            if ( $has_title ) {
                echo '<h2 class="cooked-block-title">' . esc_html__( 'Directions', 'cooked' ) . '</h2>';
            }
            if ( $has_toggle ) {
                echo '<button type="button" class="cooked-step-photos has-background has-text-color" role="switch" aria-checked="true" hidden>' . esc_html__( 'Step photos', 'cooked' ) . '<span class="cooked-step-photos-track"></span></button>';
            }
            if ( $checkable ) {
                $total = substr_count( $steps_html, 'class="cooked-direction-number"' );
                echo '<div class="cooked-directions-progress" aria-live="polite">' . sprintf(
                    /* translators: 1: number of steps done, 2: total number of steps. */
                    esc_html__( '%1$s of %2$s done', 'cooked' ),
                    '<span class="cooked-directions-done-count">0</span>',
                    '<span class="cooked-directions-total-count">' . (int) $total . '</span>'
                ) . '</div>';
            }
            if ( $has_head ) {
                echo '</div>';
            }
            echo $steps_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in single_direction().
            if ( $remember ) {
                self::clear_progress_button();
            }
            echo '</div>';
        }

        return (string) ob_get_clean();
    }

    /**
     * Whether the browser can remember the ticks of the recipe being shown.
     *
     * @return bool
     */
    private static function can_remember_progress() {
        global $recipe_settings;

        if ( empty( $recipe_settings['id'] ) || \Cooked_Recipes::is_print_request() || is_feed() ) {
            return false;
        }

        /**
         * Filters whether the visitor's browser remembers ticked ingredients and steps.
         *
         * @since 2.0.0
         * @param bool $remember  Default true.
         * @param int  $recipe_id Recipe ID.
         */
        return (bool) apply_filters( 'cooked_remember_progress', true, (int) $recipe_settings['id'] );
    }

    /**
     * Prints the button that clears a recipe's ticks. The script shows it once something is ticked.
     *
     * @return void
     */
    private static function clear_progress_button() {
        echo '<button type="button" class="cooked-progress-clear has-background has-text-color" aria-label="' . esc_attr__( 'Clear all checkmarks', 'cooked' ) . '" hidden>' . esc_html__( 'Clear', 'cooked' ) . '</button>';
    }

    /**
     * Content of a layout between two shortcode tags. The tags can split a paragraph, which leaves
     * half of it and a line break on each side.
     *
     * @param string $text HTML with shortcodes.
     * @return string
     */
    private static function inner_content( $text ) {
        $text = (string) preg_replace( '#^(?:\s|</p>|<br\s*/?>)+|(?:\s|<p>|<br\s*/?>)+$#i', '', $text );

        return '' === $text ? '' : trim( do_shortcode( shortcode_unautop( force_balance_tags( $text ) ) ) );
    }

    /**
     * [cooked-columns]...[/cooked-columns]: two columns side by side, one below the other where
     * there is no room. The first shortcode in it is the left column, the rest is the right one.
     *
     * @since 2.0.0
     * @param array<int|string, mixed>|string $atts    Shortcode attributes.
     * @param string|null                     $content Content between the shortcode tags.
     * @return string
     */
    public function cooked_columns_shortcode( $atts, $content = null ) {
        $atts    = shortcode_atts( [ 'sticky' => '' ], (array) $atts );
        $content = (string) $content;

        $split = preg_match( '/' . get_shortcode_regex() . '/', $content, $first, PREG_OFFSET_CAPTURE ) ? $first[0][1] + strlen( $first[0][0] ) : 0;
        $left  = self::inner_content( substr( $content, 0, $split ) );
        $right = self::inner_content( substr( $content, $split ) );

        if ( '' === $left || '' === $right ) {
            return $left . $right;
        }

        $sticky = in_array( $atts['sticky'], [ 'left', 'right' ], true ) ? ' cooked-columns-sticky-' . $atts['sticky'] : '';

        return '<div class="cooked-columns' . $sticky . '"><div class="cooked-columns-row"><div class="cooked-column">' . $left . '</div><div class="cooked-column">' . $right . '</div></div></div>';
    }

    /**
     * [cooked-nutrition]: the nutrition facts label, or with style="tiles" its key numbers with
     * the label behind a button. `show` lists the numbers, such as "calories,protein,sat_fat", and
     * `full_label="false"` leaves the label out.
     *
     * @param array<int|string, mixed>|string $atts    Shortcode attributes.
     * @return string
     */
    public function cooked_nutrition_shortcode( $atts ) {
        global $_cooked_settings, $recipe_settings;

        // Shortcode Attributes.
        $atts = shortcode_atts(
            [
				'id'         => false,
				'float'      => false,
				'style'      => '',
				'show'       => '',
				'full_label' => true,
			],
            (array) $atts
        );

        if ( isset( $atts['id'] ) && $atts['id'] ) :
            $nutrition_id  = intval( $atts['id'] );
            $password_form = RecipeEmbed::published_recipe_password_form( $nutrition_id );
            if ( $password_form ) {
                return $password_form;
            }
            if ( \Cooked_Recipes::membership_restricted( $nutrition_id ) ) {
                return \Cooked_Recipes::membership_message( $nutrition_id );
            }
            $nutrition_recipe = \Cooked_Recipes::get( $nutrition_id, true );
        else :
            $nutrition_recipe = $recipe_settings;
        endif;

        $float = \Cooked_Functions::sanitize_text_field( $atts['float'] );
        $float = in_array( $float, [ 'left', 'right' ], true ) ? $float : '';

        $nutrition_facts = ! empty( $nutrition_recipe['nutrition'] ) ? $nutrition_recipe['nutrition'] : false;
        if ( ! $nutrition_facts ) {
            return '';
        }

        $nutrition_label = self::nutrition_label_data( $nutrition_facts, $float );
        if ( ! $nutrition_label['servings'] && ! $nutrition_label['headline'] && ! $nutrition_label['groups'] ) {
            return '';
        }

        $nutrition_label['powered_by'] = ! empty( $_cooked_settings['enable_nutrition_api'] );

        $template = isset( $_cooked_settings['nutrition_style'] ) && 'classic' === $_cooked_settings['nutrition_style'] ? 'nutrition-label-classic.php' : 'nutrition-label.php';

        $show            = array_filter( array_map( 'trim', explode( ',', (string) $atts['show'] ) ) );
        $nutrition_tiles = 'tiles' === $atts['style'] ? self::nutrition_tiles( $nutrition_label, $show ) : [];
        $show_full_label = rest_sanitize_boolean( $atts['full_label'] );

        if ( 'tiles' === $atts['style'] && ! $nutrition_tiles && ! $show_full_label ) {
            return '';
        }

        ob_start();
        if ( $nutrition_tiles ) {
            include TemplateLoader::locate( 'nutrition-tiles.php', COOKED_DIR . 'templates/front/nutrition-tiles.php' );
        } else {
            include TemplateLoader::locate( $template, COOKED_DIR . 'templates/front/' . $template );
        }
        return (string) ob_get_clean();
    }

    /**
     * The key numbers of a Nutrition Facts label, rounded, without the ones the recipe has no value for.
     *
     * @since 2.0.0
     * @param array<string, mixed>     $nutrition_label Values from nutrition_label_data().
     * @param array<int|string, mixed> $show            Nutrients to show, in this order. Empty for the usual ones.
     * @return array<string, array{name: string, value: string}> Name and value by nutrient.
     */
    public static function nutrition_tiles( $nutrition_label, $show = [] ) {
        global $_cooked_settings;

        $names = [
            'calories' => __( 'Calories', 'cooked' ),
            'protein'  => __( 'Protein', 'cooked' ),
            'carbs'    => isset( $_cooked_settings['carb_format'] ) && 'total' === $_cooked_settings['carb_format'] ? __( 'Carbs', 'cooked' ) : __( 'Net Carbs', 'cooked' ),
            'fat'      => __( 'Fat', 'cooked' ),
            'fiber'    => __( 'Fiber', 'cooked' ),
            'sodium'   => __( 'Sodium', 'cooked' ),
        ];

        $usual   = array_keys( $names );
        $amounts = array_column( $nutrition_label['headline'], 'value', 'slug' );
        $units   = [];
        $names  += \Cooked_Measurements::nutrient_names();
        foreach ( $nutrition_label['groups'] as $group ) {
            foreach ( $group as $row ) {
                $amounts[ $row['slug'] ] = $row['tile_amount'] ?? $row['amount'];
                $units[ $row['slug'] ]   = $row['tile_unit'] ?? $row['unit'];
            }
        }

        $tiles = [];
        foreach ( $show ? $show : $usual as $slug ) {
            if ( ! is_string( $slug ) || ! isset( $amounts[ $slug ], $names[ $slug ] ) ) {
                continue;
            }

            $amount = (string) $amounts[ $slug ];
            if ( is_numeric( $amount ) ) {
                $number = round( (float) $amount, $amount < 10 ? 1 : 0 );
                $amount = number_format_i18n( $number, floor( $number ) === $number ? 0 : 1 );
            }
            $tiles[ $slug ] = [
                'name'  => $names[ $slug ],
                'value' => trim( $amount . ' ' . ( $units[ $slug ] ?? '' ) ),
            ];
        }

        return $tiles;
    }

    /**
     * The values the Nutrition Facts label shows, grouped as on the label. Empty values are left
     * out; a 0 is kept.
     *
     * @since 2.0.0
     * @param array<string, mixed> $nutrition_facts The recipe's nutrition values.
     * @param string               $float_side      left, right or ''.
     * @return array{float: string, servings: array<int, array{slug: string, name: string, value: string}>, headline: array<int, array{slug: string, name: string, value: string}>, groups: array<int, array<int, array{slug: string, name: string, amount: string, unit: string, pdv: int|null, level: int}>>, powered_by: bool}
     */
    public static function nutrition_label_data( $nutrition_facts, $float_side = '' ) {
        $fields = \Cooked_Measurements::nutrition_facts();
        $label  = [
            'float'      => $float_side,
            'servings'   => [],
            'headline'   => [],
            'groups'     => [],
            'powered_by' => false,
        ];

        $value = function ( $slug ) use ( $nutrition_facts ) {
            if ( ! isset( $nutrition_facts[ $slug ] ) || ! is_scalar( $nutrition_facts[ $slug ] ) ) {
                return '';
            }
            return trim( (string) $nutrition_facts[ $slug ] );
        };

        // A nutrient row; the % Daily Value only when the field has one and the amount is a number.
        $row = function ( $slug, $field, $level, $name = null ) use ( $value ) {
            $amount = $value( $slug );
            $pdv    = isset( $field['pdv'] ) && (float) $field['pdv'] > 0 && is_numeric( $amount ) ? (int) ceil( (float) $amount / (float) $field['pdv'] * 100 ) : null;

            return [
                'slug'   => (string) $slug,
                'name'   => null !== $name ? $name : ( isset( $field['nutrition_info_name'] ) ? $field['nutrition_info_name'] : $field['name'] ),
                'amount' => $amount,
                'unit'   => isset( $field['measurement'] ) ? (string) $field['measurement'] : '',
                'pdv'    => $pdv,
                'level'  => $level,
            ];
        };

        foreach ( (array) ( $fields['top'] ?? [] ) as $slug => $field ) {
            $item_value = $value( $slug );
            if ( 'servings' === $slug ) {
                // The servings switcher changes the number of servings, not the values per serving.
                $chosen     = (float) get_query_var( 'servings', 0 );
                $item_value = $chosen > 0 ? (string) $chosen : $item_value;
            }
            if ( '' !== $item_value ) {
                $label['servings'][] = [
                    'slug'  => (string) $slug,
                    'name'  => $field['name'],
                    'value' => $item_value,
                ];
            }
        }

        foreach ( (array) ( $fields['mid'] ?? [] ) as $slug => $field ) {
            if ( '' !== $value( $slug ) ) {
                $label['headline'][] = [
                    'slug'  => (string) $slug,
                    'name'  => $field['name'],
                    'value' => $value( $slug ),
                ];
            }
        }

        $main = [];
        foreach ( (array) ( $fields['main'] ?? [] ) as $slug => $field ) {
            if ( '' !== $value( $slug ) ) {
                $main[] = $row( $slug, $field, 0 );
            }

            foreach ( (array) ( $field['subs'] ?? [] ) as $sub_slug => $sub_field ) {
                if ( '' === $value( $sub_slug ) ) {
                    continue;
                }

                if ( 'added_sugars' === $sub_slug ) {
                    // "Includes 10g Added Sugars", a part of Total Sugars.
                    $unit    = isset( $sub_field['measurement'] ) ? (string) $sub_field['measurement'] : '';
                    $sub_row = $row( $sub_slug, $sub_field, 2, sprintf( /* translators: 1: amount and unit, e.g. 10g, 2: nutrient name */ __( 'Includes %1$s %2$s', 'cooked' ), $value( $sub_slug ) . $unit, $sub_field['name'] ) );

                    $sub_row['tile_amount'] = $sub_row['amount'];
                    $sub_row['tile_unit']   = $sub_row['unit'];
                    $sub_row['amount']      = '';
                    $sub_row['unit']        = '';
                    $main[]                 = $sub_row;
                } else {
                    $main[] = $row( $sub_slug, $sub_field, 1 );
                }
            }
        }

        $bottom = [];
        foreach ( (array) ( $fields['bottom'] ?? [] ) as $slug => $field ) {
            if ( '' !== $value( $slug ) ) {
                $bottom[] = $row( $slug, $field, 0 );
            }
        }

        $label['groups'] = array_values( array_filter( [ $main, $bottom ] ) );

        return $label;
    }

    /**
     * Related Recipes Shortcode
     *
     * Displays related recipes based on shared terms in any recipe taxonomy (categories,
     * cuisines, cooking methods, tags, diets), random order. No scoring, ingredients, or cache.
     *
     * @param array<int|string, mixed>|string $atts Shortcode attributes.
     * @return string
     * @since 1.0.0
     */
    public function cooked_related_recipes_shortcode( $atts ) {
        if ( is_admin() ) {
			return '';
        }

        global $post, $recipe_settings, $_cooked_settings;

        // Shortcode Attributes.
        $atts = shortcode_atts( \Cooked_Related_Recipes::get_default_atts(), (array) $atts );

        // Get recipe ID - explicit id, otherwise the recipe currently being rendered.
        $recipe_id = false;

        if ( ! empty( $atts['id'] ) ) {
            // Validate that the ID is numeric before converting.
            if ( is_numeric( $atts['id'] ) && $atts['id'] > 0 ) {
                $recipe_id = (int) $atts['id'];
            } else {
                // Invalid ID provided (e.g., "asdas", "", "0", "-5").
                return '<p class="cooked-related-recipes-error">' . __( 'Invalid recipe ID specified. Please provide a valid numeric recipe ID.', 'cooked' ) . '</p>';
            }
        } elseif ( isset( $recipe_settings['id'] ) && $recipe_settings['id'] ) {
            $recipe_id = absint( $recipe_settings['id'] );
        } elseif ( isset( $post->ID ) && get_post_type( $post->ID ) === 'cp_recipe' ) {
            $recipe_id = (int) $post->ID;
        }

        if ( ! $recipe_id ) {
            return '<p class="cooked-related-recipes-error">' . __( 'No recipe found. Please specify a recipe ID using the id attribute, or use this shortcode on a recipe page.', 'cooked' ) . '</p>';
        }

        // A recipe that is not published (draft, pending) only for users who can read it.
        $source_recipe = \Cooked_Recipes::get( $recipe_id, true, false, false, false, current_user_can( 'read_post', $recipe_id ) ? 'any' : 'publish' );

        if ( empty( $source_recipe ) ) {
            $error_msg = __( 'Recipe not found.', 'cooked' );
            // Check if it's a different post type.
            $post_check = get_post( $recipe_id );
            if ( $post_check && ! is_post_publicly_viewable( $post_check ) && ! current_user_can( 'read_post', $recipe_id ) ) {
                $post_check = null;
            }
            if ( $post_check && 'cp_recipe' !== $post_check->post_type ) {
                /* translators: %d: post ID */
                $error_msg .= ' ' . sprintf( __( 'The specified ID (%d) is not a recipe.', 'cooked' ), $recipe_id );
            } elseif ( ! $post_check ) {
                /* translators: %d: post ID */
                $error_msg .= ' ' . sprintf( __( 'No post found with ID %d.', 'cooked' ), $recipe_id );
            }
            return '<p class="cooked-related-recipes-error">' . esc_html( $error_msg ) . '</p>';
        }

        // Find related recipes (on-demand query: taxonomies OR + orderby rand, no cache).
        $related_recipes = \Cooked_Related_Recipes::find_related_recipes( $source_recipe, $atts );

        if ( empty( $related_recipes ) ) {
            $empty_msg = __( 'No related recipes found.', 'cooked' );
            // Provide helpful context.
            if ( class_exists( 'Cooked_Multilingual' ) && \Cooked_Multilingual::is_multilingual_active() ) {
                $empty_msg .= ' ' . __( 'This may be because there are no other recipes in the current language with matching attributes.', 'cooked' );
            } else {
                $empty_msg .= ' ' . __( 'Try adjusting the matching criteria or ensure you have other published recipes with shared categories, tags, or ingredients.', 'cooked' );
            }
            return '<p class="cooked-related-recipes-empty">' . $empty_msg . '</p>';
        }

        // Get recipe IDs for display and filter out deleted/invalid recipes
        // Note: Language filtering is already handled by WP_Query in find_related_recipes().
        $recipe_ids = array_column( $related_recipes, 'id' );

        /**
         * Filter recipe IDs before display.
         *
         * @since 1.12.0
         *
         * @param array $recipe_ids     Array of recipe IDs to display.
         * @param array $related_recipes Full related recipes array (each item has 'id').
         * @param int   $recipe_id      Source recipe ID.
         * @param array $atts           Shortcode attributes.
         */
        $recipe_ids = apply_filters( 'cooked_related_recipes_display_ids', $recipe_ids, $related_recipes, $recipe_id, $atts );

        ob_start();

        // Display title.
        if ( $atts['title'] ) {
            echo '<h3 class="cooked-related-recipes-title">' . esc_html( $atts['title'] ) . '</h3>';
        }

        // Display recipes in grid.
        $columns      = intval( $atts['columns'] );
        $hide_image   = wp_validate_boolean( $atts['hide_image'] );
        $hide_excerpt = wp_validate_boolean( $atts['hide_excerpt'] );
        $hide_author  = wp_validate_boolean( $atts['hide_author'] );

        echo '<div class="cooked-related-recipes-grid cooked-recipe-grid cooked-columns-' . esc_attr( $columns ) . '">';

        foreach ( $recipe_ids as $rid ) {
            $card = \Cooked_Recipes::card( $rid, false, $hide_image, false, $hide_excerpt, $hide_author );
            if ( $card ) {
                echo '<div class="cooked-recipe">' . wp_kses_post( $card ) . '</div>';
            }
        }

        echo '</div>';

        $output = (string) ob_get_clean();

        /**
         * Filter the related recipes shortcode output HTML.
         *
         * @since 1.12.0
         *
         * @param string $output      The shortcode HTML output.
         * @param array  $recipe_ids Array of recipe IDs being displayed.
         * @param int    $recipe_id  Source recipe ID.
         * @param array  $atts       Shortcode attributes.
         */
        return apply_filters( 'cooked_related_recipes_output', $output, $recipe_ids, $recipe_id, $atts );
    }
}
