<?php

namespace MIPL_WC_Sync;

Class MIPL_WC_Sync_Products {

    use MIPL_WC_SYNC_API_Client;

    public $attr_by_name;
    public $error;
    public $media_array;
    public $synced_term_ids;
    public $parent_category_ids;
    public $parent_brand_ids;
    public $category_id;
    public $category_slug;
    public $images_array;

    function __construct() {

        $this->attr_by_name = array();
        $this->error = array();
        $this->media_array = array();
        $this->synced_term_ids = array();
        $this->parent_category_ids = array();
        $this->parent_brand_ids = array();
        $this->category_id = '';
        $this->category_slug = '';

    }


    // Set product stock subsite to mainsite
    function set_products_stock_batch($product_ids) {
   
        if (empty($product_ids)) {
            return false;
        }

        $reference_details = [];
        foreach ($product_ids as $site_product_id) {
            $meta_key   = '_mipl_wc_sync_product_reference_id';
            $meta_value = $site_product_id;
            $mainsite_product_id = mipl_wc_sync_get_post_meta($meta_key, $meta_value);

            if ($mainsite_product_id) {
                $reference_details[$site_product_id] = $mainsite_product_id;
            }
        }
     
        if (empty($reference_details)) {
            return false;
        }

        add_filter('woocommerce_rest_check_permissions', fn() => true, 99);

        $mainsite_ids = array_values($reference_details);
        $mainsite_products_response = mipl_wc_json_get_items("products",[
            'include'  => $mainsite_ids,
            'per_page' => 100,
            'include_status' =>'any,future,trash,draft,pending,private,publish'
        ]);

        $mainsite_products_map = [];
        if (!empty($mainsite_products_response['status']) && $mainsite_products_response['status'] === 'success') {
            foreach ($mainsite_products_response['data'] as $prod) {
                $mainsite_products_map[$prod['id']] = $prod;
            }
        }

        $product_ids_str = implode(',', array_keys($reference_details));

        try {
            $site_products_response = $this->fetch_client("subsite")->get("products",[
                'include'   => $product_ids_str,
                'per_page'  => 100
            ]);
        } catch (\Throwable $e) {
            $this->error[] = mipl_wc_sync_get_error_message($e);
            return false;
        }

        $site_products_map = [];
        if (!empty($site_products_response)) {
            foreach ($site_products_response as $prod) {
                $site_products_map[$prod->id] = $prod;
            }
        }

        $batch_updates = ['update' => []];

        foreach ($reference_details as $site_product_id => $mainsite_product_id) {
            $site_product_data     = $site_products_map[$site_product_id] ?? null;
            $mainsite_product_data = $mainsite_products_map[$mainsite_product_id] ?? null;

            if (!$site_product_data || !$mainsite_product_data) {
                continue;
            }

            $batch_updates['update'][] = [
                'id'             => $mainsite_product_id,
                'stock_quantity' => $site_product_data->stock_quantity,
            ];
        }


        if (!empty($batch_updates['update'])) {
            try {
                $result = mipl_wc_json_batch_items('products/batch', $batch_updates);

                foreach ($batch_updates['update'] as $update_item) {
                    $mainsite_product_id = $update_item['id'];

                    $site_product_id     = array_search($mainsite_product_id, $reference_details);

                    if (!empty($result['status']) && $result['status'] == 'success') {
                        $status  = "Success";
                        $message = "Product Stock Sync Completed!";

                    } else {
                        $status  = "Failed";
                        $message = "Product Stock Sync Incompleted!";
                    }

                    mipl_wc_sync_save_log([
                        'time'         => current_time('Y-m-d h:i:s'),
                        'type'         => 'Product',
                        'id'           => $mainsite_product_id,
                        'reference-id' => $site_product_id,
                        'site-from'    => 'Subsite',
                        'site-to'      => 'Mainsite',
                        'message'      => $message,
                        'status'       => $status,
                    ]);
                }

            } catch (\Throwable $e) {
                $this->error[] = mipl_wc_sync_get_error_message($e);
            }
        }
    }


    //
    function store_product_ids_in_scheduled($product_id, $product) {

        $product_sync_settings = mipl_wc_sync_get_sync_setting("product_sync_auto_main_to_sub");
       
        if($product_sync_settings != '1'){
            return false;
        }

        $saved_product_ids = get_option('_mipl_wc_sync_scheduled_product_ids_m2s', '{}');
        $saved_product_ids = json_decode($saved_product_ids, true) ?: [];

        $product_data = get_post($product_id);

        $parent_id = $product_data->post_parent;

        if($parent_id != 0){
            $product_id = $parent_id;
            $product_data = get_post($product_id);
        }

        if (!$product_data) {
            return;
        }

        if (!in_array($product_id, $saved_product_ids, true)) {
            $saved_product_ids[] = $product_id;
        }

        update_option('_mipl_wc_sync_scheduled_product_ids_m2s', wp_json_encode($saved_product_ids));
    }


    //
    function process_scheduled_products_m2s() {

        update_option('_mipl_wc_sync_last_visited_corn_time',current_time( 'timestamp',true ));

        $option_key      = '_mipl_wc_sync_scheduled_product_ids_m2s';
        $temp_option_key = '_mipl_wc_sync_scheduled_temp_product_ids_m2s';

        $scheduled_products = get_option($option_key, '[]');
        $scheduled_products = is_array($scheduled_products) ? $scheduled_products : json_decode($scheduled_products, true);
        if (!is_array($scheduled_products)) {
            $scheduled_products = [];
        }

        $temp_products = get_option($temp_option_key, '[]');
        $temp_products = is_array($temp_products) ? $temp_products : json_decode($temp_products, true);
        if (!is_array($temp_products)) {
            $temp_products = [];
        }


        if (!empty($scheduled_products)) {
            foreach ($scheduled_products as $product_id) {
                if (!in_array($product_id, $temp_products)) {
                    $temp_products[] = $product_id;
                }
                
                if (empty($temp_products)) {
                    unset($temp_products);
                }
            }

            update_option($temp_option_key, wp_json_encode($temp_products));
            update_option($option_key, '[]');
        }

        if (empty($temp_products)) {
            return false;
        }

        mipl_wc_sync_save_log([
            'time'         => current_time('Y-m-d H:i:s'),
            'type'         => 'Product',
            'id'           => '',
            'reference-id' => '',
            'site-from'    => 'Mainsite',
            'site-to'      => 'Subsite',
            'message'      => "Scheduled main-to-sub products sync started!",
            'status'       => 'Success',
        ]);

        $max_products_per_run = 5;
        $processed_count       = 0;
        $processed_products    = [];

        foreach ($temp_products as $product_id) {

            if ($processed_count >= $max_products_per_run) {
                break; 
            }

            // $product = wc_get_product($product_id);

            // if ($product) {
            //     $product_type = $product->get_type();
            //     if ($product_type == 'variation') {

            //         $scheduled_products = get_option($temp_option_key, '[]');
            //         $scheduled_products = is_array($scheduled_products) ? $scheduled_products : json_decode($scheduled_products, true);

            //         if (isset($temp_products[$site_id])) {
            //             $key = array_search($product_id, $temp_products[$site_id], true);
            //             if ($key !== false) {
            //                 unset($temp_products[$site_id][$key]);
            //             }
            //             if (empty($temp_products[$site_id])) {
            //                 unset($temp_products[$site_id]);
            //             }
            //         }
                    
            //         continue;
            //     }
            // }

            $processed_products[] = $product_id;
            $processed_count++;
            
        }

        $sync_settings = mipl_wc_sync_product_sync_setting();
        $category_sync_filter = mipl_wc_sync_get_sync_setting("product_sync_create_categories");
        $attribute_sync_filter = mipl_wc_sync_get_sync_setting("product_sync_create_attribute");
        $brand_sync_filter = mipl_wc_sync_get_sync_setting("product_sync_create_brands");

        if ($category_sync_filter == '1' && in_array('categories', $sync_settings)) {
            $this->mipl_sync_sites_prod_cats($processed_products);
        }

        if ($attribute_sync_filter == '1' && in_array('attributes', $sync_settings)) {
            $this->mipl_sync_sites_prod_atts($processed_products);
        }

        if ($brand_sync_filter == '1' && in_array('brands', $sync_settings)) {
            $this->mipl_sync_sites_prod_brands($processed_products);
        }

        if (in_array('tags', $sync_settings)) {
            $this->mipl_sync_sites_prod_tags($processed_products);
        }

        if (in_array('shipping_class', $sync_settings)) {
            $this->mipl_sync_sites_prod_shipping($processed_products);
        }

        $subsite_product_ref_ids = mipl_wc_sync_get_subsite_product_include_ids($processed_products);
        $response_ids = [];

        if (!empty($subsite_product_ref_ids)) {
            try {
                $response = $this->fetch_client("subsite")->get('products/', [
                    'include'         => array_values($subsite_product_ref_ids),
                    '_fields'         => 'id,slug',
                    'per_page'        => 100,
                    'include_status'  => 'any,future,trash,draft,pending,private,publish',
                ]);

                if (!empty($response)) {
                    foreach ($response as $resp_item) {
                        $prod_id = array_search($resp_item->id, $subsite_product_ref_ids, true);
                        if ($prod_id !== false) {
                            $response_ids[$prod_id] = $resp_item->id;
                        }
                    }
                }
            } catch (\Throwable $e) {
                $this->error[] = mipl_wc_sync_get_error_message($e);
            }
        }

        $this->mipl_product_batch_sync($processed_products, $response_ids);
        $this->sync_cross_up_sells_and_grouped_products();

        mipl_wc_sync_save_log([
            'time'         => current_time('Y-m-d H:i:s'),
            'type'         => 'Product',
            'id'           => '',
            'reference-id' => '',
            'site-from'    => 'Mainsite',
            'site-to'      => 'Subsite',
            'message'      => "Scheduled main-to-sub products sync ended!",
            'status'       => 'Success',
        ]);

        return $processed_count > 0;

    }


    //
    function process_scheduled_products_s2m() {

        update_option('_mipl_wc_sync_last_visited_corn_time',current_time( 'timestamp',true));

        $option_key      = '_mipl_wc_sync_scheduled_product_ids_s2m';
        $temp_option_key = '_mipl_wc_sync_scheduled_temp_product_ids_s2m';

        $scheduled_products = get_option($option_key, '[]');
        $scheduled_products = is_array($scheduled_products) ? $scheduled_products : json_decode($scheduled_products, true);
        if (!is_array($scheduled_products)) {
            $scheduled_products = [];
        }

        $temp_products = get_option($temp_option_key, '[]');
        $temp_products = is_array($temp_products) ? $temp_products : json_decode($temp_products, true);
        if (!is_array($temp_products)) {
            $temp_products = [];
        }

        if (!empty($scheduled_products)) {
            foreach ($scheduled_products as $product_id) {
                if (!in_array($product_id, $temp_products)) {
                    $temp_products[] = $product_id;
                }
                
                if (empty($temp_products)) {
                    unset($temp_products);
                }
            }

            update_option($temp_option_key, wp_json_encode($temp_products));
            update_option($option_key, '[]');
        }

        if (empty($temp_products)) {
            return false;
        }

        mipl_wc_sync_save_log([
            'time'         => current_time('Y-m-d H:i:s'),
            'type'         => 'Product',
            'id'           => '',
            'reference-id' => '',
            'site-from'    => 'Subsite',
            'site-to'      => 'Mainsite',
            'message'      => "Scheduled sub-to-main products sync started!",
            'status'       => 'Success',
        ]);

        $max_products_per_run = 5;
        $processed_count       = 0;
        $processed_products    = [];

        foreach ($temp_products as $product_id) {

            if ($processed_count >= $max_products_per_run) {
                break; 
            }

            $processed_products[] = $product_id;
            $processed_count++;
            
        }

        $products = $this->get_site_product_data($processed_products);

        $this->sync_product_subsite_to_mainsite_new($products);
        $this->sync_related_products_from_sites();

        mipl_wc_sync_save_log([
            'time'         => current_time('Y-m-d H:i:s'),
            'type'         => 'Product',
            'id'           => '',
            'reference-id' => '',
            'site-from'    => 'Subsite',
            'site-to'      => 'Mainsite',
            'message'      => "Scheduled sub-to-main products sync ended!",
            'status'       => 'Success',
        ]);

        return $processed_count > 0;

    }


    //
    function display_product_cron_notice_messages_m2s() {
        
        $product_sync_settings = mipl_wc_sync_get_sync_setting('product_sync_auto_main_to_sub');
        if ($product_sync_settings != '1') {
            return;
        }

        $saved_product_ids = get_option('_mipl_wc_sync_scheduled_product_ids_m2s');
        $saved_temp_product_ids = get_option('_mipl_wc_sync_scheduled_temp_product_ids_m2s');

        $saved_product_ids = !empty($saved_product_ids) ? json_decode($saved_product_ids, true) : [];
        $saved_temp_product_ids = !empty($saved_temp_product_ids) ? json_decode($saved_temp_product_ids, true) : [];

        if (!empty($saved_temp_product_ids)) {
            foreach ($saved_temp_product_ids as $key => $temp_product_ids) {
                $site_api_keys = isset($saved_product_ids[$key]) ? $saved_product_ids[$key] : [];
                if (!empty($temp_product_ids)) {
                    $saved_product_ids[$key] = array_unique(array_merge(
                        is_array($site_api_keys) ? $site_api_keys : [],
                        is_array($temp_product_ids) ? $temp_product_ids : []
                    ));
                }
            }
        }

        if (empty($saved_product_ids)) {
            return;
        }

        $product_count = is_array($saved_product_ids) ? count($saved_product_ids) : 0;
        if ($product_count == 0) {
            return;
        }

        $saved_settings = get_option('_mipl_wc_sync_settings');

        if (!empty($saved_settings)) {
            $saved_settings = json_decode($saved_settings, true);
        }

        if (empty($saved_settings)) {
            return false;
        }

        $site_url = '';
        if (isset($saved_settings['subsite_url'])) {
            $site_url = $saved_settings['subsite_url'];
        }
        
        $product_ids_attr = esc_attr( wp_json_encode( $saved_product_ids ) );

        $buttons_html  = '<a href="#" ';
        $buttons_html .= 'class="mipl_wc_sync_common_scheduled_products_m2s" ';
        $buttons_html .= 'data-product-ids="' . $product_ids_attr . '" ';
        $buttons_html .= 'style="margin-left:8px;margin-right:8px;">Sync Now</a>';

        $buttons_html .= '<a href="#" ';
        $buttons_html .= 'class="mipl_wc_sync_abort_product_sync_m2s" ';
        $buttons_html .= 'style="color:red; margin-left:8px;">Abort</a>';

        $notice_message = "<strong>{$product_count}</strong> Products scheduled - <strong>{$site_url}</strong>. {$buttons_html}";

        echo '<div class="notice notice-info is-dismissible mipl_wc_sync_product_notice_wrapper" style="padding:10px;">';
        echo '<h3 style="margin:0 0 10px 0;font-size:15px;">Products Sync - to substore (MIPL MultiStore Sync)</h3>';
        echo '<hr>' . $notice_message;
        echo '</div>';

    }


    function display_product_cron_notice_messages_s2m() {
        
        $product_sync_settings = mipl_wc_sync_get_sync_setting('product_sync_sub_to_main');
        if ($product_sync_settings != '1') {
            return;
        }

        $saved_product_ids = get_option('_mipl_wc_sync_scheduled_product_ids_s2m');
        $saved_temp_product_ids = get_option('_mipl_wc_sync_scheduled_temp_product_ids_s2m');

        $saved_product_ids = !empty($saved_product_ids) ? json_decode($saved_product_ids, true) : [];
        $saved_temp_product_ids = !empty($saved_temp_product_ids) ? json_decode($saved_temp_product_ids, true) : [];

        if (!empty($saved_temp_product_ids)) {
            foreach ($saved_temp_product_ids as $key => $temp_product_ids) {
                $site_api_keys = isset($saved_product_ids[$key]) ? $saved_product_ids[$key] : [];
                if (!empty($temp_product_ids)) {
                    $saved_product_ids[$key] = array_unique(array_merge(
                        is_array($site_api_keys) ? $site_api_keys : [],
                        is_array($temp_product_ids) ? $temp_product_ids : []
                    ));
                }
            }
        }

        if (empty($saved_product_ids)) {
            return;
        }

        $product_count = is_array($saved_product_ids) ? count($saved_product_ids) : 0;
        if ($product_count == 0) {
            return;
        }

        $saved_settings = get_option('_mipl_wc_sync_settings');

        if (!empty($saved_settings)) {
            $saved_settings = json_decode($saved_settings, true);
        }

        if (empty($saved_settings)) {
            return false;
        }

        $site_url = '';
        if (isset($saved_settings['subsite_url'])) {
            $site_url = $saved_settings['subsite_url'];
        }
        
        $product_ids_attr = esc_attr( wp_json_encode( $saved_product_ids ) );

        $buttons_html  = '<a href="#" ';
        $buttons_html .= 'class="mipl_wc_sync_common_scheduled_products_s2m" ';
        $buttons_html .= 'data-product-ids="' . $product_ids_attr . '" ';
        $buttons_html .= 'style="margin-left:8px;margin-right:8px;">Sync Now</a>';

        $buttons_html .= '<a href="#" ';
        $buttons_html .= 'class="mipl_wc_sync_abort_product_sync_s2m" ';
        $buttons_html .= 'style="color:red; margin-left:8px;">Abort</a>';

        $notice_message = "<strong>{$product_count}</strong> Products scheduled - <strong>{$site_url}</strong>. {$buttons_html}";

        echo '<div class="notice notice-info is-dismissible mipl_wc_sync_product_notice_wrapper" style="padding:10px;">';
        echo '<h3 style="margin:0 0 10px 0;font-size:15px;">Products Sync - from substore (MIPL MultiStore Sync)</h3>';
        echo '<hr>' . $notice_message;
        echo '</div>';

    }


    // Apply product sync status filter 
    function mipl_filter_products_by_sync_status($query) {

        global $pagenow, $typenow;

        if ($pagenow == 'edit.php' && $typenow == 'product' && isset($_GET['mipl_product_sync_status']) && $_GET['mipl_product_sync_status'] != '') {
            if ($query->is_main_query()) {
                $meta_query = (array) $query->get('meta_query');

                $status = sanitize_text_field($_GET['mipl_product_sync_status']);

                if ($status == 'synced') {
                    $meta_query[] = array(
                        'key'     => '_mipl_wc_sync_reference_details',
                        'value'   => '"status":"synced"', 
                        'compare' => 'LIKE',
                    );
                } elseif ($status === 'synced_trashed') {
                    $meta_query[] = array(
                        'key'     => '_mipl_wc_sync_reference_details',
                        'value'   => '"status":"deleted"',
                        'compare' => 'LIKE',
                    );
                } elseif ($status === 'not_synced') {
                    $meta_query[] = array(
                        'key'     => '_mipl_wc_sync_reference_details',
                        'compare' => 'NOT EXISTS',
                    );
                }

                $query->set('meta_query', $meta_query);
            }
        }
    }

    // Display product sync status options 
    function mipl_add_sync_status_filter() {
        global $typenow;

        if ($typenow == 'product') {
            $selected = isset($_GET['mipl_product_sync_status']) ? $_GET['mipl_product_sync_status'] : '';
            ?>
            <select name="mipl_product_sync_status">
                <option value=""><?php _e('All Sync Status', 'mipl-wc-multisite-sync'); ?></option>
                <option value="synced" <?php selected($selected, 'synced'); ?>><?php _e('Synced', 'mipl-wc-multisite-sync'); ?></option>
                <option value="synced_trashed" <?php selected($selected, 'synced_trashed'); ?>><?php _e('Synced (Trashed)', 'mipl-wc-multisite-sync'); ?></option>
                <option value="not_synced" <?php selected($selected, 'not_synced'); ?>><?php _e('Unsynced', 'mipl-wc-multisite-sync'); ?></option>
            </select>
            <?php
        }
    }


    // Show info message after product is created and updated
    function show_info_msg_after_product_updated() {

        global $post;

        $display_flag = false;

        $subsite_config_details = mipl_wc_sync_fetch_single_site_details('subsite');
        if (!empty($subsite_config_details)) {
            $display_flag = true;
        }

        if (isset($post->post_type) && $post->post_type == 'product' && $display_flag == true) {

            mipl_wc_sync_option_add_notice('info', "Click `Sync Product` button for synchronization!");

        }
    }

    // Add ReSync Reviews button
    function add_sync_reviews_button() {

        global $post;
     
        if (empty($post)) {
            return false;
        }

        $subsite_config_details = mipl_wc_sync_fetch_single_site_details('subsite');

        if (empty($subsite_config_details)) {
            return false;
        }

        $post_id = $post->ID;

        $product_ref_id = get_post_meta($post_id, '_mipl_wc_sync_product_reference_id', true);
        if (empty($product_ref_id)) {
            return false;
        }
        ?>
        <script>
            jQuery("#add-new-comment button").after("<button type='button' value='<?php echo esc_html($post_id); ?>' class='button mipl_wc_resync_reviews' title='Sync all product reviews from subsite'>" + 'Resync All Reviews' + "</button>");
            jQuery(".mipl_wc_resync_reviews").after("<div class='mipl_wc_sync_loader'></div>");
        </script>
        <?php
    }

    //Add sync products row action
    function add_product_sync_row_action($actions, $post) {

        $subsite_details = mipl_wc_sync_fetch_single_site_details('subsite');

        if (empty($subsite_details)) {
            return $actions;
        }

        if ($post->post_type == "product") {
            $actions['mipl_wc_product_sync_row_title'] = '<a class="mipl_wc_sync_product_row_action" href="#" data-product-id="' . esc_html($post->ID) . '">' . esc_html("Sync") . '</a>';
        }

        return $actions;
    }

    // Product sync using row actions
    function product_sync_on_row_action() {

        $product_id = filter_input(INPUT_GET, 'product_id', FILTER_SANITIZE_NUMBER_INT);

        if (empty($product_id)) {
            return false;
        }

        $this->common_func_product_sync($product_id);
        
        update_post_meta($product_id, '_mipl_wc_sync_updated_product_save', 'yes');

        if (empty($this->error)) {
            echo wp_json_encode(['status' => 'success', 'success_message' => __('Product sync completed',"mipl-wc-multisite-sync")]);
        } else {
            echo wp_json_encode(['status' => 'error', 'error_message' => $this->error]);
        }

        die();
    }

    // Adding a custom sync column to admin products list
    function custom_product_column($columns) {

        $subsite_details = mipl_wc_sync_fetch_single_site_details('subsite');

        if (empty($subsite_details)) {
            return $columns;
        }

        $custom_columns = array();
        foreach ($columns as $key => $column) {

            $custom_columns[$key] = $column;
            if ($key == 'name') {
                $custom_columns['mipl-wc-sync-product_ref_id'] = __('Sync Status',"mipl-wc-multisite-sync");
            }
        }

        return $custom_columns;
    }

    // Display product custom columns content
    function custom_product_list_column_content($column, $product_id) {

        switch ($column) {
            case 'mipl-wc-sync-product_ref_id' :

                $saved_settings = array();
                $saved_settings = get_option('_mipl_wc_sync_settings');
                $site_url = '';

                if (!empty($saved_settings)) {
                    $saved_settings = json_decode($saved_settings, true);
                }

                if (isset($saved_settings['subsite_url']) && !empty($saved_settings['subsite_url'])) {
                    $site_url = $saved_settings['subsite_url'];
                }

                $site_url = rtrim($site_url, '/');

                $reference_details = get_post_meta($product_id, '_mipl_wc_sync_reference_details', true);

                if ( ! empty($reference_details) ) {
                    $reference_details = json_decode($reference_details, true);

                    if ( is_array($reference_details) ) {
                        foreach ( $reference_details as $site_key => $ref ) {
                            $product_ref_id     = isset($ref['id']) ? intval($ref['id']) : 0;
                            $product_ref_site   = isset($ref['site']) ? esc_html($ref['site']) : '';
                            $product_ref_status = isset($ref['status']) ? esc_html(ucwords($ref['status'])) : '';

                            if ( $product_ref_id && $product_ref_site ) {
                                $reference_site_url = $site_url . '/wp-admin/post.php?post=' . $product_ref_id . '&action=edit';
                                
                                echo '<a href="' . esc_url($reference_site_url) . '" target="_blank">#' . $product_ref_id . '</a>';
                                echo ', ' . $product_ref_status . '<br>';
                            }
                        }
                    }
                } else {
                    echo '-';
                }

                // $product_ref_id = "";
                // $product_ref_id = get_post_meta($product_id, '_mipl_wc_sync_product_reference_id', true);
                // if (empty($product_ref_id)) {
                //     $product_ref_id = get_post_meta($product_id, '_mipl_wc_sync_ref_product_id', true);
                // }

                // if (!empty($site_url) && !empty($product_ref_id)) {
                //     $reference_site_url = $site_url . '/wp-admin/post.php?post=' . $product_ref_id . '&action=edit';
                //     $product_ref_data = "<a href='$reference_site_url' target='_blank'>Ref Id #$product_ref_id</a>";
                //     echo wp_kses_post($product_ref_data);
                // } else {
                //     echo '-';
                // }

                break;
        }
    }

    // Adding Sync Products bluk action option
    function product_bulk_sync_action($bulk_actions) {

        $product_sync_process = get_option('_mipl_wc_sync_product_popup_sync_status');

        if (!empty($product_sync_process)) {
            return $bulk_actions;
        }

        $subsite_details = mipl_wc_sync_fetch_single_site_details('subsite');

        if (empty($subsite_details)) {
            return $bulk_actions;
        }

        $bulk_actions['sync_products'] = __('Sync Products',"mipl-wc-multisite-sync");

        return $bulk_actions;
    }

    // Sync products using bluk action
    function apply_product_sync_filter($redirect_to, $action, $product_ids) {

        if ($action != 'sync_products') {
            return false;
        }

        if (empty($product_ids)) {
            return false;
        }

        foreach ($product_ids as $product_id) {
            $this->common_func_product_sync($product_id);
        }

        $post_type = filter_input(INPUT_GET, 'post_type', FILTER_DEFAULT);

        if (isset($post_type) && $post_type == 'product' && empty($this->error)) {
            mipl_wc_sync_option_add_notice('success', 'Product sync completed!');
        } else {
            mipl_wc_sync_option_add_notice('error','Product sync incompleted!');
        }

        header("Location: " . admin_url("edit.php?post_type=product"));
        die();
    }

    // Resync all reviews
    function resync_all_reviews() {

        $product_id = filter_input(INPUT_GET, 'product_id', FILTER_SANITIZE_NUMBER_INT);

        if (!isset($product_id) && empty($product_id)) {
            echo wp_json_encode(['status' => 'error', 'error_message' => __('Invalid product Id!',"mipl-wc-multisite-sync")]);
            die();
        }

        $sync_setting = mipl_wc_sync_get_sync_setting('product_reviews_sub_to_main');

        if($sync_setting != '1'){
            echo wp_json_encode(['status' => 'error', 'error_message' => __('The product reviews setting not saved!',"mipl-wc-multisite-sync")]);
            die();
        }

        $product_ref_id = get_post_meta($product_id, '_mipl_wc_sync_product_reference_id', true);

        if (empty($product_ref_id)) {
            return false;
        }

        $per_page = 5;
        $all_reviews = array();

        $status_array = ['spam', 'approved', 'hold', 'trash'];

        foreach ($status_array as $status) {

            $page = 1;
            $next_page = true;

            do {
                try {
                    $reviews_response = $this->fetch_client('subsite')->get('products/reviews', array('product' => [$product_ref_id], 'per_page' => $per_page, 'page' => $page, 'status' => $status));
                } catch (\Throwable $e) {
                    $this->error[] = mipl_wc_sync_get_error_message($e);
                }

                if (!empty($reviews_response)) {
                    $all_reviews = array_merge($all_reviews, $reviews_response);
                    $page++;
                } else {
                    $next_page = false;
                }
            } while ($next_page);
        }

        if (empty($all_reviews)) {
            echo wp_json_encode(['status' => 'Failed', 'error_message' => __('There are no product reviews available!',"mipl-wc-multisite-sync")]);
            die();
        }

        foreach ($all_reviews as $reviews_data) {

            $reviews_data = (array) $reviews_data;
            $review_id = $reviews_data['id'];

            unset($reviews_data['id']);

            $meta_key = '_mipl_wc_sync_review_ref_id';
            $meta_value = $review_id;
            $review_ref_id = mipl_wc_sync_fetch_comment_meta_by_id($meta_key, $meta_value);

            $reviews_data['product_id'] = $product_id;

            if (empty($review_ref_id)) {

                $mainsite_reviews = mipl_wc_json_create_item("products/reviews",$reviews_data);

                $reviews_ref_id = '';
                if(!empty($mainsite_reviews) && !empty($mainsite_reviews['status']) && $mainsite_reviews['status'] == 'success'){

                    $created_reviews_res = $mainsite_reviews['data'];
                    if(!empty($created_reviews_res)){
                        $reviews_ref_id = $created_reviews_res['id'];
                        add_comment_meta($reviews_ref_id, '_mipl_wc_sync_review_ref_id', $review_id);

                        $status = "Success";
                        $message = "Create product review sync completed!";
                    }
                }else{
                    $status = "Failed";
                    $message = "Create product review sync incompleted! ".$mainsite_reviews['error_message'];
                }


            } else {

                $mainsite_reviews = mipl_wc_json_update_item("products/reviews/".$review_ref_id,$reviews_data);

                $reviews_ref_id = '';
                if(!empty($mainsite_reviews) && !empty($mainsite_reviews['status']) && $mainsite_reviews['status'] == 'success'){
                    $updated_reviews_res = $mainsite_reviews['data'];
                    if(!empty($updated_reviews_res)){
                        $reviews_ref_id = $updated_reviews_res['id'];

                        $status = "Success";
                        $message = "Update product review sync completed!";
                    }
                }else{
                    $status = "Failed";
                    $message = "Update product review sync incompleted!";
                }

            }

            $csv_array = [
                'time' => current_time('Y-m-d h:i:s'),
                'type' => 'Product Reviews',
                'id' => $reviews_ref_id,
                'reference-id' => $review_id,
                'site-from' => 'Subsite',
                'site-to' => 'Mainsite',
                'message' => $message,
                'status' => $status,
            ];

            if (!empty($csv_array)) {
                mipl_wc_sync_save_log($csv_array);
            }

            sleep(2);
        }

        echo wp_json_encode(['status' => 'success', 'success_message' => __('The product reviews have been synchronized successfully!',"mipl-wc-multisite-sync")]);
        die();
    }

    // Get product
    function fetch_product($site, $id = '', $data = array()) {

        try {
            $result = $this->fetch_client($site);
            if (empty($result)) {
                return;
            }
            return $result->get('products/' . $id, $data);
        } catch (\Throwable $e) {
            $this->error[] = mipl_wc_sync_get_error_message($e);;
            return array();
        }
    }

    // Set product
    function set_product($site, $id = '', $data = array()) {

        if (empty($data)) {
            return false;
        }

        $mainsite_post_id = $data['id'];

        unset($data['id']);
        unset($data['variations']);

        $message = "";
        $status = "";
        $result ="";

        if (empty($reference_details)) {
            $reference_details = array();
        }

        if (empty($id)) {

            if (isset($data['type']) && $data['type'] == 'variation') {
                return false;
            }

            try {
                $result = $this->fetch_client($site)->post('products', $data);

                if (!empty($result->id) && $site == 'subsite') {
                    update_post_meta($mainsite_post_id, '_mipl_wc_sync_product_reference_id', sanitize_text_field($result->id));

                    $reference_details[$result->id . '_' . $site] = array('id' => $result->id, 'site' => $site, 'status' => 'synced');
                    update_post_meta($mainsite_post_id, '_mipl_wc_sync_reference_details', wp_json_encode($reference_details));

                }
            } catch (\Throwable $e) {
                $this->error[] = mipl_wc_sync_get_error_message($e);
            }

            $product_name = '';
            if (!empty($result)) {
                $product_name = $result->name;
            }

            if (empty($this->error)) {
                $status = "Success";
                $message = "Create product sync completed! Product Name: " . $product_name;
            } else {
                foreach ($this->error as $errors) {
                    $status = "Failed";
                    $message = "Create product sync incompleted!" . $errors;
                }
            }

        } else {

            try {
                $result = $this->fetch_client($site)->put('products/' . $id, $data);
            } catch (\Throwable $e) {
                $this->error[] = mipl_wc_sync_get_error_message($e);
            }

            if (!empty($result) && $site == 'subsite') {
                $reference_details[$result->id . '_' . $site] = array('id' => $result->id, 'site' => $site, 'status' => 'synced');
                update_post_meta($mainsite_post_id, '_mipl_wc_sync_product_reference_id', sanitize_text_field($result->id));
                update_post_meta($mainsite_post_id, '_mipl_wc_sync_reference_details', wp_json_encode($reference_details));

            }

            if (empty($this->error)) {
                $status = "Success";
                $message = "Update product sync completed! Product Name: " . $result->name;
            } else {
                foreach ($this->error as $errors) {
                    $status = "Failed";
                    $message = "Update product sync incompleted!" . $errors;
                }
            }
        }

        $synced_product_id = "";
        if (!empty($result)) {
            $synced_product_id = $result->id;
        }

        if (!empty($this->media_array) && $site == 'subsite') {
            update_post_meta($mainsite_post_id, '_mipl_wc_sync_reference_media_details', wp_json_encode($this->media_array));
        }

        $csv_array = [
            'time' => current_time('Y-m-d h:i:s'),
            'type' => 'Product',
            'id' => $mainsite_post_id,
            'reference-id' => $synced_product_id,
            'site-from' => 'Mainsite',
            'site-to' => 'Subsite',
            'message' => $message,
            'status' => $status,
        ];

        if (!empty($csv_array)) {
            mipl_wc_sync_save_log($csv_array);
        }

        return $result;
    }

    // Set categories
    function set_categories($site, $data) {

        $product_id = $data['id'];

        if (empty($data['categories'])) {
            return array();
        }

        $categories = array();

        $this->auto_sync_categories($data['categories']);

        foreach ($data['categories'] as $category_id) {

            $category_ref_id = get_term_meta($category_id['id'], '_mipl_wc_sync_ref_term_id', true);

            if (!empty($category_ref_id)) {
                $categories[] = array('id' => $category_ref_id);
            }
        }

        if (!empty($categories)) {
            return $categories;
        }
    }

    //Auto sync_categories at product create and update time
    function auto_sync_categories($categories) {

        $subsite_details = mipl_wc_sync_fetch_single_site_details('subsite');

        if (empty($subsite_details)) {
            return false;
        }
        
        $product_sync_settings = mipl_wc_sync_get_sync_setting("product_sync_create_categories");

        if($product_sync_settings != '1'){
            return false;
        }
        
        foreach($categories as $cat_data){

            $cat_id = $cat_data['id'];

            $category_ref_id = get_term_meta($cat_id, '_mipl_wc_sync_ref_term_id', true);

            if (!empty($category_ref_id)) {
                continue;
            }

            $this->sync_categories($cat_id);

        }

    }

    // Set tags
    function set_tags($site, $data) {

        if (empty($data['tags'])) {
            return array();
        }

        return $data['tags'];

        // Disabled below code [18/12/2024]
        // $tags = array();
        // $search = array();
        // $create = array();
        // foreach ($data['tags'] as $key => $value) {
        //     $search = array('slug' => $value->slug);
        //     $is_exits = false;
        //     try {
        //         $tag = $this->fetch_client($site)->get('products/tags', $search);
        //     } catch (\Throwable $e) {
        //         $this->error[] = $e;
        //         continue;
        //     }
        //     if (!empty($tag)) {
        //         foreach ($tag as $key1 => $value1) {
        //             if ($value1->slug == $value->slug) {
        //                 $is_exits = true;
        //                 $tags[] = array('id' => $value1->id);
        //             }
        //         }
        //     }
        //     if (!$is_exits) {
        //         $create = array(
        //             'name' => $value->name,
        //         );
        //         try {
        //             $tag = $this->fetch_client($site)->post('products/tags', $create);
        //         } catch (\Throwable $e) {
        //             $this->error[] = $e;
        //             continue;
        //         }

        //         $tags[] = array('id' => $tag->id);
        //     }
        // }
        // return $tags;
    }

    // Set attributes
    function set_attributes($site, $data) {

        $product_sync_settings = mipl_wc_sync_get_sync_setting("product_sync_create_attribute");

        if($product_sync_settings == '1'){
            $this->auto_sync_attributes($data['attributes']);
        }

        $new_attribute_data = [];
        if(!empty($data['attributes'])){
            foreach($data['attributes'] as $attribute_data){
                unset($attribute_data['id']);
                $new_attribute_data[] = $attribute_data;
            }
        }

        return $new_attribute_data;


        // Disabled below code[18/12/2024]

        // $attrs = array();
        // $existing_attr = array();
        // $existing_attr_terms = array();
        // $attr_by_name = array();
        // try {
        //     $attributes_list = $this->fetch_client($site)->get('products/attributes');
        // } catch (\Throwable $e) {
        //     $this->error[] = $e;
        //     return array();
        // }
        // foreach ($attributes_list as $key => $value) {

        //     $existing_attr[$value->name] = $value;
        //     $attr_by_name[$value->name] = $value->id;
        //     $id = $value->id;
        //     $terms = array();
        //     try {
        //         $terms = $this->fetch_client($site)->get("products/attributes/$value->id/terms");
        //     } catch (\Throwable $e) {
        //         $this->error[] = $e;
        //         continue;
        //     }

        //     $existing_attr_terms[$value->name] = array();
        //     foreach ($terms as $key1 => $value1) {
        //         if (is_object($value1)) {
        //             $existing_attr_terms[$value->name][$value1->name] = $value1;
        //         }
        //     }
        // }
        // $attrs = array();
        // foreach ($attributes as $key => $value) {
        //     try {
        //         $terms = $this->fetch_client('main')->get("products/attributes/$value->id/terms");
        //     } catch (\Throwable $e) {
        //         $this->error[] = $e;
        //         continue;
        //     }
        //     if (isset($existing_attr[$value->name])) {
        //         $attrs[$value->name] = $existing_attr[$value->name];

        //         foreach ($terms as $key1 => $value1) {

        //             if (!isset($existing_attr_terms[$value->name][$value1->name])) {
        //                 $term = [
        //                     'name' => $value1->name,
        //                 ];
        //                 $id = $attrs[$value->name]->id;
        //                 try {
        //                     $existing_attr_terms[$value->name][$value1->name] = ($this->fetch_client($site)->post("products/attributes/$id/terms", $term));
        //                 } catch (\Throwable $e) {
        //                     $this->error[] = $e;
        //                     continue;
        //                 }
        //             }
        //         }
        //     } else {
        //         $create = array(
        //             'name' => $value->name,
        //             'type' => $value->type,
        //             'order_by' => $value->order_by,
        //             'has_archives' => $value->has_archives,
        //         );

        //         $create = array_filter($create);
        //         try {
        //             $result = $this->fetch_client($site)->post('products/attributes', $create);
        //             if ($result) {
        //                 $existing_attr[$value->name] = $attrs[$value->name] = $result;
        //                 $attr_by_name[$existing_attr[$value->name]->name] = $existing_attr[$value->name]->id;
        //             }
        //         } catch (\Throwable $e) {
        //             $this->error[] = $e;
        //             continue;
        //         }
        //         foreach ($terms as $key1 => $value1) {
        //             $term = [
        //                 'name' => $value1->name,
        //             ];
        //             if (!isset($attrs[$value->name])) {
        //                 continue;
        //             }
        //             $id = $attrs[$value->name]->id;
        //             try {
        //                 $existing_attr_terms[$value->name][$value1->name] = ($this->fetch_client($site)->post("products/attributes/$id/terms", $term));
        //             } catch (\Throwable $e) {
        //                 $this->error[] = $e;
        //                 continue;
        //             }
        //         }
        //     }
        // }

        // $products_attribute = array();

        // foreach ($data['attributes'] as $key => $value) {
        //     $value = (array) $value;
        //     $value['id'] = isset($attr_by_name[$value['name']]) ? $attr_by_name[$value['name']] : 0;
        //     $products_attribute[] = $value;
        // }

        // $this->attr_by_name[$site] = $attr_by_name;

        // if (!empty($products_attribute)) {
        //     return $products_attribute;
        // }
    }

    //
    function auto_sync_attributes($attribute_data){

        if(empty($attribute_data)){
            return;
        }

        foreach($attribute_data as $value){

            if($value['id'] == 0){
                continue;
            }

            $create_data = array(
                'name' => $value['name'],
                'slug'=> $value['slug']
            );
    
            $this->sync_attribute($value['id'],$create_data);
        }

   
    }

    //
    function create_or_update_brand($term_id, $taxonomy_id, $taxonomy){
   
        if($taxonomy != "product_brand"){
            return;
        }

        $brand_setting = mipl_wc_sync_get_sync_setting('product_brands_main_to_sub');

        if($brand_setting != '1'){
            return;
        }

        $brand_ref_id = get_term_meta($term_id, '_mipl_wc_sync_ref_brand_id', true);

        if(empty($brand_ref_id)){
            $this->create_brand($term_id);
        }else{
            $this->update_brand($term_id,$brand_ref_id);
        }   

    }
 
    
    function get_brands($brands_data){

        if (empty($brands_data)) {
            return array();
        }

        $this->get_parent_brand_ids($brands_data);
         
        $preparing_brand_data = array();

        foreach($brands_data as $brand){
            
            $main_brand_id = $brand['id'];
            $brand_slug = $brand['slug'];
            $brand_name = $brand['name'];

            $brand_ref_id = get_term_meta($main_brand_id, '_mipl_wc_sync_ref_brand_id', true); 

            if(!empty($brand_ref_id)){
                $preparing_brand_data[] = array('id' => $brand_ref_id, 'name' => $brand_name,'slug'=>$brand_slug);
            }

        }

        return $preparing_brand_data;
        
    }


    function get_parent_brand_ids($brand_data){

        foreach($brand_data as $brand){

            $brand_ref_id = get_term_meta($brand['id'], '_mipl_wc_sync_ref_brand_id', true); 

            if(!empty($brand_ref_id)){ continue; }

            $parent_brands_ids = get_ancestors($brand['id'], 'product_brand', 'taxonomy');
            $parent_brands_ids = array_reverse($parent_brands_ids);        
            if(!empty($parent_brands_ids)){

                foreach($parent_brands_ids as $brand_id){

                    $this->create_brand($brand_id);
                }

                $this->create_brand($brand['id']);
                 
            }else{

                $this->create_brand($brand['id']);
            }

        }

    }


    function create_brand($main_brand_id){    

        $brand_response = mipl_wc_json_get_item("products/brands/".$main_brand_id);

        if (!empty($brand_response) && !empty($brand_response['status']) && $brand_response['status']=='success') { 

            $brand_data = $brand_response['data']; 
            
            if(!empty($brand_data)){

                unset($brand_data['id']);
            
                $brand_slug = $brand_data['slug'];
                $brand_name = $brand_data['name'];

                $preparing_brand_data = [];

                $subsite_brand_slug = array();

                $search = array('slug' =>$brand_slug);

                try {
                    $subsite_brand_slug = $this->fetch_client("subsite")->get('products/brands', $search);
                } catch (\Throwable $e) {
                    $this->error[] = mipl_wc_sync_get_error_message($e);
                }

                if (empty($subsite_brand_slug)) {

                    $brand_created_id='';

                    $parent_ref_id = get_term_meta($brand_data['parent'], '_mipl_wc_sync_ref_brand_id', true); 
                    
                    if(!empty($parent_ref_id)){
                        $brand_data['parent'] = $parent_ref_id;
                    }else{
                        $brand_data['parent'] = 0;
                    }

                    $brand_image = $brand_data['image'] ?? null;
     
                    $image_data = [];

                    if (!empty($brand_image['id']) && isset($brand_image['src']) && !empty($brand_image['src'])) {

                        $featured_ref_id = $this->get_image_ref_id_m2s($brand_image['id']);
                        $update_flag     = $this->get_images_update_flag_m2s($brand_image['id']);

                        if (!empty($featured_ref_id) && !$update_flag) {

                            $time = time();

                            $featured_remote_src = $this->get_image_ref_src_m2s($brand_image['id']);
                            
                            $response = wp_remote_request($featured_remote_src.'?t='.$time, ['method' => 'HEAD', 'timeout' => 2]);

                            if((!is_wp_error($response) && wp_remote_retrieve_response_code($response) == 404)){
                                $image_data = ['src' => $brand_image['src']];
                            }else{
                                $image_data = ['id' => $featured_ref_id];
                            }

                        } else {
                            $image_data = ['src' => $brand_image['src']];
                        }

                    }

                    $brand_data['image'] = $image_data;

                    try {
                        $create_brand_response = $this->fetch_client("subsite")->post('products/brands', $brand_data);
                        if (!empty($create_brand_response)) {
                            $brand_created_id = $create_brand_response->id;
                            update_term_meta($main_brand_id, '_mipl_wc_sync_ref_brand_id', $brand_created_id);

                            $this->save_image_data_m2s($main_brand_id, $create_brand_response);

                        }
                    } catch (\Throwable $e) {
                        $this->error[] = mipl_wc_sync_get_error_message($e);
                    }

                    if (empty($this->error)) {
                        $status = "Success";
                        $message = "Product Brands Sync Completed!";
                    } else {
                        $status = "Failed";
                        $message = "Product Brands Sync Incompleted!";
                    }

                    $csv_array = [
                        'time' => current_time('Y-m-d h:i:s'),
                        'type' => 'Product Brands',
                        'id' => $main_brand_id,
                        'reference-id' => $brand_created_id,
                        'site-from' => 'Mainsite',
                        'site-to' => 'Subsite',
                        'message' => $message,
                        'status' => $status,
                    ];

                    if (!empty($csv_array)) {
                        mipl_wc_sync_save_log($csv_array);
                    }

                } else {

                    if(isset($subsite_brand_slug[0])){
                        
                        $subsite_brand_data = $subsite_brand_slug[0];

                        $sub_ref_id = $subsite_brand_data->id;

                        update_term_meta($main_brand_id, '_mipl_wc_sync_ref_brand_id', $sub_ref_id);

                    }
                    
                }
            }
        }
        
    }


    function update_brand($main_brand_id,$brand_ref_id){
         
        $brand_response = mipl_wc_json_get_item("products/brands/".$main_brand_id);

        if (!empty($brand_response) && !empty($brand_response['status']) && $brand_response['status']=='success') { 

            $brand_data = $brand_response['data']; 
            
            if(!empty($brand_data)){

                unset($brand_data['id']);
                    
                if(!empty($brand_ref_id)){
                    $brand_data['parent'] = $brand_ref_id;
                }else{
                    $brand_data['parent'] = 0;
                }
                
                $brand_image = $brand_data['image'] ?? null;
     
                $image_data = [];

                if (!empty($brand_image['id']) && isset($brand_image['src']) && !empty($brand_image['src'])) {
                    $featured_ref_id = $this->get_image_ref_id_m2s($brand_image['id']);
                    $update_flag     = $this->get_images_update_flag_m2s($brand_image['id']);

                    if (!empty($featured_ref_id) && !$update_flag) {

                        $time = time();

                        $featured_remote_src = $this->get_image_ref_src_m2s($brand_image['id']);
                        
                        $response = wp_remote_request($featured_remote_src.'?t='.$time, ['method' => 'HEAD', 'timeout' => 2]);

                        if((!is_wp_error($response) && wp_remote_retrieve_response_code($response) == 404)){
                            $image_data = ['src' => $brand_image['src']];
                        }else{
                            $image_data = ['id' => $featured_ref_id];
                        }

                    } else {
                        $image_data = ['src' => $brand_image['src']];
                    }

                }

                $brand_data['image'] = $image_data;
                
                try {
                    $updated_brand_response = $this->fetch_client('subsite')->put("products/brands/".$brand_ref_id, $brand_data);
                    if (!empty($updated_brand_response)) {
                        $brand_created_id = $updated_brand_response->id;
                        update_term_meta($main_brand_id, '_mipl_wc_sync_ref_brand_id', $brand_created_id);

                        $this->save_image_data_m2s($main_brand_id, $updated_brand_response);
                    }
                } catch (\Throwable $e) {
                    $this->error[] = mipl_wc_sync_get_error_message($e);
                }

                if (empty($this->error)) {
                    $status = "Success";
                    $message = "Update Product Brands Sync Completed!";
                } else {
                    $status = "Failed";
                    $message = "Update Product Brands Sync Incompleted!";
                }

                $csv_array = [
                    'time' => current_time('Y-m-d h:i:s'),
                    'type' => 'Product Brands',
                    'id' => $main_brand_id,
                    'reference-id' => $brand_ref_id,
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


    // Get all sites categories
    function get_subsite_categories() {
        $all_categories = [];

        try {
            $per_page = 100;
            $page = 1;

            while (true) {
                $response = $this->fetch_client("subsite")->get('products/categories', [
                    'per_page' => $per_page,
                    'page'     => $page,
                    '_fields'  => 'id,slug',
                ]);

                if (empty($response) || !is_array($response)) {
                    break;
                }

                foreach ($response as $category) {
                    if (isset($category->id) && isset($category->slug)) {
                        $all_categories[] = [
                            'id'   => $category->id,
                            'slug' => $category->slug,
                        ];
                    }
                }

                if (count($response) < $per_page) {
                    break;
                }

                $page++;
            }

        } catch (\Throwable $e) {
            $error_message = mipl_wc_sync_get_error_message($e);
            $this->error[] = $error_message;
        }

        return $all_categories;
    }

    //
    function get_subsite_brands() {
        $all_brands = [];

        try {
            $per_page = 100;
            $page = 1;

            while (true) {
                $response = $this->fetch_client("subsite")->get('products/brands', [
                    'per_page' => $per_page,
                    'page'     => $page,
                    '_fields'  => 'id,slug',
                ]);

                if (empty($response) || !is_array($response)) {
                    break;
                }

                foreach ($response as $brand) {
                    if (isset($brand->id) && isset($brand->slug)) {
                        $all_brands[] = [
                            'id'   => $brand->id,
                            'slug' => $brand->slug,
                        ];
                    }
                }

                if (count($response) < $per_page) {
                    break;
                }

                $page++;
            }

        } catch (\Throwable $e) {
            $error_message = mipl_wc_sync_get_error_message($e);
            $this->error[] = $error_message;
        }

        return $all_brands;
    }


    //
    function get_subsite_tags() {
        $all_tags = [];

        try {
            $per_page = 100;
            $page = 1;

            while (true) {
                $response = $this->fetch_client("subsite")->get('products/tags', [
                    'per_page' => $per_page,
                    'page'     => $page,
                    '_fields'  => 'id,slug',
                ]);

                if (empty($response) || !is_array($response)) {
                    break;
                }

                foreach ($response as $tag) {
                    if (isset($tag->id) && isset($tag->slug)) {
                        $all_tags[] = [
                            'id'   => $tag->id,
                            'slug' => $tag->slug,
                        ];
                    }
                }

                if (count($response) < $per_page) {
                    break;
                }

                $page++;
            }

        } catch (\Throwable $e) {
            $error_message = mipl_wc_sync_get_error_message($e);
            $this->error[] = $error_message;
        }

        return $all_tags;
    }

    function get_subsite_shipping_classes() {
        $all_shipping_classes = [];

        try {
            $per_page = 100;
            $page = 1;

            while (true) {
                $response = $this->fetch_client("subsite")->get('products/shipping_classes', [
                    'per_page' => $per_page,
                    'page'     => $page,
                    '_fields'  => 'id,slug',
                ]);

                if (empty($response) || !is_array($response)) {
                    break;
                }

                foreach ($response as $shipping_class) {
                    if (isset($shipping_class->id) && isset($shipping_class->slug)) {
                        $all_shipping_classes[] = [
                            'id'   => $shipping_class->id,
                            'slug' => $shipping_class->slug,
                        ];
                    }
                }

                if (count($response) < $per_page) {
                    break;
                }

                $page++;
            }

        } catch (\Throwable $e) {
            $error_message = mipl_wc_sync_get_error_message($e);
            $this->error[] = $error_message;
        }

        return $all_shipping_classes;
    }


    //
    function mipl_sync_sites_prod_shipping($product_ids) {

        if (!is_array($product_ids)) {
            $product_ids = [$product_ids];
        }

        if (empty($product_ids)) {
            return;
        }

        $all_subsite_terms = $this->get_subsite_shipping_classes();

        $subsite_slugs = [];
        $subsite_ids = [];
        if (is_array($all_subsite_terms)) {
            $subsite_slugs = array_column($all_subsite_terms, 'slug');
            $subsite_ids   = array_column($all_subsite_terms, 'id');
        }

        $mainsite_unique_slugs = [];

        $mainsite_unique_slugs = [];

        foreach ($product_ids as $product_id) {

            $product = wc_get_product($product_id);

            if (!$product) {
                continue;
            }

            $shipping_class_id = $product->get_shipping_class_id();

            if (!empty($shipping_class_id)) {
                $term = get_term_by('id', $shipping_class_id, 'product_shipping_class');
                if ($term && !is_wp_error($term)) {
                    $mainsite_unique_slugs[$term->slug] = $term->term_id;
                }
            }
        }

        if (empty($mainsite_unique_slugs)) {
            return;
        }

        foreach ($mainsite_unique_slugs as $slug => $term_id) {
            $term_exists_index = array_search($slug, $subsite_slugs, true);
            if ($term_exists_index !== false) {
                $site_term_id = $subsite_ids[$term_exists_index] ?? null;

                if (!empty($site_term_id)) {
                    $saved_ref_id = get_term_meta($term_id, '_mipl_wc_sync_ref_shipping_id', true);
                    if (empty($saved_ref_id)) {
                        update_term_meta($term_id, '_mipl_wc_sync_ref_shipping_id', $site_term_id);
                    }
                }
            }
        }

        $different_slugs = array_diff(array_keys($mainsite_unique_slugs), $subsite_slugs);

        if (empty($different_slugs)) {
            return;
        }

        $terms_sync_ids = [];

        foreach ($different_slugs as $slug) {
            $term = get_term_by('slug', $slug, 'product_shipping_class');
            if ($term && !is_wp_error($term)) {
                $shipping_ref_id = get_term_meta($term->term_id, '_mipl_wc_sync_ref_shipping_id', true);
                if (!empty($shipping_ref_id)) {
                    continue; 
                }
                $terms_sync_ids[] = $term->term_id;
            }
        }

        if (empty($terms_sync_ids)) {
            return;
        }

        $term_id_to_slug_map = [];
        $create_batch = [];

        foreach ($terms_sync_ids as $term_id) {
            $term_obj = get_term($term_id, 'product_shipping_class');
            if ($term_obj && !is_wp_error($term_obj)) {
                $name = $term_obj->name;
                $slug = $term_obj->slug;
                $description = $term_obj->description;

                $create_batch[] = [
                    'name'        => $name,
                    'slug'        => $slug,
                    'description' => $description,
                ];

                $term_id_to_slug_map[$slug] = $term_id;
            }
        }

        if (empty($create_batch)) {
            return;
        }

        $chunks = array_chunk($create_batch, 100);

        foreach ($chunks as $chunk) {
            $data = [
                'create' => $chunk,
            ];

            try {
                $response = $this->fetch_client("subsite")->post('products/shipping_classes/batch', $data);

                if (!empty($response) && isset($response->create) && is_array($response->create)) {
                    foreach ($response->create as $created_class) {
                        if (!empty($created_class->slug) && !empty($created_class->id) && isset($term_id_to_slug_map[$created_class->slug])) {
                            $mainsite_term_id = $term_id_to_slug_map[$created_class->slug];

                            update_term_meta($mainsite_term_id, '_mipl_wc_sync_ref_shipping_id', $created_class->id);

                            mipl_wc_sync_save_log([
                                'time'         => current_time('Y-m-d h:i:s'),
                                'type'         => 'Product Shipping Classes',
                                'id'           => $mainsite_term_id,         
                                'reference-id' => $created_class->id,      
                                'site-from'    => 'Mainsite',
                                'site-to'      => 'Subsite',
                                'message'      => 'Shipping class synced successfully!',
                                'status'       => 'Success',
                            ]);
                        } else {
                            mipl_wc_sync_save_log([
                                'time'         => current_time('Y-m-d h:i:s'),
                                'type'         => 'Product Shipping Classes',
                                'id'           => isset($term_id_to_slug_map[$created_class->slug]) ? $term_id_to_slug_map[$created_class->slug] : '',
                                'reference-id' => !empty($created_class->id) ? $created_class->id : '',
                                'site-from'    => 'Mainsite',
                                'site-to'      => 'Subsite',
                                'message'      => 'Shipping class sync failed!',
                                'status'       => 'Failed',
                            ]);
                        }
                    }
                } 

            } catch (\Throwable $e) {
                $error_message = mipl_wc_sync_get_error_message($e);
                $this->error[] = $error_message;

                mipl_wc_sync_save_log([
                    'time'         => current_time('Y-m-d h:i:s'),
                    'type'         => 'Product Shipping Classes',
                    'id'           => '',
                    'reference-id' => '',
                    'site-from'    => 'Mainsite',
                    'site-to'      => 'Subsite',
                    'message'      => 'Shipping class sync failed: ' . $error_message,
                    'status'       => 'Failed',
                ]);
            }
        }

    }


    //
    function mipl_sync_sites_prod_tags($product_ids) {

        if (!is_array($product_ids)) {
            $product_ids = [$product_ids];
        }

        if (empty($product_ids)) {
            return;
        }

        $all_subsite_terms = $this->get_subsite_tags();

        $subsite_slugs = [];
        $subsite_ids = [];
        if (is_array($all_subsite_terms)) {
            $subsite_slugs = array_column($all_subsite_terms, 'slug');
            $subsite_ids   = array_column($all_subsite_terms, 'id');
        }

        $mainsite_unique_slugs = [];

        $terms = wp_get_object_terms($product_ids, 'product_tag');
        if (!empty($terms) && !is_wp_error($terms)) {
            foreach ($terms as $term) {
                if (!empty($term->slug) && !empty($term->term_id)) {
                    $mainsite_unique_slugs[$term->slug] = $term->term_id;
                }
            }
        }

        if (empty($mainsite_unique_slugs)) {
            return;
        }

        foreach ($mainsite_unique_slugs as $slug => $term_id) {
            $term_exists_index = array_search($slug, $subsite_slugs, true);
            if ($term_exists_index !== false) {
                $site_term_id = $subsite_ids[$term_exists_index] ?? null;

                if (!empty($site_term_id)) {
                    $saved_ref_id = get_term_meta($term_id, '_mipl_wc_sync_ref_tag_id', true);
                    if (empty($saved_ref_id)) {
                        update_term_meta($term_id, '_mipl_wc_sync_ref_tag_id', $site_term_id);
                    }
                }
            }
        }

        $different_slugs = array_diff(array_keys($mainsite_unique_slugs), $subsite_slugs);

        if (empty($different_slugs)) {
            return;
        }

        $terms_sync_ids = [];

        foreach ($different_slugs as $slug) {
            $term = get_term_by('slug', $slug, 'product_tag');
            if ($term && !is_wp_error($term)) {
                $tag_ref_id = get_term_meta($term->term_id, '_mipl_wc_sync_ref_tag_id', true);
                if (!empty($tag_ref_id)) {
                    continue; 
                }
                $terms_sync_ids[] = $term->term_id;
            }
        }

        if (empty($terms_sync_ids)) {
            return;
        }

        $term_id_to_slug_map = [];
        $create_batch = [];

        foreach ($terms_sync_ids as $term_id) {
            $term_obj = get_term($term_id, 'product_tag');
            if ($term_obj && !is_wp_error($term_obj)) {
                $tag_name = $term_obj->name;
                $tag_slug = $term_obj->slug;

                $create_batch[] = [
                    'name' => $tag_name,
                    'slug' => $tag_slug,
                ];

                $term_id_to_slug_map[$tag_slug] = $term_id;
            }
        }

        if (empty($create_batch)) {
            return;
        }

        $chunks = array_chunk($create_batch, 100);

        foreach ($chunks as $chunk) {
            $data = [
                'create' => $chunk,
            ];

            try {
                $tag_response = $this->fetch_client("subsite")->post('products/tags/batch', $data);

                if (!empty($tag_response) && isset($tag_response->create) && is_array($tag_response->create)) {
                    foreach ($tag_response->create as $created_tag) {
                        if (!empty($created_tag->slug) && !empty($created_tag->id) && isset($term_id_to_slug_map[$created_tag->slug])) {
                            $mainsite_term_id = $term_id_to_slug_map[$created_tag->slug];

                            update_term_meta($mainsite_term_id, '_mipl_wc_sync_ref_tag_id', $created_tag->id);

                            mipl_wc_sync_save_log([
                                'time'         => current_time('Y-m-d h:i:s'),
                                'type'         => 'Product Tags',
                                'id'           => $mainsite_term_id, 
                                'reference-id' => $created_tag->id,  
                                'site-from'    => 'Mainsite',
                                'site-to'      =>  'Subsite',
                                'message'      => 'Tag synced successfully!',
                                'status'       => 'Success',
                            ]);
                        } 
                    }
                } else {

                    mipl_wc_sync_save_log([
                        'time'         => current_time('Y-m-d h:i:s'),
                        'type'         => 'Product Tags',
                        'id'           => '',
                        'reference-id' => '',
                        'site-from'    => 'Mainsite',
                        'site-to'      =>  'Subsite',
                        'message'      => 'Tag sync failed',
                        'status'       => 'Failed',
                    ]);
                }

            } catch (\Throwable $e) {
                $error_message = mipl_wc_sync_get_error_message($e);
                $this->error[] = $error_message;

                mipl_wc_sync_save_log([
                    'time'         => current_time('Y-m-d h:i:s'),
                    'type'         => 'Product Tags',
                    'id'           => '',
                    'reference-id' => '',
                    'site-from'    => 'Mainsite',
                    'site-to'      => 'Subsite',
                    'message'      => 'Tag sync failed: ' . $error_message,
                    'status'       => 'Failed',
                ]);
            }
        }

    }


    // Create Brands using batch
    function mipl_sync_sites_prod_brands($product_ids){

        if (!is_array($product_ids)) {
            $product_ids = [$product_ids];
        }

        if (empty($product_ids)) {
            return;
        }

        $all_subsite_brands = $this->get_subsite_brands();

        $subsite_slugs = [];
        $subsite_ids = [];
        if (is_array($all_subsite_brands)) {
            $subsite_slugs = array_column($all_subsite_brands, 'slug');
            $subsite_ids   = array_column($all_subsite_brands, 'id');
        }

        $mainsite_unique_slugs = [];

        $terms = wp_get_object_terms($product_ids, 'product_brand');
        if (!empty($terms) && !is_wp_error($terms)) {
            foreach ($terms as $term) {
                if (!empty($term->slug) && !empty($term->term_id)) {
                    $mainsite_unique_slugs[$term->slug] = $term->term_id;
                }
            }
        }

        if (empty($mainsite_unique_slugs)) {
            return;
        }

        foreach ($mainsite_unique_slugs as $slug => $term_id) {
            $term_exists_index = array_search($slug, $subsite_slugs, true);
            if ($term_exists_index !== false) {
                $site_term_id = $subsite_ids[$term_exists_index] ?? null;

                if (!empty($site_term_id)) {
                    $saved_ref_id = get_term_meta($term_id, '_mipl_wc_sync_ref_brand_id', true);
                    if (empty($saved_ref_id)) {
                        update_term_meta($term_id, '_mipl_wc_sync_ref_brand_id', $site_term_id);
                    }
                }
            }
        }

        $different_slugs = array_diff(array_keys($mainsite_unique_slugs), $subsite_slugs);

        if (empty($different_slugs)) {
            return;
        }

        $terms_sync_ids = [];
        $all_parent_ids = [];

        foreach ($different_slugs as $slug) {
            $term = get_term_by('slug', $slug, 'product_brand');
            if ($term && !is_wp_error($term)) {
                $brand_ref_id = get_term_meta($term->term_id, '_mipl_wc_sync_ref_brand_id', true);
                if (!empty($brand_ref_id)) {
                    continue;
                }

                $parent_ids = get_ancestors($term->term_id, 'product_brand', 'taxonomy');
                if (!empty($parent_ids)) {
                    $all_parent_ids = array_merge($all_parent_ids, $parent_ids);
                }

                $terms_sync_ids[] = $term->term_id;
            }
        }

        $merged_ids = array_unique(array_merge($terms_sync_ids, $all_parent_ids));
        sort($merged_ids);

        if (empty($merged_ids)) {
            return;
        }

        $term_id_to_slug_map = [];
        $create_batch = [];

        foreach ($merged_ids as $term_id) {
            $response = $this->preparing_brand_sync_data($term_id);
            if (!empty($response['slug'])) {
                $term_id_to_slug_map[$response['slug']] = $term_id;
                $create_batch[] = $response;
            }
        }

        if (empty($create_batch)) {
            return;
        }

        $chunks = array_chunk($create_batch, 100);

        foreach ($chunks as $chunk) {
            $data = [
                'create' => $chunk,
            ];

            try {
                $brand_response = $this->fetch_client("subsite")->post('products/brands/batch', $data);

                if (!empty($brand_response) && isset($brand_response->create) && is_array($brand_response->create)) {
                    foreach ($brand_response->create as $created_brand) {
                        if (!empty($created_brand->slug) && !empty($created_brand->id) && isset($term_id_to_slug_map[$created_brand->slug])) {
                            $mainsite_term_id = $term_id_to_slug_map[$created_brand->slug];
                            update_term_meta($mainsite_term_id, '_mipl_wc_sync_ref_brand_id', $created_brand->id);

                            $this->save_image_data_m2s($mainsite_term_id, $created_brand);

                            mipl_wc_sync_save_log([
                                'time'         => current_time('Y-m-d h:i:s'),
                                'type'         => 'Product Brands',
                                'id'           => $mainsite_term_id,
                                'reference-id' => $created_brand->id,
                                'site-from'    => 'Mainsite',
                                'site-to'      => 'Subsite',
                                'message'      => 'Brand synced successfully!',
                                'status'       => 'Success',
                            ]);
                        } else {
                            mipl_wc_sync_save_log([
                                'time'         => current_time('Y-m-d h:i:s'),
                                'type'         => 'Product Brands',
                                'id'           => isset($term_id_to_slug_map[$created_brand->slug]) ? $term_id_to_slug_map[$created_brand->slug] : '',
                                'reference-id' => !empty($created_brand->id) ? $created_brand->id : '',
                                'site-from'    => 'Mainsite',
                                'site-to'      => 'Subsite',
                                'message'      => 'Brand sync failed',
                                'status'       => 'Failed',
                            ]);
                        }
                    }
                } else {
                    mipl_wc_sync_save_log([
                        'time'         => current_time('Y-m-d h:i:s'),
                        'type'         => 'Product Brands',
                        'id'           => '',
                        'reference-id' => '',
                        'site-from'    => 'Mainsite',
                        'site-to'      => 'Subsite',
                        'message'      => 'Brand sync failed',
                        'status'       => 'Failed',
                    ]);
                }

            } catch (\Throwable $e) {
                $error_message = mipl_wc_sync_get_error_message($e);
                $this->error[] = $error_message;

                mipl_wc_sync_save_log([
                    'time'         => current_time('Y-m-d h:i:s'),
                    'type'         => 'Product Brands',
                    'id'           => '',
                    'reference-id' => '',
                    'site-from'    => 'Mainsite',
                    'site-to'      => 'Subsite',
                    'message'      => 'Brand sync failed: ' . $error_message,
                    'status'       => 'Failed',
                ]);
            }
        }

        // STEP 2: Update parent relationships after all brands are created
        $update_batch = [];

        foreach ($merged_ids as $term_id) {
            $subsite_term_id = get_term_meta($term_id, '_mipl_wc_sync_ref_brand_id', true);

            if (!empty($subsite_term_id)) {
                $term = get_term($term_id, 'product_brand');

                if ($term && !is_wp_error($term)) {
                    $parent_term_id = $term->parent;

                    if ($parent_term_id == 0) {
                        continue;
                    }

                    $subsite_parent_id = get_term_meta($parent_term_id, '_mipl_wc_sync_ref_brand_id', true);

                    $update_batch[] = [
                        'id'     => $subsite_term_id,
                        'parent' => $subsite_parent_id ? intval($subsite_parent_id) : 0,
                    ];
                }
            }
        }

        if (!empty($update_batch)) {
            $update_chunks = array_chunk($update_batch, 100);

            foreach ($update_chunks as $update_chunk) {
                $update_data = [
                    'update' => $update_chunk,
                ];

                try {
                    $update_response = $this->fetch_client("subsite")->post('products/brands/batch', $update_data);

                    if (!empty($update_response) && isset($update_response->update) && is_array($update_response->update)) {
                        foreach ($update_response->update as $updated_brand) {
                            mipl_wc_sync_save_log([
                                'time'         => current_time('Y-m-d h:i:s'),
                                'type'         => 'Product Brands',
                                'id'           => isset($term_id_to_slug_map[$updated_brand->slug]) ? $term_id_to_slug_map[$updated_brand->slug] : '',
                                'reference-id' => !empty($updated_brand->id) ? $updated_brand->id : '',
                                'site-from'    => 'Mainsite',
                                'site-to'      => 'Subsite',
                                'message'      => 'Brand synced successfully!',
                                'status'       => 'Success',
                            ]);
                        }
                    } else {
                        mipl_wc_sync_save_log([
                            'time'         => current_time('Y-m-d h:i:s'),
                            'type'         => 'Product Brands',
                            'id'           => '',
                            'reference-id' => '',
                            'site-from'    => 'Mainsite',
                            'site-to'      => 'Subsite',
                            'message'      => 'Brand sync failed!',
                            'status'       => 'Failed',
                        ]);
                    }
                } catch (\Throwable $e) {
                    $error_message = mipl_wc_sync_get_error_message($e);
                    $this->error[] = $error_message;

                    mipl_wc_sync_save_log([
                        'time'         => current_time('Y-m-d h:i:s'),
                        'type'         => 'Product Brands',
                        'id'           => '',
                        'reference-id' => '',
                        'site-from'    => 'Mainsite',
                        'site-to'      => 'Subsite',
                        'message'      => 'Brand sync failed: ' . $error_message,
                        'status'       => 'Failed',
                    ]);
                }
            }
        }
    }


    function preparing_brand_sync_data($term_id) {
        $term = get_term($term_id, 'product_brand');
        if (!$term || is_wp_error($term)) {
            return [];
        }

        $data = [
            'name'        => $term->name,
            'slug'        => $term->slug,
            'description' => $term->description,
            'image'       => null,
        ];

        $thumbnail_id = get_term_meta($term_id, 'thumbnail_id', true);
        $image_url = $thumbnail_id ? wp_get_attachment_url( $thumbnail_id ) : '';

        $image_data = [];

        if (!empty($thumbnail_id)) {

            $featured_ref_id = $this->get_image_ref_id_m2s($thumbnail_id);
            $update_flag     = $this->get_images_update_flag_m2s($thumbnail_id);

            if (!empty($featured_ref_id) && !$update_flag) {

                $time = time();

                $featured_remote_src = $this->get_image_ref_src_m2s($thumbnail_id);
                
                $response = wp_remote_request($featured_remote_src.'?t='.$time, ['method' => 'HEAD', 'timeout' => 2]);

                if((!is_wp_error($response) && wp_remote_retrieve_response_code($response) == 404)){
                    $image_data = ['src' => $image_url];
                }else{
                    $image_data = ['id' => $featured_ref_id];
                }

            } else {
                $image_data = ['src' => $image_url];
            }

        }

        $data['image'] = $image_data;

        return $data;
    }


    // Create Attribute using batch
    function mipl_sync_sites_prod_atts($product_ids) {

        if (!is_array($product_ids)) {
            $product_ids = [$product_ids];
        }

        if (empty($product_ids)) {
            return;
        }

        $all_site_attributes = $this->get_all_subsite_attributes();

        $create_data         = [];
        $synced_attr_ids     = []; 

        foreach ($product_ids as $product_id) {

            $product = wc_get_product($product_id);
            if (!$product) {
                continue;
            }

            $attributes = $product->get_attributes();
            $product_attributes_meta = get_post_meta($product_id, '_product_attributes', true);

            foreach ($attributes as $attribute) {

                $att_id = $attribute->get_id();

                if($att_id == 0){
                    continue;
                }
         
                $name = $attribute->is_taxonomy() ? wc_attribute_label($attribute->get_name()) : $attribute->get_name();
                $slug = 'pa_' . sanitize_title($name);

                if (in_array($slug, $all_site_attributes, true)) {

                    $site_attribute_id = array_search( $slug, $all_site_attributes, true );

                    if ( $site_attribute_id ) {

                        $synced_attr_ids[] = [
                            'id'   => $site_attribute_id,
                            'slug' => $slug
                        ];

                        $attr_ref_data = [
                            'id'     => $att_id,
                            'slug'   => $slug,
                            'name'   => $name,
                            'ref_id' => $site_attribute_id
                        ];
                        mipl_wc_sync_update_attr_ref($slug,$attr_ref_data);
                        
                    }

                    continue;
                }

                if ($attribute->is_taxonomy()) {
                    $taxonomy_object = get_taxonomy($attribute->get_name());
                    $type            = $taxonomy_object->attribute_type ?? 'select';
                    $order_by        = $taxonomy_object->attribute_orderby ?? 'menu_order';
                    $has_archives    = $taxonomy_object->attribute_public ?? true;
                } else {
                    $attr_meta    = $product_attributes_meta[$name] ?? [];
                    $type         = $attr_meta['type'] ?? 'select';
                    $order_by     = $attr_meta['order_by'] ?? 'menu_order';
                    $has_archives = !empty($attr_meta['is_visible']);
                }

                $data = [
                    'name'         => $name,
                    'slug'         => $slug,
                    'type'         => $type,
                    'order_by'     => $order_by,
                    'has_archives' => (bool)$has_archives,
                ];

                if (!in_array($data, $create_data, true)) {
                    $create_data[] = $data;
                }
            }
        }

        if (empty($create_data)) {
            if (!empty($synced_attr_ids)) {
                $this->mipl_sync_sites_att_terms($synced_attr_ids);
            }
            return;
        }

        $chunks = array_chunk($create_data, 100);

        foreach ($chunks as $chunk_index => $chunk) {
            $batch_data = ['create' => $chunk];

            try {
                $result = $this->fetch_client("subsite")->post('products/attributes/batch', $batch_data);

                if (!empty($result) && isset($result->create)) {
                    foreach ($result->create as $created_attr) {
                        if (!empty($created_attr->name) && !empty($created_attr->id) && !empty($created_attr->slug)) {
                            $mainsite_attr_id = wc_attribute_taxonomy_id_by_name($created_attr->name);

                            $synced_attr_ids[] = [
                                'id'   => $created_attr->id,
                                'slug' => $created_attr->slug
                            ];

                            $attr_ref_data = [
                                'id'     => $mainsite_attr_id,
                                'slug'   => $created_attr->slug,
                                'name'   => $created_attr->name,
                                'ref_id' => $created_attr->id
                            ];
                            mipl_wc_sync_update_attr_ref($created_attr->slug,$attr_ref_data);

                            mipl_wc_sync_save_log([
                                'time'         => current_time('Y-m-d H:i:s'),
                                'type'         => 'Product Attributes',
                                'id'           => $mainsite_attr_id ?: '',
                                'reference-id' => $created_attr->id,
                                'site-from'    => 'Mainsite',
                                'site-to'      => 'Subsite',
                                'message'      => 'Attribute synced successfully!',
                                'status'       => 'Success',
                            ]);
                        }
                    }
                }

            } catch (\Throwable $e) {
                $error_message = mipl_wc_sync_get_error_message($e);
                $this->error[] = $error_message;

                mipl_wc_sync_save_log([
                    'time'         => current_time('Y-m-d H:i:s'),
                    'type'         => 'Product Attributes',
                    'id'           => '',
                    'reference-id' => '',
                    'site-from'    => 'Mainsite',
                    'site-to'      => 'Subsite',
                    'message'      => 'Attribute sync failed: ' . $error_message,
                    'status'       => 'Failed',
                ]);
            }
        }

        if (!empty($synced_attr_ids)) {
            $this->mipl_sync_sites_att_terms($synced_attr_ids);
        }

    }


     function get_all_attributes_terms( $atts_slugs ) {

        if ( empty( $atts_slugs ) || ! is_array( $atts_slugs ) ) {
            return [];
        }

        $atts_slugs = array_unique($atts_slugs);

        $attributes_list = $this->get_all_subsite_attributes();

        if ( empty( $attributes_list ) || ! is_array( $attributes_list ) ) {
            return [];
        }

        $all_terms = [];

        foreach ( $atts_slugs as $slug_name ) {

            $attribute_id = array_search( $slug_name, $attributes_list, true );

            if ( $attribute_id == false ) {
                continue;
            }

            $all_attribute_terms = [];
            $params = ['_fields'  => 'id,slug','per_page' => 100,'page'=> 1];

            try {
                do {
                    $terms = $this->fetch_client( "subsite" )->get( "products/attributes/{$attribute_id}/terms", $params );

                    if ( ! empty( $terms ) && is_array( $terms ) ) {
                        $all_attribute_terms = array_merge( $all_attribute_terms, $terms );
                    }

                    $params['page']++;
                } while ( is_array( $terms ) && count( $terms ) === 100 );

                $all_terms[ $attribute_id ] = $all_attribute_terms;

            } catch ( \Throwable $e ) {
                $this->error[] = mipl_wc_sync_get_error_message( $e );
            }
        }

        return $all_terms;
    }


    //
    function mipl_sync_sites_att_terms($atts_data) {

        if (empty($atts_data)) {
            return;
        }

        $att_slugs = array_column($atts_data, 'slug');
        $all_site_terms = !empty($att_slugs) ? $this->get_all_attributes_terms( $att_slugs) : [];

        foreach ($atts_data as $attribute) {

            $taxonomy_slug = $attribute['slug'];
            $taxonomy_id   = $attribute['id'];

            $terms = get_terms(['taxonomy'   => $taxonomy_slug,'hide_empty' => false]);

            if (is_wp_error($terms) || empty($terms)) {
                mipl_wc_sync_save_log([
                    'time'          => current_time('Y-m-d H:i:s'),
                    'type'          => 'Product Attributes Terms',
                    'id'            => '',
                    'reference-id'  => '',
                    'site-from'     => 'Mainsite',
                    'site-to'       => "Subsite",
                    'message'       => "No terms found",
                    'status'        => 'Failed',
                ]);
                continue;
            }

            $taxonomy_terms = $all_site_terms[$taxonomy_id] ?? [];
            $create_terms = [];
            $update_terms = [];

    
            foreach ($terms as $term) {
                $term_ref_id = get_term_meta($term->term_id, "_mipl_wc_sync_ref_term_id", true);

                if (!empty($term_ref_id)) {
                    continue;
                }

                $matched_id = '';
                foreach ($taxonomy_terms as $obj) {
                    if (!empty($obj->slug) && $obj->slug === $term->slug) {
                        $matched_id = $obj->id;
                        break;
                    }
                }

                $term_payload = [
                    'name'        => $term->name,
                    'slug'        => $term->slug,
                    'description' => $term->description,
                    'menu_order'  => $term->term_order,
                ];

                if ($term_ref_id || $matched_id) {
                    $term_payload['id'] = $term_ref_id ?: $matched_id;
                    $update_terms[] = $term_payload;
                } else {
                    $create_terms[] = $term_payload;
                }
            }

            foreach (['create' => $create_terms, 'update' => $update_terms] as $action => $terms_batch) {

                if (empty($terms_batch)) {
                    continue;
                }

                foreach (array_chunk($terms_batch, 100) as $batch) {
                    $payload = [$action => $batch];

                    try {
                        $response = $this->fetch_client("subsite")->post("products/attributes/{$taxonomy_id}/terms/batch", $payload);

                        $response_array = json_decode(json_encode($response), true);

                        if (!empty($response_array[$action])) {
                            foreach ($response_array[$action] as $synced_term) {
                                $main_term = get_term_by('slug', $synced_term['slug'], $taxonomy_slug);

                                if ($main_term) {
                                    update_term_meta($main_term->term_id,"_mipl_wc_sync_ref_term_id",$synced_term['id']);
                                }

                                mipl_wc_sync_save_log([
                                    'time'          => current_time('Y-m-d H:i:s'),
                                    'type'          => 'Product Attributes Terms',
                                    'id'            => $synced_term['id'],
                                    'reference-id'  => $main_term->term_id ?? '',
                                    'site-from'     => 'Mainsite',
                                    'site-to'       => 'Subsite',
                                    'message'       => "Attribute term synced successfully.",
                                    'status'        => 'Success',
                                ]);
                            }
                        }
                    } catch (\Throwable $e) {
                        $error_msg = mipl_wc_sync_get_error_message($e);
                        mipl_wc_sync_save_log([
                            'time'          => current_time('Y-m-d H:i:s'),
                            'type'          => 'Product Attributes Terms',
                            'id'            => '',
                            'reference-id'  => '',
                            'site-from'     => 'Mainsite',
                            'site-to'       => 'Subsite',
                            'message'       => "Attributes terms sync incompleted: {$error_msg}",
                            'status'        => 'Failed',
                        ]);
                    }
                }
            }
        }
    }


    // Create Category using batch 
    function mipl_sync_sites_prod_cats($product_ids) {

        if (!is_array($product_ids)) {
            $product_ids = [$product_ids];
        }

        if (empty($product_ids)) {
            return;
        }

        $all_subsite_terms = $this->get_subsite_categories();

        $subsite_slugs = [];
        $subsite_ids = [];
        if (is_array($all_subsite_terms)) {
            $subsite_slugs = array_column($all_subsite_terms, 'slug');
            $subsite_ids   = array_column($all_subsite_terms, 'id');
        }

        $mainsite_unique_slugs = [];

        $terms = wp_get_object_terms($product_ids, 'product_cat');
        if (!empty($terms) && !is_wp_error($terms)) {
            foreach ($terms as $term) {
                if (!empty($term->slug) && !empty($term->term_id)) {
                    $mainsite_unique_slugs[$term->slug] = $term->term_id;
                }
            }
        }

        if (empty($mainsite_unique_slugs)) {
            return;
        }

        foreach ($mainsite_unique_slugs as $slug => $term_id) {
            $term_exists_index = array_search($slug, $subsite_slugs, true);
            if ($term_exists_index !== false) {
                $site_term_id = $subsite_ids[$term_exists_index] ?? null;

                if (!empty($site_term_id)) {
                    $saved_ref_id = get_term_meta($term_id, '_mipl_wc_sync_ref_term_id', true);
                    if (empty($saved_ref_id)) {
                        update_term_meta($term_id, '_mipl_wc_sync_ref_term_id', $site_term_id);
                    }
                }
            }
        }

        $different_slugs = array_diff(array_keys($mainsite_unique_slugs), $subsite_slugs);

        if (empty($different_slugs)) {
            return;
        }

        $terms_sync_ids = [];
        $all_parent_ids = [];

        foreach ($different_slugs as $slug) {
            $term = get_term_by('slug', $slug, 'product_cat');
            if ($term && !is_wp_error($term)) {
                $category_ref_id = get_term_meta($term->term_id, '_mipl_wc_sync_ref_term_id', true);
                if (!empty($category_ref_id)) {
                    continue; 
                }

                $parent_ids = get_ancestors($term->term_id, 'product_cat', 'taxonomy');
                if (!empty($parent_ids)) {
                    $all_parent_ids = array_merge($all_parent_ids, $parent_ids);
                }

                $terms_sync_ids[] = $term->term_id;
            }
        }

        $merged_ids = array_unique(array_merge($terms_sync_ids, $all_parent_ids));
        sort($merged_ids);

        if (empty($merged_ids)) {
            return;
        }

        $term_id_to_slug_map = [];
        $create_batch = [];

        foreach ($merged_ids as $term_id) {
            $response = $this->preparing_cat_sync_data($term_id);

            if (!empty($response['slug'])) {
                $term_id_to_slug_map[$response['slug']] = $term_id;
                $create_batch[] = $response;
            }

        }

        if (empty($create_batch)) {
            return;
        }

        $chunks = array_chunk($create_batch, 100);

        foreach ($chunks as $chunk) {

            $data = [
                'create' => $chunk,
            ];

            try {
                $category_response = $this->fetch_client("subsite")->post('products/categories/batch', $data);

                if (!empty($category_response) && isset($category_response->create) && is_array($category_response->create)) {
                    foreach ($category_response->create as $created_cat) {
                        if (!empty($created_cat->slug) && !empty($created_cat->id) && isset($term_id_to_slug_map[$created_cat->slug])) {
                            $mainsite_term_id = $term_id_to_slug_map[$created_cat->slug];
                            update_term_meta($mainsite_term_id, '_mipl_wc_sync_ref_term_id', $created_cat->id);

                            $this->save_image_data_m2s($mainsite_term_id, $created_cat);

                            mipl_wc_sync_save_log([
                                'time'         => current_time('Y-m-d h:i:s'),
                                'type'         => 'Product Categories',
                                'id'           => $mainsite_term_id,
                                'reference-id' => $created_cat->id,
                                'site-from'    => 'Mainsite',
                                'site-to'      => 'Subsite',
                                'message'      => 'Category synced successfully!',
                                'status'       => 'Success',
                            ]);
                        } else {
                            mipl_wc_sync_save_log([
                                'time'         => current_time('Y-m-d h:i:s'),
                                'type'         => 'Product Categories',
                                'id'           => isset($term_id_to_slug_map[$created_cat->slug]) ? $term_id_to_slug_map[$created_cat->slug] : '',
                                'reference-id' => !empty($created_cat->id) ? $created_cat->id : '',
                                'site-from'    => 'Mainsite',
                                'site-to'      => 'Subsite',
                                'message'      => 'Category sync failed',
                                'status'       => 'Failed',
                            ]);
                        }
                    }
                } else {
                    mipl_wc_sync_save_log([
                        'time'         => current_time('Y-m-d h:i:s'),
                        'type'         => 'Product Categories',
                        'id'           => '',
                        'reference-id' => '',
                        'site-from'    => 'Mainsite',
                        'site-to'      => 'Subsite',
                        'message'      => 'Category sync failed',
                        'status'       => 'Failed',
                    ]);
                }
            } catch (\Throwable $e) {
                $error_message = mipl_wc_sync_get_error_message($e);
                $this->error[] = $error_message;

                mipl_wc_sync_save_log([
                    'time'         => current_time('Y-m-d h:i:s'),
                    'type'         => 'Product Categories',
                    'id'           => '',
                    'reference-id' => '',
                    'site-from'    => 'Mainsite',
                    'site-to'      => 'Subsite',
                    'message'      => 'Category sync failed: ' . $error_message,
                    'status'       => 'Failed',
                ]);
            }
        }

        // STEP 2: Update parent relationships after all categories are created
        $update_batch = [];

        foreach ($merged_ids as $term_id) {
            $subsite_term_id = get_term_meta($term_id, '_mipl_wc_sync_ref_term_id', true);

            if (!empty($subsite_term_id)) {
                $term = get_term($term_id, 'product_cat');

                if ($term && !is_wp_error($term)) {

                    $parent_term_id = $term->parent;

                    if($parent_term_id == 0){
                        continue;
                    }

                    $subsite_parent_id = 0;

                    if ($parent_term_id) {
                        $subsite_parent_id = get_term_meta($parent_term_id, '_mipl_wc_sync_ref_term_id', true);
                    }

                    $update_batch[] = [
                        'id'     => $subsite_term_id,
                        'parent' => $subsite_parent_id ? intval($subsite_parent_id) : 0,
                    ];
                }
            }
        }

        if (!empty($update_batch)) {
            $update_chunks = array_chunk($update_batch, 100);

            foreach ($update_chunks as $update_chunk) {

                $update_data = [
                    'update' => $update_chunk,
                ];

                try {
                    $update_response = $this->fetch_client("subsite")->post('products/categories/batch', $update_data);

                    if (!empty($update_response) && isset($update_response->update) && is_array($update_response->update)) {
                        foreach ($update_response->update as $updated_cat) {
                            mipl_wc_sync_save_log([
                                'time'         => current_time('Y-m-d h:i:s'),
                                'type'         => 'Product Categories',
                                'id'           => isset($term_id_to_slug_map[$updated_cat->slug]) ? $term_id_to_slug_map[$updated_cat->slug] : '',
                                'reference-id' => !empty($updated_cat->id) ? $updated_cat->id : '',
                                'site-from'    => 'Mainsite',
                                'site-to'      => 'Subsite',
                                'message'      => 'Category synced successfully!',
                                'status'       => 'Success',
                            ]);
                        }
                    } else {
                        mipl_wc_sync_save_log([
                            'time'         => current_time('Y-m-d h:i:s'),
                            'type'         => 'Product Categories',
                            'id'           => '',
                            'reference-id' => '',
                            'site-from'    => 'Mainsite',
                            'site-to'      => 'Subsite',
                            'message'      => 'Category synced failed!',
                            'status'       => 'Failed',
                        ]);
                    }
                } catch (\Throwable $e) {
                    $error_message = mipl_wc_sync_get_error_message($e);
                    $this->error[] = $error_message;

                    mipl_wc_sync_save_log([
                        'time'         => current_time('Y-m-d h:i:s'),
                        'type'         => 'Product Categories',
                        'id'           => '',
                        'reference-id' => '',
                        'site-from'    => 'Mainsite',
                        'site-to'      => 'Subsite',
                        'message'      => 'Category synced failed: ' . $error_message,
                        'status'       => 'Failed',
                    ]);
                }
            }
        }
    }


    function preparing_cat_sync_data($term_id) {

        $term = get_term( $term_id, 'product_cat' );

        if ( $term && ! is_wp_error( $term ) ) {
            $thumbnail_id = get_term_meta( $term_id, 'thumbnail_id', true );
            $image_url = $thumbnail_id ? wp_get_attachment_url( $thumbnail_id ) : '';
            $menu_order = get_term_meta( $term_id, 'order', true );

            $image_data = [];

            if (!empty($thumbnail_id)) {

                $featured_ref_id = $this->get_image_ref_id_m2s($thumbnail_id);
                $update_flag     = $this->get_images_update_flag_m2s($thumbnail_id);

                if (!empty($featured_ref_id) && !$update_flag) {

                    $time = time();

                    $featured_remote_src = $this->get_image_ref_src_m2s($thumbnail_id);
                    
                    $response = wp_remote_request($featured_remote_src.'?t='.$time, ['method' => 'HEAD', 'timeout' => 2]);

                    if((!is_wp_error($response) && wp_remote_retrieve_response_code($response) == 404)){
                        $image_data = ['src' => $image_url];
                    }else{
                        $image_data = ['id' => $featured_ref_id];
                    }

                } else {
                    $image_data = ['src' => $image_url];
                }

            }
            
            $parent_id = 0 ;
            if ($term->parent != 0) {
                $parent_id = get_term_meta($term->parent, '_mipl_wc_sync_ref_term_id', true);
            }

            $creating_data = [
                "name"        => $term->name,
                "slug"        => $term->slug,
                "parent"      => $parent_id,
                "description" => $term->description,
                "display"     => 'default', 
                "image"       => $image_data,
                "menu_order"  => (string) $menu_order,
                "count"       => (string) $term->count
            ];

            return $creating_data;

        }

    }


    //sync all products
    function sync_all_products() {

        global $wpdb;

        $sync_status_key = '_mipl_wc_sync_manual_sync_current_status';
        $sync_data_key   = '_mipl_wc_sync_manual_sync_data';

        $sync_data_json  = get_option($sync_data_key, '');
        $json_info       = !empty($sync_data_json) ? json_decode($sync_data_json, true) : [];
        $sync_status     = get_option($sync_status_key, '');

        $selected_product_ids = [];

        if ( isset($_GET['selected_product_ids']) ) {
            $raw_ids = sanitize_text_field($_GET['selected_product_ids']);
            if (!empty($raw_ids)) {
                $selected_product_ids = array_map('intval', array_filter(explode(',', $raw_ids)));
            }
        }

        if (empty($json_info)) {

            if (!empty($selected_product_ids)) {

                $json_info = [
                    'product_ids'   => $selected_product_ids,
                    'page'          => 1,
                    'per_page'      => (int) mipl_wc_sync_get_batch_sizes('product_batch'),
                    'total'         => count($selected_product_ids),
                    'total_synced'  => 0,
                    'status'        => 'inprogress',
                    'sync'          => 'products-main-to-sub',
                ];

                update_option($sync_data_key, wp_json_encode($json_info));
                update_option($sync_status_key, 'inprogress');

            } else {

                $product_ids = wc_get_products([
                    'status' => 'publish',
                    'limit'  => -1,
                    'return' => 'ids',
                ]);

                if (empty($product_ids)) {
                    wp_send_json(['message' => __("No published products found!", "mipl-wc-multisite-sync")]);
                }

                $json_info = [
                    'product_ids'   => $product_ids,
                    'page'          => 1,
                    'per_page'      => (int) mipl_wc_sync_get_batch_sizes('product_batch'),
                    'total'         => count($product_ids),
                    'total_synced'  => 0,
                    'status'        => 'inprogress',
                    'sync'          => 'products-main-to-sub'
                ];

                update_option($sync_data_key, wp_json_encode($json_info));
                update_option($sync_status_key, 'inprogress');
            }
        }

        $current_page   = max(1, (int) ($json_info['page'] ?? 1));
        $per_page       = max(1, (int) ($json_info['per_page'] ?? 10));
        $total_synced   = (int) ($json_info['total_synced'] ?? 0);
        $product_ids    = $json_info['product_ids'] ?? [];

        $total_products = count($product_ids);
        $total_pages    = ceil($total_products / $per_page);

        $offset     = ($current_page - 1) * $per_page;
        $remaining  = $total_products - $offset;
        $batch_ids  = array_slice($product_ids, $offset, min($per_page, $remaining));

        if (empty($json_info['map_filter'])) {

            $sync_settings = mipl_wc_sync_product_sync_setting();

            if (mipl_wc_sync_get_sync_setting("product_sync_create_categories") == '1' && in_array('categories', $sync_settings)) {
                $this->mipl_sync_sites_prod_cats($product_ids);
            }

            if (mipl_wc_sync_get_sync_setting("product_sync_create_attribute") == '1' && in_array('attributes', $sync_settings)) {
                $this->mipl_sync_sites_prod_atts($product_ids);
            }

            if (mipl_wc_sync_get_sync_setting("product_sync_create_brands") == '1' && in_array('brands', $sync_settings)) {
                $this->mipl_sync_sites_prod_brands($product_ids);
            }

            if (in_array('tags', $sync_settings)) {
                $this->mipl_sync_sites_prod_tags($product_ids);
            }

            if (in_array('shipping_class', $sync_settings)) {
                $this->mipl_sync_sites_prod_shipping($product_ids);
            }

            $subsite_product_ref_ids = mipl_wc_sync_get_subsite_product_include_ids($product_ids);
            $response_ids = [];

            if (!empty($subsite_product_ref_ids)) {
                try {
                    $response = $this->fetch_client("subsite")->get('products/', [
                        'include'        => array_values($subsite_product_ref_ids),
                        '_fields'        => 'id,slug',
                        'per_page'       => 100,
                        'include_status' => 'any,future,trash,draft,pending,private,publish'
                    ]);

                    if (!empty($response)) {
                        foreach ($response as $resp_item) {
                            $prod_id = array_search($resp_item->id, $subsite_product_ref_ids, true);
                            if ($prod_id !== false) {
                                $response_ids[$prod_id] = $resp_item->id;
                            }
                        }
                    }
                } catch (\Throwable $e) {
                    $this->error[] = mipl_wc_sync_get_error_message($e);
                }
            }

            $json_info['map_filter']           = true;
            $json_info['product_ref_ids']      = $response_ids;
            $json_info['filtered_product_ids'] = $product_ids;

            update_option($sync_data_key, wp_json_encode($json_info));
        }

        $current_status = get_option($sync_status_key);
        if (in_array($current_status, ['paused', 'aborted'], true)) {

            $json_info['status'] = $current_status;
            update_option($sync_data_key, wp_json_encode($json_info));

            if ($current_status === 'aborted') {
                delete_option($sync_data_key);
                delete_option($sync_status_key);
            }

            wp_send_json(['status' => $current_status]);
        }

        $product_refs = $json_info['product_ref_ids'] ?? [];
        $this->mipl_product_batch_sync($batch_ids, $product_refs);

        $total_synced += count($batch_ids);

        $json_info['page']         = $current_page + 1;
        $json_info['total_synced'] = $total_synced;
        $json_info['status']       = ($total_synced >= $total_products) ? 'completed' : 'inprogress';

        update_option($sync_data_key, wp_json_encode($json_info));
        update_option($sync_status_key, $json_info['status']);

        if ($json_info['status'] === 'completed') {
            $this->sync_cross_up_sells_and_grouped_products();
            sleep(2);
            delete_option($sync_data_key);
            delete_option($sync_status_key);
            wp_send_json(['status' => 'completed']);
        }

        wp_send_json(['status' => 'inprogress']);
    }
    

    //
    function sync_cross_up_sells_and_grouped_products() {

        $option_key  = '_mipl_wc_sync_rel_prods_to_sites';
        $synced_data = get_option($option_key, []);

        if (!is_array($synced_data)) {
            $decoded     = json_decode($synced_data, true);
            $synced_data = is_array($decoded) ? $decoded : [];
        }

        if (empty($synced_data)) {
            return;
        }

        $product_batches = array_chunk($synced_data, 100, true);

        foreach ($product_batches as $batch_data) {

            $updating_array = [];

            foreach ($batch_data as $main_product_id => $pro_data) {

                $site_product_id = $pro_data['ref_id'];
                $upsell_ids      = $pro_data['upsell_ids'] ?? [];
                $cross_sell_ids  = $pro_data['cross_sell_ids'] ?? [];
                $grouped_ids     = $pro_data['grouped_ids'] ?? [];

                $products = [
                    'id'               => $site_product_id,
                    'upsell_ids'       => $this->set_upsells($upsell_ids) ?: [],
                    'cross_sell_ids'   => $this->set_crosssells($cross_sell_ids) ?: [],
                    'grouped_products' => $this->set_grouped_products($grouped_ids) ?: [],
                ];

                $updating_array[] = [
                    'main_id' => $main_product_id,
                    'sub_id'  => $site_product_id,
                    'data'    => $products,
                ];
            }

            $main_lookup = [];
            foreach ($updating_array as $item) {
                $main_lookup[ $item['sub_id'] ] = $item['main_id'];
            }

            $data = [
                'update' => array_column($updating_array, 'data'),
            ];

            if (empty($data['update'])) {
                continue;
            }

            try {
                $result = $this->fetch_client("subsite")->post('products/batch', $data);
            } catch (\Throwable $e) {
                $this->error[] = mipl_wc_sync_get_error_message($e);

                mipl_wc_sync_save_log([
                    'time'         => current_time('Y-m-d H:i:s'),
                    'type'         => 'Product',
                    'id'           => '',
                    'reference-id' => '',
                    'site-from'    => 'Mainsite',
                    'site-to'      => 'Subsite',
                    'message'      => "Cross-sell, upsell, and grouped product synchronization failed! " . mipl_wc_sync_get_error_message($e),
                    'status'       => "Failed",
                ]);

                continue;
            }

            if (!empty($result) && isset($result->update)) {
                foreach ($result->update as $update) {

                    $log_status  = "Success";
                    $log_message = "Cross-sell, upsell, and grouped product synchronization completed successfully.";

                    if (isset($update->error)) {
                        $log_status  = "Failed";
                        $log_message = "Cross-sell, upsell, and grouped product synchronization failed! " . $update->error->message;
                    }

                    $main_product_id = $main_lookup[ $update->id ] ?? '';

                    if ($log_status === "Success" && !empty($main_product_id)) {
                        update_post_meta($main_product_id, '_mipl_wc_sync_product_date_modified_gmt', $update->date_modified_gmt);
                    }

                    mipl_wc_sync_save_log([
                        'time'         => current_time('Y-m-d H:i:s'),
                        'type'         => 'Product',
                        'id'           => $main_product_id,
                        'reference-id' => $update->id,
                        'site-from'    => 'Mainsite',
                        'site-to'      => 'Subsite',
                        'message'      => $log_message,
                        'status'       => $log_status,
                    ]);
                }
            }
        }

        delete_option($option_key);
    }    

    //
    function set_upsells($upsells_data) {

        $sync_settings = mipl_wc_sync_product_sync_setting();

        if (!in_array('upsells', $sync_settings, true)) {
            return [];
        }

        if (empty($upsells_data) || !is_array($upsells_data)) {
            return [];
        }

        $upsell_ids = [];

        foreach ($upsells_data as $upsell_id) {
            $ref_data         = get_post_meta($upsell_id, '_mipl_wc_sync_reference_details', true);
            $ref_var_upsell_id = get_post_meta($upsell_id, '_mipl_wc_sync_variation_ref_id', true);

            $ref_upsell_id = '';

            if (!empty($ref_data)) {
                $decoded_data = json_decode($ref_data, true);
                if (is_array($decoded_data)) {
                    foreach ($decoded_data as $data) {
                        if (!empty($data['id'])) {
                            $ref_upsell_id = $data['id'];
                        }
                    }
                }
            }
            
            if (!empty($ref_upsell_id)) {
                $upsell_ids[] = $ref_upsell_id;
            } elseif (!empty($ref_var_upsell_id)) {
                $upsell_ids[] = $ref_var_upsell_id;
            }
        }

        return $upsell_ids;
    }
    

    //
    function set_crosssells($crosssells_data) {

        $sync_settings = mipl_wc_sync_product_sync_setting();

        if (!in_array('crosssells', $sync_settings)) {
            return [];
        }

        if (empty($crosssells_data) || !is_array($crosssells_data)) {
            return [];
        }

        $cross_sell_ids = [];

        foreach ($crosssells_data as $cross_id) {
            $ref_data         = get_post_meta($cross_id, '_mipl_wc_sync_reference_details', true);
            $ref_var_cross_id = get_post_meta($cross_id, '_mipl_wc_sync_variation_ref_id', true);

            $ref_cross_id = '';

            if (!empty($ref_data)) {
                $decoded_data = json_decode($ref_data, true);
                if (is_array($decoded_data)) {
                    foreach ($decoded_data as $data) {
                        if (!empty($data['id'])) {
                            $ref_cross_id = $data['id'];
                        }
                    }
                }
            }

            if (!empty($ref_cross_id)) {
                $cross_sell_ids[] = $ref_cross_id;
            } elseif (!empty($ref_var_cross_id)) {
                $cross_sell_ids[] = $ref_var_cross_id;
            }
        }

        return $cross_sell_ids;
    }


    //
    function set_grouped_products($grouped_products) {
        
        if (empty($grouped_products) || !is_array($grouped_products)) {
            return [];
        }

        $grouped_product_ids = [];

        foreach ($grouped_products as $grouped_id) {
         
            $ref_data = get_post_meta($grouped_id, '_mipl_wc_sync_reference_details', true);
            $ref_grouped_id = '';

            if (!empty($ref_data)) {
                $decoded_data = json_decode($ref_data, true);
                if (is_array($decoded_data)) {
                    foreach ($decoded_data as $data) {
                        if (!empty($data['id'])) {
                            $ref_grouped_id = $data['id'];
                        }
                    }
                }
            }

            if (!empty($ref_grouped_id)) {
                $grouped_product_ids[] = $ref_grouped_id;
            }
        }

        return $grouped_product_ids;
    }


    // Set Downloads
    function set_downloads($downloads_data){
        $new_downloads = array();
        
        if (!empty($downloads_data)) {
            foreach ($downloads_data as $downloads_value) {
                unset($downloads_value->id);
                $new_downloads[] = $downloads_value;
            }
        }

        return $new_downloads;
    }


    // get category sync ids
    function get_category_sync_ids($category_data) {

        if (empty($category_data)) {
            return array();
        }
        
        $categories = array();
        foreach ($category_data as $category) {
            $category_ref_id = get_term_meta($category['id'], '_mipl_wc_sync_ref_term_id', true);
            if (!empty($category_ref_id)) {
                $categories[] = array('id' => $category_ref_id);
            }
        }

        return $categories;
    }

    
    //
    function get_brands_sync_ids($brands_data){

        if (empty($brands_data)) {
            return array();
        }
         
        $preparing_brand_data = array();

        foreach($brands_data as $brand){
            
            $main_brand_id = $brand['id'];
            $brand_slug = $brand['slug'];
            $brand_name = $brand['name'];

            $brand_ref_id = get_term_meta($main_brand_id, '_mipl_wc_sync_ref_brand_id', true); 

            if(!empty($brand_ref_id)){
                $preparing_brand_data[] = array('id' => $brand_ref_id, 'name' => $brand_name,'slug'=>$brand_slug);
            }

        }

        return $preparing_brand_data;
        
    }


    //
    function get_tags_sync_ids($tags_data) {
        if (empty($tags_data) || !is_array($tags_data)) {
            return [];
        }

        $new_tag_ids = [];

        foreach ($tags_data as $tag_data) {
          
            $tag_id = is_array($tag_data) ? ($tag_data['id'] ?? null) : ($tag_data->id ?? null);

            if (empty($tag_id)) {
                continue; 
            }

            $tag_ref_id = get_term_meta($tag_id, '_mipl_wc_sync_ref_tag_id', true);

            if (!empty($tag_ref_id)) {
                $new_tag_ids[] = ['id' => (int) $tag_ref_id];
            }
        }

        return $new_tag_ids;
    }


    //
    function get_shipping_sync_ids($data) {

        if (empty($data['shipping_class']) || empty($data['shipping_class_id'])) {
            return ['shipping_class_id' => '', 'shipping_class' => ''];
        }

        $shipping_id   = $data['shipping_class_id'];
        $shipping_slug = $data['shipping_class'];

        $shipping_ref_id = get_term_meta($shipping_id, '_mipl_wc_sync_ref_shipping_id', true);

        if (!empty($shipping_ref_id)) {
            return [
                'shipping_class_id' => $shipping_ref_id,
                'shipping_class'    => $shipping_slug
            ];
        }

        return ['shipping_class_id' => '', 'shipping_class' => ''];
    }


    //set attributes
    function get_attributes_sync_data($attributes) {
                       
        $new_attribute_data = [];
        foreach($attributes as $attribute_data){

            $attr_ref_data = mipl_wc_sync_get_attr_ref($attribute_data['slug']);

            if(!empty($attr_ref_data)){
                $attribute_data['id'] = $attr_ref_data['ref_id'];
            }else{
                unset($attribute_data['id']);
            } 

            $new_attribute_data[] = $attribute_data;
        }

        return $new_attribute_data;

    }


    //
    function mipl_product_batch_sync($product_ids, $ref_product_ids = [],$restore_flag = false) {

        if (!is_array($product_ids)) {
            $product_ids = [$product_ids];
        }

        if(empty($product_ids)){
            return;
        }

        $query_args = ['include' => $product_ids,'include_status'=>'any,future,draft,pending,private,publish'];

        add_filter('woocommerce_rest_check_permissions', fn() => true, 99);

        $product_response = mipl_wc_json_get_items("products/", $query_args);

        if (empty($product_response) || (isset($product_response['status']) && $product_response['status'] == 'error')) {
            return;
        }

        $products_data = $product_response['data'] ?? [];

        if (empty($products_data)) {
            return;
        }

        $prepared_create_array = [];
        $prepared_update_array = [];

        $sync_settings = mipl_wc_sync_product_sync_setting();

        foreach ($products_data as $product) {

            if ($product['status'] == 'auto-draft') {
                continue;
            }

            $product['downloads'] = $this->set_downloads($product['downloads']);

            if (!in_array('price', $sync_settings)) {
                unset($product['regular_price'], $product['sale_price']);
            }
            if (!in_array('description', $sync_settings)) {
                unset($product['description']);
            }
            if (!in_array('short_description', $sync_settings)) {
                unset($product['short_description']);
            }
            if (!in_array('stock', $sync_settings)) {
                unset($product['stock_quantity'], $product['manage_stock']);
            }

            if (!in_array('title', $sync_settings)) {
                unset($product['name']);
            }
            if (!in_array('sku', $sync_settings)) {
                unset($product['sku']);
            }

            if (in_array('categories', $sync_settings)) {
                $product['categories'] = $this->get_category_sync_ids($product['categories']);
            } else {
                unset($product['categories']);
            }

            if (in_array('brands', $sync_settings)) {
                $product['brands'] = $this->get_brands_sync_ids($product['brands']);
            } else {
                unset($product['brands']);
            }

            if (in_array('tags', $sync_settings)) {
                $product['tags'] = $this->get_tags_sync_ids($product['tags']);
            } else {
                unset($product['tags']);
            }
            
            if (in_array('shipping_class', $sync_settings)) {
                $shipping_class = $this->get_shipping_sync_ids($product);
                if (!empty($shipping_class)) {
                    $product['shipping_class'] = $shipping_class['shipping_class'];
                    $product['shipping_class_id'] = $shipping_class['shipping_class_id'];
                }
            }else{
                unset($product['shipping_class']);
                unset($product['shipping_class_id']);
            }

            if (in_array('attributes', $sync_settings)) {
                $product['attributes'] = $this->get_attributes_sync_data($product['attributes']);
            } else {
                unset($product['attributes']);
            }

            $product['meta_data'] = $this->sync_meta_data($product['meta_data']);

            if (in_array('images', $sync_settings)) {
                $this->images_array[$product['id']]['product_ref_id'] = '';
                $this->images_array[$product['id']]['images'] = $product['images'];
            }

            unset(
                $product['images'],
                $product['upsell_ids'],
                $product['cross_sell_ids'],
                $product['grouped_products']
            );

            if(isset($product['sku'])){
                $product['sku'] = apply_filters('mipl_wc_sync_apply_sku_m2s',$product['sku']);
            }

            $matched_product_id = '';
            if (isset($ref_product_ids[$product['id']])) {
                $matched_product_id = $ref_product_ids[$product['id']];
            } else {
                
                if(isset($product['sku']) && !empty($product['sku'])){
                    try {
                        
                        $query_args = ['per_page'=>100,'sku' => $product['sku'], '_fields' => 'id','include_status'=>'any,future,trash,draft,pending,private,publish'];

                        $response = $this->fetch_client("subsite")->get('products', $query_args);
                        $matched_product = $response[0] ?? '';
                        $matched_product_id = $matched_product->id ?? '';
                    } catch (\Throwable $e) {
                        $this->error[] = mipl_wc_sync_get_error_message($e);
                    }
                }


                if(empty($matched_product_id) && !empty($product['slug'])){
                    try {
                        $query_args = ['per_page'=>100,'slug' => $product['slug'], '_fields' => 'id','include_status'=>'any,future,trash,draft,pending,private,publish'];
                        $response = $this->fetch_client("subsite")->get('products', $query_args);
                        $matched_product = $response[0] ?? '';
                        $matched_product_id = $matched_product->id ?? '';
                    } catch (\Throwable $e) {
                        $this->error[] = mipl_wc_sync_get_error_message($e);
                    } 
                }
            }

            $product['mainsite_product_id'] = $product['id'];
    
            $reference_details = get_post_meta($product['id'], '_mipl_wc_sync_reference_details', true);
            $reference_data = $reference_details ? json_decode($reference_details, true) : [];

            $skip_product = false;
            if (!empty($reference_data)) {
                $found = false;
                foreach($reference_data as $ref_data){

                    if ($ref_data['status'] == 'synced'  && isset($ref_product_ids[$product['id']])) {
                        $product['id'] = $ref_data['id'];
                        $prepared_update_array[] = $product;
                        $found = true;
                        break;
                    }

                    if ($skip_product) {
                        continue;
                    }
                    
                    if (!$found) {
                        if (empty($matched_product_id)) {
                            $prepared_create_array[] = $product;
                        } else {
                            $product['id'] = $matched_product_id;
                            $prepared_update_array[] = $product;
                        }
                    }

                }
            } else {
                if (empty($matched_product_id)) {
                    $prepared_create_array[] = $product;
                } else {
                    $product['id'] = $matched_product_id;
                    $prepared_update_array[] = $product;
                }
            }
        }

        $data = [
            'create' => $prepared_create_array,
            'update' => $prepared_update_array,
        ];

        $this->set_product_using_batch($data);
    }


    //
    function set_product_using_batch($data = []) {

        if (empty($data['create']) && empty($data['update'])) {
            return;
        }

        $batch_payload = [
            'create' => [],
            'update' => [],
        ];

        $option_key = '_mipl_wc_sync_rel_prods_to_sites';
        $sync_data  = get_option($option_key, []);

        if (!is_array($sync_data)) {
            $decoded   = json_decode($sync_data, true);
            $sync_data = is_array($decoded) ? $decoded : [];
        }

        foreach (['create', 'update'] as $action) {
            if (!empty($data[$action])) {
                foreach ($data[$action] as $product) {
                
                    $mainsite_post_id = $product['mainsite_product_id'] ?? '';

                    if (!empty($product['meta_data'])) {
                        $product['meta_data'] = mipl_wc_sync_remove_meta_key($product['meta_data']);
                    }

                    unset($product['variations']);

                    if ($action == 'create') {
                        unset($product['id']);
                    }

                    $batch_payload[$action][] = $product;
                }
            }
        }

        try {
            $response = $this->fetch_client("subsite")->post('products/batch',$batch_payload);
        } catch (\Throwable $e) {
            $error_message        = mipl_wc_sync_get_error_message($e);
            $this->error[] = $error_message;
            return;
        }

        foreach (['create', 'update'] as $action) {
            if (!empty($response->$action) && is_array($response->$action)) {
                foreach ($response->$action as $index => $result) {

                    if (!empty($result) && isset($result->error)) {
                        $error_obj = $result->error;

                        $this->product_error[] = $error_obj->message;

                        mipl_wc_sync_save_log([
                            'time'        => current_time('Y-m-d h:i:s'),
                            'type'        => 'Product',
                            'id'          => !empty($result->id) ? $result->id : '',
                            'reference-id'=> '',
                            'site-from'   => 'Mainsite',
                            'site-to'     => 'Subsite',
                            'message'     => 'Product sync failed: ' . $error_obj->message,
                            'status'      => 'Failed',
                        ]);

                        continue;
                    }

                    $mainsite_post_id = $data[$action][$index]['mainsite_product_id'] ?? 0;
          
                    if (empty($mainsite_post_id)) {
                        mipl_wc_sync_save_log([
                            'time'        => current_time('Y-m-d h:i:s'),
                            'type'        => 'Product',
                            'id'          => '',
                            'reference-id'=> $result->id,
                            'site-from'   => 'Mainsite',
                            'site-to'     => 'Subsite',
                            'message'     => 'Product sync failed: Product not found on main site.',
                            'status'      => 'Failed',
                        ]);
                        continue;
                    }

                    $reference_details =[];
                    $site_product_id  = $result->id;

                    $reference_details[$site_product_id.'_'.'subsite'] = [
                        'id'              => $site_product_id,
                        'site'            => 'subsite',
                        'status'          => 'synced',
                        'last_synced_time'=> current_time('mysql',true),
                    ];

                    update_post_meta($mainsite_post_id, '_mipl_wc_sync_reference_details', json_encode($reference_details));

                    update_post_meta($mainsite_post_id, '_mipl_wc_sync_product_reference_id',$site_product_id);

                    update_post_meta($mainsite_post_id, '_mipl_wc_sync_product_date_modified_gmt', $result->date_modified_gmt);

                    if (!isset($sync_data[$mainsite_post_id]) || !is_array($sync_data[$mainsite_post_id])) {
                        $sync_data[$mainsite_post_id] = [];
                    }

                    $save_data_flag = false;

                    $sync_settings = mipl_wc_sync_product_sync_setting();

                    if (in_array('upsells', $sync_settings)) {
                        $save_data_flag = true;
                        $pro_upsell_ids = get_post_meta($mainsite_post_id, '_upsell_ids', true);
                        $upsell_ids     = is_array($pro_upsell_ids) ? $pro_upsell_ids : [];

                        $sync_data[$mainsite_post_id]['upsell_ids'] = $upsell_ids;
                    }

                    if (in_array('crosssells', $sync_settings)) {
                        $save_data_flag    = true;
                        $pro_cross_sell_ids = get_post_meta($mainsite_post_id, '_crosssell_ids', true);
                        $cross_sell_ids     = is_array($pro_cross_sell_ids) ? $pro_cross_sell_ids : [];

                        $sync_data[$mainsite_post_id]['cross_sell_ids'] = $cross_sell_ids;
                    }

                    $product_type = get_post_type($mainsite_post_id);
                    if ($product_type == 'product') {
                        $wc_product = wc_get_product($mainsite_post_id);
                        if ($wc_product && $wc_product->is_type('grouped')) {
                            $save_data_flag      = true;
                            $pro_grouped_products = get_post_meta($mainsite_post_id, '_children', true);
                            $grouped_ids          = is_array($pro_grouped_products) ? $pro_grouped_products : [];

                            $sync_data[$mainsite_post_id]['grouped_ids'] = $grouped_ids;
                        }
                    }

                    $sync_data[$mainsite_post_id]['ref_id'] = $site_product_id;

                    if (!$save_data_flag) {
                        unset($sync_data[$mainsite_post_id]);
                    }

                    mipl_wc_sync_save_log([
                        'time'        => current_time('Y-m-d h:i:s'),
                        'type'        => 'Product',
                        'id'          => $mainsite_post_id,
                        'reference-id'=> $site_product_id,
                        'site-from'   => 'Mainsite',
                        'site-to'     => 'Subsite',
                        'message'     => 'Product synced successfully!',
                        'status'      => 'Success',
                    ]);

                    // sync image
                    if (in_array('images', $sync_settings)) {
                        $this->sync_images_m2s($mainsite_post_id,$site_product_id);
                    }

                    if ($result->type == 'variable') {
                        $product = wc_get_product($mainsite_post_id);
                        if ($product && $product->is_type('variable')) {
                            $variation_ids = $product->get_children();
                            $this->set_variations_m2s( $mainsite_post_id, $site_product_id, $variation_ids);
                        }
                    }
                    
                    //Unset Schedular products 
                    $option_keys = [
                        '_mipl_wc_sync_scheduled_product_ids_m2s',
                        '_mipl_wc_sync_scheduled_temp_product_ids_m2s'
                    ];

                    foreach ($option_keys as $meta_key) {
                        $updated_product_json = get_option($meta_key, '');
                 
                        if (empty($updated_product_json)) {
                            continue;
                        }

                        $updated_products = json_decode($updated_product_json, true);

                        if (empty($updated_products) || !is_array($updated_products)) {
                            continue;
                        }
              
                        $index = array_search($mainsite_post_id, $updated_products);

                        if ($index !== false) {
                            unset($updated_products[$index]);
                            update_option($meta_key, json_encode($updated_products));
                        }
                        
                    }

                }
            }
        }


        if (!empty($sync_data)) {
            update_option($option_key, wp_json_encode($sync_data));
        }

    }

    //
    function get_image_ref_id_m2s( $thumb_id='' ) {

        $featured_ref_id = get_post_meta($thumb_id, '_mipl_wc_sync_attachment_ref_id', true);
        return $featured_ref_id;

    }

    function get_image_ref_src_m2s( $thumb_id='' ) {

        $featured_ref_src = get_post_meta($thumb_id, '_mipl_wc_sync_attachment_ref_src', true);
        return $featured_ref_src;

    }

    //
    function get_images_update_flag_m2s( $thumb_id='' ) {

        $update_flag= false;
        $last_modified_time = get_post_field( 'post_modified_gmt', $thumb_id );
        $last_image_time = get_post_meta( $thumb_id, "_mipl_wc_sync_attachment_synced_time", true );
        
        if ( !empty($last_modified_time) && !empty($last_image_time) ) {
            $last_modified_timestamp = strtotime( $last_modified_time );
            $image_modify_timestamp = ! empty( $last_image_time ) ? strtotime( $last_image_time ) : 0;
            if ( $last_modified_timestamp > $image_modify_timestamp ) {
                $update_flag = true;
            }
        }

        return $update_flag;

    }


    //
    function get_default_woo_image() {

        $woocommerce_image_id = get_option('woocommerce_placeholder_image',true);

        $images_array = '';
       
        $placeholder_ref_id = '';
        if(!empty($woocommerce_image_id)){
            $placeholder_image_id = get_post_meta($woocommerce_image_id,'_mipl_wc_sync_attachment_ref_id',true);
            $placeholder_image_src = get_post_meta($woocommerce_image_id,'_mipl_wc_sync_attachment_ref_src',true);

            if(empty($placeholder_image_id)){
                try{
                    $response = $this->fetch_client("subsite")->get('settings/products/woocommerce_placeholder_image');
                    if(!empty($response)){
                        $placeholder_ref_id = $response->value;
                        if(!empty($placeholder_ref_id)){
                            update_post_meta($woocommerce_image_id,'_mipl_wc_sync_attachment_ref_id',$placeholder_ref_id);
                        }
                    }
                } catch (\Throwable $e) {
                    $error_message = mipl_wc_sync_get_error_message($e);
                    $this->error[] = $error_message;
                }
                
            }else{
                $placeholder_ref_id = $placeholder_image_id;
            }
        }

        if(!empty($placeholder_ref_id)){
            $images_array = ['id' => $placeholder_ref_id];
        }else{
            $images_array = ['src' => wc_placeholder_img_src()];
        }

        return $images_array;

    }


    // Sync images
    function sync_images_m2s($product_id,$product_ref_id) {

        if (!$product_ref_id) {
            return;
        }

        $images_array = [];

        $thumb_id = get_post_thumbnail_id($product_id);
        $featured_ref_id = '';
        $update_flag = false;

        if (!empty($thumb_id)) {
            $featured_ref_id = $this->get_image_ref_id_m2s($thumb_id);
            $update_flag = $this->get_images_update_flag_m2s($thumb_id);
        }

        if (!empty($featured_ref_id) && !$update_flag) {
            $images_array[] = ['id' => $featured_ref_id];
        } else {
            $image = wp_get_attachment_image_src($thumb_id, 'full');
            if (!empty($image[0])) {
                $images_array[] = ['src' => $image[0]];
            } else {
                $images_array[] = $this->get_default_woo_image();
            }
        }

        $product = wc_get_product($product_id);
        $gallery_ids = $product ? $product->get_gallery_image_ids() : [];

        foreach ($gallery_ids as $attachment_id) {
            $attachment_ref_id = $this->get_image_ref_id_m2s($attachment_id);
            $update_flag = $this->get_images_update_flag_m2s($attachment_id);

            if (!empty($attachment_ref_id) && !$update_flag) {
                $images_array[] = ['id' => $attachment_ref_id];
            } else {
                $img_url = wp_get_attachment_url($attachment_id);
                if ($img_url) {
                    $images_array[] = ['src' => $img_url];
                }
            }
        }

        $data = ['images' => $images_array];

        try {
        
            $result = $this->fetch_client("subsite")->put("products/{$product_ref_id}", $data);

            if (!empty($result)) {
                
                if (!empty($result->images)) {
                    $all_local_attachments = array_merge([$thumb_id], $gallery_ids);

                    foreach ($result->images as $index => $updated_data) {

                        $local_thumb_id = $all_local_attachments[$index] ?? null;

                        if (!$local_thumb_id || empty($updated_data->id)) {
                            continue;
                        }

                        update_post_meta($local_thumb_id, '_mipl_wc_sync_attachment_ref_id', $updated_data->id);
                        update_post_meta($local_thumb_id, '_mipl_wc_sync_attachment_synced_time', current_time('mysql', true));
                        update_post_meta($local_thumb_id, '_mipl_wc_sync_attachment_ref_src', $updated_data->src); 
                        
                    }

                    mipl_wc_sync_save_log([
                        'time'         => current_time('Y-m-d H:i:s'),
                        'type'         => 'Product',
                        'id'           => $product_id,
                        'reference-id' => $product_ref_id,
                        'site-from'    => 'Mainsite',
                        'site-to'      => 'Subsite',
                        'message'      => "Product images synced successfully!",
                        'status'       => "Success",
                    ]);
                }

            }

        } catch (\Throwable $e) {
            $error_message = mipl_wc_sync_get_error_message($e);

            if (strpos($error_message, 'woocommerce_product_invalid_image_id') !== false) {
                $this->resync_images_m2s($product_id,$product_ref_id);
            }else{

                $this->product_error[$product_id][] = $error_message;
                $this->error[] = $error_message;

                mipl_wc_sync_save_log([
                    'time'         => current_time('Y-m-d H:i:s'),
                    'type'         => 'Product',
                    'id'           => $product_id,
                    'reference-id' => $product_ref_id,
                    'site-from'    => 'Mainsite',
                    'site-to'      => 'Subsite',
                    'message'      => "Product images not successfully synced!",
                    'status'       => "Failed",
                ]);
            }

        }
    }


    //
    function resync_images_m2s($product_id,$product_ref_id) {

        if (!$product_id && !$product_ref_id) {
            return;
        }

        $thumb_id = get_post_thumbnail_id($product_id);
        $featured_ref_id = '';
        $update_flag = false;

        $featured_remote_src = $this->get_image_ref_src_m2s($thumb_id);

        if (!empty($thumb_id)) {
            $featured_ref_id = $this->get_image_ref_id_m2s($thumb_id);
        }

        $images_array = [];
    
        $add_image = null;

        if (empty($thumb_id)) {
            $add_image = $this->get_default_woo_image();
        }elseif($featured_remote_src){

            $time = time();

            $response = wp_remote_request($featured_remote_src.'?t='.$time, ['method' => 'HEAD', 'timeout' => 2]);

            if((!is_wp_error($response) || wp_remote_retrieve_response_code($response) == 404)){
                $img_url = wp_get_attachment_url($thumb_id);
                if ($img_url) {
                    $add_image = ['src' => $img_url];
                }
            }else{
                $add_image = ['id' => $featured_ref_id];
            }

        }else{
            $img_url = wp_get_attachment_url($thumb_id);
            if ($img_url) {
                $add_image = ['src' => $img_url];
            }
        }

        if ($add_image){
            $images_array[] = $add_image;
        } 

        $product = wc_get_product($product_id);
        $gallery_ids = $product ? $product->get_gallery_image_ids() : [];

        foreach ($gallery_ids as $attachment_id) {

            $remote_src = $this->get_image_ref_src_m2s($attachment_id);
            $attachment_ref_id = $this->get_image_ref_id_m2s($attachment_id);
            

            $local_src = wp_get_attachment_url($attachment_id);
            $add_image = null;

            if(!empty($remote_src)){

                $response = wp_remote_request($remote_src, ['method' => 'HEAD', 'timeout' => 2]);

                if((!is_wp_error($response) || wp_remote_retrieve_response_code($response) == 404)){
                    $att_url = wp_get_attachment_url($attachment_id);
                    if($att_url){
                        $add_image = ['src' => $att_url];
                    }
                }else{
                    $add_image = ['id' => $attachment_ref_id];
                }

            }else{
                $att_url = wp_get_attachment_url($attachment_id);
                if($att_url){
                    $add_image = ['src' => $att_url];
                }
            }

            if ($add_image){
                $images_array[] = $add_image;
            } 

        }

        $data = ['images' => $images_array];

        try {
            
            $result = $this->fetch_client("subsite")->put("products/{$product_ref_id}", $data);

            if (!empty($result)) {
                if (!empty($result->images)) {
                    $all_local_attachments = array_merge([$thumb_id], $gallery_ids);

                    foreach ($result->images as $index => $updated_data) {

                        $local_thumb_id = $all_local_attachments[$index] ?? null;

                        if (!$local_thumb_id || empty($updated_data->id)) {
                            continue;
                        }

                        update_post_meta($local_thumb_id, '_mipl_wc_sync_attachment_ref_id', $updated_data->id);
                        update_post_meta($local_thumb_id, '_mipl_wc_sync_attachment_synced_time', current_time('mysql', true));
                        update_post_meta($local_thumb_id, '_mipl_wc_sync_attachment_ref_src', $updated_data->src); 

                    }

                    mipl_wc_sync_save_log([
                        'time'         => current_time('Y-m-d H:i:s'),
                        'type'         => 'Product',
                        'id'           => $product_id,
                        'reference-id' => $product_ref_id,
                        'site-from'    => 'Mainsite',
                        'site-to'      => 'Subsite',
                        'message'      => "Product images synced successfully!",
                        'status'       => "Success",
                    ]);
                }

            }

        } catch (\Throwable $e) {
            $error_message = mipl_wc_sync_get_error_message($e);

            $this->product_error[$product_id][] = $error_message;
            $this->error[] = $error_message;

            mipl_wc_sync_save_log([
                'time'         => current_time('Y-m-d H:i:s'),
                'type'         => 'Product',
                'id'           => $product_id,
                'reference-id' => $product_ref_id,
                'site-from'    => 'Mainsite',
                'site-to'      => 'Subsite',
                'message'      => "Product images not successfully synced!",
                'status'       => "Failed",
            ]);
        }
    
    }


    // Sync images
    function sync_images() {

        if (empty($this->images_array)) return;

        foreach ($this->images_array as $product_id => $images) {

            $product_ref_id = $images['product_ref_id'];
            $saved_image_data = $images['images'] ?? [];

            $saved_media_details = get_post_meta($product_id, '_mipl_wc_sync_reference_media_details', true);
            $saved_media_details = !empty($saved_media_details) ? json_decode($saved_media_details, true) : [];

            $saved_media_ids = array_column($saved_media_details, 'media_id');
            $current_media_ids = array_column($saved_image_data, 'id');

            $media_changed = array_diff($current_media_ids, $saved_media_ids) || array_diff($saved_media_ids, $current_media_ids);

            $last_sync_time = $saved_media_details['post_synchronized_time'] ?? 0;
            $updated_media = array_filter($saved_image_data, function($img) use ($last_sync_time) {
                return isset($img['date_modified']) && strtotime($img['date_modified']) > $last_sync_time;
            });

            if (!empty($media_changed) || !empty($updated_media)) {
                $this->product_media = [];
                foreach ($saved_image_data as $image) {
                    if (!empty($image['id']) && !empty($image['date_modified'])) {
                        $this->product_media[] = [
                            'media_id' => $image['id'],
                            'post_modified_time' => $image['date_modified']
                        ];
                    }
                }

                $images_array = [];
                $image = wp_get_attachment_image_src(get_post_thumbnail_id($product_id), 'full');
                $images_array[] = ['src' => $image[0] ?? home_url('/wp-content/uploads/woocommerce-placeholder.png')];

                $product = new \WC_Product($product_id);
                foreach ($product->get_gallery_image_ids() as $attachment_id) {
                    $img_url = wp_get_attachment_url($attachment_id);
                    if ($img_url) $images_array[] = ['src' => $img_url];
                }

                $data = ['images' => $images_array];

                try {
                    $result = $this->fetch_client("subsite")->put('products/' . $product_ref_id, $data);
                    if ($result && !empty($this->product_media)) {
                        $saving_data = [];
                        foreach (array_values($this->product_media) as $i => $media) {
                            $saving_data[(string)$i] = $media;
                        }
                        $saving_data['post_synchronized_time'] = current_time('timestamp');

                        update_post_meta($product_id, '_mipl_wc_sync_reference_media_details', wp_json_encode($saving_data));
                        update_post_meta($product_id, '_mipl_wc_sync_product_date_modified_gmt', $result->date_modified_gmt);
                    }
                } catch (\Throwable $e) {
                    $this->error[] = mipl_wc_sync_get_error_message($e);
                }
            }
        }
    }


    //set variations
    function set_variations_m2s($main_product_id, $site_product_id, $variations) {

        $sync_settings = mipl_wc_sync_product_sync_setting();

        if(!in_array('variations',$sync_settings)){
            return false;
        }

        $saved_variation = get_post_meta($main_product_id, '_mipl_wc_sync_variations_details', true);

        if (empty($saved_variation)) {
            $varitaions_details = array();
        } else {
            $varitaions_details = json_decode($saved_variation, true);
        }

        $sub_prod_var = array();

        try{
            $sub_prod = $this->fetch_client("subsite")->get("products/$site_product_id");
            if(!empty($sub_prod)){
                $sub_prod_var = $sub_prod->variations;
            }
        } catch (\Throwable $e) {
            $this->error[] = mipl_wc_sync_get_error_message($e);

            $message = mipl_wc_sync_get_error_message($e);
    
            mipl_wc_sync_save_log([
                'time' => current_time('Y-m-d h:i:s'),
                'type' => 'Product Variation',
                'id' => '',
                'reference-id' => '',
                'site-from' => 'Mainsite',
                'site-to' => 'Subsite',
                'message' => $message,
                'status' => 'Failed',
            ]);

            return false;
        }

        $new_main_site_var = [];
        $update_sub_site_var = [];
        foreach ($variations as $variation_id) {
            if( isset($varitaions_details[$site_product_id][$variation_id]) ){
                $var_ref_id = $varitaions_details[$site_product_id][$variation_id];
                if( in_array($var_ref_id,$sub_prod_var) ){
                    $update_sub_site_var[$variation_id] = $var_ref_id;
                }else{
                    $new_main_site_var[$variation_id] = $variation_id;
                }
            }else{
                $new_main_site_var[$variation_id] = $variation_id;
            }
        }
        
        $sub_site_del_var = array_diff($sub_prod_var, $update_sub_site_var);

        $variations_data = array();

        if(!empty($variations)){

            foreach ($variations as $variation_id) {
                
                $variation = mipl_wc_json_get_item("products/$main_product_id/variations/$variation_id", ['product_id'=>$main_product_id,'id'=>$variation_id]);

                if(!empty($variation) && !empty($variation['status']) && $variation['status'] =='error'){
                    continue;
                }
    
                $variation = $variation['data'];
    
                if(empty($variation)) { continue; }

                if (!in_array('sku', $sync_settings)) {
                    unset($variation['sku']);
                }else{
                    $product = wc_get_product($main_product_id);
                    if ($product) {
                        $parent_sku = $product->get_sku();
                    }

                    if($parent_sku == $variation['sku']){
                        unset($variation['sku']);
                    }
                }

                if(isset($variation['sku'])){
                    $variation['sku'] = apply_filters('mipl_wc_sync_apply_sku_m2s',$variation['sku']);
                }
    
                $var_thumbnail = wp_get_attachment_image_src(get_post_thumbnail_id($variation_id), 'full');
    
                unset($variation['id']);
    
                if(!empty($variation) && !in_array('price',$sync_settings)){
                    unset($variation['regular_price']);
                    unset($variation['sale_price']);
                }

                if(!empty($variation) && !in_array('description',$sync_settings)){
                    unset($variation['description']);
                }
        
               $image_data = [];

                if (in_array("images", $sync_settings)) {

                    $thumb_id = get_post_thumbnail_id($variation_id);
                    $featured_ref_id = '';
                    $update_flag = false;

                    if (!empty($thumb_id)) {
                        $featured_ref_id = $this->get_image_ref_id_m2s($thumb_id);
                        $update_flag = $this->get_images_update_flag_m2s($thumb_id);
                    }

                    $image_data = [];
                    if (empty($thumb_id)) {
                        $image_data = [];
                    } elseif (!empty($featured_ref_id) && !$update_flag) {
                        $image_data['id'] = $featured_ref_id;
                    } else {
                        $thumb_src = wp_get_attachment_image_src($thumb_id, 'full');
                        if (!empty($thumb_src[0])) {
                            $image_data['src'] = $thumb_src[0];
                        }
                    }

                }

                $variation['image'] = $image_data;

                if (!in_array("images", $sync_settings)) {
                    unset($variation['image']);
                }

                if ($variation['manage_stock'] == 'parent' && $variation['manage_stock'] !== true || $variation['manage_stock'] === false) {
                    $variation['manage_stock'] = false;
                } else {
                    $variation['manage_stock'] = true;
                }

                if(!empty($variation) && !in_array('stock',$sync_settings)){
                    unset($variation['stock_quantity']);
                    unset($variation['manage_stock']);           
                }

                if(isset($variation['attributes']) && !empty($variation['attributes'])){ 
                    if (in_array('attributes', $sync_settings)) {
                        $variation['attributes'] = $this->get_attributes_sync_data($variation['attributes']);
                    } else {
                        unset($variation['attributes']);
                    }
                }
    
                $variation_meta_data = $variation['meta_data'];
    
                if (!empty($variation_meta_data)) {
                    $updated_meta_key = mipl_wc_sync_remove_meta_key($variation_meta_data);
                    $variation['meta_data'] = $updated_meta_key;
                }

                $variations_data[$variation_id] = $variation;
            }
        }

        $create_batch = [];
        $update_batch = [];
        $delete_batch = [];
        $main_sub_ref = [];

        foreach ($new_main_site_var as $id) {
            $variations_data[$id]['meta_data'][] = [
                'key' => '_mipl_sync_main_id',
                'value' => $id
            ];
            $main_sub_ref[$id] = null;
            $create_batch[] = $variations_data[$id];
        }

        foreach ($update_sub_site_var as $id => $sub_var_id) {
            $variations_data[$id]['product_id'] = $site_product_id;
            $variations_data[$id]['id'] = $sub_var_id;
            $main_sub_ref[$id] = $sub_var_id;
            $update_batch[] = $variations_data[$id];
        }

        foreach ($sub_site_del_var as $id) {
            $delete_batch[] = ['id' => $id];
        }

        $final_batch = [
            'create' => $create_batch,
            'update' => $update_batch,
            'delete' => $delete_batch
        ];

        $max_run = mipl_wc_sync_get_batch_sizes('variation_batch');

        $batches_data = [];
        foreach ($final_batch as $action => $variations) {
            if (!empty($variations)) {
                $chunks = array_chunk($variations, $max_run, true);
                foreach ($chunks as $chunk) {
                    $batches_data[] = [
                        $action => $chunk
                    ];
                }
            }
        }

        $resync_image_var_ids = [];

        foreach ($batches_data as $batch_data) {
            $action = key($batch_data);
            $variations_chunk = $batch_data[$action];

            $payload = [
                'create' => [],
                'update' => [],
                'delete' => []
            ];
            $payload[$action] = $variations_chunk;

            try {
            
                $variation_response = $this->fetch_client("subsite")->post("products/{$site_product_id}/variations/batch",$payload);

                $variation_response = json_decode(json_encode($variation_response), true);

                if (isset($variation_response[$action])) {

                    foreach ($variation_response[$action] as $prod_obj) {

                        $prod_var_main_id = '';

                        foreach ($prod_obj['meta_data'] as $meta_data) {

                            if ($meta_data['key'] == '_mipl_sync_main_id') {
                                $prod_var_main_id = $meta_data['value'];
                                if ($action == 'create') {
                                    $main_sub_ref[$prod_var_main_id] = $prod_obj['id'];
                                    update_post_meta($prod_var_main_id, '_mipl_wc_sync_variation_ref_id', $prod_obj['id']);
                                }
                            }  elseif($meta_data['key'] == '_mipl_sync_sub_id'){
                                $prod_var_main_id = array_search( intval($meta_data['value']), $main_sub_ref);
                            }

                        }

                        $message = "Product variation sync completed!";
                        $status = 'Success';

                        if (isset($prod_obj['error'])) {

                            $error_obj = $prod_obj['error'];

                            $error_message= '';

                            if($error_obj['code'] == "woocommerce_variation_invalid_image_id"){

                                $prod_var_main_id = array_search( intval($prod_obj['id']), $main_sub_ref);

                                if(!empty($prod_var_main_id)){
                                    $resync_image_var_ids[] = $prod_var_main_id;
                                }
                            }else{

                                $error_message= $error_obj['message'];
                                $this->product_error[$main_product_id][] = $error_obj['message'];
    
                                $message = "Product variation sync incompleted! " . $error_message;
                                $status = 'Failed';

                                $prod_var_main_id = array_search( intval($prod_obj['id']), $main_sub_ref);

                            }

                        }else{
                            update_post_meta($main_product_id, '_mipl_wc_sync_product_date_modified_gmt', $prod_obj['date_modified_gmt']);

                            $thumb_id = get_post_thumbnail_id($prod_var_main_id);
                            if(!empty($thumb_id)){
                                $synced_image_id = $prod_obj['image']['id'] ?? '';
                                $synced_image_src = $prod_obj['image']['src'] ?? '';

                                update_post_meta($thumb_id, "_mipl_wc_sync_attachment_ref_id", $synced_image_id);
                                update_post_meta($thumb_id, "_mipl_wc_sync_attachment_synced_time", current_time('mysql', true));
                                update_post_meta($thumb_id, "_mipl_wc_sync_attachment_ref_src", $synced_image_src); 
                            }
                        }

                        mipl_wc_sync_save_log([
                            'time' => current_time('Y-m-d h:i:s'),
                            'type' => 'Product Variation',
                            'id' => $prod_var_main_id,
                            'reference-id' => $prod_obj['id'],
                            'site-from' => 'Mainsite',
                            'site-to' => 'Subsite',
                            'message' => $message,
                            'status' => $status
                        ]);
                    }
                }
            } catch (\Throwable $e) {
  
                $message = mipl_wc_sync_get_error_message($e);

                $this->product_error[$main_product_id][] = $message;

                $this->error[] = $message;

                mipl_wc_sync_save_log([
                    'time' => current_time('Y-m-d h:i:s'),
                    'type' => 'Product Variations',
                    'id' => '',
                    'reference-id' => '',
                    'site-from' => 'Mainsite',
                    'site-to' => 'Subsite',
                    'message' => $message,
                    'status' => 'Failed',
                ]);
            }
        }
        
        if(!empty($resync_image_var_ids)){
            $this->resync_variations_images($main_product_id,$site_product_id,$resync_image_var_ids);
        }

        $varitaions_details[$site_product_id] = $main_sub_ref;
        update_post_meta($main_product_id,'_mipl_wc_sync_variations_details',wp_json_encode($varitaions_details));

    }

    
    //
    function resync_variations_images($product_id,$product_ref_id,$variation_ids) {
   
        $max_run = mipl_wc_sync_get_batch_sizes('variation_batch');
        $variation_chunks = array_chunk($variation_ids, $max_run);

        $variation_meta = get_post_meta($product_id, '_mipl_wc_sync_variations_details', true);
        $variation_map = $variation_meta ? json_decode($variation_meta, true) : [];

        foreach ($variation_chunks as $chunk) {
            $chunk_payload = [];

            foreach ($chunk as $variation_id) {
                $var_ref_id = $variation_map[$product_ref_id][$variation_id] ?? '';
                if (empty($var_ref_id)) {
                    continue;
                }

                $featured_ref_id ='';
                $featured_remote_src='';

                $thumb_id = get_post_thumbnail_id($variation_id);
                if (!empty($thumb_id)) {
                    $featured_ref_id = $this->get_image_ref_id_m2s($thumb_id);
                    $featured_remote_src = $this->get_image_ref_src_m2s($thumb_id);
                }

                $image_data = [];

                if (!empty($featured_remote_src)) {

                    $time = time();

                    $response = wp_remote_request($featured_remote_src.'?t='.$time, ['method' => 'HEAD', 'timeout' => 2]);

                    if (is_wp_error($response) || wp_remote_retrieve_response_code($response) == 404) {
                        $img_url = wp_get_attachment_url($thumb_id);
                        if ($img_url) {
                            $image_data['src'] = $img_url;
                        }
                    } else {
                        $image_data['id'] = $featured_ref_id;
                    }
                } elseif(!empty($thumb_id)) {
                    $img_url = wp_get_attachment_url($thumb_id);
                    if ($img_url) {
                        $image_data['src'] = $img_url;
                    }
                }

                $chunk_payload[] = [
                    'product_id' => $product_ref_id,
                    'id'         => $var_ref_id,
                    'image'      => $image_data,
                    'thumb_id'   => $thumb_id,
                ];
            }

            if (empty($chunk_payload)) {
                continue;
            }

            try {

                $payload = array_map(fn($item) => [
                    'product_id' => $item['product_id'],
                    'id'         => $item['id'],
                    'image'      => $item['image'],
                ], $chunk_payload);

                $response = $this->fetch_client("subsite")->post("products/{$product_ref_id}/variations/batch", ['update' => $payload]);

                $response = json_decode(json_encode($response), true);

                if (!empty($response['update'])) {
                    foreach ($response['update'] as $index => $updated_data) {

                        if (isset($updated_data['error'])) {
                            mipl_wc_sync_save_log([
                                'time'         => current_time('Y-m-d h:i:s'),
                                'type'         => 'Product Variations',
                                'id'           => '',
                                'reference-id' => $product_ref_id,
                                'site-from'    => 'Mainsite',
                                'site-to'      => 'Subsite',
                                'message'      => $updated_data['error']['message'],
                                'status'       => 'Failed',
                            ]);
                        }

                        $synced_image_id  = $updated_data['image']['id'] ?? '';
                        $synced_image_src = $updated_data['image']['src'] ?? '';
                        $local_thumb_id   = $chunk_payload[$index]['thumb_id'] ?? '';

                        if (!empty($synced_image_id) && !empty($local_thumb_id)) {
                            update_post_meta($local_thumb_id, "_mipl_wc_sync_attachment_ref_id", $synced_image_id);
                            update_post_meta($local_thumb_id, "_mipl_wc_sync_attachment_synced_time", current_time('mysql', true));
                            update_post_meta($local_thumb_id, "_mipl_wc_sync_attachment_ref_src", $synced_image_src);
                        }
                    }
                }

            } catch (\Throwable $e) {
                $message = mipl_wc_sync_get_error_message($e);

                $this->error[] = $message;
                $this->product_error[$product_id][] = $message;
                
                mipl_wc_sync_save_log([
                    'time'         => current_time('Y-m-d h:i:s'),
                    'type'         => 'Product Variations',
                    'id'           => '',
                    'reference-id' => $product_ref_id,
                    'site-from'    => 'Mainsite',
                    'site-to'      => 'Subsite',
                    'message'      => $message,
                    'status'       => 'Failed',
                ]);
            }
        }

    }

    
    //
    function get_site_product_data($product_ids){

        $products = array();

        try {
            $products = $this->fetch_client("subsite")->get('products/', ['include' => $product_ids, 'per_page' => 100]);
        } catch (\Throwable $e) {
            $products = array();
            $this->error[] = mipl_wc_sync_get_error_message($e);
        }

        return $products;

    }


    // Sync particular site all product to mainsite
    function sync_subsite_all_products($sync_option){

        $sync_status_key = '_mipl_wc_sync_manual_sync_current_status';
        $sync_data_key   = '_mipl_wc_sync_manual_sync_data';

        $sync_data_json = get_option($sync_data_key, '');
        $json_info      = (!empty($sync_data_json)) ? json_decode($sync_data_json, true) : [];
        $sync_status    = get_option($sync_status_key, '');

        $selected_product_ids = [];

        if ( isset($_GET['selected_product_ids']) ) {
            $raw_ids = sanitize_text_field($_GET['selected_product_ids']);
            if (!empty($raw_ids)) {
                $selected_product_ids = array_map('intval', array_filter(explode(',', $raw_ids)));
            }
        }

        if (empty($json_info)) {

            if (!empty($selected_product_ids)) {

                $json_info = [
                    'product_ids'  => $selected_product_ids,
                    'page'         => 1,
                    'per_page'     => (int) mipl_wc_sync_get_batch_sizes('product_batch'),
                    'total'        => count($selected_product_ids),
                    'total_synced' => 0,
                    'status'       => 'inprogress',
                    'sync'         => 'products-sub-to-main'
                ];

                update_option($sync_data_key, wp_json_encode($json_info));
                update_option($sync_status_key, 'inprogress');

            } else {

                $all_product_ids = [];
                $page = 1;
                $per_page = 100;

                do {
                    try {
                        $resp = $this->fetch_client("subsite")->get('products', [
                            'page'           => $page,
                            'per_page'       => $per_page,
                            '_fields'        => 'id',
                            'include_status' => "any,future,draft,pending,private,publish"
                        ]);

                        $product_ids = array_map(fn($p) => intval($p->id), $resp);

                        if (!empty($product_ids)) {
                            $all_product_ids = array_merge($all_product_ids, $product_ids);
                        }

                        $current_count = count($product_ids);
                        $page++;

                    } catch (\Throwable $e) {
                        $this->error[] = mipl_wc_sync_get_error_message($e);
                        break;
                    }

                } while ($current_count == $per_page);

                if (empty($all_product_ids)) {
                    delete_option($sync_data_key);
                    delete_option($sync_status_key);
                    wp_send_json(['status' => 'failed', 'message' => __("No product records found!", "mipl-wc-multisite-sync")]);
                }

                $json_info = [
                    'product_ids'  => $all_product_ids,
                    'page'         => 1,
                    'per_page'     => (int) mipl_wc_sync_get_batch_sizes('product_batch'),
                    'total'        => count($all_product_ids),
                    'total_synced' => 0,
                    'status'       => 'inprogress',
                    'sync'         => 'products-sub-to-main'
                ];

                update_option($sync_data_key, wp_json_encode($json_info));
                update_option($sync_status_key, 'inprogress');
            }
        }

        if (in_array($sync_status, ['paused', 'aborted'])) {
            wp_send_json(['status' => $sync_status]);
        }

        $current_page  = max(1, (int) ($json_info['page'] ?? 1));
        $per_page      = max(1, (int) ($json_info['per_page'] ?? 10));
        $total_synced  = (int) ($json_info['total_synced'] ?? 0);
        $product_ids   = $json_info['product_ids'] ?? [];

        $total_products = count($product_ids);
        $offset         = ($current_page - 1) * $per_page;

        if ($offset >= $total_products) {
            delete_option($sync_data_key);
            delete_option($sync_status_key);
            wp_send_json(['status' => 'completed']);
        }

        $batch_ids = array_slice($product_ids, $offset, $per_page);

        $products = $this->get_site_product_data($batch_ids);
        $this->sync_product_subsite_to_mainsite_new($products);

        $total_synced += count($batch_ids);

        $json_info['page']         = $current_page + 1;
        $json_info['total_synced'] = $total_synced;
        $json_info['status']       = ($total_synced >= $total_products) ? 'completed' : 'inprogress';

        update_option($sync_data_key, wp_json_encode($json_info));
        update_option($sync_status_key, $json_info['status']);

        if ($json_info['status'] == 'completed') {
            sleep(5);
            delete_option($sync_data_key);
            delete_option($sync_status_key);
            wp_send_json(['status' => 'completed']);
        }

        wp_send_json(['status' => 'inprogress']);
    }


    //
    function get_upsell_products_ids($upsell_ids) {

        $upsell_ref_ids = [];
        $sync_settings = mipl_wc_sync_product_sync_setting();

        if (in_array('upsells', $sync_settings)) {

            if (!empty($upsell_ids)) {
                foreach ($upsell_ids as $upsell_pro_id) {

                    $meta_key = '_mipl_wc_sync_product_reference_id';
                    $meta_value = $upsell_pro_id;
                    $mapped_product_id = mipl_wc_sync_get_post_meta($meta_key, $meta_value);

                    if (!empty($mapped_product_id)) {
                        $upsell_ref_ids[] = $mapped_product_id;
                    } else {
                        $meta_key = '_mipl_wc_sync_variation_ref_id';
                        $meta_value = $upsell_pro_id;
                        $variation_mapped_id = mipl_wc_sync_get_post_meta($meta_key, $meta_value);
                        $upsell_ref_ids[] = $variation_mapped_id;
                    }
                }
            }

        } else {
            $upsell_ref_ids = false;
        }

        return $upsell_ref_ids;
    }


    //
    function get_crosssells_products_ids($crosssells_ids) {

        $crosssell_ref_ids = [];
        $sync_settings = mipl_wc_sync_product_sync_setting();

        if (in_array('crosssells', $sync_settings)) {

            if (!empty($crosssells_ids)) {
                foreach ($crosssells_ids as $cross_sell_pro_id) {

                    $meta_key = '_mipl_wc_sync_product_reference_id';
                    $meta_value = $cross_sell_pro_id;
                    $mapped_product_id = mipl_wc_sync_get_post_meta($meta_key, $meta_value);

                    if (!empty($mapped_product_id)) {
                        $crosssell_ref_ids[] = $mapped_product_id;
                    } else {
                        $meta_key = '_mipl_wc_sync_variation_ref_id';
                        $meta_value = $cross_sell_pro_id;
                        $variation_mapped_id = mipl_wc_sync_get_post_meta($meta_key, $meta_value);
                        $crosssell_ref_ids[] = $variation_mapped_id;
                    }
                }
            }

        } else {
            $crosssell_ref_ids = false;
        }

        return $crosssell_ref_ids;
    }

    //
    function get_grouped_products_ids($grouped_products_ids) {

        $grouped_ref_ids = [];

        if (!empty($grouped_products_ids)) {

            foreach ($grouped_products_ids as $grouped_pro_id) {

                $meta_key   = '_mipl_wc_sync_product_reference_id';
                $meta_value = $grouped_pro_id;

                $mapped_product_id = mipl_wc_sync_get_post_meta($meta_key, $meta_value);

                $grouped_ref_ids[] = $mapped_product_id;
            }
        }

        return $grouped_ref_ids;
    }

    
    //
    function sync_related_products_from_sites() {

        $option_key = '_mipl_wc_sync_rel_prods_from_sites';
        $synced_data = get_option($option_key, []);

        if (!is_array($synced_data)) {
            $decoded = json_decode($synced_data, true);
            $synced_data = is_array($decoded) ? $decoded : [];
        }

        if (empty($synced_data)) {
            return;
        }

        $batch_size = mipl_wc_sync_get_batch_sizes('product_batch');

        $product_batches = array_chunk($synced_data, $batch_size, true);
        
        foreach ($product_batches as $batch_data) {
            $updating_array = [];
            
            foreach ($batch_data as $main_product_id => $pro_data) {
                
                $subsite_product_id = $pro_data['ref_id'];

                $product_update = [
                    'id' => $main_product_id, 
                ];

                $upsell_ids = $this->get_upsell_products_ids($pro_data['upsell_ids']);
                if (is_array($upsell_ids)) {
                    $product_update['upsell_ids'] = $upsell_ids;
                }

                $cross_sell_ids = $this->get_crosssells_products_ids($pro_data['cross_sell_ids']);
                if (is_array($cross_sell_ids)) {
                    $product_update['cross_sell_ids'] = $cross_sell_ids;
                }

                $grouped_products = $this->get_grouped_products_ids($sub_site_id, $pro_data['grouped_ids']);
                if (is_array($grouped_products)) {
                    $product_update['grouped_products'] = $grouped_products;
                }

                $updating_array[] = [
                    'main_id' => $main_product_id,          
                    'sub_id'  => $subsite_product_id,      
                    'data'    => $product_update,          
                ];
                
            }

            if (!empty($updating_array)) {
                $data = ['update' => array_column($updating_array, 'data')];

                add_filter('woocommerce_rest_check_permissions', function ($permission, $context, $object_id, $post_type) {
                    return true;
                }, 99, 4);

                try {
                    $result = mipl_wc_json_batch_items('products/batch', $data);
                } catch (\Throwable $e) {
                    $this->error[] = mipl_wc_sync_get_error_message($e);
                }

                $new_errors = [];
                if (!empty($this->error)) {
                    foreach ($this->error as $error) {
                        $new_errors[] = mipl_wc_sync_get_error_message($error);
                    }
                    $new_errors = array_unique($new_errors);
                }

                foreach ($updating_array as $product) {
                    $log_status = empty($new_errors) ? "Success" : "Failed";
                    $log_message = $log_status === "Success"
                        ? "Cross-sell, upsell, and grouped product synchronization completed successfully."
                        : "Cross-sell, upsell, and grouped product synchronization failed. Errors: " . implode(", ", $new_errors);


                    mipl_wc_sync_save_log([
                        'time'         => current_time('Y-m-d H:i:s'),
                        'type'         => 'Product',
                        'id'           => '',  
                        'reference-id' => '',
                        'site-from'    => 'Subsite',
                        'site-to'      => 'Mainsite',
                        'message'      => $log_message,
                        'status'       => $log_status,
                    ]);
                }
            }
        }

        delete_option($option_key);

        remove_filter('woocommerce_rest_check_permissions', '__return_true', 99);
    }


    // 
    function get_parent_cat_ids($cat_ids) {

        $this->parent_category_ids = [];
        $added_ids = []; 

        $include_ids = array_keys($cat_ids);

        try {
            $categories_response = $this->fetch_client("subsite")->get('products/categories', [
                'include'    => implode(',', $include_ids),
                'per_page'   => count($include_ids),
                'hide_empty' => false,
                'fields'     => 'id,parent,slug'
            ]);
        } catch (\Throwable $e) {
            $this->error[] = mipl_wc_sync_get_error_message($e);
        }

        $category_map = [];
        foreach ($categories_response as $category) {
            $category_map[$category->id] = [
                'parent' => $category->parent,
                'slug'   => $category->slug
            ];
        }

        foreach ($cat_ids as $cat_id => $cat_slug) {
            $current_id = $cat_id;

            while ($current_id != 0 && isset($category_map[$current_id])) {

                if (!in_array($current_id, $added_ids)) {
                    $this->parent_category_ids[] = [
                        'id'   => $current_id,
                        'slug' => $category_map[$current_id]['slug']
                    ];
                    $added_ids[] = $current_id;
                }

                $parent_id = $category_map[$current_id]['parent'];

                if ($parent_id != 0 && !isset($category_map[$parent_id])) {
                    try {
                        $parent_response = $this->fetch_client("subsite")->get('products/categories/' . $parent_id);
                        $category_map[$parent_id] = [
                            'parent' => $parent_response->parent,
                            'slug'   => $parent_response->slug
                        ];
                    } catch (\Throwable $e) {
                        $this->error[] = mipl_wc_sync_get_error_message($e);
                        break;
                    }
                }

                $current_id = $parent_id;
            }
        }
        
        return $this->parent_category_ids;
    }


    //
    function mipl_sync_prod_cats_from_sites($cat_ids) {

        $all_updated_cat_ids = $this->get_parent_cat_ids($cat_ids);
        $ids = array_column($all_updated_cat_ids, 'id');
        $chunks = array_chunk($ids, 100);

        foreach ($chunks as $chunk) {
            try {
                $categories_response = $this->fetch_client("subsite")->get('products/categories', [
                    'include'    => implode(',', $chunk),
                    'per_page'   => count($chunk),
                    'hide_empty' => false,
                ]);
            } catch (\Throwable $e) {
                $this->error[] = mipl_wc_sync_get_error_message($e);
                continue;
            }

            $batch = ['create' => [], 'update' => []];
            $slug_to_sub_id_map = [];
            $site_image_map =[];

            foreach ($categories_response as $response) {
                $response = json_decode(wp_json_encode($response), true);

                $sub_cat_id = $response['id'];
                $slug = $response['slug'];
                $term = get_term_by('slug', $slug, 'product_cat');

                $parent = 0;
                if (!empty($response['parent'])) {
                    $ref_parent = mipl_wc_sync_fetch_term_meta_by_id('_mipl_wc_sync_ref_term_id', $response['parent']);
                    $parent = $ref_parent ?: 0;
                }

                $data = [
                    'name'        => $response['name'],
                    'slug'        => $slug,
                    'description' => $response['description'] ?? '',
                    'parent'      => $parent
                ];

                $images_array =array();

                $subsite_image_id ='';
                $subsite_image_src ='';

                if(!empty($response['image']) && isset($response['image']['src'])){

                    $subsite_image_id   = $response['image']['id'] ?? 0;
                    $subsite_image_src  = $response['image']['src'] ?? '';
                    $last_modify_time   = $response['image']['date_modified_gmt'] ?? '';
    
                    $featured_ref_id = $this->get_image_ref_id_s2m($subsite_image_id);
                    $update_flag     = $this->get_images_update_flag_s2m($subsite_image_id, $last_modify_time);
    
                    $is_valid_attachment = (!empty($featured_ref_id) && ($attachment = get_post($featured_ref_id)) && $attachment->post_type === 'attachment');
    
                    if ($is_valid_attachment && !$update_flag) {
                        $images_array = ['id' => $featured_ref_id];
                    } else {
                        $images_array = ['src' => $subsite_image_src];
                    }

                }
                
                $data['image'] = $images_array;

                if ($term && !is_wp_error($term)) {
                    $data['id'] = $term->term_id;
                    $batch['update'][] = $data;
                } else {
                    $batch['create'][] = $data;
                }

                $slug_to_sub_id_map[$slug] = $sub_cat_id;
                $site_image_map[$sub_cat_id] = ['image_id'=>$subsite_image_id,'src'=>$subsite_image_src];
            }

            if (empty($batch['create']) && empty($batch['update'])) {
                continue;
            }

            add_filter('woocommerce_rest_check_permissions', fn() => true, 99);

            try {
                $batch_response = mipl_wc_json_batch_items('products/categories/batch', $batch);
                $batch_response = json_decode(json_encode($batch_response), true);
            } catch (\Throwable $e) {
                $this->error[] = mipl_wc_sync_get_error_message($e);
                mipl_wc_sync_save_log([
                    'time'         => current_time('Y-m-d H:i:s'),
                    'type'         => 'Product Categories',
                    'message'      => "Product category batch sync failed: " . mipl_wc_sync_get_error_message($e),
                    'site-from'    => "Substore",
                    'site-to'      => 'Mainsite',
                    'status'       => 'Failed'
                ]);
                continue;
            }

            foreach (['create', 'update'] as $type) {
                foreach ($batch_response['data'][$type] ?? [] as $cat) {
                    $slug = $cat['slug'];
                    $sub_cat_id = $slug_to_sub_id_map[$slug] ?? 0;
                    $term = get_term_by('slug', $slug, 'product_cat');

                    if ($term && !is_wp_error($term)) {

                        if(!empty($site_image_map) && isset($site_image_map[$sub_cat_id])){
                            
                            $sub_image        = $site_image_map[$sub_cat_id] ?? [];
                            $site_image_id    = $sub_image['image_id']  ?? 0;
                            $site_image_src   = $sub_image['src'] ?? '';

                            $image_data   = $cat['image'] ?? [];
                            $thumbnail_id = !empty($image_data['id']) ? $image_data['id'] : 0;
                            if (!empty($thumbnail_id)) {
                                update_post_meta($thumbnail_id, '_mipl_wc_sync_attachment_ref_id', $site_image_id);
                                update_post_meta($thumbnail_id, '_mipl_wc_sync_attachment_ref_src', $site_image_src);
                                update_post_meta($thumbnail_id, '_mipl_wc_sync_attachment_synced_time', current_time('mysql', true));
                            }

                        }

                        update_term_meta($term->term_id,'_mipl_wc_sync_ref_term_id', $sub_cat_id);
                        mipl_wc_sync_save_log([
                            'time'         => current_time('Y-m-d H:i:s'),
                            'type'         => 'Product Categories',
                            'id'           => $term->term_id,
                            'reference-id' => $sub_cat_id,
                            'site-from'    => 'Subsite',
                            'site-to'      => 'Mainsite',
                            'message'      => "Product category {$type}d! Name: {$cat['name']}",
                            'status'       => 'Success'
                        ]);
                    }
                }
            }


            foreach ($slug_to_sub_id_map as $slug => $sub_cat_id) {

                $term = get_term_by('slug', $slug, 'product_cat');
                if (!$term || is_wp_error($term)) continue;

                $cat_data = current(array_filter($categories_response, fn($c) => $c->slug == $slug));
                $cat_data = json_decode(wp_json_encode($cat_data), true);
                $sub_parent_id = $cat_data['parent'] ?? 0;

                if ($sub_parent_id) {
                    $main_parent_id = mipl_wc_sync_fetch_term_meta_by_id('_mipl_wc_sync_ref_term_id', $sub_parent_id);
                    if ($main_parent_id) {
                        wp_update_term($term->term_id, 'product_cat', ['parent' => $main_parent_id]);
                        mipl_wc_sync_save_log([
                            'time'         => current_time('Y-m-d H:i:s'),
                            'type'         => 'Product Categories',
                            'id'           => $term->term_id,
                            'reference-id' => $sub_cat_id,
                            'site-from'    => 'Subsite',
                            'site-to'      => 'Mainsite',
                            'message'      => "Parent category assigned",
                            'status'       => 'Success'
                        ]);
                    }
                }
            }

            remove_filter('woocommerce_rest_check_permissions', '__return_true', 99);
        }
    }


    //
    function mipl_sync_prod_atts_from_sites($attributes) {

        if (empty($attributes)) {
            return;
        }

        $creating_array     = [];
        $synced_attributes  = [];

        foreach ($attributes as $att_data) {
            if (empty($att_data)) {
                continue;
            }

            foreach ($att_data as $data) {
                if ($data->id == 0) {
                    continue;
                }

                // Always prefix pa_
                $taxonomy = (strpos($data->slug, 'pa_') === 0) ? $data->slug : 'pa_' . sanitize_title($data->slug);

                if (taxonomy_exists($taxonomy)) {
                    $main_site_id = '';
                    $all_attributes = wc_get_attribute_taxonomies();
                    if (!empty($all_attributes)) {
                        foreach ($all_attributes as $attribute) {
                            if ('pa_' . $attribute->attribute_name === $taxonomy) {
                                $main_site_id = $attribute->attribute_id;
                                break;
                            }
                        }
                    }

                    if ($main_site_id) {
                        $synced_attributes[] = [
                            'slug'                  => $taxonomy,
                            'mainsite_attribute_id' => $main_site_id,
                            'subsite_attribute_id'  => $data->id,
                        ];
                    }
                    continue;
                }

                $creating_array[] = [
                    'name'                  => $data->name,
                    'slug'                  => $taxonomy,
                    'type'                  => 'select',
                    'order_by'              => 'menu_order',
                    'has_archives'          => true,
                    'subsite_attribute_id'  => $data->id,
                ];
            }
        }

        if (empty($creating_array)) {
            if (!empty($synced_attributes)) {
                $this->mipl_sync_sites_prod_att_terms_from_sites($synced_attributes);
            }
            return;
        }

        add_filter('woocommerce_rest_check_permissions', '__return_true', 99, 4);

        $batches = array_chunk($creating_array, 100);
        foreach ($batches as $batch) {

            $slug_map = [];
            foreach ($batch as $item) {
                $slug_map[$item['slug']] = $item['subsite_attribute_id'];
            }

            $api_batch = array_map(function ($item) {
                unset($item['subsite_attribute_id']);
                return $item;
            }, $batch);

            $batch_data = ['create' => $api_batch];

            $attribute_result = mipl_wc_json_batch_items('products/attributes/batch', $batch_data);

            if (!empty($attribute_result) && isset($attribute_result['status']) && $attribute_result['status'] == 'success' && isset($attribute_result['data']['create']) && is_array($attribute_result['data']['create'])) {

                foreach ($attribute_result['data']['create'] as $created_attr) {

                    $attr_id   = $created_attr['id'] ?? '';
                    $attr_slug = $created_attr['slug'] ?? '';
                    $subsite_attr_id = $slug_map[$attr_slug] ?? ''; 

                    $attr_ref_data = [
                        'id'     => $created_attr['id'],
                        'slug'   => $created_attr['slug'],
                        'name'   => $created_attr['name'],
                        'ref_id' => $subsite_attr_id
                    ];
                    mipl_wc_sync_update_attr_ref($attr_slug, $attr_ref_data);

                    $taxonomy_reg = (strpos($attr_slug, 'pa_') === 0) ? $attr_slug : 'pa_' . $attr_slug;

                    // Register taxonomy
                    register_taxonomy(
                        $taxonomy_reg,
                        ['product'],
                        [
                            'hierarchical'          => true,
                            'show_ui'               => false,
                            'query_var'             => true,
                            'rewrite'               => false,
                            'public'                => false,
                            'show_in_nav_menus'     => false,
                            'show_admin_column'     => false,
                            'meta_box_cb'           => false,
                            'show_in_quick_edit'    => false,
                            'show_in_rest'          => false,
                        ]
                    );

                    if (!empty($attr_id) && !empty($attr_slug)) {

                        $synced_attributes[] = [
                            'slug'                  => $attr_slug,
                            'mainsite_attribute_id' => $attr_id,
                            'subsite_attribute_id'  => $subsite_attr_id,
                        ];

                        mipl_wc_sync_save_log([
                            'time'         => current_time('Y-m-d H:i:s'),
                            'type'         => 'Product Attributes',
                            'id'           => $attr_id,
                            'reference-id' => $subsite_attr_id,
                            'site-from'    => 'Subsite',
                            'site-to'      => 'Mainsite',
                            'message'      => "Attribute synced successfully.",
                            'status'       => 'Success',
                        ]);
                    }
                }
            } else {
                $error_message = $attribute_result['error_message'] ?? '';
                mipl_wc_sync_save_log([
                    'time'         => current_time('Y-m-d H:i:s'),
                    'type'         => 'Product Attributes',
                    'id'           => '',
                    'reference-id' => '',
                    'site-from'    => 'Subsite',
                    'site-to'      => 'Mainsite',
                    'message'      => "Attribute sync failed: {$error_message}",
                    'status'       => 'Failed',
                ]);
            }
        }

        if (!empty($synced_attributes)) {
            $this->mipl_sync_sites_prod_att_terms_from_sites($synced_attributes);
        }

        remove_filter('woocommerce_rest_check_permissions', '__return_true', 99);
    }


    //
    function mipl_sync_sites_prod_att_terms_from_sites($atts_data) {

        foreach ($atts_data as $attribute) {

            $taxonomy_slug    = $attribute['slug'];
            $site_taxonomy_id = $attribute['subsite_attribute_id'];
            $main_taxonomy_id = $attribute['mainsite_attribute_id'];

            if($site_taxonomy_id == 0){
                continue;
            }

            try {
                $terms_response = $this->fetch_client("subsite")->get("products/attributes/{$site_taxonomy_id}/terms", ['per_page' => 100]);

                if (empty($terms_response)) {
                    mipl_wc_sync_save_log([
                        'time'          => current_time('Y-m-d H:i:s'),
                        'type'          => 'Product Attributes Terms',
                        'id'            => '',
                        'reference-id'  => '',
                        'site-from'     => 'Subsite',
                        'site-to'       => 'Mainsite',
                        'message'       => "No terms found for attribute.",
                        'status'        => 'Failed',
                    ]);
                    continue;
                }

                $terms = json_decode(json_encode($terms_response), false);

                $create_terms = [];
                $update_terms = [];

                $subsite_slug_map = [];
                foreach ($terms as $term) {

                    $term_slug = $term->slug;
                    $subsite_slug_map[$term_slug] = $term->id;

                    $existing_term    = get_term_by('slug', $term_slug, $taxonomy_slug);
                    $existing_term_id = $existing_term ? $existing_term->term_id : 0;

                    $ref_term_id = mipl_wc_sync_fetch_term_meta_by_id('_mipl_wc_sync_ref_term_id', $term->id);

                    if(!empty($ref_term_id)){
                        continue;
                    }

                    $term_payload =  [
                        'name'         => $term->name,
                        'slug'         => $term_slug,
                        'description'  => $term->description,
                        'menu_order'   => $term->menu_order ?? 0,
                        'attribute_id' => $main_taxonomy_id,
                    ];

                    if (!empty($ref_term_id) || $existing_term_id) {
                        $term_payload['id'] = $ref_term_id ?: $existing_term_id;
                        $update_terms[] = $term_payload;
                    } else {
                        $create_terms[] = $term_payload;
                    }
                }

                $data = [
                    'create' => $create_terms,
                    'update' => $update_terms,
                ];

                $term_batches = array_chunk($data, 100, true);

                add_filter('woocommerce_rest_check_permissions', function ($permission, $context, $object_id, $post_type) {
                    return true;
                }, 99, 4);

                foreach ($term_batches as $batch_terms) {

                    if (empty($batch_terms)) {
                        continue;
                    }

                    $response = mipl_wc_json_batch_items("products/attributes/{$main_taxonomy_id}/terms/batch", $batch_terms);

                    if (!empty($response['data'])) {
                        foreach ($response['data'] as $batch_group) {
                            foreach ($batch_group as $synced_term) {

                                if (!empty($synced_term['id']) && $synced_term['id'] > 0) {

                                    $term_slug = $synced_term['slug'] ?? '';
                                    $subsite_term_id = $subsite_slug_map[$term_slug] ?? '';

                                    $main_term = get_term_by('slug', $term_slug, $taxonomy_slug);

                                    if ($main_term && $subsite_term_id) {
                                        update_term_meta($main_term->term_id,'_mipl_wc_sync_ref_term_id',$subsite_term_id);
                                    }

                                    mipl_wc_sync_save_log([
                                        'time'          => current_time('Y-m-d H:i:s'),
                                        'type'          => 'Product Attributes Terms',
                                        'id'            => $main_term->term_id ?? '',
                                        'reference-id'  => $subsite_term_id,
                                        'site-from'     => 'Subsite',
                                        'site-to'       => 'Mainsite',
                                        'message'       => "Synced attribute term successfully.",
                                        'status'        => 'Success',
                                    ]);

                                } elseif (!empty($synced_term['error'])) {

                                    $error_message = $synced_term['error']['message'] ?? '';

                                    mipl_wc_sync_save_log([
                                        'time'          => current_time('Y-m-d H:i:s'),
                                        'type'          => 'Product Attributes Terms',
                                        'id'            => '',
                                        'reference-id'  => '',
                                        'site-from'     => 'Subsite',
                                        'site-to'       => 'Mainsite',
                                        'message'       => "Attribute terms sync failed: {$error_message}",
                                        'status'        => 'Failed',
                                    ]);
                                }
                            }
                        }
                    }
                }
            } catch (\Throwable $e) {
                $error_msg = mipl_wc_sync_get_error_message($e);
                mipl_wc_sync_save_log([
                    'time'          => current_time('Y-m-d H:i:s'),
                    'type'          => 'Product Attributes Terms',
                    'id'            => '',
                    'reference-id'  => '',
                    'site-from'     => 'Subsite',
                    'site-to'       => 'Mainsite',
                    'message'       => "Attribute terms sync failed: {$error_msg}",
                    'status'        => 'Failed',
                ]);
            }

            // remove_filter('woocommerce_rest_check_permissions', '__return_true', 99);
        }
    }


    //
    function get_parent_brands_ids($brand_ids) {

        $this->parent_brand_ids = [];
        $added_ids = []; 

        $include_ids = array_keys($brand_ids);

        try {
            $brands_response = $this->fetch_client("subsite")->get('products/brands', [
                'include'    => implode(',', $include_ids),
                'per_page'   => count($include_ids),
                'hide_empty' => false,
                'fields'     => 'id,parent,slug'
            ]);
        } catch (\Throwable $e) {
            $this->error[] = mipl_wc_sync_get_error_message($e);
            return [];
        }

        $brand_map = [];
        foreach ($brands_response as $brand) {
            $brand_map[$brand->id] = [
                'parent' => $brand->parent,
                'slug'   => $brand->slug
            ];
        }

        foreach ($brand_ids as $brand_id => $brand_slug) {
            $current_id = $brand_id;

            while ($current_id != 0 && isset($brand_map[$current_id])) {

                if (!in_array($current_id, $added_ids)) {
                    $this->parent_brand_ids[] = [
                        'id'   => $current_id,
                        'slug' => $brand_map[$current_id]['slug']
                    ];
                    $added_ids[] = $current_id;
                }

                $parent_id = $brand_map[$current_id]['parent'];

                if ($parent_id != 0 && !isset($brand_map[$parent_id])) {
                    try {
                        $parent_response = $this->fetch_client("subsite")->get('products/brands/' . $parent_id);
                        $brand_map[$parent_id] = [
                            'parent' => $parent_response->parent,
                            'slug'   => $parent_response->slug
                        ];
                    } catch (\Throwable $e) {
                        $this->error[] = mipl_wc_sync_get_error_message($e);
                        break;
                    }
                }

                $current_id = $parent_id;
            }
        }

        return $this->parent_brand_ids;
    }


    //
    function mipl_sync_prod_brands_from_sites($brand_ids) {

        $all_updated_brand_ids = $this->get_parent_brands_ids($brand_ids);
        $ids = array_column($all_updated_brand_ids, 'id');
        $chunks = array_chunk($ids, 100);

        foreach ($chunks as $chunk) {
            try {
                $brands_response = $this->fetch_client("subsite")->get('products/brands', [
                    'include'    => implode(',', $chunk),
                    'per_page'   => count($chunk),
                    'hide_empty' => false,
                ]);
            } catch (\Throwable $e) {
                $this->error[] = mipl_wc_sync_get_error_message($e);
                continue;
            }

            $batch = ['create' => [], 'update' => []];
            $slug_to_sub_id_map = [];
            $site_image_map =[];

            foreach ($brands_response as $response) {
                $response = json_decode(wp_json_encode($response), true);

                $sub_brand_id = $response['id'];
                $slug         = $response['slug'];
                $term         = get_term_by('slug', $slug, 'product_brand');

                $parent = 0;
                if (!empty($response['parent'])) {
                    $ref_parent = mipl_wc_sync_fetch_term_meta_by_id('_mipl_wc_sync_ref_brand_id', $response['parent']);
                    $parent = $ref_parent ?: 0;
                }

                $data = [
                    'name'        => $response['name'],
                    'slug'        => $slug,
                    'description' => $response['description'] ?? '',
                    'parent'      => $parent,
                ];

                $images_array =array();

                $subsite_image_id ='';
                $subsite_image_src ='';

                if(!empty($response['image']) && isset($response['image']['src'])){

                    $subsite_image_id   = $response['image']['id'] ?? 0;
                    $subsite_image_src  = $response['image']['src'] ?? '';
                    $last_modify_time   = $response['image']['date_modified_gmt'] ?? '';
    
                    $featured_ref_id = $this->get_image_ref_id_s2m($subsite_image_id);
                    $update_flag     = $this->get_images_update_flag_s2m($subsite_image_id, $last_modify_time);
    
                    $is_valid_attachment = (!empty($featured_ref_id) && ($attachment = get_post($featured_ref_id)) && $attachment->post_type === 'attachment');
    
                    if ($is_valid_attachment && !$update_flag) {
                        $images_array = ['id' => $featured_ref_id];
                    } else {
                        $images_array = ['src' => $subsite_image_src];
                    }

                }

                $data['image'] = $images_array;

                if ($term && !is_wp_error($term)) {
                    $data['id'] = $term->term_id;
                    $batch['update'][] = $data;
                } else {
                    $batch['create'][] = $data;
                }

                $slug_to_sub_id_map[$slug] = $sub_brand_id;
                $site_image_map[$sub_brand_id] = ['image_id'=>$subsite_image_id,'src'=>$subsite_image_src];
            }

            if (empty($batch['create']) && empty($batch['update'])) {
                continue;
            }

            add_filter('woocommerce_rest_check_permissions', fn() => true, 99);

            try {
                $batch_response = mipl_wc_json_batch_items('products/brands/batch', $batch);
                $batch_response = json_decode(json_encode($batch_response), true);
            } catch (\Throwable $e) {
                $this->error[] = mipl_wc_sync_get_error_message($e);
                mipl_wc_sync_save_log([
                    'time'         => current_time('Y-m-d H:i:s'),
                    'type'         => 'Product Brands',
                    'message'      => "Product brand batch sync failed: " . mipl_wc_sync_get_error_message($e),
                    'site-from'    => 'Subsite',
                    'site-to'      => 'Mainsite',
                    'status'       => 'Failed'
                ]);
                continue;
            }

            foreach (['create', 'update'] as $type) {
                foreach ($batch_response['data'][$type] ?? [] as $brand) {
                    $slug = $brand['slug'];
                    $sub_brand_id = $slug_to_sub_id_map[$slug] ?? 0;
                    $term = get_term_by('slug', $slug, 'product_brand');

                    if(!empty($site_image_map) && isset($site_image_map[$sub_brand_id])){
                        
                        $sub_image           = $site_image_map[$sub_brand_id] ?? [];
                        $site_image_id    = $sub_image['image_id']  ?? 0;
                        $site_image_src   = $sub_image['src'] ?? '';

                        $image_data   = $brand['image'] ?? [];
                        $thumbnail_id = !empty($image_data['id']) ? $image_data['id'] : 0;
                        
                        if (!empty($thumbnail_id)) {
                            update_post_meta($thumbnail_id, '_mipl_wc_sync_attachment_ref_id', $site_image_id);
                            update_post_meta($thumbnail_id, '_mipl_wc_sync_attachment_ref_src', $site_image_src);
                            update_post_meta($thumbnail_id, '_mipl_wc_sync_attachment_synced_time', current_time('mysql', true));
                        }

                    }

                    if ($term && !is_wp_error($term)) {
                        update_term_meta($term->term_id, '_mipl_wc_sync_ref_brand_id', $sub_brand_id);
                        mipl_wc_sync_save_log([
                            'time'         => current_time('Y-m-d H:i:s'),
                            'type'         => 'Product Brands',
                            'id'           => $term->term_id,
                            'reference-id' => $sub_brand_id,
                            'site-from'    => 'Subsite',
                            'site-to'      => 'Mainsite',
                            'message'      => "Product brand {$type}d! Name: {$brand['name']}",
                            'status'       => 'Success'
                        ]);
                    }
                }
            }

            // Second pass to assign parent brand correctly
            foreach ($slug_to_sub_id_map as $slug => $sub_brand_id) {
                $term = get_term_by('slug', $slug, 'product_brand');
                if (!$term || is_wp_error($term)) continue;

                $brand_data = current(array_filter($brands_response, fn($b) => $b->slug === $slug));
                $brand_data = json_decode(wp_json_encode($brand_data), true);
                $sub_parent_id = $brand_data['parent'] ?? 0;

                if ($sub_parent_id) {
                    $main_parent_id = mipl_wc_sync_fetch_term_meta_by_id('_mipl_wc_sync_ref_brand_id', $sub_parent_id);
                    if ($main_parent_id) {
                        wp_update_term($term->term_id, 'product_brand', ['parent' => $main_parent_id]);
                        mipl_wc_sync_save_log([
                            'time'         => current_time('Y-m-d H:i:s'),
                            'type'         => 'Product Brands',
                            'id'           => $term->term_id,
                            'reference-id' => $sub_brand_id,
                            'site-from'    => 'Subsite',
                            'site-to'      => 'Mainsite',
                            'message'      => "Parent brand assigned",
                            'status'       => 'Success'
                        ]);
                    }
                }
            }

            remove_filter('woocommerce_rest_check_permissions', '__return_true', 99);
        }
    }


    //
    function mipl_sync_prod_tags_from_sites($tag_ids) {

        $all_tag_ids = array_keys($tag_ids);

        $chunks = array_chunk($all_tag_ids, 100);

        foreach ($chunks as $chunk) {

            try {
                $tags_response = $this->fetch_client("subsite")->get('products/tags', [
                    'include'    => implode(',', $chunk),
                    'per_page'   => count($chunk),
                    'hide_empty' => false,
                ]);
            } catch (\Throwable $e) {
                $this->error[] = mipl_wc_sync_get_error_message($e);
                continue;
            }

            foreach ($tags_response as $response) {
                $sub_tag_id   = $response->id;
                $tag_name     = $response->name;
                $tag_slug     = $response->slug;

                $args = [
                    'slug'        => $tag_slug,
                    'description' => $response->description ?? '',
                ];

                $term = get_term_by('slug', $tag_slug, 'product_tag');

                if ($term && !is_wp_error($term)) {
                    $update_result = wp_update_term($term->term_id, 'product_tag', $args);

                    if (!is_wp_error($update_result)) {
                        update_term_meta($term->term_id, '_mipl_wc_sync_ref_tag_id', $sub_tag_id);

                        mipl_wc_sync_save_log([
                            'time'         => current_time('Y-m-d H:i:s'),
                            'type'         => 'Product Tags',
                            'id'           => $term->term_id,
                            'reference-id' => $sub_tag_id,
                            'site-from'    => 'Subsite',
                            'site-to'      => 'Mainsite',
                            'message'      => "Product tag updated! Name: " . $tag_name,
                            'status'       => "Success",
                        ]);
                    } else {
                        mipl_wc_sync_save_log([
                            'time'         => current_time('Y-m-d H:i:s'),
                            'type'         => 'Product Tags',
                            'id'           => $term->term_id,
                            'reference-id' => $sub_tag_id,
                            'site-from'    => 'Subsite',
                            'site-to'      => 'Mainsite',
                            'message'      => "Product tag update failed! Error: " . $update_result->get_error_message(),
                            'status'       => "Failed",
                        ]);
                    }
                } else {
                    $insert_result = wp_insert_term($tag_name, 'product_tag', $args);

                    if (!is_wp_error($insert_result)) {
                        $new_term_id = $insert_result['term_id'];
                        update_term_meta($new_term_id, '_mipl_wc_sync_ref_tag_id', $sub_tag_id);

                        mipl_wc_sync_save_log([
                            'time'         => current_time('Y-m-d H:i:s'),
                            'type'         => 'Product Tags',
                            'id'           => $new_term_id,
                            'reference-id' => $sub_tag_id,
                            'site-from'    => 'Subsite',
                            'site-to'      => 'Mainsite',
                            'message'      => "Product tag created! Name: " . $tag_name,
                            'status'       => "Success",
                        ]);
                    } else {
                        mipl_wc_sync_save_log([
                            'time'         => current_time('Y-m-d H:i:s'),
                            'type'         => 'Product Tags',
                            'id'           => 0,
                            'reference-id' => $sub_tag_id,
                            'site-from'    => 'Subsite',
                            'site-to'      => 'Mainsite',
                            'message'      => "Product tag creation failed! Error: " . $insert_result->get_error_message(),
                            'status'       => "Failed",
                        ]);
                    }
                }
            }
        }
    }


    //
    function mipl_sync_prod_shipping_from_sites($shipping_data) {

        if (empty($shipping_data)) {
            return;
        }

        $chunks = array_chunk($shipping_data, 100);

        foreach ($chunks as $chunk) {

            $shipping_response = [];
            try {
                $shipping_response = $this->fetch_client("subsite")->get('products/shipping_classes', [
                    'include'    => implode(',', $chunk),
                    'per_page'   => count($chunk),
                ]);
            } catch (\Throwable $e) {
                $this->error[] = mipl_wc_sync_get_error_message($e);
                continue;
            }

            foreach ($shipping_response as $shipping) {
                $sub_shipping_id = $shipping->id;
                $shipping_slug   = $shipping->slug;

                $args = [
                    'slug'        => $shipping_slug,
                    'description' => $shipping->description ?? '',
                ];

                $term = get_term_by('slug', $shipping_slug, 'product_shipping_class');

                if ($term && !is_wp_error($term)) {
                    $update_result = wp_update_term($term->term_id, 'product_shipping_class', $args);

                    if (!is_wp_error($update_result)) {
                        update_term_meta($term->term_id, '_mipl_wc_sync_ref_shipping_id', $sub_shipping_id);

                        mipl_wc_sync_save_log([
                            'time'         => current_time('Y-m-d H:i:s'),
                            'type'         => 'Product Shipping Classes',
                            'id'           => $term->term_id,
                            'reference-id' => $sub_shipping_id,
                            'site-from'    => 'Subsite',
                            'site-to'      => 'Mainsite',
                            'message'      => "Shipping class updated!",
                            'status'       => "Success",
                        ]);
                    } else {
                        mipl_wc_sync_save_log([
                            'time'         => current_time('Y-m-d H:i:s'),
                            'type'         => 'Product Shipping Classes',
                            'id'           => $term->term_id,
                            'reference-id' => $sub_shipping_id,
                            'site-from'    => 'Subsite',
                            'site-to'      => 'Mainsite',
                            'message'      => "Shipping class update failed! Error: " . $update_result->get_error_message(),
                            'status'       => "Failed",
                        ]);
                    }
                } else {
                    $insert_result = wp_insert_term($shipping_slug, 'product_shipping_class', $args);

                    if (!is_wp_error($insert_result)) {
                        $new_term_id = $insert_result['term_id'];
                        update_term_meta($new_term_id, '_mipl_wc_sync_ref_shipping_id', $sub_shipping_id);

                        mipl_wc_sync_save_log([
                            'time'         => current_time('Y-m-d H:i:s'),
                            'type'         => 'Product Shipping Classes',
                            'id'           => $new_term_id,
                            'reference-id' => $sub_shipping_id,
                            'site-from'    => 'Subsite',
                            'site-to'      => 'Mainsite',
                            'message'      => "Shipping class created!",
                            'status'       => "Success",
                        ]);
                    } else {
                        mipl_wc_sync_save_log([
                            'time'         => current_time('Y-m-d H:i:s'),
                            'type'         => 'Product Shipping Classes',
                            'id'           => 0,
                            'reference-id' => $sub_shipping_id,
                            'site-from'    => 'Subsite',
                            'site-to'      => 'Mainsite',
                            'message'      => "Shipping class creation failed! Error: " . $insert_result->get_error_message(),
                            'status'       => "Failed",
                        ]);
                    }
                }
            }
        }
    }


    //set shipping classes sub to main
    function set_shipping_classes_sub_to_main($data) {

        if (empty($data['shipping_class']) || empty($data['shipping_class_id'])) {
            return [
                'shipping_class_id' => '',
                'shipping_class'    => '',
            ];
        }

        $main_ship_ref_id = mipl_wc_sync_fetch_term_meta_by_id('_mipl_wc_sync_ref_shipping_id',$data['shipping_class_id']);

        if (!empty($main_ship_ref_id)) {
            return [
                'shipping_class_id' => $main_ship_ref_id,
                'shipping_class'    => $data['shipping_class'],
            ];
        }

        return [
            'shipping_class_id' => '',
            'shipping_class'    => '',
        ];
    }


    //
    function sync_product_subsite_to_mainsite_new($products){

        //remove_action('woocommerce_update_product', array($this, 'store_product_ids_in_scheduled'));

        if(empty($products)){
            return;
        }

        $sync_settings = mipl_wc_sync_product_sync_setting();
        
        $creating_array = [];
        $updating_array = [];
        $product_map = [];

        if (!empty($products)) {

            $category_sync_filter = mipl_wc_sync_get_sync_setting("product_sync_create_categories");

            if ($category_sync_filter == '1' && in_array('categories',$sync_settings)) {

                $all_categories = array_column($products, 'categories');

                $cat_ids = [];
                foreach ($all_categories as $cat_data) {
                    foreach ($cat_data as $cat_info) {
                        $mainsite_cat_id = mipl_wc_sync_fetch_term_meta_by_id('_mipl_wc_sync_ref_term_id', $cat_info->id);
                        if (empty($mainsite_cat_id)) {
                            $cat_ids[$cat_info->id] = $cat_info->slug;
                        }
                    }
                }
                if (!empty($cat_ids)) {
                    $this->mipl_sync_prod_cats_from_sites($cat_ids);
                }
            }
            
            $attribute_sync_filter = mipl_wc_sync_get_sync_setting("product_sync_create_attribute");
            if ($attribute_sync_filter == '1' && in_array('attributes',$sync_settings)) {
                $all_attributes = array_column($products, 'attributes');
                $this->mipl_sync_prod_atts_from_sites($all_attributes);
            }

            $brand_sync_filter = mipl_wc_sync_get_sync_setting("product_sync_create_brands");
            if ($brand_sync_filter == '1' && in_array('brands',$sync_settings)) {
                $all_brands = array_column($products, 'brands');
                $brand_ids = [];
                foreach ($all_brands as $brand_data) {
                    foreach ($brand_data as $brand_info) {
                        $mainsite_brand_id = mipl_wc_sync_fetch_term_meta_by_id('_mipl_wc_sync_ref_brand_id', $brand_info->id);
                        if (empty($mainsite_brand_id)) {
                            $brand_ids[$brand_info->id] = $brand_info->slug;
                        }
                    }
                }
                if (!empty($brand_ids)) {
                    $this->mipl_sync_prod_brands_from_sites($brand_ids);
                }
            }
            
            if(in_array('tags',$sync_settings)){
                $all_tags = array_column($products, 'tags');
                $tags_ids = [];
                foreach ($all_tags as $tag_data) {
                    foreach ($tag_data as $tag_info) {
                        $mainsite_tag_id = mipl_wc_sync_fetch_term_meta_by_id('_mipl_wc_sync_ref_tag_id', $tag_info->id);
                        if (empty($mainsite_tag_id)) {
                            $tags_ids[$tag_info->id] = $tag_info->slug;
                        }
                    }
                }
                if (!empty($tags_ids)) {
                    $this->mipl_sync_prod_tags_from_sites($tags_ids);
                }
            }
            
            if(in_array('shipping_class',$sync_settings)){
                $filtered_products = array_filter($products, function ($product) {
                    return !empty($product->shipping_class_id);
                });
                $all_shippings = array_column($filtered_products, 'shipping_class_id', 'shipping_class');
                $shipping_ids = [];
                foreach ($all_shippings as $shipping_id) {
                    $main_ship_ref_id = mipl_wc_sync_fetch_term_meta_by_id('_mipl_wc_sync_ref_shipping_id', $shipping_id);
                    if (empty($main_ship_ref_id)) {
                        $shipping_ids[] = $shipping_id;
                    }
                }
                if (!empty($shipping_ids)) {
                    $this->mipl_sync_prod_shipping_from_sites($shipping_ids);
                }
            }

            $option_key = '_mipl_wc_sync_rel_prods_from_sites';
            $sync_data = get_option($option_key, []);
            if (!is_array($sync_data)) {
                $decoded = json_decode($sync_data, true);
                $sync_data = is_array($decoded) ? $decoded : [];
            }

            foreach ($products as $product) {
                $product = json_decode(wp_json_encode($product), true);
                $site_product_id = $product['id'];
                $site_variation_ids = $product['variations'];

                $product_map[$site_product_id] = $site_variation_ids;

                if(!empty($product['sku'])){
                    $product_sku_map[$site_product_id] = $product['sku'];
                }
                
                $mainsite_pro_id = mipl_wc_sync_get_post_meta('_mipl_wc_sync_product_reference_id',$product['id']);
                
                if (in_array('shipping_class', $sync_settings)) {
                    $shipping_class = $this->set_shipping_classes_sub_to_main($product);
                    if (!empty($shipping_class)) {
                        $product['shipping_class'] = $shipping_class['shipping_class'];
                        $product['shipping_class_id'] = $shipping_class['shipping_class_id'];
                    }
                }else{
                    unset($product['shipping_class'],$product['shipping_class_id']);
                }

                if (!in_array('title', $sync_settings)) {
                    unset($product['name']);
                }

                if (!in_array('sku', $sync_settings)) {
                    unset($product['sku']);
                }

                if (!in_array('price', $sync_settings)) {
                    unset($product['regular_price'], $product['sale_price']);
                }

                if (!in_array('description', $sync_settings)) {
                    unset($product['description']);
                }
                if (!in_array('short_description', $sync_settings)) {
                    unset($product['short_description']);
                }
                if (!in_array('stock', $sync_settings)) {
                    unset($product['stock_quantity'], $product['manage_stock']);
                }

                if (!in_array('attributes', $sync_settings)) {
                    unset($product['attributes']);
                } else {
                    foreach ($product['attributes'] as &$attribute_data) {
                        $attr_ref_data = mipl_wc_sync_get_attr_ref($attribute_data['slug']);
                        if(!empty($attr_ref_data)){
                            $attribute_data['id'] = $attr_ref_data['id'];
                        }else{
                            unset($attribute_data['id']);
                        }                        
                    }
                }

                if (in_array('tags', $sync_settings)) {
                    $tags = [];
                    foreach ($product['tags'] as $tag_info) {
                        $mainsite_tag_id = mipl_wc_sync_fetch_term_meta_by_id('_mipl_wc_sync_ref_tag_id', $tag_info['id']);
                        if (!empty($mainsite_tag_id)) {
                            $tags[] = ['id' => $mainsite_tag_id];
                        }
                    }
                    $product['tags'] = $tags;
                } else {
                    unset($product['tags']);
                }

                if (in_array('categories', $sync_settings)) {
                    $categories = [];
                    foreach ($product['categories'] as $category_info) {
                        $mainsite_cat_id = mipl_wc_sync_fetch_term_meta_by_id('_mipl_wc_sync_ref_term_id', $category_info['id']);
                        if (!empty($mainsite_cat_id)) {
                            $categories[] = ['id' => $mainsite_cat_id];
                        }
                    }
                    $product['categories'] = $categories;
                } else {
                    unset($product['categories']);
                }

                if (isset($product['brands'])) {
                    if (in_array('brands', $sync_settings)) {
                        $brands = [];
                        foreach ($product['brands'] as $brand_data) {
                            $mainsite_brand_id = mipl_wc_sync_fetch_term_meta_by_id('_mipl_wc_sync_ref_brand_id', $brand_data['id']);
                            if (!empty($mainsite_brand_id)) {
                                $brands[] = $mainsite_brand_id;
                            }
                        }
                        $product['brands'] = $brands;
                    } else {
                        unset($product['brands']);
                    }
                }

                if (in_array('images', $sync_settings)) {
                    $this->site_images_array[$product['id']]['mainsite_product_id'] = '';
                    $this->site_images_array[$product['id']]['images'] = $product['images'];
                }

                $product['meta_data'] = $this->sync_meta_data_sub_to_main($product['meta_data']);
                
                $related_data = [];

                if(in_array('crosssells', $sync_settings)) {
                    $related_data['cross_sell_ids'] = $product['cross_sell_ids'] ?? [];
                }

                if(in_array('upsells', $sync_settings)) {
                    $related_data['upsell_ids'] = $product['upsell_ids'] ?? [];
                }

                if(isset($product['type']) && $product['type'] == 'grouped'){
                    $related_data['grouped_ids'] = $product['grouped_products'] ?? [];
                }

                unset($product['cross_sell_ids'], $product['upsell_ids'], $product['grouped_products'], $product['id'], $product['variations'], $product['images']);

                if(isset($product['sku'])){
                    $product['sku'] = apply_filters('mipl_wc_sync_apply_sku_s2m',$product['sku']);
                }
                 
                $matched_product_id = '';
                if (isset($product['sku']) && !empty($product['sku'])) {
                    $matched_sku_product = wc_get_product_id_by_sku($product['sku']);
                    if (!empty($matched_sku_product)) {
                        $matched_product_id = $matched_sku_product;
                    }
                }

                if (empty($matched_product_id) && !empty($product['slug'])) {
                    $matched_slug_data = get_page_by_path($product['slug'], OBJECT, 'product');
                    if (!empty($matched_slug_data)) {
                        $matched_product_id = $matched_slug_data->ID;
                    }
                }

                $sync_item = [
                    'product'         => $product,
                    'site_product_id' => $site_product_id,
                    'related_data'    => $related_data,
                ];

                if ($mainsite_pro_id) {
                    $sync_item['product']['id'] = $mainsite_pro_id;
                    $updating_array[] = $sync_item;
                } elseif ($matched_product_id) {
                    $sync_item['product']['id'] = $matched_product_id;
                    $updating_array[] = $sync_item;
                } else {
                    $creating_array[] = $sync_item;
                }
            }
        }

        $batch_data = [
            'create' => array_column($creating_array, 'product'),
            'update' => array_column($updating_array, 'product'),
        ];

        add_filter('woocommerce_rest_check_permissions', fn() => true, 99);

        $batch_response = mipl_wc_json_batch_items('products/batch', $batch_data);

        if (!empty($batch_response['data'])) {
            foreach (['create', 'update'] as $action) {
                if (!empty($batch_response['data'][$action])) {
                    foreach ($batch_response['data'][$action] as $response_product) {

                        $mainsite_synced_id = '';
                        $api_error_message = '';

                        if (!empty($response_product['error'])) {
                            $error = $response_product['error'];
                            $api_error_message = $error['message'];
                        }

                        $mainsite_synced_id = $response_product['id'] ?? '';
                        $response_slug      = $response_product['slug'] ?? '';
                        $original_products  = array_merge($creating_array, $updating_array);

                        $log_status  = '';
                        $log_message = '';

                        if (empty($mainsite_synced_id)) {
                            $log_status  = 'Failed';
                            $log_message = 'Product sync incompleted! ' . $api_error_message;

                            mipl_wc_sync_save_log([
                                'time'         => current_time('Y-m-d H:i:s'),
                                'type'         => 'Product',
                                'id'           => $mainsite_synced_id,
                                'reference-id' => '',
                                'site-from'    => 'Subsite',
                                'site-to'      => 'Mainsite',
                                'message'      => $log_message,
                                'status'       => $log_status,
                            ]);

                            continue;
                        }

                        foreach ($original_products as $item) {
                            $original_slug = $item['product']['slug'] ?? '';
                            $site_product_id = $item['site_product_id'] ?? '';
                            $related_data = $item['related_data'] ?? [
                                'cross_sell_ids' => [],
                                'upsell_ids'     => [],
                                'grouped_ids'    => [],
                            ];

                            if ($response_slug == $original_slug) {

                                try {

                                    $existing_reference =[];

                                    $existing_reference = get_post_meta( $mainsite_synced_id, '_mipl_wc_sync_reference_details', true );

                                    $existing_reference_data = json_decode( $existing_reference, true );
                                    if ( ! is_array( $existing_reference_data ) ) {
                                        $existing_reference_data = [];
                                    }

                                    $existing_reference_data[$site_product_id . '_' . 'subsite'] = [
                                        'id'               => $site_product_id,
                                        'site'             => 'subsite',
                                        'status'           => 'synced',
                                        'last_synced_time' => current_time( 'mysql',true ),
                                    ];

                                    update_post_meta($mainsite_synced_id,'_mipl_wc_sync_reference_details',wp_json_encode( $existing_reference_data ));

                                    update_post_meta($mainsite_synced_id,'_mipl_wc_sync_product_reference_id',$site_product_id);
                                    
                                    if($action == 'create'){
                                        update_post_meta($mainsite_synced_id, '_mipl_wc_sync_product_first_created_site', sanitize_text_field("subsite"));
                                        update_post_meta($mainsite_synced_id, '_mipl_wc_sync_ref_product_id', sanitize_text_field($site_product_id));
                                        update_post_meta($mainsite_synced_id, '_mipl_wc_sync_product_subsite', sanitize_text_field('Subsite'));
                                    }

                                    if (!isset($sync_data[$mainsite_synced_id])) {
                                        $sync_data[$mainsite_synced_id] = [];
                                    }

                                    if(isset($related_data['cross_sell_ids'])){
                                        $sync_data[$mainsite_synced_id]['cross_sell_ids'] = $related_data['cross_sell_ids'];
                                    }

                                    if(isset($related_data['upsell_ids'])){
                                        $sync_data[$mainsite_synced_id]['upsell_ids'] = $related_data['upsell_ids'];
                                    }

                                    if(isset($related_data['grouped_ids'])){
                                        $sync_data[$mainsite_synced_id]['grouped_ids'] = $related_data['grouped_ids'];
                                    }

                                    if(!empty($sync_data[$mainsite_synced_id]['cross_sell_ids']) || !empty($sync_data[$mainsite_synced_id]['upsell_ids']) || !empty($sync_data[$mainsite_synced_id]['grouped_ids'])){
                                        $sync_data[$mainsite_synced_id]['ref_id'] = $site_product_id;
                                    }else{
                                        unset($sync_data[$mainsite_synced_id]);
                                    }

                                    if (isset($this->site_images_array[$site_product_id])) {
                                        $this->site_images_array[$site_product_id]['mainsite_product_id'] = $mainsite_synced_id;
                                    }

                                    if (in_array('variations', $sync_settings) && !empty($site_product_id) && isset($product_map[$site_product_id])) {
                                        $this->set_variations_subsite_to_mainsite_new( $mainsite_synced_id, $site_product_id, $product_map[$site_product_id],$product_sku_map[$site_product_id]);
                                    }

                                    $log_status = 'Success';
                                    $log_message = "Product synced successfully.";
                                } catch (Exception $e) {
                                    $this->error[] = mipl_wc_sync_get_error_message($e);
                                    $log_status = 'Failed';
                                    $log_message = "Product sync incompleted" . mipl_wc_sync_get_error_message($e);
                                }

                                mipl_wc_sync_save_log([
                                    'time'         => current_time('Y-m-d H:i:s'),
                                    'type'         => 'Product',
                                    'id'           => $mainsite_synced_id,
                                    'reference-id' => $site_product_id,
                                    'site-from'    => 'Subsite',
                                    'site-to'      => 'Mainsite',
                                    'message'      => $log_message,
                                    'status'       => $log_status,
                                ]);

                                if ($log_status == 'Success') {

                                    $saved_product_ids = json_decode(get_option('_mipl_wc_sync_scheduled_product_ids_s2m', '{}'), true);
                                    $saved_temp_product_ids = json_decode(get_option('_mipl_wc_sync_scheduled_temp_product_ids_s2m', '{}'), true);
                                    $saved_product_ids = $saved_product_ids ?: [];
                                    $saved_temp_product_ids = $saved_temp_product_ids ?: [];

                                    $index = array_search($site_product_id, $saved_product_ids);
                                    if ($index !== false) {
                                        unset($saved_product_ids[$index]);
                                        $saved_product_ids = array_values($saved_product_ids);
                                    }

                                    $temp_index = array_search($site_product_id, $saved_temp_product_ids);
                                    if ($temp_index !== false) {
                                        unset($saved_temp_product_ids[$temp_index]);
                                        $saved_temp_product_ids = array_values($saved_temp_product_ids);
                                    }

                                    update_option('_mipl_wc_sync_scheduled_product_ids_s2m', wp_json_encode($saved_product_ids));
                                    update_option('_mipl_wc_sync_scheduled_temp_product_ids_s2m', wp_json_encode($saved_temp_product_ids));
                                }

                                break;
                            }
                        }
                    }
                }
            }
        }
         
        update_option($option_key, wp_json_encode($sync_data));

        if (in_array('images', $sync_settings)) {
            $this->subsite_sync_images();
        }

        remove_filter('woocommerce_rest_check_permissions', '__return_true', 99);
    }


    //
    function get_image_ref_id_s2m($ref_id = '' ) {

        if ( empty( $ref_id ) ) {
            return '';
        }

        global $wpdb;

        $meta_key = '_mipl_wc_sync_attachment_ref_id';

        $attachment_id = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s LIMIT 1",
                $meta_key,
                $ref_id
            )
        );

        return $attachment_id ?: '';
    }


    //
    function get_images_update_flag_s2m( $ref_id = '', $last_modified_time = '' ) {
        $update_flag = false;

        if ( empty( $ref_id ) || empty( $last_modified_time ) ) {
            return $update_flag;
        }

        global $wpdb;

        $meta_key = '_mipl_wc_sync_attachment_ref_id';
        $thumb_id = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s LIMIT 1",
                $meta_key,
                $ref_id
            )
        );

        if ( ! $thumb_id ) {
            return $update_flag;
        }

        $last_image_time = get_post_meta( $thumb_id, "_mipl_wc_sync_attachment_synced_time", true );

        if ( ! empty( $last_modified_time ) && ! empty( $last_image_time ) ) {
            $last_modified_timestamp = strtotime( $last_modified_time );
            $image_modify_timestamp  = strtotime( $last_image_time );

            if ( $last_modified_timestamp > $image_modify_timestamp ) {
                $update_flag = true;
            }
        }

        return $update_flag;
    }


    //
    function subsite_sync_images() {

        foreach ($this->site_images_array as $site_product_id => $images_data) {

            $mainsite_pro_id = $images_data['mainsite_product_id'];
            $all_images      = $images_data['images'];

            if (empty($mainsite_pro_id) ) {
                continue;
            }

            $images_array = [];

            foreach ($all_images as $image) {

                $subsite_image_id   = $image['id'] ?? 0;
                $subsite_image_src  = $image['src'] ?? '';
                $last_modify_time   = $image['date_modified_gmt'] ?? '';

                $featured_ref_id = $this->get_image_ref_id_s2m($subsite_image_id);
                $update_flag     = $this->get_images_update_flag_s2m($site_id, $subsite_image_id, $last_modify_time);

                $is_valid_attachment = (!empty($featured_ref_id) && ($attachment = get_post($featured_ref_id)) && $attachment->post_type === 'attachment');

                if ($is_valid_attachment && !$update_flag) {
                    $images_array[] = ['id' => $featured_ref_id];
                } else {
                    $images_array[] = ['src' => $subsite_image_src];
                }
            }

            $sync_data = ['images' => $images_array];
            $product_response = mipl_wc_json_update_item("products/" . $mainsite_pro_id, $sync_data);

            if (!empty($product_response['status']) && $product_response['status'] == 'success') {

                $product_data   = $product_response['data'] ?? [];
                $product_images = $product_data['images'] ?? [];

                if (!empty($product_images)) {
                    foreach ($product_images as $index => $main_image) {

                        if (empty($all_images[$index])) {
                            continue;
                        }

                        $sub_image          = $all_images[$index];
                        $main_image_id      = $main_image['id'] ?? 0;
                        $subsite_image_id   = $sub_image['id'] ?? 0;
                        $subsite_image_src  = $sub_image['src'] ?? '';

                        if (empty($main_image_id) || empty($subsite_image_id)) {
                            continue;
                        }

                        update_post_meta($main_image_id, '_mipl_wc_sync_attachment_ref_id', $subsite_image_id);
                        update_post_meta($main_image_id, '_mipl_wc_sync_attachment_ref_src', $subsite_image_src);
                        update_post_meta($main_image_id, '_mipl_wc_sync_attachment_synced_time', current_time('mysql', true));
                    }
                }
            }
        }
    }


    // Sync product subsite to mainsite
    function sync_product_sub_to_main_manually($product_data) {

        if (empty($product_data)) {
            return false;
        }

        $subsite_product_id = $product_data['id'];
        $mainsite_product_id = mipl_wc_sync_get_post_meta('_mipl_wc_sync_product_reference_id', $subsite_product_id);

        $saved_settings = get_option('_mipl_wc_sync_settings');
        if (!empty($saved_settings)) {
            $saved_settings = json_decode($saved_settings, true);
        }else{
            $saved_settings = array();
        }

        $subsite_url = "";
        if (isset($saved_settings['subsite_url']) && !empty($saved_settings['subsite_url'])) {
            $subsite_url = $saved_settings['subsite_url'];
        }

        $sync_setting = mipl_wc_sync_product_sync_setting();

        // Preparing sync array
        if (in_array("categories", $sync_setting)) {
            $this->fetch_parent_categories_subsite_to_mainsite($product_data['categories']);
            $categories = [];
            foreach ($product_data['categories'] as $category_info) {
    
                $meta_key = '_mipl_wc_sync_ref_term_id';
                $meta_value = $category_info['id'];
                $mainsite_cat_id = mipl_wc_sync_fetch_term_meta_by_id($meta_key, $meta_value);
                
                if (!empty($mainsite_cat_id)) {
                    $categories[] = array('id' => $mainsite_cat_id);
                }
            }
            $product_data['categories'] = $categories;
        } else {
            unset($product_data['categories']);
        }
        
        if (in_array("brands", $sync_setting)) {
            $this->get_product_brands_sub_to_main($product_data['brands']);

            $brands = [];
            if(!empty($product_data['brands'])){

                foreach ($product_data['brands'] as $brand_data) {

                    $brand_id = $brand_data['id'];
        
                    $mainsite_brand_id = mipl_wc_sync_fetch_term_meta_by_id('_mipl_wc_sync_ref_brand_id', $brand_id);

                    if (!empty($mainsite_brand_id)) {
                        $brands[] = $mainsite_brand_id;
                    }
                }
            }

            $product_data['brands'] = $brands;
        } else {
            unset($product_data['brands']);
        }
        
        $attribute_sync_filter = mipl_wc_sync_get_sync_setting("product_sync_create_attribute");

        if ($attribute_sync_filter =='1' && in_array('attributes',$sync_setting)) {
            $this->auto_sync_attributes_sub_to_main($product_data['attributes']);
        }

        if(!empty($product_data['attributes'])){
            $new_attribute_data = [];
            foreach($product_data['attributes'] as $attribute_data){
                unset($attribute_data['id']);
                $new_attribute_data[] = $attribute_data;
            }

            $product_data['attributes']=$new_attribute_data;

        }

        if(!in_array('attributes',$sync_setting)){
            unset($product_data['attributes']);
        }

        $product_data['meta_data'] = $this->sync_meta_data_sub_to_main($product_data['meta_data']);
        
        if(!empty($product_data) && !in_array('price',$sync_setting)){
            unset($product_data['regular_price']);
            unset($product_data['sale_price']);
        }

        if(!empty($product_data) && !in_array('stock',$sync_setting)){
            unset($product_data['stock_quantity']);
        }

        if(!empty($product_data) && !in_array("tags",$sync_setting)){
            unset($product_data['tags']);
        }

        unset($product_data['upsell_ids']);
        unset($product_data['cross_sell_ids']);
        unset($product_data['grouped_products']);

        $media_data = get_post_meta($mainsite_product_id, '_mipl_wc_sync_site_reference_media_details', true);
        $saved_media_data = array();
        if (!empty($media_data)) {
            $saved_media_data = json_decode($media_data);
        }

        // new image code
        if (!empty($product_data['images'])) {
            if (in_array("images", $sync_setting)) {

                $images_ids = array_column($product_data['images'], 'id');

                $diff_media = array_diff_assoc($images_ids, $saved_media_data);

                if (empty($diff_media) && sizeof($images_ids) === sizeof($saved_media_data)) {

                    if (sizeof($images_ids) === 1 && sizeof($saved_media_data) === 1) {
                        $this->media_array = $images_ids;
                        $site_url = rtrim($subsite_url, '/');
                        $request_saved_time = mipl_wc_sync_fetch_saved_request_timeout();
                        $product_json_response = wp_remote_get($site_url . '/wp-json/wp/v2/product/' . $subsite_product_id, array('timeout' => $request_saved_time, 'sslverify' => false));
                        $media_response = wp_remote_retrieve_body($product_json_response);

                        $site_product_image_id = '';
                        if (!is_wp_error($media_response)) {
                            $media_data = json_decode($media_response, true);
                            if (isset($media_data['featured_media']) && !empty($media_data['featured_media'])) {
                                $site_product_image_id = $media_data['featured_media'];
                            }
                        }

                        $image_data = $product_data['images'][0];
                        $image_id = $image_data['id'];

                        $featured_image = array();
                        if ($site_product_image_id == $image_id) {
                            unset($product_data['images'][0]);
                            $featured_image[] = ['src' => $image_data['src']];
                        } else {
                            $upload_url = wp_upload_dir();
                            $upload_url = $upload_url['baseurl'];
                            $placeholder_image = $upload_url . '/' . 'woocommerce-placeholder.png';
                            $featured_image[] = ['src' => $placeholder_image];
                        }

                        $image_gallary_src = array();
                        foreach ($product_data['images'] as $gallary_image) {
                            $image_gallary_src[]['src'] = $gallary_image['src'];
                        }

                        $product_data['images'] = array_merge($featured_image, $image_gallary_src);
                    } else {
                        $this->media_array = array();
                        unset($product_data['images']);
                    }
                } else {

                    $this->media_array = $images_ids;
                    $site_url = rtrim($subsite_url, '/');
                    $request_saved_time = mipl_wc_sync_fetch_saved_request_timeout();
                    $product_json_response = wp_remote_get($site_url . '/wp-json/wp/v2/product/' . $subsite_product_id, array('timeout' => $request_saved_time, 'sslverify' => false));
                    $media_response = wp_remote_retrieve_body($product_json_response);

                    $site_product_image_id = '';
                    if (!is_wp_error($media_response)) {
                        $media_data = json_decode($media_response, true);
                        if (isset($media_data['featured_media']) && !empty($media_data['featured_media'])) {
                            $site_product_image_id = $media_data['featured_media'];
                        }
                    }

                    $image_data = $product_data['images'][0];
                    $image_id = $image_data['id'];

                    $featured_image = array();
                    if ($site_product_image_id == $image_id) {
                        unset($product_data['images'][0]);
                        $featured_image[] = ['src' => $image_data['src']];
                    } else {
                        $upload_url = wp_upload_dir();
                        $upload_url = $upload_url['baseurl'];
                        $placeholder_image = $upload_url . '/' . 'woocommerce-placeholder.png';
                        $featured_image[] = ['src' => $placeholder_image];
                    }

                    $image_gallary_src = array();
                    foreach ($product_data['images'] as $gallary_image) {
                        $image_gallary_src[]['src'] = $gallary_image['src'];
                    }

                    $product_data['images'] = array_merge($featured_image, $image_gallary_src);
                }
            } else {
                unset($product_data['images']);
            }
        } else {

            $product_data['images'] = array();
            if (!empty($saved_media_data)) {
                update_post_meta($mainsite_product_id, '_mipl_wc_sync_reference_media_details', wp_json_encode($product_data['images']));
            }
        }

        $product_data['sku'] = apply_filters('mipl_wc_sync_apply_sku_s2m',$product_data['sku']);

        $matched_product_id = "";

        if (!empty($product_data['sku'])) {

            $matched_sku_product = wc_get_product_id_by_sku( $product_data['sku'] );
            if(!empty($matched_sku_product)){
                $matched_product_id = $matched_sku_product;
            }
        }

        if (empty($matched_product_id) && !empty($product_data['slug'])) {

            $matched_slug_data = get_page_by_path( $product_data['slug'], OBJECT, 'product' );
            if(!empty($matched_slug_data)){
                $matched_product = $matched_slug_data;
                $matched_product_id = $matched_product->ID;
            }
    
        }

        $reference_details = get_post_meta($mainsite_product_id, '_mipl_wc_sync_reference_details', true);
        
        $variation_data = $product_data['variations'];

        unset($product_data['id']);
        unset($product_data['variations']);

        if (!empty($reference_details)) {

            $reference_data = json_decode($reference_details,true);
            foreach ($reference_data as $meta_value) {

                $ref_info = $meta_value;
                if ($ref_info['status'] == 'synced') {

                    $product_response = mipl_wc_json_update_item("products/".$mainsite_product_id,$product_data);

                    if(!empty($product_response) && !empty($product_response['status']) && $product_response['status'] == 'success'){
                        $updated_product_response = $product_response['data'];
                        if(!empty($updated_product_response)){

                            $mainsite_synced_id = $updated_product_response['id'];
        
                            $status = "Success";
                            $message = "Update product sync completed! Product Name: " . $product_data['name'];

                        }
                    }else{
                        $status = "Failed";
                        $message = "Update product sync incompleted! " . $product_response['error_message'];
                    }

                }
            }
        } else {

            if (empty($matched_product_id)) {

                $product_response = mipl_wc_json_create_item("products",$product_data);
                if(!empty($product_response) && !empty($product_response['status']) && $product_response['status'] == 'success'){
                    $created_product_response = $product_response['data'];
                    if(!empty($created_product_response)){

                        $mainsite_synced_id = $created_product_response['id'];
                        update_post_meta($mainsite_synced_id, '_mipl_wc_sync_product_first_created_site', sanitize_text_field("subsite"));

                        $status = "Success";
                        $message = "Create product sync completed! Product Name: " . $product_data['name'];
                    }
                }else{
                    $status = "Failed";
                    $message = "Create product sync incompleted! " . $product_response['error_message'];
                }
            } else {
        
                $product_response = mipl_wc_json_update_item("products/".$matched_product_id,$product_data);

                if(!empty($product_response) && !empty($product_response['status']) && $product_response['status'] == 'success'){
                    $updated_product_response = $product_response['data'];
                    if(!empty($updated_product_response)){

                        $mainsite_synced_id = $updated_product_response['id'];

                        $status = "Success";
                        $message = "Update product sync completed! Product Name: " . $product_data['name'];

                    }
                }else{
                    $status = "Failed";
                    $message = "Update product sync incompleted!" . $product_response['error_message'];
                }

            }
        }

        $csv_array = [
            'time' => current_time('Y-m-d h:i:s'),
            'type' => 'Product',
            'id' => $mainsite_synced_id,
            'reference-id' => $subsite_product_id,
            'site-from' => 'Subsite',
            'site-to' => 'Mainsite',
            'message' => $message,
            'status' => $status,
        ];
        
        if (!empty($csv_array)) {
            mipl_wc_sync_save_log($csv_array);
        }

        if(empty($mainsite_synced_id)){
            return false;
        }

        update_post_meta($mainsite_synced_id, '_mipl_wc_sync_ref_product_id', sanitize_text_field($subsite_product_id));
        update_post_meta($mainsite_synced_id, '_mipl_wc_sync_product_subsite', sanitize_text_field('Subsite'));
        update_post_meta($mainsite_synced_id, '_mipl_wc_sync_product_reference_id', sanitize_text_field($subsite_product_id));
        $saving_product[$subsite_product_id . '_' . 'subsite'] = array('id' => $subsite_product_id, 'site' => 'subsite', 'status' => 'synced');
        update_post_meta($mainsite_synced_id, '_mipl_wc_sync_reference_details', wp_json_encode($saving_product));
        update_post_meta($mainsite_synced_id, '_mipl_wc_sync_reference_media_details', wp_json_encode($this->media_array));

        // set_variations_subsite_to_mainsite
        $this->set_variations_subsite_to_mainsite($mainsite_synced_id, $subsite_product_id, $variation_data);
        
        return $mainsite_synced_id;
    
    }

    //Set shipping classes
    function get_shipping_classes($site, $data) {

        if (empty($data['shipping_class'])) {
            return array('shipping_class_id' => '', 'shipping_class' => '');
        }

        $shipping_class_data = mipl_wc_json_get_items("shipping/classes",['slug'=>$data['shipping_class']]);

        if (!empty($shipping_class_data) && !empty($shipping_class_data['status']) && $shipping_class_data['status']=='success') {

            $shipping_class = $shipping_class_data['data'];

            if(!empty($shipping_class)){

                $shipping_id = $shipping_class[0]['id'];

                $shipping_ref_id = get_term_meta($shipping_id, '_mipl_wc_sync_ref_shipping_id', true);

                if (!empty($shipping_ref_id)) {
                    return array('shipping_class_id' => $shipping_ref_id, 'shipping_class' => $data['shipping_class']);
                } else {

                    $subsite_shipping_class = array();

                    $search = array('slug' => $data['shipping_class']);

                    try {
                        $subsite_shipping_class = $this->fetch_client("subsite")->get('products/shipping_classes', $search);
                    } catch (\Throwable $e) {
                        $this->error[] = mipl_wc_sync_get_error_message($e);
                    }

                    if (empty($subsite_shipping_class)) {

                        $shipping_class = (array) $shipping_class[0];
                        unset($shipping_class['id']);

                        try {
                            $create_shipping_response = $this->fetch_client("subsite")->post('products/shipping_classes', $shipping_class);
                            update_term_meta($shipping_id, '_mipl_wc_sync_ref_shipping_id', $create_shipping_response->id);
                        } catch (\Throwable $e) {
                            $this->error[] = mipl_wc_sync_get_error_message($e);
                        }

                        $shipping_ref_id = "";
                        $shipping_class = "";
                        if (!empty($create_shipping_response)) {
                            $shipping_ref_id = $create_shipping_response->id;
                            $shipping_class= $create_shipping_response->slug;
                        }

                        if (empty($this->error)) {
                            $status = "Success";
                            $message = "Product Shipping Class Sync Completed!";
                        } else {
                            $status = "Failed";
                            $message = "Product Shipping Class Sync Incompleted!";
                        }

                        $csv_array = [
                            'time' => current_time('Y-m-d h:i:s'),
                            'type' => 'Product Shipping',
                            'id' => $shipping_id,
                            'reference-id' => $shipping_ref_id,
                            'site-from' => 'Mainsite',
                            'site-to' => 'Subsite',
                            'message' => $message,
                            'status' => $status,
                        ];

                        if (!empty($csv_array)) {
                            mipl_wc_sync_save_log($csv_array);
                        }

                        return array('shipping_class_id' => $shipping_ref_id, 'shipping_class' => $shipping_class);

                    } else {

                        if(isset($subsite_shipping_class[0])){
                             
                            $subsite_shipping_data = $subsite_shipping_class[0];

                            update_term_meta($shipping_id, '_mipl_wc_sync_ref_shipping_id', $subsite_shipping_data->id);
    
                            return array('shipping_class_id' => $subsite_shipping_data->id, 'shipping_class' => $subsite_shipping_data->slug);
                        }else{
                            return array('shipping_class_id' => '', 'shipping_class' => '');
                        }
                        
                    }
                }
            }
        }

        return array('shipping_class_id' => '', 'shipping_class' => '');

    }

    // Set product stock subsite to mainsite
    function set_product_stock($site, $products_id) {

        $meta_key = '_mipl_wc_sync_product_reference_id';
        $meta_value = $products_id;

        $product_ref_id = mipl_wc_sync_get_post_meta($meta_key, $meta_value);

        if(empty($product_ref_id)){ return false; }

        $mainsite_product = mipl_wc_json_get_item("products/".$product_ref_id);

        if(!empty($mainsite_product) && $mainsite_product['status'] == 'success'){
            $mainsite_product = $mainsite_product['data'];
            $main_stock_qut = $mainsite_product['stock_quantity'];
        }


        try {

            $products = $this->fetch_product($site, $products_id, array());
            $products = (array) $products;

            if($products['stock_quantity'] == NULL){
                return false;
            }

            $stock_data = array('manage_stock'=>$products['manage_stock'],'stock_quantity' => $products['stock_quantity']);
            
            $product_response = mipl_wc_json_update_item("products/".$product_ref_id,$stock_data);
            
            if (!empty($product_response) && !empty($product_response['status'] && $product_response['status']=="success")) {

                update_post_meta($product_ref_id, '_mipl_wc_sync_order_stock_status', 'yes');
                
                $status = "Success";
                $message = "Product Stock Sync Completed!";
            } else {
                $status = "Failed";
                $message = "Product Stock Sync Incompleted!".$product_response['error_message'];
            }

            $csv_array = [
                'time' => current_time('Y-m-d h:i:s'),
                'type' => 'Product',
                'id' => $product_ref_id,
                'reference-id' => $products_id,
                'site-from' => 'Subsite',
                'site-to' => 'Mainsite',
                'message' => $message,
                'status' => $status,
            ];
    
            if (!empty($csv_array)) {
                mipl_wc_sync_save_log($csv_array);
            }

        } catch (\Throwable $e) {
            $this->error[] = mipl_wc_sync_get_error_message($e);
        }

    }

    // Get variation id for update stock
    function fetch_varition_for_stock($site, $varition_for_change, $data) {

        $varitions = $data->variations;
        $main_product_id = $data->id;
        $main_varitions = array();

        foreach ($varitions as $key => $value) {
            try {
                $varition = $this->fetch_client($site)->get("products/$main_product_id/variations/$value");
            } catch (\Throwable $e) {
                $this->error[] = mipl_wc_sync_get_error_message($e);
                continue;
            }
            $attr_key = '';
            foreach ($varition->attributes as $key1 => $value1) {
                $attr_key .= $value1->name . $value1->option;
            }
            $main_varitions[$attr_key] = $varition;
        }

        foreach ($varition_for_change as $key => $value) {
            if (isset($main_varitions[$key])) {
                return $main_varitions[$key]->id;
            }
        }
        return false;
    }

    
    // Set variation 
    function set_variations($main_pro_id, $site_pro_id, $variations) {

        $sync_setting = mipl_wc_sync_product_sync_setting();

        if (!in_array("variations", $sync_setting)) {
            return false;
        }

        $saved_variation = get_post_meta($main_pro_id, '_mipl_wc_sync_variations_details', true);
        $varitaions_details = array();
        if (!empty($saved_variation)) {
            $varitaions_details = json_decode($saved_variation, true);
        }

        $sub_prod_var = array();

        if(!empty($site_pro_id)){
            try{

                $sub_prod = $this->fetch_client('subsite')->get("products/$site_pro_id");

                if(!empty($sub_prod)){
                    $sub_prod_var = $sub_prod->variations;
                }
            } catch (\Throwable $e) {
                 
                $message = mipl_wc_sync_get_error_message($e);
    
                mipl_wc_sync_save_log([
                    'time' => current_time('Y-m-d h:i:s'),
                    'type' => 'Product Variations',
                    'id' => '',
                    'reference-id' => '',
                    'site-from' => 'Mainsite',
                    'site-to' => 'Subsite',
                    'message' => $message,
                    'status' => 'Failed',
                ]);
    
                return false;
            }
        }

        $new_main_site_var = [];
        $update_sub_site_var = [];
        foreach ($variations as $variation_id) {
            if( isset($varitaions_details[$variation_id]) ){
                $var_ref_id = $varitaions_details[$variation_id];
                if( in_array($var_ref_id,$sub_prod_var) ){
                    $update_sub_site_var[$variation_id] = $var_ref_id;
                }else{
                    $new_main_site_var[] = $variation_id;
                }
            }else{
                $new_main_site_var[] = $variation_id;
            }
        }
        $sub_site_del_var = array_diff($sub_prod_var, $update_sub_site_var);

        $variations_data = array();

        if(!empty($variations)){

            foreach ($variations as $variation_id) {
    
                $variation = mipl_wc_json_get_item("products/$main_pro_id/variations/$variation_id", ['product_id'=>$main_pro_id,'id'=>$variation_id]);
    
                if(!empty($variation) && !empty($variation['status']) && $variation['status'] =='error'){
                    continue;
                }
    
                $variation = $variation['data'];
                if(empty($variation)) { continue; }
                
                if(isset($variation['sku'])){
                    $variation['sku'] = apply_filters('mipl_wc_sync_apply_sku_m2s',$variation['sku']);
                }
    
                if(!empty($variation) && !in_array('price',$sync_setting)){
                    unset($variation['regular_price']);
                    unset($variation['sale_price']);
                }
    
                if(!empty($variation) && !in_array('stock',$sync_setting)){
                    unset($variation['stock_quantity']);
                }
    
                unset($variation['id']);
    
                $var_thumbnail = wp_get_attachment_image_src(get_post_thumbnail_id($variation_id), 'full');
    
                $imgs = array();
                if (!empty($var_thumbnail)) {
                    $imgs['src'] = $var_thumbnail[0];
                }
    
                $variation['image'] = $imgs;
    
                if (!in_array("images", $sync_setting)) {
                    unset($variation['image']);
                }
    
                if ($variation['manage_stock'] == 'parent' && $variation['manage_stock'] !== true || $variation['manage_stock'] === false) {
                    $variation['manage_stock'] = false;
                } else {
                    $variation['manage_stock'] = true;
                }
                
                $updated_attribute = array();
                if(isset($variation['attributes']) && !empty($variation['attributes'])){
                    $attribute_data = $variation['attributes'];
                    foreach($attribute_data as $attribute_value){
                        unset($attribute_value['id']);
                        $updated_attribute[]=$attribute_value;
                    }
                }
    
                $variation['attributes'] = $updated_attribute;

                $variations_data[$variation_id] = $variation;

            }
        }


        $batch = [];

        $main_sub_ref = [];
        foreach($new_main_site_var as $id){
            $variations_data[$id]['meta_data'][] = ['key'=>'_mipl_sync_main_id','value'=>$id];
            $main_sub_ref[$id] = null;
            $batch['create'][] = $variations_data[$id];
        }

        foreach($update_sub_site_var as $id=>$sub_var_id){
            $variations_data[$id]['product_id']=$site_pro_id;
            $variations_data[$id]['id']=$sub_var_id;
            $variations_data[$id]['meta_data'][] = ['key'=>'_mipl_sync_main_id','value'=>$id];
            $main_sub_ref[$id] = $sub_var_id;
            $batch['update'][] = $variations_data[$id];
        }

        foreach($sub_site_del_var as $id){
            $batch['delete'][] = $id;
        }

        $variation_response = array();

        try{

            $variation_response = $this->fetch_client('subsite')->post('products/'.$site_pro_id.'/variations/batch', $batch);

        } catch (\Throwable $e) {
            
            $message = mipl_wc_sync_get_error_message($e);

            mipl_wc_sync_save_log([
                'time' => current_time('Y-m-d h:i:s'),
                'type' => 'Product Variations',
                'id' => '',
                'reference-id' => '',
                'site-from' => 'Mainsite',
                'site-to' => 'Subsite',
                'message' => $message,
                'status' => 'Failed',
            ]);

        }

        $variation_response = json_decode(wp_json_encode($variation_response), true);
        
        if(isset($variation_response['create'])){
        foreach($variation_response['create'] as $prod_obj){

            $prod_meta_data = $prod_obj['meta_data'];
            $prod_var_main_id = '';
            foreach($prod_meta_data as $meta_data){
                if($meta_data['key'] =='_mipl_sync_main_id'){
                    $prod_var_main_id = $meta_data['value'];
                    $main_sub_ref[ $prod_var_main_id ] = $prod_obj['id'];
                    update_post_meta($prod_var_main_id, '_mipl_wc_sync_variation_ref_id', $prod_obj['id']);
                }
            }

            mipl_wc_sync_save_log([
                'time' => current_time('Y-m-d h:i:s'),
                'type' => 'Product Variation',
                'id' => $prod_var_main_id,
                'reference-id' => $prod_obj['id'],
                'site-from' => 'Mainsite',
                'site-to' => 'Subsite',
                'message' => 'Create product variation sync completed!',
                'status' => 'Success',
            ]);

        }
        }

        if(isset($variation_response['update'])){
        foreach($variation_response['update'] as $prod_obj){

            $prod_meta_data = $prod_obj['meta_data'];
            $prod_var_main_id = '';
            foreach($prod_meta_data as $meta_data){
                if($meta_data['key'] =='_mipl_sync_main_id'){
                    $prod_var_main_id = $meta_data['value'];
                    update_post_meta($prod_var_main_id, '_mipl_wc_sync_variation_ref_id', $prod_obj['id']);
                }
            }

            mipl_wc_sync_save_log([
                'time' => current_time('Y-m-d h:i:s'),
                'type' => 'Product Variation',
                'id' => $prod_var_main_id,
                'reference-id' => $prod_obj['id'],
                'site-from' => 'Mainsite',
                'site-to' => 'Subsite',
                'message' => 'Update product variation sync completed!',
                'status' => 'Success',
            ]);

        }
        }
       
        if(isset($variation_response['delete'])){
        foreach($variation_response['delete'] as $prod_obj){

            $prod_meta_data = $prod_obj['meta_data'];
            $prod_var_main_id = '';
            foreach($prod_meta_data as $meta_data){
                if($meta_data['key'] =='_mipl_sync_main_id'){
                    $prod_var_main_id = $meta_data['value'];
                }
            }

            mipl_wc_sync_save_log([
                'time' => current_time('Y-m-d h:i:s'),
                'type' => 'Product Variation',
                'id' => $prod_var_main_id,
                'reference-id' => $prod_obj['id'],
                'site-from' => 'Mainsite',
                'site-to' => 'Subsite',
                'message' => 'Delete product variation sync completed!',
                'status' => 'Success',
            ]);

        }     
        }

        update_post_meta($main_pro_id, '_mipl_wc_sync_variations_details', wp_json_encode($main_sub_ref));

    }


    // Added Sync product in new product editor
    function add_sync_product_btn_in_bck() {
        ?>
        <script type="text/javascript">
            jQuery(document).ready(function () {

                var url = document.location.href;
                let result = url.includes("add-product");

                if (!result) {

                    jQuery(".woocommerce-product-header").before('<button type="button" class="components-button woocommerce-button-with-dropdown-menu__main-button is-primary mipl_product_sync_bck">Sync Product</button>');

                }
            });
        </script>
        <?php
    }

    // Added Sync product in new product editor
    function product_sync_new_product_ed() {

        $product_id = filter_input(INPUT_GET, 'product_id', FILTER_SANITIZE_NUMBER_INT);

        if (empty($product_id)) {
            return false;
        }

        $this->common_func_product_sync($product_id);

        echo wp_json_encode(['status' => 'success', 'success_message' => __('Product sync completed',"mipl-wc-multisite-sync")]);
        die();
    }

    // Get variation stock count
    function fetch_varition_stock_count($site, $varition_for_change, $data) {

        $varitions = $data->variations;
        $main_product_id = $data->id;
        $main_varitions = array();

        foreach ($varitions as $key => $value) {
            try {
                $varition = $this->fetch_client($site)->get("products/$main_product_id/variations/$value");
            } catch (\Throwable $e) {
                $this->error[] = mipl_wc_sync_get_error_message($e);
            }
        }

        if (isset($varition->stock_quantity)) {
            return $varition->stock_quantity;
        }

        return false;
    }

    // Set variations stock subsite to mainsite
    function set_variations_stock($site, $products_id, $variation_id) {

        if (empty($variation_id)) {
            return false;
        }

        if (empty($products_id)) {
            return false;
        }

        $meta_key = '_mipl_wc_sync_product_reference_id';
        $meta_value = $products_id;

        $main_product_ref_id = mipl_wc_sync_get_post_meta($meta_key, $meta_value);

        if(empty($main_product_ref_id)){ return false; }
        
        $var_ref_details = get_post_meta($main_product_ref_id,'_mipl_wc_sync_variations_details',true);

        $variation_data = array();
        if(!empty($var_ref_details)){
            $variation_data = json_decode($var_ref_details, true);
        }

        $main_site_var_id = array_search($variation_id, $variation_data);

        if(!empty($main_site_var_id)){

            try {
                $subsite_variation = $this->fetch_client("subsite")->get("products/$products_id/variations/$variation_id");
            } catch (\Throwable $e) {
                $this->error[] = mipl_wc_sync_get_error_message($e);
            }

            if(empty($subsite_variation)){
                return false;
            }

            $variation = (array) $subsite_variation;

            $stock_quantity = $variation['stock_quantity'];
            $updated_data = array('stock_quantity' => $stock_quantity);

            $updated_data['product_id']=$main_product_ref_id;
            $updated_data['id']=$main_site_var_id;

            $variation_response = mipl_wc_json_update_item('products/' . $main_product_ref_id . '/variations/'.$main_site_var_id,$updated_data);

            if(!empty($variation_response) && !empty($variation_response['status']) && $variation_response['status']=='success'){

                update_post_meta($main_site_var_id, '_mipl_wc_sync_order_stock_status', 'yes');

                $status = "Success";
                $message = "Stock updated!";
            } else {
                $status = "Failed";
                $message = "Stock update failed!";
            }

            $csv_array = [
                'time' => current_time('Y-m-d h:i:s'),
                'type' => 'Product Variation',
                'id' => $main_site_var_id,
                'reference-id' => $variation_id,
                'site-from' => 'Subsite',
                'site-to' => 'Mainsite',
                'message' => $message,
                'status' => $status,
            ];

            if (!empty($csv_array)) {
                mipl_wc_sync_save_log($csv_array);
            }

        }
    }

    // Sync stock
    function sync_stock($main_product) {

        $sync_settings = mipl_wc_sync_product_sync_setting();
    
        if (!in_array("stock", $sync_settings)) {

            mipl_wc_sync_option_add_notice('error','Enable product stock sync from synchronization settings');
            echo wp_json_encode(['status' => 'Failed', 'error_message' => __('Enable product stock sync from synchronization settings',"mipl-wc-multisite-sync")]);
            die();
            
        }

        $main_product_id = $main_product['id'];
        $stock_quantity = $main_product['stock_quantity'];

        if (empty($main_product_id)) {
            return false;
        }

        $product_ref_id = get_post_meta($main_product_id, '_mipl_wc_sync_product_reference_id', true);

        if(empty($product_ref_id)){
            return false;
        }
        
        try{
            $search = array('slug' => $main_product['slug']);
            $site_product = $this->fetch_product('subsite', '', $search);
        }catch (\Throwable $e) {
            $this->error[] = mipl_wc_sync_get_error_message($e);
        }

        $stock_data = array('stock_quantity' => $stock_quantity, 'manage_stock' => $main_product['manage_stock']);

        if ($stock_quantity !== NULL) {
            try {

                $result = $this->fetch_client('subsite')->put('products/' . $product_ref_id, $stock_data);

                $existing_stock = 0;
                if (isset($site_product[0]->stock_quantity)) {
                    $existing_stock = $site_product[0]->stock_quantity;
                }

                if (empty($this->error)) {
                    $status = "Success";
                    $message = "Product stock sync completed! Existing stock: " . $existing_stock . " New stock: " . $stock_quantity;
                } else {
                    $status = "Failed";
                    $message = "Product stock sync incompleted!";
                }

                $csv_array = [
                    'time' => current_time('Y-m-d h:i:s'),
                    'type' => 'Product',
                    'id' => $main_product_id,
                    'reference-id' => $result->id,
                    'site-from' => 'Mainsite',
                    'site-to' => 'Subsite',
                    'message' => $message,
                    'status' => $status,
                ];

                if (!empty($csv_array)) {
                    mipl_wc_sync_save_log($csv_array);
                }
            } catch (\Throwable $e) {
                $this->error[] = mipl_wc_sync_get_error_message($e);
            }
        }

        $site_variation_id = "";
        $var_ref_details = get_post_meta($main_product_id,'_mipl_wc_sync_variations_details',true);

        $variation_data = array();
        if(!empty($var_ref_details)){
            $variation_data = json_decode($var_ref_details, true);
        }

        if (!empty($main_product['variations']) && is_array($main_product['variations'])) {

            foreach ($main_product['variations'] as $key => $variation_id) {

                $variation = mipl_wc_json_get_item("products/$main_product_id/variations/$variation_id", ['product_id'=>$main_product_id,'id'=>$variation_id]);

                if(!empty($variation) && !empty($variation['status']) && $variation['status'] =='error'){
                    continue;
                }

                $variation = $variation['data'];

                if(empty($variation)) { continue; }

                $var_stock_quantity = $variation['stock_quantity'];

                $update = array('manage_stock' => $variation['manage_stock'], 'stock_quantity' => $var_stock_quantity);

                $variation_ref_id = "";
                if(isset($variation_data[$variation_id])){
                    $variation_ref_id = $variation_data[$variation_id];

                    if(!empty($variation_ref_id)){

                        try {
                            $result = $this->fetch_client('subsite')->put('products/' . $product_ref_id . '/variations/' . $variation_ref_id, $update);
                        }catch (\Throwable $e) {
                            $this->error[] = mipl_wc_sync_get_error_message($e);
                        }

                        if (empty($this->error)) {
                            $status = "Success";
                            $message = "Product variation stock sync completed!";
                        } else {
                            $status = "Failed";
                            $message = "Product variation stock sync incompleted!";
                        }

                        $csv_array = [
                            'time' => current_time('Y-m-d h:i:s'),
                            'type' => 'Product Variation',
                            'id' => $variation_id,
                            'reference-id' => $variation_ref_id,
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

        if ($result) {
            mipl_wc_sync_option_add_notice('success','Product stock updated.');
            
            echo wp_json_encode(['status' => 'success', 'success_message' => __('Product stock updated',"mipl-wc-multisite-sync")]);
            die();
        } else {
            mipl_wc_sync_option_add_notice('error','Product stock not updated.');

            echo wp_json_encode(['status' => 'Failed', 'error_message' => __('Product stock not updated',"mipl-wc-multisite-sync")]);
            die();
        }
    }


    // Sync all product information
    function product_sync() {

        $product_id = filter_input(INPUT_GET, 'sync_product', FILTER_DEFAULT);

        if (empty($product_id)) {
            return false;
        }

        $this->common_func_product_sync($product_id);
        
        update_post_meta($product_id, '_mipl_wc_sync_updated_product_save', 'yes');

        if (empty($this->error)) {

            mipl_wc_sync_option_add_notice('success','Product sync completed!');
            echo wp_json_encode(['status' => 'success', 'success_message' => __('Product sync completed',"mipl-wc-multisite-sync")]);
        } else {

            //mipl_wc_sync_option_add_notice('error',$this->error);
            //echo wp_json_encode(['status' => 'error', 'error_message' => $this->error]);
        }

        die();
    }

    
    //
    function sync_meta_data($product_custom_meta){
          
        $update_product_meta_data = [];

        if(!empty($product_custom_meta)){

            $exculde_meta_keys = mipl_wc_sync_get_sync_setting("product_sync_exclude_meta_keys");

            if(empty($exculde_meta_keys)){
                $exculde_meta_keys = array();
            }

            foreach($product_custom_meta as $meta_data){
                
                $products_meta_data = $meta_data->get_data();

                if (strpos($products_meta_data['key'], '_mipl_wc_sync') !== false) {
                    continue;
                }

                if(!in_array($products_meta_data['key'],$exculde_meta_keys)) {

                    unset($products_meta_data['id']);
                    $update_product_meta_data[] = $products_meta_data;
                }

            }

        }

        return $update_product_meta_data;

    }

    //
    function sync_meta_data_sub_to_main($product_custom_meta){
          
        $update_product_meta_data = [];

        if(!empty($product_custom_meta)){

            $exculde_meta_keys = mipl_wc_sync_get_sync_setting("product_sync_exclude_meta_keys");

            if(empty($exculde_meta_keys)){
                $exculde_meta_keys = array();
            }

            foreach($product_custom_meta as $products_meta_data){

                if (strpos($products_meta_data['key'], '_mipl_wc_sync') !== false) {
                    continue;
                }

                if(!in_array($products_meta_data['key'],$exculde_meta_keys)) {

                    unset($products_meta_data['id']);
                    $update_product_meta_data[] = $products_meta_data;
                }
            }

        }

        return $update_product_meta_data;

    }


    // Common function for product sync
    function common_func_product_sync($product_id) {

        $product_sync_settings = mipl_wc_sync_get_sync_setting("product_sync_main_to_sub");
       
        if($product_sync_settings != '1'){

            $sync_url = admin_url('/').'admin.php?page=mipl-wc-sync-settings';

            mipl_wc_sync_option_add_notice('error','Kindly enable the product sync setting, as it is not being synced properly <a target="_blank" href="'.$sync_url.'">Click Here</a>');
  
            echo wp_json_encode(['status' => 'error', 'error_message' => 'Kindly enable the product sync setting, as it is not being synced properly <a target="_blank" href="'.$sync_url.'">Click Here</a>',"mipl-wc-multisite-sync"]);

            die();
        }

        if (!$product_id) {
            return false;
        }
        
        $product_response = mipl_wc_json_get_item("products/".$product_id);

        if (!empty($product_response) && !empty($product_response['status']) && $product_response['status'] == 'error') {
            return false;
        }

        $products = $product_response['data'];
           
        if(empty($products)){
            return false;
        }

        if ($products['status'] == 'auto-draft') {
            echo wp_json_encode(['status' => 'error', 'error_message' => __('Product sync incompleted',"mipl-wc-multisite-sync")]);
            die();
        }

        try {

            $stock_sync = filter_input(INPUT_GET, 'sync_stock_only', FILTER_DEFAULT);
            
            if (isset($stock_sync)) {
                $this->sync_stock($products);
                update_post_meta($product_id, '_mipl_wc_sync_updated_product_save', 'yes');
                return false;
            }

            $downloads = array();
            if (!empty($products['downloads'])) {
                foreach ($products['downloads'] as $downloads_data) {
                    unset($downloads_data['id']);
                    $downloads[] = $downloads_data;
                }

                $products['downloads'] = $downloads;
            }
            
            $shipping_class = $this->get_shipping_classes('subsite', $products);

            if (!empty($shipping_class)) {
                $products['shipping_class'] = $shipping_class['shipping_class'];
                $products['shipping_class_id'] = $shipping_class['shipping_class_id'];
            }

            $products['tags'] = $this->set_tags('subsite', $products);
            $products['meta_data'] = $this->sync_meta_data($products['meta_data']);

            $sync_setting = mipl_wc_sync_product_sync_setting();

            if(!in_array('description',$sync_setting)){
                unset($products['description']);
            }

            if(!in_array('short_description',$sync_setting)){
                unset($products['short_description']);
            }

            if(in_array('attributes',$sync_setting)){
                $products['attributes'] = $this->set_attributes('subsite', $products);
            }else{
                unset($products['attributes']);
            }

            if(in_array('categories',$sync_setting)){
                $products['categories'] = $this->set_categories('subsite', $products);
            }else{
                unset($products['categories']);
            }

            if(in_array('brands',$sync_setting)){
                $products['brands'] = $this->get_brands($products['brands']);
            }else{
                unset($products['brands']);
            }

            if(!empty($products) && !in_array('price',$sync_setting)){
                unset($products['regular_price']);
                unset($products['sale_price']);
            }

            if(!empty($products) && !in_array('stock',$sync_setting)){
                unset($products['stock_quantity']);
            }
    
            if(!empty($products) && !in_array("tags",$sync_setting)){
                unset($products['tags']);
            }

            if (in_array("upsells", $sync_setting)) {
                if (!empty($products['upsell_ids'])) {

                    $upsell_ids = array();
                    foreach ($products['upsell_ids'] as $key => $value) {

                        $ref_upsell_ids = get_post_meta($value, '_mipl_wc_sync_product_reference_id', true);
                        $ref_var_upsell_ids = get_post_meta($value, '_mipl_wc_sync_variation_ref_id', true);

                        if (!empty($ref_upsell_ids)) {
                            $upsell_ids[] = $ref_upsell_ids;
                        } elseif (!empty($ref_var_upsell_ids)) {
                            $upsell_ids[] = $ref_var_upsell_ids;
                        }

                        $products['upsell_ids'] = $upsell_ids;
                    }
                }
            } else {
                unset($products['upsell_ids']);
            }

            if (in_array("crosssells", $sync_setting)) {
                if (!empty($products['cross_sell_ids'])) {
                
                    $cross_sell_ids = array();
                    foreach ($products['cross_sell_ids'] as $key => $value) {

                        $ref_cross_id = get_post_meta($value, '_mipl_wc_sync_product_reference_id', true);
                        $ref_var_cross_ids = get_post_meta($value, '_mipl_wc_sync_variation_ref_id', true);
                        if (!empty($ref_cross_id)) {
                            $cross_sell_ids[] = $ref_cross_id;
                        } elseif (!empty($ref_var_cross_ids)) {
                            $cross_sell_ids[] = $ref_var_cross_ids;
                        }

                        $products['cross_sell_ids'] = $cross_sell_ids;
                    } 
                }
            }else {
                unset($products['cross_sell_ids']);
            }

            if (!empty($products['grouped_products'])) {
                $grouped_products = array();
                foreach ($products['grouped_products'] as $grouped_key => $grouped_value) {
                    $ref_grouped_id = get_post_meta($grouped_value, '_mipl_wc_sync_product_reference_id', true);
                    $ref_var_group_id = get_post_meta($grouped_value, '_mipl_wc_sync_variation_ref_id', true);
                    if (!empty($ref_grouped_id)) {
                        $grouped_products[] = $ref_grouped_id;
                    } elseif (!empty($ref_var_group_id)) {
                        $grouped_products[] = $ref_var_group_id;
                    }
                    $products['grouped_products'] = $grouped_products;
                }
            }

            $media_data = get_post_meta($product_id, '_mipl_wc_sync_reference_media_details', true);
            $saved_media_data = array();
            if (!empty($media_data)) {
                $saved_media_data = json_decode($media_data);
            }

            if (!empty($products['images'])) {
                if (in_array("images", $sync_setting)) {

                    $images_ids = array_column($products['images'], 'id');

                    $diff_media = array_diff_assoc($images_ids, $saved_media_data);

                    if (empty($diff_media) && sizeof($images_ids) === sizeof($saved_media_data)) {

                        if (sizeof($images_ids) === 1 && sizeof($saved_media_data) === 1) {
                            $this->media_array = $images_ids;
                            $image = wp_get_attachment_image_src(get_post_thumbnail_id($product_id), 'full');

                            $featured_image = array();
                            if ($image == true) {
                                $featured_image[] = ['src' => $image[0]];
                            } else {
                                $upload_url = wp_upload_dir();
                                $upload_url = $upload_url['baseurl'];
                                $placeholder_image = $upload_url . '/' . 'woocommerce-placeholder.png';

                                $featured_image[] = ['src' => $placeholder_image];
                            }

                            $gallary_image = new \WC_product($product_id);

                            $attachment_ids = $gallary_image->get_gallery_image_ids();

                            $image_gallary_src = array();
                            foreach ($attachment_ids as $attachment_id) {
                                if (!empty($attachment_id)) {
                                    $img = wp_get_attachment_url($attachment_id);
                                    $image_gallary_src[]['src'] = $img;
                                }
                            }

                            $products['images'] = array_merge($featured_image, $image_gallary_src);
                        } else {
                            $this->media_array = array();
                            unset($products['images']);
                        }
                    } else {

                        $this->media_array = $images_ids;
                        $image = wp_get_attachment_image_src(get_post_thumbnail_id($product_id), 'full');

                        $featured_image = array();
                        if ($image == true) {
                            $featured_image[] = ['src' => $image[0]];
                        } else {
                            $upload_url = wp_upload_dir();
                            $upload_url = $upload_url['baseurl'];
                            $placeholder_image = $upload_url . '/' . 'woocommerce-placeholder.png';

                            $featured_image[] = ['src' => $placeholder_image];
                        }

                        $gallary_image = new \WC_product($product_id);

                        $attachment_ids = $gallary_image->get_gallery_image_ids();

                        $image_gallary_src = array();
                        foreach ($attachment_ids as $attachment_id) {
                            if (!empty($attachment_id)) {
                                $img = wp_get_attachment_url($attachment_id);
                                $image_gallary_src[]['src'] = $img;
                            }
                        }

                        $products['images'] = array_merge($featured_image, $image_gallary_src);
                    }
                } else {
                    unset($products['images']);
                }
            } else {

                $products['images'] = array();
                if (!empty($saved_media_data)) {
                    update_post_meta($product_id, '_mipl_wc_sync_reference_media_details', wp_json_encode($products['images']));
                }
            }

            $products['sku'] = apply_filters('mipl_wc_sync_apply_sku_m2s',$products['sku']);

            $matched_product = '';
            $matched_sku = '';
            $product_sku = array('sku' => $products['sku']);
            $matched_slug = array('slug' => $products['slug']);

            if (!empty($products['sku'])) {
                $matched_product = $this->fetch_client('subsite')->get('products', $product_sku);
            }

            if (empty($matched_product) && !empty($products['slug'])) {
                $matched_product = $this->fetch_client('subsite')->get('products', $matched_slug);
            }

            $reference_details = get_post_meta($product_id, '_mipl_wc_sync_reference_details', true);
            
            $result = "";

            $product_ref_id = 0;
            $check_exits ="";
            if (!empty($reference_details)) {
                $reference_data = json_decode($reference_details);
                foreach ($reference_data as $meta_value) {
                    $ref_info = (array) $meta_value;
                    if ($ref_info['status'] == 'synced' && !empty($ref_info['id'])) {
                        try{
                            $check_exits = $this->fetch_client('subsite')->get("products/".$ref_info['id']);
                            if( !empty($check_exits) ){
                                $product_ref_id = $ref_info['id'];
                                break;
                            }
                        }catch (\Throwable $e) {
                            //$this->error[] = mipl_wc_sync_get_error_message($e);
                        }
                                
                    }
                }
            } 
            
            if( $product_ref_id != 0 ){
                $result = $this->set_product('subsite', $product_ref_id, $products);
            }else {
                if (empty($matched_product)) {
                    $result = $this->set_product('subsite', '', $products);
                } else {
                    $match_product_id = $matched_product[0]->id;
                    $result = $this->set_product('subsite', $match_product_id, $products);
                }
            }

            if (!$result) {
                return false;
            }

            $subsite_ref_id = $result->id;
            $this->set_variations($products['id'], $subsite_ref_id, $products['variations']);

        } catch (\Throwable $e) {
            $this->error[] = mipl_wc_sync_get_error_message($e);
        }

    }


    //
    function manually_product_sync($product_id) {

        $product_response = mipl_wc_json_get_item("products/".$product_id);

        if (!empty($product_response) && !empty($product_response['status']) && $product_response['status'] == 'error') {
            return false;
        }

        $products = $product_response['data'];

        if(empty($products)){
            return false;
        }

        if ($products['status'] == 'auto-draft') {
            echo wp_json_encode(['status' => 'error', 'error_message' => __('Product sync incompleted',"mipl-wc-multisite-sync")]);
            die();
        }

        try {

            $downloads = array();
            if (!empty($products['downloads'])) {
                foreach ($products['downloads'] as $downloads_data) {
                    unset($downloads_data['id']);
                    $downloads[] = $downloads_data;
                }

                $products['downloads'] = $downloads;
            }
            
            $shipping_class = $this->get_shipping_classes('subsite', $products);

            if (!empty($shipping_class)) {
                $products['shipping_class'] = $shipping_class['shipping_class'];
                $products['shipping_class_id'] = $shipping_class['shipping_class_id'];
            }

            $products['tags'] = $this->set_tags('subsite', $products);
            $products['meta_data'] = $this->sync_meta_data($products['meta_data']);

            $sync_setting = mipl_wc_sync_product_sync_setting();

            if(!in_array('description',$sync_setting)){
                unset($products['description']);
            }

            if(!in_array('short_description',$sync_setting)){
                unset($products['short_description']);
            }

            if(in_array('attributes',$sync_setting)){
                $products['attributes'] = $this->set_attributes('subsite', $products);
            }else{
                unset($products['attributes']);
            }

            if(in_array('categories',$sync_setting)){
                $products['categories'] = $this->set_categories('subsite', $products);
            }else{
                unset($products['categories']);
            }

            if(in_array('brands',$sync_setting)){
                $products['brands'] = $this->get_brands($products['brands']);
            }else{
                unset($products['brands']);
            }

            if(!empty($products) && !in_array('price',$sync_setting)){
                unset($products['regular_price']);
                unset($products['sale_price']);
            }

            if(!empty($products) && !in_array('stock',$sync_setting)){
                unset($products['stock_quantity']);
            }
    
            if(!empty($products) && !in_array("tags",$sync_setting)){
                unset($products['tags']);
            }

            unset($products['upsell_ids']);
            unset($products['cross_sell_ids']);
            unset($products['grouped_products']);


            $media_data = get_post_meta($product_id, '_mipl_wc_sync_reference_media_details', true);
            $saved_media_data = array();
            if (!empty($media_data)) {
                $saved_media_data = json_decode($media_data);
            }

            if (!empty($products['images'])) {
                if (in_array("images", $sync_setting)) {

                    $images_ids = array_column($products['images'], 'id');

                    $diff_media = array_diff_assoc($images_ids, $saved_media_data);

                    if (empty($diff_media) && sizeof($images_ids) === sizeof($saved_media_data)) {

                        if (sizeof($images_ids) === 1 && sizeof($saved_media_data) === 1) {
                            $this->media_array = $images_ids;
                            $image = wp_get_attachment_image_src(get_post_thumbnail_id($product_id), 'full');

                            $featured_image = array();
                            if ($image == true) {
                                $featured_image[] = ['src' => $image[0]];
                            } else {
                                $upload_url = wp_upload_dir();
                                $upload_url = $upload_url['baseurl'];
                                $placeholder_image = $upload_url . '/' . 'woocommerce-placeholder.png';

                                $featured_image[] = ['src' => $placeholder_image];
                            }

                            $gallary_image = new \WC_product($product_id);

                            $attachment_ids = $gallary_image->get_gallery_image_ids();

                            $image_gallary_src = array();
                            foreach ($attachment_ids as $attachment_id) {
                                if (!empty($attachment_id)) {
                                    $img = wp_get_attachment_url($attachment_id);
                                    $image_gallary_src[]['src'] = $img;
                                }
                            }

                            $products['images'] = array_merge($featured_image, $image_gallary_src);
                        } else {
                            $this->media_array = array();
                            unset($products['images']);
                        }
                    } else {

                        $this->media_array = $images_ids;
                        $image = wp_get_attachment_image_src(get_post_thumbnail_id($product_id), 'full');

                        $featured_image = array();
                        if ($image == true) {
                            $featured_image[] = ['src' => $image[0]];
                        } else {
                            $upload_url = wp_upload_dir();
                            $upload_url = $upload_url['baseurl'];
                            $placeholder_image = $upload_url . '/' . 'woocommerce-placeholder.png';

                            $featured_image[] = ['src' => $placeholder_image];
                        }

                        $gallary_image = new \WC_product($product_id);

                        $attachment_ids = $gallary_image->get_gallery_image_ids();

                        $image_gallary_src = array();
                        foreach ($attachment_ids as $attachment_id) {
                            if (!empty($attachment_id)) {
                                $img = wp_get_attachment_url($attachment_id);
                                $image_gallary_src[]['src'] = $img;
                            }
                        }

                        $products['images'] = array_merge($featured_image, $image_gallary_src);
                    }
                } else {
                    unset($products['images']);
                }
            } else {

                $products['images'] = array();
                if (!empty($saved_media_data)) {
                    update_post_meta($product_id, '_mipl_wc_sync_reference_media_details', wp_json_encode($products['images']));
                }
            }

            $products['sku'] = apply_filters('mipl_wc_sync_apply_sku_m2s',$products['sku']);

            $matched_product = '';
            $matched_sku = '';
            $product_sku = array('sku' => $products['sku']);
            $matched_slug = array('slug' => $products['slug']);

            if (!empty($products['sku'])) {
                $matched_product = $this->fetch_client('subsite')->get('products', $product_sku);
            }

            if (empty($matched_product) && !empty($products['slug'])) {
                $matched_product = $this->fetch_client('subsite')->get('products', $matched_slug);
            }

            $reference_details = get_post_meta($product_id, '_mipl_wc_sync_reference_details', true);
            
            $result = "";

            if (!empty($reference_details)) {

                $reference_data = json_decode($reference_details);
                foreach ($reference_data as $meta_value) {

                    $ref_info = (array) $meta_value;
                    if ($ref_info['status'] == 'synced') {

                        $product_ref_id = $ref_info['id'];

                        if (!empty($product_ref_id)) {
                            $result = $this->set_product('subsite', $product_ref_id, $products);
                        }
                    }
                }
            } else {

                if (empty($matched_product)) {
                    $result = $this->set_product('subsite', '', $products);
                } else {
                    $match_product_id = $matched_product[0]->id;
                    $result = $this->set_product('subsite', $match_product_id, $products);
                }
            }

            if (!empty($result)) {
                $subsite_ref_id = $result->id;
                $this->set_variations($products['id'], $subsite_ref_id, $products['variations']);
            }

        } catch (\Throwable $e) {
            $this->error[] = mipl_wc_sync_get_error_message($e);
        }

        return $result;

    }


    function sync_reviews_edit_mainsite_to_subsite($comment_id, $commentdata){

        $this->sync_reviews_mainsite_to_subsite($comment_id, 0, $commentdata);

    }


    // Sync product reviews mainsite to subsite
    function sync_reviews_mainsite_to_subsite($comment_id, $comment_approved, $commentdata) {

        global $post;

        if (wp_is_json_request()) {
            return false;
        }

        if (empty($comment_id) && empty($commentdata)) {
            return false;
        }

        $reviews_setting = mipl_wc_sync_get_sync_setting('product_reviews_main_to_sub');

        if($reviews_setting != '1'){
            return false;
        }

        if (is_object($commentdata)) {
            $commentdata = (array) $commentdata;
        }

        $product_id = $commentdata['comment_post_ID'];

        $subsite_ref_id = get_post_meta($product_id, '_mipl_wc_sync_product_reference_id', true);
        if (empty($subsite_ref_id)) {
            return false;
        }

        $reviews_data = mipl_wc_json_get_item("products/reviews/".$comment_id);

        if (!empty($reviews_data) && !empty($reviews_data['status']) && ($reviews_data['status']=='error')) {
            return false;
        }

        $reviews_data = $reviews_data['data'];

        if(empty($reviews_data)){
            return false;
        }

        $review_id = $reviews_data['id'];
        unset($reviews_data['id']);

        $reviews_data['product_id'] = $subsite_ref_id;

        $site_reviews_id = get_comment_meta($review_id, '_mipl_wc_sync_review_ref_id', true);

        if (empty($site_reviews_id)) {

            try {
                $subsite_reviews = $this->fetch_client('subsite')->post('products/reviews', $reviews_data);
                add_comment_meta($review_id, '_mipl_wc_sync_review_ref_id', $subsite_reviews->id);
                add_comment_meta($review_id, '_mipl_wc_sync_review_update_from_main', 1);

                if(isset($subsite_reviews->date_created_gmt)){
                    update_post_meta($product_id, '_mipl_wc_sync_product_date_modified_gmt', $subsite_reviews->date_created_gmt);
                }

            } catch (\Throwable $e) {
                $this->error[] = mipl_wc_sync_get_error_message($e);
            }

            if (!empty($subsite_reviews)) {
                $status = "Success";
                $message = "Create product review sync completed!";
            } else {
                $status = "Failed";
                $message = "Create product review sync incompleted!";
            }
        } else {
            
            try {
                $subsite_reviews = $this->fetch_client('subsite')->put('products/reviews/' . $site_reviews_id, $reviews_data);
                add_comment_meta($review_id, '_mipl_wc_sync_review_update_from_main', 1);
            } catch (\Throwable $e) {
                $this->error[] = mipl_wc_sync_get_error_message($e);
            }

            if (!empty($subsite_reviews)) {
                $status = "Success";
                $message = "Update product review sync completed!";
            } else {
                $status = "Failed";
                $message = "Update product review sync incompleted!";
            }
        }

        $reviews_ref_id = '';
        if (!empty($subsite_reviews)) {
            $reviews_ref_id = $subsite_reviews->id;
        }

        $csv_array = [
            'time' => current_time('Y-m-d h:i:s'),
            'type' => 'Product Reviews',
            'id' => $review_id,
            'reference-id' => $reviews_ref_id,
            'site-from' => 'Mainsite',
            'site-to' => 'Subsite',
            'message' => $message,
            'status' => $status,
        ];

        if (!empty($csv_array)) {
            mipl_wc_sync_save_log($csv_array);
        }

        update_post_meta($product_id, '_mipl_wc_sync_updated_product_save', 'yes');

    }


    // Sync product reviews subsite to mainsite
    function sync_reviews_subsite_to_mainsite($product_id) {

        if (empty($product_id)) {
            return false;
        }

        try {
            $subsite_reviews = $this->fetch_client('subsite')->get('products/reviews', array('product' => [$product_id], 'per_page' => 1, 'orderby' => 'id'));
        } catch (\Throwable $e) {
            $this->error[] = mipl_wc_sync_get_error_message($e);
        }

        if (empty($subsite_reviews)) {
            return false;
        }

        foreach ($subsite_reviews as $reviews_data) {

            $reviews_data = (array) $reviews_data;
            $review_id = $reviews_data['id'];

            unset($reviews_data['id']);

            $meta_key = '_mipl_wc_sync_review_ref_id';
            $meta_value = $review_id;
            $review_ref_id = mipl_wc_sync_fetch_comment_meta_by_id($meta_key, $meta_value);

            if (!empty($review_ref_id)) {
                continue;
            }

            $updated_from_main_site = get_comment_meta($review_ref_id, '_mipl_wc_sync_review_update_from_main');
            if (!empty($updated_from_main_site)) {
                delete_comment_meta($review_ref_id, '_mipl_wc_sync_review_update_from_main');
                continue;
            }

            $meta_key = '_mipl_wc_sync_product_reference_id';
            $meta_value = $product_id;
            $mainsite_product_id = mipl_wc_sync_get_post_meta($meta_key, $meta_value);

            $reviews_data['product_id'] = $mainsite_product_id;

            if (empty($review_ref_id)) {

                $mainsite_reviews = mipl_wc_json_create_item("products/reviews",$reviews_data);
                        
                $created_review_id = '';
                if(!empty($mainsite_reviews) && !empty($mainsite_reviews['status']) && $mainsite_reviews['status'] == 'success'){
                    $created_reviews_res = $mainsite_reviews['data'];
                    if(!empty($created_reviews_res)){

                        $review_ref_id = $created_reviews_res['id'];

                        add_comment_meta($review_ref_id, '_mipl_wc_sync_review_ref_id', $review_id);

                        $status = "Success";
                        $message = "Create product review sync completed!";

                    }
        
                }else{
                    $status = "Failed";
                    $message = "Create product review sync incompleted! ".$mainsite_reviews['error_message'];
                }

                $csv_array = [
                    'time' => current_time('Y-m-d h:i:s'),
                    'type' => 'Product Reviews',
                    'id' => $review_ref_id,
                    'reference-id' => $review_id,
                    'site-from' => 'Subsite',
                    'site-to' => 'Mainsite',
                    'message' => $message,
                    'status' => $status,
                ];

                if (!empty($csv_array)) {
                    mipl_wc_sync_save_log($csv_array);
                }
            }
            
        }

    }

    //Delete reviews
    function delete_reviews($comment_id, $comment) {

        if (wp_is_json_request()) {
            return;
        }

        $reviews_delete_setting = mipl_wc_sync_get_sync_setting('product_reviews_main_to_sub');

        if($reviews_delete_setting != '1'){
            return;
        }

        if (empty($comment_id)) {
            return;
        }

        $site_reviews_id = get_comment_meta($comment_id, '_mipl_wc_sync_review_ref_id', true);

        if (empty($site_reviews_id)) {
            return;
        }

        try {
            $this->fetch_client('subsite')->delete('products/reviews/' . $site_reviews_id);
        } catch (\Throwable $e) {
            $this->error[] = mipl_wc_sync_get_error_message($e);
        }

        if (empty($this->error)) {
            $status = "Success";
            $message = "Delete product review sync completed!";
        } else {
            $status = "Failed";
            $message = "Delete product review sync incompleted!";
        }

        $csv_array = [
            'time' => current_time('Y-m-d h:i:s'),
            'type' => 'Product Reviews',
            'id' => $comment_id,
            'reference-id' => $site_reviews_id,
            'site-from' => 'Mainsite',
            'site-to' => 'Subsite',
            'message' => $message,
            'status' => $status,
        ];

        if (!empty($csv_array)) {
            mipl_wc_sync_save_log($csv_array);
        }
    }

    //Spam reviews sync
    function spam_reviews($comment_id, $comment) {

        if (wp_is_json_request()) {
            return false;
        }

        $reviews_spam_setting = mipl_wc_sync_get_sync_setting('product_reviews_main_to_sub');

        if($reviews_spam_setting != '1'){
            return false;
        }

        if (empty($comment_id)) {
            return false;
        }

        $product_id = $comment->comment_post_ID;

        $product_ref_id = get_post_meta($product_id, '_mipl_wc_sync_product_reference_id', true);
        if (empty($product_ref_id)) {
            return false;
        }

        $reviews_data = mipl_wc_json_get_item("products/reviews/".$comment_id);

        if (!empty($reviews_data) && !empty($reviews_data['status']) && ($reviews_data['status']=='error')) {
            return false;
        }

        $reviews_data = $reviews_data['data'];

        $review_id = $reviews_data['id'];
        unset($reviews_data['id']);

        $reviews_data['product_id'] = $product_ref_id;

        $site_review_id = get_comment_meta($comment_id, '_mipl_wc_sync_review_ref_id', true);

        if (empty($site_review_id)) {
            return false;
        }

        try {
            $result = $this->fetch_client('subsite')->put('products/reviews/' . $site_review_id, $reviews_data);
        } catch (\Throwable $e) {
            $this->error[] = mipl_wc_sync_get_error_message($e);
        }

        if (empty($this->error)) {
            $status = "Success";
            $message = "Update product review sync completed!";
        } else {
            $status = "Failed";
            $message = "Update product review sync incompleted!";
        }

        $csv_array = [
            'time' => current_time('Y-m-d h:i:s'),
            'type' => 'Product Reviews',
            'id' => $comment_id,
            'reference-id' => $site_review_id,
            'site-from' => 'Mainsite',
            'site-to' => 'Subsite',
            'message' => $message,
            'status' => $status,
        ];

        if (!empty($csv_array)) {
            mipl_wc_sync_save_log($csv_array);
        }
    }

    //
    function product_restore() {

        $product_id = filter_input(INPUT_GET, 'sync_product_again', FILTER_SANITIZE_NUMBER_INT);
        $product_ref_id = filter_input(INPUT_GET, 'ref_id', FILTER_SANITIZE_NUMBER_INT);
        $site_name = 'subsite';

        if ( empty($product_id) || empty($product_ref_id) || empty($site_name) ) {
            header("Location: " . admin_url("post.php?post=$product_id&action=edit"));
            die();
        }

        $data = array();

        $product_sync_settings = mipl_wc_sync_get_sync_setting("product_sync_main_to_sub");

        if($product_sync_settings != '1'){
            header("Location: " . admin_url("post.php?post=$product_id&action=edit"));
            die();
        }

        $product_response = mipl_wc_json_get_item("products/".$product_id);

        if (!empty($product_response) && !empty($product_response['status']) && $product_response['status'] == 'error') {
            header("Location: " . admin_url("post.php?post=$product_id&action=edit"));
            die();
        }

        $sync_settings = mipl_wc_sync_product_sync_setting();
        $category_sync_filter = mipl_wc_sync_get_sync_setting("product_sync_create_categories");
        $attribute_sync_filter = mipl_wc_sync_get_sync_setting("product_sync_create_attribute");
        $brand_sync_filter = mipl_wc_sync_get_sync_setting("product_sync_create_brands");

        
        if($category_sync_filter == '1' && in_array('categories',$sync_settings)){
            $this->mipl_sync_sites_prod_cats([$product_id]);
        }

        if($attribute_sync_filter == '1' && in_array('attributes',$sync_settings)){
            $this->mipl_sync_sites_prod_atts([$product_id]);
        }
        
        if($brand_sync_filter == '1' && in_array('brands',$sync_settings)){
            $this->mipl_sync_sites_prod_brands([$product_id]);
        }

        if(in_array('tags',$sync_settings)){
            $this->mipl_sync_sites_prod_tags([$product_id]);
        }

        if(in_array('shipping_class',$sync_settings)){
            $this->mipl_sync_sites_prod_shipping([$product_id]);
        }
        
        $ref_product_ids = [];
        
        try {
            $response = $this->fetch_client("subsite")->get('products/', [
                'include' => [$product_ref_id],
                '_fields' => 'id,slug',
                'per_page' => 100,
                'include_status'=>'any,future,trash,draft,pending,private,publish'
            ]);

            if(!empty($response)){
                foreach($response as $resp_item){

                    if($resp_item->id == $product_ref_id){
                        $ref_product_ids[$product_id] = $product_ref_id;
                    }

                }
            }
        } catch (\Throwable $e) {
            $this->error[] = mipl_wc_sync_get_error_message($e);
        }

        $this->mipl_product_batch_sync($product_id, $ref_product_ids,true);
        $this->sync_cross_up_sells_and_grouped_products();

        header("Location: " . admin_url("post.php?post=$product_id&action=edit"));
        die();

    }


    // After click restore link if exits subsite product then restore otherwise create new product
    function product_restore1() {

        $id = filter_input(INPUT_GET, 'sync_product_again', FILTER_SANITIZE_NUMBER_INT);
        $ref_id = filter_input(INPUT_GET, 'ref_id', FILTER_SANITIZE_NUMBER_INT);
        $site_name = 'subsite';

        if ( empty($id) || empty($ref_id) || empty($site_name) ) {
            header("Location: " . admin_url("post.php?post=$id&action=edit"));
            die();
        }

        $data = array();

        $sync_setting = mipl_wc_sync_product_sync_setting();

        $product_response = mipl_wc_json_get_item("products/".$id);

        if (!empty($product_response) && !empty($product_response['status']) && $product_response['status'] == 'error') {
            header("Location: " . admin_url("post.php?post=$id&action=edit"));
            die();
        }

        $data = $product_response['data'];

        $shipping_class = $this->get_shipping_classes('subsite', $data);

        if (!empty($shipping_class)) {
            $data['shipping_class'] = $shipping_class['shipping_class'];
            $data['shipping_class_id'] = $shipping_class['shipping_class_id'];
        }

        if(in_array('categories',$sync_setting)){
            $data['categories'] = $this->set_categories('subsite', $data);
        }else{
            unset($data['categories']);
        }

        if(in_array('brands',$sync_setting)){
            $data['brands'] = $this->get_brands($data['brands']);
        }else{
            unset($data['brands']);
        }

        $data['tags'] = $this->set_tags('subsite', $data);
        $data['meta_data'] = $this->sync_meta_data($data['meta_data']);

        if(in_array('attributes',$sync_setting)){
            $data['attributes'] = $this->set_attributes('subsite', $data);
        }else{
            unset($data['attributes']);
        }

        if(!in_array('description',$sync_setting)){
            unset($data['description']);
        }

        if(!in_array('short_description',$sync_setting)){
            unset($data['short_description']);
        }

        if(!empty($data) && !in_array('price',$sync_setting)){
            unset($data['regular_price']);
            unset($data['sale_price']);
        }

        if(!empty($data) && !in_array('stock',$sync_setting)){
            unset($data['stock_quantity']);
        }

        if(!empty($data) && !in_array("tags",$sync_setting)){
            unset($data['tags']);
        }

        $downloads = array();
        if (!empty($data['downloads'])) {
            foreach ($data['downloads'] as $downloads_data) {
                unset($downloads_data['id']);
                $downloads[] = $downloads_data;
            }

            $data['downloads'] = $downloads;
        }

        if (in_array("upsells", $sync_setting)) {
            if (!empty($data['upsell_ids'])) {

            $upsell_ids = array();
            foreach ($data['upsell_ids'] as $key => $value) {
                    $ref_upsell_ids = get_post_meta($value, '_mipl_wc_sync_product_reference_id', true);
                    $ref_var_upsell_ids = get_post_meta($value, '_mipl_wc_sync_variation_ref_id', true);

                    if (!empty($ref_upsell_ids)) {
                        $upsell_ids[] = $ref_upsell_ids;
                    } elseif (!empty($ref_var_upsell_ids)) {
                        $upsell_ids[] = $ref_var_upsell_ids;
                    }
                    $data['upsell_ids'] = $upsell_ids;
                } 
            }
        }else {
            unset($data['upsell_ids']);
        }

        if (in_array("crosssells", $sync_setting)) {
            if (!empty($data['cross_sell_ids'])) {
                $cross_sell_ids = array();
                foreach ($data['cross_sell_ids'] as $key => $value) {
                    $ref_cross_id = get_post_meta($value, '_mipl_wc_sync_product_reference_id', true);
                    $ref_var_cross_ids = get_post_meta($value, '_mipl_wc_sync_variation_ref_id', true);
                    if (!empty($ref_cross_id)) {
                        $cross_sell_ids[] = $ref_cross_id;
                    } elseif (!empty($ref_var_cross_ids)) {
                        $cross_sell_ids[] = $ref_var_cross_ids;
                    }
                    $data['cross_sell_ids'] = $cross_sell_ids;
                } 
            }
        }else {
            unset($data['cross_sell_ids']);
        }

        if (!empty($data['grouped_products'])) {
            $grouped_products = array();
            foreach ($data['grouped_products'] as $grouped_key => $grouped_value) {

                $ref_grouped_id = get_post_meta($grouped_value, '_mipl_wc_sync_product_reference_id', true);
                $ref_var_group_id = get_post_meta($grouped_value, '_mipl_wc_sync_variation_ref_id', true);
                if (!empty($ref_grouped_id)) {
                    $grouped_products[] = $ref_grouped_id;
                } elseif (!empty($ref_var_group_id)) {
                    $grouped_products[] = $ref_var_group_id;
                }
                $data['grouped_products'] = $grouped_products;
            }
        }

        $media_data = get_post_meta($id, '_mipl_wc_sync_reference_media_details', true);
        $saved_media_data = array();
        if (!empty($media_data)) {
            $saved_media_data = json_decode($media_data);
        }

        if (!empty($data['images'])) {
            if (in_array("images", $sync_setting)) {

                $images_ids = array_column($data['images'], 'id');

                $diff_media = array_diff_assoc($images_ids, $saved_media_data);

                if (empty($diff_media) && sizeof($images_ids) === sizeof($saved_media_data)) {

                    if (sizeof($images_ids) === 1 && sizeof($saved_media_data) === 1) {
                        $this->media_array = $images_ids;
                        $image = wp_get_attachment_image_src(get_post_thumbnail_id($id), 'full');

                        $featured_image = array();
                        if ($image == true) {
                            $featured_image[] = ['src' => $image[0]];
                        } else {
                            $upload_url = wp_upload_dir();
                            $upload_url = $upload_url['baseurl'];
                            $placeholder_image = $upload_url . '/' . 'woocommerce-placeholder.png';

                            $featured_image[] = ['src' => $placeholder_image];
                        }

                        $gallary_image = new \WC_product($id);

                        $attachment_ids = $gallary_image->get_gallery_image_ids();

                        $image_gallary_src = array();
                        foreach ($attachment_ids as $attachment_id) {
                            if (!empty($attachment_id)) {
                                $img = wp_get_attachment_url($attachment_id);
                                $image_gallary_src[]['src'] = $img;
                            }
                        }

                        $data['images'] = array_merge($featured_image, $image_gallary_src);
                    } else {
                        $this->media_array = array();
                        unset($data['images']);
                    }
                } else {

                    $this->media_array = $images_ids;
                    $image = wp_get_attachment_image_src(get_post_thumbnail_id($id), 'full');

                    $featured_image = array();
                    if ($image == true) {
                        $featured_image[] = ['src' => $image[0]];
                    } else {
                        $upload_url = wp_upload_dir();
                        $upload_url = $upload_url['baseurl'];
                        $placeholder_image = $upload_url . '/' . 'woocommerce-placeholder.png';

                        $featured_image[] = ['src' => $placeholder_image];
                    }

                    $gallary_image = new \WC_product($id);

                    $attachment_ids = $gallary_image->get_gallery_image_ids();

                    $image_gallary_src = array();
                    foreach ($attachment_ids as $attachment_id) {
                        if (!empty($attachment_id)) {
                            $img = wp_get_attachment_url($attachment_id);
                            $image_gallary_src[]['src'] = $img;
                        }
                    }

                    $data['images'] = array_merge($featured_image, $image_gallary_src);
                }
            } else {
                unset($data['images']);
            }
        } else {
            $data['images'] = array();
            if (!empty($saved_media_data)) {
                update_post_meta($id, '_mipl_wc_sync_reference_media_details', wp_json_encode($data['images']));
            }
        }

        $site_product = $this->fetch_product('subsite', $ref_id, array());
        $site_product = (array) $site_product;

        if (empty($site_product)) {
            $pro_id = '';
        } else {
            $pro_id = $site_product['id'];
        }

        $data['sku'] = apply_filters('mipl_wc_sync_apply_sku_m2s',$data['sku']);

        $product_id = $pro_id;
        $result = $this->set_product('subsite', $product_id, $data);

        if (!$result) {
            header("Location: " . admin_url("post.php?post=$id&action=edit"));
            die();
        }

        $site_pro_id = $result->id;

        $ref_info = $ref_id . '_' . $site_name;

        $reference_details = get_post_meta($id, '_mipl_wc_sync_reference_details', true);
        $reference_details = json_decode($reference_details);
        $reference_details->$ref_info = [
            'id' => $site_pro_id,
            'site' => $site_name,
            'status' => 'synced',
        ];

        if (!empty($site_product['id'])) {
            update_post_meta($id, '_mipl_wc_sync_reference_details', wp_json_encode($reference_details));
        }

        $this->set_variations($data['id'], $site_pro_id, $data['variations']);

        
        header("Location: " . admin_url("post.php?post=$id&action=edit"));
        die();
        
    }

    // Unsync product
    function unsync_product() {

        $product_id = filter_input(INPUT_GET, 'post', FILTER_DEFAULT);
        $product_ref_id = filter_input(INPUT_GET, 'mi_product_unsync_id', FILTER_DEFAULT);

        if (empty($product_ref_id)) {
            header("Location: " . admin_url("post.php?post=$product_id&action=edit"));
            die();
        }
    
        try {
            $result = $this->fetch_client("subsite")->delete("products/" . $product_ref_id, ['force' => true]);
        } catch (\Throwable $e) {
            $this->error[] = mipl_wc_sync_get_error_message($e);
        }

        if (!empty($result)) {

            $unsynced_id = $result->id;

            $meta_keys = [
                '_mipl_wc_sync_updated_product_save',
                '_mipl_wc_sync_variations_details',
                '_mipl_wc_sync_reference_media_details',
                '_mipl_wc_sync_product_reference_id',
            ];
            
            foreach ( $meta_keys as $key ) {
                delete_post_meta( $product_id, $key );
            }

            $reference_details = get_post_meta($product_id, '_mipl_wc_sync_reference_details', true);
            $reference_data = json_decode($reference_details, true);
        
            if (is_array($reference_data)) {

                foreach ($reference_data as $key => $ref_info) {
                    if (isset($ref_info['id'], $ref_info['site']) && $ref_info['id'] == $unsynced_id) {
                        unset($reference_data[$key]);
                        break;
                    }
                }

                if(empty($reference_data)){
                    delete_post_meta($product_id,'_mipl_wc_sync_reference_details');
                }else{
                    update_post_meta($product_id,'_mipl_wc_sync_reference_details', json_encode($reference_data));
                }
        
            }

            if (empty($this->error)) {
                $status = "Success";
                $message = "Product is deleted!";
            } else {
                $status = "Failed";
                $message = "Product is not deleted!";
            }

            mipl_wc_sync_save_log([
                'time' => current_time('Y-m-d h:i:s'),
                'type' => 'Product',
                'id' => $product_id,
                'reference-id' => $product_ref_id,
                'site-from' => 'Mainsite',
                'site-to' => "Subsite",
                'message' => $message,
                'status' => $status,
            ]);
            
        }

        header("Location: " . admin_url("post.php?post=$product_id&action=edit"));
        die();

    }


    // Update status after trash product
    function update_product_status($product_id , $site) {

        if (empty($product_id) || empty($site)) {
            return false;
        }

        if (!empty($product_id) && !empty($site)) {
            $ref_info = $product_id . '_' . $site;
        }

        $meta_key = '_mipl_wc_sync_product_reference_id';
        $meta_value = $product_id;

        $post_id = mipl_wc_sync_get_post_meta($meta_key, $meta_value);

        $product_obj = get_post($post_id);

        if ($product_obj == null || $product_obj->post_type != 'product' || $product_obj->post_status != 'publish') {
            return false;
        }

        $product = wc_get_product( $post_id );

        $delete_response = false;
        if (!empty($product)) {
            $delete_response = $product->delete();
        }

        if(!empty($delete_response)){

            $reference_details = get_post_meta($post_id, '_mipl_wc_sync_reference_details', true);
            $reference_details = json_decode($reference_details);

            $reference_details->$ref_info = array(
                'id' => $product_id,
                'site' => $site,
                'status' => 'deleted'
            );

            update_post_meta($post_id, '_mipl_wc_sync_reference_details', wp_json_encode($reference_details));

            $status = "Success";
            $message = "Product is trashed!";

        }else{
            $status = "Failed";
            $message = "Product trash failed!";
        }

        $csv_array = [
            'time' => current_time('Y-m-d h:i:s'),
            'type' => 'Product',
            'id' => $post_id,
            'reference-id' => $product_id,
            'site-from' => 'Subsite',
            'site-to' => 'Mainsite',
            'message' => $message,
            'status' => $status
        ];

        if (!empty($csv_array)) {
            mipl_wc_sync_save_log($csv_array);
        }

    }

    // Update status after restore product
    function update_restore_status($product_data, $site) {

        if (empty($product_data) || empty($site)) {
            return;
        }

        $product_id = $product_data['id'];
        $updated_status = $product_data['status'];

        if (empty($product_id)) {
            return;
        }

        if (!empty($product_id) && !empty($site)) {
            $ref_info = $product_id . '_' . $site;
        }

        $meta_key = '_mipl_wc_sync_product_reference_id';
        $meta_value = $product_id;
        $post_id = mipl_wc_sync_get_post_meta($meta_key, $meta_value);

        $product_post_type = get_post_type($post_id);

        if (!empty($product_post_type) && $product_post_type != 'product') {
            return false;
        }

        $product = wc_get_product($post_id);
        if ($product) {
            $product->set_status($updated_status);
            $product->save();
        }

        $reference_details = get_post_meta($post_id, '_mipl_wc_sync_reference_details', true);
        $reference_details = json_decode($reference_details);

        $reference_details->$ref_info = array(
            'id' => $product_id,
            'site' => $site,
            'status' => 'synced'
        );

        update_post_meta($post_id, '_mipl_wc_sync_reference_details', wp_json_encode($reference_details));

        $csv_array = [
            'time' => current_time('Y-m-d h:i:s'),
            'type' => 'Product',
            'id' => $post_id,
            'reference-id' => $product_id,
            'site-from' => 'Subsite',
            'site-to' => 'Mainsite',
            'message' => 'Product is restored!',
            'status' => 'Success',
        ];

        if (!empty($csv_array)) {
            mipl_wc_sync_save_log($csv_array);
        }
    }

    // Permentally delete product
    function permently_delete_product($post_id, $post,$force_flag = true) {

        if (empty($post_id)) {
            return;
        }

        if (get_post_type($post_id) !== 'product') {
            return;
        }

        $reference_details = get_post_meta($post_id, '_mipl_wc_sync_reference_details', true);
        if (empty($reference_details)) {
            return;
        }

        $reference_details = json_decode($reference_details);

        foreach ($reference_details as $product_details) {

            $site_product_id = $product_details->id;

            try {
                $result = $this->fetch_client('subsite')->delete("products/$site_product_id", ['force' => $force_flag]);
            } catch (\Throwable $e) {
                $this->error[] = mipl_wc_sync_get_error_message($e);
            }

            $del_ref_id = "";
            if (!empty($result)) {
                $del_ref_id = $result->id;
            }

            if (empty($this->error)) {
                $status = "Success";
                $message = "Product is deleted!";
            } else {
                $status = "Failed";
                $message = "Product is not deleted!";
            }

            $csv_array = [
                'time' => current_time('Y-m-d h:i:s'),
                'type' => 'Product',
                'id' => $post_id,
                'reference-id' => $del_ref_id,
                'site-from' => 'Mainsite',
                'site-to' => 'Subsite',
                'message' => $message,
                'status' => $status,
            ];

            if (!empty($csv_array)) {
                mipl_wc_sync_save_log($csv_array);
            }

            if (empty($this->error)) {
                mipl_wc_sync_option_add_notice('success','Product sync completed.');
            }
        }
        
    }

    // After product title add reference id and site name
    function change_product_title($title, $id) {

        $product_obj = get_post($id);

        $first_time_created = get_post_meta($id, '_mipl_wc_sync_product_first_created_site', true);

        $get_page = filter_input(INPUT_GET, 'page', FILTER_DEFAULT);

        if (!empty($product_obj) && $product_obj->post_type == 'product' && is_admin() && $product_obj->post_type != 'shop_order' && $first_time_created == 'subsite' && !isset($get_page)) {

            $ref_product_id = get_post_meta($id, '_mipl_wc_sync_ref_product_id', true);
            $subsite = get_post_meta($id, '_mipl_wc_sync_product_subsite', true);

            if (!empty($ref_product_id && !empty($subsite))) {
                $product_id = $title . ' ( From ' . $subsite . ' ) ';
            } else {
                $product_id = $title;
            }
        }

        if (!empty($product_id)) {
            return $product_id;
        } else {
            return $title;
        }
    }

    // Add extra product cat coulmns
    function add_extra_categories_columns($columns) {
        $columns['mipl-category-reference-id'] = 'Sync Ref Id';
        return $columns;
    }

    // Display extra product cat coulmns content
    function category_custom_column_content($value, $column_name, $term_id) {

        if ($column_name == 'mipl-category-reference-id') {

            $saved_settings = array();
            $site_url = "";
            $saved_settings = get_option('_mipl_wc_sync_settings');
            if (!empty($saved_settings)) {
                $saved_settings = json_decode($saved_settings, true);
                if (isset($saved_settings['subsite_url']) && (!empty($saved_settings['subsite_url']))) {
                    $site_url = $saved_settings['subsite_url'];
                }
            }

            $cat_ref_id = get_term_meta($term_id, '_mipl_wc_sync_ref_term_id', true);
            if (isset($cat_ref_id) && !empty($cat_ref_id)) {
                $site_url = rtrim($site_url, '/');
                $category_url = $site_url . '/wp-admin/term.php?taxonomy=product_cat&tag_ID=' . $cat_ref_id . '&post_type=product';
                $category_ref_id = "<a href='$category_url' target='_blank'>#$cat_ref_id</a>";
                echo wp_kses_post($category_ref_id);
            } else {
                echo wp_kses_post('-');
            }
        }
    }

    // Add custom sync row action
    function category_row_actions($actions, $term) {

        $custom_link = array();
        $term_id = $term->term_id;

        $subsite_details = mipl_wc_sync_fetch_single_site_details('subsite');

        $categories_setting = mipl_wc_sync_get_sync_setting('product_categories_main_to_sub');

        if($categories_setting != '1'){
            return $actions;
        }

        if (!empty($subsite_details)) {
            $custom_link['Category Sync'] = '<a href="' . esc_html(admin_url() . '?miaction=' . 'mipl_wc_sync_category_manually' . '&term_id=' . $term_id) . '">' . esc_html("Sync") . '</a>';
        }

        return array_merge($actions, $custom_link);
    }

    // Add custom sync category bluk action
    function add_sync_category_option($bulk_actions) {

        $categories_setting = mipl_wc_sync_get_sync_setting('product_categories_main_to_sub');

        if($categories_setting != '1'){
            return $bulk_actions;
        }

        $subsite_details = mipl_wc_sync_fetch_single_site_details('subsite');

        if (!empty($subsite_details)) {
            $bulk_actions['sync_category'] = __('Sync Category',"mipl-wc-multisite-sync");
        }

        return $bulk_actions;
    }

    // Sync categories using bluk action
    function apply_category_sync_filter($redirect_to, $action, $term_ids) {

        if ($action != 'sync_category') {
            return false;
        }

        if (empty($term_ids)) {
            return false;
        }

        foreach ($term_ids as $term_id) {
            $this->sync_categories($term_id);
        }

        $categories_setting = mipl_wc_sync_get_sync_setting('product_categories_main_to_sub');

        if($categories_setting != '1'){
            return false;
        }

        $get_taxonomy =filter_input(INPUT_GET, 'taxonomy', FILTER_DEFAULT);

        if (isset($get_taxonomy) && ($get_taxonomy == 'product_cat') && empty($this->error)) {
            mipl_wc_sync_option_add_notice('success','Product category sync completed!');
        } else {
            mipl_wc_sync_option_add_notice('error','Product category sync incompleted!');
        }
    }

    // Sync category on create or update
    function sync_category_on_create_or_update($term_id, $tt_id, $update) {

        if (wp_is_json_request()) {
            return false;
        }

        $subsite_details = mipl_wc_sync_fetch_single_site_details('subsite');
        if (empty($subsite_details)) {
            return false;
        }

        $categories_setting = mipl_wc_sync_get_sync_setting('product_categories_main_to_sub');

        if($categories_setting != '1'){
            return false;
        }

        $this->sync_categories($term_id);

        $get_taxonomy =filter_input(INPUT_GET, 'taxonomy', FILTER_DEFAULT);

        if (isset($get_taxonomy) && ($get_taxonomy == 'product_cat') && empty($this->error)) {
            mipl_wc_sync_option_add_notice('success','Product category sync completed!');
        }
    }

   
    // Trash product to subsite
    function trash_product($product_id, $previous_status) {

        if (get_post_type($product_id) !== 'product') {
            return;
        }

        $this->permently_delete_product($product_id,'',false);

        if (empty($this->error)) {
            mipl_wc_sync_option_add_notice('success','Product sync completed.');
        }
    }
 

    // Manually categories synchronization
    function manually_sync_cat_on_row_action() {

        $term_id =filter_input(INPUT_GET, 'term_id', FILTER_DEFAULT);

        if(empty($term_id)){
            return false;
        }

        $this->sync_categories($term_id);

        $categories_setting = mipl_wc_sync_get_sync_setting('product_categories_main_to_sub');

        if (empty($this->error) && $categories_setting == '1') {
            mipl_wc_sync_option_add_notice('success','Product category sync completed!');
        } else {
            mipl_wc_sync_option_add_notice('error','Product category sync incompleted!');
        }

        header("Location: " . admin_url("edit-tags.php?taxonomy=product_cat&post_type=product"));
        die();
    }

    // Common function call for sync categories
    function sync_categories($term_id) {

        $parent_terms_ids = get_ancestors($term_id, 'product_cat', 'taxonomy');
        $parent_terms_ids = array_reverse($parent_terms_ids);

        if (!empty($parent_terms_ids)) {

            foreach ($parent_terms_ids as $cat_id) {

                if (in_array($cat_id, $this->synced_term_ids)) {
                    continue;
                }
                $this->manually_category_sync($cat_id);
            }

            $this->manually_category_sync($term_id);
        } else {
            $this->manually_category_sync($term_id);
        }
    }

    // Common function call for sync categories
    function manually_category_sync($term_id){

        $category_subsite_response = null;

        $category_response = mipl_wc_json_get_item("products/categories/" . $term_id);
        if (empty($category_response) || (!empty($category_response['status']) && $category_response['status'] == 'error')) {
            return false;
        }

        $create_category_data = $category_response['data'];
        unset($create_category_data['id']);

        if (!empty($create_category_data['parent'])) {
            $create_category_data['parent'] = get_term_meta($create_category_data['parent'], '_mipl_wc_sync_ref_term_id', true);
        }

        $category_image = $create_category_data['image'] ?? null;
        $image_data = [];

        if (!empty($category_image['id']) && !empty($category_image['src'])) {

            $ref_id     = $this->get_image_ref_id_m2s($category_image['id']);
            $updateFlag = $this->get_images_update_flag_m2s($category_image['id']);

            if ($ref_id && !$updateFlag) {

                $remote_src = $this->get_image_ref_src_m2s($category_image['id']);
                $response   = wp_remote_request($remote_src . '?t=' . time(), ['method' => 'HEAD', 'timeout' => 2]);

                if (!is_wp_error($response) && wp_remote_retrieve_response_code($response) == 404) {
                    $image_data = ['src' => $category_image['src']];
                } else {
                    $image_data = ['id' => $ref_id];
                }

            } else {
                $image_data = ['src' => $category_image['src']];
            }
        }

        $create_category_data['image'] = $image_data;

        $category_ref_id = get_term_meta($term_id, '_mipl_wc_sync_ref_term_id', true);

        try {
            $subsite_result = $this->fetch_client('subsite')->get('products/categories', [
                'slug' => $create_category_data['slug']
            ]);
        } catch (\Throwable $e) {
            $subsite_result = [];
            $this->error[] = mipl_wc_sync_get_error_message($e);
        }

        $exists_by_slug = (!empty($subsite_result) && isset($subsite_result[0]->id));

        if ($exists_by_slug && empty($category_ref_id)) {

            try {
                $category_subsite_response = $this->fetch_client('subsite')->put('products/categories/' . $subsite_result[0]->id, $create_category_data);

                update_term_meta($term_id, '_mipl_wc_sync_ref_term_id', $category_subsite_response->id);
            } catch (\Throwable $e) {
                $this->error[] = mipl_wc_sync_get_error_message($e);
            }

        } elseif (!$exists_by_slug && !empty($category_ref_id)) {

            $status_code = '';
            $details     = mipl_wc_sync_fetch_single_site_details('subsite');

            if (!empty($details)) {
                $url = rtrim($details['url'], '/') . '/' . $details['prefix']
                    . '/wc/v3/products/categories/' . $category_ref_id
                    . "?consumer_key={$details['key']}&consumer_secret={$details['secret']}";

                $check = wp_remote_get($url);
                $status_code = wp_remote_retrieve_response_code($check);
            }

            try {
                if ($status_code == 200) {
                    $category_subsite_response = $this->fetch_client('subsite')->put('products/categories/' . $category_ref_id, $create_category_data);
                } else {
                    $category_subsite_response = $this->fetch_client('subsite')->post('products/categories', $create_category_data);

                    update_term_meta($term_id, '_mipl_wc_sync_ref_term_id', $category_subsite_response->id);
                }
            } catch (\Throwable $e) {
                $this->error[] = mipl_wc_sync_get_error_message($e);
            }

        } elseif (empty($category_ref_id)) {

            try {
                $category_subsite_response = $this->fetch_client('subsite')->post('products/categories', $create_category_data);

                update_term_meta($term_id, '_mipl_wc_sync_ref_term_id', $category_subsite_response->id);
            } catch (\Throwable $e) {
                $this->error[] = mipl_wc_sync_get_error_message($e);
            }

        } else {

            try {
                $category_subsite_response = $this->fetch_client('subsite')->put('products/categories/' . $category_ref_id, $create_category_data);
            } catch (\Throwable $e) {
                $this->error[] = mipl_wc_sync_get_error_message($e);
            }
        }

        $status  = empty($this->error) ? "Success" : "Failed";
        $message = ($status === "Success")
            ? "Product category sync completed! Name: " . $create_category_data['name']
            : "Product category sync incompleted!";

        $subsite_ref_id = '';

        if (!empty($category_subsite_response)) {
            $this->synced_term_ids[] = $term_id;
            $subsite_ref_id = $category_subsite_response->id;

            $this->save_image_data_m2s($term_id, $category_subsite_response);
        }

        mipl_wc_sync_save_log([
            'time'         => current_time('Y-m-d h:i:s'),
            'type'         => 'Product Categories',
            'id'           => $term_id,
            'reference-id' => $subsite_ref_id,
            'site-from'    => 'Mainsite',
            'site-to'      => 'Subsite',
            'message'      => $message,
            'status'       => $status,
        ]);

    }


    //
    function save_image_data_m2s($term_id,$response) {
        
        if (empty($response) || !isset($response->image)) {
            return;
        }

        $local_thumb_id = get_term_meta($term_id, 'thumbnail_id', true);
        if (empty($local_thumb_id)) {
            return;
        }

        update_post_meta($local_thumb_id,'_mipl_wc_sync_attachment_synced_time',current_time('mysql', true));

        $image = $response->image;

        if (!empty($image) && isset($image->id, $image->src)) {
            update_post_meta($local_thumb_id, '_mipl_wc_sync_attachment_ref_id', $image->id);
            update_post_meta($local_thumb_id, '_mipl_wc_sync_attachment_ref_src', $image->src);
        }
        
    }

    // Sync product subsite to mainsite
    function sync_product_subsite_to_mainsite($product_data) {

        if (empty($product_data)) {
            return false;
        }

        if( $product_data['type'] == 'variation' ){

            $sub_variation_id = $product_data['id'];
            $mainsite_variation_id = mipl_wc_sync_get_post_meta('_mipl_wc_sync_variation_ref_id', $sub_variation_id);
            $last_synced = get_post_meta($mainsite_variation_id, "_mipl_wc_sync_updated_product_save", true);

            if (!empty($last_synced) && $last_synced == 'yes') {
                delete_post_meta($mainsite_variation_id, "_mipl_wc_sync_updated_product_save");
                return;
            }

            $stock_synced_flag = get_post_meta($mainsite_variation_id, "_mipl_wc_sync_order_stock_status", true);
            
            if (!empty($stock_synced_flag) && $stock_synced_flag == 'yes') {
                delete_post_meta($mainsite_variation_id, "_mipl_wc_sync_order_stock_status");
                return;
            }

            $subsite_product_id = $product_data['parent_id'];
            $mainsite_product_id = mipl_wc_sync_get_post_meta('_mipl_wc_sync_product_reference_id', $subsite_product_id);
            if( empty($mainsite_product_id) ){ return; }

            $this->update_signal_variation_subsite_to_mainsite($mainsite_product_id, $subsite_product_id, $product_data['id']);

            die();

        }

        $subsite_product_id = $product_data['id'];
        $mainsite_product_id = mipl_wc_sync_get_post_meta('_mipl_wc_sync_product_reference_id', $subsite_product_id);
        $last_synced = get_post_meta($mainsite_product_id, "_mipl_wc_sync_updated_product_save", true);

        if (!empty($last_synced) && $last_synced == 'yes') {
            delete_post_meta($mainsite_product_id, "_mipl_wc_sync_updated_product_save");
            return;
        }

        $stock_synced_flag = get_post_meta($mainsite_product_id, "_mipl_wc_sync_order_stock_status", true);

        if (!empty($stock_synced_flag) && $stock_synced_flag == 'yes') {
            delete_post_meta($mainsite_product_id, "_mipl_wc_sync_updated_product_save");
            return;
        }

        $saved_settings = get_option('_mipl_wc_sync_settings');
        if (!empty($saved_settings)) {
            $saved_settings = json_decode($saved_settings, true);
        }else{
            $saved_settings = array();
        }

        $subsite_url = "";
        if (isset($saved_settings['subsite_url']) && !empty($saved_settings['subsite_url'])) {
            $subsite_url = $saved_settings['subsite_url'];
        }

        $sync_setting = mipl_wc_sync_product_sync_setting();

        if (in_array("categories", $sync_setting)) {
            $this->fetch_parent_categories_subsite_to_mainsite($product_data['categories']);
            $categories = [];
            foreach ($product_data['categories'] as $category_info) {
    
                $meta_key = '_mipl_wc_sync_ref_term_id';
                $meta_value = $category_info['id'];
                $mainsite_cat_id = mipl_wc_sync_fetch_term_meta_by_id($meta_key, $meta_value);
                
                if (!empty($mainsite_cat_id)) {
                    $categories[] = array('id' => $mainsite_cat_id);
                }
            }
            $product_data['categories'] = $categories;
        } else {
            unset($product_data['categories']);
        }
        
        if (in_array("brands", $sync_setting)) {
            $this->get_product_brands_sub_to_main($product_data['brands']);

            $brands = [];
            if(!empty($product_data['brands'])){

                foreach ($product_data['brands'] as $brand_data) {

                    $brand_id = $brand_data['id'];
        
                    $mainsite_brand_id = mipl_wc_sync_fetch_term_meta_by_id('_mipl_wc_sync_ref_brand_id', $brand_id);

                    if (!empty($mainsite_brand_id)) {
                        $brands[] = $mainsite_brand_id;
                    }
                }
            }

            $product_data['brands'] = $brands;
        } else {
            unset($product_data['brands']);
        }

        $attribute_sync_filter = mipl_wc_sync_get_sync_setting("product_sync_create_attribute");

        if ($attribute_sync_filter =='1' && in_array('attributes',$sync_setting)) {
            $this->auto_sync_attributes_sub_to_main($product_data['attributes']);
        }

        if(!empty($product_data['attributes'])){
            $new_attribute_data = [];
            foreach($product_data['attributes'] as $attribute_data){
                unset($attribute_data['id']);
                $new_attribute_data[] = $attribute_data;
            }

            $product_data['attributes']=$new_attribute_data;

        }

        if(!in_array('attributes',$sync_setting)){
            unset($product_data['attributes']);
        }

        $product_data['meta_data'] = $this->sync_meta_data_sub_to_main($product_data['meta_data']);

        if(!empty($product_data) && !in_array('price',$sync_setting)){
            unset($product_data['regular_price']);
            unset($product_data['sale_price']);
        }

        if(!empty($product_data) && !in_array('stock',$sync_setting)){
            unset($product_data['stock_quantity']);
        }

        if(!empty($product_data) && !in_array("tags",$sync_setting)){
            unset($product_data['tags']);
        }

        if (in_array("upsells", $sync_setting)) {
            if (!empty($product_data['upsell_ids'])) {
                $upsell_ids = array();
                foreach ($product_data['upsell_ids'] as $key => $upsell_pro_id) {
                    $meta_key = '_mipl_wc_sync_product_reference_id';
                    $meta_value = $upsell_pro_id;
                    $mainsite_upsell_pro_id = mipl_wc_sync_get_post_meta($meta_key, $meta_value);

                    if (!empty($mainsite_upsell_pro_id)) {
                        $upsell_ids[] = $mainsite_upsell_pro_id;
                    } else {
                        $meta_key = '_mipl_wc_sync_variation_ref_id';
                        $meta_value = $upsell_pro_id;
                        $pro_variation_id = mipl_wc_sync_get_post_meta($meta_key, $meta_value);
                        $upsell_ids[] = $pro_variation_id;
                    }
                }

                $product_data['upsell_ids'] = $upsell_ids;
            } 
        }else {
            unset($product_data['upsell_ids']);
        }

        if (in_array("crosssells", $sync_setting)) {
            if (!empty($product_data['cross_sell_ids'])) {
                $cross_sell_ids = array();
                foreach ($product_data['cross_sell_ids'] as $key => $cross_sell_pro_id) {

                    $meta_key = '_mipl_wc_sync_product_reference_id';
                    $meta_value = $cross_sell_pro_id;
                    $mainsite_cross_sell_pro_id = mipl_wc_sync_get_post_meta($meta_key, $meta_value);

                    if (!empty($mainsite_cross_sell_pro_id)) {
                        $cross_sell_ids[] = $mainsite_cross_sell_pro_id;
                    } else {
                        $meta_key = '_mipl_wc_sync_variation_ref_id';
                        $meta_value = $cross_sell_pro_id;
                        $pro_variation_id = mipl_wc_sync_get_post_meta($meta_key, $meta_value);
                        $cross_sell_ids[] = $pro_variation_id;
                    }

                    $product_data['cross_sell_ids'] = $cross_sell_ids;
                }
            } 
        }else {
            unset($product_data['cross_sell_ids']);
        }

        if (!empty($product_data['grouped_products'])) {
            $grouped_ids = array();
            foreach ($product_data['grouped_products'] as $key => $grouped_pro_id) {

                $meta_key = '_mipl_wc_sync_product_reference_id';
                $meta_value = $grouped_pro_id;
                $mainsite_grouped_pro_id = mipl_wc_sync_get_post_meta($meta_key, $meta_value);

                $grouped_ids[] = $mainsite_grouped_pro_id;
            }
            $product_data['grouped_products'] = $grouped_ids;
        }

        $media_data = get_post_meta($mainsite_product_id, '_mipl_wc_sync_site_reference_media_details', true);
        $saved_media_data = array();
        if (!empty($media_data)) {
            $saved_media_data = json_decode($media_data);
        }

        if (!empty($product_data['images'])) {
            if (in_array("images", $sync_setting)) {

                $images_ids = array_column($product_data['images'], 'id');

                $diff_media = array_diff_assoc($images_ids, $saved_media_data);

                if (empty($diff_media) && sizeof($images_ids) === sizeof($saved_media_data)) {

                    if (sizeof($images_ids) === 1 && sizeof($saved_media_data) === 1) {
                        $this->media_array = $images_ids;
                        $site_url = rtrim($subsite_url, '/');
                        $request_saved_time = mipl_wc_sync_fetch_saved_request_timeout();
                        $product_json_response = wp_remote_get($site_url . '/wp-json/wp/v2/product/' . $subsite_product_id, array('timeout' => $request_saved_time, 'sslverify' => false));
                        $media_response = wp_remote_retrieve_body($product_json_response);

                        $site_product_image_id = '';
                        if (!is_wp_error($media_response)) {
                            $media_data = json_decode($media_response, true);
                            if (isset($media_data['featured_media']) && !empty($media_data['featured_media'])) {
                                $site_product_image_id = $media_data['featured_media'];
                            }
                        }

                        $image_data = $product_data['images'][0];
                        $image_id = $image_data['id'];

                        $featured_image = array();
                        if ($site_product_image_id == $image_id) {
                            unset($product_data['images'][0]);
                            $featured_image[] = ['src' => $image_data['src']];
                        } else {
                            $upload_url = wp_upload_dir();
                            $upload_url = $upload_url['baseurl'];
                            $placeholder_image = $upload_url . '/' . 'woocommerce-placeholder.png';
                            $featured_image[] = ['src' => $placeholder_image];
                        }

                        $image_gallary_src = array();
                        foreach ($product_data['images'] as $gallary_image) {
                            $image_gallary_src[]['src'] = $gallary_image['src'];
                        }

                        $product_data['images'] = array_merge($featured_image, $image_gallary_src);
                    } else {
                        $this->media_array = array();
                        unset($product_data['images']);
                    }
                } else {

                    $this->media_array = $images_ids;
                    $site_url = rtrim($subsite_url, '/');
                    $request_saved_time = mipl_wc_sync_fetch_saved_request_timeout();
                    $product_json_response = wp_remote_get($site_url . '/wp-json/wp/v2/product/' . $subsite_product_id, array('timeout' => $request_saved_time, 'sslverify' => false));
                    $media_response = wp_remote_retrieve_body($product_json_response);

                    $site_product_image_id = '';
                    if (!is_wp_error($media_response)) {
                        $media_data = json_decode($media_response, true);
                        if (isset($media_data['featured_media']) && !empty($media_data['featured_media'])) {
                            $site_product_image_id = $media_data['featured_media'];
                        }
                    }

                    $image_data = $product_data['images'][0];
                    $image_id = $image_data['id'];

                    $featured_image = array();
                    if ($site_product_image_id == $image_id) {
                        unset($product_data['images'][0]);
                        $featured_image[] = ['src' => $image_data['src']];
                    } else {
                        $upload_url = wp_upload_dir();
                        $upload_url = $upload_url['baseurl'];
                        $placeholder_image = $upload_url . '/' . 'woocommerce-placeholder.png';
                        $featured_image[] = ['src' => $placeholder_image];
                    }

                    $image_gallary_src = array();
                    foreach ($product_data['images'] as $gallary_image) {
                        $image_gallary_src[]['src'] = $gallary_image['src'];
                    }

                    $product_data['images'] = array_merge($featured_image, $image_gallary_src);
                }
            } else {
                unset($product_data['images']);
            }
        } else {

            $product_data['images'] = array();
            if (!empty($saved_media_data)) {
                update_post_meta($mainsite_product_id, '_mipl_wc_sync_reference_media_details', wp_json_encode($product_data['images']));
            }
        }

        $product_data['sku'] = apply_filters('mipl_wc_sync_apply_sku_s2m',$product_data['sku']);
        
        $matched_product_id = "";

        if (!empty($product_data['sku'])) {

            $matched_sku_product = wc_get_product_id_by_sku( $product_data['sku'] );
            if(!empty($matched_sku_product)){
                $matched_product_id = $matched_sku_product;
            }

        }

        if (empty($matched_product_id) && !empty($product_data['slug'])) {

            $matched_slug_data = get_page_by_path( $product_data['slug'], OBJECT, 'product' );
            if(!empty($matched_slug_data)){
                $matched_product = $matched_slug_data;
                $matched_product_id = $matched_product->ID;
            }
        
        }

        $reference_details = get_post_meta($mainsite_product_id, '_mipl_wc_sync_reference_details', true);

        $variation_data = $product_data['variations'];

        unset($product_data['id']);
        unset($product_data['variations']);

        if (!empty($reference_details)) {

            $reference_data = json_decode($reference_details);
            foreach ($reference_data as $meta_value) {

                $ref_info = (array) $meta_value;
                if ($ref_info['status'] == 'synced') {

                    $product_response = mipl_wc_json_update_item("products/".$mainsite_product_id,$product_data);

                    if(!empty($product_response) && !empty($product_response['status']) && $product_response['status'] == 'success'){
                        $updated_product_response = $product_response['data'];
                        if(!empty($updated_product_response)){

                            $mainsite_synced_id = $updated_product_response['id'];
        
                            $status = "Success";
                            $message = "Update product sync completed! Product Name: " . $product_data['name'];

                        }
                    }else{
                        $status = "Failed";
                        $message = "Update product sync incompleted! " . $product_response['error_message'];
                    }

                }
            }
        } else {

            if (empty($matched_product_id)) {

                $product_response = mipl_wc_json_create_item("products",$product_data);
                if(!empty($product_response) && !empty($product_response['status']) && $product_response['status'] == 'success'){
                    $created_product_response = $product_response['data'];
                    if(!empty($created_product_response)){

                        $mainsite_synced_id = $created_product_response['id'];
                        update_post_meta($mainsite_synced_id, '_mipl_wc_sync_product_first_created_site', sanitize_text_field("subsite"));

                        $status = "Success";
                        $message = "Create product sync completed! Product Name: " . $product_data['name'];
                    }
                }else{
                    $status = "Failed";
                    $message = "Create product sync incompleted! " . $product_response['error_message'];
                }
  
            } else {
        
                $product_response = mipl_wc_json_update_item("products/".$matched_product_id,$product_data);

                if(!empty($product_response) && !empty($product_response['status']) && $product_response['status'] == 'success'){
                    $updated_product_response = $product_response['data'];
                    if(!empty($updated_product_response)){

                        $mainsite_synced_id = $updated_product_response['id'];

                        $status = "Success";
                        $message = "Update product sync completed! Product Name: " . $product_data['name'];

                    }
                }else{
                    $status = "Failed";
                    $message = "Update product sync incompleted!" . $product_response['error_message'];
                }

            }
        }

        $csv_array = [
            'time' => current_time('Y-m-d h:i:s'),
            'type' => 'Product',
            'id' => $mainsite_synced_id,
            'reference-id' => $subsite_product_id,
            'site-from' => 'Subsite',
            'site-to' => 'Mainsite',
            'message' => $message,
            'status' => $status,
        ];
        
        if (!empty($csv_array)) {
            mipl_wc_sync_save_log($csv_array);
        }

        if(empty($mainsite_synced_id)){
            return false;
        }

        update_post_meta($mainsite_synced_id, '_mipl_wc_sync_ref_product_id', sanitize_text_field($subsite_product_id));
        update_post_meta($mainsite_synced_id, '_mipl_wc_sync_product_subsite', sanitize_text_field('Subsite'));
        update_post_meta($mainsite_synced_id, '_mipl_wc_sync_product_reference_id', sanitize_text_field($subsite_product_id));
        $saving_product[$subsite_product_id . '_' . 'subsite'] = array('id' => $subsite_product_id, 'site' => 'subsite', 'status' => 'synced');
        update_post_meta($mainsite_synced_id, '_mipl_wc_sync_reference_details', wp_json_encode($saving_product));
        update_post_meta($mainsite_synced_id, '_mipl_wc_sync_reference_media_details', wp_json_encode($this->media_array));

        // set_variations_subsite_to_mainsite
        $this->set_variations_subsite_to_mainsite($mainsite_synced_id, $subsite_product_id, $variation_data);
    
    }


    // Using webhook response store last updated products ids form subsite
    function store_last_updated_products_ids($product_id = "") {

        $saved_product_ids = get_option('_mipl_wc_sync_scheduled_product_ids_s2m');

        if (empty($saved_product_ids)) {
            $saved_product_ids = array();
        } else {
            $saved_product_ids = json_decode($saved_product_ids, true);
        }

        if (isset($saved_product_ids)) {
            if (in_array($product_id, $saved_product_ids)) {
                return false;
            }
        } else {
            $saved_product_ids = array();
        }

        array_push($saved_product_ids, $product_id);

        update_option('_mipl_wc_sync_scheduled_product_ids_s2m', wp_json_encode($saved_product_ids));
    }


    // Auto sync attributes sub to main
    function auto_sync_attributes_sub_to_main($attribute_data){

        if(empty($attribute_data)){
            return;
        }

        foreach($attribute_data as $value){

            if($value['id'] == 0){
                continue;
            }

            $create_data = array(
                'name' => $value['name'],
                'slug' => $value['slug']
            );

            $this->common_func_create_attribute_sub_to_main($value['id'],$create_data);

        }

        //
        $this->after_attribute_sync_synced_its_term_sub_to_main($value['id'],$value['slug']);

    }


    // Auto sync terms sub to main
    function after_attribute_sync_synced_its_term_sub_to_main($att_id,$slug_name) { 
       
        $attributes_list = $this->get_all_subsite_attributes();

        if(!in_array($slug_name,$attributes_list)){
            return false;
        }
        
        $attribute_id = array_search($slug_name, $attributes_list);

        if ($attribute_id) {
           
            try{
                $terms = $this->fetch_client("subsite")->get("products/attributes/{$attribute_id}/terms");
            } catch (\Throwable $e) {
                $this->error[] = mipl_wc_sync_get_error_message($e);
            }

            if(!empty($terms)){
                foreach ($terms as $term) {
                    $term_id = $term->id;
                    $this->common_func_create_update_term_sub_to_main($term_id, $att_id,$slug_name);
                }
            }
        } 
    }

    
    //  Common function for update terms
    function common_func_create_update_term_sub_to_main($term_id, $taxonomy_id, $taxonomy) { 

        try {
            $terms_data = $this->fetch_client("subsite")->get("products/attributes/$taxonomy_id/terms/$term_id");
        } catch (\Throwable $e) {
            $this->error[] = mipl_wc_sync_get_error_message($e);
        }
        
        if(empty($terms_data)){
            return;
        }

        $main_term_id = mipl_wc_sync_fetch_term_meta_by_id('_mipl_wc_sync_ref_attribute_term_id',$terms_data->id);

        unset($terms_data->id);
        
        $attributes = wc_get_attribute_taxonomies();

        if(!empty($attributes)){
            foreach ( $attributes as $attribute ) {
                if ( 'pa_'.$attribute->attribute_name === $taxonomy ) {
                    $main_attribute_id = $attribute->attribute_id;
                }
            }
        } 

        if(empty($main_attribute_id)){
            return;
        }
    
        if(empty($main_term_id)) {
            $this->common_func_create_terms_sub_to_main($term_id,$main_attribute_id,$taxonomy,$terms_data);
            return;
        }

        $terms_data->attribute_id = $main_attribute_id;

        $term_array = json_decode(wp_json_encode($terms_data), true);

        $terms_response = mipl_wc_json_update_item("products/attributes/$main_attribute_id/terms/".$main_term_id,$term_array);

        if (!empty($terms_response) && $terms_response['status']=="success") {
            $status = "Success";
            $message = "Update Attribute Terms Sync Completed!";
        } else {
            $status = "Failed";
            $message = "Update Attribute Terms Sync Incompleted!";
        }
    
        mipl_wc_sync_save_log([
            'time' => current_time('Y-m-d h:i:s'),
            'type' => 'Product Attributes Terms',
            'id' => $main_term_id,
            'reference-id' => $term_id,
            'site-from' => "Subsite",
            'site-to' => 'Mainsite',
            'message' => $message,
            'status' => $status,
        ]);

    }


    // Common function for create terms
    function common_func_create_terms_sub_to_main($term_id,$main_attribute_id,$taxonomy,$terms_data){
    
        if(empty($main_attribute_id)){
           return;
        }
        
        $terms_data->attribute_id = $main_attribute_id;

        $term_array = json_decode(wp_json_encode($terms_data), true);

        $terms_response = mipl_wc_json_create_item("products/attributes/$main_attribute_id/terms",$terms_data);

        $term_ref_id = "";

        if (!empty($terms_response) && $terms_response['status']=="success") {

            $created_term_data = $terms_response['data'];
            $term_ref_id = $created_term_data['id'];
            update_term_meta($term_ref_id,'_mipl_wc_sync_ref_attribute_term_id', $term_id);

            $status = "Success";
            $message = "Create Attribute Terms Sync Completed!";
        } else {
            $status = "Failed";
            $message = "Create Attribute Terms Sync Incompleted!";
        }

        mipl_wc_sync_save_log([
            'time' => current_time('Y-m-d h:i:s'),
            'type' => 'Product Attributes Terms',
            'id' => $term_ref_id,
            'reference-id' => $term_id,
            'site-from' => 'Subsite',
            'site-to' => 'Mainsite',
            'message' => $message,
            'status' => $status,
        ]);

    }


    // Auto sync attributes sub to main
    function common_func_create_attribute_sub_to_main($att_id,$data){

        if (taxonomy_exists($data['slug'])) {

            if ( strpos( $data['slug'], 'pa_' ) !== 0 ) {
                return;
            }

            $update_att_id ="";
            
            $attributes = wc_get_attribute_taxonomies();
            if(!empty($attributes)){
                foreach ( $attributes as $attribute ) {
                    if ( 'pa_'.$attribute->attribute_name == $data['slug'] ) {
                        $update_att_id = $attribute->attribute_id;
                    }
                }
            }

            $this->common_func_update_attribute_sub_to_main($att_id,$update_att_id,$data,$data['slug']);
            return;

        }else{

            $attribute_id = wc_create_attribute([
                'name'         => $data['name'],
                'slug'         => $data['slug'],
                'type'         => 'select',
                'order_by'     => 'menu_order',
                'has_archives' => false,
            ]);
            
            if (!is_wp_error($attribute_id)) {

                register_taxonomy(
                    $data['slug'],
                    ['product'],
                    [
                        'hierarchical' => true,
                        'show_ui'      => false,
                        'query_var'    => true,
                        'rewrite'      => false,
                    ]
                );

                $status = "Success";
                $message = "Create product attribute Sync Completed!";
            }else{
                $status = "Failed";
                $message = "Create product attribute Sync Incompleted!";
            }

            mipl_wc_sync_save_log([
                'time' => current_time('Y-m-d h:i:s'),
                'type' => 'Product Attributes',
                'id' => $attribute_id,
                'reference-id' => $att_id,
                'site-from' => "Subsite",
                'site-to' => 'Mainsite',
                'message' => $message,
                'status' => $status,
            ]);
        }

    }


    // Auto update attributes sync sub to main
    function common_func_update_attribute_sub_to_main($att_id,$attribute_ref_id,$data, $slug){

        if(empty($attribute_ref_id)){ return; }

        $product_response = mipl_wc_json_update_item("products/attributes/".$attribute_ref_id,$data);

        if (!empty($product_response) && !empty($product_response['status'] && $product_response['status']=="success")) {
            $status = "Success";
            $message = "Update product attribute sync completed!";
        } else {
            $status = "Failed";
            $message = "Update product attribute sync incompleted!";
        }

        mipl_wc_sync_save_log([
            'time' => current_time('Y-m-d h:i:s'),
            'type' => 'Product Attributes',
            'id' => $attribute_ref_id,
            'reference-id' => $att_id,
            'site-from' => 'Subsite',
            'site-to' => 'Mainsite',
            'message' => $message,
            'status' => $status,
        ]);
       
    }
    

    //Fetch product brands subsite
    function get_product_brands_sub_to_main($brands){
       
        if(empty($brands)){
            return array();
        }

        foreach($brands as $brand_data){

            $brand_id =$brand_data['id'];
              
            $this->parent_brand_ids[] = $brand_id;

            do {

                try {
                    $brand_response = $this->fetch_client("subsite")->get('products/brands/' . $brand_id);
                } catch (\Throwable $e) {
                    $this->error[] = mipl_wc_sync_get_error_message($e);
                }

                if (!empty($brand_response)) {

                    $brand_id = $brand_response->parent;

                    if ($brand_id != 0) {

                        $this->parent_brand_ids[] = $brand_id;

                    }
                }
            } while ($brand_id != 0);
        }

        if (!empty($this->parent_brand_ids)) {
            $nested_brand_ids = array_reverse($this->parent_brand_ids);
            $this->sync_brands_subsite_to_mainsite($nested_brand_ids);
        }

    }
    
    //
    function sync_brands_subsite_to_mainsite($brand_ids){
        
        foreach ($brand_ids as $brand_id) {

            try {
                $brand_response = $this->fetch_client("subsite")->get('products/brands/' . $brand_id);
            } catch (\Throwable $e) {
                $this->error[] = mipl_wc_sync_get_error_message($e);
            }

            $mainsite_brand_id = '';

            $mainsite_brand_id = mipl_wc_sync_fetch_term_meta_by_id('_mipl_wc_sync_ref_brand_id', $brand_id);

            if (!empty($mainsite_brand_id)) {
                continue;
            }

            $brand_parent_id = $brand_response->parent;

            if (!empty($brand_parent_id)) {

                $parent_brand_id = mipl_wc_sync_fetch_term_meta_by_id('_mipl_wc_sync_ref_brand_id', $brand_parent_id);

                $brand_response->parent = $parent_brand_id;

            }

            if (isset($brand_response->image) && !empty($brand_response->image)) {
                $images = $brand_response->image;

                unset($images->id);
                $brand_response->image = $images;
            }

            unset($brand_response->id);

            $main_brand_response = mipl_wc_json_get_items("products/brands",['slug'=>$brand_response->slug]);

            if (!empty($main_brand_response)) {

                if(isset($main_brand_response['data']) && !empty($main_brand_response['data'])){

                    $main_brand_response = $main_brand_response['data'];

                    $mainsite_brand_id = $main_brand_response[0]['id'];
                    update_term_meta($mainsite_brand_id, '_mipl_wc_sync_ref_brand_id', $brand_id);
                    
                }else{

                $brand_result = mipl_wc_json_create_item('products/brands',$brand_response);

                if(!empty($brand_result) && !empty($brand_result['status']) && $brand_result['status'] == 'success'){

                    $created_brand_res = $brand_result['data'];

                    if(!empty($created_brand_res)){

                        $created_brand_id = $created_brand_res['id'];

                        update_term_meta($created_brand_id, '_mipl_wc_sync_ref_brand_id', $brand_id);

                        $status = "Success";
                        $message = "Product brand sync completed!";
                    }
                }else{

                    $status = "Failed";
                    $message = "Product brand sync incompleted! ".$brand_result['error_message'];
                }

                $csv_array = [
                    'time' => current_time('Y-m-d h:i:s'),
                    'type' => 'Product Brands',
                    'id' => $created_brand_id,
                    'reference-id' => $brand_id,
                    'site-from' => 'Subsite',
                    'site-to' => 'Mainsite',
                    'message' => $message,
                    'status' => $status,
                ];

                if (!empty($csv_array)) {
                    mipl_wc_sync_save_log($csv_array);
                }
                }

            } else {

                $brand_result = mipl_wc_json_create_item('products/brands',$brand_response);

                if(!empty($brand_result) && !empty($brand_result['status']) && $brand_result['status'] == 'success'){

                    $created_brand_res = $brand_result['data'];

                    if(!empty($created_brand_res)){

                        $created_brand_id = $created_brand_res['id'];

                        update_term_meta($created_brand_id, '_mipl_wc_sync_ref_brand_id', $brand_id);

                        $status = "Success";
                        $message = "Product brand sync completed!";
                    }
                }else{

                    $status = "Failed";
                    $message = "Product brand sync incompleted! ".$brand_result['error_message'];
                }

                $csv_array = [
                    'time' => current_time('Y-m-d h:i:s'),
                    'type' => 'Product Brands',
                    'id' => $created_brand_id,
                    'reference-id' => $brand_id,
                    'site-from' => 'Subsite',
                    'site-to' => 'Mainsite',
                    'message' => $message,
                    'status' => $status,
                ];

                if (!empty($csv_array)) {
                    mipl_wc_sync_save_log($csv_array);
                }
            }   
            
        }

    }

    // Fetch parent categories subsites
    function fetch_parent_categories_subsite_to_mainsite($categories_data) {

        foreach ($categories_data as $categories) {

            $this->category_id = $categories['id'];

            $this->parent_category_ids[] = [
                'id' => $categories['id'],
                'slug' => $categories['slug']
            ];

            do {

                try {
                    $category_response = $this->fetch_client('subsite')->get('products/categories/' . $this->category_id);
                } catch (\Throwable $e) {
                    $this->error[] = mipl_wc_sync_get_error_message($e);
                }

                if (!empty($category_response)) {
                    $this->category_id = $category_response->parent;

                    if ($this->category_id != 0) {

                        $this->parent_category_ids[] = [
                            'id' => $this->category_id,
                            'slug' => $category_response->slug
                        ];
                    }
                }
            } while ($this->category_id != 0);
        }

        if (!empty($this->parent_category_ids)) {
            $nested_categories_data = array_reverse($this->parent_category_ids);
            $this->sync_categories_subsite_to_mainsite($nested_categories_data);
        }
    }

    // Sync categories subsite to mainsite
    function sync_categories_subsite_to_mainsite($categories_data) {

        foreach ($categories_data as $categories) {

            $sub_cat_id = $categories['id'];
            $sub_cat_slug = $categories['slug'];

            $search = array('slug' => $sub_cat_slug);

            try {
                $cat_response = $this->fetch_client('subsite')->get('products/categories/' . $sub_cat_id);
            } catch (\Throwable $e) {
                $this->error[] = mipl_wc_sync_get_error_message($e);
            }

            $mainsite_cat_id = '';

            $meta_key = '_mipl_wc_sync_ref_term_id';
            $meta_value = $sub_cat_id;
            $mainsite_cat_id = mipl_wc_sync_fetch_term_meta_by_id($meta_key, $meta_value);

            if (!empty($mainsite_cat_id)) {
                continue;
            }

            $sub_parent_id = $cat_response->parent;

            if (!empty($sub_parent_id)) {
                $meta_key = '_mipl_wc_sync_ref_term_id';
                $meta_value = $sub_parent_id;
                $parent_cat_id = mipl_wc_sync_fetch_term_meta_by_id($meta_key, $meta_value);

                $cat_response->parent = $parent_cat_id;
            }

            if (isset($cat_response->image) && !empty($cat_response->image)) {
                $images = $cat_response->image;
                unset($images->id);
                $cat_response->image = $images;
            }

            unset($cat_response->id);

            if ($sub_cat_slug == 'uncategorized') {

                $main_cat_response = mipl_wc_json_get_items("products/categories",['slug'=>$sub_cat_slug]);

                if(!empty($main_cat_response) && !empty($main_cat_response['status']) && $main_cate_response['status'] == 'error'){
                    return false;
                }

                if (!empty($main_cat_response) && isset($main_cat_response['data'])) {
                    $main_cat_response = $main_cat_response['data'];
                    $uncategorized_id = $main_cat_response[0]['id'];
                    update_term_meta($uncategorized_id, '_mipl_wc_sync_ref_term_id', $sub_cat_id);
                }else{

                    $category_response = mipl_wc_json_create_item('products/categories',$cat_response);
                    if(!empty($category_response) && !empty($category_response['status']) && $category_response['status'] == 'success'){
                        $created_category_res = $category_response['data'];
                        if(!empty($created_category_res)){

                            $category_name = $created_category_res['name'];
                            $category_id = $created_category_res['id'];
                            update_term_meta($category_id, '_mipl_wc_sync_ref_term_id', $sub_cat_id);

                            $status = "Success";
                            $message = "Product category sync completed! Name: " . $category_name;
                        }
                    }else{
                        $status = "Failed";
                        $message = "Product category sync incompleted! ".$category_response['error_message'];
                    }

                    if (!empty($csv_array)) {
                        mipl_wc_sync_save_log($csv_array);
                    }

                }

            }

            if (empty($mainsite_cat_id) && $sub_cat_slug != 'uncategorized') {

                $category_response = mipl_wc_json_create_item('products/categories',$cat_response);
                if(!empty($category_response) && !empty($category_response['status']) && $category_response['status'] == 'success'){
                    $created_category_res = $category_response['data'];
                    if(!empty($created_category_res)){

                        $category_name = $created_category_res['name'];
                        $category_id = $created_category_res['id'];
                        update_term_meta($category_id, '_mipl_wc_sync_ref_term_id', $sub_cat_id);

                        $status = "Success";
                        $message = "Product category sync completed! Name: " . $category_name;
                    }
                }else{
                    $status = "Failed";
                    $message = "Product category sync incompleted! ".$category_response['error_message'];
                }

                if (!empty($csv_array)) {
                    mipl_wc_sync_save_log($csv_array);
                }
            }
        }
    }

    // Set variation subsite to mainsite new func
    function set_variations_subsite_to_mainsite_new($main_product_id, $site_product_id, $variations, $parent_sku) {

        add_filter( 'woocommerce_rest_check_permissions', function($permission, $context, $object_id, $post_type){
            if( $post_type == 'product_variation'){
                return true;
            }
            return $permission;
        }, 99, 4 );

        $sync_setting = mipl_wc_sync_product_sync_setting();

        if (!in_array("variations", $sync_setting)) {
            return false;
        }

        $saved_variations = get_post_meta($main_product_id, '_mipl_wc_sync_variations_details', true);

        $subsite_varitaions_details = array();
        if (empty($saved_variations)) {
            $varitaions_details = array();
        } else {
            $varitaions_details = json_decode($saved_variations, true);
            if(isset($varitaions_details[$site_product_id])){
                $subsite_varitaions_details = $varitaions_details[$site_product_id];
            }
        }

        $product = wc_get_product($main_product_id);
        $main_prod_var = [];
        if (!empty($product) && $product->is_type('variable')) {
            $main_prod_var = $product->get_children();
        }
    
        $new_sub_site_var = [];
        $update_main_site_var = [];
        foreach ($variations as $variation_id) {

            if( in_array($variation_id,$subsite_varitaions_details) ){
                
                $var_ref_id = array_search($variation_id,$subsite_varitaions_details);

                if( in_array($var_ref_id,$main_prod_var) ){
                    $update_main_site_var[$var_ref_id] = $variation_id;
                }else{
                    $new_sub_site_var[] = $variation_id;
                }
            }else{
                $new_sub_site_var[] = $variation_id;
            }
        }
         
        $update_prepare_main_site_var = array_keys($update_main_site_var);
        $main_site_del_var = array_diff($main_prod_var, $update_prepare_main_site_var);

        $variations_data = array();
        $subsite_image_data =[];

        $variations_data = array();

        if (!empty($variations)) {
            $max_run = mipl_wc_sync_get_batch_sizes('variation_batch');
            $variation_chunks = array_chunk($variations, $max_run);

            foreach ($variation_chunks as $variation_ids) {

                try {
                    $variation = $this->fetch_client("subsite")->get("products/$site_product_id/variations/", ['include' => $variation_ids,'per_page'=>100]);
                } catch (\Throwable $e) {
                    $this->error[] = mipl_wc_sync_get_error_message($e);
                }

                $variation_data = json_decode(wp_json_encode($variation), true);

                if (empty($variation_data)) {
                    continue;
                }

                $subsite_image_data =[];

                foreach ($variation_data as $variation) {

                    if(empty($variation)){
                        continue;
                    }

                    if (!in_array('sku', $sync_setting)) {
                        unset($variation['sku']);
                    }else{

                        if(!empty($parent_sku) && $parent_sku == $variation['sku']){
                            unset($variation['sku']);
                        }
                        
                    }

                    if(isset($variation['sku'])){
                        $variation['sku'] = apply_filters('mipl_wc_sync_apply_sku_s2m',$variation['sku']);
                    }   

                    if (!empty($variation) && !in_array('price', $sync_setting)) {
                        unset($variation['regular_price']);
                        unset($variation['sale_price']);
                    }

                    if (!empty($variation) && !in_array('description', $sync_setting)) {
                        unset($variation['description']);
                    }

                    if (!empty($variation) && !in_array('stock', $sync_setting)) {
                        unset($variation['stock_quantity']);
                        unset($variation['manage_stock']);           
                    }
           
                    $variation_id = $variation["id"];

                    $temp_var_array =[];

                    if (!empty($variation['image'])) {

                        $subsite_image_id = $variation['image']['id'];
                        $subsite_image_src  = $variation['image']['src'] ?? '';
                        $last_modify_time   = $variation['image']['date_modified_gmt'] ?? '';

                        $temp_var_array['subsite_image_id'] = $subsite_image_id;
                        $temp_var_array['subsite_image_src'] = $subsite_image_src;

                        $featured_ref_id = $this->get_image_ref_id_s2m($subsite_image_id);
                        $update_flag     = $this->get_images_update_flag_s2m($subsite_image_id, $last_modify_time);

                        $is_valid_attachment = (!empty($featured_ref_id) && ($attachment = get_post($featured_ref_id)) && $attachment->post_type == 'attachment');

                        if ($is_valid_attachment && !$update_flag) {
                            $variation['image'] = ['id' => $featured_ref_id];
                        } else {
                            $variation['image'] = ['src' => $subsite_image_src];
                        }

                        $subsite_image_data[$variation_id] = $temp_var_array;

                    }

                    if (!in_array("images", $sync_setting)) {
                        unset($variation['image']);
                    }
   
                    unset($variation["id"]);

                    $variation['parent_id']  = $main_product_id;
                    $variation['product_id'] = $main_product_id;

                    if ($variation['manage_stock'] == 'parent' && $variation['manage_stock'] !== true || $variation['manage_stock'] === false) {
                        $variation['manage_stock'] = false;
                    } else {
                        $variation['manage_stock'] = true;
                    }

                    $new_attributes = array();

                    if (!empty($variation['attributes']) && is_array($variation['attributes'])) {
                        foreach ($variation['attributes'] as $attribute_value) {
                            $ref_id = mipl_wc_sync_get_attr_ref($attribute_value['slug']);

                            $new_attributes[] = array(
                                'id'     => intval($ref_id['id']),
                                'name'   => isset($attribute_value['name']) ? $attribute_value['name'] : '',
                                'option' => isset($attribute_value['option']) ? $attribute_value['option'] : ''
                            );
                        }
                    }

                    $variation['attributes'] = $new_attributes;

                    $variations_data[$variation_id] = $variation;
                }
            }
        }

        $batch = [];

        $main_sub_ref = [];
        foreach($new_sub_site_var as $id){
            $variations_data[$id]['meta_data'][] = ['key'=>'_mipl_sync_sub_id','value'=>$id];
            // $main_sub_ref[$id] = null;
            $variations_data[$id]['product_id']=$main_product_id;
            $batch['create'][] = $variations_data[$id];
        }

        foreach($update_main_site_var as $id=>$sub_var_id){

            $variations_data[$sub_var_id]['product_id']=$main_product_id;
            $variations_data[$sub_var_id]['id']=$id;
            $variations_data[$sub_var_id]['meta_data'][] = ['key'=>'_mipl_sync_sub_id','value'=>$sub_var_id];
            $main_sub_ref[$id] = $sub_var_id;
            $batch['update'][] = $variations_data[$sub_var_id];

        }
    
        foreach($main_site_del_var as $id){
            $batch['delete'][] = ['id'=>$id,'product_id'=>$main_product_id];
        }

        $variation_response = mipl_wc_json_batch_items("products/$main_product_id/variations/batch",$batch);

        $variation_response = json_decode(wp_json_encode($variation_response), true);

        if(!empty($variation_response) && $variation_response['status'] == 'success'){

            $variation_response = $variation_response['data'];

            if(isset($variation_response['create'])){
            foreach($variation_response['create'] as $prod_obj){

                $prod_meta_data = $prod_obj['meta_data'];
    
                $prod_var_sub_id = '';
                foreach($prod_meta_data as $meta_data){
                    if($meta_data['key'] =='_mipl_sync_sub_id'){
                        $prod_var_sub_id = $meta_data['value'];
                        $main_sub_ref[  $prod_obj['id'] ] = $prod_var_sub_id;

                        update_post_meta($prod_obj['id'], '_mipl_wc_sync_variation_ref_id', $prod_var_sub_id);

                    }
                }

                mipl_wc_sync_save_log([
                    'time' => current_time('Y-m-d h:i:s'),
                    'type' => 'Product Variation',
                    'id' => $prod_obj['id'],
                    'reference-id' => $prod_var_sub_id,
                    'site-from' => 'Subsite',
                    'site-to' => 'Mainsite',
                    'message' => 'Create product variation sync completed!',
                    'status' => 'Success',
                ]);

                if(!empty($prod_obj['image'])){

                    $main_image_id = $prod_obj['image']['id'];
            
                    if(!empty($subsite_image_data) && isset($subsite_image_data[$subsite_id])){

                        $site_img_data = $subsite_image_data[$subsite_id];
            
                        $subsite_image_id =$site_img_data['subsite_image_id'];
                        $subsite_image_src =$site_img_data['subsite_image_src'];

                        update_post_meta($main_image_id, '_mipl_wc_sync_attachment_ref_id', $subsite_image_id);
                        update_post_meta($main_image_id, '_mipl_wc_sync_attachment_ref_src', $subsite_image_src);
                        update_post_meta($main_image_id, '_mipl_wc_sync_attachment_synced_time', current_time('mysql', true));
                    }

                }

            }
            }
            
            if(isset($variation_response['update'])){
            foreach($variation_response['update'] as $prod_obj){

                $prod_meta_data = $prod_obj['meta_data'];
                $prod_var_sub_id = '';
                foreach($prod_meta_data as $meta_data){
                    if($meta_data['key'] =='_mipl_sync_sub_id'){
                        $prod_var_sub_id = $meta_data['value'];

                        update_post_meta($prod_obj['id'], '_mipl_wc_sync_variation_ref_id', $prod_var_sub_id);
                    }
                }

                mipl_wc_sync_save_log([
                    'time' => current_time('Y-m-d h:i:s'),
                    'type' => 'Product Variation',
                    'id' => $prod_obj['id'],
                    'reference-id' => $prod_var_sub_id,
                    'site-from' => 'Subsite',
                    'site-to' => 'Mainsite',
                    'message' => 'Update product variation sync completed!',
                    'status' => 'Success',
                ]);

                if(!empty($prod_obj['image'])){

                    $main_image_id = $prod_obj['image']['id'];
            
                    if(!empty($subsite_image_data) && isset($subsite_image_data[$subsite_id])){

                        $site_img_data = $subsite_image_data[$subsite_id];
            
                        $subsite_image_id =$site_img_data['subsite_image_id'];
                        $subsite_image_src =$site_img_data['subsite_image_src'];

                        update_post_meta($main_image_id, '_mipl_wc_sync_attachment_ref_id', $subsite_image_id);
                        update_post_meta($main_image_id, '_mipl_wc_sync_attachment_ref_src', $subsite_image_src);
                        update_post_meta($main_image_id, '_mipl_wc_sync_attachment_synced_time', current_time('mysql', true));
                    }

                }

            }
            }
                
            if(isset($variation_response['delete'])){
            foreach($variation_response['delete'] as $prod_obj){

                $prod_meta_data = $prod_obj['meta_data'];
                $prod_var_sub_id = '';
                foreach($prod_meta_data as $meta_data){
                    if($meta_data['key'] =='_mipl_sync_sub_id'){
                        $prod_var_sub_id = $meta_data['value'];
                    }
                }

                mipl_wc_sync_save_log([
                    'time' => current_time('Y-m-d h:i:s'),
                    'type' => 'Product Variation',
                    'id' => $prod_obj['id'],
                    'reference-id' => $prod_var_sub_id,
                    'site-from' => 'Subsite',
                    'site-to' => 'Mainsite',
                    'message' => 'Delete product variation sync completed!',
                    'status' => 'Success',
                ]);

            }     
            }  
            
            // Save the updated mapping
            $varitaions_data[$site_product_id] = $main_sub_ref;
            update_post_meta($main_product_id, '_mipl_wc_sync_variations_details', wp_json_encode($varitaions_data));

        }

    }

    // Set variation subsite to mainsite
    function set_variations_subsite_to_mainsite($main_product_id, $site_product_id, $variations) {

        add_filter( 'woocommerce_rest_check_permissions', function($permission, $context, $object_id, $post_type){
            if( $post_type == 'product_variation'){
                return true;
            }
            return $permission;
        }, 99, 4 );

        $sync_setting = mipl_wc_sync_product_sync_setting();

        if (!in_array("variations", $sync_setting)) {
            return false;
        }

        $saved_variations = get_post_meta($main_product_id, '_mipl_wc_sync_variations_details', true);

        $subsite_varitaions_details = array();
        if (empty($saved_variations)) {
            $varitaions_details = array();
        } else {
            $varitaions_details = json_decode($saved_variations, true);
            $subsite_varitaions_details = array_values($varitaions_details);
        }

        $product = wc_get_product($main_product_id);
        $main_prod_var = [];
        if (!empty($product) && $product->is_type('variable')) {
            $main_prod_var = $product->get_children();
        }
    
        $new_sub_site_var = [];
        $update_main_site_var = [];
        foreach ($variations as $variation_id) {

            if( in_array($variation_id,$subsite_varitaions_details) ){

                $var_ref_id = array_search($variation_id,$varitaions_details);

                if( in_array($var_ref_id,$main_prod_var) ){
                    $update_main_site_var[$var_ref_id] = $variation_id;
                }else{
                    $new_sub_site_var[] = $variation_id;
                }
            }else{
                $new_sub_site_var[] = $variation_id;
            }
        }
         
        $update_prepare_main_site_var = array_keys($update_main_site_var);
        $main_site_del_var = array_diff($main_prod_var, $update_prepare_main_site_var);

        $variations_data = array();

        if (!empty($variations)) {

            foreach ($variations as $variation_id) {

                try {
                    $variation = $this->fetch_client('subsite')->get("products/$site_product_id/variations/$variation_id");
                } catch (\Throwable $e) {
                    $this->error[] = mipl_wc_sync_get_error_message($e);
                }

                $variation = json_decode(wp_json_encode($variation), true);

                $variation['sku'] = apply_filters('mipl_wc_sync_apply_sku_s2m',$variation['sku']);

                if(!empty($variation) && !in_array('price',$sync_setting)){
                    unset($variation['regular_price']);
                    unset($variation['sale_price']);
                }
    
                if(!empty($variation) && !in_array('stock',$sync_setting)){
                    unset($variation['stock_quantity']);
                }

                $var_imgs = array();
                if (!empty($variation['image'])) {
                    $var_imgs['src'] = $variation['image']['src'];
                }
                $variation['image'] = $var_imgs;

                if (!in_array("images", $sync_setting)) {
                    unset($variation['image']);
                }

                if ($variation['manage_stock'] == 'parent' && $variation['manage_stock'] !== true || $variation['manage_stock'] === false) {
                    $variation['manage_stock'] = false;
                } else {
                    $variation['manage_stock'] = true;
                }
                
                unset($variation['parent_id']);
                $variation['parent_id'] = $main_product_id;
                $variation['product_id'] = $main_product_id;

                $updated_attribute = array();
                if(isset($variation['attributes']) && !empty($variation['attributes'])){
                    $attribute_data = $variation['attributes'];
                    foreach($attribute_data as $attribute_value){
                        unset($attribute_value['id']);
                        $updated_attribute[]=$attribute_value;
                    }
                }

                $variation['attributes'] = $updated_attribute;

                unset($variation['id']);

                $variations_data[$variation_id] = $variation;

            }
        }

        $batch = [];

        $main_sub_ref = [];
        foreach($new_sub_site_var as $id){
            $variations_data[$id]['meta_data'][] = ['key'=>'_mipl_sync_sub_id','value'=>$id];
            //$main_sub_ref[$id] = null;
            $variations_data[$id]['product_id']=$main_product_id;
            $batch['create'][] = $variations_data[$id];
        }

        foreach($update_main_site_var as $id=>$sub_var_id){

            $variations_data[$sub_var_id]['product_id']=$main_product_id;
            $variations_data[$sub_var_id]['id']=$id;
            $variations_data[$sub_var_id]['meta_data'][] = ['key'=>'_mipl_sync_sub_id','value'=>$sub_var_id];
            $main_sub_ref[$id] = $sub_var_id;
            $batch['update'][] = $variations_data[$sub_var_id];

        }
    
        foreach($main_site_del_var as $id){
            $batch['delete'][] = ['id'=>$id,'product_id'=>$main_product_id];
        }

        $variation_response = mipl_wc_json_batch_items("products/$main_product_id/variations/batch",$batch);

        $variation_response = json_decode(wp_json_encode($variation_response), true);

        if(!empty($variation_response) && $variation_response['status'] == 'success'){

            $variation_response = $variation_response['data'];

            if(isset($variation_response['create'])){
            foreach($variation_response['create'] as $prod_obj){

                $prod_meta_data = $prod_obj['meta_data'];
    
                $prod_var_sub_id = '';
                foreach($prod_meta_data as $meta_data){
                    if($meta_data['key'] =='_mipl_sync_sub_id'){
                        $prod_var_sub_id = $meta_data['value'];
                        $main_sub_ref[  $prod_obj['id'] ] = $prod_var_sub_id;

                        update_post_meta($prod_obj['id'], '_mipl_wc_sync_variation_ref_id', $prod_var_sub_id);

                    }
                }

                mipl_wc_sync_save_log([
                    'time' => current_time('Y-m-d h:i:s'),
                    'type' => 'Product Variation',
                    'id' => $prod_obj['id'],
                    'reference-id' => $prod_var_sub_id,
                    'site-from' => 'Subsite',
                    'site-to' => 'Mainsite',
                    'message' => 'Create product variation sync completed!',
                    'status' => 'Success',
                ]);

            }
            }
            
            if(isset($variation_response['update'])){
            foreach($variation_response['update'] as $prod_obj){

                $prod_meta_data = $prod_obj['meta_data'];
                $prod_var_sub_id = '';
                foreach($prod_meta_data as $meta_data){
                    if($meta_data['key'] =='_mipl_sync_sub_id'){
                        $prod_var_sub_id = $meta_data['value'];

                        update_post_meta($prod_obj['id'], '_mipl_wc_sync_variation_ref_id', $prod_var_sub_id);
                    }
                }

                mipl_wc_sync_save_log([
                    'time' => current_time('Y-m-d h:i:s'),
                    'type' => 'Product Variation',
                    'id' => $prod_obj['id'],
                    'reference-id' => $prod_var_sub_id,
                    'site-from' => 'Subsite',
                    'site-to' => 'Mainsite',
                    'message' => 'Update product variation sync completed!',
                    'status' => 'Success',
                ]);

            }
            }
                
            if(isset($variation_response['delete'])){
            foreach($variation_response['delete'] as $prod_obj){

                $prod_meta_data = $prod_obj['meta_data'];
                $prod_var_sub_id = '';
                foreach($prod_meta_data as $meta_data){
                    if($meta_data['key'] =='_mipl_sync_sub_id'){
                        $prod_var_sub_id = $meta_data['value'];
                    }
                }

                mipl_wc_sync_save_log([
                    'time' => current_time('Y-m-d h:i:s'),
                    'type' => 'Product Variation',
                    'id' => $prod_obj['id'],
                    'reference-id' => $prod_var_sub_id,
                    'site-from' => 'Subsite',
                    'site-to' => 'Mainsite',
                    'message' => 'Delete product variation sync completed!',
                    'status' => 'Success',
                ]);

            }     
            }  
            
            update_post_meta($main_product_id, '_mipl_wc_sync_variations_details', wp_json_encode($main_sub_ref));

        }

    }

    // Set variation subsite to mainsite
    function update_signal_variation_subsite_to_mainsite($main_product_id, $site_product_id, $variation_id) {

        add_filter( 'woocommerce_rest_check_permissions', function($permission, $context, $object_id, $post_type){
            if( $post_type == 'product_variation'){
                return true;
            }
            return $permission;
        }, 99, 4 );

        $sync_setting = mipl_wc_sync_product_sync_setting();

        if (!in_array("variations", $sync_setting)) {
            return false;
        }

        $saved_variations = get_post_meta($main_product_id, '_mipl_wc_sync_variations_details', true);

        $varitaions_details = array();
        if (!empty($saved_variations)) {
            $varitaions_details = json_decode($saved_variations, true);
        }

        try {
            $variation = $this->fetch_client('subsite')->get("products/$site_product_id/variations/$variation_id");
        } catch (\Throwable $e) {
            $this->error[] = mipl_wc_sync_get_error_message($e);
        }

        $variation = json_decode(wp_json_encode($variation), true);

        if(!empty($variation) && !in_array('price',$sync_setting)){
            unset($variation['regular_price']);
            unset($variation['sale_price']);
        }

        if(!empty($variation) && !in_array('stock',$sync_setting)){
            unset($variation['stock_quantity']);
        }

        $var_imgs = array();
        if (!empty($variation['image'])) {
            $var_imgs['src'] = $variation['image']['src'];
        }
        $variation['image'] = $var_imgs;

        if (!in_array("images", $sync_setting)) {
            unset($variation['image']);
        }

        if ($variation['manage_stock'] == 'parent' && $variation['manage_stock'] !== true || $variation['manage_stock'] === false) {
            $variation['manage_stock'] = false;
        } else {
            $variation['manage_stock'] = true;
        }
        
        unset($variation['parent_id']);
        $variation['parent_id'] = $main_product_id;
        $variation['product_id'] = $main_product_id;

        $updated_attribute = array();
        if(isset($variation['attributes']) && !empty($variation['attributes'])){
            $attribute_data = $variation['attributes'];
            foreach($attribute_data as $attribute_value){
                unset($attribute_value['id']);
                $updated_attribute[]=$attribute_value;
            }
        }

        $variation['attributes'] = $updated_attribute;

        //
        $variation_ref_id = mipl_wc_sync_get_post_meta('_mipl_wc_sync_variation_ref_id', $variation_id);

        unset($variation['id']);

        if (!empty($variation_ref_id)) {

            $variation['id'] = $variation_ref_id;
            $variation['product_id'] = $main_product_id;
            $variation_response = mipl_wc_json_update_item('products/' . $main_product_id . '/variations/'.$variation_ref_id,$variation);

            if(!empty($variation_response) && $variation_response['status']=='success'){
                $variation_response = $variation_response['data'];

                $varitaions_details[$variation_response['id']] = $variation_id;
                update_post_meta($main_product_id, '_mipl_wc_sync_variations_details', wp_json_encode($varitaions_details));

                $status = "Success";
                $message = "Update product variation sync completed!";
            }else{

                $status = "Failed";
                $message = $variation_response['error_message'];

            }

            mipl_wc_sync_save_log([
                'time' => current_time('Y-m-d h:i:s'),
                'type' => 'Product Variation',
                'id' => $variation_ref_id,
                'reference-id' => $variation_id,
                'site-from' => 'Subsite',
                'site-to' => 'Mainsite',
                'message' => $message,
                'status' => $status,
            ]);

        } 
        
        die('{"status":"done"}');

    }


    // Delete Category
    function delete_category($term_id, $taxonomy) {

        if ($taxonomy != 'product_cat') {
            return false;
        }

        $categories_setting = mipl_wc_sync_get_sync_setting('product_categories_main_to_sub');

        if($categories_setting != '1'){
            return false;
        }

        $category_ref_id = get_term_meta($term_id, '_mipl_wc_sync_ref_term_id', true);

        if (empty($category_ref_id)) {
            return false;
        }

        $site_details = mipl_wc_sync_fetch_single_site_details('subsite');
        $category_status_code = '';

        if (!empty($site_details) && isset($site_details['url']) && isset($site_details['key']) && isset($site_details['secret'])) {

            $site_url = rtrim($site_details['url'], '/');
            $category_exites = wp_remote_get($site_url . '/' . $site_details['prefix'] . '/wc/v3/products/categories/' . $category_ref_id . '?consumer_key=' . $site_details['key'] . '&consumer_secret=' . $site_details['secret']);
            $category_status_code = wp_remote_retrieve_response_code($category_exites);
        }

        if ($category_status_code != 200) {
            return false;
        }

        try {
            $response = $this->fetch_client('subsite')->delete('products/categories/' . $category_ref_id, ['force' => true]);
        } catch (\Throwable $e) {
            $this->error[] = mipl_wc_sync_get_error_message($e);
        }

        if (empty($this->error)) {
            $status = "Success";
            $message = "Product category deleted!";
        } else {
            $status = "Failed";
            $message = "Product category not deleted!";
        }

        $subsite_ref_id = '';
        if (!empty($response)) {
            $subsite_ref_id = $response->id;
        }

        $csv_array = [
            'time' => current_time('Y-m-d h:i:s'),
            'type' => 'Product Categories',
            'id' => $term_id,
            'reference-id' => $subsite_ref_id,
            'site-from' => 'Mainsite',
            'site-to' => 'Subsite',
            'message' => $message,
            'status' => $status,
        ];

        if (!empty($csv_array)) {
            mipl_wc_sync_save_log($csv_array);
        }
    }


    function preparing_product_sync_data() {

        $product_sync_settings = mipl_wc_sync_get_sync_setting("product_sync_main_to_sub");

        if($product_sync_settings != '1'){

            $sync_url = admin_url('/').'admin.php?page=mipl-wc-sync-settings';

            echo wp_json_encode(['status' => 'error', 'error_message' => 'Kindly enable the product sync setting, as it is not being synced properly <a target="_blank" href="'.$sync_url.'">Click Here</a>',"mipl-wc-multisite-sync"]);
            die();
        }

        $product_ids = filter_input( INPUT_GET, 'product_ids', FILTER_DEFAULT);
        $product_ids = explode(',', $product_ids);

        if (empty($product_ids)) {
            echo wp_json_encode(['status' => 'error', 'error_message' => __('You have not selected any Synchronation products!',"mipl-wc-multisite-sync")]);
            die();
        }

        $option_key = '_mipl_wc_sync_rel_prods_to_sites';
        delete_option('_mipl_wc_sync_rel_prods_to_sites');
        
        $product_ids = array_reverse( $product_ids );
        $stock_only = filter_input(INPUT_POST, 'stock_only', FILTER_DEFAULT);
    
        foreach ($product_ids as $product_id) {

            if ($product_id == 'on') { continue; }

            $status = get_post_status( $product_id );

            if($status != 'publish' ){
                continue;
            }

            $prepare_product_data['product_details']['products'][$product_id] = [
                'product_id' => $product_id,
                'product_title' => ucwords(get_the_title($product_id)),
                'status' => "",
                'error' => []
            ];

            $prepare_product_data['prepared_product_sync_id'][] = $product_id;

        }

        $prepare_product_data['product_details']['status'] = '';
        $prepare_product_data['product_details']['categories_synced'] = '';
        $prepare_product_data['product_details']['brands_synced'] = '';
        $prepare_product_data['product_details']['attributes_synced'] = '';
        $prepare_product_data['product_details']['tags_synced'] = '';
        $prepare_product_data['product_details']['shipping_synced'] = '';
        $prepare_product_data['product_details']['fetch_products'] = '';
        $prepare_product_data['product_details']['products_sync_filter'] = [];
        $prepare_product_data['product_details']['products_filter_done'] = false;


        $total_count = 0;
        if(isset($prepare_product_data['prepared_product_sync_id']) && is_array($prepare_product_data['prepared_product_sync_id'])){
            $total_count = count($prepare_product_data['prepared_product_sync_id']);
        }

        if($total_count == 0){
            echo wp_json_encode(['status' => 'error', 'error_message' => __('This product does not match the saved synchronization settings.',"mipl-wc-multisite-sync")]);
            die();
        }

        $prepare_product_data['total_ids'] = $total_count;
        $prepare_product_data['status'] = 'inprogress';
        $prepare_product_data['last_synced_id'] = '';
        $prepare_product_data['total_synced_id'] = array();
        $prepare_product_data['stock_only'] = $stock_only;

        if(!isset($prepare_product_data['product_details'])){
            echo wp_json_encode(['status' => 'error', 'error_message' => __('Please enable product sync settings to proceed.',"mipl-wc-multisite-sync")]);
            die();
        }
        
        $syncing_data = wp_json_encode($prepare_product_data);
     
        update_option('_mipl_wc_sync_product_popup_sync_status', $syncing_data ); 
        
        mipl_wc_sync_save_log([
            'time' => current_time('Y-m-d h:i:s'),
            'type' => 'Product',
            'id' => '',
            'reference-id' => '',
            'site-from' => 'Mainsite',
            'site-to' => 'Subsite',
            'message' => "Bulk products synchronization started!",
            'status' => 'Success',
        ]);

        echo wp_json_encode($prepare_product_data);
        die();

    }

    // Prepared product sync data 
    function preparing_product_sync_data_old() {

        $product_sync_settings = mipl_wc_sync_get_sync_setting("product_sync_main_to_sub");

        if($product_sync_settings != '1'){

            $sync_url = admin_url('/').'admin.php?page=mipl-wc-sync-settings';
  
            echo wp_json_encode(['status' => 'error', 'error_message' => 'Kindly enable the product sync setting, as it is not being synced properly <a target="_blank" href="'.$sync_url.'">Click Here</a>',"mipl-wc-multisite-sync"]);
            die();
        }

        $saved_product_ids = filter_input(INPUT_GET, 'product_ids', FILTER_DEFAULT);

        if (empty($saved_product_ids)) {
            echo wp_json_encode(['status' => 'error', 'error_message' => __('You have not selected any Synchronation products!',"mipl-wc-multisite-sync")]);
            die();
        }

        $prepared_data = array();

        $product_ids = explode(',', $saved_product_ids);

        if (empty($product_ids)) {
            echo wp_json_encode(['status' => 'error', 'error_message' => __('You have not selected any Synchronation products!',"mipl-wc-multisite-sync")]);
            die();
        }

        foreach ($product_ids as $product_id) {

            if ($product_id == 'on') {
                continue;
            }

            $prepare_product_data['product_details'][$product_id] = [
                'product_id' => $product_id,
                'product_title' => ucwords(get_the_title($product_id)),
                'status' => "",
                'error' => []
            ];

            $prepare_product_data['prepared_product_sync_id'][] = $product_id;
        }

        $upload_dir = wp_upload_dir();
        $dirname = $upload_dir['basedir'] . '/mipl-wc-sync-multisite/product-logs';
        if (!file_exists($dirname)) {
            wp_mkdir_p($dirname);
        }

        $prepare_product_data['total_ids'] = count($prepare_product_data['product_details']);
        $prepare_product_data['status'] = '';
        $prepare_product_data['last_synced_id'] = '';
        $prepare_product_data['total_synced_id'] = array();

        $product_sync_file = $dirname . '/product-sync-status.json';
        $syncing_data = wp_json_encode($prepare_product_data);
        mipl_wc_sync_put_file_content($product_sync_file, $syncing_data);

        echo wp_json_encode(['status' => 'success', 'success_message' => __('The synchronization process is currently in progress. Please wait!',"mipl-wc-multisite-sync")]);
        die();
    }

    // Fetch product sync data
    function fetch_product_sync_data() {
    
        $option_key = '_mipl_wc_sync_product_popup_sync_status';

        $synced_data = get_option($option_key);

        if ($synced_data !== false && !empty($synced_data)) {
            echo wp_kses_data($synced_data);
        }

    }

    
    //
    function preparing_product_sync_data_m2s() {

        $product_ids = filter_input( INPUT_POST, 'product_ids', FILTER_DEFAULT, FILTER_REQUIRE_ARRAY );

        if (empty($product_ids)) {
            echo wp_json_encode(['status' => 'error', 'error_message' => __('You have not selected any Synchronation products!',"mipl-wc-multisite-sync")]);
            die();
        }

        $stock_only = filter_input(INPUT_POST, 'stock_only', FILTER_DEFAULT);

        $option_key = '_mipl_wc_sync_rel_prods_to_sites';
        delete_option('_mipl_wc_sync_rel_prods_to_sites');
        
        $product_ids = array_reverse( $product_ids );

        if (empty($product_ids)) {
            echo wp_json_encode([
                'status' => 'error', 
                'error_message' => __('You have not selected any Synchronation products and sync filter!',"mipl-wc-multisite-sync")
            ]);
            die();
        }

        $product_sync_settings = mipl_wc_sync_get_sync_setting("product_sync_main_to_sub");
       
        if($product_sync_settings != '1'){
            echo wp_json_encode(['status' => 'error', 'error_message' => __('Please enable product sync settings to proceed!',"mipl-wc-multisite-sync")]);
            die();
        }

        foreach ($product_ids as $product_id) {

            if ($product_id == 'on') { continue; }

            $prepare_product_data['products'][$product_id] = [
                'product_id' => $product_id,
                'product_title' => ucwords(get_the_title($product_id)),
                'status' => "",
                'error' => []
            ];

        }

        $prepare_product_data['status'] = '';
        $prepare_product_data['categories_synced'] = '';
        $prepare_product_data['brands_synced'] = '';
        $prepare_product_data['attributes_synced'] = '';
        $prepare_product_data['tags_synced'] = '';
        $prepare_product_data['shipping_synced'] = '';
        $prepare_product_data['fetch_products'] = '';
        $prepare_product_data['stock_only'] = $stock_only;

        $total_count = 0;
        if(isset($prepare_product_data['products']) && is_array($prepare_product_data['products'])){
            $total_count = count($prepare_product_data['products']);
        }

        if($total_count == 0){
            echo wp_json_encode(['status' => 'error', 'error_message' => __('This product does not match the saved synchronization settings.',"mipl-wc-multisite-sync")]);
            die();
        }

        $prepare_product_data['total_ids'] = $total_count;
        $prepare_product_data['status'] = 'inprogress';
        $prepare_product_data['last_synced_id'] = '';
        $prepare_product_data['total_synced_id'] = array();
        
        $syncing_data = wp_json_encode($prepare_product_data);

        update_option('_mipl_wc_sync_product_popup_sync_status', $syncing_data ); 

        mipl_wc_sync_save_log([
            'time' => current_time('Y-m-d h:i:s'),
            'type' => 'Product',
            'id' => '',
            'reference-id' => '',
            'site-from' => 'Mainsite',
            'site-to' => 'Subsite',
            'message' => "Bulk products synchronization started!",
            'status' => 'Success',
        ]);

        echo wp_json_encode($prepare_product_data);
        die();

    }

    
    //
    function product_sync_with_bulk() {

        $saved_product_data = get_option('_mipl_wc_sync_product_popup_sync_status');

        if (empty($saved_product_data)) {
            echo esc_html($saved_product_data);
            die();
        }

        $synced_data = json_decode($saved_product_data, true);

        if (!empty($synced_data['status']) && strtolower($synced_data['status']) === 'paused') {
            wp_send_json($synced_data);
            wp_die();
        }

        $product_ids = array_keys($synced_data['products']);
        $subsite_product_ref_ids = mipl_wc_sync_get_subsite_product_include_ids($product_ids);

        if (empty($synced_data['fetched_products'])) {
            if (!empty($subsite_product_ref_ids)) {
                try {
                    $response = $this->fetch_client("subsite")->get('products/', [
                        'include' => array_values($subsite_product_ref_ids),
                        '_fields' => 'id,slug',
                        'per_page' => 100,
                        'include_status' => 'any,future,draft,pending,private,publish'
                    ]);

                    if (!empty($response)) {
                        $response_ids = [];
                        foreach ($response as $resp_item) {
                            $prod_id = array_search($resp_item->id, $subsite_product_ref_ids);
                            if ($prod_id) {
                                $response_ids[$prod_id] = $resp_item->id;
                            }
                        }
                        $synced_data['fetched_products'] = $response_ids;
                    }

                } catch (\Throwable $e) {
                    $error_message = mipl_wc_sync_get_error_message($e);
                    $this->error[] = $error_message;
                }
            }
        }

        $unsynced_products = [];
        foreach ($product_ids as $pid) {
            $status = $synced_data['products'][$pid]['status'] ?? '';
            if ($status === 'error') {
                continue;
            }
            if ($status !== 'completed') {
                $unsynced_products[] = $pid;
            }
        }

        if (empty($synced_data['status']) || strtolower($synced_data['status']) !== 'paused') {
            $synced_data['status'] = 'inprogress';
        }

        $saved_batch_size = mipl_wc_sync_get_batch_sizes('product_batch');
        $batch_product_ids = array_slice($unsynced_products, 0, $saved_batch_size);

        if (isset($synced_data['stock_only']) && $synced_data['stock_only'] == 'true') {
            $this->mipl_sync_sites_products_stock($batch_product_ids);

            foreach ($batch_product_ids as $pid) {
                if (isset($this->error) && !empty($this->error)) {
                    $error_message = is_array($this->error)
                        ? array_unique($this->error)
                        : [$this->error];
                    $synced_data['products'][$pid]['status'] = 'error';
                    $synced_data['products'][$pid]['error'] = $error_message;
                    $synced_data['total_synced_id'][] = $pid;
                } else {
                    $synced_data['products'][$pid]['status'] = 'completed';
                    $synced_data['total_synced_id'][] = $pid;
                }
            }
        } else {

            $sync_settings = mipl_wc_sync_product_sync_setting();
            $category_sync_filter = mipl_wc_sync_get_sync_setting("product_sync_create_categories");
            $attribute_sync_filter = mipl_wc_sync_get_sync_setting("product_sync_create_attribute");
            $brand_sync_filter = mipl_wc_sync_get_sync_setting("product_sync_create_brands");

            if (empty($synced_data['categories_synced']) && $category_sync_filter == '1' && in_array('categories', $sync_settings)) {
                $this->mipl_sync_sites_prod_cats($product_ids);
                $synced_data['categories_synced'] = '1';
            } elseif (empty($synced_data['attributes_synced']) && $attribute_sync_filter == '1' && in_array('attributes', $sync_settings)) {
                $this->mipl_sync_sites_prod_atts($product_ids);
                $synced_data['attributes_synced'] = '1';
            } elseif (empty($synced_data['brands_synced']) && $brand_sync_filter == '1' && in_array('brands', $sync_settings)) {
                $this->mipl_sync_sites_prod_brands($product_ids);
                $synced_data['brands_synced'] = '1';
            } elseif (empty($synced_data['tags_synced']) && in_array('tags', $sync_settings)) {
                $this->mipl_sync_sites_prod_tags($product_ids);
                $synced_data['tags_synced'] = '1';
            } elseif (empty($synced_data['shipping_synced']) && in_array('shipping_class', $sync_settings)) {
                $this->mipl_sync_sites_prod_shipping($product_ids);
                $synced_data['shipping_synced'] = '1';
            } else {

                $ref_product_ids = $synced_data['fetched_products'];
                $final_batch_array = array_values(array_intersect($batch_product_ids, $product_ids));

                $sync_result = $this->mipl_product_batch_sync($final_batch_array, $ref_product_ids);

                foreach ($batch_product_ids as $pid) {
                    if (isset($this->product_error[$pid]) && !empty($this->product_error[$pid])) {
                        $error_message = is_array($this->product_error[$pid])
                            ? array_unique($this->product_error[$pid])
                            : [$this->product_error[$pid]];
                        $synced_data['products'][$pid]['status'] = 'error';
                        $synced_data['products'][$pid]['error'] = $error_message;
                    } else {
                        $synced_data['products'][$pid]['status'] = 'completed';
                    }
                    $synced_data['total_synced_id'][] = $pid;
                }
            }
        }

        if (count($synced_data['total_synced_id']) >= $synced_data['total_ids']) {

            $this->sync_cross_up_sells_and_grouped_products();
            $synced_data['status'] = 'completed';

            mipl_wc_sync_save_log([
                'time' => current_time('Y-m-d h:i:s'),
                'type' => 'Product',
                'id' => '',
                'reference-id' => '',
                'site-from' => 'Mainsite',
                'site-to' => 'Subsite',
                'message' => 'Bulk products synchronization ended!',
                'status' => 'Success',
            ]);
        }

        update_option('_mipl_wc_sync_product_popup_sync_status', wp_json_encode($synced_data));

        wp_send_json($synced_data);
        wp_die();
    }

    
    //
    function mipl_sync_sites_products_stock($product_ids){

        $sync_settings = mipl_wc_sync_product_sync_setting();
   
        if (!in_array("stock", $sync_settings)) {

            mipl_wc_sync_option_add_notice('error','Enable product stock sync from synchronization settings');
            echo wp_json_encode(['status' => 'Failed', 'error_message' => __('Enable product stock sync from synchronization settings',"mipl-wc-multisite-sync")]);
            die();
            
        }

        $product_updates =[];

        foreach ($product_ids as $product_id) {

            $reference_details = get_post_meta($product_id, '_mipl_wc_sync_reference_details', true);
            $reference_data    = json_decode($reference_details, true);

            $manage_stock   = get_post_meta($product_id, '_manage_stock', true) == 'yes';
            $stock_quantity = (int) get_post_meta($product_id, '_stock', true);

            foreach($reference_data as $ref_data){

                if ($ref_data['status'] != 'synced') {
                    continue;
                }

                $product_ref_id = $ref_data['id'];

                if(empty($product_ref_id)){
                    continue;
                }

                $product_updates[] = [
                    'id'             => $product_ref_id,
                    'manage_stock'   => $manage_stock,
                    'stock_quantity' => $stock_quantity,
                ];

                $product = wc_get_product($product_id);
                if ($product && $product->is_type('variable')) {
                    $variation_ids = $product->get_children();
                    if (empty($variation_ids)) {
                        continue;
                    }

                    $saved_variation    = get_post_meta($product_id, '_mipl_wc_sync_variations_details', true);
                    $variations_details = json_decode($saved_variation, true) ?? [];
                    $variation_ref_ids  = $variations_details[$product_ref_id] ?? [];

                    foreach ($variation_ids as $variation_id) {
                        $variation_ref_id = $variation_ref_ids[$variation_id] ?? '';
                        if (empty($variation_ref_id)) {
                            continue;
                        }

                        $var_manage_stock   = get_post_meta($variation_id, '_manage_stock', true) === 'yes';
                        $var_stock_quantity = (int) get_post_meta($variation_id, '_stock', true);

                        $variation_updates[$product_ref_id][] = [
                            'id'               => $variation_ref_id,      
                            'main_variation_id'=> $variation_id,           
                            'manage_stock'     => $var_manage_stock,
                            'stock_quantity'   => $var_stock_quantity,
                        ];
                    }
                }

            }

        }

        if (!empty($product_updates)) {
            foreach (array_chunk($product_updates, 100) as $chunk) {

                try {
                    $response = $this->fetch_client("subsite")->post('products/batch', ['update' => $chunk]);

                    if ( isset( $response->update[0] ) ) {
                        $updated_product = $response->update[0];

                        if ( isset( $updated_product->error ) ) {
                            $this->error[] = $updated_product->error->message;
                            $message = "Product stock sync incompleted! " . $updated_product->error->message;
                            $status  = "Failed";
                        } elseif ( ! empty( $updated_product->id ) ) {

                            update_post_meta($product_id, '_mipl_wc_sync_product_date_modified_gmt', $updated_product->date_modified_gmt);

                            $message = "Product stock sync successfully!";
                            $status  = "Success";
                        } else {
                            $message = "Product stock sync incompleted!";
                            $status  = "Failed";
                        }
                    }
                    
                } catch (\Throwable $e) {
                    $this->error[] = mipl_wc_sync_get_error_message($e);

                    $message = "Product stock sync incompleted! ".mipl_wc_sync_get_error_message($e);
                    $status="Failed";

                }

                mipl_wc_sync_save_log([
                    'time'        => current_time( 'Y-m-d H:i:s' ),
                    'type'        => 'Product',
                    'id'          => $product_id,        
                    'reference-id'=> $updated_product->id, 
                    'site-from'   => 'Mainsite',
                    'site-to'     => 'Subsite', 
                    'message'     => $message,
                    'status'      => $status,
                ]);

            }
        }

        if ( ! empty( $variation_updates ) ) {
            foreach ( $variation_updates as $parent_product_ref_id => $variations ) {
                foreach ( array_chunk( $variations, 100 ) as $chunk ) {
                    try {
                        $endpoint = "products/{$parent_product_ref_id}/variations/batch";
                        $response = $this->fetch_client("subsite")->post( $endpoint, [ 'update' => $chunk ] );

                        if ( ! empty( $response->update ) && is_array( $response->update ) ) {
                            foreach ( $response->update as $index => $updated_variation ) {

                                $main_variation_id = $chunk[$index]['main_variation_id'] ?? '';

                                if ( isset( $updated_variation->error ) ) {
                                    $message = "Variation stock sync incompleted! " . $updated_variation->error->message;
                                    $status  = "Failed";
                                } elseif ( ! empty( $updated_variation->id ) ) {
                                    $message = "Variation stock sync successfully!";
                                    $status  = "Success";
                                } else {
                                    $message = "Variation stock sync incompleted!";
                                    $status  = "Failed";
                                }

                                mipl_wc_sync_save_log( [
                                    'time'          => current_time( 'Y-m-d H:i:s' ),
                                    'type'          => 'Variation',
                                    'id'            => $main_variation_id,
                                    'reference-id'  => ! empty( $updated_variation->id ) ? $updated_variation->id : '',
                                    'site-from'     => 'Mainsite',
                                    'site-to'       => "Substore",
                                    'message'       => $message,
                                    'status'        => $status,
                                ] );
                            }
                        }

                    } catch ( \Throwable $e ) {
                        $this->error[] = mipl_wc_sync_get_error_message( $e );

                        $message = "Variation stock sync incompleted! " . mipl_wc_sync_get_error_message( $e );
                        $status  = "Failed";

                        mipl_wc_sync_save_log( [
                            'time'         => current_time( 'Y-m-d H:i:s' ),
                            'type'         => 'Variation',
                            'id'           => $parent_product_ref_id,
                            'reference-id' => '',
                            'site-from'    => 'Mainsite',
                            'site-to'      => 'Subsite',
                            'message'      => $message,
                            'status'       => $status,
                        ] );
                    }
                }
            }
        }

    }


    function product_sync_during_order_sub_to_main($product_data) {

        if (empty($product_data)) {
            return false;
        }

        $product_ids = array_column($product_data, 'product_id');
        if (empty($product_ids)) {
            return false;
        }

        $product_variations_map = [];
        $product_sku_map = [];

        foreach ($product_data as $pd) {

            $product_sku_map[$pd['product_id']] = $pd['sku']; 
                
            if (!empty($pd['variation_id'])) {
                $product_variations_map[$pd['product_id']][$pd['variation_id']] = [
                    'regular_price' => !empty($pd['price']) ? $pd['price'] : ($pd['regular_price'] ?? ''),
                ];
            }
        }
         
        $product_response = [];
        try{
            $product_response = $this->fetch_client("subsite")->get('products', [
                'include'         => $product_ids,
                '_fields'         => 'type,id,slug,sku,name,images,regular_price,attributes,tax_class,manage_stock,stock_quantity,stock_status',
                'per_page'        => 100,
                'include_status'  => 'any,future,trash,draft,pending,private,publish'
            ]);
        }catch (\Throwable $e) {
            $error_message = mipl_wc_sync_get_error_message($e);
            $this->error[] = $error_message;
        }

        if (empty($product_response)) {
            return false;
        }

        $all_items         = [];
        $original_products = [];
        $subsite_image_data =[];

        foreach ($product_response as $response) {

            $attributes_data = [];
            foreach ($response->attributes as $attribute_data) {
                $attr_ref_data = mipl_wc_sync_get_attr_ref($attribute_data->slug);
                if(!empty($attr_ref_data)){
                    $attribute_data->id = $attr_ref_data['id'];
                }else{
                    unset($attribute_data->id);
                } 
                $attributes_data[]=  $attribute_data;
            }
            
            $order_line_total = $response->regular_price;

            foreach ($product_data as $line_item) {
                if ($line_item['product_id'] == $response->id) {
                    $order_line_total = isset($line_item['price']) ? $line_item['price'] : $response->regular_price;
                    break;
                }
            }

            $image_data =[];
            $temp_var_array = [];
   
            if (!empty($response->images) && is_array($response->images)) {
                foreach ($response->images as $img) {

                    if (is_object($img)) {
                        $img = (array) $img;
                    }

                    $subsite_image_id   = $img['id'] ?? 0;
                    $subsite_image_src  = $img['src'] ?? '';
                    $last_modify_time   = $img['date_modified_gmt'] ?? '';

                    $temp_var_array['subsite_image_id'] = $subsite_image_id;
                    $temp_var_array['subsite_image_src'] = $subsite_image_src;

                    $featured_ref_id = $this->get_image_ref_id_s2m($subsite_image_id);
                    $update_flag     = $this->get_images_update_flag_s2m($subsite_image_id, $last_modify_time);

                    $is_valid_attachment = (!empty($featured_ref_id) && ($attachment = get_post($featured_ref_id)) && $attachment->post_type == 'attachment');

                    if ($is_valid_attachment && !$update_flag) {
                        $image_data[] = ['id' => $featured_ref_id];
                    } else {
                        $image_data[] = ['src' => $subsite_image_src];
                    }

                    $subsite_image_data[$response->id] = $temp_var_array;

                }
            }

            // if(isset($response->sku)){
            //     $response->sku = apply_filters('mipl_wc_sync_map_product_sku_s2m',$response->sku,$site);
            // }

            $product_info = [
                'status'             => 'draft',
                'catalog_visibility' => 'hidden',
                'type'               => $response->type,
                'name'               => $response->name,
                'sku'                => $response->sku,
                'slug'               => $response->slug,
                'regular_price'      => $order_line_total,
                'attributes'         => $attributes_data,
                'images'             => $image_data,
                'tax_class'          => $response->tax_class,
                'manage_stock'       => $response->manage_stock,
                'stock_quantity'     => $response->stock_quantity,
                'stock_status'       => $response->stock_status,
            ];

            $matched_product_id = '';
            if (!empty($response->sku)) {
                $matched_product_id = wc_get_product_id_by_sku($response->sku);
            }

            if (empty($matched_product_id) && !empty($response->slug)) {
                $matched_slug_data = get_page_by_path($response->slug, OBJECT, 'product');
                if (!empty($matched_slug_data)) {
                    $matched_product_id = $matched_slug_data->ID;
                }
            }

            if (empty($matched_product_id)) {
                $all_items[] = ['type' => 'create', 'data' => $product_info];
            } else {
                $product_info['id']     = $matched_product_id;
                $product_info['status'] = 'draft';
                $all_items[] = ['type' => 'update', 'data' => $product_info];
            }

            $original_products[] = [
                'slug'            => $response->slug ?? '',
                'site_product_id' => $response->id ?? '',
            ];
        }

        $max_run =mipl_wc_sync_get_batch_sizes('product_batch');

        foreach (array_chunk($all_items, $max_run) as $chunk) {
            $batch_data = ['create' => [], 'update' => []];
            foreach ($chunk as $item) {
                $batch_data[$item['type']][] = $item['data'];
            }
            $batch_data = array_filter($batch_data);

            if (empty($batch_data)) {
                continue;
            }

            add_filter('woocommerce_rest_check_permissions', '__return_true', 99);

            $batch_response = mipl_wc_json_batch_items('products/batch', $batch_data);
            if (empty($batch_response['data'])) {
                continue;
            }

            foreach (['create', 'update'] as $action) {
                if (empty($batch_response['data'][$action])) {
                    continue;
                }

                foreach ($batch_response['data'][$action] as $response_product) {

                    $api_error_message   = $response_product['error']['message'] ?? '';
                    $mainsite_synced_id  = $response_product['id'] ?? '';
                    $response_slug       = $response_product['slug'] ?? '';
                    $response_image      = $response_product['images'] ?? [];


                    if (empty($mainsite_synced_id)) {
                        mipl_wc_sync_save_log([
                            'time'         => current_time('Y-m-d H:i:s'),
                            'type'         => 'Product',
                            'id'           => '',
                            'reference-id' => '',
                            'site-from'    => 'Subsite',
                            'site-to'      => 'Mainsite',
                            'message'      => 'Product sync failed! ' . $api_error_message,
                            'status'       => 'Failed',
                        ]);
                        continue;
                    }

                    foreach ($original_products as $orig) {

                        if ($response_slug == $orig['slug']) {
                            
                            $site_product_id = $orig['site_product_id'];

                            try {
                                
                                $existing_reference =[];

                                $existing_reference = get_post_meta( $mainsite_synced_id, '_mipl_wc_sync_reference_details', true );

                                $existing_reference_data = json_decode( $existing_reference, true );
                                if ( ! is_array( $existing_reference_data ) ) {
                                    $existing_reference_data = [];
                                }

                                $existing_reference_data[$site_product_id . '_' . 'subsite'] = [
                                    'id'               => $site_product_id,
                                    'site'             => 'subsite',
                                    'status'           => 'synced',
                                    'last_synced_time' => current_time( 'mysql',true ),
                                ];

                                update_post_meta($mainsite_synced_id,'_mipl_wc_sync_reference_details',wp_json_encode( $existing_reference_data ));

                                update_post_meta($mainsite_synced_id,'_mipl_wc_sync_product_reference_id',$site_product_id);
                                    
                                if($action == 'create'){
                                    update_post_meta($mainsite_synced_id, '_mipl_wc_sync_product_first_created_site', sanitize_text_field("subsite"));
                                    update_post_meta($mainsite_synced_id, '_mipl_wc_sync_ref_product_id', sanitize_text_field($site_product_id));
                                    update_post_meta($mainsite_synced_id, '_mipl_wc_sync_product_subsite', sanitize_text_field('Subsite'));
                                }

                                //save attachment ref id
                                if(!empty($response_image)){
                                    foreach($response_image as $img){
                                        if(!empty($subsite_image_data) && isset($subsite_image_data[$orig['site_product_id']])){
                                            $main_image_id = $img['id'];
                                            $site_img_data = $subsite_image_data[$orig['site_product_id']];
                            
                                            $subsite_image_id =$site_img_data['subsite_image_id'];
                                            $subsite_image_src =$site_img_data['subsite_image_src'];

                                            update_post_meta($main_image_id, '_mipl_wc_sync_attachment_ref_id', $subsite_image_id);
                                            update_post_meta($main_image_id, '_mipl_wc_sync_attachment_ref_src', $subsite_image_src);
                                            update_post_meta($main_image_id, '_mipl_wc_sync_attachment_synced_time', current_time('mysql', true));

                                        }
                                    }
                                }

                                mipl_wc_sync_save_log([
                                    'time'         => current_time('Y-m-d H:i:s'),
                                    'type'         => 'Product ( During Order )',
                                    'id'           => $mainsite_synced_id,
                                    'reference-id' => $orig['site_product_id'],
                                    'site-from'    => "Subsite",
                                    'site-to'      => 'Mainsite',
                                    'message'      => 'Product synced successfully.',
                                    'status'       => 'Success',
                                ]);

                                if (!empty($product_variations_map[$orig['site_product_id']])) {
                                    $variation_ids_to_process = $product_variations_map[$orig['site_product_id']];
                                    // $this->sync_variations_during_order_sub_to_main(
                                    //     $mainsite_synced_id,
                                    //     $orig['site_product_id'],
                                    //     $variation_ids_to_process,
                                    //     $product_sku_map[$orig['site_product_id']]
                                    // );
                                }

                            } catch (Exception $e) {
                                $error_msg = mipl_wc_sync_get_error_message($e);
                                mipl_wc_sync_save_log([
                                    'time'         => current_time('Y-m-d H:i:s'),
                                    'type'         => 'Product ( During Order )',
                                    'id'           => $mainsite_synced_id,
                                    'reference-id' => $orig['site_product_id'],
                                    'site-from'    => "Substore",
                                    'site-to'      => 'Mainsite',
                                    'message'      => 'Product sync failed! ' . $error_msg,
                                    'status'       => 'Failed',
                                ]);
                            }
                        }
                    }
                }
            }
        }
    }


    //
    function sync_variations_during_order_sub_to_main($main_product_id, $site_product_id, $variation_ids,$parent_sku) {

        if (empty($main_product_id) || empty($site_product_id) || empty($variation_ids)) {
            return false;
        }

        $saved_variations = get_post_meta($main_product_id, '_mipl_wc_sync_variations_details', true);

        $subsite_varitaions_details = array();
        if (empty($saved_variations)) {
            $varitaions_details = array();
        } else {
            $varitaions_details = json_decode($saved_variations, true);
            if(isset($varitaions_details[$site_product_id])){
                $subsite_varitaions_details = $varitaions_details[$site_product_id];
            }
        }

        $product = wc_get_product($main_product_id);
        $main_prod_var = [];
        if (!empty($product) && $product->is_type('variable')) {
            $main_prod_var = $product->get_children();
        }
    
        $new_sub_site_var = [];
        $update_main_site_var = [];
        foreach ($variations as $variation_id) {

            if( in_array($variation_id,$subsite_varitaions_details) ){
                
                $var_ref_id = array_search($variation_id,$subsite_varitaions_details);

                if( in_array($var_ref_id,$main_prod_var) ){
                    $update_main_site_var[$var_ref_id] = $variation_id;
                }else{
                    $new_sub_site_var[] = $variation_id;
                }
            }else{
                $new_sub_site_var[] = $variation_id;
            }
        }

        $variations_data = [];

        $max_run =mipl_wc_sync_get_batch_sizes('variation_batch');
        foreach (array_chunk(array_keys($variation_ids), $max_run) as $chunk) {
            try {
                $fetched_variations = $this->fetch_client("subsite")->get("products/$site_product_id/variations",['include' => $chunk, 'per_page' => 100]);
            } catch (\Throwable $e) {
                $this->error[] = mipl_wc_sync_get_error_message($e);
                continue;
            }

            $variation_array = json_decode(wp_json_encode($fetched_variations), true);
            foreach ($variation_array as $var) {
                $var_id = $var['id'];

                $new_attributes = [];
                if (!empty($var['attributes'])) {
                    foreach ($var['attributes'] as $att) {
                        $attr_ref_data = mipl_wc_sync_get_attr_ref($att['slug']);
                        $new_attributes[] = [
                            'id'     => intval($attr_ref_data['id']),
                            'name'   => $att['name'] ?? '',
                            'option' => $att['option'] ?? ''
                        ];
                    }
                }

                if($parent_sku == $var['sku']){
                    unset($var['sku']);
                }

                // if(isset($var['sku'])){
                //     $var['sku'] = apply_filters('mipl_wc_sync_map_product_sku_s2m',$var['sku']);
                // }

                $var['attributes']   = $new_attributes;
                $var['parent_id']    = $main_product_id;
                $var['product_id']   = $main_product_id;
                $var['manage_stock'] = ($var['manage_stock'] === true);

                if (!empty($variation_ids[$var_id]['regular_price'])) {
                    $var['regular_price'] = wc_format_decimal($variation_ids[$var_id]['regular_price']);
                } elseif (!empty($var['regular_price'])) {
                    $var['regular_price'] = wc_format_decimal($var['regular_price']);
                }

                unset($var['sale_price']);

                $temp_var_array =[];

                if (!empty($var['image']) && is_array($var['image'])) {

                    $subsite_image_id = $var['image']['id'];
                    $subsite_image_src  = $var['image']['src'] ?? '';
                    $last_modify_time   = $var['image']['date_modified_gmt'] ?? '';

                    $featured_ref_id = $this->get_image_ref_id_s2m($subsite_image_id);
                    $update_flag     = $this->get_images_update_flag_s2m($subsite_image_id, $last_modify_time);

                    $temp_var_array['subsite_image_id'] = $subsite_image_id;
                    $temp_var_array['subsite_image_src'] = $subsite_image_src;

                    $is_valid_attachment = (!empty($featured_ref_id) && ($attachment = get_post($featured_ref_id)) && $attachment->post_type == 'attachment');

                    if ($is_valid_attachment && !$update_flag) {
                        $var['image'] = ['id' => $featured_ref_id];
                    } else {
                        $var['image'] = ['src' => $subsite_image_src];
                    }

                    $subsite_image_data[$var_id] = $temp_var_array;

                }

                unset($var['id']);

                $variations_data[$var_id] = $var;
            }
        }

        $batch = [];

        foreach ($new_sub_site_var as $id) {
            if (!isset($variations_data[$id])) continue;
            $variations_data[$id]['meta_data'][] = [
                'key'   => '_mipl_sync_pro_var_sub_id_' . $site,
                'value' => $id
            ];
            $batch['create'][] = $variations_data[$id];
        }

        foreach ($update_main_site_var as $main_id => $sub_id) {
            if (!isset($variations_data[$sub_id])) continue;
            $variations_data[$sub_id]['id'] = $main_id;
            $variations_data[$sub_id]['meta_data'][] = [
                'key'   => '_mipl_sync_pro_var_sub_id_' . $site,
                'value' => $sub_id
            ];
            $batch['update'][] = $variations_data[$sub_id];
        }

        foreach ($main_site_del_var as $id) {
            $batch['delete'][] = [
                'id'         => $id,
                'product_id' => $main_product_id
            ];
        }

        add_filter('woocommerce_rest_check_permissions', '__return_true', 99);

        foreach (['create', 'update', 'delete'] as $type) {
            if (!empty($batch[$type])) {
                $max_run =mipl_wc_sync_pro_get_batch_sizes('variation_batch');
                foreach (array_chunk($batch[$type], $max_run) as $chunk) {
                    $response = mipl_wc_pro_json_batch_items("products/{$main_product_id}/variations/batch", [$type => $chunk]);
                    $response = json_decode(json_encode($response), true);

                    if (!empty($response['data'][$type])) {
                        foreach ($response['data'][$type] as $res) {
                            $main_id = $res['id'] ?? '';
                            $meta    = $res['meta_data'] ?? [];
                            $sub_id  = '';

                            foreach ($meta as $m) {
                                if ($m['key'] == '_mipl_sync_pro_var_sub_id_' . $site) {
                                    $sub_id = $m['value'];
                                    $varitaions_details[$site_product_id][$main_id] = $sub_id;
                                    break;
                                }
                            }

                            $message_type = ucfirst($type) . ' variation sync completed!';
                            $status       = 'Success';

                            if (!empty($res['error']['message'])) {
                                $message_type = ucfirst($type) . ' variation sync failed: ' . $res['error']['message'];
                                $status       = 'Failed';
                            }

                            // Store attachment ref data
                            if(!empty($res['image'])){
                                if(!empty($subsite_image_data) && isset($subsite_image_data[$sub_id])){
                                    $main_image_id = $res['image']['id'];
                                    $site_img_data = $subsite_image_data[$sub_id];
                                    $subsite_image_id =$site_img_data['subsite_image_id'];
                                    $subsite_image_src =$site_img_data['subsite_image_src'];
                                    update_post_meta($main_image_id, '_mipl_wc_sync_pro_attachment_ref_id_' . $site, $subsite_image_id);
                                    update_post_meta($main_image_id, '_mipl_wc_sync_pro_attachment_ref_src_' . $site, $subsite_image_src);
                                    update_post_meta($main_image_id, '_mipl_wc_sync_pro_attachment_synced_time_' . $site, current_time('mysql', true));
                                }
                            }

                            mipl_wc_sync_save_log([
                                'time'         => current_time('Y-m-d H:i:s'),
                                'type'         => 'Product Variation ( During Order )',
                                'id'           => ($type == 'create') ? $main_id : $sub_id,
                                'reference-id' => ($type == 'create') ? $main_id : $sub_id,
                                'site-from'    => 'Subsite',
                                'site-to'      => 'Mainsite',
                                'message'      => $message_type,
                                'status'       => $status,
                            ]);
                        }
                    }
                }
            }
        }

        update_post_meta($main_product_id, '_mipl_wc_sync_pro_variations_details', wp_json_encode($varitaions_details));
    }


    // Get product sync status information
    function mipl_wc_sync_product_sync_func() {

        $product_id = filter_input(INPUT_GET, 'product_id', FILTER_SANITIZE_NUMBER_INT);

        if (empty($product_id)) {
            return false;
        }

        $upload_dir = wp_upload_dir();
        $dirname = $upload_dir['basedir'] . '/mipl-wc-sync-multisite/product-logs';
        if (!file_exists($dirname)) {
            wp_mkdir_p($dirname);
        }

        $file_path = $upload_dir['basedir'] . '/mipl-wc-sync-multisite/product-logs/product-sync-status.json';
        $synced_data = array();
        if (file_exists($file_path)) {
            $saved_product_data = mipl_wc_sync_get_file_content($file_path);
            if (!empty($saved_product_data)) {
                $synced_data = json_decode($saved_product_data, true);
                $synced_data['product_details'][$product_id]['status'] = 'Synchronizing';
                mipl_wc_sync_put_file_content($file_path, wp_json_encode($synced_data));
            }
        }

        if (isset($synced_data['status']) && $synced_data['status'] == 'Paused') {
            echo wp_json_encode(['sync_status' => __('Paused',"mipl-wc-multisite-sync")]);
            die();
        }

        $this->common_func_product_sync($product_id);

        update_post_meta($product_id, '_mipl_wc_sync_updated_product_save', 'yes');

        $synced_data['last_synced_id'] = $product_id;
        $synced_data['status'] = 'Inprogress';
        $synced_data['total_synced_id'][] = $product_id;

        if (isset($synced_data['total_synced_id']) && !empty($synced_data['total_synced_id']) && count($synced_data['total_synced_id']) == $synced_data['total_ids']) {
            $synced_data['status'] = "Completed";
        }

        $status = 'Completed';
        if (!empty($this->error)) {
            $status = 'Error';
        }

        $error_message = [];
        if (!empty($this->error)) {
            foreach ($this->error as $errors) {
                $error_message[] = $errors;
            }
        }

        if (!empty($error_message)) {
            $error_message = array_unique($error_message);
        }

        $synced_data['product_details'][$product_id]['status'] = $status;
        $synced_data['product_details'][$product_id]['error'] = $error_message;

        $response_status = '';
        $status_file_result = mipl_wc_sync_get_file_content($file_path);
        if (!empty($status_file_result)) {

            $saved_file_data = json_decode($status_file_result, true);

            if (!empty($saved_file_data['status']) && $saved_file_data['status'] == 'Paused') {
                $synced_data['status'] = 'Paused';
            }

            if (count($saved_file_data['prepared_product_sync_id']) == count($synced_data['total_synced_id'])) {
                $synced_data['status'] = 'Completed';
            }

            mipl_wc_sync_put_file_content($file_path, wp_json_encode($synced_data));
            $response_status = $saved_file_data['status'];

            if (empty($response_status)) {
                $response_status = 'Inprogress';
            }

            if (count($saved_file_data['prepared_product_sync_id']) == count($synced_data['total_synced_id'])) {
                $response_status = 'Completed';
            }
        }

        echo wp_json_encode(['sync_status' => $response_status]);
        die();
    }

    // Delete product sync file
    function delete_sync_status_files() {

        delete_option('_mipl_wc_sync_product_popup_sync_status');

        echo wp_json_encode(['status' => 'success', 'success_message' => __('Product sync completed!',"mipl-wc-multisite-sync")]);
        die();

    }

    // Pause product sync progressbar
    function change_sync_status_pause() {
        $sync_data = get_option('_mipl_wc_sync_product_popup_sync_status', '{}');

        $sync_data = is_string($sync_data) ? json_decode($sync_data, true) : $sync_data;

        if (!is_array($sync_data)) {
            $sync_data = array();
        }

        $sync_data['status'] = 'paused';

        update_option('_mipl_wc_sync_product_popup_sync_status', wp_json_encode($sync_data));

        echo wp_json_encode($sync_data);
        die(); 
    }


    // Start product sync progressbar
    function change_product_sync_status() {

        $sync_data = get_option('_mipl_wc_sync_product_popup_sync_status', '{}');

        $sync_data = is_string($sync_data) ? json_decode($sync_data, true) : $sync_data;

        if (!is_array($sync_data)) {
            $sync_data = array();
        }

        $sync_data['status'] = 'inprogress';

        update_option('_mipl_wc_sync_product_popup_sync_status', wp_json_encode($sync_data));

        echo wp_json_encode($sync_data);
        die(); 

    }


    // Start again remaining produts sync
    function resync_remaining_products() {

        $product_sync_data = get_option('_mipl_wc_sync_product_popup_sync_status');

        if(empty($product_sync_data)){
            return false;
        }

        $post_type = filter_input(INPUT_GET, 'post_type', FILTER_DEFAULT);
        $post_id = filter_input(INPUT_GET, 'post', FILTER_DEFAULT);

        global $pagenow;

        if ((isset($post_type) && $post_type == 'product') || (!empty($post_id) && get_post_type($post_id) == 'product')) {
            mipl_wc_sync_option_add_notice('info','MIPL WC Multisite Sync: The synchronization process has been paused! ' . '<a href="#" style="margin-left:5px" class="mipl_wc_sync_restart_product_sync"> Start Again</a>'. '<a href="#" style="margin-left:10px" class="mipl_wc_sync_abort_product_sync"> Abort</a>');
        }
 
    }


    //
    function abort_product_sync_process(){

        delete_option("_mipl_wc_sync_product_popup_sync_status");
        die();
        
    }
    
    //
    function abort_scheduled_products_m2s(){
        
        delete_option("_mipl_wc_sync_scheduled_product_ids_m2s");
        delete_option("_mipl_wc_sync_scheduled_temp_product_ids_m2s");

        die();
    
    }

    //
    function abort_scheduled_products_s2m(){
        
        delete_option("_mipl_wc_sync_scheduled_product_ids_s2m");
        delete_option("_mipl_wc_sync_scheduled_temp_product_ids_s2m");

        die();
    
    }


    // After dublicate post remove '_mipl_wc_sync_' meta key
    function remove_mipl_meta_key_after_dublicate_post($new_data, $original_data) {

        $post_id = $new_data->get_id();

        if(empty($post_id)){ return; }

        $meta_keys = get_post_meta($post_id);

        foreach ($meta_keys as $meta_key => $meta_value) {
            if (strpos($meta_key, '_mipl_wc_sync_') === 0) { 
                delete_post_meta($post_id, $meta_key);
            }
        }

    }


    // Create Attribute
    function create_attributes($att_id, $data) {

        $attribute_setting = mipl_wc_sync_get_sync_setting('product_attributes_main_to_sub');

        if($attribute_setting != '1'){
            return;
        }

        $create = array(
            'name' => $data['attribute_label'],
            'slug'=>'pa_'.$data['attribute_name'],
            'type' => $data['attribute_type'],
            'order_by' => $data['attribute_orderby'],
            'has_archives' => $data['attribute_public'],
        );

        $this->sync_attribute($att_id,$create);

    }

    function get_all_subsite_attributes(){

        $attribute_data = array();
       
        try {
            $all_attributes = $this->fetch_client("subsite")->get('products/attributes');
        } catch (\Throwable $e) {
            $this->error[] = mipl_wc_sync_get_error_message($e);
        }
        
        if(!empty($all_attributes)){
            $attribute_data = array_column($all_attributes,'slug','id');
        }

        return $attribute_data;

    }
    
    //
    function sync_attribute($att_id,$data){

        $all_attributes = $this->get_all_subsite_attributes();

        if(in_array($data['slug'],$all_attributes)){

            $this->common_func_update_attribute($att_id, $data, $data['slug']);
            return;

        }

        try {
            $result = $this->fetch_client("subsite")->post('products/attributes', $data);
        } catch (\Throwable $e) {
            $this->error[] = mipl_wc_sync_get_error_message($e);
        }

        if (empty($this->error)) {
            $status = "Success";
            $message = "Create product attribute Sync Completed!";
        } else {
            $status = "Failed";
            $message = "Create product attribute Sync Incompleted!";
        }

        $attr_ref_id = "";
        if (!empty($result)) {
            $attr_ref_id = $result->id;
        }

        mipl_wc_sync_save_log([
            'time' => current_time('Y-m-d h:i:s'),
            'type' => 'Product Attributes',
            'id' => $att_id,
            'reference-id' => $attr_ref_id,
            'site-from' => 'Mainsite',
            'site-to' => "Subsite",
            'message' => $message,
            'status' => $status,
        ]);

        $this->after_attribute_sync_synced_its_term($att_id,$data['slug']);

    }

     // Update attribute mainsite to subsite
    function update_attribute($id, $data, $old_slug) {

        $attribute_setting = mipl_wc_sync_get_sync_setting('product_attributes_main_to_sub');

        if($attribute_setting == '1'){

            $attribute_update_data = [
                'name' => $data['attribute_label'],
                'slug'=>'pa_'.$data['attribute_name'],
                'type' => $data['attribute_type'],
                'order_by' => $data['attribute_orderby'],
                'has_archives' => $data['attribute_public'],
            ];

            $this->common_func_update_attribute($id, $attribute_update_data, 'pa_'.$old_slug);
        }
    }


    // Update attribute mainsite to subsite
    function common_func_update_attribute($id, $data, $old_slug) {

        $attributes_list = $this->get_all_subsite_attributes();

        if(in_array($old_slug,$attributes_list)){

            $attr_update_id = array_search($old_slug, $attributes_list);
           
            if(empty($attr_update_id)){ return; }
            
            try{
                $attribute_response = $this->fetch_client("subsite")->put("products/attributes/$attr_update_id", $data);
            } catch (\Throwable $e) {
                $this->error[] = mipl_wc_sync_get_error_message($e);
            }

            if (empty($this->error)) {
                $status = "Success";
                $message = "Update product attribute sync completed!";
            } else {
                $status = "Failed";
                $message = "Update product attribute sync incompleted!";
            }

            mipl_wc_sync_save_log([
                'time' => current_time('Y-m-d h:i:s'),
                'type' => 'Product Attributes',
                'id' => $id,
                'reference-id' => $attr_update_id,
                'site-from' => 'Mainsite',
                'site-to' => "Subsite",
                'message' => $message,
                'status' => $status,
            ]);

        }else{

            $this->sync_attribute($id,$data);

        }    
        
        // 
        $this->after_attribute_sync_synced_its_term($id,$old_slug);

        
    }

 
    //
    function after_attribute_sync_synced_its_term($att_id,$slug_name){

        $args = array(
            'taxonomy'   => $slug_name, 
            'hide_empty' => false,      
        );

        $terms = get_terms($args);

        if (!is_wp_error($terms) && !empty($terms)) {

            foreach ($terms as $term) {

                $term_id = $term->term_id;

                $this->sync_term($term_id, $att_id,$slug_name);

            }

        }
    }

    //
    function create_or_update_term($term_id, $taxonomy_id, $taxonomy) { 
     
        $attribute_setting = mipl_wc_sync_get_sync_setting('product_attributes_main_to_sub');

        if($attribute_setting == '1'){
            $this->sync_term($term_id, $taxonomy_id, $taxonomy);
        }
    }

    //
    function get_all_subsite_attribute_terms(){

        $attribute_data = array();
       
        try {
            $all_attributes = $this->fetch_client("subsite")->get('products/attributes');
        } catch (\Throwable $e) {
            $this->error[] = mipl_wc_sync_get_error_message($e);
        }
        
        if(!empty($all_attributes)){
            $attribute_data = array_column($all_attributes,'slug','id');
        }

        return $attribute_data;

    }


    // Update term
    function sync_term($term_id, $taxonomy_id, $taxonomy) {
        
        $terms_info = mipl_wc_json_get_item("products/attributes/$taxonomy_id/terms/$term_id");

        if(!empty($terms_info) && !empty($terms_info['status'] && $terms_info['status']=='error')){ return false; }

        $terms_data = $terms_info['data'];

        if(empty($terms_data)){
            return;
        }

        unset($terms_data['id']);
        $term_slug = $terms_data['slug'];

        $attribute_data = $this->get_all_subsite_attributes();

        $site_attribute_id = array_search($taxonomy,$attribute_data);

        if(empty($site_attribute_id)){
            return;
        }

        $all_attribute_terms = [];
        $params = ['_fields'  => 'id,slug','per_page' => 100,'page'=> 1];

        try {
            do {
                $terms = $this->fetch_client( "subsite" )->get( "products/attributes/{$site_attribute_id}/terms", $params );

                if ( ! empty( $terms ) && is_array( $terms ) ) {
                    $all_attribute_terms = array_merge( $all_attribute_terms, $terms );
                }

                $params['page']++;
            } while ( is_array( $terms ) && count( $terms ) === 100 );

        } catch ( \Throwable $e ) {
            $this->error[] = mipl_wc_sync_get_error_message( $e );
        }

        $existing_term_id = null;

        if(!empty($all_attribute_terms)){

            foreach ($all_attribute_terms as $term_obj) {
                if ($term_obj->slug == $term_slug) {
                    $existing_term_id = $term_obj->id;
                    break; 
                }
            }

        }

        $term_ref_id = get_term_meta($term_id, '_mipl_wc_sync_ref_attribute_term_id', true);

        if(empty($term_ref_id) && empty($existing_term_id)) {
            $this->common_func_create_terms($term_id,$taxonomy,$terms_data);
            return;
        }

        $site_term_id = '';
        if(empty($term_ref_id)){
            $site_term_id = $existing_term_id; 
        }else{
            $site_term_id = $term_ref_id; 
        }

        try{
            $updated_term_data = $this->fetch_client("subsite")->put("products/attributes/$site_attribute_id/terms/$site_term_id", $terms_data);

            $status = "Success";
            $message = "Update Attribute Terms Sync Completed!";

        } catch (\Throwable $e) {
            $this->error[] = mipl_wc_sync_get_error_message($e);

            $status = "Failed";
            $message = "Update Attribute Terms Sync Incompleted! ".mipl_wc_sync_get_error_message($e);
        }
        
        mipl_wc_sync_save_log([
            'time' => current_time('Y-m-d h:i:s'),
            'type' => 'Product Attributes Terms',
            'id' => $term_id,
            'reference-id' => $site_term_id,
            'site-from' => 'Mainsite',
            'site-to' => "Subsite",
            'message' => $message,
            'status' => $status,
        ]);
    
    }

     // Common function for create terms
     function common_func_create_terms($term_id,$taxonomy,$terms_data){

        $attributes_list = array();

        try {
            $attributes_list = $this->fetch_client("subsite")->get('products/attributes');
        } catch (\Throwable $e) {
            $this->error[] = mipl_wc_sync_get_error_message($e);
        }

        $attribute_data = array_column($attributes_list,'slug','id');

        $site_attribute_id = array_search($taxonomy,$attribute_data);

        if(empty($site_attribute_id)){
           return;
        }

        try {
            $created_terms_response = $this->fetch_client("subsite")->post('products/attributes/'.$site_attribute_id.'/terms', $terms_data);
            update_term_meta($term_id, '_mipl_wc_sync_ref_attribute_term_id', $created_terms_response->id);

        } catch (\Throwable $e) {
            $error_message = mipl_wc_sync_get_error_message($e);
            $this->error[] = $error_message;
        }

        if (empty($this->error)) {
            $status = "Success";
            $message = "Create Attribute Terms Sync Completed!";
        } else {
            $status = "Failed";
            $message = "Create Attribute Terms Sync Incompleted! ".$error_message;
        }

        $term_ref_id = "";
        if (!empty($created_terms_response)) {
            $term_ref_id = $created_terms_response->id;
        }

        mipl_wc_sync_save_log([
            'time' => current_time('Y-m-d h:i:s'),
            'type' => 'Product Attributes Terms',
            'id' => $term_id,
            'reference-id' => $term_ref_id,
            'site-from' => 'Mainsite',
            'site-to' => "Subsite",
            'message' => $message,
            'status' => $status,
        ]);

    }


    function get_common_settings_func() {

        $sync_settings        = [];
        $exclude_meta_keys    = [];
        $product_sync_filter  = mipl_wc_sync_get_sync_setting('product_sync_details');

        $saved_settings = get_option('_mipl_wc_sync_settings', '');
        $saved_settings = ! empty($saved_settings) ? json_decode($saved_settings, true) : [];

        if ( ! is_array($saved_settings) ) {
            $saved_settings = [];
        }

        $sync_items = $saved_settings['sync_items'] ?? [];

        if ( $product_sync_filter === 'all' ) {
            $sync_settings = $sync_items['product_sync_exclude_details'] ?? [];
        } else {
            $sync_settings = $sync_items['product_sync_include_details'] ?? [];
        }

        $exclude_meta_keys     = mipl_wc_sync_get_sync_setting('product_sync_exclude_meta_keys') ?: [];
        $category_sync_filter  = mipl_wc_sync_get_sync_setting('product_sync_create_categories');
        $attribute_sync_filter = mipl_wc_sync_get_sync_setting('product_sync_create_attribute');
        $brand_sync_filter     = mipl_wc_sync_get_sync_setting('product_sync_create_brands');

        $enable_sku = get_option('_mipl_wc_sync_enable_sku_map') === '1';

        $mainsite_prefix = get_option('_mipl_wc_sync_mainsite_prefix', '');
        $mainsite_suffix = get_option('_mipl_wc_sync_mainsite_suffix', '');
        $subsite_prefix  = get_option('_mipl_wc_sync_subsite_prefix', '');
        $subsite_suffix  = get_option('_mipl_wc_sync_subsite_suffix', '');

        $sync_settings_list   = ! empty($sync_settings) ? implode(', ', $sync_settings) : '-';
        $exclude_meta_label   = ! empty($exclude_meta_keys) ? implode(', ', $exclude_meta_keys) : '-';

        $category_sync_label  = $category_sync_filter ? 'Yes' : 'No';
        $attribute_sync_label = $attribute_sync_filter ? 'Yes' : 'No';
        $brand_sync_label     = $brand_sync_filter ? 'Yes' : 'No';

        $enable_sku_label     = $enable_sku ? 'Enabled' : 'Disabled';

        $mainsite_prefix_label = $mainsite_prefix ?: '-';
        $mainsite_suffix_label = $mainsite_suffix ?: '-';
        $subsite_prefix_label  = $subsite_prefix ?: '-';
        $subsite_suffix_label  = $subsite_suffix ?: '-';

        ob_start();
        ?>
        <div style="margin-top:15px; border:1px solid #ddd; border-radius:6px; overflow:hidden;">
            <div style="background:#f1f5f9; padding:10px 15px; font-weight:600;">
                <?php echo esc_html('Substore — Product Synchronization Settings'); ?>
            </div>

            <table cellspacing="0" cellpadding="6" style="width:100%; border-collapse:collapse;">
                <tbody>
                    <tr style="background:#fafafa;">
                        <th align="left" width="35%">Products</th>
                        <td><?php echo esc_html( ucfirst($product_sync_filter ?: '-') . ' Details' ); ?></td>
                    </tr>

                    <tr>
                        <th align="left"><?php echo ( $product_sync_filter == 'all' ) ? 'Exclude Details' : 'Include Details'; ?></th>
                        <td><?php echo esc_html($sync_settings_list); ?></td>
                    </tr>

                    <tr style="background:#fafafa;">
                        <th align="left">Exclude Meta Keys</th>
                        <td><?php echo esc_html($exclude_meta_label); ?></td>
                    </tr>

                    <tr>
                        <th align="left">Create Categories</th>
                        <td><?php echo esc_html($category_sync_label); ?></td>
                    </tr>

                    <tr style="background:#fafafa;">
                        <th align="left">Create Attributes</th>
                        <td><?php echo esc_html($attribute_sync_label); ?></td>
                    </tr>

                    <tr>
                        <th align="left">Create Brands</th>
                        <td><?php echo esc_html($brand_sync_label); ?></td>
                    </tr>

                    <tr style="background:#fafafa;">
                        <th align="left">SKU Mapping</th>
                        <td><?php echo esc_html($enable_sku_label); ?></td>
                    </tr>

                    <?php if ( $enable_sku ) : ?>
                        <tr>
                            <th align="left">Main Site SKU Prefix</th>
                            <td><?php echo esc_html($mainsite_prefix_label); ?></td>
                        </tr>

                        <tr style="background:#fafafa;">
                            <th align="left">Main Site SKU Suffix</th>
                            <td><?php echo esc_html($mainsite_suffix_label); ?></td>
                        </tr>

                        <tr>
                            <th align="left">Subsite SKU Prefix</th>
                            <td><?php echo esc_html($subsite_prefix_label); ?></td>
                        </tr>

                        <tr style="background:#fafafa;">
                            <th align="left">Subsite SKU Suffix</th>
                            <td><?php echo esc_html($subsite_suffix_label); ?></td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
        return ob_get_clean();
    }


    //
    function mipl_wc_sync_get_settings_layout(){

        $sync_settings = $this->get_common_settings_func();

        echo wp_json_encode(['status' => 'success', 'data' => $sync_settings]);
        die();

    }

    
    //
    function set_variations_stock_batch($products_items) {

        if (empty($products_items)) {
            return false;
        }

        $variation_updates = [];

        foreach ($products_items as $item) {

            $product_id   = isset($item['product_id']) ? $item['product_id'] : '';
            $variation_id = isset($item['variation_id']) ? $item['variation_id'] : '';

            if (empty($product_id) || empty($variation_id)) {
                continue;
            }

            $meta_key   = '_mipl_wc_sync_product_reference_id';
            $meta_value = $product_id;
            $mainsite_product_id = mipl_wc_sync_get_post_meta($meta_key, $meta_value);

            if (empty($mainsite_product_id)) {
                continue;
            }

            $saved_variation = get_post_meta($mainsite_product_id, '_mipl_wc_sync_variations_details', true);
            if (empty($saved_variation)) {
                continue;
            }

            $varitaions_details = json_decode($saved_variation, true);
            if (empty($varitaions_details)) {
                continue;
            }

            $mainsite_var_id = '';
            if (isset($varitaions_details[$product_id])) {
                $mainsite_var_ids = $varitaions_details[$product_id];
                foreach ($mainsite_var_ids as $var_key => $var_value) {
                    if ($var_value == $variation_id) {
                        $mainsite_var_id = $var_key;
                        break;
                    }
                }
            }


            if (empty($mainsite_var_id)) {
                continue;
            }

            try {
                $variation = $this->fetch_client("subsite")->get("products/$product_id/variations/$variation_id");
                if (empty($variation)) {
                    continue;
                }
            } catch (\Throwable $e) {
                $this->error[] = mipl_wc_sync_get_error_message($e);
                continue;
            }

            $variation_updates[$mainsite_product_id][] = [
                'product_id'    => $mainsite_product_id,
                'id'             => $mainsite_var_id,
                'stock_quantity' => $variation->stock_quantity,
                'manage_stock'   => isset($variation->manage_stock) ? $variation->manage_stock : true,
                'stock_status'   => isset($variation->stock_status) ? $variation->stock_status : 'instock',
                'site_var_id'    => $variation_id,
            ];
        }

        foreach ($variation_updates as $mainsite_product_id => $updates) {

            $batch_payload = ['update' => $updates];

            try {
                $result = mipl_wc_json_batch_items('products/' . $mainsite_product_id . '/variations/batch', $batch_payload);

                $updated_vars = [];
                if (!empty($result['status']) && $result['status'] == 'success' && !empty($result['data']['update'])) {
                    foreach ($result['data']['update'] as $updated_item) {
                        if (!empty($updated_item['id'])) {
                            $updated_vars[$updated_item['id']] = $updated_item;
                        }
                    }
                }

                foreach ($updates as $update_item) {
                    $mainsite_var_id = $update_item['id'];
                    $site_var_id     = $update_item['site_var_id'];

                    if (isset($updated_vars[$mainsite_var_id])) {
                        
                        $status  = "Success";
                        $message = "Variation Stock Sync Completed!";

                    } else {
                        $status  = "Failed";
                        $message = "Variation Stock Sync Incompleted!";
                    }

                    mipl_wc_sync_save_log([
                        'time'         => current_time('Y-m-d h:i:s'),
                        'type'         => 'Product Variation',
                        'id'           => $mainsite_var_id,
                        'reference-id' => $site_var_id,
                        'site-from'    => 'Subsite',
                        'site-to'      => 'Mainsite',
                        'message'      => $message,
                        'status'       => $status,
                    ]);
                }

            } catch (\Throwable $e) {
                foreach ($updates as $update_item) {
                    $mainsite_var_id = $update_item['id'];
                    $site_var_id     = $update_item['site_var_id'];

                    $status  = "Failed";
                    $message = "Variation Stock Sync Incompleted! " . mipl_wc_sync_get_error_message($e);

                    $this->error[] = mipl_wc_sync_get_error_message($e);

                    mipl_wc_sync_save_log([
                        'time'         => current_time('Y-m-d h:i:s'),
                        'type'         => 'Product Variation',
                        'id'           => $mainsite_var_id,
                        'reference-id' => $site_var_id,
                        'site-from'    => 'Subsite',
                        'site-to'      => 'Mainsite',
                        'message'      => $message,
                        'status'       => $status,
                    ]);
                }
            }
        }

    }



}