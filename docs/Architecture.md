# Design and extension boundaries

## Shopper and merchant needs

The checkout starts with one question for the buyer. How much will this order cost after delivery and discounts? A receipt follows the order as the shopper makes choices. Changes show both the previous total and the affected charges. Merchants can keep Magento payment, shipping and address rules in one place. Advanced presentation settings live in a separate configuration group.

The module implements its own PHP classes, form templates, CSS, JavaScript and small SVG shapes. It uses standard browser controls and Magento service contracts. The package includes no external checkout framework, remote font, icon library or payment SDK.

## Initial page assets

The full page resolves the current theme through Magento's asset repository. Only the module's own `css/checkout.css` and `js/checkout.js` can be embedded. Magento's secure HTML renderer handles the style and script tags. The form script runs after its markup. The compacting step preserves both bodies, and fragment responses contain neither asset.

Theme overrides, separately generated files, missing sources, empty content, closing tags and stylesheets with imports or URL references use external URLs. When verification, address suggestions or pickup are enabled, the main script remains deferred after those optional scripts. The form still supports ordinary submissions without JavaScript.

Embedding avoids separate cold requests and increases the size of the private HTML. Previously cached external files may be cheaper on repeat visits. The module keeps no shared response or customer data cache. Saved address labels are reused only within the block rendering the current form. Selection and submission still check the current customer and address ownership.

## Direct payment extensions

Register a unique payment code and a provider implementing `KramKit\Checkout\Api\DirectPaymentInterface` in the `providers` argument of `Model\DirectMethods`. The label is used in store configuration and must work without a shopper session. Keep provider construction inexpensive or use a proxy. The store must select the method and Magento must offer it for the quote. The provider can further restrict eligibility.

Return plain instructions, the reference requirement and a stable, server-derived policy revision. A null description removes the method. The review stores the rendered revision in the session and rechecks it at submission. The provider validates and normalizes the submitted reference for Magento's payment object. Only during placement, `Review::directReview()` exposes the method, quote, buyer, store, totals, revision and reference to server-side validators. A ledger integration should verify them again inside its own transaction. The Checkout module has no dependency on a credit account or ledger.

## Mobile form recovery

The adaptive layout uses the same Magento form at every width. An unconfirmed quantity keeps the primary action disabled. The quantity shortcut opens the existing order summary and focuses the first changed input. No cart write occurs until the shopper submits an update.

When an automatic fragment request fails, the form becomes interactive again. Only `fields`, `load_address`, `load_billing` and `options` expose the retry control. A tap resubmits the matching form button with the current fields and form key. Replacing the form clears the retry control. Placement remains a native submission and never enters the fragment retry path.

## Standard layout deferral

The store flag `kramkit_checkout/general/defer_layout` defaults to enabled. For an eligible checkout index GET, the frontend plugin scopes the optimization to the checkout action's execution. On the first page title request it returns Magento's shared title object directly. The controller can set the title without forcing page XML and block generation. The scope is restored even if execution throws. Later title requests run normally.

Only the matching page result can use a separate layout for the standalone block. The front controller plugin still checks the final response, quote and payment eligibility. If eligibility fails or form rendering throws, Magento builds the deferred page before returning it. Redirects, POST actions, explicit standard checkout requests and actions without a matching title lookup retain their ordinary rendering path. No account, address, totals or form HTML is cached across requests.

Extensions that replace the shared title, rely on early layout events or require the main layout in standalone blocks should use the store-level opt-out. If another extension already builds the layout, the timing benefit can be smaller.

## Request path

