<?php
// Enable error reporting
ini_set('display_errors', 1);
error_reporting(E_ALL);
// Start session
session_start();
// Check if user is logged in and is a student
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'student') {
    header("Location: ../auth/login.php");
    exit();
}
// Include database configuration
require_once '../config/db.php';
// Check if database connection is established
if (!isset($pdo) || $pdo === null) {
    die("Database connection not established.");
}
// Get student info
$stmt = $pdo->prepare("SELECT * FROM students WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$student = $stmt->fetch();
// Check if student record exists
if (!$student) {
    die("Student record not found. Please contact the administrator.");
}
// Ensure student ID is available
if (!isset($student['id'])) {
    die("Student ID is missing in the student record. Please contact the administrator.");
}
$studentId = $student['id'];
// Get assignment ID from URL
$assignmentId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($assignmentId <= 0) {
    die("Invalid assignment ID.");
}
// Get assignment details
$stmt = $pdo->prepare("SELECT a.*, c.name as class_name, c.id as class_id 
                      FROM assignments a 
                      JOIN classes c ON a.class_id = c.id 
                      WHERE a.id = ?");
$stmt->execute([$assignmentId]);
$assignment = $stmt->fetch();
// Check if assignment exists
if (!$assignment) {
    die("Assignment not found.");
}
// Check if student is enrolled in this class
$stmt = $pdo->prepare("SELECT * FROM enrollments WHERE student_id = ? AND class_id = ?");
$stmt->execute([$studentId, $assignment['class_id']]);
$enrollment = $stmt->fetch();
if (!$enrollment) {
    die("You are not enrolled in this class.");
}
// Check if assignment is overdue
$isOverdue = (strtotime($assignment['due_date']) < time());
// Check if student has submitted this assignment
$submission = null;
$assignmentSubmissionsTableExists = in_array('assignment_submissions', $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN));
if ($assignmentSubmissionsTableExists) {
    $stmt = $pdo->prepare("SELECT * FROM assignment_submissions WHERE assignment_id = ? AND student_id = ?");
    $stmt->execute([$assignmentId, $studentId]);
    $submission = $stmt->fetch();
}
// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$isOverdue) {
    // Check if file was uploaded
    if (isset($_FILES['assignment_file']) && $_FILES['assignment_file']['error'] === UPLOAD_ERR_OK) {
        $file = $_FILES['assignment_file'];
        $fileName = $file['name'];
        $fileTmpName = $file['tmp_name'];
        $fileSize = $file['size'];
        $fileError = $file['error'];
        $fileType = $file['type'];
        
        // Get file extension
        $fileExt = explode('.', $fileName);
        $fileActualExt = strtolower(end($fileExt));
        
        // Allowed file types
        $allowed = array('pdf', 'doc', 'docx', 'txt', 'jpg', 'jpeg', 'png');
        
        if (in_array($fileActualExt, $allowed)) {
            if ($fileError === 0) {
                if ($fileSize < 10000000) { // 10MB limit
                    $fileNameNew = uniqid('assignment_', true) . "." . $fileActualExt;
                    $fileDestination = '../uploads/assignments/' . $fileNameNew;
                    
                    // Move file to uploads directory
                    if (move_uploaded_file($fileTmpName, $fileDestination)) {
                        // Save submission to database
                        if ($submission) {
                            // Update existing submission
                            $stmt = $pdo->prepare("UPDATE assignment_submissions SET 
                                                  file_path = ?, 
                                                  file_type = ?, 
                                                  file_size = ?, 
                                                  submission_date = NOW(), 
                                                  status = 'submitted',
                                                  updated_at = NOW(),
                                                  updated_by = ? 
                                                  WHERE id = ?");
                            $stmt->execute([
                                $fileDestination, 
                                $fileType, 
                                $fileSize, 
                                $_SESSION['user_id'],
                                $submission['id']
                            ]);
                        } else {
                            // Insert new submission
                            $stmt = $pdo->prepare("INSERT INTO assignment_submissions (
                                                  assignment_id, 
                                                  student_id, 
                                                  file_path, 
                                                  file_type, 
                                                  file_size, 
                                                  submission_date, 
                                                  status, 
                                                  created_at, 
                                                  created_by
                                                ) VALUES (?, ?, ?, ?, ?, NOW(), 'submitted', NOW(), ?)");
                            $stmt->execute([
                                $assignmentId, 
                                $studentId, 
                                $fileDestination, 
                                $fileType, 
                                $fileSize,
                                $_SESSION['user_id']
                            ]);
                        }
                        
                        // Redirect to view assignment page with success message
                        header("Location: view_assignment.php?id=$assignmentId&success=1");
                        exit();
                    } else {
                        $uploadError = "There was an error uploading your file.";
                    }
                } else {
                    $uploadError = "Your file is too big. Maximum size is 10MB.";
                }
            } else {
                $uploadError = "There was an error uploading your file.";
            }
        } else {
            $uploadError = "You cannot upload files of this type. Allowed types: PDF, DOC, DOCX, TXT, JPG, JPEG, PNG.";
        }
    } else {
        $uploadError = "Please select a file to upload.";
    }
}
// Format due date
$dueDate = date('M d, Y', strtotime($assignment['due_date']));
$dueTime = date('h:i A', strtotime($assignment['due_date']));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Submit Assignment - Student Portal</title>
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
        .sidebar {
            width: 260px;
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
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
            color: #4facfe;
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
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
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
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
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
            box-shadow: 0 5px 15px rgba(79, 172, 254, 0.4);
        }
        
        .page-header {
            background: white;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 25px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            display: flex;
            align-items: center;
            justify-content: space-between;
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
        .back-btn {
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
            color: white;
            border: none;
            border-radius: 10px;
            padding: 10px 20px;
            font-size: 15px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
        }
        .back-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(79, 172, 254, 0.4);
        }
        .back-btn i {
            margin-right: 8px;
        }
        .submission-container {
            background: white;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            overflow: hidden;
            margin-bottom: 25px;
            width: 100%;
            margin-left: auto;
            margin-right: auto;
        }
        .submission-header {
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
            color: white;
            padding: 25px;
            text-align: center;
        }
        .submission-header h2 {
            font-size: 28px;
            font-weight: 700;
            margin-bottom: 10px;
        }
        .submission-header p {
            font-size: 16px;
            opacity: 0.9;
        }
        .submission-body {
            padding: 30px;
        }
        .assignment-info {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 25px;
        }
        .info-row {
            display: flex;
            margin-bottom: 12px;
        }
        .info-row:last-child {
            margin-bottom: 0;
        }
        .info-label {
            font-weight: 600;
            width: 120px;
            color: #555;
        }
        .info-value {
            flex: 1;
            color: #333;
        }
        .submission-form {
            margin-bottom: 25px;
        }
        .form-title {
            font-size: 20px;
            font-weight: 600;
            margin-bottom: 20px;
            color: #333;
            display: flex;
            align-items: center;
        }
        .form-title i {
            margin-right: 10px;
            color: #4facfe;
        }
        .form-group {
            margin-bottom: 25px;
        }
        .form-label {
            display: block;
            font-weight: 600;
            margin-bottom: 10px;
            color: #555;
            font-size: 16px;
        }
        .file-input-wrapper {
            position: relative;
            overflow: hidden;
            display: inline-block;
            width: 100%;
        }
        .file-input {
            position: absolute;
            left: 0;
            top: 0;
            opacity: 0;
            width: 100%;
            height: 100%;
            cursor: pointer;
        }
        .file-input-button {
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 30px;
            border: 2px dashed #4facfe;
            border-radius: 10px;
            background: rgba(79, 172, 254, 0.05);
            color: #4facfe;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s ease;
            text-align: center;
        }
        .file-input-button:hover {
            background: rgba(79, 172, 254, 0.1);
        }
        .file-input-button i {
            margin-right: 10px;
            font-size: 24px;
        }
        .file-input-text {
            font-size: 18px;
            font-weight: 600;
            margin-bottom: 5px;
        }
        .file-input-subtext {
            font-size: 14px;
            opacity: 0.8;
        }
        .file-name {
            margin-top: 15px;
            font-size: 16px;
            color: #666;
            text-align: center;
            padding: 10px;
            background: #f8f9fa;
            border-radius: 8px;
        }
        .submit-btn {
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            color: white;
            border: none;
            border-radius: 10px;
            padding: 15px 30px;
            font-size: 18px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            width: 100%;
            justify-content: center;
        }
        .submit-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(40, 167, 69, 0.4);
        }
        .submit-btn i {
            margin-right: 10px;
            font-size: 20px;
        }
        .alert {
            padding: 15px 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
        }
        .alert i {
            margin-right: 10px;
            font-size: 20px;
        }
        .alert-danger {
            background: #f8d7da;
            color: #721c24;
        }
        .alert-warning {
            background: #fff3cd;
            color: #856404;
        }
        .file-types {
            background: #e9ecef;
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 20px;
        }
        .file-types-title {
            font-weight: 600;
            margin-bottom: 10px;
            color: #555;
        }
        .file-types-list {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
        }
        .file-type {
            background: white;
            border-radius: 20px;
            padding: 5px 12px;
            font-size: 14px;
            font-weight: 500;
            color: #4facfe;
            border: 1px solid #4facfe;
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
        .empty-state h3 {
            font-size: 18px;
            margin-bottom: 5px;
            color: #666;
        }
        .empty-state p {
            font-size: 14px;
        }
        
        /* Media Queries */
        @media (max-width: 1200px) {
            .submission-header h2 {
                font-size: 24px;
            }
            .page-title h1 {
                font-size: 24px;
            }
        }
        
        @media (max-width: 992px) {
            .submission-header h2 {
                font-size: 22px;
            }
            .page-title h1 {
                font-size: 22px;
            }
            .form-title {
                font-size: 18px;
            }
            .file-input-text {
                font-size: 16px;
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
                flex-direction: column;
                text-align: center;
                padding: 20px;
            }
            
            .back-btn {
                margin-top: 15px;
                align-self: stretch;
            }
            
            .submission-container {
                margin-bottom: 20px;
            }
            
            .submission-header {
                padding: 20px;
            }
            
            .submission-header h2 {
                font-size: 20px;
            }
            
            .submission-body {
                padding: 20px;
            }
            
            .info-row {
                flex-direction: column;
            }
            
            .info-label {
                width: 100%;
                margin-bottom: 5px;
            }
            
            .file-input-button {
                padding: 20px;
            }
            
            .file-input-button i {
                font-size: 20px;
            }
            
            .file-input-text {
                font-size: 16px;
            }
            
            .submit-btn {
                padding: 12px 20px;
                font-size: 16px;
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
                font-size: 20px;
            }
            
            .submission-container {
                margin-bottom: 15px;
            }
            
            .submission-header {
                padding: 15px;
            }
            
            .submission-header h2 {
                font-size: 18px;
            }
            
            .submission-body {
                padding: 15px;
            }
            
            .assignment-info {
                padding: 15px;
                margin-bottom: 15px;
            }
            
            .file-types {
                padding: 12px;
                margin-bottom: 15px;
            }
            
            .file-types-list {
                gap: 8px;
            }
            
            .file-type {
                padding: 4px 10px;
                font-size: 12px;
            }
            
            .file-input-button {
                padding: 15px;
            }
            
            .file-input-button i {
                display: block;
                margin-right: 0;
                margin-bottom: 10px;
                font-size: 24px;
            }
            
            .file-input-text {
                font-size: 14px;
                margin-bottom: 3px;
            }
            
            .file-input-subtext {
                font-size: 12px;
            }
            
            .submit-btn {
                padding: 10px 15px;
                font-size: 14px;
            }
            
            .alert {
                padding: 12px 15px;
            }
            
            .alert i {
                font-size: 18px;
            }
        }
    </style>
</head>
<body>
    <div class="dashboard-container">
        <!-- Sidebar -->
        <?php require_once 'student_sidebar.php'; ?>
        
        <!-- Main Content -->
        <main class="main-content">
            <!-- Mobile Header -->
            <div class="mobile-header">
                <div class="welcome-text">
                    <h1>Submit Assignment</h1>
                </div>
                <button class="menu-toggle" id="menuToggle">
                    <i class="fas fa-bars"></i>
                </button>
            </div>
            
            <!-- Page Header -->
            <div class="page-header">
                <div class="page-title">
                    <h1>Submit Assignment</h1>
                    <p>Upload your completed assignment</p>
                </div>
                <a href="view_assignment.php?id=<?php echo $assignmentId; ?>" class="back-btn">
                    <i class="fas fa-arrow-left"></i> Back to Assignment
                </a>
            </div>
            
            <!-- Submission Container -->
            <div class="submission-container">
                <!-- Submission Header -->
                <div class="submission-header">
                    <h2><?php echo htmlspecialchars($assignment['title']); ?></h2>
                    <p><?php echo htmlspecialchars($assignment['class_name']); ?></p>
                </div>
                
                <!-- Submission Body -->
                <div class="submission-body">
                    <!-- Error Message -->
                    <?php if (isset($uploadError)): ?>
                        <div class="alert alert-danger">
                            <i class="fas fa-exclamation-circle"></i>
                            <?php echo $uploadError; ?>
                        </div>
                    <?php endif; ?>
                    
                    <!-- Assignment Info -->
                    <div class="assignment-info">
                        <div class="info-row">
                            <div class="info-label">Class:</div>
                            <div class="info-value"><?php echo htmlspecialchars($assignment['class_name']); ?></div>
                        </div>
                        <div class="info-row">
                            <div class="info-label">Due Date:</div>
                            <div class="info-value"><?php echo $dueDate; ?> at <?php echo $dueTime; ?></div>
                        </div>
                        <div class="info-row">
                            <div class="info-label">Status:</div>
                            <div class="info-value">
                                <?php if ($submission): ?>
                                    <span style="color: #28a745; font-weight: 600;">Previously Submitted</span>
                                <?php else: ?>
                                    <span style="color: #ffc107; font-weight: 600;">Not Submitted</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Overdue Warning -->
                    <?php if ($isOverdue): ?>
                        <div class="alert alert-warning">
                            <i class="fas fa-exclamation-triangle"></i>
                            This assignment has passed its due date and is no longer accepting submissions.
                        </div>
                        <div class="empty-state">
                            <i class="fas fa-lock"></i>
                            <h3>Assignment Closed</h3>
                            <p>The submission period for this assignment has ended.</p>
                        </div>
                    <?php else: ?>
                        <!-- File Types -->
                        <div class="file-types">
                            <div class="file-types-title">Accepted File Types:</div>
                            <div class="file-types-list">
                                <div class="file-type">PDF</div>
                                <div class="file-type">DOC</div>
                                <div class="file-type">DOCX</div>
                                <div class="file-type">TXT</div>
                                <div class="file-type">JPG</div>
                                <div class="file-type">JPEG</div>
                                <div class="file-type">PNG</div>
                            </div>
                            <div style="margin-top: 10px; font-size: 14px; color: #666;">
                                Maximum file size: 10MB
                            </div>
                        </div>
                        
                        <!-- Submission Form -->
                        <div class="submission-form">
                            <h3 class="form-title">
                                <i class="fas fa-cloud-upload-alt"></i>
                                <?php echo $submission ? 'Resubmit Assignment' : 'Submit Assignment'; ?>
                            </h3>
                            <form action="submit_assignment.php?id=<?php echo $assignmentId; ?>" method="post" enctype="multipart/form-data">
                                <div class="form-group">
                                    <label class="form-label">Select Your Assignment File</label>
                                    <div class="file-input-wrapper">
                                        <input type="file" name="assignment_file" id="assignment_file" class="file-input" required>
                                        <label for="assignment_file" class="file-input-button">
                                            <i class="fas fa-cloud-upload-alt"></i>
                                            <div>
                                                <div class="file-input-text">Choose File</div>
                                                <div class="file-input-subtext">Click to browse or drag and drop</div>
                                            </div>
                                        </label>
                                    </div>
                                    <div class="file-name" id="file-name">No file selected</div>
                                </div>
                                <button type="submit" class="submit-btn">
                                    <i class="fas fa-paper-plane"></i>
                                    <?php echo $submission ? 'Resubmit Assignment' : 'Submit Assignment'; ?>
                                </button>
                            </form>
                        </div>
                    <?php endif; ?>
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
            
            // Display selected file name
            const fileInput = document.getElementById('assignment_file');
            const fileName = document.getElementById('file-name');
            
            fileInput.addEventListener('change', function() {
                if (this.files && this.files[0]) {
                    fileName.textContent = this.files[0].name;
                } else {
                    fileName.textContent = 'No file selected';
                }
            });
        });
    </script>
</body>
</html>