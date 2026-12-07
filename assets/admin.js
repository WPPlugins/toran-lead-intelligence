/**
 * Toran WordPress Plugin - Admin JavaScript
 * Version: 1.0.0
 */

(function ($) {
    'use strict';

    // DOM Ready
    $(document).ready(function () {

        // Initialize Color Picker
        if (typeof $.fn.wpColorPicker !== 'undefined') {
            $('.toran-color-picker').wpColorPicker({
                change: function (event, ui) {
                    // Optional: Preview color change in real-time
                    var color = ui.color.toString();
                    // Could add live preview here if needed
                }
            });
        }

        // Form Validation
        $('form').on('submit', function (e) {
            var widgetId = $('input[name="toran_widget_id"]').val();

            // Validate widget ID format (if it's not anonymous)
            if (widgetId && !widgetId.startsWith('wp_anon_') && widgetId.length < 10) {
                alert('Widget ID seems invalid. Please check your settings.');
                return false;
            }

            // Add loading state
            $(this).addClass('toran-loading');
        });

        // Settings Saved Notice
        if (window.location.search.indexOf('settings-updated=true') > -1) {
            // Scroll to top to show success message
            $('html, body').animate({ scrollTop: 0 }, 300);
        }

        // Connect via Widget ID
        $('#toran-verify-key').on('click', function () {
            var $btn     = $(this);
            var $result  = $('#toran-verify-result');
            var widgetId = $('#toran_connect_widget_id').val().trim();

            if ( !widgetId ) {
                $result.removeClass('toran-verify-success').addClass('toran-verify-error').text('Please enter your Widget ID.');
                return;
            }

            $btn.prop('disabled', true).text('Connecting…');
            $result.removeClass('toran-verify-success toran-verify-error').text('');

            $.post(toranAdmin.ajaxurl, {
                action:    'toran_verify_api_key',
                nonce:     toranAdmin.nonce,
                widget_id: widgetId,
            })
            .done(function (response) {
                if (response.success) {
                    $result.removeClass('toran-verify-error').addClass('toran-verify-success').text(response.data.message);
                    setTimeout(function () { location.reload(); }, 1500);
                } else {
                    $result.removeClass('toran-verify-success').addClass('toran-verify-error').text(response.data);
                    $btn.prop('disabled', false).text('Connect');
                }
            })
            .fail(function () {
                $result.removeClass('toran-verify-success').addClass('toran-verify-error').text(toranAdmin.strings.error);
                $btn.prop('disabled', false).text('Connect');
            });
        });

        // Disconnect
        $('#toran-disconnect').on('click', function () {
            if ( !confirm('Disconnect your Toran account? The widget will revert to anonymous mode.') ) return;
            var $btn = $(this);
            $btn.prop('disabled', true).text('Disconnecting…');
            $.post(toranAdmin.ajaxurl, {
                action: 'toran_disconnect',
                nonce:  toranAdmin.nonce,
            })
            .done(function (response) {
                if (response.success) {
                    location.reload();
                } else {
                    $btn.prop('disabled', false).text('Disconnect');
                }
            })
            .fail(function () {
                $btn.prop('disabled', false).text('Disconnect');
            });
        });

        // Connect Account Button Handler
        $('.toran-connect-account').on('click', function (e) {
            // Track that user clicked connect
            if (typeof window.gtag !== 'undefined') {
                gtag('event', 'connect_account_click', {
                    'event_category': 'wordpress_plugin',
                    'event_label': 'settings_page'
                });
            }
        });

        // Upgrade Button Tracking
        $('.button-primary[href*="toranhq.com"]').on('click', function (e) {
            var plan = $(this).data('plan') || 'unknown';

            if (typeof window.gtag !== 'undefined') {
                gtag('event', 'upgrade_click', {
                    'event_category': 'wordpress_plugin',
                    'event_label': plan
                });
            }
        });

        // Tab Switching Enhancement
        $('.nav-tab').on('click', function (e) {
            // Remove loading state from previous form if it exists
            $('form').removeClass('toran-loading');
        });

        // Checkbox Dependencies (show/hide related fields)
        $('input[name="toran_widget_settings[enabled]"]').on('change', function () {
            var isEnabled = $(this).is(':checked');
            if (!isEnabled) {
                if (!confirm('Are you sure you want to disable the widget? Visitors won\'t see it on your site.')) {
                    $(this).prop('checked', true);
                }
            }
        });

        // CTA field show/hide based on toggle
        $('#toran_show_cta').on('change', function () {
            if ($(this).is(':checked')) {
                $('#toran-cta-field').slideDown(150);
            } else {
                $('#toran-cta-field').slideUp(150);
            }
        });

        // WooCommerce settings dependency
        $('input[name="toran_widget_settings[woo_enabled]"]').on('change', function () {
            var $cartCheckbox = $('input[name="toran_widget_settings[woo_cart_enabled]"]');
            var $cartRow = $cartCheckbox.closest('tr');

            if ($(this).is(':checked')) {
                $cartRow.slideDown();
            } else {
                $cartRow.slideUp();
                $cartCheckbox.prop('checked', false);
            }
        }).trigger('change');

        // Analytics Refresh (if needed in future)
        $('.toran-refresh-stats').on('click', function (e) {
            e.preventDefault();
            var $btn = $(this);
            var $dashboard = $('.toran-analytics-dashboard');

            $btn.prop('disabled', true).text('Refreshing...');
            $dashboard.addClass('toran-loading');

            // Reload page to refresh stats
            setTimeout(function () {
                location.reload();
            }, 500);
        });

        // Copy Widget ID to Clipboard
        $('.toran-copy-widget-id').on('click', function (e) {
            e.preventDefault();
            var widgetId = $('input[name="toran_widget_id"]').val();

            if (navigator.clipboard) {
                navigator.clipboard.writeText(widgetId).then(function () {
                    alert('Widget ID copied to clipboard!');
                }).catch(function () {
                    // Clipboard write failed — fall through to execCommand fallback
                    var $temp = $('<input>');
                    $('body').append($temp);
                    $temp.val(widgetId).select();
                    document.execCommand('copy');
                    $temp.remove();
                    alert('Widget ID copied to clipboard!');
                });
            } else {
                // Fallback for browsers without clipboard API
                var $fb = $('<input>');
                $('body').append($fb);
                $fb.val(widgetId).select();
                document.execCommand('copy');
                $fb.remove();
                alert('Widget ID copied to clipboard!');
            }
        });

        // Premium Tab - Feature Comparison Toggle
        $('.toran-show-comparison').on('click', function (e) {
            e.preventDefault();
            $('.toran-feature-comparison').slideToggle();
        });

        // Help/Info Tooltips (if added in future)
        $('.toran-help-tooltip').on('mouseenter', function () {
            var $tooltip = $(this).find('.tooltip-content');
            $tooltip.fadeIn(200);
        }).on('mouseleave', function () {
            var $tooltip = $(this).find('.tooltip-content');
            $tooltip.fadeOut(200);
        });

        // Shortcode Copy Helper
        $('.toran-copy-shortcode').on('click', function (e) {
            e.preventDefault();
            var shortcode = $(this).data('shortcode');

            if (navigator.clipboard) {
                navigator.clipboard.writeText(shortcode).then(function () {
                    alert('Shortcode copied to clipboard!');
                });
            }
        });

    }); // End DOM Ready

    // Helper Functions
    window.Toran = window.Toran || {};

    /**
     * Show temporary success message
     */
    window.Toran.showSuccess = function (message) {
        var $notice = $('<div class="notice notice-success is-dismissible"><p>' + message + '</p></div>');
        $('.toran-admin-wrap h1').after($notice);

        setTimeout(function () {
            $notice.fadeOut(function () {
                $(this).remove();
            });
        }, 3000);
    };

    /**
     * Show temporary error message
     */
    window.Toran.showError = function (message) {
        var $notice = $('<div class="notice notice-error is-dismissible"><p>' + message + '</p></div>');
        $('.toran-admin-wrap h1').after($notice);
    };

})(jQuery);
