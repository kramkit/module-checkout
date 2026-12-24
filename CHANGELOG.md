# Release notes

## 0.6.2

- Added optional guidance for the selected payment adapter in order review and methodology details in the Insights report. KramKit Assistant can configure these display preferences and the checkout coupon and order comment fields.

## 0.6.1

- Added Adyen card verification for hosted 3D Secure POST redirects and checked webhook credentials for the selected environment. The extra form loads only when Adyen requests that action.
- Fixed duplicate form submissions and handling of nested Braintree 3D Secure verification results. The native gateway still validates the nonce.
- Checked Adobe Payment Services onboarding against the store's configured environment for both sandbox and production.
- Added local tests for signed provider notifications, card verification and reconciliation of pending PayPal captures. The main checkout assets are unchanged.

## 0.6.0

- Added optional Adyen, Braintree and Adobe Payment Services adapters. Six new method codes bring the optional catalog to 155 codes across eleven adapters.
- Added a dedicated approval step for Adyen cards, Braintree Hosted Fields and Adobe PayPal Smart Buttons. The shopper can change methods without placing an order.
- Added Adyen redirects for iDEAL or Wero, Trustly and TWINT and a session-bound status check for redirect authentication.
- Added provider setup guidance to the store-view selector and CLI. Preserved the original checkout JavaScript and CSS.
- Included base currency and base amount in review validation. Kept the expiry of a payment approval tied to the original review.

## 0.5.0

- Added optional hosted payment adapters for MultiSafepay, PAY., Payplug, Paytrail, QuickPay, Stripe Checkout and Worldline Direct. All eight adapters including Mollie cover 149 Magento payment codes.
- Added store-view payment search, selection filters, provider configuration checks and redirect timing in Admin. Added the `--payments` option to the checkout status command.
- Added cart eligibility checks, provider-managed placement and validation of server-generated reference data for hosted payments.
- Kept the standard storefront JavaScript and CSS unchanged. No payment adapter adds a storefront script.

## 0.4.0

- Kept eligible payment and delivery choices across address edits and added a notice when an option becomes unavailable.
- Added visual editors for address field order and widths, delivery calendars and checkout questions.
- Added first-party postcode suggestions and a filter for larger pickup lists. Both retain native controls.
- Added store-local delivery date selection with exclusions and a server-validated order question provider API.
- Added an optional store-scoped layout comparison module with daily aggregate reporting and no storefront script.
- Expanded the optional Mollie bridge to 20 hosted methods, including KBC/CBC with provider-side issuer selection.
- Reduced rendered markup and retained the default storefront asset budget.

## 0.3.0

- Added an optional Mollie bridge for six hosted payment methods and a provider interface for handoffs after Magento creates an order.
- Added native image verification and Google reCAPTCHA for coupon and payment actions, with separate fallbacks and retry handling.
- Added store diagnostics for missing verification keys and a `--check` option for deployment checks.
- Added batch quantity changes and a visible prompt to confirm changes before ordering. The server independently checks quantities during submission.
- Improved keyboard navigation, mobile receipt order, agreement handling and recovery after an interrupted update.

## 0.2.0

- Added adaptive, guided and continuous layouts, store-level defaults, optional field disclosure and a readiness panel.
- Added quantity changes, line removal and previous amounts beside changed receipt lines.
- Added saved address selection, optional address saving after a successful direct order, native store pickup and short-lived session recovery.
- Added purchase orders, payment instructions, a PayPal Express handoff and a registry for local payment start actions.
- Added order comments, explicit newsletter consent, account links and form-only responses for intermediate updates.
- Improved compatibility with custom checkout routing, protected form fallbacks and address changes on signed-in carts.

## 0.1.0

- Added an opt-in, store-scoped checkout with an editable details screen and a recalculated order review.
- Added guest and account flows, virtual carts, separate billing, carrier quotes, offline payments, discount codes and checkout terms.
- Added a price difference indicator and a single-use review check before order placement.
- Added a configuration diagnostic command, a route back to regular checkout and focused tests.