1. A frontend plugin checks the original checkout path after Magento dispatch. It keeps redirects and non-page responses intact. Only an eligible page becomes a private checkout document. The `standard=1` query keeps the store's configured checkout. Unsupported or incomplete order verification keeps the configured checkout. A separate coupon check determines whether the cart must handle discount codes.
2. The main form posts to `checkout/kramkit/update`. Every action validates the form key and resolves the cart from the current session. A shopper can submit choices and visible item IDs. The server resolves prices, totals and account ownership. The address selector looks up a saved address only within the authenticated customer's eligible addresses.
3. Magento address metadata and directory settings determine fields and validation. A physical order uses `ShipmentEstimationInterface` and `ShippingInformationManagementInterface`. Virtual carts use `BillingAddressManagementInterface`. A changed address must survive the save before review. Pickup uses the website's Magento Inventory search and source items. Per-source physical quantity is a preliminary filter. Magento still owns reservations, saleability and final order checks.
4. The editor checks visible line ownership, editability and quantity rules for all submitted lines before updating the session cart. Unchanged lines require no cart write. The coupon service applies or removes a code. `PaymentMethodManagementInterface` supplies the currently eligible methods. An allowlist restricts checkout to installed integrations. Changes recalculate the quote before confirmation.
5. The server keeps a random review value, expiry time, displayed rates and fingerprints of the quote and terms in the checkout session. The quote fingerprint includes item options, amount, addresses, store, customer, pickup location, delivery and payment. A new review replaces the old one. Reloading a review checks its validity again. A reload does not restore newsletter consent, notes, purchase order references or agreement checkboxes.
6. Magento validates the accepted agreement IDs. Direct placement uses the customer or masked guest payment information service. A request-scoped observer rechecks the reviewed quote during submission and applies an optional order comment. The ordinary store checkout has no pending review. After a successful direct order, the module processes requested address saves and newsletter subscriptions separately. A failure in either optional action cannot trigger a second order.

### Payment choices after a shipping update

Magento returns payment methods when it saves shipping information. Checkout uses that list only for the first selection in the same update, after verifying the saved address. The quote currency, grand total and base grand total must match. Incomplete totals, summary objects without method configuration and billing-only updates use the regular payment service. A valid empty list means no methods are available.

The same store, pickup, gateway, order question and amount rules apply to both sources. A payment change recalculates totals and requests a new list. Resuming a review, approving a payment and placing an order also use fresh eligibility checks. The shipping result is never stored in the session or accepted from form data.

For a payment change on the separate review step, the controller checks the review token, terms and payment policy before asking for a fresh shipping estimate. The request must omit both address forms. Delivery can skip saving shipping information only for a regular shipment when the selected method is unchanged, the full rate list matches and recalculating totals preserves the active review fingerprint. A changed estimate or cart follows the regular save path. Pickup and virtual carts keep their existing services. Checkout verifies the saved details and checks current payment eligibility before and after changing the method.

On placement without an address form, Checkout defers preparing address fields until a response needs them. Posted addresses still have to match the saved quote. Approval and placement fetch the current Magento list and apply the store and provider rules to the selected method only.

### Scheduling changes to shipping and payment

Changing a radio option disables placement immediately. For a control that matches `:focus-visible`, Checkout waits 140 ms so keyboard navigation can settle on a choice. Otherwise the update runs on the next timer turn. The browser determines focus visibility, including accessibility preferences. A new selection or a manual submit cancels the outstanding timer. An option refresh cannot place an order. The form still needs a server review before the shopper can confirm it.

Order summary images use native lazy loading and asynchronous decoding with explicit dimensions. The browser can fetch nearby thumbnails before the shopper expands the summary.

## Verification and retries

Placement requires a review token validated in the current request. Before consuming it, Checkout checks the session token, expiry, approval state, cart fingerprint and payment revision again. A later limiter rejection can restore the original review only when it is still current and no replacement exists. Keep Magento session locking and quote serialization enabled.

A late exception can occur after Magento saves the order and records success in the session. For a built-in offline method only, Checkout checks that both session quote IDs and both order IDs match the saved order. It also checks the store, customer, method, currency, total and order state. Only a verified new, processing or completed order continues to confirmation. Recovery does not place an order, capture funds or change order state. Hosted methods and custom payment providers keep their own failure handling. The warning log records only the exception type.

On page hide, the checkout cancels queued updates and marks an active fragment request obsolete. The restored page unlocks its form and offers an explicit retry for eligible updates. Late responses cannot replace the restored form. Order placement and wallet submissions are never automatically replayed.

