<?php
/**
 * Recipe Roundup
 *
 * @package     Cooked
 * @subpackage  Recipe Roundup
 * @since       2.0.0
 */

namespace Cooked\Frontend;

use Cooked\Blocks\PostRecipes;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Roundup Class
 *
 * Renders a list of recipe cards with notes, for the [cooked-roundup] shortcode and the Recipe Roundup block.
 *
 * @since 2.0.0
 */
class Roundup {

    /**
     * URLs of the recipes in the roundups on this page, in order, for the schema.
     *
     * @var array<string, bool>
     */
    private static $urls = [];

    /**
     * Renders a roundup.
     *
     * @since 2.0.0
     * @param array<int, array{id: int, note: string}> $items   Recipes, with a note as HTML.
     * @param array<string, mixed>                     $options "numbers", "hide_image", "hide_excerpt" and "hide_author".
     * @return string
     */
    public static function render( $items, $options = [] ) {
        $items = array_filter( $items, static fn( $item ) => $item['id'] > 0 );
        _prime_post_caches( array_column( $items, 'id' ) );

        $output = '';
        $number = 0;
        foreach ( $items as $item ) {
            $post_url = PostRecipes::post_url( $item['id'] );
            $card     = (string) \Cooked_Recipes::card( $item['id'], false, ! empty( $options['hide_image'] ), false, ! empty( $options['hide_excerpt'] ), ! empty( $options['hide_author'] ), false, $post_url );
            if ( '' === $card ) {
                continue;
            }

            ++$number;
            $output .= '<div class="cooked-roundup-item" role="listitem">';
            // A screen reader already says the position in the list.
            $output .= empty( $options['numbers'] ) ? '' : '<span class="cooked-roundup-number" aria-hidden="true">' . $number . '</span>';
            $output .= '<div class="cooked-roundup-body">' . wp_kses_post( $card );
            $output .= '' === trim( $item['note'] ) ? '' : '<div class="cooked-roundup-note">' . $item['note'] . '</div>';
            $output .= '</div></div>';

            // Search engines only accept pages that show the recipe to everyone.
            if ( \Cooked_Recipes::visitor_can_view( $item['id'] ) && ( $post_url || ! \Cooked_Recipes::public_recipes_disabled() ) ) {
                self::$urls[ $post_url ? $post_url : (string) get_permalink( $item['id'] ) ] = true;
            }
        }

        return $output ? '<div class="cooked-roundup" role="list">' . $output . '</div>' : '';
    }

    /**
     * Prints one ItemList schema for all roundups on the page.
     *
     * @since 2.0.0
     * @return void
     */
    public static function print_schema() {
        global $_cooked_settings;

        if ( ! is_singular() || in_array( 'disable_schema_output', (array) ( $_cooked_settings['advanced'] ?? [] ), true ) ) {
            return;
        }

        // The list has to lead to other pages, at least two.
        $urls = array_diff( array_keys( self::$urls ), [ get_permalink( get_queried_object_id() ) ] );
        if ( count( $urls ) < 2 ) {
            return;
        }

        $elements = [];
        foreach ( array_values( $urls ) as $index => $url ) {
            $elements[] = [
                '@type'    => 'ListItem',
                'position' => $index + 1,
                'url'      => $url,
            ];
        }

        /**
         * Filters the ItemList schema of the recipe roundups on a page.
         *
         * @since 2.0.0
         * @param array<string, mixed> $schema Schema. Empty prints nothing.
         */
        $schema = apply_filters(
            'cooked_roundup_schema_array',
            [
                '@context'        => 'http://schema.org',
                '@type'           => 'ItemList',
                'itemListElement' => $elements,
            ]
        );
        if ( ! $schema ) {
            return;
        }

        echo '<script type="application/ld+json">' . wp_json_encode( $schema, JSON_HEX_TAG ) . '</script>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON-LD from wp_json_encode.
    }
}
