# Acceptance checks

## Environment

The integration target was Magento Open Source 2.4.9 on PHP 8.4.18, in developer mode. Test orders used an isolated database, local products, offline payments and local provider handoffs with delivery of email disabled. Two store views with different themes were used. Checkout routing was enabled for the isolated tests. Test the final merchant configuration before enabling a public store.

## Automated checks

From the Magento root with the module installed in `app/code/KramKit/Checkout` and development dependencies present, run the focused tests.

```sh
vendor/bin/phpunit --no-configuration --do-not-cache-result --bootstrap dev/tests/unit/framework/bootstrap.php app/code/KramKit/Checkout/Test/Unit
node --check app/code/KramKit/Checkout/view/frontend/web/js/checkout.js
node --check app/code/KramKit/Checkout/view/frontend/web/js/verification.js
node --test app/code/KramKit/Checkout*/Test/Frontend/*.cjs
php bin/magento kramkit:checkout:status --store=default
```

Append the `Test/Unit` directories for installed adapters and Insights to the PHPUnit command. The 0.6.0 run covered the core, Insights, Mollie, Adyen, Braintree and Adobe Payment Services. It passed 171 PHP tests with 1,382 assertions and 20 JavaScript tests with simulated provider APIs. Checks across the full distribution covered 44 Magento XML schemas, PHP and JavaScript syntax, Magento coding standard errors and 13 Composer manifests.

## Payment verification in 0.6.1

The focused run covered the core, Insights, Mollie, Adyen, Braintree and Adobe Payment Services. It passed 181 PHP tests with 1,648 assertions and 23 JavaScript tests. The standard checkout JavaScript and CSS remain byte-for-byte identical to 0.6.0. The new card verification script is requested only for an Adyen 3D Secure POST.

| Integration | Local evidence | Outstanding merchant sandbox checks |
| --- | --- | --- |
| Adyen 11.5.0 | The native request builder preserved the encrypted test fields, browser data and redirect authentication setting. The return URL included the expected order reference. Chrome submitted the two challenge fields once to a loopback receiver. The native webhook controller accepted signed authorization and capture fixtures and rejected an incorrect mode, missing authentication and a changed amount. Replaying a notification did not trigger a second save. | Run a frictionless payment and an issuer challenge, cancel another, and reconcile a capture and refund against the order. Verify delivery to the HTTPS webhook and processing by the configured cron or queue. |
| Braintree 4.8.0 | Browser-script tests covered nested 3D Secure results, a rejection, a retry, an upgraded nonce and duplicate submission. The PHP SDK generated a signed fraud-review sample. The native Magento controller applied the configured review decision to the matching order. A mismatched signature produced no order update. | Use sandbox Hosted Fields to test 3D Secure success, challenge, refusal and cancellation. Check sale, capture, void and refund in the Control Panel. Where enabled, check delivery of a fraud review or dispute event. Ordinary card payments use the synchronous gateway result. |
| Adobe Payment Services 2.17.1 | The adapter checked the store-specific connector environment. The native status job kept a pending PayPal capture in review, deferred an immediate retry and paid the existing invoice once when the matching capture completed. | Approve a wallet payment with a separate sandbox buyer. Compare the order and capture in the Payment Services report. Verify a cancellation, refund, and pending-payment refresh. The PayPal wallet adapter has no merchant-side 3D Secure card form or separate inbound webhook. |

The tests used synthetic data, temporary signing keys and test doubles for external services and storage. No merchant sandbox transaction, real issuer challenge, provider-to-store webhook delivery or production payment was verified.

### Merchant sandbox access

The two local store views had no configured sandbox merchant credentials. Adobe's connector was unconfigured. Adyen was available only as an isolated test dependency. To complete verification, use a dedicated HTTPS test store with the three official Magento modules, test merchant accounts, a separate PayPal sandbox buyer and the applicable webhook destinations. Confirm the selected store scope and test mode at each provider before placing orders. Keep credentials in the gateway settings or a secrets manager.

For each run, record the store view, method, test order number, currency and amount, provider transaction reference, timestamp and resulting Magento state. Check provider delivery history against Magento processing and reconciliation. Record the outcome after retry or cancellation, and verify that no duplicate order, invoice or charge was created. Keep raw tokens, signatures, payment details and customer data out of test reports.

## Payment coverage in 0.6.0

An isolated Magento Open Source 2.4.9 installation on PHP 8.4.18 ran with Adyen 11.5.0, Braintree 4.8.0 and Adobe Payment Services 2.17.1. Test doubles supplied gateway responses. No external payment or email was sent. The six new codes were checked with synthetic guest and signed-in accounts. The previous eight adapters retain their earlier coverage below.

| Provider | Local acceptance checks |
| --- | --- |
| Adyen | Verified an encrypted test payload, a direct authorization response and the 3D Secure redirect path. Checked iDEAL or Wero, Trustly and TWINT with synthetic method eligibility. Confirmed one-use redirect references and rejection of an unrelated session. |
| Braintree | Verified the native authorization request with nonce, device data, merchant account, 3D Secure requirement and a decimal fraud threshold. The test response produced a processing order. |
| Adobe Payment Services | Verified PayPal order creation, approved status lookup, native authorization, order update and rejection of a different or unapproved reference. |

