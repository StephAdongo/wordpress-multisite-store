<?php


// Update wc data
function mipl_wc_json_update_item($endpoint, $data = []) {

    $endpoint = '/wc/v3/'.str_replace('/wc/v3/','',ltrim($endpoint,'/'));
    
    $controller = mipl_wc_get_endpoint_controller($endpoint);

    if (!$controller) {
        return false;
    }

    $request = new WP_REST_Request('PUT', $endpoint);

    $url_seg = explode('/',$endpoint);
    if( is_numeric(end($url_seg)) ){
        $data['id'] = end($url_seg);
    }

    foreach ($data as $key => $value) {
       $request->set_param($key, $value);
    }
    
    $response = $controller->update_item($request);

    if ( is_wp_error( $response ) ) {
        //return false;
        return [
            'status'=>'error',
            'error_message'=>$response->get_error_message(), 
            'error_code'=>$response->get_error_code()
        ];
    }

    return [
        'status'=>'success',
        'data'=>$response->get_data()
    ];


    
}


// Create wc record
function mipl_wc_json_create_item($endpoint, $data) {

    $data = json_decode(wp_json_encode($data),true);

    if( empty($endpoint) ){ return false; }

    $endpoint = '/wc/v3/'.str_replace('/wc/v3/','',ltrim($endpoint,'/'));

    if( empty($data) ){ return false; }
    
    $controller = mipl_wc_get_endpoint_controller($endpoint);

    if (!$controller) {
        return false;
    }
    
    $request = new WP_REST_Request('POST', $endpoint);

    $url_seg = explode('/',$endpoint);
    if( is_numeric(end($url_seg)) ){
        $data['id'] = end($url_seg);
    }

    foreach ($data as $key => $value) {
       $request->set_param($key, $value);
    }
    
    $response = $controller->create_item($request);

    if ( is_wp_error( $response ) ) {
        return [
            'status'=>'error',
            'error_message'=>$response->get_error_message(), 
            'error_code'=>$response->get_error_code()
        ];
    }

    return [
        'status'=>'success',
        'data'=>$response->get_data()
    ];

}


// Create wc record
function mipl_wc_json_batch_items($endpoint, $data) {

    $data = json_decode(wp_json_encode($data),true);

    if( empty($endpoint) ){ return false; }

    $endpoint = '/wc/v3/'.str_replace('/wc/v3/','',ltrim($endpoint,'/'));

    if( empty($data) ){ return false; }
    
    $controller = mipl_wc_get_endpoint_controller($endpoint);
    $controller->register_routes();

    if (!$controller) {
        return false;
    }
    
    $request = new WP_REST_Request('POST', $endpoint);

    $request->set_body_params($data);
    
    $response = $controller->batch_items($request);

    return [
        'status'=>'success',
        'data'=>$response
    ];


}


// Get items
function mipl_wc_json_get_items($endpoint, $params = []) {

    $endpoint = '/wc/v3/'.str_replace('/wc/v3/','',ltrim($endpoint,'/'));
    
    $controller = mipl_wc_get_endpoint_controller($endpoint);

    if (!$controller) {
        return false;
    }
     
    $request = new WP_REST_Request('GET', $endpoint);

    $url_seg = explode('/',$endpoint);
    if( is_numeric(end($url_seg))  ){
        $params['id'] = end($url_seg);
    }
    if( !isset($params['page']) ){
        $params['page']=1;
    }
    if( !isset($params['per_page']) ){
        $params['per_page']=100;
    }
    if( !isset($params['order']) ){
        $params['order']='desc';
    }
    if( !isset($params['orderby']) ){
        $params['orderby']='id';
    }


    foreach ($params as $key => $value) {
       $request->set_param($key, $value);
    }
    
    $response = $controller->get_items($request);

    if ( is_wp_error( $response ) ) {
        return [
            'status'=>'error',
            'error_message'=>$response->get_error_message(), 
            'error_code'=>$response->get_error_code()
        ];
    }

    return [
        'status'=>'success',
        'data'=>$response->get_data()
    ];

}


