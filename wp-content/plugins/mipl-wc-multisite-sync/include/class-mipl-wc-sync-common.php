<?php

namespace MIPL_WC_Sync;

class MIPL_WC_Sync_Common {

    use MIPL_WC_SYNC_API_Client;

    public $product_ref_id;
    public $error;

    // Add admin script
    function admin_enqueue_script() {

        //wp_enqueue_script('mipl_wc_sync_script',MIPL_WC_SYNC_URL . 'assets/js/mipl-wc-sync-script.js',array('jquery', 'wp-i18n'),'1.0.0',true);
        //wp_enqueue_style('mipl_wc_sync_styles', MIPL_WC_SYNC_URL . 'assets/css/mipl-wc-sync-styles.css', false, '1.0.0');

        wp_enqueue_style('mipl_wc_sync_select2-css', MIPL_WC_SYNC_URL . 'assets/libs/select2/select2.min.css', false, '4.0.8');
        wp_enqueue_script('mipl_wc_sync_select2-js', MIPL_WC_SYNC_URL . 'assets/libs/select2/select2.min.js', false, '4.0.8', true);

        wp_enqueue_script('mipl_wc_sync_min_script',MIPL_WC_SYNC_URL . 'assets/js/mipl-wc-sync-script.min.js', array('jquery', 'wp-i18n'), '1.4.0', true);
        wp_enqueue_style('mipl_wc_sync_min_styles', MIPL_WC_SYNC_URL . 'assets/css/mipl-wc-sync-styles.min.css', false, '1.4.0');

    }

    
    //
    function mipl_wc_sync_check_cron_status() {

        if ( ! function_exists( 'get_current_screen' ) ) {
            return;
        }

        $screen = get_current_screen();

        if ( ! $screen ) { return; }

        if (strpos( $screen->id, 'woocommerce' ) === false ) {
            return;
        }

        $saved_settings = get_option( '_mipl_wc_sync_settings', '' );
        $saved_settings = ! empty( $saved_settings ) ? json_decode( $saved_settings, true ) : [];

        if ( ! is_array( $saved_settings ) ) {
            $saved_settings = [];
        }

        $saved_corn_time = 0;
        if ( isset( $saved_settings['scheduled_time'] ) ) {
            $saved_corn_time = absint( $saved_settings['scheduled_time'] );
        }

        $last_visited_cron = get_option( '_mipl_wc_sync_last_visited_corn_time', 0 );

        $current_time  = current_time( 'timestamp' );
        $cron_disabled = ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON );

