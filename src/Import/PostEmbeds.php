<?php
/**
 * Replace other plugins' recipes in posts
 *
 * @package     Cooked
 * @subpackage  Import
 * @since       2.0.0
 */

namespace Cooked\Import;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * PostEmbeds Class
 *
 * Points posts that show an imported recipe with the other plugin's block or shortcode to Cooked's copy of it.
 *
 * @since 2.0.0
 */
class PostEmbeds {

    /**
     * What a post's content has to contain to be looked at.
     */
    private const MARKERS = [ 'wp:wp-recipe-maker/', '[wprm-', '<!--WPRM Recipe ', 'wp:delicious-recipes/', '[recipe_card', '[recipe_page' ];

    /**
     * Post types that are left alone: recipes, the other plugins' own posts and revisions.
     */
    private const EXCLUDED_TYPES = [ 'revision', 'cp_recipe', 'recipe', 'wprm_recipe', 'wprm_list' ];

    /**
     * What each block and shortcode of the other plugins becomes.
     */
    private const REPLACEMENTS = [
        'wp-recipe-maker/recipe'              => 'recipe',
        'wp-recipe-maker/jump-to-recipe'      => 'jump',
        'wp-recipe-maker/print-recipe'        => 'print',
        'wp-recipe-maker/recipe-snippet'      => 'buttons',
        'wp-recipe-maker/nutrition-label'     => 'nutrition',
        'wp-recipe-maker/recipe-roundup-item' => 'roundup',
        'delicious-recipes/recipe-card'       => 'recipe',
        'wprm-recipe'                         => 'recipe',
        'wprm-recipe-jump'                    => 'jump',
        'wprm-recipe-print'                   => 'print',
        'wprm-recipe-snippet'                 => 'buttons',
        'wprm-nutrition-label'                => 'nutrition',
        'wprm-recipe-roundup-item'            => 'roundup',
        'recipe_card'                         => 'recipe',
        'recipe_page'                         => 'recipe',
    ];

    /**
     * Page builders that show their own data and not the post's content: the constant that is set while the builder is active, and its post meta.
     */
    private const BUILDERS = [
        'Beaver Builder'   => [ 'FL_BUILDER_VERSION', [ '_fl_builder_enabled' ] ],
        'Bricks'           => [ 'BRICKS_VERSION', [ '_bricks_editor_mode' ] ],
        'Oxygen'           => [ 'CT_VERSION', [ '_ct_builder_shortcodes', 'ct_builder_shortcodes' ] ],
        'SiteOrigin'       => [ 'SITEORIGIN_PANELS_VERSION', [ 'panels_data' ] ],
        'Thrive Architect' => [ 'TVE_VERSION', [ 'tcb_editor_enabled' ] ],
    ];

    /**
     * The other plugins' recipes in content. A recipe without an end does not run on into the next one.
     * Other comments and "[[shortcode]]" match too, so that nothing in them is replaced.
     * The possessive quantifiers keep a long recipe within PHP's regex limits.
     */
    private const PATTERN = '~<!--WPRM Recipe (?<fallback>\d+)-->(?:[^<]++|<(?!!--(?:End WPRM Recipe-->|WPRM Recipe )))++<!--End WPRM Recipe-->'
        . '|<!--\s+wp:(?<block>(?:wp-recipe-maker|delicious-recipes)/[a-z0-9-]+)\s+(?:(?<json>{(?:[^}-]++|}(?!\s+/?-->)|-(?!->))*+})\s+)?(?:/-->|-->(?:[^<]++|<(?!!--\s+(?:wp:(?P=block)\s|/wp:(?P=block)\s+-->)))*+<!--\s+/wp:(?P=block)\s+-->)'
        . '|<!--.*?-->|\[\[[^\[\]]*\]\]'
        . '|\[(?<tag>wprm-recipe(?:-jump|-print|-snippet|-roundup-item)?|wprm-nutrition-label|recipe_card|recipe_page)(?![\w-])(?<atts>[^\]]*)\]~s';

    /**
     * Whether any recipe was imported from another plugin with its source.
     *
     * @return bool
     */
    public static function has_sources() {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Admin-only lookup.
        return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT meta_id FROM {$wpdb->postmeta} WHERE meta_key = %s LIMIT 1", Import::SOURCE_META_KEY ) );
    }

