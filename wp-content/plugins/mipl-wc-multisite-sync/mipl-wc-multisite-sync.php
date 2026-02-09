<?php
/**
* Plugin Name:       MIPL Multistore Sync - for WooCommerce
* Plugin URI:        https://wordpress.org/plugins/mipl-wc-multisite-sync
* Description:       Synchronize Products, Stock, Orders, Customers, and Coupons across Multiple WooCommerce Stores.
* Version:           1.4.0
* Requires at least: 5.1
* Requires PHP:      7.4
* Requires Plugins:  woocommerce
* Text Domain:       mipl-wc-multisite-sync
* Author:            Mulika Team
* Author URI:        https://www.mulikainfotech.com/
* License:           GPL v2 or later
* License URI:       https://www.gnu.org/licenses/gpl-2.0.html
*/


/*
  'MIPL Multistore Sync for WooCommerce' is free software: you can redistribute it and/or modify
  it under the terms of the GNU General Public License as published by
  the Free Software Foundation, either version 2 of the License, or
  any later version.

  'MIPL Multistore Sync for WooCommerce' is distributed in the hope that it will be useful,
  but WITHOUT ANY WARRANTY; without even the implied warranty of
  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
  GNU General Public License for more details.

  You should have received a copy of the GNU General Public License
  along with 'MIPL Multistore Sync for WooCommerce'. If not, see https://www.gnu.org/licenses/gpl-2.0.html.
 */

if (!defined('ABSPATH'))
    exit; // Exit if accessed directly


// URL CONSTANT
define('MIPL_WC_SYNC_URL', plugin_dir_url(__FILE__));
define('MIPL_WC_SYNC_DIR', plugin_dir_path(__FILE__));
define('MIPL_WC_SYNC_FILE', (__FILE__));
define('MIPL_WC_SYNC_UNIQUE_NAME', 'mipl-wc-multisite-sync');

// Include Core Class
include_once MIPL_WC_SYNC_DIR . 'include/class-mipl-wc-sync-core.php';
$mipl_wc_sync_core_obj = new MIPL_WC_Sync\MIPL_WC_Sync_Core();

// Check woocommerce exists
add_action('plugins_loaded', array($mipl_wc_sync_core_obj, 'mipl_wc_sync_check_woocommerce'));

// Save time and modified webhook
register_activation_hook(MIPL_WC_SYNC_FILE, array($mipl_wc_sync_core_obj, 'mipl_wc_sync_activation'));

// Maigrate setting
add_action('upgrader_process_complete', 'mipl_wc_sync_migrate_settings', 10, 2);

// add_action('upgrader_process_complete', array($mipl_wc_sync_core_obj, 'my_plugin_update_hook'));


function mipl_wc_sync_migrate_settings($upgrader_object, $options) {
    
    if ($options['action'] === 'update' && $options['type'] === 'plugin') {

        if (!empty($options['plugins'])) {
            foreach ($options['plugins'] as $plugin) {

                if (strpos($plugin, 'mipl-wc-multisite-sync/mipl-wc-multisite-sync.php') !== false) {
                    
                    // Delete mainsite webhook
                    global $wpdb;
                  
                    $webhook_results = $wpdb->get_results($wpdb->prepare(
                        "SELECT `webhook_id` FROM {$wpdb->prefix}wc_webhooks WHERE name LIKE %s", 
                        '%mipl_wc_sync-%'
                    ));

                    if(!empty($webhook_results)){
                        foreach($webhook_results as $webhook_data){
                            $webhook_id = $webhook_data->webhook_id;
                            $webhook = new \WC_Webhook($webhook_id);
                            $webhook->delete();
                        }
                    }
                    
                    // Migrate setting
                    $migrate_setting = get_option("_mipl_wc_sync_migrate_setting");

                    $plugin_data = get_file_data(__FILE__, array('Version' => 'Version'), false);
                    $plugin_version = $plugin_data['Version'];
        
                    if($migrate_setting != '1' && version_compare($plugin_version, '1.1.8', '<=')){
                        
                        $saved_settings = get_option('_mipl_wc_sync_settings');
    
                        $sync_items = array();
                        if(!empty($saved_settings)){
                            $saved_settings = json_decode($saved_settings, true);
                        }else{
                            $saved_settings = array();
                        }
                
                        if(empty($saved_settings)){
                            return false;
                        }
                
                        if(isset($saved_settings['sync_items'])){
                            $sync_items = $saved_settings['sync_items'];
                        }
                
                        // Removed
                        // "delete-category"=>"",
                        // "sync-on-create-product"=>'',
                
                        $product_sync_item = [
                            "product-image"=>"images",
                            "product-attribute"=>"attributes",
                            "product-categories"=>"categories",
                            "product-variations"=>"variations",
                            "product-stock"=>"stock",
                            "product-upsells"=>"upsells",
                            "product-crosssells"=>"crosssells",
                        ];
                        
                        $product_updated_array= [];
                        foreach($product_sync_item as $sync_key=>$sync_value){
                            if(!in_array($sync_key,$sync_items)){
                                $product_updated_array[] = $sync_value;
                            }
                        }
                        
                        $product_sync_array = [
                            "product_sync_details"=>'all',
                            "product_sync_include_details" => [],
                            "product_sync_exclude_details" => $product_updated_array,
                        ];
                
                        $remaining_sync_array = [
                
                            "product_sync_main_to_sub"=>"product_sync_main_to_sub",
                            "product-sub-to-main"=>"product_sync_sub_to_main",
                            "sync-on-create-category"=>"product_sync_create_categories",
                            "product_categories_main_to_sub"=>"product_categories_main_to_sub",
                            "product_attributes_main_to_sub"=>"product_attributes_main_to_sub",
                
                            "product-reviews-main-to-sub"=>"product_reviews_main_to_sub",
                            "product-reviews-sub-to-main"=>"product_reviews_sub_to_main",
                
                            "order-subsite-to-mainsite"=>"order_subsite_to_mainsite",
                            "product-stock-sync-during-order"=>"order_product_stock_sync_during_order",
                            "trash-order"=>"order_trash",
                            "coupon-main-to-subsite"=>"coupon_main_to_subsite",
                            "trash-coupon" => "coupon_trash",
                            "coupon-restore" => "coupon_restore",
                            "customer-subsite-to-main" => "customer_subsite_to_main",
                            "update-existing-customer" => "customer_update_existing_customer",
                            "delete-customer" => "customer_delete"
                        ];
                
                        $sync_updated_array= array();
                        foreach($remaining_sync_array as $sync_key=>$sync_value){
                
                            if(in_array($sync_key,$sync_items)){
                                $sync_updated_array[$sync_value] = 1;
                            }elseif($sync_value=="product_sync_main_to_sub"){
                                $sync_updated_array[$sync_value] = 1;
                            }else{
                                $sync_updated_array[$sync_value] = 0;
                            }
                        
                        }
                
                        $all_sync_settings = array_merge($product_sync_array,$sync_updated_array);
                
                        if(isset($saved_settings['current_site_key'])){
                            unset($saved_settings['current_site_key']);
                        }
                
                        if(isset($saved_settings['current_site_secret'])){
                            unset($saved_settings['current_site_secret']);
                        }
                
                        $saved_settings['sync_items'] =$all_sync_settings;
                
                        $updated_encode_settings = wp_json_encode($saved_settings);
                        update_option('_mipl_wc_sync_settings', $updated_encode_settings);
                        update_option('_mipl_wc_sync_migrate_setting', 1);
                
                    }
                    
                }
            }
        }

    }

}
