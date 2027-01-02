<?php
/**
 * Setup wizard: the steps, and the form of the current one
 *
 * A normal admin page, in both layouts. The IDs are those of the settings form, so its styles and
 * scripts (conditional fields, colour pickers, image fields) work here too.
 *
 * Expects $steps, $step_id and $done from Cooked\Admin\SetupWizard::render().
 *
 * @package     Cooked
 * @subpackage  Admin
 * @since       2.0.0
 */

defined( 'ABSPATH' ) || exit;

use Cooked\Admin\SetupWizard;

$cooked_setup_step = $steps[ $step_id ];
$cooked_step_ids   = array_keys( $steps );
$cooked_position   = (int) array_search( $step_id, $cooked_step_ids, true );
$cooked_is_first   = SetupWizard::FIRST_STEP === $step_id;
$cooked_is_last    = SetupWizard::LAST_STEP === $step_id;
?>
<hr class="wp-header-end">
<div id="cooked-admin-app" class="cooked-admin-ready cooked-setup">
    <div class="cooked-setup-header">
        <span class="cooked-admin-logo<?php echo class_exists( 'Cooked_Pro_Plugin' ) ? ' is-pro' : ''; ?>"><span class="cooked-icon cooked-icon-cooked-icon" aria-hidden="true"></span></span>
        <h1><?php esc_html_e( 'Set Up Cooked', 'cooked' ); ?></h1>
        <?php if ( ! $cooked_is_last ) : ?>
            <a class="cooked-setup-exit" href="<?php echo esc_url( SetupWizard::dismiss_url() ); ?>"><?php esc_html_e( 'Exit setup', 'cooked' ); ?></a>
        <?php endif; ?>
    </div>

    <ol class="cooked-setup-steps">
        <?php
        foreach ( $steps as $cooked_id => $cooked_step ) :
            $cooked_result  = $done[ $cooked_id ] ?? '';
            $cooked_current = $cooked_id === $step_id;
            ?>
            <li class="<?php echo esc_attr( trim( ( $cooked_current ? 'is-current ' : '' ) . ( $cooked_result ? 'is-' . $cooked_result : '' ) ) ); ?>"<?php echo $cooked_current ? ' aria-current="step"' : ''; ?>>
                <?php if ( $cooked_result && ! $cooked_current ) : ?>
                    <a href="<?php echo esc_url( SetupWizard::step_url( $cooked_id ) ); ?>">
                        <span class="screen-reader-text"><?php echo 'done' === $cooked_result ? esc_html__( 'Completed:', 'cooked' ) : esc_html__( 'Skipped:', 'cooked' ); ?></span>
                        <?php echo esc_html( $cooked_step['name'] ); ?>
                    </a>
                <?php else : ?>
                    <span><?php echo esc_html( $cooked_step['name'] ); ?></span>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ol>

    <div class="cooked-setup-card">
        <h2><?php echo esc_html( SetupWizard::step_label( $step_id ) ); ?></h2>
        <p class="cooked-setup-desc"><?php echo esc_html( $cooked_setup_step['desc'] ); ?></p>

        <?php
        if ( $cooked_is_last ) :
            require COOKED_DIR . 'templates/admin/parts/setup-finish.php';
        else :
            ?>
            <div class="cooked-admin-screen" data-screen="cooked_settings">
                <form id="cooked-settings-panel" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
                    <input type="hidden" name="action" value="<?php echo esc_attr( SetupWizard::SAVE_ACTION ); ?>">
                    <input type="hidden" name="step" value="<?php echo esc_attr( $step_id ); ?>">
                    <?php wp_nonce_field( SetupWizard::SAVE_ACTION . '_' . $step_id ); ?>

                    <div id="cooked_recipe_settings" class="cooked-settings-form-wrapper">
                        <div class="cooked-settings-notices"><?php settings_errors( 'cooked_settings_group' ); ?></div>
                        <?php
                        if ( isset( $cooked_setup_step['view'] ) ) {
                            call_user_func( $cooked_setup_step['view'] );
                        }

                        $cooked_setup_fields = SetupWizard::fields( $cooked_setup_step['fields'] ?? [] );
                        if ( $cooked_setup_fields ) :
                            $cooked_settings             = new Cooked_Settings();
                            $cooked_settings_tabs_fields = [ 'setup' => [ 'fields' => $cooked_setup_fields ] ];
                            ?>
                            <div class="cooked-settings-tab-content-wrapper">
                                <?php require COOKED_DIR . 'templates/admin/parts/settings-fields.php'; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="cooked-setup-buttons">
                        <?php if ( ! $cooked_is_first ) : ?>
                            <a class="cooked-setup-back" href="<?php echo esc_url( SetupWizard::step_url( $cooked_step_ids[ $cooked_position - 1 ] ) ); ?>"><?php esc_html_e( 'Back', 'cooked' ); ?></a>
                            <a class="cooked-setup-skip" href="<?php echo esc_url( SetupWizard::skip_url( $step_id ) ); ?>"><?php esc_html_e( 'Skip this step', 'cooked' ); ?></a>
                        <?php endif; ?>
                        <button type="submit" class="button button-primary button-hero"><?php echo $cooked_is_first ? esc_html__( 'Let\'s go', 'cooked' ) : esc_html__( 'Save and continue', 'cooked' ); ?></button>
                    </div>
                </form>
            </div>
        <?php endif; ?>
    </div>
</div>
