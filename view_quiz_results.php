<?php
// Start session with proper settings to prevent redirect loops
session_start([
    'cookie_httponly' => true,
    'cookie_secure' => true,
    'use_strict_mode' => true,
    'use_cookies' => true,
    'use_only_cookies' => true
]);
// Check if user is logged in and is an admin
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] != 'admin') {
    // Clear any existing session to prevent loops
    $_SESSION = array();
    
    // Destroy session
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }
    session_destroy();
    
    // Redirect to login page with proper absolute path
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' || $_SERVER['SERVER_PORT'] == 443) ? "https://" : "http://";
    $domain = $_SERVER['HTTP_HOST'];
    $path = rtrim(dirname($_SERVER['PHP_SELF']), '/\\');
    $loginUrl = $protocol . $domain . $path . '/../auth/login.php';
    
    header("Location: " . $loginUrl);
    exit();
}
require_once '../config/db.php';
// Get filter parameters
$class_filter = isset($_GET['class_id']) ? (int)$_GET['class_id'] : 0;
$quiz_id = isset($_GET['id']) ? (int)$_GET['id'] : null;
// Get all active classes for the filter dropdown
try {
    $stmt = $pdo->prepare("SELECT id, name, subject FROM classes WHERE status = 'active' ORDER BY name");
    $stmt->execute();
    $all_classes = $stmt->fetchAll();
} catch (PDOException $e) {
    $_SESSION['error'] = "Database error: " . $e->getMessage();
    header("Location: view_quiz_results.php");
    exit();
}
// If no quiz ID is provided, show list of classes with quizzes that have results
if (!$quiz_id) {
    try {
        // Build the query based on class filter
        $class_condition = "";
        $params = [];
        
        if ($class_filter > 0) {
            $class_condition = "WHERE c.id = ?";
            $params = [$class_filter];
        }
        
        // Get all classes that have quizzes with results (filtered by class if specified)
        $stmt = $pdo->prepare("SELECT c.id, c.name, c.subject, COUNT(DISTINCT q.id) as quiz_count
                              FROM classes c
                              JOIN quizzes q ON c.id = q.class_id
                              JOIN quiz_results qr ON q.id = qr.quiz_id
                              $class_condition
                              GROUP BY c.id, c.name, c.subject
                              ORDER BY c.name");
        $stmt->execute($params);
        $classes_with_results = $stmt->fetchAll();
        
        // Get quizzes with results for each class
        $class_quizzes = [];
        foreach ($classes_with_results as $class) {
            $stmt = $pdo->prepare("SELECT q.id, q.title, 
                                  COUNT(qr.id) as result_count, 
                                  MAX(qr.created_at) as last_completed,
                                  AVG(qr.percentage) as avg_percentage
                                  FROM quizzes q 
                                  JOIN quiz_results qr ON q.id = qr.quiz_id
                                  WHERE q.class_id = ?
                                  GROUP BY q.id, q.title
                                  ORDER BY last_completed DESC");
            $stmt->execute([$class['id']]);
            $class_quizzes[$class['id']] = $stmt->fetchAll();
        }
        
    } catch (PDOException $e) {
        $_SESSION['error'] = "Database error: " . $e->getMessage();
        header("Location: view_quiz_results.php");
        exit();
    }
} else {
    // Verify quiz exists and get details
    try {
        $stmt = $pdo->prepare("SELECT q.*, c.name as class_name, c.subject as class_subject 
                              FROM quizzes q 
                              JOIN classes c ON q.class_id = c.id 
                              WHERE q.id = ?");
        $stmt->execute([$quiz_id]);
        $quiz = $stmt->fetch();
        
        if (!$quiz) {
            $_SESSION['error'] = "Invalid quiz";
            header("Location: view_quiz_results.php" . ($class_filter > 0 ? "?class_id=" . $class_filter : ""));
            exit();
        }
        
        // Get quiz results with student information
        $stmt = $pdo->prepare("SELECT qr.*, s.first_name, s.last_name, s.student_number 
                              FROM quiz_results qr 
                              JOIN students s ON qr.user_id = s.user_id 
                              WHERE qr.quiz_id = ? 
                              ORDER BY qr.percentage DESC, qr.created_at DESC");
        $stmt->execute([$quiz_id]);
        $results = $stmt->fetchAll();
        
        // Get quiz statistics
        $stmt = $pdo->prepare("SELECT 
                              COUNT(*) as total_students,
                              AVG(qr.percentage) as average_percentage,
                              MAX(qr.percentage) as highest_percentage,
                              MIN(qr.percentage) as lowest_percentage
                              FROM quiz_results qr 
                              WHERE qr.quiz_id = ?");
        $stmt->execute([$quiz_id]);
        $stats = $stmt->fetch();
        
        // Get questions count for this quiz
        $stmt = $pdo->prepare("SELECT COUNT(*) as question_count FROM questions WHERE quiz_id = ?");
        $stmt->execute([$quiz_id]);
        $question_count = $stmt->fetchColumn();
        
    } catch (PDOException $e) {
        $_SESSION['error'] = "Database error: " . $e->getMessage();
        header("Location: view_quiz_results.php" . ($class_filter > 0 ? "?class_id=" . $class_filter : ""));
        exit();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quiz Results - Admin Panel</title>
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
        
        .content-container {
            background: white;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            margin-bottom: 20px;
        }
        
        .content-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
            border-bottom: 1px solid #eee;
            padding-bottom: 15px;
        }
        
        .content-header h2 {
            font-size: 22px;
            color: #333;
        }
        
        .btn-back {
            display: inline-flex;
            align-items: center;
            color: #667eea;
            text-decoration: none;
            font-weight: 500;
            margin-bottom: 20px;
            transition: all 0.3s ease;
        }
        
        .btn-back:hover {
            color: #764ba2;
        }
        
        .btn-back i {
            margin-right: 8px;
        }
        
        /* Filter Section */
        .filter-container {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 25px;
        }
        
        .filter-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
        }
        
        .filter-title {
            font-size: 18px;
            font-weight: 600;
            color: #333;
        }
        
        .filter-controls {
            display: flex;
            gap: 15px;
            align-items: flex-end;
        }
        
        .filter-group {
            display: flex;
            flex-direction: column;
            gap: 8px;
            flex: 1;
        }
        
        .filter-label {
            font-size: 14px;
            font-weight: 600;
            color: #555;
        }
        
        .filter-select {
            padding: 10px 15px;
            border: 2px solid #e1e5eb;
            border-radius: 8px;
            font-size: 14px;
            min-width: 200px;
            transition: all 0.3s ease;
            background: white;
        }
        
        .filter-select:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 4px rgba(102, 126, 234, 0.1);
        }
        
        .btn-filter {
            padding: 10px 20px;
            background: #667eea;
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            height: fit-content;
            margin-top: 24px; /* Align with the select input */
        }
        
        .btn-filter:hover {
            background: #5a67d8;
        }
        
        .btn-filter i {
            margin-right: 8px;
        }
        
        .btn-clear {
            padding: 10px 20px;
            background: #6c757d;
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            height: fit-content;
            margin-top: 24px; /* Align with the select input */
        }
        
        .btn-clear:hover {
            background: #5a6268;
        }
        
        /* Quiz Details Card */
        .quiz-details {
            background: #f8f9fa;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 25px;
        }
        
        .quiz-header {
            display: flex;
            justify-content: space-between;
            align-items: start;
            margin-bottom: 15px;
        }
        
        .quiz-title {
            font-size: 20px;
            font-weight: 600;
            color: #333;
            margin-bottom: 5px;
        }
        
        .quiz-meta {
            display: flex;
            gap: 15px;
            margin-bottom: 15px;
        }
        
        .quiz-meta-item {
            display: flex;
            align-items: center;
            color: #666;
            font-size: 14px;
        }
        
        .quiz-meta-item i {
            margin-right: 5px;
            color: #667eea;
        }
        
        .quiz-schedule {
            display: flex;
            gap: 20px;
            margin-top: 10px;
        }
        
        .schedule-item {
            display: flex;
            align-items: center;
            color: #666;
            font-size: 14px;
        }
        
        .schedule-item i {
            margin-right: 5px;
            color: #667eea;
        }
        
        /* Stats Cards */
        .stats-container {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 25px;
        }
        
        .stat-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
            border-left: 4px solid #667eea;
            transition: all 0.3s ease;
        }
        
        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        
        .stat-value {
            font-size: 28px;
            font-weight: 700;
            margin-bottom: 5px;
            color: #333;
        }
        
        .stat-label {
            font-size: 14px;
            color: #666;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .stat-card.total-students {
            border-left-color: #667eea;
        }
        
        .stat-card.total-students .stat-value {
            color: #667eea;
        }
        
        .stat-card.average-score {
            border-left-color: #28a745;
        }
        
        .stat-card.average-score .stat-value {
            color: #28a745;
        }
        
        .stat-card.highest-score {
            border-left-color: #ffc107;
        }
        
        .stat-card.highest-score .stat-value {
            color: #ffc107;
        }
        
        .stat-card.lowest-score {
            border-left-color: #dc3545;
        }
        
        .stat-card.lowest-score .stat-value {
            color: #dc3545;
        }
        
        /* Results Table */
        .results-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }
        
        .results-table th {
            background: #f8f9fa;
            padding: 15px;
            text-align: left;
            font-weight: 600;
            color: #555;
            border-bottom: 2px solid #eee;
        }
        
        .results-table td {
            padding: 15px;
            border-bottom: 1px solid #eee;
            vertical-align: middle;
        }
        
        .results-table tr:hover {
            background: #f8f9fa;
        }
        
        .student-name {
            font-weight: 600;
            color: #333;
        }
        
        .student-number {
            color: #666;
            font-size: 14px;
        }
        
        .score-badge {
            display: inline-block;
            padding: 5px 12px;
            border-radius: 20px;
            font-weight: 600;
            font-size: 14px;
        }
        
        .score-excellent {
            background: #d4edda;
            color: #155724;
        }
        
        .score-good {
            background: #d1ecf1;
            color: #0c5460;
        }
        
        .score-average {
            background: #fff3cd;
            color: #856404;
        }
        
        .score-poor {
            background: #f8d7da;
            color: #721c24;
        }
        
        .btn-action {
            padding: 8px 15px;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            border: none;
        }
        
        .btn-view {
            background: #e3f2fd;
            color: #1976d2;
        }
        
        .btn-view:hover {
            background: #1976d2;
            color: white;
        }
        
        .btn-view i {
            margin-right: 5px;
        }
        
        .empty-state {
            text-align: center;
            padding: 40px 20px;
        }
        
        .empty-state i {
            font-size: 64px;
            color: #ccc;
            margin-bottom: 20px;
        }
        
        .empty-state h3 {
            color: #666;
            margin-bottom: 10px;
        }
        
        .empty-state p {
            color: #999;
            margin-bottom: 20px;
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
        
        /* Class List Styles */
        .class-container {
            margin-bottom: 30px;
        }
        
        .class-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 15px 20px;
            border-radius: 10px 10px 0 0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .class-title {
            font-size: 18px;
            font-weight: 600;
        }
        
        .class-meta {
            display: flex;
            gap: 15px;
            font-size: 14px;
            opacity: 0.9;
        }
        
        .class-content {
            background: #f8f9fa;
            border-radius: 0 0 10px 10px;
            padding: 20px;
        }
        
        .quiz-list {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 15px;
        }
        
        .quiz-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
            transition: all 0.3s ease;
            border-left: 4px solid #667eea;
        }
        
        .quiz-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        
        .quiz-card-title {
            font-size: 16px;
            font-weight: 600;
            color: #333;
            margin-bottom: 10px;
        }
        
        .quiz-card-meta {
            display: flex;
            flex-direction: column;
            gap: 8px;
            margin-bottom: 15px;
        }
        
        .quiz-card-meta-item {
            display: flex;
            align-items: center;
            color: #666;
            font-size: 13px;
        }
        
        .quiz-card-meta-item i {
            margin-right: 5px;
            color: #667eea;
            width: 16px;
        }
        
        .quiz-card-stats {
            display: flex;
            justify-content: space-between;
            margin-bottom: 15px;
        }
        
        .quiz-card-stat {
            display: flex;
            flex-direction: column;
            align-items: center;
        }
        
        .quiz-card-stat-value {
            font-size: 18px;
            font-weight: 700;
            color: #333;
        }
        
        .quiz-card-stat-label {
            font-size: 12px;
            color: #666;
            text-transform: uppercase;
        }
        
        /* Mobile Responsiveness */
        @media (min-width: 769px) {
            .content-header {
                flex-direction: row;
            }
            
            .filter-controls {
                flex-direction: row;
            }
            
            .quiz-header {
                flex-direction: row;
            }
            
            .quiz-meta {
                flex-direction: row;
            }
            
            .quiz-schedule {
                flex-direction: row;
            }
            
            .stats-container {
                grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            }
            
            .quiz-list {
                grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            }
            
            .class-header {
                flex-direction: row;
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
            
            .content-container {
                padding: 15px;
            }
            
            .content-header {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .filter-controls {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .quiz-header {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .quiz-meta {
                flex-direction: column;
                gap: 10px;
            }
            
            .quiz-schedule {
                flex-direction: column;
                gap: 10px;
            }
            
            .stats-container {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .results-table {
                font-size: 14px;
            }
            
            .results-table th,
            .results-table td {
                padding: 10px 5px;
            }
            
            .quiz-list {
                grid-template-columns: 1fr;
            }
            
            .class-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 10px;
            }
        }
        
        @media (max-width: 480px) {
            .main-content {
                padding: 70px 10px 15px;
            }
            
            .content-container {
                padding: 12px;
            }
            
            .top-bar {
                padding: 12px 15px;
            }
            
            .welcome-text h1 {
                font-size: 20px;
            }
            
            .welcome-text p {
                font-size: 13px;
            }
            
            .content-header h2 {
                font-size: 18px;
            }
            
            .filter-container {
                padding: 15px;
            }
            
            .filter-title {
                font-size: 16px;
            }
            
            .filter-select {
                min-width: 100%;
            }
            
            .quiz-details {
                padding: 15px;
            }
            
            .quiz-title {
                font-size: 16px;
            }
            
            .stat-card {
                padding: 15px;
            }
            
            .stat-value {
                font-size: 20px;
            }
            
            .stat-label {
                font-size: 12px;
            }
            
            .stats-container {
                grid-template-columns: 1fr;
            }
            
            .results-table {
                font-size: 12px;
            }
            
            .results-table th,
            .results-table td {
                padding: 8px 4px;
            }
            
            .btn-action {
                padding: 6px 10px;
                font-size: 12px;
            }
            
            .quiz-card {
                padding: 15px;
            }
            
            .quiz-card-title {
                font-size: 14px;
            }
            
            .quiz-card-stat-value {
                font-size: 16px;
            }
            
            .error-message, .success-message {
                padding: 10px 12px;
                font-size: 13px;
            }
            
            .empty-state {
                padding: 30px 15px;
            }
            
            .empty-state i {
                font-size: 48px;
            }
        }
    </style>
</head>
<body>
    <div class="dashboard-container">
        <!-- Sidebar -->
        <?php 
        // Check if sidebar file exists before including
        $sidebar_path = '../admin/admin_sidebar.php';
        if (file_exists($sidebar_path)) {
            require_once $sidebar_path;
        } else {
            echo '<div class="sidebar">
                <div class="sidebar-header">
                    <i class="fas fa-graduation-cap"></i>
                    <h2>Admin Panel</h2>
                </div>
                <ul class="nav-menu">
                    <li class="nav-item">
                        <a href="manage_quizzes.php" class="nav-link">
                            <i class="fas fa-tachometer-alt"></i> Dashboard
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="manage_quizzes.php" class="nav-link">
                            <i class="fas fa-question-circle"></i> Quizzes
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="view_quiz_results.php" class="nav-link active">
                            <i class="fas fa-chart-bar"></i> Quiz Results
                        </a>
                    </li>
                </ul>
            </div>';
        }
        ?>
        
        <!-- Main Content -->
        <main class="main-content">
            <!-- Mobile Header -->
            <div class="mobile-header">
                <h1>Quiz Results</h1>
                <button class="menu-toggle" id="menuToggle">
                    <i class="fas fa-bars"></i>
                </button>
            </div>
            
            <!-- Top Bar -->
            <div class="top-bar">
                <div class="welcome-text">
                    <h1>Quiz Results</h1>
                    <p>View and analyze quiz performance by class</p>
                </div>
            </div>
            
            <div class="content-container">
                <div class="content-header">
                    <h2><?= $quiz_id ? 'Quiz Results' : 'Quizzes with Results by Class' ?></h2>
                </div>
                
                <?php if (isset($_SESSION['error'])): ?>
                    <div class="error-message">
                        <i class="fas fa-exclamation-circle"></i>
                        <span><?= $_SESSION['error'] ?></span>
                    </div>
                    <?php unset($_SESSION['error']); ?>
                <?php endif; ?>
                
                <?php if (isset($_SESSION['success'])): ?>
                    <div class="success-message">
                        <i class="fas fa-check-circle"></i>
                        <span><?= $_SESSION['success'] ?></span>
                    </div>
                    <?php unset($_SESSION['success']); ?>
                <?php endif; ?>
                
                <?php if (!$quiz_id): ?>
                    <!-- Filter Section -->
                    <div class="filter-container">
                        <div class="filter-header">
                            <div class="filter-title">
                                <i class="fas fa-filter"></i> Filter Results
                            </div>
                        </div>
                        <div class="filter-controls">
                            <div class="filter-group">
                                <label class="filter-label">Select Class</label>
                                <form method="GET" id="filterForm">
                                    <select name="class_id" class="filter-select" onchange="document.getElementById('filterForm').submit()">
                                        <option value="0">All Classes</option>
                                        <?php foreach ($all_classes as $class): ?>
                                            <option value="<?= $class['id'] ?>" <?= ($class_filter == $class['id']) ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($class['name']) ?> (<?= htmlspecialchars($class['subject']) ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </form>
                            </div>
                            <button type="button" class="btn-clear" onclick="window.location.href='view_quiz_results.php'">
                                <i class="fas fa-times"></i> Clear
                            </button>
                        </div>
                    </div>
                    
                    <!-- Show list of classes with quizzes that have results -->
                    <?php if (empty($classes_with_results)): ?>
                        <div class="empty-state">
                            <i class="fas fa-chart-bar"></i>
                            <h3>No Quiz Results</h3>
                            <p><?= $class_filter > 0 ? 'No quizzes with results found for the selected class.' : 'No quizzes have been completed by students yet.' ?></p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($classes_with_results as $class): ?>
                            <div class="class-container">
                                <div class="class-header">
                                    <div>
                                        <div class="class-title"><?= htmlspecialchars($class['name']) ?></div>
                                        <div class="class-meta">
                                            <div><i class="fas fa-book"></i> <?= htmlspecialchars($class['subject']) ?></div>
                                            <div><i class="fas fa-question-circle"></i> <?= $class['quiz_count'] ?> Quizzes</div>
                                        </div>
                                    </div>
                                </div>
                                <div class="class-content">
                                    <div class="quiz-list">
                                        <?php foreach ($class_quizzes[$class['id']] as $quiz): ?>
                                            <div class="quiz-card">
                                                <div class="quiz-card-title"><?= htmlspecialchars($quiz['title']) ?></div>
                                                <div class="quiz-card-meta">
                                                    <div class="quiz-card-meta-item">
                                                        <i class="fas fa-user-graduate"></i>
                                                        <?= $quiz['result_count'] ?> students
                                                    </div>
                                                    <div class="quiz-card-meta-item">
                                                        <i class="fas fa-clock"></i>
                                                        Last: <?= date('M j, Y', strtotime($quiz['last_completed'])) ?>
                                                    </div>
                                                </div>
                                                <div class="quiz-card-stats">
                                                    <div class="quiz-card-stat">
                                                        <div class="quiz-card-stat-value"><?= round($quiz['avg_percentage'], 1) ?>%</div>
                                                        <div class="quiz-card-stat-label">Avg Score</div>
                                                    </div>
                                                    <div class="quiz-card-stat">
                                                        <div class="quiz-card-stat-value"><?= $quiz['result_count'] ?></div>
                                                        <div class="quiz-card-stat-label">Students</div>
                                                    </div>
                                                </div>
                                                <a href="view_quiz_results.php?id=<?= $quiz['id'] ?><?= $class_filter > 0 ? '&class_id=' . $class_filter : '' ?>" class="btn-action btn-view">
                                                    <i class="fas fa-eye"></i> View Results
                                                </a>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                <?php else: ?>
                    <!-- Show detailed quiz results -->
                    <a href="view_quiz_results.php<?= $class_filter > 0 ? '?class_id=' . $class_filter : '' ?>" class="btn-back">
                        <i class="fas fa-arrow-left"></i> Back to All Classes
                    </a>
                    
                    <!-- Quiz Details -->
                    <div class="quiz-details">
                        <div class="quiz-header">
                            <div>
                                <h3 class="quiz-title"><?= htmlspecialchars($quiz['title']) ?></h3>
                                <div class="quiz-meta">
                                    <div class="quiz-meta-item">
                                        <i class="fas fa-book"></i>
                                        <?= htmlspecialchars($quiz['class_name']) ?> (<?= htmlspecialchars($quiz['class_subject']) ?>)
                                    </div>
                                    <div class="quiz-meta-item">
                                        <i class="fas fa-clock"></i>
                                        <?= $quiz['duration'] ?> minutes
                                    </div>
                                    <div class="quiz-meta-item">
                                        <i class="fas fa-star"></i>
                                        <?= $quiz['total_marks'] ?> marks
                                    </div>
                                    <div class="quiz-meta-item">
                                        <i class="fas fa-question-circle"></i>
                                        <?= $question_count ?> questions
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="quiz-schedule">
                            <div class="schedule-item">
                                <i class="fas fa-play"></i>
                                <strong>Start:</strong> <?= date('M j, Y g:i A', strtotime($quiz['start_date'])) ?>
                            </div>
                            <div class="schedule-item">
                                <i class="fas fa-stop"></i>
                                <strong>Deadline:</strong> <?= date('M j, Y g:i A', strtotime($quiz['deadline_date'])) ?>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Stats Cards -->
                    <div class="stats-container">
                        <div class="stat-card total-students">
                            <div class="stat-value"><?= $stats['total_students'] ?></div>
                            <div class="stat-label">Total Students</div>
                        </div>
                        <div class="stat-card average-score">
                            <div class="stat-value"><?= round($stats['average_percentage'], 1) ?>%</div>
                            <div class="stat-label">Average Score</div>
                        </div>
                        <div class="stat-card highest-score">
                            <div class="stat-value"><?= $stats['highest_percentage'] ?>%</div>
                            <div class="stat-label">Highest Score</div>
                        </div>
                        <div class="stat-card lowest-score">
                            <div class="stat-value"><?= $stats['lowest_percentage'] ?>%</div>
                            <div class="stat-label">Lowest Score</div>
                        </div>
                    </div>
                    
                    <!-- Results Table -->
                    <?php if (empty($results)): ?>
                        <div class="empty-state">
                            <i class="fas fa-chart-bar"></i>
                            <h3>No Results Yet</h3>
                            <p>No students have taken this quiz yet.</p>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="results-table">
                                <thead>
                                    <tr>
                                        <th>Student</th>
                                        <th>Score</th>
                                        <th>Percentage</th>
                                        <th>Completed At</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($results as $result): ?>
                                        <?php
                                        // Determine score class for styling
                                        $percentage = $result['percentage'];
                                        if ($percentage >= 80) {
                                            $scoreClass = 'score-excellent';
                                        } elseif ($percentage >= 60) {
                                            $scoreClass = 'score-good';
                                        } elseif ($percentage >= 40) {
                                            $scoreClass = 'score-average';
                                        } else {
                                            $scoreClass = 'score-poor';
                                        }
                                        ?>
                                        <tr>
                                            <td>
                                                <div class="student-name"><?= htmlspecialchars($result['first_name'] . ' ' . $result['last_name']) ?></div>
                                                <div class="student-number"><?= htmlspecialchars($result['student_number']) ?></div>
                                            </td>
                                            <td>
                                                <span class="score-badge <?= $scoreClass ?>">
                                                    <?= $result['score'] ?>/<?= $result['total_marks'] ?>
                                                </span>
                                            </td>
                                            <td>
                                                <span class="score-badge <?= $scoreClass ?>">
                                                    <?= $result['percentage'] ?>%
                                                </span>
                                            </td>
                                            <td><?= date('M j, Y g:i A', strtotime($result['created_at'])) ?></td>
                                            <td>
                                                <a href="view_student_answers.php?quiz_id=<?= $quiz_id ?>&student_id=<?= $result['user_id'] ?>" class="btn-action btn-view">
                                                    <i class="fas fa-eye"></i> View Answers
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </main>
    </div>
    
    <script>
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