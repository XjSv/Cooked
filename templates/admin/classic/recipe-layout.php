<?php
/**
 * Recipe editor: Layout tab (classic layout)
 *
 * Included by cooked_render_recipe_fields(), which provides $post_id, $recipe_settings,
 * $recipe_review_required and $wp_editor_roles_allowed.
 *
 * @package     Cooked
 * @subpackage  Admin
 * @since       2.0.0
 */

defined( 'ABSPATH' ) || exit;

global $_cooked_settings;
?>
<!-- Allows for backwards compatability features -->
<input type="hidden" name="_recipe_settings[cooked_version]" value="<?php echo esc_attr( COOKED_VERSION ); ?>">

<?php if ( isset( $recipe_review_required ) && $recipe_review_required ) : ?>
    <section class="cooked-alert-block" id="cooked-recipe-tab-content-migration">
        <div class="recipe-setting-block">
            <h3 class="cooked-settings-title"><?php esc_html_e( 'Recipe Review Required', 'cooked' ); ?></h3>
            <p>
            <?php
                /* translators: for displaying singular or plural versions depending on the number of recipes. */
                printf( esc_html__( 'It looks like this recipe is from a different version of %s. Please review and click "Update" to save it.', 'cooked' ), 'Cooked' );
            ?>
            </p>
        </div>
    </section>
<?php endif; ?>

<?php if ( isset( $recipe_settings ) && ! empty( $recipe_settings ) ) : ?>
    <div class="recipe-setting-block">
        <h3 class="cooked-settings-title cooked-bm-0"><?php esc_html_e( 'Recipe Shortcode', 'cooked' ); ?></h3>
        <p class="cooked-bm-10"><?php esc_html_e( 'You can use the following shortcode to display your recipe anywhere:', 'cooked' ); ?></p>
        <div class="cooked-bm-30 cooked-block">
            <input style="width:100%;" class="cooked-shortcode-field" type="text" readonly="" value="[cooked-recipe id=&quot;<?php echo intval( $post_id ); ?>&quot;]">
        </div>
    </div>
<?php endif; ?>

<?php do_action( 'cooked_recipe_meta_before_fields', $recipe_settings ); ?>