Native image challenges use Magento’s current form policy. The payment limiter and coupon service consume the native answer. A rejected payment limit check can restore the same unexpired review only while the quote fingerprint still matches. A payment attempt that reaches order submission consumes the review.

Google verification uses Magento’s storefront type and validation settings for the requested action. The widget receives public rendering settings. The remote script loads when the first protected control becomes visible. A closed coupon panel alone does not load it. Stale callbacks from a replaced form cannot submit its successor. Magento validates the response before coupon application or payment handoff. No answer is persisted in browser storage.

## Payment integrations

The direct methods are `checkmo`, `banktransfer`, `cashondelivery`, `purchaseorder` and `free`. The purchase order reference goes into Magento's payment data. The free method is limited to zero totals.

For `instore_pickup`, `Config::allowedPickupPayments()` starts with the store's supported payment methods. Direct methods retain normal eligibility. A hosted method must also appear in `kramkit_checkout/general/pickup_hosted_payments` and resolve to the registry's `after` flow. The Admin source excludes direct methods, routes, pre-order providers and interactive approvals. Imported codes receive the same runtime checks. The payment service checks Magento's list and adapter eligibility on review, restoration and placement.

The optional `paypal_express` entry transfers control to `paypal/express/start`. Magento handles the PayPal Express session. Use a hosted entry only for an installed payment module whose local GET controller can start checkout from the current quote. Its integration must own provider authorization, cancellation, return, order creation and confirmation.

An integration module can register a local action in its global `etc/di.xml`. Replace the illustrative method code and route with those of the installed integration. The store administrator must also select the method.

```xml
<type name="KramKit\Checkout\Model\HostedMethods">
    <arguments>
        <argument name="routes" xsi:type="array">
            <item name="example_payment" xsi:type="array">
                <item name="label" xsi:type="string">Example payment</item>
                <item name="route" xsi:type="string">example/payment/start</item>
            </item>
        </argument>
    </arguments>
</type>
```

For a provider requiring a Magento order first, implement `KramKit\Checkout\Api\PaymentContinuationInterface` and register a proxy in the `continuations` array of `HostedMethods`. The implementation advertises method labels, checks availability for the store and prepares a local route with path-safe parameters. Magento must accept the order before the controller redirects. The optional Mollie bridge obtains a reference through the provider module using a masked guest cart ID or the signed-in customer quote ID. The provider handles the hosted page, authorization, return and webhook.

For providers that control order creation, implement `PreOrderHandoffInterface`. The protected action applies the Magento payment limiter, starts the provider flow and consumes the review. KramKit skips direct placement. A required order question excludes these methods. Worldline uses a short-lived session reference and validates the reserved quote and provider destination before redirect.

Use `CartEligibilityInterface` for restrictions that depend on the current quote. The check runs when listing methods and again before placement. Avoid changes to the quote and redundant provider calls. Adyen reuses its native extension's per-request payment method lookup when evaluating the reviewed cart. The registry caches method labels per request. Eligibility is recalculated when the shopper changes the cart. The entry page stops at the first qualifying active method. With an active direct option it skips loading the hosted catalog, even when hosted methods are selected. The administration picker and its JavaScript load only on the configuration page.

A post-order adapter can supply up to eight named server-generated reference values in `additional_data`. Magento receives these through the payment object. KramKit removes that array from the redirect. MultiSafepay uses this channel to attach its reference to the resulting order. Never pass customer form fields, credentials or card details through this interface. The local action must check the intended order or reserved cart and use the official provider's URL handling or a strictly checked provider destination.

Only local action paths are accepted. Keep embedded fields, custom SDK flows and methods requiring extra data in the regular checkout until a dedicated integration has passed provider testing.

## Provider approval before order

Implement `InteractivePaymentInterface` to collect a provider reference on a dedicated HTTPS page. The protected review submission checks the cart, agreements, validation policy and Magento payment limiter. The adapter returns separate public browser settings and private session data. The review token rotates, and a different single-use nonce binds the form to that session, cart, base and display amounts, terms and expiry. A refresh reads the existing approval without creating a new payment session.

