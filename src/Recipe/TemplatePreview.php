<?php
/**
 * Template Preview
 *
 * @package     Cooked
 * @subpackage  Template Preview
 * @since       2.0.0
 */

namespace Cooked\Recipe;

use Cooked\Admin\TemplatesScreen;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Template Preview Class
 *
 * Shows a recipe page with another template, for the frames on Recipes > Templates.
 *
 * @since 2.0.0
 */
class TemplatePreview {

    /**
     * Query argument with the template's key. Empty shows the recipe as it is.
     */
    const QUERY_ARG = 'cooked_template_preview';

    /**
     * Registers the hooks.
     */
    public function __construct() {
        add_action( 'wp', [ $this, 'start' ] );
    }

    /**
     * Shows the requested recipe page as a preview. WordPress has already checked that the user may read it.
     *
     * @return void
     */
    public function start() {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display-only query var.
        if ( ! isset( $_GET[ self::QUERY_ARG ] ) || ! is_string( $_GET[ self::QUERY_ARG ] ) || ! is_singular( 'cp_recipe' ) || ! current_user_can( TemplatesScreen::CAPABILITY ) ) {
            return;
        }

        // Last, because Cooked Pro's setting for the admin bar has a late filter too.
        add_filter( 'show_admin_bar', '__return_false', PHP_INT_MAX );

        $template = Templates::get( sanitize_title( wp_unslash( $_GET[ self::QUERY_ARG ] ) ) );
        // phpcs:enable
        if ( ! $template ) {
            return;
        }

        $previewed_id = get_queried_object_id();
        add_filter(
            'cooked_single_recipe_settings',
            static function ( $recipe_settings, $recipe_id ) use ( $template, $previewed_id ) {
                if ( (int) $recipe_id === $previewed_id ) {
                    $recipe_settings['content'] = $template['content'];
                }
                return $recipe_settings;
            },
            5,
            2
        );
    }
}
