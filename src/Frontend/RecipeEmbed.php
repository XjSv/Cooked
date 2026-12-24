<?php
/**
 * Recipe Embed
 *
 * @package     Cooked
 * @subpackage  Recipe Embed
 * @since       2.0.0
 */

namespace Cooked\Frontend;

use Cooked\Recipe\Templates;
use Cooked\System\TemplateLoader;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Recipe Embed Class
 *
 * Renders a full recipe inside other content, for the [cooked-recipe] shortcode and the Recipe block.
 *
 * @since 2.0.0
 */
class RecipeEmbed {

    /**
     * Recipe IDs currently being rendered in this request.
     *
     * @var int[]
     */
    private static $stack = [];

    /**
     * Whether the recipe being rendered is a preview.
     *
     * @var bool
     */
    private static $previewing = false;

    /**
     * Renders a full recipe.
     *
     * @since 2.0.0
     * @param int    $recipe_id Recipe ID.
     * @param string $layout    Template key. Empty or unknown keeps the recipe's own layout.
     * @param bool   $preview   Render outside a page too, and show an unpublished recipe to users who may read it.
     * @return string
     */
    public static function render( $recipe_id, $layout = '', $preview = false ) {
        global $recipe, $recipe_settings;

        $recipe_id = (int) $recipe_id;
        if ( ! $recipe_id ) {
            return '';
        }

        if ( in_array( $recipe_id, self::$stack, true ) ) {
            $output = self::blocked_message( $recipe_id );

            return $output ? self::wrap( $output, $recipe_id ) : $output;
        }

        $password_form = self::published_recipe_password_form( $recipe_id );
        if ( $password_form ) {
            return self::wrap( $password_form, $recipe_id );
        }

        if ( \Cooked_Recipes::membership_restricted( $recipe_id ) ) {
            return self::wrap( \Cooked_Recipes::membership_message( $recipe_id ), $recipe_id );
        }

        $status            = $preview ? self::preview_status( $recipe_id ) : 'publish';
        $embedded_settings = \Cooked_Recipes::get( $recipe_id, true, false, false, false, $status );
        if ( empty( $embedded_settings ) ) {
            $output = wpautop( '<strong>' . self::shortcode_text( $recipe_id ) . '</strong><br><em>' . __( '(recipe not found or in draft status)', 'cooked' ) . '</em>' );

            return $output ? self::wrap( $output, $recipe_id ) : $output;
        }

        // A password-protected recipe shows WordPress's password form until the visitor has entered it.
        if ( post_password_required( $recipe_id ) ) {
            return self::wrap( get_the_password_form( $recipe_id ), $recipe_id );
        }

        // The template and its shortcodes read these globals, and so does the page around the embed.
        $previous_recipe          = $recipe;
        $previous_recipe_settings = $recipe_settings;
        $previous_previewing      = self::$previewing;
        $recipe_settings          = $embedded_settings; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Public global shared with Cooked Pro and theme templates.
        self::$previewing         = $preview || $previous_previewing;
        self::$stack[]            = $recipe_id;

        // An unknown template leaves the recipe's own layout.
        $template = Templates::get( sanitize_title( $layout ) );
        $filter   = $template ? Templates::show_with( $recipe_id, $template ) : null;

        try {
            ob_start();
            load_template( TemplateLoader::locate( 'recipe.php', COOKED_DIR . 'templates/front/recipe.php' ), false );
            $output = do_shortcode( (string) ob_get_clean() );

            return $output ? self::wrap( $output, $recipe_id ) : $output;
        } finally {
            if ( $filter ) {
                remove_filter( 'cooked_single_recipe_settings', $filter, 5 );
            }
            array_pop( self::$stack );
            self::$previewing = $previous_previewing;
            $recipe           = $previous_recipe; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Public global shared with Cooked Pro and theme templates.
            $recipe_settings  = $previous_recipe_settings; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Public global shared with Cooked Pro and theme templates.
        }
    }

    /**
     * Whether the recipe being rendered is a preview, for example in the block editor.
     *
     * @since 2.0.0
     * @return bool
     */
    public static function is_preview() {
        return self::$previewing;
    }

    /**
     * The password form for a published, password-protected recipe, or an empty string.
     *
     * @since 2.0.0
     * @param int $recipe_id Recipe ID.
     * @return string
     */
    public static function published_recipe_password_form( $recipe_id ) {
        $recipe_id = absint( $recipe_id );
        if ( ! $recipe_id ) {
            return '';
        }

        $recipe = get_post( $recipe_id );
        if ( ! $recipe instanceof \WP_Post || 'cp_recipe' !== $recipe->post_type || 'publish' !== $recipe->post_status ) {
            return '';
        }

        if ( ! post_password_required( $recipe ) ) {
            return '';
        }

        return get_the_password_form( $recipe );
    }

    /**
     * The status to look for in a preview: the recipe's own when the user may read it.
     *
     * @param int $recipe_id Recipe ID.
     * @return string
     */
    private static function preview_status( $recipe_id ) {
        $status = (string) get_post_status( $recipe_id );

        return 'trash' !== $status && \Cooked_Recipes::status_is_readable( $recipe_id ) ? $status : 'publish';
    }

    /**
     * Wraps the output in the element that marks an embedded recipe.
     *
     * @param string $output    HTML.
     * @param int    $recipe_id Recipe ID.
     * @return string
     */
    private static function wrap( $output, $recipe_id ) {
        $output = '<div id="cooked-recipe-embed-' . $recipe_id . '" class="cooked-recipe-embed">' . $output . '</div>';

        return apply_filters( 'cooked_recipe_shortcode_output', $output, $recipe_id );
    }

    /**
     * The recipe's shortcode as text. WordPress runs the shortcodes in a block's output, so the brackets are encoded.
     *
     * @param int $recipe_id Recipe ID.
     * @return string
     */
    private static function shortcode_text( $recipe_id ) {
        return '&#91;cooked-recipe id="' . $recipe_id . '"&#93;';
    }

    /**
     * Message shown instead of a recipe that embeds itself.
     *
     * @param int $recipe_id Recipe ID.
     * @return string
     */
    private static function blocked_message( $recipe_id ) {
        $message = '<em>' . sprintf(
            /* translators: %s: recipe embed shortcode */
            __( 'This recipe could not be displayed because it is set up to include itself (containing shortcode %s). Remove the duplicate recipe embed from the Recipe Template.', 'cooked' ),
            self::shortcode_text( $recipe_id )
        ) . '</em>';

        $message = apply_filters( 'cooked_recipe_embed_blocked_message', $message, $recipe_id, self::$stack );

        return wpautop( $message );
    }
}
