<?php
/**
 * Midtrans PHP Library - Manual Inclusion
 * For when Composer is not available
 */

if (!class_exists('Midtrans\Config')) {

    /**
     * Midtrans Configuration
     */
    class Midtrans_Config
    {
        public static $serverKey;
        public static $clientKey;
        public static $isProduction = false;
        public static $isSanitized = false;
        public static $is3ds = false;
        public static $curlOptions = array();
    }

    /**
     * Midtrans API Requestor
     */
    class Midtrans_ApiRequestor
    {
        public static function post($url, $server_key, $data = null)
        {
            $headers = array(
                'Content-Type: application/json',
                'Accept: application/json', 
                'Authorization: Basic ' . base64_encode($server_key . ':')
            );

            $body = $data ? json_encode($data) : '';

            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $url);
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_TIMEOUT, 30);

            $response = curl_exec($ch);
            $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curl_error = curl_error($ch);
            
            curl_close($ch);

            if ($curl_error) {
                throw new Exception('CURL Error: ' . $curl_error);
            }

            if ($httpcode != 200) {
                throw new Exception('HTTP Error: ' . $httpcode . ' - ' . $response);
            }

            return json_decode($response, true);
        }
    }

    /**
     * Midtrans Snap API
     */
    class Midtrans_Snap
    {
        public static function getSnapToken($params)
        {
            $server_key = Midtrans_Config::$serverKey;
            $environment = Midtrans_Config::$isProduction ? 'production' : 'sandbox';
            
            $url = $environment === 'production' 
                ? 'https://app.midtrans.com/snap/v1/transactions'
                : 'https://app.sandbox.midtrans.com/snap/v1/transactions';

            try {
                $response = Midtrans_ApiRequestor::post($url, $server_key, $params);
                
                if (isset($response['token'])) {
                    return $response['token'];
                } else {
                    throw new Exception('Failed to get Snap token: ' . json_encode($response));
                }
            } catch (Exception $e) {
                throw new Exception('Snap API Error: ' . $e->getMessage());
            }
        }
    }

    /**
     * Midtrans Notification Handler
     */
    class Midtrans_Notification
    {
        private $response;

        public function __construct()
        {
            $input_source = file_get_contents('php://input');
            $this->response = json_decode($input_source, true);
            
            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new Exception('Invalid JSON in notification payload');
            }
        }

        public function __get($name)
        {
            return isset($this->response[$name]) ? $this->response[$name] : null;
        }
    }

    // Create namespace aliases for compatibility
    class_alias('Midtrans_Config', 'Midtrans\Config');
    class_alias('Midtrans_Snap', 'Midtrans\Snap');
    class_alias('Midtrans_Notification', 'Midtrans\Notification');
    class_alias('Midtrans_ApiRequestor', 'Midtrans\ApiRequestor');
}