<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

$saved_settings = get_option('_mipl_wc_sync_settings');
if(!empty($saved_settings)){
    $saved_settings = json_decode($saved_settings, true);
}
if(empty($saved_settings)){ $saved_settings = array(); }


?>
<div class="wrap mipl_wc_sync_main_wrap">
    
    <h1 class="wp-heading-inline"><?php esc_html_e("Synchronization Settings","mipl-wc-multisite-sync");?></h1>
    <hr class="wp-header-end">
    <form name="post" action="" method="post" id="mipl_wc_sync_post">
    <div id="poststuff">
    <div id="post-body" class="metabox-holder columns-2">
        
    <div id="postbox-container-1" class="postbox-container">

    <div id="submitdiv" class="postbox ">
                <div class="inside">

                    <div class="mipl_wc_sync_configuration_box">
                        
                        <p><strong>Compatibility</strong></p>

                        <ul>

                            <li>
                                <?php
                                $permalink_class = "dashicons-dismiss mipl_config_unverfied";
                                $permalink_structure = get_option('permalink_structure');
                                if(!empty($permalink_structure)){
                                    $permalink_class = "dashicons-yes-alt mipl_config_verfied";
                                }
                                ?>

                                <div>
                                    <span class="dashicons <?php echo esc_attr($permalink_class); ?>"></span>
                                    <span>WordPress permalink should not "Plain"</span> 
                                    <a class="mipl_wc_sync_compatibility_info" href="#">Info</a>
                                <div>

                                <div class="mipl_wc_sync_display_info_wrap">
                                    The WooCommerce REST API is not working with plain permalinks. <a href="<?php echo esc_url(admin_url( '/options-permalink.php' ));?>" target="_blank">Change permalink</a>
                                </div>
                                
                            </li>                        

                            <li>
                                <?php
                                $ssl_class = "dashicons-dismiss mipl_config_unverfied";

                                if ( is_ssl() ) {
                                    $ssl_class = "dashicons-yes-alt mipl_config_verfied";
                                }

                                $ssl_response = mipl_wc_sync_check_verify_ssl_url(home_url('/?is_unsafe_url=1'));
                                if( !$ssl_response ){
                                    $ssl_class = "dashicons-dismiss mipl_config_warning";
                                }
                                ?>

                                <div class="mipl_wc_sync_compatibility_heading">
                                    <span class="dashicons <?php echo esc_attr($ssl_class); ?>"></span> 
                                    <span>SSL Installed</span> 
                                    <a class="mipl_wc_sync_compatibility_info" href="#">Info</a>
                                </div>
                                <div class="mipl_wc_sync_display_info_wrap">
                                    <p>
                                    To access data via an API, <strong>SSL is required</strong>.<br>
                                    For testing, you can use self-signed SSL certificates.
                                    </p>

                                    <p>
                                    <strong>To Enable Unsafe SSL (Testing Only)</strong><br>
                                    you have two options:
                                    </p>

                                    <p>
                                    <strong>1: Add Code to functions.php</strong><br>
                                    <code style="white-space: pre; display: block; font-size:12px; overflow-x:scroll;">
add_filter('http_request_args', 'wp_allow_unsafe_ssl_for_testing', 0, 1);
function wp_allow_unsafe_ssl_for_testing($args) { 
    $args['sslverify'] = false; 
    $args['reject_unsafe_urls'] = false; 
    return $args; 
}
                                    </code>
                                    </p>

                                    <p>
                                    <strong>2: Use a Plugin</strong><br>
                                    Install and activate the "<a href="https://store.mulika.in/downloads/mipl-wp-allow-unsafe-ssl.zip" target="_blank" download="">WP Allow Unsafe SSL</a>" plugin on both sites.
                                    </p>

                                    <p>
                                    <strong>Note:</strong> Using unsafe SSL configurations is <strong>not recommended</strong> for production environments. Always ensure proper SSL certificates are used in live systems.
                                    </p>
                                </div>                                

                            </li>

                            <li>
                                <?php
                                $last_visited_cron = get_option( '_mipl_wc_sync_last_visited_corn_time', 0 );
                                $last_visited_cron_time = $last_visited_cron ? date_i18n( 'Y-m-d H:i:s', $last_visited_cron ) : '-';
                                $cron_class = "dashicons-dismiss mipl_config_unverfied";
                                if ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON === true ) {
                                    $cron_class = "dashicons-dismiss mipl_config_warning";
                                }
                                if ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON === true ) {
                                    $cron_class = "dashicons-yes-alt mipl_config_verfied";
                                }
                                ?>
                                <div class="mipl_wc_sync_compatibility_heading">
                                    <span class="dashicons <?php echo esc_attr($cron_class); ?>"></span> 
                                    <span>WP Cron setup (<?php echo esc_html( $last_visited_cron_time ); ?>)</span> 
                                    <a class="mipl_wc_sync_compatibility_info" href="#">Info</a>
                                </div>

                                <div class="mipl_wc_sync_display_info_wrap">
                                    <p><strong>Disable WP-Cron</strong>: Add the following line to your `wp-config.php` file to disable the default WordPress cron:  
                                    </p>
                                    <code style="white-space: pre; display: block; font-size:12px; overflow-x:scroll;">
define('DISABLE_WP_CRON', true);

</code>
                                    
                                    <p><strong>Set Up Server Cron Job</strong>: Configure a server-level cron job or task scheduler to run the following command periodically:</p>
                                    
                                    <code style="white-space: pre; display: block; font-size:12px; overflow-x:scroll;">
*/15 * * * * wget -q -O - <?php echo esc_url(home_url('/'));?>wp-cron.php?doing_wp_cron >/dev/null 2>&1

