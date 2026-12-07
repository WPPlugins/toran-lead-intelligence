<?php
/**
 * Plugin Name: Toran - WhatsApp Chat Button, AI Chat Widget & Lead Capture
 * Plugin URI: https://toranhq.com/guides/whatsapp-widget-wordpress
 * Description: Free WhatsApp chat button and click-to-chat widget. WhatsApp, Email, Phone and SMS work with no account. A free Toran account adds AI replies and lead capture.
 * Version: 1.1.4
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Author: Toran
 * Author URI: https://toranhq.com
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: toran-lead-intelligence
 * Domain Path: /languages
 * 
 * This plugin is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 2 of the License, or
 * any later version.
 * 
 * This plugin is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 * 
 * IMPORTANT: This plugin connects to Toran's proprietary SaaS platform.
 * The Toran service, API, and premium features are NOT open source and
 * remain the proprietary intellectual property of Toran.
 *
 * The built ZIP is also served from the dashboard at /downloads/toran-lead-intelligence.zip
 * so dashboard users get the same plugin WP.org users get.
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

// Define constants
define('TORAN_VERSION', '1.1.4');
define('TORAN_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('TORAN_PLUGIN_URL', plugin_dir_url(__FILE__));
define('TORAN_PLUGIN_BASENAME', plugin_basename(__FILE__));

/**
 * Centralized source-of-truth for `toran_widget_settings` defaults.
 *
 * Used by BOTH:
 *   - toran_activate()       — sets initial values on fresh install
 *   - toran_maybe_migrate()  — backfills missing keys on plugin update
 *
 * Why a function (not a top-level array): WordPress loads this file on
 * every request; a function defers the array build to the call sites
 * that actually need it, avoiding work on requests that just need
 * TORAN_VERSION or TORAN_PLUGIN_DIR.
 *
 * Adding a new default key here is the ONLY change needed to ship a
 * new setting in a future plugin version — the migration handler
 * automatically wp_parse_args()s it into every existing install on
 * the next page request after upgrade.
 *
 * @return array<string, mixed> Default values for the toran_widget_settings option.
 */
function toran_get_default_settings() {
    return array(
        'enabled'          => true,
        'position'         => 'bottom-right',
        'color'            => '#25D366',
        'bubble_text'      => 'Need help?',
        'cta'              => 'Get in touch',
        'show_desktop'     => true,
        'show_mobile'      => true,
        'show_pages'       => true,
        'show_posts'       => true,
        'show_homepage'    => true,
        'woo_enabled'      => true,
        'woo_cart_enabled' => true,
        // Local channel values — each is independent. Any combination can be
        // configured simultaneously. A channel is active when its value is non-empty.
        'channel_whatsapp' => '',
        'channel_email'    => '',
        'channel_phone'    => '',
        'channel_sms'      => '',
        'show_cta'         => true,
    );
}

/**
 * Build a list of locally-configured channels from settings.
 *
 * Each of WhatsApp, Email, Phone, SMS is independent — a channel is "configured"
 * when its corresponding *_value setting is non-empty. Phone-like channels are
 * normalised to digits + leading + and validated for E.164 length (7-15 digits).
 *
 * Used by both the front-end widget loader (class-toran-widget.php) and the
 * CDN publish flow (toran_publish_config_to_cdn below) so they always agree
 * on the channel list.
 *
 * @param array $settings Raw settings array from get_option('toran_widget_settings').
 * @return array<int, array{id:string,type:string,value:string,label:string,enabled:bool}>
 */
