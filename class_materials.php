<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header("Location: ../auth/login.php");
    exit();
}
require_once '../config/db.php';
// Get class_id from URL
$class_id = isset($_GET['class_id']) ? (int)$_GET['class_id'] : 0;
// Validate class_id and get class details
if ($class_id <= 0) {
    $_SESSION['error'] = "Invalid class ID.";
    header("Location: create_class.php");
    exit();
}
// Get class details
$stmt = $pdo->prepare("SELECT * FROM classes WHERE id = ?");
$stmt->execute([$class_id]);
$class = $stmt->fetch();
if (!$class) {
    $_SESSION['error'] = "Class not found.";
    header("Location: create_class.php");
    exit();
}
// Check and add missing columns if they don't exist
try {
    $stmt = $pdo->query("DESCRIBE class_materials");
    $columns = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    // Create class_materials table if it doesn't exist
    $pdo->exec("CREATE TABLE IF NOT EXISTS class_materials (
        id INT AUTO_INCREMENT PRIMARY KEY,
        class_id INT NOT NULL,
        title VARCHAR(255) NOT NULL,
        description TEXT,
        file_path VARCHAR(255) NOT NULL,
        file_type VARCHAR(100) NOT NULL,
        file_size INT NOT NULL,
        access_deadline DATETIME NULL,
        upload_date DATETIME NOT NULL,
        effective_month DATE NULL,
        FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE
    )");
    
    // Add access_deadline column if it doesn't exist
    if (!in_array('access_deadline', $columns)) {
        $pdo->exec("ALTER TABLE class_materials ADD COLUMN access_deadline DATETIME NULL");
    }
    
    // Add effective_month column if it doesn't exist
    if (!in_array('effective_month', $columns)) {
        $pdo->exec("ALTER TABLE class_materials ADD COLUMN effective_month DATE NULL");
    }
} catch (PDOException $e) {
    die("Database schema error: " . $e->getMessage());
}
// Handle form submission for adding/editing materials
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $material_id = isset($_POST['material_id']) ? (int)$_POST['material_id'] : 0;
    $title = trim($_POST['title']);
    $description = trim($_POST['description']);
    $access_deadline = !empty($_POST['access_deadline']) ? $_POST['access_deadline'] : null;
    $effective_month = !empty($_POST['effective_month']) ? $_POST['effective_month'] . '-01' : null;
    
    // Validate inputs
    if (empty($title)) {
        $_SESSION['error'] = "Material title is required.";
    } else {
        // Handle file upload
        $file_path = null;
        $file_type = null;
        $file_size = null;
        
        if (isset($_FILES['material_file']) && $_FILES['material_file']['error'] == UPLOAD_ERR_OK) {
            $file = $_FILES['material_file'];
            $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/vnd.ms-powerpoint', 'application/vnd.openxmlformats-officedocument.presentationml.presentation'];
            $maxSize = 10 * 1024 * 1024; // 10MB
            
            if (in_array($file['type'], $allowedTypes) && $file['size'] <= $maxSize) {
                $uploadDir = '../uploads/materials/';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0755, true);
                }
                
                $fileName = uniqid() . '_' . $file['name'];
                $filePath = $uploadDir . $fileName;
                
                if (move_uploaded_file($file['tmp_name'], $filePath)) {
                    $file_path = $filePath;
                    $file_type = $file['type'];
                    $file_size = $file['size'];
                }
            } else {
                $_SESSION['error'] = "Invalid file type or size. Allowed types: JPG, PNG, GIF, PDF, DOC, DOCX, PPT, PPTX. Max size: 10MB.";
            }
        }
        
        // If no file uploaded for edit, keep existing file
        if ($material_id > 0 && !$file_path) {
            $stmt = $pdo->prepare("SELECT file_path, file_type, file_size FROM class_materials WHERE id = ?");
            $stmt->execute([$material_id]);
            $existing = $stmt->fetch();
            
            if ($existing) {
                $file_path = $existing['file_path'];
                $file_type = $existing['file_type'];
                $file_size = $existing['file_size'];
            }
        }
        
        if (!isset($_SESSION['error']) || empty($_SESSION['error'])) {
            if ($material_id > 0) {
                // Update existing material
                $stmt = $pdo->prepare("UPDATE class_materials SET title = ?, description = ?, file_path = ?, file_type = ?, file_size = ?, access_deadline = ?, effective_month = ? WHERE id = ?");
                $stmt->execute([$title, $description, $file_path, $file_type, $file_size, $access_deadline, $effective_month, $material_id]);
                $_SESSION['success'] = "Material updated successfully!";
            } else {
                // Add new material
                $stmt = $pdo->prepare("INSERT INTO class_materials (class_id, title, description, file_path, file_type, file_size, access_deadline, upload_date, effective_month) VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), ?)");
                $stmt->execute([$class_id, $title, $description, $file_path, $file_type, $file_size, $access_deadline, $effective_month]);
                $_SESSION['success'] = "Material added successfully!";
            }
            
            header("Location: class_materials.php?class_id=$class_id");
            exit();
        }
    }
}
// Handle delete request
if (isset($_GET['action']) && $_GET['action'] == 'delete' && isset($_GET['material_id'])) {
    $material_id = (int)$_GET['material_id'];
    
    // Get file path before deletion
    $stmt = $pdo->prepare("SELECT file_path FROM class_materials WHERE id = ? AND class_id = ?");
    $stmt->execute([$material_id, $class_id]);
    $material = $stmt->fetch();
    
    if ($material) {
        // Delete file from server
        if (file_exists($material['file_path'])) {
            unlink($material['file_path']);
        }
        
        // Delete from database
        $stmt = $pdo->prepare("DELETE FROM class_materials WHERE id = ? AND class_id = ?");
        $stmt->execute([$material_id, $class_id]);
        
        $_SESSION['success'] = "Material deleted successfully!";
    } else {
        $_SESSION['error'] = "Material not found.";
    }
    
    header("Location: class_materials.php?class_id=$class_id");
    exit();
}
// Handle edit request
$edit_material = null;
if (isset($_GET['edit'])) {
    $material_id = (int)$_GET['edit'];
    $stmt = $pdo->prepare("SELECT * FROM class_materials WHERE id = ? AND class_id = ?");
    $stmt->execute([$material_id, $class_id]);
    $edit_material = $stmt->fetch();
}
// Get filter parameters
$filter_month = isset($_GET['filter_month']) ? $_GET['filter_month'] : '';
// Build query based on filter
$query = "SELECT * FROM class_materials WHERE class_id = ?";
$params = [$class_id];
if (!empty($filter_month)) {
    $query .= " AND (DATE_FORMAT(upload_date, '%Y-%m') = ? OR DATE_FORMAT(effective_month, '%Y-%m') = ?)";
    $params[] = $filter_month;
    $params[] = $filter_month;
}
$query .= " ORDER BY COALESCE(effective_month, upload_date) DESC, upload_date DESC";
// Get existing materials
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$materials = $stmt->fetchAll();
// Get all months that have materials for the filter dropdown
$months_query = "SELECT DISTINCT DATE_FORMAT(COALESCE(effective_month, upload_date), '%Y-%m') as month 
                FROM class_materials 
                WHERE class_id = ? 
                ORDER BY month DESC";
