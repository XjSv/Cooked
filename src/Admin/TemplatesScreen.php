<?php
/**
 * Templates Screen
 *
 * @package     Cooked
 * @subpackage  Templates Screen
 * @since       2.0.0
 */

namespace Cooked\Admin;

use Cooked\Recipe\Templates;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Templates Screen Class
 *
 * Handles the forms on Recipes > Templates (templates/admin/parts/templates.php) and the
 * recipe list's template filter.
 *
 * @since 2.0.0
 */
class TemplatesScreen {

    /**
     * Page slug.
     */
    const PAGE = 'cooked_templates';

    /**
     * Capability needed to see and change templates.
     */
    const CAPABILITY = 'edit_cooked_default_template';

    /**
     * Action and nonce of the screen's forms.
     */
    const ACTION = 'cooked_template';

    /**
     * Registers the hooks.
     */
    public function __construct() {
        add_action( 'admin_post_' . self::ACTION, [ $this, 'handle_form' ] );
        add_action( 'restrict_manage_posts', [ $this, 'list_filter' ], 11 );
        add_action( 'pre_get_posts', [ $this, 'filter_list' ] );
    }

    /**
     * URL of the screen, or of one of its views.
     *
     * @param array<string, string> $args Query arguments: 'template' (a key) or 'add' for the editor, 'message'.
     * @return string
     */
    public static function url( $args = [] ) {
        return add_query_arg( array_map( 'rawurlencode', [ 'page' => self::PAGE ] + $args ), admin_url( 'admin.php' ) );
    }

    /**
     * What the editor view shows, from the URL.
     *
     * @return array{key: string, name: string, content: string}|null Null for the list. A new template has no key.
     */
    public static function edited_template() {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display-only query vars.
        if ( isset( $_GET['add'] ) ) {
            $site_template = Templates::site_template();
            return [
                'key'     => '',
                'name'    => '',
                'content' => $site_template['content'],
            ];
        }

        return isset( $_GET['template'] ) && is_string( $_GET['template'] ) ? Templates::get( sanitize_title( wp_unslash( $_GET['template'] ) ) ) : null;
        // phpcs:enable
    }

    /**
     * The message for what a form just did, from the URL.
     *
     * @return array{type: string, text: string}|null
     */
    public static function message() {
        $messages = [
            'saved'    => [ 'success', __( 'Template saved.', 'cooked' ) ],
            'site'     => [ 'success', __( 'Site template changed. New recipes start with it.', 'cooked' ) ],
            'restored' => [ 'success', __( 'The original template is back.', 'cooked' ) ],
            'deleted'  => [ 'success', __( 'Template deleted.', 'cooked' ) ],
            'failed'   => [ 'error', __( 'The template could not be changed. It is safe to try again.', 'cooked' ) ],
        ];

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only query var.
        $message = isset( $_GET['message'] ) && is_string( $_GET['message'] ) ? sanitize_key( wp_unslash( $_GET['message'] ) ) : '';

        return isset( $messages[ $message ] ) ? array_combine( [ 'type', 'text' ], $messages[ $message ] ) : null;
    }

    /**
     * Who uses a template, in words.
     *
     * @param string $key     Template key.
     * @param int    $recipes Number of recipes that follow it.
     * @return string
     */
    public static function usage_text( $key, $recipes ) {
        $is_site_template = Templates::site_template()['key'] === $key;

        if ( ! $recipes ) {
            return $is_site_template ? __( 'Used by all new recipes', 'cooked' ) : __( 'Not in use', 'cooked' );
        }

        $text = $is_site_template
            /* translators: %s: number of recipes. */
            ? _n( 'Used by %s recipe and all new ones', 'Used by %s recipes and all new ones', $recipes, 'cooked' )
            /* translators: %s: number of recipes. */
            : _n( 'Used by %s recipe', 'Used by %s recipes', $recipes, 'cooked' );

        return sprintf( $text, number_format_i18n( $recipes ) );
    }

