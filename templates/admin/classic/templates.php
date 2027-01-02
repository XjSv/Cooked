<?php
/**
 * Cooked Templates admin page, classic layout (Settings > General > Admin Screens)
 *
 * @package     Cooked
 * @subpackage  Admin
 * @since       2.0.0
 */

defined( 'ABSPATH' ) || exit;

?>
<div id="cooked-settings-prewrap">
    <div id="cooked-settings-wrap">
        <div class="cooked-settings-header<?php echo class_exists( 'Cooked_Pro_Plugin' ) ? ' is-pro' : ''; ?>">
            <i class="cooked-icon cooked-icon-cooked-icon"></i><?php esc_html_e( 'Cooked Templates', 'cooked' ); ?>
        </div>
        <div id="cooked-settings-panel" class="wrap">
            <h1 class="screen-reader-text"><?php esc_html_e( 'Cooked Templates', 'cooked' ); ?></h1>
            <div class="cooked-settings-form-wrapper">
                <?php require COOKED_DIR . 'templates/admin/parts/templates.php'; ?>
            </div>
        </div>
    </div>
</div>
