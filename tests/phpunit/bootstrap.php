<?php
/**
 * PHPUnit Bootstrap for Cooked Plugin
 *
 * Stubs WordPress functions so that plugin classes can be loaded
 * and pure-logic methods can be tested without a WordPress environment.
 *
 * @package Cooked
 * @subpackage Tests
 */

define( 'ABSPATH', __DIR__ . '/../../' );
define( 'COOKED_DIR', __DIR__ . '/../../' );
define( 'WP_LANG_DIR', sys_get_temp_dir() . '/cooked-test-languages' );
define( 'COOKED_VERSION', '1.16.0' );
define( 'COOKED_REQUIRES_PRO', '2.0.0' );
define( 'COOKED_DEV', false );
define( 'COOKED_URL', 'http://example.com/wp-content/plugins/cooked/' );
define( 'COOKED_FOLDER', 'cooked' );
define( 'COOKED_PLUGIN_FILE', COOKED_DIR . 'cooked.php' );
define( 'OBJECT', 'OBJECT' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'WEEK_IN_SECONDS', 604800 );
define( 'KB_IN_BYTES', 1024 );

/**
 * Translation stubs
 */
function __( $text, $domain = 'default' ) { return $GLOBALS['_cooked_test_translations'][ determine_locale() ][ $text ] ?? $text; }
function _x( $text, $context, $domain = 'default' ) { return __( $text, $domain ); }
function _n( $single, $plural, $number, $domain = 'default' ) { return $number <= 1 ? $single : $plural; }
function _e( $text, $domain = 'default' ) { echo $text; }
function esc_html__( $text, $domain = 'default' ) { return $text; }
function esc_html_e( $text, $domain = 'default' ) { echo $text; }
function esc_html_x( $text, $context, $domain = 'default' ) { return $text; }
function esc_attr_x( $text, $context, $domain = 'default' ) { return $text; }
function esc_attr__( $text, $domain = 'default' ) { return $text; }
function esc_attr_e( $text, $domain = 'default' ) { echo $text; }

/**
 * Filter and action stubs
 */
$GLOBALS['_cooked_test_filters'] = [];

function apply_filters( $tag, $value, ...$args ) {
    if ( empty( $GLOBALS['_cooked_test_filters'][ $tag ] ) ) {
        return $value;
    }

    ksort( $GLOBALS['_cooked_test_filters'][ $tag ] );

    foreach ( $GLOBALS['_cooked_test_filters'][ $tag ] as $callbacks ) {
        foreach ( $callbacks as $callback ) {
            $value = call_user_func_array( $callback, array_merge( [ $value ], $args ) );
        }
    }

    return $value;
}

function apply_filters_deprecated( $tag, $args, $version, $replacement = '', $message = '' ) {
    return apply_filters( $tag, ...$args );
}

function add_filter( $tag, $callback, $priority = 10, $accepted_args = 1 ) {
    $GLOBALS['_cooked_test_filters'][ $tag ][ $priority ][] = $callback;
    return true;
}

function remove_filter( $tag, $callback, $priority = 10 ) {
    if ( empty( $GLOBALS['_cooked_test_filters'][ $tag ][ $priority ] ) ) {
        return false;
    }

    foreach ( $GLOBALS['_cooked_test_filters'][ $tag ][ $priority ] as $index => $registered_callback ) {
        if ( $registered_callback === $callback ) {
            unset( $GLOBALS['_cooked_test_filters'][ $tag ][ $priority ][ $index ] );
            return true;
        }
    }

    return false;
}

function add_action( $tag, $callback, $priority = 10, $accepted_args = 1 ) {
    $GLOBALS['_cooked_test_actions'][ $tag ][ $priority ][] = $callback;
    return true;
}
function do_action( $tag, ...$args ) {
    if ( empty( $GLOBALS['_cooked_test_actions'][ $tag ] ) ) {
        return;
    }
    ksort( $GLOBALS['_cooked_test_actions'][ $tag ] );
    foreach ( $GLOBALS['_cooked_test_actions'][ $tag ] as $callbacks ) {
        foreach ( $callbacks as $callback ) {
            call_user_func_array( $callback, $args );
        }
    }
}
function remove_action( $tag, $callback, $priority = 10 ) {
    if ( empty( $GLOBALS['_cooked_test_actions'][ $tag ][ $priority ] ) ) {
        return true;
    }
    foreach ( $GLOBALS['_cooked_test_actions'][ $tag ][ $priority ] as $index => $registered_callback ) {
        if ( $registered_callback === $callback ) {
            unset( $GLOBALS['_cooked_test_actions'][ $tag ][ $priority ][ $index ] );
        }
    }
    return true;
}

/**
 * Option stubs
 */
$GLOBALS['_cooked_test_options'] = [];

function get_option( $option, $default = false ) {
    return isset( $GLOBALS['_cooked_test_options'][ $option ] )
        ? $GLOBALS['_cooked_test_options'][ $option ]
        : $default;
}

function wp_cache_get( $key, $group = '', $force = false, &$found = null ) {
    return false;
}

function wp_cache_delete( $key, $group = '' ) {
    return true;
}

function wp_cache_delete_multiple( array $keys, $group = '' ) {
    $GLOBALS['_cooked_test_cache_deleted'][ $group ] = $keys;
    return array_fill_keys( $keys, true );
}

function wp_cache_set_posts_last_changed() {}

function is_multisite() {
    return ! empty( $GLOBALS['_cooked_test_is_multisite'] );
}

function get_site_option( $option, $default = false ) {
    return isset( $GLOBALS['_cooked_test_site_options'][ $option ] ) ? $GLOBALS['_cooked_test_site_options'][ $option ] : $default;
}

function get_network_option( $network_id, $option, $default_value = false ) {
    return $GLOBALS['_cooked_test_network_options'][ $network_id ][ $option ] ?? $default_value;
}

function get_sites( $args = [] ) {
    $GLOBALS['_cooked_test_get_sites_args'] = $args;
    $sites = $GLOBALS['_cooked_test_sites'] ?? [];
    return 'DESC' === ( $args['order'] ?? 'ASC' ) ? array_reverse( $sites ) : $sites;
}

function delete_blog_option( $id, $option ) {
    unset( $GLOBALS['_cooked_test_blog_options'][ $id ][ $option ] );
    return true;
}

function get_current_blog_id() {
    return isset( $GLOBALS['_cooked_test_blog_id'] ) ? (int) $GLOBALS['_cooked_test_blog_id'] : 1;
}

// Each site has its own options; the current site's are in _cooked_test_options.
function switch_to_blog( $new_blog_id ) {
    $GLOBALS['_cooked_test_blog_stack'][] = get_current_blog_id();
    _cooked_test_swap_blog( $new_blog_id );
    return true;
}

function restore_current_blog() {
    if ( empty( $GLOBALS['_cooked_test_blog_stack'] ) ) {
        return false;
    }
    _cooked_test_swap_blog( array_pop( $GLOBALS['_cooked_test_blog_stack'] ) );
    return true;
}

function _cooked_test_swap_blog( $blog_id ) {
    $GLOBALS['_cooked_test_blog_options'][ get_current_blog_id() ] = $GLOBALS['_cooked_test_options'];

    $GLOBALS['_cooked_test_options'] = $GLOBALS['_cooked_test_blog_options'][ $blog_id ] ?? [];
    $GLOBALS['_cooked_test_blog_id'] = $blog_id;
}

// Options in _cooked_test_locked_options cannot be written or deleted, as when the query fails.
function update_option( $option, $value, $autoload = null ) {
    if ( in_array( $option, $GLOBALS['_cooked_test_locked_options'] ?? [], true ) ) {
        return false;
    }
    $old = isset( $GLOBALS['_cooked_test_options'][ $option ] )
        ? $GLOBALS['_cooked_test_options'][ $option ]
        : false;
    $value = apply_filters( "sanitize_option_{$option}", $value, $option, $value );
    $GLOBALS['_cooked_test_options'][ $option ] = $value;
    do_action( "update_option_{$option}", $old, $value, $option );
    return true;
}

function add_option( $option, $value = '', $deprecated = '', $autoload = 'yes' ) {
    if ( array_key_exists( $option, $GLOBALS['_cooked_test_options'] ) ) {
        return false;
    }

    $GLOBALS['_cooked_test_options'][ $option ] = $value;
    do_action( "add_option_{$option}", $option, $value );
    return true;
}

function delete_option( $option ) {
    if ( in_array( $option, $GLOBALS['_cooked_test_locked_options'] ?? [], true ) || ! isset( $GLOBALS['_cooked_test_options'][ $option ] ) ) {
        return false;
    }
    unset( $GLOBALS['_cooked_test_options'][ $option ] );
    do_action( "delete_option_{$option}", $option );
    return true;
}

