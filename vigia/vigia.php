<?php
/**
 * Plugin Name: VigIA - AI Visibility, Analytics & Control
 * Plugin URI: https://servicios.ayudawp.com
 * Description: Monitor, control, and optimize how AI systems interact with your WordPress site. Track 60+ AI crawlers, manage access via robots.txt, and boost your AI visibility with llms.txt, JSON-LD, Markdown for Agents, and AI Visibility Score.
 * Version: 2.8.9
 * Author: Fernando Tellado
 * Author URI: https://ayudawp.com
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: vigia
 * Requires at least: 6.9
 * Requires PHP: 7.4
 *
 * @package VigIA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Plugin constants.
define( 'VIGIA_VERSION', '2.8.9' );
define( 'VIGIA_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'VIGIA_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'VIGIA_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

/**
 * The site name as its owner typed it.
 *
 * WordPress stores `blogname` already escaped: `sanitize_option()` runs
 * `esc_html()` over it before writing (`wp-includes/formatting.php`), so
 * `get_bloginfo( 'name' )` hands back `Mus&eacute;e d&#039;Impressionnisme`. A
 * browser resolves that and nobody notices; everything else shows the code, and
 * this plugin produces mostly everything else: llms.txt, llms-full.txt, .md
 * documents, JSON-LD inside a script tag, and email subjects.
 *
 * Core's own recipe, used verbatim in 18 places in `wp-includes/pluggable.php`.
 * The second argument is the part that is easy to miss: the default
 * `ENT_NOQUOTES` decodes `&amp;` but leaves `&#039;` and `&quot;` alone, which
 * is exactly the reported case.
 *
 * Single helper on purpose, so a caller cannot get the second argument wrong.
 * Same shape as `ayudawp_euw_get_site_name()` in eu-withdrawal-compliance.
 *
 * Decoding only undoes esc_html(); it does not undo what someone without
 * `unfiltered_html` (a multisite sub-site admin, notably) typed and had
 * escaped on the way in, so a `<script>` typed into the Site Title field
 * comes back out of decoding as a live tag. VigIA_LLMS_Generator::remove_tag_shapes()
 * clears it the same way it already does for post and term titles reused
 * across llms.txt, the .md documents and this string's own callers.
 *
 * @since 2.6.5
 * @since 2.6.6 Passed through remove_tag_shapes() after decoding.
 * @return string
 */
function vigia_get_site_name() {
    $name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

    if ( class_exists( 'VigIA_LLMS_Generator' ) ) {
        $name = VigIA_LLMS_Generator::remove_tag_shapes( $name );
    }

    return $name;
}

/**
 * The site tagline, decoded and cleaned for the same reasons as vigia_get_site_name().
 *
 * `blogdescription` goes through the same `esc_html()` in `sanitize_option()`.
 *
 * @since 2.6.5
 * @since 2.6.6 Passed through remove_tag_shapes() after decoding.
 * @return string
 */
function vigia_get_site_description() {
    $description = wp_specialchars_decode( get_bloginfo( 'description' ), ENT_QUOTES );

    if ( class_exists( 'VigIA_LLMS_Generator' ) ) {
        $description = VigIA_LLMS_Generator::remove_tag_shapes( $description );
    }

    return $description;
}

/**
 * Main plugin class
 */
final class VigIA {

    /**
     * Single instance of the class
     *
     * @var VigIA
     */
    private static $instance = null;

    /**
     * Get single instance of the class
     *
     * @return VigIA
     */
    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor
     */
    private function __construct() {
        $this->load_dependencies();
        $this->init_hooks();
    }

    /**
     * Load required files
     */
    private function load_dependencies() {
        // No MCP Adapter in here (2.8.0). From 1.12.0 to 2.7.0 a copy shipped
        // under vendor/ and was booted at this point. VigIA_MCP_Server now waits
        // for whoever boots the adapter on the site, and only with its switch on.
        require_once VIGIA_PLUGIN_DIR . 'includes/class-sibling-visibility.php';
        // Before the surfaces that consult it: Markdown for agents, llms.txt and
        // the admin screens all gate what they publish through this class.
        require_once VIGIA_PLUGIN_DIR . 'includes/class-content-access.php';
        require_once VIGIA_PLUGIN_DIR . 'includes/class-database.php';
        require_once VIGIA_PLUGIN_DIR . 'includes/class-settings.php';
        require_once VIGIA_PLUGIN_DIR . 'includes/class-client-ip.php';
        require_once VIGIA_PLUGIN_DIR . 'includes/class-crawler-detector.php';
        require_once VIGIA_PLUGIN_DIR . 'includes/class-blocker.php';
        require_once VIGIA_PLUGIN_DIR . 'includes/class-robots-manager.php';
        require_once VIGIA_PLUGIN_DIR . 'includes/class-email-alerts.php';
        require_once VIGIA_PLUGIN_DIR . 'includes/class-llms-generator.php';
        require_once VIGIA_PLUGIN_DIR . 'includes/class-visibility-analyzer.php';
        require_once VIGIA_PLUGIN_DIR . 'includes/class-visibility-page.php';
        require_once VIGIA_PLUGIN_DIR . 'includes/class-admin-page.php';
        require_once VIGIA_PLUGIN_DIR . 'includes/class-extras-page.php';
        require_once VIGIA_PLUGIN_DIR . 'includes/class-dashboard-widget.php';
        require_once VIGIA_PLUGIN_DIR . 'includes/class-rest-api.php';
        require_once VIGIA_PLUGIN_DIR . 'includes/class-abilities.php';
        require_once VIGIA_PLUGIN_DIR . 'includes/class-mcp-server.php';
        require_once VIGIA_PLUGIN_DIR . 'includes/class-promo-banner.php';
        require_once VIGIA_PLUGIN_DIR . 'includes/class-markdown-endpoints.php';
        require_once VIGIA_PLUGIN_DIR . 'includes/class-jsonld-generator.php';
        require_once VIGIA_PLUGIN_DIR . 'includes/class-command-palette.php';
    }

