<?php
/**
 * Recipes created in a post
 *
 * @package     Cooked
 * @subpackage  Blocks
 * @since       2.0.0
 */

namespace Cooked\Blocks;

use Cooked\Recipe\Templates;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * PostRecipes Class
 *
 * Creates a recipe for the post it is written in, and publishes it together with that post. In a post
 * that is not open to everyone, the recipe stays a draft that only that post shows. Also finds the
 * posts that show a recipe.
 *
 * @since 2.0.0
 */
class PostRecipes {

    /**
     * Post meta key with the ID of the post a recipe was created in. Only create() and the import
     * from WP Recipe Maker write it: publishing that post also publishes the recipe.
     */
    const META_KEY = '_cooked_parent_post';

    /**
     * Cron event that publishes the recipes of a post on a site with a membership plugin.
     */
    const PUBLISH_EVENT = 'cooked_publish_post_recipes';

    /**
     * Registers the routes that create a recipe and list the posts it is in.
     *
     * @return void
     */
    public static function register_route() {
        register_rest_route(
            'cooked/v2',
            '/post-recipes',
            [
                'methods'             => 'POST',
                'callback'            => [ __CLASS__, 'create' ],
                'permission_callback' => [ __CLASS__, 'can_create' ],
                'args'                => [
                    'post' => [
                        'description' => __( 'ID of the post the recipe is created in.', 'cooked' ),
                        'type'        => 'integer',
                        'minimum'     => 1,
                        'required'    => true,
                    ],
                    'copy' => [
                        'description' => __( 'ID of the recipe to copy. Without it, the new recipe is empty.', 'cooked' ),
                        'type'        => 'integer',
                        'minimum'     => 1,
                    ],
                ],
            ]
        );

        register_rest_route(
            'cooked/v2',
            '/post-recipes/(?P<id>\d+)/posts',
            [
                'methods'             => 'GET',
                'callback'            => [ __CLASS__, 'posts' ],
                'permission_callback' => [ __CLASS__, 'can_edit' ],
                'args'                => [
                    'exclude' => [
                        'description' => __( 'ID of a post to leave out.', 'cooked' ),
                        'type'        => 'integer',
                        'default'     => 0,
                    ],
                ],
            ]
        );
    }

    /**
     * Whether the user can edit the recipe in the request.
     *
     * @param \WP_REST_Request $request Request.
     * @return true|\WP_Error
     */
    public static function can_edit( $request ) {
        return self::check_recipe( (int) $request['id'] );
    }

    /**
     * Whether an ID is a recipe that the user can edit.
     *
     * @param int $recipe_id Recipe ID.
     * @return true|\WP_Error
     */
    private static function check_recipe( $recipe_id ) {
        if ( 'cp_recipe' === get_post_type( $recipe_id ) && current_user_can( 'edit_post', $recipe_id ) ) {
            return true;
        }

        return new \WP_Error( 'cooked_recipe_forbidden', __( 'You are not allowed to edit this recipe.', 'cooked' ), [ 'status' => rest_authorization_required_code() ] );
    }

