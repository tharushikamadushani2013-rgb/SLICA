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
// Set active page for sidebar
$active_page = 'quiz_results';
// Get quiz results for this student
try {
    $stmt = $pdo->prepare("
        SELECT qr.*, q.title as quiz_title, q.duration as quiz_duration
        FROM quiz_results qr
        JOIN quizzes q ON qr.quiz_id = q.id
        WHERE qr.user_id = ?
        ORDER BY qr.created_at DESC
    ");
    $stmt->execute([$_SESSION['user_id']]);
    $quizResults = $stmt->fetchAll();
} catch (PDOException $e) {
    $error = "Database error: " . $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quiz Results - Student Portal</title>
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
        .section-title {
            font-size: 22px;
            font-weight: 600;
            color: #333;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
        }
        .section-title i {
            margin-right: 10px;
            color: #4facfe;
        }
        .quiz-result-item {
            padding: 20px;
            border-radius: 12px;
            margin-bottom: 15px;
            background: #f8f9fa;
            border-left: 4px solid #4facfe;
            transition: transform 0.3s ease;
        }
        .quiz-result-item:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        .quiz-result-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 10px;
            flex-wrap: wrap;
        }
        .quiz-title {
            font-size: 18px;
            font-weight: 600;
            color: #333;
            flex: 1;
            margin-right: 15px;
        }
        .quiz-score {
            font-size: 24px;
            font-weight: 700;
            color: #4facfe;
            flex-shrink: 0;
        }
        .quiz-meta {
            display: flex;
            gap: 20px;
            color: #666;
            font-size: 14px;
            flex-wrap: wrap;
            margin-top: 10px;
        }
        .quiz-meta-item {
            display: flex;
            align-items: center;
        }
        .quiz-meta-item i {
            margin-right: 5px;
            color: #4facfe;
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
        .btn-view-details {
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
            color: white;
            border: none;
            border-radius: 20px;
            padding: 8px 16px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            margin-top: 10px;
        }
        .btn-view-details:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(79, 172, 254, 0.4);
        }
        .btn-view-details i {
            margin-left: 5px;
        }
        .performance-badge {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            margin-left: 10px;
            flex-shrink: 0;
        }
        .badge-excellent {
            background: #d4edda;
            color: #155724;
        }
        .badge-good {
            background: #d1ecf1;
            color: #0c5460;
        }
        .badge-average {
            background: #fff3cd;
            color: #856404;
        }
        .badge-poor {
            background: #f8d7da;
            color: #721c24;
        }
        
        /* Media Queries */
        @media (max-width: 1200px) {
            .quiz-title {
                font-size: 16px;
            }
            .quiz-score {
                font-size: 20px;
            }
        }
        
        @media (max-width: 992px) {
            .page-title h1 {
                font-size: 24px;
            }
            .section-title {
                font-size: 20px;
            }
            .quiz-result-header {
                align-items: flex-start;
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
            
            .quiz-result-item {
                padding: 15px;
            }
            
            .quiz-result-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 10px;
            }
            
            .quiz-title {
                margin-right: 0;
                margin-bottom: 5px;
            }
            
            .quiz-meta {
                gap: 15px;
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
            
            .section-title {
                font-size: 18px;
            }
            
            .quiz-result-item {
                padding: 12px;
            }
            
            .quiz-title {
                font-size: 16px;
            }
            
            .quiz-score {
                font-size: 18px;
            }
            
            .quiz-meta {
                flex-direction: column;
                gap: 8px;
            }
            
            .performance-badge {
                margin-left: 0;
                margin-top: 5px;
            }
            
            .btn-view-details {
                width: 100%;
                justify-content: center;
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
                    <h1>Quiz Results</h1>
                </div>
                <button class="menu-toggle" id="menuToggle">
                    <i class="fas fa-bars"></i>
                </button>
            </div>
            
            <!-- Page Header -->
            <div class="page-header">
                <div class="page-title">
                    <h1>Quiz Results</h1>
                    <p>View your quiz performance history</p>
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
            
            <?php if (isset($error)): ?>
                <div class="error-message">
                    <i class="fas fa-exclamation-circle"></i>
                    <span><?= $error ?></span>
                </div>
            <?php endif; ?>
            
            <!-- Quiz Results Section -->
            <div class="content-section">
                <h2 class="section-title">
                    <i class="fas fa-chart-bar"></i> Your Quiz Results
                </h2>
                
                <?php if (empty($quizResults)): ?>
                    <div class="empty-state">
                        <i class="fas fa-chart-bar"></i>
                        <p>No quiz results found. Take a quiz to see your results here.</p>
                        <a href="quizzes.php" class="btn-view-details">
                            <i class="fas fa-arrow-right"></i> View Available Quizzes
                        </a>
                    </div>
                <?php else: ?>
                    <?php foreach ($quizResults as $result): 
                        // Determine performance badge
                        $badgeClass = '';
                        $badgeText = '';
                        if ($result['percentage'] >= 80) {
                            $badgeClass = 'badge-excellent';
                            $badgeText = 'Excellent';
                        } elseif ($result['percentage'] >= 60) {
                            $badgeClass = 'badge-good';
                            $badgeText = 'Good';
                        } elseif ($result['percentage'] >= 40) {
                            $badgeClass = 'badge-average';
                            $badgeText = 'Average';
                        } else {
                            $badgeClass = 'badge-poor';
                            $badgeText = 'Needs Improvement';
                        }
                    ?>
                        <div class="quiz-result-item">
                            <div class="quiz-result-header">
                                <div class="quiz-title">
                                    <?= htmlspecialchars($result['quiz_title']) ?>
                                    <span class="performance-badge <?= $badgeClass ?>"><?= $badgeText ?></span>
                                </div>
                                <div class="quiz-score"><?= $result['percentage'] ?>%</div>
                            </div>
                            <div class="quiz-meta">
                                <div class="quiz-meta-item">
                                    <i class="fas fa-star"></i>
                                    <span>Score: <?= $result['score'] ?>/<?= $result['total_marks'] ?></span>
                                </div>
                                <div class="quiz-meta-item">
                                    <i class="fas fa-hourglass-half"></i>
                                    <span>Duration: <?= $result['quiz_duration'] ?> minutes</span>
                                </div>
                                <div class="quiz-meta-item">
                                    <i class="fas fa-calendar-alt"></i>
                                    <span>Taken: <?= date('M d, Y - g:i A', strtotime($result['created_at'])) ?></span>
                                </div>
                            </div>
                            <a href="quiz_result_details.php?result_id=<?= $result['id'] ?>" class="btn-view-details">
                                <i class="fas fa-eye"></i> View Details
                            </a>
                        </div>
                    <?php endforeach; ?>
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