function mipl_wc_json_get_items_1($endpoint, $params = '') {

    $endpoint = '/wc/v3/'.str_replace('/wc/v3/','',ltrim($endpoint,'/'));
    
    $controller = mipl_wc_get_endpoint_controller($endpoint);

    if (!$controller) {
        return false;
    }

    $request = new WP_REST_Request('GET', $endpoint);

    $response = $controller->get_items($request);


    if ( is_wp_error( $response ) ) {
        return [
            'status'=>'error',
            'error_message'=>$response->get_error_message(), 
            'error_code'=>$response->get_error_code()
        ];
    }

    return [
        'status'=>'success',
        'data'=>$response->get_data()
    ];

}



// Get wc data
function mipl_wc_json_get_item($endpoint, $params = []) {

    $endpoint = '/wc/v3/'.str_replace('/wc/v3/','',ltrim($endpoint,'/'));
    
    $controller = mipl_wc_get_endpoint_controller($endpoint);

    if (!$controller) {
        return false;
    }

    $request = new WP_REST_Request('GET', $endpoint);

    $url_seg = explode('/',$endpoint);
    if( is_numeric(end($url_seg))  ){
        $params['id'] = end($url_seg);
    }

    foreach ($params as $key => $value) {
       $request->set_param($key, $value);
    }

    $response = $controller->get_item($request);

    if ( is_wp_error( $response ) ) {
        return [
            'status'=>'error',
            'error_message'=>$response->get_error_message(), 
            'error_code'=>$response->get_error_code()
        ];
    }

    return [
        'status'=>'success',
        'data'=>$response->get_data()
    ];

}


function mipl_wc_get_endpoint_controller($endpoint){

    $api_args = explode('/',trim($endpoint,'/'));

    $controller = null;
    
    if ( $api_args[2] == 'products' && strpos($endpoint, '/attributes') !== false && strpos($endpoint, '/terms') !== false ) {
        $controller = new WC_REST_Product_Attribute_Terms_Controller();
    }elseif (strpos($endpoint, '/products') !== false && strpos($endpoint, '/attributes') !== false ) {
        $controller = new WC_REST_Product_Attributes_Controller();
    }elseif ( $api_args[2] == 'products' && strpos($endpoint, '/variations') !== false ) {
        $controller = new WC_REST_Product_Variations_Controller();
    } elseif (strpos($endpoint, '/shipping/classes') !== false) {
        $controller = new WC_REST_Product_Shipping_Classes_Controller();
    } elseif (strpos($endpoint, '/products/categories') !== false) {
        $controller = new WC_REST_Product_Categories_Controller();
    }elseif (strpos($endpoint, '/products/brands') !== false) {
        $controller = new WC_REST_Product_Brands_Controller();
    } elseif (strpos($endpoint, '/products/reviews') !== false) {
        $controller = new WC_REST_Product_Reviews_Controller();
    } elseif ( $api_args[2] == 'products' ) {
        $controller = new WC_REST_Products_Controller();
    } elseif ( $api_args[2] == 'orders' && strpos($endpoint, '/notes') !== false ) {
        $controller = new WC_REST_Order_Notes_Controller();
    } elseif ( $api_args[2] == 'orders' ) {
        $controller = new WC_REST_Orders_Controller();
    } elseif ( $api_args[2] == 'customers' ) {
        $controller = new WC_REST_Customers_Controller();
    } elseif ( $api_args[2] == 'coupons' ) {
        $controller = new WC_REST_Coupons_Controller();
    } elseif ( $api_args[2] == 'settings' ) {
        $controller = new WC_REST_Setting_Options_Controller();
    }elseif ( $api_args[2] == 'settings' && isset($api_args[3]) ) {
        $controller = new WC_REST_Settings_Controller();
    } elseif ( $api_args[2] == 'tax-classes' ) {
        $controller = new WC_REST_Tax_Classes_Controller();
    } elseif ( $api_args[2] == 'taxes' ) {
        $controller = new WC_REST_Taxes_Controller();
    }

    return $controller;

}