=== Toran - WhatsApp Chat Button, AI Chat Widget & Lead Capture ===
Contributors: erezavital
Tags: whatsapp, click to chat, chat widget, chatbot, lead capture
Requires at least: 6.2
Tested up to: 7.1
Stable tag: 1.1.4
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Free WhatsApp chat button and click-to-chat widget. Capture leads, route them to your team, answer with AI. No account needed to start.

== Description ==

Free WhatsApp chat button and click-to-chat widget for WordPress. A visitor taps it, picks a channel, types their question, and the conversation opens in your WhatsApp, your email or your phone with what they wrote already filled in.

**Leads land where you will actually see them.** With WhatsApp there is no separate operator app to install and no push notification to miss: the chat opens in the WhatsApp inbox you already read all day. Nothing waits for you in a dashboard you have to remember to log into.

Add one contact channel and the chat button goes live. Nothing shows on your site until you do. No account, no signup form, no credit card, no trial clock counting down.

**How this plugin works:** the chat's JavaScript is served from Toran's CDN (`cdn.toranhq.com`) at runtime, and the optional AI, routing and analytics features run on Toran's servers (toranhq.com). Every hostname the plugin touches, what triggers each call and exactly what is sent are listed under "Privacy, data and third-party services" further down this page.

### What you get with no account at all

- **A chat button** in the corner of your site, on the channels you choose: WhatsApp, Email, Phone, SMS
- **Every channel you configure is shown.** Nothing is held back while the chat runs unclaimed
- **A compose box** so the visitor writes their message inside the chat, and it arrives prefilled in the channel they picked
- **WooCommerce buttons** - "Ask about this product" on product pages and "Chat with us" on the cart
- **Appearance** - colour, position, bubble text, call-to-action toggle
- **Visibility rules** - per page type, per device, per WooCommerce context
- **Shortcode** - `[toran_button text="Chat now"]` opens the chat from anywhere in your content

In this mode the only thing Toran receives is your chat's settings, when you save them. No visitor data is collected until you connect an account (see "Privacy, data and third-party services").

### What a free Toran account adds

Some things cannot run inside a WordPress plugin: AI replies need a model, Telegram needs a bot token, and sharing leads across a team needs somewhere shared to keep score. Those run on Toran's servers, which is why they ask for an account. A free account costs nothing.

- **AI concierge.** The chat answers questions itself. During setup it is trained once from your own website, so it can answer "what do you charge" and "are you open Sunday" without you writing anything. Editing what it knows by hand is a Pro feature
- **2 AI conversations per day**, counted on your own local calendar day, so the allowance comes back every morning
- **Lead capture that is stored and yours.** One required field, the contact detail. The message is optional
- **Round-robin routing across 2 teammates.** Each new visitor goes to the next person in turn instead of everyone landing on one phone
- **Working hours**, so the chat offers something different when you are closed
- **Telegram** as a channel, plus Calendar and Maps
- **A Monday email** telling you what the chat caught last week. Every plan gets it, and a quiet week gets no email

Three limits on the free plan, said here rather than discovered later:

- A connected free chat serves the **first two channels** in your list, in list order rather than the order you switched them on, so put the one that must be live at the top. Configure four and two of them render. Pro and Business serve every channel you configure
- The chat carries a small Toran badge. Paid plans remove it
- One chat per account, so one site

### When the AI allowance runs out, the chat keeps working

When the day's AI conversations are used up, the AI stops answering and everything else carries on: the WhatsApp, Email, Phone and SMS buttons still open, lead capture still records, routing still routes. There is no overage charge, because there is nothing metered to overrun. The allowance refills tomorrow.

### A conversation is the billing unit, not a message

AI chat tools are commonly metered per message or per resolved ticket. Toran counts conversations. If a visitor asks five follow-up questions in the same chat, that is one conversation and not five, and the follow-up turns cost nothing. It is worth checking that unit against any other tool you are comparing, because it changes the real price more than the headline number does.

