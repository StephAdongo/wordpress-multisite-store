<?php

namespace MIPL_WC_Sync;

Class MIPL_WC_Sync_Customers {

    use MIPL_WC_SYNC_API_Client;

    public $error;

    function __construct() {

        $this->error = array();

    }


    // customer synchronization and update subsite to mainsite using batch
    function customer_sync_batch_s2m( $customers_info ) {

        if ( empty( $customers_info ) || ! is_array( $customers_info ) ) {
            return;
        }

        $customers_info = json_decode(json_encode($customers_info),true);

        $batch_payload = [
            'create' => [],
            'update' => [],
        ];
        $customer_map  = [];

        foreach ( $customers_info as $info ) {

            $email = ! empty( $info['billing']['email'] )
                ? $info['billing']['email']
                : $info['email'];

            $billing = [
                'billing_first_name' => $info['billing']['first_name'],
                'billing_last_name'  => $info['billing']['last_name'],
                'billing_company'    => $info['billing']['company'],
                'billing_address_1'  => $info['billing']['address_1'],
                'billing_address_2'  => $info['billing']['address_2'],
                'billing_city'       => $info['billing']['city'],
                'billing_state'      => $info['billing']['state'],
                'billing_postcode'   => $info['billing']['postcode'],
                'billing_country'    => $info['billing']['country'],
                'billing_email'      => $email,
                'billing_phone'      => $info['billing']['phone'],
            ];

            $shipping = [
                'shipping_first_name' => $info['shipping']['first_name'],
                'shipping_last_name'  => $info['shipping']['last_name'],
                'shipping_company'    => $info['shipping']['company'],
                'shipping_address_1'  => $info['shipping']['address_1'],
                'shipping_address_2'  => $info['shipping']['address_2'],
                'shipping_city'       => $info['shipping']['city'],
                'shipping_state'      => $info['shipping']['state'],
                'shipping_postcode'   => $info['shipping']['postcode'],
                'shipping_country'    => $info['shipping']['country'],
                'shipping_phone'      => $info['shipping']['phone'],
            ];

            $existing_user = get_user_by( 'login', $info['username'] );

            $payload = [
                'email'      => $info['email'],
                'first_name' => $info['first_name'],
                'last_name'  => $info['last_name'],
                'username'   => $info['username'],
                'billing'    => $billing,
                'shipping'   => $shipping,
                'meta_data'  => $info['meta_data'],
            ];

            if ( $existing_user ) {
                $payload['id'] = $existing_user->ID;
                $batch_payload['update'][] = $payload;
            } else {
                $batch_payload['create'][] = $payload;
            }

            $customer_map[] = [
                'id'       => $info['id'],
                'billing'  => $billing,
                'shipping' => $shipping,
                'info'     => $info,
                'existing' => $existing_user ? true : false,
            ];
        }

        add_filter( 'woocommerce_rest_check_permissions', fn() => true, 99 );

        $result     = mipl_wc_json_batch_items( 'customers/batch', $batch_payload );
        $site_title = get_the_title( $site );

        if ( ! empty( $result ) && ! empty( $result['status'] ) && $result['status'] == 'success' && ! empty( $result['data'] ) ) {

            $data = $result['data'];

            $created_response = isset( $data['create'] ) ? $data['create'] : [];
            $updated_response = isset( $data['update'] ) ? $data['update'] : [];

            $responses = array_merge( $created_response, $updated_response );

            foreach ( $responses as $index => $res ) {

                $map_item    = $customer_map[ $index ];
                $info        = $map_item['info'];
                $customer_id = $map_item['id'];
                $billing     = $map_item['billing'];
                $shipping    = $map_item['shipping'];

                $main_id = ! empty( $res['id'] ) ? $res['id'] : '';

                if ( $main_id ) {

                    add_user_meta( $main_id, '_mipl_wc_sync_site_user_id', $customer_id );

                    $reference_details = [
                        $site => [
                            'ref_details' => [
                                'id'         => $customer_id,
                                'email'      => $info['email'],
                                'first_name' => $info['first_name'],
                                'last_name'  => $info['last_name'],
                                'role'       => $info['role'],
                                'username'   => $info['username'],
                            ],
                        ],
                    ];

                    $reference_billing  = [ $site => [ 'billing'  => $billing ] ];
                    $reference_shipping = [ $site => [ 'shipping' => $shipping ] ];

                    update_user_meta( $main_id, '_mipl_wc_sync_user_reference_details', wp_json_encode( $reference_details ) );
                    update_user_meta( $main_id, '_mipl_wc_sync_user_reference_billing_details', wp_json_encode( $reference_billing ) );
                    update_user_meta( $main_id, '_mipl_wc_sync_user_reference_shipping_details', wp_json_encode( $reference_shipping ) );

                    $status  = 'Success';
                    $message = ( $map_item['existing'] ? 'Update' : 'Create' ) .
                        ' user sync completed! Username: ' . $info['username'] . ' Email: ' . $info['email'];

                } else {
                    $status  = 'Failed';
                    $message = 'User sync incompleted! ' . ( $res['error']['message'] ?? '' );
                }

                mipl_wc_sync_save_log( [
                    'time'         => current_time( 'Y-m-d h:i:s' ),
                    'type'         => 'Customer',
                    'id'           => $main_id,
                    'reference-id' => $customer_id,
                    'site-from'    => 'Subsite',
                    'site-to'      => 'Mainstite',
                    'message'      => $message,
                    'status'       => $status,
                ] );

                $this->enable_email_customer_new_account_setting();
            }

        } else {
            $error_message = ! empty( $result['error_message'] ) ? $result['error_message'] : '';

            foreach ( $customer_map as $map_item ) {
                mipl_wc_sync_save_log( [
                    'time'         => current_time( 'Y-m-d h:i:s' ),
                    'type'         => 'Customer',
                    'id'           => 0,
                    'reference-id' => $map_item['id'],
                    'site-from'    => 'Subsite',
                    'site-to'      => 'Mainsite',
                    'message'      => 'User sync incompleted! ' . $error_message,
                    'status'       => 'Failed',
                ] );
            }
        }

    }


    // Customer sync and update subsite to mainsite
    function customer_sync($customer_info,$check_sync_setting = true) {

        if (empty($customer_info)) {
            return false;
        }

        $customer_setting = mipl_wc_sync_get_sync_setting('customer_subsite_to_main');

        $customer_id = $customer_info['id'];

        $user_id = email_exists($customer_info['email']);

        $users = get_users(array(
            'meta_key' => '_mipl_wc_sync_site_user_id',
            'meta_value' => $customer_id,
        ));

        $current_user_id = "";
        if (!empty($users)) {
            $current_user_id = $users[0]->ID;
        }

        $customer_email = $customer_info['billing']['email'];
        if (empty($customer_email)) {
            $email = $customer_info['email'];
        } else {
            $email = $customer_info['billing']['email'];
        }

        $customer['billing'] = [
            'billing_first_name' => $customer_info['billing']['first_name'],
            'billing_last_name' => $customer_info['billing']['last_name'],
            'billing_company' => $customer_info['billing']['company'],
            'billing_address_1' => $customer_info['billing']['address_1'],
            'billing_address_2' => $customer_info['billing']['address_2'],
            'billing_city' => $customer_info['billing']['city'],
            'billing_state' => $customer_info['billing']['state'],
            'billing_postcode' => $customer_info['billing']['postcode'],
            'billing_country' => $customer_info['billing']['country'],
            'billing_email' => $email,
            'billing_phone' => $customer_info['billing']['phone']
        ];

        $customer['shipping'] = [
            'shipping_first_name' => $customer_info['shipping']['first_name'],
            'shipping_last_name' => $customer_info['shipping']['last_name'],
            'shipping_company' => $customer_info['shipping']['company'],
            'shipping_address_1' => $customer_info['shipping']['address_1'],
            'shipping_address_2' => $customer_info['shipping']['address_2'],
            'shipping_city' => $customer_info['shipping']['city'],
            'shipping_state' => $customer_info['shipping']['state'],
            'shipping_postcode' => $customer_info['shipping']['postcode'],
            'shipping_country' => $customer_info['shipping']['country'],
            'shipping_phone' => $customer_info['shipping']['phone']
        ];

        $customer_data = [
            'email' => $customer_info['email'],
            'first_name' => $customer_info['first_name'],
            'last_name' => $customer_info['last_name'],
            'username' => $customer_info['username'],
            'billing' => $customer['billing'],
            'shipping' => $customer['shipping'],
        ];

        $customer_update_setting = mipl_wc_sync_get_sync_setting('customer_update_existing_customer');

        if ($user_id && $customer_update_setting == '1' && $check_sync_setting) {

            if ($user_id) {
                $u_id = $user_id;
            } else {
                $u_id = $current_user_id;
            }

            $reference_details = get_user_meta($u_id, '_mipl_wc_sync_user_reference_details', true);
            $reference_billing_details = get_user_meta($u_id, '_mipl_wc_sync_user_reference_billing_details', true);
            $reference_shipping_details = get_user_meta($u_id, '_mipl_wc_sync_user_reference_shipping_details', true);

            if (empty($reference_details)) {
                $reference_details = array();
            } else {
                $reference_details = json_decode($reference_details, true);
            }

            if (empty($reference_billing_details)) {
                $reference_billing_details = array();
            } else {
                $reference_billing_details = json_decode($reference_billing_details, true);
            }

            if (empty($reference_shipping_details)) {
                $reference_shipping_details = array();
            } else {
                $reference_shipping_details = json_decode($reference_shipping_details, true);
            }

            $reference_details = [
                'ref_details' => [
                    'id' => $customer_id,
                    'email' => $customer_info['email'],
                    'first_name' => $customer_info['first_name'],
                    'last_name' => $customer_info['last_name'],
                    'role' => $customer_info['role'],
                    'username' => $customer_info['username'],
                ]
            ];

            $reference_billing_details = [
                'billing' => $customer['billing'],
            ];

            $reference_shipping_details = [
                'shipping' => $customer['shipping'],
            ];

            update_user_meta($u_id, '_mipl_wc_sync_site_user_id', sanitize_text_field($customer_id));
            update_user_meta($u_id, '_mipl_wc_sync_user_reference_details', wp_json_encode($reference_details));
            update_user_meta($u_id, '_mipl_wc_sync_user_reference_billing_details', wp_json_encode($reference_billing_details));
            update_user_meta($u_id, '_mipl_wc_sync_user_reference_shipping_details', wp_json_encode($reference_shipping_details));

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
                        add_user_to_blog($site_id, $user_id, 'customer');
                    }

                }

            }

        }

        unset($customer_info['id']);

        if ($user_id == false && empty($current_user_id)) {

            if($customer_setting != '1' && $check_sync_setting){
                return false;
            }

            $this->disable_email_customer_new_account_setting();

            $result = mipl_wc_json_create_item("customers",$customer_data);

            $created_customer_id = '';
            if(!empty($result) && !empty($result['status']) && $result['status'] == 'success'){

                $created_customer_res = $result['data'];
                $created_customer_id = $created_customer_res['id'];

                add_user_meta($created_customer_id, '_mipl_wc_sync_site_user_id', sanitize_text_field($customer_id));

                $reference_details = [
                    'ref_details' => [
                        'id' => $customer_id,
                        'email' => $customer_info['email'],
                        'first_name' => $customer_info['first_name'],
                        'last_name' => $customer_info['last_name'],
                        'role' => $customer_info['role'],
                        'username' => $customer_info['username'],
                    ]
                ];
    
                $reference_billing_details = [
                    'billing' => $customer['billing'],
                ];
    
                $reference_shipping_details = [
                    'shipping' => $customer['shipping'],
                ];
                
                update_user_meta($created_customer_id, '_mipl_wc_sync_user_reference_details', wp_json_encode($reference_details));
                $saved_res = update_user_meta($created_customer_id, '_mipl_wc_sync_user_reference_billing_details', wp_json_encode($reference_billing_details));
                update_user_meta($created_customer_id, '_mipl_wc_sync_user_reference_shipping_details', wp_json_encode($reference_shipping_details));
                
                $status = "Success";
                $message = "Create user sync completed! Username: " . $customer_info['username'] . ' Email: ' . $customer_info['email'];

            }else{

                $this->error = $result['error_message'];

                $status = "Failed";
                $message = "Create user sync incompleted! " .$result['error_message'];
            }

            $csv_array = [
                'time' => current_time('Y-m-d h:i:s'),
                'type' => 'Customer',
                'id' => $created_customer_id,
                'reference-id' => $customer_id,
                'site-from' => 'Subsite',
                'site-to' => 'Mainsite',
                'message' => $message,
                'status' => $status,
            ];

            if (!empty($csv_array)) {
                mipl_wc_sync_save_log($csv_array);
            }

            // Enabled email setting
            $this->enable_email_customer_new_account_setting();
         
        } else {

            $user_name = $customer_info['username'];
            unset($customer_info['username']);

            if ($customer_update_setting != '1' && $check_sync_setting) {
                return false;
            }

            if (empty($current_user_id)) {
                $current_id = $user_id;
            } else {
                $current_id = $current_user_id;
            }

            $update_result = mipl_wc_json_update_item("customers/".$current_user_id,$customer_info);

            if(!empty($update_result) && !empty($update_result['status']) && $update_result['status'] == 'success'){

                $status = "Success";
                $message = "Update customer sync completed! Username: " . $user_name . ' Email: ' . $customer_info['email'];
     

            }else{

                $status = "Failed";
                $message = "Update customer sync incompleted!" . $update_result['error_message'];

            }

            $csv_array = [
                'time' => current_time('Y-m-d h:i:s'),
                'type' => 'Customer',
                'id' => $current_id,
                'reference-id' => $customer_id,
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

    // Delete customer
    function delete_customer($id) {

        if (empty($id)) {
            return false;
        }

        $users = get_users(array(
            'meta_key' => '_mipl_wc_sync_site_user_id',
            'meta_value' => $id,
        ));

        $user_id = '';
        if (!empty($users)) {
            $user_id = $users[0]->ID;
        }
  
        $user = get_user_by('id', $user_id);
        if (empty($user)) {
            return false;
        }
        
        $result = "";
        if ($user) {
            require_once(ABSPATH.'wp-admin/includes/user.php');
            $result = wp_delete_user($user_id);
        }

        if(!empty($result)){
            $status = "Success";
            $message = "Customer is deleted!";
        } else {
            $status = "Failed";
            $message = "Customer is not deleted!";
        }

        $csv_array = [
            'time' => current_time('Y-m-d h:i:s'),
            'type' => 'Customer',
            'id' => $user_id,
            'reference-id' => $id,
            'site-from' => 'Subsite',
            'site-to' => 'Mainsite',
            'message' => $message,
            'status' => $status,
        ];

        if (!empty($csv_array)) {
            mipl_wc_sync_save_log($csv_array);
        }
        
    }

    // Add custom columns 
    function modify_user_table($column) {

        $column["Reference"] = "Reference Id's";
        return $column;
    }

    // Show user custom values
    function show_users_custom_columns_data($value, $column_name, $user_id) {

        $reference_details = get_user_meta($user_id, '_mipl_wc_sync_user_reference_details', true);
        $reference_details = json_decode($reference_details, true);
        $site_url = "";
        $saved_settings = get_option('_mipl_wc_sync_settings');

        if (!empty($saved_settings)) {
            $saved_settings = json_decode($saved_settings, true);
        }else{
            $saved_settings = array();
        }

        if (isset($saved_settings['subsite_url']) && !empty($saved_settings['subsite_url'])) {
            $site_url = $saved_settings['subsite_url'];
        }

        switch ($column_name) {
            case 'Reference' :

                if (isset($reference_details) && (!empty($site_url))) {
                    foreach ($reference_details as $site_id => $data) {
                        $site_url = rtrim($site_url, '/');
                        $site = $site_url . '/wp-admin/user-edit.php?user_id=' . $data["id"];
                        $ref_string = '<a href=' . esc_url($site) . ' target="_blank">' . esc_html('#' . $data["id"]) . '</a>';
                    }
                    return $ref_string;
                } else {
                    return '-';
                }
                break;
        }
    }

    // Show reference details 
    function show_users_custom_data($users) {
        $user_data = (array) $users;
        $user_id = $user_data['ID'];

        $reference_details = get_user_meta($user_id, '_mipl_wc_sync_user_reference_details', true);
        if (empty($reference_details)) {
            return false;
        }

        $reference_details = json_decode($reference_details, true);

        $reference_billing_details = get_user_meta($user_id, '_mipl_wc_sync_user_reference_billing_details', true);
        $reference_billing_details = json_decode($reference_billing_details, true);

        $reference_shipping_details = get_user_meta($user_id, '_mipl_wc_sync_user_reference_shipping_details', true);
        $reference_shipping_details = json_decode($reference_shipping_details, true);

        add_thickbox();
        ?>
        <div class="mipl_wc_sync_user_sync_data">
            <h2><?php esc_html_e("Reference Sync Details","mipl-wc-multisite-sync")?></h2>
            <table class="mipl_wc_sync_veiw_details">
                <tr>
                    <td><?php esc_html_e("#ID","mipl-wc-multisite-sync")?></td>
                    <td><?php esc_html_e("Action","mipl-wc-multisite-sync")?></td>
                </tr>
                <?php
                $sync_details = array();
                if (!empty($reference_details)) {
                    foreach ($reference_details as $key => $ref_data) {

                        $sync_details = [
                            'id' => $ref_data['id'],
                            'email' => $ref_data['email'],
                            'first Name' => $ref_data['first_name'],
                            'last Name' => $ref_data['last_name'],
                            'role' => $ref_data['role'],
                            'username' => $ref_data['username'],
                        ];
                        ?>
                        <tr>
                            <td>
                                <?php echo esc_html('#' . $ref_data['id']); ?>
                            </td>
                            <td>
                                <a href="#TB_inline?&width=600&height=550&inlineId=mipl-user-content-box-<?php echo esc_html($ref_data['id']); ?>" class="thickbox mipl_wc_sync_view_details" title="Reference Sync Details<?php echo esc_html('  ' . 'Ref ID:  #' . $ref_data['id'] . ' ' . 'Username:' . $ref_data['username']); ?>"><?php esc_html_e("View","mipl-wc-multisite-sync") ?></a>	

                                <div id="mipl-user-content-box-<?php echo esc_html($ref_data['id']); ?>" style="display:none;">  

                                    <div class="mipl_wc_sync_gerneral_details">
                                        <h2><?php esc_html_e("General Details","mipl-wc-multisite-sync"); ?></h2>
                                        <?php
                                        foreach ($sync_details as $sync_key => $sync_value) {
                                            ?>
                                            <div class = "mipl_wc_sync_view_data">
                                                <span class="mipl_wc_sync_key"><?php echo esc_html(ucwords($sync_key . ':')) ?></span>
                                                <?php
                                                if (!empty($sync_value)) {
                                                    ?><span class="mipl_wc_sync_value"><?php echo esc_html($sync_value) ?></span>
                                                    <?php
                                                } else {
                                                    ?><span class="mipl_wc_sync_value"><?php echo esc_html('-'); ?></span>
                                                    <?php
                                                }
                                                ?>
                                            </div>
                                            <?php
                                        }
                                        ?>
                                    </div>
                                    <?php
                                    $dynamic_field = WC()->checkout->get_checkout_fields();
                                    
                                    $billing_array =[];

                                    if (!empty($reference_billing_details)) {

                                        foreach ($reference_billing_details as $billing_title => $value) {
                                            foreach($value as $billing_key=>$billing_value){

                                            if(isset($dynamic_field[$billing_title][$billing_key])){
                                                $billing_array[$dynamic_field[$billing_title][$billing_key]['label']]= $billing_value;
                                            }


                                            }
                                        }
                                    }
                                    ?>
                                    <div class="mipl_wc_sync_billing_details">
                                        <h2><?php esc_html_e("Billing Details","mipl-wc-multisite-sync") ?></h2>
                                        <?php
                                        if (!empty($billing_array)) {

                                            foreach ($billing_array as $billing_ref_key => $billing_ref_value) {
                                                if(!empty($billing_ref_key)){
                                                    ?>
                                                    <div class = "mipl_wc_sync_billing_view">
                                                        <span class="mipl_wc_sync_billing_key"><?php echo esc_html(ucwords($billing_ref_key . ':')) ?></span>
                                                        <?php
                                                        if (!empty($billing_ref_value)) {
                                                            ?><span class="mipl_wc_sync_billing_value"><?php echo esc_html($billing_ref_value); ?></span>
                                                            <?php
                                                        } else {
                                                            ?><span class="mipl_wc_sync_billing_value"><?php echo esc_html('-'); ?></span>
                                                            <?php
                                                        }
                                                        ?>
                                                    </div>
                                                    <?php
                                                }
                                            }
                                        }
                                        ?>
                                    </div>

                                    <?php

                                    $shipping_array = [];
                                    if (!empty($reference_shipping_details)) {

                                        foreach ($reference_shipping_details as $shipping_title => $value) {

                                            foreach($value as $shipping_key=>$shipping_value){

                                                if(isset($dynamic_field[$shipping_title][$shipping_key])){
                                                    $shipping_array[$dynamic_field[$shipping_title][$shipping_key]['label']]= $shipping_value;
                                                }
                                            }

                                        }
                                    }
                                    ?>
                                    <div class="mipl_wc_sync_shipping_details">
                                        <h2><?php esc_html_e("Shipping Details","mipl-wc-multisite-sync") ?></h2>
                                        <?php
                                        if (!empty($shipping_array)) {

                                            foreach ($shipping_array as $shipping_ref_key => $shipping_ref_value) {
                                                if(!empty($shipping_ref_key)){
                                                    ?>
                                                    <div class = "mipl_wc_sync_shipping_view">
                                                        <span class="mipl_wc_sync_shipping_key"><?php echo esc_html(ucwords($shipping_ref_key . ':')) ?></span>
                                                        <?php
                                                        if (!empty($shipping_ref_value)) {
                                                            ?><span class="mipl_wc_sync_shipping_value"><?php echo esc_html($shipping_ref_value); ?></span>
                                                            <?php
                                                        } else {
                                                            ?><span class="mipl_wc_sync_shipping_value"><?php echo esc_html('-'); ?></span>
                                                            <?php
                                                        }
                                                        ?>
                                                    </div>
                                                    <?php
                                                }
                                            }
                                        }
                                        ?>
                                    </div>
                                </div>
                            </td>
                        </tr>
                        <?php
                    }
                }
                ?>
            </table>
        </div>
        <?php
    }

    // Manually missing users sync
    function sync_missing_customers() {

        global $wpdb;

        $saved_time = get_option('_mipl_wc_sync_last_updated_customer_time');

        if (empty($saved_time)) {

            $per_page = 5;
            $all_customers = array();
            $page = 1;
            $next_page = true;
            do {
                try {
                    $customer_response = $this->fetch_client('subsite')->get('customers', array('per_page' => $per_page, 'page' => $page));
                } catch (\Throwable $e) {
                    $this->error[] = mipl_wc_sync_get_error_message($e);
                }

                if (!empty($customer_response)) {
                    $all_customers = array_merge($all_customers, $customer_response);
                    $page++;
                } else {
                    $next_page = false;
                }
            } while ($next_page);

            if (empty($all_customers)) {
                echo wp_json_encode(array('status' => 'error', 'error_message' => __('There are no missing customers availables!',"mipl-wc-multisite-sync")));
                die();
            }

            $i = 0;
            foreach ($all_customers as $res_key => $customer_value) {

                $user_info = (array) $customer_value;                        
                $user_info = wp_json_encode($user_info);                        
                $user_decoded_data = json_decode($user_info, true);

                $result = $this->customer_sync($user_decoded_data);
                $i++;
            }
        } else {

            $manually_sync_time = wp_date('Y-m-d\TH:i:s', $saved_time);

            if (!empty($manually_sync_time)) {
                try {
                    $updated_user_response = $this->fetch_client('subsite')->get('customers', array('modified_after' => $manually_sync_time, 'per_page' => 100));
                } catch (\Throwable $e) {
                    $this->error['subsite'] = mipl_wc_sync_get_error_message($e);
                }
            }

            $i = 0;
            if (!empty($updated_user_response)) {
                foreach ($updated_user_response as $res_key => $res_value) {
                    if (strtotime($res_value->date_modified) > $saved_time) {

                        $user_info = (array) $res_value;                        
                        $user_info = wp_json_encode($user_info);                        
                        $user_decoded_data = json_decode($user_info, true);

                        $result = $this->customer_sync($user_decoded_data);
                        $i++;
                    }
                }
            }
        }

        $customer_trash_setting = mipl_wc_sync_get_sync_setting('customer_delete');

        // Delete customer
        if ($customer_trash_setting == '1') {
            $results = $wpdb->get_results("SELECT * FROM $wpdb->usermeta WHERE `meta_key`='_mipl_wc_sync_site_user_id'");
            if (!empty($results)) {
                foreach ($results as $ref_key => $ref_value) {
                    $ref_user_id = $ref_value->meta_value;
                    try {
                        $user_exits = $this->fetch_client('subsite')->get('customers/' . $ref_user_id);
                    } catch (\Throwable $e) {

                        $error_message = mipl_wc_sync_get_error_message($e);
                        if ($error_message == "Error: Invalid resource ID. [woocommerce_rest_invalid_id]") {
                            $result = $this->delete_customer($ref_user_id);
                            $i++;
                        }
                        $this->error['subsite'] = $error_message;
                    }
                }
            }
        }

        update_option('_mipl_wc_sync_last_updated_customer_time', sanitize_text_field(current_time("timestamp")));

        if ($i == 0) {
            echo wp_json_encode(array('status' => 'error', 'error_message' => __('There are no missing customers availables!',"mipl-wc-multisite-sync")));
            die();
        } else {
            echo wp_json_encode(array('status' => 'success', 'success_message' => __('The missing customers have been successfully synchronized!',"mipl-wc-multisite-sync")));
            die();
        }
    }

    // Enable email customer new account setting
    function enable_email_customer_new_account_setting(){

        $email_setting = get_option('woocommerce_customer_new_account_settings');

        if(!empty($email_setting) && isset($email_setting['enabled']) && $email_setting['enabled'] =='no'){
            $email_setting['enabled'] = 'yes' ;
            update_option('woocommerce_customer_new_account_settings',$email_setting);
        }

    }

    // Disable email customer new account setting
    function disable_email_customer_new_account_setting(){

        $email_setting = get_option('woocommerce_customer_new_account_settings');

        if(!empty($email_setting) && isset($email_setting['enabled']) && $email_setting['enabled'] =='yes'){
            $email_setting['enabled'] = 'no' ;
            update_option('woocommerce_customer_new_account_settings',$email_setting);
        }

    }



    // Sync all customers
    function sync_all_customers($sync_option){
        
        $sync_status_key = '_mipl_wc_sync_manual_sync_current_status';
        $sync_data_key   = '_mipl_wc_sync_manual_sync_data';

        $sync_data_json = get_option($sync_data_key, '');
        $json_info      = !empty($sync_data_json) ? json_decode($sync_data_json, true) : [];
        $sync_status    = get_option($sync_status_key, '');

        if (!empty($json_info['sync']) && $json_info['sync'] != $sync_option) {
            echo wp_json_encode(['message' => __("Sync process is executing please wait start for new sync process!", "mipl-wc-multisite-sync")]);
            die();
        }

        $page = 1;
        $customers = [];
        $all_customers = [];

        do {
            try {
                $customers = $this->fetch_client("subsite")->get('customers', [
                    'status'   => 'publish',
                    'page'     => $page,
                    'per_page' => 100
                ]);
            } catch (\Throwable $e) {
                $this->error["subsite"] = mipl_wc_sync_get_error_message($e);
            }

            $all_customers = array_merge($all_customers, $customers);
            $page++;
        } while (count($customers) > 0);

        $total_customers = count($all_customers);

        $current_page      = 1;
        $total_synced_id   = 0;
        $total_inserted_id = [];

        if (!empty($json_info)) {
            $current_page      = !empty($json_info['page']) ? $json_info['page'] : 1;
            $total_synced_id   = !empty($json_info['total_synced']) ? $json_info['total_synced'] : 0;
            $total_inserted_id = !empty($json_info['total_inserted_id']) ? $json_info['total_inserted_id'] : [];
        } else {
            $status = empty($total_customers) ? 'Failed' : 'inprogress';

            $json_array = [
                'page'              => 0,
                'total'             => $total_customers,
                'last_inserted_id'  => 0,
                'total_synced'      => 0,
                'status'            => $status,
                'total_inserted_id' => [],
                'site_id'           => "Subsite",
                'sync'              => 'customers'
            ];

            update_option($sync_data_key, wp_json_encode($json_array));
            update_option($sync_status_key, $status);

            if (empty($total_customers)) {
                echo wp_json_encode(['message' => __("Records not found!", "mipl-wc-multisite-sync")]);
                die();
            }
        }

        $page_number = (!empty($current_page)) ? $current_page : 1;
        $sync_status_array = ['paused', 'aborted'];

        if (in_array($sync_status, $sync_status_array)) {
            $json_info['status'] = $sync_status;
            update_option($sync_data_key, wp_json_encode($json_info));
            echo wp_json_encode(['status' => $sync_status]);
            die();
        }

        try {
            $get_customers = $this->fetch_client("subsite")->get('customers', [
                'status'   => 'publish',
                'page'     => $page_number,
                'per_page' => 2
            ]);
        } catch (\Throwable $e) {
            $this->error["subsite"] = mipl_wc_sync_get_error_message($e);
        }

        if (!empty($get_customers)) {
            foreach ($get_customers as $customer_value) {

                $sync_status = get_option($sync_status_key, '');
                if (in_array($sync_status, $sync_status_array)) {
                    $json_info['status'] = $sync_status;
                    update_option($sync_data_key, wp_json_encode($json_info));
                    echo wp_json_encode(['status' => $sync_status]);
                    die();
                }

                $customer_info = json_decode(wp_json_encode($customer_value), true);
                $cust_id       = $customer_info['id'];

                if (in_array($cust_id, $total_inserted_id)) {
                    continue;
                }

                $result = $this->customer_sync($customer_info,false);

                $total_synced_id++;
                $total_inserted_id[] = $cust_id;

                $status = ($total_customers == $total_synced_id) ? 'completed' : 'inprogress';

                $json_array = [
                    'page'              => $page_number,
                    'total'             => $total_customers,
                    'last_inserted_id'  => $cust_id,
                    'total_synced'      => $total_synced_id,
                    'status'            => $status,
                    'total_inserted_id' => $total_inserted_id,
                    'site_id'           => 'Subsite',
                    'sync'              => 'customers'
                ];

                update_option($sync_data_key, wp_json_encode($json_array));
                update_option($sync_status_key, $status);
            }
        }

        $json_data    = get_option($sync_data_key, '');
        $final_data   = !empty($json_data) ? json_decode($json_data, true) : [];
        $sync_status  = get_option($sync_status_key, '');

        if ($sync_status == 'inprogress') {
            $final_data['page'] = $final_data['page'] + 1;
            update_option($sync_data_key, wp_json_encode($final_data));
        }

        echo wp_json_encode(['status' => $sync_status]);

        if (in_array($sync_status, ['completed', 'aborted'])) {
            delete_option($sync_data_key);
            delete_option($sync_status_key);
        }

        die();
    }

}