        if ( $cron_disabled && $last_visited_cron > 0 && $saved_corn_time > 0 ) {

            if ( ( $current_time - $last_visited_cron ) > $saved_corn_time ) {

                mipl_wc_sync_option_add_notice('error','MIPL WC Multisite Sync: WP-Cron is not running properly. The last cron run exceeded the configured sync interval. Product and order sync depends on the cron job/scheduler.');

            }
        }
    }


    // Fetch sync status
    // function get_sync_status() {

    //     $upload_dir = wp_upload_dir();
    //     $file_name = $upload_dir['basedir'] . '/' . 'mipl-wc-sync-multisite/sync-status.json';
    //     $action_file = $upload_dir['basedir'] . '/' . 'mipl-wc-sync-multisite/action-sync-status.json';

    //     if (file_exists($file_name)) {
    //         $progressbar_data = mipl_wc_sync_get_file_content($file_name);
    //         $get_synced_info = json_decode($progressbar_data, true);

    //         $total = "";
    //         $total_synced = "";
    //         $status = "";

    //         if (!empty($get_synced_info['total'])) {
    //             $total = $get_synced_info['total'];
    //         }

    //         if (!empty($get_synced_info['total_synced'])) {
    //             $total_synced = $get_synced_info['total_synced'];
    //         }

    //         if (!empty($get_synced_info['status'])) {
    //             $status = $get_synced_info['status'];
    //         }

    //         $get_status = array(
    //             'total' => $total,
    //             'total_synced' => $total_synced,
    //             'status' => $status,
    //         );

    //         echo wp_json_encode($get_status);
    //         die();

    //         if ($status == 'Failed') {
    //             sleep(1);
    //             wp_delete_file($file_name);
    //         }
    //     } else {

    //         $get_status = array(
    //             'total' => 0,
    //             'total_synced' => 0,
    //             'status' => "Start",
    //         );

    //         echo wp_json_encode($get_status);
    //         die();
       
    //     }
    // }

    
    //
    function get_sync_status() {

        $option_key = '_mipl_wc_sync_manual_sync_data';
        $raw_data = get_option($option_key, '{}');
        $get_synced_info = json_decode($raw_data, true);

        if (empty($get_synced_info)) {
            echo wp_json_encode(array('message' => __("Sync status not found!", "mipl-wc-multisite-sync-pro")));
            die();
        }

        $total = $get_synced_info['total'] ?? 0;
        $total_synced = $get_synced_info['total_synced'] ?? 0;
        $status = $get_synced_info['status'] ?? '';

        $response = array(
            'total' => $total,
            'total_synced' => $total_synced,
            'status' => $status,
        );

        echo wp_json_encode($response);
        die();
        
    }


    // Change sync status after "Start" button click
    function change_sync_status() {

        $option_key_data   = '_mipl_wc_sync_manual_sync_data';
        $option_key_status = '_mipl_wc_sync_manual_sync_current_status';

        $raw_data  = get_option($option_key_data, '{}');
        $sync_data = json_decode($raw_data, true);

        if (empty($sync_data) || !is_array($sync_data)) {
            $sync_data = array();
        }

        $sync_data['status'] = 'inprogress';

        update_option($option_key_data, wp_json_encode($sync_data));
        update_option($option_key_status, 'inprogress');

        echo wp_json_encode(array(
            'success' => true,
            'message' => __('Sync started/resumed successfully.', 'mipl-wc-multisite-sync-pro'),
            'status'  => 'inprogress',
        ));

        die();
    }


    // Pause progressbar
    function sync_paused() {

        $option_key_data = '_mipl_wc_sync_manual_sync_data';
        $option_key_status = '_mipl_wc_sync_manual_sync_current_status';

        $raw_data = get_option($option_key_data, '{}');
        $sync_data = json_decode($raw_data, true);

        if (empty($sync_data) || !is_array($sync_data)) {
            $sync_data = array();
        }

        $sync_data['status'] = 'paused';

        update_option($option_key_data, wp_json_encode($sync_data));
        update_option($option_key_status, 'paused');

        echo wp_json_encode(array(
            'success' => true,
            'message' => __('Sync paused successfully.', 'mipl-wc-multisite-sync-pro'),
            'status'  => 'paused',
        ));

        die();
    }


    // Abort progressbar
    function sync_aborted() {

        $option_key_data   = '_mipl_wc_sync_manual_sync_data';
        $option_key_status = '_mipl_wc_sync_manual_sync_current_status';

        $raw_data  = get_option($option_key_data, '{}');
        $sync_data = json_decode($raw_data, true);

        if (empty($sync_data) || !is_array($sync_data)) {
            $sync_data = array();
        }

        $sync_data['status'] = 'aborted';

        update_option($option_key_data, wp_json_encode($sync_data));
        update_option($option_key_status, 'aborted');

        delete_option($option_key_data); 
        delete_option($option_key_status);

        echo wp_json_encode(array(
            'success' => true,
            'message' => __('Sync aborted successfully.', 'mipl-wc-multisite-sync-pro'),
            'status'  => 'aborted',
        ));

        die();
    }


    // Define Constant
    function mipl_wc_set_constant() {

        if (!is_admin()) {
            return false;
        }

        $subsite_config_details = mipl_wc_sync_fetch_single_site_details('subsite');
        $saved_order_time = get_option('_mipl_wc_sync_last_updated_order_time');
        $saved_coupon_time = get_option('_mipl_wc_sync_last_updated_coupon_time');
        $saved_customer_time = get_option('_mipl_wc_sync_last_updated_customer_time');

        $order_time = '';
        if (!empty($saved_order_time)) {
            $order_time = wp_date('Y-m-d h:s A', $saved_order_time);
        }

        $coupon_time = '';
        if (!empty($saved_coupon_time)) {
            $coupon_time = wp_date('Y-m-d h:s A', $saved_coupon_time);
        }

        $customer_time = '';
        if (!empty($saved_customer_time)) {
            $customer_time = wp_date('Y-m-d h:s A', $saved_customer_time);
        }

        $sync_flag = 1;
        $product_sync = get_option('_mipl_wc_sync_product_popup_sync_status');
        if(empty($product_sync)){
           $sync_flag = 0; 
        }

        ?>
        <script>
            var MIPL_WC_SYNC_PRODUCT_SYNC = '<?php echo esc_html($sync_flag); ?>';
            var MIPL_WC_SYNC_SUB_CONFIG = '<?php echo wp_json_encode($subsite_config_details) ?>';
            var MIPL_WC_SYNC_ORDER_TIME = '<?php echo esc_js($order_time) ?>';
            var MIPL_WC_SYNC_COUPON_TIME = '<?php echo esc_js($coupon_time) ?>';
            var MIPL_WC_SYNC_CUSTOMER_TIME = '<?php echo esc_js($customer_time) ?>';
            var MIPL_WC_SYNC_HOME_URL = '<?php echo esc_url(home_url()); ?>';
        </script>
        <?php
    }
    

    // Migrate old setting with New sync setting
    function migrate_old_setting_with_new_sync_setting(){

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

    // Check plugin exits or not in subsite
    function check_plugin() {

        $page = filter_input(INPUT_GET, 'page', FILTER_DEFAULT);

        if ((!$page) || $page != 'mipl-wc-sync-settings') {
            return false;
        }

        $saved_settings = get_option('_mipl_wc_sync_settings');

        if (!empty($saved_settings)) {
            $saved_settings = json_decode($saved_settings, true);
        }

        if (empty($saved_settings)) {
            return false;
        }

        $subsite_url = '';
        if (isset($saved_settings['subsite_url'])) {
            $subsite_url = $saved_settings['subsite_url'];
        }

        if (empty($subsite_url)) {
            return false;
        }
        $site_url = rtrim($subsite_url, '/');
        $request_saved_time = mipl_wc_sync_fetch_saved_request_timeout();
        $rest_route = wp_remote_get($site_url . '/?rest_route=/mipl-wc-sync/v1/check_plugin', array('timeout' => $request_saved_time, 'sslverify' => false));
        $rest_route = (array) $rest_route;

        if (isset($rest_route['response']) && !empty($rest_route['response']) && $rest_route['response']['code'] == 200) {
            mipl_wc_sync_option_add_notice('error','MIPL WC Multisite Sync: Could you please disable the subsite plugin to ensure proper synchronization?');
        }
    }

    // Add setting link on plugin list
    function plugin_action_links($links, $plugin_file) {

        $custom_link = array();

        if (in_array($plugin_file, array('mipl-wc-multisite-sync/mipl-wc-multisite-sync.php'))) {

            $custom_link['mipl-wc-sync-get-pro'] = '<a style="color:green; font-weight:700;" href="https://store.mulika.in/product/mipl-wc-multisite-sync-pro/" target="_blank">Get Pro</a>';

            $custom_link['settings'] = '<a href="' . esc_url(admin_url('admin.php?page=mipl-wc-sync-settings')) . '">Settings</a>';
            
        }

        return array_merge($custom_link, $links);

    }

    // Add product reference details metabox
    function add_meta_box() {
        
        global $post;

        if (empty($post) || $post->post_type != 'product') {
            return false;
        }
        $config_details = mipl_wc_sync_fetch_config_details();

        if (($post->filter == 'edit') && (!empty($config_details)) && $post->post_status !='draft') {

            add_meta_box('mipl_wc_sync_status', __("Sync Status","mipl-wc-multisite-sync"), array($this, 'mipl_wc_sync_status'), 'product', "side", "high");

        }
    }

    // Add submenu page under woocommerce
    function add_sub_menu() {
        add_submenu_page('woocommerce', 'Sync Settings', 'Sync Settings', 'manage_options', 'mipl-wc-sync-settings', array($this, 'setting_view'), 8);
    }

    // check unsafe ssl url
    function check_unsafe_ssl_url($args, $url) {

        $parsed_url = wp_parse_url($url);

        $url_get = [];

        if(isset($parsed_url['query'])){
            parse_str($parsed_url['query'], $url_get);
        }

        $saved_settings = get_option('_mipl_wc_sync_settings');

        if ( !empty($saved_settings) ) {
            $saved_settings = json_decode($saved_settings, true);
            if (isset($saved_settings['allow_unsafe_url']) && $saved_settings['allow_unsafe_url'] == '1') {
                $args['sslverify'] = false;
                $args['reject_unsafe_urls'] = false;
            }
        }

        if( isset($url_get['is_unsafe_url']) ){
            $args['sslverify'] = true;
            $args['reject_unsafe_urls'] = true;
        }

        $request_timeout = mipl_wc_sync_fetch_saved_request_timeout();
        $args['timeout'] = $request_timeout;

        return $args;

    }

    // Display WooCommerce session based admin notices
    function mipl_wc_sync_display_notices() {
        $user_id = get_current_user_id();
        if (!$user_id) {
            $user_id = 'guest';
        }

        $types = ['error', 'success', 'warning', 'info'];

        foreach ($types as $type) {
            $option_name = '_mipl_wc_sync_admin_notices_' . $type . '_' . $user_id;
            $notices = get_option($option_name, []);

            if (!empty($notices)) {
                if (!is_array($notices)) {
                    $notices = [$notices];
                }

                $class = 'notice is-dismissible notice-' . esc_attr($type);

                foreach ($notices as $message) {
                    echo '<div class="' . esc_attr($class) . '"><p>' . wp_kses_post($message) . '</p></div>';
                }

                delete_option($option_name);
            }
        }
    }


    // After saved enable reviews setting show notification
    function mipl_wc_sync_enable_reviews() {

        $url = admin_url() . 'admin.php?page=mipl-wc-sync-settings#manually-sync-enable-review-settings';

        mipl_wc_sync_option_add_notice('warning', 'MIPL WC Multisite Sync: ' . '<a class="mipl_wc_sync_enable_review_wrap" href="' . esc_url($url) . '">Click here</a>' . ' to sync tax settings to the subsite!');

    }

    // Sync enable review setting
    function sync_product_enable_review($sync_option) {

        $sync_status_key = '_mipl_wc_sync_manual_sync_current_status';
        $sync_data_key   = '_mipl_wc_sync_manual_sync_data';

        $sync_status = get_option($sync_status_key, '');
        $sync_data_json = get_option($sync_data_key, '');
        $json_info = !empty($sync_data_json) ? json_decode($sync_data_json, true) : [];

        if (!empty($json_info)) {
            if (!empty($json_info['sync'])) {
                $sync = $json_info['sync'];
            }

            if ($sync != $sync_option) {
                echo wp_json_encode(array('message' => __("Sync process is executing please wait start for new sync process!","mipl-wc-multisite-sync")));
                die();
            }
        }

        if (empty($json_info)) {

            $json_array = array(
                'page' => 1,
                'total' => 1,
                'last_inserted_id' => 0,
                'total_synced' => 0,
                'status' => 'inprogress',
                'total_inserted_id' => 0,
                'site_id' => "Subsite",
                'sync' => 'Enable Reviews'
            );

            update_option($sync_data_key, wp_json_encode($json_array));
            update_option($sync_status_key, 'inprogress');
        }

        $sync_status_array = array('paused', 'aborted');
        $synced = 0;

        $product_reviews_settings = mipl_wc_json_get_item("settings", [
            'group_id' => 'products',
            'id' => 'woocommerce_enable_reviews'
        ]);

        if (!empty($product_reviews_settings) &&
            !empty($product_reviews_settings['status']) &&
            $product_reviews_settings['status'] == 'success') {

            try {
                $response = $this->fetch_client('subsite')->put('settings/products/woocommerce_enable_reviews', $product_reviews_data);

                $status = "Success";
                $message = "Enable Reviews sync completed!";

            } catch (\Throwable $e) {
                $status = "Failed";
                $message = "Enable Reviews sync not completed! " . mipl_wc_sync_get_error_message($e);
                $this->error["subsite"] = mipl_wc_sync_get_error_message($e);
            }

        } else {
            $status = "Failed";
            $message = "Enable Reviews sync not completed! " . $this->error['subsite']->getMessage();
        }

        $csv_array = [
            'time' => current_time('Y-m-d h:i:s'),
            'type' => 'Enable Reviews',
            'id' => '',
            'reference-id' => '',
            'site-from' => 'Mainsite',
            'site-to' => 'Subsite',
            'message' => $message,
            'status' => $status,
        ];

        if (!empty($csv_array)) {
            mipl_wc_sync_save_log($csv_array);
        }

        $synced++;

        if ($synced == 1) {
            $status = 'completed';
        } else {
            $status = 'inprogress';
        }

        $json_array = array(
            'page' => 1,
            'total' => 1,
            'last_inserted_id' => '-',
            'total_synced' => $synced,
            'status' => $status,
            'total_inserted_id' => $synced,
            'site_id' => "Subsite",
            'sync' => 'Enable Reviews'
        );

        update_option($sync_data_key, wp_json_encode($json_array));

        $json_data = get_option($sync_data_key, '');
        $data = !empty($json_data) ? json_decode($json_data, true) : [];
        $sync_status = $data['status'];

        echo wp_json_encode(array('status' => $sync_status));

        if ($sync_status == 'completed' || $sync_status == 'aborted') {
            sleep(2);
            delete_option($sync_data_key);
            delete_option($sync_status_key);
        }

        die();
    }


    // Change button text
    function change_button_text() {

        $display_flag = false;

        $subsite_details = mipl_wc_sync_fetch_single_site_details('subsite');
        
        if (!empty($subsite_details)) {
            $display_flag = true;
        }

        if ($display_flag == false) {
            return false;
        }

        // $saved_settings = get_option('_mipl_wc_sync_settings');
        // if (!empty($saved_settings)) {
        //     $saved_settings = json_decode($saved_settings, true);
        // }
        // if (empty($saved_settings)) {
        //     $saved_settings = array();
        // }

        // $sync_setting = array();
        // if (isset($saved_settings['sync_items']) && !empty($saved_settings['sync_items'])) {
        //     $sync_setting = $saved_settings['sync_items'];
        // }

        $taxonomy = filter_input(INPUT_GET, 'taxonomy', FILTER_DEFAULT);
        $post_type = filter_input(INPUT_GET, 'post_type', FILTER_DEFAULT);
        $post = filter_input(INPUT_GET, 'post', FILTER_DEFAULT);
        
        $category_setting = mipl_wc_sync_get_sync_setting('product_categories_main_to_sub');

        if (isset($taxonomy) && $taxonomy == 'product_cat' && $category_setting == '1') {
            ?>
            <script>
                jQuery(document).ready(function () {
                    jQuery("#submit").val(translate('Create & Sync'));
                });
            </script>
            <?php
        }

        if (isset($taxonomy) && $taxonomy == 'product_cat' && $category_setting=='1') {
            ?>
            <script>
                jQuery(document).ready(function () {
                    jQuery(".edit-tag-actions input").val(translate('Update & Sync'));
                });
            </script>
            <?php
        }

        if (isset($post_type) && $post_type == 'product' && $category_setting=='1' && (isset($taxonomy) && $taxonomy == 'product_cat')) {
            ?>
            <script>
                jQuery(document).ready(function () {
                    jQuery(".inline-edit-save .save").text(translate('Update & Sync'));
                });
            </script>
            <?php
        }

        // if (isset($post_type) && $post_type == 'product' && in_array("sync-on-create-product", $sync_setting)) {
            ?>
            <!-- <script>
                jQuery(document).ready(function () {
                    jQuery("#publish").val(translate('Create & Sync'));
                    jQuery(".inline-edit-save .save").text(translate('Update & Sync'));
                });
            </script> -->
            <?php
        // }

        // if (isset($post_type) && $post_type == 'product' && in_array("sync-on-create-product", $sync_setting)) {
            ?>
            <!-- <script>
                jQuery(document).ready(function () {
                    jQuery("#publish").val(translate('Create & Sync'));
                    jQuery(".inline-edit-save .save").text(translate('Update & Sync'));
                });
            </script> -->
            <?php
        // }

        // if (isset($post) && in_array("sync-on-create-product", $sync_setting) && get_post_type($post) == 'product') {
            ?>
            <!-- <script>
                jQuery(document).ready(function () {
                    jQuery("#publish").val(translate('Update & Sync'));
                });
            </script> -->
            <?php
        // }

        $coupon_setting = mipl_wc_sync_get_sync_setting('coupon_main_to_subsite');

        if (isset($post_type) && $post_type == 'shop_coupon' && $coupon_setting =='1') {
            ?>
            <script>
                jQuery(document).ready(function () {
                    jQuery("#publish").val(translate('Create & Sync'));
                });
            </script>
            <?php
        }

  
        if (isset($post) && $coupon_setting =='1' && get_post_type($post) == 'shop_coupon') {
            ?>
            <script>
                jQuery(document).ready(function () {
                    jQuery("#publish").val(translate('Update & Sync'));
                });
            </script>
            <?php
        }

    }

    // Check SSL and Backup Notice
    function sync_notification() {

        $page = filter_input(INPUT_GET, 'page', FILTER_DEFAULT);
        
        if (!isset($page) || $page != 'mipl-wc-sync-settings') {
            return false;
        }

        $saved_settings = get_option('_mipl_wc_sync_settings');

        if (empty($saved_settings)) {
            mipl_wc_sync_option_add_notice('warning', 'MIPL WC Multisite Sync: Please ensure to create a backup of the databases for both sites before initiating the synchronization process.');
        } else {

            $saved_settings = json_decode($saved_settings, true);

            if (!is_ssl() && isset($saved_settings['allow_unsafe_url']) && $saved_settings['allow_unsafe_url'] != 1) {
                mipl_wc_sync_option_add_notice('error','MIPL WC Multisite Sync: Please install the SSL for current site, or enable the "Allow unsafe URL(HTTP/Non-SSL)" option from "Misc" settings!');
                return false;
            }

            if (!empty($saved_settings['subsite_secret'])) {
                return false;
            }
        }


        $current_url = home_url('/');
        $parse_url = wp_parse_url($current_url);
        $site_url = 'https://' . $parse_url['host'] . ':443' . $parse_url['path'];

        $request_saved_time = mipl_wc_sync_fetch_saved_request_timeout();
        $rest_route = wp_remote_get($site_url . '?rest_route=/wc/v3', array('timeout' => $request_saved_time, 'sslverify' => false));

        if (is_wp_error($rest_route)) {
            $errors = $rest_route->errors;
            foreach ($errors as $error) {
                mipl_wc_sync_option_add_notice('error', 'MIPL WC Multisite Sync: ' . implode('<br>MIPL WC Multisite Sync: ', $error));
            }
        }
    }

    // View multisite sync settings page
    function setting_view() {

        include_once MIPL_WC_SYNC_DIR . 'views/mipl-wc-sync-settings.php';
        
    }

    // Save multisite sync site settings
    function save_settings() {

        $mi_nonce = "";
        if ( isset( $_REQUEST['_wpnonce'] ) ) {
            $mi_nonce = sanitize_text_field(wp_unslash( $_REQUEST['_wpnonce'] ));
        }

        $nonce_verify=  wp_verify_nonce($mi_nonce, 'mipl_wc_sync_save_setting');
        if(!$nonce_verify){
            return false;
        }

        $validation_fields = array();

        if (!isset($_POST['mipl_wc_sync_settings'])) {
            echo wp_json_encode(['status' => 'error', 'error_message' => __('Invalid Settings!',"mipl-wc-multisite-sync")]);
            header("Location: " . admin_url('admin.php?page=mipl-wc-sync-settings'));
            die();
        }

        $sync_options = array("product-image", "product-attribute", "product-categories", "product-variations", "product-stock", "product-upsells", "product-crosssells", "product-sub-to-main", "product-reviews-main-to-sub", "product-reviews-sub-to-main", "sync-on-create-product", "sync-on-create-category", "delete-category", "order-subsite-to-mainsite", "product-stock-sync-during-order", "trash-order", "coupon-main-to-subsite", "trash-coupon", "coupon-restore", "customer-subsite-to-main", "update-existing-customer", "delete-customer");

        // $request_timeout_value = array('5', '10', '15', '20', '25', '30', '35', '40', '45', '50', '55', '60', '65', '70', '75', '80', '85', '90', '55', '100', '200', '300', '400', '500');

        if (isset($_POST['mipl_wc_sync_hidden_api_field']) && $_POST['mipl_wc_sync_hidden_api_field'] == 'Automatic') {
            $validation_fields['subsite_url'] = array(
                'label' => 'Subsite URL',
                'type' => 'text',
                'sanitize' => array('sanitize_url'),
                'validation' => array(
                    'required' => 'Subsite url is required!',
                    'url' => 'Subsite url should be valid!',
                    'https_url' => 'Subsite url should be valid and https!',
                )
            );
        }

        if (isset($_POST['mipl_wc_sync_hidden_api_field']) && $_POST['mipl_wc_sync_hidden_api_field'] == 'Manual') {
            $validation_fields['subsite_url'] = array(
                'label' => 'Subsite URL',
                'type' => 'text',
                'sanitize' => array('sanitize_url'),
                'validation' => array(
                    'required' => 'Subsite url is required!',
                    'url' => 'Subsite url should be valid!',
                )
            );

            $validation_fields['subsite_key'] = array(
                'label' => 'Subsite Consumer Key',
                'type' => 'text',
                'sanitize' => array('sanitize_text_field'),
                'validation' => array(
                    'required' => 'Subsite consumer key is required!',
                    'limit' => '43',
                    'limit_msg' => 'Subsite consumer key should be 43 Characters!',
                    'regex' => "/^[a-zA-Z-0-9_ ]*$/",
                    'regex_msg' => 'Subsite consumer key is not valid!'
                ),
            );
    
            $validation_fields['subsite_secret'] = array(
                'label' => 'Subsite Consumer Secret',
                'type' => 'text',
                'sanitize' => array('sanitize_text_field'),
                'validation' => array(
                    'required' => 'Subsite consumer secret is required!',
                    'limit' => '43',
                    'limit_msg' => 'Subsite consumer secret should be 43 Characters!',
                    'regex' => "/^[a-zA-Z-0-9_ ]*$/",
                    'regex_msg' => 'Subsite consumer secret is not valid'
                ),
            );
        }

        // $validation_fields['current_site_key'] = array(
        //     'label' => 'Current Consumer Key',
        //     'type' => 'text',
        //     'sanitize' => array('sanitize_text_field'),
        //     'validation' => array(
        //         'required' => 'Current site consumer key is required!',
        //         'limit' => '43',
        //         'limit_msg' => 'Current site consumer key should be 43 Characters!',
        //         'regex' => "/^[a-zA-Z-0-9_ ]*$/",
        //         'regex_msg' => 'Current site consumer key is not valid!'
        //     ),
        // );

        // $validation_fields['current_site_secret'] = array(
        //     'label' => 'Current Consumer Secret',
        //     'type' => 'text',
        //     'sanitize' => array('sanitize_text_field'),
        //     'validation' => array(
        //         'required' => 'Current site consumer secret is required!',
        //         'limit' => '43',
        //         'limit_msg' => 'Current site consumer secret should be 43 Characters!',
        //         'regex' => "/^[a-zA-Z-0-9_ ]*$/",
        //         'regex_msg' => 'Current site consumer secret is not valid'
        //     ),
        // );

        // $validation_fields['sync_items'] = array(
        //     'label' => "Synchronization Options",
        //     'type' => 'checkbox',
        //     'values' => $sync_options,
        //     'validation' => array('in_values' => 'Synchronization options should be valid!'),
        //     'sanitize' => array('sanitize_text_field'),
        // );


        $default_fields = mipl_wc_sync_get_default_settings();
 
        foreach($default_fields as $default_key=>$default_value){

            if($default_key == 'product_sync_details'){
                $validation_fields['sync_items']['product_sync_details'] = array(
                    'label' => "Product Sync Details",
                    'values' => ['all','particular'],
                    'type' => 'select',
                    'validation' => array('required' => 'Product sync details is required!',
                    'in_values' => 'Product sync details should be valid!'),
                    'sanitize' => array('sanitize_text_field'),
                );
            }
            elseif($default_key == 'product_sync_include_details'){
                $validation_fields['sync_items']['product_sync_include_details'] = array(
                    'label' => "Product Include Sync Details",
                    'values' => ["title","sku","price","description","short_description","images", "attributes", "categories", "variations", "stock", "upsells", "crosssells","tags","shipping_class"],
                    'type' => 'select',
                    'depend' => array('field' => 'product_sync_details', 'value' => 'particular'),
                    'validation' => array('in_values' => 'Product sync Include details should be valid!'),
                    'sanitize' => array('sanitize_text_field'),
                );
            }elseif($default_key == 'product_sync_exclude_details'){
                $validation_fields['sync_items']['product_sync_exclude_details'] = array(
                    'label' => "Product Exclude Sync Details",
                    'values' => ["title","sku","price","description","short_description","images", "attributes", "categories", "variations", "stock", "upsells", "crosssells","tags","shipping_class"],
                    'type' => 'select',
                    'depend' => array('field' => 'product_sync_details', 'value' => 'all'),
                    'validation' => array('in_values' => 'Product sync Exclude details should be valid!'),
                    'sanitize' => array('sanitize_text_field'),
                );
            }elseif($default_key == 'product_sync_filter'){
                $validation_fields['product_sync_filter'] = array(
                    'label' => "Product Sync",
                    'values' => ['product_sync_auto_main_to_sub','product_sync_sub_to_main'],
                    'type' => 'select',
                    'validation' => array('in_values' => 'Product sync should be valid!'),
                    'sanitize' => array('sanitize_text_field'),
                );
            }else{
                $validation_fields['sync_items'][$default_key] = array(
                    'label' => "Synchronization Options",
                    'type' => 'checkbox',
                    'values' => array('1'),
                    'validation' => array('in_values' => 'Synchronization options should be valid!')
                );
            }
        }

        $validation_fields['enable_log'] = array(
            'label' => "Enable log",
            'values' => array('1'),
            'type' => 'checkbox',
            'validation' => array('in_values' => 'Enable log should be valid!'),
            'sanitize' => array('sanitize_text_field')
        );

        $validation_fields['request_connection_timeout'] = array(
            'label' => 'Request timeout',
            'type' => 'number',
            'sanitize' => array('sanitize_text_field'),
            'validation' => array(
                'required' => 'Request timeout is required!',
            ),
        );

        $validation_fields['scheduled_time'] = array(
            'label' => 'Scheduled Time',
            'type' => 'select',
            'sanitize' => array('sanitize_text_field'),
            'validation' => array(
                'required' => 'Scheduled Time should be valid!',
            ),
        );

        $validation_fields['allow_unsafe_url'] = array(
            'label' => "Allow unsafe url",
            'values' => array('1'),
            'type' => 'checkbox',
            'validation' => array('in_values' => 'Allow unsafe url should be valid!'),
            'sanitize' => array('sanitize_text_field')
        );

        $validation_fields['product_batch'] = array(
            'label'    => 'Product Batch',
            'type'     => 'number',
            'sanitize' => array('sanitize_text_field'),
            'validation' => array(
                'required' => 'Product Batch is required!',
            ),
        );

        $validation_fields['order_batch'] = array(
            'label'    => 'Order Batch',
            'type'     => 'number',
            'sanitize' => array('sanitize_text_field'),
            'validation' => array(
                'required' => 'Order Batch is required!',
            ),
        );

        $validation_fields['variation_batch'] = array(
            'label'    => 'Variation Batch',
            'type'     => 'number',
            'sanitize' => array('sanitize_text_field'),
            'validation' => array(
                'required' => 'Variation Batch is required!',
            ),
        );

        if (isset($_POST['mipl_wc_sync_save_setting_url_flag']) && $_POST['mipl_wc_sync_save_setting_url_flag'] == '1') {
            unset($validation_fields['subsite_url']);
        }

        $check_saved_settings = array();
        $check_saved_settings = get_option('_mipl_wc_sync_settings', true);
        if (!empty($check_saved_settings)) {
            $check_saved_settings = json_decode($check_saved_settings, true);
        }

        $saved_key_array = ['subsite_key', 'subsite_secret'];
        foreach ($saved_key_array as $api_key) {
            if (isset($check_saved_settings[$api_key]) && !empty($check_saved_settings[$api_key])) {
                unset($validation_fields[$api_key]);
            }
        }

        $sync_settings_post_data = filter_input(INPUT_POST, 'mipl_wc_sync_settings', FILTER_DEFAULT, FILTER_REQUIRE_ARRAY);

        foreach ($sync_settings_post_data as $post_key => $post_value) {
 
            if (is_array($post_value)) {

                $keys = array_keys($post_value);
                $keys = array_map('sanitize_key', $keys);

                $values = array_values($post_value);
                // $values = array_map('sanitize_text_field', $values);
                $post_data[$post_key] = array_combine($keys, $values);

            } else {
                $post_data[$post_key] = sanitize_text_field($post_value);
            }
        }
  
        $validation_obj = new MIPL_WC_Sync_Input_Validation($validation_fields, $post_data);

        $validation_obj->validate();
        $config_errors = $validation_obj->get_errors();
        $valid_data = $validation_obj->get_valid_data();

        $home_url = home_url('/');
        $parsed_url = wp_parse_url($home_url);
        $remove_protocol = $parsed_url['host'] . $parsed_url['path'];

        $site_remove_protocol = "";
        if (isset($valid_data['subsite_url']) && !empty($valid_data['subsite_url'])) {
            $site_url = trim(sanitize_url($valid_data['subsite_url']), '/') . '/';
            $site_parsed_url = wp_parse_url($site_url);
            $site_remove_protocol = $site_parsed_url['host'] . $site_parsed_url['path'];
        }

        if ($remove_protocol == $site_remove_protocol) {
            echo wp_json_encode(['status' => 'error', 'error_message' => __("The subsite URL should differ from the main/current site's URL.","mipl-wc-multisite-sync")]);
            die();
        }

        $review_setting = get_option('_mipl_wc_sync_review_setting');

        $subsite_details = mipl_wc_sync_fetch_single_site_details('subsite');

        // Save sync settings
        $default_fields = mipl_wc_sync_get_default_settings();

        $sync_item_data = [];

        if(isset($valid_data['sync_items'])){
            
            $sync_item_data = $valid_data['sync_items'];
            
            if(isset($sync_item_data['product_sync_filter'])){
                 if($sync_item_data['product_sync_filter'] == 'product_sync_auto_main_to_sub'){
                    $sync_item_data['product_sync_auto_main_to_sub'] = 1;
                }

                if($sync_item_data['product_sync_filter'] == 'product_sync_sub_to_main'){
                    $sync_item_data['product_sync_sub_to_main'] = 1;
                }
            }

            $valid_data['sync_items'] = $sync_item_data;

        }

        // if (isset($valid_data['sync_items']) && (in_array('product-reviews-sub-to-main', $valid_data['sync_items'])) && (empty($review_setting))) {
        //     update_option('_mipl_wc_sync_subsite_api_status', '');
        //     $this->create_client_site_webhook();
        //     update_option('_mipl_wc_sync_review_setting', 1);
        // }

        $saved_settings = get_option('_mipl_wc_sync_settings');

        if (!empty($saved_settings)) {
            $saved_settings = json_decode($saved_settings, true);
        }

        if (empty($saved_settings)) {
            $saved_settings = array();
        }

        $saved_key_array = ['subsite_key', 'subsite_secret'];
        foreach ($saved_key_array as $api_key) {
            if (isset($valid_data[$api_key]) && !empty($valid_data[$api_key])) {
                $valid_data[$api_key] = base64_encode($valid_data[$api_key]);
            }
        }

        if (isset($config_errors['subsite_url']) && isset($saved_settings['subsite_url']) && !empty($saved_settings['subsite_url'])) {
            $saved_settings['subsite_url'] = '';
        }
        $settings = array_replace($saved_settings, $valid_data);
        $encoded_settings = wp_json_encode($settings);

        update_option('_mipl_wc_sync_settings', $encoded_settings);

        $current_api_prefix = get_option('_mipl_wc_sync_current_site_api_prefix');
        if (empty($current_api_prefix)) {
            mipl_wc_sync_fetch_current_site_api_prefix();
        }

        $client_api_prefix = get_option('_mipl_wc_sync_subsite_api_prefix');
        if (empty($client_api_prefix) && (isset($settings['subsite_url']) && !empty($settings['subsite_url'])) && (isset($settings['subsite_key']) && !empty($settings['subsite_key'])) && (isset($settings['subsite_secret']) && !empty($settings['subsite_secret']))) {
            mipl_wc_sync_fetch_client_site_api_prefix($settings['subsite_url']);
        }

        if (empty($config_errors)) {
            //$this->create_current_site_webhook();
            $this->create_client_site_webhook();
        }

        do_action('mipl_wc_sync_save_sku_settings');

        if (!empty($config_errors)) {
            echo wp_json_encode(['status' => 'error', 'error_message' => implode('<br>', $config_errors)]);
            die();
        } else {
            echo wp_json_encode(['status' => 'success', 'success_message' => __('Successfully saved',"mipl-wc-multisite-sync")]);
            die();
        }
    }
    
    // Remove  mainsite webhook
    function remove_mainsite_webhook(){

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

    }


    // Save client settings 
    function save_client_settings() {

        //check current site ssl and allow unsafe code
        $saved_settings = get_option('_mipl_wc_sync_settings');

        if(!empty($saved_settings)){
            $saved_settings = json_decode($saved_settings, true);
        }else{
            $saved_settings = array();
        }

        $home_url = home_url('/');
        $parsed_url = wp_parse_url($home_url);
        $remove_protocol = $parsed_url['host'] . $parsed_url['path'];

        $get_subsite_url = filter_input(INPUT_GET, 'subsite_url', FILTER_DEFAULT);

        $site_remove_protocol = "";
        if (!empty($get_subsite_url)) {
            $site_url = trim(sanitize_url($get_subsite_url), '/') . '/';
            $site_parsed_url = wp_parse_url($site_url);
            $site_remove_protocol = $site_parsed_url['host'] . $site_parsed_url['path'];
        }

        if ($remove_protocol == $site_remove_protocol) {

            $saved_settings = get_option('_mipl_wc_sync_settings');
            if (!empty($saved_settings)) {
                $saved_settings = json_decode($saved_settings, true);
            }
            $saved_settings['subsite_url'] = '';
            $settings = wp_json_encode($saved_settings);
            update_option('_mipl_wc_sync_settings', $settings);

            echo wp_json_encode(['status' => 'error', 'error_message' => __("The subsite URL should differ from the main/current site's URL.","mipl-wc-multisite-sync")]);
            die();
        }

        $validation_fields['subsite_url'] = array(
            'label' => 'Subsite URL',
            'type' => 'text',
            'sanitize' => array('sanitize_url'),
            'validation' => array(
                'required' => 'Subsite url is required!',
                'https_url' => 'Subsite url should be valid and https!',
            )
        );

        $post_data = [
            'subsite_url' => sanitize_url($get_subsite_url)
        ];

        $validation_obj = new MIPL_WC_Sync_Input_Validation($validation_fields, $post_data);

        $validation_obj->validate();
        $config_errors = $validation_obj->get_errors();
        $valid_data = $validation_obj->get_valid_data();

        if (!empty($config_errors)) {
            echo wp_json_encode(['status' => 'error', 'error_message' => implode('<br>', $config_errors)]);
            die();
        }

        if (!isset($valid_data['subsite_url'])) {
            echo wp_json_encode(['status' => 'error', 'error_message' => __('Invalid subsite URL!',"mipl-wc-multisite-sync")]);
            die();
        }
        
        $client_url = trim($valid_data['subsite_url'], '/') . '/';

        // chcek verfy ssl

        $ssl_message = __('Please enable SSL/HTTPS to connect to the subsite, or manually configure it to use a non-SSL/HTTP connection.', "mipl-wc-multisite-sync");

        if (!is_ssl()){
            echo wp_json_encode(['status' => 'error', 'error_message' => $ssl_message]);
            die();
        }

        $ssl_error_message = __('The current/sub site does not have a valid SSL certificate. Please enable the "Allow unsafe URL (HTTP/Non-SSL)" option in the "Misc" settings, <br>and install the <a href="https://store.mulika.in/downloads/mipl-wp-allow-unsafe-ssl.zip" target="_blank">"MIPL WP Allow Unsafe SSL"</a> plugin on the subsite. (Only for testing purpose!)', "mipl-wc-multisite-sync");

        $ssl_response = mipl_wc_sync_check_verify_ssl_url(home_url('/?is_unsafe_url=1'));
        if(!$ssl_response){
            $allowed = mipl_wc_sync_check_unsafe_allowed($client_url);
            if( !$allowed ){
                echo wp_json_encode(['status' => 'error', 'error_message' => $ssl_error_message]);
                die();
            }
        }

        $ssl_response = mipl_wc_sync_check_verify_ssl_url($client_url);
        if(!$ssl_response){
            echo wp_json_encode(['status' => 'error', 'error_message' => $ssl_error_message]);
            die();
        }

        $request_saved_time = mipl_wc_sync_fetch_saved_request_timeout();
        $rest_route = wp_remote_get($client_url . '?rest_route=/', array('timeout' => $request_saved_time, 'sslverify' => false));
        $rest_route = (array) $rest_route;

        if (isset($rest_route['body'])) {
            $rest_route = $rest_route['body'];
            $rest_route = json_decode($rest_route, true);
        }

        if (json_last_error() !== JSON_ERROR_NONE) {
            echo wp_json_encode(['status' => 'error', 'error_message' => __('Incorrect data!',"mipl-wc-multisite-sync")]);
            die();
        }

        if (!empty($rest_route) && (isset($rest_route['errors']))) {
            $errors = $rest_route['errors']['http_request_failed'];
            echo wp_json_encode(['status' => 'error', 'error_message' => implode('<br>', $errors)]);
            die();
        }

        if (empty($rest_route['routes']['/wc/v3'])) {
            echo wp_json_encode(['status' => 'error', 'error_message' => __('The Woocommerce plugin is not installed on the subsite!',"mipl-wc-multisite-sync")]);
            die();
        }


        $client_site_prefix = "";
        if (!empty($rest_route) && (isset($rest_route['home'])) && isset($rest_route['routes'])) {
            $home_url = $rest_route['home'];
            $resp_url = $rest_route['routes']['/']['_links']['self'][0]['href'];
            $api_prefix = str_replace($home_url, '', $resp_url);
            $client_site_prefix = sanitize_text_field(trim($api_prefix, '/'));
        }

        if ($client_site_prefix == "index.php?rest_route=") {
            echo wp_json_encode(['status' => 'error', 'error_message' => __('Plain parmalink will not work!',"mipl-wc-multisite-sync")]);
            die();
        }

        $saved_settings = get_option('_mipl_wc_sync_settings');
        if (!empty($saved_settings)) {
            $saved_settings = json_decode($saved_settings, true);
        }else{
            $saved_settings = array();
        }

        $settings = array_replace($saved_settings, $valid_data);
        $settings = wp_json_encode($settings);
        update_option('_mipl_wc_sync_settings', $settings);

        $user_id = get_current_user_id();
        $store_url = $client_url;
        $current_url = trim(home_url(), '/') . '/';
        $client_rest_url = $current_url . '?rest_route=/mipl-wc-sync/v1/wc_auth_subsite_callback_url';
        $endpoint = 'wc-auth/v1/authorize';

        $home_url_arr = wp_parse_url($store_url);
        $app_name = 'MIPL-WC-SYNC: ' . strtoupper($home_url_arr['host'] . $home_url_arr['path']);

        $params = [
            'app_name' => $app_name,
            'scope' => 'read_write',
            'user_id' => $user_id,
            'return_url' => admin_url() . 'admin.php?page=mipl-wc-sync-settings',
            'callback_url' => $client_rest_url
        ];

        $query_string = http_build_query($params);
        $url = $store_url . $endpoint . '?' . $query_string;

        if ($url) {
            echo wp_json_encode(['status' => 'success', 'success_message' => $url]);
        }

        die();
    }

    // Client auth callback function
    function wc_auth_client_callback_url($request) {

        $post_data = $request->get_json_params();
        $site_consumer_key = $post_data['consumer_key'];
        $site_consumer_sceret = $post_data['consumer_secret'];

        $saved_settings = array();
        $api_data = array();

        $saved_settings = get_option('_mipl_wc_sync_settings');

        if (!empty($saved_settings)) {
            $saved_settings = json_decode($saved_settings, true);
        }

        if (isset($site_consumer_key)) {
            $api_data['subsite_key'] = base64_encode($site_consumer_key);
        }

        if (isset($site_consumer_sceret)) {
            $api_data['subsite_secret'] = base64_encode($site_consumer_sceret);
        }

        $settings = array_replace($saved_settings, $api_data);
        $settings = wp_json_encode($settings);
        update_option('_mipl_wc_sync_settings', $settings);

        if (isset($saved_settings['subsite_url']) && !empty($saved_settings['subsite_url'])) {

            // Fetch client site prefix
            mipl_wc_sync_fetch_client_site_api_prefix($saved_settings['subsite_url']);

            // create client site webhook
            $this->create_client_site_webhook();
        }
        die();
    }


    function create_client_site_webhook() {

        // $subsite_api_verified = get_option('_mipl_wc_sync_subsite_api_status'); 
        // if ($subsite_api_verified == 1) { 
        //     return false; 
        // }

        $secret_key = get_option('_mipl_wc_sync_secret_key');
        if (empty($secret_key)) {
            $random_string = mipl_wc_sync_random_strings(64);
            $encoded_key   = base64_encode($random_string);
            update_option('_mipl_wc_sync_secret_key', sanitize_text_field($encoded_key));
            $secret_key = $encoded_key;
        }
        $decoded_secret = base64_decode($secret_key, true);

        $target_delivery_url = home_url('/') . '?rest_route=/mipl-wc-sync/v1/webhook';

        $customer_setting = mipl_wc_sync_get_sync_setting('customer_subsite_to_main');
        $order_setting    = mipl_wc_sync_get_sync_setting('order_subsite_to_mainsite');
        $product_setting  = mipl_wc_sync_get_sync_setting('product_sync_main_to_sub');
        $product_filter   = mipl_wc_sync_get_sync_setting('product_sync_sub_to_main');

        $product_flag = ($product_setting == "1" && $product_filter == "1");

        $map = [
            'product' => [
                'enabled' => $product_flag,
                'topics'  => [
                    // 'mipl_wc_sync_product.created',
                    'mipl_wc_sync_product.updated',
                    'mipl_wc_sync_product.deleted',
                    'mipl_wc_sync_product.restored',
                ]
            ],
            'order' => [
                'enabled' => !empty($order_setting),
                'topics'  => [
                    'mipl_wc_sync_order.created',
                    'mipl_wc_sync_order.updated',
                    'mipl_wc_sync_order.deleted',
                ]
            ],
            'customer' => [
                'enabled' => !empty($customer_setting),
                'topics'  => [
                    'mipl_wc_sync_customer.created',
                    'mipl_wc_sync_customer.updated',
                    'mipl_wc_sync_customer.deleted'
                ]
            ]
        ];

        try {
            $client = $this->fetch_client('subsite');
            if (!is_object($client) || empty((array) $client)) {
                return;
            }

            $existing_hooks = $client->get('webhooks', ['per_page' => 100]);

            $webhook_topics = array_merge(
                $map['product']['topics'],
                $map['order']['topics'],
                $map['customer']['topics']
            );

            $webhooks_map = array_fill_keys($webhook_topics, '');
            $batch_create = [];
            $batch_update = [];
            $batch_delete = [];
            $batch_create_status = [];

            $parsed_target = wp_parse_url($target_delivery_url);
            $normalized_target = rtrim(
                $parsed_target['host']
                . (!empty($parsed_target['port']) ? ':' . $parsed_target['port'] : '')
                . ($parsed_target['path'] ?? '')
                . (!empty($parsed_target['query']) ? '?' . $parsed_target['query'] : ''),
                '/'
            );

            foreach ($existing_hooks as $hook) {
                if (empty($hook->delivery_url)) continue;

                $parsed = wp_parse_url($hook->delivery_url);
                if (empty($parsed['host']) || empty($parsed['path'])) continue;

                $delivery_url = rtrim(
                    $parsed['host']
                    . (!empty($parsed['port']) ? ':' . $parsed['port'] : '')
                    . $parsed['path']
                    . (!empty($parsed['query']) ? '?' . $parsed['query'] : ''),
                    '/'
                );

                if ($delivery_url == $normalized_target) {
                    if (isset($webhooks_map[$hook->name])) {
                        $webhooks_map[$hook->name] = [
                            'webhook_id'   => $hook->id,
                            'delivery_url' => $hook->delivery_url,
                            'status'       => $hook->status,
                        ];
                    }
                } elseif (strpos($hook->name, 'mipl_wc_sync_') !== false) {
                    $batch_delete[] = ['id' => $hook->id];
                }
            }

            foreach ($webhooks_map as $name => $info) {
                $topic_parts = explode("_", $name, 4);
                $topic       = $topic_parts[3] ?? '';

                $new_status = 'disabled';
                foreach ($map as $group) {
                    if (in_array($name, $group['topics'], true)) {
                        $new_status = $group['enabled'] ? 'active' : 'disabled';
                        break;
                    }
                }

                $data = [
                    'name'         => $name,
                    'topic'        => $topic,
                    'delivery_url' => $target_delivery_url,
                    'secret'       => $decoded_secret,
                ];

                if (empty($info)) {
                    $batch_create[] = $data;
                    $batch_create_status[$name] = $new_status;
                } else {
                    $data['id'] = $info['webhook_id'];
                    if ($info['status'] != $new_status || $data['delivery_url'] != $info['delivery_url']) {
                        $batch_update[] = array_merge($data, ['status' => $new_status]);
                    }
                }
            }

            if (!empty($batch_create) || !empty($batch_update) || !empty($batch_delete)) {
                $batch_result = $client->post('webhooks/batch', [
                    'create' => $batch_create,
                    'update' => $batch_update,
                    'delete' => wp_list_pluck($batch_delete, 'id'),
                ]);

                $adjust_updates = [];
                if (!empty($batch_result->create)) {
                    foreach ($batch_result->create as $created) {
                        $desired_status = $batch_create_status[$created->name] ?? 'active';
                        if ($created->status !== $desired_status) {
                            $adjust_updates[] = [
                                'id' => $created->id,
                                'status' => $desired_status,
                            ];
                        }

                        mipl_wc_sync_save_log([
                            'time'         => current_time('Y-m-d h:i:s'),
                            'type'         => 'Webhook',
                            'id'           => '',
                            'reference-id' => $created->id ?? '',
                            'site-from'    => 'Mainsite',
                            'site-to'      => 'Subsite',
                            'message'      => "Webhook created! Status: " . $desired_status . " | Topic: " . ucwords($created->topic ?? ''),
                            'status'       => isset($created->error) ? 'Failed' : 'Success',
                        ]);
                    }
                }

                if (!empty($batch_result->update)) {
                    foreach ($batch_result->update as $updated) {
                        mipl_wc_sync_save_log([
                            'time'         => current_time('Y-m-d h:i:s'),
                            'type'         => 'Webhook',
                            'id'           => '',
                            'reference-id' => $updated->id ?? '',
                            'site-from'    => 'Mainsite',
                            'site-to'      => 'Subsite',
                            'message'      => "Webhook updated! Status: " . ($updated->status ?? 'active') . " | Topic: " . ucwords($updated->topic ?? ''),
                            'status'       => isset($updated->error) ? 'Failed' : 'Success',
                        ]);
                    }
                }

                if (!empty($adjust_updates)) {
                    $client->post('webhooks/batch', ['update' => $adjust_updates]);
                }

                if (!empty($batch_delete)) {
                    foreach ($batch_delete as $deleted) {
                        mipl_wc_sync_save_log([
                            'time'         => current_time('Y-m-d h:i:s'),
                            'type'         => 'Webhook',
                            'id'           => '',
                            'reference-id' => $deleted['id'],
                            'site-from'    => 'Mainsite',
                            'site-to'      => 'Subsite',
                            'message'      => "Webhook deleted! ID: {$deleted['id']}",
                            'status'       => 'Success',
                        ]);
                    }
                }
            }

            update_option('_mipl_wc_sync_subsite_api_status', 1);

        } catch (\Throwable $e) {
            $error_message = mipl_wc_sync_get_error_message($e);
            mipl_wc_sync_save_log([
                'time'         => current_time('Y-m-d h:i:s'),
                'type'         => 'Webhook',
                'id'           => '',
                'reference-id' => '',
                'site-from'    => 'Mainsite',
                'site-to'      => 'Subsite',
                'message'      => "Webhook create/update failed!<br>Webhook Error: {$error_message}",
                'status'       => 'Failed',
            ]);

            $this->error['subsite'][] = $error_message;
        }
    }


    // Reset client site Api Keys
    function reset_site_keys() {

        try {
            $client = $this->fetch_client('subsite');
            $hooks = $client->get('webhooks', ['per_page' => 100]);

            $webhooks = [
                // 'mipl_wc_sync_product.created'   => '',
                'mipl_wc_sync-order.created'    => '',
                'mipl_wc_sync-order.updated'    => '',
                'mipl_wc_sync-order.deleted'    => '',
                'mipl_wc_sync-customer.created' => '',
                'mipl_wc_sync-customer.updated' => '',
                'mipl_wc_sync-customer.deleted' => '',
                'mipl_wc_sync-product.deleted'  => '',
                'mipl_wc_sync-product.restored' => '',
                'mipl_wc_sync-product.updated'  => '',
            ];

            foreach ($hooks as $hook) {
                $hook_name = trim($hook->name); 
                $hook_name_normalized = str_replace('_', '-', strtolower($hook_name));

                foreach ($webhooks as $key => $value) {
                    $key_normalized = str_replace('_', '-', strtolower($key));
                    if ($hook_name_normalized == $key_normalized) {
                        $webhooks[$key] = $hook->id;
                        break;
                    }
                }
            }

            $delete_ids = array_filter($webhooks);

            if (!empty($delete_ids)) {
                $batch_result = $client->post('webhooks/batch', ['delete' => array_values($delete_ids)]);

                foreach ($delete_ids as $name => $id) {
                    $topic = explode("-", $name)[1] ?? '';
                    mipl_wc_sync_save_log([
                        'time'         => current_time('Y-m-d h:i:s'),
                        'type'         => 'Webhook',
                        'id'           => '',
                        'reference-id' => $id,
                        'site-from'    => 'Mainsite',
                        'site-to'      => 'Subsite',
                        'message'      => "Webhook deleted! Topic: " . ucwords($topic),
                        'status'       => 'Success',
                    ]);
                }
            }

        } catch (\Throwable $e) {
            $this->error['subsite'] =mipl_wc_sync_get_error_message($e);

            $csv_array = [
                'time'         => current_time('Y-m-d h:i:s'),
                'type'         => 'Webhook',
                'id'           => '',
                'reference-id' => '',
                'site-from'    => 'Mainsite',
                'site-to'      => 'Subsite',
                'message'      => "Please check following things *Check API keys access read/write *Save permalinks of subsite *Re-save Synchronization settings",
                'status'       => 'Failed',
            ];

            mipl_wc_sync_save_log($csv_array);

            if ("JSON ERROR: Syntax error" == $e->getMessage()) {
                $site_url_exist = mipl_wc_sync_check_site_url();
                if (!$site_url_exist) {
                    $error_csv_array = [
                        'time'         => current_time('Y-m-d h:i:s'),
                        'type'         => 'Webhook',
                        'id'           => '',
                        'reference-id' => '',
                        'site-from'    => 'Mainsite',
                        'site-to'      => 'Subsite',
                        'message'      => "Please check following things *Check Requested URL is working or not  *Check Requested endpoint URL is working or not",
                        'status'       => 'Failed',
                    ];
                    mipl_wc_sync_save_log($error_csv_array);
                }
            }
        }

        // Reset options
        update_option('_mipl_wc_sync_subsite_api_status', '');
        $saved_settings = get_option('_mipl_wc_sync_settings');

        if (!empty($saved_settings)) {
            $saved_settings = json_decode($saved_settings, true);
        }

        $saved_settings['subsite_url']    = '';
        $saved_settings['subsite_key']    = '';
        $saved_settings['subsite_secret'] = '';

        update_option('_mipl_wc_sync_settings', wp_json_encode($saved_settings));
        update_option('_mipl_wc_sync_subsite_api_prefix', '');

        echo wp_json_encode([
            'status' => 'success',
            'success_message' => __('The API details have been successfully reset!', "mipl-wc-multisite-sync")
        ]);
        die();
    }


    // show reference details in metabox
    function mipl_wc_sync_status() {

        global $post;

        $post_name = filter_input(INPUT_GET, 'post', FILTER_DEFAULT);

        if (isset($post_name)) {
            $product_id = sanitize_text_field($post_name);
        }

        if (empty($product_id)) {
            return false;
        }

        $reference_details = get_post_meta($product_id, '_mipl_wc_sync_reference_details', true);

        if (!empty($reference_details)) {
            $reference_data = json_decode($reference_details,true);
            ?>
            <div class="mipl_wc_sync_ref_details">
                <ol style="margin:0px 0px 0px 10px;">
                    <?php
                    foreach ($reference_data as $ref_info) {
                        $delete = "";
                        $site_url = "";

                        if ($ref_info['status'] == 'deleted') {
                            $delete = "(Trashed)";
                        }

                        $ref_details = $ref_info['id'];
                        $this->product_ref_id = $ref_info['id'];
                        $url = get_edit_post_link($product_id) . "&sync_product_again=" . $product_id . "&ref_id=" . $ref_info['id'] . "&site=" . $ref_info['site'];

                        $saved_settings = get_option('_mipl_wc_sync_settings');

                        if (!empty($saved_settings)) {
                            $saved_settings = json_decode($saved_settings, true);
                        }

                        if (isset($saved_settings['subsite_url'])) {
                            $site_url = $saved_settings['subsite_url'];
                        }

                        $site_url = rtrim($site_url, '/');
                        $product_site_url = $site_url . '/wp-admin/post.php?post=' . $ref_info['id'] . '&action=edit';
                        $unsync_url = get_edit_post_link($product_id) . "&mi_product_unsync_id=" . $ref_info['id'];
                        ?>
                        
                        <li style="margin:0px;padding:5px 0px;">

                            <a href="<?php echo esc_url($product_site_url) ?>" target="_blank" class="mipl_wc_sync_link"><?php echo esc_html('Reference ID: ' . '#' . $ref_details); ?></a>

                            <a href="<?php echo esc_html($unsync_url); ?>" id="mipl_wc_sync_unsync" style="color:#d03f3f;margin-left:5px" onclick="return confirm('Do you want to Unsync/Delete?');"><?php esc_html_e("Unsync/Delete","mipl-wc-multisite-sync") ?></a>
                            
                            <div>
                                <?php 
                                if ($delete) { ?>
                                    <i style="color: #d03f3f;margin:0px 5px;word-break:break-all"><?php echo esc_html($delete) ?></i>
                                <?php }

                                if ($delete == "(Trashed)") {
                                    ?>
                                    <a href="<?php echo esc_html($url); ?>" class="mipl_wc_sync_restore" onclick="return confirm('Do you want to sync again?');"><?php esc_html_e("Restore & Sync","mipl-wc-multisite-sync"); ?></a>
                                    <?php
                                }?>
                            </div>

                        </li>
                        <?php
                    }
                    ?>
                </ol>
            </div>
            <?php
        }
        ?>
        <!-- Add button for sync -->
        <div class="mipl_wc_sync_buttons">
            <?php
            if ($post->post_type != 'product') {
                return;
            }

            $post_id = $post->ID;

            $disabled = "";
            $stock_message="";
            $title_message = "Sync product to subsite!";

            if (!empty($reference_details)) {
                $reference_data = json_decode($reference_details,true);
                foreach ($reference_data as $ref_info) {
                    if ($ref_info['status'] == 'deleted') {
                        $disabled = "disabled";
                        $url = "";
                        $stock_url = "";
                        $title_message = "The product needs restoration after being trashed!";
                        $stock_message = "The product needs restoration after being trashed!";
                    }
                }
            }

            //wp_nonce_field('mipl_wc_sync_save_setting');
            ?>

            <div class="mipl_wc_sync_product_and_stock_btn">

                <a data-product_id="<?php echo esc_html($post_id); ?>" class='button-primary product-sync-btn mipl_wc_sync_product_btn' <?php echo esc_attr($disabled); ?> title="<?php echo esc_html($title_message); ?>"><?php esc_html_e("Sync Product","mipl-wc-multisite-sync"); ?></a>

                <!-- New Code -->
                <?php

                $stock_btn_disable_flag = false;
                $product_data = wc_get_product($post_id);

                if (!empty($product_data)) {
                    $manage_stock = $product_data->get_manage_stock();

                    if ($manage_stock == true) {
                        $stock_btn_disable_flag = true;
                    }

                    // check variation product
                    $product_type = $product_data->get_type();
                    
                    if ($product_data && $product_data->is_type('variable')) {
                        $variation_ids = $product_data->get_children();
                        if (!empty($variation_ids)) {
                            foreach ($variation_ids as $variation_id) {
                                $variation = wc_get_product($variation_id);
                                if ($variation) {
                                    $var_manage_stock = $variation->get_manage_stock();
                                    if ($var_manage_stock === true) {
                                        $stock_btn_disable_flag = true;
                                    }
                                }
                            }
                        } 
                    }
                }

                $stock_btn_disabled = 'disabled';
                if ($stock_btn_disable_flag == true && empty($disabled)) {
                    $stock_btn_disabled = '';
                    $stock_message = "Sync only product stock to subsite!";
                }

                $product_details = get_post_meta($post_id, '_mipl_wc_sync_reference_details', true);
                if (!empty($product_details)) {
                    ?>   
                    <a  data-product_id="<?php echo esc_html($post_id); ?>" <?php echo esc_attr($stock_btn_disabled); ?> title="<?php echo esc_html($stock_message); ?>" class="button-primary product-sync-stock-only-btn mipl_wc_sync_stock_btn"><?php esc_html_e("Sync Stock","mipl-wc-multisite-sync"); ?></a>

                    <?php
                }
                ?>
                </div> 
        </div>
        <?php
    }

    // Display log file content
    function display_log_content() {

        $file_name = filter_input(INPUT_GET, 'log-file', FILTER_DEFAULT);

        if (empty($file_name)) {
            die();
        }

        $file_name = sanitize_file_name($file_name);

        $upload_dir = wp_upload_dir();
        $file = $upload_dir['basedir'].'/mipl-wc-sync-multisite/logs/'.basename($file_name).'.csv';
        
        $mine_type = array("text/csv","text/plain");

        if( $file == 'null' || (!in_array(mime_content_type($file),$mine_type)) ){ 
            die();
        }

        $file_content = mipl_wc_sync_get_file_content($file);
        $log_contents = explode("\n", $file_content);

        $log_content = array();
        $log_heading = array();
        ?>
        <table class='mipl_wc_sync_table_content'>
            <?php
            if (file_exists($file)) {

                $log_heading = $log_contents[0];
                unset($log_contents[0]);

                ?>
                <tr>
                    <?php
                    if(!empty($log_heading)){

                        $log_heading = array_map('trim', explode(',', str_replace('"', '', $log_heading)));

                        $log_heading[4] = "Site from &#11157; to";
                        unset($log_heading[5]);
      
                        foreach ($log_heading as $heading) {
                            echo wp_kses_post('<th>'.$heading.'</th>');
                        }
                    }
                    ?>
                </tr>
                <?php
    
                $log_contents = array_reverse($log_contents);
                foreach($log_contents as $key => $log_row){

                    if( empty($log_row) ){ continue; }

                    $log_row = str_getcsv($log_row, ',', '"', '\\');

                    $log_row[4] = (isset($log_row[4]) ? $log_row[4] : '') . " &#11157; " . (isset($log_row[5]) ? $log_row[5] : '');
                    unset($log_row[5]);

                    ?>
                    <tr><?php
                    foreach ($log_row as $data) {
                        if ($data == "Failed") {
                            $class = "mipl_wc_sync_failed_class";
                        } elseif ($data == "Success") {
                            $class = "mipl_wc_sync_success_class";
                        } else {
                            $class = "";
                        }
                        echo wp_kses_post('<td class="'.$class.'">'.$data.'</td>');
                    }
                    ?></tr><?php                  

                }

            }
            ?>
        </table>
        <?php
        die();
    }


    // Add buttons in log tab
    function add_buttons() {
     
        $file_name = filter_input(INPUT_GET, 'log-file', FILTER_DEFAULT);
    
        if (!empty($file_name)) {

            $file_name = sanitize_file_name($file_name);
            $file_name = str_replace('.csv', '', $file_name);
    
            $nonce = wp_create_nonce('mipl_wc_sync_download_log');
            ?>
    
            <script type="text/javascript">
                var nonce_val = '<?php echo esc_js($nonce); ?>';
            </script>
    
            <a href="<?php echo esc_html('./?miaction=' . 'mipl_wc_sync_download_log' . '&download_log=' . $file_name.'&_wpnonce='.$nonce) ?>" class="mipl_wc_sync_download_button"><?php esc_html_e("Download","mipl-wc-multisite-sync"); ?></a>
    
            <a href="#" class="mipl_wc_sync_delete_button" onclick="confirm_message('<?php echo esc_js($file_name); ?>');">
                <?php esc_html_e("Delete", "mipl-wc-multisite-sync"); ?>
            </a>
    
            <?php
        }
    
        die();
    }

    // Delete log file
    function delete_log_file() {

        $mi_nonce = "";
        if ( isset( $_REQUEST['_wpnonce'] ) ) {
            $mi_nonce = sanitize_text_field(wp_unslash( $_REQUEST['_wpnonce'] ));
        }

        $nonce_verify=  wp_verify_nonce($mi_nonce, 'mipl_wc_sync_save_setting');

        if(!$nonce_verify){
            die();
        }

        if (!current_user_can('administrator')) { die(); }

        $logfile_name = filter_input(INPUT_GET, 'delete-log-file', FILTER_DEFAULT);

        $logfile_name = sanitize_file_name($logfile_name);
     
        $upload_dir = wp_upload_dir();
        $file = $upload_dir['basedir'] . '/mipl-wc-sync-multisite/logs/'.basename($logfile_name).'.csv';

        $mine_type = array("text/csv","text/plain");

        if(!in_array(mime_content_type($file),$mine_type)){ 
            die();
        }

        if (wp_delete_file($file)) {
            echo wp_json_encode(['status' => 'success', 'success_message' => __('Successfully deleted',"mipl-wc-multisite-sync")]);
        } else {
            echo wp_json_encode(['status' => 'error', 'error_message' => __('Not deleted',"mipl-wc-multisite-sync")]);
        }

        die();

    }

    // Download log csv file
    function download_log() {
    
        $mi_nonce = "";
        if ( isset( $_REQUEST['_wpnonce'] ) ) {
            $mi_nonce = sanitize_text_field(wp_unslash( $_REQUEST['_wpnonce'] ));
        }

        $nonce_verify=  wp_verify_nonce($mi_nonce, 'mipl_wc_sync_download_log');
        if(!$nonce_verify){
            die();
        }

        if (!current_user_can('administrator')) { die(); }
        
        $file_name = filter_input(INPUT_GET, 'download_log', FILTER_DEFAULT);

        $file_name = sanitize_file_name($file_name);

        $upload_dir = wp_upload_dir();
        $fileurl = $upload_dir['basedir'].'/mipl-wc-sync-multisite/logs/'.basename($file_name).'.csv';
        
        $mine_type = array("text/csv","text/plain");

        if(!in_array(mime_content_type($fileurl),$mine_type)){ 
            die();
        }
        
        header('Content-Description: File Transfer');
        header('Content-Type: application/csv');
        header('Content-Disposition: attachment; filename='.$file_name.'.csv');
        
        echo wp_kses_data(mipl_wc_sync_get_file_content($fileurl));

        die();

    }

    // Auto deletion log 
    function mipl_wc_sync_auto_delete_logs() {

        $current_date = current_time("timestamp");
        $previous_date = strtotime('-7 days', $current_date);

        $upload_dir = wp_upload_dir();

        $dirname = $upload_dir['basedir'] . '/' . 'mipl-wc-sync-multisite/logs';
        if (file_exists($dirname)) {
            $log_file_name = array_diff(scandir($dirname, SCANDIR_SORT_DESCENDING), array('..', '.'));
        }

        if (empty($log_file_name)) {
            return false;
        }

        foreach ($log_file_name as $file_name) {

            $file_path = pathinfo($file_name);
            $file_created_date = strtotime(str_replace('logs-', '', $file_path['filename']));

            if ($previous_date >= $file_created_date) {
                $file = $upload_dir['basedir'] . '/' . 'mipl-wc-sync-multisite/logs/' . $file_name;
                wp_delete_file($file);
            }
        }
    }

    // Delete order automatically logs before 24 hours
    function mipl_wc_sync_order_delete_logs() {

        $current_time = current_time("timestamp");
        $previous_time = strtotime('-24 hours', $current_time);

        $upload_dir = wp_upload_dir();
        $dirname = $upload_dir['basedir'] . '/mipl-wc-sync-multisite/order-logs';

        if (file_exists($dirname)) {
            $order_filenames = array_diff(scandir($dirname, SCANDIR_SORT_DESCENDING), array('..', '.'));
        }

        if (empty($order_filenames)) {
            return false;
        }

        foreach ($order_filenames as $filename) {

            $filetime = filemtime($dirname . '/' . $filename);

            if ($previous_time > $filetime) {
                wp_delete_file($dirname . '/' . $filename);
            }
        }
    }

    // Disabled mail mainsite if subsite order,users synced
    function remove_mail($recipient, $order, $wc_email) {

        $order_id = '';
        if (!empty($order)) {
            $order_id = $order->id;
        }

        $ref_id = get_post_meta($order_id, '_mipl_wc_sync_ref_order_id', true);

        if (!empty($ref_id)) {
            $recipient = '';
        }

        return $recipient;
    }

    //  Sync all taxes settings
    function sync_all_taxes_settings($sync_option) {

        $sync_status_key = '_mipl_wc_sync_manual_sync_current_status';
        $sync_data_key   = '_mipl_wc_sync_manual_sync_data';

        $sync_data_json  = get_option($sync_data_key, '');
        $json_info       = !empty($sync_data_json) ? json_decode($sync_data_json, true) : [];
        $sync_status     = get_option($sync_status_key, '');

        if (!empty($json_info['sync']) && $json_info['sync'] != $sync_option) {
            echo wp_json_encode(['message' => __("Sync process is executing please wait start for new sync process!", "mipl-wc-multisite-sync")]);
            die();
        }

        if (empty($json_info)) {

            $json_array = [
                'page' => 1,
                'total' => 1,
                'last_inserted_id' => 0,
                'total_synced' => 0,
                'status' => 'inprogress',
                'total_inserted_id' => 0,
                'site_id' => "Subsite",
                'sync' => 'tax-settings'
            ];

            update_option($sync_data_key, wp_json_encode($json_array));
            update_option($sync_status_key, 'inprogress');
            $json_info = $json_array;
            $sync_status = 'inprogress';
        }

        if ($sync_status == 'paused' || $sync_status == 'aborted') {
            echo wp_json_encode(['status' => $sync_status]);
            die();
        }

        $synced = 0;

        $mainsite_enable_tax = mipl_wc_json_get_item("settings", ['group_id'=>'general', 'id'=>'woocommerce_calc_taxes']);

        if (!empty($mainsite_enable_tax) && !empty($mainsite_enable_tax['status']) && $mainsite_enable_tax['status']=='success') {
            $enable_data = $mainsite_enable_tax['data'];
            try {
                $enable_tax_response = $this->fetch_client('subsite')->put('settings/general/woocommerce_calc_taxes', $enable_data);
                $status = "Success";
                $message = "Enable Tax setting sync completed!";
            } catch (\Throwable $e) {
                $status = "Failed";
                $message = "Enable Tax setting sync not completed! " . mipl_wc_sync_get_error_message($e);
                $this->error['subsite'] = mipl_wc_sync_get_error_message($e);
            }
        } else {
            $status = "Failed";
            $message = "Enable Tax setting sync not completed! " . $mainsite_enable_tax['error_message'];
        }

        $csv_array = [
            'time' => current_time('Y-m-d h:i:s'),
            'type' => 'Enable Tax',
            'id' => '',
            'reference-id' => '',
            'site-from' => 'Mainsite',
            'site-to' => 'Subsite',
            'message' => $message,
            'status' => $status,
        ];
        mipl_wc_sync_save_log($csv_array);

        $tax_classes_slug = get_option('_mipl_wc_sync_tax_classes_slugs');
        $tax_slug_lists = !empty($tax_classes_slug) ? json_decode($tax_classes_slug, true) : [];

        $tax_classes = mipl_wc_json_get_items("tax-classes");
        $tax_classes_data = (!empty($tax_classes) && $tax_classes['status']=='success') ? $tax_classes['data'] : [];
        $main_site_slugs = array_column($tax_classes_data, 'slug');

        $deleted_tax_slug = array_diff($tax_slug_lists, $main_site_slugs);

        if (!empty($deleted_tax_slug)) {
            foreach ($deleted_tax_slug as $deleted_slug) {
                try {
                    $tax_slug_res = $this->fetch_client('subsite')->delete('taxes/classes/' . $deleted_slug, ['force' => true]);
                    if (!empty($tax_slug_res)) {
                        $del_slug = $tax_slug_res->slug;
                        $p = array_search($del_slug, $tax_slug_lists);
                        unset($tax_slug_lists[$p]);
                        update_option('_mipl_wc_sync_tax_classes_slugs', wp_json_encode(array_values($tax_slug_lists)));
                    }
                    $status = "Success";
                    $message = "Tax class is deleted!";
                } catch (\Throwable $e) {
                    $status = "Failed";
                    $message = "Tax class is not deleted! " . mipl_wc_sync_get_error_message($e);
                    $this->error['subsite'] = mipl_wc_sync_get_error_message($e);
                }

                $csv_array = [
                    'time' => current_time('Y-m-d h:i:s'),
                    'type' => 'Tax Class',
                    'id' => '',
                    'reference-id' => '',
                    'site-from' => 'Mainsite',
                    'site-to' => 'Subsite',
                    'message' => $message,
                    'status' => $status,
                ];
                mipl_wc_sync_save_log($csv_array);
            }
        }

        $tax_slug = [];

        if (!empty($tax_classes_data)) {
            foreach ($tax_classes_data as $tax_class) {

                $tax_slug_name = $tax_class['slug'];
                if ($tax_slug_name == 'standard') continue;
                if (in_array($tax_slug_name, $tax_slug_lists)) continue;

                try {
                    $tax_classes_response = $this->fetch_client('subsite')->post('taxes/classes', $tax_class);
                    if (!empty($tax_classes_response)) {
                        $tax_slug[] = $tax_classes_response->slug;
                        update_option('_mipl_wc_sync_tax_classes_slugs', wp_json_encode(array_merge($tax_slug_lists, $tax_slug)));
                        $status = "Success";
                        $message = "Tax class sync completed!";
                    }
                } catch (\Throwable $e) {
                    $this->error['subsite'] = mipl_wc_sync_get_error_message($e);
                    $status = "Failed";
                    $message = "Tax class sync not completed! " . mipl_wc_sync_get_error_message($e);
                }

                $csv_array = [
                    'time' => current_time('Y-m-d h:i:s'),
                    'type' => 'Tax Class',
                    'id' => '',
                    'reference-id' => '',
                    'site-from' => 'Mainsite',
                    'site-to' => 'Subsite',
                    'message' => $message,
                    'status' => $status,
                ];
                mipl_wc_sync_save_log($csv_array);
            }
        }

        $tax_setting_options = [
            'woocommerce_prices_include_tax',
            'woocommerce_tax_based_on',
            'woocommerce_shipping_tax_class',
            'woocommerce_tax_round_at_subtotal',
            'woocommerce_tax_classes',
            'woocommerce_tax_display_shop',
            'woocommerce_tax_display_cart',
            'woocommerce_price_display_suffix',
            'woocommerce_tax_total_display'
        ];

        foreach ($tax_setting_options as $tax_option) {

            $tax_opt_settings = mipl_wc_json_get_item("settings", ['group_id'=>'tax', 'id'=>'woocommerce_prices_include_tax']);

            if (!empty($tax_opt_settings) && $tax_opt_settings['status']=='success') {
                $tax_option_data = $tax_opt_settings['data'];

                try {
                    $tax_setting_response = $this->fetch_client('subsite')->post('settings/tax/' . $tax_option, $tax_option_data);
                    $status = "Success";
                    $message = "Tax options sync completed!";
                } catch (\Throwable $e) {
                    $this->error['subsite'] = mipl_wc_sync_get_error_message($e);
                    $status = "Failed";
                    $message = "Tax options sync not completed! " . mipl_wc_sync_get_error_message($e);
                }
            }
        }

        $csv_array = [
            'time' => current_time('Y-m-d h:i:s'),
            'type' => 'Tax Options',
            'id' => '',
            'reference-id' => '',
            'site-from' => 'Mainsite',
            'site-to' => 'Subsite',
            'message' => $message,
            'status' => $status,
        ];
        mipl_wc_sync_save_log($csv_array);

        $synced++;

        if ($synced == 1) {
            $status = 'completed';
        } else {
            $status = 'inprogress';
        }

        $json_array = [
            'page' => 1,
            'total' => 1,
            'last_inserted_id' => '-',
            'total_synced' => $synced,
            'status' => $status,
            'total_inserted_id' => $synced,
            'site_id' => "Subsite",
            'sync' => 'tax-settings'
        ];

        update_option($sync_data_key, wp_json_encode($json_array));
        update_option($sync_status_key, $status);

        delete_option($sync_data_key);
        delete_option($sync_status_key);

        echo wp_json_encode(['status' => $status]);
        die();
    }


    // Sync tax rates options.
    function sync_all_taxes_rates($sync_option) {

        $sync_status_key = '_mipl_wc_sync_manual_sync_current_status';
        $sync_data_key   = '_mipl_wc_sync_manual_sync_data';

        $sync_data_json  = get_option($sync_data_key, '');
        $json_info       = !empty($sync_data_json) ? json_decode($sync_data_json, true) : [];
        $sync_status     = get_option($sync_status_key, '');

        if (!empty($json_info)) {
            if (!empty($json_info['sync']) && $json_info['sync'] != $sync_option) {
                echo wp_json_encode(array('message' => __("Sync process is executing please wait start for new sync process!","mipl-wc-multisite-sync")));
                die();
            }
        }

        $page = 1;
        $total_synced_id = 0;
        $total_inserted_id = array();
        $current_page = 1;
        $tax_rates = array();
        $all_tax_rates = array();

        do {
            $tax_rates = mipl_wc_json_get_items("taxes",array('page' => $page, 'per_page' => 5));
            if(isset($tax_rates['data']) && !empty($tax_rates['data'])){
                $all_tax_rates = array_merge($all_tax_rates, $tax_rates['data']);
                $page++;
            }
        } while (isset($tax_rates['data']) && count($tax_rates['data']) > 0);

        $tax_ref_details = get_option('_mipl_wc_sync_tax_rates');
        if (empty($tax_ref_details)) {
            $tax_ref_details = array();
        } else {
            $tax_ref_details = json_decode($tax_ref_details);
        }

        $tax_rates_ids = array();
        $tax_rates_count = 0;
        if ($all_tax_rates) {
            $tax_rates_ids = array_column($all_tax_rates, 'id');
            $tax_rates_count = count($all_tax_rates);
        }

        $tax_keys = array();
        if (!empty($tax_ref_details)) {
            $tax_keys = array_keys((array) $tax_ref_details);
        }

        $deleted_tax_ids = array_diff($tax_keys, $tax_rates_ids);
        if (!empty($deleted_tax_ids)) {
            $del_tax_rates_ids = array_values($deleted_tax_ids);
            foreach ($del_tax_rates_ids as $del_tax_id) {
                if (isset($tax_ref_details->$del_tax_id)) {
                    $ref_tax_id = $tax_ref_details->$del_tax_id;
                    try {
                        $delete_tax_rates = $this->fetch_client('subsite')->delete('taxes/' . $ref_tax_id, ['force' => true]);
                        if ($delete_tax_rates) {
                            unset($tax_ref_details->$del_tax_id);
                            update_option('_mipl_wc_sync_tax_rates', wp_json_encode($tax_ref_details));
                        }
                    } catch (\Throwable $e) {
                        $this->error['subsite'] = mipl_wc_sync_get_error_message($e);
                    }
                }

                $deleted_rates_id = '';
                if (!empty($delete_tax_rates)) {
                    $deleted_rates_id = $delete_tax_rates->id;
                    $status = "Success";
                    $message = "Tax rates is deleted!";
                } else {
                    $status = "Failed";
                    $message = "Tax rates is not deleted! " . $this->error['subsite']->getMessage();
                }

                $csv_array = [
                    'time' => current_time('Y-m-d h:i:s'),
                    'type' => 'Tax Rates',
                    'id' => $del_tax_id,
                    'reference-id' => $deleted_rates_id,
                    'site-from' => 'Mainsite',
                    'site-to' => 'Subsite',
                    'message' => $message,
                    'status' => $status,
                ];

                if (!empty($csv_array)) {
                    mipl_wc_sync_save_log($csv_array);
                }
            }
        }

        if (empty($all_tax_rates)) {
            delete_option($sync_data_key);
            delete_option($sync_status_key);
            echo wp_json_encode(array('message' => __("Records not found!","mipl-wc-multisite-sync")));
            die();
        }

        if (!empty($json_info)) {

            if (!empty($json_info['page'])) {
                $current_page = $json_info['page'];
            }

            if (!empty($json_info['total_synced'])) {
                $total_synced_id = $json_info['total_synced'];
            }

            if (!empty($json_info['total_inserted_id'])) {
                $total_inserted_id = $json_info['total_inserted_id'];
            }

        } else {

            if (empty($tax_rates_count)) {
                delete_option($sync_data_key);
                delete_option($sync_status_key);
                echo wp_json_encode(array('message' => __("Records not found!!","mipl-wc-multisite-sync")));
                die();
            }

            if (empty($tax_rates_count)) {
                $status = 'Failed';
            } else {
                $status = 'inprogress';
            }

            $json_array = array(
                'page' => 0,
                'total' => $tax_rates_count,
                'last_inserted_id' => 0,
                'total_synced' => 0,
                'status' => $status,
                'total_inserted_id' => array(),
                'site_id' => "Subsite",
                'sync' => 'tax-rates'
            );

            update_option($sync_data_key, wp_json_encode($json_array));
            update_option($sync_status_key, 'inprogress');
        }

        if (!empty($current_page)) {
            $page_number = $current_page;
        } else {
            $page_number = $page;
        }

        $sync_status_array = array('paused', 'aborted');

        $tax_rates = mipl_wc_json_get_items("taxes",array('page' => $current_page, 'per_page' => 2));

        if (!empty($tax_rates) && isset($tax_rates['data']) && !empty($tax_rates['data'])) {

            $tax_rates = $tax_rates['data'];

            $new_tax_details = array();
            foreach ($tax_rates as $rates) {

                $tax_rate_id = $rates['id'];
                unset($rates['id']);

                $action = get_option($sync_status_key, 'inprogress');

                if (in_array($action, $sync_status_array)) {

                    $get_status = $json_info;

                    if ($action == "paused") {
                        $get_status['status'] = "paused";
                    } else {
                        $get_status['status'] = "aborted";
                    }

                    update_option($sync_data_key, wp_json_encode($get_status));
                    break;
                }

                if (in_array($tax_rate_id, $total_inserted_id)) {
                    continue;
                }

                try {
                    if (!isset($tax_ref_details->$tax_rate_id)) {
                        unset($rates['id']);
                        $tax_rates_response = $this->fetch_client("subsite")->post('taxes', $rates);
                        if (!empty($tax_rates_response)) {
                            $new_tax_details[$tax_rate_id] = $tax_rates_response->id;
                            $update_tax_ref_details = (array) $tax_ref_details + $new_tax_details;
                            update_option('_mipl_wc_sync_tax_rates', wp_json_encode($update_tax_ref_details));
                        }
                    } else {
                        $tax_rates_response = $this->fetch_client("subsite")->put('taxes/' . $tax_ref_details->$tax_rate_id, $rates);
                    }
                } catch (\Throwable $e) {
                    $this->error['subsite'] = mipl_wc_sync_get_error_message($e);
                }

                $total_synced_id++;

                if ($tax_rates_count == $total_synced_id) {
                    $status = 'completed';
                } else {
                    $status = 'inprogress';
                }

                $total_inserted_id[] = $tax_rate_id;

                $json_array = array(
                    'page' => $page_number,
                    'total' => $tax_rates_count,
                    'last_inserted_id' => $tax_rate_id,
                    'total_synced' => $total_synced_id,
                    'status' => $status,
                    'total_inserted_id' => $total_inserted_id,
                    'site_id' => "Subsite",
                    'sync' => 'tax-rates'
                );

                update_option($sync_data_key, wp_json_encode($json_array));

                $site_rates_id = '';
                if (!empty($tax_rates_response)) {
                    $site_rates_id = $tax_rates_response->id;
                    $status = "Success";
                    $message = "Tax rates sync completed!";
                } else {
                    $status = "Failed";
                    $message = "Tax rates sync not completed! " . $this->error['subsite']->getMessage();
                }

                $csv_array = [
                    'time' => current_time('Y-m-d h:i:s'),
                    'type' => 'Tax Rates',
                    'id' => $tax_rate_id,
                    'reference-id' => $site_rates_id,
                    'site-from' => 'Mainsite',
                    'site-to' => 'Subsite',
                    'message' => $message,
                    'status' => $status,
                ];

                if (!empty($csv_array)) {
                    mipl_wc_sync_save_log($csv_array);
                }
            }
        }

        $json_data = get_option($sync_data_key, '');
        $data = !empty($json_data) ? json_decode($json_data, true) : [];

        if (!empty($data)) {
            $sync_status = $data['status'];

            if ($sync_status == 'inprogress') {
                $last_page = $data['page'];
                $last_page++;
                $data['page'] = $last_page;
                update_option($sync_data_key, wp_json_encode($data));
            }

            if ($sync_status == 'completed') {
                $data['page'] = $last_page;
                update_option($sync_data_key, wp_json_encode($data));
            }

            echo wp_json_encode(array('status' => $sync_status));

            if ($sync_status == 'completed' || $sync_status == 'aborted') {
                delete_option($sync_data_key);
                delete_option($sync_status_key);
            }
        }

        die();
    }


    // Show message in woocommerce general and tax tab
    function mipl_wc_sync_tax_save() {

        $url = admin_url() . 'admin.php?page=mipl-wc-sync-settings#manually-sync-tax-settings';
        mipl_wc_sync_option_add_notice('warning','MIPL WC Multisite Sync: ' . '<a class="mipl_wc_sync_active_tax_tab" href="' . esc_url($url) . '">Click here</a>' . ' to sync tax settings to the subsite!');

    }

    // Modified webhook at activation time
    function mipl_wc_sync_modified_webhook() {

        $plugins = get_plugins();

        $subsite_details = mipl_wc_sync_fetch_single_site_details('subsite');
        
        // if(!empty($subsite_details)){
        if (isset($plugins['mipl-wc-multisite-sync-pro/mipl-wc-multisite-sync-pro.php']) && (!empty($subsite_details))) {

            $current_url = trim(home_url('/'));
            $parse_home_url = wp_parse_url($current_url);
            $home_url = $parse_home_url['host'] . '/' . $parse_home_url['path'];

            $saved_secret_key = get_option('_mipl_wc_sync_secret_key', true);
            $decode_random_string = base64_decode($saved_secret_key, true);

            // Creating Subsite Webhooks
            try {
                $hooks = $this->fetch_client('subsite')->get('webhooks', array('per_page' => 100));

                $webhooks = array(
                    'mipl_wc_sync-order.created' => '',
                    'mipl_wc_sync-order.updated' => '',
                    'mipl_wc_sync-order.deleted' => '',
                    'mipl_wc_sync-customer.created' => '',
                    'mipl_wc_sync-customer.updated' => '',
                    'mipl_wc_sync-customer.deleted' => '',
                    'mipl_wc_sync-product.deleted' => '',
                    'mipl_wc_sync-product.restored' => '',
                    'mipl_wc_sync-product.updated' => '',
                );

                foreach ($hooks as $hook_key => $hook_data) {

                    $delivery_url = '';
                    if (isset($hook_data->delivery_url) && !empty($hook_data->delivery_url)) {
                        $parse_url = wp_parse_url($hook_data->delivery_url);
                        $modified_url = $parse_url['host'] . '/' . $parse_url['path'] . '?' . $parse_url['query'];
                        $delivery_url = rtrim($modified_url, "/");
                    }

                    if ($delivery_url == $home_url . '?rest_route=/mipl-wc-sync/v1/webhook') {

                        $webhooks[$hook_data->name] = array(
                            'webhook_id' => $hook_data->id,
                            'delivery_url' => $hook_data->delivery_url,
                            'webhook_name' => $hook_data->name,
                            'webhook_topic' => $hook_data->topic,
                        );
                    }
                }

                foreach ($webhooks as $web_key => $web_value) {
                    if (isset($web_value['delivery_url']) && ($web_key != 'mipl_wc_sync-' . $web_value['webhook_topic'])) {
                        unset($webhooks[$web_key]);
                        $this->fetch_client('subsite')->delete('webhooks/' . $web_value['webhook_id'], ['force' => true]);
                    }
                }

                foreach ($webhooks as $webhook_key => $webhook_values) {

                    $topic = explode("-", $webhook_key);

                    if (empty($webhook_values)) {
                        $data = [
                            'name' => $webhook_key,
                            'topic' => $topic[1],
                            'delivery_url' => home_url('/') . '?rest_route=/mipl-wc-sync/v1/webhook',
                            'secret' => $decode_random_string,
                            'status' => 'active',
                        ];

                        $hooks = $this->fetch_client('subsite')->post('webhooks', $data);

                        if (!empty($hooks)) {
                            $status = "Success";
                            $message = "Webhook is created! Topic: " . ucwords($topic[1]);
                        } else {
                            $status = "Failed";
                            $message = "Webhook is not created";
                        }

                        $csv_array = [
                            'time' => current_time('Y-m-d h:i:s'),
                            'type' => 'Webhook',
                            'id' => $hooks->id,
                            'reference-id' => '',
                            'site-from' => 'Mainsite',
                            'site-to' => 'Subsite',
                            'message' => $message,
                            'status' => $status,
                        ];

                        if (!empty($csv_array)) {
                            mipl_wc_sync_save_log($csv_array);
                        }
                    } else {
                        $data = [
                            'name' => $webhook_key,
                            'topic' => $topic[1],
                            'delivery_url' => home_url('/') . '?rest_route=/mipl-wc-sync/v1/webhook',
                            'secret' => $decode_random_string,
                            'status' => 'active',
                        ];

                        $hooks = $this->fetch_client('subsite')->put('webhooks/' . $webhook_values['webhook_id'], $data);

                        if (!empty($hooks)) {
                            $status = "Success";
                            $message = "Webhook is updated! Topic: " . ucwords($topic[1]);
                        } else {
                            $status = "Failed";
                            $message = "Webhook is not updated!";
                        }

                        $csv_array = [
                            'time' => current_time('Y-m-d h:i:s'),
                            'type' => 'Webhook',
                            'id' => $hooks->id,
                            'reference-id' => '',
                            'site-from' => 'Mainsite',
                            'site-to' => 'Subsite',
                            'message' => $message,
                            'status' => $status,
                        ];

                        if (!empty($csv_array)) {
                            mipl_wc_sync_save_log($csv_array);
                        }
                    }
                }
            } catch (\Throwable $e) {
                $this->error['subsite'] = mipl_wc_sync_get_error_message($e);
            }
        }
    }

    // When pro plugin webhook callback function is called
    function webhook_pro_response() {

        if (!isset($_SERVER['HTTP_X_WC_WEBHOOK_ID']) || !isset($_SERVER['HTTP_X_WC_WEBHOOK_TOPIC'])) {
            echo wp_json_encode(array('status' => 'fail', 'message' => __('Invalid request.',"mipl-wc-multisite-sync")));
            die();
        }

        $webhook_topic = sanitize_text_field(wp_unslash($_SERVER['HTTP_X_WC_WEBHOOK_TOPIC']));
        $webhook_id = sanitize_text_field(wp_unslash($_SERVER['HTTP_X_WC_WEBHOOK_ID']));

        $site_webhook_array = array("product.updated","product.restored","product.deleted","customer.deleted","customer.updated","customer.created","order.deleted","order.updated","order.created");

        if (in_array($webhook_topic, $site_webhook_array)) {
            try {
                $this->fetch_client('subsite')->delete('webhooks/' . $webhook_id, ['force' => true]);
            } catch (\Throwable $e) {
                $this->error['subsite'] = mipl_wc_sync_get_error_message($e);
            }
        }

        echo wp_json_encode(array('status' => 'success', 'message' => __('MIPL WC Multisite Sync is currently executed!',"mipl-wc-multisite-sync")));
        die();
    }

    // Plugin deactivation popup
    function print_deactivate_feedback_dialog() {

        ?>

        <div id="mipl-wc-sync-deactive-popup" style="display:none;">

            <?php
            $deactivate_reasons = [
                'no_longer_needed' => [
                    'title' => esc_html__('I no longer need the plugin',"mipl-wc-multisite-sync"),
                    'input_placeholder' => '',
                ],
                'found_a_better_plugin' => [
                    'title' => esc_html__('I found a better plugin',"mipl-wc-multisite-sync"),
                    'input_placeholder' => esc_html__('Please share which plugin',"mipl-wc-multisite-sync"),
                ],
                'could_not_get_the_plugin_to_work' => [
                    'title' => esc_html__("I couldn't get the plugin to work","mipl-wc-multisite-sync"),
                    'input_placeholder' => '',
                ],
                'temporary_deactivation' => [
                    'title' => esc_html__("It's a temporary deactivation","mipl-wc-multisite-sync"),
                    'input_placeholder' => '',
                ],
                'other' => [
                    'title' => esc_html__('Other',"mipl-wc-multisite-sync"),
                    'input_placeholder' => esc_html__('Please share the reason',"mipl-wc-multisite-sync"),
                ],
            ];
            ?>

            <form id="mipl_wc_sync_deactivation_form" method="post" style="margin-top:20px;margin-bottom:30px;" >
                <div id="" style="font-weight: 700; font-size: 15px; line-height: 1.4;"><?php echo esc_html__('If you have a moment, please share why you are deactivating plugin:', 'mipl-wc-multisite-sync'); ?></div>
                <div id="" style="padding-block-start: 10px; padding-block-end: 0px;">
                    <?php foreach ($deactivate_reasons as $reason_key => $reason) { ?>
                        <div class="" style="display: flex; align-items: center; line-height: 2; overflow: hidden;">
                            <label>
                                <input id="plugin-deactivate-feedback-<?php echo esc_attr($reason_key); ?>" class="" style="margin-block: 0; margin-inline: 0 15px; box-shadow: none;" type="radio" name="mipl_wc_sync_deactivation_reason" value="<?php echo esc_attr($reason_key); ?>" required /><?php echo esc_html($reason['title']); ?>
                            </label>
                        </div>
                    <?php } ?>
                </div>

                <div id="mipl-wc-sync-other-reason-textarea">
                    <textarea style="vertical-align:top;margin-left: 30px;" id="other-reason" name="mipl_wc_sync_deactivation_other_reason" rows="4" cols="50" placeholder="Please share the reason" ></textarea>
                </div>

                <div class="" style="display: flex;  padding: 20px 0px;">
                    <?php wp_nonce_field('mipl_wc_sync_submit_and_deactivate');?>
                    <button class="mipl_wc_sync_submit_and_deactivate button button-primary button-large" type="submit" style="margin-right:10px;">Submit & Deactivate</button>
                    <button class="mipl_wc_sync_skip_and_deactivate button" type="button" >Skip & Deactivate</button>
                </div>

            </form>

        </div>

        <script>
            jQuery(document).ready(function () {

                jQuery('#deactivate-mipl-wc-multisite-sync').click(function () {
                    var $deactivate_url = jQuery(this).attr('href');
                    tb_show("Quick Feedback", "#TB_inline?&amp;inlineId=mipl-wc-sync-deactive-popup&amp;height=500;max-height: 330px; min-height: 330px;");
                    jQuery('#TB_window form').attr('data-deactivate_url', $deactivate_url);
                    return false;
                });

            });


            jQuery(document).ready(function () {

                jQuery('.mipl_wc_sync_skip_and_deactivate').click(function () {
                    mipl_wc_sync_deactivate_plugins();
                    return false;
                });

                jQuery('#mipl_wc_sync_deactivation_form').submit(function () {
                    mipl_wc_sync_deactivate_plugins();
                    return false;
                });

            });


            function mipl_wc_sync_deactivate_plugins() {

                var $form_data = jQuery('#mipl_wc_sync_deactivation_form').serializeArray();
                var $deactivate_url = jQuery('#mipl_wc_sync_deactivation_form').attr('data-deactivate_url');
                jQuery('#mipl_wc_sync_deactivation_form button').attr('disabled', 'disabled');
                jQuery.post('?miaction=mipl_wc_sync_submit_and_deactivate', $form_data, function (response) {
                    //var resp_data = JSON.parse(response);
                    //if( resp_data['status'] == 'success' ){
                    window.location = $deactivate_url;
                    //}
                });

                return false;

            }


            jQuery(document).ready(function () {

                jQuery('#mipl_wc_sync_deactivation_form').on('change', 'input[name="mipl_wc_sync_deactivation_reason"]', function () {
                    $feedback_val = jQuery(this).val();
                    jQuery('#mipl-wc-sync-other-reason-textarea textarea').removeAttr('required');
                    if ($feedback_val == 'other') {
                        jQuery('#mipl-wc-sync-other-reason-textarea textarea').attr('required', 'required');
                    }
                });

            });

        </script>
        <?php
    }

    // Deactivation feedback function
    function mipl_wc_sync_submit_and_deactivate() {

        $mi_nonce = "";
        if ( isset( $_REQUEST['_wpnonce'] ) ) {
            $mi_nonce = sanitize_text_field(wp_unslash( $_REQUEST['_wpnonce'] ));
        }

        $nonce_verify = wp_verify_nonce($mi_nonce, 'mipl_wc_sync_submit_and_deactivate');

        if(!$nonce_verify){
            echo wp_json_encode(['status'=>'fail','message'=>'_wpnonce fail!']);
            die();
        }


        $feedback = "";

        $deactivation_reason = filter_input(INPUT_POST, 'mipl_wc_sync_deactivation_reason', FILTER_DEFAULT);
        $deactivation_other_reason = filter_input(INPUT_POST, 'mipl_wc_sync_deactivation_other_reason', FILTER_DEFAULT);

        if (isset($deactivation_reason)) {
            $feedback = sanitize_text_field($deactivation_reason);
        }

        if ($feedback == 'other' && isset($deactivation_other_reason)) {
            $feedback = sanitize_textarea_field($deactivation_other_reason);
        }

        if (empty($feedback)) {
            $feedback = 'Skipped feedback and plugin deactivated';
        }

        $deactivation_date = current_time('mysql');
        $home_url = home_url();
        $url = 'https://store.mulika.in/api/wp/v1/plugin/feedback/';
        $args = array(
            'method' => 'POST',
            'timeout' => 2,
            'body' => array(
                'home_url' => $home_url,
                'plugin_name' => MIPL_WC_SYNC_UNIQUE_NAME,
                'deactivation_date' => $deactivation_date,
                'feedback' => $feedback
            )
        );

        $response = wp_remote_post($url, $args);

        if (is_wp_error($response)) {
            $error_message = $response->get_error_message();
            echo wp_json_encode(['status'=>'fail','message'=>$error_message]);
        }

        echo wp_json_encode(['status'=>'success','message'=>'Successfully sent!']);

        die();
    }

    // Add custom sync button in admin area page
    function add_coupon_sync_button() {

        global $current_screen;

        $subsite_config_details = mipl_wc_sync_fetch_single_site_details('subsite');

        if ((!empty($subsite_config_details)) && 'shop_coupon' == $current_screen->post_type) {
            ?>
            <script>
                jQuery(document).ready(function () {
                    jQuery(jQuery(".wrap .page-title-action")).after("<a  id='doc_popup' class='add-new-h2 mipl_wc_sync_coupon_missing' title='Sync missing coupons'>" + translate('Sync Coupons') + "</a>");

                });
            </script>
            <?php
        }
    }

    // Display product sync status popup
    function display_product_sync_progress_status() {
        
        $post_type_name = filter_input(INPUT_GET, 'post_type', FILTER_DEFAULT);
        
        $post_type = filter_input(INPUT_GET, 'post_type', FILTER_DEFAULT);
        $post      = filter_input(INPUT_GET, 'post', FILTER_DEFAULT);

        if (!empty($post)) {
            if (get_post_type($post) != 'product') {
                return false;
            }
        }elseif ($post_type != 'product') {
            return false;
        }

        $upload_dir = wp_upload_dir();
        $file_path = $upload_dir['basedir'] . '/mipl-wc-sync-multisite/product-logs/product-sync-status.json';

        $synced_json_data = get_option('_mipl_wc_sync_product_popup_sync_status');

        $total_synced_ids_count = '';
        $total_synced_ids = array();
        $total_ids = 0;
        if (!empty($synced_json_data)) {
            $synced_data = json_decode($synced_json_data, true);
            $total_ids = $synced_data['total_ids'];
            $product_details = $synced_data['products'];

            if (isset($synced_data['total_synced_id']) && !empty($synced_data['total_synced_id'])) {
                $total_synced_ids = $synced_data['total_synced_id'];
                $total_synced_ids_count = count($synced_data['total_synced_id']);
            }
        }

        $width = "width:0%";
        $total_synced_outoff = '';
        if (!empty($total_ids)) {
            $total_synced_outoff = 0 . '/' . $total_ids;
        }

        if (!empty($total_synced_ids_count)) {
            $value = ($total_synced_ids_count / $total_ids) * 100;
            $width = "width:$value%";
            $total_synced_outoff = $total_synced_ids_count . ' / ' . $total_ids;
        }
        ?>

        <div class="mipl_wc_sync_product_popupbox" style="display:none;">

            <div class="mipl_wc_sync_product_popupbox_wrapper">
                        
                <strong class="mipl_wc_sync_product_title"><?php esc_html_e("MIPL WC Sync Multisite - Products Sync Status","mipl-wc-multisite-sync"); ?></strong>
                <span class="mipl_wc_sync_cross_icon">X</span>
                <div class="mipl_wc_sync_product_progress">
                    <div class="mipl_wc_sync_progressbar" style="<?php echo esc_attr($width);?>"><span class="mipl_wc_sync_total_synced_product"><?php echo esc_html($total_synced_outoff); ?></span></div>
                </div>

                <div class="mipl_wc_sync_product_lists">
                    <h6 class="mipl_wc_sync_product_lists_heading"><?php esc_html_e("Synced Product Lists","mipl-wc-multisite-sync") ?></h6>

                    <div class="mipl_wc_sync_synced_product_lists">
                        <?php
                        if (!empty($product_details)) {
                            foreach ($product_details as $product_data) {
                
                                $sync_status_class = '';
                                if ($product_data['status'] == 'Error') {
                                    $sync_status_class = 'mipl_wc_sync_product_error_status';
                                }

                                if ($product_data == 'Completed') {
                                    $sync_status_class = 'mipl_wc_sync_product_completed_status';
                                }
                                echo '<div class="mipl_wc_sync_product_sync_listing">#' . esc_html($product_data['product_id']) . ', ' . esc_html($product_data['product_title']);

                                if ( ! empty($product_data['status']) ) {
                                    echo ' <span class="' . esc_attr($sync_status_class) . '">(' . esc_html($product_data['status']) . ')</span>';
                                }

                                echo '</div>';

                                if (isset($product_data['error']) && !empty($product_details['error'])) {
                                    $errors = (array) $product_details['error'];
                                    echo "<p class='mipl_wc_sync_status_error'>" . implode('<br>', array_map('esc_html', $errors)) . "</p>";
                                }

                            }
                        }
                        ?>
                    </div>
                </div>

                <div class="mipl_wc_sync_status_buttons" style="display: none;">
                    <button type="button" class="button button-primary mipl_wc_sync_pause_btn"><?php esc_html_e("Pause","mipl-wc-multisite-sync") ?></button>
                    <button type="button" class="button button-primary mipl_wc_sync_start_btn"><?php esc_html_e("Continue","mipl-wc-multisite-sync") ?></button>
                    <button type="button" class="button button-primary mipl_wc_sync_abort_btn"><?php esc_html_e("Abort","mipl-wc-multisite-sync") ?></button>
                </div>

            </div>
          
        </div>

        <?php
    }
}