function toran_build_channels_from_settings($settings) {
    if (!is_array($settings)) {
        return [];
    }

    $channel_specs = [
        'whatsapp' => ['field' => 'channel_whatsapp', 'label' => 'WhatsApp', 'phone_like' => true],
        'email'    => ['field' => 'channel_email',    'label' => 'Email',    'phone_like' => false],
        'phone'    => ['field' => 'channel_phone',    'label' => 'Phone',    'phone_like' => true],
        'sms'      => ['field' => 'channel_sms',      'label' => 'SMS',      'phone_like' => true],
    ];

    $channels = [];

    foreach ($channel_specs as $type => $spec) {
        $raw = isset($settings[$spec['field']]) ? trim((string) $settings[$spec['field']]) : '';
        if ($raw === '') {
            continue;
        }

        if ($spec['phone_like']) {
            // Strip everything but digits and +
            $value = preg_replace('/[^0-9+]/', '', $raw);
            // E.164 normalisation: keep at most a single leading + (drop any others
            // mid-string — those are user typos, e.g. "+1+800+1234567")
            $has_leading_plus = strpos($value, '+') === 0;
            $value = ($has_leading_plus ? '+' : '') . str_replace('+', '', $value);
            $digits = preg_replace('/[^0-9]/', '', $value);
            if (strlen($digits) < 7 || strlen($digits) > 15) {
                continue; // Invalid phone-style value — skip rather than ship broken link
            }
        } else {
            // Email — already sanitised at save time via sanitize_email()
            $value = $raw;
        }

        if ($value === '') {
            continue;
        }

        $channels[] = [
            'id'      => 'wp_chan_' . $type,
            'type'    => $type,
            'value'   => $value,
            'label'   => $spec['label'],
            'enabled' => true,
        ];
    }

    return $channels;
}

/**
 * Inline-onclick JS that opens the Toran chat widget.
 *
 * The widget mounts into #toran-widget-root with an OPEN shadow root (see
 * src/widget-loader.tsx) exposing a [data-toran-launcher] button; clicking it
 * opens the chat panel. We drive that launcher button directly rather than a
 * window.* API because the already-deployed CDN widget exposes no public
 * open() method — this keeps the shortcode / WooCommerce buttons working
 * against the live widget with NO widget-bundle change or CDN deploy.
 *
 * Opens the widget; it does NOT pre-fill a message. Delivering a prefill
 * would require capture-path changes shipped in the CDN bundle (out of scope
 * for the plugin). If the widget isn't on the page (suppressed / hidden), the
 * guard makes the click a no-op.
 *
 * Contract points kept in lockstep with src/widget-loader.tsx:
 *   #toran-widget-root      — the shadow host (MOUNT_POINT_ID)
 *   [data-toran-launcher]   — the launcher button inside the shadow root
 *
 * @return string JS for an onclick attribute value. Caller MUST esc_attr() it.
 */
function toran_widget_open_onclick() {
    return "var t=document.getElementById('toran-widget-root');"
         . "var b=t&&t.shadowRoot?t.shadowRoot.querySelector('[data-toran-launcher]'):null;"
         . "if(b){b.click();}";
}

/**
 * Generate a proper UUID (v4) for widget ID with wp_anon_ prefix
 * PHP 7+ compatible version
 * Format: wp_anon_XXXXXXXX-XXXX-4XXX-XXXX-XXXXXXXXXXXX
 */
function toran_generate_uuid() {
    $data = random_bytes(16);
    $data[6] = chr(ord($data[6]) & 0x0f | 0x40); // Set version to 0100
    $data[8] = chr(ord($data[8]) & 0x3f | 0x80); // Set bits to 10

    $uuid = sprintf(
        '%08s-%04s-%04s-%04s-%012s',
        bin2hex(substr($data, 0, 4)),
        bin2hex(substr($data, 4, 2)),
        bin2hex(substr($data, 6, 2)),
        bin2hex(substr($data, 8, 2)),
        bin2hex(substr($data, 10, 6))
    );

    return 'wp_anon_' . $uuid;
}

/**
 * Activation Hook: Generate anonymous widget ID
 *
 * Uses add_option() for atomic creation to prevent race conditions.
 */
