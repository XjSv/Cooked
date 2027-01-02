<?php
/**
 * Cooked Import admin page, classic layout (Settings > General > Admin Screens). The new layout is in ../frame/
 *
 * @package     Cooked
 * @subpackage  Admin
 * @since       1.8.2
 */

defined( 'ABSPATH' ) || exit;

?>
<div id="cooked-settings-prewrap">
    <div id="cooked-settings-wrap">
        <form action="options.php" method="post">

        <div class="cooked-settings-header<?php echo class_exists( 'Cooked_Pro_Plugin' ) ? ' is-pro' : ''; ?>">
            <i class="cooked-icon cooked-icon-cooked-icon"></i><?php esc_html_e( 'Cooked Import', 'cooked' ); ?>
        </div>
        <div id="cooked-settings-panel" class="wrap">
        <?php
            global $_cooked_settings;

            $Cooked_Import               = new Cooked_Import();
            $cooked_settings_tabs_fields = $Cooked_Import->tabs_fields();

            $cooked_tab_counter = 1;
            echo '<ul id="cooked-settings-tabs" class="cooked-clearfix">';
        foreach ( $cooked_settings_tabs_fields as $cooked_tab_slug => $tab ) :
            echo '<li id="cooked-settings-tab-' . esc_attr( $cooked_tab_slug ) . '"' . ( 1 === $cooked_tab_counter ? ' class="active"' : '' ) . '><a href="#' . esc_attr( $cooked_tab_slug ) . '"><i class="cooked-icon cooked-icon-' . esc_attr( $tab['icon'] ) . '"></i>' . esc_attr( $tab['name'] ) . '</a></li>';
            ++$cooked_tab_counter;
            endforeach;
            echo '</ul>';
        ?>

            <?php settings_errors(); ?>

            <div id="cooked_recipe_settings" class="cooked-settings-form-wrapper">
                    <input type="hidden" name="cooked_import_saved" value="true" />

                    <?php settings_fields( 'cooked_import_group' ); ?>

                    <div class="cooked-settings-tab-content-wrapper">
                        <?php
                        $cooked_tab_counter = 1;

                        foreach ( $cooked_settings_tabs_fields as $cooked_tab_slug => $tab ) :
                            echo '<div id="cooked-settings-tab-content-' . esc_attr( $cooked_tab_slug ) . '" class="cooked-settings-tab-content">';

                                // Add a hidden H2 tag for the messages, if any, to show up below it.
                            if ( 1 === $cooked_tab_counter ) :
                                echo '<h2 style="display:none;"></h2>';
                            endif;
                            foreach ( $tab['fields'] as $cooked_name => $cooked_field ) :
                                $cooked_notitle                 = false;
                                $cooked_conditional_requirement = '';

                                $cooked_class         = isset( $cooked_field['class'] ) ? ' ' . $cooked_field['class'] : '';
                                $cooked_current_val   = isset( $_cooked_settings[ $cooked_name ] ) ? $_cooked_settings[ $cooked_name ] : null;
                                $cooked_field_type    = 'field_' . esc_attr( $cooked_field['type'] );
                                $cooked_field_options = isset( $cooked_field['options'] ) ? $cooked_field['options'] : false;
                                $cooked_field_options = ! $cooked_field_options ? ( isset( $cooked_field['placeholder'] ) ? $cooked_field['placeholder'] : $cooked_field_options ) : $cooked_field_options;
                                $cooked_color         = isset( $cooked_field['color'] ) && $cooked_field['color'] ? $cooked_field['color'] : false;

                                if ( method_exists( $Cooked_Import, $cooked_field_type ) ) :

                                    if ( 'misc_button' === $cooked_field['type'] || 'nonce' === $cooked_field['type'] ) :
                                        $cooked_notitle       = true;
                                        $cooked_field_options = isset( $cooked_field['title'] ) ? $cooked_field['title'] : false;
                                        endif;

                                    if ( isset( $cooked_field['conditional_requirement'] ) && $cooked_field['conditional_requirement'] ) :
                                        if ( is_array( $cooked_field['conditional_requirement'] ) ) :
                                            $cooked_conditional_requirement = ' data-cooked-condition="' . esc_attr( implode( ' ', $cooked_field['conditional_requirement'] ) ) . '"';
                                            else :
                                                $cooked_conditional_requirement = ' data-cooked-condition="' . esc_attr( $cooked_field['conditional_requirement'] ) . '"';
                                            endif;
                                        endif;

                                    echo '<div' . wp_kses( $cooked_conditional_requirement, array() ) . ' class="recipe-setting-block ' . esc_attr( $cooked_field['type'] ) . ' cooked-bm-25' . esc_attr( $cooked_class ) . '">';
                                        echo ! $cooked_notitle ? '<h3 class="cooked-settings-title" id="' . esc_attr( Cooked_Settings::title_id( $cooked_name ) ) . '">' . wp_kses_post( $cooked_field['title'] ) . '</h3>' : '';
                                        echo isset( $cooked_field['desc'] ) && $cooked_field['desc'] ? '<p>' . wp_kses_post( $cooked_field['desc'] ) . '</p>' : '';
                                        $Cooked_Import->$cooked_field_type( $cooked_name, $cooked_field_options, $cooked_color, $cooked_field );
                                    echo '</div>';

                                    endif;

                                endforeach;
                                ++$cooked_tab_counter;

                            echo '</div>';
                        endforeach;
                        ?>

                    </div>

            </div>

            <?php
            if ( COOKED_DEV ) :
                Cooked_Functions::wpml_xml( $cooked_settings_tabs_fields );
            endif;
            ?>

        </div>
        </form>
    </div>
</div>
