# Release notes

## 1.0.0-rc.1

- Revalidate the current review at the start of placement for all methods using Magento order submission. Reject expired, unchecked, superseded or changed reviews and pending approvals. Keep a newer review if Magento rate-limits an earlier attempt.
- Recover a confirmed built-in offline order after an exception in a late observer. Check the session, order identity, customer, quote, store, currency, amount, method and state before returning the confirmation.
- Cancel obsolete mobile review timers and ignore responses from an interrupted page. Restore controls on history navigation and allow the buyer to retry eligible form updates without repeating an order.
- Add JSON output to the store readiness command, including a separate payment configuration check and store-specific layout setting. Keep provider diagnostics out of the JSON report.
- Prepare the 1.x Composer constraints for the optional checkout integrations. Update the core and any selected add-ons together on staging.

## 0.6.4-rc.13

- Defer the standard checkout layout while the checkout controller sets the title. Render the eligible standalone form in its own layout and keep the configured page available for fallback.
- Add the store view setting **Defer standard checkout layout** for extensions that need the original layout events. The setting defaults to Yes.
- Show the final order total and any pending payment notice on matching store pickup confirmations.
- Preserve incoming cart transitions and remove the opt-in before native order or wallet submission to avoid skipped navigation errors on the next page.
- Cover redirects, explicit standard checkout, disabled settings, controller exceptions and failed rendering with regression tests. Compare guest and signed-in server responses and mobile form readiness with rc.12.

## 0.6.4-rc.12

- Show a store lookup action on eligible delivery forms. Load pickup locations when a shopper requests them or has a saved selection. Retain entered details and support a full form post without JavaScript.
- Focus the location selector after an update. Offer an explicit retry after an interrupted lookup and keep an unavailable previous selection visible for correction.
- Include the optional pickup and address suggestion listeners with the form script when Magento resolves the bundled assets. Retain external script order for verification and theme overrides. The published pickup filter is 1,145 bytes.
- Accept same-origin view transitions from compatible storefronts and disable root animation on the checkout document.
- Compare mobile opening times on the same cart and report separate cold-session results in the acceptance guide.

## 0.6.4-rc.11

- Add opt-in PayPal Express and native Braintree wallet handoffs on eligible secure carts. Bind each offer to the checkout session and cart and recheck payment availability on POST.
- Bring saved address review to the top of eligible mobile forms and add optional Magento Vault and multishipping links.
- Support server-side Google Places and Loqate address suggestions alongside the local postcode directory. Manual entry stays available.
- Reduce the core form script to 3,722 bytes and the stylesheet to 10,263 bytes. Include editable sources and deployment guidance for compressing public assets.
- Expose a prepared wallet handoff event for optional Checkout Insights reporting. Rebuild generated classes and static files on upgrade.

## 0.6.4-rc.10

- Send the standard checkout stylesheet and standalone form script with the initial HTML. The browser can display the page and enable the form without requesting those two files separately.
- Preserve external URLs for overridden assets and the existing deferred script order when verification, address suggestions or pickup scripts are active.
- Skip the guest address book lookup and reuse the same saved address labels for shipping and billing in one form.
- Compare [mobile loading and order completion](docs/Verification.md#mobile-timings-in-064-rc10) for guests and signed-in customers.

## 0.6.4-rc.9

- Skip a duplicate shipping save for a payment-only change when fresh delivery rates, totals and the reviewed cart still match. Pickup keeps its normal save path.
- Prepare only the selected method during payment approval and order placement. Magento still checks which methods are available.
- Load country labels for allowed destinations and skip hidden VAT metadata. Avoid building the address form during a successful placement from a separate review step.
- Compare [mobile checkout times](docs/Verification.md#mobile-timings-in-064-rc9) and server work for guests and signed-in shoppers.
- Regenerate Magento interceptors on upgrade. The delivery service now accepts an optional review.

## 0.6.4-rc.8

- Start shipping and payment updates without the previous 140 ms delay for choices without a visible focus indicator. Keep the delay for keyboard navigation so repeated changes can share one request.
- Allow the browser to load and decode summary thumbnails asynchronously. The image dimensions stay fixed.
- Added tests for touch, keyboard and manual updates and [measured mobile checkout](docs/Verification.md#mobile-timings-in-064-rc8) for guests and returning customers.

## 0.6.4-rc.7

- Reuse the payment methods Magento returns when saving shipping information. Checkout still requests a fresh list after a payment change and before placing an order.
- Read the shipping tax display setting once for all eligible rates in each estimate.
- [Measured five updates](docs/Verification.md#delivery-and-payment-updates-in-064-rc7) with identical delivery rates, payment choices and totals. Payment method list calls fell from 13 to 8.
- Regenerate Magento interceptors when upgrading. The payment selection methods now accept an optional list from the shipping service.

## 0.6.4-rc.6

- Show the final delivery method and order total in the order currency on Magento’s confirmation page, including after a payment redirect.
- Explain when Magento is still waiting for payment confirmation so shoppers know to avoid paying twice.

## 0.6.4-rc.5

- Added a store-scoped **Hosted payments for store pickup** selection. Existing stores keep direct methods for pickup until a merchant opts in.
- Limited pickup redirects to supported methods that hand off after Magento creates the order. Pre-order redirects and interactive approvals remain unavailable for pickup.
- Preserved the verified pickup address and requested date across the payment redirect to Magento's standard confirmation page. Placement checks the current store selection again.
- Fixed a stale mini cart count after returning from payment. The standard Magento confirmation requests a cart refresh for the matching checkout.

## 0.6.4-rc.4

- Added **Retry update** for interrupted address, delivery and payment refreshes. A retry uses the current form and cannot place an order.
- Added a shortcut from the disabled primary action to the first unfinished quantity change, including when the order summary is collapsed.
- Kept long saved address labels inside the native selector on narrow WebKit screens, including while an address update is interrupted.
- Increased mobile tap targets for common links, cart controls, address options and checkboxes. Order notes use the full text input size on phones.

## 0.6.4-rc.3

- Added the verified store name and address to the Magento pickup confirmation, including orders without a requested date. Shoppers see a reminder to wait for the store to confirm readiness.
- Checked signed-in checkout with saved addresses, limited pickup stock, changes between pickup and delivery, and two direct payment methods.
- Exercised native PayPal Express and Mollie iDEAL and bank transfer flows using local provider responses. See the [verification record](docs/Verification.md#signed-in-checkout-in-064-rc3) for outcomes and remaining sandbox checks.

## 0.6.4-rc.2

- Added the requested delivery or pickup date to Magento’s order success page. The shopper sees the localized date they chose and a reminder that availability still needs confirmation.
- Limited the message to the matching order, cart and store view. A date typed in an order note cannot create a confirmation.
- Verified guest checkout with offline payment, delivery changes, quantity updates, a calendar change during review and a repeated submission on Magento Open Source 2.4.9.

## 0.6.4-rc.1

- Added single-day and inclusive date range exclusions for individual shipping methods and store pickup. Existing lists of holidays still apply to all methods.
- Added an Admin editor and a read-only CLI preview for testing a store's built-in calendar at a specific local time.
- Checkout explains when a delivery or payment change clears a preferred date. The storefront needs no additional JavaScript or CSS.

## 0.6.3-rc.1

- Added an opt-in integration for Pay on Account through the separately installed KramKit B2B Credit Checkout adapter. The original five default payment choices are unchanged.
- Isolated purchase order drafts when switching payment methods. A buyer-specific payment policy can require a fresh order review before placement.
- Included direct payment extensions in store configuration, defaults and payment diagnostics. Missing or disabled selected extensions can fail the payment readiness check.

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
