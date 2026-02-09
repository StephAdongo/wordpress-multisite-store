<?php

namespace MIPL_WC_Sync;

Class MIPL_WC_Sync_Coupons {

    use MIPL_WC_SYNC_API_Client;

    public $error;
    public $untrashed;

    function __construct() {

        $this->error = array();
        $this->untrashed = true;        

    }

    // Coupon create or update
    function coupon_create_or_update($coupon_id,$post, $update ){

        if ( 'shop_coupon' !== $post->post_type ) {
            return;
        }

        if( !$this->untrashed ){
            return;
        }

        if($post->post_status != "publish" ) {
            return;
        }

        if(empty($coupon_id)) { return ; }

        $coupon_setting = mipl_wc_sync_get_sync_setting('coupon_main_to_subsite');

        if($coupon_setting != '1'){
            return false;
        }

        $coupon_info = mipl_wc_json_get_item("coupons/".$coupon_id);
        
        if(!empty($coupon_info) && !empty($coupon_info['status'] && $coupon_info['status'] =='error') ){
            return false;
        }
         
        $coupon_data = $coupon_info['data'];

        if(empty($coupon_data)){ return false; }

        $this->sync_coupons($coupon_data); 

    }


      // Trash coupon
      function coupon_trash($coupon_id){

        if (get_post_type($coupon_id) !== 'shop_coupon') {
            return false;
        }

        $coupon_setting = mipl_wc_sync_get_sync_setting('coupon_trash');

        if($coupon_setting != '1'){
            return false;
        }

        $this->delete_coupons($coupon_id);
        
    }


    // Restore coupon
    function untrash_coupon($coupon_id){

        if(empty($coupon_id)){
            return false;
        }

        if (get_post_type($coupon_id) !== 'shop_coupon') {
            return false;
        }

        $this->untrashed = false;

        $coupon_restore_setting = mipl_wc_sync_get_sync_setting('coupon_restore');

        if($coupon_restore_setting != '1'){
            return false;
        }

        $this->coupon_restore($coupon_id);
    }
    

    // Coupon synchronization mainsite to subsite
    function sync_coupons($coupon_info) {
    
        if (empty($coupon_info['id'])) {
            return false;
        }

        $main_coupon_id = $coupon_info['id'];
        $coupon_id = get_post_meta($main_coupon_id, '_mipl_wc_sync_coupon_id', true);

        $mainsite_product_ids = $coupon_info['product_ids'];
        $product_ids = array();
        foreach ($mainsite_product_ids as $value) {
            $pro_id = get_post_meta($value, '_mipl_wc_sync_product_reference_id', true);
            $pro_variation_id = get_post_meta($value, '_mipl_wc_sync_variation_ref_id', true);
            if (!empty($pro_id)) {
                $product_ids[] = $pro_id;
            } else {
                $product_ids[] = $pro_variation_id;
            }
        }
        $coupon_data['product_ids'] = $product_ids;

        $coupon_exclude_products = $coupon_info['excluded_product_ids'];
        $exclude_product_ids = array();
        foreach ($coupon_exclude_products as $pro_id) {
            $ex_pro_id = get_post_meta($pro_id, '_mipl_wc_sync_product_reference_id', true);
            $ex_pro_variation_id = get_post_meta($pro_id, '_mipl_wc_sync_variation_ref_id', true);
            if (!empty($ex_pro_id)) {
                $exclude_product_ids[] = $ex_pro_id;
            } else {
                $exclude_product_ids[] = $ex_pro_variation_id;
            }
        }
        $coupon_data['excluded_product_ids'] = $exclude_product_ids;

        $mainsite_products_categories = $coupon_info['product_categories'];
        $product_categories_ids = array();
        foreach ($mainsite_products_categories as $category_id) {
            $category_ref_id = get_term_meta($category_id, '_mipl_wc_sync_ref_term_id', true);
            if (!empty($category_ref_id)) {
                $product_categories_ids[] = $category_ref_id;
            }
        }
        $coupon_data['product_categories'] = $product_categories_ids;

        $product_exclude_categories = $coupon_info['excluded_product_categories'];
        $product_exclude_categories_ids = array();
        foreach ($product_exclude_categories as $category_id) {
            $category_ref_id = get_term_meta($category_id, '_mipl_wc_sync_ref_term_id', true);
            if (!empty($category_ref_id)) {
                $product_exclude_categories_ids[] = $category_ref_id;
            }
        }
        $coupon_data['excluded_product_categories'] = $product_exclude_categories_ids;

        $new_meta_array = [];
        if(!empty($coupon_info['meta_data'])){

            foreach($coupon_info['meta_data'] as $meta_data){
                
                $data = $meta_data->get_data();

                $brand_ref_ids =[];

                if($data['key']=="product_brands" || $data['key']=="exclude_product_brands"){

                    foreach($data['value'] as $brand_id){
    
                        $brand_ref_id = get_term_meta($brand_id, '_mipl_wc_sync_ref_brand_id', true);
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

        $coupon_data['code'] = $coupon_info['code'];
        $coupon_data['description'] = $coupon_info['description'];
        $coupon_data['amount'] = $coupon_info['amount'];
        $coupon_data['discount_type'] = $coupon_info['discount_type'];
        $coupon_data['description'] = $coupon_info['description'];
        $coupon_data['free_shipping'] = $coupon_info['free_shipping'];
        $coupon_data['date_expires'] = $coupon_info['date_expires'];
        $coupon_data['date_expires_gmt'] = $coupon_info['date_expires_gmt'];
        $coupon_data['usage_limit'] = $coupon_info['usage_limit'];
        $coupon_data['usage_limit_per_user'] = $coupon_info['usage_limit_per_user'];
        $coupon_data['limit_usage_to_x_items'] = $coupon_info['limit_usage_to_x_items'];
        $coupon_data['minimum_amount'] = $coupon_info['minimum_amount'];
        $coupon_data['maximum_amount'] = $coupon_info['maximum_amount'];
        $coupon_data['email_restrictions'] = $coupon_info['email_restrictions'];
        $coupon_data['individual_use'] = $coupon_info['individual_use'];
        $coupon_data['exclude_sale_items'] = $coupon_info['exclude_sale_items'];      
        $coupon_data['meta_data'] = $new_meta_array;

        if (!empty($coupon_id)) {

            try {
                $site_result = $this->fetch_client('subsite')->get('coupons/' . $coupon_id);
            } catch (\Throwable $e) {
                $this->error = mipl_wc_sync_get_error_message($e);
            }

            if (empty($site_result)) {

                $match_coupon_code = $coupon_info['code'];
                $match_coupon_code = array('code' => $coupon_info['code']);
                try {
                    $match_coupon_code = $this->fetch_client('subsite')->get('coupons', $match_coupon_code);
                    if (!empty($match_coupon_code)) {
                        $matched_coupon_id = $match_coupon_code[0]->id;
                    }
                } catch (\Throwable $e) {
                    $this->error = mipl_wc_sync_get_error_message($e);
                }

                try {

                    if (!empty($matched_coupon_id)) {
                        $result = $this->fetch_client('subsite')->put('coupons/' . $matched_coupon_id, $coupon_data);
                        if (!empty($result->id)) {
                            update_post_meta($main_coupon_id, '_mipl_wc_sync_coupon_id', sanitize_text_field($result->id));
                        }
                    } else {
                        $result = $this->fetch_client('subsite')->post('coupons', $coupon_data);
                        if (!empty($result->id)) {
                            update_post_meta($main_coupon_id, '_mipl_wc_sync_coupon_id', sanitize_text_field($result->id));
                        }
                    }
                } catch (\Throwable $e) {
                    $this->error = mipl_wc_sync_get_error_message($e);
                }

                if (empty($this->error) && empty($matched_coupon_id)) {
                    $status = "Success";
                    $message = "Coupon sync completed! Coupon code: " . $result->code;
                    ;
                } elseif (!empty($matched_coupon_id)) {
                    $status = "Success";
                    $message = "Update coupon sync completed! Coupon code:" . $result->code;
                } else {
                    $status = "Failed";
                    $message = "Coupon sync incompleted! " . $this->error;
                }
            } else {

                $match_coupon_code = $coupon_info['code'];
                $match_coupon_code = array('code' => $coupon_info['code']);
                try {
                    $match_coupon_code = $this->fetch_client('subsite')->get('coupons', $match_coupon_code);
                    if (!empty($match_coupon_code)) {
                        $matched_coupon_id = $match_coupon_code[0]->id;
                    }
                } catch (\Throwable $e) {
                    $this->error = mipl_wc_sync_get_error_message($e);
                }

                if (!empty($matched_coupon_id)) {

                    try {
                        $result = $this->fetch_client('subsite')->put('coupons/' . $coupon_id, $coupon_data);
                        if (!empty($result->id)) {
                            update_post_meta($main_coupon_id, '_mipl_wc_sync_coupon_id', sanitize_text_field($result->id));
                        }
                    } catch (\Throwable $e) {
                        $this->error = mipl_wc_sync_get_error_message($e);
                    }

                    if (empty($this->error)) {
                        $status = "Success";
                        $message = "Update coupon sync completed! Coupon code:" . $result->code;
                        ;
                    } else {
                        $status = "Failed";
                        $message = "Update coupon sync incompleted! " . $this->error;
                    }
                } elseif (!empty($coupon_id)) {

                    try {
                        $result = $this->fetch_client('subsite')->put('coupons/' . $coupon_id, $coupon_data);
                        if (!empty($result->id)) {
                            update_post_meta($main_coupon_id, '_mipl_wc_sync_coupon_id', sanitize_text_field($result->id));
                        }
                    } catch (\Throwable $e) {
                        $this->error = mipl_wc_sync_get_error_message($e);
                    }

                    if (empty($this->error)) {
                        $status = "Success";
                        $message = "Update coupon sync completed! Coupon code:" . $result->code;
                        ;
                    } else {
                        $status = "Failed";
                        $message = "Update coupon sync incompleted! " . $this->error;
                    }
                } else {

                    try {
                        $result = $this->fetch_client('subsite')->post('coupons', $coupon_data);
                        if (!empty($result->id)) {
                            update_post_meta($main_coupon_id, '_mipl_wc_sync_coupon_id', sanitize_text_field($result->id));
                        }
                    } catch (\Throwable $e) {
                        $this->error = mipl_wc_sync_get_error_message($e);
                    }

                    if (empty($this->error)) {
                        $status = "Success";
                        $message = "Coupon sync completed! Coupon code:" . $result->code;
                        ;
                    } else {
                        $status = "Failed";
                        $message = "Coupon sync incompleted! " . $this->error;
                    }
                }
            }
        } else {

            $match_coupon_code = $coupon_info['code'];
            $match_coupon_code = array('code' => $coupon_info['code']);
            try {
                $match_coupon_code = $this->fetch_client('subsite')->get('coupons', $match_coupon_code);
                if (!empty($match_coupon_code)) {
                    $matched_coupon_id = $match_coupon_code[0]->id;
                }
            } catch (\Throwable $e) {
                $this->error = mipl_wc_sync_get_error_message($e);
            }

            try {

                if (!empty($matched_coupon_id)) {
                    $result = $this->fetch_client('subsite')->put('coupons/' . $matched_coupon_id, $coupon_data);
                    if (!empty($result->id)) {
                        update_post_meta($main_coupon_id, '_mipl_wc_sync_coupon_id', sanitize_text_field($result->id));
                    }
                } elseif ($coupon_id) {
                    $result = $this->fetch_client('subsite')->put('coupons/' . $coupon_id, $coupon_data);
                } else {
                    $result = $this->fetch_client('subsite')->post('coupons', $coupon_data);
                    if (!empty($result->id)) {
                        update_post_meta($main_coupon_id, '_mipl_wc_sync_coupon_id', sanitize_text_field($result->id));
                    }
                }
            } catch (\Throwable $e) {
                $this->error = mipl_wc_sync_get_error_message($e);
            }

            if (empty($this->error) && empty($matched_coupon_id)) {
                $status = "Success";
                $message = "Coupon sync completed! Coupon code: " . $result->code;
                ;
            } elseif (!empty($matched_coupon_id)) {
                $status = "Success";
                $message = "Update coupon sync completed! Coupon code:" . $result->code;
            } else {
                $status = "Failed";
                $message = "Coupon sync incompleted! " . $this->error;
            }
        }

        $subsite_coupon_id = '';
        if(!empty($result)){
            $subsite_coupon_id = $result->id;
        }

        $csv_array = [
            'time' => current_time('Y-m-d h:i:s'),
            'type' => 'Coupon',
            'id' => $main_coupon_id,
            'reference-id' => $subsite_coupon_id,
            'site-from' => 'Mainsite',
            'site-to' => 'Subsite',
            'message' => $message,
            'status' => $status,
        ];

        if (!empty($csv_array)) {
            mipl_wc_sync_save_log($csv_array);
        }
    }
    

    // Coupon restored
    function coupon_restore($coupon_id) {

        $coupon_ref_id = get_post_meta($coupon_id, '_mipl_wc_sync_coupon_id', true);
        if (empty($coupon_ref_id)) {
            return false;
        }

        try {
            $coupon_info = $this->fetch_client('subsite')->get('coupons/' . $coupon_ref_id);
        } catch (\Throwable $e) {
            $this->error = mipl_wc_sync_get_error_message($e);
        }

        try {
            $delete_res = $this->fetch_client('subsite')->delete("coupons/$coupon_ref_id", ['force' => true]);
        } catch (\Throwable $e) {
            $this->error = mipl_wc_sync_get_error_message($e);
        }

        $coupon_info->status = 'publish';
        unset($coupon_info->id);

        try {
            $result = $this->fetch_client('subsite')->post('coupons/', $coupon_info);
            update_post_meta($coupon_id, '_mipl_wc_sync_coupon_id', sanitize_text_field($result->id));
        } catch (\Throwable $e) {
            $this->error = mipl_wc_sync_get_error_message($e);
        }

        $new_copuon_id = '';
        if (!empty($result)) {
            $new_copuon_id = $result->id;
        }

        if (empty($this->error)) {
            $status = "Success";
            $message = "Coupon restored successfully!";
        } else {
            $status = "Failed";
            $message = "Coupon not restored!" . $this->error;
        }

        $csv_array = [
            'time' => current_time('Y-m-d h:i:s'),
            'type' => 'Coupon',
            'id' => $coupon_id,
            'reference-id' => $new_copuon_id,
            'site-from' => 'Mainsite',
            'site-to' => 'Subsite',
            'message' => $message,
            'status' => $status,
        ];

        if (!empty($csv_array)) {
            mipl_wc_sync_save_log($csv_array);
        }
    }

    
    // Delete coupon
    function delete_coupons($id) {

        if (empty($id)) {
            return false;
        }

        $site_coupon_id = get_post_meta($id, '_mipl_wc_sync_coupon_id', true);

        if (empty($site_coupon_id)) {
            return false;
        }

        try {
            $result = $this->fetch_client('subsite')->delete("coupons/$site_coupon_id");
        } catch (\Throwable $e) {
            $this->error = mipl_wc_sync_get_error_message($e);
        }

        $coupon_code = '';
        if (!empty($result)) {
            $coupon_code = $result->code;
        }

        if (empty($this->error)) {
            $status = "Success";
            $message = "Coupon is deleted! Coupon code: " . $coupon_code;
        } else {
            $status = "Failed";
            $message = "Coupon is not deleted!" . $this->error;
        }

        $csv_array = [
            'time' => current_time('Y-m-d h:i:s'),
            'type' => 'Coupon',
            'id' => $id,
            'reference-id' => $site_coupon_id,
            'site-from' => 'Mainsite',
            'site-to' => 'Subsite',
            'message' => $message,
            'status' => $status,
        ];

        if (!empty($csv_array)) {
            mipl_wc_sync_save_log($csv_array);
        }
    }

    
    // After coupon title add reference id and site name
    function change_coupon_title($title, $id) {

        $coupon_obj = get_post($id);

        if (!empty($coupon_obj) && $coupon_obj->post_type == 'shop_coupon' && is_admin()) {

            $ref_coupon_id = get_post_meta($id, '_mipl_wc_sync_ref_coupon_id', true);
            $coupon_subsite = get_post_meta($id, '_mipl_wc_sync_ref_coupon_subsite', true);

            if ($ref_coupon_id && $coupon_subsite) {
                $title = ' (Ref ID #' . $ref_coupon_id . ' From ' . $coupon_subsite . ')';
                echo esc_html($title);
            }
        }
        return $title;
    }

    
    // Manually coupon sync
    function sync_missing_coupons() {

        global $wpdb;

        $coupon_setting = mipl_wc_sync_get_sync_setting('coupon_main_to_subsite');

        $i = 0;

        if ($coupon_setting == '1') {
 
            $saved_time = get_option('_mipl_wc_sync_last_updated_coupon_time');

            if (empty($saved_time)) {

                $next_page = true;
                $page = 1;
                $per_page = 5; 
                $all_coupons = [];
                
                do {

                    $coupons = mipl_wc_json_get_items("coupons", ['page' => $page, 'per_page' => $per_page]);
                
                    if (!empty($coupons) && $coupons['status'] == 'success') {
                        $coupon_response = $coupons['data'];
                        $all_coupons = array_merge($all_coupons, $coupon_response);
                
                        if (count($coupon_response) < $per_page) {
                            $next_page = false;
                        } else {
                            $page++; 
                        }
                    } else {
                        $next_page = false;
                    }
                
                } while ($next_page);

                if (empty($all_coupons)) {
                    update_option('_mipl_wc_sync_last_updated_coupon_time', sanitize_text_field(current_time("timestamp")));
                    echo wp_json_encode(array('status' => 'error', 'error_message' => __('There are no missing coupons availables!',"mipl-wc-multisite-sync")));
                    die();
                }

                $i = 0;
                foreach ($all_coupons as $coupon_key => $coupon_value) {
                    $result = $this->sync_coupons((array) $coupon_value);
                    $i++;
                }
            } else {

                $manually_sync_time = wp_date('Y-m-d\TH:i:s', $saved_time);

                $updated_post_response = array();

                if (!empty($manually_sync_time)) {

                    $updated_post_response = mipl_wc_json_get_items("coupons", ['modified_after' => $manually_sync_time, 'per_page' => 100]);
                }
            
                $i = 0;
                if (!empty($updated_post_response) && $updated_post_response['status'] == 'success') {
                    $updated_post_response = $updated_post_response['data'];

                    foreach ($updated_post_response as $ref_key => $ref_value) {
                        if (strtotime($ref_value['date_modified']) > $saved_time) {
                            $result = $this->sync_coupons($ref_value);
                            $i++;
                        }
                    }
                }
            }
        }

        $coupon_trash_setting = mipl_wc_sync_get_sync_setting('coupon_trash');

        // Delete coupons
        if ( $coupon_trash_setting == '1') {

            $results = $wpdb->get_results("SELECT * FROM $wpdb->postmeta WHERE `meta_key`='_mipl_wc_sync_coupon_id'");

            foreach ($results as $ref_key => $ref_value) {

                $cop_ref_id = $ref_value->post_id;

                $response = mipl_wc_json_get_item("coupons/".$cop_ref_id);
        
                if(!empty($response) && !empty($response['status'] && $response['status'] =='error') ){
                    continue;
                }else{
                    $response = $response['data'];
                }
                
                $site_coupon = array();
                $site_coupon_id = get_post_meta($cop_ref_id, '_mipl_wc_sync_coupon_id', true);

                try {
                    $site_coupon = $this->fetch_client('subsite')->get('coupons/' . $site_coupon_id);
                } catch (\Throwable $e) {
                    $this->error = mipl_wc_sync_get_error_message($e);	
                    continue;
                }

                if ((!empty($response) && $response['status'] == 'trash') && (!empty($site_coupon) && $site_coupon->status != 'trash') ) {
                    $result = $this->delete_coupons($cop_ref_id);
                    $i++;
                }
            }
        }

        update_option('_mipl_wc_sync_last_updated_coupon_time', sanitize_text_field(current_time("timestamp")));

        if ($i == 0) {
            echo wp_json_encode(['status' => 'error', 'error_message' => __('There are no missing coupons availables!',"mipl-wc-multisite-sync")]);
            die();
        } else {
            echo wp_json_encode(['status' => 'success', 'success_message' => __('The missing coupons have been successfully synchronized!',"mipl-wc-multisite-sync")]);
            die();
        }
    }

    
    // Sync all coupons
    function sync_all_coupons() {

        $sync_option = filter_input(INPUT_GET, 'sync_option', FILTER_DEFAULT);

        // $coupon_setting = mipl_wc_sync_get_sync_setting('coupon_main_to_subsite');

        // if ($coupon_setting != '1') {
        //     echo wp_json_encode(array(
        //         'status' => 404,
        //         'message' => __('MIPL WC Multisite Sync: Enable coupon sync settings! ', "mipl-wc-multisite-sync") .
        //                     " <a class='_mipl_wc_sync_redirect_sync_tab' href='#mipl_wc_sync_synchronization-setting'>Click Here</a>"
        //     ));
        //     die();
        // }

        global $wpdb;

        $sync_status_key = '_mipl_wc_sync_manual_sync_current_status';
        $sync_data_key   = '_mipl_wc_sync_manual_sync_data';

        $sync_status = get_option($sync_status_key, '');
        $sync_data_json = get_option($sync_data_key, '');
        $json_info = !empty($sync_data_json) ? json_decode($sync_data_json, true) : [];

        if (!empty($json_info)) {
            if (!empty($json_info['sync']) && $json_info['sync'] !== $sync_option) {
                echo wp_json_encode(array(
                    'message' => __("Sync process is executing please wait start for new sync process!", "mipl-wc-multisite-sync")
                ));
                die();
            }
        }

        $coupon_count = $wpdb->get_var(
            "SELECT COUNT(*) FROM $wpdb->posts WHERE `post_type`='shop_coupon' AND `post_status`='publish'"
        );

        $page = 1;
        $total_synced_id = 0;
        $total_inserted_id = [];
        $current_page = 1;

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

            $status = empty($coupon_count) ? 'Failed' : 'inprogress';

            $json_array = array(
                'page' => 0,
                'total' => $coupon_count,
                'last_inserted_id' => 0,
                'total_synced' => 0,
                'status' => $status,
                'total_inserted_id' => [],
                'site_id' => "Subsite",
                'sync' => 'coupons'
            );

            update_option($sync_data_key, wp_json_encode($json_array));

            if (empty($coupon_count)) {
                delete_option($sync_data_key);
                echo wp_json_encode(array('message' => __("Records not found!", "mipl-wc-multisite-sync")));
                die();
            }

            update_option($sync_status_key, 'inprogress');
        }

        $page_number = !empty($current_page) ? $current_page : $page;

        $sync_status_array = array('paused', 'aborted');

        $coupons = mipl_wc_json_get_items("coupons", [
            'status' => 'publish',
            'page'   => $current_page,
            'per_page' => 2
        ]);

        if (!empty($coupons) && isset($coupons['data']) && !empty($coupons['data'])) {

            foreach ($coupons['data'] as $coupon_value) {

                $coupon_id = $coupon_value['id'];

                $action = get_option($sync_status_key, 'inprogress');

                if (in_array($action, $sync_status_array)) {

                    $get_status = !empty($sync_data_json) ? json_decode($sync_data_json, true) : [];

                    if ($action == "paused") {
                        $get_status['status'] = "paused";
                    } else {
                        $get_status['status'] = "aborted";
                    }

                    update_option($sync_data_key, wp_json_encode($get_status));

                    if ($action == 'aborted') {
                        delete_option($sync_data_key);
                        delete_option($sync_status_key);
                    }

                    break;
                }

                if (in_array($coupon_id, $total_inserted_id)) {
                    continue;
                }

                $result = $this->sync_coupons($coupon_value);
                $total_synced_id++;

                $status = ($coupon_count == $total_synced_id) ? 'completed' : 'inprogress';

                $total_inserted_id[] = $coupon_id;

                $json_array = array(
                    'page' => $page_number,
                    'total' => $coupon_count,
                    'last_inserted_id' => $coupon_id,
                    'total_synced' => $total_synced_id,
                    'status' => $status,
                    'total_inserted_id' => $total_inserted_id,
                    'site_id' => "Subsite",
                    'sync' => 'coupons'
                );

                update_option($sync_data_key, wp_json_encode($json_array));
            }
        }

        $json_data = get_option($sync_data_key, '');
        $data = !empty($json_data) ? json_decode($json_data, true) : [];

        $sync_status = $data['status'];

        if ($sync_status == 'inprogress') {
            $last_page = $data['page'] + 1;
            $data['page'] = $last_page;
            update_option($sync_data_key, wp_json_encode($data));
        }

        echo wp_json_encode(array('status' => $sync_status));

        if ($sync_status == 'completed' || $sync_status == 'aborted') {
            sleep(2);
            delete_option($sync_data_key);
            delete_option($sync_status_key);
        }

        die();
    }
    

}