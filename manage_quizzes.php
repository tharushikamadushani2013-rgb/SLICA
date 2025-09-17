<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header("Location: ../auth/login.php");
    exit();
}
require_once '../config/db.php';
// Delete quiz
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $quiz_id = $_GET['delete'];
    
    try {
        // Check if quiz has results
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM quiz_results WHERE quiz_id = ?");
        $stmt->execute([$quiz_id]);
        $result_count = $stmt->fetchColumn();
        
        if ($result_count > 0) {
            $_SESSION['error'] = "Cannot delete quiz with existing results";
            header("Location: manage_quizzes.php");
            exit();
        }
        
        // Start transaction for atomic operations
        $pdo->beginTransaction();
        
        // Delete questions for this quiz
        $stmt = $pdo->prepare("DELETE FROM questions WHERE quiz_id = ?");
        $stmt->execute([$quiz_id]);
        
        // Delete the quiz
        $stmt = $pdo->prepare("DELETE FROM quizzes WHERE id = ?");
        $stmt->execute([$quiz_id]);
        
        // Commit transaction
        $pdo->commit();
        
        $_SESSION['success'] = "Quiz and all related data deleted successfully!";
        header("Location: manage_quizzes.php");
        exit();
    } catch (PDOException $e) {
        // Rollback transaction in case of error
        $pdo->rollBack();
        $error = "Error deleting quiz: " . $e->getMessage();
    }
}
// Search functionality
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$search_query = '';
$params = [];
if (!empty($search)) {
    $search_query = "WHERE q.title LIKE ? OR q.description LIKE ? OR c.name LIKE ?";
    $search_param = "%$search%";
    $params = [$search_param, $search_param, $search_param];
}
// Pagination
$limit = 10;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $limit;
// Get total quizzes count for pagination
$count_sql = "SELECT COUNT(*) FROM quizzes q JOIN classes c ON q.class_id = c.id $search_query";
$stmt = $pdo->prepare($count_sql);
$stmt->execute($params);
$total_quizzes = $stmt->fetchColumn();
$total_pages = ceil($total_quizzes / $limit);
// Get all quizzes with class information and result count
$sql = "SELECT q.*, c.name as class_name, 
               (SELECT COUNT(*) FROM quiz_results WHERE quiz_id = q.id) as result_count 
        FROM quizzes q 
        JOIN classes c ON q.class_id = c.id 
        $search_query 
        ORDER BY q.created_at DESC LIMIT $limit OFFSET $offset";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$quizzes = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Quizzes - Admin Panel</title>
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
            margin-bottom: 15px;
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
            width: 100%;
        }
        .content-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            border-bottom: 1px solid #eee;
            padding-bottom: 15px;
        }
        .content-header h2 {
            font-size: 22px;
            color: #333;
        }
        .btn-create {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            transition: all 0.3s ease;
        }
        .btn-create:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.3);
        }
        .btn-create i {
            margin-right: 8px;
        }
        
        /* Search Bar */
        .search-container {
            margin-bottom: 20px;
        }
        .search-form {
            display: flex;
            gap: 10px;
        }
        .search-input {
            flex: 1;
            padding: 10px 15px;
            border: 2px solid #e1e5eb;
            border-radius: 8px;
            font-size: 13px;
            transition: all 0.3s ease;
        }
        .search-input:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 4px rgba(102, 126, 234, 0.1);
        }
        .btn-search {
            padding: 10px 20px;
            background: #667eea;
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        .btn-search:hover {
            background: #5a67d8;
        }
        
        /* Results Info */
        .results-info {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
            color: #666;
            font-size: 13px;
        }
        
        .quiz-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }
        .quiz-table th {
            background: #f8f9fa;
            padding: 15px;
            text-align: left;
            font-weight: 600;
            color: #555;
            border-bottom: 2px solid #eee;
        }
        .quiz-table td {
            padding: 15px;
            border-bottom: 1px solid #eee;
            vertical-align: middle;
        }
        .quiz-table tr:hover {
            background: #f8f9fa;
        }
        .quiz-title {
            font-weight: 600;
            color: #333;
        }
        .quiz-class {
            color: #667eea;
            font-weight: 500;
        }
        .quiz-description {
            color: #666;
            max-width: 300px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .quiz-meta {
            display: flex;
            flex-direction: column;
            gap: 5px;
        }
        .quiz-date {
            color: #888;
            font-size: 13px;
        }
        .quiz-schedule {
            display: flex;
            align-items: center;
            color: #666;
            font-size: 13px;
        }
        .quiz-schedule i {
            margin-right: 5px;
            color: #667eea;
        }
        .quiz-info {
            display: flex;
            align-items: center;
            gap: 15px;
        }
        .quiz-duration, .quiz-marks {
            display: flex;
            align-items: center;
            font-size: 13px;
            color: #666;
        }
        .quiz-duration i, .quiz-marks i {
            margin-right: 5px;
            color: #667eea;
        }
        .action-buttons {
            display: flex;
            gap: 8px;
        }
        .btn-action {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            border: none;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
        }
        .btn-view {
            background: #e3f2fd;
            color: #1976d2;
        }
        .btn-view:hover {
            background: #1976d2;
            color: white;
        }
        .btn-edit {
            background: #e8f5e9;
            color: #388e3c;
        }
        .btn-edit:hover {
            background: #388e3c;
            color: white;
        }
        .btn-edit.disabled {
            background: #f5f5f5;
            color: #aaa;
            cursor: not-allowed;
        }
        .btn-edit.disabled:hover {
            background: #f5f5f5;
            color: #aaa;
        }
        .btn-questions {
            background: #fff3e0;
            color: #f57c00;
        }
        .btn-questions:hover {
            background: #f57c00;
            color: white;
        }
        .btn-delete {
            background: #ffebee;
            color: #d32f2f;
        }
        .btn-delete:hover {
            background: #d32f2f;
            color: white;
        }
        .btn-delete.disabled {
            background: #f5f5f5;
            color: #aaa;
            cursor: not-allowed;
        }
        .btn-delete.disabled:hover {
            background: #f5f5f5;
            color: #aaa;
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
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        .error-message i {
            margin-right: 10px;
            font-size: 18px;
        }
        .success-message {
            background: #d4edda;
            color: #155724;
            padding: 12px 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        .success-message i {
            margin-right: 10px;
            font-size: 18px;
        }
        .quiz-status {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            margin-left: 10px;
        }
        .status-has-results {
            background: #e3f2fd;
            color: #1976d2;
        }
        .status-no-results {
            background: #e8f5e9;
            color: #388e3c;
        }
        
        /* Tooltip */
        .tooltip {
            position: relative;
            display: inline-block;
        }
        .tooltip .tooltiptext {
            visibility: hidden;
            width: 200px;
            background-color: #555;
            color: #fff;
            text-align: center;
            border-radius: 6px;
            padding: 5px;
            position: absolute;
            z-index: 1;
            bottom: 125%;
            left: 50%;
            margin-left: -100px;
            opacity: 0;
            transition: opacity 0.3s;
            font-size: 12px;
        }
        .tooltip:hover .tooltiptext {
            visibility: visible;
            opacity: 1;
        }
        
        /* Pagination */
        .pagination {
            display: flex;
            justify-content: center;
            margin-top: 20px;
            gap: 5px;
        }
        .page-item {
            display: inline-block;
        }
        .page-link {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 40px;
            height: 40px;
            border-radius: 8px;
            background: #f8f9fa;
            color: #667eea;
            text-decoration: none;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        .page-link:hover {
            background: #e9ecef;
        }
        .page-link.active {
            background: #667eea;
            color: white;
        }
        .page-link.disabled {
            color: #adb5bd;
            pointer-events: none;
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
            
            .content-container {
                padding: 20px;
            }
            
            .content-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 15px;
            }
            
            .search-form {
                flex-direction: column;
            }
            
            .quiz-table {
                font-size: 13px;
            }
            
            .quiz-table th,
            .quiz-table td {
                padding: 10px 5px;
            }
            
            .action-buttons {
                flex-wrap: wrap;
            }
            
            .results-info {
                flex-direction: column;
                align-items: flex-start;
                gap: 5px;
            }
            
            .quiz-info {
                flex-direction: column;
                align-items: flex-start;
                gap: 5px;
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
                font-size: 20px;
            }
            
            .content-container {
                padding: 15px;
            }
            
            .content-header h2 {
                font-size: 18px;
            }
            
            .btn-create {
                padding: 8px 15px;
                font-size: 13px;
            }
            
            .search-input {
                padding: 8px 12px;
                font-size: 13px;
            }
            
            .btn-search {
                padding: 8px 15px;
                font-size: 13px;
            }
            
            .quiz-table {
                font-size: 12px;
            }
            
            .quiz-table th,
            .quiz-table td {
                padding: 8px 3px;
            }
            
            .quiz-title {
                font-size: 14px;
            }
            
            .quiz-class {
                font-size: 13px;
            }
            
            .quiz-schedule {
                font-size: 12px;
            }
            
            .quiz-duration, .quiz-marks {
                font-size: 12px;
            }
            
            .btn-action {
                width: 32px;
                height: 32px;
            }
            
            .btn-action i {
                font-size: 14px;
            }
            
            .quiz-status {
                font-size: 10px;
                padding: 2px 6px;
            }
            
            .page-link {
                width: 36px;
                height: 36px;
                font-size: 14px;
            }
            
            .success-message,
            .error-message {
                padding: 10px 15px;
                font-size: 13px;
            }
            
            .empty-state i {
                font-size: 48px;
            }
            
            .empty-state h3 {
                font-size: 16px;
            }
            
            .empty-state p {
                font-size: 14px;
            }
            
            .empty-state .btn-create {
                padding: 8px 15px;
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
                <h1>Manage Quizzes</h1>
                <button class="menu-toggle" id="menuToggle">
                    <i class="fas fa-bars"></i>
                </button>
            </div>
            
            <!-- Top Bar -->
            <div class="top-bar">
                <div class="welcome-text">
                    <h1>Manage Quizzes</h1>
                    <p>View and manage all quizzes</p>
                </div>
            </div>
            
            <div class="content-container">
                <div class="content-header">
                    <h2>All Quizzes</h2>
                    <a href="create_quiz.php" class="btn-create">
                        <i class="fas fa-plus-circle"></i> Create New Quiz
                    </a>
                </div>
                
                <?php if (isset($error)): ?>
                    <div class="error-message">
                        <i class="fas fa-exclamation-circle"></i>
                        <span><?= $error ?></span>
                    </div>
                <?php endif; ?>
                
                <?php if (isset($_SESSION['success'])): ?>
                    <div class="success-message">
                        <i class="fas fa-check-circle"></i>
                        <span><?= $_SESSION['success'] ?></span>
                    </div>
                    <?php unset($_SESSION['success']); ?>
                <?php endif; ?>
                
                <!-- Search Bar -->
                <div class="search-container">
                    <form method="GET" class="search-form">
                        <input type="text" name="search" class="search-input" 
                               placeholder="Search quizzes by title, description, or class..." 
                               value="<?= htmlspecialchars($search) ?>">
                        <button type="submit" class="btn-search">
                            <i class="fas fa-search"></i> Search
                        </button>
                    </form>
                </div>
                
                <?php if (empty($quizzes)): ?>
                    <div class="empty-state">
                        <i class="fas fa-question-circle"></i>
                        <h3>No Quizzes Found</h3>
                        <p><?= !empty($search) ? 'No quizzes found matching your search.' : 'You haven\'t created any quizzes yet.' ?></p>
                        <a href="create_quiz.php" class="btn-create">
                            <i class="fas fa-plus-circle"></i> Create Your First Quiz
                        </a>
                    </div>
                <?php else: ?>
                    <!-- Results Info -->
                    <div class="results-info">
                        <span>Showing <?= count($quizzes) ?> of <?= $total_quizzes ?> quizzes</span>
                        <span>Page <?= $page ?> of <?= $total_pages ?></span>
                    </div>
                    
                    <table class="quiz-table">
                        <thead>
                            <tr>
                                <th>Title</th>
                                <th>Class</th>
                                <th>Duration & Marks</th>
                                <th>Schedule</th>
                                <th>Created</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($quizzes as $quiz): ?>
                                <tr>
                                    <td class="quiz-title">
                                        <?= htmlspecialchars($quiz['title']) ?>
                                        <?php if ($quiz['result_count'] > 0): ?>
                                            <span class="quiz-status status-has-results">Has Results</span>
                                        <?php else: ?>
                                            <span class="quiz-status status-no-results">No Results</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="quiz-class"><?= htmlspecialchars($quiz['class_name']) ?></td>
                                    <td>
                                        <div class="quiz-info">
                                            <div class="quiz-duration">
                                                <i class="fas fa-clock"></i>
                                                <?= $quiz['duration'] ?> min
                                            </div>
                                            <div class="quiz-marks">
                                                <i class="fas fa-star"></i>
                                                <?= $quiz['total_marks'] ?> marks
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="quiz-meta">
                                            <div class="quiz-schedule">
                                                <i class="fas fa-play"></i>
                                                <?= date('M j, Y g:i A', strtotime($quiz['start_date'])) ?>
                                            </div>
                                            <div class="quiz-schedule">
                                                <i class="fas fa-stop"></i>
                                                <?= date('M j, Y g:i A', strtotime($quiz['deadline_date'])) ?>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="quiz-date"><?= date('M j, Y', strtotime($quiz['created_at'])) ?></td>
                                    <td>
                                        <div class="action-buttons">
                                            <a href="view_quiz.php?id=<?= $quiz['id'] ?>" class="btn-action btn-view" title="View Quiz">
                                                <i class="fas fa-eye"></i>
                                            </a>
                                            <?php if ($quiz['result_count'] == 0): ?>
                                                <a href="edit_quiz.php?id=<?= $quiz['id'] ?>" class="btn-action btn-edit" title="Edit Quiz">
                                                    <i class="fas fa-edit"></i>
                                                </a>
                                                <a href="quiz_questions.php?id=<?= $quiz['id'] ?>" class="btn-action btn-questions" title="Manage Questions">
                                                    <i class="fas fa-question-circle"></i>
                                                </a>
                                                <a href="manage_quizzes.php?delete=<?= $quiz['id'] ?>" class="btn-action btn-delete" title="Delete Quiz" onclick="return confirm('Are you sure you want to delete this quiz? This action cannot be undone.')">
                                                    <i class="fas fa-trash"></i>
                                                </a>
                                            <?php else: ?>
                                                <div class="tooltip">
                                                    <a href="#" class="btn-action btn-edit disabled" title="Cannot edit quiz with results">
                                                        <i class="fas fa-edit"></i>
                                                    </a>
                                                    <span class="tooltiptext">Cannot edit quiz with existing results</span>
                                                </div>
                                                <div class="tooltip">
                                                    <a href="#" class="btn-action btn-questions disabled" title="Cannot manage questions for quiz with results">
                                                        <i class="fas fa-question-circle"></i>
                                                    </a>
                                                    <span class="tooltiptext">Cannot manage questions for quiz with existing results</span>
                                                </div>
                                                <div class="tooltip">
                                                    <a href="#" class="btn-action btn-delete disabled" title="Cannot delete quiz with results">
                                                        <i class="fas fa-trash"></i>
                                                    </a>
                                                    <span class="tooltiptext">Cannot delete quiz with existing results</span>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    
                    <!-- Pagination -->
                    <?php if ($total_pages > 1): ?>
                        <div class="pagination">
                            <?php if ($page > 1): ?>
                                <a href="?page=<?= $page - 1 ?><?= !empty($search) ? '&search=' . urlencode($search) : '' ?>" class="page-link">
                                    <i class="fas fa-chevron-left"></i>
                                </a>
                            <?php else: ?>
                                <span class="page-link disabled">
                                    <i class="fas fa-chevron-left"></i>
                                </span>
                            <?php endif; ?>
                            
                            <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                                <?php if ($i == $page): ?>
                                    <span class="page-link active"><?= $i ?></span>
                                <?php else: ?>
                                    <a href="?page=<?= $i ?><?= !empty($search) ? '&search=' . urlencode($search) : '' ?>" class="page-link"><?= $i ?></a>
                                <?php endif; ?>
                            <?php endfor; ?>
                            
                            <?php if ($page < $total_pages): ?>
                                <a href="?page=<?= $page + 1 ?><?= !empty($search) ? '&search=' . urlencode($search) : '' ?>" class="page-link">
                                    <i class="fas fa-chevron-right"></i>
                                </a>
                            <?php else: ?>
                                <span class="page-link disabled">
                                    <i class="fas fa-chevron-right"></i>
                                </span>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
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