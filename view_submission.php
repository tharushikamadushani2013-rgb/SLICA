<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'student') {
    header("Location: ../auth/login.php");
    exit();
}
require_once '../config/db.php';
// Get submission_id from URL
$submission_id = isset($_GET['submission_id']) ? (int)$_GET['submission_id'] : 0;
// Validate submission_id
if ($submission_id <= 0) {
    $_SESSION['error'] = "Invalid submission ID.";
    header("Location: my_assignments.php");
    exit();
}
// Get student info
$stmt = $pdo->prepare("SELECT * FROM students WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$student = $stmt->fetch();
// Get submission details with assignment and class info
$stmt = $pdo->prepare("SELECT s.*, a.title as assignment_title, a.description as assignment_description, 
                              a.due_date, a.total_points, c.name as class_name, c.subject
                      FROM assignment_submissions s
                      JOIN assignments a ON s.assignment_id = a.id
                      JOIN classes c ON a.class_id = c.id
                      WHERE s.id = ? AND s.student_id = ?");
$stmt->execute([$submission_id, $student['id']]);
$submission = $stmt->fetch();
if (!$submission) {
    $_SESSION['error'] = "Submission not found or you don't have permission to view it.";
    header("Location: my_assignments.php");
    exit();
}
// Get enrollment_id for navigation back to class
$stmt = $pdo->prepare("SELECT id FROM enrollments WHERE student_id = ? AND class_id = ?");
$stmt->execute([$student['id'], $submission['class_id']]);
$enrollment = $stmt->fetch();
$enrollment_id = $enrollment['id'] ?? 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View Submission - Student Portal</title>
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
            grid-template-columns: 1fr 1fr;
            gap: 25px;
        }
        .card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            height: fit-content;
        }
        .card-header {
            display: flex;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 1px solid #f0f0f0;
        }
        .card-icon {
            width: 40px;
            height: 40px;
            border-radius: 10px;
            background: rgba(79, 172, 254, 0.1);
            color: #4facfe;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 15px;
            font-size: 18px;
        }
        .card-title {
            font-size: 20px;
            font-weight: 600;
            color: #333;
        }
        .info-group {
            margin-bottom: 20px;
        }
        .info-label {
            font-size: 14px;
            color: #666;
            margin-bottom: 5px;
            font-weight: 500;
        }
        .info-value {
            font-size: 16px;
            color: #333;
        }
        .status-badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }
        .status-submitted {
            background: #d4edda;
            color: #155724;
        }
        .status-graded {
            background: #d1ecf1;
            color: #0c5460;
        }
        .grade-display {
            font-size: 24px;
            font-weight: 700;
            color: #4facfe;
            margin: 15px 0;
        }
        .feedback-box {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 15px;
            border-left: 4px solid #4facfe;
            margin-top: 15px;
        }
        .feedback-box h4 {
            color: #4facfe;
            margin-bottom: 10px;
            font-size: 16px;
        }
        .feedback-box p {
            color: #555;
            line-height: 1.6;
        }
        .file-preview {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 20px;
            text-align: center;
            margin-top: 15px;
        }
        .file-icon {
            font-size: 48px;
            color: #4facfe;
            margin-bottom: 15px;
        }
        .file-name {
            font-weight: 500;
            color: #333;
            margin-bottom: 10px;
            word-break: break-all;
        }
        .file-meta {
            font-size: 14px;
            color: #666;
            margin-bottom: 15px;
        }
        .btn {
            padding: 10px 20px;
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
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
            color: white;
        }
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(79, 172, 254, 0.4);
        }
        .btn-secondary {
            background: #f8f9fa;
            color: #667eea;
            border: 1px solid #e9ecef;
        }
        .btn-secondary:hover {
            background: #e9ecef;
        }
        .btn-block {
            width: 100%;
        }
        .alert {
            padding: 15px;
            margin-bottom: 20px;
            border: 1px solid transparent;
            border-radius: 8px;
        }
        .alert-info {
            color: #0c5460;
            background-color: #d1ecf1;
            border-color: #bee5eb;
        }
        .assignment-description {
            background: #f0f8ff;
            border-radius: 10px;
            padding: 15px;
            margin: 15px 0;
            line-height: 1.6;
        }
        .assignment-description h4 {
            color: #4facfe;
            margin-bottom: 10px;
            font-size: 16px;
        }
        .due-date {
            display: flex;
            align-items: center;
            margin-top: 10px;
        }
        .due-date i {
            color: #4facfe;
            margin-right: 8px;
        }
        .due-date.overdue {
            color: #dc3545;
        }
        .due-date.overdue i {
            color: #dc3545;
        }
        .no-feedback {
            text-align: center;
            padding: 20px;
            color: #999;
            font-style: italic;
        }
        
        /* Media Queries */
        @media (max-width: 992px) {
            .page-title h1 {
                font-size: 24px;
            }
            .card-title {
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
                padding: 20px;
            }
            
            .content-container {
                grid-template-columns: 1fr;
            }
            
            .card {
                padding: 20px;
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
            
            .card {
                padding: 15px;
            }
            
            .card-header {
                margin-bottom: 15px;
                padding-bottom: 10px;
            }
            
            .card-title {
                font-size: 16px;
            }
            
            .card-icon {
                width: 36px;
                height: 36px;
                font-size: 16px;
            }
            
            .info-label {
                font-size: 13px;
            }
            
            .info-value {
                font-size: 15px;
            }
            
            .grade-display {
                font-size: 20px;
            }
            
            .file-icon {
                font-size: 40px;
            }
            
            .file-name {
                font-size: 14px;
            }
            
            .file-meta {
                font-size: 13px;
            }
            
            .btn {
                padding: 8px 16px;
                font-size: 13px;
            }
            
            .assignment-description {
                padding: 12px;
            }
            
            .assignment-description h4 {
                font-size: 14px;
            }
            
            .feedback-box {
                padding: 12px;
            }
            
            .feedback-box h4 {
                font-size: 14px;
            }
        }
    </style>
</head>
<body>
    <div class="dashboard-container">
        <!-- Sidebar -->
        <?php require_once '../student/student_sidebar.php'; ?>
        
        <!-- Main Content -->
        <main class="main-content">
            <!-- Mobile Header -->
            <div class="mobile-header">
                <div class="welcome-text">
                    <h1>Assignment Submission</h1>
                </div>
                <button class="menu-toggle" id="menuToggle">
                    <i class="fas fa-bars"></i>
                </button>
            </div>
            
            <!-- Page Header -->
            <div class="page-header">
                <div class="page-title">
                    <h1>Assignment Submission</h1>
                    <p>View your submission details</p>
                </div>
            </div>
            
            <!-- Content Container -->
            <div class="content-container">
                <!-- Assignment Details Card -->
                <div class="card">
                    <div class="card-header">
                        <div class="card-icon">
                            <i class="fas fa-tasks"></i>
                        </div>
                        <h3 class="card-title">Assignment Details</h3>
                    </div>
                    
                    <div class="info-group">
                        <div class="info-label">Assignment Title</div>
                        <div class="info-value"><?= htmlspecialchars($submission['assignment_title']) ?></div>
                    </div>
                    
                    <div class="info-group">
                        <div class="info-label">Class</div>
                        <div class="info-value"><?= htmlspecialchars($submission['class_name']) ?> - <?= htmlspecialchars($submission['subject']) ?></div>
                    </div>
                    
                    <div class="info-group">
                        <div class="info-label">Due Date</div>
                        <div class="due-date <?= (strtotime($submission['due_date']) < time()) ? 'overdue' : '' ?>">
                            <i class="fas fa-clock"></i>
                            <?= date('F j, Y, g:i a', strtotime($submission['due_date'])) ?>
                        </div>
                    </div>
                    
                    <div class="info-group">
                        <div class="info-label">Total Points</div>
                        <div class="info-value"><?= $submission['total_points'] ?></div>
                    </div>
                    
                    <div class="assignment-description">
                        <h4><i class="fas fa-info-circle"></i> Assignment Description</h4>
                        <p><?= nl2br(htmlspecialchars($submission['assignment_description'])) ?></p>
                    </div>
                    
                    <div class="info-group">
                        <div class="info-label">Submission Status</div>
                        <div class="info-value">
                            <span class="status-badge status-<?= $submission['status'] ?>">
                                <?= ucfirst($submission['status']) ?>
                            </span>
                        </div>
                    </div>
                    
                    <div class="info-group">
                        <div class="info-label">Submitted On</div>
                        <div class="info-value"><?= date('F j, Y, g:i a', strtotime($submission['submission_date'])) ?></div>
                    </div>
                </div>
                
                <!-- Submission Details Card -->
                <div class="card">
                    <div class="card-header">
                        <div class="card-icon">
                            <i class="fas fa-file-upload"></i>
                        </div>
                        <h3 class="card-title">Your Submission</h3>
                    </div>
                    
                    <?php if ($submission['grade'] !== null): ?>
                        <div class="grade-display">
                            Grade: <?= $submission['grade'] ?>/<?= $submission['total_points'] ?>
                            <?php 
                            $percentage = ($submission['grade'] / $submission['total_points']) * 100;
                            if ($percentage >= 90) {
                                echo '<span style="color: #28a745; font-size: 16px;"> (Excellent)</span>';
                            } elseif ($percentage >= 80) {
                                echo '<span style="color: #17a2b8; font-size: 16px;"> (Good)</span>';
                            } elseif ($percentage >= 70) {
                                echo '<span style="color: #ffc107; font-size: 16px;"> (Average)</span>';
                            } else {
                                echo '<span style="color: #dc3545; font-size: 16px;"> (Needs Improvement)</span>';
                            }
                            ?>
                        </div>
                    <?php endif; ?>
                    
                    <div class="file-preview">
                        <div class="file-icon">
                            <i class="fas fa-file-alt"></i>
                        </div>
                        <div class="file-name"><?= basename($submission['file_path']) ?></div>
                        <div class="file-meta">
                            <?= round($submission['file_size'] / 1024, 2) ?> KB | 
                            <?= htmlspecialchars($submission['file_type']) ?>
                        </div>
                        <a href="<?= htmlspecialchars($submission['file_path']) ?>" target="_blank" class="btn btn-primary">
                            <i class="fas fa-eye"></i> View File
                        </a>
                        <a href="<?= htmlspecialchars($submission['file_path']) ?>" download class="btn btn-secondary" style="margin-top: 10px;">
                            <i class="fas fa-download"></i> Download File
                        </a>
                    </div>
                    
                    <?php if (!empty($submission['feedback'])): ?>
                        <div class="feedback-box">
                            <h4><i class="fas fa-comment-dots"></i> Teacher Feedback</h4>
                            <p><?= nl2br(htmlspecialchars($submission['feedback'])) ?></p>
                        </div>
                    <?php else: ?>
                        <div class="no-feedback">
                            <i class="fas fa-comment-slash"></i>
                            <p>No feedback provided yet.</p>
                        </div>
                    <?php endif; ?>
                    
                    <?php if ($submission['status'] == 'submitted' && empty($submission['grade'])): ?>
                        <div class="alert alert-info">
                            <i class="fas fa-info-circle"></i> Your submission is being reviewed by the teacher.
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
        });
    </script>
</body>
</html>