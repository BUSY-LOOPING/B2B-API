<?php
require_once 'include/models/Company.php';
require_once 'include/utils/Response.php';

class CompanyController {
    private $company_model;
    
    public function __construct() {
        $this->company_model = new Company();
    }
    
    public function index() {
        $companies = $this->company_model->get_all();
        Response::json($companies);
    }
    
    public function create() {
        $data = json_decode(file_get_contents('php://input'), true);
        
        if (!isset($data['name']) || !isset($data['prefix'])) {
            Response::bad_request('Name and prefix are required');
        }
        
        if (strlen($data['prefix']) > 10) {
            Response::bad_request('Prefix must be 10 characters or less');
        }
        
        $result = $this->company_model->create($data['name'], $data['prefix']);
        
        if ($result) {
            Response::created([
                'company_id' => $result['id'],
                'api_key' => $result['api_key'],
                'message' => 'Company created successfully'
            ]);
        } else {
            Response::error('Failed to create company. Prefix may already exist.');
        }
    }
    
    public function update_status($id) {
        $data = json_decode(file_get_contents('php://input'), true);
        
        if (!isset($data['is_active'])) {
            Response::bad_request('is_active field is required');
        }
        
        $success = $this->company_model->update_status($id, $data['is_active']);
        
        if ($success) {
            Response::json(['message' => 'Company status updated successfully']);
        } else {
            Response::not_found('Company not found');
        }
    }
}
?>
