<?php
/**
 * Cooked Templates admin page: the list of templates, or the editor for one
 *
 * Rendered inside the admin frame, and by classic/templates.php. The forms post to
 * Cooked\Admin\TemplatesScreen.
 *
 * @package     Cooked
 * @subpackage  Admin
 * @since       2.0.0
 */

defined( 'ABSPATH' ) || exit;

use Cooked\Admin\TemplatesScreen;
use Cooked\Recipe\Templates;
use Cooked\Recipe\TemplateSwitch;

$cooked_names    = Templates::names();
$cooked_usage    = Templates::usage();
$cooked_site_key = Templates::site_template()['key'];
$cooked_new_key  = Templates::recommended_key();
$cooked_edited   = TemplatesScreen::edited_template();
$cooked_message  = TemplatesScreen::message();

// The hidden fields every form on this screen starts with.
$cooked_form_fields = function ( $action, $key ) {
    echo '<input type="hidden" name="action" value="' . esc_attr( TemplatesScreen::ACTION ) . '">';
    echo '<input type="hidden" name="do" value="' . esc_attr( $action ) . '">';
    echo '<input type="hidden" name="template" value="' . esc_attr( $key ) . '">';
    wp_nonce_field( TemplatesScreen::ACTION, '_wpnonce', false );
};
?>
<div class="cooked-templates">
    <?php if ( $cooked_message ) : ?>
        <div class="cooked-templates-message is-<?php echo esc_attr( $cooked_message['type'] ); ?>" role="<?php echo 'error' === $cooked_message['type'] ? 'alert' : 'status'; ?>"><?php echo esc_html( $cooked_message['text'] ); ?></div>
    <?php endif; ?>

    <?php
    if ( $cooked_edited ) :
        $cooked_key      = $cooked_edited['key'];
        $cooked_is_new   = '' === $cooked_key;
        $cooked_recipes  = $cooked_is_new ? 0 : ( $cooked_usage[ $cooked_key ] ?? 0 );
        $cooked_is_site  = $cooked_key === $cooked_site_key;
        $cooked_built_in = Templates::is_built_in( $cooked_key );
        ?>
        <p class="cooked-templates-back"><a href="<?php echo esc_url( TemplatesScreen::url() ); ?>"><span aria-hidden="true">&larr;</span> <?php esc_html_e( 'All templates', 'cooked' ); ?></a></p>

        <div class="cooked-templates-title">
            <h2>
                <?php
                /* translators: %s: name of a recipe template. */
                echo esc_html( $cooked_is_new ? __( 'Add New Template', 'cooked' ) : sprintf( __( 'Edit template: %s', 'cooked' ), $cooked_edited['name'] ) );
                ?>
            </h2>
            <?php if ( $cooked_is_site ) : ?>
                <span class="cooked-templates-label"><?php esc_html_e( 'Site template', 'cooked' ); ?></span>
            <?php endif; ?>
        </div>

        <p class="cooked-templates-reach">
            <?php
            if ( $cooked_is_new ) {
                esc_html_e( 'It starts as a copy of the site template. No recipe uses it until you choose it for one.', 'cooked' );
            } elseif ( $cooked_recipes ) {
                /* translators: %s: number of recipes. */
                echo esc_html( sprintf( _n( 'Saving changes the layout of %s recipe.', 'Saving changes the layout of %s recipes.', $cooked_recipes, 'cooked' ), number_format_i18n( $cooked_recipes ) ) );
            } else {
                esc_html_e( 'No recipe follows this template yet.', 'cooked' );
            }
            ?>
        </p>

        <form class="cooked-templates-form" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
            <?php $cooked_form_fields( 'save', $cooked_key ); ?>
            <label for="cooked-template-name"><?php esc_html_e( 'Name', 'cooked' ); ?></label>
            <input type="text" id="cooked-template-name" name="name" class="regular-text" value="<?php echo esc_attr( $cooked_edited['name'] ); ?>" required>
            <h3><?php esc_html_e( 'Layout', 'cooked' ); ?></h3>
            <?php \Cooked\Admin\LayoutEditor::render( $cooked_edited['content'], 'cooked_template_content', 'content', Cooked_Settings::admin_dark_mode() ); ?>
            <p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save Template', 'cooked' ); ?></button></p>
        </form>

        <?php if ( ! $cooked_is_new ) : ?>
            <div class="cooked-templates-more">
                <?php if ( ! $cooked_is_site ) : ?>
                    <form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
                        <?php $cooked_form_fields( 'site', $cooked_key ); ?>
                        <button type="submit" class="button cooked-templates-use"><?php esc_html_e( 'Use as site template', 'cooked' ); ?></button>
                        <p><?php esc_html_e( 'New recipes start with it. Your other recipes keep the template they have.', 'cooked' ); ?></p>
                    </form>
                <?php endif; ?>

                <?php if ( $cooked_built_in && Templates::is_saved( $cooked_key ) ) : ?>
                    <details>
                        <summary class="button"><?php esc_html_e( 'Restore original…', 'cooked' ); ?></summary>
                        <form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
                            <?php $cooked_form_fields( 'restore', $cooked_key ); ?>
                            <p><?php esc_html_e( 'Your changes to this template are deleted and the layout that comes with Cooked is used again.', 'cooked' ); ?></p>
                            <button type="submit" class="button cooked-templates-danger"><?php esc_html_e( 'Delete my changes', 'cooked' ); ?></button>
                        </form>
                    </details>
                    <?php
                elseif ( ! $cooked_built_in && ! $cooked_is_site ) :
                    $cooked_to_move = Templates::usage( true )[ $cooked_key ] ?? 0;
                    $cooked_trashed = $cooked_to_move - $cooked_recipes;
                    ?>
                    <details>
                        <summary class="button"><?php esc_html_e( 'Delete…', 'cooked' ); ?></summary>
                        <form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
                            <?php $cooked_form_fields( 'delete', $cooked_key ); ?>
                            <p><?php esc_html_e( 'The template is deleted for good.', 'cooked' ); ?></p>
                            <?php if ( $cooked_to_move ) : ?>
                                <p>
                                    <label for="cooked-template-move-to">
                                        <?php
                                        /* translators: %s: number of recipes. */
                                        echo esc_html( sprintf( _n( 'Move its %s recipe to', 'Move its %s recipes to', $cooked_to_move, 'cooked' ), number_format_i18n( $cooked_to_move ) ) );
                                        ?>
                                    </label>
                                    <select id="cooked-template-move-to" name="move_to">
                                        <?php foreach ( $cooked_names as $cooked_other_key => $cooked_name ) : ?>
                                            <?php if ( (string) $cooked_other_key !== $cooked_key ) : ?>
                                                <option value="<?php echo esc_attr( (string) $cooked_other_key ); ?>"<?php selected( $cooked_site_key, (string) $cooked_other_key ); ?>><?php echo esc_html( $cooked_name ); ?></option>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    </select>
                                </p>
                                <?php if ( $cooked_trashed ) : ?>
                                    <p>
                                        <?php
                                        /* translators: %s: number of recipes. */
                                        echo esc_html( sprintf( _n( 'This includes %s recipe in the trash.', 'This includes %s recipes in the trash.', $cooked_trashed, 'cooked' ), number_format_i18n( $cooked_trashed ) ) );
                                        ?>
                                    </p>
                                <?php endif; ?>
                            <?php endif; ?>
                            <button type="submit" class="button cooked-templates-danger"><?php esc_html_e( 'Delete template', 'cooked' ); ?></button>
                        </form>
                    </details>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    <?php else : ?>
        <div class="cooked-templates-title">
            <h2><?php esc_html_e( 'Recipe Templates', 'cooked' ); ?></h2>
            <a class="button cooked-templates-add" href="<?php echo esc_url( TemplatesScreen::url( [ 'add' => '1' ] ) ); ?>"><?php esc_html_e( 'Add New Template', 'cooked' ); ?></a>
        </div>
        <?php $cooked_last_switch = TemplateSwitch::last(); ?>
        <p class="cooked-templates-intro"><?php esc_html_e( 'A template sets the order of the parts on a recipe page. Recipes follow their template unless you customize one recipe on its own.', 'cooked' ); ?></p>

        <?php if ( $cooked_last_switch ) : ?>
            <div class="cooked-templates-notice cooked-templates-switched">
                <div role="status">
                    <strong><?php echo esc_html( TemplatesScreen::switch_text( $cooked_last_switch ) ); ?></strong>
                    <p><?php esc_html_e( 'The other templates are kept, so you can switch back here at any time.', 'cooked' ); ?></p>
                </div>
                <form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
                    <?php $cooked_form_fields( 'undo', $cooked_last_switch['to'] ); ?>
                    <button type="submit" class="button"><?php esc_html_e( 'Undo', 'cooked' ); ?></button>
                </form>
                <form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
                    <?php $cooked_form_fields( 'keep', $cooked_last_switch['to'] ); ?>
                    <button type="submit" class="button-link"><?php esc_html_e( 'Keep it', 'cooked' ); ?></button>
                </form>
            </div>
        <?php endif; ?>
        <?php if ( TemplatesScreen::shows_modern_notice() ) : ?>
            <div class="cooked-templates-notice">
                <div>
                    <?php /* translators: %s: name of a recipe template. */ ?>
                    <strong><?php echo esc_html( sprintf( __( 'The new %s layout is ready', 'cooked' ), $cooked_names[ $cooked_new_key ] ) ); ?></strong>
                    <p><?php esc_html_e( 'Try it on one of your recipes first. Nothing changes until you choose which recipes to switch.', 'cooked' ); ?></p>
                </div>
                <button type="button" class="button button-primary cooked-template-preview" data-template="<?php echo esc_attr( $cooked_new_key ); ?>" data-name="<?php echo esc_attr( $cooked_names[ $cooked_new_key ] ); ?>" aria-haspopup="dialog"><?php esc_html_e( 'Preview and switch', 'cooked' ); ?></button>
                <form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
                    <?php $cooked_form_fields( 'dismiss', $cooked_new_key ); ?>
                    <button type="submit" class="button-link"><?php esc_html_e( 'Not now', 'cooked' ); ?></button>
                </form>
            </div>
        <?php endif; ?>

        <?php
        $cooked_unused = Templates::unused();
        if ( $cooked_unused ) :
            $cooked_unused_keys = array_keys( $cooked_unused );
            ?>
            <details class="cooked-templates-unused">
                <summary class="button">
                    <?php
                    /* translators: %s: number of recipe templates. */
                    echo esc_html( sprintf( _n( 'Delete %s unused template…', 'Delete %s unused templates…', count( $cooked_unused ), 'cooked' ), number_format_i18n( count( $cooked_unused ) ) ) );
                    ?>
                </summary>
                <form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
                    <?php $cooked_form_fields( 'delete_unused', '' ); ?>
                    <input type="hidden" name="unused" value="<?php echo esc_attr( implode( ',', $cooked_unused_keys ) ); ?>">
                    <p id="cooked-templates-unused-label"><?php esc_html_e( 'These templates are deleted for good:', 'cooked' ); ?></p>
                    <ul tabindex="0" aria-labelledby="cooked-templates-unused-label">
                        <?php foreach ( $cooked_unused as $cooked_name ) : ?>
                            <li><?php echo esc_html( $cooked_name ); ?></li>
                        <?php endforeach; ?>
                    </ul>
                    <p><?php esc_html_e( 'If a shortcode or block shows a recipe with one of them, that recipe then looks the same as on its own page.', 'cooked' ); ?></p>
                    <?php if ( TemplateSwitch::undo_needs( $cooked_unused_keys ) ) : ?>
                        <p><strong><?php esc_html_e( 'You can no longer undo the last switch after this.', 'cooked' ); ?></strong></p>
                    <?php endif; ?>
                    <button type="submit" class="button cooked-templates-danger"><?php esc_html_e( 'Delete unused templates', 'cooked' ); ?></button>
                </form>
            </details>
        <?php endif; ?>

        <ul class="cooked-templates-grid">
            <?php
            foreach ( $cooked_names as $cooked_key => $cooked_name ) :
                $cooked_key     = (string) $cooked_key;
                $cooked_recipes = $cooked_usage[ $cooked_key ] ?? 0;
                $cooked_text    = TemplatesScreen::usage_text( $cooked_key, $cooked_recipes );
                ?>
                <li class="cooked-templates-card" data-template="<?php echo esc_attr( $cooked_key ); ?>">
                    <div class="cooked-templates-drawing<?php echo in_array( $cooked_key, Templates::WITH_COLUMNS, true ) ? ' is-modern' : ''; ?>" aria-hidden="true"><span></span><span></span><span></span><span></span><span></span><span></span></div>
                    <div class="cooked-templates-card-body">
                        <div class="cooked-templates-card-title">
                            <h3><?php echo esc_html( $cooked_name ); ?></h3>
                            <?php if ( $cooked_key === $cooked_site_key ) : ?>
                                <span class="cooked-templates-label"><?php esc_html_e( 'Site template', 'cooked' ); ?></span>
                            <?php elseif ( in_array( $cooked_key, Templates::WITH_COLUMNS, true ) && ! $cooked_recipes ) : ?>
                                <span class="cooked-templates-label is-new"><?php esc_html_e( 'New', 'cooked' ); ?></span>
                            <?php endif; ?>
                        </div>
                        <p>
                            <?php if ( $cooked_recipes ) : ?>
                                <a href="<?php echo esc_url( TemplatesScreen::recipes_url( $cooked_key ) ); ?>"><?php echo esc_html( $cooked_text ); ?></a>
                            <?php else : ?>
                                <?php echo esc_html( $cooked_text ); ?>
                            <?php endif; ?>
                        </p>
                        <div class="cooked-templates-card-buttons">
                            <?php /* translators: %s: name of a recipe template. */ ?>
                            <a class="button" href="<?php echo esc_url( TemplatesScreen::url( [ 'template' => $cooked_key ] ) ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'Edit %s', 'cooked' ), $cooked_name ) ); ?>"><?php esc_html_e( 'Edit', 'cooked' ); ?></a>
                            <?php /* translators: %s: name of a recipe template. */ ?>
                            <button type="button" class="button cooked-template-preview" data-template="<?php echo esc_attr( $cooked_key ); ?>" data-name="<?php echo esc_attr( $cooked_name ); ?>" aria-haspopup="dialog" aria-label="<?php echo esc_attr( sprintf( __( 'Preview %s', 'cooked' ), $cooked_name ) ); ?>"><?php esc_html_e( 'Preview', 'cooked' ); ?></button>
                        </div>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>

        <?php
        $cooked_custom = $cooked_usage[ Templates::CUSTOM ] ?? 0;
        if ( $cooked_custom ) :
            ?>
            <div class="cooked-templates-custom">
                <span>
                    <?php
                    /* translators: %s: number of recipes. */
                    echo esc_html( sprintf( _n( '%s recipe has its own customized layout and follows no template.', '%s recipes have their own customized layout and follow no template.', $cooked_custom, 'cooked' ), number_format_i18n( $cooked_custom ) ) );
                    ?>
                </span>
                <a href="<?php echo esc_url( TemplatesScreen::recipes_url( Templates::CUSTOM ) ); ?>"><?php esc_html_e( 'Show them', 'cooked' ); ?></a>
            </div>
        <?php endif; ?>

        <?php require COOKED_DIR . 'templates/admin/parts/template-switch-dialog.php'; ?>
    <?php endif; ?>
</div>