### What the paid plans add

Nothing in this plugin takes payment. Prices and availability are on the pricing page: https://toranhq.com/pricing/

- **Every channel you configure served at once**, the Toran badge removed, and the analytics dashboard
- **Slack, Discord and Messenger**, which need OAuth or bot-token setup that runs on Toran's servers. Slack alerts require a Business plan
- **Knowledge-base editor**, so you can correct or extend what the AI knows by hand
- **Geographic routing** - visitors from a chosen country or region go to a chosen person (Business)
- **Revenue attribution for WooCommerce** - see which source produced the money (Business). This one is opt-in and sends order and customer details from your store to Toran. Read "Revenue tracking for WooCommerce" under "Privacy, data and third-party services" before you switch it on
- **Lead intelligence** - see the company behind a visit when it comes from an identifiable company network, typically larger organizations (Business)

### Plans

The plugin is free, GPL and complete on its own. The optional Toran service has a free plan and two paid plans:

- **Free - $0.** 1 chat, 2 teammates with round-robin routing, 2 AI conversations per day, working hours, Telegram, the first two channels in your list, Toran badge on the chat.
- **Pro - $24/month.** 10 teammates, 500 AI conversations per month, every channel you configure served, Slack, Discord and Messenger as channels, badge removed, analytics dashboard, knowledge-base editor with up to 15 documents.
- **Business - $59/month.** Everything in Pro, plus 25 teammates, 2,000 AI conversations per month, geographic routing, revenue attribution for WooCommerce, lead intelligence, and up to 50 documents.

**Lower prices where incomes are lower.** The price in many countries is automatically lower, with no coupon code to hunt for: Pro at $12 or $8 a month and Business at $29 or $19 a month, depending on the band your country falls into. Country bands are set from IMF purchasing-power data and reviewed once a year.

**Annual billing costs ten months instead of twelve.** Paid plans carry a 30-day money-back guarantee. The free plan has nothing to cancel.

Current prices, availability and the full comparison: https://toranhq.com/pricing/

### Setup takes about two minutes

1. Install and activate the plugin
2. Open **Settings > Toran Chat > Channels** and enter your WhatsApp number
3. That is the working state. The button is live on your site

Colour, position, page rules and the other channels are all optional, and you can come back to them.

### Compatibility

Works with any theme, including Astra, Divi and GeneratePress, and with Elementor, Beaver Builder, WPBakery, Gutenberg, Oxygen and Bricks. The chat loads through `wp_footer` and loads asynchronously, so it does not block your pages. Caching plugins are fine: WP Super Cache, W3 Total Cache, WP Rocket, LiteSpeed Cache, Cloudflare and SG Optimizer all work, because the chat loads client-side.

### Privacy, data and third-party services

This plugin is an interface to Toran's hosted service. These are the hosts it connects to and what triggers each connection:

- `cdn.toranhq.com` - serves the chat widget JavaScript (`widget.js`) and your chat's published settings, including the channel details you entered. Those settings are public, because every visitor's browser has to read them. Triggered by a visitor loading any page that carries the chat. Required for it to work.
- `xtksrapwejohwwldyrru.supabase.co` - Toran's backend API. Receives your widget configuration when you save settings, and validates your account when you click Connect, and again when you open the plugin's settings screen on a connected site (at most once every five minutes). What is sent: your widget ID, a plugin-generated auth key (as the `X-Toran-Key` header), and the configuration object (colour, position, bubble text, channel details, site URL).
- `xtksrapwejohwwldyrru.supabase.co/functions/v1/track-revenue/woocommerce` - the revenue-tracking endpoint. See the section below. Off unless you switch it on.
- `xtksrapwejohwwldyrru.supabase.co/functions/v1/validate-key` - checks a Revenue Tracking key. When you save a new key, your server sends that key once to Toran to check that it belongs to your account. Only the key is sent. Never called unless you enter a key.
- `toranhq.com` - the Toran website. A destination for the "Create free account" and pricing links on the plugin's settings screen. Your WordPress server makes no automated requests to it, but once you connect an account, the chat in each visitor's browser asks `toranhq.com/api/geo` for an approximate location, as described below. With no account it does not. The signup link carries your widget ID so a new account can adopt the chat you already set up.
- `app.toranhq.com` - the Toran dashboard. A destination for "Open Dashboard" and account links only. The plugin makes no automated requests to it.