    /**
     * The imported recipes by their source. Of two copies, a published one counts, and then the oldest.
     *
     * @return array<string, array{id: int, public: bool}>
     */
    private static function imported_recipes() {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Admin-only lookup that has to be current.
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT p.ID, p.post_status, m.meta_value FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = %s AND p.post_type = 'cp_recipe' AND p.post_status <> 'trash' ORDER BY p.post_status = 'publish', p.ID DESC",
                Import::SOURCE_META_KEY
            )
        );

        $recipes = [];
        foreach ( (array) $rows as $row ) {
            $recipes[ $row->meta_value ] = [
                'id'     => (int) $row->ID,
                'public' => 'publish' === $row->post_status,
            ];
        }

        return $recipes;
    }

    /**
     * The posts that show recipes of the other plugins, with what would happen to each one.
     *
     * @return array<int, array{id: int, title: string, link: string, count: int, notes: string[]}>
     */
    public static function find_posts() {
        global $wpdb;

        $like  = implode( ' OR ', array_fill( 0, count( self::MARKERS ), 'post_content LIKE %s' ) );
        $types = implode( ', ', array_fill( 0, count( self::EXCLUDED_TYPES ), '%s' ) );
        $args  = array_map( static fn( $marker ) => '%' . $wpdb->esc_like( $marker ) . '%', self::MARKERS );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- Only placeholders are interpolated; WordPress has no function to search the raw content of every post type.
        $post_ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type NOT IN ( {$types} ) AND post_status NOT IN ( 'trash', 'auto-draft', 'inherit' ) AND ( {$like} ) ORDER BY post_date DESC", array_merge( self::EXCLUDED_TYPES, $args ) ) );

        $recipes = self::imported_recipes();
        $found   = [];
        foreach ( array_chunk( array_map( 'intval', $post_ids ), 100 ) as $chunk ) {
            _prime_post_caches( $chunk, false );
            foreach ( $chunk as $post_id ) {
                $post = get_post( $post_id );
                if ( ! $post || ! self::can_change( $post ) ) {
                    continue;
                }

                $result = self::replace( $post->post_content, $recipes );
                if ( ! $result['count'] && ! $result['left'] && ! $result['unpublished'] ) {
                    continue;
                }

                $title   = wp_strip_all_tags( get_the_title( $post ) );
                $found[] = [
                    'id'    => $post_id,
                    'title' => html_entity_decode( '' === $title ? __( '(no title)', 'cooked' ) : $title, ENT_QUOTES, 'UTF-8' ),
                    'link'  => (string) get_edit_post_link( $post_id, 'raw' ),
                    'count' => self::builder( $post_id ) ? 0 : $result['count'],
                    'notes' => self::notes( $post_id, $result ),
                ];
            }

            // Thousands of posts do not fit in memory at the same time.
            if ( wp_cache_supports( 'flush_runtime' ) ) {
                wp_cache_flush_runtime();
            }
        }

        return $found;
    }

    /**
     * What stays as it is in a post, and why.
     *
     * @param int                                                                $post_id Post ID.
     * @param array{content: string, count: int, left: bool, unpublished: int[]} $result  Result of replace().
     * @return string[]
     */
    private static function notes( $post_id, $result ) {
        $builder = self::builder( $post_id );
        if ( $builder ) {
            /* translators: %s: name of a page builder, such as Elementor. */
            return [ sprintf( __( 'Built with %s: replace the recipe there.', 'cooked' ), $builder ) ];
        }

        $notes = [];
        if ( $result['unpublished'] ) {
            $titles = array_map( static fn( $id ) => html_entity_decode( wp_strip_all_tags( get_the_title( $id ) ), ENT_QUOTES, 'UTF-8' ), $result['unpublished'] );
            /* translators: %s: recipe titles, separated by commas. */
            $notes[] = sprintf( __( 'Publish these recipes first: %s', 'cooked' ), implode( ', ', $titles ) );
        }
        if ( $result['left'] ) {
            $notes[] = __( 'Some parts stay: the recipe was not imported, was imported before Cooked 2.0, or Cooked has nothing like that part.', 'cooked' );
        }

        return $notes;
    }

    /**
     * Whether the user can edit a post.
     *
     * @param \WP_Post $post Post.
     * @return bool
     */
    private static function can_change( $post ) {
        return post_type_exists( $post->post_type ) && ! in_array( $post->post_type, self::EXCLUDED_TYPES, true ) && current_user_can( 'edit_post', $post->ID );
    }

    /**
     * The page builder a post is built with, when it shows its own data and not the post's content.
     *
     * @param int $post_id Post ID.
     * @return string Empty for a post without one.
     */
    private static function builder( $post_id ) {
        if ( 'builder' === get_post_meta( $post_id, '_elementor_edit_mode', true ) ) {
            return 'Elementor';
        }

        foreach ( self::BUILDERS as $name => [ $constant, $keys ] ) {
            if ( ! defined( $constant ) ) {
                continue;
            }
            foreach ( $keys as $key ) {
                // The last value is what Bricks stores for a post that shows its content.
                if ( ! in_array( get_post_meta( $post_id, $key, true ), [ '', '0', [], 'wordpress' ], true ) ) { // phpcs:ignore WordPress.WP.CapitalPDangit.MisspelledInText -- Stored value.
                    return $name;
                }
            }
        }

        return '';
    }

    /**
     * Replaces the recipes in posts.
     *
     * @param int[] $post_ids Post IDs.
     * @return array<int, array{id: int, error: string}> One for each post, with an empty error when it was changed.
     */
    public static function replace_in_posts( $post_ids ) {
        $recipes = self::imported_recipes();
        $results = [];
        foreach ( $post_ids as $post_id ) {
            $results[] = [
                'id'    => $post_id,
                'error' => self::replace_in_post( $post_id, $recipes ),
            ];
        }

        return $results;
    }

    /**
     * Replaces the recipes in one post, after a revision of it was saved.
     *
     * @param int                                         $post_id Post ID.
     * @param array<string, array{id: int, public: bool}> $recipes Imported recipes by source.
     * @return string Why the post was not changed, or an empty string.
     */
    private static function replace_in_post( $post_id, $recipes ) {
        $post = get_post( $post_id );
        if ( ! $post || ! self::can_change( $post ) || self::builder( $post_id ) ) {
            return __( 'This post cannot be changed.', 'cooked' );
        }
        if ( wp_check_post_lock( $post_id ) ) {
            return __( 'Someone is editing this post. Try again later.', 'cooked' );
        }

        $result = self::replace( $post->post_content, $recipes );
        if ( ! $result['count'] ) {
            return __( 'There is nothing to replace anymore.', 'cooked' );
        }

        // Also where revisions are off or limited to one, which would drop the old version again.
        $keep = static fn( $number ) => $number < 0 ? $number : max( 2, (int) $number );
        add_filter( 'wp_revisions_to_keep', $keep, PHP_INT_MAX );
        // Only the plugin that shows the recipe changes, so "last updated" stays.
        $modified = static fn( $data, $postarr ) => (int) ( $postarr['ID'] ?? 0 ) !== $post->ID ? $data : array_merge(
            $data,
            [
                'post_modified'     => $post->post_modified,
                'post_modified_gmt' => $post->post_modified_gmt,
            ]
        );
        add_filter( 'wp_insert_post_data', $modified, PHP_INT_MAX, 2 );
        // The rest of the content is what the post already had, so a user who may not add HTML must not strip it.
        kses_remove_filters();

        try {
            wp_save_post_revision( $post_id );
            if ( ! self::has_revision( $post ) ) {
                return __( 'WordPress could not keep a revision, so this post was not changed.', 'cooked' );
            }

            $updated = wp_update_post(
                [
                    'ID'           => $post_id,
                    'post_content' => wp_slash( $result['content'] ),
                ]
            );
        } finally {
            kses_init();
            remove_filter( 'wp_insert_post_data', $modified, PHP_INT_MAX );
            remove_filter( 'wp_revisions_to_keep', $keep, PHP_INT_MAX );
        }

        return $updated ? '' : __( 'This post could not be saved.', 'cooked' );
    }

    /**
     * Whether a revision of a post has its current content.
     *
     * @param \WP_Post $post Post.
     * @return bool
     */
    private static function has_revision( $post ) {
        return in_array( $post->post_content, wp_list_pluck( wp_get_post_revisions( $post->ID ), 'post_content' ), true );
    }

    /**
     * Replaces the other plugins' blocks and shortcodes in content.
     *
     * @param string                                      $content Content.
     * @param array<string, array{id: int, public: bool}> $recipes Imported recipes by source.
     * @return array{content: string, count: int, left: bool, unpublished: int[]} "left" is whether something stays that has no imported recipe.
     */
    public static function replace( $content, $recipes ) {
        $items = self::find_items( $content );

        // Without an ID, a button or label belongs to the first recipe in the post.
        $sources = array_column( array_filter( $items, static fn( $item ) => 'recipe' === $item['kind'] ), 'source' );
        $first   = $sources[0] ?? '';

        $groups      = [];
        $count       = 0;
        $left        = false;
        $unpublished = [];
        foreach ( $items as $item ) {
            $is_part = in_array( $item['kind'], [ 'jump', 'print', 'buttons', 'nutrition' ], true );
            $recipe  = $recipes[ '' === $item['source'] && $is_part ? $first : $item['source'] ] ?? null;
            if ( ! $recipe || ! $item['kind'] ) {
                $left = true;
                continue;
            }
            if ( ! $recipe['public'] ) {
                $unpublished[ $recipe['id'] ] = $recipe['id'];
                continue;
            }

            $item['recipe'] = $recipe['id'];
            ++$count;

            // Roundup items in a row become one roundup.
            $last = count( $groups ) - 1;
            if ( $last >= 0 && self::is_same_roundup( $content, end( $groups[ $last ] ), $item ) ) {
                $groups[ $last ][] = $item;
            } else {
                $groups[] = [ $item ];
            }
        }

        $new    = '';
        $offset = 0;
        foreach ( $groups as $group ) {
            $new   .= substr( $content, $offset, $group[0]['start'] - $offset );
            $new   .= $group[0]['is_block'] ? self::block( $group ) : self::shortcode( $group );
            $offset = end( $group )['end'];
        }

        return [
            'content'     => $new . substr( $content, $offset ),
            'count'       => $count,
            'left'        => $left,
            'unpublished' => array_values( $unpublished ),
        ];
    }

    /**
     * The other plugins' blocks and shortcodes in content.
     *
     * @param string $content Content.
     * @return array<int, array{kind: string, source: string, atts: array<int|string, mixed>, is_block: bool, start: int, end: int}> "kind" is empty for a block that Cooked has nothing for.
     */
    private static function find_items( $content ) {
        $items      = [];
        $unreadable = [
            'kind'     => '',
            'source'   => '',
            'atts'     => [],
            'is_block' => false,
            'start'    => 0,
            'end'      => 0,
        ];

        if ( false === preg_match_all( self::PATTERN, $content, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL ) ) {
            // Too long for PHP's regex limits: count it as a part that stays, so that the post is still listed.
            return [ $unreadable ];
        }

        foreach ( (array) $matches as $match ) {
            $fallback = $match['fallback'][0] ?? null;
            $block    = $match['block'][0] ?? null;
            $tag      = null === $fallback ? ( $match['tag'][0] ?? null ) : 'wprm-recipe';
            $name     = $block ?? $tag;
            if ( null === $name ) {
                // Starts a block that has no end, or that has "-->" in its settings.
                if ( preg_match( '~^<!--\s+wp:(?:wp-recipe-maker|delicious-recipes)/~', (string) $match[0][0] ) ) {
                    $items[] = $unreadable;
                }
                continue;
            }

            if ( null !== $block ) {
                $atts = json_decode( $match['json'][0] ?? '', true );
            } else {
                $atts = null === $fallback ? shortcode_parse_atts( $match['atts'][0] ?? '' ) : [ 'id' => $fallback ];
            }
            $atts = is_array( $atts ) ? $atts : [];

            $is_delicious = 0 === strpos( $name, 'delicious-recipes/' ) || 0 === strpos( $name, 'recipe_' );
            $id           = $atts[ 'delicious-recipes/recipe-card' === $name ? 'Recipe' : 'id' ] ?? 0;
            $id           = is_scalar( $id ) ? (int) $id : 0;

            $items[] = [
                'kind'     => self::REPLACEMENTS[ $name ] ?? '',
                'source'   => $id ? ( $is_delicious ? 'delicious_recipes:' : 'wp_recipe_maker:' ) . $id : '',
                'atts'     => $atts,
                'is_block' => null !== $block,
                'start'    => $match[0][1],
                'end'      => $match[0][1] + strlen( (string) $match[0][0] ),
            ];
        }

        return $items;
    }

    /**
     * Whether two items are roundup items with nothing between them.
     *
     * @param string               $content Content.
     * @param array<string, mixed> $item    Item.
     * @param array<string, mixed> $next    Next item.
     * @return bool
     */
    private static function is_same_roundup( $content, $item, $next ) {
        return 'roundup' === $item['kind'] && 'roundup' === $next['kind'] && $next['is_block'] === $item['is_block'] && '' === trim( substr( $content, $item['end'], $next['start'] - $item['end'] ) );
    }

    /**
     * Cooked's block for an item, or for the items of a roundup.
     *
     * @param non-empty-array<int, array<string, mixed>> $group Items.
     * @return string
     */
    private static function block( $group ) {
        $item  = $group[0];
        $attrs = [ 'id' => $item['recipe'] ];
        $text  = self::text( $item, 'text' );

        switch ( $item['kind'] ) {
            case 'roundup':
                $items = [];
                foreach ( $group as $roundup_item ) {
                    $items[] = [
                        'id'   => $roundup_item['recipe'],
                        'note' => self::text( $roundup_item, 'summary' ),
                    ];
                }
                return get_comment_delimited_block_content( 'cooked/roundup', [ 'items' => $items ] + ( isset( $items[1] ) ? [] : [ 'numbers' => false ] ), '' );
            case 'nutrition':
                return get_comment_delimited_block_content( 'cooked/recipe-nutrition', $attrs, '' );
            case 'jump':
                $attrs += [ 'showPrint' => false ] + ( '' === $text ? [] : [ 'jumpText' => $text ] );
                break;
            case 'print':
                $attrs += [ 'showJump' => false ] + ( '' === $text ? [] : [ 'printText' => $text ] );
                break;
        }

        return get_comment_delimited_block_content( 'recipe' === $item['kind'] ? 'cooked/recipe' : 'cooked/recipe-buttons', $attrs, '' );
    }

    /**
     * Cooked's shortcode for an item, or for the items of a roundup.
     *
     * @param non-empty-array<int, array<string, mixed>> $group Items.
     * @return string
     */
    private static function shortcode( $group ) {
        $item = $group[0];
        $id   = ' id="' . $item['recipe'] . '"';
        $text = self::text( $item, 'text' );
        $text = '' === $text ? '' : ' text="' . $text . '"';

        switch ( $item['kind'] ) {
            case 'roundup':
                $items = '';
                foreach ( $group as $roundup_item ) {
                    $items .= '[cooked-roundup-item id="' . $roundup_item['recipe'] . '"]' . self::text( $roundup_item, 'summary' ) . '[/cooked-roundup-item]';
                }
                return '[cooked-roundup' . ( isset( $group[1] ) ? '' : ' numbers="false"' ) . ']' . $items . '[/cooked-roundup]';
            case 'nutrition':
                return '[cooked-nutrition' . $id . ']';
            case 'jump':
                return '[cooked-jump-to-recipe' . $id . $text . ']';
            case 'print':
                return '[cooked-print-recipe' . $id . $text . ']';
            case 'buttons':
                return '[cooked-jump-to-recipe' . $id . '] [cooked-print-recipe' . $id . ']';
        }

        return '[cooked-recipe' . $id . ']';
    }

    /**
     * A text attribute of an item. In a shortcode, WP Recipe Maker encodes quotes, brackets and line breaks.
     *
     * @param array<string, mixed> $item Item.
     * @param string               $name Attribute.
     * @return string
     */
    private static function text( $item, $name ) {
        $text = $item['atts'][ $name ] ?? '';
        $text = is_string( $text ) ? trim( $text ) : '';

        return $item['is_block'] ? $text : str_replace( [ '%22', '"', '%5B', '%5D', '%0A' ], [ '&quot;', '&quot;', '&#91;', '&#93;', "\n" ], $text );
    }
}
