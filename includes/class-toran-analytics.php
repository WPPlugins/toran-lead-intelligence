<?php
/**
 * Toran Analytics Tracking Logic
 * 
 */

if (!defined('ABSPATH')) {
    exit;
}

class Toran_Analytics {

    public static function init() {
        add_action('wp_ajax_toran_track', [__CLASS__, 'track_event']);
        add_action('wp_ajax_nopriv_toran_track', [__CLASS__, 'track_event']);
    }

    /**
     * The per-site secret mixed into every IP hash.
     *
     * An UNSALTED SHA-256 of an IP address is not anonymous: the whole IPv4
     * space is about 4.3 billion values, so anyone holding the table can hash
     * every address and recover the originals in minutes. Mixing in a random
     * 256-bit value that exists only in this site's own database makes that
     * attack useless to anyone who obtains the table alone.
     *
     * Created on first use so existing installs pick it up without a migration.
     * Deleted by uninstall.php with the rest of the plugin's options.
     */
    private static function ip_salt() {
        $salt = get_option('toran_ip_salt', '');
        if (!is_string($salt) || $salt === '') {
            $salt = bin2hex(random_bytes(32));
            // add_option() returns false if another request created it first;
            // re-read so concurrent requests agree on one salt.
            if (!add_option('toran_ip_salt', $salt, '', false)) {
                $salt = get_option('toran_ip_salt', $salt);
            }
        }
        return $salt;
    }

    /**
     * Pseudonymise a visitor IP for storage.
     *
     * This is pseudonymisation, not anonymisation: this site holds the salt,
     * so this site could still re-derive a hash for an address it already
     * suspects. It stops the raw address being kept and stops the stored value
     * being reversed by anyone who does not have the salt. The listing copy
     * says exactly that and claims nothing more.
     */
    private static function hash_ip($remote_ip) {
        return hash('sha256', self::ip_salt() . '|' . $remote_ip);
    }