Your WordPress server contacts none of these until you save settings in **Settings > Toran Chat**, click **Connect**, or switch on revenue tracking as described below. Every request your server makes to Toran goes through WordPress's own HTTP functions, so it also carries the standard details WordPress adds to every request it makes: its version and your site address (the User-Agent header). With no account and no channel saved, nothing loads in your visitors' browsers either.

**What the chat sends from your visitors' browsers.** With no Toran account, nothing: the chat sends no usage data, no page views, no logs and no click records, and it does not ask for a location. A visitor's browser only loads the chat from `cdn.toranhq.com`, and the buttons open WhatsApp, email, phone or SMS on the visitor's own device. The rest of this section applies only after you connect a Toran account, because that is when usage data starts. Toran runs on Cloudflare (`cdn.toranhq.com`, `toranhq.com`) and Supabase (`xtksrapwejohwwldyrru.supabase.co`). As with any web request, those hosts see the visitor's IP address when the chat loads.

- **With an account, once per visit, with no action from the visitor:** a request to `toranhq.com/api/geo`, which returns the visitor's approximate location (country, region, city, time zone). The answer is kept in that browser tab for the session, so later pages reuse it; if the browser blocks storage, the request repeats on each page. **On each page:** a technical log entry with a random visitor ID, a session ID, the page address, the browser language and that location. Once per browser session the chat also records a page view with the page address and the path of the referring page.
- **With an account, when a visitor taps a channel button:** an anonymous click record with the channel, the visitor ID, the page address, the path of the referring page, campaign (UTM) tags, device type and approximate location.
- **With an account, when a visitor uses the message form:** what they typed.
- **With an account, if the chat fails to load:** an error report with the page address and browser details.
- **In the visitor's browser (with an account):** the campaign tags are kept for the session as `toran_utm_v1`, and a marker records that the page view was counted. The visitor ID stays in memory until the visitor opens the chat or taps a channel, and is then saved as `toran_vid`.

Mention this in your own privacy notice. If your site asks for consent before loading third-party tools, treat this chat as one of them.

**Revenue tracking for WooCommerce.** This feature is off unless you turn it on, and it sends your customers' personal data to Toran. Read this before enabling it.

- **How it is switched on:** paste a Revenue Tracking key (it starts with `tk_live_`) from your Toran dashboard into **Settings > Toran Chat**. When you save a new key, your server sends it once to `xtksrapwejohwwldyrru.supabase.co/functions/v1/validate-key` to check that it belongs to your Toran account. The field only appears on a store that has WooCommerce active and a connected Toran account. With no such key saved, the plugin adds nothing to your checkout, reads nothing from your visitors' browsers and sends no orders anywhere.
- **What it does at checkout once enabled:** it adds a hidden field to the WooCommerce checkout form and fills it from a visitor ID (`toran_vid`) that the Toran chat keeps in that visitor's own browser storage, so a completed order can be matched back to the conversation that produced it. The value is saved on the order as `_toran_visitor_id`.
- **What is sent, and when:** when a WooCommerce order reaches the status **completed**, the plugin makes one server-side request to `https://xtksrapwejohwwldyrru.supabase.co/functions/v1/track-revenue/woocommerce` containing the billing email address, the billing first and last name, the order total in cents, the currency, the WooCommerce order ID, and the visitor ID if one was captured. Each order is sent once.
- **What this means for you:** that is your customer's personal data leaving your site and going to Toran, which processes it on your behalf. If you enable this, say so in your own privacy notice and make sure you have a lawful basis for it. Leaving the key blank keeps the whole feature dormant.

