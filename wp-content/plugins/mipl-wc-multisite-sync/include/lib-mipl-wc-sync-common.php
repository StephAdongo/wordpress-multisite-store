<?php
// Fetch multisite setting api details
if (!function_exists('mipl_wc_sync_fetch_config_details')) {

    function mipl_wc_sync_fetch_config_details() {

        $saved_settings = get_option('_mipl_wc_sync_settings');
        if (!empty($saved_settings)) {
            $saved_settings = json_decode($saved_settings, true);
        }

        if (empty($saved_settings)) {
            return false;
        }

        $subsite_url = " ";
        if (isset($saved_settings['subsite_url'])) {
            $subsite_url = $saved_settings['subsite_url'];
        }

        $site_consumer_key = "";
        if (isset($saved_settings['subsite_key'])) {
            $site_consumer_key = base64_decode($saved_settings['subsite_key']);
        }

        $site_secret_key = "";
        if (isset($saved_settings['subsite_secret'])) {
            $site_secret_key = base64_decode($saved_settings['subsite_secret']);
        }

        $subsite_api_prefix = "";
        $saved_subsite_api_prefix = get_option('_mipl_wc_sync_subsite_api_prefix');
        if (isset($saved_subsite_api_prefix)) {
            $subsite_api_prefix = $saved_subsite_api_prefix;
        }

        $config_json = array();

        if (!empty($site_consumer_key) && !empty($site_secret_key)) {
            $config_json['subsite'] = array(
                'url' => $subsite_url,
                'key' => $site_consumer_key,
                'secret' => $site_secret_key,
                'prefix' => $subsite_api_prefix,
            );
        }
        return $config_json;
    }

}

// Fetch saved request timeout connection 
if (!function_exists('mipl_wc_sync_fetch_saved_request_timeout')) {

    function mipl_wc_sync_fetch_saved_request_timeout() {

        $saved_settings = get_option('_mipl_wc_sync_settings');
        
        $request_timeout = '15';
        
        if (empty($saved_settings)) {
            return $request_timeout;
        }

        if (!empty($saved_settings)) {
            $saved_settings = json_decode($saved_settings, true);
        }

        if (isset($saved_settings['request_connection_timeout']) && !empty($saved_settings['request_connection_timeout'])) {
            $request_timeout = $saved_settings['request_connection_timeout'];
        }
        return $request_timeout;
    }

}


// Check api keys valid or not
if (!function_exists('mipl_wc_sync_json_validator')) {

    function mipl_wc_sync_json_validator($string) {

        if (empty($string)) {
            return false;
        }

        if (base64_decode($string, true) === false) {
            return false;
        } else {
            return true;
        }
    }

}


// Get post id using wp-query
if (!function_exists('mipl_wc_sync_get_post_meta')) {

    function mipl_wc_sync_get_post_meta($meta_key, $meta_value = "") {

        if (trim($meta_key) == "") {
            return false;
        }

        global $wpdb;
        $post_id = "";
        
        $results = $wpdb->get_row( $wpdb->prepare(
            "SELECT `post_id` FROM {$wpdb->postmeta} WHERE `meta_key` = %s AND `meta_value` = %s",
            $meta_key,
            $meta_value
        ) );
        
        if (!empty($results)) {
            $post_id = $results->post_id;
        }

        return $post_id;
    }

}

// Get term id using wp-query
if (!function_exists('mipl_wc_sync_fetch_term_meta_by_id')) {

    function mipl_wc_sync_fetch_term_meta_by_id($meta_key, $meta_value = "") {

        if (trim($meta_key) == "") {
            return false;
        }

        global $wpdb;
        $term_id = "";

        $results = $wpdb->get_row( $wpdb->prepare(
            "SELECT `term_id` FROM {$wpdb->termmeta} WHERE `meta_key` = %s AND `meta_value` = %s",
            $meta_key,
            $meta_value
        ) );
        
        if (!empty($results)) {
            $term_id = $results->term_id;
        }

        return $term_id;
    }

}

