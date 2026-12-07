# PAYONE COMMERCE PLATFORM FOR YOUR MAGENTO 2 SHOP
The PAYONE Commerce Platform extension connects your Magento 2 shop to the [PAYONE Commerce Platform](https://www.payone.com) API. Payments are created as commerce cases including the shopping cart, and all follow-up operations such as capture, refund and cancellation are handled directly from the Magento Admin Panel.

## Requirements
*	Magento 2.4.7 or higher
*	PHP 8.3, 8.4 or 8.5
*	A PAYONE Commerce Platform merchant account with API key and API secret
*	Magento cron (`bin/magento cron:run`) running every minute – it starts the message queue consumer that processes the webhooks

## Installation
The installation consists of four steps. **Steps 2 and 4 are required** – without the Magento cron and the webhook in the PAYONE Commerce Portal, payments are not completed in Magento.

### 1. Install the extension
The extension is installed with Composer. Go to the installation directory of Magento 2 and run:

```
composer require <packagist-package-name>
php bin/magento setup:upgrade
php bin/magento setup:di:compile
php bin/magento setup:static-content:deploy   # production mode only
php bin/magento cache:flush
```

**Update:** `composer update <packagist-package-name>`, then the same commands as above and `php bin/magento queue:consumers:restart` (see [Webhook processing](#webhook-processing-message-queue)).

### 2. Set up the Magento cron (required)
The extension needs the Magento cron running every minute. If it is not set up yet, install it as the user that owns the Magento files:

```
php bin/magento cron:install
```

Check it with `crontab -l` (see also [Configure and run cron](https://experienceleague.adobe.com/en/docs/commerce-operations/configuration-guide/cli/configure-cron-jobs) in the Adobe Commerce documentation). The cron starts the message queue consumer that processes the webhooks of PAYONE, retries failed webhooks, checks open Pay in Store orders and cleans up the logs. **Without the cron, orders paid by credit card, PayPal, PayPal Express, Wero, Google Pay or Apple Pay stay in *Pending Payment* and no invoices are created for automatic captures.**

### 3. Enter the API credentials
Create an API key and API secret in the PAYONE Commerce Portal under *Configuration → API Authentication*. Enter them together with your Merchant ID in Magento under *Stores → Configuration → Payone Commerce Platform → General* and choose the API environment (test or live). Then activate the payment methods (see [Configuration](#configuration)).

### 4. Register the webhook in the PAYONE Commerce Portal (required)
PAYONE reports the result of payments (e.g. after a 3-D Secure or PayPal redirect) and captures to the shop via webhooks. The webhook URL must be registered in the PAYONE Commerce Portal – separately for the test and the live environment:

1. Log in to the PAYONE Commerce Portal – live: https://portal.commerce.payone.com/, test: https://portal.preprod.commerce.payone.com/ – and open *Configuration → Webhooks*.
2. Click *Add new webhook*.
3. Enter the webhook URL of your shop in the *URL* field: the base URL of the shop followed by `payone_cp/webhook`, e.g. `https://www.example.com/payone_cp/webhook` (if your shop URL contains `/pub/`, the webhook URL does as well).
4. Select **all** event types: *Payments*, *Refund*, *Payout*, *Checkout*, *Commerce Case*, *Payment Execution* and *Payment Information*.
5. Click *Submit*.

One webhook URL per Magento installation is enough, also with several websites or store views. Webhooks are only accepted with a valid signature and from PAYONE's IP addresses (see [Configuration](#configuration)).

## Payment methods
*	Credit card (Visa, Mastercard, American Express, …) via PAYONE Hosted Tokenization
*	SEPA Direct Debit
*	PayPal
*	PayPal Express – button in the cart and the minicart, the customer chooses the address at PayPal (see [Configuration](#configuration))
*	Google Pay
*	Apple Pay
*	Wero (Germany and Belgium, direct sale)
*	PAYONE Secured Invoice and PAYONE Secured Direct Debit (Buy Now Pay Later, Germany and Austria, EUR) – must be activated for your PAYONE merchant account
*	Pay in Store – payment when the customer picks up the order in a store (only with Magento In-Store Pickup, see [Pay in Store setup](#pay-in-store-setup))

## Important functions for Magento 2
*	Seamless integration of Magento's OnePage Checkout
*	Central configuration on the Magento Admin Panel, configurable per website and store view
*	Authorization with later capture or automatic capture (sale), configurable per payment method
*	Partial and multiple captures for partial deliveries – capture partial amounts from Magento (invoice with the delivered items). A capture made in the PAYONE portal is recorded in Magento as an invoice over the full order total.
*	Full and partial refunds via credit memos
*	Void and cancellation of open authorizations directly from the order
*	Shopping cart transmission with line items, shipping costs and discounts
*	Card data is entered in PAYONE's hosted tokenization fields and never touches the shop
*	Status updates via webhooks, secured by HMAC signature check and an optional IP whitelist, processed asynchronously via the Magento message queue
*	Protocol of all API calls and webhooks in the Admin Panel, with sensitive data such as IBAN and tokens masked

## Operation alongside the PAYONE module for Magento 2
This module can be installed in the same shop as the previous PAYONE module (`payone-gmbh/magento-2`, module `Payone_Core`) with version 3.18.0 or higher. Older versions of that module change the order status of the PAYONE Commerce Platform payment methods when an order is placed, so orders paid with a redirect payment method (credit card, PayPal, PayPal Express, Wero, Google Pay, Apple Pay) are not completed.

If the address check or credit rating of the previous module is active, it filters all payment methods of the checkout by the customer's score, including the PAYONE Commerce Platform payment methods. For a yellow or red score, only the payment methods selected in that module's settings *PROTECT → Credit rating → Allowed Payment-Methods for Result "YELLOW"* / *"RED"* are offered – add the PAYONE Commerce Platform payment methods there if they should remain available.

## Configuration
*	**General settings:** *Stores → Configuration → Payone Commerce Platform → General* (or *PAYONE → Configuration → General* in the admin menu). Enter your Merchant ID, API Key and API Secret and choose the API environment (test or live).
*	**Payment methods:** *Stores → Configuration → Payone Commerce Platform → Payment* – activate and configure each payment method.
*	**PAYONE Secured Invoice / Secured Direct Debit:** only offered for billing addresses in Germany and Austria and orders in EUR; billing and shipping address must be identical (otherwise the checkout shows a hint and the order cannot be placed). The customer enters the date of birth (and the phone number if the address has none) in the checkout, for Secured Direct Debit also account holder and IBAN; a device fingerprint script of PAYONE's risk partner Payla (`d.payla.io`) is loaded when the method is selected. Secured Direct Debit is not available for companies (billing address with company). For Secured Invoice, the bank account, due date and payment reference for the customer's transfer are returned by PAYONE when the payment is captured and are shown in the payment information of the order, in the invoice email and on the invoice PDF.
*	**Apple Pay:** requires your own Apple Developer account (see the [PAYONE Apple Pay setup guide](https://docs.commerce.payone.com/docs/payment-methods/apple-pay/apple-setup)):
	1. Create a Merchant ID and an Apple Pay Merchant Identity Certificate in the Apple Developer account. Enter the Merchant ID and upload the certificate file (e.g. `merchant_id.cer`, DER or PEM) and its private key file (PEM, with password if encrypted) in the Apple Pay settings – the shop uses them for the merchant validation of the Apple Pay session. The files are stored encrypted in the configuration.
	2. Register the domain of the shop for the Merchant ID. Apple's domain association file must be reachable at `https://<your-shop-domain>/.well-known/apple-developer-merchantid-domain-association.txt` (place it in the web server's document root).
	3. Create the Apple Pay Payment Processing Certificate with the certificate signing request you receive from PAYONE customer service – PAYONE decrypts the payment data with it.

	Apple Pay is offered in Safari and, through Apple's Apple Pay JS SDK, also in other browsers (payment via QR code with an iPhone). The customer confirms the payment in the Apple Pay sheet, then the order is placed with the addresses of the checkout; a 3-D Secure redirect may follow.
*	**PayPal buttons (JavaScript SDK):** with *Use PayPal buttons (JavaScript SDK)* in the PayPal settings, the checkout shows the PayPal buttons instead of *Place Order* and PayPal opens in a popup. Enter the *PayPal client ID* (provided by PAYONE, different for test and live) and your *PayPal merchant ID*; without them the customer is redirected as before. *Offer "Pay Later"* switches the "Pay Later" button of PayPal on or off – this is only possible with the JavaScript SDK.
	A click on a PayPal button places the order; PAYONE returns the PayPal order id for the popup (`javaScriptSdkFlow`). After the popup the order is completed (`POST …/complete-order` with `CONFIRM_ORDER_STATUS`) and the payment status is checked like after a redirect: paid → success page, cancelled → back to the checkout with the restored cart. If the PayPal script cannot be loaded, the checkout falls back to the redirect. PayPal Express (below) always uses the redirect.
*	**PayPal Express:** activate *PayPal Express* in the payment settings and choose where the button is shown (*Show button in the cart* below *Proceed to Checkout*, *Show button in the minicart*). PayPal Express is not listed as payment method in the checkout – the normal *PayPal* method is used there.
	1. The customer clicks the button: the shop creates a payment intent at PAYONE (`POST /payment-intents` with `addressSelectionAtPayPal`) and redirects to PayPal.
	2. The customer logs in at PayPal, chooses the shipping address and approves the payment. Back in the shop (`payone_cp/express/returned`), email, billing and shipping address of the PayPal account are taken into the cart (`GET /payment-intents/{id}`). Guests do not need a customer account.
	3. On the review page (`payone_cp/express/review`) the customer chooses the shipping method, accepts the terms and conditions (if configured) and places the order. If the order total changed since PayPal (e.g. shipping costs), the payment intent is updated first (`PATCH /payment-intents/{id}`).
	4. The order is placed like a PayPal order with the payment id of the payment intent and completed by the webhook; capture, refund and cancellation work as for PayPal.

	PayPal does not return a phone number, so the addresses of PayPal Express orders have none. The button is not shown on the product page and not for orders to multiple addresses.
*	**Webhooks:** Register the webhook URL `https://<your-shop-domain>/payone_cp/webhook` in the PAYONE Commerce Portal (see [Installation](#4-register-the-webhook-in-the-payone-commerce-portal-required)).
	Webhooks are only accepted with a valid signature of your API key. Additionally, only the IP addresses PAYONE sends webhooks from are accepted (setting *General → IP addresses → Valid PAYONE IPs*, prefilled with PAYONE's addresses). We recommend keeping this list active; an empty list disables the check.
*	**Shop behind a proxy or load balancer:** enter the IP addresses of your own proxies / load balancers (e.g. Varnish, SSL terminator, CDN) in *General → IP addresses → Trusted proxies*. For requests from these addresses the client IP is taken from the `X-Forwarded-For` header – otherwise the IP of the connection is used. This IP is checked against *Valid PAYONE IPs* and sent to PAYONE with the payment (*Transmit IP address*, always for Secured Invoice / Secured Direct Debit). Without this setting every webhook is rejected with the IP of the proxy, and PAYONE gets the proxy's IP instead of the customer's (which weakens the risk check of Secured Invoice / Secured Direct Debit). If a webhook from a PAYONE IP arrives through a proxy that is not configured, the extension writes a hint with the proxy's IP to the log (`var/log/system.log`) – only enter it if it really is your own proxy.
*	**Pay in Store:** see [Pay in Store setup](#pay-in-store-setup).
*	**Webhook processing:** see the next section.
*	**Logs:** API calls and received webhooks can be found under *PAYONE → Logs → Api* and *PAYONE → Logs → Webhook*. They contain customer data and are deleted by the cron job `payone_cp_clean_logs` after the number of days set in *General → Logs* (default 180, minimum 30, 0 = keep forever).

## Pay in Store setup
With Pay in Store the customer orders online, picks up the order in a store and pays there at the till. PAYONE handles no online payment: when the order is placed, the extension creates a commerce case with a checkout (shopping cart) at PAYONE, the till books the payment on this checkout.

**Pay in Store is only offered when the customer chooses Magento's In-Store Pickup in the checkout** (shipping method `instore_pickup`, tab *Pick in Store* in the shipping step). With any other shipping method, and for carts without shipping (virtual products only), the payment method is hidden – also when it is set via REST or GraphQL. There is no setting to change this. Most of the setup is therefore Magento's In-Store Pickup, which is part of Magento's Inventory Management (MSI); only step 6 is a setting of this extension.

### Before you start
In-Store Pickup changes how Magento manages the stock of the whole website, so plan it first – ideally in a staging shop:

*	Magento does not allow the *Default Source* as pickup location, and the *Default Stock* cannot get any other source. You need **an own source for every store** (pickup location) and **an own stock** for the website.
*	As soon as the website is assigned to the new stock, **only the quantities at the sources of this stock count** – for every product and for every shipping method. Products that only have a quantity at the *Default Source* are out of stock in the shop from then on.
*	If orders are also shipped from a warehouse, create a source for the warehouse as well, add it to the same stock and move the quantities of the *Default Source* there (step 4).
*	The *Pick in Store* tab is part of Magento's standard checkout (Luma). Third-party checkouts (e.g. Hyvä Checkout, one-step checkouts) only show it if they support Magento's In-Store Pickup – check with their vendor.

### Step 1: Check the inventory modules
In-Store Pickup consists of the modules `Magento_InventoryInStorePickup*`. They are part of Magento 2.4 and enabled by default, but are missing if MSI was removed (e.g. with a `replace` section in `composer.json`) or disabled. Check in the Magento root:

```
php bin/magento module:status | grep InventoryInStorePickup
```

All listed modules must be in the list of enabled modules.

### Step 2: Create a source per store (pickup location)
Repeat this step for every store where customers pick up their orders.

1.	Open *Stores → Inventory → Sources* and click *Add New Source*.
2.	Section **General**:
	*	*Name*: internal name, e.g. "Store Berlin".
	*	*Code*: e.g. `store_berlin` (no spaces; it cannot be changed after saving).
	*	*Is Enabled*: leave it at *Yes*.
	*	*Latitude* and *Longitude*: coordinates of the store, e.g. `52.5200` and `13.4050` (optional).
	*	*Use as Pickup Location*: switch it to *Yes*. The note "The Default Source can not be used for In-Store Pickup Delivery." below the switch is always shown and only concerns the *Default Source*.
3.	Section **Contact Info** (opens with a warning sign as soon as *Use as Pickup Location* is *Yes*): enter the *Phone* of the store – required for pickup locations, Magento uses the address and phone number of the pickup location as shipping address of the order.
4.	Section **Address Data**: *Country*, *State/Province* (if the country requires it), *City*, *Street*, *Postcode* – all required for pickup locations and shown to the customer in the checkout.
5.	Click the section **Pickup Location** at the bottom to open it: *Frontend Name* = name of the store shown in the checkout, optionally *Frontend Description* (e.g. opening hours).
6.	Click *Save & Continue* (the arrow next to it offers *Save & Close* and *Save & New*). Magento shows "The Source has been saved."

Check: *Stores → Inventory → Sources* lists the source with *Is Enabled* = Enabled and *Pickup Location* = Active.

If saving shows "The Default Source can not be used for In-Store Pickup Delivery.", you edited the *Default Source* instead of creating a new source.

### Step 3: Create a stock for the website
1.	Open *Stores → Inventory → Stocks* and click *Add New Stock*.
2.	Section **General**: *Name*, e.g. "Main Stock".
3.	Section **Sales Channels**: in the list *Websites* click the website(s) with Pay in Store (Ctrl+Click to select several). A website can only belong to one stock – it is removed from the *Default Stock* when you save.
4.	Section **Sources**: click *Assign Sources*. In the panel tick the pickup locations from step 2 and, if orders are also shipped, the warehouse source. **Do not tick the *Default Source*** – the panel lists it, but saving then fails. Click *Done*. The sources are listed under *Assigned Sources*; their order (drag and drop) is the priority for shipping.
5.	Click *Save & Continue*. Magento shows "The Stock has been saved."

Check: *Stores → Inventory → Stocks* shows the new stock with the website under *Sales Channels* and the sources under *Assigned Sources*; the *Default Stock* no longer lists the website.

### Step 4: Assign the products to the sources
Every product the customer can pick up needs a quantity greater than 0 with status *In Stock* at the pickup location. The checkout only offers pickup locations where **all** products of the cart are assigned. Since step 2 there is more than one source, so the product page shows the section *Sources* instead of the single *Quantity* field.

**Single product:**
1.	Open the product in *Catalog → Products* (*Edit*) and scroll to the section *Sources*. It lists the sources the product is already assigned to, e.g. the *Default Source*.
2.	Click *Assign Sources*, tick the pickup location in the panel (it only lists sources the product is not assigned to yet) and click *Done*.
3.	The pickup location appears in the list with *Qty* 0: enter the quantity in *Qty* and leave *Source Item Status* at *In Stock*.
4.	Click *Save*.

**Many products** (*Catalog → Products*, tick the products in the grid, then the *Actions* dropdown above the grid):
*	*Transfer Inventory To Source* – confirm with *OK*, then on the page *Bulk Inventory Transfer* choose *Transfer from the origin source* (e.g. *Default Source*) and *to the destination source* (e.g. the warehouse or the pickup location) and click *Transfer Inventory*. This moves the **whole** quantity of the products to the destination source and sets it to 0 at the origin source. Tick *Unassign the origin source from selected products after transfer* to remove the origin source from the products as well.
*	*Assign Inventory Source* – confirm with *OK*, then on the page *Bulk source assignment* tick the sources and click *Assign sources*. The products are added to the sources **with quantity 0** – enter the quantities afterwards (single product above), otherwise they cannot be picked up.

Bundle products with shipment type *Ship Together*: all selections of the bundle must be assigned to the same sources, otherwise Magento refuses the assignment.

Check: the product grid in *Catalog → Products* shows the columns *Quantity per Source* (quantity at each source) and *Salable Quantity* (per stock) – the products need a quantity at the pickup location and a salable quantity in the new stock.

### Step 5: Enable the In-Store Pickup shipping method
1.	Open *Stores → Configuration → Sales → Delivery Methods* and the group *In-Store Delivery*.
2.	*Scope* (top left) is *Default Config*: untick *Use system value* next to *Enabled*, choose *Yes*.
3.	Optionally (untick *Use system value* first): *Method Name*, *Title* (shown in the checkout) and *Price* (default 0).
4.	Click *Save Config*.
5.	Check the website: switch *Scope* to the website (e.g. *Main Website*, confirm with *OK*). *Enabled* must show *Yes* with *Use Default* ticked; if it shows *No*, untick *Use Default*, choose *Yes* and click *Save Config*.

### Step 6: Enable Pay in Store
1.	Open *Stores → Configuration → Payone Commerce Platform → Payment* and the group *Pay in Store*.
2.	*Enabled* = *Yes*, *Title* as shown in the checkout (default "PAYONE Pay in Store").
3.	*Cancel Unpaid Orders After (Days)* – orders that were not paid in the store are cancelled after this number of days, counted from the order date (0 or empty = never).
4.	Optionally *Minimum Order Total*, *Maximum Order Total* and *Sort Order*.
5.	Click *Save Config*. All fields can also be set per website or store view (*Scope*).

The general settings (Merchant ID, API Key, API Secret, see [Installation](#3-enter-the-api-credentials)) are required as well. If the previous PAYONE module runs in the same shop, see [Operation alongside the PAYONE module](#operation-alongside-the-payone-module-for-magento-2) – its credit rating can hide Pay in Store.

### Step 7: Reindex, clear the cache, check the cron
In the Magento root:

```
php bin/magento indexer:reindex inventory
php bin/magento cache:flush
```

In production mode also run `php bin/magento setup:static-content:deploy` if the inventory modules were enabled just now. The Magento cron must be running (see [Installation](#2-set-up-the-magento-cron-required)): the cron job `payone_cp_payinstore_status` checks the open Pay in Store orders every 15 minutes.

### Step 8: Test the checkout
1.	In the shop put a product into the cart that has a quantity at the pickup location (step 4) and go to the checkout.
2.	The shipping step shows the tabs *Shipping* and *Pick in Store*: click *Pick in Store*.
3.	As a guest enter the email address. Click *Select Store*, then *Ship Here* next to the pickup location in the list. The pickup location is shown under *Store* (*Select Other* changes it). Click *Next*.
4.	The payment step offers Pay in Store. Enter the billing address there (with In-Store Pickup the checkout asks for it in the payment step) and place the order.
5.	In the admin the order is *Pending*, and the API log (*PAYONE → Logs → Api*) shows the request `CreateCommerceCase`.

### Troubleshooting
| Problem | Cause and solution |
|---|---|
| No *Pick in Store* tab in the checkout | Magento found no pickup location for the cart – there is no error message for this. Check: the modules (step 1); *In-Store Delivery* enabled, also in the website scope (step 5); the website assigned to the new stock and not to the *Default Stock* (step 3); the pickup location enabled, *Use as Pickup Location* = Yes and part of the stock (steps 2 and 3); **every** product of the cart assigned to it (step 4). Then reindex (step 7). For third-party checkouts see [Before you start](#before-you-start). |
| Tab visible, but no pickup location to choose | The products of the cart are not all assigned to the same pickup location (step 4). |
| *Next* after choosing the pickup location shows an error, e.g. "Phone Number is a required value" | The data of the source is incomplete – add the phone number and the complete address (step 2). The message is shown at the top of the checkout page. |
| Pick in Store works, but Pay in Store is missing in the payment step | Pay in Store is not enabled in the store view scope, the cart is outside *Minimum/Maximum Order Total*, or the credit rating of the previous PAYONE module hides it (step 6). |
| Products are out of stock after switching to the new stock | They have no quantity at the sources of the new stock (step 4). |
| Products become out of stock again after orders, although they have a quantity | Seen with Magento 2.4.9 for products that are linked as *Related Products*, *Up-Sells* or *Cross-Sells* to an ordered product: Magento's partial reindex removes them from the inventory index of the stock. A full reindex (`php bin/magento indexer:reindex inventory`) makes them salable again until the next order of the linked product. |
| Placing the order fails | Check the API log (*PAYONE → Logs → Api*) for the request `CreateCommerceCase` and its answer (API credentials, live/test environment). |

### Order processing
*	The order stays *Pending* after it was placed.
*	As soon as a payment was booked at the till – fully or partially – the cron creates the invoice over the order total and sends the invoice email. The extension does not create shipments, so the order stays *Processing* until the shipment is created in Magento.
*	If the checkout was cancelled in the store, the cron cancels the order.
*	If the order is cancelled in Magento (manually or after the configured days), the checkout at PAYONE is deleted. This only works as long as nothing was paid; otherwise PAYONE rejects it and the order is not cancelled.
*	Partial pickups, items removed at the till and refunds in the store are not transferred to Magento. Refunds are recorded in Magento with an offline credit memo.

## Webhook processing (message queue)
Incoming webhooks are only checked, stored and confirmed to PAYONE right away. The actual processing (authorizing or cancelling the order, creating the invoice and sending the invoice email) is done by the message queue consumer `payone_cp.webhook.process`. This way PAYONE always gets a fast answer and does not resend webhooks because of slow processing.

*	**Default setup:** Nothing to do as long as the Magento cron is running. The cron job `consumers_runner` starts the consumer automatically. With the default setting `queue/consumers_wait_for_messages = 1` the consumer then keeps running in the background and processes new webhooks within seconds.
*	**Restricted consumers:** If the cron consumer runner is disabled (`cron_consumers_runner/cron_run = false` in `app/etc/env.php`) or limited to a list of consumers (`cron_consumers_runner/consumers`), add `payone_cp.webhook.process` to that list or run the consumer yourself, e.g. with supervisor or systemd:
	`php bin/magento queue:consumers:start payone_cp.webhook.process`
	Otherwise the webhooks are stored but not processed, and orders stay in *Pending Payment*.
*	**After a module update:** A running consumer keeps the old code until it is restarted: `php bin/magento queue:consumers:restart`
*	**Failed processing:** The webhook stays marked as unprocessed in the webhook log and is put back into the queue by the cron job `payone_cp_webhook_retry` every 5 minutes, up to 5 attempts. Errors are written to `var/log/system.log` ("PAYONE CP webhook processing failed").
*	The message queue uses the database (MySQL) by default; RabbitMQ is used automatically if it is configured as the default queue connection.

## More information
*	For the PAYONE Commerce Platform documentation see: https://docs.payone.com

## Contact
PAYONE GmbH<br>
Lyoner Straße 15<br>
60528 Frankfurt am Main, Germany<br>
Phone +49 431 25968-400<br>
tech.support@payone.com<br>

## License
This extension is released under the MIT License, see [LICENSE](LICENSE).

## About PAYONE
PAYONE GmbH is headquartered in Frankfurt am Main and is one of the leading omnichannel payment providers in Europe. In addition to providing customer support to numerous Sparkasse banks, the full-service payment service provider also provides cashless payment transactions services to more than 255,000 customers from various branches – whether that be in stationary retail or when completing e-commerce and mobile payment transactions.
