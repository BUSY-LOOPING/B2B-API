<?php
require_once 'include/models/Employee.php';
require_once 'include/utils/Response.php';

class EmployeeController {
    private $employee_model;
    private $company;
    private $conn;
    
    public function __construct($company) {
        $this->company = $company;
        $this->employee_model = new Employee($company['prefix']);
        $this->conn = get_db_connection();
    }
    
    public function index() {
        $employees = $this->employee_model->get_all();
        Response::json($employees);
    }
    
    public function show($id) {
        $employee = $this->employee_model->get_by_id($id);
        if (!$employee) {
            Response::not_found('Employee not found');
        }
        Response::json($employee);
    }
    
    public function store() {
        $data = json_decode(file_get_contents('php://input'), true);
        
        if (empty($data)) {
            Response::bad_request('Invalid data');
        }
        
        $required_fields = ['first_name', 'last_name', 'email'];
        foreach ($required_fields as $field) {
            if (empty($data[$field])) {
                Response::bad_request("Field $field is required");
            }
        }
        
        if (isset($data['password'])) {
            $data['password'] = password_hash($data['password'], PASSWORD_DEFAULT);
        }
        
        $id = $this->employee_model->create($data);
        $this->create_approval_request('create', 'employee', $id, $data);
        
        Response::created([
            'id' => $id, 
            'message' => 'Employee created successfully. Request sent for admin approval.'
        ]);
    }
    
    public function update($id) {
        $data = json_decode(file_get_contents('php://input'), true);
        
        if (empty($data)) {
            Response::bad_request('Invalid data');
        }
        
        $employee = $this->employee_model->get_by_id($id);
        if (!$employee) {
            Response::not_found('Employee not found');
        }
        
        if (isset($data['password'])) {
            $data['password'] = password_hash($data['password'], PASSWORD_DEFAULT);
        }
        
        $success = $this->employee_model->update($id, $data);
        if ($success) {
            $this->create_approval_request('update', 'employee', $id, $data);
            Response::json(['message' => 'Employee updated successfully. Request sent for admin approval.']);
        } else {
            Response::error('Failed to update employee');
        }
    }
    
    public function destroy($id) {
        $employee = $this->employee_model->get_by_id($id);
        if (!$employee) {
            Response::not_found('Employee not found');
        }
        
        $success = $this->employee_model->delete($id);
        if ($success) {
            $this->create_approval_request('delete', 'employee', $id, $employee);
            Response::json(['message' => 'Employee deleted successfully. Request sent for admin approval.']);
        } else {
            Response::error('Failed to delete employee');
        }
    }
    
    private function create_approval_request($action, $table, $record_id, $data) {
        $stmt = $this->conn->prepare(
            "INSERT INTO external_approvals (company_id, table_name, record_id, action, data, created_at) VALUES (?, ?, ?, ?, ?, NOW())"
        );
        $data_json = json_encode($data);
        $stmt->bind_param('isiss', $this->company['id'], $table, $record_id, $action, $data_json);
        $stmt->execute();
    }
}
?>
