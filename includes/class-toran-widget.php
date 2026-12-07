<?php
/**
 * Toran Widget Injection Logic
 */

if (!defined('ABSPATH')) {
    exit;
}

class Toran_Widget {

    public function __construct() {
        // Front-end enqueue (wp_enqueue_scripts only fires on the front-end)
        add_action('wp_enqueue_scripts', [$this, 'enqueue_widget_script']);
        add_shortcode('toran_button', [$this, 'render_shortcode']);
    }

    public function enqueue_widget_script() {
        $settings = get_option('toran_widget_settings', []);

        // Self-healing fallback to guard against missed activation hook setups
        if (empty($settings)) {
            $settings = [
                'enabled'         => true,
                'position'        => 'bottom-right',
                'color'           => '#25D366',
                'bubble_text'     => 'Need help?',
                'cta'             => 'Get in touch',
                'show_desktop'    => true,
                'show_mobile'     => true,
                'show_pages'      => true,
                'show_posts'      => true,
                'show_homepage'   => true,
                'woo_enabled'     => true,
                'woo_cart_enabled'=> true,
                'channel_whatsapp'=> '',
                'channel_email'   => '',
                'channel_phone'   => '',
                'channel_sms'     => '',
                'show_cta'        => true,
            ];
            update_option('toran_widget_settings', $settings);
        }

        if (empty($settings['enabled'])) {
            return;
        }

        if (!$this->should_display($settings)) {
            return;
        }

        $widget_id = get_option('toran_widget_id');
        if (get_option('toran_widget_type') === 'connected') {
            // A connected install embeds the dashboard chat's ID that Connect
            // stored. It is never replaced here: an anonymous ID in its place
            // has no published config, so no chat appears. If that ID is
            // missing or malformed, show nothing rather than quietly turning
            // the site into an anonymous install; the settings screen still
            // shows it as connected, and Connect or Disconnect repairs it.
            if (!is_string($widget_id) || !preg_match('/^[A-Za-z0-9_\-]{10,50}$/', $widget_id)) {
                return;
            }
        } elseif (empty($widget_id) || !preg_match('/^wp_anon_[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $widget_id)) {
            // Generate proper UUID v4 with wp_anon_ prefix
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
            $widget_id = 'wp_anon_' . $uuid;
            update_option('toran_widget_id', $widget_id);
            if (!get_option('toran_widget_type')) {
                update_option('toran_widget_type', 'anonymous');
            }
        }

        $is_mobile = wp_is_mobile();
        if ($is_mobile && empty($settings['show_mobile'])) {
            return;
        }
        if (!$is_mobile && empty($settings['show_desktop'])) {
            return;
        }

        $show_cta = isset($settings['show_cta']) ? (bool) $settings['show_cta'] : true;

        // Build the local channel list passed to the widget. When connected to a Toran
        // account, widget.js ignores this and uses the dashboard config instead. For
        // anonymous/free users this is the channel list rendered in the widget.
        $local_channels = toran_build_channels_from_settings($settings);
        $has_channels   = !empty($local_channels);

        // Suppress widget render entirely for anonymous
        // installs with zero configured channels. Pre-fix injected a synthetic
        // "Support" agent with empty phone → visitor clicks launcher → widget
        // opens → send button goes nowhere (no channel.value to route to).
        // That's a dead-end widget on the public site, embarrassing for the
        // customer and unhelpful for the visitor.
        //
        // Connected widgets are unaffected: their channels live in the Toran
        // dashboard and load from the CDN. Only the anonymous local-config
        // path needs this gate.
        //
        // An admin notice on the Toran settings page surfaces the "no channels
        // configured" state so the WP admin knows why the widget isn't
        // rendering (see class-toran-settings.php's existing Channels-tab
        // notice — already informs the admin during configuration).
        $is_anonymous = get_option('toran_widget_type') === 'anonymous';
        if ($is_anonymous && !$has_channels) {
            return;
        }

        // The widget has cleared every suppression check and is really going
        // out to this visitor. That is the only first-hand evidence the plugin
        // has that it is working on a live site, so it is what the 1.1.0
        // review ask is timed on. At most one option write per day; admin
        // page views are not counted (see class-toran-review-ask.php).
        if (class_exists('Toran_Review_Ask')) {
            Toran_Review_Ask::note_widget_served();
        }

        $js_settings = [
            'widgetId'    => $widget_id,
            'isAnonymous' => get_option('toran_widget_type') === 'anonymous',
            'config'      => [
                'brandColor'     => $settings['color'] ?? '#25D366',
                'position'       => strpos($settings['position'] ?? '', 'left') !== false ? 'left' : 'right',
                'ctaText'        => $show_cta ? ($settings['cta'] ?? 'Get in touch') : '',
                'welcomeMessage' => $settings['bubble_text'] ?? 'Need help?',
                'channels'       => $local_channels,
                'composeMode'    => $has_channels,
                'behavior'       => [
                    'triggerType'   => 'immediate',
                    'delaySeconds'  => 0,
                    'scrollPercent' => 0,
                    'openByDefault' => false,
                ],
            ],
            // Only include a synthetic agent when no channels are configured (fallback display).
            // When channels ARE configured, passing an agent causes useChannelRouting to push
            // a synthetic duplicate channel labeled with the agent name.
            'agents' => $has_channels ? [] : [
                [
                    'id'             => 'wp_anon_agent',
                    'name'           => 'Support',
                    'phone'          => '',
                    'role'           => 'Agent',
                    'avatar'         => '',
                    'lastAssignedAt' => null,
                ],
            ],
            'cdnUrl' => 'https://cdn.toranhq.com/widget.js?v=' . TORAN_VERSION,
            'ajax'   => [
                'url'      => admin_url('admin-ajax.php'),
                'nonce'    => wp_create_nonce('toran_analytics'),
                'widgetId' => $widget_id,
            ],
        ];

        // Register the loader as a footer script and attach the settings as inline JS
        // before it. wp_add_inline_script preserves boolean types in the JSON output,
        // unlike wp_localize_script which coerces booleans to "1"/"" strings.
        wp_register_script(
            'toran-widget-loader',
            TORAN_PLUGIN_URL . 'assets/widget-loader.js',
            [],
            TORAN_VERSION,
            true // in footer
        );
        wp_add_inline_script(
            'toran-widget-loader',
            'window.toranSettings = ' . wp_json_encode($js_settings, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';',
            'before'
        );
        wp_enqueue_script('toran-widget-loader');
    }

    private function should_display($settings) {
        if (is_front_page() && empty($settings['show_homepage'])) {
            return false;
        }
        if (is_page() && !is_front_page() && empty($settings['show_pages'])) {
            return false;
        }
        if (is_single() && empty($settings['show_posts'])) {
            return false;
        }

        $excluded = get_option('toran_excluded_pages', []);
        if (!is_array($excluded)) {
            $excluded = [];
        }

        if (in_array(get_the_ID(), $excluded)) {
            return false;
        }

        return true;
    }

    /**
     * Render the [toran_button] shortcode
     */
    public function render_shortcode($atts) {
        $atts = shortcode_atts([
            'text'  => __('Get in touch', 'toran-lead-intelligence'),
            'class' => '',
        ], $atts, 'toran_button');

        $settings = get_option('toran_widget_settings');
        $color    = $settings['color'] ?? '#25D366';

        $style = 'background: ' . esc_attr($color) . '; color: #fff; border: none; padding: 10px 20px; border-radius: 4px; cursor: pointer;';

        // Opens the chat widget by triggering its launcher (see
        // toran_widget_open_onclick). No message pre-fill — that needs a
        // widget-bundle change shipped over the CDN, out of scope here.
        return sprintf(
            '<button type="button" onclick="%s" class="toran-custom-btn %s" style="%s">%s</button>',
            esc_attr( toran_widget_open_onclick() ),
            esc_attr($atts['class']),
            $style,
            esc_html($atts['text'])
        );
    }
}

new Toran_Widget();
