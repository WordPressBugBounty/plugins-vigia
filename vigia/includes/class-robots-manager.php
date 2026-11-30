<?php
/**
 * Robots Manager class
 *
 * Manages robots.txt rules for AI crawlers using WordPress virtual robots.txt.
 *
 * @package VigIA
 * @since 1.1.0
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Robots Manager class
 */
class VigIA_Robots_Manager {

    /**
     * Option name for AI robots rules
     */
    const OPTION_NAME = 'vigia_robots_rules';

    /**
     * Marker for AI crawler rules section
     */
    const AI_RULES_MARKER = '# VigIA - AI Crawler Rules';

    /**
     * Closing marker for the AI crawler rules section.
     *
     * Written since 2.4.5. Without it the only way to know where our block ended
     * was to keep eating every line that looked like ours, which swallowed the
     * rules of whichever plugin wrote right after us.
     */
    const AI_RULES_END_MARKER = '# End VigIA - AI Crawler Rules';

    /**
     * Marker for the llms.txt references section.
     */
    const LLMS_REFS_MARKER = '# VigIA LLMs';

    /**
     * Legacy markers for the llms.txt references section (pre 1.2.9).
     */
    const LLMS_LEGACY_START = '# VigIA LLMs.txt references';
    const LLMS_LEGACY_END   = '# End VigIA LLMs.txt references';

    /**
     * Whether the robots.txt rules were ceded to Visibility the last time an
     * admin page looked: '1' or '0', always there and autoloaded. It is how the
     * end of a cession is noticed. See reconcile_cession().
     *
     * @since 2.8.8
     */
    const CESSION_OPTION = 'vigia_robots_ceded';

    /**
     * The paths of a rule that are about every page of the site and not about
     * some of them, with their repeated `*` already reduced to one. `/$` is not
     * one of them: it is the home page alone.
     *
     * @since 2.8.8
     */
    const WHOLE_SITE_PATHS = array( '/', '*', '/*', '*$', '/*$', '*/', '*/*' );

    /**
     * Initialize robots manager hooks
     */
    public static function init() {
        add_filter( 'robots_txt', array( __CLASS__, 'filter_robots_txt' ), 999, 2 );
    }

    /**
     * Filter robots.txt content to add AI crawler rules
     *
     * @param string $output  Robots.txt content.
     * @param bool   $public  Whether the site is public.
     * @return string Modified robots.txt content.
     */
    public static function filter_robots_txt( $output, $public ) {
        if ( ! $public ) {
            return $output;
        }

        // Cede the robots.txt rules for AI to the Visibility sibling when it
        // manages them: don't append our block (it owns the robots-for-AI
        // editor). VigIA keeps its real enforcement, the PHP/403 blocker, which
        // is a separate subsystem untouched by this. See VigIA_Sibling_Visibility.
        //
        // The llms.txt reference goes with whoever serves llms.txt, not with
        // whoever writes the rules: with the rules ceded and llms.txt ours, it
        // was in the physical file and missing here (2.8.8).
        $ceded    = self::is_ceded_to_visibility();
        $add_llms = self::references_llms();

        if ( $ceded && ! $add_llms ) {
            return $output;
        }

        $sections = '';
        $rules    = $ceded ? array() : self::get_ai_rules();

        if ( ! empty( $rules['disallow'] ) || ! empty( $rules['allow'] ) ) {
            $sections .= "\n" . self::build_ai_section( $rules );
        }

        if ( $add_llms ) {
            $sections .= "\n" . self::build_llms_section( true, false );
        }

        // Normalize: ensure existing content ends with exactly one newline
        // to prevent our sections from merging with previous content, and the
        // whole of it too, so plugins hooked after us don't merge with ours.
        return self::normalize( rtrim( $output ) . "\n" . $sections );
    }

