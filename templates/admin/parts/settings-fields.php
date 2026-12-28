<?php
/**
 * Settings fields: one .cooked-settings-tab-content per settings tab, each field a row (heading
 * and description beside the control). Shared by the new layout (frame/settings.php), where the
 * admin app shows one section at a time, and the classic layout (classic/settings.php).
 *
 * Expects $cooked_settings (Cooked_Settings) and $cooked_settings_tabs_fields
 * (Cooked_Settings::tabs_fields()) from the including template.
 *
 * @package     Cooked
 * @subpackage  Admin
 * @since       2.0.0
 */

defined( 'ABSPATH' ) || exit;

global $_cooked_settings;

$cooked_stacked_types = [ 'html', 'permalink_field', 'migrate_button', 'misc_button' ];
// Settings whose value was not kept on the last save: their rows are marked.
$cooked_rejected_fields = Cooked_Settings::rejected_fields();

foreach ( $cooked_settings_tabs_fields as $cooked_tab_slug => $tab ) :
    echo '<div id="cooked-settings-tab-content-' . esc_attr( $cooked_tab_slug ) . '" class="cooked-settings-tab-content">';

    $cooked_open_group = '';

    foreach ( $tab['fields'] as $cooked_name => $cooked_field ) :

        // A nonce is a hidden input: no row of its own.
        if ( isset( $cooked_field['type'] ) && 'nonce' === $cooked_field['type'] ) :
            $cooked_settings->field_nonce( $cooked_name );
            continue;
        endif;

        $cooked_group = isset( $cooked_field['group'], $tab['groups'][ $cooked_field['group'] ] ) ? $cooked_field['group'] : '';
        if ( $cooked_group !== $cooked_open_group ) :
            echo $cooked_open_group ? '</div>' : '';
            if ( $cooked_group ) :
                $cooked_group_id = 'cooked-settings-group-' . $cooked_group;
                echo '<div class="cooked-settings-group" role="group" aria-labelledby="' . esc_attr( $cooked_group_id ) . '">';
                echo '<div class="cooked-settings-group-head">';
                echo '<div class="cooked-settings-group-title" id="' . esc_attr( $cooked_group_id ) . '">' . esc_html( $tab['groups'][ $cooked_group ]['title'] ) . '</div>';
                echo '<div class="cooked-settings-desc">' . wp_kses_post( $tab['groups'][ $cooked_group ]['desc'] ) . '</div>';
                echo '</div>';
            endif;
            $cooked_open_group = $cooked_group;
        endif;

        $cooked_notitle                 = false;
        $cooked_conditional_requirement = '';
        $cooked_has_desc                = isset( $cooked_field['desc'] ) && $cooked_field['desc'] && empty( $cooked_field['desc_in_field'] );

        $cooked_class         = ( isset( $cooked_field['class'] ) ? ' ' . $cooked_field['class'] : '' );
        $cooked_current_val   = ( isset( $_cooked_settings[ $cooked_name ] ) ? $_cooked_settings[ $cooked_name ] : null );
        $cooked_field_type    = 'field_' . esc_attr( $cooked_field['type'] );
        $cooked_field_hook    = 'cooked_settings_field_' . sanitize_key( $cooked_field['type'] );
        $cooked_has_renderer  = method_exists( $cooked_settings, $cooked_field_type );
        $cooked_field_options = ( isset( $cooked_field['options'] ) ? $cooked_field['options'] : false );
        $cooked_field_options = ( ! $cooked_field_options ? ( isset( $cooked_field['placeholder'] ) ? $cooked_field['placeholder'] : $cooked_field_options ) : $cooked_field_options );
        $cooked_color         = ( isset( $cooked_field['color'] ) && $cooked_field['color'] ? $cooked_field['color'] : false );

        // Types without a field_*() renderer are drawn by whatever hooks their action.
        if ( $cooked_has_renderer || has_action( $cooked_field_hook ) ) :

            if ( 'misc_button' === $cooked_field['type'] ) :
                $cooked_notitle       = true;
                $cooked_field_options = ( isset( $cooked_field['title'] ) ? $cooked_field['title'] : false );
                endif;

            if ( isset( $cooked_field['conditional_requirement'] ) && $cooked_field['conditional_requirement'] ) :
                if ( is_array( $cooked_field['conditional_requirement'] ) ) :
                    $cooked_conditional_requirement = ' data-cooked-condition="' . esc_attr( implode( ' ', $cooked_field['conditional_requirement'] ) ) . '"';
                    else :
                        $cooked_conditional_requirement = ' data-cooked-condition="' . esc_attr( $cooked_field['conditional_requirement'] ) . '"';
                    endif;
                endif;

            // Long and grouped fields read better on one full-width row; short fields
            // pair the heading with its control.
            $cooked_is_stacked = $cooked_notitle
                || in_array( $cooked_field['type'], $cooked_stacked_types, true )
                || ( in_array( $cooked_field['type'], [ 'checkboxes', 'radio' ], true ) && is_array( $cooked_field_options ) && count( $cooked_field_options ) > 2 );

            echo '<div' . wp_kses( $cooked_conditional_requirement, array() ) . ' class="recipe-setting-block cooked-setting-row ' . esc_attr( $cooked_field['type'] ) . ( $cooked_is_stacked ? ' is-stacked' : '' ) . ( in_array( $cooked_name, $cooked_rejected_fields, true ) ? ' has-error' : '' ) . esc_attr( $cooked_class ) . '">';
            // The grid lives on an inner wrapper: conditional fields toggle the row's display.
            echo '<div class="cooked-setting-row-inner">';
            if ( ! $cooked_notitle || $cooked_has_desc ) :
                echo '<div class="cooked-setting-head">';
                echo ( ! $cooked_notitle ? '<h3 class="cooked-settings-title" id="' . esc_attr( Cooked_Settings::title_id( $cooked_name ) ) . '">' . wp_kses_post( $cooked_field['title'] ) . '</h3>' : '' );
                echo ( $cooked_has_desc ? '<div class="cooked-settings-desc">' . wp_kses_post( $cooked_field['desc'] ) . '</div>' : '' );
                echo '</div>';
            endif;
            echo '<div class="cooked-setting-control">';
            if ( $cooked_has_renderer ) :
                $cooked_settings->$cooked_field_type( $cooked_name, $cooked_field_options, $cooked_color, $cooked_field );
                // Optional extra output under the control (e.g. Admin Screens' Compare button).
                if ( ! empty( $cooked_field['after_control'] ) && is_callable( $cooked_field['after_control'] ) ) :
                    call_user_func( $cooked_field['after_control'], $cooked_name, $cooked_field );
                endif;
            else :
                /**
                 * Renders a settings field of a type Cooked has no renderer for.
                 *
                 * @since 2.0.0
                 * @param string               $cooked_name        Setting key.
                 * @param array<string, mixed> $cooked_field       Field definition.
                 * @param mixed                $cooked_current_val Saved value, or null.
                 */
                do_action( $cooked_field_hook, $cooked_name, $cooked_field, $cooked_current_val ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Always starts with cooked_.
            endif;
            echo '</div>';
            echo '</div>';
            echo '</div>';

            endif;

        endforeach;

    echo $cooked_open_group ? '</div>' : '';
    echo '</div>';
endforeach;

// The classic layout and the setup wizard have no Developer tab.
if ( COOKED_DEV && ! Cooked_Admin_Enqueues::use_classic_ui() && ! isset( $cooked_setup_step ) ) :
    echo '<div id="cooked-settings-tab-content-developer" class="cooked-settings-tab-content">';
    Cooked_Functions::wpml_xml( $cooked_settings_tabs_fields );
    echo '</div>';
endif;
