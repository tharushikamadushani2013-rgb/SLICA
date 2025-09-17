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
// Get student's enrolled classes with names
$stmt = $pdo->prepare("SELECT c.id, c.name FROM enrollments e JOIN classes c ON e.class_id = c.id WHERE e.student_id = ?");
$stmt->execute([$student['id']]);
$enrolledClasses = $stmt->fetchAll();
$enrolledClassIds = array_column($enrolledClasses, 'id');
// Get filter parameters
$recordsPerPage = 10;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $recordsPerPage;
$searchTerm = isset($_GET['search']) ? trim($_GET['search']) : '';
$classFilter = isset($_GET['class']) ? (int)$_GET['class'] : 0;
// Build the base query
$countQuery = "SELECT COUNT(DISTINCT q.id) as total 
               FROM quizzes q
               LEFT JOIN quiz_results qr ON q.id = qr.quiz_id AND qr.user_id = ?
               WHERE (q.deadline_date IS NULL OR q.deadline_date >= NOW() OR qr.id IS NOT NULL)
               AND q.class_id IN (" . implode(',', array_fill(0, count($enrolledClassIds), '?')) . ")";
$query = "SELECT q.*, 
                 (SELECT COUNT(*) FROM questions WHERE quiz_id = q.id) as question_count,
                 (SELECT SUM(marks) FROM questions WHERE quiz_id = q.id) as total_marks,
                 qr.id as result_id, qr.percentage as result_percentage
          FROM quizzes q
          LEFT JOIN quiz_results qr ON q.id = qr.quiz_id AND qr.user_id = ?
          WHERE (q.deadline_date IS NULL OR q.deadline_date >= NOW() OR qr.id IS NOT NULL)
          AND q.class_id IN (" . implode(',', array_fill(0, count($enrolledClassIds), '?')) . ")";
