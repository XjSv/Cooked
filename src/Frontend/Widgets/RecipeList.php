<?php
/**
 * Recipe List Widget
 *
 * @package     Cooked
 * @subpackage  Widgets
 * @since       1.3.0
 */

namespace Cooked\Frontend\Widgets;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * RecipeList Class
 *
 * This class handles the Recipe List widget display.
 *
 * @since 1.3.0
 */
class RecipeList extends \WP_Widget {

    /**
     * Registers the recipe list widget.
     */
    public function __construct() {
        $widget_ops = [
            'classname'   => 'cooked_widget_recipe_list',
            'description' => 'Display a list of recipes.',
        ];

        parent::__construct( 'cooked_widget_recipe_list', 'Cooked - Recipe List', $widget_ops );
    }

    /**
     * Outputs the recipe list widget.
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

        $recipe_ids  = isset( $instance['orderby'] ) && 'ids' === $instance['orderby'] ? self::recipe_ids( $instance ) : [];
        $recipes     = $recipe_ids ? ' recipes="' . esc_attr( implode( ',', $recipe_ids ) ) . '"' : '';
        $orderby     = ! $recipes && isset( $instance['orderby'] ) && $instance['orderby'] ? ' orderby="' . esc_attr( $instance['orderby'] ) . '"' : '';
        $show        = ! $recipes && isset( $instance['show'] ) && $instance['show'] ? ' show="' . esc_attr( $instance['show'] ) . '"' : '';
        $width       = isset( $instance['width'] ) && $instance['width'] ? ' width="' . esc_attr( $instance['width'] ) . '"' : '';
        $hide_image  = isset( $instance['hide_image'] ) && $instance['hide_image'] ? ' hide_image="true"' : '';
        $hide_author = isset( $instance['hide_author'] ) && $instance['hide_author'] ? ' hide_author="true"' : '';

        echo do_shortcode( '[cooked-recipe-list' . wp_kses_post( $orderby . $show . $recipes . $width . $hide_image . $hide_author ) . ']' );
        echo wp_kses_post( $args['after_widget'] );
    }

    /**
     * The chosen recipes of a widget, also when they are stored as a comma-separated list.
     *
     * @param array<string, mixed> $instance Widget settings.
     * @return array<int, int>
     */
    private static function recipe_ids( $instance ) {
        return empty( $instance['recipes'] ) ? [] : array_values( array_filter( wp_parse_id_list( $instance['recipes'] ) ) );
    }