function toran_activate() {
    // Generate anonymous widget ID if not already set (atomic operation)
    // Use proper UUID v4 format with wp_anon_ prefix for Supabase compatibility
    $temp_id = toran_generate_uuid();
    add_option('toran_widget_id', $temp_id);
    add_option('toran_widget_type', 'anonymous');
    add_option('toran_widget_activated_at', current_time('mysql'));

    // Generate per-widget auth key for secure communication with Toran API
    // Stored locally, sent as X-Toran-Key header. Server stores SHA-256 hash.
    add_option('toran_auth_key', bin2hex(random_bytes(32)));
    
    // Set default settings from the centralized source-of-truth function.
    // Same call site used by toran_maybe_migrate() so a new default key is
    // automatically backfilled into existing installs on the next request
    // after a plugin upgrade.
    add_option('toran_widget_settings', toran_get_default_settings());

    // Review-ask bookkeeping (1.1.0). Created here so the counters exist with
    // predictable autoload from day one — they are read on front-end page
    // loads, so they belong in the autoloaded options cache rather than
    // costing a query per request. Upgrading installs simply start counting
    // from zero on their first front-end render after the update.
    add_option('toran_widget_served_days', 0);
    add_option('toran_widget_served_last_day', '');
    add_option('toran_review_ask_state', array());

    // Create analytics table
    require_once TORAN_PLUGIN_DIR . 'includes/class-toran-analytics.php';
    Toran_Analytics::create_table();

    // Per WP.org Guideline 7, we do NOT contact external services during activation.
    // The widget renders from inline PHP config until the user saves settings for the
    // first time, which triggers toran_publish_config_to_cdn() (implicit consent by action).
}
register_activation_hook(__FILE__, 'toran_activate');

/**
 * Initialize Plugin
 */
function toran_init() {
    // WP 4.6+ auto-loads translations from the /languages directory by plugin slug.
    // No explicit load_plugin_textdomain() call is needed when the slug matches the text domain.

    // Load includes
    require_once TORAN_PLUGIN_DIR . 'includes/class-toran-settings.php';
    require_once TORAN_PLUGIN_DIR . 'includes/class-toran-widget.php';
    require_once TORAN_PLUGIN_DIR . 'includes/class-toran-analytics.php';
    require_once TORAN_PLUGIN_DIR . 'includes/class-toran-review-ask.php';
    Toran_Review_Ask::init();
    
    // WooCommerce integration (only if WooCommerce is active)
    if (class_exists('WooCommerce')) {
        require_once TORAN_PLUGIN_DIR . 'includes/class-toran-woocommerce.php';
    }
}
add_action('plugins_loaded', 'toran_init');

/**
 * Plugin update migration handler — runs on every page request, dispatches
 * version-specific migrations and backfills missing default keys.
 *
 * Why this exists (one-way door, shipped in 1.0.0):
 *   WordPress does NOT run the activation hook on plugin updates — only on
 *   first install + manual reactivate. That means `add_option(...)` calls
 *   in toran_activate() are intentionally no-ops on update (add_option
 *   never overwrites existing values). Any default key added in a future
 *   1.0.1+ release would therefore be missing from `get_option('toran_widget_settings')`
 *   on every already-installed site.
 *
 *   Plugin code reads via `$settings['x'] ?? 'fallback'`, which is fine
 *   for cosmetic defaults — but breaks for permission flags, new behavior
 *   gates, or values whose absence has security implications. We need a
 *   reliable backfill mechanism BEFORE we ship the first update.
 *
 *   This handler is no-op-equivalent at 1.0.0 (no version differences, no
 *   missing keys). It's pure scaffolding so 1.0.1+ updates can rely on it.
 *   Pattern is standard for mature WordPress plugins (Yoast, Akismet,
 *   Wordfence all do this — search their codebases for "maybe_migrate"
 *   or "version_compare" on plugins_loaded).
 *
 * Behavior:
 *   1. Fast path: stored version === current AND no missing default keys → return.
 *      Skips the wp_options writes on every request after migration completes.
 *   2. Version-specific dispatcher: empty today, populated by future releases.
 *   3. Backfill: wp_parse_args() right-merges — existing keys win, missing
 *      keys filled from defaults. Idempotent.
 *   4. Bump stored version so subsequent requests hit the fast path.
 *
 * Hooked at priority 5 (before toran_init at default 10) so migrations
 * complete before any code that reads toran_widget_settings runs in the
 * same request — eliminates a fresh-from-upgrade race.
 */