The page uses a private, non-cacheable response with a CSP nonce. It loads only the chosen adapter's template, styles and script. The standard checkout assets reference no payment SDK. Third-party scripts and fields remain under their providers' control. Keep provider domains in the applicable Content Security Policy. Never put secrets, card numbers or security codes in the page configuration.

The completion POST validates the form key and consumes the approval before checking the provider response. It rechecks eligibility, agreements, questions, cart contents and amounts before native Magento placement. A changed cart requires review. Both change-method and standard-checkout actions consume the pending approval without placing an order. Implement `PaymentCleanupInterface` to remove provider-specific data from a quote on cancellation or method change. Adobe removes its checkout references and preserves unrelated payment fields.

`ApprovalContinuationInterface` lets an adapter prepare a local status route for a further action after order creation. Adyen uses a separate five-minute reference tied to the current session, store, cart, method, amount and last order. `OrderPaymentDataInterface` lets a redirect provider construct native request data from server-side selections. The Adyen bank adapter uses a fixed list of method types and accepts no browser state for the bank payload.

Use `PaymentSetupInterface` for merchant guidance in Admin and the CLI. Keep the messages independent of credentials and customer data. Provider exceptions must never appear in these messages.

## Preferred date exclusions

`DeliveryCalendar::schedule()` applies the store clock, lead time, weekdays and cutoff for both the built-in selector and CLI preview. `DeliveryBlackouts` parses the same entries for Admin validation and date lookup. The lookup combines global and matching method intervals, merges overlaps and advances through them as it scans up to 366 calendar days. Memory use depends on the number of entries, independent of the length of each closure. Store-local ISO dates avoid elapsed-hour arithmetic across daylight saving changes.

The storefront calls `DeliveryCalendar::dates()` so booking adapters retain their existing interception point. The preview calls the underlying schedule directly. It never needs a quote. Exclusions affect only the preferred date choices and leave shipping methods, prices and booking capacity unchanged.

## Date confirmation after placement

The success view model consumes the confirmation and cart refresh markers together. A matching marker allows a delivery summary from Magento’s last real order only when its order, quote and store IDs match the session and current store. The shipping description and formatted order total come from the final order, including when a gateway completes checkout. The pending message follows Magento’s `pending_payment` state at render time. No API call or browser polling is involved. Pickup requires a matching pickup confirmation for the same order. A cart refresh alone cannot enable pickup details. Missing orders, canceled orders and virtual carts do not produce a delivery summary. A failed order lookup or currency formatter leaves the existing date, pickup and cart refresh behavior intact.

At final submission, `Pickup::verify()` checks current source quantities and compares the selected code and quote address with Magento's pickup search result. The same result supplies the public location label. Direct and post-order hosted payments pass this label to the confirmation. Hosted payments discard direct-only form extras before submission. It ignores any location label in the submitted form. Delivery and virtual orders carry no pickup label.


After validating the current question revision and all answers, Checkout selects the date and localized display text from the server's option map. An interactive approval carries that selection alongside the reviewed details. A pre-order handoff has no such selection.

Only after Magento returns an order ID does `DateConfirmation` associate the date or pickup location with the session's order, quote and store IDs. The non-cacheable success block consumes this entry once and discards mismatches. It never reads free-form notes or repeats other order answers. A failure to store the message leaves the completed payment response intact. No new order columns or browser storage are required.

When a provider creates its own order, Checkout records a separate one-time cart refresh request. It contains only the quote and store IDs. Direct and hosted orders without receipt details use the same mechanism. On Magento's success page, a matching confirmation or refresh request initializes the native `Magento_Checkout/js/empty-cart` component. It checks cached customer data and reloads the cart from Magento when needed. A cart refresh request cannot display an address or date.

## Extend order questions

