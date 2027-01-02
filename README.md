# KramKit Checkout

> [Guided demo](https://kramkit.com/extensions/checkout/#demo) · [Screenshots](https://kramkit.com/extensions/checkout/#extension-screenshots-title) · [Installation](https://kramkit.com/extensions/checkout/#installation) · [Check compatibility](https://kramkit.com/tools/compatibility/) · [Request a free assessment](https://kramkit.com/assessment/?service=install&module=checkout)

## 1.0.0-rc.1 · Staging release

Checkout checks the latest review before placing an order and can recover confirmed offline orders after a late error. Test pickup, mobile review and the selected payment adapters in staging. Provider sandbox and device checks remain open.

Test on a staging copy before production use. Run the normal Magento upgrade, rebuild generated classes and static assets, and clear the affected caches.

KramKit Checkout lets shoppers adjust a cart, choose delivery or store pickup and see what changed in the total before ordering. The adaptive layout keeps details and choices together on wide screens and gives small screens a separate review step. Magento calculates prices, validates the cart and creates the order.

[Mobile Express checkout](docs/ExpressCheckout.md) can start native PayPal Express or open a dedicated native Apple Pay or Google Pay button through Braintree. The store chooses which shortcuts to enable. Returning shoppers can review a prefilled address near the top of the phone form. See [address suggestions](docs/AddressSuggestions.md) and [native checkout alternatives](docs/AlternativeCheckout.md) for optional street lookup, saved cards and multiple-address shipping.

On phones, shoppers can [return to unfinished quantity changes or retry an interrupted update](docs/Merchant.md#checkout-on-a-phone) without starting over. Shipping and payment choices now request a fresh total on the next timer turn for typical taps. When only the payment method changes, Checkout checks rates and totals again and skips a second shipping save if the reviewed shipment is unchanged. The initial page can include its own styles, address suggestions, pickup filter and form script. Shoppers can request available pickup locations without filling out the address first. See the [mobile checkout measurements](docs/Verification.md#server-and-mobile-timings-in-064-rc13).

Store pickup supports [optional hosted payments](docs/Merchant.md#hosted-payments-for-store-pickup) when Magento creates the order before the redirect. The merchant selects eligible methods per store view. Existing stores keep their previous behavior until configured.

On eligible visits, Magento can open the standalone form without building the standard checkout block tree. The store's checkout controller still runs. Review [layout compatibility](docs/Merchant.md#standard-checkout-layout) when upgrading a store with custom checkout extensions.

## Install

**1.0.0-rc.1 is a release candidate for staging.** Check the [acceptance results and remaining checks](docs/Verification.md#acceptance-in-100-rc1) before rollout. Older add-on manifests can restrict the core to 0.x. Use compatible add-on builds with an explicit 1.x constraint and review the Composer resolution before updating.

When upgrading to 1.0.0-rc.1, regenerate Magento’s factories, interceptors and dependency injection metadata before serving traffic. Redeploy static assets for every active theme and locale. If upgrading the optional Checkout Insights package, include its database changes in the same deployment. Test enabled provider integrations on staging before rolling out. Review the [static asset delivery settings](docs/Architecture.md#frontend-builds-and-delivery) at your server or CDN.

Use a staging store with Magento Inventory pickup, Newsletter, Offline Payments, CAPTCHA and the Magento reCAPTCHA packages installed. The carrier and newsletter can remain disabled. Check all package requirements in `composer.json`. For manual installation, install the required KramKit Core and its AI Assistant dependency first. Extract the package contents directly into `app/code/KramKit/Checkout`. Install one copy only. From the Magento root, run the usual deployment steps for your environment.

```sh
php bin/magento module:enable KramKit_Checkout
php bin/magento setup:upgrade
php bin/magento cache:clean config compiled_config layout block_html full_page
```

Include the following commands in production builds. Add each storefront locale to static content deployment.

```sh
php bin/magento setup:di:compile
php bin/magento setup:static-content:deploy -f en_US
```

## Activate on one store view

1. Check **Stores → Configuration → Sales → Payment Methods**. Enable at least one supported method for the relevant customer countries and order values.
2. Open **Stores → Configuration → Sales → KramKit Checkout**. Select a test store view. Set **Enable** to **Yes** and save. Keep the defaults for direct payments or narrow the allowed list. Check **Readiness** after saving. The shipping methods and customer address settings come from Magento.
3. Run `php bin/magento kramkit:checkout:status --store=default --payments --check` with your own store view code. Add a product to a test cart and visit `/checkout/`.
4. Check the actual rate, tax, payment, confirmation and resulting test order. Verify `/checkout/?standard=1` for alternative payments. Switching **Enable** back to **No** restores the regular storefront flow.

The switch is off on installation. Five direct payment methods are selected by default. PayPal Express is an optional handoff to the Magento payment controller. Keep the regular checkout configured for other providers and unsupported verification settings.

## Make the experience your own

Open **Address and delivery** to arrange address fields, set up local postcode suggestions, choose delivery days or add questions for a particular carrier. Changes follow Magento configuration scopes. These features need no theme build or external address service. Leave optional settings blank to keep the default checkout.

### Schedule closures by delivery method

In **Unavailable dates**, block a public holiday for all methods or enter a separate date range for one carrier or pickup. The [calendar guide](docs/Merchant.md#offer-delivery-dates-and-order-questions) covers cutoff checks, plain-text examples and the read-only preview. Existing single-date lists work without conversion. When upgrading, refresh generated code and Admin static assets before testing the editor.

```sh
php bin/magento kramkit:checkout:dates --store=default --method=flatrate_flatrate --at="2027-03-26 14:59"
```

The Magento success page shows the final delivery method and order total for shipped orders and confirmed store pickups. A pending payment message helps shoppers avoid paying twice while Magento waits for confirmation. Shoppers also see their requested delivery or pickup date. Pickup orders also show the verified store name and address, even when the shopper skipped the date. [Check the confirmation behavior](docs/Merchant.md#check-the-order-confirmation) when deploying a custom theme.

## Optional layout comparisons

Install the matching optional Insights archive under `app/code/KramKit/CheckoutInsights`. Enable `KramKit_CheckoutInsights` and repeat the deployment steps above. Select a store view and open **Layout experiment**. The add-on stores aggregate counters and quote attribution for payment reporting. Collection starts only when enabled. [Compare paid purchases and gross revenue](docs/Merchant.md#compare-two-layouts) and run Magento cron for daily data expiration.

## Pay on Account

Checkout 0.6.3-rc.1 and later support a separate direct payment extension for merchant-managed trade credit. Install KramKit B2B Credit & Net Terms 1.0.1-rc.1 and KramKit B2B Credit Checkout 1.0.0-rc.1 to add the choice. It leaves the default selection unchanged. See the [merchant guide](docs/Merchant.md) for store activation, PO handling and the fallback route.

## Optional payment integrations

The distribution contains the core ZIP, eleven independent payment adapters, the optional Insights ZIP and the English handbook. Unpack the distribution first. Install the core and only the adapters for your existing gateways. Each adapter requires its own official Magento provider extension. Neither credentials nor third-party extensions are bundled.

| Adapter suffix | Official Magento package and version checked | Method codes | When Magento creates the order |
| --- | --- | --- | --- |
| `AdobePayments` | `magento/module-payment-services-paypal` 2.17.1 | 1 | After PayPal approval |
| `Adyen` | `adyen/module-payment` 11.5.0 | 4 | After encrypted card entry or bank selection, before any redirect |
| `Braintree` | `paypal/module-braintree-core` 4.8.0 | 1 | After card tokenization and applicable verification |
| `Mollie` | `mollie/magento2` 3.4.1 | 20 | Before redirect |
| `MultiSafepay` | `multisafepay/magento2` 4.4.2 | 57 | Before redirect |
| `PayNL` | `paynl/magento2-plugin` 4.1.2 | 32 | Before redirect |
| `Payplug` | `payplug/payplug-magento2` 4.9.0 | 8 | Before redirect |
| `Paytrail` | `paytrail/paytrail-for-adobe-commerce` 2.3.2 | 1 | Before redirect |
| `QuickPay` | `quickpay/magento2` 2.5.4 | 11 | Before redirect |
| `Stripe` | `stripe/module-payments` 4.7.1 | 1 | Before redirect |
| `Worldline` | `worldline/module-magento-payment-hosted-checkout` 1.63.0 plus optional Redirect Payment 1.62.0 | 1 + 18 | Provider manages placement after redirect |

A payment brand can occur under several providers. The 155 codes describe the complete optional catalog. Merchant configuration, enabled provider modules, devices and cart rules limit which options a buyer sees. The five direct methods and the PayPal Express handoff are part of the core.

Adyen card entry, Braintree Hosted Fields and Adobe Payment Services PayPal open a separate payment page after review. Only this page loads the selected provider's browser SDK. Adyen iDEAL or Wero, Trustly and TWINT use server-side redirects without a browser SDK in KramKit. Methods depend on the merchant account and the particular cart.

For example, after installing the official Stripe connector in hosted mode, extract `KramKit-Checkout-Stripe.zip` to `app/code/KramKit/CheckoutStripe`. Enable `KramKit_CheckoutStripe` and repeat the setup and deployment steps. For another adapter, replace `Stripe` in the filename, folder and module name with its suffix from the table. Follow the adapter README for mode and account requirements.

Select the store view, search **Supported payment methods**, enable the desired entries and save. Check the saved configuration with `php bin/magento kramkit:checkout:status --store=default --payments --check`. Test successful payment, cancellation, provider return and notifications in the merchant's test environment before public rollout.

With Checkout 0.6.2 or later, use the **Payment guidance** group to show next-step guidance for the selected method during order review. A separate preference appears for each installed adapter.

## Further reading

- [Merchant guide](docs/Merchant.md)
- [Design and extension boundaries](docs/Architecture.md)
- [Acceptance checks](docs/Verification.md)
- [Release notes](CHANGELOG.md)
- [Package requirements](composer.json)

## Third-party software

KramKit develops this extension independently. Product names identify compatible services and software. The trademarks belong to their respective owners. References to these products do not imply sponsorship or endorsement. The [MIT license](LICENSE) covers KramKit code. Each external package or service retains its own terms.
