<?php
/**
 * Roles and Capabilities
 *
 * @package     Cooked
 * @subpackage  Roles
 * @since       1.0.0
 */

namespace Cooked\User;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Roles Class
 *
 * This class handles roles and capabilities.
 *
 * @since 1.0.0
 */
class Roles {

    /**
     * Capabilities the Recipe Editor role needs to edit recipes, which use those of posts.
     */
    const POST_CAPS = [
        'read',
        'edit_posts',
        'edit_others_posts',
        'edit_published_posts',
        'edit_private_posts',
        'publish_posts',
        'read_private_posts',
        'delete_posts',
        'delete_others_posts',
        'delete_published_posts',
        'delete_private_posts',
    ];

    /**
     * Limits the Recipe Editor role to recipes and media.
     */
    public function __construct() {
        add_filter( 'map_meta_cap', [ __CLASS__, 'limit_recipe_editor' ], 10, 4 );
        add_filter( 'wp_insert_post_data', [ __CLASS__, 'limit_post_author' ], 10, 2 );
    }

    /**
     * Keeps Recipe Editors away from other people's posts that are not recipes, because the
     * capabilities of recipes are those of posts. Access from another role stays.
     *
     * @since 2.0.0
     * @param string[] $caps    Capabilities the user needs.
     * @param string   $cap     Capability being checked.
     * @param int      $user_id User ID.
     * @param mixed[]  $args    Arguments of the check, starting with the post ID.
     * @return string[]
     */
    public static function limit_recipe_editor( $caps, $cap, $user_id, $args ) {
        if ( empty( $args[0] ) || ! in_array( $cap, [ 'edit_post', 'edit_page', 'delete_post', 'delete_page', 'read_post', 'read_page' ], true ) ) {
            return $caps;
        }

        $needed = array_intersect( [ 'edit_others_posts', 'delete_others_posts', 'read_private_posts' ], $caps );
        $user   = $needed ? get_userdata( $user_id ) : false;
        if ( ! $user || ! self::is_limited( $user ) ) {
            return $caps;
        }

        $parent_id = wp_is_post_revision( $args[0] );
        if ( in_array( get_post_type( $parent_id ? $parent_id : $args[0] ), self::recipe_editor_post_types(), true ) ) {
            return $caps;
        }

        foreach ( $needed as $needed_cap ) {
            if ( ! self::has_cap_elsewhere( $user, $needed_cap ) ) {
                return [ 'do_not_allow' ];
            }
        }

        return $caps;
    }

    /**
     * Keeps Recipe Editors from saving posts that are not recipes under another user's name:
     * a new post becomes their own and an existing one keeps its author.
     *
     * @since 2.0.0
     * @param mixed[] $data    Slashed post data to save.
     * @param mixed[] $postarr Post data as passed to wp_insert_post().
     * @return mixed[]
     */
    public static function limit_post_author( $data, $postarr ) {
        $user_id   = get_current_user_id();
        $author_id = empty( $postarr['ID'] ) ? $user_id : (int) get_post_field( 'post_author', $postarr['ID'] );
        if ( ! $user_id || (int) $data['post_author'] === $author_id || in_array( $data['post_type'], self::recipe_editor_post_types(), true ) ) {
            return $data;
        }

        // Post types with their own capabilities are not open to the role.
        $post_type = get_post_type_object( $data['post_type'] );
        if ( ! $post_type || 'edit_others_posts' !== $post_type->cap->edit_others_posts ) {
            return $data;
        }

        $user = get_userdata( $user_id );
        if ( $user && self::is_limited( $user ) && ! self::has_cap_elsewhere( $user, 'edit_others_posts' ) ) {
            $data['post_author'] = $author_id;
        }

        return $data;
    }

    /**
     * Whether the limits of the Recipe Editor role apply to a user.
     *
     * @param \WP_User $user User.
     * @return bool
     */
    private static function is_limited( $user ) {
        return in_array( 'cooked_recipe_editor', $user->roles, true ) && ! is_super_admin( $user->ID );
    }

