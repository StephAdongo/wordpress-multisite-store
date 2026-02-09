<?php

namespace MIPL_WC_Sync;

if (!class_exists('Automattic\WooCommerce\Client')) {
    require MIPL_WC_SYNC_DIR . '/vendor/autoload.php';
}

use Automattic\WooCommerce\Client;

// If empty wc api obj
class Mipl_WC_Sync_Default_Api {

    function get($args) {
        return array();
    }

    function put($args) {
        return array();
    }

    function post($args) {
        return array();
    }

    function delete($args) {
        return array();
    }
}

trait MIPL_WC_SYNC_API_Client {

    public $wc_api_clients = array();

    function __construct() {

        $this->wc_api_clients = array();
    }

    function fetch_client($site) {

        if (empty($site)) {
            return array();
        }

        $site = trim($site, '_');

        if (isset($this->wc_api_clients[$site])) {
            return $this->wc_api_clients[$site];
        }

        $this->check_api_keys_validator();

        $config_api = mipl_wc_sync_fetch_single_site_details($site);

        if (empty($config_api['url'])) {
            return new Mipl_WC_Sync_Default_Api();
        }

        if (empty($config_api['key'])) {
            return new Mipl_WC_Sync_Default_Api();
        }

        if (empty($config_api['secret'])) {
            return new Mipl_WC_Sync_Default_Api();
        }

        $config_api['url'] = trim($config_api['url'], '/') . '/';

        $prefix = $config_api['prefix'];
        $saved_request_time = mipl_wc_sync_fetch_saved_request_timeout();
        $saved_ssl_option = true;

        $saved_settings = get_option('_mipl_wc_sync_settings');
        if (!empty($saved_settings)) {
            $saved_settings = json_decode($saved_settings, true);
            if (isset($saved_settings['allow_unsafe_url']) && $saved_settings['allow_unsafe_url'] == '1') {
                $saved_ssl_option = false;
            }
        }

        $woocommerce = new Client(
            $config_api['url'],
            $config_api['key'],
            $config_api['secret'],
            [
            'wp_api' => true,
            'version' => 'wc/v3',
            'verify_ssl' => $saved_ssl_option,
            'query_string_auth' => true,
            'wp_api_prefix' => '/' . $prefix . '/',
            'timeout' => $saved_request_time,
            ]
        );

        $this->wc_api_clients[$site] = $woocommerce;
        return $this->wc_api_clients[$site];
    }

    // check api keys correct or not
    function check_api_keys_validator() {

        $saved_settings = get_option('_mipl_wc_sync_settings');

        if (!empty($saved_settings)) {
            $saved_settings = json_decode($saved_settings, true);
        }else{
            $saved_settings = array();
        }

        $subsite_json_key = "";
        if (isset($saved_settings['subsite_key'])) {
            $subsite_json_key = $saved_settings['subsite_key'];
        }

        $subsite_json_secret = "";
        if (isset($saved_settings['subsite_secret'])) {
            $subsite_json_secret = $saved_settings['subsite_secret'];
        }

        $current_csv = [
            'time' => current_time('Y-m-d h:i:s'),
            'type' => 'Api Keys',
            'id' => '',
            'reference-id' => '',
            'site-from' => '',
            'site-to' => '',
            'message' => "Current site api keys not valid, Please create again api keys!",
            'status' => "Failed",
        ];

        $client_csv = [
            'time' => current_time('Y-m-d h:i:s'),
            'type' => 'Api Keys',
            'id' => '',
            'reference-id' => '',
            'site-from' => '',
            'site-to' => '',
            'message' => "Client site api keys not valid, Please create again api keys!",
            'status' => "Failed",
        ];

        if (base64_decode($subsite_json_key, true) === false || base64_decode($subsite_json_secret, true) === false) {
            if (!empty($client_csv)) {
                mipl_wc_sync_save_log($client_csv);
            }
        }
    }
}