function toran_maybe_migrate() {
    $stored = get_option('toran_db_version', null);
    $current_settings = get_option('toran_widget_settings', array());
    $defaults = toran_get_default_settings();

    // Fast path: settled state, nothing to do.
    $missing_keys = is_array($current_settings)
        ? array_diff_key($defaults, $current_settings)
        : $defaults; // Non-array stored value → treat ALL keys as missing
    if ($stored === TORAN_VERSION && empty($missing_keys)) {
        return;
    }

    // Version-specific migration dispatcher. Still empty at 1.1.0: the review
    // -ask release added no keys to toran_widget_settings and no schema
    // change. Its three new options are standalone and read through
    // get_option() defaults, so an upgraded install needs no backfill — it
    // just starts counting render days from zero.
    //
    // Future shape, when a release ships a new schema or data transformation:
    //
    //     if ($stored !== null && version_compare($stored, '1.2.0', '<')) {
    //         toran_migrate_to_1_2_0(); // adds new key with computed default,
    //                                    // transforms existing data, etc.
    //     }
    //
    // Database schema migrations (dbDelta) would also be invoked from here,
    // not from the activation hook — same reason (activation doesn't fire
    // on update). Toran_Analytics::create_table() is dbDelta-safe so re-
    // invoking it on every version bump is the right call when the schema
    // changes.
    if ($stored !== null && $stored !== TORAN_VERSION) {
        // Per-version migrations land here. No-op at 1.0.0.
    }

    // Backfill missing default keys via wp_parse_args (right-merge).
    // Skipped when current_settings is non-array (corrupt state) — we
    // overwrite with defaults wholesale below by treating the value as
    // empty and re-saving defaults.
    if (!empty($missing_keys)) {
        $merged = is_array($current_settings)
            ? wp_parse_args($current_settings, $defaults)
            : $defaults;
        update_option('toran_widget_settings', $merged);
    }

    // Bump stored version to mark migration complete. Subsequent requests
    // hit the fast path until a future plugin update shifts TORAN_VERSION.
    if ($stored !== TORAN_VERSION) {
        update_option('toran_db_version', TORAN_VERSION);
    }
}
add_action('plugins_loaded', 'toran_maybe_migrate', 5);

/**
 * Publish widget config to Toran CDN whenever settings are saved.
 *
 * Fires on the `updated_option` hook for `toran_widget_settings`.
 * Sends the config to the save-wp-widget edge function which:
 * 1. Upserts the widget row in the Toran database
 * 2. Publishes the config JSON to the CDN
 *
 * This makes WP anonymous widgets load from CDN like every other widget,
 * eliminating the dependency on the inline PHP config fallback.
 *
 * Failures are non-blocking — the widget still works via the inline
 * config path if the CDN publish fails.
 */
