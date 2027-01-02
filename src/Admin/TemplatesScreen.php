<?php
/**
 * Templates Screen
 *
 * @package     Cooked
 * @subpackage  Templates Screen
 * @since       2.0.0
 */

namespace Cooked\Admin;

use Cooked\Recipe\TemplatePreview;
use Cooked\Recipe\Templates;
use Cooked\Recipe\TemplateSwitch;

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
     * Option with the key of the template whose notice was hidden, with "Not now" or by leaving that template.
     */
    const NOTICE_OPTION = 'cooked_modern_notice';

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
            'unused'   => [ 'success', __( 'Unused templates deleted.', 'cooked' ) ],
            'undone'   => [ 'success', __( 'The switch was undone. Your recipes have their previous layouts again.', 'cooked' ) ],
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
     * Whether to point out the new layout, Modern or Cooked Pro's: until the site uses it or left it, or "Not now" was chosen.
     *
     * @return bool
     */
    public static function shows_modern_notice() {
        $key         = Templates::recommended_key();
        $last_switch = TemplateSwitch::last();

        // A switch from or to this template has its own notice, with Undo.
        if ( $last_switch && in_array( $key, [ $last_switch['to'], $last_switch['site'] ], true ) ) {
            return false;
        }

        return Templates::site_template()['key'] !== $key && get_option( self::NOTICE_OPTION ) !== $key;
    }

    /**
     * What the last switch did, in words.
     *
     * @param array{to: string, count: int} $last_switch Switch, from TemplateSwitch::last().
     * @return string
     */
    public static function switch_text( $last_switch ) {
        $template = Templates::get( $last_switch['to'] );
        $name     = $template ? $template['name'] : '';
        if ( ! $last_switch['count'] ) {
            /* translators: %s: name of a recipe template. */
            return sprintf( __( 'New recipes now start with %s.', 'cooked' ), $name );
        }

        /* translators: 1: number of recipes, 2: name of a recipe template. */
        return sprintf( _n( '%1$s recipe now uses %2$s, and so do new ones.', '%1$s recipes now use %2$s, and so do new ones.', $last_switch['count'], 'cooked' ), number_format_i18n( $last_switch['count'] ), $name );
    }

    /**
     * The recipes a template can be previewed on: the last changed ones that visitors can see.
     *
     * @return array<int, array{title: string, url: string}> By recipe ID. A template's key can be added to the URL.
     */
    public static function preview_recipes() {
        $posts = get_posts(
            [
                'post_type'      => 'cp_recipe',
                'post_status'    => 'publish',
                'has_password'   => false,
                'posts_per_page' => 50,
                'orderby'        => 'modified',
            ]
        );

        $recipes = [];
        foreach ( $posts as $post ) {
            $title                = get_the_title( $post );
            $recipes[ $post->ID ] = [
                'title' => '' === $title ? '#' . $post->ID : $title,
                'url'   => add_query_arg( [ TemplatePreview::QUERY_ARG => '' ], (string) get_permalink( $post ) ),
            ];
        }

        return $recipes;
    }

    /**
     * Handles the screen's forms and goes back to the screen.
     *
     * @return void
     */
    public function handle_form() {
        \Cooked_Functions::drop_nonce_lists();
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
     * @param array<string, mixed> $form Submitted form, unslashed: 'do' and the template's key, name, content, 'move_to', 'from' and 'unused'.
     * @return array<string, string> Query arguments of the view to show next.
     */
    public static function process( $form ) {
        $from = isset( $form['from'] ) && is_array( $form['from'] ) ? array_filter( $form['from'], 'is_string' ) : [];
        $form = array_filter( $form, 'is_string' ) + array_fill_keys( [ 'do', 'template', 'name', 'content', 'move_to', 'unused' ], '' );

        if ( 'delete_unused' === $form['do'] ) {
            return [ 'message' => self::delete_unused( explode( ',', $form['unused'] ) ) ? 'unused' : 'failed' ];
        }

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
                self::hide_notice_after_leaving( Templates::site_template()['key'] );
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
                $moved   = Templates::move_recipes( $key, $move_to && $move_to['key'] !== $key ? $move_to['key'] : $site_template['key'] );
                return [ 'message' => $moved && Templates::delete( $key ) ? 'deleted' : 'failed' ];

            case 'switch':
                return TemplateSwitch::run( $key, array_diff( array_unique( $from ), [ $key ] ) ) ? [] : [ 'message' => 'failed' ];

            case 'undo':
            case 'keep':
                // The notice may be from an older switch, in another tab.
                $last_switch = TemplateSwitch::last();
                if ( ! $last_switch || $last_switch['to'] !== $key ) {
                    return [ 'message' => 'failed' ];
                }
                if ( 'keep' === $form['do'] ) {
                    TemplateSwitch::forget();
                    self::hide_notice_after_leaving( $last_switch['site'] );
                    return [];
                }
                return [ 'message' => TemplateSwitch::undo() ? 'undone' : 'failed' ];

            case 'dismiss':
                update_option( self::NOTICE_OPTION, $key, false );
                return [];
        }

        return [ 'message' => 'failed' ];
    }

    /**
     * Deletes the templates that were listed as unused, except those in use by now.
     *
     * @param string[] $keys Template keys.
     * @return bool Whether templates were deleted, and none of them failed.
     */
    private static function delete_unused( $keys ) {
        $keys = array_intersect( $keys, array_map( 'strval', array_keys( Templates::unused() ) ) );
        if ( ! $keys ) {
            return false;
        }

        // Undo would only bring back a part of the switch.
        $last_switch = TemplateSwitch::last();
        if ( $last_switch && TemplateSwitch::undo_needs( $keys ) ) {
            TemplateSwitch::forget();
            self::hide_notice_after_leaving( $last_switch['site'] );
        }

        $site_key   = Templates::site_template()['key'];
        $is_deleted = true;
        foreach ( $keys as $key ) {
            // A recipe that was not saved yet can still follow it.
            $is_deleted = Templates::move_recipes( $key, $site_key ) && Templates::delete( $key ) && $is_deleted;
        }

        return $is_deleted;
    }

    /**
     * Hides the notice about the new layout when the site leaves that template.
     *
     * @param string $key Key of the previous site template.
     * @return void
     */
    private static function hide_notice_after_leaving( $key ) {
        if ( Templates::recommended_key() === $key ) {
            update_option( self::NOTICE_OPTION, $key, false );
        }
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