    /**
     * Handles the screen's forms and goes back to the screen.
     *
     * @return void
     */
    public function handle_form() {
        check_admin_referer( self::ACTION );
        if ( ! current_user_can( self::CAPABILITY ) ) {
            wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'cooked' ), '', [ 'response' => 403 ] );
        }

        wp_safe_redirect( self::url( self::process( wp_unslash( $_POST ) ) ) );
        exit;
    }

    /**
     * Does what a form asks for.
     *
     * @param array<string, mixed> $form Submitted form, unslashed: 'do' and the template's key, name, content and 'move_to'.
     * @return array<string, string> Query arguments of the view to show next.
     */
    public static function process( $form ) {
        $form     = array_filter( $form, 'is_string' ) + array_fill_keys( [ 'do', 'template', 'name', 'content', 'move_to' ], '' );
        $template = Templates::get( $form['template'] );
        $key      = $template ? $template['key'] : '';

        // The template may have been deleted in the meantime.
        if ( ! $template && ( '' !== $form['template'] || 'save' !== $form['do'] ) ) {
            return [ 'message' => 'failed' ];
        }

        switch ( $form['do'] ) {
            case 'save':
                $saved = Templates::save( self::clean_name( $form['name'] ), wp_kses_post( $form['content'] ), $key );
                return [
					'template' => false === $saved ? $key : $saved,
					'message'  => false === $saved ? 'failed' : 'saved',
				];

            case 'site':
                update_option( Templates::SITE_OPTION, $key );
                return [ 'message' => 'site' ];

            case 'restore':
                $restored = Templates::is_built_in( $key ) && Templates::delete( $key );
                return [
					'template' => $key,
					'message'  => $restored ? 'restored' : 'failed',
				];

            case 'delete':
                $site_template = Templates::site_template();
                if ( Templates::is_built_in( $key ) || $site_template['key'] === $key ) {
                    return [
						'template' => $key,
						'message'  => 'failed',
					];
                }

                $move_to = Templates::get( $form['move_to'] );
                Templates::move_recipes( $key, $move_to && $move_to['key'] !== $key ? $move_to['key'] : $site_template['key'] );
                return [ 'message' => Templates::delete( $key ) ? 'deleted' : 'failed' ];
        }

        return [ 'message' => 'failed' ];
    }

    /**
     * A template name as it is saved.
     *
     * @param string $name Submitted name.
     * @return string
     */
    public static function clean_name( $name ) {
        $name = sanitize_text_field( $name );

        return '' === $name ? __( 'Untitled template', 'cooked' ) : $name;
    }

    /**
     * URL of the recipe list with only the recipes of one template.
     *
     * @param string $key Template key, or Templates::CUSTOM for the customized recipes.
     * @return string
     */
    public static function recipes_url( $key ) {
        return add_query_arg(
            [
                'post_type'       => 'cp_recipe',
                'cooked_template' => rawurlencode( $key ),
            ],
            admin_url( 'edit.php' )
        );
    }

    /**
     * The template chosen in the recipe list's filter.
     *
     * @return string Template key, Templates::CUSTOM, or empty for all recipes.
     */
    private static function filtered_template() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only list filter.
        return isset( $_GET['cooked_template'] ) && is_string( $_GET['cooked_template'] ) ? sanitize_title( wp_unslash( $_GET['cooked_template'] ) ) : '';
    }

    /**
     * Prints the template filter above the recipe list.
     *
     * @param string $post_type Post type of the list.
     * @return void
     */
    public function list_filter( $post_type ) {
        if ( 'cp_recipe' !== $post_type || ! current_user_can( self::CAPABILITY ) ) {
            return;
        }

        $current = self::filtered_template();
        $options = [ '' => __( 'All Templates', 'cooked' ) ] + Templates::names() + [ Templates::CUSTOM => __( 'Customized recipes', 'cooked' ) ];

        echo '<label class="screen-reader-text" for="cooked-template-filter">' . esc_html__( 'Filter by template', 'cooked' ) . '</label>';
        echo '<select name="cooked_template" id="cooked-template-filter">';
        foreach ( $options as $key => $name ) {
            echo '<option value="' . esc_attr( (string) $key ) . '"' . selected( $current, (string) $key, false ) . '>' . esc_html( $name ) . '</option>';
        }
        echo '</select>';
    }

    /**
     * Limits the recipe list to the chosen template.
     *
     * @param \WP_Query $query Query.
     * @return void
     */
    public function filter_list( $query ) {
        global $pagenow;

        if ( ! is_admin() || 'edit.php' !== $pagenow || ! $query->is_main_query() || 'cp_recipe' !== $query->get( 'post_type' ) ) {
            return;
        }

        $template = self::filtered_template();
        if ( '' === $template ) {
            return;
        }

        $meta_query   = (array) $query->get( 'meta_query' );
        $meta_query[] = [
            'key'   => Templates::META_KEY,
            'value' => $template,
        ];
        $query->set( 'meta_query', array_filter( $meta_query ) );
    }
}