function toran_publish_config_to_cdn( $option, $old_value, $value ) {
    if ( $option !== 'toran_widget_settings' ) {
        return;
    }

    // Only publish for anonymous widgets (connected widgets use the dashboard)
    if ( get_option( 'toran_widget_type' ) !== 'anonymous' ) {
        return;
    }

    $widget_id = get_option( 'toran_widget_id', '' );
    if ( empty( $widget_id ) || strpos( $widget_id, 'wp_anon_' ) !== 0 ) {
        return;
    }

    $auth_key = get_option( 'toran_auth_key', '' );
    // Regenerate if missing OR malformed/short. The
    // save-wp-widget edge function requires authKey.length >= 32, and
    // activation generates 32 random bytes → 64 hex chars. Anything shorter
    // is corrupt (manual edit, partial DB restore, plugin downgrade from a
    // version that used a different format). Without this length check,
    // a truncated key would silently fail every CDN publish with a 401 and
    // no recovery path. `strlen` is byte-safe on the hex string by design.
    if ( empty( $auth_key ) || strlen( $auth_key ) < 64 ) {
        $auth_key = bin2hex( random_bytes( 32 ) );
        update_option( 'toran_auth_key', $auth_key );
    }

    $settings = is_array( $value ) ? $value : [];

    // Build the channel list — shared helper so widget render and CDN publish
    // produce byte-identical channel arrays. Multi-channel: any combination of
    // WhatsApp/Email/Phone/SMS can be active.
    $channels = toran_build_channels_from_settings( $settings );
    $show_cta = isset( $settings['show_cta'] ) ? (bool) $settings['show_cta'] : true;

    $config = [
        'brandColor'     => $settings['color'] ?? '#25D366',
        'position'       => strpos( $settings['position'] ?? '', 'left' ) !== false ? 'left' : 'right',
        'ctaText'        => $show_cta ? ( $settings['cta'] ?? 'Get in touch' ) : '',
        'welcomeMessage' => $settings['bubble_text'] ?? 'Need help?',
        'channels'       => $channels,
        'composeMode'    => ! empty( $channels ),
        'behavior'       => [
            'triggerType'   => 'immediate',
            'delaySeconds'  => 0,
            'scrollPercent' => 0,
            'openByDefault' => false,
        ],
        'siteUrl' => home_url( '/' ),
    ];

    $endpoint = 'https://xtksrapwejohwwldyrru.supabase.co/functions/v1/save-wp-widget';

    // Blocking call (5s timeout) so we can report success/failure to the admin
    $response = wp_remote_post( $endpoint, [
        'headers'  => [
            'Content-Type' => 'application/json',
            'X-Toran-Key'  => $auth_key,
        ],
        'body'     => wp_json_encode( [
            'widget_id' => $widget_id,
            'config'    => $config,
        ] ),
        'timeout'  => 5,
        'blocking' => true,
    ] );

    // Store publish status for admin notice (transient expires in 60s)
    if ( is_wp_error( $response ) ) {
        set_transient( 'toran_publish_error', $response->get_error_message(), 60 );
        delete_transient( 'toran_publish_success' );
    } elseif ( wp_remote_retrieve_response_code( $response ) >= 400 ) {
        $body = wp_remote_retrieve_body( $response );
        $msg  = 'HTTP ' . wp_remote_retrieve_response_code( $response );
        if ( $body ) {
            $decoded = json_decode( $body, true );
            if ( isset( $decoded['error'] ) ) {
                $msg .= ': ' . sanitize_text_field( $decoded['error'] );
            }
        }
        set_transient( 'toran_publish_error', $msg, 60 );
        delete_transient( 'toran_publish_success' );
    } else {
        set_transient( 'toran_publish_success', true, 60 );
        delete_transient( 'toran_publish_error' );
    }
}
add_action( 'updated_option', 'toran_publish_config_to_cdn', 10, 3 );

/**
 * Show admin notice for CDN publish status.
 */
function toran_admin_publish_notices() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }

    $error = get_transient( 'toran_publish_error' );
    if ( $error ) {
        printf(
            '<div class="notice notice-warning is-dismissible"><p><strong>Toran:</strong> %s</p></div>',
            sprintf(
                /* translators: %s: error message */
                esc_html__( 'Widget sync failed - your widget still works but may show stale settings until the next successful sync. Error: %s', 'toran-lead-intelligence' ),
                esc_html( $error )
            )
        );
        delete_transient( 'toran_publish_error' );
    }

    $success = get_transient( 'toran_publish_success' );
    if ( $success ) {
        echo '<div class="notice notice-success is-dismissible"><p><strong>Toran:</strong> ';
        esc_html_e( 'Widget settings synced to CDN successfully.', 'toran-lead-intelligence' );
        echo '</p></div>';
        delete_transient( 'toran_publish_success' );
    }
}
add_action( 'admin_notices', 'toran_admin_publish_notices' );
