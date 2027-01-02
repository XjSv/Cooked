<?php
/**
 * Cooked Recipe-Specific Functions
 *
 * @package     Cooked
 * @subpackage  Recipe-Specific Functions
 * @since       1.0.0
 */

namespace Cooked\Recipe;

use Cooked\Blocks\PostRecipes;
use Cooked\System\TemplateLoader;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cooked_Recipe_Meta Class
 *
 * This class handles the Cooked Recipe Meta Box creation.
 *
 * @since 1.0.0
 */
class Recipes {

    /**
     * The taxonomies the current recipe list filters by in its own attributes.
     *
     * @since 2.0.0
     * @var string[]
     */
    private static $list_taxonomies = [];

    /**
     * The taxonomy query from the current recipe list's own attributes.
     *
     * @since 2.0.0
     * @var array<int|string, mixed>
     */
    private static $list_filters = [];

    /**
     * Whether a recipe list is being rendered, so a search form printed now belongs to it.
     *
     * @since 2.0.0
     * @var bool
     */
    private static $is_rendering_list = false;

    /**
     * Whether the page already has a search form.
     *
     * @since 2.0.0
     * @var bool
     */
    private static $search_box_printed = false;

    /**
     * Registers the recipe display hooks.
     */
    public function __construct() {
        add_filter( 'cooked_recipe_content_filter', [ &$this, 'vendor_checks' ], 1, 1 );
        add_filter( 'the_content', [ &$this, 'recipe_template' ], 10 );
        // After wp_trim_excerpt(), which makes an excerpt out of the content.
        add_filter( 'get_the_excerpt', [ __CLASS__, 'hide_restricted_excerpt' ], 20, 2 );
        add_filter( 'wc_memberships_message_excerpt_apply_the_content_filter', [ __CLASS__, 'filter_membership_excerpt' ] );

        add_action( 'parse_query', [ &$this, 'custom_taxonomy_in_query' ], 10 );

        add_action( 'template_redirect', [ &$this, 'print_recipe_template' ], 99 );
        add_action( 'wp_head', [ 'Cooked_SEO', 'print_page_schema' ] );
        add_filter( 'rest_cp_recipe_query', [ &$this, 'rest_hide_private_recipes' ], 10, 1 );
        add_filter( 'rest_prepare_cp_recipe', [ &$this, 'rest_hide_private_recipe' ], 10, 1 );
        add_action( 'cooked_check_recipe_query', [ &$this, 'check_recipe_query' ], 10 );
        add_filter( 'get_meta_sql', [ &$this, 'search_recipe_titles' ], 10, 6 );
        add_filter( 'posts_search', [ __CLASS__, 'hide_restricted_matches' ], 20, 2 );
        add_action( 'restrict_manage_posts', [ &$this, 'filter_recipes_by_taxonomy' ], 10 );

        add_filter( 'get_canonical_url', [ &$this, 'modify_browse_page_canonical_url' ], 20 );
        add_filter( 'post_thumbnail_id', [ 'Cooked_Recipes', 'filter_default_recipe_thumbnail' ], 10, 2 );
    }

    /**
     * Uses the default recipe image for recipes without a featured image.
     *
     * @param int|string        $thumbnail_id Thumbnail ID.
     * @param int|\WP_Post|null $post         Post.
     * @return int|string
     */
    public static function filter_default_recipe_thumbnail( $thumbnail_id, $post ) {
        if ( $thumbnail_id ) {
            return $thumbnail_id;
        }

        if ( is_admin() && ! wp_doing_ajax() ) {
            return $thumbnail_id;
        }

        $post = get_post( $post );

        if ( ! $post || 'cp_recipe' !== $post->post_type ) {
            return $thumbnail_id;
        }

        global $_cooked_settings;

        if ( empty( $_cooked_settings ) ) {
            $_cooked_settings = \Cooked_Settings::get(); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Public global shared with Cooked Pro and theme templates.
        }

        $default_image_id = isset( $_cooked_settings['default_recipe_image'] ) ? absint( $_cooked_settings['default_recipe_image'] ) : 0;

        if ( $default_image_id && wp_attachment_is_image( $default_image_id ) ) {
            return $default_image_id;
        }

        return $thumbnail_id;
    }

    /**
     * Queries recipes.
     *
     * @param array<string, mixed>|int|string|false $args                WP_Query arguments, or a recipe ID.
     * @param bool                                  $single              Return only the first recipe.
     * @param bool                                  $ids_only            Return recipe IDs only.
     * @param int|false                             $limit               Maximum number of recipes.
     * @param bool                                  $ids_and_titles_only Return IDs and titles only.
     * @param string|array<int, string>             $post_status         Post status(es) to include.
     * @return mixed Recipe IDs, recipes with their settings (or the first one), or null when none match.
     */
    public static function get( $args = false, $single = false, $ids_only = false, $limit = false, $ids_and_titles_only = false, $post_status = 'publish' ) {
        $recipes = [];
        $counter = 0;

        // Get by Recipe ID.
        if ( $args && ! is_array( $args ) ) :

            $recipe_id = $args;
            $args      = [
                'post_type'   => 'cp_recipe',
                'post__in'    => [ $recipe_id ],
                'post_status' => $post_status,
            ];

			// Default Query.
        elseif ( ! $args ) :

            $args = [
                'post_type'      => 'cp_recipe',
                'posts_per_page' => -1,
                'post_status'    => $post_status,
                'orderby'        => 'name',
                'order'          => 'ASC',
            ];

            if ( $limit ) :
                $args['posts_per_page'] = $limit;
            endif;

			// Search Query.
        elseif ( isset( $args['s'] ) && isset( $args['meta_query'] ) ) :

            $meta_query    = $args['meta_query'];
            $recipe_ids    = [];
            $public_search = ! current_user_can( 'edit_others_posts' ) && ! current_user_can( 'approve_cooked_recipes' ); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- Cooked capability.

            if ( $public_search && ! is_user_logged_in() ) :
                $args['has_password'] = false;
            endif;

            $pre_search_args                   = $args;
            $pre_search_args['posts_per_page'] = -1;
            $pre_search_args['fields']         = 'ids';

            // The matches are checked below.
            $pre_search_args['cooked_membership_checked'] = true;

            unset( $pre_search_args['meta_query'] );

            $recipes_pre_search = new \WP_Query( $pre_search_args );
            if ( $recipes_pre_search->have_posts() ) :
                $recipe_ids = (array) $recipes_pre_search->posts;
            endif;

            // Without any conditions, the settings search would find every recipe.
            if ( array_filter( (array) $meta_query, 'is_array' ) ) :
                $pre_search_args['meta_query'] = $meta_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Recipe search filters need meta queries.
                unset( $pre_search_args['s'] );

                $recipes_pre_search = new \WP_Query( $pre_search_args );
                if ( $recipes_pre_search->have_posts() ) :
                    $rposts     = (array) $recipes_pre_search->posts;
                    $rposts     = $public_search ? self::without_guest_matches( $rposts, $args ) : $rposts;
                    $recipe_ids = ! empty( $recipe_ids ) ? array_merge( $recipe_ids, $rposts ) : $rposts;
                endif;
            endif;

            $recipe_ids = array_unique(
                array_map(
                    function ( $id ) {
                        return $id instanceof \WP_Post ? $id->ID : (int) $id;
                    },
                    $recipe_ids
                )
            );

            if ( $public_search ) :
                $recipe_ids = self::without_protected_matches( $recipe_ids );
                $recipe_ids = self::without_restricted_matches( $recipe_ids, (string) ( $args['_cooked_title'] ?? $args['s'] ) );
            endif;

            unset( $args['s'], $args['meta_query'], $args['_cooked_title'] );
            $args['post__in'] = $recipe_ids ? $recipe_ids : [ 0 ];

            $sort_query = self::sort_meta_query( $meta_query, $args['orderby'] ?? '' );
            if ( $sort_query ) :
                $args['meta_query'] = $sort_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Sorts by a named meta clause.
            endif;

        endif;

        if ( $ids_only ) {
            $args['fields']        = 'ids';
            $args['no_found_rows'] = true;
        } elseif ( $ids_and_titles_only ) {
            $args['update_post_meta_cache'] = false;
            $args['update_post_term_cache'] = false;
            $args['no_found_rows']          = true;
        }

        $previous_post   = self::current_post();
        $recipes_results = new \WP_Query( $args );

        if ( $recipes_results->have_posts() ) {
            if ( $ids_only ) {
                return $recipes_results->posts;
            } elseif ( $ids_and_titles_only ) {
                while ( $recipes_results->have_posts() ) {
                    $recipes_results->the_post();
                    $recipe_post = $recipes_results->post;
                    if ( ! $recipe_post ) {
                        continue;
                    }
                    $recipes[ $counter ]['id']    = $recipe_post->ID;
                    $recipes[ $counter ]['title'] = $recipe_post->post_title;

                    ++$counter;
                }
            } else {
                while ( $recipes_results->have_posts() ) {
                    $recipes_results->the_post();
                    $recipe_post = $recipes_results->post;
                    if ( ! $recipe_post ) {
                        continue;
                    }
                    $recipes[ $counter ]['id']    = $recipe_post->ID;
                    $recipes[ $counter ]['title'] = $recipe_post->post_title;
                    $recipe_settings              = (array) self::get_settings( $recipe_post->ID );

                    foreach ( $recipe_settings as $key => $setting ) {
                        $recipes[ $counter ][ $key ] = $setting;
                    }

                    ++$counter;
                }
            }
        } else {
            return;
        }

        $recipes['raw'] = $recipes_results;

        if ( $single && isset( $recipes[0] ) ) :
            $recipes = $recipes[0];
        endif;

        self::restore_post( $previous_post );

        return $recipes;
    }

    /**
     * The current post with its ID and author, for restore_post().
     *
     * @since 2.0.0
     * @return array{post: \WP_Post|null, id: int|null, authordata: \WP_User|false|null}
     */
    public static function current_post() {
        return [
            'post'       => $GLOBALS['post'] ?? null,
            'id'         => $GLOBALS['id'] ?? null,
            'authordata' => $GLOBALS['authordata'] ?? null,
        ];
    }

    /**
     * Puts back the current post after a loop or a template. wp_reset_postdata() goes to the main
     * query's post, also inside another loop.
     *
     * @since 2.0.0
     * @param array{post: \WP_Post|null, id: int|null, authordata: \WP_User|false|null} $previous From current_post().
     * @return void
     */
    public static function restore_post( $previous ) {
        // phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- Puts back the values from before the loop.
        $GLOBALS['post'] = $previous['post'];

        if ( ! $previous['post'] instanceof \WP_Post ) {
            // An author archive without posts still has its author.
            $GLOBALS['id']         = $previous['id'];
            $GLOBALS['authordata'] = $previous['authordata'];
        } elseif ( ( $GLOBALS['id'] ?? 0 ) !== $previous['post']->ID ) {
            setup_postdata( $previous['post'] );
        }
        // phpcs:enable WordPress.WP.GlobalVariablesOverride.Prohibited
    }

    /**
     * The part of a search's meta query that its sort order refers to by name.
     *
     * @since 2.0.0
     * @param mixed $meta_query Meta query.
     * @param mixed $orderby    Query orderby.
     * @return array<int|string, mixed> Meta query, or an empty array when the sort order does not need one.
     */
    private static function sort_meta_query( $meta_query, $orderby ) {
        $names = is_array( $orderby ) ? array_keys( $orderby ) : explode( ' ', (string) $orderby );

        foreach ( (array) $meta_query as $name => $clause ) {
            if ( ! is_array( $clause ) ) {
                continue;
            }

            if ( isset( $clause['key'] ) && in_array( $name, $names, true ) ) {
                // The search conditions were already applied when the recipes were found.
                return array_filter(
                    (array) $meta_query,
                    function ( $sibling ) {
                        return ! is_array( $sibling ) || ( isset( $sibling['key'] ) && '_recipe_settings' !== $sibling['key'] );
                    }
                );
            }

            if ( ! isset( $clause['key'] ) ) {
                $nested = self::sort_meta_query( $clause, $orderby );
                if ( $nested ) {
                    return $nested;
                }
            }
        }

        return [];
    }

    /**
     * Leaves out password-protected search results by other authors.
     *
     * @since 2.0.0
     * @param array<int, int> $recipe_ids Recipe IDs.
     * @return array<int, int>
     */
    private static function without_protected_matches( $recipe_ids ) {
        // A visitor's search already leaves out every protected recipe.
        if ( ! $recipe_ids || ! is_user_logged_in() ) {
            return $recipe_ids;
        }

        _prime_post_caches( $recipe_ids, false, false );
        $user_id = get_current_user_id();

        return array_values(
            array_filter(
                $recipe_ids,
                function ( $id ) use ( $user_id ) {
                    $recipe_post = get_post( $id );

                    return $recipe_post && ( '' === $recipe_post->post_password || (int) $recipe_post->post_author === $user_id );
                }
            )
        );
    }

