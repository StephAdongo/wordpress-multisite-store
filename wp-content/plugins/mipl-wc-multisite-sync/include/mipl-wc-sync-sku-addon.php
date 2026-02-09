<?php

add_action( 'init', 'mipl_wc_multisite_sync_load_textdomain' );
function mipl_wc_multisite_sync_load_textdomain() {
    load_plugin_textdomain( 'mipl-wc-multisite-sync' );
}


add_action( 'init', 'mipl_wc_multisite_sync_handle_request' );
function mipl_wc_multisite_sync_handle_request() {
    if ( ! isset( $_REQUEST['miaction'] ) ) {
        return;
    }

    $mi_pro_action = sanitize_text_field( $_REQUEST['miaction'] );

    if ( $mi_pro_action == "msa_get_sku_html" ) {

        $enable_sku_map   = get_option( '_mipl_wc_sync_enable_sku_map' ) == '1' ? 'checked="checked"' : '';
        $mainsite_prefix  = get_option( '_mipl_wc_sync_mainsite_prefix', '' );
        $mainsite_suffix  = get_option( '_mipl_wc_sync_mainsite_suffix', '' );
        $subsite_prefix   = get_option( '_mipl_wc_sync_subsite_prefix', '' );
        $subsite_suffix   = get_option( '_mipl_wc_sync_subsite_suffix', '' );

        $display_style = $enable_sku_map ? 'display:block;' : 'display:none;';

        $html = '
        <div class="mipl-sku-map-wrapper">
            <label style="font-weight:600" for="enable_sku_map">
                <input type="checkbox" id="enable_sku_map" name="mipl_wc_sync_enable_sku_map" value="1" ' . $enable_sku_map . '>
                ' . esc_html__( "SKU Map (Prefix / Suffix)", "mipl-wc-multisite-sync" ) . '
            </label>

            <span style="margin-left:23px;display:block">
                Set SKU prefix or suffix for Main Store and Sub Store to align SKUs during sync.<br>
                Example: Main Prefix <strong>ABC</strong>, Sub Prefix <strong>XYZ</strong> (ABC12345 = XYZ12345).
            </span>

            <div id="sku_map_settings" style="margin-top:10px;margin-left: 20px; ' . $display_style . '">

                <div style="margin-bottom:10px;">
                    <label style="font-weight: 500;">' . esc_html__( "Mainsite", "mipl-wc-multisite-sync" ) . '</label>
                    
                    <div style="display:flex; gap:20px; width:100%;">
                        <div style="flex:1;">
                            <label style="display:block; min-width:80px;">' . esc_html__( "Prefix:", "mipl-wc-multisite-sync" ) . '</label>
                            <input style="width:100%" type="text" id="mainsite_prefix" name="mipl_wc_sync_mainsite_prefix" placeholder="' . esc_attr__( "Enter mainsite prefix", "mipl-wc-multisite-sync" ) . '" value="' . esc_attr( $mainsite_prefix ) . '">
                        </div>

                        <div style="flex:1;">
                            <label style="display:block; min-width:80px;">' . esc_html__( "Suffix:", "mipl-wc-multisite-sync" ) . '</label>
                            <input style="width:100%" type="text" id="mainsite_suffix" name="mipl_wc_sync_mainsite_suffix" placeholder="' . esc_attr__( "Enter mainsite suffix", "mipl-wc-multisite-sync" ) . '" value="' . esc_attr( $mainsite_suffix ) . '">
                        </div>
                    </div>
                </div>

                <div style="margin-bottom:10px;">
                    <label style="font-weight: 500;">' . esc_html__( "Subsite", "mipl-wc-multisite-sync" ) . '</label>

                    <div style="display:flex; gap:20px; width:100%;">
                        <div style="flex:1;">
                            <label style="display:block; min-width:80px;">' . esc_html__( "Prefix:", "mipl-wc-multisite-sync" ) . '</label>
                            <input style="width:100%" type="text" id="subsite_prefix" name="mipl_wc_sync_subsite_prefix" placeholder="' . esc_attr__( "Enter subsite prefix", "mipl-wc-multisite-sync" ) . '" value="' . esc_attr( $subsite_prefix ) . '">
                        </div>

                        <div style="flex:1;">
                            <label style="display:block; min-width:80px;">' . esc_html__( "Suffix:", "mipl-wc-multisite-sync" ) . '</label>
                            <input style="width:100%" type="text" id="subsite_suffix" name="mipl_wc_sync_subsite_suffix" placeholder="' . esc_attr__( "Enter subsite suffix", "mipl-wc-multisite-sync" ) . '" value="' . esc_attr( $subsite_suffix ) . '">
                        </div>
                    </div>
                </div>

            </div>
        </div>';

        echo $html;
        exit;
    }
}