// Get reviews id using wp-query
if (!function_exists('mipl_wc_sync_fetch_comment_meta_by_id')) {

    function mipl_wc_sync_fetch_comment_meta_by_id($meta_key, $meta_value = "") {

        if (trim($meta_key) == "") {
            return false;
        }

        global $wpdb;
        $comment_id = "";
        $results = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT `comment_id` FROM {$wpdb->commentmeta} WHERE `meta_key` = %s AND `meta_value` = %s",
                $meta_key,
                $meta_value
            )
        );
        
        if (!empty($results)) {
            $comment_id = $results->comment_id;
        }

        return $comment_id;
    }

}


// Get varition id using wp-query
if (!function_exists('mipl_wc_sync_fetch_variation_ids')) {

    function mipl_wc_sync_fetch_variation_ids($meta_key, $meta_value = "") {

        if (trim($meta_key) == "") {
            return false;
        }

        global $wpdb;
        $meta_value = "";

        $results = $wpdb->get_results( $wpdb->prepare(
            "SELECT `meta_value` FROM %s WHERE `meta_key` = %s AND `meta_value` = %s",
            $wpdb->postmeta,
            $meta_key, 
            $meta_value
        ) ) ;

        return $results;
    }

}


// Save log file
if (!function_exists('mipl_wc_sync_save_log')) {

    function mipl_wc_sync_save_log($csv_data = array()) {

        $saved_settings = get_option('_mipl_wc_sync_settings');

        if (!empty($saved_settings)) {
            $saved_settings = json_decode($saved_settings, true);
        }

        if (empty($saved_settings)) {
            $saved_settings = array();
        }
        if (!isset($saved_settings['enable_log'])) {
            return false;
        }

        $log = $saved_settings['enable_log'];

        if (!empty($log)) {

            $upload_dir = wp_upload_dir();

            $dirname = $upload_dir['basedir'] . '/mipl-wc-sync-multisite/logs';
            if (!file_exists($dirname)) {
                wp_mkdir_p($dirname);
            }

            $csv_file_path = $dirname . '/logs-' . current_time('Y-m-d') . '.csv';
      
            // $content = filesize($csv_file_path);
            if ( !file_exists($csv_file_path)  ) {
                $custom_coulmn = array('Time', 'Sync', 'Id', 'Reference Id', 'Site From', 'Site To', 'Message', 'Status');
                mipl_wc_sync_fputcsv($csv_file_path, $custom_coulmn);
            }
            mipl_wc_sync_fputcsv($csv_file_path, array_values($csv_data));

            
        }

    }

}


// Create log
if (!function_exists('mipl_wc_sync_fputcsv')) {
    function mipl_wc_sync_fputcsv($local_file, $row){

        $file_data = mipl_wc_sync_get_file_content($local_file);

        $row = array_map(function($value) {
            return is_string($value) ? addslashes($value) : $value;
        }, $row);

        $row = implode('", "',$row);
        $file_data = $file_data.'"'.$row.'"'."\r\n";

        mipl_wc_sync_put_file_content($local_file, $file_data);

    }
}


// Generate random string
if (!function_exists('mipl_wc_sync_random_strings')) {

    function mipl_wc_sync_random_strings($length_of_string) {
        $str_result = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';
        return substr(str_shuffle($str_result), 0, $length_of_string);
    }

}


// Generate random string
if (!function_exists('mipl_wc_sync_check_site_url')) {

    function mipl_wc_sync_check_site_url() {
        $saved_settings = get_option('_mipl_wc_sync_settings');
        if (!empty($saved_settings)) {
            $saved_settings = json_decode($saved_settings, true);
        }

        if (empty($saved_settings)) {
            return false;
        }

        $subsite_url = " ";
        if (isset($saved_settings['subsite_url']) && !empty($saved_settings['subsite_url'])) {
            $subsite_url = $saved_settings['subsite_url'];
        }

        if (empty($subsite_url)) {
            return false;
        }

        $response_code = "";
        $request_saved_time = mipl_wc_sync_fetch_saved_request_timeout();
        $remote_get_response = wp_remote_get($subsite_url . '?rest_route=/', array('timeout' => $request_saved_time, 'sslverify' => false));
        $response_code = wp_remote_retrieve_response_code($remote_get_response);

        if (!empty($response_code) && $response_code == '200') {
            return true;
        } else {
            return false;
        }
    }

}


