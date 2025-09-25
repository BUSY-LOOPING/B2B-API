<?php
require_once 'include/config/database.php';
require_once 'include/config/api_config.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-API-Key, Authorization');

//OPTIONS is an HTTP method browsers use for CORS preflight requests.
if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    exit(0); //If the incoming request is an OPTIONS request:The server immediately exits with status 200 OK.


}

define('ADMIN_API_KEY', 'admin-super-secret-key-2025');

$request_uri = $_SERVER['REQUEST_URI']; //REQUEST_URI: full URI after the domain name
$path = parse_url($request_uri, PHP_URL_PATH); // removes query strings, keeping only the path
$path = str_replace('/api', '', $path); //removes api prefix
$segments = explode('/', trim($path, '/')); // splits and trims the path into [] by '/'

$resource = $segments[0] ?? '';
$id = is_numeric($segments[1] ?? '') ? intval($segments[1]) : null;

if ($resource === 'admin') {
    authenticate_admin();
    handle_admin_routes($segments);
} elseif ($resource) {
    $company = authenticate_company();
    handle_api_routes($resource, $id, $company);
} else {
    api_404('No resource specified');
}

function authenticate_admin() {
    $api_key = get_api_key();
    
    if (!$api_key) {
        api_401('Admin API key required');
    }
    
    if ($api_key !== ADMIN_API_KEY) {
        api_401('Invalid admin API key');
    }
    
    session_start();
    $_SESSION['user_id'] = 1;
    $_SESSION['role_level'] = 1;
}

function authenticate_company() {
    $api_key = get_api_key();
    
    if (!$api_key) {
        api_401('Company API key required');
    }
    
    if ($api_key === ADMIN_API_KEY) {
        api_401('Admin API key cannot be used for company endpoints');
    }
    
    $conn = get_db_connection();
    $stmt = $conn->prepare("SELECT * FROM external_companies WHERE api_key = ? AND is_active = 1");
    $stmt->bind_param('s', $api_key);
    $stmt->execute();
    $result = $stmt->get_result();
    $company = $result->fetch_assoc();
    
    if (!$company) {
        api_401('Invalid API key');
    }
    
    return $company;
}

function get_api_key() {
    $headers = getallheaders();
    return $headers['X-API-Key'] ?? $headers['x-api-key'] ?? null;
}

function get_or_create_fake_company($prefix = 'test') {
    $conn = get_db_connection();
    
    $stmt = $conn->prepare("SELECT * FROM external_companies WHERE prefix = ?");
    $stmt->bind_param('s', $prefix);
    $stmt->execute();
    $result = $stmt->get_result();
    $company = $result->fetch_assoc();
    
    if ($company) {
        return $company;
    }
    
    $api_key = bin2hex(random_bytes(16));
    $name = ucfirst($prefix) . ' Company';
    $now = date('Y-m-d H:i:s');
    
    $stmt = $conn->prepare("INSERT INTO external_companies (name, api_key, prefix, is_active, created_at, updated_at) VALUES (?, ?, ?, 1, ?, ?)");
    $stmt->bind_param('sssss', $name, $api_key, $prefix, $now, $now);
    
    if ($stmt->execute()) {
        $company_id = $conn->insert_id;
        create_external_table($prefix);
        
        return [
            'id' => $company_id,
            'name' => $name,
            'prefix' => $prefix,
            'api_key' => $api_key,
            'is_active' => 1
        ];
    }
    
    return ['id' => 1, 'prefix' => $prefix, 'name' => $name];
}

function create_external_table($prefix) {
    $conn = get_db_connection();
    $table_name = $prefix . '_employee';
    
    $sql = "CREATE TABLE IF NOT EXISTS `$table_name` (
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
    
    $conn->query($sql);
}

function api_404($message = 'Endpoint not found') {
    http_response_code(404);
    echo json_encode([
        'error' => $message,
        'status' => 404,
        'timestamp' => date('c')
    ]);
    exit;
}

function api_401($message = 'Unauthorized') {
    http_response_code(401);
    echo json_encode([
        'error' => $message,
        'status' => 401,
        'timestamp' => date('c')
    ]);
    exit;
}

function handle_admin_routes($segments) {
    $action = $segments[1] ?? '';
    
    switch ($action) {
        case 'companies':
            require_once 'controllers/CompanyController.php';
            $controller = new CompanyController();
            $company_id = is_numeric($segments[2] ?? '') ? intval($segments[2]) : null;
            
            switch ($_SERVER['REQUEST_METHOD']) {
                case 'GET':
                    $controller->index();
                    break;
                case 'POST':
                    $controller->create();
                    break;
                case 'PUT':
                    if ($company_id) {
                        $controller->update_status($company_id);
                    } else {
                        api_404('Company ID required for update');
                    }
                    break;
                default:
                    api_404('Method not allowed for companies endpoint');
            }
            break;
            
        case 'approvals':
            require_once 'controllers/ApprovalController.php';
            $controller = new ApprovalController();
            $approval_id = is_numeric($segments[2] ?? '') ? intval($segments[2]) : null;
            $sub_action = $segments[3] ?? null;
            
            if (!$approval_id) {
                $controller->pending();
            } elseif ($sub_action === 'approve' && $_SERVER['REQUEST_METHOD'] == 'POST') {
                $controller->approve($approval_id);
            } elseif ($sub_action === 'reject' && $_SERVER['REQUEST_METHOD'] == 'POST') {
                $controller->reject($approval_id);
            } elseif (!$sub_action) {
                $controller->show($approval_id);
            } else {
                api_404('Invalid approval action');
            }
            break;
            
        default:
            api_404('Admin endpoint not found: ' . $action);
    }
}

function handle_api_routes($resource, $id, $company) {
    switch ($resource) {
        case 'employees':
            require_once 'controllers/EmployeeController.php';
            $controller = new EmployeeController($company);
            
            switch ($_SERVER['REQUEST_METHOD']) {
                case 'GET':
                    if ($id) {
                        $controller->show($id);
                    } else {
                        $controller->index();
                    }
                    break;
                case 'POST':
                    $controller->store();
                    break;
                case 'PUT':
                    if ($id) {
                        $controller->update($id);
                    } else {
                        api_404('Employee ID required for update');
                    }
                    break;
                case 'DELETE':
                    if ($id) {
                        $controller->destroy($id);
                    } else {
                        api_404('Employee ID required for delete');
                    }
                    break;
                default:
                    api_404('Method not allowed for employees endpoint');
            }
            break;
            
        case 'reference':
            require_once 'controllers/ReferenceController.php';
            $controller = new ReferenceController();
            $ref_type = $segments[1] ?? '';
            
            switch ($ref_type) {
                case 'departments':
                    $controller->departments();
                    break;
                case 'positions':
                    $controller->positions();
                    break;
                case 'roles':
                    $controller->roles();
                    break;
                case 'top_sizes':
                    $controller->top_sizes();
                    break;
                case 'genders':
                    $controller->genders();
                    break;
                case '':
                    $controller->index();
                    break;
                default:
                    api_404('Reference type not found: ' . $ref_type);
            }
            break;
            
        case 'test':
            echo json_encode([
                'message' => 'API is working',
                'method' => $_SERVER['REQUEST_METHOD'],
                'path' => $_SERVER['REQUEST_URI'],
                'company' => $company,
                'timestamp' => date('c')
            ]);
            break;
            
        default:
            api_404('Resource not found: ' . $resource);
    }
}
?>
