<?php
/**
 * Toran WooCommerce Integration
 *
 * Handles:
 * 1. Product/cart inquiry buttons (existing)
 * 2. Revenue tracking — captures toran_vid at checkout, POSTs to track-revenue on order complete
 */

if (!defined('ABSPATH')) {
    exit;
}

class Toran_WooCommerce {

    /**
     * Get the revenue webhook endpoint URL.
     * Configurable via wp_options for staging/production flexibility.
     */
    private static function get_revenue_endpoint() {
        $base_url = get_option('toran_supabase_url', 'https://xtksrapwejohwwldyrru.supabase.co');
        return rtrim($base_url, '/') . '/functions/v1/track-revenue/woocommerce';
    }

    /**
     * Is revenue tracking switched on for this store?
     *
     * Revenue tracking is OPT-IN and off by default. It requires BOTH:
     *   1. the WooCommerce integration toggle (`woo_enabled`), and
     *   2. a Revenue Tracking key pasted from the Toran dashboard, which only
     *      exists for a connected account and always starts with `tk_live_`.
     *
     * Until both are true this integration must not touch the checkout at all:
     * no hidden field, no localStorage read, no order meta, no outbound
     * request. A store that never opted in is a store that is never tracked.
     */
    private static function revenue_tracking_enabled() {
        $settings = get_option('toran_widget_settings', []);
        if (empty($settings['woo_enabled'])) {
            return false;
        }
        $api_key = $settings['revenue_api_key'] ?? '';
        return is_string($api_key) && strpos($api_key, 'tk_live_') === 0;
    }

    public function __construct() {
        if (!class_exists('WooCommerce')) return;

        // Existing: inquiry buttons (each handler checks its own setting)
        add_action('woocommerce_after_add_to_cart_button', [$this, 'add_product_inquiry_button']);
        add_action('woocommerce_before_cart_table', [$this, 'add_cart_inquiry_button']);

        // Revenue tracking is opt-in: register nothing at all unless the store
        // switched it on AND saved a Revenue Tracking key. Registering these
        // unconditionally put a hidden field on every WooCommerce checkout and
        // read a visitor ID out of localStorage on stores that had never
        // connected a Toran account.
        if (!self::revenue_tracking_enabled()) {
            return;
        }

        // Revenue tracking: capture toran_vid at checkout
        add_action('wp_enqueue_scripts', [$this, 'enqueue_checkout_script']);
        add_action('woocommerce_after_order_notes', [$this, 'inject_visitor_id_field']);
        add_action('woocommerce_checkout_create_order', [$this, 'save_visitor_id_to_order'], 10, 2);

        // Revenue tracking: send on order complete
        add_action('woocommerce_order_status_completed', [$this, 'on_order_complete']);
    }

    // ── Inquiry Buttons (existing) ─────────────────────────────

    public function add_product_inquiry_button() {
        $settings = get_option('toran_widget_settings');
        if (empty($settings['woo_enabled'])) return;

        // Opens the chat widget via its launcher (see toran_widget_open_onclick).
        ?>
        <div class="toran-product-inquiry" style="margin-top: 15px;">
            <button
                type="button"
                onclick="<?php echo esc_attr( toran_widget_open_onclick() ); ?>"
                class="button toran-woo-btn"
                style="background: <?php echo esc_attr($settings['color'] ?? '#25D366'); ?>; color: #fff;"
            >
                <?php esc_html_e('Ask about this product', 'toran-lead-intelligence'); ?>
            </button>
        </div>
        <?php
    }

    public function add_cart_inquiry_button() {
        $settings = get_option('toran_widget_settings');
        if (empty($settings['woo_cart_enabled'])) return;

        // Opens the chat widget via its launcher (see toran_widget_open_onclick).
        ?>
        <div class="toran-cart-inquiry" style="margin-bottom: 20px; text-align: center;">
            <p><?php esc_html_e('Have questions before checkout?', 'toran-lead-intelligence'); ?></p>
            <button
                type="button"
                onclick="<?php echo esc_attr( toran_widget_open_onclick() ); ?>"
                class="button toran-woo-btn"
                style="background: <?php echo esc_attr($settings['color'] ?? '#25D366'); ?>; color: #fff;"
            >
                <?php esc_html_e('Chat with us', 'toran-lead-intelligence'); ?>
            </button>
        </div>
        <?php
    }

