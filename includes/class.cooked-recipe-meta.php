<?php
/**
 * Post Types
 *
 * @package     Cooked
 * @subpackage  Post Types
 * @since       1.0.0
*/

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Cooked_Recipe_Meta Class
 *
 * This class handles the Cooked Recipe Meta Box creation.
 *
 * @since 1.0.0
 */
class Cooked_Recipe_Meta {
    function __construct() {
        add_action( 'add_meta_boxes', [&$this, 'add_recipe_meta_box'] );
        add_action( 'save_post', [&$this, 'save_recipe_meta_box'] );
        add_action( 'admin_notices', [&$this, 'recipe_embed_shortcode_admin_notice'] );
    }

    private static function decode_html_entities( $value ) {
        $value = (string) $value;
        $previous = null;
        $guard = 0;

        while ( $value !== $previous && $guard < 10 ) {
            $previous = $value;
            $value = wp_specialchars_decode( $value, ENT_QUOTES );
            $guard++;
        }

        return $value;
    }

    public static function meta_cleanup( $recipe_settings ) {
        global $_cooked_settings;
        $_recipe_settings = [];

        $wp_editor_roles_allowed = false;
        if ( is_user_logged_in() ) {
            $user = wp_get_current_user();
            $user_roles = $user->roles;
            $wp_editor_roles_allowed = isset( $_cooked_settings['recipe_wp_editor_roles'] ) && ! empty( array_intersect( $user_roles, $_cooked_settings['recipe_wp_editor_roles'] ) ) ? true : false;
        }

        if (!empty($recipe_settings)) {
            foreach ($recipe_settings as $key => $val) {
                if (!is_array($val)) {
                    if ( $key === "content" || $key === "excerpt" || $key === "notes" ) {
                        if ($wp_editor_roles_allowed) {
                            $decoded_val = self::decode_html_entities( $val );
                            $_recipe_settings[$key] = wp_kses_post( $decoded_val );
                        } else {
                            $decoded_val = self::decode_html_entities( $val );
                            $_recipe_settings[$key] = wp_strip_all_tags( $decoded_val );
                        }
                    } elseif ( $key === 'seo_description' ) {
                        $decoded_val = self::decode_html_entities( $val );
                        $_recipe_settings[ $key ] = wp_strip_all_tags( $decoded_val );
                    } elseif ( in_array( $key, [ 'prep_time', 'rest_time', 'cook_time', 'total_time' ], true ) ) {
                        $minutes = Cooked_Measurements::normalize_minutes( $val );
                        $_recipe_settings[ $key ] = $minutes ? $minutes : '';
                    } else {
                        if ($key === "post_title") {
                            $decoded_val = self::decode_html_entities( $val );
                            $_recipe_settings[$key] = wp_kses_post( $decoded_val );
                        } else {
                            $_recipe_settings[$key] = Cooked_Functions::sanitize_text_field( $val );
                        }
                    }
                } else {
                    foreach ($val as $subkey => $subval) {
                        if (!is_array($subval)) {
                            $_recipe_settings[$key][$subkey] = Cooked_Functions::sanitize_text_field($subval);
                        } else {
                            foreach ( $subval as $sub_subkey => $sub_subval ) {
                                if ( !is_array($sub_subval) ) {
                                    if (
                                        // For content keys: allow 'content'
                                        ($sub_subkey === 'content') ||
                                        // For ingredients: allow 'name' and section heading fields
                                        ($key === 'ingredients' && ($sub_subkey === 'name' || $sub_subkey === 'section_heading_name' || $sub_subkey === 'section_heading_element')) ||
                                        // For directions: allow 'content' and section heading fields
                                        ($key === 'directions' && ($sub_subkey === 'content' || $sub_subkey === 'section_heading_name' || $sub_subkey === 'section_heading_element'))
                                    ) {
                                        if ($wp_editor_roles_allowed) {
                                            $decoded_sub_subval = self::decode_html_entities( $sub_subval );
                                            $_recipe_settings[$key][$subkey][$sub_subkey] = wp_kses_post( $decoded_sub_subval );
                                        } else {
                                            $decoded_sub_subval = self::decode_html_entities( $sub_subval );
                                            $_recipe_settings[$key][$subkey][$sub_subkey] = wp_strip_all_tags( $decoded_sub_subval );
                                        }
                                    } else {
                                        $_recipe_settings[$key][$subkey][$sub_subkey] = Cooked_Functions::sanitize_text_field( $sub_subval );
                                    }
                                } else {
                                    foreach ($sub_subval as $sub_sub_subkey => $sub_sub_subval) {
                                        if (!is_array($sub_sub_subval)) {
                                            $_recipe_settings[$key][$subkey][$sub_subkey][$sub_sub_subkey] = Cooked_Functions::sanitize_text_field($sub_sub_subval);
                                        } else {
                                            foreach ($sub_sub_subval as $sub_sub_sub_subkey => $sub_sub_sub_subval) {
                                                $_recipe_settings[$key][$subkey][$sub_subkey][$sub_sub_subkey][$sub_sub_sub_subkey] = Cooked_Functions::sanitize_text_field($sub_sub_sub_subval);
                                            }
                                        }
                                    }
                                }
                            }
                        }
                    }
                }
            }
        }

        return $_recipe_settings;
    }

    /**
     * Adds the meta box container.
     */
    public function add_recipe_meta_box( $post_type ) {
        // Limit meta box to Cooked Recipes.
        $post_types = apply_filters(
            'cooked_recipe_metabox_post_types',
            apply_filters( 'cp_recipe_metabox_post_types', [ 'cp_recipe' ] )
        );

        if ( in_array( $post_type, $post_types ) ) {
            add_meta_box( 'cooked_recipe_settings', __( 'Cooked Settings', 'cooked' ), [&$this, 'render_recipe_meta_box'], $post_type, 'normal', 'high' );
        }
    }

