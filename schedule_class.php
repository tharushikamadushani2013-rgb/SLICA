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
    $stmt = $pdo->query("DESCRIBE schedules");
    $columns = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    if (!in_array('created_at', $columns)) {
        $pdo->exec("ALTER TABLE schedules ADD COLUMN created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP");
    }
    
    if (!in_array('created_by', $columns)) {
        $pdo->exec("ALTER TABLE schedules ADD COLUMN created_by INT NOT NULL");
    }
    
    if (!in_array('updated_at', $columns)) {
        $pdo->exec("ALTER TABLE schedules ADD COLUMN updated_at DATETIME NULL");
    }
    
    if (!in_array('updated_by', $columns)) {
        $pdo->exec("ALTER TABLE schedules ADD COLUMN updated_by INT NULL");
    }
} catch (PDOException $e) {
    die("Database schema error: " . $e->getMessage());
}
// Create schedules_history table if it doesn't exist
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS schedules_history (
        id INT AUTO_INCREMENT PRIMARY KEY,
        schedule_id INT NOT NULL,
        class_id INT NOT NULL,
        title VARCHAR(200) NOT NULL,
        description TEXT,
        class_time DATETIME NOT NULL,
        link VARCHAR(255),
        created_at DATETIME NOT NULL,
        created_by INT NOT NULL,
        updated_at DATETIME NULL,
        updated_by INT NULL,
        changed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        changed_by INT NOT NULL,
        change_type ENUM('create', 'edit', 'delete') NOT NULL,
        FOREIGN KEY (schedule_id) REFERENCES schedules(id) ON DELETE CASCADE,
        FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE,
        FOREIGN KEY (created_by) REFERENCES users(id),
        FOREIGN KEY (updated_by) REFERENCES users(id),
        FOREIGN KEY (changed_by) REFERENCES users(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
} catch (PDOException $e) {
    die("Error creating schedules_history table: " . $e->getMessage());
}
// Handle form submission for creating/updating schedule
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $id = $_POST['id'] ?? null;
    $class_id = $_POST['class_id'];
    $title = capitalizeWords($_POST['title']);
    $description = capitalizeFirstLetter($_POST['description']);
    $class_time = $_POST['class_time'];
    $link = $_POST['link'];
    
    try {
        if ($id) {
            // Get current record before updating
            $stmt = $pdo->prepare("SELECT * FROM schedules WHERE id = ?");
            $stmt->execute([$id]);
            $current_record = $stmt->fetch(PDO::FETCH_ASSOC);
            
            // Save current record to history table
            $stmt = $pdo->prepare("
                INSERT INTO schedules_history 
                (schedule_id, class_id, title, description, class_time, link, created_at, created_by, updated_at, updated_by, changed_by, change_type)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'edit')
            ");
            $stmt->execute([
                $current_record['id'],
                $current_record['class_id'],
                $current_record['title'],
                $current_record['description'],
                $current_record['class_time'],
                $current_record['link'],
                $current_record['created_at'],
                $current_record['created_by'],
                $current_record['updated_at'],
                $current_record['updated_by'],
                $_SESSION['user_id']
            ]);
            
            // Update existing schedule
            $stmt = $pdo->prepare("UPDATE schedules SET class_id = ?, title = ?, description = ?, class_time = ?, link = ?, updated_at = NOW(), updated_by = ? WHERE id = ?");
            $stmt->execute([$class_id, $title, $description, $class_time, $link, $_SESSION['user_id'], $id]);
            $_SESSION['success'] = "Schedule updated successfully!";
        } else {
            // Create new schedule
            $stmt = $pdo->prepare("INSERT INTO schedules (class_id, title, description, class_time, link, created_by) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->execute([$class_id, $title, $description, $class_time, $link, $_SESSION['user_id']]);
            $new_schedule_id = $pdo->lastInsertId();
            
            // Save new record to history table
            $stmt = $pdo->prepare("
                INSERT INTO schedules_history 
                (schedule_id, class_id, title, description, class_time, link, created_at, created_by, changed_by, change_type)
                VALUES (?, ?, ?, ?, ?, ?, NOW(), ?, ?, 'create')
            ");
            $stmt->execute([
                $new_schedule_id,
                $class_id,
                $title,
                $description,
                $class_time,
                $link,
                $_SESSION['user_id'],
                $_SESSION['user_id']
            ]);
            
            $_SESSION['success'] = "Class scheduled successfully!";
        }
        header("Location: schedule_class.php?class_id=" . $class_id);
        exit();
    } catch (PDOException $e) {
        $error = "Error: " . $e->getMessage();
    }
}
// Handle delete request
if (isset($_GET['delete'])) {
    $id = $_GET['delete'];
    try {
        // Get current record before deleting
        $stmt = $pdo->prepare("SELECT * FROM schedules WHERE id = ?");
        $stmt->execute([$id]);
        $current_record = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // Save record to history table before deletion
        $stmt = $pdo->prepare("
            INSERT INTO schedules_history 
            (schedule_id, class_id, title, description, class_time, link, created_at, created_by, updated_at, updated_by, changed_by, change_type)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'delete')
        ");
        $stmt->execute([
            $current_record['id'],
            $current_record['class_id'],
            $current_record['title'],
            $current_record['description'],
            $current_record['class_time'],
            $current_record['link'],
            $current_record['created_at'],
            $current_record['created_by'],
            $current_record['updated_at'],
            $current_record['updated_by'],
            $_SESSION['user_id']
        ]);
        
        // Delete the schedule
        $stmt = $pdo->prepare("DELETE FROM schedules WHERE id = ?");
        $stmt->execute([$id]);
        $_SESSION['success'] = "Schedule deleted successfully!";
        header("Location: schedule_class.php");
        exit();
    } catch (PDOException $e) {
        $error = "Error deleting schedule: " . $e->getMessage();
    }
}
// Get all classes
$classes = $pdo->query("SELECT * FROM classes WHERE status = 'active' OR status = 'upcoming' ORDER BY name")->fetchAll();
// Get selected class
$selected_class = null;
$schedules = [];
if (isset($_GET['class_id'])) {
    $class_id = $_GET['class_id'];
    
    // Get selected class details
    $stmt = $pdo->prepare("SELECT * FROM classes WHERE id = ?");
    $stmt->execute([$class_id]);
    $selected_class = $stmt->fetch();
    
    if ($selected_class) {
        // Get schedules for the selected class that are upcoming or currently happening
        $stmt = $pdo->prepare("SELECT * FROM schedules WHERE class_id = ? AND class_time > DATE_SUB(NOW(), INTERVAL 1 HOUR) ORDER BY class_time ASC");
        $stmt->execute([$class_id]);
        $schedules = $stmt->fetchAll();
    }
}
// Handle edit request
$edit_schedule = null;
if (isset($_GET['edit'])) {
    $id = $_GET['edit'];
    $stmt = $pdo->prepare("SELECT * FROM schedules WHERE id = ?");
    $stmt->execute([$id]);
    $edit_schedule = $stmt->fetch();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Schedule Classes - Admin Panel</title>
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
            grid-template-columns: 1fr;
            gap: 20px;
        }
        /* Schedules List */
        .schedules-list {
            background: white;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
        }
        .schedules-list h2 {
            font-size: 20px;
            color: #333;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
        }
        .schedules-list h2 i {
            margin-right: 10px;
            color: #667eea;
        }
        .class-selector {
            background: white;
            padding: 20px;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            margin-bottom: 20px;
        }
        .class-selector h2 {
            font-size: 13px;
            color: #333;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
        }
        .class-selector h2 i {
            margin-right: 10px;
            color: #667eea;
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
        /* Attractive Small Cards for Upcoming Classes */
        .schedule-cards {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 15px;
        }
        .schedule-card {
            background: white;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 4px 12px rgba(0,0,0,0.08);
            transition: all 0.3s ease;
            border: 1px solid #eee;
            position: relative;
        }
        .schedule-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 20px rgba(0,0,0,0.12);
        }
        .schedule-card-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 12px;
            position: relative;
        }
        .schedule-card-time {
            font-size: 11px;
            opacity: 0.9;
            margin-bottom: 5px;
        }
        .schedule-card-title {
            font-size: 16px;
            font-weight: 600;
            line-height: 1.2;
            max-height: 38px;
            overflow: hidden;
        }
        .schedule-card-badge {
            position: absolute;
            top: 12px;
            right: 12px;
            padding: 3px 8px;
            border-radius: 20px;
            font-size: 10px;
            font-weight: 600;
            display: flex;
            align-items: center;
        }
        .badge-live {
            background: rgba(255, 107, 107, 0.9);
        }
        .badge-upcoming {
            background: rgba(75, 192, 192, 0.9);
        }
        .schedule-card-body {
            padding: 12px;
        }
        .schedule-card-meta {
            display: flex;
            align-items: center;
            margin-bottom: 8px;
            font-size: 12px;
            color: #555;
        }
        .schedule-card-meta i {
            margin-right: 5px;
            color: #667eea;
            font-size: 11px;
        }
        .schedule-card-description {
            color: #666;
            font-size: 12px;
            line-height: 1.4;
            max-height: 40px;
            overflow: hidden;
            margin-bottom: 10px;
        }
        .schedule-card-footer {
            padding: 8px 12px;
            background: #f8f9fa;
            border-top: 1px solid #eee;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .schedule-card-actions {
            display: flex;
            gap: 5px;
        }
        .card-btn {
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 10px;
            cursor: pointer;
            transition: all 0.2s ease;
            display: flex;
            align-items: center;
            text-decoration: none;
        }
        .card-btn i {
            margin-right: 2px;
            font-size: 8px;
        }
        .card-btn-edit {
            background: #ffc107;
            color: black;
        }
        .card-btn-edit:hover {
            background: #ffc107;
        }
        .card-btn-delete {
            background: #ff6b6b;
            color: white;
        }
        .card-btn-delete:hover {
            background: #ff5252;
        }
        .card-btn-join {
            background: #4facfe;
            color: white;
        }
        .card-btn-join:hover {
            background: #00f2fe;
        }
        /* Form Container */
        .form-container {
            background: white;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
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
            display: flex;
            align-items: center;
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
        /* Required field asterisk style */
        .required {
            color: #ff4757;
            margin-left: 3px;
            font-weight: bold;
        }
        /* Mobile Responsiveness */
        @media (min-width: 769px) {
            .content-wrapper {
                grid-template-columns: 1fr 400px;
            }
            .form-container {
                position: sticky;
                top: 20px;
            }
            .schedule-cards {
                grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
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
                text-align: center;
                gap: 15px;
            }
            
            .welcome-text h1 {
                font-size: 20px;
            }
            
            .btn-add {
                width: 100%;
                justify-content: center;
            }
            
            .schedule-cards {
                grid-template-columns: 1fr;
            }
            
            .schedules-list {
                padding: 15px;
            }
            
            .form-container {
                padding: 15px;
            }
            
            .schedule-card-actions {
                flex-wrap: wrap;
            }
        }
        
        @media (max-width: 480px) {
            .main-content {
                padding: 70px 10px 15px;
            }
            
            .top-bar {
                padding: 12px 15px;
            }
            
            .welcome-text h1 {
                font-size: 18px;
            }
            
            .welcome-text p {
                font-size: 13px;
            }
            
            .schedules-list {
                padding: 12px;
            }
            
            .form-container {
                padding: 12px;
            }
            
            .class-selector {
                padding: 15px;
            }
            
            .class-info {
                padding: 15px;
            }
            
            .class-info h3 {
                font-size: 18px;
            }
            
            .class-meta {
                flex-direction: column;
                gap: 8px;
            }
            
            .form-header i {
                font-size: 36px;
            }
            
            .form-header h2 {
                font-size: 18px;
            }
            
            .form-header p {
                font-size: 13px;
            }
            
            .form-group label {
                font-size: 12px;
            }
            
            .form-group input,
            .form-group textarea,
            .form-group select {
                padding: 10px 12px;
                font-size: 13px;
            }
            
            .btn-submit, .btn-cancel {
                padding: 10px;
                font-size: 13px;
            }
            
            .success-message, .error-message {
                padding: 10px 12px;
                font-size: 13px;
            }
            
            .empty-state {
                padding: 30px 15px;
            }
            
            .empty-state i {
                font-size: 36px;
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
                <h1>Schedule Classes</h1>
                <button class="menu-toggle" id="menuToggle">
                    <i class="fas fa-bars"></i>
                </button>
            </div>
            
            <!-- Top Bar -->
            <div class="top-bar">
                <div class="welcome-text">
                    <h1>Schedule Classes</h1>
                    <p>Create and manage online class schedules</p>
                </div>
                <a href="?edit=new" class="btn-add">
                    <i class="fas fa-plus"></i> Schedule New Class
                </a>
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
                <h2><i class="fas fa-chalkboard"></i> Select Class</h2>
                <form method="GET">
                    <select name="class_id" onchange="this.form.submit()">
                        <option value="">Choose a class...</option>
                        <?php foreach ($classes as $class): ?>
                            <option value="<?= $class['id'] ?>" <?= isset($_GET['class_id']) && $_GET['class_id'] == $class['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($class['name']) ?> - <?= htmlspecialchars($class['teacher']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </form>
            </div>
            <div class="content-wrapper">
                <!-- Schedules List -->
                <div class="schedules-list">
                    <h2><i class="fas fa-calendar-alt"></i> Upcoming Classes</h2>
                    
                    <?php if ($selected_class): ?>
                        <!-- Class Info -->
                        <div class="class-info">
                            <h3><?= htmlspecialchars($selected_class['name']) ?></h3>
                            <div class="class-meta">
                                <div class="meta-item">
                                    <i class="fas fa-user-tie"></i>
                                    <?= htmlspecialchars($selected_class['teacher']) ?>
                                </div>
                                <div class="meta-item">
                                    <i class="fas fa-flask"></i>
                                    <?= htmlspecialchars($selected_class['subject']) ?>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                    <?php if (empty($schedules)): ?>
                        <div class="empty-state">
                            <i class="fas fa-calendar-times"></i>
                            <p><?= $selected_class ? 'No upcoming classes scheduled for this class.' : 'No upcoming classes scheduled.' ?></p>
                        </div>
                    <?php else: ?>
                        <!-- Attractive Small Cards for Upcoming Classes -->
                        <div class="schedule-cards">
                            <?php foreach ($schedules as $schedule): ?>
                                <?php
                                $now = new DateTime();
                                $classTime = new DateTime($schedule['class_time']);
                                $isLive = ($classTime <= $now);
                                ?>
                                <div class="schedule-card">
                                    <div class="schedule-card-header">
                                        <div class="schedule-card-time"><?= date('M d, Y - g:i A', strtotime($schedule['class_time'])) ?></div>
                                        <div class="schedule-card-title"><?= htmlspecialchars($schedule['title']) ?></div>
                                        <div class="schedule-card-badge <?= $isLive ? 'badge-live' : 'badge-upcoming' ?>">
                                            <i class="fas fa-<?= $isLive ? 'circle' : 'clock' ?>" style="font-size: 8px; margin-right: 3px;"></i>
                                            <?= $isLive ? 'Live Now' : 'Upcoming' ?>
                                        </div>
                                    </div>
                                    <div class="schedule-card-body">
                                        <div class="schedule-card-meta">
                                            <i class="fas fa-chalkboard"></i>
                                            <span><?= htmlspecialchars($selected_class['name']) ?></span>
                                        </div>
                                        <div class="schedule-card-meta">
                                            <i class="fas fa-user-tie"></i>
                                            <span><?= htmlspecialchars($selected_class['teacher']) ?></span>
                                        </div>
                                        <?php if ($schedule['description']): ?>
                                            <div class="schedule-card-description">
                                                <?= htmlspecialchars($schedule['description']) ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="schedule-card-footer">
                                        <div class="schedule-card-actions">
                                            <a href="?edit=<?= $schedule['id'] ?>" class="card-btn card-btn-edit">
                                                <i class="fas fa-edit"></i> Edit
                                            </a>
                                            <a href="?delete=<?= $schedule['id'] ?>" class="card-btn card-btn-delete" onclick="return confirm('Are you sure you want to delete this schedule?')">
                                                <i class="fas fa-trash"></i> Delete
                                            </a>
                                            <?php if ($schedule['link']): ?>
                                                <a href="<?= htmlspecialchars($schedule['link']) ?>" target="_blank" class="card-btn card-btn-join">
                                                    <i class="fas fa-video"></i> Join
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
                <!-- Form Container -->
                <div class="form-container">
                    <div class="form-header">
                        <i class="fas fa-<?= $edit_schedule ? 'edit' : 'calendar-plus' ?>"></i>
                        <h2><?= $edit_schedule ? 'Edit Schedule' : 'Schedule New Class' ?></h2>
                        <p><?= $edit_schedule ? 'Update class schedule' : 'Enter the details for the online class' ?></p>
                    </div>
                    <form method="POST" id="scheduleForm">
                        <?php if ($edit_schedule): ?>
                            <input type="hidden" name="id" value="<?= $edit_schedule['id'] ?>">
                        <?php endif; ?>
                        <div class="form-group">
                            <label for="class_id">Class<span class="required">*</span></label>
                            <select id="class_id" name="class_id" required>
                                <option value="">Select Class</option>
                                <?php foreach ($classes as $class): ?>
                                    <option value="<?= $class['id'] ?>" 
                                        <?= ($edit_schedule && $edit_schedule['class_id'] == $class['id']) || 
                                           (!$edit_schedule && isset($_GET['class_id']) && $_GET['class_id'] == $class['id']) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($class['name']) ?> - <?= htmlspecialchars($class['teacher']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="title">Class Title<span class="required">*</span></label>
                            <input type="text" id="title" name="title" 
                                   value="<?= $edit_schedule ? htmlspecialchars($edit_schedule['title']) : '' ?>" 
                                   placeholder="e.g., Introduction to HTML" required maxlength="200">
                        </div>
                        <div class="form-group">
                            <label for="class_time">Date & Time<span class="required">*</span></label>
                            <input type="datetime-local" id="class_time" name="class_time" 
                                   value="<?= $edit_schedule ? date('Y-m-d\TH:i', strtotime($edit_schedule['class_time'])) : '' ?>" 
                                   required>
                        </div>
                        <div class="form-group">
                            <label for="link">Meeting Link<span class="required">*</span></label>
                            <input type="url" id="link" name="link" 
                                   value="<?= $edit_schedule ? htmlspecialchars($edit_schedule['link']) : '' ?>" 
                                   placeholder="e.g., https://zoom.us/j/123456789">
                        </div>
                        <div class="form-group">
                            <label for="description">Description</label>
                            <textarea id="description" name="description" 
                                      placeholder="Provide details about the class..."><?= $edit_schedule ? htmlspecialchars($edit_schedule['description']) : '' ?></textarea>
                        </div>
                        <button type="submit" class="btn-submit">
                            <i class="fas fa-<?= $edit_schedule ? 'save' : 'calendar-plus' ?>"></i> 
                            <?= $edit_schedule ? 'Update Schedule' : 'Schedule Class' ?>
                        </button>
                        <?php if ($edit_schedule): ?>
                            <a href="schedule_class.php" class="btn-cancel">
                                <i class="fas fa-times"></i> Cancel
                            </a>
                        <?php endif; ?>
                    </form>
                </div>
            </div>
        </main>
    </div>
    <script>
        // Capitalize first letter of each word for title field
        function capitalizeWords(str) {
            return str.replace(/\w\S*/g, function(txt) {
                return txt.charAt(0).toUpperCase() + txt.substr(1).toLowerCase();
            });
        }
        
        // Capitalize first letter only for description field
        function capitalizeFirstLetter(str) {
            return str.charAt(0).toUpperCase() + str.slice(1);
        }
        
        // Apply capitalization on blur for title field
        const titleField = document.getElementById('title');
        if (titleField) {
            titleField.addEventListener('blur', function() {
                this.value = capitalizeWords(this.value);
            });
        }
        
        // Apply capitalization on blur for description field
        const descriptionField = document.getElementById('description');
        if (descriptionField) {
            descriptionField.addEventListener('blur', function() {
                this.value = capitalizeFirstLetter(this.value);
            });
        }
        
        // Apply capitalization on form submission
        const form = document.getElementById('scheduleForm');
        if (form) {
            form.addEventListener('submit', function() {
                // Capitalize title field
                if (titleField) {
                    titleField.value = capitalizeWords(titleField.value);
                }
                
                // Capitalize description field
                if (descriptionField) {
                    descriptionField.value = capitalizeFirstLetter(descriptionField.value);
                }
            });
        }
        
        // Form validation
        if (form) {
            form.addEventListener('submit', function(e) {
                const title = document.getElementById('title').value;
                const classTime = document.getElementById('class_time').value;
                const classId = document.getElementById('class_id').value;
                
                // Basic validation
                if (title.length < 3) {
                    e.preventDefault();
                    alert('Class title must be at least 3 characters long');
                    return;
                }
                
                if (classId === '') {
                    e.preventDefault();
                    alert('Please select a class');
                    return;
                }
                
                if (classTime === '') {
                    e.preventDefault();
                    alert('Please select date and time');
                    return;
                }
                
                // Check if date is in the future
                const selectedDate = new Date(classTime);
                const now = new Date();
                if (selectedDate <= now) {
                    e.preventDefault();
                    alert('Please select a future date and time');
                    return;
                }
            });
        }
        
        // Set minimum datetime to now
        const now = new Date();
        now.setMinutes(now.getMinutes() - now.getTimezoneOffset());
        const classTimeInput = document.getElementById('class_time');
        if (classTimeInput) {
            classTimeInput.setAttribute('min', now.toISOString().slice(0, 16));
        }
        
        // Mobile menu toggle functionality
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