/**
 * Formatting and escaping stubs
 */
function number_format_i18n( $number, $decimals = 0 ) {
    $format = $GLOBALS['wp_locale']->number_format ?? [ 'decimal_point' => '.', 'thousands_sep' => '' ];
    return number_format( $number, $decimals, $format['decimal_point'], $format['thousands_sep'] );
}
function esc_html( $text ) { return htmlspecialchars( $text ?? '', ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $text ) { return htmlspecialchars( $text ?? '', ENT_QUOTES, 'UTF-8' ); }
function esc_url( $url ) { return filter_var( $url, FILTER_SANITIZE_URL ); }
function esc_url_raw( $url ) { return filter_var( $url, FILTER_SANITIZE_URL ); }
function wp_kses_post( $data ) { return $data; }
function wp_kses_no_null( $content, $options = null ) { return preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $content ); }
function get_post_status_object( $status ) {
    return 'missing' === $status ? null : (object) [
        'name'     => $status,
        'public'   => 'publish' === $status,
        'internal' => in_array( $status, [ 'trash', 'auto-draft' ], true ),
    ];
}
function is_post_publicly_viewable( $post = null ) { return 'publish' === get_post( $post )->post_status; }
function esc_textarea( $text ) { return htmlspecialchars( $text ?? '', ENT_QUOTES, 'UTF-8' ); }
function wp_editor( $content, $editor_id, $settings = [] ) {
    echo '<textarea id="' . esc_attr( $editor_id ) . '">' . $content . '</textarea>';
}
function sanitize_key( $key ) { return strtolower( preg_replace( '/[^a-zA-Z0-9_\-]/', '', $key ) ); }
function sanitize_html_class( $classname, $fallback = '' ) { $clean = preg_replace( '/%[a-fA-F0-9][a-fA-F0-9]|[^A-Za-z0-9_-]/', '', (string) $classname ); return '' === $clean ? $fallback : $clean; }
function sanitize_title( $title ) { return strtolower( preg_replace( '/[^a-zA-Z0-9_\-]/', '-', $title ) ); }
function sanitize_title_with_dashes( $title, $raw_title = '', $context = 'display' ) { return strtolower( preg_replace( '/[^a-zA-Z0-9_\-]/', '-', $title ) ); }
function absint( $maybeint ) { return abs( (int) $maybeint ); }
function sanitize_text_field( $str ) { return strip_tags( $str ); }

/**
 * Path and URL stubs
 */
function plugin_dir_path( $file ) { return trailingslashit( dirname( $file ) ); }
function plugin_basename( $file ) { return 'cooked/cooked.php'; }
function admin_url( $path = '' ) { return 'http://example.com/wp-admin/' . ltrim( $path, '/' ); }
function network_admin_url( $path = '' ) { return is_multisite() ? 'http://example.com/wp-admin/network/' . ltrim( $path, '/' ) : admin_url( $path ); }
function get_home_url() { return 'http://example.com/'; }
function get_template_directory() { return '/fake/theme/dir'; }
function get_stylesheet_directory() { return '/fake/theme/dir'; }
function get_theme_root() { return dirname( $GLOBALS['_cooked_test_theme_dirs'][0] ?? '/fake/theme' ); }
function trailingslashit( $string ) { return rtrim( $string, '/' ) . '/'; }
function user_trailingslashit( $url, $type_of_url = '' ) { return trailingslashit( $url ); }
function untrailingslashit( $string ) { return rtrim( $string, '/' ); }

/**
 * Localization stubs
 */
function get_locale() { return $GLOBALS['_cooked_test_switched_locale'] ?? $GLOBALS['_cooked_test_locale'] ?? 'en_US'; }
function determine_locale() { return $GLOBALS['_cooked_test_switched_locale'] ?? $GLOBALS['_cooked_test_user_locale'] ?? get_locale(); }
function switch_to_locale( $locale ) {
    if ( determine_locale() === $locale || ! isset( $GLOBALS['_cooked_test_translations'][ $locale ] ) ) {
        return false;
    }
    $GLOBALS['_cooked_test_switched_locale'] = $locale;
    return true;
}
function restore_previous_locale() {
    unset( $GLOBALS['_cooked_test_switched_locale'] );
    return determine_locale();
}
function load_textdomain( $domain, $mofile ) {
    $GLOBALS['_cooked_test_loaded_mofiles'][] = $mofile;
    return true;
}
function load_plugin_textdomain( $domain, $deprecated, $plugin_rel_path ) { return true; }

/**
 * Content formatting stubs
 */
function wpautop( $pee, $br = true ) { return $pee; }
function make_clickable( $text ) { return $text; }
$GLOBALS['_cooked_test_settings_errors'] = [];
function add_settings_error( $setting, $code, $message, $type = 'error' ) {
    $GLOBALS['_cooked_test_settings_errors'][] = [ 'setting' => $setting, 'code' => $code, 'message' => $message, 'type' => $type ];
}
function get_settings_errors( $setting = '' ) {
    return array_values( array_filter( $GLOBALS['_cooked_test_settings_errors'], function ( $error ) use ( $setting ) {
        return '' === $setting || $error['setting'] === $setting;
    } ) );
}
function sanitize_hex_color( $color ) { if ( '' === $color ) { return ''; } return preg_match( '|^#([A-Fa-f0-9]{3}){1,2}$|', $color ) ? $color : null; }
function is_serialized( $data ) { return is_string( $data ) && ( 'N;' === trim( $data ) || (bool) preg_match( '/^[aOsbidC]:/', trim( $data ) ) ); }
function wp_check_invalid_utf8( $text, $strip = false ) { return 1 === preg_match( '/^./us', $text ) ? $text : ''; }
function wp_unslash( $value ) { return is_array( $value ) ? array_map( 'wp_unslash', $value ) : ( is_string( $value ) ? stripslashes( $value ) : $value ); }
function rest_sanitize_boolean( $value ) {
    if ( is_bool( $value ) ) {
        return $value;
    }
    if ( is_string( $value ) ) {
        $value = strtolower( $value );
        if ( in_array( $value, [ 'false', '0', 'no', 'off', '' ], true ) ) {
            return false;
        }
    }
    return (bool) $value;
}

/**
 * Shortcode stubs
 */
