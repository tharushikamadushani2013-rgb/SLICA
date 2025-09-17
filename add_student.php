<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header("Location: ../auth/login.php");
    exit();
}
require_once '../config/db.php';
// Check if image_path column exists, if not add it
try {
    $stmt = $pdo->query("SHOW COLUMNS FROM students LIKE 'image_path'");
    if ($stmt->rowCount() == 0) {
        $pdo->exec("ALTER TABLE students ADD COLUMN image_path VARCHAR(255) DEFAULT NULL");
    }
} catch (PDOException $e) {
    // Handle error if needed
    error_log("Error adding image_path column: " . $e->getMessage());
}
// Check if nic column exists, if not add it
try {
    $stmt = $pdo->query("SHOW COLUMNS FROM students LIKE 'nic'");
    if ($stmt->rowCount() == 0) {
        $pdo->exec("ALTER TABLE students ADD COLUMN nic VARCHAR(20) DEFAULT NULL");
    }
} catch (PDOException $e) {
    // Handle error if needed
    error_log("Error adding nic column: " . $e->getMessage());
}
// Check if created_by column exists, if not add it
try {
    $stmt = $pdo->query("SHOW COLUMNS FROM students LIKE 'created_by'");
    if ($stmt->rowCount() == 0) {
        $pdo->exec("ALTER TABLE students ADD COLUMN created_by INT(11) DEFAULT NULL");
    }
} catch (PDOException $e) {
    // Handle error if needed
    error_log("Error adding created_by column: " . $e->getMessage());
}
// Function to generate unique student number
function generateStudentNumber($pdo) {
    $year = date('y'); // Get last two digits of current year
    $prefix = 'STU';
    
    // Find the highest existing student number for this year
    $stmt = $pdo->prepare("SELECT student_number FROM students WHERE student_number LIKE ? ORDER BY student_number DESC LIMIT 1");
    $stmt->execute(["{$prefix}%/{$year}"]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($result) {
        // Extract the numeric part and increment
        preg_match("/{$prefix}(\d+)\/{$year}/", $result['student_number'], $matches);
        $nextNumber = intval($matches[1]) + 1;
    } else {
        // First student for this year
        $nextNumber = 1;
    }
    
    // Format with leading zeros
    return $prefix . str_pad($nextNumber, 3, '0', STR_PAD_LEFT) . '/' . $year;
}
// Function to capitalize each word in a string
function capitalizeWords($string) {
    return ucwords(strtolower($string));
}
// Function to capitalize first letter of a string
function capitalizeFirst($string) {
    return ucfirst(strtolower($string));
}
// Function to handle image upload
function uploadImage($file, $student_number) {
    $target_dir = "../uploads/students/";
    
    // Create directory if it doesn't exist
    if (!file_exists($target_dir)) {
        mkdir($target_dir, 0777, true);
    }
    
    // Clean student number to use as filename (remove slashes)
    $clean_student_number = str_replace('/', '_', $student_number);
    $file_extension = pathinfo($file["name"], PATHINFO_EXTENSION);
    $new_filename = $clean_student_number . "." . $file_extension;
    $target_file = $target_dir . $new_filename;
    
    // Check if image file is a actual image or fake image
    $check = getimagesize($file["tmp_name"]);
    if ($check === false) {
        return ["success" => false, "message" => "File is not an image."];
    }
    
    // Check file size (5MB limit)
    if ($file["size"] > 5000000) {
        return ["success" => false, "message" => "Sorry, your file is too large."];
    }
    
    // Allow certain file formats
    $allowed_extensions = ["jpg", "jpeg", "png", "gif"];
    if (!in_array(strtolower($file_extension), $allowed_extensions)) {
        return ["success" => false, "message" => "Sorry, only JPG, JPEG, PNG & GIF files are allowed."];
    }
    
    // If everything is ok, try to upload file
    if (move_uploaded_file($file["tmp_name"], $target_file)) {
        return ["success" => true, "message" => "The file " . basename($file["name"]) . " has been uploaded.", "file_path" => $new_filename];
    } else {
        return ["success" => false, "message" => "Sorry, there was an error uploading your file."];
    }
}
// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Initialize errors array
    $errors = [];
    $image_filename = null;
    
    // Validate required fields
    $required_fields = ['first_name', 'last_name', 'email', 'username', 'password', 'nic'];
    foreach ($required_fields as $field) {
        if (empty($_POST[$field])) {
            $errors[$field] = ucfirst(str_replace('_', ' ', $field)) . " is required";
        }
    }
    
    // Validate first name
    if (!empty($_POST['first_name'])) {
        if (!preg_match("/^[a-zA-Z ]{2,30}$/", $_POST['first_name'])) {
            $errors['first_name'] = "First name should contain only letters and spaces (2-30 characters)";
        } else {
            // Capitalize each word
            $_POST['first_name'] = capitalizeWords($_POST['first_name']);
        }
    }
    
    // Validate last name
    if (!empty($_POST['last_name'])) {
        if (!preg_match("/^[a-zA-Z ]{2,30}$/", $_POST['last_name'])) {
            $errors['last_name'] = "Last name should contain only letters and spaces (2-30 characters)";
        } else {
            // Capitalize each word
            $_POST['last_name'] = capitalizeWords($_POST['last_name']);
        }
    }
    
    // Validate email
    if (!empty($_POST['email'])) {
        if (!filter_var($_POST['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = "Please enter a valid email address";
        } else {
            // Check if email already exists
            $stmt = $pdo->prepare("SELECT * FROM students WHERE email = ?");
            $stmt->execute([$_POST['email']]);
            if ($stmt->fetch()) {
                $errors['email'] = "Email address already in use";
            }
        }
    }
    
    // Validate NIC
    if (!empty($_POST['nic'])) {
        // Basic NIC validation - adjust regex according to your country's NIC format
        if (!preg_match("/^[0-9]{9}[vVxX]$|^[0-9]{12}$/", $_POST['nic'])) {
            $errors['nic'] = "Please enter a valid NIC number (old format: 9 digits + v/V/x/X or new format: 12 digits)";
        } else {
            // Check if NIC already exists
            $stmt = $pdo->prepare("SELECT * FROM students WHERE nic = ?");
            $stmt->execute([$_POST['nic']]);
            if ($stmt->fetch()) {
                $errors['nic'] = "NIC number already in use";
            }
        }
    }
    
    // Validate phone number (if provided)
    if (!empty($_POST['phone']) && !preg_match("/^[0-9]{10,15}$/", $_POST['phone'])) {
        $errors['phone'] = "Phone number should contain only digits (10-15 characters)";
    }
    
    // Validate username
    if (!empty($_POST['username'])) {
        if (!preg_match("/^[a-zA-Z0-9_]{3,20}$/", $_POST['username'])) {
            $errors['username'] = "Username should contain only letters, numbers, and underscores (3-20 characters)";
        } else {
            // Check if username already exists
            $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ?");
            $stmt->execute([$_POST['username']]);
            if ($stmt->fetch()) {
                $errors['username'] = "Username already exists";
            }
        }
    }
    
    // Validate password
    if (!empty($_POST['password'])) {
        if (strlen($_POST['password']) < 8) {
            $errors['password'] = "Password must be at least 8 characters long";
        } elseif (!preg_match("/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*?&])[A-Za-z\d@$!%*?&]{8,}$/", $_POST['password'])) {
            $errors['password'] = "Password must contain at least one uppercase letter, one lowercase letter, one number, and one special character";
        }
    }
    
    // Capitalize address if provided
    if (!empty($_POST['address'])) {
        $_POST['address'] = capitalizeFirst($_POST['address']);
    }
    
    // If there are no errors, proceed with database operations
    if (empty($errors)) {
        $first_name = $_POST['first_name'];
        $last_name = $_POST['last_name'];
        $email = $_POST['email'];
        $nic = $_POST['nic'];
        $phone = $_POST['phone'];
        $address = $_POST['address'];
        $username = $_POST['username'];
        $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
        $stream = isset($_POST['stream']) ? $_POST['stream'] : null;
        $subjects = isset($_POST['subjects']) ? implode(',', $_POST['subjects']) : null;
        $created_by = $_SESSION['user_id']; // Get current admin user ID
        
        try {
            $pdo->beginTransaction();
            
            // Generate unique student number
            $student_number = generateStudentNumber($pdo);
            
            // Handle image upload if provided
            if (isset($_FILES['student_image']) && $_FILES['student_image']['error'] == 0) {
                $upload_result = uploadImage($_FILES['student_image'], $student_number);
                if (!$upload_result['success']) {
                    throw new Exception($upload_result['message']);
                }
                $image_filename = $upload_result['file_path'];
            }
            
            // Insert into users table
            $stmt = $pdo->prepare("INSERT INTO users (username, password, role) VALUES (?, ?, 'student')");
            $stmt->execute([$username, $password]);
            $user_id = $pdo->lastInsertId();
            
            // Check which columns exist
            $stmt = $pdo->query("SHOW COLUMNS FROM students LIKE 'image_path'");
            $has_image_path = ($stmt->rowCount() > 0);
            
            $stmt = $pdo->query("SHOW COLUMNS FROM students LIKE 'nic'");
            $has_nic = ($stmt->rowCount() > 0);
            
            $stmt = $pdo->query("SHOW COLUMNS FROM students LIKE 'created_by'");
            $has_created_by = ($stmt->rowCount() > 0);
            
            // Build the query based on column existence
            $sql = "INSERT INTO students (user_id, student_number, first_name, last_name, email";
            $params = [$user_id, $student_number, $first_name, $last_name, $email];
            
            if ($has_nic) {
                $sql .= ", nic";
                $params[] = $nic;
            }
            
            $sql .= ", phone, address, stream, subjects";
            $params = array_merge($params, [$phone, $address, $stream, $subjects]);
            
            if ($has_image_path) {
                $sql .= ", image_path";
                $params[] = $image_filename;
            }
            
            if ($has_created_by) {
                $sql .= ", created_by";
                $params[] = $created_by;
            }
            
            $sql .= ", approved) VALUES (";
            $sql .= str_repeat("?, ", count($params));
            $sql = rtrim($sql, ", ") . ", 1)";
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            
            $pdo->commit();
            $_SESSION['success'] = "Student added successfully with Student Number: $student_number";
            header("Location: add_student.php");
            exit();
        } catch (Exception $e) {
            $pdo->rollBack();
            // Delete the uploaded image if transaction fails
            if ($image_filename) {
                $image_path = "../uploads/students/" . $image_filename;
                if (file_exists($image_path)) {
                    unlink($image_path);
                }
            }
            $error = "Error adding student: " . $e->getMessage();
        }
    }
}
// Check for success message
$success_message = '';
if (isset($_SESSION['success'])) {
    $success_message = $_SESSION['success'];
    unset($_SESSION['success']); // Clear the message after displaying it
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add Student - Admin Panel</title>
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
            color: #667eea;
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
        
        .page-header {
            background: white;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 25px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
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
        
        .form-container {
            background: white;
            padding: 30px;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
        }
        .form-header {
            text-align: center;
            margin-bottom: 30px;
        }
        .form-header i {
            font-size: 48px;
            color: #667eea;
            margin-bottom: 15px;
        }
        .form-header h2 {
            font-size: 24px;
            color: #333;
            margin-bottom: 5px;
        }
        .form-header p {
            color: #666;
        }
        .form-row {
            display: flex;
            gap: 20px;
            margin-bottom: 20px;
        }
        .form-group {
            flex: 1;
        }
        .form-group label {
            display: block;
            margin-bottom: 8px;
            color: #555;
            font-weight: 500;
            font-size: 13px;
        }
        .form-group input,
        .form-group textarea,
        .form-group select {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #e1e5eb;
            border-radius: 10px;
            font-size: 13px;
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
            min-height: 100px;
        }
        .subjects-container {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 10px;
        }
        .subject-item {
            display: flex;
            align-items: center;
            padding: 8px 12px;
            background: #f8f9fa;
            border-radius: 8px;
            border: 1px solid #e1e5eb;
            transition: all 0.3s ease;
        }
        .subject-item:hover {
            background: #e9ecef;
            border-color: #667eea;
        }
        .subject-item input {
            margin-right: 8px;
        }
        .subject-item label {
            margin: 0;
            cursor: pointer;
        }
        .password-strength {
            height: 4px;
            background: #e1e5eb;
            border-radius: 5px;
            margin-top: 5px;
            overflow: hidden;
        }
        .password-strength-meter {
            height: 100%;
            width: 0;
            border-radius: 5px;
            transition: all 0.3s ease;
        }
        .strength-weak {
            width: 33%;
            background: #ff6b6b;
        }
        .strength-medium {
            width: 66%;
            background: #ffd93d;
        }
        .strength-strong {
            width: 100%;
            background: #6bcf7f;
        }
        .btn-submit {
            width: 100%;
            padding: 15px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            border-radius: 10px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            margin-top: 10px;
        }
        .btn-submit:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(102, 126, 234, 0.3);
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
        .error-message {
            background: #ffe6e6;
            color: #d63031;
            padding: 12px 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
        }
        .error-message i {
            margin-right: 10px;
        }
        .field-error {
            color: #d63031;
            font-size: 13px;
            margin-top: 5px;
            display: block;
        }
        .form-group.error input,
        .form-group.error textarea,
        .form-group.error select {
            border-color: #d63031;
            background: #fff5f5;
        }
        /* Success Message Styles */
        .success-message {
            background: #d4edda;
            color: #155724;
            padding: 15px 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            animation: slideDown 0.5s ease;
        }
        .success-message i {
            margin-right: 10px;
            font-size: 20px;
        }
        @keyframes slideDown {
            from {
                transform: translateY(-20px);
                opacity: 0;
            }
            to {
                transform: translateY(0);
                opacity: 1;
            }
        }
        /* Image Upload Styles */
        .image-upload-container {
            display: flex;
            flex-direction: column;
            align-items: center;
            margin-bottom: 20px;
        }
        .image-preview {
            width: 150px;
            height: 150px;
            border-radius: 50%;
            border: 3px dashed #667eea;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 15px;
            overflow: hidden;
            background: #f8f9fa;
        }
        .image-preview img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        .image-preview i {
            font-size: 48px;
            color: #667eea;
        }
        .file-input-wrapper {
            position: relative;
            overflow: hidden;
            display: inline-block;
        }
        .file-input-wrapper input[type=file] {
            position: absolute;
            left: 0;
            top: 0;
            opacity: 0;
            cursor: pointer;
            width: 100%;
            height: 100%;
        }
        .file-input-label {
            display: inline-block;
            padding: 8px 16px;
            background: #667eea;
            color: white;
            border-radius: 20px;
            cursor: pointer;
            font-size: 14px;
            font-weight: 500;
            transition: all 0.3s ease;
        }
        .file-input-label:hover {
            background: #5a67d8;
        }
        .file-input-label i {
            margin-right: 5px;
        }
        .image-upload-info {
            font-size: 12px;
            color: #666;
            margin-top: 8px;
            text-align: center;
        }
        /* Required field asterisk */
        .required {
            color: #e74c3c;
            font-weight: bold;
        }
        
        /* Media Queries */
        @media (max-width: 992px) {
            .page-title h1 {
                font-size: 24px;
            }
            .form-header h2 {
                font-size: 22px;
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
                padding: 20px;
            }
            
            .form-container {
                padding: 20px;
            }
            
            .form-row {
                flex-direction: column;
                gap: 0;
            }
            
            .subjects-container {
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
            
            .form-container {
                padding: 15px;
            }
            
            .form-header {
                margin-bottom: 20px;
            }
            
            .form-header h2 {
                font-size: 20px;
            }
            
            .form-group input,
            .form-group textarea,
            .form-group select {
                padding: 10px 12px;
            }
            
            .image-preview {
                width: 120px;
                height: 120px;
            }
            
            .image-preview i {
                font-size: 36px;
            }
            
            .file-input-label {
                padding: 6px 12px;
                font-size: 13px;
            }
            
            .btn-submit {
                padding: 12px;
                font-size: 15px;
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
                <div class="welcome-text">
                    <h1>Add Student</h1>
                </div>
                <button class="menu-toggle" id="menuToggle">
                    <i class="fas fa-bars"></i>
                </button>
            </div>
            
            <!-- Page Header -->
            <div class="page-header">
                <div class="page-title">
                    <h1>Add New Student</h1>
                    <p>Create a new student account</p>
                </div>
            </div>
            
            <a href="dashboard.php" class="btn-back">
                <i class="fas fa-arrow-left"></i> Back to Dashboard
            </a>
            
            <div class="form-container">
                <div class="form-header">
                    <i class="fas fa-user-graduate"></i>
                    <h2>Student Information</h2>
                    <p>Fill in the details below to add a new student</p>
                </div>
                
                <!-- Success Message -->
                <?php if (!empty($success_message)): ?>
                    <div class="success-message">
                        <i class="fas fa-check-circle"></i>
                        <span><?= $success_message ?></span>
                    </div>
                <?php endif; ?>
                
                <?php if (isset($error)): ?>
                    <div class="error-message">
                        <i class="fas fa-exclamation-circle"></i>
                        <span><?= $error ?></span>
                    </div>
                <?php endif; ?>
                
                <form method="POST" id="studentForm" novalidate enctype="multipart/form-data">
                    <!-- Student Image Upload -->
                    <div class="image-upload-container">
                        <div class="image-preview" id="imagePreview">
                            <i class="fas fa-user"></i>
                        </div>
                        <div class="file-input-wrapper">
                            <label for="student_image" class="file-input-label">
                                <i class="fas fa-camera"></i> Upload Photo
                            </label>
                            <input type="file" id="student_image" name="student_image" accept="image/*">
                        </div>
                        <div class="image-upload-info">
                            JPG, JPEG, PNG or GIF (Max. 5MB)
                        </div>
                        <?php if (isset($errors['student_image'])): ?>
                            <span class="field-error"><?php echo $errors['student_image']; ?></span>
                        <?php endif; ?>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group <?php echo isset($errors['first_name']) ? 'error' : ''; ?>">
                            <label for="first_name">First Name <span class="required">*</span></label>
                            <input type="text" id="first_name" name="first_name" required>
                            <?php if (isset($errors['first_name'])): ?>
                                <span class="field-error"><?php echo $errors['first_name']; ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="form-group <?php echo isset($errors['last_name']) ? 'error' : ''; ?>">
                            <label for="last_name">Last Name <span class="required">*</span></label>
                            <input type="text" id="last_name" name="last_name" required>
                            <?php if (isset($errors['last_name'])): ?>
                                <span class="field-error"><?php echo $errors['last_name']; ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group <?php echo isset($errors['nic']) ? 'error' : ''; ?>">
                            <label for="nic">NIC Number <span class="required">*</span></label>
                            <input type="text" id="nic" name="nic" required placeholder="Old format: 123456789V or New format: 123456789012">
                            <?php if (isset($errors['nic'])): ?>
                                <span class="field-error"><?php echo $errors['nic']; ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="form-group <?php echo isset($errors['email']) ? 'error' : ''; ?>">
                            <label for="email">Email Address <span class="required">*</span></label>
                            <input type="email" id="email" name="email" required>
                            <?php if (isset($errors['email'])): ?>
                                <span class="field-error"><?php echo $errors['email']; ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group <?php echo isset($errors['phone']) ? 'error' : ''; ?>">
                            <label for="phone">Phone Number</label>
                            <input type="tel" id="phone" name="phone">
                            <?php if (isset($errors['phone'])): ?>
                                <span class="field-error"><?php echo $errors['phone']; ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="form-group">
                            <label for="address">Address</label>
                            <input type="text" id="address" name="address">
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group <?php echo isset($errors['username']) ? 'error' : ''; ?>">
                            <label for="username">Username <span class="required">*</span></label>
                            <input type="text" id="username" name="username" required>
                            <?php if (isset($errors['username'])): ?>
                                <span class="field-error"><?php echo $errors['username']; ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="form-group <?php echo isset($errors['password']) ? 'error' : ''; ?>">
                            <label for="password">Password <span class="required">*</span></label>
                            <input type="password" id="password" name="password" required>
                            <div class="password-strength">
                                <div class="password-strength-meter" id="strengthMeter"></div>
                            </div>
                            <?php if (isset($errors['password'])): ?>
                                <span class="field-error"><?php echo $errors['password']; ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <!-- A/L Stream Section -->
                    <div class="form-group">
                        <label for="stream">A/L Stream (Optional)</label>
                        <select id="stream" name="stream">
                            <option value="">-- Select Stream --</option>
                            <option value="Science">Science</option>
                            <option value="Commerce">Commerce</option>
                            <option value="Arts">Arts</option>
                            <option value="Technology">Technology</option>
                            <option value="Mathematics">Mathematics</option>
                        </select>
                    </div>
                    
                    <!-- Subjects Section -->
                    <div class="form-group">
                        <label>Subjects (Optional)</label>
                        <div class="subjects-container">
                            <div class="subject-item">
                                <input type="checkbox" name="subjects[]" value="Mathematics" id="math">
                                <label for="math">Mathematics</label>
                            </div>
                            <div class="subject-item">
                                <input type="checkbox" name="subjects[]" value="Physics" id="physics">
                                <label for="physics">Physics</label>
                            </div>
                            <div class="subject-item">
                                <input type="checkbox" name="subjects[]" value="Chemistry" id="chemistry">
                                <label for="chemistry">Chemistry</label>
                            </div>
                            <div class="subject-item">
                                <input type="checkbox" name="subjects[]" value="Biology" id="biology">
                                <label for="biology">Biology</label>
                            </div>
                            <div class="subject-item">
                                <input type="checkbox" name="subjects[]" value="Economics" id="economics">
                                <label for="economics">Economics</label>
                            </div>
                            <div class="subject-item">
                                <input type="checkbox" name="subjects[]" value="Business Studies" id="business">
                                <label for="business">Business Studies</label>
                            </div>
                            <div class="subject-item">
                                <input type="checkbox" name="subjects[]" value="Accounting" id="accounting">
                                <label for="accounting">Accounting</label>
                            </div>
                            <div class="subject-item">
                                <input type="checkbox" name="subjects[]" value="History" id="history">
                                <label for="history">History</label>
                            </div>
                            <div class="subject-item">
                                <input type="checkbox" name="subjects[]" value="Geography" id="geography">
                                <label for="geography">Geography</label>
                            </div>
                            <div class="subject-item">
                                <input type="checkbox" name="subjects[]" value="Political Science" id="politics">
                                <label for="politics">Political Science</label>
                            </div>
                            <div class="subject-item">
                                <input type="checkbox" name="subjects[]" value="English Literature" id="literature">
                                <label for="literature">English Literature</label>
                            </div>
                            <div class="subject-item">
                                <input type="checkbox" name="subjects[]" value="Information Technology" id="it">
                                <label for="it">Information Technology</label>
                            </div>
                            <div class="subject-item">
                                <input type="checkbox" name="subjects[]" value="Other" id="other">
                                <label for="other">Other</label>
                            </div>
                        </div>
                    </div>
                    
                    <button type="submit" class="btn-submit">
                        <i class="fas fa-user-plus"></i> Add Student
                    </button>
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
        
        // Function to capitalize each word in a string
        function capitalizeWords(str) {
            return str.replace(/\b\w/g, l => l.toUpperCase());
        }
        
        // Function to capitalize first letter of a string
        function capitalizeFirst(str) {
            return str.charAt(0).toUpperCase() + str.slice(1).toLowerCase();
        }
        
        // Password strength checker
        const passwordInput = document.getElementById('password');
        const strengthMeter = document.getElementById('strengthMeter');
        
        passwordInput.addEventListener('input', function() {
            const password = this.value;
            let strength = 0;
            
            // Check password strength
            if (password.length >= 8) strength++;
            if (password.match(/[a-z]+/)) strength++;
            if (password.match(/[A-Z]+/)) strength++;
            if (password.match(/[0-9]+/)) strength++;
            if (password.match(/[$@#&!]+/)) strength++;
            
            // Update strength meter
            strengthMeter.className = 'password-strength-meter';
            if (strength <= 2) {
                strengthMeter.classList.add('strength-weak');
            } else if (strength <= 4) {
                strengthMeter.classList.add('strength-medium');
            } else {
                strengthMeter.classList.add('strength-strong');
            }
        });
        
        // Image preview functionality
        const studentImage = document.getElementById('student_image');
        const imagePreview = document.getElementById('imagePreview');
        
        studentImage.addEventListener('change', function() {
            if (this.files && this.files[0]) {
                const reader = new FileReader();
                
                reader.onload = function(e) {
                    imagePreview.innerHTML = `<img src="${e.target.result}" alt="Student Image">`;
                }
                
                reader.readAsDataURL(this.files[0]);
            }
        });
        
        // Capitalize name fields on blur
        document.getElementById('first_name').addEventListener('blur', function() {
            this.value = capitalizeWords(this.value);
        });
        
        document.getElementById('last_name').addEventListener('blur', function() {
            this.value = capitalizeWords(this.value);
        });
        
        // Capitalize address on blur
        document.getElementById('address').addEventListener('blur', function() {
            this.value = capitalizeFirst(this.value);
        });
        
        // Form validation
        const form = document.getElementById('studentForm');
        form.addEventListener('submit', function(e) {
            let isValid = true;
            
            // Clear previous errors
            document.querySelectorAll('.form-group').forEach(group => {
                group.classList.remove('error');
            });
            document.querySelectorAll('.field-error').forEach(error => {
                error.remove();
            });
            
            // Capitalize fields before validation
            document.getElementById('first_name').value = capitalizeWords(document.getElementById('first_name').value);
            document.getElementById('last_name').value = capitalizeWords(document.getElementById('last_name').value);
            document.getElementById('address').value = capitalizeFirst(document.getElementById('address').value);
            
            // Validate first name
            const firstName = document.getElementById('first_name');
            if (!firstName.value.trim()) {
                showFieldError(firstName, 'First name is required');
                isValid = false;
            } else if (!/^[a-zA-Z ]{2,30}$/.test(firstName.value)) {
                showFieldError(firstName, 'First name should contain only letters and spaces (2-30 characters)');
                isValid = false;
            }
            
            // Validate last name
            const lastName = document.getElementById('last_name');
            if (!lastName.value.trim()) {
                showFieldError(lastName, 'Last name is required');
                isValid = false;
            } else if (!/^[a-zA-Z ]{2,30}$/.test(lastName.value)) {
                showFieldError(lastName, 'Last name should contain only letters and spaces (2-30 characters)');
                isValid = false;
            }
            
            // Validate NIC
            const nic = document.getElementById('nic');
            if (!nic.value.trim()) {
                showFieldError(nic, 'NIC is required');
                isValid = false;
            } else if (!/^[0-9]{9}[vVxX]$|^[0-9]{12}$/.test(nic.value)) {
                showFieldError(nic, 'Please enter a valid NIC number (old format: 9 digits + v/V/x/X or new format: 12 digits)');
                isValid = false;
            }
            
            // Validate email
            const email = document.getElementById('email');
            if (!email.value.trim()) {
                showFieldError(email, 'Email is required');
                isValid = false;
            } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.value)) {
                showFieldError(email, 'Please enter a valid email address');
                isValid = false;
            }
            
            // Validate phone (if provided)
            const phone = document.getElementById('phone');
            if (phone.value.trim() && !/^[0-9]{10,15}$/.test(phone.value)) {
                showFieldError(phone, 'Phone number should contain only digits (10-15 characters)');
                isValid = false;
            }
            
            // Validate username
            const username = document.getElementById('username');
            if (!username.value.trim()) {
                showFieldError(username, 'Username is required');
                isValid = false;
            } else if (!/^[a-zA-Z0-9_]{3,20}$/.test(username.value)) {
                showFieldError(username, 'Username should contain only letters, numbers, and underscores (3-20 characters)');
                isValid = false;
            }
            
            // Validate password
            const password = document.getElementById('password');
            if (!password.value) {
                showFieldError(password, 'Password is required');
                isValid = false;
            } else if (password.length < 8) {
                showFieldError(password, 'Password must be at least 8 characters long');
                isValid = false;
            } else if (!/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*?&])[A-Za-z\d@$!%*?&]{8,}$/.test(password.value)) {
                showFieldError(password, 'Password must contain at least one uppercase letter, one lowercase letter, one number, and one special character');
                isValid = false;
            }
            
            if (!isValid) {
                e.preventDefault();
            }
        });
        
        // Function to show field error
        function showFieldError(field, message) {
            const formGroup = field.closest('.form-group');
            formGroup.classList.add('error');
            
            // Remove any existing error message
            const existingError = formGroup.querySelector('.field-error');
            if (existingError) {
                existingError.remove();
            }
            
            // Add new error message
            const errorElement = document.createElement('span');
            errorElement.className = 'field-error';
            errorElement.textContent = message;
            formGroup.appendChild(errorElement);
        }
    </script>
</body>
</html>