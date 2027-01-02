<?php
/**
 * Setup wizard: create a page, or use an existing one
 *
 * Expects $title, $shortcode, $page_id, $pages, $can_create and $use_page from
 * Cooked\Admin\SetupWizard::page_choice().
 *
 * @package     Cooked
 * @subpackage  Admin
 * @since       2.0.0
 */

defined( 'ABSPATH' ) || exit;

?>
<fieldset class="cooked-setup-page-choice">
    <legend class="screen-reader-text"><?php esc_html_e( 'Page', 'cooked' ); ?></legend>
    <?php if ( $can_create ) : ?>
        <div class="cooked-setup-choice">
            <input type="radio" id="cooked-setup-page-create" name="cooked_setup_page[mode]" value="create" data-cooked-condition-value="create_page"<?php checked( ! $use_page ); ?>>
            <label for="cooked-setup-page-create"><?php esc_html_e( 'Create a new page', 'cooked' ); ?></label>
            <div class="cooked-setup-choice-body" data-cooked-condition="create_page">
                <label for="cooked-setup-page-title"><?php esc_html_e( 'Page title', 'cooked' ); ?></label>
                <input type="text" id="cooked-setup-page-title" name="cooked_setup_page[title]" value="<?php echo esc_attr( $title ); ?>">
            </div>
        </div>
    <?php endif; ?>
    <div class="cooked-setup-choice">
        <input type="radio" id="cooked-setup-page-use" name="cooked_setup_page[mode]" value="use" data-cooked-condition-value="use_page"<?php checked( $use_page ); ?>>
        <label for="cooked-setup-page-use"><?php esc_html_e( 'Use an existing page', 'cooked' ); ?></label>
        <div class="cooked-setup-choice-body" data-cooked-condition="use_page">
            <label for="cooked-setup-page-id"><?php esc_html_e( 'Page', 'cooked' ); ?></label>
            <select id="cooked-setup-page-id" name="cooked_setup_page[id]">
                <option value="0"><?php esc_html_e( 'Choose a page...', 'cooked' ); ?></option>
                <?php foreach ( $pages as $cooked_page_id => $cooked_page_name ) : ?>
                    <option value="<?php echo esc_attr( (string) $cooked_page_id ); ?>"<?php selected( $page_id, $cooked_page_id ); ?>><?php echo esc_html( $cooked_page_name ); ?></option>
                <?php endforeach; ?>
            </select>
            <p>
                <?php
                echo wp_kses_post(
                    sprintf(
                        /* translators: %s: shortcode, e.g. [cooked-browse] */
                        __( 'The page needs the %s shortcode in its content.', 'cooked' ),
                        '<code>' . esc_html( $shortcode ) . '</code>'
                    )
                );
                ?>
            </p>
        </div>
    </div>
</fieldset>