// Fetch single site config details
if (!function_exists('mipl_wc_sync_fetch_single_site_details')) {

    function mipl_wc_sync_fetch_single_site_details($site) {

        if (empty($site)) {
            return false;
        }

        $saved_settings = get_option('_mipl_wc_sync_settings');
        if (!empty($saved_settings)) {
            $saved_settings = json_decode($saved_settings, true);
        }

        if (empty($saved_settings)) {
            return false;
        }

        $config_json = array();

        if ($site == 'subsite') {

            $subsite_url = " ";
            if (isset($saved_settings['subsite_url'])) {
                $subsite_url = $saved_settings['subsite_url'];
            }

            $site_consumer_key = "";
            if (isset($saved_settings['subsite_key'])) {
                $site_consumer_key = base64_decode($saved_settings['subsite_key']);
            }

            $site_secret_key = "";
            if (isset($saved_settings['subsite_secret'])) {
                $site_secret_key = base64_decode($saved_settings['subsite_secret']);
            }

            $subsite_api_prefix = "";
            $saved_subsite_api_prefix = get_option('_mipl_wc_sync_subsite_api_prefix');
            if (isset($saved_subsite_api_prefix)) {
                $subsite_api_prefix = $saved_subsite_api_prefix;
            }

            if (!empty($site_consumer_key) && !empty($site_secret_key)) {
                $config_json = array(
                    'url' => $subsite_url,
                    'key' => $site_consumer_key,
                    'secret' => $site_secret_key,
                    'prefix' => $subsite_api_prefix,
                );
            }
        }

        return $config_json;
    }

}

// Fetch current site api prefix
if (!function_exists('mipl_wc_sync_fetch_current_site_api_prefix')) {

    function mipl_wc_sync_fetch_current_site_api_prefix() {

        $request_saved_time = mipl_wc_sync_fetch_saved_request_timeout();
        
        $current_url = rtrim(home_url(), '/');
        $remote_get_response = wp_remote_get($current_url . '/?rest_route=/', array('timeout' => $request_saved_time, 'sslverify' => false));
       
        if (isset($remote_get_response['body'])) {
            $remote_get_response = $remote_get_response['body'];
            $remote_get_response = json_decode($remote_get_response, true);
        }

        if (!empty($remote_get_response) && (isset($remote_get_response['home'])) && isset($remote_get_response['routes'])) {
            $home_url = $remote_get_response['home'];
            $resp_url = $remote_get_response['routes']['/']['_links']['self'][0]['href'];

            $api_prefix = str_replace($home_url, '', $resp_url);
            $api_prefix_url = sanitize_text_field(trim($api_prefix, '/'));
            update_option('_mipl_wc_sync_current_site_api_prefix', $api_prefix_url);
        }
    }

}


// Fetch client site api prefix
if (!function_exists('mipl_wc_sync_fetch_client_site_api_prefix')) {

    function mipl_wc_sync_fetch_client_site_api_prefix($site_url) {
        
        $request_saved_time = mipl_wc_sync_fetch_saved_request_timeout();
        $client_url = rtrim($site_url, '/');
        $remote_get_response = wp_remote_get($client_url . '/?rest_route=/', array('timeout' => $request_saved_time, 'sslverify' => false));

        if (isset($remote_get_response['body'])) {
            $remote_get_response = $remote_get_response['body'];
            $remote_get_response = json_decode($remote_get_response, true);
        }

        if (!empty($remote_get_response) && (isset($remote_get_response['home'])) && isset($remote_get_response['routes'])) {
            $home_url = $remote_get_response['home'];
            $resp_url = $remote_get_response['routes']['/']['_links']['self'][0]['href'];

            $api_prefix = str_replace($home_url, '', $resp_url);
            $api_prefix_url = sanitize_text_field(trim($api_prefix, '/'));
            update_option('_mipl_wc_sync_subsite_api_prefix', $api_prefix_url);
        }
    }

}