    /**
     * Does the virtual robots.txt carry our reference to llms.txt?
     *
     * Only when it is enabled, there is a file to point at, and we are the ones
     * serving it. Without that last test both siblings wrote their own line and
     * robots.txt carried the same URL twice, once from each: the reference
     * belongs to whoever serves llms.txt, the same rule the describedby relation
     * follows. serves_llms() answers both: the file is this site's own, at the
     * root or in its uploads folder, and it is the one answering at its address.
     *
     * @since 2.8.8 Taken out of filter_robots_txt().
     *
     * @return bool
     */
    private static function references_llms() {
        if ( ! class_exists( 'VigIA_LLMS_Generator' ) || ! VigIA_LLMS_Generator::serves_llms() ) {
            return false;
        }

        // Use direct DB query to bypass object cache.
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $llms_option = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
                'vigia_llms_settings'
            )
        );
        $llms_settings = array();
        if ( $llms_option ) {
            // Decode without allowing object instantiation (guards against PHP object injection).
            $decoded       = is_serialized( $llms_option ) ? unserialize( $llms_option, array( 'allowed_classes' => false ) ) : $llms_option;
            $llms_settings = is_array( $decoded ) ? $decoded : array();
        }

        return ! empty( $llms_settings['robots_llms'] );
    }

    /**
     * Get AI crawler rules
     *
     * @return array
     */
    public static function get_ai_rules() {
        // Delegate to Visibility when it owns the robots-for-AI rules, so the
        // compliance monitor and the read-only editor reflect the rules actually
        // served. The robots.txt write paths cede separately (see the is_ceded
        // checks in filter_robots_txt() and sync_physical_robots()).
        if ( self::is_ceded_to_visibility() ) {
            return self::visibility_ai_rules();
        }

        $rules = get_option(
            self::OPTION_NAME,
            array(
                'disallow' => array(),
                'allow'    => array(),
            )
        );

        // Ensure proper structure.
        if ( ! isset( $rules['disallow'] ) ) {
            $rules['disallow'] = array();
        }
        if ( ! isset( $rules['allow'] ) ) {
            $rules['allow'] = array();
        }

        return $rules;
    }

    /**
     * The AI-crawler disallow list Visibility is serving, mapped to VigIA's rules
     * shape, so the compliance monitor checks against the rules actually in effect
     * when VigIA has ceded the robots-for-AI editor. Its additional directives
     * are counted in. Allow is always empty (Visibility's model is a disallow
     * list).
     *
     * @return array{disallow:array<int,string>,allow:array<int,string>}
     */
    private static function visibility_ai_rules() {
        $rules = array(
            'disallow' => VigIA_Sibling_Visibility::robots_ai_agents(),
            'allow'    => array(),
        );

        $rules['disallow'] = self::blocked_crawlers( $rules, VigIA_Sibling_Visibility::robots_custom_lines() );

        return $rules;
    }

    /**
     * The crawlers robots.txt keeps out of the whole site: ours, or Visibility's
     * while the rules are ceded, with what Visibility's additional directives
     * say about each one counted in.
     *
     * This is what the compliance monitor holds crawlers to, and what decides
     * whether a screen still offers to add a rule. get_ai_rules() is the list
     * that can be edited, which is not the same thing: the rules we do not cede
     * live in the same file as Visibility's additional directives.
     *
     * @since 2.8.8
     *
     * @return array<int,string>
     */
    public static function get_served_disallow() {
        $rules = self::get_ai_rules();

        // Already counted in, in visibility_ai_rules().
        if ( self::is_ceded_to_visibility() ) {
            return array_values( $rules['disallow'] );
        }

        return self::blocked_crawlers( $rules, VigIA_Sibling_Visibility::robots_custom_lines() );
    }

    /**
     * The same crawlers, also under the name their visits are logged with, for
     * the screens that start from a visit.
     *
     * @since 2.8.8
     *
     * @return array<int,string>
     */
    public static function get_served_disallow_names() {
        $names = array();

        foreach ( self::get_served_disallow() as $crawler ) {
            $names[] = (string) $crawler;
            $names[] = self::logged_name( $crawler );
        }

        return array_values( array_unique( $names ) );
    }

    /**
     * The name the visits of a crawler are logged with, from its name in
     * robots.txt, which is not always the same: `Omgilibot` is logged as Omgili,
     * `cohere-training-data-crawler` as Cohere Training Crawler, and the case can
     * differ (`meta-externalagent`). It is the name the detector would give a
     * User-Agent carrying it.
     *
     * @since 2.8.8 Taken out of get_compliance_data().
     *
     * @param string $crawler Crawler name in robots.txt.
     * @return string
     */
    private static function logged_name( $crawler ) {
        $detected = VigIA_Crawler_Detector::detect( (string) $crawler );

        return $detected ? (string) $detected['name'] : (string) $crawler;
    }

    /**
     * The crawlers a set of rules keeps out of the whole site, together with the
     * lines Visibility prints next to them.
     *
     * Until 2.8.7 every crawler named in those lines counted as blocked, also
     * with an `Allow: /`, with nothing but a Crawl-delay, or kept out of a single
     * folder, and the compliance monitor and the email alerts reported it for
     * ignoring a block that was not there.
     *
     * @since 2.8.8
     *
     * @param array  $rules  Rules with 'disallow' and 'allow' keys.
     * @param string $custom Lines to count in.
     * @return array<int,string>
     */
    private static function blocked_crawlers( $rules, $custom ) {
        $disallow = array_values( array_unique( array_filter( array_map( 'sanitize_text_field', $rules['disallow'] ) ) ) );
        $extra    = '' === $custom ? array() : self::parse_groups( $custom );

        if ( array() === $extra ) {
            return $disallow;
        }

        // By lowercase name, which is how crawlers read them, so one that is in
        // both places is listed once and with the spelling of the rules.
        $names = array();
        foreach ( $disallow as $crawler ) {
            $names[ self::agent_token( self::robots_token( $crawler ) ) ] = $crawler;
        }
        foreach ( $extra as $group ) {
            $names += array_map( 'sanitize_text_field', $group['agents'] );
        }
        unset( $names['*'], $names[''] );

        $groups  = array_merge( self::parse_groups( self::build_ai_section( $rules ) ), $extra );
        $blocked = array();
        foreach ( $names as $token => $crawler ) {
            if ( 'blocked' === self::verdict( $groups, (string) $token ) ) {
                $blocked[] = $crawler;
            }
        }

        return $blocked;
    }

    /**
     * Read the groups of a robots.txt the way RFC 9309 defines them.
     *
     * Consecutive User-agent lines share the rules that follow, and the first
     * User-agent line after a rule starts another group. Comments, blank lines
     * and directives other than Allow and Disallow neither close a group nor
     * belong to it.
     *
     * @since 2.8.8
     *
     * @param string $content robots.txt content.
     * @return array<int,array{agents:array<string,string>,rules:array<int,array{allow:bool,path:string}>}>
     *         Each group with its crawlers, lowercase name => name as written,
     *         and its rules.
     */
    public static function parse_groups( $content ) {
        $groups = array();
        $last   = -1;
        $naming = false;

        $content = (string) preg_replace( '/^\xEF\xBB\xBF/', '', (string) $content );

        foreach ( explode( "\n", str_replace( array( "\r\n", "\r" ), "\n", $content ) ) as $line ) {
            $line = trim( substr( $line, 0, strcspn( $line, '#' ) ) );

            if ( ! preg_match( '/^(user-agent|allow|disallow)[ \t]*:[ \t]*(.*)$/i', $line, $matches ) ) {
                continue;
            }

            $field = strtolower( $matches[1] );
            $value = trim( $matches[2] );

            if ( 'user-agent' === $field ) {
                if ( ! $naming ) {
                    $groups[] = array(
                        'agents' => array(),
                        'rules'  => array(),
                    );
                    ++$last;
                    $naming = true;
                }
                $groups[ $last ]['agents'][ self::agent_token( $value ) ] = $value;
                continue;
            }

            // A rule before any User-agent line belongs to nobody.
            if ( $last >= 0 ) {
                $naming                      = false;
                $groups[ $last ]['rules'][] = array(
                    'allow' => 'allow' === $field,
                    'path'  => $value,
                );
            }
        }

        return $groups;
    }

    /**
     * Whether some groups keep a crawler out of the whole site.
     *
     * The rules of every group that names the crawler are put together, the
     * longest one that matches wins, and Allow wins a tie (RFC 9309, 2.2.2).
     * Only the rules about the whole site are looked at: leaving a folder open
     * in a blocked site, or closing one in an open site, changes neither. A
     * crawler no group names obeys the ones for `*`, which the caller asks about
     * by passing that name.
     *
     * @since 2.8.8
     *
     * @param array  $groups Groups, as parse_groups() returns them.
     * @param string $agent  Crawler name in robots.txt, or '*'.
     * @return string 'blocked', 'allowed', or '' when no group names it.
     */
    public static function verdict( $groups, $agent ) {
        $agent = self::agent_token( $agent );
        $rules = null;

        foreach ( $groups as $group ) {
            if ( isset( $group['agents'][ $agent ] ) ) {
                $rules = array_merge( (array) $rules, $group['rules'] );
            }
        }

        if ( null === $rules ) {
            return '';
        }

        $longest = 0;
        $allowed = true;
        foreach ( $rules as $rule ) {
            $path   = (string) preg_replace( '/\*+/', '*', $rule['path'] );
            $length = strlen( $path );

            // An empty path, which is not in the list, matches nothing.
            if ( $length < $longest || ! in_array( $path, self::WHOLE_SITE_PATHS, true ) ) {
                continue;
            }

            $allowed = $length > $longest ? $rule['allow'] : ( $allowed || $rule['allow'] );
            $longest = $length;
        }

        return $allowed ? 'allowed' : 'blocked';
    }

    /**
     * The form in which crawler names are compared: lowercase, without the
     * version some people write after a slash.
     *
     * @since 2.8.8
     *
     * @param string $agent Value of a User-agent line, or a crawler name.
     * @return string
     */
    private static function agent_token( $agent ) {
        $agent = (string) $agent;

        return strtolower( trim( substr( $agent, 0, strcspn( $agent, '/' ) ) ) );
    }

    /**
     * The name of a crawler in robots.txt, from the one VigIA shows.
     *
     * They are the same except when ours has a space, which no name in robots.txt
     * can have: a rule for `Cohere Training Crawler` blocked nobody, because the
     * crawler looks for `cohere-training-data-crawler`. The text its User-Agent
     * is recognised by is the name then, when it can be one.
     *
     * @since 2.8.8
     *
     * @param string $crawler Crawler name in VigIA.
     * @return string
     */
    private static function robots_token( $crawler ) {
        $crawler = (string) $crawler;

        if ( false === strpos( $crawler, ' ' ) ) {
            return $crawler;
        }

        foreach ( VigIA_Crawler_Detector::get_all_crawlers() as $pattern => $info ) {
            if ( $crawler === $info['name'] && preg_match( '#^([A-Za-z0-9_.-]+)(?:/|$)#D', (string) $pattern, $matches ) ) {
                return $matches[1];
            }
        }

        return $crawler;
    }

    /**
     * Why the AI crawler rules cannot be changed from VigIA right now.
     *
     * Asked before changing a rule, and not after: add_disallow() and the others
     * return false both when they are locked and when there was nothing to
     * change. Until 2.8.7 the dashboard did not ask, so with the rules ceded its
     * "Add Disallow" said the crawler was blocked and nothing had been saved.
     *
     * @since 2.8.8
     *
     * @return string The reason, or an empty string when they can be changed.
     */
    public static function rules_locked_message() {
        if ( self::is_ceded_to_visibility() ) {
            return __( 'Visibility manages the robots.txt rules for AI crawlers on this site: change them there. Blocking with HTTP 403 still works from VigIA.', 'vigia' );
        }

        return self::root_robots_locked() ? self::root_robots_locked_message() : '';
    }

    /**
     * Add disallow rule for crawler
     *
     * @param string $crawler_name Crawler name/User-Agent.
     * @return bool
     */
    public static function add_disallow( $crawler_name ) {
        // Read-only while Visibility owns the rules: it is the source of truth.
        // And for whoever may not change the network's robots.txt (2.8.3).
        if ( self::is_ceded_to_visibility() || self::root_robots_locked() ) {
            return false;
        }
        $rules    = self::get_ai_rules();
        $crawler  = sanitize_text_field( $crawler_name );

        // Remove from allow if present.
        $rules['allow'] = array_diff( $rules['allow'], array( $crawler ) );

        // Add to disallow if not already there.
        if ( ! in_array( $crawler, $rules['disallow'], true ) ) {
            $rules['disallow'][] = $crawler;
        }

        $result = update_option( self::OPTION_NAME, $rules );

        // Update physical robots.txt if it exists.
        self::sync_physical_robots();

        return $result;
    }

    /**
     * Remove disallow rule for crawler
     *
     * @param string $crawler_name Crawler name/User-Agent.
     * @return bool
     */
    public static function remove_disallow( $crawler_name ) {
        // Read-only while Visibility owns the rules: it is the source of truth.
        // And for whoever may not change the network's robots.txt (2.8.3).
        if ( self::is_ceded_to_visibility() || self::root_robots_locked() ) {
            return false;
        }
        $rules   = self::get_ai_rules();
        $crawler = sanitize_text_field( $crawler_name );

        $rules['disallow'] = array_values( array_diff( $rules['disallow'], array( $crawler ) ) );

        $result = update_option( self::OPTION_NAME, $rules );

        // Update physical robots.txt if it exists.
        self::sync_physical_robots();

        return $result;
    }

    /**
     * Add allow rule for crawler
     *
     * @param string $crawler_name Crawler name/User-Agent.
     * @return bool
     */
    public static function add_allow( $crawler_name ) {
        // Read-only while Visibility owns the rules: it is the source of truth.
        // And for whoever may not change the network's robots.txt (2.8.3).
        if ( self::is_ceded_to_visibility() || self::root_robots_locked() ) {
            return false;
        }
        $rules   = self::get_ai_rules();
        $crawler = sanitize_text_field( $crawler_name );

        // Remove from disallow if present.
        $rules['disallow'] = array_diff( $rules['disallow'], array( $crawler ) );

        // Add to allow if not already there.
        if ( ! in_array( $crawler, $rules['allow'], true ) ) {
            $rules['allow'][] = $crawler;
        }

        $result = update_option( self::OPTION_NAME, $rules );

        // Update physical robots.txt if it exists.
        self::sync_physical_robots();

        return $result;
    }

    /**
     * Remove allow rule for crawler
     *
     * @param string $crawler_name Crawler name/User-Agent.
     * @return bool
     */
    public static function remove_allow( $crawler_name ) {
        // Read-only while Visibility owns the rules: it is the source of truth.
        // And for whoever may not change the network's robots.txt (2.8.3).
        if ( self::is_ceded_to_visibility() || self::root_robots_locked() ) {
            return false;
        }
        $rules   = self::get_ai_rules();
        $crawler = sanitize_text_field( $crawler_name );

        $rules['allow'] = array_values( array_diff( $rules['allow'], array( $crawler ) ) );

        $result = update_option( self::OPTION_NAME, $rules );

        // Update physical robots.txt if it exists.
        self::sync_physical_robots();

        return $result;
    }

    /**
     * Check if crawler is disallowed
     *
     * @param string $crawler_name Crawler name.
     * @return bool
     */
    public static function is_disallowed( $crawler_name ) {
        $rules = self::get_ai_rules();
        return in_array( $crawler_name, $rules['disallow'], true );
    }

    /**
     * Check if crawler is allowed
     *
     * @param string $crawler_name Crawler name.
     * @return bool
     */
    public static function is_allowed( $crawler_name ) {
        $rules = self::get_ai_rules();
        return in_array( $crawler_name, $rules['allow'], true );
    }

    /**
     * Sync AI crawler rules to physical robots.txt file
     * @since 1.2.9
     *
     * Updates the physical robots.txt file with current AI crawler rules.
     * Only runs if a physical robots.txt exists.
     *
     * @return bool|WP_Error True on success, WP_Error on failure, false if no physical file.
     */
    public static function sync_physical_robots() {
        if ( ! self::has_physical_robots() ) {
            return false;
        }

        // The file at ABSPATH is shared by the whole network. Only the main site
        // writes it; a subsite would be rewriting everyone else's robots.txt.
        if ( ! self::owns_root_files() ) {
            return false;
        }

        $robots_path = ABSPATH . 'robots.txt';

        // Check if writable.
        if ( ! wp_is_writable( $robots_path ) ) {
            return new WP_Error( 'not_writable', __( 'robots.txt file is not writable.', 'vigia' ) );
        }

        // Read current content.
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
        $content = file_get_contents( $robots_path );

        if ( false === $content ) {
            return new WP_Error( 'read_error', __( 'Could not read robots.txt file.', 'vigia' ) );
        }

        // What is there now, to leave the file alone when nothing changes.
        $current = $content;

        // Repair markers glued to the line above before anything else, so a rule
        // change also clears a broken llms marker this writer does not otherwise
        // touch.
        $content = self::repair_glued_markers( $content );

        // Remove existing VigIA AI Crawler Rules section.
        $content = self::remove_ai_rules_section( $content );

        // Get current rules.
        $rules = self::get_ai_rules();

        // When ceding robots-for-AI to the Visibility sibling, write the file
        // back WITHOUT our block (the strip above already removed it, and we add
        // nothing here). This is what keeps the two from fighting over the
        // physical robots.txt on every save/cron.
        if ( self::is_ceded_to_visibility() ) {
            $rules = array(
                'disallow' => array(),
                'allow'    => array(),
            );
        }

        // Build new AI rules section if there are rules.
        if ( ! empty( $rules['disallow'] ) || ! empty( $rules['allow'] ) ) {
            $content = rtrim( $content ) . "\n\n" . self::build_ai_section( $rules );
        }

        // Always leave exactly one newline at the end, including when there are
        // no rules left and nothing was appended above.
        $content = self::normalize( $content );

        if ( $content === $current ) {
            return true;
        }

        // Write back using WP_Filesystem.
        global $wp_filesystem;

        if ( ! function_exists( 'WP_Filesystem' ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }

        // Initialize with direct method.
        if ( ! WP_Filesystem( false, ABSPATH, true ) ) {
            // Fallback to direct file write.
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, PluginCheck.CodeAnalysis.WriteFile.ABSPATHDetected -- Fallback when WP_Filesystem fails; robots.txt must live at the site root (ABSPATH), wp_upload_dir() is not an option for it.
            $result = file_put_contents( $robots_path, $content );
            return false !== $result ? true : new WP_Error( 'write_error', __( 'Could not write to robots.txt file.', 'vigia' ) );
        }

        if ( ! $wp_filesystem->put_contents( $robots_path, $content, FS_CHMOD_FILE ) ) {
            return new WP_Error( 'write_error', __( 'Could not write to robots.txt file.', 'vigia' ) );
        }

        return true;
    }

    /**
     * Build the AI crawler rules block, opening and closing markers included.
     *
     * Single source for the virtual filter and the physical writer, so both
     * always emit the closing marker that bounds the block.
     *
     * @param array $rules Rules array with 'disallow' and 'allow' keys.
     * @return string Block ending in a single newline.
     */
    private static function build_ai_section( $rules ) {
        $section = self::AI_RULES_MARKER . "\n";

        if ( ! empty( $rules['disallow'] ) ) {
            foreach ( $rules['disallow'] as $crawler ) {
                $section .= 'User-agent: ' . self::robots_token( $crawler ) . "\n";
                $section .= "Disallow: /\n\n";
            }
        }

        if ( ! empty( $rules['allow'] ) ) {
            foreach ( $rules['allow'] as $crawler ) {
                $section .= 'User-agent: ' . self::robots_token( $crawler ) . "\n";
                $section .= "Allow: /\n\n";
            }
        }

        return $section . self::AI_RULES_END_MARKER . "\n";
    }

    /**
     * Build the llms.txt references block.
     *
     * @param bool $add_llms      Include the llms.txt reference.
     * @param bool $add_llms_full Include the llms-full.txt reference.
     * @return string Block ending in a single newline.
     */
    private static function build_llms_section( $add_llms, $add_llms_full ) {
        $section = self::LLMS_REFS_MARKER . "\n";

        // Written as comments. `LLMs:` is not part of the robots.txt grammar and
        // no crawler reads it as a directive, so nothing is lost, but Google
        // Search Console reports the whole file as invalid over syntax it does not
        // recognise, which is a red flag on a screen the site owner checks. The
        // reference stays for whoever opens the file: the discovery mechanism the
        // llms.txt spec actually defines is the `describedby` link relation, which
        // the plugin emits on every page.
        if ( $add_llms ) {
            $section .= '# llms.txt: ' . home_url( '/llms.txt' ) . "\n";
        }

        // llms-full.txt is deliberately not referenced here any more. It is linked
        // from inside llms.txt, in the Optional section, and llms.txt is the entry
        // point an agent is meant to read first: a second route in robots.txt only
        // pointed at the big file directly, which is the opposite of what the
        // specification asks for. The $add_llms_full argument is kept so callers
        // do not change, and its stored setting is simply no longer offered.
        unset( $add_llms_full );

        return $section;
    }

    /**
     * Locate one of our markers in a line, tolerating a marker another plugin
     * has glued to the end of the previous line.
     *
     * robots.txt is a shared file: several plugins rewrite it, and one of them
     * removing its own block can join the line before it with the line after.
     * Matching the marker with `===` meant a glued marker became invisible, so
     * the block was never cleaned up and a fresh copy was appended on every
     * regeneration. Reported on a live site in July 2026, where the join had
     * produced `Disallow: /# VigIA LLMs` sitting inside the `User-agent: *`
     * group, a site-wide Disallow nobody had written.
     *
     * @param string $line   Line to inspect.
     * @param string $marker Marker to look for.
     * @return string|false Text that preceded the marker (trimmed, '' when the
     *                      marker was alone on the line), or false if not found.
     */
    private static function marker_prefix( $line, $marker ) {
        $pattern = '/^(.*?)' . preg_quote( $marker, '/' ) . '\s*$/i';

        if ( ! preg_match( $pattern, trim( (string) $line ), $matches ) ) {
            return false;
        }

        return trim( $matches[1] );
    }

    /**
     * Is this the tail of one of our own directives, glued in front of a marker?
     *
     * Our AI rules block emits nothing but `Disallow: /` and `Allow: /`, so a
     * fragment like that in front of a marker is our own leftover and goes away
     * with the block. Anything else belongs to another plugin and is preserved.
     *
     * @param string $prefix Text found in front of the marker.
     * @return bool
     */
    private static function is_own_leftover( $prefix ) {
        return (bool) preg_match( '#^(?:Disallow|Allow):\s*/?$#i', $prefix );
    }

    /**
     * Leave the file with no leading blank lines, no runs of blank lines, and
     * exactly one newline at the end.
     *
     * The trailing newline matters as much as the rest: writing a bare rtrim()
     * is what lets the next plugin appending to robots.txt glue its first line
     * onto our last one.
     *
     * @param string $content Robots.txt content.
     * @return string
     */
    private static function normalize( $content ) {
        $content = (string) preg_replace( "/\n{3,}/", "\n\n", (string) $content );

        return rtrim( ltrim( $content, "\n" ) ) . "\n";
    }

    /**
     * Put every marker another plugin glued to the line above back on its own
     * line, without touching the blocks themselves.
     *
     * Runs first in both physical writers, so any write repairs the damage no
     * matter which one it came through. The block-level cleanups are not enough
     * on their own: sync_physical_robots() only strips the AI rules block, so a
     * glued llms marker would survive a rule change untouched, and with it the
     * orphaned `Disallow: /` that is the actual danger.
     *
     * @param string $content Robots.txt content.
     * @return string
     */
    private static function repair_glued_markers( $content ) {
        $markers   = array( self::LLMS_REFS_MARKER, self::AI_RULES_END_MARKER, self::AI_RULES_MARKER );
        $new_lines = array();

        foreach ( explode( "\n", (string) $content ) as $line ) {
            foreach ( $markers as $marker ) {
                $prefix = self::marker_prefix( $line, $marker );

                if ( false === $prefix || '' === $prefix ) {
                    continue;
                }

                // Our own leftover goes away with the block it came from; a third
                // party's line is kept, on a line of its own.
                if ( ! self::is_own_leftover( $prefix ) ) {
                    $new_lines[] = $prefix;
                }

                $line = $marker;
                break;
            }

            $new_lines[] = $line;
        }

        return implode( "\n", $new_lines );
    }

    /**
     * Remove AI rules section from robots.txt content
     *
     * @param string $content Robots.txt content.
     * @return string Content without AI rules section.
     */
    private static function remove_ai_rules_section( $content ) {
        $lines      = explode( "\n", $content );
        $new_lines  = array();
        $in_section = false;

        foreach ( $lines as $line ) {
            $trimmed = trim( $line );

            if ( ! $in_section ) {
                $prefix = self::marker_prefix( $line, self::AI_RULES_MARKER );

                if ( false !== $prefix ) {
                    $in_section = true;

                    // Keep whatever another plugin glued in front of our marker,
                    // on its own line, unless it is our own leftover.
                    if ( '' !== $prefix && ! self::is_own_leftover( $prefix ) ) {
                        $new_lines[] = $prefix;
                    }

                    continue;
                }

                $new_lines[] = $line;
                continue;
            }

            // Inside our block. The closing marker ends it precisely.
            if ( false !== self::marker_prefix( $line, self::AI_RULES_END_MARKER ) ) {
                $in_section = false;
                continue;
            }

            // Files written before 2.4.5 carry no closing marker, so fall back to
            // consuming only the shapes our own writer emits and stop at anything
            // else, which is what keeps a neighbouring plugin's rules alive. The
            // first sync after upgrading rewrites the block with its closing
            // marker and this branch stops being needed.
            if ( '' === $trimmed
                || preg_match( '/^User-agent:\s/i', $trimmed )
                || preg_match( '#^Disallow:\s*/?$#i', $trimmed )
                || preg_match( '#^Allow:\s*/?$#i', $trimmed ) ) {
                continue;
            }

            $in_section  = false;
            $new_lines[] = $line;
        }

        return implode( "\n", $new_lines );
    }

    /**
     * Remove the llms.txt references section from robots.txt content, in both
     * the current and the legacy format, and repair a marker another plugin has
     * glued to the previous line.
     *
     * @param string $content Robots.txt content.
     * @return string Content without our llms.txt references.
     */
    private static function remove_llms_section( $content ) {
        // Legacy start/end format. Replaced with a newline, never with an empty
        // string: the trailing \s* eats the line breaks after the block, so an
        // empty replacement would join the lines around it.
        $pattern = '/' . preg_quote( self::LLMS_LEGACY_START, '/' ) . '.*?' . preg_quote( self::LLMS_LEGACY_END, '/' ) . '\s*/s';
        $content = (string) preg_replace( $pattern, "\n", (string) $content );

        $lines     = explode( "\n", $content );
        $new_lines = array();
        $skip      = false;

        foreach ( $lines as $line ) {
            $prefix = self::marker_prefix( $line, self::LLMS_REFS_MARKER );

            if ( false !== $prefix ) {
                $skip = true;

                if ( '' !== $prefix && ! self::is_own_leftover( $prefix ) ) {
                    $new_lines[] = $prefix;
                }

                continue;
            }

            // Covers every shape this block has ever been written in, so a physical
            // robots.txt is migrated in a single pass instead of keeping the old
            // line and gaining the new one underneath: the bare `LLMs:` and
            // `LLMs-full:` directives written before 2.6.0, which are the ones
            // Search Console flags, and the commented `# llms.txt:` written now.
            if ( $skip && preg_match( '/^#?\s*llms(-full)?(\.txt)?:\s/i', trim( $line ) ) ) {
                continue;
            }

            $skip        = false;
            $new_lines[] = $line;
        }

        return implode( "\n", $new_lines );
    }

    /**
     * Get current robots.txt content
     *
     * @return string
     */
    public static function get_current_robots() {
        // Check for physical robots.txt first.
        if ( self::has_physical_robots() ) {
            return self::get_physical_robots_content();
        }

        // Fall back to virtual robots.txt.
        $site_url = wp_parse_url( home_url(), PHP_URL_HOST );

        // Get WordPress default robots.txt.
        $public = get_option( 'blog_public' );
        $robots = "User-agent: *\n";

        if ( '0' === $public ) {
            $robots .= "Disallow: /\n";
        } else {
            $robots .= "Disallow: /wp-admin/\n";
            $robots .= "Allow: /wp-admin/admin-ajax.php\n";
        }

        // Apply WordPress filters to get actual content.
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook.
        $robots = apply_filters( 'robots_txt', $robots, $public );

        return $robots;
    }

    /**
     * Is VigIA ceding the robots.txt rules for AI to the Visibility sibling?
     *
     * @return bool
     */
    private static function is_ceded_to_visibility() {
        return class_exists( 'VigIA_Sibling_Visibility' )
            && VigIA_Sibling_Visibility::should_defer( 'robots' );
    }

    /**
     * Keep the physical robots.txt in step with the cession of the rules.
     *
     * While they are ceded our block goes, and once they are not it comes back.
     * The virtual robots.txt does both by itself on each request. The physical
     * one was only ever cleaned: switching Visibility's block off, or Visibility
     * itself, left the rules listed in VigIA and in no file (until 2.8.7).
     *
     * The end is noticed by comparing with what was there the last time, so a
     * block the site owner has taken out by hand is not written back on every
     * admin page.
     *
     * Nothing happens for a user who may not change the robots.txt the network
     * serves: it waits for one who may.
     *
     * @since 2.8.8
     */
    public static function reconcile_cession() {
        if ( self::root_robots_locked() ) {
            return;
        }

        $was_ceded = '1' === get_option( self::CESSION_OPTION, '0' );

        if ( self::is_ceded_to_visibility() ) {
            self::cleanup_for_cession();

            if ( ! $was_ceded ) {
                update_option( self::CESSION_OPTION, '1', true );
            }

            return;
        }

        // Left for the next admin page if the file cannot be written. Without a
        // physical file, or on a site that does not own it, there is nothing to
        // put back.
        if ( $was_ceded && ! is_wp_error( self::sync_physical_robots() ) ) {
            update_option( self::CESSION_OPTION, '0', true );
        }
    }

    /**
     * Give the cession state its first value, once per site.
     *
     * A site that comes from an earlier version with Visibility active counts as
     * ceded, whatever it is now: up to 2.8.7 more settings of Visibility took our
     * block out of the physical file, and nothing put it back. If it is not ceded
     * any more, reconcile_cession() writes the block, and if it was never gone
     * the file is left as it is.
     *
     * @since 2.8.8
     *
     * @param string $stored Version the site comes from, '0.0.0' when it is new.
     */
    public static function decide_first_cession_state( $stored ) {
        if ( null !== get_option( self::CESSION_OPTION, null ) ) {
            return;
        }

        $ceded = '0.0.0' !== $stored && VigIA_Sibling_Visibility::is_active();

        update_option( self::CESSION_OPTION, $ceded ? '1' : '0', true );
    }

    /**
     * Remove VigIA's AI rules block from the physical robots.txt when ceding to
     * the Visibility sibling, so the two don't fight over the file. No-op when
     * there is no physical robots.txt (the virtual filter already bails). Called
     * from reconcile_cession(); relies on sync_physical_robots() detecting the
     * ceded state and writing the file back without our block.
     *
     * @return bool|WP_Error
     */
    public static function cleanup_for_cession() {
        if ( ! self::has_physical_robots() ) {
            return false;
        }

        // Idempotency guard: only rewrite when our block is actually still in the
        // file, so we don't rewrite robots.txt on every admin load while ceded.
        $content = self::get_physical_robots_content();
        if ( '' === $content || false === strpos( $content, self::AI_RULES_MARKER ) ) {
            return false;
        }

        // sync_physical_robots() detects the ceded state and writes the file back
        // without our block.
        return self::sync_physical_robots();
    }

    /**
     * Does the file carry one of our markers glued to the end of another line?
     *
     * @param string $content Robots.txt content.
     * @return bool
     */
    private static function has_glued_marker( $content ) {
        $markers = array( self::LLMS_REFS_MARKER, self::AI_RULES_MARKER, self::AI_RULES_END_MARKER );

        foreach ( explode( "\n", (string) $content ) as $line ) {
            foreach ( $markers as $marker ) {
                $prefix = self::marker_prefix( $line, $marker );

                if ( false !== $prefix && '' !== $prefix ) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Repair a physical robots.txt whose markers were glued to the line above by
     * another plugin's rewrite.
     *
     * A site already damaged does not heal on its own: until 2.4.5 the glued
     * marker was invisible to the cleanup, so toggling the settings only ever
     * appended one more copy of the block while the broken line stayed put, and
     * with it a `Disallow: /` orphaned inside whatever User-agent group preceded
     * it. Called once per update from the version upgrade routine.
     *
     * Both writers strip every copy of their own block through the tolerant
     * removal, which is what repairs the glued line, and then re-emit a single
     * one from current settings, so calling them is the repair.
     *
     * @return bool True when the file needed repairing and was rewritten.
     */
    public static function repair_physical_robots() {
        if ( ! self::has_physical_robots() ) {
            return false;
        }

        $content = self::get_physical_robots_content();

        // Idempotency guard: nothing glued means nothing to fix, so an updated
        // site never rewrites a robots.txt that was already fine.
        if ( '' === $content || ! self::has_glued_marker( $content ) ) {
            return false;
        }

        self::sync_physical_robots();

        $llms_settings = class_exists( 'VigIA_LLMS_Generator' ) ? VigIA_LLMS_Generator::get_settings() : array();

        // The ceding rule (only reference llms.txt when we serve it) lives inside
        // update_physical_robots_llms(), the single writer of the physical file.
        self::update_physical_robots_llms( ! empty( $llms_settings['robots_llms'] ), false );

        return true;
    }

    /**
     * Whether this site owns the shared files at the filesystem root.
     *
     * robots.txt, llms.txt and llms-full.txt live at ABSPATH, which in a
     * multisite network is a single set of files for the whole network, not one
     * per site. Only the main site may write them. Otherwise any subsite
     * administrator rewrites the file every other site in the network serves,
     * because manage_options is a per-site capability, and two subsites saving
     * in turn would take turns overwriting each other.
     *
     * Subsites keep their own rules and keep serving them through the virtual
     * robots.txt filter, which is per site and unaffected by this.
     *
     * @since 2.6.2
     *
     * @return bool True when this site may write the root files.
     */
    public static function owns_root_files() {
        return ! is_multisite() || is_main_site();
    }

    /**
     * Whether the current user may manage the shared files at the network root.
     *
     * In a network these files belong to the network, so managing them takes a
     * network capability. On a single site manage_options is the right bar and
     * nothing changes.
     *
     * @since 2.6.2
     *
     * @return bool
     */
    public static function current_user_can_manage_root_files() {
        return is_multisite()
            ? current_user_can( 'manage_network_options' )
            : current_user_can( 'manage_options' );
    }

    /**
     * Whether the current user is kept from changing what the files at the
     * network root say.
     *
     * owns_root_files() lets only the main site write those files, but on the
     * main site any user with manage_options could change what goes into them,
     * and manage_options is a per-site capability: an administrator of the main
     * site who is not a network administrator rewrote the robots.txt and the
     * llms.txt that every domain of the network serves (rule 3 of the plugin
     * folder; this function had no caller until 2.8.3).
     *
     * Only when a user is signed in. Cron and WP-CLI without --user write what
     * is already stored, which only somebody allowed could have chosen, so
     * scheduled rebuilds keep working. Callers check it where a choice is made
     * (AJAX handlers, abilities, the settings that feed the files) and not in
     * the writers, which those background paths also go through.
     *
     * @since 2.8.3
     *
     * @return bool
     */
    public static function shared_root_locked() {
        return is_multisite()
            && self::owns_root_files()
            && 0 !== get_current_user_id()
            && ! self::current_user_can_manage_root_files();
    }

    /**
     * Whether the AI crawler rules are kept from the current user because they
     * end up in a physical robots.txt at the network root.
     *
     * Without that file the rules only feed this site's virtual robots.txt,
     * which is answered at this site's own address, so they stay editable.
     *
     * @since 2.8.3
     *
     * @return bool
     */
    public static function root_robots_locked() {
        return self::shared_root_locked() && self::has_physical_robots();
    }

    /**
     * What a user kept out by root_robots_locked() is told.
     *
     * @since 2.8.3
     *
     * @return string
     */
    public static function root_robots_locked_message() {
        return __( 'This network has a physical robots.txt at its root, and every site of the network serves it. Only a network administrator can change the AI crawler rules written into it.', 'vigia' );
    }

    /**
     * Check if physical robots.txt file exists
     *
     * @return bool
     */
    public static function has_physical_robots() {
        $robots_path = ABSPATH . 'robots.txt';
        return file_exists( $robots_path ) && is_file( $robots_path );
    }

    /**
     * Get physical robots.txt content
     *
     * @return string
     */
    public static function get_physical_robots_content() {
        $robots_path = ABSPATH . 'robots.txt';
        if ( ! self::has_physical_robots() ) {
            return '';
        }

        global $wp_filesystem;
        if ( ! function_exists( 'WP_Filesystem' ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        WP_Filesystem();

        if ( $wp_filesystem ) {
            return $wp_filesystem->get_contents( $robots_path );
        }

        return '';
    }

    /**
     * Update physical robots.txt with LLMs references
     *
     * @param bool $add_llms      Add llms.txt reference.
     * @param bool $add_llms_full Add llms-full.txt reference.
     * @return bool|WP_Error
     */
    public static function update_physical_robots_llms( $add_llms, $add_llms_full ) {
        // Single choke point for the ceding rule on the physical file: the
        // reference belongs to whoever serves llms.txt, so when the Visibility
        // sibling serves it we never add our line (and an existing one is
        // removed by the rewrite below). Callers do not need to gate this
        // themselves; save_settings() and regenerate_file() call straight in.
        $add_llms = $add_llms
            && ( ! class_exists( 'VigIA_LLMS_Generator' ) || VigIA_LLMS_Generator::serves_llms() );

        $robots_path = ABSPATH . 'robots.txt';

        if ( ! self::has_physical_robots() ) {
            return new WP_Error( 'no_physical', __( 'No physical robots.txt file found.', 'vigia' ) );
        }

        // Shared across the network: main site only. See owns_root_files().
        if ( ! self::owns_root_files() ) {
            return new WP_Error(
                'network_root_file',
                __( 'The physical robots.txt belongs to the network root and can only be managed from the main site.', 'vigia' )
            );
        }

        // Check if writable.
        if ( ! wp_is_writable( $robots_path ) ) {
            return new WP_Error( 'not_writable', __( 'robots.txt file is not writable.', 'vigia' ) );
        }

        // Read current content.
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
        $content = file_get_contents( $robots_path );

        if ( false === $content ) {
            return new WP_Error( 'read_error', __( 'Could not read robots.txt file.', 'vigia' ) );
        }

        // What is there now, to leave the file alone when nothing changes: saving
        // the llms settings comes through here whatever was changed in them.
        $current = $content;

        // Remove our section in both formats, repairing a marker another plugin
        // has glued to the previous line.
        $content = rtrim( self::remove_llms_section( self::repair_glued_markers( $content ) ) );

        // Only add references if files actually exist, at the root or in this
        // site's uploads folder, and answer at this site's address.
        $has_generator = class_exists( 'VigIA_LLMS_Generator' );
        $add_llms      = $add_llms && $has_generator && VigIA_LLMS_Generator::is_served( 'llms.txt' );
        $add_llms_full = $add_llms_full && $has_generator && VigIA_LLMS_Generator::is_served( 'llms-full.txt' );

        // Build new section if needed.
        if ( $add_llms || $add_llms_full ) {
            $content .= "\n\n" . self::build_llms_section( $add_llms, $add_llms_full );
        }

        // Always leave exactly one newline at the end, including when both
        // references are off and nothing was appended above.
        $content = self::normalize( $content );

        if ( $content === $current ) {
            return true;
        }

        // Write back using WP_Filesystem.
        global $wp_filesystem;

        if ( ! function_exists( 'WP_Filesystem' ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }

        // Initialize with direct method.
        if ( ! WP_Filesystem( false, ABSPATH, true ) ) {
            // Fallback to direct file write.
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, PluginCheck.CodeAnalysis.WriteFile.ABSPATHDetected -- Fallback when WP_Filesystem fails; robots.txt must live at the site root (ABSPATH), wp_upload_dir() is not an option for it.
            $result = file_put_contents( $robots_path, $content );
            return false !== $result ? true : new WP_Error( 'write_error', __( 'Could not write to robots.txt file.', 'vigia' ) );
        }

        if ( ! $wp_filesystem->put_contents( $robots_path, $content, FS_CHMOD_FILE ) ) {
            return new WP_Error( 'write_error', __( 'Could not write to robots.txt file.', 'vigia' ) );
        }

        return true;
    }

    /**
     * Update robots.txt with LLMs references (handles both physical and virtual)
     *
     * @param bool $add_llms      Add llms.txt reference.
     * @param bool $add_llms_full Add llms-full.txt reference.
     * @return bool|WP_Error
     */
    public static function update_llms_references( $add_llms, $add_llms_full ) {
        // If physical robots.txt exists, update it directly.
        if ( self::has_physical_robots() ) {
            return self::update_physical_robots_llms( $add_llms, $add_llms_full );
        }

        // For virtual robots.txt, the settings are read by filter_robots_txt().
        // Just return true as settings are saved separately.
        return true;
    }

    /**
     * Get preview of robots.txt with VigIA rules
     *
     * @return string
     */
    public static function get_preview() {
        return self::get_current_robots();
    }

    /**
     * Get compliance data - which crawlers respect/ignore robots.txt
     *
     * @return array
     */
    public static function get_compliance_data() {
        $disallowed = self::get_served_disallow();

        if ( empty( $disallowed ) ) {
            return array(
                'compliant'     => array(),
                'non_compliant' => array(),
            );
        }

        // Get recent visits from disallowed crawlers, each one looked up by the
        // name its visits are logged with (2.8.7); until then the crawlers with
        // another name in robots.txt were always listed as compliant.
        $names = array();
        foreach ( $disallowed as $token ) {
            $names[ (string) $token ] = self::logged_name( $token );
        }
        $query_names = array_values( array_unique( $names ) );

        // Check database for visits from disallowed crawlers.
        global $wpdb;

        // Get visits in last 30 days from disallowed crawlers. One %s per name,
        // written inline in the query so the placeholder count is the one the
        // sniffs read (2.8.3: until then the list was built in a variable and
        // three sniffs were switched off around it, without a word on why).

        // Cache key for this query.
        $cache_key = 'vigia_compliance_' . md5( implode( '_', $query_names ) );
        $results   = wp_cache_get( $cache_key, 'vigia' );

        if ( false === $results ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Plugin table, no API for it; cached for an hour right below.
            $results = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT crawler_name, COUNT(*) as visit_count, MAX(visit_date) as last_visit FROM {$wpdb->prefix}vigia_visits WHERE crawler_name IN (" . implode( ',', array_fill( 0, count( $query_names ), '%s' ) ) . ') AND visit_date > DATE_SUB(NOW(), INTERVAL 30 DAY) GROUP BY crawler_name',
                    $query_names
                ),
                ARRAY_A
            );

            wp_cache_set( $cache_key, $results, 'vigia', HOUR_IN_SECONDS );
        }

        $non_compliant = array();
        if ( $results ) {
            foreach ( $results as $row ) {
                $non_compliant[ $row['crawler_name'] ] = array(
                    'visits'     => (int) $row['visit_count'],
                    'last_visit' => $row['last_visit'],
                );
            }
        }

        // Compliant are those in disallow list but not in results, compared
        // without case, as the database compares them.
        $seen      = array_map( 'strtolower', array_keys( $non_compliant ) );
        $compliant = array();
        foreach ( $names as $token => $name ) {
            if ( ! in_array( strtolower( $name ), $seen, true ) ) {
                $compliant[] = $token;
            }
        }

        return array(
            'compliant'     => array_values( $compliant ),
            'non_compliant' => $non_compliant,
        );
    }

    /**
     * Clear all AI rules
     *
     * @return bool
     */
    public static function clear_all() {
        $result = delete_option( self::OPTION_NAME );

        // Update physical robots.txt to remove rules.
        self::sync_physical_robots();

        return $result;
    }
}

// Initialize hooks.
add_action( 'init', array( 'VigIA_Robots_Manager', 'init' ) );