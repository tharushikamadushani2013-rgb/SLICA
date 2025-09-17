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
// Create quiz_answers table if it doesn't exist
try {
    $stmt = $pdo->query("SHOW TABLES LIKE 'quiz_answers'");
    if ($stmt->rowCount() == 0) {
        // Table doesn't exist, create it
        $pdo->exec("CREATE TABLE quiz_answers (
            id INT AUTO_INCREMENT PRIMARY KEY,
            quiz_result_id INT NOT NULL,
            question_id INT NOT NULL,
            user_answer TEXT,
            is_correct TINYINT(1) DEFAULT 0,
            FOREIGN KEY (quiz_result_id) REFERENCES quiz_results(id) ON DELETE CASCADE,
            FOREIGN KEY (question_id) REFERENCES questions(id)
        )");
    }
} catch (PDOException $e) {
    // Log error but continue execution
    error_log("Error checking/creating quiz_answers table: " . $e->getMessage());
}
// Get student info
$stmt = $pdo->prepare("SELECT * FROM students WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$student = $stmt->fetch();
// Check if student record exists
if (!$student) {
    die("Student record not found. Please contact the administrator.");
}
// Get quiz ID from URL
$quiz_id = $_GET['quiz_id'] ?? null;
if (!$quiz_id) {
    header("Location: quizzes.php");
    exit();
}
try {
    // Fetch quiz details including duration
    $stmt = $pdo->prepare("SELECT * FROM quizzes WHERE id = ?");
    $stmt->execute([$quiz_id]);
    $quiz = $stmt->fetch();
    
    if (!$quiz) {
        $_SESSION['error'] = "Quiz not found!";
        header("Location: quizzes.php");
        exit();
    }
    
    // Fetch questions for this quiz
    $stmt = $pdo->prepare("
        SELECT * FROM questions 
        WHERE quiz_id = ? 
        ORDER BY id
    ");
    $stmt->execute([$quiz_id]);
    $questions = $stmt->fetchAll();
    
    if (empty($questions)) {
        $_SESSION['error'] = "No questions found for this quiz!";
        header("Location: quizzes.php");
        exit();
    }
    
    // Process form submission
    if ($_SERVER['REQUEST_METHOD'] == 'POST') {
        $score = 0;
        $total_marks = 0;
        $results = [];
        
        // Start transaction
        $pdo->beginTransaction();
        
        try {
            // Calculate percentage
            foreach ($questions as $question) {
                $total_marks += $question['marks'];
            }
            
            // Save result to database
            $stmt = $pdo->prepare("
                INSERT INTO quiz_results (user_id, quiz_id, score, total_marks, percentage)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt->execute([$_SESSION['user_id'], $quiz_id, 0, $total_marks, 0]);
            $quiz_result_id = $pdo->lastInsertId();
            
            // Process each question and save answers
            foreach ($questions as $question) {
                $question_id = $question['id'];
                $question_marks = $question['marks'];
                $is_correct = 0;
                $user_answer = '';
                
                // Handle different question types
                if ($question['question_type'] === 'short_answer') {
                    $user_answer = trim($_POST['question_' . $question_id] ?? '');
                    $correct_answer = trim($question['correct_answer']);
                    
                    // Case-insensitive comparison for short answers
                    if (strcasecmp($user_answer, $correct_answer) === 0) {
                        $score += $question_marks;
                        $is_correct = 1;
                        $results[$question_id] = ['correct' => true, 'user_answer' => $user_answer];
                    } else {
                        $results[$question_id] = ['correct' => false, 'user_answer' => $user_answer];
                    }
                } 
                // For multiple choice questions
                else if ($question['question_type'] === 'multiple_choice') {
                    $selected_answer = $_POST['question_' . $question_id] ?? null;
                    $user_answer = $selected_answer;
                    
                    if ($selected_answer && $selected_answer === $question['correct_answer']) {
                        $score += $question_marks;
                        $is_correct = 1;
                        $results[$question_id] = ['correct' => true, 'user_answer' => $selected_answer];
                    } else {
                        $results[$question_id] = ['correct' => false, 'user_answer' => $selected_answer];
                    }
                }
                // For multiple select questions
                else if ($question['question_type'] === 'multiple_select') {
                    $selected_answers = $_POST['question_' . $question_id] ?? [];
                    $correct_answers = explode(',', $question['correct_answer']);
                    $user_answer = implode(',', $selected_answers);
                    
                    // Normalize arrays for comparison
                    sort($selected_answers);
                    sort($correct_answers);
                    
                    if ($selected_answers === $correct_answers) {
                        $score += $question_marks;
                        $is_correct = 1;
                        $results[$question_id] = ['correct' => true, 'user_answer' => $user_answer];
                    } else {
                        $results[$question_id] = ['correct' => false, 'user_answer' => $user_answer];
                    }
                }
                
                // Save answer to database
                $stmt = $pdo->prepare("
                    INSERT INTO quiz_answers (quiz_result_id, question_id, user_answer, is_correct)
                    VALUES (?, ?, ?, ?)
                ");
                $stmt->execute([$quiz_result_id, $question_id, $user_answer, $is_correct]);
            }
            
            // Calculate percentage
            $percentage = ($total_marks > 0) ? round(($score / $total_marks) * 100, 2) : 0;
            
            // Update the quiz result with final score and percentage
            $stmt = $pdo->prepare("
                UPDATE quiz_results 
                SET score = ?, percentage = ? 
                WHERE id = ?
            ");
            $stmt->execute([$score, $percentage, $quiz_result_id]);
            
            // Commit transaction
            $pdo->commit();
            
            // Store results in session for display
            $_SESSION['quiz_results'] = [
                'quiz' => $quiz,
                'score' => $score,
                'total_marks' => $total_marks,
                'percentage' => $percentage,
                'results' => $results,
                'quiz_result_id' => $quiz_result_id
            ];
            
            header("Location: quiz_results.php");
            exit();
            
        } catch (PDOException $e) {
            // Rollback transaction on error
            $pdo->rollBack();
            $error = "Error processing quiz: " . $e->getMessage();
        }
    }
} catch (PDOException $e) {
    $error = "Database error: " . $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Take Quiz - <?= htmlspecialchars($quiz['title']) ?></title>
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
        .timer {
            background: #ff6b6b;
            color: white;
            padding: 8px 15px;
            border-radius: 20px;
            font-weight: 600;
            display: flex;
            align-items: center;
        }
        .timer i {
            margin-right: 8px;
        }
        .quiz-container {
            background: white;
            border-radius: 15px;
            padding: 30px;
            margin-bottom: 25px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
        }
        .quiz-header {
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
        .question-container {
            margin-bottom: 40px;
        }
        .question {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 12px;
            margin-bottom: 20px;
            border-left: 4px solid #4facfe;
        }
        .question-text {
            font-size: 18px;
            font-weight: 600;
            margin-bottom: 15px;
            color: #333;
        }
        .question-type {
            display: inline-block;
            background: #e1e5eb;
            color: #666;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            margin-bottom: 15px;
        }
        .options {
            margin-left: 10px;
        }
        .option {
            margin-bottom: 12px;
            display: flex;
            align-items: flex-start;
        }
        .option input {
            margin-top: 5px;
            margin-right: 10px;
        }
        .option label {
            font-size: 16px;
            cursor: pointer;
        }
        .short-answer {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #e1e5eb;
            border-radius: 8px;
            font-size: 16px;
            transition: all 0.3s ease;
        }
        .short-answer:focus {
            outline: none;
            border-color: #4facfe;
            box-shadow: 0 0 0 4px rgba(79, 172, 254, 0.1);
        }
        .quiz-actions {
            display: flex;
            justify-content: center;
            margin-top: 30px;
        }
        .btn-submit {
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
            color: white;
            padding: 12px 30px;
            border: none;
            border-radius: 10px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
        }
        .btn-submit:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(79, 172, 254, 0.3);
        }
        .btn-submit i {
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
        
        /* Media Queries */
        @media (max-width: 1200px) {
            .page-title h1 {
                font-size: 24px;
            }
            .quiz-title {
                font-size: 24px;
            }
        }
        
        @media (max-width: 992px) {
            .page-title h1 {
                font-size: 22px;
            }
            .quiz-title {
                font-size: 22px;
            }
            .question-text {
                font-size: 16px;
            }
            .option label {
                font-size: 15px;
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
            
            .timer {
                margin-top: 15px;
                align-self: center;
            }
            
            .quiz-container {
                padding: 20px;
            }
            
            .quiz-header {
                margin-bottom: 20px;
                padding-bottom: 15px;
            }
            
            .quiz-title {
                font-size: 20px;
            }
            
            .quiz-meta {
                gap: 15px;
            }
            
            .question {
                padding: 15px;
                margin-bottom: 15px;
            }
            
            .question-text {
                font-size: 16px;
                margin-bottom: 12px;
            }
            
            .question-type {
                margin-bottom: 10px;
            }
            
            .option {
                margin-bottom: 10px;
            }
            
            .option label {
                font-size: 14px;
            }
            
            .short-answer {
                padding: 10px 12px;
                font-size: 14px;
            }
            
            .btn-submit {
                padding: 10px 20px;
                font-size: 15px;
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
                font-size: 20px;
            }
            
            .quiz-container {
                padding: 15px;
            }
            
            .quiz-header {
                margin-bottom: 15px;
                padding-bottom: 10px;
            }
            
            .quiz-title {
                font-size: 18px;
            }
            
            .quiz-meta {
                flex-direction: column;
                gap: 8px;
                align-items: center;
            }
            
            .question {
                padding: 12px;
                margin-bottom: 12px;
            }
            
            .question-text {
                font-size: 15px;
                margin-bottom: 10px;
            }
            
            .option {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .option input {
                margin-top: 0;
                margin-bottom: 5px;
            }
            
            .short-answer {
                padding: 8px 10px;
                font-size: 14px;
            }
            
            .btn-submit {
                padding: 10px 15px;
                font-size: 14px;
                width: 100%;
            }
            
            .success-message, .error-message {
                padding: 10px 15px;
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
                    <h1>Take Quiz</h1>
                </div>
                <button class="menu-toggle" id="menuToggle">
                    <i class="fas fa-bars"></i>
                </button>
            </div>
            
            <!-- Page Header -->
            <div class="page-header">
                <div class="page-title">
                    <h1>Take Quiz</h1>
                    <p>Answer all questions to complete the quiz</p>
                </div>
                <div class="timer" id="timer">
                    <i class="fas fa-clock"></i>
                    <span id="time">--:--</span>
                </div>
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
            
            <!-- Quiz Container -->
            <div class="quiz-container">
                <div class="quiz-header">
                    <h2 class="quiz-title"><?= htmlspecialchars($quiz['title']) ?></h2>
                    <p class="quiz-description"><?= htmlspecialchars($quiz['description']) ?></p>
                    <div class="quiz-meta">
                        <div class="meta-item">
                            <i class="fas fa-question-circle"></i>
                            <span><?= count($questions) ?> Questions</span>
                        </div>
                        <div class="meta-item">
                            <i class="fas fa-star"></i>
                            <span><?= array_sum(array_column($questions, 'marks')) ?> Points</span>
                        </div>
                        <div class="meta-item">
                            <i class="fas fa-hourglass-half"></i>
                            <span><?= htmlspecialchars($quiz['duration']) ?> Minutes</span>
                        </div>
                    </div>
                </div>
                
                <form method="POST" id="quizForm">
                    <div class="question-container">
                        <?php foreach ($questions as $index => $question): ?>
                            <div class="question">
                                <div class="question-text">
                                    <span class="question-number">Q<?= $index + 1 ?>.</span>
                                    <?= htmlspecialchars($question['question_text']) ?>
                                    <span class="question-type"><?= str_replace('_', ' ', $question['question_type']) ?></span>
                                </div>
                                
                                <?php if ($question['question_type'] === 'short_answer'): ?>
                                    <input type="text" 
                                           name="question_<?= $question['id'] ?>" 
                                           class="short-answer" 
                                           placeholder="Type your answer here..."
                                           required>
                                <?php elseif ($question['question_type'] === 'multiple_choice'): ?>
                                    <div class="options">
                                        <?php if (!empty($question['option_a'])): ?>
                                            <div class="option">
                                                <input type="radio" 
                                                       id="opt_<?= $question['id'] ?>_a" 
                                                       name="question_<?= $question['id'] ?>" 
                                                       value="A" 
                                                       required>
                                                <label for="opt_<?= $question['id'] ?>_a"><?= htmlspecialchars($question['option_a']) ?></label>
                                            </div>
                                        <?php endif; ?>
                                        
                                        <?php if (!empty($question['option_b'])): ?>
                                            <div class="option">
                                                <input type="radio" 
                                                       id="opt_<?= $question['id'] ?>_b" 
                                                       name="question_<?= $question['id'] ?>" 
                                                       value="B" 
                                                       required>
                                                <label for="opt_<?= $question['id'] ?>_b"><?= htmlspecialchars($question['option_b']) ?></label>
                                            </div>
                                        <?php endif; ?>
                                        
                                        <?php if (!empty($question['option_c'])): ?>
                                            <div class="option">
                                                <input type="radio" 
                                                       id="opt_<?= $question['id'] ?>_c" 
                                                       name="question_<?= $question['id'] ?>" 
                                                       value="C" 
                                                       required>
                                                <label for="opt_<?= $question['id'] ?>_c"><?= htmlspecialchars($question['option_c']) ?></label>
                                            </div>
                                        <?php endif; ?>
                                        
                                        <?php if (!empty($question['option_d'])): ?>
                                            <div class="option">
                                                <input type="radio" 
                                                       id="opt_<?= $question['id'] ?>_d" 
                                                       name="question_<?= $question['id'] ?>" 
                                                       value="D" 
                                                       required>
                                                <label for="opt_<?= $question['id'] ?>_d"><?= htmlspecialchars($question['option_d']) ?></label>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php elseif ($question['question_type'] === 'multiple_select'): ?>
                                    <div class="options">
                                        <?php if (!empty($question['option_a'])): ?>
                                            <div class="option">
                                                <input type="checkbox" 
                                                       id="opt_<?= $question['id'] ?>_a" 
                                                       name="question_<?= $question['id'] ?>[]" 
                                                       value="A">
                                                <label for="opt_<?= $question['id'] ?>_a"><?= htmlspecialchars($question['option_a']) ?></label>
                                            </div>
                                        <?php endif; ?>
                                        
                                        <?php if (!empty($question['option_b'])): ?>
                                            <div class="option">
                                                <input type="checkbox" 
                                                       id="opt_<?= $question['id'] ?>_b" 
                                                       name="question_<?= $question['id'] ?>[]" 
                                                       value="B">
                                                <label for="opt_<?= $question['id'] ?>_b"><?= htmlspecialchars($question['option_b']) ?></label>
                                            </div>
                                        <?php endif; ?>
                                        
                                        <?php if (!empty($question['option_c'])): ?>
                                            <div class="option">
                                                <input type="checkbox" 
                                                       id="opt_<?= $question['id'] ?>_c" 
                                                       name="question_<?= $question['id'] ?>[]" 
                                                       value="C">
                                                <label for="opt_<?= $question['id'] ?>_c"><?= htmlspecialchars($question['option_c']) ?></label>
                                            </div>
                                        <?php endif; ?>
                                        
                                        <?php if (!empty($question['option_d'])): ?>
                                            <div class="option">
                                                <input type="checkbox" 
                                                       id="opt_<?= $question['id'] ?>_d" 
                                                       name="question_<?= $question['id'] ?>[]" 
                                                       value="D">
                                                <label for="opt_<?= $question['id'] ?>_d"><?= htmlspecialchars($question['option_d']) ?></label>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    
                    <div class="quiz-actions">
                        <button type="submit" class="btn-submit" id="submitBtn">
                            <i class="fas fa-paper-plane"></i> Submit Quiz
                        </button>
                    </div>
                </form>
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
            
            // Timer functionality - use duration from database
            let durationMinutes = <?= isset($quiz['duration']) ? (int)$quiz['duration'] : 30 ?>; // Get duration from database, default to 30 minutes
            let timeLimit = durationMinutes * 60; // Convert to seconds
            let timeRemaining = timeLimit;
            
            function updateTimer() {
                const minutes = Math.floor(timeRemaining / 60);
                const seconds = timeRemaining % 60;
                document.getElementById('time').textContent = 
                    `${minutes.toString().padStart(2, '0')}:${seconds.toString().padStart(2, '0')}`;
                
                if (timeRemaining <= 0) {
                    clearInterval(timerInterval);
                    document.getElementById('quizForm').submit();
                } else {
                    timeRemaining--;
                }
            }
            
            const timerInterval = setInterval(updateTimer, 1000);
            updateTimer();
            
            // Form validation
            document.getElementById('quizForm').addEventListener('submit', function(e) {
                const questions = document.querySelectorAll('.question');
                let allAnswered = true;
                
                questions.forEach(question => {
                    const type = question.querySelector('.question-type').textContent.trim();
                    
                    if (type === 'short answer') {
                        const input = question.querySelector('input[type="text"]');
                        if (input.value.trim() === '') {
                            allAnswered = false;
                        }
                    } else if (type === 'multiple choice') {
                        const checked = question.querySelector('input[type="radio"]:checked');
                        if (!checked) {
                            allAnswered = false;
                        }
                    } else if (type === 'multiple select') {
                        const checked = question.querySelectorAll('input[type="checkbox"]:checked');
                        if (checked.length === 0) {
                            allAnswered = false;
                        }
                    }
                });
                
                if (!allAnswered) {
                    e.preventDefault();
                    if (confirm('You have not answered all questions. Are you sure you want to submit?')) {
                        this.submit();
                    }
                } else if (!confirm('Are you sure you want to submit your quiz?')) {
                    e.preventDefault();
                }
            });
        });
    </script>
</body>
</html>