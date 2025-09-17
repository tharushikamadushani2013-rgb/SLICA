<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header("Location: ../auth/login.php");
    exit();
}
require_once '../config/db.php';
// Create tables if they don't exist
function initializeDatabase() {
    global $pdo;
    
    // Create quizzes table with new fields
    $query = "CREATE TABLE IF NOT EXISTS quizzes (
        id INT(11) AUTO_INCREMENT PRIMARY KEY,
        title VARCHAR(255) NOT NULL,
        description TEXT,
        class_id INT(11),
        start_date DATETIME,
        deadline_date DATETIME,
        duration INT(11) COMMENT 'Duration in minutes',
        total_marks INT(11) DEFAULT 0,
        created_by INT(11),
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE SET NULL
    )";
    $pdo->exec($query);
    
    // Check if created_by column exists and add it if it doesn't
    try {
        $query = "SELECT created_by FROM quizzes LIMIT 1";
        $pdo->query($query);
    } catch (PDOException $e) {
        // Column doesn't exist, add it
        $query = "ALTER TABLE quizzes ADD COLUMN created_by INT(11) AFTER total_marks";
        $pdo->exec($query);
    }
    
    // Create questions table with type field and answer text
    $query = "CREATE TABLE IF NOT EXISTS questions (
        id INT(11) AUTO_INCREMENT PRIMARY KEY,
        quiz_id INT(11) NOT NULL,
        question_text TEXT NOT NULL,
        question_type ENUM('multiple_choice', 'short_answer', 'long_answer', 'multiple_select') NOT NULL DEFAULT 'multiple_choice',
        option_a VARCHAR(255) DEFAULT NULL,
        option_b VARCHAR(255) DEFAULT NULL,
        option_c VARCHAR(255) DEFAULT NULL,
        option_d VARCHAR(255) DEFAULT NULL,
        correct_answer TEXT NOT NULL,
        marks INT(11) DEFAULT 1,
        FOREIGN KEY (quiz_id) REFERENCES quizzes(id) ON DELETE CASCADE
    )";
    $pdo->exec($query);
}
// Initialize database
initializeDatabase();
// Fetch active classes
$activeClasses = [];
try {
    $stmt = $pdo->query("SELECT id, NAME, teacher, SUBJECT FROM classes WHERE STATUS = 'active' ORDER BY NAME");
    $activeClasses = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    // Handle error - classes table might not exist or have different structure
    $error = "Error fetching classes: " . $e->getMessage();
}
// Process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Get quiz details
    $title = $_POST['quizTitle'] ?? '';
    $description = $_POST['quizDescription'] ?? '';
    $classId = $_POST['classId'] ?? '';
    $startDate = $_POST['startDate'] ?? '';
    $startTime = $_POST['startTime'] ?? '';
    $deadlineDate = $_POST['deadlineDate'] ?? '';
    $deadlineTime = $_POST['deadlineTime'] ?? '';
    $duration = $_POST['duration'] ?? '';
    $createdBy = $_SESSION['user_id']; // Get current admin ID
    
    // Capitalize fields
    $title = ucwords(strtolower(trim($title)));
    $description = ucfirst(strtolower(trim($description)));
    
    // Validate quiz details
    if (empty($title)) {
        $error = "Quiz title is required";
    } elseif (empty($classId)) {
        $error = "Please select a class";
    } elseif (empty($startDate) || empty($startTime)) {
        $error = "Please select quiz start date and time";
    } elseif (empty($deadlineDate) || empty($deadlineTime)) {
        $error = "Please select quiz deadline date and time";
    } elseif (empty($duration) || $duration <= 0) {
        $error = "Please enter a valid duration";
    } else {
        try {
            // Start transaction
            $pdo->beginTransaction();
            
            // Combine date and time
            $startDateTime = $startDate . ' ' . $startTime;
            $deadlineDateTime = $deadlineDate . ' ' . $deadlineTime;
            
            // Insert quiz
            $stmt = $pdo->prepare("INSERT INTO quizzes (title, description, class_id, start_date, deadline_date, duration, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$title, $description, $classId, $startDateTime, $deadlineDateTime, $duration, $createdBy]);
            $quizId = $pdo->lastInsertId();
            
            $totalMarks = 0;
            
            // Process questions
            if (isset($_POST['questions']) && is_array($_POST['questions'])) {
                $questionStmt = $pdo->prepare("INSERT INTO questions 
                    (quiz_id, question_text, question_type, option_a, option_b, option_c, option_d, correct_answer, marks) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                
                foreach ($_POST['questions'] as $question) {
                    $questionText = $question['text'] ?? '';
                    $questionType = $question['type'] ?? 'multiple_choice';
                    $options = $question['options'] ?? [];
                    $correctAnswer = $question['correct_answer'] ?? '';
                    $marks = $question['marks'] ?? 1;
                    
                    // Capitalize question text
                    $questionText = ucfirst(strtolower(trim($questionText)));
                    
                    // Skip if question text is empty
                    if (empty($questionText)) continue;
                    
                    // Validate marks
                    if (!is_numeric($marks) || $marks <= 0) {
                        $marks = 1; // Default to 1 mark if invalid
                    }
                    
                    // Prepare options based on question type
                    $optionA = null;
                    $optionB = null;
                    $optionC = null;
                    $optionD = null;
                    
                    if ($questionType === 'multiple_choice' || $questionType === 'multiple_select') {
                        $optionA = isset($options['A']) ? trim($options['A']) : null;
                        $optionB = isset($options['B']) ? trim($options['B']) : null;
                        $optionC = isset($options['C']) ? trim($options['C']) : null;
                        $optionD = isset($options['D']) ? trim($options['D']) : null;
                        
                        // For multiple select, join selected answers with comma
                        if ($questionType === 'multiple_select' && is_array($correctAnswer)) {
                            $correctAnswer = implode(',', $correctAnswer);
                        } else {
                            $correctAnswer = trim($correctAnswer);
                        }
                    } else {
                        $correctAnswer = trim($correctAnswer);
                    }
                    
                    // Insert question
                    $questionStmt->execute([
                        $quizId,
                        $questionText,
                        $questionType,
                        $optionA,
                        $optionB,
                        $optionC,
                        $optionD,
                        $correctAnswer,
                        $marks
                    ]);
                    
                    $totalMarks += $marks;
                }
            }
            
            // Update total marks
            $stmt = $pdo->prepare("UPDATE quizzes SET total_marks = ? WHERE id = ?");
            $stmt->execute([$totalMarks, $quizId]);
            
            // Commit transaction
            $pdo->commit();
            
            // Redirect to success page
            header("Location: quiz_success.php?id=$quizId");
            exit;
            
        } catch (PDOException $e) {
            // Rollback on error
            $pdo->rollBack();
            $error = "Database error: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quiz Creator - Admin Panel</title>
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
        
        /* Form Container */
        .form-container {
            background: white;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            max-width: 100%;
            margin: 0 auto;
        }
        
        .form-header {
            text-align: center;
            margin-bottom: 25px;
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
        
        .class-info {
            display: flex;
            justify-content: space-between;
            margin-top: 8px;
            font-size: 14px;
            color: #7f8c8d;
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
        
        .remove-btn {
            background: #e74c3c;
            color: white;
            border: none;
            padding: 6px 12px;
            border-radius: 6px;
            cursor: pointer;
            font-size: 14px;
            transition: background 0.3s;
        }
        
        .remove-btn:hover {
            background: #c0392b;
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
            width: 100%;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.3);
        }
        
        .btn-success {
            background: #2ecc71;
            color: white;
            margin-right: 10px;
        }
        
        .btn-success:hover {
            background: #27ae60;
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
        
        .add-question {
            margin-bottom: 20px;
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
        
        .no-classes {
            background: #fff3cd;
            color: #856404;
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
        }
        
        .no-classes i {
            margin-right: 10px;
        }
        
        .quiz-schedule {
            background-color: #f8f9fa;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
        }
        
        .quiz-schedule h3 {
            color: #2c3e50;
            margin-bottom: 15px;
            font-size: 16px;
        }
        
        .time-input {
            position: relative;
        }
        
        .time-input i {
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: #7f8c8d;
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
        @media (max-width: 1024px) {
            .form-container {
                padding: 20px;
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
            
            .top-bar {
                flex-direction: column;
                align-items: flex-start;
                gap: 15px;
            }
            
            .btn-add {
                width: 100%;
                justify-content: center;
            }
            
            .button-group {
                flex-direction: column;
                gap: 10px;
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
            
            .class-info {
                flex-direction: column;
                gap: 5px;
            }
        }
        
        @media (max-width: 480px) {
            .main-content {
                padding: 70px 10px 15px;
            }
            
            .form-container {
                padding: 15px;
            }
            
            .form-header h2 {
                font-size: 18px;
            }
            
            .form-header i {
                font-size: 36px;
            }
            
            .quiz-schedule h3 {
                font-size: 14px;
            }
            
            .question-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 10px;
            }
            
            .question-number {
                font-size: 14px;
            }
            
            .remove-btn {
                font-size: 12px;
                padding: 4px 8px;
            }
            
            .question-type-option label {
                font-size: 12px;
                padding: 8px 12px;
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
                <h1>Quiz Creator</h1>
                <button class="menu-toggle" id="menuToggle">
                    <i class="fas fa-bars"></i>
                </button>
            </div>
            
            <!-- Top Bar -->
            <div class="top-bar">
                <div class="welcome-text">
                    <h1>Create Quiz</h1>
                    <p>Create a new quiz with multiple question types</p>
                </div>
                <a href="manage_quizzes.php" class="btn-add">
                    <i class="fas fa-list"></i> Manage Quizzes
                </a>
            </div>
            
            <div class="form-container">
                <div class="form-header">
                    <i class="fas fa-question-circle"></i>
                    <h2>Quiz Creator</h2>
                    <p>Create a new quiz with multiple question types and scheduling options</p>
                </div>
                
                <?php if (isset($error)): ?>
                    <div class="notification error">
                        <i class="fas fa-exclamation-circle"></i>
                        <span><?php echo htmlspecialchars($error); ?></span>
                    </div>
                <?php endif; ?>
                
                <?php if (empty($activeClasses)): ?>
                    <div class="no-classes">
                        <i class="fas fa-exclamation-triangle"></i>
                        <span>No active classes found. Please create an active class first before creating a quiz.</span>
                    </div>
                <?php endif; ?>
                
                <form id="quizForm" method="post">
                    <div class="form-group">
                        <label for="quizTitle">Quiz Title <span class="required">*</span></label>
                        <input type="text" id="quizTitle" name="quizTitle" placeholder="Enter quiz title" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="quizDescription">Description</label>
                        <textarea id="quizDescription" name="quizDescription" placeholder="Enter quiz description"></textarea>
                    </div>
                    
                    <div class="form-group">
                        <label for="classId">Select Class <span class="required">*</span></label>
                        <select id="classId" name="classId" required>
                            <option value="">Select a class</option>
                            <?php foreach ($activeClasses as $class): ?>
                                <option value="<?php echo $class['id']; ?>">
                                    <?php echo htmlspecialchars($class['NAME']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="class-info">
                            <span id="classTeacher"></span>
                            <span id="classSubject"></span>
                        </div>
                    </div>
                    
                    <!-- Quiz Schedule Section -->
                    <div class="quiz-schedule">
                        <h3><i class="fas fa-calendar-alt"></i> Quiz Schedule</h3>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="startDate">Start Date <span class="required">*</span></label>
                                <input type="date" id="startDate" name="startDate" required>
                            </div>
                            <div class="form-group">
                                <label for="startTime">Start Time <span class="required">*</span></label>
                                <div class="time-input">
                                    <input type="time" id="startTime" name="startTime" required>
                                    <i class="fas fa-clock"></i>
                                </div>
                            </div>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="deadlineDate">Deadline Date <span class="required">*</span></label>
                                <input type="date" id="deadlineDate" name="deadlineDate" required>
                            </div>
                            <div class="form-group">
                                <label for="deadlineTime">Deadline Time <span class="required">*</span></label>
                                <div class="time-input">
                                    <input type="time" id="deadlineTime" name="deadlineTime" required>
                                    <i class="fas fa-clock"></i>
                                </div>
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label for="duration">Duration (minutes) <span class="required">*</span></label>
                            <input type="number" id="duration" name="duration" placeholder="e.g. 60" min="1" required>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>Questions <span class="required">*</span></label>
                        <div id="questionsContainer">
                            <!-- Questions will be added here dynamically -->
                        </div>
                        
                        <button type="button" id="addQuestionBtn" class="btn btn-success add-question">
                            <i class="fas fa-plus"></i> Add Question
                        </button>
                    </div>
                    
                    <div class="button-group">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save"></i> Create Quiz
                        </button>
                    </div>
                </form>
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
            
            const questionsContainer = document.getElementById('questionsContainer');
            const addQuestionBtn = document.getElementById('addQuestionBtn');
            const quizForm = document.getElementById('quizForm');
            const classSelect = document.getElementById('classId');
            const classTeacher = document.getElementById('classTeacher');
            const classSubject = document.getElementById('classSubject');
            
            // Store class information
            const classData = <?php echo json_encode($activeClasses); ?>;
            
            // Update class info when selection changes
            classSelect.addEventListener('change', function() {
                const selectedClassId = this.value;
                const selectedClass = classData.find(cls => cls.id == selectedClassId);
                
                if (selectedClass) {
                    classTeacher.textContent = `Teacher: ${selectedClass.teacher}`;
                    classSubject.textContent = `Subject: ${selectedClass.SUBJECT}`;
                } else {
                    classTeacher.textContent = '';
                    classSubject.textContent = '';
                }
            });
            
            // Set minimum date to today
            const today = new Date().toISOString().split('T')[0];
            document.getElementById('startDate').setAttribute('min', today);
            document.getElementById('deadlineDate').setAttribute('min', today);
            
            // Update deadline date minimum when start date changes
            document.getElementById('startDate').addEventListener('change', function() {
                document.getElementById('deadlineDate').setAttribute('min', this.value);
            });
            
            // Capitalize first letter of each word for quiz title
            document.getElementById('quizTitle').addEventListener('blur', function() {
                this.value = this.value.replace(/\w\S*/g, function(txt) {
                    return txt.charAt(0).toUpperCase() + txt.substr(1).toLowerCase();
                });
            });
            
            // Capitalize first letter for description
            document.getElementById('quizDescription').addEventListener('blur', function() {
                if (this.value.length > 0) {
                    this.value = this.value.charAt(0).toUpperCase() + this.value.slice(1);
                }
            });
            
            let questionCount = 0;
            
            // Add initial question
            addQuestion();
            
            // Add question button click
            addQuestionBtn.addEventListener('click', function() {
                addQuestion();
            });
            
            // Form submission
            quizForm.addEventListener('submit', function(e) {
                if (!validateQuiz()) {
                    e.preventDefault();
                }
            });
            
            function addQuestion() {
                const index = questionCount;
                questionCount++;
                
                const questionDiv = document.createElement('div');
                questionDiv.className = 'question-container';
                questionDiv.dataset.questionId = index;
                
                questionDiv.innerHTML = `
                    <div class="question-header">
                        <div class="question-number">Question ${questionCount}</div>
                        ${questionCount > 1 ? '<button type="button" class="remove-btn"><i class="fas fa-trash"></i></button>' : ''}
                    </div>
                    
                    <div class="form-group">
                        <label>Question Text <span class="required">*</span></label>
                        <input type="text" name="questions[${index}][text]" placeholder="Enter your question" required>
                    </div>
                    
                    <div class="question-type-container">
                        <label class="question-type-label">Question Type <span class="required">*</span></label>
                        <div class="question-type-options">
                            <div class="question-type-option">
                                <input type="radio" id="type_multiple_${index}" name="questions[${index}][type]" value="multiple_choice" checked>
                                <label for="type_multiple_${index}">Multiple Choice</label>
                            </div>
                            <div class="question-type-option">
                                <input type="radio" id="type_short_${index}" name="questions[${index}][type]" value="short_answer">
                                <label for="type_short_${index}">Short Answer</label>
                            </div>
                            <div class="question-type-option">
                                <input type="radio" id="type_long_${index}" name="questions[${index}][type]" value="long_answer">
                                <label for="type_long_${index}">Long Answer</label>
                            </div>
                            <div class="question-type-option">
                                <input type="radio" id="type_select_${index}" name="questions[${index}][type]" value="multiple_select">
                                <label for="type_select_${index}">Multiple Select</label>
                            </div>
                        </div>
                    </div>
                    
                    <div class="options-container" id="options_${index}">
                        <!-- Options will be dynamically added based on question type -->
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Marks <span class="required">*</span></label>
                            <input type="number" class="marks-input" name="questions[${index}][marks]" placeholder="1" min="1" value="1" required>
                        </div>
                    </div>
                `;
                
                questionsContainer.appendChild(questionDiv);
                
                // Add remove functionality if not the first question
                if (questionCount > 1) {
                    const removeBtn = questionDiv.querySelector('.remove-btn');
                    removeBtn.addEventListener('click', function() {
                        questionDiv.remove();
                        questionCount--;
                        updateQuestionNumbers();
                    });
                }
                
                // Add event listeners for question type change
                const typeInputs = questionDiv.querySelectorAll('input[name^="questions"][name$="[type]"]');
                typeInputs.forEach(input => {
                    input.addEventListener('change', function() {
                        updateQuestionOptions(index, this.value);
                    });
                });
                
                // Add capitalization for question text
                const questionTextInput = questionDiv.querySelector('input[name*="[text]"]');
                questionTextInput.addEventListener('blur', function() {
                    this.value = this.value.replace(/\w\S*/g, function(txt) {
                        return txt.charAt(0).toUpperCase() + txt.substr(1).toLowerCase();
                    });
                });
                
                // Initialize with multiple choice options
                updateQuestionOptions(index, 'multiple_choice');
            }
            
            function updateQuestionOptions(index, type) {
                const optionsContainer = document.getElementById(`options_${index}`);
                
                switch(type) {
                    case 'multiple_choice':
                        optionsContainer.innerHTML = `
                            <label>Answer Options <span class="required">*</span></label>
                            
                            <div class="option-row">
                                <div class="option-label">A.</div>
                                <input type="text" class="option-input" name="questions[${index}][options][A]" placeholder="Option A" required>
                            </div>
                            
                            <div class="option-row">
                                <div class="option-label">B.</div>
                                <input type="text" class="option-input" name="questions[${index}][options][B]" placeholder="Option B" required>
                            </div>
                            
                            <div class="option-row">
                                <div class="option-label">C.</div>
                                <input type="text" class="option-input" name="questions[${index}][options][C]" placeholder="Option C" required>
                            </div>
                            
                            <div class="option-row">
                                <div class="option-label">D.</div>
                                <input type="text" class="option-input" name="questions[${index}][options][D]" placeholder="Option D" required>
                            </div>
                            
                            <div class="form-group">
                                <label>Correct Answer <span class="required">*</span></label>
                                <select name="questions[${index}][correct_answer]" required>
                                    <option value="">Select correct answer</option>
                                    <option value="A">A</option>
                                    <option value="B">B</option>
                                    <option value="C">C</option>
                                    <option value="D">D</option>
                                </select>
                            </div>
                        `;
                        break;
                        
                    case 'short_answer':
                        optionsContainer.innerHTML = `
                            <div class="form-group">
                                <label>Correct Answer <span class="required">*</span></label>
                                <input type="text" name="questions[${index}][correct_answer]" placeholder="Enter the correct answer" required>
                            </div>
                        `;
                        break;
                        
                    case 'long_answer':
                        optionsContainer.innerHTML = `
                            <div class="form-group">
                                <label>Correct Answer <span class="required">*</span></label>
                                <textarea name="questions[${index}][correct_answer]" placeholder="Enter the detailed correct answer" required></textarea>
                            </div>
                        `;
                        break;
                        
                    case 'multiple_select':
                        optionsContainer.innerHTML = `
                            <label>Answer Options <span class="required">*</span></label>
                            
                            <div class="option-row">
                                <div class="option-label">A.</div>
                                <input type="text" class="option-input" name="questions[${index}][options][A]" placeholder="Option A" required>
                            </div>
                            
                            <div class="option-row">
                                <div class="option-label">B.</div>
                                <input type="text" class="option-input" name="questions[${index}][options][B]" placeholder="Option B" required>
                            </div>
                            
                            <div class="option-row">
                                <div class="option-label">C.</div>
                                <input type="text" class="option-input" name="questions[${index}][options][C]" placeholder="Option C" required>
                            </div>
                            
                            <div class="option-row">
                                <div class="option-label">D.</div>
                                <input type="text" class="option-input" name="questions[${index}][options][D]" placeholder="Option D" required>
                            </div>
                            
                            <div class="form-group">
                                <label>Correct Answers (select all that apply) <span class="required">*</span></label>
                                <div class="checkbox-group">
                                    <div class="checkbox-item">
                                        <input type="checkbox" id="correct_${index}_A" name="questions[${index}][correct_answer][]" value="A">
                                        <label for="correct_${index}_A">Option A</label>
                                    </div>
                                    <div class="checkbox-item">
                                        <input type="checkbox" id="correct_${index}_B" name="questions[${index}][correct_answer][]" value="B">
                                        <label for="correct_${index}_B">Option B</label>
                                    </div>
                                    <div class="checkbox-item">
                                        <input type="checkbox" id="correct_${index}_C" name="questions[${index}][correct_answer][]" value="C">
                                        <label for="correct_${index}_C">Option C</label>
                                    </div>
                                    <div class="checkbox-item">
                                        <input type="checkbox" id="correct_${index}_D" name="questions[${index}][correct_answer][]" value="D">
                                        <label for="correct_${index}_D">Option D</label>
                                    </div>
                                </div>
                            </div>
                        `;
                        break;
                }
                
                // Add capitalization for option inputs
                const optionInputs = optionsContainer.querySelectorAll('input[type="text"]');
                optionInputs.forEach(input => {
                    input.addEventListener('blur', function() {
                        if (this.value.length > 0) {
                            this.value = this.value.charAt(0).toUpperCase() + this.value.slice(1);
                        }
                    });
                });
            }
            
            function updateQuestionNumbers() {
                const questions = questionsContainer.querySelectorAll('.question-container');
                questions.forEach((question, index) => {
                    const questionNumber = question.querySelector('.question-number');
                    questionNumber.textContent = `Question ${index + 1}`;
                });
            }
            
            function validateQuiz() {
                const title = document.getElementById('quizTitle').value.trim();
                const classId = document.getElementById('classId').value;
                const startDate = document.getElementById('startDate').value;
                const startTime = document.getElementById('startTime').value;
                const deadlineDate = document.getElementById('deadlineDate').value;
                const deadlineTime = document.getElementById('deadlineTime').value;
                const duration = document.getElementById('duration').value;
                
                if (!title) {
                    showNotification('Please enter a quiz title', 'error');
                    return false;
                }
                
                if (!classId) {
                    showNotification('Please select a class', 'error');
                    return false;
                }
                
                if (!startDate || !startTime) {
                    showNotification('Please select quiz start date and time', 'error');
                    return false;
                }
                
                if (!deadlineDate || !deadlineTime) {
                    showNotification('Please select quiz deadline date and time', 'error');
                    return false;
                }
                
                if (!duration || duration <= 0) {
                    showNotification('Please enter a valid duration', 'error');
                    return false;
                }
                
                // Check if deadline is after start date
                const startDateTime = new Date(`${startDate} ${startTime}`);
                const deadlineDateTime = new Date(`${deadlineDate} ${deadlineTime}`);
                
                if (deadlineDateTime <= startDateTime) {
                    showNotification('Deadline must be after start date and time', 'error');
                    return false;
                }
                
                const questions = questionsContainer.querySelectorAll('.question-container');
                if (questions.length === 0) {
                    showNotification('Please add at least one question', 'error');
                    return false;
                }
                
                for (let question of questions) {
                    const questionText = question.querySelector('input[name*="[text]"]').value.trim();
                    
                    if (!questionText) {
                        showNotification('Please fill in all question texts', 'error');
                        return false;
                    }
                    
                    const questionType = question.querySelector('input[name*="[type]"]:checked').value;
                    
                    if (questionType === 'multiple_choice' || questionType === 'multiple_select') {
                        const options = question.querySelectorAll('input[name*="[options]"]');
                        for (let option of options) {
                            if (!option.value.trim()) {
                                showNotification('Please fill in all answer options', 'error');
                                return false;
                            }
                        }
                    }
                    
                    // Validate correct answer based on question type
                    if (questionType === 'multiple_choice') {
                        const correctAnswer = question.querySelector('select[name*="[correct_answer]"]').value;
                        if (!correctAnswer) {
                            showNotification('Please select a correct answer for each multiple choice question', 'error');
                            return false;
                        }
                    } else if (questionType === 'multiple_select') {
                        const correctAnswers = question.querySelectorAll('input[name*="[correct_answer][]"]:checked');
                        if (correctAnswers.length === 0) {
                            showNotification('Please select at least one correct answer for each multiple select question', 'error');
                            return false;
                        }
                    } else {
                        const correctAnswer = question.querySelector('input[name*="[correct_answer]"], textarea[name*="[correct_answer]"]').value.trim();
                        if (!correctAnswer) {
                            showNotification('Please provide a correct answer for each question', 'error');
                            return false;
                        }
                    }
                    
                    const marks = question.querySelector('input[name*="[marks]"]').value;
                    if (!marks || marks <= 0) {
                        showNotification('Please enter valid marks for each question', 'error');
                        return false;
                    }
                }
                
                return true;
            }
            
            function showNotification(message, type) {
                const notification = document.createElement('div');
                notification.className = `notification ${type}`;
                notification.innerHTML = `
                    <i class="fas fa-${type === 'success' ? 'check-circle' : 'exclamation-circle'}"></i>
                    <span>${message}</span>
                `;
                
                const container = document.querySelector('.form-container');
                container.insertBefore(notification, container.firstChild);
                
                setTimeout(() => {
                    notification.remove();
                }, 5000);
            }
        });
    </script>
</body>
</html>