**What the plugin itself stores on your site:** it creates a `{prefix}_toran_analytics` table and an admin-ajax endpoint that records a widget impression or click if `assets/widget-loader.js` receives a `toran_widget_event` DOM event. The visitor's IP address is never written to that table: it is hashed with SHA-256 plus a random salt generated once per site and stored in your own database, and only the hash is kept. That endpoint also rate-limits itself to 20 events per minute per visitor, and to do that it briefly stores a WordPress transient keyed by the same salted hash, never by the raw address. The shipped widget does not dispatch that event today, so in practice the table stays empty. It is documented here because the code is in the plugin you are installing, and everything it creates is removed when you delete the plugin.

**What the Toran service records once you connect an account:** widget usage events and the leads your visitors submit, tied to your account. Conversation transcripts are kept for 30 days and then deleted automatically; the short AI-written summary saved on the lead is the only part kept longer. Visitor IP addresses are hashed before storage and are not kept in raw form, there is no cross-site tracking, and data is never sold. You can export or delete your data from the Toran dashboard at any time.

Toran's Terms of Service: https://toranhq.com/terms
Toran's Privacy Policy: https://toranhq.com/privacy

### Licensing

The plugin code is GPLv2 or later and you may modify and redistribute it freely. The Toran service it optionally connects to is proprietary, and its paid plans are billed separately by Toran, never through this plugin; using it is subject to the Terms of Service linked above. The plugin's local channels (WhatsApp, Email, Phone, SMS), WooCommerce buttons and shortcode are fully functional without the service.

### Support

- Email: support@toranhq.com
- WordPress setup guide: https://toranhq.com/guides/whatsapp-widget-wordpress
- All Toran docs: https://toranhq.com/guide

== Installation ==

= Automatic installation (recommended) =

1. Log in to your WordPress admin
2. Go to **Plugins > Add New**
3. Search for "Toran"
4. Click **Install Now**, then **Activate**
5. Open **Settings > Toran Chat > Channels** and enter at least one channel. The chat button appears on your site once you save

= Manual installation =

1. Download the plugin ZIP
2. Go to **Plugins > Add New > Upload Plugin**
3. Choose the ZIP and click **Install Now**
4. Activate through the **Plugins** menu
5. Open **Settings > Toran Chat > Channels** and enter at least one channel. The chat button appears on your site once you save

= After installation =

Enter your WhatsApp number under **Settings > Toran Chat > Channels** and you are done. Email, Phone and SMS are optional extras on the same screen, and every channel you add is shown while the chat runs without an account.

If you want the AI concierge, stored lead capture, round-robin routing or the Telegram channel, create a free Toran account from **Settings > Toran Chat** and click Connect. Nothing about the local channels changes when you do, except that a connected free chat serves the first two channels in your list rather than all of them.

== Frequently Asked Questions ==

= Do I need a Toran account to use this plugin? =

No. Enter one channel and save, and the chat button is live. WhatsApp, Email, Phone and SMS are all configurable without any account. A free Toran account adds the things that need a server: AI replies, stored lead capture, round-robin routing across teammates, working hours and the Telegram channel. Slack, Discord and Messenger channels, plus the analytics dashboard, are on paid plans.

= Do I need WhatsApp Business, the WhatsApp API or Meta approval? =

No. The button click-to-chats an ordinary WhatsApp number, the same way a wa.me link does. There is nothing to apply for and no approval to wait on. A WhatsApp Business number works too if that is what you use.

= What does "2 AI conversations a day" actually mean? =

A conversation is one chat, not one message. A visitor who asks five follow-up questions in the same chat has used one of the two, not five. The count resets on your own local calendar day, so a busy Tuesday does not eat your Wednesday.

