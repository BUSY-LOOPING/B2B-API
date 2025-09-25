<?php
require_once 'include/models/ReferenceData.php';
require_once 'include/utils/Response.php';

class ReferenceController {
    private $reference_model;
    
    public function __construct() {
        $this->reference_model = new ReferenceData();
    }
    
    public function index() {
        $data = $this->reference_model->get_all_reference_data();
        Response::json($data);
    }
    
    public function departments() {
        $departments = $this->reference_model->get_departments();
        Response::json($departments);
    }
    
    public function positions() {
        $positions = $this->reference_model->get_positions();
        Response::json($positions);
    }
    
    public function roles() {
        $roles = $this->reference_model->get_roles();
        Response::json($roles);
    }
    
    public function top_sizes() {
        $sizes = $this->reference_model->get_top_sizes();
        Response::json($sizes);
    }
    
    public function genders() {
        $genders = $this->reference_model->get_genders();
        Response::json($genders);
    }
}
?>
