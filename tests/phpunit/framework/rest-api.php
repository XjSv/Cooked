<?php
/**
 * Stubs of the REST API.
 */

function register_rest_field( $object_type, $attribute, $args = [] ) {
    $GLOBALS['_cooked_test_rest_fields'][ $object_type ][ $attribute ] = $args;
}

function wp_check_post_lock( $post_id ) {
    return $GLOBALS['_cooked_test_post_lock'] ?? false;
}

class WP_REST_Response {
    public $data;
    public $status;

    public function __construct( $data = null, $status = 200 ) {
        $this->data   = $data;
        $this->status = $status;
    }
}
