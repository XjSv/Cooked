<?php
/**
 * Post Types
 *
 * @package     Cooked
 * @subpackage  Post Types
 * @since       1.0.0
 */

namespace Cooked\Recipe;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Public globals shared with Cooked Pro and theme templates.

/**
 * RecipeMeta Class
 *
 * This class handles the Cooked Recipe Meta Box creation.
 *
 * @since 1.0.0
 */
class RecipeMeta {
    /**
     * Recipe settings that hold text or a number. The guest author is from Cooked Pro's
     * front-end submissions.
     */
    const TEXT_KEYS = [
        'content',
        'excerpt',
        'notes',
        'seo_description',
        'post_title',
        'difficulty_level',
        'prep_time',
        'rest_time',
        'cook_time',
        'total_time',
        'hide_step_amounts',
        'cooked_version',
        'guest_name',
        'guest_email',
    ];

    /**
     * Recipe settings that hold a list.
     */
    const LIST_KEYS = [ 'ingredients', 'directions', 'nutrition', 'gallery', 'allergens' ];

    /**
     * Fields of an ingredient or direction that hold text or a number. The URL and description
     * are Cooked Pro's.
     */
    const ITEM_TEXT_KEYS = [
        'name',
        'amount',
        'measurement',
        'sub_name',
        'sub_amount',
        'sub_measurement',
        'url',
        'description',
        'content',
        'image',
        'video',
        'section_heading_name',
        'section_heading_element',
    ];

    /**
     * Registers the recipe editor hooks.
     */
    public function __construct() {
        add_action( 'add_meta_boxes', [ &$this, 'add_recipe_meta_box' ] );
        add_action( 'save_post', [ &$this, 'save_recipe_meta_box' ] );
        add_action( 'admin_notices', [ &$this, 'recipe_embed_shortcode_admin_notice' ] );
    }

    /**
     * Decodes HTML entities until the value stops changing.
     *
     * A value can arrive encoded more than once (for example "&amp;lt;script&amp;gt;").
     * Decoding it once and passing the result to wp_kses_post() leaves "&lt;script&gt;",
     * which a later decode would turn back into a tag. Decode it all here first so KSES
     * sees the real markup. The loop is bounded in case a value never settles.
     *
     * @since 2.0.0
     * @param string $value Submitted value.
     * @return string
     */
    private static function decode_html_entities( $value ) {
        $value    = (string) $value;
        $previous = null;
        $guard    = 0;

        while ( $value !== $previous && $guard < 10 ) {
            $previous = $value;
            $value    = wp_specialchars_decode( $value, ENT_QUOTES );
            ++$guard;
        }

        return $value;
    }

    /**
     * The post types that get the Cooked Settings box (filterable; recipes by default).
     *
     * @since 2.0.0
     * @return string[]
     */
    public static function post_types() {
        return (array) apply_filters(
            'cooked_recipe_metabox_post_types',
            apply_filters( 'cp_recipe_metabox_post_types', [ 'cp_recipe' ] ) // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Legacy public hook.
        );
    }

    /**
     * The top-level keys a saved recipe keeps; meta_cleanup() drops any other submitted key.
     * Add-ons that store their own fields in _recipe_settings add them through the filter.
     *
     * @since 2.0.0
     * @return string[]
     */
    public static function allowed_keys() {
        return (array) apply_filters( 'cooked_recipe_settings_keys', array_merge( self::TEXT_KEYS, self::LIST_KEYS ) );
    }