    // ── Revenue Tracking ───────────────────────────────────────

    /**
     * Enqueue the checkout-only script that fills the hidden visitor_id field
     * from localStorage. Loaded only on the WC checkout page.
     */
    public function enqueue_checkout_script() {
        // Defence in depth: the hook is only registered when tracking is on,
        // but a handler that can be reached any other way must re-check.
        if (!self::revenue_tracking_enabled()) {
            return;
        }

        if (!function_exists('is_checkout') || !is_checkout()) {
            return;
        }

        wp_enqueue_script(
            'toran-woo-checkout',
            TORAN_PLUGIN_URL . 'assets/woo-checkout.js',
            [ 'jquery' ], // WC re-renders the checkout form via jQuery's updated_checkout event
            TORAN_VERSION,
            true // in footer
        );
    }

    /**
     * Inject a hidden field on checkout that the enqueued script fills with
     * toran_vid from localStorage. This bridges browser-side visitor tracking
     * to server-side order processing.
     */
    public function inject_visitor_id_field() {
        if (!self::revenue_tracking_enabled()) {
            return;
        }

        echo '<input type="hidden" id="toran_visitor_id" name="toran_visitor_id" value="" />';
    }

    /**
     * Save toran_vid as order meta during checkout.
     *
     * @param WC_Order $order
     * @param array    $data
     */
    public function save_visitor_id_to_order($order, $data) {
        if (!self::revenue_tracking_enabled()) {
            return;
        }

        // phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce handles checkout nonce upstream; we only read a hidden field it already validated.
        $visitor_id = isset($_POST['toran_visitor_id'])
            ? sanitize_text_field(wp_unslash($_POST['toran_visitor_id']))
            : '';
        // phpcs:enable WordPress.Security.NonceVerification.Missing

        if (!empty($visitor_id)) {
            $order->update_meta_data('_toran_visitor_id', $visitor_id);
        }
    }

    /**
     * On order complete: POST revenue data to Toran's track-revenue endpoint.
     *
     * @param int $order_id
     */
    public function on_order_complete($order_id) {
        $settings = get_option('toran_widget_settings', []);
        $api_key = $settings['revenue_api_key'] ?? '';

        // Revenue tracking requires an API key (connected accounts only)
        if (empty($api_key) || strpos($api_key, 'tk_live_') !== 0) {
            return;
        }

        $order = wc_get_order($order_id);
        if (!$order) return;

        // Prevent duplicate sends
        if ($order->get_meta('_toran_revenue_sent')) return;

        $visitor_id = $order->get_meta('_toran_visitor_id');

        $payload = [
            'event_type'    => 'order.completed',
            'email'         => $order->get_billing_email(),
            // Amount in cents — matches track-revenue/woocommerce parser expectation
            'amount'        => (int) round((float) $order->get_total() * 100),
            'currency'      => $order->get_currency(),
            'external_id'   => (string) $order_id,
            'customer_name' => trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name()),
        ];

        if (!empty($visitor_id)) {
            $payload['visitor_id'] = $visitor_id;
        }

        $response = wp_remote_post(self::get_revenue_endpoint(), [
            'body'    => wp_json_encode($payload),
            'headers' => [
                'Content-Type'  => 'application/json',
                'Authorization' => 'Bearer ' . $api_key,
                // Required by track-revenue (replay protection, +/-5 min). ISO 8601 UTC.
                'X-Toran-Timestamp' => gmdate('c'),
            ],
            'timeout' => 15,
        ]);

        if (is_wp_error($response)) {
            if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Guarded by WP_DEBUG.
                error_log( '[Toran Revenue] Webhook failed for order #' . $order_id . ': ' . $response->get_error_message() );
            }
            return;
        }

        $code = wp_remote_retrieve_response_code($response);
        if ($code >= 200 && $code < 300) {
            $order->update_meta_data('_toran_revenue_sent', current_time('mysql'));
            $order->save();
        } elseif ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Guarded by WP_DEBUG.
            error_log( '[Toran Revenue] Webhook HTTP ' . $code . ' for order #' . $order_id . ': ' . wp_remote_retrieve_body( $response ) );
        }
    }
}

new Toran_WooCommerce();
