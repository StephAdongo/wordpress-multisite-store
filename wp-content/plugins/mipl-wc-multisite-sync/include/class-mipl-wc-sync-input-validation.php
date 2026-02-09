<?php
/*
Class: MIPL WP Input Validation
Version: 1.0.8
*/

namespace MIPL_WC_Sync;

class MIPL_WC_Sync_Input_Validation{

    public $fields = array();
    public $errors = array();
    public $validated_data = array();
    public $post_data = array();
    public $validation_function = array(
        'email' => 'is_email',
        'url' => 'is_url',
        'https_url' => 'is_https_url',
        'phone' => 'is_phone',
        'alpha' => 'is_alpha',
        'alpha_spaces'  => 'is_alpha_spaces',
        'alpha_numeric'  => 'is_alpha_numeric',
        'alpha_numeric_spaces'  => 'is_alpha_numeric_spaces',
        'alpha_dash'  => 'is_alpha_dash',
        'numeric'  => 'is_numeric',
        'integer' => 'is_integer',
        'decimal' => 'is_decimal',
        'natural' => 'is_natural'
    );

    function __construct($fields, $post_data = null) {

        if(!empty($fields)){
            $this->fields = $fields;
        }
        $this->post_data = $post_data;
    }


    function validate($fields=array(), $post_data = null){

        if(!empty($fields)){
            $this->fields = $fields;
        }

        if( $this->post_data == null ){
            $this->post_data = $post_data;
        }

        $error_message = array();
        $validated_data = array(); 
        
        foreach($this->fields as $field_key=>$field){
            if(isset($field['depend'])){
                $depend_field_key = $field['depend']['field'];
                $depend_field_val = $this->_post($depend_field_key);
                if( !$depend_field_val || $field['depend']['value'] != $depend_field_val ){
                    continue;
                }
            }


            if( isset($field['validation']['required']) ){
                // For Radio & Checkbox
                $field_value = $this->_post($field_key);
                if( !$field_value ||
                    (is_string($field_value) && trim($field_value) == '') ||
                    (empty($field_value) && $field_value != 0) ){
                    $error_message[$field_key] = $field['validation']['required'];
                    continue;
                }
            }

            $field_value = '';
            if( $this->_post($field_key) ){
                $field_value = $this->_post($field_key);
            }
            if( !empty($field['sanitize']) ){
                foreach($field['sanitize'] as $mipl_wc_sync_sanitize_func){
                    if (!function_exists($mipl_wc_sync_sanitize_func)){
                        continue;
                    }
                    
                    if( is_array($field_value) ){
                        foreach($field_value as $key1=>$field_value1){
                            if( !is_array($field_value1) ){
                                $field_value[$key1] = $mipl_wc_sync_sanitize_func($field_value1);
                            }
                        }
                    }else{
                        $field_value = $mipl_wc_sync_sanitize_func($field_value);
                    }

                }
            }

            if( !empty($field['ese']) ){
                foreach($field['ese'] as $mipl_wc_sync_ese_func){
                    if (!function_exists($mipl_wc_sync_ese_func)){
                        continue;
                    }
                    $field_value = $mipl_wc_sync_ese_func($field_value);
                }
            }

            if( !empty($field['validation']) ){
                foreach($field['validation'] as $validate=>$val_msg){
                   
                    if( $validate == 'required' && !empty($val_msg)){

                        if( (is_string($field_value) && trim($field_value) == '') ||
                            (empty($field_value) && $field_value != 0) ){
                            $error_message[$field_key] = $val_msg;
                        }

                    }
                    
                    // Array used for custom validation
                    if( !is_array($field_value) && trim($field_value) == '' ){
                        continue;
                    }
                    
                    if( $validate == 'in_values' && !empty($val_msg) ){
                        $field_values = !is_array($field_value) ? [$field_value] : $field_value;
                        foreach($field_values as $field_value1){
                            if(!in_array($field_value1,$field['values'])){
                                $error_message[$field_key] = $val_msg;
                                break;
                            }
                        }
                    }

                    if( $validate == 'regex' && !empty($val_msg)){
                        if(!preg_match($val_msg, $field_value)){
                            $error_message[$field_key] = $field['validation']['regex_msg'];
                        }
                    }
                    
                    if($validate == 'custom_function' && !empty($val_msg)){
                        foreach($val_msg as $mipl_wc_sync_validation_func){
                            if (!function_exists($mipl_wc_sync_validation_func)){
                                continue;
                            }
                            $resp = $mipl_wc_sync_validation_func($field_value);
                            if($resp == false || $resp == 0){
                                $error_message[$field_key] = $field['validation']['custom_function_msg'];
                            }
                            if(is_array($resp) && in_array(0, $resp)){
                                $error_message[$field_key] = $field['validation']['custom_function_msg'];
                            }
                        } 
                    }

                    if($validate == 'wp_inbuilt_function' && !empty($val_msg)){
                        foreach($val_msg as $mipl_wc_sync_validation_func){
                            if (!function_exists($mipl_wc_sync_validation_func)){
                                continue;
                            }
                            $resp = $mipl_wc_sync_validation_func($field_value);
                            if($resp == false){
                                $error_message[$field_key] = $field['validation']['wp_inbuilt_function_msg'];
                            }
                        } 
                    }

                    if( $validate == 'limit' && !empty($val_msg)){
                        if(is_array($field_value)){
                            foreach($field_value as $label_key => $label_value){
                                if(strlen($label_value) > $field['validation']['limit']){
                                    $error_message[$field_key] = $field['validation']['limit_msg'];
                                }
                            }
                        }else{
                            if(strlen($field_value) > $field['validation']['limit']){
                                $error_message[$field_key] = $field['validation']['limit_msg'];
                            }
                        }
                    }
                    
                    if( isset($this->validation_function[$validate]) ){
                        $validation_func = $this->validation_function[$validate];
                        $resp = $this->$validation_func($field_value);
                        if($resp == false){
                            $error_message[$field_key] = $val_msg;
                        }
                    }
                    
                }

                if( empty($error_message[$field_key]) ){
                    $validated_data[$field_key] = $field_value; 
                }

            }else{
                $validated_data[$field_key] = $field_value; 
            }
            
        }
       
        $this->validated_data = $validated_data; 
        $this->errors = $error_message;
        
    }


