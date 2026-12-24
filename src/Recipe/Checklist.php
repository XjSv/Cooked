<?php
/**
 * Recipe Checklist
 *
 * @package     Cooked
 * @subpackage  Recipe Checklist
 * @since       2.0.0
 */

namespace Cooked\Recipe;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Checklist Class
 *
 * The recipe editor's sidebar box that lists what a recipe still needs. It only informs: a recipe
 * can always be saved. cooked-recipe-assistant.js keeps it up to date while the recipe is edited.
 *
 * @since 2.0.0
 */
class Checklist {

    /**
     * Hooks up the meta box.
     *
     * @since 2.0.0
     * @return void
     */
    public static function init() {
        add_action( 'add_meta_boxes', [ __CLASS__, 'register_meta_box' ] );
    }

    /**
     * Registers the meta box in the sidebar.
     *
     * @since 2.0.0
     * @param string $post_type Current post type.
     * @return void
     */
    public static function register_meta_box( $post_type ) {
        if ( in_array( $post_type, RecipeMeta::post_types(), true ) ) {
            add_meta_box( 'cooked_recipe_checklist', __( 'Google Rich Results Checklist', 'cooked' ), [ __CLASS__, 'render_meta_box' ], $post_type, 'side', 'core' );
            add_filter( 'get_user_option_meta-box-order_' . $post_type, [ __CLASS__, 'place_after_publish_box' ] );
        }
    }

    /**
     * Puts the checklist right after the Publish box, until the user moves it.
     *
     * @since 2.0.0
     * @param array<string, string>|false $order Saved box order, context => comma-separated IDs.
     * @return array<string, string>|false
     */
    public static function place_after_publish_box( $order ) {
        if ( ! is_array( $order ) || ! array_filter( $order ) ) {
            return [ 'side' => 'submitdiv,cooked_recipe_checklist' ];
        }

        $side    = explode( ',', $order['side'] ?? '' );
        $publish = array_search( 'submitdiv', $side, true );
        if ( false === $publish || in_array( 'cooked_recipe_checklist', explode( ',', implode( ',', $order ) ), true ) ) {
            return $order;
        }

        array_splice( $side, $publish + 1, 0, 'cooked_recipe_checklist' );
        $order['side'] = implode( ',', $side );

        return $order;
    }

    /**
     * What the checklist looks for in a recipe, and whether it is there.
     *
     * @since 2.0.0
     * @param int $post_id Recipe ID.
     * @return array<string, array<string, mixed>>
     */
    public static function items( $post_id ) {
        $settings  = self::settings( $post_id );
        $prep_time = self::has_time( $settings, 'prep_time' );
        $cook_time = self::has_time( $settings, 'cook_time' );
        $times_tab = \Cooked_Admin_Enqueues::use_classic_ui() ? 'content' : 'details';
        $calories  = $settings['nutrition']['calories'] ?? '';
        $items     = [];

        if ( self::can_set_image( $post_id ) ) {
            $items['image'] = [
                'label'    => __( 'Featured Image', 'cooked' ),
                'tab'      => '',
                'field'    => 'set-post-thumbnail',
                'done'     => has_post_thumbnail( $post_id ),
                'optional' => false,
            ];
        }

        // A no-cook recipe has no cook time, and some have no prep time: one of the two is enough.
        $items += [
            'prep_time'   => [
                'label'    => __( 'Prep Time', 'cooked' ),
                'tab'      => $times_tab,
                'field'    => 'cooked-prep-time',
                'done'     => $prep_time,
                'optional' => $cook_time,
            ],
            'cook_time'   => [
                'label'    => __( 'Cook Time', 'cooked' ),
                'tab'      => $times_tab,
                'field'    => 'cooked-cook-time',
                'done'     => $cook_time,
                'optional' => $prep_time,
            ],
            'ingredients' => [
                'label'    => __( 'Ingredients', 'cooked' ),
                'tab'      => 'ingredients',
                'field'    => '',
                'done'     => self::has_text( $settings, 'ingredients', 'name' ),
                'optional' => false,
            ],
            'directions'  => [
                'label'    => __( 'Directions', 'cooked' ),
                'tab'      => 'directions',
                'field'    => '',
                'done'     => self::has_text( $settings, 'directions', 'content' ),
                'optional' => false,
            ],
            'calories'    => [
                'label'    => __( 'Calories', 'cooked' ),
                'tab'      => 'nutrition',
                'field'    => 'calories',
                'done'     => is_scalar( $calories ) && '' !== trim( (string) $calories ),
                'optional' => false,
            ],
        ];

        /**
         * Filters the recipe checklist. Cooked's own items update while the recipe is edited. An
         * added item does too when it sets 'live': it is then done as soon as its field has a
         * value. Without it, the item keeps the state it is given here until the recipe is saved.
         *
         * @since 2.0.0
         * @param array<string, array<string, mixed>> $items   Items by key: 'label', 'tab' (slug of the editor
         *                                                     tab that opens, or ''), 'field' (ID of the field
         *                                                     that gets the focus, or ''), 'done', 'optional'
         *                                                     and, for added items, 'live'.
         * @param int                                 $post_id Recipe ID.
         */
        return (array) apply_filters( 'cooked_recipe_checklist', $items, $post_id );
    }

