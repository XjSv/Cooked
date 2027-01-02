<?php
/**
 * Stubs of the WordPress functions that register blocks.
 */

function wp_register_block_metadata_collection( $path, $manifest ) {
    $GLOBALS['_cooked_test_block_collection'] = [ $path, $manifest ];
}

function register_block_type_from_metadata( $folder, $args = [] ) {
    $GLOBALS['_cooked_test_blocks'][ $folder ] = $args;
}

function get_block_wrapper_attributes( $extra = [] ) {
    $class = trim( 'wp-block ' . ( $extra['class'] ?? '' ) );

    return ( isset( $extra['id'] ) ? 'id="' . $extra['id'] . '" ' : '' ) . 'class="' . $class . '"';
}

function wp_set_script_translations( $handle, $domain = 'default', $path = '' ) {
    $GLOBALS['_cooked_test_script_translations'][ $handle ] = [ $domain, $path ];
}

function wp_style_add_data() {
    return true;
}

function is_preview() {
    return ! empty( $GLOBALS['_cooked_test_is_preview'] );
}
