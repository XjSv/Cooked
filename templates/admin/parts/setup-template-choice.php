<?php
/**
 * Setup wizard: the site template
 *
 * Expects $names and $site_key from Cooked\Admin\SetupWizard::template_choice().
 *
 * @package     Cooked
 * @subpackage  Admin
 * @since       2.0.0
 */

defined( 'ABSPATH' ) || exit;

?>
<fieldset class="cooked-setup-templates">
    <legend class="screen-reader-text"><?php esc_html_e( 'Recipe Template', 'cooked' ); ?></legend>
    <?php
    foreach ( $names as $cooked_key => $cooked_name ) :
        $cooked_key = (string) $cooked_key;
        ?>
        <label class="cooked-templates-card">
            <span class="cooked-templates-drawing<?php echo in_array( $cooked_key, \Cooked\Recipe\Templates::WITH_COLUMNS, true ) ? ' is-modern' : ''; ?>" aria-hidden="true"><span></span><span></span><span></span><span></span><span></span><span></span></span>
            <span class="cooked-setup-template-name">
                <input type="radio" name="cooked_setup_template" value="<?php echo esc_attr( $cooked_key ); ?>"<?php checked( $cooked_key, $site_key ); ?>>
                <?php echo esc_html( $cooked_name ); ?>
            </span>
        </label>
    <?php endforeach; ?>
</fieldset>
<p>
    <?php
    echo wp_kses_post(
        sprintf(
            /* translators: %s: link to the Templates screen */
            __( 'You can edit these templates and add your own later, on the %s screen.', 'cooked' ),
            '<a href="' . esc_url( Cooked\Admin\TemplatesScreen::url() ) . '">' . __( 'Templates', 'cooked' ) . '</a>'
        )
    );
    ?>
</p>
