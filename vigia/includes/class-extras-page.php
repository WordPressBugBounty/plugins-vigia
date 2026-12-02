<?php
/**
 * Extras page class
 *
 * Handles the Extras submenu page with robots.txt, blocking, alerts, and llms.txt.
 *
 * @package VigIA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Extras page class
 */
class VigIA_Extras_Page {

    /**
     * Name used for the WordPress Application Password VigIA generates for
     * the MCP server. Used both to create and to detect existing entries.
     */
    const MCP_APP_PASSWORD_NAME = 'VigIA MCP';

    /**
     * Register admin submenu
     */
    public static function register_menu() {
        add_submenu_page(
            'vigia',
            __( 'VigIA Extras', 'vigia' ),
            __( 'Extras', 'vigia' ),
            'manage_options',
            'vigia-extras',
            array( __CLASS__, 'render_page' )
        );
    }

    /**
     * Render the extras page
     */
    public static function render_page() {
        // Tabs available on the Extras page. This array also acts as the
        // allowlist that constrains the ?tab= query var read below.
        $tabs = array(
            'robots'   => __( 'Disallow & Blocking', 'vigia' ),
            'llms'     => __( 'LLMs.txt Generator', 'vigia' ),
            'markdown' => __( 'Markdown for Agents', 'vigia' ),
            'jsonld'   => __( 'JSON-LD', 'vigia' ),
            'alerts'   => __( 'Email Alerts', 'vigia' ),
            'mcp'      => __( 'MCP', 'vigia' ),
        );

        // Which tab to show. This is read-only navigation with no state change,
        // so the tab links intentionally carry no nonce: requiring one would
        // break bookmarks and shared URLs. The requested value is constrained to
        // the $tabs allowlist, so an arbitrary ?tab= can only ever resolve to a
        // known tab or fall back to 'robots'.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab navigation validated against the $tabs allowlist; no data processing.
        $requested_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
        $current_tab   = isset( $tabs[ $requested_tab ] ) ? $requested_tab : 'robots';

        // Tabs fully owned by Visibility when it is active and emitting that signal:
        // their nav tab is dimmed and their controls are disabled (a <fieldset
        // disabled> wrap below), so nothing in them can be edited while Visibility
        // manages it. Never removed: a site without Visibility sees them in full.
        $vigia_ceded_tabs    = self::ceded_tabs();
        $vigia_current_ceded = isset( $vigia_ceded_tabs[ $current_tab ] );

        // The llms tab is read-only, the same way, for a user who may not change
        // files the whole network serves (2.8.3). Its notice says why.
        $vigia_llms_locked    = ! isset( $vigia_ceded_tabs['llms'] ) && VigIA_LLMS_Generator::root_llms_locked();
        $vigia_current_locked = ( 'llms' === $current_tab && $vigia_llms_locked );

        ?>
        <div class="wrap vigia-wrap vigia-extras-wrap">
            <h1>
                <span class="vigia-title-icon">
                    <img src="<?php echo esc_url( VIGIA_PLUGIN_URL . 'assets/images/icon-header-color.png' ); ?>" alt="" width="32" height="32">
                </span>
                <?php echo esc_html__( 'VigIA Extras', 'vigia' ); ?>
            </h1>

            <div class="vigia-extras-layout">
                <div class="vigia-extras-main">
                    <nav class="nav-tab-wrapper vigia-nav-tabs">
                        <?php
                        // The robots tab is never ceded: it keeps VigIA's compliance
                        // monitor and 403 blocking; only its rule editor delegates.
                        foreach ( $tabs as $tab_id => $tab_name ) :
                            $vigia_is_ceded  = isset( $vigia_ceded_tabs[ $tab_id ] );
                            $vigia_tab_class = 'nav-tab';
                            if ( $current_tab === $tab_id ) {
                                $vigia_tab_class .= ' nav-tab-active';
                            }
                            // Dimmed the same way when only a network administrator
                            // may change it (2.8.3), with a lock instead of the arrow.
                            $vigia_is_locked = ( 'llms' === $tab_id && $vigia_llms_locked );
                            if ( $vigia_is_ceded || $vigia_is_locked ) {
                                $vigia_tab_class .= ' vigia-tab-ceded';
                            }
                            ?>
                            <a href="<?php echo esc_url( admin_url( 'admin.php?page=vigia-extras&tab=' . $tab_id ) ); ?>"
                               class="<?php echo esc_attr( $vigia_tab_class ); ?>"
                               <?php if ( $vigia_is_ceded ) : ?>title="<?php echo esc_attr__( 'Managed by Visibility — configure it on the Visibility settings screen.', 'vigia' ); ?>"<?php elseif ( $vigia_is_locked ) : ?>title="<?php echo esc_attr__( 'Only a network administrator can change this on this network.', 'vigia' ); ?>"<?php endif; ?>>
                                <?php echo esc_html( $tab_name ); ?>
                                <?php if ( $vigia_is_ceded ) : ?><span class="vigia-tab-ceded-badge dashicons dashicons-external" aria-hidden="true"></span><?php elseif ( $vigia_is_locked ) : ?><span class="vigia-tab-ceded-badge dashicons dashicons-lock" aria-hidden="true"></span><?php endif; ?>
                            </a>
                        <?php endforeach; ?>
                    </nav>

                    <div class="vigia-extras-content<?php echo $vigia_current_ceded ? ' vigia-extras-content--ceded' : ''; ?>">
                        <?php if ( $vigia_current_locked ) : ?>
                        <div class="vigia-notice vigia-notice-info">
                            <p>
                                <span class="dashicons dashicons-lock"></span>
                                <?php echo esc_html( VigIA_LLMS_Generator::root_llms_locked_message() ); ?>
                            </p>
                        </div>
                        <?php endif; ?>
                        <?php if ( $vigia_current_ceded || $vigia_current_locked ) : ?>
                        <fieldset class="vigia-ceded-fieldset" disabled>
                        <?php endif; ?>
                        <?php
                        switch ( $current_tab ) {
                            case 'llms':
                                self::render_llms_tab();
                                break;
                            case 'markdown':
                                self::render_markdown_tab();
                                break;
                            case 'jsonld':
                                self::render_jsonld_tab();
                                break;
                            case 'alerts':
                                self::render_alerts_tab();
                                break;
                            case 'mcp':
                                self::render_mcp_tab();
                                break;
                            default:
                                self::render_robots_tab();
                                break;
                        }
                        ?>
                        <?php if ( $vigia_current_ceded || $vigia_current_locked ) : ?>
                        </fieldset>
                        <?php endif; ?>
                    </div>
                </div>

                <aside class="vigia-extras-sidebar">
                    <?php self::render_sidebar_promos(); ?>
                </aside>
            </div>
        </div>
        <?php
    }

    /**
     * Extras tabs fully owned by Visibility when it is actively emitting that
     * signal, as tab_id => signal. Used to dim the duplicated tabs (llms,
     * Markdown, JSON-LD) without removing them, so a site without Visibility still
     * sees them in full. The robots tab is excluded on purpose: VigIA keeps the
     * compliance monitor and 403 blocking there, and only its rule editor reads
     * from Visibility. The JSON-LD tab is not in it while AI Discovery has
     * something to do, and only its identity settings are disabled then (2.8.8).
     *
     * @return array<string,string>
     */
    private static function ceded_tabs() {
        if ( ! class_exists( 'VigIA_Sibling_Visibility' ) ) {
            return array();
        }
        $map   = array(
            'llms'     => 'llms',
            'markdown' => 'markdown',
            'jsonld'   => 'identity',
        );
        $ceded = array();
        foreach ( $map as $tab_id => $signal ) {
            if ( VigIA_Sibling_Visibility::should_defer( $signal ) ) {
                $ceded[ $tab_id ] = $signal;
            }
        }
        if ( isset( $ceded['jsonld'] ) && VigIA_JsonLD_Generator::ai_discovery_is_live() ) {
            unset( $ceded['jsonld'] );
        }
        return $ceded;
    }

    /**
     * Render robots.txt and blocking tab
     */
    /**
     * Print a neutral coexistence notice when the Visibility sibling owns an
     * emission signal that VigIA has yielded.
     *
     * The AyudaWP family splits by nature: Visibility emits the AI/search signals
     * (identity schema, llms.txt, Markdown, robots-for-AI) and VigIA observes and
     * controls (analytics, stats, PHP/403 blocking, alerts). When Visibility is
     * emitting a signal, VigIA steps back to avoid duplicates and shows this
     * notice so the now-inert controls below make sense. This is coordination
     * between siblings, not the third-party "duplicate schema" conflict.
     *
     * @param string $signal Signal key: identity, llms, markdown, robots.
     * @param string $detail Sentence describing what Visibility handles and where.
     */
    private static function render_visibility_coexistence_notice( $signal, $detail ) {
        if ( ! class_exists( 'VigIA_Sibling_Visibility' ) || ! VigIA_Sibling_Visibility::should_defer( $signal ) ) {
            return;
        }
        ?>
        <div class="vigia-notice vigia-notice-info vigia-visibility-coexistence">
            <p>
                <span class="dashicons dashicons-info-outline"></span>
                <?php
                echo wp_kses(
                    sprintf(
                        /* translators: %s: Visibility plugin name, in bold. */
                        __( '%s is active and now owns this signal, so VigIA has stepped back to avoid duplicates.', 'vigia' ),
                        '<strong>' . esc_html( VigIA_Sibling_Visibility::name() ) . '</strong>'
                    ),
                    array( 'strong' => array() )
                );
                echo ' ' . esc_html( $detail ) . ' ';
                esc_html_e( 'VigIA keeps measuring and controlling: crawler analytics, stats, blocking and alerts are unaffected.', 'vigia' );
                ?>
            </p>
        </div>
        <?php
    }

    /**
     * Always-on notice for a Visibility-managed signal tab (llms.txt, Markdown,
     * JSON-LD). One of three messages, two colours:
     *   - Visibility active and emitting this signal -> blue: it owns it (the tab's
     *     controls are disabled separately, see render_page()).
     *   - Visibility active but this signal off       -> blue: enable it there.
     *   - Visibility not active                        -> orange promotion, with a
     *     different pitch depending on whether another SEO plugin is running, plus a
     *     one-click Get Visibility button.
     *
     * @param string $signal       Signal key: identity, llms, markdown.
     * @param string $ceded_detail Sentence for the blue "owns it" case.
     * @param string $what         Short feature label, e.g. "llms.txt".
     */
    private static function render_visibility_signal_notice( $signal, $ceded_detail, $what ) {
        $has    = class_exists( 'VigIA_Sibling_Visibility' );
        $active = $has && VigIA_Sibling_Visibility::is_active();
        $ceding = $has && VigIA_Sibling_Visibility::should_defer( $signal );
        $name   = $has ? VigIA_Sibling_Visibility::name() : 'Visibility';

        if ( $ceding ) {
            ?>
            <div class="vigia-notice vigia-notice-info vigia-visibility-coexistence">
                <p>
                    <span class="dashicons dashicons-info-outline"></span>
                    <?php
                    echo wp_kses(
                        sprintf(
                            /* translators: %s: Visibility plugin name, in bold. */
                            __( '%s is active and now owns this signal, so VigIA has stepped back to avoid duplicates.', 'vigia' ),
                            '<strong>' . esc_html( $name ) . '</strong>'
                        ),
                        array( 'strong' => array() )
                    );
                    echo ' ' . esc_html( $ceded_detail ) . ' ';
                    esc_html_e( 'VigIA keeps measuring and controlling: crawler analytics, stats, blocking and alerts are unaffected.', 'vigia' );
                    ?>
                </p>
            </div>
            <?php
            return;
        }

        if ( $active ) {
            ?>
            <div class="vigia-notice vigia-notice-info">
                <p>
                    <span class="dashicons dashicons-info-outline"></span>
                    <?php
                    echo wp_kses(
                        sprintf(
                            /* translators: 1: Visibility plugin name in bold; 2: feature label, e.g. llms.txt. */
                            __( '%1$s is active. Turn on %2$s there to manage it from one coordinated place; VigIA keeps measuring and enforcing.', 'vigia' ),
                            '<strong>' . esc_html( $name ) . '</strong>',
                            esc_html( $what )
                        ),
                        array( 'strong' => array() )
                    );
                    ?>
                </p>
            </div>
            <?php
            return;
        }

        // Visibility not active: orange promotion, with a different pitch depending
        // on whether another SEO plugin is running. Reuses the analyzer's SEO
        // detector so the plugin list lives in one place.
        if ( ! class_exists( 'VigIA_Visibility_Analyzer' ) && defined( 'VIGIA_PLUGIN_DIR' ) ) {
            require_once VIGIA_PLUGIN_DIR . 'includes/class-visibility-analyzer.php';
        }
        $other_seo = ( class_exists( 'VigIA_Visibility_Analyzer' ) && method_exists( 'VigIA_Visibility_Analyzer', 'detect_seo_plugin' ) )
            ? ( false !== VigIA_Visibility_Analyzer::detect_seo_plugin() )
            : false;

        $install_url = admin_url( 'plugin-install.php?tab=plugin-information&plugin=native-aeo-pack&TB_iframe=true&width=772&height=618' );
        ?>
        <div class="vigia-notice vigia-notice-promo">
            <p>
                <span class="dashicons dashicons-visibility"></span>
                <?php
                if ( $other_seo ) {
                    printf(
                        /* translators: %s: feature label, e.g. llms.txt. */
                        esc_html__( 'Visibility does everything your SEO plugin does, but generates %s natively while VigIA measures and enforces it: one coordinated SEO and AI stack, for more traffic and authority from search and AI.', 'vigia' ),
                        esc_html( $what )
                    );
                } else {
                    printf(
                        /* translators: %s: feature label, e.g. llms.txt. */
                        esc_html__( 'Let Visibility generate %s natively while VigIA measures and enforces it: the complete SEO and AI stack.', 'vigia' ),
                        esc_html( $what )
                    );
                }
                ?>
                <a href="<?php echo esc_url( $install_url ); ?>" class="thickbox">&rarr; <?php esc_html_e( 'Get Visibility', 'vigia' ); ?></a>
            </p>
        </div>
        <?php
    }

