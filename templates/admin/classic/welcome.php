<?php
/**
 * Cooked Welcome admin page, classic layout (Settings > General > Admin Screens). The new layout is in ../frame/
 *
 * @package     Cooked
 * @subpackage  Admin
 * @since       1.0.0
 */

defined( 'ABSPATH' ) || exit;

?>
<div id="cooked-welcome-screen">
    <div class="wrap about-wrap">
        <div id="cooked-welcome-panel" class="cooked-welcome-panel">

            <?php
            $cooked_banner = apply_filters( 'cooked_welcome_banner_img', COOKED_URL . 'assets/images/welcome-banner.png' );
            // Cooked Pro 1.x still returns the pre-2.0 images path.
            $cooked_banner = str_replace( [ COOKED_URL . '/assets/admin/images/', COOKED_URL . 'assets/admin/images/' ], COOKED_URL . 'assets/images/', $cooked_banner );
            ?>
            <img src="<?php echo esc_url( $cooked_banner ); ?>" class="cooked-welcome-banner">

            <div class="cooked-welcome-panel-intro">
                <h1>
                <?php
                    /* translators: referring to "Cooked" */
                    printf( esc_html__( 'Thank you for using %s!', 'cooked' ), 'Cooked' );
                ?>
                </h1>
                <?php
                    echo wp_kses_post(
                        wpautop(
                            sprintf(
                            /* translators: 1: plugin name, 2: Settings link, 3: documentation link, 4: Discord link */
                                __( 'If this is your first time using %1$s, head over to the %2$s page for some initial configuration. You can also check out the %3$s if you get stuck or contact us on %4$s. If you just recently updated, you can find out what\'s new below.', 'cooked' ),
                                'Cooked',
                                '<a href="' . untrailingslashit( esc_url( admin_url() ) ) . '/admin.php?page=cooked_settings">' . __( 'Settings', 'cooked' ) . '</a>',
                                '<a href="https://docs.cooked.pro/" target="_blank">' . __( 'documentation', 'cooked' ) . '</a>',
                                '<a href="https://discord.gg/qdGwXaXxc6" target="_blank">' . __( 'Discord', 'cooked' ) . '</a>'
                            )
                        )
                    );
                    ?>
            </div>

            <div class="cooked-welcome-panel-content">
                <div class="cooked-welcome-panel-column-container">
                    <div class="cooked-welcome-panel-column">
                        <h4><?php esc_html_e( 'Quick Links', 'cooked' ); ?></h4>
                        <ul>
                            <li><i class="cooked-icon cooked-icon-link-lt cooked-icon-fw"></i><a href="https://docs.cooked.pro/" target="_blank"><?php esc_html_e( 'Documentation', 'cooked' ); ?></a></li>
                            <li><i class="cooked-icon cooked-icon-comment cooked-icon-fw"></i><a href="https://discord.gg/qdGwXaXxc6" target="_blank"><?php esc_html_e( 'Discord', 'cooked' ); ?></a></li>
                            <li><i class="cooked-icon cooked-icon-gear cooked-icon-fw"></i><a href="<?php echo esc_url( admin_url( 'admin.php?page=cooked_settings' ) ); ?>"><?php esc_html_e( 'Cooked Settings', 'cooked' ); ?></a></li>
                            <li><i class="cooked-icon cooked-icon-wrench cooked-icon-fw"></i><a href="<?php echo esc_url( Cooked\Admin\SetupWizard::step_url( Cooked\Admin\SetupWizard::FIRST_STEP ) ); ?>"><?php esc_html_e( 'Setup Wizard', 'cooked' ); ?></a></li>
                            <li><i class="cooked-icon cooked-icon-pencil cooked-icon-fw"></i><a href="<?php echo esc_url( admin_url( 'post-new.php?post_type=cp_recipe' ) ); ?>"><?php esc_html_e( 'Create a Recipe', 'cooked' ); ?></a></li>
                            <?php
                            if ( ! class_exists( 'Cooked_Pro_Plugin' ) ) :
                                ?>
                                <li class="cooked-pro"><i class="cooked-icon cooked-icon-star-lg cooked-icon-fw"></i><a href="<?php echo esc_url( admin_url( 'admin.php?page=cooked_pro' ) ); ?>"><?php esc_html_e( 'Upgrade to Pro', 'cooked' ); ?></a></li><?php endif; ?>
                        </ul>
                    </div>
                    <div class="cooked-welcome-panel-column cooked-welcome-panel-last">
                        <?php do_action( 'cooked_welcome_before_changelog' ); ?>
                        <?php echo wp_kses_post( Cooked_Functions::parse_readme_changelog() ); ?>
                        <?php do_action( 'cooked_welcome_after_changelog' ); ?>
                    </div>
                </div>
            </div>

        </div>
    </div>
</div>