    /**
     * Renders the recipe list widget settings form.
     *
     * @param array<string, mixed> $instance Current widget settings.
     * @return string|null Nothing; the form is printed (WP_Widget::form() returns string|null).
     */
    public function form( $instance ) {
        $title       = ! empty( $instance['title'] ) ? $instance['title'] : false;
        $orderby     = ! empty( $instance['orderby'] ) ? $instance['orderby'] : 'date';
        $show        = ! empty( $instance['show'] ) ? $instance['show'] : 5;
        $recipes     = self::recipe_ids( $instance );
        $width       = ! empty( $instance['width'] ) ? $instance['width'] : '100%';
        $hide_image  = isset( $instance['hide_image'] ) && $instance['hide_image'] ? true : false;
        $hide_author = isset( $instance['hide_author'] ) && $instance['hide_author'] ? true : false;

        ?>

        <p>
        <label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"><?php esc_attr_e( 'Widget Title (optional):', 'cooked' ); ?></label>
        <input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>" type="text" value="<?php echo esc_attr( $title ); ?>">
        </p>

        <p>
        <label for="<?php echo esc_attr( $this->get_field_id( 'orderby' ) ); ?>"><?php esc_attr_e( 'Sorted by:', 'cooked' ); ?></label>
        <select class="cooked-widget-conditional widefat" id="<?php echo esc_attr( $this->get_field_id( 'orderby' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'orderby' ) ); ?>">
            <option value="date"<?php echo ( 'date' === $orderby ? ' selected' : '' ); ?>><?php esc_html_e( 'Most Recent', 'cooked' ); ?></option>
            <option value="ids"<?php echo ( 'ids' === $orderby ? ' selected' : '' ); ?>><?php esc_html_e( 'Choose Recipes', 'cooked' ); ?></option>
        </select>
        </p>

        <?php $max_show = 15; ?>
        <p data-condition="<?php echo esc_attr( $this->get_field_id( 'orderby' ) ); ?>" data-value="date"<?php echo 'ids' === $orderby ? ' style="display:none;"' : ''; ?>>
            <label for="<?php echo esc_attr( $this->get_field_id( 'show' ) ); ?>"><?php esc_attr_e( 'Show:', 'cooked' ); ?></label>
            <select class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'show' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'show' ) ); ?>">
                <?php
                $temp_counter = 0; do {
                    ++$temp_counter;
                    ?>
                    <option value="<?php echo esc_attr( $temp_counter ); ?>"<?php echo ( (string) $show === (string) $temp_counter ? ' selected' : '' ); ?>><?php echo esc_html( $temp_counter ); ?></option>
                    <?php
                } while ( $temp_counter < $max_show );
                ?>
            </select>
        </p>

        <div data-condition="<?php echo esc_attr( $this->get_field_id( 'orderby' ) ); ?>" data-value="ids"<?php echo 'date' === $orderby ? ' style="display:none;"' : ''; ?>>
            <p>
            <label for="<?php echo esc_attr( $this->get_field_id( 'recipes' ) ); ?>"><?php esc_attr_e( 'Recipes:', 'cooked' ); ?></label>
            </p>
            <?php
                $field_id   = $this->get_field_id( 'recipes' );
                $field_name = $this->get_field_name( 'recipes' ) . '[]';
                \Cooked_Widgets::recipe_finder( $field_id, $field_name, $recipes );
            ?>
        </div>

        <p>
        <label for="<?php echo esc_attr( $this->get_field_id( 'width' ) ); ?>"><?php esc_attr_e( 'Width:', 'cooked' ); ?></label>
        <input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'width' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'width' ) ); ?>" type="text" value="<?php echo esc_attr( $width ); ?>">
        </p>

        <p>
        <input id="<?php echo esc_attr( $this->get_field_id( 'hide_image' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'hide_image' ) ); ?>"<?php echo ( $hide_image ? ' checked' : '' ); ?> type="checkbox" value="1">
        <label for="<?php echo esc_attr( $this->get_field_id( 'hide_image' ) ); ?>"><?php esc_attr_e( 'Hide Image', 'cooked' ); ?></label>
        </p>

        <p>
        <input id="<?php echo esc_attr( $this->get_field_id( 'hide_author' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'hide_author' ) ); ?>"<?php echo ( $hide_author ? ' checked' : '' ); ?> type="checkbox" value="1">
        <label for="<?php echo esc_attr( $this->get_field_id( 'hide_author' ) ); ?>"><?php esc_attr_e( 'Hide Author', 'cooked' ); ?></label>
        </p>

        <?php
        return null;
    }

    /**
     * Saves the recipe list widget settings.
     *
     * @param array<string, mixed> $new_instance Settings submitted in the widget form.
     * @param array<string, mixed> $old_instance Previously saved settings.
     * @return array<string, mixed>
     */
    public function update( $new_instance, $old_instance ) {
        $instance                = [];
        $instance['title']       = ! empty( $new_instance['title'] ) ? wp_strip_all_tags( $new_instance['title'] ) : '';
        $instance['orderby']     = ! empty( $new_instance['orderby'] ) ? wp_strip_all_tags( $new_instance['orderby'] ) : 'date';
        $instance['width']       = ! empty( $new_instance['width'] ) ? wp_strip_all_tags( $new_instance['width'] ) : '100%';
        $instance['show']        = ! empty( $new_instance['show'] ) ? wp_strip_all_tags( $new_instance['show'] ) : 5;
        $instance['recipes']     = self::recipe_ids( $new_instance );
        $instance['hide_image']  = ! empty( $new_instance['hide_image'] ) ? wp_strip_all_tags( $new_instance['hide_image'] ) : false;
        $instance['hide_author'] = ! empty( $new_instance['hide_author'] ) ? wp_strip_all_tags( $new_instance['hide_author'] ) : false;
        return $instance;
    }
}
