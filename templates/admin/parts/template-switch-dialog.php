<?php
/**
 * Recipes › Templates: the dialog that previews a template and switches recipes to it
 *
 * Included by parts/templates.php, which provides $cooked_names, $cooked_usage, $cooked_site_key
 * and $cooked_form_fields. cooked-template-switch.js fills in the template whose Preview button
 * was used. The two frames show a recipe page, today's clipped to the left of the divider; the
 * box around them scrolls both.
 *
 * @package     Cooked
 * @subpackage  Admin
 * @since       2.0.0
 */

defined( 'ABSPATH' ) || exit;

use Cooked\Recipe\Templates;

$cooked_no_pages = Cooked_Recipes::public_recipes_disabled();
$cooked_previews = $cooked_no_pages ? [] : Cooked\Admin\TemplatesScreen::preview_recipes();

// The site template's recipes first: only those are switched unless more is chosen.
$cooked_groups = [];
foreach ( [ $cooked_site_key => '' ] + $cooked_names + [ Templates::CUSTOM => '' ] as $cooked_key => $cooked_name ) {
    $cooked_key     = (string) $cooked_key;
    $cooked_recipes = $cooked_usage[ $cooked_key ] ?? 0;
    if ( ! $cooked_recipes ) {
        continue;
    }

    $cooked_number = number_format_i18n( $cooked_recipes );
    if ( Templates::CUSTOM === $cooked_key ) {
        /* translators: %s: number of recipes. */
        $cooked_title = sprintf( _n( '%s customized recipe', '%s customized recipes', $cooked_recipes, 'cooked' ), $cooked_number );
        $cooked_text  = __( 'Their own layouts would be replaced. They are kept, and Undo brings them back.', 'cooked' );
    } else {
        /* translators: 1: number of recipes, 2: name of a recipe template. */
        $cooked_title = sprintf( _n( '%1$s recipe on %2$s', '%1$s recipes on %2$s', $cooked_recipes, 'cooked' ), $cooked_number, $cooked_names[ $cooked_key ] );
        $cooked_text  = $cooked_key === $cooked_site_key ? __( 'They follow the site template, so nothing of yours is lost.', 'cooked' ) : __( 'They follow this template instead of the site template.', 'cooked' );
    }
    $cooked_groups[ $cooked_key ] = [
        'recipes' => $cooked_recipes,
        'title'   => $cooked_title,
        'text'    => $cooked_text,
    ];
}
?>
<dialog id="cooked-template-switch" class="cooked-dialog cooked-template-switch" aria-labelledby="cooked-template-switch-title" data-site-template="<?php echo esc_attr( $cooked_site_key ); ?>">
    <div class="cooked-dialog-header">
        <?php /* translators: %s: name of a recipe template. */ ?>
        <h2 id="cooked-template-switch-title" data-text="<?php esc_attr_e( 'Switch to the %s layout', 'cooked' ); ?>"></h2>
        <button type="button" class="cooked-dialog-close" aria-label="<?php esc_attr_e( 'Close', 'cooked' ); ?>"><i class="cooked-icon cooked-icon-close" aria-hidden="true"></i></button>
    </div>
    <div class="cooked-template-switch-body">
        <div class="cooked-template-switch-preview">
            <?php if ( $cooked_previews ) : ?>
                <div class="cooked-template-switch-bar">
                    <label for="cooked-template-switch-recipe"><?php esc_html_e( 'Previewing', 'cooked' ); ?></label>
                    <select id="cooked-template-switch-recipe">
                        <?php foreach ( $cooked_previews as $cooked_preview ) : ?>
                            <option value="<?php echo esc_url( $cooked_preview['url'] ); ?>"><?php echo esc_html( wp_strip_all_tags( $cooked_preview['title'] ) ); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="cooked-template-switch-views" role="group" aria-label="<?php esc_attr_e( 'Compare layouts', 'cooked' ); ?>">
                        <button type="button" data-view="today" aria-pressed="false"><?php esc_html_e( 'Today', 'cooked' ); ?></button>
                        <button type="button" data-view="compare" aria-pressed="true"><?php esc_html_e( 'Compare', 'cooked' ); ?></button>
                        <button type="button" data-view="template" aria-pressed="false" class="cooked-template-switch-name"></button>
                    </div>
                </div>
                <div class="cooked-compare" data-view="compare">
                    <div class="cooked-template-switch-scroll" tabindex="0" role="region" aria-label="<?php esc_attr_e( 'Preview of the recipe page', 'cooked' ); ?>">
                        <div class="cooked-template-switch-frames">
                            <iframe class="cooked-compare-new" title="<?php esc_attr_e( 'The recipe with this template', 'cooked' ); ?>" inert></iframe>
                            <iframe class="cooked-compare-classic" title="<?php esc_attr_e( 'The recipe as it is today', 'cooked' ); ?>" inert></iframe>
                            <span class="cooked-compare-divider" aria-hidden="true"><span class="cooked-compare-handle"></span></span>
                            <input type="range" class="cooked-compare-range" min="0" max="100" value="50" step="1" aria-label="<?php esc_attr_e( 'Divider position: the recipe as it is today on the left, with this template on the right', 'cooked' ); ?>">
                        </div>
                        <div class="cooked-template-switch-space"></div>
                    </div>
                    <span class="cooked-compare-label is-classic" aria-hidden="true"><?php esc_html_e( 'Today', 'cooked' ); ?></span>
                    <span class="cooked-compare-label is-new cooked-template-switch-name" aria-hidden="true"></span>
                </div>
                <p class="cooked-template-switch-hint">
                    <?php esc_html_e( 'The preview uses your theme, so fonts and colors match your site.', 'cooked' ); ?>
                    <a class="cooked-template-switch-open" href="#" target="_blank"><?php esc_html_e( 'Open it in a new tab', 'cooked' ); ?></a>
                </p>
                <?php if ( defined( 'ELEMENTOR_PRO_VERSION' ) ) : ?>
                    <p class="cooked-template-switch-hint"><?php esc_html_e( 'Do both sides look the same? Then a template from Elementor\'s Theme Builder may control your recipe pages.', 'cooked' ); ?></p>
                <?php endif; ?>
                <p class="cooked-template-switch-error" role="alert" hidden><?php esc_html_e( 'The preview could not be shown here. Open it in a new tab instead.', 'cooked' ); ?></p>
            <?php elseif ( $cooked_no_pages ) : ?>
                <p><?php esc_html_e( 'There is no preview because "Disable Public Recipes" is on, so recipes have no page of their own. You can still switch templates.', 'cooked' ); ?></p>
            <?php else : ?>
                <p><?php esc_html_e( 'Publish a recipe to see it here with this template.', 'cooked' ); ?></p>
            <?php endif; ?>
        </div>

        <form class="cooked-template-switch-form" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
            <?php $cooked_form_fields( 'switch', '' ); ?>
            <fieldset>
                <legend><?php esc_html_e( 'Which recipes should switch?', 'cooked' ); ?></legend>
                <label>
                    <input type="checkbox" checked disabled>
                    <span>
                        <strong><?php esc_html_e( 'New recipes', 'cooked' ); ?></strong>
                        <?php /* translators: %s: name of a recipe template. */ ?>
                        <span class="cooked-template-switch-new" data-text="<?php esc_attr_e( 'Start with %s from now on.', 'cooked' ); ?>" data-text-site="<?php esc_attr_e( 'Already start with %s.', 'cooked' ); ?>"></span>
                    </span>
                </label>
                <label class="cooked-template-switch-all" hidden>
                    <input type="checkbox">
                    <span><strong><?php esc_html_e( 'Select all', 'cooked' ); ?></strong></span>
                </label>
                <?php foreach ( $cooked_groups as $cooked_key => $cooked_group ) : ?>
                    <label data-recipes="<?php echo esc_attr( (string) $cooked_group['recipes'] ); ?>">
                        <input type="checkbox" name="from[]" value="<?php echo esc_attr( (string) $cooked_key ); ?>">
                        <span>
                            <strong><?php echo esc_html( $cooked_group['title'] ); ?></strong>
                            <span><?php echo esc_html( $cooked_group['text'] ); ?></span>
                        </span>
                    </label>
                <?php endforeach; ?>
            </fieldset>
            <div class="cooked-template-switch-buttons">
                <button type="button" class="button cooked-template-switch-cancel"><?php esc_html_e( 'Cancel', 'cooked' ); ?></button>
                <?php /* translators: %s: number of recipes. */ ?>
                <button type="submit" class="button button-primary" data-text="<?php esc_attr_e( 'Switch recipes (%s)', 'cooked' ); ?>" data-text-none="<?php esc_attr_e( 'Use for new recipes only', 'cooked' ); ?>"></button>
            </div>
        </form>
    </div>
</dialog>
