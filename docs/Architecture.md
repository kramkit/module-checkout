# Design and extension boundaries

## Shopper and merchant needs

The checkout starts with one question for the buyer. How much will this order cost after delivery and discounts? A receipt follows the order as the shopper makes choices. Changes show both the previous total and the affected charges. Merchants can keep Magento payment, shipping and address rules in one place. Advanced presentation settings live in a separate configuration group.

The module implements its own PHP classes, form templates, CSS, JavaScript and small SVG shapes. It uses standard browser controls and Magento service contracts. The package includes no external checkout framework, remote font, icon library or payment SDK.

## Request path

1. A frontend plugin checks the original checkout path after Magento dispatch. It keeps redirects and non-page responses intact. Only an eligible page becomes a private checkout document. The `standard=1` query keeps the store's configured checkout. Unsupported or incomplete order verification keeps the configured checkout. A separate coupon check determines whether the cart must handle discount codes.
2. The main form posts to `checkout/kramkit/update`. Every action validates the form key and resolves the cart from the current session. A shopper can submit choices and visible item IDs. The server resolves prices, totals and account ownership. The address selector looks up a saved address only within the authenticated customer's eligible addresses.
3. Magento address metadata and directory settings determine fields and validation. A physical order uses `ShipmentEstimationInterface` and `ShippingInformationManagementInterface`. Virtual carts use `BillingAddressManagementInterface`. A changed address must survive the save before review. Pickup uses the website's Magento Inventory search and source items. Per-source physical quantity is a preliminary filter. Magento still owns reservations, saleability and final order checks.
4. The editor checks visible line ownership, editability and quantity rules for all submitted lines before updating the session cart. Unchanged lines require no cart write. The coupon service applies or removes a code. `PaymentMethodManagementInterface` supplies the currently eligible methods. An allowlist restricts checkout to installed integrations. Changes recalculate the quote before confirmation.
5. The server keeps a random review value, expiry time, displayed rates and fingerprints of the quote and terms in the checkout session. The quote fingerprint includes item options, amount, addresses, store, customer, pickup location, delivery and payment. A new review replaces the old one. Reloading a review checks its validity again. A reload does not restore newsletter consent, notes, purchase order references or agreement checkboxes.
6. Magento validates the accepted agreement IDs. Direct placement uses the customer or masked guest payment information service. A request-scoped observer rechecks the reviewed quote during submission and applies an optional order comment. The ordinary store checkout has no pending review. After a successful direct order, the module processes requested address saves and newsletter subscriptions separately. A failure in either optional action cannot trigger a second order.

## Verification and retries

Native image challenges use Magento’s current form policy. The payment limiter and coupon service consume the native answer. A rejected payment limit check can restore the same unexpired review only while the quote fingerprint still matches. A payment attempt that reaches order submission consumes the review.

Google verification uses Magento’s storefront type and validation settings for the requested action. The widget receives public rendering settings. The remote script loads when the first protected control becomes visible. A closed coupon panel alone does not load it. Stale callbacks from a replaced form cannot submit its successor. Magento validates the response before coupon application or payment handoff. No answer is persisted in browser storage.

## Payment integrations

The direct methods are `checkmo`, `banktransfer`, `cashondelivery`, `purchaseorder` and `free`. The purchase order reference goes into Magento's payment data. The free method is limited to zero totals.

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
