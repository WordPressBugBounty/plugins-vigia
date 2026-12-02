<?php
/**
 * LLMS Generator class
 *
 * Generates llms.txt and llms-full.txt files for AI consumption.
 *
 * @package VigIA
 * @since 1.2.0
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * LLMS Generator class
 */
class VigIA_LLMS_Generator {

    /**
     * Option name for LLMS settings
     */
    const OPTION_NAME = 'vigia_llms_settings';

    /**
     * Cron hook name for auto-regeneration
     */
    const CRON_HOOK = 'vigia_llms_regenerate';

    /**
     * The two files this class builds, and the only names it ever reads,
     * writes, deletes or serves.
     *
     * @since 2.7.0
     */
    const FILES = array( 'llms.txt', 'llms-full.txt' );

    /**
     * What the web server said about the charset of the physical llms.txt,
     * the last time the files were generated from the admin.
     *
     * @since 2.8.3
     */
    const OPTION_CHARSET = 'vigia_llms_charset_check';

    /**
     * Folder inside a site's uploads directory that holds its copies when
     * WordPress is the one serving them. See stored_path().
     *
     * @since 2.7.0
     */
    const STORAGE_DIR = 'vigia';

    /**
     * Default settings structure
     *
     * @var array
     */
    private static $defaults = array(
        'site_name'           => '',
        'site_description'    => '',
        'post_types'          => array(),
        'taxonomy_filters'    => array(),
        'manual_includes'     => array(),
        'manual_excludes'     => array(),
        'exclude_patterns'    => '',
        'exclude_noindex'     => true,
        'generate_full'       => false,
        'full_mode'           => 'full',
        'auto_regenerate'     => 'manual',
        'delivery'            => '',
        'robots_llms'         => false,
        'robots_llms_full'    => false,
        'last_generated'      => 0,
    );

    /**
     * Supported SEO plugins
     *
     * @var array
     */
    // phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- The 'meta_key' entries below are array keys in a static map of SEO plugins, not query arguments. The only real use is a get_post_meta() call, which is not a slow query.
    private static $seo_plugins = array(
        'yoast'        => array(
            'name'     => 'Yoast SEO',
            'file'     => 'wordpress-seo/wp-seo.php',
            'meta_key' => '_yoast_wpseo_meta-robots-noindex',
            'noindex'  => '1',
        ),
        'rankmath'     => array(
            'name'     => 'Rank Math',
            'file'     => 'seo-by-rank-math/rank-math.php',
            'meta_key' => 'rank_math_robots',
            'noindex'  => 'noindex',
            'is_array' => true,
        ),
        'aioseo'       => array(
            'name'     => 'All in One SEO',
            'file'     => 'all-in-one-seo-pack/all_in_one_seo_pack.php',
            'meta_key' => '_aioseo_noindex',
            'noindex'  => '1',
        ),
        'seopress'     => array(
            'name'     => 'SEOPress',
            'file'     => 'wp-seopress/seopress.php',
            'meta_key' => '_seopress_robots_index',
            'noindex'  => 'yes',
        ),
        'seoframework' => array(
            'name'     => 'The SEO Framework',
            'file'     => 'autodescription/autodescription.php',
            'meta_key' => '_genesis_noindex',
            'noindex'  => '1',
        ),
    );
    // phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_key

    /**
     * Initialize cron schedules
     */
    public static function init() {
        add_action( self::CRON_HOOK, array( __CLASS__, 'cron_regenerate' ) );
        add_filter( 'cron_schedules', array( __CLASS__, 'add_monthly_schedule' ) );

        // Advertise the llms.txt covering this site, the discovery mechanism the
        // spec settled on. It hangs off the llms feature and not off the Markdown
        // endpoints on purpose: the Markdown alternate is per page and exists only
        // where a .md does, while describedby covers every URL under the file's
        // path. Hanging it here means whoever actually serves llms.txt advertises
        // it, so with the Visibility sibling installed it is never emitted twice
        // (we stand down when it serves one) and never missing (we still emit it
        // when the sibling is installed with its llms module off, which is how it
        // ships).
        if ( ! is_admin() ) {
            add_action( 'wp_head', array( __CLASS__, 'link_tag' ), 5 );
            add_action( 'template_redirect', array( __CLASS__, 'link_header' ), 1 );

            // Answer /llms.txt and /llms-full.txt for a site whose copies live in
            // its uploads folder. Before WordPress parses the request, which would
            // otherwise run the main query only to find nothing there.
            add_filter( 'do_parse_request', array( __CLASS__, 'maybe_serve' ), 1 );
        }
    }

    /**
     * Is VigIA the one serving an llms.txt at this site's address?
     *
     * Deliberately cheap: this runs on every front-end request, and get_settings()
     * is an uncached direct query. A stat or two on paths we already know is all
     * it takes, and it is only reached when we are not ceding.
     *
     * @return bool
     */
    public static function serves_llms() {
        if ( self::is_ceded_to_visibility() ) {
            return false;
        }

        return self::is_served( 'llms.txt' );
    }

    /**
     * Where this site's files are written: 'file' for a physical file at the
     * site root, answered by the web server, or 'virtual' for a copy kept in the
     * site's uploads folder and answered by WordPress.
     *
     * A subsite of a network has no choice. The sites of a network share one
     * root, so a file written there is answered at every domain of the network:
     * the main site's llms.txt was being served, with its name and its links, on
     * each subdomain and on each mapped domain, and no other site could have its
     * own. Served by WordPress, each site answers at its own address with its
     * own copy, because core has already resolved the site from the domain by
     * the time a plugin runs (`ms_load_current_site_and_network()`,
     * `wp-includes/ms-load.php:297-322` in 7.1.2).
     *
     * Whoever owns the root chooses: a single site, and the main site of a
     * network. Until they do, nothing changes for them. A single site keeps its
     * physical file. So does a main site that already has one: taking it out of
     * the root is what frees the other domains, but it only works where the
     * server hands a request for a `.txt` it does not find to WordPress, and a
     * server that answers those itself would leave that site with a 404 and no
     * way back. So that move is theirs to make, and to undo. A main site with
     * nothing at the root starts out served by WordPress, the delivery that does
     * not reach the other domains. Either way the answer is stored the first
     * time the files are built (see pin_delivery()), so it stops depending on
     * what is at the root.
     *
     * @since 2.7.0
     *
     * @param array|null $settings Settings to read the choice from. Read from the
     *                             database when omitted.
     * @return string 'file' or 'virtual'.
     */
    public static function delivery_mode( $settings = null ) {
        if ( ! self::owns_root() ) {
            return 'virtual';
        }

        if ( null === $settings ) {
            $settings = self::get_settings();
        }

        $choice = isset( $settings['delivery'] ) ? $settings['delivery'] : '';
        if ( 'file' === $choice || 'virtual' === $choice ) {
            return $choice;
        }

        // Not chosen yet.
        if ( is_multisite() ) {
            return ( file_exists( ABSPATH . 'llms.txt' ) || file_exists( ABSPATH . 'llms-full.txt' ) ) ? 'file' : 'virtual';
        }

        return 'file';
    }

    /**
     * Write down the delivery a site starts out with, the first time its files
     * are built.
     *
     * Until its owner chooses, the main site of a network takes its delivery
     * from what is at the root (see delivery_mode()). Left at that, it would go
     * on following the disk: a file somebody else dropped at the root would turn
     * a site served by WordPress into a physical one at its next rebuild, in
     * front of every other site of the network, and emptying the root would
     * turn it back. So the answer is stored once, and from then on only the
     * owner changes it.
     *
     * @since 2.7.0
     *
     * @param array  $settings Normalized settings the files are being built with.
     * @param string $mode     What delivery_mode() resolved for them.
     */
    private static function pin_delivery( $settings, $mode ) {
        if ( ! self::owns_root() || ! empty( $settings['delivery'] ) ) {
            return;
        }

        $stored = get_option( self::OPTION_NAME, array() );
        if ( ! is_array( $stored ) || ! empty( $stored['delivery'] ) ) {
            return;
        }

        $stored['delivery'] = ( 'virtual' === $mode ) ? 'virtual' : 'file';
        update_option( self::OPTION_NAME, $stored, false );
    }

    /**
     * Path of this site's copy of a file when WordPress serves it.
     *
     * In the uploads folder, which is the one place a plugin can count on being
     * writable and which is already per site in a network
     * (`uploads/sites/<id>/`, `wp-includes/functions.php:2504-2518` in 7.1.2).
     * Not in the database: llms-full.txt carries the text of every entry and runs
     * to tens of megabytes on a large site.
     *
     * @since 2.7.0
     *
     * @param string $filename One of FILES.
     * @return string Absolute path, or '' when there is no uploads folder to use.
     */
    private static function stored_path( $filename ) {
        if ( ! in_array( $filename, self::FILES, true ) ) {
            return '';
        }

        $uploads = wp_upload_dir( null, false );
        if ( ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
            return '';
        }

        return trailingslashit( $uploads['basedir'] ) . self::STORAGE_DIR . '/' . $filename;
    }

    /**
     * Is the root of the install this site's alone to write and to delete?
     *
     * Same rule as VigIA_Robots_Manager::owns_root_files(): in a network the root
     * is shared and only the main site speaks for it.
     *
     * @since 2.7.0
     *
     * @return bool
     */
    private static function owns_root() {
        return ! is_multisite() || is_main_site();
    }

    /**
     * This site's own copy of a file, wherever it lives.
     *
     * The one at the root comes first when both are there: the web server
     * answers a physical file before WordPress is even loaded, so that is the
     * copy being served. A root file that is not this site's (a subsite looking
     * at the network root) is never its own copy.
     *
     * @since 2.7.0
     *
     * @param string $filename One of FILES.
     * @return string Absolute path, or '' when this site has none.
     */
    public static function own_path( $filename ) {
        if ( ! in_array( $filename, self::FILES, true ) ) {
            return '';
        }

        if ( self::owns_root() && file_exists( ABSPATH . $filename ) ) {
            return ABSPATH . $filename;
        }

        $stored = self::stored_path( $filename );

        return ( '' !== $stored && file_exists( $stored ) ) ? $stored : '';
    }

    /**
     * Is a physical file that belongs to another site answering at this site's
     * address?
     *
     * Only in a network, and only for a site that sits at the root path of the
     * network (a subdomain or a mapped domain): `/site/llms.txt` on a network by
     * subdirectories is not the file at the root. Nothing this site does changes
     * it, since the file is not its own to remove.
     *
     * @since 2.7.0
     *
     * @param string $filename One of FILES.
     * @return bool
     */
    public static function is_shadowed( $filename ) {
        if ( self::owns_root() || ! in_array( $filename, self::FILES, true ) ) {
            return false;
        }

        if ( ! file_exists( ABSPATH . $filename ) ) {
            return false;
        }

        $site    = get_site();
        $network = get_network();

        return $site && $network && $site->path === $network->path;
    }

    /**
     * Does this site have a file of its own that is the one answering at its
     * address? Says nothing about the Visibility sibling: see serves_llms().
     *
     * @since 2.7.0
     *
     * @param string $filename One of FILES.
     * @return bool
     */
    public static function is_served( $filename ) {
        return '' !== self::own_path( $filename ) && ! self::is_shadowed( $filename );
    }

    /**
     * Which of the two files the request in course asks for, if any.
     *
     * Compared with the address the file has on this site, home path included,
     * so a site in a subdirectory answers at `/site/llms.txt` and nowhere else.
     * The query string is left out of the comparison, as a web server does for a
     * physical file.
     *
     * The address is validated against the shape it must have, not cleaned and
     * then compared. A sanitizer takes characters out before anybody looks:
     * what is left of `/llms%0a.txt` after esc_url_raw(), or of `/llms.txt<`
     * after wp_strip_all_tags(), is `/llms.txt`, and the file would answer at
     * addresses that are not its own.
     *
     * @since 2.7.0
     *
     * @return string One of FILES, or '' when the request is for something else.
     */
    private static function requested_file() {
        if ( ! isset( $_SERVER['REQUEST_URI'] ) || ! is_string( $_SERVER['REQUEST_URI'] ) ) {
            return '';
        }

        $uri = filter_var(
            wp_unslash( $_SERVER['REQUEST_URI'] ),
            FILTER_VALIDATE_REGEXP,
            array( 'options' => array( 'regexp' => '#/llms(?:-full)?\.txt(?:\?.*)?$#D' ) )
        );
        if ( ! is_string( $uri ) ) {
            return '';
        }

        $path = (string) substr( $uri, 0, strcspn( $uri, '?' ) );
        $home = untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );

        foreach ( self::FILES as $filename ) {
            if ( $home . '/' . $filename === $path ) {
                return $filename;
            }
        }