// Get default settings
if (!function_exists('mipl_wc_sync_get_default_settings')) {

    function mipl_wc_sync_get_default_settings($key='') {

        $default_settings = [
            // "product_sync_main_to_sub" => 1,
            // "product_sync_sub_to_main" => 0,

            "product_sync_main_to_sub" => 1,
            "product_sync_filter" => ["product_sync_auto_main_to_sub","product_sync_sub_to_main"],

            "product_sync_details" => "all",
            "product_sync_include_details" => ["title","price","description","short_description","images", "attributes", "categories", "variations", "stock", "upsells", "crosssells","tags","brands","sku","shipping_class"],
            "product_sync_exclude_details" => [],
            "product_sync_exclude_meta_keys" => mipl_wc_sync_get_all_meta_keys(),
            "product_sync_create_categories" => 0,
            "product_sync_create_attribute" => 0,
            "product_sync_create_brands" => 0,
            "product_categories_main_to_sub" => 0,
            "product_attributes_main_to_sub" => 0,
            "product_brands_main_to_sub" => 0,
            "product_reviews_main_to_sub" => 1,
            "product_reviews_sub_to_main" => 0,
            "order_subsite_to_mainsite" => 1,
            "order_trash" => 1,
            "order_product_stock_sync_during_order" => 1,
            // "order_product_stock_sync" => 1,
            "coupon_main_to_subsite" => 1,
            "coupon_trash" => 1,
            "coupon_restore" => 1,
            "customer_subsite_to_main" => 1,
            "customer_update_existing_customer" => 1,
            "customer_delete" => 1,
        ];

        if(isset($default_settings[$key])){
            return $default_settings[$key];
        }

        if(!class_exists("WC_Brands")){
            unset($default_settings['product_brands_main_to_sub']);
        }

        return $default_settings;
    }

}


// Get default settings
if (!function_exists('mipl_wc_sync_get_default_settings_info')) {

    function mipl_wc_sync_get_default_settings_info() {

        $default_settings_info = [
            "product_sync_main_to_sub" => [
                'title' => 'Enable Products Sync',
                'info' => 'Sync products'
            ],
            // "product_sync_main_to_sub" => [
            //     'title' => 'Product Sync (Sync to Subsite, Manually)',
            //     'info' => 'Product Sync Mainsite to Subsite'
            // ],
            "product_sync_sub_to_main" => [
                'title' => 'Product Sync (Sync to Main, On product update)',
                'info' => 'Product Sync Subsite to Mainsite'
            ],
            "product_sync_exclude_meta_keys" => [
                'title' => 'Product Exculde Meta keys',
                'info' => 'Exculde Meta keys'
            ],
            "product_sync_create_categories" => [
                'title' => 'Category: Generate an unavailable <strong>category</strong> while synchronizing products.',
                'info' => 'If the product category is not available on the subsite, it will be automatically synced.'
            ],
            "product_sync_create_attribute" => [
                'title' => 'Attributes: Generate an unavailable <strong>attribute</strong> while synchronizing products.',
                'info' => 'If the product attribute is not available on the subsite, it will be automatically synced.'
            ],
            "product_sync_create_brands" => [
                'title' => 'Brands: Generate an unavailable <strong>brand</strong> while synchronizing products.',
                'info' => 'If the product brand is not available on the subsite, it will be automatically synced.'
            ],
            "product_categories_main_to_sub" => [
                'title' => 'Product Categories',
                'info' => 'Sync categories to subsite.'
            ],
            "product_brands_main_to_sub" => [
                'title' => 'Product Brands',
                'info' => 'Sync Brands to subsite.'
            ],
            "product_attributes_main_to_sub" => [
                'title' => 'Product Attributes',
                'info' => 'Sync Attributes to subsite.'
            ],
            // "product_reviews_main_to_sub" => [
            //     'title' => 'Product Reviews (Created/Updated/Trashed)',
            //     'info' => 'Sync Product Reviews'
            // ],
            "product_reviews_main_to_sub" => [
                'title' => 'Product Reviews (Sync to Subsite)',
                'info' => 'Sync Product Reviews'
            ],
            // "product_reviews_sub_to_main" => [
            //     'title' => 'Product Reviews (Newly created)',
            //     'info' => 'Sync only newly created product reviews from the subsite; updates and deletions of reviews will not be synchronized.'
            // ],
            "product_reviews_sub_to_main" => [
                'title' => 'Product Reviews (Sync to Main, Only newly created)',
                'info' => 'Sync Product Reviews.'
            ],
            "order_subsite_to_mainsite" => [
                'title' => 'Orders Sync',
                'info' => 'Synchronize orders that are placed or updated on the sub-sites.'
            ],
            "order_product_stock_sync_during_order" => [
                'title' => 'Product Stock Sync During Order',
                'info' => 'Synchronize the stock levels of order items (products).'
            ],
            "order_trash" => [
                'title' => 'Trash Order',
                'info' => 'Trash order to mainsite but not permanently delete.'
            ],
            // "order_product_stock_sync" => [
            //     'title' => 'Product Stock Sync',
            //     'info' => 'Synchronize product stock mainsite to sub-sites after order updated.'
            // ],
            "coupon_main_to_subsite" => [
                'title' => 'Coupons Sync',
                'info' => 'Sync create and update coupons.'
            ],
            "coupon_trash" => [
                'title' => 'Trash Coupon',
                'info' => 'Trash coupon from main-site but not permanently delete.'
            ],
            "coupon_restore" => [
                'title' => 'Coupon Restore', 
                'info' => 'Coupon restore again'
            ],
            "customer_subsite_to_main" => [
                'title' => 'Enable Customers Sync',
                'info' => 'Enable Customers Sync'
            ],
            "customer_update_existing_customer" => [
                'title' => 'Update Existing Customer',
                'info' => 'Update Existing Customer'
            ],
            "customer_delete" => [
                'title' => 'Delete Customer',
                'info' => 'Delete Customer'
            ],
        ];

        return $default_settings_info;
    }

}