add_action( 'mipl_wc_sync_save_sku_settings','mipl_wc_sync_save_site_settings' );
function mipl_wc_sync_save_site_settings() {
    if ( $_SERVER['REQUEST_METHOD'] !== 'POST' ) {
        return;
    }

    $enable_sku_map  = isset($_POST['mipl_wc_sync_enable_sku_map']) ? '1' : '0';
    $mainsite_prefix = isset($_POST['mipl_wc_sync_mainsite_prefix']) ? sanitize_text_field($_POST['mipl_wc_sync_mainsite_prefix']) : '';
    $mainsite_suffix = isset($_POST['mipl_wc_sync_mainsite_suffix']) ? sanitize_text_field($_POST['mipl_wc_sync_mainsite_suffix']) : '';
    $subsite_prefix  = isset($_POST['mipl_wc_sync_subsite_prefix']) ? sanitize_text_field($_POST['mipl_wc_sync_subsite_prefix']) : '';
    $subsite_suffix  = isset($_POST['mipl_wc_sync_subsite_suffix']) ? sanitize_text_field($_POST['mipl_wc_sync_subsite_suffix']) : '';

    update_option('_mipl_wc_sync_enable_sku_map', $enable_sku_map);
    update_option('_mipl_wc_sync_mainsite_prefix', $mainsite_prefix);
    update_option('_mipl_wc_sync_mainsite_suffix', $mainsite_suffix);
    update_option('_mipl_wc_sync_subsite_prefix', $subsite_prefix);
    update_option('_mipl_wc_sync_subsite_suffix', $subsite_suffix);
}

add_filter( 'mipl_wc_sync_apply_sku_m2s', 'mipl_wc_sync_change_sku_m2s', 10, 1 );
function mipl_wc_sync_change_sku_m2s( $sku ) {
    if ( empty( $sku ) ) {
        return "";
    }

    $enable_sku_map = get_option('_mipl_wc_sync_enable_sku_map', '0');
    if ( $enable_sku_map != '1' ) {
        return $sku;
    }

    $mainsite_prefix = get_option('_mipl_wc_sync_mainsite_prefix', '');
    $mainsite_suffix = get_option('_mipl_wc_sync_mainsite_suffix', '');
    $subsite_prefix  = get_option('_mipl_wc_sync_subsite_prefix', '');
    $subsite_suffix  = get_option('_mipl_wc_sync_subsite_suffix', '');

    if ( ! empty($mainsite_prefix) && strpos($sku, $mainsite_prefix) === 0 ) {
        $sku = substr_replace($sku, $subsite_prefix, 0, strlen($mainsite_prefix));
    }

    if ( ! empty($mainsite_suffix) && substr($sku, -strlen($mainsite_suffix)) === $mainsite_suffix ) {
        $sku = substr_replace($sku, $subsite_suffix, -strlen($mainsite_suffix), strlen($mainsite_suffix));
    }

    return $sku;
}


add_filter( 'mipl_wc_sync_apply_sku_s2m', 'mipl_wc_sync_change_sku_s2m', 10, 1 );
function mipl_wc_sync_change_sku_s2m( $sku ) {

    if ( empty( $sku ) ) {
        return '';
    }

    $enable_sku_map = get_option( '_mipl_wc_sync_enable_sku_map', '0' );
    if ( $enable_sku_map != '1' ) {
        return $sku;
    }

    $mainsite_prefix = get_option('_mipl_wc_sync_mainsite_prefix', '');
    $mainsite_suffix = get_option('_mipl_wc_sync_mainsite_suffix', '');
    $subsite_prefix  = get_option('_mipl_wc_sync_subsite_prefix', '');
    $subsite_suffix  = get_option('_mipl_wc_sync_subsite_suffix', '');

    if ( ! empty( $subsite_prefix ) && strpos( $sku, $subsite_prefix ) === 0 ) {
        $sku = substr_replace( $sku, $mainsite_prefix, 0, strlen( $subsite_prefix ) );
    }

    if ( ! empty( $subsite_suffix ) && substr( $sku, -strlen( $subsite_suffix ) ) === $subsite_suffix ) {
        $sku = substr_replace( $sku, $mainsite_suffix, -strlen( $subsite_suffix ), strlen( $subsite_suffix ) );
    }

    return $sku;
}
