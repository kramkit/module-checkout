# Merchant guide

## Choose a store and payment methods

Start with a store view that accepts a simple offline method. Make sure a physical product has a valid carrier for your test postcode. A website may have multiple store views, each with a separate switch, payment selection, note and color. The admin role needs the **KramKit Checkout Configuration** permission. Magento's **Payment Methods** and **Delivery Methods** sections remain the source of method settings.

| Setting | Initial value | What it controls |
| --- | --- | --- |
| Enable | No | The standard checkout entry point can display the new form for eligible carts. |
| Show coupon field | Yes | Buyers can apply or remove one Magento cart coupon. Coupons with unsupported verification stay in the cart. |
| Accent color | #125b50 | Use six hex digits after the hash. An invalid color or one below 4.5 to 1 contrast against white uses the default. |
| Checkout note | Empty | Plain text below the receipt. Use this for a short dispatch cutoff or collection reminder. |
| Supported payment methods | Five direct methods | Select the allowed methods. Magento must offer each method for this cart. |
| Layout | Adaptive | Use a separate review step up to 760 px and an inline review on larger screens. Guided always uses a separate review. Continuous enables inline review at every size. |
| Show order comment | Yes | Buyers may add a plain text note of up to 5,000 characters for direct orders. |
| Show newsletter option | No | Offer an unchecked opt-in with direct orders when Newsletter and the shopper policy permit it. Protected newsletter signups stay on the native form. |
| Allow cart editing | Yes | Let buyers change eligible quantities and remove individual items. |
| Show optional address fields | No | Expand extra address lines and optional business or name fields. Buyers can reveal them individually when collapsed. |
| Default shipping method | Lowest price | Choose the lowest displayed rate or the first available rate in Magento order. |
| Default payment method | Automatic | Preselect the configured eligible method or the first available method. |
| Resume checkout in session | Yes | Reopen a matching review for up to 15 minutes. A cart change or revised agreement requires a new review. |

After an address edit, the checkout checks the saved delivery and payment choices against the updated cart. It keeps eligible choices and shows a notice when a choice is unavailable. The configured defaults apply when a replacement is needed.

For a store with bank transfer and hosted card payments, select **Bank Transfer Payment** and the configured hosted method. Keep the regular checkout available for any inline card fields. Never put card details, credentials or sensitive information in a note. Configure payment instructions in the payment method itself.

In Checkout 0.6.2 and later, open **Payment guidance** to show shoppers what to expect from the next step for any installed payment adapter. Each adapter has a separate switch. Review shows the guidance only for the selected method alongside its configured payment instructions.

## Check the experience

The **Readiness** panel shows the saved store configuration, active payment methods and protection settings. The **Details** form uses the store's countries, region lists, postcode rules and address attributes. A signed-in customer sees their account email. Magento can prefill the default account address. The shopper can edit the delivery fields and enter a separate billing address. Virtual-only carts ask for billing. Signed-in shoppers can choose a saved address or request that a new address be added after a successful direct order. A saved address is never overwritten by an edit. Selecting an address is restricted to that shopper and the countries allowed in the store.

For collection, configure Magento In-Store Delivery and enable pickup at a source linked to the website stock. Provide the full address, including a region ID where required. Stock the physical items at that source. The selector appears when an eligible location exists. The customer enters billing details and the order uses the selected source for pickup. The source address is excluded from address-book saves.

**Review & pay** shows the contact and address, eligible shipping rates and available payment methods. The first review follows your default shipping and payment choices. Edit one or more quantities, then choose **Update** once to refresh the receipt. With JavaScript enabled, the main action stays disabled until the quantities are confirmed or restored. Check the selected method before confirming. The customer may edit their details, switch methods or change a coupon. The receipt identifies changed charges and shows the previous total and difference. Required checkout terms must be accepted before the final button creates an order.

For a purchase order, enter a reference of up to 32 characters. To use PayPal Express, configure the Magento PayPal module and explicitly select its method in the allowed payments list. **Continue to** sends the shopper to Magento’s provider flow. That flow handles payment and confirmation. Verify cancellation, provider return, terms and final order status in the merchant sandbox. Use direct payments for pickup, optional notes, newsletter consent and requested address saving.

On small screens, expand **Order summary** to inspect products, discounts, delivery and tax. With JavaScript disabled, use **Update address fields** after changing the country, pickup or billing choice, **Use selected address** after selecting an address, then **Update total** after changing methods. The final action always submits to Magento. Google verification requires JavaScript.

## Arrange the address form

Choose a store view and open **Address and delivery → Address layout**. Clear inheritance to override a parent setting. Start with **Default**, **Compact** or **Business**. Move a field up or down and set its width. Toggle **Live preview** to inspect the arrangement. **Reset** returns to the layout loaded at the start of this edit. Save the Magento configuration to publish it. The preview shows the available slots. Magento address attributes still determine visibility, country-specific region requirements and field lengths. The mobile form stacks narrow fields automatically.

