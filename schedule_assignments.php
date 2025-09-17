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
    $stmt = $pdo->query("DESCRIBE assignments");
    $columns = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    if (!in_array('created_at', $columns)) {
        $pdo->exec("ALTER TABLE assignments ADD COLUMN created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP");
    }
    
    if (!in_array('created_by', $columns)) {
        $pdo->exec("ALTER TABLE assignments ADD COLUMN created_by INT NOT NULL");
    }
    
    if (!in_array('updated_at', $columns)) {
        $pdo->exec("ALTER TABLE assignments ADD COLUMN updated_at DATETIME NULL");
    }
    
    if (!in_array('updated_by', $columns)) {
        $pdo->exec("ALTER TABLE assignments ADD COLUMN updated_by INT NULL");
    }
} catch (PDOException $e) {
    die("Database schema error: " . $e->getMessage());
}
// Create assignments_history table if it doesn't exist
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS assignments_history (
        id INT AUTO_INCREMENT PRIMARY KEY,
        assignment_id INT NOT NULL,
        class_id INT NOT NULL,
        title VARCHAR(255) NOT NULL,
        description TEXT,
        file_path VARCHAR(255),
        file_type VARCHAR(100),
        file_size INT,
        due_date DATETIME NOT NULL,
        total_points INT NOT NULL,
        created_at DATETIME NOT NULL,
        created_by INT NOT NULL,
        updated_at DATETIME NULL,
        updated_by INT NULL,
        changed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        changed_by INT NOT NULL,
        change_type ENUM('create', 'edit', 'delete') NOT NULL,
        FOREIGN KEY (assignment_id) REFERENCES assignments(id) ON DELETE CASCADE,
        FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE,
        FOREIGN KEY (created_by) REFERENCES users(id),
        FOREIGN KEY (updated_by) REFERENCES users(id),
        FOREIGN KEY (changed_by) REFERENCES users(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
} catch (PDOException $e) {
    die("Error creating assignments_history table: " . $e->getMessage());
}
// Handle assignment creation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_assignment'])) {
    $class_id = $_POST['class_id'];
    $title = capitalizeWords($_POST['title']);
    $description = capitalizeFirstLetter($_POST['description']);
    $due_date = $_POST['due_date'];
    $total_points = $_POST['total_points'];
    
    // Handle file upload if provided
    $file_path = null;
    $file_type = null;
    $file_size = null;
    
    if (isset($_FILES['assignment_file']) && $_FILES['assignment_file']['error'] === UPLOAD_ERR_OK) {
        $file = $_FILES['assignment_file'];
        $file_name = $file['name'];
        $file_tmp = $file['tmp_name'];
        $file_size = $file['size'];
        $file_type = $file['type'];
        
        // Create directory if it doesn't exist
        $upload_dir = '../uploads/assignments/';
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0755, true);
        }
        
        // Generate unique filename
        $file_ext = pathinfo($file_name, PATHINFO_EXTENSION);
        $new_file_name = 'assignment_' . time() . '_' . mt_rand(1000, 9999) . '.' . $file_ext;
        $file_path = $upload_dir . $new_file_name;
        
        // Move file to upload directory
        if (!move_uploaded_file($file_tmp, $file_path)) {
            $_SESSION['error'] = "Error uploading file. Please try again.";
            header("Location: schedule_assignments.php");
            exit();
        }
    }
    
    // Insert assignment into database
    $stmt = $pdo->prepare("INSERT INTO assignments (class_id, title, description, file_path, file_type, file_size, due_date, total_points, created_by) 
                          VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->execute([$class_id, $title, $description, $file_path, $file_type, $file_size, $due_date, $total_points, $_SESSION['user_id']]);
    
    $new_assignment_id = $pdo->lastInsertId();
    
    // Save new record to history table
    $stmt = $pdo->prepare("
        INSERT INTO assignments_history 
        (assignment_id, class_id, title, description, file_path, file_type, file_size, due_date, total_points, created_at, created_by, changed_by, change_type)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, ?, 'create')
    ");
    $stmt->execute([
        $new_assignment_id,
        $class_id,
        $title,
        $description,
        $file_path,
        $file_type,
        $file_size,
        $due_date,
        $total_points,
        $_SESSION['user_id'],
        $_SESSION['user_id']
    ]);
    
    $_SESSION['success'] = "Assignment created successfully!";
    header("Location: schedule_assignments.php");
    exit();
}
// Handle assignment deletion
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $assignment_id = $_GET['delete'];
    
    // Get assignment details to check conditions and delete file if exists
    $stmt = $pdo->prepare("SELECT a.*, (SELECT COUNT(*) FROM assignment_submissions WHERE assignment_id = a.id) as submission_count 
                           FROM assignments a WHERE a.id = ?");
    $stmt->execute([$assignment_id]);
    $assignment = $stmt->fetch();
    
    if (!$assignment) {
        $_SESSION['error'] = "Assignment not found.";
        header("Location: schedule_assignments.php");
        exit();
    }
    
    // Check if assignment has submissions or due date has passed
    $submission_count = $assignment['submission_count'];
    $due_date_passed = (strtotime($assignment['due_date']) < time());
    
    if ($submission_count > 0) {
        $_SESSION['error'] = "Cannot delete assignment: It has student submissions.";
        header("Location: schedule_assignments.php");
        exit();
    }
    
    if ($due_date_passed) {
        $_SESSION['error'] = "Cannot delete assignment: The due date has passed.";
        header("Location: schedule_assignments.php");
        exit();
    }
    
    // Save record to history table before deletion
    $stmt = $pdo->prepare("
        INSERT INTO assignments_history 
        (assignment_id, class_id, title, description, file_path, file_type, file_size, due_date, total_points, created_at, created_by, updated_at, updated_by, changed_by, change_type)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'delete')
    ");
    $stmt->execute([
        $assignment['id'],
        $assignment['class_id'],
        $assignment['title'],
        $assignment['description'],
        $assignment['file_path'],
        $assignment['file_type'],
        $assignment['file_size'],
        $assignment['due_date'],
        $assignment['total_points'],
        $assignment['created_at'],
        $assignment['created_by'],
        $assignment['updated_at'],
        $assignment['updated_by'],
        $_SESSION['user_id']
    ]);
    
    // Delete file if exists
    if (!empty($assignment['file_path']) && file_exists($assignment['file_path'])) {
        unlink($assignment['file_path']);
    }
    
    // Delete assignment from database
    $stmt = $pdo->prepare("DELETE FROM assignments WHERE id = ?");
    $stmt->execute([$assignment_id]);
    
    $_SESSION['success'] = "Assignment deleted successfully!";
    header("Location: schedule_assignments.php");
    exit();
}
// Get active classes only for dropdown
$stmt = $pdo->query("SELECT id, name, subject FROM classes WHERE status = 'active' ORDER BY name");
$classes = $stmt->fetchAll();
// Get all assignments with class info and submission count
$stmt = $pdo->query("SELECT a.*, c.name as class_name, c.subject, 
                             (SELECT COUNT(*) FROM assignment_submissions WHERE assignment_id = a.id) as submission_count
                      FROM assignments a
                      JOIN classes c ON a.class_id = c.id
                      ORDER BY a.due_date DESC");
$assignments = $stmt->fetchAll();
// Get messages from session
$success_message = isset($_SESSION['success']) ? $_SESSION['success'] : '';
$error_message = isset($_SESSION['error']) ? $_SESSION['error'] : '';
unset($_SESSION['success']);
unset($_SESSION['error']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Schedule Assignments - Admin Portal</title>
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
        .content-container {
            display: grid;
            grid-template-columns: 1fr;
            gap: 25px;
        }
        .form-container, .table-container {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
        }
        .section-header {
            display: flex;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 1px solid #f0f0f0;
        }
        .section-icon {
            width: 40px;
            height: 40px;
            border-radius: 10px;
            background: rgba(79, 172, 254, 0.1);
            color: #667eea;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 15px;
            font-size: 18px;
        }
        .section-title {
            font-size: 20px;
            font-weight: 600;
            color: #333;
        }
        .form-group {
            margin-bottom: 20px;
        }
        .form-label {
            display: flex;
            align-items: center;
            margin-bottom: 8px;
            font-weight: 500;
            color: #555;
        }
        .form-control {
            width: 100%;
            padding: 12px 15px;
            border: 1px solid #ddd;
            border-radius: 8px;
            font-size: 14px;
            transition: border-color 0.3s ease;
        }
        .form-control:focus {
            border-color: #4facfe;
            outline: none;
            box-shadow: 0 0 0 3px rgba(79, 172, 254, 0.1);
        }
        textarea.form-control {
            resize: vertical;
            min-height: 100px;
        }
        .file-upload {
            position: relative;
            overflow: hidden;
            display: inline-block;
            width: 100%;
        }
        .file-upload input[type=file] {
            position: absolute;
            left: -9999px;
        }
        .file-upload-label {
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 40px 15px;
            border: 2px dashed #ddd;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.3s ease;
            text-align: center;
        }
        .file-upload-label:hover {
            border-color: #4facfe;
            background: rgba(79, 172, 254, 0.05);
        }
        .file-upload-label i {
            font-size: 24px;
            color: #4facfe;
            margin-right: 10px;
        }
        .file-info {
            margin-top: 10px;
            font-size: 14px;
            color: #666;
        }
        .btn {
            padding: 12px 20px;
            border: none;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        .btn i {
            margin-right: 8px;
        }
        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            width: 100%;
        }
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(79, 172, 254, 0.4);
        }
        .btn-sm {
            padding: 6px 12px;
            font-size: 12px;
        }
        .btn-danger {
            background: #dc3545;
            color: white;
        }
        .btn-danger:hover {
            background: #c82333;
        }
        .btn-info {
            background: #ffc107;
            color: black;
        }
        .btn-info:hover {
            background: #138496;
        }
        .btn-secondary {
            background: #6c757d;
            color: white;
        }
        .btn-secondary:hover {
            background: #5a6268;
        }
        .table-responsive {
            overflow-x: auto;
        }
        .data-table {
            width: 100%;
            border-collapse: collapse;
        }
        .data-table th,
        .data-table td {
            padding: 12px 15px;
            text-align: left;
            border-bottom: 1px solid #f0f0f0;
        }
        .data-table th {
            background: #f8f9fa;
            font-weight: 600;
            color: #555;
            font-size: 14px;
        }
        .data-table td {
            font-size: 14px;
        }
        .data-table tr:hover {
            background: #f8f9fa;
        }
        .status-badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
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
        .file-link {
            color: #4facfe;
            text-decoration: none;
        }
        .file-link:hover {
            text-decoration: underline;
        }
        .action-buttons {
            display: flex;
            gap: 5px;
        }
        .alert {
            padding: 15px;
            margin-bottom: 20px;
            border: 1px solid transparent;
            border-radius: 8px;
        }
        .alert-success {
            color: #155724;
            background-color: #d4edda;
            border-color: #c3e6cb;
        }
        .alert-danger {
            color: #721c24;
            background-color: #f8d7da;
            border-color: #f5c6cb;
        }
        .alert-info {
            color: #0c5460;
            background-color: #d1ecf1;
            border-color: #bee5eb;
        }
        .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: #999;
        }
        .empty-state i {
            font-size: 48px;
            margin-bottom: 15px;
            opacity: 0.5;
        }
        .overdue {
            color: #dc3545;
            font-weight: 500;
        }
        .locked-assignment {
            color: #6c757d;
            font-style: italic;
            font-size: 12px;
        }
        /* Required field asterisk style */
        .required {
            color: #ff4757;
            margin-left: 3px;
            font-weight: bold;
        }
        /* Mobile Responsiveness */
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
                padding: 15px;
            }
            
            .page-title h1 {
                font-size: 20px;
            }
            
            .page-title p {
                font-size: 14px;
            }
            
            .form-container, .table-container {
                padding: 15px;
            }
            
            .section-header {
                margin-bottom: 15px;
                padding-bottom: 10px;
            }
            
            .section-icon {
                width: 35px;
                height: 35px;
                font-size: 16px;
            }
            
            .section-title {
                font-size: 18px;
            }
            
            .form-group {
                margin-bottom: 15px;
            }
            
            .form-label {
                font-size: 13px;
            }
            
            .form-control {
                padding: 10px 12px;
                font-size: 13px;
            }
            
            .file-upload-label {
                padding: 30px 15px;
            }
            
            .file-upload-label i {
                font-size: 20px;
            }
            
            .btn {
                padding: 10px 15px;
                font-size: 13px;
            }
            
            .data-table th,
            .data-table td {
                padding: 8px 10px;
                font-size: 12px;
            }
            
            .action-buttons {
                flex-direction: column;
                gap: 3px;
            }
            
            .btn-sm {
                padding: 5px 8px;
                font-size: 11px;
            }
            
            .alert {
                padding: 10px 12px;
                font-size: 13px;
            }
        }
        
        @media (max-width: 480px) {
            .main-content {
                padding: 70px 10px 15px;
            }
            
            .page-header {
                padding: 12px 15px;
            }
            
            .page-title h1 {
                font-size: 18px;
            }
            
            .page-title p {
                font-size: 13px;
            }
            
            .form-container, .table-container {
                padding: 12px;
            }
            
            .section-icon {
                width: 30px;
                height: 30px;
                font-size: 14px;
            }
            
            .section-title {
                font-size: 16px;
            }
            
            .form-control {
                padding: 8px 10px;
                font-size: 12px;
            }
            
            .file-upload-label {
                padding: 25px 10px;
            }
            
            .file-upload-label i {
                font-size: 18px;
            }
            
            .btn {
                padding: 8px 12px;
                font-size: 12px;
            }
            
            .data-table th,
            .data-table td {
                padding: 6px 8px;
                font-size: 11px;
            }
            
            .alert {
                padding: 8px 10px;
                font-size: 12px;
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
                <h1>Schedule Assignments</h1>
                <button class="menu-toggle" id="menuToggle">
                    <i class="fas fa-bars"></i>
                </button>
            </div>
            
            <!-- Page Header -->
            <div class="page-header">
                <div class="page-title">
                    <h1>Schedule Assignments</h1>
                    <p>Create and manage assignments for classes</p>
                </div>
            </div>
            
            <!-- Content Container -->
            <div class="content-container">
                <!-- Assignment Form -->
                <div class="form-container">
                    <div class="section-header">
                        <div class="section-icon">
                            <i class="fas fa-plus-circle"></i>
                        </div>
                        <h3 class="section-title">Create New Assignment</h3>
                    </div>
                    
                    <?php if ($success_message): ?>
                        <div class="alert alert-success"><?= $success_message ?></div>
                    <?php endif; ?>
                    
                    <?php if ($error_message): ?>
                        <div class="alert alert-danger"><?= $error_message ?></div>
                    <?php endif; ?>
                    
                    <form method="post" enctype="multipart/form-data" id="assignmentForm">
                        <div class="form-group">
                            <label class="form-label" for="class_id">Select Class<span class="required">*</span></label>
                            <select class="form-control" id="class_id" name="class_id" required>
                                <option value="">Choose a class...</option>
                                <?php foreach ($classes as $class): ?>
                                    <option value="<?= $class['id'] ?>"><?= htmlspecialchars($class['name']) ?> - <?= htmlspecialchars($class['subject']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label" for="title">Assignment Title<span class="required">*</span></label>
                            <input type="text" class="form-control" id="title" name="title" required>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label" for="description">Description<span class="required">*</span></label>
                            <textarea class="form-control" id="description" name="description" required></textarea>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label" for="due_date">Due Date & Time<span class="required">*</span></label>
                            <input type="datetime-local" class="form-control" id="due_date" name="due_date" required>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label" for="total_points">Total Points<span class="required">*</span></label>
                            <input type="number" class="form-control" id="total_points" name="total_points" value="100" min="1" required>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Assignment File (Optional)</label>
                            <div class="file-upload">
                                <label for="assignment_file" class="file-upload-label">
                                    <i class="fas fa-cloud-upload-alt"></i>
                                    <span>Click to upload or drag and drop</span>
                                </label>
                                <input type="file" id="assignment_file" name="assignment_file" accept=".pdf,.doc,.docx,.ppt,.pptx,.txt,.zip">
                            </div>
                            <div class="file-info">
                                Supported formats: PDF, DOC, DOCX, PPT, PPTX, TXT, ZIP
                            </div>
                        </div>
                        
                        <button type="submit" name="create_assignment" class="btn btn-primary">
                            <i class="fas fa-plus"></i> Create Assignment
                        </button>
                    </form>
                </div>
                
                <!-- Assignments Table -->
                <div class="table-container">
                    <div class="section-header">
                        <div class="section-icon">
                            <i class="fas fa-list"></i>
                        </div>
                        <h3 class="section-title">All Assignments</h3>
                    </div>
                    
                    <?php if (empty($assignments)): ?>
                        <div class="empty-state">
                            <i class="fas fa-tasks"></i>
                            <p>No assignments scheduled yet.</p>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Title</th>
                                        <th>Class</th>
                                        <th>Due Date</th>
                                        <th>Points</th>
                                        <th>Submissions</th>
                                        <th>File</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($assignments as $assignment): ?>
                                        <?php 
                                        $due_date_passed = (strtotime($assignment['due_date']) < time());
                                        $has_submissions = ($assignment['submission_count'] > 0);
                                        $can_edit = !$due_date_passed && !$has_submissions;
                                        ?>
                                        <tr>
                                            <td><?= htmlspecialchars($assignment['title']) ?></td>
                                            <td><?= htmlspecialchars($assignment['class_name']) ?></td>
                                            <td>
                                                <?= date('M d, Y H:i', strtotime($assignment['due_date'])) ?>
                                                <?php if ($due_date_passed): ?>
                                                    <span class="overdue">(Overdue)</span>
                                                <?php endif; ?>
                                            </td>
                                            <td><?= $assignment['total_points'] ?></td>
                                            <td><?= $assignment['submission_count'] ?></td>
                                            <td>
                                                <?php if (!empty($assignment['file_path'])): ?>
                                                    <a href="<?= htmlspecialchars($assignment['file_path']) ?>" target="_blank" class="file-link">
                                                        <i class="fas fa-file"></i> View
                                                    </a>
                                                <?php else: ?>
                                                    <span class="text-muted">No file</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <div class="action-buttons">
                                                    <?php if ($can_edit): ?>
                                                        <a href="edit_assignment.php?id=<?= $assignment['id'] ?>" class="btn btn-sm btn-info">
                                                            <i class="fas fa-edit"></i>
                                                        </a>
                                                        <a href="schedule_assignments.php?delete=<?= $assignment['id'] ?>" 
                                                           class="btn btn-sm btn-danger"
                                                           onclick="return confirm('Are you sure you want to delete this assignment?')">
                                                            <i class="fas fa-trash"></i>
                                                        </a>
                                                    <?php else: ?>
                                                        <span class="locked-assignment">
                                                            <i class="fas fa-lock"></i> Locked
                                                        </span>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        
                        <div class="alert alert-info" style="margin-top: 20px;">
                            <i class="fas fa-info-circle"></i> 
                            <strong>Note:</strong> Assignments cannot be edited or deleted once students have submitted work or after the due date has passed.
                        </div>
                    <?php endif; ?>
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
        const form = document.getElementById('assignmentForm');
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
        
        // Display selected file name
        document.getElementById('assignment_file').addEventListener('change', function() {
            const fileName = this.files[0]?.name || 'No file chosen';
            const label = document.querySelector('.file-upload-label span');
            label.textContent = fileName;
        });
        
        // Set minimum date to current date/time
        const now = new Date();
        const year = now.getFullYear();
        const month = String(now.getMonth() + 1).padStart(2, '0');
        const day = String(now.getDate()).padStart(2, '0');
        const hours = String(now.getHours()).padStart(2, '0');
        const minutes = String(now.getMinutes()).padStart(2, '0');
        
        const minDateTime = `${year}-${month}-${day}T${hours}:${minutes}`;
        document.getElementById('due_date').setAttribute('min', minDateTime);
        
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