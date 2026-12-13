# OpenGive

Simple, free, open source donations for WordPress. One-off, monthly and annual gifts through Stripe Checkout, with no pro tier and no upsells.

## Features

- **Donation form** as a block or the `[opengive_form]` shortcode: preset amounts, a custom amount with a minimum, one-off/monthly/annual toggle, optional "cover the processing fee" checkbox, custom button text, and a thank-you page or message.
- **Stripe Checkout** for payments, and Stripe subscriptions for recurring gifts.
- **Manage my donation**: donors request a one-hour email link that opens the Stripe customer portal to update their card or cancel.
- **Webhooks** record completed gifts, renewals, refunds and cancellations.
- **Thank-you email** with `{name}`, `{amount}`, `{frequency}`, `{manage_link}` and `{site_name}` placeholders.
- **Donations list** with test/live, status and type filters, search and CSV export.
- **Privacy**: WordPress personal data exporter and eraser, and an option to delete all data on uninstall.
- **Full archive**: a one-click zip of every donor and donation (CSV files plus a readme), for keeping records when a site closes.
- **Own tables** for donors and donations, with Gift Aid columns ready for v1.1.

## Requirements

- WordPress 6.3 or later
- PHP 7.4 or later
- A Stripe account

## Setup

1. Activate the plugin and open **Donations → Settings**.
2. Paste your Stripe secret key for test mode.
3. In the Stripe Dashboard, add a webhook endpoint with the URL shown in the settings and the events listed there, then paste its signing secret.
4. Save the Stripe customer portal settings once.
5. Add the **Donation form** block to a page.
6. Test with card `4242 4242 4242 4242`, then repeat for live mode.

## Development

There is no build step and there are no dependencies. The blocks are plain JavaScript using the WordPress globals, and Stripe is called directly through the WordPress HTTP API.

```
open-give.php              Plugin bootstrap
uninstall.php              Optional data removal
includes/                  PHP classes
blocks/donation-form/      Donation form block
blocks/manage-donation/    Manage my donation block
assets/                    Front-end and admin CSS/JS
```

### Hooks

- `opengive_checkout_session_params` (filter): change the Stripe Checkout Session parameters.
- `opengive_thank_you_email` (filter): change the thank-you email.
- `opengive_donation_completed` (action): runs when a donation or renewal is confirmed.
- `opengive_webhook_event` (action): runs after every verified Stripe event.

## Licence

Copyright 2026 Toypig. Released under GPL-2.0-or-later; see [LICENSE](LICENSE).

Source and issues: https://github.com/ToyPig/open-give