    /**
     * The posts that show a recipe: how many there are, and up to five that the user can open.
     *
     * @param \WP_REST_Request $request Request.
     * @return \WP_REST_Response
     */
    public static function posts( $request ) {
        global $wpdb;

        $recipe_id = (int) $request['id'];

        // The regular expressions work in every version of MySQL and MariaDB. LIKE is faster and goes first.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- WordPress has no function to search the raw content of every post type.
        $candidates = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT ID, post_content FROM {$wpdb->posts} WHERE post_type <> 'revision' AND post_status NOT IN ( 'trash', 'auto-draft', 'inherit' ) AND ID <> %d AND ( ( post_content LIKE %s AND post_content REGEXP %s ) OR ( post_content LIKE %s AND post_content REGEXP %s ) ) ORDER BY post_date DESC",
                (int) $request['exclude'],
                '%' . $wpdb->esc_like( '<!-- wp:cooked/' ) . '%' . $wpdb->esc_like( '"id":' . $recipe_id ) . '%',
                '<!-- wp:cooked/[a-z-]+ [^>]*"id":' . $recipe_id . '[^0-9]',
                '%' . $wpdb->esc_like( '[cooked-' ) . '%' . $recipe_id . '%',
                'id[[:space:]]*=[[:space:]]*["\']?' . $recipe_id . '[^0-9]'
            )
        );

        $posts = [];
        $total = 0;
        foreach ( (array) $candidates as $candidate ) {
            if ( ! in_array( $recipe_id, \Cooked_Recipes::shown_recipe_ids( $candidate->post_content ), true ) ) {
                continue;
            }

            ++$total;
            $post_id = (int) $candidate->ID;
            if ( count( $posts ) < 5 && current_user_can( 'read_post', $post_id ) ) {
                $posts[] = [
                    'id'    => $post_id,
                    'title' => get_the_title( $post_id ),
                    'link'  => current_user_can( 'edit_post', $post_id ) ? (string) get_edit_post_link( $post_id, 'raw' ) : (string) get_permalink( $post_id ),
                ];
            }
        }

        return new \WP_REST_Response(
            [
                'total' => $total,
                'posts' => $posts,
            ]
        );
    }

    /**
     * Whether the user can create a recipe in the post, and edit the recipe to copy.
     *
     * @param \WP_REST_Request $request Request.
     * @return true|\WP_Error
     */
    public static function can_create( $request ) {
        if ( current_user_can( 'edit_cooked_recipes' ) && current_user_can( 'edit_posts' ) && current_user_can( 'edit_post', (int) $request['post'] ) ) {
            return empty( $request['copy'] ) ? true : self::check_recipe( (int) $request['copy'] );
        }

        return new \WP_Error( 'cooked_recipe_forbidden', __( 'You are not allowed to create a recipe in this post.', 'cooked' ), [ 'status' => rest_authorization_required_code() ] );
    }

    /**
     * Creates an empty recipe or a copy of another one in a post. It is an auto-draft, which
     * WordPress deletes after a week unless it is saved.
     *
     * @param \WP_REST_Request $request Request.
     * @return \WP_REST_Response|\WP_Error
     */
    public static function create( $request ) {
        $post_id = (int) $request['post'];
        if ( 'cp_recipe' === get_post_type( $post_id ) ) {
            return new \WP_Error( 'cooked_invalid_post', __( 'A recipe cannot be created in another recipe.', 'cooked' ), [ 'status' => 400 ] );
        }

        $source   = empty( $request['copy'] ) ? null : get_post( (int) $request['copy'] );
        $settings = $source ? RecipeField::stored( $source->ID ) : [];
        if ( null === $settings ) {
            return RecipeField::outdated();
        }

        $recipe = [
            'post_type'   => 'cp_recipe',
            'post_status' => 'auto-draft',
            'post_author' => get_current_user_id(),
            'meta_input'  => [ self::META_KEY => $post_id ],
        ];
        if ( $source ) {
            // The copy belongs to the user who makes it.
            unset( $settings['guest_name'], $settings['guest_email'] );

            /* translators: %s: recipe title */
            $recipe['post_title']   = sprintf( __( '%s (copy)', 'cooked' ), $source->post_title );
            $recipe['post_content'] = $source->post_content;
            $recipe['post_excerpt'] = $source->post_excerpt;

            $recipe['meta_input']['_recipe_settings'] = $settings;

            $thumbnail = get_post_meta( $source->ID, '_thumbnail_id', true );
            if ( $thumbnail ) {
                $recipe['meta_input']['_thumbnail_id'] = $thumbnail;
            }
        }

        $recipe_id = wp_insert_post( wp_slash( $recipe ), true );
        if ( is_wp_error( $recipe_id ) ) {
            return $recipe_id;
        }

        if ( $source ) {
            $template = get_post_meta( $source->ID, Templates::META_KEY, true );
            if ( $template ) {
                update_post_meta( $recipe_id, Templates::META_KEY, $template );
            }
            foreach ( get_object_taxonomies( 'cp_recipe' ) as $taxonomy ) {
                $terms = wp_get_object_terms( $source->ID, $taxonomy, [ 'fields' => 'ids' ] );
                if ( ! is_wp_error( $terms ) && $terms ) {
                    wp_set_object_terms( $recipe_id, $terms, $taxonomy );
                }
            }
        } else {
            Templates::set_for_recipe( $recipe_id, Templates::site_template()['key'] );
        }

        return new \WP_REST_Response(
            [
                'id'    => $recipe_id,
                'title' => $recipe['post_title'] ?? '',
            ],
            201
        );
    }

    /**
     * The URL of the post a recipe was created in, when search engines should show that post
     * instead of the recipe's own page.
     *
     * @param int $recipe_id Recipe ID.
     * @return string Empty for a recipe that keeps its own URL.
     */
    public static function post_url( $recipe_id ) {
        global $_cooked_settings;

        $post_id = (int) get_post_meta( $recipe_id, self::META_KEY, true );
        if ( ! $post_id ) {
            return '';
        }

        // Without public recipes there is no recipe page to choose.
        $has_own_page = ! \Cooked_Recipes::public_recipes_disabled();
        if ( $has_own_page && 'recipe' === ( $_cooked_settings['post_recipe_url'] ?? 'post' ) ) {
            return '';
        }

        $post = get_post( $post_id );
        if ( ! $post || ! self::is_open( $post ) ) {
            return '';
        }

        /**
         * Filters whether search engines may index a post that shows a recipe. When they may not,
         * the recipe keeps its own URL.
         *
         * @since 2.0.0
         * @param bool     $indexable Whether the post can be indexed.
         * @param \WP_Post $post      Post.
         */
        if ( $has_own_page && ! apply_filters( 'cooked_post_is_indexable', true, $post ) ) {
            return '';
        }

        foreach ( explode( '<!--nextpage-->', $post->post_content ) as $index => $content ) {
            if ( self::shows_whole_recipe( $content, $recipe_id ) ) {
                $url = (string) get_permalink( $post );
                if ( ! $index ) {
                    return $url;
                }

                return get_option( 'permalink_structure' ) ? trailingslashit( $url ) . user_trailingslashit( (string) ( $index + 1 ), 'single_paged' ) : add_query_arg( 'page', $index + 1, $url );
            }
        }

        return '';
    }

    /**
     * Whether content shows a full recipe, or both its ingredients and its directions.
     *
     * @param string $content   Content.
     * @param int    $recipe_id Recipe ID.
     * @return bool
     */
    private static function shows_whole_recipe( $content, $recipe_id ) {
        $parts = [];
        foreach ( \Cooked_Recipes::recipes_in_content( $content ) as $found ) {
            if ( (int) $recipe_id === $found['id'] ) {
                $parts[] = $found['part'];
            }
        }

        return in_array( 'recipe', $parts, true ) || ! array_diff( [ 'ingredients', 'directions' ], $parts );
    }

    /**
     * Points the canonical URL of a recipe that was created in a post at that post.
     *
     * @param string   $canonical_url Canonical URL.
     * @param \WP_Post $post          Post.
     * @return string
     */
    public static function canonical_url( $canonical_url, $post ) {
        if ( ! $canonical_url || 'cp_recipe' !== $post->post_type ) {
            return $canonical_url;
        }

        $post_url = self::post_url( $post->ID );

        return $post_url ? $post_url : $canonical_url;
    }

    /**
     * Leaves recipes whose canonical URL is a post out of the WordPress sitemap.
     *
     * @param array<string, mixed> $args      Query arguments.
     * @param string               $post_type Post type.
     * @return array<string, mixed>
     */
    public static function sitemap_query_args( $args, $post_type ) {
        if ( 'cp_recipe' !== $post_type ) {
            return $args;
        }

        $recipe_ids = get_posts(
            [
                'post_type'      => 'cp_recipe',
                'post_status'    => 'publish',
                'posts_per_page' => -1,
                'fields'         => 'ids',
                'meta_key'       => self::META_KEY, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Only runs for the recipe sitemap.
            ]
        );

        $exclude = [];
        foreach ( array_chunk( $recipe_ids, 100 ) as $chunk ) {
            update_meta_cache( 'post', $chunk );
            _prime_post_caches( array_map( static fn( $recipe_id ) => (int) get_post_meta( $recipe_id, self::META_KEY, true ), $chunk ), false );
            foreach ( $chunk as $recipe_id ) {
                if ( self::post_url( $recipe_id ) ) {
                    $exclude[] = $recipe_id;
                }
            }

            // Thousands of posts do not fit in memory at the same time.
            if ( wp_cache_supports( 'flush_runtime' ) ) {
                wp_cache_flush_runtime();
            }
        }

        if ( $exclude ) {
            $args['post__not_in'] = array_merge( $args['post__not_in'] ?? [], $exclude ); // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- The sitemap has to leave out exactly these recipes.
        }

        return $args;
    }

    /**
     * Whether the current page is the recipe's own page.
     *
     * @param int $recipe_id Recipe ID.
     * @return bool
     */
    private static function is_own_page( $recipe_id ) {
        return is_singular( 'cp_recipe' ) && get_queried_object_id() === (int) $recipe_id;
    }

    /**
     * The HTML ID of a step. A page can show several recipes, so only a recipe on its own page that
     * was not created in a post has no recipe ID in it.
     *
     * @param int        $recipe_id Recipe ID.
     * @param int|string $step      Step number.
     * @param bool|null  $own_page  Whether the step is on the recipe's own page. Null looks at the current page.
     * @return string
     */
    public static function step_anchor( $recipe_id, $step, $own_page = null ) {
        $own_page = $own_page ?? self::is_own_page( $recipe_id );
        $prefix   = $recipe_id && ( ! $own_page || get_post_meta( $recipe_id, self::META_KEY, true ) ) ? 'cooked-recipe-' . $recipe_id . '-step-' : 'cooked-single-direction-step-';

        return $prefix . $step;
    }

    /**
     * The page that the step URLs in the recipe schema lead to, when it is not the recipe's own page:
     * the post that search engines should show, or the current page when there are no public recipes.
     *
     * @param int $recipe_id Recipe ID.
     * @return string Empty for the recipe's own page.
     */
    public static function steps_url( $recipe_id ) {
        $url = self::post_url( $recipe_id );
        if ( $url || ! \Cooked_Recipes::public_recipes_disabled() || ! is_singular() || self::is_own_page( $recipe_id ) ) {
            return $url;
        }

        $page_id = get_queried_object_id();
        $url     = (string) wp_get_canonical_url( $page_id );

        return $url ? $url : (string) get_permalink( $page_id );
    }

    /**
     * Whether everyone can read a post, without a password or a membership.
     *
     * @param \WP_Post $post Post.
     * @return bool
     */
    private static function is_open( $post ) {
        return is_post_publicly_viewable( $post ) && empty( $post->post_password ) && ! \Cooked_Recipes::membership_restricted( $post, 0 );
    }

    /**
     * Whether a recipe has never been published. WordPress gives a draft its date when it is published.
     *
     * @param \WP_Post|null $recipe Recipe.
     * @return bool
     */
    public static function is_new( $recipe ) {
        return $recipe && in_array( $recipe->post_status, [ 'draft', 'auto-draft' ], true ) && '0000-00-00 00:00:00' === $recipe->post_date_gmt;
    }

    /**
     * Whether the current post shows a draft to everyone who can read the post: a recipe that was
     * created in it and has never been published. In a list of posts, the recipe has to be in the post's
     * own content, because the block can belong to the page with the list.
     *
     * @param int $recipe_id Recipe ID.
     * @return bool
     */
    public static function shows_draft( $recipe_id ) {
        $post_id = (int) get_post_meta( $recipe_id, self::META_KEY, true );
        $post    = get_post();
        if ( ! $post_id || ! $post || (int) $post->ID !== $post_id ) {
            return false;
        }

        $is_own_page = is_singular() && get_queried_object_id() === $post_id;
        if ( ! $is_own_page && ! in_array( (int) $recipe_id, \Cooked_Recipes::shown_recipe_ids( $post->post_content ), true ) ) {
            return false;
        }

        $recipe = get_post( $recipe_id );

        return $recipe && 'cp_recipe' === $recipe->post_type && 'draft' === $recipe->post_status && self::is_new( $recipe )
            && \Cooked_Recipes::status_is_readable( $post ) && \Cooked_Recipes::visitor_can_view( $post->ID );
    }

    /**
     * The recipes that content shows in full, or with their ingredients or directions. A part without
     * content does not count: whoever publishes the post would not see that there is a recipe.
     *
     * @param string $content Content.
     * @return int[]
     */
    private static function visible_recipe_ids( $content ) {
        $recipe_ids = [];
        foreach ( \Cooked_Recipes::recipes_in_content( $content ) as $found ) {
            if ( 'recipe' === $found['part'] ) {
                $recipe_ids[] = $found['id'];
            } elseif ( in_array( $found['part'], [ 'ingredients', 'directions' ], true ) ) {
                $settings = get_post_meta( $found['id'], '_recipe_settings', true );
                if ( ! empty( $settings[ $found['part'] ] ) ) {
                    $recipe_ids[] = $found['id'];
                }
            }
        }

        return array_values( array_unique( $recipe_ids ) );
    }

    /**
     * The draft recipes that were created in a post and that it shows.
     *
     * @param \WP_Post $post Post.
     * @return int[]
     */
    private static function own_drafts( $post ) {
        return array_filter(
            self::visible_recipe_ids( $post->post_content ),
            static function ( $recipe_id ) use ( $post ) {
                // Anyone can put any recipe in a post, so only the post it was created in counts.
                return (int) get_post_meta( $recipe_id, self::META_KEY, true ) === (int) $post->ID
                    && 'cp_recipe' === get_post_type( $recipe_id ) && 'draft' === get_post_status( $recipe_id );
            }
        );
    }

    /**
     * Publishes the draft recipes that were created in a post and are still in it, when the post
     * is published. An update of a published post only publishes recipes that are new.
     *
     * @param string   $new_status New post status.
     * @param string   $old_status Old post status.
     * @param \WP_Post $post       Post.
     * @return void
     */
    public static function publish_with_post( $new_status, $old_status, $post ) {
        if ( 'publish' !== $new_status || 'cp_recipe' === $post->post_type ) {
            return;
        }

        $recipe_ids = self::own_drafts( $post );
        if ( 'publish' === $old_status ) {
            // A recipe that someone unpublished stays that way when the post is updated.
            $recipe_ids = array_filter( $recipe_ids, static fn( $recipe_id ) => self::is_new( get_post( $recipe_id ) ) && current_user_can( 'publish_post', $recipe_id ) );
        }
        if ( ! $recipe_ids ) {
            return;
        }

        // Categories and membership rules are saved after the post, some of them in another request.
        if ( \Cooked_Recipes::has_membership_checks() ) {
            $new_ids = array_filter( $recipe_ids, static fn( $recipe_id ) => self::is_new( get_post( $recipe_id ) ) );
            wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::PUBLISH_EVENT, [ $post->ID, array_values( $recipe_ids ), array_values( $new_ids ) ] );
            return;
        }

        self::publish_drafts( $post->ID, $recipe_ids );
    }

    /**
     * Publishes draft recipes of a post, when everyone can read that post.
     *
     * @param int   $post_id    Post ID.
     * @param int[] $recipe_ids Recipe IDs.
     * @param int[] $new_ids    Those that had never been published when the event was scheduled. One
     *                          that was published and unpublished since then stays a draft.
     * @return void
     */
    public static function publish_drafts( $post_id, $recipe_ids, $new_ids = [] ) {
        $post = get_post( $post_id );
        if ( ! $post || ! self::is_open( $post ) ) {
            return;
        }

        foreach ( array_intersect( self::own_drafts( $post ), $recipe_ids ) as $recipe_id ) {
            $recipe = get_post( $recipe_id );
            if ( $recipe && ( self::is_new( $recipe ) || ! in_array( $recipe_id, $new_ids, true ) ) ) {
                self::publish_draft( $recipe );
            }
        }
    }

    /**
     * Publishes a draft recipe and keeps its text as it is stored. WordPress would remove HTML that the
     * current user may not add, and WP-Cron has no user. wp_publish_post() sets no slug and no date.
     *
     * @param \WP_Post $recipe Recipe.
     * @return void
     */
    private static function publish_draft( $recipe ) {
        $stored = wp_slash(
            [
                'post_title'   => $recipe->post_title,
                'post_content' => $recipe->post_content,
                'post_excerpt' => $recipe->post_excerpt,
            ]
        );
        // Only for this save: another plugin can save the recipe again while it is published.
        $keep = static function ( $data, $postarr ) use ( $recipe, $stored, &$keep ) {
            if ( (int) ( $postarr['ID'] ?? 0 ) !== (int) $recipe->ID ) {
                return $data;
            }
            remove_filter( 'wp_insert_post_data', $keep, 1 );

            return array_merge( $data, $stored );
        };
        add_filter( 'wp_insert_post_data', $keep, 1, 2 );

        try {
            wp_update_post(
                [
                    'ID'          => $recipe->ID,
                    'post_status' => 'publish',
                ]
            );
        } finally {
            remove_filter( 'wp_insert_post_data', $keep, 1 );
        }
    }
}