    /**
     * Save the meta when the post is saved.
     *
     * @param int $post_id The ID of the post being saved.
     */
    public function save_recipe_meta_box( $post_id ) {

        /*
         * We need to verify this came from the our screen and with proper authorization,
         * because save_post can be triggered at other times.
         */

        // Check if our nonce is set.
        if ( !isset( $_POST['cooked_recipe_custom_box_nonce'] ) ) return $post_id;

        $nonce = wp_unslash( $_POST['cooked_recipe_custom_box_nonce'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Verify nonce after unslash; do not sanitize_text_field a nonce.
        if ( ! wp_verify_nonce( $nonce, 'cooked_recipe_custom_box' ) ) return $post_id;

        /*
         * If this is an autosave, our form has not been submitted,
         * so we don't want to do anything.
         */
        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) return $post_id;

        $post_types = apply_filters(
            'cooked_recipe_metabox_post_types',
            apply_filters( 'cp_recipe_metabox_post_types', [ 'cp_recipe' ] )
        );
        if ( ! in_array( get_post_type( $post_id ), $post_types, true ) ) {
            return $post_id;
        }

        if ( ! current_user_can( 'edit_post', $post_id ) ) {
            return $post_id;
        }

        // Check the user's permissions.
        if ( ! current_user_can( 'edit_cooked_recipes', $post_id ) ) return $post_id;

        global $recipe_settings;

        /* OK, it's safe for us to validate/sanitize the data now. */
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized in meta_cleanup().
        $recipe_settings = isset($_POST['_recipe_settings']) ? self::meta_cleanup( wp_unslash( $_POST['_recipe_settings'] ) ) : [];

        if ( isset( $recipe_settings['content'] ) ) {
            $recipe_settings['content'] = str_replace( ["\r\n", "\r"], "\n", $recipe_settings['content'] );
        }
        if ( isset( $recipe_settings['excerpt'] ) ) {
            $recipe_settings['excerpt'] = str_replace( ["\r\n", "\r"], "\n", $recipe_settings['excerpt'] );
        }
        if ( isset( $recipe_settings['notes'] ) ) {
            $recipe_settings['notes'] = str_replace( ["\r\n", "\r"], "\n", $recipe_settings['notes'] );
        }
        if ( isset( $recipe_settings['seo_description'] ) ) {
            $recipe_settings['seo_description'] = str_replace( ["\r\n", "\r"], "\n", $recipe_settings['seo_description'] );
        }

        // Directions
        if ( isset( $recipe_settings['directions'] ) ) {
            foreach ( $recipe_settings['directions'] as $key => $direction ) {
                if ( isset( $direction['content'] ) ) {
                    $recipe_settings['directions'][$key]['content'] = str_replace( ["\r\n", "\r"], "\n", $direction['content'] );
                }
            }
        }

        // Update the recipe settings meta field.
        update_post_meta( $post_id, '_recipe_settings', $recipe_settings );
        $recipe_excerpt = isset($recipe_settings['excerpt']) && $recipe_settings['excerpt'] ? $recipe_settings['excerpt'] : get_the_title( $post_id );

        $seo_content = apply_filters( 'cooked_seo_recipe_content', '<h2>' . wp_kses_post( $recipe_excerpt ) . '</h2><h3>' . __('Ingredients','cooked') . '</h3>[cooked-ingredients checkboxes=false]<h3>' . __('Directions','cooked') . '</h3>[cooked-directions numbers=false]' );
        $seo_content = do_shortcode( $seo_content );

        // Unhook this function so it doesn't loop infinitely
        remove_action( 'save_post', [&$this, 'save_recipe_meta_box'] );

        // Update the post, which calls save_post again
        // @TODO: Check if Elementor is active first
        $should_update_content = apply_filters( 'cooked_should_update_post_content', true, $post_id );
        if ( $should_update_content ) {
            wp_update_post(['ID' => $post_id, 'post_excerpt' => $recipe_excerpt, 'post_content' => $seo_content] );
        } else {
            wp_update_post(['ID' => $post_id, 'post_excerpt' => $recipe_excerpt] );
        }

        // Re-hook this function
        add_action( 'save_post', [&$this, 'save_recipe_meta_box'] );
    }

    public function recipe_embed_shortcode_admin_notice() {
        $screen = get_current_screen();
        if ( ! $screen || $screen->post_type !== 'cp_recipe' || $screen->base !== 'post' ) {
            return;
        }

        global $post;
        if ( ! $post || ! isset( $post->ID ) ) {
            return;
        }

        $recipe_settings = get_post_meta( $post->ID, '_recipe_settings', true );
        if ( ! Cooked_Recipes::settings_have_self_recipe_embed_shortcode( $recipe_settings, $post->ID ) ) {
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
     * @param WP_Post $post The post object.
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

    public static function bulk_add_modal() {
        // Frontend submit form uses cooked-button + colors.php; wp-admin uses core .button styles.
        if ( is_admin() ) {
            $bulk_cancel_class = 'button cooked-bulk-add-cancel';
            $bulk_submit_class = 'button button-primary cooked-bulk-add-submit';
        } else {
            $bulk_cancel_class = 'cooked-button cooked-secondary-button cooked-bulk-add-cancel';
            $bulk_submit_class = 'cooked-button cooked-bulk-add-submit';
        }
        ?>
        <div id="cooked-bulk-add-overlay" class="cooked-bulk-add-overlay" style="display:none;">
            <div class="cooked-bulk-add-modal">
                <div class="cooked-bulk-add-header">
                    <h2 id="cooked-bulk-add-title"></h2>
                    <a href="#" class="cooked-bulk-add-close">&times;</a>
                </div>
                <div class="cooked-bulk-add-body">
                    <p class="cooked-bulk-add-help"><?php esc_html_e( 'Enter one item per line. Use the checkboxes below to mark section headings.', 'cooked' ); ?></p>
                    <textarea id="cooked-bulk-add-textarea" rows="8" placeholder=""></textarea>
                    <div id="cooked-bulk-add-preview" class="cooked-bulk-add-preview" style="display:none;" data-bulk-type="">
                        <p class="cooked-bulk-add-preview-label"><strong><?php esc_html_e( 'Preview', 'cooked' ); ?></strong></p>
                        <div id="cooked-bulk-add-preview-list" class="cooked-bulk-add-preview-list"></div>
                        <p class="cooked-bulk-add-preview-notice cooked-bulk-add-preview-notice-ingredients" role="note">
                            <span class="cooked-bulk-add-preview-notice-mark" aria-hidden="true">*</span>
                            <span class="cooked-bulk-add-preview-notice-text"><?php echo esc_html__( 'Please review the parsed fields before adding. Automatic parsing may misread amounts—for example, a range written as 2-3 could appear as 23 unless you correct it.', 'cooked' ); ?></span>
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

function cooked_recipe_shortcodes_content() {
    global $post_id;

    ?><div class="recipe-setting-block">

        <hr class="cooked-hr">

        <h3 class="cooked-settings-title cooked-bm-0"><?php esc_html_e( 'Display Recipe', 'cooked' ); ?></h3>
        <p class="cooked-bm-10"><?php esc_html_e( 'This shortcode displays the recipe in its entirety, using the "Recipe Template" field in the first tab.', 'cooked' ); ?></p>
        <div class="cooked-bm-20 cooked-block">
            <input class='cooked-shortcode-field' type='text' readonly value='[cooked-recipe id="<?php echo intval($post_id); ?>"]' />
        </div>

        <hr class="cooked-hr">

        <!-- [cooked-recipe-card] -->
        <div class="cooked-clearfix">

            <div class="cooked-setting-column-23">

                <h3 class="cooked-settings-title cooked-bm-0"><?php esc_html_e( 'Recipe Card', 'cooked' ); ?></h3>
                <p class="cooked-bm-10"><?php esc_html_e( 'Displays a compact linked recipe card with image, title, author, and excerpt — not the full recipe. Use this to promote this recipe elsewhere on your site.', 'cooked' ); ?></p>
                <div class="cooked-bm-20 cooked-block">
                    <input class="cooked-shortcode-field" type="text" readonly value='[cooked-recipe-card id="<?php echo intval( $post_id ); ?>"]'>
                </div>

                <div class="cooked-clearfix">
                    <div class="cooked-setting-column-12">
                        <p class="cooked-bm-5"><strong>"style"</strong></p>
                        <p class="cooked-bm-10"><?php esc_html_e( 'Choose "modern" or "modern-centered".', 'cooked' ); ?></p>
                        <div class="cooked-bm-20 cooked-block">
                            <input class="cooked-shortcode-field" type="text" readonly value='style="modern"'>
                        </div>
                    </div>
                    <div class="cooked-setting-column-12">
                        <p class="cooked-bm-5"><strong>"width"</strong></p>
                        <p class="cooked-bm-10"><?php esc_html_e( 'Set the card width. Defaults to 100%. Use "%" or "px" after the number.', 'cooked' ); ?></p>
                        <div class="cooked-bm-20 cooked-block">
                            <input class="cooked-shortcode-field" type="text" readonly value='width="300px"'>
                        </div>
                    </div>
                </div>

                <div class="cooked-clearfix">
                    <div class="cooked-setting-column-12">
                        <p class="cooked-bm-5"><strong>"hide_excerpt"</strong></p>
                        <p class="cooked-bm-10"><?php esc_html_e( 'Hide the recipe excerpt.', 'cooked' ); ?></p>
                        <div class="cooked-bm-20 cooked-block">
                            <input class="cooked-shortcode-field" type="text" readonly value='hide_excerpt="true"'>
                        </div>
                    </div>
                    <div class="cooked-setting-column-12">
                        <p class="cooked-bm-5"><strong>"hide_author"</strong></p>
                        <p class="cooked-bm-10"><?php esc_html_e( 'Hide the recipe author.', 'cooked' ); ?></p>
                        <div class="cooked-bm-20 cooked-block">
                            <input class="cooked-shortcode-field" type="text" readonly value='hide_author="true"'>
                        </div>
                    </div>
                </div>

                <div class="cooked-clearfix">
                    <div class="cooked-setting-column-12">
                        <p class="cooked-bm-5"><strong>"hide_image"</strong></p>
                        <p class="cooked-bm-10"><?php esc_html_e( 'Hide the recipe image.', 'cooked' ); ?></p>
                        <div class="cooked-bm-20 cooked-block">
                            <input class="cooked-shortcode-field" type="text" readonly value='hide_image="true"'>
                        </div>
                    </div>
                    <div class="cooked-setting-column-12">
                        <p class="cooked-bm-5"><strong>"hide_title"</strong></p>
                        <p class="cooked-bm-10"><?php esc_html_e( 'Hide the recipe title.', 'cooked' ); ?></p>
                        <div class="cooked-bm-20 cooked-block">
                            <input class="cooked-shortcode-field" type="text" readonly value='hide_title="true"'>
                        </div>
                    </div>
                </div>

            </div>

            <div class="cooked-setting-column-13">
                <p class="cooked-bm-10 cooked-tm-10"><strong class="cooked-heading"><?php esc_html_e( 'Available Variables', 'cooked' ); ?></strong></p>
                <p class="cooked-bm-10">
                    <strong>id</strong> (<?php esc_html_e( 'Recipe ID', 'cooked' ); ?>)<br>
                    <strong>width</strong> (<?php esc_html_e( 'Card width', 'cooked' ); ?>)<br>
                    <strong>style</strong> (<?php esc_html_e( 'modern, modern-centered', 'cooked' ); ?>)<br>
                    <strong>hide_image</strong> (<?php esc_html_e( 'true/false', 'cooked' ); ?>)<br>
                    <strong>hide_title</strong> (<?php esc_html_e( 'true/false', 'cooked' ); ?>)<br>
                    <strong>hide_excerpt</strong> (<?php esc_html_e( 'true/false', 'cooked' ); ?>)<br>
                    <strong>hide_author</strong> (<?php esc_html_e( 'true/false', 'cooked' ); ?>)
                </p>
                <p class="cooked-bm-10 cooked-tm-10"><strong class="cooked-heading"><?php esc_html_e( 'Example', 'cooked' ); ?></strong></p>
                <p class="cooked-bm-10">
                    <code>[cooked-recipe-card id="<?php echo intval( $post_id ); ?>" width="300px" style="modern"]</code>
                </p>
            </div>

        </div>

    </div><?php
}

/**
 * Recipe Fields
 *
 * @since 1.0.0
 * @param $post_id
 */
function cooked_render_recipe_fields( $post_id ) {
    global $_cooked_settings;
    $recipe_settings = get_post_meta( $post_id, '_recipe_settings', true);

    // Backwards Compatibility with Cooked 2.x
    $c2_recipe_settings = Cooked_Recipes::get_c2_recipe_meta( $post_id );
    $recipe_review_required = false;

    // Show the Shortcodes tab if recipe is saved.
    if ( !empty($recipe_settings) ):
        add_action('cooked_recipe_shortcodes_after', 'cooked_recipe_shortcodes_content',10);
    endif;

    if( !isset($recipe_settings['cooked_version']) && !empty($c2_recipe_settings) ):
        $recipe_review_required = true;
        $recipe_settings = Cooked_Recipes::sync_c2_recipe_settings($c2_recipe_settings, $post_id);
    endif;

    $recipe_tabs = apply_filters( 'cooked_recipe_admin_tabs', [
        'content' => [
            'icon' => 'desktop',
            'name' => __('Layout', 'cooked'),
            'conditional' => false,
            'value' => false
        ],
        'ingredients' => [
            'icon' => 'list',
            'name' => __('Ingredients', 'cooked'),
            'conditional' => false,
            'value' => false
        ],
        'directions' => [
            'icon' => 'directions',
            'name' => __('Directions', 'cooked'),
            'conditional' => false,
            'value' => false
        ],
        'nutrition' => [
            'icon' => 'heart',
            'name' => __('Nutrition', 'cooked'),
            'conditional' => false,
            'value' => false
        ],
        'gallery' => [
            'icon' => 'image',
            'name' => __('Gallery', 'cooked'),
            'conditional' => false,
            'value' => false
        ],
        'shortcodes' => [
            'icon' => 'code',
            'name' => __('Shortcodes', 'cooked'),
            'conditional' => false,
            'value' => false
        ],
    ]);

    $measurements = Cooked_Measurements::get();

    $wp_editor_roles_allowed = false;
    if ( is_user_logged_in() ) {
        $user = wp_get_current_user();
        $user_roles = $user->roles;
        $wp_editor_roles_allowed = isset( $_cooked_settings['recipe_wp_editor_roles'] ) && ! empty( array_intersect( $user_roles, $_cooked_settings['recipe_wp_editor_roles'] ) ) ? true : false;
    }

    /* $cooked_page_args = [
        'sort_order' => 'asc',
        'sort_column' => 'post_title',
        'hierarchical' => false,
        'post_type' => 'page',
        'post_status' => 'publish'
    ];
    $cooked_page_array = get_pages($cooked_page_args); */

    if (!empty($recipe_tabs)):
        echo '<ul id="cooked-recipe-tabs">';
        $first_tab = true;

        foreach ($recipe_tabs as $slug => $tab):
            $classes = [];
            if ($first_tab): $classes[] = 'active'; endif;
            if ($tab['conditional']): $classes[] = 'cooked-conditional-hidden'; endif;

            echo "<li id='cooked-recipe-tab-" . esc_attr($slug) . "'" . (!empty($classes) ? " class='" . esc_attr(implode(" ",$classes)) . "'" : "") . ($tab['conditional'] ? " data-condition='". esc_attr($tab['conditional'])."'" : "") . ($tab['value'] ? " data-value='" . esc_attr($tab['value']) . "'" : ""). ">";
            echo ( $tab['icon'] ? "<i class='cooked-icon cooked-icon-fw cooked-icon-" . esc_attr($tab['icon']) . "'></i>&nbsp;&nbsp;" : "" );
            echo esc_html($tab['name']);
            echo "</li>";
            $first_tab = false;

        endforeach;

        echo '</ul>';

    endif; ?>

    <div class="cooked-recipe-tab-content-wrapper">

        <?php do_action('cooked_recipe_tabs_before'); ?>

        <section class="cooked-recipe-tab-content" id="cooked-recipe-tab-content-content">

            <!-- Allows for backwards compatability features -->
            <input type="hidden" name="_recipe_settings[cooked_version]" value="<?php echo esc_attr( COOKED_VERSION ); ?>">

            <?php if (isset($recipe_review_required) && $recipe_review_required): ?>
                <section class="cooked-alert-block" id="cooked-recipe-tab-content-migration">
                    <div class="recipe-setting-block">
                        <h3 class="cooked-settings-title"><?php esc_html_e( 'Recipe Review Required', 'cooked' ); ?></h3>
                        <p><?php
                            /* translators: for displaying singular or plural versions depending on the number of recipes. */
                            echo sprintf( esc_html__( "It looks like this recipe is from a different version of %s. Please review and click \"Update\" to save it.","cooked"), "Cooked" );
                        ?></p>
                    </div>
                </section>
            <?php endif; ?>

            <?php if ( isset($recipe_settings) && !empty($recipe_settings) ): ?>
                <div class="recipe-setting-block">
                    <h3 class="cooked-settings-title cooked-bm-0"><?php esc_html_e( 'Recipe Shortcode', 'cooked' ); ?></h3>
                    <p class="cooked-bm-10"><?php esc_html_e( 'You can use the following shortcode to display your recipe anywhere:', 'cooked' ); ?></p>
                    <div class="cooked-bm-30 cooked-block">
                        <input style="width:100%;" class="cooked-shortcode-field" type="text" readonly="" value="[cooked-recipe id=&quot;<?php echo intval( $post_id ); ?>&quot;]">
                    </div>
                </div>
            <?php endif; ?>

            <?php do_action( 'cooked_recipe_meta_before_fields', $recipe_settings ); ?>
            <?php $nonce = wp_create_nonce('cooked_save_default'); ?>
            <?php $nonce_bulk = wp_create_nonce('cooked_save_default_bulk'); ?>

            <div class="recipe-setting-block">

                <?php if (current_user_can('edit_cooked_default_template')): ?>
                    <h3 class="cooked-settings-title cooked-bm-30-up"><?php esc_html_e( 'Recipe Template', 'cooked' ); ?><span class="button cooked-layout-save-default" role="button" tabindex="0" aria-expanded="false" aria-controls="cooked-save-default-panel"><?php esc_html_e( 'Save as Default', 'cooked' ); ?></span><span class="button button-cooked-reset cooked-layout-load-default"><?php esc_html_e( 'Reset', 'cooked' ); ?></span><span class="cooked-tooltip cooked-tooltip-icon" data-tooltip="<?php echo esc_attr( '<strong class="cooked-tooltip-heading">' . esc_html__( 'Recipe Template','cooked') . '</strong>' . esc_html__( 'Using the built-in recipe shortcodes found on the "Shortcodes" tab, you can create the layout of your recipe below. Use the "Save as Default" button to save your template.','cooked') ); ?>" data-positions="top"><i class="cooked-icon cooked-icon-question"></i></span></h3>
                    <div id="cooked-save-default-panel" class="cooked-save-default-panel" hidden>
                        <strong class="cooked-tooltip-heading"><?php esc_html_e( 'Default Recipe Template','cooked'); ?></strong>
                        <p><?php esc_html_e( 'Choose from the options below to use this layout as the default for new recipes or for all recipes.', 'cooked'); ?></p>
                        <span class="cooked-tooltip-buttons cooked-clearfix"><a href="#" class="cooked-save-default-new button" data-nonce="<?php echo esc_attr( $nonce ); ?>"><?php esc_html_e( 'Save as Default','cooked' ); ?></a>&nbsp;&nbsp;<a href="#" class="cooked-save-default-all button-primary" data-nonce="<?php echo esc_attr( $nonce ); ?>" data-bulk-nonce="<?php echo esc_attr( $nonce_bulk ); ?>"><?php esc_html_e( 'Apply to All','cooked' ); ?></a></span>
                        <span id="cooked-template-progress" class="cooked-progress"><span class="cooked-progress-bar"></span></span>
                        <span id="cooked-template-progress-text" class="cooked-progress-text">0 / 0</span>
                    </div>
                <?php endif; ?>

                <div class="recipe-setting-block cooked-bm-30">
                    <?php $recipe_content = isset($recipe_settings['content']) ? wp_unslash(wp_specialchars_decode($recipe_settings['content'])) : (isset($_cooked_settings['default_content']) ? wp_unslash(wp_specialchars_decode($_cooked_settings['default_content'])) : Cooked_Recipes::default_content()); ?>
                    <?php
                        wp_editor($recipe_content, '_recipe_settings_content', [
                            'teeny' => false,
                            'media_buttons' => false,
                            'wpautop' => false,
                            'editor_height' => 400,
                            'textarea_name' => '_recipe_settings[content]',
                            'quicktags' => true
                        ]);
                    ?>
                </div>

                <div class="recipe-setting-block">
                    <h3 class="cooked-settings-title"><?php esc_html_e( 'Recipe Excerpt', 'cooked' ); ?><span class="cooked-tooltip cooked-tooltip-icon" data-tooltip="<?php echo esc_attr( '<strong class="cooked-tooltip-heading">' . esc_html__( 'Recipe Excerpt', 'cooked' ) . '</strong>' . esc_html__( 'The excerpt is used on recipe listing templates, where the full recipe should not be displayed.','cooked') ); ?>" data-positions="top"><i class="cooked-icon cooked-icon-question"></i></span></h3>
                    <p>
                        <?php if ( $wp_editor_roles_allowed ): ?>
                            <?php $recipe_excerpt = isset($recipe_settings['excerpt']) ? wp_unslash(wp_specialchars_decode($recipe_settings['excerpt'])) : ''; ?>
                            <?php
                            wp_editor($recipe_excerpt, '_recipe_settings_excerpt', [
                                'teeny' => true,
                                'media_buttons' => true,
                                'wpautop' => false,
                                'editor_height' => 100,
                                'textarea_name' => '_recipe_settings[excerpt]',
                                'quicktags' => true
                            ]);
                            ?>
                        <?php else: ?>
                            <textarea name="_recipe_settings[excerpt]"><?php echo ( isset($recipe_settings['excerpt']) ? esc_textarea( $recipe_settings['excerpt'] ) : '' ); ?></textarea>
                        <?php endif; ?>
                    </p>

                </div>

                <?php if ( !isset($_cooked_settings['advanced']) || empty($_cooked_settings['advanced']) || !in_array( 'disable_meta_tags', $_cooked_settings['advanced'] ) ): ?>
                    <div class="recipe-setting-block">
                        <h3 class="cooked-settings-title"><?php esc_html_e( 'SEO Description', 'cooked' ); ?><span class="cooked-tooltip cooked-tooltip-icon" data-tooltip="<?php echo esc_attr( '<strong class="cooked-tooltip-heading">' . esc_html__( 'SEO Description', 'cooked' ) . '</strong>' . esc_html__( 'This description is used for SEO purposes and is optional. By default, Cooked will use the Recipe Excerpt above if available or the Recipe Title if not.','cooked') ); ?>" data-positions="top"><i class="cooked-icon cooked-icon-question"></i></span></h3>
                        <p><textarea name="_recipe_settings[seo_description]"><?php echo isset($recipe_settings['seo_description']) ? esc_textarea( wp_specialchars_decode( $recipe_settings['seo_description'], ENT_QUOTES ) ) : ''; ?></textarea></p>
                    </div>
                <?php endif; ?>

                <div class="recipe-setting-block">
                    <div class="cooked-clearfix">

                        <?php $difficulty_levels = Cooked_Recipes::difficulty_levels(); ?>

                        <div class="cooked-setting-column-15">
                            <h3 class="cooked-settings-title"><?php esc_html_e( 'Difficulty Level', 'cooked' ); ?></h3>
                            <select name="_recipe_settings[difficulty_level]">
                                <option value="0">--</option>
                                <?php foreach ($difficulty_levels as $level => $name):
                                    echo '<option value="' . esc_attr( $level ) . '"' . ( isset($recipe_settings['difficulty_level']) && $recipe_settings['difficulty_level'] == $level ? ' selected' : '' ) . '>' . esc_html( $name ) . '</option>';
                                endforeach; ?>
                            </select>
                        </div>
                        <div class="cooked-setting-column-15">
                            <h3 class="cooked-settings-title"><?php esc_html_e( 'Prep Time', 'cooked' ); ?></h3>
                            <input id="cooked-prep-time" class="cooked-time-picker" type="number" step="any" name="_recipe_settings[prep_time]" value="<?php echo ( isset($recipe_settings['prep_time']) && $recipe_settings['prep_time'] ? esc_attr( $recipe_settings['prep_time'] ) : '' ); ?>" placeholder="--">
                            <span class="cooked-time-picker-text"><?php esc_html_e('minutes','cooked'); ?></span>
                        </div>
                        <div class="cooked-setting-column-15">
                            <h3 class="cooked-settings-title"><?php esc_html_e( 'Resting Time', 'cooked' ); ?></h3>
                            <input id="cooked-rest-time" class="cooked-time-picker" type="number" step="any" name="_recipe_settings[rest_time]" value="<?php echo ( isset($recipe_settings['rest_time']) && $recipe_settings['rest_time'] ? esc_attr( $recipe_settings['rest_time'] ) : '' ); ?>" placeholder="--">
                            <span class="cooked-time-picker-text"><?php esc_html_e('minutes','cooked'); ?></span>
                        </div>
                        <div class="cooked-setting-column-15">
                            <h3 class="cooked-settings-title"><?php esc_html_e( 'Cook Time', 'cooked' ); ?></h3>
                            <input id="cooked-cook-time" class="cooked-time-picker" type="number" step="any" name="_recipe_settings[cook_time]" value="<?php echo ( isset($recipe_settings['cook_time']) && $recipe_settings['cook_time'] ? esc_attr( $recipe_settings['cook_time'] ) : '' ); ?>" placeholder="--">
                            <span class="cooked-time-picker-text"><?php esc_html_e('minutes','cooked'); ?></span>
                        </div>
                        <div class="cooked-setting-column-15">
                            <h3 class="cooked-settings-title"><?php esc_html_e( 'Total Time', 'cooked' ); ?></h3>
                            <input id="cooked-total-time" class="cooked-time-picker" type="number" step="any" name="_recipe_settings[total_time]" value="<?php echo ( isset($recipe_settings['total_time']) && $recipe_settings['total_time'] ? esc_attr( $recipe_settings['total_time'] ) : '' ); ?>" placeholder="--">
                            <span class="cooked-time-picker-text"><?php esc_html_e('minutes','cooked'); ?></span>
                        </div>
                    </div>
                </div>

                <div class="recipe-setting-block cooked-bm-30">
                <h3 class="cooked-settings-title"><?php esc_html_e( 'Recipe Notes', 'cooked' ); ?><span class="cooked-tooltip cooked-tooltip-icon" data-tooltip="<?php echo esc_attr( '<strong class="cooked-tooltip-heading">' . esc_html__( 'Recipe Notes', 'cooked' ) . '</strong>' . esc_html__( 'The notes are displayed in the recipe.','cooked') ); ?>" data-positions="top"><i class="cooked-icon cooked-icon-question"></i></span></h3>
                    <?php if ( $wp_editor_roles_allowed ): ?>
                        <?php $recipe_notes = isset($recipe_settings['notes']) ? wp_unslash(wp_specialchars_decode($recipe_settings['notes'])) : ''; ?>
                        <?php
                            wp_editor($recipe_notes, '_recipe_settings_notes', [
                                'teeny' => false,
                                'media_buttons' => true,
                                'wpautop' => false,
                                'editor_height' => 100,
                                'textarea_name' => '_recipe_settings[notes]',
                                'quicktags' => true
                            ]);
                        ?>
                    <?php else: ?>
                        <textarea name="_recipe_settings[notes]"><?php echo ( isset($recipe_settings['notes']) ? esc_textarea( $recipe_settings['notes'] ) : '' ); ?></textarea>
                    <?php endif; ?>
                </div>

            </div>

        </section>

        <section class="cooked-recipe-tab-content" id="cooked-recipe-tab-content-ingredients">

            <div class="cooked-ingredient-headers cooked-clearfix">
                <span class="cooked-ingredient-header-amount"><?php esc_html_e('Amount','cooked'); ?></span>
                <span class="cooked-ingredient-header-measurement"><?php esc_html_e('Measurement','cooked'); ?></span>
                <span class="cooked-ingredient-header-item"><?php esc_html_e('Item','cooked'); ?></span>
            </div>

            <div id="cooked-ingredients-builder" class="cooked-sortable">

                <?php if ( isset($recipe_settings['ingredients']) && !empty($recipe_settings['ingredients']) ): ?>

                    <?php foreach($recipe_settings['ingredients'] as $ing_key => $value): ?>

                        <?php if ( !isset($value['section_heading_name']) ): ?>

                            <?php $ingredient_classes = apply_filters( 'cooked_ingredient_field_classes', 'recipe-setting-block cooked-ingredient-block cooked-clearfix', $value ); ?>
                            <?php $has_sub = isset($value['sub_name']) && !empty($value['sub_name']); ?>

                            <div class="<?php echo esc_attr( $ingredient_classes ); echo ($has_sub ? ' cooked-has-substitution' : ''); ?>">

                                <i class="cooked-icon cooked-icon-drag"></i>

                                <?php do_action( 'cooked_before_ingredient_fields', $ing_key, $value ); ?>

                                <div class="cooked-ingredient-amount">
                                    <input type="text" data-ingredient-part="amount" name="_recipe_settings[ingredients][<?php echo esc_attr($ing_key); ?>][amount]" value="<?php echo esc_attr( isset( $value['amount'] ) ? $value['amount'] : '' ); ?>" placeholder="--">
                                </div>

                                <?php do_action( 'cooked_after_ingredient_amount_field', $ing_key, $value ); ?>

                                <div class="cooked-ingredient-measurement">
                                    <select data-ingredient-part="measurement" name="_recipe_settings[ingredients][<?php echo esc_attr( $ing_key ); ?>][measurement]">
                                        <option value="">--</option>
                                        <?php foreach ($measurements as $key => $measurement):
                                            echo '<option value="' . esc_attr( $key ) . '"' . ( isset( $value['measurement'] ) && $value['measurement'] == $key ? ' selected' : '' ) . '>' . esc_html($measurement['plural_abbr']) . '</option>';
                                        endforeach; ?>
                                    </select>
                                </div>

                                <?php do_action( 'cooked_after_ingredient_measurement_field', $ing_key, $value ); ?>

                                <div class="cooked-ingredient-name">
                                    <input type="text" data-ingredient-part="name" name="_recipe_settings[ingredients][<?php echo esc_attr( $ing_key ); ?>][name]" value="<?php echo esc_attr( isset( $value['name'] ) ? $value['name'] : '' ); ?>" placeholder="<?php esc_attr_e('ex. Eggs, Milk, etc.','cooked'); ?> ...">
                                </div>

                                <?php do_action( 'cooked_after_ingredient_name_field', $ing_key, $value ); ?>

                                <span href="#" class="cooked-show-substitution" aria-label="Show Substitution"><i class="cooked-icon cooked-icon-reverse"></i></span>
                                <span href="#" class="cooked-delete-ingredient" aria-label="Delete Ingredient"><i class="cooked-icon cooked-icon-times"></i></span>

                                <div class="cooked-heading-element cooked-substitution-fields">
                                    <label class="cooked-sub-label" style="display:block;margin-bottom:5px;"><?php esc_html_e('Substitution:','cooked'); ?></label>
                                    <div class="cooked-ingredient-amount">
                                        <input type="text" data-ingredient-part="sub_amount" name="_recipe_settings[ingredients][<?php echo esc_attr($ing_key); ?>][sub_amount]" value="<?php echo isset($value['sub_amount']) ? esc_attr( $value['sub_amount'] ) : ''; ?>" placeholder="--">
                                    </div>
                                    <div class="cooked-ingredient-measurement">
                                        <select data-ingredient-part="sub_measurement" name="_recipe_settings[ingredients][<?php echo esc_attr( $ing_key ); ?>][sub_measurement]">
                                            <option value="">--</option>
                                            <?php foreach($measurements as $key => $measurement):
                                                echo '<option value="' . esc_attr( $key ) . '"' . ( isset($value['sub_measurement']) && $value['sub_measurement'] == $key ? ' selected' : '' ) . '>' . esc_html($measurement['plural_abbr']) . '</option>';
                                            endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="cooked-ingredient-name">
                                        <input type="text" data-ingredient-part="sub_name" name="_recipe_settings[ingredients][<?php echo esc_attr( $ing_key ); ?>][sub_name]" value="<?php echo isset($value['sub_name']) ? esc_attr( $value['sub_name'] ) : ''; ?>" placeholder="<?php esc_attr_e('ex. Apple Sauce, Tofu, etc.','cooked'); ?> ...">
                                    </div>
                                </div>

                            </div>

                        <?php elseif ( isset($value['section_heading_name']) ): ?>

                            <div class="recipe-setting-block cooked-ingredient-block cooked-ingredient-heading cooked-clearfix">
                                <i class="cooked-icon cooked-icon-drag"></i>
                                <div class="cooked-heading-name">
                                    <input type="text" data-ingredient-part="section_heading_name" name="_recipe_settings[ingredients][<?php echo esc_attr( $ing_key ); ?>][section_heading_name]" value="<?php echo esc_attr( $value['section_heading_name'] ); ?>" placeholder="<?php esc_attr_e('Section Heading','cooked'); ?> ...">
                                </div>

                                <div class="cooked-heading-element">
                                    <label for="cooked-heading-element-select"><?php esc_html_e('Heading Element:', 'cooked'); ?></label>
                                    <select class="cooked-heading-element-select" data-ingredient-part="section_heading_element" name="_recipe_settings[ingredients][<?php echo esc_attr( $ing_key ); ?>][section_heading_element]">
                                        <?php
                                        $heading_elements = [
                                            'div' => 'div (default)',
                                            'h2' => 'h2',
                                            'h3' => 'h3',
                                            'h4' => 'h4',
                                            'h5' => 'h5',
                                            'h6' => 'h6'
                                        ];
                                        foreach ($heading_elements as $element => $label): ?>
                                            <option value="<?php echo esc_attr($element); ?>" <?php selected(isset($value['section_heading_element']) ? $value['section_heading_element'] : 'div', $element); ?>>
                                                <?php echo esc_html($label); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <span href="#" class="cooked-show-heading-element"><i class="cooked-icon cooked-icon-pencil"></i></span>

                                <span href="#" class="cooked-delete-ingredient"><i class="cooked-icon cooked-icon-times"></i></span>
                            </div>

                        <?php endif; ?>

                    <?php endforeach; ?>

                <?php else:

                    $random_key = wp_rand( 1000000, 9999999 ); ?>

                    <div class="recipe-setting-block cooked-ingredient-block cooked-clearfix">

                        <i class="cooked-icon cooked-icon-drag"></i>

                        <?php do_action( 'cooked_before_ingredient_fields', $random_key, false ); ?>

                        <div class="cooked-ingredient-amount">
                            <input type="text" data-ingredient-part="amount" name="_recipe_settings[ingredients][<?php echo esc_attr( $random_key ); ?>][amount]" value="" placeholder="--">
                        </div>

                        <?php do_action( 'cooked_after_ingredient_amount_field', $random_key, false ); ?>

                        <div class="cooked-ingredient-measurement">
                            <select data-ingredient-part="measurement" name="_recipe_settings[ingredients][<?php echo esc_attr( $random_key ); ?>][measurement]">
                                <option value="">--</option>
                                <?php foreach ($measurements as $key => $measurement):
                                    echo '<option value="'.esc_attr( $key ).'">'.esc_html($measurement['plural_abbr']).'</option>';
                                endforeach; ?>
                            </select>
                        </div>

                        <?php do_action( 'cooked_after_ingredient_measurement_field', $random_key, false ); ?>

                        <div class="cooked-ingredient-name">
                            <input type="text" data-ingredient-part="name" name="_recipe_settings[ingredients][<?php echo esc_attr( $random_key ); ?>][name]" value="" placeholder="<?php esc_attr_e('ex. Eggs, Milk, etc.','cooked'); ?> ...">
                        </div>

                        <?php do_action( 'cooked_after_ingredient_name_field', $random_key, false ); ?>

                        <span href="#" class="cooked-show-substitution" aria-label="Show Heading Element"><i class="cooked-icon cooked-icon-reverse"></i></span>
                        <span href="#" class="cooked-delete-ingredient" aria-label="Delete Ingredient"><i class="cooked-icon cooked-icon-times"></i></span>

                        <div class="cooked-heading-element cooked-substitution-fields">
                            <label class="cooked-sub-label" style="display:block;margin-bottom:5px;"><?php esc_html_e('Substitution:','cooked'); ?></label>
                            <div class="cooked-ingredient-amount">
                                <input type="text" data-ingredient-part="sub_amount" name="_recipe_settings[ingredients][<?php echo esc_attr($random_key); ?>][sub_amount]" value="" placeholder="--">
                            </div>
                            <div class="cooked-ingredient-measurement">
                                <select data-ingredient-part="sub_measurement" name="_recipe_settings[ingredients][<?php echo esc_attr( $random_key ); ?>][sub_measurement]">
                                    <option value="">--</option>
                                    <?php foreach($measurements as $key => $measurement):
                                        echo '<option value="' . esc_attr( $key ) . '">' . esc_html($measurement['plural_abbr']) . '</option>';
                                    endforeach; ?>
                                </select>
                            </div>
                            <div class="cooked-ingredient-name">
                                <input type="text" data-ingredient-part="sub_name" name="_recipe_settings[ingredients][<?php echo esc_attr( $random_key ); ?>][sub_name]" value="" placeholder="<?php esc_attr_e('ex. Apple Sauce, Tofu, etc.','cooked'); ?> ...">
                            </div>
                        </div>

                    </div>

                <?php endif; ?>

            </div>

            <div class="recipe-setting-block">

                <p>
                    <?php do_action( 'cooked_ingredient_buttons_start' ); ?>
                    <a href="#" class="button cooked-add-ingredient-button"><?php esc_html_e('Add Ingredient','cooked'); ?></a>
                    &nbsp;<a href="#" class="button cooked-add-heading-button"><?php esc_html_e('Add Section Heading','cooked'); ?></a>
                    <?php do_action( 'cooked_ingredient_buttons_end' ); ?>
                    &nbsp;<a href="#" class="button cooked-bulk-add-button" data-type="ingredients"><?php esc_html_e('Bulk Add','cooked'); ?></a>
                </p>

                <!-- TEMPLATES -->
                <div class="recipe-setting-block cooked-template cooked-ingredient-template cooked-clearfix">

                    <i class="cooked-icon cooked-icon-drag"></i>

                    <?php do_action( 'cooked_before_ingredient_fields', false, false ); ?>

                    <div class="cooked-ingredient-amount">
                        <input type="text" data-ingredient-part="amount" name="" value="" placeholder="--">
                    </div>

                    <?php do_action( 'cooked_after_ingredient_amount_field', false, false ); ?>

                    <div class="cooked-ingredient-measurement">
                        <select data-ingredient-part="measurement" name="">
                            <option value="">--</option>
                            <?php foreach($measurements as $key => $measurement):
                                echo '<option value="'.esc_attr($key).'">'.esc_html($measurement['plural_abbr']).'</option>';
                            endforeach; ?>
                        </select>
                    </div>

                    <?php do_action( 'cooked_after_ingredient_measurement_field', false, false ); ?>

                    <div class="cooked-ingredient-name">
                        <input type="text" data-ingredient-part="name" name="" value="" placeholder="<?php esc_attr_e('ex. Eggs, Milk, etc.','cooked'); ?> ...">
                    </div>

                    <?php do_action( 'cooked_after_ingredient_name_field', false, false ); ?>

                    <span href="#" class="cooked-show-substitution" aria-label="Show Substitution"><i class="cooked-icon cooked-icon-reverse"></i></span>
                    <span href="#" class="cooked-delete-ingredient" aria-label="Delete Ingredient"><i class="cooked-icon cooked-icon-times"></i></span>

                    <div class="cooked-heading-element cooked-substitution-fields">
                        <label class="cooked-sub-label" style="display:block;margin-bottom:5px;"><?php esc_html_e('Substitution:','cooked'); ?></label>
                        <div class="cooked-ingredient-amount">
                            <input type="text" data-ingredient-part="sub_amount" name="" value="" placeholder="--">
                        </div>
                        <div class="cooked-ingredient-measurement">
                            <select data-ingredient-part="sub_measurement" name="">
                                <option value="">--</option>
                                <?php foreach($measurements as $key => $measurement):
                                    echo '<option value="'.esc_attr($key).'">'.esc_html($measurement['plural_abbr']).'</option>';
                                endforeach; ?>
                            </select>
                        </div>
                        <div class="cooked-ingredient-name">
                            <input type="text" data-ingredient-part="sub_name" name="" value="" placeholder="<?php esc_attr_e('ex. Apple Sauce, Tofu, etc.','cooked'); ?> ...">
                        </div>
                    </div>

                </div>
                <div class="recipe-setting-block cooked-template cooked-heading-template cooked-clearfix">
                    <i class="cooked-icon cooked-icon-drag"></i>
                    <div class="cooked-heading-name">
                        <input type="text" data-ingredient-part="section_heading_name" name="" value="" placeholder="<?php esc_attr_e('Section Heading','cooked'); ?> ...">
                    </div>

                    <div class="cooked-heading-element">
                        <label for="cooked-heading-element-select"><?php esc_html_e('Heading Element:', 'cooked'); ?></label>
                        <select class="cooked-heading-element-select" data-ingredient-part="section_heading_element" name="">
                            <?php
                            $heading_elements = [
                                'div' => 'div (default)',
                                'h2' => 'h2',
                                'h3' => 'h3',
                                'h4' => 'h4',
                                'h5' => 'h5',
                                'h6' => 'h6'
                            ];
                            foreach ($heading_elements as $element => $label): ?>
                                <option value="<?php echo esc_attr($element); ?>" <?php selected('div', $element); ?>>
                                    <?php echo esc_html($label); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <span href="#" class="cooked-show-heading-element" aria-label="Show Heading Element"><i class="cooked-icon cooked-icon-pencil"></i></span>

                    <span href="#" class="cooked-delete-ingredient" aria-label="Delete Ingredient"><i class="cooked-icon cooked-icon-times"></i></span>
                </div>
                <!-- END TEMPLATES -->

            </div>
        </section>

        <section class="cooked-recipe-tab-content" id="cooked-recipe-tab-content-directions">

            <div id="cooked-directions-builder" class="cooked-sortable">

                <?php if ( isset($recipe_settings['directions']) && !empty($recipe_settings['directions']) ): ?>

                    <?php $direction_step = 0; foreach ($recipe_settings['directions'] as $dir_key => $value): ?>

                        <?php if ( !isset($value['section_heading_name']) ): ?>

                            <?php $direction_step++; if (isset($value['image']) && $value['image']) {
                                $image_thumb = wp_get_attachment_image( $value['image'], 'thumbnail', false, [
                                    'class' => 'cooked-direction-img',
                                    'data-id' => esc_attr($dir_key),
                                    'data-direction-part' => 'image_src',
                                    'id' => 'direction-' . esc_attr($dir_key) . '-image-src'
                                ]);
                            } else {
                                $image_thumb = false;
                            } ?>

                            <div class="recipe-setting-block cooked-direction-block cooked-clearfix cooked-direction-has-number<?php echo ( $direction_step > 9 ? ' cooked-direction-has-number-wide' : '' ); ?>">
                                <i class="cooked-icon cooked-icon-drag"></i>
                                <span class="cooked-direction-number"><?php echo (int) $direction_step; ?></span>
                                <div class="cooked-direction-image<?php echo ( $image_thumb ? ' cooked-has-image' : '' ); ?>">
                                    <input data-direction-part="image" type="hidden" name="_recipe_settings[directions][<?php echo esc_attr($dir_key); ?>][image]" id="direction-<?php echo esc_attr($dir_key); ?>-image" value="<?php if ( isset ( $value['image'] ) ) echo esc_attr( $value['image'] ); ?>" />
                                    <input data-direction-part="image_button" type="button" data-id="<?php echo esc_attr($dir_key); ?>" class="button direction-image-button" value="<?php echo ( $image_thumb ? esc_html__( 'Change Image', 'cooked' ) : esc_html__( 'Add Image', 'cooked' ) ); ?>" />
                                    <?php echo ( $image_thumb ? wp_kses_post( $image_thumb ) : '<img id="direction-' .esc_attr($dir_key) . '-image-src" data-direction-part="image_src" class="cooked-direction-img" src="" data-id="' . esc_attr($dir_key) . '">' ); ?>
                                    <div class="cooked-direction-img-placeholder"></div>
                                    <a href="#" data-id="<?php echo esc_attr($dir_key); ?>" class="remove-image-button"><i class="cooked-icon cooked-icon-times"></i></a>
                                </div>
                                <div class="cooked-direction-content">
                                    <textarea data-direction-part="content" name="_recipe_settings[directions][<?php echo esc_attr($dir_key); ?>][content]"><?php echo !empty($value['content']) ? esc_html($value['content']) : ''; ?></textarea>
                                </div>
                                <div class="cooked-direction-video<?php echo ( !empty($value['video']) ? ' cooked-has-video' : '' ); ?>">
                                    <input data-direction-part="video" type="hidden" name="_recipe_settings[directions][<?php echo esc_attr($dir_key); ?>][video]" value="<?php echo !empty($value['video']) ? esc_attr($value['video']) : ''; ?>" />
                                    <input data-direction-part="video_button" type="button" data-id="<?php echo esc_attr($dir_key); ?>" class="button direction-video-button" value="<?php echo !empty($value['video']) ? esc_html__( 'Change Video', 'cooked' ) : esc_html__( 'Add Video', 'cooked' ); ?>" />
                                    <?php if ( !empty($value['video']) ): ?>
                                        <video class="cooked-direction-video-preview" src="<?php echo esc_url(wp_get_attachment_url($value['video'])); ?>" preload="metadata" playsinline></video>
                                    <?php else: ?>
                                        <video class="cooked-direction-video-preview" src="" preload="metadata" playsinline style="display:none;"></video>
                                    <?php endif; ?>
                                    <div class="cooked-direction-video-placeholder"></div>
                                    <a href="#" data-id="<?php echo esc_attr($dir_key); ?>" class="remove-video-button"><i class="cooked-icon cooked-icon-times"></i></a>
                                </div>
                                <a href="#" class="cooked-delete-direction"><i class="cooked-icon cooked-icon-times"></i></a>
                            </div>

                        <?php elseif ( isset($value['section_heading_name']) ): ?>

                            <div class="recipe-setting-block cooked-direction-block cooked-direction-heading cooked-clearfix">
                                <i class="cooked-icon cooked-icon-drag"></i>
                                <div class="cooked-heading-name">
                                    <input type="text" data-direction-part="section_heading_name" name="_recipe_settings[directions][<?php echo esc_attr( $dir_key ); ?>][section_heading_name]" value="<?php echo esc_attr( $value['section_heading_name'] ); ?>" placeholder="<?php esc_attr_e('Section Heading', 'cooked'); ?> ...">
                                </div>

                                <div class="cooked-heading-element">
                                    <label for="cooked-heading-element-select"><?php esc_html_e('Heading Element:', 'cooked'); ?></label>
                                    <select class="cooked-heading-element-select" data-direction-part="section_heading_element" name="_recipe_settings[directions][<?php echo esc_attr( $dir_key ); ?>][section_heading_element]">
                                        <?php
                                        $heading_elements = [
                                            'div' => 'div (default)',
                                            'h2' => 'h2',
                                            'h3' => 'h3',
                                            'h4' => 'h4',
                                            'h5' => 'h5',
                                            'h6' => 'h6'
                                        ];
                                        foreach ($heading_elements as $element => $label): ?>
                                            <option value="<?php echo esc_attr( $element ); ?>" <?php selected(isset($value['section_heading_element']) ? $value['section_heading_element'] : 'div', $element); ?>>
                                                <?php echo esc_html( $label ); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <span href="#" class="cooked-show-heading-element"><i class="cooked-icon cooked-icon-pencil"></i></span>

                                <a href="#" class="cooked-delete-direction"><i class="cooked-icon cooked-icon-times"></i></a>
                            </div>

                        <?php endif; ?>

                    <?php endforeach; ?>

                <?php else:

                    $random_key = wp_rand( 1000000, 9999999 ); ?>

                    <div class="recipe-setting-block cooked-direction-block cooked-clearfix cooked-direction-has-number">
                        <i class="cooked-icon cooked-icon-drag"></i>
                        <span class="cooked-direction-number">1</span>
                        <div class="cooked-direction-image">
                            <input data-direction-part="image" type="hidden" name="_recipe_settings[directions][<?php echo esc_attr( $random_key ); ?>][image]" id="direction-<?php echo esc_attr( $random_key ); ?>-image" value="" />
                            <input data-direction-part="image_button" type="button" data-id="<?php echo esc_attr( $random_key ); ?>" class="button direction-image-button" value="<?php esc_attr_e( 'Add Image', 'cooked' ); ?>" />
                            <img id="direction-<?php echo esc_attr( $random_key ); ?>-image-src" data-direction-part="image_src" class="cooked-direction-img" src="" data-id="<?php echo esc_attr( $random_key ); ?>">
                            <div class="cooked-direction-img-placeholder"></div>
                            <a href="#" data-id="<?php echo esc_attr( $random_key ); ?>" class="remove-image-button"><i class="cooked-icon cooked-icon-times"></i></a>
                        </div>
                        <div class="cooked-direction-content">
                            <?php if ( $wp_editor_roles_allowed ): ?>
                                <?php
                                    wp_editor('', 'direction-' . esc_attr( $random_key ) . '-content', [
                                        'teeny' => true,
                                        'media_buttons' => false,
                                        'wpautop' => false,
                                        'editor_height' => 250,
                                        'textarea_name' => '_recipe_settings[directions][' . esc_attr( $random_key ) . '][content]',
                                        'quicktags' => true
                                    ]);
                                ?>
                            <?php else: ?>
                                <textarea id="direction-<?php echo esc_attr( $random_key ); ?>-content" data-direction-part="content" name="" data-id="<?php echo esc_attr( $random_key ); ?>"></textarea>
                            <?php endif; ?>
                        </div>
                        <div class="cooked-direction-video">
                            <input data-direction-part="video" type="hidden" name="_recipe_settings[directions][<?php echo esc_attr( $random_key ); ?>][video]" value="" />
                            <input data-direction-part="video_button" type="button" data-id="<?php echo esc_attr( $random_key ); ?>" class="button direction-video-button" value="<?php esc_attr_e( 'Add Video', 'cooked' ); ?>" />
                            <video class="cooked-direction-video-preview" src="" preload="metadata" playsinline style="display:none;"></video>
                            <div class="cooked-direction-video-placeholder"></div>
                            <a href="#" data-id="<?php echo esc_attr( $random_key ); ?>" class="remove-video-button"><i class="cooked-icon cooked-icon-times"></i></a>
                        </div>
                        <a href="#" class="cooked-delete-direction"><i class="cooked-icon cooked-icon-times"></i></a>
                    </div>

                <?php endif; ?>

            </div>

            <div class="recipe-setting-block">

                <p>
                    <?php do_action( 'cooked_direction_buttons_start' ); ?>
                    <a href="#" class="button cooked-add-direction-button"><?php esc_html_e('Add Direction','cooked'); ?></a>
                    &nbsp;<a href="#" class="button cooked-add-heading-button"><?php esc_html_e('Add Section Heading','cooked'); ?></a>
                    <?php do_action( 'cooked_direction_buttons_end' ); ?>
                    &nbsp;<a href="#" class="button cooked-bulk-add-button" data-type="directions"><?php esc_html_e('Bulk Add','cooked'); ?></a>
                </p>

                <!-- TEMPLATES -->
                <div class="recipe-setting-block cooked-template cooked-direction-template cooked-clearfix">
                    <i class="cooked-icon cooked-icon-drag"></i>
                    <span class="cooked-direction-number"></span>
                    <div class="cooked-direction-image">
                        <input data-direction-part="image" type="hidden" name="" value="" />
                        <input data-direction-part="image_button" data-id="" type="button" class="button direction-image-button" value="<?php esc_attr_e( 'Add Image', 'cooked' )?>" />
                        <img id="" data-direction-part="image_src" class="cooked-direction-img" src="">
                        <div class="cooked-direction-img-placeholder"></div>
                        <a href="#" data-id="" class="remove-image-button"><i class="cooked-icon cooked-icon-times"></i></a>
                    </div>
                    <div class="cooked-direction-content">
                        <textarea id="" data-direction-part="content" name=""></textarea>
                    </div>
                    <div class="cooked-direction-video">
                        <input data-direction-part="video" type="hidden" name="" value="" />
                        <input data-direction-part="video_button" type="button" data-id="" class="button direction-video-button" value="<?php esc_attr_e( 'Add Video', 'cooked' ); ?>" />
                        <video class="cooked-direction-video-preview" src="" preload="metadata" playsinline style="display:none;"></video>
                        <div class="cooked-direction-video-placeholder"></div>
                        <a href="#" data-id="" class="remove-video-button"><i class="cooked-icon cooked-icon-times"></i></a>
                    </div>
                    <a href="#" class="cooked-delete-direction"><i class="cooked-icon cooked-icon-times"></i></a>
                </div>
                <div class="recipe-setting-block cooked-template cooked-heading-template cooked-clearfix">
                    <i class="cooked-icon cooked-icon-drag"></i>
                    <div class="cooked-heading-name">
                        <input type="text" data-direction-part="section_heading_name" name="" value="" placeholder="<?php esc_attr_e('Section Heading','cooked'); ?> ...">
                    </div>

                    <div class="cooked-heading-element">
                        <label for="cooked-heading-element-select"><?php esc_html_e('Heading Element:', 'cooked'); ?></label>
                        <select class="cooked-heading-element-select" data-direction-part="section_heading_element" name="">
                            <?php
                            $heading_elements = [
                                'div' => 'div (default)',
                                'h2' => 'h2',
                                'h3' => 'h3',
                                'h4' => 'h4',
                                'h5' => 'h5',
                                'h6' => 'h6'
                            ];
                            foreach ($heading_elements as $element => $label): ?>
                                <option value="<?php echo esc_attr( $element ); ?>" <?php selected('div', $element); ?>>
                                    <?php echo esc_html( $label ); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <span href="#" class="cooked-show-heading-element"><i class="cooked-icon cooked-icon-pencil"></i></span>

                    <span href="#" class="cooked-delete-direction"><i class="cooked-icon cooked-icon-times"></i></span>
                </div>
                <!-- END TEMPLATES -->

            </div>

        </section>

        <section class="cooked-recipe-tab-content" id="cooked-recipe-tab-content-nutrition">

            <div class="recipe-setting-block">
                <h3 class="cooked-settings-title cooked-bm-10"><?php esc_html_e( 'Nutrition Information', 'cooked' ); ?></h3>
                <div class="cooked-clearfix">
                    <div class="cooked-setting-column-12">

                        <?php $_nutrition_facts = Cooked_Measurements::nutrition_facts();

                        $nut_loops = 0;
                        foreach ( $_nutrition_facts as $nutrition_facts ):
                            foreach ( $nutrition_facts as $slug => $nf ):

                                $nut_loops++;
                                if ( $nut_loops == 1 ): echo '<p class="cooked-measurement-inputs">'; endif;
                                echo '<span class="cooked-measurement-column">';
                                    echo '<label for="' . esc_attr($slug) . '" class="cooked-nutrition-label">' . esc_html($nf['name']) . '</label>';
                                    echo '<input type="' . esc_attr($nf['type']) . '"' . ( $nf['type'] == 'number' ? ' step="any"' : '' ) . ' placeholder="--" name="_recipe_settings[nutrition][' . esc_attr($slug) . ']" id="' . esc_attr($slug) . '" value="' . ( isset($recipe_settings['nutrition'][$slug]) ? esc_attr($recipe_settings['nutrition'][$slug]) : '' ) . '" />';
                                echo '</span>';
                                if ( $nut_loops == 2 ): echo '</p>'; $nut_loops = 0; endif;
                                if ( isset($nf['subs']) ):
                                    foreach ( $nf['subs'] as $sub_slug => $sub_nf ):
                                        $nut_loops++;
                                        if ( $nut_loops == 1 ): echo '<p class="cooked-measurement-inputs">'; endif;
                                        echo '<span class="cooked-measurement-column">';
                                            echo '<label for="' . esc_attr($sub_slug) . '" class="cooked-nutrition-label">' . esc_html($sub_nf['name']) . '</label>';
                                            echo '<input type="' . esc_attr($sub_nf['type']) . '"' . ( $nf['type'] == 'number' ? ' step="any"' : '' ) . ' placeholder="--" name="_recipe_settings[nutrition][' . esc_attr($sub_slug) . ']" id="' . esc_attr($sub_slug) . '" value="' . ( isset($recipe_settings['nutrition'][$sub_slug]) ? esc_attr($recipe_settings['nutrition'][$sub_slug]) : '' ) . '" />';
                                        echo '</span>';
                                        if ( $nut_loops == 2 ): echo '</p>'; $nut_loops = 0; endif;
                                    endforeach;
                                endif;
                            endforeach;
                        endforeach;

                        ?>
                    </div>
                    <div class="cooked-setting-column-12">
                        <?php do_action( 'cooked_before_nutrition_information', $post_id ); ?>

                        <section id="cooked-nutrition-label" class="cooked-nut-label-1">

                            <h2><?php esc_html_e('Nutrition Facts', 'cooked'); ?></h2>

                            <ul class="cooked-nut-servings">
                                <?php $nutrition_facts = $_nutrition_facts['top'];
                                foreach ( $nutrition_facts as $slug => $nf ):
                                    if ( $slug === 'serving_size' ):
                                        echo '<li class="cooked-serving-size"><strong>' . esc_html($nf['name']) . '</strong> ';
                                            echo '<ul class="cooked-right"><li><strong class="cooked-nut-label" data-labeltype="' . esc_attr($slug) . '">___</strong></li></ul>';
                                        echo '</li>';
                                    else:
                                        echo '<p><strong class="cooked-nut-label" data-labeltype="' . esc_attr($slug) . '">___</strong> ' . esc_html(strtolower($nf['name'])) . '</p>';
                                    endif;
                                endforeach; ?>
                            </ul>

                            <hr class="cooked-nut-hr" />

                            <ul>
                                <li><strong class="cooked-nut-heading"><?php esc_html_e('Amount per serving', 'cooked'); ?></strong></li>

                                <?php $nutrition_facts = $_nutrition_facts['mid'];
                                foreach ( $nutrition_facts as $slug => $nf ):
                                    echo '<li class="cooked-calories no-after"><strong>' . esc_html($nf['name']) . '</strong> ';
                                        echo '<ul class="cooked-right"><li><strong class="cooked-nut-label" data-labeltype="' . esc_attr($slug) . '">___</strong></li></ul>';
                                    echo '</li>';
                                endforeach; ?>

                                <li class="cooked-nut-spacer"></li>
                                <li class="cooked-nut-no-border"><strong class="cooked-nut-heading cooked-nut-right"><?php esc_html_e('% Daily Value *','cooked'); ?></strong></li>

                                <?php $nutrition_facts = $_nutrition_facts['main'];
                                $nut_loops = 0;

                                foreach ( $nutrition_facts as $slug => $nf ):
                                    echo '<li>';
                                    echo '<strong>' . esc_html($nf['name']) . '</strong> <strong class="cooked-nut-label" data-labeltype="' . esc_html($slug) . '">___</strong>' . ( isset($nf['measurement']) ? '<strong class="cooked-nut-label" data-labeltype="' . esc_html($slug) . '_measurement">' . esc_html( $nf['measurement'] ) . '</strong>' : '' );
                                    echo ( isset( $nf['pdv'] ) ? '<strong class="cooked-nut-right"><span class="cooked-nut-percent" data-pdv="' . esc_attr($nf['pdv']) . '" data-labeltype="' . esc_html($slug) . '">0</span>%</strong>' : '' );

                                    if ( isset($nf['subs']) ):
                                        foreach ( $nf['subs'] as $sub_slug => $sub_nf ):
                                            echo '<ul>';
                                                if ($sub_slug === 'trans_fat'):
                                                    echo '<li>';
                                                        echo wp_kses_post( $sub_nf['nutrition_info_name'] ) . ' <strong class="cooked-nut-label" data-labeltype="' . esc_attr( $sub_slug ) . '">___</strong>' . ( isset($sub_nf['measurement']) ? '<strong class="cooked-nut-label" data-labeltype="' . esc_attr( $sub_slug ) . '_measurement">' . esc_html( $sub_nf['measurement'] ) . '</strong>' : '' );
                                                    echo '</li>';
                                                elseif ($sub_slug === 'added_sugars'):
                                                    echo '<ul><li>';
                                                        echo esc_html__('Includes', 'cooked') . ' <strong class="cooked-nut-label" data-labeltype="' . esc_attr( $sub_slug ) . '">___</strong>' . ( isset($sub_nf['measurement']) ? '<strong class="cooked-nut-label" data-labeltype="' . esc_attr( $sub_slug ) . '_measurement">' . esc_html( $sub_nf['measurement'] ) . '</strong>' : '' ) . ' ' . esc_html($sub_nf['name']);
                                                        echo ( isset( $sub_nf['pdv'] ) ? '<strong class="cooked-nut-right"><span class="cooked-nut-percent" data-pdv="' . esc_attr($sub_nf['pdv']) . '" data-labeltype="' . esc_attr($sub_slug) . '">0</span>%</strong>' : '' );
                                                    echo '</li></ul>';
                                                else:
                                                    echo '<li>';
                                                    echo esc_html( $sub_nf['name'] ) . ' <strong class="cooked-nut-label" data-labeltype="' . esc_attr( $sub_slug ) . '">___</strong>' . ( isset($sub_nf['measurement']) ? '<strong class="cooked-nut-label" data-labeltype="' . esc_attr( $sub_slug ) . '_measurement">' . esc_html( $sub_nf['measurement'] ) . '</strong>' : '' );
                                                    echo ( isset( $sub_nf['pdv'] ) ? '<strong class="cooked-nut-right"><span class="cooked-nut-percent" data-pdv="' . esc_attr($sub_nf['pdv']) . '" data-labeltype="' . esc_attr($sub_slug) . '">0</span>%</strong>' : '' );
                                                    echo '</li>';
                                                endif;
                                            echo '</ul>';
                                        endforeach;
                                    endif;
                                    echo '</li>';
                                endforeach; ?>
                            </ul>

                            <hr class="cooked-nut-hr" />

                            <ul class="cooked-nut-bottom cooked-clearfix">
                                <?php $nutrition_facts = $_nutrition_facts['bottom'];
                                foreach ( $nutrition_facts as $slug => $nf ):
                                    echo '<li>';
                                        echo esc_html( $nf['name'] ) . ' <strong class="cooked-nut-label" data-labeltype="' . esc_attr( $slug ) . '">___</strong>' . ( isset($nf['measurement']) ? '<strong class="cooked-nut-label" data-labeltype="' . esc_attr( $slug ) . '_measurement">' . esc_html( $nf['measurement'] ) . '</strong>' : '' );
                                        echo ( isset( $nf['pdv'] ) ? '<strong class="cooked-nut-right"><span class="cooked-nut-percent" data-pdv="' . esc_attr($nf['pdv']) . '" data-labeltype="' . esc_attr($slug) . '">0</span>%</strong>' : '' );
                                    echo '</li>';
                                endforeach; ?>
                            </ul>

                            <ul>
                                <li class="cooked-nut-spacer"></li>
                            </ul>

                            <p class="cooked-daily-value-text">* <?php esc_html_e( 'The % Daily Value (DV) tells you how much a nutrient in a serving of food contributes to a daily diet. 2,000 calories a day is used for general nutrition advice.', 'cooked' ); ?></p>

                        </section>
                    </div>
                </div>
            </div>

            <input type="hidden" name="_recipe_settings[nutrition][etag]" value="<?php echo !empty($recipe_settings['nutrition']['etag']) ? esc_attr( $recipe_settings['nutrition']['etag'] ) : ''; ?>" />

        </section>

        <section class="cooked-recipe-tab-content" id="cooked-recipe-tab-content-gallery">

            <?php $cooked_gallery_types = Cooked_Recipes::gallery_types(); ?>

            <div class="recipe-setting-block">
                <h3 class="cooked-settings-title"><?php esc_html_e( 'Recipe Gallery Type', 'cooked' ); ?></h3>
                <select id="cooked_gallery_type" name="_recipe_settings[gallery][type]">
                    <?php foreach( $cooked_gallery_types as $slug => $gtype ):
                        echo '<option value="' . esc_attr( $slug ) . '"' . ( isset($recipe_settings['gallery']['type']) && $recipe_settings['gallery']['type'] == $slug ? ' selected' : '' ) . '>' . esc_attr( $gtype['title'] ) . '</option>';
                    endforeach; ?>
                </select>
            </div>

            <?php foreach( $cooked_gallery_types as $slug => $gtype ):
                if ( $slug === 'cooked' ):
                    continue;
                endif; ?>
                    <div class="recipe-setting-block cooked-conditional-hidden" data-condition="cooked_gallery_type" data-value="<?php echo esc_attr( $slug ); ?>">
                        <h3 class="cooked-settings-title"><?php echo esc_html( $gtype['title'] ); ?></h3>
                        <?php if ( ! empty( $gtype['posts'] ) ): ?>
                            <select id="cooked_gallery_type" name="_recipe_settings[gallery][<?php echo esc_attr( $slug ); ?>]">
                                <option value=""><?php esc_html_e('Choose one...','cooked'); ?></option>
                                <?php foreach( $gtype['posts'] as $gid => $g ):
                                    echo '<option value="' . esc_attr( $gid ) . '"' . ( isset($recipe_settings['gallery'][$slug]) && $recipe_settings['gallery'][$slug] == $gid ? ' selected' : '' ) . '>' . esc_attr( $g ) . '</option>';
                                endforeach; ?>
                            </select>
                        <?php else:
                            $stored_gallery_id = isset( $recipe_settings['gallery'][ $slug ] ) ? $recipe_settings['gallery'][ $slug ] : '';
                            if ( is_scalar( $stored_gallery_id ) && $stored_gallery_id !== '' ): ?>
                                <input type="hidden" name="_recipe_settings[gallery][<?php echo esc_attr( $slug ); ?>]" value="<?php echo esc_attr( $stored_gallery_id ); ?>" />
                            <?php endif; ?>
                            <p><?php
                                echo esc_html( sprintf(
                                    /* translators: %s: gallery or slider plugin name */
                                    __( 'Nothing to choose yet. Create one in %s, then return here and select it.', 'cooked' ),
                                    $gtype['title']
                                ) );
                            ?></p>
                        <?php endif; ?>
                    </div>
            <?php endforeach; ?>

            <div class="recipe-setting-block cooked-conditional-hidden" data-condition="cooked_gallery_type" data-value="cooked">

                <div class="recipe-setting-block cooked-bm-15">
                    <h3 class="cooked-settings-title"><?php
                        /* translators: a title for the video section of the recipe editor, where users can paste a YouToub or Vimeo URL into the field below. */
                        echo sprintf( esc_html__( '%1$s or %2$s Video', 'cooked' ), 'YouTube','Vimeo' );
                    ?></h3>
                    <p><?php
                        /* translators: a message describing how to display a video from YouTube or Vimeo. */
                        echo sprintf( esc_html__( 'If you would like to display a video as the first item in your gallery, you can paste a valid %1$s or %2$s URL below.','cooked'),'YouTube','Vimeo' );
                    ?></p>
                    <input type="text" name="_recipe_settings[gallery][video_url]" value="<?php echo ( isset($recipe_settings['gallery']['video_url']) && $recipe_settings['gallery']['video_url'] ? esc_attr( $recipe_settings['gallery']['video_url'] ) : '' ); ?>" placeholder="ex. https://www.youtube.com/watch?v=abc123">
                </div>

                <h3 class="cooked-settings-title"><?php esc_html_e( 'Gallery Items', 'cooked' ); ?></h3>
                <div id="cooked-recipe-image-gallery" class="cooked-clearfix"><?php

                    $gallery_items = ( isset($recipe_settings['gallery']['items']) && !empty($recipe_settings['gallery']['items']) ? $recipe_settings['gallery']['items'] : array() );
                    if (!empty($gallery_items)):
                        foreach ($gallery_items as $g_item):
                            $image_thumb = wp_get_attachment_image( $g_item, 'thumbnail' );
                            $image_title = get_the_title( $g_item );

                            echo '<div data-attachment-id="' . esc_attr( $g_item ) . '" class="cooked-recipe-gallery-item">' . wp_kses_post( $image_thumb ) . '<span class="cooked-gallery-item-title">' . esc_html($image_title) . '</span><input type="hidden" name="_recipe_settings[gallery][items][]" value="' . esc_attr( $g_item ) . '" /><a href="#" data-attachment-id="' . esc_attr( $g_item ) . '" class="cooked-gallery-edit-button"><i class="cooked-icon cooked-icon-pencil"></i></a><a href="#" class="remove-image-button"><i class="cooked-icon cooked-icon-times"></i></a></div>';

                        endforeach;
                    endif;

                ?></div>
                <input type="button" class="button cooked-gallery-add-button" value="<?php esc_attr_e( 'Add to Gallery', 'cooked' ); ?>" />
            </div>

        </section>

        <section class="cooked-recipe-tab-content" id="cooked-recipe-tab-content-shortcodes">

            <div class="recipe-setting-block">

                <?php do_action('cooked_recipe_shortcodes_before'); ?>

                <!-- [cooked-info] -->
                <div class="cooked-clearfix">

                    <div class="cooked-setting-column-23">

                        <h3 class="cooked-settings-title cooked-bm-0"><?php esc_html_e( 'Recipe Information', 'cooked' ); ?></h3>
                        <p class="cooked-bm-10"><?php esc_html_e( 'This will display the recipe author, cooking times, etc.', 'cooked' ); ?></p>
                        <div class="cooked-bm-20 cooked-block">
                            <input class='cooked-shortcode-field' type='text' readonly value='[cooked-info]' />
                        </div>

                        <div class="cooked-clearfix">
                            <div class="cooked-setting-column-12">
                                <p class="cooked-bm-5"><strong><?php
                                    /* translators: "include and exclude" section title */
                                    echo sprintf( esc_html__( '"%1$s" and "%2$s"', 'cooked' ), 'include', 'exclude' );
                                ?></strong></p>
                                <p class="cooked-bm-10"><?php esc_html_e( 'This will allow you to include or exclude content from the shortcode output.','cooked'); ?></p>
                                <div class="cooked-bm-20 cooked-block">
                                    <input class='cooked-shortcode-field' type='text' readonly value='include="author,total_time"' />
                                </div>
                            </div>
                            <div class="cooked-setting-column-12">
                                <p class="cooked-bm-5"><strong><?php
                                    /* translators: "left and right" section title */
                                    echo sprintf( esc_html__( '"%1$s" and "%2$s"','cooked' ), 'left','right' ); ?></strong></p>
                                <p class="cooked-bm-10"><?php esc_html_e( 'Used like "include", but will position the content to the left or right.','cooked'); ?></p>
                                <div class="cooked-bm-20 cooked-block">
                                    <input class='cooked-shortcode-field' type='text' readonly value='left="author" right="total_time"' />
                                </div>
                            </div>
                        </div>

                    </div>

                    <div class="cooked-setting-column-13">
                        <p class="cooked-bm-10 cooked-tm-10"><strong class="cooked-heading"><?php esc_html_e( 'Available Variables','cooked' ); ?></strong></p>
                        <p class="cooked-bm-10">

                            <?php $available_cooked_info_vars = apply_filters( 'cooked_available_info_vars', [
                                'author' => __('Author', 'cooked'),
                                'prep_time' => __('Prep Time', 'cooked'),
                                'rest_time' => __('Resting Time', 'cooked'),
                                'cook_time' => __('Cook Time', 'cooked'),
                                'total_time' => __('Total Time', 'cooked'),
                                'difficulty' => __('Difficulty', 'cooked'),
                                'servings' => __('Servings Switcher', 'cooked'),
                                'taxonomies' => __('Category', 'cooked'),
                                'print' => esc_html__('Print Mode', 'cooked'),
                                'fullscreen' => __('Full-Screen Mode', 'cooked')
                            ]);

                            foreach( $available_cooked_info_vars as $var => $name ):
                                echo '<strong>' . esc_html($var) . '</strong> (' . esc_html($name) . ')<br>';
                            endforeach; ?>

                        </p>
                    </div>

                </div>

                <hr class="cooked-hr">

                <!-- [cooked-ingredients] -->
                <div class="cooked-clearfix">

                    <div class="cooked-setting-column-23">

                        <h3 class="cooked-settings-title cooked-bm-0"><?php esc_html_e( 'Ingredients', 'cooked' ); ?></h3>
                        <p class="cooked-bm-10"><?php esc_html_e( 'This will display the list of ingredients, added via the "Ingredients" tab.', 'cooked' ); ?></p>
                        <div class="cooked-bm-20 cooked-block">
                            <input class='cooked-shortcode-field' type='text' readonly value='[cooked-ingredients]' />
                        </div>

                        <p class="cooked-bm-5"><strong>"checkboxes"</strong></p>
                        <p class="cooked-bm-10"><?php esc_html_e( 'This will allow you to hide or show the checkboxes:','cooked'); ?></p>
                        <div class="cooked-bm-20 cooked-block">
                            <input class='cooked-shortcode-field' type='text' readonly value='checkboxes=false' />
                        </div>

                    </div>

                    <div class="cooked-setting-column-13">
                        <p class="cooked-bm-10 cooked-tm-10"><strong class="cooked-heading"><?php esc_html_e( 'Available Variables','cooked' ); ?></strong></p>
                        <p class="cooked-bm-10">
                            <strong>true</strong> (<?php esc_html_e( 'Show checkboxes','cooked' ); ?>)<br>
                            <strong>false</strong> (<?php esc_html_e( 'Hide checkboxes','cooked' ); ?>)
                        </p>
                    </div>

                </div>

                <hr class="cooked-hr">

                <!-- [cooked-directions] -->
                <div class="cooked-clearfix">

                    <div class="cooked-setting-column-23">

                        <h3 class="cooked-settings-title cooked-bm-0"><?php esc_html_e( 'Directions', 'cooked' ); ?></h3>
                        <p class="cooked-bm-10"><?php esc_html_e( 'This will display the list of directions, added via the "Directions" tab.', 'cooked' ); ?></p>
                        <div class="cooked-bm-20 cooked-block">
                            <input class='cooked-shortcode-field' type='text' readonly value='[cooked-directions]' />
                        </div>

                        <p class="cooked-bm-5"><strong>"numbers"</strong></p>
                        <p class="cooked-bm-10"><?php esc_html_e( 'This will allow you to hide or show the numbers:','cooked'); ?></p>
                        <div class="cooked-bm-20 cooked-block">
                            <input class='cooked-shortcode-field' type='text' readonly value='numbers=false' />
                        </div>

                    </div>

                    <div class="cooked-setting-column-13">
                        <p class="cooked-bm-10 cooked-tm-10"><strong class="cooked-heading"><?php esc_html_e( 'Available Variables','cooked' ); ?></strong></p>
                        <p class="cooked-bm-10">
                            <strong>true</strong> (<?php esc_html_e( 'Show numbers','cooked' ); ?>)<br>
                            <strong>false</strong> (<?php esc_html_e( 'Hide numbers','cooked' ); ?>)
                        </p>
                    </div>

                </div>

                <hr class="cooked-hr">

                <!-- [cooked-image] -->
                <div class="cooked-clearfix">

                    <div class="cooked-setting-column-23">

                        <h3 class="cooked-settings-title cooked-bm-0"><?php esc_html_e( 'Featured Image', 'cooked' ); ?></h3>
                        <p class="cooked-bm-10"><?php esc_html_e( 'This will display the featured image, if one is set.', 'cooked' ); ?></p>
                        <div class="cooked-bm-20 cooked-block">
                            <input class='cooked-shortcode-field' type='text' readonly value='[cooked-image]' />
                        </div>

                    </div>

                    <div class="cooked-setting-column-13">
                        <p class="cooked-bm-10 cooked-tm-10"><strong class="cooked-heading"><?php esc_html_e( 'Available Variables','cooked' ); ?></strong></p>
                        <p class="cooked-bm-10">
                            <em><?php esc_html_e( 'None', 'cooked'); ?></em>
                        </p>
                    </div>

                </div>

                <hr class="cooked-hr">

                <!-- [cooked-nutrition] -->
                <div class="cooked-clearfix">

                    <div class="cooked-setting-column-23">

                        <h3 class="cooked-settings-title cooked-bm-0"><?php esc_html_e( 'Nutrition Label', 'cooked' ); ?></h3>
                        <p class="cooked-bm-10"><?php esc_html_e( 'This will display the Nutrition Facts label, if data is present.', 'cooked' ); ?></p>
                        <div class="cooked-bm-20 cooked-block">
                            <input class='cooked-shortcode-field' type='text' readonly value='[cooked-nutrition]' />
                        </div>

                    </div>

                    <div class="cooked-setting-column-13">
                        <p class="cooked-bm-10 cooked-tm-10"><strong class="cooked-heading"><?php esc_html_e( 'Available Variables','cooked' ); ?></strong></p>
                        <p class="cooked-bm-10">
                            <em><?php esc_html_e( 'None', 'cooked'); ?></em>
                        </p>
                    </div>

                </div>

                <div class="cooked-conditional-hidden" data-condition="cooked_gallery_type" data-value="cooked">

                    <hr class="cooked-hr">

                    <!-- [cooked-gallery] -->
                    <div class="cooked-clearfix">

                        <div class="cooked-setting-column-23">

                            <h3 class="cooked-settings-title cooked-bm-0"><?php esc_html_e( 'Gallery', 'cooked' ); ?></h3>
                            <p class="cooked-bm-10"><?php esc_html_e( 'This will display the gallery, if one is set or created from the "Gallery" tab.', 'cooked' ); ?></p>
                            <div class="cooked-bm-20 cooked-block">
                                <input class='cooked-shortcode-field' type='text' readonly value='[cooked-gallery]' />
                            </div>

                            <div class="cooked-clearfix">
                                <div class="cooked-setting-column-12">
                                    <p class="cooked-bm-5"><strong>"width"</strong></p>
                                    <p class="cooked-bm-10"><?php esc_html_e( 'Set the width of the gallery.','cooked'); ?></p>
                                    <div class="cooked-bm-20 cooked-block">
                                        <input class='cooked-shortcode-field' type='text' readonly value='width="350px"' />
                                    </div>
                                </div>
                                <div class="cooked-setting-column-12">
                                    <p class="cooked-bm-5"><strong>"ratio"</strong></p>
                                    <p class="cooked-bm-10"><?php esc_html_e( 'Set the image size ratio.','cooked'); ?></p>
                                    <div class="cooked-bm-20 cooked-block">
                                        <input class='cooked-shortcode-field' type='text' readonly value='ratio="500/500"' />
                                    </div>
                                </div>
                            </div>

                            <div class="cooked-clearfix">
                                <div class="cooked-setting-column-12">
                                    <p class="cooked-bm-5"><strong>"nav"</strong></p>
                                    <p class="cooked-bm-10"><?php esc_html_e( 'Set the navigation style.','cooked'); ?></p>
                                    <div class="cooked-bm-20 cooked-block">
                                        <input class='cooked-shortcode-field' type='text' readonly value='nav="thumbs"' />
                                    </div>
                                </div>
                                <div class="cooked-setting-column-12">
                                    <p class="cooked-bm-5"><strong>"allowfullscreen"</strong></p>
                                    <p class="cooked-bm-10"><?php esc_html_e( 'Enable or disable "Full-Screen" mode.','cooked'); ?></p>
                                    <div class="cooked-bm-20 cooked-block">
                                        <input class='cooked-shortcode-field' type='text' readonly value='allowfullscreen="true"' />
                                    </div>
                                </div>
                            </div>

                        </div>

                        <div class="cooked-setting-column-13">
                            <p class="cooked-bm-10 cooked-tm-10"><strong class="cooked-heading"><?php esc_html_e( 'Available Variables','cooked' ); ?></strong></p>
                            <p class="cooked-bm-10">
                                <strong>width</strong><br>
                                <?php
                                    /* translators: related to the width of  slideshows: "80% or 300px" section title */
                                    echo sprintf( esc_html__( 'ex: "%1$s" or "%2$s"', 'cooked'), '80%','300px' );
                                ?><br><br>
                                <strong>ratio</strong><br>
                                <?php
                                    /* translators: related to the image ratio for slideshows: "ex: 800/600" section title */
                                    echo sprintf( esc_html__( 'ex: "%s"', 'cooked'), '800/600' );
                                ?><br><br>
                                <strong>nav</strong><br>
                                <?php
                                    /* translators: related to the navigation style for slideshows: "dots, thumbs or false" section title */
                                    echo sprintf( esc_html__( '"%1$s", "%2$s", or "%3$s"', 'cooked'), 'dots','thumbs','false' );
                                ?><br><br>
                                <strong>allowfullscreen</strong><br>
                                <?php
                                    /* translators: related to allowing full screen for slideshows: "true or false" section title */
                                    echo sprintf( esc_html__( '"%1$s" or "%2$s"', 'cooked'), 'true', 'false' );
                                ?>
                            </p>
                        </div>

                    </div>

                </div>

                <hr class="cooked-hr">

                <!-- [cooked-excerpt] -->
                <div class="cooked-clearfix">

                    <div class="cooked-setting-column-23">

                        <h3 class="cooked-settings-title cooked-bm-0"><?php esc_html_e( 'Excerpt', 'cooked' ); ?></h3>
                        <p class="cooked-bm-10"><?php esc_html_e( 'This will display the excerpt, if one is available from the "Layout & Content" tab.', 'cooked' ); ?></p>
                        <div class="cooked-bm-20 cooked-block">
                            <input class='cooked-shortcode-field' type='text' readonly value='[cooked-excerpt]' />
                        </div>

                    </div>

                    <div class="cooked-setting-column-13">
                        <p class="cooked-bm-10 cooked-tm-10"><strong class="cooked-heading"><?php esc_html_e( 'Available Variables','cooked' ); ?></strong></p>
                        <p class="cooked-bm-10">
                            <em><?php esc_html_e( 'None', 'cooked'); ?></em>
                        </p>
                    </div>

                </div>

                <hr class="cooked-hr">

                <!-- [cooked-notes] -->
                <div class="cooked-clearfix">

                <div class="cooked-setting-column-23">

                    <h3 class="cooked-settings-title cooked-bm-0"><?php esc_html_e( 'Notes', 'cooked' ); ?></h3>
                    <p class="cooked-bm-10"><?php esc_html_e( 'This will display the notes, if one is available from the "Layout & Content" tab.', 'cooked'); ?></p>
                    <div class="cooked-bm-20 cooked-block">
                        <input class='cooked-shortcode-field' type='text' readonly value='[cooked-notes]' />
                    </div>

                    <p class="cooked-bm-5"><strong>"show_header"</strong></p>
                    <p class="cooked-bm-10"><?php esc_html_e( 'This will allow you to hide or show the header for the notes section:', 'cooked'); ?></p>
                    <div class="cooked-bm-20 cooked-block">
                        <input class='cooked-shortcode-field' type='text' readonly value='show_header=true' />
                    </div>

                </div>

                <div class="cooked-setting-column-13">
                    <p class="cooked-bm-10 cooked-tm-10"><strong class="cooked-heading"><?php esc_html_e( 'Available Variables','cooked' ); ?></strong></p>
                    <p class="cooked-bm-10">
                        <strong>true</strong> (<?php esc_html_e( 'Show header', 'cooked' ); ?>)<br>
                        <strong>false</strong> (<?php esc_html_e( 'Hide header', 'cooked' ); ?>)
                    </p>
                </div>

                </div>

                <hr class="cooked-hr">

                <!-- [timer] -->
                <div class="cooked-clearfix">

                    <div class="cooked-setting-column-23">

                        <h3 class="cooked-settings-title cooked-bm-0"><?php esc_html_e( 'Timer', 'cooked' ); ?></h3>
                        <p class="cooked-bm-10"><?php esc_html_e( 'This will display a special link to start a cooking timer.', 'cooked' ); ?></p>
                        <div class="cooked-bm-20 cooked-block">
                            <input class='cooked-shortcode-field' type='text' readonly value='<?php echo ( shortcode_exists('cooked-timer') ? '[cooked-timer minutes="5"]5 Minutes[/cooked-timer]' : '[timer minutes=5]5 Minutes[/timer]' ); ?>' />
                        </div>

                        <div class="cooked-clearfix">
                            <div class="cooked-setting-column-12">
                                <p class="cooked-bm-5"><strong><?php
                                    /* translators: "seconds, minutes and hours" section title */
                                    echo sprintf( esc_html__( '"%1$s", "%2$s" and "%3$s"','cooked' ), 'seconds','minutes','hours' );
                                ?></strong></p>
                                <p class="cooked-bm-10"><?php esc_html_e( 'Use just one or a combination of all three to set the timer length','cooked'); ?></p>
                                <div class="cooked-bm-20 cooked-block">
                                    <input class='cooked-shortcode-field' type='text' readonly value='minutes="5" seconds="30"' />
                                </div>
                            </div>
                            <div class="cooked-setting-column-12">
                                <p class="cooked-bm-5"><strong>"desc"</strong></p>
                                <p class="cooked-bm-10"><?php esc_html_e( 'Add a short description for this timer, if applicable.','cooked'); ?></p>
                                <div class="cooked-bm-20 cooked-block">
                                    <input class='cooked-shortcode-field' type='text' readonly value='desc="Boil for 20 minutes"' />
                                </div>
                            </div>
                        </div>

                    </div>

                    <div class="cooked-setting-column-13">
                        <p class="cooked-bm-10 cooked-tm-10"><strong class="cooked-heading"><?php esc_html_e( 'Available Variables','cooked' ); ?></strong></p>
                        <p class="cooked-bm-10">
                            <strong>seconds</strong> (<?php esc_html_e( 'Time in seconds','cooked' ); ?>)<br>
                            <strong>minutes</strong> (<?php esc_html_e( 'Time in minutes','cooked' ); ?>)<br>
                            <strong>hours</strong> (<?php esc_html_e( 'Time in hours','cooked' ); ?>)<br>
                            <strong>desc</strong> (<?php esc_html_e( 'Timer Description','cooked' ); ?>)
                        </p>
                    </div>

                </div>

                <hr class="cooked-hr">

                <!-- [cooked-next-previous] -->
                <div class="cooked-clearfix">

                    <div class="cooked-setting-column-23">

                        <h3 class="cooked-settings-title cooked-bm-0"><?php esc_html_e( 'Next & Previous Recipe Navigation', 'cooked' ); ?></h3>
                        <p class="cooked-bm-10"><?php esc_html_e( 'This will display navigation links to the next and previous recipes.', 'cooked' ); ?></p>
                        <div class="cooked-bm-20 cooked-block">
                            <input class='cooked-shortcode-field' type='text' readonly value='[cooked-next-previous]' />
                        </div>
                        <p class="cooked-bm-10"><?php esc_html_e( 'This shortcode automatically displays the previous and next recipe links based on the current recipe page. No parameters are required.', 'cooked' ); ?></p>

                    </div>

                    <div class="cooked-setting-column-13">
                        <p class="cooked-bm-10 cooked-tm-10"><strong class="cooked-heading"><?php esc_html_e( 'Usage','cooked' ); ?></strong></p>
                        <p class="cooked-bm-10">
                            <?php esc_html_e( 'Simply add the shortcode to your recipe template or content area. The navigation will automatically show the previous and next recipes based on recipe ID order.', 'cooked' ); ?>
                        </p>
                    </div>

                </div>

                <hr class="cooked-hr">

                <!-- [cooked-related-recipes] -->
                <div class="cooked-clearfix">

                    <div class="cooked-setting-column-23">

                        <h3 class="cooked-settings-title cooked-bm-0"><?php esc_html_e( 'Related Recipes', 'cooked' ); ?></h3>
                        <p class="cooked-bm-10"><?php esc_html_e( 'Displays a grid of related recipes based on shared terms in any of the recipe taxonomies (categories, cuisines, cooking methods, tags, diets), shown in random order. No cache or pre-calculation.', 'cooked' ); ?></p>
                        <div class="cooked-bm-20 cooked-block">
                            <input class='cooked-shortcode-field' type='text' readonly value='[cooked-related-recipes]' />
                        </div>

                        <div class="cooked-clearfix">
                            <div class="cooked-setting-column-12">
                                <p class="cooked-bm-5"><strong>"id"</strong></p>
                                <p class="cooked-bm-10"><?php esc_html_e( 'Specify a recipe ID. If not provided, uses the current recipe.','cooked'); ?></p>
                                <div class="cooked-bm-20 cooked-block">
                                    <input class='cooked-shortcode-field' type='text' readonly value='id="123"' />
                                </div>
                            </div>
                            <div class="cooked-setting-column-12">
                                <p class="cooked-bm-5"><strong>"include_ids"</strong></p>
                                <p class="cooked-bm-10"><?php esc_html_e( 'Comma-separated recipe IDs to pin at the start of the grid. Remaining slots are filled with related recipes.','cooked'); ?></p>
                                <div class="cooked-bm-20 cooked-block">
                                    <input class='cooked-shortcode-field' type='text' readonly value='include_ids="101,102"' />
                                </div>
                            </div>
                        </div>

                        <div class="cooked-clearfix">
                            <div class="cooked-setting-column-12">
                                <p class="cooked-bm-5"><strong>"title"</strong></p>
                                <p class="cooked-bm-10"><?php esc_html_e( 'Set the heading text for the related recipes section.','cooked'); ?></p>
                                <div class="cooked-bm-20 cooked-block">
                                    <input class='cooked-shortcode-field' type='text' readonly value='title="You May Also Like"' />
                                </div>
                            </div>
                            <div class="cooked-setting-column-12">
                                <p class="cooked-bm-5"><strong>"limit"</strong></p>
                                <p class="cooked-bm-10"><?php esc_html_e( 'Number of recipes to display (default: 4).','cooked'); ?></p>
                                <div class="cooked-bm-20 cooked-block">
                                    <input class='cooked-shortcode-field' type='text' readonly value='limit="4"' />
                                </div>
                            </div>
                        </div>

                        <div class="cooked-clearfix">
                            <div class="cooked-setting-column-12">
                                <p class="cooked-bm-5"><strong>"columns"</strong></p>
                                <p class="cooked-bm-10"><?php esc_html_e( 'Number of columns in the grid (default: 2).','cooked'); ?></p>
                                <div class="cooked-bm-20 cooked-block">
                                    <input class='cooked-shortcode-field' type='text' readonly value='columns="2"' />
                                </div>
                            </div>
                        </div>

                        <div class="cooked-clearfix">
                            <div class="cooked-setting-column-12">
                                <p class="cooked-bm-5"><strong>"hide_image"</strong></p>
                                <p class="cooked-bm-10"><?php esc_html_e( 'Hide recipe card images.','cooked'); ?></p>
                                <div class="cooked-bm-20 cooked-block">
                                    <input class='cooked-shortcode-field' type='text' readonly value='hide_image="true"' />
                                </div>
                            </div>
                            <div class="cooked-setting-column-12">
                                <p class="cooked-bm-5"><strong>"hide_excerpt"</strong></p>
                                <p class="cooked-bm-10"><?php esc_html_e( 'Hide recipe card excerpts.','cooked'); ?></p>
                                <div class="cooked-bm-20 cooked-block">
                                    <input class='cooked-shortcode-field' type='text' readonly value='hide_excerpt="true"' />
                                </div>
                            </div>
                        </div>

                        <div class="cooked-clearfix">
                            <div class="cooked-setting-column-12">
                                <p class="cooked-bm-5"><strong>"hide_author"</strong></p>
                                <p class="cooked-bm-10"><?php esc_html_e( 'Hide recipe card authors.','cooked'); ?></p>
                                <div class="cooked-bm-20 cooked-block">
                                    <input class='cooked-shortcode-field' type='text' readonly value='hide_author="true"' />
                                </div>
                            </div>
                            <div class="cooked-setting-column-12">
                                <p class="cooked-bm-5"><strong>"match_*"</strong></p>
                                <p class="cooked-bm-10"><?php esc_html_e( 'Toggle which taxonomies are used: match_categories, match_cuisines, match_cooking_methods, match_tags, match_diets (default: true).','cooked'); ?></p>
                                <div class="cooked-bm-20 cooked-block">
                                    <input class='cooked-shortcode-field' type='text' readonly value='match_categories="true"' />
                                </div>
                            </div>
                        </div>

                        <p class="cooked-bm-5"><strong><?php esc_html_e( 'Matching options:', 'cooked' ); ?></strong></p>
                        <p class="cooked-bm-10"><?php esc_html_e( 'Set to false to exclude a taxonomy from related recipes, e.g. match_cuisines="false" to ignore cuisines.', 'cooked' ); ?></p>

                    </div>

                    <div class="cooked-setting-column-13">
                        <p class="cooked-bm-10 cooked-tm-10"><strong class="cooked-heading"><?php esc_html_e( 'Available Variables','cooked' ); ?></strong></p>
                        <p class="cooked-bm-10">
                            <strong>id</strong> (<?php esc_html_e( 'Recipe ID','cooked' ); ?>)<br>
                            <strong>include_ids</strong> (<?php esc_html_e( 'Pinned recipe IDs','cooked' ); ?>)<br>
                            <strong>title</strong> (<?php esc_html_e( 'Section heading','cooked' ); ?>)<br>
                            <strong>limit</strong> (<?php esc_html_e( 'Number of recipes','cooked' ); ?>)<br>
                            <strong>columns</strong> (<?php esc_html_e( 'Grid columns','cooked' ); ?>)<br>
                            <strong>hide_image</strong> (<?php esc_html_e( 'true/false','cooked' ); ?>)<br>
                            <strong>hide_excerpt</strong> (<?php esc_html_e( 'true/false','cooked' ); ?>)<br>
                            <strong>hide_author</strong> (<?php esc_html_e( 'true/false','cooked' ); ?>)<br>
                            <strong>match_*</strong> (<?php esc_html_e( 'true/false','cooked' ); ?>)
                        </p>
                        <p class="cooked-bm-10 cooked-tm-10"><strong class="cooked-heading"><?php esc_html_e( 'Example','cooked' ); ?></strong></p>
                        <p class="cooked-bm-10">
                            <code>[cooked-related-recipes include_ids="101,102" limit="4" columns="2" title="Related Recipes"]</code>
                        </p>
                    </div>

                </div>

                <?php do_action('cooked_recipe_shortcodes_after'); ?>

            </div>

        </section>

        <?php do_action('cooked_recipe_tabs_after'); ?>

    </div>

    <?php Cooked_Recipe_Meta::bulk_add_modal(); ?>

<?php
}

add_action( 'cooked_recipe_fields', 'cooked_render_recipe_fields', 10 );