Additional modules may implement `KramKit\Checkout\Api\OrderFieldProviderInterface` and register their objects in the `providers` array of `KramKit\Checkout\Model\OrderFields` through frontend dependency injection. Prefer a proxy for an expensive service. Use stable, distinct keys of up to 48 lowercase letters, digits and underscores starting with a letter. Reserve `requested_date` for the built-in calendar. Return a translated `label`, a boolean `required` flag and an `options` map of string keys to display labels. An empty map creates a text question. Use only trusted labels and escaped, plain text values.

The checkout reads the fields again at submission. A revision digest catches changed choices or labels, including calendar changes across cutoff. Required answers and the current allowlist are checked independently on the server. Accepted answers are stored as plain text in the Magento order note. The interface is intended for fulfillment preferences with no price impact. Carriers, fees, tax and availability must still be implemented through Magento shipping and quote services.

## Frontend integration

The checkout returns a private, no-store document. The CSS and JavaScript have versioned Magento asset URLs. An allowlisted color passes through Magento's secure HTML renderer. Intermediate requests using the `X-Checkout-Fragment` header with value `form` receive a replacement form. JavaScript preserves the details panel for inline review, invalidates the displayed selection after an edit and announces the new total. A bubbling `kramkit:updated` event on the checkout element exposes the completed form action in `event.detail.action`. No personal data is included in that event. Full-page posts work without JavaScript except for actions that require Google verification.

Use standard theme fallback to override module templates and assets. Preserve field names, action values, the form key, the review value and the regular checkout link. The document does not include unrelated theme layout blocks by default. Test custom tracking, privacy, tax, gift, VAT, inventory and address integrations on the actual storefront. Merchant agreement HTML is restricted to basic formatting, lists and links. Multi-address shipping, custom delivery widgets, embedded gateways and additional required attributes need separate integration.

## Platform references

- [Adobe Commerce checkout preparation](https://developer.adobe.com/commerce/webapi/rest/tutorials/orders/order-prepare-checkout/)
- [Adobe Commerce order placement](https://developer.adobe.com/commerce/webapi/rest/tutorials/orders/order-create-order/)

The storefront calls PHP services in the current Magento session and embeds no API token.

## Frontend builds and delivery

In delivery mode, the initial details form checks whether pickup is enabled and skips the inventory search until a form-key-protected locations request. A selected pickup code requests a fresh list immediately. An empty result and a failed lookup leave delivery available. A stale pickup code stays visible until a shopper changes it. The server still validates eligibility during address preparation and before order submission.

The default form script, local pickup filter and address suggestion listener can share one inline script rendered by Magento. The listeners are registered before the main form. Any required script override, unresolved file or verification dependency preserves the ordered external script set. Consent management and other extensions keep their own script loading policies.

Edit the readable sources under `view/frontend/src`. Regenerate each changed bundle from the module root. Use Terser 5.44 and the Magento installation's CSSmin executable. Keep these build tools outside the runtime package.

```sh
terser view/frontend/src/checkout.js -c -m -o view/frontend/web/js/checkout.js
terser view/frontend/src/pickup.js -c -m -o view/frontend/web/js/pickup.js
terser view/frontend/src/suggest.js -c -m -o view/frontend/web/js/suggest.js
cssmin -i view/frontend/src/checkout.css -o view/frontend/web/css/checkout.css
node --test Test/Frontend/*.cjs
```

Inspect the transfer size of public JavaScript and stylesheets at the final edge. Magento's standard Nginx sample already enables compression. If it is missing, the [static compression example](static-compression.conf) belongs inside the existing static files location. Check for duplicate directives, validate with `nginx -t` and inspect the final response with a client accepting gzip. Look for a compressed response, a matching decoded asset and a cache variation by Accept-Encoding. Keep personalized checkout pages and form fragments private and uncached. Leave consent enforcement, script order and CSP in place.

The optional `kramkit_checkout_wallet_prepared` event carries the current quote when the server prepares a native wallet page or redirect. It records a handoff, before the customer has necessarily opened a payment sheet. Read paid outcomes from Magento sales data.