## Help customers find an address or pickup point

Enter public postcode data under **Local postcode suggestions**. Use one location per line with the two-letter country code, postcode, city and optional Magento region code. The last entry below uses the region code stored by Magento for Bavaria.

```text
US|94607|Oakland|CA
US|94108|San Francisco|CA
FR|75001|Paris
DE|80331|München|BAY
```

The directory is a small, public list for frequently served areas, limited to 65,535 bytes. Keep names, private addresses and contact details out of it. Type at least two postcode characters, then select a result with a pointer or the arrow keys and Enter. Results stay within the selected country. The shopper can always type a different address. The local service returns up to ten matches. An empty directory turns off the lookup and its script.

For in-store pickup, the checkout adds a search field above lists of more than five eligible locations. Search by name, street, city or postcode. The current selection stays available when filtering. Magento checks the chosen location and stock again before placement.

## Offer delivery dates and order questions

Select **Add delivery rule**, enter the Magento shipping method code, set a lead time of 0 to 30 calendar days and select weekdays and the store-local cutoff. Use `*` for a fallback. A method-specific rule takes priority. At or after cutoff, the first possible date moves forward one additional calendar day. Add holidays or other exclusions to **Unavailable dates** using `YYYY-MM-DD`. The checkout offers up to seven eligible dates. The preferred date is a request. It does not reserve stock, a driver or a time slot with a carrier.

With **Add question**, enter a unique code, a label and a requirement. Leave choices blank for a short text answer or enter a comma-separated list. Leave the method empty to ask every buyer. Narrow a question to a method such as `flatrate_flatrate` or use `virtual` for digital-only carts. Configure up to ten questions. If you have existing rules, **Edit plain text** and **Return to structured editor** switch between the two views.

```text
entrance|Entrance|required|Front,Side|flatrate_flatrate
reference|Reference|optional
```

The answer becomes part of the Magento order note, even when the general comment field is disabled. Collect routine fulfillment details only. Do not request confidential data, gate codes, payment information or legally binding consent here. Use Magento checkout agreements for consent. Order questions are specific to this checkout. Requirements that must apply to all sales channels need separate Magento-level enforcement.

Pre-order redirects cannot carry these answers. A required question removes such a redirect from the available methods. Optional answers are unavailable on that flow. Direct payments and methods that redirect after Magento creates the order support these questions.

## Compare two layouts

The optional Insights module adds **Layout experiment** at store view scope. Choose a different alternate layout, enter a new experiment code and enable the comparison. Eligible carts receive one consistent layout within the checkout session. The panel compares first displays, reviews, direct submissions and hosted handoffs over 30 UTC display dates. A handoff is not a payment confirmation.

For direct-only samples of at least 100 displays per layout the panel checks whether the 95% Wilson intervals for the two submission rates overlap. A separated result is a signal to investigate. Confirm actual paid orders, keep traffic conditions comparable and allow recent cohorts to complete. To adopt a layout, pause the test and save your preferred layout. Expiration uses Magento cron after 90 UTC cohort dates. No additional browser tracker is required.

## Choose payment integrations

Start in the provider module. Set the store scope, test environment, keys, supported currencies, countries and redirect mode. Keep credentials in the official provider settings. Add the matching KramKit adapter and select the same store view under **Sales → KramKit Checkout**.

1. Search **Supported payment methods** by provider, method title or Magento code. Use **Configured** to find entries with matching local settings and **Selected** to review your choices. A search never clears hidden selections.
2. Save the store view and reload it. Choose **Selected methods to check** to find missing settings or disabled methods. If a previously selected adapter has been removed, its saved code appears below the list. Reinstall the adapter or save a revised selection. Inherited selections follow the parent scope.
3. Check when the payment step occurs. **Provider approval before order** opens a dedicated card or PayPal screen after review. **Redirect before order** delegates placement to the provider flow. PayPal Express and Worldline use this route. **Redirect after order** creates a Magento order first. An order awaiting payment needs a successful provider confirmation before fulfillment.
4. Check a representative basket with every supported country, currency, shipping method and device. Repeat with signed-in and guest customers. Keep regular checkout available for any wallet, saved card or special payment feature outside the enabled adapters.

A configured entry only reflects local settings. It cannot confirm account activation, key validity, wallet eligibility or authorization. The storefront checks the current cart again before submission. For store pickup, choose a direct method. Check provider notifications, pending payment recovery and cancellations in the merchant's test environment.

## Set up card and PayPal approval

