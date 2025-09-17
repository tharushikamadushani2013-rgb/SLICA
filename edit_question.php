<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header("Location: ../auth/login.php");
    exit();
}
require_once '../config/db.php';
// Set timezone explicitly
date_default_timezone_set('Asia/Kolkata'); // Change to your timezone
// Check if question_history table exists, create if not
try {
    $pdo->query("SELECT 1 FROM question_history LIMIT 1");
} catch (PDOException $e) {
    // Table doesn't exist, create it
    $query = "CREATE TABLE question_history (
        id INT(11) AUTO_INCREMENT PRIMARY KEY,
        question_id INT(11) NOT NULL,
        quiz_id INT(11) NOT NULL,
        question_text TEXT NOT NULL,
        question_type ENUM('multiple_choice', 'short_answer', 'long_answer', 'multiple_select') NOT NULL,
        option_a VARCHAR(255) NULL,
        option_b VARCHAR(255) NULL,
        option_c VARCHAR(255) NULL,
        option_d VARCHAR(255) NULL,
        correct_answer TEXT,
        marks INT(11) NOT NULL,
        created_at DATETIME NULL,
        created_by INT(11) NULL,
        updated_at DATETIME NULL,
        updated_by INT(11) NULL,
        changed_at DATETIME NOT NULL,
        changed_by INT(11) NOT NULL,
        changed_type ENUM('create', 'update', 'delete') NOT NULL,
        FOREIGN KEY (question_id) REFERENCES questions(id) ON DELETE CASCADE
    )";
    $pdo->exec($query);
}
// Check if required columns exist in questions table
$requiredColumns = [
    'created_at' => "DATETIME NULL AFTER id",
    'created_by' => "INT(11) NULL AFTER created_at",
    'updated_at' => "DATETIME NULL AFTER created_by",
    'updated_by' => "INT(11) NULL AFTER updated_at"
];
foreach ($requiredColumns as $column => $definition) {
    try {
        $pdo->query("SELECT $column FROM questions LIMIT 1");
    } catch (PDOException $e) {
        // Column doesn't exist, add it
        $query = "ALTER TABLE questions ADD COLUMN $column $definition";
        $pdo->exec($query);
    }
}
// Get question ID from URL
$question_id = isset($_GET['id']) ? (int)$_GET['id'] : null;
if (!$question_id) {
    $_SESSION['error'] = "Question ID is required";
    header("Location: manage_quizzes.php");
    exit();
}
// Prepare correct answers array for multiple select questions
$correctAnswersArray = [];
$correctAnswersJson = '[]';
// Verify question exists and get details
try {
    $stmt = $pdo->prepare("SELECT q.*, qu.title as quiz_title, qu.class_id, c.name as class_name 
                          FROM questions q 
                          JOIN quizzes qu ON q.quiz_id = qu.id 
                          JOIN classes c ON qu.class_id = c.id 
                          WHERE q.id = ?");
    $stmt->execute([$question_id]);
    $question = $stmt->fetch();
    
    if (!$question) {
        $_SESSION['error'] = "Invalid question";
        header("Location: manage_quizzes.php");
        exit();
    }
    
    // Prepare correct answers array for multiple select questions
    if ($question['question_type'] == 'multiple_select' && !empty($question['correct_answer'])) {
        $correctAnswersArray = explode(',', $question['correct_answer']);
        $correctAnswersJson = json_encode($correctAnswersArray);
    }
    
} catch (PDOException $e) {
    $_SESSION['error'] = "Database error: " . $e->getMessage();
    header("Location: manage_quizzes.php");
    exit();
}
// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $question_text = trim($_POST['text']);
    $question_type = $_POST['type'];
    $marks = $_POST['marks'];
    
    // Validate inputs
    $errors = [];
    
    if (empty($question_text)) {
        $errors[] = "Question text is required";
    }
    
    if (empty($marks) || $marks <= 0) {
        $errors[] = "Marks must be a positive number";
    }
    
    // Validate based on question type
    if ($question_type == 'multiple_choice') {
        $options = $_POST['options'] ?? [];
        $correctAnswer = $_POST['correct_answer'] ?? '';
        
        if (empty($options['A']) || empty($options['B']) || empty($options['C']) || empty($options['D'])) {
            $errors[] = "All four options are required for multiple choice questions";
        }
        
        if (empty($correctAnswer)) {
            $errors[] = "Please select a correct answer";
        }
        
    } elseif ($question_type == 'multiple_select') {
        $options = $_POST['options'] ?? [];
        $correctAnswers = $_POST['correct_answer'] ?? [];
        
        if (empty($options['A']) || empty($options['B']) || empty($options['C']) || empty($options['D'])) {
            $errors[] = "All four options are required for multiple select questions";
        }
        
        if (empty($correctAnswers)) {
            $errors[] = "Please select at least one correct answer";
        }
        
    } elseif ($question_type == 'short_answer' || $question_type == 'long_answer') {
        $correctAnswer = $_POST['correct_answer'] ?? '';
        
        if (empty($correctAnswer)) {
            $errors[] = "Correct answer is required";
        }
    }
    
    if (empty($errors)) {
        try {
            // Prepare options based on question type
            $optionA = null;
            $optionB = null;
            $optionC = null;
            $optionD = null;
            
            if ($question_type == 'multiple_choice' || $question_type == 'multiple_select') {
                $optionA = $options['A'];
                $optionB = $options['B'];
                $optionC = $options['C'];
                $optionD = $options['D'];
                
                // For multiple select, join selected answers with comma
                if ($question_type == 'multiple_select' && is_array($correctAnswers)) {
                    $correctAnswer = implode(',', $correctAnswers);
                }
            }
            
            $admin_id = $_SESSION['user_id'];
            $now = date('Y-m-d H:i:s');
            
            // Get current question values before update
            $stmt = $pdo->prepare("SELECT * FROM questions WHERE id = ?");
            $stmt->execute([$question_id]);
            $currentQuestion = $stmt->fetch();
            
            // Save current values to history before update
            $stmt = $pdo->prepare("INSERT INTO question_history 
                                  (question_id, quiz_id, question_text, question_type, option_a, option_b, option_c, option_d, 
                                  correct_answer, marks, created_at, created_by, updated_at, updated_by, changed_at, changed_by, changed_type)
                                  VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([
                $question_id, 
                $currentQuestion['quiz_id'],
                $currentQuestion['question_text'], 
                $currentQuestion['question_type'], 
                $currentQuestion['option_a'], 
                $currentQuestion['option_b'], 
                $currentQuestion['option_c'], 
                $currentQuestion['option_d'], 
                $currentQuestion['correct_answer'], 
                $currentQuestion['marks'],
                $currentQuestion['created_at'],
                $currentQuestion['created_by'],
                $currentQuestion['updated_at'],
                $currentQuestion['updated_by'],
                $now, 
                $admin_id,
                'update'
            ]);
            
            // Update the question
            $stmt = $pdo->prepare("UPDATE questions SET 
                                  question_text = ?, 
                                  question_type = ?, 
                                  option_a = ?, 
                                  option_b = ?, 
                                  option_c = ?, 
                                  option_d = ?, 
                                  correct_answer = ?, 
                                  marks = ?,
                                  updated_at = ?,
                                  updated_by = ?
                                  WHERE id = ?");
            $stmt->execute([
                $question_text, 
                $question_type, 
                $optionA, 
                $optionB, 
                $optionC, 
                $optionD, 
                $correctAnswer, 
                $marks,
                $now,
                $admin_id,
                $question_id
            ]);
            
            $_SESSION['success'] = "Question updated successfully!";
            header("Location: quiz_questions.php?id=" . $question['quiz_id']);
            exit();
            
        } catch (PDOException $e) {
            $error = "Error updating question: " . $e->getMessage();
        }
    } else {
        $error = implode("<br>", $errors);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Question - Admin Panel</title>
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
        
        /* Form Container */
        .form-container {
            background: white;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            width: 100%;
            margin: 0 auto;
        }
        
        .form-header {
            text-align: center;
            margin-bottom: 20px;
        }
        
        .form-header i {
            font-size: 48px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            margin-bottom: 15px;
        }
        
        .form-header h2 {
            font-size: 20px;
            color: #333;
            margin-bottom: 5px;
        }
        
        .form-header p {
            color: #666;
            font-size: 14px;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 8px;
            color: #555;
            font-weight: 600;
            font-size: 14px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .required {
            color: #e74c3c;
        }
        
        .form-group input,
        .form-group textarea,
        .form-group select {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #e1e5eb;
            border-radius: 10px;
            font-size: 14px;
            transition: all 0.3s ease;
            background: #f8f9fa;
        }
        
        .form-group input:focus,
        .form-group textarea:focus,
        .form-group select:focus {
            outline: none;
            border-color: #667eea;
            background: white;
            box-shadow: 0 0 0 4px rgba(102, 126, 234, 0.1);
        }
        
        .form-group textarea {
            resize: vertical;
            min-height: 80px;
        }
        
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
        }
        
        .question-container {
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
        
        .options-container {
            margin-top: 15px;
        }
        
        .option-row {
            display: flex;
            align-items: center;
            margin-bottom: 10px;
        }
        
        .option-label {
            width: 30px;
            font-weight: 600;
            color: #7f8c8d;
        }
        
        .option-input {
            flex: 1;
            margin-right: 15px;
        }
        
        .correct-answer {
            width: 180px;
        }
        
        .marks-input {
            width: 100px;
        }
        
        .btn {
            padding: 12px 20px;
            border: none;
            border-radius: 10px;
            cursor: pointer;
            font-size: 14px;
            font-weight: 600;
            transition: all 0.3s ease;
            display: inline-block;
            text-align: center;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.3);
        }
        
        .btn-secondary {
            background: #95a5a6;
            color: white;
        }
        
        .btn-secondary:hover {
            background: #7f8c8d;
        }
        
        .button-group {
            display: flex;
            justify-content: space-between;
            margin-top: 30px;
        }
        
        .notification {
            padding: 15px;
            margin: 20px 0;
            border-radius: 10px;
            display: flex;
            align-items: center;
        }
        
        .success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        
        .notification i {
            margin-right: 10px;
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
        
        .question-type-container {
            margin-bottom: 15px;
        }
        
        .question-type-label {
            display: block;
            margin-bottom: 8px;
            color: #555;
            font-weight: 600;
            font-size: 14px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .question-type-options {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
        }
        
        .question-type-option {
            flex: 1;
            min-width: 150px;
        }
        
        .question-type-option input[type="radio"] {
            display: none;
        }
        
        .question-type-option label {
            display: block;
            padding: 10px 15px;
            background: #f8f9fa;
            border: 2px solid #e1e5eb;
            border-radius: 10px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s ease;
            font-weight: 500;
            font-size: 14px;
            margin-bottom: 0;
        }
        
        .question-type-option input[type="radio"]:checked + label {
            background: #667eea;
            color: white;
            border-color: #667eea;
        }
        
        .correct-answer-text {
            margin-top: 10px;
        }
        
        .checkbox-group {
            display: flex;
            flex-direction: column;
            gap: 10px;
            margin-top: 10px;
        }
        
        .checkbox-item {
            display: flex;
            align-items: center;
        }
        
        .checkbox-item input {
            margin-right: 10px;
            width: auto;
        }
        
        .checkbox-item label {
            margin: 0;
            font-weight: normal;
            cursor: pointer;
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
            
            .top-bar {
                flex-direction: column;
                align-items: flex-start;
                gap: 15px;
            }
            
            .btn-add {
                width: 100%;
                justify-content: center;
            }
            
            .form-row {
                grid-template-columns: 1fr;
            }
            
            .option-row {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .option-label {
                margin-bottom: 5px;
            }
            
            .option-input {
                margin-right: 0;
                margin-bottom: 10px;
                width: 100%;
            }
            
            .correct-answer {
                width: 100%;
            }
            
            .marks-input {
                width: 100%;
            }
            
            .question-type-options {
                flex-direction: column;
            }
            
            .form-container {
                padding: 20px;
            }
            
            .form-header h2 {
                font-size: 18px;
            }
            
            .form-header i {
                font-size: 40px;
            }
        }
        
        @media (max-width: 480px) {
            .main-content {
                padding: 70px 10px 15px;
            }
            
            .top-bar {
                padding: 12px 15px;
            }
            
            .form-container {
                padding: 15px;
            }
            
            .form-header h2 {
                font-size: 16px;
            }
            
            .form-header i {
                font-size: 36px;
            }
            
            .form-group input,
            .form-group textarea,
            .form-group select {
                padding: 10px 12px;
                font-size: 13px;
            }
            
            .btn {
                padding: 10px 15px;
                font-size: 13px;
            }
            
            .question-type-option label {
                padding: 8px 12px;
                font-size: 13px;
            }
            
            .option-label {
                width: 25px;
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
                <h1>Edit Question</h1>
                <button class="menu-toggle" id="menuToggle">
                    <i class="fas fa-bars"></i>
                </button>
            </div>
            
            <!-- Top Bar -->
            <div class="top-bar">
                <div class="welcome-text">
                    <h1>Edit Question</h1>
                    <p>Update question details</p>
                </div>
                <a href="quiz_questions.php?id=<?= $question['quiz_id'] ?>" class="btn-add">
                    <i class="fas fa-list"></i> Manage Questions
                </a>
            </div>
            
            <a href="javascript:history.back()" class="btn-back">
                <i class="fas fa-arrow-left"></i> Back
            </a>
            
            <div class="form-container">
                <div class="form-header">
                    <i class="fas fa-edit"></i>
                    <h2>Edit Question</h2>
                    <p>Update the question information</p>
                </div>
                
                <?php if (isset($error)): ?>
                    <div class="notification error">
                        <i class="fas fa-exclamation-circle"></i>
                        <span><?= $error ?></span>
                    </div>
                <?php endif; ?>
                
                <?php if (isset($_SESSION['success'])): ?>
                    <div class="notification success">
                        <i class="fas fa-check-circle"></i>
                        <span><?= $_SESSION['success'] ?></span>
                    </div>
                    <?php unset($_SESSION['success']); ?>
                <?php endif; ?>
                
                <form method="post">
                    <div class="form-group">
                        <label for="text">Question Text <span class="required">*</span></label>
                        <input type="text" id="text" name="text" value="<?= htmlspecialchars($question['question_text']) ?>" required>
                    </div>
                    
                    <div class="question-type-container">
                        <label class="question-type-label">Question Type <span class="required">*</span></label>
                        <div class="question-type-options">
                            <div class="question-type-option">
                                <input type="radio" id="type_multiple" name="type" value="multiple_choice" <?= ($question['question_type'] == 'multiple_choice') ? 'checked' : '' ?> required>
                                <label for="type_multiple">Multiple Choice</label>
                            </div>
                            <div class="question-type-option">
                                <input type="radio" id="type_short" name="type" value="short_answer" <?= ($question['question_type'] == 'short_answer') ? 'checked' : '' ?> required>
                                <label for="type_short">Short Answer</label>
                            </div>
                            <div class="question-type-option">
                                <input type="radio" id="type_long" name="type" value="long_answer" <?= ($question['question_type'] == 'long_answer') ? 'checked' : '' ?> required>
                                <label for="type_long">Long Answer</label>
                            </div>
                            <div class="question-type-option">
                                <input type="radio" id="type_select" name="type" value="multiple_select" <?= ($question['question_type'] == 'multiple_select') ? 'checked' : '' ?> required>
                                <label for="type_select">Multiple Select</label>
                            </div>
                        </div>
                    </div>
                    
                    <div class="options-container" id="options_container">
                        <!-- Options will be dynamically added based on question type -->
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="marks">Marks <span class="required">*</span></label>
                            <input type="number" id="marks" class="marks-input" name="marks" value="<?= $question['marks'] ?>" placeholder="1" min="1" required>
                        </div>
                    </div>
                    
                    <div class="button-group">
                        <a href="javascript:history.back()" class="btn btn-secondary">
                            <i class="fas fa-times"></i> Cancel
                        </a>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save"></i> Update Question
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
        });
        
        const optionsContainer = document.getElementById('options_container');
        const typeInputs = document.querySelectorAll('input[name="type"]');
        
        // Initialize with current question type
        updateQuestionOptions('<?= $question['question_type'] ?>');
        
        // Add event listeners for question type change
        typeInputs.forEach(input => {
            input.addEventListener('change', function() {
                updateQuestionOptions(this.value);
            });
        });
        
        function updateQuestionOptions(type) {
            switch(type) {
                case 'multiple_choice':
                    optionsContainer.innerHTML = `
                        <label>Answer Options <span class="required">*</span></label>
                        
                        <div class="option-row">
                            <div class="option-label">A.</div>
                            <input type="text" class="option-input" name="options[A]" placeholder="Option A" value="<?= htmlspecialchars($question['option_a']) ?>" required>
                        </div>
                        
                        <div class="option-row">
                            <div class="option-label">B.</div>
                            <input type="text" class="option-input" name="options[B]" placeholder="Option B" value="<?= htmlspecialchars($question['option_b']) ?>" required>
                        </div>
                        
                        <div class="option-row">
                            <div class="option-label">C.</div>
                            <input type="text" class="option-input" name="options[C]" placeholder="Option C" value="<?= htmlspecialchars($question['option_c']) ?>" required>
                        </div>
                        
                        <div class="option-row">
                            <div class="option-label">D.</div>
                            <input type="text" class="option-input" name="options[D]" placeholder="Option D" value="<?= htmlspecialchars($question['option_d']) ?>" required>
                        </div>
                        
                        <div class="form-group">
                            <label>Correct Answer <span class="required">*</span></label>
                            <select name="correct_answer" required>
                                <option value="">Select correct answer</option>
                                <option value="A" <?= ($question['correct_answer'] == 'A') ? 'selected' : '' ?>>A</option>
                                <option value="B" <?= ($question['correct_answer'] == 'B') ? 'selected' : '' ?>>B</option>
                                <option value="C" <?= ($question['correct_answer'] == 'C') ? 'selected' : '' ?>>C</option>
                                <option value="D" <?= ($question['correct_answer'] == 'D') ? 'selected' : '' ?>>D</option>
                            </select>
                        </div>
                    `;
                    break;
                    
                case 'short_answer':
                    optionsContainer.innerHTML = `
                        <div class="form-group">
                            <label>Correct Answer <span class="required">*</span></label>
                            <input type="text" name="correct_answer" placeholder="Enter the correct answer" value="<?= htmlspecialchars($question['correct_answer']) ?>" required>
                        </div>
                    `;
                    break;
                    
                case 'long_answer':
                    optionsContainer.innerHTML = `
                        <div class="form-group">
                            <label>Correct Answer <span class="required">*</span></label>
                            <textarea name="correct_answer" placeholder="Enter the detailed correct answer" required><?= htmlspecialchars($question['correct_answer']) ?></textarea>
                        </div>
                    `;
                    break;
                    
                case 'multiple_select':
                    // Get correct answers array from PHP
                    const correctAnswers = <?= $correctAnswersJson ?>;
                    
                    optionsContainer.innerHTML = `
                        <label>Answer Options <span class="required">*</span></label>
                        
                        <div class="option-row">
                            <div class="option-label">A.</div>
                            <input type="text" class="option-input" name="options[A]" placeholder="Option A" value="<?= htmlspecialchars($question['option_a']) ?>" required>
                        </div>
                        
                        <div class="option-row">
                            <div class="option-label">B.</div>
                            <input type="text" class="option-input" name="options[B]" placeholder="Option B" value="<?= htmlspecialchars($question['option_b']) ?>" required>
                        </div>
                        
                        <div class="option-row">
                            <div class="option-label">C.</div>
                            <input type="text" class="option-input" name="options[C]" placeholder="Option C" value="<?= htmlspecialchars($question['option_c']) ?>" required>
                        </div>
                        
                        <div class="option-row">
                            <div class="option-label">D.</div>
                            <input type="text" class="option-input" name="options[D]" placeholder="Option D" value="<?= htmlspecialchars($question['option_d']) ?>" required>
                        </div>
                        
                        <div class="form-group">
                            <label>Correct Answers <span class="required">*</span> (select all that apply)</label>
                            <div class="checkbox-group">
                                <div class="checkbox-item">
                                    <input type="checkbox" id="correct_A" name="correct_answer[]" value="A">
                                    <label for="correct_A">Option A</label>
                                </div>
                                <div class="checkbox-item">
                                    <input type="checkbox" id="correct_B" name="correct_answer[]" value="B">
                                    <label for="correct_B">Option B</label>
                                </div>
                                <div class="checkbox-item">
                                    <input type="checkbox" id="correct_C" name="correct_answer[]" value="C">
                                    <label for="correct_C">Option C</label>
                                </div>
                                <div class="checkbox-item">
                                    <input type="checkbox" id="correct_D" name="correct_answer[]" value="D">
                                    <label for="correct_D">Option D</label>
                                </div>
                            </div>
                        </div>
                    `;
                    
                    // Set checked state for checkboxes after DOM is updated
                    setTimeout(() => {
                        if (correctAnswers.includes('A')) {
                            document.getElementById('correct_A').checked = true;
                        }
                        if (correctAnswers.includes('B')) {
                            document.getElementById('correct_B').checked = true;
                        }
                        if (correctAnswers.includes('C')) {
                            document.getElementById('correct_C').checked = true;
                        }
                        if (correctAnswers.includes('D')) {
                            document.getElementById('correct_D').checked = true;
                        }
                    }, 0);
                    break;
            }
        }
    </script>
</body>
</html>