When both are used up, the AI stops answering for the rest of the day and nothing else changes: the chat buttons still open WhatsApp, lead capture still records, routing still routes. You are never billed for going over, because there is no meter to go over.

= What is free, what needs a free account, and what needs paying? =

Free with no account: the chat button, all the channels you configure, the compose box, WooCommerce buttons, appearance, visibility rules and the shortcode.

Free with an account: AI replies (2 conversations a day), stored lead capture, round-robin routing across 2 teammates, working hours, Telegram, Calendar and Maps. A connected free chat serves the first two channels in your list and carries a small Toran badge.

Paid plans: every configured channel served at once, badge removed, Slack, Discord and Messenger, more teammates, a monthly AI allowance instead of a daily one, the analytics dashboard, the knowledge-base editor, geographic routing, revenue attribution and lead intelligence.

= What is the difference between Pro and Business? =

Pro covers a single business: 10 teammates, 500 AI conversations a month, every channel served, badge removed, analytics, and a knowledge-base editor that takes up to 15 documents.

Business is for teams that route by rule and want to see the money: 25 teammates, 2,000 AI conversations a month, geographic routing (visitors from one country go to a chosen person), revenue attribution for WooCommerce orders, lead intelligence, and up to 50 documents.

Current prices, availability and the full comparison: https://toranhq.com/pricing/

= Where do the leads actually go? =

Without an account, the visitor's message opens in the channel they picked, so it lands in your WhatsApp, your email or your phone. Nothing is stored anywhere for you to check later.

With a Toran account, the contact details are also recorded against your account and the round-robin assigns each new visitor to the next teammate in turn. You can be alerted by email, Telegram, browser push, or a WhatsApp forwarder that emails you a link you tap to push the lead into your own WhatsApp. All of those work on the free plan. Slack alerts require a Business plan; per-agent notification addresses are paid.

= What channels are supported? =

With no account: WhatsApp, Email, Phone and SMS, in any combination, all of them shown.

With a free account: also Telegram, plus Calendar and Maps, with the first two channels in your list served at a time.

On a paid plan: also Slack, Discord and Messenger, with every channel you configure served at once. These need OAuth or bot-token setup that runs on Toran's servers.

= What does Toran not do? =

Worth knowing before you install. It does not give you a shared WhatsApp team inbox: chats open in each person's own WhatsApp, which is the point, but it means there is no single mailbox everyone works out of. A human typing live to a visitor inside the chat is not shipped yet; the AI answers, and anything else moves to a real channel. And it does not connect to the WhatsApp Business or Cloud API.

= Does it work without WooCommerce? =

Yes, on any WordPress site. When WooCommerce is active the plugin adds the product-page and cart inquiry buttons as well.

= Does the plugin send anything about my WooCommerce customers to Toran? =

Only if you switch revenue tracking on, and it is off until you do. Enabling it means pasting a Revenue Tracking key that starts with `tk_live_` into the settings screen. From then on, a hidden field on your checkout records the visitor ID the chat keeps in the visitor's browser, and every order that reaches the status "completed" sends the billing email, the billing name, the order total, the currency, the order ID and that visitor ID to Toran's revenue endpoint. With no key saved, no field is added to your checkout, nothing is read from a visitor's browser and no order data leaves your site. The full field-by-field list is under "Privacy, data and third-party services" above. If you enable it, cover it in your own privacy notice.

= Will it slow my site down, and does it work with my theme, page builder and cache? =

The chat loads asynchronously and is about 100KB gzipped, so it does not block rendering. Real PageSpeed impact still depends on your hosting, theme and other plugins. It works with any theme and with Elementor, Divi, Beaver Builder, WPBakery, Gutenberg, Oxygen and Bricks, and with WP Super Cache, W3 Total Cache, WP Rocket, LiteSpeed Cache, Cloudflare and SG Optimizer, because it resolves client-side after the cached page is served.

