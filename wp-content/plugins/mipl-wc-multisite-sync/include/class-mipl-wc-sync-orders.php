<?php

namespace MIPL_WC_Sync;

Class MIPL_WC_Sync_Orders {

    use MIPL_WC_SYNC_API_Client;

    public $error;
    public $product_obj;
    public $customer_obj;

    function __construct($core_object) {

        $this->product_obj = $core_object->product_obj;
        $this->customer_obj = $core_object->customer_obj;
        $this->error = array();

    }


    function display_order_cron_notice_messages_s2m() {

        $order_sync_settings = mipl_wc_sync_get_sync_setting('order_subsite_to_mainsite');
        if ($order_sync_settings != '1') {
            return;
        }

        $saved_order_ids      = get_option('_mipl_wc_sync_last_updated_orders_s2m');
        $saved_temp_order_ids = get_option('_mipl_wc_sync_last_temp_updated_orders_s2m');

        $saved_order_ids      = !empty($saved_order_ids) ? json_decode($saved_order_ids, true) : [];
        $saved_temp_order_ids = !empty($saved_temp_order_ids) ? json_decode($saved_temp_order_ids, true) : [];

        if (!empty($saved_temp_order_ids)) {
            foreach ($saved_temp_order_ids as $key => $temp_order_ids) {

                $existing_order_ids = isset($saved_order_ids[$key]) ? $saved_order_ids[$key] : [];

                if (!empty($temp_order_ids)) {
                    $saved_order_ids[$key] = array_unique(array_merge(
                        is_array($existing_order_ids) ? $existing_order_ids : [],
                        is_array($temp_order_ids) ? $temp_order_ids : []
                    ));
                }
            }
        }

        if (empty($saved_order_ids)) {
            return;
        }

        $order_count = is_array($saved_order_ids) ? count($saved_order_ids) : 0;
        if ($order_count == 0) {
            return;
        }

        $saved_settings = get_option('_mipl_wc_sync_settings');
        $saved_settings = !empty($saved_settings) ? json_decode($saved_settings, true) : [];

        if (empty($saved_settings)) {
            return;
        }

        $site_url = isset($saved_settings['subsite_url']) ? $saved_settings['subsite_url'] : '';

        $order_ids_attr = esc_attr(wp_json_encode($saved_order_ids));

        $buttons_html  = '<a href="#" class="mipl_wc_sync_common_scheduled_orders_s2m" ';
        $buttons_html .= 'data-order-ids="' . $order_ids_attr . '" ';
        $buttons_html .= 'style="margin-left:8px;margin-right:8px;">Sync</a>';

        $buttons_html .= '<a href="#" class="mipl_wc_sync_abort_order_sync_s2m" ';
        $buttons_html .= 'style="color:red; margin-left:8px;">Abort</a>';

        $notice_message = sprintf(
            '<strong>%d</strong> Orders scheduled - <strong>%s</strong>. %s',
            $order_count,
            esc_html($site_url),
            $buttons_html
        );

        echo '<div class="notice notice-info is-dismissible mipl_wc_sync_order_notice_wrapper" style="padding:10px;">';
        echo '<h3 style="margin:0 0 10px 0;font-size:15px;">Orders Sync - from Substore (MIPL MultiStore Sync)</h3>';
        echo '<hr>' . $notice_message;
        echo '</div>';
    }

    //
    function abort_scheduled_orders_s2m(){

        delete_option("_mipl_wc_sync_last_updated_orders_s2m");
        delete_option("_mipl_wc_sync_last_temp_updated_orders_s2m");
        
        die();
    
    }

    
    // Sync order using corn scheduled
    function process_scheduled_orders_s2m() {

        $order_setting = mipl_wc_sync_get_sync_setting('order_subsite_to_mainsite');

        if ($order_setting != '1') {
            return;
        }

        $saved_order_ids = json_decode(get_option('_mipl_wc_sync_last_updated_orders_s2m'), true) ?: [];
        $temp_order_ids  = json_decode(get_option('_mipl_wc_sync_last_temp_updated_orders_s2m'), true) ?: [];

        if (empty($saved_order_ids) && empty($temp_order_ids)) {
            return false;
        }

        mipl_wc_sync_save_log([
            'time' => current_time('Y-m-d h:i:s'),
            'type' => 'Order',
            'id' => '',
            'reference-id' => '',
            'site-from' => 'Subsite',
            'site-to' => 'Mainsite',
            'message' => "Corn orders synchronization started!",
            'status' => 'Success',
        ]);
        
        
        $all_updated_ids = [];
        $all_updated_ids = array_values(array_unique(array_merge($saved_order_ids, $temp_order_ids)));

        update_option('_mipl_wc_sync_last_temp_updated_orders_s2m', wp_json_encode($all_updated_ids));
        update_option('_mipl_wc_sync_last_updated_orders_s2m', '');

        $max_orders_per_run = mipl_wc_sync_get_batch_sizes('order_batch');
        $processed_count    = 0;

        $remaining_slots = $max_orders_per_run - $processed_count;
        if ($remaining_slots <= 0) {
            return;
        }

        $orders_to_sync = array_slice($all_updated_ids, 0, $remaining_slots);

        $order_decoded_data =[];

        try {
            $order_data = $this->fetch_client("subsite")->get('orders/', [
                'include'  => $orders_to_sync,
                'per_page' => count($orders_to_sync)
            ]);
            $order_decoded_data = json_decode(wp_json_encode($order_data), true);
        } catch (\Throwable $e) {
            $this->error[] = mipl_wc_sync_get_error_message($e);
        }

        if (empty($order_decoded_data)) {
            return;
        }

        $batch_array = ['create' => [], 'update' => []];

        foreach ($order_decoded_data as $order_decoded) {
            $subsite_order_id = $order_decoded['id'] ?? '';
            if (!$subsite_order_id) {
                continue;
            }

            $mainsite_order_id = mipl_wc_sync_get_mainsite_order_ref_id($subsite_order_id);

            if (empty($mainsite_order_id) || !get_post_status($mainsite_order_id)) {
                $batch_array['create'][] = [
                    'mainsite_order_id' => null,
                    'subsite_order_id'  => $subsite_order_id,
                    'order_data'        => $order_decoded,
                ];
            } else {
                $batch_array['update'][] = [
                    'mainsite_order_id' => $mainsite_order_id,
                    'subsite_order_id'  => $subsite_order_id,
                    'order_data'        => $order_decoded,
                ];
            }
        }

        if (!empty($batch_array['create']) || !empty($batch_array['update'])) {
            $this->order_sync_batch_s2m($batch_array);

            foreach ($batch_array as $batch_orders) {
                foreach ($batch_orders as $order_entry) {

                    $subsite_order_id = $order_entry['subsite_order_id'];

                    $order_key = array_search($subsite_order_id, $all_updated_ids);

                    if ($order_key !== false) {
                        unset($all_updated_ids[$order_key]);
                        $all_updated_ids = array_values($all_updated_ids);
                    }

                    $processed_count++;
                    if ($processed_count >= $max_orders_per_run) {
                        break 2;
                    }

                }
            }
        }
        
        update_option('_mipl_wc_sync_last_temp_updated_orders_s2m', wp_json_encode($all_updated_ids));

        mipl_wc_sync_save_log([
            'time' => current_time('Y-m-d h:i:s'),
            'type' => 'Order',
            'id' => '',
            'reference-id' => '',
            'site-from' => 'Subsite',
            'site-to' => 'Mainsite',
            'message' => "Corn orders synchronization ended!",
            'status' => 'Success',
        ]);
        
    }


    // Sync scheduled products
    function sync_scheduled_products_during_order($all_product_ids) {

        if (empty($line_items)) {
            return;
        }

        $product_sync_settings = mipl_wc_sync_get_sync_setting('product_sync_sub_to_main');
        if ($product_sync_settings != '1') {
            return;
        }

        $saved_product_ids = json_decode(get_option('_mipl_wc_sync_scheduled_product_ids_s2m', '{}'), true);
        $saved_temp_product_ids = json_decode(get_option('_mipl_wc_sync_scheduled_temp_product_ids_s2m', '{}'), true);

        $saved_product_ids = $saved_product_ids ?: [];
        $saved_temp_product_ids = $saved_temp_product_ids ?: [];

        $saved_site_product_ids = array_unique(array_merge($saved_product_ids, $saved_temp_product_ids));
        
        $scheduled_product_ids = [];
        if(!empty($saved_site_product_ids) && !empty($all_product_ids)){
            
            foreach($all_product_ids as $product_id){

                if (in_array($product_id, $saved_site_product_ids)) {
                    $scheduled_product_ids[] = $product_id;
                }
            }
        }

        if(!empty($scheduled_product_ids)){
    
            $products = $this->product_obj->get_site_product_data($scheduled_product_ids);

            $this->product_obj->sync_product_subsite_to_mainsite_new($products); 
            $this->product_obj->sync_related_products_from_sites();

        }

    }


    // Order sync subsite to mainsite
    function create_order($order_info, $site) {

        if (empty($order_info['id'])) {
            return false;
        }

        $ref_order_id = $order_info['id'];

        //Fee lines
        $orders_fee_line = array();
        if (!empty($order_info['fee_lines'])) {
            foreach ($order_info['fee_lines'] as $fee_lines) {
                $orders_fee = array();
                $orders_fee['name'] = $fee_lines['name'];
                $orders_fee['tax_class'] = $fee_lines['tax_class'];
                $orders_fee['tax_status'] = $fee_lines['tax_status'];
                $orders_fee['total'] = $fee_lines['total'];
                $orders_fee['meta_data'] = $fee_lines['meta_data'];
                $orders_fee_line[] = $orders_fee;
            }
        }

        //Shipping lines
        $shipping_details = array();
        if (!empty($order_info['shipping_lines'])) {
            foreach ($order_info['shipping_lines'] as $shipping_info) {
                $orders_ship = array();
                $orders_ship['method_id'] = $shipping_info['method_id'];
                $orders_ship['method_title'] = $shipping_info['method_title'];
                $orders_ship['total'] = $shipping_info['total'];
                $orders_ship['meta_data'] = $shipping_info['meta_data'];
                $shipping_details[] = $orders_ship;
            }
        }

        //Tax lines
        $orders_tax_line = array();
        if (!empty($order_info['tax_lines'])) {
            foreach ($order_info['tax_lines'] as $tax_value) {
                $orders_tax['meta_data'] = $tax_value['meta_data'];
                $orders_tax_line[] = $orders_tax;
            }
        }

        //Coupon Lines
        $coupons_data = array();
        if (!empty($order_info['coupon_lines'])) {
            foreach ($order_info['coupon_lines'] as $coupon_value) {

                $this->coupon_sync_subsite_to_mainsite_during_order_sync($coupon_value['code']);

                $coupon_info['code'] = $coupon_value['code'];
                $coupon_info['meta_data'] = $coupon_value['meta_data'];
                $coupons_data[] = $coupon_info;
            }
        }

        //Line items
        $line_item = array();
        if (!empty($order_info['line_items'])) {
            foreach ($order_info['line_items'] as $product_info) {

                $product_ref_id = '';
                $meta_key = '_mipl_wc_sync_product_reference_id';
                $meta_value = $product_info['product_id'];

                $product_ref_id = mipl_wc_sync_get_post_meta($meta_key, $meta_value);

                $product_creating_data = '';
                if (empty($product_ref_id)) {
                    try {
                        $product_creating_data = $this->fetch_client('subsite')->get('products/' . $product_info['product_id']);
                    } catch (\Throwable $e) {
                        $this->error['subsite'] = mipl_wc_sync_get_error_message($e);
                    }

                    if (!empty($product_creating_data)) {
                        $product_encode_data = wp_json_encode($product_creating_data);
                        $product_decoded_data = json_decode($product_encode_data, true);
                        $product_decoded_data['status'] = 'draft';
                        $this->product_obj->sync_product_subsite_to_mainsite($product_decoded_data);
                        $meta_key = '_mipl_wc_sync_product_reference_id';
                        $meta_value = $product_info['product_id'];
                        $product_ref_id = mipl_wc_sync_get_post_meta($meta_key, $meta_value);
                    }
                }

                if (!empty($product_info['variation_id'])) {
                    $meta_key = '_mipl_wc_sync_variations_details';
                    $meta_value = $product_info['variation_id'];
                    $variation_id = mipl_wc_sync_get_post_meta($meta_key, $meta_value);
                } else {
                    $variation_id = 0;
                }

                $order_line_item = array();
                $order_line_item['name'] = $product_info['name'];
                $order_line_item['product_id'] = $product_ref_id;
                $order_line_item['variation_id'] = $variation_id;
                $order_line_item['quantity'] = $product_info['quantity'];
                $order_line_item['tax_class'] = $product_info['tax_class'];
                $order_line_item['subtotal'] = $product_info['subtotal'];
                $order_line_item['total'] = $product_info['total'];
                $order_line_item['meta_data'] = $product_info['meta_data'];

                $line_item[] = $order_line_item;
            }
        }

        $custom_meta_data = array();
        if(!empty($order_info['meta_data'])){
            foreach($order_info['meta_data'] as $meta_data){
                unset($meta_data['id']);
                $custom_meta_data[] = $meta_data;
            }
        }

        // Match customer id
        $site_customer_id = $order_info['customer_id'];

        if ( is_multisite() ) {

            $saved_settings = array();
            $site_url = "";
            $saved_settings = get_option('_mipl_wc_sync_settings');
            if (!empty($saved_settings)) {
                $saved_settings = json_decode($saved_settings, true);
                if (isset($saved_settings['subsite_url']) && (!empty($saved_settings['subsite_url']))) {
                    $site_url = $saved_settings['subsite_url'];
                }
            }

            if(!empty($site_url)){

                $parsed = parse_url($site_url);
                $domain = $parsed['host'];
                $path   = isset($parsed['path']) ? trailingslashit($parsed['path']) : '/';
                $sub_site_id = get_blog_id_from_url($domain, $path);

                if ($sub_site_id) {
                    $site_id = get_current_blog_id();
                    add_user_to_blog($site_id, $site_customer_id, 'customer');
                }

            }
        }

        $cust_id = 0;
        if (!empty($site_customer_id)) {

            $site_customer = array();
            try {
                $site_customer = $this->fetch_client('subsite')->get('customers/' . $order_info['customer_id']);
            } catch (\Throwable $e) {
                $this->error['subsite'] = mipl_wc_sync_get_error_message($e);
            }

            if(!empty($site_customer)){
                $users = email_exists($site_customer->email);

                if ($users == false) {
                    $customer_encode_data = wp_json_encode($site_customer);
                    $customer_decoded_data = json_decode($customer_encode_data, true);
                    $this->customer_obj->customer_sync($customer_decoded_data,false);
                    $user_id = email_exists($site_customer->email);
                    if($user_id){
                        $cust_id = $user_id; 
                    }
                } else {
                    $cust_id = $users;
                }
            }

        }

        $orders = [
            'transaction_id' => $order_info['transaction_id'],
            'customer_note' => $order_info['customer_note'],
            'customer_id' => $cust_id,
            'status' => $order_info['status'],
            'billing' => $order_info['billing'],
            'shipping' => $order_info['shipping'],
            'line_items' => $line_item,
            'shipping_lines' => $shipping_details,
            'fee_lines' => $orders_fee_line,
            'coupon_lines' => $coupons_data,
            'payment_method' => $order_info['payment_method'],
            'tax_lines' => $orders_tax_line,
            'total_tax' => $order_info['total_tax'],
            'total' => $order_info['total'],
            'currency_symbol' => $order_info['currency_symbol'],
            'currency' => $order_info['currency'],
            'payment_url' => $order_info['payment_url'],
            'is_editable' => $order_info['is_editable'],
            'needs_payment' => $order_info['needs_payment'],
            'needs_processing' => $order_info['needs_processing'],
            'payment_method_title' => $order_info['payment_method_title'],
            'meta_data'=>$custom_meta_data
        ];

        add_filter( 'woocommerce_email_enabled_new_order', '__return_false' );
        add_filter( 'woocommerce_email_recipient_customer_on_hold_order', '__return_false' );
        add_filter( 'woocommerce_email_recipient_customer_processing_order', '__return_false' );

        $result = mipl_wc_json_create_item("orders",$orders);

        $order_result_id = "";
        if(!empty($result) && !empty($result['status']) && $result['status'] == 'success'){
            $created_order_res = $result['data'];
            if(!empty($created_order_res)){
                
                $order_result_id = $created_order_res['id'];

                update_post_meta($order_result_id, '_mipl_wc_sync_ref_order_id', sanitize_text_field($ref_order_id));
                update_post_meta($order_result_id, '_mipl_wc_sync_subsite', sanitize_text_field($site));

                // Store tax error message if not same both sites
                $this->match_tax_classes_and_rates($order_result_id, $order_info['tax_lines']);

                try {
                    $order_notes = $this->fetch_client('subsite')->get('orders/' . $ref_order_id . '/notes');
                } catch (\Throwable $e) {
                    $this->error['subsite'] = mipl_wc_sync_get_error_message($e);
                }

                if (!empty($order_notes) && (!empty($order_result_id))) {
                    foreach ($order_notes as $notes_data) {
                        $order_note_id = $notes_data->id;
                        unset($notes_data->id);
                        
                        $notes_data->order_id = $order_result_id;
                        $order_response = mipl_wc_json_create_item('orders/' . $order_result_id . '/notes', $notes_data);

                        if(!empty($order_response) && !empty($order_response['status']) && $order_response['status'] == 'success'){
                            $created_order_notes_res = $order_response['data'];

                            if(!empty($created_order_notes_res)){
                                $notes_ref_detailes[$order_note_id] = $created_order_notes_res['id'];
                                update_post_meta($order_result_id, '_mipl_wc_sync_ref_order_note_id', wp_json_encode($notes_ref_detailes));
                            }
                        }
                    }
                }

                $status = "Success";
                $message = "Create order sync completed!";

            }
        }else{

            $status = "Failed";
            $message = "Create order sync incompleted!" . $result['error_message'];

        }

        $csv_array = [
            'time' => current_time('Y-m-d h:i:s'),
            'type' => 'Order',
            'id' => $order_result_id,
            'reference-id' => $ref_order_id,
            'site-from' => 'Subsite',
            'site-to' => 'Mainsite',
            'message' => $message,
            'status' => $status,
        ];

        if (!empty($csv_array)) {
            mipl_wc_sync_save_log($csv_array);
        }


    }


    // Update order subsite to mainsite
    function update_order($order_info, $site) {
      
        $ref_order_id = $order_info['id'];
        unset($order_info['id']);

        $meta_key = '_mipl_wc_sync_ref_order_id';
        $meta_value = $ref_order_id;
        $mainsite_order_id = mipl_wc_sync_get_post_meta($meta_key, $meta_value);

        if (empty($mainsite_order_id)) {
            return false;
        }
        
        //Fee lines
        $orders_fee_line = array();
        if (!empty($order_info['fee_lines'])) {
            foreach ($order_info['fee_lines'] as $fee_lines) {
                $orders_fee = array();
                $orders_fee['name'] = $fee_lines['name'];
                $orders_fee['tax_class'] = $fee_lines['tax_class'];
                $orders_fee['tax_status'] = $fee_lines['tax_status'];
                $orders_fee['total'] = $fee_lines['total'];
                $orders_fee['meta_data'] = $fee_lines['meta_data'];
                $orders_fee_line[] = $orders_fee;
            }
        }
  
        //Shipping lines
        $shipping_details = array();
        if (!empty($order_info['shipping_lines'])) {
            foreach ($order_info['shipping_lines'] as $shipping_info) {
                $orders_ship = array();
                $orders_ship['method_id'] = $shipping_info['method_id'];
                $orders_ship['method_title'] = $shipping_info['method_title'];
                $orders_ship['total'] = $shipping_info['total'];
                $orders_ship['meta_data'] = $shipping_info['meta_data'];
                $shipping_details[] = $orders_ship;
            }
        }

        //Tax lines
        $orders_tax_line = array();
        if (!empty($order_info['tax_lines'])) {
            foreach ($order_info['tax_lines'] as $tax_value) {
                $orders_tax['meta_data'] = $tax_value['meta_data'];
                $orders_tax_line[] = $orders_tax;
            }
        }

        //Coupon Lines
        $coupons_data = array();
        if (!empty($order_info['coupon_lines'])) {
            foreach ($order_info['coupon_lines'] as $coupon_value) {

                $this->coupon_sync_subsite_to_mainsite_during_order_sync($coupon_value['code']);

                $coupon_info['code'] = $coupon_value['code'];
                $coupon_info['meta_data'] = $coupon_value['meta_data'];
                $coupons_data[] = $coupon_info;
            }
        }

        //Line items
        $line_item = array();
        if (!empty($order_info['line_items'])) {
            foreach ($order_info['line_items'] as $product_info) {

                $product_ref_id = '';
                $meta_key = '_mipl_wc_sync_product_reference_id';
                $meta_value = $product_info['product_id'];

                $product_ref_id = mipl_wc_sync_get_post_meta($meta_key, $meta_value);

                $product_creating_data = '';
                if (empty($product_ref_id)) {
                    try {
                        $product_creating_data = $this->fetch_client('subsite')->get('products/' . $product_info['product_id']);
                    } catch (\Throwable $e) {
                        $this->error['subsite'] = mipl_wc_sync_get_error_message($e);
                    }

                    if (!empty($product_creating_data)) {
                        $product_encode_data = wp_json_encode($product_creating_data);
                        $product_decoded_data = json_decode($product_encode_data, true);
                        $product_decoded_data['status'] = 'draft';
                        $this->product_obj->sync_product_subsite_to_mainsite($product_decoded_data);
                        $meta_key = '_mipl_wc_sync_product_reference_id';
                        $meta_value = $product_info['product_id'];
                        $product_ref_id = mipl_wc_sync_get_post_meta($meta_key, $meta_value);
                    }
                }

                if (!empty($product_info['variation_id'])) {
                    $meta_key = '_mipl_wc_sync_variation_ref_id';
                    $meta_value = $product_info['variation_id'];
                    $variation_id = mipl_wc_sync_get_post_meta($meta_key, $meta_value);
                } else {
                    $variation_id = 0;
                }

                $order_line_item = array();
                $order_line_item['name'] = $product_info['name'];
                $order_line_item['product_id'] = $product_ref_id;
                $order_line_item['variation_id'] = $variation_id;
                $order_line_item['quantity'] = $product_info['quantity'];
                $order_line_item['tax_class'] = $product_info['tax_class'];
                $order_line_item['subtotal'] = $product_info['subtotal'];
                $order_line_item['total'] = $product_info['total'];
                $order_line_item['meta_data'] = $product_info['meta_data'];

                $line_item[] = $order_line_item;
            }
        }
        
        $custom_meta_data = array();
        if(!empty($order_info['meta_data'])){
            foreach($order_info['meta_data'] as $meta_data){
                unset($meta_data['id']);
                $custom_meta_data[] = $meta_data;
            }
        }

        // Remove existing line-item, fee-lines and shipping-lines
        if (!empty($mainsite_order_id)) {
            $new_order_data = wc_get_order($mainsite_order_id);
            if(!empty($new_order_data)){
                $items = (array) $new_order_data->get_items(array('line_item', 'fee', 'shipping'));
                foreach ($items as $item_id => $item) {
                    if (!empty($item_id)) {
                        $remove_order_item_response = $new_order_data->remove_item($item_id);
                    }
                }
                $new_order_data->calculate_totals();
            }
        }

        // Match customer id
        $site_customer_id = $order_info['customer_id'];

        if ( is_multisite() ) {

            $saved_settings = array();
            $site_url = "";
            $saved_settings = get_option('_mipl_wc_sync_settings');
            if (!empty($saved_settings)) {
                $saved_settings = json_decode($saved_settings, true);
                if (isset($saved_settings['subsite_url']) && (!empty($saved_settings['subsite_url']))) {
                    $site_url = $saved_settings['subsite_url'];
                }
            }

            if(!empty($site_url)){

                $parsed = parse_url($site_url);
                $domain = $parsed['host'];
                $path   = isset($parsed['path']) ? trailingslashit($parsed['path']) : '/';
                $sub_site_id = get_blog_id_from_url($domain, $path);

                if ($sub_site_id) {
                    $site_id = get_current_blog_id();
                    add_user_to_blog($site_id, $site_customer_id, 'customer');
                }

            }
        }

        $mainsite_customer_id = 0;
        $site_customer = "";
        if (!empty($site_customer_id)) {
            try {
                $site_customer = $this->fetch_client('subsite')->get('customers/' . $order_info['customer_id']);
            } catch (\Throwable $e) {
                $this->error['subsite'] = mipl_wc_sync_get_error_message($e);
            }

            if(!empty($site_customer)){
                $users = email_exists($site_customer->email);
                if ($users == false) {
                    $customer_encode_data = wp_json_encode($site_customer);
                    $customer_decoded_data = json_decode($customer_encode_data, true);
                    $this->customer_obj->customer_sync($customer_decoded_data,false);
                    $user_id = email_exists($site_customer->email);
                    if($user_id){
                        $mainsite_customer_id = $user_id; 
                    }
                } else {
                    $mainsite_customer_id = $users;
                }
            }
        } 
     
        $order_data = [
            'transaction_id' => $order_info['transaction_id'],
            'customer_note' => $order_info['customer_note'],
            'customer_id' => $mainsite_customer_id,
            'status' => $order_info['status'],
            'billing' => $order_info['billing'],
            'shipping' => $order_info['shipping'],
            'line_items' => $line_item,
            'shipping_lines' => $shipping_details,
            'fee_lines' => $orders_fee_line,
            'coupon_lines' => $coupons_data,
            'payment_method' => $order_info['payment_method'],
            'tax_lines' => $orders_tax_line,
            'total' => $order_info['total'],
            'total_tax' => $order_info['total_tax'],
            'currency_symbol' => $order_info['currency_symbol'],
            'payment_url' => $order_info['payment_url'],
            'is_editable' => $order_info['is_editable'],
            'needs_payment' => $order_info['needs_payment'],
            'needs_processing' => $order_info['needs_processing'],
            'payment_method_title' => $order_info['payment_method_title'],
            'currency' => $order_info['currency'],
            'meta_data'=>$custom_meta_data
        ];

        add_filter( 'woocommerce_email_recipient_customer_on_hold_order', '__return_false' );
        add_filter( 'woocommerce_email_recipient_customer_processing_order', '__return_false' );

        $order_result = mipl_wc_json_update_item("orders/".$mainsite_order_id,$order_data);

        $main_order_id = "";
        if (!empty($order_result) && !empty($order_result['status']) && $order_result['status']=='success') {
            $new_updated_data = $order_result['data'];
            if(!empty($new_updated_data)){
                $main_order_id = $new_updated_data['id'];

                $status = "Success";
                $message = "Update order sync completed!";
            }
        }else{
            $status = "Failed";
            $message = "Update order sync incompleted! " .$order_result['error_message'];

            $csv_array = [
                'time' => current_time('Y-m-d h:i:s'),
                'type' => 'Order',
                'id' => $mainsite_order_id,
                'reference-id' => $ref_order_id,
                'site-from' => 'Subsite',
                'site-to' => 'Mainsite',
                'message' => $message,
                'status' => $status,
            ];
    
            if (!empty($csv_array)) {
                mipl_wc_sync_save_log($csv_array);
            }

            return false;
        }

        // Order Notes
        $saved_notes_data = get_post_meta($main_order_id, '_mipl_wc_sync_ref_order_note_id', true);
        $notes_ref_key = array();
        $notes_ref_detailes = array();
        if (!empty($saved_notes_data)) {
            $notes_ref_detailes = json_decode($saved_notes_data, true);
            $notes_ref_key = array_keys($notes_ref_detailes);
            $notes_ref_value = array_values($notes_ref_detailes);
        }

        try {
            $order_notes = $this->fetch_client('subsite')->get('orders/' . $ref_order_id . '/notes');
        } catch (\Throwable $e) {
            $this->error['subsite'] = mipl_wc_sync_get_error_message($e);
        }

        $all_notes_ids = array();
        if (!empty($order_notes)) {
            foreach ($order_notes as $sub_order_ids) {
                $all_notes_ids[] = $sub_order_ids->id;
            }
        }

        $deleted_notes = array_diff($notes_ref_key, $all_notes_ids);

        // Delete notes
        if (!empty($deleted_notes)) {
            foreach ($deleted_notes as $deleted_id) {
                if (isset($notes_ref_detailes[$deleted_id])) {
                    $main_order_notes_id = $notes_ref_detailes[$deleted_id];
                    $note_delete = wc_delete_order_note($main_order_notes_id);
                    if ($note_delete) {
                        unset($notes_ref_detailes[$deleted_id]);
                        update_post_meta($main_order_id, '_mipl_wc_sync_ref_order_note_id', wp_json_encode($notes_ref_detailes));
                    }
                }
            }
        }

        // Create notes
        if (!empty($order_notes)) {
            foreach ($order_notes as $notes_data) {
                $order_note_id = $notes_data->id;

                if (!in_array($order_note_id, $notes_ref_key)) {
                    unset($notes_data->id);

                    $notes_data->order_id = $main_order_id;
                    $order_response = mipl_wc_json_create_item('orders/' . $main_order_id . '/notes', $notes_data);

                    if (!empty($order_response) && !empty($order_response['status']) && $order_response['status']=='success') {
                        $new_updated_data = $order_response['data'];
                        if(!empty($new_updated_data)){
                            $notes_ref_detailes[$order_note_id] = $new_updated_data['id'];
                            update_post_meta($main_order_id, '_mipl_wc_sync_ref_order_note_id', wp_json_encode($notes_ref_detailes));
                        }
                    }
                }
            }
        }

        $notes_info = get_post_meta($main_order_id, '_mipl_wc_sync_ref_order_note_id', true);
        $notes_ref_value = array();
        if (!empty($notes_info)) {
            $nref_detailes = json_decode($notes_info, true);
            $notes_ref_value = array_values($nref_detailes);
        }

        $main_site_comments = wc_get_order_notes(['order_id' => $main_order_id]);
        if (!empty($main_site_comments)) {
            foreach ($main_site_comments as $comment_value) {
                $comment_id = $comment_value->id;
                $author_name = get_comment_author($comment_id);
                if ($author_name == 'WooCommerce' && (!in_array($comment_id, $notes_ref_value))) {
                    wc_delete_order_note($comment_id);
                }
            }
        }

        if (empty($this->error)) {
            $status = "Success";
            $message = "Update order sync completed!";
        } else {
            $status = "Failed";
            $message = "Update order sync incompleted!";
        }

        $csv_array = [
            'time' => current_time('Y-m-d h:i:s'),
            'type' => 'Order',
            'id' => $main_order_id,
            'reference-id' => $ref_order_id,
            'site-from' => 'Subsite',
            'site-to' => 'Mainsite',
            'message' => $message,
            'status' => $status,
        ];

        if (!empty($csv_array)) {
            mipl_wc_sync_save_log($csv_array);
        }

        // Store tax error message if not same both sites
        $this->match_tax_classes_and_rates($main_order_id, $order_info['tax_lines']);

        // Refunds array

        $updated_orders_data = array();
        $updated_orders_data = mipl_wc_json_get_item("orders/".$mainsite_order_id);
        if(!empty($updated_orders_data) && isset($updated_orders_data['status']) && $updated_orders_data['status'] == 'success'){
            $updated_orders_data = $updated_orders_data['data'];
        }

        // New code for delete existing refunds
        $order = wc_get_order( $mainsite_order_id );
        $refunds = $order->get_refunds();
        if(!empty($refunds)){
            foreach ( $refunds as $refund ) {
                $refund->delete( true );
            }
        }

        if (!empty($order_info['refunds'])) {
            foreach ($order_info['refunds'] as $refund_values) {
                $refund_id = $refund_values['id'];
                $subsite_refunds_result = $this->fetch_client($site)->get("orders/$ref_order_id/refunds/$refund_id");

                $refund_line_items = $subsite_refunds_result->line_items;
                $refund_fee_line = $subsite_refunds_result->fee_lines;
                $refund_shipping_line = $subsite_refunds_result->shipping_lines;

                $refund_data = array();
                $line_item_id = '';
                //Line items
                foreach ($refund_line_items as $refund_meta_key => $line_items_value) {

                    $refund_order_line_item = array();

                    if (isset($updated_orders_data['line_items']) && !empty($updated_orders_data['line_items'])) {
                        $updated_line_items = $updated_orders_data['line_items'];
                        $lineitems = $updated_line_items[$refund_meta_key];
                        $line_item_id = $lineitems['id'];
                    }

                    if (isset($line_items_value->quantity)) {
                        $refund_order_fee_item['qty'] = $line_items_value->quantity;
                    }

                    $refund_order_line_item['refund_total'] = $line_items_value->total;
                    $line_item_meta_info = $line_items_value->meta_data;

                    foreach ($line_item_meta_info as $meta_value) {
                        $refund_order_line_item['meta_data'] = [
                            'id' => 0,
                            'key' => $meta_value->key,
                            'value' => $meta_value->value,
                            'display_key' => $meta_value->display_key,
                            'display_value' => $meta_value->display_value,
                        ];
                    }
                    $refund_data[$line_item_id] = $refund_order_line_item;
                }

                //Fee items	
                foreach ($refund_fee_line as $refund_fee_key => $refund_fee_value) {

                    $refund_order_fee_item = array();
                    $fee_item_id = "";

                    if (isset($updated_orders_data['fee_lines']) && !empty($updated_orders_data['fee_lines'])) {
                        $updated_fee_lines = $updated_orders_data['fee_lines'];
                        $feelines = $updated_fee_lines[$refund_fee_key];
                        $fee_item_id = $feelines['id'];
                    }

                    if (isset($refund_fee_value->quantity)) {
                        $refund_order_fee_item['qty'] = $refund_fee_value->quantity;
                    }

                    $refund_order_fee_item['refund_total'] = $refund_fee_value->total;
                    $fee_meta_info = $refund_fee_value->meta_data;

                    foreach ($fee_meta_info as $fee_value) {

                        $refund_order_fee_item['meta_data'] = [
                            'id' => 0,
                            'key' => $fee_value->key,
                            'value' => $fee_value->value,
                            'display_key' => $fee_value->display_key,
                            'display_value' => $fee_value->display_value,
                        ];
                    }
                    $refund_data[$fee_item_id] = $refund_order_fee_item;
                }

                //Shipping items
                foreach ($refund_shipping_line as $refund_shipping_key => $refund_shipping_value) {

                    $refund_order_shipping_item = array();
                    $shipping_item_id = '';

                    if (isset($updated_orders_data['shipping_lines']) && !empty($updated_orders_data['shipping_lines'])) {
                        $updated_shipping_lines = $updated_orders_data['shipping_lines'];
                        $shipping_lines = $updated_shipping_lines[$refund_shipping_key];
                        $shipping_item_id = $shipping_lines['id'];
                    }

                    if (isset($refund_shipping_value->quantity)) {
                        $refund_order_shipping_item['qty'] = $refund_shipping_value->quantity;
                    }
                    $refund_order_shipping_item['refund_total'] = $refund_shipping_value->total;
                    $shipping_meta_info = $refund_shipping_value->meta_data;

                    foreach ($shipping_meta_info as $shipping_value) {

                        $refund_order_shipping_item['meta_data'] = [
                            'id' => 0,
                            'key' => $shipping_value->key,
                            'value' => $shipping_value->value,
                            'display_key' => $shipping_value->display_key,
                            'display_value' => $shipping_value->display_value,
                        ];
                    }

                    $refund_data[$shipping_item_id] = $refund_order_shipping_item;
                }

                $default_args['refund_id'] = 0;
                $default_args['amount'] = $subsite_refunds_result->amount;
                $default_args['reason'] = $subsite_refunds_result->reason;
                $default_args['order_id'] = $mainsite_order_id;
                $default_args['line_items'] = $refund_data;
                $default_args['refund_payment'] = false;
                $default_args['restock_items'] = false;
                $refund_result = wc_create_refund($default_args);
            }
        }

        // sync product stock and variation stock
       
        $product_order_setting = mipl_wc_sync_get_sync_setting('order_product_stock_sync_during_order');

        $order_lines_items = $order_info['line_items'];
        foreach ($order_lines_items as $key => $value) {

            if (!is_array($value)) {
                $value = (array) $value;
            }

            if ($product_order_setting == '1') {
                $this->product_obj->set_product_stock($site = 'subsite', $value['product_id']);
                $this->product_obj->set_variations_stock($site = 'subsite', $value['product_id'], $value['variation_id']);
            }
        }
    }


    // Store tax error message if not same both sites
    function match_tax_classes_and_rates($order_id, $tax_lines_items) {

        if (!empty($tax_lines_items)) {

            $order = wc_get_order($order_id);

            if(empty($order)){return;}

            $mainsite_tax_classes = $order->get_items_tax_classes();
            array_push($mainsite_tax_classes, 'standard');

            $matched_classes = array();
            $subsite_tax_response = array();

            foreach ($tax_lines_items as $tax_lines) {
                $tax_rate_id = $tax_lines['rate_id'];
                try {
                    $subsite_tax_response[] = $this->fetch_client('subsite')->get('taxes/' . $tax_rate_id);
                } catch (\Throwable $e) {
                    $this->error['subsite'] = mipl_wc_sync_get_error_message($e);
                }
            }

            $tax_class_listing = array_column($subsite_tax_response, 'class');

            $matched_classes = array_diff($tax_class_listing, $mainsite_tax_classes);

            if (!empty($matched_classes)) {
                update_post_meta($order_id, '_mipl_wc_sync_tax_lines_error', sanitize_text_field(1));
            } else {

                $subsite_rate_codes = array_column($tax_lines_items, 'rate_code');

                $mainsite_rate_codes = array();
                foreach ($tax_class_listing as $tax_class) {
                    $tax_rates_listing = \WC_Tax::get_rates_for_tax_class($tax_class);
                    foreach ($tax_rates_listing as $taxrate) {

                        $rate_code = '';
                        if (!empty($taxrate->tax_rate_country)) {
                            $rate_code .= $taxrate->tax_rate_country;
                        }

                        if (!empty($taxrate->tax_rate_state)) {
                            if (empty($rate_code)) {
                                $rate_code .= $taxrate->tax_rate_state;
                            } else {
                                $rate_code .= '-' . $taxrate->tax_rate_state;
                            }
                        }

                        if (!empty($taxrate->tax_rate_name)) {
                            if (empty($rate_code)) {
                                $rate_code .= $taxrate->tax_rate_name;
                            } else {
                                $rate_code .= '-' . $taxrate->tax_rate_name;
                            }
                        }

                        if (!empty($taxrate->tax_rate_priority)) {
                            if (empty($rate_code)) {
                                $rate_code .= $taxrate->tax_rate_priority;
                            } else {
                                $rate_code .= '-' . $taxrate->tax_rate_priority;
                            }
                        }
                        array_push($mainsite_rate_codes, strtoupper($rate_code));
                    }
                }

                $different_tax_rate_codes = array_diff($subsite_rate_codes, $mainsite_rate_codes);

                if (!empty($different_tax_rate_codes)) {
                    update_post_meta($order_id, '_mipl_wc_sync_tax_lines_error', sanitize_text_field(1));
                }
            }
        }
    }

    function change_order_status_main_to_sub($order_id,$old_status,$new_status){
        
        $order_ref_id = get_post_meta($order_id, '_mipl_wc_sync_ref_order_id', true);

        if (empty($order_ref_id)) {
            return;
        }

        $order_data = [
            'status' => $new_status
        ];

        try {
            $result = $this->fetch_client('subsite')->put('orders/' . $order_ref_id, $order_data);
            if(!empty($result)){
                update_post_meta($order_id, '_mipl_wc_sync_changed_status_to_subsite','yes');
            }
        } catch (\Throwable $e) {
            $this->error['subsite'] = mipl_wc_sync_get_error_message($e);
        }

        if (empty($this->error['subsite'])) {
            $status = "Success";
            $message = "Order status changed!";
        } else {
            $status = "Failed";
            $message = "Order status not changed!";
        }

        mipl_wc_sync_save_log([
            'time' => current_time('Y-m-d h:i:s'),
            'type' => 'Order',
            'id' => $order_id,
            'reference-id' => $order_ref_id,
            'site-from' => 'Mainsite',
            'site-to' => 'Subsite',
            'message' => $message,
            'status' => $status,
        ]);

    }

    // Sync all manually orders
    function sync_all_orders($first_request, $sync_option = 'orders', $order_ids = []) {

        $sync_data_key   = '_mipl_wc_sync_manual_sync_data';
        $sync_status_key = '_mipl_wc_sync_manual_sync_current_status';

        $json_info      = json_decode(get_option($sync_data_key, '{}'), true);
        $current_action = get_option($sync_status_key, '');

        if (!$first_request && empty($json_info)) {
            echo wp_json_encode(['status' => 'completed']);
            die();
        }
        
        $saved_order_ids = json_decode(get_option('_mipl_wc_sync_last_updated_orders_s2m', '{}'), true);
        $saved_temp_ids  = json_decode(get_option('_mipl_wc_sync_last_temp_updated_orders_s2m', '{}'), true);

        if (in_array($current_action, ['paused', 'aborted'], true)) {
            $json_info['status'] = $current_action;
            update_option($sync_data_key, wp_json_encode($json_info));

            if ($current_action === 'aborted') {
                delete_option($sync_data_key);
                delete_option($sync_status_key);
            }

            echo wp_json_encode(['status' => $current_action]);
            die();
        }

        if (!empty($json_info['sync']) && $json_info['sync'] !== $sync_option) {
            echo wp_json_encode(['status' => 'inprogress']);
            die();
        }

        $specific_order_ids = [];
        if (!empty($order_ids) && empty($json_info['specific_order_ids'])) {
            $specific_order_ids = array_filter(array_map('trim', explode(',', $order_ids)));
            $json_info['specific_order_ids'] = $specific_order_ids;
            update_option($sync_data_key, wp_json_encode($json_info));
        } elseif (!empty($json_info['specific_order_ids'])) {
            $specific_order_ids = $json_info['specific_order_ids'];
        }

        if (!empty($specific_order_ids)) {
            $orders_count = count($specific_order_ids);
            $json_info['total'] = $orders_count;
            update_option($sync_data_key, wp_json_encode($json_info));
        } else {
            $orders_count = $json_info['total'] ?? 0;

            if (empty($orders_count)) {
                try {
                    $totals       = $this->fetch_client("subsite")->get('reports/orders/totals');
                    $orders_count = array_sum(array_column($totals, 'total'));
                    $json_info['total'] = $orders_count;
                    update_option($sync_data_key, wp_json_encode($json_info));
                } catch (\Throwable $e) {
                    $this->error[] = mipl_wc_sync_get_error_message($e);
                }
            }
        }

        if (empty($orders_count)) {
            delete_option($sync_data_key);
            delete_option($sync_status_key);
            echo wp_json_encode(['message' => __("No records found!", "mipl-wc-multisite-sync")]);
            die();
        }

        $current_page      = $json_info['page'] ?? 1;
        $total_synced_id   = $json_info['total_synced'] ?? 0;
        $total_inserted_id = $json_info['total_inserted_id'] ?? [];

        if (empty($json_info['page'])) {
            $json_info = array_merge($json_info, [
                'page'              => 1,
                'total'             => $orders_count,
                'last_inserted_id'  => 0,
                'total_synced'      => 0,
                'status'            => 'inprogress',
                'total_inserted_id' => [],
                'site_id'           => 'Subsite',
                'sync'              => $sync_option,
            ]);

            update_option($sync_data_key, wp_json_encode($json_info));
            update_option($sync_status_key, 'inprogress');
        }

        $chunk_size = mipl_wc_sync_get_batch_sizes('order_batch');

        try {
            if (!empty($specific_order_ids)) {
                $chunks        = array_chunk($specific_order_ids, $chunk_size);
                $current_chunk = $chunks[$current_page - 1] ?? [];

                if (empty($current_chunk)) {
                    $json_info['status'] = 'completed';
                    update_option($sync_data_key, wp_json_encode($json_info));
                    update_option($sync_status_key, 'completed');
                    delete_option($sync_data_key);
                    delete_option($sync_status_key);
                    echo wp_json_encode(['status' => 'completed']);
                    die();
                }

                $query_params = [
                    'include'  => $current_chunk,
                    'per_page' => $chunk_size,
                ];
            } else {
                $query_params = [
                    'page'     => $current_page,
                    'per_page' => $chunk_size,
                ];
            }

            $orders = $this->fetch_client("subsite")->get('orders', $query_params);
        } catch (\Throwable $e) {
            $this->error['subsite'] = mipl_wc_sync_get_error_message($e);
            $orders = [];
        }

        $batch_array = [
            'create' => [],
            'update' => [],
        ];

        if (!empty($orders)) {
            foreach ($orders as $order_value) {

                $action = get_option($sync_status_key, '');
                if (in_array($action, ['paused', 'aborted'], true)) {
                    $json_info['status'] = $action;
                    update_option($sync_data_key, wp_json_encode($json_info));

                    if ($action === 'aborted') {
                        delete_option($sync_data_key);
                        delete_option($sync_status_key);
                    }

                    echo wp_json_encode(['status' => $action]);
                    die();
                }

                $order_decoded    = json_decode(wp_json_encode($order_value), true);
                $subsite_order_id = $order_decoded['id'] ?? 0;

                if (!$subsite_order_id || in_array($subsite_order_id, $total_inserted_id, true)) {
                    continue;
                }

                $order_id = mipl_wc_sync_get_mainsite_order_ref_id($subsite_order_id);

                if (empty($order_id) || !get_post_status($order_id)) {
                    $batch_array['create'][] = [
                        'mainsite_order_id' => null,
                        'subsite_order_id'  => $subsite_order_id,
                        'order_data'        => $order_decoded,
                    ];
                } else {
                    $batch_array['update'][] = [
                        'mainsite_order_id' => $order_id,
                        'subsite_order_id'  => $subsite_order_id,
                        'order_data'        => $order_decoded,
                    ];
                }
            }

            if (!empty($batch_array['create']) || !empty($batch_array['update'])) {
                $this->order_sync_batch_s2m($batch_array);

                foreach ($batch_array as $batch_orders) {
                    foreach ($batch_orders as $order_entry) {

                        $subsite_order_id = $order_entry['subsite_order_id'];

                        $saved_order_ids    = array_diff(($saved_order_ids ?? []), [$subsite_order_id]);
                        $saved_temp_ids     = array_diff(($saved_temp_ids ?? []), [$subsite_order_id]);

                        update_option('_mipl_wc_sync_last_updated_orders_s2m', wp_json_encode($saved_order_ids));
                        update_option('_mipl_wc_sync_last_temp_updated_orders_s2m', wp_json_encode($saved_temp_ids));
                    
                        $total_synced_id++;
                        $total_inserted_id[] = $subsite_order_id;

                        $json_info = array_merge($json_info, [
                            'last_inserted_id'  => $subsite_order_id,
                            'total_synced'      => $total_synced_id,
                            'total_inserted_id' => $total_inserted_id,
                        ]);

                        update_option($sync_data_key, wp_json_encode($json_info));
                    }
                }
            }
        }

        $json_info['page'] = $current_page + 1;

        if ($total_synced_id >= $orders_count) {
            $json_info['status'] = 'completed';
            update_option($sync_data_key, wp_json_encode($json_info));
            update_option($sync_status_key, 'completed');
            sleep(2);
            delete_option($sync_data_key);
            delete_option($sync_status_key);
        } else {
            $json_info['status'] = 'inprogress';
            update_option($sync_data_key, wp_json_encode($json_info));
            update_option($sync_status_key, 'inprogress');
        }

        echo wp_json_encode(['status' => $json_info['status']]);
        die();
    }


    //
    function order_sync_batch_s2m($order_data){

        add_filter( 'woocommerce_prevent_adjust_line_item_product_stock', '__return_true' );
        remove_action('woocommerce_process_shop_order_meta', array($this, 'reduce_product_stock_new'), 99, 1);

        $final_batch = [];
        $site_order_data =[];

        foreach ($order_data as $type => $order_meta) {

            if (empty($order_meta)) {
                continue;
            }

            $all_lists = wp_list_pluck( $order_meta,'order_data');
            $customer_ids = wp_list_pluck( $all_lists,'customer_id');

            $customer_ids = array_values(array_unique(array_filter( $customer_ids, fn( $id ) => (int) $id !== 0 )));

            $all_lists    = wp_list_pluck( $order_meta, 'order_data' );
            $customer_ids = wp_list_pluck( $all_lists, 'customer_id' );

            $customer_ids = array_values(
                array_unique(
                    array_filter( $customer_ids, fn( $id ) => (int) $id !== 0 )
                )
            );

            $sync_ids = [];
            if ( ! empty( $customer_ids ) ) {
                foreach ( $customer_ids as $cust_id ) {
                    $user = get_users( [
                        'meta_key'   => '_mipl_wc_sync_site_user_id',
                        'meta_value' => $cust_id,
                        'number'     => 1,
                        'fields'     => 'ID',
                    ] );

                    if ( empty( $user ) ) {
                        $sync_ids[] = $cust_id;
                    }
                }
            }

            $create_array = [];
            if ( ! empty( $sync_ids ) ) {
                try {
                    $customers = $this->fetch_client( "subsite" )->get(
                        'customers',
                        [
                            'per_page' => 100,
                            'include'  => $sync_ids,
                        ]
                    );

                    if ( ! empty( $customers ) ) {
                        foreach ( $customers as $cust_data ) {

                            if ( ! email_exists( $cust_data->email ) ) {
                                $create_array[] = (array) $cust_data;
                            }else{

                                // if ( is_multisite() ) {

                                //     $subsite_url = mipl_wc_sync_pro_get_site_url($site);
                                //     $parsed = parse_url($subsite_url);
                                //     $domain = $parsed['host'];
                                //     $path   = isset($parsed['path']) ? trailingslashit($parsed['path']) : '/';
                                //     $sub_site_id = get_blog_id_from_url($domain, $path);
                                
                                //     if ($sub_site_id) {
                                //         $user_id = $cust_data->id;
                                //         $site_id = get_current_blog_id();
                                //         add_user_to_blog($site_id, $user_id, 'customer');
                                //     }

                                // }
                            }
                        }
                    }
                } catch ( \Throwable $e ) {
                    $this->error[] = mipl_wc_sync_get_error_message( $e );
                }
            }

            if ( ! empty( $create_array ) ) {
                $this->customer_obj->customer_sync_batch_s2m( $create_array );
            }

            foreach ($order_meta as $order_val) {

                $order_info = $order_val['order_data'];

                if (empty($order_info) && empty($order_info['id'])) {
                    continue;
                }

                $ref_order_id = $order_info['id'];

                //Fee lines
                $orders_fee_line = array();
                if (!empty($order_info['fee_lines'])) {
                    foreach ($order_info['fee_lines'] as $fee_lines) {
                        $orders_fee = array();
                        $orders_fee['name'] = $fee_lines['name'];
                        $orders_fee['tax_class'] = $fee_lines['tax_class'];
                        $orders_fee['tax_status'] = $fee_lines['tax_status'];
                        $orders_fee['total'] = $fee_lines['total'];
                        $orders_fee['meta_data'] = $fee_lines['meta_data'];
                        $orders_fee_line[] = $orders_fee;
                    }
                }

                //Shipping lines
                $shipping_details = array();
                if (!empty($order_info['shipping_lines'])) {
                    foreach ($order_info['shipping_lines'] as $shipping_info) {
                        $orders_ship = array();
                        $orders_ship['method_id'] = $shipping_info['method_id'];
                        $orders_ship['method_title'] = $shipping_info['method_title'];
                        $orders_ship['total'] = $shipping_info['total'];
                        $orders_ship['meta_data'] = $shipping_info['meta_data'];
                        $shipping_details[] = $orders_ship;
                    }
                }

                //Tax lines
                $orders_tax_line = array();
                if (!empty($order_info['tax_lines'])) {
                    foreach ($order_info['tax_lines'] as $tax_value) {
                        $orders_tax['meta_data'] = $tax_value['meta_data'];
                        $orders_tax_line[] = $orders_tax;
                    }
                }

                //Coupon Lines
                $coupons_data = array();
                if (!empty($order_info['coupon_lines'])) {
                    foreach ($order_info['coupon_lines'] as $coupon_value) {

                        $this->coupon_sync_subsite_to_mainsite_during_order_sync($coupon_value['code']);

                        $coupon_info['code'] = $coupon_value['code'];
                        $coupon_info['meta_data'] = $coupon_value['meta_data'];
                        $coupons_data[] = $coupon_info;
                    }
                }

                //Line items
                $line_items_delete_flag = 'false';
                $line_item = array();

                $create_new_line_items = [];

                if (!empty($order_info['line_items'])) {

                    $line_item_ids = array_column($order_info['line_items'], 'product_id');

                    // sync_scheduled products
                    $this->sync_scheduled_products_during_order($line_item_ids);

                    if (in_array(0, $line_item_ids)) {
                        $line_items_delete_flag = "true";
                    } else {

                        $create_new_line_items = [];

                        foreach ($order_info['line_items'] as $product_info) {

                            $needs_creation = false;

                            $product_ref_id = '';
                            $meta_key   = '_mipl_wc_sync_product_reference_id';
                            $meta_value = $product_info['product_id'];
                            $product_ref_id = mipl_wc_sync_get_post_meta($meta_key, $meta_value);

                            if (empty($product_ref_id)) {
                                $needs_creation = true;
                            }

                            $variation_id = '';
                            if (!$needs_creation && !empty($product_info['variation_id'])) {

                                $meta_key   = '_mipl_wc_sync_variation_ref_id';
                                $meta_value = $product_info['variation_id'];
                                $product_var_ids = mipl_wc_sync_get_post_meta($meta_key, $meta_value);

                                if (empty($product_var_ids)) {
                                    $needs_creation = true;
                                }
                            }

                            if ($needs_creation) {
                                $create_new_line_items[] = $product_info;
                            }
                        }

                        if (!empty($create_new_line_items)) {
                            $this->product_obj->product_sync_during_order_sub_to_main($create_new_line_items);
                        }

                    }
                }

                //Prepare line items array
                foreach ($order_info['line_items'] as $product_info) {
                            
                    $product_ref_id = '';
                    $meta_key = '_mipl_wc_sync_product_reference_id';
                    $meta_value = $product_info['product_id'];
                    $product_ref_id = mipl_wc_sync_get_post_meta($meta_key, $meta_value);
                    
                    $variation_id = 0;
                    if (!empty($product_info['variation_id'])) {
                        $meta_key = '_mipl_wc_sync_variation_ref_id';
                        $meta_value = $product_info['variation_id'];
                        $variation_id = mipl_wc_sync_get_post_meta($meta_key, $meta_value);

                    }

                    $order_line_item = array();
                    $order_line_item['name'] = $product_info['name'];
                    $order_line_item['product_id'] = $product_ref_id;
                    $order_line_item['variation_id'] = $variation_id;
                    $order_line_item['quantity'] = $product_info['quantity'];
                    $order_line_item['tax_class'] = $product_info['tax_class'];
                    $order_line_item['subtotal'] = $product_info['subtotal'];
                    $order_line_item['price'] = $product_info['price'];
                    $order_line_item['total'] = $product_info['total'];
                    $order_line_item['meta_data'] = array();
        
                    if (!empty($product_info['meta_data'])) {
                        foreach ($product_info['meta_data'] as $meta_value) {

                            if ( $meta_value['key'] == "_reduced_stock" ) {
                                continue;
                            }

                            $order_line_item['meta_data'][] = [
                                'key'           => $meta_value['key'],
                                'value'         => $meta_value['value'],
                                'display_key'   => $meta_value['display_key'],
                                'display_value' => $meta_value['display_value'],
                            ];

                        }
                    }
                    $line_item[] = $order_line_item;
                }
                
                $site_customer_id = $order_info['customer_id'];
                $cust_id          = 0;

                if ( ! empty( $site_customer_id ) ) {
                    $user_ids = get_users( [
                        'meta_key'   => '_mipl_wc_sync_site_user_id',
                        'meta_value' => "$site_customer_id",
                        'number'     => 1,
                        'fields'     => 'ID',
                    ] );

                    if ( ! empty( $user_ids ) ) {
                        $cust_id = (int) $user_ids[0];
                    }

                    if ( is_multisite() ) {
                        $cust_id = $site_customer_id;
                    }
                }

                // Remove existing line-item, fee-lines and shipping-lines
                if (!empty($order_val['mainsite_order_id'])) {
                    $new_order_data = wc_get_order($order_val['mainsite_order_id']);

                    if(!empty($new_order_data)){

                        if ($line_items_delete_flag == 'true') {
                            $items = (array) $new_order_data->get_items(array('fee', 'shipping'));
                        } else {
                            $items = (array) $new_order_data->get_items(array('line_item', 'fee', 'shipping'));
                        }
            
                        foreach ($items as $item_id => $item) {
                            if (!empty($item_id)) {
                                $new_order_data->remove_item($item_id);
                            }
                        }
                        $new_order_data->calculate_totals();
                    }

                }

                $meta_data = json_decode(json_encode($order_info['meta_data']), true);
                $meta_data_new = [];

                // $default_meta_keys = ['mipl_wc_sync_order_id','mipl_wc_sync_order_date_created','mipl_wc_sync_order_date_modified','mipl_wc_sync_order_date_created_gmt','mipl_wc_sync_order_date_modified_gmt','mipl_wc_sync_order_date_paid','mipl_wc_sync_order_date_paid_gmt'];

                $default_meta_keys = [];

                foreach ($meta_data as $meta_item) {
                    if (in_array($meta_item['key'], $default_meta_keys)) {
                        continue;
                    }
                    $meta_data_new[] = ['key' => $meta_item['key'], 'value' => $meta_item['value']];
                }

                $meta_data_new[] = ['key'=>'mipl_wc_sync_subsite_order_id', 'value' => $ref_order_id];
                $meta_data_new[] = ['key'=>'mipl_wc_sync_subsite_order_date_created', 'value'=>$order_info['date_created']];
                $meta_data_new[] = ['key'=>'mipl_wc_sync_subsite_order_date_modified', 'value'=>$order_info['date_modified']];
                $meta_data_new[] = ['key'=>'mipl_wc_sync_subsite_order_date_created_gmt', 'value'=>$order_info['date_created_gmt']];
                $meta_data_new[] = ['key'=>'mipl_wc_sync_subsite_order_date_modified_gmt', 'value'=>$order_info['date_modified_gmt']];
                $meta_data_new[] = ['key'=>'mipl_wc_sync_subsite_order_date_paid', 'value'=>$order_info['date_paid']];
                $meta_data_new[] = ['key'=>'mipl_wc_sync_subsite_order_date_paid_gmt', 'value'=>$order_info['date_paid_gmt']];

                $batch_data = [
                    'mainsite_order_id' => $order_val['mainsite_order_id'] ?? 0,
                    'subsite_order_id'  => $order_val['subsite_order_id'] ?? 0,
                    'refund_data'      => $order_info['refunds'],
                    'tax_data'      => $order_info['tax_lines'],
                    'transaction_id' => $order_info['transaction_id'],
                    'customer_note' => $order_info['customer_note'],
                    'customer_id' => $cust_id,
                    'status' => $order_info['status'],
                    'billing' => $order_info['billing'],
                    'shipping' => $order_info['shipping'],
                    'line_items' => $line_item,
                    'shipping_lines' => $shipping_details,
                    'fee_lines' => $orders_fee_line,
                    'coupon_lines' => $coupons_data,
                    'payment_method' => $order_info['payment_method'],
                    'tax_lines' => $orders_tax_line,
                    'meta_data' => $meta_data_new,
                    'currency_symbol' => $order_info['currency_symbol'],
                    'currency' => $order_info['currency'],
                    'payment_url' => $order_info['payment_url'],
                    'is_editable' => $order_info['is_editable'],
                    'needs_payment' => $order_info['needs_payment'],
                    'needs_processing' => $order_info['needs_processing'],
                    'payment_method_title' => $order_info['payment_method_title']
                ];

                if ($type == 'update' && !empty($order_val['mainsite_order_id'])) {
                    $batch_data['id'] = $order_val['mainsite_order_id'];
                }

                $final_batch[$type][] = $batch_data;

            }
        }

        add_filter( 'woocommerce_rest_check_permissions', '__return_true' );

        add_filter( 'woocommerce_email_enabled_new_order', '__return_false' );
        add_filter( 'woocommerce_email_recipient_customer_on_hold_order', '__return_false' );
        add_filter( 'woocommerce_email_recipient_customer_processing_order', '__return_false' );

        $result = mipl_wc_json_batch_items("orders/batch", $final_batch);

        $create_refunds_array =[];
        $update_refunds_array = [];
        
        if (!empty($result) && !empty($result['status']) && $result['status'] == 'success') {

            $created_orders_res = !empty($result['data']['create']) ? $result['data']['create'] : [];

            if (!empty($created_orders_res)) {
                foreach ($created_orders_res as $index => $created_order_res) {

                    $order_result_id = $created_order_res['id'];
                    $ref_order_id    = !empty($final_batch['create'][$index]['subsite_order_id']) ? $final_batch['create'][$index]['subsite_order_id'] : 0;

                    if(isset($created_order_res['error'])){

                        $error_message = $created_order_res['error']['message'];

                        if ($error_message == "Error: Invalid tax class [order_item_product_invalid_tax_class]") {
                            $error_message .= " Please match both stores tax class and tax rates!";
                        }

                        mipl_wc_sync_save_log([
                            'time'        => current_time('Y-m-d h:i:s'),
                            'type'        => 'Order',
                            'id'          => $order_result_id,
                            'reference-id'=> $ref_order_id,
                            'site-from'   => 'Subsite',
                            'site-to'     => 'Mainsite',
                            'message'     => 'Create order sync incompleted! '.$error_message,
                            'status'      => 'Failed',
                        ]);

                        continue;
                    }

                    if (empty($order_result_id) || empty($ref_order_id)) {
                        continue;
                    }

                    $order = wc_get_order($order_result_id);
                    if (!$order) {
                        continue;
                    }

                    $order->update_meta_data('_mipl_wc_sync_ref_order_id', $ref_order_id);
                    $order->update_meta_data('_mipl_wc_sync_subsite',"subsite");
                    $order->save();

                    mipl_wc_sync_save_log([
                        'time'        => current_time('Y-m-d h:i:s'),
                        'type'        => 'Order',
                        'id'          => $order_result_id,
                        'reference-id'=> $ref_order_id,
                        'site-from'   => 'Substite',
                        'site-to'     => 'Mainsite',
                        'message'     => 'Create order sync completed!',
                        'status'      => 'Success',
                    ]);

                    $tax_data = !empty($final_batch['create'][$index]['tax_data']) ? $final_batch['create'][$index]['tax_data'] : [];

                    // Store tax error message if not same both stores
                    $this->match_tax_classes_and_rates($order_result_id,$tax_data);
                    
                    //Create notes
                    $this->create_notes_s2m($order_result_id,$ref_order_id);

                    // Refund data prepare
                    $create_refunds_array[] = [
                        'subsite_order_id' => !empty($final_batch['create'][$index]['subsite_order_id']) ? $final_batch['create'][$index]['subsite_order_id'] : 0,
                        'mainsite_order_id' => !empty( $order_result_id) ? $order_result_id : 0,
                        'refund_data' => !empty($final_batch['create'][$index]['refund_data']) ? $final_batch['create'][$index]['refund_data'] : [],
                    ];

                }
            }

            $updated_orders_res = !empty($result['data']['update']) ? $result['data']['update'] : [];

            if (!empty($updated_orders_res)) {
                foreach ($updated_orders_res as $index => $updated_order_res) {
                    
                    $order_result_id = $updated_order_res['id'];
                    $ref_order_id    = !empty($final_batch['update'][$index]['subsite_order_id']) ? $final_batch['update'][$index]['subsite_order_id'] : 0;

                    if(isset($updated_order_res['error'])){

                        $error_message = $updated_order_res['error']['message'];

                        if ($error_message == "Error: Invalid tax class [order_item_product_invalid_tax_class]") {
                            $error_message .= " Please match both stores tax class and tax rates!";
                        }

                        mipl_wc_sync_save_log([
                            'time'        => current_time('Y-m-d h:i:s'),
                            'type'        => 'Order',
                            'id'          => $order_result_id,
                            'reference-id'=> $ref_order_id,
                            'site-from'   => 'Subsite',
                            'site-to'     => 'Mainsite',
                            'message'     => 'Update order sync incompleted! '.$error_message,
                            'status'      => 'Failed',
                        ]);

                        continue;
                    }

                    if (empty($order_result_id) || empty($ref_order_id)) {
                        continue;
                    }

                    $order = wc_get_order($order_result_id);
                    if (!$order) {
                        continue;
                    }

                    $order->update_meta_data('_mipl_wc_sync_order_ref_id', $ref_order_id);
                    $order->save();

                    mipl_wc_sync_save_log([
                        'time'        => current_time('Y-m-d h:i:s'),
                        'type'        => 'Order',
                        'id'          => $order_result_id,
                        'reference-id'=> $ref_order_id,
                        'site-from'   => 'Subsite',
                        'site-to'     => 'Mainsite',
                        'message'     => 'Update order sync completed!',
                        'status'      => 'Success',
                    ]);

                    // update_notes
                    $this->update_notes_s2m($order_result_id,$ref_order_id);

                    $tax_data = !empty($final_batch['update'][$index]['tax_data']) ? $final_batch['update'][$index]['tax_data'] : [];

                    // Store tax error message if not same both stores
                    $this->match_tax_classes_and_rates($order_result_id,$tax_data);

                    // Refund data prepare
                    $update_refunds_array[] = [
                        'subsite_order_id' => !empty($final_batch['update'][$index]['subsite_order_id']) ? $final_batch['update'][$index]['subsite_order_id'] : 0,
                        'mainsite_order_id' => !empty($final_batch['update'][$index]['mainsite_order_id']) ? $final_batch['update'][$index]['mainsite_order_id'] : 0,
                        'refund_data' => !empty($final_batch['update'][$index]['refund_data']) ? $final_batch['update'][$index]['refund_data'] : [],
                    ];
                    
                }
            }

        } else {

            $error_message = $result['error_message'];

            if ($error_message == "Error: Invalid tax class [order_item_product_invalid_tax_class]") {
                $error_message .= " Please match both stores tax class and tax rates!";
            }

            $message = "Create/Update order sync incompleted! " . (!empty($error_message) ? $error_message : '');

            mipl_wc_sync_save_log([
                'time'        => current_time('Y-m-d h:i:s'),
                'type'        => 'Order',
                'id'          => '',
                'reference-id'=> '',
                'site-from'   => 'Subsite',
                'site-to'     => 'Mainsite',
                'message'     => $message,
                'status'      => 'Failed',
            ]);
        }

        $all_refunds_array = array_merge($create_refunds_array, $update_refunds_array);

        // Refunds
        if(!empty($all_refunds_array)){
            $mainsite_order_ref_ids = wp_list_pluck($all_refunds_array, 'mainsite_order_id');

            if(empty($mainsite_order_ref_ids)){
                return;
            }

            $updated_site_orders_data = array();
            $updated_site_orders_data = mipl_wc_json_get_items("orders",[
                'include'  => $mainsite_order_ref_ids,
                'per_page' => 100,
                '_fields'  => 'id,line_items,shipping_lines,fee_lines',
                'status'=>'pending,processing,on-hold,completed,cancelled,refunded,failed,trash'
            ]);

            if(!empty($updated_site_orders_data) && isset($updated_site_orders_data['status']) && $updated_site_orders_data['status'] == 'success'){
                $updated_site_orders_data = $updated_site_orders_data['data'];
            }

            foreach($mainsite_order_ref_ids as $mainsite_order_id){
                $order = wc_get_order( $mainsite_order_id );
                if(!empty($order)){
                    $refunds = $order->get_refunds();
                    if(!empty($refunds)){
                        foreach ( $refunds as $refund ) {
                            $refund->delete( true );
                        }
                    }
                }
            }

            foreach($all_refunds_array as $refund_data){

                if(empty($refund_data['refund_data'])){ continue; }

                $subsite_refunds_result = array();

                $ref_order_id = $refund_data['subsite_order_id'];
                $main_order_id = $refund_data['mainsite_order_id'];

                foreach ($refund_data['refund_data'] as $refund_values) {

                    $refund_id = $refund_values['id'];

                    try{
                        $subsite_refunds_result = $this->fetch_client("subsite")->get("orders/$ref_order_id/refunds/$refund_id");
                    } catch (\Throwable $e) {
                        $this->error[] = mipl_wc_sync_get_error_message($e);
                    }

                    $ref_index = array_search($main_order_id, array_column($updated_site_orders_data, 'id'));
                    $updated_orders_data = [];
                    if ($ref_index !== false) {
                        $updated_orders_data = $updated_site_orders_data[$ref_index];
                    }

                    if(empty($updated_orders_data)){
                        continue;
                    }

                    if(!empty($subsite_refunds_result)){

                        $refund_line_items = $subsite_refunds_result->line_items;
                        $refund_fee_line = $subsite_refunds_result->fee_lines;
                        $refund_shipping_line = $subsite_refunds_result->shipping_lines;

                        $refund_data = array();
                        $line_item_id = '';
                        //Line items
                        foreach ($refund_line_items as $refund_meta_key => $line_items_value) {
        
                            $refund_order_line_item = array();
        
                            if (isset($updated_orders_data['line_items']) && !empty($updated_orders_data['line_items'])) {
                                $updated_line_items = $updated_orders_data['line_items'];
                                $lineitems = $updated_line_items[$refund_meta_key];
                                $line_item_id = $lineitems['id'];
                            }
        
                            if (isset($line_items_value->quantity)) {
                                $refund_order_fee_item['qty'] = $line_items_value->quantity;
                            }
        
                            $refund_order_line_item['refund_total'] = $line_items_value->total;
                            $line_item_meta_info = $line_items_value->meta_data;
        
                            foreach ($line_item_meta_info as $meta_value) {
                                $refund_order_line_item['meta_data'] = [
                                    'id' => 0,
                                    'key' => $meta_value->key,
                                    'value' => $meta_value->value,
                                    'display_key' => $meta_value->display_key,
                                    'display_value' => $meta_value->display_value,
                                ];
                            }
                            $refund_data[$line_item_id] = $refund_order_line_item;
                        }

                        //Fee items	
                        foreach ($refund_fee_line as $refund_fee_key => $refund_fee_value) {
        
                            $refund_order_fee_item = array();
                            $fee_item_id = "";
        
                            if (isset($updated_orders_data['fee_lines']) && !empty($updated_orders_data['fee_lines'])) {
                                $updated_fee_lines = $updated_orders_data['fee_lines'];
                                $feelines = $updated_fee_lines[$refund_fee_key];
                                $fee_item_id = $feelines['id'];
                            }
        
                            if (isset($refund_fee_value->quantity)) {
                                $refund_order_fee_item['qty'] = $refund_fee_value->quantity;
                            }
        
                            $refund_order_fee_item['refund_total'] = $refund_fee_value->total;
                            $fee_meta_info = $refund_fee_value->meta_data;
        
                            foreach ($fee_meta_info as $fee_value) {
        
                                $refund_order_fee_item['meta_data'] = [
                                    'id' => 0,
                                    'key' => $fee_value->key,
                                    'value' => $fee_value->value,
                                    'display_key' => $fee_value->display_key,
                                    'display_value' => $fee_value->display_value,
                                ];
                            }
                            $refund_data[$fee_item_id] = $refund_order_fee_item;
                        }
        
                        //Shipping items
                        foreach ($refund_shipping_line as $refund_shipping_key => $refund_shipping_value) {
        
                            $refund_order_shipping_item = array();
                            $shipping_item_id = '';
        
                            if (isset($updated_orders_data['shipping_lines']) && !empty($updated_orders_data['shipping_lines'])) {
                                $updated_shipping_lines = $updated_orders_data['shipping_lines'];
                                $shipping_lines = $updated_shipping_lines[$refund_shipping_key];
                                $shipping_item_id = $shipping_lines['id'];
                            }
        
                            if (isset($refund_shipping_value->quantity)) {
                                $refund_order_shipping_item['qty'] = $refund_shipping_value->quantity;
                            }
                            $refund_order_shipping_item['refund_total'] = $refund_shipping_value->total;
                            $shipping_meta_info = $refund_shipping_value->meta_data;
        
                            foreach ($shipping_meta_info as $shipping_value) {
        
                                $refund_order_shipping_item['meta_data'] = [
                                    'id' => 0,
                                    'key' => $shipping_value->key,
                                    'value' => $shipping_value->value,
                                    'display_key' => $shipping_value->display_key,
                                    'display_value' => $shipping_value->display_value,
                                ];
                            }
        
                            $refund_data[$shipping_item_id] = $refund_order_shipping_item;
                        }

                        $default_args['refund_id'] = 0;
                        $default_args['amount'] = $subsite_refunds_result->amount;
                        $default_args['reason'] = $subsite_refunds_result->reason;
                        $default_args['order_id'] = $main_order_id;
                        $default_args['line_items'] = $refund_data;
                        $default_args['refund_payment'] = false;
                        $default_args['restock_items'] = false;
                        $refund_result = wc_create_refund($default_args);
                    }
                }

            }

        }

    }


    // Order notes
    function create_notes_s2m($mainsite_order_id, $subsite_order_id) {

        $order = wc_get_order($mainsite_order_id);

        if (! $order) {
            return;
        }

        try {
            $order_notes = $this->fetch_client("subsite")->get('orders/' . $subsite_order_id . '/notes');
        } catch (\Throwable $e) {
            $this->error[] = mipl_wc_sync_get_error_message($e);
            $order_notes = [];
        }

        if (!empty($order_notes) && !empty($mainsite_order_id)) {
            foreach ($order_notes as $notes_data) {
                $order_note_id = $notes_data->id;
                unset($notes_data->id);

                $notes_data->order_id = $mainsite_order_id;
                $order_response = mipl_wc_json_create_item('orders/' . $mainsite_order_id . '/notes', $notes_data);

                if (!empty($order_response) && !empty($order_response['status']) && $order_response['status'] == 'success') {
                    $created_order_notes_res = $order_response['data'];

                    if (!empty($created_order_notes_res)) {

                        $synced_notes = mipl_wc_sync_get_order_synced_notes($mainsite_order_id);
                        $synced_notes = is_string($synced_notes) ? json_decode($synced_notes, true) : $synced_notes;
                        $synced_notes = is_array($synced_notes) ? $synced_notes : [];

                        $synced_notes[$order_note_id] = $created_order_notes_res['id'];

                        $order->update_meta_data('_mipl_wc_sync_ref_order_note_id', wp_json_encode($synced_notes));
                        $order->save();
                    }
                }
            }
        }
    }

    
    //
    function update_notes_s2m($mainsite_order_id, $subsite_order_id) {

        $order = wc_get_order($mainsite_order_id);

        $custom_orders_enabled = get_option('woocommerce_custom_orders_table_enabled');
        
        $saved_notes_data = mipl_wc_sync_get_order_synced_notes($mainsite_order_id);        
        $saved_notes_data = json_decode($saved_notes_data, true);
        $saved_notes_data = is_array($saved_notes_data) ? $saved_notes_data : [];

        $notes_ref_detailes = $saved_notes_data;

        $notes_ref_key   = array_keys($notes_ref_detailes);
        $notes_ref_value = array_values($notes_ref_detailes);

        try {
            $order_notes = $this->fetch_client("subsite")->get('orders/' . $subsite_order_id . '/notes');
        } catch (\Throwable $e) {
            $this->error[] = mipl_wc_sync_get_error_message($e);
            $order_notes = [];
        }

        $all_notes_ids = [];
        if (!empty($order_notes)) {
            foreach ($order_notes as $sub_order_note) {
                $all_notes_ids[] = $sub_order_note->id;
            }
        }

        // Handle deleted notes
        $deleted_notes = array_diff($notes_ref_key, $all_notes_ids);
        if (!empty($deleted_notes)) {
            foreach ($deleted_notes as $deleted_id) {
                if (isset($notes_ref_detailes[$deleted_id])) {
                    $main_order_note_id = $notes_ref_detailes[$deleted_id];
                    $note_delete = wc_delete_order_note($main_order_note_id);
                    if ($note_delete) {
                        unset($notes_ref_detailes[$deleted_id]);
                        $saved_notes_data = $notes_ref_detailes;
                        $order->update_meta_data('_mipl_wc_sync_ref_order_note_id', wp_json_encode($saved_notes_data));
                        $order->save();
                    }
                }
            }
        }

        // Handle new notes
        if (!empty($order_notes)) {
            foreach ($order_notes as $notes_data) {
                $order_note_id = $notes_data->id;

                if (!in_array($order_note_id, $notes_ref_key)) {

                    unset($notes_data->id);

                    $notes_data->order_id = $mainsite_order_id;
                    $order_response = mipl_wc_json_create_item('orders/' . $mainsite_order_id . '/notes', $notes_data);

                    if (!empty($order_response['status']) && $order_response['status'] == 'success') {
                        $new_updated_data = $order_response['data'];
                        if (!empty($new_updated_data)) {
                            $notes_ref_detailes[$order_note_id] = $new_updated_data['id'];
                            $saved_notes_data[$site] = $notes_ref_detailes;
                            $order->update_meta_data('_mipl_wc_sync_ref_order_note_id', wp_json_encode($saved_notes_data));
                            $order->save();
                        }
                    }
                }
            }
        }

        // Cleanup orphaned WooCommerce notes
        $notes_ref_value = array_values($notes_ref_detailes);
        $main_site_comments = wc_get_order_notes(['order_id' => $mainsite_order_id]);

        if (!empty($main_site_comments)) {
            foreach ($main_site_comments as $comment_value) {
                $comment_id = $comment_value->id;
                $author_name = get_comment_author($comment_id);

                if ($author_name == 'WooCommerce' && !in_array($comment_id, $notes_ref_value)) {
                    wc_delete_order_note($comment_id);
                }
            }
        }
    }

    

    // Disable order editing if order found ref id
    function disable_order_editing() {

        $order_id = "";
        $order_id = filter_input(INPUT_GET, 'post', FILTER_SANITIZE_NUMBER_INT);
      
        if (empty($order_id)) {
            $order_id = filter_input(INPUT_GET, 'id', FILTER_SANITIZE_NUMBER_INT);
        }

        if (empty($order_id)) {
            return false;
        }

        $post_type = get_post_type($order_id);

        $post_type_array = array('shop_order_placehold', 'shop_order');

        if (!in_array($post_type, $post_type_array)) {
            return false;
        }

        $order_ref_id = get_post_meta($order_id, '_mipl_wc_sync_ref_order_id', true);

        if (empty($order_ref_id)) {
            return false;
        }
        ?>
        <script>
            jQuery(document).ready(function () {
                jQuery("button[type=button],button[type=submit]").attr("disabled", "disabled");
            });
        </script>
        <?php

    }

    // coupon sync subsite to mainsite if coupon code does not exits mainsite
    function coupon_sync_subsite_to_mainsite_during_order_sync($coupon_code) {

        if (empty($coupon_code)) {
            return false;
        }

        $coupon_code = array('code' => $coupon_code);

        try {
            $subsite_coupon_response = $this->fetch_client('subsite')->get('coupons', $coupon_code);
        } catch (\Throwable $e) {
            $this->error['subsite'] = mipl_wc_sync_get_error_message($e);
        }

        if (!empty($subsite_coupon_response)) {

            $coupon_value = $subsite_coupon_response[0];

            $meta_key = '_mipl_wc_sync_coupon_id';
            $site_coupon_id = $coupon_value->id;
            $ref_coupon_id = mipl_wc_sync_get_post_meta($meta_key, $site_coupon_id);

            if ( !empty($ref_coupon_id)) { return false; }

            $subsite_product_ids = $coupon_value->product_ids;
            $product_ids = array();
            foreach ($subsite_product_ids as $coupon_product_id) {

                $meta_key = '_mipl_wc_sync_product_reference_id';
                $post_meta_value = $coupon_product_id;
                $main_product_id = mipl_wc_sync_get_post_meta($meta_key, $post_meta_value);

                if (!empty($main_product_id)) {
                    $product_ids[] = $main_product_id;
                } else {
                    $meta_key = '_mipl_wc_sync_variation_ref_id';
                    $post_meta_value = $coupon_product_id;
                    $pro_variation_id = mipl_wc_sync_get_post_meta($meta_key, $post_meta_value);
                    $product_ids[] = $pro_variation_id;
                }
            }
            $coupon_data['product_ids'] = $product_ids;

            $coupon_exclude_products = $coupon_value->excluded_product_ids;
            $exclude_product_ids = array();
            foreach ($coupon_exclude_products as $exclude_product_id) {

                $meta_key = '_mipl_wc_sync_product_reference_id';
                $post_meta_value = $exclude_product_id;
                $main_ex_product_id = mipl_wc_sync_get_post_meta($meta_key, $post_meta_value);

                if (!empty($main_ex_product_id)) {
                    $exclude_product_ids[] = $main_ex_product_id;
                } else {
                    $meta_key = '_mipl_wc_sync_variation_ref_id';
                    $post_meta_value = $exclude_product_id;
                    $ex_pro_variation_id = mipl_wc_sync_get_post_meta($meta_key, $post_meta_value);
                    $exclude_product_ids[] = $ex_pro_variation_id;
                }
            }
            $coupon_data['excluded_product_ids'] = $exclude_product_ids;

            $subsite_products_categories = $coupon_value->product_categories;
            $product_categories_ids = array();
            foreach ($subsite_products_categories as $category_id) {
                $meta_key = '_mipl_wc_sync_ref_term_id';
                $meta_value = $category_id;
                $mainsite_cat_id = mipl_wc_sync_fetch_term_meta_by_id($meta_key, $meta_value);
                if (!empty($mainsite_cat_id)) {
                    $product_categories_ids[] = $mainsite_cat_id;
                }
            }
            $coupon_data['product_categories'] = $product_categories_ids;

            $product_exclude_categories = $coupon_value->excluded_product_categories;
            $product_exclude_categories_ids = array();
            foreach ($product_exclude_categories as $exculde_category_id) {
                $meta_key = '_mipl_wc_sync_ref_term_id';
                $meta_value = $exculde_category_id;
                $mainsite_cat_id = mipl_wc_sync_fetch_term_meta_by_id($meta_key, $meta_value);
                if (!empty($mainsite_cat_id)) {
                    $product_exclude_categories_ids[] = $mainsite_cat_id;
                }
            }
            $coupon_data['excluded_product_categories'] = $product_exclude_categories_ids;

            $new_meta_array = [];
            if(!empty($coupon_value->meta_data)){

                foreach($coupon_value->meta_data as $meta_data){
                    
                    $data = (array)$meta_data;
                    $brand_ref_ids =[];
                    if($data['key']=="product_brands" || $data['key']=="exclude_product_brands"){

                        foreach($data['value'] as $brand_id){
                            $brand_ref_id = mipl_wc_sync_fetch_term_meta_by_id('_mipl_wc_sync_ref_brand_id', $brand_id);
                            $brand_ref_ids[] = (int)$brand_ref_id;
                        }
        
                        $new_meta_array[] = [
                            'key' => $data['key'],
                            'value' => $brand_ref_ids
                        ];

                    }else{
                        $new_meta_array[] = $data;
                    }
                }
            }

            $coupon_data['code'] = $coupon_value->code;
            $coupon_data['description'] = $coupon_value->description;
            $coupon_data['amount'] = $coupon_value->amount;
            $coupon_data['discount_type'] = $coupon_value->discount_type;
            $coupon_data['free_shipping'] = $coupon_value->free_shipping;
            $coupon_data['date_expires'] = $coupon_value->date_expires;
            $coupon_data['date_expires_gmt'] = $coupon_value->date_expires_gmt;
            $coupon_data['usage_limit'] = $coupon_value->usage_limit;
            $coupon_data['usage_limit_per_user'] = $coupon_value->usage_limit_per_user;
            $coupon_data['limit_usage_to_x_items'] = $coupon_value->limit_usage_to_x_items;
            $coupon_data['minimum_amount'] = $coupon_value->minimum_amount;
            $coupon_data['maximum_amount'] = $coupon_value->maximum_amount;
            $coupon_data['email_restrictions'] = $coupon_value->email_restrictions;
            $coupon_data['individual_use'] = $coupon_value->individual_use;
            $coupon_data['exclude_sale_items'] = $coupon_value->exclude_sale_items;
            $coupon_data['meta_data'] = $new_meta_array;


            $result = mipl_wc_json_create_item("coupons",$coupon_data);
            $synced_coupon_id = '';
            if(!empty($result) && !empty($result['status']) && $result['status'] == 'success'){
                $created_coupon_res = $result['data'];
                if(!empty($created_coupon_res)){
                    $synced_coupon_id = $created_coupon_res['id'];

                    update_post_meta($synced_coupon_id, '_mipl_wc_sync_ref_coupon_id', sanitize_text_field($site_coupon_id));
                    update_post_meta($synced_coupon_id, '_mipl_wc_sync_coupon_id', sanitize_text_field($site_coupon_id));
                    update_post_meta($synced_coupon_id, '_mipl_wc_sync_ref_coupon_subsite', sanitize_text_field('subsite'));

                    $status = "Success";
                    $message = "Coupon is created when current site coupon not available!";
                }
            }else{
                $status = "Failed";
                $message = "Coupon is not created! when current site coupon not available! " .$result['error_message'];
            }

            mipl_wc_sync_save_log([
                'time' => current_time('Y-m-d h:i:s'),
                'type' => 'coupon',
                'id' => $synced_coupon_id,
                'reference-id' => $site_coupon_id,
                'site-from' => 'Subsite',
                'site-to' => 'Mainsite',
                'message' => $message,
                'status' => $status,
            ]);

        }
    }

    // Delete order
    function delete_order($site_order_id) {

        if (empty($site_order_id)) {
            return false;
        }

        $order_id = mipl_wc_sync_get_mainsite_order_ref_id($site_order_id);

        if (empty($order_id)) { return false; }

        $order = wc_get_order( $order_id );
        $delete_response ="";
        if(!empty($order)){            
            $delete_response = $order->delete( false );        
        }

        if (!empty($delete_response)) {
            $status = "Success";
            $message = "Order is trashed!";
        } else {
            $status = "Failed";
            $message = "Order is not trashed!";
        }

        $csv_array = [
            'time' => current_time('Y-m-d h:i:s'),
            'type' => 'Order',
            'id' => $order_id,
            'reference-id' => $site_order_id,
            'site-from' => 'Subsite',
            'site-to' => 'Mainsite',
            'message' => $message,
            'status' => $status,
        ];

        if (!empty($csv_array)) {
            mipl_wc_sync_save_log($csv_array);
        }
    }

    //Add custom column in order
    function custom_shop_order_column($columns) {

        $custom_columns = array();
        foreach ($columns as $key => $column) {
            $custom_columns[$key] = $column;
            if ($key == 'order_number') {
                $custom_columns['reference-id'] = __('Reference Id',"mipl-wc-multisite-sync");
            }
        }

        return $custom_columns;
    }

    // Adding custom fields meta data for columns
    function custom_orders_list_column_content($column, $post_data) {

        switch ($column) {
            case 'reference-id' :

                if (!is_object($post_data)) {

                    $post_id = $post_data;
                    $order_obj = get_post($post_id);
                } else {

                    $post_id = @$post_data->id;
                    $order_obj = get_post($post_id);
                }

                $post_type = "";
                if (!empty($order_obj)) {
                    $post_type = $order_obj->post_type;
                }

                $saved_settings = array();
                $site_url = "";
                $saved_settings = get_option('_mipl_wc_sync_settings');
                if (!empty($saved_settings)) {
                    $saved_settings = json_decode($saved_settings, true);
                    if (isset($saved_settings['subsite_url']) && (!empty($saved_settings['subsite_url']))) {
                        $site_url = $saved_settings['subsite_url'];
                    }
                }

                $post_type_array = array('shop_order_placehold', 'shop_order');
                if (in_array($order_obj->post_type, $post_type_array) && is_admin()) {

                    $order = wc_get_order($post_id);

                    $ref_order_id = $order->get_meta('_mipl_wc_sync_ref_order_id', true);
                    $subsite = $order->get_meta('_mipl_wc_sync_subsite', true);
                    
                    if(empty($ref_order_id)){
                        $ref_order_id = get_post_meta($post_id, '_mipl_wc_sync_ref_order_id', true);
                        $subsite = get_post_meta($post_id, '_mipl_wc_sync_subsite', true);
                    }

                    if ($ref_order_id && $subsite && !empty($site_url)) {
                        $site_url = rtrim($site_url, '/');
                        $order_url = $site_url . '/wp-admin/post.php?post=' . $ref_order_id . '&action=edit';
                        $order_ref_data = "<a href='$order_url' target='_blank'>".__('Reference Id ',"mipl-wc-multisite-sync")."#$ref_order_id</a>";
                        echo wp_kses_post($order_ref_data);
                    } else {
                        echo esc_html('-');
                    }
                }
                break;
        }
    }

    // Manually orders sync
    function sync_missing_orders() {

        global $wpdb;

        $saved_time = get_option('_mipl_wc_sync_last_updated_order_time');

        $order_setting = mipl_wc_sync_get_sync_setting('order_subsite_to_mainsite');

        $i = 0;

        if ($order_setting == '1') {

            $product_sync_setting = mipl_wc_sync_get_sync_setting('order_product_stock_sync_during_order');

            if (empty($saved_time)) {

                $per_page = 5;
                $all_orders = array();
                $page = 1;
                $next_page = true;
                do {
                    try {
                        $order_response = $this->fetch_client('subsite')->get('orders', array('per_page' => $per_page, 'page' => $page));
                    } catch (\Throwable $e) {
                        $this->error[] = mipl_wc_sync_get_error_message($e);
                    }

                    if (!empty($order_response)) {
                        $all_orders = array_merge($all_orders, $order_response);
                        $page++;
                    } else {
                        $next_page = false;
                    }
                } while ($next_page);

                if (empty($all_orders)) {
                    echo wp_json_encode(array('status' => 'error', 'error_message' => __('There are no missing orders availables!',"mipl-wc-multisite-sync")));
                    die();
                }

                foreach ($all_orders as $order_value) {

                    $order_id = mipl_wc_sync_get_mainsite_order_ref_id($order_value->id);

                    $order_value = (array)$order_value;

                    $order_encode_data = wp_json_encode($order_value);
                    $order_decoded_data = json_decode($order_encode_data, true);

                    if (empty($order_id)) {
                        $result = $this->create_order($order_decoded_data, $site = "subsite");
                        $i++;
                    } else {
                        $result = $this->update_order($order_decoded_data, $site = "subsite");
                        $i++;
                    }

                    // sync product stock and variation stock
                    $order_lines_items = $order_decoded_data['line_items'];
                    foreach ($order_lines_items as $order_data) {
                        if ($product_sync_setting == '1') {
                            $this->product_obj->set_product_stock($site = 'subsite', $order_data['product_id']);
                            $this->product_obj->set_variations_stock($site = 'subsite', $order_data['product_id'], $order_data['variation_id']);
                        }
                    }
                }
            } else {

                $manually_sync_time = wp_date('Y-m-d\TH:i:s', $saved_time);

                if (!empty($manually_sync_time)) {
                    try {
                        $updated_post_response = $this->fetch_client('subsite')->get('orders', array('modified_after' => $manually_sync_time, 'per_page' => 100));
                    } catch (\Throwable $e) {
                        $this->error['subsite'] = mipl_wc_sync_get_error_message($e);
                    }
                }

                $i = 0;
                if (!empty($updated_post_response)) {
                    foreach ($updated_post_response as $res_key => $res_value) {
                        if (strtotime($res_value->date_modified) > $saved_time) {

                            $meta_key = '_mipl_wc_sync_ref_order_id';
                            $meta_value = $res_value->id;

                            $order_id = mipl_wc_sync_get_post_meta($meta_key, $meta_value);

                            $encode_order_data = wp_json_encode($res_value);
                            $decoded_order_data = json_decode($encode_order_data, true);

                            if (empty($order_id)) {
                                $result = $this->create_order($decoded_order_data, $site = "subsite");
                                $i++;
                            } else {
                                $result = $this->update_order($decoded_order_data, $site = "subsite");
                                $i++;
                            }

                            // sync product stock and variation stock
                            $order_lines_items = $decoded_order_data['line_items'];
                            foreach ($order_lines_items as $key => $value) {
                                if ($product_sync_setting == '1') {
                                    $this->product_obj->set_product_stock($site = 'subsite', $value['product_id']);
                                    $this->product_obj->set_variations_stock($site = 'subsite', $value['product_id'], $value['variation_id']);
                                }
                            }
                        }
                    }
                }
            }
        }

        $order_trash_setting = mipl_wc_sync_get_sync_setting('order_trash');

        // Delete order
        if ($order_trash_setting == '1') {
            $results = $wpdb->get_results("SELECT * FROM $wpdb->postmeta WHERE `meta_key`='_mipl_wc_sync_ref_order_id'");
            if (!empty($results)) {
                foreach ($results as $ref_key => $ref_value) {
                    $ref_id = $ref_value->meta_value;

                    try {
                        $response = $this->fetch_client('subsite')->get('orders/' . $ref_id);
                    } catch (\Throwable $e) {
                        $this->error['subsite'] = mipl_wc_sync_get_error_message($e);
                    }

                    $meta_key = '_mipl_wc_sync_ref_order_id';
                    $meta_value = $ref_id;

                    $order_id = mipl_wc_sync_get_post_meta($meta_key, $meta_value);
                    $order = wc_get_order($order_id);
                    $order_status = "";
                    if (!empty($order)) {
                        $order_status = $order->get_status();
                    }

                    if (!empty($response) && $response->status == 'trash' && $order_status != 'trash') {
                        $result = $this->delete_order($ref_id);
                        $i++;
                    }
                }
            }
        }

        update_option('_mipl_wc_sync_last_updated_order_time', sanitize_text_field(current_time("timestamp")));

        if ($i == 0) {
            echo wp_json_encode(array('status' => 'error', 'error_message' => __('There are no missing orders availables',"mipl-wc-multisite-sync")));
            die();
        } else {
            echo wp_json_encode(array('status' => 'success', 'success_message' => __('The missing orders have been successfully synchronized',"mipl-wc-multisite-sync")));
            die();
        }
    }

    // Reduce product stock after order created or updated
    function reduce_product_stock($id) {

        $order = wc_get_order($id);

        if(empty($order)){return;}

        $order_ref_id = get_post_meta($id, '_mipl_wc_sync_ref_order_id', true);

        if (!empty($order_ref_id)) {
           return;
        }

        foreach ($order->get_items() as $item_key => $item_values) {

            $item_data = $item_values->get_data();

            $product_id = $item_data['product_id'];
            $variation_id = $item_data['variation_id'];

            $ref_detailes = get_post_meta($product_id, '_mipl_wc_sync_reference_details', true);
            $product_variation_id = get_post_meta($variation_id, '_mipl_wc_sync_variation_ref_id', true);
            $product_ref_id = get_post_meta($product_id, '_mipl_wc_sync_product_reference_id', true);

            if (!empty($product_variation_id)) {
                $variation_obj = new \WC_Product_variation($variation_id);
                $stock = $variation_obj->get_stock_quantity();

                $stock_data = [
                    'stock_quantity' => $stock,
                ];

                if (!empty($ref_detailes)) {
                    $site_key = "";
                    if (!empty($product_ref_id)) {
                        $site_key = $product_ref_id . '_subsite';
                    }
                    $encoded_data = json_decode($ref_detailes);
                    if (isset($encoded_data->$site_key)) {
                        $ref_data = $encoded_data->$site_key;
                        if (isset($ref_data->status) && ($ref_data->status != 'synced')) {
                            continue;
                        }
                    }
                }

                try {
                    $result = $this->fetch_client('subsite')->put('products/' . $product_ref_id . '/variations/' . $product_variation_id, $stock_data);
                } catch (\Throwable $e) {
                    $this->error['subsite'] = mipl_wc_sync_get_error_message($e);
                }

                if (empty($this->error['subsite'])) {
                    $status = "Success";
                    $message = "Variation product stock sync completed!";
                } else {
                    $status = "Failed";
                    $message = "Variation product stock sync incompleted!";
                }

                $csv_array = [
                    'time' => current_time('Y-m-d h:i:s'),
                    'type' => 'Product Variation',
                    'id' => $product_ref_id,
                    'reference-id' => $product_variation_id,
                    'site-from' => 'Mainsite',
                    'site-to' => 'Subsite',
                    'message' => $message,
                    'status' => $status,
                ];
            } elseif ($ref_detailes) {

                $product = wc_get_product($product_id);
                $stock_quanity = $product->get_stock_quantity();

                if ($stock_quanity == NULL) {
                    return false;
                }

                $stock_data = [
                    'stock_quantity' => $stock_quanity,
                ];

                $encoded_data = json_decode($ref_detailes);
                foreach ($encoded_data as $data) {

                    if (!isset($data->status) && ($data->status != 'synced')) {
                        continue;
                    }

                    try {
                        $result = $this->fetch_client('subsite')->put('products/' . $data->id, $stock_data);
                    } catch (\Throwable $e) {
                        $this->error['subsite'] = mipl_wc_sync_get_error_message($e);
                    }
                }

                if (empty($this->error['subsite'])) {
                    $status = "Success";
                    $message = "Product stock sync completed!";
                } else {
                    $status = "Failed";
                    $message = "Product stock sync incompleted!" . $this->error['subsite'];
                }

                $csv_array = [
                    'time' => current_time('Y-m-d h:i:s'),
                    'type' => 'Product',
                    'id' => $product_id,
                    'reference-id' => $data->id,
                    'site-from' => 'Mainsite',
                    'site-to' => 'Subsite',
                    'message' => $message,
                    'status' => $status,
                ];
            }

            if (!empty($csv_array)) {
                mipl_wc_sync_save_log($csv_array);
            }
        }
    }

    
    //
    function reduce_product_stock_new($order_id){

        if(empty($order_id)){
            return;
        }

        $this->reduce_product_stock_at_created_time($order_id);

    }

    
    //
    function reduce_product_stock_at_created_time( $order_id ) {

        $product_order_setting = mipl_wc_sync_get_sync_setting('order_product_stock_sync_during_order');

        if ($product_order_setting != '1') {
            return;
        }

        if ( empty( $order_id ) ) {
            return;
        }

        $order = wc_get_order( $order_id );

        if ( ! $order ) {
            return;
        }

        if($order->get_status() == 'checkout-draft'){
            return;
        }

        $items          = $order->get_items();
        $all_product_ids = [];
        $variation_data  = [];

        $saved_json   = get_post_meta( $order_id, '_mipl_wc_sync_order_product_stock_items', true );
        if(empty($saved_json)){
            $saved_json = $order->get_meta('_mipl_wc_sync_order_product_stock_items', true );
        }

        $saved_map  = $saved_json ? json_decode( $saved_json, true ) : [];

        $updated_map   = $saved_map;
        $something_changed = false;

        foreach ( $items as $item ) {

            $line_id = $item->get_id();
            $qty     = $item->get_quantity();

            if ( ! isset( $saved_map[ $line_id ] ) || $saved_map[ $line_id ] != $qty ) {

                $something_changed = true;

                $product_id   = $item['product_id'] ?? 0;
                $variation_id = $item['variation_id'] ?? 0;

                if ( $product_id ) {
                    $all_product_ids[] = $product_id;
                }
                if ( $product_id && $variation_id ) {
                    $variation_data[] = [
                        'product_id'   => $product_id,
                        'variation_id' => $variation_id,
                    ];
                }

                $updated_map[ $line_id ] = $qty;
                
            }
        }

        if ( $something_changed ) {
            $order->update_meta_data('_mipl_wc_sync_order_product_stock_items',wp_json_encode( $updated_map ));
            $order->save();
        }else{
           return;
        }

        if ( empty( $all_product_ids ) && empty( $variation_data ) ) {
            return;
        }

        $batch_updates   = [ 'update' => [] ];
        $mainsite_lookup = [];

        foreach ( $all_product_ids as $main_product_id ) {

            $ref_details = json_decode( get_post_meta( $main_product_id, '_mipl_wc_sync_reference_details', true ), true );

            if ( empty( $ref_details ) ) {
                continue;
            }

            foreach ( $ref_details as $ref ) {

                if ( ( $ref['status'] ?? '' ) != 'synced' ) {
                    continue;
                }

                $product        = wc_get_product( $main_product_id );
                $stock_quantity = $product ? $product->get_stock_quantity() : null;

                if ( $stock_quantity == null ) {
                    continue;
                }

                $batch_updates['update'][] = [
                    'id'             => $ref['id'],
                    'stock_quantity' => $stock_quantity,
                ];
                $mainsite_lookup[ $ref['id'] ] = $main_product_id;

            }
        }
    

        if ( ! empty( $batch_updates['update'] ) ) {
            try {

                $result = $this->fetch_client( "subsite" )->post( 'products/batch', $batch_updates );

                if ( ! empty( $result->update ) ) {
                    foreach ( $result->update as $prod_data ) {
                        $ref_id  = $prod_data->id ?? '';
                        $main_id = $mainsite_lookup[ $ref_id ] ?? '';
                        $status  = isset( $prod_data->error ) ? 'Failed' : 'Success';
                        $message = isset( $prod_data->error )
                            ? 'Product stock sync failed: ' . $prod_data->error->message
                            : 'Product stock synced successfully!';

                            if($status == 'Success'){
                                update_post_meta($main_id, '_mipl_wc_sync_product_date_modified_gmt', $prod_data->date_modified_gmt);
                            }

                        mipl_wc_sync_save_log( [
                            'time'         => current_time( 'Y-m-d H:i:s' ),
                            'type'         => 'Product',
                            'id'           => $main_id,
                            'reference-id' => $ref_id,
                            'site-from'    => 'Mainstore',
                            'site-to'      => 'Subsite',
                            'message'      => $message,
                            'status'       => $status,
                        ] );
                    }
                }
            } catch ( \Throwable $e ) {

                $msg = "Product stock sync failed! " . mipl_wc_sync_get_error_message( $e );
                foreach ( $mainsite_lookup as $ref_id => $main_id ) {
                    mipl_wc_sync_save_log( [
                        'time'         => current_time( 'Y-m-d H:i:s' ),
                        'type'         => 'Product',
                        'id'           => $main_id,
                        'reference-id' => $ref_id,
                        'site-from'    => 'Mainstore',
                        'site-to'      => 'Subsite',
                        'message'      => $msg,
                        'status'       => 'Failed',
                    ] );
                }
            }
        }

        if ( empty( $variation_data ) ) {
            return;
        }

        $var_batch_updates = [];
        $var_lookup        = [];

        foreach ( $variation_data as $var ) {

            $main_pro_id = $var['product_id'];
            $main_var_id = $var['variation_id'];

            $ref_details           = json_decode( get_post_meta( $main_pro_id, '_mipl_wc_sync_reference_details', true ), true );
            $site_var_id = get_post_meta($main_var_id, '_mipl_wc_sync_variation_ref_id', true);

            if ( empty( $ref_details ) ) {
                continue;
            }

            $remote_product_id = '';
            foreach ( $ref_details as $ref ) {
                if ( ( $ref['status'] ?? '' ) == 'synced' ) {
                    $remote_product_id = $ref['id'];
                    break;
                }
            }
            if ( empty( $remote_product_id ) ) {
                continue;
            }

            if ( empty( $site_var_id ) ) {
                continue;
            }

            $product        = wc_get_product( $main_var_id );
            $stock_quantity = $product ? $product->get_stock_quantity() : null;
            if ( $stock_quantity == null ) {
                continue;
            }

            $var_batch_updates[ $remote_product_id ][] = [
                'product_id'     => $remote_product_id,
                'id'             => $site_var_id,
                'stock_quantity' => $stock_quantity,
            ];
            $var_lookup[ $site_var_id ] = $main_var_id;
        }

        foreach ( $var_batch_updates as $remote_product_id => $updates ) {
            try {
                $result = $this->fetch_client( "subsite" )->post( "products/$remote_product_id/variations/batch", [ 'update' => $updates ] );

                if ( ! empty( $result->update ) ) {
                    foreach ( $result->update as $prod_data ) {

                        $remote_var_id = $prod_data->id ?? '';
                        $main_var_id   = $var_lookup[ $remote_var_id ] ?? '';
                        $status        = isset( $prod_data->error ) ? 'Failed' : 'Success';
                        $message       = isset( $prod_data->error )
                            ? 'Variation stock sync failed: ' . $prod_data->error->message
                            : 'Variation stock synced successfully!';

                        if($status == 'Success'){
                            $parent_id = wp_get_post_parent_id( $main_var_id );
                            if(!empty($parent_id)){
                                update_post_meta($parent_id, '_mipl_wc_sync_product_date_modified_gmt', $prod_data->date_modified_gmt);
                            }
                        }

                        mipl_wc_sync_save_log( [
                            'time'         => current_time( 'Y-m-d H:i:s' ),
                            'type'         => 'Product',
                            'id'           => $main_var_id,
                            'reference-id' => $remote_var_id,
                            'site-from'    => 'Mainstore',
                            'site-to'      => 'Substore',
                            'message'      => $message,
                            'status'       => $status,
                        ] );
                    }
                }
            } catch ( \Throwable $e ) {
                $msg = "Variation stock sync failed! " . mipl_wc_sync_get_error_message( $e );
                foreach ( $updates as $item ) {
                    $remote_var_id = $item['id'];
                    $main_var_id   = $var_lookup[ $remote_var_id ] ?? '';
                    mipl_wc_sync_save_log( [
                        'time'         => current_time( 'Y-m-d H:i:s' ),
                        'type'         => 'Product',
                        'id'           => $main_var_id,
                        'reference-id' => $remote_var_id,
                        'site-from'    => 'Mainstore',
                        'site-to'      => 'Substore',
                        'message'      => $msg,
                        'status'       => 'Failed',
                    ] );
                }
            }
        }

    }


    // Reduce product stock 
    function reduce_product_stock_at_created_time_old($order_id) {

        if ( empty( $order_id ) ) {
            return;
        }

        $order = wc_get_order( $order_id );

        if ( ! $order ) {
            return;
        }

        if($order->get_status() == 'checkout-draft'){
            return;
        }

        $order_items = $order->get_items();

        $order_ref_id = get_post_meta($order_id, '_mipl_wc_sync_ref_order_id', true);

        if (!empty($order_ref_id)) {
            return;
        }

        foreach ($order_items as $items) {

            $product_id = $items['product_id'];
            $variation_id = $items['variation_id'];

            $ref_detailes = get_post_meta($product_id, '_mipl_wc_sync_reference_details', true);
            $product_variation_id = get_post_meta($variation_id, '_mipl_wc_sync_variation_ref_id', true);
            $product_ref_id = get_post_meta($product_id, '_mipl_wc_sync_product_reference_id', true);

            if (!empty($product_variation_id)) {
                $variation_obj = new \WC_Product_variation($variation_id);
                $stock = $variation_obj->get_stock_quantity();

                $stock_data = [
                    'stock_quantity' => $stock,
                ];

                if ($ref_detailes) {
                    $site_key = $product_ref_id . '_subsite';
                    $encoded_data = json_decode($ref_detailes);
                    if (isset($encoded_data->$site_key)) {
                        $ref_data = $encoded_data->$site_key;
                        if (isset($ref_data->status) && ($ref_data->status != 'synced')) {
                            continue;
                        }
                    }
                }

                try {
                    $result = $this->fetch_client('subsite')->put('products/' . $product_ref_id . '/variations/' . $product_variation_id, $stock_data);
                } catch (\Throwable $e) {
                    $this->error['subsite'] = mipl_wc_sync_get_error_message($e);
                }

                if (empty($this->error['subsite'])) {
                    $status = "Success";
                    $message = "Variation product stock sync completed!";
                } else {
                    $status = "Failed";
                    $message = "Variation product stock sync incompleted!";
                }

                $csv_array = [
                    'time' => current_time('Y-m-d h:i:s'),
                    'type' => 'Product Variation',
                    'id' => $product_ref_id,
                    'reference-id' => $product_variation_id,
                    'site-from' => 'Mainsite',
                    'site-to' => 'Subsite',
                    'message' => $message,
                    'status' => $status,
                ];

                if (!empty($csv_array)) {
                    mipl_wc_sync_save_log($csv_array);
                }
            } elseif ($ref_detailes) {

                $product = wc_get_product($product_id);
                $stock_quanity = $product->get_stock_quantity();

                $stock_data = [
                    'stock_quantity' => $stock_quanity,
                ];

                $encoded_data = json_decode($ref_detailes);
                foreach ($encoded_data as $data) {

                    if (!isset($data->status) && ($data->status != 'synced')) {
                        continue;
                    }

                    try {
                        $result = $this->fetch_client('subsite')->put('products/' . $data->id, $stock_data);
                    } catch (\Throwable $e) {
                        $this->error['subsite'] = mipl_wc_sync_get_error_message($e);
                    }

                    if (empty($this->error['subsite'])) {
                        $status = "Success";
                        $message = "Product stock sync completed!";
                    } else {
                        $status = "Failed";
                        $message = "Product stock sync incompleted!";
                    }

                    $csv_array = [
                        'time' => current_time('Y-m-d h:i:s'),
                        'type' => 'Product',
                        'id' => $product_id,
                        'reference-id' => $data->id,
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
        }
    }

    // Display notice order message
    function display_notice_order_message() {

        $order_id = '';

        $order_id = filter_input(INPUT_GET, 'post', FILTER_SANITIZE_NUMBER_INT);
      
        if (empty($order_id)) {
            $order_id = filter_input(INPUT_GET, 'id', FILTER_SANITIZE_NUMBER_INT);
        }

        if (empty($order_id)) {
            return false;
        }

        $order_post_type = get_post_type($order_id);

        $post_type_array = array('shop_order_placehold', 'shop_order');

        if (!in_array($order_post_type, $post_type_array)) {
            return false;
        }

        $ref_order_id = get_post_meta($order_id, '_mipl_wc_sync_ref_order_id', true);

        if (empty($ref_order_id)) {
            return false;
        }

        mipl_wc_sync_option_add_notice('info','MIPL WC Multisite Sync: This order has been synced from a subsite and is currently not editable. Click here to enable editing. ' . '<a href="#" class="mipl_wc_sync_enable_order_edit">Click Here</a>');

        // Display tax error
        $tax_error = get_post_meta($order_id, '_mipl_wc_sync_tax_lines_error', true);
        if (isset($tax_error) && $tax_error == '1') {
            mipl_wc_sync_option_add_notice('warning','MIPL WC Multisite Sync: The tax rates for this order do not match on both sites. Please confirm the tax rate settings in WooCommerce for both sites.');
        }
    }


    // Reduce product stock during order sync
    function sync_product_stock_during_order($order_info){

        remove_action('woocommerce_update_product', array($this->product_obj, 'store_product_ids_in_scheduled'));
        
        $products_items = $order_info['line_items'];

        if (!empty($products_items)) {
            $product_ids = wp_list_pluck($products_items, 'product_id');

            if (!empty($product_ids)) {
                $this->product_obj->set_products_stock_batch($product_ids);
            }

            $this->product_obj->set_variations_stock_batch($products_items);
        }

    }

}