        return '';
    }

    /**
     * Serve this site's llms.txt or llms-full.txt from its uploads folder.
     *
     * Hooked on `do_parse_request`. A physical file at the same address never
     * gets here: the web server answers it first. So what reaches this point is
     * a site with no such file, and the copy served is the one generate() left
     * in its uploads folder, or nothing, and WordPress goes on to its 404.
     *
     * Nothing is built here. The document is the one the button or cron wrote,
     * as with the physical file: a site with tens of thousands of entries cannot
     * build it inside the request of whoever asks.
     *
     * A crawler blocked in VigIA does not get this far either: VigIA_Blocker
     * turns it away on `plugins_loaded`. And the visit is recorded like any
     * other, on `shutdown`, which a physical file never allowed: the web server
     * answered and no PHP ran.
     *
     * @since 2.7.0
     *
     * @param bool $do_parse Whether WordPress should parse the request.
     * @return bool The value received, untouched.
     */
    public static function maybe_serve( $do_parse ) {
        $filename = self::requested_file();
        if ( '' === $filename ) {
            return $do_parse;
        }

        $path = self::stored_path( $filename );
        if ( '' === $path || ! is_file( $path ) || ! is_readable( $path ) ) {
            return $do_parse;
        }

        // The Visibility sibling serves these addresses itself when its own
        // llms.txt is on, and a copy of ours left behind must not answer for it.
        if ( self::is_ceded_to_visibility() ) {
            return $do_parse;
        }

        self::send_file( $path );

        return $do_parse;
    }

    /**
     * Send one of the stored files as plain text and stop.
     *
     * @since 2.7.0
     *
     * @param string $path Absolute path of the stored copy.
     */
    private static function send_file( $path ) {
        // A document to be read: GET and HEAD, as the `Allow` header says.
        if ( ! VigIA_Content_Access::is_read_request() ) {
            status_header( 405 );
            header( 'Allow: GET, HEAD' );
            nocache_headers();
            header( 'Content-Type: text/plain; charset=utf-8' );
            header( 'X-Content-Type-Options: nosniff' );
            echo 'Method not allowed';
            exit;
        }

        $modified = (int) filemtime( $path );

        status_header( 200 );

        // Plain text, never HTML. nosniff keeps a browser from second-guessing
        // that and rendering the response as markup in the site's own origin.
        // Both before the conditional answer below, not after it: PHP adds its
        // default `Content-Type: text/html` to any response that declares none, a
        // 304 included, and a cache that refreshes the copy it holds from that
        // 304 may take the type along with it (RFC 9111, section 3.2).
        header( 'Content-Type: text/plain; charset=utf-8' );
        header( 'X-Content-Type-Options: nosniff' );

        // The same document for whoever asks, so it may be reused. With blocks
        // configured it is kept out of shared caches: a blocked crawler is turned
        // away here, at the origin, and a cache in front of the site never asks.
        // Same rule as the Markdown documents. And the same when something already
        // gave this response a cookie (2.8.4), which a shared cache would keep and
        // hand to the next visitor along with the file.
        $blocks  = class_exists( 'VigIA_Blocker' ) ? VigIA_Blocker::get_all_blocks() : array();
        $private = ! empty( $blocks ) || VigIA_Markdown_Endpoints::response_sets_cookie();
        header( 'Cache-Control: ' . ( $private ? 'private, ' : '' ) . 'max-age=' . HOUR_IN_SECONDS );
        header_remove( 'Expires' );

        if ( $modified > 0 ) {
            header( 'Last-Modified: ' . gmdate( 'D, d M Y H:i:s', $modified ) . ' GMT' );

            // Whoever already holds this copy gets a 304 with no body, which for
            // llms-full.txt is most of the cost.
            $since = isset( $_SERVER['HTTP_IF_MODIFIED_SINCE'] ) ? strtotime( sanitize_text_field( wp_unslash( $_SERVER['HTTP_IF_MODIFIED_SINCE'] ) ) ) : false;
            if ( false !== $since && $since >= $modified ) {
                status_header( 304 );
                exit;
            }
        }

        $method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
        if ( 'HEAD' !== $method ) {
            self::stream_file( $path );
        }

        exit;
    }

    /**
     * Write a stored file to the response a piece at a time.
     *
     * llms-full.txt carries the text of every entry and can be larger than the
     * memory limit, so it must never be held whole. readfile() looks like it
     * does that and does not: it hands the file to the output layer in a single
     * write, and with any output buffer open (`output_buffering = 4096` in
     * php.ini is enough, and it is the usual production value) PHP allocates
     * room for all of it first. Measured on the multisite test site with a file
     * of 300 MB and a limit of 256 MB: a fatal error and a 500. In pieces of one
     * megabyte the same file goes out whole.
     *
     * WP_Filesystem is not an option here: it has no streaming read, and
     * loading it on a front-end request probes the filesystem with a temporary
     * file.
     *
     * @since 2.7.0
     *
     * @param string $path Absolute path of the stored copy.
     */
    private static function stream_file( $path ) {
        // A buffer opened with no chunk size (ob_start() by another plugin, a
        // page cache) keeps everything written to it until the request ends,
        // piece by piece or not. Whatever they hold so far is not this document,
        // so they are dropped. One that cannot be removed (zlib.output_compression)
        // is left alone: it works in chunks and lets each piece through.
        while ( ob_get_level() > 0 ) {
            $buffer = ob_get_status();
            if ( empty( $buffer['flags'] ) || ! ( $buffer['flags'] & PHP_OUTPUT_HANDLER_REMOVABLE ) ) {
                break;
            }
            ob_end_clean();
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Reads a stored text file in pieces; see the note above on WP_Filesystem.
        $in = fopen( $path, 'rb' );
        // The response body, not a file on disk.
        $out = fopen( 'php://output', 'wb' );

        if ( $in && $out ) {
            while ( ! feof( $in ) ) {
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- One megabyte of the stored file at a time.
                $piece = fread( $in, MB_IN_BYTES );
                if ( false === $piece || '' === $piece ) {
                    break;
                }

                // Written to php://output and not echoed: a plain text document
                // with its own Content-Type and nosniff, never markup.
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- The response body, not a file on disk.
                fwrite( $out, $piece );
            }
        }

        if ( $in ) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Handle opened above.
            fclose( $in );
        }
        if ( $out ) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Handle opened above.
            fclose( $out );
        }
    }

    /**
     * `<link rel="describedby">` pointing at llms.txt, in the head of every
     * front-end view. Site-wide on purpose: an llms.txt describes every page under
     * its path, so an agent landing on any URL can find the index. Skipped on
     * 404s, which describe nothing.
     */
    public static function link_tag() {
        if ( is_404() || ! self::serves_llms() ) {
            return;
        }

        printf(
            '<link rel="describedby" href="%s" />' . "\n",
            esc_url( home_url( '/llms.txt' ) )
        );
    }

    /**
     * The same relation as a `Link:` header, for clients that never parse the HTML
     * head. The spec calls out the header form precisely because it also covers
     * non-HTML resources.
     */
    public static function link_header() {
        if ( is_404() || headers_sent() || ! self::serves_llms() ) {
            return;
        }

        header( 'Link: <' . esc_url_raw( home_url( '/llms.txt' ) ) . '>; rel="describedby"', false );
    }

    /**
     * Get settings directly from database (bypasses object cache)
     *
     * @return array
     */
    public static function get_settings() {
        global $wpdb;

        // Direct DB query to bypass object cache completely.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $row = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
                self::OPTION_NAME
            )
        );

        $settings = array();
        if ( $row ) {
            // Decode without allowing object instantiation (guards against PHP object injection).
            $decoded  = is_serialized( $row ) ? unserialize( $row, array( 'allowed_classes' => false ) ) : $row;
            $settings = is_array( $decoded ) ? $decoded : array();
        }
        $settings = self::normalize_settings( $settings );

        // Defaults for empty values. Decoded, because core stores both already
        // escaped and these two end up in a plain text file. See site_name().
        if ( empty( $settings['site_name'] ) ) {
            $settings['site_name'] = self::site_name();
        }
        if ( empty( $settings['site_description'] ) ) {
            $settings['site_description'] = self::site_description();
        }

        return $settings;
    }

    /**
     * Normalize settings to correct types
     *
     * @param array $settings Raw settings.
     * @return array
     */
    private static function normalize_settings( $settings ) {
        if ( ! is_array( $settings ) ) {
            $settings = array();
        }

        $normalized = self::$defaults;

        // Strings.
        foreach ( array( 'site_name', 'site_description', 'exclude_patterns', 'full_mode', 'auto_regenerate', 'delivery' ) as $key ) {
            if ( isset( $settings[ $key ] ) ) {
                $normalized[ $key ] = (string) $settings[ $key ];
            }
        }

        // Arrays.
        foreach ( array( 'post_types', 'taxonomy_filters', 'manual_includes', 'manual_excludes' ) as $key ) {
            if ( isset( $settings[ $key ] ) && is_array( $settings[ $key ] ) ) {
                $normalized[ $key ] = $settings[ $key ];
            }
        }

        // Booleans.
        foreach ( array( 'exclude_noindex', 'generate_full', 'robots_llms', 'robots_llms_full' ) as $key ) {
            if ( isset( $settings[ $key ] ) ) {
                $normalized[ $key ] = self::to_bool( $settings[ $key ] );
            }
        }

        // Integer.
        if ( isset( $settings['last_generated'] ) ) {
            $normalized['last_generated'] = (int) $settings['last_generated'];
        }

        // Validate enums.
        if ( ! in_array( $normalized['full_mode'], array( 'full', 'excerpt' ), true ) ) {
            $normalized['full_mode'] = 'full';
        }
        if ( ! in_array( $normalized['auto_regenerate'], array( 'manual', 'daily', 'weekly', 'monthly' ), true ) ) {
            $normalized['auto_regenerate'] = 'manual';
        }
        // Empty means not chosen yet: see delivery_mode().
        if ( ! in_array( $normalized['delivery'], array( 'file', 'virtual' ), true ) ) {
            $normalized['delivery'] = '';
        }

        return $normalized;
    }

    /**
     * Convert to boolean
     *
     * @param mixed $value Value.
     * @return bool
     */
    private static function to_bool( $value ) {
        if ( is_bool( $value ) ) {
            return $value;
        }
        if ( is_string( $value ) ) {
            return in_array( strtolower( $value ), array( 'true', '1', 'yes', 'on' ), true );
        }
        return (bool) $value;
    }

    /**
     * Whether the current user is kept from changing these settings because
     * they decide what a file at the network root says.
     *
     * That is the case on the main site of a network, for a user who is not a
     * network administrator, when the llms files are at the root or would be,
     * or when the lines that point to them in a physical robots.txt at the root
     * would change. Served by WordPress, the files are this site's alone and the
     * settings stay editable. See VigIA_Robots_Manager::shared_root_locked().
     *
     * @since 2.8.3
     *
     * @param array|null $settings Settings about to be saved, or null to ask
     *                             about the current ones only.
     * @return bool
     */
    public static function root_llms_locked( $settings = null ) {
        if ( ! VigIA_Robots_Manager::shared_root_locked() ) {
            return false;
        }

        if ( 'file' === self::delivery_mode() || file_exists( ABSPATH . 'llms.txt' ) || file_exists( ABSPATH . 'llms-full.txt' ) ) {
            return true;
        }

        if ( null === $settings ) {
            return false;
        }

        $settings = self::normalize_settings( $settings );

        if ( 'file' === self::delivery_mode( $settings ) ) {
            return true;
        }

        if ( VigIA_Robots_Manager::has_physical_robots() ) {
            $current = self::get_settings();
            $now     = array( ! empty( $current['robots_llms'] ), ! empty( $current['robots_llms_full'] ) && ! empty( $current['generate_full'] ) );
            $asked   = array( ! empty( $settings['robots_llms'] ), ! empty( $settings['robots_llms_full'] ) && ! empty( $settings['generate_full'] ) );
            if ( $now !== $asked ) {
                return true;
            }
        }

        return false;
    }

    /**
     * What a user kept out by root_llms_locked() is told.
     *
     * @since 2.8.3
     *
     * @return string
     */
    public static function root_llms_locked_message() {
        return __( 'On this network the llms files, or the robots.txt lines that point to them, are at the network root, and every site of the network serves them. Only a network administrator can change them. Served by WordPress, each site has its own files.', 'vigia' );
    }

    /**
     * Save settings (complete replacement, no merging)
     *
     * @since 2.8.3 Returns a WP_Error for a user kept out by root_llms_locked().
     *
     * @param array $settings Complete settings.
     * @return bool|WP_Error
     */
    public static function save_settings( $settings ) {
        if ( self::root_llms_locked( $settings ) ) {
            return new WP_Error( 'network_root_locked', self::root_llms_locked_message() );
        }

        $settings = self::normalize_settings( $settings );

        // Update cron.
        self::schedule_regeneration( $settings['auto_regenerate'] );

        // Clear all caches.
        wp_cache_delete( self::OPTION_NAME, 'options' );
        wp_cache_delete( 'alloptions', 'options' );
        wp_cache_flush();

        // Save with autoload disabled.
        $saved = update_option( self::OPTION_NAME, $settings, false );

        // Clear again.
        wp_cache_delete( self::OPTION_NAME, 'options' );
        wp_cache_delete( 'alloptions', 'options' );

        // Update robots.txt.
        if ( class_exists( 'VigIA_Robots_Manager' ) ) {
            VigIA_Robots_Manager::update_llms_references(
                $settings['robots_llms'],
                $settings['robots_llms_full'] && $settings['generate_full']
            );
        }

        return $saved;
    }

    /**
     * Generate files (does NOT save settings)
     *
     * @param array $settings Settings.
     * @return array|WP_Error
     */
    public static function generate( $settings ) {
        // Cede to the Visibility sibling when it serves llms.txt: stop writing our
        // physical file (it would shadow Visibility's virtual output) and remove
        // any of ours already on disk. See VigIA_Sibling_Visibility.
        if ( self::is_ceded_to_visibility() ) {
            self::cleanup_for_cession();
            return new WP_Error(
                'ceded_to_visibility',
                __( 'Visibility now manages llms.txt on this site. To use VigIA\'s generator instead, disable llms.txt in Visibility first.', 'vigia' )
            );
        }

        $settings = self::normalize_settings( $settings );

        // Both files are written to the site root and served by the web server to
        // everybody, but they are built by whoever pressed the button in wp-admin.
        // Build them as a logged-out visitor so what goes in is what a logged-out
        // visitor may read. See VigIA_Content_Access::begin_anonymous_context().
        // And in the site's language, not the admin's. Both files are one copy
        // served to everybody, but the section headings are post type labels and
        // the posts page summary is a translated string, so whoever pressed the
        // button would otherwise decide what language they come out in: an admin
        // reading wp-admin in English writes `## Posts` into a Spanish site's
        // llms.txt. switch_to_locale() returns false when the locale is already
        // the current one, which is the cron case.
        $switched = switch_to_locale( get_locale() );

        // And without the pieces that paint the session of whoever builds them,
        // which the anonymous context does not reach: see
        // VigIA_Content_Access::begin_sessionless_render().
        VigIA_Content_Access::begin_anonymous_context();
        VigIA_Content_Access::begin_sessionless_render();

        try {
            return self::build_and_write( $settings );
        } finally {
            VigIA_Content_Access::end_sessionless_render();
            VigIA_Content_Access::end_anonymous_context();

            if ( $switched ) {
                restore_previous_locale();
            }
        }
    }

    /**
     * Build both files and write them out. Always called inside the anonymous
     * context set up by generate().
     *
     * @param array $settings Normalized settings.
     * @return array|WP_Error
     */
    private static function build_and_write( $settings ) {
        $post_ids = self::get_final_post_ids( $settings );

        if ( empty( $post_ids ) ) {
            return new WP_Error(
                'no_content',
                __( 'No content selected. Please select at least one post type or add content manually.', 'vigia' )
            );
        }

        $mode = self::delivery_mode( $settings );
        self::pin_delivery( $settings, $mode );

        // Generate llms.txt.
        $llms_content = self::generate_llms_txt( $settings, $post_ids );
        $llms_result  = self::write_file( 'llms.txt', $llms_content, $mode );

        if ( is_wp_error( $llms_result ) ) {
            return $llms_result;
        }

        $result = array(
            'llms_txt' => array(
                'url'   => home_url( '/llms.txt' ),
                'size'  => strlen( $llms_content ),
                'count' => count( $post_ids ),
            ),
            'llms_full_txt' => null,
        );

        // Generate llms-full.txt if enabled.
        if ( $settings['generate_full'] ) {
            $full_content = self::generate_llms_full_txt( $settings, $post_ids );
            $full_result  = self::write_file( 'llms-full.txt', $full_content, $mode );

            if ( is_wp_error( $full_result ) ) {
                return $full_result;
            }

            $result['llms_full_txt'] = array(
                'url'   => home_url( '/llms-full.txt' ),
                'size'  => strlen( $full_content ),
                'count' => count( $post_ids ),
            );
        } else {
            // Remove llms-full.txt if disabled.
            self::delete_file( 'llms-full.txt' );
        }

        return $result;
    }

    /**
     * Regenerate a single llms file from the saved settings, without touching
     * the other one. Backs the command palette's quick actions.
     *
     * @param string $which 'full' for llms-full.txt, anything else for llms.txt.
     * @return array|WP_Error Result with url/size/count, or a WP_Error.
     */
    public static function regenerate_file( $which ) {
        if ( self::is_ceded_to_visibility() ) {
            self::cleanup_for_cession();
            return new WP_Error(
                'ceded_to_visibility',
                __( 'Visibility now manages llms.txt on this site. To use VigIA\'s generator instead, disable llms.txt in Visibility first.', 'vigia' )
            );
        }

        $settings = self::normalize_settings( self::get_settings() );

        // Same reasoning as generate(), both for the anonymous context and for
        // the locale: built by an admin, read by everybody.
        $switched = switch_to_locale( get_locale() );

        VigIA_Content_Access::begin_anonymous_context();
        VigIA_Content_Access::begin_sessionless_render();

        try {
            return self::rebuild_one( $settings, $which );
        } finally {
            VigIA_Content_Access::end_sessionless_render();
            VigIA_Content_Access::end_anonymous_context();

            if ( $switched ) {
                restore_previous_locale();
            }
        }
    }

    /**
     * Rebuild a single llms file. Always called inside the anonymous context set
     * up by regenerate_file().
     *
     * @param array  $settings Normalized settings.
     * @param string $which    'full' for llms-full.txt, anything else for llms.txt.
     * @return array|WP_Error
     */
    private static function rebuild_one( $settings, $which ) {
        $post_ids = self::get_final_post_ids( $settings );

        if ( empty( $post_ids ) ) {
            return new WP_Error(
                'no_content',
                __( 'No content selected. Configure llms.txt in VigIA > Extras > LLMs first.', 'vigia' )
            );
        }

        $mode = self::delivery_mode( $settings );

        if ( 'full' === $which ) {
            if ( empty( $settings['generate_full'] ) ) {
                return new WP_Error(
                    'full_disabled',
                    __( 'llms-full.txt is not enabled. Turn it on in VigIA > Extras > LLMs first.', 'vigia' )
                );
            }
            self::pin_delivery( $settings, $mode );
            $content = self::generate_llms_full_txt( $settings, $post_ids );
            $result  = self::write_file( 'llms-full.txt', $content, $mode );
            $url     = home_url( '/llms-full.txt' );
        } else {
            self::pin_delivery( $settings, $mode );
            $content = self::generate_llms_txt( $settings, $post_ids );
            $result  = self::write_file( 'llms.txt', $content, $mode );
            $url     = home_url( '/llms.txt' );
        }

        if ( is_wp_error( $result ) ) {
            return $result;
        }

        return array(
            'url'   => $url,
            'size'  => strlen( $content ),
            'count' => count( $post_ids ),
        );
    }

    /**
     * Save and generate in one call
     *
     * @param array $settings Settings from form.
     * @return array|WP_Error
     */
    public static function save_and_generate( $settings ) {
        // Before anything is saved or scheduled (2.8.3).
        if ( self::root_llms_locked( $settings ) ) {
            return new WP_Error( 'network_root_locked', self::root_llms_locked_message() );
        }

        $settings['last_generated'] = time();

        // Normalize settings.
        $settings = self::normalize_settings( $settings );

        // Update cron schedule.
        self::schedule_regeneration( $settings['auto_regenerate'] );

        // Clear caches before saving.
        wp_cache_delete( self::OPTION_NAME, 'options' );
        wp_cache_delete( 'alloptions', 'options' );
        wp_cache_flush();

        // Save settings to database (WITHOUT updating robots.txt yet).
        update_option( self::OPTION_NAME, $settings, false );

        // Clear caches after saving.
        wp_cache_delete( self::OPTION_NAME, 'options' );
        wp_cache_delete( 'alloptions', 'options' );

        // Generate files FIRST (so they exist when we update robots.txt).
        $result = self::generate( $settings );

        if ( is_wp_error( $result ) ) {
            return $result;
        }

        // NOW update robots.txt (files exist at this point).
        if ( class_exists( 'VigIA_Robots_Manager' ) ) {
            VigIA_Robots_Manager::update_llms_references(
                $settings['robots_llms'],
                $settings['robots_llms_full'] && $settings['generate_full']
            );
        }

        return $result;
    }

    /**
     * Schedule cron
     *
     * @param string $frequency Frequency.
     */
    public static function schedule_regeneration( $frequency ) {
        // Every event of the hook, not only the next one: cron_regenerate() can
        // leave a one-off retry ahead of the recurring event, and unscheduling
        // just the first would keep the old recurrence and add a second one.
        wp_clear_scheduled_hook( self::CRON_HOOK );

        if ( 'manual' === $frequency ) {
            return;
        }

        $schedules = array(
            'daily'   => 'daily',
            'weekly'  => 'weekly',
            'monthly' => 'monthly',
        );

        if ( isset( $schedules[ $frequency ] ) ) {
            wp_schedule_event( time() + HOUR_IN_SECONDS, $schedules[ $frequency ], self::CRON_HOOK );
        }
    }

    /**
     * Put the scheduled rebuild back when the setting asks for one and no event
     * is waiting.
     *
     * Deactivating the plugin clears the event, and only saving the llms
     * settings scheduled it again: a site that was deactivated and activated
     * kept saying daily, weekly or monthly on screen and rebuilt nothing.
     *
     * @since 2.6.8
     * @return void
     */
    public static function restore_schedule() {
        if ( false !== wp_next_scheduled( self::CRON_HOOK ) ) {
            return;
        }

        $settings = self::get_settings();
        if ( 'manual' === $settings['auto_regenerate'] ) {
            return;
        }

        // A plugin is activated after `init`, so init() has not registered the
        // monthly interval in that request, and core refuses an event whose
        // interval it does not know.
        add_filter( 'cron_schedules', array( __CLASS__, 'add_monthly_schedule' ) );

        self::schedule_regeneration( $settings['auto_regenerate'] );
    }

    /**
     * Leave a rebuild of the files to cron, as soon as it runs.
     *
     * For whoever must not wait for it: the update routine, which runs inside a
     * page of wp-admin (see VigIA::maybe_upgrade_version()). cron_regenerate()
     * does the work in a request of its own, as a logged-out visitor, and
     * declines it by itself when there is no llms.txt on disk or the Visibility
     * sibling serves the file.
     *
     * Core drops the event when another of this hook is due within ten minutes
     * (`wp_schedule_single_event()`, `wp-includes/cron.php:130-160` in 7.1.2):
     * the files are about to be rebuilt anyway.
     *
     * On a site where WP-Cron does not run the event waits, and the files stay
     * as the previous version wrote them until they are generated by hand.
     *
     * @since 2.6.8
     * @return bool Whether an event was scheduled.
     */
    public static function queue_rebuild() {
        // A file on disk is the signal: the generator has no on/off flag of its
        // own, it either has written the files or it has not. And a file of this
        // site's own: llms_exists() does not count the one at the root of a
        // network for anybody but the main site (see own_path()).
        if ( ! self::llms_exists() ) {
            return false;
        }

        // reconcile_visibility_cession() removes our files on this same hook.
        if ( self::is_ceded_to_visibility() ) {
            return false;
        }

        return true === wp_schedule_single_event( time(), self::CRON_HOOK );
    }

    /**
     * Add monthly schedule
     *
     * @param array $schedules Schedules.
     * @return array
     */
    public static function add_monthly_schedule( $schedules ) {
        if ( ! isset( $schedules['monthly'] ) ) {
            $schedules['monthly'] = array(
                'interval' => 30 * DAY_IN_SECONDS,
                'display'  => __( 'Once Monthly', 'vigia' ),
            );
        }
        return $schedules;
    }

    /**
     * Cron callback
     */
    public static function cron_regenerate() {
        // Visibility owns llms.txt now: don't regenerate, and drop our own
        // physical file so it stops shadowing Visibility's virtual output.
        if ( self::is_ceded_to_visibility() ) {
            self::cleanup_for_cession();
            return;
        }

        if ( ! self::llms_exists() ) {
            return;
        }

        // With ALTERNATE_WP_CRON the scheduled events do not run in a request of
        // their own: WordPress runs them inside the page view of whoever happened
        // to visit (`spawn_cron()`, `wp-includes/cron.php:937-955` in 7.1.2), after
        // that visitor's store session has been loaded. Both files would be built
        // with it and served to everybody until the next run. So a request that
        // brings cookies or a user does not build them: it leaves a retry a few
        // minutes ahead, for a request that brings neither. The ordinary cron,
        // a loopback request to wp-cron.php, a system cron and WP-CLI carry no
        // cookies, and nothing changes for them.
        if ( ! ( defined( 'WP_CLI' ) && WP_CLI ) && ! VigIA_Content_Access::is_shareable_request() ) {
            // Core ignores a one-off event identical to another within ten
            // minutes (`wp-includes/cron.php:129-151`), so retries do not pile up.
            wp_schedule_single_event( time() + 5 * MINUTE_IN_SECONDS, self::CRON_HOOK );
            return;
        }

        // Only the date is stored here, and not through save_settings() (2.6.7).
        // That one also schedules the event again, an hour from now, and by the
        // time this runs WordPress has already scheduled the next one at the
        // frequency chosen (`wp-cron.php:129` reschedules, `:191` calls the hook,
        // in 7.1.2). The hour won every time: the files were rebuilt every hour
        // whether the setting said daily, weekly or monthly, and each run flushed
        // the whole object cache on its way through save_settings().
        $settings                   = self::get_settings();
        $settings['last_generated'] = time();
        update_option( self::OPTION_NAME, self::normalize_settings( $settings ), false );

        // What save_settings() did besides, and still belongs here: the lines of
        // robots.txt that point to the files.
        if ( class_exists( 'VigIA_Robots_Manager' ) ) {
            VigIA_Robots_Manager::update_llms_references(
                $settings['robots_llms'],
                $settings['robots_llms_full'] && $settings['generate_full']
            );
        }

        self::generate( $settings );
    }

    /**
     * Get public post types
     *
     * @return array
     */
    public static function get_public_post_types() {
        $post_types = get_post_types( array( 'public' => true ), 'objects' );
        $result     = array();

        // The types these surfaces may serve at all: addressable on the front end
        // and not gated by an LMS or membership plugin. Reading the list from one
        // place keeps the checkboxes on offer and the entries actually published
        // from drifting apart. See VigIA_Content_Access::servable_post_types().
        $servable = VigIA_Content_Access::servable_post_types();

        foreach ( $post_types as $pt ) {
            if ( 'attachment' === $pt->name ) {
                continue;
            }

            if ( ! in_array( $pt->name, $servable, true ) ) {
                continue;
            }

            $count = wp_count_posts( $pt->name );
            $result[ $pt->name ] = array(
                'name'  => $pt->name,
                'label' => $pt->labels->name,
                'count' => isset( $count->publish ) ? (int) $count->publish : 0,
            );
        }

        return $result;
    }

    /**
     * Get taxonomies for post type
     *
     * @param string $post_type Post type.
     * @return array
     */
    public static function get_post_type_taxonomies( $post_type ) {
        $taxonomies = get_object_taxonomies( $post_type, 'objects' );
        $result     = array();

        foreach ( $taxonomies as $tax ) {
            if ( ! $tax->public ) {
                continue;
            }

            $terms = get_terms( array(
                'taxonomy'   => $tax->name,
                'hide_empty' => true,
            ) );

            if ( is_wp_error( $terms ) || empty( $terms ) ) {
                continue;
            }

            $term_list = array();
            foreach ( $terms as $term ) {
                $term_list[] = array(
                    'id'    => $term->term_id,
                    'name'  => $term->name,
                    'slug'  => $term->slug,
                    'count' => $term->count,
                );
            }

            $result[ $tax->name ] = array(
                'name'  => $tax->name,
                'label' => $tax->labels->name,
                'terms' => $term_list,
            );
        }

        return $result;
    }

    /**
     * Search posts
     *
     * @param string $search      Search term.
     * @param array  $exclude_ids Exclude IDs.
     * @param int    $limit       Limit.
     * @return array
     */
    public static function search_posts( $search = '', $exclude_ids = array(), $limit = 20 ) {
        $args = array(
            'post_type'      => get_post_types( array( 'public' => true ) ),
            'post_status'    => 'publish',
            'posts_per_page' => $limit,
            'orderby'        => 'relevance',
            'order'          => 'DESC',
        );

        if ( $search ) {
            $args['s'] = $search;
        }
        if ( $exclude_ids ) {
            // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- Small, manually-curated exclusion list in an admin-only post picker; never a large set.
            $args['post__not_in'] = array_map( 'absint', $exclude_ids );
        }

        $posts  = get_posts( $args );
        $result = array();

        foreach ( $posts as $post ) {
            $result[] = array(
                'id'    => $post->ID,
                'title' => get_the_title( $post ),
                'type'  => get_post_type_object( $post->post_type )->labels->singular_name,
                'url'   => get_permalink( $post ),
            );
        }

        return $result;
    }

    /**
     * Detect SEO plugin
     *
     * @return array|false
     */
    public static function detect_seo_plugin() {
        if ( ! function_exists( 'is_plugin_active' ) ) {
            include_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        foreach ( self::$seo_plugins as $slug => $plugin ) {
            if ( is_plugin_active( $plugin['file'] ) ) {
                return array(
                    'slug' => $slug,
                    'name' => $plugin['name'],
                );
            }
        }

        return false;
    }

    /**
     * Check if NoIndexer plugin is active
     *
     * @return bool
     */
    public static function is_noindexer_active() {
        if ( ! function_exists( 'is_plugin_active' ) ) {
            include_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        return is_plugin_active( 'noindexer/noindexer.php' );
    }

    /**
     * Detect NoIndexer plugin for UI display
     *
     * @return array|false Plugin info array or false.
     */
    public static function detect_noindexer() {
        if ( self::is_noindexer_active() ) {
            return array(
                'slug' => 'noindexer',
                'name' => 'NoIndexer',
            );
        }

        return false;
    }

    /**
     * Check if post is noindex
     *
     * @param int $post_id Post ID.
     * @return bool
     */
    public static function is_post_noindex( $post_id ) {
        // NoIndexer plugin (AyudaWP) - check in parallel to any SEO plugin.
        // Use static method if available (handles bulk rules + exclusions).
        // Fall back to direct meta check when class is not loaded (e.g. admin/AJAX context).
        if ( class_exists( 'Noindexer_Frontend' ) ) {
            if ( Noindexer_Frontend::is_noindex( $post_id ) ) {
                return true;
            }
        } elseif ( self::is_noindexer_active() ) {
            if ( get_post_meta( $post_id, '_noindexer_noindex', true ) ) {
                return true;
            }
        }

        $seo = self::detect_seo_plugin();
        if ( ! $seo ) {
            return false;
        }

        $config = self::$seo_plugins[ $seo['slug'] ];
        $meta   = get_post_meta( $post_id, $config['meta_key'], true );

        if ( empty( $meta ) ) {
            return false;
        }

        if ( ! empty( $config['is_array'] ) ) {
            if ( ! is_array( $meta ) ) {
                // Decode without allowing object instantiation (guards against PHP object injection).
                $meta = is_serialized( $meta ) ? unserialize( $meta, array( 'allowed_classes' => false ) ) : $meta;
            }
            return is_array( $meta ) && in_array( $config['noindex'], $meta, true );
        }

        return $meta === $config['noindex'];
    }

    /**
     * Check URL pattern match
     *
     * @param string $url      URL.
     * @param array  $patterns Patterns.
     * @return bool
     */
    public static function matches_exclude_pattern( $url, $patterns ) {
        if ( empty( $patterns ) ) {
            return false;
        }

        $path = wp_parse_url( $url, PHP_URL_PATH ) ?: '/';

        foreach ( $patterns as $pattern ) {
            $pattern = trim( $pattern );
            if ( empty( $pattern ) ) {
                continue;
            }

            $regex = str_replace( array( '*', '?' ), array( '.*', '.' ), preg_quote( $pattern, '/' ) );

            if ( preg_match( '/^' . $regex . '$/i', $path ) || preg_match( '/^' . $regex . '$/i', $url ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get final post IDs
     *
     * @param array $settings Settings.
     * @return array
     */
    public static function get_final_post_ids( $settings ) {
        $post_ids = array();

        // From post types.
        if ( ! empty( $settings['post_types'] ) && is_array( $settings['post_types'] ) ) {
            foreach ( $settings['post_types'] as $post_type ) {
                $args = array(
                    'post_type'      => sanitize_key( $post_type ),
                    'post_status'    => 'publish',
                    'has_password'   => false,
                    'posts_per_page' => -1,
                    'fields'         => 'ids',
                );

                // Get taxonomies that actually belong to this post type.
                $valid_taxonomies = get_object_taxonomies( $post_type );

                // Taxonomy filters - only apply if taxonomy belongs to this post type.
                if ( ! empty( $settings['taxonomy_filters'][ $post_type ] ) ) {
                    $tax_query = array( 'relation' => 'AND' );

                    foreach ( $settings['taxonomy_filters'][ $post_type ] as $tax => $terms ) {
                        // Skip if this taxonomy doesn't belong to this post type.
                        if ( ! in_array( $tax, $valid_taxonomies, true ) ) {
                            continue;
                        }

                        if ( ! empty( $terms ) && is_array( $terms ) ) {
                            $tax_query[] = array(
                                'taxonomy' => sanitize_key( $tax ),
                                'field'    => 'term_id',
                                'terms'    => array_map( 'absint', $terms ),
                            );
                        }
                    }

                    if ( count( $tax_query ) > 1 ) {
                        $args['tax_query'] = $tax_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
                    }
                }

                $ids      = get_posts( $args );
                $post_ids = array_merge( $post_ids, $ids );
            }
        }

        // Manual includes.
        if ( ! empty( $settings['manual_includes'] ) && is_array( $settings['manual_includes'] ) ) {
            $post_ids = array_merge( $post_ids, array_map( 'absint', $settings['manual_includes'] ) );
        }

        $post_ids = array_unique( $post_ids );

        // Manual excludes.
        if ( ! empty( $settings['manual_excludes'] ) && is_array( $settings['manual_excludes'] ) ) {
            $post_ids = array_diff( $post_ids, array_map( 'absint', $settings['manual_excludes'] ) );
        }

        // Pattern excludes.
        $patterns = array();
        if ( ! empty( $settings['exclude_patterns'] ) ) {
            $patterns = array_filter( array_map( 'trim', explode( "\n", $settings['exclude_patterns'] ) ) );
        }

        // Filter.
        $filtered = array();
        foreach ( $post_ids as $id ) {
            $post = get_post( $id );
            if ( ! $post ) {
                continue;
            }

            // Status, password, and whatever the LMS and membership plugins on
            // this site have to say about the entry. These files are written to
            // the site root and served by the web server without WordPress ever
            // running, so anything that gets in here is public to everyone, for
            // as long as the file lives. A per-post "include in llms.txt" flag is
            // not consent to publish content the visitor cannot read.
            if ( ! VigIA_Content_Access::is_public( $post )
                || VigIA_Content_Access::is_gated_type( $post->post_type ) ) {
                continue;
            }

            if ( ! empty( $settings['exclude_noindex'] ) && self::is_post_noindex( $id ) ) {
                continue;
            }

            if ( self::matches_exclude_pattern( get_permalink( $id ), $patterns ) ) {
                continue;
            }

            $filtered[] = $id;
        }

        return $filtered;
    }

    /**
     * Generate llms.txt content
     *
     * @param array $settings Settings.
     * @param array $post_ids Post IDs.
     * @return string
     */
    private static function generate_llms_txt( $settings, $post_ids ) {
        $name = $settings['site_name'] ?: self::site_name();
        $desc = $settings['site_description'] ?: '';

        $content = '# ' . self::one_line( self::decode_entities( $name ) ) . "\n\n";

        // Collapsed to one line: the summary is a single blockquote, and a stored
        // description containing a line break (sanitize_textarea_field keeps them)
        // used to prefix only its first line with `>`, cutting the quote short and
        // spilling the rest into the body as loose text.
        $desc = self::one_line( self::decode_entities( $desc ) );
        if ( $desc ) {
            $content .= "> {$desc}\n\n";
        }

        // Group by type.
        $by_type = array();
        foreach ( $post_ids as $id ) {
            $post = get_post( $id );
            if ( ! $post ) {
                continue;
            }

            $type_obj = get_post_type_object( $post->post_type );
            $label    = $type_obj ? $type_obj->labels->name : ucfirst( $post->post_type );

            if ( ! isset( $by_type[ $label ] ) ) {
                $by_type[ $label ] = array();
            }
            $by_type[ $label ][] = $post;
        }

        foreach ( $by_type as $label => $posts ) {
            $content .= "## {$label}\n\n";

            foreach ( $posts as $post ) {
                $title   = self::one_line( self::decode_entities( get_the_title( $post ) ) );
                $url     = self::entry_url( $post );
                $excerpt = self::get_clean_excerpt( $post );

                // The posts page has no body of its own: WordPress shows the blog
                // loop there and never renders its content, so get_clean_excerpt()
                // comes back empty and the entry would be a bare link, the only
                // one in the file with neither summary nor `.md`. Say what it is
                // instead. Same page the Markdown module refuses to serve, see
                // class-markdown-endpoints.php:627.
                if ( '' === $excerpt && self::is_posts_page( $post ) ) {
                    $excerpt = __( 'Index of the blog posts published on this site.', 'vigia' );
                }

                $content .= "- [{$title}]({$url})";
                if ( $excerpt ) {
                    $content .= ": {$excerpt}";
                }
                $content .= "\n";
            }
            $content .= "\n";
        }

        if ( $settings['generate_full'] ) {
            // "Optional" is a section name the spec defines, the convention for
            // secondary links an agent may skip, and it goes last. Never
            // translated: a localised heading stops being the name the convention
            // refers to. llms-full.txt sits here rather than in a section of its
            // own because it is not part of the spec at all, and it is written as
            // a list item because the spec defines an H2 section as a list of
            // links, not as prose.
            $content .= "## Optional\n\n";
            $content .= '- [llms-full.txt](' . home_url( '/llms-full.txt' ) . "): Full text of every page listed above, in a single file.\n";
        }

        return $content;
    }

    /**
     * Collapse all whitespace, line breaks included, to single spaces.
     *
     * @param string $text Raw text.
     * @return string
     */
    private static function one_line( $text ) {
        return trim( (string) self::keep_replace( '/\s+/', ' ', (string) $text ) );
    }

    /**
     * Decode HTML entities in a piece of text, then strip tags again.
     *
     * Everything this class writes is plain text read by a model, so an entity
     * is not a character it resolves: `Bull&#038;Bear` arrives with the code
     * inside. Titles need this more than anything else, because `get_the_title()`
     * runs the `the_title` filter and `convert_chars()` there turns a plain `&`
     * into `&#038;` (`wp-includes/formatting.php`), which is how a title typed
     * with an ampersand ends up encoded in a file nobody renders as HTML.
     *
     * Stripping afterwards is not redundant: an entity-encoded `&lt;script&gt;`
     * survives a strip untouched, and decoding alone would put a real tag back
     * into the document. Twin of class-markdown-endpoints.php:1777, kept here so
     * the generator does not depend on a module that can be switched off.
     *
     * @param string $text Raw text.
     * @return string
     */
    private static function decode_entities( $text ) {
        return self::remove_tag_shapes( html_entity_decode( (string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
    }

    /**
     * Take out everything shaped like an HTML tag, leaving a lone `<` alone.
     *
     * Not wp_strip_all_tags(): strip_tags() drops everything from a `<` that
     * never finds its `>`, so a decoded `5<10` or `<5 minutes` swallows the rest
     * of the line without a word of warning, and the entity at least used to
     * survive as text.
     *
     * To a fixed point, and this is the part that bites: one pass can weld two
     * leftovers into a new tag. `<scr<b></b>ipt>` loses the `<b></b>` and becomes
     * a working `<script>`, and `<i<b></b>mg src=x on<b></b>error=1>` rebuilds a
     * live `<img onerror>` out of something strip_tags() emptied. The
     * quoted-attribute alternatives keep a `>` inside an attribute from closing
     * the match early. Measured on adversarial input of several MB (a million
     * unclosed `<`, 100.000 tags, an unterminated comment): under 4 ms, no
     * backtracking.
     *
     * Twin of VigIA_Markdown_Endpoints::remove_tag_shapes(), same name on
     * purpose. Both findings, and the reconstruction the first fix introduced,
     * come from the two cross-review rounds of 2.6.5.
     *
     * A tag-shaped construct with an unpaired quote (`<a href="javascript:alert(1)>click`)
     * never finds the closing `>` the attribute-aware alternatives look for, so the
     * loop above leaves the opening `<a` in place; measured with the AyudaWP
     * Visibility sibling's fuzz harness at 3.108 surviving tags per 5.000 adversarial
     * inputs without this net. Visibility's own fix (2.7.1): a final pass, after the
     * loop reaches its fixed point, for any `<` (or run of them, so trimming one from
     * `<<a` cannot weld the rest to the following letter) immediately before the four
     * characters that open an HTML tag. `5<10`, `<5 minutes` and `a < b` keep their
     * `<`, same as `x<y` already lost it to strip_tags().
     *
     * Public so vigia_get_site_name() / vigia_get_site_description() (vigia.php)
     * can run the decoded site name and tagline through the same net: `blogname`
     * and `blogdescription` come back from get_bloginfo() through the core
     * esc_html() sanitize_option() runs on them (used verbatim wherever else this
     * plugin decodes site strings), so a `<script>` typed into either, saved as
     * `&lt;script&gt;`, decodes back into a live tag with no HTML tags of its own
     * to be stripped by the loop above alone.
     *
     * @since 2.6.6 Public, and the final net.
     * @param string $text Text that may carry decoded markup.
     * @return string
     */
    public static function remove_tag_shapes( $text ) {
        $text = (string) $text;

        for ( $pass = 0; $pass < 10; $pass++ ) {
            $before = $text;
            $text   = preg_replace( '#<!--.*?-->#s', '', $text );
            $text   = null === $text ? null : preg_replace( '#</?[a-z](?:[^<>"\']|"[^"]*"|\'[^\']*\')*>#i', '', $text );

            // The one step that must not keep what it had when the engine gives
            // up (see keep_replace()): what it had may carry a live tag.
            if ( null === $text ) {
                return self::strip_when_filter_fails( $before );
            }

            if ( $text === $before ) {
                break;
            }
        }

        $clean = preg_replace( '#<+(?=[a-z/!?])#i', '', $text );

        return null === $clean ? self::strip_when_filter_fails( $text ) : $clean;
    }

    /**
     * What remove_tag_shapes() falls back to when its expression cannot run.
     *
     * The plain strip is the very thing that function avoids, because it drops
     * the text after a lone `<`. Here that loss is the lesser harm: the other
     * choice is to hand over text nobody filtered. Twin of the method of the
     * same name in VigIA_Markdown_Endpoints.
     *
     * @since 2.6.7
     * @param string $text Text the filter could not process.
     * @return string
     */
    private static function strip_when_filter_fails( $text ) {
        return wp_strip_all_tags( $text );
    }

    /**
     * preg_replace() that keeps the subject when the engine gives up.
     *
     * A PCRE call that runs out of backtracking or of stack returns null, and
     * every step here used to assign its result straight back: one failed step
     * and the entry went into llms-full.txt with an empty body (measured with
     * 1,500 KB inside a paragraph, a link or a list item), and the step that
     * takes the byte order mark off would have written an empty file. A step
     * that fails now leaves the text as it was. Twin of the method of the same
     * name in VigIA_Markdown_Endpoints.
     *
     * @since 2.6.7
     * @param string $pattern     Pattern.
     * @param string $replacement Replacement.
     * @param mixed  $subject     Subject.
     * @return string
     */
    private static function keep_replace( $pattern, $replacement, $subject ) {
        $subject = (string) $subject;
        $result  = preg_replace( $pattern, $replacement, $subject );

        return null === $result ? $subject : $result;
    }

    /**
     * preg_replace_callback() on the same terms as keep_replace().
     *
     * @since 2.6.7
     * @param string   $pattern  Pattern.
     * @param callable $callback Callback.
     * @param mixed    $subject  Subject.
     * @return string
     */
    private static function keep_replace_callback( $pattern, $callback, $subject ) {
        $subject = (string) $subject;
        $result  = preg_replace_callback( $pattern, $callback, $subject );

        return null === $result ? $subject : $result;
    }

    /**
     * The site name as the owner typed it.
     *
     * `get_bloginfo( 'name' )` returns it already escaped, because
     * `sanitize_option()` runs `esc_html()` over `blogname` before storing it.
     * A browser resolves that; a file of plain text does not, so the heading
     * would read `# Mus&eacute;e d&#039;Impressionnisme`. Core's own recipe, with
     * the second argument that is easy to miss: the default `ENT_NOQUOTES`
     * leaves `&#039;` and `&quot;` intact, which is the reported case.
     *
     * @return string
     */
    public static function site_name() {
        return vigia_get_site_name();
    }

    /**
     * The site tagline, decoded for the same reason as site_name().
     *
     * `blogdescription` goes through the same `esc_html()` in
     * `sanitize_option()`, so it comes back escaped too.
     *
     * @return string
     */
    public static function site_description() {
        return vigia_get_site_description();
    }

    /**
     * Is this the page assigned as the posts page in Settings > Reading?
     *
     * Same test as VigIA_Markdown_Endpoints::is_posts_page(), which refuses to
     * serve a `.md` for it (class-markdown-endpoints.php:627). It is an archive,
     * not a document: WordPress shows the blog loop there and never renders its
     * own content, which on most installs is empty.
     *
     * @param WP_Post $the_post Post object.
     * @return bool
     */
    private static function is_posts_page( $the_post ) {
        if ( 'page' !== get_option( 'show_on_front' ) ) {
            return false;
        }

        $posts_page_id = (int) get_option( 'page_for_posts' );

        return $posts_page_id > 0 && $posts_page_id === (int) $the_post->ID;
    }

    /**
     * Does this text already end in punctuation that joins the next block?
     *
     * Takes the block, never the line built so far: matching with `/u` over a
     * growing subject revalidates the whole string every time, which turns
     * blocks_to_line() quadratic. Measured on 20.000 blocks: 9.9 seconds against
     * the line, under 10 ms against the block. Found in the cross review of 2.6.5.
     *
     * @param string $text Text to test.
     * @return bool
     */
    private static function ends_in_punctuation( $text ) {
        $last = mb_substr( (string) $text, -1, 1, 'UTF-8' );

        return '' !== $last && 1 === preg_match( '/^[.!?:;,\x{2026}\x{00BB}\x{201D}\x{2019})\]"\']$/u', $last );
    }

    /**
     * Flatten HTML to one line of prose, keeping the block boundaries.
     *
     * `wp_strip_all_tags()` on its own welds the blocks together: a heading and
     * the paragraph under it become `Politica editorial de capitancapo
     * capitancapo es un proyecto`, two sentences with nothing between them. The
     * markup carried that boundary and the strip threw it away, so we turn each
     * closing block tag into the full stop it was standing in for, unless the
     * block already ends in punctuation of its own.
     *
     * A newline would not survive: these summaries are a single line in llms.txt
     * and in the `.md` frontmatter, so whatever separates two blocks has to be
     * something that reads correctly inside a sentence.
     *
     * @param string $html Raw or rendered HTML.
     * @return string
     */
    private static function blocks_to_line( $html ) {
        $html = (string) $html;

        // Every boundary the markup draws becomes a newline first, so the split
        // below sees the same thing whether the break was a closing tag or a
        // line break the author typed.
        $html = self::keep_replace( '#<(?:br|hr)\b[^>]*>#i', "\n", $html );
        $html = self::keep_replace(
            '#</(?:p|div|section|article|aside|header|footer|main|nav|h[1-6]|li|ul|ol|dl|dt|dd|blockquote|pre|figure|figcaption|table|thead|tbody|tfoot|tr|td|th|address|form|fieldset|details|summary)\s*>#i',
            "\n",
            (string) $html
        );

        $text = wp_strip_all_tags( (string) $html );

        // $previous carries the block just appended, so the punctuation test
        // reads one short string instead of the whole line built so far. Testing
        // $line is quadratic (the /u match revalidates the entire subject every
        // time): on 20.000 blocks it went from 9.9 seconds to under 10 ms.
        $line     = '';
        $previous = '';

        // ASCII line breaks only. Without the `u` modifier `\R` also takes the byte
        // 0x85 (NEL) for a line break, and that byte ends ą, х, م, ✅ or 😅 in UTF-8:
        // the character was cut in two and the summary was no longer valid UTF-8.
        // With `u`, one invalid byte in an old post would make the whole split
        // fail instead. This set is the one `\R` matches in 8-bit mode, without
        // 0x85. Twin of Native_AEO_Pack_Text::split_blocks() in Visibility.
        foreach ( preg_split( '/[\r\n\x0B\x0C]+/', $text ) as $block ) {
            $block = self::one_line( $block );
            if ( '' === $block ) {
                continue;
            }

            if ( '' === $line ) {
                $line     = $block;
                $previous = $block;
                continue;
            }

            // Sentence-ending punctuation, a closing quote or bracket, or a
            // comma: all of them already join the next block readably.
            $line    .= ( self::ends_in_punctuation( $previous ) ? ' ' : '. ' ) . $block;
            $previous = $block;
        }

        return $line;
    }

    /**
     * The URL to publish for an entry: its Markdown version when this site serves
     * one for it, otherwise the permalink.
     *
     * The spec expects the links in llms.txt to point at LLM-friendly content, and
     * that is exactly what the Markdown endpoints produce, so the index links to
     * them instead of sending an agent to a page of HTML chrome to strip.
     *
     * The test is per entry, never per module: the post type lists of the two
     * features are separate settings and need not agree, so a type listed in
     * llms.txt may have no Markdown at all, and linking a .md nobody serves would
     * turn the index into a list of 404s.
     *
     * When the Visibility sibling owns the Markdown endpoint our own module is
     * deferred and answers nothing, so the question goes to its API instead: its
     * lists are the ones that decide. `is_callable()` also covers a sibling older
     * than 2.3.0, where those methods are private, and we fall back to the
     * permalink rather than publishing a link nobody serves.
     *
     * @param WP_Post $the_post Post.
     * @return string
     */
    private static function entry_url( $the_post ) {
        // When the Visibility sibling owns the Markdown endpoint, its
        // linkable_url() decides: it applies its own lists, eligibility and the
        // round-trip check that keeps entries whose .md would 404 on their
        // permalink. is_callable() covers a sibling older than 2.3.0 (no such
        // method), where we fall back to the permalink.
        if ( class_exists( 'VigIA_Sibling_Visibility' ) && VigIA_Sibling_Visibility::should_defer( 'markdown' ) ) {
            if ( is_callable( array( 'Native_AEO_Pack_Frontend_Markdown', 'linkable_url' ) ) ) {
                $url = (string) Native_AEO_Pack_Frontend_Markdown::linkable_url( $the_post );
                if ( '' !== $url ) {
                    return $url;
                }
            }

            return get_permalink( $the_post );
        }

        // Our own endpoint. linkable_url() carries the whole contract (module
        // switches, eligibility, round trip); the class is loaded even with the
        // feature off, which is exactly why the checks live inside it.
        if ( class_exists( 'VigIA_Markdown_Endpoints' ) ) {
            $url = (string) VigIA_Markdown_Endpoints::linkable_url( $the_post );
            if ( '' !== $url ) {
                return $url;
            }
        }

        return get_permalink( $the_post );
    }

    /**
     * Generate llms-full.txt content
     *
     * @param array $settings Settings.
     * @param array $post_ids Post IDs.
     * @return string
     */
    private static function generate_llms_full_txt( $settings, $post_ids ) {
        $name = self::one_line( self::decode_entities( $settings['site_name'] ?: self::site_name() ) );
        $desc = $settings['site_description'] ?: '';

        $desc = self::one_line( self::decode_entities( $desc ) );

        $content = "# {$name} - Full Content\n\n";
        if ( $desc ) {
            $content .= "> {$desc}\n\n";
        }
        $content .= "---\n\n";

        foreach ( $post_ids as $id ) {
            $post = get_post( $id );
            if ( ! $post ) {
                continue;
            }

            $content .= '## ' . self::one_line( self::decode_entities( get_the_title( $post ) ) ) . "\n\n";
            $content .= "URL: " . get_permalink( $post ) . "\n\n";

            if ( 'excerpt' === $settings['full_mode'] ) {
                $content .= self::get_clean_excerpt( $post, 500 );
            } else {
                $content .= self::get_clean_content( $post );
            }

            $content .= "\n\n---\n\n";
        }

        return $content;
    }

    /**
     * Get clean excerpt
     *
     * Uses post excerpt if available, otherwise extracts from content
     * after processing shortcodes from page builders.
     *
     * @param WP_Post $the_post Post object.
     * @param int     $length   Length.
     * @return string
     */
    private static function get_clean_excerpt( $the_post, $length = 160 ) {
        if ( ! empty( $the_post->post_excerpt ) ) {
            $excerpt = $the_post->post_excerpt;
        } else {
            // With no hand-written excerpt the summary is the opening of the body,
            // and this one is read straight from the database: `the_content` never
            // runs here, so a membership plugin that gates by filtering it has no
            // say. Entries the visitor cannot read get no summary at all. A manual
            // excerpt above is different: the author wrote it to be shown.
            if ( ! VigIA_Content_Access::is_public( $the_post ) ) {
                return '';
            }

            // The cart, the checkout and My Account of a store show whoever visits
            // them their own session, and the summary below runs their shortcodes.
            // This file is built from admin-ajax, which WooCommerce counts as a
            // front-end request and loads the basket for
            // (`includes/class-woocommerce.php:709` and `:1008-1010` in 11.1.2): the
            // basket of whoever pressed the button would be the description of the
            // cart page in a file served to everybody. They stay listed, with their
            // title and their address, and are not rendered (2.6.7).
            if ( VigIA_Content_Access::is_visitor_page( $the_post ) ) {
                return '';
            }

            // Process shortcodes first for page builders.
            $content          = $the_post->post_content;
            $original_content = $content;

            // Save current global post and set up new one for shortcode context.
            // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
            global $post;
            $original_post   = $post;
            $GLOBALS['post'] = $the_post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
            setup_postdata( $the_post );

            // Execute shortcodes.
            $content = do_shortcode( $content );

            // Restore original post.
            if ( isset( $original_post ) ) {
                $GLOBALS['post'] = $original_post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
                setup_postdata( $original_post );
            } else {
                wp_reset_postdata();
            }

            // Check if ANY shortcodes remain unprocessed.
            $has_unprocessed_shortcodes = preg_match( '/\[[a-z][a-z0-9_-]*[\s\]]/i', $content );

            if ( $has_unprocessed_shortcodes ) {
                // Use fallback: extract text from shortcodes manually.
                $content = self::extract_text_from_shortcodes( $original_content );
            }

            // Remove remaining shortcodes, then flatten the markup keeping the
            // boundaries it drew: blocks_to_line() is what stops a heading from
            // being welded to the paragraph under it.
            $excerpt = strip_shortcodes( $content );
            $excerpt = self::blocks_to_line( $excerpt );

            // Final cleanup: remove any shortcode-like patterns that might remain.
            $excerpt = self::keep_replace( '/\[[a-z][a-z0-9_-]*[^\]]*\]/is', '', $excerpt );
            $excerpt = self::keep_replace( '/\[\/[a-z][a-z0-9_-]*\]/is', '', $excerpt );
        }

        // A hand-written excerpt can carry markup too, and it reaches the same
        // single line, so it goes through the same flattening.
        $excerpt = self::one_line( self::decode_entities( self::blocks_to_line( $excerpt ) ) );

        // Multibyte-aware: strlen()/substr() count bytes, and cutting a UTF-8
        // sequence in half writes an invalid byte into a file a model parses.
        // WordPress polyfills both functions when mbstring is missing
        // (wp-includes/compat.php).
        if ( mb_strlen( $excerpt, 'UTF-8' ) > $length ) {
            $excerpt = mb_substr( $excerpt, 0, $length, 'UTF-8' );

            // Back off to the last whole word, unless there is none to back off
            // to: mb_strrpos() returns false there and cutting at 0 would leave
            // nothing but the ellipsis.
            $last_space = mb_strrpos( $excerpt, ' ', 0, 'UTF-8' );
            if ( false !== $last_space && $last_space > 0 ) {
                $excerpt = mb_substr( $excerpt, 0, $last_space, 'UTF-8' );
            }

            $excerpt = rtrim( $excerpt ) . '...';
        }

        return $excerpt;
    }

    /**
     * Extract text from unprocessed page builder shortcodes
     *
     * When page builder shortcodes cannot be rendered (e.g., running in admin context),
     * this method extracts the text content from within the shortcode tags.
     * Supports Divi, Elementor, WPBakery, Beaver Builder, Avada/Fusion, and other common builders.
     *
     * Uses a multi-pass approach:
     * 1. First, extract content from known "text content" shortcodes
     * 2. Then, remove all structural/container shortcodes (keep nested content)
     * 3. Finally, clean up any remaining shortcode artifacts
     *
     * @param string $content Content with unprocessed shortcodes.
     * @return string Extracted text content.
     */
    private static function extract_text_from_shortcodes( $content ) {
        // =====================================================================
        // PASS 0: Pre-process - Handle complex Divi attributes.
        // Divi uses JSON-like attributes that can break regex parsing.
        // Remove these problematic attributes first.
        // =====================================================================

        // Remove global_colors_info and similar JSON attributes that break parsing.
        $content = self::keep_replace( '/\s+global_colors_info="[^"]*"/i', '', $content );
        $content = self::keep_replace( '/\s+_builder_version="[^"]*"/i', '', $content );
        $content = self::keep_replace( '/\s+custom_css_[a-z_]+="[^"]*"/i', '', $content );
        $content = self::keep_replace( '/\s+hover_enabled="[^"]*"/i', '', $content );
        $content = self::keep_replace( '/\s+sticky_enabled="[^"]*"/i', '', $content );

        // =====================================================================
        // PASS 0.5: Remove shortcodes from common plugins that don't provide useful text.
        // These are functional shortcodes (forms, tables, galleries, etc.) that
        // don't contribute meaningful content to llms.txt.
        // =====================================================================

        // Contact forms.
        $content = self::keep_replace( '/\[contact-form-7[^\]]*\]/is', '', $content );
        $content = self::keep_replace( '/\[wpforms[^\]]*\]/is', '', $content );
        $content = self::keep_replace( '/\[gravityform[^\]]*\]/is', '', $content );
        $content = self::keep_replace( '/\[formidable[^\]]*\]/is', '', $content );
        $content = self::keep_replace( '/\[ninja_form[^\]]*\]/is', '', $content );
        $content = self::keep_replace( '/\[fluentform[^\]]*\]/is', '', $content );

        // Tables.
        $content = self::keep_replace( '/\[tableon[^\]]*\]/is', '', $content );
        $content = self::keep_replace( '/\[posts_table[^\]]*\]/is', '', $content );
        $content = self::keep_replace( '/\[table[^\]]*\].*?\[\/table\]/is', '', $content );
        $content = self::keep_replace( '/\[tablepress[^\]]*\]/is', '', $content );
        $content = self::keep_replace( '/\[supsystic-tables[^\]]*\]/is', '', $content );
        $content = self::keep_replace( '/\[wpdatatable[^\]]*\]/is', '', $content );

        // Galleries and media.
        $content = self::keep_replace( '/\[gallery[^\]]*\]/is', '', $content );
        $content = self::keep_replace( '/\[envira-gallery[^\]]*\]/is', '', $content );
        $content = self::keep_replace( '/\[ngg[^\]]*\]/is', '', $content );
        $content = self::keep_replace( '/\[foogallery[^\]]*\]/is', '', $content );
        $content = self::keep_replace( '/\[video[^\]]*\].*?\[\/video\]/is', '', $content );
        $content = self::keep_replace( '/\[audio[^\]]*\].*?\[\/audio\]/is', '', $content );
        $content = self::keep_replace( '/\[playlist[^\]]*\]/is', '', $content );

        // Sliders and carousels.
        $content = self::keep_replace( '/\[rev_slider[^\]]*\]/is', '', $content );
        $content = self::keep_replace( '/\[smartslider3[^\]]*\]/is', '', $content );
        $content = self::keep_replace( '/\[metaslider[^\]]*\]/is', '', $content );
        $content = self::keep_replace( '/\[soliloquy[^\]]*\]/is', '', $content );

        // Maps.
        $content = self::keep_replace( '/\[wpgmza[^\]]*\]/is', '', $content );
        $content = self::keep_replace( '/\[google-map[^\]]*\]/is', '', $content );
        $content = self::keep_replace( '/\[maps-marker[^\]]*\]/is', '', $content );

        // Social and embeds.
        $content = self::keep_replace( '/\[embed[^\]]*\].*?\[\/embed\]/is', '', $content );
        $content = self::keep_replace( '/\[instagram-feed[^\]]*\]/is', '', $content );
        $content = self::keep_replace( '/\[twitter-feed[^\]]*\]/is', '', $content );
        $content = self::keep_replace( '/\[facebook-feed[^\]]*\]/is', '', $content );
        $content = self::keep_replace( '/\[youtube[^\]]*\]/is', '', $content );

        // WooCommerce (functional shortcodes, not content).
        $content = self::keep_replace( '/\[product[^\]]*\]/is', '', $content );
        $content = self::keep_replace( '/\[products[^\]]*\]/is', '', $content );
        $content = self::keep_replace( '/\[add_to_cart[^\]]*\]/is', '', $content );
        $content = self::keep_replace( '/\[woocommerce_[^\]]*\]/is', '', $content );

        // Other common plugins.
        $content = self::keep_replace( '/\[vc_[^\]]*\]/is', '', $content );
        $content = self::keep_replace( '/\[caption[^\]]*\].*?\[\/caption\]/is', '$1', $content );
        $content = self::keep_replace( '/\[su_[^\]]*\].*?\[\/su_[^\]]*\]/is', '', $content );
        $content = self::keep_replace( '/\[su_[^\]]*\]/is', '', $content );

        // Pattern for matching shortcode attributes (now simplified after cleanup).
        // Matches: attribute="value" or attribute='value' or just attribute.
        $attr_pattern = '[^\]]*';

        // =====================================================================
        // PASS 1: Extract content from known TEXT CONTAINER shortcodes.
        // These are shortcodes that typically contain actual visible text content.
        // Process these first to preserve their text before removing containers.
        // =====================================================================

        // Divi Builder: [et_pb_text]content[/et_pb_text].
        $content = self::keep_replace(
            '/\[et_pb_text' . $attr_pattern . '\](.*?)\[\/et_pb_text\]/is',
            "\n$1\n",
            $content
        );

        // Divi Builder: [et_pb_code]content[/et_pb_code] - may contain HTML/text.
        $content = self::keep_replace(
            '/\[et_pb_code' . $attr_pattern . '\](.*?)\[\/et_pb_code\]/is',
            "\n$1\n",
            $content
        );

        // Divi Builder: [et_pb_blurb] - extracts title and content.
        $content = self::keep_replace(
            '/\[et_pb_blurb' . $attr_pattern . '\](.*?)\[\/et_pb_blurb\]/is',
            "\n$1\n",
            $content
        );

        // Divi Builder: [et_pb_accordion_item] - FAQ items.
        $content = self::keep_replace(
            '/\[et_pb_accordion_item' . $attr_pattern . '\](.*?)\[\/et_pb_accordion_item\]/is',
            "\n$1\n",
            $content
        );

        // Divi Builder: [et_pb_tab] - Tab content.
        $content = self::keep_replace(
            '/\[et_pb_tab' . $attr_pattern . '\](.*?)\[\/et_pb_tab\]/is',
            "\n$1\n",
            $content
        );

        // Divi Builder: [et_pb_toggle] - Toggle content.
        $content = self::keep_replace(
            '/\[et_pb_toggle' . $attr_pattern . '\](.*?)\[\/et_pb_toggle\]/is',
            "\n$1\n",
            $content
        );

        // Divi Builder: [et_pb_slide] - Slider content.
        $content = self::keep_replace(
            '/\[et_pb_slide' . $attr_pattern . '\](.*?)\[\/et_pb_slide\]/is',
            "\n$1\n",
            $content
        );

        // Divi Builder: [et_pb_cta] - Call to action (has heading/button_text in attrs).
        $content = self::keep_replace(
            '/\[et_pb_cta' . $attr_pattern . '\](.*?)\[\/et_pb_cta\]/is',
            "\n$1\n",
            $content
        );

        // WPBakery: [vc_column_text]content[/vc_column_text].
        $content = self::keep_replace(
            '/\[vc_column_text' . $attr_pattern . '\](.*?)\[\/vc_column_text\]/is',
            "\n$1\n",
            $content
        );

        // WPBakery: [vc_raw_html]content[/vc_raw_html].
        $content = self::keep_replace(
            '/\[vc_raw_html' . $attr_pattern . '\](.*?)\[\/vc_raw_html\]/is',
            "\n$1\n",
            $content
        );

        // Avada/Fusion: [fusion_text]content[/fusion_text].
        $content = self::keep_replace(
            '/\[fusion_text' . $attr_pattern . '\](.*?)\[\/fusion_text\]/is',
            "\n$1\n",
            $content
        );

        // Avada/Fusion: [fusion_code]content[/fusion_code].
        $content = self::keep_replace(
            '/\[fusion_code' . $attr_pattern . '\](.*?)\[\/fusion_code\]/is',
            "\n$1\n",
            $content
        );

        // Themify: [themify_text]content[/themify_text].
        $content = self::keep_replace(
            '/\[themify_text' . $attr_pattern . '\](.*?)\[\/themify_text\]/is',
            "\n$1\n",
            $content
        );

        // Generic text containers used by various builders.
        $content = self::keep_replace(
            '/\[(text|content|column_text|raw_content)' . $attr_pattern . '\](.*?)\[\/\1\]/is',
            "\n$2\n",
            $content
        );

        // =====================================================================
        // PASS 2: Remove STRUCTURAL/CONTAINER shortcodes (keep their content).
        // These are layout shortcodes that wrap other shortcodes or content.
        // We remove the tags but keep what's between them.
        // =====================================================================

        // Divi Builder structural shortcodes (et_pb_*).
        // Remove opening tags with any attributes.
        $content = self::keep_replace(
            '/\[et_pb_[a-z0-9_]+' . $attr_pattern . '\]/is',
            '',
            $content
        );
        // Remove closing tags.
        $content = self::keep_replace(
            '/\[\/et_pb_[a-z0-9_]+\]/is',
            '',
            $content
        );

        // WPBakery/Visual Composer structural shortcodes (vc_*).
        $content = self::keep_replace(
            '/\[vc_[a-z0-9_]+' . $attr_pattern . '\]/is',
            '',
            $content
        );
        $content = self::keep_replace(
            '/\[\/vc_[a-z0-9_]+\]/is',
            '',
            $content
        );

        // Avada/Fusion Builder structural shortcodes (fusion_*).
        $content = self::keep_replace(
            '/\[fusion_[a-z0-9_]+' . $attr_pattern . '\]/is',
            '',
            $content
        );
        $content = self::keep_replace(
            '/\[\/fusion_[a-z0-9_]+\]/is',
            '',
            $content
        );

        // Themify Builder shortcodes.
        $content = self::keep_replace(
            '/\[themify_[a-z0-9_]+' . $attr_pattern . '\]/is',
            '',
            $content
        );
        $content = self::keep_replace(
            '/\[\/themify_[a-z0-9_]+\]/is',
            '',
            $content
        );

        // Beaver Builder shortcodes (fl_*).
        $content = self::keep_replace(
            '/\[fl_[a-z0-9_]+' . $attr_pattern . '\]/is',
            '',
            $content
        );
        $content = self::keep_replace(
            '/\[\/fl_[a-z0-9_]+\]/is',
            '',
            $content
        );

        // Elementor shortcodes and template references.
        $content = self::keep_replace(
            '/\[elementor[a-z0-9_-]*' . $attr_pattern . '\]/is',
            '',
            $content
        );
        $content = self::keep_replace(
            '/\[\/elementor[a-z0-9_-]*\]/is',
            '',
            $content
        );

        // Oxygen Builder.
        $content = self::keep_replace(
            '/\[oxygen[a-z0-9_-]*' . $attr_pattern . '\]/is',
            '',
            $content
        );
        $content = self::keep_replace(
            '/\[\/oxygen[a-z0-9_-]*\]/is',
            '',
            $content
        );

        // Brizy Builder.
        $content = self::keep_replace(
            '/\[brizy[a-z0-9_-]*' . $attr_pattern . '\]/is',
            '',
            $content
        );
        $content = self::keep_replace(
            '/\[\/brizy[a-z0-9_-]*\]/is',
            '',
            $content
        );

        // =====================================================================
        // PASS 3: Clean up any remaining shortcode artifacts.
        // =====================================================================

        // Remove any leftover shortcodes that look like page builder shortcodes.
        // Pattern matches [anything_with_underscores ...] or [/anything_with_underscores].
        $content = self::keep_replace(
            '/\[\/?[a-z]+_[a-z0-9_]+' . $attr_pattern . '\]/is',
            '',
            $content
        );

        // =====================================================================
        // PASS 4: Aggressive fallback - remove ANY remaining shortcode-like patterns.
        // This catches edge cases where complex attributes broke earlier patterns.
        // =====================================================================

        // Remove any remaining opening shortcode tags with attributes.
        // Pattern includes letters, numbers, underscores, and hyphens in shortcode names.
        $content = self::keep_replace( '/\[[a-z_][a-z0-9_-]*\s+[^\]]+\]/is', '', $content );

        // Remove any remaining self-closing or simple shortcodes (with hyphens support).
        $content = self::keep_replace( '/\[\/?[a-z_][a-z0-9_-]*\]/is', '', $content );

        // Final nuclear option: remove ANYTHING that looks like a shortcode.
        // Matches [word...] or [word ...] patterns that might have been missed.
        $content = self::keep_replace( '/\[[a-z][a-z0-9_-]*[^\]]*\]/is', '', $content );

        // Also remove closing tags that might be orphaned.
        $content = self::keep_replace( '/\[\/[a-z][a-z0-9_-]*\]/is', '', $content );

        // Clean up excessive whitespace from removed shortcodes.
        $content = self::keep_replace( '/\n{3,}/', "\n\n", $content );
        $content = self::keep_replace( '/[ \t]+/', ' ', $content );

        return trim( $content );
    }

    /**
     * Get clean content
     *
     * Processes post content, rendering shortcodes from page builders
     * (Divi, Elementor, WPBakery, etc.) and converting HTML to markdown-like text.
     *
     * @param WP_Post $the_post Post object.
     * @return string
     */
    private static function get_clean_content( $the_post ) {
        // Not rendered, for the same reason as in get_clean_excerpt(): what the
        // cart, the checkout and My Account of a store paint belongs to the
        // session of the request that builds this file (2.6.7).
        if ( VigIA_Content_Access::is_visitor_page( $the_post ) ) {
            return '';
        }

        $content = $the_post->post_content;

        // Save current global post and set up new one for shortcode context. This
        // is also what lets the membership plugins that gate by filtering
        // `the_content` recognise which entry they are being asked about: without
        // it they see no post, conclude there is nothing to protect and hand over
        // the whole body.
        // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
        global $post;
        $original_post   = $post;
        $GLOBALS['post'] = $the_post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
        setup_postdata( $the_post );

        // First, execute all shortcodes explicitly.
        // This is crucial for page builders like Divi, Elementor, WPBakery, etc.
        $content = do_shortcode( $content );

        // Then apply the_content filters for any remaining processing.
        // Use a flag to prevent infinite loops if the_content calls do_shortcode again.
        remove_filter( 'the_content', 'do_shortcode', 11 );
        $content = apply_filters( 'the_content', $content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
        add_filter( 'the_content', 'do_shortcode', 11 );

        // Restore original post.
        if ( isset( $original_post ) ) {
            $GLOBALS['post'] = $original_post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
            setup_postdata( $original_post );
        } else {
            wp_reset_postdata();
        }

        // Check if ANY shortcodes remain unprocessed (page builders, plugins, etc.).
        // This happens when running in admin/AJAX context where plugins don't register shortcodes.
        $has_unprocessed_shortcodes = preg_match( '/\[[a-z][a-z0-9_-]*[\s\]]/i', $content );

        if ( $has_unprocessed_shortcodes ) {
            // Use fallback: extract text from what the filters returned, not from
            // the raw body. A membership plugin that replaced the body leaves no
            // shortcodes for this branch to catch, but one that left a teaser
            // does, and reading the raw body there would hand over the very text
            // it just withheld. With no filters at all the two are the same string.
            $content = self::extract_text_from_shortcodes( $content );
        }

        // ALWAYS run strip_shortcodes as final safety net.
        $content = strip_shortcodes( $content );

        // Shield a code sample's own text before wp_strip_all_tags() below
        // removes the <pre>/<code> tags around it. WordPress stores what a
        // code block displays as entities (`&lt;?php`), so it already survived
        // strip_all_tags() as text; decode_entities() further down would then
        // decode it back into `<?php`, and the tag-shape net added in 2.6.6
        // matches `<!` and `<?` on top of the letters it already matched,
        // taking the leading `<` off a PHP opening tag, an HTML doctype or an
        // HTML comment used as a code sample. A placeholder here, restored
        // verbatim after decode_entities(), keeps the sample intact: it is the
        // subject of the page, not markup, same reasoning as the fenced code
        // and inline spans VigIA_Markdown_Endpoints::html_to_markdown()
        // already protects from remove_tag_shapes() the same way.
        //
        // A <pre> comes back as a fenced block on lines of its own (2.6.7). It
        // used to come back as bare text wherever its placeholder had landed, so a
        // code sample ran straight on from the sentence before it and two samples
        // in a row came out welded together (`total( $i ); }grep -rn ...`), with
        // nothing to tell a model where the code started or stopped. Inline <code>
        // stays as the text it was.
        //
        // The placeholder carries a value drawn for this call (2.6.7): with a
        // fixed one, an entry whose text read `VIGIALLMSCODE0END` got its first
        // code sample put there instead.
        try {
            $token = 'VIGIALLMSCODE' . bin2hex( random_bytes( 8 ) ) . 'X';
        } catch ( \Exception $e ) {
            $token = 'VIGIALLMSCODE' . substr( md5( uniqid( (string) wp_rand(), true ) ), 0, 16 ) . 'X';
        }

        $code_blocks = array();
        $content     = self::keep_replace_callback(
            '#<(pre|code)\b([^>]*)>(.*?)</\1>#is',
            function ( $matches ) use ( &$code_blocks, $token ) {
                // A <pre><code>…</code></pre> pair (the block editor's own markup)
                // matches on the outer <pre>, with the inner <code> real tags
                // caught inside $matches[3]: strip those before decoding, or
                // they would survive as live tags with no strip_all_tags() pass
                // left to reach them.
                $inner = html_entity_decode( wp_strip_all_tags( $matches[3] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );

                if ( 'pre' !== strtolower( $matches[1] ) ) {
                    $code_blocks[] = $inner;
                    return $token . ( count( $code_blocks ) - 1 ) . 'END';
                }

                // The language, when the <pre> or the <code> right inside it
                // declares one the way the block editor and the highlighters do.
                $language = '';
                $opening  = $matches[2] . ' ' . ( preg_match( '#^\s*<code\b([^>]*)>#i', $matches[3], $code_tag ) ? $code_tag[1] : '' );
                if ( preg_match( '/language-([a-z0-9_+#-]+)/i', $opening, $found ) ) {
                    $language = strtolower( $found[1] );
                }

                // A fence longer than any run of backticks inside the sample.
                $fence = '```';
                if ( preg_match_all( '/`{3,}/', $inner, $runs ) ) {
                    $fence = str_repeat( '`', max( array_map( 'strlen', $runs[0] ) ) + 1 );
                }

                $code_blocks[] = $fence . $language . "\n" . $inner . "\n" . $fence;
                return "\n\n" . $token . ( count( $code_blocks ) - 1 ) . "END\n\n";
            },
            $content
        );
        // A replace that fails keeps the body as it was (see keep_replace()): its
        // code then stays as the markup it was, which the passes below flatten.

        // Remove common page builder artifacts and empty divs/sections.
        $content = self::keep_replace( '/<(div|section|article|aside|header|footer|nav|main)[^>]*>\s*<\/\1>/is', '', $content );

        // The counter of Elementor is printed at the number it starts from and
        // counts up to the one in `data-to-value` once it is on screen. Twin of
        // VigIA_Markdown_Endpoints::html_to_markdown().
        $content = self::keep_replace( '#(<span\b[^>]*\belementor-counter-number\b[^>]*\bdata-to-value="([^"]*)"[^>]*>)[^<]*(</span>)#i', '$1$2$3', $content );

        // HTML to markdown-like. A heading and a list item on one line (2.6.7): a
        // page builder writes their text inside nested elements, each on its own
        // line, and the `###` or the `-` came out alone, with the text lines below.
        // One holding a code sample is left alone: the sample needs its lines.
        $one_line = static function ( $text ) use ( $token ) {
            return false !== strpos( $text, $token ) ? $text : trim( self::keep_replace( '/\s+/', ' ', $text ) );
        };
        // A line break is a line break (2.8.3). The tag was only taken out, so the
        // break survived when the markup happened to carry a newline after it, as
        // wpautop() writes it, and `Calle 1<br>28001 Madrid` came out as
        // `Calle 128001 Madrid`. Before the two passes below, which put the text
        // of an item or a heading back on one line.
        $content = self::keep_replace( '#<br\b[^>]*>[ \t]*\n?#i', "\n", $content );

        // List items before headings: a heading inside an item (the title of a
        // product in a shop loop) is text of that item, not a heading of the page.
        // And with nothing between one item and the next: the line break a page
        // builder leaves there put a blank line between every two items.
        $content = self::keep_replace( '#</li>\s+<li\b#i', '</li><li', $content );
        $content  = self::keep_replace_callback(
            '/<li[^>]*>(.*?)<\/li>/is',
            static function ( $matches ) use ( $one_line ) {
                return '- ' . $one_line( self::keep_replace( '#</?h[1-6]\b[^>]*>#i', ' ', $matches[1] ) ) . "\n";
            },
            $content
        );
        $content  = self::keep_replace_callback(
            '/<h([1-6])\b[^>]*>(.*?)<\/h\1>/is',
            static function ( $matches ) use ( $one_line ) {
                $text = $one_line( $matches[2] );

                // On a line of its own (2.8.3): markup written on one line, with
                // no break between a label and the heading after it, gave
                // `Label ### Heading`, which is not a heading for anyone.
                return '' === trim( wp_strip_all_tags( $text ) ) ? '' : "\n\n" . str_repeat( '#', min( 4, (int) $matches[1] ) ) . ' ' . $text . "\n\n";
            },
            $content
        );
        $content  = self::keep_replace( '/<p[^>]*>(.*?)<\/p>/is', "$1\n\n", $content );
        $content  = self::keep_replace( '/<\/?[ou]l[^>]*>/is', "\n", $content );
        $content  = self::keep_replace( '/<a[^>]*>(.*?)<\/a>/is', '$1', $content );
        // The tag name whole (2.8.3). `<b[^>]*>` also read `<br>` as the start of
        // a bold run and `<i[^>]*>` read `<img>` as the start of an italic one, up
        // to wherever the next one closed: `Line one**` and, two lines down, `bold**`.
        $content  = self::keep_replace( '/<(strong|b)\b[^>]*>(.*?)<\/\1>/is', '**$2**', $content );
        $content  = self::keep_replace( '/<(em|i)\b[^>]*>(.*?)<\/\1>/is', '*$2*', $content );
        $content  = wp_strip_all_tags( $content );

        // Spaces first, then the lines. The other way round (as it was until
        // 2.6.7), a line that held only tabs became a line holding one space,
        // which is not an empty line: the content of a page builder, all nested
        // wrappers, came out with more of those than lines of text.
        $content = self::keep_replace( '/[ \t]+/', ' ', $content );
        $content = self::keep_replace( '/ ?\n ?/', "\n", $content );
        $content = self::keep_replace( '/\n{3,}/', "\n\n", $content );

        // Final cleanup: remove any shortcode-like patterns that might remain after all processing.
        $content = self::keep_replace( '/\[[a-z][a-z0-9_-]*[^\]]*\]/is', '', $content );
        $content = self::keep_replace( '/\[\/[a-z][a-z0-9_-]*\]/is', '', $content );

        // Entities last. The body carries `&amp;` and `&#038;` that a model reads
        // literally, and decode_entities() strips again afterwards so decoding
        // cannot put a real tag back into a document already stripped.
        $content = self::decode_entities( $content );

        // Restore the protected code samples verbatim, already decoded, with no
        // pass through remove_tag_shapes(): a code sample is the subject of the
        // page in a plain-text file nothing renders as HTML, not markup to be
        // cleaned, same as a fenced block in the per-post .md document.
        if ( ! empty( $code_blocks ) ) {
            $content = self::keep_replace_callback(
                '/' . $token . '(\d+)END/',
                function ( $matches ) use ( $code_blocks ) {
                    $index = (int) $matches[1];
                    return isset( $code_blocks[ $index ] ) ? $code_blocks[ $index ] : '';
                },
                $content
            );
        }

        return trim( $content );
    }

    /**
     * Write one of the two files, as plain UTF-8 with no byte order mark, where
     * this site serves it from, and leave no second copy of it anywhere else.
     *
     * @since 2.7.0 The `$mode` parameter. Before, always at the site root.
     *
     * @param string $filename Filename, one of FILES.
     * @param string $content  Content.
     * @param string $mode     'file' for the site root, 'virtual' for this site's
     *                         uploads folder. See delivery_mode().
     * @return bool|WP_Error
     */
    private static function write_file( $filename, $content, $mode = 'file' ) {
        global $wp_filesystem;

        if ( ! in_array( $filename, self::FILES, true ) ) {
            return new WP_Error( 'invalid_file', __( 'Invalid file', 'vigia' ) );
        }

        $at_root = ( 'virtual' !== $mode );

        // A file at ABSPATH is one for a whole network: the web server answers it
        // at every domain that shares the root. Only the main site writes there,
        // so a subsite never overwrites what every other site in the network
        // serves. delivery_mode() never asks for it from a subsite; this is the
        // guard at the point of writing, which also covers cron and the update
        // routine, where there is no user to check. See
        // VigIA_Robots_Manager::owns_root_files().
        if ( $at_root && is_multisite() && ! is_main_site() ) {
            return new WP_Error(
                'network_root_file',
                __( 'Files at the site root belong to the network root and can only be managed from the main site.', 'vigia' )
            );
        }

        if ( ! function_exists( 'WP_Filesystem' ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }

        if ( ! WP_Filesystem() ) {
            return new WP_Error( 'filesystem_error', __( 'Could not initialize WordPress filesystem.', 'vigia' ) );
        }

        if ( $at_root ) {
            $path = ABSPATH . $filename;
        } else {
            $path = self::stored_path( $filename );

            if ( '' === $path || ! wp_mkdir_p( dirname( $path ) ) ) {
                return new WP_Error( 'dir_not_writable', __( 'Cannot write to the uploads folder.', 'vigia' ) );
            }
        }

        if ( $wp_filesystem->exists( $path ) && ! $wp_filesystem->is_writable( $path ) ) {
            /* translators: %s: filename (e.g., llms.txt or llms-full.txt) */
            return new WP_Error( 'file_not_writable', sprintf( __( 'Cannot write to %s.', 'vigia' ), $filename ) );
        }

        if ( ! $wp_filesystem->exists( $path ) && ! $wp_filesystem->is_writable( dirname( $path ) ) ) {
            return $at_root
                ? new WP_Error( 'dir_not_writable', __( 'Cannot write to the site root. Choose "Served by WordPress" under Delivery to keep the files in the uploads folder instead.', 'vigia' ) )
                : new WP_Error( 'dir_not_writable', __( 'Cannot write to the uploads folder.', 'vigia' ) );
        }

        // No byte order mark. These files are read by agents and parsers, not by
        // browsers or text editors, and UTF-8 needs no mark to be recognised: the
        // three bytes are content, so the first heading stops being `# ` at
        // position zero and a strict Markdown parser reads it as a paragraph. We
        // used to prepend one on purpose; 2.6.5 stops, and strips one arriving in
        // the content so a title pasted from a BOM'd editor cannot put it back.
        $content = (string) self::keep_replace( '/^\xEF\xBB\xBF/', '', (string) $content );

        if ( ! $wp_filesystem->put_contents( $path, $content, FS_CHMOD_FILE ) ) {
            /* translators: %s: filename (e.g., llms.txt or llms-full.txt) */
            return new WP_Error( 'write_failed', sprintf( __( 'Failed to write %s.', 'vigia' ), $filename ) );
        }

        // One copy, where this site now serves it from. A physical file left at
        // the root would go on answering in place of the copy just written to the
        // uploads folder (and, in a network, at every other domain as well), and
        // a copy left in the uploads folder would be a second, stale document at
        // a public address. delete_file() keeps its own rule about the root.
        self::delete_file( $filename, $at_root ? 'stored' : 'root' );

        return true;
    }

    /**
     * Delete files
     *
     * @return bool
     */
    public static function delete_files() {
        return self::delete_file( 'llms.txt' ) && self::delete_file( 'llms-full.txt' );
    }

    /**
     * Delete this site's copies of a file.
     *
     * @since 2.7.0 The `$only` parameter, and the copy in the uploads folder.
     *
     * @param string $filename Filename, one of FILES.
     * @param string $only     'root' or 'stored' to remove just that copy. Both by
     *                         default.
     * @return bool Whether none of the copies asked about is left.
     */
    public static function delete_file( $filename, $only = '' ) {
        if ( ! in_array( $filename, self::FILES, true ) ) {
            return false;
        }

        $paths = array();

        // The copy in this site's uploads folder is its own in any install.
        $stored = self::stored_path( $filename );
        if ( 'root' !== $only && '' !== $stored ) {
            $paths[] = $stored;
        }

        // The one at ABSPATH is shared by a whole network. Only the main site
        // removes it, so a subsite never deletes what is not its own.
        if ( 'stored' !== $only && ( ! is_multisite() || is_main_site() ) ) {
            $paths[] = ABSPATH . $filename;
        }

        $gone = true;
        foreach ( $paths as $path ) {
            if ( ! file_exists( $path ) ) {
                continue;
            }

            // Deleting takes permission over the folder, and the root of a site
            // that asks to be served by WordPress is often the one without it.
            if ( ! wp_is_writable( dirname( $path ) ) ) {
                $gone = false;
                continue;
            }

            // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- wp_delete_file() returns void, and the caller needs to know whether the file is gone. Path is one of two literals from the allowlist above, at ABSPATH or in this site's uploads folder.
            if ( ! unlink( $path ) ) {
                $gone = false;
            }
        }

        return $gone;
    }

    /**
     * Is VigIA ceding llms.txt to the Visibility sibling?
     *
     * @return bool
     */
    private static function is_ceded_to_visibility() {
        return class_exists( 'VigIA_Sibling_Visibility' )
            && VigIA_Sibling_Visibility::should_defer( 'llms' );
    }

    /**
     * Remove VigIA's own physical llms.txt / llms-full.txt when ceding to the
     * Visibility sibling, so a leftover file at the site root does not shadow
     * Visibility's virtual output (a physical file is served by the webserver
     * before WordPress runs).
     *
     * Safe by design — only removes a file when ALL hold:
     *   - VigIA has generated at least once (`last_generated` set), so we never
     *     touch a hand-made or foreign file we never created;
     *   - the root llms.txt is NOT Visibility's (its header carries the
     *     "# Generated by Visibility" marker). If Visibility is in physical mode it
     *     owns that file, and deleting it would start the very regeneration war we
     *     are avoiding.
     *
     * Idempotent: once cleaned it zeroes `last_generated`, so subsequent admin
     * loads short-circuit without touching the disk again.
     */
    public static function cleanup_for_cession() {
        $settings = self::get_settings();

        if ( empty( $settings['last_generated'] ) ) {
            return; // We never generated; nothing of ours to remove.
        }

        // The copies in this site's uploads folder are ours by construction, and
        // maybe_serve() already stands down. Removed so they do not linger at a
        // public address with a document nobody refreshes any more.
        self::delete_file( 'llms.txt', 'stored' );
        self::delete_file( 'llms-full.txt', 'stored' );

        // What is at the network root is not this user's to delete, and the
        // settings below would not be saved either, so all this was repeated on
        // every admin page they opened (2.8.8). A network administrator's next
        // visit, or the next scheduled rebuild, finishes it.
        if ( self::root_llms_locked() ) {
            return;
        }

        if ( self::root_file_belongs_to_visibility() ) {
            return; // Visibility manages the physical file; never delete it.
        }

        self::delete_files();

        $settings['last_generated'] = 0;
        self::save_settings( $settings );
    }

    /**
     * Does the physical llms.txt at the site root belong to the Visibility
     * sibling (i.e. carry its "# Generated by Visibility" header)?
     *
     * Reads the index file (llms.txt), which is a bounded list, and infers
     * ownership of both files from it (the same owner writes both). When the file
     * can't be read, errs on the side of NOT deleting.
     *
     * @return bool
     */
    private static function root_file_belongs_to_visibility() {
        if ( ! class_exists( 'VigIA_Sibling_Visibility' ) ) {
            return false;
        }

        $path = ABSPATH . 'llms.txt';
        if ( ! file_exists( $path ) ) {
            return false; // No index file to attribute.
        }

        global $wp_filesystem;
        if ( ! function_exists( 'WP_Filesystem' ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        if ( ! WP_Filesystem() ) {
            return true; // Can't read safely → don't risk deleting a sibling file.
        }

        $contents = $wp_filesystem->get_contents( $path );
        if ( false === $contents ) {
            return true; // Unreadable → leave it alone.
        }

        return false !== strpos( substr( $contents, 0, 128 ), VigIA_Sibling_Visibility::LLMS_MARKER );
    }

    /**
     * Check llms.txt exists
     *
     * @return bool
     */
    public static function llms_exists() {
        return '' !== self::own_path( 'llms.txt' );
    }

    /**
     * Check llms-full.txt exists
     *
     * @return bool
     */
    public static function llms_full_exists() {
        return '' !== self::own_path( 'llms-full.txt' );
    }

    /**
     * Get file info
     *
     * @since 2.7.0 The `delivery` key: 'file' for a physical file at the site
     *              root, 'virtual' for the copy WordPress serves.
     *
     * @param string $filename Filename.
     * @return array|false
     */
    public static function get_file_info( $filename ) {
        $path = self::own_path( $filename );
        if ( '' === $path ) {
            return false;
        }

        return array(
            'exists'   => true,
            'size'     => filesize( $path ),
            'modified' => filemtime( $path ),
            'url'      => home_url( '/' . $filename ),
            'delivery' => ( ABSPATH . $filename === $path ) ? 'file' : 'virtual',
        );
    }

    /**
     * Ask the web server how it sends the physical llms.txt, and remember it.
     *
     * A physical file is answered by the web server, not by WordPress, and
     * many servers send a .txt as `text/plain` with no charset. Browsers then
     * read it as windows-1252, and so does any client that follows the header
     * (Python's requests falls back to ISO-8859-1 for text/* without one), so
     * every accented letter comes out as two wrong characters even though the
     * file is valid UTF-8. Until 2.6.5 a byte order mark covered for it; 2.6.5
     * removed the mark, rightly, because the first line must start with `# `,
     * and nothing replaced it. Reported on a LiteSpeed host behind Cloudflare
     * on 26 Oct 2026.
     *
     * Served by WordPress, the files go out with `charset=utf-8`, so that is
     * what the Delivery section proposes when the answer comes without one.
     * One HEAD request to the site's own address, with a query string so a
     * cache in front answers from the origin; only after generating from the
     * admin, never on a page view or from cron. When the request fails, that is
     * stored too, so the screen says it could not check instead of saying
     * nothing.
     *
     * @since 2.8.3
     *
     * @return string 'ok', 'missing' or 'unknown'. 'skipped' when the files are
     *                not physical, in which case nothing is stored.
     */
    public static function check_served_charset() {
        if ( 'file' !== self::delivery_mode() || ! file_exists( ABSPATH . 'llms.txt' ) ) {
            delete_option( self::OPTION_CHARSET );
            return 'skipped';
        }

        $url      = add_query_arg( 'vigia-charset', time(), home_url( '/llms.txt' ) );
        $response = wp_safe_remote_head(
            $url,
            array(
                'timeout'     => 5,
                'redirection' => 3,
            )
        );

        $status = 'unknown';
        $type   = '';

        if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
            $type   = (string) wp_remote_retrieve_header( $response, 'content-type' );
            $status = self::content_type_says_utf8( $type ) ? 'ok' : 'missing';
        }

        update_option(
            self::OPTION_CHARSET,
            array(
                'status'       => $status,
                'content_type' => substr( $type, 0, 100 ),
                'checked'      => time(),
            ),
            false
        );

        return $status;
    }

    /**
     * Whether a Content-Type header declares UTF-8.
     *
     * @since 2.8.3
     *
     * @param string $type Header value, as the server sent it.
     * @return bool
     */
    public static function content_type_says_utf8( $type ) {
        return 1 === preg_match( '/;\s*charset\s*=\s*"?utf-?8"?\s*(;|$)/i', (string) $type );
    }

    /**
     * Last answer of check_served_charset(), while the files are physical.
     *
     * @since 2.8.3
     *
     * @return array|false Array with status, content_type and checked, or false.
     */
    public static function get_charset_check() {
        if ( 'file' !== self::delivery_mode() ) {
            return false;
        }

        $check = get_option( self::OPTION_CHARSET, false );

        if ( ! is_array( $check ) || ! isset( $check['status'] ) || ! in_array( $check['status'], array( 'ok', 'missing', 'unknown' ), true ) ) {
            return false;
        }

        return $check;
    }

    /**
     * Estimate content count
     *
     * @param array $post_types      Post types.
     * @param array $taxonomy_filters Filters.
     * @return int
     */
    public static function estimate_content_count( $post_types, $taxonomy_filters = array() ) {
        $total = 0;

        foreach ( $post_types as $pt ) {
            $args = array(
                'post_type'      => $pt,
                'post_status'    => 'publish',
                'has_password'   => false,
                'posts_per_page' => -1,
                'fields'         => 'ids',
            );

            if ( ! empty( $taxonomy_filters[ $pt ] ) ) {
                $tq = array( 'relation' => 'AND' );
                foreach ( $taxonomy_filters[ $pt ] as $tax => $terms ) {
                    if ( $terms ) {
                        $tq[] = array(
                            'taxonomy' => $tax,
                            'field'    => 'term_id',
                            'terms'    => array_map( 'absint', $terms ),
                        );
                    }
                }
                if ( count( $tq ) > 1 ) {
                    $args['tax_query'] = $tq; // phpcs:ignore
                }
            }

            $total += count( get_posts( $args ) );
        }

        return $total;
    }

    /**
     * Date a generated file was written, formatted.
     *
     * Read from the file and not from the `last_generated` setting, which is
     * saved before building: when a build did not finish, the LLMs tab showed
     * the time of the attempt next to the old files (2.8.9).
     *
     * @param array|false $info What get_file_info() returns for the file.
     * @return string
     */
    public static function get_last_generated_formatted( $info ) {
        if ( empty( $info['modified'] ) ) {
            return __( 'Never', 'vigia' );
        }

        $ts   = (int) $info['modified'];
        $date = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $ts );
        $diff = human_time_diff( $ts, time() );

        /* translators: %s: human-readable time difference (e.g., "2 hours", "3 days") */
        return sprintf( '%s (%s)', $date, sprintf( __( '%s ago', 'vigia' ), $diff ) );
    }

    /**
     * Get next regeneration
     *
     * @return string
     */
    public static function get_next_regeneration() {
        $ts = wp_next_scheduled( self::CRON_HOOK );
        if ( ! $ts ) {
            return __( 'Not scheduled', 'vigia' );
        }
        return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $ts );
    }
}

add_action( 'init', array( 'VigIA_LLMS_Generator', 'init' ) );