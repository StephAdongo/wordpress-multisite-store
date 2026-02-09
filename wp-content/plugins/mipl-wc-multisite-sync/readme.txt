=== MIPL Multistore Sync - for WooCommerce. Sync Products, Stock and Orders. ===

Contributors: mulika
Donate link: 
Tags: Synchronization, Sync, Products, Orders, WooCommerce
Requires at least: 5.1
Tested up to: 6.9
Stable tag: 1.4.0
Requires PHP: 7.4
Requires Plugins: woocommerce
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html


Synchronize products, stock, orders, customers, coupons and reviews seamlessly across multiple WooCommerce stores.

== Description ==

MIPL WC Multisite Sync connect your main store to sub store, keeping products, stock, orders, customers, coupons, and reviews updated automatically.  
Install only on your main store, connect the sub site with its API details, and start syncing in minutes.  
No plugin is needed on the sub site.  
Perfect for businesses, agencies, or anyone managing two stores with less hassle.

= Demo Access =

- **Main Site:** [Demo Login](https://demo.mulika.in/mipl-wc-multisite-sync/main-site/demo-login)  
- **Sub Site:** [Demo Login](https://demo.mulika.in/mipl-wc-multisite-sync/sub-site/demo-login)  

= Features =

- **Main-to-Sub Store Sync** – Manage and sync your main store with a single connected WooCommerce sub store.  
- **Install Only on Main Store** – No need to install anything on the sub store. Keep it clean and simple.  
- **Easy Remote Connection** – Connect your sub store securely using its login/API details in just a few steps.  
- **No WordPress Multisite Required** – Works on completely separate, standalone WooCommerce stores.  
- **Sync Products with Customizable Options** – Choose exactly what to sync: stock, categories, attributes, prices, images, and more.  
- **Sync Stock Levels** – Prevent overselling by keeping inventory synchronized in real time.  
- **Sync Orders** – Automatically send orders placed on the sub store to the main store for centralized management.  
- **Sync Customers** – Combine customer data from your sub store for a unified, searchable database.  
- **Sync Coupons & Discounts** – Instantly apply coupon codes and discounts across both stores.  
- **Sync Reviews** – Keep product reviews consistent and trustworthy across your two stores.  
- **WooCommerce API Integration** – Secure, reliable synchronization using WooCommerce’s REST API.  
- **Sync Logs** – View detailed logs of synchronization activities for easy tracking and troubleshooting.  
- **Automatic & Manual Sync** – Choose real-time automation or manual syncing based on your needs.  

= Why Choose? =

- Centralized, Main-to-Sub Store management saves time and reduces complexity.  
- No need for WordPress Multisite—works with any standalone WooCommerce site.  
- Easy setup with the plugin installed only on the main store.  
- Effortlessly connect your sub site using secure login/API details.  
- Improve accuracy with real-time syncing of products, stock, orders, customers, coupons, and reviews.  
- Prevent overselling with automatic inventory updates.  
- Perfect for testing multi-store syncing before upgrading to the full version.  

This plugin is the ideal solution for businesses managing two WooCommerce stores, making store management easier, more accurate, and more efficient. Get started today and keep your stores perfectly in sync—free!

= Links =

* [Plugin Page](https://store.mulika.in/product/mipl-wc-multisite-sync/)  
* [Documentation & Support](https://store.mulika.in/product/mipl-wc-multisite-sync/)  
* [Pro Version](https://store.mulika.in/product/mipl-wc-multisite-sync-pro/)  



== Installation ==

1. Upload plugins folder to the `/wp-content/plugins/` directory.
2. Activate the plugin through the 'Plugins' menu in WordPress.
3. Take backup of your database & files.
4. Grant Access to WooCommerce stores to get API Key from "WooCommerce > Sync Settings".
5. Update the settings Synchronization.


== Frequently Asked Questions ==

= Is getting SSL error? =

Confirm SSL is enabled on both sites for secure data transfer. Without SSL, API key access will be ineffective. For testing on localhost or development environments, use self-signed SSL. Include the following code in the functions.php or main plugin file on both sites.

`
add_filter('http_request_args', 'wp_wc_allow_unsafe_url_for_testing', 0, 1);
function wp_wc_allow_unsafe_url_for_testing($args) {
	$args['sslverify'] = false;
	$args['reject_unsafe_urls'] = false;
    return $args;
}
`

Please replace 'development' with the actual value that indicates your development environment if your setup uses a different constant or configuration.

Remember to remove or adjust this code before deploying your website to a live production environment, as using self-signed or invalid SSL certificates in production can expose your site and users to security threats.


= How To Fix the "cURL Error 28: Connection Timed Out" =

Increase the HTTP request timeout,
Place this code snippet in your theme's `functions.php` file, If you need a longer timeout, you can adjust the value accordingly.

`
// Increase HTTP request timeout
function custom_http_request_timeout( $timeout ) {
	$timeout = 60; // in seconds
	return $timeout;
}
add_filter( 'http_request_timeout', 'custom_http_request_timeout' );
`

If you're still encountering errors after increasing the timeout, follow the troubleshooting steps you mentioned:
1. **Check Firewall settings in Security Plugin**: Ensure that your security plugin is not blocking outgoing requests.
2. **Check site SSL Certificate**: Verify that your SSL certificate is valid and properly configured.
3. **Check the cURL version**: Make sure cURL is installed and updated to the latest version on your server.
4. **Check the PHP memory limit**: Ensure that your PHP memory limit is sufficient for the operations you're performing.



== Screenshots ==

1. Enter the sub store url & Connect.
2. Approve the connection.
3. Configure done.
4. Setting the Synchronzation of Products, Orders, Customers & Coupons.
5. Manual Synchronization.
6. Allow Unsafe url for testing.
7. Synchronization Log.
8. Product update and sync.



== Changelog ==

= 1.4.0 = 
* Optimization order sync.
* Optimization product stock sync.
* Small fixes.


= 1.3.9 = 
* Small fixes.


= 1.3.8 = 
* Added product sync settings bi-directional.
* Added automatic bi-directional product sync functionality using a cron scheduler.
* Added generate an unavailable brand while synchronizing products.
* Added SKU, Shipping Class, Title sync settings.
* Disabled webhooks using synchronization settings.
* Optimization product sync functionality.
* Fixed duplicate image/gallary issue.
* Small fixes.


= 1.3.7 = 
* Small fixes.


= 1.3.6 = 
* Added SKU Prefix/Sufix Mapping
* Small fixes.

= 1.3.5 = 
* Added product sync status filter.
* Displayed product status in the admin listing.
* Synced trashed products from subsite to mainsite.


= 1.3.4 = 
* Small fixes.


= 1.3.3 = 
* Small fixes.


= 1.3.2 = 
* Fixed Missing categories Actions/Delete select.
* Added missing Translation.
* Fixed Coupon restore.
* Fixed Customer sync on order place.
* Added cURL lib check.
* Small fixes.


= 1.3.1 = 
* Fixed SSL check issue.
* Fixed Attribute sync.
* Add unsync product.
* Small fixes.


= 1.3.0 = 
* Added Products, Coupons, Customers and Orders in Manual Sync.
* Updated Manual Sync to Main to Subsite & Subsite to Main.
* Added Brands sync.
* Added Brands in Coupon sync.
* Added Attributes Sync.
* Added Exclude option for Product sync.
* Added Orders status sync to Subsite.


= 1.2.0 = 
* Added Brands
* Updated some settings
* Fixed duplicate product sync issue.
* Fixed variable product sync.
* Security fixes


= 1.1.7 =
* Security fixes


= 1.1.6 =
* Security fixes


= 1.1.5 =
* Security fixes


= 1.1.4 =
* Small fixes

= 1.1.3 =
* Added subsite to mainsite product sync.
* Added manual API keys setup.
* Modified products sync on row and bulk action functionality.
* Fixed order currency sync.
* Added Misc setting for Connection timeout and http/non-SSL sites.
* Applied translate js script text.
* Small Fixes.


= 1.1.2 =
* Fixed Product Sync.
* Small Fixes.


= 1.1.1 =
* Fixed product images sync issue.
* Added synced product on create or update in new product editor.
* Added sync product button in new product editor.


= 1.1.0 =
* Fixed new Products sync using SKU ID.
* Small fixes.


= 1.0.9 =
* Fixed Products Sync using SKU ID.


= 1.0.8 =
* Added Products Bulk & Row action sync.
* Added manual sync for Orders, Coupons, Customers.
* Small fixes.


= 1.0.7 =
* Added Categories sync.
* Added Product Reviews sync.
* Fixed cross-sell and up-sell product setting issue.
* Small fixes.


= 1.0.6 =
* Fixed stock reduce issue on block editor checkout order.
* Fixed manually synced time.
* Small fixes.


= 1.0.5 =
* Added SSL error notice.
* Small fixes.


= 1.0.4 =
* Fixed WooCommerce activation message.
* Fixed media size issue.
* Fixed Coupon restore issue.
* Fixed Product stock update on order.
* Fixed Product images sync issue.
* Update Webhooks.
* Security fixes.


= 1.0.3 =
* Compatible with WooCommerce 8.3+
* Update Webhooks.
* Coupon exclude products.
* Security fixes.


= 1.0.2 =
* Auto delete log using cron_schedules.
* Fixed Webhooks.
* Fixed order.updated webhook called multiple times.
* Fixed cross-sells, up-sells products sync.
* Small Fixes.


= 1.0.1 =
* Security fixes.


= 1.0.0 =
* Added Synchronize Products, Stock, Orders, Customers, Coupons.
* Added Synchronize Logs.