    /**
     * Leaves out members-only search results the visitor can't view, unless the title has every searched word.
     *
     * @since 2.0.0
     * @param array<int, int> $recipe_ids Recipe IDs.
     * @param string          $search     Searched text.
     * @return array<int, int>
     */
    private static function without_restricted_matches( $recipe_ids, $search ) {
        if ( ! $recipe_ids || ! self::search_needs_membership_checks() ) {
            return $recipe_ids;
        }

        global $wpdb;

        // Titles are public, so a recipe found by its title stays. MySQL compares them, as in the search itself.
        $allowed = [];
        $words   = preg_split( '/\s+/u', $search, -1, PREG_SPLIT_NO_EMPTY );
        if ( $words ) {
            $ids    = implode( ',', array_map( 'intval', $recipe_ids ) );
            $titles = [];
            foreach ( $words as $word ) {
                $titles[] = $wpdb->prepare( 'post_title LIKE %s', '%' . $wpdb->esc_like( $word ) . '%' );
            }
            $titles = implode( ' AND ', $titles );

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL -- Values are prepared or cast above.
            $allowed = array_map( 'intval', $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE ID IN ( {$ids} ) AND {$titles}" ) );
        }

        /**
         * Filters how many recipes one search checks for membership. Matches past the limit are left out,
         * unless their title has every searched word.
         *
         * @since 2.0.0
         * @param int $limit Number of recipes.
         */
        $limit = max( 0, (int) apply_filters( 'cooked_membership_search_limit', 1000 ) );
        $check = array_slice( array_diff( $recipe_ids, $allowed ), 0, $limit );

        foreach ( array_chunk( $check, 100 ) as $ids ) {
            _prime_post_caches( $ids );
            foreach ( $ids as $id ) {
                if ( ! self::membership_restricted( $id ) ) {
                    $allowed[] = $id;
                }
            }
        }

        return array_values( array_intersect( $recipe_ids, $allowed ) );
    }

    /**
     * Leaves members-only recipes out of WordPress's own searches (theme, feeds, REST API),
     * with the same rules as the recipe search.
     *
     * Queries that check their results themselves set cooked_membership_checked.
     *
     * @since 2.0.0
     * @param string    $search Search SQL.
     * @param \WP_Query $query  Query.
     * @return string
     */
    public static function hide_restricted_matches( $search, $query ) {
        global $wpdb;

        if ( '' === trim( (string) $search ) || $query->get( 'cooked_membership_checked' ) || ! self::search_needs_membership_checks() ) {
            return $search;
        }

        $post_types = array_filter( (array) $query->get( 'post_type' ) );
        if ( ! $post_types || in_array( 'any', $post_types, true ) ) {
            $post_types = get_post_types( [ 'exclude_from_search' => false ] );
        }

        if ( ! in_array( 'cp_recipe', $post_types, true ) || current_user_can( 'edit_others_posts' ) || current_user_can( 'approve_cooked_recipes' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- Cooked capability.
            return $search;
        }

        $text    = (string) $query->get( 's' );
        $columns = array_filter( (array) $query->get( 'search_columns' ) );

        // Arguments from other plugins, such as a language, must apply here too.
        $matches = new \WP_Query(
            array_merge(
                $query->query_vars,
                [
                    'post_type'                 => 'cp_recipe',
                    's'                         => wp_slash( $text ),
                    'fields'                    => 'ids',
                    'posts_per_page'            => -1,
                    'nopaging'                  => true,
                    'feed'                      => '',
                    'orderby'                   => 'none',
                    'no_found_rows'             => true,
                    'cooked_membership_checked' => true,
                ]
            )
        );

        // With these options a match can depend on the text even when the title has every word.
        $other_match = $query->get( 'sentence' ) || $query->get( 'exact' ) || ( $columns && ! in_array( 'post_title', $columns, true ) );
        $title       = $other_match ? '' : $text;
        $ids         = array_map(
            function ( $id ) {
                return $id instanceof \WP_Post ? $id->ID : (int) $id;
            },
            (array) $matches->posts
        );
        $allowed     = self::without_restricted_matches( $ids, $title );
        $allowed     = implode( ',', $allowed ? $allowed : [ 0 ] );

        return $search . " AND ( {$wpdb->posts}.post_type <> 'cp_recipe' OR {$wpdb->posts}.ID IN ( {$allowed} ) ) ";
    }

    /**
     * Leaves out search results that only match a guest submitter's name or email.
     *
     * @since 2.0.0
     * @param array<int, int|\WP_Post> $recipe_ids Recipe IDs found by the settings search.
     * @param array<string, mixed>     $args       Search query arguments.
     * @return array<int, int>
     */
    private static function without_guest_matches( $recipe_ids, $args ) {
        global $wpdb;

        $recipe_ids = array_map(
            function ( $id ) {
                return $id instanceof \WP_Post ? $id->ID : (int) $id;
            },
            $recipe_ids
        );

        $matches = [];
        $clauses = (array) $args['meta_query'];
        while ( $clauses ) {
            $clause = array_shift( $clauses );
            if ( ! is_array( $clause ) ) {
                continue;
            }
            if ( ! isset( $clause['key'] ) ) {
                // Add-ons can nest the search conditions (Cooked Pro's rating sort does).
                $clauses = array_merge( $clauses, array_values( $clause ) );
            } elseif ( '_recipe_settings' === $clause['key'] && isset( $clause['value'] ) && is_string( $clause['value'] ) ) {
                $matches[] = $wpdb->prepare( 'guest.settings LIKE %s', '%' . $wpdb->esc_like( $clause['value'] ) . '%' );
            }
        }

        if ( ! $recipe_ids || ! $matches ) {
            return $recipe_ids;
        }

        $match       = '( ' . implode( ' AND ', $matches ) . ' ) OR guest.title_match';
        $title_match = ! empty( $args['_cooked_title'] ) ? self::title_where( $args['_cooked_title'] ) : '0';

        // Cuts the serialized guest_name and guest_email values out of the settings.
        $settings = "{$wpdb->postmeta}.meta_value";
        foreach ( [ 's:10:"guest_name";s:', 's:11:"guest_email";s:' ] as $field ) {
            $start    = $wpdb->prepare( "LOCATE( %s, {$settings} )", $field ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Built here from a column name.
            $end      = "LOCATE( '\";', {$settings}, {$start} + " . strlen( $field ) . ' )';
            $settings = "INSERT( {$settings}, {$start}, {$end} + 2 - {$start}, '' )";
        }

        $ids = implode( ',', array_map( 'intval', $recipe_ids ) );

        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Values are prepared or cast above.
        $guest_matches = $wpdb->get_col(
            "SELECT guest.ID FROM (
                SELECT {$wpdb->posts}.ID, ( {$title_match} ) AS title_match, {$settings} AS settings
                FROM {$wpdb->posts}
                INNER JOIN {$wpdb->postmeta} ON {$wpdb->postmeta}.post_id = {$wpdb->posts}.ID AND {$wpdb->postmeta}.meta_key = '_recipe_settings'
                WHERE {$wpdb->posts}.ID IN ( {$ids} ) AND LOCATE( '\"guest_', {$wpdb->postmeta}.meta_value ) > 0
            ) AS guest
            WHERE NOT ( {$match} )"
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, PluginCheck.Security.DirectDB.UnescapedDBParameter

        // A cooked_query_where_filter clause can break this query, and then nothing tells the guest matches apart.
        if ( $wpdb->last_error ) {
            return [];
        }

        return array_values( array_diff( $recipe_ids, array_map( 'intval', $guest_matches ) ) );
    }

    /**
     * A recipe's settings, including title, author and ID.
     *
     * @param int  $post_id Recipe ID.
     * @param bool $bc      Convert settings saved by Cooked 2.x.
     * @return array<string, mixed>|null Settings, an empty array if the recipe does not exist, or null without an ID.
     */
    public static function get_settings( $post_id, $bc = true ) {
        if ( ! $post_id ) {
			return null;
        }

        $recipe_post = get_post( $post_id );
        // The recipe may have been deleted (e.g. mid-request, or a stale ID in a shortcode).
        if ( ! $recipe_post ) {
            return [];
        }

        $recipe_settings = RecipeMeta::with_valid_types( get_post_meta( $post_id, '_recipe_settings', true ) );

        $recipe_settings['title'] = get_the_title( $post_id );

        // Check for nutrition data.
        if ( ! isset( $recipe_settings['nutrition'] ) ) :
            $recipe_settings['nutrition']             = [];
            $recipe_settings['nutrition']['servings'] = 1;
        endif;

        // Backwards Compatibility with Cooked 2.x.
        if ( ! isset( $recipe_settings['cooked_version'] ) && $bc ) :
            $c2_recipe_settings = self::get_c2_recipe_meta( $post_id );
            if ( ! empty( $c2_recipe_settings ) ) :
                $recipe_settings = self::sync_c2_recipe_settings( $c2_recipe_settings, $post_id );
            endif;
        endif;

        // A layout stored with the recipe is only used while it follows no template.
        $template = Templates::for_recipe( $post_id );
        if ( $template ) {
            $recipe_settings['content'] = $template['content'];
        }

        // Get the author information.
        $recipe_settings['author'] = \Cooked_Users::get( (int) $recipe_post->post_author, true );

        // Include the Post ID.
        $recipe_settings['id'] = $post_id;

        $recipe_settings = apply_filters( 'cooked_single_recipe_settings', $recipe_settings, $post_id );

        return $recipe_settings;
    }

    /**
     * Sets the requested (or default) category for the recipe query.
     *
     * @return void
     */
    public function check_recipe_query() {
        global $_cooked_settings, $recipe_query;

        if ( ! isset( $recipe_query['cp_recipe_category'] ) ) :
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only browse category filter.
            $requested_category                 = isset( $_GET['cp_recipe_category'] ) ? absint( wp_unslash( $_GET['cp_recipe_category'] ) ) : 0;
            $recipe_query['cp_recipe_category'] = $requested_category ? $requested_category : ( ! self::default_filters_cleared() && ! empty( $_cooked_settings['browse_default_cp_recipe_category'] ) ? $_cooked_settings['browse_default_cp_recipe_category'] : false ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Public global shared with Cooked Pro and theme templates.
        endif;
    }

    /**
     * Whether the visitor removed the site's default browse filters.
     *
     * @since 2.0.0
     * @return bool
     */
    public static function default_filters_cleared() {
        return ! empty( $_GET['cooked_show_all'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only browse filter flag.
    }

    /**
     * The text searched for on the browse page, as typed. Escape it before output.
     *
     * @since 2.0.0
     * @return string
     */
    private static function searched_text() {
        // Values from a query string are slashed, those from a pretty URL are not.
        return wp_check_invalid_utf8( wp_unslash( urldecode( (string) get_query_var( 'cooked_search_s', '' ) ) ) );
    }

    /**
     * Formerly added the recipe title search to a query. Queries with _cooked_title now get it on their own.
     *
     * @deprecated 2.0.0
     * @param \WP_Query|null $q Query.
     * @return void
     */
    public static function cooked_pre_get_posts( $q = null ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Kept for 1.x callers.
        _deprecated_function( 'Cooked_Recipes::cooked_pre_get_posts', '2.0.0' );
    }

    /**
     * Makes a recipe search also match titles.
     *
     * @since 2.0.0
     * @param array<string, string>    $sql               JOIN and WHERE clauses.
     * @param array<int|string, mixed> $queries           Meta queries.
     * @param string                   $type              Type of meta.
     * @param string                   $primary_table     Primary table.
     * @param string                   $primary_id_column Primary ID column.
     * @param object|null              $query             Query the clauses belong to.
     * @return array<string, string>
     */
    public static function search_recipe_titles( $sql, $queries, $type, $primary_table, $primary_id_column, $query = null ) {
        // A query without a meta_query can still have meta clauses, for example to sort by a meta key.
        if ( ! $query instanceof \WP_Query || ! $query->get( '_cooked_title' ) || ! $query->get( 'meta_query' ) ) {
            return $sql;
        }

        $title      = self::title_where( $query->get( '_cooked_title' ) );
        $conditions = mb_substr( $sql['where'], 5 );

        $sql['where'] = '' === trim( $conditions ) ? " AND ( {$title} ) " : " AND ( {$title} OR {$conditions} ) ";

        return $sql;
    }

    /**
     * The WHERE condition that matches recipe titles in a search.
     *
     * @since 2.0.0
     * @param string $title Searched title.
     * @return string
     */
    private static function title_where( $title ) {
        global $wpdb;

        return apply_filters( 'cooked_query_where_filter', $wpdb->prepare( "{$wpdb->posts}.post_title LIKE %s", '%' . $wpdb->esc_like( $title ) . '%' ) );
    }

    /**
     * Outputs a compact list of recipes.
     *
     * @param string                              $orderby     date or ids.
     * @param int|string                          $show        Number of recipes.
     * @param array<int, int|string>|string|false $recipes     Recipe IDs, when ordering by ID.
     * @param string|false                        $width       List width.
     * @param bool|string                         $hide_image  Hide the images.
     * @param bool|string                         $hide_author Hide the authors.
     * @return void
     */
    public static function recipe_list( $orderby = 'date', $show = 5, $recipes = false, $width = false, $hide_image = false, $hide_author = false ) {
        global $_cooked_settings;

        $width = \Cooked_Functions::css_width( $width );

        $args = [
            'post_type'      => 'cp_recipe',
            'posts_per_page' => $show,
            'post_status'    => 'publish',
            'orderby'        => $orderby,
            'order'          => 'DESC',
        ];

        if ( ! empty( $recipes ) ) {
            $args['posts_per_page'] = -1;
            $args['orderby']        = 'post__in';
            $args['order']          = 'ASC';
            $args['post__in']       = $recipes;
        }

        $recipes = \Cooked_Recipes::get( $args );

        if ( isset( $recipes['raw'] ) ) :
			unset( $recipes['raw'] );
endif;
        $recipe_list = [];

        if ( ! empty( $recipes ) ) :

            echo '<div class="cooked-shortcode-recipe-list">';

			foreach ( $recipes as $key => $recipe ) :

				$rid             = $recipe['id'];
				$has_image_class = has_post_thumbnail( (int) $rid ) && ! $hide_image ? ' cooked-srl-has-image' : '';

				echo '<div class="cooked-srl-single' . esc_attr( $has_image_class ) . '" style="width:100%; max-width:' . esc_attr( $width ) . '">';

					echo has_post_thumbnail( (int) $rid ) && ! $hide_image ? '<div class="cooked-srl-image"><a href="' . esc_url( (string) get_permalink( (int) $rid ) ) . '" tabindex="-1" aria-hidden="true">' . wp_kses_post( get_the_post_thumbnail( $rid, 'thumbnail' ) ) . '</a></div>' : '';

					echo '<div class="cooked-srl-content">';

						echo '<div class="cooked-srl-title"><a href="' . esc_url( (string) get_permalink( (int) $rid ) ) . '">' . esc_html( $recipe['title'] ) . '</a></div>';

				if ( in_array( 'author', $_cooked_settings['recipe_info_display_options'], true ) && ! $hide_author && ! empty( $recipe['author']['name'] ) ) :
					echo '<div class="cooked-srl-author">';
					$author = $recipe['author'];
					/* translators: stating the recipe author with a "By" in front of it. (ex: "By John Smith")  */
					printf( esc_html__( 'By %s', 'cooked' ), '<strong>' . wp_kses_post( $author['name'] ) . '</strong>' );
					echo '</div>';
						endif;

					echo '</div>';

                    echo '</div>';
                    endforeach;

            echo '</div>';

        endif;
    }

    /**
     * A recipe card.
     *
     * @param array<string, mixed>|int|string $rid          Recipe ID, or a recipe row from get().
     * @param string|false                    $width        Card width.
     * @param bool|string                     $hide_image   Hide the image.
     * @param bool|string                     $hide_title   Hide the title.
     * @param bool|string                     $hide_excerpt Hide the excerpt.
     * @param bool|string                     $hide_author  Hide the author.
     * @param string|false                    $style        Card style.
     * @param string                          $url          Page the card links to. Empty for the recipe's own page.
     * @return string|false Card HTML, or an empty string when the recipe is not published.
     */
    public static function card( $rid, $width = false, $hide_image = false, $hide_title = false, $hide_excerpt = false, $hide_author = false, $style = false, $url = '' ) {
        global $_cooked_settings;

        $recipe = self::card_settings( $rid );
        if ( empty( $recipe['id'] ) ) {
            return '';
        }

        $rid         = $recipe['id'];
        $style_class = $style ? ' cooked-recipe-card-' . esc_attr( $style ) : '';

        // A password-protected or members-only recipe keeps its excerpt private.
        $hide_excerpt = $hide_excerpt || empty( $recipe['excerpt'] ) || ! self::visitor_can_view( (int) $rid );

        $width = \Cooked_Functions::css_width( $width );

        ob_start();

        echo '<a href="' . esc_url( $url ? $url : (string) get_permalink( (int) $rid ) ) . '" class="cooked-recipe-card' . esc_attr( $style_class ) . '" style="width:100%; max-width:' . esc_attr( $width ) . '">';

            do_action( 'cooked_recipe_grid_before_recipe', $recipe );

            do_action( 'cooked_recipe_grid_before_image', $recipe );

            echo has_post_thumbnail( (int) $rid ) && ! $hide_image ? '<span class="cooked-recipe-card-image" style="background-image:url(' . esc_url( (string) get_the_post_thumbnail_url( $recipe['id'], 'cooked-medium' ) ) . ');"></span>' : '';

            echo '<span class="cooked-recipe-card-content">';

                do_action( 'cooked_recipe_grid_before_name', $recipe );

                echo ! $hide_title ? '<span class="cooked-recipe-card-title">' . esc_html( $recipe['title'] ) . '</span>' : '';

                do_action( 'cooked_recipe_grid_after_name', $recipe );

		if ( $hide_excerpt && ! $hide_title && ! $hide_author ) :
			echo '<span class="cooked-recipe-card-sep"></span>';
endif;

                do_action( 'cooked_recipe_grid_before_author', $recipe );

		if ( in_array( 'author', $_cooked_settings['recipe_info_display_options'], true ) && ! $hide_author && ! empty( $recipe['author']['name'] ) ) :
			echo '<span class="cooked-recipe-card-author">';
				$author = $recipe['author'];
				/* translators: stating the recipe author with a "By" in front of it. (ex: "By John Smith")  */
				echo wp_kses_post( sprintf( __( 'By %s', 'cooked' ), '<strong>' . esc_html( $author['name'] ) . '</strong>' ) );
			echo '</span>';
                endif;

                do_action( 'cooked_recipe_grid_after_author', $recipe );

		if ( ( ! $hide_excerpt && ! $hide_title ) || ( ! $hide_excerpt && ! $hide_author ) ) :
			echo '<span class="cooked-recipe-card-sep"></span>';
endif;

                do_action( 'cooked_recipe_grid_before_excerpt', $recipe );

                echo ! $hide_excerpt ? '<span class="cooked-recipe-card-excerpt">' . wp_kses_post( $recipe['excerpt'] ) . '</span>' : '';

                do_action( 'cooked_recipe_grid_after_excerpt', $recipe );

            echo '</span>';

            do_action( 'cooked_recipe_grid_after_recipe', $recipe );

        echo '</a>';

        return ob_get_clean();
    }

    /**
     * Set while the print view is rendering, so is_print_request() covers embed prints too.
     *
     * @var bool
     */
    private static $rendering_print = false;

    /**
     * Set while an embedding page is rendered to check it really shows the recipe.
     *
     * @var bool
     */
    private static $checking_embed = false;

    /**
     * Whether this request renders the recipe print view.
     *
     * @since 1.17.0
     * @return bool
     */
    public static function is_print_request() {
        if ( self::$rendering_print ) {
            return true;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only print view flag.
        return is_singular( 'cp_recipe' ) && isset( $_GET['print'] );
    }

    /**
     * Shows the print view for ?print requests. With public recipes disabled, recipes print
     * only from a page that embeds them (?cooked_print=<recipe ID>).
     *
     * @return void
     */
    public function print_recipe_template() {
        if ( self::$checking_embed ) {
            return;
        }

        if ( self::public_recipes_disabled() ) {
            $this->print_embedded_recipe();
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only print view flag.
        if ( is_singular( 'cp_recipe' ) && isset( $_GET['print'] ) ) {
            if ( self::print_post_blocked( get_queried_object() ) ) {
                return;
            }

            self::render_print_template();
        }
    }

    /**
     * Prints a recipe from the page that embeds it (?cooked_print=<recipe ID>), once the
     * page is viewable and really shows that recipe.
     *
     * @since 1.17.0
     * @return void
     */
    private function print_embedded_recipe() {
        $recipe_id = absint( get_query_var( 'cooked_print' ) );
        if ( ! $recipe_id || ! is_singular() ) {
            return;
        }

        $page = get_queried_object();
        if ( ! $page instanceof \WP_Post ) {
            return;
        }

        if ( self::print_post_blocked( $page ) ) {
            return;
        }

        if ( ! self::content_has_self_recipe_embed_shortcode( $page->post_content, $recipe_id ) ) {
            return;
        }

        if ( empty( self::get( $recipe_id, true ) ) ) {
            return;
        }

        self::$checking_embed = true;
        try {
            $rendered = apply_filters( 'the_content', $page->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core hook.
        } finally {
            self::$checking_embed = false;
        }

        if ( ! is_string( $rendered ) || false === strpos( $rendered, 'id="cooked-recipe-embed-' . $recipe_id . '"' ) ) {
            return;
        }

        $recipe_post = get_post( $recipe_id );
        if ( ! $recipe_post instanceof \WP_Post || 'cp_recipe' !== $recipe_post->post_type ) {
            return;
        }

        if ( self::print_post_blocked( $recipe_post ) ) {
            return;
        }

        global $wp_query;
        // wp_head() restores the global post from the main query.
        $wp_query->post  = $recipe_post;
        $GLOBALS['post'] = $recipe_post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The print template renders this recipe.
        setup_postdata( $recipe_post );
        self::render_print_template();
    }

    /**
     * Whether a post may not be printed by the current visitor.
     *
     * Logged-out visitors do not have the read capability. Published posts stay printable.
     *
     * @param mixed $post Post to print.
     * @return bool
     */
    private static function print_post_blocked( $post ) {
        if ( ! $post instanceof \WP_Post ) {
            return true;
        }

        if ( post_password_required( $post ) || self::membership_restricted( $post ) ) {
            return true;
        }

        if ( 'cp_recipe' === $post->post_type ) {
            return ! self::status_is_readable( $post );
        }

        return ! is_post_publicly_viewable( $post ) && ! current_user_can( 'read_post', $post->ID );
    }

    /**
     * Loads the print template and ends the request.
     *
     * @since 1.17.0
     * @return void
     */
    private static function render_print_template() {
        self::$rendering_print = true;
        remove_action( 'wp_head', [ 'Cooked_SEO', 'print_page_schema' ] );
        add_action( 'wp_enqueue_scripts', 'cooked_print_enqueues', 99 );
        load_template( TemplateLoader::locate( 'recipe-print.php', COOKED_DIR . 'templates/front/recipe-print.php' ), false );
        exit;
    }

    /**
     * Whether "Disable Public Recipes" is on (Settings > General > Advanced Settings).
     *
     * @since 2.0.0
     * @return bool
     */
    public static function public_recipes_disabled() {
        global $_cooked_settings;
        return isset( $_cooked_settings['advanced'] ) && is_array( $_cooked_settings['advanced'] ) && in_array( 'disable_public_recipes', $_cooked_settings['advanced'], true );
    }

    /**
     * With public recipes disabled, the REST recipe collection is empty for anyone who
     * can't edit recipes. Backs up Cooked_Post_Types::restrict_recipe_rest() whatever the
     * request's route looks like.
     *
     * @since 2.0.0
     * @param array<string, mixed> $args WP_Query arguments for the REST collection.
     * @return array<string, mixed>
     */
    public function rest_hide_private_recipes( $args ) {
        if ( self::public_recipes_disabled() && ! current_user_can( 'edit_cooked_recipes' ) ) {
            $args['post__in'] = [ 0 ];
        }
        return $args;
    }

    /**
     * With public recipes disabled, single REST recipes are refused to anyone who can't
     * edit recipes.
     *
     * @since 2.0.0
     * @param \WP_REST_Response $response The prepared recipe.
     * @return \WP_REST_Response|\WP_Error
     */
    public function rest_hide_private_recipe( $response ) {
        if ( self::public_recipes_disabled() && ! current_user_can( 'edit_cooked_recipes' ) ) {
            return new \WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to view this recipe.', 'cooked' ), [ 'status' => rest_authorization_required_code() ] );
        }
        return $response;
    }

    /**
     * Prints the site logo in the print view, if enabled.
     *
     * @return void
     */
    public static function print_logo() {
        global $_cooked_settings;

        $print_view_options = isset( $_cooked_settings['print_view_display_options'] ) && is_array( $_cooked_settings['print_view_display_options'] )
            ? $_cooked_settings['print_view_display_options']
            : [];

        if ( ! in_array( 'site_logo', $print_view_options, true ) ) {
            return;
        }

        echo '<div id="cooked-print-logo">';

        $logo_id = get_theme_mod( 'custom_logo' );
        if ( $logo_id ) {
            echo wp_get_attachment_image(
                $logo_id,
                'full',
                false,
                [
                    'alt'   => get_bloginfo( 'name' ),
                    'class' => 'cooked-print-logo-image',
                ]
            );
        } else {
            echo '<span class="cooked-print-logo-text">' . esc_html( get_bloginfo( 'name' ) ) . '</span>';
        }

        echo '</div>';
    }

    /**
     * Hides recipe content restricted by a membership plugin.
     *
     * @param string            $content     Recipe content.
     * @param \WP_Post|int|null $recipe_post Recipe the content belongs to. Defaults to the current post.
     * @return string
     */
    public static function vendor_checks( $content, $recipe_post = null ) {
        $post = $recipe_post ? $recipe_post : ( $GLOBALS['post'] ?? null );

        return self::membership_restricted( $post ) ? self::membership_message( $post ) : $content;
    }

    /**
     * Whether anything on the site can restrict recipes to members.
     *
     * @since 2.0.0
     * @return bool
     */
    public static function has_membership_checks() {
        return function_exists( 'wc_memberships_user_can' ) || has_filter( 'cooked_membership_restricted' );
    }

    /**
     * Whether a search has to check its recipes for membership. False when WooCommerce Memberships
     * has no content restriction rule that can apply to recipes and nothing else restricts them.
     *
     * @since 2.0.0
     * @return bool
     */
    public static function search_needs_membership_checks() {
        if ( ! self::has_membership_checks() ) {
            return false;
        }

        if ( has_filter( 'cooked_membership_restricted' ) || ! function_exists( 'wc_memberships' ) ) {
            return true;
        }

        $plugin = wc_memberships();
        $rules  = is_object( $plugin ) && method_exists( $plugin, 'get_rules_instance' ) ? $plugin->get_rules_instance() : null;
        $rules  = is_object( $rules ) && method_exists( $rules, 'get_rules' ) ? $rules->get_rules( [ 'rule_type' => 'content_restriction' ] ) : null;

        // Without a clear answer, every recipe is checked.
        if ( ! is_array( $rules ) ) {
            return true;
        }

        foreach ( $rules as $rule ) {
            if ( ! is_object( $rule ) || ! method_exists( $rule, 'get_content_type' ) || ! method_exists( $rule, 'get_content_type_name' ) ) {
                return true;
            }

            // Taxonomy rules can apply to recipes too.
            if ( 'post_type' !== $rule->get_content_type() || 'cp_recipe' === $rule->get_content_type_name() ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether a membership plugin hides a post from a user. WooCommerce Memberships is
     * supported as is, others through the cooked_membership_restricted filter. Users who can
     * edit the post always see it.
     *
     * @since 2.0.0
     * @param \WP_Post|int|null $post    Post or post ID.
     * @param int|null          $user_id User ID, 0 for a logged-out visitor. Defaults to the current visitor.
     * @return bool
     */
    public static function membership_restricted( $post, $user_id = null ) {
        if ( ! $post || ! self::has_membership_checks() ) {
            return false;
        }

        $post = get_post( $post );
        if ( ! $post ) {
            return false;
        }

        $user_id = null === $user_id ? get_current_user_id() : (int) $user_id;
        if ( $user_id && user_can( $user_id, 'edit_post', $post->ID ) ) {
            return false;
        }

        $restricted = self::woocommerce_restricted( $post, $user_id );

        /**
         * Filters whether a post is hidden from a user because they are not a member.
         *
         * Runs for recipes in lists and searches too, so keep it fast. Does not run for users who can edit the post.
         *
         * @since 2.0.0
         * @param bool     $restricted Whether the post is hidden.
         * @param \WP_Post $post       The post.
         * @param int      $user_id    The user ID, 0 for a logged-out visitor.
         */
        return (bool) apply_filters( 'cooked_membership_restricted', $restricted, $post, $user_id );
    }

    /**
     * Whether WooCommerce Memberships hides a post from a user.
     *
     * @since 2.0.0
     * @param \WP_Post $post    Post.
     * @param int      $user_id User ID, 0 for a logged-out visitor.
     * @return bool
     */
    private static function woocommerce_restricted( $post, $user_id ) {
        if ( ! function_exists( 'wc_memberships_user_can' ) || ! function_exists( 'wc_memberships_is_post_content_restricted' ) ) {
            return false;
        }

        // wc_memberships_user_can() refuses users without an active membership, even for unrestricted posts.
        if ( ! wc_memberships_is_post_content_restricted( $post->ID ) ) {
            return false;
        }

        return ! $user_id || ! wc_memberships_user_can( $user_id, 'view', [ $post->post_type => $post->ID ] );
    }

    /**
     * Keeps WooCommerce Memberships from running the_content on a recipe to make its excerpt.
     * The recipe template would ask for the members-only message again, without end.
     *
     * @since 2.0.0
     * @param bool $apply Whether to run the_content.
     * @return bool
     */
    public static function filter_membership_excerpt( $apply ) {
        return 'cp_recipe' === get_post_type() ? false : $apply;
    }

    /**
     * The message shown in place of a members-only post.
     *
     * @since 2.0.0
     * @param \WP_Post|int $post Post or post ID.
     * @return string
     */
    public static function membership_message( $post ) {
        $post = get_post( $post );

        if ( $post && class_exists( 'WC_Memberships_User_Messages' ) && self::woocommerce_restricted( $post, get_current_user_id() ) ) {
            $user_id = get_current_user_id();
            $start   = $user_id && function_exists( 'wc_memberships_get_user_access_start_time' )
                ? (int) wc_memberships_get_user_access_start_time( $user_id, 'view', [ $post->post_type => $post->ID ], true )
                : 0;

            // Members whose access starts later see the date instead of an offer to buy.
            $code = $start > time() ? 'content_delayed' : 'content_restricted';
            $args = [ 'post' => $post ];
            if ( 'content_delayed' === $code ) {
                $args['access_time'] = $start;
            }
            $message = (string) \WC_Memberships_User_Messages::get_message_html( $code, $args );
        } else {
            $message = '<p>' . esc_html__( 'This recipe is for members only.', 'cooked' ) . '</p>';
        }

        /**
         * Filters the message shown in place of a members-only post.
         *
         * @since 2.0.0
         * @param string        $message The message HTML.
         * @param \WP_Post|null $post    The post.
         */
        return (string) apply_filters( 'cooked_membership_message', $message, $post );
    }

    /**
     * Whether the current visitor may see a recipe's content.
     *
     * @since 2.0.0
     * @param int $recipe_id Recipe ID.
     * @return bool
     */
    public static function visitor_can_view( $recipe_id ) {
        if ( current_user_can( 'edit_post', $recipe_id ) ) {
            return true;
        }

        return ! post_password_required( $recipe_id ) && ! self::membership_restricted( $recipe_id );
    }

    /**
     * Empties the excerpt of recipes the visitor may not view, until the returned filter is
     * removed from 'cooked_single_recipe_settings' (priority PHP_INT_MAX).
     *
     * For lists: theme copies of older list templates print the excerpt without a check.
     *
     * @since 2.0.0
     * @return callable The filter.
     */
    public static function hide_private_excerpts() {
        $filter = static function ( $recipe_settings, $recipe_id ) {
            if ( ! empty( $recipe_settings['excerpt'] ) && ! self::visitor_can_view( (int) $recipe_id ) ) {
                $recipe_settings['excerpt'] = '';
            }
            return $recipe_settings;
        };
        add_filter( 'cooked_single_recipe_settings', $filter, PHP_INT_MAX, 2 );

        return $filter;
    }

    /**
     * Whether a recipe's post status lets a user read it. Passwords and memberships are not checked.
     *
     * Not is_post_publicly_viewable(): that is false for embedded recipes when public recipes are disabled.
     *
     * @since 2.0.0
     * @param \WP_Post|int $post    Recipe or recipe ID.
     * @param int|null     $user_id User ID, 0 for a logged-out visitor. Default is the current user.
     * @return bool
     */
    public static function status_is_readable( $post, $user_id = null ) {
        $post = get_post( $post );
        if ( ! $post ) {
            return false;
        }

        $status = get_post_status_object( $post->post_status );
        if ( $status && $status->public ) {
            return true;
        }

        return user_can( $user_id ?? get_current_user_id(), 'read_post', $post->ID );
    }

    /**
     * Adds category filters to the recipe list screen.
     *
     * @return void
     */
    public function filter_recipes_by_taxonomy() {
        global $typenow, $cooked_taxonomies_shown;
        $taxonomies = apply_filters( 'cooked_active_taxonomies', [ 'cp_recipe_category' ] );
        if ( 'cp_recipe' === $typenow ) :
            foreach ( $taxonomies as $taxonomy ) :
                if ( ( is_array( $cooked_taxonomies_shown ) && ! in_array( $taxonomy, $cooked_taxonomies_shown, true ) ) || ! is_array( $cooked_taxonomies_shown ) ) :
                    $cooked_taxonomies_shown[] = $taxonomy;
                    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only admin taxonomy filter.
                    $selected       = isset( $_GET[ $taxonomy ] ) ? absint( wp_unslash( $_GET[ $taxonomy ] ) ) : '';
                    $info_taxonomy  = get_taxonomy( $taxonomy );
                    $taxonomy_label = $info_taxonomy ? $info_taxonomy->label : $taxonomy;

                    /* translators: For showing "All" of a taxonomy (ex: "All Burgers")  */
                    $all_string = sprintf( __( 'All %s', 'cooked' ), $taxonomy_label );

                    wp_dropdown_categories(
                        [
							'show_option_all' => $all_string,
							'taxonomy'        => $taxonomy,
							'name'            => $taxonomy,
							'orderby'         => 'name',
							'selected'        => $selected,
							'show_count'      => true,
							'hide_empty'      => true,
						]
                    );
                endif;
            endforeach;
        endif;
    }

    /**
     * Filters the recipe list screen by the chosen category.
     *
     * @param \WP_Query $query Query.
     * @return void
     */
    public function custom_taxonomy_in_query( $query ) {
        global $pagenow;
        $taxonomies = apply_filters( 'cooked_active_taxonomies', [ 'cp_recipe_category' ] );
        $q_vars     = &$query->query_vars;

        foreach ( $taxonomies as $taxonomy ) :
            if ( 'edit.php' === $pagenow && isset( $q_vars['post_type'] ) && 'cp_recipe' === $q_vars['post_type'] && isset( $q_vars[ $taxonomy ] ) && is_numeric( $q_vars[ $taxonomy ] ) && 0 !== (int) $q_vars[ $taxonomy ] ) :
                $term = get_term_by( 'id', (int) $q_vars[ $taxonomy ], $taxonomy );
                if ( $term ) {
                    $q_vars[ $taxonomy ] = $term->slug;
                }
            endif;
        endforeach;
    }

    /**
     * Normalizes a taxonomy query value (a slug, a comma-separated list or an array).
     *
     * @param mixed $value Query value.
     * @return array<int, string>
     */
    public static function taxonomy_query_terms( $value ) {
        if ( is_array( $value ) ) {
            $values = $value;
        } else {
            $values = explode( ',', (string) $value );
        }

        $terms = [];

        foreach ( $values as $term ) {
            if ( ! is_scalar( $term ) ) {
                continue;
            }

            $term = trim( sanitize_text_field( (string) $term ) );

            if ( '' !== $term ) {
                $terms[] = $term;
            }
        }

        return array_values( array_unique( $terms ) );
    }

    /**
     * Whether a list of taxonomy terms should be queried by ID or by slug.
     *
     * @param array<int, string> $terms Normalized terms.
     * @return string
     */
    public static function taxonomy_query_field( $terms ) {
        $numeric = array_filter(
            $terms,
            static function ( $term ) {
                return is_numeric( $term );
            }
        );

        return count( $numeric ) === count( $terms ) ? 'id' : 'slug';
    }

    /**
     * Resolves normalized taxonomy query terms to term objects.
     *
     * @param string             $taxonomy Taxonomy.
     * @param array<int, string> $terms    Normalized terms.
     * @param string             $field    Query field, id or slug.
     * @return array<int, \WP_Term>
     */
    public static function resolve_taxonomy_terms( $taxonomy, $terms, $field ) {
        $args = [
            'taxonomy'   => $taxonomy,
            'hide_empty' => false,
        ];

        if ( 'id' === $field || 'term_id' === $field ) {
            $args['include'] = array_map( 'absint', $terms );
        } else {
            $args['slug'] = array_map( 'sanitize_title', $terms );
        }

        $term_objects = get_terms( $args );

        return is_wp_error( $term_objects ) ? [] : $term_objects;
    }

    /**
     * Most words one recipe search looks for.
     */
    const MAX_SEARCH_WORDS = 10;

    /**
     * Most terms one browse filter accepts.
     */
    const MAX_FILTER_TERMS = 100;

    /**
     * Term IDs for a browse filter value. Unknown terms are dropped, and so are terms past the limit.
     *
     * @param string     $taxonomy Taxonomy name.
     * @param string|int $raw      Comma-separated term IDs or slugs.
     * @return int[]
     */
    public static function existing_term_ids( $taxonomy, $raw ) {
        if ( ! taxonomy_exists( $taxonomy ) ) {
            return [];
        }

        $not_empty = static function ( $value ) {
            return '' !== $value;
        };

        $pieces = array_unique( array_filter( array_map( 'trim', explode( ',', (string) $raw ) ), $not_empty ) );
        $pieces = array_slice( $pieces, 0, self::MAX_FILTER_TERMS );

        $numbers = array_filter( array_map( 'absint', array_filter( $pieces, 'ctype_digit' ) ) );
        $by_id   = $numbers ? self::term_slugs( $taxonomy, [ 'include' => array_values( $numbers ) ] ) : [];

        // A number that is not a term ID can still be a slug.
        $slugs = [];
        foreach ( $pieces as $piece ) {
            if ( ! ctype_digit( $piece ) || ! isset( $by_id[ absint( $piece ) ] ) ) {
                $slugs[] = sanitize_title( $piece );
            }
        }
        $slugs   = array_values( array_unique( array_filter( $slugs, $not_empty ) ) );
        $by_slug = $slugs ? array_flip( self::term_slugs( $taxonomy, [ 'slug' => $slugs ] ) ) : [];

        $ids = [];
        foreach ( $pieces as $piece ) {
            if ( ctype_digit( $piece ) && isset( $by_id[ absint( $piece ) ] ) ) {
                $ids[] = absint( $piece );
            } elseif ( isset( $by_slug[ sanitize_title( $piece ) ] ) ) {
                $ids[] = (int) $by_slug[ sanitize_title( $piece ) ];
            }
        }

        return array_values( array_unique( $ids ) );
    }

    /**
     * Slugs of the matching terms, keyed by term ID.
     *
     * @param string               $taxonomy Taxonomy name.
     * @param array<string, mixed> $args     Term query arguments.
     * @return array<int, string>
     */
    private static function term_slugs( $taxonomy, $args ) {
        // The same arguments as term_exists(), so language plugins treat both alike.
        $terms = get_terms(
            $args + [
                'taxonomy'               => $taxonomy,
                'get'                    => 'all',
                'orderby'                => 'term_id',
                'update_term_meta_cache' => false,
                'suppress_filter'        => true,
            ]
        );

        return is_array( $terms ) ? wp_list_pluck( $terms, 'slug', 'term_id' ) : [];
    }

    /**
     * The recipe list for [cooked-browse] and friends.
     *
     * @param array<string, mixed>|false $list_atts List attributes.
     * @return string|false
     */
    public static function list_view( $list_atts = false ) {
        global $wp_query, $recipe_query, $atts, $_cooked_settings, $recipes, $recipe_args, $current_recipe_page, $recipe, $recipe_settings;

        // Get the attributes for this view.
        // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Public globals shared with Cooked Pro and theme templates.
        $atts = array_change_key_case( (array) $list_atts, CASE_LOWER ) + [ 'hide_excerpt' => false ];

        $ls_method = 'list_style_grid';
        $ls_class  = 'Cooked_Recipes';

        // Change the recipe layout.
        if ( $atts['layout'] ) {
            $recipe_list_style = apply_filters( 'cooked_recipe_list_style', [ 'grid' => 'Cooked_Recipes' ], $atts['layout'] );
            $list_style        = esc_html( key( $recipe_list_style ) );
            $ls_method         = 'list_style_' . $list_style;
            $ls_class          = current( $recipe_list_style );

            $_cooked_settings['recipe_list_style'] = $list_style;
        }

        $recipe_query = $wp_query->query;

        // The browse checkboxes use their own query var so WordPress does not treat the
        // array as a taxonomy archive query before the recipe list is built.
        if ( empty( $recipe_query['cp_recipe_category'] ) && ! empty( $recipe_query['cooked_category_filter'] ) ) {
            $recipe_query['cp_recipe_category'] = $recipe_query['cooked_category_filter'];
        }

        $tax_query = [];

        do_action( 'cooked_check_recipe_query' );

        $list_filters          = self::list_tax_query( $atts );
        self::$list_filters    = $list_filters;
        self::$list_taxonomies = self::inclusion_taxonomies( $list_filters );
        $use_defaults          = ! isset( $atts['browse_defaults'] ) || $atts['browse_defaults'];

        if ( isset( $_cooked_settings['recipe_taxonomies'] ) && ! empty( $_cooked_settings['recipe_taxonomies'] ) ) :
            foreach ( $_cooked_settings['recipe_taxonomies'] as $taxonomy ) :
                // The recipe query also holds the site's defaults, which the list's own filters replace.
                if ( ( ! $use_defaults || in_array( $taxonomy, self::$list_taxonomies, true ) ) && ! self::is_requested_filter( $taxonomy ) ) :
                    continue;
                endif;

                if ( isset( $recipe_query[ $taxonomy ] ) && $recipe_query[ $taxonomy ] ) :
                    $term_ids = self::existing_term_ids( $taxonomy, implode( ',', self::taxonomy_query_terms( $recipe_query[ $taxonomy ] ) ) );

                    if ( $term_ids ) :
                        $tax_query['relation'] = 'AND';
                        $tax_query[]           = [
                            'taxonomy' => $taxonomy,
                            'field'    => 'term_id',
                            'terms'    => $term_ids,
                        ];
                    endif;
                endif;
            endforeach;

            if ( empty( $tax_query ) && $use_defaults && ! self::default_filters_cleared() ) :
                foreach ( $_cooked_settings['recipe_taxonomies'] as $taxonomy ) :
                    if ( ! in_array( $taxonomy, self::$list_taxonomies, true ) && ! empty( $_cooked_settings[ 'browse_default_' . $taxonomy ] ) ) :
                        $tax_query['relation'] = 'AND';
                        $tax_query[]           = [
                            'taxonomy' => $taxonomy,
                            'field'    => 'id',
                            'terms'    => [ esc_html( $_cooked_settings[ 'browse_default_' . $taxonomy ] ) ],
                        ];
                    endif;
                endforeach;
            endif;
        endif;

        $tax_query = self::merge_tax_queries( $tax_query, $list_filters );

        $sorting_type  = get_query_var( 'cooked_browse_sort_by', isset( $_cooked_settings['browse_default_sort'] ) && $_cooked_settings['browse_default_sort'] ? $_cooked_settings['browse_default_sort'] : 'date_desc' );
        $sorting_type  = sanitize_key( $sorting_type );
        $sorting_types = array_pad( explode( '_', $sorting_type ), 2, 'desc' );

        $text_search         = self::searched_text();
        $recipes_per_page    = ( $atts['show'] ? $atts['show'] : ( isset( $_cooked_settings['recipes_per_page'] ) && $_cooked_settings['recipes_per_page'] ? $_cooked_settings['recipes_per_page'] : get_option( 'posts_per_page' ) ) );
        $current_recipe_page = \Cooked_Recipes::current_page();

        $orderby   = $atts['orderby'] ? esc_html( $atts['orderby'] ) : $sorting_types[0];
        $meta_sort = false;

        $post_status = 'publish';
        if ( isset( $atts['public_recipes'] ) && ! $atts['public_recipes'] ) :
            $post_status = [ 'publish', 'pending', 'draft' ];
        endif;

        $recipe_args = [
            'paged'          => $current_recipe_page,
            'post_type'      => 'cp_recipe',
            'posts_per_page' => $recipes_per_page,
            'post_status'    => $post_status,
            'orderby'        => $orderby,
            'order'          => ( $atts['order'] ? esc_html( $atts['order'] ) : $sorting_types[1] ),
        ];

        if ( isset( $atts['exclude'] ) && $atts['exclude'] ) :
            $exclude                     = explode( ',', str_replace( ' ', '', $atts['exclude'] ) );
            $recipe_args['post__not_in'] = $exclude; // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- Set by the exclude attribute.
        endif;

        $recipe_args = array_merge( $recipe_args, self::search_query_args( $text_search ) );

        if ( ! empty( $tax_query ) ) :
            $recipe_args['tax_query'] = $tax_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Recipe list filters by taxonomy.
        endif;

        if ( $atts['author'] && is_numeric( $atts['author'] ) ) :
            $recipe_args['author'] = $atts['author'];
        elseif ( $atts['author'] ) :
            $recipe_args['author_name'] = $atts['author'];
        endif;

        if ( isset( $atts['include'] ) && ! empty( $atts['include'] ) ) :
            $recipe_args['post__in'] = $atts['include'];
        endif;

        $recipe_args = apply_filters( 'cooked_recipe_query_args', $recipe_args, $atts, $sorting_types );
        if ( ! isset( $atts['public_recipes'] ) || ( isset( $atts['public_recipes'] ) && $atts['public_recipes'] ) ) :
            $recipe_args = apply_filters( 'cooked_recipe_public_query_filters', $recipe_args );
        endif;

        $per_page      = isset( $recipe_args['posts_per_page'] ) ? (int) $recipe_args['posts_per_page'] : 0;
        $suspend_cache = ( -1 === $per_page || $per_page > 200 );
        $suspend_cache = (bool) apply_filters( 'cooked_suspend_cache_during_list', $suspend_cache, $recipe_args );

        if ( $suspend_cache ) {
            $cache_suspended = wp_suspend_cache_addition();
            wp_suspend_cache_addition( true );
        }

        // Each card replaces these globals; the recipe around the list still needs them.
        $previous_recipe          = $recipe;
        $previous_recipe_settings = $recipe_settings;
        $previous_post            = self::current_post();

        $excerpt_filter = self::hide_private_excerpts();

        try {
            ob_start();
            $recipes                 = \Cooked_Recipes::get( $recipe_args );
            self::$is_rendering_list = true;
            load_template( TemplateLoader::locate( 'recipe-list.php', COOKED_DIR . 'templates/front/recipe-list.php' ), false );
            \Cooked_Settings::reset();

            return ob_get_clean();
        } finally {
            self::$is_rendering_list = false;
            remove_filter( 'cooked_single_recipe_settings', $excerpt_filter, PHP_INT_MAX );
            if ( $suspend_cache ) {
                wp_suspend_cache_addition( $cache_suspended );
            }
            self::restore_post( $previous_post );
            $recipe          = $previous_recipe;
            $recipe_settings = $previous_recipe_settings;
        // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
        }
    }

    /**
     * The query arguments for a recipe search, to use with get().
     *
     * @since 2.0.0
     * @param string $text Searched text.
     * @return array<string, mixed> Empty when there is nothing to search for.
     */
    public static function search_query_args( $text ) {
        // Treat plus signs, commas, semicolons, double quotes and angle brackets as spaces.
        $text = str_replace( [ '+', ',', ';', '"', '<', '>' ], ' ', $text );

        // Replace duplicate spaces.
        $text = trim( (string) preg_replace( '/\s+/', ' ', $text ) );

        if ( ! $text ) {
            return [];
        }

        // Each word adds a database join, so a longer search uses only the first ones.
        $words = array_slice( explode( ' ', $text ), 0, self::MAX_SEARCH_WORDS );
        $text  = implode( ' ', $words );

        $meta_query = [ 'relation' => 'AND' ];
        foreach ( array_unique( $words ) as $word ) {
            $meta_query[] = [
                'key'     => '_recipe_settings',
                'value'   => $word,
                'compare' => 'LIKE',
            ];
        }

        return [
            '_cooked_title' => $text,
            's'             => $text,
            'meta_query'    => $meta_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Recipe list filters need meta queries.
        ];
    }

    /**
     * The taxonomy filters a recipe list has in its own attributes.
     *
     * @since 2.0.0
     * @param array<int|string, mixed> $atts List attributes.
     * @return array<int|string, mixed>
     */
    private static function list_tax_query( $atts ) {
        $tax_query = [];
        $terms     = ! empty( $atts['category'] ) ? self::taxonomy_query_terms( $atts['category'] ) : [];

        if ( ! empty( $terms ) ) {
            $tax_query = [
                'relation' => 'AND',
                [
                    'taxonomy' => 'cp_recipe_category',
                    'field'    => self::taxonomy_query_field( $terms ),
                    'terms'    => $terms,
                ],
            ];
        }

        return (array) apply_filters( 'cooked_tax_query_filter', $tax_query, $atts );
    }

    /**
     * Combines the chosen filters with a list's own. A chosen filter replaces the list's filter of the same taxonomy.
     *
     * @since 2.0.0
     * @param array<int|string, mixed> $chosen       Filters of the visitor and the site's defaults.
     * @param array<int|string, mixed> $list_filters Filters of the list.
     * @return array<int|string, mixed>
     */
    private static function merge_tax_queries( $chosen, $list_filters ) {
        if ( empty( $chosen ) || empty( $list_filters ) ) {
            return $chosen ? $chosen : $list_filters;
        }

        if ( isset( $list_filters['relation'] ) && 'OR' === strtoupper( $list_filters['relation'] ) ) {
            $chosen[] = $list_filters;

            return $chosen;
        }

        unset( $list_filters['relation'] );
        $chosen_taxonomies = array_column( $chosen, 'taxonomy' );

        foreach ( $list_filters as $clause ) {
            if ( ! self::is_inclusion_clause( $clause ) || ! in_array( $clause['taxonomy'], $chosen_taxonomies, true ) ) {
                $chosen[] = $clause;
            }
        }

        return $chosen;
    }

    /**
     * The taxonomies a taxonomy query limits recipes by, including those in nested groups.
     *
     * @since 2.0.0
     * @param array<int|string, mixed> $tax_query Taxonomy query.
     * @return string[]
     */
    private static function inclusion_taxonomies( $tax_query ) {
        $taxonomies = [];

        foreach ( $tax_query as $clause ) {
            if ( self::is_inclusion_clause( $clause ) ) {
                $taxonomies[] = $clause['taxonomy'];
            } elseif ( is_array( $clause ) && ! isset( $clause['taxonomy'] ) ) {
                $taxonomies = array_merge( $taxonomies, self::inclusion_taxonomies( $clause ) );
            }
        }

        return $taxonomies;
    }

    /**
     * Whether part of a taxonomy query limits recipes to some terms of a taxonomy.
     *
     * @since 2.0.0
     * @param mixed $clause Part of a taxonomy query.
     * @return bool
     */
    private static function is_inclusion_clause( $clause ) {
        return is_array( $clause ) && ! empty( $clause['taxonomy'] ) && ( ! isset( $clause['operator'] ) || 'IN' === $clause['operator'] );
    }

    /**
     * Recipe data for a card.
     *
     * List rows from get() already include get_settings() output. A partial
     * array or an ID is loaded again.
     *
     * @param array<string, mixed>|int|string $recipe Recipe row or ID.
     * @return mixed The recipe with its settings, or null when it does not exist.
     */
    public static function card_settings( $recipe ) {
        if ( is_array( $recipe ) && isset( $recipe['id'], $recipe['author'] ) ) {
            return $recipe;
        }

        $id = is_array( $recipe ) && isset( $recipe['id'] ) ? $recipe['id'] : $recipe;

        return self::get( $id, true );
    }

    /**
     * Outputs the grid layout of a recipe list.
     *
     * @param array<string, mixed> $atts List attributes.
     * @return void
     */
    public static function list_style_grid( $atts = [] ) {
        load_template( TemplateLoader::locate( 'recipe-single.php', COOKED_DIR . 'templates/front/recipe-single.php' ), false, $atts );
    }

    /**
     * The current page of a paginated recipe list.
     *
     * @return int
     */
    public static function current_page() {
        return get_query_var( 'paged' ) ? max( 1, get_query_var( 'paged' ) ) : ( get_query_var( 'page' ) ? max( 1, get_query_var( 'page' ) ) : 1 );
    }

    /**
     * Pagination for a recipe list.
     *
     * @param \WP_Query            $recipe_query Recipe query.
     * @param array<string, mixed> $recipe_args  Query arguments.
     * @return string
     */
    public static function pagination( $recipe_query, $recipe_args ) {
        global $_cooked_settings, $current_recipe_page, $paged, $atts;

        $paged              = self::current_page();
        $total_recipe_pages = $recipe_query->max_num_pages;
        $pagination         = '';

        if ( $total_recipe_pages > 1 ) {
            do_action( 'cooked_init_pagination', $recipe_args, $current_recipe_page, $total_recipe_pages, $atts );

            $pagination_style = apply_filters( 'cooked_pagination_style', [ 'numbered_pagination' => 'Cooked_Recipes' ] );
            $p_method         = key( $pagination_style );
            $p_class          = current( $pagination_style );

            $pagination = $p_class::$p_method( $current_recipe_page, $total_recipe_pages );
        }

        return $pagination;
    }

    /**
     * Numbered page links.
     *
     * @param int $current_recipe_page Current page.
     * @param int $total_recipe_pages  Number of pages.
     * @return string
     */
    public static function numbered_pagination( $current_recipe_page, $total_recipe_pages ) {
        if ( get_option( 'permalink_structure' ) ) {
            $format = '?paged=%#%';
        } else {
            $format = 'page/%#%/';
        }

        $big  = 999999999;
        $base = '?paged=%#%' === $format ? $base = str_replace( (string) $big, '%#%', get_pagenum_link( $big ) ) : $base = add_query_arg( 'paged', '%#%' );

        $recipe_pagination = apply_filters(
            'cooked_pagination_args',
            [
				'base'      => $base,
				'format'    => $format,
				'mid-size'  => 1,
				'current'   => $current_recipe_page,
				'total'     => $total_recipe_pages,
				'prev_next' => true,
				'prev_text' => '<i class="cooked-icon cooked-icon-angle-left" aria-hidden="true"></i><span class="sr-only">' . esc_html__( 'Previous page', 'cooked' ) . '</span>',
				'next_text' => '<i class="cooked-icon cooked-icon-angle-right" aria-hidden="true"></i><span class="sr-only">' . esc_html__( 'Next page', 'cooked' ) . '</span>',
			]
        );
        $links             = paginate_links( $recipe_pagination );
        return '<div class="cooked-pagination-numbered cooked-clearfix">' . ( is_string( $links ) ? $links : '' ) . '</div>';
    }

    /**
     * Whether content embeds the given recipe with [cooked-recipe] or the Recipe block.
     *
     * @param string $content   Content.
     * @param int    $recipe_id Recipe ID.
     * @return bool
     */
    public static function content_has_self_recipe_embed_shortcode( $content, $recipe_id ) {
        if ( ! is_string( $content ) || ! $recipe_id ) {
            return false;
        }

        return in_array( intval( $recipe_id ), self::embedded_recipe_ids( $content ), true );
    }

    /**
     * The recipes that content embeds with [cooked-recipe] or the Recipe block, in the order of the content.
     *
     * @since 2.0.0
     * @param string $content Content.
     * @return int[]
     */
    public static function embedded_recipe_ids( $content ) {
        $recipe_ids = [];
        foreach ( self::recipes_in_content( $content ) as $found ) {
            if ( 'recipe' === $found['part'] ) {
                $recipe_ids[] = $found['id'];
            }
        }

        return array_values( array_unique( $recipe_ids ) );
    }

    /**
     * The recipes that content shows in full or in parts, in the order of the content.
     *
     * @since 2.0.0
     * @param string $content Content.
     * @return int[]
     */
    public static function shown_recipe_ids( $content ) {
        return array_values( array_unique( array_column( self::recipes_in_content( $content ), 'id' ) ) );
    }

    /**
     * Every shortcode and block in content that shows a recipe or a part of one by its ID.
     *
     * @since 2.0.0
     * @param string $content Content.
     * @return array<int, array{id: int, part: string, is_block: bool}> "part" is "recipe" for a full recipe.
     */
    public static function recipes_in_content( $content ) {
        $found = [];

        preg_match_all( '#(?i:\[cooked-(recipe|title|gallery|image|info|excerpt|notes|ingredients|directions|nutrition)(?![\w-])[^\]]*\bid\s*=\s*["\']?(\d+))|<!--\s+wp:cooked/recipe(?:-(ingredients|directions|details|nutrition|notes|gallery))?\s+({.*?})\s+/?-->#s', $content, $matches, PREG_SET_ORDER );
        foreach ( $matches as $match ) {
            $match      = array_pad( $match, 5, '' );
            $is_block   = '' !== $match[4];
            $attributes = $is_block ? json_decode( $match[4], true ) : [ 'id' => $match[2] ];
            $recipe_id  = intval( $attributes['id'] ?? 0 );
            if ( $recipe_id ) {
                $part    = $is_block ? $match[3] : strtolower( $match[1] );
                $found[] = [
                    'id'       => $recipe_id,
                    'part'     => '' === $part ? 'recipe' : $part,
                    'is_block' => $is_block,
                ];
            }
        }

        return $found;
    }

    /**
     * Whether a recipe's fields embed the recipe itself.
     *
     * @param array<string, mixed> $recipe_settings Recipe settings.
     * @param int                  $post_id         Recipe ID.
     * @return bool
     */
    public static function settings_have_self_recipe_embed_shortcode( $recipe_settings, $post_id ) {
        if ( ! is_array( $recipe_settings ) || empty( $recipe_settings ) || ! $post_id ) {
            return false;
        }

        $fields = [ 'content', 'notes', 'excerpt' ];
        foreach ( $fields as $field ) {
            if ( ! empty( $recipe_settings[ $field ] ) && self::content_has_self_recipe_embed_shortcode( $recipe_settings[ $field ], $post_id ) ) {
                return true;
            }
        }

        if ( ! empty( $recipe_settings['directions'] ) && is_array( $recipe_settings['directions'] ) ) {
            foreach ( $recipe_settings['directions'] as $direction ) {
                if ( ! empty( $direction['content'] ) && self::content_has_self_recipe_embed_shortcode( $direction['content'], $post_id ) ) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * The default recipe template (filterable).
     *
     * @return string
     */
    public static function default_content() {
        return apply_filters( 'cooked_default_content', '<p>[cooked-info left="author,taxonomies,difficulty" right="print,fullscreen"]</p><p>[cooked-excerpt]</p><p>[cooked-image]</p><p>[cooked-info left="servings" right="prep_time,rest_time,cook_time,total_time"]</p><p>[cooked-info left="allergens"]</p><p>[cooked-ingredients]</p><p>[cooked-directions]</p><p>[cooked-notes show_header=true]</p><p>[cooked-gallery]</p>' );
    }

    /**
     * The layout of the Modern template (filterable).
     *
     * @since 2.0.0
     * @return string
     */
    public static function modern_content() {
        /**
         * Filters the layout of the Modern template.
         *
         * @since 2.0.0
         * @param string $content Layout.
         */
        return apply_filters( 'cooked_modern_content', '<p>[cooked-info style="modern" left="author,difficulty" right="print,cook_mode"]</p><p>[cooked-info style="modern" include="category"]</p><p>[cooked-excerpt]</p><p>[cooked-image]</p><p>[cooked-info style="modern" include="prep_time,rest_time,cook_time,total_time"]</p><p>[cooked-info style="modern" include="allergens"]</p><p>[cooked-columns sticky="left"][cooked-ingredients style="modern" show_header=true][cooked-info style="modern" include="servings,servings_toggle,units"][/cooked-ingredients][cooked-directions style="modern" show_header=true media="right" media_toggle=true][cooked-notes show_header=true][cooked-nutrition style="tiles"][cooked-gallery][/cooked-columns]</p>' );
    }

    /**
     * The print view template (filterable).
     *
     * @return string
     */
    public static function print_content() {
        return apply_filters( 'cooked_print_content', '<p>[cooked-info include="servings,prep_time,rest_time,cook_time,total_time"]</p><p>[cooked-excerpt]</p><p>[cooked-image]</p><p>[cooked-ingredients]</p><p>[cooked-directions]</p><p>[cooked-notes show_header=true]</p><p>[cooked-nutrition]</p>' );
    }

    /**
     * The Cook Mode template (filterable).
     *
     * @return string
     */
    public static function fsm_content() {
        return apply_filters(
            'cooked_fsm_content',
            '
            <div class="cooked-fsm-ingredients cooked-fsm-content cooked-active">
                <div class="cooked-panel"><h2>' . __( 'Ingredients', 'cooked' ) . '</h2>[cooked-ingredients]</div>
            </div>
            <div class="cooked-fsm-directions-wrap cooked-fsm-content">
                <div class="cooked-fsm-directions cooked-fsm-content">
                    <div class="cooked-panel"><h2>' . __( 'Directions', 'cooked' ) . '</h2>[cooked-directions]</div>
                </div>
                <div class="cooked-fsm-notes cooked-fsm-content">
                    <div class="cooked-panel"><h2>' . __( 'Notes', 'cooked' ) . '</h2>[cooked-notes]</div>
                </div>
            </div>
        '
        );
    }

    /**
     * Returns the Cook Mode (FSM) markup for a recipe.
     * Printed in the footer by Cooked_Shortcodes::print_cook_mode().
     *
     * @param int                  $recipe_id Recipe post ID.
     * @param array<string, mixed> $settings  Recipe settings (from get_settings() or global $recipe_settings).
     * @return string FSM HTML block.
     */
    public static function get_fsm_markup( $recipe_id, array $settings ) {
        $recipe_id = intval( $recipe_id );
        if ( ! $recipe_id || empty( $settings['title'] ) ) {
            return '';
        }
        global $recipe_settings;
        $recipe_settings = $settings; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Public global shared with Cooked Pro and theme templates.
        $markup          = '<div id="cooked-fsm-' . $recipe_id . '" class="cooked-fsm" data-recipe-id="' . $recipe_id . '">';
        $markup         .= do_shortcode( self::fsm_content() );
        $markup         .= '<div class="cooked-fsm-top">' . esc_html( $settings['title'] ) . '<a href="#" class="cooked-close-fsm" aria-label="' . esc_attr__( 'Close', 'cooked' ) . '"><i class="cooked-icon cooked-icon-close" aria-hidden="true"></i></a></div>';
        $markup         .= '<div class="cooked-fsm-mobile-nav">';
        $markup         .= '<a href="#ingredients" data-nav-id="ingredients" class="cooked-fsm-nav-ingredients cooked-active">' . __( 'Ingredients', 'cooked' ) . '</a>';
        $markup         .= '<a href="#directions" data-nav-id="directions" class="cooked-fsm-nav-directions">' . __( 'Directions', 'cooked' ) . '</a>';
        $markup         .= '</div>';
        $markup         .= '</div>';
        return $markup;
    }

    /**
     * Checks whether the recipe content includes the Cook Mode option (cook_mode or fullscreen) in a [cooked-info] shortcode.
     * Looks at left, right, and include attributes.
     *
     * @param int    $recipe_id Recipe post ID.
     * @param string $content   Raw recipe layout content (shortcodes).
     * @return bool True if Cook Mode is present in at least one [cooked-info] shortcode.
     */
    public static function recipe_has_fullscreen( $recipe_id, $content ) {
        $recipe_id = intval( $recipe_id );
        if ( ! $recipe_id ) {
            return false;
        }
        if ( empty( $content ) || strpos( $content, 'cooked-info' ) === false ) {
            return false;
        }
        $regex = get_shortcode_regex( [ 'cooked-info' ] );
        if ( ! preg_match_all( '/' . $regex . '/s', $content, $matches, PREG_SET_ORDER ) ) {
            return false;
        }
        $check_values = function ( $attr_string ) {
            if ( empty( $attr_string ) ) {
                return false;
            }
            $atts = shortcode_parse_atts( $attr_string );
            if ( ! is_array( $atts ) ) {
                return false;
            }
            foreach ( [ 'left', 'right', 'include' ] as $key ) {
                if ( empty( $atts[ $key ] ) ) {
                    continue;
                }
                $parts = array_map( 'trim', explode( ',', $atts[ $key ] ) );
                if ( array_intersect( [ 'cook_mode', 'fullscreen' ], $parts ) ) {
                    return true;
                }
            }
            return false;
        };
        foreach ( $matches as $m ) {
            $attr_string = isset( $m[3] ) ? $m[3] : '';
            if ( $check_values( $attr_string ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Difficulty levels, level => label (filterable).
     *
     * @return array<int, string>
     */
    public static function difficulty_levels() {
        return apply_filters(
            'cooked_difficulty_levels',
            [
				1 => __( 'Beginner', 'cooked' ),
				2 => __( 'Intermediate', 'cooked' ),
				3 => __( 'Advanced', 'cooked' ),
			]
        );
    }

    /**
     * The recipe ID for a slug (numeric slugs are returned as IDs).
     *
     * @param string|false $slug Recipe slug or ID.
     * @return int|string|false
     */
    public static function get_by_slug( $slug = false ) {
        if ( $slug ) :
            if ( ! function_exists( 'ctype_digit' ) || ( function_exists( 'ctype_digit' ) && ! ctype_digit( $slug ) ) ) :
                $recipe_query = new \WP_Query(
                    [
						'name'      => $slug,
						'post_type' => 'cp_recipe',
					]
                );
                if ( $recipe_query->have_posts() ) :
                    $recipe_query->the_post();
                    return get_the_ID();
                else :
                    return false;
                endif;
            else :
                return $slug;
            endif;
        else :
            return false;
        endif;
    }

    /**
     * Gallery sources for recipes (Cooked and supported gallery plugins).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function gallery_types() {

        $gallery_types = apply_filters(
            'cooked_gallery_types',
            [
				'cooked'    => [
					'title'          => __( 'Cooked Gallery', 'cooked' ),
					'required_class' => '',
				],
				'envira'    => [
					'title'          => __( 'Envira Gallery', 'cooked' ),
					'required_class' => [ 'Envira_Gallery', 'Envira_Gallery_Lite' ],
				],
				'soliloquy' => [
					'title'          => __( 'Soliloquy Slider', 'cooked' ),
					'required_class' => [ 'Soliloquy', 'Soliloquy_Lite' ],
				],
				'revslider' => [
					'title'          => __( 'Slider Revolution', 'cooked' ),
					'required_class' => 'RevSlider',
				],
			]
        );

        foreach ( $gallery_types as $slug => $gtype ) :

            $results          = [];
            $required_raw     = isset( $gtype['required_class'] ) ? $gtype['required_class'] : '';
            $required_classes = array_filter( (array) $required_raw );
            $class_found      = false;

            foreach ( $required_classes as $required_class ) :
                if ( is_string( $required_class ) && class_exists( $required_class ) ) :
                    $class_found = true;
                    break;
                endif;
            endforeach;

            if ( $class_found ) :

                $can_list = true;

                if ( 'revslider' === $slug ) :

                    if ( class_exists( 'RevSlider' ) && method_exists( 'RevSlider', 'getArrSliders' ) ) :
                        $slider     = new \RevSlider();
                        $arrSliders = $slider->getArrSliders();
                        if ( ! empty( $arrSliders ) ) :
                            foreach ( $arrSliders as $slider_item ) :
                                if ( ! is_object( $slider_item ) || ! method_exists( $slider_item, 'getAlias' ) || ! method_exists( $slider_item, 'getTitle' ) ) :
                                    continue;
                                endif;
                                $alias = $slider_item->getAlias();
                                if ( '' === $alias || null === $alias ) :
                                    continue;
                                endif;
                                $results[ $alias ] = $slider_item->getTitle();
                            endforeach;
                        endif;
                    else :
                        $can_list = false;
                    endif;

                else :

                    $args          = apply_filters(
                        'cooked_gallery_type_' . $slug . '_query',
                        [
							'post_type'      => $slug,
							'post_status'    => 'publish',
							'posts_per_page' => -1,
						]
                    );
                    $gallery_query = new \WP_Query( $args );
                    // No the_post() here: on the editor, wp_reset_postdata() can't bring the recipe back.
                    foreach ( $gallery_query->posts ?? [] as $gallery_item ) :
                        $gallery_post = get_post( $gallery_item );
                        if ( $gallery_post ) :
                            $results[ $gallery_post->ID ] = get_the_title( $gallery_post );
                        endif;
                    endforeach;

                endif;

                if ( ! $can_list ) :
                    unset( $gallery_types[ $slug ] );
                elseif ( ! empty( $results ) ) :
                    $gallery_types[ $slug ]['posts'] = $results;
                endif;

            elseif ( 'cooked' !== $slug ) :

					unset( $gallery_types[ $slug ] );

            endif;

        endforeach;

        wp_reset_postdata();

        return $gallery_types;
    }

    /**
     * The measurement system a recipe was written in, from its ingredient units.
     *
     * @param array<string, mixed>|null $recipe Recipe settings. Null reads the global $recipe_settings.
     * @return string metric or imperial.
     */
    public static function recipe_measurement_system( $recipe = null ) {
        if ( ! is_array( $recipe ) ) {
            global $recipe_settings;
            $recipe = is_array( $recipe_settings ) ? $recipe_settings : [];
        }

        $counts       = [
            'metric'   => 0,
            'imperial' => 0,
        ];
        $spoons       = $counts;
        $measurements = \Cooked_Measurements::get();
        $ingredients  = ( isset( $recipe['ingredients'] ) && is_array( $recipe['ingredients'] ) ) ? $recipe['ingredients'] : [];

        foreach ( $ingredients as $ingredient ) {
            if ( ! is_array( $ingredient ) ) {
                continue;
            }
            foreach ( [ 'measurement', 'sub_measurement' ] as $field ) {
                if ( empty( $ingredient[ $field ] ) || ! isset( $measurements[ $ingredient[ $field ] ]['system'] ) ) {
                    continue;
                }
                $system = $measurements[ $ingredient[ $field ] ]['system'];
                if ( ! isset( $counts[ $system ] ) ) {
                    continue;
                }
                if ( in_array( $ingredient[ $field ], [ 'tsp', 'tbsp' ], true ) ) {
                    ++$spoons[ $system ];
                } else {
                    ++$counts[ $system ];
                }
            }
        }

        // Both systems measure with spoons, so spoons decide only when no other unit does.
        if ( ! $counts['metric'] && ! $counts['imperial'] ) {
            $counts = $spoons;
        }

        if ( $counts['imperial'] > $counts['metric'] ) {
            $system = 'imperial';
        } else {
            $system = 'metric';
        }

        $system = apply_filters( 'cooked_recipe_measurement_system', $system, $recipe );
        if ( 'metric' !== $system && 'imperial' !== $system ) {
            $system = 'metric';
        }

        return $system;
    }

    /**
     * Outputs the Metric/US Customary switcher. The print view has none.
     *
     * @param string $style dropdown or toggle.
     * @return void
     */
    public static function measurement_system_switcher( $style = 'dropdown' ) {
        global $recipe_settings;
        static $instance = 0;

        if ( ! self::is_print_request() ) :
            $recipe        = is_array( $recipe_settings ) ? $recipe_settings : [];
            $authored      = self::recipe_measurement_system( $recipe );
            $requested     = get_query_var( 'measurement_system', '' );
            $requested     = ( 'metric' === $requested || 'imperial' === $requested ) ? $requested : '';
            $active        = '' !== $requested ? $requested : $authored;
            $labels        = [
                'metric'   => __( 'Metric', 'cooked' ),
                'imperial' => __( 'US Customary', 'cooked' ),
            ];
            $short_labels  = [
                'metric'   => _x( 'Metric', 'measurement system toggle', 'cooked' ),
                'imperial' => _x( 'US', 'measurement system toggle, short for US Customary', 'cooked' ),
            ];
            $current_label = $labels[ $active ];
            $options       = [];
            foreach ( $labels as $system => $label ) {
                $options[] = [
                    'value'    => ( $system === $authored ) ? '' : $system,
                    'label'    => $label,
                    'short'    => $short_labels[ $system ],
                    'selected' => $active === $system,
                ];
            }
            ++$instance;
            self::measurement_system_control(
                [
                    'label'   => $current_label,
                    'short'   => $short_labels[ $active ],
                    'options' => $options,
                    'id'      => 'cooked-measurement-system-changer' . ( $instance > 1 ? '-' . $instance : '' ),
                    'name'    => 'measurement_system',
                    'style'   => $style,
                ]
            );
        endif;
    }

    /**
     * Measurement switcher markup shared by a recipe and the shopping list.
     *
     * Leave local unset on a recipe. The recipe script reloads the page from that select.
     * A local control sets data-cooked-units="local" and stays on the page.
     *
     * @since 1.17.0
     * @param array<string, mixed> $args label, short, options (value, label, short, selected), id, name, local, style.
     * @return void
     */
    public static function measurement_system_control( $args ) {
        $current = isset( $args['label'] ) ? $args['label'] : '';
        $short   = isset( $args['short'] ) ? $args['short'] : $current;
        $options = ( isset( $args['options'] ) && is_array( $args['options'] ) ) ? $args['options'] : [];
        $id      = isset( $args['id'] ) ? $args['id'] : '';
        $name    = isset( $args['name'] ) ? $args['name'] : 'measurement_system';
        $local   = ! empty( $args['local'] );
        $style   = isset( $args['style'] ) ? $args['style'] : 'dropdown';

        if ( 'toggle' === $style ) {
            self::measurement_system_toggle( $options, $id, $name, $local );
            return;
        }

        echo '<span class="cooked-measurement-system"' . ( $local ? ' data-cooked-units="local"' : '' ) . '><span class="cooked-measurement-system-icon"><i class="cooked-icon cooked-icon-measuring-cup"></i></span>';
        echo '<strong class="cooked-meta-title">' . esc_html__( 'Units', 'cooked' ) . '</strong>';
        echo '<a aria-label="' . esc_attr( $current ) . '" href="#">' . esc_html( $short ) . '</a>';
        echo '<label' . ( $id ? ' for="' . esc_attr( $id ) . '"' : '' ) . ' class="screen-reader-text">' . esc_html__( 'Measurement System', 'cooked' ) . '</label>';
        echo '<select' . ( $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . ' name="' . esc_attr( $name ) . '" class="cooked-measurement-system-changer">';
        foreach ( $options as $option ) {
            $value    = isset( $option['value'] ) ? $option['value'] : '';
            $label    = isset( $option['label'] ) ? $option['label'] : '';
            $short    = isset( $option['short'] ) ? $option['short'] : $label;
            $selected = ! empty( $option['selected'] );
            echo '<option value="' . esc_attr( $value ) . '"' . ( $selected ? ' selected="selected"' : '' ) . '>' . esc_html( $short ) . '</option>';
        }
        echo '</select>';
        echo '</span>';
    }

    /**
     * Toggle markup for the measurement switcher. Options are shown in reverse, US Customary first.
     *
     * @since 2.0.0
     * @param array<int, array<string, mixed>> $options Options (value, label, short, selected).
     * @param string                           $id      Group ID.
     * @param string                           $name    Radio name.
     * @param bool                             $local   Whether the control stays on the page.
     * @return void
     */
    private static function measurement_system_toggle( $options, $id, $name, $local ) {
        static $instance = 0;
        ++$instance;
        $group_name = $name . '-' . $instance;

        echo '<span class="cooked-measurement-system cooked-measurement-system-toggle"' . ( $local ? ' data-cooked-units="local"' : '' ) . '>';
        echo '<span class="cooked-measurement-system-options" role="radiogroup" aria-label="' . esc_attr__( 'Measurement System', 'cooked' ) . '"' . ( $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . '>';
        foreach ( array_reverse( $options ) as $option ) {
            $value    = isset( $option['value'] ) ? $option['value'] : '';
            $label    = isset( $option['label'] ) ? $option['label'] : '';
            $short    = isset( $option['short'] ) ? $option['short'] : $label;
            $selected = ! empty( $option['selected'] );
            echo '<label class="cooked-measurement-system-option">';
            echo '<input type="radio" class="cooked-measurement-system-changer" name="' . esc_attr( $group_name ) . '" value="' . esc_attr( $value ) . '" aria-label="' . esc_attr( $label ) . '"' . ( $selected ? ' checked="checked"' : '' ) . '>';
            echo '<span aria-hidden="true">' . esc_html( $short ) . '</span>';
            echo '</label>';
        }
        echo '</span>';
        echo '</span>';
    }

    /**
     * Outputs the servings switcher: a dropdown, or in the modern style a stepper.
     *
     * @param float|int|string $servings Default servings.
     * @param string           $style    `classic` or `modern`.
     * @return void
     */
    public static function serving_size_switcher( $servings, $style = 'classic' ) {
        global $_cooked_settings;

        $switcher_disabled = ( isset( $_cooked_settings['advanced'] ) && in_array( 'disable_servings_switcher', $_cooked_settings['advanced'], true ) ? true : false );
        $text_only         = $switcher_disabled || self::is_print_request();
        $default           = (float) $servings;

        if ( ! $text_only ) :
            $servings = (float) esc_html( (string) get_query_var( 'servings', $servings ) );
            $servings = ( $servings > 0 ? $servings : $default );
        endif;

        echo '<span class="cooked-servings"><span class="cooked-servings-icon"><i class="cooked-icon ' . ( 'modern' === $style ? 'cooked-icon-people' : 'cooked-icon-recipe-icon' ) . '"></i></span>';
        echo '<strong class="cooked-meta-title">' . esc_html__( 'Servings', 'cooked' ) . '</strong>';
        if ( $text_only ) :
            echo '<span>' . esc_html( (string) $servings ) . '</span>';
        elseif ( 'modern' === $style ) :
            self::servings_stepper( $servings );
        else :
            self::servings_dropdown( $servings, $default );
        endif;
        echo '</span>';
    }

    /**
     * A unique ID for each servings control on the page.
     *
     * @return string
     */
    private static function servings_changer_id() {
        static $instance = 0;
        ++$instance;

        return 'cooked-servings-changer' . ( $instance > 1 ? '-' . $instance : '' );
    }

    /**
     * Prints the − and + buttons with a number field between them.
     *
     * @param float $servings Current servings.
     * @return void
     */
    private static function servings_stepper( $servings ) {
        $input = '<input type="number" id="' . esc_attr( self::servings_changer_id() ) . '" name="servings" class="cooked-servings-changer" value="' . esc_attr( (string) $servings ) . '" min="1" step="1" inputmode="numeric" aria-label="' . esc_attr__( 'Servings', 'cooked' ) . '">';

        echo '<span class="cooked-servings-stepper">';
            echo '<button type="button" class="cooked-servings-step" data-step="-1" aria-label="' . esc_attr__( 'Decrease servings', 'cooked' ) . '"' . ( $servings <= 1 ? ' disabled' : '' ) . '>&minus;</button>';
            echo '<span class="cooked-servings-value">' . $input . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $input is built from escaped parts.
            echo '<button type="button" class="cooked-servings-step" data-step="1" aria-label="' . esc_attr__( 'Increase servings', 'cooked' ) . '">+</button>';
        echo '</span>';
    }

    /**
     * Prints the servings dropdown: a quarter, half, the default, double and triple.
     *
     * @param float $servings Current servings.
     * @param float $default_servings Default servings.
     * @return void
     */
    private static function servings_dropdown( $servings, $default_servings ) {
        $quarter = $default_servings / 4;
        $half    = $default_servings / 2;
        $double  = $default_servings * 2;
        $triple  = $default_servings * 3;

        /**
         * Filters the options of the classic servings dropdown.
         *
         * @param array<string, array{name: string, value: float}> $options Options.
         * @param float $quarter          A quarter of the default servings.
         * @param float $half             Half of the default servings.
         * @param float $default_servings Default servings.
         * @param float $double           Twice the default servings.
         * @param float $triple           Three times the default servings.
         */
        $options = apply_filters(
            'cooked_servings_switcher_options',
            [
                'quarter' => [
                    /* translators: %s: number of servings */
                    'name'  => sprintf( __( 'Quarter (%s)', 'cooked' ), $quarter ),
                    'value' => $quarter,
                ],
                'half'    => [
                    /* translators: %s: number of servings */
                    'name'  => sprintf( __( 'Half (%s)', 'cooked' ), $half ),
                    'value' => $half,
                ],
                'default' => [
                    /* translators: %s: number of servings */
                    'name'  => sprintf( __( 'Default (%s)', 'cooked' ), $default_servings ),
                    'value' => $default_servings,
                ],
                'double'  => [
                    /* translators: %s: number of servings */
                    'name'  => sprintf( __( 'Double (%s)', 'cooked' ), $double ),
                    'value' => $double,
                ],
                'triple'  => [
                    /* translators: %s: number of servings */
                    'name'  => sprintf( __( 'Triple (%s)', 'cooked' ), $triple ),
                    'value' => $triple,
                ],
            ],
            $quarter,
            $half,
            $default_servings,
            $double,
            $triple
        );

        // A link can ask for any number of servings.
        if ( ! in_array( $servings, array_map( 'floatval', array_column( $options, 'value' ) ), true ) ) {
            $options[] = [
                'name'  => (string) $servings,
                'value' => $servings,
            ];
        }

        $id = self::servings_changer_id();

        // No href: the select on top of this text is the control.
        echo '<a aria-hidden="true">' . esc_html( (string) $servings ) . '</a>';
        echo '<label for="' . esc_attr( $id ) . '" class="screen-reader-text">' . esc_html__( 'Servings', 'cooked' ) . '</label>';
        echo '<select id="' . esc_attr( $id ) . '" name="servings" class="cooked-servings-changer">';
        foreach ( $options as $option ) {
            echo '<option value="' . esc_attr( (string) $option['value'] ) . '"' . ( (float) $option['value'] === $servings ? ' selected' : '' ) . '>' . esc_html( $option['name'] ) . '</option>';
        }
        echo '</select>';
    }

    /**
     * Outputs the servings multiplier toggle (½×, 1×, 2×, 3×).
     *
     * @since 2.0.0
     * @param float|int|string $servings Default servings.
     * @return void
     */
    public static function servings_toggle( $servings ) {
        global $_cooked_settings;
        static $instance = 0;

        $switcher_disabled = ( isset( $_cooked_settings['advanced'] ) && in_array( 'disable_servings_switcher', $_cooked_settings['advanced'], true ) );
        if ( self::is_print_request() || $switcher_disabled ) {
            return;
        }

        $default = (float) $servings > 0 ? (float) $servings : 1;
        $current = (float) get_query_var( 'servings', 0 );
        $current = $current > 0 ? $current : $default;

        /**
         * Filters the multipliers offered by the [cooked-info] servings toggle.
         *
         * @since 2.0.0
         * @param array<int, float|int> $multipliers Multipliers of the default servings.
         * @param float                 $default     Default servings.
         */
        $multipliers = apply_filters( 'cooked_servings_toggle_multipliers', [ 0.5, 1, 2, 3 ], $default );
        $fractions   = [
            '0.25' => '¼',
            '0.5'  => '½',
            '0.75' => '¾',
        ];

        ++$instance;
        $group_name = 'servings-' . $instance;

        echo '<span class="cooked-servings-toggle">';
        echo '<span class="cooked-servings-toggle-options" role="radiogroup" aria-label="' . esc_attr__( 'Servings', 'cooked' ) . '">';
        foreach ( (array) $multipliers as $multiplier ) {
            $multiplier = (float) $multiplier;
            if ( $multiplier <= 0 ) {
                continue;
            }
            $value    = $default * $multiplier;
            $selected = abs( $current - $value ) < 0.001;
            $key      = (string) $multiplier;
            $number   = isset( $fractions[ $key ] ) ? $fractions[ $key ] : $key;
            /* translators: %s: servings multiplier, e.g. 2 or ½ */
            $label = sprintf( _x( '%s×', 'servings multiplier', 'cooked' ), $number );
            /* translators: singular and plural "serving" sizes */
            $aria = sprintf( _n( '%s Serving', '%s Servings', (int) ceil( $value ), 'cooked' ), (string) $value );

            echo '<label class="cooked-servings-toggle-option">';
            echo '<input type="radio" class="cooked-servings-toggle-changer" name="' . esc_attr( $group_name ) . '" value="' . esc_attr( 1.0 === $multiplier ? '' : (string) $value ) . '" aria-label="' . esc_attr( $aria ) . '"' . ( $selected ? ' checked="checked"' : '' ) . '>';
            echo '<span aria-hidden="true">' . esc_html( $label ) . '</span>';
            echo '</label>';
        }
        echo '</span>';
        echo '</span>';
    }

    /**
     * An ingredient's substitutes, in order: its `substitutions` list, or for recipes saved
     * before 2.0 the single `sub_amount` / `sub_measurement` / `sub_name`. Entries without a
     * name are skipped.
     *
     * @since 2.0.0
     * @param array<string, mixed> $ing Ingredient.
     * @return array<int, array{amount: string, measurement: string, name: string}>
     */
    public static function ingredient_substitutions( $ing ) {
        if ( isset( $ing['substitutions'] ) && is_array( $ing['substitutions'] ) ) {
            $entries = $ing['substitutions'];
        } else {
            $entries = [
                [
                    'amount'      => isset( $ing['sub_amount'] ) ? $ing['sub_amount'] : '',
                    'measurement' => isset( $ing['sub_measurement'] ) ? $ing['sub_measurement'] : '',
                    'name'        => isset( $ing['sub_name'] ) ? $ing['sub_name'] : '',
                ],
            ];
        }

        $substitutions = [];
        foreach ( $entries as $entry ) {
            if ( ! is_array( $entry ) || ! isset( $entry['name'] ) || ! is_scalar( $entry['name'] ) || '' === trim( (string) $entry['name'] ) ) {
                continue;
            }
            $substitutions[] = [
                'amount'      => isset( $entry['amount'] ) && is_scalar( $entry['amount'] ) ? (string) $entry['amount'] : '',
                'measurement' => isset( $entry['measurement'] ) && is_scalar( $entry['measurement'] ) ? (string) $entry['measurement'] : '',
                'name'        => (string) $entry['name'],
            ];
        }

        return $substitutions;
    }

    /**
     * Sets an ingredient's substitutes: the `substitutions` list, with the first also in the
     * pre-2.0 `sub_amount` / `sub_measurement` / `sub_name` fields that add-ons may read.
     *
     * @since 2.0.0
     * @param array<string, mixed>                                                 $ing           Ingredient.
     * @param array<int, array{amount: string, measurement: string, name: string}> $substitutions Substitutes.
     * @return array<string, mixed>
     */
    public static function with_substitutions( $ing, $substitutions ) {
        $substitutions = array_values( $substitutions );
        $first         = isset( $substitutions[0] ) ? $substitutions[0] : [
            'amount'      => '',
            'measurement' => '',
            'name'        => '',
        ];

        $ing['substitutions']   = $substitutions;
        $ing['sub_amount']      = $first['amount'];
        $ing['sub_measurement'] = $first['measurement'];
        $ing['sub_name']        = $first['name'];

        return $ing;
    }

    /**
     * The amount of an ingredient or substitute as shown to the visitor: scaled to the chosen
     * servings and converted to the chosen measurement system.
     *
     * @since 2.0.0
     * @param array<string, mixed> $item Ingredient or substitute, with an amount, measurement and name.
     * @return array{amount: string, decimal: float, unit: string} The amount is '' or '0' when there is none to show.
     */
    public static function display_amount( $item ) {
        global $recipe_settings;

        $Cooked_Measurements = new \Cooked_Measurements();
        $measurements        = $Cooked_Measurements->get();

        $default_serving_size = \Cooked_Measurements::servings_number( $recipe_settings['nutrition']['servings'] ?? 1 );
        $servings             = (float) esc_html( get_query_var( 'servings', $default_serving_size ) );
        $multiplier           = $servings > 0 ? $servings / (float) $default_serving_size : 1.0;

        $amount  = (string) $Cooked_Measurements->cleanup_amount( ! empty( $item['amount'] ) ? esc_html( $item['amount'] ) : '' );
        $format  = false === strpos( $amount, '/' ) && false !== strpbrk( $amount, '.,' ) ? 'decimal' : 'fraction';
        $decimal = (float) $Cooked_Measurements->calculate( $amount, 'decimal' );

        if ( 1.0 === $multiplier ) {
            $amount = $Cooked_Measurements->format_amount( $decimal, $format, true );
        } elseif ( $decimal ) {
            $decimal *= $multiplier;
            $amount   = $Cooked_Measurements->format_amount( $decimal, $format );
        }

        $unit_key  = ! empty( $item['measurement'] ) ? esc_html( $item['measurement'] ) : false;
        $converted = self::maybe_convert_ingredient_amount( $decimal, $unit_key, $item['name'] ?? '', get_query_var( 'measurement_system', '' ), $measurements );
        if ( $converted ) {
            $decimal  = (float) $converted['amount'];
            $unit_key = $converted['unit'];
            $amount   = $converted['formatted'];
        }

        $display = [
            'amount'  => (string) $amount,
            'decimal' => $decimal,
            'unit'    => $unit_key && $decimal && isset( $measurements[ $unit_key ] ) ? (string) $Cooked_Measurements->singular_plural( $measurements[ $unit_key ]['singular_abbr'], $measurements[ $unit_key ]['plural_abbr'], $decimal ) : '',
        ];

        /**
         * Filters an amount before it is shown: in the ingredient list, with substitutes and in the
         * steps.
         *
         * @since 2.0.0
         * @param array<string, mixed> $display 'amount' (HTML, '' for none), 'decimal' (number) and 'unit'.
         * @param array<string, mixed> $item    Ingredient or substitute.
         */
        $filtered = (array) apply_filters( 'cooked_display_amount', $display, $item );

        return [
            'amount'  => (string) ( $filtered['amount'] ?? '' ),
            'decimal' => (float) ( $filtered['decimal'] ?? 0 ),
            'unit'    => (string) ( $filtered['unit'] ?? '' ),
        ];
    }

    /**
     * Outputs (or returns, as plain text) one ingredient or section heading.
     *
     * @param array<string, mixed> $ing        Ingredient.
     * @param bool|string          $checkboxes Show a checkbox.
     * @param bool                 $plain_text Return plain text instead of printing HTML.
     * @param string               $key        Ingredient key, to remember its tick.
     * @return string|void
     */
    public static function single_ingredient( $ing, $checkboxes = true, $plain_text = false, $key = '' ) {
        ob_start();

        if ( isset( $ing['section_heading_name'] ) && $ing['section_heading_name'] ) {

            if ( $plain_text ) {
                ob_end_clean(); // Plain text is returned, not buffered.
                return $ing['section_heading_name'];
            } else {
                $valid_elements = [ 'div', 'h2', 'h3', 'h4', 'h5', 'h6' ];
                global $_cooked_settings;
                $default_element = isset( $_cooked_settings['section_heading_default_html_tag'] ) ? $_cooked_settings['section_heading_default_html_tag'] : 'div';

                $element = ( isset( $ing['section_heading_element'] ) && in_array( $ing['section_heading_element'], $valid_elements, true ) )
                    ? ( 'div' === $ing['section_heading_element'] ? $default_element : $ing['section_heading_element'] )
                    : $default_element;

                echo '<' . tag_escape( $element ) . ' class="cooked-single-ingredient cooked-heading">' . esc_html( $ing['section_heading_name'] ) . '</' . tag_escape( $element ) . '>';
            }
		} elseif ( isset( $ing['name'] ) && $ing['name'] ) {

            $display = self::display_amount( $ing );

            $name = ( ! empty( $ing['name'] ) ? apply_filters( 'cooked_ingredient_name', wp_kses_post( $ing['name'] ), $ing ) : false );

            // Substitutes, each scaled and converted like the ingredient itself.
            $substitutions = [];
            foreach ( self::ingredient_substitutions( $ing ) as $substitution ) {
                $substitutions[] = self::display_amount( $substitution ) + [ 'name' => wp_kses_post( $substitution['name'] ) ];
            }

			if ( $plain_text ) {
				$output = ( $display['amount'] ? $display['amount'] . ' ' : '' ) . ( $display['unit'] ? $display['unit'] . ' ' : '' ) . ( $name ? $name : '' );
				if ( $substitutions ) {
					$alternatives = [];
					foreach ( $substitutions as $sub ) {
						$alternatives[] = __( 'or', 'cooked' ) . ' ' . ( $sub['amount'] ? $sub['amount'] . ' ' : '' ) . ( $sub['unit'] ? $sub['unit'] . ' ' : '' ) . $sub['name'];
					}
					$output .= ' (' . implode( ', ', $alternatives ) . ')';
				}
				ob_end_clean(); // Plain text is returned, not buffered.
				return $output;
			} else {
				echo '<div itemprop="recipeIngredient" class="cooked-single-ingredient cooked-ingredient' . ( ! $checkboxes ? ' cooked-ing-no-checkbox' : '' ) . '"' . ( '' !== $key ? ' data-key="' . esc_attr( $key ) . '"' : '' ) . '>';
					echo ( $checkboxes ? '<span class="cooked-ingredient-checkbox"></span>' : '' );
					do_action( 'cooked_ingredient_after_checkbox', $ing );
					echo ( $display['amount'] ? '<span class="cooked-ing-amount" data-decimal="' . esc_attr( (string) $display['decimal'] ) . '">' . wp_kses_post( $display['amount'] ) . '</span> <span class="cooked-ing-measurement">' . wp_kses_post( $display['unit'] ) . '</span> ' : '' );
					do_action( 'cooked_ingredient_after_amount', $ing );
					echo ( $name ? '<span class="cooked-ing-name">' . wp_kses_post( $name ) . '</span>' : '' );
					do_action( 'cooked_ingredient_after_name', $ing );

				foreach ( $substitutions as $sub ) {
					echo '<span class="cooked-ingredient-substitution">';
						echo ' <span class="cooked-ing-sub-label">' . esc_html__( 'or', 'cooked' ) . '</span> ';
						echo ( $sub['amount'] ? '<span class="cooked-ing-amount" data-decimal="' . esc_attr( (string) $sub['decimal'] ) . '">' . wp_kses_post( $sub['amount'] ) . '</span> <span class="cooked-ing-measurement">' . wp_kses_post( $sub['unit'] ) . '</span> ' : '' );
						echo '<span class="cooked-ing-name">' . wp_kses_post( $sub['name'] ) . '</span>';
					echo '</span>';
				}
				echo '</div>';
			}
        }

        $ing_html = ob_get_clean();
        echo wp_kses_post( apply_filters( 'cooked_single_ingredient_html', $ing_html, $ing, $checkboxes, $plain_text ) );
    }

    /**
     * Convert one ingredient amount after the servings multiplier.
     *
     * Returns null when the author-typed amount should stay as already formatted.
     * A missing unit_conversion setting leaves spoon-keeping, rounding, and density on.
     *
     * @param float|int|string|false $float_amount       Amount after the servings multiplier.
     * @param string|false           $measurement_key    Unit key.
     * @param string                 $ingredient_name    Ingredient name.
     * @param string                 $measurement_system Requested system.
     * @param array<string, mixed>   $measurements       Measurement definitions.
     * @return array{amount: float, unit: string, formatted: string}|null
     */
    private static function maybe_convert_ingredient_amount( $float_amount, $measurement_key, $ingredient_name, $measurement_system, $measurements ) {
        if ( ! $measurement_system || ! $measurement_key || ! $float_amount || ! isset( $measurements[ $measurement_key ]['system'] ) ) {
            return null;
        }

        $source_system = $measurements[ $measurement_key ]['system'];
        if ( ! $source_system || $source_system === $measurement_system ) {
            return null;
        }

        $options = self::unit_conversion_options();
        $result  = \Cooked_Unit_Converter::convert_for_ingredient( (float) $float_amount, $measurement_key, $ingredient_name, $measurement_system, $options );
        if ( ! $result || empty( $result['unit'] ) || ! isset( $measurements[ $result['unit'] ] ) ) {
            return null;
        }

        return [
            'amount'    => $result['amount'],
            'unit'      => $result['unit'],
            'formatted' => \Cooked_Unit_Converter::format_converted_amount( $result['amount'], $result['unit'], ! empty( $options['round_converted'] ) ),
        ];
    }

    /**
     * Unit conversion flags from the settings, for Cooked_Unit_Converter.
     *
     * @since 1.18.0
     * @return array{keep_spoons: bool, round_converted: bool, density_cups: bool}
     */
    public static function unit_conversion_options() {
        global $_cooked_settings;

        if ( ! isset( $_cooked_settings['unit_conversion'] ) || ! is_array( $_cooked_settings['unit_conversion'] ) ) {
            return [
                'keep_spoons'     => true,
                'round_converted' => true,
                'density_cups'    => true,
            ];
        }

        $enabled = $_cooked_settings['unit_conversion'];

        return [
            'keep_spoons'     => in_array( 'keep_spoons', $enabled, true ),
            'round_converted' => in_array( 'round_converted', $enabled, true ),
            'density_cups'    => in_array( 'density_cups', $enabled, true ),
        ];
    }

    /**
     * Outputs (or returns, as plain text) one direction step or section heading.
     *
     * @param array<string, mixed>       $dir        Direction.
     * @param int|false                  $number     Step number.
     * @param bool                       $plain_text Return plain text instead of printing HTML.
     * @param int|false                  $step       Step index, for anchors.
     * @param array<string, mixed>|false $atts       Shortcode attributes.
     * @return string|void
     */
    public static function single_direction( $dir, $number = false, $plain_text = false, $step = false, $atts = false ) {
        global $recipe_settings;

        if ( ! $plain_text ) {
            ob_start();
        }

        if ( isset( $dir['section_heading_name'] ) && $dir['section_heading_name'] ) {

            if ( $plain_text ) {
                return $dir['section_heading_name'];
            } else {
                $valid_elements = [ 'div', 'h2', 'h3', 'h4', 'h5', 'h6' ];
                global $_cooked_settings;
                $default_element = isset( $_cooked_settings['section_heading_default_html_tag'] ) ? $_cooked_settings['section_heading_default_html_tag'] : 'div';

                $element = ( isset( $dir['section_heading_element'] ) && in_array( $dir['section_heading_element'], $valid_elements, true ) )
                    ? ( 'div' === $dir['section_heading_element'] ? $default_element : $dir['section_heading_element'] )
                    : $default_element;

                echo '<' . tag_escape( $element ) . ' class="cooked-single-direction cooked-heading">' . esc_html( $dir['section_heading_name'] ) . '</' . tag_escape( $element ) . '>';
            }
		} elseif ( ! empty( $dir['content'] ) || ! empty( $dir['image'] ) || ! empty( $dir['video'] ) ) {

            $dir_image_size = apply_filters( 'cooked_direction_image_size', 'large' );
            $image          = ! empty( $dir['image'] ) ? wp_get_attachment_image( $dir['image'], $dir_image_size, false, [ 'title' => esc_attr( get_the_title( $dir['image'] ) ) ] ) : '';
            $content        = ! empty( $dir['content'] ) ? \Cooked_Recipes::format_content( $dir['content'] ) : '';
            $video          = ! empty( $dir['video'] ) ? self::direction_video_url( $dir['video'] ) : '';

            $image = apply_filters( 'cooked_direction_image_html', $image, $atts );

            if ( $plain_text ) {
                return $content;
			} else {
                /* translators: singular and plural "steps" */
                $step_string = sprintf( __( 'Step %d', 'cooked' ), $step );

                echo '<div id="' . esc_attr( PostRecipes::step_anchor( (int) ( $recipe_settings['id'] ?? 0 ), $step ? $step : (string) $number ) ) . '" class="cooked-single-direction cooked-direction' . ( $image ? ' cooked-direction-has-image' : '' ) . ( $number ? ' cooked-direction-has-number' . ( $number > 9 ? '-wide' : '' ) : '' ) . '"' . ( $step ? ' data-step="' . esc_attr( $step_string ) . '"' : '' ) . ( isset( $atts['key'] ) && '' !== $atts['key'] ? ' data-key="' . esc_attr( $atts['key'] ) . '"' : '' ) . '>';
				if ( $number && ! empty( $atts['checkable'] ) ) {
					/* translators: %d: step number. */
					$check_label = sprintf( __( 'Mark step %d as done', 'cooked' ), $number );
					echo '<span class="cooked-direction-number" role="checkbox" aria-checked="false" tabindex="0" aria-label="' . esc_attr( $check_label ) . '">' . esc_html( $number ) . '</span>';
				} else {
					echo $number ? '<span class="cooked-direction-number">' . esc_html( $number ) . '</span>' : '';
				}
				$content    = do_shortcode( $content );
				$video_html = $video ? '<video class="cooked-direction-video" src="' . esc_url( $video ) . '" controls preload="metadata" playsinline></video>' : '';
				$beside     = 'right' === ( $atts['media'] ?? '' );

				if ( ( $image || $video ) && ( $beside || ! empty( $atts['media_toggle'] ) ) ) {
					$image_html = $beside && $image ? self::direction_image_link( $image, (int) $dir['image'], $step_string, $content ) : wpautop( $image );
					$html       = '<div class="cooked-dir-content cooked-dir-content-has-media"><div class="cooked-dir-text">' . $content . '</div><div class="cooked-dir-media">' . wp_kses_post( $image_html ) . $video_html . '</div></div>';
				} else {
					$html = '<div class="cooked-dir-content">' . $content . ( $image ? wp_kses_post( wpautop( $image ) ) : '' ) . $video_html . '</div>';
				}
				echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above; wp_kses_post() would strip the timers and videos.
                echo '</div>';
			}
        }

        if ( $plain_text ) {
            return;
        }

        /**
         * Filters the HTML of one direction step or section heading.
         *
         * @since 2.0.0
         * @param string                     $html   HTML.
         * @param array<string, mixed>       $dir    Direction.
         * @param int|false                  $number Step number.
         * @param int|false                  $step   Step index, for anchors.
         * @param array<string, mixed>|false $atts   Shortcode attributes.
         */
        echo apply_filters( 'cooked_single_direction_html', (string) ob_get_clean(), $dir, $number, $step, $atts ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above; wp_kses_post() would strip the timers and videos.
    }

    /**
     * Formats recipe text as safe HTML paragraphs.
     *
     * @param string $content Text.
     * @return string
     */
    public static function format_content( $content ) {
        return wpautop( wp_kses_post( $content ) );
    }

    /**
     * The difficulty level label.
     *
     * @param int|string $level Level.
     * @return string
     */
    public static function difficulty_level( $level ) {
        $level_names = self::difficulty_levels();
        $level_text  = isset( $level_names[ $level ] ) ? $level_names[ $level ] : false;
        return $level_text ? '<span class="cooked-difficulty-level-' . esc_attr( $level ) . '">' . wp_kses_post( $level_text ) . '</span>' : '';
    }

    /**
     * The recipe search box.
     *
     * @param array<string, mixed>|false $options Search options.
     * @return string|false
     */
    public static function recipe_search_box( $options = false ) {
        global $_cooked_settings, $recipe_args, $tax_col_count, $active_taxonomy;

        self::$search_box_printed = true;

        $tax_col_count          = 0; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Public global shared with Cooked Pro and theme templates.
        $selected_terms         = [];
        $selected_category_ids  = [];
        $selected_filter_count  = 0;
        $taxonomy_search_fields = '';
        $options                = is_array( $options ) ? $options : [];

        if ( isset( $recipe_args['tax_query'] ) && is_array( $recipe_args['tax_query'] ) ) :
            foreach ( $recipe_args['tax_query'] as $query ) :
                // Only process inclusion queries (default operator or explicit 'IN')
                // Skip exclusion queries ('NOT IN') and other complex operators.
                $operator = isset( $query['operator'] ) ? $query['operator'] : 'IN';

                if ( 'IN' !== $operator || empty( $query['taxonomy'] ) || empty( $query['terms'] ) ) {
                    continue;
                }

                $terms = self::taxonomy_query_terms( $query['terms'] );

                if ( empty( $terms ) ) {
                    continue;
                }

                $field        = isset( $query['field'] ) ? $query['field'] : self::taxonomy_query_field( $terms );
                $term_objects = self::resolve_taxonomy_terms( $query['taxonomy'], $terms, $field );

                if ( empty( $term_objects ) ) {
                    continue;
                }

                $selected_terms[ $query['taxonomy'] ] = $term_objects;
                $selected_filter_count               += count( $term_objects );

                if ( 'cp_recipe_category' === $query['taxonomy'] && ! self::is_default_filter( $query['taxonomy'] ) ) {
                    $selected_category_ids = array_merge( $selected_category_ids, wp_list_pluck( $term_objects, 'term_id' ) );
                }

                if ( ! isset( $active_taxonomy ) ) {
                    $active_taxonomy = $term_objects[0]->name; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Public global shared with Cooked Pro and theme templates.
                }
            endforeach;

            $selected_category_ids = array_values( array_unique( array_map( 'absint', $selected_category_ids ) ) );
        endif;

        // The Browse page does not tick a list's own category, so there the visitor can remove it.
        $is_browse_page     = self::is_browse_page();
        $has_clear_link     = $selected_category_ids && ( $is_browse_page || ! self::has_only_list_terms( 'cp_recipe_category' ) );
        $locked_category_id = $is_browse_page ? 0 : self::locked_term_id( 'cp_recipe_category' );

        $page_id       = (int) \Cooked_Multilingual::get_browse_page_id();
        $page_id       = $page_id ? $page_id : (int) get_the_ID();
        $form_redirect = $page_id ? get_permalink( $page_id ) : false;
        $form_redirect = $form_redirect ? $form_redirect : home_url( '/' );

        $total_taxonomies = 0;
        $browse_html      = '';
        $inline_browse    = ! empty( $options['inline_browse'] );

        if ( ! empty( $_cooked_settings['recipe_taxonomies'] ) ) :

            ob_start();

            do_action( 'cooked_before_search_filter_columns' );

            if ( in_array( 'cp_recipe_category', $_cooked_settings['recipe_taxonomies'], true ) ) :
                $category_options = self::category_filter_options( 0, $selected_category_ids, $total_taxonomies, false, \Cooked_Settings::terms_by_parent( 'cp_recipe_category', true ), $locked_category_id );

                if ( '' !== $category_options ) :
                    echo '<span class="cooked-tax-column cooked-tax-column-categories">';
                        echo '<div class="cooked-tax-column-head">';
                            echo '<span class="cooked-tax-column-title">' . esc_html__( 'Categories', 'cooked' ) . '</span>';
                            echo '<a class="cooked-filter-all' . ( $has_clear_link ? '' : ' cooked-filter-all-hidden' ) . '" href="' . esc_url( self::default_filters_cleared() ? add_query_arg( 'cooked_show_all', 1, $form_redirect ) : $form_redirect ) . '">' . esc_html__( 'Clear filters', 'cooked' ) . '</a>';
                        echo '</div>';
                        echo '<div class="cooked-tax-scrollable">';
                            echo '<div class="cooked-filter-options">';
                                echo $category_options; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped while the options are built.
                            echo '</div>';
                        echo '</div>';
                    echo '</span>';
                    ++$tax_col_count;
                endif;
            endif;

            do_action( 'cooked_after_search_filter_columns' );

            $browse_html = ob_get_clean();

            if ( ! is_string( $browse_html ) ) {
                $browse_html = '';
            }

        endif;

        $browse_allowed_html          = wp_kses_allowed_html( 'post' );
        $browse_allowed_html['input'] = array_fill_keys(
            [ 'type', 'name', 'value', 'checked', 'class', 'id', 'disabled', 'aria-disabled', 'aria-label', 'aria-labelledby' ],
            true
        );

        $browse_allowed_html['a']['aria-disabled'] = true;

        $taxonomy_search_fields = false;
        $browse_label           = __( 'Browse', 'cooked' );

        if ( 1 === $selected_filter_count && ! empty( $selected_terms ) ) {
            $first_terms  = reset( $selected_terms );
            $browse_label = $first_terms[0]->name;
        } elseif ( $selected_filter_count > 1 ) {
            $browse_label = sprintf(
                /* translators: %s: number of selected recipe filters. */
                _n( '%s filter', '%s filters', $selected_filter_count, 'cooked' ),
                number_format_i18n( $selected_filter_count )
            );
        }

        $browse_aria_label = $selected_filter_count
            ? sprintf(
                /* translators: 1: visible browse label, 2: number of selected recipe filters. */
                __( '%1$s, browse recipe filters, %2$s selected', 'cooked' ),
                $browse_label,
                number_format_i18n( $selected_filter_count )
            )
            : __( 'Browse recipe filters', 'cooked' );

        if ( $total_taxonomies && ! $inline_browse ) :
            $browse_panel_id = wp_unique_id( 'cooked-browse-panel-' );

            $taxonomy_search_fields  = '<div class="cooked-field-wrap cooked-field-wrap-select' . ( $selected_filter_count ? ' cooked-taxonomy-selected' : '' ) . '">';
            $taxonomy_search_fields .= '<button type="button" class="cooked-browse-select has-background has-text-color" aria-expanded="false" aria-controls="' . esc_attr( $browse_panel_id ) . '" aria-label="' . esc_attr( $browse_aria_label ) . '">';
            $taxonomy_search_fields .= '<span class="cooked-field-title">' . esc_html( $browse_label ) . '</span>';
            $taxonomy_search_fields .= '</button>';
            $taxonomy_search_fields .= '<div class="cooked-browse-select-block" id="' . esc_attr( $browse_panel_id ) . '">' . wp_kses( $browse_html, $browse_allowed_html ) . '</div>';
            $taxonomy_search_fields .= '</div>';
        endif;

        $show_browse                  = empty( $options['hide_browse'] );
        $category_checkboxes_rendered = ( $show_browse && $taxonomy_search_fields ) || ( $inline_browse && $total_taxonomies );

        $cooked_search_s = get_query_var( 'cooked_search_s', '' );
        $cooked_search_s = urldecode( $cooked_search_s );
        $cooked_search_s = \Cooked_Functions::sanitize_text_field( $cooked_search_s );
        $recipe_author   = sanitize_key( get_query_var( 'recipe_author', '' ) );

        ob_start();

        echo '<section class="cooked-recipe-search cooked-clearfix' . ( ! empty( $options['compact'] ) ? ' cooked-search-compact' : '' ) . ( ! empty( $options['hide_sorting'] ) ? ' cooked-search-no-sorting' : '' ) . ( ! $show_browse ? ' cooked-search-no-browse' : '' ) . '">';

            echo '<form action="' . esc_url( $form_redirect ) . '" method="get">';

                echo '<input type="hidden" name="page_id" value="' . intval( $page_id ) . '">';

        if ( $recipe_author ) :
            echo '<input type="hidden" name="recipe_author" value="' . esc_attr( $recipe_author ) . '">';
        endif;

        if ( self::default_filters_cleared() ) :
            echo '<input type="hidden" name="cooked_show_all" value="1">';
        endif;

        if ( isset( $recipe_args['tax_query'] ) && is_array( $recipe_args['tax_query'] ) ) :
            foreach ( $recipe_args['tax_query'] as $query ) :
                if ( empty( $query['taxonomy'] ) || empty( $query['terms'] ) ) {
                    continue;
                }

                $operator = isset( $query['operator'] ) ? $query['operator'] : 'IN';

                if ( 'IN' !== $operator || ( 'cp_recipe_category' === $query['taxonomy'] && $category_checkboxes_rendered ) || self::is_default_filter( $query['taxonomy'] ) ) {
                    continue;
                }

                $terms = self::taxonomy_query_terms( $query['terms'] );

                if ( ! empty( $terms ) ) {
                    echo '<input type="hidden" name="' . esc_attr( $query['taxonomy'] ) . '" value="' . esc_attr( implode( ',', $terms ) ) . '">';
                }
            endforeach;
        endif;

                echo '<div class="cooked-fields-wrap cooked-' . esc_attr( $tax_col_count ) . '-search-fields">';

                    echo $show_browse && $taxonomy_search_fields ? $taxonomy_search_fields : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped while the markup is built above.

                    echo '<div class="cooked-search-field">';

                        echo '<input aria-label="' . esc_attr__( 'Find a recipe...', 'cooked' ) . '" class="cooked-browse-search" type="text" name="cooked_search_s" value="' . ( ! empty( $cooked_search_s ) ? esc_attr( $cooked_search_s ) : '' ) . '" placeholder="' . esc_attr__( 'Find a recipe...', 'cooked' ) . '" />';

                        echo '<button type="submit" aria-label="' . esc_attr__( 'Search', 'cooked' ) . '" class="cooked-browse-search-button has-background has-text-color"><i class="cooked-icon cooked-icon-search" aria-hidden="true"></i></button>';

                    echo '</div>';

                echo '</div>';

		if ( isset( $recipe_args['orderby'] ) && is_array( $recipe_args['orderby'] ) ) :
			$sorting_type = key( $recipe_args['orderby'] ) . '_' . current( $recipe_args['orderby'] );
                else :
                    $sorting_type = ( isset( $recipe_args['orderby'] ) && isset( $recipe_args['order'] ) ? $recipe_args['orderby'] . '_' . $recipe_args['order'] : 'date_desc' );
                endif;

                $sorting_types = apply_filters(
                    'cooked_browse_sorting_types',
                    [
						'date_desc'  => [
							'slug' => 'date_desc',
							'name' => __( 'Newest first', 'cooked' ),
						],
						'date_asc'   => [
							'slug' => 'date_asc',
							'name' => __( 'Oldest first', 'cooked' ),
						],
						'title_asc'  => [
							'slug' => 'title_asc',
							'name' => __( 'Alphabetical (A-Z)', 'cooked' ),
						],
						'title_desc' => [
							'slug' => 'title_desc',
							'name' => __( 'Alphabetical (Z-A)', 'cooked' ),
						],
					],
					$sorting_type
                );

		if ( empty( $options['hide_sorting'] ) ) :

			// Frontend\Enqueues only finds search boxes in the page content, not in widgets or page builders.
			wp_enqueue_style( 'cooked-tom-select' );
			wp_enqueue_script( 'cooked-tom-select' );

			echo '<span class="cooked-sortby-wrap"><select class="cooked-sortby-select" name="cooked_browse_sort_by" aria-label="' . esc_attr__( 'Sort recipes by', 'cooked' ) . '">';
			foreach ( $sorting_types as $value => $type ) :
					echo '<option value="' . esc_attr( $value ) . '"' . ( $sorting_type === $type['slug'] ? ' selected' : '' ) . '>' . esc_attr( $type['name'] ) . '</option>';
				endforeach;
                    echo '</select></span>';

                endif;

        if ( $inline_browse && $total_taxonomies ) :
            echo '<div class="cooked-browse-select-inline-block">';
                echo wp_kses( $browse_html, $browse_allowed_html );
            echo '</div>';
        endif;

            echo '</form>';

            echo '<p class="cooked-browse-status" role="status" aria-live="polite"></p>';

        echo '</section>';

        return ob_get_clean();
    }

    /**
     * The filters and sort order of a list on the Browse page, for a search form printed before it.
     *
     * Such a form does not know them yet. Cooked's script reads them from this inert copy.
     *
     * @since 2.0.0
     * @return string
     */
    public static function search_box_state() {
        if ( ! self::$search_box_printed || ! self::is_browse_page() ) {
            return '';
        }

        return '<template data-cooked-search-state>' . self::recipe_search_box() . '</template>';
    }

    /**
     * The form field name used to filter by a taxonomy.
     *
     * Categories use their own field so an array value is not parsed as a
     * taxonomy archive query by WordPress.
     *
     * @param string $taxonomy Taxonomy.
     * @return string
     */
    private static function taxonomy_filter_field( $taxonomy ) {
        return 'cp_recipe_category' === $taxonomy ? 'cooked_category_filter' : $taxonomy;
    }

    /**
     * Renders the category checkbox options for the browse filter.
     *
     * @param int                       $parent_id Parent term ID, or 0 for the top level.
     * @param array<int, int>           $selected  Selected term IDs.
     * @param int                       $total     Running count of rendered terms.
     * @param bool                      $is_child  Whether these options are nested.
     * @param array<string, mixed>|null $grouped Result of Cooked_Settings::terms_by_parent(), loaded once for the list.
     * @param int                       $locked_id Term ID the visitor cannot untick, or 0.
     * @phpstan-param array{parents: array<int|string, string>, children: array<int, array<int|string, string>>, objects: array<int, \WP_Term>}|null $grouped
     * @return string
     */
    private static function category_filter_options( $parent_id, $selected, &$total, $is_child = false, $grouped = null, $locked_id = 0 ) {
        if ( ! $is_child && is_array( $grouped ) ) {
            $terms_array = $grouped['parents'];
        } elseif ( is_array( $grouped ) && isset( $grouped['children'][ (int) $parent_id ] ) ) {
            $terms_array = $grouped['children'][ (int) $parent_id ];
        } elseif ( is_array( $grouped ) && ! self::grouped_term_has_children( $grouped, (int) $parent_id ) ) {
            $terms_array = [];
        } else {
            $terms_array = \Cooked_Settings::terms_array(
                'cp_recipe_category',
                false,
                false,
                true,
                ! $is_child,
                $is_child ? $parent_id : false
            );
        }

        if ( empty( $terms_array ) ) {
            return '';
        }

        $html = $is_child ? '<div class="cooked-filter-sub-options">' : '';

        foreach ( $terms_array as $term_id => $term_name ) {
            $term_id = (int) $term_id;
            if ( ! $term_id ) {
                continue;
            }

            $term = is_array( $grouped ) ? \Cooked_Settings::browse_term( $grouped, $term_id ) : get_term( $term_id );

            if ( empty( $term ) || is_wp_error( $term ) ) {
                continue;
            }

            $name = apply_filters( 'cooked_term_name', $term_name, $term->term_id, $term->taxonomy );

            $html .= '<label class="cooked-filter-option">';
            $html .= '<input type="checkbox" name="' . esc_attr( self::taxonomy_filter_field( 'cp_recipe_category' ) ) . '[]" value="' . esc_attr( $term->slug ) . '"' . checked( in_array( (int) $term->term_id, $selected, true ), true, false ) . ( $term_id === $locked_id ? ' aria-disabled="true"' : '' ) . '>';
            $html .= '<span class="cooked-filter-option-label">' . wp_kses_post( $name ) . '</span>';
            $html .= '</label>';

            ++$total;

            $children = self::category_filter_options( $term->term_id, $selected, $total, true, $grouped, $locked_id );

            if ( '' !== $children ) {
                $html .= $children;
            }
        }

        if ( $is_child ) {
            $html .= '</div>';
        }

        return $html;
    }

    /**
     * Whether any loaded term has the given parent.
     *
     * @param array<string, mixed> $grouped   Result of Cooked_Settings::terms_by_parent().
     * @param int                  $parent_id Parent term ID.
     * @phpstan-param array{parents: array<int|string, string>, children: array<int, array<int|string, string>>, objects: array<int, \WP_Term>} $grouped
     * @return bool
     */
    private static function grouped_term_has_children( $grouped, $parent_id ) {
        foreach ( $grouped['objects'] as $term ) {
            if ( ! empty( $term->parent ) && (int) $term->parent === $parent_id ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the visitor chose an existing term of a taxonomy.
     *
     * @since 2.0.0
     * @param string $taxonomy Taxonomy.
     * @return bool
     */
    private static function is_requested_filter( $taxonomy ) {
        return (bool) self::requested_term_ids( $taxonomy );
    }

    /**
     * The existing terms of a taxonomy that the visitor chose.
     *
     * @since 2.0.0
     * @param string $taxonomy Taxonomy.
     * @return int[]
     */
    private static function requested_term_ids( $taxonomy ) {
        global $wp_query;

        $query     = isset( $wp_query->query ) && is_array( $wp_query->query ) ? $wp_query->query : [];
        $requested = ! empty( $query[ $taxonomy ] ) ? $query[ $taxonomy ] : ( $query[ self::taxonomy_filter_field( $taxonomy ) ] ?? '' );

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only browse taxonomy filter.
        if ( ! $requested && isset( $_GET[ $taxonomy ] ) && is_scalar( $_GET[ $taxonomy ] ) ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only browse taxonomy filter.
            $requested = sanitize_text_field( wp_unslash( (string) $_GET[ $taxonomy ] ) );
        }

        return $requested ? self::existing_term_ids( $taxonomy, implode( ',', self::taxonomy_query_terms( $requested ) ) ) : [];
    }

    /**
     * The terms of a taxonomy that the recipe list itself is limited to.
     *
     * @since 2.0.0
     * @param string $taxonomy Taxonomy.
     * @return int[]
     */
    private static function list_term_ids( $taxonomy ) {
        if ( 'OR' === strtoupper( self::$list_filters['relation'] ?? 'AND' ) ) {
            return [];
        }

        $terms = [];

        foreach ( self::$list_filters as $clause ) {
            if ( self::is_inclusion_clause( $clause ) && $taxonomy === $clause['taxonomy'] ) {
                $terms = array_merge( $terms, self::taxonomy_query_terms( $clause['terms'] ?? [] ) );
            }
        }

        return $terms ? self::existing_term_ids( $taxonomy, implode( ',', $terms ) ) : [];
    }

    /**
     * Whether the visitor chose the same terms as the list's own filter, so removing them changes nothing.
     *
     * The search form sends the list's own terms along with every other choice.
     *
     * @since 2.0.0
     * @param string $taxonomy Taxonomy.
     * @return bool
     */
    private static function is_own_list_filter( $taxonomy ) {
        $own       = self::list_term_ids( $taxonomy );
        $requested = self::requested_term_ids( $taxonomy );

        return $own && ! array_diff( $own, $requested ) && ! array_diff( $requested, $own );
    }

    /**
     * Whether the list being rendered is filtered by its own terms of a taxonomy and no others.
     *
     * Only for a list that its search form reloads. Other forms open the Browse page, where the terms can be removed.
     *
     * @since 2.0.0
     * @param string $taxonomy Taxonomy.
     * @return bool
     */
    private static function has_only_list_terms( $taxonomy ) {
        if ( ! self::$is_rendering_list || '' === \Cooked_Enqueues::list_page_url() ) {
            return false;
        }

        return self::is_requested_filter( $taxonomy ) ? self::is_own_list_filter( $taxonomy ) : (bool) self::list_term_ids( $taxonomy );
    }

    /**
     * The list's own term that its search form shows as selected and that the visitor cannot remove, or 0.
     *
     * With several own terms, each one still narrows the list.
     *
     * @since 2.0.0
     * @param string $taxonomy Taxonomy.
     * @return int
     */
    public static function locked_term_id( $taxonomy ) {
        $own = self::has_only_list_terms( $taxonomy ) ? self::list_term_ids( $taxonomy ) : [];

        return 1 === count( $own ) ? (int) reset( $own ) : 0;
    }

    /**
     * Whether the current page is the Browse page.
     *
     * @since 2.0.0
     * @return bool
     */
    private static function is_browse_page() {
        $browse_page_id = (int) \Cooked_Multilingual::get_browse_page_id();

        return $browse_page_id && get_queried_object_id() === $browse_page_id;
    }

    /**
     * Whether a taxonomy filter comes from the site's defaults or the browse page itself
     * instead of the visitor.
     *
     * @since 2.0.0
     * @param string $taxonomy Taxonomy.
     * @return bool
     */
    private static function is_default_filter( $taxonomy ) {
        if ( self::is_requested_filter( $taxonomy ) ) {
            return false;
        }

        if ( self::has_default_setting( $taxonomy ) ) {
            return true;
        }

        return self::is_browse_page();
    }

    /**
     * Whether the settings have a default browse filter for a taxonomy that neither the visitor nor the list replaced.
     *
     * @since 2.0.0
     * @param string $taxonomy Taxonomy.
     * @return bool
     */
    private static function has_default_setting( $taxonomy ) {
        global $_cooked_settings;

        return ! self::default_filters_cleared() && ! in_array( $taxonomy, self::$list_taxonomies, true ) && ! empty( $_cooked_settings[ 'browse_default_' . $taxonomy ] );
    }

    /**
     * Whether a taxonomy is filtered by the visitor or the site's default, and not only by the list's own options.
     *
     * @since 2.0.0
     * @param string $taxonomy Taxonomy.
     * @return bool
     */
    public static function is_removable_filter( $taxonomy ) {
        return ( self::is_requested_filter( $taxonomy ) && ! self::is_own_list_filter( $taxonomy ) ) || self::has_default_setting( $taxonomy );
    }

    /**
     * The site's default filters that a recipe list uses, as term slugs by taxonomy.
     *
     * @since 2.0.0
     * @param array<string, mixed> $recipe_args Recipe query arguments.
     * @return array<string, string>
     */
    public static function active_default_filters( $recipe_args ) {
        $defaults = [];

        foreach ( $recipe_args['tax_query'] ?? [] as $query ) {
            if ( ! is_array( $query ) || empty( $query['taxonomy'] ) || empty( $query['terms'] ) || 'IN' !== ( $query['operator'] ?? 'IN' ) ) {
                continue;
            }

            if ( self::is_requested_filter( $query['taxonomy'] ) || ! self::has_default_setting( $query['taxonomy'] ) ) {
                continue;
            }

            $terms   = self::taxonomy_query_terms( $query['terms'] );
            $objects = self::resolve_taxonomy_terms( $query['taxonomy'], $terms, $query['field'] ?? self::taxonomy_query_field( $terms ) );

            if ( ! empty( $objects ) ) {
                $defaults[ $query['taxonomy'] ] = reset( $objects )->slug;
            }
        }

        return $defaults;
    }

    /**
     * Renders the active taxonomy filters as removable chips.
     *
     * @param array<string, mixed> $recipe_args Recipe query arguments.
     * @param array<string, mixed> $atts        Recipe list attributes.
     * @return string
     */
    public static function filter_chips( $recipe_args, $atts ) {
        if ( empty( $recipe_args['tax_query'] ) || ! isset( $atts['search'] ) || 'true' !== (string) $atts['search'] ) {
            return '';
        }

        $entries = [];

        foreach ( $recipe_args['tax_query'] as $query ) {
            if ( ! is_array( $query ) || empty( $query['taxonomy'] ) || empty( $query['terms'] ) ) {
                continue;
            }

            $operator   = isset( $query['operator'] ) ? $query['operator'] : 'IN';
            $is_default = self::is_default_filter( $query['taxonomy'] );

            // A filter set by the browse page itself cannot be removed.
            if ( 'IN' !== $operator || ( $is_default && ! self::has_default_setting( $query['taxonomy'] ) ) ) {
                continue;
            }

            $terms = self::taxonomy_query_terms( $query['terms'] );

            if ( empty( $terms ) ) {
                continue;
            }

            $field   = isset( $query['field'] ) ? $query['field'] : self::taxonomy_query_field( $terms );
            $objects = self::resolve_taxonomy_terms( $query['taxonomy'], $terms, $field );

            if ( ! empty( $objects ) ) {
                $entries[] = [
                    'taxonomy'   => $query['taxonomy'],
                    'terms'      => $objects,
                    'is_default' => $is_default,
                    'has_chips'  => self::is_removable_filter( $query['taxonomy'] ),
                ];
            }
        }

        if ( ! array_filter( array_column( $entries, 'has_chips' ) ) ) {
            return '';
        }

        $page_id  = (int) \Cooked_Multilingual::get_browse_page_id();
        $page_id  = $page_id ? $page_id : (int) get_the_ID();
        $base_url = get_permalink( $page_id );

        if ( ! $base_url ) {
            return '';
        }

        $search = self::searched_text();
        $sort   = sanitize_key( get_query_var( 'cooked_browse_sort_by', '' ) );
        $author = sanitize_key( get_query_var( 'recipe_author', '' ) );
        $chips  = '';

        foreach ( $entries as $entry ) {
            // The list's own filter cannot be removed, but the links of the other chips keep it.
            if ( ! $entry['has_chips'] ) {
                continue;
            }

            foreach ( $entry['terms'] as $term ) {
                $query_args = [];

                foreach ( $entries as $other ) {
                    // The other defaults apply again by themselves, unless this chip turns all defaults off.
                    if ( $other['is_default'] && ! $entry['is_default'] ) {
                        continue;
                    }

                    $slugs = [];

                    foreach ( $other['terms'] as $other_term ) {
                        if ( $other['taxonomy'] === $entry['taxonomy'] && $other_term->term_id === $term->term_id ) {
                            continue;
                        }

                        $slugs[] = $other_term->slug;
                    }

                    if ( ! empty( $slugs ) ) {
                        $query_args[ self::taxonomy_filter_field( $other['taxonomy'] ) ] = implode( ',', $slugs );
                    }
                }

                if ( $search ) {
                    $query_args['cooked_search_s'] = rawurlencode( $search );
                }

                if ( $sort ) {
                    $query_args['cooked_browse_sort_by'] = $sort;
                }

                if ( $author ) {
                    $query_args['recipe_author'] = $author;
                }

                if ( $entry['is_default'] || self::default_filters_cleared() ) {
                    $query_args['cooked_show_all'] = 1;
                }

                $remove_url = add_query_arg( $query_args, $base_url );
                $name       = apply_filters( 'cooked_term_name', $term->name, $term->term_id, $term->taxonomy );
                $aria_label = sprintf(
                    /* translators: %s: recipe filter term name. */
                    __( 'Remove %s filter', 'cooked' ),
                    wp_strip_all_tags( $name )
                );

                $chips .= '<a class="cooked-filter-chip" href="' . esc_url( $remove_url ) . '"' . ( $entry['is_default'] ? '' : ' data-cooked-filter-chip' ) . ' data-taxonomy="' . esc_attr( $entry['taxonomy'] ) . '" data-field="' . esc_attr( self::taxonomy_filter_field( $entry['taxonomy'] ) ) . '" data-term="' . esc_attr( $term->slug ) . '" data-term-id="' . esc_attr( (string) $term->term_id ) . '" aria-label="' . esc_attr( $aria_label ) . '">';
                $chips .= '<span class="cooked-filter-chip-label">' . wp_kses_post( $name ) . '</span>';
                $chips .= '<i class="cooked-icon cooked-icon-close" aria-hidden="true"></i>';
                $chips .= '</a>';
            }
        }

        return '<div class="cooked-filter-chips">' . $chips . '</div>';
    }

    /**
     * Replaces single recipe content with the recipe template.
     *
     * @param string $content Post content.
     * @return string
     */
    public function recipe_template( $content ) {
        global $post, $_cooked_content_unfiltered;

        if ( ! $post instanceof \WP_Post || 'cp_recipe' !== $post->post_type || post_password_required() ) {
            return $content;
        }

        $is_recipe_page = is_singular( 'cp_recipe' ) && is_main_query() && (int) get_queried_object_id() === (int) $post->ID;

        // Lists, feeds and the REST API show the recipe text saved in the post content.
        if ( ! $is_recipe_page || $_cooked_content_unfiltered ) {
            return self::vendor_checks( $content );
        }

        ob_start();

        include TemplateLoader::locate( 'recipe.php', COOKED_DIR . 'templates/front/recipe.php' );

        $recipe_content = ob_get_clean();
        global $cooked_recipe_layout_content;
        $layout_content = isset( $cooked_recipe_layout_content ) ? $cooked_recipe_layout_content : null;
        return shortcode_unautop( apply_filters( 'cooked_recipe_content_filter', $recipe_content, $content, $post->ID, $layout_content ) );
    }

    /**
     * Hides the excerpt of a members-only recipe.
     *
     * @since 2.0.0
     * @param string        $excerpt Excerpt.
     * @param \WP_Post|null $post    Post.
     * @return string
     */
    public static function hide_restricted_excerpt( $excerpt, $post = null ) {
        $post = get_post( $post );

        return $post && 'cp_recipe' === $post->post_type && self::membership_restricted( $post ) ? '' : $excerpt;
    }

    /**
     * A step's image beside its text, as a link to the whole image. assets/js/cooked-gallery.js
     * opens it over the page.
     *
     * @param string $image_html <img> HTML.
     * @param int    $image_id   Attachment ID.
     * @param string $step       Name of the step, such as "Step 2".
     * @param string $text_html  The step's text.
     * @return string
     */
    private static function direction_image_link( $image_html, $image_id, $step, $text_html ) {
        $full = wp_get_attachment_image_src( $image_id, 'full' );
        if ( ! is_array( $full ) || empty( $full[1] ) || empty( $full[2] ) ) {
            return $image_html;
        }

        $caption = wp_trim_words( $text_html, 25 );
        $caption = $step . ( $caption ? ': ' . $caption : '' );
        /* translators: %s: name of a step, such as "Step 2". */
        $label = sprintf( __( 'Enlarge photo: %s', 'cooked' ), $step );

        return '<a class="cooked-dir-zoom" href="' . esc_url( $full[0] ) . '" aria-label="' . esc_attr( $label ) . '" data-pswp-width="' . absint( $full[1] ) . '" data-pswp-height="' . absint( $full[2] ) . '" data-caption="' . esc_attr( $caption ) . '">' . $image_html . '</a>';
    }

    /**
     * URL of a step's video.
     *
     * @since 2.0.0
     * @param mixed $video_id Attachment ID.
     * @return string URL, or an empty string when the attachment is not a video.
     */
    public static function direction_video_url( $video_id ) {
        $video_id = is_scalar( $video_id ) ? absint( $video_id ) : 0;

        return $video_id && wp_attachment_is( 'video', $video_id ) ? (string) wp_get_attachment_url( $video_id ) : '';
    }

    /**
     * Cooked Classic 2.x Backwards Compatibility
     *
     * @since 1.0.0
     */

    /**
     * Get and return the Cooked 2.x Classic recipe meta information.
     *
     * @param int $post_id Recipe ID.
     * @return array<string, mixed>
     */
    public static function get_c2_recipe_meta( $post_id ) {
        $recipe_meta     = [];
        $revised_array   = [];
        $recipe_cs2_meta = get_post_meta( $post_id );

        if ( isset( $recipe_cs2_meta['_cp_recipe_ingredients'] ) ) :

            foreach ( $recipe_cs2_meta as $key => $content ) :
                $revised_array[ $key ] = $content[0];
            endforeach;

            $recipe_cs2_meta = $revised_array;

            $recipe_meta['_cp_recipe_title']                 = get_the_title( $post_id );
            $recipe_meta['_cp_recipe_ingredients']           = isset( $recipe_cs2_meta['_cp_recipe_ingredients'] ) ? $recipe_cs2_meta['_cp_recipe_ingredients'] : false;
            $recipe_meta['_cp_recipe_detailed_ingredients']  = isset( $recipe_cs2_meta['_cp_recipe_detailed_ingredients'] ) ? $recipe_cs2_meta['_cp_recipe_detailed_ingredients'] : false;
            $recipe_meta['_cp_recipe_directions']            = isset( $recipe_cs2_meta['_cp_recipe_directions'] ) ? $recipe_cs2_meta['_cp_recipe_directions'] : false;
            $recipe_meta['_cp_recipe_detailed_directions']   = isset( $recipe_cs2_meta['_cp_recipe_detailed_directions'] ) ? $recipe_cs2_meta['_cp_recipe_detailed_directions'] : false;
            $recipe_meta['_cp_recipe_external_video']        = isset( $recipe_cs2_meta['_cp_recipe_external_video'] ) ? $recipe_cs2_meta['_cp_recipe_external_video'] : false;
            $recipe_meta['_cp_recipe_short_description']     = isset( $recipe_cs2_meta['_cp_recipe_short_description'] ) ? $recipe_cs2_meta['_cp_recipe_short_description'] : false;
            $recipe_meta['_cp_recipe_excerpt']               = isset( $recipe_cs2_meta['_cp_recipe_excerpt'] ) ? $recipe_cs2_meta['_cp_recipe_excerpt'] : false;
            $recipe_meta['_cp_recipe_difficulty_level']      = isset( $recipe_cs2_meta['_cp_recipe_difficulty_level'] ) ? $recipe_cs2_meta['_cp_recipe_difficulty_level'] : false;
            $recipe_meta['_cp_recipe_prep_time']             = isset( $recipe_cs2_meta['_cp_recipe_prep_time'] ) ? $recipe_cs2_meta['_cp_recipe_prep_time'] : false;
            $recipe_meta['_cp_recipe_cook_time']             = isset( $recipe_cs2_meta['_cp_recipe_cook_time'] ) ? $recipe_cs2_meta['_cp_recipe_cook_time'] : false;
            $recipe_meta['_cp_recipe_additional_notes']      = isset( $recipe_cs2_meta['_cp_recipe_additional_notes'] ) ? $recipe_cs2_meta['_cp_recipe_additional_notes'] : false;
            $recipe_meta['_cp_recipe_admin_rating']          = isset( $recipe_cs2_meta['_cp_recipe_admin_rating'] ) ? $recipe_cs2_meta['_cp_recipe_admin_rating'] : false;
            $recipe_meta['_cp_recipe_yields']                = isset( $recipe_cs2_meta['_cp_recipe_yields'] ) ? $recipe_cs2_meta['_cp_recipe_yields'] : false;
            $recipe_meta['_cp_recipe_nutrition_servingsize'] = isset( $recipe_cs2_meta['_cp_recipe_nutrition_servingsize'] ) ? $recipe_cs2_meta['_cp_recipe_nutrition_servingsize'] : false;
            $recipe_meta['_cp_recipe_nutrition_calories']    = isset( $recipe_cs2_meta['_cp_recipe_nutrition_calories'] ) ? $recipe_cs2_meta['_cp_recipe_nutrition_calories'] : false;
            $recipe_meta['_cp_recipe_nutrition_fat']         = isset( $recipe_cs2_meta['_cp_recipe_nutrition_fat'] ) ? $recipe_cs2_meta['_cp_recipe_nutrition_fat'] : false;
            $recipe_meta['_cp_recipe_nutrition_satfat']      = isset( $recipe_cs2_meta['_cp_recipe_nutrition_satfat'] ) ? $recipe_cs2_meta['_cp_recipe_nutrition_satfat'] : false;
            $recipe_meta['_cp_recipe_nutrition_transfat']    = isset( $recipe_cs2_meta['_cp_recipe_nutrition_transfat'] ) ? $recipe_cs2_meta['_cp_recipe_nutrition_transfat'] : false;
            $recipe_meta['_cp_recipe_nutrition_cholesterol'] = isset( $recipe_cs2_meta['_cp_recipe_nutrition_cholesterol'] ) ? $recipe_cs2_meta['_cp_recipe_nutrition_cholesterol'] : false;
            $recipe_meta['_cp_recipe_nutrition_sodium']      = isset( $recipe_cs2_meta['_cp_recipe_nutrition_sodium'] ) ? $recipe_cs2_meta['_cp_recipe_nutrition_sodium'] : false;
            $recipe_meta['_cp_recipe_nutrition_potassium']   = isset( $recipe_cs2_meta['_cp_recipe_nutrition_potassium'] ) ? $recipe_cs2_meta['_cp_recipe_nutrition_potassium'] : false;
            $recipe_meta['_cp_recipe_nutrition_carbs']       = isset( $recipe_cs2_meta['_cp_recipe_nutrition_carbs'] ) ? $recipe_cs2_meta['_cp_recipe_nutrition_carbs'] : false;
            $recipe_meta['_cp_recipe_nutrition_fiber']       = isset( $recipe_cs2_meta['_cp_recipe_nutrition_fiber'] ) ? $recipe_cs2_meta['_cp_recipe_nutrition_fiber'] : false;
            $recipe_meta['_cp_recipe_nutrition_sugar']       = isset( $recipe_cs2_meta['_cp_recipe_nutrition_sugar'] ) ? $recipe_cs2_meta['_cp_recipe_nutrition_sugar'] : false;
            $recipe_meta['_cp_recipe_nutrition_protein']     = isset( $recipe_cs2_meta['_cp_recipe_nutrition_protein'] ) ? $recipe_cs2_meta['_cp_recipe_nutrition_protein'] : false;

            if ( ! $recipe_meta['_cp_recipe_excerpt'] ) :
                $recipe_meta['_cp_recipe_excerpt']           = $recipe_meta['_cp_recipe_short_description'];
                $recipe_meta['_cp_recipe_short_description'] = false;
            endif;

            return $recipe_meta;

        endif;

        return [];
    }

    /**
     * Sync up the Cooked 2.x Classic recipe meta fields to the new Cooked 3.x meta fields.
     *
     * @param array<string, mixed> $c2_recipe_settings Classic recipe settings.
     * @param int                  $recipe_id          Recipe ID.
     * @return array<string, mixed>
     */
    public static function sync_c2_recipe_settings( $c2_recipe_settings, $recipe_id ) {
        $recipe_settings = [];
        $ingredients     = [];
        $directions      = [];

        $recipe_settings['title']            = isset( $c2_recipe_settings['_cp_recipe_title'] ) ? $c2_recipe_settings['_cp_recipe_title'] : '';
        $recipe_settings['content']          = isset( $c2_recipe_settings['_cp_recipe_short_description'] ) ? wpautop( $c2_recipe_settings['_cp_recipe_short_description'] . ( $c2_recipe_settings['_cp_recipe_short_description'] ? '<br><br>' : '' ) . \Cooked_Recipes::default_content() . ( $c2_recipe_settings['_cp_recipe_additional_notes'] ? '<br><br>' : '' ) . $c2_recipe_settings['_cp_recipe_additional_notes'] ) : '';
        $recipe_settings['excerpt']          = isset( $c2_recipe_settings['_cp_recipe_excerpt'] ) ? $c2_recipe_settings['_cp_recipe_excerpt'] : '';
        $recipe_settings['difficulty_level'] = isset( $c2_recipe_settings['_cp_recipe_difficulty_level'] ) ? $c2_recipe_settings['_cp_recipe_difficulty_level'] : '';
        $recipe_settings['prep_time']        = isset( $c2_recipe_settings['_cp_recipe_prep_time'] ) ? $c2_recipe_settings['_cp_recipe_prep_time'] : '';
        $recipe_settings['cook_time']        = isset( $c2_recipe_settings['_cp_recipe_cook_time'] ) ? $c2_recipe_settings['_cp_recipe_cook_time'] : '';

        // Ingredients.
        if ( ! empty( $c2_recipe_settings['_cp_recipe_ingredients'] ) && empty( $c2_recipe_settings['_cp_recipe_detailed_ingredients'] ) ) :
            $ingredients = explode( "\n", $c2_recipe_settings['_cp_recipe_ingredients'] );
        elseif ( ! empty( $c2_recipe_settings['_cp_recipe_detailed_ingredients'] ) ) :
            $ingredients = \Cooked_Functions::safe_unserialize( $c2_recipe_settings['_cp_recipe_detailed_ingredients'] );
        endif;

        if ( ! empty( $ingredients ) && is_array( $ingredients ) ) :
            foreach ( $ingredients as $ing ) :
                if ( ! is_array( $ing ) && ! is_string( $ing ) ) :
                    continue;
                endif;

                $rand_id = wp_rand( 1000000, 9999999 );
                if ( isset( $ing['type'] ) && 'ingredient' === $ing['type'] ) :
                    $recipe_settings['ingredients'][ $rand_id ]['amount']          = $ing['amount'];
                    $recipe_settings['ingredients'][ $rand_id ]['measurement']     = $ing['measurement'];
                    $recipe_settings['ingredients'][ $rand_id ]['name']            = $ing['name'];
                    $recipe_settings['ingredients'][ $rand_id ]['sub_amount']      = '';
                    $recipe_settings['ingredients'][ $rand_id ]['sub_measurement'] = '';
                    $recipe_settings['ingredients'][ $rand_id ]['sub_name']        = '';
                elseif ( isset( $ing['type'] ) && 'section' === $ing['type'] ) :
                    $recipe_settings['ingredients'][ $rand_id ]['section_heading_name'] = $ing['value'];
                elseif ( is_array( $ing ) ) :
                    continue;
                elseif ( '--' === substr( $ing, 0, 2 ) ) :
                        $recipe_settings['ingredients'][ $rand_id ]['section_heading_name'] = substr( $ing, 2 );
                    else :
                        $recipe_settings['ingredients'][ $rand_id ]['amount']          = false;
                        $recipe_settings['ingredients'][ $rand_id ]['measurement']     = false;
                        $recipe_settings['ingredients'][ $rand_id ]['name']            = $ing;
                        $recipe_settings['ingredients'][ $rand_id ]['sub_amount']      = '';
                        $recipe_settings['ingredients'][ $rand_id ]['sub_measurement'] = '';
                        $recipe_settings['ingredients'][ $rand_id ]['sub_name']        = '';
                endif;
            endforeach;
        endif;

        // Directions.
        if ( ! empty( $c2_recipe_settings['_cp_recipe_directions'] ) && empty( $c2_recipe_settings['_cp_recipe_detailed_directions'] ) ) :
            $directions = explode( "\n", $c2_recipe_settings['_cp_recipe_directions'] );
        elseif ( ! empty( $c2_recipe_settings['_cp_recipe_detailed_directions'] ) ) :
            $directions = \Cooked_Functions::safe_unserialize( $c2_recipe_settings['_cp_recipe_detailed_directions'] );
        endif;

        if ( ! empty( $directions ) && is_array( $directions ) ) :

            foreach ( $directions as $dir ) :
                if ( ! is_array( $dir ) && ! is_string( $dir ) ) :
                    continue;
                endif;

                $rand_id = wp_rand( 1000000, 9999999 );
                if ( isset( $dir['type'] ) && 'direction' === $dir['type'] ) :
                    $recipe_settings['directions'][ $rand_id ]['image']   = $dir['image_id'];
                    $recipe_settings['directions'][ $rand_id ]['content'] = $dir['value'];
                elseif ( isset( $dir['type'] ) && 'section' === $dir['type'] ) :
                    $recipe_settings['directions'][ $rand_id ]['section_heading_name'] = $dir['value'];
                elseif ( is_array( $dir ) ) :
                    continue;
                elseif ( '--' === substr( $dir, 0, 2 ) ) :
                        $recipe_settings['directions'][ $rand_id ]['section_heading_name'] = substr( $dir, 2 );
                    else :
                        $recipe_settings['directions'][ $rand_id ]['image']   = false;
                        $recipe_settings['directions'][ $rand_id ]['content'] = $dir;
                endif;
            endforeach;

        endif;

        if ( isset( $c2_recipe_settings['_cp_recipe_external_video'] ) && $c2_recipe_settings['_cp_recipe_external_video'] && wp_oembed_get( $c2_recipe_settings['_cp_recipe_external_video'] ) ) :
            $recipe_settings['gallery']['video_url'] = $c2_recipe_settings['_cp_recipe_external_video'];
        else :
            $recipe_settings['gallery']['video_url'] = false;
            $recipe_settings['gallery']['type']      = 'cooked';
        endif;

        $recipe_settings['nutrition']['serving_size'] = ( isset( $c2_recipe_settings['_cp_recipe_yields'] ) && $c2_recipe_settings['_cp_recipe_yields'] ? $c2_recipe_settings['_cp_recipe_yields'] : false );
        $recipe_settings['nutrition']['servings']     = ( isset( $c2_recipe_settings['_cp_recipe_nutrition_servingsize'] ) && $c2_recipe_settings['_cp_recipe_nutrition_servingsize'] ? preg_replace( '/[^0-9]/', '', $c2_recipe_settings['_cp_recipe_nutrition_servingsize'] ) : false );
        $recipe_settings['nutrition']['calories']     = ( isset( $c2_recipe_settings['_cp_recipe_nutrition_calories'] ) && $c2_recipe_settings['_cp_recipe_nutrition_calories'] ? preg_replace( '/[^0-9]/', '', $c2_recipe_settings['_cp_recipe_nutrition_calories'] ) : false );
        $recipe_settings['nutrition']['fat']          = ( isset( $c2_recipe_settings['_cp_recipe_nutrition_fat'] ) && $c2_recipe_settings['_cp_recipe_nutrition_fat'] ? preg_replace( '/[^0-9]/', '', $c2_recipe_settings['_cp_recipe_nutrition_fat'] ) : false );
        $recipe_settings['nutrition']['sat_fat']      = ( isset( $c2_recipe_settings['_cp_recipe_nutrition_satfat'] ) && $c2_recipe_settings['_cp_recipe_nutrition_satfat'] ? preg_replace( '/[^0-9]/', '', $c2_recipe_settings['_cp_recipe_nutrition_satfat'] ) : false );
        $recipe_settings['nutrition']['trans_fat']    = ( isset( $c2_recipe_settings['_cp_recipe_nutrition_transfat'] ) && $c2_recipe_settings['_cp_recipe_nutrition_transfat'] ? preg_replace( '/[^0-9]/', '', $c2_recipe_settings['_cp_recipe_nutrition_transfat'] ) : false );
        $recipe_settings['nutrition']['cholesterol']  = ( isset( $c2_recipe_settings['_cp_recipe_nutrition_cholesterol'] ) && $c2_recipe_settings['_cp_recipe_nutrition_cholesterol'] ? preg_replace( '/[^0-9]/', '', $c2_recipe_settings['_cp_recipe_nutrition_cholesterol'] ) : false );
        $recipe_settings['nutrition']['sodium']       = ( isset( $c2_recipe_settings['_cp_recipe_nutrition_sodium'] ) && $c2_recipe_settings['_cp_recipe_nutrition_sodium'] ? preg_replace( '/[^0-9]/', '', $c2_recipe_settings['_cp_recipe_nutrition_sodium'] ) : false );
        $recipe_settings['nutrition']['potassium']    = ( isset( $c2_recipe_settings['_cp_recipe_nutrition_potassium'] ) && $c2_recipe_settings['_cp_recipe_nutrition_potassium'] ? preg_replace( '/[^0-9]/', '', $c2_recipe_settings['_cp_recipe_nutrition_potassium'] ) : false );
        $recipe_settings['nutrition']['carbs']        = ( isset( $c2_recipe_settings['_cp_recipe_nutrition_carbs'] ) && $c2_recipe_settings['_cp_recipe_nutrition_carbs'] ? preg_replace( '/[^0-9]/', '', $c2_recipe_settings['_cp_recipe_nutrition_carbs'] ) : false );
        $recipe_settings['nutrition']['fiber']        = ( isset( $c2_recipe_settings['_cp_recipe_nutrition_fiber'] ) && $c2_recipe_settings['_cp_recipe_nutrition_fiber'] ? preg_replace( '/[^0-9]/', '', $c2_recipe_settings['_cp_recipe_nutrition_fiber'] ) : false );
        $recipe_settings['nutrition']['sugars']       = ( isset( $c2_recipe_settings['_cp_recipe_nutrition_sugar'] ) && $c2_recipe_settings['_cp_recipe_nutrition_sugar'] ? preg_replace( '/[^0-9]/', '', $c2_recipe_settings['_cp_recipe_nutrition_sugar'] ) : false );
        $recipe_settings['nutrition']['protein']      = ( isset( $c2_recipe_settings['_cp_recipe_nutrition_protein'] ) && $c2_recipe_settings['_cp_recipe_nutrition_protein'] ? preg_replace( '/[^0-9]/', '', $c2_recipe_settings['_cp_recipe_nutrition_protein'] ) : false );

        $_nutrition_facts = \Cooked_Measurements::nutrition_facts();
        foreach ( $_nutrition_facts as $nutrition_facts ) :
            foreach ( $nutrition_facts as $slug => $nf ) :

                if ( ! isset( $recipe_settings[ $slug ] ) ) :
					$recipe_settings[ $slug ] = false;
endif;
                if ( isset( $nf['subs'] ) ) :
                    foreach ( $nf['subs'] as $sub_slug => $sub_nf ) :
                        if ( ! isset( $recipe_settings[ $sub_slug ] ) ) :
							$recipe_settings[ $sub_slug ] = false;
endif;
                    endforeach;
                endif;
            endforeach;
        endforeach;

        return apply_filters( 'cooked_sync_c2_recipe_settings', $recipe_settings, $recipe_id );
    }

    /**
     * Points the canonical URL of Browse page filters at the filtered URL.
     *
     * @param string $canonical_url Canonical URL.
     * @return string
     */
    public function modify_browse_page_canonical_url( $canonical_url ) {
        global $_cooked_settings, $wp_query;

        if ( ! is_page() ) {
            return $canonical_url;
        }

        $browse_page_id = \Cooked_Multilingual::get_browse_page_id();

        // Only modify for browse page with category.
        if ( $browse_page_id && is_page( $browse_page_id ) &&
            isset( $wp_query->query['cp_recipe_category'] ) &&
            taxonomy_exists( 'cp_recipe_category' ) &&
            term_exists( $wp_query->query['cp_recipe_category'], 'cp_recipe_category' ) ) {

            // Build the canonical URL based on permalink structure.
            if ( get_option( 'permalink_structure' ) ) {
                $new_canonical = \Cooked_Multilingual::add_url_path( (string) get_permalink( $browse_page_id ), $_cooked_settings['recipe_category_permalink'] . '/' . $wp_query->query['cp_recipe_category'] );
            } else {
                $new_canonical = add_query_arg( 'cp_recipe_category', $wp_query->query['cp_recipe_category'], (string) get_permalink( $browse_page_id ) );
            }

            return $new_canonical;
        }

        return $canonical_url;
    }
}
