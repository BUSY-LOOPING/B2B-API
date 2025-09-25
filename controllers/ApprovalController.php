<?php
require_once 'include/utils/Response.php';
require_once 'include/models/BaseModel.php';

class ApprovalController extends BaseModel
{
    public function index()
    {
        // Get query parameters
        $page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
        $limit = isset($_GET['limit']) ? min(100, max(1, intval($_GET['limit']))) : 10;
        $status = isset($_GET['status']) ? $_GET['status'] : 'all';
        $search = isset($_GET['search']) ? trim($_GET['search']) : '';
        
        $offset = ($page - 1) * $limit;
        
        // Build base query
        $base_sql = "FROM external_approvals a 
                    JOIN external_companies c ON a.company_id = c.id";
        
        $where_conditions = [];
        $params = [];
        
        // Status filter
        if ($status !== 'all') {
            if ($status === 'pending') {
                $where_conditions[] = "(a.status = 'pending' OR a.status IS NULL)";
            } else {
                $where_conditions[] = "a.status = ?";
                $params[] = $status;
            }
        }
        
        // Search filter
        if (!empty($search)) {
            $where_conditions[] = "(c.name LIKE ? OR a.request_type LIKE ? OR a.data LIKE ?)";
            $search_param = "%$search%";
            $params = array_merge($params, [$search_param, $search_param, $search_param]);
        }
        
        $where_clause = '';
        if (!empty($where_conditions)) {
            $where_clause = " WHERE " . implode(' AND ', $where_conditions);
        }
        
        // Get total count
        $count_sql = "SELECT COUNT(*) as total " . $base_sql . $where_clause;
        $total_result = $this->fetch_one($count_sql, $params);
        $total = $total_result['total'];
        
        // Get paginated data
        $data_sql = "SELECT a.*, 
                           c.name as company_name, 
                           c.prefix,
                           CONCAT_WS(u.first_name,u.last_name) as approved_by_name
                    " . $base_sql . "
                    LEFT JOIN employee u ON a.approved_by = u.id
                    " . $where_clause . "
                    ORDER BY 
                        CASE 
                            WHEN a.status = 'pending' OR a.status IS NULL THEN 1 
                            WHEN a.status = 'approved' THEN 2 
                            WHEN a.status = 'rejected' THEN 3 
                            ELSE 4 
                        END,
                        a.created_at DESC
                    LIMIT ? OFFSET ?";
        
        $data_params = array_merge($params, [$limit, $offset]);
        $approvals = $this->fetch_all($data_sql, $data_params);
        
        $response = [
            'data' => $approvals,
            'pagination' => [
                'current_page' => $page,
                'per_page' => $limit,
                'total' => $total,
                'total_pages' => ceil($total / $limit),
                'from' => $total > 0 ? $offset + 1 : 0,
                'to' => min($offset + $limit, $total),
                'has_more_pages' => $page < ceil($total / $limit)
            ],
            'filters' => [
                'status' => $status,
                'search' => $search
            ]
        ];
        
        Response::json($response);
    }

    public function pending()
    {
        // Redirect to index with pending filter for backwards compatibility
        $_GET['status'] = 'pending';
        $this->index();
    }

    public function show($id)
    {
        $approval = $this->get_approval($id);
        if (!$approval) {
            Response::not_found('Approval request not found');
        }
        Response::json($approval);
    }

    public function approve($id)
    {
        global $_SESSION;
        $user_id = $_SESSION['user_id'];

        $data = json_decode(file_get_contents('php://input'), true);
        $comments = isset($data['comments']) ? trim($data['comments']) : '';

        $approval = $this->get_approval($id);
        if (!$approval) {
            Response::not_found('Approval request not found');
        }

        if ($approval['status'] === 'approved') {
            Response::bad_request('Request has already been approved');
        }

        if ($approval['status'] === 'rejected') {
            Response::bad_request('Cannot approve a rejected request');
        }

        $success = $this->merge_to_main_table($approval);

        if ($success) {
            $stmt = $this->execute_query(
                "UPDATE external_approvals SET status = 'approved', approved_by = ?, approved_at = NOW(), admin_comments = ? WHERE id = ?",
                [$user_id, $comments, $id]
            );
            
            if ($stmt->affected_rows > 0) {
                Response::json([
                    'message' => 'Request approved and merged successfully',
                    'approval_id' => $id,
                    'status' => 'approved',
                    'comments' => $comments
                ]);
            } else {
                Response::error('Failed to update approval status');
            }
        } else {
            Response::error('Failed to merge data to main table');
        }
    }

    public function reject($id)
    {
        global $_SESSION;
        $user_id = $_SESSION['user_id'];

        $data = json_decode(file_get_contents('php://input'), true);
        $comments = isset($data['comments']) ? trim($data['comments']) : '';

        $approval = $this->get_approval($id);
        if (!$approval) {
            Response::not_found('Approval request not found');
        }

        if ($approval['status'] === 'rejected') {
            Response::bad_request('Request has already been rejected');
        }

        if ($approval['status'] === 'approved') {
            Response::bad_request('Cannot reject an approved request');
        }

        // Comments are optional for rejection, but recommended
        if (empty($comments)) {
            $comments = 'No reason provided';
        }

        $stmt = $this->execute_query(
            "UPDATE external_approvals SET status = 'rejected', approved_by = ?, approved_at = NOW(), admin_comments = ? WHERE id = ?",
            [$user_id, $comments, $id]
        );

        if ($stmt->affected_rows > 0) {
            Response::json([
                'message' => 'Request rejected successfully',
                'approval_id' => $id,
                'status' => 'rejected',
                'comments' => $comments
            ]);
        } else {
            Response::not_found('Approval request not found or already processed');
        }
    }

