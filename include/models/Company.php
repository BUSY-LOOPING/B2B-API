<?php
require_once 'BaseModel.php';

class Company extends BaseModel {
    
    public function get_by_api_key($api_key) {
        return $this->fetch_one("SELECT * FROM external_companies WHERE api_key = ? AND is_active = 1", [$api_key]);
    }
    
    public function create($name, $prefix) {
        $api_key = bin2hex(random_bytes(32));
        $now = date('Y-m-d H:i:s');
        
        $stmt = $this->execute_query(
            "INSERT INTO external_companies (name, api_key, prefix, created_at, updated_at) VALUES (?, ?, ?, ?, ?)",
            [$name, $api_key, $prefix, $now, $now]
        );
        
        if ($stmt->affected_rows > 0) {
            $company_id = $this->conn->insert_id;
            $this->create_employee_table($prefix);
            return ['id' => $company_id, 'api_key' => $api_key];
        }
        return false;
    }
    
    private function create_employee_table($prefix) {
        $table_name = $prefix . '_employee';
        $sql = "CREATE TABLE `$table_name` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `first_name` varchar(50) NOT NULL,
            `last_name` varchar(50) NOT NULL,
            `email` varchar(100) UNIQUE NOT NULL,
            `date_started` date DEFAULT NULL,
            `position_id` int(11) DEFAULT NULL,
            `top_size_id` int(11) DEFAULT NULL,
            `department_id` int(11) DEFAULT NULL,
            `region` varchar(100) DEFAULT NULL,
            `gender_id` int(11) DEFAULT NULL,
            `salary` decimal(10,2) DEFAULT NULL,
            `password` varchar(255) DEFAULT NULL,
            `role_id` int(11) DEFAULT NULL,
            `is_active` tinyint(1) DEFAULT 1,
            `last_login` datetime DEFAULT NULL,
            `supervisor_id` int(11) DEFAULT NULL,
            `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
            `updated_at` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`)
        )";
        $this->conn->query($sql);
    }
    
    public function get_all() {
        return $this->fetch_all("SELECT * FROM external_companies ORDER BY name");
    }
    
    public function update_status($id, $is_active) {
        $stmt = $this->execute_query(
            "UPDATE external_companies SET is_active = ?, updated_at = NOW() WHERE id = ?",
            [$is_active, $id]
        );
        return $stmt->affected_rows > 0;
    }
}
?>
