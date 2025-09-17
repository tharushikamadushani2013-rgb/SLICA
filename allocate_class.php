<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header("Location: ../auth/login.php");
    exit();
}
require_once '../config/db.php';
// Check and create enrollment_history table if it doesn't exist
try {
    $stmt = $pdo->query("DESCRIBE enrollment_history");
} catch (PDOException $e) {
    // Table doesn't exist, create it
    $pdo->exec("CREATE TABLE enrollment_history (
        id INT AUTO_INCREMENT PRIMARY KEY,
        enrollment_id INT NOT NULL,
        class_id INT NOT NULL,
        student_id INT NOT NULL,
        enrollment_date DATE NOT NULL,
        deallocation_date DATE NOT NULL,
        deallocated_by INT NOT NULL,
        allocated_user_id INT NOT NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        INDEX (enrollment_id),
        INDEX (class_id),
        INDEX (student_id)
    )");
}
// Check if enrollments table has required columns
try {
    $stmt = $pdo->query("DESCRIBE enrollments");
    $columns = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    // Add created_at if it doesn't exist
    if (!in_array('created_at', $columns)) {
        $pdo->exec("ALTER TABLE enrollments ADD COLUMN created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP");
    }
    
    // Add updated_at if it doesn't exist
    if (!in_array('updated_at', $columns)) {
        $pdo->exec("ALTER TABLE enrollments ADD COLUMN updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP");
    }
    
    // Add allocated_user_id if it doesn't exist
    if (!in_array('allocated_user_id', $columns)) {
        $pdo->exec("ALTER TABLE enrollments ADD COLUMN allocated_user_id INT NOT NULL");
    }
} catch (PDOException $e) {
    // Table might not exist, handle error
    $_SESSION['error'] = "Database error: " . $e->getMessage();
    header("Location: allocate_class.php");
    exit();
}
// Handle allocation
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['allocate'])) {
        $class_id = $_POST['class_id'];
        $student_ids = $_POST['students'] ?? [];
        
        if (!empty($student_ids)) {
            try {
                foreach ($student_ids as $student_id) {
                    // Check if already enrolled
                    $stmt = $pdo->prepare("SELECT id FROM enrollments WHERE class_id = ? AND student_id = ?");
                    $stmt->execute([$class_id, $student_id]);
                    
                    if (!$stmt->fetch()) {
                        // Enroll student with all tracking fields
                        $stmt = $pdo->prepare("INSERT INTO enrollments (class_id, student_id, enrollment_date, allocated_user_id, created_at, updated_at) VALUES (?, ?, CURDATE(), ?, NOW(), NOW())");
                        $stmt->execute([$class_id, $student_id, $_SESSION['user_id']]);
                    }
                }
                $_SESSION['success'] = "Students allocated successfully!";
            } catch (PDOException $e) {
                $error = "Error allocating students: " . $e->getMessage();
            }
        }
    } elseif (isset($_POST['deallocate'])) {
        $enrollment_ids = $_POST['enrollments'] ?? [];
        
        if (!empty($enrollment_ids)) {
            try {
                $pdo->beginTransaction();
                
                // Get current timestamp
                $current_time = date('Y-m-d H:i:s');
                
                // Process each enrollment
                foreach ($enrollment_ids as $enrollment_id) {
                    // Get enrollment details before deletion
                    $stmt = $pdo->prepare("SELECT e.*, c.name as class_name, s.first_name, s.last_name, s.student_number 
                                          FROM enrollments e 
                                          JOIN classes c ON e.class_id = c.id 
                                          JOIN students s ON e.student_id = s.id 
                                          WHERE e.id = ?");
                    $stmt->execute([$enrollment_id]);
                    $enrollment = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                    if ($enrollment) {
                        // Save to history table
                        $stmt = $pdo->prepare("INSERT INTO enrollment_history (
                            enrollment_id, class_id, student_id, enrollment_date, 
                            deallocation_date, deallocated_by, allocated_user_id, created_at, updated_at
                        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                        $stmt->execute([
                            $enrollment['id'],
                            $enrollment['class_id'],
                            $enrollment['student_id'],
                            $enrollment['enrollment_date'],
                            date('Y-m-d'), // Current date for deallocation_date
                            $_SESSION['user_id'], // Current admin who deallocated
                            $enrollment['allocated_user_id'], // Admin who originally allocated
                            $enrollment['created_at'],
                            $current_time
                        ]);
                        
                        // Delete from enrollments table
                        $stmt = $pdo->prepare("DELETE FROM enrollments WHERE id = ?");
                        $stmt->execute([$enrollment_id]);
                    }
                }
                
                $pdo->commit();
                $_SESSION['success'] = "Students deallocated successfully! Details saved to history.";
            } catch (PDOException $e) {
                $pdo->rollBack();
                $error = "Error deallocating students: " . $e->getMessage();
            }
        }
    }
    
    // Preserve search and filter parameters when redirecting
    $redirect_params = "class_id=" . ($_POST['class_id'] ?? '');
    if (!empty($_POST['class_search'])) {
        $redirect_params .= "&class_search=" . urlencode($_POST['class_search']);
    }
    if (!empty($_POST['type_filter'])) {
        $redirect_params .= "&type_filter=" . urlencode($_POST['type_filter']);
    }
    
    header("Location: allocate_class.php?" . $redirect_params);
    exit();
}
// Get class search and filter parameters
$class_search = isset($_GET['class_search']) ? trim($_GET['class_search']) : '';
$type_filter = isset($_GET['type_filter']) ? trim($_GET['type_filter']) : '';
// Build query for classes based on filters
$where_conditions = ["status IN ('active', 'upcoming')"];
$params = [];
if (!empty($class_search)) {
    $where_conditions[] = "(name LIKE ? OR teacher LIKE ? OR subject LIKE ?)";
    $search_param = "%$class_search%";
    $params = array_merge($params, [$search_param, $search_param, $search_param]);
}
if (!empty($type_filter)) {
    $where_conditions[] = "class_method = ?";
    $params[] = $type_filter;
}
$where_clause = implode(' AND ', $where_conditions);
// Get filtered classes
$stmt = $pdo->prepare("SELECT * FROM classes WHERE $where_clause ORDER BY name");
$stmt->execute($params);
$classes = $stmt->fetchAll();
// Get distinct class methods for filter dropdown
$class_methods = $pdo->query("SELECT DISTINCT class_method FROM classes WHERE class_method IS NOT NULL AND class_method != '' ORDER BY class_method")->fetchAll();
// Get selected class
$selected_class = null;
$enrolled_students = [];
$available_students = [];
if (isset($_GET['class_id'])) {
    $class_id = $_GET['class_id'];
    
    // Get selected class details
    $stmt = $pdo->prepare("SELECT * FROM classes WHERE id = ?");
    $stmt->execute([$class_id]);
    $selected_class = $stmt->fetch();
    
    if ($selected_class) {
        // Get enrolled students with allocation details
        $stmt = $pdo->prepare("SELECT e.id as enrollment_id, e.allocated_user_id, e.created_at, e.updated_at, s.* 
                               FROM enrollments e 
                               JOIN students s ON e.student_id = s.id 
                               WHERE e.class_id = ? ORDER BY s.last_name, s.first_name");
        $stmt->execute([$class_id]);
        $enrolled_students = $stmt->fetchAll();
        
        // Get available students (not enrolled in this class)
        $search = isset($_GET['search']) ? trim($_GET['search']) : '';
        $stream_filter = isset($_GET['stream_filter']) ? $_GET['stream_filter'] : '';
        
        $where_conditions = ["s.approved = 1", "s.id NOT IN (SELECT student_id FROM enrollments WHERE class_id = ?)"];
        $params = [$class_id];
        
        if (!empty($search)) {
            $where_conditions[] = "(s.first_name LIKE ? OR s.last_name LIKE ? OR s.email LIKE ?)";
            $search_param = "%$search%";
            $params = array_merge($params, [$search_param, $search_param, $search_param]);
        }
        
        if (!empty($stream_filter)) {
            $where_conditions[] = "s.stream = ?";
            $params[] = $stream_filter;
        }
        
        $where_clause = implode(' AND ', $where_conditions);
        
        $stmt = $pdo->prepare("SELECT s.* FROM students s WHERE $where_clause ORDER BY s.last_name, s.first_name");
        $stmt->execute($params);
        $available_students = $stmt->fetchAll();
    }
}
// Get distinct streams for filter dropdown
$streams = $pdo->query("SELECT DISTINCT stream FROM students WHERE stream IS NOT NULL AND stream != '' ORDER BY stream")->fetchAll();
// Get admin names for display
$admins = [];
$stmt = $pdo->query("SELECT id, username FROM users WHERE role = 'admin'");
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $admins[$row['id']] = $row['username'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Allocate Classes - Admin Panel</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        body {
            background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
            min-height: 100vh;
            color: #333;
        }
        .dashboard-container {
            display: flex;
            min-height: 100vh;
        }
        /* Sidebar Styles */
        .sidebar {
            width: 260px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 20px 0;
            position: fixed;
            height: 100vh;
            overflow-y: auto;
            z-index: 1000;
            box-shadow: 4px 0 15px rgba(0,0,0,0.1);
            transition: transform 0.3s ease;
        }
        .sidebar-header {
            padding: 0 20px 30px;
            text-align: center;
            border-bottom: 1px solid rgba(255,255,255,0.1);
        }
        .user-avatar {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            background: white;
            margin: 0 auto 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 36px;
            color: #667eea;
        }
        .sidebar-header h2 {
            font-size: 20px;
            font-weight: 600;
            margin-bottom: 5px;
        }
        .sidebar-header p {
            opacity: 0.9;
            font-size: 14px;
        }
        .nav-menu {
            list-style: none;
            padding: 20px 0;
        }
        .nav-item {
            margin-bottom: 5px;
        }
        .nav-link {
            display: flex;
            align-items: center;
            padding: 12px 20px;
            color: rgba(255,255,255,0.8);
            text-decoration: none;
            transition: all 0.3s ease;
        }
        .nav-link:hover {
            background: rgba(255,255,255,0.1);
            color: white;
        }
        .nav-link.active {
            background: rgba(255,255,255,0.2);
            color: white;
        }
        .nav-link i {
            width: 20px;
            margin-right: 15px;
        }
        /* Main Content */
        .main-content {
            flex: 1;
            margin-left: 260px;
            padding: 20px;
            transition: margin-left 0.3s ease;
        }
        
        /* Mobile Menu Toggle Button */
        .mobile-menu-toggle {
            display: none;
            position: fixed;
            top: 20px;
            left: 20px;
            z-index: 1001;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            border-radius: 50%;
            width: 50px;
            height: 50px;
            font-size: 20px;
            cursor: pointer;
            box-shadow: 0 4px 10px rgba(0,0,0,0.2);
            transition: all 0.3s ease;
        }
        .mobile-menu-toggle:hover {
            transform: scale(1.05);
        }
        
        .mobile-header {
            display: none;
            background: white;
            padding: 15px 20px;
            border-radius: 15px;
            margin-bottom: 20px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            justify-content: space-between;
            align-items: center;
        }
        .menu-toggle {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            border-radius: 10px;
            padding: 10px 15px;
            font-size: 16px;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
        }
        .menu-toggle:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.4);
        }
        
        .page-header {
            background: white;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 25px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
        }
        .page-title h1 {
            font-size: 28px;
            color: #333;
            margin-bottom: 5px;
        }
        .page-title p {
            color: #666;
            font-size: 16px;
        }
        
        .class-selector {
            background: white;
            padding: 20px;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            margin-bottom: 20px;
        }
        .section-header {
            display: flex;
            align-items: center;
            margin-bottom: 15px;
        }
        .section-icon {
            width: 36px;
            height: 36px;
            border-radius: 8px;
            background: rgba(102, 126, 234, 0.1);
            color: #667eea;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 12px;
            font-size: 16px;
        }
        .section-title {
            font-size: 18px;
            font-weight: 600;
            color: #333;
        }
        .class-selector select {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #e1e5eb;
            border-radius: 10px;
            font-size: 13px;
            background: #f8f9fa;
            cursor: pointer;
        }
        .class-selector select:focus {
            outline: none;
            border-color: #667eea;
            background: white;
            box-shadow: 0 0 0 4px rgba(102, 126, 234, 0.1);
        }
        .allocation-container {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }
        .allocation-panel {
            background: white;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
        }
        .panel-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }
        .panel-header h3 {
            font-size: 18px;
            color: #333;
            display: flex;
            align-items: center;
        }
        .panel-header h3 i {
            margin-right: 10px;
            color: #667eea;
        }
        .student-count {
            background: #667eea;
            color: white;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }
        .student-list {
            max-height: 400px;
            overflow-y: auto;
        }
        .student-item {
            display: flex;
            align-items: flex-start;
            padding: 12px;
            border: 1px solid #e0e0e0;
            border-radius: 10px;
            margin-bottom: 10px;
            transition: all 0.3s ease;
        }
        .student-item:hover {
            background: #f8f9fa;
            border-color: #667eea;
        }
        .student-checkbox {
            margin-right: 12px;
            margin-top: 4px;
        }
        .student-info {
            flex: 1;
        }
        .student-name {
            font-weight: 600;
            color: #333;
            margin-bottom: 3px;
            font-size: 16px;
        }
        .student-number {
            font-size: 14px;
            color: #667eea;
            margin-bottom: 3px;
            font-weight: 500;
        }
        .student-email {
            font-size: 14px;
            color: #666;
            margin-bottom: 5px;
        }
        .student-details {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-top: 5px;
        }
        .student-detail {
            font-size: 13px;
            color: #666;
            display: flex;
            align-items: center;
        }
        .student-detail i {
            margin-right: 5px;
            font-size: 12px;
            color: #667eea;
        }
        .student-stream {
            display: inline-block;
            padding: 2px 8px;
            border-radius: 10px;
            font-size: 12px;
            font-weight: 600;
            background: #e3f2fd;
            color: #0d47a1;
        }
        .student-subjects {
            font-size: 12px;
            color: #666;
            max-width: 100%;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .btn-allocate, .btn-deallocate {
            width: 100%;
            padding: 12px;
            border: none;
            border-radius: 10px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            margin-top: 15px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .btn-allocate {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }
        .btn-allocate:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(102, 126, 234, 0.3);
        }
        .btn-deallocate {
            background: #ff6b6b;
            color: white;
        }
        .btn-deallocate:hover {
            background: #ff5252;
        }
        .btn-allocate i, .btn-deallocate i {
            margin-right: 8px;
        }
        .class-info {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 20px;
            border-radius: 15px;
            margin-bottom: 20px;
        }
        .class-info h3 {
            font-size: 20px;
            margin-bottom: 15px;
        }
        .class-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
            font-size: 14px;
        }
        .meta-item {
            display: flex;
            align-items: center;
        }
        .meta-item i {
            margin-right: 8px;
            width: 16px;
            text-align: center;
        }
        .success-message {
            background: #d4edda;
            color: #155724;
            padding: 12px 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
        }
        .success-message i {
            margin-right: 10px;
        }
        .error-message {
            background: #ffe6e6;
            color: #d63031;
            padding: 12px 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
        }
        .error-message i {
            margin-right: 10px;
        }
        .empty-state {
            text-align: center;
            padding: 40px;
            color: #999;
        }
        .empty-state i {
            font-size: 48px;
            margin-bottom: 15px;
            color: #ddd;
        }
        .status-badge {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 600;
            margin-left: 8px;
            vertical-align: middle;
        }
        .status-active {
            background: rgba(255, 255, 255, 0.2);
        }
        .status-upcoming {
            background: rgba(255, 255, 255, 0.3);
        }
        /* Search and Filter */
        .search-filter-container {
            margin-bottom: 15px;
        }
        .search-filter-form {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }
        .search-input {
            flex: 2;
            padding: 8px 12px;
            border: 2px solid #e1e5eb;
            border-radius: 8px;
            font-size: 14px;
            transition: all 0.3s ease;
        }
        .filter-select {
            flex: 1;
            padding: 8px 12px;
            border: 2px solid #e1e5eb;
            border-radius: 8px;
            font-size: 14px;
            transition: all 0.3s ease;
        }
        .search-input:focus, .filter-select:focus {
            outline: none;
            border-color: #667eea;
            background: white;
            box-shadow: 0 0 0 4px rgba(102, 126, 234, 0.1);
        }
        .btn-search {
            padding: 8px 15px;
            background: #667eea;
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
        }
        .btn-search:hover {
            background: #5a67d8;
        }
        .btn-search i {
            margin-right: 5px;
        }
        .btn-reset {
            padding: 8px 15px;
            background: #e1e5eb;
            color: #666;
            border: none;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        .btn-reset:hover {
            background: #d1d5db;
        }
        .allocation-info {
            font-size: 12px;
            color: #666;
            margin-top: 5px;
        }
        .allocation-info i {
            margin-right: 5px;
            color: #667eea;
        }
        /* Class Filter Section */
        .class-filter-form {
            display: flex;
            gap: 10px;
            margin-bottom: 15px;
        }
        .filter-active {
            background-color: #e3f2fd;
            border-color: #667eea;
        }
        
        /* Media Queries */
        @media (max-width: 992px) {
            .page-title h1 {
                font-size: 24px;
            }
            .allocation-container {
                gap: 15px;
            }
        }
        
        @media (max-width: 768px) {
            .mobile-menu-toggle {
                display: flex;
                align-items: center;
                justify-content: center;
            }
            
            .sidebar {
                transform: translateX(-100%);
            }
            
            .sidebar.active {
                transform: translateX(0);
            }
            
            .main-content {
                margin-left: 0;
                padding: 70px 15px 20px;
            }
            
            .mobile-header {
                display: flex;
                margin-top: -42px;
            }
            
            .page-header {
                padding: 20px;
            }
            
            .class-selector {
                padding: 15px;
            }
            
            .allocation-container {
                grid-template-columns: 1fr;
            }
            
            .allocation-panel {
                padding: 20px;
            }
            
            .class-meta {
                flex-direction: column;
                gap: 8px;
            }
            
            .search-filter-form {
                flex-direction: column;
            }
            
            .class-filter-form {
                flex-direction: column;
            }
            
            .search-input, .filter-select {
                width: 100%;
            }
            
            .student-details {
                flex-direction: column;
                gap: 5px;
            }
        }
        
        @media (max-width: 480px) {
            .main-content {
                padding: 70px 10px 15px;
            }
            
            .page-header {
                padding: 15px;
            }
            
            .page-title h1 {
                font-size: 22px;
            }
            
            .class-selector {
                padding: 12px;
            }
            
            .section-title {
                font-size: 16px;
            }
            
            .allocation-panel {
                padding: 15px;
            }
            
            .panel-header {
                margin-bottom: 15px;
            }
            
            .panel-header h3 {
                font-size: 16px;
            }
            
            .student-item {
                padding: 10px;
            }
            
            .student-name {
                font-size: 15px;
            }
            
            .student-number, .student-email {
                font-size: 13px;
            }
            
            .btn-allocate, .btn-deallocate {
                padding: 10px;
                font-size: 13px;
            }
            
            .class-info {
                padding: 15px;
            }
            
            .class-info h3 {
                font-size: 18px;
            }
            
            .meta-item {
                font-size: 13px;
            }
        }
    </style>
</head>
<body>
    <div class="dashboard-container">
        
        <!-- Sidebar -->
        <?php require_once '../admin/admin_sidebar.php'; ?>
        
        <!-- Main Content -->
        <main class="main-content">
            <!-- Mobile Header -->
            <div class="mobile-header">
                <div class="welcome-text">
                    <h1>Allocate Classes</h1>
                </div>
                <button class="menu-toggle" id="menuToggle">
                    <i class="fas fa-bars"></i>
                </button>
            </div>
            
            <!-- Page Header -->
            <div class="page-header">
                <div class="page-title">
                    <h1>Allocate Classes</h1>
                    <p>Assign students to classes and manage enrollments</p>
                </div>
            </div>
            
            <?php if (isset($_SESSION['success'])): ?>
                <div class="success-message">
                    <i class="fas fa-check-circle"></i>
                    <span><?= $_SESSION['success'] ?></span>
                </div>
                <?php unset($_SESSION['success']); ?>
            <?php endif; ?>
            <?php if (isset($error)): ?>
                <div class="error-message">
                    <i class="fas fa-exclamation-circle"></i>
                    <span><?= $error ?></span>
                </div>
            <?php endif; ?>
            
            <!-- Class Selector -->
            <div class="class-selector">
                <div class="section-header">
                    <div class="section-icon">
                        <i class="fas fa-chalkboard"></i>
                    </div>
                    <h3 class="section-title">Select Class</h3>
                </div>
                
                <!-- Class Search and Filter -->
                <form method="GET" class="class-filter-form">
                    <input type="text" name="class_search" class="search-input" 
                           placeholder="Search classes by name, teacher, or subject..." 
                           value="<?= htmlspecialchars($class_search) ?>">
                    <select name="type_filter" class="filter-select <?= !empty($type_filter) ? 'filter-active' : '' ?>">
                        <option value="">--Select Type--</option>
                        <?php foreach ($class_methods as $method): ?>
                            <option value="<?= htmlspecialchars($method['class_method']) ?>" <?= $type_filter == $method['class_method'] ? 'selected' : '' ?>>
                                <?= ucfirst(htmlspecialchars($method['class_method'])) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="btn-search">
                        <i class="fas fa-search"></i>
                    </button>
                    <a href="allocate_class.php" class="btn-reset">
                        <i class="fas fa-redo"></i>
                    </a>
                </form>
                
                <form method="GET">
                    <input type="hidden" name="class_search" value="<?= htmlspecialchars($class_search) ?>">
                    <input type="hidden" name="type_filter" value="<?= htmlspecialchars($type_filter) ?>">
                    <select name="class_id" class="<?= !empty($type_filter) ? 'filter-active' : '' ?>" onchange="this.form.submit()">
                        <option value="">Choose a class...</option>
                        <?php foreach ($classes as $class): ?>
                            <option value="<?= $class['id'] ?>" <?= isset($_GET['class_id']) && $_GET['class_id'] == $class['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($class['name']) ?> - <?= htmlspecialchars($class['teacher']) ?>
                                (<?= ucfirst(htmlspecialchars($class['class_method'])) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </form>
            </div>
            
            <?php if ($selected_class): ?>
                <!-- Class Info -->
                <div class="class-info">
                    <h3>
                        <?= htmlspecialchars($selected_class['name']) ?>
                        <span class="status-badge status-<?= $selected_class['status'] ?>">
                            <?= ucfirst($selected_class['status']) ?>
                        </span>
                    </h3>
                    <div class="class-meta">
                        <div class="meta-item">
                            <i class="fas fa-user-tie"></i>
                            <?= htmlspecialchars($selected_class['teacher']) ?>
                        </div>
                        <div class="meta-item">
                            <i class="fas fa-flask"></i>
                            <?= htmlspecialchars($selected_class['subject']) ?>
                        </div>
                        <div class="meta-item">
                            <i class="fas fa-calendar-alt"></i>
                            <?= date('M d, Y', strtotime($selected_class['start_date'])) ?>
                        </div>
                        <?php if ($selected_class['class_time']): ?>
                            <div class="meta-item">
                                <i class="fas fa-clock"></i>
                                <?= date('h:i A', strtotime($selected_class['class_time'])) ?>
                            </div>
                        <?php endif; ?>
                        <?php if ($selected_class['class_fee']): ?>
                            <div class="meta-item">
                                <i class="fas fa-money-bill-wave"></i>
                                Rs.<?= number_format($selected_class['class_fee'], 2) ?>
                            </div>
                        <?php endif; ?>
                        <div class="meta-item">
                            <i class="fas fa-<?= $selected_class['class_method'] == 'online' ? 'globe' : 'building' ?>"></i>
                            <?= ucfirst($selected_class['class_method']) ?>
                        </div>
                    </div>
                </div>
                
                <!-- Allocation Container -->
                <div class="allocation-container">
                    <!-- Enrolled Students -->
                    <div class="allocation-panel">
                        <div class="panel-header">
                            <h3><i class="fas fa-user-check"></i> Enrolled Students</h3>
                            <span class="student-count"><?= count($enrolled_students) ?></span>
                        </div>
                        
                        <?php if (empty($enrolled_students)): ?>
                            <div class="empty-state">
                                <i class="fas fa-user-slash"></i>
                                <p>No students enrolled in this class</p>
                            </div>
                        <?php else: ?>
                            <form method="POST">
                                <input type="hidden" name="class_id" value="<?= $selected_class['id'] ?>">
                                <input type="hidden" name="class_search" value="<?= htmlspecialchars($class_search) ?>">
                                <input type="hidden" name="type_filter" value="<?= htmlspecialchars($type_filter) ?>">
                                <div class="student-list">
                                    <?php foreach ($enrolled_students as $student): ?>
                                        <div class="student-item">
                                            <input type="checkbox" name="enrollments[]" value="<?= $student['enrollment_id'] ?>" class="student-checkbox">
                                            <div class="student-info">
                                                <div class="student-name"><?= htmlspecialchars($student['first_name']) ?> <?= htmlspecialchars($student['last_name']) ?></div>
                                                <div class="student-number">ID: <?= htmlspecialchars($student['student_number']) ?></div>
                                                <div class="student-email"><?= htmlspecialchars($student['email']) ?></div>
                                                <div class="student-details">
                                                    <?php if ($student['phone']): ?>
                                                        <div class="student-detail">
                                                            <i class="fas fa-phone"></i>
                                                            <?= htmlspecialchars($student['phone']) ?>
                                                        </div>
                                                    <?php endif; ?>
                                                    <?php if ($student['stream']): ?>
                                                        <div class="student-detail">
                                                            <i class="fas fa-graduation-cap"></i>
                                                            <span class="student-stream"><?= htmlspecialchars($student['stream']) ?></span>
                                                        </div>
                                                    <?php endif; ?>
                                                    <?php if ($student['subjects']): ?>
                                                        <div class="student-detail">
                                                            <i class="fas fa-book"></i>
                                                            <span class="student-subjects"><?= htmlspecialchars($student['subjects']) ?></span>
                                                        </div>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="allocation-info">
                                                    <i class="fas fa-user-cog"></i>
                                                    Allocated by: <?= htmlspecialchars($admins[$student['allocated_user_id']] ?? 'Unknown') ?>
                                                    <i class="fas fa-calendar-alt"></i>
                                                    <?= date('M d, Y h:i A', strtotime($student['created_at'])) ?>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                <button type="submit" name="deallocate" class="btn-deallocate">
                                    <i class="fas fa-user-minus"></i> Deallocate Selected
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Available Students -->
                    <div class="allocation-panel">
                        <div class="panel-header">
                            <h3><i class="fas fa-user-plus"></i> Available Students</h3>
                            <span class="student-count"><?= count($available_students) ?></span>
                        </div>
                        
                        <!-- Search and Filter -->
                        <div class="search-filter-container">
                            <form method="GET" class="search-filter-form">
                                <input type="hidden" name="class_id" value="<?= $selected_class['id'] ?>">
                                <input type="hidden" name="class_search" value="<?= htmlspecialchars($class_search) ?>">
                                <input type="hidden" name="type_filter" value="<?= htmlspecialchars($type_filter) ?>">
                                <input type="text" name="search" class="search-input" 
                                       placeholder="Search by name or email..." 
                                       value="<?= isset($_GET['search']) ? htmlspecialchars($_GET['search']) : '' ?>">
                                <select name="stream_filter" class="filter-select">
                                    <option value="">All Streams</option>
                                    <?php foreach ($streams as $stream): ?>
                                        <option value="<?= $stream['stream'] ?>" <?= isset($_GET['stream_filter']) && $_GET['stream_filter'] == $stream['stream'] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($stream['stream']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="submit" class="btn-search">
                                    <i class="fas fa-search"></i>
                                </button>
                                <a href="?class_id=<?= $selected_class['id'] ?>&class_search=<?= urlencode($class_search) ?>&type_filter=<?= urlencode($type_filter) ?>" class="btn-reset">
                                    <i class="fas fa-redo"></i>
                                </a>
                            </form>
                        </div>
                        
                        <?php if (empty($available_students)): ?>
                            <div class="empty-state">
                                <i class="fas fa-users"></i>
                                <p><?= isset($_GET['search']) || isset($_GET['stream_filter']) ? 'No students found matching your search criteria.' : 'All students are enrolled in this class' ?></p>
                            </div>
                        <?php else: ?>
                            <form method="POST">
                                <input type="hidden" name="class_id" value="<?= $selected_class['id'] ?>">
                                <input type="hidden" name="class_search" value="<?= htmlspecialchars($class_search) ?>">
                                <input type="hidden" name="type_filter" value="<?= htmlspecialchars($type_filter) ?>">
                                <div class="student-list">
                                    <?php foreach ($available_students as $student): ?>
                                        <div class="student-item">
                                            <input type="checkbox" name="students[]" value="<?= $student['id'] ?>" class="student-checkbox">
                                            <div class="student-info">
                                                <div class="student-name"><?= htmlspecialchars($student['first_name']) ?> <?= htmlspecialchars($student['last_name']) ?></div>
                                                <div class="student-number">ID: <?= htmlspecialchars($student['student_number']) ?></div>
                                                <div class="student-email"><?= htmlspecialchars($student['email']) ?></div>
                                                <div class="student-details">
                                                    <?php if ($student['phone']): ?>
                                                        <div class="student-detail">
                                                            <i class="fas fa-phone"></i>
                                                            <?= htmlspecialchars($student['phone']) ?>
                                                        </div>
                                                    <?php endif; ?>
                                                    <?php if ($student['stream']): ?>
                                                        <div class="student-detail">
                                                            <i class="fas fa-graduation-cap"></i>
                                                            <span class="student-stream"><?= htmlspecialchars($student['stream']) ?></span>
                                                        </div>
                                                    <?php endif; ?>
                                                    <?php if ($student['subjects']): ?>
                                                        <div class="student-detail">
                                                            <i class="fas fa-book"></i>
                                                            <span class="student-subjects"><?= htmlspecialchars($student['subjects']) ?></span>
                                                        </div>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                <button type="submit" name="allocate" class="btn-allocate">
                                    <i class="fas fa-user-plus"></i> Allocate Selected
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </main>
    </div>
    
    <script>
        // Mobile menu toggle
        document.addEventListener('DOMContentLoaded', function() {
            const mobileMenuToggle = document.getElementById('mobileMenuToggle');
            const menuToggle = document.getElementById('menuToggle');
            const sidebar = document.querySelector('.sidebar');
            
            // Function to toggle sidebar
            function toggleSidebar() {
                sidebar.classList.toggle('active');
            }
            
            // Add event listeners to both toggle buttons
            if (mobileMenuToggle) {
                mobileMenuToggle.addEventListener('click', toggleSidebar);
            }
            
            if (menuToggle) {
                menuToggle.addEventListener('click', toggleSidebar);
            }
            
            // Close sidebar when clicking outside on mobile
            document.addEventListener('click', function(event) {
                const isClickInsideSidebar = sidebar.contains(event.target);
                const isClickOnToggle = (mobileMenuToggle && mobileMenuToggle.contains(event.target)) || 
                                       (menuToggle && menuToggle.contains(event.target));
                
                if (!isClickInsideSidebar && !isClickOnToggle && sidebar.classList.contains('active')) {
                    sidebar.classList.remove('active');
                }
            });
        });
    </script>
</body>
</html>