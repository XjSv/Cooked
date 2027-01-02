<?php
/**
 * Widgets
 *
 * @package     Cooked
 * @subpackage  Widgets
 * @since       1.0.0
 */

namespace Cooked\Frontend;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Widgets Class
 *
 * This class registers the Cooked widgets.
 *
 * @since 1.0.0
 */
class Widgets {

    /**
     * Registers the widget hooks.
     */
    public function __construct() {
        add_action( 'widgets_init', [ &$this, 'register_widgets' ], 10, 1 );
        add_action( 'save_post_cp_recipe', [ &$this, 'clear_recipe_list' ], 10, 0 );
        add_action( 'deleted_post', [ &$this, 'clear_recipe_list' ], 10, 0 );
    }

    /**
     * Clears the cached recipe list of the Recipe Card widget form.
     *
     * @return void
     */
    public function clear_recipe_list() {
        delete_transient( 'cooked_widget_recipes_list' );
    }

    /**
     * Registers Cooked's widgets.
     *
     * @return void
     */
    public function register_widgets() {
        $widgets = apply_filters(
            'cooked_widgets',
            [
				'Cooked_Widget_Nutrition',
				'Cooked_Widget_Search',
				'Cooked_Widget_Recipe_List',
				'Cooked_Widget_Recipe_Categories',
				'Cooked_Widget_Recipe_Card',
			]
        );
        if ( ! empty( $widgets ) ) :
            foreach ( $widgets as $widget ) :
                register_widget( $widget );
            endforeach;
        endif;
    }

    /**
     * Renders the searchable recipe picker used by the widget forms.
     *
     * @param string                        $field_id   Select element ID.
     * @param string                        $field_name Select field name.
     * @param array<int, int|string>|string $included   Recipe IDs already chosen.
     * @return void
     */
    public static function recipe_finder( $field_id = '', $field_name = '', $included = '' ) {
        $button_title = ( ! empty( $included ) ? __( 'Edit Recipe(s)...', 'cooked' ) : __( 'Choose recipe(s)...', 'cooked' ) );
        echo '<div style="margin:-10px 0 0 0;"><a href="#" class="button cooked-recipe-finder-show" id="' . esc_attr( $field_id ) . '-SHOW">' . esc_html( $button_title ) . '</a></div>';
        echo '<select multiple class="widefat cooked-recipe-finder" id="' . esc_attr( $field_id ) . '" name="' . esc_attr( $field_name ) . '" placeholder="' . esc_attr__( 'Choose recipe(s)...', 'cooked' ) . '">';
        if ( ! empty( $included ) ) :
            foreach ( (array) $included as $recipe ) :
                $recipe_status = get_post_status( (int) $recipe );
                if ( 'publish' === $recipe_status ) :
                    $_recipe = \Cooked_Recipes::get( $recipe, true, false, false, true );
                    echo '<option selected="selected" value="' . esc_attr( $_recipe['id'] ) . '">' . esc_html( $_recipe['title'] ) . '</option>';
                endif;
            endforeach;
        endif;
        echo '</select>';
    }
}