Class MIPL_WC_Sync_Core {

    public $common_obj;
    public $product_obj;
    public $order_obj;
    public $coupon_obj;
    public $customer_obj;

    use MIPL_WC_SYNC_API_Client;

    function __construct() {

        // Include Lib
        include_once MIPL_WC_SYNC_DIR . 'include/lib-mipl-wc-sync-common.php';
        include_once MIPL_WC_SYNC_DIR . 'include/lib-mipl-wc-sync-api.php';

        // Include Classes
        include_once MIPL_WC_SYNC_DIR . 'include/class-mipl-wc-sync-common.php';
        include_once MIPL_WC_SYNC_DIR . 'include/class-mipl-wc-sync-products.php';
        include_once MIPL_WC_SYNC_DIR . 'include/class-mipl-wc-sync-orders.php';
        include_once MIPL_WC_SYNC_DIR . 'include/class-mipl-wc-sync-coupons.php';
        include_once MIPL_WC_SYNC_DIR . 'include/class-mipl-wc-sync-customers.php';
        include_once MIPL_WC_SYNC_DIR . 'include/class-mipl-wc-sync-input-validation.php';
        include_once MIPL_WC_SYNC_DIR . 'include/mipl-wc-sync-sku-addon.php';

        // Create Object
        $this->common_obj = new MIPL_WC_Sync_Common();
        $this->product_obj = new MIPL_WC_Sync_Products();
        $this->customer_obj = new MIPL_WC_Sync_Customers();
        $this->order_obj = new MIPL_WC_Sync_Orders($this);
        $this->coupon_obj = new MIPL_WC_Sync_Coupons();
    }

    //  Chcek wooocmmerce exits or include classes
    function mipl_wc_sync_check_woocommerce() {

        if (class_exists('WooCommerce')) {

            $this->initialize();
        } else {

            add_action('admin_notices', array($this, 'mipl_wc_sync_woocommerce_warning'));
        }
    }


    // Show error message if WooCommerce not exits
    function mipl_wc_sync_woocommerce_warning() {
        ?>
        <div class="notice error is-dismissible" >
            <p><?php esc_html_e('MIPL WC Multisite Sync: Please install and activate WooCommerce plugin!',"mipl-wc-multisite-sync"); ?></p>
        </div>
        <?php
    }

    //  Save time and modified webhook
    function mipl_wc_sync_activation() {

        // Save current time
        $this->mipl_wc_sync_save_current_time();

        if (class_exists('WooCommerce')) {

            // Remove mainsite webhooks
            $this->common_obj->remove_mainsite_webhook();

            // Modified Webhooks
            $this->common_obj->mipl_wc_sync_modified_webhook();
        }
    }


    // Save current time
    function mipl_wc_sync_save_current_time() {

        update_option('_mipl_wc_sync_last_updated_order_time', '');
        update_option('_mipl_wc_sync_last_updated_coupon_time', '');
        update_option('_mipl_wc_sync_last_updated_customer_time', '');
    }

    // Calling actions,hooks
    function initialize() {

        add_action('rest_api_init', function () {

            register_rest_route('mipl-wc-sync/v1', '/webhook/', array(
                'methods' => 'GET, POST, PUT, DELETE',
                'callback' => array($this, 'update_webhook'),
                'permission_callback' => '__return_true'
            ));

            register_rest_route('mipl-wc-sync-pro/v1', '/webhook/', array(
                'methods' => 'GET, POST, PUT, DELETE',
                'callback' => array($this->common_obj, 'webhook_pro_response'),
                'permission_callback' => '__return_true'
            ));

            register_rest_route('mipl-wc-sync/v1', '/wc_auth_subsite_callback_url/', array(
                'methods' => 'GET, POST, PUT, DELETE',
                'callback' => array($this->common_obj, 'wc_auth_client_callback_url'),
                'permission_callback' => '__return_true'
            ));

            register_rest_route('mipl-wc-sync/v1', '/check_plugin/', array(
                'methods' => 'GET, POST, PUT, DELETE',
                'callback' => '__return_true',
                'permission_callback' => '__return_true'
            ));

            register_rest_route('mipl-wc-sync/v1', '/fetch-product-sync-data/', array(
                'methods' => 'GET,POST',
                'callback' => array($this->product_obj, 'fetch_product_sync_data'),
                'permission_callback' => '__return_true'
            ));

            register_rest_route('mipl-wc-sync/v1', '/manually_sync/', array(
                'methods' => 'POST',
                'callback' => array($this, 'manually_sync'),
                'permission_callback' => '__return_true'
            ));

            register_rest_route('mipl-wc-sync/v1', '/sync-status/', array(
                'methods' => 'GET,POST',
                'callback' => array($this->common_obj, 'get_sync_status'),
                'permission_callback' => '__return_true'
            ));

            register_rest_route('mipl-wc-sync/v1', '/resync_orders/', array(
                'methods' => 'POST',
                'callback' => array($this->order_obj, 'sync_missing_orders'),
                'permission_callback' => '__return_true'
            ));

        });

        // Check plugin is exits or not
        add_action('admin_init', array($this->common_obj, 'check_plugin'));
        
        // New mail code 
        add_filter('woocommerce_email_recipient_cancelled_order', array($this->common_obj, 'remove_mail'), 10, 3);
        add_filter('woocommerce_email_recipient_failed_order', array($this->common_obj, 'remove_mail'), 10, 3);
        add_filter('woocommerce_email_recipient_customer_refunded_order', array($this->common_obj, 'remove_mail'), 10, 3);
        add_filter('woocommerce_email_recipient_customer_partially_refunded_order', array($this->common_obj, 'remove_mail'), 10, 3);
        add_filter('woocommerce_email_recipient_backorder', array($this->common_obj, 'remove_mail'), 10, 3);
        add_filter('woocommerce_email_recipient_low_stock', array($this->common_obj, 'remove_mail'), 10, 3);
        add_filter('woocommerce_email_recipient_no_stock', array($this->common_obj, 'remove_mail'), 10, 3);
        add_filter('woocommerce_email_recipient_customer_on_hold_order', array($this->common_obj, 'remove_mail'), 10, 3);
        add_filter('woocommerce_email_recipient_customer_completed_order', array($this->common_obj, 'remove_mail'), 10, 3);
        add_filter('woocommerce_email_recipient_customer_invoice', array($this->common_obj, 'remove_mail'), 10, 3);
        add_filter('woocommerce_email_recipient_customer_processing_order', array($this->common_obj, 'remove_mail'), 10, 3);
        add_filter('woocommerce_email_recipient_customer_note', array($this->common_obj, 'remove_mail'), 10, 3);

        // Add corn schedule for delete auto log
        add_filter('cron_schedules', array($this, 'set_cron_schedule_func'), 0, 1);

        // For delete auto log callback function 
        add_action('mipl_wc_sync_delete_auto_logs', array($this->common_obj, 'mipl_wc_sync_auto_delete_logs'));
        if (!wp_next_scheduled('mipl_wc_sync_delete_auto_logs')) {
            wp_schedule_event(time(), 'mipl_wc_sync_cron', 'mipl_wc_sync_delete_auto_logs');
        }

        // for delete order logs before 24 hours automatically callback function
        add_action('mipl_wc_sync_delete_order_logs', array($this->common_obj, 'mipl_wc_sync_order_delete_logs'));
        if (!wp_next_scheduled('mipl_wc_sync_delete_order_logs')) {
            wp_schedule_event(time(), 'mipl_wc_sync_cron', 'mipl_wc_sync_delete_order_logs');
        }

        // After dublicate post remove '_mipl_wc_sync_' meta key
        add_action('woocommerce_product_duplicate', array($this->product_obj, 'remove_mipl_meta_key_after_dublicate_post'), 10, 2);

        // Check allow unsafe ssl url
        add_filter('http_request_args', array($this->common_obj, 'check_unsafe_ssl_url'), 99, 2);

        if (is_admin()) {
            
            // Apply product sync status filter
            add_action('pre_get_posts', array($this->product_obj, 'mipl_filter_products_by_sync_status'), 99, 2);

           // Display product sync status options 
            add_action('restrict_manage_posts', array($this->product_obj, 'mipl_add_sync_status_filter'), 99);

            // Define constant
            add_action('admin_head', array($this->common_obj, 'mipl_wc_set_constant'), 10, 1);

            // Admin notice messages
            add_action('admin_notices', array($this->common_obj, 'mipl_wc_sync_display_notices'));

            // Get Woocommerce current version
            add_action('admin_init', array($this, 'fetch_woocommerce_version'));

            // Enqueue script and style
            add_action('admin_init', array($this->common_obj, 'admin_enqueue_script'));

            // Sync notification.
            add_action('admin_init', array($this->common_obj, 'sync_notification'));

            // Add Resync Reviews button 
            add_action('admin_footer', array($this->product_obj, 'add_sync_reviews_button'));

            // Add meta box
            add_action('add_meta_boxes', array($this->common_obj, 'add_meta_box'), 99999);

            // Add sub menu page under woocommerce
            add_action('admin_menu', array($this->common_obj, 'add_sub_menu'), 99);

            // Add plugin setting link
            add_filter('plugin_action_links', array($this->common_obj, 'plugin_action_links'), 10, 2);

            // After product title display reference id and site name
            add_action('the_title', array($this->product_obj, 'change_product_title'), 99999, 2);

            // After coupon title display reference id and site name.
            add_action('the_title', array($this->coupon_obj, 'change_coupon_title'), 99, 2);

            // Add custom columns in user admin panal.
            add_filter('manage_users_columns', array($this->customer_obj, 'modify_user_table'));

            // Show users custom reference details
            add_filter('manage_users_custom_column', array($this->customer_obj, 'show_users_custom_columns_data'), 10, 3);

            // Show reference details in edit user profile
            add_action('edit_user_profile', array($this->customer_obj, 'show_users_custom_data'), 99);

            // Adding a custom sync column to admin products list
            add_filter('manage_edit-product_columns', array($this->product_obj, 'custom_product_column'), 11);

            // Adding Sync Products bluk action option
            add_filter('bulk_actions-edit-product', array($this->product_obj, 'product_bulk_sync_action'));

            // Display product custom columns content
            add_action('manage_product_posts_custom_column', array($this->product_obj, 'custom_product_list_column_content'), 10, 2);

            // Sync products using bluk action
            add_action('handle_bulk_actions-edit-product', array($this->product_obj, 'apply_product_sync_filter'), 99, 3);

            // Add custom sync button in coupon admin area page
            add_action('admin_head-edit.php', array($this->common_obj, 'add_coupon_sync_button'));

            // Adding sync product button in new product editor
            add_action('admin_footer', array($this->product_obj, 'add_sync_product_btn_in_bck'), 10, 3);

            // Resync remaining product using bluk action
            add_action('admin_init', array($this->product_obj, 'resync_remaining_products'));

            // Show notification in tab settings
            add_action('woocommerce_settings_save_general', array($this->common_obj, 'mipl_wc_sync_tax_save'));
            add_action('woocommerce_settings_save_tax', array($this->common_obj, 'mipl_wc_sync_tax_save'));
            add_action('woocommerce_settings_save_products', array($this->common_obj, 'mipl_wc_sync_enable_reviews'));

            // Show info message after product is created and updated
            add_action('woocommerce_new_product', array($this->product_obj, 'show_info_msg_after_product_updated'));
            add_action('woocommerce_update_product', array($this->product_obj, 'show_info_msg_after_product_updated'));
            
            // Store scheduled product ids
            add_action('woocommerce_update_product', array($this->product_obj, 'store_product_ids_in_scheduled'),99,2);
            
            // Disply notice scheduled product/order message
            add_action('admin_footer', array($this->product_obj, 'display_product_cron_notice_messages_m2s'));
            add_action('admin_footer', array($this->product_obj, 'display_product_cron_notice_messages_s2m'));
            add_action('admin_footer', array($this->order_obj, 'display_order_cron_notice_messages_s2m'));

            // Add extra product category coulmns
            add_filter("manage_edit-product_cat_columns", array($this->product_obj, 'add_extra_categories_columns'), 10);

            // Display extra product category coulmns content
            add_action("manage_product_cat_custom_column", array($this->product_obj, 'category_custom_column_content'), 10, 3);

            // Add custom sync row action
            add_action('product_cat_row_actions', array($this->product_obj, 'category_row_actions'), 99, 2);

            // Add custom sync category bluk action
            add_filter('bulk_actions-edit-product_cat', array($this->product_obj, 'add_sync_category_option'));

            // Sync categories using bluk action
            add_action('handle_bulk_actions-edit-product_cat', array($this->product_obj, 'apply_category_sync_filter'), 99, 3);

            // Sync category on create or update
            add_action('saved_product_cat', array($this->product_obj, 'sync_category_on_create_or_update'), 10, 3);

            // Delete category
            add_action('pre_delete_term', array($this->product_obj, 'delete_category'), 10, 2);

            // Trash or product to subsite
            add_action('before_delete_post', array($this->product_obj, 'permently_delete_product'), 10, 2);
            add_action('trashed_post', array($this->product_obj, 'trash_product'), 10, 2);

            // Change button text
           add_action('admin_footer', array($this->common_obj, 'change_button_text'), 9999);

            // delete reviews
            add_action('trashed_comment', array($this->product_obj, 'delete_reviews'), 10, 2);
            add_action('spammed_comment', array($this->product_obj, 'spam_reviews'), 10, 2);

            // Sync Brands mainsite to subsite
            add_action('saved_term', array($this->product_obj,'create_or_update_brand'), 9999, 5);

            // Disable order editing if order found ref id
            add_action('admin_footer', array($this->order_obj, 'disable_order_editing'));

            // Display notice order message
            add_action('admin_init', array($this->order_obj, 'display_notice_order_message'));

            // Added product sync status popup
            add_action('admin_footer', array($this->common_obj, 'display_product_sync_progress_status'));

            // Create or Update coupon
            add_action('save_post', array($this->coupon_obj, 'coupon_create_or_update'),9999,3);

            // Trashed coupon
            add_action('trashed_post', array($this->coupon_obj, 'coupon_trash'));
            
            // Restore coupon
            add_action('untrash_post', array($this->coupon_obj, 'untrash_coupon'),10,1);

            $mi_action = "";
            if ( isset( $_REQUEST['miaction'] ) ) {
                $mi_action = sanitize_text_field(wp_unslash( $_REQUEST['miaction'] ));
            }

            $mi_nonce = "";
            if ( isset( $_REQUEST['_wpnonce'] ) ) {
                $mi_nonce = sanitize_text_field(wp_unslash( $_REQUEST['_wpnonce'] ));
            }

            global $pagenow;

            if ($pagenow == "plugins.php") {

                // Plugin deactivation popup
                add_action('admin_footer', array($this->common_obj, 'print_deactivate_feedback_dialog'));

                if ($mi_action == 'mipl_wc_sync_submit_and_deactivate'){
                    add_action('init', array($this->common_obj, 'mipl_wc_sync_submit_and_deactivate'));
                }
                
            }

            // Get settings layout
            if( $mi_action == 'mipl_wc_sync_get_settings_layout'){
                add_action('admin_init', array($this->product_obj, 'mipl_wc_sync_get_settings_layout'));
            }

            // pause progressbar file 
            if ($mi_action == 'sync_paused') {
                add_action('admin_init', array($this->common_obj, 'sync_paused'));
            }

            // Start again progressbar file 
            if ($mi_action == 'change_sync_status') {
                add_action('admin_init', array($this->common_obj, 'change_sync_status'));
            }

            // abort progressbar  
            if ($mi_action == 'sync_aborted') {
                add_action('admin_init', array($this->common_obj, 'sync_aborted'));
            }

            // Save all settings
            if( $mi_action == 'mipl_wc_sync_save_setting' && wp_verify_nonce($mi_nonce, 'mipl_wc_sync_save_setting')){
                add_action('admin_init', array($this->common_obj, 'save_settings'));
            }

            // Get client settings
            if ($mi_action == 'mipl_wc_sync_subsite_api_key') {
                add_action('woocommerce_init', array($this->common_obj, 'save_client_settings'));
            }
            
            // Sync create attribute
            add_action( 'woocommerce_attribute_added', array($this->product_obj,'create_attributes'), 9999, 2 );
            
            // Sync update attribute
            add_action( 'woocommerce_attribute_updated', array($this->product_obj,'update_attribute'), 9999, 3);

            // Save or update terms
            add_action('saved_term', array($this->product_obj,'create_or_update_term'), 9999, 5);

            // Sync product data
            if (isset($_GET['sync_product']) && $_GET['sync_product'] != '') {
                add_action('admin_init', array($this->product_obj, 'product_sync'), 10, 1);
            }

            // Reset subsite api keys
            if ($mi_action == 'mipl_wc_sync_reset_site_key') {
                add_action('admin_init', array($this->common_obj, 'reset_site_keys'));
            }

            // Restore product again
            if (isset($_GET['ref_id']) && $_GET['ref_id'] != '') {
                add_action('admin_init', array($this->product_obj, 'product_restore'));
            }

            // Unsync product
            if ( isset($_GET['mi_product_unsync_id']) && $_GET['mi_product_unsync_id'] != '' ) {
                add_action('admin_init', array($this->product_obj, 'unsync_product'));
            }

            // Display log file contents
            if ($mi_action == 'mipl_wc_sync_log') {
                add_action('admin_init', array($this->common_obj, 'display_log_content'));
            }

            // Design download and delete button
            if ($mi_action == 'mipl_wc_sync_button_wrapper') {
                add_action('admin_init', array($this->common_obj, 'add_buttons'));
            }

            // Download log csv file
            if ($mi_action == 'mipl_wc_sync_download_log') {
                add_action('admin_init', array($this->common_obj, 'download_log'));
            }

            // Delete log csv file
            if ($mi_action == 'mipl_wc_sync_delete_log') {
                add_action('admin_init', array($this->common_obj, 'delete_log_file'));
            }

            // Resync all reviews
            if ($mi_action == 'mipl_wc_resync_all_reviews') {
                add_action('admin_init', array($this->product_obj, 'resync_all_reviews'));
            }

            // Manually all products sync 
            if (($mi_action == 'mipl_wc_sync_manually_sync') && (isset($_GET['sync_option']) && $_GET['sync_option'] == 'products-main-to-sub')) {
                add_action('admin_init', array($this->product_obj, 'sync_all_products'));
            }

            //Manually all coupons sync
            if (($mi_action == 'mipl_wc_sync_manually_sync') && (isset($_GET['sync_option']) && $_GET['sync_option'] == 'coupons')) {
                add_action('admin_init', array($this->coupon_obj, 'sync_all_coupons'));
            }

            // Manually categories synchronization
            if ($mi_action == 'mipl_wc_sync_category_manually') {
                add_action('admin_init', array($this->product_obj, 'manually_sync_cat_on_row_action'));
            }

            //  Add sync products row action
            add_filter('post_row_actions', array($this->product_obj, 'add_product_sync_row_action'), 10, 2);

            if ($mi_action == 'mipl_wc_sync_category_manually') {
                add_action('admin_init', array($this->product_obj, 'manually_sync_cat_on_row_action'));
            }

            // Using row action sync product callback function
            if ($mi_action == 'mipl_wc_sync_product_sync_func_on_row_action') {
                add_action('admin_init', array($this->product_obj, 'product_sync_on_row_action'));
            }

            //
            if ($mi_action == 'abort_product_sync_process') {
                add_action('admin_init', array($this->product_obj,'abort_product_sync_process'));
            }
            
            if ($mi_action == 'abort_scheduled_products_m2s') {
                add_action('admin_init', array($this->product_obj,'abort_scheduled_products_m2s'));
            }

            if ($mi_action == 'abort_scheduled_products_s2m') {
                add_action('admin_init', array($this->product_obj,'abort_scheduled_products_s2m'));
            }

            if ($mi_action == 'abort_scheduled_orders_s2m') {
                add_action('admin_init', array($this->order_obj,'abort_scheduled_orders_s2m'));
            }

            // Change order status mainsite to subsite
            add_action('woocommerce_order_status_changed', array($this->order_obj, 'change_order_status_main_to_sub'),999,5);

            // Manually coupons sync callback funcion
            if ($mi_action == 'mipl_wc_sync_resync_coupons') {
                add_action('admin_init', array($this->coupon_obj, 'sync_missing_coupons'));
            }

            // Manually users sync callback funcion
            if ($mi_action == 'mipl_wc_sync_resync_users') {
                add_action('admin_init', array($this->customer_obj, 'sync_missing_customers'));
            }

            // Synced product in new product editor
            if ($mi_action == 'product_sync_in_bck') {
                add_action('admin_init', array($this->product_obj, 'product_sync_new_product_ed'));
            }

            // Prepared product sync data
            if ($mi_action == 'mipl_wc_sync_product') {
                add_action('admin_init', array($this->product_obj, 'preparing_product_sync_data'));
            }

            if ($mi_action == 'mipl_wc_sync_product_sync_func') {
                add_action('admin_init', array($this->product_obj, 'mipl_wc_sync_product_sync_func'));
            }

            // Prepared product sync data
            if ($mi_action == 'mipl_wc_sync_preparing_products_data') {
                add_action('admin_init', array($this->product_obj, 'preparing_product_sync_data_m2s'));
            }

            // Product sync using bulk action
            if ($mi_action == 'mipl_wc_sync_products_bulk') {
                add_action('admin_init', array($this->product_obj, 'product_sync_with_bulk'));
            }

            if ($mi_action == 'delete_sync_status_file') {
                add_action('admin_init', array($this->product_obj, 'delete_sync_status_files'));
            }

            if ($mi_action == 'change_sync_status_pause') {
                add_action('admin_init', array($this->product_obj, 'change_sync_status_pause'));
            }

            if ($mi_action == 'change_product_sync_status') {
                add_action('admin_init', array($this->product_obj, 'change_product_sync_status'));
            }

            if ($mi_action == 'abort_sync_process') {
                add_action('admin_init', array($this->product_obj, 'delete_sync_status_files'));
            }

        }

        // Sync product reviews mainsite to subsite
        add_action('edit_comment', array($this->product_obj, 'sync_reviews_edit_mainsite_to_subsite'), 10, 2);
        add_action('comment_post', array($this->product_obj, 'sync_reviews_mainsite_to_subsite'), 99, 3);


        // Reduce product stock from mainsite to subsite at order place time
        add_action('woocommerce_process_shop_order_meta', array($this->order_obj, 'reduce_product_stock_new'), 99, 1);

        add_action('woocommerce_checkout_init', function () {
            add_action('woocommerce_reduce_order_stock', array($this->order_obj, 'reduce_product_stock_at_created_time'), 99, 1);
        });

        add_action('woocommerce_order_status_changed', function () {
            add_action('woocommerce_restore_order_stock', array($this->order_obj, 'reduce_product_stock_at_created_time'), 99, 1);
        });
        
        add_action('mipl_wc_sync_product_sync_m2s', array($this->product_obj, 'process_scheduled_products_m2s'));
        if (!wp_next_scheduled('mipl_wc_sync_product_sync_m2s')) {
            wp_schedule_event(time(), 'mipl_wc_sync_products_m2s', 'mipl_wc_sync_product_sync_m2s');
        }

        add_action('mipl_wc_sync_product_sync_s2m', array($this->product_obj, 'process_scheduled_products_s2m'));
        if (!wp_next_scheduled('mipl_wc_sync_product_sync_s2m')) {
            wp_schedule_event(time(), 'mipl_wc_sync_products_s2m', 'mipl_wc_sync_product_sync_s2m');
        }

        add_action('mipl_wc_sync_order_sync_s2m', array($this->order_obj, 'process_scheduled_orders_s2m'));
        if (!wp_next_scheduled('mipl_wc_sync_order_sync_s2m')) {
            wp_schedule_event(time(), 'mipl_wc_sync_orders_s2m', 'mipl_wc_sync_order_sync_s2m');
        }
        
        //
        add_action('current_screen', array($this->common_obj, 'mipl_wc_sync_check_cron_status'));

    }


    function manually_sync(){

        $sync_type = filter_input(INPUT_GET, 'sync', FILTER_DEFAULT);
        
        if (empty($sync_type)) {
            return false;
        }

        switch ($sync_type) {
            case "products-sub-to-main":
                $selected_products = filter_input(INPUT_GET, 'selected_product_ids', FILTER_DEFAULT);
                $this->product_obj->sync_subsite_all_products($sync_type,$selected_products);
             break;
            case "customers":
                $this->customer_obj->sync_all_customers($sync_type);
                break;
            case "orders":
                $selected_orders = filter_input(INPUT_GET, 'selected_orders_ids', FILTER_DEFAULT);
                if($selected_orders == "null"){
                    $selected_orders = "";
                }
                $first_req = isset( $_GET['first_req'] ) ? sanitize_key( wp_unslash( $_GET['first_req'] ) ) : '';
                $this->order_obj->sync_all_orders($first_req,$sync_type,$selected_orders);
                break;
            case "enable-reviews":
                $this->common_obj->sync_product_enable_review($sync_type);
                break;
            case "tax-settings":
                $this->common_obj->sync_all_taxes_settings($sync_type);
                break;
            case "tax-rates":
                $this->common_obj->sync_all_taxes_rates($sync_type);
                break;
            default:
        }

    }

    // Add corn schedule for products
    function set_cron_schedule_func($schedules) {

        if (!isset($schedules["mipl_wc_sync_cron"])) {
            $schedules["mipl_wc_sync_cron"] = array(
                'interval' => 86400,
                'display' => __('Daily',"mipl-wc-multisite-sync")
            );
        }



        $default_interval = 300; 
        $display_message  = "Every 5 Minutes";

        $saved_settings = get_option('_mipl_wc_sync_settings');
        if(!empty($saved_settings)){
            $saved_settings = json_decode($saved_settings, true);
        }
        if(empty($saved_settings)){ $saved_settings = array(); }

        if ( isset( $saved_settings['scheduled_time'] ) ) {
            switch ( $saved_settings['scheduled_time'] ) {

                case '1':
                    $default_interval = 1 * 60;
                    $display_message  = 'Every 1 Minutes';
                    break;

                case '2':
                    $default_interval = 2 * 60;
                    $display_message  = 'Every 2 Minutes';
                    break;

                case '5':
                    $default_interval = 5 * 60;
                    $display_message  = 'Every 5 Minutes';
                    break;

                case '10':
                    $default_interval = 10 * 60;
                    $display_message  = 'Every 10 Minutes';
                    break;

                case '15':
                    $default_interval = 15 * 60;
                    $display_message  = 'Every 15 Minutes';
                    break;

                case '30':
                    $default_interval = 30 * 60;
                    $display_message  = 'Every 30 Minutes';
                    break;

                case '60':
                    $default_interval = 60 * 60;
                    $display_message  = 'Every 1 Hour';
                    break;

                case '720':
                    $default_interval = 12 * 60 * 60;
                    $display_message  = 'Every 12 Hours';
                    break;

                case '1440':
                    $default_interval = 24 * 60 * 60;
                    $display_message  = 'Every 24 Hours';
                    break;
            }
        }

        if (!isset($schedules["mipl_wc_sync_products_m2s"])) {
            $schedules["mipl_wc_sync_products_m2s"] = array(
                'interval' => $default_interval,
                'display'  => __($display_message, 'mipl-wc-multisite-sync'),
            );
        }

        if (!isset($schedules["mipl_wc_sync_products_s2m"])) {
            $schedules["mipl_wc_sync_products_s2m"] = array(
                'interval' => $default_interval,
                'display'  => __($display_message, 'mipl-wc-multisite-sync'),
            );
        }

        if (!isset($schedules["mipl_wc_sync_orders_s2m"])) {
            $schedules["mipl_wc_sync_orders_s2m"] = array(
                'interval' => $default_interval,
                'display'  => __($display_message, 'mipl-wc-multisite-sync'),
            );
        }

        return $schedules;
    }

    // Get Woocommerce current version and order hooks
    function fetch_woocommerce_version() {

        // $wc_plugin_version = get_option('woocommerce_version');
        // $custom_orders_enabled = get_option('woocommerce_custom_orders_table_enabled');

        // if (isset($wc_plugin_version) && isset($custom_orders_enabled) && $wc_plugin_version > '7.9.0' && $custom_orders_enabled == 'yes') {
            add_filter('woocommerce_shop_order_list_table_columns', array($this->order_obj, 'custom_shop_order_column'), 11, 1);
            add_action('manage_woocommerce_page_wc-orders_custom_column', array($this->order_obj, 'custom_orders_list_column_content'), 9999, 2);
        // } else {
            add_filter('manage_edit-shop_order_columns', array($this->order_obj, 'custom_shop_order_column'), 9999, 1);
            add_action('manage_shop_order_posts_custom_column', array($this->order_obj, 'custom_orders_list_column_content'), 9999, 2);
        // }
    }

    // Webhook for sync products, coupons, orders, users.
    function update_webhook($request) {

        if (!isset($_SERVER['HTTP_X_WC_WEBHOOK_TOPIC']) || empty($_SERVER['HTTP_X_WC_WEBHOOK_TOPIC']) || !isset($_SERVER['HTTP_X_WC_WEBHOOK_SIGNATURE'])) {
            echo wp_json_encode(array('status' => 'fail', 'message' => __('Invalid request.',"mipl-wc-multisite-sync")));
            die();
        }

        $api_json = $request->get_json_params();

        $webhook_topic = sanitize_text_field(wp_unslash($_SERVER['HTTP_X_WC_WEBHOOK_TOPIC']));

        $message = '';
        $random_string = "";
        $webhook_signature = "";
        $secret_key = get_option('_mipl_wc_sync_secret_key', true);
        if (!empty($secret_key)) {
            $random_string = base64_decode($secret_key, true);
        }
        $api_json = $request->get_json_params();

        $webhook_topic = sanitize_text_field(wp_unslash($_SERVER['HTTP_X_WC_WEBHOOK_TOPIC']));
        $webhook_signature = sanitize_text_field(wp_unslash($_SERVER['HTTP_X_WC_WEBHOOK_SIGNATURE']));

        $api_json_data = wp_json_encode($api_json);
        $signature = base64_encode(hash_hmac('sha256', $api_json_data, $random_string, true));

        $current_match_signature = hash_equals($signature, $webhook_signature);

        if (!$current_match_signature) {
            echo wp_json_encode(array('status' => 'fail', 'message' => __('Invalid webhook signature, ignore the request!',"mipl-wc-multisite-sync")));
            die();
        }

        if (empty($api_json)) {
            echo wp_json_encode(array('status' => 'fail', 'message' => __('Invalid request.',"mipl-wc-multisite-sync")));
            die();
        }

        // Product sync
        if ($webhook_topic == 'product.updated') {
            $product_sub_to_main_setting = mipl_wc_sync_get_sync_setting('product_sync_sub_to_main');
            if($product_sub_to_main_setting == '1'){

                if ($api_json['type'] == 'variation') {

                    $parent_product_id = $api_json['parent_id'] ?? null;
                    if (empty($parent_product_id)) return false;

                    $meta_key = '_mipl_wc_sync_product_reference_id';
                    $meta_value = $parent_product_id;

                    $mainsite_pro_id = mipl_wc_sync_get_post_meta($meta_key, $meta_value);

                    $remote_modified = strtotime($api_json['date_modified_gmt']);

                    $last_modified = get_post_meta($mainsite_pro_id, '_mipl_wc_sync_product_date_modified_gmt', true);
                    $last = !empty($last_modified) ? strtotime($last_modified) : 0;

                    $date_modified_gmt = get_post_field( 'post_modified_gmt', $mainsite_pro_id );
                    $mainsite_post_time = ! empty( $date_modified_gmt ) ? strtotime( $date_modified_gmt ): 0;

                    if (($remote_modified - $last) <= 30 && $mainsite_post_time < $remote_modified) {
                        return false;
                    }

                    update_post_meta($mainsite_pro_id, '_mipl_wc_sync_product_date_modified_gmt', $api_json['date_modified_gmt']);

                    try {
                        $product_data = $this->fetch_client("subsite")->get("products/$parent_product_id");
                        if (!empty($product_data)) {
                            $this->product_obj->store_last_updated_products_ids($parent_product_id);
                        }
                    } catch (\Throwable $e) {
                        
                    }

                } else {

                    $product_id = $api_json['id'];
                    $remote_modified = strtotime($api_json['date_modified_gmt']);

                    $meta_key = '_mipl_wc_sync_product_reference_id';
    
                    $mainsite_pro_id = mipl_wc_sync_get_post_meta($meta_key, $product_id);

                    $last_modified = get_post_meta($mainsite_pro_id, '_mipl_wc_sync_product_date_modified_gmt', true);
                    $last = !empty($last_modified) ? strtotime($last_modified) : 0;

                    $date_modified_gmt = get_post_field( 'post_modified_gmt', $mainsite_pro_id );
                    $mainsite_post_time = ! empty( $date_modified_gmt ) ? strtotime( $date_modified_gmt ): 0;

                    if (($remote_modified - $last) <= 30 && $mainsite_post_time < $remote_modified) {
                        return false;
                    }

                    update_post_meta($mainsite_pro_id, '_mipl_wc_sync_product_date_modified_gmt', $api_json['date_modified_gmt']);

                    $this->product_obj->store_last_updated_products_ids($product_id);
                }

            //$this->product_obj->sync_product_subsite_to_mainsite($api_json);
            }
        }

        // Product review sync
        if ($webhook_topic == 'product.updated'){
            $product_review_setting = mipl_wc_sync_get_sync_setting('product_reviews_main_to_sub');
            if($product_review_setting == '1'){

                $product_id = $api_json['id'];
                $remote_modified = strtotime($api_json['date_modified_gmt']);

                $meta_key = '_mipl_wc_sync_product_reference_id';

                $mainsite_pro_id = mipl_wc_sync_get_post_meta($meta_key, $product_id);

                $last_modified = get_post_meta($mainsite_pro_id, '_mipl_wc_sync_product_date_modified_gmt', true);
                $last = !empty($last_modified) ? strtotime($last_modified) : 0;

                $date_modified_gmt = get_post_field( 'post_modified_gmt', $mainsite_pro_id );
                $mainsite_post_time = ! empty( $date_modified_gmt ) ? strtotime( $date_modified_gmt ): 0;

                if (($remote_modified - $last) <= 30 && $mainsite_post_time < $remote_modified) {
                    return false;
                }

                update_post_meta($mainsite_pro_id, '_mipl_wc_sync_product_date_modified_gmt', $api_json['date_modified_gmt']);

                $this->product_obj->sync_reviews_subsite_to_mainsite($product_id);
            }
        }

        if ($webhook_topic == 'product.deleted') {
            $id = $api_json['id'];
            $this->product_obj->update_product_status($id, $site = "subsite");
        }

        if ($webhook_topic == 'product.restored') {
            $this->product_obj->update_restore_status($api_json, $site = "subsite");
        }

        if ($webhook_topic == 'coupon.restored') {

            $coupon_restore_setting = mipl_wc_sync_get_sync_setting('coupon_restore');
            if($coupon_restore_setting == '1'){
                $this->coupon_obj->coupon_restore($api_json, $site = "subsite");
            }
            
        }
        
        if ($webhook_topic == "order.created") {

            if(!empty($api_json)){

                $order_status = $api_json['status'];
       
                if($order_status == 'checkout-draft'){
                    return false;
                }
                
                // Sync stock only
                $order_stock_setting = mipl_wc_sync_get_sync_setting('order_product_stock_sync_during_order');
                if($order_stock_setting == "1"){
                    $this->order_obj->sync_product_stock_during_order($api_json);
                }

                $order_setting = mipl_wc_sync_get_sync_setting('order_subsite_to_mainsite');

                if($order_setting == 1){

                    $saved_order_ids = get_option('_mipl_wc_sync_last_updated_orders_s2m', '{}');
                    $saved_order_ids = json_decode($saved_order_ids, true);
                    if (!is_array($saved_order_ids)) $saved_order_ids = [];

                    if (in_array($api_json['id'], $saved_order_ids)) {
                        return;
                    }

                    $saved_order_ids[] = $api_json['id'];
                    update_option('_mipl_wc_sync_last_updated_orders_s2m', wp_json_encode($saved_order_ids));

                }

                // $meta_key = '_mipl_wc_sync_ref_order_id';
                // $meta_value = $api_json['id'];
                // $mainsite_order_id = mipl_wc_sync_get_post_meta($meta_key, $meta_value);
                // if (empty($mainsite_order_id) && ($order_setting == 1)) {
                //     $this->order_obj->create_order($api_json, $site = "subsite");
                // }

            } 

        }

        if ($webhook_topic == "order.updated") {

            if(!empty($api_json)){

                $order_status = $api_json['status'];
        
                if($order_status == 'checkout-draft'){
                    return false;
                }
                
                // Sync stock only
                $order_stock_setting = mipl_wc_sync_get_sync_setting('order_product_stock_sync_during_order');
                if($order_stock_setting == "1"){
                    $this->order_obj->sync_product_stock_during_order($api_json);
                }

                $order_setting = mipl_wc_sync_get_sync_setting('order_subsite_to_mainsite');
                if($order_setting == 1){

                    $saved_order_ids = get_option('_mipl_wc_sync_last_updated_orders_s2m', '{}');
                    $saved_order_ids = json_decode($saved_order_ids, true);
                    if (!is_array($saved_order_ids)) $saved_order_ids = [];

                    if (in_array($api_json['id'], $saved_order_ids)) {
                        return;
                    }

                    $saved_order_ids[] = $api_json['id'];
                    update_option('_mipl_wc_sync_last_updated_orders_s2m', wp_json_encode($saved_order_ids));

                }

                // $order_setting_1 = mipl_wc_sync_get_sync_setting('order_subsite_to_mainsite');
                // if($order_setting_1 != '1'){
                //     return false;
                // }

                // $meta_key = '_mipl_wc_sync_ref_order_id';
                // $meta_value = $api_json['id'];
                // $mainsite_order_id = mipl_wc_sync_get_post_meta($meta_key, $meta_value);
                // if (empty($mainsite_order_id)) {
                //     $this->order_obj->create_order($api_json, $site = "subsite");
                // }

                // $order_response_data = $api_json;
                // unset($order_response_data['date_modified']);
                // unset($order_response_data['date_modified_gmt']);
                // $order_encoded_data = base64_encode(wp_json_encode($order_response_data));

                // $upload_dir = wp_upload_dir();
                // $dirname = $upload_dir['basedir'] . '/mipl-wc-sync-multisite/order-logs';
                // if (!file_exists($dirname)) {
                //     wp_mkdir_p($dirname);
                // }

                // $order_log_txt = $upload_dir['basedir'] . '/mipl-wc-sync-multisite/order-logs/' . $api_json['id'] . '_order_log.txt';

                // if (!file_exists($order_log_txt)) {
                //     mipl_wc_sync_put_file_content($order_log_txt, $order_encoded_data);
                // } else {

                //     $saved_contents = mipl_wc_sync_get_file_content($order_log_txt);
                //     if ($saved_contents == $order_encoded_data) {
                //         return false;
                //     } else {
                //         mipl_wc_sync_put_file_content($order_log_txt, $order_encoded_data);
                //     }
                // }

                // if(!empty($mainsite_order_id)){

                //     $changed_status_from_mainsite = get_post_meta($mainsite_order_id, '_mipl_wc_sync_changed_status_to_subsite', true);

                //     if (!empty($changed_status_from_mainsite) && $changed_status_from_mainsite === 'yes') {
                //         delete_post_meta($mainsite_order_id, "_mipl_wc_sync_changed_status_to_subsite");
                //         return false;
                //     }

                // }
                
                // $this->order_obj->update_order($api_json, $site = "subsite");

            }
        }

        if ($webhook_topic == "order.deleted") {

            $order_trash_setting = mipl_wc_sync_get_sync_setting('order_trash');
            if($order_trash_setting == '1'){
                $id = $api_json['id'];
                $this->order_obj->delete_order($id);
            }

        }

        if ($webhook_topic == "coupon.updated") {

            $coupon_setting = mipl_wc_sync_get_sync_setting('coupon_main_to_subsite');
            if($coupon_setting == '1'){
                $this->coupon_obj->sync_coupons($api_json);
            }

        }

        if ($webhook_topic == 'coupon.deleted') {
            
            $coupon_trash = mipl_wc_sync_get_sync_setting('coupon_trash');
            if($coupon_trash == '1'){
                $id = $api_json['id'];
                $this->coupon_obj->delete_coupons($id);
            }

        }

        if ($webhook_topic == "customer.updated") {
            $this->customer_obj->customer_sync($api_json);
        }

        if ($webhook_topic == 'customer.deleted') {

            $customer_delete_setting = mipl_wc_sync_get_sync_setting('customer_delete');
            if($customer_delete_setting == '1'){
                $id = $api_json['id'];
                $this->customer_obj->delete_customer($id);
            }

        }

        echo wp_json_encode(array('status' => 'success', 'message' => __('Successfully done!',"mipl-wc-multisite-sync")));
        die();

    }

    
}