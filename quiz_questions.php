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
// Handle delete question
if (isset($_GET['delete_question']) && is_numeric($_GET['delete_question'])) {
    $question_id = $_GET['delete_question'];
    
    try {
        $stmt = $pdo->prepare("DELETE FROM questions WHERE id = ? AND quiz_id = ?");
        $stmt->execute([$question_id, $quiz_id]);
        
        // Recalculate total marks
        $stmt = $pdo->prepare("SELECT SUM(marks) as total_marks FROM questions WHERE quiz_id = ?");
        $stmt->execute([$quiz_id]);
        $result = $stmt->fetch();
        $total_marks = $result['total_marks'] ?: 0;
        
        $stmt = $pdo->prepare("UPDATE quizzes SET total_marks = ? WHERE id = ?");
        $stmt->execute([$total_marks, $quiz_id]);
        
        $_SESSION['success'] = "Question deleted successfully!";
        header("Location: quiz_questions.php?id=" . $quiz_id);
        exit();
    } catch (PDOException $e) {
        $error = "Error deleting question: " . $e->getMessage();
    }
}
// Handle bulk delete
if (isset($_POST['bulk_delete']) && isset($_POST['selected_questions']) && !empty($_POST['selected_questions'])) {
    $question_ids = $_POST['selected_questions'];
    
    try {
        $placeholders = implode(',', array_fill(0, count($question_ids), '?'));
        
        $stmt = $pdo->prepare("DELETE FROM questions WHERE id IN ($placeholders) AND quiz_id = ?");
        array_push($question_ids, $quiz_id);
        $stmt->execute($question_ids);
        
        // Recalculate total marks
        $stmt = $pdo->prepare("SELECT SUM(marks) as total_marks FROM questions WHERE quiz_id = ?");
        $stmt->execute([$quiz_id]);
        $result = $stmt->fetch();
        $total_marks = $result['total_marks'] ?: 0;
        
        $stmt = $pdo->prepare("UPDATE quizzes SET total_marks = ? WHERE id = ?");
        $stmt->execute([$total_marks, $quiz_id]);
        
        $_SESSION['success'] = count($question_ids) . " questions deleted successfully!";
        header("Location: quiz_questions.php?id=" . $quiz_id);
        exit();
    } catch (PDOException $e) {
        $error = "Error deleting questions: " . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Questions - Admin Panel</title>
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
        
        /* Content Container */
        .content-container {
            background: white;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            width: 100%;
        }
        
        /* Quiz Info */
        .quiz-info {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 25px;
            border-left: 4px solid #667eea;
        }
        
        .quiz-info h2 {
            color: #2c3e50;
            margin-bottom: 15px;
            font-size: 20px;
        }
        
        .quiz-meta {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 15px;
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
        
        /* Questions Section */
        .questions-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            border-bottom: 1px solid #eee;
            padding-bottom: 15px;
        }
        
        .questions-header h3 {
            font-size: 18px;
            color: #333;
        }
        
        /* Bulk Actions */
        .bulk-actions {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
        }
        
        .bulk-actions-left {
            display: flex;
            align-items: center;
            gap: 15px;
        }
        
        .select-all-container {
            display: flex;
            align-items: center;
        }
        
        .select-all-container input {
            margin-right: 8px;
        }
        
        .btn-bulk-delete {
            padding: 8px 15px;
            background: #ff6b6b;
            color: white;
            border: none;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            display: none;
        }
        
        .btn-bulk-delete:hover {
            background: #ff5252;
        }
        
        .btn-bulk-delete.show {
            display: inline-block;
        }
        
        .results-info {
            color: #666;
            font-size: 14px;
        }
        
        /* Question Item */
        .question-item {
            padding: 20px;
            border: 1px solid #e0e0e0;
            border-radius: 10px;
            margin-bottom: 15px;
            transition: all 0.3s ease;
            position: relative;
        }
        
        .question-item:hover {
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
        }
        
        .question-checkbox {
            position: absolute;
            top: 20px;
            left: 20px;
        }
        
        .question-content {
            margin-left: 30px;
        }
        
        .question-header {
            display: flex;
            justify-content: space-between;
            align-items: start;
            margin-bottom: 15px;
        }
        
        .question-title {
            font-size: 16px;
            font-weight: 600;
            color: #333;
            margin-bottom: 5px;
            line-height: 1.4;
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
        
        .question-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 15px;
        }
        
        .meta-item {
            display: flex;
            align-items: center;
            font-size: 14px;
            color: #666;
        }
        
        .meta-item i {
            margin-right: 5px;
            color: #667eea;
        }
        
        .question-actions {
            display: flex;
            gap: 10px;
        }
        
        .btn-edit, .btn-delete {
            padding: 6px 12px;
            border: none;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
        }
        
        .btn-edit {
            background: #ffc107;
            color: black;
        }
        
        .btn-edit:hover {
            background: #ffc107;
        }
        
        .btn-delete {
            background: #ff6b6b;
            color: white;
        }
        
        .btn-delete:hover {
            background: #ff5252;
        }
        
        /* Options Display */
        .options-display {
            margin-top: 10px;
            padding: 10px;
            background: #f8f9fa;
            border-radius: 6px;
        }
        
        .options-display h4 {
            font-size: 14px;
            color: #555;
            margin-bottom: 8px;
        }
        
        .option-item {
            display: flex;
            align-items: center;
            margin-bottom: 5px;
            font-size: 14px;
        }
        
        .option-label {
            font-weight: 600;
            margin-right: 10px;
            color: #7f8c8d;
            min-width: 20px;
        }
        
        .option-text {
            flex: 1;
        }
        
        .correct {
            color: #27ae60;
            font-weight: 600;
        }
        
        .correct-answer {
            margin-top: 10px;
            padding: 10px;
            background: #e8f5e9;
            border-radius: 6px;
            font-size: 14px;
        }
        
        .correct-answer strong {
            color: #2e7d32;
        }
        
        /* Empty State */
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
        
        /* Notification */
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
            
            .content-container {
                padding: 20px;
            }
            
            .quiz-meta {
                grid-template-columns: 1fr;
            }
            
            .class-details {
                flex-direction: column;
                gap: 10px;
            }
            
            .bulk-actions {
                flex-direction: column;
                align-items: flex-start;
                gap: 10px;
            }
            
            .question-header {
                flex-direction: column;
                gap: 10px;
            }
            
            .question-actions {
                width: 100%;
                justify-content: flex-end;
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
            
            .content-container {
                padding: 15px;
            }
            
            .quiz-info {
                padding: 15px;
            }
            
            .quiz-info h2 {
                font-size: 18px;
            }
            
            .questions-header h3 {
                font-size: 16px;
            }
            
            .btn-add {
                padding: 8px 15px;
                font-size: 13px;
            }
            
            .question-item {
                padding: 15px;
            }
            
            .question-checkbox {
                top: 15px;
                left: 15px;
            }
            
            .question-content {
                margin-left: 25px;
            }
            
            .question-title {
                font-size: 15px;
            }
            
            .question-type {
                font-size: 10px;
                padding: 3px 8px;
            }
            
            .meta-item {
                font-size: 13px;
            }
            
            .btn-edit, .btn-delete {
                padding: 5px 10px;
                font-size: 11px;
            }
            
            .options-display {
                padding: 8px;
            }
            
            .options-display h4 {
                font-size: 13px;
            }
            
            .option-item {
                font-size: 13px;
            }
            
            .correct-answer {
                padding: 8px;
                font-size: 13px;
            }
            
            .notification {
                padding: 10px 15px;
                font-size: 13px;
            }
            
            .empty-state i {
                font-size: 48px;
            }
            
            .empty-state h3 {
                font-size: 16px;
            }
            
            .empty-state p {
                font-size: 14px;
            }
            
            .empty-state .btn-add {
                padding: 8px 15px;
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
                <h1>Manage Questions</h1>
                <button class="menu-toggle" id="menuToggle">
                    <i class="fas fa-bars"></i>
                </button>
            </div>
            
            <!-- Top Bar -->
            <div class="top-bar">
                <div class="welcome-text">
                    <h1>Manage Questions</h1>
                    <p>View and manage questions for this quiz</p>
                </div>
                <a href="manage_quizzes.php" class="btn-add">
                    <i class="fas fa-list"></i> All Quizzes
                </a>
            </div>
            
            <div class="content-container">
                <!-- Quiz Information -->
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
                
                <!-- Questions Section -->
                <div class="questions-header">
                    <h3>Quiz Questions</h3>
                    <a href="create_quiz.php?edit=<?= $quiz_id ?>" class="btn-add">
                        <i class="fas fa-plus"></i> Add Question
                    </a>
                </div>
                
                <?php if (empty($questions)): ?>
                    <div class="empty-state">
                        <i class="fas fa-question-circle"></i>
                        <h3>No Questions Found</h3>
                        <p>This quiz doesn't have any questions yet.</p>
                        <a href="create_quiz.php?edit=<?= $quiz_id ?>" class="btn-add">
                            <i class="fas fa-plus"></i> Add Your First Question
                        </a>
                    </div>
                <?php else: ?>
                    <!-- Bulk Actions -->
                    <form method="POST" id="bulkForm">
                        <div class="bulk-actions">
                            <div class="bulk-actions-left">
                                <div class="select-all-container">
                                    <input type="checkbox" id="selectAll">
                                    <label for="selectAll">Select All</label>
                                </div>
                                <button type="submit" name="bulk_delete" class="btn-bulk-delete" id="bulkDeleteBtn">
                                    <i class="fas fa-trash"></i> Delete Selected
                                </button>
                            </div>
                            <div class="results-info">
                                Showing <?= count($questions) ?> questions
                            </div>
                        </div>
                        
                        <?php foreach ($questions as $question): ?>
                            <div class="question-item">
                                <input type="checkbox" name="selected_questions[]" value="<?= $question['id'] ?>" class="question-checkbox">
                                <div class="question-content">
                                    <div class="question-header">
                                        <div>
                                            <div class="question-title">
                                                <?= htmlspecialchars($question['question_text']) ?>
                                                <span class="question-type"><?= ucwords(str_replace('_', ' ', $question['question_type'])) ?></span>
                                            </div>
                                        </div>
                                        <div class="question-actions">
                                            <a href="edit_question.php?id=<?= $question['id'] ?>" class="btn-edit">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                            <a href="quiz_questions.php?id=<?= $quiz_id ?>&delete_question=<?= $question['id'] ?>" class="btn-delete" onclick="return confirm('Are you sure you want to delete this question?')">
                                                <i class="fas fa-trash"></i>
                                            </a>
                                        </div>
                                    </div>
                                    
                                    <div class="question-meta">
                                        <div class="meta-item">
                                            <i class="fas fa-star"></i>
                                            <span><?= $question['marks'] ?> marks</span>
                                        </div>
                                    </div>
                                    
                                    <!-- Display options for multiple choice and multiple select -->
                                    <?php if ($question['question_type'] == 'multiple_choice' || $question['question_type'] == 'multiple_select'): ?>
                                        <div class="options-display">
                                            <h4>Answer Options:</h4>
                                            <?php if ($question['option_a']): ?>
                                                <div class="option-item">
                                                    <span class="option-label">A.</span>
                                                    <span class="option-text <?= (strpos($question['correct_answer'], 'A') !== false) ? 'correct' : '' ?>">
                                                        <?= htmlspecialchars($question['option_a']) ?>
                                                    </span>
                                                </div>
                                            <?php endif; ?>
                                            
                                            <?php if ($question['option_b']): ?>
                                                <div class="option-item">
                                                    <span class="option-label">B.</span>
                                                    <span class="option-text <?= (strpos($question['correct_answer'], 'B') !== false) ? 'correct' : '' ?>">
                                                        <?= htmlspecialchars($question['option_b']) ?>
                                                    </span>
                                                </div>
                                            <?php endif; ?>
                                            
                                            <?php if ($question['option_c']): ?>
                                                <div class="option-item">
                                                    <span class="option-label">C.</span>
                                                    <span class="option-text <?= (strpos($question['correct_answer'], 'C') !== false) ? 'correct' : '' ?>">
                                                        <?= htmlspecialchars($question['option_c']) ?>
                                                    </span>
                                                </div>
                                            <?php endif; ?>
                                            
                                            <?php if ($question['option_d']): ?>
                                                <div class="option-item">
                                                    <span class="option-label">D.</span>
                                                    <span class="option-text <?= (strpos($question['correct_answer'], 'D') !== false) ? 'correct' : '' ?>">
                                                        <?= htmlspecialchars($question['option_d']) ?>
                                                    </span>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <!-- Display correct answer for text-based questions -->
                                    <?php if ($question['question_type'] == 'short_answer' || $question['question_type'] == 'long_answer'): ?>
                                        <div class="correct-answer">
                                            <strong>Correct Answer:</strong> <?= nl2br(htmlspecialchars($question['correct_answer'])) ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </form>
                <?php endif; ?>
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
            
            const selectAllCheckbox = document.getElementById('selectAll');
            const questionCheckboxes = document.querySelectorAll('.question-checkbox');
            const bulkDeleteBtn = document.getElementById('bulkDeleteBtn');
            const bulkForm = document.getElementById('bulkForm');
            
            // Select all functionality
            if (selectAllCheckbox) {
                selectAllCheckbox.addEventListener('change', function() {
                    questionCheckboxes.forEach(checkbox => {
                        checkbox.checked = this.checked;
                    });
                    updateBulkDeleteButton();
                });
            }
            
            questionCheckboxes.forEach(checkbox => {
                checkbox.addEventListener('change', updateBulkDeleteButton);
            });
            
            function updateBulkDeleteButton() {
                const checkedBoxes = document.querySelectorAll('.question-checkbox:checked');
                if (checkedBoxes.length > 0) {
                    bulkDeleteBtn.classList.add('show');
                } else {
                    bulkDeleteBtn.classList.remove('show');
                }
            }
            
            // Bulk delete confirmation
            if (bulkForm) {
                bulkForm.addEventListener('submit', function(e) {
                    const checkedBoxes = document.querySelectorAll('.question-checkbox:checked');
                    if (checkedBoxes.length === 0) {
                        e.preventDefault();
                        alert('Please select at least one question to delete');
                        return;
                    }
                    
                    if (!confirm(`Are you sure you want to delete ${checkedBoxes.length} selected question(s)?`)) {
                        e.preventDefault();
                    }
                });
            }
        });
    </script>
</body>
</html>