    function get_errors(){
        return $this->errors;
    }
    
    
    function get_valid_data(){
        return $this->validated_data;
    }


    function _post( $key ){
        
        if(trim($key) == ''){
            return false;
        }
      
        if( $this->post_data != null ){
            if(isset($this->post_data[$key])){
                return $this->post_data[$key];
            }
        }else{
            return filter_input(INPUT_POST,$key,FILTER_DEFAULT,FILTER_REQUIRE_ARRAY);
        }
        
        return false;

    }


	public function is_email($email){
		return ( !filter_var($email, FILTER_VALIDATE_EMAIL) ) ? FALSE : TRUE;
}
    
	public function is_url($url){
        
        if( trim($url) == '' ){ return FALSE; }
        if( stripos($url,'http://') === false && stripos($url,'https://') === false  ){
            $url = 'http://'.$url;
        }

        return ( !filter_var($url, FILTER_VALIDATE_URL) ) ? FALSE : TRUE;
        
	}


    public function is_https_url($url){
        
        if( trim($url) == '' ){ return FALSE; }
        if( stripos($url,'https://') !== 0  ){
            return FALSE;
        }

        return ( !filter_var($url, FILTER_VALIDATE_URL) ) ? FALSE : TRUE;
        
	}

    
	public function is_phone($str){
        return ( ! preg_match("/^(\+)?([0-9' '()-]{3,20})$/i", $str)) ? FALSE : TRUE;
	}    

    
	public function is_alpha($str){
		return ( ! preg_match("/^([a-z])+$/i", $str)) ? FALSE : TRUE;
	}
    
	
	public function is_alpha_spaces($str){
		return ( ! preg_match("/^([a-z ])+$/i", $str)) ? FALSE : TRUE;
	}     

	
	public function is_alpha_numeric($str){
		return ( ! preg_match("/^([a-z0-9])+$/i", $str)) ? FALSE : TRUE;
	}
    
	
	public function is_alpha_numeric_spaces($str){
		return ( ! preg_match("/^([a-z0-9 ])+$/i", $str)) ? FALSE : TRUE;
	}    
    
	
	public function is_alpha_dash($str){
		return ( ! preg_match("/^([-a-z0-9_-])+$/i", $str)) ? FALSE : TRUE;
	}


	public function is_numeric($str){
		return ( ! is_numeric($str)) ? FALSE : TRUE;
	}


	public function is_integer($str){
		return (bool) preg_match('/^[\-+]?[0-9]+$/', $str);
	}


	public function is_decimal($str){
		return (bool) preg_match('/^[\-+]?[0-9]+\.[0-9]+$/', $str);
	}


	public function is_natural($str){
		return (bool) preg_match( '/^[0-9]+$/', $str);
	}

}