    /**
     * Explain the content types missing from the picker above.
     *
     * Courses, lessons and memberships are withheld while their plugin is
     * running: they are gated in its own templates, and these files are built
     * without one. Printing nothing when no such plugin is installed keeps the
     * screen quiet on the sites this never affects.
     */
    private static function render_gated_types_notice() {
        $labels = VigIA_Content_Access::gated_type_labels();

        if ( empty( $labels ) ) {
            return;
        }
        ?>
        <div class="vigia-notice vigia-notice-info">
            <p>
                <span class="dashicons dashicons-info-outline"></span>
                <?php
                echo esc_html(
                    sprintf(
                        /* translators: %s: comma-separated list of content type names, e.g. "Courses, Lessons". */
                        __( 'Not listed: %s. Your course or membership plugin decides who reads these, and it does that when the page is built. These files are built without one, so VigIA cannot tell an open entry from a paid one and leaves them out.', 'vigia' ),
                        implode( ', ', $labels )
                    )
                );
                ?>
            </p>
        </div>
        <?php
    }

    private static function render_robots_tab() {
        $blocked_crawlers = VigIA_Blocker::get_blocked_crawlers();
        $robots_rules     = VigIA_Robots_Manager::get_ai_rules();
        $compliance       = VigIA_Robots_Manager::get_compliance_data();
        $all_crawlers     = VigIA_Crawler_Detector::get_all_crawlers();
        $category_labels  = VigIA_Crawler_Detector::get_category_labels();
        $category_colors  = VigIA_Crawler_Detector::get_category_colors();

        // Both selectors below list them by name, custom crawlers included.
        uasort(
            $all_crawlers,
            static function ( $a, $b ) {
                return strcasecmp( remove_accents( $a['name'] ), remove_accents( $b['name'] ) );
            }
        );

        // When Visibility owns the robots-for-AI signal, the rule CRUD is a
        // no-op (see VigIA_Robots_Manager, ceded in 2.4.0): the rules listed
        // here come from Visibility and are read-only. Hide the Add form and
        // the Remove buttons; the preview, the compliance monitor and the PHP
        // blocking below stay fully functional.
        $rules_ceded = class_exists( 'VigIA_Sibling_Visibility' ) && VigIA_Sibling_Visibility::should_defer( 'robots' );

        // Read-only the same way for a user who may not change the robots.txt
        // that the whole network serves (2.8.3). Blocking by PHP stays.
        $rules_locked = VigIA_Robots_Manager::root_robots_locked();
        $rules_ceded  = $rules_ceded || $rules_locked;

        // Detect if physical robots.txt exists or use virtual.
        $physical_robots = ABSPATH . 'robots.txt';
        $robots_url      = file_exists( $physical_robots ) ? home_url( '/robots.txt' ) : home_url( '/?robots=1' );
        ?>

        <div class="vigia-extras-section">
            <h2><span class="dashicons dashicons-admin-site-alt3"></span> <?php esc_html_e( 'Robots.txt Disallow', 'vigia' ); ?></h2>
            <p class="description">
                <?php esc_html_e( 'Manage which AI crawlers can access your site via robots.txt. Note: robots.txt is advisory only - crawlers may choose to ignore it.', 'vigia' ); ?>
            </p>

            <?php
            self::render_visibility_coexistence_notice(
                'robots',
                __( 'Manage the robots.txt rules for AI crawlers from Visibility; VigIA still enforces hard blocks via PHP (HTTP 403).', 'vigia' )
            );
            ?>

            <?php if ( $rules_locked ) : ?>
                <div class="vigia-notice vigia-notice-info">
                    <p>
                        <span class="dashicons dashicons-lock"></span>
                        <?php echo esc_html( VigIA_Robots_Manager::root_robots_locked_message() ); ?>
                        <?php esc_html_e( 'Blocking crawlers with HTTP 403 on this site is unaffected.', 'vigia' ); ?>
                    </p>
                </div>
            <?php endif; ?>

            <div class="vigia-robots-container">
                <!-- Current robots.txt preview -->
                <div class="vigia-robots-preview">
                    <h3><?php esc_html_e( 'Current robots.txt preview', 'vigia' ); ?></h3>
                    <pre id="vigia-robots-preview"><?php echo esc_html( VigIA_Robots_Manager::get_preview() ); ?></pre>
                    <p class="description">
                        <a href="<?php echo esc_url( $robots_url ); ?>" target="_blank" rel="noopener noreferrer">
                            <?php esc_html_e( 'View live robots.txt', 'vigia' ); ?> <span class="dashicons dashicons-external"></span>
                        </a>
                        <?php if ( ! file_exists( $physical_robots ) ) : ?>
                            <span class="vigia-robots-type">(<?php esc_html_e( 'virtual', 'vigia' ); ?>)</span>
                        <?php endif; ?>
                    </p>
                </div>

                <!-- Disallow rules -->
                <div class="vigia-robots-rules">
                    <div class="vigia-table-header">
                        <h3><?php esc_html_e( 'AI Crawler rules', 'vigia' ); ?></h3>
                        <div class="vigia-pager" id="vigia-disallow-pager"></div>
                    </div>
                    
                    <?php if ( ! empty( $robots_rules['disallow'] ) ) : ?>
                        <table class="wp-list-table widefat fixed striped" id="vigia-disallow-table">
                            <thead>
                                <tr>
                                    <th><?php esc_html_e( 'Crawler', 'vigia' ); ?></th>
                                    <th><?php esc_html_e( 'Status', 'vigia' ); ?></th>
                                    <?php if ( ! $rules_ceded ) : ?>
                                        <th><?php esc_html_e( 'Actions', 'vigia' ); ?></th>
                                    <?php endif; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ( $robots_rules['disallow'] as $crawler ) : ?>
                                    <tr>
                                        <td><?php echo esc_html( $crawler ); ?></td>
                                        <td>
                                            <span class="vigia-status vigia-status-disallow"><?php esc_html_e( 'Disallow', 'vigia' ); ?></span>
                                        </td>
                                        <?php if ( ! $rules_ceded ) : ?>
                                            <td>
                                                <button type="button" class="button button-small vigia-remove-robots-rule"
                                                        data-crawler="<?php echo esc_attr( $crawler ); ?>" data-action="disallow">
                                                    <?php esc_html_e( 'Remove', 'vigia' ); ?>
                                                </button>
                                            </td>
                                        <?php endif; ?>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else : ?>
                        <p class="vigia-no-rules"><?php esc_html_e( 'No robots.txt rules configured for AI crawlers.', 'vigia' ); ?></p>
                    <?php endif; ?>

                    <?php if ( ! $rules_ceded ) : ?>
                        <!-- Add rule form -->
                        <div class="vigia-add-rule-form">
                            <h4><?php esc_html_e( 'Add robots.txt rule', 'vigia' ); ?></h4>
                            <div class="vigia-form-row">
                                <select id="vigia-robots-crawler">
                                    <option value=""><?php esc_html_e( 'Select crawler...', 'vigia' ); ?></option>
                                    <?php foreach ( $all_crawlers as $pattern => $crawler ) : ?>
                                        <?php if ( ! in_array( $crawler['name'], $robots_rules['disallow'], true ) ) : ?>
                                            <option value="<?php echo esc_attr( $crawler['name'] ); ?>">
                                                <?php echo esc_html( $crawler['name'] . ' (' . $crawler['company'] . ')' ); ?>
                                            </option>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </select>
                                <button type="button" id="vigia-add-disallow" class="button button-secondary">
                                    <?php esc_html_e( 'Add Disallow', 'vigia' ); ?>
                                </button>
                            </div>
                            <p class="description vigia-crawler-note" role="status"></p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Compliance panel -->
            <?php if ( ! empty( $robots_rules['disallow'] ) ) : ?>
            <div class="vigia-compliance-panel">
                <div class="vigia-table-header">
                    <h3><span class="dashicons dashicons-shield"></span> <?php esc_html_e( 'Compliance check', 'vigia' ); ?></h3>
                    <div class="vigia-pager" id="vigia-compliance-pager"></div>
                </div>
                <p class="description"><?php esc_html_e( 'Crawlers that visited your site in the last 30 days despite being in your Disallow list:', 'vigia' ); ?></p>
                
                <?php if ( ! empty( $compliance['non_compliant'] ) ) : ?>
                    <table class="wp-list-table widefat fixed striped vigia-non-compliant" id="vigia-compliance-table">
                        <thead>
                            <tr>
                                <th><?php esc_html_e( 'Crawler', 'vigia' ); ?></th>
                                <th><?php esc_html_e( 'Visits', 'vigia' ); ?></th>
                                <th><?php esc_html_e( 'Last visit', 'vigia' ); ?></th>
                                <th><?php esc_html_e( 'Actions', 'vigia' ); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ( $compliance['non_compliant'] as $crawler => $data ) : ?>
                                <tr class="vigia-row-warning">
                                    <td>
                                        <span class="dashicons dashicons-warning" style="color: #d63638;"></span>
                                        <?php echo esc_html( $crawler ); ?>
                                    </td>
                                    <td><?php echo esc_html( number_format_i18n( $data['visits'] ) ); ?></td>
                                    <td><?php echo esc_html( $data['last_visit'] ); ?></td>
                                    <td>
                                        <?php if ( ! VigIA_Blocker::is_blocked( $crawler ) ) : ?>
                                            <button type="button" class="button button-small vigia-block-php" 
                                                    data-crawler="<?php echo esc_attr( $crawler ); ?>">
                                                <?php esc_html_e( 'Block via PHP', 'vigia' ); ?>
                                            </button>
                                        <?php else : ?>
                                            <span class="vigia-already-blocked"><?php esc_html_e( 'Already blocked via PHP', 'vigia' ); ?></span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else : ?>
                    <p class="vigia-compliance-ok">
                        <span class="dashicons dashicons-yes-alt" style="color: #00a32a;"></span>
                        <?php esc_html_e( 'All crawlers in your Disallow list are respecting your robots.txt (no visits in the last 30 days).', 'vigia' ); ?>
                    </p>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>

        <hr class="vigia-section-divider">

        <div class="vigia-extras-section">
            <h2><span class="dashicons dashicons-dismiss"></span> <?php esc_html_e( 'PHP Blocking', 'vigia' ); ?></h2>
            <p class="description">
                <?php esc_html_e( 'Block crawlers at PHP level by User-Agent or IP address. This is more effective than robots.txt as it returns a 403 Forbidden response.', 'vigia' ); ?>
            </p>

            <div class="vigia-notice vigia-notice-warning">
                <p>
                    <strong><?php esc_html_e( 'Warning:', 'vigia' ); ?></strong>
                    <?php esc_html_e( 'PHP blocking will completely prevent blocked crawlers from accessing your site. Make sure you understand the implications before blocking.', 'vigia' ); ?>
                    <a href="<?php echo esc_url( 'https://wordpress.org/plugins/vigia/#will%20blocking%20crawlers%20affect%20my%20seo%3F' ); ?>" target="_blank" rel="noopener noreferrer">
                        <?php esc_html_e( 'Will blocking crawlers affect my SEO?', 'vigia' ); ?> <span class="dashicons dashicons-external"></span>
                    </a>
                </p>
            </div>

            <!-- User-Agent blocks -->
            <div class="vigia-blocking-subsection">
                <div class="vigia-table-header">
                    <h3><?php esc_html_e( 'Blocked User-Agents', 'vigia' ); ?></h3>
                    <div class="vigia-pager" id="vigia-ua-blocks-pager"></div>
                </div>
                <?php
                $ua_blocks = VigIA_Blocker::get_blocked_by_type( 'useragent' );
                if ( ! empty( $ua_blocks ) ) :
                    ?>
                    <table class="wp-list-table widefat fixed striped" id="vigia-ua-blocks-table">
                        <thead>
                            <tr>
                                <th><?php esc_html_e( 'Name', 'vigia' ); ?></th>
                                <th><?php esc_html_e( 'User-Agent pattern', 'vigia' ); ?></th>
                                <th><?php esc_html_e( 'Blocked since', 'vigia' ); ?></th>
                                <th><?php esc_html_e( 'Actions', 'vigia' ); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ( $ua_blocks as $block ) : ?>
                                <tr>
                                    <td><?php echo esc_html( $block['name'] ); ?></td>
                                    <td><code><?php echo esc_html( $block['pattern'] ); ?></code></td>
                                    <td><?php echo esc_html( $block['blocked_at'] ); ?></td>
                                    <td>
                                        <button type="button" class="button button-small button-link-delete vigia-unblock" 
                                                data-id="<?php echo esc_attr( $block['id'] ); ?>" data-type="useragent">
                                            <?php esc_html_e( 'Unblock', 'vigia' ); ?>
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else : ?>
                    <p class="vigia-no-blocked"><?php esc_html_e( 'No User-Agent blocks configured.', 'vigia' ); ?></p>
                <?php endif; ?>

                <!-- Add User-Agent block form -->
                <div class="vigia-add-block-form">
                    <h4><?php esc_html_e( 'Block by User-Agent', 'vigia' ); ?></h4>
                    <div class="vigia-form-row">
                        <select id="vigia-block-crawler">
                            <option value=""><?php esc_html_e( 'Select crawler...', 'vigia' ); ?></option>
                            <?php foreach ( $all_crawlers as $pattern => $crawler ) : ?>
                                <?php if ( ! VigIA_Blocker::is_useragent_blocked( $pattern ) ) : ?>
                                    <option value="<?php echo esc_attr( $crawler['name'] ); ?>" data-useragent="<?php echo esc_attr( $pattern ); ?>">
                                        <?php echo esc_html( $crawler['name'] . ' (' . $crawler['company'] . ')' ); ?>
                                    </option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                        <button type="button" id="vigia-add-block-ua" class="button button-secondary">
                            <?php esc_html_e( 'Block', 'vigia' ); ?>
                        </button>
                    </div>
                    <p class="description vigia-crawler-note" role="status"></p>
                    <p class="description" style="margin-top: 10px;">
                        <?php esc_html_e( 'Or add custom User-Agent:', 'vigia' ); ?>
                    </p>
                    <div class="vigia-form-row" style="margin-top: 8px;">
                        <input type="text" id="vigia-custom-ua-name" placeholder="<?php esc_attr_e( 'Name (e.g., CustomBot)', 'vigia' ); ?>" style="width: 150px;">
                        <input type="text" id="vigia-custom-ua-pattern" placeholder="<?php esc_attr_e( 'Pattern (e.g., CustomBot/1.0)', 'vigia' ); ?>" style="width: 200px;">
                        <button type="button" id="vigia-add-custom-block-ua" class="button button-secondary">
                            <?php esc_html_e( 'Block', 'vigia' ); ?>
                        </button>
                    </div>
                </div>
            </div>

            <!-- IP blocks -->
            <div class="vigia-blocking-subsection" style="margin-top: 25px;">
                <div class="vigia-table-header">
                    <h3><?php esc_html_e( 'Blocked IP Addresses', 'vigia' ); ?></h3>
                    <div class="vigia-pager" id="vigia-ip-blocks-pager"></div>
                </div>
                <?php
                $ip_blocks = VigIA_Blocker::get_blocked_by_type( 'ip' );
                if ( ! empty( $ip_blocks ) ) :
                    ?>
                    <table class="wp-list-table widefat fixed striped" id="vigia-ip-blocks-table">
                        <thead>
                            <tr>
                                <th><?php esc_html_e( 'Name/Note', 'vigia' ); ?></th>
                                <th><?php esc_html_e( 'IP Address', 'vigia' ); ?></th>
                                <th><?php esc_html_e( 'Blocked since', 'vigia' ); ?></th>
                                <th><?php esc_html_e( 'Actions', 'vigia' ); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ( $ip_blocks as $block ) : ?>
                                <tr>
                                    <td><?php echo esc_html( $block['name'] ); ?></td>
                                    <td><code><?php echo esc_html( $block['pattern'] ); ?></code></td>
                                    <td><?php echo esc_html( $block['blocked_at'] ); ?></td>
                                    <td>
                                        <button type="button" class="button button-small button-link-delete vigia-unblock" 
                                                data-id="<?php echo esc_attr( $block['id'] ); ?>" data-type="ip">
                                            <?php esc_html_e( 'Unblock', 'vigia' ); ?>
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else : ?>
                    <p class="vigia-no-blocked"><?php esc_html_e( 'No IP blocks configured.', 'vigia' ); ?></p>
                <?php endif; ?>

                <!-- Add IP block form -->
                <div class="vigia-add-block-form">
                    <h4><?php esc_html_e( 'Block by IP Address', 'vigia' ); ?></h4>
                    <div class="vigia-form-row">
                        <input type="text" id="vigia-block-ip-name" placeholder="<?php esc_attr_e( 'Name/Note (optional)', 'vigia' ); ?>" style="width: 150px;">
                        <input type="text" id="vigia-block-ip" placeholder="<?php esc_attr_e( 'IP Address (e.g., 192.168.1.1)', 'vigia' ); ?>" style="width: 180px;">
                        <button type="button" id="vigia-add-block-ip" class="button button-secondary">
                            <?php esc_html_e( 'Block IP', 'vigia' ); ?>
                        </button>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Render email alerts tab
     */
    private static function render_alerts_tab() {
        $settings           = VigIA_Email_Alerts::get_settings();
        $frequency_options  = VigIA_Email_Alerts::get_frequency_options();
        $level_options      = VigIA_Email_Alerts::get_level_options();
        ?>

        <div class="vigia-extras-section">
            <h2><span class="dashicons dashicons-email-alt"></span> <?php esc_html_e( 'Email Alerts', 'vigia' ); ?></h2>
            <p class="description">
                <?php esc_html_e( 'Receive periodic reports about AI crawler activity on your site.', 'vigia' ); ?>
            </p>

            <div class="vigia-email-settings">
                <table class="form-table">
                    <tr>
                        <th scope="row"><?php esc_html_e( 'Enable alerts', 'vigia' ); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" id="vigia-email-enabled" <?php checked( $settings['enabled'] ); ?>>
                                <?php esc_html_e( 'Send periodic email reports', 'vigia' ); ?>
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="vigia-email-address"><?php esc_html_e( 'Email address', 'vigia' ); ?></label></th>
                        <td>
                            <input type="email" id="vigia-email-address" class="regular-text" value="<?php echo esc_attr( $settings['email'] ); ?>">
                            <p class="description"><?php esc_html_e( 'Leave empty to use admin email.', 'vigia' ); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="vigia-email-frequency"><?php esc_html_e( 'Frequency', 'vigia' ); ?></label></th>
                        <td>
                            <select id="vigia-email-frequency">
                                <?php foreach ( $frequency_options as $value => $label ) : ?>
                                    <option value="<?php echo esc_attr( $value ); ?>" <?php selected( $settings['frequency'], $value ); ?>>
                                        <?php echo esc_html( $label ); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="vigia-email-level"><?php esc_html_e( 'Detail level', 'vigia' ); ?></label></th>
                        <td>
                            <select id="vigia-email-level">
                                <?php foreach ( $level_options as $value => $label ) : ?>
                                    <option value="<?php echo esc_attr( $value ); ?>" <?php selected( $settings['level'], $value ); ?>>
                                        <?php echo esc_html( $label ); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                </table>

                <div class="vigia-email-actions">
                    <button type="button" id="vigia-save-email-settings" class="button button-primary">
                        <?php esc_html_e( 'Save settings', 'vigia' ); ?>
                    </button>
                    <button type="button" id="vigia-test-email" class="button button-secondary">
                        <?php esc_html_e( 'Send test email', 'vigia' ); ?>
                    </button>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Say how this site's llms files are delivered, and warn when a physical
     * file at the root is answering where it should not.
     *
     * @since 2.7.0
     *
     * @param array|false $info File info of one of this site's files, as
     *                          VigIA_LLMS_Generator::get_file_info() gives it.
     */
    private static function render_llms_delivery_status( $info ) {
        // A subsite of a network, with the main site's physical file at the root
        // every domain of the network shares. Nothing this site does changes it.
        if ( VigIA_LLMS_Generator::is_shadowed( 'llms.txt' ) || VigIA_LLMS_Generator::is_shadowed( 'llms-full.txt' ) ) {
            ?>
            <div class="vigia-notice vigia-notice-warning">
                <p>
                    <span class="dashicons dashicons-warning"></span>
                    <?php esc_html_e( 'The main site of this network has a physical llms file at the network root, and the web server answers with it on every domain, this one included. This site\'s own file takes over once the main site sets its Delivery to Served by WordPress and generates its files, or that file is deleted from the server.', 'vigia' ); ?>
                </p>
            </div>
            <?php
        }

        if ( ! $info ) {
            return;
        }

        $at_root = ( 'file' === $info['delivery'] );

        // The file at the root is this site's and its delivery says WordPress.
        // Generating removes it, unless WordPress cannot delete from that folder,
        // which is the very reason this delivery is often chosen.
        if ( $at_root && 'virtual' === VigIA_LLMS_Generator::delivery_mode() ) {
            ?>
            <div class="vigia-notice vigia-notice-warning">
                <p>
                    <span class="dashicons dashicons-warning"></span>
                    <?php esc_html_e( 'A physical file at the site root is answering in place of the copy served by WordPress. Save and generate removes it. If it is still there afterwards, WordPress cannot delete it and it has to be removed from the server.', 'vigia' ); ?>
                </p>
            </div>
            <?php
            return;
        }

        // The main site of a network, with its files at the root all the sites
        // share. It works, and it reaches every other domain.
        if ( $at_root && is_multisite() ) {
            ?>
            <div class="vigia-notice vigia-notice-warning">
                <p>
                    <span class="dashicons dashicons-warning"></span>
                    <?php esc_html_e( 'On a network the files at the site root are answered on every domain, not only on this site. Set Delivery to Served by WordPress and generate, and each site can have its own.', 'vigia' ); ?>
                </p>
            </div>
            <?php
        }
        ?>
        <p class="vigia-last-generated">
            <?php
            if ( $at_root ) {
                esc_html_e( 'Physical files at the site root.', 'vigia' );
            } else {
                esc_html_e( 'Served by WordPress from this site\'s uploads folder.', 'vigia' );
            }
            ?>
        </p>
        <?php
        if ( $at_root ) {
            self::render_llms_charset_notice();
        }
    }

    /**
     * Warn when the web server sends the physical files without saying they
     * are UTF-8, or when VigIA could not ask it.
     *
     * @since 2.8.3
     */
    private static function render_llms_charset_notice() {
        $check = VigIA_LLMS_Generator::get_charset_check();

        if ( ! $check || 'ok' === $check['status'] ) {
            return;
        }

        if ( 'missing' === $check['status'] ) {
            $type = '' !== $check['content_type'] ? $check['content_type'] : __( 'none', 'vigia' );
            ?>
            <div class="vigia-notice vigia-notice-warning">
                <p>
                    <span class="dashicons dashicons-warning"></span>
                    <?php
                    printf(
                        /* translators: %s: Content-Type header the web server sent for llms.txt, for example "text/plain". */
                        esc_html__( 'Your web server sends llms.txt without saying it is UTF-8 (Content-Type: %s). Browsers and some AI tools then show accented letters as odd symbols, although the file itself is correct. Set Delivery to Served by WordPress and generate again: WordPress sends the files as UTF-8. Your host can also fix it by adding a UTF-8 charset to .txt files.', 'vigia' ),
                        '<code>' . esc_html( $type ) . '</code>'
                    );
                    ?>
                </p>
            </div>
            <?php
            return;
        }
        ?>
        <div class="vigia-notice vigia-notice-info">
            <p>
                <span class="dashicons dashicons-info"></span>
                <?php esc_html_e( 'VigIA could not check how your web server sends llms.txt: its request to the file did not get an answer. If accented letters look wrong when you open llms.txt, set Delivery to Served by WordPress and generate again.', 'vigia' ); ?>
            </p>
        </div>
        <?php
    }

    /**
     * Render LLMs.txt tab (v1.2.0 - completely rewritten)
     */
    private static function render_llms_tab() {
        $settings         = VigIA_LLMS_Generator::get_settings();
        $llms_exists      = VigIA_LLMS_Generator::llms_exists();
        $llms_full_exists = VigIA_LLMS_Generator::llms_full_exists();
        $llms_info        = VigIA_LLMS_Generator::get_file_info( 'llms.txt' );
        $llms_full_info   = VigIA_LLMS_Generator::get_file_info( 'llms-full.txt' );
        $post_types       = VigIA_LLMS_Generator::get_public_post_types();
        $seo_plugin       = VigIA_LLMS_Generator::detect_seo_plugin();
        $noindexer        = VigIA_LLMS_Generator::detect_noindexer();
        ?>

        <div class="vigia-extras-section">
            <h2><span class="dashicons dashicons-media-text"></span> <?php esc_html_e( 'LLMs.txt Generator', 'vigia' ); ?></h2>
            <p class="description">
                <?php esc_html_e( 'Generate llms.txt and llms-full.txt files to help AI systems understand your site structure and content.', 'vigia' ); ?>
                <a href="<?php
                    /* translators: URL to llms.txt documentation article. Replace with localized version if available. */
                    echo esc_url( __( 'https://wphelp.blog/llms-txt-and-llms-full-txt-files-what-are-they-are-they-useful-updated/', 'vigia' ) );
                ?>" target="_blank" rel="noopener noreferrer">
                    <?php esc_html_e( 'Learn more about llms.txt', 'vigia' ); ?> <span class="dashicons dashicons-external"></span>
                </a>
            </p>

            <?php
            self::render_visibility_signal_notice(
                'llms',
                __( 'Manage llms.txt and llms-full.txt from Visibility; VigIA has removed its own copies so they do not shadow it.', 'vigia' ),
                __( 'llms.txt', 'vigia' )
            );
            ?>

            <!-- Current files status -->
            <div class="vigia-llms-status">
                <h3><?php esc_html_e( 'Current files', 'vigia' ); ?></h3>
                <div class="vigia-files-grid">
                    <div class="vigia-file-card <?php echo $llms_exists ? 'vigia-file-exists' : ''; ?>">
                        <span class="dashicons dashicons-<?php echo $llms_exists ? 'yes-alt' : 'minus'; ?>"></span>
                        <strong>llms.txt</strong>
                        <?php if ( $llms_info ) : ?>
                            <span class="vigia-file-size"><?php echo esc_html( size_format( $llms_info['size'] ) ); ?></span>
                            <a href="<?php echo esc_url( $llms_info['url'] ); ?>" target="_blank" rel="noopener noreferrer" class="vigia-file-link">
                                <?php esc_html_e( 'View', 'vigia' ); ?>
                            </a>
                        <?php else : ?>
                            <span class="vigia-file-missing"><?php esc_html_e( 'Not generated', 'vigia' ); ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="vigia-file-card <?php echo $llms_full_exists ? 'vigia-file-exists' : ''; ?>">
                        <span class="dashicons dashicons-<?php echo $llms_full_exists ? 'yes-alt' : 'minus'; ?>"></span>
                        <strong>llms-full.txt</strong>
                        <?php if ( $llms_full_info ) : ?>
                            <span class="vigia-file-size"><?php echo esc_html( size_format( $llms_full_info['size'] ) ); ?></span>
                            <a href="<?php echo esc_url( $llms_full_info['url'] ); ?>" target="_blank" rel="noopener noreferrer" class="vigia-file-link">
                                <?php esc_html_e( 'View', 'vigia' ); ?>
                            </a>
                        <?php else : ?>
                            <span class="vigia-file-missing"><?php esc_html_e( 'Not generated', 'vigia' ); ?></span>
                        <?php endif; ?>
                    </div>
                </div>
                <?php self::render_llms_delivery_status( $llms_info ? $llms_info : $llms_full_info ); ?>
                <?php if ( $llms_exists || $llms_full_exists ) : ?>
                    <?php
                    foreach ( array_filter( array( 'llms.txt' => $llms_info, 'llms-full.txt' => $llms_full_info ) ) as $file_name => $file_info ) :
                        ?>
                        <p class="vigia-last-generated">
                            <code><?php echo esc_html( $file_name ); ?></code>
                            <?php
                            /* translators: %s: formatted date/time */
                            printf( esc_html__( 'Last generated: %s', 'vigia' ), esc_html( VigIA_LLMS_Generator::get_last_generated_formatted( $file_info ) ) );
                            ?>
                        </p>
                    <?php endforeach; ?>
                    <div class="vigia-delete-buttons">
                        <?php if ( $llms_exists ) : ?>
                            <button type="button" class="vigia-delete-llms-file button button-link-delete" data-file="llms.txt">
                                <?php esc_html_e( 'Delete llms.txt', 'vigia' ); ?>
                            </button>
                        <?php endif; ?>
                        <?php if ( $llms_full_exists ) : ?>
                            <button type="button" class="vigia-delete-llms-file button button-link-delete" data-file="llms-full.txt">
                                <?php esc_html_e( 'Delete llms-full.txt', 'vigia' ); ?>
                            </button>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Generator form -->
            <div class="vigia-llms-generator">
                <h3><?php esc_html_e( 'Generate files', 'vigia' ); ?></h3>

                <!-- Site info -->
                <div class="vigia-llms-section">
                    <h4><?php esc_html_e( 'Site information', 'vigia' ); ?></h4>
                    <table class="form-table vigia-compact-table">
                        <tr>
                            <th scope="row"><label for="vigia-llms-site-name"><?php esc_html_e( 'Site name', 'vigia' ); ?></label></th>
                            <td>
                                <input type="text" id="vigia-llms-site-name" class="regular-text" value="<?php echo esc_attr( $settings['site_name'] ); ?>">
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="vigia-llms-description"><?php esc_html_e( 'Site description', 'vigia' ); ?></label></th>
                            <td>
                                <textarea id="vigia-llms-description" class="large-text" rows="2"><?php echo esc_textarea( $settings['site_description'] ); ?></textarea>
                            </td>
                        </tr>
                    </table>
                </div>

                <!-- Content selection by post type -->
                <div class="vigia-llms-section">
                    <h4><?php esc_html_e( 'Include by content type', 'vigia' ); ?></h4>
                    <p class="description"><?php esc_html_e( 'Select which content types to include in their entirety.', 'vigia' ); ?></p>
                    
                    <div class="vigia-post-types-grid" id="vigia-post-types">
                        <?php foreach ( $post_types as $pt ) : ?>
                            <label class="vigia-post-type-item">
                                <input type="checkbox" name="vigia_post_types[]" value="<?php echo esc_attr( $pt['name'] ); ?>"
                                    data-count="<?php echo esc_attr( $pt['count'] ); ?>"
                                    <?php checked( in_array( $pt['name'], $settings['post_types'], true ) ); ?>>
                                <span class="vigia-pt-label"><?php echo esc_html( $pt['label'] ); ?></span>
                                <span class="vigia-pt-count">(<?php echo esc_html( number_format_i18n( $pt['count'] ) ); ?>)</span>
                            </label>
                        <?php endforeach; ?>
                    </div>

                    <?php self::render_gated_types_notice(); ?>

                    <!-- Taxonomy filters (dynamic) -->
                    <div class="vigia-taxonomy-filters" id="vigia-taxonomy-filters" style="display: none;">
                        <h5><?php esc_html_e( 'Filter by taxonomy', 'vigia' ); ?></h5>
                        <p class="description"><?php esc_html_e( 'Optionally filter selected content types by their taxonomies. Leave empty to include all.', 'vigia' ); ?></p>
                        <div id="vigia-taxonomy-selectors"></div>
                    </div>
                </div>

                <!-- Manual includes -->
                <div class="vigia-llms-section">
                    <h4><?php esc_html_e( 'Additional content (manual)', 'vigia' ); ?></h4>
                    <p class="description"><?php esc_html_e( 'Search and add specific content not covered by the post type selection above.', 'vigia' ); ?></p>
                    
                    <div class="vigia-manual-selector">
                        <div class="vigia-search-input-wrap">
                            <input type="text" id="vigia-include-search" class="vigia-ajax-search" 
                                   placeholder="<?php esc_attr_e( 'Search content to add...', 'vigia' ); ?>" autocomplete="off">
                            <div class="vigia-search-results" id="vigia-include-results"></div>
                        </div>
                        <div class="vigia-selected-items" id="vigia-manual-includes">
                            <?php if ( ! empty( $settings['manual_includes'] ) ) : ?>
                                <?php foreach ( $settings['manual_includes'] as $post_id ) : ?>
                                    <?php
                                    $post = get_post( $post_id );
                                    if ( ! $post ) {
                                        continue;
                                    }
                                    ?>
                                    <span class="vigia-selected-item" data-id="<?php echo esc_attr( $post_id ); ?>">
                                        <?php echo esc_html( get_the_title( $post ) ); ?>
                                        <button type="button" class="vigia-remove-item">&times;</button>
                                    </span>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Manual excludes -->
                <div class="vigia-llms-section">
                    <h4><?php esc_html_e( 'Exclude content', 'vigia' ); ?></h4>
                    <p class="description"><?php esc_html_e( 'Exclude specific content from the generated files.', 'vigia' ); ?></p>
                    
                    <div class="vigia-manual-selector">
                        <div class="vigia-search-input-wrap">
                            <input type="text" id="vigia-exclude-search" class="vigia-ajax-search" 
                                   placeholder="<?php esc_attr_e( 'Search content to exclude...', 'vigia' ); ?>" autocomplete="off">
                            <div class="vigia-search-results" id="vigia-exclude-results"></div>
                        </div>
                        <div class="vigia-selected-items" id="vigia-manual-excludes">
                            <?php if ( ! empty( $settings['manual_excludes'] ) ) : ?>
                                <?php foreach ( $settings['manual_excludes'] as $post_id ) : ?>
                                    <?php
                                    $post = get_post( $post_id );
                                    if ( ! $post ) {
                                        continue;
                                    }
                                    ?>
                                    <span class="vigia-selected-item" data-id="<?php echo esc_attr( $post_id ); ?>">
                                        <?php echo esc_html( get_the_title( $post ) ); ?>
                                        <button type="button" class="vigia-remove-item">&times;</button>
                                    </span>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="vigia-pattern-excludes">
                        <label for="vigia-exclude-patterns"><?php esc_html_e( 'Exclude by URL pattern', 'vigia' ); ?></label>
                        <textarea id="vigia-exclude-patterns" class="large-text" rows="3" 
                                  placeholder="<?php esc_attr_e( "*/thank-you/*\n*/landing/*\n*-demo", 'vigia' ); ?>"><?php echo esc_textarea( $settings['exclude_patterns'] ); ?></textarea>
                        <p class="description"><?php esc_html_e( 'One pattern per line. Use * as wildcard. Example: */thank-you/* excludes all URLs containing /thank-you/', 'vigia' ); ?></p>
                    </div>
                </div>

                <!-- SEO integration -->
                <div class="vigia-llms-section">
                    <h4><?php esc_html_e( 'SEO integration', 'vigia' ); ?></h4>
                    <label class="vigia-checkbox-label">
                        <input type="checkbox" id="vigia-exclude-noindex" <?php checked( $settings['exclude_noindex'] ); ?>>
                        <?php esc_html_e( 'Exclude noindex content', 'vigia' ); ?>
                    </label>
                    <p class="description">
                        <?php esc_html_e( 'Automatically excludes posts marked as noindex by SEO plugins or NoIndexer.', 'vigia' ); ?>
                        <?php if ( $seo_plugin || $noindexer ) : ?>
                            <?php if ( $seo_plugin ) : ?>
                                <span class="vigia-seo-detected">
                                    <span class="dashicons dashicons-yes-alt"></span>
                                    <?php
                                    /* translators: %s: SEO plugin name */
                                    printf( esc_html__( 'Detected: %s', 'vigia' ), esc_html( $seo_plugin['name'] ) );
                                    ?>
                                </span>
                            <?php endif; ?>
                            <?php if ( $noindexer ) : ?>
                                <span class="vigia-seo-detected">
                                    <span class="dashicons dashicons-yes-alt"></span>
                                    <?php
                                    /* translators: %s: NoIndexer plugin name */
                                    printf( esc_html__( 'Detected: %s', 'vigia' ), esc_html( $noindexer['name'] ) );
                                    ?>
                                </span>
                            <?php endif; ?>
                        <?php else : ?>
                            <span class="vigia-seo-not-detected">
                                <?php esc_html_e( 'No supported SEO plugin or NoIndexer detected.', 'vigia' ); ?>
                            </span>
                        <?php endif; ?>
                    </p>
                </div>

                <!-- Full content options -->
                <div class="vigia-llms-section">
                    <h4><?php esc_html_e( 'Full content file', 'vigia' ); ?></h4>
                    <label class="vigia-checkbox-label">
                        <input type="checkbox" id="vigia-generate-full" <?php checked( $settings['generate_full'] ); ?>>
                        <?php esc_html_e( 'Also generate llms-full.txt with complete content', 'vigia' ); ?>
                    </label>
                    
                    <div class="vigia-full-options" id="vigia-full-options" style="<?php echo $settings['generate_full'] ? '' : 'display:none;'; ?>">
                        <p>
                            <label>
                                <input type="radio" name="vigia_full_mode" value="full" <?php checked( $settings['full_mode'], 'full' ); ?>>
                                <?php esc_html_e( 'Full content', 'vigia' ); ?>
                            </label>
                            <label style="margin-left: 20px;">
                                <input type="radio" name="vigia_full_mode" value="excerpt" <?php checked( $settings['full_mode'], 'excerpt' ); ?>>
                                <?php esc_html_e( 'Excerpt only (smaller file)', 'vigia' ); ?>
                            </label>
                        </p>
                    </div>
                </div>

                <!-- Delivery -->
                <div class="vigia-llms-section">
                    <h4><?php esc_html_e( 'Delivery', 'vigia' ); ?></h4>
                    <?php if ( is_multisite() && ! is_main_site() ) : ?>
                        <p class="description"><?php esc_html_e( 'In a multisite network each site has its own files, kept in its uploads folder and served by WordPress at that site\'s address.', 'vigia' ); ?></p>
                    <?php else : ?>
                        <?php $delivery = VigIA_LLMS_Generator::delivery_mode( $settings ); ?>
                        <p class="description">
                            <?php esc_html_e( 'Served by WordPress keeps the files in the uploads folder and answers at the same addresses. Use it when the site root is not writable, or to see in your stats which AI crawlers read these files.', 'vigia' ); ?>
                            <?php if ( is_multisite() ) : ?>
                                <?php esc_html_e( 'On a network it is also what lets every site have its own files: a physical file at the root is answered on every domain.', 'vigia' ); ?>
                            <?php endif; ?>
                            <?php if ( ! get_option( 'permalink_structure' ) ) : ?>
                                <?php esc_html_e( 'It needs pretty permalinks: with plain permalinks the request never reaches WordPress.', 'vigia' ); ?>
                            <?php endif; ?>
                        </p>
                        <div class="vigia-regen-options">
                            <label>
                                <input type="radio" name="vigia_delivery" value="file" <?php checked( $delivery, 'file' ); ?> <?php disabled( VigIA_Robots_Manager::shared_root_locked() ); ?>>
                                <?php esc_html_e( 'Physical file at the site root', 'vigia' ); ?>
                            </label>
                            <label>
                                <input type="radio" name="vigia_delivery" value="virtual" <?php checked( $delivery, 'virtual' ); ?>>
                                <?php esc_html_e( 'Served by WordPress', 'vigia' ); ?>
                            </label>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Auto-regeneration -->
                <div class="vigia-llms-section">
                    <h4><?php esc_html_e( 'Regeneration', 'vigia' ); ?></h4>
                    <div class="vigia-regen-options">
                        <label>
                            <input type="radio" name="vigia_auto_regenerate" value="manual" <?php checked( $settings['auto_regenerate'], 'manual' ); ?>>
                            <?php esc_html_e( 'Manual only', 'vigia' ); ?>
                        </label>
                        <label>
                            <input type="radio" name="vigia_auto_regenerate" value="daily" <?php checked( $settings['auto_regenerate'], 'daily' ); ?>>
                            <?php esc_html_e( 'Daily', 'vigia' ); ?>
                        </label>
                        <label>
                            <input type="radio" name="vigia_auto_regenerate" value="weekly" <?php checked( $settings['auto_regenerate'], 'weekly' ); ?>>
                            <?php esc_html_e( 'Weekly', 'vigia' ); ?>
                        </label>
                        <label>
                            <input type="radio" name="vigia_auto_regenerate" value="monthly" <?php checked( $settings['auto_regenerate'], 'monthly' ); ?>>
                            <?php esc_html_e( 'Monthly', 'vigia' ); ?>
                        </label>
                    </div>
                    <?php
                    $next_regen = VigIA_LLMS_Generator::get_next_regeneration();
                    if ( 'manual' !== $settings['auto_regenerate'] ) :
                        ?>
                        <p class="vigia-next-regen">
                            <?php
                            /* translators: %s: next scheduled date/time */
                            printf( esc_html__( 'Next scheduled: %s', 'vigia' ), esc_html( $next_regen ) );
                            ?>
                        </p>
                    <?php endif; ?>
                </div>

                <!-- Robots.txt integration -->
                <div class="vigia-llms-section">
                    <h4><?php esc_html_e( 'Robots.txt integration', 'vigia' ); ?></h4>
                    <label class="vigia-checkbox-label">
                        <input type="checkbox" id="vigia-robots-llms" <?php checked( $settings['robots_llms'] ); ?> <?php disabled( VigIA_Robots_Manager::shared_root_locked() && VigIA_Robots_Manager::has_physical_robots() ); ?>>
                        <?php esc_html_e( 'Add llms.txt reference to robots.txt', 'vigia' ); ?>
                    </label>
                    <p class="description">
                        <?php esc_html_e( 'Written as a comment, since it is not part of the robots.txt grammar and Search Console reports syntax it does not recognise as an error. llms-full.txt is not referenced here: it is linked from llms.txt itself, which is the entry point agents are meant to read first.', 'vigia' ); ?>
                    </p>
                </div>

                <!-- Content summary -->
                <div class="vigia-content-summary" id="vigia-content-summary">
                    <span class="dashicons dashicons-info-outline"></span>
                    <span id="vigia-summary-text"><?php esc_html_e( 'Select content types to see estimated count.', 'vigia' ); ?></span>
                </div>

                <!-- Action buttons -->
                <div class="vigia-llms-actions">
                    <button type="button" id="vigia-generate-llms" class="button button-primary">
                        <span class="dashicons dashicons-update"></span>
                        <?php esc_html_e( 'Save and generate', 'vigia' ); ?>
                    </button>
                </div>
            </div>
        </div>
        
        <script>
        /* Pass saved taxonomy filters to JS */
        var vigiaSavedTaxonomyFilters = <?php echo wp_json_encode( ! empty( $settings['taxonomy_filters'] ) ? $settings['taxonomy_filters'] : new stdClass() ); ?>;
        </script>
        <?php
    }

    /**
     * Render markdown endpoints tab (v1.5.0)
     */
    private static function render_markdown_tab() {
        $settings   = VigIA_Markdown_Endpoints::get_settings();
        $post_types = VigIA_LLMS_Generator::get_public_post_types();
        ?>

        <div class="vigia-extras-section">
            <h2><span class="dashicons dashicons-editor-code"></span> <?php esc_html_e( 'Markdown for Agents', 'vigia' ); ?></h2>
            <p class="description">
                <?php esc_html_e( 'Serve individual posts and pages as optimized markdown for AI agents. Supports Accept: text/markdown content negotiation and dedicated .md URL endpoints.', 'vigia' ); ?>
                <a href="<?php
                    /* translators: URL to Markdown for Agents documentation article. Replace with localized version if available. */
                    echo esc_url( __( 'https://ayudawp-com.translate.goog/wordpress-org-markdown/?_x_tr_sl=es&_x_tr_tl=en&_x_tr_hl=es&_x_tr_pto=wapp', 'vigia' ) );
                ?>" target="_blank" rel="noopener noreferrer">
                    <?php esc_html_e( 'Learn more about Markdown for Agents', 'vigia' ); ?> <span class="dashicons dashicons-external"></span>
                </a>
            </p>

            <?php
            self::render_visibility_signal_notice(
                'markdown',
                __( 'Markdown for agents is served by Visibility at the same .md URLs, so VigIA no longer intercepts them.', 'vigia' ),
                __( 'Markdown for agents', 'vigia' )
            );
            ?>

            <!-- How it works -->
            <div class="vigia-markdown-howto">
                <h3><?php esc_html_e( 'How it works', 'vigia' ); ?></h3>
                <div class="vigia-howto-grid">
                    <div class="vigia-howto-item">
                        <strong><?php esc_html_e( '.md URL endpoints', 'vigia' ); ?></strong>
                        <p class="description">
                            <?php esc_html_e( 'Each post gets a .md URL that returns markdown. Example:', 'vigia' ); ?>
                            <code><?php echo esc_html( home_url( '/sample-post.md' ) ); ?></code>
                        </p>
                    </div>
                    <div class="vigia-howto-item">
                        <strong><?php esc_html_e( 'Content negotiation', 'vigia' ); ?></strong>
                        <p class="description">
                            <?php esc_html_e( 'AI agents requesting Accept: text/markdown on any post URL receive markdown instead of HTML.', 'vigia' ); ?>
                        </p>
                    </div>
                    <div class="vigia-howto-item">
                        <strong><?php esc_html_e( 'Discoverability', 'vigia' ); ?></strong>
                        <p class="description">
                            <?php esc_html_e( 'Adds link headers and HTML tags so AI agents can discover the markdown version of each page.', 'vigia' ); ?>
                        </p>
                    </div>
                </div>
            </div>

            <!-- Settings form -->
            <div class="vigia-markdown-settings">
                <h3><?php esc_html_e( 'Settings', 'vigia' ); ?></h3>

                <table class="form-table vigia-compact-table">
                    <tr>
                        <th scope="row"><?php esc_html_e( 'Enable markdown endpoints', 'vigia' ); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" id="vigia-md-enabled" <?php checked( $settings['enabled'] ); ?>>
                                <?php esc_html_e( 'Serve individual posts as markdown for AI agents', 'vigia' ); ?>
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e( 'Delivery methods', 'vigia' ); ?></th>
                        <td>
                            <fieldset>
                                <label>
                                    <input type="checkbox" id="vigia-md-urls" <?php checked( $settings['enable_md_urls'] ); ?>>
                                    <?php esc_html_e( '.md URL endpoints (e.g., /post-slug.md)', 'vigia' ); ?>
                                </label>
                                <br>
                                <label>
                                    <input type="checkbox" id="vigia-md-negotiation" <?php checked( $settings['enable_negotiation'] ); ?>>
                                    <?php esc_html_e( 'Accept: text/markdown content negotiation', 'vigia' ); ?>
                                </label>
                            </fieldset>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e( 'Discoverability', 'vigia' ); ?></th>
                        <td>
                            <fieldset>
                                <label>
                                    <input type="checkbox" id="vigia-md-link-tag" <?php checked( $settings['enable_link_tag'] ); ?>>
                                    <?php
                                    printf(
                                        /* translators: %s: HTML code example */
                                        esc_html__( 'Add %s in HTML head', 'vigia' ),
                                        '<code>&lt;link rel="alternate" type="text/markdown"&gt;</code>'
                                    );
                                    ?>
                                </label>
                                <br>
                                <label>
                                    <input type="checkbox" id="vigia-md-link-header" <?php checked( $settings['enable_link_header'] ); ?>>
                                    <?php esc_html_e( 'Add Link HTTP header for markdown alternate', 'vigia' ); ?>
                                </label>
                            </fieldset>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e( 'Content types', 'vigia' ); ?></th>
                        <td>
                            <fieldset id="vigia-md-post-types">
                                <?php foreach ( $post_types as $pt ) : ?>
                                    <label>
                                        <input type="checkbox" name="vigia_md_post_types[]" value="<?php echo esc_attr( $pt['name'] ); ?>"
                                            <?php checked( in_array( $pt['name'], $settings['post_types'], true ) ); ?>>
                                        <?php echo esc_html( $pt['label'] ); ?>
                                        <span class="vigia-pt-count">(<?php echo esc_html( number_format_i18n( $pt['count'] ) ); ?>)</span>
                                    </label>
                                    <br>
                                <?php endforeach; ?>
                            </fieldset>
                            <?php self::render_gated_types_notice(); ?>
                        </td>
                    </tr>
                    <?php
                    $taxonomies        = VigIA_Markdown_Endpoints::get_public_taxonomies();
                    $selected_tax      = isset( $settings['taxonomies'] ) ? (array) $settings['taxonomies'] : array();
                    $taxonomies_count  = count( $taxonomies );
                    $taxonomies_collapse = $taxonomies_count > 20;
                    if ( ! empty( $taxonomies ) ) :
                    ?>
                    <tr>
                        <th scope="row"><?php esc_html_e( 'Taxonomies', 'vigia' ); ?></th>
                        <td>
                            <p class="description" style="margin-top:0;">
                                <?php esc_html_e( 'Serve markdown for taxonomy archive pages (categories, tags, product categories, custom taxonomies). Disabled by default. Useful for online shops with rich category descriptions.', 'vigia' ); ?>
                            </p>
                            <?php if ( $taxonomies_collapse ) : ?>
                            <details class="vigia-md-tax-details">
                                <summary>
                                    <?php
                                    printf(
                                        /* translators: %d: total number of public taxonomies on the site. */
                                        esc_html__( 'Show all taxonomies (%d)', 'vigia' ),
                                        (int) $taxonomies_count
                                    );
                                    ?>
                                </summary>
                            <?php endif; ?>
                            <fieldset id="vigia-md-taxonomies" class="vigia-md-tax-grid">
                                <?php foreach ( $taxonomies as $tax ) : ?>
                                    <label>
                                        <input type="checkbox" name="vigia_md_taxonomies[]" value="<?php echo esc_attr( $tax['name'] ); ?>"
                                            <?php checked( in_array( $tax['name'], $selected_tax, true ) ); ?>>
                                        <?php echo esc_html( $tax['label'] ); ?>
                                        <code class="vigia-md-tax-slug"><?php echo esc_html( $tax['name'] ); ?></code>
                                        <span class="vigia-pt-count">(<?php echo esc_html( number_format_i18n( $tax['count'] ) ); ?>)</span>
                                    </label>
                                <?php endforeach; ?>
                            </fieldset>
                            <?php if ( $taxonomies_collapse ) : ?>
                            </details>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endif; ?>
                    <tr>
                        <th scope="row"><?php esc_html_e( 'Exclusion filters', 'vigia' ); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" id="vigia-md-respect-llms" <?php checked( $settings['respect_llms_filters'] ); ?>>
                                <?php esc_html_e( 'Respect LLMs.txt exclusion filters (noindex, URL patterns, manual excludes)', 'vigia' ); ?>
                            </label>
                            <p class="description">
                                <?php esc_html_e( 'When enabled, posts excluded from your llms.txt will also be excluded from markdown endpoints.', 'vigia' ); ?>
                            </p>
                        </td>
                    </tr>
                </table>

                <div class="vigia-markdown-actions">
                    <button type="button" id="vigia-save-markdown-settings" class="button button-primary">
                        <?php esc_html_e( 'Save settings', 'vigia' ); ?>
                    </button>
                </div>

                <?php if ( $settings['enabled'] ) : ?>
                <div class="vigia-markdown-note vigia-info-panel" style="margin-top: 15px;">
                    <span class="dashicons dashicons-info-outline"></span>
                    <p>
                        <?php esc_html_e( 'Markdown endpoints are active. Blocked crawlers will receive a 403 response instead of markdown.', 'vigia' ); ?>
                        <?php if ( $settings['enable_md_urls'] ) : ?>
                            <?php esc_html_e( 'Remember to flush your permalinks if .md URLs are not working (Settings > Permalinks > Save).', 'vigia' ); ?>
                        <?php endif; ?>
                    </p>
                </div>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }

    /**
     * Render JSON-LD tab (v1.7.0)
     */
    private static function render_jsonld_tab() {
        $settings    = VigIA_JsonLD_Generator::get_settings();
        $conflicts   = VigIA_JsonLD_Generator::detect_schema_conflict();
        $ai_features = VigIA_JsonLD_Generator::get_ai_discovery_features();
        $pages       = VigIA_JsonLD_Generator::get_pages_for_selector();
        $preview     = VigIA_JsonLD_Generator::get_preview();

        // With the identity ceded, its settings do nothing but AI Discovery may
        // still (2.8.8): the whole tab is only disabled when neither does.
        $identity_ceded = VigIA_Sibling_Visibility::should_defer( 'identity' );
        $identity_only  = $identity_ceded && VigIA_JsonLD_Generator::ai_discovery_is_live();
        $llms_ceded     = VigIA_Sibling_Visibility::should_defer( 'llms' );
        $markdown_ceded = VigIA_Sibling_Visibility::should_defer( 'markdown' );

        $identity_detail = __( 'Manage your Site Identity schema (Organization/Person and WebSite) from Visibility.', 'vigia' );
        if ( $identity_only ) {
            $identity_detail .= ' ' . __( 'AI Discovery stays here: its pointers to what VigIA serves itself go into the WebSite node that Visibility prints.', 'vigia' );
        }
        ?>

        <div class="vigia-extras-section vigia-jsonld-generator">
            <h2><span class="dashicons dashicons-editor-code"></span> <?php esc_html_e( 'JSON-LD structured data', 'vigia' ); ?></h2>
            <p class="description">
                <?php esc_html_e( 'Generate JSON-LD structured data to help search engines and AI systems identify your site, understand your brand, and discover your AI-ready content.', 'vigia' ); ?>
                <a href="<?php echo esc_url( __( 'https://ayudawp-com.translate.goog/json-ld/?_x_tr_sl=es&_x_tr_tl=en', 'vigia' ) ); ?>" target="_blank" rel="noopener noreferrer">
                    <?php esc_html_e( 'Learn more about JSON-LD', 'vigia' ); ?> <span class="dashicons dashicons-external"></span>
                </a>
            </p>

            <?php
            self::render_visibility_signal_notice(
                'identity',
                $identity_detail,
                __( 'your Site Identity schema', 'vigia' )
            );
            ?>

            <?php
            // The WebSite alone is Visibility's (from Visibility 3.2.4), and the
            // tab stays in VigIA's hands: say what moved, once, and only what
            // the sections switched on here make true.
            $website_ceded = VigIA_JsonLD_Generator::website_ceded() && ! $identity_ceded;
            if ( $website_ceded && ( $settings['site_identity_enabled'] || $settings['ai_discovery_enabled'] ) ) :
                ?>
            <div class="vigia-notice vigia-notice-info vigia-visibility-coexistence">
                <p>
                    <span class="dashicons dashicons-info-outline"></span>
                    <?php
                    echo wp_kses(
                        sprintf(
                            /* translators: %s: Visibility plugin name, in bold. */
                            __( '%s prints the WebSite node, with its own site name, so VigIA no longer prints one.', 'vigia' ),
                            '<strong>' . esc_html( VigIA_Sibling_Visibility::name() ) . '</strong>'
                        ),
                        array( 'strong' => array() )
                    );
                    if ( $settings['ai_discovery_enabled'] ) {
                        echo ' ' . esc_html__( 'The AI Discovery pointers to what VigIA serves itself are added to that node, and Visibility announces what it serves.', 'vigia' );
                    }
                    if ( $settings['site_identity_enabled'] ) {
                        echo ' ' . esc_html__( 'Site Identity prints only the Organization or Person.', 'vigia' );
                    }
                    ?>
                </p>
            </div>
            <?php endif; ?>

            <?php if ( $conflicts && ! $identity_ceded ) : ?>
            <div class="vigia-notice vigia-notice-warning vigia-jsonld-conflict">
                <p>
                    <span class="dashicons dashicons-warning"></span>
                    <?php
                    $names = array_map( function( $c ) {
                        return '<strong>' . esc_html( $c['name'] ) . '</strong>';
                    }, $conflicts );
                    printf(
                        /* translators: %s: comma-separated list of SEO plugin names */
                        esc_html__( 'Detected active SEO plugins generating WebSite/Organization schema: %s. Enabling Site Identity below may create duplicate structured data. Consider disabling the equivalent schema in your SEO plugin first, or use only the AI Discovery section.', 'vigia' ),
                        wp_kses( implode( ', ', $names ), array( 'strong' => array() ) )
                    );
                    ?>
                </p>
            </div>
            <?php endif; ?>

            <?php if ( $identity_only ) : ?>
            <fieldset class="vigia-ceded-fieldset" disabled>
            <?php endif; ?>
            <!-- Site Identity section -->
            <div class="vigia-jsonld-section">
                <h3>
                    <label>
                        <input type="checkbox" id="vigia-jsonld-identity-enabled" <?php checked( $settings['site_identity_enabled'] ); ?>>
                        <?php esc_html_e( 'Site Identity', 'vigia' ); ?>
                    </label>
                </h3>
                <p class="description">
                    <?php esc_html_e( 'Generates WebSite and Organization/Person schema. Helps search engines and AI systems identify who you are, connect with your Knowledge Graph entity, and understand your brand.', 'vigia' ); ?>
                </p>

                <div class="vigia-jsonld-identity-fields" id="vigia-jsonld-identity-fields" style="<?php echo $settings['site_identity_enabled'] ? '' : 'display:none;'; ?>">
                    <table class="form-table vigia-compact-table">
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Entity type', 'vigia' ); ?></th>
                            <td>
                                <label>
                                    <input type="radio" name="vigia_entity_type" value="Organization" <?php checked( $settings['entity_type'], 'Organization' ); ?>>
                                    <?php esc_html_e( 'Organization', 'vigia' ); ?>
                                </label>
                                <label style="margin-left: 20px;">
                                    <input type="radio" name="vigia_entity_type" value="Person" <?php checked( $settings['entity_type'], 'Person' ); ?>>
                                    <?php esc_html_e( 'Person', 'vigia' ); ?>
                                </label>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="vigia-jsonld-name"><?php esc_html_e( 'Name', 'vigia' ); ?></label>
                            </th>
                            <td>
                                <input type="text" id="vigia-jsonld-name" class="regular-text"
                                    value="<?php echo esc_attr( $settings['entity_name'] ); ?>"
                                    placeholder="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>">
                                <p class="description"><?php esc_html_e( 'Leave empty to use site title.', 'vigia' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="vigia-jsonld-description"><?php esc_html_e( 'Description', 'vigia' ); ?></label>
                            </th>
                            <td>
                                <textarea id="vigia-jsonld-description" class="large-text" rows="3"
                                    placeholder="<?php echo esc_attr( get_bloginfo( 'description' ) ); ?>"><?php echo esc_textarea( $settings['entity_description'] ); ?></textarea>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="vigia-jsonld-logo"><?php esc_html_e( 'Logo URL', 'vigia' ); ?></label>
                            </th>
                            <td>
                                <div class="vigia-jsonld-logo-field">
                                    <input type="text" id="vigia-jsonld-logo" class="regular-text"
                                        value="<?php echo esc_attr( $settings['entity_logo'] ); ?>"
                                        placeholder="https://example.com/logo.png">
                                    <button type="button" id="vigia-jsonld-logo-btn" class="button">
                                        <?php esc_html_e( 'Select image', 'vigia' ); ?>
                                    </button>
                                </div>
                                <p class="description"><?php esc_html_e( 'Recommended: square image, minimum 112x112px.', 'vigia' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="vigia-jsonld-url"><?php esc_html_e( 'Entity URL', 'vigia' ); ?></label>
                            </th>
                            <td>
                                <input type="url" id="vigia-jsonld-url" class="regular-text"
                                    value="<?php echo esc_attr( $settings['entity_url'] ); ?>"
                                    placeholder="<?php echo esc_attr( home_url( '/' ) ); ?>">
                                <p class="description"><?php esc_html_e( 'Leave empty to use site URL.', 'vigia' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Site search', 'vigia' ); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" id="vigia-jsonld-search-action" <?php checked( $settings['search_action'] ); ?>>
                                    <?php esc_html_e( 'Add SearchAction (enables sitelinks search box in Google)', 'vigia' ); ?>
                                </label>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="vigia-jsonld-sameas"><?php esc_html_e( 'Social profiles and sameAs', 'vigia' ); ?></label>
                            </th>
                            <td>
                                <textarea id="vigia-jsonld-sameas" class="large-text" rows="5"
                                    placeholder="https://twitter.com/yourprofile&#10;https://www.facebook.com/yourpage&#10;https://www.linkedin.com/company/yourcompany&#10;https://www.youtube.com/@yourchannel&#10;https://es.wikipedia.org/wiki/YourEntity&#10;https://www.wikidata.org/wiki/Q12345"><?php echo esc_textarea( $settings['same_as'] ); ?></textarea>
                                <p class="description">
                                    <?php esc_html_e( 'One URL per line. Add your social profiles, Wikipedia, Wikidata, and any other authoritative page that represents you or your organization. This helps AI systems and search engines connect your brand identity across the web.', 'vigia' ); ?>
                                </p>
                            </td>
                        </tr>
                    </table>
                </div>
            </div>

            <?php if ( $identity_only ) : ?>
            </fieldset>
            <?php endif; ?>

            <hr class="vigia-section-divider">

            <!-- AI Discovery section -->
            <div class="vigia-jsonld-section">
                <h3>
                    <label>
                        <input type="checkbox" id="vigia-jsonld-ai-enabled" <?php checked( $settings['ai_discovery_enabled'] ); ?>>
                        <?php esc_html_e( 'AI Discovery', 'vigia' ); ?>
                    </label>
                </h3>
                <p class="description">
                    <?php esc_html_e( 'Adds ReadAction pointers in your JSON-LD so AI systems can discover your machine-readable content endpoints. This structured signal complements your llms.txt and Markdown for Agents features.', 'vigia' ); ?>
                </p>

                <div class="vigia-jsonld-ai-fields" id="vigia-jsonld-ai-fields" style="<?php echo $settings['ai_discovery_enabled'] ? '' : 'display:none;'; ?>">
                    <table class="form-table vigia-compact-table">
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Content endpoints', 'vigia' ); ?></th>
                            <td>
                                <fieldset>
                                    <label class="<?php echo $ai_features['llms_txt'] ? '' : 'vigia-feature-unavailable'; ?>">
                                        <input type="checkbox" id="vigia-jsonld-ai-llms"
                                            <?php checked( $settings['ai_discovery_llms'] ); ?>
                                            <?php disabled( ! $ai_features['llms_txt'] ); ?>>
                                        <?php esc_html_e( 'llms.txt', 'vigia' ); ?>
                                        <?php if ( $llms_ceded ) : ?>
                                            <span class="vigia-feature-status"><?php esc_html_e( '(managed by Visibility)', 'vigia' ); ?></span>
                                        <?php elseif ( ! $ai_features['llms_txt'] ) : ?>
                                            <span class="vigia-feature-status"><?php esc_html_e( '(file not generated yet)', 'vigia' ); ?></span>
                                        <?php endif; ?>
                                    </label>
                                    <br>
                                    <label class="<?php echo $ai_features['llms_full_txt'] ? '' : 'vigia-feature-unavailable'; ?>">
                                        <input type="checkbox" id="vigia-jsonld-ai-llms-full"
                                            <?php checked( $settings['ai_discovery_llms_full'] ); ?>
                                            <?php disabled( ! $ai_features['llms_full_txt'] ); ?>>
                                        <?php esc_html_e( 'llms-full.txt', 'vigia' ); ?>
                                        <?php if ( $llms_ceded ) : ?>
                                            <span class="vigia-feature-status"><?php esc_html_e( '(managed by Visibility)', 'vigia' ); ?></span>
                                        <?php elseif ( ! $ai_features['llms_full_txt'] ) : ?>
                                            <span class="vigia-feature-status"><?php esc_html_e( '(file not generated yet)', 'vigia' ); ?></span>
                                        <?php endif; ?>
                                    </label>
                                    <br>
                                    <label class="<?php echo $ai_features['markdown'] ? '' : 'vigia-feature-unavailable'; ?>">
                                        <input type="checkbox" id="vigia-jsonld-ai-markdown"
                                            <?php checked( $settings['ai_discovery_markdown'] ); ?>
                                            <?php disabled( ! $ai_features['markdown'] ); ?>>
                                        <?php esc_html_e( 'Markdown for Agents endpoints', 'vigia' ); ?>
                                        <?php if ( $markdown_ceded ) : ?>
                                            <span class="vigia-feature-status"><?php esc_html_e( '(managed by Visibility)', 'vigia' ); ?></span>
                                        <?php elseif ( ! $ai_features['markdown'] ) : ?>
                                            <span class="vigia-feature-status"><?php esc_html_e( '(not enabled)', 'vigia' ); ?></span>
                                        <?php endif; ?>
                                    </label>
                                </fieldset>
                                <p class="description">
                                    <?php esc_html_e( 'Only available features can be selected. Generate your llms.txt files or enable Markdown for Agents in their respective tabs first.', 'vigia' ); ?>
                                </p>
                            </td>
                        </tr>
                    </table>
                </div>
            </div>

            <hr class="vigia-section-divider">

            <!-- Output page selector (visible only when at least one section is enabled) -->
            <?php
            $output_visible = $settings['site_identity_enabled'] || $settings['ai_discovery_enabled'];
            ?>
            <?php if ( $identity_only ) : ?>
            <fieldset class="vigia-ceded-fieldset" disabled>
            <?php endif; ?>
            <div class="vigia-jsonld-section" id="vigia-jsonld-output-section" style="<?php echo $output_visible ? '' : 'display:none;'; ?>">
                <h3><?php esc_html_e( 'Output page', 'vigia' ); ?></h3>
                <p class="description">
                    <?php esc_html_e( 'Choose which page will include the JSON-LD markup. Typically the homepage, but you can choose any published page (e.g., an About page for sites where the homepage is a blog or shop catalog).', 'vigia' ); ?>
                </p>
                <select id="vigia-jsonld-output-page">
                    <option value="front_page" <?php selected( $settings['output_page'], 'front_page' ); ?>>
                        <?php esc_html_e( 'Front page (homepage)', 'vigia' ); ?>
                    </option>
                    <?php foreach ( $pages as $page ) : ?>
                        <option value="<?php echo esc_attr( $page['id'] ); ?>" <?php selected( $settings['output_page'], (string) $page['id'] ); ?>>
                            <?php echo esc_html( $page['title'] ); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if ( $identity_only ) : ?>
            </fieldset>
            <?php endif; ?>

            <!-- Actions -->
            <div class="vigia-jsonld-actions">
                <button type="button" id="vigia-save-jsonld-settings" class="button button-primary">
                    <?php esc_html_e( 'Save settings', 'vigia' ); ?>
                </button>
            </div>

            <hr class="vigia-section-divider">

            <!-- Live preview -->
            <div class="vigia-jsonld-section">
                <h3>
                    <span class="dashicons dashicons-visibility"></span>
                    <?php esc_html_e( 'Preview', 'vigia' ); ?>
                    <button type="button" id="vigia-jsonld-toggle-preview" class="button button-small">
                        <?php esc_html_e( 'Show/Hide', 'vigia' ); ?>
                    </button>
                </h3>
                <div id="vigia-jsonld-preview-wrap" style="display:none;">
                    <p class="description">
                        <?php esc_html_e( 'This is a live preview of the JSON-LD that will be injected. Changes update in real time as you modify the settings above.', 'vigia' ); ?>
                    </p>
                    <pre id="vigia-jsonld-preview" class="vigia-jsonld-preview-code"><?php echo esc_html( $preview ); ?></pre>
                    <p class="description" id="vigia-jsonld-preview-empty" style="<?php echo ! empty( $preview ) || $identity_ceded || ( $website_ceded && $settings['ai_discovery_enabled'] ) ? 'display:none;' : ''; ?>">
                        <?php esc_html_e( 'Enable at least one section above to see the preview.', 'vigia' ); ?>
                    </p>
                    <?php if ( $identity_ceded ) : ?>
                    <p class="description" id="vigia-jsonld-preview-ceded">
                        <?php esc_html_e( 'VigIA prints nothing here: Visibility manages your Site Identity schema.', 'vigia' ); ?>
                    </p>
                    <?php elseif ( $website_ceded ) : ?>
                    <p class="description" id="vigia-jsonld-preview-ceded" style="<?php echo ! empty( $preview ) || ! $settings['ai_discovery_enabled'] ? 'display:none;' : ''; ?>">
                        <?php esc_html_e( 'VigIA prints nothing here: Visibility prints the WebSite node, and the AI Discovery pointers to what VigIA serves itself are added to it.', 'vigia' ); ?>
                    </p>
                    <?php endif; ?>
                </div>
            </div>

            <?php
            // Hidden data for JS preview builder.
            $preview_data = array(
                'siteUrl'       => untrailingslashit( home_url() ),
                'siteName'      => vigia_get_site_name(),
                'aiFeatures'    => $ai_features,
                'identityCeded' => $identity_ceded,
                'websiteCeded'  => $website_ceded,
            );
            ?>
            <script type="text/javascript">
                <?php
                // JSON_HEX_TAG escapes < and > so a "</script>" inside any of
                // these values cannot close the tag. It is not optional here:
                // until 2.6.5 siteName was get_bloginfo( 'name' ), which core
                // stores already escaped, and that accident was the only thing
                // keeping a "</script>" in the site title from breaking out.
                // Decoding the name (which is what vigia_get_site_name() does)
                // removes the accident, so the flag has to come first.
                ?>
                var vigiaJsonldData = <?php echo wp_json_encode( $preview_data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ); ?>;
            </script>
        </div>
        <?php
    }

    /**
     * Render MCP server tab
     *
     * Informational panel that replaces the global admin notice. Shows the
     * adapter status, the endpoint URL, authentication instructions and
     * client connection snippets for Claude Code, Cursor and Claude Desktop.
     *
     * @since 1.11.0
     */
    private static function render_mcp_tab() {
        // The switch (2.8.0) comes first: with it off nothing below is asked,
        // and no adapter class is loaded to draw this screen.
        $mcp_enabled     = VigIA_MCP_Server::is_enabled();
        $abilities_ready = VigIA_MCP_Server::is_abilities_api_available();
        $mcp_active      = $mcp_enabled && VigIA_MCP_Server::is_mcp_active();
        $adapter         = $mcp_enabled ? VigIA_MCP_Server::get_adapter_info() : array(
            'available' => false,
            'version'   => '',
            'folder'    => '',
            'official'  => false,
        );
        $adapter_refused = $adapter['available'] && ! VigIA_MCP_Server::adapter_accepts_permission_callback();

        // The notice left by the update tells what happened then. If the server
        // runs now, on whichever copy of the adapter, it has nothing left to say.
        if ( $mcp_active && '1' === (string) get_option( VigIA_MCP_Server::OPTION_NOTICE, '0' ) ) {
            update_option( VigIA_MCP_Server::OPTION_NOTICE, '0', true );
        }
        $endpoint_url    = home_url( '/wp-json/vigia/v1/mcp' );
        $server_name     = VigIA_MCP_Server::get_client_server_name();
        $app_pass_url    = admin_url( 'profile.php#application-passwords-section' );
        $write_allowed   = (bool) apply_filters( 'vigia_can_write_via_abilities', true );

        // Detect existing VigIA MCP application password for the current user.
        $current_user        = wp_get_current_user();
        $app_pass_available  = function_exists( 'wp_is_application_passwords_available' ) && wp_is_application_passwords_available();
        $existing_app_pass   = null;
        if ( $current_user && $current_user->ID && class_exists( '\\WP_Application_Passwords' ) ) {
            $passwords = \WP_Application_Passwords::get_user_application_passwords( $current_user->ID );
            if ( is_array( $passwords ) ) {
                foreach ( $passwords as $pw ) {
                    if ( isset( $pw['name'] ) && self::MCP_APP_PASSWORD_NAME === $pw['name'] ) {
                        $existing_app_pass = $pw;
                        break;
                    }
                }
            }
        }

        $read_abilities  = array(
            'vigia/get-crawler-stats'  => __( 'Crawler statistics (totals, unique crawlers, pages crawled)', 'vigia' ),
            'vigia/get-top-crawlers'   => __( 'Top crawlers by activity', 'vigia' ),
            'vigia/get-top-pages'      => __( 'Most crawled pages', 'vigia' ),
            'vigia/get-blocked-items'  => __( 'List of blocked crawlers and IPs', 'vigia' ),
            'vigia/get-robots-rules'   => __( 'Current AI rules in robots.txt', 'vigia' ),
        );
        $write_abilities = array(
            'vigia/block-crawler'      => __( 'Block a crawler by User-Agent or IP', 'vigia' ),
            'vigia/unblock-crawler'    => __( 'Remove an existing block', 'vigia' ),
            'vigia/add-robots-disallow' => __( 'Add a Disallow directive to robots.txt', 'vigia' ),
            'vigia/remove-robots-rule' => __( 'Remove a robots.txt rule', 'vigia' ),
        );
        ?>

        <div class="vigia-extras-section">
            <h2><span class="dashicons dashicons-rest-api"></span> <?php esc_html_e( 'MCP Server (Model Context Protocol)', 'vigia' ); ?></h2>
            <p class="description">
                <?php esc_html_e( 'Expose VigIA abilities as MCP tools to any compatible client (Claude Code, Cursor, Claude Desktop, Codex CLI, Antigravity, Continue, etc.) over a single authenticated REST endpoint. Powered by the official WordPress MCP Adapter.', 'vigia' ); ?>
            </p>

            <!-- On/off switch -->
            <div class="vigia-mcp-enable">
                <p>
                    <label class="vigia-mcp-enable-toggle">
                        <input type="checkbox"
                               id="vigia-mcp-enabled-checkbox"
                               <?php checked( $mcp_enabled ); ?> />
                        <strong><?php esc_html_e( 'Enable the MCP server and VigIA abilities', 'vigia' ); ?></strong>
                    </label>
                    <span class="vigia-mcp-enable-status" style="margin-left:8px;"></span>
                </p>
                <p class="description">
                    <?php esc_html_e( 'Off by default. Turn it on only if you want to connect an AI client to this site. While it is off, VigIA abilities reject every call: through this server, through an MCP server another plugin runs, and through the WordPress abilities REST route. The server itself needs the free MCP Adapter plugin.', 'vigia' ); ?>
                </p>
            </div>

            <?php if ( $mcp_enabled ) : ?>
            <!-- Server status -->
            <div class="vigia-mcp-status">
                <h3><?php esc_html_e( 'Server status', 'vigia' ); ?></h3>
                <?php if ( $mcp_active ) : ?>
                    <p>
                        <span class="dashicons dashicons-yes-alt" style="color:#46b450;"></span>
                        <strong><?php esc_html_e( 'MCP server active.', 'vigia' ); ?></strong>
                        <?php esc_html_e( 'The endpoint is registered and ready to receive authenticated requests.', 'vigia' ); ?>
                    </p>
                    <p class="description">
                        <?php
                        if ( $adapter['official'] ) {
                            printf(
                                /* translators: %s: version number of the MCP Adapter */
                                esc_html__( 'Running on the MCP Adapter plugin, version %s.', 'vigia' ),
                                esc_html( $adapter['version'] )
                            );
                        } else {
                            printf(
                                /* translators: 1: version number of the MCP Adapter, 2: folder name of the plugin that carries it */
                                esc_html__( 'Running on the copy of the MCP Adapter (version %1$s) that %2$s carries. Use the MCP Adapter plugin so the server does not depend on another plugin.', 'vigia' ),
                                esc_html( $adapter['version'] ),
                                '<code>' . esc_html( '' !== $adapter['folder'] ? $adapter['folder'] : __( 'another plugin', 'vigia' ) ) . '</code>'
                            );
                            self::render_mcp_adapter_link();
                        }
                        ?>
                    </p>
                <?php elseif ( ! $abilities_ready ) : ?>
                    <p>
                        <span class="dashicons dashicons-warning" style="color:#dba617;"></span>
                        <strong><?php esc_html_e( 'MCP server inactive: Abilities API not available.', 'vigia' ); ?></strong>
                        <?php esc_html_e( 'The Abilities API ships with WordPress 6.9 and later. Update WordPress to enable MCP.', 'vigia' ); ?>
                    </p>
                <?php elseif ( $adapter_refused ) : ?>
                    <p>
                        <span class="dashicons dashicons-warning" style="color:#dba617;"></span>
                        <strong><?php esc_html_e( 'MCP server stopped for safety.', 'vigia' ); ?></strong>
                        <?php
                        printf(
                            /* translators: %s: version number of the MCP Adapter */
                            esc_html__( 'The MCP Adapter loaded on this site (version %s) does not take the access check VigIA puts on its endpoint, so the server stays off. Install or update the MCP Adapter plugin.', 'vigia' ),
                            esc_html( $adapter['version'] )
                        );
                        self::render_mcp_adapter_link();
                        ?>
                    </p>
                <?php elseif ( VigIA_MCP_Server::is_adapter_plugin_active() ) : ?>
                    <p>
                        <span class="dashicons dashicons-warning" style="color:#dba617;"></span>
                        <strong><?php esc_html_e( 'MCP server inactive: the MCP Adapter did not register it.', 'vigia' ); ?></strong>
                        <?php esc_html_e( 'The MCP Adapter plugin is active, but the VigIA server is not in it. Update MCP Adapter to its latest version and reload this page.', 'vigia' ); ?>
                    </p>
                <?php else : ?>
                    <p>
                        <span class="dashicons dashicons-warning" style="color:#dba617;"></span>
                        <strong><?php esc_html_e( 'MCP server inactive: the MCP Adapter is not running.', 'vigia' ); ?></strong>
                        <?php
                        esc_html_e( 'VigIA no longer includes the adapter. Install and activate the MCP Adapter plugin, then reload this page.', 'vigia' );
                        self::render_mcp_adapter_link();
                        ?>
                    </p>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <?php if ( $mcp_active ) : ?>
                <!-- Endpoint -->
                <div class="vigia-mcp-endpoint">
                    <h3><?php esc_html_e( 'Endpoint', 'vigia' ); ?></h3>
                    <p class="description"><?php esc_html_e( 'Point your MCP client at this URL:', 'vigia' ); ?></p>
                    <pre><code><?php echo esc_html( $endpoint_url ); ?></code></pre>
                </div>

                <!-- Quick connect (one-click flow) -->
                <div class="vigia-mcp-quick-connect"
                     data-endpoint="<?php echo esc_attr( $endpoint_url ); ?>"
                     data-username="<?php echo esc_attr( $current_user ? $current_user->user_login : '' ); ?>">
                    <h3><?php esc_html_e( 'Quick connect', 'vigia' ); ?></h3>

                    <?php if ( ! $app_pass_available ) : ?>
                        <p>
                            <span class="dashicons dashicons-warning" style="color:#dba617;"></span>
                            <strong><?php esc_html_e( 'Application Passwords are disabled on this site.', 'vigia' ); ?></strong>
                            <?php esc_html_e( 'They require HTTPS and may be disabled by a filter. Enable them to use the one-click flow, or use the manual instructions below.', 'vigia' ); ?>
                        </p>
                    <?php elseif ( $existing_app_pass ) : ?>
                        <p>
                            <span class="dashicons dashicons-info" style="color:#2271b1;"></span>
                            <?php
                            $created_ts = isset( $existing_app_pass['created'] ) ? (int) $existing_app_pass['created'] : 0;
                            $created    = $created_ts ? wp_date( get_option( 'date_format' ), $created_ts ) : '';
                            printf(
                                /* translators: 1: application password name, 2: creation date */
                                esc_html__( 'A %1$s Application Password already exists (created %2$s). The plain password was only displayed once at creation time.', 'vigia' ),
                                '<code>' . esc_html( self::MCP_APP_PASSWORD_NAME ) . '</code>',
                                esc_html( $created )
                            );
                            ?>
                        </p>
                        <p>
                            <button type="button"
                                    class="button button-secondary vigia-mcp-revoke"
                                    data-uuid="<?php echo esc_attr( isset( $existing_app_pass['uuid'] ) ? $existing_app_pass['uuid'] : '' ); ?>">
                                <?php esc_html_e( 'Revoke and generate a new one', 'vigia' ); ?>
                            </button>
                            <span class="vigia-mcp-revoke-status" style="margin-left:8px;"></span>
                        </p>
                    <?php else : ?>
                        <p class="description">
                            <?php esc_html_e( 'Generate a dedicated Application Password and ready-to-paste connection commands for Claude Code, Cursor and Claude Desktop. The plain password is shown only once.', 'vigia' ); ?>
                        </p>
                        <p>
                            <button type="button"
                                    class="button button-primary vigia-mcp-generate"
                                    <?php disabled( ! current_user_can( 'manage_options' ) ); ?>>
                                <?php esc_html_e( 'Generate password and connection commands', 'vigia' ); ?>
                            </button>
                            <span class="vigia-mcp-generate-status" style="margin-left:8px;"></span>
                        </p>
                    <?php endif; ?>

                    <!-- Result panel (populated by JS after generation) -->
                    <div class="vigia-mcp-quick-result" style="display:none;">
                        <div class="notice notice-warning inline" style="margin:12px 0;">
                            <p><strong><?php esc_html_e( 'Pick the client you actually use and copy only that block.', 'vigia' ); ?></strong>
                            <?php esc_html_e( 'You do not need to copy all of them. The plain password is shown only once: WordPress does not store it. If you lose it, revoke this entry and generate a new one.', 'vigia' ); ?></p>
                        </div>

                        <h4><?php esc_html_e( 'Claude Code', 'vigia' ); ?></h4>
                        <p class="description">
                            <?php esc_html_e( 'Open a terminal and paste this command. Claude Code will register VigIA as an MCP server and reuse it from any project.', 'vigia' ); ?>
                        </p>
                        <div class="vigia-mcp-cmd-row">
                            <pre><code class="vigia-mcp-cmd-claudecode"></code></pre>
                            <button type="button" class="button vigia-mcp-copy" data-target=".vigia-mcp-cmd-claudecode">
                                <?php esc_html_e( 'Copy', 'vigia' ); ?>
                            </button>
                        </div>

                        <h4><?php esc_html_e( 'Cursor', 'vigia' ); ?></h4>
                        <p class="description">
                            <?php
                            printf(
                                /* translators: 1: file path, 2: in-app menu path */
                                esc_html__( 'If the file does not exist yet, save this as %1$s (or paste it from inside Cursor at %2$s). If you already have a config file, use the safe merger below.', 'vigia' ),
                                '<code>~/.cursor/mcp.json</code>',
                                '<em>' . esc_html__( 'Settings → Cursor Settings → MCP', 'vigia' ) . '</em>'
                            );
                            ?>
                        </p>
                        <div class="vigia-mcp-cmd-row">
                            <pre><code class="vigia-mcp-cmd-cursor"></code></pre>
                            <button type="button" class="button vigia-mcp-copy" data-target=".vigia-mcp-cmd-cursor">
                                <?php esc_html_e( 'Copy', 'vigia' ); ?>
                            </button>
                        </div>
                        <details class="vigia-mcp-merger" data-client="cursor">
                            <summary><?php esc_html_e( 'I already have a Cursor config file → safe merger', 'vigia' ); ?></summary>
                            <p class="description">
                                <?php
                                printf(
                                    /* translators: %s: config file path */
                                    esc_html__( 'Paste the current contents of %s below. The plugin will add VigIA to it without breaking your other MCP servers, and give you back the full file ready to save.', 'vigia' ),
                                    '<code>~/.cursor/mcp.json</code>'
                                );
                                ?>
                            </p>
                            <textarea class="vigia-mcp-merger-input" rows="6" spellcheck="false"
                                      placeholder='{ &quot;mcpServers&quot;: { ... } }'></textarea>
                            <p>
                                <button type="button" class="button button-secondary vigia-mcp-merger-go">
                                    <?php esc_html_e( 'Merge VigIA into my config', 'vigia' ); ?>
                                </button>
                                <span class="vigia-mcp-merger-status"></span>
                            </p>
                            <div class="vigia-mcp-merger-output" style="display:none;">
                                <p class="description">
                                    <?php
                                    printf(
                                        /* translators: %s: config file path */
                                        esc_html__( 'Replace the entire contents of %s with this. Backup the file first if you are unsure.', 'vigia' ),
                                        '<code>~/.cursor/mcp.json</code>'
                                    );
                                    ?>
                                </p>
                                <div class="vigia-mcp-cmd-row">
                                    <pre><code class="vigia-mcp-merger-result"></code></pre>
                                    <button type="button" class="button vigia-mcp-copy-merged">
                                        <?php esc_html_e( 'Copy', 'vigia' ); ?>
                                    </button>
                                </div>
                            </div>
                        </details>

                        <h4><?php esc_html_e( 'Claude Desktop', 'vigia' ); ?></h4>
                        <p class="description">
                            <?php
                            printf(
                                /* translators: 1: macOS path, 2: Windows path */
                                esc_html__( 'If the file does not exist yet, save this as %1$s on macOS or %2$s on Windows, then restart the app. If you already have a config file, use the safe merger below — pasting on top will break Claude Desktop.', 'vigia' ),
                                '<code>~/Library/Application Support/Claude/claude_desktop_config.json</code>',
                                '<code>%APPDATA%\\Claude\\claude_desktop_config.json</code>'
                            );
                            ?>
                        </p>
                        <p class="description">
                            <?php
                            printf(
                                /* translators: 1: Node.js download link, 2: alternative clients */
                                esc_html__( 'Claude Desktop only speaks stdio to local processes, so we launch a small bridge (%1$s) via npx that proxies to VigIA over HTTP. This requires %2$s installed on your machine. If you do not want to install Node.js, connect from Claude Code or Cursor instead — they speak HTTP MCP natively.', 'vigia' ),
                                '<code>mcp-remote</code>',
                                '<a href="https://nodejs.org/" target="_blank" rel="noopener noreferrer">Node.js</a>'
                            );
                            ?>
                        </p>
                        <div class="vigia-mcp-cmd-row">
                            <pre><code class="vigia-mcp-cmd-claudedesktop"></code></pre>
                            <button type="button" class="button vigia-mcp-copy" data-target=".vigia-mcp-cmd-claudedesktop">
                                <?php esc_html_e( 'Copy', 'vigia' ); ?>
                            </button>
                        </div>
                        <details class="vigia-mcp-merger" data-client="claudedesktop">
                            <summary><?php esc_html_e( 'I already have a Claude Desktop config file → safe merger', 'vigia' ); ?></summary>
                            <p class="description">
                                <?php esc_html_e( 'Paste the current contents of your claude_desktop_config.json below. The plugin will add VigIA to it without touching your existing preferences or other MCP servers, and give you back the full file ready to save.', 'vigia' ); ?>
                            </p>
                            <textarea class="vigia-mcp-merger-input" rows="6" spellcheck="false"
                                      placeholder='{ &quot;preferences&quot;: { ... }, &quot;mcpServers&quot;: { ... } }'></textarea>
                            <p>
                                <button type="button" class="button button-secondary vigia-mcp-merger-go">
                                    <?php esc_html_e( 'Merge VigIA into my config', 'vigia' ); ?>
                                </button>
                                <span class="vigia-mcp-merger-status"></span>
                            </p>
                            <div class="vigia-mcp-merger-output" style="display:none;">
                                <p class="description">
                                    <?php esc_html_e( 'Replace the entire contents of your claude_desktop_config.json with this, then restart Claude Desktop. Backup the file first if you are unsure.', 'vigia' ); ?>
                                </p>
                                <div class="vigia-mcp-cmd-row">
                                    <pre><code class="vigia-mcp-merger-result"></code></pre>
                                    <button type="button" class="button vigia-mcp-copy-merged">
                                        <?php esc_html_e( 'Copy', 'vigia' ); ?>
                                    </button>
                                </div>
                            </div>
                        </details>

                        <h4><?php esc_html_e( 'Other MCP clients (Codex CLI, Continue, Cline, Antigravity, Zed…)', 'vigia' ); ?></h4>
                        <p class="description">
                            <?php esc_html_e( 'Most MCP clients accept HTTP transport with custom headers. Use these two values inside whatever configuration format your client expects.', 'vigia' ); ?>
                        </p>
                        <p class="description"><strong><?php esc_html_e( 'Server URL', 'vigia' ); ?></strong></p>
                        <div class="vigia-mcp-cmd-row">
                            <pre><code class="vigia-mcp-cmd-generic-url"></code></pre>
                            <button type="button" class="button vigia-mcp-copy" data-target=".vigia-mcp-cmd-generic-url">
                                <?php esc_html_e( 'Copy', 'vigia' ); ?>
                            </button>
                        </div>
                        <p class="description"><strong><?php esc_html_e( 'Authorization header', 'vigia' ); ?></strong></p>
                        <div class="vigia-mcp-cmd-row">
                            <pre><code class="vigia-mcp-cmd-generic-header"></code></pre>
                            <button type="button" class="button vigia-mcp-copy" data-target=".vigia-mcp-cmd-generic-header">
                                <?php esc_html_e( 'Copy', 'vigia' ); ?>
                            </button>
                        </div>
                        <p class="description">
                            <?php esc_html_e( 'AI Studio, ChatGPT web and other browser-only assistants without an MCP client cannot connect. They need a desktop / CLI client that speaks MCP over HTTP.', 'vigia' ); ?>
                        </p>

                        <p class="description">
                            <?php
                            // The test is core's own (WP_Site_Health::get_test_authorization_header())
                            // and catches the usual cause: a server that drops the header.
                            if ( current_user_can( 'view_site_health_checks' ) ) {
                                printf(
                                    /* translators: %s: link to the Site Health screen */
                                    esc_html__( 'Getting a 401 from your client? %s tells you if the server is dropping the Authorization header.', 'vigia' ),
                                    '<a href="' . esc_url( admin_url( 'site-health.php' ) ) . '">' . esc_html__( 'Tools > Site Health', 'vigia' ) . '</a>'
                                );
                            } else {
                                printf(
                                    /* translators: %s: name of the Site Health screen */
                                    esc_html__( 'Getting a 401 from your client? %s tells you if the server is dropping the Authorization header.', 'vigia' ),
                                    esc_html__( 'Tools > Site Health', 'vigia' )
                                );
                            }
                            ?>
                        </p>

                        <p class="description vigia-mcp-help-link">
                            <?php
                            printf(
                                /* translators: %s: link to the WordPress.org plugin FAQ */
                                esc_html__( 'Need to merge this with an existing config file, or troubleshooting a connection problem? See the %s.', 'vigia' ),
                                '<a href="https://wordpress.org/plugins/vigia/#faq" target="_blank" rel="noopener noreferrer">' . esc_html__( 'full setup guide and FAQ', 'vigia' ) . ' <span class="dashicons dashicons-external"></span></a>'
                            );
                            ?>
                        </p>
                    </div>
                </div>

                <!-- What you can ask your AI now -->
                <div class="vigia-mcp-prompts">
                    <h3><?php esc_html_e( 'What can I ask my AI now?', 'vigia' ); ?></h3>
                    <p class="description">
                        <?php esc_html_e( 'Once your client is connected, just talk to it in plain language. The AI will pick the right VigIA tool automatically. Some examples to try:', 'vigia' ); ?>
                    </p>
                    <ul class="vigia-mcp-prompt-examples">
                        <li><em><?php esc_html_e( '"Show me the AI crawlers visiting my site this week."', 'vigia' ); ?></em></li>
                        <li><em><?php esc_html_e( '"Which pages of my site does GPTBot crawl the most?"', 'vigia' ); ?></em></li>
                        <li><em><?php esc_html_e( '"Compare ClaudeBot and PerplexityBot activity over the last 30 days."', 'vigia' ); ?></em></li>
                        <li><em><?php esc_html_e( '"Block ClaudeBot from my site."', 'vigia' ); ?></em></li>
                        <li><em><?php esc_html_e( '"Add a Disallow for PerplexityBot in robots.txt."', 'vigia' ); ?></em></li>
                        <li><em><?php esc_html_e( '"Which crawlers are ignoring my robots.txt?"', 'vigia' ); ?></em></li>
                        <li><em><?php esc_html_e( '"List all crawlers I have blocked and let me unblock OpenAI."', 'vigia' ); ?></em></li>
                    </ul>
                    <p class="description">
                        <?php
                        if ( $write_allowed ) {
                            esc_html_e( 'Write actions (block, unblock, robots changes) are currently enabled. Switch to read-only below if you only want to allow consultation.', 'vigia' );
                        } else {
                            esc_html_e( 'Write actions are currently disabled (read-only mode). Your AI can answer questions but cannot block crawlers or change robots.txt. Toggle this below.', 'vigia' );
                        }
                        ?>
                    </p>
                </div>

                <!-- Manual instructions (collapsed by default) -->
                <div class="vigia-mcp-manual">
                    <details>
                        <summary style="cursor:pointer;font-weight:600;">
                            <?php esc_html_e( 'Manual setup (advanced — only if Quick connect does not fit your case)', 'vigia' ); ?>
                        </summary>

                        <h4><?php esc_html_e( 'Authentication', 'vigia' ); ?></h4>
                        <p class="description">
                            <?php
                            printf(
                                /* translators: %s: link to the WordPress profile page application passwords section */
                                esc_html__( 'The endpoint uses HTTP Basic auth with a WordPress Application Password. You can generate one yourself from %s for any user with the manage_options capability.', 'vigia' ),
                                '<a href="' . esc_url( $app_pass_url ) . '">' . esc_html__( 'your profile → Application Passwords', 'vigia' ) . '</a>'
                            );
                            ?>
                        </p>
                        <p class="description">
                            <?php esc_html_e( 'Then build the Authorization header by base64-encoding "username:application-password":', 'vigia' ); ?>
                        </p>
                        <pre><code>echo -n "username:xxxx xxxx xxxx xxxx xxxx xxxx" | base64</code></pre>

                        <h4><?php esc_html_e( 'Claude Code', 'vigia' ); ?></h4>
                        <pre><code>claude mcp add --transport http <?php echo esc_html( $server_name ); ?> <?php echo esc_html( $endpoint_url ); ?> \
  --header "Authorization: Basic BASE64_OF_USER_AND_APP_PASSWORD"</code></pre>

                        <h4><?php esc_html_e( 'Cursor', 'vigia' ); ?></h4>
                        <pre><code>{
  "mcpServers": {
    "<?php echo esc_html( $server_name ); ?>": {
      "type": "http",
      "url": "<?php echo esc_html( $endpoint_url ); ?>",
      "headers": {
        "Authorization": "Basic BASE64_OF_USER_AND_APP_PASSWORD"
      }
    }
  }
}</code></pre>

                        <h4><?php esc_html_e( 'Claude Desktop', 'vigia' ); ?></h4>
                        <p class="description">
                            <?php
                            printf(
                                /* translators: %s: package name */
                                esc_html__( 'Requires Node.js installed on your machine (Claude Desktop launches %s via npx as a local stdio bridge to the HTTP server).', 'vigia' ),
                                '<code>mcp-remote</code>'
                            );
                            ?>
                        </p>
                        <pre><code>{
  "mcpServers": {
    "<?php echo esc_html( $server_name ); ?>": {
      "command": "npx",
      "args": [
        "-y",
        "mcp-remote",
        "<?php echo esc_html( $endpoint_url ); ?>",
        "--header",
        "Authorization: Basic BASE64_OF_USER_AND_APP_PASSWORD"
      ]
    }
  }
}</code></pre>
                    </details>
                </div>

                <!-- Exposed abilities -->
                <div class="vigia-mcp-abilities">
                    <h3><?php esc_html_e( 'Exposed abilities', 'vigia' ); ?></h3>
                    <p class="description">
                        <?php esc_html_e( 'VigIA exposes 9 abilities. Read abilities only require manage_options. Write abilities additionally honour the vigia_can_write_via_abilities filter.', 'vigia' ); ?>
                    </p>

                    <h4>
                        <?php esc_html_e( 'Read', 'vigia' ); ?>
                        <span class="vigia-mcp-pill vigia-mcp-pill-read"><?php esc_html_e( 'always available', 'vigia' ); ?></span>
                    </h4>
                    <ul class="vigia-mcp-abilities-list">
                        <?php foreach ( $read_abilities as $ability => $desc ) : ?>
                            <li><code><?php echo esc_html( $ability ); ?></code> — <?php echo esc_html( $desc ); ?></li>
                        <?php endforeach; ?>
                    </ul>

                    <h4>
                        <?php esc_html_e( 'Write', 'vigia' ); ?>
                        <?php if ( $write_allowed ) : ?>
                            <span class="vigia-mcp-pill vigia-mcp-pill-write-on"><?php esc_html_e( 'enabled', 'vigia' ); ?></span>
                        <?php else : ?>
                            <span class="vigia-mcp-pill vigia-mcp-pill-write-off"><?php esc_html_e( 'disabled by filter', 'vigia' ); ?></span>
                        <?php endif; ?>
                    </h4>
                    <ul class="vigia-mcp-abilities-list">
                        <?php foreach ( $write_abilities as $ability => $desc ) : ?>
                            <li><code><?php echo esc_html( $ability ); ?></code> — <?php echo esc_html( $desc ); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>

                <!-- Read-only mode -->
                <div class="vigia-mcp-readonly">
                    <h3><?php esc_html_e( 'Read-only mode', 'vigia' ); ?></h3>
                    <p class="description">
                        <?php esc_html_e( 'When enabled, your AI can only read data through MCP (statistics, top crawlers, blocked items, robots.txt rules). Actions that change anything on the site (blocking crawlers, editing robots.txt) are rejected.', 'vigia' ); ?>
                    </p>
                    <p class="description">
                        <?php esc_html_e( 'Useful when you grant an MCP password to a third party (a colleague, an automation, a SaaS panel) and only want them to consult, not modify.', 'vigia' ); ?>
                    </p>
                    <p>
                        <label class="vigia-mcp-readonly-toggle">
                            <input type="checkbox"
                                   id="vigia-mcp-readonly-checkbox"
                                   <?php checked( (bool) get_option( 'vigia_mcp_read_only', false ) ); ?> />
                            <strong><?php esc_html_e( 'Enable read-only mode', 'vigia' ); ?></strong>
                        </label>
                        <span class="vigia-mcp-readonly-status" style="margin-left:8px;"></span>
                    </p>
                    <p class="description">
                        <?php
                        printf(
                            /* translators: %s: filter name */
                            esc_html__( 'Developers: this toggle simply turns the %s filter to false. You can also keep it disabled here and force read-only from a mu-plugin.', 'vigia' ),
                            '<code>vigia_can_write_via_abilities</code>'
                        );
                        ?>
                    </p>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Link to get the MCP Adapter plugin running, for whoever may do it.
     *
     * Goes through the screens of WordPress itself: the plugin card when it is
     * not installed, the plugins list when it only needs activating. Someone
     * who can do neither (a site administrator on a network, or anybody where
     * file changes are disabled) is told to ask.
     *
     * @since 2.8.0
     */
    private static function render_mcp_adapter_link() {
        if ( VigIA_MCP_Server::is_adapter_plugin_active() ) {
            return;
        }

        $installed = file_exists( WP_PLUGIN_DIR . '/' . VigIA_MCP_Server::ADAPTER_PLUGIN );

        if ( $installed && current_user_can( 'activate_plugins' ) ) {
            ?>
            <a href="<?php echo esc_url( admin_url( 'plugins.php?s=mcp-adapter' ) ); ?>">&rarr; <?php esc_html_e( 'Activate MCP Adapter', 'vigia' ); ?></a>
            <?php
            return;
        }

        if ( ! $installed && current_user_can( 'install_plugins' ) ) {
            // On a network plugins are installed from the network admin, and
            // plugin-install.php of a site redirects there dropping its query
            // string, so the modal would open on the wrong screen (and across
            // domains on a subdomain network). A plain link to the search.
            if ( is_multisite() ) {
                ?>
                <a href="<?php echo esc_url( network_admin_url( 'plugin-install.php?s=mcp-adapter&tab=search&type=term' ) ); ?>">&rarr; <?php esc_html_e( 'Install MCP Adapter', 'vigia' ); ?></a>
                <?php
                return;
            }

            $install_url = admin_url( 'plugin-install.php?tab=plugin-information&plugin=mcp-adapter&TB_iframe=true&width=772&height=618' );
            ?>
            <a href="<?php echo esc_url( $install_url ); ?>" class="thickbox">&rarr; <?php esc_html_e( 'Install MCP Adapter', 'vigia' ); ?></a>
            <?php
            return;
        }

        echo ' ' . esc_html__( 'Ask whoever manages the plugins of this site to do it.', 'vigia' );
    }

    /**
     * Render sidebar promotional boxes
     */
    private static function render_sidebar_promos() {
        // Thickbox is no longer used by the banner (services-only since 2.4.2),
        // but the Get Visibility notice on this page still opens the wp.org
        // install modal with it.
        add_thickbox();

        $promo_banner = new Vigia_Promo_Banner( 'vigia' );
        $promo_banner->render( 'vertical' );
    }
}