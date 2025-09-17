<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header("Location: ../auth/login.php");
    exit();
}
require_once '../config/db.php';
// Set timezone explicitly
date_default_timezone_set('Asia/Kolkata'); // Change to your timezone
// Check if quiz_history table exists, create if not
try {
    $pdo->query("SELECT 1 FROM quiz_history LIMIT 1");
} catch (PDOException $e) {
    // Table doesn't exist, create it
    $query = "CREATE TABLE quiz_history (
        id INT(11) AUTO_INCREMENT PRIMARY KEY,
        quiz_id INT(11) NOT NULL,
        title VARCHAR(255) NOT NULL,
        description TEXT,
        class_id INT(11),
        start_date DATETIME,
        deadline_date DATETIME,
        duration INT(11),
        created_at DATETIME NULL,
        created_by INT(11) NULL,
        updated_at DATETIME NULL,
        updated_by INT(11) NULL,
        changed_at DATETIME NOT NULL,
        changed_by INT(11) NOT NULL,
        changed_type ENUM('create', 'update', 'delete') NOT NULL,
        FOREIGN KEY (quiz_id) REFERENCES quizzes(id) ON DELETE CASCADE
    )";
    $pdo->exec($query);
}
// Check if required columns exist in quizzes table
$requiredColumns = [
    'created_at' => "DATETIME NULL AFTER id",
    'created_by' => "INT(11) NULL AFTER created_at",
    'updated_at' => "DATETIME NULL AFTER created_by",
    'updated_by' => "INT(11) NULL AFTER updated_at"
];
foreach ($requiredColumns as $column => $definition) {
    try {
        $pdo->query("SELECT $column FROM quizzes LIMIT 1");
    } catch (PDOException $e) {
        // Column doesn't exist, add it
        $query = "ALTER TABLE quizzes ADD COLUMN $column $definition";
        $pdo->exec($query);
    }
}
// Get quiz ID from URL
$quiz_id = isset($_GET['id']) ? (int)$_GET['id'] : null;
if (!$quiz_id) {
    $_SESSION['error'] = "Quiz ID is required";
    header("Location: manage_quizzes.php");
    exit();
}
// Verify quiz exists and belongs to an active/upcoming class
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
    
    // Get all active classes for the dropdown
    $stmt = $pdo->query("SELECT id, name, teacher, subject FROM classes WHERE status = 'active' ORDER BY name");
    $classes = $stmt->fetchAll();
    
} catch (PDOException $e) {
    $_SESSION['error'] = "Database error: " . $e->getMessage();
    header("Location: manage_quizzes.php");
    exit();
}
// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $title = trim($_POST['title']);
    $description = trim($_POST['description']);
    $class_id = $_POST['classId'];
    $startDate = $_POST['startDate'];
    $startTime = $_POST['startTime'];
    $deadlineDate = $_POST['deadlineDate'];
    $deadlineTime = $_POST['deadlineTime'];
    $duration = $_POST['duration'];
    
    // Capitalize fields
    $title = ucwords(strtolower($title));
    $description = ucfirst(strtolower($description));
    
    // Validate inputs
    $errors = [];
    
    if (empty($title)) {
        $errors[] = "Quiz title is required";
    }
    
    if (empty($class_id)) {
        $errors[] = "Please select a class";
    }
    
    if (empty($startDate) || empty($startTime)) {
        $errors[] = "Start date and time are required";
    }
    
    if (empty($deadlineDate) || empty($deadlineTime)) {
        $errors[] = "Deadline date and time are required";
    }
    
    if (empty($duration) || $duration <= 0) {
        $errors[] = "Duration must be a positive number";
    }
    
    // Check if deadline is after start date
    $startDateTime = new DateTime($startDate . ' ' . $startTime);
    $deadlineDateTime = new DateTime($deadlineDate . ' ' . $deadlineTime);
    
    if ($deadlineDateTime <= $startDateTime) {
        $errors[] = "Deadline must be after start date and time";
    }
    
    if (empty($errors)) {
        try {
            // Combine date and time
            $startDateTimeStr = $startDate . ' ' . $startTime;
            $deadlineDateTimeStr = $deadlineDate . ' ' . $deadlineTime;
            
            $admin_id = $_SESSION['user_id'];
            $now = date('Y-m-d H:i:s');
            
            // Get current quiz values before update
            $stmt = $pdo->prepare("SELECT * FROM quizzes WHERE id = ?");
            $stmt->execute([$quiz_id]);
            $currentQuiz = $stmt->fetch();
            
            // Save current values to history before update
            $stmt = $pdo->prepare("INSERT INTO quiz_history 
                                  (quiz_id, title, description, class_id, start_date, deadline_date, duration, 
                                  created_at, created_by, updated_at, updated_by, changed_at, changed_by, changed_type)
                                  VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([
                $quiz_id, 
                $currentQuiz['title'], 
                $currentQuiz['description'], 
                $currentQuiz['class_id'], 
                $currentQuiz['start_date'], 
                $currentQuiz['deadline_date'], 
                $currentQuiz['duration'],
                $currentQuiz['created_at'],
                $currentQuiz['created_by'],
                $currentQuiz['updated_at'],
                $currentQuiz['updated_by'],
                $now, // For changed_at
                $admin_id, // For changed_by
                'update' // For changed_type
            ]);
            
            // Update the quiz
            $stmt = $pdo->prepare("UPDATE quizzes SET 
                                  title = ?, 
                                  description = ?, 
                                  class_id = ?, 
                                  start_date = ?, 
                                  deadline_date = ?, 
                                  duration = ?,
                                  updated_at = ?,
                                  updated_by = ?
                                  WHERE id = ?");
            $stmt->execute([$title, $description, $class_id, $startDateTimeStr, $deadlineDateTimeStr, $duration, $now, $admin_id, $quiz_id]);
            
            $_SESSION['success'] = "Quiz updated successfully!";
            header("Location: manage_quizzes.php");
            exit();
        } catch (PDOException $e) {
            $error = "Error updating quiz: " . $e->getMessage();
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
    <title>Edit Quiz - Admin Panel</title>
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
        
        .class-info {
            display: flex;
            justify-content: space-between;
            margin-top: 8px;
            font-size: 13px;
            color: #7f8c8d;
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
            
            .button-group {
                flex-direction: column;
                gap: 10px;
            }
            
            .class-info {
                flex-direction: column;
                gap: 5px;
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
            
            .quiz-schedule {
                padding: 15px;
            }
            
            .quiz-schedule h3 {
                font-size: 14px;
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
                <h1>Edit Quiz</h1>
                <button class="menu-toggle" id="menuToggle">
                    <i class="fas fa-bars"></i>
                </button>
            </div>
            
            <!-- Top Bar -->
            <div class="top-bar">
                <div class="welcome-text">
                    <h1>Edit Quiz</h1>
                    <p>Update quiz details and schedule</p>
                </div>
                <a href="manage_quizzes.php" class="btn-add">
                    <i class="fas fa-list"></i> Manage Quizzes
                </a>
            </div>
            
            <a href="javascript:history.back()" class="btn-back">
                <i class="fas fa-arrow-left"></i> Back
            </a>
            
            <div class="form-container">
                <div class="form-header">
                    <i class="fas fa-edit"></i>
                    <h2>Edit Quiz</h2>
                    <p>Update the quiz information and schedule</p>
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
                
                <form method="post" id="editQuizForm">
                    <div class="form-group">
                        <label for="title">Quiz Title <span class="required">*</span></label>
                        <input type="text" id="title" name="title" value="<?= htmlspecialchars($quiz['title']) ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="description">Description</label>
                        <textarea id="description" name="description"><?= htmlspecialchars($quiz['description']) ?></textarea>
                    </div>
                    
                    <div class="form-group">
                        <label for="classId">Select Class <span class="required">*</span></label>
                        <select id="classId" name="classId" required>
                            <option value="">Select a class</option>
                            <?php foreach ($classes as $class): ?>
                                <option value="<?= $class['id'] ?>" <?= ($class['id'] == $quiz['class_id']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($class['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="class-info">
                            <span id="classTeacher">Teacher: <?= htmlspecialchars($quiz['teacher']) ?></span>
                            <span id="classSubject">Subject: <?= htmlspecialchars($quiz['class_subject']) ?></span>
                        </div>
                    </div>
                    
                    <!-- Quiz Schedule Section -->
                    <div class="quiz-schedule">
                        <h3><i class="fas fa-calendar-alt"></i> Quiz Schedule</h3>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="startDate">Start Date <span class="required">*</span></label>
                                <input type="date" id="startDate" name="startDate" 
                                       value="<?= date('Y-m-d', strtotime($quiz['start_date'])) ?>" required>
                            </div>
                            <div class="form-group">
                                <label for="startTime">Start Time <span class="required">*</span></label>
                                <div class="time-input">
                                    <input type="time" id="startTime" name="startTime" 
                                           value="<?= date('H:i', strtotime($quiz['start_date'])) ?>" required>
                                    <i class="fas fa-clock"></i>
                                </div>
                            </div>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="deadlineDate">Deadline Date <span class="required">*</span></label>
                                <input type="date" id="deadlineDate" name="deadlineDate" 
                                       value="<?= date('Y-m-d', strtotime($quiz['deadline_date'])) ?>" required>
                            </div>
                            <div class="form-group">
                                <label for="deadlineTime">Deadline Time <span class="required">*</span></label>
                                <div class="time-input">
                                    <input type="time" id="deadlineTime" name="deadlineTime" 
                                           value="<?= date('H:i', strtotime($quiz['deadline_date'])) ?>" required>
                                    <i class="fas fa-clock"></i>
                                </div>
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label for="duration">Duration (minutes) <span class="required">*</span></label>
                            <input type="number" id="duration" name="duration" 
                                   value="<?= $quiz['duration'] ?>" placeholder="e.g. 60" min="1" required>
                        </div>
                    </div>
                    
                    <div class="button-group">
                        <a href="javascript:history.back()" class="btn btn-secondary">
                            <i class="fas fa-times"></i> Cancel
                        </a>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save"></i> Update Quiz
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
            
            const classSelect = document.getElementById('classId');
            const classTeacher = document.getElementById('classTeacher');
            const classSubject = document.getElementById('classSubject');
            const titleInput = document.getElementById('title');
            const descriptionInput = document.getElementById('description');
            
            // Store class information
            const classData = <?php echo json_encode($classes); ?>;
            
            // Update class info when selection changes
            classSelect.addEventListener('change', function() {
                const selectedClassId = this.value;
                const selectedClass = classData.find(cls => cls.id == selectedClassId);
                
                if (selectedClass) {
                    classTeacher.textContent = `Teacher: ${selectedClass.teacher}`;
                    classSubject.textContent = `Subject: ${selectedClass.subject}`;
                } else {
                    classTeacher.textContent = 'Teacher: <?= htmlspecialchars($quiz['teacher']) ?>';
                    classSubject.textContent = 'Subject: <?= htmlspecialchars($quiz['class_subject']) ?>';
                }
            });
            
            // Capitalize first letter of each word for title
            titleInput.addEventListener('blur', function() {
                this.value = this.value.replace(/\w\S*/g, function(txt) {
                    return txt.charAt(0).toUpperCase() + txt.substr(1).toLowerCase();
                });
            });
            
            // Capitalize first letter for description
            descriptionInput.addEventListener('blur', function() {
                if (this.value.length > 0) {
                    this.value = this.value.charAt(0).toUpperCase() + this.value.slice(1);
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
            
            // Form validation
            document.getElementById('editQuizForm').addEventListener('submit', function(e) {
                const title = document.getElementById('title').value.trim();
                const classId = document.getElementById('classId').value;
                const startDate = document.getElementById('startDate').value;
                const startTime = document.getElementById('startTime').value;
                const deadlineDate = document.getElementById('deadlineDate').value;
                const deadlineTime = document.getElementById('deadlineTime').value;
                const duration = document.getElementById('duration').value;
                
                let errors = [];
                
                if (!title) {
                    errors.push("Quiz title is required");
                }
                
                if (!classId) {
                    errors.push("Please select a class");
                }
                
                if (!startDate || !startTime) {
                    errors.push("Start date and time are required");
                }
                
                if (!deadlineDate || !deadlineTime) {
                    errors.push("Deadline date and time are required");
                }
                
                if (!duration || duration <= 0) {
                    errors.push("Duration must be a positive number");
                }
                
                // Check if deadline is after start date
                const startDateTime = new Date(startDate + ' ' + startTime);
                const deadlineDateTime = new Date(deadlineDate + ' ' + deadlineTime);
                
                if (deadlineDateTime <= startDateTime) {
                    errors.push("Deadline must be after start date and time");
                }
                
                if (errors.length > 0) {
                    e.preventDefault();
                    alert("Please fix the following errors:\n" + errors.join("\n"));
                }
            });
        });
    </script>
</body>
</html>