=== VigIA - AI Visibility, Analytics & Control ===
Contributors: fernandot, ayudawp
Tags: ai, analytics, gpt, claude, llms
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 2.8.9
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Monitor 60+ AI crawlers, control access via robots.txt, and boost your AI visibility with llms.txt, JSON-LD, Markdown for Agents & Visibility Score.

== Description ==

**VigIA** (Spanish for "lookout" or "watchman", incorporating "IA" - Spanish for "AI") is a complete AI visibility toolkit for WordPress. Monitor 60+ AI crawlers, control access to your content, and optimize how AI systems discover and understand your site.

= What does VigIA do? =

* **Scores your AI visibility** with a 100-point analyzer covering 20 checks across 5 categories
* **Tracks AI crawlers** visiting your site (GPTBot, ClaudeBot, PerplexityBot, and 60+ others)
* **Provides detailed analytics** with advanced filters, server-side pagination, and exportable reports with metadata banner
* **Blocks unwanted crawlers** via PHP (403 response)
* **Manages robots.txt rules** for AI crawlers with compliance monitoring
* **Sends email alerts** about crawler activity (daily, weekly, or monthly)
* **Generates llms.txt files** to help AI systems understand your site
* **Serves markdown endpoints** for posts, pages, taxonomy archives (categories, tags, WooCommerce product categories, custom taxonomies) and WooCommerce products with schema-like data
* **Generates JSON-LD structured data** with Site Identity and AI Discovery signals
* **Exposes abilities** for AI agents and automation tools (WordPress 6.9+)

= Key Features =

**AI Visibility Analyzer**
* 100-point scoring system with letter grades (A+ to F)
* 20 individual checks across 5 categories
* Access & AI Discovery (37 pts): robots.txt, AI bot directives, Content Signals, llms.txt, sitemap, RSS feed
* Structured Data & Semantic Context (25 pts): JSON-LD schemas, Open Graph, Twitter Cards, meta description, canonical URL
* Content Structure & Readability (20 pts): heading hierarchy, semantic HTML5, image alt text, content/HTML ratio
* AI Interaction & Distribution (8 pts): markdown delivery, AI share buttons
* Access Performance (10 pts): TTFB measurement
* Smart recommendations with direct links to VigIA features and plugin suggestions
* Analyze any page on your site with URL autocomplete selector
* Results cached for 24 hours with manual re-analyze option

