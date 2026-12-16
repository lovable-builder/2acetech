# 2ACE Seller Hub (several sellers in one shop)

Connects the shop to 2ACE fulfilment through the Bridge API (contract: `docs/bridge/contract.md`).
Any number of sellers can be connected. Each seller is one 2ACE customer with its own one-time pairing code and its own key. Every product and every part of an order carries the seller it belongs to, so stock, publishing, orders, cancelling and tracking always use that seller's key. An order with products of two sellers becomes two warehouse orders; the shop order is completed when both have shipped.

- Version 0.7.0 replaces the single connection of 0.6 by a list. Updating keeps the old seller connected (it becomes the first seller, with its products and open orders); nothing has to be paired again.
- Version 0.9.0 uses the AIN (2ACE Item Number, `2A-` and 6 digits, the code on the label of every unit) to name each product (bridge contract v1.5). It is kept in product meta `_ace_ain`, products are found by it, and every order, price, refund and return line sent to 2ACE names the product by its AIN. The WooCommerce SKU stays the seller's own SKU: the AIN is never written there, and an AIN already there is replaced by the seller SKU (or removed). The AIN shows on the product edit screen, on order lines in wp-admin and on returns. An hourly job links older products to their AIN and follows a SKU the seller changed in 2ACE.
- Version 0.8.3 sends, once, the sale prices of orders that went to 2ACE before 0.8.0 (`POST /v1/orders/{ref}/prices`), so earlier sales show their amount. 2ACE fills only lines without a price and never changes one.
- Version 0.8.2 brings the 5-minute job back by itself after an update (it used to wait until someone opened wp-admin).
- Version 0.8.1 sends, once, the refunds made before 0.8.0 (orders of the last 120 days that went to 2ACE), so earlier refunds also reach the seller statements. 2ACE skips a refund it already has, so nothing counts twice.
- Version 0.8.0 sends what the buyer paid for each line (net, VAT, gross in PLN, discounts included) and reports shop refunds to 2ACE (`POST /v1/refunds`, one per seller, `RF-{refund id}`), so each seller's statement in 2ACE shows sales and refunds. Reporting only: no money moves through 2ACE. A refund without products chosen counts only when it refunds the whole order; otherwise the order gets a note. Unreachable 2ACE: retried every 5 minutes for 24 hours.
- Version 0.7.4 parses HTML-formatted withdrawal declarations cleanly without mixing field labels, passes `address_2` as `line2`, refreshes buyer details on validation retries, and accepts already-received return statuses.
- Version 0.7.3 uses the delivery phone for return validation, refreshes a saved return payload after a definite 2ACE address rejection, and exposes the API's actual failure reason on retry.
- Version 0.7.2 prevents stock-only listing notifications, refuses order retries outside WooCommerce `processing`, and adds explicit shop-admin acceptance of withdrawal declarations with exact return lines and retry-safe per-seller submission.
- A SKU already used by another seller's product in the shop is refused when publishing, so two sellers never share one shop product.
- Disconnecting a seller leaves its products in the shop with stock 0 (they cannot be bought). Ask 2ACE to revoke the connection as well.
- Test: `npx wp-playground-cli run-blueprint --blueprint=./playground/blueprint.hub-multi-test.json --mount-before-install=./wp-content/plugins/2ace-seller-hub:/wordpress/wp-content/plugins/2ace-seller-hub --mount=./playground:/playground` writes `playground/_hub-multi-result.json`.
- Regression test: `npx wp-playground-cli run-blueprint --blueprint=./playground/blueprint.hub-safety-test.json --mount-before-install=./wp-content/plugins/2ace-seller-hub:/wordpress/wp-content/plugins/2ace-seller-hub --mount=./playground:/playground` writes `playground/_hub-v12-regression-result.json` and refuses to overwrite an existing result.

- Menu: WooCommerce > 2ACE Fulfilment (users who can `manage_woocommerce`).
- The private key is stored encrypted (libsodium). Optional: `define( 'ACE_HUB_SECRET', '<64 hex chars>' );` in wp-config.php to use your own encryption key.
- Install: zip the folder `2ace-seller-hub`, Plugins > Add New > Upload. Back up the site first.
- Remove: deactivate and delete the plugin; run "Rozłącz" first, and ask 2ACE to revoke the connection.