<div class="recipe-setting-block">

    <div class="cooked-bm-30">
        <?php include COOKED_DIR . 'templates/admin/parts/recipe-template.php'; ?>
    </div>

    <div class="recipe-setting-block">
        <h3 class="cooked-settings-title"><?php esc_html_e( 'Recipe Excerpt', 'cooked' ); ?><span class="cooked-tooltip cooked-tooltip-icon" data-tooltip="<?php echo esc_attr( '<strong class="cooked-tooltip-heading">' . esc_html__( 'Recipe Excerpt', 'cooked' ) . '</strong>' . esc_html__( 'The excerpt is used on recipe listing templates, where the full recipe should not be displayed.', 'cooked' ) ); ?>" data-positions="top"><i class="cooked-icon cooked-icon-question"></i></span></h3>
        <p>
            <?php if ( $wp_editor_roles_allowed ) : ?>
                <?php $cooked_recipe_excerpt = isset( $recipe_settings['excerpt'] ) ? wp_specialchars_decode( $recipe_settings['excerpt'] ) : ''; ?>
                <?php
                wp_editor(
                    $cooked_recipe_excerpt,
                    '_recipe_settings_excerpt',
                    [
                        'teeny'         => true,
                        'media_buttons' => true,
                        'wpautop'       => false,
                        'editor_height' => 100,
                        'textarea_name' => '_recipe_settings[excerpt]',
                        'quicktags'     => true,
                    ]
                );
                ?>
            <?php else : ?>
                <textarea name="_recipe_settings[excerpt]"><?php echo ( isset( $recipe_settings['excerpt'] ) ? esc_textarea( $recipe_settings['excerpt'] ) : '' ); ?></textarea>
            <?php endif; ?>
        </p>

    </div>

    <?php if ( ! isset( $_cooked_settings['advanced'] ) || empty( $_cooked_settings['advanced'] ) || ! in_array( 'disable_meta_tags', $_cooked_settings['advanced'], true ) ) : ?>
        <div class="recipe-setting-block">
            <h3 class="cooked-settings-title"><?php esc_html_e( 'SEO Description', 'cooked' ); ?><span class="cooked-tooltip cooked-tooltip-icon" data-tooltip="<?php echo esc_attr( '<strong class="cooked-tooltip-heading">' . esc_html__( 'SEO Description', 'cooked' ) . '</strong>' . esc_html__( 'This description is used for SEO purposes and is optional. By default, Cooked will use the Recipe Excerpt above if available or the Recipe Title if not.', 'cooked' ) ); ?>" data-positions="top"><i class="cooked-icon cooked-icon-question"></i></span></h3>
            <p><textarea name="_recipe_settings[seo_description]"><?php echo isset( $recipe_settings['seo_description'] ) ? esc_textarea( wp_specialchars_decode( $recipe_settings['seo_description'], ENT_QUOTES ) ) : ''; ?></textarea></p>
        </div>
    <?php endif; ?>

    <div class="recipe-setting-block">
        <div class="cooked-clearfix">

            <?php $cooked_difficulty_levels = Cooked_Recipes::difficulty_levels(); ?>

            <div class="cooked-setting-column-15">
                <h3 class="cooked-settings-title"><?php esc_html_e( 'Difficulty Level', 'cooked' ); ?></h3>
                <select name="_recipe_settings[difficulty_level]">
                    <option value="0">--</option>
                    <?php
                    foreach ( $cooked_difficulty_levels as $cooked_level => $cooked_name ) :
                        echo '<option value="' . esc_attr( $cooked_level ) . '"' . ( isset( $recipe_settings['difficulty_level'] ) && (string) $recipe_settings['difficulty_level'] === (string) $cooked_level ? ' selected' : '' ) . '>' . esc_html( $cooked_name ) . '</option>';
                    endforeach;
                    ?>
                </select>
            </div>
            <div class="cooked-setting-column-15">
                <h3 class="cooked-settings-title"><?php esc_html_e( 'Prep Time', 'cooked' ); ?></h3>
                <input id="cooked-prep-time" class="cooked-time-picker" type="number" step="any" name="_recipe_settings[prep_time]" value="<?php echo ( isset( $recipe_settings['prep_time'] ) && $recipe_settings['prep_time'] ? esc_attr( $recipe_settings['prep_time'] ) : '' ); ?>" placeholder="--">
                <span class="cooked-time-picker-text"><?php esc_html_e( 'minutes', 'cooked' ); ?></span>
            </div>
            <div class="cooked-setting-column-15">
                <h3 class="cooked-settings-title"><?php esc_html_e( 'Rest Time', 'cooked' ); ?></h3>
                <input id="cooked-rest-time" class="cooked-time-picker" type="number" step="any" name="_recipe_settings[rest_time]" value="<?php echo ( isset( $recipe_settings['rest_time'] ) && $recipe_settings['rest_time'] ? esc_attr( $recipe_settings['rest_time'] ) : '' ); ?>" placeholder="--">
                <span class="cooked-time-picker-text"><?php esc_html_e( 'minutes', 'cooked' ); ?></span>
            </div>
            <div class="cooked-setting-column-15">
                <h3 class="cooked-settings-title"><?php esc_html_e( 'Cook Time', 'cooked' ); ?></h3>
                <input id="cooked-cook-time" class="cooked-time-picker" type="number" step="any" name="_recipe_settings[cook_time]" value="<?php echo ( isset( $recipe_settings['cook_time'] ) && $recipe_settings['cook_time'] ? esc_attr( $recipe_settings['cook_time'] ) : '' ); ?>" placeholder="--">
                <span class="cooked-time-picker-text"><?php esc_html_e( 'minutes', 'cooked' ); ?></span>
            </div>
            <div class="cooked-setting-column-15">
                <h3 class="cooked-settings-title"><?php esc_html_e( 'Total Time', 'cooked' ); ?></h3>
                <input id="cooked-total-time" class="cooked-time-picker" type="number" step="any" name="_recipe_settings[total_time]" value="<?php echo ( isset( $recipe_settings['total_time'] ) && $recipe_settings['total_time'] ? esc_attr( $recipe_settings['total_time'] ) : '' ); ?>" placeholder="--">
                <span class="cooked-time-picker-text"><?php esc_html_e( 'minutes', 'cooked' ); ?></span>
            </div>
        </div>
    </div>

    <div class="recipe-setting-block cooked-bm-30">
    <h3 class="cooked-settings-title"><?php esc_html_e( 'Recipe Notes', 'cooked' ); ?><span class="cooked-tooltip cooked-tooltip-icon" data-tooltip="<?php echo esc_attr( '<strong class="cooked-tooltip-heading">' . esc_html__( 'Recipe Notes', 'cooked' ) . '</strong>' . esc_html__( 'The notes are displayed in the recipe.', 'cooked' ) ); ?>" data-positions="top"><i class="cooked-icon cooked-icon-question"></i></span></h3>
        <?php if ( $wp_editor_roles_allowed ) : ?>
            <?php $cooked_recipe_notes = isset( $recipe_settings['notes'] ) ? wp_specialchars_decode( $recipe_settings['notes'] ) : ''; ?>
            <?php
                wp_editor(
                    $cooked_recipe_notes,
                    '_recipe_settings_notes',
                    [
                        'teeny'         => false,
                        'media_buttons' => true,
                        'wpautop'       => false,
                        'editor_height' => 100,
                        'textarea_name' => '_recipe_settings[notes]',
                        'quicktags'     => true,
                    ]
                );
            ?>
        <?php else : ?>
            <textarea name="_recipe_settings[notes]"><?php echo ( isset( $recipe_settings['notes'] ) ? esc_textarea( $recipe_settings['notes'] ) : '' ); ?></textarea>
        <?php endif; ?>
    </div>

</div>
