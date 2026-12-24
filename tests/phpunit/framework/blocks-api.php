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

function get_block_wrapper_attributes() {
    return 'class="wp-block"';
}

function generate_block_asset_handle( $block_name, $field_name ) {
    return str_replace( '/', '-', $block_name ) . ( 'editorScript' === $field_name ? '-editor-script' : '' );
}

function wp_set_script_translations( $handle, $domain = 'default', $path = '' ) {
    $GLOBALS['_cooked_test_script_translations'][ $handle ] = [ $domain, $path ];
}

function is_preview() {
    return ! empty( $GLOBALS['_cooked_test_is_preview'] );
}
