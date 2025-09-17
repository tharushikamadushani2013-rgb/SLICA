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
// Check if assignment ID is provided
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    $_SESSION['error'] = "Invalid assignment ID.";
    header("Location: schedule_assignments.php");
    exit();
}
$assignment_id = $_GET['id'];
// Get assignment details
$stmt = $pdo->prepare("SELECT a.*, c.name as class_name, c.subject, 
                             (SELECT COUNT(*) FROM assignment_submissions WHERE assignment_id = a.id) as submission_count
                      FROM assignments a
                      JOIN classes c ON a.class_id = c.id
                      WHERE a.id = ?");
$stmt->execute([$assignment_id]);
$assignment = $stmt->fetch();
if (!$assignment) {
    $_SESSION['error'] = "Assignment not found.";
    header("Location: schedule_assignments.php");
    exit();
}
// Check if assignment can be edited
$due_date_passed = (strtotime($assignment['due_date']) < time());
$has_submissions = ($assignment['submission_count'] > 0);
if ($due_date_passed || $has_submissions) {
    $_SESSION['error'] = "This assignment cannot be edited because " . 
                         ($due_date_passed ? "the due date has passed" : "students have already submitted work");
    header("Location: schedule_assignments.php");
    exit();
}
// Get all active classes for dropdown
$stmt = $pdo->query("SELECT id, name, subject FROM classes WHERE status = 'active' ORDER BY name");
$classes = $stmt->fetchAll();
// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $class_id = $_POST['class_id'];
    $title = capitalizeWords($_POST['title']);
    $description = capitalizeFirstLetter($_POST['description']);
    $due_date = $_POST['due_date'];
    $total_points = $_POST['total_points'];
    
    // Handle file upload if provided
    $file_path = $assignment['file_path']; // Keep existing file path by default
    $file_type = $assignment['file_type'];
    $file_size = $assignment['file_size'];
    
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
        
        // Delete old file if exists
        if (!empty($assignment['file_path']) && file_exists($assignment['file_path'])) {
            unlink($assignment['file_path']);
        }
        
        // Move file to upload directory
        if (!move_uploaded_file($file_tmp, $file_path)) {
            $_SESSION['error'] = "Error uploading file. Please try again.";
            header("Location: edit_assignment.php?id=" . $assignment_id);
            exit();
        }
    }
    
    try {
        // Save current record to history table before updating
        $stmt = $pdo->prepare("
            INSERT INTO assignments_history 
            (assignment_id, class_id, title, description, file_path, file_type, file_size, due_date, total_points, created_at, created_by, updated_at, updated_by, changed_by, change_type)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'edit')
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
        
        // Update assignment in database
        $stmt = $pdo->prepare("UPDATE assignments 
                              SET class_id = ?, title = ?, description = ?, file_path = ?, file_type = ?, file_size = ?, due_date = ?, total_points = ?, updated_at = NOW(), updated_by = ? 
                              WHERE id = ?");
        $stmt->execute([$class_id, $title, $description, $file_path, $file_type, $file_size, $due_date, $total_points, $_SESSION['user_id'], $assignment_id]);
        
        $_SESSION['success'] = "Assignment updated successfully!";
        header("Location: schedule_assignments.php");
        exit();
    } catch (PDOException $e) {
        $_SESSION['error'] = "Error updating assignment: " . $e->getMessage();
        header("Location: edit_assignment.php?id=" . $assignment_id);
        exit();
    }
}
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
    <title>Edit Assignment - Admin Portal</title>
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
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        .page-title h1 {
            font-size: 24px;
            color: #333;
            margin-bottom: 5px;
        }
        .page-title p {
            color: #666;
            font-size: 14px;
        }
        .content-container {
            display: grid;
            grid-template-columns: 1fr;
            gap: 20px;
        }
        .form-container {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            width: 100%;
            margin: 0 auto;
        }
        .section-header {
            display: flex;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 1px solid #f0f0f0;
        }
        .section-icon {
            width: 50px;
            height: 50px;
            border-radius: 12px;
            background: rgba(79, 172, 254, 0.1);
            color: #667eea;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 15px;
            font-size: 24px;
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
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #555;
            font-size: 14px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .form-control {
            width: 100%;
            padding: 12px;
            border: 2px solid #e1e5eb;
            border-radius: 10px;
            font-size: 14px;
            transition: all 0.3s ease;
            background: #f8f9fa;
        }
        .form-control:focus {
            outline: none;
            border-color: #667eea;
            background: white;
            box-shadow: 0 0 0 4px rgba(102, 126, 234, 0.1);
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
            padding: 30px 15px;
            border: 2px dashed #ddd;
            border-radius: 10px;
            cursor: pointer;
            transition: all 0.3s ease;
            text-align: center;
            background: #f8f9fa;
        }
        .file-upload-label:hover {
            border-color: #4facfe;
            background: rgba(79, 172, 254, 0.05);
        }
        .file-upload-label i {
            font-size: 28px;
            color: #4facfe;
            margin-right: 10px;
        }
        .file-info {
            margin-top: 10px;
            font-size: 13px;
            color: #666;
        }
        .current-file {
            margin-top: 10px;
            padding: 10px;
            background: #f8f9fa;
            border-radius: 8px;
            font-size: 13px;
            color: #555;
        }
        .current-file a {
            color: #4facfe;
            text-decoration: none;
            margin-left: 5px;
        }
        .current-file a:hover {
            text-decoration: underline;
        }
        .btn {
            padding: 12px 20px;
            border: none;
            border-radius: 10px;
            font-size: 14px;
            font-weight: 600;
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
            box-shadow: 0 10px 20px rgba(102, 126, 234, 0.3);
        }
        .btn-secondary {
            background: #e1e5eb;
            color: #666;
            width: 100%;
            margin-top: 12px;
        }
        .btn-secondary:hover {
            background: #d1d5db;
        }
        .alert {
            padding: 12px 15px;
            margin-bottom: 20px;
            border: 1px solid transparent;
            border-radius: 10px;
            display: flex;
            align-items: center;
        }
        .alert i {
            margin-right: 10px;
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
        .assignment-info {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 15px;
            border-radius: 15px;
            margin-bottom: 20px;
        }
        .assignment-info h3 {
            font-size: 18px;
            margin-bottom: 10px;
        }
        .assignment-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            font-size: 13px;
        }
        .meta-item {
            display: flex;
            align-items: center;
        }
        .meta-item i {
            margin-right: 5px;
        }
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
        }
        
        /* Media Queries */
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
                flex-direction: column;
                text-align: center;
                gap: 15px;
            }
            
            .form-row {
                grid-template-columns: 1fr;
            }
            
            .section-header {
                flex-direction: column;
                text-align: center;
            }
            
            .section-icon {
                margin-right: 0;
                margin-bottom: 10px;
            }
            
            .form-container {
                padding: 20px;
            }
            
            .assignment-meta {
                flex-direction: column;
                gap: 8px;
            }
            
            .file-upload-label {
                flex-direction: column;
                padding: 20px 15px;
            }
            
            .file-upload-label i {
                margin-right: 0;
                margin-bottom: 8px;
            }
        }
        
        @media (max-width: 480px) {
            .main-content {
                padding: 70px 10px 15px;
            }
            
            .page-header {
                padding: 15px;
            }
            
            .form-container {
                padding: 15px;
            }
            
            .section-title {
                font-size: 18px;
            }
            
            .form-control {
                padding: 10px;
                font-size: 13px;
            }
            
            .file-upload-label {
                padding: 15px;
            }
            
            .file-upload-label i {
                font-size: 24px;
            }
            
            .btn {
                padding: 10px 15px;
                font-size: 13px;
            }
            
            .assignment-info h3 {
                font-size: 16px;
            }
            
            .assignment-meta {
                font-size: 12px;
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
                <h1>Edit Assignment</h1>
                <button class="menu-toggle" id="menuToggle">
                    <i class="fas fa-bars"></i>
                </button>
            </div>
            
            <!-- Page Header -->
            <div class="page-header">
                <div class="page-title">
                    <h1>Edit Assignment</h1>
                    <p>Update assignment details</p>
                </div>
            </div>
            
            <!-- Content Container -->
            <div class="content-container">
                <!-- Edit Assignment Form -->
                <div class="form-container">
                    <div class="section-header">
                        <div class="section-icon">
                            <i class="fas fa-edit"></i>
                        </div>
                        <h3 class="section-title">Edit Assignment</h3>
                    </div>
                    
                    <?php if ($success_message): ?>
                        <div class="alert alert-success">
                            <i class="fas fa-check-circle"></i>
                            <?= $success_message ?>
                        </div>
                    <?php endif; ?>
                    
                    <?php if ($error_message): ?>
                        <div class="alert alert-danger">
                            <i class="fas fa-exclamation-circle"></i>
                            <?= $error_message ?>
                        </div>
                    <?php endif; ?>
                    
                    <!-- Assignment Info -->
                    <div class="assignment-info">
                        <h3><?= htmlspecialchars($assignment['title']) ?></h3>
                        <div class="assignment-meta">
                            <div class="meta-item">
                                <i class="fas fa-chalkboard"></i>
                                <?= htmlspecialchars($assignment['class_name']) ?>
                            </div>
                            <div class="meta-item">
                                <i class="fas fa-user-tie"></i>
                                <?= htmlspecialchars($assignment['subject']) ?>
                            </div>
                            <div class="meta-item">
                                <i class="fas fa-calendar"></i>
                                Due: <?= date('M d, Y H:i', strtotime($assignment['due_date'])) ?>
                            </div>
                        </div>
                    </div>
                    
                    <form method="post" enctype="multipart/form-data" id="editAssignmentForm">
                        <div class="form-group">
                            <label class="form-label" for="class_id">Select Class</label>
                            <select class="form-control" id="class_id" name="class_id" required>
                                <?php foreach ($classes as $class): ?>
                                    <option value="<?= $class['id'] ?>" <?= $assignment['class_id'] == $class['id'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($class['name']) ?> - <?= htmlspecialchars($class['subject']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label" for="title">Assignment Title</label>
                            <input type="text" class="form-control" id="title" name="title" 
                                   value="<?= htmlspecialchars($assignment['title']) ?>" required>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label" for="description">Description</label>
                            <textarea class="form-control" id="description" name="description" required><?= htmlspecialchars($assignment['description']) ?></textarea>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label class="form-label" for="due_date">Due Date & Time</label>
                                <input type="datetime-local" class="form-control" id="due_date" name="due_date" 
                                       value="<?= date('Y-m-d\TH:i', strtotime($assignment['due_date'])) ?>" required>
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label" for="total_points">Total Points</label>
                                <input type="number" class="form-control" id="total_points" name="total_points" 
                                       value="<?= $assignment['total_points'] ?>" min="1" required>
                            </div>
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
                            <?php if (!empty($assignment['file_path'])): ?>
                                <div class="current-file">
                                    <i class="fas fa-file"></i> Current file: 
                                    <a href="<?= htmlspecialchars($assignment['file_path']) ?>" target="_blank">
                                        <?= basename($assignment['file_path']) ?>
                                    </a>
                                    <span style="color: #666; font-size: 12px; margin-left: 10px;">
                                        (Uploading a new file will replace the current one)
                                    </span>
                                </div>
                            <?php endif; ?>
                        </div>
                        
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save"></i> Update Assignment
                        </button>
                        
                        <a href="schedule_assignments.php" class="btn btn-secondary">
                            <i class="fas fa-times"></i> Cancel
                        </a>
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
        const form = document.getElementById('editAssignmentForm');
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
    </script>
</body>
</html>