// Check site settings
if (!function_exists('mipl_wc_sync_get_sync_setting')) {

    function mipl_wc_sync_get_sync_setting( $setting_name) {
        
        $saved_settings = get_option('_mipl_wc_sync_settings');
        if(!empty($saved_settings)){
            $saved_settings = json_decode($saved_settings, true);
        }else{
            $saved_settings = array();
        }
        
        $saved_sync_settings = array();
        if(isset($saved_settings['sync_items'])){
            $saved_sync_settings = $saved_settings['sync_items'];
        }
     
        if ( !isset($saved_sync_settings[$setting_name]) ) {
            return false;
        }

        return $saved_sync_settings[$setting_name];

    }

}


// Check site settings
if (!function_exists('mipl_wc_sync_product_sync_setting')) {

    function mipl_wc_sync_product_sync_setting() {

        $product_sync_details = mipl_wc_sync_get_sync_setting('product_sync_details');
        
        $sync_settings = array();
        
        if($product_sync_details == 'all'){
            $ex_sync_settings = mipl_wc_sync_get_sync_setting("product_sync_exclude_details");

            $all_settings = mipl_wc_sync_get_default_settings('product_sync_include_details');
            if(empty($ex_sync_settings)){ $ex_sync_settings = array(); }
            $sync_settings = array_diff($all_settings,$ex_sync_settings);
        }else{
            $sync_settings = mipl_wc_sync_get_sync_setting("product_sync_include_details");
            if(empty($sync_settings)){ $sync_settings = array(); }
        }

        return $sync_settings;

    }

}



