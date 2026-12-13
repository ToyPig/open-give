=== OpenGive ===
Contributors: jordantrainor
Tags: donations, donate, stripe, charity, recurring donations
Requires at least: 6.3
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Simple, free, open source donations. One-off, monthly and annual gifts through Stripe Checkout. No pro version, no upsells.

== Description ==

OpenGive adds a donation form to your site and takes payments with Stripe Checkout, Stripe's own secure payment page. Everything is free and open source.

* **Donation form** as a block or the `[opengive_form]` shortcode: preset amounts, a custom amount with a minimum, one-off, monthly and annual gifts, and an optional "cover the processing fee" box.
* **Recurring donations** run as Stripe subscriptions.
* **Manage my donation**: donors enter their email and get a link that opens the Stripe customer portal, where they can update their card or cancel. No donor accounts or passwords.
* **Thank-you email** with `{name}`, `{amount}`, `{frequency}` and `{manage_link}` placeholders.
* **Donations list** in the admin, with filters and CSV export.
* **Test and live modes**, kept apart in the list and the export.
* **Privacy**: donor data is included in WordPress's Export and Erase Personal Data tools, and can be removed when the plugin is deleted.
* **Full archive**: download a zip of every donor and donation as CSV files, to keep your records if you close the site.

OpenGive keeps its own donors and donations tables. The schema already has room for UK Gift Aid (home address and eligible/claimed flags), which is planned for a later version.

= Third-party service =

OpenGive sends donors to [Stripe](https://stripe.com) to pay, and calls the Stripe API to create Checkout and customer portal sessions. Stripe receives the donor's email, the donation amount and the payment details. See Stripe's [terms](https://stripe.com/legal/ssa) and [privacy policy](https://stripe.com/privacy).

== Installation ==

1. Install and activate the plugin.
2. Go to **Donations → Settings** and paste your Stripe test secret key.
3. In Stripe, open **Developers → Webhooks**, add an endpoint with the webhook URL shown in the settings, and choose the events listed there. Paste the endpoint's signing secret into the settings.
4. In Stripe, save the **customer portal** settings once, so "Manage my donation" can open it.
5. Add the **Donation form** block to a page. Optionally add the **Manage my donation** block to another page and choose it in the settings.
6. Try a donation with Stripe's test card `4242 4242 4242 4242`, then repeat steps 2 to 4 for live mode and switch the mode to Live.

== Frequently Asked Questions ==

= Does it cost anything? =

No. OpenGive is free and has no paid version. Stripe charges its normal card fees.

= Which payment methods are supported? =

Whatever you turn on for Checkout in your Stripe Dashboard, such as cards, Apple Pay and Google Pay. Recurring gifts need a method that supports subscriptions.

= Shortcode options =

`[opengive_form amounts="10,25,50" default_amount="25" custom="yes" min="5" frequencies="once,month,year" default_frequency="month" cover_fee="yes" button_text="Give now" thank_you_page="42"]`

Every option is optional and falls back to the settings. Use `[opengive_manage]` for the "Manage my donation" form.

= How do I mark a donation as Gift Aid? =

Gift Aid is planned for version 1.1. Turn on the address field now so you have the details when it arrives.

== Changelog ==

= 1.0.0 =
* First release.
