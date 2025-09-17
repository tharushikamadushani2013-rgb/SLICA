<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'student') {
    header("Location: ../auth/login.php");
    exit();
}
require_once '../config/db.php';
// Set the timezone to your local timezone (UTC+3)
date_default_timezone_set('Asia/Dubai'); // Or use your specific timezone like 'Europe/Moscow', 'Africa/Addis_Ababa', etc.
// Get student info
$stmt = $pdo->prepare("SELECT * FROM students WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$student = $stmt->fetch();
if (!$student) {
    $_SESSION['error'] = "Student profile not found";
    header("Location: dashboard.php");
    exit();
}
// Get all classes the student is enrolled in
$stmt = $pdo->prepare("
    SELECT e.id as enrollment_id, e.class_id, c.name as class_name, c.subject 
    FROM enrollments e 
    JOIN classes c ON e.class_id = c.id 
    WHERE e.student_id = ?
");
$stmt->execute([$student['id']]);
$enrollments = $stmt->fetchAll();
// Get class_id from URL if available
$class_id = isset($_GET['class_id']) ? (int)$_GET['class_id'] : 0;
// Validate parameters if provided
if ($class_id > 0) {
    // Verify student is enrolled in this class
    $valid_enrollment = false;
    foreach ($enrollments as $enrollment) {
        if ($enrollment['class_id'] == $class_id) {
            $valid_enrollment = true;
            break;
        }
    }
    
    if (!$valid_enrollment) {
        $_SESSION['error'] = "You are not enrolled in this class.";
        header("Location: view_quizzes.php");
        exit();
    }
    
    // Get quizzes for this specific class
    $stmt = $pdo->prepare("
        SELECT q.id, q.title, q.description, q.class_id, q.start_date, q.deadline_date, 
               q.duration, q.total_marks, q.created_at, c.name as class_name
        FROM quizzes q
        JOIN classes c ON q.class_id = c.id
        WHERE q.class_id = ?
        ORDER BY q.created_at DESC
    ");
    $stmt->execute([$class_id]);
    $quizzes = $stmt->fetchAll();
    
    // Get class details
    $stmt = $pdo->prepare("SELECT * FROM classes WHERE id = ?");
    $stmt->execute([$class_id]);
    $class = $stmt->fetch();
} else {
    // Get all quizzes for all classes the student is enrolled in
    $class_ids = array_column($enrollments, 'class_id');
    
    if (empty($class_ids)) {
        $quizzes = [];
    } else {
        $placeholders = implode(',', array_fill(0, count($class_ids), '?'));
        $stmt = $pdo->prepare("
            SELECT q.id, q.title, q.description, q.class_id, q.start_date, q.deadline_date, 
                   q.duration, q.total_marks, q.created_at, c.name as class_name
            FROM quizzes q
            JOIN classes c ON q.class_id = c.id
            WHERE q.class_id IN ($placeholders)
            ORDER BY c.name, q.created_at DESC
        ");
        $stmt->execute($class_ids);
        $quizzes = $stmt->fetchAll();
    }
    $class = null;
}
// Get current timestamp using PHP with the correct timezone
$current_timestamp = time();
$current_time = date('Y-m-d H:i:s', $current_timestamp);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Quizzes - Student Portal</title>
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
        .content-section {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            margin-bottom: 25px;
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
        .quizzes-grid {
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
            height: 100%;
            display: flex;
            flex-direction: column;
        }
        .quiz-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        .quiz-title {
            font-size: 18px;
            font-weight: 600;
            color: #333;
            margin-bottom: 10px;
            display: flex;
            align-items: center;
            flex-wrap: wrap;
        }
        .quiz-meta {
            display: flex;
            flex-direction: column;
            gap: 8px;
            margin-bottom: 15px;
            flex-grow: 1;
        }
        .meta-item {
            display: flex;
            align-items: center;
            font-size: 14px;
            color: #666;
        }
        .meta-item i {
            margin-right: 8px;
            color: #4facfe;
            flex-shrink: 0;
        }
        .btn {
            width: 100%;
            padding: 10px;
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
        .btn-disabled {
            background: #f8f9fa;
            color: #999;
            border: 1px solid #ddd;
            cursor: not-allowed;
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
        .status-badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            margin-left: 10px;
            flex-shrink: 0;
        }
        .status-available {
            background: #d4edda;
            color: #155724;
        }
        .status-upcoming {
            background: #fff3cd;
            color: #856404;
        }
        .status-expired {
            background: #f8d7da;
            color: #721c24;
        }
        .class-selector {
            margin-bottom: 20px;
        }
        .class-selector select {
            padding: 8px 12px;
            border: 1px solid #ddd;
            border-radius: 6px;
            background: white;
            font-size: 14px;
            width: 100%;
            max-width: 300px;
        }
        .class-info {
            background: #f0f8ff;
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
        }
        .class-icon {
            width: 50px;
            height: 50px;
            border-radius: 10px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 15px;
            font-size: 24px;
        }
        .class-details h3 {
            color: #333;
            margin-bottom: 5px;
        }
        .class-details p {
            color: #666;
            font-size: 14px;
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
        
        /* Media Queries */
        @media (max-width: 1200px) {
            .quizzes-grid {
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
            .quizzes-grid {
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
                padding: 20px;
            }
            
            .content-section {
                padding: 20px;
            }
            
            .quizzes-grid {
                grid-template-columns: 1fr;
            }
            
            .quiz-card {
                padding: 15px;
            }
            
            .quiz-title {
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
                padding: 12px;
            }
            
            .quiz-title {
                font-size: 16px;
                flex-direction: column;
                align-items: flex-start;
            }
            
            .status-badge {
                margin-left: 0;
                margin-top: 5px;
            }
            
            .meta-item {
                font-size: 13px;
            }
            
            .btn {
                padding: 8px;
                font-size: 13px;
            }
            
            .class-info {
                flex-direction: column;
                text-align: center;
            }
            
            .class-icon {
                margin-right: 0;
                margin-bottom: 10px;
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
                    <h1>My Quizzes</h1>
                </div>
                <button class="menu-toggle" id="menuToggle">
                    <i class="fas fa-bars"></i>
                </button>
            </div>
            
            <!-- Page Header -->
            <div class="page-header">
                <div class="page-title">
                    <h1>My Quizzes</h1>
                    <p>View and take quizzes for your classes</p>
                </div>
            </div>
            
            <!-- Quizzes Section -->
            <div class="content-section">
                <div class="section-header">
                    <div class="section-icon">
                        <i class="fas fa-question-circle"></i>
                    </div>
                    <h2 class="section-title">
                        <?php if ($class): ?>
                            Quizzes for <?= htmlspecialchars($class['name']) ?>
                        <?php else: ?>
                            All My Quizzes
                        <?php endif; ?>
                    </h2>
                </div>
                
                <?php if (isset($_SESSION['error'])): ?>
                    <div class="error-message">
                        <i class="fas fa-exclamation-circle"></i>
                        <span><?= $_SESSION['error'] ?></span>
                    </div>
                    <?php unset($_SESSION['error']); ?>
                <?php endif; ?>
                
                <?php if ($class): ?>
                    <div class="class-info">
                        <div class="class-icon">
                            <i class="fas fa-chalkboard"></i>
                        </div>
                        <div class="class-details">
                            <h3><?= htmlspecialchars($class['name']) ?></h3>
                            <p><?= htmlspecialchars($class['subject'] ?? 'No subject specified') ?></p>
                        </div>
                    </div>
                <?php endif; ?>
                
                <?php if (!$class && !empty($enrollments)): ?>
                    <div class="class-selector">
                        <select id="class_filter" onchange="window.location.href='view_quizzes.php?class_id='+this.value">
                            <option value="0">All Classes</option>
                            <?php foreach ($enrollments as $enrollment): ?>
                                <option value="<?= $enrollment['class_id'] ?>" 
                                        <?= $class_id == $enrollment['class_id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($enrollment['class_name']) ?> (<?= htmlspecialchars($enrollment['subject']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>
                
                <?php if (empty($quizzes)): ?>
                    <div class="empty-state">
                        <i class="fas fa-question-circle"></i>
                        <p>
                            <?php if ($class): ?>
                                There are no quizzes for this class at the moment.
                            <?php else: ?>
                                You don't have any quizzes available for your classes.
                            <?php endif; ?>
                        </p>
                    </div>
                <?php else: ?>
                    <div class="quizzes-grid">
                        <?php foreach ($quizzes as $quiz): ?>
                            <?php
                            // Check quiz status based on timestamps
                            $is_available = false;
                            $is_upcoming = false;
                            $is_expired = false;
                            
                            // Convert dates to timestamps for accurate comparison
                            $start_timestamp = !empty($quiz['start_date']) ? strtotime($quiz['start_date']) : null;
                            $deadline_timestamp = !empty($quiz['deadline_date']) ? strtotime($quiz['deadline_date']) : null;
                            
                            // Check if quiz has a start date set
                            if ($start_timestamp !== null) {
                                // Compare current timestamp with start timestamp
                                if (date('Y-m-d', $current_timestamp) < date('Y-m-d', $start_timestamp)) {
                                    // Quiz hasn't started yet
                                    $is_upcoming = true;
                                } else {
                                    // Quiz has started, check deadline
                                    if ($deadline_timestamp !== null) {
                                        if ($current_timestamp <= $deadline_timestamp) {
                                            $is_available = true;
                                        } else {
                                            $is_expired = true;
                                        }
                                    } else {
                                        // No deadline set, quiz is available
                                        $is_available = true;
                                    }
                                }
                            } else {
                                // No start date set, check deadline only
                                if ($deadline_timestamp !== null) {
                                    if ($current_timestamp <= $deadline_timestamp) {
                                        $is_available = true;
                                    } else {
                                        $is_expired = true;
                                    }
                                } else {
                                    // No start or deadline set, quiz is available
                                    $is_available = true;
                                }
                            }
                            
                            // Get enrollment_id for this class
                            $current_enrollment_id = 0;
                            foreach ($enrollments as $enrollment) {
                                if ($enrollment['class_id'] == $quiz['class_id']) {
                                    $current_enrollment_id = $enrollment['enrollment_id'];
                                    break;
                                }
                            }
                            ?>
                            <div class="quiz-card">
                                <div class="quiz-title">
                                    <?= htmlspecialchars($quiz['title']) ?>
                                    <span class="status-badge status-<?= $is_available ? 'available' : ($is_upcoming ? 'upcoming' : 'expired') ?>">
                                        <?= $is_available ? 'Available' : ($is_upcoming ? 'Upcoming' : 'Expired') ?>
                                    </span>
                                </div>
                                <div class="quiz-meta">
                                    <?php if (!$class): ?>
                                        <div class="meta-item">
                                            <i class="fas fa-chalkboard"></i>
                                            <span><?= htmlspecialchars($quiz['class_name']) ?></span>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <div class="meta-item">
                                        <i class="fas fa-align-left"></i>
                                        <span><?= htmlspecialchars($quiz['description']) ?: 'No description' ?></span>
                                    </div>
                                    
                                    <?php if (!empty($quiz['start_date'])): ?>
                                        <div class="meta-item">
                                            <i class="fas fa-calendar-plus"></i>
                                            <span>Start: <?= date('M j, Y H:i', strtotime($quiz['start_date'])) ?></span>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <?php if (!empty($quiz['deadline_date'])): ?>
                                        <div class="meta-item">
                                            <i class="fas fa-calendar-times"></i>
                                            <span>Deadline: <?= date('M j, Y H:i', strtotime($quiz['deadline_date'])) ?></span>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <div class="meta-item">
                                        <i class="fas fa-hourglass-half"></i>
                                        <span>
                                            <?php if (!empty($quiz['duration'])): ?>
                                                Duration: <?= $quiz['duration'] ?> min
                                            <?php else: ?>
                                                Duration: Unlimited
                                            <?php endif; ?>
                                        </span>
                                    </div>
                                    
                                    <div class="meta-item">
                                        <i class="fas fa-star"></i>
                                        <span>Total Marks: <?= $quiz['total_marks'] ?></span>
                                    </div>
                                </div>
                                <?php if ($is_available): ?>
                                    <a href="take_quiz.php?quiz_id=<?= $quiz['id'] ?>&enrollment_id=<?= $current_enrollment_id ?>" class="btn btn-primary">
                                        <i class="fas fa-play"></i> Take Quiz
                                    </a>
                                <?php else: ?>
                                    <button class="btn btn-disabled" disabled>
                                        <?php if ($is_upcoming): ?>
                                            <i class="fas fa-clock"></i> Upcoming
                                        <?php else: ?>
                                            <i class="fas fa-lock"></i> Expired
                                        <?php endif; ?>
                                    </button>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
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