// Add documentation link in help box
if (!function_exists('mipl_wc_sync_help_box')) {

    function mipl_wc_sync_help_box() {
        ob_start();
        $mipl_wc_documentations_links = array(
            array(
                'link' => 'https://store.mulika.in/documentation/mipl-wc-multisite-sync/integrate-of-woocommerce-synchronization/',
                'title' => 'Documentation'
            ),
            array(
                'link' => 'https://store.mulika.in/product/mipl-wc-multisite-sync/',
                'title' => 'Support/Suggestions'
            )
        );

        foreach ($mipl_wc_documentations_links as $doc) {
            // $mipl_wc_documentations_link = $doc['link'].$doc['title'];
            $mipl_wc_documentations_link = $doc['link'];
            $link = apply_filters('mipl_wc_documentation_link_filter', $mipl_wc_documentations_link);
            ?>
            <li><a href="<?php echo esc_url($link) ?>" target="_blank"><?php echo esc_html($doc['title']); ?></a></li>
            <?php
        }
        $document_links = ob_get_contents();
        ob_get_clean();
        return $document_links;
    }

}

if (!function_exists('mipl_wc_sync_get_file_content')) {
    function mipl_wc_sync_get_file_content($local_file){

        global $wp_filesystem;

        require_once ( ABSPATH . '/wp-admin/includes/file.php' );
        WP_Filesystem();
        
        $content = '';

        if ( $wp_filesystem->exists( $local_file ) ) {
            $content = $wp_filesystem->get_contents( $local_file );
        }

        return $content;

    }
}
    
    
if (!function_exists('mipl_wc_sync_put_file_content')) {
    function mipl_wc_sync_put_file_content($local_file, $content){
    
        global $wp_filesystem;
    
        require_once ( ABSPATH . '/wp-admin/includes/file.php' );
        WP_Filesystem();
    
        $wp_filesystem->put_contents( $local_file, $content );
    
    }
}

// Check allow unsafe url 
if (!function_exists('mipl_wc_sync_check_unsafe_allowed')) {
    function mipl_wc_sync_check_unsafe_allowed($site_url){

        $response = wp_remote_get($site_url.'/?mipl_action=mipl-allow-unsale-allow-installed', [
            'sslverify' => false,
            'method'    => 'HEAD',
        ]);

        if( is_wp_error($response) ){
            return false;
        }

        $headers = wp_remote_retrieve_headers( $response );

        if( isset($headers['mipl-allow-unsafe-ssl']) ){
            return true;
        }

        return false;

    }
}

// Check allow unsafe url 
if (!function_exists('mipl_wc_sync_check_verify_ssl_url')) {
    function mipl_wc_sync_check_verify_ssl_url($req_url){

        $response = wp_remote_get($req_url, [
            'sslverify' => true,
            'timeout'   => 5,
            'method'    => 'HEAD',
        ]);

        if( is_wp_error($response) ){
            return false;
        }

        return true;
        
    }
}


// Check allow unsafe url 
if (!function_exists('mipl_wc_sync_get_post_modified_time')) {
    function mipl_wc_sync_get_post_modified_time($post_id){

        global $wpdb;

        $result = $wpdb->get_row($wpdb->prepare(
            "SELECT `post_modified` FROM $wpdb->posts WHERE `ID` = %d",
            $post_id
        ));

        if ( $result && isset( $result->post_modified ) ) {
            return $result->post_modified;
        }
    
        return false;

    }
}