    /**
     * Initialize hooks
     */
    private function init_hooks() {
        // Activation and deactivation.
        register_activation_hook( __FILE__, array( $this, 'activate' ) );
        register_deactivation_hook( __FILE__, array( $this, 'deactivate' ) );

        // Initialize blocker early (before tracking).
        add_action( 'plugins_loaded', array( 'VigIA_Blocker', 'init' ), 1 );

        // Track AI crawler visits on the shutdown hook, when the request's
        // final HTTP status is known. Hooking on init (as before) always
        // recorded 200 because WordPress resolves 404s and redirects later.
        add_action( 'shutdown', array( $this, 'track_crawler_visit' ) );

        // Initialize components.
        add_action( 'admin_menu', array( 'VigIA_Admin_Page', 'register_menu' ) );
        add_action( 'admin_menu', array( 'VigIA_Visibility_Page', 'register_menu' ) );
        add_action( 'admin_menu', array( 'VigIA_Extras_Page', 'register_menu' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
        add_action( 'wp_dashboard_setup', array( 'VigIA_Dashboard_Widget', 'register' ) );
        add_action( 'rest_api_init', array( 'VigIA_Rest_API', 'register_routes' ) );

        // Abilities API (WordPress 6.9+).
        if ( function_exists( 'wp_register_ability' ) ) {
            VigIA_Abilities::init();
        }

        // MCP server. Off by default; needs the MCP Adapter plugin, or another
        // plugin that boots a copy of the adapter.
        VigIA_MCP_Server::init();

        // Markdown endpoints for AI agents.
        add_action( 'plugins_loaded', array( 'VigIA_Markdown_Endpoints', 'init' ), 5 );

        // JSON-LD structured data.
        add_action( 'wp', array( 'VigIA_JsonLD_Generator', 'init' ) );

        // Command Palette (Cmd/Ctrl+K) navigation and quick actions.
        VigIA_Command_Palette::init();

        // Scheduled tasks.
        add_action( 'vigia_daily_cleanup', array( 'VigIA_Settings', 'run_cleanup' ) );
        add_action( 'vigia_send_email_alerts', array( 'VigIA_Email_Alerts', 'send_scheduled_alerts' ) );
        add_action( 'vigia_llms_regenerate', array( 'VigIA_LLMS_Generator', 'cron_regenerate' ) );
        add_action( 'vigia_backfill_content_type', array( $this, 'run_content_type_backfill' ) );
        add_action( 'vigia_optimize_indexes', array( $this, 'run_index_optimization' ) );
        add_action( 'vigia_warm_stats_cache', array( 'VigIA_Database', 'warm_stats_cache' ) );
        add_action( 'vigia_warm_stats_cache_now', array( 'VigIA_Database', 'warm_stats_cache' ) );

        // Run schema migrations on every admin request — idempotent, only
        // touches dbDelta when DB_VERSION is newer than the stored version.
        add_action( 'admin_init', array( 'VigIA_Database', 'maybe_upgrade_schema' ) );

        // Rebuild the generated files after an update, on the same terms.
        add_action( 'admin_init', array( $this, 'maybe_upgrade_version' ) );

        // Reconcile ceded emission with the Visibility sibling: when Visibility
        // owns a signal, drop VigIA's now-shadowing physical artifacts so the two
        // don't fight over the file (a physical llms.txt / robots block at the
        // site root would shadow Visibility's virtual output). Idempotent and
        // cheap: only touches disk when a file is actually there to remove.
        add_action( 'admin_init', array( $this, 'reconcile_visibility_cession' ) );

        // Settings link in plugins page.
        add_filter( 'plugin_action_links_' . VIGIA_PLUGIN_BASENAME, array( $this, 'add_settings_link' ) );

        // Activation notice.
        add_action( 'admin_notices', array( $this, 'activation_notice' ) );
        add_action( 'admin_notices', array( $this, 'mcp_adapter_notice' ) );
        add_action( 'wp_ajax_vigia_dismiss_notice', array( $this, 'dismiss_notice' ) );

        // AJAX handlers.
        $this->register_ajax_handlers();
    }

    /**
     * Register AJAX handlers
     */
    private function register_ajax_handlers() {
        // Settings.
        add_action( 'wp_ajax_vigia_save_settings', array( $this, 'ajax_save_settings' ) );
        add_action( 'wp_ajax_vigia_delete_all_data', array( $this, 'ajax_delete_all_data' ) );
        add_action( 'wp_ajax_vigia_optimize_indexes', array( $this, 'ajax_optimize_indexes' ) );
        add_action( 'wp_ajax_vigia_add_custom_crawler', array( $this, 'ajax_add_custom_crawler' ) );
        add_action( 'wp_ajax_vigia_remove_custom_crawler', array( $this, 'ajax_remove_custom_crawler' ) );
        add_action( 'wp_ajax_vigia_toggle_crawlers_box', array( $this, 'ajax_toggle_crawlers_box' ) );

        // Blocking.
        add_action( 'wp_ajax_vigia_block_crawler', array( $this, 'ajax_block_crawler' ) );
        add_action( 'wp_ajax_vigia_unblock_crawler', array( $this, 'ajax_unblock_crawler' ) );
        add_action( 'wp_ajax_vigia_unblock_by_id', array( $this, 'ajax_unblock_by_id' ) );

        // Robots.txt.
        add_action( 'wp_ajax_vigia_add_robots_rule', array( $this, 'ajax_add_robots_rule' ) );
        add_action( 'wp_ajax_vigia_remove_robots_rule', array( $this, 'ajax_remove_robots_rule' ) );
        add_action( 'wp_ajax_vigia_get_robots_content', array( $this, 'ajax_get_robots_content' ) );

        // Email alerts.
        add_action( 'wp_ajax_vigia_save_email_settings', array( $this, 'ajax_save_email_settings' ) );
        add_action( 'wp_ajax_vigia_test_email', array( $this, 'ajax_test_email' ) );

        // LLMs.txt.
        add_action( 'wp_ajax_vigia_generate_llms', array( $this, 'ajax_generate_llms' ) );
        add_action( 'wp_ajax_vigia_save_llms_settings', array( $this, 'ajax_save_llms_settings' ) );
        add_action( 'wp_ajax_vigia_delete_llms_files', array( $this, 'ajax_delete_llms_files' ) );

        // LLMs.txt - New handlers for v1.2.0.
        add_action( 'wp_ajax_vigia_search_posts', array( $this, 'ajax_search_posts' ) );
        add_action( 'wp_ajax_vigia_get_taxonomies', array( $this, 'ajax_get_taxonomies' ) );

        // Markdown endpoints.
        add_action( 'wp_ajax_vigia_save_markdown_settings', array( $this, 'ajax_save_markdown_settings' ) );

        // JSON-LD.
        add_action( 'wp_ajax_vigia_save_jsonld_settings', array( $this, 'ajax_save_jsonld_settings' ) );

        // Share Buttons & AI-powered Summaries tip.
        add_action( 'wp_ajax_vigia_dismiss_aiss_tip', array( $this, 'ajax_dismiss_aiss_tip' ) );

        // AI Visibility analyzer (v1.8.0).
        add_action( 'wp_ajax_vigia_run_visibility_analysis', array( $this, 'ajax_run_visibility_analysis' ) );
        add_action( 'wp_ajax_vigia_search_visibility_urls', array( $this, 'ajax_search_visibility_urls' ) );

        // MCP one-click connect (v1.12.0).
        add_action( 'wp_ajax_vigia_create_mcp_app_password', array( $this, 'ajax_create_mcp_app_password' ) );
        add_action( 'wp_ajax_vigia_revoke_mcp_app_password', array( $this, 'ajax_revoke_mcp_app_password' ) );
        add_action( 'wp_ajax_vigia_save_mcp_readonly', array( $this, 'ajax_save_mcp_readonly' ) );
        add_action( 'wp_ajax_vigia_save_mcp_enabled', array( $this, 'ajax_save_mcp_enabled' ) );
        add_action( 'wp_ajax_vigia_dismiss_mcp_notice', array( $this, 'ajax_dismiss_mcp_notice' ) );
    }

    /**
     * Plugin activation
     */
    public function activate() {
        VigIA_Database::create_tables();

        // Set activation notice flag.
        update_option( 'vigia_activation_notice', true );

        // Schedule daily cleanup.
        if ( ! wp_next_scheduled( 'vigia_daily_cleanup' ) ) {
            wp_schedule_event( time(), 'daily', 'vigia_daily_cleanup' );
        }

        // Schedule the content_type backfill cron for sites upgrading from
        // pre-2.0.0. Newly installed sites will simply find no rows to process.
        if ( ! wp_next_scheduled( 'vigia_backfill_content_type' ) ) {
            wp_schedule_event( time() + 60, 'hourly', 'vigia_backfill_content_type' );
        }

        // Bring an existing table up to the composite indexes, in the
        // background. A fresh install already has them from create_tables().
        VigIA_Database::schedule_index_optimization();

        // Keep the long date ranges warm so nobody waits for them.
        if ( ! wp_next_scheduled( 'vigia_warm_stats_cache' ) ) {
            wp_schedule_event( time() + ( 5 * MINUTE_IN_SECONDS ), 'hourly', 'vigia_warm_stats_cache' );
        }

        // Schedule email alerts if enabled.
        VigIA_Email_Alerts::schedule_alerts();

        // Bring back the scheduled rebuild of llms.txt that deactivate() cleared.
        VigIA_LLMS_Generator::restore_schedule();
    }

    /**
     * Plugin deactivation
     */
    public function deactivate() {
        wp_clear_scheduled_hook( 'vigia_daily_cleanup' );
        wp_clear_scheduled_hook( 'vigia_send_email_alerts' );
        wp_clear_scheduled_hook( 'vigia_llms_regenerate' );
        wp_clear_scheduled_hook( 'vigia_backfill_content_type' );
        wp_clear_scheduled_hook( 'vigia_optimize_indexes' );
        wp_clear_scheduled_hook( 'vigia_warm_stats_cache' );
        wp_clear_scheduled_hook( 'vigia_warm_stats_cache_now' );

        // A `^(.+)\.md$` rewrite rule registered while active would otherwise
        // stay in the saved rewrite_rules option pointing at a query var this
        // plugin is no longer here to register or answer, matched by every
        // request that reaches it until something else happens to flush.
        flush_rewrite_rules();
    }

    /**
     * Cron handler for the content_type backfill queue.
     *
     * Drains in batches and re-schedules itself a minute later while there is
     * still work left, so a site upgrading with a long history finishes in
     * hours instead of the weeks an hourly-only 500-row tick would take. The
     * legacy "other" bucket is swept by the same handler, once.
     *
     * Nothing here ever runs inside a page load: the whole point is that the
     * dashboard never pays for this work.
     */
    public function run_content_type_backfill() {
        $filled = VigIA_Database::backfill_content_types( 1000 );

        // Only start sweeping the legacy "other" bucket once every
        // never-classified row has a value, so the visible column is right
        // first and the cosmetic re-bucketing comes after.
        if ( 0 === $filled ) {
            VigIA_Database::reclassify_other_bucket( 1000 );
        }

        $more_work = ( $filled > 0 ) || ! get_option( 'vigia_other_bucket_swept', false );

        if ( $more_work && ! wp_next_scheduled( 'vigia_backfill_content_type' ) ) {
            wp_schedule_single_event( time() + MINUTE_IN_SECONDS, 'vigia_backfill_content_type' );
        }
    }

    /**
     * Cron handler that creates the analytics indexes.
     *
     * Kept out of any page load: on a table with a long history the ALTER can
     * take minutes, which is exactly the kind of thing that must not happen
     * while an admin waits for a screen to paint.
     *
     * @since 2.5.0
     */
    public function run_index_optimization() {
        VigIA_Database::create_performance_indexes();
    }

    /**
     * Reconcile ceded emission with the Visibility sibling.
     *
     * Runs on admin_init. When Visibility owns a signal that VigIA writes to a
     * physical file (llms.txt / llms-full.txt and the robots.txt AI block), VigIA
     * removes its own artifact so a stale physical file at the site root does not
     * shadow Visibility's virtual output. The runtime emitters already bail via
     * VigIA_Sibling_Visibility::should_defer(); this is the on-disk cleanup that
     * the bail alone cannot do. Both helpers are idempotent and only touch disk
     * when there is actually something of VigIA's to remove, or to put back once
     * the robots.txt rules are no longer ceded.
     */
    public function reconcile_visibility_cession() {
        // Touches the filesystem (removes VigIA's own llms.txt / robots block),
        // so gate on the same capability that manages these settings. Both
        // helpers are otherwise idempotent and cheap when there is nothing to do.
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        if ( VigIA_Sibling_Visibility::should_defer( 'llms' ) ) {
            VigIA_LLMS_Generator::cleanup_for_cession();
        }

        // Both ways: it also puts our rules back when the cession ends.
        VigIA_Robots_Manager::reconcile_cession();
    }

    /**
     * Carry a site over to the running version, once per update.
     *
     * llms.txt and llms-full.txt are written to disk, so a site that upgrades
     * keeps serving whatever was in them until something regenerates them.
     * Refinements to which entries go in therefore only reach an existing site
     * if the update rebuilds the files itself, rather than waiting for the next
     * scheduled run, which may be a month out or turned off entirely.
     *
     * Runs on `admin_init`, so the version only advances once someone with the
     * capability to manage these files loads a page.
     *
     * Nothing here may take long or be tried twice (2.6.8). From 2.4.4 to 2.6.7
     * the rebuild ran right here and the version was stored after it, only when
     * it had worked. Rebuilding renders every entry the files list, so the first
     * page of wp-admin after an update waited for all of it (78 seconds on the
     * test site, 95 entries, two of them built to be slow), and on a server that
     * cuts a request before that the version was never stored: the dashboard,
     * the plugins screen and every admin-ajax call tried again and were cut
     * again, until the plugin was deactivated. So the version goes first, what
     * follows is cheap, and the rebuild is left to cron.
     */
    public function maybe_upgrade_version() {
        $stored = get_option( 'vigia_version', '0.0.0' );

        if ( version_compare( $stored, VIGIA_VERSION, '>=' ) ) {
            return;
        }

        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        // First, so nothing below can make the next pageload come back here.
        update_option( 'vigia_version', VIGIA_VERSION );

        // The MCP switch, if it has no value yet, is decided from the version the
        // site comes from, which is no longer in the option: it is handed over.
        // Right after the write, so no other read of the switch comes between.
        // Cheap: one users query, once per site.
        if ( null === get_option( VigIA_MCP_Server::OPTION_ENABLED, null ) ) {
            VigIA_MCP_Server::decide_first_value( $stored );
        }

        // Whether the robots.txt rules count as ceded so far (2.8.8), for
        // reconcile_visibility_cession() to notice when they stop being.
        VigIA_Robots_Manager::decide_first_cession_state( $stored );

        // Repair a physical robots.txt whose markers another plugin glued to the
        // line above. It does not heal on its own: the glued marker used to be
        // invisible to our cleanup, so the broken line stayed and every save
        // appended one more copy of the block. No-op when there is nothing glued.
        VigIA_Robots_Manager::repair_physical_robots();

        // The Markdown documents are cached for 12 hours behind a salted key, and
        // nothing in an update touches that salt: without this, an update whose
        // whole point is the content of those documents keeps serving the old
        // ones for half a day. Same reasoning as the llms rebuild below, and the
        // flush is a single option bump, so it costs nothing when there is
        // nothing cached.
        VigIA_Markdown_Endpoints::flush_all();

        // The scheduled rebuild, for a site that lost it: deactivate() clears the
        // event and, until 2.6.8, activating again did not bring it back. Before
        // queue_rebuild(), which leaves an event of the same hook.
        VigIA_LLMS_Generator::restore_schedule();

        // The llms files are rebuilt by cron, in a request of its own.
        VigIA_LLMS_Generator::queue_rebuild();

        // The MCP server has a switch since 2.8.0 and the adapter is no longer
        // in the package. Last on purpose: on a site that had the server in use
        // it starts the REST server once, which runs the rest_api_init of every
        // other plugin, and nothing above may be lost to a failure in there.
        $this->maybe_migrate_mcp_switch( $stored );
    }

    /**
     * Record an AI crawler visit for the current request.
     *
     * Hooked on `shutdown` so http_response_code() reports the real status
     * WordPress sent (200, 404, 301, 410…). Running earlier (e.g. on init)
     * always saw 200 because the 404/redirect outcome is resolved after init.
     */
    public function track_crawler_visit() {
        // Only track frontend requests; never admin, AJAX, cron or REST.
        if ( ! is_admin() && ! wp_doing_ajax() && ! wp_doing_cron() && ! defined( 'REST_REQUEST' ) ) {
            VigIA_Crawler_Detector::track_request();
        }
    }

    /**
     * Enqueue admin assets
     *
     * @param string $hook Current admin page hook.
     */
    public function enqueue_admin_assets( $hook ) {
        // Only load on plugin pages and dashboard.
        $plugin_pages = array( 'toplevel_page_vigia', 'vigia_page_vigia-visibility', 'vigia_page_vigia-extras', 'index.php' );
        if ( ! in_array( $hook, $plugin_pages, true ) ) {
            return;
        }

        // Load thickbox for plugin install modals.
        if ( 'toplevel_page_vigia' === $hook ) {
            add_thickbox();
        }

        // Load thickbox for visibility page plugin recommendations.
        if ( 'vigia_page_vigia-visibility' === $hook ) {
            add_thickbox();
        }

        // Media library for JSON-LD logo picker.
        if ( 'vigia_page_vigia-extras' === $hook ) {
            wp_enqueue_media();
        }

        wp_enqueue_style(
            'vigia-admin',
            VIGIA_PLUGIN_URL . 'assets/css/admin-styles.css',
            array(),
            VIGIA_VERSION
        );

        // Extras page styles.
        if ( 'vigia_page_vigia-extras' === $hook ) {
            wp_enqueue_style(
                'vigia-extras',
                VIGIA_PLUGIN_URL . 'assets/css/extras-styles.css',
                array( 'vigia-admin' ),
                VIGIA_VERSION
            );
        }

        // Visibility page styles (v1.8.0).
        if ( 'vigia_page_vigia-visibility' === $hook ) {
            wp_enqueue_style(
                'vigia-extras',
                VIGIA_PLUGIN_URL . 'assets/css/extras-styles.css',
                array( 'vigia-admin' ),
                VIGIA_VERSION
            );
            wp_enqueue_style(
                'vigia-visibility',
                VIGIA_PLUGIN_URL . 'assets/css/visibility-styles.css',
                array( 'vigia-admin' ),
                VIGIA_VERSION
            );
        }

        wp_enqueue_script(
            'vigia-chart',
            VIGIA_PLUGIN_URL . 'assets/js/chart.min.js',
            array(),
            '4.5.0',
            true
        );

        wp_enqueue_script(
            'vigia-admin',
            VIGIA_PLUGIN_URL . 'assets/js/admin-scripts.js',
            array( 'jquery', 'vigia-chart' ),
            VIGIA_VERSION,
            true
        );

        // Extras page scripts.
        if ( 'vigia_page_vigia-extras' === $hook ) {
            wp_enqueue_script(
                'vigia-extras',
                VIGIA_PLUGIN_URL . 'assets/js/extras-scripts.js',
                array( 'jquery', 'vigia-admin' ),
                VIGIA_VERSION,
                true
            );
        }

        // Visibility page scripts (v1.8.0).
        if ( 'vigia_page_vigia-visibility' === $hook ) {
            wp_enqueue_script(
                'vigia-visibility',
                VIGIA_PLUGIN_URL . 'assets/js/visibility-scripts.js',
                array( 'jquery' ),
                VIGIA_VERSION,
                true
            );

            wp_localize_script(
                'vigia-visibility',
                'vigiaVisData',
                array(
                    'ajaxUrl'          => admin_url( 'admin-ajax.php' ),
                    'ajaxNonce'        => wp_create_nonce( 'vigia_ajax_nonce' ),
                    'homeUrl'          => home_url( '/' ),
                    'pluginInstallUrl' => admin_url( 'plugin-install.php' ),
                    'pluginsUrl'       => admin_url( 'plugins.php' ),
                    'strings'          => array(
                        'analyze'              => __( 'Analyze', 'vigia' ),
                        'analyzing'            => __( 'Analyzing...', 'vigia' ),
                        'analyzingDetail'      => __( 'Analyzing AI visibility: checking robots.txt, llms.txt, schemas, sitemap, feed, performance...', 'vigia' ),
                        'reanalyze'            => __( 'Re-analyze (clear cache)', 'vigia' ),
                        'cachedInfo'           => __( 'Results are cached for 24 hours. Click to force a fresh analysis.', 'vigia' ),
                        'errorTitle'           => __( 'Error analyzing page', 'vigia' ),
                        'errorGeneric'         => __( 'Could not retrieve page information.', 'vigia' ),
                        'homepage'             => __( 'Homepage', 'vigia' ),
                        'contentPage'          => __( 'Content page', 'vigia' ),
                        'grade'                => __( 'Grade', 'vigia' ),
                        'score'                => __( 'Score', 'vigia' ),
                        'pageType'             => __( 'Page type', 'vigia' ),
                        'points'               => __( 'points', 'vigia' ),
                        'statusExcellent'      => __( 'Excellent', 'vigia' ),
                        'statusGood'           => __( 'Good', 'vigia' ),
                        'statusFair'           => __( 'Fair', 'vigia' ),
                        'statusPoor'           => __( 'Poor', 'vigia' ),
                        'recommendationsTitle' => __( 'Recommendations to improve your score', 'vigia' ),
                    ),
                )
            );
        }

        // Get current settings for JS.
        $settings = VigIA_Settings::get_settings();

        // Get category labels and colors for JS.
        $categories      = VigIA_Crawler_Detector::get_category_labels();
        $category_colors = VigIA_Crawler_Detector::get_category_colors();

        // Get blocking data for JS.
        $blocked_ua     = array();
        $blocked_ips    = array();
        $ua_blocks      = VigIA_Blocker::get_blocked_by_type( 'useragent' );
        $ip_blocks      = VigIA_Blocker::get_blocked_by_type( 'ip' );
        foreach ( $ua_blocks as $block ) {
            $blocked_ua[] = $block['name'];
        }
        foreach ( $ip_blocks as $block ) {
            $blocked_ips[] = $block['pattern'];
        }
        $robots_disallow = VigIA_Robots_Manager::get_served_disallow_names();

        wp_localize_script(
            'vigia-admin',
            'vigiaData',
            array(
                'restUrl'    => esc_url_raw( rest_url( 'vigia/v1/' ) ),
                'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
                'nonce'      => wp_create_nonce( 'wp_rest' ),
                'ajaxNonce'  => wp_create_nonce( 'vigia_ajax_nonce' ),
                'settings'   => $settings,
                'extrasUrl'  => admin_url( 'admin.php?page=vigia-extras' ),
                'siteUrl'    => untrailingslashit( home_url() ),
                'aissActive' => class_exists( 'AyudaWP_AISS_Database' ) ? '1' : '0',
                // Why a robots.txt rule cannot be added from here, if it cannot,
                // and where it can when that is Visibility (2.8.8).
                'robotsLocked' => VigIA_Robots_Manager::rules_locked_message(),
                'robotsUrl'    => VigIA_Sibling_Visibility::should_defer( 'robots' ) ? VigIA_Sibling_Visibility::settings_url() : '',
                // Category colours and labels for the crawler chips of the "Most
                // crawled pages" breakdown, which groups them by category.
                'categoryColors' => VigIA_Crawler_Detector::get_category_colors(),
                'categoryLabels' => VigIA_Crawler_Detector::get_category_labels(),
                // What to know before blocking some crawlers (2.8.9).
                'crawlerNotes' => VigIA_Crawler_Detector::get_crawler_notes(),
                'strings'    => array(
                    'loading'             => __( 'Loading...', 'vigia' ),
                    'error'               => __( 'Error loading data', 'vigia' ),
                    'optimizeRunning'     => __( 'Working… on a large table this can take a few minutes. You can close this page, it will finish on its own.', 'vigia' ),
                    'optimizeFailed'      => __( 'It did not finish. Reload the page to check: if the button is still here, try again or leave it to the scheduled run.', 'vigia' ),
                    'noData'              => __( 'No data available', 'vigia' ),
                    'requests'            => __( 'Requests', 'vigia' ),
                    'previousPeriod'      => __( 'Previous period', 'vigia' ),
                    'others'              => __( 'Others', 'vigia' ),
                    'exported'            => __( 'Data exported successfully', 'vigia' ),
                    'settingsSaved'       => __( 'Settings saved', 'vigia' ),
                    'confirmDelete'       => __( 'Are you sure you want to delete ALL crawler data? This action cannot be undone.', 'vigia' ),
                    'dataDeleted'         => __( 'All data has been deleted', 'vigia' ),
                    'crawlerAdded'        => __( 'Custom crawler added', 'vigia' ),
                    'crawlerRemoved'      => __( 'Custom crawler removed', 'vigia' ),
                    'confirmRemove'       => __( 'Are you sure you want to remove this custom crawler?', 'vigia' ),
                    /* translators: 1: number of items shown, 2: total number of items */
                    'showingOf'           => __( 'Showing %1$s of %2$s', 'vigia' ),
                    // Share Buttons & AI-powered Summaries integration.
                    'clicks'              => __( 'Clicks', 'vigia' ),
                    // Most crawled pages: trend column and expandable crawler breakdown.
                    'showCrawlers'        => __( 'Show crawlers for this page', 'vigia' ),
                    'crawlersOnPage'      => __( 'Crawlers on this page', 'vigia' ),
                    'trendNew'            => __( 'new', 'vigia' ),
                    /* translators: 1: visits in the previous period, 2: visits in the current period */
                    'trendBefore'         => __( 'Before: %1$s → Now: %2$s', 'vigia' ),
                    // Blocking action labels.
                    'addDisallow'         => __( 'Disallow', 'vigia' ),
                    'disallowInSibling'   => sprintf(
                        /* translators: %s: Visibility plugin name. */
                        __( 'Disallow in %s', 'vigia' ),
                        VigIA_Sibling_Visibility::name()
                    ),
                    'blockUA'             => __( 'Block User-Agent', 'vigia' ),
                    'blockIP'             => __( 'Block IP address', 'vigia' ),
                    // Block status labels.
                    'disallowed'          => __( 'Disallowed', 'vigia' ),
                    'uaBlocked'           => __( 'UA blocked', 'vigia' ),
                    'ipBlocked'           => __( 'IP blocked', 'vigia' ),
                    'fullyBlocked'        => __( 'Fully blocked', 'vigia' ),
                    'phpBlocked'          => __( 'PHP blocked', 'vigia' ),
                    'disallowedOnly'      => __( 'Disallowed in robots.txt', 'vigia' ),
                    'blockActions'        => __( 'Block actions', 'vigia' ),
                    // Notice messages.
                    'blockedVia'          => __( 'blocked via', 'vigia' ),
                    'manageInExtras'      => __( 'Manage in Extras', 'vigia' ),
                    'blocked'             => __( 'Blocked successfully', 'vigia' ),
                    'unblocked'           => __( 'Unblocked successfully', 'vigia' ),
                    'emailTestSent'       => __( 'Test email sent', 'vigia' ),
                    'llmsGenerated'       => __( 'LLMs files generated successfully', 'vigia' ),
                    'markdownSaved'       => __( 'Markdown settings saved', 'vigia' ),
                    'jsonldSaved'         => __( 'JSON-LD settings saved', 'vigia' ),
                    'selectImage'         => __( 'Select image', 'vigia' ),
                    'useImage'            => __( 'Use this image', 'vigia' ),
                    'llmsDeleted'         => __( 'File deleted', 'vigia' ),
                    'confirmDeleteLlms'   => __( 'Are you sure you want to delete this file?', 'vigia' ),
                    'robotsRuleAdded'     => __( 'Robots.txt rule added', 'vigia' ),
                    'robotsRuleRemoved'   => __( 'Robots.txt rule removed', 'vigia' ),
                    // Activity table v2.0.0 strings.
                    'allCrawlers'         => __( 'All crawlers', 'vigia' ),
                    /* translators: %d: number of crawlers selected in the multi-select. */
                    'crawlersSelected'    => __( '%d crawlers selected', 'vigia' ),
                    /* translators: %d: number of active filters. */
                    'filterBadgeSingular' => __( '%d active filter', 'vigia' ),
                    /* translators: %d: number of active filters. */
                    'filterBadgePlural'   => __( '%d active filters', 'vigia' ),
                    /* translators: 1: first row index, 2: last row index, 3: total rows. */
                    'pagerRange'          => __( '%1$s–%2$s of %3$s', 'vigia' ),
                    'first'               => __( 'First', 'vigia' ),
                    'previous'            => __( 'Previous', 'vigia' ),
                    'next'                => __( 'Next', 'vigia' ),
                    'last'                => __( 'Last', 'vigia' ),
                    'contentTypeLabels'   => VigIA_Rest_API::get_localized_content_type_labels(),
                    // LLMs Generator v1.2.0 strings.
                    'selectCrawler'       => __( 'Please select a crawler', 'vigia' ),
                    'enterBothFields'     => __( 'Please enter both name and pattern', 'vigia' ),
                    'enterIP'             => __( 'Please enter an IP address', 'vigia' ),
                    'sending'             => __( 'Sending...', 'vigia' ),
                    'testEmailSent'       => __( 'Test email sent', 'vigia' ),
                    'noResults'           => __( 'No results found', 'vigia' ),
                    'manuallyAdded'       => __( 'Manually added', 'vigia' ),
                    'excluded'            => __( 'Excluded', 'vigia' ),
                    /* translators: 1: number of items, 2: details string */
                    'estimatedContent'    => __( 'Estimated content: %1$d items (%2$s)', 'vigia' ),
                    'selectContentTypes'  => __( 'Select content types to see estimated count.', 'vigia' ),
                    'siteNameRequired'    => __( 'Site name is required', 'vigia' ),
                    'selectContent'       => __( 'Please select at least one content type or add content manually', 'vigia' ),
                    'generating'          => __( 'Generating...', 'vigia' ),
                    'allIncluded'         => __( 'All included', 'vigia' ),
                    'allExcluded'         => __( 'All excluded', 'vigia' ),
                    /* translators: %d: number of excluded terms */
                    'excludedCount'       => __( '%d excluded', 'vigia' ),
                    'includeAll'          => __( 'Include all', 'vigia' ),
                    'excludeAll'          => __( 'Exclude all', 'vigia' ),
                    'uncheckToExclude'    => __( 'Uncheck to exclude specific terms', 'vigia' ),
                    // Period indicators (v1.3.0).
                    /* translators: %d: number of days */
                    'lastDays'            => __( 'Last %d days', 'vigia' ),
                    'today'               => __( 'Today', 'vigia' ),
                    'allTime'             => __( 'All time', 'vigia' ),
                    'loadMore'            => __( 'Load more', 'vigia' ),
                    /* translators: 1: start index, 2: end index, 3: total items. Example: 1–10 of 85 */
                    'pagerRange'          => __( '%1$s–%2$s of %3$s', 'vigia' ),
                    'remove'              => __( 'Remove', 'vigia' ),
                    'unblock'             => __( 'Unblock', 'vigia' ),
                    'disallow'            => __( 'Disallow', 'vigia' ),
                    'noRulesConfigured'   => __( 'No robots.txt rules configured for AI crawlers.', 'vigia' ),
                    'noUaBlocks'          => __( 'No User-Agent blocks configured.', 'vigia' ),
                    'noIpBlocks'          => __( 'No IP blocks configured.', 'vigia' ),
                    'alreadyBlockedPhp'   => __( 'Already blocked via PHP', 'vigia' ),
                    'crawler'             => __( 'Crawler', 'vigia' ),
                    'status'              => __( 'Status', 'vigia' ),
                    'actions'             => __( 'Actions', 'vigia' ),
                    // MCP one-click connect (v1.12.0).
                    'copied'              => __( 'Copied!', 'vigia' ),
                    'copyFailed'          => __( 'Could not copy to clipboard. Select the text manually.', 'vigia' ),
                    'confirmRevokeMcp'    => __( 'Revoke the current VigIA MCP password and generate a new one?', 'vigia' ),
                    'saving'              => __( 'Saving…', 'vigia' ),
                    'saved'               => __( 'Saved', 'vigia' ),
                    'mergerEmpty'         => __( 'Paste your current config first.', 'vigia' ),
                    'mergerOk'            => __( 'Merged. Copy the result and save it as the config file.', 'vigia' ),
                    'mergerInvalidJson'   => __( 'Your file is not valid JSON. Make sure to copy the entire file.', 'vigia' ),
                    'mergerNotObject'     => __( 'The root of the file must be a JSON object.', 'vigia' ),
                    'mergerNoCreds'       => __( 'Generate the password first, then come back here.', 'vigia' ),
                ),
            )
        );

        // Categories data for JS.
        wp_localize_script(
            'vigia-admin',
            'vigiaDataCategories',
            array(
                'labels' => $categories,
                'colors' => $category_colors,
            )
        );

        // Blocking data for JS.
        wp_localize_script(
            'vigia-admin',
            'vigiaBlockedCrawlers',
            $blocked_ua
        );
        wp_localize_script(
            'vigia-admin',
            'vigiaRobotsDisallow',
            $robots_disallow
        );
        wp_localize_script(
            'vigia-admin',
            'vigiaBlockedIPs',
            $blocked_ips
        );

        // Inline script for notice dismiss.
        $notice_script = "
            jQuery(document).ready(function($) {
                $('.vigia-activation-notice').on('click', '.notice-dismiss', function() {
                    var nonce = $(this).closest('.notice').data('nonce');
                    $.post(ajaxurl, {
                        action: 'vigia_dismiss_notice',
                        nonce: nonce
                    });
                });
            });
        ";
        wp_add_inline_script( 'vigia-admin', $notice_script );
    }

    /**
     * Add settings link to plugins page
     *
     * @param array $links Existing plugin action links.
     * @return array Modified links.
     */
    public function add_settings_link( $links ) {
        $visibility_link = sprintf(
            '<a href="%s">%s</a>',
            esc_url( admin_url( 'admin.php?page=vigia-visibility' ) ),
            esc_html__( 'AI Score', 'vigia' )
        );
        $analytics_link = sprintf(
            '<a href="%s">%s</a>',
            esc_url( admin_url( 'admin.php?page=vigia' ) ),
            esc_html__( 'Analytics', 'vigia' )
        );
        $extras_link = sprintf(
            '<a href="%s">%s</a>',
            esc_url( admin_url( 'admin.php?page=vigia-extras' ) ),
            esc_html__( 'Extras', 'vigia' )
        );
        array_unshift( $links, $extras_link );
        array_unshift( $links, $analytics_link );
        array_unshift( $links, $visibility_link );
        return $links;
    }

    /**
     * Display activation notice
     */
    public function activation_notice() {
        if ( ! get_option( 'vigia_activation_notice' ) ) {
            return;
        }

        $screen = get_current_screen();
        if ( ! $screen || 'plugins' !== $screen->id ) {
            return;
        }

        $nonce = wp_create_nonce( 'vigia_dismiss_notice' );
        ?>
        <div class="notice notice-success is-dismissible vigia-activation-notice" data-nonce="<?php echo esc_attr( $nonce ); ?>">
            <p>
                <strong><?php esc_html_e( 'VigIA - AI Crawler Activity Analytics & Control is now active!', 'vigia' ); ?></strong>
                <?php esc_html_e( 'The plugin is now tracking AI crawler visits. Check your AI Visibility Score and start optimizing.', 'vigia' ); ?>
            </p>
            <p>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=vigia-visibility' ) ); ?>" class="button button-primary">
                    <?php esc_html_e( 'Check AI Score', 'vigia' ); ?>
                </a>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=vigia' ) ); ?>" class="button button-secondary" style="margin-left: 8px;">
                    <?php esc_html_e( 'View Analytics', 'vigia' ); ?>
                </a>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=vigia-extras' ) ); ?>" class="button button-secondary" style="margin-left: 8px;">
                    <?php esc_html_e( 'Configure Extras', 'vigia' ); ?>
                </a>
            </p>
        </div>
        <script>
        jQuery(document).ready(function($) {
            $('.vigia-activation-notice').on('click', '.notice-dismiss', function() {
                $.post(ajaxurl, {
                    action: 'vigia_dismiss_notice',
                    nonce: '<?php echo esc_js( $nonce ); ?>'
                });
            });
        });
        </script>
        <?php
    }

    /**
     * Dismiss activation notice via AJAX
     */
    public function dismiss_notice() {
        check_ajax_referer( 'vigia_dismiss_notice', 'nonce' );

        // The nonce only proves the request came from a page we rendered, not
        // that the sender may change a site option. Every other handler here
        // checks the capability; this one did not.
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( '', '', array( 'response' => 403 ) );
        }

        delete_option( 'vigia_activation_notice' );
        wp_die();
    }

    /**
     * Dismiss Share Buttons & AI-powered Summaries tip via AJAX
     */
    public function ajax_dismiss_aiss_tip() {
        check_ajax_referer( 'vigia_ajax_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error();
        }

        update_option( 'vigia_aiss_tip_dismissed', true );
        wp_send_json_success();
    }

    /**
     * AJAX: Save settings
     */
    public function ajax_save_settings() {
        check_ajax_referer( 'vigia_ajax_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Unauthorized', 'vigia' ) );
        }

