<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header("Location: ../auth/login.php");
    exit();
}
require_once '../config/db.php';
// Get quiz ID from URL
$quiz_id = isset($_GET['id']) ? (int)$_GET['id'] : null;
if (!$quiz_id) {
    $_SESSION['error'] = "Quiz ID is required";
    header("Location: manage_quizzes.php");
    exit();
}
// Verify quiz exists
try {
    $stmt = $pdo->prepare("SELECT q.*, c.name as class_name, c.teacher, c.subject as class_subject 
                          FROM quizzes q 
                          JOIN classes c ON q.class_id = c.id 
                          WHERE q.id = ?");
    $stmt->execute([$quiz_id]);
    $quiz = $stmt->fetch();
    
    if (!$quiz) {
        $_SESSION['error'] = "Invalid quiz";
        header("Location: manage_quizzes.php");
        exit();
    }
    
    // Get questions for this quiz
    $stmt = $pdo->prepare("SELECT * FROM questions WHERE quiz_id = ? ORDER BY id");
    $stmt->execute([$quiz_id]);
    $questions = $stmt->fetchAll();
    
} catch (PDOException $e) {
    $_SESSION['error'] = "Database error: " . $e->getMessage();
    header("Location: manage_quizzes.php");
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View Quiz - Admin Panel</title>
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
        
        /* Content Container */
        .content-container {
            background: white;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            max-width: 100%;
            margin: 0 auto;
        }
        
        /* Quiz Info */
        .quiz-info {
            background-color: #f8f9fa;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 30px;
            border-left: 4px solid #667eea;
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
        
        /* Schedule Information */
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
        
        /* Questions Section */
        .questions-section {
            margin-top: 30px;
        }
        
        .section-title {
            font-size: 20px;
            color: #333;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
        }
        
        .section-title i {
            margin-right: 10px;
            color: #667eea;
        }
        
        .question {
            background-color: #f8f9fa;
            border: 1px solid #e9ecef;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
            position: relative;
        }
        
        .question-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
        }
        
        .question-number {
            font-weight: 600;
            color: #2c3e50;
        }
        
        .question-type {
            background: #667eea;
            color: white;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }
        
        .question-marks {
            background: #667eea;
            color: white;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            margin-left: 10px;
        }
        
        .question-text {
            font-weight: 600;
            font-size: 16px;
            margin-bottom: 15px;
            line-height: 1.4;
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
        
        .action-buttons {
            display: flex;
            gap: 10px;
            margin-top: 20px;
        }
        
        .btn {
            padding: 8px 15px;
            border: none;
            border-radius: 6px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
        }
        
        .btn i {
            margin-right: 5px;
        }
        
        .btn-primary {
            background: #667eea;
            color: white;
        }
        
        .btn-secondary {
            background: #ffc107;
            color: black;
        }
        
        .btn-secondary:hover {
            background: #ffc107;
        }
        
        .btn-primary:hover {
            background: #5a67d8;
        }
        
        .btn-danger {
            background: #e74c3c;
            color: white;
        }
        
        .btn-danger:hover {
            background: #c0392b;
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
        
        .total-marks {
            background: #e8f5e9;
            color: #2e7d32;
            padding: 15px;
            border-radius: 10px;
            margin-top: 20px;
            text-align: center;
            font-weight: 600;
            font-size: 18px;
        }
        
        /* Mobile Responsiveness */
        @media (min-width: 769px) {
            .quiz-meta {
                grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            }
            
            .schedule-details {
                grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            }
            
            .class-details {
                flex-direction: row;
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
            
            .action-buttons {
                flex-direction: column;
            }
            
            .question-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 10px;
            }
            
            .question-type, .question-marks {
                margin-left: 0;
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
            
            .quiz-info {
                padding: 15px;
            }
            
            .quiz-info h2 {
                font-size: 18px;
            }
            
            .section-title {
                font-size: 18px;
            }
            
            .question {
                padding: 15px;
            }
            
            .question-text {
                font-size: 14px;
            }
            
            .option {
                font-size: 13px;
            }
            
            .correct-answer-text {
                padding: 8px 12px;
                font-size: 13px;
            }
            
            .btn {
                padding: 6px 12px;
                font-size: 13px;
            }
            
            .total-marks {
                padding: 12px;
                font-size: 16px;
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
        <?php require_once '../admin/admin_sidebar.php'; ?>
        
        <!-- Main Content -->
        <main class="main-content">
            <!-- Mobile Header -->
            <div class="mobile-header">
                <h1>View Quiz</h1>
                <button class="menu-toggle" id="menuToggle">
                    <i class="fas fa-bars"></i>
                </button>
            </div>
            
            <!-- Top Bar -->
            <div class="top-bar">
                <div class="welcome-text">
                    <h1>View Quiz</h1>
                    <p>Quiz details and questions</p>
                </div>
                <a href="manage_quizzes.php" class="btn-add">
                    <i class="fas fa-list"></i> All Quizzes
                </a>
            </div>
            
            <a href="javascript:history.back()" class="btn-back">
                <i class="fas fa-arrow-left"></i> Back
            </a>
            
            <div class="content-container">
                <div class="quiz-info">
                    <h2><?= htmlspecialchars($quiz['title']) ?></h2>
                    
                    <div class="quiz-meta">
                        <div class="meta-item">
                            <i class="fas fa-calendar"></i>
                            <span>Created: <?= date('F j, Y', strtotime($quiz['created_at'])) ?></span>
                        </div>
                        <div class="meta-item">
                            <i class="fas fa-question"></i>
                            <span>Questions: <?= count($questions) ?></span>
                        </div>
                        <div class="meta-item">
                            <i class="fas fa-star"></i>
                            <span>Total Marks: <?= $quiz['total_marks'] ?></span>
                        </div>
                        <div class="meta-item">
                            <i class="fas fa-clock"></i>
                            <span>Duration: <?= $quiz['duration'] ?> minutes</span>
                        </div>
                    </div>
                    
                    <div class="class-info">
                        <i class="fas fa-chalkboard-teacher"></i>
                        <strong>Class:</strong> <?= htmlspecialchars($quiz['class_name']) ?>
                    </div>
                    <div class="class-details">
                        <span><i class="fas fa-user-tie"></i> Teacher: <?= htmlspecialchars($quiz['teacher']) ?></span>
                        <span><i class="fas fa-book"></i> Subject: <?= htmlspecialchars($quiz['class_subject']) ?></span>
                    </div>
                    
                    <!-- Schedule Information -->
                    <div class="schedule-info">
                        <h3><i class="fas fa-calendar-alt"></i> Quiz Schedule</h3>
                        <div class="schedule-details">
                            <div class="meta-item">
                                <i class="fas fa-play"></i>
                                <span>Start: <?= date('M j, Y \a\t g:i A', strtotime($quiz['start_date'])) ?></span>
                            </div>
                            <div class="meta-item">
                                <i class="fas fa-stop"></i>
                                <span>Deadline: <?= date('M j, Y \a\t g:i A', strtotime($quiz['deadline_date'])) ?></span>
                            </div>
                        </div>
                    </div>
                    
                    <?php if (!empty($quiz['description'])): ?>
                        <p style="margin-top: 15px;"><?= nl2br(htmlspecialchars($quiz['description'])) ?></p>
                    <?php endif; ?>
                </div>
                
                <div class="questions-section">
                    <h3 class="section-title">
                        <i class="fas fa-question-circle"></i>
                        Quiz Questions
                    </h3>
                    
                    <?php if (empty($questions)): ?>
                        <div class="empty-state">
                            <i class="fas fa-question-circle"></i>
                            <h3>No Questions Found</h3>
                            <p>This quiz doesn't have any questions yet.</p>
                            <a href="create_quiz.php?edit=<?= $quiz_id ?>" class="btn btn-primary">
                                <i class="fas fa-plus"></i> Add Questions
                            </a>
                        </div>
                    <?php else: ?>
                        <?php foreach ($questions as $index => $question): ?>
                            <div class="question">
                                <div class="question-header">
                                    <div class="question-number">Question <?= $index + 1 ?></div>
                                    <div>
                                        <span class="question-type"><?= ucwords(str_replace('_', ' ', $question['question_type'])) ?></span>
                                        <span class="question-marks"><?= $question['marks'] ?> marks</span>
                                    </div>
                                </div>
                                
                                <div class="question-text"><?= htmlspecialchars($question['question_text']) ?></div>
                                
                                <!-- Display options for multiple choice and multiple select -->
                                <?php if ($question['question_type'] == 'multiple_choice' || $question['question_type'] == 'multiple_select'): ?>
                                    <div class="options">
                                        <?php if ($question['option_a']): ?>
                                            <div class="option <?php echo (strpos($question['correct_answer'], 'A') !== false) ? 'correct' : '' ?>">
                                                A. <?= htmlspecialchars($question['option_a']) ?>
                                            </div>
                                        <?php endif; ?>
                                        
                                        <?php if ($question['option_b']): ?>
                                            <div class="option <?php echo (strpos($question['correct_answer'], 'B') !== false) ? 'correct' : '' ?>">
                                                B. <?= htmlspecialchars($question['option_b']) ?>
                                            </div>
                                        <?php endif; ?>
                                        
                                        <?php if ($question['option_c']): ?>
                                            <div class="option <?php echo (strpos($question['correct_answer'], 'C') !== false) ? 'correct' : '' ?>">
                                                C. <?= htmlspecialchars($question['option_c']) ?>
                                            </div>
                                        <?php endif; ?>
                                        
                                        <?php if ($question['option_d']): ?>
                                            <div class="option <?php echo (strpos($question['correct_answer'], 'D') !== false) ? 'correct' : '' ?>">
                                                D. <?= htmlspecialchars($question['option_d']) ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                                
                                <!-- Display correct answer for text-based questions -->
                                <?php if ($question['question_type'] == 'short_answer' || $question['question_type'] == 'long_answer'): ?>
                                    <div class="correct-answer-text">
                                        <strong>Correct Answer:</strong> <?= nl2br(htmlspecialchars($question['correct_answer'])) ?>
                                    </div>
                                <?php endif; ?>
                                
                                <div class="action-buttons">
                                    <a href="edit_question.php?id=<?= $question['id'] ?>" class="btn btn-secondary">
                                        <i class="fas fa-edit"></i> Edit
                                    </a>
                                    <a href="quiz_questions.php?id=<?= $quiz_id ?>&delete_question=<?= $question['id'] ?>" class="btn btn-danger" onclick="return confirm('Are you sure you want to delete this question?')">
                                        <i class="fas fa-trash"></i> Delete
                                    </a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                        
                        <div class="total-marks">
                            <i class="fas fa-trophy"></i> Total Marks: <?= $quiz['total_marks'] ?>
                        </div>
                    <?php endif; ?>
                </div>
                
                <div class="action-buttons" style="margin-top: 30px;">
                    <a href="edit_quiz.php?id=<?= $quiz_id ?>" class="btn btn-secondary">
                        <i class="fas fa-edit"></i> Edit Quiz
                    </a>
                    <a href="create_quiz.php?edit=<?= $quiz_id ?>" class="btn btn-primary">
                        <i class="fas fa-plus"></i> Add Questions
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