// Check all meta keys 
if (!function_exists('mipl_wc_sync_get_all_meta_keys')) {
    function mipl_wc_sync_get_all_meta_keys(){

        global $wpdb;

        $meta_keys = $wpdb->get_col("SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE meta_key NOT IN (
            '_sku', '_regular_price', '_sale_price', '_price', '_stock_status', '_stock', '_manage_stock', 
            '_backorders', '_sold_individually', '_weight', '_length', '_width', '_height', '_product_attributes','_visibility','_downloadable', '_virtual', '_download_limit', '_download_expiry', '_product_version', '_total_sales','_downloadable_files','_wp_page_template','_wp_attached_file','_wp_attachment_metadata','_edit_last','_edit_lock','total_sales','_tax_status','_tax_class','_wc_average_rating','_wc_review_count',' _wp_old_slug','_wp_old_slug','_thumbnail_id','_global_unique_id','_upsell_ids','_crosssell_ids','_product_image_gallery','_variation_description','attribute_color','attribute_weight','_sale_price_dates_from','_sale_price_dates_to','attribute_size','_wc_rating_count','_low_stock_amount','_purchase_note','attribute_brand','_children',
            'coupon_amount', 'discount_type', 'individual_use', 'usage_limit', 'usage_limit_per_user', 
            'limit_usage_to_x_items', 'usage_count', 'date_expires', 'free_shipping', 'exclude_sale_items','minimum_amount', 'maximum_amount', 'product_ids', 'exclude_product_ids', 'product_categories','exclude_product_categories', 'coupon_type','exclude_product_brands','product_brands','_used_by','_billing_first_name', '_billing_last_name', '_billing_address_1', '_billing_address_2', '_billing_city','_billing_postcode', '_billing_country', '_billing_state', '_billing_email', '_billing_phone','_shipping_first_name', '_shipping_last_name', '_shipping_address_1', '_shipping_address_2', '_shipping_city', '_shipping_postcode', '_shipping_country', '_shipping_state', '_shipping_email','_shipping_phone', '_order_key', '_order_currency', '_order_total', '_payment_method','_payment_method_title','_order_shipping', '_order_tax', '_completed', '_customer_user', '_customer_email', '_customer_ip_address','_customer_user_agent', '_discount_amount', '_discount_tax', '_order_item_id', '_shipping_tax', '_order_status','_refund_amount','_original_id','_wc_attachment_source','_product_url','Attribute_logo','_wp_trash_meta_status','_wp_trash_meta_time','_wp_desired_post_slug','customer_email','_button_text'
        ) AND meta_key NOT LIKE '_mipl%';
        ");

        return $meta_keys;

    }
}


// Store notifications
if (!function_exists('mipl_wc_sync_option_add_notice')) {
    function mipl_wc_sync_option_add_notice($type, $message) {
        $user_id = get_current_user_id();
        if (!$user_id) {
            $user_id = 'guest';
        }

        $option_name = '_mipl_wc_sync_admin_notices_' . sanitize_key($type) . '_' . $user_id;
        $notices = get_option($option_name, []);

        if (!is_array($notices)) {
            $notices = [$notices];
        }

        if (!in_array($message, $notices, true)) {
            $notices[] = $message;
            update_option($option_name, $notices);
        }
    }
}


//  Get error message
if ( ! function_exists( 'mipl_wc_sync_get_error_message' ) ) {
    function mipl_wc_sync_get_error_message( $e ) {
        
        $log_message = is_object( $e ) && method_exists( $e, 'getMessage' ) ? $e->getMessage() : (string) $e;

        if("JSON ERROR: Syntax error" == $log_message) {
            mipl_wc_sync_pro_save_log([
                'time'          => current_time('Y-m-d h:i:s'),
                'type'          => '',
                'id'            => '',
                'reference-id'  => '',
                'site-from'     => '',
                'site-to'       => '',
                'message' => "Please check the following things:<br>- Check Api keys access read/write<br>- Requested endpoint URL is working or not<br>- Save parmalink<br>-Re-save Synchronization settings",
                'status'        => 'Failed',
            ]);
        }

        return $log_message;

    }
    
}


if ( ! function_exists( 'mipl_wc_sync_update_attr_ref' ) ) {
    function mipl_wc_sync_update_attr_ref( $attr_slug, $data = null ) {

        $stored = get_option('mipl_wc_sync_attr_ref_data');

        if ( is_string( $stored ) ) {
            $decoded = json_decode( $stored, true );
            $stored = is_array( $decoded ) ? $decoded : [];
        }

        if ( empty( $stored ) || ! is_array( $stored ) ) {
            $stored = [];
        }

        if ( is_array( $attr_slug ) && is_null( $data ) ) {
            foreach ( $attr_slug as $slug => $attr_data ) {
                $stored[ $slug ] = $attr_data;
            }
        }elseif ( is_string( $attr_slug ) && is_array( $data ) ) {
            $stored[ $attr_slug ] = $data;
        }

        update_option( 'mipl_wc_sync_attr_ref_data', wp_json_encode( $stored ) );
    }
}


