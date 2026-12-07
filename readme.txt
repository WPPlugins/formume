=== Formume – Contact Form Builder, Multi-Step Forms, Conditional Logic & Form Analytics ===
Contributors: formume
Tags: contact form, form builder, multi-step form, conditional logic, form analytics
Requires at least: 6.6
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Free contact form builder: drag and drop forms, multi-step forms, conditional logic, file uploads and form analytics that show where people quit.

== Description ==

Formume is a free contact form and form builder that shows you why people don't finish your forms, and helps you fix it.

Next to your entries, Formume shows how many people saw the form, how many started, the field where they gave up, and what to change. All of it is free, without cookies and without storing IP addresses.

= Build =

* A visual builder on a 12-column grid: drag fields in, resize them by their edge, and press **Auto-order** to snap everything into a tidy layout.
* 26 field types: name, email, phone, address, choices, image choices, country, rating, slider, date, time, file upload, consent, hidden values and more.
* **Calculations**: a price or score worked out live from other answers, like "Pages × Package + Extras". The server works it out again, so the saved total can be trusted.
* Multi-step forms with a progress bar, Back and Next, and a check of each step before moving on.
* Smart rules written as sentences: "Show Budget if What do you need is Online shop". They run in the browser and again on the server, so hidden fields are never required or saved.
* A form designer with **Match my site**, presets, your accent colour, corners and spacing, light, dark or following the visitor, and a live contrast check.
* An accessibility check while you build: missing labels, placeholder-only fields and pale colours are flagged and linked to the field.
* 25 templates written for Formume, and a 3-step setup wizard that can put the form on a new page for you.

= Collect =

* An entries inbox: New, Reviewed and Done, a star, search, filters, private notes, editing answers (every change noted) and actions for many entries at once.
* **Partial entries** (switch on per form): the answers of people who leave are kept and shown as Partial. With a consent box on the form, nothing is kept until it is ticked.
* **Save and finish later** (switch on per form): visitors get a link that fills their answers in again, also emailed when the form has an email field. The link works for 30 days.
* File uploads checked by their contents, stored in a private folder and downloadable only by people who can read entries.
* CSV export by form, status and dates.
* Keep entries for a set number of days per form.

= Understand =

* **Insights**: views, starts, completed entries and the completion rate, with a daily chart and a funnel that includes each step.
* **Where people stop**: the fields people leave the form at, ranked.
* **Form health**: plain-language tips, such as "Phone loses 23% of starters: make it optional, or ask for it after the email".
* Which pages a form sits on and how each one converts.

= Emails and connections =

* Up to 10 notifications per form, each with an optional condition, merge tags and an auto-reply to the visitor.
* Send through your own mail server (SMTP) with the password stored encrypted, a test email and a 30-day delivery log with Send again.
* **Google Sheets and webhooks**: each new entry becomes a row in your sheet (a short script to copy is shown in the builder, no Google sign-in in WordPress), or goes to Zapier, Make or any webhook.
* If a form email fails, you get an alert and a notice in wp-admin. The entry is always saved first.
* Mailchimp and Brevo lists, optionally only when a consent box is ticked.
* Optional, off by default: a Google Analytics 4 and Meta Pixel event when a form is sent, using tags your site already has (Formume loads no tracking code).

= Spam protection =

A hidden trap field, a signed time check and a limit on repeat sends work on every form without puzzles. Throwaway email addresses can be blocked. Cloudflare Turnstile, hCaptcha, Google reCAPTCHA v3 and Akismet can be added per form. Held entries wait in a Spam view with the reason.

= Show your form anywhere =

The Formume block, the Elementor widget, the shortcode `[formume id="your-form"]`, or a popup from a button or any link to `#formume-popup-your-form`.

= Move in =

