/**
 * Toran WooCommerce checkout visitor-ID injector.
 *
 * Reads toran_vid from localStorage and writes it to the hidden field
 * (#toran_visitor_id) so the server-side order processor can attribute
 * revenue back to the originating visitor session.
 *
 * Re-fills on WooCommerce's updated_checkout event because WC re-renders
 * the checkout form via AJAX on shipping/payment changes.
 */
(function () {
    'use strict';

    function fillVisitorIdField() {
        try {
            var field = document.getElementById('toran_visitor_id');
            if (!field) {
                return;
            }
            var vid = window.localStorage.getItem('toran_vid');
            if (vid) {
                field.value = vid;
            }
        } catch (e) {
            // localStorage unavailable (private mode, blocked, etc.) — skip silently
        }
    }

    fillVisitorIdField();

    // WooCommerce re-renders the checkout form on shipping/payment changes.
    // jQuery is always available on the WC checkout page.
    if (typeof window.jQuery !== 'undefined') {
        window.jQuery(document.body).on('updated_checkout', fillVisitorIdField);
    }
})();
