<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header("Location: ../auth/login.php");
    exit();
}
require_once '../config/db.php';
$quizId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($quizId <= 0) {
    header("Location: create_quiz.php");
    exit();
}
// Database connection
try {
    // Get quiz details with class information
    $stmt = $pdo->prepare("
        SELECT q.*, c.NAME as class_name, c.teacher, c.SUBJECT as class_subject 
        FROM quizzes q 
        LEFT JOIN classes c ON q.class_id = c.id 
        WHERE q.id = ?
    ");
    $stmt->execute([$quizId]);
    $quiz = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$quiz) {
        header("Location: create_quiz.php");
        exit;
    }
    
    // Get questions
    $stmt = $pdo->prepare("SELECT * FROM questions WHERE quiz_id = ?");
    $stmt->execute([$quizId]);
    $questions = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
} catch (PDOException $e) {
    die("Database error: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quiz Created Successfully - Admin Panel</title>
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
        
        .btn-add {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 10px 20px;
            border: none;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
        }
        
        .btn-add:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.3);
        }
        
        .btn-add i {
            margin-right: 8px;
        }
        
        /* Success Container */
        .success-container {
            background: white;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            max-width: 100%;
            margin: 0 auto;
        }
        
        .success-header {
            text-align: center;
            margin-bottom: 30px;
        }
        
        .success-header i {
            font-size: 64px;
            color: #2ecc71;
            margin-bottom: 15px;
        }
        
        .success-header h2 {
            font-size: 24px;
            color: #333;
            margin-bottom: 5px;
        }
        
        .success-header p {
            color: #666;
            font-size: 16px;
        }
        
        .quiz-info {
            background-color: #f8f9fa;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 30px;
        }
        
        .quiz-info h2 {
            margin-top: 0;
            color: #2c3e50;
            font-size: 20px;
            margin-bottom: 15px;
        }
        
        .quiz-meta {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .meta-item {
            display: flex;
            align-items: center;
            color: #7f8c8d;
            font-size: 14px;
        }
        
        .meta-item i {
            margin-right: 8px;
            color: #667eea;
        }
        
        .class-details {
            display: flex;
            justify-content: space-between;
            margin-top: 15px;
            padding-top: 15px;
            border-top: 1px solid #e9ecef;
        }
        
        .class-info {
            background-color: #e8f4fc;
            padding: 10px 15px;
            border-radius: 6px;
            margin-bottom: 10px;
            display: flex;
            align-items: center;
        }
        
        .class-info i {
            margin-right: 10px;
            color: #3498db;
        }
        
        .schedule-info {
            background-color: #f0f8ff;
            padding: 15px;
            border-radius: 10px;
            margin-top: 15px;
        }
        
        .schedule-info h3 {
            color: #2c3e50;
            margin-bottom: 10px;
            font-size: 16px;
        }
        
        .schedule-details {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
        }
        
        .question {
            background-color: #f8f9fa;
            border-left: 4px solid #3498db;
            padding: 15px;
            margin-bottom: 15px;
            border-radius: 0 10px 10px 0;
        }
        
        .question-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 10px;
        }
        
        .question-text {
            font-weight: 600;
            font-size: 16px;
        }
        
        .question-type {
            background: #667eea;
            color: white;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            margin-left: 10px;
        }
        
        .question-marks {
            background: #667eea;
            color: white;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }
        
        .options {
            margin-left: 20px;
        }
        
        .option {
            margin-bottom: 8px;
            font-size: 14px;
        }
        
        .correct {
            color: #27ae60;
            font-weight: 600;
        }
        
        .correct-answer-text {
            background: #e8f5e9;
            padding: 10px 15px;
            border-radius: 6px;
            margin-top: 10px;
            font-size: 14px;
        }
        
        .correct-answer-text strong {
            color: #2e7d32;
        }
        
        .btn {
            display: inline-block;
            padding: 12px 20px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            text-decoration: none;
            border-radius: 10px;
            margin-top: 20px;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        
        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.3);
        }
        
        .btn i {
            margin-right: 8px;
        }
        
        .button-group {
            display: flex;
            justify-content: center;
            gap: 15px;
            margin-top: 30px;
        }
        
        .btn-secondary {
            background: #95a5a6;
        }
        
        .btn-secondary:hover {
            background: #7f8c8d;
        }
        
        .total-marks {
            background: #e8f5e9;
            color: #2e7d32;
            padding: 10px 15px;
            border-radius: 10px;
            margin-top: 15px;
            text-align: center;
            font-weight: 600;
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
            
            .quiz-meta {
                grid-template-columns: 1fr;
            }
            
            .class-details {
                flex-direction: column;
                gap: 10px;
            }
            
            .schedule-details {
                grid-template-columns: 1fr;
            }
            
            .button-group {
                flex-direction: column;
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
            
            .btn-add {
                padding: 8px 15px;
                font-size: 13px;
            }
            
            .success-container {
                padding: 15px;
            }
            
            .success-header i {
                font-size: 48px;
            }
            
            .success-header h2 {
                font-size: 20px;
            }
            
            .success-header p {
                font-size: 14px;
            }
            
            .quiz-info {
                padding: 15px;
            }
            
            .quiz-info h2 {
                font-size: 18px;
            }
            
            .schedule-info h3 {
                font-size: 14px;
            }
            
            .question {
                padding: 12px;
            }
            
            .question-text {
                font-size: 14px;
            }
            
            .question-type {
                font-size: 10px;
                padding: 3px 8px;
            }
            
            .question-marks {
                font-size: 10px;
                padding: 3px 8px;
            }
            
            .option {
                font-size: 13px;
            }
            
            .correct-answer-text {
                padding: 8px 12px;
                font-size: 13px;
            }
            
            .btn {
                padding: 10px 15px;
                font-size: 13px;
            }
            
            .total-marks {
                padding: 8px 12px;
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
                <h1>Quiz Created Successfully</h1>
                <button class="menu-toggle" id="menuToggle">
                    <i class="fas fa-bars"></i>
                </button>
            </div>
            
            <!-- Top Bar -->
            <div class="top-bar">
                <div class="welcome-text">
                    <h1>Quiz Created Successfully</h1>
                    <p>Your quiz has been created and is ready to use</p>
                </div>
                <a href="manage_quizzes.php" class="btn-add">
                    <i class="fas fa-list"></i> Manage Quizzes
                </a>
            </div>
            
            <div class="success-container">
                <div class="success-header">
                    <i class="fas fa-check-circle"></i>
                    <h2>Quiz Created Successfully!</h2>
                    <p>Your quiz has been saved and is ready to be assigned to students</p>
                </div>
                
                <div class="quiz-info">
                    <h2><?php echo htmlspecialchars($quiz['title']); ?></h2>
                    
                    <div class="quiz-meta">
                        <div class="meta-item">
                            <i class="fas fa-calendar"></i>
                            <span>Created: <?php echo date('F j, Y', strtotime($quiz['created_at'])); ?></span>
                        </div>
                        <div class="meta-item">
                            <i class="fas fa-question"></i>
                            <span>Questions: <?php echo count($questions); ?></span>
                        </div>
                        <div class="meta-item">
                            <i class="fas fa-star"></i>
                            <span>Total Marks: <?php echo $quiz['total_marks']; ?></span>
                        </div>
                        <div class="meta-item">
                            <i class="fas fa-clock"></i>
                            <span>Duration: <?php echo $quiz['duration']; ?> minutes</span>
                        </div>
                    </div>
                    
                    <?php if ($quiz['class_id']): ?>
                        <div class="class-info">
                            <i class="fas fa-chalkboard-teacher"></i>
                            <strong>Class:</strong> <?php echo htmlspecialchars($quiz['class_name']); ?>
                        </div>
                        <div class="class-details">
                            <span><i class="fas fa-user-tie"></i> Teacher: <?php echo htmlspecialchars($quiz['teacher']); ?></span>
                            <span><i class="fas fa-book"></i> Subject: <?php echo htmlspecialchars($quiz['class_subject']); ?></span>
                        </div>
                    <?php endif; ?>
                    
                    <?php if ($quiz['description']): ?>
                        <p style="margin-top: 15px;"><?php echo nl2br(htmlspecialchars($quiz['description'])); ?></p>
                    <?php endif; ?>
                    
                    <!-- Schedule Information -->
                    <div class="schedule-info">
                        <h3><i class="fas fa-calendar-alt"></i> Quiz Schedule</h3>
                        <div class="schedule-details">
                            <div class="meta-item">
                                <i class="fas fa-play"></i>
                                <span>Start: <?php echo date('M j, Y \a\t g:i A', strtotime($quiz['start_date'])); ?></span>
                            </div>
                            <div class="meta-item">
                                <i class="fas fa-stop"></i>
                                <span>Deadline: <?php echo date('M j, Y \a\t g:i A', strtotime($quiz['deadline_date'])); ?></span>
                            </div>
                        </div>
                    </div>
                </div>
                
                <h3>Quiz Questions</h3>
                
                <?php foreach ($questions as $index => $question): ?>
                    <div class="question">
                        <div class="question-header">
                            <div class="question-text">
                                <?php echo ($index + 1) . '. ' . htmlspecialchars($question['question_text']); ?>
                                <span class="question-type"><?php echo ucwords(str_replace('_', ' ', $question['question_type'])); ?></span>
                            </div>
                            <div class="question-marks"><?php echo $question['marks']; ?> marks</div>
                        </div>
                        
                        <?php if ($question['question_type'] === 'multiple_choice' || $question['question_type'] === 'multiple_select'): ?>
                            <div class="options">
                                <?php if ($question['option_a']): ?>
                                    <div class="option <?php echo (strpos($question['correct_answer'], 'A') !== false) ? 'correct' : ''; ?>">
                                        A. <?php echo htmlspecialchars($question['option_a']); ?>
                                    </div>
                                <?php endif; ?>
                                
                                <?php if ($question['option_b']): ?>
                                    <div class="option <?php echo (strpos($question['correct_answer'], 'B') !== false) ? 'correct' : ''; ?>">
                                        B. <?php echo htmlspecialchars($question['option_b']); ?>
                                    </div>
                                <?php endif; ?>
                                
                                <?php if ($question['option_c']): ?>
                                    <div class="option <?php echo (strpos($question['correct_answer'], 'C') !== false) ? 'correct' : ''; ?>">
                                        C. <?php echo htmlspecialchars($question['option_c']); ?>
                                    </div>
                                <?php endif; ?>
                                
                                <?php if ($question['option_d']): ?>
                                    <div class="option <?php echo (strpos($question['correct_answer'], 'D') !== false) ? 'correct' : ''; ?>">
                                        D. <?php echo htmlspecialchars($question['option_d']); ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php else: ?>
                            <div class="correct-answer-text">
                                <strong>Correct Answer:</strong> <?php echo nl2br(htmlspecialchars($question['correct_answer'])); ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
                
                <div class="total-marks">
                    <i class="fas fa-trophy"></i> Total Marks: <?php echo $quiz['total_marks']; ?>
                </div>
                
                <div class="button-group">
                    <a href="create_quiz.php" class="btn">
                        <i class="fas fa-plus"></i> Create Another Quiz
                    </a>
                    <a href="manage_quizzes.php" class="btn btn-secondary">
                        <i class="fas fa-list"></i> Manage Quizzes
                    </a>
                </div>
            </div>
        </main>
    </div>
    
    <script>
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