Switching is free. Import your forms from Contact Form 7, WPForms, Gravity Forms, Fluent Forms, Ninja Forms, Forminator, Formidable Forms, Everest Forms, SureForms, JetFormBuilder, WS Form and HappyForms: fields, choices, steps, emails and messages come over as drafts, with a short report of anything that could not. Nothing in the other plugin is changed. You can also move a form between sites as a file. (Bringing old entries along is part of Formume Pro.)

= For teams and every language =

Choose which roles can build forms and which can read entries. Formume is ready for translation on translate.wordpress.org. Right-to-left languages and multisite are supported.

= Privacy =

Formume never stores IP addresses and sets no cookies. Insights are daily totals, not records of visitors. Entries stay in your own database. Outside services are used only when you switch them on (see External services).

== Installation ==

1. Install Formume from Plugins → Add New, or upload the zip, and activate it.
2. Open Formume in the admin menu and press New form. The setup wizard asks what the form should do, where to show it and where new entries go.
3. Or place a form yourself with the Formume block, the Elementor widget or the shortcode shown on the Forms screen.

== Frequently Asked Questions ==

= Does Formume store IP addresses or set cookies? =

No. Repeat sends are limited with a salted, short-lived hash, and Insights count daily totals only.

= Why don't my own visits show in Insights? =

Visits by people who can manage forms are not counted, so testing your own form does not change the numbers.

= My form emails don't arrive. What can I do? =

Turn on Send through your mail server (SMTP) in Formume → Settings → Emails, send a test email, and check the delivery log for the reason a message failed.

= Does it work with page caching? =

Yes. Forms ask for their security code only when someone starts typing, so cached pages keep working. Formume was tested with LiteSpeed Cache with page caching and CSS/JS combine, minify and defer on.

= Are uploaded files safe on nginx servers? =

Files are stored outside public names (random, with a .dat ending) and are only downloaded through WordPress by people who can read entries. Apache and IIS also get a rule that blocks the folder. On nginx, add `location ^~ /wp-content/uploads/formume-files/ { deny all; }` to your server settings for the same protection.

= What if a spam-check service is down? =

If Turnstile, hCaptcha or reCAPTCHA cannot be reached, the entry is kept (never lost) and marked in its details, so a visitor is not blocked by someone else's outage.

= I changed my WordPress security keys and the SMTP password stopped working. =

Saved passwords and keys are encrypted with your site's security keys. After changing those keys, enter the SMTP password and any API keys again.

= What happens to my data if I delete Formume? =

It stays, so reinstalling loses nothing, unless you switch on Delete everything when Formume is removed in Settings → Data and privacy.

== Screenshots ==

1. The builder: drag fields onto a 12-column grid, resize them by their edge, and tidy everything with Auto-order.
2. Insights: views, starts and completed entries, the funnel with each step, where people stop, and plain-language health tips.
3. The entries inbox: statuses, a star, search, where the visitor came from and private notes.
4. A multi-step form on your site, with a progress bar and checks on each step.
5. Smart rules written as sentences: here the Files step is skipped when the visitor needs something else.
6. The form designer: Match my site, presets, colour, corners, spacing and a live contrast check.
7. Emails: notifications with their own conditions, merge tags and an auto-reply.
8. 25 templates written for Formume, and import from 12 other form plugins.
9. The setup wizard: pick a start, put the form on a new page, choose where entries are emailed.
10. Forms work and read well on phones.

== External services ==

Formume works without any outside service. The services below are used only when you switch them on.

= Cloudflare Turnstile (optional) =
When a form uses Turnstile as its spam check, the page with that form loads Turnstile from challenges.cloudflare.com and, when the form is sent, the check token is sent to Cloudflare to confirm it came from a person. Terms: https://www.cloudflare.com/website-terms/ Privacy: https://www.cloudflare.com/privacypolicy/

= hCaptcha (optional) =
When a form uses hCaptcha, the page loads hCaptcha from js.hcaptcha.com and the check token is sent to api.hcaptcha.com when the form is sent. Terms: https://www.hcaptcha.com/terms Privacy: https://www.hcaptcha.com/privacy