function get_shortcode_regex( $tagnames = null ) { return '\[(\[?)(cooked-info)\b([^\]]*)\](?:([^\[]+)?(?:\[(\/)\2\])?)(\]?)'; }
function shortcode_parse_atts( $text ) {
    $atts = [];
    $pattern = '/(\w+)\s*=\s*"([^"]*)"|(\w+)\s*=\s*\'([^\']*)\'/';
    if ( preg_match_all( $pattern, $text, $matches, PREG_SET_ORDER ) ) {
        foreach ( $matches as $m ) {
            $atts[ $m[1] ?: $m[3] ] = $m[2] ?: $m[4];
        }
    }
    return $atts;
}
function get_comment_delimited_block_content( $block_name, $block_attributes, $block_content ) {
    return '<!-- wp:' . $block_name . ' ' . ( $block_attributes ? json_encode( $block_attributes, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . ' ' : '' ) . ( '' === $block_content ? '/-->' : '-->' . $block_content . '<!-- /wp:' . $block_name . ' -->' );
}
function do_shortcode( $content ) {
    if ( isset( $GLOBALS['_cooked_test_do_shortcode'] ) && is_callable( $GLOBALS['_cooked_test_do_shortcode'] ) ) {
        return call_user_func( $GLOBALS['_cooked_test_do_shortcode'], $content );
    }
    return $content;
}
function shortcode_atts( $pairs, $atts, $shortcode = '' ) {
    $atts = (array) $atts;
    $out  = [];
    foreach ( $pairs as $name => $default ) {
        $out[ $name ] = array_key_exists( $name, $atts ) ? $atts[ $name ] : $default;
    }
    return $out;
}
function strip_shortcodes( $content ) {
    return preg_replace( '/\[[^\]]+\]/', '', $content );
}
function do_shortcode_tag( $m ) {
    return call_user_func( $GLOBALS['_cooked_test_shortcode_tag'], $m );
}
function shortcode_unautop( $content ) {
    return $content;
}
function shortcode_exists( $tag ) {
    return isset( $GLOBALS['_cooked_test_shortcodes'][ $tag ] ) && $GLOBALS['_cooked_test_shortcodes'][ $tag ];
}
function add_shortcode( $tag, $callback ) {
    return true;
}

/**
 * Post and attachment stubs
 */
function wp_get_attachment_image( $attachment_id, $size = 'thumbnail', $icon = false, $attr = [] ) {
    $GLOBALS['_cooked_test_attachment_image_calls'][] = [
        'attachment_id' => $attachment_id,
        'size'          => $size,
        'icon'          => $icon,
        'attr'          => $attr,
    ];
    if ( ! wp_attachment_is_image( $attachment_id ) ) {
        return '';
    }
    if ( isset( $GLOBALS['_cooked_test_attachment_image_html'] ) ) {
        return $GLOBALS['_cooked_test_attachment_image_html'];
    }
    return $attachment_id ? '<img src="http://example.com/image-' . (int) $attachment_id . '.jpg" class="size-' . ( is_array( $size ) ? implode( 'x', $size ) : $size ) . '" />' : '';
}
function get_the_title( $post_id = 0 ) {
    if ( is_object( $post_id ) && isset( $post_id->post_title ) ) {
        return $post_id->post_title;
    }
    if ( ! $post_id && isset( $GLOBALS['post'] ) ) {
        $post_id = $GLOBALS['post'];
        if ( is_object( $post_id ) && isset( $post_id->post_title ) ) {
            return $post_id->post_title;
        }
        $post_id = is_object( $post_id ) ? $post_id->ID : $post_id;
    }
    if ( isset( $GLOBALS['_cooked_test_titles'][ $post_id ] ) ) {
        return $GLOBALS['_cooked_test_titles'][ $post_id ];
    }
    return 'Test Recipe';
}
function get_permalink( $post_id = 0 ) {
    $id = is_object( $post_id ) ? $post_id->ID : $post_id;
    return $GLOBALS['_cooked_test_permalinks'][ $id ] ?? 'http://example.com/recipe/' . (int) $id . '/';
}
function has_post_thumbnail( $post_id = 0 ) { return ! empty( $GLOBALS['_cooked_test_thumbnails'][ is_object( $post_id ) ? $post_id->ID : $post_id ] ); }
function post_type_supports( $post_type, $feature ) { return true; }
function current_theme_supports( $feature, ...$args ) { return $GLOBALS['_cooked_test_theme_support'] ?? true; }
function get_the_post_thumbnail( $post_id = 0, $size = 'post-thumbnail', $attr = [] ) { return ''; }
function get_the_post_thumbnail_url( $post_id = 0, $size = 'post-thumbnail' ) { return has_post_thumbnail( $post_id ) ? 'http://example.com/thumbnail.jpg' : false; }
function get_post( $post_id = null, $output = OBJECT, $filter = 'raw' ) {
    if ( null === $post_id && isset( $GLOBALS['post'] ) ) {
        return $GLOBALS['post'];
    }
    if ( is_object( $post_id ) ) {
        return $post_id;
    }
    if ( isset( $GLOBALS['_cooked_test_posts'][ $post_id ] ) ) {
        return $GLOBALS['_cooked_test_posts'][ $post_id ];
    }

    return (object) [
        'ID' => $post_id,
        'post_title' => 'Test Recipe',
        'post_excerpt' => '',
        'post_author' => 1,
        'post_status' => 'publish',
        'post_type' => 'cp_recipe',
        'post_name' => 'test-recipe',
        'post_content' => '',
    ];
}
function get_page_by_path( $page_path, $output = OBJECT, $post_type = 'page' ) {
    foreach ( $GLOBALS['_cooked_test_posts'] ?? [] as $post ) {
        if ( isset( $post->post_name ) && $page_path === $post->post_name && in_array( $post->post_type, (array) $post_type, true ) ) {
            return $post;
        }
    }
    return null;
}
function get_post_field( $field, $post = null ) { return $GLOBALS['_cooked_test_posts'][ $post ]->$field ?? ''; }
function get_post_meta( $post_id, $key = '', $single = false ) {
    if ( $key !== '' && isset( $GLOBALS['_cooked_test_post_meta'][ $post_id ][ $key ] ) ) {
        $value = $GLOBALS['_cooked_test_post_meta'][ $post_id ][ $key ];
        return $single ? $value : (array) $value;
    }
    if ( $key === '' && isset( $GLOBALS['_cooked_test_post_meta'][ $post_id ] ) ) {
        return $GLOBALS['_cooked_test_post_meta'][ $post_id ];
    }
    return [];
}
function wp_update_post( $postarr = [], $wp_error = false, $fire_after_hooks = true ) {
    $postarr = wp_unslash( $postarr ); // As WordPress does before saving.
    $GLOBALS['_cooked_test_updated_posts'][] = $postarr;
    if ( isset( $GLOBALS['_cooked_test_on_update_post'] ) ) {
        call_user_func( $GLOBALS['_cooked_test_on_update_post'], $postarr );
    }
    return isset( $postarr['ID'] ) ? $postarr['ID'] : 0;
}

/**
 * Query stubs
 */
function get_query_var( $var, $default = '' ) {
    return isset( $GLOBALS['_cooked_test_query_vars'][ $var ] ) ? $GLOBALS['_cooked_test_query_vars'][ $var ] : $default;
}
function set_query_var( $var, $value ) {
    $GLOBALS['_cooked_test_query_vars'][ $var ] = $value;
}
function add_query_arg( $args, $url = '' ) {
    if ( is_array( $args ) ) {
        $query = urldecode( http_build_query( $args ) ); // WordPress does not encode the values.
        return $url . ( strpos( $url, '?' ) === false ? '?' : '&' ) . $query;
    }
    return $url;
}
function get_pagenum_link( $page ) { return 'http://example.com/page/' . $page; }
function paginate_links( $args = '' ) {
    $GLOBALS['_cooked_test_paginate_args'] = $args;
    return '<div class="page-numbers">1 2 3</div>';
}

/**
 * User stubs
 */
function set_transient( $transient, $value, $expiration = 0 ) {
    if ( ! empty( $GLOBALS['_cooked_test_set_transient_fails'] ) ) {
        return false;
    }
    if ( isset( $GLOBALS['_cooked_test_transients'] ) && is_array( $GLOBALS['_cooked_test_transients'] ) ) {
        $GLOBALS['_cooked_test_transients'][ $transient ] = $value;
        $GLOBALS['_cooked_test_transient_sets'][] = $transient;
        $GLOBALS['_cooked_test_transient_expirations'][ $transient ] = $expiration;
    }
    return true;
}
function get_transient( $transient ) {
    if ( isset( $GLOBALS['_cooked_test_transients'] ) && is_array( $GLOBALS['_cooked_test_transients'] ) && array_key_exists( $transient, $GLOBALS['_cooked_test_transients'] ) ) {
        return $GLOBALS['_cooked_test_transients'][ $transient ];
    }
    return false;
}
function delete_transient( $transient ) {
    unset( $GLOBALS['_cooked_test_transients'][ $transient ] );
    return true;
}

/**
 * Taxonomy stubs
 */
function term_exists( $term, $taxonomy = '', $parent = null ) {
    foreach ( isset( $GLOBALS['_cooked_test_terms'] ) ? $GLOBALS['_cooked_test_terms'] : [] as $stored ) {
        if ( $taxonomy && isset( $stored->taxonomy ) && $stored->taxonomy !== $taxonomy ) {
            continue;
        }

        $matches = false;
        if ( is_int( $term ) ) {
            $matches = isset( $stored->term_id ) && (int) $stored->term_id === $term;
        } elseif ( isset( $stored->slug ) && (string) $stored->slug === (string) $term ) {
            $matches = true;
        }

        if ( ! $matches ) {
            continue;
        }

        if ( $taxonomy ) {
            return [
                'term_id'          => (string) $stored->term_id,
                'term_taxonomy_id' => (string) $stored->term_id,
            ];
        }

        return (string) $stored->term_id;
    }

    return null;
}
function get_term_by( $field, $value, $taxonomy = '', $output = OBJECT, $filter = 'raw' ) {
    foreach ( isset( $GLOBALS['_cooked_test_terms'] ) ? $GLOBALS['_cooked_test_terms'] : [] as $term ) {
        if ( $taxonomy && $term->taxonomy !== $taxonomy ) {
            continue;
        }
        if ( ( $field === 'id' || $field === 'term_id' ) && (int) $term->term_id === (int) $value ) {
            return $term;
        }
        if ( $field === 'slug' && $term->slug === $value ) {
            return $term;
        }
        if ( $field === 'name' && $term->name === $value ) {
            return $term;
        }
    }
    return false;
}
function get_term( $term, $taxonomy = '' ) {
    if ( is_object( $term ) ) {
        return $term;
    }
    return get_term_by( 'id', $term, $taxonomy );
}
function get_term_link( $term, $taxonomy = '' ) {
    $term_obj = is_object( $term ) ? $term : get_term( $term, $taxonomy );
    $slug = $term_obj && isset( $term_obj->slug ) ? $term_obj->slug : $term;
    return 'http://example.com/term/' . $slug . '/';
}
function get_terms( $args = [], $deprecated = '' ) {
    $GLOBALS['_cooked_test_get_terms_calls'] = isset( $GLOBALS['_cooked_test_get_terms_calls'] ) ? $GLOBALS['_cooked_test_get_terms_calls'] + 1 : 1;
    $taxonomy = is_array( $args ) && isset( $args['taxonomy'] ) ? $args['taxonomy'] : $deprecated;
    $terms = [];
    foreach ( isset( $GLOBALS['_cooked_test_terms'] ) ? $GLOBALS['_cooked_test_terms'] : [] as $term ) {
        if ( $taxonomy && $term->taxonomy !== $taxonomy ) {
            continue;
        }
        if ( ! empty( $args['include'] ) && ! in_array( (int) $term->term_id, $args['include'], true ) ) {
            continue;
        }
        if ( ! empty( $args['slug'] ) && ! in_array( $term->slug, (array) $args['slug'], true ) ) {
            continue;
        }
        $terms[] = $term;
    }
    return $terms;
}
function get_taxonomy( $taxonomy ) { return (object) [ 'label' => $taxonomy, 'name' => $taxonomy ]; }
function wp_dropdown_categories( $args = '' ) { return ''; }
function is_wp_error( $thing ) { return $thing instanceof WP_Error; }

/**
 * WP_Error stub class
 */
class WP_Error {
    public $errors = [];
    public $error_data = [];

    public function __construct( $code = '', $message = '', $data = '' ) {
        if ( ! empty( $code ) ) {
            $this->errors[ $code ][] = $message;
            if ( ! empty( $data ) ) {
                $this->error_data[ $code ] = $data;
            }
        }
    }

    public function get_error_code() {
        return $this->errors ? key( $this->errors ) : '';
    }

    public function get_error_message( $code = '' ) {
        $messages = $this->errors ? reset( $this->errors ) : [];
        return $messages ? $messages[0] : '';
    }
}

/**
 * WP_Query stub class
 */
class WP_Query {
    public $posts = [];
    public $post_count = 0;
    public $found_posts = 0;
    public $max_num_pages = 0;
    public $current_post = -1;
    public $in_the_loop = false;
    public $post = null;
    public $query_vars = [];
    public $query = [];

    public function __construct( $query = '' ) {
        $GLOBALS['_cooked_test_query_count'] = isset( $GLOBALS['_cooked_test_query_count'] ) ? $GLOBALS['_cooked_test_query_count'] + 1 : 1;
        $this->query_vars = is_array( $query ) ? $query : [];
        $this->query = $this->query_vars;
        $GLOBALS['_cooked_test_last_query'] = $this->query_vars;
        if ( isset( $GLOBALS['_cooked_test_on_query'] ) ) {
            call_user_func( $GLOBALS['_cooked_test_on_query'], $this );
        }

        $posts = isset( $GLOBALS['_cooked_test_query_posts'] ) ? $GLOBALS['_cooked_test_query_posts'] : [];

        if ( ! empty( $this->query_vars['post__in'] ) && is_array( $this->query_vars['post__in'] ) ) {
            $want     = array_map( 'intval', $this->query_vars['post__in'] );
            $filtered = [];
            foreach ( $posts as $post ) {
                $id = is_object( $post ) ? (int) $post->ID : (int) $post;
                if ( in_array( $id, $want, true ) ) {
                    $filtered[] = $post;
                }
            }
            if ( empty( $filtered ) ) {
                foreach ( $want as $id ) {
                    if ( isset( $GLOBALS['_cooked_test_posts'][ $id ] ) ) {
                        $filtered[] = $GLOBALS['_cooked_test_posts'][ $id ];
                    }
                }
            }
            $posts = $filtered;
        }

        if ( ! empty( $this->query_vars['post__not_in'] ) && is_array( $this->query_vars['post__not_in'] ) ) {
            $not   = array_map( 'intval', $this->query_vars['post__not_in'] );
            $posts = array_values(
                array_filter(
                    $posts,
                    function ( $post ) use ( $not ) {
                        $id = is_object( $post ) ? (int) $post->ID : (int) $post;
                        return ! in_array( $id, $not, true );
                    }
                )
            );
        }

        if ( isset( $this->query_vars['fields'] ) && $this->query_vars['fields'] === 'ids' ) {
            $posts = array_map(
                function ( $post ) {
                    return is_object( $post ) ? (int) $post->ID : (int) $post;
                },
                $posts
            );
        }
        $this->posts = $posts;
        $this->post_count = count( $posts );
        $this->found_posts = count( $posts );
        $this->max_num_pages = isset( $GLOBALS['_cooked_test_max_num_pages'] )
            ? (int) $GLOBALS['_cooked_test_max_num_pages']
            : ( $this->post_count ? 1 : 0 );
        $this->current_post = -1;
        $this->post = $this->post_count ? $this->posts[0] : null;
    }

    public function get( $var, $default = '' ) {
        return isset( $this->query_vars[ $var ] ) ? $this->query_vars[ $var ] : $default;
    }

    public function set( $var, $value ) {
        $this->query_vars[ $var ] = $value;
    }

    public function have_posts() {
        return ( $this->current_post + 1 ) < $this->post_count;
    }

    public function the_post() {
        $this->current_post++;
        $this->in_the_loop = true;
        $this->post = $this->posts[ $this->current_post ];
        $GLOBALS['post'] = is_object( $this->post ) ? $this->post : (object) [ 'ID' => $this->post ];
        $GLOBALS['id']   = (int) $GLOBALS['post']->ID;

        $GLOBALS['authordata'] = get_userdata( (int) ( $GLOBALS['post']->post_author ?? 0 ) );
    }

    public function reset_postdata() {
        if ( ! empty( $this->post ) ) {
            $GLOBALS['post'] = is_object( $this->post ) ? $this->post : (object) [ 'ID' => $this->post ];
            $GLOBALS['id']   = (int) $GLOBALS['post']->ID;
        }
    }
}

/**
 * Register uninstall hook stub
 */
function register_uninstall_hook( $file, $callback ) {}

/**
 * Flush rewrite rules stub
 */
$GLOBALS['_cooked_test_flush_rewrite_count'] = 0;
$GLOBALS['_cooked_test_flush_rewrite_hard'] = [];
$GLOBALS['_cooked_test_activation_hooks'] = [];
$GLOBALS['_cooked_test_deactivation_hooks'] = [];
$GLOBALS['_cooked_test_flush_rewrite_hard'] = [];

function flush_rewrite_rules( $hard = true ) {
    $GLOBALS['_cooked_test_flush_rewrite_count']++;
    $GLOBALS['_cooked_test_flush_rewrite_hard'][] = $hard;
}

/**
 * Additional WP stubs needed by various tests
 */
function wp_rand( $min = 0, $max = 9999999 ) { static $number = 1234566; return ++$number; }
function wp_list_pluck( $list, $field, $index_key = null ) {
    $values = array_map( function ( $item ) use ( $field ) { return is_object( $item ) ? $item->$field : $item[ $field ]; }, $list );
    return null === $index_key ? $values : array_combine( wp_list_pluck( $list, $index_key ), $values );
}
function wp_unique_id( $prefix = '' ) { static $id = 0; return $prefix . (string) ++$id; }
function wp_strip_all_tags( $string, $remove_breaks = false ) { return strip_tags( $string ); }
function wp_trim_words( $text, $num_words = 55 ) { return implode( ' ', array_slice( preg_split( '/\s+/', trim( strip_tags( $text ) ) ), 0, $num_words ) ); }
function force_balance_tags( $text ) { return $text; }
function wp_specialchars_decode( $string, $quote_style = ENT_QUOTES ) { return htmlspecialchars_decode( $string, $quote_style ); }
function get_site_url() { return 'http://example.com/'; }
function home_url( $path = '' ) { return 'http://example.com/' . ltrim( $path, '/' ); }
function get_user_by( $field, $value ) { return (object) [ 'ID' => 1, 'user_login' => 'admin', 'user_nicename' => 'admin', 'display_name' => 'Admin User', 'user_email' => 'admin@example.com' ]; }
function get_userdata( $user_id ) { return $GLOBALS['_cooked_test_userdata'][ $user_id ] ?? (object) [ 'ID' => $user_id, 'user_login' => 'admin', 'user_nicename' => 'admin', 'display_name' => 'Admin User', 'user_email' => 'admin@example.com', 'roles' => [ 'administrator' ] ]; }
function is_super_admin( $user_id = false ) { return in_array( $user_id, $GLOBALS['_cooked_test_super_admins'] ?? [], true ); }
function wp_is_post_revision( $post ) {
    $post = get_post( $post );
    return $post && 'revision' === $post->post_type ? $post->post_parent : false;
}
function get_users( $args = [] ) { return isset( $GLOBALS['_cooked_test_users'] ) ? $GLOBALS['_cooked_test_users'] : []; }
function get_user_meta( $user_id, $key = '', $single = false ) {
    if ( '' !== $key && isset( $GLOBALS['_cooked_test_user_meta'][ $user_id ] ) && array_key_exists( $key, $GLOBALS['_cooked_test_user_meta'][ $user_id ] ) ) {
        return $GLOBALS['_cooked_test_user_meta'][ $user_id ][ $key ];
    }
    return $key === 'cooked_user_meta' ? [] : '';
}
function maybe_unserialize( $data ) {
    return is_string( $data ) && preg_match( '/^[abisdON][:;]/', $data ) ? unserialize( $data ) : $data;
}
function update_user_meta( $user_id, $meta_key, $meta_value, $prev_value = '' ) {
    if ( in_array( $user_id, $GLOBALS['_cooked_test_locked_users'] ?? [], true ) ) {
        return false;
    }
    $GLOBALS['_cooked_test_user_meta'][ $user_id ][ $meta_key ] = $meta_value;
    return true;
}
function get_posts( $args = [] ) {
    $GLOBALS['_cooked_test_get_posts_calls'] = isset( $GLOBALS['_cooked_test_get_posts_calls'] ) ? $GLOBALS['_cooked_test_get_posts_calls'] + 1 : 1;
    $GLOBALS['_cooked_test_get_posts_args'] = $args;
    return isset( $GLOBALS['_cooked_test_get_posts'] ) ? $GLOBALS['_cooked_test_get_posts'] : [];
}
function get_post_stati( $args = [] ) {
    $hidden = [ 'trash' => 'trash', 'auto-draft' => 'auto-draft' ];
    return ! empty( $args['exclude_from_search'] ) ? $hidden : [ 'publish' => 'publish', 'draft' => 'draft' ] + $hidden;
}
function wp_delete_post( $postid = 0, $force_delete = false ) {
    if ( ! empty( $GLOBALS['_cooked_test_delete_post_throws'] ) ) {
        throw new RuntimeException( 'Interrupted' );
    }
    $GLOBALS['_cooked_test_deleted_posts'][] = (int) $postid;
    return true;
}
function delete_metadata( $meta_type, $object_id, $meta_key, $meta_value = '', $delete_all = false ) {
    $GLOBALS['_cooked_test_deleted_metadata'][] = [
        'meta_type'  => $meta_type,
        'object_id'  => $object_id,
        'meta_key'   => $meta_key,
        'delete_all' => $delete_all,
    ];
    return true;
}
function wp_upload_dir( $time = null ) {
    if ( isset( $GLOBALS['_cooked_test_upload_dir'] ) ) {
        return $GLOBALS['_cooked_test_upload_dir'];
    }
    return [
        'basedir' => sys_get_temp_dir(),
        'baseurl' => 'http://example.com/uploads',
        'error'   => false,
    ];
}
function update_post_meta( $post_id, $meta_key, $meta_value, $prev_value = '' ) {
    if ( ! empty( $GLOBALS['_cooked_test_update_post_meta_fails'] ) ) {
        return false;
    }
    $GLOBALS['_cooked_test_post_meta'][ $post_id ][ $meta_key ] = wp_unslash( $meta_value );
    return true;
}
function add_post_meta( $post_id, $meta_key, $meta_value, $unique = false ) {
    if ( ! empty( $GLOBALS['_cooked_test_update_post_meta_fails'] ) || ( $unique && isset( $GLOBALS['_cooked_test_post_meta'][ $post_id ][ $meta_key ] ) ) ) {
        return false;
    }
    $GLOBALS['_cooked_test_post_meta'][ $post_id ][ $meta_key ] = $meta_value;
    return true;
}
function get_post_custom( $post_id = 0 ) {
    $meta = isset( $GLOBALS['_cooked_test_post_meta'][ $post_id ] ) ? $GLOBALS['_cooked_test_post_meta'][ $post_id ] : [];
    return array_map(
        function ( $value ) {
            return [ is_array( $value ) ? serialize( $value ) : $value ];
        },
        $meta
    );
}
function get_comments( $args = '' ) {
    $post_ids = array_map( 'intval', $args['post__in'] ?? [ $args['post_id'] ?? 0 ] );
    $comments = array_filter(
        $GLOBALS['_cooked_test_comments'] ?? [],
        function ( $comment ) use ( $args, $post_ids ) {
            return in_array( (int) $comment->comment_post_ID, $post_ids, true ) && ( 'approve' !== ( $args['status'] ?? '' ) || '1' === $comment->comment_approved );
        }
    );
    $by_id    = 'comment_ID' === ( $args['orderby'] ?? '' ) && 'ASC' === ( $args['order'] ?? '' );
    usort(
        $comments,
        function ( $a, $b ) use ( $by_id ) {
            return $by_id ? $a->comment_ID <=> $b->comment_ID : strcmp( $b->comment_date, $a->comment_date );
        }
    );
    return $comments;
}
function get_comment_meta( $comment_id, $key = '', $single = false ) {
    return $GLOBALS['_cooked_test_comment_meta'][ $comment_id ][ $key ] ?? '';
}
function wp_insert_comment( $commentdata ) {
    $GLOBALS['_cooked_test_inserted_comments'][] = $commentdata;
    return 100 + count( $GLOBALS['_cooked_test_inserted_comments'] );
}
function get_object_taxonomies( $object_type, $output = 'names' ) { return []; }
function wp_insert_post( $postarr = [], $wp_error = false, $fire_after_hooks = true ) {
    $GLOBALS['_cooked_test_inserted_posts'][] = wp_unslash( $postarr );
    if ( ! empty( $GLOBALS['_cooked_test_insert_post_fails'] ) ) {
        return $wp_error ? new WP_Error( 'db_insert_error', 'Could not insert post.' ) : 0;
    }
    if ( isset( $GLOBALS['_cooked_test_on_insert_post'] ) ) {
        return call_user_func( $GLOBALS['_cooked_test_on_insert_post'], wp_unslash( $postarr ) );
    }
    return 1;
}
function register_setting( $option_group, $option_name, $args = [] ) { return true; }
function wp_create_nonce( $action = -1 ) { return 'test_nonce'; }
function wp_verify_nonce( $nonce, $action = -1 ) { return ! isset( $GLOBALS['_cooked_test_valid_nonce'] ) || $GLOBALS['_cooked_test_valid_nonce'] === $nonce; }
function check_ajax_referer( $action = -1, $query_arg = false, $die = true ) { return 1; }
function wp_die( $message = '', $title = '', $args = [] ) {
    $GLOBALS['_cooked_test_wp_die'][] = [ $message, $title, $args ];
}
function wp_send_json( $response, $status_code = null, $flags = 0 ) { $GLOBALS['_cooked_test_json'][] = $response; }
function wp_send_json_success( $data = null, $status_code = null, $flags = 0 ) { wp_send_json( [ 'success' => true, 'data' => $data ], $status_code, $flags ); }
function wp_send_json_error( $data = null, $status_code = null, $flags = 0 ) {
    wp_send_json( [ 'success' => false, 'data' => $data ], $status_code, $flags );
    // WordPress exits here.
    throw new RuntimeException( 'wp_send_json_error' );
}
function rest_authorization_required_code() { return 401; }
function current_user_can( $capability, ...$args ) {
    if ( isset( $GLOBALS['_cooked_test_current_user_can'] ) && is_callable( $GLOBALS['_cooked_test_current_user_can'] ) ) {
        return (bool) call_user_func_array( $GLOBALS['_cooked_test_current_user_can'], array_merge( [ $capability ], $args ) );
    }
    return true;
}
function user_can( $user, $capability, ...$args ) {
    return isset( $GLOBALS['_cooked_test_user_can'] ) ? $GLOBALS['_cooked_test_user_can']( $user, $capability ) : current_user_can( $capability, ...$args );
}
function wp_nonce_field( $action = -1, $name = '_wpnonce', $referer = true, $echo = true ) { return '<input type="hidden" name="' . $name . '" value="test_nonce" />'; }
function wp_referer_field( $echo = true ) { return '<input type="hidden" name="_wp_http_referer" value="/" />'; }
function wp_doing_ajax() { return false; }
function wp_doing_cron() { return false; }
function is_admin() { return ! empty( $GLOBALS['_cooked_test_is_admin'] ); }
function is_front_page() { return ! empty( $GLOBALS['_cooked_test_is_front_page'] ); }
function is_page( $page = '' ) { return ! empty( $GLOBALS['_cooked_test_is_page'] ); }
function get_bloginfo( $show = '', $filter = 'raw' ) { return 'Test Site'; }
function is_tax( $taxonomy = '', $term = '' ) { return isset( $GLOBALS['_cooked_test_is_tax'] ) && $GLOBALS['_cooked_test_is_tax'] === $taxonomy; }
function is_post_type_archive( $post_types = '' ) { return isset( $GLOBALS['_cooked_test_is_post_type_archive'] ) && $GLOBALS['_cooked_test_is_post_type_archive'] === $post_types; }
function is_search() { return ! empty( $GLOBALS['_cooked_test_is_search'] ); }
function is_author() { return false; }
function is_date() { return false; }
function is_singular( $post_types = '' ) { return ! empty( $GLOBALS['_cooked_test_is_singular'] ); }
function is_feed() { return ! empty( $GLOBALS['_cooked_test_is_feed'] ); }
function is_main_query() { return ! isset( $GLOBALS['_cooked_test_is_main_query'] ) || $GLOBALS['_cooked_test_is_main_query']; }
if ( ! function_exists( 'get_the_password_form' ) ) {
    function get_the_password_form( $post = 0 ) { return '<form class="post-password-form"><input name="post_password" type="password"></form>'; }
}
// _cooked_test_password_required can be a list of post IDs.
function post_password_required( $post = null ) {
    $required = $GLOBALS['_cooked_test_password_required'] ?? false;
    $post     = is_array( $required ) ? get_post( $post ) : null;
    return is_array( $required ) ? $post && in_array( $post->ID, $required, true ) : ! empty( $required );
}
if ( ! function_exists( 'get_queried_object_id' ) ) {
    function get_queried_object_id() { return isset( $GLOBALS['_cooked_test_queried_object_id'] ) ? (int) $GLOBALS['_cooked_test_queried_object_id'] : 0; }
}
if ( ! function_exists( 'get_queried_object' ) ) {
    function get_queried_object() {
        if ( empty( $GLOBALS['_cooked_test_queried_object_id'] ) ) {
            return null;
        }
        $post     = new WP_Post();
        $post->ID = (int) $GLOBALS['_cooked_test_queried_object_id'];
        return $post;
    }
}
function wp_reset_postdata() {
    if ( ! isset( $GLOBALS['wp_query'] ) || ! is_object( $GLOBALS['wp_query'] ) ) {
        return;
    }
    if ( method_exists( $GLOBALS['wp_query'], 'reset_postdata' ) ) {
        $GLOBALS['wp_query']->reset_postdata();
        return;
    }
    if ( ! empty( $GLOBALS['wp_query']->post ) ) {
        $GLOBALS['post'] = $GLOBALS['wp_query']->post;
    }
}
function wp_set_object_terms( $object_id, $terms, $taxonomy, $append = false ) { return []; }
function wp_kses( $string, $allowed_html, $allowed_protocols = [] ) { return $string; }
function wp_kses_allowed_html( $context = 'post' ) {
    return [
        'a'      => [ 'href' => true, 'class' => true, 'aria-label' => true ],
        'div'    => [ 'class' => true, 'id' => true ],
        'span'   => [ 'class' => true ],
        'input'  => [],
        'form'   => [ 'action' => true, 'method' => true, 'class' => true ],
        'label'  => [ 'class' => true, 'for' => true ],
        'select' => [ 'name' => true, 'id' => true, 'class' => true ],
        'option' => [ 'value' => true, 'selected' => true ],
    ];
}
function wp_json_encode( $data, $options = 0, $depth = 512 ) { return json_encode( $data, $options, $depth ); }
function get_edit_post_link( $post = 0, $context = 'display' ) { return 'http://example.com/wp-admin/post.php?post=' . (int) $post . '&action=edit'; }
function get_preview_post_link( $post = null ) { return 'http://example.com/?p=' . (int) $post . '&preview=true'; }
function get_admin_url() { return 'http://example.com/wp-admin/'; }
function get_the_author_meta( $field = '', $user_id = false ) { return 'Admin User'; }
function get_the_date( $format = 'Y-m-d', $post = null ) { return '2024-01-15'; }
function get_the_terms( $post_id, $taxonomy ) { return [ (object) [ 'term_id' => 1, 'name' => 'Test Category', 'slug' => 'test-category' ] ]; }
function get_avatar( $id_or_email, $size = 96, $default = '', $alt = '' ) { return '<img src="avatar.jpg" />'; }
function get_avatar_url( $id_or_email, $args = [] ) { return 'http://example.com/avatar.jpg'; }
function wp_get_attachment_image_src( $attachment_id, $size = 'thumbnail', $icon = false ) {
    if ( ! wp_attachment_is_image( $attachment_id ) ) {
        return false;
    }
    return [ 'http://example.com/img-' . (int) $attachment_id . '.jpg', 900, 900, false ];
}
function wp_attachment_is_image( $attachment_id ) {
    return $attachment_id > 0 && ! in_array( (int) $attachment_id, $GLOBALS['_cooked_test_non_images'] ?? [], true );
}
function get_post_mime_type( $post = null ) {
    return $GLOBALS['_cooked_test_mime_types'][ (int) $post ] ?? ( wp_attachment_is_image( $post ) ? 'image/jpeg' : 'application/pdf' );
}
function wp_attachment_is( $type, $post = null ) {
    return 'image' === $type ? wp_attachment_is_image( $post ) : in_array( (int) $post, $GLOBALS['_cooked_test_videos'] ?? [], true );
}
function _prime_post_caches( $ids, $update_term_cache = true, $update_meta_cache = true ) {}
function update_meta_cache( $meta_type, $object_ids ) { return []; }
function wp_cache_supports( $feature ) { return false; }
function wp_get_canonical_url( $post = null ) { return get_permalink( $post ); }

class WPSEO_Meta {
    public static function get_value( $key, $postid = 0 ) { return $GLOBALS['_cooked_test_post_meta'][ $postid ][ '_yoast_wpseo_' . $key ] ?? ''; }
}
class WPSEO_Options {
    public static function get( $key, $default_value = null ) { return get_option( 'wpseo_titles', [] )[ $key ] ?? $default_value; }
}
class Cooked_Test_Rank_Math_Helper {
    public static function is_post_indexable( $post_id, $should_check_excluded_list = true ) { return $GLOBALS['_cooked_test_rank_math_indexable'] ?? true; }
}
class_alias( 'Cooked_Test_Rank_Math_Helper', 'RankMath\Helper' );

// WooCommerce Memberships: the posts in _cooked_test_members_only are restricted for everyone but the users in
// _cooked_test_members. As in the plugin, wc_memberships_user_can() refuses anyone who is not a member.
function wc_memberships_is_post_content_restricted( $post_id ) {
    return in_array( (int) $post_id, $GLOBALS['_cooked_test_members_only'] ?? [], true );
}
function has_filter( $hook ) { return ! empty( $GLOBALS['_cooked_test_filters'][ $hook ] ); }
function wc_memberships() {
    return $GLOBALS['_cooked_test_wc_memberships'] ?? null;
}
function wc_memberships_user_can( $user_id, $action, $target ) {
    return in_array( (int) $user_id, $GLOBALS['_cooked_test_members'] ?? [], true );
}
function wc_memberships_get_user_access_start_time( $user_id, $action, $content, $gmt = false ) {
    return $GLOBALS['_cooked_test_access_start'] ?? null;
}
function taxonomy_exists( $taxonomy ) { return true; }
function get_post_types( $args = [] ) { return [ 'post' => 'post', 'page' => 'page', 'cp_recipe' => 'cp_recipe' ]; }
if ( ! function_exists( 'wp_slash' ) ) {
    function wp_slash( $value ) { return is_array( $value ) ? array_map( 'wp_slash', $value ) : ( is_string( $value ) ? addslashes( $value ) : $value ); }
}

function wp_validate_boolean( $value ) {
    if ( is_bool( $value ) ) {
        return $value;
    }
    if ( is_string( $value ) && 'false' === strtolower( $value ) ) {
        return false;
    }
    return (bool) $value;
}
function wp_enqueue_style( $handle, $src = '', $deps = [], $ver = false, $media = 'all' ) { return true; }
function wp_enqueue_script( $handle, $src = '', $deps = [], $ver = false, $in_footer = false ) { return true; }
function wp_register_style( $handle, $src, $deps = [], $ver = false, $media = 'all' ) {
    $GLOBALS['_cooked_test_registered_styles'][ $handle ] = [
        'src'  => $src,
        'deps' => $deps,
        'ver'  => $ver,
    ];
    return true;
}
function wp_register_script( $handle, $src, $deps = [], $ver = false, $in_footer = false ) {
    $GLOBALS['_cooked_test_registered_scripts'][ $handle ] = [
        'src'  => $src,
        'deps' => $deps,
        'ver'  => $ver,
    ];
    return true;
}
function wp_localize_script( $handle, $object_name, $l10n ) {
    $GLOBALS['_cooked_test_localized'][ $handle ][ $object_name ] = $l10n;
    return true;
}
function wp_add_inline_style( $handle, $data ) {
    $GLOBALS['_cooked_test_inline_styles'][ $handle ][] = $data;
    return true;
}
function wp_add_inline_script( $handle, $data, $position = 'after' ) {
    $GLOBALS['_cooked_test_inline_scripts'][] = [
        'handle'   => $handle,
        'data'     => $data,
        'position' => $position,
    ];
    return true;
}
function wp_style_is( $handle, $list = 'enqueued' ) { return false; }
function wp_script_is( $handle, $list = 'enqueued' ) { return false; }
function add_rewrite_tag( $tag, $regex, $query = '' ) { return true; }
function add_rewrite_rule( $regex, $query, $after = 'bottom' ) {
    $GLOBALS['_cooked_test_rewrite_rules'][ $regex ] = $query;
}

$GLOBALS['wp_roles'] = (object) [
    'roles' => [
        'administrator' => [ 'name' => 'Administrator' ],
        'editor' => [ 'name' => 'Editor' ],
        'subscriber' => [ 'name' => 'Subscriber' ],
    ]
];

function wp_roles() {
    $roles = isset( $GLOBALS['wp_roles']->roles ) ? $GLOBALS['wp_roles']->roles : [];

    return new class( $roles ) {
        private $roles;

        public function __construct( $roles ) {
            $this->roles = $roles;
        }

        public function get_names() {
            return array_map( fn( $role ) => $role['name'], $this->roles );
        }
    };
}

$GLOBALS['_cooked_settings'] = [];
$GLOBALS['_cooked_test_filters'] = [];
$GLOBALS['_cooked_test_actions'] = [];
$GLOBALS['_cooked_test_options'] = [];
$GLOBALS['_cooked_test_shortcodes'] = [];
$GLOBALS['_cooked_test_post_meta'] = [];
$GLOBALS['_cooked_test_posts'] = [];
$GLOBALS['_cooked_test_titles'] = [];
$GLOBALS['_cooked_test_query_vars'] = [];
$GLOBALS['_cooked_test_query_posts'] = [];
$GLOBALS['_cooked_test_terms'] = [];
$GLOBALS['_cooked_test_updated_posts'] = [];
$GLOBALS['_cooked_test_inserted_posts'] = [];
$GLOBALS['_cooked_test_attachment_image_calls'] = [];
$GLOBALS['_cooked_test_localized'] = [];
$GLOBALS['_cooked_test_inline_scripts'] = [];
$GLOBALS['_cooked_test_registered_post_types'] = [];
$GLOBALS['_cooked_test_registered_widgets'] = [];
$GLOBALS['_cooked_test_registered_roles'] = [];
$GLOBALS['_cooked_test_meta_boxes'] = [];
$GLOBALS['_cooked_test_paginate_args'] = null;
$GLOBALS['_cooked_test_last_query'] = [];

class Cooked_Test_wpdb {
    public $posts = 'wp_posts';
    public $postmeta = 'wp_postmeta';
    public $usermeta = 'wp_usermeta';
    public $users = 'wp_users';
    public $prefix = 'wp_';
    public $base_prefix = 'wp_';
    public $options = 'wp_options';
    public $terms = 'wp_terms';
    public $term_taxonomy = 'wp_term_taxonomy';
    public $term_relationships = 'wp_term_relationships';
    public $termmeta = 'wp_termmeta';
    public $queries = [];
    public $last_error = '';

    public function query( $query ) {
        $this->queries[] = $query;
        return true;
    }

    public function update( $table, $data, $where, $format = null, $where_format = null ) {
        if ( ! empty( $GLOBALS['_cooked_test_wpdb_update_fails'] ) ) {
            return false;
        }
        $GLOBALS['_cooked_test_wpdb_updates'][] = [ $table, $data, $where ];
        return 1;
    }

    public function get_var( $query ) {
        $this->queries[] = $query;
        return $GLOBALS['_cooked_test_get_var'] ?? null;
    }

    public function get_blog_prefix( $blog_id = null ) {
        $blog_id = null === $blog_id ? get_current_blog_id() : (int) $blog_id;
        return $blog_id > 1 ? $this->base_prefix . $blog_id . '_' : $this->base_prefix;
    }

    public function prepare( $query, ...$args ) {
        foreach ( $args as $arg ) {
            $query = preg_replace_callback(
                '/%[sd]/',
                function ( $placeholder ) use ( $arg ) {
                    return '%d' === $placeholder[0] ? (string) (int) $arg : "'" . $arg . "'";
                },
                $query,
                1
            );
        }
        return $query;
    }

    public function get_col( $query = null, $x = 0 ) {
        $this->queries[] = $query;
        return isset( $GLOBALS['_cooked_test_get_col'] ) ? $GLOBALS['_cooked_test_get_col']( $query ) : [];
    }

    public function esc_like( $text ) {
        return addcslashes( $text, '_%\\' );
    }

    public function get_results( $query, $output = 'OBJECT' ) {
        $this->queries[] = $query;
        $results = isset( $GLOBALS['_cooked_test_wpdb_results'] ) ? $GLOBALS['_cooked_test_wpdb_results'] : [];
        return $results instanceof Closure ? $results( $query ) : $results;
    }
}
$GLOBALS['wpdb'] = new Cooked_Test_wpdb();

class WP_Upgrader {
    public static function create_lock( $lock_name, $release_timeout = null ) {
        $stored = get_option( $lock_name . '.lock' );
        if ( $stored && $stored > time() - ( $release_timeout ?: HOUR_IN_SECONDS ) ) {
            return false;
        }
        return update_option( $lock_name . '.lock', time() );
    }

    public static function release_lock( $lock_name ) {
        return delete_option( $lock_name . '.lock' );
    }
}

class WP_Widget {
    public $id_base;
    public $name;
    public $widget_options;

    public function __construct( $id_base, $name, $widget_options = [] ) {
        $this->id_base = $id_base;
        $this->name = $name;
        $this->widget_options = $widget_options;
    }

    public function get_field_id( $field ) {
        return $this->id_base . '-' . $field;
    }

    public function get_field_name( $field ) {
        return $this->id_base . '[' . $field . ']';
    }
}

class WP_Post {
    public $ID;
    public $post_title;
    public $post_type = 'cp_recipe';
    public $post_status = 'publish';
    public $post_author = 1;
    public $post_date_gmt = '0000-00-00 00:00:00';
}

function load_template( $template, $load_once = true, $args = [] ) {
    if ( is_array( $args ) ) {
        extract( $args, EXTR_SKIP );
    }
    if ( $load_once ) {
        include_once $template;
    } else {
        include $template;
    }
}

// Looks in the folders a test sets: the child theme's first, then the parent's.
function locate_template( $template_names, $load = false, $require_once = true, $args = [] ) {
    foreach ( (array) $template_names as $name ) {
        foreach ( $GLOBALS['_cooked_test_theme_dirs'] ?? [] as $dir ) {
            if ( file_exists( $dir . '/' . $name ) ) {
                return $dir . '/' . $name;
            }
        }
    }
    return '';
}

function wp_suspend_cache_addition( $suspend = null ) {
    if ( ! isset( $GLOBALS['_cooked_test_suspend_cache'] ) ) {
        $GLOBALS['_cooked_test_suspend_cache'] = false;
    }
    $GLOBALS['_cooked_test_suspend_cache_calls'][] = $suspend;
    if ( is_bool( $suspend ) ) {
        $GLOBALS['_cooked_test_suspend_cache'] = $suspend;
    }
    return $GLOBALS['_cooked_test_suspend_cache'];
}

function wp_reset_query() {}
function setup_postdata( $post ) {
    $GLOBALS['id'] = $post->ID;
    return true;
}

function wp_generate_password( $length = 12, $special_chars = true, $extra_special_chars = false ) {
    return substr( bin2hex( random_bytes( (int) $length ) ), 0, (int) $length );
}

function get_temp_dir() { return trailingslashit( sys_get_temp_dir() ); }
function wp_delete_file( $file ) {
    if ( $file && is_string( $file ) && is_file( $file ) ) {
        unlink( $file );
    }
}

function tag_escape( $tag ) {
    return preg_replace( '/[^a-zA-Z0-9_:]/', '', $tag );
}

function selected( $selected, $current = true, $echo = true ) {
    $result = ( (string) $selected === (string) $current ) ? ' selected="selected"' : '';
    if ( $echo ) {
        echo $result;
    }
    return $result;
}

function checked( $checked, $current = true, $echo = true ) {
    $result = ( (string) $checked === (string) $current ) ? ' checked="checked"' : '';
    if ( $echo ) {
        echo $result;
    }
    return $result;
}

function get_the_content() {
    return isset( $GLOBALS['post']->post_content ) ? $GLOBALS['post']->post_content : '';
}

function get_the_ID() {
    return isset( $GLOBALS['post']->ID ) ? $GLOBALS['post']->ID : 0;
}

function get_post_type( $post = null ) {
    if ( is_object( $post ) && isset( $post->post_type ) ) {
        return $post->post_type;
    }
    $p = get_post( $post );
    return $p ? $p->post_type : false;
}

function get_post_type_object( $post_type ) {
    return (object) [
        'name'   => $post_type,
        'labels' => (object) [ 'not_found' => 'No recipes found.' ],
        'cap'    => (object) [ 'edit_others_posts' => 'page' === $post_type ? 'edit_others_pages' : 'edit_others_posts' ],
    ];
}

function get_post_status( $post = null ) {
    $p = get_post( $post );
    return $p ? $p->post_status : false;
}

function wp_get_object_terms( $object_id, $taxonomy, $args = [] ) {
    $key = $object_id . ':' . $taxonomy;
    if ( isset( $GLOBALS['_cooked_test_object_terms'][ $key ] ) ) {
        return $GLOBALS['_cooked_test_object_terms'][ $key ];
    }
    return [];
}

function wp_get_attachment_image_url( $attachment_id, $size = 'thumbnail', $icon = false ) {
    if ( empty( $attachment_id ) ) {
        return false;
    }
    return 'http://example.com/wp-content/uploads/image-' . (int) $attachment_id . '.jpg';
}

function wp_get_attachment_url( $attachment_id ) {
    return $attachment_id ? 'http://example.com/wp-content/uploads/file-' . (int) $attachment_id . '.mp4' : false;
}

function add_meta_box( $id, $title, $callback, $screen = null, $context = 'advanced', $priority = 'default', $callback_args = null ) {
    $GLOBALS['_cooked_test_meta_boxes'][] = [
        'id'     => $id,
        'title'  => $title,
        'screen' => $screen,
    ];
}

function register_post_type( $post_type, $args = [] ) {
    $GLOBALS['_cooked_test_registered_post_types'][ $post_type ] = $args;
    return true;
}

function register_taxonomy( $taxonomy, $object_type, $args = [] ) {
    $GLOBALS['_cooked_test_registered_taxonomies'][ $taxonomy ] = $args;
    return true;
}

function register_widget( $widget ) {
    $GLOBALS['_cooked_test_registered_widgets'][] = $widget;
    return true;
}

function add_role( $role, $display_name, $capabilities = [] ) {
    $GLOBALS['_cooked_test_registered_roles'][ $role ] = [
        'name' => $display_name,
        'caps' => $capabilities,
    ];
    return true;
}

function get_role( $role ) {
    return $GLOBALS['_cooked_test_roles'][ $role ] ?? null;
}

function remove_role( $role ) {
    return true;
}

function register_activation_hook( $file, $callback ) {
    $GLOBALS['_cooked_test_activation_hooks'][] = $file;
}

function register_deactivation_hook( $file, $callback ) {
    $GLOBALS['_cooked_test_deactivation_hooks'][] = $file;
}

function add_image_size( $name, $width = 0, $height = 0, $crop = false ) {
    return true;
}

function get_adjacent_post( $in_same_term = false, $excluded_terms = '', $previous = true, $taxonomy = 'category' ) {
    $key = $previous ? 'prev' : 'next';
    return isset( $GLOBALS['_cooked_test_adjacent'][ $key ] ) ? $GLOBALS['_cooked_test_adjacent'][ $key ] : null;
}

function is_user_logged_in() {
    return ! empty( $GLOBALS['_cooked_test_logged_in'] );
}

function get_current_user_id() {
    return ! empty( $GLOBALS['_cooked_test_logged_in'] ) ? 1 : 0;
}

function wp_get_current_user() {
    return (object) [
        'ID'         => get_current_user_id(),
        'user_login' => 'admin',
        'roles'      => [ 'administrator' ],
    ];
}

function wp_parse_list( $input_list ) {
    return is_array( $input_list ) ? array_filter( $input_list, 'is_scalar' ) : preg_split( '/[\s,]+/', $input_list, -1, PREG_SPLIT_NO_EMPTY );
}

function wp_parse_id_list( $input_list ) {
    return array_unique( array_map( 'absint', wp_parse_list( $input_list ) ) );
}

function wp_parse_url( $url, $component = -1 ) {
    return parse_url( $url, $component );
}

function _deprecated_file( $file, $version, $replacement = '', $message = '' ) {
    $GLOBALS['_cooked_test_deprecated_files'][] = [ $file, $version, $replacement ];
}

function _deprecated_function( $function_name, $version, $replacement = '' ) {
    $GLOBALS['_cooked_test_deprecated_functions'][] = [ $function_name, $version, $replacement ];
}

/**
 * WP-Cron, HTTP and screen stubs. Each site of a network has its own events.
 */
$GLOBALS['_cooked_test_cron']          = [];
$GLOBALS['_cooked_test_http_requests'] = [];

function wp_schedule_event( $timestamp, $recurrence, $hook, $args = [] ) {
    $GLOBALS['_cooked_test_cron'][ get_current_blog_id() ][ $hook ] = [ $timestamp, $recurrence ];
    return true;
}

function wp_schedule_single_event( $timestamp, $hook, $args = [] ) {
    $GLOBALS['_cooked_test_single_events'][] = [ $hook, $args ];
    return true;
}

function wp_next_scheduled( $hook, $args = [] ) {
    return $GLOBALS['_cooked_test_cron'][ get_current_blog_id() ][ $hook ][0] ?? false;
}

function wp_clear_scheduled_hook( $hook, $args = [] ) {
    unset( $GLOBALS['_cooked_test_cron'][ get_current_blog_id() ][ $hook ] );
    return 1;
}

function wp_remote_post( $url, $args = [] ) {
    $GLOBALS['_cooked_test_http_requests'][] = [ $url, $args ];
    return new WP_Error( 'http_request_failed', 'No connection.' );
}

function wp_get_environment_type() {
    return $GLOBALS['_cooked_test_environment_type'] ?? 'production';
}

function wp_generate_uuid4() {
    return sprintf( '00000000-0000-4000-8000-%012d', wp_rand( 1, 999999999 ) );
}

function wp_count_posts( $type = 'post', $perm = '' ) {
    return (object) ( $GLOBALS['_cooked_test_count_posts'] ?? [] );
}

function get_template() {
    return $GLOBALS['_cooked_test_template'] ?? 'twentytwentyfive';
}

function wp_get_theme( $stylesheet = '' ) {
    return new class() {
        public function get( $header ) {
            return 'basil' === get_template() ? 'Basil' : 'My Secret Client Theme';
        }
    };
}

function get_current_screen() {
    return $GLOBALS['_cooked_test_screen'] ?? null;
}

function get_posts_by_author_sql( $post_type, $full = true, $post_author = null, $public_only = false ) {
    return "WHERE ( ( post_type = '{$post_type}' AND ( post_status = 'publish' ) ) )";
}

function is_network_admin() {
    return ! empty( $GLOBALS['_cooked_test_is_network_admin'] );
}

/**
 * Load Composer autoloader
 */
require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../../src/aliases.php';

/**
 * Load plugin class files needed for testing
 */
$GLOBALS['Cooked_Recipes'] = new Cooked_Recipes();
require_once COOKED_DIR . 'src/functions.php';
require_once __DIR__ . '/framework/FilterTestCase.php';
