<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header("Location: ../auth/login.php");
    exit();
}
require_once '../config/db.php';
// Function to capitalize first letter of each word
function capitalizeWords($string) {
    return ucwords(strtolower(trim($string)));
}
// Function to capitalize first letter only
function capitalizeFirstLetter($string) {
    return ucfirst(strtolower(trim($string)));
}
// Check and add missing columns if they don't exist
try {
    $stmt = $pdo->query("DESCRIBE classes");
    $columns = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    if (!in_array('class_method', $columns)) {
        $pdo->exec("ALTER TABLE classes ADD COLUMN class_method ENUM('physical', 'online') NOT NULL DEFAULT 'physical'");
    }
    
    if (!in_array('class_time', $columns)) {
        $pdo->exec("ALTER TABLE classes ADD COLUMN class_time TIME NULL");
    }
    
    if (!in_array('class_fee', $columns)) {
        $pdo->exec("ALTER TABLE classes ADD COLUMN class_fee DECIMAL(10,2) NULL");
    }
    
    // Add new column for fee payment method
    if (!in_array('fee_payment_method', $columns)) {
        $pdo->exec("ALTER TABLE classes ADD COLUMN fee_payment_method ENUM('monthly', 'one_time') NOT NULL DEFAULT 'one_time'");
    }
    
    // Add new column for class days
    if (!in_array('class_days', $columns)) {
        $pdo->exec("ALTER TABLE classes ADD COLUMN class_days VARCHAR(100) NULL");
    }
    
    // Add required columns for tracking
    if (!in_array('created_at', $columns)) {
        $pdo->exec("ALTER TABLE classes ADD COLUMN created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP");
    }
    
    if (!in_array('created_by', $columns)) {
        $pdo->exec("ALTER TABLE classes ADD COLUMN created_by INT NOT NULL");
    }
    
    if (!in_array('updated_at', $columns)) {
        $pdo->exec("ALTER TABLE classes ADD COLUMN updated_at DATETIME NULL");
    }
    
    if (!in_array('updated_by', $columns)) {
        $pdo->exec("ALTER TABLE classes ADD COLUMN updated_by INT NULL");
    }
} catch (PDOException $e) {
    die("Database schema error: " . $e->getMessage());
}
// Create classes_history table if it doesn't exist
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS classes_history (
        id INT AUTO_INCREMENT PRIMARY KEY,
        class_id INT NOT NULL,
        name VARCHAR(100) NOT NULL,
        description TEXT,
        teacher VARCHAR(100) NOT NULL,
        subject VARCHAR(100) NOT NULL,
        status ENUM('active', 'inactive', 'upcoming') NOT NULL,
        start_date DATE NOT NULL,
        class_method ENUM('physical', 'online') NOT NULL DEFAULT 'physical',
        class_time TIME NULL,
        class_fee DECIMAL(10,2) NULL,
        fee_payment_method ENUM('monthly', 'one_time') NOT NULL DEFAULT 'one_time',
        class_days VARCHAR(100) NULL,
        created_at DATETIME NOT NULL,
        created_by INT NOT NULL,
        updated_at DATETIME NULL,
        updated_by INT NULL,
        changed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        changed_user_id INT NOT NULL,
        change_type ENUM('create', 'edit', 'delete') NOT NULL,
        FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE,
        FOREIGN KEY (created_by) REFERENCES users(id),
        FOREIGN KEY (updated_by) REFERENCES users(id),
        FOREIGN KEY (changed_user_id) REFERENCES users(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
} catch (PDOException $e) {
    die("Error creating classes_history table: " . $e->getMessage());
}
// Handle form submission for both create and update
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $id = $_POST['id'] ?? null;
    
    // Apply validation and formatting to input fields
    $name = capitalizeWords($_POST['name']);
    $description = capitalizeFirstLetter($_POST['description']);
    $teacher = capitalizeWords($_POST['teacher']);
    $subject = capitalizeWords($_POST['subject']);
    $status = $_POST['status'];
    $start_date = $_POST['start_date'];
    $class_method = $_POST['class_method'] ?? 'physical';
    $class_time = $_POST['class_time'] ?? null;
    $class_fee = $_POST['class_fee'] ?? null;
    $fee_payment_method = $_POST['fee_payment_method'] ?? 'one_time';
    
    // Handle class days
    $class_days = isset($_POST['class_days']) ? implode(',', $_POST['class_days']) : null;
    
    try {
        if ($id) {
            // Get current record before updating
            $stmt = $pdo->prepare("SELECT * FROM classes WHERE id = ?");
            $stmt->execute([$id]);
            $current_record = $stmt->fetch(PDO::FETCH_ASSOC);
            
            // Save current record to history table
            $stmt = $pdo->prepare("
                INSERT INTO classes_history 
                (class_id, name, description, teacher, subject, status, start_date, class_method, class_time, class_fee, fee_payment_method, class_days, created_at, created_by, updated_at, updated_by, changed_user_id, change_type)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'edit')
            ");
            $stmt->execute([
                $current_record['id'],
                $current_record['name'],
                $current_record['description'],
                $current_record['teacher'],
                $current_record['subject'],
                $current_record['status'],
                $current_record['start_date'],
                $current_record['class_method'],
                $current_record['class_time'],
                $current_record['class_fee'],
                $current_record['fee_payment_method'],
                $current_record['class_days'],
                $current_record['created_at'],
                $current_record['created_by'],
                $current_record['updated_at'],
                $current_record['updated_by'],
                $_SESSION['user_id']
            ]);
            
            // Update existing class
            $stmt = $pdo->prepare("UPDATE classes SET name = ?, description = ?, teacher = ?, subject = ?, status = ?, start_date = ?, class_method = ?, class_time = ?, class_fee = ?, fee_payment_method = ?, class_days = ?, updated_at = NOW(), updated_by = ? WHERE id = ?");
            $stmt->execute([$name, $description, $teacher, $subject, $status, $start_date, $class_method, $class_time, $class_fee, $fee_payment_method, $class_days, $_SESSION['user_id'], $id]);
            $_SESSION['success'] = "Class updated successfully!";
        } else {
            // Create new class
            $stmt = $pdo->prepare("INSERT INTO classes (name, description, teacher, subject, status, start_date, class_method, class_time, class_fee, fee_payment_method, class_days, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$name, $description, $teacher, $subject, $status, $start_date, $class_method, $class_time, $class_fee, $fee_payment_method, $class_days, $_SESSION['user_id']]);
            $new_class_id = $pdo->lastInsertId();
            
            // Save new record to history table
            $stmt = $pdo->prepare("
                INSERT INTO classes_history 
                (class_id, name, description, teacher, subject, status, start_date, class_method, class_time, class_fee, fee_payment_method, class_days, created_at, created_by, changed_user_id, change_type)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, ?, 'create')
            ");
            $stmt->execute([
                $new_class_id,
                $name,
                $description,
                $teacher,
                $subject,
                $status,
                $start_date,
                $class_method,
                $class_time,
                $class_fee,
                $fee_payment_method,
                $class_days,
                $_SESSION['user_id'],
                $_SESSION['user_id']
            ]);
            
            $_SESSION['success'] = "Class created successfully!";
        }
        header("Location: create_class.php");
        exit();
    } catch (PDOException $e) {
        $error = "Error: " . $e->getMessage();
    }
}
// Handle delete request
if (isset($_GET['delete'])) {
    $id = $_GET['delete'];
    
    try {
        // Check if class has enrollments
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM enrollments WHERE class_id = ?");
        $stmt->execute([$id]);
        $enrollmentCount = $stmt->fetchColumn();
        
        if ($enrollmentCount > 0) {
            $_SESSION['error'] = "Cannot delete this class because it has student enrollments.";
            header("Location: create_class.php");
            exit();
        }
        
        // Get current record before deleting
        $stmt = $pdo->prepare("SELECT * FROM classes WHERE id = ?");
        $stmt->execute([$id]);
        $current_record = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // Save record to history table before deletion
        $stmt = $pdo->prepare("
            INSERT INTO classes_history 
            (class_id, name, description, teacher, subject, status, start_date, class_method, class_time, class_fee, fee_payment_method, class_days, created_at, created_by, updated_at, updated_by, changed_user_id, change_type)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'delete')
        ");
        $stmt->execute([
            $current_record['id'],
            $current_record['name'],
            $current_record['description'],
            $current_record['teacher'],
            $current_record['subject'],
            $current_record['status'],
            $current_record['start_date'],
            $current_record['class_method'],
            $current_record['class_time'],
            $current_record['class_fee'],
            $current_record['fee_payment_method'],
            $current_record['class_days'],
            $current_record['created_at'],
            $current_record['created_by'],
            $current_record['updated_at'],
            $current_record['updated_by'],
            $_SESSION['user_id']
        ]);
        
        // Delete the class
        $stmt = $pdo->prepare("DELETE FROM classes WHERE id = ?");
        $stmt->execute([$id]);
        $_SESSION['success'] = "Class deleted successfully!";
        header("Location: create_class.php");
        exit();
    } catch (PDOException $e) {
        $error = "Error deleting class: " . $e->getMessage();
    }
}
// Handle bulk delete
if (isset($_POST['bulk_delete']) && isset($_POST['selected_classes']) && !empty($_POST['selected_classes'])) {
    $ids = $_POST['selected_classes'];
    $deletedCount = 0;
    $skippedCount = 0;
    $skippedClasses = [];
    
    try {
        // Check each class for enrollments before deleting
        foreach ($ids as $id) {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM enrollments WHERE class_id = ?");
            $stmt->execute([$id]);
            $enrollmentCount = $stmt->fetchColumn();
            
            if ($enrollmentCount > 0) {
                // Get class name for error message
                $stmt = $pdo->prepare("SELECT name FROM classes WHERE id = ?");
                $stmt->execute([$id]);
                $className = $stmt->fetchColumn();
                $skippedClasses[] = $className;
                $skippedCount++;
                continue; // Skip this class
            }
            
            // Get current record before deleting
            $stmt = $pdo->prepare("SELECT * FROM classes WHERE id = ?");
            $stmt->execute([$id]);
            $current_record = $stmt->fetch(PDO::FETCH_ASSOC);
            
            // Save record to history table before deletion
            $stmt = $pdo->prepare("
                INSERT INTO classes_history 
                (class_id, name, description, teacher, subject, status, start_date, class_method, class_time, class_fee, fee_payment_method, class_days, created_at, created_by, updated_at, updated_by, changed_user_id, change_type)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'delete')
            ");
            $stmt->execute([
                $current_record['id'],
                $current_record['name'],
                $current_record['description'],
                $current_record['teacher'],
                $current_record['subject'],
                $current_record['status'],
                $current_record['start_date'],
                $current_record['class_method'],
                $current_record['class_time'],
                $current_record['class_fee'],
                $current_record['fee_payment_method'],
                $current_record['class_days'],
                $current_record['created_at'],
                $current_record['created_by'],
                $current_record['updated_at'],
                $current_record['updated_by'],
                $_SESSION['user_id']
            ]);
            
            // Delete the class
            $stmt = $pdo->prepare("DELETE FROM classes WHERE id = ?");
            $stmt->execute([$id]);
            $deletedCount++;
        }
        
        if ($deletedCount > 0) {
            $_SESSION['success'] = "$deletedCount classes deleted successfully!";
        }
        
        if ($skippedCount > 0) {
            $skippedList = implode(', ', $skippedClasses);
            $_SESSION['error'] = "$skippedCount classes could not be deleted because they have student enrollments: $skippedList";
        }
        
        header("Location: create_class.php");
        exit();
    } catch (PDOException $e) {
        $error = "Error deleting classes: " . $e->getMessage();
    }
}
// Handle edit request
$edit_class = null;
if (isset($_GET['edit'])) {
    $id = $_GET['edit'];
    $stmt = $pdo->prepare("SELECT * FROM classes WHERE id = ?");
    $stmt->execute([$id]);
    $edit_class = $stmt->fetch();
    
    // Parse class days for editing
    if ($edit_class && $edit_class['class_days']) {
        $edit_class['class_days_array'] = explode(',', $edit_class['class_days']);
    } else {
        $edit_class['class_days_array'] = [];
    }
}
// Search functionality
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$search_query = '';
$params = [];
if (!empty($search)) {
    $search_query = "WHERE name LIKE ? OR subject LIKE ? OR teacher LIKE ? OR description LIKE ?";
    $search_param = "%$search%";
    $params = [$search_param, $search_param, $search_param, $search_param];
}
// Pagination
$limit = 20; // Increased limit to show more classes
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $limit;
// Get total classes count for pagination
$count_sql = "SELECT COUNT(*) FROM classes $search_query";
$stmt = $pdo->prepare($count_sql);
$stmt->execute($params);
$total_classes = $stmt->fetchColumn();
$total_pages = ceil($total_classes / $limit);
// Get all classes with search and pagination
$sql = "SELECT * FROM classes $search_query ORDER BY start_date DESC LIMIT $limit OFFSET $offset";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$classes = $stmt->fetchAll();
// Check which classes have enrollments
$classEnrollments = [];
if (!empty($classes)) {
    $classIds = array_column($classes, 'id');
    $placeholders = implode(',', array_fill(0, count($classIds), '?'));
    $stmt = $pdo->prepare("SELECT class_id, COUNT(*) as enrollment_count FROM enrollments WHERE class_id IN ($placeholders) GROUP BY class_id");
    $stmt->execute($classIds);
    $enrollmentResults = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    
    // Create a lookup array for enrollment counts
    foreach ($classIds as $id) {
        $classEnrollments[$id] = isset($enrollmentResults[$id]) ? $enrollmentResults[$id] : 0;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Classes - Admin Panel</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .checkbox-group {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
        }
        .checkbox-item {
            display: flex;
            align-items: center;
        }
        .checkbox-item input {
            margin-right: 5px;
        }
        .checkbox-item label {
            margin: 0;
            font-weight: normal;
            text-transform: none;
            cursor: pointer;
            font-size: 12px;
        }
        .days-badge {
            display: inline-flex;
            flex-wrap: wrap;
            gap: 3px;
            margin-top: 3px;
        }
        .day-badge {
            background: #e3f2fd;
            color: #0d47a1;
            padding: 2px 5px;
            border-radius: 8px;
            font-size: 10px;
            font-weight: 600;
        }
        /* Required field asterisk style */
        .required {
            color: #ff4757;
            margin-left: 3px;
            font-weight: bold;
        }
        /* Class with enrollments style */
        .has-enrollments {
            border-left: 2px solid #ff9f43;
            background: rgba(255, 159, 67, 0.03);
        }
        .has-enrollments .class-title {
            color: #ff9f43;
        }
        .enrollment-badge {
            background: #ff9f43;
            color: white;
            padding: 2px 6px;
            border-radius: 10px;
            font-size: 10px;
            font-weight: 600;
            margin-left: 4px;
            display: inline-flex;
            align-items: center;
        }
        .enrollment-badge i {
            margin-right: 3px;
            font-size: 10px;
        }
        .btn-delete.disabled {
            background: #dfe6e9;
            color: #b2bec3;
            cursor: not-allowed;
        }
        .btn-delete.disabled:hover {
            background: #dfe6e9;
        }
        .delete-tooltip {
            position: relative;
            display: inline-block;
        }
        .delete-tooltip .tooltiptext {
            visibility: hidden;
            width: 160px;
            background-color: #ff9f43;
            color: white;
            text-align: center;
            border-radius: 6px;
            padding: 5px;
            position: absolute;
            z-index: 1;
            bottom: 100%;
            left: 50%;
            margin-left: -80px;
            opacity: 0;
            transition: opacity 0.3s;
            font-size: 11px;
        }
        .delete-tooltip:hover .tooltiptext {
            visibility: visible;
            opacity: 1;
        }
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        body {
            background: #f5f7fa;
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
        .sidebar-header i {
            font-size: 40px;
            margin-bottom: 10px;
        }
        .sidebar-header h2 {
            font-size: 20px;
            font-weight: 600;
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
            padding: 15px;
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
        .mobile-header h1 {
            font-size: 20px;
            color: #333;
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
        
        .top-bar {
            background: white;
            padding: 12px 20px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
        }
        .welcome-text h1 {
            font-size: 28px;
            color: #333;
            margin-bottom: 3px;
        }
        .welcome-text p {
            color: #666;
            font-size: 16px;
        }
        .btn-add {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 8px 15px;
            border: none;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
        }
        .btn-add:hover {
            transform: translateY(-1px);
            box-shadow: 0 3px 10px rgba(102, 126, 234, 0.3);
        }
        .btn-add i {
            margin-right: 6px;
        }
        .content-wrapper {
            display: grid;
            grid-template-columns: 1fr 380px;
            gap: 15px;
        }
        /* Classes List */
        .classes-list {
            background: white;
            padding: 15px;
            border-radius: 10px;
            box-shadow: 0 3px 10px rgba(0,0,0,0.05);
        }
        .classes-list h2 {
            font-size: 16px;
            color: #333;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
        }
        .classes-list h2 i {
            margin-right: 8px;
            color: #667eea;
        }
        /* Search Bar */
        .search-container {
            margin-bottom: 15px;
        }
        .search-form {
            display: flex;
            gap: 8px;
        }
        .search-input {
            flex: 1;
            padding: 8px 12px;
            border: 1px solid #e1e5eb;
            border-radius: 6px;
            font-size: 12px;
            transition: all 0.3s ease;
        }
        .search-input:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }
        .btn-search {
            padding: 8px 15px;
            background: #667eea;
            color: white;
            border: none;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        .btn-search:hover {
            background: #5a67d8;
        }
        /* Bulk Actions */
        .bulk-actions {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 10px;
        }
        .bulk-actions-left {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .select-all-container {
            display: flex;
            align-items: center;
            font-size: 12px;
        }
        .select-all-container input {
            margin-right: 5px;
        }
        .btn-bulk-delete {
            padding: 6px 10px;
            background: #ff6b6b;
            color: white;
            border: none;
            border-radius: 4px;
            font-size: 11px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            display: none;
        }
        .btn-bulk-delete:hover {
            background: #ff5252;
        }
        .btn-bulk-delete.show {
            display: inline-block;
        }
        .results-info {
            color: #666;
            font-size: 12px;
        }
        /* Very Small Class Item */
        .classes-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 10px;
        }
        .class-item {
            padding: 10px;
            border: 1px solid #e0e0e0;
            border-radius: 6px;
            transition: all 0.2s ease;
            position: relative;
            background: white;
            height: 120px;
            overflow: hidden;
        }
        .class-item:hover {
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
            transform: translateY(-2px);
        }
        .class-item.has-enrollments {
            border-left: 3px solid #ff9f43;
        }
        .class-checkbox {
            position: absolute;
            top: 8px;
            left: 8px;
            z-index: 2;
        }
        .class-content {
            height: 100%;
            display: flex;
            flex-direction: column;
            position: relative;
        }
        .class-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 5px;
            padding-left: 20px;
        }
        .class-title {
            font-size: 14px;
            font-weight: 600;
            color: #333;
            margin-bottom: 3px;
            line-height: 1.2;
            flex: 1;
            min-width: 0;
        }
        .class-title span {
            display: inline-block;
            max-width: 100%;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .class-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 5px;
            margin-bottom: 5px;
            padding-left: 20px;
            font-size: 11px;
        }
        .meta-item {
            display: flex;
            align-items: center;
            color: #666;
            background: rgba(102, 126, 234, 0.05);
            padding: 2px 6px;
            border-radius: 10px;
            font-size: 10px;
        }
        .meta-item i {
            margin-right: 3px;
            color: #667eea;
            font-size: 10px;
        }
        .class-description {
            color: #666;
            font-size: 10px;
            line-height: 1.3;
            overflow: hidden;
            text-overflow: ellipsis;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            margin-bottom: 5px;
            padding-left: 20px;
            flex: 1;
        }
        .class-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: auto;
            padding-left: 20px;
        }
        .class-badges {
            display: flex;
            flex-wrap: wrap;
            gap: 3px;
        }
        .class-actions {
            display: flex;
            gap: 5px;
        }
        .btn-edit, .btn-delete {
            padding: 4px 8px;
            border: none;
            border-radius: 4px;
            font-size: 10px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
        }
        .btn-edit {
            background: #ffc107;
            color: white;
        }
        .btn-edit:hover {
            background: #ffb300;
        }
        .btn-delete {
            background: #ff6b6b;
            color: white;
        }
        .btn-delete:hover {
            background: #ff5252;
        }
        .btn-edit i, .btn-delete i {
            font-size: 10px;
            margin-right: 3px;
        }
        .status-badge {
            padding: 2px 6px;
            border-radius: 10px;
            font-size: 9px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
        }
        .status-badge i {
            margin-right: 3px;
            font-size: 9px;
        }
        .status-active {
            background: #d4edda;
            color: #155724;
        }
        .status-inactive {
            background: #f8d7da;
            color: #721c24;
        }
        .status-upcoming {
            background: #fff3cd;
            color: #856404;
        }
        .method-badge {
            padding: 2px 6px;
            border-radius: 10px;
            font-size: 9px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
        }
        .method-badge i {
            margin-right: 3px;
            font-size: 9px;
        }
        .method-physical {
            background: #e3f2fd;
            color: #0d47a1;
        }
        .method-online {
            background: #f3e5f5;
            color: #4a148c;
        }
        .fee-method-badge {
            padding: 2px 6px;
            border-radius: 10px;
            font-size: 9px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
        }
        .fee-method-badge i {
            margin-right: 3px;
            font-size: 9px;
        }
        .fee-monthly {
            background: #e8f5e9;
            color: #2e7d32;
        }
        .fee-onetime {
            background: #fff8e1;
            color: #ff8f00;
        }
        /* Form Container */
        .form-container {
            background: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 3px 10px rgba(0,0,0,0.05);
            position: sticky;
            top: 15px;
        }
        .form-header {
            text-align: center;
            margin-bottom: 20px;
        }
        .form-header i {
            font-size: 36px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            margin-bottom: 10px;
        }
        .form-header h2 {
            font-size: 18px;
            color: #333;
            margin-bottom: 5px;
        }
        .form-header p {
            color: #666;
            font-size: 12px;
        }
        .form-group {
            margin-bottom: 15px;
        }
        .form-group label {
            display: flex;
            align-items: center;
            margin-bottom: 6px;
            color: #555;
            font-weight: 600;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .form-group input,
        .form-group textarea,
        .form-group select {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid #e1e5eb;
            border-radius: 6px;
            font-size: 12px;
            transition: all 0.3s ease;
            background: #f8f9fa;
        }
        .form-group input:focus,
        .form-group textarea:focus,
        .form-group select:focus {
            outline: none;
            border-color: #667eea;
            background: white;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }
        .form-group textarea {
            resize: vertical;
            min-height: 60px;
        }
        .radio-group {
            display: flex;
            gap: 10px;
            margin-top: 6px;
        }
        .radio-item {
            display: flex;
            align-items: center;
        }
        .radio-item input {
            margin-right: 6px;
            width: auto;
        }
        .radio-item label {
            margin: 0;
            font-weight: normal;
            text-transform: none;
            cursor: pointer;
            font-size: 12px;
        }
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }
        .btn-submit {
            width: 100%;
            padding: 10px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            margin-top: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .btn-submit:hover {
            transform: translateY(-1px);
            box-shadow: 0 6px 15px rgba(102, 126, 234, 0.3);
        }
        .btn-submit i {
            margin-right: 6px;
        }
        .btn-cancel {
            width: 100%;
            padding: 10px;
            background: #e1e5eb;
            color: #666;
            border: none;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            margin-top: 8px;
            text-decoration: none;
            text-align: center;
            display: block;
        }
        .btn-cancel:hover {
            background: #d1d5db;
        }
        .success-message {
            background: #d4edda;
            color: #155724;
            padding: 10px 15px;
            border-radius: 8px;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            font-size: 12px;
        }
        .success-message i {
            margin-right: 8px;
        }
        .error-message {
            background: #ffe6e6;
            color: #d63031;
            padding: 10px 15px;
            border-radius: 8px;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            font-size: 12px;
        }
        .error-message i {
            margin-right: 8px;
        }
        .empty-state {
            text-align: center;
            padding: 30px;
            color: #999;
        }
        .empty-state i {
            font-size: 36px;
            margin-bottom: 10px;
            color: #ddd;
        }
        .empty-state p {
            font-size: 14px;
        }
        /* Pagination */
        .pagination {
            display: flex;
            justify-content: center;
            margin-top: 15px;
            gap: 3px;
        }
        .page-item {
            display: inline-block;
        }
        .page-link {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 32px;
            height: 32px;
            border-radius: 6px;
            background: #f8f9fa;
            color: #667eea;
            text-decoration: none;
            font-weight: 600;
            font-size: 12px;
            transition: all 0.3s ease;
        }
        .page-link:hover {
            background: #e9ecef;
        }
        .page-link.active {
            background: #667eea;
            color: white;
        }
        .page-link.disabled {
            color: #adb5bd;
            pointer-events: none;
        }
        
        /* Media Queries */
        @media (max-width: 1024px) {
            .content-wrapper {
                grid-template-columns: 1fr;
            }
            .form-container {
                position: static;
            }
            .classes-grid {
                grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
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
            
            .top-bar {
                flex-direction: column;
                align-items: flex-start;
                gap: 15px;
            }
            
            .btn-add {
                width: 100%;
                justify-content: center;
            }
            
            .classes-grid {
                grid-template-columns: 1fr;
            }
            
            .class-item {
                height: auto;
                min-height: 100px;
            }
            
            .radio-group {
                flex-direction: column;
                gap: 6px;
            }
            
            .search-form {
                flex-direction: column;
            }
            
            .bulk-actions {
                flex-direction: column;
                align-items: flex-start;
                gap: 8px;
            }
            
            .form-row {
                grid-template-columns: 1fr;
            }
            
            .checkbox-group {
                flex-direction: column;
                gap: 6px;
            }
        }
        
        @media (max-width: 480px) {
            .main-content {
                padding: 70px 10px 15px;
            }
            
            .classes-list, .form-container {
                padding: 15px;
            }
            
            .class-item {
                padding: 12px;
            }
            
            .form-header h2 {
                font-size: 16px;
            }
            
            .form-header i {
                font-size: 30px;
            }
            
            .class-title {
                font-size: 13px;
            }
            
            .class-meta {
                font-size: 10px;
            }
            
            .class-description {
                font-size: 9px;
            }
            
            .status-badge, .method-badge, .fee-method-badge {
                font-size: 8px;
            }
            
            .btn-edit, .btn-delete {
                padding: 3px 6px;
                font-size: 9px;
            }
        }
    </style>
</head>
<body>
    <div class="dashboard-container">
        
        <!-- Sidebar -->
        <?PHP require_once '../admin/admin_sidebar.php'; ?>
        
        <!-- Main Content -->
        <main class="main-content">
            <!-- Mobile Header -->
            <div class="mobile-header">
                <h1>Manage Classes</h1>
                <button class="menu-toggle" id="menuToggle">
                    <i class="fas fa-bars"></i>
                </button>
            </div>
            
            <!-- Top Bar -->
            <div class="top-bar">
                <div class="welcome-text">
                    <h1>Manage Classes</h1>
                    <p>View, edit, and manage all classes</p>
                </div>
                <a href="?edit=new" class="btn-add">
                    <i class="fas fa-plus"></i> Add New Class
                </a>
            </div>
            
            <?php if (isset($_SESSION['success'])): ?>
                <div class="success-message">
                    <i class="fas fa-check-circle"></i>
                    <span><?= $_SESSION['success'] ?></span>
                </div>
                <?php unset($_SESSION['success']); ?>
            <?php endif; ?>
            
            <?php if (isset($_SESSION['error'])): ?>
                <div class="error-message">
                    <i class="fas fa-exclamation-circle"></i>
                    <span><?= $_SESSION['error'] ?></span>
                </div>
                <?php unset($_SESSION['error']); ?>
            <?php endif; ?>
            
            <?php if (isset($error)): ?>
                <div class="error-message">
                    <i class="fas fa-exclamation-circle"></i>
                    <span><?= $error ?></span>
                </div>
            <?php endif; ?>
            
            <div class="content-wrapper">
                <!-- Classes List -->
                <div class="classes-list">
                    <h2><i class="fas fa-list"></i> All Classes</h2>
                    
                    <!-- Search Bar -->
                    <div class="search-container">
                        <form method="GET" class="search-form">
                            <input type="text" name="search" class="search-input" 
                                   placeholder="Search classes by name, subject, teacher..." 
                                   value="<?= htmlspecialchars($search) ?>">
                            <button type="submit" class="btn-search">
                                <i class="fas fa-search"></i> Search
                            </button>
                        </form>
                    </div>
                    
                    <?php if (empty($classes)): ?>
                        <div class="empty-state">
                            <i class="fas fa-chalkboard"></i>
                            <p><?= !empty($search) ? 'No classes found matching your search.' : 'No classes found. Create your first class!' ?></p>
                        </div>
                    <?php else: ?>
                        <!-- Bulk Actions -->
                        <form method="POST" id="bulkForm">
                            <div class="bulk-actions">
                                <div class="bulk-actions-left">
                                    <div class="select-all-container">
                                        <input type="checkbox" id="selectAll">
                                        <label for="selectAll">Select All</label>
                                    </div>
                                    <button type="submit" name="bulk_delete" class="btn-bulk-delete" id="bulkDeleteBtn">
                                        <i class="fas fa-trash"></i> Delete Selected
                                    </button>
                                </div>
                                <div class="results-info">
                                    Showing <?= count($classes) ?> of <?= $total_classes ?> classes
                                </div>
                            </div>
                            
                            <!-- Classes Grid -->
                            <div class="classes-grid">
                                <?php foreach ($classes as $class): ?>
                                <?php 
                                $hasEnrollments = isset($classEnrollments[$class['id']]) && $classEnrollments[$class['id']] > 0;
                                $enrollmentCount = $hasEnrollments ? $classEnrollments[$class['id']] : 0;
                                ?>
                                <div class="class-item <?= $hasEnrollments ? 'has-enrollments' : '' ?>">
                                    <?php if (!$hasEnrollments): ?>
                                    <input type="checkbox" name="selected_classes[]" value="<?= $class['id'] ?>" class="class-checkbox">
                                    <?php endif; ?>
                                    <div class="class-content">
                                        <div class="class-header">
                                            <div class="class-title">
                                                <span><?= htmlspecialchars($class['name']) ?></span>
                                            </div>
                                            <div class="class-actions">
                                                <a href="?edit=<?= $class['id'] ?>" class="btn-edit">
                                                    <i class="fas fa-edit"></i>
                                                </a>
                                                <?php if ($hasEnrollments): ?>
                                                    <div class="delete-tooltip">
                                                        <button class="btn-delete disabled" disabled>
                                                            <i class="fas fa-trash"></i>
                                                        </button>
                                                        <span class="tooltiptext">Cannot delete class with enrollments</span>
                                                    </div>
                                                <?php else: ?>
                                                    <a href="?delete=<?= $class['id'] ?>" class="btn-delete" onclick="return confirm('Are you sure you want to delete this class?')">
                                                        <i class="fas fa-trash"></i>
                                                    </a>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        
                                        <div class="class-meta">
                                            <div class="meta-item">
                                                <i class="fas fa-user-tie"></i>
                                                <?= htmlspecialchars(substr($class['teacher'], 0, 12)) ?><?= strlen($class['teacher']) > 12 ? '...' : '' ?>
                                            </div>
                                            <div class="meta-item">
                                                <i class="fas fa-flask"></i>
                                                <?= htmlspecialchars(substr($class['subject'], 0, 10)) ?><?= strlen($class['subject']) > 10 ? '...' : '' ?>
                                            </div>
                                        </div>
                                        
                                        <?php if ($class['description']): ?>
                                        <div class="class-description">
                                            <?= htmlspecialchars(substr($class['description'], 0, 60)) ?><?= strlen($class['description']) > 60 ? '...' : '' ?>
                                        </div>
                                        <?php endif; ?>
                                        
                                        <div class="class-footer">
                                            <div class="class-badges">
                                                <span class="status-badge status-<?= $class['status'] ?>">
                                                    <i class="fas fa-<?= $class['status'] == 'active' ? 'check-circle' : ($class['status'] == 'inactive' ? 'times-circle' : 'clock') ?>"></i>
                                                    <?= ucfirst(substr($class['status'], 0, 3)) ?>
                                                </span>
                                                <span class="method-badge method-<?= $class['class_method'] ?>">
                                                    <i class="fas fa-<?= $class['class_method'] == 'online' ? 'globe' : 'building' ?>"></i>
                                                    <?= ucfirst(substr($class['class_method'], 0, 3)) ?>
                                                </span>
                                                <?php if ($class['class_fee']): ?>
                                                    <span class="fee-method-badge fee-<?= $class['fee_payment_method'] ?>">
                                                        <i class="fas fa-<?= $class['fee_payment_method'] == 'monthly' ? 'sync-alt' : 'money-bill-wave' ?>"></i>
                                                        <?= ucfirst(substr($class['fee_payment_method'], 0, 3)) ?>
                                                    </span>
                                                <?php endif; ?>
                                                <?php if ($hasEnrollments): ?>
                                                    <span class="enrollment-badge">
                                                        <i class="fas fa-users"></i> <?= $enrollmentCount ?>
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </form>
                        
                        <!-- Pagination -->
                        <?php if ($total_pages > 1): ?>
                            <div class="pagination">
                                <?php if ($page > 1): ?>
                                    <a href="?page=<?= $page - 1 ?><?= !empty($search) ? '&search=' . urlencode($search) : '' ?>" class="page-link">
                                        <i class="fas fa-chevron-left"></i>
                                    </a>
                                <?php else: ?>
                                    <span class="page-link disabled">
                                        <i class="fas fa-chevron-left"></i>
                                    </span>
                                <?php endif; ?>
                                
                                <?php 
                                $startPage = max(1, $page - 2);
                                $endPage = min($total_pages, $page + 2);
                                
                                if ($startPage > 1) {
                                    echo '<a href="?page=1' . (!empty($search) ? '&search=' . urlencode($search) : '') . '" class="page-link">1</a>';
                                    if ($startPage > 2) {
                                        echo '<span class="page-link disabled">...</span>';
                                    }
                                }
                                
                                for ($i = $startPage; $i <= $endPage; $i++): ?>
                                    <?php if ($i == $page): ?>
                                        <span class="page-link active"><?= $i ?></span>
                                    <?php else: ?>
                                        <a href="?page=<?= $i ?><?= !empty($search) ? '&search=' . urlencode($search) : '' ?>" class="page-link"><?= $i ?></a>
                                    <?php endif; ?>
                                <?php endfor; ?>
                                
                                if ($endPage < $total_pages) {
                                    if ($endPage < $total_pages - 1) {
                                        echo '<span class="page-link disabled">...</span>';
                                    }
                                    echo '<a href="?page=' . $total_pages . (!empty($search) ? '&search=' . urlencode($search) : '') . '" class="page-link">' . $total_pages . '</a>';
                                }
                                ?>
                                
                                <?php if ($page < $total_pages): ?>
                                    <a href="?page=<?= $page + 1 ?><?= !empty($search) ? '&search=' . urlencode($search) : '' ?>" class="page-link">
                                        <i class="fas fa-chevron-right"></i>
                                    </a>
                                <?php else: ?>
                                    <span class="page-link disabled">
                                        <i class="fas fa-chevron-right"></i>
                                    </span>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
                
                <!-- Form Container -->
                <div class="form-container">
                    <div class="form-header">
                        <i class="fas fa-<?= $edit_class ? 'edit' : 'plus-circle' ?>"></i>
                        <h2><?= $edit_class ? 'Edit Class' : 'Add New Class' ?></h2>
                        <p><?= $edit_class ? 'Update class information' : 'Enter the details for the new class' ?></p>
                    </div>
                    <form method="POST" id="classForm">
                        <?php if ($edit_class): ?>
                            <input type="hidden" name="id" value="<?= $edit_class['id'] ?>">
                        <?php endif; ?>
                        <div class="form-group">
                            <label for="name">Class Name<span class="required">*</span></label>
                            <input type="text" id="name" name="name" 
                                   value="<?= $edit_class ? htmlspecialchars($edit_class['name']) : '' ?>" 
                                   placeholder="e.g. Web Development 101" required maxlength="100">
                        </div>
                        <div class="form-group">
                            <label for="subject">Subject<span class="required">*</span></label>
                            <input type="text" id="subject" name="subject" 
                                   value="<?= $edit_class ? htmlspecialchars($edit_class['subject']) : '' ?>" 
                                   placeholder="e.g. Computer Science" required maxlength="100">
                        </div>
                        <div class="form-group">
                            <label for="teacher">Teacher Name<span class="required">*</span></label>
                            <input type="text" id="teacher" name="teacher" 
                                   value="<?= $edit_class ? htmlspecialchars($edit_class['teacher']) : '' ?>" 
                                   placeholder="e.g. Dr. Sarah Johnson" required maxlength="100">
                        </div>
                        <div class="form-group">
                            <label>Class Method</label>
                            <div class="radio-group">
                                <div class="radio-item">
                                    <input type="radio" id="method_physical" name="class_method" value="physical" 
                                           <?= (!$edit_class || $edit_class['class_method'] == 'physical') ? 'checked' : '' ?>>
                                    <label for="method_physical">
                                        <i class="fas fa-building"></i> Physical
                                    </label>
                                </div>
                                <div class="radio-item">
                                    <input type="radio" id="method_online" name="class_method" value="online" 
                                           <?= ($edit_class && $edit_class['class_method'] == 'online') ? 'checked' : '' ?>>
                                    <label for="method_online">
                                        <i class="fas fa-globe"></i> Online
                                    </label>
                                </div>
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label for="start_date">Start Date<span class="required">*</span></label>
                                <input type="date" id="start_date" name="start_date" 
                                       value="<?= $edit_class ? $edit_class['start_date'] : '' ?>" required>
                            </div>
                            <div class="form-group">
                                <label for="class_time">Class Time</label>
                                <input type="time" id="class_time" name="class_time" 
                                       value="<?= $edit_class && $edit_class['class_time'] ? date('H:i', strtotime($edit_class['class_time'])) : '' ?>">
                            </div>
                        </div>
                        <div class="form-group">
                            <label>Class Days</label>
                            <div class="checkbox-group">
                                <div class="checkbox-item">
                                    <input type="checkbox" id="day_monday" name="class_days[]" value="Monday" 
                                           <?= $edit_class && in_array('Monday', $edit_class['class_days_array']) ? 'checked' : '' ?>>
                                    <label for="day_monday">Monday</label>
                                </div>
                                <div class="checkbox-item">
                                    <input type="checkbox" id="day_tuesday" name="class_days[]" value="Tuesday" 
                                           <?= $edit_class && in_array('Tuesday', $edit_class['class_days_array']) ? 'checked' : '' ?>>
                                    <label for="day_tuesday">Tuesday</label>
                                </div>
                                <div class="checkbox-item">
                                    <input type="checkbox" id="day_wednesday" name="class_days[]" value="Wednesday" 
                                           <?= $edit_class && in_array('Wednesday', $edit_class['class_days_array']) ? 'checked' : '' ?>>
                                    <label for="day_wednesday">Wednesday</label>
                                </div>
                                <div class="checkbox-item">
                                    <input type="checkbox" id="day_thursday" name="class_days[]" value="Thursday" 
                                           <?= $edit_class && in_array('Thursday', $edit_class['class_days_array']) ? 'checked' : '' ?>>
                                    <label for="day_thursday">Thursday</label>
                                </div>
                                <div class="checkbox-item">
                                    <input type="checkbox" id="day_friday" name="class_days[]" value="Friday" 
                                           <?= $edit_class && in_array('Friday', $edit_class['class_days_array']) ? 'checked' : '' ?>>
                                    <label for="day_friday">Friday</label>
                                </div>
                                <div class="checkbox-item">
                                    <input type="checkbox" id="day_saturday" name="class_days[]" value="Saturday" 
                                           <?= $edit_class && in_array('Saturday', $edit_class['class_days_array']) ? 'checked' : '' ?>>
                                    <label for="day_saturday">Saturday</label>
                                </div>
                                <div class="checkbox-item">
                                    <input type="checkbox" id="day_sunday" name="class_days[]" value="Sunday" 
                                           <?= $edit_class && in_array('Sunday', $edit_class['class_days_array']) ? 'checked' : '' ?>>
                                    <label for="day_sunday">Sunday</label>
                                </div>
                            </div>
                        </div>
                        <div class="form-group">
                            <label for="class_fee">Class Fee (LKR)<span class="required">*</span></label>
                            <input type="number" id="class_fee" name="class_fee" 
                                   value="<?= $edit_class && $edit_class['class_fee'] ? $edit_class['class_fee'] : '' ?>" 
                                   placeholder="e.g. 1000.00" step="0.01" min="0">
                        </div>
                        <div class="form-group">
                            <label>Fee Payment Method</label>
                            <div class="radio-group">
                                <div class="radio-item">
                                    <input type="radio" id="fee_monthly" name="fee_payment_method" value="monthly" 
                                           <?= ($edit_class && $edit_class['fee_payment_method'] == 'monthly') ? 'checked' : '' ?>>
                                    <label for="fee_monthly">
                                        <i class="fas fa-sync-alt"></i> Monthly
                                    </label>
                                </div>
                                <div class="radio-item">
                                    <input type="radio" id="fee_onetime" name="fee_payment_method" value="one_time" 
                                           <?= (!$edit_class || $edit_class['fee_payment_method'] == 'one_time') ? 'checked' : '' ?>>
                                    <label for="fee_onetime">
                                        <i class="fas fa-money-bill-wave"></i> One-time
                                    </label>
                                </div>
                            </div>
                        </div>
                        <div class="form-group">
                            <label for="status">Class Status<span class="required">*</span></label>
                            <select id="status" name="status" required>
                                <option value="">--Select Status--</option>
                                <option value="active" <?= $edit_class && $edit_class['status'] == 'active' ? 'selected' : '' ?>>Active</option>
                                <option value="inactive" <?= $edit_class && $edit_class['status'] == 'inactive' ? 'selected' : '' ?>>Inactive</option>
                                <option value="upcoming" <?= $edit_class && $edit_class['status'] == 'upcoming' ? 'selected' : '' ?>>Upcoming</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="description">Description</label>
                            <textarea id="description" name="description" 
                                      placeholder="Provide a brief description of the class..." maxlength="500"><?= $edit_class ? htmlspecialchars($edit_class['description']) : '' ?></textarea>
                        </div>
                        <button type="submit" class="btn-submit">
                            <i class="fas fa-<?= $edit_class ? 'save' : 'plus-circle' ?>"></i> 
                            <?= $edit_class ? 'Update Class' : 'Create Class' ?>
                        </button>
                        <?php if ($edit_class): ?>
                            <a href="create_class.php" class="btn-cancel">
                                <i class="fas fa-times"></i> Cancel
                            </a>
                        <?php endif; ?>
                    </form>
                </div>
            </div>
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
        
        // Select all functionality
        const selectAllCheckbox = document.getElementById('selectAll');
        const classCheckboxes = document.querySelectorAll('.class-checkbox');
        const bulkDeleteBtn = document.getElementById('bulkDeleteBtn');
        
        if (selectAllCheckbox) {
            selectAllCheckbox.addEventListener('change', function() {
                classCheckboxes.forEach(checkbox => {
                    checkbox.checked = this.checked;
                });
                updateBulkDeleteButton();
            });
        }
        
        classCheckboxes.forEach(checkbox => {
            checkbox.addEventListener('change', updateBulkDeleteButton);
        });
        
        function updateBulkDeleteButton() {
            const checkedBoxes = document.querySelectorAll('.class-checkbox:checked');
            if (checkedBoxes.length > 0) {
                bulkDeleteBtn.classList.add('show');
            } else {
                bulkDeleteBtn.classList.remove('show');
            }
        }
        
        // Bulk delete confirmation
        const bulkForm = document.getElementById('bulkForm');
        if (bulkForm) {
            bulkForm.addEventListener('submit', function(e) {
                const checkedBoxes = document.querySelectorAll('.class-checkbox:checked');
                if (checkedBoxes.length === 0) {
                    e.preventDefault();
                    alert('Please select at least one class to delete');
                    return;
                }
                
                if (!confirm(`Are you sure you want to delete ${checkedBoxes.length} selected class(es)?`)) {
                    e.preventDefault();
                }
            });
        }
        
        // Form validation
        const form = document.getElementById('classForm');
        if (form) {
            form.addEventListener('submit', function(e) {
                const className = document.getElementById('name').value;
                const subject = document.getElementById('subject').value;
                const teacher = document.getElementById('teacher').value;
                const status = document.getElementById('status').value;
                const startDate = document.getElementById('start_date').value;
                const classFee = document.getElementById('class_fee').value;
                
                // Basic validation
                if (className.length < 3) {
                    e.preventDefault();
                    alert('Class name must be at least 3 characters long');
                    return;
                }
                
                if (subject.length < 3) {
                    e.preventDefault();
                    alert('Subject must be at least 3 characters long');
                    return;
                }
                
                if (teacher.length < 3) {
                    e.preventDefault();
                    alert('Teacher name must be at least 3 characters long');
                    return;
                }
                
                if (status === '') {
                    e.preventDefault();
                    alert('Please select a class status');
                    return;
                }
                
                if (startDate === '') {
                    e.preventDefault();
                    alert('Please select a start date');
                    return;
                }
                
                if (classFee && parseFloat(classFee) < 0) {
                    e.preventDefault();
                    alert('Class fee cannot be negative');
                    return;
                }
            });
        }
        
        // Set minimum date to today
        const today = new Date().toISOString().split('T')[0];
        const startDateInput = document.getElementById('start_date');
        if (startDateInput) {
            startDateInput.setAttribute('min', today);
        }
        
        // Capitalize first letter of each word for name fields
        function capitalizeWords(str) {
            return str.replace(/\w\S*/g, function(txt) {
                return txt.charAt(0).toUpperCase() + txt.substr(1).toLowerCase();
            });
        }
        
        // Capitalize first letter only for description field
        function capitalizeFirstLetter(str) {
            return str.charAt(0).toUpperCase() + str.slice(1);
        }
        
        // Apply capitalization on blur for name fields
        const nameFields = ['name', 'teacher', 'subject'];
        nameFields.forEach(fieldId => {
            const field = document.getElementById(fieldId);
            if (field) {
                field.addEventListener('blur', function() {
                    this.value = capitalizeWords(this.value);
                });
            }
        });
        
        // Apply capitalization on blur for description field
        const descriptionField = document.getElementById('description');
        if (descriptionField) {
            descriptionField.addEventListener('blur', function() {
                this.value = capitalizeFirstLetter(this.value);
            });
        }
        
        // Apply capitalization on form submission
        if (form) {
            form.addEventListener('submit', function() {
                // Capitalize name fields
                nameFields.forEach(fieldId => {
                    const field = document.getElementById(fieldId);
                    if (field) {
                        field.value = capitalizeWords(field.value);
                    }
                });
                
                // Capitalize description field
                if (descriptionField) {
                    descriptionField.value = capitalizeFirstLetter(descriptionField.value);
                }
            });
        }
    </script>
</body>
</html>