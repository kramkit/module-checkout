# Mobile Express checkout

## Wallets

Under **Stores → Configuration → Sales → KramKit Checkout → Express checkout**, enable the feature and the desired wallet for the store view. Wallets are off by default. Use an HTTPS storefront with the corresponding Magento extension configured and authorized for the store, currency, domain, browser and customer.

- For PayPal Express, enable its cart shortcut and select PayPal Express in the supported payment methods. The button starts Magento's native PayPal Express cart flow.
- For Apple Pay or Google Pay, enable the Braintree method, the individual wallet and its cart shortcut. The first tap opens a separate private Magento page with the native Braintree button. The shopper activates that button on a compatible device. This extra tap lets the provider handle browser capability checks and the payment sheet. If it cannot offer a button, the shopper can return to regular checkout.

The initial form loads no wallet SDK on behalf of this feature. Wallets supply their own address details. The handoff submits a form key and a single-use selection bound to the current cart for up to 15 minutes. Unsaved form details and discount entries are excluded. Update quantities and apply discounts first. The server rechecks the active cart, payment methods and store configuration on submission. A new review invalidates the previous offer. A pending approval for the same cart prevents a competing wallet handoff.

The regular flow retains virtual, free, pickup and multishipping carts, mandatory checkout verification, agreements and required order questions. Dynamic question providers also keep the regular review step. Keep wallets disabled if a store requires custom data or other policies the native provider flow cannot collect. A wallet handoff alone proves neither authorization nor payment.

## Returning shoppers

A compact **Review saved address** action can appear on a phone with valid prefilled details and a separate review step. Check the displayed street, city and postcode or edit the fields. Changes dismiss that shortcut. The normal review recalculates totals and still requires order confirmation. [Saved cards and multiple addresses](AlternativeCheckout.md) use their own store switches and Magento flows.

## Acceptance before launch

Verify each enabled combination in an authorized provider sandbox on the intended HTTPS domain. Check guest and customer eligibility, unsupported devices, a changed cart, expired offers, declining or canceling, second taps, an interrupted return and successful confirmation. Check the provider transaction against one Magento order, invoice, currency, discounts, shipping and tax. Confirm that no sensitive wallet data reaches storefront logs or reporting. Verify regular checkout with the provider disabled and test all required fields and agreements again.
