<?php
/**
 * Crawler detector class
 *
 * Detects AI crawlers by analyzing User-Agent strings.
 * Contains an extensive list of known AI crawler signatures.
 *
 * @package VigIA
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Crawler detector class
 */
class VigIA_Crawler_Detector {

    /**
     * List of known AI crawlers with their categories
     * Categories: training (model training), search (AI search), assistant (chat/assistant), scraper (data collection)
     *
     * @var array
     */
    private static $crawlers = array(
        // OpenAI
        'GPTBot'              => array(
            'name'     => 'GPTBot',
            'company'  => 'OpenAI',
            'category' => 'training',
        ),
        'OAI-SearchBot'       => array(
            'name'     => 'OAI-SearchBot',
            'company'  => 'OpenAI',
            'category' => 'search',
        ),
        'OAI-AdsBot'          => array(
            'name'     => 'OAI-AdsBot',
            'company'  => 'OpenAI',
            'category' => 'scraper',
        ),
        'ChatGPT-User'        => array(
            'name'     => 'ChatGPT-User',
            'company'  => 'OpenAI',
            'category' => 'assistant',
        ),
        'ChatGPT Agent'       => array(
            'name'     => 'ChatGPT Agent',
            'company'  => 'OpenAI',
            'category' => 'assistant',
        ),

        // Anthropic (Claude)
        'ClaudeBot'           => array(
            'name'     => 'ClaudeBot',
            'company'  => 'Anthropic',
            'category' => 'training',
        ),
        'Claude-Web'          => array(
            'name'     => 'Claude-Web',
            'company'  => 'Anthropic',
            'category' => 'assistant',
        ),
        'Claude-SearchBot'    => array(
            'name'     => 'Claude-SearchBot',
            'company'  => 'Anthropic',
            'category' => 'search',
        ),
        'Claude-User'         => array(
            'name'     => 'Claude-User',
            'company'  => 'Anthropic',
            'category' => 'assistant',
        ),
        'Claude-Code'         => array(
            'name'     => 'Claude-Code',
            'company'  => 'Anthropic',
            'category' => 'assistant',
        ),
        'anthropic-ai'        => array(
            'name'     => 'Anthropic-AI',
            'company'  => 'Anthropic',
            'category' => 'training',
        ),

        // Google
        'Google-Extended'     => array(
            'name'     => 'Google-Extended',
            'company'  => 'Google',
            'category' => 'training',
        ),
        'Google-CloudVertexBot' => array(
            'name'     => 'Google-CloudVertexBot',
            'company'  => 'Google',
            'category' => 'scraper',
        ),
        'Gemini-Deep-Research' => array(
            'name'     => 'Gemini-Deep-Research',
            'company'  => 'Google',
            'category' => 'assistant',
        ),
        'Google-NotebookLM'   => array(
            'name'     => 'Google-NotebookLM',
            'company'  => 'Google',
            'category' => 'assistant',
        ),
        'Google-Read-Aloud'   => array(
            'name'     => 'Google-Read-Aloud',
            'company'  => 'Google',
            'category' => 'assistant',
        ),
        'GoogleOther'         => array(
            'name'     => 'GoogleOther',
            'company'  => 'Google',
            'category' => 'scraper',
        ),
        'Google-Agent'        => array(
            'name'     => 'Google-Agent',
            'company'  => 'Google',
            'category' => 'assistant',
        ),

        // Perplexity
        'PerplexityBot'       => array(
            'name'     => 'PerplexityBot',
            'company'  => 'Perplexity',
            'category' => 'search',
        ),
        'Perplexity-User'     => array(
            'name'     => 'Perplexity-User',
            'company'  => 'Perplexity',
            'category' => 'assistant',
        ),

        // ByteDance / TikTok
        'Bytespider'          => array(
            'name'     => 'Bytespider',
            'company'  => 'ByteDance',
            'category' => 'training',
        ),
        'TikTokSpider'        => array(
            'name'     => 'TikTokSpider',
            'company'  => 'ByteDance',
            'category' => 'training',
        ),

        // Meta / Facebook
        'FacebookBot'         => array(
            'name'     => 'FacebookBot',
            'company'  => 'Meta',
            'category' => 'training',
        ),
        'Meta-ExternalAgent'  => array(
            'name'     => 'Meta-ExternalAgent',
            'company'  => 'Meta',
            'category' => 'training',
        ),
        'Meta-ExternalFetcher' => array(
            'name'     => 'Meta-ExternalFetcher',
            'company'  => 'Meta',
            'category' => 'scraper',
        ),
        'meta-webindexer'     => array(
            'name'     => 'Meta-WebIndexer',
            'company'  => 'Meta',
            'category' => 'search',
        ),

        // Amazon
        'Amazonbot'           => array(
            'name'     => 'Amazonbot',
            'company'  => 'Amazon',
            'category' => 'training',
        ),
        'Amzn-SearchBot'      => array(
            'name'     => 'Amzn-SearchBot',
            'company'  => 'Amazon',
            'category' => 'search',
        ),
        'Amzn-User'           => array(
            'name'     => 'Amzn-User',
            'company'  => 'Amazon',
            'category' => 'assistant',
        ),
        'bedrockbot'          => array(
            'name'     => 'bedrockbot',
            'company'  => 'Amazon',
            'category' => 'scraper',
        ),

        // Apple
        'Applebot-Extended'   => array(
            'name'     => 'Applebot-Extended',
            'company'  => 'Apple',
            'category' => 'training',
        ),
        'Applebot'            => array(
            'name'     => 'Applebot',
            'company'  => 'Apple',
            'category' => 'search',
        ),

        // Huawei
        'PetalBot'            => array(
            'name'     => 'PetalBot',
            'company'  => 'Huawei',
            'category' => 'search',
        ),

        // Microsoft / Bing
        'bingbot'             => array(
            'name'     => 'BingBot',
            'company'  => 'Microsoft',
            'category' => 'search',
        ),

        // Common Crawl
        'CCBot'               => array(
            'name'     => 'CCBot',
            'company'  => 'Common Crawl',
            'category' => 'training',
        ),

        // Cohere
        'cohere-ai'           => array(
            'name'     => 'Cohere-AI',
            'company'  => 'Cohere',
            'category' => 'assistant',
        ),
        'cohere-training-data-crawler' => array(
            'name'     => 'Cohere Training Crawler',
            'company'  => 'Cohere',
            'category' => 'training',
        ),

        // DeepSeek
        'DeepSeekBot'         => array(
            'name'     => 'DeepSeekBot',
            'company'  => 'DeepSeek',
            'category' => 'training',
        ),

        // xAI (Grok)
        'GrokBot'             => array(
            'name'     => 'GrokBot',
            'company'  => 'xAI',
            'category' => 'training',
        ),
        // robots.txt name in Google's list; xAI publishes no crawler page (404 on 27 Nov 2026). The GrokBot entry above names a GrokBot UA first.
        'Grok'                => array(
            'name'     => 'Grok',
            'company'  => 'xAI',
            'category' => 'training',
        ),

        // Diffbot
        'Diffbot'             => array(
            'name'     => 'Diffbot',
            'company'  => 'Diffbot',
            'category' => 'scraper',
        ),

        // DuckDuckGo
        'DuckAssistBot'       => array(
            'name'     => 'DuckAssistBot',
            'company'  => 'DuckDuckGo',
            'category' => 'assistant',
        ),

        // AI2 (Allen Institute)
        'AI2Bot'              => array(
            'name'     => 'AI2Bot',
            'company'  => 'Allen Institute',
            'category' => 'training',
        ),
        'Ai2Bot-Dolma'        => array(
            'name'     => 'AI2Bot-Dolma',
            'company'  => 'Allen Institute',
            'category' => 'training',
        ),

        // You.com
        'YouBot'              => array(
            'name'     => 'YouBot',
            'company'  => 'You.com',
            'category' => 'search',
        ),

        // Mistral
        'MistralAI-User'      => array(
            'name'     => 'MistralAI-User',
            'company'  => 'Mistral AI',
            'category' => 'assistant',
        ),
        'MistralAI-Index'     => array(
            'name'     => 'MistralAI-Index',
            'company'  => 'Mistral AI',
            'category' => 'search',
        ),
        // Documented at docs.mistral.ai/robots (27 Nov 2026).
        'MistralAI-Training'  => array(
            'name'     => 'MistralAI-Training',
            'company'  => 'Mistral AI',
            'category' => 'training',
        ),
        // In Google's list, not on Mistral's page.
        'MistralBot'          => array(
            'name'     => 'MistralBot',
            'company'  => 'Mistral AI',
            'category' => 'training',
        ),

        // Firecrawl
        'FirecrawlAgent'      => array(
            'name'     => 'FirecrawlAgent',
            'company'  => 'Firecrawl',
            'category' => 'scraper',
        ),

        // Timpi
        'TimpiBot'            => array(
            'name'     => 'TimpiBot',
            'company'  => 'Timpi',
            'category' => 'training',
        ),

        // Webz.io
        'Webzio-Extended'     => array(
            'name'     => 'Webzio-Extended',
            'company'  => 'Webz.io',
            'category' => 'scraper',
        ),

        // PanguBot (Huawei)
        'PanguBot'            => array(
            'name'     => 'PanguBot',
            'company'  => 'Huawei',
            'category' => 'scraper',
        ),

        // Kangaroo Bot
        'Kangaroo Bot'        => array(
            'name'     => 'Kangaroo Bot',
            'company'  => 'Unknown',
            'category' => 'scraper',
        ),

        // Imagesift
        'ImagesiftBot'        => array(
            'name'     => 'ImagesiftBot',
            'company'  => 'Imagesift',
            'category' => 'scraper',
        ),

        // Omgili (Webz.io) — token 'Omgili' also matches the 'omgilibot' UA.
        'Omgili'              => array(
            'name'     => 'Omgili',
            'company'  => 'Webz.io',
            'category' => 'scraper',
        ),

        // Devin (Cognition AI)
        'Devin'               => array(
            'name'     => 'Devin',
            'company'  => 'Cognition AI',
            'category' => 'assistant',
        ),

        // FriendlyCrawler
        'FriendlyCrawler'     => array(
            'name'     => 'FriendlyCrawler',
            'company'  => 'Unknown',
            'category' => 'training',
        ),

        // img2dataset
        'img2dataset'         => array(
            'name'     => 'img2dataset',
            'company'  => 'LAION',
            'category' => 'training',
        ),

        // ICC-Crawler (NICT)
        'ICC-Crawler'         => array(
            'name'     => 'ICC-Crawler',
            'company'  => 'NICT',
            'category' => 'scraper',
        ),

        // Crawlspace
        'Crawlspace'          => array(
            'name'     => 'Crawlspace',
            'company'  => 'Unknown',
            'category' => 'scraper',
        ),

        // iaskspider
        'iaskspider'          => array(
            'name'     => 'iAskSpider',
            'company'  => 'iAsk.AI',
            'category' => 'search',
        ),

        // SB Intuitions (SoftBank)
        'SBIntuitionsBot'     => array(
            'name'     => 'SBIntuitionsBot',
            'company'  => 'SB Intuitions',
            'category' => 'training',
        ),
        // Fetches for Sarashina users; not used for AI development (sbintuitions.co.jp/en/bot/).
        'SBIntuitions-SearchBot' => array(
            'name'     => 'SBIntuitions-SearchBot',
            'company'  => 'SB Intuitions',
            'category' => 'search',
        ),

        // Moonshot AI (Kimi)
        'Kimi-User'           => array(
            'name'     => 'Kimi-User',
            'company'  => 'Moonshot AI',
            'category' => 'assistant',
        ),
        // Documented at kimi.ai/policies/kimi-crawlers (27 Nov 2026).
        'KimiBot'             => array(
            'name'     => 'KimiBot',
            'company'  => 'Moonshot AI',
            'category' => 'training',
        ),
        'Kimi-SearchBot'      => array(
            'name'     => 'Kimi-SearchBot',
            'company'  => 'Moonshot AI',
            'category' => 'search',
        ),
        // In Google's list, not on Kimi's page.
        'MoonshotBot'         => array(
            'name'     => 'MoonshotBot',
            'company'  => 'Moonshot AI',
            'category' => 'training',
        ),

        // Yandex
        'YandexAdditional'    => array(
            'name'     => 'YandexAdditional',
            'company'  => 'Yandex',
            'category' => 'training',
        ),

        // Cloudflare
        'Cloudflare-AutoRAG'  => array(
            'name'     => 'Cloudflare-AutoRAG',
            'company'  => 'Cloudflare',
            'category' => 'search',
        ),
        // 2.8.9. UA: Cloudflare-AI-Search (https://developers.cloudflare.com/ai-search; ai-search@cloudflare.com).
        // See get_crawler_notes() before blocking it.
        'Cloudflare-AI-Search' => array(
            'name'     => 'Cloudflare-AI-Search',
            'company'  => 'Cloudflare',
            'category' => 'search',
        ),

        // 2.8.7: the rest of the training crawlers that Visibility 3.4.1 can block, from the
        // __usage_ai-training group of www.google.com/robots.txt (27 Nov 2026), named as there.
        // Where the maker has a crawler page it is cited; the others carry the robots.txt name,
        // which is also what their UA strings carry, as far as is known.
        'ChatGLM-Spider'      => array(
            'name'     => 'ChatGLM-Spider',
            'company'  => 'Zhipu AI',
            'category' => 'training',
        ),
        // ds.rois.ac.jp/center8/crawler/ (UA Cotoyogi/4.0).
        'Cotoyogi'            => array(
            'name'     => 'Cotoyogi',
            'company'  => 'ROIS-DS',
            'category' => 'training',
        ),
        // elevenlabs.io/docs/bots.
        'ElevenlabsCrawler'   => array(
            'name'     => 'ElevenlabsCrawler',
            'company'  => 'ElevenLabs',
            'category' => 'training',
        ),
        'HySpider'            => array(
            'name'     => 'HySpider',
            'company'  => 'Unknown',
            'category' => 'training',
        ),
        // Leipzig Corpora Collection. Matched on LCC-profile, its UA as seen (Mozilla/5.0 (compatible; LCC-profile/1.0)),
        // not on the three letters, which could sit inside a browser's UA. Named LCC, its robots.txt name.
        'LCC-profile'         => array(
            'name'     => 'LCC',
            'company'  => 'Leipzig University',
            'category' => 'training',
        ),
        'NagetBot'            => array(
            'name'     => 'NagetBot',
            'company'  => 'Naget',
            'category' => 'training',
        ),
        'QwenBot'             => array(
            'name'     => 'QwenBot',
            'company'  => 'Alibaba',
            'category' => 'training',
        ),
        'recraft-image-dataset' => array(
            'name'     => 'recraft-image-dataset',
            'company'  => 'Recraft',
            'category' => 'training',
        ),
        // reflection.ai/bot.
        'Reflectionbot'       => array(
            'name'     => 'Reflectionbot',
            'company'  => 'Reflection AI',
            'category' => 'training',
        ),
        'VelenPublicWebCrawler' => array(
            'name'     => 'VelenPublicWebCrawler',
            'company'  => 'Velen',
            'category' => 'training',
        ),
        'web-image-collection-research' => array(
            'name'     => 'web-image-collection-research',
            'company'  => 'Unknown',
            'category' => 'training',
        ),
        'YiBot'               => array(
            'name'     => 'YiBot',
            'company'  => '01.AI',
            'category' => 'training',
        ),
        // A search index, not training, per crawler.exa.ai (Google lists it with the training ones).
        'ExaSearchBot'        => array(
            'name'     => 'ExaSearchBot',
            'company'  => 'Exa',
            'category' => 'search',
        ),
    );

