# Merchant guide

## Optional Pay on Account

With KramKit B2B Credit & Net Terms and its KramKit Checkout adapter installed, enable the credit method in Payment Methods. In **Stores → Configuration → Sales → KramKit Checkout**, select **Pay on Account (KramKit B2B Credit)** under **Supported payment methods** for the same store. You may choose it under **Default payment method**. Keep another method available for guests and buyers without sufficient credit.

The buyer sees the invoice terms and credit before and after the proposed order. A purchase order number can be required or optional. With JavaScript enabled, each payment method keeps its own draft in the open form. Native Purchase Order remains a separate payment method with its own required number. Confirm the reference after switching, refreshing or recalculating the cart.

A hold, overdue exposure or a new total may make credit unavailable. If the reviewed terms changed, ask the buyer to review the order again. Standard checkout is available at `/checkout/?standard=1`. Company purchases continue to require the approved request workflow.

## Choose a store and payment methods

Start with a store view that accepts a simple offline method. Make sure a physical product has a valid carrier for your test postcode. A website may have multiple store views, each with a separate switch, payment selection, note and color. The admin role needs the **KramKit Checkout Configuration** permission. Magento's **Payment Methods** and **Delivery Methods** sections remain the source of method settings.

| Setting | Initial value | What it controls |
| --- | --- | --- |
| Enable | No | The standard checkout entry point can display the new form for eligible carts. |
| Defer standard checkout layout | Yes | Skip the standard block tree when the standalone form can handle the cart. |
| Show coupon field | Yes | Buyers can apply or remove one Magento cart coupon. Coupons with unsupported verification stay in the cart. |
| Accent color | #125b50 | Use six hex digits after the hash. An invalid color or one below 4.5 to 1 contrast against white uses the default. |
| Checkout note | Empty | Plain text below the receipt. Use this for a short dispatch cutoff or collection reminder. |
| Supported payment methods | Five direct methods | Select the allowed methods. Magento must offer each method for this cart. |
| Hosted payments for store pickup | Empty | Allow selected post-order redirects for pickup. This setting can only narrow the supported payment list. |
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

## Standard checkout layout

Under **Stores → Configuration → Sales → KramKit Checkout → General**, choose a store view and check **Defer standard checkout layout**. Leave it enabled to reduce initial server work. Set it to **No** if a customization depends on standard layout events or blocks being created before the standalone form opens. This setting keeps the standalone checkout enabled.

On staging, test a guest cart and a signed-in cart with a saved address. Check the prices, required verification, consent, shipping and payment choices. Follow the standard checkout link and confirm the configured checkout works on the active theme. An incompatible fallback theme or template must be fixed separately. Test a cart with no supported payment methods to check automatic fallback.

## Check the experience

The **Readiness** panel shows the saved store configuration, active payment methods and protection settings. The **Details** form uses the store's countries, region lists, postcode rules and address attributes. A signed-in customer sees their account email. Magento can prefill the default account address. The shopper can edit the delivery fields and enter a separate billing address. Virtual-only carts ask for billing. Signed-in shoppers can choose a saved address or request that a new address be added after a successful direct order. A saved address is never overwritten by an edit. Selecting an address is restricted to that shopper and the countries allowed in the store.

For collection, configure Magento In-Store Delivery and enable pickup at a source linked to the website stock. Provide the full address, including a region ID where required. Stock the physical items at that source. Choose **Check store pickup locations** to look up eligible stores. A saved pickup selection loads the list immediately. If no location is available, choose delivery or check again. The customer enters billing details and the order uses the selected source for pickup. The source address is excluded from address-book saves. Pickup starts with eligible direct payment methods. You can also enable selected hosted payment methods for pickup.

**Review & pay** shows the contact and address, eligible shipping rates and available payment methods. The first review follows your default shipping and payment choices. Edit one or more quantities, then choose **Update** once to refresh the receipt. With JavaScript enabled, the main action stays disabled until the quantities are confirmed or restored. Check the selected method before confirming. The customer may edit their details, switch methods or change a coupon. The receipt identifies changed charges and shows the previous total and difference. Required checkout terms must be accepted before the final button creates an order.

For a purchase order, enter a reference of up to 32 characters. To use PayPal Express, configure the Magento PayPal module and explicitly select its method in the allowed payments list. **Continue to** sends the shopper to Magento’s provider flow. That flow handles payment and confirmation. Verify cancellation, provider return, terms and final order status in the merchant sandbox. Use direct payments for optional notes, newsletter consent and requested address saving.

### Hosted payments for store pickup