$months_stmt = $pdo->prepare($months_query);
$months_stmt->execute([$class_id]);
$available_months = $months_stmt->fetchAll(PDO::FETCH_COLUMN);
// Group materials by month
$materials_by_month = [];
foreach ($materials as $material) {
    $month_key = date('Y-m', strtotime($material['effective_month'] ?? $material['upload_date']));
    if (!isset($materials_by_month[$month_key])) {
        $materials_by_month[$month_key] = [];
    }
    $materials_by_month[$month_key][] = $material;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Class Materials - Admin Panel</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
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
            padding: 15px 20px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }
        .welcome-text h1 {
            font-size: 24px;
            color: #333;
            margin-bottom: 5px;
        }
        .welcome-text p {
            color: #666;
            font-size: 14px;
        }
        .btn-add {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 10px 20px;
            border: none;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
        }
        .btn-add:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.3);
        }
        .btn-add i {
            margin-right: 8px;
        }
        .content-wrapper {
            display: grid;
            grid-template-columns: 1fr 400px;
            gap: 20px;
        }
        /* Materials List */
        .materials-list {
            background: white;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
        }
        .materials-list h2 {
            font-size: 20px;
            color: #333;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
        }
        .materials-list h2 i {
            margin-right: 10px;
            color: #667eea;
        }
        /* Filter Section */
        .filter-section {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
        }
        .filter-group {
            display: flex;
            align-items: center;
            gap: 10px;
            min-width: 200px;
        }
        .filter-group label {
            font-weight: 600;
            color: #555;
            white-space: nowrap;
        }
        .filter-group select {
            padding: 8px 12px;
            border: 1px solid #ddd;
            border-radius: 6px;
            background: white;
            flex: 1;
        }
        .btn-reset {
            background: #6c757d;
            color: white;
            border: none;
            padding: 8px 12px;
            border-radius: 6px;
            font-size: 14px;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        .btn-reset:hover {
            background: #5a6268;
        }
        /* Month Section */
        .month-section {
            margin-bottom: 25px;
        }
        .month-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
            padding-bottom: 10px;
            border-bottom: 1px solid #eee;
        }
        .month-title {
            font-size: 18px;
            font-weight: 600;
            color: #667eea;
            display: flex;
            align-items: center;
        }
        .month-title i {
            margin-right: 8px;
        }
        .month-count {
            background: #e9ecef;
            color: #495057;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }
        /* Material Item */
        .material-item {
            padding: 15px;
            border: 1px solid #e0e0e0;
            border-radius: 10px;
            margin-bottom: 15px;
            transition: all 0.3s ease;
        }
        .material-item:hover {
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
        }
        .material-header {
            display: flex;
            justify-content: space-between;
            align-items: start;
            margin-bottom: 10px;
        }
        .material-title {
            font-size: 18px;
            font-weight: 600;
            color: #333;
            margin-bottom: 5px;
            line-height: 1.3;
        }
        .material-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 10px;
        }
        .meta-item {
            display: flex;
            align-items: center;
            font-size: 14px;
            color: #666;
        }
        .meta-item i {
            margin-right: 5px;
            color: #667eea;
        }
        .material-description {
            color: #666;
            font-size: 14px;
            margin-bottom: 10px;
        }
        .material-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }
        .btn-edit, .btn-delete {
            padding: 6px 12px;
            border: none;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
        }
        .btn-edit {
            background: #6bcf7f;
            color: white;
        }
        .btn-edit:hover {
            background: #5cb86e;
        }
        .btn-delete {
            background: #ff6b6b;
            color: white;
        }
        .btn-delete:hover {
            background: #ff5252;
        }
        .btn-view, .btn-download {
            padding: 6px 12px;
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
        .btn-view {
            background: #4facfe;
            color: white;
        }
        .btn-view:hover {
            background: #00f2fe;
        }
        .btn-download {
            background: #6bcf7f;
            color: white;
        }
        .btn-download:hover {
            background: #5cb86e;
        }
        .btn-view i, .btn-download i {
            margin-right: 5px;
        }
        .deadline-badge {
            display: inline-flex;
            align-items: center;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            margin-left: 10px;
            margin-top: 5px;
        }
        .deadline-active {
            background: #fff3cd;
            color: #856404;
        }
        .deadline-expired {
            background: #f8d7da;
            color: #721c24;
        }
        .month-badge {
            display: inline-flex;
            align-items: center;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            margin-left: 10px;
            margin-top: 5px;
            background: #e3f2fd;
            color: #0d47a1;
        }
        /* Form Container */
        .form-container {
            background: white;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            position: sticky;
            top: 20px;
        }
        .form-header {
            text-align: center;
            margin-bottom: 25px;
        }
        .form-header i {
            font-size: 48px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            margin-bottom: 15px;
        }
        .form-header h2 {
            font-size: 20px;
            color: #333;
            margin-bottom: 5px;
        }
        .form-header p {
            color: #666;
            font-size: 14px;
        }
        .form-group {
            margin-bottom: 20px;
        }
        .form-group label {
            display: block;
            margin-bottom: 8px;
            color: #555;
            font-weight: 600;
            font-size: 14px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .form-group input,
        .form-group textarea,
        .form-group select {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #e1e5eb;
            border-radius: 10px;
            font-size: 14px;
            transition: all 0.3s ease;
            background: #f8f9fa;
        }
        .form-group input:focus,
        .form-group textarea:focus,
        .form-group select:focus {
            outline: none;
            border-color: #667eea;
            background: white;
            box-shadow: 0 0 0 4px rgba(102, 126, 234, 0.1);
        }
        .form-group textarea {
            resize: vertical;
            min-height: 80px;
        }
        .file-upload {
            position: relative;
            display: inline-block;
            width: 100%;
        }
        .file-upload input[type=file] {
            position: absolute;
            opacity: 0;
            width: 100%;
            height: 100%;
            cursor: pointer;
        }
        .file-upload-label {
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 15px;
            border: 2px dashed #e1e5eb;
            border-radius: 10px;
            background: #f8f9fa;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        .file-upload-label:hover {
            background: #e9ecef;
            border-color: #667eea;
        }
        .file-upload-label i {
            margin-right: 10px;
            color: #667eea;
            font-size: 20px;
        }
        .file-name {
            margin-top: 10px;
            font-size: 14px;
            color: #666;
            text-align: center;
        }
        .btn-submit {
            width: 100%;
            padding: 12px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            border-radius: 10px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            margin-top: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .btn-submit:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(102, 126, 234, 0.3);
        }
        .btn-submit i {
            margin-right: 8px;
        }
        .btn-cancel {
            width: 100%;
            padding: 12px;
            background: #e1e5eb;
            color: #666;
            border: none;
            border-radius: 10px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            margin-top: 10px;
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
        .class-info {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 20px;
            border-radius: 15px;
            margin-bottom: 20px;
        }
        .class-info h3 {
            font-size: 20px;
            margin-bottom: 10px;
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
            margin-right: 5px;
        }
        
        /* Media Queries */
        @media (max-width: 1024px) {
            .content-wrapper {
                grid-template-columns: 1fr;
            }
            .form-container {
                position: static;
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
            
            .material-header {
                flex-direction: column;
                gap: 10px;
            }
            
            .material-meta {
                flex-direction: column;
                gap: 5px;
            }
            
            .material-actions {
                flex-direction: column;
            }
            
            .filter-section {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .filter-group {
                width: 100%;
            }
            
            .material-title {
                font-size: 16px;
            }
            
            .deadline-badge, .month-badge {
                display: inline-block;
                margin-left: 0;
                margin-top: 5px;
            }
        }
        
        @media (max-width: 480px) {
            .main-content {
                padding: 70px 10px 15px;
            }
            
            .materials-list, .form-container {
                padding: 15px;
            }
            
            .month-title {
                font-size: 16px;
            }
            
            .material-item {
                padding: 12px;
            }
            
            .form-header h2 {
                font-size: 18px;
            }
            
            .form-header i {
                font-size: 36px;
            }
            
            .class-info h3 {
                font-size: 18px;
            }
            
            .class-meta {
                flex-direction: column;
                gap: 8px;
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
                <h1>Class Materials</h1>
                <button class="menu-toggle" id="menuToggle">
                    <i class="fas fa-bars"></i>
                </button>
            </div>
            
            <!-- Top Bar -->
            <div class="top-bar">
                <div class="welcome-text">
                    <h1>Manage Class Materials</h1>
                    <p>Upload and manage learning materials for this class</p>
                </div>
                <a href="create_class.php" class="btn-add">
                    <i class="fas fa-arrow-left"></i> Back to Classes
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
            
            <div class="content-wrapper">
                <!-- Materials List -->
                <div class="materials-list">
                    <h2><i class="fas fa-file-alt"></i> Class Materials</h2>
                    
                    <!-- Class Info -->
                    <div class="class-info">
                        <h3><?= htmlspecialchars($class['name']) ?></h3>
                        <div class="class-meta">
                            <div class="meta-item">
                                <i class="fas fa-user-tie"></i>
                                <?= htmlspecialchars($class['teacher']) ?>
                            </div>
                            <div class="meta-item">
                                <i class="fas fa-flask"></i>
                                <?= htmlspecialchars($class['subject']) ?>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Filter Section -->
                    <div class="filter-section">
                        <div class="filter-group">
                            <label for="filter_month">Filter by Month:</label>
                            <select id="filter_month" name="filter_month" onchange="window.location.href='class_materials.php?class_id=<?= $class_id ?>&filter_month='+this.value">
                                <option value="">All Months</option>
                                <?php foreach ($available_months as $month): ?>
                                    <option value="<?= $month ?>" <?= $filter_month == $month ? 'selected' : '' ?>>
                                        <?= date('F Y', strtotime($month . '-01')) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <a href="class_materials.php?class_id=<?= $class_id ?>" class="btn-reset">
                            <i class="fas fa-sync-alt"></i> Reset
                        </a>
                    </div>
                    
                    <?php if (empty($materials)): ?>
                        <div class="empty-state">
                            <i class="fas fa-file-alt"></i>
                            <p>No materials found for this class.</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($materials_by_month as $month => $month_materials): ?>
                            <div class="month-section">
                                <div class="month-header">
                                    <div class="month-title">
                                        <i class="fas fa-calendar-alt"></i>
                                        <?= date('F Y', strtotime($month . '-01')) ?>
                                    </div>
                                    <div class="month-count">
                                        <?= count($month_materials) ?> materials
                                    </div>
                                </div>
                                
                                <?php foreach ($month_materials as $material): ?>
                                    <?php
                                    $now = new DateTime();
                                    $deadline = $material['access_deadline'] ? new DateTime($material['access_deadline']) : null;
                                    $isExpired = $deadline && $now > $deadline;
                                    
                                    // Determine which month to display
                                    $display_month = $material['effective_month'] 
                                        ? date('F Y', strtotime($material['effective_month'])) 
                                        : date('F Y', strtotime($material['upload_date']));
                                    ?>
                                    <div class="material-item">
                                        <div class="material-header">
                                            <div>
                                                <div class="material-title">
                                                    <?= htmlspecialchars($material['title']) ?>
                                                    <?php if ($deadline): ?>
                                                        <span class="deadline-badge <?= $isExpired ? 'deadline-expired' : 'deadline-active' ?>">
                                                            <i class="fas fa-<?= $isExpired ? 'lock' : 'clock' ?>"></i>
                                                            <?= $isExpired ? 'Access Expired' : 'Deadline: ' . date('M d, Y', strtotime($material['access_deadline'])) ?>
                                                        </span>
                                                    <?php endif; ?>
                                                    <span class="month-badge">
                                                        <i class="fas fa-calendar-alt"></i>
                                                        <?= $display_month ?>
                                                    </span>
                                                </div>
                                            </div>
                                            <div class="material-actions">
                                                <a href="?class_id=<?= $class_id ?>&edit=<?= $material['id'] ?>" class="btn-edit">
                                                    <i class="fas fa-edit"></i> Edit
                                                </a>
                                                <a href="?class_id=<?= $class_id ?>&action=delete&material_id=<?= $material['id'] ?>" class="btn-delete" onclick="return confirm('Are you sure you want to delete this material?')">
                                                    <i class="fas fa-trash"></i> Delete
                                                </a>
                                            </div>
                                        </div>
                                        <div class="material-meta">
                                            <div class="meta-item">
                                                <i class="fas fa-file"></i>
                                                <?= htmlspecialchars($material['file_type']) ?>
                                            </div>
                                            <div class="meta-item">
                                                <i class="fas fa-weight"></i>
                                                <?= round($material['file_size'] / 1024, 2) ?> KB
                                            </div>
                                            <div class="meta-item">
                                                <i class="fas fa-calendar-alt"></i>
                                                Uploaded: <?= date('M d, Y', strtotime($material['upload_date'])) ?>
                                            </div>
                                            <?php if ($material['effective_month']): ?>
                                                <div class="meta-item">
                                                    <i class="fas fa-calendar-check"></i>
                                                    Effective: <?= date('M d, Y', strtotime($material['effective_month'])) ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                        
                                        <?php if ($material['description']): ?>
                                            <div class="material-description">
                                                <?= htmlspecialchars($material['description']) ?>
                                            </div>
                                        <?php endif; ?>
                                        
                                        <div class="material-actions">
                                            <a href="<?= htmlspecialchars($material['file_path']) ?>" target="_blank" class="btn-view" <?= $isExpired ? 'style="pointer-events: none; opacity: 0.5;"' : '' ?>>
                                                <i class="fas fa-eye"></i> View
                                            </a>
                                            <a href="<?= htmlspecialchars($material['file_path']) ?>" download class="btn-download" <?= $isExpired ? 'style="pointer-events: none; opacity: 0.5;"' : '' ?>>
                                                <i class="fas fa-download"></i> Download
                                            </a>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                
                <!-- Form Container -->
                <div class="form-container">
                    <div class="form-header">
                        <i class="fas fa-<?= $edit_material ? 'edit' : 'plus-circle' ?>"></i>
                        <h2><?= $edit_material ? 'Edit Material' : 'Add New Material' ?></h2>
                        <p><?= $edit_material ? 'Update material information' : 'Upload a new material for this class' ?></p>
                    </div>
                    <form method="POST" enctype="multipart/form-data">
                        <?php if ($edit_material): ?>
                            <input type="hidden" name="material_id" value="<?= $edit_material['id'] ?>">
                        <?php endif; ?>
                        <div class="form-group">
                            <label for="title">Material Title</label>
                            <input type="text" id="title" name="title" 
                                   value="<?= $edit_material ? htmlspecialchars($edit_material['title']) : '' ?>" 
                                   placeholder="e.g. Course Syllabus" required maxlength="100">
                        </div>
                        <div class="form-group">
                            <label for="description">Description</label>
                            <textarea id="description" name="description" 
                                      placeholder="Provide a brief description of the material..." maxlength="500"><?= $edit_material ? htmlspecialchars($edit_material['description']) : '' ?></textarea>
                        </div>
                        <div class="form-group">
                            <label for="effective_month">Effective Month</label>
                            <input type="month" id="effective_month" name="effective_month" 
                                   value="<?= $edit_material && $edit_material['effective_month'] ? date('Y-m', strtotime($edit_material['effective_month'])) : '' ?>">
                            <small>Set the month this material applies to (optional)</small>
                        </div>
                        <div class="form-group">
                            <label for="access_deadline">Access Deadline (Optional)</label>
                            <input type="datetime-local" id="access_deadline" name="access_deadline" 
                                   value="<?= $edit_material && $edit_material['access_deadline'] ? date('Y-m-d\TH:i', strtotime($edit_material['access_deadline'])) : '' ?>">
                            <small>Leave empty if no deadline is required</small>
                        </div>
                        <div class="form-group">
                            <label><?= $edit_material ? 'Replace File (Optional)' : 'Upload File' ?></label>
                            <div class="file-upload">
                                <input type="file" id="material_file" name="material_file" <?= !$edit_material ? 'required' : '' ?>>
                                <label for="material_file" class="file-upload-label">
                                    <i class="fas fa-cloud-upload-alt"></i>
                                    <span>Choose File</span>
                                </label>
                            </div>
                            <div id="file-name" class="file-name"></div>
                            <small>Allowed types: JPG, PNG, GIF, PDF, DOC, DOCX, PPT, PPTX. Max size: 10MB.</small>
                        </div>
                        <button type="submit" class="btn-submit">
                            <i class="fas fa-<?= $edit_material ? 'save' : 'plus-circle' ?>"></i> 
                            <?= $edit_material ? 'Update Material' : 'Add Material' ?>
                        </button>
                        <?php if ($edit_material): ?>
                            <a href="class_materials.php?class_id=<?= $class_id ?>" class="btn-cancel">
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
        
        // File upload display
        document.addEventListener('DOMContentLoaded', function() {
            const fileInput = document.getElementById('material_file');
            const fileName = document.getElementById('file-name');
            
            if (fileInput) {
                fileInput.addEventListener('change', function() {
                    if (this.files && this.files[0]) {
                        fileName.textContent = `Selected: ${this.files[0].name}`;
                    } else {
                        fileName.textContent = '';
                    }
                });
            }
        });
    </script>
</body>
</html>