    /**
     * Names of the states an item can have.
     *
     * @since 2.0.0
     * @return array<string, string>
     */
    public static function states() {
        return [
            'done'     => __( 'Done', 'cooked' ),
            'missing'  => __( 'Missing', 'cooked' ),
            'optional' => __( 'Optional', 'cooked' ),
        ];
    }

    /**
     * Prints the meta box.
     *
     * @since 2.0.0
     * @param \WP_Post $post The recipe.
     * @return void
     */
    public static function render_meta_box( $post ) {
        $states   = self::states();
        $complete = true;

        echo '<ul class="cooked-checklist">';
        foreach ( self::items( $post->ID ) as $key => $item ) {
            $state = ! empty( $item['done'] ) ? 'done' : ( ! empty( $item['optional'] ) ? 'optional' : 'missing' );
            if ( 'missing' === $state ) {
                $complete = false;
            }

            printf(
                '<li class="cooked-checklist-item is-%1$s" data-key="%2$s" data-tab="%3$s" data-field="%4$s"%7$s><button type="button"><span class="cooked-checklist-mark" aria-hidden="true"><i class="cooked-icon cooked-icon-check-bold"></i></span><span class="cooked-checklist-label">%5$s</span> <span class="cooked-checklist-state">%6$s</span></button></li>',
                esc_attr( $state ),
                esc_attr( $key ),
                esc_attr( $item['tab'] ?? '' ),
                esc_attr( $item['field'] ?? '' ),
                esc_html( $item['label'] ),
                esc_html( $states[ $state ] ),
                // The state while its field is empty.
                ! empty( $item['live'] ) ? ' data-live="' . ( ! empty( $item['optional'] ) ? 'optional' : 'missing' ) . '"' : ''
            );
        }
        echo '</ul>';

        echo '<div role="status"><p class="cooked-checklist-complete"' . ( $complete ? '' : ' hidden' ) . '>' . esc_html__( 'This recipe is ready for Google rich results.', 'cooked' ) . '</p></div>';
    }

    /**
     * The recipe's settings as the editor shows them, from Cooked 2.x fields when it has no others.
     *
     * @since 2.0.0
     * @param int $post_id Recipe ID.
     * @return array<string, mixed>
     */
    private static function settings( $post_id ) {
        $settings = get_post_meta( $post_id, '_recipe_settings', true );

        if ( ! isset( $settings['cooked_version'] ) ) {
            $c2_settings = \Cooked_Recipes::get_c2_recipe_meta( $post_id );
            if ( ! empty( $c2_settings ) ) {
                $settings = \Cooked_Recipes::sync_c2_recipe_settings( $c2_settings, $post_id );
            }
        }

        return is_array( $settings ) ? $settings : [];
    }

    /**
     * Whether the editor shows WordPress's featured image box to this user.
     *
     * @since 2.0.0
     * @param int $post_id Recipe ID.
     * @return bool
     */
    private static function can_set_image( $post_id ) {
        $post_type = (string) get_post_type( $post_id );

        return current_user_can( 'upload_files' ) && post_type_supports( $post_type, 'thumbnail' ) && current_theme_supports( 'post-thumbnails', $post_type );
    }

    /**
     * Whether a time is filled in.
     *
     * @since 2.0.0
     * @param array<string, mixed> $settings Recipe settings.
     * @param string               $key      Setting key.
     * @return bool
     */
    private static function has_time( $settings, $key ) {
        return isset( $settings[ $key ] ) && is_scalar( $settings[ $key ] ) && (float) $settings[ $key ] > 0;
    }

    /**
     * Whether any ingredient or step has text. Section headings don't have these fields.
     *
     * @since 2.0.0
     * @param array<string, mixed> $settings Recipe settings.
     * @param string               $key      "ingredients" or "directions".
     * @param string               $field    Field that holds the text.
     * @return bool
     */
    private static function has_text( $settings, $key, $field ) {
        $items = isset( $settings[ $key ] ) && is_array( $settings[ $key ] ) ? $settings[ $key ] : [];

        foreach ( $items as $item ) {
            if ( ! empty( $item[ $field ] ) && '' !== trim( str_replace( "\xc2\xa0", ' ', RecipeMeta::strip_all_html( $item[ $field ] ) ) ) ) {
                return true;
            }
        }

        return false;
    }
}
