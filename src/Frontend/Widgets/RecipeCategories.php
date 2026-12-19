<?php
/**
 * Recipe Categories Widget
 *
 * @package     Cooked
 * @subpackage  Widgets
 * @since       1.6.4
 */

namespace Cooked\Frontend\Widgets;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * RecipeCategories Class
 *
 * This class handles the Recipe Categories widget display.
 *
 * @since 1.6.4
 */
class RecipeCategories extends \WP_Widget {

    /**
     * Registers the recipe categories widget.
     */
    public function __construct() {
        $widget_ops = [
            'classname'   => 'cooked_widget_recipe_categories',
            'description' => 'Display a list of recipe categories.',
        ];
        parent::__construct( 'cooked_widget_recipe_categories', 'Cooked - Recipe Categories', $widget_ops );
    }

    /**
     * Outputs the recipe categories widget.
     *
     * @param array<string, mixed> $args     Widget area arguments (before_widget, after_widget, ...).
     * @param array<string, mixed> $instance Widget settings.
     * @return void
     */
    public function widget( $args, $instance ) {

        echo wp_kses_post( $args['before_widget'] );
        if ( ! empty( $instance['title'] ) ) {
            echo wp_kses_post( $args['before_title'] ) . esc_html( apply_filters( 'widget_title', $instance['title'] ) ) . wp_kses_post( $args['after_title'] );
        }

        $atts = [ 'style' => 'list' ];
        if ( isset( $instance['width'] ) && $instance['width'] ) {
            $atts['width'] = $instance['width'];
        }
        if ( isset( $instance['child_of'] ) && $instance['child_of'] ) {
            $atts['child_of'] = $instance['child_of'];
        }
        if ( isset( $instance['hide_empty'] ) && $instance['hide_empty'] ) {
            $atts['hide_empty'] = $instance['hide_empty'];
        }
        if ( isset( $instance['show_description'] ) && $instance['show_description'] ) {
            $atts['show_description'] = $instance['show_description'];
        }

        global $shortcode_tags;
        if ( isset( $shortcode_tags['cooked-categories'] ) ) {
            echo call_user_func( $shortcode_tags['cooked-categories'], $atts ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The shortcode callback escapes its own markup.
        }
        echo wp_kses_post( $args['after_widget'] );
    }

    /**
     * Renders the recipe categories widget settings form.
     *
     * @param array<string, mixed> $instance Current widget settings.
     * @return string|null Nothing; the form is printed (WP_Widget::form() returns string|null).
     */
    public function form( $instance ) {

        $title            = ! empty( $instance['title'] ) ? $instance['title'] : false;
        $child_of         = ! empty( $instance['child_of'] ) ? $instance['child_of'] : false;
        $hide_empty       = ! empty( $instance['hide_empty'] ) ? $instance['hide_empty'] : false;
        $categories_array = \Cooked_Settings::terms_array( 'cp_recipe_category', false, false, false, false, false );

        ?>

        <p>
        <label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"><?php esc_attr_e( 'Widget Title (optional):', 'cooked' ); ?></label>
        <input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>" type="text" value="<?php echo esc_attr( $title ); ?>">
        </p>

        <p>
            <label for="<?php echo esc_attr( $this->get_field_id( 'child_of' ) ); ?>"><?php esc_attr_e( 'Parent Category', 'cooked' ); ?></label>
            <select class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'child_of' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'child_of' ) ); ?>">
                <?php
                if ( ! empty( $categories_array ) ) :
                    ?>
                    <option value=""<?php echo ! $child_of ? ' selected' : ''; ?>><?php esc_html_e( 'All Categories', 'cooked' ); ?></option>
                    <?php
					foreach ( $categories_array as $key => $val ) :
						?>
                        <option value="<?php echo esc_attr( $key ); ?>"<?php echo (string) $child_of === (string) $key ? ' selected' : ''; ?>><?php echo esc_html( $val ); ?></option>
                        <?php
                    endforeach;
                endif;
                ?>
            </select>
        </p>

        <p>
        <input id="<?php echo esc_attr( $this->get_field_id( 'hide_empty' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'hide_empty' ) ); ?>"<?php echo $hide_empty ? ' checked' : ''; ?> type="checkbox" value="1">
        <label for="<?php echo esc_attr( $this->get_field_id( 'hide_empty' ) ); ?>"><?php esc_attr_e( 'Hide Empty Categories', 'cooked' ); ?></label>
        </p>

        <?php
        return null;
    }

    /**
     * Saves the recipe categories widget settings.
     *
     * @param array<string, mixed> $new_instance Settings submitted in the widget form.
     * @param array<string, mixed> $old_instance Previously saved settings.
     * @return array<string, mixed>
     */
    public function update( $new_instance, $old_instance ) {

        $instance               = [];
        $instance['title']      = ! empty( $new_instance['title'] ) ? wp_strip_all_tags( $new_instance['title'] ) : '';
        $instance['child_of']   = ! empty( $new_instance['child_of'] ) ? wp_strip_all_tags( $new_instance['child_of'] ) : false;
        $instance['hide_empty'] = ! empty( $new_instance['hide_empty'] ) ? wp_strip_all_tags( $new_instance['hide_empty'] ) : false;
        return $instance;
    }
}