= Can I put a chat button in the middle of a page? =

Yes. Use the shortcode `[toran_button text="Chat with sales"]` anywhere in your content and it opens the chat.

= Can I use it on several sites, or on multisite? =

Every site can run the chat with no account at all, so a network can use the plugin everywhere for free. A paid Pro or Business plan covers one connected widget, so if you want several sites connected to one Toran account, email support@toranhq.com and it is arranged separately.

= Is it GDPR-friendly? =

The plugin is built with privacy in mind, but "GDPR-friendly" depends on which features you turn on, so here is the honest version.

With no Toran account, your visitors' browsers send Toran no usage data: the only thing Toran receives is your chat's settings when you save them. Once you connect an account, the chat sends a random visitor ID, the page address, the browser language and an approximate location, and tapping a channel adds a click record. Contact details only reach Toran when a visitor types them in. After you connect, that usage data needs a place in your own privacy notice, and on sites that ask for consent before loading third-party tools, this chat is one of them.

Two more things add to that, and both are your choice:

- **Connecting a Toran account** means the leads your visitors submit are stored on Toran's servers on your behalf. Transcripts are deleted after 30 days.
- **Switching on WooCommerce revenue tracking** sends your customers' billing email, billing name and order details to Toran every time an order completes. That is personal data about people who never used the chat at all, so it needs a place in your own privacy notice and a lawful basis.

Where the plugin stores an IP address on your own site, it hashes it with SHA-256 and a random per-site salt first and never keeps the raw address. That is pseudonymisation rather than anonymisation: it stops anyone who obtains the table from reversing it, but it does not by itself take the data outside the GDPR. There is no cross-site tracking.

Full compliance for your particular site still depends on your own privacy notice and processing agreements. The "Privacy, data and third-party services" section above lists every host the plugin contacts and exactly what is sent.

= What is the refund policy? =

Paid plans carry a 30-day money-back guarantee. The free plan has nothing to cancel or refund. The full policy: https://toranhq.com/refund/

= Where do I buy a paid plan? =

Not in this plugin: nothing here takes payment. The pricing page shows what is available and what it costs: https://toranhq.com/pricing/

= How do I get support? =

- Email: support@toranhq.com
- WordPress setup guide: https://toranhq.com/guides/whatsapp-widget-wordpress
- All Toran docs: https://toranhq.com/guide

== Screenshots ==

1. The AI concierge answering a visitor, with the inline contact ask that captures the lead even if the visitor closes the chat. This part needs a free Toran account.
2. The same conversation on a phone, sized for a thumb.

== Changelog ==

= 1.1.4 =
* Fixed: a site connected to a Toran account now shows its chat. In earlier versions, the first page view after Connect replaced the account's chat ID with a new anonymous one, so no chat appeared. A connected site whose stored ID is damaged now shows no chat instead of quietly becoming an anonymous one; Connect or Disconnect repairs it. If your chat still does not appear, click Connect again.
* The Revenue Tracking key is now checked with Toran when you save a new one. A key Toran does not recognise is not saved, and the screen says so. If Toran cannot be reached, the key is saved and the screen tells you how to check it again.
* This listing now says the location lookup happens once per visit, not on every page.

= 1.1.3 =
* The Plans tab and this listing now leave prices and plan availability to the Toran pricing page, so the plugin's wording stays correct as plans change. Nothing about how the chat works has changed.
* Tested with WordPress 7.1.

= 1.1.2 =
* With no Toran account the chat sends no usage data from visitors' browsers: no page views, logs, click records or location lookups. Only your saved settings reach Toran. Usage data starts when you connect an account, and this listing documents what is sent from then on.
* Corrected the first-run wording: the chat button appears once you save a channel, not on activation.
* Fixed: WooCommerce revenue tracking now sends the timestamp header the Toran revenue endpoint requires. Before this, every order-complete call was rejected and no revenue was recorded.