= Google reCAPTCHA v3 (optional) =
When a form uses reCAPTCHA v3, the page loads it from www.google.com and the check token is sent to Google when the form is sent. Terms: https://policies.google.com/terms Privacy: https://policies.google.com/privacy

= Akismet (optional) =
When Check every entry with Akismet is on (and the Akismet plugin is active with a key), each entry is sent through the Akismet plugin to Akismet: the answers, the name and email given, the page, the sender's IP address and browser. Formume itself never stores the IP address. Terms and privacy: https://akismet.com/privacy/

= Mailchimp and Brevo (optional) =
When a form is set to add people to a Mailchimp or Brevo list, the email address and name from the entry are sent to that service (Mailchimp: api.mailchimp.com, Brevo: api.brevo.com) when the form is sent, and the admin screen loads your lists from it. Mailchimp terms: https://mailchimp.com/legal/terms/ privacy: https://www.intuit.com/privacy/statement/ Brevo terms: https://www.brevo.com/legal/termsofuse/ privacy: https://www.brevo.com/legal/privacypolicy/

= Google Sheets or another webhook (optional) =
When a webhook address is set for a form, each new entry (the form name, the page and the answers) is sent to that address when the form is sent. For Google Sheets this is your own Apps Script web app on script.google.com. Google terms: https://policies.google.com/terms Privacy: https://policies.google.com/privacy For other services, their own terms apply.

= Your mail server (optional) =
When SMTP is on, Formume's emails are sent through the mail server you enter (for example Brevo or Mailgun), under that provider's terms.

== Bundled resources ==

* [Figtree](https://github.com/erikdkennedy/figtree) and [Bricolage Grotesque](https://github.com/ateliertriay/bricolage) (SIL Open Font License 1.1, see assets/fonts/OFL-*.txt) are the admin fonts. They load only on Formume admin screens.

== Source code ==

The files in assets/admin are built from the readable source in src/ with @wordpress/scripts. To rebuild them, run npm install and then npm run build in the src folder; the new files appear in src/formume/assets/admin. assets/form/form-rtl.css is assets/form/form.css turned around with rtlcss (npx rtlcss form.css form-rtl.css). The visitor script (assets/form/form.js) and the block editor script (assets/block/editor.js) are not built: they are the readable source.

== Changelog ==

= 1.0.2 =
* Every database query now passes table and column names through prepare().
* Setup is only marked as done when every table exists; otherwise admins see which tables are missing and Formume tries again every hour.
* Finish-later links and file uploads check their secret before the request is handled.
* Escaped: form HTML that add-ons give through the formume_pre_render_form and formume_render_field filters.
* The Google Analytics 4 and Meta Pixel events are now off until you switch them on (Formume → Integrations).
* Translations are no longer bundled; they come from translate.wordpress.org.

= 1.0.1 =
* Form emails now carry a plain-text version next to the HTML, so they read well in every mail app and score better with spam filters.
* Import: the new import screen texts are translated into German, Dutch, French, Spanish and Italian.

= 1.0.0 =
* First release: visual builder with Auto-order, 26 field types including calculations, multi-step forms and smart rules; entries inbox with notes, partial entries, save and finish later and CSV export; Insights with the funnel, where people stop and form health tips; notifications, auto-reply and SMTP; spam protection with optional Turnstile, hCaptcha, reCAPTCHA and Akismet; 25 templates, a setup wizard and import from Contact Form 7, WPForms, Gravity Forms, Fluent Forms, Ninja Forms, Forminator, Formidable Forms, Everest Forms, SureForms, JetFormBuilder, WS Form and HappyForms; Mailchimp, Brevo, Google Sheets and webhooks; an alert when a form email fails; form designer; block, Elementor widget, shortcode and popup; team access; English, German, Dutch, French, Spanish and Italian.