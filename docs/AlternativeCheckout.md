# Native checkout alternatives

Enable **Ship to multiple addresses** or **Use a saved card** for each store view that should offer the corresponding handoff. These choices appear for a signed-in shopper using their active cart on the current HTTPS storefront. Required KramKit order fields keep the shopper in the KramKit checkout so those fields are collected.

## Ship to multiple addresses

Enable Magento Multishipping and its multiple-address checkout option for the same store view. Magento checks the current cart’s items, quantities and minimum order settings. Pickup, configured checkout agreements and order verification keep the shopper on the regular checkout path. The handoff opens Magento’s address allocation flow, where Magento handles shipping, billing, supported payment methods and orders.

## Use a saved card

Enable Magento Vault and configure a card gateway with an active Vault method in the store view. A signed-in shopper with at least one visible, unexpired card for an eligible payment provider and the applicable website can use the link. Legacy cards with no website assignment remain eligible if their provider and customer match. The link opens Magento standard checkout, where the shopper chooses a card and completes the order under the gateway’s rules and Magento’s checkout controls.

KramKit determines visibility on the server. It exposes only a link and leaves card data, payment authorization, address allocation and order placement to Magento’s native flows.