        $retention_days      = isset( $_POST['retention_days'] ) ? absint( $_POST['retention_days'] ) : 0;
        $delete_on_uninstall = isset( $_POST['delete_on_uninstall'] ) && 'true' === $_POST['delete_on_uninstall'];

        VigIA_Settings::update_settings(
            array(
                'retention_days'      => $retention_days,
                'delete_on_uninstall' => $delete_on_uninstall,
            )
        );

        wp_send_json_success();
    }

    /**
     * AJAX: Delete all data
     */
    public function ajax_delete_all_data() {
        check_ajax_referer( 'vigia_ajax_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Unauthorized', 'vigia' ) );
        }

        VigIA_Settings::delete_all_data();

        wp_send_json_success();
    }

    /**
     * AJAX: build the analytics indexes now instead of waiting for cron.
     *
     * The background job covers the normal case, but plenty of sites run with
     * WP-Cron disabled or get so little traffic that it barely fires, and those
     * are exactly the sites where the dashboard is slow. This gives the user a
     * way to trigger it and see the result.
     *
     * @since 2.5.0
     */
    public function ajax_optimize_indexes() {
        check_ajax_referer( 'vigia_ajax_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Unauthorized', 'vigia' ) );
        }

        // Long tables take a while; ask for room where the host allows it.
        // function_exists() returns false when the host disables it, so no
        // error silencing is needed.
        if ( function_exists( 'set_time_limit' ) ) {
            set_time_limit( 300 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- Deliberate, user-initiated maintenance action: an ALTER TABLE on a long history can outlast the default limit, and this only runs behind a nonce plus manage_options.
        }

        // Finish the job even if the admin closes the tab. Without this, an
        // ALTER on a large table is tied to the browser being there to wait for
        // it, which is a silly thing to ask of somebody who just pressed a
        // maintenance button. Creating the indexes is idempotent, so a run that
        // does get cut short simply leaves the rest for the next attempt.
        ignore_user_abort( true );

        VigIA_Database::create_performance_indexes();

        $status = VigIA_Database::get_index_status();

        if ( $status['ready'] ) {
            wp_send_json_success(
                array(
                    'message' => __( 'Database optimized. The statistics tables should load noticeably faster now.', 'vigia' ),
                    'ready'   => true,
                )
            );
        }

        wp_send_json_error(
            array(
                'message' => __( 'Could not create every index. Your database user may not have permission to alter tables; ask your host to run the optimization.', 'vigia' ),
                'ready'   => false,
            )
        );
    }

    /**
     * AJAX: Add custom crawler
     */
    public function ajax_add_custom_crawler() {
        check_ajax_referer( 'vigia_ajax_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Unauthorized', 'vigia' ) );
        }

        $user_agent = isset( $_POST['user_agent'] ) ? sanitize_text_field( wp_unslash( $_POST['user_agent'] ) ) : '';
        $name       = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
        $company    = isset( $_POST['company'] ) ? sanitize_text_field( wp_unslash( $_POST['company'] ) ) : '';
        $category   = isset( $_POST['category'] ) ? sanitize_key( wp_unslash( $_POST['category'] ) ) : 'other';

        if ( empty( $user_agent ) || empty( $name ) ) {
            wp_send_json_error( __( 'User agent and name are required', 'vigia' ) );
        }

        VigIA_Settings::add_custom_crawler( $user_agent, $name, $company, $category );

        $crawlers = VigIA_Settings::get_custom_crawlers();
        wp_send_json_success( array( 'crawlers' => $crawlers ) );
    }

    /**
     * AJAX: Remove custom crawler
     */
    public function ajax_remove_custom_crawler() {
        check_ajax_referer( 'vigia_ajax_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Unauthorized', 'vigia' ) );
        }

        $crawler_id = isset( $_POST['crawler_id'] ) ? sanitize_key( wp_unslash( $_POST['crawler_id'] ) ) : '';

        if ( empty( $crawler_id ) ) {
            wp_send_json_error( __( 'Crawler ID is required', 'vigia' ) );
        }

        VigIA_Settings::remove_custom_crawler( $crawler_id );

        $crawlers = VigIA_Settings::get_custom_crawlers();
        wp_send_json_success( array( 'crawlers' => $crawlers ) );
    }

    /**
     * AJAX: Toggle crawlers box collapsed state
     */
    public function ajax_toggle_crawlers_box() {
        check_ajax_referer( 'vigia_ajax_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Unauthorized', 'vigia' ) );
        }

        $collapsed = isset( $_POST['collapsed'] ) && 'true' === $_POST['collapsed'];
        VigIA_Settings::update( 'crawlers_box_collapsed', $collapsed );

        wp_send_json_success();
    }

    /**
     * AJAX: Block crawler (User-Agent or IP)
     */
    public function ajax_block_crawler() {
        check_ajax_referer( 'vigia_ajax_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Unauthorized', 'vigia' ) );
        }

        $block_type = isset( $_POST['block_type'] ) ? sanitize_key( wp_unslash( $_POST['block_type'] ) ) : 'useragent';
        $method     = isset( $_POST['method'] ) ? sanitize_key( wp_unslash( $_POST['method'] ) ) : 'php';

        // Handle robots.txt disallow (backwards compatible).
        if ( 'robots' === $method || 'disallow' === $block_type ) {
            $locked = VigIA_Robots_Manager::rules_locked_message();
            if ( '' !== $locked ) {
                wp_send_json_error( $locked );
            }
            $crawler_name = isset( $_POST['crawler_name'] ) ? sanitize_text_field( wp_unslash( $_POST['crawler_name'] ) ) : '';
            if ( empty( $crawler_name ) ) {
                wp_send_json_error( __( 'Crawler name is required', 'vigia' ) );
            }
            VigIA_Robots_Manager::add_disallow( $crawler_name );

            if ( ! VigIA_Robots_Manager::is_disallowed( $crawler_name ) ) {
                wp_send_json_error( __( 'The robots.txt rule could not be saved.', 'vigia' ) );
            }

            wp_send_json_success(
                array(
                    'message'   => __( 'Crawler added to robots.txt Disallow', 'vigia' ),
                    'extrasUrl' => admin_url( 'admin.php?page=vigia-extras' ),
                )
            );
            return;
        }

        // Handle IP block.
        if ( 'ip' === $block_type ) {
            $ip   = isset( $_POST['ip'] ) ? sanitize_text_field( wp_unslash( $_POST['ip'] ) ) : '';
            $name = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';

            if ( empty( $ip ) ) {
                wp_send_json_error( __( 'IP address is required', 'vigia' ) );
            }

            if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
                wp_send_json_error( __( 'Invalid IP address', 'vigia' ) );
            }

            $result = VigIA_Blocker::add_ip_block( $name, $ip );

            if ( ! $result ) {
                wp_send_json_error( __( 'IP is already blocked', 'vigia' ) );
            }

            wp_send_json_success(
                array(
                    'message'   => __( 'IP address blocked', 'vigia' ),
                    'extrasUrl' => admin_url( 'admin.php?page=vigia-extras' ),
                )
            );
            return;
        }

        // Handle User-Agent block.
        $crawler_name = isset( $_POST['crawler_name'] ) ? sanitize_text_field( wp_unslash( $_POST['crawler_name'] ) ) : '';
        $user_agent   = isset( $_POST['user_agent'] ) ? sanitize_text_field( wp_unslash( $_POST['user_agent'] ) ) : '';

        if ( empty( $user_agent ) && empty( $crawler_name ) ) {
            wp_send_json_error( __( 'User-Agent pattern is required', 'vigia' ) );
        }

        $pattern = ! empty( $user_agent ) ? $user_agent : $crawler_name;
        $name    = ! empty( $crawler_name ) ? $crawler_name : $user_agent;

        $result = VigIA_Blocker::add_useragent_block( $name, $pattern );

        if ( ! $result ) {
            wp_send_json_error( __( 'User-Agent is already blocked', 'vigia' ) );
        }

        wp_send_json_success(
            array(
                'message'   => __( 'User-Agent blocked', 'vigia' ),
                'extrasUrl' => admin_url( 'admin.php?page=vigia-extras' ),
            )
        );
    }

    /**
     * AJAX: Unblock crawler
     */
    public function ajax_unblock_crawler() {
        check_ajax_referer( 'vigia_ajax_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Unauthorized', 'vigia' ) );
        }

        // New method: unblock by ID.
        $block_id = isset( $_POST['block_id'] ) ? sanitize_text_field( wp_unslash( $_POST['block_id'] ) ) : '';

        if ( ! empty( $block_id ) ) {
            VigIA_Blocker::remove_block( $block_id );
            wp_send_json_success( array( 'message' => __( 'Block removed', 'vigia' ) ) );
            return;
        }

        // Legacy method: unblock by crawler name.
        $crawler_name = isset( $_POST['crawler_name'] ) ? sanitize_text_field( wp_unslash( $_POST['crawler_name'] ) ) : '';
        $method       = isset( $_POST['method'] ) ? sanitize_key( wp_unslash( $_POST['method'] ) ) : 'php';

        if ( empty( $crawler_name ) ) {
            wp_send_json_error( __( 'Crawler name or block ID is required', 'vigia' ) );
        }

        if ( 'robots' === $method ) {
            $locked = VigIA_Robots_Manager::rules_locked_message();
            if ( '' !== $locked ) {
                wp_send_json_error( $locked );
            }
            VigIA_Robots_Manager::remove_disallow( $crawler_name );
        } else {
            VigIA_Blocker::remove_blocked_crawler( $crawler_name );
        }

        wp_send_json_success( array( 'message' => __( 'Block removed', 'vigia' ) ) );
    }

    /**
     * AJAX: Unblock by ID (new method)
     */
    public function ajax_unblock_by_id() {
        check_ajax_referer( 'vigia_ajax_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Unauthorized', 'vigia' ) );
        }

        $block_id = isset( $_POST['block_id'] ) ? sanitize_text_field( wp_unslash( $_POST['block_id'] ) ) : '';

        if ( empty( $block_id ) ) {
            wp_send_json_error( __( 'Block ID is required', 'vigia' ) );
        }

        VigIA_Blocker::remove_block( $block_id );

        wp_send_json_success( array( 'message' => __( 'Block removed', 'vigia' ) ) );
    }

    /**
     * AJAX: Add robots.txt rule
     */
    public function ajax_add_robots_rule() {
        check_ajax_referer( 'vigia_ajax_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Unauthorized', 'vigia' ) );
        }

        $locked = VigIA_Robots_Manager::rules_locked_message();
        if ( '' !== $locked ) {
            wp_send_json_error( $locked );
        }

        $crawler_name = isset( $_POST['crawler_name'] ) ? sanitize_text_field( wp_unslash( $_POST['crawler_name'] ) ) : '';
        $action_type  = isset( $_POST['action_type'] ) ? sanitize_key( wp_unslash( $_POST['action_type'] ) ) : 'disallow';

        if ( empty( $crawler_name ) ) {
            wp_send_json_error( __( 'Crawler name is required', 'vigia' ) );
        }

        // What they return does not tell whether the rule is there: it is also
        // false for one that already was.
        if ( 'allow' === $action_type ) {
            VigIA_Robots_Manager::add_allow( $crawler_name );
            $saved = VigIA_Robots_Manager::is_allowed( $crawler_name );
        } else {
            VigIA_Robots_Manager::add_disallow( $crawler_name );
            $saved = VigIA_Robots_Manager::is_disallowed( $crawler_name );
        }

        if ( ! $saved ) {
            wp_send_json_error( __( 'The robots.txt rule could not be saved.', 'vigia' ) );
        }

        wp_send_json_success(
            array(
                'rules'   => VigIA_Robots_Manager::get_ai_rules(),
                'preview' => VigIA_Robots_Manager::get_preview(),
            )
        );
    }

    /**
     * AJAX: Remove robots.txt rule
     */
    public function ajax_remove_robots_rule() {
        check_ajax_referer( 'vigia_ajax_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Unauthorized', 'vigia' ) );
        }

        $locked = VigIA_Robots_Manager::rules_locked_message();
        if ( '' !== $locked ) {
            wp_send_json_error( $locked );
        }

        $crawler_name = isset( $_POST['crawler_name'] ) ? sanitize_text_field( wp_unslash( $_POST['crawler_name'] ) ) : '';
        $action_type  = isset( $_POST['action_type'] ) ? sanitize_key( wp_unslash( $_POST['action_type'] ) ) : 'disallow';

        if ( empty( $crawler_name ) ) {
            wp_send_json_error( __( 'Crawler name is required', 'vigia' ) );
        }

        if ( 'allow' === $action_type ) {
            VigIA_Robots_Manager::remove_allow( $crawler_name );
        } else {
            VigIA_Robots_Manager::remove_disallow( $crawler_name );
        }

        wp_send_json_success(
            array(
                'rules'   => VigIA_Robots_Manager::get_ai_rules(),
                'preview' => VigIA_Robots_Manager::get_preview(),
            )
        );
    }

    /**
     * AJAX: Get robots.txt content
     */
    public function ajax_get_robots_content() {
        check_ajax_referer( 'vigia_ajax_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Unauthorized', 'vigia' ) );
        }

        wp_send_json_success(
            array(
                'content' => VigIA_Robots_Manager::get_current_robots(),
                'preview' => VigIA_Robots_Manager::get_preview(),
            )
        );
    }

    /**
     * AJAX: Save email settings
     */
    public function ajax_save_email_settings() {
        check_ajax_referer( 'vigia_ajax_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Unauthorized', 'vigia' ) );
        }

        $enabled   = isset( $_POST['enabled'] ) && 'true' === $_POST['enabled'];
        $frequency = isset( $_POST['frequency'] ) ? sanitize_key( wp_unslash( $_POST['frequency'] ) ) : 'weekly';
        $level     = isset( $_POST['level'] ) ? sanitize_key( wp_unslash( $_POST['level'] ) ) : 'normal';
        $email     = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';

        VigIA_Email_Alerts::save_settings(
            array(
                'enabled'   => $enabled,
                'frequency' => $frequency,
                'level'     => $level,
                'email'     => $email,
            )
        );

        // Reschedule alerts based on new settings.
        VigIA_Email_Alerts::schedule_alerts();

        wp_send_json_success();
    }

    /**
     * AJAX: Test email
     */
    public function ajax_test_email() {
        check_ajax_referer( 'vigia_ajax_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Unauthorized', 'vigia' ) );
        }

        $result = VigIA_Email_Alerts::send_test_email();

        if ( $result ) {
            wp_send_json_success();
        } else {
            wp_send_json_error( __( 'Failed to send test email', 'vigia' ) );
        }
    }

    /**
     * AJAX: Generate LLMs files (v1.2.0 - updated with new settings structure)
     */
    public function ajax_generate_llms() {
        check_ajax_referer( 'vigia_ajax_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Unauthorized', 'vigia' ) );
        }

        // Build settings array directly from POST (no merging with old values).
        $settings = array(
            'site_name'        => isset( $_POST['site_name'] ) ? sanitize_text_field( wp_unslash( $_POST['site_name'] ) ) : '',
            'site_description' => isset( $_POST['site_description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['site_description'] ) ) : '',
            'post_types'       => isset( $_POST['post_types'] ) ? array_map( 'sanitize_key', (array) $_POST['post_types'] ) : array(),
            'taxonomy_filters' => isset( $_POST['taxonomy_filters'] ) ? $this->sanitize_taxonomy_filters( map_deep( wp_unslash( $_POST['taxonomy_filters'] ), 'sanitize_text_field' ) ) : array(),
            'manual_includes'  => isset( $_POST['manual_includes'] ) ? array_map( 'absint', (array) $_POST['manual_includes'] ) : array(),
            'manual_excludes'  => isset( $_POST['manual_excludes'] ) ? array_map( 'absint', (array) $_POST['manual_excludes'] ) : array(),
            'exclude_patterns' => isset( $_POST['exclude_patterns'] ) ? sanitize_textarea_field( wp_unslash( $_POST['exclude_patterns'] ) ) : '',
            'exclude_noindex'  => isset( $_POST['exclude_noindex'] ) && 'true' === $_POST['exclude_noindex'],
            'generate_full'    => isset( $_POST['generate_full'] ) && 'true' === $_POST['generate_full'],
            'full_mode'        => isset( $_POST['full_mode'] ) ? sanitize_key( wp_unslash( $_POST['full_mode'] ) ) : 'full',
            'auto_regenerate'  => isset( $_POST['auto_regenerate'] ) ? sanitize_key( wp_unslash( $_POST['auto_regenerate'] ) ) : 'manual',
            // Kept as it is when the form does not send it (a subsite of a network has no such control).
            'delivery'         => isset( $_POST['delivery'] ) ? sanitize_key( wp_unslash( $_POST['delivery'] ) ) : VigIA_LLMS_Generator::delivery_mode(),
            'robots_llms'      => isset( $_POST['robots_llms'] ) && 'true' === $_POST['robots_llms'],
            'robots_llms_full' => isset( $_POST['robots_llms_full'] ) && 'true' === $_POST['robots_llms_full'],
        );

        if ( empty( $settings['site_name'] ) ) {
            $settings['site_name'] = vigia_get_site_name();
        }

        if ( empty( $settings['post_types'] ) && empty( $settings['manual_includes'] ) ) {
            wp_send_json_error( __( 'Please select at least one content type or add content manually', 'vigia' ) );
        }

        // Use the new combined save_and_generate method.
        $result = VigIA_LLMS_Generator::save_and_generate( $settings );

        if ( is_wp_error( $result ) ) {
            wp_send_json_error( $result->get_error_message() );
        }

        // Whether the web server says the physical file is UTF-8. The page
        // reloads after this and the Delivery status shows the answer.
        VigIA_LLMS_Generator::check_served_charset();

        wp_send_json_success( $result );
    }

    /**
     * AJAX: Save LLMs settings only (without generating files)
     */
    public function ajax_save_llms_settings() {
        check_ajax_referer( 'vigia_ajax_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Unauthorized', 'vigia' ) );
        }

        // Build settings array directly from POST.
        $settings = array(
            'site_name'        => isset( $_POST['site_name'] ) ? sanitize_text_field( wp_unslash( $_POST['site_name'] ) ) : '',
            'site_description' => isset( $_POST['site_description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['site_description'] ) ) : '',
            'post_types'       => isset( $_POST['post_types'] ) ? array_map( 'sanitize_key', (array) $_POST['post_types'] ) : array(),
            'taxonomy_filters' => isset( $_POST['taxonomy_filters'] ) ? $this->sanitize_taxonomy_filters( map_deep( wp_unslash( $_POST['taxonomy_filters'] ), 'sanitize_text_field' ) ) : array(),
            'manual_includes'  => isset( $_POST['manual_includes'] ) ? array_map( 'absint', (array) $_POST['manual_includes'] ) : array(),
            'manual_excludes'  => isset( $_POST['manual_excludes'] ) ? array_map( 'absint', (array) $_POST['manual_excludes'] ) : array(),
            'exclude_patterns' => isset( $_POST['exclude_patterns'] ) ? sanitize_textarea_field( wp_unslash( $_POST['exclude_patterns'] ) ) : '',
            'exclude_noindex'  => isset( $_POST['exclude_noindex'] ) && 'true' === $_POST['exclude_noindex'],
            'generate_full'    => isset( $_POST['generate_full'] ) && 'true' === $_POST['generate_full'],
            'full_mode'        => isset( $_POST['full_mode'] ) ? sanitize_key( wp_unslash( $_POST['full_mode'] ) ) : 'full',
            'auto_regenerate'  => isset( $_POST['auto_regenerate'] ) ? sanitize_key( wp_unslash( $_POST['auto_regenerate'] ) ) : 'manual',
            // Kept as it is when the form does not send it (a subsite of a network has no such control).
            'delivery'         => isset( $_POST['delivery'] ) ? sanitize_key( wp_unslash( $_POST['delivery'] ) ) : VigIA_LLMS_Generator::delivery_mode(),
            'robots_llms'      => isset( $_POST['robots_llms'] ) && 'true' === $_POST['robots_llms'],
            'robots_llms_full' => isset( $_POST['robots_llms_full'] ) && 'true' === $_POST['robots_llms_full'],
        );

        if ( empty( $settings['site_name'] ) ) {
            $settings['site_name'] = vigia_get_site_name();
        }

        $saved = VigIA_LLMS_Generator::save_settings( $settings );

        if ( is_wp_error( $saved ) ) {
            wp_send_json_error( $saved->get_error_message() );
        }

        wp_send_json_success();
    }

    /**
     * AJAX: Delete LLMs files (single or both)
     */
    public function ajax_delete_llms_files() {
        check_ajax_referer( 'vigia_ajax_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Unauthorized', 'vigia' ) );
        }

        // A file at the network root is the network's (2.8.3).
        if ( VigIA_LLMS_Generator::root_llms_locked() ) {
            wp_send_json_error( VigIA_LLMS_Generator::root_llms_locked_message() );
        }

        $file = isset( $_POST['file'] ) ? sanitize_file_name( wp_unslash( $_POST['file'] ) ) : '';

        // Delete specific file.
        if ( ! empty( $file ) ) {
            if ( 'llms.txt' === $file ) {
                $result = VigIA_LLMS_Generator::delete_file( 'llms.txt' );
            } elseif ( 'llms-full.txt' === $file ) {
                $result = VigIA_LLMS_Generator::delete_file( 'llms-full.txt' );
            } else {
                wp_send_json_error( __( 'Invalid file', 'vigia' ) );
                return;
            }

            if ( $result ) {
                wp_send_json_success( array( 'message' => __( 'File deleted', 'vigia' ) ) );
            } else {
                wp_send_json_error( __( 'Failed to delete file', 'vigia' ) );
            }
            return;
        }

        // Delete all files (legacy).
        $result = VigIA_LLMS_Generator::delete_files();

        if ( $result ) {
            wp_send_json_success();
        } else {
            wp_send_json_error( __( 'Failed to delete files', 'vigia' ) );
        }
    }

    /**
     * AJAX: Search posts for LLMs manual include/exclude (v1.2.0)
     */
    public function ajax_search_posts() {
        check_ajax_referer( 'vigia_ajax_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Unauthorized', 'vigia' ) );
        }

        $search      = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';
        $exclude_ids = isset( $_POST['exclude_ids'] ) ? array_map( 'absint', (array) $_POST['exclude_ids'] ) : array();

        $results = VigIA_LLMS_Generator::search_posts( $search, $exclude_ids, 20 );

        wp_send_json_success( $results );
    }

    /**
     * AJAX: Get taxonomies for a post type (v1.2.0)
     */
    public function ajax_get_taxonomies() {
        check_ajax_referer( 'vigia_ajax_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Unauthorized', 'vigia' ) );
        }

        $post_type = isset( $_POST['post_type'] ) ? sanitize_key( wp_unslash( $_POST['post_type'] ) ) : '';

        if ( empty( $post_type ) ) {
            wp_send_json_error( __( 'Post type is required', 'vigia' ) );
        }

        $taxonomies = VigIA_LLMS_Generator::get_post_type_taxonomies( $post_type );

        wp_send_json_success( $taxonomies );
    }

    /**
     * AJAX: Save markdown endpoint settings (v1.5.0)
     */
    public function ajax_save_markdown_settings() {
        check_ajax_referer( 'vigia_ajax_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Unauthorized', 'vigia' ) );
        }

        $settings = array(
            'enabled'              => isset( $_POST['enabled'] ) && 'true' === $_POST['enabled'],
            'enable_md_urls'       => isset( $_POST['enable_md_urls'] ) && 'true' === $_POST['enable_md_urls'],
            'enable_negotiation'   => isset( $_POST['enable_negotiation'] ) && 'true' === $_POST['enable_negotiation'],
            'enable_link_header'   => isset( $_POST['enable_link_header'] ) && 'true' === $_POST['enable_link_header'],
            'enable_link_tag'      => isset( $_POST['enable_link_tag'] ) && 'true' === $_POST['enable_link_tag'],
            'respect_llms_filters' => isset( $_POST['respect_llms_filters'] ) && 'true' === $_POST['respect_llms_filters'],
            'post_types'           => isset( $_POST['post_types'] ) ? array_map( 'sanitize_key', (array) $_POST['post_types'] ) : array( 'post', 'page' ),
            'taxonomies'           => isset( $_POST['taxonomies'] ) ? array_map( 'sanitize_key', (array) $_POST['taxonomies'] ) : array(),
        );

        VigIA_Markdown_Endpoints::save_settings( $settings );

        wp_send_json_success();
    }

    /**
     * AJAX: Save JSON-LD settings (v1.7.0)
     */
    public function ajax_save_jsonld_settings() {
        check_ajax_referer( 'vigia_ajax_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Unauthorized', 'vigia' ) );
        }

        $settings = array(
            'site_identity_enabled' => isset( $_POST['site_identity_enabled'] ) && 'true' === $_POST['site_identity_enabled'],
            'entity_type'           => isset( $_POST['entity_type'] ) ? sanitize_key( wp_unslash( $_POST['entity_type'] ) ) : 'Organization',
            'entity_name'           => isset( $_POST['entity_name'] ) ? sanitize_text_field( wp_unslash( $_POST['entity_name'] ) ) : '',
            'entity_description'    => isset( $_POST['entity_description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['entity_description'] ) ) : '',
            // is_string() first: esc_url_raw() throws a TypeError on PHP 8 when
            // the field arrives as a list (entity_logo[]=x).
            'entity_logo'           => ( isset( $_POST['entity_logo'] ) && is_string( $_POST['entity_logo'] ) ) ? esc_url_raw( wp_unslash( $_POST['entity_logo'] ) ) : '',
            'entity_url'            => ( isset( $_POST['entity_url'] ) && is_string( $_POST['entity_url'] ) ) ? esc_url_raw( wp_unslash( $_POST['entity_url'] ) ) : '',
            'search_action'         => isset( $_POST['search_action'] ) && 'true' === $_POST['search_action'],
            'same_as'               => isset( $_POST['same_as'] ) ? sanitize_textarea_field( wp_unslash( $_POST['same_as'] ) ) : '',
            'ai_discovery_enabled'  => isset( $_POST['ai_discovery_enabled'] ) && 'true' === $_POST['ai_discovery_enabled'],
            'ai_discovery_llms'     => isset( $_POST['ai_discovery_llms'] ) && 'true' === $_POST['ai_discovery_llms'],
            'ai_discovery_llms_full' => isset( $_POST['ai_discovery_llms_full'] ) && 'true' === $_POST['ai_discovery_llms_full'],
            'ai_discovery_markdown' => isset( $_POST['ai_discovery_markdown'] ) && 'true' === $_POST['ai_discovery_markdown'],
            'output_page'           => isset( $_POST['output_page'] ) ? sanitize_text_field( wp_unslash( $_POST['output_page'] ) ) : 'front_page',
        );

        // Validate entity_type.
        if ( ! in_array( $settings['entity_type'], array( 'Organization', 'Person' ), true ) ) {
            $settings['entity_type'] = 'Organization';
        }

        VigIA_JsonLD_Generator::save_settings( $settings );

        wp_send_json_success();
    }

    /**
     * AJAX: Run AI visibility analysis (v1.8.0)
     *
     * @since 1.8.0
     */
    public function ajax_run_visibility_analysis() {
        check_ajax_referer( 'vigia_ajax_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Unauthorized', 'vigia' ) );
        }

        $url = ( isset( $_POST['url'] ) && is_string( $_POST['url'] ) ) ? esc_url_raw( wp_unslash( $_POST['url'] ) ) : '';
        if ( empty( $url ) ) {
            $url = home_url( '/' );
        }

        // Validate URL belongs to this site.
        $site_host = wp_parse_url( home_url(), PHP_URL_HOST );
        $url_host  = wp_parse_url( $url, PHP_URL_HOST );
        if ( $site_host !== $url_host ) {
            wp_send_json_error( __( 'Only URLs from this site can be analyzed.', 'vigia' ) );
        }

        // Clear page HTML cache if requested (Re-analyze button).
        $clear_cache = isset( $_POST['clear_cache'] ) && '1' === $_POST['clear_cache'];
        if ( $clear_cache ) {
            VigIA_Visibility_Analyzer::clear_page_cache( $url );
        }

        // Run analysis: page HTML is cached, plugin state and
        // recommendations are always evaluated fresh.
        $result = VigIA_Visibility_Analyzer::analyze( $url );

        if ( ! $result['success'] ) {
            wp_send_json_error( $result['error'] );
        }

        wp_send_json_success( $result );
    }

    /**
     * AJAX: Search internal URLs for the visibility URL selector (v1.8.0)
     *
     * @since 1.8.0
     */
    public function ajax_search_visibility_urls() {
        check_ajax_referer( 'vigia_ajax_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Unauthorized', 'vigia' ) );
        }

        $search  = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';
        $results = VigIA_Visibility_Analyzer::search_urls( $search, 10 );

        wp_send_json_success( $results );
    }

    /**
     * AJAX: Generate a WordPress Application Password for the MCP server
     * and return ready-to-paste connection commands for the major clients
     * (Claude Code, Cursor, Claude Desktop).
     *
     * The plain password is only returned in this single response. WordPress
     * stores the hash, so neither this plugin nor the database keep the
     * cleartext value after the AJAX call resolves.
     *
     * @since 1.12.0
     */
    public function ajax_create_mcp_app_password() {
        check_ajax_referer( 'vigia_ajax_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Unauthorized', 'vigia' ) );
        }

        if ( ! function_exists( 'wp_is_application_passwords_available' ) || ! wp_is_application_passwords_available() ) {
            wp_send_json_error( __( 'Application Passwords are not available on this site. They require HTTPS or have been disabled by a filter.', 'vigia' ) );
        }

        if ( ! class_exists( '\\WP_Application_Passwords' ) ) {
            wp_send_json_error( __( 'WP_Application_Passwords class is not available. Update WordPress to 5.6 or later.', 'vigia' ) );
        }

        $user = wp_get_current_user();
        if ( ! $user || ! $user->ID ) {
            wp_send_json_error( __( 'Could not resolve current user.', 'vigia' ) );
        }

        $name = VigIA_Extras_Page::MCP_APP_PASSWORD_NAME;

        // Refuse to create a duplicate. The user must revoke the existing
        // entry first to avoid silent collisions in the password manager.
        $existing = \WP_Application_Passwords::get_user_application_passwords( $user->ID );
        if ( is_array( $existing ) ) {
            foreach ( $existing as $pw ) {
                if ( isset( $pw['name'] ) && $name === $pw['name'] ) {
                    wp_send_json_error( __( 'A VigIA MCP Application Password already exists. Revoke it first.', 'vigia' ) );
                }
            }
        }

        $created = \WP_Application_Passwords::create_new_application_password(
            $user->ID,
            array(
                'name'   => $name,
                'app_id' => 'vigia',
            )
        );

        if ( is_wp_error( $created ) ) {
            wp_send_json_error( $created->get_error_message() );
        }

        // create_new_application_password() returns [ $new_password, $new_item ].
        list( $plain_password, $item ) = $created;

        $username     = $user->user_login;
        $endpoint_url = home_url( '/wp-json/vigia/v1/mcp' );
        // WordPress strips non-alphanumeric chars from the submitted password
        // before validating, so the base64 form works whether we include the
        // visual spaces or not. Strip them to avoid ambiguity in copy/paste.
        $password_no_spaces = preg_replace( '/\s+/', '', $plain_password );
        $auth_basic         = base64_encode( $username . ':' . $password_no_spaces ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic auth requires base64.

        // Named after the site (2.8.0), so the same client can hold several
        // sites with VigIA. Until now it was a fixed `vigia` and the second
        // site collided with the first.
        $server_name = VigIA_MCP_Server::get_client_server_name();

        $claudecode_cmd = sprintf(
            'claude mcp add --transport http %s %s --header "Authorization: Basic %s"',
            $server_name,
            $endpoint_url,
            $auth_basic
        );

        // Cursor — server entry with type/url/headers at the root of the
        // entry (no nested "transport" object: that's an SDK runtime
        // concept, not a config-file key, and Claude Desktop rejects
        // entries that nest it).
        $cursor_server_block = array(
            'type'    => 'http',
            'url'     => $endpoint_url,
            'headers' => array(
                'Authorization' => 'Basic ' . $auth_basic,
            ),
        );
        $cursor_full_json = self::format_mcp_full_json( $server_name, $cursor_server_block );

        // Claude Desktop — only supports stdio servers natively. To talk
        // to a remote HTTP MCP server we have to launch `mcp-remote` as a
        // local stdio bridge that proxies the connection. This is the
        // pattern documented by Anthropic and all working examples in
        // the wild use it. Requires Node.js / npx to be installed on the
        // user's machine (npx auto-fetches mcp-remote on first run).
        $claudedesktop_server_block = array(
            'command' => 'npx',
            'args'    => array(
                '-y',
                'mcp-remote',
                $endpoint_url,
                '--header',
                'Authorization: Basic ' . $auth_basic,
            ),
        );
        $claudedesktop_full_json = self::format_mcp_full_json( $server_name, $claudedesktop_server_block );

        wp_send_json_success(
            array(
                'username'           => $username,
                'password'           => $plain_password,
                'endpoint'           => $endpoint_url,
                'uuid'               => isset( $item['uuid'] ) ? $item['uuid'] : '',
                'created'            => isset( $item['created'] ) ? (int) $item['created'] : 0,
                'claudecode_cmd'     => $claudecode_cmd,
                // Full-file JSON for clients that read a config file. Merge
                // instructions for users who already have a config live in
                // the readme.txt FAQ instead of bloating the settings page.
                'cursor_full'        => $cursor_full_json,
                'claudedesktop_full' => $claudedesktop_full_json,
                // Raw values for clients that don't have a dedicated snippet
                // (Codex CLI, Continue, Cline, Antigravity, Zed, custom).
                'generic_url'        => $endpoint_url,
                'generic_header'     => 'Authorization: Basic ' . $auth_basic,
            )
        );
    }

    /**
     * Encode data as pretty-printed JSON using 2-space indentation.
     *
     * PHP's JSON_PRETTY_PRINT hard-codes 4 spaces, but the configuration
     * files of every MCP-aware client we target (Claude Desktop, Cursor,
     * Codex, Continue…) use 2-space indentation. Aligning the output to
     * 2 spaces means the snippets we produce match whatever the user
     * already has in their file.
     *
     * @param mixed $data Anything wp_json_encode() accepts.
     * @return string
     */
    private static function pretty_json_2spaces( $data ) {
        $json = wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
        if ( false === $json ) {
            return '';
        }
        return preg_replace_callback(
            '/^( {4,})/m',
            static function ( $matches ) {
                $depth = (int) ( strlen( $matches[1] ) / 4 );
                return str_repeat( '  ', $depth );
            },
            $json
        );
    }

    /**
     * Render the full claude_desktop_config.json / mcp.json content as a
     * standalone document with `mcpServers` at the root. Merge variants
     * (property only, single entry) intentionally live in the readme FAQ
     * rather than the settings UI to keep the panel readable.
     *
     * @param string $name  Server identifier.
     * @param array  $block Server configuration.
     * @return string
     */
    private static function format_mcp_full_json( $name, $block ) {
        return self::pretty_json_2spaces(
            array(
                'mcpServers' => array(
                    $name => $block,
                ),
            )
        );
    }

    /**
     * AJAX: Revoke the VigIA MCP Application Password for the current user.
     *
     * Only revokes entries whose name matches the canonical VigIA MCP name,
     * so a manipulated UUID cannot be used to delete unrelated passwords.
     *
     * @since 1.12.0
     */
    public function ajax_revoke_mcp_app_password() {
        check_ajax_referer( 'vigia_ajax_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Unauthorized', 'vigia' ) );
        }

        if ( ! class_exists( '\\WP_Application_Passwords' ) ) {
            wp_send_json_error( __( 'WP_Application_Passwords class is not available.', 'vigia' ) );
        }

        $user = wp_get_current_user();
        if ( ! $user || ! $user->ID ) {
            wp_send_json_error( __( 'Could not resolve current user.', 'vigia' ) );
        }

        $uuid = isset( $_POST['uuid'] ) ? sanitize_text_field( wp_unslash( $_POST['uuid'] ) ) : '';
        $name = VigIA_Extras_Page::MCP_APP_PASSWORD_NAME;

        $passwords = \WP_Application_Passwords::get_user_application_passwords( $user->ID );
        $target    = null;
        if ( is_array( $passwords ) ) {
            foreach ( $passwords as $pw ) {
                $matches_uuid = ! empty( $uuid ) && isset( $pw['uuid'] ) && $pw['uuid'] === $uuid;
                $matches_name = isset( $pw['name'] ) && $name === $pw['name'];
                if ( $matches_name && ( empty( $uuid ) || $matches_uuid ) ) {
                    $target = $pw;
                    break;
                }
            }
        }

        if ( ! $target ) {
            wp_send_json_error( __( 'No matching VigIA MCP Application Password found.', 'vigia' ) );
        }

        $deleted = \WP_Application_Passwords::delete_application_password( $user->ID, $target['uuid'] );

        if ( is_wp_error( $deleted ) ) {
            wp_send_json_error( $deleted->get_error_message() );
        }

        wp_send_json_success();
    }

    /**
     * AJAX: Persist the MCP read-only toggle.
     *
     * The toggle stores a boolean option that the
     * `vigia_can_write_via_abilities` filter listener (registered in
     * VigIA_MCP_Server::init) reads at request time to short-circuit
     * mutating abilities to false.
     *
     * @since 1.12.0
     */
    public function ajax_save_mcp_readonly() {
        check_ajax_referer( 'vigia_ajax_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Unauthorized', 'vigia' ) );
        }

        $enabled = isset( $_POST['enabled'] ) && 'true' === $_POST['enabled'];
        update_option( 'vigia_mcp_read_only', $enabled );

        wp_send_json_success( array( 'enabled' => $enabled ) );
    }

    /**
     * AJAX: Persist the MCP server switch.
     *
     * manage_options on the site is the bar, the same one the endpoint asks
     * for (VigIA_MCP_Server::check_transport_permission()): the switch decides
     * whether this site registers its own route, and the files a network
     * shares are only written from its main site
     * (VigIA_Robots_Manager::owns_root_files(), class-robots-manager.php).
     *
     * @since 2.8.0
     */
    public function ajax_save_mcp_enabled() {
        check_ajax_referer( 'vigia_ajax_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Unauthorized', 'vigia' ) );
        }

        $enabled = isset( $_POST['enabled'] ) && 'true' === $_POST['enabled'];

        // Stored as '1' or '0' and never deleted: update_option() does not
        // create an option whose first value is false, and a missing one costs
        // a query on every request that asks for it.
        update_option( VigIA_MCP_Server::OPTION_ENABLED, $enabled ? '1' : '0', true );

        if ( ! $enabled ) {
            update_option( VigIA_MCP_Server::OPTION_NOTICE, '0', true );
        }

        wp_send_json_success( array( 'enabled' => $enabled ) );
    }

    /**
     * Raise the notice for a site whose MCP server was in use, once per site.
     *
     * Until 2.7.0 the adapter came inside the plugin. A site updated from one
     * of those versions with a client connected keeps the server on
     * (VigIA_MCP_Server::decide_first_value()) and, if nothing on the site
     * boots an adapter any more, gets a notice that says so.
     *
     * @since 2.8.0
     * @since 2.8.3 Only the notice: the switch is decided on its first read.
     *
     * @param string $stored Version the site comes from.
     */
    private function maybe_migrate_mcp_switch( $stored ) {
        if ( null !== get_option( VigIA_MCP_Server::OPTION_NOTICE, null ) ) {
            return;
        }

        update_option( VigIA_MCP_Server::OPTION_NOTICE, '0', true );

        if ( ! is_string( $stored ) || version_compare( $stored, '2.8.0', '>=' ) ) {
            return;
        }

        if ( VigIA_MCP_Server::is_enabled() && ! VigIA_MCP_Server::is_mcp_active() ) {
            update_option( VigIA_MCP_Server::OPTION_NOTICE, '1', true );
        }
    }

    /**
     * Notice for a site whose MCP server was in use and has no adapter left.
     *
     * Only where maybe_migrate_mcp_switch() raised the flag, only for whoever
     * can act on it, and only on the dashboard, the plugins screen and VigIA's
     * own. It goes away for good when dismissed, when the server is switched
     * off, when the MCP Adapter plugin is active or when the MCP tab finds the
     * server running (VigIA_Extras_Page::render_mcp_tab()). The text tells what
     * happened on the update, not the state now, which only the tab knows.
     *
     * @since 2.8.0
     */
    public function mcp_adapter_notice() {
        if ( '1' !== (string) get_option( VigIA_MCP_Server::OPTION_NOTICE, '0' ) ) {
            return;
        }

        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $screen = get_current_screen();
        if ( ! $screen || ( ! in_array( $screen->id, array( 'dashboard', 'plugins' ), true ) && false === strpos( $screen->id, 'vigia' ) ) ) {
            return;
        }

        if ( ! VigIA_MCP_Server::is_enabled() || VigIA_MCP_Server::is_adapter_plugin_active() ) {
            update_option( VigIA_MCP_Server::OPTION_NOTICE, '0', true );
            return;
        }

        $nonce = wp_create_nonce( 'vigia_dismiss_mcp_notice' );
        ?>
        <div class="notice notice-warning is-dismissible vigia-mcp-adapter-notice">
            <p>
                <strong><?php esc_html_e( 'The VigIA MCP server stopped with this update.', 'vigia' ); ?></strong>
                <?php esc_html_e( 'VigIA no longer includes the MCP Adapter. Install the free MCP Adapter plugin to bring the server back.', 'vigia' ); ?>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=vigia-extras&tab=mcp' ) ); ?>">&rarr; <?php esc_html_e( 'Open the MCP tab', 'vigia' ); ?></a>
            </p>
        </div>
        <script>
        jQuery(document).ready(function($) {
            $('.vigia-mcp-adapter-notice').on('click', '.notice-dismiss', function() {
                $.post(ajaxurl, {
                    action: 'vigia_dismiss_mcp_notice',
                    nonce: '<?php echo esc_js( $nonce ); ?>'
                });
            });
        });
        </script>
        <?php
    }

    /**
     * AJAX: Dismiss the MCP Adapter notice.
     *
     * @since 2.8.0
     */
    public function ajax_dismiss_mcp_notice() {
        check_ajax_referer( 'vigia_dismiss_mcp_notice', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( '', '', array( 'response' => 403 ) );
        }

        update_option( VigIA_MCP_Server::OPTION_NOTICE, '0', true );
        wp_die();
    }

    /**
     * Sanitize taxonomy filters array (v1.2.0)
     *
     * @param array $filters Raw filters array.
     * @return array Sanitized filters.
     */
    private function sanitize_taxonomy_filters( $filters ) {
        if ( ! is_array( $filters ) ) {
            return array();
        }

        $sanitized = array();
        foreach ( $filters as $post_type => $taxonomies ) {
            $post_type = sanitize_key( $post_type );
            if ( ! is_array( $taxonomies ) ) {
                continue;
            }

            $sanitized[ $post_type ] = array();
            foreach ( $taxonomies as $taxonomy => $terms ) {
                $taxonomy = sanitize_key( $taxonomy );
                if ( ! is_array( $terms ) ) {
                    continue;
                }
                $sanitized[ $post_type ][ $taxonomy ] = array_map( 'absint', $terms );
            }
        }

        return $sanitized;
    }
}

/**
 * Initialize the plugin
 *
 * @return VigIA
 */
function vigia() {
    return VigIA::get_instance();
}

// Start the plugin.
vigia();