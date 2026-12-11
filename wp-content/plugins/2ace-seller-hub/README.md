# 2ACE Seller Hub (pairing + read-only products and stock)

Connects the shop to 2ACE fulfilment through the Bridge API (contract: `docs/bridge/contract.md`).
This version only pairs the shop with a one-time code and shows the connection status. It does not read or change products, orders or anything on the storefront.

- Menu: WooCommerce > 2ACE Fulfilment (users who can `manage_woocommerce`).
- The private key is stored encrypted (libsodium). Optional: `define( 'ACE_HUB_SECRET', '<64 hex chars>' );` in wp-config.php to use your own encryption key.
- Install: zip the folder `2ace-seller-hub`, Plugins > Add New > Upload. Back up the site first.
- Remove: deactivate and delete the plugin; run "Rozłącz" first, and ask 2ACE to revoke the connection.
