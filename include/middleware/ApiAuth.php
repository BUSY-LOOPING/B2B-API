<?php
require_once dirname(__DIR__) . '/models/Company.php';
require_once dirname(__DIR__) . '/utils/Response.php';

class ApiAuth {
    private $company_model;
    
    public function __construct() {
        $this->company_model = new Company();
    }
    
    public function authenticate() {
        $api_key = $this->get_api_key();
        
        if (!$api_key) {
            Response::unauthorized('API key required');
        }
        
        $company = $this->company_model->get_by_api_key($api_key);
        
        if (!$company) {
            Response::unauthorized('Invalid API key');
        }
        
        return $company;
    }
    
    private function get_api_key() {
        $headers = getallheaders();
        return $headers[API_KEY_HEADER] ?? null;
    }
}
?>
