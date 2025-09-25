<?php
require_once 'BaseModel.php';

class ReferenceData extends BaseModel {
    
    public function get_departments() {
        return $this->fetch_all("SELECT id, name FROM department ORDER BY name");
    }
    
    public function get_positions() {
        return $this->fetch_all("SELECT id, name FROM position ORDER BY name");
    }
    
    public function get_roles() {
        return $this->fetch_all("SELECT id, name, level FROM roles ORDER BY level");
    }
    
    public function get_top_sizes() {
        return $this->fetch_all("SELECT id, label FROM top_size ORDER BY id");
    }
    
    public function get_genders() {
        return $this->fetch_all("SELECT id, name FROM gender ORDER BY name");
    }
    
    public function get_all_reference_data() {
        return [
            'departments' => $this->get_departments(),
            'positions' => $this->get_positions(),
            'roles' => $this->get_roles(),
            'top_sizes' => $this->get_top_sizes(),
            'genders' => $this->get_genders()
        ];
    }
}
?>