    public function stats()
    {
        $stats_sql = "SELECT 
                        COUNT(*) as total,
                        SUM(CASE WHEN status = 'pending' OR status IS NULL THEN 1 ELSE 0 END) as pending,
                        SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved,
                        SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected
                      FROM external_approvals";
        
        $stats = $this->fetch_one($stats_sql);
        Response::json($stats);
    }

    private function get_approval($id)
    {
        return $this->fetch_one(
            "SELECT a.*, c.prefix, c.name as company_name, CONCAT_WS(u.first_name, last_name) as approved_by_name 
             FROM external_approvals a 
             JOIN external_companies c ON a.company_id = c.id 
             LEFT JOIN employee u ON a.approved_by = u.id 
             WHERE a.id = ?",
            [$id]
        );
    }

    private function merge_to_main_table($approval)
    {
        $external_table = $approval['prefix'] . '_employee';
        $main_table = 'employee';
        $record_id = $approval['record_id'];
        // echo 'record_id= ' . $record_id .'    external_table='. $external_table .'    main_table='. $main_table . '.';

        // Debug log
        error_log("Merging from $external_table to $main_table, record ID: $record_id, action: " . $approval['action']);

        try {
            switch ($approval['action']) {
                case 'create':
                    return $this->copy_record($external_table, $main_table, $record_id);
                case 'update':
                    return $this->update_main_record($main_table, $record_id, json_decode($approval['data'], true));
                case 'delete':
                    return $this->delete_main_record($main_table, $record_id);
                default:
                    error_log("Unknown action: " . $approval['action']);
                    return false;
            }
        } catch (Exception $e) {
            error_log("Error in merge_to_main_table: " . $e->getMessage());
            return false;
        }
    }

    private function copy_record($from_table, $to_table, $record_id)
    {
        // Validate table exists
        $table_check = $this->conn->query("SHOW TABLES LIKE '$from_table'");
        if ($table_check->num_rows === 0) {
            error_log("External table $from_table does not exist");
            return false;
        }

        // Get record from external table
        $record = $this->fetch_one("SELECT * FROM $from_table WHERE id = ?", [$record_id]);
        if (!$record) {
            error_log("Record $record_id not found in $from_table");
            return false;
        }
        

        // Prepare record for insertion
        unset($record['id']);
        unset($record['created_at']);
        unset($record['updated_at']);

        $record['date_started'] = date('Y-m-d H:i:s');

        // Build insert query
        $fields = implode(',', array_keys($record));
        $placeholders = str_repeat('?,', count($record) - 1) . '?';

        // print_r('fields = ' . $fields. '................');
        // print_r('placeholders = ' . $placeholders . '................');
        // print_r(json_encode(array_values($record)). '................');
        try {
            $stmt = $this->execute_query("INSERT INTO $to_table ($fields) VALUES ($placeholders)", array_values($record));
            $success = $stmt->affected_rows > 0;

            
            if ($success) {
                // echo ('success');
                error_log("Successfully copied record $record_id from $from_table to $to_table");
            } else {
                // echo ('not success');
            }
            
            return $success;
        } catch (Exception $e) {
            // echo ('exception' . $e->getMessage());
            error_log("Error copying record: " . $e->getMessage());
            return false;
        }
    }

    private function update_main_record($table, $id, $data)
    {
        if (empty($data) || !is_array($data)) {
            error_log("Invalid data provided for update");
            return false;
        }

        // Remove timestamps that shouldn't be updated
        unset($data['created_at']);
        $data['updated_at'] = date('Y-m-d H:i:s');

        $sets = implode(' = ?, ', array_keys($data)) . ' = ?';
        $params = array_merge(array_values($data), [$id]);

        try {
            $stmt = $this->execute_query("UPDATE $table SET $sets WHERE id = ?", $params);
            $success = $stmt->affected_rows > 0;
            
            if ($success) {
                error_log("Successfully updated record $id in $table");
            } else {
                error_log("No rows affected when updating record $id in $table");
            }
            
            return $success;
        } catch (Exception $e) {
            error_log("Error updating record: " . $e->getMessage());
            return false;
        }
    }

    private function delete_main_record($table, $id)
    {
        try {
            $stmt = $this->execute_query("DELETE FROM $table WHERE id = ?", [$id]);
            $success = $stmt->affected_rows > 0;
            
            if ($success) {
                error_log("Successfully deleted record $id from $table");
            } else {
                error_log("No rows affected when deleting record $id from $table");
            }
            
            return $success;
        } catch (Exception $e) {
            error_log("Error deleting record: " . $e->getMessage());
            return false;
        }
    }
}
?>