    /**
     * Detect if current request is from an AI crawler
     *
     * @param string $user_agent Optional user agent string. Uses $_SERVER if not provided.
     * @return array|false Crawler info array or false if not detected.
     */
    public static function detect( $user_agent = null ) {
        if ( null === $user_agent ) {
            $user_agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
        }

        if ( empty( $user_agent ) ) {
            return false;
        }

        // First check custom crawlers (they take priority)
        $custom_crawlers = self::get_custom_crawlers();
        foreach ( $custom_crawlers as $id => $crawler ) {
            if ( false !== stripos( $user_agent, $crawler['user_agent'] ) ) {
                return array(
                    'pattern'  => $crawler['user_agent'],
                    'name'     => $crawler['name'],
                    'company'  => $crawler['company'],
                    'category' => $crawler['category'],
                );
            }
        }

        // Then check built-in crawlers
        foreach ( self::$crawlers as $pattern => $info ) {
            if ( false !== stripos( $user_agent, $pattern ) ) {
                return array(
                    'pattern'  => $pattern,
                    'name'     => $info['name'],
                    'company'  => $info['company'],
                    'category' => $info['category'],
                );
            }
        }

        return false;
    }

    /**
     * Whether the current request has already been logged.
     *
     * Guards against logging the same hit twice when more than one code path
     * can record it (for example a markdown endpoint that serves its response
     * and exits before the shutdown tracker runs).
     *
     * @var bool
     */
    private static $logged_this_request = false;

