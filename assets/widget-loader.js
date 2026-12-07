/**
 * Toran widget loader (WordPress plugin)
 *
 * Reads window.toranSettings (set via wp_add_inline_script in PHP) and:
 *   1. Injects the CDN-hosted widget.js
 *   2. Forwards toran_widget_event events to admin-ajax.php for local analytics
 */
(function () {
    'use strict';

    if (typeof window === 'undefined' || !window.toranSettings) {
        return;
    }

    var settings = window.toranSettings;

    // 1. Inject the CDN widget script
    if (settings.cdnUrl && document.body) {
        // Preconnect hint — parallelize TCP+TLS handshake to cdn.toranhq.com
        // with HTML parsing. Saves ~100-300 ms cold-load. crossorigin MUST
        // match the actual fetch's CORS mode (anonymous) for the browser to
        // honor the hint. Goes in <head> if available, else <body> (still
        // works in body, just slightly less effective).
        var preconnectTarget = document.head || document.body;
        var preconnect = document.createElement('link');
        preconnect.rel = 'preconnect';
        try {
            preconnect.href = new URL(settings.cdnUrl).origin;
        } catch (e) {
            preconnect.href = 'https://cdn.toranhq.com';
        }
        preconnect.crossOrigin = 'anonymous';
        preconnectTarget.appendChild(preconnect);

        var script = document.createElement('script');
        script.src = settings.cdnUrl;
        // Dynamically-inserted scripts execute asynchronously by default per
        // the HTML spec — `script.defer` has NO EFFECT here (only works on
        // parser-inserted <script> tags). Setting async=false would force
        // in-document-order execution; we don't need that (only one script
        // injected) and the widget's init() gates on DOMContentLoaded
        // (widget-loader.tsx:1187-1191) so execution timing doesn't matter.
        // Keeping `async = true` explicit so future readers don't add
        // `defer = true` thinking it does something.
        script.async = true;
        script.crossOrigin = 'anonymous';
        script.onerror = function () {
            if (window.console && typeof window.console.error === 'function') {
                window.console.error('[Toran] Failed to load widget.js');
            }
        };
        document.body.appendChild(script);
    }

    // 2. Forward widget events to local analytics endpoint
    var ajax = settings.ajax;
    if (ajax && ajax.url && ajax.nonce && ajax.widgetId) {
        document.addEventListener('toran_widget_event', function (e) {
            if (!e || !e.detail || !e.detail.type) {
                return;
            }
            var body = new URLSearchParams({
                action:     'toran_track',
                nonce:      ajax.nonce,
                widget_id:  ajax.widgetId,
                event_type: e.detail.type,
                page_url:   window.location.href,
                page_title: document.title
            });
            try {
                window.fetch(ajax.url, {
                    method:    'POST',
                    headers:   { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body:      body.toString(),
                    keepalive: true
                });
            } catch (err) {
                // fetch unavailable — drop the event silently
            }
        });
    }
})();