$params = [$_SESSION['user_id']];
// Add enrolled class IDs to parameters
foreach ($enrolledClassIds as $classId) {
    $params[] = $classId;
}
// Add class filter if selected
if ($classFilter > 0) {
    $query .= " AND q.class_id = ?";
    $countQuery .= " AND q.class_id = ?";
    $params[] = $classFilter;
}
// Add search conditions if search term is provided
if (!empty($searchTerm)) {
    $query .= " AND (q.title LIKE ? OR q.description LIKE ?)";
    $countQuery .= " AND (q.title LIKE ? OR q.description LIKE ?)";
    $searchPattern = "%{$searchTerm}%";
    $params[] = $searchPattern;
    $params[] = $searchPattern;
}
// Add order by and pagination
$query .= " ORDER BY q.created_at DESC LIMIT " . (int)$recordsPerPage . " OFFSET " . (int)$offset;
// Get total records count
$countParams = [$_SESSION['user_id']];
foreach ($enrolledClassIds as $classId) {
    $countParams[] = $classId;
}
if ($classFilter > 0) {
    $countParams[] = $classFilter;
}
if (!empty($searchTerm)) {
    $countParams[] = $searchPattern;
    $countParams[] = $searchPattern;
}
$countStmt = $pdo->prepare($countQuery);
$countStmt->execute($countParams);
$totalRecords = $countStmt->fetch(PDO::FETCH_ASSOC)['total'];
$totalPages = ceil($totalRecords / $recordsPerPage);
// Get quizzes for current page
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$quizzes = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quizzes - Student Portal</title>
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
        .content-section {
            background: white;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 25px;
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
            color: #4facfe;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 15px;
            font-size: 18px;
        }
        .section-title {
            font-size: 22px;
            font-weight: 600;
            color: #333;
        }
        .filter-container {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            flex-wrap: wrap;
            gap: 15px;
        }
        .filter-group {
            display: flex;
            align-items: center;
            gap: 10px;
            flex: 1;
        }
        .filter-label {
            font-weight: 600;
            color: #555;
            white-space: nowrap;
        }
        .filter-select {
            padding: 8px 12px;
            border: 1px solid #ddd;
            border-radius: 8px;
            font-size: 14px;
            background: white;
            min-width: 200px;
            transition: all 0.3s ease;
            flex: 1;
        }
        .filter-select:focus {
            outline: none;
            border-color: #4facfe;
            box-shadow: 0 0 0 3px rgba(79, 172, 254, 0.1);
        }
        .search-box {
            position: relative;
            flex: 1;
            max-width: 400px;
        }
        .search-box input {
            width: 100%;
            padding: 10px 40px 10px 15px;
            border: 1px solid #ddd;
            border-radius: 25px;
            font-size: 14px;
            transition: all 0.3s ease;
        }
        .search-box input:focus {
            outline: none;
            border-color: #4facfe;
            box-shadow: 0 0 0 3px rgba(79, 172, 254, 0.1);
        }
        .search-box button {
            position: absolute;
            right: 5px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: #4facfe;
            cursor: pointer;
            padding: 5px;
        }
        .quiz-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 20px;
        }
        .quiz-card {
            background: #f8f9fa;
            border-radius: 12px;
            padding: 20px;
            border: 1px solid #e9ecef;
            transition: transform 0.3s ease;
            position: relative;
            overflow: hidden;
        }
        .quiz-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        .quiz-header {
            margin-bottom: 15px;
        }
        .quiz-title {
            font-size: 18px;
            font-weight: 600;
            color: #333;
            margin-bottom: 10px;
        }
        .quiz-description {
            color: #666;
            font-size: 14px;
            line-height: 1.5;
            margin-bottom: 15px;
        }
        .quiz-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 15px;
        }
        .meta-item {
            display: flex;
            align-items: center;
            font-size: 13px;
            color: #666;
        }
        .meta-item i {
            margin-right: 5px;
            color: #4facfe;
        }
        .quiz-actions {
            display: flex;
            gap: 10px;
        }
        .btn {
            padding: 8px 15px;
            border: none;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex: 1;
        }
        .btn:hover {
            transform: translateY(-1px);
        }
        .btn-primary {
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
            color: white;
        }
        .btn-primary:hover {
            box-shadow: 0 5px 15px rgba(79, 172, 254, 0.3);
        }
        .btn-secondary {
            background: #6c757d;
            color: white;
        }
        .btn-secondary:hover {
            background: #5a6268;
        }
        .btn-success {
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            color: white;
        }
        .btn-success:hover {
            box-shadow: 0 5px 15px rgba(40, 167, 69, 0.3);
        }
        .btn i {
            margin-right: 5px;
        }
        .result-badge {
            position: absolute;
            top: 15px;
            right: 15px;
            background: #28a745;
            color: white;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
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
            background: #f8d7da;
            color: #721c24;
            padding: 12px 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
        }
        .error-message i {
            margin-right: 10px;
        }
        .pagination {
            display: flex;
            justify-content: center;
            margin-top: 20px;
            flex-wrap: wrap;
        }
        .pagination a, .pagination span {
            display: inline-block;
            padding: 8px 16px;
            margin: 0 4px;
            border-radius: 5px;
            text-decoration: none;
            color: #4facfe;
            border: 1px solid #ddd;
            transition: all 0.3s ease;
        }
        .pagination a:hover {
            background: #4facfe;
            color: white;
            border-color: #4facfe;
        }
        .pagination .active {
            background: #4facfe;
            color: white;
            border-color: #4facfe;
        }
        .pagination .disabled {
            color: #ccc;
            cursor: not-allowed;
        }
        .records-info {
            text-align: right;
            color: #666;
            font-size: 14px;
            margin-bottom: 10px;
        }
        .deadline-info {
            font-size: 12px;
            margin-top: 5px;
            display: flex;
            align-items: center;
        }
        .deadline-info i {
            margin-right: 5px;
        }
        .deadline-passed {
            color: #dc3545;
            font-weight: 600;
        }
        .deadline-upcoming {
            color: #28a745;
        }
        .class-info {
            font-size: 12px;
            color: #6c757d;
            margin-top: 5px;
            display: flex;
            align-items: center;
        }
        .class-info i {
            margin-right: 5px;
            color: #4facfe;
        }
        .clear-filters {
            background: #f8f9fa;
            border: 1px solid #ddd;
            color: #6c757d;
            padding: 6px 12px;
            border-radius: 6px;
            font-size: 14px;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
        }
        .clear-filters:hover {
            background: #e9ecef;
            color: #495057;
        }
        .clear-filters i {
            margin-right: 5px;
        }
        
        /* Media Queries */
        @media (max-width: 1200px) {
            .quiz-grid {
                grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            }
        }
        
        @media (max-width: 992px) {
            .page-title h1 {
                font-size: 24px;
            }
            .section-title {
                font-size: 20px;
            }
            .quiz-grid {
                grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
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
            
            .content-section {
                padding: 20px;
            }
            
            .quiz-grid {
                grid-template-columns: 1fr;
            }
            
            .filter-container {
                flex-direction: column;
                align-items: stretch;
            }
            
            .filter-group {
                width: 100%;
            }
            
            .filter-select {
                width: 100%;
                min-width: auto;
            }
            
            .search-box {
                max-width: 100%;
            }
            
            .records-info {
                text-align: center;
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
            
            .content-section {
                padding: 15px;
            }
            
            .section-header {
                margin-bottom: 15px;
                padding-bottom: 10px;
            }
            
            .section-title {
                font-size: 18px;
            }
            
            .quiz-card {
                padding: 15px;
            }
            
            .quiz-title {
                font-size: 16px;
            }
            
            .quiz-meta {
                gap: 8px;
            }
            
            .quiz-actions {
                flex-direction: column;
            }
            
            .btn {
                width: 100%;
            }
            
            .pagination a, .pagination span {
                padding: 6px 12px;
                margin: 2px;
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
                    <h1>Quizzes</h1>
                </div>
                <button class="menu-toggle" id="menuToggle">
                    <i class="fas fa-bars"></i>
                </button>
            </div>
            
            <!-- Page Header -->
            <div class="page-header">
                <div class="page-title">
                    <h1>Available Quizzes</h1>
                    <p>Take quizzes to test your knowledge</p>
                </div>
                <a href="dashboard.php" class="back-btn">
                    <i class="fas fa-arrow-left"></i> Back to Dashboard
                </a>
            </div>
            
            <!-- Success/Error Messages -->
            <?php if (isset($_SESSION['success'])): ?>
                <div class="success-message">
                    <i class="fas fa-check-circle"></i>
                    <span><?= $_SESSION['success'] ?></span>
                </div>
                <?php unset($_SESSION['success']); ?>
            <?php endif; ?>
            
            <?php if (isset($_SESSION['error'])): ?>
                <div class="error-message">
                    <i class="fas fa-exclamation-circle"></i>
                    <span><?= $_SESSION['error'] ?></span>
                </div>
                <?php unset($_SESSION['error']); ?>
            <?php endif; ?>
            
            <!-- Quizzes Section -->
            <div class="content-section">
                <div class="section-header">
                    <div class="section-icon">
                        <i class="fas fa-clipboard-list"></i>
                    </div>
                    <h2 class="section-title">My Quizzes</h2>
                </div>
                
                <!-- Filters -->
                <div class="filter-container">
                    <div class="filter-group">
                        <label class="filter-label">Filter by Class:</label>
                        <select class="filter-select" id="classFilter" onchange="applyFilters()">
                            <option value="0">All Classes</option>
                            <?php foreach ($enrolledClasses as $class): ?>
                                <option value="<?= $class['id'] ?>" <?= $classFilter == $class['id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($class['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if ($classFilter > 0 || !empty($searchTerm)): ?>
                            <button class="clear-filters" onclick="clearFilters()">
                                <i class="fas fa-times"></i> Clear
                            </button>
                        <?php endif; ?>
                    </div>
                    
                    <div class="search-box">
                        <form method="GET" action="" id="searchForm">
                            <input type="hidden" name="class" id="hiddenClassFilter" value="<?= $classFilter ?>">
                            <input type="text" name="search" placeholder="Search quizzes by title or description..." value="<?= htmlspecialchars($searchTerm) ?>">
                            <button type="submit">
                                <i class="fas fa-search"></i>
                            </button>
                        </form>
                    </div>
                </div>
                
                <?php if (empty($quizzes)): ?>
                    <div class="empty-state">
                        <i class="fas fa-clipboard-list"></i>
                        <p>
                            <?php if ($classFilter > 0): ?>
                                No quizzes found for the selected class.
                            <?php elseif (!empty($searchTerm)): ?>
                                No quizzes found matching your search.
                            <?php else: ?>
                                No quizzes available for your enrolled classes.
                            <?php endif; ?>
                        </p>
                    </div>
                <?php else: ?>
                    <!-- Records Info -->
                    <div class="records-info">
                        Showing <?= min($recordsPerPage, $totalRecords - ($page - 1) * $recordsPerPage) ?> of <?= $totalRecords ?> quizzes
                    </div>
                    
                    <!-- Quiz Grid -->
                    <div class="quiz-grid">
                        <?php foreach ($quizzes as $quiz): ?>
                            <?php 
                            // Check if deadline has passed
                            $deadlinePassed = !empty($quiz['deadline_date']) && strtotime($quiz['deadline_date']) < time();
                            
                            // Get class name for the quiz
                            $className = '';
                            foreach ($enrolledClasses as $class) {
                                if ($class['id'] == $quiz['class_id']) {
                                    $className = $class['name'];
                                    break;
                                }
                            }
                            ?>
                            <div class="quiz-card">
                                <?php if ($quiz['result_id']): ?>
                                    <div class="result-badge">
                                        <?= $quiz['result_percentage'] ?>%
                                    </div>
                                <?php endif; ?>
                                
                                <div class="quiz-header">
                                    <h3 class="quiz-title"><?= htmlspecialchars($quiz['title']) ?></h3>
                                    <p class="quiz-description"><?= htmlspecialchars($quiz['description']) ?></p>
                                </div>
                                
                                <div class="quiz-meta">
                                    <div class="meta-item">
                                        <i class="fas fa-question-circle"></i>
                                        <span><?= $quiz['question_count'] ?> Questions</span>
                                    </div>
                                    <div class="meta-item">
                                        <i class="fas fa-star"></i>
                                        <span><?= $quiz['total_marks'] ?> Points</span>
                                    </div>
                                    <div class="meta-item">
                                        <i class="fas fa-hourglass-half"></i>
                                        <span><?= $quiz['duration'] ?> Min</span>
                                    </div>
                                </div>
                                
                                <div class="class-info">
                                    <i class="fas fa-chalkboard-teacher"></i>
                                    <span><?= htmlspecialchars($className) ?></span>
                                </div>
                                
                                <?php if (!empty($quiz['deadline_date'])): ?>
                                    <div class="deadline-info <?= $deadlinePassed ? 'deadline-passed' : 'deadline-upcoming' ?>">
                                        <i class="fas fa-calendar-alt"></i>
                                        Deadline: <?= date('M d, Y h:i A', strtotime($quiz['deadline_date'])) ?>
                                        <?php if ($deadlinePassed): ?>
                                            <span>(Passed)</span>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                                
                                <div class="quiz-actions">
                                    <?php if ($quiz['result_id']): ?>
                                        <a href="quiz_results.php?quiz_id=<?= $quiz['id'] ?>&result_id=<?= $quiz['result_id'] ?>" class="btn btn-success">
                                            <i class="fas fa-chart-bar"></i> View Results
                                        </a>
                                        <?php if (!$deadlinePassed): ?>
                                            <a href="take_quiz.php?quiz_id=<?= $quiz['id'] ?>" class="btn btn-secondary">
                                                <i class="fas fa-redo"></i> Retake
                                            </a>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <?php if (!$deadlinePassed): ?>
                                            <a href="take_quiz.php?quiz_id=<?= $quiz['id'] ?>" class="btn btn-primary">
                                                <i class="fas fa-play"></i> Take Quiz
                                            </a>
                                        <?php else: ?>
                                            <button class="btn btn-secondary" disabled>
                                                <i class="fas fa-lock"></i> Closed
                                            </button>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    
                    <!-- Pagination -->
                    <?php if ($totalPages > 1): ?>
                    <div class="pagination">
                        <?php if ($page > 1): ?>
                            <a href="?page=<?= $page - 1 ?><?= $classFilter > 0 ? '&class=' . $classFilter : '' ?><?= !empty($searchTerm) ? '&search=' . urlencode($searchTerm) : '' ?>">
                                <i class="fas fa-chevron-left"></i> Previous
                            </a>
                        <?php else: ?>
                            <span class="disabled"><i class="fas fa-chevron-left"></i> Previous</span>
                        <?php endif; ?>
                        
                        <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                            <?php if ($i == $page): ?>
                                <span class="active"><?= $i ?></span>
                            <?php else: ?>
                                <a href="?page=<?= $i ?><?= $classFilter > 0 ? '&class=' . $classFilter : '' ?><?= !empty($searchTerm) ? '&search=' . urlencode($searchTerm) : '' ?>">
                                    <?= $i ?>
                                </a>
                            <?php endif; ?>
                        <?php endfor; ?>
                        
                        <?php if ($page < $totalPages): ?>
                            <a href="?page=<?= $page + 1 ?><?= $classFilter > 0 ? '&class=' . $classFilter : '' ?><?= !empty($searchTerm) ? '&search=' . urlencode($searchTerm) : '' ?>">
                                Next <i class="fas fa-chevron-right"></i>
                            </a>
                        <?php else: ?>
                            <span class="disabled">Next <i class="fas fa-chevron-right"></i></span>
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
        
        function applyFilters() {
            const classFilter = document.getElementById('classFilter').value;
            const searchForm = document.getElementById('searchForm');
            const hiddenClassFilter = document.getElementById('hiddenClassFilter');
            
            // Update hidden class filter value
            hiddenClassFilter.value = classFilter;
            
            // Submit the form
            searchForm.submit();
        }
        
        function clearFilters() {
            // Reset all filters
            window.location.href = 'quizzes.php';
        }
    </script>
</body>
</html>