    /**
     * Track current request if it's from an AI crawler
     */
    public static function track_request() {
        if ( self::$logged_this_request ) {
            return;
        }

        $user_agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
        $crawler    = self::detect( $user_agent );

        if ( ! $crawler ) {
            return;
        }

        // Get request URL and path.
        // esc_url_raw(), not sanitize_text_field(): a non-Latin path is stored
        // percent-encoded, all %XX octets, so sanitize_text_field() (which
        // strips every one of them) recorded it with the whole segment gone
        // instead of the page actually visited.
        $request_uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
        $request_url = home_url( $request_uri );

        // Get client IP
        $ip_address = VigIA_Client_IP::get();

        // Prepare data
        $data = array(
            'crawler_name'     => $crawler['name'],
            'crawler_category' => $crawler['category'],
            'user_agent'       => $user_agent,
            'request_url'      => $request_url,
            'request_path'     => wp_parse_url( $request_uri, PHP_URL_PATH ),
            'ip_address'       => $ip_address,
            'http_status'      => http_response_code() ? http_response_code() : 200,
            'visit_date'       => current_time( 'mysql' ),
        );

        // Insert into database. Mark as logged first so any later code path in
        // the same request (such as the shutdown tracker firing after a
        // markdown endpoint has exited) does not record this hit again.
        self::$logged_this_request = true;
        VigIA_Database::insert_visit( $data );
    }