</code>
                                </div>
                             
                            </li>

                            <li>
                                <?php
                                $site_rest_class = "dashicons-dismiss mipl_config_unverfied";
                                $site_rest_prefix = get_option('_mipl_wc_sync_subsite_api_prefix');
                                if (!empty($site_rest_prefix)) {
                                    $site_rest_class = "dashicons-yes-alt mipl_config_verfied";
                                }
                                ?>
                                <div>
                                    <span class="dashicons <?php echo esc_attr($site_rest_class); ?>"></span>
                                    <span>Site REST API enabled</span> 
                                    <a class="mipl_wc_sync_compatibility_info" href="#">Info</a>
                                </div>
                                <div class="mipl_wc_sync_display_info_wrap">
                                    <p>If the site's REST API is disabled, synchronization between the sites will not be possible.</p> 
                                </div>
                            </li>

                            <li>
                                <?php
                                $max_excution_class = "dashicons-dismiss mipl_config_warning";
                                $maxExecutionTime = ini_get('max_execution_time'); 
                                if (!empty($maxExecutionTime) && (int)$maxExecutionTime >=300) {
                                    $max_excution_class = "dashicons-yes-alt mipl_config_verfied";
                                }
                                ?>
                                <div>
                                    <span class="dashicons <?php echo esc_attr($max_excution_class); ?>"></span>
                                    <span>PHP Execution time (<?php echo esc_html($maxExecutionTime);?>s)</span> 
                                    <a class="mipl_wc_sync_compatibility_info" href="#">Info</a>
                                </div>
                                <div class="mipl_wc_sync_display_info_wrap">
                                    <p><strong>Increase `max_execution_time` to 300s</strong></p>
                                    <p>To configure `max_execution_time` in WordPress, you can use one of three methods: </p>
                                    <ul>
                                        <li>1. <strong>`wp-config.php`</strong>: Add `ini_set('max_execution_time', 300);` to dynamically set the execution time for WordPress. </li>
                                        <li>2. <strong>`php.ini`</strong>: Edit the `php.ini` file and set `max_execution_time = 300` for global changes. </li>
                                        <li>3. <strong>`.htaccess`</strong>: Add `php_value max_execution_time 300` if you can't access `php.ini`. </li>
                                    </ul>
                                </div>
                            </li>

                            <li>
                                <?php
                                $memory_class = "dashicons-dismiss mipl_config_warning";
                                $memoryLimit = ini_get('memory_limit'); 
                                if (!empty($memoryLimit) && (int)$memoryLimit >=256) {
                                    $memory_class = "dashicons-yes-alt mipl_config_verfied";
                                }
                                ?>
                                <div>
                                    <span class="dashicons <?php echo esc_attr($memory_class); ?>"></span>
                                    <span>PHP memory limit (<?php echo esc_html($memoryLimit);?>)</span> 
                                    <a class="mipl_wc_sync_compatibility_info" href="#">Info</a>
                                </div>
                                <div class="mipl_wc_sync_display_info_wrap">
                                    <p><strong>Increase `memory_limit` to 256M</strong></p>
                                    <p>To configure `memory_limit` in WordPress:</p>
                                    <ul>
                                        <li>1. <strong>`wp-config.php`</strong>: Add `define('WP_MEMORY_LIMIT', '256M');` to set the desired limit.</li>
                                        <li>2. <strong>`php.ini`</strong>: Edit the file and set `memory_limit = 256M`, then restart your web server.</li>
                                        <li>3. <strong>`htaccess`</strong>: Add `php_value memory_limit 256M` at the top of the file if `php.ini` is inaccessible.</li>
                                    </ul>
                                    <p>These changes allocate more memory for WordPress to prevent resource-related issues.</p>
                                </div>
                                
                            </li>

                            <li>
                                <?php
                                $http_request_class = "dashicons-dismiss mipl_config_warning";
                                $request_timeout_setting = "";
                                if(isset($saved_settings['request_connection_timeout'])){
                                    $request_timeout_setting = $saved_settings['request_connection_timeout'];
                                    if (!empty($request_timeout_setting) && (int)$request_timeout_setting >=120) {
                                        $http_request_class = "dashicons-yes-alt mipl_config_verfied";
                                    }
                                }
                                ?>
                                <div>
                                    <span class="dashicons <?php echo esc_attr($http_request_class); ?>"></span>
                                    <span>HTTP request time (120s)</span> 
                                    <a class="mipl_wc_sync_compatibility_info" href="#">Info</a>
                                </div>

                                <div class="mipl_wc_sync_display_info_wrap">
                                
                                <p>
                                    We are using the WooCommerce REST API, which sends HTTP requests to sync data.
                                </p>
                                <p>
                                    The processing time may vary based on your server configuration and speed.
                                </p>    
                                <p>
                                    To ensure smooth operation, please increase the HTTP request timeout. 
                                </p>
                                <p>
                                <a href="<?php echo esc_url(admin_url('admin.php?page=mipl-wc-sync-settings'));?>" target="_blank">Click here</a> to access the settings, select the "Misc" section, and adjust the request timeout.
                                </p>
                                </div>
                                

                            </li>

                            <li>
                                <?php
                                $curl_class = "dashicons-dismiss mipl_config_unverfied";

                                if (function_exists('curl_init')) {
                                    $curl_class = "dashicons-yes-alt mipl_config_verfied";
                                }
                                ?>
                                <div>
                                    <span class="dashicons <?php echo esc_attr($curl_class); ?>"></span>
                                    <span>cURL installed</span> 
                                    <a class="mipl_wc_sync_compatibility_info" href="#">Info</a>
                                </div>
                                <div class="mipl_wc_sync_display_info_wrap">
                                    <p>cURL is required for sync functionality.</p>
                                    <p>Please discuss the host support for installing the cURL library.</p>
                                </div>
                            </li>
                            
                        </ul>

                    </div>

                </div>
            </div>    

        <div id="side-sortables" class="meta-box-sortables ui-sortable post_save_box">
        <div id="submitdiv" class="postbox ">
            <div class="postbox-header">
                <h2 class="hndle ui-sortable-handle"><?php esc_html_e("Publish","mipl-wc-multisite-sync");?></h2>
            </div>
            <div class="inside">
            <div class="submitbox" id="submitpost">
            <div id="minor-publishing"></div>
            <div id="major-publishing-actions">
            <div id="publishing-action">
                <?php
                    wp_nonce_field('mipl_wc_sync_save_setting');
                ?>
                <button type="submit" class="mipl_wc_sync_button"><?php esc_html_e("Save Changes","mipl-wc-multisite-sync");?></button> 
            </div>
            <div class="clear"></div>
        </div>
        </div>
        </div>
        </div>
        </div>

        <div id="side-sortables" class="meta-box-sortables ui-sortable">
            <div id="submitdiv" class="postbox ">
                <div class="inside">
                    <div class="mipl_wc_sync_help_box">
                        <p><strong>Do you need help?</strong></p>
                        <ol style="margin-left:1em;">
                            <?php
                            echo wp_kses_post(mipl_wc_sync_help_box());
                            ?>
                        </ol>
                    </div>

                </div>
            </div>

        </div>

    </div>

    <div id="postbox-container-2" class="postbox-container">
    <div id="mipl_wc_sync_setting_wrap" class="mipl_wc_sync_wrapper postbox">
    <div class="postbox-header">
        <h2 class="hndle ui-sortable-handle"><?php esc_html_e("Settings","mipl-wc-multisite-sync");?></h2>
    </div>
    <div class="inside tabs_wrapper mipl_wc_sync_tab_wrapper">
    <div class="mipl_wc_sync_synchronization_setting_style">
    <div id="mipl_wc_sync_settings-tabs">
        <?php
        $admin_tabs = array(
            "mipl_wc_sync_multisite-apikey" => "Sites",
            "mipl_wc_sync_synchronization-setting" => "Synchronization",
            "mipl_wc_sync-manually" => "Manually Sync",
            "mipl_wc_sync-misc" => "Misc",
            "mipl_wc_sync-log" => "Log",
        );
        $admin_tabs = apply_filters('products_settings_tabs', $admin_tabs);?>

        <ul class="label mipl_wc_sync_ul">
            <?php
            foreach($admin_tabs as $key=>$tab){
                ?>
                <li class="mipl_wc_sync_tab_wrap"><a href = "#<?php echo esc_html($key);?>" data-product_tab_id = "#<?php echo esc_html($key);?>" class = "btn mipl_wc_sync_product_setting_tab"><?php echo esc_html($tab);?></a></li>
                <?php
            }?>
        </ul>

        <!-- == API Key Tab == -->
        
        <?php
                        
        $site_consumer_key ="";
        $saved_site_consumer_key = "";
        if(isset($saved_settings['subsite_key']) && !empty($saved_settings['subsite_key']) ){
            $saved_site_consumer_key =  base64_decode($saved_settings['subsite_key']);
            $site_consumer_key = $saved_settings['subsite_key'];
        }

        $site_consumer_secret ="";
        $saved_site_consumer_secret = "";
        if(isset($saved_settings['subsite_secret']) && !empty($saved_settings['subsite_secret'])){
            $saved_site_consumer_secret =  base64_decode($saved_settings['subsite_secret']);
            $site_consumer_secret = $saved_settings['subsite_secret'];
        }
        
        $subsite_valid_consumer_key = mipl_wc_sync_json_validator($site_consumer_key);
        $subsite_valid_secret_key = mipl_wc_sync_json_validator($site_consumer_secret);  

        ?>
        
        <div id="mipl_wc_sync_multisite-apikey" class="mipl_wc_sync_common" style="">
            
            <?php 
       
            if( $subsite_valid_consumer_key==false || $subsite_valid_secret_key==false || empty($saved_settings['subsite_url'] )){
                ?>
                <div class="mipl_wc_sync_manually_api">
                    <a title="<?php echo esc_html_e("Manual setup allows you to enter the API key manually and enables the use of an HTTP/non-SSL URL for testing purposes.","mipl-wc-multisite-sync"); ?>" href="#"><?php esc_html_e("Setup Manually API Key","mipl-wc-multisite-sync");?></a>
                </div>
            
                <div class="mipl_wc_sync_automatic_api" style="display: none;">
                    <a href="#" title="<?php echo esc_html_e("Automatic setup will securely generate and save the WooCommerce API keys.","mipl-wc-multisite-sync"); ?>"><?php esc_html_e("Setup Automatic API Key","mipl-wc-multisite-sync");?></a>
                </div>
               <?php 
            }
            
            if($subsite_valid_consumer_key==true && $subsite_valid_secret_key==true && isset($saved_settings['subsite_url']) && (!empty($saved_settings['subsite_url']))){
                ?>
                <input type="hidden" name="mipl_wc_sync_save_setting_url_flag" value="<?php echo esc_html_e('1',"mipl-wc-multisite-sync");?>">
                <?php
            }
            ?>
            
            <input type="hidden" name="mipl_wc_sync_hidden_api_field" value="<?php echo esc_html_e('Automatic',"mipl-wc-multisite-sync");?>">
            
            <div class="mipl_wc_sync_manually_api_wrapper" style="display: none;">
          
                <div class="mipl_wc_sync_field_wrap">
                    <label for="mipl_wc_sync_current_url"><strong><?php esc_html_e("Main/Current Site URL","mipl-wc-multisite-sync");?></strong></label>
                    <input type="text" id="mipl_wc_sync_current_url" value="<?php echo esc_url(home_url('/'));?>" placeholder="Main/Current URL" disabled="">
                </div>

                <hr style="margin: 15px 0;">
  
                <div class="mipl_wc_sync_manual_site_fields">
                    
                    <div class="mipl_wc_sync_field_wrap mipl_wc_sync_required">
                        <label for="mipl_wc_sync_manual_subsite_url"><strong><?php esc_html_e("Sub Site URL","mipl-wc-multisite-sync")?></strong></label>
                        <?php
                        
                        $subsite_url ='';
                        if(isset($saved_settings['subsite_url'])){
                            $subsite_url = $saved_settings['subsite_url'];
                        }
                    
                        $subsite_url_name = 'mipl_wc_sync_settings[subsite_url]';
                        $readonly = '';
                        
                        if(!empty($subsite_url) && $subsite_valid_consumer_key == true && $subsite_valid_secret_key == true){
                            $readonly = 'readonly="readonly"';
                        }
                        ?>
                        <p><?php esc_html_e("For ex: https://example.com/","mipl-wc-multisite-sync");?></p>
                        <input name="<?php echo esc_html($subsite_url_name);?>" id="mipl_wc_sync_manual_subsite_url" type="text"  value="<?php echo esc_url($subsite_url);?>" placeholder="Sub Site URL" <?php echo esc_attr($readonly);?>/>
                    </div>
                    
                    <div class="mipl_wc_sync_field_wrap mipl_wc_sync_required mipl_wc_sync_manual_client_keys">

                        <label for="mipl_wc_sync_manual_con_key"><strong><?php esc_html_e("Subsite Consumer Key","mipl-wc-multisite-sync");?></strong></label>
                        <?php 
                        $subsite_consumer_name = 'mipl_wc_sync_settings[subsite_key]';
                        $subsite_consumer_val = '';
                        $readonly = '';
                        if( !empty($saved_site_consumer_key)  && $subsite_valid_consumer_key == true){
                            $subsite_consumer_val = substr($saved_site_consumer_key,0,4).'********************'.substr($saved_site_consumer_key,-4,4);
                            $readonly = 'readonly="readonly"';

                        } ?>
                        <input name="<?php echo esc_html($subsite_consumer_name);?>" id="mipl_wc_sync_manual_con_key" type="text"  value="<?php echo esc_html($subsite_consumer_val);?>" placeholder="Subsite consumer key" <?php echo esc_attr($readonly);?> />
                    </div>

                    <div class="mipl_wc_sync_field_wrap mipl_wc_sync_required">
                        <label for="mipl_wc_sync_manual_secret"><strong><?php esc_html_e("Subsite Consumer Secret","mipl-wc-multisite-sync");?></strong></label>
                        <?php 
                        
                        $subsite_secret_name = 'mipl_wc_sync_settings[subsite_secret]';
                        $subsite_secret_val = '';
                        $readonly = '';
                        if( !empty($saved_site_consumer_secret) && $subsite_valid_secret_key == true){
                            $subsite_secret_val = substr($saved_site_consumer_secret,0,4).'********************'.substr($saved_site_consumer_secret,-4,4);
                            $readonly = 'readonly="readonly"';

                        } ?>
                        <input name="<?php echo esc_html($subsite_secret_name);?>" id="mipl_wc_sync_manual_secret" type="text"  value="<?php echo esc_html($subsite_secret_val);?>" placeholder="Subsite consumer secret" <?php echo esc_attr($readonly);?> />
                    </div>
                    
                    <?php
                    $display = "display:none;";
                    if(!empty($subsite_url) && $subsite_valid_consumer_key == true && $subsite_valid_secret_key == true){
                        $display = "display:block;";
                    }
                    ?>
                    <div class="mipl_wc_sync_field_wrap  mipl_wc_sync_hide_button" style="<?php echo esc_attr($display); ?>">
                        <button type="button" class="button button-primary mipl_wc_sync_subsite_reset_button"><?php esc_html_e("Disconnect","mipl-wc-multisite-sync");?></button>
                    </div>

                </div>

                <hr style="margin: 15px 0;">

                <a href="https://store.mulika.in/product/mipl-wc-multisite-sync-pro/" class="button" target="_blank" title="Install 'MIPL WC Multisite Sync Pro' Plugin"><?php esc_html_e("Add More Site","mipl-wc-multisite-sync");?></a>

                <br>
    
            </div>
       
            <!--// Automatic--> 
        
            <div class="mipl_wc_sync_field_wrapper">
   
                <div class="mipl_wc_sync_field_wrap">
                    <label for="mipl_wc_sync_current_url"><strong><?php esc_html_e("Main/Current Site URL","mipl-wc-multisite-sync");?></strong></label>
                    <input type="text" id="mipl_wc_sync_current_url" value="<?php echo esc_url(home_url('/'));?>" placeholder="Main/Current URL" disabled="">
                </div>

                <hr style="margin: 15px 0;">

                <div class="mipl_wc_sync_automatic_site_api_fields">
                    
                    <div class="mipl_wc_sync_field_wrap mipl_wc_sync_required">
                        <label for="mipl_wc_sync_subsite_url"><strong><?php esc_html_e("Sub Site URL","mipl-wc-multisite-sync")?></strong></label>
                        <?php
                        $subsite_url ='';
                        $readonly = '';
                        $subsite_url_name = 'mipl_wc_sync_settings[subsite_url]';
                        if(isset($saved_settings['subsite_url']) && !empty($saved_settings['subsite_url'])){
                            $subsite_url = $saved_settings['subsite_url'];
                        }
                        
                        if(!empty($subsite_url) && $subsite_valid_consumer_key == true && $subsite_valid_secret_key == true){
                            $readonly = 'readonly="readonly"';
                        }
                        ?>
                        <input name="<?php echo esc_html($subsite_url_name);?>" id="mipl_wc_sync_subsite_url" type="text"  value="<?php echo esc_url($subsite_url);?>" placeholder="Sub Site URL" <?php echo esc_attr($readonly);?>/>
                    </div>
                    
                    <?php
                    $display = "display:block;";
                    $class_name = "mipl_wc_sync_subsite_api_key";
                    if($subsite_valid_consumer_key == true && $subsite_valid_secret_key == true ){
                        $display = "display:none;";
                    } 
                    
                    $title_message ="";
                    if(!is_ssl()){
                        $class_name = "";
                        $title_message = "To activate the 'Connect' button, you need to enable SSL on your subsite.";
                    }
                    ?>
                    
                    <div class="mipl_wc_sync_field_wrap mipl_wc_sync_get_subsite_api <?php echo esc_attr($class_name); ?>" style="<?php echo esc_attr($display);?>">
                        <button type="button" class="button-primary mipl_wc_sync_site_api" title="<?php echo esc_html($title_message); ?>"><?php esc_html_e("Connect","mipl-wc-multisite-sync");?></button>   
                    </div>
                    
                    <?php
                    if($subsite_valid_consumer_key == true && $subsite_valid_secret_key == true ){
                        ?>
                        <div class="mipl_wc_sync_field_wrap mipl_wc_sync_required mipl_wc_sync_client_keys">
                            <label for="mipl_wc_sync_con_key"><strong><?php esc_html_e("Subsite Consumer Key","mipl-wc-multisite-sync");?></strong></label>
                            <?php 
                
                            $subsite_consumer_name = 'mipl_wc_sync_settings[subsite_key]';
                            $subsite_consumer_val = '';
                            $readonly = '';
                            if( !empty($saved_site_consumer_key)  && $subsite_valid_consumer_key == true){
                                $subsite_consumer_val = substr($saved_site_consumer_key,0,4).'********************'.substr($saved_site_consumer_key,-4,4);
                                $readonly = 'readonly="readonly"';

                            } ?>
                            <input name="<?php echo esc_html($subsite_consumer_name);?>" id="mipl_wc_sync_con_key" type="text"  value="<?php echo esc_html($subsite_consumer_val);?>" placeholder="Subsite consumer key" <?php echo esc_attr($readonly);?> />
                        </div>

                        <div class="mipl_wc_sync_field_wrap mipl_wc_sync_required mipl_wc_sync_client_keys">
                            <label for="mipl_wc_sync_secret"><strong><?php esc_html_e("Subsite Consumer Secret","mipl-wc-multisite-sync");?></strong></label>
                            <?php 
                            
                            $subsite_secret_name = 'mipl_wc_sync_settings[subsite_secret]';
                            $subsite_secret_val = '';
                            $readonly = '';
                            if( !empty($saved_site_consumer_secret) && $subsite_valid_secret_key == true){
                                $subsite_secret_val = substr($saved_site_consumer_secret,0,4).'********************'.substr($saved_site_consumer_secret,-4,4);
                                $readonly = 'readonly="readonly"';

                            } ?>
                            <input name="<?php echo esc_html($subsite_secret_name);?>" id="mipl_wc_sync_secret" type="text"  value="<?php echo esc_html($subsite_secret_val);?>" placeholder="Subsite consumer secret" <?php echo esc_attr($readonly);?> />
                        </div>
                        <?php
                    }
                    
                    $display = "display:none;";
                    if(!empty($subsite_url) && $subsite_valid_consumer_key == true && $subsite_valid_secret_key == true){
                        $display = "display:block;";
                    }
                    ?>
                    <div class="mipl_wc_sync_field_wrap  mipl_wc_sync_hide_button" style="<?php echo esc_attr($display); ?>">
                        <button type="button" class="button button-primary mipl_wc_sync_subsite_reset_button"><?php esc_html_e("Disconnect","mipl-wc-multisite-sync");?></button>
                    </div>
                </div>

                <hr style="margin: 15px 0;">

                <a href="https://store.mulika.in/product/mipl-wc-multisite-sync-pro/" class="button" target="_blank" title="Install 'MIPL WC Multisite Sync Pro' Plugin"><?php esc_html_e("Add More Site","mipl-wc-multisite-sync");?></a>

                <br>
                    
            </div>
        </div>
    

        <!-- == Synchronizations Tab == -->
        
        <div id="mipl_wc_sync_synchronization-setting"  class="mipl_wc_sync_common" style="display:none;">
            
            <div class="mipl_wc_sync_items">

                <div class="mipl_wc_sync_field_wrap">

                    <h2><?php esc_html_e("Products","mipl-wc-multisite-sync"); ?></h2>

                    <?php

                    $default_fields = mipl_wc_sync_get_default_settings();
                    $default_fields_info = mipl_wc_sync_get_default_settings_info();
                    
                    $saved_sync_settings = array();
                    if(isset($saved_settings['sync_items'])){
                        $saved_sync_settings = $saved_settings['sync_items'];
                    }

                    $setting_info = "";
                    foreach ($default_fields as $default_key => $default_value) {
                        $setting_heading = "";
                        $setting_info = "";
                        $selected = "";
                        if (isset($default_fields_info[$default_key])) {
                            $setting_heading = $default_fields_info[$default_key]['title'];
                            $setting_info = $default_fields_info[$default_key]['info'];
                        }

                        if(empty($saved_sync_settings) && $default_value == 1){
                            $selected = "checked";
                        }elseif(isset($saved_sync_settings[$default_key]) && $saved_sync_settings[$default_key] ==1){
                            $selected = "checked";
                        }

                        $product_sync_filter = "all";
                        if(!empty($saved_sync_settings) && isset($saved_sync_settings['product_sync_details'])){
                            $product_sync_filter = $saved_sync_settings['product_sync_details'];
                        }

                        if($product_sync_filter == 'all'){
                            $display_include_flag = "display:none";
                            $display_exclude_flag = "display:block";
                            
                        }elseif($product_sync_filter == 'particular'){
                            $display_include_flag = "display:block";
                            $display_exclude_flag = "display:none"; 
                        }

                        $display_category_flag ="display:none";
                        $display_attribute_flag ="display:none";
                        $display_brand_flag ="display:none";

                        if($product_sync_filter == "all" && !isset($saved_sync_settings['product_sync_exclude_details']) ){
                            $display_category_flag ="display:block";
                            $display_attribute_flag ="display:block";
                            $display_brand_flag ="display:block";
                        }

                        //Categories
                        if($product_sync_filter == "particular" && isset($saved_sync_settings['product_sync_include_details']) && in_array('categories',$saved_sync_settings['product_sync_include_details']) ){
                            $display_category_flag ="display:block";
                        }

                    
                        if($product_sync_filter == "all" && isset($saved_sync_settings['product_sync_include_details']) && !in_array('categories',$saved_sync_settings['product_sync_include_details']) ){
                            $display_category_flag ="display:block";
                        }

                        //Attribute
                        if($product_sync_filter == "particular" && isset($saved_sync_settings['product_sync_include_details']) && in_array('attributes',$saved_sync_settings['product_sync_include_details']) ){
                            $display_attribute_flag ="display:block";
                        }

                        if($product_sync_filter == "all" && isset($saved_sync_settings['product_sync_include_details']) && !in_array('attributes',$saved_sync_settings['product_sync_include_details']) ){
                            $display_attribute_flag ="display:block";
                        }

                        //Brands
                        if($product_sync_filter == "particular" && isset($saved_sync_settings['product_sync_include_details']) && in_array('brands',$saved_sync_settings['product_sync_include_details']) ){
                            $$display_brand_flag ="display:block";
                        }

                        if($product_sync_filter == "all" && isset($saved_sync_settings['product_sync_include_details']) && !in_array('brands',$saved_sync_settings['product_sync_include_details']) ){
                            $$display_brand_flag ="display:block";
                        }
                    

                        $sync_things = array(
                            "title"=>"Title",
                            "sku"=>"SKU",
                            'price'=>'Regular/Sale Price',
                            'description'=>'Description',
                            'short_description'=>'Short Description',
                            'images' => 'Image & Gallary',
                            'attributes' => 'Attributes',
                            'categories' => 'Categories',
                            'variations' => 'Variations',
                            'stock' => 'Stock',
                            'upsells' => 'Upsells',
                            'crosssells' => 'Cross-sells',
                            'tags'=>'Tags',
                            'brands'=>'Brands',
                            'shipping_class' => 'Shipping Class'
                        );

                        if(!class_exists("WC_Brands")){
                            unset($sync_things['brands']);
                        }

                        if ($default_key == "product_sync_details") {

                            $product_sync_filter1 = "all";
                            if(!empty($saved_sync_settings) && isset($saved_sync_settings['product_sync_details'])){
                                $product_sync_filter1 = $saved_sync_settings['product_sync_details'];
                            }

                            ?>

                            <!-- <span class="mipl_wc_sync_product_corn_message">
                                We recommend syncing products only from the main site to the sub-site. Syncing from the sub-site to the main site is managed via a scheduler that runs hourly.
                            </span> -->

                            <div class="mipl_wc_sync_all_settings">
                                <h4 class="mipl_wc_sync_select_requried"><?php esc_html_e("Synchronization Details:","mipl-wc-multisite-sync"); ?></h4>

                                <select id="mipl_wc_sync_filter" name="mipl_wc_sync_settings[sync_items][product_sync_details]">
                                    <option value="all" <?php if ($product_sync_filter1 == "all") echo esc_html("selected='selected'"); ?>><?php esc_html_e("All Details","mipl-wc-multisite-sync") ?></option>
                                    <option value="particular" <?php if ($product_sync_filter1 == "particular") echo esc_html("selected='selected'"); ?>><?php esc_html_e("Particular Details","mipl-wc-multisite-sync") ?></option>
                                </select>
                            </div>
                            <?php
                        } elseif ($default_key == "product_sync_include_details") {
                            ?>
                            <div class="mipl_wc_sync_include_details_wrap" style=<?php echo esc_attr($display_include_flag);?>>
                                <h5><?php esc_html_e("Product Sync Include Details:","mipl-wc-multisite-sync"); ?></h5>
                                <select name="mipl_wc_sync_settings[sync_items][product_sync_include_details][]" multiple="multiple" id="mipl_wc_sync_include_details">
                                    <?php
                                    foreach ($sync_things as $key => $value) {

                                        $selected = "";

                                        // if(!isset($saved_sync_settings['product_sync_include_details'])){
                                        //     $selected = "selected";
                                        // }elseif(isset($saved_sync_settings['product_sync_include_details']) && in_array($key, $saved_sync_settings['product_sync_include_details']) ){
                                        //     $selected = "selected";
                                        // }

                                        if(isset($saved_sync_settings['product_sync_include_details']) && in_array($key, $saved_sync_settings['product_sync_include_details']) ){
                                            $selected = "selected";
                                        }
                                
                                        ?>
                                        <option value="<?php echo esc_html($key); ?>" <?php echo esc_html($selected) ?> ><?php echo esc_html(ucwords($value)); ?></option>
                                    <?php }
                                    ?>
                                </select> 

                            </div> 
                            <?php
                        } elseif ($default_key == "product_sync_exclude_details") {

                            ?>
                            <div class ="mipl_wc_sync_exclude_details_wrap" style=<?php echo esc_attr($display_exclude_flag);?>>
                                <h5><?php esc_html_e("Product Sync Exclude Details:","mipl-wc-multisite-sync");
                            ?></h5>
                                <select name="mipl_wc_sync_settings[sync_items][product_sync_exclude_details][]" multiple="multiple" id="mipl_wc_sync_exclude_details">
                                    <?php
                                    foreach ($sync_things as $key => $value) {

                                        $selected = "";

                                        if(isset($saved_sync_settings['product_sync_exclude_details']) && in_array($key, $saved_sync_settings['product_sync_exclude_details']) ){
                                            $selected = "selected";
                                        }

                                        ?>
                                        <option value="<?php echo esc_html($key); ?>" <?php echo esc_html($selected) ?> ><?php echo esc_html(ucwords($value)); ?></option>
                                    <?php }
                                    ?>
                                </select> 

                            </div> 
                            <?php
                        }elseif($default_key == "product_sync_create_categories") {
                            ?>
                            <div class="mipl_wc_sync_all_settings mipl_wc_sync_<?php echo esc_html($default_key);?>" style="<?php echo esc_attr($display_category_flag);?>">

                                <label>
                                    <input type="checkbox" name="mipl_wc_sync_settings[sync_items][<?php echo esc_html($default_key); ?>]" <?php echo esc_html($selected); ?> value="1">
                                    <?php echo wp_kses_post($setting_heading); ?>
                                </label>

                                <span class="mipl_wc_sync_info_settings">
                                    <?php echo esc_html($setting_info); ?> 
                                </span>

                            </div>
                            <?php
                        }elseif($default_key == "product_sync_create_attribute") {
                            ?>
                            <div class="mipl_wc_sync_all_settings mipl_wc_sync_<?php echo esc_html($default_key);?>" style="<?php echo esc_attr($display_attribute_flag);?>">

                                <label>
                                    <input type="checkbox" name="mipl_wc_sync_settings[sync_items][<?php echo esc_html($default_key); ?>]" <?php echo esc_html($selected); ?> value="1">
                                    <?php echo wp_kses_post($setting_heading); ?>
                                </label>

                                <span class="mipl_wc_sync_info_settings">
                                    <?php echo esc_html($setting_info); ?> 
                                </span>

                            </div>
                            <?php
                        }elseif($default_key == "product_sync_create_brands") {
                            ?>
                            <div class="mipl_wc_sync_all_settings mipl_wc_sync_<?php echo esc_html($default_key);?>" style="<?php echo esc_attr($display_attribute_flag);?>">

                                <label>
                                    <input type="checkbox" name="mipl_wc_sync_settings[sync_items][<?php echo esc_html($default_key); ?>]" <?php echo esc_html($selected); ?> value="1">
                                    <?php echo wp_kses_post($setting_heading); ?>
                                </label>

                                <span class="mipl_wc_sync_info_settings">
                                    <?php echo esc_html($setting_info); ?> 
                                </span>

                            </div>
                            <?php
                        }elseif($default_key == "product_sync_exclude_meta_keys") {

                            ?>
                            <div class ="mipl_wc_sync_exclude_meta_keys_wrap">
                                <h5><?php echo esc_html($setting_heading);?></h5>
                                <select name="mipl_wc_sync_settings[sync_items][product_sync_exclude_meta_keys][]" multiple="multiple" id="mipl_wc_sync_exclude_meta_keys">
                                    <?php
                                    foreach ($default_value as $key => $value) {

                                        $selected = "";
                            
                                        if(isset($saved_sync_settings['product_sync_exclude_meta_keys']) && in_array($value, $saved_sync_settings['product_sync_exclude_meta_keys']) ){
                                            $selected = "selected";
                                        }

                                        ?>
                                        <option value="<?php echo esc_html($value); ?>" <?php echo esc_html($selected) ?> ><?php echo esc_html(ucwords($value)); ?></option>
                                    <?php }
                                    ?>
                                </select>
                            </div>
                            <?php
                        }elseif($default_key == "product_sync_filter"){
                            
                            $auto_sync_m2s = $saved_sync_settings['product_sync_auto_main_to_sub'] ?? '';
                            $auto_sync_s2m = $saved_sync_settings['product_sync_sub_to_main'] ?? '';

                            if (!empty($auto_sync_m2s)) {
                                $selected_product = 'product_sync_auto_main_to_sub';
                            } elseif (!empty($auto_sync_s2m)) {
                                $selected_product = 'product_sync_sub_to_main';
                            } else {
                                $selected_product = '';
                            }

                            ?>
                            <div style="padding: 5px 23px; margin-top:-10px; margin-bottom:10px;">
                                <strong style="display:block; margin: 5px; 0">Automatic sync (Using wp-cron/schedular on create/update/import):</strong>
                                <select class="mipl_wc_sync_product_filter_sync" name="mipl_wc_sync_settings[sync_items][product_sync_filter]" style="font-size:12px; min-width:150px;">
                                    <option value="" <?php selected($selected_product, ''); ?>>
                                        <?php esc_html_e('- Select Sync Direction -', 'mipl-wc-multisite-sync'); ?>
                                    </option>
                                    <option value="product_sync_auto_main_to_sub" <?php selected($selected_product, "product_sync_auto_main_to_sub"); ?>>
                                        <?php echo esc_html__('Sync to substore', 'mipl-wc-multisite-sync');?>
                                    </option>
                                    <option value="product_sync_sub_to_main" <?php selected($selected_product, "product_sync_sub_to_main"); ?>>
                                        <?php echo esc_html__('Sync from substore', 'mipl-wc-multisite-sync'); ?>
                                    </option>
                                </select><br>
                                <span class="mipl_wc_sync_pro_product_corn_message" style="margin:0; padding:3px 0;">
                                    <?php 
                                    $mins = 5;
                                    esc_html_e("Automatic syncing is managed by a WP-Cron scheduler that runs every {$mins} minutes, and products are automatically synced whenever they are created, updated, or imported.",'mipl-wc-multisite-sync');
                                    ?>
                                </span>
                            </div>
                            <?php

                        }else {

                            if ($default_key == "product_sync_create_categories") {
                            continue;
                            }

                            if($default_key == "product_sync_create_attribute"){
                                continue;
                            }

                            if ($default_key == "product_sync_create_brands") {
                                continue;
                            }

                            if ($default_key == "product_sync_filter") {
                                continue;
                            }
                            
                            if ($default_key == "product_categories_main_to_sub") {
                                ?>
                                <hr>
                                <h2><?php esc_html_e("Products > Categories","mipl-wc-multisite-sync") ?> <span class='mipl_wc_sync_heading'>(<?php esc_html_e("Sync to Subsite","mipl-wc-multisite-sync") ?>)</span></h2>
                                <?php
                            }

                            if ($default_key == "product_brands_main_to_sub") {
                                ?>
                                <hr>
                                <h2><?php esc_html_e("Products > Brands","mipl-wc-multisite-sync") ?> <span class='mipl_wc_sync_heading'>(<?php esc_html_e("Sync to Subsite","mipl-wc-multisite-sync") ?>)</span></h2>
                                <?php
                            }
                            
                            if ($default_key == "product_attributes_main_to_sub") {
                                ?>
                                <hr>
                                <h2><?php esc_html_e("Products > Attributes","mipl-wc-multisite-sync") ?> <span class='mipl_wc_sync_heading'>(<?php esc_html_e("Sync to Subsite","mipl-wc-multisite-sync") ?>)</span></h2>
                                <?php
                            }
                            
                            if ($default_key == "product_reviews_main_to_sub") {
                                ?>
                                <hr>
                            <h2><?php esc_html_e("Product Reviews","mipl-wc-multisite-sync") ?></h2>
                                <?php
                            }

                            if ($default_key == "order_subsite_to_mainsite") {
                                ?>
                                <hr>
                                <h2><?php esc_html_e("Orders","mipl-wc-multisite-sync") ?> <span class='mipl_wc_sync_heading'>(<?php esc_html_e("Sync from Subsite","mipl-wc-multisite-sync") ?>)</span></h2>
                                <?php
                            }
                            
                            if ($default_key == "coupon_main_to_subsite") {
                                ?>
                                <hr>
                                <h2><?php esc_html_e("Coupons","mipl-wc-multisite-sync") ?> <span class='mipl_wc_sync_heading'>(<?php esc_html_e("Sync to Subsite","mipl-wc-multisite-sync") ?>)</span></h2>
                                <?php
                            }
                        
                            if ($default_key == "customer_subsite_to_main") {
                                ?>
                                <hr>
                                <h2><?php esc_html_e("Customers","mipl-wc-multisite-sync") ?> <span class='mipl_wc_sync_heading'>(<?php esc_html_e("Sync from Subsite","mipl-wc-multisite-sync") ?>)</span></h2>
                                <?php
                            }

                            if ($default_key == "order_product_stock_sync_during_order") {
                                ?>
                                <hr>
                                <h2><?php esc_html_e("Product Stock Sync/Inventory Sync","mipl-wc-multisite-sync") ?></h2>
                                <?php
                            }

                            ?>
                            <div class="mipl_wc_sync_all_settings mipl_wc_sync_<?php echo esc_html($default_key);?>">

                                <label>
                                    <input type="checkbox" name="mipl_wc_sync_settings[sync_items][<?php echo esc_html($default_key); ?>]" <?php echo esc_html($selected); ?> value="1">
                                    <?php echo wp_kses_post($setting_heading); ?>
                                </label>

                                <span class="mipl_wc_sync_info_settings">
                                    <?php echo wp_kses_post($setting_info); ?> 
                                </span>
                            </div>
                            <?php
                        }
                    }
                    ?>
                </div>

            </div>
            <!-- Old code -->
          
        </div>

        
        <!-- == Manually Sync == -->
        <div id="mipl_wc_sync-manually" class="mipl_wc_sync_common" style="display:none;">
            <div class="mipl_wc_sync_manually">
                <span class="mipl_wc_sync_options"><?php esc_html_e("Sync", "mipl-wc-multisite-sync"); ?></span>

                <?php
                // Option keys (used throughout the plugin)
                $option_key_data   = '_mipl_wc_sync_manual_sync_data';
                $option_key_status = '_mipl_wc_sync_manual_sync_current_status';

                // Default display values
                $progressbar_display = "display:none;";
                $start_button        = "display:none;";
                $sync_button         = "display:inline-block;";
                $width               = "width:0%";
                $progress_width      = "";
                $total_synced_count  = 0;
                $sync_option         = "";
                $value               = 0;

                // Fetch sync data from database
                $raw_data = get_option($option_key_data, '{}');
                $sync_data = json_decode($raw_data, true);

                $current_status = get_option($option_key_status, '');

                if (!empty($sync_data) && is_array($sync_data)) {
                    $total        = $sync_data['total'] ?? 0;
                    $total_synced = $sync_data['total_synced'] ?? 0;
                    $sync_option  = $sync_data['sync'] ?? '';

                    if (!empty($total) && !empty($total_synced)) {
                        $total_synced_count = $total_synced . '/' . $total;
                        $value = ($total_synced / $total) * 100;
                        $width = "width:$value%";
                        $progress_width = round($value) . '%';
                    }

                    if (in_array($current_status, ['inprogress', 'paused'])) {
                        $progressbar_display = "display:block;";
                        $start_button        = ($current_status == 'paused') ? "display:inline-block;" : "display:none;";
                        $sync_button         = ($current_status == 'paused') ? "display:none;" : "display:none;";
                    }
                }

                if (empty($sync_option)) {
                    
                    $grouped_sync_array = [
                        'To Subsite' => [
                            'products-main-to-sub'  => 'Products (To Subsite)',
                            'coupons'               => 'Coupons (To Subsite)',
                            'orders-main-to-sub'    => 'Orders (To Subsite)',
                            'enable-reviews'        => 'Enable Reviews (To Subsite)',
                            'tax-settings'          => 'Tax Settings (To Subsite)',
                            'tax-rates'             => 'Tax Rates (To Subsite)',
                        ],
                        'From Subsite' => [
                            'products-sub-to-main'  => 'Products (From Subsite)',
                            'orders'                => 'Orders (From Subsite)',
                            'customers'             => 'Customers (From Subsite)',
                        ]
                    ];

                    $pro_only = ['orders-main-to-sub', 'products-sub-to-main'];
                    ?>
                    <select class="mipl_wc_sync_manually_settings">
                        <option value=""><?php echo esc_html__("Select", "mipl-wc-multisite-sync"); ?></option>
                        <?php
                        foreach ($grouped_sync_array as $label => $options) {
                            echo '<optgroup label="' . esc_attr($label) . '">' . "\n";
                            foreach ($options as $value => $sync_value) {

                                if( in_array($value,$pro_only) ){
                                   echo '<option disabled value="">' . esc_html($sync_value) ." (Pro only)". "</option>\n";
                                }else{
                                    echo '<option value="' . esc_attr($value) . '">' . esc_html($sync_value) . "</option>\n";
                                }
                            }
                            echo "</optgroup>\n";
                        }
                        ?>
                    </select>
                    <?php
                } else {
                    switch ($sync_option) {
                        case "customers":
                            $sync_title = "Customers (From Subsite)";
                            break;
                        case "products-main-to-sub":
                            $sync_title = "Products (To Subsite)";
                            break;
                        case "products-sub-to-main":
                            $sync_title = "Products (From Subsite)";
                            break;
                        case "coupons":
                            $sync_title = "Coupons (To Subsite)";
                            break;
                        case "orders":
                            $sync_title = "Orders (From Subsite)";
                            break;
                        case "enable-reviews":
                            $sync_title = "Enable Reviews (To Subsite)";
                            break;
                        case "tax-settings":
                            $sync_title = "Tax Settings (To Subsite)";
                            break;
                        case "tax-rates":
                            $sync_title = "Tax Rates (To Subsite)";
                            break;
                        default:
                            $sync_title = "";
                    }
                    ?>
                    <select class="mipl_wc_sync_manually_settings" disabled="disabled">
                        <option value="<?php echo esc_attr($sync_option); ?>"><?php echo esc_html($sync_title); ?></option>
                    </select>
                    <?php
                }

                // Sync notes
                switch ($sync_option) {
                    case "products-main-to-sub":
                        $sync_note_message = "Synchronize all products to the subsite. Existing products will be updated based on their slug and SKU.";
                        $products_obj = new \MIPL_WC_Sync\MIPL_Wc_Sync_Products();
                        $all_settings = $products_obj->get_common_settings_func();
                        if(!empty($all_settings)){
                            $sync_note_message .= '<br>' . $all_settings;
                        }
                        break;
                    case "products-sub-to-main":
                        $sync_note_message = "Synchronize all products from the subsite. Existing products will be updated based on their slug and SKU.";
                        $products_obj = new \MIPL_WC_Sync\MIPL_Wc_Sync_Products();
                        $all_settings = $products_obj->get_common_settings_func();
                        if(!empty($all_settings)){
                            $sync_note_message .= '<br>' . $all_settings;
                        }
                        break;
                    case "coupons":
                        $sync_note_message = "Synchronize all coupons to the subsite. Existing coupons will be updated based on their Coupon Code.";
                        break;
                    case "orders":
                        $sync_note_message = "Sync all orders from the subsite. During the initial sync, all orders will be created. On subsequent syncs, existing orders will be updated.";
                        break;
                    case "customers":
                        $sync_note_message = "Synchronize all customers from the subsite. Existing customers will be updated based on their email ID.";
                        break;
                    case "enable-reviews":
                        $sync_note_message = "Activate Review Settings on the Subsite.";
                        break;
                    case "tax-settings":
                        $sync_note_message = "Synchronize the Tax Settings to subsite.";
                        break;
                    case "tax-rates":
                        $sync_note_message = "Synchronize the Tax Rates to subsite.";
                        break;
                    default:
                        $sync_note_message = "Synchronize Data.";
                }

                $class_name = "mipl_wc_sync_now_action";
                $disabled   = "";

                if (empty($saved_site_consumer_key) && empty($saved_site_consumer_secret)) {
                    $class_name = "";
                    $disabled   = "disabled='disabled'";
                    ?>
                    <strong class="_mipl_wc_sync_tax_note">
                        <?php esc_html_e("You need to save mainsite and subsite consumer key and secret for manual sync!", "mipl-wc-multisite-sync"); ?>
                    </strong>
                    <?php
                } else {
                    ?>
                    <i class="mipl_wc_sync_note_message"><?php echo wp_kses_post("Note: " . $sync_note_message); ?></i>
                    <?php
                }
                ?>

                <?php
                    $product_filter_m2s = [
                        'all-products' => 'All Products',
                        'particular-products' => 'Specific Products',
                        'category-products' => 'Products by Category',
                        'products-status' => 'Products by Status',
                    ];
                ?>
                                            
                <div style="margin-bottom:10px;width:50%;display:none;" class="mipl_wc_sync_products_filter_wrap_m2s">
                    <label style="font-weight: bold;display: block;padding-bottom: 5px;"><?php echo esc_html_e("Products Filter","mipl-wc-multisite-sync");?></label>
                    <select style="width:100%;" id="mipl_wc_sync_products_filter_m2s" name="mipl_wc_sync_products_filter_name_m2s">
                        <option value="">Select</option>
                        <?php foreach ($product_filter_m2s as $key => $label) { ?>
                            <option disabled value="<?php echo esc_attr($key); ?>">
                                <?php echo esc_html($label). "( Pro only )"; ?>
                            </option>
                        <?php } ?>
                    </select>
                </div>

                <!-- Progress Bar -->
                <div class="mipl_wc_sync_progress_wrap" style="<?php echo esc_attr($progressbar_display); ?>">
                    <div class="mipl_wc_sync_progress_status">
                        <div class="mipl_wc_sync_manual_progressbar" style="<?php echo esc_attr($width); ?>">
                            <span class="mipl_wc_sync_total_synced"><?php echo esc_html($progress_width); ?></span>
                        </div>
                    </div>

                    <div class="mipl_wc_sync_progressbar_buttons">
                        <a class="mipl_wc_sync_manual_pause_btn" style="<?php echo esc_attr($sync_button); ?>"><?php esc_html_e("Pause", "mipl-wc-multisite-sync"); ?></a>
                        <a class="mipl_wc_sync_manual_start_btn" style="<?php echo esc_attr($start_button); ?>"><?php esc_html_e("Start Again", "mipl-wc-multisite-sync"); ?></a>
                        <a class="mipl_wc_sync_manual_abort_btn"><?php esc_html_e("Abort", "mipl-wc-multisite-sync"); ?></a>
                    </div>
                </div>

                <!-- Sync Button -->
                <button type="button" class="button-primary mipl_wc_sync_now <?php echo esc_attr($class_name); ?>"
                    <?php echo esc_attr($disabled); ?> style="<?php echo esc_attr($sync_button); ?>">
                    <?php esc_html_e("Sync Now", "mipl-wc-multisite-sync"); ?>
                </button>

            </div>
        </div>

       
        <!-- == Misc == -->
        <div id="mipl_wc_sync-misc" class="mipl_wc_sync_common" style="display:none">
            
            <div class="mipl_wc_sync_allow_unsafe_url_wrap">
                    <?php
                
                    $saved_unsafe_url = '';
                    if(isset($saved_settings['allow_unsafe_url']) && $saved_settings['allow_unsafe_url'] == '1' ){
                        $saved_unsafe_url = 'checked="checked"';
                    }
             
                    ?>
               <label>
                    <input type="checkbox" name="mipl_wc_sync_settings[allow_unsafe_url]" value="1" <?php echo esc_attr($saved_unsafe_url);?>>
                    Allow unsafe URL (HTTP/Non-SSL). (Current Site) <br>
                    <span>Only for manually API key setup!</span>
                </label>
                 
                <i class="mipl_wc_sync_unsafe_ssl_notice">(Note: Enable the unsafe URL option only for testing purposes. For the live site, disable the unsafe URL option.)</i>
   
                <i class="mipl_wc_sync_unsafe_ssl_notice">To enable unsafe URL for the sub-site, download and install the <a href="https://store.mulika.in/downloads/mipl-wp-allow-unsafe-ssl.zip" target="_blank">MIPL WP Allow Unsafe SSL</a> plugin.</i>
  
            </div>

            <?php
                $request_timeout_setting = "";
                if(isset($saved_settings['request_connection_timeout'])){
                    $request_timeout_setting = $saved_settings['request_connection_timeout'];
                }
            ?>
            <div class="mipl_wc_sync_timeout_wrap">
                <strong><?php esc_html_e("Request/Connection Timeout (Seconds)","mipl-wc-multisite-sync")?></strong>

                <?php 
                $valid_timeout = isset($request_timeout_setting) && $request_timeout_setting >= 120 && $request_timeout_setting <= 1000 
                    ? $request_timeout_setting 
                    : 120;
                ?>
                <input type="number" class="mipl_wc_syc_timeout_opt" name="mipl_wc_sync_settings[request_connection_timeout]" min="120" max="1000" value="<?php echo esc_attr($valid_timeout); ?>" />

            </div>


            <?php
            $scheduled_time = 5;
            if ( isset( $saved_settings['scheduled_time'] ) ) {
                $scheduled_time = intval( $saved_settings['scheduled_time'] );
            }
            ?>
            <div class="mipl_wc_sync_scheduled_time_wrap">
                <strong><?php esc_html_e( 'WP-Cron Scheduler Time (Products & Orders)', 'mipl-wc-multisite-sync' ); ?></strong>

                <select class="mipl_wc_sync_scheduled_time" name="mipl_wc_sync_settings[scheduled_time]">
                    <option value="5"   <?php selected( $scheduled_time, 5 ); ?>>5 minutes</option>
                    <option value="10"  <?php selected( $scheduled_time, 10 ); ?>>10 minutes</option>
                    <option value="15"  <?php selected( $scheduled_time, 15 ); ?>>15 minutes</option>
                    <option value="30"  <?php selected( $scheduled_time, 30 ); ?>>30 minutes</option>
                    <option value="60"  <?php selected( $scheduled_time, 60 ); ?>>1 hour</option>
                    <option value="720" <?php selected( $scheduled_time, 720 ); ?>>12 hours</option>
                    <option value="1440"<?php selected( $scheduled_time, 1440 ); ?>>24 hours</option>
                </select>

                <span>Time at which products and orders will sync automatically using WP-Cron.</span>
            </div>


            <?php
                $product_batch   = isset($saved_settings['product_batch']) ? intval($saved_settings['product_batch']) : 5;
                $variation_batch = isset($saved_settings['variation_batch']) ? intval($saved_settings['variation_batch']) : 25;
                $order_batch     = isset($saved_settings['order_batch']) ? intval($saved_settings['order_batch']) : 5;
            ?>

            <div class="mipl_wc_sync_misc_common_wrap">

                <strong>WooCommcerce API request Batch Size</strong>
                <i style="display:block;font-size:12px;">If you experience request timeouts or execution time limit issues during synchronization, reduce the batch size accordingly to ensure smoother API processing and prevent failed syncs.</i>
                <div style="margin-bottom:10px;">
                    <label for="product_batch">Products batch size:</label>
                    <input type="number" id="product_batch" name="mipl_wc_sync_settings[product_batch]" min="1" max="20" value="<?php echo esc_attr($product_batch); ?>">
                </div>

                <div style="margin-bottom:10px;">
                    <label for="variation_batch">Products Variations batch size:</label>
                    <input type="number" id="variation_batch" name="mipl_wc_sync_settings[variation_batch]" min="1" max="100" value="<?php echo esc_attr($variation_batch); ?>">
                </div>

                <div style="margin-bottom:10px;">
                    <label for="order_batch">Orders batch size:</label>
                    <input type="number" id="order_batch" name="mipl_wc_sync_settings[order_batch]" min="1" max="20" value="<?php echo esc_attr($order_batch); ?>">
                </div>
            </div>

        </div>
        
        <!-- == Logs Tab == -->
        <div id="mipl_wc_sync-log" class="mipl_wc_sync_common" style="display:none;">
            <div class="mipl_wc_sync_log_tab">
                <div class="mipl_wc_sync_log_setting">
                    <?php
                
                    $log_selected = 'checked="checked"';
                    if(isset($saved_settings['enable_log']) && $saved_settings['enable_log'] != '1' ){
                        $log_selected = '';
                    }
                    
                    ?>
                    <label><input type="checkbox" name="mipl_wc_sync_settings[enable_log]" value="1" <?php echo esc_attr($log_selected);?>><?php esc_html_e("Enable Log","mipl-wc-multisite-sync");?></label>
                </div>

                <div class="mipl_wc_sync_log_files_list">
                    <?php
                    $upload_dir  = wp_upload_dir();
        
                    if (!empty( $upload_dir['basedir'] )) {
                        $dirname = $upload_dir['basedir'].'/'.'mipl-wc-sync-multisite/logs';
                        if(file_exists($dirname)){
                            $log_file_name = array_diff(scandir($dirname, SCANDIR_SORT_DESCENDING), array('..', '.'));
                        } 

                        ?>
                        <div class="mipl_wc_sync_log">  
                            <select name="mipl_wc_sync_logfiles" id="mipl_wc_sync_logfile" class="mipl_wc_sync_log"> 
                                <?php
                                if(!empty($log_file_name)){

                                    $mine_type = array("text/csv","text/plain");

                                    foreach($log_file_name as $filename) {

                                        if(!in_array(mime_content_type($dirname.'/'.$filename),$mine_type)){
                                            continue;
                                        }

                                        // if( mime_content_type($dirname.'/'.$filename) != 'text/csv' ){ 
                                        //     continue; 
                                        // }

                                        $filename = str_replace('.csv','',$filename);
                                        ?>
                                        <option value="<?php echo esc_html($filename);?>"><?php echo esc_html($filename);?></option><?php
                                    }
                                }else{
                                    ?><option value = "">No log files found!</option><?php
                                }
                                ?> 
                            </select>
                        
                            <!-- necessary empty div -->
                            <div class ="mipl_wc_sync_button_wrapper">         
                            </div>

                        </div><?php
                    }
                    ?>
                </div>
                
                <!-- necessary empty div -->
            
                <div class="mipl_wc_sync_log_content" style="height:500px; overflow-y:scroll;">
                </div>
            </div>
        
        </div>

    </div>
    </div>
    </div>
    </div>
    </div>
    </div>
    </div>
    </form>
