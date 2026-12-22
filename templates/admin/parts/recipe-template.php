<?php
/**
 * Recipe editor: the recipe's template
 *
 * Included by both Layout tabs (classic and new), with $post_id and $recipe_settings. A card for
 * a recipe that follows a template, and an editor for one with its own layout; both are printed
 * and cooked-admin-functions.js switches between them. Sets $cooked_is_custom.
 *
 * @package     Cooked
 * @subpackage  Admin
 * @since       2.0.0
 */

defined( 'ABSPATH' ) || exit;

$cooked_site_template = \Cooked\Recipe\Templates::site_template();
$cooked_template      = \Cooked\Recipe\Templates::for_recipe( $post_id );
$cooked_is_custom     = ! $cooked_template && isset( $recipe_settings['content'] );
$cooked_template      = $cooked_template ? $cooked_template : $cooked_site_template;

$cooked_can_edit_templates = current_user_can( \Cooked\Admin\TemplatesScreen::CAPABILITY );

// A recipe saved before templates existed sends an empty value, which changes nothing.
$cooked_template_value = $cooked_is_custom ? get_post_meta( $post_id, \Cooked\Recipe\Templates::META_KEY, true ) : $cooked_template['key'];

$cooked_editor_settings = [
    'teeny'         => false,
    'media_buttons' => false,
    'wpautop'       => false,
    'editor_height' => 400,
    'textarea_name' => '_recipe_settings[content]',
    'quicktags'     => true,
];
if ( ! Cooked_Admin_Enqueues::use_classic_ui() ) {
    $cooked_editor_settings['tinymce'] = [ 'content_style' => Cooked_Admin_Enqueues::recipe_editor_content_style( true ) ];
}
?>
<section class="cooked-recipe-section cooked-recipe-template" id="cooked-recipe-template" data-site-template="<?php echo esc_attr( $cooked_site_template['key'] ); ?>" data-editor-template="<?php echo esc_attr( $cooked_template['key'] ); ?>">
    <input type="hidden" name="_cooked_template" value="<?php echo esc_attr( $cooked_template_value ); ?>">

    <div class="cooked-template-head">
        <div>
            <h3 class="<?php echo Cooked_Admin_Enqueues::use_classic_ui() ? 'cooked-settings-title' : 'cooked-recipe-section-title'; ?>"><?php esc_html_e( 'Recipe Template', 'cooked' ); ?></h3>
            <p class="cooked-template-desc cooked-template-following"<?php echo $cooked_is_custom ? ' hidden' : ''; ?>><?php esc_html_e( 'How this recipe is laid out on its page.', 'cooked' ); ?></p>
            <p class="cooked-template-desc cooked-template-custom"<?php echo $cooked_is_custom ? '' : ' hidden'; ?>><?php esc_html_e( 'Only this recipe uses this layout.', 'cooked' ); ?></p>
        </div>
        <div class="cooked-template-custom cooked-template-buttons"<?php echo $cooked_is_custom ? '' : ' hidden'; ?>>
            <button type="button" class="button cooked-template-go-back">
                <?php
                /* translators: %s: name of a recipe template. */
                echo esc_html( sprintf( __( 'Go back to %s', 'cooked' ), $cooked_template['name'] ) );
                ?>
            </button>
            <?php if ( $cooked_can_edit_templates ) : ?>
                <button type="button" class="button cooked-template-save-as" aria-expanded="false" aria-controls="cooked-template-save-form"><?php esc_html_e( 'Save as a template…', 'cooked' ); ?></button>
            <?php endif; ?>
        </div>
    </div>

    <p class="cooked-template-saved" role="status"></p>

    <div class="cooked-template-card cooked-template-following"<?php echo $cooked_is_custom ? ' hidden' : ''; ?>>
        <div class="cooked-template-thumb" aria-hidden="true"><span></span><span></span><span></span><span></span><span></span></div>
        <div class="cooked-template-info">
            <strong class="cooked-template-title">
                <?php
                echo esc_html(
                    sprintf(
                        $cooked_template['key'] === $cooked_site_template['key']
                            /* translators: %s: name of a recipe template. */
                            ? __( 'Uses the site template: %s', 'cooked' )
                            /* translators: %s: name of a recipe template. */
                            : __( 'Uses the %s template', 'cooked' ),
                        $cooked_template['name']
                    )
                );
                ?>
            </strong>
            <p class="cooked-template-text">
                <?php
                /* translators: %s: name of a recipe template. */
                echo esc_html( sprintf( __( 'This recipe follows the %s template. Nothing to do here unless this one recipe needs a different layout.', 'cooked' ), $cooked_template['name'] ) );
                ?>
            </p>
            <?php if ( $cooked_can_edit_templates ) : ?>
                <p class="cooked-template-text-link">
                    <?php
                    printf(
                        /* translators: %s: link to the "Recipes › Templates" screen. */
                        esc_html__( 'To change a template for every recipe that follows it, go to %s.', 'cooked' ),
                        '<a href="' . esc_url( \Cooked\Admin\TemplatesScreen::url() ) . '">' . esc_html__( 'Recipes › Templates', 'cooked' ) . '</a>'
                    );
                    ?>
                </p>
            <?php endif; ?>
            <div class="cooked-template-actions">
                <label for="cooked-template-menu"><?php esc_html_e( 'Template', 'cooked' ); ?></label>
                <select id="cooked-template-menu">
                    <?php foreach ( \Cooked\Recipe\Templates::names() as $cooked_key => $cooked_name ) : ?>
                        <option value="<?php echo esc_attr( $cooked_key ); ?>"<?php selected( $cooked_template['key'], (string) $cooked_key ); ?>><?php echo esc_html( $cooked_name ); ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="button" class="button cooked-template-customize"><?php esc_html_e( 'Customize for this recipe', 'cooked' ); ?></button>
            </div>
            <p class="cooked-template-error" role="alert" hidden></p>
        </div>
    </div>

    <div class="cooked-template-custom"<?php echo $cooked_is_custom ? '' : ' hidden'; ?>>
        <?php if ( $cooked_can_edit_templates ) : ?>
            <div class="cooked-template-save-form" id="cooked-template-save-form" hidden>
                <label for="cooked-template-new-name"><?php esc_html_e( 'Name of the new template', 'cooked' ); ?></label>
                <input type="text" id="cooked-template-new-name">
                <button type="button" class="button cooked-template-save"><?php esc_html_e( 'Save Template', 'cooked' ); ?></button>
                <p class="cooked-template-error cooked-template-save-error" role="alert" hidden></p>
            </div>
        <?php endif; ?>
        <p class="cooked-template-notice" role="status"><?php esc_html_e( "This recipe has its own layout. Changes to your templates won't reach it.", 'cooked' ); ?></p>
        <?php wp_editor( wp_specialchars_decode( $cooked_is_custom ? $recipe_settings['content'] : $cooked_template['content'] ), '_recipe_settings_content', $cooked_editor_settings ); ?>
    </div>
</section>
