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
// Check if assignment is graded
$isGraded = ($submission && $submission['status'] == 'graded');
// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$isOverdue && !$isGraded) {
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
                        
                        // Redirect to refresh the page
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
    <title>View Assignment - Student Portal</title>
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
        .assignment-container {
            background: white;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            overflow: hidden;
            margin-bottom: 25px;
        }
        .assignment-header {
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
            color: white;
            padding: 25px;
        }
        .assignment-class {
            font-size: 16px;
            margin-bottom: 10px;
            display: flex;
            align-items: center;
            opacity: 0.9;
        }
        .assignment-class i {
            margin-right: 8px;
        }
        .assignment-title {
            font-size: 28px;
            font-weight: 700;
            margin-bottom: 15px;
        }
        .assignment-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 20px;
        }
        .meta-item {
            display: flex;
            align-items: center;
            font-size: 16px;
        }
        .meta-item i {
            margin-right: 8px;
        }
        .assignment-body {
            padding: 25px;
        }
        .section-title {
            font-size: 20px;
            font-weight: 600;
            margin-bottom: 15px;
            color: #333;
            display: flex;
            align-items: center;
        }
        .section-title i {
            margin-right: 10px;
            color: #4facfe;
        }
        .assignment-description {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 25px;
            line-height: 1.6;
            color: #555;
        }
        .submission-status {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 25px;
        }
        .status-row {
            display: flex;
            align-items: center;
            margin-bottom: 15px;
        }
        .status-row:last-child {
            margin-bottom: 0;
        }
        .status-label {
            font-weight: 600;
            width: 150px;
            color: #555;
        }
        .status-value {
            flex: 1;
        }
        .status-badge {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 14px;
            font-weight: 600;
        }
        .status-submitted {
            background: #d4edda;
            color: #155724;
        }
        .status-graded {
            background: #cce5ff;
            color: #004085;
        }
        .status-not-submitted {
            background: #fff3cd;
            color: #856404;
        }
        .submission-form {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 25px;
        }
        .form-group {
            margin-bottom: 20px;
        }
        .form-label {
            display: block;
            font-weight: 600;
            margin-bottom: 8px;
            color: #555;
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
            padding: 15px;
            border: 2px dashed #4facfe;
            border-radius: 10px;
            background: rgba(79, 172, 254, 0.05);
            color: #4facfe;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        .file-input-button:hover {
            background: rgba(79, 172, 254, 0.1);
        }
        .file-input-button i {
            margin-right: 10px;
            font-size: 20px;
        }
        .file-name {
            margin-top: 10px;
            font-size: 14px;
            color: #666;
        }
        .submit-btn {
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            color: white;
            border: none;
            border-radius: 10px;
            padding: 12px 25px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
        }
        .submit-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(40, 167, 69, 0.4);
        }
        .submit-btn i {
            margin-right: 8px;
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
        .alert-success {
            background: #d4edda;
            color: #155724;
        }
        .alert-danger {
            background: #f8d7da;
            color: #721c24;
        }
        .file-info {
            display: flex;
            align-items: center;
            background: #e9ecef;
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 15px;
        }
        .file-icon {
            width: 50px;
            height: 50px;
            border-radius: 10px;
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 15px;
            flex-shrink: 0;
        }
        .file-details {
            flex: 1;
        }
        .file-name {
            font-weight: 600;
            margin-bottom: 5px;
        }
        .file-date {
            font-size: 14px;
            color: #666;
        }
        .file-actions {
            display: flex;
            gap: 10px;
        }
        .file-download {
            color: #4facfe;
            font-size: 18px;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        .file-download:hover {
            color: #0056b3;
        }
        .grade-info {
            background: #e7f3ff;
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 15px;
            border-left: 4px solid #4facfe;
        }
        .grade-row {
            display: flex;
            margin-bottom: 10px;
        }
        .grade-row:last-child {
            margin-bottom: 0;
        }
        .grade-label {
            font-weight: 600;
            width: 100px;
            color: #555;
        }
        .grade-value {
            flex: 1;
        }
        .feedback-box {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 12px;
            margin-top: 10px;
            font-style: italic;
            color: #555;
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
            .page-title h1 {
                font-size: 24px;
            }
            .assignment-title {
                font-size: 24px;
            }
        }
        
        @media (max-width: 992px) {
            .page-title h1 {
                font-size: 22px;
            }
            .assignment-title {
                font-size: 22px;
            }
            .section-title {
                font-size: 18px;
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
            
            .assignment-container {
                margin-bottom: 20px;
            }
            
            .assignment-header {
                padding: 20px;
            }
            
            .assignment-title {
                font-size: 20px;
            }
            
            .assignment-meta {
                flex-direction: column;
                gap: 10px;
            }
            
            .assignment-body {
                padding: 20px;
            }
            
            .status-row {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .status-label {
                width: 100%;
                margin-bottom: 5px;
            }
            
            .file-info {
                flex-direction: column;
                text-align: center;
            }
            
            .file-icon {
                margin-right: 0;
                margin-bottom: 10px;
            }
            
            .file-actions {
                justify-content: center;
                margin-top: 10px;
            }
            
            .grade-row {
                flex-direction: column;
            }
            
            .grade-label {
                width: 100%;
                margin-bottom: 5px;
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
            
            .assignment-container {
                margin-bottom: 15px;
            }
            
            .assignment-header {
                padding: 15px;
            }
            
            .assignment-title {
                font-size: 18px;
            }
            
            .assignment-body {
                padding: 15px;
            }
            
            .section-title {
                font-size: 16px;
                margin-bottom: 10px;
            }
            
            .assignment-description, .submission-status, .submission-form, .grade-info {
                padding: 15px;
                margin-bottom: 15px;
            }
            
            .file-input-button {
                padding: 12px;
            }
            
            .file-input-button i {
                font-size: 18px;
                margin-right: 5px;
            }
            
            .submit-btn {
                padding: 10px 15px;
                font-size: 14px;
                width: 100%;
                justify-content: center;
            }
            
            .alert {
                padding: 12px 15px;
                font-size: 14px;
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
        <?php require_once 'student_sidebar.php'; ?>
        
        <!-- Main Content -->
        <main class="main-content">
            <!-- Mobile Header -->
            <div class="mobile-header">
                <div class="welcome-text">
                    <h1>Assignment Details</h1>
                </div>
                <button class="menu-toggle" id="menuToggle">
                    <i class="fas fa-bars"></i>
                </button>
            </div>
            
            <!-- Page Header -->
            <div class="page-header">
                <div class="page-title">
                    <h1>Assignment Details</h1>
                    <p>View assignment information and submit your work</p>
                </div>
                <a href="my_assignments.php" class="back-btn">
                    <i class="fas fa-arrow-left"></i> Back to Assignments
                </a>
            </div>
            
            <!-- Assignment Container -->
            <div class="assignment-container">
                <!-- Assignment Header -->
                <div class="assignment-header">
                    <div class="assignment-class">
                        <i class="fas fa-chalkboard-teacher"></i>
                        <?php echo htmlspecialchars($assignment['class_name']); ?>
                    </div>
                    <h2 class="assignment-title"><?php echo htmlspecialchars($assignment['title']); ?></h2>
                    <div class="assignment-meta">
                        <div class="meta-item">
                            <i class="fas fa-calendar-alt"></i>
                            Due: <?php echo $dueDate; ?>
                        </div>
                        <div class="meta-item">
                            <i class="fas fa-clock"></i>
                            Time: <?php echo $dueTime; ?>
                        </div>
                    </div>
                </div>
                
                <!-- Assignment Body -->
                <div class="assignment-body">
                    <!-- Success Message -->
                    <?php if (isset($_GET['success']) && $_GET['success'] == 1): ?>
                        <div class="alert alert-success">
                            <i class="fas fa-check-circle"></i>
                            Your assignment has been submitted successfully!
                        </div>
                    <?php endif; ?>
                    
                    <!-- Error Message -->
                    <?php if (isset($uploadError)): ?>
                        <div class="alert alert-danger">
                            <i class="fas fa-exclamation-circle"></i>
                            <?php echo $uploadError; ?>
                        </div>
                    <?php endif; ?>
                    
                    <!-- Assignment Description -->
                    <div class="assignment-description">
                        <h3 class="section-title">
                            <i class="fas fa-info-circle"></i>
                            Assignment Description
                        </h3>
                        <p><?php echo nl2br(htmlspecialchars($assignment['description'])); ?></p>
                    </div>
                    
                    <!-- Submission Status -->
                    <div class="submission-status">
                        <h3 class="section-title">
                            <i class="fas fa-clipboard-check"></i>
                            Submission Status
                        </h3>
                        <div class="status-row">
                            <div class="status-label">Status:</div>
                            <div class="status-value">
                                <?php if ($submission): ?>
                                    <?php if ($submission['status'] == 'graded'): ?>
                                        <span class="status-badge status-graded">Graded</span>
                                    <?php else: ?>
                                        <span class="status-badge status-submitted">Submitted</span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="status-badge status-not-submitted">Not Submitted</span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php if ($submission): ?>
                            <div class="status-row">
                                <div class="status-label">Submitted:</div>
                                <div class="status-value">
                                    <?php echo date('M d, Y h:i A', strtotime($submission['submission_date'])); ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Grade Information (if graded) -->
                    <?php if ($submission && $submission['status'] == 'graded' && !empty($submission['grade'])): ?>
                        <div class="grade-info">
                            <h3 class="section-title">
                                <i class="fas fa-star"></i>
                                Grade Information
                            </h3>
                            <div class="grade-row">
                                <div class="grade-label">Grade:</div>
                                <div class="grade-value">
                                    <strong><?php echo htmlspecialchars($submission['grade']); ?>%</strong>
                                </div>
                            </div>
                            <?php if (!empty($submission['feedback'])): ?>
                                <div class="grade-row">
                                    <div class="grade-label">Feedback:</div>
                                    <div class="grade-value">
                                        <div class="feedback-box">
                                            <?php echo nl2br(htmlspecialchars($submission['feedback'])); ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    
                    <!-- Submitted File (if any) -->
                    <?php if ($submission): ?>
                        <div class="file-info">
                            <div class="file-icon">
                                <i class="fas fa-file-alt"></i>
                            </div>
                            <div class="file-details">
                                <div class="file-name"><?php echo basename($submission['file_path']); ?></div>
                                <div class="file-date">
                                    Submitted on <?php echo date('M d, Y', strtotime($submission['submission_date'])); ?> 
                                    • <?php echo round($submission['file_size'] / 1024, 2); ?> KB
                                </div>
                            </div>
                            <div class="file-actions">
                                <a href="<?php echo htmlspecialchars($submission['file_path']); ?>" target="_blank" class="file-download">
                                    <i class="fas fa-download"></i>
                                </a>
                            </div>
                        </div>
                    <?php endif; ?>
                    
                    <!-- Submission Form (if not overdue and not graded) -->
                    <?php if (!$isOverdue && !$isGraded): ?>
                        <div class="submission-form">
                            <h3 class="section-title">
                                <i class="fas fa-upload"></i>
                                <?php echo $submission ? 'Resubmit Assignment' : 'Submit Assignment'; ?>
                            </h3>
                            <form action="view_assignment.php?id=<?php echo $assignmentId; ?>" method="post" enctype="multipart/form-data">
                                <div class="form-group">
                                    <label class="form-label">Select File</label>
                                    <div class="file-input-wrapper">
                                        <input type="file" name="assignment_file" id="assignment_file" class="file-input" required>
                                        <label for="assignment_file" class="file-input-button">
                                            <i class="fas fa-cloud-upload-alt"></i>
                                            Choose File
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
                    <?php elseif ($isGraded): ?>
                        <div class="empty-state">
                            <i class="fas fa-check-double"></i>
                            <h3>Assignment Graded</h3>
                            <p>This assignment has been graded and is no longer accepting submissions.</p>
                        </div>
                    <?php elseif ($isOverdue): ?>
                        <div class="empty-state">
                            <i class="fas fa-lock"></i>
                            <h3>Assignment Closed</h3>
                            <p>This assignment has passed its due date and is no longer accepting submissions.</p>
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
            
            if (fileInput) {
                fileInput.addEventListener('change', function() {
                    if (this.files && this.files[0]) {
                        fileName.textContent = this.files[0].name;
                    } else {
                        fileName.textContent = 'No file selected';
                    }
                });
            }
        });
    </script>
</body>
</html>