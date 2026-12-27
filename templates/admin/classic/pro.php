<?php
/**
 * Cooked Pro upsell admin page, classic layout (Settings > General > Admin Screens). The new layout is in ../frame/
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

            <img src="<?php echo esc_url( COOKED_URL . 'assets/images/pro-banner.png' ); ?>" class="cooked-welcome-banner">

            <div class="cooked-welcome-panel-intro">
                <h1>
                <?php
                    /* translators: referring to "Cooked Pro" */
                    printf( esc_html__( 'Ready for %s?', 'cooked' ), 'Cooked Pro' );
                ?>
                </h1>
                <?php
                    /* translators: referring to "Cooked Pro" */
                    echo wp_kses_post( wpautop( sprintf( esc_html__( 'The %s upgrade adds loads of new features like ratings, favorites, user profiles, automatic nutrition information and more. Check out the list below for all of the details.', 'cooked' ), 'Cooked Pro' ) ) );
                ?>
            </div>

            <div class="cooked-welcome-panel-content">
                <div class="cooked-welcome-panel-column-container">
                    <div class="cooked-welcome-panel-column cooked-welcome-panel-full">
                        <div class="cooked-pro-features">
                            <ul class="cooked-whatsnew-list cooked-whatsnew-pro">
                                <li><i class="cooked-icon cooked-icon-star"></i> <?php esc_html_e( 'Premium Support', 'cooked' ); ?></li>
                                <li><i class="cooked-icon cooked-icon-star"></i> <?php esc_html_e( 'User Profiles', 'cooked' ); ?></li>
                                <li><i class="cooked-icon cooked-icon-star"></i> <?php esc_html_e( 'User Ratings', 'cooked' ); ?></li>
                                <li><i class="cooked-icon cooked-icon-star"></i> <?php esc_html_e( 'User Favorites', 'cooked' ); ?></li>
                                <li><i class="cooked-icon cooked-icon-star"></i> <?php esc_html_e( 'Ingredient Links', 'cooked' ); ?></li>
                                <li><i class="cooked-icon cooked-icon-star"></i> <?php esc_html_e( 'WooCommerce Products', 'cooked' ); ?></li>
                                <li><i class="cooked-icon cooked-icon-star"></i> <?php esc_html_e( 'Shopping List (Beta)', 'cooked' ); ?></li>
                            </ul>
                            <ul class="cooked-whatsnew-list cooked-whatsnew-pro">
                                <li><i class="cooked-icon cooked-icon-star"></i> <?php esc_html_e( 'Social Sharing', 'cooked' ); ?></li>
                                <li><i class="cooked-icon cooked-icon-star"></i> <?php esc_html_e( 'Recipe Submissions', 'cooked' ); ?></li>
                                <li><i class="cooked-icon cooked-icon-star"></i> <?php esc_html_e( 'Modern Grid Layout', 'cooked' ); ?></li>
                                <li><i class="cooked-icon cooked-icon-star"></i> <?php esc_html_e( 'Full-Width Layout', 'cooked' ); ?></li>
                                <li><i class="cooked-icon cooked-icon-star"></i> <?php esc_html_e( 'Pagination Options', 'cooked' ); ?></li>
                                <li><i class="cooked-icon cooked-icon-star"></i> <?php esc_html_e( 'Auto Nutrition Facts', 'cooked' ); ?></li>
                                <li><i class="cooked-icon cooked-icon-star"></i> <?php esc_html_e( 'Meal Planner (Beta)', 'cooked' ); ?></li>
                            </ul>
                            <ul class="cooked-whatsnew-list cooked-whatsnew-pro">
                                <li><i class="cooked-icon cooked-icon-star"></i> <?php esc_html_e( 'Compact List Layout', 'cooked' ); ?></li>
                                <li><i class="cooked-icon cooked-icon-star"></i> <?php esc_html_e( 'Fitness Layout', 'cooked' ); ?></li>
                                <li><i class="cooked-icon cooked-icon-star"></i> <?php esc_html_e( 'Cuisines', 'cooked' ); ?></li>
                                <li><i class="cooked-icon cooked-icon-star"></i> <?php esc_html_e( 'Cooking Methods', 'cooked' ); ?></li>
                                <li><i class="cooked-icon cooked-icon-star"></i> <?php esc_html_e( 'Diets', 'cooked' ); ?></li>
                                <li><i class="cooked-icon cooked-icon-star"></i> <?php esc_html_e( 'Tags', 'cooked' ); ?></li>
                            </ul>
                        </div>
                        <div class="cooked-welcome-bottom">
                            <a href="https://cooked.pro/" target="_blank" class="cooked-pro-button">
                            <?php
                                /* translators: referring to "Cooked Pro" */
                                printf( esc_html__( 'Get %s', 'cooked' ), 'Cooked Pro' );
                            ?>
                            </a>
                            <span class="cooked-coupon-code">
                            <?php
                                /* translators: referring to the "COOKED10" coupon code to get "10%" off Cooked Pro */
                                echo wp_kses_post( sprintf( __( 'Use coupon code %1$s for %2$s off!', 'cooked' ), '<strong>COOKED10</strong>', '<strong>10%</strong>' ) );
                            ?>
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
