<?php
/**
 * Template Switch
 *
 * @package     Cooked
 * @subpackage  Template Switch
 * @since       2.0.0
 */

namespace Cooked\Recipe;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Template Switch Class
 *
 * Makes a template the site template and moves recipes to it. The last switch can be undone.
 *
 * @since 2.0.0
 */
class TemplateSwitch {

    /**
     * Option with what the last switch changed.
     */
    const OPTION = 'cooked_template_switch';

    /**
     * Makes a template the site template and moves the recipes of other templates to it.
     *
     * @param string   $to   Key of an existing template.
     * @param string[] $from Keys of the templates to move recipes from; Templates::CUSTOM for the customized ones.
     * @return bool Whether everything was switched. If not, nothing was.
     */
    public static function run( $to, $from ) {
        $usage   = Templates::usage();
        $count   = 0;
        $recipes = [];
        foreach ( $from as $key ) {
            $recipe_ids = Templates::recipe_ids( $key );
            if ( $recipe_ids ) {
                $recipes[ $key ] = implode( ',', $recipe_ids );
                $count          += $usage[ $key ] ?? 0;
            }
        }

        $site = Templates::site_template()['key'];
        if ( $site === $to && ! $recipes ) {
            // A form that was sent twice must not replace what Undo needs.
            return true;
        }

        delete_option( self::OPTION );
        $switch = [
            'to'      => $to,
            'site'    => $site,
            'count'   => $count,
            'recipes' => $recipes,
        ];
        if ( ! add_option( self::OPTION, $switch, '', false ) ) {
            return false;
        }

        update_option( Templates::SITE_OPTION, $to );
        $is_switched = Templates::site_template()['key'] === $to;
        foreach ( array_keys( $recipes ) as $key ) {
            $is_switched = $is_switched && Templates::move_recipes( (string) $key, $to );
        }

        if ( ! $is_switched ) {
            self::undo();
        }

        return $is_switched;
    }

    /**
     * The last switch, while it can be undone.
     *
     * @return array{to: string, site: string, count: int, recipes: array<string|int, string>}|null
     */
    public static function last() {
        /** Saved by run(). @var array{to: string, site: string, count: int, recipes: array<string|int, string>}|false $switch */
        $switch = get_option( self::OPTION );

        return $switch && Templates::get( $switch['to'] ) ? $switch : null;
    }

    /**
     * Whether undoing the last switch brings back one of these templates.
     *
     * @param array<string|int> $keys Template keys.
     * @return bool
     */
    public static function undo_needs( $keys ) {
        $switch = self::last();

        return $switch && array_intersect( $keys, array_merge( [ $switch['site'] ], array_keys( $switch['recipes'] ) ) );
    }

    /**
     * Undoes the last switch. What was changed since then stays: a recipe that no longer follows
     * the template, and another site template.
     *
     * @return bool Whether it was undone.
     */
    public static function undo() {
        global $wpdb;

        $switch = self::last();
        if ( ! $switch ) {
            return false;
        }

        foreach ( $switch['recipes'] as $key => $recipe_ids ) {
            $key = (string) $key;
            // Its template may have been deleted since.
            if ( Templates::CUSTOM !== $key && ! Templates::get( $key ) ) {
                continue;
            }

            foreach ( array_chunk( array_map( 'intval', explode( ',', $recipe_ids ) ), 1000 ) as $chunk ) {
                $placeholders = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
                // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- One query for many recipes, with a placeholder for each; the caches are cleared below.
                $updated = $wpdb->query(
                    $wpdb->prepare(
                        "UPDATE {$wpdb->postmeta} SET meta_value = %s WHERE meta_key = %s AND meta_value = %s AND post_id IN ( $placeholders )",
                        $key,
                        Templates::META_KEY,
                        $switch['to'],
                        ...$chunk
                    )
                );
                // phpcs:enable
                wp_cache_delete_multiple( $chunk, 'post_meta' );
                if ( false === $updated ) {
                    return false;
                }
            }
        }
        wp_cache_set_posts_last_changed();

        if ( Templates::site_template()['key'] === $switch['to'] && Templates::get( $switch['site'] ) ) {
            update_option( Templates::SITE_OPTION, $switch['site'] );
        }

        return self::forget();
    }

    /**
     * Keeps the last switch: it can no longer be undone.
     *
     * @return bool
     */
    public static function forget() {
        return delete_option( self::OPTION );
    }
}
