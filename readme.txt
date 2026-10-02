=== Formcrier ===
Contributors: coyshdigital
Tags: contact form 7, gravity forms, whatsapp, notifications, leads
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Get your website's form submissions on WhatsApp, SMS, Telegram, Slack, Teams or email within seconds.

== Description ==

Formcrier sends every enquiry from your website's forms straight to your phone, so you can reply while the customer is still on your site.

The plugin sends submissions from your server, so ad blockers and caching can't get in the way. It works with:

* Contact Form 7
* Gravity Forms
* Ninja Forms
* WPForms (Lite and Pro)
* Fluent Forms
* Elementor Pro forms
* Formidable Forms

Choose which forms send alerts, and where they go, in your Formcrier dashboard or on the plugin's settings screen.

You need a Formcrier account. It's free for 10 alerts a month, with unlimited email alerts and no card needed; paid plans add more alerts, sites and destinations. [Create an account](https://formcrier.com/register?utm_source=wordpress-plugin&utm_medium=plugin&utm_campaign=readme).

== External services ==

This plugin connects to Formcrier, a service run by Coysh Digital Ltd (UK), at https://api.formcrier.com. That's what sends the alerts, so it's needed for the plugin to do anything. Nothing is sent until you paste a Formcrier secret key into Settings → Formcrier (or define `FORMCRIER_API_KEY` in wp-config.php).

Once you've added a key, the plugin sends:

* **When a visitor submits a form you've switched on** (or one Formcrier hasn't seen yet): the form's name and the visitor's answers, the page the form was on, and the visitor's IP address and browser. Passwords, payment card numbers, and security and captcha tokens are removed before sending. Formcrier uses the IP address and browser only for spam checks and stores them only as a salted hash.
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

The plugin is free, and so is a Formcrier account for up to 10 alerts a month on one site. Email alerts are unlimited on every plan. Paid plans start at £5 a month.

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

= 1.0.0 =
* First release.