For each approval page the tests covered refresh, a wrong form key, changed billing address, another session, invalid payment data, refusal, cancellation, switching to an offline payment and returning to standard checkout. Retrying a completed submission created no duplicate order. The CLI flagged incompatible authentication, reCAPTCHA and App Switch settings and passed with the supported configuration restored.

Chrome previews of the Magento-rendered payment pages blocked the provider SDKs. All three showed a failure message, a readable total and a keyboard-accessible change-method control. Card submission stayed disabled. The Adyen script and stylesheet integrity values matched the official extension files.

The checkout entry still loads 5,107 bytes of JavaScript and 10,731 bytes of CSS, byte-for-byte identical to 0.5.0. Across 19 warm guest requests with one product and the three new adapters enabled, the median local HTML response time was 119.2 ms. Entry HTML was 17,244 bytes. The review fragment was 4,819 bytes with eight available methods and no script tags. These measurements exclude real network latency and provider SDKs. The separate Adyen card screen requests the installed extension's 603,691-byte script and 143,047-byte stylesheet before compression.

Before going live, check actual sandbox accounts, supported currencies, issuer challenges, cancellations, provider returns, notifications, capture and refund. Test storefront CSP, asset integrity, payment status transitions and order reconciliation with the production deployment settings.

## Payment coverage in 0.5.0

An isolated Magento installation loaded all eight adapters together. The Admin payment selector and the CLI reported the same 155 codes. These include five direct methods and PayPal Express. The optional adapters account for 149 codes. The browser check used a preview of the Magento-rendered configuration control and covered search, selected values and inheritance. A separate CLI run returned a failing exit code for a selected missing adapter.

The guest checks used synthetic account settings, products, addresses and local responses where a provider service would normally be contacted. Each of the 149 optional codes was selected and submitted with an eligible cart across multiple configurations. A signed-in check repeated one code per adapter with all eight enabled together. The provider modules ran locally. No payment was authorized or captured.

| Adapter | Coverage and last verified step |
| --- | --- |
| Mollie | 20 methods. The payment reference matched a pending order. The remote Methods API was off in this fixture. |
| MultiSafepay | 57 methods across several baskets. The saved token matched the order and the native redirect resolved to the simulated link. Reopening the link resolved to the same payment. |
| PAY. | 32 methods. The local redirect carried the masked guest quote or the account quote reference. The MetJeBank test used provider-side bank selection. |
| Payplug | 8 methods. The official controller redirected to a simulated payment page. An unsuitable phone number hid Bizum and a valid regional mobile enabled it. |
| Paytrail | 1 hosted method. The native payment command received the pending EUR order. A simulated response led to the hosted redirect. |
| QuickPay | 11 methods. Verified order and local gateway redirect. Device-specific checks used browser identifiers. |
| Stripe | 1 hosted method. The connector used simulated API responses. The local redirect worked once in the placing session. A second session could not claim it. |
| Worldline | Hosted Checkout and 18 individual buttons. A simulated product list and hosted service produced a redirect without an early Magento order. |

Repeated submissions of the 130 order-first methods created no duplicate Magento orders. The KramKit redirect references for Stripe, Paytrail and Worldline rejected reuse. The official provider controllers apply their own retry policies. Before deployment, verify real method eligibility, devices, signed callbacks, 3-D Secure, authorization, settlement, cancellation, refunds and recovery with a merchant test account. Leave gateway checks enabled on the actual store.

## Previous regression checks

The 0.4 checkout completed test purchase orders on two store views. After an address edit, the checkout preserved the selected rate and payment when available. Disabling both in the test store triggered a notice. The order used the replacement rate, payment and reviewed total. Magento configuration save checks rejected invalid order questions, unavailable dates, calendar rules and unknown region codes. The saved store view configuration controlled the rendered address order, postcode endpoint, delivery calendar and questions. A blocked date, changed question revision and missing required answer prevented placement. Corrected answers and a note were verified in the physical order record. A virtual order omitted the shipping-only question and calendar.

The isolated database used the optional reporting module’s declarative schema. A checkout reload kept the assigned layout. Repeated reviews and resubmissions counted once. The sample covered both layouts and the report separated two direct submissions from one hosted handoff. This small functional sample does not establish a conversion lift.

Earlier regression checks covered mixed-cart quantity updates, unchanged quantities after a rejected batch, changing terms and stale confirmation. Native image verification covered display, refresh, preserved coupon input and rejected answers. Google tests used synthetic settings for checkbox v2, invisible v2 and v3. Verify successful challenges and the actual content security policy in the merchant environment.

## Storefront acceptance matrix