    /**
     * Mark the current request as already logged.
     *
     * Called by alternate code paths that record their own visit (such as the
     * markdown endpoints) so the shutdown tracker does not log it a second time.
     */
    public static function mark_logged() {
        self::$logged_this_request = true;
    }

    /**
     * Get custom crawlers from settings
     *
     * @return array Custom crawlers.
     */
    public static function get_custom_crawlers() {
        if ( class_exists( 'VigIA_Settings' ) ) {
            return VigIA_Settings::get_custom_crawlers();
        }
        return array();
    }

    /**
     * Get list of all known crawlers (built-in only)
     *
     * @return array List of crawlers with info.
     */
    public static function get_crawler_list() {
        return self::$crawlers;
    }

    /**
     * Get all crawlers including custom ones
     *
     * @return array All crawlers.
     */
    public static function get_all_crawlers() {
        $all = self::$crawlers;
        $custom = self::get_custom_crawlers();
        
        foreach ( $custom as $id => $crawler ) {
            $all[ $crawler['user_agent'] ] = array(
                'name'     => $crawler['name'],
                'company'  => $crawler['company'],
                'category' => $crawler['category'],
                'custom'   => true,
            );
        }
        
        return $all;
    }

    /**
     * What to know before blocking a crawler, for the ones that need it.
     *
     * @since 2.8.9
     *
     * @return array<string,string> Crawler name => note.
     */
    public static function get_crawler_notes() {
        return array(
            'Cloudflare-AI-Search' => __( 'It crawls this site for its own AI search, turned on in Cloudflare. If you block it, that search cannot index your content.', 'vigia' ),
        );
    }

    /**
     * Get category labels for display
     *
     * @return array Category labels.
     */
    public static function get_category_labels() {
        return array(
            'training'  => __( 'AI Training', 'vigia' ),
            'search'    => __( 'AI Search', 'vigia' ),
            'assistant' => __( 'AI Assistant', 'vigia' ),
            'scraper'   => __( 'Data Scraper', 'vigia' ),
            'unknown'   => __( 'Unknown', 'vigia' ),
        );
    }

    /**
     * Get category colors for charts
     *
     * @return array Category colors.
     */
    public static function get_category_colors() {
        return array(
            'training'  => '#e74c3c',
            'search'    => '#3498db',
            'assistant' => '#2ecc71',
            'scraper'   => '#f39c12',
            'unknown'   => '#95a5a6',
        );
    }
}