**Analytics Dashboard**
* Total visits, unique crawlers, and pages crawled statistics
* Timeline chart with daily breakdown
* Category distribution (AI Training, AI Search, AI Assistant, Data Scraper)
* Top crawlers and most crawled pages tables with paginated navigation
* [Share Buttons & AI-powered Summaries](https://wordpress.org/plugins/ai-share-summarize/) integration: see share button clicks per page
* Recent activity log with content type and HTTP status columns (color coded by status family)
* Advanced filters: multi-select crawler picker, content type, HTTP status code, and configurable date range
* Server-side pagination with four-button pager (first, previous, next, last) — operates over the full database, not just the latest 500 rows
* Period comparison functionality
* CSV export with a metadata banner (site name, site URL, export type, date range, export timestamp, applied filters)
* "Export filtered CSV" button that downloads exactly what the active filters return, with `vigia-filtered-YYYY-MM-DD.csv` filename
* Content type detection distinguishes Home, Post, Page, Product, custom CPTs, Category archive, Tag archive, Date/Author archive, Feed, Sitemap, REST API, File, Admin / login attempts (`/wp-admin`, `/wp-login.php`), WordPress system (admin-ajax, xmlrpc, wp-cron, wp-comments-post), 404 Not found, and Other

**Crawler Blocking**
* Block crawlers via PHP with 403 Forbidden response
* Quick block dropdown in analytics dashboard
* Manage blocks from Extras page
* Works on any server (Apache, Nginx, LiteSpeed, etc.)

**Robots.txt Management**
* Add Disallow rules for AI crawlers
* Visual preview of your robots.txt
* Compliance monitoring: see which crawlers ignore your rules
* One-click blocking for non-compliant crawlers
* Works with both physical and virtual robots.txt

**Email Alerts**
* Daily, weekly, or monthly reports
* Three detail levels: Minimal, Normal, Complete
* Non-compliant crawler warnings
* Activity comparison with previous period

**Markdown for Agents**
* Serve posts, pages and any public post type as optimized markdown for AI agents
* Serve taxonomy archive pages (categories, tags, WooCommerce product categories, custom taxonomies) as markdown — disabled by default, opt in per taxonomy
* Dedicated .md URL endpoints (e.g., `/your-post.md`, `/category/news.md`, `/product-category/electronics.md`)
* Accept: text/markdown content negotiation on posts and taxonomy archive pages
* Discoverability via Link HTTP headers and `<link rel="alternate" type="text/markdown">` HTML tags
* YAML frontmatter for posts: title, date, modified, author, image, categories, tags, post type, lang
* YAML frontmatter for taxonomy terms: title, description, url, type, taxonomy, parent, count, image (term meta), lang
* WooCommerce product frontmatter adds schema-like fields: sku, product_type, price, regular_price, sale_price, currency, availability, stock_quantity, rating, rating_count, review_count
* Taxonomy term body includes the term description (rendered through `the_content`), the list of direct child terms in hierarchical taxonomies, and an excerpt of the latest posts/products assigned to the term
* Product listings inside `product_cat` archives include an inline summary with formatted price, "was X" on sale items, star rating and out-of-stock flag
* Respects blocking rules (blocked crawlers get 403) and LLMs.txt exclusion filters
* Per-term noindex detection from Yoast SEO, Rank Math, All in One SEO and SEOPress
* Analytics integration: tracks markdown requests per crawler
* X-Markdown-Tokens response header
* Filters: `vigia_markdown_post_eligible`, `vigia_markdown_term_eligible`, `vigia_markdown_term_posts_limit`
* Follows the Cloudflare Markdown for Agents standard

**LLMs.txt Generator**
* Select content by post type with one click
* Filter by taxonomies (categories, tags, custom)
* Manual include/exclude with AJAX search
* Exclude by URL patterns (wildcards supported)
* SEO plugin integration (auto-exclude noindex content)
* Auto-regeneration (daily, weekly, monthly)
* Robots.txt integration (add llms.txt and llms-full.txt references)
* Generate llms.txt and llms-full.txt files
* Physical files at the site root, or served by WordPress when the root is not writable
* On multisite, every site gets its own files, mapped domains included
* Full content or excerpt mode
* Compatible with Yoast SEO, Rank Math, All in One SEO, SEOPress, The SEO Framework, and Native SEO NoIndexer

**JSON-LD Structured Data**
* Generate WebSite and Organization/Person schema for site identity
* AI Discovery: ReadAction pointers to llms.txt, llms-full.txt, and Markdown for Agents endpoints
* Social profiles and sameAs links for brand identity across the web
* SearchAction for Google sitelinks search box
* Media library integration for logo selection
* SEO plugin conflict detection (Yoast, Rank Math, AIOSEO, SEOPress, The SEO Framework)
* Choose output page (front page or any published page)
* Live JSON-LD preview with real-time updates
* Smart integration with LLMs.txt and Markdown for Agents features
= Supported AI Crawlers =

VigIA monitors 60+ AI crawlers including:

* **OpenAI**: GPTBot, OAI-SearchBot, OAI-AdsBot, ChatGPT-User
* **Anthropic**: ClaudeBot, Claude-SearchBot, Claude-User, Claude-Code
* **Google**: Google-Extended, GoogleOther, Gemini-Deep-Research, Google-NotebookLM
* **Perplexity**: PerplexityBot, Perplexity-User
* **Meta**: Meta-ExternalAgent, FacebookBot, Meta-WebIndexer
* **Amazon**: Amazonbot, Amzn-SearchBot, bedrockbot
* **Mistral**: MistralAI-User, MistralAI-Index
* **Microsoft**: BingBot
* **ByteDance**: Bytespider
* **Apple**: Applebot-Extended
* **And many more...**

= Privacy Focused =

VigIA stores visitor data locally in your WordPress database. No data is sent to external servers.

== Abilities API ==

VigIA is one of the first WordPress plugins to implement the [Abilities API](https://developer.wordpress.org/apis/abilities-api/) introduced in WordPress 6.9. This API allows AI agents, automation tools, and external systems to discover and interact with VigIA's functionality in a standardized, secure way.

= What are Abilities? =

Abilities are self-contained units of functionality that VigIA exposes through WordPress's central registry. Each ability has defined inputs, outputs, and permissions, making it easy for automation tools to understand and use them.

= Available Abilities =

VigIA registers the following abilities:

**Analytics**

* `vigia/get-crawler-stats` - Get statistics about AI crawler visits (total visits, unique crawlers, pages crawled)
* `vigia/get-top-crawlers` - Get a ranked list of most active AI crawlers
* `vigia/get-top-pages` - Get the most crawled pages on your site

**Blocking**

* `vigia/get-blocked-items` - List all blocked crawlers and IP addresses
* `vigia/block-crawler` - Block a crawler by User-Agent pattern
* `vigia/unblock-crawler` - Remove an existing block

**Robots.txt**

* `vigia/get-robots-rules` - Get current AI crawler rules in robots.txt
* `vigia/add-robots-disallow` - Add a Disallow directive for a crawler
* `vigia/remove-robots-rule` - Remove a robots.txt rule

= Use Cases =

* **Automated monitoring**: AI agents can query crawler statistics and alert you to anomalies
* **Reactive blocking**: Automation tools can block crawlers that repeatedly ignore robots.txt
* **External dashboards**: Aggregate data from multiple WordPress sites with VigIA installed
* **WP-CLI integration**: Future command-line access through the Abilities API
* **n8n / Make workflows**: Build custom automation flows using VigIA's abilities

= Requirements =

The Abilities API ships with WordPress 6.9 and later. On older WordPress versions, VigIA works normally but abilities and MCP are not available.

== MCP Server (Model Context Protocol) ==

VigIA exposes its 9 abilities as native MCP tools to any MCP-compatible client (Claude Code, Cursor, Claude Desktop, Codex CLI, Antigravity, Continue, Cline, Zed and similar) through the official [MCP Adapter](https://wordpress.org/plugins/mcp-adapter/) plugin. The server is off by default: turn it on in **VigIA > Extras > MCP**, where VigIA also offers to install MCP Adapter if the site does not have it.

= Requirements =

* WordPress 6.9 or later (provides the Abilities API)
* The free [MCP Adapter](https://wordpress.org/plugins/mcp-adapter/) plugin. A site where another plugin already runs the adapter works too, and the MCP tab says which copy is in use

= Quick connect (recommended) =

Open **VigIA > Extras > MCP**, enable the MCP server and click "Generate password and connection commands". The plugin creates a dedicated Application Password named `VigIA MCP` and renders ready-to-paste commands for Claude Code, Cursor, Claude Desktop and a generic block (URL + Authorization header) for any other MCP client.

The plain password is shown only once. If you lose it, revoke the entry from the same panel and generate a new one.

= Endpoint =

`https://your-site.example/wp-json/vigia/v1/mcp`

The endpoint uses HTTP Basic auth with the WordPress Application Password. The user must have the `manage_options` capability.

= Connecting Claude Code =

Quick Connect builds the full command for you. The shape is:

`claude mcp add --transport http vigia-your-site-example https://your-site.example/wp-json/vigia/v1/mcp --header "Authorization: Basic BASE64_OF_USER_AND_APP_PASSWORD"`

Quick Connect names the server after the site (`vigia-your-site-example`), so the same client can hold several sites with VigIA.

Claude Code merges the new entry into its config file automatically — no risk of breaking other servers.

= Connecting Cursor =

Save the JSON block from Quick Connect as `~/.cursor/mcp.json`. You can also reach this file from inside Cursor at *Settings → Cursor Settings → MCP*.

If the file already exists with other content, see the FAQ.

= Claude Desktop and other clients =

Claude Desktop does not speak HTTP MCP, so it needs a small bridge and a config file of its own. Any other client (Codex CLI, Continue, Cline, Antigravity, Zed, or your own) takes the two raw values Quick Connect exposes: the server URL and the Authorization header. Both cases are covered in the FAQ, together with how to merge VigIA into a config file that already exists without losing what is in it.

= Read-only mode =

If you only want your AI to consult VigIA (not change anything), enable "Read-only mode" in the MCP tab. While on, write actions (block, unblock, robots changes) return a permission denied error. Read actions (statistics, top crawlers, blocked items, robots rules) keep working.

The toggle stores a `vigia_mcp_read_only` option that hooks into the `vigia_can_write_via_abilities` filter. Developers can still force read-only from a mu-plugin:

`add_filter( 'vigia_can_write_via_abilities', '__return_false' );`

The mu-plugin filter at the default priority takes precedence over the toggle.

= Who can reach the endpoint =

The endpoint requires the capability to manage options, the same one every tool behind it already asked for. The `vigia_mcp_transport_capability` filter can lower that bar; each tool keeps its own permission check.

= After connecting =

Restart your MCP client after adding the server so it picks up the new tools. Then try a few prompts to confirm everything is wired up:

* "Show me VigIA crawler stats for the last 7 days."
* "List the top 5 most crawled pages on this site."
* "Add a robots.txt Disallow rule for TestBot and then list the current AI crawler rules."

The third example exercises a read + write + read round-trip, which is the most complete sanity check.

== Installation ==

1. Upload the plugin files to `/wp-content/plugins/vigia/` or install through the WordPress plugins screen
2. Activate the plugin through the 'Plugins' screen in WordPress
3. Navigate to **VigIA > AI Score** to check your AI Visibility Score
4. View crawler analytics in **VigIA > Analytics**
5. Configure blocking rules, llms.txt, markdown, and JSON-LD in **VigIA > Extras**

== Frequently Asked Questions ==

= What is the AI Visibility Score? =

The AI Visibility Score is a 100-point rating system that measures how well your site is prepared for AI crawlers and AI-powered search. It checks 20 signals across 5 categories: access and discovery, structured data, content structure, AI interaction, and performance. You get a letter grade (A+ to F) and specific recommendations to improve.

= Does this plugin slow down my site? =

No. VigIA adds minimal overhead by checking the User-Agent string on each request. The check is very fast and only writes to the database when an AI crawler is detected.

= What's the difference between robots.txt blocking and PHP blocking? =

**Robots.txt** is advisory - crawlers should respect it but may choose to ignore it. **PHP blocking** returns a 403 Forbidden response, effectively preventing access regardless of whether the crawler respects robots.txt.

= Will blocking crawlers affect my SEO? =

Blocking AI training crawlers (like GPTBot or ClaudeBot) will not affect traditional search engine rankings. However, blocking AI search crawlers might affect how your content appears in AI-powered search results.

= The log shows the address of my CDN or load balancer, not the visitor's =

VigIA only believes proxy headers from a proxy it can trust: Cloudflare, or a proxy on your own network. Anybody can send those headers, so trusting them from anywhere would let a blocked visitor in.

If a load balancer with a public address, or a CDN other than Cloudflare, sits in front of your site, declare it from a plugin or a must-use plugin:

`add_filter( 'vigia_trusted_proxies', function () { return array( '203.0.113.10', '198.51.100.0/24' ); } );`

List every proxy in front of PHP, including a local one.

= What is Markdown for Agents? =

Markdown for Agents is a standard for serving web content as clean markdown to AI agents. Instead of processing full HTML, agents receive lightweight markdown with structured metadata. VigIA supports both dedicated .md URLs and Accept: text/markdown content negotiation. Enable it in VigIA > Extras > Markdown for Agents.

This feature also covers taxonomy archives (categories, tags, WooCommerce product categories, custom taxonomies) and WooCommerce products. Term archives include the term description, the list of child terms in hierarchical taxonomies and an excerpt of the latest entries; product `.md` endpoints embed schema-like data (price, sale price, SKU, stock status, rating) directly in the YAML frontmatter.

= Which content types does the activity table classify? =

VigIA classifies each crawler hit into one of these buckets, indexed in the database so filters and CSV exports are instant: Home (the `/` path), Post, Page, Product, any other public custom post type, Category archive, Tag archive, Date/Author archive, Feed, Sitemap, REST API, File (PDFs, images, downloads), Admin/login attempt (`/wp-admin`, `wp-login.php` — useful to spot bots probing the admin), WordPress system (admin-ajax, xmlrpc, wp-cron, wp-comments-post), 404 Not found, and Other.

= Can I add custom crawlers to monitor? =

Yes! In the main analytics page, scroll down to "Custom crawlers" and add your own User-Agent patterns to track.

= Why are there no visits to my llms.txt or robots.txt? =

VigIA only logs what reaches WordPress. When the file is a physical one, the server sends it on its own, and the same goes for pages answered by a page cache or a CDN. No visits does not mean nobody reads it.

= Where is the data stored? =

All data is stored in your WordPress database in a custom table (`wp_vigia_visits`). No data leaves your server.

= What is llms.txt? =

The llms.txt file is a standard for helping AI systems understand your website's content and structure. It provides a machine-readable overview of your site that AI can use to better represent your content. Learn more at llmstxt.org.

= Can every site of a multisite network have its own llms.txt? =

Yes. On a network each site keeps its llms.txt and llms-full.txt in its own uploads folder and WordPress serves them at that site's address, be it a subdomain, a subdirectory or a mapped domain. Generate them from VigIA > Extras > LLMs on each site. If the main site already has physical files at the network root, set its Delivery to Served by WordPress first: the web server answers a file in that folder on every domain of the network, ahead of each site's own.

On a single site the files are physical files at the site root unless you choose Served by WordPress under Delivery, which is the option to pick when that folder is not writable.

= Accented letters look wrong when I open llms.txt =

The file is fine. Your web server sends it without saying it is UTF-8, so the browser guesses another encoding.

* Set Delivery to Served by WordPress and generate again. WordPress sends the files as UTF-8.
* Or ask your host to add a UTF-8 charset to .txt files.

VigIA checks this each time you generate the files and warns you in the Delivery section.

= Which SEO plugins are supported for noindex detection? =

VigIA supports automatic noindex detection from: Yoast SEO, Rank Math, All in One SEO, SEOPress, The SEO Framework, and Native SEO NoIndexer.

= What is the Abilities API? =

The Abilities API is a new feature in WordPress 6.9 that allows plugins to expose their functionality in a standardized way. This enables AI agents, automation tools, and external systems to discover and use plugin features programmatically. VigIA implements 9 abilities for analytics, blocking, and robots.txt management.

= Do I need another plugin for the MCP server? =

Yes: the free [MCP Adapter](https://wordpress.org/plugins/mcp-adapter/) plugin, the official bridge between WordPress and MCP clients.

* The MCP server is off by default. Turn it on in **VigIA > Extras > MCP**.
* The same tab offers to install MCP Adapter when it is missing.
* The rest of VigIA works without it.

= How do I connect Claude Desktop? =

Save the JSON block from Quick Connect as `claude_desktop_config.json` in your **user** Library (this is not the system Library at the root of the disk):

* macOS: `~/Library/Application Support/Claude/claude_desktop_config.json`
* Windows: `%APPDATA%\Claude\claude_desktop_config.json`
* Linux: `~/.config/Claude/claude_desktop_config.json`

On macOS, the easiest way to reach the folder is to open Finder, press ⌘ Shift G, paste `~/Library/Application Support/Claude/` and hit Enter. On Windows, press Win+R and run `%APPDATA%\Claude`.

Important: **Claude Desktop only speaks stdio to local processes**, so the snippet does not connect directly to VigIA over HTTP. Instead it launches a small bridge package (`mcp-remote`) via `npx` that proxies the connection. This means you need [Node.js](https://nodejs.org/) installed on the machine. The first run downloads `mcp-remote` automatically; subsequent runs use the npm cache.

If you do not want to install Node.js, connect from Claude Code or Cursor instead — both speak HTTP MCP natively and do not need a bridge.

Restart Claude Desktop after saving the file. If the app boots with default preferences, the JSON is malformed — review the file or restore your backup. If Claude Desktop says the entry is "not a valid MCP server configuration", `npx` is not in its PATH; check that Node.js is installed and accessible to GUI apps.

If the file already exists with other content, see the next question.

= How do I add VigIA to an MCP config file that already exists? =

If your `claude_desktop_config.json` or `~/.cursor/mcp.json` already exists, do **not** paste the full Quick Connect block on top of it. Pasting on top discards everything else (preferences, other MCP servers) and the app will start with defaults.

**Always make a backup of the file first.** Then open it with any text editor that preserves JSON.

There are two scenarios.

**Scenario 1 — the file has content but no mcpServers block yet.**

This is common when you have used Claude Desktop before but never configured MCP servers. The file might look like this:

`{
  "preferences": {
    "menuBarEnabled": false,
    "...": "..."
  }
}`

Add `mcpServers` as a sibling property of `preferences`, separated by a comma. The result should be:

`{
  "preferences": {
    "menuBarEnabled": false,
    "...": "..."
  },
  "mcpServers": {
    "vigia-your-site-example": {
      "command": "npx",
      "args": [
        "-y",
        "mcp-remote",
        "https://your-site.example/wp-json/vigia/v1/mcp",
        "--header",
        "Authorization: Basic BASE64_OF_USER_AND_APP_PASSWORD"
      ]
    }
  }
}`

The order of `preferences` and `mcpServers` is not important, but the comma between them is required. Forgetting the comma makes the JSON invalid and Claude Desktop will start with default preferences.

**Scenario 2 — the file already has mcpServers with other servers.**

Add the VigIA entry inside the existing `mcpServers` object, separated from other entries by a comma:

`"mcpServers": {
  "other-server": {
    "...": "..."
  },
  "vigia-your-site-example": {
    "command": "npx",
    "args": [
      "-y",
      "mcp-remote",
      "https://your-site.example/wp-json/vigia/v1/mcp",
      "--header",
      "Authorization: Basic BASE64_OF_USER_AND_APP_PASSWORD"
    ]
  }
}`

For Cursor the entry is different — Cursor speaks HTTP MCP natively, so its block uses `type`, `url` and `headers` directly inside the server entry instead of the bridge command. The Quick Connect panel renders the right format for each client.

= Can I use an MCP client other than Claude Code, Cursor or Claude Desktop? =

Most MCP clients accept HTTP transport with a custom Authorization header. The Quick Connect panel exposes the two raw values you need — the server URL and the Authorization header — so you can drop them into whatever configuration format your client expects.

Browser-only assistants without an MCP client (AI Studio, ChatGPT web) cannot connect. They need a desktop or CLI client that speaks MCP over HTTP.

= What does JSON-LD do? =

JSON-LD (JavaScript Object Notation for Linked Data) is structured data that helps search engines and AI systems understand your site identity and content. VigIA generates two types of JSON-LD: Site Identity (WebSite + Organization/Person schema with social profiles) and AI Discovery (ReadAction pointers to your llms.txt and Markdown for Agents endpoints). This makes your AI-ready content discoverable through structured signals. Enable it in VigIA > Extras > JSON-LD.

== Screenshots ==

1. AI Visibility Analyzer with score, grade, and recommendations
2. Main analytics dashboard with charts and statistics
3. Timeline showing crawler activity over time
4. Top crawlers and most crawled pages tables
5. Recent activity log with filtering
6. Custom crawler configuration
7. Dashboard widget
8. Extras page - Robots.txt management and blocking
9. Extras page - Email alerts configuration
10. Extras page - LLMs.txt generator with content type selection
11. Extras page - Markdown for Agents configuration
12. Extras page - JSON-LD structured data configuration
13. Extras page - MCP server status, endpoint, client connection snippets and exposed abilities

== Changelog ==

= 2.8.9 =
The dashboard no longer mixes data from different periods, and the buttons below Recent activity take you to the start of the list. It also tells you when data cannot be loaded, and recognizes Cloudflare-AI-Search, the crawler of Cloudflare AI Search.

* Improved: Cloudflare-AI-Search is recognized. It is the crawler that Cloudflare uses when you turn on its AI Search for your site, so in Recent activity, in the robots.txt and User-Agent forms of the Extras page and in the list of crawlers, VigIA tells you that blocking it keeps that search from indexing your content.
* Improved: Recent activity says what VigIA cannot see. Only what reaches WordPress is logged, not what the server, a page cache or a CDN answers first, such as a physical robots.txt or llms.txt, so no visits does not mean nobody reads it.
* Improved: In the Extras page, the crawlers of the robots.txt and User-Agent forms are in alphabetical order, with your custom crawlers in their place.
* Fix: Picking a long period and, right after, a shorter one could leave the data of the long one under the short one in the figures, the charts and the tables, because the long one takes longer to answer. The comparison had the same problem.
* Fix: The buttons below Recent activity take you to the start of the list. The table was emptied while the next page loaded, which made the dashboard jump, and scrolling meanwhile left the new rows above the screen. The rows now stay, dimmed, until the new ones arrive. Reported by mianviru2.
* Fix: In Recent activity, going back to a page already seen while another one was loading ended up on the other one, two quick clicks on Next moved a single page, and the buttons lost the keyboard focus.
* Fix: When data could not be loaded, the tables, the list of crawlers of a page and the crawler filter stayed loading or empty, the figures and charts kept the previous period, and the button to export the filtered data stayed disabled. They now show the error, or no data, and you can try again.
* Fix: In the last rows of Recent activity, or when there were only a few, the actions menu was cut off. It now opens upwards when it does not fit below.
* Fix: The tooltips of the buttons to change page were always in English, except in Recent activity.
* Fix: The AI Visibility Score did not read the JSON-LD of a page when it was a list of objects, so it did not find its types. The score of those pages can change.
* Fix: In the LLMs tab, Last generated showed the time of the last attempt, even if it did not finish. It now shows when each file was written, llms.txt and llms-full.txt.
* Fix: The Extras and AI Visibility pages loaded all the data of the dashboard every time they were opened, without using it, and gave two JavaScript errors.

= 2.8.8 =
VigIA keeps its robots.txt rules unless Visibility blocks AI crawlers, so rules set aside until now may be back: review them in VigIA Extras. Adding a rule no longer reports success when nothing was saved, and the AI score points to Visibility for what it manages.

* Improved: With Visibility active, the AI Visibility Score sends you to Visibility to turn on llms.txt, llms-full.txt, Markdown for agents or Site Identity, as the Extras tabs already did. Until now it asked you to set them up in VigIA, also when Visibility was already generating them and that tab was disabled. Its note lists what Visibility generates and what neither plugin does, instead of always saying you have the complete stack.
* Improved: The score recognizes who is behind the site whatever its type (a person, a local business, an online store), not only a plain Organization, and counts the SearchAction, which goes inside the WebSite node and could never be found. The score of a homepage can go up.
* Improved: Where Visibility manages the robots.txt rules, the menu of each visit in Recent activity links to Visibility instead of offering to add a rule, and the MCP abilities that add or remove rules say why they cannot.
* Fix: With the robots.txt rules managed by Visibility, adding a Disallow from Recent activity said the crawler was blocked and saved nothing. The same menu did not see that some crawlers were already blocked, such as Meta-ExternalAgent and Omgili, whose name in robots.txt is not the one their visits are logged with.
* Fix: Anything written in the Additional directives of Visibility, even a Sitemap line, made VigIA take its own rules out of robots.txt, and nobody blocked those crawlers. VigIA now hands the rules over only when Visibility has Block AI crawlers on with at least one crawler selected. Behaviour change: if you use those directives without that block, the rules you had in VigIA are back in robots.txt. Review them in VigIA > Extras.
* Fix: When Visibility stopped managing the rules, the ones in VigIA did not go back into a physical robots.txt. They do now, also when you update a site where Visibility is active but no longer manages them. If you remove that block by hand, it stays out until you change a rule in VigIA, and a robots.txt with nothing to change is left untouched.
* Fix: On a multisite network with subdomains or mapped domains and a physical robots.txt, which Visibility does not write there, turning on its block on the main site removed the rules of VigIA from the file every site serves. An administrator of the main site without network rights could cause it, and could also have a physical llms.txt removed from the network root by turning on the one of Visibility. VigIA now keeps its rules in that robots.txt, and only a network administrator can have its llms.txt removed from the root.
* Fix: Any crawler named in the Additional directives of Visibility counted as blocked, even with an Allow, a Crawl-delay or a single folder, and the compliance report and the email alerts could accuse it of ignoring robots.txt. Only the ones kept out of the whole site count now.
* Fix: The score reads robots.txt by groups, as crawlers do. The crawlers that Visibility blocks, which share one group, came out as allowed and got all the points. The score of a site that blocks them goes down.
* Fix: In the JSON-LD tab, with Site Identity managed by Visibility, AI Discovery could not be changed even though its pointers were still added to the WebSite node of Visibility, and the preview showed an entity that VigIA does not print. With the .md addresses off, VigIA no longer announces them in its own WebSite node.
* Fix: A Disallow for Cohere Training Crawler used that name in robots.txt, which no crawler looks for. It is now written as cohere-training-data-crawler.
* Fix: Changing the period of the dashboard did not refresh Recent activity, which kept showing the visits of the previous one.
* Fix: With the rules managed by Visibility and llms.txt served by VigIA, the virtual robots.txt lost its reference to llms.txt. The score also said the llms.txt generator was set up when it never had been, and recommended the JSON-LD of VigIA for content pages, where it is not printed.

= 2.8.7 =
VigIA recognizes the AI crawlers Visibility can block from its 3.4.1, and the robots.txt compliance report no longer counts three of them as compliant while they keep visiting.

* Improved: 20 more AI crawlers are recognized, the ones Visibility can block in robots.txt from its 3.4.1 that VigIA did not know, among them KimiBot, MistralAI-Training, ElevenlabsCrawler, QwenBot and ExaSearchBot. Their visits show up in the statistics, and the compliance report can tell when one that is blocked still visits.
* Fix: The robots.txt compliance report listed Omgilibot, cohere-training-data-crawler and meta-externalagent as compliant even when they kept visiting, because VigIA logs their visits under another name or with other capitals.

= 2.8.6 =
Polish, Cyrillic, Arabic, Japanese and emoji characters stay whole in the llms.txt descriptions and in the Markdown version of a page.

* Fix: Characters whose UTF-8 encoding ends in the byte 0x85 (Polish ą, Cyrillic х, Arabic م, many Japanese characters, emoji such as ✅) were split in the llms.txt descriptions, in the description of the Markdown pages and in their inline code, which then were not valid UTF-8.

= 2.8.5 =
With Visibility 3.2.4 or later, the home page carries a single WebSite node, the one Visibility prints with its site name, and the AI Discovery pointers of VigIA go into it.

* Improved: The AI Discovery pointers (llms.txt, llms-full.txt and Markdown for agents) now go into the WebSite node that Visibility prints, without repeating the ones Visibility already announces for what it serves itself. That includes a site where Visibility prints its own Site Identity: until now VigIA stepped back with all of its JSON-LD there, and the pointers were lost.
* Fix: With Visibility 3.2.4 or later, which prints a WebSite node on the home page with a site name of its own, earlier versions of VigIA printed a second one with the same identifier and the site title as its name. On the home page Visibility then left its own out, so the site name set there never reached it, and with the JSON-LD output page set to another page the same node had two names. VigIA now leaves the WebSite to Visibility whenever Visibility prints it, and Site Identity prints only the Organization or Person, which that WebSite names as its publisher. The JSON-LD tab says so, and its preview leaves the WebSite out. Behaviour change: to keep the WebSite of VigIA, turn the WebSite off in Visibility, or return false from the `vigia_defer_emission_to_visibility` filter for the new `website` signal.

= 2.8.4 =
Keeps caches in front of the site that follow Cache-Control from showing people the Markdown version of a page when an AI agent asked for it first, or from passing on cookies set by other plugins. Purge that cache after updating.

* Fix: A page asked for with an Accept: text/markdown header, which is how some AI agents ask for the Markdown version, now gets that Markdown as private, so caches in front of the site that follow Cache-Control no longer store it. Some hosting caches keep one copy per address and ignore the Vary: Accept that VigIA sends, and when an agent was the first to visit a page they served the Markdown to people too. Copies they already stored stay until they expire, so purge that cache after updating. The agent may still reuse its copy for an hour. The .md addresses only ever answer Markdown and stay cacheable, and with crawler blocks configured both stay private, as before. Behaviour change: this Markdown is no longer served from a shared cache, so more of these requests reach the site. A cache that also ignores Cache-Control needs a rule of its own.
* Fix: When another plugin had already given the response a cookie, as a store or a consent banner does when it opens its session, the .md addresses and the llms.txt and llms-full.txt files served by WordPress still went out as public for an hour, so a cache in front of the site could keep that cookie and hand it to the next visitor. In that case they now go out as private, still reusable by the browser for an hour, and the cookie is left as it was. On a site where a plugin sets a cookie on every visit, caches that follow Cache-Control no longer keep these files.

= 2.8.3 =
Fixes the visitor address behind proxies that add a port, keeps the network root files for network administrators, warns when the server sends llms.txt without UTF-8, closes an MCP window left by updates from 2.7, and fixes formatting in llms-full.txt.

* Improved: The Delivery section of llms.txt warns when the web server sends the physical files without saying they are UTF-8. Browsers and some AI tools then show accented letters as odd symbols, although the file is correct. VigIA asks the server each time the files are generated from the admin, proposes Served by WordPress, which sends them as UTF-8, and says so when it could not ask.
* Fix: On hosts whose proxy writes the port next to the visitor address in X-Forwarded-For or X-Real-IP (Azure App Service does, as 203.0.113.7:51234 or [2001:db8::1]:443), the block list and the visit log saw the address of the proxy, so a visitor blocked by IP was never matched there. VigIA now drops that port before reading the address. Reported by kta1kri.
* Fix: A site updated from 2.7.x or earlier counted the MCP switch as on until somebody opened wp-admin, and since 2.8.1 that also let the abilities answer on the core REST route during that time. The switch is now decided on its first read, wherever it happens: on only where a client had been connected (the VigIA MCP application password), off everywhere else.
* Fix: On a multisite network, an administrator of the main site who is not a network administrator could change the robots.txt, llms.txt and llms-full.txt at the network root, which every site of the network serves. Those changes now need a network administrator: the AI crawler rules when there is a physical robots.txt at the root, and the llms settings when the files are at the root or would be. Each site keeps its own rules and its own files served by WordPress, and blocking crawlers is unaffected.
* Fix: In llms-full.txt, a line break no longer starts a bold run and an image no longer starts an italic one, a line break without a new line after it no longer glues two lines together, and a heading written right after other text now goes on a line of its own.
* Fix: Code cleanup. The robots.txt compliance query is now prepared as a single statement, and the remaining database suppressions say why on their own line. What the query returns does not change.

= 2.8.2 =
Blocking by IP can no longer be bypassed with a forged proxy header, and the visit log no longer takes the visitor address from headers that anybody can send.

* Improved: New `vigia_trusted_proxies` filter, to declare the addresses or ranges of a load balancer, or of a CDN other than Cloudflare, that sits in front of the site, so VigIA reads the visitor from its X-Forwarded-For header. Declaring a proxy stops VigIA from trusting the site's own network on its own, so list every proxy in front of PHP, a local one included. Add the filter from a plugin or a must-use plugin: the block list runs before the theme is loaded.
* Fix: A visitor blocked by IP got the page back by sending an X-Forwarded-For, CF-Connecting-IP or X-Real-IP header with any other address, and any visitor could write the address they wanted into the visit log. VigIA now uses the address of the connection. It believes CF-Connecting-IP only from Cloudflare's published ranges, and X-Forwarded-For or X-Real-IP only from a proxy on the site's own network or a declared one, reading the visitor from the end of the header, which is the part that proxy writes. Reported by kta1kri.
* Fix: Behaviour change that comes with the previous fix: behind a CDN other than Cloudflare, a load balancer with a public address, or a proxy with a public address between Cloudflare and the site, the visit log and the block list now see the address of that proxy until it is declared with the new filter. Visits already logged keep the address they were saved with.
* Fix: A blocked IPv6 address written differently from the way the server reports it (upper case, leading zeros) never matched, and neither did an IPv4 address that reached the site written as IPv6.

= 2.8.1 =
The MCP switch now governs the VigIA abilities on every channel, not only the endpoint of this plugin, the nine abilities are now listed in the WordPress abilities directory, and two of them no longer fail when a client sends no parameters.

* Improved: The MCP switch now governs the nine VigIA abilities on every channel. With the server off they reject every call, whichever way it arrives. Behaviour change: until now the switch closed only the endpoint of this plugin, and an ability stayed callable through an MCP server that another plugin runs.
* Improved: New `vigia_abilities_require_mcp_switch` filter, to untie the abilities from the switch on a site that reaches them through the core REST route and wants nothing to do with MCP. Capability checks are not affected by it.
* Improved: The nine abilities declare the `public` meta flag, so they show up in the WordPress abilities directory at `/wp-abilities/v1/abilities`, which WordPress 7.1 turns into the canonical way for an agent to find them. Listing is not calling: a call still needs `manage_options`, and the four write abilities still go through `vigia_can_write_via_abilities`. Note that the directory answers any logged-in user, so a subscriber can read the list and the input schemas. The flag is also what the MCP Adapter falls back on when an ability says nothing about MCP, so the nine are now served by the adapter's own default server with nothing to tick anywhere, and that server does not apply the `vigia_mcp_transport_capability` filter, which only covers the server VigIA registers itself.
* Fix: Two abilities, `vigia/get-blocked-items` and `vigia/get-robots-rules`, refused a call that carried an empty object of arguments, which is what an MCP client sends for a tool that takes no parameters. They declared an empty input schema, and WordPress answers `ability_missing_input_schema` when the schema is empty and the input is not null (measured on WordPress 7.1.4). They now declare an object schema with no properties.

= 2.8.0 =
The MCP server is now off by default and runs on the free MCP Adapter plugin, which VigIA no longer bundles, so the package is half the size. Where an AI client was already connected it stays on, and VigIA tells you if MCP Adapter has to be installed.

* New: The MCP server has a switch, in VigIA > Extras > MCP, and it is off by default. Until now its endpoint was registered on every site running WordPress 6.9 or later, whether or not anybody had connected an AI client. Turn it on only if you use it.
* New: The MCP tab says which MCP Adapter the server runs on, with its version, and offers to install or activate the MCP Adapter plugin when the site does not have it. Its status now reports whether the endpoint is really registered, not whether the adapter could be loaded.
* Improved: VigIA no longer bundles the MCP Adapter. The server runs on the official MCP Adapter plugin, free on WordPress.org, which is how its authors now ask plugins to use it, or on the copy that another active plugin already runs. The package goes from 293 files to 35 and its zip from 747 KB to 389 KB.
* Improved: On update, a site where an AI client had been connected (one with the `VigIA MCP` Application Password) keeps the server on. If no MCP Adapter is running there, a notice on the dashboard says so, and the server is back as soon as the MCP Adapter plugin is installed and active. On every other site the server is switched off.
* Improved: VigIA no longer starts the adapter itself, so the adapter's own default server (`/wp-json/mcp/mcp-adapter-default-server`) is only there when the MCP Adapter plugin or another plugin starts it.
* Improved: Quick Connect names the MCP server after the site (for example `vigia-example-com`) instead of a fixed `vigia`, so several sites with VigIA can be connected from the same client. Connections already set up keep working: the name only lives in the client.
* Improved: The MCP tab points to the Authorization header test of Site Health for the client that answers 401.
* Fix: The safe merger wrote every site as `vigia`, so merging a second site into a Cursor or Claude Desktop config replaced the first one. Each site now goes in under its own name, and an old `vigia` entry is only replaced when it points at this same site.
* Fix: Saving the JSON-LD settings, or running the AI Visibility analysis, ended in a fatal error on PHP 8 when a URL field arrived as a list instead of a text. Only an administrator could cause it, on their own request.
* Fix: Deleting the plugin with its data left the MCP read-only setting and the stored version number in the database.

For older changelog entries, please check the [changelog.txt](https://plugins.svn.wordpress.org/vigia/trunk/changelog.txt) file

== Upgrade Notice ==

= 2.8.9 =
The dashboard no longer mixes data from different periods, and the buttons below Recent activity take you to the start of the list. It also tells you when data cannot be loaded, and recognizes Cloudflare-AI-Search, the crawler of Cloudflare AI Search.

== Support ==

Need private support or custom development?

Do you need one-on-one help, priority troubleshooting, or a custom feature, integration, or tweak built specifically for your site? I offer private support and custom development. Just [contact me](mailto:vigia@ayudawp.com) and tell me what you need.

Need help or have suggestions?

* [Official website](https://servicios.ayudawp.com)
* [WordPress support forum](https://wordpress.org/support/plugin/vigia/)
* [YouTube channel](https://www.youtube.com/AyudaWordPressES)
* [Documentation and tutorials](https://ayudawp.com)

Love the plugin? Please leave us a 5-star review and help spread the word!

== About AyudaWP ==

We are specialists in WordPress security, SEO, AI and performance optimization plugins. We create tools that solve real problems for WordPress site owners while maintaining the highest coding standards and accessibility requirements.