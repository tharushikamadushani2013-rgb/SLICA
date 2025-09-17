<?php
session_start();
require_once '../config/db.php';
// Check if image_path column exists in students table, if not add it
try {
    $stmt = $pdo->query("SHOW COLUMNS FROM students LIKE 'image_path'");
    if ($stmt->rowCount() == 0) {
        $pdo->exec("ALTER TABLE students ADD COLUMN image_path VARCHAR(255) DEFAULT NULL");
    }
} catch (PDOException $e) {
    // Handle error if needed
    error_log("Error adding image_path column: " . $e->getMessage());
}
// Check if nic column exists in students table, if not add it
try {
    $stmt = $pdo->query("SHOW COLUMNS FROM students LIKE 'nic'");
    if ($stmt->rowCount() == 0) {
        $pdo->exec("ALTER TABLE students ADD COLUMN nic VARCHAR(20) DEFAULT NULL");
    }
} catch (PDOException $e) {
    // Handle error if needed
    error_log("Error adding nic column: " . $e->getMessage());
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
    
    // Format with leading zeros (3 digits)
    return $prefix . str_pad($nextNumber, 3, '0', STR_PAD_LEFT) . '/' . $year;
}
// Function to validate and format name fields
function validateName($name) {
    // Remove extra spaces
    $name = trim(preg_replace('/\s+/', ' ', $name));
    // Capitalize first letter of each word
    return ucwords(strtolower($name));
}
// Function to validate and format address field
function validateAddress($address) {
    // Remove extra spaces
    $address = trim(preg_replace('/\s+/', ' ', $address));
    // Capitalize first letter only
    return ucfirst(strtolower($address));
}
// Function to validate and format NIC field
function validateNIC($nic) {
    // Remove extra spaces and convert to uppercase
    $nic = strtoupper(trim(preg_replace('/\s+/', '', $nic)));
    
    // Validate NIC format (old: 9 digits, new: 12 digits with V at the end)
    if (preg_match('/^[0-9]{9}[vVxX]$/', $nic) || preg_match('/^[0-9]{12}$/', $nic)) {
        return $nic;
    }
    
    return false;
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
        return ["success" => true, "message" => "The file has been uploaded.", "file_path" => $new_filename];
    } else {
        return ["success" => false, "message" => "Sorry, there was an error uploading your file."];
    }
}
// Check for success message
$success_message = '';
if (isset($_SESSION['success'])) {
    $success_message = $_SESSION['success'];
    unset($_SESSION['success']); // Clear the message after displaying it
}
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Validate and sanitize inputs
    $username = trim($_POST['username']);
    $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
    $first_name = validateName($_POST['first_name']);
    $last_name = validateName($_POST['last_name']);
    $email = filter_var(trim($_POST['email']), FILTER_SANITIZE_EMAIL);
    $phone = trim($_POST['phone']);
    $address = validateAddress($_POST['address']);
    $nic = validateNIC($_POST['nic']);
    
    // Handle image upload
    $image_path = null;
    if (isset($_FILES['student_image']) && $_FILES['student_image']['error'] == 0) {
        // We'll process the image after getting the student number
        $image_to_upload = $_FILES['student_image'];
    }
    
    // Server-side validation
    $errors = [];
    
    if (empty($username)) {
        $errors[] = "Username is required";
    } elseif (strlen($username) < 3) {
        $errors[] = "Username must be at least 3 characters";
    } elseif (!preg_match('/^[a-zA-Z0-9_]+$/', $username)) {
        $errors[] = "Username can only contain letters, numbers, and underscores";
    }
    
    if (empty($_POST['password'])) {
        $errors[] = "Password is required";
    } elseif (strlen($_POST['password']) < 6) {
        $errors[] = "Password must be at least 6 characters";
    }
    
    if (empty($first_name)) {
        $errors[] = "First name is required";
    } elseif (!preg_match('/^[a-zA-Z\s]+$/', $first_name)) {
        $errors[] = "First name can only contain letters and spaces";
    }
    
    if (empty($last_name)) {
        $errors[] = "Last name is required";
    } elseif (!preg_match('/^[a-zA-Z\s]+$/', $last_name)) {
        $errors[] = "Last name can only contain letters and spaces";
    }
    
    if (empty($email)) {
        $errors[] = "Email is required";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Please enter a valid email address";
    }
    
    if (!empty($phone) && !preg_match('/^[0-9\s\-\+\(\)]+$/', $phone)) {
        $errors[] = "Phone number can only contain numbers, spaces, and +()-";
    }
    
    // Validate NIC if provided
    if (!empty($_POST['nic']) && !$nic) {
        $errors[] = "Please enter a valid NIC number (9 digits + V/X or 12 digits)";
    }
    
    if (empty($errors)) {
        try {
            $pdo->beginTransaction();
            
            // Check if username already exists
            $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ?");
            $stmt->execute([$username]);
            if ($stmt->fetch()) {
                $errors[] = "Username already exists";
            }
            
            // Check if email already exists
            $stmt = $pdo->prepare("SELECT id FROM students WHERE email = ?");
            $stmt->execute([$email]);
            if ($stmt->fetch()) {
                $errors[] = "Email already registered";
            }
            
            // Check if NIC already exists (if provided)
            if (!empty($nic)) {
                $stmt = $pdo->prepare("SELECT id FROM students WHERE nic = ?");
                $stmt->execute([$nic]);
                if ($stmt->fetch()) {
                    $errors[] = "NIC number already registered";
                }
            }
            
            if (empty($errors)) {
                // Generate unique student number
                $student_number = generateStudentNumber($pdo);
                
                // Process image upload if provided
                if (isset($image_to_upload)) {
                    $upload_result = uploadImage($image_to_upload, $student_number);
                    if (!$upload_result['success']) {
                        $errors[] = $upload_result['message'];
                    } else {
                        $image_path = $upload_result['file_path'];
                    }
                }
                
                // Insert into users table
                $stmt = $pdo->prepare("INSERT INTO users (username, password, role) VALUES (?, ?, 'student')");
                $stmt->execute([$username, $password]);
                $user_id = $pdo->lastInsertId();
                
                // Insert into students table with approved=0 and generated student number
                $stmt = $pdo->prepare("INSERT INTO students (user_id, student_number, first_name, last_name, email, phone, address, nic, image_path, approved) 
                                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0)");
                $stmt->execute([$user_id, $student_number, $first_name, $last_name, $email, $phone, $address, $nic, $image_path]);
                
                $pdo->commit();
                $_SESSION['success'] = "Registration successful! Your account is pending approval. Your student number is: $student_number";
                header("Location: register.php");
                exit();
            }
        } catch (PDOException $e) {
            $pdo->rollBack();
            $errors[] = "Registration failed: " . $e->getMessage();
        }
    }
    
    // If there are errors, store them in session
    if (!empty($errors)) {
        $_SESSION['errors'] = $errors;
        $_SESSION['form_data'] = $_POST;
        header("Location: register.php");
        exit();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Registration - Student Management System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        /* Scrollbar Styling */
        ::-webkit-scrollbar {
            width: 10px;
        }
        
        ::-webkit-scrollbar-track {
            background: rgba(255, 255, 255, 0.1);
            border-radius: 10px;
        }
        
        ::-webkit-scrollbar-thumb {
            background: rgba(255, 255, 255, 0.3);
            border-radius: 10px;
        }
        
        ::-webkit-scrollbar-thumb:hover {
            background: rgba(255, 255, 255, 0.5);
        }
        
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            overflow-y: auto; /* Enable vertical scrollbar */
            padding: 20px;
            position: relative;
        }
        
        /* Animated background shapes */
        .bg-shape {
            position: absolute;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.1);
            animation: float 15s infinite ease-in-out;
            z-index: 1; /* Place behind content */
        }
        .shape1 {
            width: 300px;
            height: 300px;
            top: -150px;
            left: -100px;
        }
        .shape2 {
            width: 200px;
            height: 200px;
            bottom: -100px;
            right: -50px;
            animation-delay: -5s;
        }
        .shape3 {
            width: 150px;
            height: 150px;
            top: 50%;
            right: 10%;
            animation-delay: -10s;
        }
        @keyframes float {
            0%, 100% {
                transform: translateY(0) rotate(0deg);
            }
            50% {
                transform: translateY(-20px) rotate(10deg);
            }
        }
        
        .register-container {
            background: rgba(255, 255, 255, 0.95);
            border-radius: 20px;
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.2);
            width: 100%;
            max-width: 500px;
            padding: 25px 20px;
            position: relative;
            z-index: 10; /* Place above background shapes */
            backdrop-filter: blur(10px);
            transform: translateY(0);
            transition: transform 0.3s ease;
            margin: 40px auto; /* Center horizontally with vertical spacing */
        }
        .register-container:hover {
            transform: translateY(-5px);
        }
        .logo {
            text-align: center;
            margin-bottom: 15px;
        }
        .logo i {
            font-size: 40px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            margin-bottom: 5px;
        }
        .logo h1 {
            font-size: 24px;
            color: #333;
            font-weight: 600;
        }
        .logo p {
            color: #666;
            margin-top: 3px;
            font-size: 14px;
        }
        .form-group {
            margin-bottom: 12px;
            position: relative;
        }
        .form-row {
            display: flex;
            gap: 10px;
        }
        .form-row .form-group {
            flex: 1;
        }
        .form-group input,
        .form-group textarea {
            width: 100%;
            padding: 10px 15px 10px 40px;
            border: 2px solid #e1e5eb;
            border-radius: 50px;
            font-size: 15px;
            transition: all 0.3s ease;
            background: #f8f9fa;
        }
        .form-group textarea {
            resize: vertical;
            min-height: 60px;
            border-radius: 15px;
            padding-left: 15px;
            padding-top: 10px;
        }
        .form-group input:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: #667eea;
            background: white;
            box-shadow: 0 0 0 4px rgba(102, 126, 234, 0.1);
        }
        .form-group input.error,
        .form-group textarea.error {
            border-color: #ff6b6b;
            background: #fff5f5;
        }
        .form-group i {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: #667eea;
            font-size: 16px;
        }
        .form-group textarea + i {
            top: 15px;
        }
        .error-message {
            background: #ffe6e6;
            color: #d63031;
            padding: 8px 15px;
            border-radius: 10px;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            font-size: 14px;
            animation: shake 0.5s ease;
        }
        .error-message i {
            margin-right: 8px;
        }
        .error-message ul {
            list-style: none;
            padding-left: 0;
        }
        .error-message li {
            margin-bottom: 5px;
        }
        .error-message li:last-child {
            margin-bottom: 0;
        }
        @keyframes shake {
            0%, 100% { transform: translateX(0); }
            10%, 30%, 50%, 70%, 90% { transform: translateX(-5px); }
            20%, 40%, 60%, 80% { transform: translateX(5px); }
        }
        .btn-register {
            width: 100%;
            padding: 10px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            border-radius: 50px;
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
            margin-top: 5px;
        }
        .btn-register:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(102, 126, 234, 0.3);
        }
        .btn-register:active {
            transform: translateY(0);
        }
        .login-link {
            text-align: center;
            margin-top: 15px;
            color: #666;
            font-size: 14px;
        }
        .login-link a {
            color: #667eea;
            font-weight: 600;
            text-decoration: none;
            transition: all 0.3s ease;
        }
        .login-link a:hover {
            text-decoration: underline;
        }
        /* Password strength indicator */
        .password-strength {
            height: 4px;
            background: #e1e5eb;
            border-radius: 5px;
            margin-top: 3px;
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
        /* Field validation styles */
        .field-error {
            color: #d63031;
            font-size: 12px;
            margin-top: 3px;
            margin-left: 40px;
            display: none;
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
            margin-bottom: 15px;
        }
        .image-preview {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            border: 3px dashed #667eea;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 10px;
            overflow: hidden;
            background: #f8f9fa;
        }
        .image-preview img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        .image-preview i {
            font-size: 40px;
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
            padding: 6px 12px;
            background: #667eea;
            color: white;
            border-radius: 20px;
            cursor: pointer;
            font-size: 12px;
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
            font-size: 11px;
            color: #666;
            margin-top: 5px;
            text-align: center;
        }
        
        /* NIC field hint */
        .field-hint {
            font-size: 11px;
            color: #666;
            margin-top: 3px;
            margin-left: 40px;
            font-style: italic;
        }
        
        /* Mobile responsiveness */
        @media (max-width: 600px) {
            .register-container {
                padding: 20px 15px;
                margin: 20px auto; /* Reduce margin on mobile */
            }
            
            .logo h1 {
                font-size: 20px;
            }
            
            .form-row {
                flex-direction: column;
                gap: 0;
            }
            
            .form-group input,
            .form-group textarea {
                padding: 8px 12px 8px 35px;
                font-size: 14px;
            }
            
            .form-group i {
                left: 12px;
                font-size: 14px;
            }
            
            .btn-register {
                padding: 8px;
                font-size: 14px;
            }
            
            .field-error,
            .field-hint {
                margin-left: 35px;
            }
        }
        /* Dark mode support */
        @media (prefers-color-scheme: dark) {
            body {
                background: linear-gradient(135deg, #2c3e50 0%, #34495e 100%);
            }
            
            .register-container {
                background: rgba(44, 62, 80, 0.95);
                color: #ecf0f1;
            }
            
            .logo h1 {
                color: #ecf0f1;
            }
            
            .logo p {
                color: #bdc3c7;
            }
            
            .form-group input,
            .form-group textarea {
                background: #34495e;
                border-color: #4a5f7a;
                color: #ecf0f1;
            }
            
            .form-group input:focus,
            .form-group textarea:focus {
                background: #2c3e50;
                border-color: #667eea;
            }
            
            .login-link {
                color: #bdc3c7;
            }
            
            .field-hint {
                color: #95a5a6;
            }
        }
    </style>
</head>
<body>
    <!-- Animated background shapes -->
    <div class="bg-shape shape1"></div>
    <div class="bg-shape shape2"></div>
    <div class="bg-shape shape3"></div>
    
    <div class="register-container">
        <div class="logo">
            <i class="fas fa-user-graduate"></i>
            <h1>Student Registration</h1>
            <p>Create your student account</p>
        </div>
        
        <!-- Success Message -->
        <?php if (!empty($success_message)): ?>
            <div class="success-message">
                <i class="fas fa-check-circle"></i>
                <span><?= $success_message ?></span>
            </div>
        <?php endif; ?>
        
        <?php if (isset($_SESSION['errors']) && !empty($_SESSION['errors'])): ?>
            <div class="error-message">
                <i class="fas fa-exclamation-circle"></i>
                <ul>
                    <?php foreach ($_SESSION['errors'] as $error): ?>
                        <li><?= $error ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <?php unset($_SESSION['errors']); ?>
        <?php endif; ?>
        
        <form method="POST" id="registrationForm" enctype="multipart/form-data">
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
            </div>
            
            <div class="form-row">
                <div class="form-group">
                    <i class="fas fa-user"></i>
                    <input type="text" name="first_name" id="first_name" placeholder="First Name" required 
                           value="<?= isset($_SESSION['form_data']['first_name']) ? htmlspecialchars($_SESSION['form_data']['first_name']) : '' ?>">
                    <div class="field-error" id="first_name_error"></div>
                </div>
                <div class="form-group">
                    <i class="fas fa-user"></i>
                    <input type="text" name="last_name" id="last_name" placeholder="Last Name" required
                           value="<?= isset($_SESSION['form_data']['last_name']) ? htmlspecialchars($_SESSION['form_data']['last_name']) : '' ?>">
                    <div class="field-error" id="last_name_error"></div>
                </div>
            </div>
            
            <div class="form-group">
                <i class="fas fa-envelope"></i>
                <input type="email" name="email" id="email" placeholder="Email Address" required
                       value="<?= isset($_SESSION['form_data']['email']) ? htmlspecialchars($_SESSION['form_data']['email']) : '' ?>">
                <div class="field-error" id="email_error"></div>
            </div>
            
            <div class="form-row">
                <div class="form-group">
                    <i class="fas fa-id-card"></i>
                    <input type="text" name="nic" id="nic" placeholder="NIC Number" 
                           value="<?= isset($_SESSION['form_data']['nic']) ? htmlspecialchars($_SESSION['form_data']['nic']) : '' ?>">
                    <div class="field-error" id="nic_error"></div>
                    <div class="field-hint">Format: 123456789V or 123456789012</div>
                </div>
                <div class="form-group">
                    <i class="fas fa-phone"></i>
                    <input type="tel" name="phone" id="phone" placeholder="Phone Number"
                           value="<?= isset($_SESSION['form_data']['phone']) ? htmlspecialchars($_SESSION['form_data']['phone']) : '' ?>">
                    <div class="field-error" id="phone_error"></div>
                </div>
            </div>
            
            <div class="form-group">
                <i class="fas fa-user"></i>
                <input type="text" name="username" id="username" placeholder="Username" required
                       value="<?= isset($_SESSION['form_data']['username']) ? htmlspecialchars($_SESSION['form_data']['username']) : '' ?>">
                <div class="field-error" id="username_error"></div>
            </div>
            
            <div class="form-group">
                <i class="fas fa-lock"></i>
                <input type="password" name="password" id="password" placeholder="Password" required>
                <div class="password-strength">
                    <div class="password-strength-meter" id="strengthMeter"></div>
                </div>
                <div class="field-error" id="password_error"></div>
            </div>
            
            <div class="form-group">
                <i class="fas fa-map-marker-alt"></i>
                <textarea name="address" id="address" placeholder="Address" rows="2"><?= isset($_SESSION['form_data']['address']) ? htmlspecialchars($_SESSION['form_data']['address']) : '' ?></textarea>
                <div class="field-error" id="address_error"></div>
            </div>
            
            <button type="submit" class="btn-register">
                <i class="fas fa-user-plus"></i> Create Account
            </button>
        </form>
        <div class="login-link">
            Already have an account? <a href="login.php">Login here</a>
        </div>
    </div>
    
    <?php unset($_SESSION['form_data']); ?>
    
    <script>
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
        
        // Field validation functions
        function capitalizeNameWords(value) {
            return value.replace(/\b\w/g, function(char) {
                return char.toUpperCase();
            });
        }
        
        function capitalizeFirstLetter(value) {
            return value.charAt(0).toUpperCase() + value.slice(1).toLowerCase();
        }
        
        function validateField(field, validationFn, errorMsg) {
            const errorElement = document.getElementById(field.id + '_error');
            const isValid = validationFn(field.value);
            
            if (!isValid) {
                field.classList.add('error');
                errorElement.textContent = errorMsg;
                errorElement.style.display = 'block';
                return false;
            } else {
                field.classList.remove('error');
                errorElement.style.display = 'none';
                return true;
            }
        }
        
        // Apply validation to name fields
        const firstNameInput = document.getElementById('first_name');
        const lastNameInput = document.getElementById('last_name');
        const addressInput = document.getElementById('address');
        const nicInput = document.getElementById('nic');
        
        // Format first name field
        firstNameInput.addEventListener('blur', function() {
            this.value = capitalizeNameWords(this.value.trim());
            validateField(this, 
                value => value.length > 0 && /^[a-zA-Z\s]+$/.test(value),
                "First name can only contain letters and spaces"
            );
        });
        
        // Format last name field
        lastNameInput.addEventListener('blur', function() {
            this.value = capitalizeNameWords(this.value.trim());
            validateField(this, 
                value => value.length > 0 && /^[a-zA-Z\s]+$/.test(value),
                "Last name can only contain letters and spaces"
            );
        });
        
        // Format NIC field
        nicInput.addEventListener('blur', function() {
            // Convert to uppercase and remove spaces
            this.value = this.value.toUpperCase().replace(/\s+/g, '');
            
            if (this.value.trim() !== '') {
                validateField(this, 
                    value => /^[0-9]{9}[vVxX]$/.test(value) || /^[0-9]{12}$/.test(value),
                    "Please enter a valid NIC number (9 digits + V/X or 12 digits)"
                );
            }
        });
        
        // Format address field
        addressInput.addEventListener('blur', function() {
            this.value = capitalizeFirstLetter(this.value.trim());
            validateField(this, 
                value => value.length === 0 || value.length >= 5,
                "Address must be at least 5 characters"
            );
        });
        
        // Validate other fields
        document.getElementById('email').addEventListener('blur', function() {
            validateField(this, 
                value => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value),
                "Please enter a valid email address"
            );
        });
        
        document.getElementById('username').addEventListener('blur', function() {
            validateField(this, 
                value => value.length >= 3 && /^[a-zA-Z0-9_]+$/.test(value),
                "Username must be at least 3 characters and contain only letters, numbers, and underscores"
            );
        });
        
        document.getElementById('phone').addEventListener('blur', function() {
            if (this.value.trim() !== '') {
                validateField(this, 
                    value => /^[0-9\s\-\+\(\)]+$/.test(value),
                    "Phone number can only contain numbers, spaces, and +()-"
                );
            }
        });
        
        passwordInput.addEventListener('blur', function() {
            validateField(this, 
                value => value.length >= 6,
                "Password must be at least 6 characters"
            );
        });
        
        // Form validation
        const form = document.getElementById('registrationForm');
        form.addEventListener('submit', function(e) {
            let isValid = true;
            
            // Apply formatting before submission
            firstNameInput.value = capitalizeNameWords(firstNameInput.value.trim());
            lastNameInput.value = capitalizeNameWords(lastNameInput.value.trim());
            addressInput.value = capitalizeFirstLetter(addressInput.value.trim());
            nicInput.value = nicInput.value.toUpperCase().replace(/\s+/g, '');
            
            // Validate all fields
            isValid = validateField(firstNameInput, 
                value => value.length > 0 && /^[a-zA-Z\s]+$/.test(value),
                "First name can only contain letters and spaces"
            ) && isValid;
            
            isValid = validateField(lastNameInput, 
                value => value.length > 0 && /^[a-zA-Z\s]+$/.test(value),
                "Last name can only contain letters and spaces"
            ) && isValid;
            
            isValid = validateField(document.getElementById('email'), 
                value => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value),
                "Please enter a valid email address"
            ) && isValid;
            
            isValid = validateField(document.getElementById('username'), 
                value => value.length >= 3 && /^[a-zA-Z0-9_]+$/.test(value),
                "Username must be at least 3 characters and contain only letters, numbers, and underscores"
            ) && isValid;
            
            isValid = validateField(passwordInput, 
                value => value.length >= 6,
                "Password must be at least 6 characters"
            ) && isValid;
            
            // Validate NIC if provided
            if (nicInput.value.trim() !== '') {
                isValid = validateField(nicInput, 
                    value => /^[0-9]{9}[vVxX]$/.test(value) || /^[0-9]{12}$/.test(value),
                    "Please enter a valid NIC number (9 digits + V/X or 12 digits)"
                ) && isValid;
            }
            
            const phoneInput = document.getElementById('phone');
            if (phoneInput.value.trim() !== '') {
                isValid = validateField(phoneInput, 
                    value => /^[0-9\s\-\+\(\)]+$/.test(value),
                    "Phone number can only contain numbers, spaces, and +()-"
                ) && isValid;
            }
            
            if (!isValid) {
                e.preventDefault();
            }
        });
    </script>
</body>
</html>