<?php
/**
 * Toran Settings Page
 *
 * Handles all admin settings interface and pricing display.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Toran_Settings {

    private $tabs;

    public function __construct() {
        add_action( 'admin_menu',            [ $this, 'add_menu_page' ] );
        add_action( 'admin_init',            [ $this, 'register_settings' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
        add_action( 'wp_ajax_toran_verify_api_key', [ $this, 'ajax_verify_api_key' ] );
        add_action( 'wp_ajax_toran_disconnect',      [ $this, 'ajax_disconnect' ] );

        // Keep the widget ID and the excluded-page list from being wiped by a
        // Settings save. See register_settings() for the full explanation.
        add_filter( 'pre_update_option_toran_widget_id',     [ $this, 'guard_widget_id_write' ], 10, 2 );
        add_filter( 'pre_update_option_toran_excluded_pages', [ $this, 'guard_excluded_pages_write' ], 10, 2 );

        // NOTE: the tab labels are NOT built here. This class is instantiated
        // on `plugins_loaded`, and calling __() that early triggers WordPress
        // 6.7+'s `_load_textdomain_just_in_time` notice. get_tabs() builds
        // them on first use, which is always inside an admin request well
        // after `init`.
    }

    /**
     * Translated tab labels, built on first use (never at plugin load).
     */
    private function get_tabs() {
        if ( null === $this->tabs ) {
            $this->tabs = [
                'general'    => __( 'General',    'toran-lead-intelligence' ),
                'appearance' => __( 'Appearance', 'toran-lead-intelligence' ),
                'channels'   => __( 'Channels',   'toran-lead-intelligence' ),
                'visibility' => __( 'Visibility', 'toran-lead-intelligence' ),
                'premium'    => __( 'Plans',      'toran-lead-intelligence' ),
            ];
        }
        return $this->tabs;
    }

    // ── Helpers ─────────────────────────────────────────────

    /**
     * Allowed tags/attributes for channel-icon SVG markup passed to wp_kses().
     * Keeps the echo output safe even though the SVG strings are server-side constants.
     */
    private function allowed_svg_tags() {
        return [
            'svg'      => [ 'width' => true, 'height' => true, 'viewbox' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true, 'stroke-linecap' => true, 'stroke-linejoin' => true, 'xmlns' => true ],
            'path'     => [ 'd' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true, 'stroke-linecap' => true, 'stroke-linejoin' => true ],
            'polyline' => [ 'points' => true ],
            'rect'     => [ 'x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true, 'ry' => true ],
            'line'     => [ 'x1' => true, 'y1' => true, 'x2' => true, 'y2' => true ],
            'circle'   => [ 'cx' => true, 'cy' => true, 'r' => true ],
        ];
    }

    // ── Menu ────────────────────────────────────────────────

    public function add_menu_page() {
        add_options_page(
            __( 'Toran Chat Settings', 'toran-lead-intelligence' ),
            __( 'Toran Chat',          'toran-lead-intelligence' ),
            'manage_options',
            'toran-settings',
            [ $this, 'render_settings_page' ]
        );
    }

    // ── Assets ──────────────────────────────────────────────

    public function enqueue_assets( $hook ) {
        if ( 'settings_page_toran-settings' !== $hook ) {
            return;
        }

        wp_enqueue_style( 'wp-color-picker' );
        wp_enqueue_script( 'wp-color-picker' );

        wp_enqueue_style(
            'toran-admin-css',
            TORAN_PLUGIN_URL . 'assets/admin.css',
            [],
            TORAN_VERSION
        );

        wp_enqueue_script(
            'toran-admin-js',
            TORAN_PLUGIN_URL . 'assets/admin.js',
            [ 'jquery', 'wp-color-picker' ],
            TORAN_VERSION,
            true
        );

        wp_localize_script( 'toran-admin-js', 'toranAdmin', [
            'ajaxurl' => admin_url( 'admin-ajax.php' ),
            'nonce'   => wp_create_nonce( 'toran_admin' ),
            'strings' => [
                'copied'    => __( 'Copied!',             'toran-lead-intelligence' ),
                'error'     => __( 'Error occurred',      'toran-lead-intelligence' ),
                'enter_key' => __( 'Please enter an API key.', 'toran-lead-intelligence' ),
            ],
        ] );
    }

    // ── Settings registration ────────────────────────────────

    public function register_settings() {
        register_setting( 'toran_settings_group', 'toran_widget_settings', [
            'sanitize_callback' => [ $this, 'sanitize_settings' ],
        ] );
        // `toran_widget_id` and `toran_excluded_pages` are deliberately NOT
        // registered in this group.
        //
        // Registering an option in a settings group tells core's options.php
        // to write it on every save of that group — even when the submitted
        // form carried no input for it, in which case core writes null. No
        // tab renders a field for either option (the Widget ID box on the
        // General tab is an AJAX connect field with no `name` attribute), so
        // every Settings save used to blank the widget ID and the excluded
        // -page list. The next admin page render then minted a brand new
        // `wp_anon_*` ID, orphaning the claimed widget row and its CDN config.
        //
        // Both options are written only by the code that mints or claims
        // them (toran_activate(), render_settings_page(), the connect and
        // disconnect AJAX handlers), and are additionally protected by the
        // pre_update_option guards registered in the constructor.
    }

    /**
     * Never let a write blank an existing widget ID.
     *
     * Returns the stored value whenever the incoming one does not sanitize to
     * a valid ID, so a stray/empty write is a no-op instead of an identity
     * reset. A valid replacement ID (connect / disconnect) still goes through.
     *
     * @param mixed $value     Incoming value.
     * @param mixed $old_value Currently stored value.
     * @return mixed
     */
    public function guard_widget_id_write( $value, $old_value ) {
        $clean = $this->sanitize_widget_id( $value );
        if ( '' === $clean && ! empty( $old_value ) ) {
            return $old_value;
        }
        return '' === $clean ? $old_value : $clean;
    }

    /**
     * Never let a null/empty write wipe an existing excluded-page list.
     *
     * @param mixed $value     Incoming value.
     * @param mixed $old_value Currently stored value.
     * @return mixed
     */
    public function guard_excluded_pages_write( $value, $old_value ) {
        if ( ( null === $value || '' === $value || [] === $value ) && ! empty( $old_value ) ) {
            return $old_value;
        }
        return $value;
    }

    /**
     * Sanitize widget ID. Accepts:
     * - Anonymous format: `wp_anon_` + UUIDv4 chars (hex + dashes)
     * - Connected format: 10–50 chars of alphanumeric + `-` + `_`
     * Anything else collapses to empty string (effectively rejecting the write).
     */
    public function sanitize_widget_id( $value ) {
        $value = is_string( $value ) ? sanitize_text_field( $value ) : '';
        if ( $value === '' ) {
            // Empty/absent input must never overwrite a claimed ID.
            $existing = get_option( 'toran_widget_id', '' );
            return is_string( $existing ) ? $existing : '';
        }
        // Anonymous: wp_anon_ followed by hex and dashes (UUID-like)
        if ( preg_match( '/^wp_anon_[a-f0-9\-]{8,}$/i', $value ) ) {
            return $value;
        }
        // Connected: plain alphanumeric + dash/underscore, reasonable length
        if ( preg_match( '/^[A-Za-z0-9_\-]{10,50}$/', $value ) ) {
            return $value;
        }
        return '';
    }

    public function sanitize_settings( $input ) {
        // 1. Get existing settings so we don't blow them away
        $existing = get_option( 'toran_widget_settings', [] );
        if ( ! is_array( $existing ) ) {
            $existing = [];
        }
        
        $sanitized = $existing;
        
        // 2. Detect with tab was submitted
        $current_tab = isset( $input['current_tab'] ) ? sanitize_key( $input['current_tab'] ) : 'general';

        // 2b. Preserve revenue_api_key from general tab
        if ( $current_tab === 'general' && isset( $input['revenue_api_key'] ) ) {
            $key = sanitize_text_field( $input['revenue_api_key'] );
            // Only accept valid tk_live_ keys or empty (to clear)
            if ( empty( $key ) || strpos( $key, 'tk_live_' ) === 0 ) {
                $sanitized['revenue_api_key'] = $key;
            }
            // A changed key is checked with Toran once, on the admin form save only
            // (never cron, AJAX or front end). Unrecognised keys are not saved.
            // Network trouble saves the key anyway (fail open).
            static $checked = false;
            $form_save = isset( $input['current_tab'] ) && is_admin() && current_user_can( 'manage_options' )
                && ! wp_doing_cron() && ! wp_doing_ajax();
            if ( $form_save && ! $checked && ! empty( $key ) && strpos( $key, 'tk_live_' ) === 0
                && $key !== ( $existing['revenue_api_key'] ?? '' ) ) {
                $checked = true;
                $check   = $this->validate_revenue_key( $key );
                if ( $check['status'] === 'valid' ) {
                    $msg = in_array( $check['account'], [ '', 'Toran User' ], true )
                        ? __( 'Revenue key checked: it belongs to your Toran account.', 'toran-lead-intelligence' )
                        /* translators: %s: the Toran account name */
                        : sprintf( __( 'Revenue key checked: it belongs to your Toran account %s.', 'toran-lead-intelligence' ), esc_html( $check['account'] ) );
                    add_settings_error( 'toran_widget_settings', 'toran_revenue_key', $msg, 'success' );
                } elseif ( $check['status'] === 'invalid' ) {
                    $sanitized['revenue_api_key'] = $existing['revenue_api_key'] ?? '';
                    add_settings_error( 'toran_widget_settings', 'toran_revenue_key', __( 'That API key was not recognised. Copy it again from the Toran dashboard (Settings → API Keys). The key was not changed.', 'toran-lead-intelligence' ), 'error' );
                } else {
                    add_settings_error( 'toran_widget_settings', 'toran_revenue_key', __( 'Saved, but we could not reach Toran to check this key just now. If orders do not appear, clear this field and save, then paste the key again to check it.', 'toran-lead-intelligence' ), 'warning' );
                }
            }
        }

        // 3. Define checkbox maps and tabs
        $boolean_fields = [
            'general'    => [ 'enabled' ],
            'appearance' => [ 'show_cta' ],
            'visibility' => [ 'show_homepage', 'show_pages', 'show_posts', 'woo_enabled', 'woo_cart_enabled', 'show_desktop', 'show_mobile' ],
            'channels'   => [],
        ];

        // Uncheck boxes ONLY for the current tab
        $active_checkboxes = $boolean_fields[ $current_tab ] ?? [];
        foreach ( $active_checkboxes as $field ) {
            $sanitized[ $field ] = ! empty( $input[ $field ] ) ? 1 : 0;
        }

        // 4. Save fields depending for each tab
        if ( $current_tab === 'appearance' ) {
            if ( isset( $input['bubble_text'] ) ) {
                $sanitized['bubble_text'] = sanitize_text_field( $input['bubble_text'] );
            }
            if ( isset( $input['cta'] ) ) {
                $sanitized['cta'] = sanitize_text_field( $input['cta'] );
            }
            if ( isset( $input['color'] ) ) {
                $sanitized['color'] = sanitize_hex_color( $input['color'] );
            }

            $allowed_positions = [ 'bottom-right', 'bottom-left', 'top-right', 'top-left' ];
            if ( isset( $input['position'] ) && in_array( $input['position'], $allowed_positions, true ) ) {
                $sanitized['position'] = $input['position'];
            } else {
                $sanitized['position'] = 'bottom-right';
            }
        }

        if ( $current_tab === 'channels' ) {
            // Multi-channel UI — each channel is independent (presence = enabled).
            // Drop the legacy single-radio 'channel_type' field on save so storage
            // stays clean for installs upgraded from the pre-multi-channel layout.
            unset( $sanitized['channel_type'] );

            if ( isset( $input['channel_whatsapp'] ) ) {
                $sanitized['channel_whatsapp'] = preg_replace( '/[^0-9+\-\s]/', '', $input['channel_whatsapp'] );
                $sanitized['channel_whatsapp'] = sanitize_text_field( $sanitized['channel_whatsapp'] );
            }

            if ( isset( $input['channel_email'] ) ) {
                $sanitized['channel_email'] = sanitize_email( trim( (string) $input['channel_email'] ) );
            }

            if ( isset( $input['channel_phone'] ) ) {
                $sanitized['channel_phone'] = preg_replace( '/[^0-9+\-\s]/', '', $input['channel_phone'] );
                $sanitized['channel_phone'] = sanitize_text_field( $sanitized['channel_phone'] );
            }

            if ( isset( $input['channel_sms'] ) ) {
                $sanitized['channel_sms'] = preg_replace( '/[^0-9+\-\s]/', '', $input['channel_sms'] );
                $sanitized['channel_sms'] = sanitize_text_field( $sanitized['channel_sms'] );
            }
        }

        return $sanitized;
    }

    // ── Page shell ──────────────────────────────────────────

    public function render_settings_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'toran-lead-intelligence' ) );
        }

        // Whitelist tab against the actual tabs array — `sanitize_key()` alone
        // accepts any alphanumeric+`_`+`-` string, which is not a real whitelist.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab navigation GET param, validated against whitelist below; no state change.
        $requested_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general';
        $tabs          = $this->get_tabs();
        $active_tab    = array_key_exists( $requested_tab, $tabs ) ? $requested_tab : 'general';
        $this->sync_plan();

        $settings    = get_option( 'toran_widget_settings', [] );
        $widget_id   = get_option( 'toran_widget_id', '' );
        if ( empty( $widget_id ) ) {
            $widget_id = toran_generate_uuid();
            update_option( 'toran_widget_id', $widget_id );
            update_option( 'toran_widget_type', 'anonymous' );
            $widget_type = 'anonymous'; // Sync visual variable state
        } else {
            $widget_type = get_option( 'toran_widget_type', 'anonymous' );
        }

        $plan_data   = get_option( 'toran_plan_data', [] );
        $plan_name   = strtoupper( $plan_data['plan'] ?? 'FREE' );
        $is_connected = $widget_type === 'connected';
        ?>
        <div class="wrap toran-admin-wrap">

            <!-- ── Branded header ─────────────────────────────── -->
            <div class="toran-header">
                <div class="toran-header-inner">
                    <img src="<?php echo esc_url( TORAN_PLUGIN_URL . 'assets/logo_wp.png' ); ?>"
                         alt="Toran"
                         class="toran-header-logo" />
                    <div class="toran-header-meta">
                        <?php if ( $is_connected ) : ?>
                            <span class="toran-plan-badge toran-plan-<?php echo esc_attr( strtolower( $plan_name ) ); ?>">
                                <?php echo esc_html( $plan_name ); ?>
                            </span>
                        <?php endif; ?>
                        <span class="toran-header-version">v<?php echo esc_html( TORAN_VERSION ); ?></span>
                    </div>
                </div>
            </div>

            <!-- ── Dashboard CTA bar (always visible) ─────────── -->
            <div class="toran-dashboard-bar">
                <?php if ( $is_connected ) : ?>
                    <span><?php echo wp_kses_post( __( 'Configure agents, channels, and advanced routing in your <strong>Toran Control Center</strong>', 'toran-lead-intelligence' ) ); ?></span>
                    <a href="https://app.toranhq.com/dashboard?ref=wp_plugin" target="_blank" class="toran-bar-btn">
                        <?php esc_html_e( 'Open Control Center →', 'toran-lead-intelligence' ); ?>
                    </a>
                <?php else : ?>
                    <span><?php echo wp_kses_post( __( 'Add multi-agent routing, AI Concierge, and the Telegram channel with a free <strong>Toran account</strong>', 'toran-lead-intelligence' ) ); ?></span>
                    <a href="https://toranhq.com/signup?ref=wp_plugin&anon_id=<?php echo esc_attr( get_option( 'toran_widget_id', '' ) ); ?>" target="_blank" class="toran-bar-btn toran-bar-btn-primary">
                        <?php esc_html_e( 'Create Free Account →', 'toran-lead-intelligence' ); ?>
                    </a>
                <?php endif; ?>
            </div>

            <!-- ── Tab navigation ─────────────────────────────── -->
            <nav class="toran-tab-nav">
                <?php foreach ( $tabs as $id => $label ) : ?>
                    <a href="?page=toran-settings&tab=<?php echo esc_attr( $id ); ?>"
                       class="toran-tab <?php echo $active_tab === $id ? 'toran-tab-active' : ''; ?>">
                        <?php echo esc_html( $label ); ?>
                    </a>
                <?php endforeach; ?>
            </nav>

            <!-- ── Tab content ────────────────────────────────────── -->
            <div class="toran-tab-body">
                <?php
                // Tabs that manage their own <form> must not be wrapped here.
                $self_form_tabs = [ 'premium', 'channels' ];
                $needs_outer_form = ! in_array( $active_tab, $self_form_tabs, true );

                if ( $needs_outer_form ) :
                ?>
                <form method="post" action="options.php">
                    <?php settings_fields( 'toran_settings_group' ); ?>
                    <input type="hidden" name="toran_widget_settings[current_tab]" value="<?php echo esc_attr( $active_tab ); ?>">
                <?php endif; ?>

                    <?php
                    switch ( $active_tab ) {
                        case 'general':
                            $this->render_general_tab( $settings, $widget_id, $widget_type, $is_connected, $plan_name );
                            break;
                        case 'appearance':
                            $this->render_appearance_tab( $settings );
                            break;
                        case 'channels':
                            $this->render_channels_tab( $widget_type, $widget_id, $is_connected, $plan_name );
                            break;
                        case 'visibility':
                            $this->render_visibility_tab( $settings );
                            break;
                        case 'premium':
                            $this->render_premium_tab( $widget_type, $is_connected, $plan_name );
                            break;
                    }
                    ?>

                <?php if ( $needs_outer_form ) : ?>
                    <?php submit_button(); ?>
                </form>
                <?php endif; ?>
            </div>

        </div>
        <?php
    }

    // ── General tab ─────────────────────────────────────────

    private function render_general_tab( $settings, $widget_id, $widget_type, $is_connected, $plan_name ) {
        ?>
        <div class="toran-section">
            <h2 class="toran-section-title"><?php esc_html_e( 'Account', 'toran-lead-intelligence' ); ?></h2>

            <table class="form-table">

                <!-- Connection status -->
                <tr>
                    <th scope="row"><?php esc_html_e( 'Status', 'toran-lead-intelligence' ); ?></th>
                    <td>
                        <?php if ( $is_connected ) : ?>
                            <div class="toran-status-connected">
                                <span class="toran-dot toran-dot-green"></span>
                                <?php echo wp_kses_post( sprintf(
                                    /* translators: %s: plan name */
                                    __( 'Connected - <strong>%s</strong> plan', 'toran-lead-intelligence' ),
                                    esc_html( $plan_name )
                                ) ); ?>
                            </div>
                            <p class="description">
                                <?php esc_html_e( 'Your widget is synced with your Toran account. Plan features update automatically.', 'toran-lead-intelligence' ); ?>
                            </p>
                            <p style="margin-top:10px;">
                                <a href="https://app.toranhq.com/dashboard?ref=wp_plugin" class="button" target="_blank">
                                    <?php esc_html_e( 'Open Dashboard', 'toran-lead-intelligence' ); ?>
                                </a>
                            </p>
                        <?php else : ?>
                            <div class="toran-status-disconnected">
                                <span class="toran-dot toran-dot-grey"></span>
                                <?php esc_html_e( 'Not connected', 'toran-lead-intelligence' ); ?>
                            </div>
                            <p class="description" style="margin-top:8px;">
                                <?php esc_html_e( 'The widget works immediately - no account needed. A free Toran account ($0) adds AI auto-replies, multi-agent round-robin routing, the Telegram channel, and working hours. Slack, Discord, and Messenger are on paid plans.', 'toran-lead-intelligence' ); ?>
                            </p>
                            <p style="margin-top:10px;">
                                <a href="https://toranhq.com/signup?ref=wp_plugin&anon_id=<?php echo esc_attr( get_option( 'toran_widget_id', '' ) ); ?>"
                                   class="button button-primary toran-connect-account"
                                   target="_blank">
                                    <?php esc_html_e( 'Create Free Account', 'toran-lead-intelligence' ); ?>
                                </a>
                                <span style="margin-left:10px; font-size:12px; color:#646970;"><?php esc_html_e( 'No credit card required', 'toran-lead-intelligence' ); ?></span>
                            </p>
                        <?php endif; ?>
                    </td>
                </tr>

                <!-- Widget ID connect -->
                <tr>
                    <th scope="row">
                        <label for="toran_connect_widget_id"><?php esc_html_e( 'Connect Account', 'toran-lead-intelligence' ); ?></label>
                    </th>
                    <td>
                        <?php if ( ! $is_connected ) : ?>
                            <input type="text"
                                   id="toran_connect_widget_id"
                                   class="regular-text"
                                   placeholder="<?php echo esc_attr( get_option( 'toran_widget_id', 'wp_anon_...' ) ); ?>"
                                   value="<?php echo esc_attr( get_option( 'toran_widget_id', '' ) ); ?>" />
                            <button type="button" id="toran-verify-key" class="button" style="margin-left:8px;">
                                <?php esc_html_e( 'Connect', 'toran-lead-intelligence' ); ?>
                            </button>
                            <span id="toran-verify-result" role="status" aria-live="polite" style="margin-left:10px; font-weight:600;"></span>
                            <p class="description">
                                <?php esc_html_e( 'Created a Toran account? Click Connect to link it. Your Widget ID is pre-filled.', 'toran-lead-intelligence' ); ?>
                                <a href="https://toranhq.com/signup?ref=wp_plugin&anon_id=<?php echo esc_attr( get_option( 'toran_widget_id', '' ) ); ?>" target="_blank">
                                    <?php esc_html_e( 'Create free account →', 'toran-lead-intelligence' ); ?>
                                </a>
                            </p>
                        <?php else : ?>
                            <p class="description">
                                <?php esc_html_e( 'Your account is connected. To reconnect with a different Widget ID, disconnect first.', 'toran-lead-intelligence' ); ?>
                                <button type="button" id="toran-disconnect" class="button" style="margin-left:8px; color:#d63638;">
                                    <?php esc_html_e( 'Disconnect', 'toran-lead-intelligence' ); ?>
                                </button>
                            </p>
                        <?php endif; ?>
                    </td>
                </tr>

                <!-- Widget ID -->
                <tr>
                    <th scope="row"><?php esc_html_e( 'Widget ID', 'toran-lead-intelligence' ); ?></th>
                    <td>
                        <input type="text"
                               value="<?php echo esc_attr( $widget_id ); ?>"
                               class="regular-text"
                               readonly />
                        <p class="description"><?php esc_html_e( 'Your unique widget identifier. Read-only.', 'toran-lead-intelligence' ); ?></p>
                    </td>
                </tr>

                <?php if ( $is_connected && class_exists( 'WooCommerce' ) ) : ?>
                <!-- Revenue Tracking API Key (connected + WooCommerce only) -->
                <tr>
                    <th scope="row">
                        <label for="toran_revenue_api_key"><?php esc_html_e( 'Revenue Tracking', 'toran-lead-intelligence' ); ?></label>
                    </th>
                    <td>
                        <input type="password"
                               id="toran_revenue_api_key"
                               name="toran_widget_settings[revenue_api_key]"
                               value="<?php echo esc_attr( $settings['revenue_api_key'] ?? '' ); ?>"
                               class="regular-text"
                               placeholder="tk_live_..." />
                        <p class="description">
                            <?php esc_html_e( 'Paste your API key from the Toran dashboard (Settings → API Keys) to match completed orders back to the conversations that produced them, on your ROI dashboard.', 'toran-lead-intelligence' ); ?>
                        </p>
                        <p class="description">
                            <strong><?php esc_html_e( 'Before you switch this on, read what it sends.', 'toran-lead-intelligence' ); ?></strong>
                            <?php esc_html_e( 'While this field is empty nothing happens: no field is added to your checkout, nothing is read from a visitor\'s browser, and no order data leaves your site. Once a key is saved, a hidden field on your checkout records the visitor ID the widget keeps in that visitor\'s own browser, and every order that reaches the status "completed" sends the billing email address, the billing first and last name, the order total, the currency, the WooCommerce order ID and that visitor ID to Toran. That is your customers\' personal data, so cover it in your own privacy notice and make sure you have a lawful basis for it.', 'toran-lead-intelligence' ); ?>
                        </p>
                        <?php if ( ! empty( $settings['revenue_api_key'] ) ) : ?>
                            <div class="toran-notice toran-notice-success" style="margin-top:8px;">
                                <?php esc_html_e( 'Revenue tracking is on. Completed WooCommerce orders send customer and order details to Toran, as described above. Clear this field to switch it off.', 'toran-lead-intelligence' ); ?>
                            </div>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endif; ?>

                <!-- Widget enabled -->
                <tr>
                    <th scope="row"><?php esc_html_e( 'Widget', 'toran-lead-intelligence' ); ?></th>
                    <td>
                        <label class="toran-toggle-label">
                            <input type="checkbox"
                                   name="toran_widget_settings[enabled]"
                                   value="1"
                                   <?php checked( $settings['enabled'] ?? 1, 1 ); ?> />
                            <?php esc_html_e( 'Show widget on your website', 'toran-lead-intelligence' ); ?>
                        </label>
                        <p class="description"><?php esc_html_e( 'Uncheck to temporarily hide the widget without losing your settings.', 'toran-lead-intelligence' ); ?></p>
                    </td>
                </tr>

            </table>
        </div>
        <?php
    }

    // ── Appearance tab ──────────────────────────────────────

    private function render_appearance_tab( $settings ) {
        $show_cta = isset( $settings['show_cta'] ) ? (int) $settings['show_cta'] : 1;
        ?>
        <div class="toran-section">
            <h2 class="toran-section-title"><?php esc_html_e( 'Appearance', 'toran-lead-intelligence' ); ?></h2>

            <table class="form-table">

                <tr>
                    <th scope="row"><?php esc_html_e( 'Widget Color', 'toran-lead-intelligence' ); ?></th>
                    <td>
                        <input type="text"
                               name="toran_widget_settings[color]"
                               value="<?php echo esc_attr( $settings['color'] ?? '#25D366' ); ?>"
                               class="toran-color-picker" />
                        <p class="description"><?php esc_html_e( 'Choose a color that matches your brand.', 'toran-lead-intelligence' ); ?></p>
                    </td>
                </tr>

                <tr>
                    <th scope="row"><?php esc_html_e( 'Position', 'toran-lead-intelligence' ); ?></th>
                    <td>
                        <select name="toran_widget_settings[position]">
                            <?php
                            $positions = [
                                'bottom-right' => __( 'Bottom Right', 'toran-lead-intelligence' ),
                                'bottom-left'  => __( 'Bottom Left',  'toran-lead-intelligence' ),
                                'top-right'    => __( 'Top Right',    'toran-lead-intelligence' ),
                                'top-left'     => __( 'Top Left',     'toran-lead-intelligence' ),
                            ];
                            foreach ( $positions as $val => $label ) :
                            ?>
                                <option value="<?php echo esc_attr( $val ); ?>" <?php selected( $settings['position'] ?? 'bottom-right', $val ); ?>>
                                    <?php echo esc_html( $label ); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </td>
                </tr>

                <tr>
                    <th scope="row"><?php esc_html_e( 'Bubble Text', 'toran-lead-intelligence' ); ?></th>
                    <td>
                        <input type="text"
                               name="toran_widget_settings[bubble_text]"
                               value="<?php echo esc_attr( $settings['bubble_text'] ?? 'Need help?' ); ?>"
                               class="regular-text"
                               placeholder="<?php esc_attr_e( 'Need help?', 'toran-lead-intelligence' ); ?>" />
                        <p class="description"><?php esc_html_e( 'Text shown next to the widget icon. Leave empty to show icon only.', 'toran-lead-intelligence' ); ?></p>
                    </td>
                </tr>

                <tr>
                    <th scope="row"><?php esc_html_e( 'Call-to-Action Button', 'toran-lead-intelligence' ); ?></th>
                    <td>
                        <label class="toran-toggle-label">
                            <input type="checkbox"
                                   name="toran_widget_settings[show_cta]"
                                   id="toran_show_cta"
                                   value="1"
                                   <?php checked( $show_cta, 1 ); ?> />
                            <?php esc_html_e( 'Show call-to-action text on the button', 'toran-lead-intelligence' ); ?>
                        </label>
                        <p class="description"><?php esc_html_e( 'Uncheck for an icon-only button with no text label.', 'toran-lead-intelligence' ); ?></p>
                        <div id="toran-cta-field" style="margin-top:10px; <?php echo $show_cta ? '' : 'display:none;'; ?>">
                            <input type="text"
                                   name="toran_widget_settings[cta]"
                                   value="<?php echo esc_attr( $settings['cta'] ?? 'Get in touch' ); ?>"
                                   class="regular-text"
                                   placeholder="<?php esc_attr_e( 'Get in touch', 'toran-lead-intelligence' ); ?>" />
                        </div>
                    </td>
                </tr>

            </table>
        </div>
        <?php
    }

    // ── Channels tab ────────────────────────────────────────

    private function render_channels_tab( $widget_type, $widget_id, $is_connected, $plan_name ) {

        $settings = get_option( 'toran_widget_settings', [] );

        // ── Local channels: pure client-side links (wa.me, mailto:, tel:, sms:) ─────
        // Each is independent — fill any combination, leave blank to skip.
        $local_channels = [
            'whatsapp' => [
                'icon'        => '<svg width="24" height="24" viewBox="0 0 24 24" fill="#25D366"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.008-.57-.008-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413Z" /></svg>',
                'label'       => __( 'WhatsApp', 'toran-lead-intelligence' ),
                'description' => __( 'Opens a WhatsApp chat with your number', 'toran-lead-intelligence' ),
                'placeholder' => '+1 555 000 0000',
                'field'       => 'channel_whatsapp',
                'hint'        => __( 'Include country code, e.g. +44 7700 900000', 'toran-lead-intelligence' ),
            ],
            'email'    => [
                'icon'        => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#EA4335" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path><polyline points="22,6 12,13 2,6"></polyline></svg>',
                'label'       => __( 'Email', 'toran-lead-intelligence' ),
                'description' => __( 'Opens the visitor\'s email client', 'toran-lead-intelligence' ),
                'placeholder' => 'hello@yourdomain.com',
                'field'       => 'channel_email',
                'hint'        => __( 'Visitors tap to email you directly - no form, no friction.', 'toran-lead-intelligence' ),
            ],
            'phone'    => [
                'icon'        => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#34A853" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path></svg>',
                'label'       => __( 'Phone', 'toran-lead-intelligence' ),
                'description' => __( 'One-tap call on mobile', 'toran-lead-intelligence' ),
                'placeholder' => '+1 555 000 0000',
                'field'       => 'channel_phone',
                'hint'        => __( 'Include country code. Mobile visitors can call with one tap.', 'toran-lead-intelligence' ),
            ],
            'sms'      => [
                'icon'        => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#FBBC05" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg>',
                'label'       => __( 'SMS', 'toran-lead-intelligence' ),
                'description' => __( 'Opens a pre-filled text message', 'toran-lead-intelligence' ),
                'placeholder' => '+1 555 000 0000',
                'field'       => 'channel_sms',
                'hint'        => __( 'Works on all mobile devices. Opens the native SMS app.', 'toran-lead-intelligence' ),
            ],
        ];

        // ── Account-required channels: shown as locked teasers ───────────────────
        // Each requires Toran's backend (OAuth flows, bot tokens, agent routing,
        // calendar provider integration) — these are legitimate Serviceware features
        // that the WordPress plugin alone cannot provide.
        $account_channels = [
            [ 'icon' => '<svg width="24" height="24" viewBox="0 0 24 24"><path fill="#36C5F0" d="M5.042 15.165a2.528 2.528 0 0 1-2.52 2.523A2.528 2.528 0 0 1 0 15.165a2.528 2.528 0 0 1 2.522-2.52h2.52v2.52z"/><path fill="#36C5F0" d="M6.313 15.165a2.527 2.527 0 0 1 2.521-2.52 2.527 2.527 0 0 1 2.521 2.52v6.313A2.528 2.528 0 0 1 8.834 24a2.528 2.528 0 0 1-2.521-2.522v-6.313z"/><path fill="#E01E5A" d="M8.834 5.042a2.528 2.528 0 0 1-2.52-2.52A2.528 2.528 0 0 1 8.834 0a2.528 2.528 0 0 1 2.521 2.522v2.52H8.834z"/><path fill="#E01E5A" d="M8.834 6.313a2.527 2.527 0 0 1 2.521 2.521 2.527 2.527 0 0 1-2.521 2.521H2.522A2.528 2.528 0 0 1 0 8.834a2.528 2.528 0 0 1 2.522-2.521h6.312z"/><path fill="#2EB67D" d="M18.956 8.834a2.528 2.528 0 0 1 2.522-2.52A2.528 2.528 0 0 1 24 8.834a2.528 2.528 0 0 1-2.522 2.521h-2.522V8.834z"/><path fill="#2EB67D" d="M17.688 8.834a2.527 2.527 0 0 1-2.522 2.521 2.527 2.527 0 0 1-2.521-2.521V2.522A2.528 2.528 0 0 1 15.166 0a2.528 2.528 0 0 1 2.522 2.522v6.312z"/><path fill="#ECB22E" d="M15.166 18.956a2.528 2.528 0 0 1 2.522 2.522A2.528 2.528 0 0 1 15.166 24a2.528 2.528 0 0 1-2.521-2.522v-2.522h2.521z"/><path fill="#ECB22E" d="M15.166 17.688a2.527 2.527 0 0 1-2.521-2.522 2.527 2.527 0 0 1 2.521-2.521h6.312A2.528 2.528 0 0 1 24 15.166a2.528 2.528 0 0 1-2.522 2.522h-6.312z"/></svg>', 'label' => 'Slack',     'note' => __( 'Paid plan - OAuth + agent routing', 'toran-lead-intelligence' ) ],
            [ 'icon' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="#5865F2"><path d="M20.317 4.37a19.791 19.791 0 0 0-4.885-1.515.074.074 0 0 0-.079.037c-.21.375-.444.864-.608 1.25a18.27 18.27 0 0 0-5.487 0 12.64 12.64 0 0 0-.617-1.25.077.077 0 0 0-.079-.037A19.736 19.736 0 0 0 3.677 4.37a.07.07 0 0 0-.032.027C.533 9.046-.32 13.58.099 18.057a.082.082 0 0 0 .031.057 19.9 19.9 0 0 0 5.993 3.03.078.078 0 0 0 .084-.028 14.09 14.09 0 0 0 1.226-1.994.076.076 0 0 0-.041-.106 13.107 13.107 0 0 1-1.872-.892.077.077 0 0 1-.008-.128 10.2 10.2 0 0 0 .372-.292.074.074 0 0 1 .077-.01c3.928 1.793 8.18 1.793 12.062 0a.074.074 0 0 1 .078.01c.12.098.246.198.373.292a.077.077 0 0 1-.006.127 12.299 12.299 0 0 1-1.873.892.077.077 0 0 0-.041.107c.36.698.772 1.362 1.225 1.993a.076.076 0 0 0 .084.028 19.839 19.839 0 0 0 6.002-3.03.077.077 0 0 0 .032-.054c.5-5.177-.838-9.674-3.549-13.66a.061.061 0 0 0-.031-.03zM8.02 15.33c-1.183 0-2.157-1.085-2.157-2.419 0-1.333.956-2.419 2.157-2.419 1.21 0 2.176 1.086 2.157 2.419 0 1.334-.956 2.42-2.157 2.42zm7.975 0c-1.183 0-2.157-1.085-2.157-2.419 0-1.333.955-2.419 2.157-2.419 1.21 0 2.176 1.086 2.157 2.419 0 1.334-.946 2.42-2.157 2.42z" /></svg>', 'label' => 'Discord',   'note' => __( 'Paid plan - bot token + dashboard', 'toran-lead-intelligence' ) ],
            [ 'icon' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="#0088cc"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm4.64 6.8c-.15 1.58-.8 5.42-1.13 7.19-.14.75-.42 1-.68 1.03-.58.05-1.02-.38-1.58-.75-.88-.58-1.38-.94-2.23-1.5-.99-.65-.35-1.01.22-1.59.15-.15 2.71-2.48 2.76-2.69a.2.2 0 0 0-.05-.18c-.06-.05-.14-.03-.21-.02-.09.02-1.49.95-4.22 2.79-.4.27-.76.4-1.09.39-.36-.01-1.04-.2-1.55-.37-.63-.2-1.12-.31-1.08-.66.02-.18.27-.36.74-.55 2.92-1.27 4.86-2.11 5.83-2.51 2.78-1.16 3.35-1.34 3.73-1.34.08 0 .27.02.39.12.1.08.13.19.14.27-.01.06.01.24 0 .24z" /></svg>', 'label' => 'Telegram',  'note' => __( 'Free with account - bot token + dashboard', 'toran-lead-intelligence' ) ],
            [ 'icon' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="#006AFF"><path d="M.001 11.639C.001 4.949 5.241 0 12.001 0S24 4.95 24 11.639c0 6.689-5.24 11.638-12 11.638-1.21 0-2.38-.16-3.47-.46a.96.96 0 00-.64.05l-2.39 1.05a.96.96 0 01-1.35-.85l-.07-2.14a.97.97 0 00-.32-.68A11.39 11.389 0 01.002 11.64zm8.32-2.19-4.07 6.45c-.26.4.22.88.6.58l4.06-3.08a.72.72 0 01.87 0l3 2.24a1.8 1.8 0 002.64-.59l4.07-6.44c.26-.4-.22-.88-.6-.58l-4.06 3.08a.72.72 0 01-.87 0l-3-2.24a1.8 1.8 0 00-2.64.58z" /></svg>', 'label' => 'Messenger', 'note' => __( 'Paid plan - Page connection', 'toran-lead-intelligence' ) ],
            [ 'icon' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#4285F4" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>', 'label' => 'Calendar',  'note' => __( 'Free with account - Google/Microsoft OAuth', 'toran-lead-intelligence' ) ],
            [ 'icon' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#4285F4" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3"></circle></svg>', 'label' => 'Maps',      'note' => __( 'Free with account - configure in dashboard', 'toran-lead-intelligence' ) ],
        ];

        // Compute active channels for the post-save status line
        $active_channels = toran_build_channels_from_settings( $settings );
        $active_count    = count( $active_channels );
        ?>
        <div class="toran-section">
            <h2 class="toran-section-title"><?php esc_html_e( 'Channels', 'toran-lead-intelligence' ); ?></h2>

            <?php if ( ! $is_connected ) : ?>

                <p class="description" style="margin-bottom: 18px;">
                    <?php esc_html_e( 'Configure where visitors can reach you. Each field you fill in becomes available in the widget - fill any combination, leave blank to skip.', 'toran-lead-intelligence' ); ?>
                </p>

                <form method="post" action="options.php">
                    <?php settings_fields( 'toran_settings_group' ); ?>
                    <input type="hidden" name="toran_widget_settings[current_tab]" value="channels">

                    <table class="form-table">
                        <?php foreach ( $local_channels as $key => $ch ) :
                            $field_name  = 'toran_widget_settings[' . $ch['field'] . ']';
                            $current_val = $settings[ $ch['field'] ] ?? '';
                        ?>
                            <tr>
                                <th scope="row" style="width:200px; vertical-align: top; padding-top: 18px;">
                                    <span class="toran-channel-th-icon" style="display:inline-block; vertical-align:middle; margin-right:8px;"><?php echo wp_kses( $ch['icon'], $this->allowed_svg_tags() ); ?></span>
                                    <label for="toran_ch_<?php echo esc_attr( $key ); ?>" style="vertical-align:middle; font-weight:600;"><?php echo esc_html( $ch['label'] ); ?></label>
                                </th>
                                <td>
                                    <input type="text"
                                           id="toran_ch_<?php echo esc_attr( $key ); ?>"
                                           name="<?php echo esc_attr( $field_name ); ?>"
                                           value="<?php echo esc_attr( $current_val ); ?>"
                                           class="regular-text"
                                           placeholder="<?php echo esc_attr( $ch['placeholder'] ); ?>" />
                                    <p class="description"><?php echo esc_html( $ch['hint'] ); ?></p>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </table>

                    <?php submit_button( __( 'Save Channels', 'toran-lead-intelligence' ), 'primary', 'submit', false ); ?>

                    <?php if ( $active_count > 0 ) :
                        $labels = array_map( static function ( $c ) { return $c['label']; }, $active_channels );
                    ?>
                        <div class="toran-notice toran-notice-success" style="margin-top:16px;">
                            <?php echo wp_kses_post( sprintf(
                                /* translators: %s: comma-separated list of active channel labels */
                                __( 'Widget is offering visitors: <strong>%s</strong>.', 'toran-lead-intelligence' ),
                                esc_html( implode( ', ', $labels ) )
                            ) ); ?>
                        </div>
                    <?php else : ?>
                        <div class="toran-notice toran-notice-info" style="margin-top:16px;">
                            <?php esc_html_e( 'No channels configured yet, so visitors do not see the chat. Fill in any of the fields above and save to make it appear.', 'toran-lead-intelligence' ); ?>
                        </div>
                    <?php endif; ?>

                </form>

                <!-- Account upsell — legitimate Serviceware features that need Toran's backend -->
                <div class="toran-channel-pro-teaser">

                    <p class="toran-channel-pro-title"><?php esc_html_e( 'More channels and smart features with a Toran account', 'toran-lead-intelligence' ); ?></p>
                    <p class="description" style="margin-bottom: 16px;">
                        <?php esc_html_e( 'These channels and features run on Toran\'s servers. They require an account because they need OAuth flows, AI processing, or team coordination that the WordPress plugin cannot do on its own.', 'toran-lead-intelligence' ); ?>
                    </p>

                    <div class="toran-channel-grid toran-channel-grid-locked">
                        <?php foreach ( $account_channels as $ch ) : ?>
                            <div class="toran-channel-card toran-channel-locked">
                                <span class="toran-channel-icon"><?php echo wp_kses( $ch['icon'], $this->allowed_svg_tags() ); ?></span>
                                <span class="toran-channel-name"><?php echo esc_html( $ch['label'] ); ?></span>
                                <span class="toran-channel-plan"><?php echo esc_html( $ch['note'] ); ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="toran-account-incentive">
                        <p class="toran-account-incentive-title">
                            <?php esc_html_e( 'A free Toran account also adds:', 'toran-lead-intelligence' ); ?>
                        </p>
                        <ul class="toran-account-incentive-list">
                            <li><?php echo wp_kses_post( __( '<strong>AI Concierge</strong> - your widget answers visitor questions automatically using your knowledge base (2 AI conversations/day; lead capture never pauses)', 'toran-lead-intelligence' ) ); ?></li>
                            <li><?php echo wp_kses_post( __( '<strong>Multi-agent round-robin routing</strong> - leads rotate fairly between your team (2 agents)', 'toran-lead-intelligence' ) ); ?></li>
                            <li><?php echo wp_kses_post( __( '<strong>Working hours scheduling</strong> - show different options outside business hours', 'toran-lead-intelligence' ) ); ?></li>
                        </ul>
                        <p style="margin-top:14px;">
                            <a href="https://toranhq.com/signup?ref=wp_plugin&anon_id=<?php echo esc_attr( get_option( 'toran_widget_id', '' ) ); ?>"
                               class="button button-primary toran-connect-account"
                               target="_blank">
                                <?php esc_html_e( 'Create Free Account - No Credit Card', 'toran-lead-intelligence' ); ?>
                            </a>
                        </p>
                    </div>

                </div>

            <?php else : ?>

                <!-- ── CONNECTED: dashboard manages channels; show local fallback if any ── -->
                <div class="toran-notice toran-notice-success">
                    <?php echo wp_kses_post( sprintf(
                        /* translators: %s: plan name */
                        __( 'You\'re on the <strong>%s</strong> plan. Add and manage channels in your Toran dashboard - changes apply automatically.', 'toran-lead-intelligence' ),
                        esc_html( $plan_name )
                    ) ); ?>
                </div>

                <p style="margin-top:4px; margin-bottom:20px;">
                    <a href="https://app.toranhq.com/dashboard?tab=team&ref=wp_plugin"
                       class="button button-primary"
                       target="_blank">
                        <?php esc_html_e( 'Manage Channels in Dashboard →', 'toran-lead-intelligence' ); ?>
                    </a>
                </p>

                <?php if ( $active_count > 0 ) :
                    $labels = array_map( static function ( $c ) { return $c['label']; }, $active_channels );
                ?>
                    <div class="toran-notice toran-notice-info">
                        <?php echo wp_kses_post( sprintf(
                            /* translators: %s: comma-separated list of fallback channel labels */
                            __( 'You also have local fallback channel(s) configured: <strong>%s</strong>. These are used only if your account&#8217;s channels are not set up.', 'toran-lead-intelligence' ),
                            esc_html( implode( ', ', $labels ) )
                        ) ); ?>
                    </div>
                <?php endif; ?>

            <?php endif; ?>
        </div>
        <?php
    }

    // ── Visibility tab ──────────────────────────────────────

    private function render_visibility_tab( $settings ) {
        ?>
        <div class="toran-section">
            <h2 class="toran-section-title"><?php esc_html_e( 'Visibility', 'toran-lead-intelligence' ); ?></h2>

            <table class="form-table">

                <tr>
                    <th scope="row"><?php esc_html_e( 'Show On', 'toran-lead-intelligence' ); ?></th>
                    <td>
                        <?php
                        $pages = [
                            'show_homepage' => __( 'Homepage', 'toran-lead-intelligence' ),
                            'show_pages'    => __( 'Pages',    'toran-lead-intelligence' ),
                            'show_posts'    => __( 'Posts (Articles, Blogs)', 'toran-lead-intelligence' ),
                        ];
                        foreach ( $pages as $key => $label ) :
                        ?>
                            <label class="toran-toggle-label" style="display:block; margin-bottom:6px;">
                                <input type="checkbox"
                                       name="toran_widget_settings[<?php echo esc_attr( $key ); ?>]"
                                       value="1"
                                       <?php checked( $settings[ $key ] ?? 1, 1 ); ?> />
                                <?php echo esc_html( $label ); ?>
                            </label>
                        <?php endforeach; ?>
                        <p class="description"><?php esc_html_e( 'Control which page types show the widget.', 'toran-lead-intelligence' ); ?></p>
                    </td>
                </tr>

                <tr>
                    <th scope="row"><?php esc_html_e( 'Device Visibility', 'toran-lead-intelligence' ); ?></th>
                    <td>
                        <label class="toran-toggle-label" style="display:block; margin-bottom:6px;">
                            <input type="checkbox"
                                   name="toran_widget_settings[show_desktop]"
                                   value="1"
                                   <?php checked( $settings['show_desktop'] ?? 1, 1 ); ?> />
                            <?php esc_html_e( 'Show on Desktop', 'toran-lead-intelligence' ); ?>
                        </label>
                        <label class="toran-toggle-label" style="display:block; margin-bottom:6px; margin-top:6px;">
                            <input type="checkbox"
                                   name="toran_widget_settings[show_mobile]"
                                   value="1"
                                   <?php checked( $settings['show_mobile'] ?? 1, 1 ); ?> />
                            <?php esc_html_e( 'Show on Mobile', 'toran-lead-intelligence' ); ?>
                        </label>
                        <p class="description"><?php esc_html_e( 'Control device type viewport rendering thresholds.', 'toran-lead-intelligence' ); ?></p>
                    </td>
                </tr>

                <?php if ( class_exists( 'WooCommerce' ) ) : ?>
                <tr>
                    <th scope="row"><?php esc_html_e( 'WooCommerce', 'toran-lead-intelligence' ); ?></th>
                    <td>
                        <label class="toran-toggle-label" style="display:block; margin-bottom:6px;">
                            <input type="checkbox"
                                   name="toran_widget_settings[woo_enabled]"
                                   value="1"
                                   <?php checked( $settings['woo_enabled'] ?? 1, 1 ); ?> />
                            <?php esc_html_e( 'Show "Ask about this product" button on product pages', 'toran-lead-intelligence' ); ?>
                        </label>
                        <label class="toran-toggle-label" style="display:block;">
                            <input type="checkbox"
                                   name="toran_widget_settings[woo_cart_enabled]"
                                   value="1"
                                   <?php checked( $settings['woo_cart_enabled'] ?? 1, 1 ); ?> />
                            <?php esc_html_e( 'Show inquiry button on cart page (reduces abandonment)', 'toran-lead-intelligence' ); ?>
                        </label>
                    </td>
                </tr>
                <?php endif; ?>

            </table>
        </div>
        <?php
    }

    // ── Premium tab ─────────────────────────────────────────

    private function render_premium_tab( $widget_type, $is_connected, $current_plan ) {
        $plans = $this->get_pricing_plans();
        ?>
        <div class="toran-section toran-premium-section">

            <div class="toran-premium-header">
                <h2><?php esc_html_e( 'Plans', 'toran-lead-intelligence' ); ?></h2>
                <p class="toran-subtitle"><?php esc_html_e( 'Nothing on this screen takes payment. Prices and availability are on the Toran pricing page.', 'toran-lead-intelligence' ); ?></p>
            </div>

            <?php if ( $is_connected ) : ?>
                <div class="toran-notice toran-notice-success" style="margin-bottom:24px;">
                    <?php echo wp_kses_post( sprintf(
                        /* translators: 1: plan name, 2: dashboard URL */
                        __( 'You\'re currently on the <strong>%1$s</strong> plan. To see your account, visit your <a href="%2$s" target="_blank">Toran dashboard</a>.', 'toran-lead-intelligence' ),
                        esc_html( $current_plan ),
                        esc_url( 'https://app.toranhq.com/dashboard?tab=billing&ref=wp_plugin' )
                    ) ); ?>
                </div>
            <?php else : ?>
                <div class="toran-notice toran-notice-info" style="margin-bottom:24px;">
                    <?php echo wp_kses_post( sprintf(
                        /* translators: %s: signup URL */
                        __( 'The free plan needs a Toran account. <a href="%s" target="_blank">Create your free account</a> to use it today.', 'toran-lead-intelligence' ),
                        esc_url( 'https://toranhq.com/signup?ref=wp_plugin&anon_id=' . get_option( 'toran_widget_id', '' ) )
                    ) ); ?>
                </div>
            <?php endif; ?>

            <div class="pricing-tiers">
                <?php foreach ( $plans as $plan ) :
                    $is_featured = ! empty( $plan['featured'] );
                    $is_current  = ( strtoupper( $plan['key'] ) === strtoupper( $current_plan ) ) && $is_connected;
                    ?>
                    <div class="pricing-tier tier-<?php echo esc_attr( strtolower( $plan['key'] ) ); ?> <?php echo $is_featured ? 'featured' : ''; ?> <?php echo $is_current ? 'current' : ''; ?>">

                        <?php if ( $is_current ) : ?>
                            <div class="tier-badge tier-badge-current"><?php esc_html_e( 'YOUR PLAN', 'toran-lead-intelligence' ); ?></div>
                        <?php elseif ( $is_featured ) : ?>
                            <div class="tier-badge tier-badge-popular"><?php esc_html_e( 'MOST POPULAR', 'toran-lead-intelligence' ); ?></div>
                        <?php endif; ?>

                        <div class="tier-header">
                            <h3><?php echo esc_html( $plan['name'] ); ?></h3>
                            <div class="tier-price">
                                <span class="price">$<?php echo esc_html( $plan['price'] ); ?></span>
                                <span class="period">/mo</span>
                            </div>
                        </div>

                        <div class="tier-body">
                            <p class="tier-description"><?php echo esc_html( $plan['description'] ); ?></p>
                            <ul class="tier-features">
                                <?php foreach ( $plan['features'] as $feature ) : ?>
                                    <li class="feature-yes">
                                        <?php echo wp_kses_post( $feature ); ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>

                        <div class="tier-footer">
                            <p class="tier-perfect-for"><?php echo esc_html( $plan['perfect_for'] ); ?></p>

                            <?php if ( $is_current ) : ?>
                                <button class="button" disabled><?php esc_html_e( 'Current Plan', 'toran-lead-intelligence' ); ?></button>
                            <?php elseif ( $plan['key'] === 'FREE' ) : ?>
                                <a href="https://toranhq.com/signup?ref=wp_plugin&anon_id=<?php echo esc_attr( get_option( 'toran_widget_id', '' ) ); ?>"
                                   class="button button-secondary"
                                   target="_blank">
                                    <?php esc_html_e( 'Get Started Free', 'toran-lead-intelligence' ); ?>
                                </a>
                            <?php else : ?>
                                <a href="https://toranhq.com/pricing?tier=<?php echo esc_attr( strtolower( $plan['key'] ) ); ?>&ref=wp_plugin"
                                   class="button <?php echo $is_featured ? 'button-primary button-hero' : 'button-secondary'; ?>"
                                   target="_blank">
                                    <?php printf(
                                        /* translators: %s: plan name (Pro, Business, etc.) */
                                        esc_html__( 'See %s on the pricing page', 'toran-lead-intelligence' ),
                                        esc_html( $plan['name'] )
                                    ); ?>
                                </a>
                            <?php endif; ?>

                            <?php if ( ! empty( $plan['note'] ) ) : ?>
                                <p class="tier-note"><?php echo esc_html( $plan['note'] ); ?></p>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="pricing-footer">
                <p class="toran-text-center">
                    <strong><?php esc_html_e( 'Paid plans include:', 'toran-lead-intelligence' ); ?></strong><br>
                    <?php esc_html_e( '30-day money-back guarantee • Cancel anytime • No hidden fees • No impression cap', 'toran-lead-intelligence' ); ?>
                </p>
                <p class="toran-text-center toran-mt-20">
                    <strong><?php esc_html_e( 'Local Currency Pricing:', 'toran-lead-intelligence' ); ?></strong><br>
                    <?php esc_html_e( 'Prices are automatically lower in India, Brazil, Turkey, and 50+ other countries - no coupon codes needed.', 'toran-lead-intelligence' ); ?>
                </p>
            </div>

        </div>
        <?php
    }

    // ── Pricing data ─────────────────────────────────────────

    /**
     * The plan cards shown on the Plans tab.
     *
     * WHY THESE ARE LITERALS AND NOT FETCHED: the only plan call this plugin
     * makes is validate-widget, and its response carries just
     * { valid, plan, widget_id, account_name } - the tier LABEL, no price and
     * no allowance. There is nothing on the wire to render a card from, so the
     * card copy has to live here and be kept honest by hand. If a catalogue
     * ever ships on that response, render from it and delete this table.
     *
     * KEEP IN STEP WITH:
     *   - the monthly allowances enforced by get_public_widget_config
     *   - the prices Paddle actually charges
     *
     * Current grid: Pro 24 USD / 500 conversations, Business 59 USD / 2,000
     * conversations.
     */
    private function get_pricing_plans() {
        return [
            [
                'key'         => 'FREE',
                'name'        => __( 'Free',     'toran-lead-intelligence' ),
                'price'       => 0,
                'description' => __( 'Everything you need to get started.', 'toran-lead-intelligence' ),
                'features'    => [
                    __( '2 Agents (Round-Robin)',        'toran-lead-intelligence' ),
                    __( '2 AI conversations/day - lead capture and channel buttons never pause', 'toran-lead-intelligence' ),
                    __( 'Schedule & Working Hours',      'toran-lead-intelligence' ),
                    __( 'No Impression Cap',             'toran-lead-intelligence' ),
                    __( 'Streaming AI Responses',        'toran-lead-intelligence' ),
                ],
                'perfect_for' => __( 'Perfect for: Solopreneurs & early-stage businesses.', 'toran-lead-intelligence' ),
            ],
            [
                'key'         => 'PRO',
                'name'        => __( 'Pro',      'toran-lead-intelligence' ),
                'price'       => 24,
                'description' => __( 'Add AI. Scale your team.', 'toran-lead-intelligence' ),
                'featured'    => true,
                'features'    => [
                    '<strong>' . __( '10 Agents (Seats)',    'toran-lead-intelligence' ) . '</strong>',
                    '<strong>' . __( '500 AI Conversations / Month', 'toran-lead-intelligence' ) . '</strong>',
                    __( 'AI Onboarding Pipeline',         'toran-lead-intelligence' ),
                    __( 'Chat Logs Dashboard',            'toran-lead-intelligence' ),
                    __( 'AI Copywriter (CTA Generation)', 'toran-lead-intelligence' ),
                    __( 'Knowledge Base Editor',          'toran-lead-intelligence' ),
                    __( 'Round-Robin Routing',            'toran-lead-intelligence' ),
                ],
                'perfect_for' => __( 'Perfect for: Growing teams of up to 10 people.', 'toran-lead-intelligence' ),
                'note'        => __( 'Reduced local prices detected automatically.', 'toran-lead-intelligence' ),
            ],
            [
                'key'         => 'BUSINESS',
                'name'        => __( 'Business', 'toran-lead-intelligence' ),
                'price'       => 59,
                'description' => __( 'Geo-routing, lead intelligence & ROI tracking.', 'toran-lead-intelligence' ),
                'features'    => [
                    '<strong>' . __( '25 Agents (Seats)',                  'toran-lead-intelligence' ) . '</strong>',
                    '<strong>' . __( '2,000 AI Conversations / Month',      'toran-lead-intelligence' ) . '</strong>',
                    '<strong>' . __( 'Geo-Routing (By Country / Region)',  'toran-lead-intelligence' ) . '</strong>',
                    '<strong>' . __( 'ROI Dashboard (Revenue Tracking)',   'toran-lead-intelligence' ) . '</strong>',
                    __( 'Lead Intelligence - Company Behind the Visit (identifiable company networks)', 'toran-lead-intelligence' ),
                    __( 'Document & PDF Intelligence',            'toran-lead-intelligence' ),
                    __( 'Everything in Pro',                      'toran-lead-intelligence' ),
                ],
                'perfect_for' => __( 'Perfect for: Established teams & agencies.', 'toran-lead-intelligence' ),
                'note'        => __( 'Regional discounts available in 50+ countries.', 'toran-lead-intelligence' ),
            ],
        ];
    }

    // ── Plan sync ────────────────────────────────────────────

    private function sync_plan() {
        // Only sync if already connected (widget_type = 'connected')
        if ( get_option( 'toran_widget_type' ) !== 'connected' ) return;
        if ( get_transient( 'toran_plan_cache' ) ) return;

        $widget_id = get_option( 'toran_widget_id', '' );
        if ( empty( $widget_id ) ) return;

        $result = $this->validate_widget_id( $widget_id );
        if ( $result ) {
            update_option( 'toran_plan_data', $result );
            set_transient( 'toran_plan_cache', true, 5 * MINUTE_IN_SECONDS );
        }
    }

    /**
     * AJAX: Connect account via Widget ID.
     *
     * Validates the Widget ID against the Toran API, then stores it
     * and marks the plugin as connected. No API key required.
     */
    public function ajax_verify_api_key() {
        check_ajax_referer( 'toran_admin', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Permission denied.', 'toran-lead-intelligence' ) );
        }

        // Use the dedicated sanitize_widget_id() validator (regex-checked
        // format) instead of generic sanitize_text_field(). The validator was registered via register_setting() but
        // never actually invoked here because the connect flow is AJAX, not
        // a Settings API form. Wiring it explicitly enforces the
        // wp_anon_<uuid> OR alphanumeric-10-50-char formats at the
        // boundary, rejecting malformed input (including injection
        // attempts) before the API round-trip.
        $widget_id_raw = isset( $_POST['widget_id'] ) ? wp_unslash( $_POST['widget_id'] ) : '';
        $widget_id     = $this->sanitize_widget_id( $widget_id_raw );

        if ( empty( $widget_id ) ) {
            wp_send_json_error( __( 'Please enter your Widget ID.', 'toran-lead-intelligence' ) );
        }

        $result = $this->validate_widget_id( $widget_id );
        if ( ! $result ) {
            wp_send_json_error( __( 'Widget ID not found. Please check your Toran dashboard and try again.', 'toran-lead-intelligence' ) );
        }

        // Handle specific error codes returned by validate-widget
        if ( isset( $result['error'] ) ) {
            switch ( $result['error'] ) {
                case 'not_claimed':
                    wp_send_json_error( __( 'No Toran account linked yet. Create a free account using the link above, then click Connect.', 'toran-lead-intelligence' ) );
                    break;
                case 'domain_mismatch':
                    wp_send_json_error( __( 'This Widget ID is registered to a different site. Please use the Widget ID from your Toran dashboard for this site.', 'toran-lead-intelligence' ) );
                    break;
                default:
                    $remote_msg = isset( $result['message'] ) && is_string( $result['message'] )
                        ? $result['message']
                        : __( 'Connection failed. Please try again.', 'toran-lead-intelligence' );
                    wp_send_json_error( $remote_msg );
            }
        }

        update_option( 'toran_widget_id',   $widget_id );
        update_option( 'toran_widget_type', 'connected' );
        update_option( 'toran_plan_data',   $result );
        delete_transient( 'toran_plan_cache' );

        wp_send_json_success( [
            'message' => sprintf(
                /* translators: %s: uppercase plan name (FREE, PRO, BUSINESS) */
                __( 'Connected! Plan: %s', 'toran-lead-intelligence' ),
                strtoupper( $result['plan'] ?? 'FREE' )
            ),
            'plan'    => $result['plan'] ?? 'FREE',
        ] );
    }

    /**
     * AJAX: Disconnect — resets back to anonymous mode.
     *
     * Generates BOTH a fresh widget ID AND a fresh auth key. Rotating
     * only the widget ID would leave the old `toran_auth_key` bound
     * to two widget IDs in the Supabase DB: the abandoned previous row and
     * the new anonymous one. Foot-gun for slot enumeration — a malicious WP
     * admin could disconnect/reconnect repeatedly to scrape `wp_anon_*` widget
     * IDs against the same auth key. Rotating both atomically closes that gap.
     */
    public function ajax_disconnect() {
        check_ajax_referer( 'toran_admin', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Permission denied.', 'toran-lead-intelligence' ) );
        }

        // Generate a fresh anonymous ID + fresh auth key (see class
        // doc above). Both must rotate together; the
        // SHA-256 hash of the new auth key gets claimed by the new widget
        // row on its first save-wp-widget call (per save-wp-widget/index.ts
        // line 147 "claim" path).
        $anon_id  = toran_generate_uuid();
        $auth_key = bin2hex( random_bytes( 32 ) ); // 64 hex chars, matches activation
        update_option( 'toran_widget_id',   $anon_id );
        update_option( 'toran_auth_key',    $auth_key );
        update_option( 'toran_widget_type', 'anonymous' );
        delete_option( 'toran_plan_data' );
        delete_transient( 'toran_plan_cache' );

        wp_send_json_success( [ 'message' => __( 'Disconnected.', 'toran-lead-intelligence' ) ] );
    }

    /**
     * Validates a Widget ID against the Toran API.
     * Returns the plan data array on success, false on failure.
     *
     * The endpoint is public (no auth header) — the Widget ID IS the credential.
     * Expected response: { "valid": true, "plan": "pro", "widget_id": "tr_xyz" }
     */
    private function validate_widget_id( $widget_id ) {
        $supabase_url = 'https://xtksrapwejohwwldyrru.supabase.co/functions/v1/validate-widget';
        $url = add_query_arg( 'widget_id', rawurlencode( $widget_id ), $supabase_url );

        $response = wp_remote_get( $url, [
            'headers' => [
                'Content-Type' => 'application/json',
                'Referer'      => home_url( '/' ),  // Send site URL for domain verification
            ],
            'timeout' => 10,
        ] );

        if ( is_wp_error( $response ) ) return false;

        $body = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( ! is_array( $body ) ) return false;

        // Return body for both success AND structured errors (not_claimed, domain_mismatch)
        // The caller inspects $body['valid'] and $body['error'] to decide what to do.
        if ( ! empty( $body['valid'] ) ) return $body;
        if ( ! empty( $body['error'] ) ) return $body;  // Pass error payload up

        return false;
    }

    /**
     * Asks validate-key whether a tk_live_ key is a real Toran API key: the same
     * lookup track-revenue uses. 'valid' and 'invalid' are answers from Toran;
     * 'unknown' (network error, 429 rate limit, 5xx, unreadable body) fails open.
     */
    private function validate_revenue_key( $key ) {
        $response = wp_remote_get( 'https://xtksrapwejohwwldyrru.supabase.co/functions/v1/validate-key', [
            'headers' => [ 'Authorization' => 'Bearer ' . $key ],
            'timeout' => 6,
        ] );
        if ( is_wp_error( $response ) ) return [ 'status' => 'unknown' ];

        $code = (int) wp_remote_retrieve_response_code( $response );
        $body = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( $code === 200 && is_array( $body ) && ! empty( $body['valid'] ) ) {
            return [ 'status' => 'valid', 'account' => sanitize_text_field( $body['account_name'] ?? '' ) ];
        }
        if ( $code === 400 || $code === 403 ) return [ 'status' => 'invalid' ];
        return [ 'status' => 'unknown' ];
    }
}

new Toran_Settings();
