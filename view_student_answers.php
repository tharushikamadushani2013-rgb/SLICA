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
// Get quiz ID and student ID from URL
$quiz_id = isset($_GET['quiz_id']) ? (int)$_GET['quiz_id'] : 0;
$student_id = isset($_GET['student_id']) ? (int)$_GET['student_id'] : 0;
// Validate IDs
if ($quiz_id <= 0 || $student_id <= 0) {
    $_SESSION['error'] = "Invalid quiz or student ID";
    header("Location: view_quiz_results.php");
    exit();
}
// Get quiz information
try {
    $stmt = $pdo->prepare("SELECT q.*, c.name as class_name, c.subject as class_subject 
                          FROM quizzes q 
                          JOIN classes c ON q.class_id = c.id 
                          WHERE q.id = ?");
    $stmt->execute([$quiz_id]);
    $quiz = $stmt->fetch();
    
    if (!$quiz) {
        $_SESSION['error'] = "Quiz not found";
        header("Location: view_quiz_results.php");
        exit();
    }
} catch (PDOException $e) {
    $_SESSION['error'] = "Database error: " . $e->getMessage();
    header("Location: view_quiz_results.php");
    exit();
}
// Get student information
try {
    $stmt = $pdo->prepare("SELECT s.* FROM students s WHERE s.user_id = ?");
    $stmt->execute([$student_id]);
    $student = $stmt->fetch();
    
    if (!$student) {
        $_SESSION['error'] = "Student not found";
        header("Location: view_quiz_results.php?id=" . $quiz_id);
        exit();
    }
} catch (PDOException $e) {
    $_SESSION['error'] = "Database error: " . $e->getMessage();
    header("Location: view_quiz_results.php?id=" . $quiz_id);
    exit();
}
// Get the latest quiz result for this student and quiz
try {
    $stmt = $pdo->prepare("
        SELECT * FROM quiz_results 
        WHERE user_id = ? AND quiz_id = ? 
        ORDER BY created_at DESC 
        LIMIT 1
    ");
    $stmt->execute([$student_id, $quiz_id]);
    $quiz_result = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$quiz_result) {
        $_SESSION['error'] = "No quiz results found for this student and quiz";
        header("Location: view_quiz_results.php?id=" . $quiz_id);
        exit();
    }
} catch (PDOException $e) {
    $_SESSION['error'] = "Database error: " . $e->getMessage();
    header("Location: view_quiz_results.php?id=" . $quiz_id);
    exit();
}
// Get quiz answers for this result with question details including correct_answer
try {
    $stmt = $pdo->prepare("
        SELECT qa.*, q.question_text, q.question_type, q.option_a, q.option_b, q.option_c, q.option_d, q.correct_answer, q.marks
        FROM quiz_answers qa
        LEFT JOIN questions q ON qa.question_id = q.id
        WHERE qa.quiz_result_id = ?
        ORDER BY qa.question_id
    ");
    $stmt->execute([$quiz_result['id']]);
    $answers = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $_SESSION['error'] = "Database error: " . $e->getMessage();
    header("Location: view_quiz_results.php?id=" . $quiz_id);
    exit();
}
// Calculate total marks from questions
try {
    $stmt = $pdo->prepare("SELECT SUM(marks) as total FROM questions WHERE quiz_id = ?");
    $stmt->execute([$quiz_id]);
    $total_marks = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
} catch (PDOException $e) {
    $_SESSION['error'] = "Database error: " . $e->getMessage();
    header("Location: view_quiz_results.php?id=" . $quiz_id);
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Answers - Admin Panel</title>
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
        
        .stat-card.total-marks {
            border-left-color: #667eea;
        }
        
        .stat-card.total-marks .stat-value {
            color: #667eea;
        }
        
        .stat-card.student-score {
            border-left-color: #28a745;
        }
        
        .stat-card.student-score .stat-value {
            color: #28a745;
        }
        
        .stat-card.student-percentage {
            border-left-color: #ffc107;
        }
        
        .stat-card.student-percentage .stat-value {
            color: #ffc107;
        }
        
        .stat-card.submission-time {
            border-left-color: #dc3545;
        }
        
        .stat-card.submission-time .stat-value {
            color: #dc3545;
            font-size: 18px;
        }
        
        /* Question Cards */
        .question-card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
            margin-bottom: 25px;
            overflow: hidden;
        }
        
        .question-header {
            background: #f8f9fa;
            padding: 15px 20px;
            border-bottom: 1px solid #eee;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .question-title {
            font-size: 18px;
            font-weight: 600;
            color: #333;
        }
        
        .question-marks {
            background: #667eea;
            color: white;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 14px;
            font-weight: 600;
        }
        
        .question-body {
            padding: 20px;
        }
        
        .question-text {
            font-size: 16px;
            line-height: 1.5;
            margin-bottom: 20px;
            color: #333;
        }
        
        /* Options */
        .options-container {
            margin-bottom: 20px;
        }
        
        .options-title {
            font-size: 16px;
            font-weight: 600;
            margin-bottom: 10px;
            color: #555;
        }
        
        .option-list {
            list-style: none;
        }
        
        .option-item {
            padding: 10px 15px;
            margin-bottom: 8px;
            border-radius: 8px;
            background: #f8f9fa;
            display: flex;
            align-items: center;
        }
        
        .option-letter {
            width: 30px;
            height: 30px;
            border-radius: 50%;
            background: #e9ecef;
            color: #495057;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
            margin-right: 15px;
        }
        
        .option-text {
            flex: 1;
        }
        
        .selected-option {
            background: #e3f2fd;
            border-left: 4px solid #2196f3;
        }
        
        .selected-option .option-letter {
            background: #2196f3;
            color: white;
        }
        
        .correct-option {
            background: #e8f5e9;
            border-left: 4px solid #4caf50;
        }
        
        .correct-option .option-letter {
            background: #4caf50;
            color: white;
        }
        
        /* Answer Section */
        .answer-section {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 15px;
        }
        
        .answer-title {
            font-size: 16px;
            font-weight: 600;
            margin-bottom: 10px;
            color: #555;
        }
        
        .student-answer {
            font-size: 16px;
            line-height: 1.5;
            margin-bottom: 10px;
            color: #333;
        }
        
        .answer-status {
            display: flex;
            align-items: center;
            font-weight: 600;
            margin-top: 10px;
        }
        
        .answer-status i {
            margin-right: 8px;
        }
        
        .correct-answer {
            color: #28a745;
        }
        
        .incorrect-answer {
            color: #dc3545;
        }
        
        /* Correct Answer Box */
        .correct-answer-box {
            background: #e8f5e9;
            border: 1px solid #c8e6c9;
            border-radius: 10px;
            padding: 15px;
            margin-top: 15px;
        }
        
        .correct-answer-title {
            font-size: 16px;
            font-weight: 600;
            margin-bottom: 10px;
            color: #2e7d32;
            display: flex;
            align-items: center;
        }
        
        .correct-answer-title i {
            margin-right: 8px;
        }
        
        .correct-answer-text {
            font-size: 16px;
            line-height: 1.5;
            color: #333;
        }
        
        /* Action Buttons */
        .action-buttons {
            display: flex;
            justify-content: space-between;
            margin-top: 30px;
        }
        
        .btn-action {
            padding: 12px 24px;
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
        
        .btn-back-action {
            background: #6c757d;
            color: white;
        }
        
        .btn-back-action:hover {
            background: #5a6268;
        }
        
        .btn-export {
            background: #28a745;
            color: white;
        }
        
        .btn-export:hover {
            background: #218838;
        }
        
        .btn-action i {
            margin-right: 8px;
        }
        
        /* Error and Success Messages */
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
        
        /* Empty State */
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
        
        /* Mobile Responsiveness */
        @media (min-width: 769px) {
            .stats-container {
                grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            }
            
            .action-buttons {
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
            
            .action-buttons {
                flex-direction: column;
                gap: 10px;
            }
            
            .question-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 10px;
            }
            
            .option-item {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .option-letter {
                margin-right: 0;
                margin-bottom: 8px;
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
            
            .quiz-details {
                padding: 15px;
            }
            
            .quiz-title {
                font-size: 18px;
            }
            
            .stats-container {
                grid-template-columns: 1fr;
            }
            
            .stat-card {
                padding: 15px;
            }
            
            .stat-value {
                font-size: 24px;
            }
            
            .question-card {
                margin-bottom: 20px;
            }
            
            .question-header {
                padding: 12px 15px;
            }
            
            .question-title {
                font-size: 16px;
            }
            
            .question-body {
                padding: 15px;
            }
            
            .question-text {
                font-size: 14px;
            }
            
            .option-item {
                padding: 8px 12px;
            }
            
            .answer-section {
                padding: 12px;
            }
            
            .answer-title {
                font-size: 14px;
            }
            
            .student-answer {
                font-size: 14px;
            }
            
            .correct-answer-box {
                padding: 12px;
            }
            
            .correct-answer-title {
                font-size: 14px;
            }
            
            .correct-answer-text {
                font-size: 14px;
            }
            
            .btn-action {
                padding: 10px 20px;
                font-size: 13px;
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
                <h1>Student Answers</h1>
                <button class="menu-toggle" id="menuToggle">
                    <i class="fas fa-bars"></i>
                </button>
            </div>
            
            <!-- Top Bar -->
            <div class="top-bar">
                <div class="welcome-text">
                    <h1>Student Answers</h1>
                    <p>View detailed student quiz responses</p>
                </div>
            </div>
            
            <div class="content-container">
                <div class="content-header">
                    <h2>Quiz Answers for <?= htmlspecialchars($student['first_name'] . ' ' . $student['last_name']) ?></h2>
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
                
                <!-- Back Button -->
                <a href="view_quiz_results.php?id=<?= $quiz_id ?>" class="btn-back">
                    <i class="fas fa-arrow-left"></i> Back to Quiz Results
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
                                    <i class="fas fa-user-graduate"></i>
                                    <?= htmlspecialchars($student['first_name'] . ' ' . $student['last_name']) ?>
                                </div>
                                <div class="quiz-meta-item">
                                    <i class="fas fa-id-card"></i>
                                    <?= htmlspecialchars($student['student_number']) ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="quiz-schedule">
                        <div class="schedule-item">
                            <i class="fas fa-clock"></i>
                            <strong>Submitted:</strong> <?= date('M j, Y g:i A', strtotime($quiz_result['created_at'])) ?>
                        </div>
                    </div>
                </div>
                
                <!-- Stats Cards -->
                <div class="stats-container">
                    <div class="stat-card total-marks">
                        <div class="stat-value"><?= $total_marks ?></div>
                        <div class="stat-label">Total Marks</div>
                    </div>
                    <div class="stat-card student-score">
                        <div class="stat-value"><?= $quiz_result['score'] ?></div>
                        <div class="stat-label">Student Score</div>
                    </div>
                    <div class="stat-card student-percentage">
                        <div class="stat-value"><?= $quiz_result['percentage'] ?>%</div>
                        <div class="stat-label">Percentage</div>
                    </div>
                    <div class="stat-card submission-time">
                        <div class="stat-value"><?= date('M j, Y', strtotime($quiz_result['created_at'])) ?></div>
                        <div class="stat-label">Submission Date</div>
                    </div>
                </div>
                
                <!-- Questions and Answers -->
                <?php if (empty($answers)): ?>
                    <div class="empty-state">
                        <i class="fas fa-question-circle"></i>
                        <h3>No Answers Found</h3>
                        <p>This student did not provide any answers for the quiz.</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($answers as $answer): ?>
                    <div class="question-card">
                        <div class="question-header">
                            <div class="question-title">Question #<?= $answer['question_id'] ?></div>
                            <div class="question-marks"><?= $answer['marks'] ?> marks</div>
                        </div>
                        <div class="question-body">
                            <div class="question-text"><?= nl2br(htmlspecialchars($answer['question_text'])) ?></div>
                            
                            <?php if ($answer['question_type'] === 'multiple_choice' || $answer['question_type'] === 'multiple_select'): ?>
                                <div class="options-container">
                                    <div class="options-title">Options:</div>
                                    <ul class="option-list">
                                        <?php if (!empty($answer['option_a'])): ?>
                                            <li class="option-item 
                                                <?= in_array('A', explode(',', $answer['user_answer'])) ? 'selected-option' : '' ?>
                                                <?= in_array('A', explode(',', $answer['correct_answer'])) ? 'correct-option' : '' ?>">
                                                <div class="option-letter">A</div>
                                                <div class="option-text"><?= htmlspecialchars($answer['option_a']) ?></div>
                                            </li>
                                        <?php endif; ?>
                                        <?php if (!empty($answer['option_b'])): ?>
                                            <li class="option-item 
                                                <?= in_array('B', explode(',', $answer['user_answer'])) ? 'selected-option' : '' ?>
                                                <?= in_array('B', explode(',', $answer['correct_answer'])) ? 'correct-option' : '' ?>">
                                                <div class="option-letter">B</div>
                                                <div class="option-text"><?= htmlspecialchars($answer['option_b']) ?></div>
                                            </li>
                                        <?php endif; ?>
                                        <?php if (!empty($answer['option_c'])): ?>
                                            <li class="option-item 
                                                <?= in_array('C', explode(',', $answer['user_answer'])) ? 'selected-option' : '' ?>
                                                <?= in_array('C', explode(',', $answer['correct_answer'])) ? 'correct-option' : '' ?>">
                                                <div class="option-letter">C</div>
                                                <div class="option-text"><?= htmlspecialchars($answer['option_c']) ?></div>
                                            </li>
                                        <?php endif; ?>
                                        <?php if (!empty($answer['option_d'])): ?>
                                            <li class="option-item 
                                                <?= in_array('D', explode(',', $answer['user_answer'])) ? 'selected-option' : '' ?>
                                                <?= in_array('D', explode(',', $answer['correct_answer'])) ? 'correct-option' : '' ?>">
                                                <div class="option-letter">D</div>
                                                <div class="option-text"><?= htmlspecialchars($answer['option_d']) ?></div>
                                            </li>
                                        <?php endif; ?>
                                    </ul>
                                </div>
                            <?php endif; ?>
                            
                            <div class="answer-section">
                                <div class="answer-title">Student Answer:</div>
                                <?php if ($answer['question_type'] === 'short_answer'): ?>
                                    <div class="student-answer">
                                        <?php if (!empty($answer['user_answer'])): ?>
                                            <?= nl2br(htmlspecialchars($answer['user_answer'])) ?>
                                        <?php else: ?>
                                            <em>No answer provided</em>
                                        <?php endif; ?>
                                    </div>
                                <?php else: ?>
                                    <div class="student-answer">
                                        <?php if (!empty($answer['user_answer'])): ?>
                                            <strong>Selected:</strong> <?= htmlspecialchars($answer['user_answer']) ?>
                                        <?php else: ?>
                                            <em>No answer provided</em>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                                
                                <div class="answer-status">
                                    <?php if ($answer['is_correct'] == 1): ?>
                                        <i class="fas fa-check-circle"></i>
                                        <span class="correct-answer">Correct</span>
                                    <?php else: ?>
                                        <i class="fas fa-times-circle"></i>
                                        <span class="incorrect-answer">Incorrect</span>
                                    <?php endif; ?>
                                </div>
                                
                                <?php if ($answer['is_correct'] != 1): ?>
                                    <div class="correct-answer-box">
                                        <div class="correct-answer-title">
                                            <i class="fas fa-lightbulb"></i> Correct Answer:
                                        </div>
                                        <?php if ($answer['question_type'] === 'short_answer'): ?>
                                            <div class="correct-answer-text"><?= nl2br(htmlspecialchars($answer['correct_answer'])) ?></div>
                                        <?php else: ?>
                                            <div class="correct-answer-text">
                                                <?php 
                                                $correct_options = explode(',', $answer['correct_answer']);
                                                $correct_texts = [];
                                                
                                                if (in_array('A', $correct_options) && !empty($answer['option_a'])) {
                                                    $correct_texts[] = 'A: ' . htmlspecialchars($answer['option_a']);
                                                }
                                                if (in_array('B', $correct_options) && !empty($answer['option_b'])) {
                                                    $correct_texts[] = 'B: ' . htmlspecialchars($answer['option_b']);
                                                }
                                                if (in_array('C', $correct_options) && !empty($answer['option_c'])) {
                                                    $correct_texts[] = 'C: ' . htmlspecialchars($answer['option_c']);
                                                }
                                                if (in_array('D', $correct_options) && !empty($answer['option_d'])) {
                                                    $correct_texts[] = 'D: ' . htmlspecialchars($answer['option_d']);
                                                }
                                                
                                                echo implode(', ', $correct_texts);
                                                ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
                
                <!-- Action Buttons -->
                <div class="action-buttons">
                    <a href="view_quiz_results.php?id=<?= $quiz_id ?>" class="btn-action btn-back-action">
                        <i class="fas fa-arrow-left"></i> Back to Results
                    </a>
                    <a href="export_quiz_answers.php?quiz_result_id=<?= $quiz_result['id'] ?>" class="btn-action btn-export">
                        <i class="fas fa-download"></i> Export Answers
                    </a>
                </div>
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