| Scenario | Expected result |
| --- | --- |
| Empty, expired or changed cart | Magento handles the cart redirect or requires a fresh review. |
| Guest physical order | Address, selected delivery amount, payment method and grand total match the resulting order. |
| Signed-in shopper | Only owned addresses can be selected. A new delivery address survives rate changes. Requested saves create no duplicate and leave existing addresses unchanged. |
| Store pickup | The location has the required address, stock and items. Switching back to shipping clears the pickup association. The saved account address excludes the pickup source. |
| Item changes | Quantity edits reprice the order. Removing the last line returns to the cart. |
| Session review | Reloading a matching review keeps the selected methods. Expiration, changed addresses or a revised cart require fresh confirmation. |
| Optional services | Only an explicit opt-in on a successful direct order can request a subscription. Protected newsletter signup stays on the native form. |
| Virtual-only order | Billing details and payment are shown. There are no delivery rates. |
| Two carriers | The receipt updates after a switch, including the previous amount and difference. |
| Coupon | A valid code adds a discount. Removing it restores the amount. An invalid code shows an error. |
| Terms | A missing mandatory agreement blocks submission. Accepting the displayed terms allows it. |
| Modified form | An invalid country or region, incorrect form key, altered payment choice, stale review or duplicate submission cannot silently create an order. |
| Disabled feature or unresolved order verification | The regular storefront path remains available, and direct posts cannot place a KramKit order. |
| Compact display | The receipt can collapse, all controls remain reachable, and no horizontal scrolling is needed. |

Chrome checks covered the prepared Magento configuration controls, postcode selection by keyboard and pointer, rate changes, the date control, order questions and the visible review area at 375 px. Admin controls were exercised in a local preview. Settings were saved separately through Magento’s configuration service. The server checks used HTTP forms, redirects and database records. The invalid address, missing agreement, invalid form key, changed payment and replay cases created no duplicate order.

## Local measurements for 0.5.0

The default checkout JavaScript (5,107 bytes) and CSS (10,731 bytes) are byte-for-byte identical to 0.4.0. With all eight adapters and their provider extensions enabled, the initial page referenced only those two assets. The payment review with eight hosted methods and one direct method contained no script. Provider pages after redirect are separate.

A local guest request with all eight adapters enabled returned 17,228 bytes of initial HTML. The median time to receive that HTML was 147.39 ms across 16 requests after three warm-ups, with a range of 146.54 to 161.97 ms. The fixture used one item, EUR, a local development server and simulated provider services. The direct-only configuration in a separate run returned 17,224 bytes and a 119.62 ms median. Those runs used different products, currencies and provider configurations. They cannot isolate adapter overhead or predict production speed.

## Historical measurements for 0.4.0

The fixture used one product, a guest session, direct payment settings and no active CAPTCHA, address lookup or store pickup. Both package versions used the same cart, server, Magento configuration, theme and browser session in developer mode. Requests alternated in both directions. The browser test used two warm-up pairs and seven measured pairs of frame navigations. The HTTP test used three warm-up pairs and 40 measured pairs. The figures below describe KramKit Checkout 0.4.0.

| Measurement | Result |
| --- | --- |
| Initial HTML | 17,231 bytes |
| Default module JavaScript | 5,107 bytes |
| External module CSS | 10,731 bytes |
| HTML, JavaScript and CSS combined | 33,069 bytes before compression |
| Estimated gzip size for those three resources | 10,270 bytes at level 9 |
| Optional Google verification adapter | 3,801 bytes before compression |
| Optional local postcode lookup | 4,585 bytes before compression |
| Optional pickup filter | 1,791 bytes before compression |
| Median time to receive the checkout HTML | 297.8 ms over 40 requests |
| Range of observed HTML response times | 248 to 401 ms |
| First contentful paint in the test frame | 404 ms |
| Browser load event in the test frame | 441 ms |

For comparison, KramKit Checkout 0.3.0 delivered 22,936 bytes of HTML and 38,402 bytes in total before compression. The earlier version recorded a 293.3 ms median HTML response, a 404 ms median first contentful paint and a 444 ms median load event. The new release reduced the uncompressed total by 13.9%. The observed timing differences are small relative to the variation between runs.

The byte counts exclude HTTP headers, product images, redirects, third-party scripts and the confirmation page. The default checkout requires no framework download or initial JavaScript data fetch. Optional adapters load only for the corresponding store features. A separate five-load run on the same machine produced a 440 ms median first contentful paint and a 488 ms load event. These local runs illustrate variation under changing system load.

## Performance checks

Measure the same cart, currency, customer state and store with warm caches. Compare the HTML response at the checkout entry with the store's regular checkout using the standard query flag. Alternate the order of requests. Record the median elapsed time and response size separately. Measure module JavaScript and CSS assets as well. A server response measurement does not establish a shopper's time to interact or a conversion improvement.

For a real rollout, measure mobile devices, cold and warm caches, product images, carrier latency, regional tax rules and the complete checkout-to-confirmation flow. Monitor checkout failures, successful orders and the share of shoppers who switch to regular checkout. Recheck after changes to carriers, consent rules, payment availability or checkout extensions.