</div>

<script>
//change log file content onclick select log file name
jQuery(document).ready(function(){
    fetch_log_details();
    jQuery('#mipl_wc_sync_logfile').change(function(){
        fetch_log_details();
    });
});

function fetch_log_details(){

    var $file = jQuery('#mipl_wc_sync_logfile').val();

    jQuery.post('./?miaction=mipl_wc_sync_log&log-file='+$file, function($resp_data){
        jQuery('.mipl_wc_sync_log_content').html($resp_data);
    });
    
    jQuery.post('./?miaction=mipl_wc_sync_button_wrapper&log-file='+$file, function($resp_data){
        jQuery('.mipl_wc_sync_button_wrapper').html($resp_data);
    });
}

//tab script
jQuery(document).ready(function(){
    
    var $active_tab = localStorage.getItem('mipl_wc_sync_setting_active_tab');

    if( $active_tab == null ){
        $active_tab = '#mipl_wc_sync_multisite-apikey';
    }
    mipl_wc_sync_change_tab($active_tab);
    
    jQuery('.label li a').click(function(){
        var $tab = jQuery(this).attr('href');
        return mipl_wc_sync_change_tab($tab);
    });
    
    function mipl_wc_sync_change_tab($tab){

        $tab = $tab.replaceAll('#',''); 
        
        //jQuery('.notice-info').remove();

        if( jQuery('#'+$tab).length <= 0 ){ return false; }
        
        jQuery('.mipl_wc_sync_ul li').removeClass('mipl_wc_sync_tab_active');
        jQuery('.mipl_wc_sync_ul li a[href=#'+$tab+']').parent('li').addClass('mipl_wc_sync_tab_active');
        
        jQuery('#mipl_wc_sync_settings-tabs .mipl_wc_sync_common').hide(0);
        jQuery('#mipl_wc_sync_settings-tabs .mipl_wc_sync_common#'+$tab).show(0);

        localStorage.setItem('mipl_wc_sync_setting_active_tab',$tab);
        
        return false;
    }
});
</script>