    /**
     * The post types of which the Recipe Editor role can edit other people's posts.
     *
     * @return string[]
     */
    private static function recipe_editor_post_types() {
        /**
         * Filters the post types of which the Recipe Editor role can edit other people's posts.
         *
         * @since 2.0.0
         * @param string[] $post_types Post types.
         */
        return (array) apply_filters( 'cooked_recipe_editor_post_types', array_merge( [ 'cp_recipe', 'attachment' ], \Cooked_Recipe_Meta::post_types() ) );
    }

    /**
     * Whether a user has a capability without the Recipe Editor role.
     *
     * @param \WP_User $user User.
     * @param string   $cap  Capability.
     * @return bool
     */
    private static function has_cap_elsewhere( $user, $cap ) {
        // Holds the user's roles and the capabilities given to this user alone.
        foreach ( array_keys( array_filter( $user->caps ) ) as $name ) {
            $role = 'cooked_recipe_editor' === $name ? null : get_role( $name );
            if ( $cap === $name || ( $role && $role->has_cap( $cap ) ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * The capabilities of the Recipe Editor role, without Cooked's own (see add_caps()).
     *
     * @return array<string, bool>
     */
    private static function recipe_editor_caps() {
        // No unfiltered_html: recipe content is sanitized with wp_kses_post() on save, and raw
        // HTML would also let the role bypass KSES on anything else it can edit. A site that
        // wants it can add it back through this filter.
        return apply_filters(
            'cooked_recipe_editor_caps',
            [
				'manage_categories' => true,
				'upload_files'      => true,
			] + array_fill_keys( self::POST_CAPS, true )
        );
    }

    /**
     * Adds the Recipe Editor role.
     *
     * @return void
     */
    public static function add_roles() {
        $caps = self::recipe_editor_caps();

        add_role( 'cooked_recipe_editor', __( 'Recipe Editor', 'cooked' ), $caps );

        // add_role() leaves an existing role alone, so make its unfiltered_html match the filter:
        // sites created before 2.0 still have the capability.
        $role = get_role( 'cooked_recipe_editor' );
        if ( ! $role ) {
            return;
        }

        $grant_unfiltered_html = ! empty( $caps['unfiltered_html'] );
        if ( $grant_unfiltered_html && ! $role->has_cap( 'unfiltered_html' ) ) {
            $role->add_cap( 'unfiltered_html' );
        } elseif ( ! $grant_unfiltered_html && $role->has_cap( 'unfiltered_html' ) ) {
            $role->remove_cap( 'unfiltered_html' );
        }
    }

    /**
     * Gives an existing Recipe Editor role the post capabilities that versions since June 2024
     * did not grant. A role that can edit posts is left alone, so changes a site made to it stay.
     *
     * @since 2.0.0
     * @return void
     */
    public static function restore_post_caps() {
        $caps = self::recipe_editor_caps();
        $role = get_role( 'cooked_recipe_editor' );
        if ( ! $role || $role->has_cap( 'edit_posts' ) || empty( $caps['edit_posts'] ) ) {
            return;
        }

        foreach ( self::POST_CAPS as $cap ) {
            if ( ! empty( $caps[ $cap ] ) ) {
                $role->add_cap( $cap );
            }
        }
    }

    /**
     * Removes the Recipe Editor role.
     *
     * @return void
     */
    public static function remove_roles() {
        remove_role( 'cooked_recipe_editor' );
    }

    /**
     * Grants the Cooked capabilities to the default roles.
     *
     * @return void
     */
    public static function add_caps() {
        global $wp_roles;

        if ( class_exists( 'WP_Roles' ) ) {
            if ( ! isset( $wp_roles ) ) {
                $wp_roles = new \WP_Roles();
            }
        }

        if ( $wp_roles instanceof \WP_Roles ) {
            $wp_roles->add_cap( 'contributor', 'edit_cooked_recipes' ); // General Edit Recipes.
            $wp_roles->add_cap( 'author', 'edit_cooked_recipes' ); // General Edit Recipes.

            // Editor.
            $wp_roles->add_cap( 'editor', 'edit_cooked_recipes' ); // General Edit Recipes.
            $wp_roles->add_cap( 'editor', 'delete_cooked_recipes' ); // Delete Recipes.

            // Recipe Editor.
            $wp_roles->add_cap( 'cooked_recipe_editor', 'edit_cooked_recipes' ); // General Edit Recipes.
            $wp_roles->add_cap( 'cooked_recipe_editor', 'approve_cooked_recipes' ); // Approve Recipes.
            $wp_roles->add_cap( 'cooked_recipe_editor', 'delete_cooked_recipes' ); // Delete Recipes.
            $wp_roles->add_cap( 'cooked_recipe_editor', 'edit_cooked_default_template' ); // Edit Default Template.

            // Administrator.
            $wp_roles->add_cap( 'administrator', 'edit_cooked_recipes' ); // General Edit Recipes.
            $wp_roles->add_cap( 'administrator', 'edit_cooked_settings' ); // Cooked Settings.
            $wp_roles->add_cap( 'administrator', 'approve_cooked_recipes' ); // Approve Recipes.
            $wp_roles->add_cap( 'administrator', 'delete_cooked_recipes' ); // Delete Recipes.
            $wp_roles->add_cap( 'administrator', 'edit_cooked_default_template' ); // Edit Default Template.
        }
    }

    /**
     * Removes the Cooked capabilities from every role.
     *
     * @return void
     */
    public static function remove_caps() {
        global $wp_roles;

        if ( class_exists( 'WP_Roles' ) ) {
            if ( ! isset( $wp_roles ) ) {
                $wp_roles = new \WP_Roles();
            }
        }

        if ( $wp_roles instanceof \WP_Roles ) {
            $roles = [ 'subscriber', 'contributor', 'author', 'editor', 'cooked_recipe_editor', 'administrator' ];

            foreach ( $roles as $role ) {
                $wp_roles->remove_cap( $role, 'edit_cooked_recipes' ); // General Edit Recipes.
                $wp_roles->remove_cap( $role, 'edit_cooked_settings' ); // Recipe Settings.
                $wp_roles->remove_cap( $role, 'approve_cooked_recipes' ); // Approve Recipes.
                $wp_roles->remove_cap( $role, 'delete_cooked_recipes' ); // Delete Recipes.
                $wp_roles->remove_cap( $role, 'edit_cooked_default_template' ); // Edit Default Template.
            }
        }
    }

    /**
     * Removes capabilities that old versions granted by mistake.
     *
     * @return void
     */
    public static function clean_caps() {
        global $wp_roles;

        if ( class_exists( 'WP_Roles' ) ) {
            if ( ! isset( $wp_roles ) ) {
                $wp_roles = new \WP_Roles();
            }
        }

        if ( $wp_roles instanceof \WP_Roles ) {
            $singular = 'cp_recipe';
            $plural   = 'cp_recipes';
            $roles    = [ 'subscriber', 'contributor', 'author', 'editor', 'cooked_recipe_editor', 'administrator' ];

            foreach ( $roles as $role ) {
                $wp_roles->remove_cap( $role, 'edit_cooked_recipes' ); // General Edit Recipes.
                $wp_roles->remove_cap( $role, 'edit_cooked_settings' ); // Recipe Settings.
                $wp_roles->remove_cap( $role, 'approve_cooked_recipes' ); // Approve Recipes.
                $wp_roles->remove_cap( $role, 'delete_cooked_recipes' ); // Delete Recipes.
                $wp_roles->remove_cap( $role, 'edit_cooked_default_template' ); // Edit Default Template.
                $wp_roles->remove_cap( $role, "edit_{$singular}" );
                $wp_roles->remove_cap( $role, "edit_{$plural}" );
                $wp_roles->remove_cap( $role, "edit_others_{$plural}" );
                $wp_roles->remove_cap( $role, "publish_{$plural}" );
                $wp_roles->remove_cap( $role, "read_{$singular}" );
                $wp_roles->remove_cap( $role, "read_private_{$plural}" );
                $wp_roles->remove_cap( $role, "delete_{$singular}" );
                $wp_roles->remove_cap( $role, "delete_{$plural}" );
                $wp_roles->remove_cap( $role, "delete_private_{$plural}" );
                $wp_roles->remove_cap( $role, "delete_others_{$plural}" );
                $wp_roles->remove_cap( $role, "edit_published_{$plural}" );
                $wp_roles->remove_cap( $role, "edit_private_{$plural}" );
                $wp_roles->remove_cap( $role, "delete_published_{$plural}" );
            }
        }
    }
}
