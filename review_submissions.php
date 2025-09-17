<?php
session_start();
// Set the timezone to match your local time
date_default_timezone_set('Asia/Kolkata'); // Change this to your timezone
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
// Handle grade submission/update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_grade'])) {
    $submission_id = $_POST['submission_id'];
    $grade = $_POST['grade'];
    $feedback = capitalizeFirstLetter($_POST['feedback']);
    
    // Validate grade
    if ($grade < 0 || $grade > 100) {
        $_SESSION['error'] = "Grade must be between 0 and 100.";
        header("Location: review_submissions.php");
        exit();
    }
    
    // Get current submission details
    $stmt = $pdo->prepare("SELECT * FROM assignment_submissions WHERE id = ?");
    $stmt->execute([$submission_id]);
    $submission = $stmt->fetch();
    
    $admin_id = $_SESSION['user_id'];
    $now = date('Y-m-d H:i:s'); // This will now use the correct timezone
    
    if ($submission['status'] == 'submitted') {
        // First time grading
        $stmt = $pdo->prepare("UPDATE assignment_submissions 
                              SET grade = ?, feedback = ?, status = 'graded', 
                                  created_at = ?, created_by = ?, 
                                  updated_at = ?, updated_by = ?
                              WHERE id = ?");
        $stmt->execute([$grade, $feedback, $now, $admin_id, $now, $admin_id, $submission_id]);
        
        // Insert into history as 'create'
        $stmt = $pdo->prepare("INSERT INTO grade_history 
                              (submission_id, grade, feedback, changed_at, changed_by, changed_type,
                               created_at, created_by, updated_at, updated_by)
                              VALUES (?, ?, ?, ?, ?, 'create', ?, ?, ?, ?)");
        $stmt->execute([$submission_id, $grade, $feedback, $now, $admin_id, $now, $admin_id, $now, $admin_id]);
        
        $_SESSION['success'] = "Grade submitted successfully!";
    } else {
        // Update existing grade - save old values to history first
        $old_grade = $submission['grade'];
        $old_feedback = $submission['feedback'];
        
        // Update the submission
        $stmt = $pdo->prepare("UPDATE assignment_submissions 
                              SET grade = ?, feedback = ?, 
                                  updated_at = ?, updated_by = ?
                              WHERE id = ?");
        $stmt->execute([$grade, $feedback, $now, $admin_id, $submission_id]);
        
        // Insert old values into history as 'update'
        $stmt = $pdo->prepare("INSERT INTO grade_history 
                              (submission_id, grade, feedback, changed_at, changed_by, changed_type,
                               created_at, created_by, updated_at, updated_by)
                              VALUES (?, ?, ?, ?, ?, 'update', ?, ?, ?, ?)");
        $stmt->execute([$submission_id, $old_grade, $old_feedback, $now, $admin_id, $now, $admin_id, $now, $admin_id]);
        
        $_SESSION['success'] = "Grade updated successfully!";
    }
    
    header("Location: review_submissions.php");
    exit();
}
// Get all submitted assignments with student and assignment details
$stmt = $pdo->query("SELECT s.*, a.title as assignment_title, a.due_date, a.total_points, 
                             st.first_name, st.last_name, c.name as class_name, c.subject
                      FROM assignment_submissions s
                      JOIN assignments a ON s.assignment_id = a.id
                      JOIN students st ON s.student_id = st.id
                      JOIN classes c ON a.class_id = c.id
                      ORDER BY s.submission_date DESC");
$submissions = $stmt->fetchAll();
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
    <title>Review Submissions - Admin Portal</title>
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
        .submissions-container {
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
        .filter-container {
            display: flex;
            gap: 15px;
            margin-bottom: 20px;
            flex-wrap: wrap;
        }
        .filter-group {
            flex: 1;
            min-width: 200px;
        }
        .filter-label {
            display: block;
            margin-bottom: 5px;
            font-weight: 500;
            color: #555;
            font-size: 14px;
        }
        .filter-control {
            width: 100%;
            padding: 8px 12px;
            border: 1px solid #ddd;
            border-radius: 6px;
            font-size: 14px;
        }
        /* Attractive Small Cards */
        .submissions-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 20px;
        }
        .submission-card {
            background: white;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 4px 12px rgba(0,0,0,0.08);
            transition: all 0.3s ease;
            border: 1px solid #eee;
            position: relative;
        }
        .submission-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 20px rgba(0,0,0,0.12);
        }
        .submission-card.graded {
            border-left: 4px solid #28a745;
        }
        .submission-card.submitted {
            border-left: 4px solid #ffc107;
        }
        .submission-card-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 12px;
            position: relative;
        }
        .submission-card-title {
            font-size: 14px;
            font-weight: 600;
            line-height: 1.2;
            max-height: 38px;
            overflow: hidden;
        }
        .submission-card-meta {
            font-size: 11px;
            opacity: 0.9;
            margin-top: 5px;
        }
        .submission-card-badge {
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
        .badge-submitted {
            background: rgba(255, 193, 7, 0.9);
        }
        .badge-graded {
            background: rgba(40, 167, 69, 0.9);
        }
        .submission-card-body {
            padding: 12px;
        }
        .submission-card-info {
            margin-bottom: 10px;
        }
        .submission-card-student {
            font-size: 13px;
            font-weight: 600;
            color: #333;
            margin-bottom: 3px;
            display: flex;
            align-items: center;
        }
        .submission-card-student i {
            margin-right: 5px;
            color: #667eea;
            font-size: 11px;
        }
        .submission-card-class {
            font-size: 12px;
            color: #666;
            display: flex;
            align-items: center;
        }
        .submission-card-class i {
            margin-right: 5px;
            color: #667eea;
            font-size: 11px;
        }
        .submission-card-dates {
            display: flex;
            justify-content: space-between;
            margin-bottom: 10px;
            font-size: 11px;
            color: #666;
        }
        .submission-card-date {
            display: flex;
            align-items: center;
        }
        .submission-card-date i {
            margin-right: 3px;
            color: #667eea;
            font-size: 10px;
        }
        .submission-card-file {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 10px;
            margin-bottom: 10px;
            display: flex;
            align-items: center;
        }
        .submission-card-file-icon {
            width: 30px;
            height: 30px;
            background: rgba(102, 126, 234, 0.1);
            border-radius: 6px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 10px;
        }
        .submission-card-file-icon i {
            color: #667eea;
            font-size: 14px;
        }
        .submission-card-file-info {
            flex: 1;
        }
        .submission-card-file-name {
            font-size: 12px;
            font-weight: 500;
            color: #333;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            margin-bottom: 2px;
        }
        .submission-card-file-meta {
            font-size: 10px;
            color: #666;
        }
        .submission-card-file-actions {
            display: flex;
            gap: 5px;
        }
        .card-btn {
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 10px;
            cursor: pointer;
            transition: all 0.2s ease;
            text-decoration: none;
            display: flex;
            align-items: center;
        }
        .card-btn i {
            margin-right: 2px;
            font-size: 8px;
        }
        .card-btn-view {
            background: #667eea;
            color: white;
        }
        .card-btn-view:hover {
            background: #5a67d8;
        }
        .card-btn-download {
            background: #e9ecef;
            color: #666;
        }
        .card-btn-download:hover {
            background: #dee2e6;
        }
        .submission-card-grade {
            text-align: center;
            margin-bottom: 10px;
        }
        .submission-card-grade-value {
            font-size: 18px;
            font-weight: 700;
            color: #28a745;
        }
        .submission-card-grade-label {
            font-size: 11px;
            color: #666;
        }
        .submission-card-grade-badge {
            display: inline-block;
            padding: 2px 6px;
            border-radius: 10px;
            font-size: 9px;
            font-weight: 600;
            margin-left: 5px;
        }
        .grade-excellent {
            background: #d4edda;
            color: #155724;
        }
        .grade-good {
            background: #d1ecf1;
            color: #0c5460;
        }
        .grade-average {
            background: #fff3cd;
            color: #856404;
        }
        .grade-needs-improvement {
            background: #f8d7da;
            color: #721c24;
        }
        .submission-card-feedback {
            background: #f0f8ff;
            border-radius: 8px;
            padding: 10px;
            margin-bottom: 10px;
            border-left: 3px solid #667eea;
        }
        .submission-card-feedback-title {
            font-size: 12px;
            font-weight: 600;
            color: #667eea;
            margin-bottom: 5px;
            display: flex;
            align-items: center;
        }
        .submission-card-feedback-title i {
            margin-right: 5px;
            font-size: 10px;
        }
        .submission-card-feedback-text {
            font-size: 11px;
            color: #555;
            line-height: 1.4;
            max-height: 40px;
            overflow: hidden;
        }
        .submission-card-form {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 10px;
        }
        .form-group {
            margin-bottom: 10px;
        }
        .form-label {
            display: block;
            margin-bottom: 4px;
            font-weight: 500;
            color: #555;
            font-size: 11px;
        }
        .form-control {
            width: 100%;
            padding: 8px 10px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 11px;
        }
        .form-control:focus {
            border-color: #667eea;
            outline: none;
            box-shadow: 0 0 0 2px rgba(102, 126, 234, 0.1);
        }
        textarea.form-control {
            resize: vertical;
            min-height: 50px;
        }
        .grade-input-group {
            display: flex;
            align-items: center;
            gap: 5px;
        }
        .grade-input {
            width: 60px;
            text-align: center;
        }
        .grade-max {
            color: #666;
            font-size: 11px;
        }
        .btn {
            padding: 6px 10px;
            border: none;
            border-radius: 4px;
            font-size: 11px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.2s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        .btn i {
            margin-right: 4px;
            font-size: 9px;
        }
        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            width: 100%;
        }
        .btn-primary:hover {
            transform: translateY(-1px);
            box-shadow: 0 3px 8px rgba(102, 126, 234, 0.3);
        }
        .alert {
            padding: 12px 15px;
            margin-bottom: 20px;
            border: 1px solid transparent;
            border-radius: 8px;
            display: flex;
            align-items: center;
        }
        .alert i {
            margin-right: 8px;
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
        .stats-container {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 25px;
        }
        .stat-card {
            background: white;
            border-radius: 10px;
            padding: 15px;
            text-align: center;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        .stat-icon {
            font-size: 24px;
            color: #667eea;
            margin-bottom: 10px;
        }
        .stat-number {
            font-size: 24px;
            font-weight: 700;
            color: #333;
        }
        .stat-label {
            font-size: 14px;
            color: #666;
        }
        /* Grade History Styles */
        .submission-card-history {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 10px;
            margin-bottom: 10px;
            border-left: 3px solid #667eea;
        }
        .submission-card-history-title {
            font-size: 12px;
            font-weight: 600;
            color: #667eea;
            margin-bottom: 8px;
            display: flex;
            align-items: center;
        }
        .submission-card-history-title i {
            margin-right: 5px;
            font-size: 10px;
        }
        .submission-card-history-content {
            max-height: 120px;
            overflow-y: auto;
        }
        .history-record {
            background: white;
            border-radius: 6px;
            padding: 8px;
            margin-bottom: 8px;
            border: 1px solid #eee;
        }
        .history-grade {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 5px;
        }
        .history-value {
            font-weight: 600;
            color: #333;
        }
        .history-type {
            padding: 2px 6px;
            border-radius: 10px;
            font-size: 9px;
            font-weight: 600;
        }
        .type-create {
            background: #d4edda;
            color: #155724;
        }
        .type-update {
            background: #d1ecf1;
            color: #0c5460;
        }
        .history-feedback {
            font-size: 11px;
            color: #555;
            margin-bottom: 5px;
            line-height: 1.3;
        }
        .history-meta {
            display: flex;
            justify-content: space-between;
            font-size: 10px;
            color: #888;
        }
        .history-admin {
            font-weight: 500;
        }
        .no-history {
            font-size: 11px;
            color: #888;
            font-style: italic;
            text-align: center;
            padding: 10px 0;
        }
        .history-audit {
            display: flex;
            flex-direction: column;
            gap: 4px;
            margin-top: 6px;
            font-size: 10px;
            color: #666;
        }
        .history-created, .history-updated {
            display: flex;
            align-items: center;
            gap: 4px;
        }
        .history-label {
            font-weight: 600;
            color: #667eea;
        }
        .history-time {
            font-weight: 500;
        }
        .history-by {
            font-style: italic;
            color: #888;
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
            
            .submissions-grid {
                grid-template-columns: 1fr;
            }
            
            .filter-container {
                flex-direction: column;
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
            
            .submissions-container {
                padding: 15px;
            }
            
            .stats-container {
                grid-template-columns: repeat(2, 1fr);
                gap: 10px;
            }
            
            .stat-card {
                padding: 10px;
            }
            
            .stat-icon {
                font-size: 20px;
            }
            
            .stat-number {
                font-size: 20px;
            }
            
            .stat-label {
                font-size: 12px;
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
            
            .submissions-container {
                padding: 12px;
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
            
            .stats-container {
                grid-template-columns: 1fr;
            }
            
            .filter-group {
                min-width: 100%;
            }
            
            .submission-card {
                margin-bottom: 15px;
            }
            
            .submission-card-header {
                padding: 10px;
            }
            
            .submission-card-title {
                font-size: 13px;
            }
            
            .submission-card-meta {
                font-size: 10px;
            }
            
            .submission-card-body {
                padding: 10px;
            }
            
            .submission-card-student {
                font-size: 12px;
            }
            
            .submission-card-class {
                font-size: 11px;
            }
            
            .submission-card-dates {
                font-size: 10px;
            }
            
            .submission-card-file {
                padding: 8px;
            }
            
            .submission-card-file-name {
                font-size: 11px;
            }
            
            .submission-card-file-meta {
                font-size: 9px;
            }
            
            .card-btn {
                padding: 3px 6px;
                font-size: 9px;
            }
            
            .submission-card-grade-value {
                font-size: 16px;
            }
            
            .submission-card-feedback {
                padding: 8px;
            }
            
            .submission-card-feedback-text {
                font-size: 10px;
            }
            
            .submission-card-form {
                padding: 8px;
            }
            
            .form-label {
                font-size: 10px;
            }
            
            .form-control {
                font-size: 10px;
                padding: 6px 8px;
            }
            
            .btn {
                padding: 5px 8px;
                font-size: 10px;
            }
            
            .alert {
                padding: 10px 12px;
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
                <h1>Review Submissions</h1>
                <button class="menu-toggle" id="menuToggle">
                    <i class="fas fa-bars"></i>
                </button>
            </div>
            
            <!-- Page Header -->
            <div class="page-header">
                <div class="page-title">
                    <h1>Review Submissions</h1>
                    <p>Grade assignments and provide feedback to students</p>
                </div>
            </div>
            
            <!-- Content Container -->
            <div class="content-container">
                <div class="submissions-container">
                    <div class="section-header">
                        <div class="section-icon">
                            <i class="fas fa-clipboard-check"></i>
                        </div>
                        <h3 class="section-title">Assignment Submissions</h3>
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
                    
                    <!-- Stats Overview -->
                    <div class="stats-container">
                        <div class="stat-card">
                            <div class="stat-icon">
                                <i class="fas fa-file-upload"></i>
                            </div>
                            <div class="stat-number"><?= count($submissions) ?></div>
                            <div class="stat-label">Total Submissions</div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-icon">
                                <i class="fas fa-clock"></i>
                            </div>
                            <?php 
                            $pending_count = count(array_filter($submissions, function($s) { return $s['status'] == 'submitted'; }));
                            ?>
                            <div class="stat-number"><?= $pending_count ?></div>
                            <div class="stat-label">Pending Review</div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-icon">
                                <i class="fas fa-check-circle"></i>
                            </div>
                            <?php 
                            $graded_count = count(array_filter($submissions, function($s) { return $s['status'] == 'graded'; }));
                            ?>
                            <div class="stat-number"><?= $graded_count ?></div>
                            <div class="stat-label">Graded</div>
                        </div>
                    </div>
                    
                    <!-- Filter Options -->
                    <div class="filter-container">
                        <div class="filter-group">
                            <label class="filter-label">Filter by Status</label>
                            <select class="filter-control" id="statusFilter">
                                <option value="all">All Submissions</option>
                                <option value="submitted">Pending Review</option>
                                <option value="graded">Graded</option>
                            </select>
                        </div>
                        <div class="filter-group">
                            <label class="filter-label">Filter by Class</label>
                            <select class="filter-control" id="classFilter">
                                <option value="all">All Classes</option>
                                <?php 
                                $classes = array_unique(array_column($submissions, 'class_name'));
                                foreach ($classes as $class): ?>
                                    <option value="<?= $class ?>"><?= $class ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    
                    <?php if (empty($submissions)): ?>
                        <div class="empty-state">
                            <i class="fas fa-inbox"></i>
                            <p>No assignment submissions found.</p>
                        </div>
                    <?php else: ?>
                        <div class="submissions-grid" id="submissionsGrid">
                            <?php foreach ($submissions as $submission): ?>
                                <div class="submission-card <?= $submission['status'] ?>" data-status="<?= $submission['status'] ?>" data-class="<?= $submission['class_name'] ?>">
                                    <div class="submission-card-header">
                                        <div class="submission-card-title"><?= htmlspecialchars($submission['assignment_title']) ?></div>
                                        <div class="submission-card-meta">
                                            Due: <?= date('M d, Y', strtotime($submission['due_date'])) ?>
                                        </div>
                                        <div class="submission-card-badge badge-<?= $submission['status'] ?>">
                                            <i class="fas fa-<?= $submission['status'] == 'submitted' ? 'clock' : 'check-circle' ?>" style="font-size: 8px; margin-right: 3px;"></i>
                                            <?= ucfirst($submission['status']) ?>
                                        </div>
                                    </div>
                                    
                                    <div class="submission-card-body">
                                        <div class="submission-card-info">
                                            <div class="submission-card-student">
                                                <i class="fas fa-user"></i>
                                                <span><?= htmlspecialchars($submission['first_name'] . ' ' . $submission['last_name']) ?></span>
                                            </div>
                                            <div class="submission-card-class">
                                                <i class="fas fa-chalkboard"></i>
                                                <span><?= htmlspecialchars($submission['class_name']) ?></span>
                                            </div>
                                        </div>
                                        
                                        <div class="submission-card-dates">
                                            <div class="submission-card-date">
                                                <i class="fas fa-calendar"></i>
                                                <span><?= date('M d, Y', strtotime($submission['submission_date'])) ?></span>
                                            </div>
                                            <div class="submission-card-date">
                                                <i class="fas fa-clock"></i>
                                                <span><?= date('H:i', strtotime($submission['submission_date'])) ?></span>
                                            </div>
                                        </div>
                                        
                                        <div class="submission-card-file">
                                            <div class="submission-card-file-icon">
                                                <i class="fas fa-file-alt"></i>
                                            </div>
                                            <div class="submission-card-file-info">
                                                <div class="submission-card-file-name"><?= basename($submission['file_path']) ?></div>
                                                <div class="submission-card-file-meta">
                                                    <?= round($submission['file_size'] / 1024, 2) ?> KB
                                                </div>
                                            </div>
                                            <div class="submission-card-file-actions">
                                                <a href="<?= htmlspecialchars($submission['file_path']) ?>" target="_blank" class="card-btn card-btn-view">
                                                    <i class="fas fa-eye"></i> View
                                                </a>
                                                <a href="<?= htmlspecialchars($submission['file_path']) ?>" download class="card-btn card-btn-download">
                                                    <i class="fas fa-download"></i>
                                                </a>
                                            </div>
                                        </div>
                                        
                                        <?php if ($submission['status'] == 'graded'): ?>
                                            <div class="submission-card-grade">
                                                <div class="submission-card-grade-value">
                                                    <?= $submission['grade'] ?>/<?= $submission['total_points'] ?>
                                                    <?php 
                                                    $percentage = ($submission['grade'] / $submission['total_points']) * 100;
                                                    if ($percentage >= 90) {
                                                        echo '<span class="submission-card-grade-badge grade-excellent">Excellent</span>';
                                                    } elseif ($percentage >= 80) {
                                                        echo '<span class="submission-card-grade-badge grade-good">Good</span>';
                                                    } elseif ($percentage >= 70) {
                                                        echo '<span class="submission-card-grade-badge grade-average">Average</span>';
                                                    } else {
                                                        echo '<span class="submission-card-grade-badge grade-needs-improvement">Needs Work</span>';
                                                    }
                                                    ?>
                                                </div>
                                                <div class="submission-card-grade-label">Grade</div>
                                            </div>
                                            
                                            <?php if (!empty($submission['feedback'])): ?>
                                                <div class="submission-card-feedback">
                                                    <div class="submission-card-feedback-title">
                                                        <i class="fas fa-comment-dots"></i> Feedback
                                                    </div>
                                                    <div class="submission-card-feedback-text">
                                                        <?= htmlspecialchars($submission['feedback']) ?>
                                                    </div>
                                                </div>
                                            <?php endif; ?>
                                            
                                            
                                            <!-- Edit Form -->
                                            <div class="submission-card-form">
                                                <form method="post">
                                                    <input type="hidden" name="submission_id" value="<?= $submission['id'] ?>">
                                                    <div class="form-group">
                                                        <label class="form-label">Update Grade</label>
                                                        <div class="grade-input-group">
                                                            <input type="number" class="form-control grade-input" name="grade" 
                                                                   min="0" max="<?= $submission['total_points'] ?>" step="0.1" required
                                                                   value="<?= htmlspecialchars($submission['grade']) ?>">
                                                            <span class="grade-max">/ <?= $submission['total_points'] ?></span>
                                                        </div>
                                                    </div>
                                                    <div class="form-group">
                                                        <label class="form-label">Update Feedback</label>
                                                        <textarea class="form-control" name="feedback" rows="3" 
                                                                  placeholder="Provide feedback..."><?= htmlspecialchars($submission['feedback']) ?></textarea>
                                                    </div>
                                                    <button type="submit" name="submit_grade" class="btn btn-primary">
                                                        <i class="fas fa-save"></i> Update Grade
                                                    </button>
                                                </form>
                                            </div>
                                        <?php else: ?>
                                            <!-- Initial Grading Form -->
                                            <div class="submission-card-form">
                                                <form method="post">
                                                    <input type="hidden" name="submission_id" value="<?= $submission['id'] ?>">
                                                    <div class="form-group">
                                                        <label class="form-label">Grade</label>
                                                        <div class="grade-input-group">
                                                            <input type="number" class="form-control grade-input" name="grade" 
                                                                   min="0" max="<?= $submission['total_points'] ?>" step="0.1" required>
                                                            <span class="grade-max">/ <?= $submission['total_points'] ?></span>
                                                        </div>
                                                    </div>
                                                    <div class="form-group">
                                                        <label class="form-label">Feedback</label>
                                                        <textarea class="form-control" name="feedback" rows="3" 
                                                                  placeholder="Provide feedback..."></textarea>
                                                    </div>
                                                    <button type="submit" name="submit_grade" class="btn btn-primary">
                                                        <i class="fas fa-check"></i> Submit Grade
                                                    </button>
                                                </form>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>
    
    <script>
        // Capitalize first letter only for feedback field
        function capitalizeFirstLetter(str) {
            return str.charAt(0).toUpperCase() + str.slice(1);
        }
        
        // Apply capitalization on blur for feedback field
        document.addEventListener('DOMContentLoaded', function() {
            const feedbackFields = document.querySelectorAll('textarea[name="feedback"]');
            feedbackFields.forEach(field => {
                field.addEventListener('blur', function() {
                    this.value = capitalizeFirstLetter(this.value);
                });
            });
            
            // Mobile menu toggle functionality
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
        
        // Filter functionality
        document.getElementById('statusFilter').addEventListener('change', filterSubmissions);
        document.getElementById('classFilter').addEventListener('change', filterSubmissions);
        
        function filterSubmissions() {
            const statusFilter = document.getElementById('statusFilter').value;
            const classFilter = document.getElementById('classFilter').value;
            const submissions = document.querySelectorAll('.submission-card');
            
            submissions.forEach(submission => {
                const status = submission.getAttribute('data-status');
                const className = submission.getAttribute('data-class');
                
                const statusMatch = statusFilter === 'all' || status === statusFilter;
                const classMatch = classFilter === 'all' || className === classFilter;
                
                if (statusMatch && classMatch) {
                    submission.style.display = 'block';
                } else {
                    submission.style.display = 'none';
                }
            });
        }
    </script>
</body>
</html>