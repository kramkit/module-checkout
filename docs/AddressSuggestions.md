# Address suggestions

In **Stores → Configuration → Sales → KramKit Checkout → Address and delivery**, choose the configuration scope you want to update.

- **Local postcode suggestions** use the public location rows you enter in Admin. For each line, provide `country|postcode|city|region code` with the final region code optional. The adjustment is available while shoppers type in Postcode, including when a street provider is on. Leave the directory blank if you have no local rows.
- **Street address autocomplete** starts in **Local postcode directory only** mode. To enable an external provider, select it, save a key and test the intended store view. Enable Places API (New) and billing for a Google key. Enable Address Capture for a Loqate key. Use a provider API restriction and a checkout-server IP restriction where available. Set provider-side request quotas or lookup limits before enabling the integration. [Google Places setup](https://developers.google.com/maps/documentation/places/web-service/get-api-key) · [Loqate key setup](https://docs.go.gbgplc.com/docs/loqate/loqate-basics/create-an-api-key)

Shoppers select a country and type at least four characters in the first street line. They can choose a suggestion with a pointer or with the arrow keys and Enter. Escape closes the list. Some Loqate results open a group of more specific addresses. Selecting a street address fills matching fields for that address. Check the postcode, apartment or unit, and state or province before continuing. An existing additional street line remains editable. Choose the correct region manually when the provider's region cannot be matched to the Magento directory.

The browser makes a form-key-protected POST to Magento. Magento makes the provider request from the server after confirming the store scope, checkout session and permitted country. Requests send the typed street fragment, selected country and storefront language. A follow-up request sends a provider result ID. The module encrypts keys in Magento configuration and omits keys, street queries and provider responses from application logs. It returns private, non-cacheable responses. Short-lived result tokens restrict retrieval to results issued in that checkout session. The session limit is 45 external lookups per minute. Provider-side quotas and restrictions apply across sessions.

Review your provider's usage, geographic coverage, billing and privacy terms for each store view, then update your customer privacy notice before enabling the provider. Google Maps attribution appears next to Google suggestions. [Google Maps Places policies and attributions](https://developers.google.com/maps/documentation/places/web-service/policies) · [Loqate Address Capture implementation guide](https://docs.go.gbgplc.com/docs/loqate/our-services/address-capture/implementation-guide)

Availability, address structure and region names vary by country and provider. Magento still validates the shopper's submitted address and determines available shipping methods. If a provider times out or a search returns no suitable address, shoppers can keep typing, use browser autofill, or use the merchant's local postcode directory when configured. With JavaScript disabled, shoppers can complete the checkout through the editable address fields.

## Store verification

1. Confirm that the default mode makes no provider requests and that manual address entry and the configured local postcode directory work.
2. With one provider enabled at the intended scope, type an approved test street for an allowed country. Confirm that only the current shipping or billing form is updated, and that the checkout can continue with the populated fields.
3. With Google Places, check the visible Google Maps attribution. With Loqate, select a group, then a specific address. Confirm that keyboard selection, pointer selection and Escape work at narrow and wide viewport sizes.
4. Repeat with a provider timeout or rejected credential. Confirm that manual entry remains available and that any configured local postcode suggestions still work. Verify a country with a Magento region selector and a country using free-text regions.
