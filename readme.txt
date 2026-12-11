=== Formcrier ===
Contributors: coyshdigital
Tags: contact form 7, gravity forms, woocommerce, whatsapp, notifications
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Get your website's form submissions and paid WooCommerce orders on WhatsApp, SMS, Telegram, Slack, Teams or email within seconds.

== Description ==

Formcrier sends every enquiry from your website's forms, and every paid WooCommerce order, straight to your phone, so you can reply while the customer is still on your site.

The plugin sends from your server, so ad blockers and caching can't get in the way. It works with:

* Contact Form 7
* Gravity Forms
* Ninja Forms
* WPForms (Lite and Pro)
* Fluent Forms
* Elementor Pro forms
* Formidable Forms
* WooCommerce (one alert for each order once it's paid)

Choose which forms send alerts, and where they go, in your Formcrier dashboard or on the plugin's settings screen. WooCommerce orders appear there as one more form, "WooCommerce orders", so you can switch it on or off and route it like the others.

WooCommerce alerts go out only when an order is paid: a card payment as soon as the gateway confirms it, and a bank transfer or cheque when you mark the order as processing or completed. Pending, failed, cancelled and on-hold orders send nothing, and an order is never sent twice. Your checkout and payment gateways are not changed.

You need a Formcrier account. It's free for 10 alerts a month, with email alerts included (unlimited within fair use) and no card needed; paid plans add more alerts, sites and destinations. [Create an account](https://formcrier.com/register?utm_source=wordpress-plugin&utm_medium=plugin&utm_campaign=readme).

== External services ==

This plugin connects to Formcrier, a service run by Coysh Digital Ltd (UK), at https://api.formcrier.com. That's what sends the alerts, so it's needed for the plugin to do anything. Nothing is sent until you paste a Formcrier secret key into Settings → Formcrier (or define `FORMCRIER_API_KEY` in wp-config.php).

Once you've added a key, the plugin sends:

* **When a visitor submits a form you've switched on** (or one Formcrier hasn't seen yet): the form's name and the visitor's answers, the page the form was on, and the visitor's IP address and browser. Passwords, payment card numbers, and security and captcha tokens are removed before sending. Formcrier uses the IP address only to slow down abuse and keeps just a one-way code made with a key that changes daily, never the address itself. The browser's user agent is stored with the submission.
* **When a WooCommerce order is paid** (if the "WooCommerce orders" form is switched on): the order number and total, the items bought, the customer's name, email address and phone number, how they paid, a link to the order in your admin, and the IP address and browser the customer ordered from. Card details are never part of this, because WooCommerce doesn't hold them.
* **When you save your key, open the settings screen, save a form in your form plugin, and twice a day:** the names and field labels of your forms (never their answers), so they appear in your dashboard and the plugin knows which are switched on. The key is checked at the same time.
* **When you press Send test alert or switch a form on or off:** just that request.

Every request carries your site's address, so Formcrier knows which of your sites it came from. Submissions are encrypted at rest and deleted when your plan's history period ends.

Formcrier's [terms of service](https://formcrier.com/terms) and [privacy policy](https://formcrier.com/privacy) apply.

== Installation ==

1. Install and activate the plugin from Plugins → Add New (search for "Formcrier").
2. Create a free account at [formcrier.com](https://formcrier.com/register?utm_source=wordpress-plugin&utm_medium=plugin&utm_campaign=readme), add your website and choose where alerts go.
3. In Formcrier, go to Integrations & API keys and create a secret key.
4. Paste it in Settings → Formcrier and press Save and check. You'll see which workspace and site the plugin is connected to.
5. Switch on the forms you want alerts for, then press Send test alert.

To keep the key out of the database, add it to wp-config.php instead:

`define( 'FORMCRIER_API_KEY', 'sk_live_…' );`

== Frequently Asked Questions ==

= Is it free? =

The plugin is free, and so is a Formcrier account for up to 10 alerts a month on one site. Email alerts are included on every plan, unlimited within fair use. Paid plans start at £5 a month.

= Do I need a WhatsApp Business account? =

No. Alerts come from Formcrier's business number. You scan a QR code with the WhatsApp you already use and send one message to connect.

= I also have the Formcrier script on my site. Will I get two alerts? =

Not if you tick "The Formcrier script is also on this site" in the plugin's settings. Better still, remove the script tag; the plugin does the same job from your server.

= What happens if Formcrier can't be reached? =

Submissions wait in a queue and are sent again over the next few hours. Each is sent at most once.

= Does it slow my forms down? =

No. Submissions are sent after the visitor has their answer.

== Screenshots ==

1. Settings → Formcrier: paste your secret key and see which workspace and site you're connected to.
2. Your forms, from every supported form plugin, each with its own switch, and the Send test alert button.
3. Recent sends: what was sent to Formcrier, and anything waiting to be sent again.

== Changelog ==

= 1.1.0 =
* New: alerts for paid WooCommerce orders. One alert for each order, only once it's paid, never twice.

= 1.0.0 =
* First release.