1. Configure Magento In-Store Delivery, source quantities and an installed payment adapter in a staging store. Use an eligible direct payment method as a fallback.
2. Open **Stores → Configuration → Sales → KramKit Checkout → General** at the intended scope. Select the method in **Supported payment methods** and **Hosted payments for store pickup**. Save the configuration. Clear the second list to return to direct methods for pickup.
3. Test the pickup location and the shopper's billing address separately. Confirm that the provider accepts the store's pickup address, amount and currency. Verify successful payment, delayed notification, cancellation and a retry with the same cart. The [local checks](Verification.md#mobile-pickup-payments-in-064-rc5) cover Mollie iDEAL and bank transfer.
4. Check payment status in Magento before releasing goods. The customer can see an order confirmation while a transfer is pending. Send the ready-for-pickup notification through the store's normal fulfillment process.

The second list contains installed adapters that redirect after order creation. Magento and the provider still evaluate availability for the cart. A listed method needs testing with the store's specific provider configuration. PayPal Express, other pre-order handoffs and interactive approvals remain unavailable for pickup. Their delivery behavior is unchanged.

### Checkout on a phone

For wallet setup and saved address review, see [Mobile Express checkout](ExpressCheckout.md). For native card and address selection, see [Native checkout alternatives](AlternativeCheckout.md). Optional [street address suggestions](AddressSuggestions.md) can complement the local postcode directory.

In the adaptive layout, screens up to 760 CSS pixels wide show **Details** and **Review & pay** as separate steps. Expand **Order summary** to inspect products, discounts, delivery and tax. After editing a quantity, tap **Update** to recalculate the total. If the summary is closed, tap **Review quantity changes in the order summary** near the disabled main button to return to the first unfinished edit.

If a connection problem interrupts an address, shipping or payment update, check the selected values and tap **Retry update** when the connection returns. The shopper can check the resulting fields and total before placing the order. This control never places an order. If the connection drops during final submission, check the order status before attempting another purchase.

With JavaScript disabled, use **Update address fields** after changing the country, pickup or billing choice, **Use selected address** after selecting an address, then **Update total** after changing methods. The final action always submits to Magento. Google verification requires JavaScript.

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

A pickup lookup keeps entered details and works without JavaScript. If the connection drops, tap **Retry update**. If a previous location becomes unavailable, select another location or switch back to delivery. For in-store pickup, the checkout adds a search field above lists of more than five eligible locations. Search by name, street, city or postcode. The current selection stays available when filtering. Magento checks the chosen location and stock again before placement.

## Offer delivery dates and order questions

Select **Add delivery rule**, enter the Magento shipping method code, set a lead time of 0 to 30 calendar days and select weekdays and the store-local cutoff. Use `*` for a fallback. A method-specific rule takes priority. At or after cutoff, the first possible date moves forward one additional calendar day. The checkout offers up to seven eligible dates. The preferred date is a request. It does not reserve stock, a driver or a time slot with a carrier.

### Close selected dates

Under **Unavailable dates**, select **Add unavailable dates**. Leave the method as `*` to close all methods or enter the exact Magento code, such as `instore_pickup`. Enter a start date. Leave the end date blank for a single day. Both ends of a range are included. Save at the intended configuration scope.

In **Edit plain text**, use one entry per line or separate entries with commas. Repeat the method code for each scoped entry. Existing lists of single dates continue to work.

```text
2027-01-01
flatrate_flatrate|2027-01-04..2027-01-08
instore_pickup|2027-01-09
```

In this example, all methods exclude January 1. Flat rate also excludes January 4 through 8. Store pickup also excludes January 9. An exact delivery rule overrides the fallback schedule, but global holidays still apply. Overlaps are allowed. An invalid date or reversed range prevents saving.

The calendar searches 366 days from the first possible date. If there are no eligible dates, the optional selector disappears. Delivery rates remain available. A shopper who changes methods keeps a date that is still offered. If the new choice cannot carry that request, the checkout clears it and explains why. A calendar change during payment requires a fresh review.

### Check the order confirmation

For a shipped order, compare **Delivery method** and **Order total** with the saved Magento order, including after the buyer returns from a payment provider. Checkout uses the order currency. This summary excludes contact information and addresses.

If Magento is still waiting for payment confirmation when the page loads, the buyer sees a reminder to avoid paying twice. A notification can arrive after the buyer returns. The page does not poll the gateway or update an open confirmation. Check the current payment status in **Sales → Orders** before fulfillment.

For in-store pickup, check that **Pickup location** matches the store selected at checkout. The name and address appear even without a calendar selection. The shopper is asked to wait for the store to confirm readiness. Send that confirmation through your usual pickup process. If the shopper switched to delivery, the pickup address should be absent.

For the built-in calendar, the Magento success page shows **Requested delivery date** or **Requested pickup date** with the date the shopper selected. The message acknowledges the request. Confirm actual availability through your fulfillment process. Orders without a selection show no date message. The Magento order note keeps the date in `YYYY-MM-DD` format.

The success message appears once, in the checkout session that placed the order. Custom themes must render Magento’s `order.success.additional.info` container. A payment service with its own confirmation page or a separate booking extension controls its own messages.

### Preview the dates

Run these commands after saving the configuration. Use the store view code and an exact method code. Omit `--at` to use the current time.

```sh
php bin/magento kramkit:checkout:dates --store=default --method=flatrate_flatrate --at="2027-03-26 14:59"
php bin/magento kramkit:checkout:dates --store=default --method=flatrate_flatrate --at="2027-03-26 15:00"
```

The preview uses the store time zone and prints up to seven dates. It returns 0 when dates are available, 1 when no dates match and 2 for invalid input. It does not change the store or cart. The preview covers only the built-in calendar. Check carrier availability and any separate KramKit Delivery Date booking rules on the storefront. That extension can replace the built-in selector for eligible methods.

### Add questions

With **Add question**, enter a unique code, a label and a requirement. Leave choices blank for a short text answer or enter a comma-separated list. Leave the method empty to ask every buyer. Narrow a question to a method such as `flatrate_flatrate` or use `virtual` for digital-only carts. Configure up to ten questions. If you have existing rules, **Edit plain text** and **Return to structured editor** switch between the two views.

```text
entrance|Entrance|required|Front,Side|flatrate_flatrate
reference|Reference|optional
```

The answer becomes part of the Magento order note, even when the general comment field is disabled. Collect routine fulfillment details only. Do not request confidential data, gate codes, payment information or legally binding consent here. Use Magento checkout agreements for consent. Order questions are specific to this checkout. Requirements that must apply to all sales channels need separate Magento-level enforcement.

Pre-order redirects cannot carry these answers. A required question removes such a redirect from the available methods. Optional answers are unavailable on that flow. Direct payments and methods that redirect after Magento creates the order support these questions.

## Compare two layouts

The optional Insights module adds **Layout experiment** at store view scope. Choose a different alternate layout, enter a new experiment code and enable the comparison. Eligible carts receive one consistent layout within the checkout session. The panel compares first displays, reviews, direct submissions and hosted handoffs over 30 UTC display dates. A handoff is not a payment confirmation.

With the updated Insights schema, the panel also reads paid purchases and gross paid revenue by currency from Magento. A fully paid positive order counts once per attributed cart. Partial payments contribute revenue only. Refunds do not reduce gross figures. A prepared Express redirect or native wallet page counts as a handoff even if the shopper leaves before approving payment.

After 100 eligible displays per layout, the panel compares 95% Wilson intervals for paid purchase rates. Use a difference as a reason to investigate. Allow recent cohorts time to complete. Keep traffic conditions comparable, verify actual orders and review refunds before adopting a layout. To adopt a layout, pause the experiment and save the preferred layout. Run Magento cron to expire attribution records and counters after 90 UTC cohort dates. No additional browser tracker is required.

## Choose payment integrations

Start in the provider module. Set the store scope, test environment, keys, supported currencies, countries and redirect mode. Keep credentials in the official provider settings. Add the matching KramKit adapter and select the same store view under **Sales → KramKit Checkout**.

1. Search **Supported payment methods** by provider, method title or Magento code. Use **Configured** to find entries with matching local settings and **Selected** to review your choices. A search never clears hidden selections.
2. Save the store view and reload it. Choose **Selected methods to check** to find missing settings or disabled methods. If a previously selected adapter has been removed, its saved code appears below the list. Reinstall the adapter or save a revised selection. Inherited selections follow the parent scope.
3. Check when the payment step occurs. **Provider approval before order** opens a dedicated card or PayPal screen after review. **Redirect before order** delegates placement to the provider flow. PayPal Express and Worldline use this route. **Redirect after order** creates a Magento order first. An order awaiting payment needs a successful provider confirmation before fulfillment.
4. Check a representative basket with every supported country, currency, shipping method and device. Repeat with signed-in and guest customers. Keep regular checkout available for any wallet, saved card or special payment feature outside the enabled adapters.

A configured entry only reflects local settings. It cannot confirm account activation, key validity, wallet eligibility or authorization. The storefront checks the current cart again before submission. For store pickup, choose a direct method or a tested hosted method enabled for pickup. Check provider notifications, pending payment recovery and cancellations in the merchant's test environment.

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

For an automated check, request a JSON report and use the command exit status.

```sh
php bin/magento kramkit:checkout:status --store=default --payments --check --json
```

Inspect `ready`, `issues` and `failed_methods`. The `payments_checked` field indicates whether the per-method checks ran. The `payments` map is present only with `--payments`. It includes method codes, selection, flow and status. Run the text version for provider setup advice. Without `--check`, a valid store can report `ready: false` with a successful exit status. A missing or invalid storefront always returns a failure status.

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
