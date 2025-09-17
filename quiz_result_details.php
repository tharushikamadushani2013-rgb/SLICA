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
// Check if result_id is provided
$result_id = $_GET['result_id'] ?? null;
if (!$result_id) {
    $_SESSION['error'] = "No quiz result specified.";
    header("Location: quiz_results.php");
    exit();
}
try {
    // Get quiz result details
    $stmt = $pdo->prepare("
        SELECT qr.*, q.title as quiz_title, q.description as quiz_description, q.duration as quiz_duration, q.deadline_date
        FROM quiz_results qr
        JOIN quizzes q ON qr.quiz_id = q.id
        WHERE qr.id = ? AND qr.user_id = ?
    ");
    $stmt->execute([$result_id, $_SESSION['user_id']]);
    $quizResult = $stmt->fetch();
    
    if (!$quizResult) {
        $_SESSION['error'] = "Quiz result not found.";
        header("Location: quiz_results.php");
        exit();
    }
    
    // Check if deadline has passed
    $deadlinePassed = !empty($quizResult['deadline_date']) && strtotime($quizResult['deadline_date']) < time();
    
    // Get questions and answers for this quiz result
    $stmt = $pdo->prepare("
        SELECT q.*, qa.user_answer, qa.is_correct
        FROM questions q
        LEFT JOIN quiz_answers qa ON q.id = qa.question_id AND qa.quiz_result_id = ?
        WHERE q.quiz_id = ?
        ORDER BY q.id
    ");
    $stmt->execute([$result_id, $quizResult['quiz_id']]);
    $questions = $stmt->fetchAll();
    
} catch (PDOException $e) {
    $error = "Database error: " . $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quiz Result Details - <?= htmlspecialchars($quizResult['quiz_title']) ?></title>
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
        .results-container {
            background: white;
            border-radius: 15px;
            padding: 30px;
            margin-bottom: 25px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
        }
        .results-header {
            text-align: center;
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 1px solid #eee;
        }
        .quiz-title {
            font-size: 28px;
            color: #333;
            margin-bottom: 10px;
        }
        .quiz-description {
            color: #666;
            font-size: 16px;
            max-width: 800px;
            margin: 0 auto;
        }
        .quiz-meta {
            display: flex;
            justify-content: center;
            gap: 30px;
            margin-top: 15px;
            flex-wrap: wrap;
        }
        .meta-item {
            display: flex;
            align-items: center;
            color: #666;
            font-size: 14px;
        }
        .meta-item i {
            margin-right: 8px;
            color: #4facfe;
        }
        .deadline-info {
            color: #dc3545;
            font-weight: 600;
        }
        .score-summary {
            display: flex;
            justify-content: center;
            gap: 40px;
            margin: 30px 0;
            flex-wrap: wrap;
        }
        .score-card {
            text-align: center;
            min-width: 150px;
        }
        .score-value {
            font-size: 48px;
            font-weight: 700;
            margin-bottom: 10px;
        }
        .score-label {
            color: #666;
            font-size: 16px;
        }
        .score-percentage {
            color: #4facfe;
        }
        .score-total {
            color: #333;
        }
        .score-achieved {
            color: #28a745;
        }
        .performance-indicator {
            text-align: center;
            margin: 30px 0;
        }
        .performance-message {
            font-size: 24px;
            font-weight: 600;
            margin-bottom: 10px;
        }
        .performance-submessage {
            color: #666;
            font-size: 16px;
        }
        .excellent {
            color: #28a745;
        }
        .good {
            color: #17a2b8;
        }
        .average {
            color: #ffc107;
        }
        .poor {
            color: #dc3545;
        }
        .questions-section {
            margin-top: 40px;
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
        .question-result {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 12px;
            margin-bottom: 20px;
            border-left: 4px solid #4facfe;
        }
        .question-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 15px;
            flex-wrap: wrap;
        }
        .question-text {
            font-size: 18px;
            font-weight: 600;
            color: #333;
            flex: 1;
            margin-right: 15px;
        }
        .question-status {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 14px;
            font-weight: 600;
            flex-shrink: 0;
        }
        .status-correct {
            background: #d4edda;
            color: #155724;
        }
        .status-incorrect {
            background: #f8d7da;
            color: #721c24;
        }
        .answers-container {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }
        .answer-box {
            background: white;
            padding: 15px;
            border-radius: 8px;
            border: 1px solid #e9ecef;
        }
        .answer-label {
            font-size: 14px;
            font-weight: 600;
            color: #666;
            margin-bottom: 8px;
            display: flex;
            align-items: center;
        }
        .answer-label i {
            margin-right: 8px;
        }
        .user-answer-label i {
            color: #4facfe;
        }
        .correct-answer-label i {
            color: #28a745;
        }
        .answer-text {
            font-size: 16px;
            color: #333;
            word-break: break-word;
        }
        .empty-answer {
            color: #999;
            font-style: italic;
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
        .action-buttons {
            display: flex;
            justify-content: center;
            gap: 20px;
            margin-top: 30px;
            flex-wrap: wrap;
        }
        .btn {
            padding: 12px 25px;
            border: none;
            border-radius: 10px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        .btn-primary {
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
            color: white;
        }
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(79, 172, 254, 0.3);
        }
        .btn-secondary {
            background: #6c757d;
            color: white;
        }
        .btn-secondary:hover {
            background: #5a6268;
            transform: translateY(-2px);
        }
        .btn i {
            margin-right: 8px;
        }
        .result-timestamp {
            text-align: center;
            color: #666;
            font-size: 14px;
            margin-top: 10px;
        }
        .quiz-closed-notice {
            background: #f8d7da;
            color: #721c24;
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
            text-align: center;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .quiz-closed-notice i {
            margin-right: 10px;
            font-size: 20px;
        }
        
        /* Media Queries */
        @media (max-width: 1200px) {
            .score-summary {
                gap: 20px;
            }
            .score-card {
                min-width: 120px;
            }
            .score-value {
                font-size: 40px;
            }
        }
        
        @media (max-width: 992px) {
            .page-title h1 {
                font-size: 24px;
            }
            .quiz-title {
                font-size: 24px;
            }
            .score-value {
                font-size: 36px;
            }
            .performance-message {
                font-size: 20px;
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
            
            .results-container {
                padding: 20px;
            }
            
            .results-header {
                margin-bottom: 20px;
                padding-bottom: 15px;
            }
            
            .quiz-title {
                font-size: 20px;
            }
            
            .quiz-meta {
                gap: 15px;
            }
            
            .score-summary {
                flex-direction: column;
                gap: 15px;
            }
            
            .score-card {
                min-width: auto;
            }
            
            .score-value {
                font-size: 32px;
            }
            
            .performance-message {
                font-size: 18px;
            }
            
            .answers-container {
                grid-template-columns: 1fr;
            }
            
            .action-buttons {
                flex-direction: column;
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
            
            .results-container {
                padding: 15px;
            }
            
            .results-header {
                margin-bottom: 15px;
                padding-bottom: 10px;
            }
            
            .quiz-title {
                font-size: 18px;
            }
            
            .quiz-meta {
                flex-direction: column;
                align-items: center;
                gap: 8px;
            }
            
            .score-value {
                font-size: 28px;
            }
            
            .question-result {
                padding: 15px;
            }
            
            .question-header {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .question-text {
                font-size: 16px;
                margin-right: 0;
                margin-bottom: 10px;
            }
            
            .question-status {
                align-self: flex-start;
            }
            
            .answer-box {
                padding: 12px;
            }
            
            .answer-text {
                font-size: 14px;
            }
            
            .btn {
                padding: 10px 20px;
                font-size: 14px;
            }
            
            .quiz-closed-notice {
                flex-direction: column;
                text-align: center;
                padding: 12px;
            }
            
            .quiz-closed-notice i {
                margin-right: 0;
                margin-bottom: 8px;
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
                    <h1>Quiz Result</h1>
                </div>
                <button class="menu-toggle" id="menuToggle">
                    <i class="fas fa-bars"></i>
                </button>
            </div>
            
            <!-- Page Header -->
            <div class="page-header">
                <div class="page-title">
                    <h1>Quiz Result Details</h1>
                    <p>View your performance and detailed answers</p>
                </div>
                <a href="quiz_results.php" class="back-btn">
                    <i class="fas fa-arrow-left"></i> Back to Results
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
            
            <!-- Results Container -->
            <div class="results-container">
                <div class="results-header">
                    <h2 class="quiz-title"><?= htmlspecialchars($quizResult['quiz_title']) ?></h2>
                    <p class="quiz-description"><?= htmlspecialchars($quizResult['quiz_description']) ?></p>
                    <div class="quiz-meta">
                        <div class="meta-item">
                            <i class="fas fa-hourglass-half"></i>
                            <span><?= $quizResult['quiz_duration'] ?> Minutes</span>
                        </div>
                        <div class="meta-item">
                            <i class="fas fa-question-circle"></i>
                            <span><?= count($questions) ?> Questions</span>
                        </div>
                        <?php if (!empty($quizResult['deadline_date'])): ?>
                            <div class="meta-item <?= $deadlinePassed ? 'deadline-info' : '' ?>">
                                <i class="fas fa-calendar-alt"></i>
                                <span>Deadline: <?= date('M d, Y h:i A', strtotime($quizResult['deadline_date'])) ?></span>
                                <?php if ($deadlinePassed): ?>
                                    <span> (Passed)</span>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="result-timestamp">
                        <i class="fas fa-calendar-alt"></i>
                        Taken on: <?= date('F d, Y - g:i A', strtotime($quizResult['created_at'])) ?>
                    </div>
                </div>
                
                <!-- Score Summary -->
                <div class="score-summary">
                    <div class="score-card">
                        <div class="score-value score-achieved"><?= $quizResult['score'] ?></div>
                        <div class="score-label">Your Score</div>
                    </div>
                    <div class="score-card">
                        <div class="score-value score-total"><?= $quizResult['total_marks'] ?></div>
                        <div class="score-label">Total Marks</div>
                    </div>
                    <div class="score-card">
                        <div class="score-value score-percentage"><?= $quizResult['percentage'] ?>%</div>
                        <div class="score-label">Percentage</div>
                    </div>
                </div>
                
                <!-- Performance Indicator -->
                <div class="performance-indicator">
                    <?php if ($quizResult['percentage'] >= 80): ?>
                        <div class="performance-message excellent">Excellent Work!</div>
                        <div class="performance-submessage">You've demonstrated outstanding knowledge of the subject.</div>
                    <?php elseif ($quizResult['percentage'] >= 60): ?>
                        <div class="performance-message good">Good Job!</div>
                        <div class="performance-submessage">You have a solid understanding of the material.</div>
                    <?php elseif ($quizResult['percentage'] >= 40): ?>
                        <div class="performance-message average">Average Performance</div>
                        <div class="performance-submessage">There's room for improvement. Keep studying!</div>
                    <?php else: ?>
                        <div class="performance-message poor">Needs Improvement</div>
                        <div class="performance-submessage">Consider reviewing the material and trying again.</div>
                    <?php endif; ?>
                </div>
                
                <!-- Questions Section -->
                <div class="questions-section">
                    <h3 class="section-title">
                        <i class="fas fa-list-alt"></i> Question Details
                    </h3>
                    
                    <?php if (empty($questions)): ?>
                        <div class="question-result">
                            <div class="answer-text" style="text-align: center; color: #666;">
                                <i class="fas fa-info-circle" style="font-size: 24px; margin-bottom: 10px; display: block;"></i>
                                No questions found for this quiz.
                            </div>
                        </div>
                    <?php else: ?>
                        <?php foreach ($questions as $index => $question): ?>
                            <?php 
                            $isCorrect = $question['is_correct'] == 1;
                            $userAnswer = $question['user_answer'];
                            ?>
                            
                            <div class="question-result">
                                <div class="question-header">
                                    <div class="question-text">
                                        <span class="question-number">Q<?= $index + 1 ?>.</span>
                                        <?= htmlspecialchars($question['question_text']) ?>
                                    </div>
                                    <span class="question-status <?= $isCorrect ? 'status-correct' : 'status-incorrect' ?>">
                                        <?= $isCorrect ? 'Correct' : 'Incorrect' ?>
                                    </span>
                                </div>
                                
                                <div class="answers-container">
                                    <div class="answer-box">
                                        <div class="answer-label user-answer-label">
                                            <i class="fas fa-user"></i> Your Answer
                                        </div>
                                        <div class="answer-text">
                                            <?php if ($question['question_type'] === 'short_answer'): ?>
                                                <?= !empty($userAnswer) ? htmlspecialchars($userAnswer) : '<span class="empty-answer">No answer provided</span>' ?>
                                            <?php elseif ($question['question_type'] === 'multiple_choice'): ?>
                                                <?php 
                                                $options = ['A' => $question['option_a'], 'B' => $question['option_b'], 'C' => $question['option_c'], 'D' => $question['option_d']];
                                                echo !empty($userAnswer) ? htmlspecialchars($options[$userAnswer] ?? '') : '<span class="empty-answer">No answer selected</span>';
                                                ?>
                                            <?php elseif ($question['question_type'] === 'multiple_select'): ?>
                                                <?php 
                                                $options = ['A' => $question['option_a'], 'B' => $question['option_b'], 'C' => $question['option_c'], 'D' => $question['option_d']];
                                                $selectedOptions = explode(',', $userAnswer);
                                                $answers = [];
                                                foreach ($selectedOptions as $option) {
                                                    if (!empty($option) && isset($options[$option])) {
                                                        $answers[] = htmlspecialchars($options[$option]);
                                                    }
                                                }
                                                echo !empty($answers) ? implode(', ', $answers) : '<span class="empty-answer">No answers selected</span>';
                                                ?>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    
                                    <?php if (!$isCorrect): ?>
                                        <div class="answer-box">
                                            <div class="answer-label correct-answer-label">
                                                <i class="fas fa-check-circle"></i> Correct Answer
                                            </div>
                                            <div class="answer-text">
                                                <?php if ($question['question_type'] === 'short_answer'): ?>
                                                    <?= htmlspecialchars($question['correct_answer']) ?>
                                                <?php elseif ($question['question_type'] === 'multiple_choice'): ?>
                                                    <?php 
                                                    $options = ['A' => $question['option_a'], 'B' => $question['option_b'], 'C' => $question['option_c'], 'D' => $question['option_d']];
                                                    echo htmlspecialchars($options[$question['correct_answer']] ?? '');
                                                    ?>
                                                <?php elseif ($question['question_type'] === 'multiple_select'): ?>
                                                    <?php 
                                                    $options = ['A' => $question['option_a'], 'B' => $question['option_b'], 'C' => $question['option_c'], 'D' => $question['option_d']];
                                                    $correctOptions = explode(',', $question['correct_answer']);
                                                    $answers = [];
                                                    foreach ($correctOptions as $option) {
                                                        if (!empty($option) && isset($options[$option])) {
                                                            $answers[] = htmlspecialchars($options[$option]);
                                                        }
                                                    }
                                                    echo implode(', ', $answers);
                                                    ?>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                
                <!-- Quiz Closed Notice (if deadline has passed) -->
                <?php if ($deadlinePassed): ?>
                    <div class="quiz-closed-notice">
                        <i class="fas fa-lock"></i>
                        <span>This quiz has passed its deadline and is no longer available for retaking.</span>
                    </div>
                <?php endif; ?>
                
                <!-- Action Buttons -->
                <div class="action-buttons">
                    <?php if (!$deadlinePassed): ?>
                        <a href="take_quiz.php?quiz_id=<?= $quizResult['quiz_id'] ?>" class="btn btn-primary">
                            <i class="fas fa-redo"></i> Retake Quiz
                        </a>
                    <?php endif; ?>
                    <a href="quizzes.php" class="btn btn-secondary">
                        <i class="fas fa-th-list"></i> View All Quizzes
                    </a>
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