<?php
require_once 'BaseModel.php';

class Employee extends BaseModel {
    
    public function get_all() {
        $table = $this->get_table_name('employee');
        return $this->fetch_all("SELECT * FROM $table ORDER BY id DESC");
    }
    
    public function get_by_id($id) {
        $table = $this->get_table_name('employee');
        return $this->fetch_one("SELECT * FROM $table WHERE id = ?", [$id]);
    }
    
    public function create($data) {
        $table = $this->get_table_name('employee');
        $data['created_at'] = date('Y-m-d H:i:s');
        $data['updated_at'] = date('Y-m-d H:i:s');
        
        $fields = implode(',', array_keys($data));
        $placeholders = str_repeat('?,', count($data) - 1) . '?';
        
        $sql = "INSERT INTO $table ($fields) VALUES ($placeholders)";
        $stmt = $this->execute_query($sql, array_values($data));
        
        return $this->conn->insert_id;
    }
    
    public function update($id, $data) {
        $table = $this->get_table_name('employee');
        $data['updated_at'] = date('Y-m-d H:i:s');
        
        $sets = implode(' = ?, ', array_keys($data)) . ' = ?';
        $params = array_merge(array_values($data), [$id]);
        
        $sql = "UPDATE $table SET $sets WHERE id = ?";
        $stmt = $this->execute_query($sql, $params);
        
        return $stmt->affected_rows > 0;
    }
    
    public function delete($id) {
        $table = $this->get_table_name('employee');
        $stmt = $this->execute_query("DELETE FROM $table WHERE id = ?", [$id]);
        return $stmt->affected_rows > 0;
    }
}
?>
