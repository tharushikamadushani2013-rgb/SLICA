<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'student') {
    header("Location: ../auth/login.php");
    exit();
}
require_once '../config/db.php';

// Get quiz ID from URL
$quiz_id = $_GET['quiz_id'] ?? null;
if (!$quiz_id) {
    $_SESSION['error'] = "No quiz specified.";
    header("Location: quizzes.php");
    exit();
}

// Get student info
$stmt = $pdo->prepare("SELECT id FROM students WHERE user_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$student = $stmt->fetch();

// Check if student is enrolled in the class
$stmt = $pdo->prepare("SELECT * FROM enrollments 
                      WHERE student_id = ? 
                      AND class_id = (SELECT class_id FROM quizzes WHERE id = ?)");
$stmt->execute([$student['id'], $quiz_id]);
if (!$stmt->fetch()) {
    $_SESSION['error'] = "You are not enrolled in this class";
    header("Location: quizzes.php");
    exit();
}

// Get quiz details
$stmt = $pdo->prepare("SELECT * FROM quizzes WHERE id = ?");
$stmt->execute([$quiz_id]);
$quiz = $stmt->fetch();

// Check if quiz has passed deadline
if (!empty($quiz['deadline_date']) && strtotime($quiz['deadline_date']) < time()) {
    $_SESSION['error'] = "This quiz has passed its deadline and is no longer available.";
    header("Location: quizzes.php");
    exit();
}

// Get quiz questions
$stmt = $pdo->prepare("SELECT * FROM questions WHERE quiz_id = ? ORDER BY id");
$stmt->execute([$quiz_id]);
$questions = $stmt->fetchAll();

// Check if student has already attempted this quiz
$stmt = $pdo->prepare("SELECT * FROM quiz_results WHERE quiz_id = ? AND user_id = ?");
$stmt->execute([$quiz_id, $_SESSION['user_id']]);
$existingAttempt = $stmt->fetch();

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $score = 0;
    $totalMarks = 0;
    
    foreach ($questions as $question) {
        $totalMarks += $question['marks'];
        $answer = $_POST['question_' . $question['id']] ?? null;
        
        if ($question['question_type'] == 'multiple_choice') {
            if ($answer == $question['correct_answer']) {
                $score += $question['marks'];
            }
        } elseif ($question['question_type'] == 'multiple_select') {
            $correctAnswers = explode(',', $question['correct_answer']);
            $selectedAnswers = is_array($answer) ? $answer : [$answer];
            
            // Check if all selected answers are correct and no extra answers are selected
            $allCorrect = true;
            foreach ($selectedAnswers as $selected) {
                if (!in_array($selected, $correctAnswers)) {
                    $allCorrect = false;
                    break;
                }
            }
            
            if ($allCorrect && count($selectedAnswers) == count($correctAnswers)) {
                $score += $question['marks'];
            }
        } elseif ($question['question_type'] == 'short_answer') {
            // For short answer, we'll do a simple case-insensitive comparison
            if (strcasecmp(trim($answer), trim($question['correct_answer'])) == 0) {
                $score += $question['marks'];
            }
        }
    }
    
    // Calculate percentage
    $percentage = $totalMarks > 0 ? round(($score / $totalMarks) * 100) : 0;
    
    // Record attempt
    $stmt = $pdo->prepare("INSERT INTO quiz_results (quiz_id, user_id, score, total_marks, percentage, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
    $stmt->execute([$quiz_id, $_SESSION['user_id'], $score, $totalMarks, $percentage]);
    
    // Record answers for review
    $resultId = $pdo->lastInsertId();
    foreach ($questions as $question) {
        $answer = $_POST['question_' . $question['id']] ?? null;
        $isCorrect = 0;
        
        if ($question['question_type'] == 'multiple_choice') {
            $isCorrect = ($answer == $question['correct_answer']) ? 1 : 0;
        } elseif ($question['question_type'] == 'multiple_select') {
            $correctAnswers = explode(',', $question['correct_answer']);
            $selectedAnswers = is_array($answer) ? $answer : [$answer];
            
            $allCorrect = true;
            foreach ($selectedAnswers as $selected) {
                if (!in_array($selected, $correctAnswers)) {
                    $allCorrect = false;
                    break;
                }
            }
            
            if ($allCorrect && count($selectedAnswers) == count($correctAnswers)) {
                $isCorrect = 1;
            }
        } elseif ($question['question_type'] == 'short_answer') {
            if (strcasecmp(trim($answer), trim($question['correct_answer'])) == 0) {
                $isCorrect = 1;
            }
        }
        
        $userAnswer = is_array($answer) ? implode(',', $answer) : $answer;
        
        $stmt = $pdo->prepare("INSERT INTO quiz_answers (quiz_result_id, question_id, user_answer, is_correct) VALUES (?, ?, ?, ?)");
        $stmt->execute([$resultId, $question['id'], $userAnswer, $isCorrect]);
    }
    
    $_SESSION['success'] = "Quiz submitted! Your score: $score/$totalMarks ($percentage%)";
    header("Location: quiz_results.php");
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Attempt Quiz - <?= htmlspecialchars($quiz['title']) ?></title>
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
            padding: 20px;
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
        .quiz-container {
            background: white;
            border-radius: 15px;
            padding: 30px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            max-width: 800px;
            margin: 0 auto;
        }
        .quiz-header {
            margin-bottom: 30px;
            text-align: center;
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
            margin-bottom: 15px;
        }
        .quiz-meta {
            display: flex;
            justify-content: center;
            gap: 20px;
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
        .quiz-timer {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 10px;
            text-align: center;
            margin-bottom: 20px;
            font-size: 18px;
            font-weight: 600;
            color: #333;
        }
        .quiz-timer.warning {
            background: #fff3cd;
            color: #856404;
        }
        .quiz-timer.danger {
            background: #f8d7da;
            color: #721c24;
        }
        .question-container {
            margin-bottom: 30px;
        }
        .question-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
        }
        .question-number {
            font-size: 18px;
            font-weight: 600;
            color: #4facfe;
        }
        .question-marks {
            font-size: 14px;
            color: #666;
        }
        .question-text {
            font-size: 18px;
            font-weight: 500;
            color: #333;
            margin-bottom: 20px;
            line-height: 1.5;
        }
        .options-container {
            display: grid;
            grid-template-columns: 1fr;
            gap: 12px;
        }
        .option-item {
            background: #f8f9fa;
            border: 1px solid #e9ecef;
            border-radius: 10px;
            padding: 15px;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        .option-item:hover {
            background: #e9ecef;
            border-color: #4facfe;
        }
        .option-item.selected {
            background: rgba(79, 172, 254, 0.1);
            border-color: #4facfe;
        }
        .option-label {
            display: flex;
            align-items: flex-start;
            cursor: pointer;
        }
        .option-input {
            margin-right: 12px;
            margin-top: 3px;
        }
        .option-text {
            flex: 1;
            font-size: 16px;
            color: #333;
        }
        .short-answer-container {
            margin-top: 10px;
        }
        .short-answer-input {
            width: 100%;
            padding: 12px 15px;
            border: 1px solid #ddd;
            border-radius: 8px;
            font-size: 16px;
            transition: all 0.3s ease;
        }
        .short-answer-input:focus {
            outline: none;
            border-color: #4facfe;
            box-shadow: 0 0 0 3px rgba(79, 172, 254, 0.1);
        }
        .quiz-actions {
            display: flex;
            justify-content: space-between;
            margin-top: 30px;
            padding-top: 20px;
            border-top: 1px solid #eee;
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
        }
        .btn:hover {
            transform: translateY(-2px);
        }
        .btn-primary {
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
            color: white;
        }
        .btn-primary:hover {
            box-shadow: 0 5px 15px rgba(79, 172, 254, 0.4);
        }
        .btn-secondary {
            background: #6c757d;
            color: white;
        }
        .btn-secondary:hover {
            background: #5a6268;
        }
        .btn i {
            margin-right: 8px;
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
        .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: #666;
        }
        .empty-state i {
            font-size: 48px;
            margin-bottom: 15px;
            opacity: 0.5;
        }
        /* Mobile Responsiveness */
        @media (max-width: 768px) {
            .sidebar {
                transform: translateX(-100%);
            }
            .sidebar.active {
                transform: translateX(0);
            }
            .main-content {
                margin-left: 0;
            }
            .mobile-header {
                display: flex;
            }
            .quiz-container {
                padding: 20px;
            }
            .quiz-title {
                font-size: 24px;
            }
            .quiz-meta {
                gap: 15px;
            }
            .question-text {
                font-size: 16px;
            }
            .option-item {
                padding: 12px;
            }
            .option-text {
                font-size: 15px;
            }
            .quiz-actions {
                flex-direction: column;
                gap: 10px;
            }
            .btn {
                width: 100%;
                justify-content: center;
            }
        }
        @media (max-width: 480px) {
            body {
                padding: 10px;
            }
            .quiz-container {
                padding: 15px;
            }
            .quiz-title {
                font-size: 20px;
            }
            .quiz-meta {
                flex-direction: column;
                align-items: center;
                gap: 5px;
            }
            .question-text {
                font-size: 15px;
            }
            .option-item {
                padding: 10px;
            }
            .option-text {
                font-size: 14px;
            }
        }
    </style>
</head>
<body>
    <div class="dashboard-container">
        <!-- Sidebar -->
        <?php 
        // Set active page for sidebar
        $active_page = 'quizzes';
        require_once '../student/student_sidebar.php';
        ?>
        
        <!-- Main Content -->
        <main class="main-content">
            <!-- Mobile Header -->
            <div class="mobile-header">
                <div class="welcome-text">
                    <h1>Attempt Quiz</h1>
                </div>
                <button class="menu-toggle" id="menuToggle">
                    <i class="fas fa-bars"></i>
                </button>
            </div>
            
            <!-- Quiz Container -->
            <div class="quiz-container">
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
                
                <!-- Quiz Header -->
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
                            <span><?= $quiz['duration'] ?> Minutes</span>
                        </div>
                        <?php if (!empty($quiz['deadline_date'])): ?>
                            <div class="meta-item">
                                <i class="fas fa-calendar-alt"></i>
                                <span>Deadline: <?= date('M d, Y h:i A', strtotime($quiz['deadline_date'])) ?></span>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Quiz Timer -->
                <div class="quiz-timer" id="quizTimer">
                    <i class="fas fa-clock"></i> Time Remaining: <span id="timeRemaining"><?= $quiz['duration'] ?>:00</span>
                </div>
                
                <!-- Quiz Form -->
                <form method="POST" id="quizForm">
                    <?php if (empty($questions)): ?>
                        <div class="empty-state">
                            <i class="fas fa-question-circle"></i>
                            <p>No questions available for this quiz.</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($questions as $index => $question): ?>
                            <div class="question-container">
                                <div class="question-header">
                                    <div class="question-number">Question <?= $index + 1 ?></div>
                                    <div class="question-marks"><?= $question['marks'] ?> Point<?= $question['marks'] > 1 ? 's' : '' ?></div>
                                </div>
                                <div class="question-text"><?= htmlspecialchars($question['question_text']) ?></div>
                                
                                <?php if ($question['question_type'] == 'multiple_choice'): ?>
                                    <div class="options-container">
                                        <?php $options = ['A' => $question['option_a'], 'B' => $question['option_b'], 'C' => $question['option_c'], 'D' => $question['option_d']]; ?>
                                        <?php foreach ($options as $key => $value): ?>
                                            <div class="option-item">
                                                <label class="option-label">
                                                    <input type="radio" name="question_<?= $question['id'] ?>" value="<?= $key ?>" class="option-input">
                                                    <span class="option-text"><?= htmlspecialchars($value) ?></span>
                                                </label>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php elseif ($question['question_type'] == 'multiple_select'): ?>
                                    <div class="options-container">
                                        <?php $options = ['A' => $question['option_a'], 'B' => $question['option_b'], 'C' => $question['option_c'], 'D' => $question['option_d']]; ?>
                                        <?php foreach ($options as $key => $value): ?>
                                            <div class="option-item">
                                                <label class="option-label">
                                                    <input type="checkbox" name="question_<?= $question['id'] ?>[]" value="<?= $key ?>" class="option-input">
                                                    <span class="option-text"><?= htmlspecialchars($value) ?></span>
                                                </label>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php elseif ($question['question_type'] == 'short_answer'): ?>
                                    <div class="short-answer-container">
                                        <textarea name="question_<?= $question['id'] ?>" class="short-answer-input" rows="3" placeholder="Type your answer here..."></textarea>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    
                    <!-- Quiz Actions -->
                    <div class="quiz-actions">
                        <a href="quizzes.php" class="btn btn-secondary">
                            <i class="fas fa-arrow-left"></i> Back to Quizzes
                        </a>
                        <button type="submit" class="btn btn-primary">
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
            const menuToggle = document.getElementById('menuToggle');
            const sidebar = document.querySelector('.sidebar');
            
            menuToggle.addEventListener('click', function() {
                sidebar.classList.toggle('active');
            });
            
            // Close sidebar when clicking outside on mobile
            document.addEventListener('click', function(event) {
                const isClickInsideSidebar = sidebar.contains(event.target);
                const isClickOnToggle = menuToggle.contains(event.target);
                
                if (!isClickInsideSidebar && !isClickOnToggle && sidebar.classList.contains('active')) {
                    sidebar.classList.remove('active');
                }
            });
            
            // Quiz timer functionality
            const timeRemainingElement = document.getElementById('timeRemaining');
            const timerElement = document.getElementById('quizTimer');
            const quizForm = document.getElementById('quizForm');
            
            if (timeRemainingElement && quizForm) {
                const duration = <?= $quiz['duration'] ?>; // in minutes
                let timeInSeconds = duration * 60;
                
                const timerInterval = setInterval(function() {
                    timeInSeconds--;
                    
                    if (timeInSeconds <= 0) {
                        clearInterval(timerInterval);
                        timerElement.classList.add('danger');
                        timeRemainingElement.textContent = 'Time Up!';
                        quizForm.submit();
                        return;
                    }
                    
                    const minutes = Math.floor(timeInSeconds / 60);
                    const seconds = timeInSeconds % 60;
                    timeRemainingElement.textContent = `${minutes}:${seconds < 10 ? '0' : ''}${seconds}`;
                    
                    // Change timer color when time is running out
                    if (timeInSeconds <= 300) { // 5 minutes
                        timerElement.classList.add('danger');
                    } else if (timeInSeconds <= 600) { // 10 minutes
                        timerElement.classList.add('warning');
                    }
                }, 1000);
            }
            
            // Option selection visual feedback
            const optionItems = document.querySelectorAll('.option-item');
            optionItems.forEach(item => {
                item.addEventListener('click', function() {
                    const input = this.querySelector('input');
                    
                    if (input.type === 'radio') {
                        // For radio buttons, remove selected class from siblings
                        const parent = this.parentNode;
                        const siblings = parent.querySelectorAll('.option-item');
                        siblings.forEach(sibling => {
                            sibling.classList.remove('selected');
                        });
                        this.classList.add('selected');
                    } else if (input.type === 'checkbox') {
                        // For checkboxes, toggle selected class
                        this.classList.toggle('selected');
                    }
                });
            });
        });
    </script>
</body>
</html>