    /**
     * Create analytics table
     * 
     * Verifies the table was actually created
     */
    public static function create_table() {
        global $wpdb;
        $table_name = $wpdb->prefix . 'toran_analytics';
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE IF NOT EXISTS `{$table_name}` (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            widget_id varchar(50) NOT NULL,
            event_type varchar(20) NOT NULL,
            event_data longtext,
            user_ip varchar(64) NOT NULL,
            page_url varchar(2048),
            page_title varchar(500),
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_widget_id (widget_id),
            KEY idx_event_type (event_type),
            KEY idx_created_at (created_at)
        ) $charset_collate;";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
        
        // Verify the analytics schema is in place after dbDelta.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- Activation-time existence check against plugin-owned table; caching is not applicable.
        if ($wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_name ) ) != $table_name) {
            if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Guarded by WP_DEBUG.
                error_log( '[Toran] Analytics schema init failed at activation.' );
            }
            return false;
        }
        
        // Store database version for future migrations
        update_option('toran_db_version', '1.0.0');
        return true;
    }

    /**
     * Track event (AJAX endpoint)
     * 
     * Rate limited, with input validation and error handling
     */
    public static function track_event() {
        check_ajax_referer('toran_analytics', 'nonce');

        global $wpdb;
        $table = $wpdb->prefix . 'toran_analytics';
        
        // Rate limiting — 20 events per 60s per IP.
        // Uses a paired "window start" transient so the counter's TTL reflects
        // time remaining in the window, not a fresh 60s on every increment
        // (otherwise an attacker pacing at 19/min would never let the window expire).
        //
        // The bucket key is derived from the SALTED IP hash, never from the raw
        // address: a transient name is stored in wp_options like any other row,
        // and an md5 of a bare IP in that name would be a reversible record of
        // who visited. Truncated to 32 hex characters purely to keep the option
        // name short.
        $remote_ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : 'unknown';
        $ip_hash_storage = self::hash_ip($remote_ip);
        $rate_key = 'toran_rate_' . substr($ip_hash_storage, 0, 32);
        $window_start = get_transient($rate_key . '_start');
        $count = (int) get_transient($rate_key);

        if ($count >= 20) {
            wp_send_json_error(['message' => 'Rate limit exceeded'], 429);
            wp_die();
        }

        if (!$window_start) {
            set_transient($rate_key . '_start', time(), 60);
            set_transient($rate_key, 1, 60);
        } else {
            $elapsed   = time() - (int) $window_start;
            $remaining = max(1, 60 - $elapsed);
            set_transient($rate_key, $count + 1, $remaining);
        }
        
        // ADDED: Validate inputs
        $widget_id = isset($_POST['widget_id']) ? sanitize_text_field(wp_unslash($_POST['widget_id'])) : '';
        $event_type = isset($_POST['event_type']) ? sanitize_text_field(wp_unslash($_POST['event_type'])) : '';
        $page_url = isset($_POST['page_url']) ? esc_url_raw(wp_unslash($_POST['page_url'])) : '';
        $page_title = isset($_POST['page_title']) ? sanitize_text_field(wp_unslash($_POST['page_title'])) : '';
        
        // Validate event type against whitelist
        $allowed_events = ['impression', 'click'];
        if (!in_array($event_type, $allowed_events, true)) {
            wp_send_json_error(['message' => 'Invalid event type'], 400);
            wp_die();
        }
        
        // Validate widget ID format and length
        if (empty($widget_id) || strlen($widget_id) > 50) {
            wp_send_json_error(['message' => 'Invalid widget ID'], 400);
            wp_die();
        }
        
        // Truncate long values to prevent database errors
        $page_url = mb_substr($page_url, 0, 2048);
        $page_title = mb_substr($page_title, 0, 500);

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Write to plugin-owned event table; caching not applicable to inserts.
        $wpdb->insert($table, [
            'widget_id' => $widget_id,
            'event_type' => $event_type,
            'user_ip' => $ip_hash_storage,
            'page_url' => $page_url,
            'page_title' => $page_title,
        ]);

        wp_send_json_success();
    }

    /**
     * Render analytics dashboard
     * 
     * Cached to prevent slow queries
     */
    public static function render_dashboard($widget_id, $widget_type) {
        global $wpdb;
        $table = $wpdb->prefix . 'toran_analytics';
        
        // ADDED: Cache results for 5 minutes
        $cache_key = 'toran_stats_' . $widget_id;
        $cached = get_transient($cache_key);
        
        if ($cached !== false) {
            $impressions = $cached['impressions'];
            $clicks      = $cached['clicks'];
            $ctr         = $cached['ctr'];
        } else {
            // Query database
            $start_date = gmdate('Y-m-d', strtotime('-30 days'));

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned analytics table; result is wrapped in a 5-minute transient (set below).
            $impressions = $wpdb->get_var( $wpdb->prepare(
                'SELECT COUNT(*) FROM %i WHERE widget_id = %s AND event_type = %s AND created_at >= %s',
                $table, $widget_id, 'impression', $start_date
            ) ) ?: 0;

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned analytics table; result is wrapped in a 5-minute transient (set below).
            $clicks = $wpdb->get_var( $wpdb->prepare(
                'SELECT COUNT(*) FROM %i WHERE widget_id = %s AND event_type = %s AND created_at >= %s',
                $table, $widget_id, 'click', $start_date
            ) ) ?: 0;
            
            $ctr = $impressions > 0 ? round(($clicks / $impressions) * 100, 2) : 0;
            
            // Cache for 5 minutes
            $data = compact('impressions', 'clicks', 'ctr');
            set_transient($cache_key, $data, 5 * MINUTE_IN_SECONDS);
        }
        
        ?>
        <div class="toran-analytics-dashboard">
            <h2><?php esc_html_e('Last 30 Days Activity', 'toran-lead-intelligence'); ?></h2>
            <div class="stats-grid">
                <div class="stat-card">
                    <span class="stat-value"><?php echo esc_html( number_format( $impressions ) ); ?></span>
                    <span class="stat-label"><?php esc_html_e('Impressions', 'toran-lead-intelligence'); ?></span>
                </div>
                <div class="stat-card">
                    <span class="stat-value"><?php echo esc_html( number_format( $clicks ) ); ?></span>
                    <span class="stat-label"><?php esc_html_e('Clicks', 'toran-lead-intelligence'); ?></span>
                </div>
                <div class="stat-card">
                    <span class="stat-value"><?php echo esc_html( $ctr ); ?>%</span>
                    <span class="stat-label"><?php esc_html_e('CTR', 'toran-lead-intelligence'); ?></span>
                </div>
            </div>
            
            <?php if ($widget_type === 'anonymous') : ?>
                <div class="promo-box">
                    <h3><?php esc_html_e('Add Company-Level Analytics', 'toran-lead-intelligence'); ?></h3>
                    <p><?php esc_html_e('Connect a Toran account to surface the company behind visits from identifiable company networks and track ROI - these run on Toran\'s servers via the company-enrichment service.', 'toran-lead-intelligence'); ?></p>
                    <a href="https://toranhq.com/pricing/?ref=wp_plugin" target="_blank" class="button button-primary">
                        <?php esc_html_e('See Toran Plans', 'toran-lead-intelligence'); ?>
                    </a>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }
}

Toran_Analytics::init();