Use the official gateway settings for credentials, the account, currency and payment action. Enable only the matching adapters. Use the store view selector to check the saved configuration and read any setup guidance beside the method. The same guidance appears for selected methods in the CLI with `--payments`. Keep HTTPS and synchronous order placement enabled.

| Method | Check before testing |
| --- | --- |
| Adyen Credit or Debit Card | Choose Redirect 3D Secure 2. Check the webhook username, password, environment HMAC key and client key allowed origins. Serve the original Adyen extension assets unchanged. |
| Adyen iDEAL or Wero, TWINT and Trustly | Check the account, country and currency. The provider must offer a redirect without additional form fields. |
| Braintree Credit Card | Configure Hosted Fields, permitted card types, the merchant account, 3D Secure and fraud settings. A Braintree-specific reCAPTCHA policy requires standard checkout. |
| Adobe Payment Services PayPal | Complete onboarding. Enable PayPal Smart Buttons at checkout and PayPal wallet funding. Use matching base and display currency. App Switch requires standard checkout. |

The buyer selects the method and confirms the reviewed total. The three interactive methods then open a payment page showing the store and total. **Change payment method** returns the buyer to the existing review and invalidates the approval. Refreshing the page reuses the pending attempt. The original 15-minute review period still applies.

Check cancellation, refusal, a second submission, a changed basket and a successful sandbox order. If a browser cannot load secure fields, choose a different method or standard checkout. If an order may have been created, check the order and provider status before retrying. Never ask a buyer to put payment data in an order note.

## Configure hosted Mollie payments

The optional bridge supports 20 hosted methods including Bancontact, Bank Transfer, BLIK, Credit Cards, EPS, iDEAL / Wero, PayPal, TWINT and Wero. Review the complete method list in the bridge README. For KBC/CBC set **Issuer List Style** to **None**. Enable the methods in Mollie and select them in **Supported payment methods**. For hosted cards set **Use Mollie Components** to **No**. Embedded cards, saved cards and express flows remain with the regular checkout. The bridge does not add fields for card numbers.

When the buyer continues, Magento creates the order and passes control to the Mollie module. Check the payment status in Mollie and Magento before fulfillment. A pending order alone does not confirm payment. Use the merchant test environment to verify payment, cancellation, return and webhook delivery.

## Verify protected actions

Keep CAPTCHA and reCAPTCHA settings in Magento. The checkout requests the configured challenge separately for discount codes and order placement. A shopper can refresh an image, correct an answer and retry. A change to the terms or total clears the agreement selection. The checkbox, invisible v2 and v3 Google modes require both website keys and working access to the provider. Confirm the selected type and keys under **Security → Google reCAPTCHA Storefront**. If the order configuration cannot be resolved, the store opens its regular checkout. If only coupon verification is unavailable, the cart handles discount codes.

## Diagnose an unexpected result

Run the following command using the store view code shown under **Stores → All Stores**.

```sh
php bin/magento kramkit:checkout:status --store=default
```

Add `--check` for a deployment check. It returns a nonzero exit code for a missing store view, a disabled checkout, disabled one-page checkout, no active selected method or an unsupported order reCAPTCHA type or missing keys. Free-only stores can pass this configuration check. Add `--payments` to list each payment code, selection, redirect timing and configuration state. With both flags the command also fails for a selected hosted method marked `disabled`, `missing` or `setup`. It does not check provider connectivity, key validity, stock, shipping or cart-specific restrictions.

| Observation | Check |
| --- | --- |
| The cart or sign-in page opens | Check stock, cart errors, the minimum amount, one-page checkout and guest permissions. |
| The regular checkout opens | Check the store switch, the order verification warning, supported payment availability and other checkout routing extensions. |
| The discount field is missing | Check the field switch and coupon CAPTCHA. The cart handles coupons when the configured challenge is unavailable. |
| No delivery option appears | Check the country, region, postcode, carrier conditions and shipping origin. For pickup, verify the website stock, source address and item quantities. |
| A payment method is missing | Check the store selection, method status, eligible countries, currency and amount limits. A zero total uses the free method. |
| The review changed | Check the cart and review it again. A new review in another tab replaces the previous confirmation. |
| The connection drops after ordering | Check the order history or confirmation before retrying. Support can look up the order in Sales. |

## Rollout and rollback

Use the store view switch for a gradual rollout. Confirm that your regular checkout still works for every external payment gateway. Verify any custom checkout event tracking, tax presentation, privacy notices, consent and address extensions on the actual storefront. A standalone document does not automatically include theme scripts or layout blocks. Leave the feature off where mandatory custom components are missing.

To roll back, turn off **Enable** at the affected scope, save configuration and refresh the configuration cache. Existing Magento orders and cart records remain in their normal storage. The base module has no dedicated tables. The optional Insights module has one aggregate reporting table. Export any reports you need before uninstalling it.