// Get subsite product ref id
if (!function_exists('mipl_wc_sync_get_subsite_product_include_ids')) {

    function mipl_wc_sync_get_subsite_product_include_ids($product_ids) {
        
        $subsite_product_ids = array();

        foreach ($product_ids as $product_id) {

            $reference_details = get_post_meta($product_id, '_mipl_wc_sync_reference_details', true);

            if (empty($reference_details)) {
                continue;
            }

            $reference_details = json_decode($reference_details, true);

            foreach($reference_details as $item){
                $subsite_product_ids[$product_id] = $item['id'];
                break;
            }

        }

        return $subsite_product_ids;
        
    }

}



if ( ! function_exists( 'mipl_wc_sync_get_batch_sizes' ) ) {
  
    function mipl_wc_sync_get_batch_sizes( $batch_type = '' ) {

        $saved_settings = get_option('_mipl_wc_sync_settings');
        if(!empty($saved_settings)){
            $saved_settings = json_decode($saved_settings, true);
        }
        if(empty($saved_settings)){ $saved_settings = array(); }
         
        $batch_size =5;

        if($batch_type == "variation_batch"){
            $batch_size = 25;
        }

        if( isset( $saved_settings[ $batch_type ] )){
            $batch_size = $saved_settings[ $batch_type ];
        }

        return $batch_size;
    }
}


// Remove all mipl meta keys
if (!function_exists('mipl_wc_sync_remove_meta_key')) {

    function mipl_wc_sync_remove_meta_key($meta_data) {

        foreach ($meta_data as $meta_index => $meta_item) {

            if(is_array($meta_item)){
                if (strpos($meta_item['key'], "_mipl_wc_sync_") === 0) {
                    unset($meta_data[$meta_index]);
                }
            }elseif(is_object($meta_item)){
                if (strpos($meta_item->key, "_mipl_wc_sync_") === 0) {
                    unset($meta_data[$meta_index]);
                }
            }
    
        }

        return $meta_data;
    }

}



if (!function_exists('mipl_wc_sync_get_attr_ref')) {
function mipl_wc_sync_get_attr_ref($attr_slug) {
    
    $attr_data = [];
    
    $mipl_wc_attritubte_ref_data = get_option('mipl_wc_sync_attr_ref_data');
    if( trim($mipl_wc_attritubte_ref_data) != '' ){
        $mipl_wc_attritubte_ref_data = json_decode($mipl_wc_attritubte_ref_data, true);
    }

    if( isset($mipl_wc_attritubte_ref_data[$attr_slug]) ){
        $attr_data = $mipl_wc_attritubte_ref_data[$attr_slug];
    }

    return $attr_data;
      
}
}



if ( ! function_exists( 'mipl_wc_sync_get_order_synced_notes' ) ) {
   
    function mipl_wc_sync_get_order_synced_notes( $order_id ) {

        if ( empty( $order_id ) ) {
            return false;
        }

        $notes = get_post_meta( $order_id, '_mipl_wc_sync_ref_order_note_id', true );

        if ( empty( $notes ) ) {
            $order = wc_get_order( $order_id );
            if ( $order ) {
                $notes = $order->get_meta( '_mipl_wc_sync_ref_order_note_id' );
            }
        }

        return ! empty( $notes ) ? $notes : false;
    }
}


// Get mainsite order ref id
if ( ! function_exists( 'mipl_wc_sync_get_mainsite_order_ref_id' ) ) {

    function mipl_wc_sync_get_mainsite_order_ref_id( $order_id ) {

        global $wpdb;

        $order_id = absint( $order_id );

        if ( empty($order_id)) {
            return null;
        }

        $meta_key = '_mipl_wc_sync_ref_order_id';

        $result = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %d",
                $meta_key,
                $order_id
            )
        );
        if ( $result ) {
            return (int) $result;
        }

        if ( $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $wpdb->prefix . 'wc_orders_meta' ) ) ) {
   
            $result = $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT order_id FROM " . $wpdb->prefix . "wc_orders_meta WHERE meta_key = %s AND meta_value = %d",
                    $meta_key,
                    $order_id
                )
            );

            if ( $result ) {
                return (int) $result;
            }
        }

        return null;
    }

}