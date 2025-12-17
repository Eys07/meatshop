<?php
// includes/user_activity_functions.php

/**
 * Log user activity
 * 
 * @param PDO $pdo Database connection
 * @param int $user_id User ID
 * @param string $action Action performed (e.g., 'login', 'add_user', 'update_product')
 * @param string $module Module name (e.g., 'users', 'inventory', 'sales')
 * @param string $details Additional details
 * @param array $extra_data Additional data in array format (will be converted to JSON)
 * @return bool True on success, false on failure
 */
function logUserActivity($pdo, $user_id, $action, $module, $details = '', $extra_data = []) {
    try {
        // Check if user_activity table exists
        $table_exists = $pdo->query("SHOW TABLES LIKE 'user_activity'")->fetch();
        if (!$table_exists) {
            return false;
        }
        
        // Get user info
        $stmt = $pdo->prepare("SELECT username, role FROM users WHERE id = ?");
        $stmt->execute([$user_id]);
        $user = $stmt->fetch();
        
        if (!$user) {
            return false;
        }
        
        // Get client info
        $ip_address = $_SERVER['REMOTE_ADDR'] ?? '';
        $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
        $request_url = $_SERVER['REQUEST_URI'] ?? '';
        $http_method = $_SERVER['REQUEST_METHOD'] ?? '';
        
        // Prepare details JSON
        $details_json = null;
        if (!empty($extra_data)) {
            $details_json = json_encode($extra_data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        
        // Determine action type
        $action_type = determineActionType($action);
        
        // Insert log
        $insert_stmt = $pdo->prepare("
            INSERT INTO user_activity 
            (user_id, username, user_role, action_type, module, action_description, details, 
             ip_address, user_agent, request_url, http_method, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        
        return $insert_stmt->execute([
            $user_id,
            $user['username'],
            $user['role'],
            $action_type,
            $module,
            $details,
            $details_json,
            $ip_address,
            $user_agent,
            $request_url,
            $http_method
        ]);
        
    } catch (PDOException $e) {
        // Log to error log instead of showing to user
        error_log("Failed to log user activity: " . $e->getMessage());
        return false;
    }
}

/**
 * Determine action type from action
 */
function determineActionType($action) {
    $login_actions = ['login', 'logout', 'login_failed'];
    $create_actions = ['add', 'create', 'insert', 'register'];
    $update_actions = ['update', 'edit', 'modify', 'change'];
    $delete_actions = ['delete', 'remove', 'archive'];
    $view_actions = ['view', 'read', 'list', 'export', 'print'];
    
    if (in_array($action, $login_actions)) return 'login';
    if (in_array($action, $create_actions)) return 'create';
    if (in_array($action, $update_actions)) return 'update';
    if (in_array($action, $delete_actions)) return 'delete';
    if (in_array($action, $view_actions)) return 'view';
    
    return 'view'; // default
}

/**
 * Get user activity logs with pagination
 */
function getUserActivityLogs($pdo, $limit = 50, $offset = 0, $filters = []) {
    try {
        // Check if table exists
        $table_exists = $pdo->query("SHOW TABLES LIKE 'user_activity'")->fetch();
        if (!$table_exists) {
            return [];
        }
        
        $query = "SELECT * FROM user_activity WHERE 1=1";
        $params = [];
        
        // Apply filters
        if (!empty($filters['user_id'])) {
            $query .= " AND user_id = ?";
            $params[] = $filters['user_id'];
        }
        
        if (!empty($filters['username'])) {
            $query .= " AND username LIKE ?";
            $params[] = "%" . $filters['username'] . "%";
        }
        
        if (!empty($filters['action_type'])) {
            $query .= " AND action_type = ?";
            $params[] = $filters['action_type'];
        }
        
        if (!empty($filters['module'])) {
            $query .= " AND module = ?";
            $params[] = $filters['module'];
        }
        
        if (!empty($filters['date_from'])) {
            $query .= " AND DATE(created_at) >= ?";
            $params[] = $filters['date_from'];
        }
        
        if (!empty($filters['date_to'])) {
            $query .= " AND DATE(created_at) <= ?";
            $params[] = $filters['date_to'];
        }
        
        if (!empty($filters['search'])) {
            $query .= " AND (action_description LIKE ? OR details LIKE ?)";
            $search_term = "%" . $filters['search'] . "%";
            $params[] = $search_term;
            $params[] = $search_term;
        }
        
        // Order and limit
        $query .= " ORDER BY created_at DESC LIMIT ? OFFSET ?";
        $params[] = $limit;
        $params[] = $offset;
        
        $stmt = $pdo->prepare($query);
        $stmt->execute($params);
        
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        error_log("Error getting user activity logs: " . $e->getMessage());
        return [];
    }
}

/**
 * Get activity statistics
 */
function getActivityStatistics($pdo, $days = 30) {
    try {
        // Check if table exists
        $table_exists = $pdo->query("SHOW TABLES LIKE 'user_activity'")->fetch();
        if (!$table_exists) {
            return [
                'total_activities' => 0,
                'by_role' => [],
                'by_action' => [],
                'top_users' => []
            ];
        }
        
        $stats = [];
        
        // Total activities in last X days
        $stmt = $pdo->prepare("
            SELECT COUNT(*) as total 
            FROM user_activity 
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)
        ");
        $stmt->execute([$days]);
        $stats['total_activities'] = $stmt->fetchColumn();
        
        // Activities by user role
        $stmt = $pdo->prepare("
            SELECT user_role, COUNT(*) as count 
            FROM user_activity 
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)
            GROUP BY user_role
            ORDER BY count DESC
        ");
        $stmt->execute([$days]);
        $stats['by_role'] = $stmt->fetchAll();
        
        // Activities by action type
        $stmt = $pdo->prepare("
            SELECT action_type, COUNT(*) as count 
            FROM user_activity 
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)
            GROUP BY action_type
            ORDER BY count DESC
        ");
        $stmt->execute([$days]);
        $stats['by_action'] = $stmt->fetchAll();
        
        // Most active users
        $stmt = $pdo->prepare("
            SELECT username, user_role, COUNT(*) as activity_count 
            FROM user_activity 
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)
            GROUP BY user_id, username, user_role
            ORDER BY activity_count DESC
            LIMIT 10
        ");
        $stmt->execute([$days]);
        $stats['top_users'] = $stmt->fetchAll();
        
        return $stats;
    } catch (PDOException $e) {
        error_log("Error getting activity statistics: " . $e->getMessage());
        return [
            'total_activities' => 0,
            'by_role' => [],
            'by_action' => [],
            'top_users' => []
        ];
    }
}

/**
 * Clean old activity logs (keep only last X days)
 */
function cleanupOldActivityLogs($pdo, $days_to_keep = 90) {
    try {
        $table_exists = $pdo->query("SHOW TABLES LIKE 'user_activity'")->fetch();
        if (!$table_exists) {
            return false;
        }
        
        $stmt = $pdo->prepare("
            DELETE FROM user_activity 
            WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)
        ");
        return $stmt->execute([$days_to_keep]);
    } catch (PDOException $e) {
        error_log("Failed to cleanup old activity logs: " . $e->getMessage());
        return false;
    }
}
?>