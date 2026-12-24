<?php
/**
 * Stubs of the WordPress Abilities API. Not in bootstrap.php, so that a test can run without it.
 */

function wp_register_ability_category( $slug, $args ) {
    $GLOBALS['_cooked_test_ability_categories'][ $slug ] = $args;
}

function wp_register_ability( $name, $args ) {
    $GLOBALS['_cooked_test_abilities'][ $name ] = $args;
}