    /**
     * Plain text from a value that may hold HTML, however many times its entities are encoded.
     * Decodes and strips until nothing changes, so no later decode can turn what is left back
     * into a tag (e.g. "&amp;lt;a&amp;gt;").
     *
     * @since 2.0.0
     * @param string $value Submitted value.
     * @return string
     */
    public static function strip_all_html( $value ) {
        $value = (string) $value;
        for ( $i = 0; $i < 10; $i++ ) {
            $stripped = wp_strip_all_tags( html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
            if ( $stripped === $value ) {
                break;
            }
            $value = $stripped;
        }
        return $value;
    }

    /**
     * Removes values of a type Cooked cannot use, such as text in place of the ingredients or a
     * list in place of an ingredient's name. An add-on's own fields stay as they are.
     *
     * @since 2.0.0
     * @param mixed $recipe_settings Recipe settings.
     * @return array<string, mixed>
     */
    public static function with_valid_types( $recipe_settings ) {
        if ( ! is_array( $recipe_settings ) ) {
            return [];
        }

        foreach ( self::LIST_KEYS as $key ) {
            if ( isset( $recipe_settings[ $key ] ) && ! is_array( $recipe_settings[ $key ] ) ) {
                unset( $recipe_settings[ $key ] );
            }
        }

        $recipe_settings = self::without_nested( $recipe_settings, self::TEXT_KEYS );

        foreach ( [ 'nutrition', 'allergens' ] as $list ) {
            if ( isset( $recipe_settings[ $list ] ) ) {
                $recipe_settings[ $list ] = array_filter( $recipe_settings[ $list ], 'is_scalar' );
            }
        }

        foreach ( [ 'ingredients', 'directions' ] as $list ) {
            if ( isset( $recipe_settings[ $list ] ) ) {
                foreach ( array_filter( $recipe_settings[ $list ], 'is_array' ) as $key => $item ) {
                    $recipe_settings[ $list ][ $key ] = self::without_nested( $item, self::ITEM_TEXT_KEYS );
                }
                $recipe_settings[ $list ] = array_filter( $recipe_settings[ $list ], 'is_array' );
            }
        }

        return $recipe_settings;
    }

    /**
     * Removes the given fields where they hold a list instead of text.
     *
     * @since 2.0.0
     * @param array<string, mixed> $values Values.
     * @param string[]             $keys   Fields that hold text.
     * @return array<string, mixed>
     */
    private static function without_nested( $values, $keys ) {
        return array_diff_key( $values, array_filter( array_intersect_key( $values, array_flip( $keys ) ), 'is_array' ) );
    }

    /**
     * Sanitizes the recipe settings submitted from the editor.
     *
     * @param array<string, mixed> $recipe_settings Submitted recipe settings.
     * @return array<string, mixed>
     */
    public static function meta_cleanup( $recipe_settings ) {
        global $_cooked_settings;
        $_recipe_settings = [];
        $recipe_settings  = self::with_valid_types( $recipe_settings );

        $wp_editor_roles_allowed = false;
        if ( is_user_logged_in() ) {
            $user                    = wp_get_current_user();
            $user_roles              = $user->roles;
            $wp_editor_roles_allowed = isset( $_cooked_settings['recipe_wp_editor_roles'] ) && ! empty( array_intersect( $user_roles, $_cooked_settings['recipe_wp_editor_roles'] ) ) ? true : false;
        }

        $allowed_keys = self::allowed_keys();

        if ( ! empty( $recipe_settings ) ) {
            foreach ( $recipe_settings as $key => $val ) {
                if ( ! in_array( $key, $allowed_keys, true ) ) {
                    continue;
                }
                if ( ! is_array( $val ) ) {
                    if ( 'content' === $key || 'excerpt' === $key || 'notes' === $key ) {
                        if ( $wp_editor_roles_allowed ) {
                            // Decode every entity layer first so wp_kses_post sees its actual tags.
                            $decoded_val              = self::decode_html_entities( $val );
                            $_recipe_settings[ $key ] = wp_kses_post( $decoded_val );
                        } else {
                            $_recipe_settings[ $key ] = self::strip_all_html( $val );
                        }
                    } elseif ( 'seo_description' === $key ) {
                        $decoded_val              = self::decode_html_entities( $val );
                        $_recipe_settings[ $key ] = wp_strip_all_tags( $decoded_val );
                    } elseif ( in_array( $key, [ 'prep_time', 'rest_time', 'cook_time', 'total_time' ], true ) ) {
                        $minutes                  = \Cooked_Measurements::normalize_minutes( $val );
                        $_recipe_settings[ $key ] = $minutes ? $minutes : '';
                    } elseif ( 'post_title' === $key ) {
                            // Decode every entity layer first so wp_kses_post sees its actual tags.
                            $decoded_val              = self::decode_html_entities( $val );
                            $_recipe_settings[ $key ] = wp_kses_post( $decoded_val );
					} else {
						$_recipe_settings[ $key ] = \Cooked_Functions::sanitize_text_field( $val );
                    }
                } elseif ( ! empty( $val ) ) {
                    $clean = self::clean_values( $val, $key, 1, $wp_editor_roles_allowed );
                    if ( ! empty( $clean ) ) {
                        $_recipe_settings[ $key ] = $clean;
                    }
                }
            }
        }

        return $_recipe_settings;
    }

    /**
     * Limits submitted settings to what the current user may set: images and videos they can read (or
     * already in the recipe), and the guest author's details only for users who edit others' posts.
     * Stored values of fields the editor did not show are kept.
     *
     * @since 2.0.0
     * @param array<string, mixed> $recipe_settings Sanitized recipe settings.
     * @param mixed                $stored          The recipe's stored settings.
     * @return array<string, mixed>
     */
    private static function keep_permitted_values( $recipe_settings, $stored ) {
        $stored = is_array( $stored ) ? $stored : [];

        if ( ! current_user_can( 'edit_others_posts' ) ) {
            unset( $recipe_settings['guest_name'], $recipe_settings['guest_email'] );
        }

        // The editor does not always show these fields (guest author: Cooked Pro only; SEO description: meta tags on; step amounts: its setting on).
        foreach ( [ 'guest_name', 'guest_email', 'seo_description', 'hide_step_amounts' ] as $key ) {
            if ( ! isset( $recipe_settings[ $key ] ) && isset( $stored[ $key ] ) ) {
                $recipe_settings[ $key ] = $stored[ $key ];
            }
        }

        $stored_directions = isset( $stored['directions'] ) && is_array( $stored['directions'] ) ? $stored['directions'] : [];
        $stored_items      = isset( $stored['gallery']['items'] ) && is_array( $stored['gallery']['items'] ) ? $stored['gallery']['items'] : [];
        $stored_ids        = [
            'image' => array_merge( array_column( $stored_directions, 'image' ), $stored_items ),
            'video' => array_column( $stored_directions, 'video' ),
        ];

        $allowed = function ( $id, $type = 'image' ) use ( $stored_ids ) {
            $id = is_scalar( $id ) ? absint( $id ) : 0;
            return $id && ( in_array( $id, array_map( 'absint', array_filter( $stored_ids[ $type ], 'is_scalar' ) ), true ) || ( ( 'image' === $type ? \Cooked_Functions::attachment_is_image( $id ) : wp_attachment_is( $type, $id ) ) && current_user_can( 'read_post', $id ) ) );
        };

        if ( isset( $recipe_settings['gallery']['items'] ) ) {
            $recipe_settings['gallery']['items'] = array_values( array_filter( (array) $recipe_settings['gallery']['items'], $allowed ) );
        }

        if ( isset( $recipe_settings['directions'] ) && is_array( $recipe_settings['directions'] ) ) {
            foreach ( $recipe_settings['directions'] as $key => $direction ) {
                foreach ( [ 'image', 'video' ] as $type ) {
                    if ( ! empty( $direction[ $type ] ) && ! $allowed( $direction[ $type ], $type ) ) {
                        $recipe_settings['directions'][ $key ][ $type ] = '';
                    }
                }
            }
        }

        return $recipe_settings;
    }

    /**
     * Sanitizes a nested recipe setting (ingredients, directions, nutrition, gallery...), up to
     * four levels deep. Keys go through sanitize_key(). A step's or ingredient's text keeps HTML
     * for the editor roles (wp_kses_post) and is stripped to plain text for everyone else; every
     * other value is a text field. Empty arrays are left out.
     *
     * @since 2.0.0
     * @param array<mixed> $values  Submitted values.
     * @param string       $setting Top-level setting key, e.g. "directions".
     * @param int          $depth   1 for the setting's own items.
     * @param bool         $html    Whether the user may store HTML.
     * @return array<string, mixed>
     */
    private static function clean_values( $values, $setting, $depth, $html ) {
        $clean = [];

        foreach ( $values as $key => $value ) {
            $key = sanitize_key( (string) $key );

            if ( is_array( $value ) ) {
                if ( $depth < 4 && ! empty( $value ) ) {
                    $nested = self::clean_values( $value, $setting, $depth + 1, $html );
                    if ( ! empty( $nested ) ) {
                        $clean[ $key ] = $nested;
                    }
                }
                continue;
            }

            if ( 2 === $depth && self::is_rich_text( $setting, $key ) ) {
                // Decode every entity layer first so wp_kses_post sees its actual tags.
                $clean[ $key ] = $html ? wp_kses_post( self::decode_html_entities( $value ) ) : self::strip_all_html( (string) $value );
            } else {
                $clean[ $key ] = \Cooked_Functions::sanitize_text_field( $value );
            }
        }

        return $clean;
    }

    /**
     * Whether a field of an ingredient or direction (or any item's "content") is rich text.
     *
     * @since 2.0.0
     * @param string $setting Top-level setting key.
     * @param string $field   Field key inside one item.
     * @return bool
     */
    private static function is_rich_text( $setting, $field ) {
        if ( 'content' === $field ) {
            return true;
        }
        if ( 'ingredients' === $setting ) {
            return in_array( $field, [ 'name', 'section_heading_name', 'section_heading_element' ], true );
        }
        if ( 'directions' === $setting ) {
            return in_array( $field, [ 'section_heading_name', 'section_heading_element' ], true );
        }
        return false;
    }

    /**
     * Renders the recipe text that is stored as the post content.
     *
     * Shortcodes inside the recipe's own text are left out: they would run as the user who
     * saves the recipe, and their output would be stored. The steps get no ingredient amounts,
     * which depend on the servings.
     *
     * @since 2.0.0
     * @param string               $template Content with Cooked's shortcodes.
     * @param array<string, mixed> $settings Recipe settings.
     * @return string
     * @throws \Throwable Any error while the recipe is rendered.
     */
    public static function render_seo_content( $template, $settings ) {
        global $recipe_settings;

        $previous_recipe_settings = $recipe_settings;
        $buffer_level             = ob_get_level();

        try {
            // The shortcodes read this global and fall back to another recipe when it is empty.
            $recipe_settings                      = self::without_shortcodes( $settings );
            $recipe_settings['hide_step_amounts'] = '1';
            return do_shortcode( $template );
        } catch ( \Throwable $e ) {
            // A shortcode that throws leaves its output buffer open, which would end up in an AJAX answer.
            while ( ob_get_level() > $buffer_level && ob_end_clean() ) {
                continue;
            }
            throw $e;
        } finally {
            $recipe_settings = $previous_recipe_settings;
        }
    }

    /**
     * Removes shortcodes from recipe text, except Cooked's timers. An enclosed text stays.
     *
     * Other text in square brackets gets round ones: a plugin may register that shortcode later.
     *
     * @since 2.0.0
     * @param mixed $value Text, or an array of recipe settings.
     * @return mixed
     */
    public static function without_shortcodes( $value ) {
        global $shortcode_tags;

        if ( is_array( $value ) ) {
            return array_map( [ __CLASS__, 'without_shortcodes' ], $value );
        }

        if ( ! is_string( $value ) || ! is_array( $shortcode_tags ) || ! preg_match( '/\[|&#(?:0*91|x0*5b);/i', $value ) ) {
            return $value;
        }

        $tags   = $shortcode_tags;
        $timers = 'cooked-timer';
        if ( isset( $tags['timer'], $tags['cooked-timer'] ) && $tags['timer'] === $tags['cooked-timer'] ) {
            $timers .= '|timer';
            unset( $tags['timer'] );
        }
        unset( $tags['cooked-timer'] );

        // Not strip_shortcodes(): it skips the ones inside HTML tags and drops an enclosed text.
        // In groups: PCRE refuses a pattern with thousands of names.
        $patterns = [];
        foreach ( array_chunk( array_keys( $tags ), 200 ) as $names ) {
            $patterns[] = '/\[\/?(?:' . implode( '|', array_map( 'preg_quote', $names, array_fill( 0, count( $names ), '/' ) ) ) . ')(?![\w-])[^\]]*\]/';
        }

        // A bracket that can start a shortcode name, unless the name is a timer's.
        $unknown = '\[(?!\/?(?:' . $timers . ')(?![\w-]))(?=\/?[^\x00-\x20\[\]<>&\/=(])';

        // Removing a shortcode or a disallowed tag can leave another shortcode, so repeat until nothing changes.
        for ( $i = 0; $i < 10; $i++ ) {
            $text = (string) preg_replace( [ '/&#(?:0*91|x0*5b);/i', '/&#(?:0*93|x0*5d);/i' ], [ '[', ']' ], wp_kses_no_null( $value, [ 'slash_zero' => 'keep' ] ) );
            $text = false !== strpos( $text, '<' ) ? wp_kses_post( $text ) : $text;
            $text = (string) preg_replace( $patterns, '', $text );
            if ( $text === $value ) {
                // One pair inside is allowed, such as a timer. Deeper ones take another pass.
                for ( $depth = 0, $count = 1; $depth < 10 && $count > 0; $depth++ ) {
                    $text = (string) preg_replace( '/' . $unknown . '((?:[^\[\]]++|\[[^\[\]]*+\])*+)\]/', '($1)', $text, -1, $count );
                }
                return (string) preg_replace( '/' . $unknown . '/', '(', $text );
            }
            $value = $text;
        }

        return str_replace( '[', '(', $value );
    }

    /**
     * Adds the meta box container.
     *
     * @param string $post_type Current post type.
     * @return void
     */
    public function add_recipe_meta_box( $post_type ) {
        // Limit meta box to Cooked Recipes.
        if ( in_array( $post_type, self::post_types(), true ) ) {
            add_meta_box( 'cooked_recipe_settings', __( 'Cooked Settings', 'cooked' ), [ &$this, 'render_recipe_meta_box' ], $post_type, 'normal', 'high' );
            add_filter( 'get_user_option_meta-box-order_' . $post_type, [ __CLASS__, 'keep_meta_box_in_main_column' ] );
        }
    }

    /**
     * Moves the Cooked Settings box out of a saved sidebar position: it is too wide for the
     * sidebar. The editor script also stops it being dragged or moved there.
     *
     * @since 2.0.0
     * @param array<string, string>|false $order Saved box order, context => comma-separated IDs.
     * @return array<string, string>|false
     */
    public static function keep_meta_box_in_main_column( $order ) {
        if ( ! is_array( $order ) || empty( $order['side'] ) ) {
            return $order;
        }

        $side = explode( ',', $order['side'] );
        if ( ! in_array( 'cooked_recipe_settings', $side, true ) ) {
            return $order;
        }

        $order['side']   = implode( ',', array_diff( $side, [ 'cooked_recipe_settings' ] ) );
        $normal          = isset( $order['normal'] ) && '' !== $order['normal'] ? explode( ',', $order['normal'] ) : [];
        $order['normal'] = implode( ',', array_merge( [ 'cooked_recipe_settings' ], $normal ) );

        return $order;
    }

    /**
     * Save the meta when the post is saved.
     *
     * @param int $post_id The ID of the post being saved.
     * @return void
     */
    public function save_recipe_meta_box( $post_id ) {
        /*
         * We need to verify this came from the our screen and with proper authorization,
         * because save_post can be triggered at other times.
         */

        // Check if our nonce is set.
        if ( ! isset( $_POST['cooked_recipe_custom_box_nonce'] ) || ! is_string( $_POST['cooked_recipe_custom_box_nonce'] ) ) {
			return;
        }

        $nonce = wp_unslash( $_POST['cooked_recipe_custom_box_nonce'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Verify nonce after unslash; do not sanitize_text_field a nonce.
        if ( ! wp_verify_nonce( $nonce, 'cooked_recipe_custom_box' ) ) {
			return;
        }

        /*
         * If this is an autosave, our form has not been submitted,
         * so we don't want to do anything.
         */
        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
        }

        // Only the post types with the box, and only a post this user can edit (edit_cooked_recipes
        // is a general capability, so it says nothing about this post).
        if ( ! in_array( get_post_type( $post_id ), self::post_types(), true ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
        }

        if ( isset( $_POST['_cooked_template'] ) && is_string( $_POST['_cooked_template'] ) ) {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only the key of an existing template is saved; sanitize_text_field() would strip percent-encoded keys.
            Templates::set_for_recipe( $post_id, wp_unslash( $_POST['_cooked_template'] ) );
        }

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized in save_settings().
        $this->save_settings( $post_id, isset( $_POST['_recipe_settings'] ) ? wp_unslash( $_POST['_recipe_settings'] ) : [] );
    }

    /**
     * Sanitizes and saves recipe settings, and updates the post's excerpt and content from them.
     *
     * Checks which images and author details the current user may set, but not whether the user
     * may edit the recipe: the caller does that.
     *
     * @since 2.0.0
     * @param int                  $post_id   Recipe ID.
     * @param array<string, mixed> $submitted Unslashed recipe settings.
     * @param bool                 $partial   Whether stored settings that are not submitted stay as they are.
     * @return void
     */
    public function save_settings( $post_id, $submitted, $partial = false ) {
        global $recipe_settings;

        $recipe_settings = self::meta_cleanup( $submitted );
        $stored_settings = get_post_meta( $post_id, '_recipe_settings', true );
        if ( $partial && is_array( $stored_settings ) ) {
            $recipe_settings += array_diff_key( $stored_settings, $submitted );
        }
        $recipe_settings = self::keep_permitted_values( $recipe_settings, $stored_settings );

        // While the recipe follows a template, its own layout stays as it is stored.
        if ( Templates::for_recipe( $post_id ) ) {
            unset( $recipe_settings['content'] );
            if ( isset( $stored_settings['content'] ) ) {
                $recipe_settings['content'] = $stored_settings['content'];
            }
        }

        if ( isset( $recipe_settings['content'] ) ) {
            $recipe_settings['content'] = str_replace( [ "\r\n", "\r" ], "\n", $recipe_settings['content'] );
        }
        if ( isset( $recipe_settings['excerpt'] ) ) {
            $recipe_settings['excerpt'] = str_replace( [ "\r\n", "\r" ], "\n", $recipe_settings['excerpt'] );
        }
        if ( isset( $recipe_settings['notes'] ) ) {
            $recipe_settings['notes'] = str_replace( [ "\r\n", "\r" ], "\n", $recipe_settings['notes'] );
        }
        if ( isset( $recipe_settings['seo_description'] ) ) {
            $recipe_settings['seo_description'] = str_replace( [ "\r\n", "\r" ], "\n", $recipe_settings['seo_description'] );
        }

        // Ingredients: each one's substitutes as a list, the first also in the pre-2.0 fields.
        if ( isset( $recipe_settings['ingredients'] ) && is_array( $recipe_settings['ingredients'] ) ) {
            foreach ( $recipe_settings['ingredients'] as $key => $ingredient ) {
                if ( is_array( $ingredient ) && ! isset( $ingredient['section_heading_name'] ) ) {
                    $recipe_settings['ingredients'][ $key ] = \Cooked_Recipes::with_substitutions( $ingredient, \Cooked_Recipes::ingredient_substitutions( $ingredient ) );
                }
            }
        }

        // Directions.
        if ( isset( $recipe_settings['directions'] ) ) {
            foreach ( $recipe_settings['directions'] as $key => $direction ) {
                if ( isset( $direction['content'] ) ) {
                    $recipe_settings['directions'][ $key ]['content'] = str_replace( [ "\r\n", "\r" ], "\n", $direction['content'] );
                }
            }
        }

        // Update the recipe settings meta field.
        update_post_meta( $post_id, '_recipe_settings', wp_slash( $recipe_settings ) );
        $recipe_excerpt = isset( $recipe_settings['excerpt'] ) && $recipe_settings['excerpt'] ? $recipe_settings['excerpt'] : get_the_title( $post_id );

        // The settings are saved already, so an error in a shortcode only keeps the old post content.
        try {
            $seo_content = apply_filters( 'cooked_seo_recipe_content', '<h2>' . wp_kses_post( self::without_shortcodes( $recipe_excerpt ) ) . '</h2><h3>' . __( 'Ingredients', 'cooked' ) . '</h3>[cooked-ingredients checkboxes=false]<h3>' . __( 'Directions', 'cooked' ) . '</h3>[cooked-directions numbers=false]' );
            $seo_content = self::render_seo_content( $seo_content, $recipe_settings );
        } catch ( \Throwable $e ) {
            $seo_content = null;
            if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                error_log( sprintf( 'Cooked: Could not render the post content of recipe %d: %s', $post_id, $e->getMessage() ) );
            }
        }

        // Unhook this function so it doesn't loop infinitely.
        remove_action( 'save_post', [ &$this, 'save_recipe_meta_box' ] );

        try {
            // Update the post, which calls save_post again. Integrations such as Elementor can
            // opt out through the cooked_should_update_post_content filter.
            $should_update_content = apply_filters( 'cooked_should_update_post_content', true, $post_id );
            if ( $should_update_content && null !== $seo_content ) {
                wp_update_post(
                    [
                        'ID'           => $post_id,
                        'post_excerpt' => wp_slash( $recipe_excerpt ),
                        'post_content' => wp_slash( $seo_content ),
                    ]
                );
            } else {
                wp_update_post(
                    [
                        'ID'           => $post_id,
                        'post_excerpt' => wp_slash( $recipe_excerpt ),
                    ]
                );
            }
        } finally {
            // Re-hook this function, also when another plugin's callback throws.
            add_action( 'save_post', [ &$this, 'save_recipe_meta_box' ] );
        }
    }

    /**
     * Warns in the editor when a recipe embeds itself.
     *
     * @return void
     */
    public function recipe_embed_shortcode_admin_notice() {
        $screen = get_current_screen();
        if ( ! $screen || 'cp_recipe' !== $screen->post_type || 'post' !== $screen->base ) {
            return;
        }

        global $post;
        if ( ! $post || ! isset( $post->ID ) ) {
            return;
        }

        $recipe_settings = get_post_meta( $post->ID, '_recipe_settings', true );
        $template        = Templates::for_recipe( $post->ID );
        if ( $template && is_array( $recipe_settings ) ) {
            $recipe_settings['content'] = $template['content'];
        }

        if ( ! \Cooked_Recipes::settings_have_self_recipe_embed_shortcode( $recipe_settings, $post->ID ) ) {
            return;
        }

        $shortcode = '[cooked-recipe id="' . intval( $post->ID ) . '"]';

        printf(
            '<div class="notice notice-warning is-dismissible"><p>%s</p></div>',
            wp_kses_post(
                sprintf(
                    /* translators: %s: recipe embed shortcode */
                    __( 'This recipe is set up to include itself in the Recipe Template (containing shortcode %s), which can break the page. Remove the embed that references this same recipe.', 'cooked' ),
                    '<code>' . esc_html( $shortcode ) . '</code>'
                )
            )
        );
    }

    /**
     * Render Meta Box content.
     *
     * @return void
     */
    public function render_recipe_meta_box() {
        global $post;

        /*
         * Output the recipe meta fields
         * @since 1.0.0
         */
        do_action( 'cooked_recipe_fields', $post->ID );

        // Add an nonce field so we can check for it later.
        wp_nonce_field( 'cooked_recipe_custom_box', 'cooked_recipe_custom_box_nonce' );
    }

    /**
     * Registers the script of the Bulk Add modal, shared with Cooked Pro's submit form.
     *
     * @since 2.0.0
     * @return void
     */
    public static function register_bulk_add_script() {
        $min = COOKED_DEV ? '' : '.min';

        wp_register_script( 'cooked-bulk-add', COOKED_URL . 'assets/js/cooked-bulk-add' . $min . '.js', [ 'jquery' ], COOKED_VERSION, true );
        wp_localize_script(
            'cooked-bulk-add',
            'cooked_bulk_add_js_vars',
            [
                'ajax_url'                              => admin_url( 'admin-ajax.php' ),
                'cooked_bulk_add_nonce'                 => wp_create_nonce( 'cooked_bulk_add' ),
                'i18n_range_not_supported'              => __( 'Ranges are not supported as an amount. Enter one amount (e.g. 2) and put the range in the item name.', 'cooked' ),
                'i18n_bulk_add_ingredients'             => __( 'Bulk Add Ingredients', 'cooked' ),
                'i18n_bulk_add_directions'              => __( 'Bulk Add Directions', 'cooked' ),
                'i18n_bulk_add_placeholder_ingredients' => __( "2 cups flour\n1 tsp salt\n1/2 cup sugar\n3 large eggs", 'cooked' ),
                'i18n_bulk_add_placeholder_directions'  => __( "Preheat oven to 350°F.\nMix dry ingredients together.\nAdd wet ingredients and stir.", 'cooked' ),
                'i18n_bulk_add_section_heading'         => __( 'Section heading', 'cooked' ),
                'i18n_bulk_add_parsing'                 => __( 'Parsing...', 'cooked' ),
                'i18n_bulk_add_submit_ingredients'      => __( 'Add Ingredients', 'cooked' ),
                'i18n_bulk_add_submit_directions'       => __( 'Add Directions', 'cooked' ),
                'i18n_bulk_add_amount'                  => __( 'Amount', 'cooked' ),
                'i18n_bulk_add_unit'                    => __( 'Measurement', 'cooked' ),
                'i18n_bulk_add_name'                    => __( 'Item', 'cooked' ),
                'i18n_bulk_add_heading_line_label'      => __( 'Heading text', 'cooked' ),
            ]
        );
    }

    /**
     * Prints the Bulk Add modal for ingredients and directions.
     *
     * @return void
     */
    public static function bulk_add_modal() {
        // Frontend submit form uses cooked-button + the colours stylesheet; wp-admin uses core .button styles.
        if ( is_admin() ) {
            $bulk_cancel_class = 'button cooked-bulk-add-cancel';
            $bulk_submit_class = 'button button-primary cooked-bulk-add-submit';
        } else {
            $bulk_cancel_class = 'cooked-button cooked-secondary-button cooked-bulk-add-cancel';
            $bulk_submit_class = 'cooked-button cooked-bulk-add-submit';
        }
        ?>
        <div id="cooked-bulk-add-overlay" class="cooked-bulk-add-overlay" style="display:none;">
            <div class="cooked-bulk-add-modal" role="dialog" aria-modal="true" aria-labelledby="cooked-bulk-add-title">
                <div class="cooked-bulk-add-header">
                    <h2 id="cooked-bulk-add-title"></h2>
                    <button type="button" class="cooked-bulk-add-close" aria-label="<?php esc_attr_e( 'Close', 'cooked' ); ?>"><i class="cooked-icon cooked-icon-close" aria-hidden="true"></i></button>
                </div>
                <div class="cooked-bulk-add-body">
                    <p class="cooked-bulk-add-help"><?php esc_html_e( 'Enter one item per line. Use the checkboxes below to mark section headings.', 'cooked' ); ?></p>
                    <textarea id="cooked-bulk-add-textarea" rows="8" placeholder=""></textarea>
                    <div id="cooked-bulk-add-preview" class="cooked-bulk-add-preview" style="display:none;" data-bulk-type="">
                        <p class="cooked-bulk-add-preview-label"><strong><?php esc_html_e( 'Preview', 'cooked' ); ?></strong></p>
                        <div id="cooked-bulk-add-preview-list" class="cooked-bulk-add-preview-list"></div>
                        <p class="cooked-bulk-add-preview-notice cooked-bulk-add-preview-notice-ingredients" role="note">
                            <span class="cooked-bulk-add-preview-notice-mark" aria-hidden="true">*</span>
                            <span class="cooked-bulk-add-preview-notice-text"><?php echo esc_html__( 'Please review the parsed fields before adding. Automatic parsing may misread amounts. Ranges such as 2-3 are not supported as an amount and stay in the item name.', 'cooked' ); ?></span>
                        </p>
                    </div>
                </div>
                <div class="cooked-bulk-add-footer">
                    <button type="button" class="<?php echo esc_attr( $bulk_cancel_class ); ?>"><?php esc_html_e( 'Cancel', 'cooked' ); ?></button>
                    <button type="button" class="<?php echo esc_attr( $bulk_submit_class ); ?>" disabled></button>
                    <span class="cooked-bulk-add-spinner spinner" style="display:none;"></span>
                </div>
                <input type="hidden" id="cooked-bulk-add-type" value="">
            </div>
        </div>
        <?php
    }
}