= 1.1.1 =
* Fixed: saving the settings screen no longer changes your Widget ID. Every save used to blank the ID and mint a new anonymous one on the next page load, which orphaned the widget's published configuration and broke the link to a connected Toran account. Your excluded-page list was wiped by the same bug and is now preserved too.
* Fixed: the plugin no longer triggers WordPress 6.7+'s "translation loading was triggered too early" notice in your debug log. Translated text on the settings screen is now prepared when the screen is drawn rather than when the plugin loads.

= 1.1.0 =
* WooCommerce revenue tracking is now strictly opt-in. Until you save a Revenue Tracking key, the plugin adds no hidden field to your checkout, reads nothing from a visitor's browser storage and writes no visitor ID onto your orders. Previously those three steps ran on every WooCommerce store with the plugin active, including stores that had never connected a Toran account.
* This listing now documents the revenue-tracking endpoint in full: what triggers it, what switches it on, and every field it sends.
* Visitor IP addresses recorded by the plugin's own analytics table are now hashed with a random per-site salt. An unsalted hash of an IP address can be reversed by anyone holding the table; a salted one cannot. The rate limiter no longer keys its counter on an unsalted hash of the address either.
* Plan and channel descriptions now match what the service actually does, on the settings screen and in this listing: current Pro and Business prices, the correct monthly AI conversation allowances, and geographic routing, revenue attribution and lead intelligence listed as Business features rather than "paid plans".
* The listing now says plainly that a connected free widget serves the first two channels in your list and carries a small Toran badge, and that document uploads start on Pro. Those limits existed before; only the description of them is new.
* Added a WordPress.org review request that appears once, and only after the chat has actually been served to visitors on seven separate days. Nothing is offered in exchange for a review.
* Every button on that request is a permanent answer: "Maybe later" waits 30 days and waits only once, "Already did, or no thanks" ends it for good.
* Added a "Review on WordPress.org" link to the plugin's row on the Plugins screen.
* The review prompt is decided entirely on your own site. It makes no new connections and collects nothing about your visitors.

= 1.0.1 =
* Accuracy pass so every plan and feature claim matches what the service actually does.
* Free plan now reads "2 AI conversations/day, lead capture and channel buttons never pause" and replaces a stale "30/month" cap.
* Channels teaser now marks Telegram, Calendar and Maps as free with a Toran account, and Slack, Discord and Messenger as paid, instead of implying all were free.
* Business plan no longer lists "Lead Scoring". There is no scoring formula: lead intelligence is scoped to the company behind a visit from an identifiable company network.
* Removed the local Analytics tab and its impressions and clicks claims, because the widget did not emit those events and the panel always read zero.
* Fixed the `[toran_button]` shortcode and the WooCommerce "Ask about this product" and "Chat with us" buttons, which now open the chat widget instead of doing nothing.

== Upgrade Notice ==

= 1.1.4 =
Fixes connected sites, where no chat appeared after Connect. If your chat still does not appear, click Connect again. Checks a new Revenue Tracking key with Toran when you save it.

= 1.1.3 =
Wording only: the Plans tab now points to the Toran pricing page for prices and availability. No change to how the chat works.

= 1.1.2 =
Fixes WooCommerce revenue tracking, where order-complete calls were rejected for a missing timestamp header. The listing now documents what the chat sends from visitors' browsers: please check your privacy notice.

= 1.1.1 =
Saving settings no longer resets your Widget ID or wipes your excluded-page list. If you saved settings on 1.1.0 your widget may have a new ID: reconnect on the General tab if the plugin shows as disconnected. Also silences a WordPress 6.7+ translation notice.

= 1.1.0 =
WooCommerce revenue tracking is now opt-in: with no Revenue Tracking key saved, nothing is added to your checkout and no order data is sent. IP addresses in the plugin's own analytics table are now salted before hashing. Plan, price and channel descriptions corrected to match the live service.
