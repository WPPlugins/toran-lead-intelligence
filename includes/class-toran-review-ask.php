<?php
/**
 * Toran Review Ask — one honest, finite WordPress.org review request.
 *
 * WHY A LOCAL SIGNAL (read this before "improving" it):
 *
 * The obvious trigger for a review ask is "the first lead Toran delivered from
 * this site". The plugin CANNOT see that, and pretending otherwise would put a
 * claim on screen that we cannot back:
 *
 *   - Leads are delivered by Toran's backend (WhatsApp / email / push). They
 *     never travel through WordPress, so there is no local row to read.
 *   - The plugin's own `{prefix}_toran_analytics` table is fed by
 *     `assets/widget-loader.js`, which listens for a `toran_widget_event`
 *     DOM event. The shipped CDN widget never dispatches that event, so the
 *     table is always empty. That is exactly why 1.0.1 removed the Analytics
 *     tab ("the widget did not emit those events, so the panel always read
 *     zero"). It is not a usable signal.
 *   - No public Toran endpoint exposes a lead count for a widget. The two
 *     endpoints the plugin already talks to return a publish result
 *     (save-wp-widget) and plan data (validate-widget). Neither carries lead
 *     state, and inventing a new phone-home just to time a review nudge would
 *     add a hostname to the readme's Privacy Policy section for no user
 *     benefit.
 *
 * So the signal is the strongest thing the plugin can observe FIRST-HAND with
 * zero new network calls and zero new visitor data: the widget actually
 * rendered for non-admin front-end requests on N separate days. That means the
 * site has real traffic, the widget is enabled, and at least one channel is
 * configured (with none, `Toran_Widget` suppresses the render entirely). It is
 * proof the plugin is doing its job on a live site — it is NOT proof a lead was
 * delivered, and the on-screen copy says only what this signal supports.
 *
 * EXTENSION POINT: if a future release adds a real per-widget lead marker to
 * an endpoint the plugin already calls (e.g. `first_lead_at` on the
 * validate-widget response), feed it into `should_ask()` as an extra signal
 * key and tighten the copy to match. Do not add a network call that exists
 * only to time this notice.
 *
 * WP.ORG COMPLIANCE NOTES (Guidelines 9 and 11):
 *   - Nothing is offered in exchange for a review. No discount, no unlock, no
 *     "rate us 5 stars". Incentivised reviews get plugins delisted.
 *   - No review gating: the notice never asks "are you happy?" first and never
 *     routes unhappy users somewhere else. One neutral ask, same link for
 *     everyone, negative reviews just as reachable as positive ones.
 *   - Finite by construction: the notice can appear at most twice in the
 *     lifetime of an install (once, plus one 30-day snooze), and every path
 *     out of it is permanent. There is no nag loop.
 *   - Non-blocking: a standard admin notice on two screens (this plugin's own
 *     settings page and the Plugins list). Nothing is hidden behind it.
 *   - The notice deliberately does NOT use `is-dismissible`. That class only
 *     hides the notice client-side for the current page load; without a
 *     persistence round-trip the notice would reappear on the very next
 *     screen, which is the nag pattern the guideline exists to prevent. The
 *     three explicit buttons all persist a decision instead.
 *
 * @package Toran
 * @since   1.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Toran_Review_Ask {

    /** Persisted decision state (array; see normalize_state()). */
    const OPTION_STATE = 'toran_review_ask_state';

    /** Count of separate days the widget rendered for a visitor. */
    const OPTION_DAYS = 'toran_widget_served_days';

    /** Site-local Y-m-d of the most recently counted day. */
    const OPTION_LAST_DAY = 'toran_widget_served_last_day';

    /** Separate render days required before the ask is allowed. */
    const MIN_SERVED_DAYS = 7;

    /** Length of the single "Maybe later" snooze, in days. */
    const SNOOZE_DAYS = 30;

    /** How many times "Maybe later" is honoured before the ask closes forever. */
    const MAX_SNOOZES = 1;

    /** WordPress.org review form for this plugin's slug. */
    const REVIEW_URL = 'https://wordpress.org/support/plugin/toran-lead-intelligence/reviews/#new-post';

    /** Admin screens the notice may appear on. Nowhere else. */
    const ALLOWED_SCREENS = [ 'settings_page_toran-settings', 'plugins' ];

    // ─────────────────────────────────────────────────────────────
    //  Pure logic — no WordPress calls below this line until the
    //  "WordPress glue" section. Unit-tested by
    //  _scripts/test-review-ask.php (dev-only, never shipped).
    // ─────────────────────────────────────────────────────────────

    /**
     * Coerce any stored value into the canonical state shape.
     *
     * Corrupt or absent state means "never asked yet", which is the safe
     * default: worst case the owner sees the ask once.
     *
     * @param mixed $raw Value straight out of get_option().
     * @return array{status:string,snoozes:int,wake_at:int}
     */
    public static function normalize_state( $raw ) {
        $status = 'pending';
        if ( is_array( $raw ) && isset( $raw['status'] ) && in_array( $raw['status'], [ 'pending', 'snoozed', 'closed' ], true ) ) {
            $status = $raw['status'];
        }

        $snoozes = ( is_array( $raw ) && isset( $raw['snoozes'] ) && is_numeric( $raw['snoozes'] ) )
            ? max( 0, (int) $raw['snoozes'] )
            : 0;

        $wake_at = ( is_array( $raw ) && isset( $raw['wake_at'] ) && is_numeric( $raw['wake_at'] ) )
            ? max( 0, (int) $raw['wake_at'] )
            : 0;

        return [
            'status'  => $status,
            'snoozes' => $snoozes,
            'wake_at' => $wake_at,
        ];
    }

    /**
     * Should the review notice be shown right now?
     *
     * @param array $state  Canonical state from normalize_state().
     * @param array $signal { served_days:int, has_channel:bool, enabled:bool }
     * @param int   $now    Current unix timestamp.
     * @return bool
     */
    public static function should_ask( array $state, array $signal, $now ) {
        if ( $state['status'] === 'closed' ) {
            return false;
        }

        // The widget must actually be working: switched on, at least one
        // channel configured (otherwise Toran_Widget suppresses the render),
        // and observed on enough separate days to rule out a test install.
        if ( empty( $signal['enabled'] ) || empty( $signal['has_channel'] ) ) {
            return false;
        }

        $served_days = isset( $signal['served_days'] ) && is_numeric( $signal['served_days'] )
            ? (int) $signal['served_days']
            : 0;
        if ( $served_days < self::MIN_SERVED_DAYS ) {
            return false;
        }

        if ( $state['status'] === 'snoozed' && (int) $now < $state['wake_at'] ) {
            return false;
        }

        return true;
    }

    /**
     * Advance the state machine.
     *
     *   review  → closed  (asked once, never again; we never verify a review
     *                      was actually left, and we must not)
     *   never   → closed
     *   later   → snoozed for SNOOZE_DAYS, but only MAX_SNOOZES times; the
     *             next "later" closes it for good
     *   other   → unchanged
     *
     * @param array  $state  Canonical state.
     * @param string $action One of review|later|never.
     * @param int    $now    Current unix timestamp.
     * @return array{status:string,snoozes:int,wake_at:int}
     */
    public static function apply_action( array $state, $action, $now ) {
        if ( $action === 'review' || $action === 'never' ) {
            return [ 'status' => 'closed', 'snoozes' => $state['snoozes'], 'wake_at' => 0 ];
        }

        if ( $action === 'later' ) {
            if ( $state['snoozes'] >= self::MAX_SNOOZES ) {
                return [ 'status' => 'closed', 'snoozes' => $state['snoozes'], 'wake_at' => 0 ];
            }
            return [
                'status'  => 'snoozed',
                'snoozes' => $state['snoozes'] + 1,
                'wake_at' => (int) $now + ( self::SNOOZE_DAYS * DAY_IN_SECONDS ),
            ];
        }

        return $state;
    }

    /**
     * Decide whether today is a new render day.
     *
     * Returns null when the day was already counted, so the caller can skip
     * the option writes entirely — this runs on front-end page loads, so at
     * most one write per day is the whole point.
     *
     * @param mixed  $stored_days     Current counter (any type; coerced).
     * @param mixed  $stored_last_day Last counted Y-m-d (any type; coerced).
     * @param string $today           Site-local Y-m-d for this request.
     * @return array{days:int,last_day:string}|null
     */
    public static function record_served_day( $stored_days, $stored_last_day, $today ) {
        if ( is_string( $stored_last_day ) && $stored_last_day === $today ) {
            return null;
        }

        $days = is_numeric( $stored_days ) ? max( 0, (int) $stored_days ) : 0;

        return [
            'days'     => $days + 1,
            'last_day' => $today,
        ];
    }

    // ─────────────────────────────────────────────────────────────
    //  WordPress glue
    // ─────────────────────────────────────────────────────────────

    public static function init() {
        add_action( 'admin_notices', [ __CLASS__, 'maybe_render_notice' ] );
        add_action( 'admin_post_toran_review_ask', [ __CLASS__, 'handle_action' ] );
        add_filter( 'plugin_row_meta', [ __CLASS__, 'add_row_meta_link' ], 10, 2 );
    }

    /**
     * Count today as a render day. Called from Toran_Widget once the widget
     * has cleared every suppression check and is genuinely being enqueued.
     *
     * Requests from the site's own administrators are not counted — an owner
     * previewing their own site is not evidence the widget is serving
     * visitors, and the ask should be earned by real traffic.
     */
    public static function note_widget_served() {
        if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
            return;
        }
        if ( is_user_logged_in() && current_user_can( 'manage_options' ) ) {
            return;
        }

        $update = self::record_served_day(
            get_option( self::OPTION_DAYS, 0 ),
            get_option( self::OPTION_LAST_DAY, '' ),
            current_time( 'Y-m-d' )
        );

        if ( $update === null ) {
            return;
        }

        update_option( self::OPTION_DAYS, $update['days'] );
        update_option( self::OPTION_LAST_DAY, $update['last_day'] );
    }

    /** Build the observable signal from local state only. */
    private static function current_signal() {
        $settings = get_option( 'toran_widget_settings', [] );
        if ( ! is_array( $settings ) ) {
            $settings = [];
        }

        return [
            'served_days' => (int) get_option( self::OPTION_DAYS, 0 ),
            'has_channel' => ! empty( toran_build_channels_from_settings( $settings ) ),
            'enabled'     => ! empty( $settings['enabled'] ),
        ];
    }

    /** Action URL carrying a nonce for one of review|later|never. */
    private static function action_url( $action ) {
        return wp_nonce_url(
            add_query_arg(
                [ 'action' => 'toran_review_ask', 'do' => $action ],
                admin_url( 'admin-post.php' )
            ),
            'toran_review_ask'
        );
    }

    public static function maybe_render_notice() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        if ( ! function_exists( 'get_current_screen' ) ) {
            return;
        }
        $screen = get_current_screen();
        if ( ! $screen || ! in_array( $screen->id, self::ALLOWED_SCREENS, true ) ) {
            return;
        }

        $state = self::normalize_state( get_option( self::OPTION_STATE, [] ) );
        if ( ! self::should_ask( $state, self::current_signal(), time() ) ) {
            return;
        }

        $days = (int) get_option( self::OPTION_DAYS, 0 );
        ?>
        <div class="notice notice-info">
            <p>
                <strong><?php esc_html_e( 'Toran', 'toran-lead-intelligence' ); ?></strong>
            </p>
            <p>
                <?php
                // Single form rather than _n(): the notice cannot render below
                // MIN_SERVED_DAYS (7), so the singular branch is unreachable,
                // and _scripts/make-pot.py does not extract _n() calls — a
                // plural string here would silently drop out of the .pot and
                // become untranslatable.
                printf(
                    /* translators: %d: number of separate days the widget was shown to visitors */
                    esc_html__( 'Your Toran widget has now been shown to visitors on %d separate days.', 'toran-lead-intelligence' ),
                    (int) $days
                );
                ?>
                <?php esc_html_e( 'If it is bringing you conversations you would otherwise have missed, a short review on WordPress.org helps other small businesses find it.', 'toran-lead-intelligence' ); ?>
            </p>
            <p>
                <a href="<?php echo esc_url( self::action_url( 'review' ) ); ?>" class="button button-primary">
                    <?php esc_html_e( 'Leave a review', 'toran-lead-intelligence' ); ?>
                </a>
                <a href="<?php echo esc_url( self::action_url( 'later' ) ); ?>" class="button" style="margin-left:6px;">
                    <?php esc_html_e( 'Maybe later', 'toran-lead-intelligence' ); ?>
                </a>
                <a href="<?php echo esc_url( self::action_url( 'never' ) ); ?>" class="button-link" style="margin-left:12px;">
                    <?php esc_html_e( 'Already did, or no thanks', 'toran-lead-intelligence' ); ?>
                </a>
            </p>
        </div>
        <?php
    }

    /**
     * Record the owner's decision, then send them where they asked to go.
     *
     * "Leave a review" redirects straight to the WordPress.org review form —
     * a hardcoded constant, which is why this uses wp_redirect() rather than
     * wp_safe_redirect() (the latter blocks off-host destinations).
     */
    public static function handle_action() {
        check_admin_referer( 'toran_review_ask' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have sufficient permissions to do that.', 'toran-lead-intelligence' ) );
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- check_admin_referer() above already verified the nonce for this request.
        $do = isset( $_GET['do'] ) ? sanitize_key( wp_unslash( $_GET['do'] ) ) : '';

        $state = self::apply_action(
            self::normalize_state( get_option( self::OPTION_STATE, [] ) ),
            $do,
            time()
        );
        update_option( self::OPTION_STATE, $state );

        if ( $do === 'review' ) {
            wp_redirect( self::REVIEW_URL );
            exit;
        }

        wp_safe_redirect( wp_get_referer() ?: admin_url( 'options-general.php?page=toran-settings' ) );
        exit;
    }

    /**
     * Permanent, non-nagging way to reach the review form: a link in the
     * plugin's own row on the Plugins screen. Always available, never
     * interrupts anything, unaffected by the notice state.
     */
    public static function add_row_meta_link( $links, $file ) {
        if ( defined( 'TORAN_PLUGIN_BASENAME' ) && $file === TORAN_PLUGIN_BASENAME ) {
            $links[] = '<a href="' . esc_url( self::REVIEW_URL ) . '" target="_blank" rel="noopener noreferrer">'
                . esc_html__( 'Review on WordPress.org', 'toran-lead-intelligence' )
                . '</a>';
        }
        return $links;
    }
}
