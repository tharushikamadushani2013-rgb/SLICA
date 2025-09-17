<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header("Location: ../auth/login.php");
    exit();
}
require_once '../config/db.php';
// Create receipts directory if it doesn't exist
$receipts_dir = '../uploads/receipts/';
if (!file_exists($receipts_dir)) {
    mkdir($receipts_dir, 0755, true);
}
// Create fee_history table if it doesn't exist
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS fee_history (
        id INT AUTO_INCREMENT PRIMARY KEY,
        fee_id INT NOT NULL,
        student_id INT NOT NULL,
        class_id INT NULL,
        amount DECIMAL(10,2) NOT NULL,
        fee_month VARCHAR(7) NULL,
        payment_date DATE NULL,
        receipt_path VARCHAR(255) NULL,
        status VARCHAR(20) NOT NULL,
        approved BOOLEAN NOT NULL DEFAULT 0,
        approved_by INT NULL,
        approved_at DATETIME NULL,
        created_by INT NOT NULL,
        created_at DATETIME NOT NULL,
        updated_by INT NULL,
        updated_at DATETIME NULL,
        changed_by INT NOT NULL,
        changed_at DATETIME NOT NULL,
        change_type ENUM('edit', 'delete') NOT NULL,
        FOREIGN KEY (fee_id) REFERENCES fees(id) ON DELETE CASCADE,
        FOREIGN KEY (student_id) REFERENCES students(id),
        FOREIGN KEY (class_id) REFERENCES classes(id),
        FOREIGN KEY (approved_by) REFERENCES users(id),
        FOREIGN KEY (created_by) REFERENCES users(id),
        FOREIGN KEY (updated_by) REFERENCES users(id),
        FOREIGN KEY (changed_by) REFERENCES users(id)
    )");
} catch (PDOException $e) {
    // Table might already exist or other error
    error_log("Error creating fee_history table: " . $e->getMessage());
}
// Function to save fee history
function saveFeeHistory($pdo, $fee_id, $change_type) {
    try {
        // Get the current fee record before changes
        $stmt = $pdo->prepare("SELECT * FROM fees WHERE id = ?");
        $stmt->execute([$fee_id]);
        $fee = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($fee) {
            // Insert into history table
            $stmt = $pdo->prepare("
                INSERT INTO fee_history (
                    fee_id, student_id, class_id, amount, fee_month, payment_date, 
                    receipt_path, status, approved, approved_by, approved_at, 
                    created_by, created_at, updated_by, updated_at, 
                    changed_by, changed_at, change_type
                ) VALUES (
                    ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?
                )
            ");
            $result = $stmt->execute([
                $fee['id'], $fee['student_id'], $fee['class_id'], $fee['amount'], 
                $fee['fee_month'], $fee['payment_date'], $fee['receipt_path'], 
                $fee['status'], $fee['approved'], $fee['approved_by'], $fee['approved_at'], 
                $fee['created_by'], $fee['created_at'], $fee['updated_by'], $fee['updated_at'], 
                $_SESSION['user_id'], $change_type
            ]);
            
            if (!$result) {
                error_log("Failed to insert fee history for fee_id: $fee_id");
                return false;
            }
            
            return true;
        } else {
            error_log("Fee not found for history: fee_id: $fee_id");
            return false;
        }
    } catch (PDOException $e) {
        error_log("Error saving fee history: " . $e->getMessage());
        return false;
    }
}
// Check and modify columns for fees table
try {
    $stmt = $pdo->query("DESCRIBE fees");
    $columns = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    // Add new columns if they don't exist
    if (!in_array('class_id', $columns)) {
        $pdo->exec("ALTER TABLE fees ADD COLUMN class_id INT NULL");
    }
    
    if (!in_array('payment_date', $columns)) {
        $pdo->exec("ALTER TABLE fees ADD COLUMN payment_date DATE NULL");
    }
    
    if (!in_array('approved', $columns)) {
        $pdo->exec("ALTER TABLE fees ADD COLUMN approved BOOLEAN NOT NULL DEFAULT 0");
    }
    
    if (!in_array('approved_by', $columns)) {
        $pdo->exec("ALTER TABLE fees ADD COLUMN approved_by INT NULL");
    }
    
    if (!in_array('approved_at', $columns)) {
        $pdo->exec("ALTER TABLE fees ADD COLUMN approved_at DATETIME NULL");
    }
    
    // Add month column for tracking which month the fee is for
    if (!in_array('fee_month', $columns)) {
        $pdo->exec("ALTER TABLE fees ADD COLUMN fee_month VARCHAR(7) NULL");
    }
    
    // Add created_by and updated_by columns
    if (!in_array('created_by', $columns)) {
        $pdo->exec("ALTER TABLE fees ADD COLUMN created_by INT NOT NULL");
    }
    
    if (!in_array('updated_by', $columns)) {
        $pdo->exec("ALTER TABLE fees ADD COLUMN updated_by INT NULL");
    }
    
    // Add created_at and updated_at columns if they don't exist
    if (!in_array('created_at', $columns)) {
        $pdo->exec("ALTER TABLE fees ADD COLUMN created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP");
    }
    
    if (!in_array('updated_at', $columns)) {
        $pdo->exec("ALTER TABLE fees ADD COLUMN updated_at DATETIME NULL");
    }
    
    // Add receipt_path column for storing receipt file path
    if (!in_array('receipt_path', $columns)) {
        $pdo->exec("ALTER TABLE fees ADD COLUMN receipt_path VARCHAR(255) NULL");
    }
    
    // Remove unnecessary columns if they exist
    if (in_array('due_date', $columns)) {
        $pdo->exec("ALTER TABLE fees DROP COLUMN due_date");
    }
    
    if (in_array('recurring', $columns)) {
        $pdo->exec("ALTER TABLE fees DROP COLUMN recurring");
    }
    
    if (in_array('frequency', $columns)) {
        $pdo->exec("ALTER TABLE fees DROP COLUMN frequency");
    }
    
    if (in_array('end_date', $columns)) {
        $pdo->exec("ALTER TABLE fees DROP COLUMN end_date");
    }
    
    if (in_array('parent_fee_id', $columns)) {
        $pdo->exec("ALTER TABLE fees DROP COLUMN parent_fee_id");
    }
} catch (PDOException $e) {
    // Column might already exist or other error
    error_log("Error modifying fees table: " . $e->getMessage());
}
// Add new fee
if (isset($_POST['add_fee'])) {
    $student_id = $_POST['student_id'];
    $class_id = !empty($_POST['class_id']) ? $_POST['class_id'] : null;
    $amount = $_POST['amount'];
    $fee_month = !empty($_POST['fee_month']) ? $_POST['fee_month'] : null;
    $payment_date = date('Y-m-d'); // Current date as payment date
    $receipt_path = null;
    
    // Handle file upload
    if (isset($_FILES['receipt']) && $_FILES['receipt']['error'] == 0) {
        $allowed = array('jpg', 'jpeg', 'png', 'pdf');
        $filename = $_FILES['receipt']['name'];
        $ext = pathinfo($filename, PATHINFO_EXTENSION);
        
        if (in_array(strtolower($ext), $allowed)) {
            // Generate unique filename
            $new_filename = uniqid() . '.' . $ext;
            $receipt_path = $receipts_dir . $new_filename;
            
            // Move the file
            if (!move_uploaded_file($_FILES['receipt']['tmp_name'], $receipt_path)) {
                $_SESSION['error'] = "Error uploading receipt.";
                header("Location: manage_fees.php?view_payments=1");
                exit();
            }
        } else {
            $_SESSION['error'] = "Invalid file type. Only JPG, PNG, and PDF are allowed.";
            header("Location: manage_fees.php?view_payments=1");
            exit();
        }
    }
    
    try {
        // Check if fee already exists for this student, class, and month
        $check_stmt = $pdo->prepare("SELECT id FROM fees WHERE student_id = ? AND class_id = ? AND fee_month = ? AND status = 'paid'");
        $check_stmt->execute([$student_id, $class_id, $fee_month]);
        if ($check_stmt->fetch()) {
            $_SESSION['error'] = "Fee for this month has already been paid.";
            header("Location: manage_fees.php?view_payments=1");
            exit();
        }
        
        $pdo->beginTransaction();
        
        // Insert the fee with status marked as paid
        $stmt = $pdo->prepare("INSERT INTO fees (student_id, class_id, amount, fee_month, status, payment_date, receipt_path, created_by, updated_by, created_at, updated_at) VALUES (?, ?, ?, ?, 'paid', ?, ?, ?, ?, NOW(), NOW())");
        $stmt->execute([$student_id, $class_id, $amount, $fee_month, $payment_date, $receipt_path, $_SESSION['user_id'], $_SESSION['user_id']]);
        
        $pdo->commit();
        $_SESSION['success'] = "Fee added and marked as paid! Please approve the payment.";
        header("Location: manage_fees.php?view_payments=1");
        exit();
    } catch (PDOException $e) {
        $pdo->rollBack();
        $error = "Error adding fee: " . $e->getMessage();
        error_log("Error adding fee: " . $e->getMessage());
    }
}
// Update fee status to paid
if (isset($_GET['mark_paid'])) {
    $enrollment_id = $_GET['mark_paid'];
    
    try {
        // First, get the enrollment details
        $stmt = $pdo->prepare("SELECT * FROM enrollments WHERE id = ?");
        $stmt->execute([$enrollment_id]);
        $enrollment = $stmt->fetch();
        
        if ($enrollment) {
            $student_id = $enrollment['student_id'];
            $class_id = $enrollment['class_id'];
            
            // Get the class fee amount from the classes table
            $class_fee = null;
            $class_stmt = $pdo->prepare("SELECT class_fee FROM classes WHERE id = ?");
            $class_stmt->execute([$class_id]);
            $class_result = $class_stmt->fetch();
            
            if ($class_result && !empty($class_result['class_fee'])) {
                $class_fee = $class_result['class_fee'];
            }
            
            // If we don't have a fee amount, show an error
            if (!$class_fee) {
                $_SESSION['error'] = "Class fee amount not found. Please set the fee amount for this class.";
                header("Location: manage_fees.php?view_payments=1");
                exit();
            }
            
            // Determine the month based on current date
            $fee_month = date('Y-m');
            
            // Check if a fee record already exists for this student, class, and month
            $check_stmt = $pdo->prepare("SELECT id FROM fees WHERE student_id = ? AND class_id = ? AND fee_month = ? AND status = 'paid'");
            $check_stmt->execute([$student_id, $class_id, $fee_month]);
            $existing_fee = $check_stmt->fetch();
            
            if (!$existing_fee) {
                // Insert the fee record
                $payment_date = date('Y-m-d');
                $insert_stmt = $pdo->prepare("INSERT INTO fees (student_id, class_id, amount, fee_month, status, payment_date, created_by, updated_by, created_at, updated_at) VALUES (?, ?, ?, ?, 'paid', ?, ?, ?, NOW(), NOW())");
                $insert_stmt->execute([$student_id, $class_id, $class_fee, $fee_month, $payment_date, $_SESSION['user_id'], $_SESSION['user_id']]);
            } else {
                $_SESSION['error'] = "Fee for this month has already been paid.";
                header("Location: manage_fees.php?view_payments=1");
                exit();
            }
            
            $_SESSION['success'] = "Fee marked as paid! Please approve the payment.";
        } else {
            $_SESSION['error'] = "Enrollment not found.";
        }
        
        header("Location: manage_fees.php?view_payments=1");
        exit();
    } catch (PDOException $e) {
        $error = "Error updating fee: " . $e->getMessage();
        error_log("Error marking fee as paid: " . $e->getMessage());
    }
}
// Approve fee payment
if (isset($_GET['approve'])) {
    $fee_id = $_GET['approve'];
    
    try {
        // Save current state to history before approving
        $historySaved = saveFeeHistory($pdo, $fee_id, 'edit');
        if (!$historySaved) {
            error_log("Failed to save history for approval of fee_id: $fee_id");
        }
        
        // Approve the fee payment
        $stmt = $pdo->prepare("UPDATE fees SET approved = 1, approved_by = ?, approved_at = NOW(), updated_by = ?, updated_at = NOW() WHERE id = ?");
        $stmt->execute([$_SESSION['user_id'], $_SESSION['user_id'], $fee_id]);
        
        $_SESSION['success'] = "Fee payment approved successfully!";
        header("Location: manage_fees.php?view_payments=1");
        exit();
    } catch (PDOException $e) {
        $error = "Error approving fee: " . $e->getMessage();
        error_log("Error approving fee: " . $e->getMessage());
    }
}
// Delete fee
if (isset($_GET['delete'])) {
    $fee_id = $_GET['delete'];
    
    try {
        // Save current state to history before deleting
        $historySaved = saveFeeHistory($pdo, $fee_id, 'delete');
        if (!$historySaved) {
            error_log("Failed to save history for deletion of fee_id: $fee_id");
        }
        
        // Get receipt path before deleting
        $stmt = $pdo->prepare("SELECT receipt_path FROM fees WHERE id = ?");
        $stmt->execute([$fee_id]);
        $fee = $stmt->fetch();
        
        // Delete receipt file if exists
        if ($fee && $fee['receipt_path'] && file_exists($fee['receipt_path'])) {
            unlink($fee['receipt_path']);
        }
        
        // Delete the fee
        $stmt = $pdo->prepare("DELETE FROM fees WHERE id = ?");
        $stmt->execute([$fee_id]);
        
        $_SESSION['success'] = "Fee deleted successfully!";
        header("Location: manage_fees.php?view_payments=1");
        exit();
    } catch (PDOException $e) {
        $error = "Error deleting fee: " . $e->getMessage();
        error_log("Error deleting fee: " . $e->getMessage());
    }
}
// Update fee details
if (isset($_POST['update_fee'])) {
    $fee_id = $_POST['fee_id'];
    $amount = $_POST['amount'];
    $payment_date = $_POST['payment_date'];
    $fee_month = $_POST['fee_month'];
    $receipt_path = $_POST['existing_receipt'];
    
    try {
        // Save current state to history before updating
        $historySaved = saveFeeHistory($pdo, $fee_id, 'edit');
        if (!$historySaved) {
            error_log("Failed to save history for update of fee_id: $fee_id");
        }
        
        // Handle file upload if new receipt is provided
        if (isset($_FILES['receipt']) && $_FILES['receipt']['error'] == 0) {
            $allowed = array('jpg', 'jpeg', 'png', 'pdf');
            $filename = $_FILES['receipt']['name'];
            $ext = pathinfo($filename, PATHINFO_EXTENSION);
            
            if (in_array(strtolower($ext), $allowed)) {
                // Generate unique filename
                $new_filename = uniqid() . '.' . $ext;
                $new_receipt_path = $receipts_dir . $new_filename;
                
                // Move the file
                if (move_uploaded_file($_FILES['receipt']['tmp_name'], $new_receipt_path)) {
                    // Delete old receipt if exists
                    if ($receipt_path && file_exists($receipt_path)) {
                        unlink($receipt_path);
                    }
                    $receipt_path = $new_receipt_path;
                } else {
                    $_SESSION['error'] = "Error uploading receipt.";
                    header("Location: manage_fees.php?view_payments=1");
                    exit();
                }
            } else {
                $_SESSION['error'] = "Invalid file type. Only JPG, PNG, and PDF are allowed.";
                header("Location: manage_fees.php?view_payments=1");
                exit();
            }
        }
        
        // Update the fee record
        $stmt = $pdo->prepare("UPDATE fees SET amount = ?, payment_date = ?, fee_month = ?, receipt_path = ?, updated_by = ?, updated_at = NOW() WHERE id = ?");
        $stmt->execute([$amount, $payment_date, $fee_month, $receipt_path, $_SESSION['user_id'], $fee_id]);
        
        $_SESSION['success'] = "Fee details updated successfully!";
        header("Location: manage_fees.php?view_payments=1");
        exit();
    } catch (PDOException $e) {
        $error = "Error updating fee: " . $e->getMessage();
        error_log("Error updating fee: " . $e->getMessage());
    }
}
// Get fee details for editing
$edit_fee = null;
if (isset($_GET['edit'])) {
    $fee_id = $_GET['edit'];
    
    try {
        $stmt = $pdo->prepare("
            SELECT f.*, s.first_name, s.last_name, s.student_number, c.name as class_name
            FROM fees f
            JOIN students s ON f.student_id = s.id
            LEFT JOIN classes c ON f.class_id = c.id
            WHERE f.id = ?
        ");
        $stmt->execute([$fee_id]);
        $edit_fee = $stmt->fetch();
    } catch (PDOException $e) {
        $error = "Error fetching fee details: " . $e->getMessage();
        error_log("Error fetching fee details: " . $e->getMessage());
    }
}
// Get current and previous month for statistics
$current_month = date('Y-m');
$previous_month = date('Y-m', strtotime('-1 month'));
// Get unpaid students for current month using enrollments table
$unpaid_current_month_query = $pdo->prepare("
    SELECT 
        s.id as student_id, 
        s.first_name, 
        s.last_name, 
        s.student_number,
        c.name as class_name, 
        c.class_fee as amount,
        e.id as enrollment_id
    FROM enrollments e
    JOIN students s ON e.student_id = s.id
    JOIN classes c ON e.class_id = c.id
    WHERE 
        e.enrollment_date <= LAST_DAY(CURRENT_DATE)
        AND NOT EXISTS (
            SELECT 1 FROM fees f 
            WHERE f.student_id = e.student_id 
            AND f.class_id = e.class_id 
            AND f.fee_month = ?
            AND f.status = 'paid'
        )
    ORDER BY c.name, s.last_name, s.first_name
");
$unpaid_current_month_query->execute([$current_month]);
$unpaid_current_month = $unpaid_current_month_query->fetchAll();
// Get unpaid students for previous month using enrollments table
$unpaid_previous_month_query = $pdo->prepare("
    SELECT 
        s.id as student_id, 
        s.first_name, 
        s.last_name, 
        s.student_number,
        c.name as class_name, 
        c.class_fee as amount,
        e.id as enrollment_id
    FROM enrollments e
    JOIN students s ON e.student_id = s.id
    JOIN classes c ON e.class_id = c.id
    WHERE 
        e.enrollment_date <= DATE_FORMAT(DATE_SUB(CURRENT_DATE, INTERVAL 1 MONTH), '%Y-%m-%01')
        AND NOT EXISTS (
            SELECT 1 FROM fees f 
            WHERE f.student_id = e.student_id 
            AND f.class_id = e.class_id 
            AND f.fee_month = ?
            AND f.status = 'paid'
        )
    ORDER BY c.name, s.last_name, s.first_name
");
$unpaid_previous_month_query->execute([$previous_month]);
$unpaid_previous_month = $unpaid_previous_month_query->fetchAll();
// Get fees awaiting approval
$pending_approval_query = $pdo->prepare("
    SELECT f.id, f.amount, f.payment_date, f.receipt_path, s.id as student_id, s.first_name, s.last_name, s.student_number, c.name as class_name
    FROM fees f
    JOIN students s ON f.student_id = s.id
    LEFT JOIN classes c ON f.class_id = c.id
    WHERE f.status = 'paid' AND f.approved = 0
    ORDER BY f.payment_date DESC, s.last_name, s.first_name
");
$pending_approval_query->execute();
$pending_approval = $pending_approval_query->fetchAll();
// Handle payment details search
$payment_details = [];
$search_student = isset($_GET['search_student']) ? trim($_GET['search_student']) : '';
$search_month = isset($_GET['search_month']) ? trim($_GET['search_month']) : '';
$search_class = isset($_GET['search_class']) ? trim($_GET['search_class']) : '';
$search_status = isset($_GET['search_status']) ? trim($_GET['search_status']) : '';
$view_payments = isset($_GET['view_payments']) ? true : false;
if ($view_payments || !empty($payment_details) || $search_student || $search_month || $search_class || $search_status) {
    $params = [];
    $where_conditions = [];
    
    // Base query - conditionally include student details
    if ($search_student) {
        // Include student details when student filter is used
        $sql = "
            SELECT 
                f.id,
                f.amount,
                f.payment_date,
                f.fee_month,
                f.approved,
                f.approved_at,
                f.created_at,
                f.updated_at,
                f.receipt_path,
                s.id as student_id,
                s.first_name,
                s.last_name,
                s.student_number,
                c.id as class_id,
                c.name as class_name,
                u.username as approved_by_name,
                cb.username as created_by_name,
                ub.username as updated_by_name
            FROM fees f
            JOIN students s ON f.student_id = s.id
            LEFT JOIN classes c ON f.class_id = c.id
            LEFT JOIN users u ON f.approved_by = u.id
            LEFT JOIN users cb ON f.created_by = cb.id
            LEFT JOIN users ub ON f.updated_by = ub.id
            WHERE f.status = 'paid'
        ";
        
        // Add student search condition
        $where_conditions[] = "(s.first_name LIKE ? OR s.last_name LIKE ? OR CONCAT(s.first_name, ' ', s.last_name) LIKE ? OR s.student_number LIKE ?)";
        $search_param = "%$search_student%";
        $params[] = $search_param;
        $params[] = $search_param;
        $params[] = $search_param;
        $params[] = $search_param;
    } else {
        // Don't include student details when student filter is not used
        $sql = "
            SELECT 
                f.id,
                f.amount,
                f.payment_date,
                f.fee_month,
                f.approved,
                f.approved_at,
                f.created_at,
                f.updated_at,
                f.receipt_path,
                NULL as student_id,
                NULL as first_name,
                NULL as last_name,
                NULL as student_number,
                c.id as class_id,
                c.name as class_name,
                u.username as approved_by_name,
                cb.username as created_by_name,
                ub.username as updated_by_name
            FROM fees f
            LEFT JOIN classes c ON f.class_id = c.id
            LEFT JOIN users u ON f.approved_by = u.id
            LEFT JOIN users cb ON f.created_by = cb.id
            LEFT JOIN users ub ON f.updated_by = ub.id
            WHERE f.status = 'paid'
        ";
    }
    
    // Add month search condition
    if ($search_month) {
        $where_conditions[] = "f.fee_month = ?";
        $params[] = $search_month;
    }
    
    // Add class search condition
    if ($search_class) {
        $where_conditions[] = "c.name LIKE ?";
        $params[] = "%$search_class%";
    }
    
    // Add status search condition
    if ($search_status !== '') {
        if ($search_status === 'approved') {
            $where_conditions[] = "f.approved = 1";
        } elseif ($search_status === 'pending') {
            $where_conditions[] = "f.approved = 0";
        }
    }
    
    // Combine where conditions
    if (!empty($where_conditions)) {
        $sql .= " AND " . implode(" AND ", $where_conditions);
    }
    
    // Add order by
    if ($search_student) {
        $sql .= " ORDER BY f.payment_date DESC, s.last_name, s.first_name";
    } else {
        $sql .= " ORDER BY f.payment_date DESC";
    }
    
    // Execute query
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $payment_details = $stmt->fetchAll();
}
// Get all students with enrollments for filter dropdown
$all_students = $pdo->query("
    SELECT DISTINCT s.id, s.first_name, s.last_name, s.student_number 
    FROM students s
    JOIN enrollments e ON s.id = e.student_id
    WHERE s.approved = 1
    ORDER BY s.last_name, s.first_name
")->fetchAll();
// Get all classes for filter dropdown
$all_classes = $pdo->query("SELECT id, name FROM classes ORDER BY name")->fetchAll();
// Get all months that have payments for filter dropdown
$months_with_payments = $pdo->query("
    SELECT DISTINCT fee_month 
    FROM fees 
    WHERE status = 'paid' 
    ORDER BY fee_month DESC
")->fetchAll();
// Get all students with enrollments for form dropdown
$students = $pdo->query("
    SELECT DISTINCT s.id, s.first_name, s.last_name, s.student_number 
    FROM students s
    JOIN enrollments e ON s.id = e.student_id
    WHERE s.approved = 1
    ORDER BY s.last_name, s.first_name
")->fetchAll();
// Get fee history for display
$fee_history = [];
if (isset($_GET['view_history'])) {
    $fee_id = $_GET['view_history'];
    
    try {
        $stmt = $pdo->prepare("
            SELECT fh.*, u.username as changed_by_name, s.first_name, s.last_name, s.student_number, c.name as class_name
            FROM fee_history fh
            JOIN users u ON fh.changed_by = u.id
            JOIN students s ON fh.student_id = s.id
            LEFT JOIN classes c ON fh.class_id = c.id
            WHERE fh.fee_id = ?
            ORDER BY fh.changed_at DESC
        ");
        $stmt->execute([$fee_id]);
        $fee_history = $stmt->fetchAll();
        
        // Get the current fee details
        $stmt = $pdo->prepare("
            SELECT f.*, s.first_name, s.last_name, s.student_number, c.name as class_name
            FROM fees f
            JOIN students s ON f.student_id = s.id
            LEFT JOIN classes c ON f.class_id = c.id
            WHERE f.id = ?
        ");
        $stmt->execute([$fee_id]);
        $current_fee = $stmt->fetch();
    } catch (PDOException $e) {
        $error = "Error fetching fee history: " . $e->getMessage();
        error_log("Error fetching fee history: " . $e->getMessage());
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Fees - Admin Panel</title>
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
        .btn-view-payments {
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
        .btn-view-payments:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.3);
        }
        .btn-view-payments i {
            margin-right: 8px;
        }
        .content-wrapper {
            display: grid;
            grid-template-columns: 1fr 400px;
            gap: 20px;
        }
        /* Fees List */
        .fees-list {
            background: white;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
        }
        .fees-list h2 {
            font-size: 20px;
            color: #333;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
        }
        .fees-list h2 i {
            margin-right: 10px;
            color: #667eea;
        }
        .fees-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
        }
        .fees-table th,
        .fees-table td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #e0e0e0;
            font-size: 13px;
        }
        .fees-table th {
            background: #f8f9fa;
            color: #555;
            font-weight: 600;
            font-size: 13px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .fees-table tr:hover {
            background: #f8f9fa;
        }
        .status-badge {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }
        .status-paid {
            background: #d4edda;
            color: #155724;
        }
        .status-pending {
            background: #fff3cd;
            color: #856404;
        }
        .status-approved {
            background: #d1ecf1;
            color: #0c5460;
        }
        .class-badge {
            padding: 2px 8px;
            border-radius: 10px;
            font-size: 10px;
            font-weight: 600;
            background: #e8f5e9;
            color: #2e7d32;
            margin-left: 5px;
        }
        .action-buttons {
            display: flex;
            gap: 8px;
        }
        .btn-mark-paid, .btn-approve, .btn-delete, .btn-edit {
            padding: 6px 12px;
            border: none;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
        }
        .btn-mark-paid {
            background: #6bcf7f;
            color: white;
        }
        .btn-mark-paid:hover {
            background: #5cb86e;
        }
        .btn-approve {
            background: #17a2b8;
            color: white;
        }
        .btn-approve:hover {
            background: #138496;
        }
        .btn-delete {
            background: #ff6b6b;
            color: white;
        }
        .btn-delete:hover {
            background: #ff5252;
        }
        .btn-edit {
            background: #ffc107;
            color: #333;
        }
        .btn-edit:hover {
            background: #e0a800;
        }
        .btn-history {
            background: #6f42c1;
            color: white;
        }
        .btn-history:hover {
            background: #5a32a3;
        }
        /* Form Container */
        .form-container {
            background: white;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            position: sticky;
            top: 20px;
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
        .form-group input,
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
        .form-group select:focus {
            outline: none;
            border-color: #667eea;
            background: white;
            box-shadow: 0 0 0 4px rgba(102, 126, 234, 0.1);
        }
        .file-upload {
            position: relative;
            display: inline-block;
            width: 100%;
        }
        .file-upload input[type=file] {
            position: absolute;
            opacity: 0;
            width: 100%;
            height: 100%;
            cursor: pointer;
        }
        .file-upload-label {
            display: block;
            padding: 12px 15px;
            border: 2px dashed #e1e5eb;
            border-radius: 10px;
            font-size: 14px;
            text-align: center;
            color: #666;
            cursor: pointer;
            transition: all 0.3s ease;
            background: #f8f9fa;
        }
        .file-upload-label:hover {
            border-color: #667eea;
            background: white;
        }
        .file-upload-label i {
            margin-right: 8px;
            color: #667eea;
        }
        .file-name {
            margin-top: 8px;
            font-size: 13px;
            color: #666;
            font-style: italic;
        }
        .month-selector {
            display: none;
            background: #f8f9fa;
            padding: 15px;
            border-radius: 10px;
            margin-top: 10px;
        }
        .month-selector.show {
            display: block;
        }
        .btn-submit {
            width: 100%;
            padding: 12px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            border-radius: 10px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            margin-top: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .btn-submit:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(102, 126, 234, 0.3);
        }
        .btn-submit:disabled {
            background: #ccc;
            cursor: not-allowed;
            transform: none;
            box-shadow: none;
        }
        .btn-submit i {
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
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        .success-message i {
            margin-right: 10px;
            font-size: 18px;
        }
        .error-message {
            background: #ffe6e6;
            color: #d63031;
            padding: 12px 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        .error-message i {
            margin-right: 10px;
            font-size: 18px;
        }
        .empty-state {
            text-align: center;
            padding: 40px;
            color: #999;
        }
        .empty-state i {
            font-size: 48px;
            margin-bottom: 15px;
            color: #ddd;
        }
        .section-title {
            font-size: 18px;
            color: #333;
            margin: 30px 0 15px;
            padding-bottom: 10px;
            border-bottom: 1px solid #eee;
        }
        .month-header {
            font-size: 16px;
            color: #555;
            margin: 20px 0 10px;
            font-weight: 600;
        }
        /* Payment Details Section */
        .payment-details {
            background: white;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            margin-bottom: 20px;
        }
        .filter-form {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 20px;
            padding: 20px;
            background: #f8f9fa;
            border-radius: 10px;
        }
        .filter-actions {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 15px;
        }
        .btn-reset {
            background: #6c757d;
            width: 100%;
            padding: 12px;
            color: white;
            border: none;
            border-radius: 10px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            margin-top: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .btn-reset:hover {
            background: #5a6268;
        }
        .btn-export {
            background: #28a745;
            width: 100%;
            padding: 12px;
            color: white;
            border: none;
            border-radius: 10px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            margin-top: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .btn-export:hover {
            background: #218838;
        }
        .results-info {
            color: #666;
            font-size: 14px;
            margin-bottom: 15px;
        }
        .fee-message {
            color: #ff6b6b;
            font-size: 14px;
            margin-top: 10px;
            display: none;
        }
        .fee-message.show {
            display: block;
        }
        /* Receipt Preview */
        .receipt-preview {
            max-width: 100px;
            max-height: 60px;
            border-radius: 4px;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        .receipt-preview:hover {
            transform: scale(1.05);
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        .receipt-link {
            color: #667eea;
            text-decoration: none;
            font-weight: 600;
            font-size: 12px;
            display: inline-flex;
            align-items: center;
        }
        .receipt-link:hover {
            text-decoration: underline;
        }
        .receipt-link i {
            margin-right: 5px;
        }
        .no-receipt {
            color: #999;
            font-style: italic;
            font-size: 12px;
        }
        /* Edit Modal */
        .modal {
            display: none;
            position: fixed;
            z-index: 2000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.5);
            overflow-y: auto;
        }
        .modal-content {
            background-color: #fff;
            margin: 5% auto;
            padding: 30px;
            border-radius: 15px;
            width: 90%;
            max-width: 600px;
            position: relative;
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
        }
        .close {
            position: absolute;
            right: 20px;
            top: 15px;
            font-size: 28px;
            font-weight: bold;
            color: #aaa;
            cursor: pointer;
        }
        .close:hover {
            color: #333;
        }
        .modal-header {
            margin-bottom: 25px;
            text-align: center;
        }
        .modal-header i {
            font-size: 48px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            margin-bottom: 15px;
        }
        .modal-header h2 {
            font-size: 24px;
            color: #333;
            margin-bottom: 5px;
        }
        .modal-header p {
            color: #666;
            font-size: 14px;
        }
        .existing-receipt {
            margin-bottom: 15px;
            padding: 10px;
            background: #f8f9fa;
            border-radius: 8px;
            font-size: 13px;
        }
        .existing-receipt strong {
            color: #555;
        }
        .existing-receipt img {
            max-width: 100px;
            max-height: 60px;
            border-radius: 4px;
            margin-top: 5px;
            cursor: pointer;
        }
        .existing-receipt a {
            color: #667eea;
            text-decoration: none;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            margin-top: 5px;
        }
        .existing-receipt a:hover {
            text-decoration: underline;
        }
        .existing-receipt a i {
            margin-right: 5px;
        }
        /* History Modal */
        .history-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }
        .history-table th,
        .history-table td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #e0e0e0;
            font-size: 13px;
        }
        .history-table th {
            background: #f8f9fa;
            color: #555;
            font-weight: 600;
            font-size: 13px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .history-table tr:hover {
            background: #f8f9fa;
        }
        .history-type-badge {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }
        .history-type-edit {
            background: #fff3cd;
            color: #856404;
        }
        .history-type-delete {
            background: #f8d7da;
            color: #721c24;
        }
        .history-details {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
        }
        .history-details h3 {
            font-size: 16px;
            margin-bottom: 10px;
            color: #333;
        }
        .history-details p {
            margin-bottom: 5px;
            font-size: 14px;
        }
        .history-details strong {
            color: #555;
        }
        /* Required field asterisk */
        .required {
            color: #e74c3c;
            font-weight: bold;
        }
        
        /* Media Queries */
        @media (max-width: 1024px) {
            .content-wrapper {
                grid-template-columns: 1fr;
            }
            .form-container {
                position: static;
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
            
            .fees-table {
                font-size: 12px;
            }
            
            .fees-table th,
            .fees-table td {
                padding: 8px 5px;
            }
            
            .action-buttons {
                flex-wrap: wrap;
            }
            
            .filter-form {
                grid-template-columns: 1fr;
            }
            
            .filter-actions {
                flex-direction: column;
                gap: 10px;
            }
            
            .modal-content {
                margin: 10% auto;
                padding: 20px;
                width: 95%;
            }
            
            .form-container {
                margin-top: 20px;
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
            
            .btn-view-payments {
                padding: 8px 15px;
                font-size: 13px;
            }
            
            .fees-list,
            .payment-details,
            .form-container {
                padding: 15px;
            }
            
            .fees-table {
                font-size: 11px;
            }
            
            .fees-table th,
            .fees-table td {
                padding: 6px 3px;
            }
            
            /* Make table more mobile-friendly */
            .fees-table {
                border: 0;
            }
            
            .fees-table thead {
                display: none;
            }
            
            .fees-table tbody tr {
                display: block;
                margin-bottom: 15px;
                border: 1px solid #eee;
                border-radius: 8px;
                padding: 10px;
                background: #fff;
            }
            
            .fees-table tbody td {
                display: flex;
                justify-content: space-between;
                align-items: center;
                padding: 8px 0;
                border: none;
                border-bottom: 1px solid #eee;
            }
            
            .fees-table tbody td:last-child {
                border-bottom: none;
            }
            
            .fees-table tbody td:before {
                content: attr(data-label);
                font-weight: bold;
                color: #667eea;
                margin-right: 10px;
                font-size: 11px;
            }
            
            .action-buttons {
                justify-content: center;
            }
            
            .btn-mark-paid, .btn-approve, .btn-delete, .btn-edit, .btn-history {
                padding: 5px 8px;
                font-size: 11px;
            }
            
            .modal-content {
                padding: 15px;
            }
            
            .modal-header h2 {
                font-size: 20px;
            }
            
            .form-group input,
            .form-group select {
                padding: 10px 12px;
                font-size: 13px;
            }
            
            .btn-submit {
                padding: 10px;
                font-size: 13px;
            }
            
            .success-message,
            .error-message {
                padding: 10px 15px;
                font-size: 13px;
            }
        }
    </style>
</head>
<body>
    <div class="dashboard-container">
        <!-- Sidebar -->
        <?PHP require_once '../admin/admin_sidebar.php'; ?>
        
        <!-- Main Content -->
        <main class="main-content">
            <!-- Mobile Header -->
            <div class="mobile-header">
                <h1>Manage Fees</h1>
                <button class="menu-toggle" id="menuToggle">
                    <i class="fas fa-bars"></i>
                </button>
            </div>
            
            <!-- Top Bar -->
            <div class="top-bar">
                <div class="welcome-text">
                    <h1>Manage Fees</h1>
                    <p>Track and manage student fee payments</p>
                </div>
                <a href="?view_payments=1" class="btn-view-payments">
                    <i class="fas fa-search"></i> View Payment Details
                </a>
            </div>
            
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
            
            <!-- Payment Details Section -->
            <?php if ($view_payments || !empty($payment_details) || $search_student || $search_month || $search_class || $search_status): ?>
                <div class="payment-details">
                    <h2><i class="fas fa-file-invoice-dollar"></i> Payment Details</h2>
                    
                    <!-- Filter Form -->
                    <form method="GET" class="filter-form">
                        <input type="hidden" name="view_payments" value="1">
                        <div class="form-group">
                            <label for="search_student">Student</label>
                            <select id="search_student" name="search_student">
                                <option value="" <?= (!isset($_GET['search_student']) || empty($_GET['search_student'])) ? 'selected' : '' ?>>--All Students--</option>
                                <?php foreach ($all_students as $student): ?>
                                    <option value="<?= htmlspecialchars($student['student_number']) ?>" 
                                            <?= (isset($_GET['search_student']) && $_GET['search_student'] == $student['student_number']) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($student['student_number']) ?> - <?= $student['first_name'] ?> <?= $student['last_name'] ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label for="search_month">Month</label>
                            <select id="search_month" name="search_month">
                                <option value="">--All Months--</option>
                                <?php foreach ($months_with_payments as $month): ?>
                                    <option value="<?= $month['fee_month'] ?>" 
                                            <?= (isset($_GET['search_month']) && $_GET['search_month'] == $month['fee_month']) ? 'selected' : '' ?>>
                                        <?= date('F Y', strtotime($month['fee_month'] . '-01')) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label for="search_class">Class</label>
                            <select id="search_class" name="search_class">
                                <option value="">--All Classes--</option>
                                <?php foreach ($all_classes as $class): ?>
                                    <option value="<?= $class['name'] ?>" 
                                            <?= (isset($_GET['search_class']) && $_GET['search_class'] == $class['name']) ? 'selected' : '' ?>>
                                        <?= $class['name'] ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label for="search_status">Status</label>
                            <select id="search_status" name="search_status">
                                <option value="">--All Status--</option>
                                <option value="approved" <?= (isset($_GET['search_status']) && $_GET['search_status'] == 'approved') ? 'selected' : '' ?>>Approved</option>
                                <option value="pending" <?= (isset($_GET['search_status']) && $_GET['search_status'] == 'pending') ? 'selected' : '' ?>>Pending Approval</option>
                            </select>
                        </div>
                        
                        <div class="filter-actions">
                            <button type="submit" class="btn-submit">
                                <i class="fas fa-search"></i> Search
                            </button>
                            <a href="?view_payments=1" class="btn-reset">
                                <i class="fas fa-times"></i> Reset
                            </a>
                            <button type="button" class="btn-export" onclick="exportToCSV()">
                                <i class="fas fa-download"></i> CSV
                            </button>
                        </div>
                    </form>
                    
                    <!-- Results Info -->
                    <div class="results-info">
                        Showing <?= count($payment_details) ?> payment records
                    </div>
                    
                    <!-- Payment Details Table -->
                    <?php if (empty($payment_details)): ?>
                        <div class="empty-state">
                            <i class="fas fa-search"></i>
                            <p>No payment records found matching your search criteria.</p>
                        </div>
                    <?php else: ?>
                        <div class="table-container">
                            <table class="fees-table">
                                <thead>
                                    <tr>
                                        <?php if ($search_student): ?>
                                            <th>Student</th>
                                        <?php endif; ?>
                                        <th>Class</th>
                                        <th>Amount</th>
                                        <th>Payment Date</th>
                                        <th>Fee Month</th>
                                        <th>Receipt</th>
                                        <th>Status</th>
                                        <th>Approved By</th>
                                        <th>Approved At</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($payment_details as $payment): ?>
                                        <tr>
                                            <?php if ($search_student): ?>
                                                <td data-label="Student">
                                                    <div style="font-weight: 600;"><?= $payment['student_number'] ?> - <?= $payment['first_name'] ?> <?= $payment['last_name'] ?></div>
                                                </td>
                                            <?php endif; ?>
                                            <td data-label="Class">
                                                <?php if ($payment['class_name']): ?>
                                                    <span class="class-badge"><?= $payment['class_name'] ?></span>
                                                <?php else: ?>
                                                    <span style="color: #999;">General Fee</span>
                                                <?php endif; ?>
                                            </td>
                                            <td data-label="Amount">Rs.<?= number_format($payment['amount'], 2) ?></td>
                                            <td data-label="Payment Date"><?= date('M d, Y', strtotime($payment['payment_date'])) ?></td>
                                            <td data-label="Fee Month"><?= date('F Y', strtotime($payment['fee_month'] . '-01')) ?></td>
                                            <td data-label="Receipt">
                                                <?php if ($payment['receipt_path']): ?>
                                                    <?php 
                                                    $file_ext = pathinfo($payment['receipt_path'], PATHINFO_EXTENSION);
                                                    if (in_array(strtolower($file_ext), ['jpg', 'jpeg', 'png'])): ?>
                                                        <img src="<?= $payment['receipt_path'] ?>" alt="Receipt" class="receipt-preview" onclick="window.open('<?= $payment['receipt_path'] ?>', '_blank')">
                                                    <?php else: ?>
                                                        <a href="<?= $payment['receipt_path'] ?>" target="_blank" class="receipt-link">
                                                            <i class="fas fa-file-pdf"></i> View PDF
                                                        </a>
                                                    <?php endif; ?>
                                                <?php else: ?>
                                                    <span class="no-receipt">No receipt</span>
                                                <?php endif; ?>
                                            </td>
                                            <td data-label="Status">
                                                <?php if ($payment['approved']): ?>
                                                    <span class="status-badge status-approved">Approved</span>
                                                <?php else: ?>
                                                    <span class="status-badge status-pending">Pending Approval</span>
                                                <?php endif; ?>
                                            </td>
                                            <td data-label="Approved By"><?= $payment['approved_by_name'] ?: '-' ?></td>
                                            <td data-label="Approved At">
                                                <?php if ($payment['approved_at']): ?>
                                                    <?= date('M d, Y H:i', strtotime($payment['approved_at'])) ?>
                                                <?php else: ?>
                                                    -
                                                <?php endif; ?>
                                            </td>
                                            <td data-label="Actions">
                                                <div class="action-buttons">
                                                    <a href="?edit=<?= $payment['id'] ?>&view_payments=1" class="btn-edit" title="Edit">
                                                        <i class="fas fa-edit"></i>
                                                    </a>
                                                    <a href="?delete=<?= $payment['id'] ?>&view_payments=1" class="btn-delete" onclick="return confirm('Are you sure you want to delete this fee record?')" title="Delete">
                                                        <i class="fas fa-trash"></i>
                                                    </a>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            
            <div class="content-wrapper">
                <!-- Fees List -->
                <div class="fees-list">
                    <h2><i class="fas fa-file-invoice-dollar"></i> Fee Management</h2>
                    
                    <!-- Pending Approval Section -->
                    <h3 class="section-title">Payments Pending Approval</h3>
                    <?php if (empty($pending_approval)): ?>
                        <div class="empty-state">
                            <i class="fas fa-clock"></i>
                            <p>No payments pending approval</p>
                        </div>
                    <?php else: ?>
                        <div class="table-container">
                            <table class="fees-table">
                                <thead>
                                    <tr>
                                        <th>Student</th>
                                        <th>Class</th>
                                        <th>Amount</th>
                                        <th>Payment Date</th>
                                        <th>Receipt</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($pending_approval as $fee): ?>
                                        <tr>
                                            <td data-label="Student">
                                                <div style="font-weight: 600;"><?= $fee['student_number'] ?> - <?= $fee['first_name'] ?> <?= $fee['last_name'] ?></div>
                                            </td>
                                            <td data-label="Class">
                                                <?php if ($fee['class_name']): ?>
                                                    <span class="class-badge"><?= $fee['class_name'] ?></span>
                                                <?php else: ?>
                                                    <span style="color: #999;">General Fee</span>
                                                <?php endif; ?>
                                            </td>
                                            <td data-label="Amount">Rs.<?= number_format($fee['amount'], 2) ?></td>
                                            <td data-label="Payment Date"><?= date('M d, Y', strtotime($fee['payment_date'])) ?></td>
                                            <td data-label="Receipt">
                                                <?php if ($fee['receipt_path']): ?>
                                                    <?php 
                                                    $file_ext = pathinfo($fee['receipt_path'], PATHINFO_EXTENSION);
                                                    if (in_array(strtolower($file_ext), ['jpg', 'jpeg', 'png'])): ?>
                                                        <img src="<?= $fee['receipt_path'] ?>" alt="Receipt" class="receipt-preview" onclick="window.open('<?= $fee['receipt_path'] ?>', '_blank')">
                                                    <?php else: ?>
                                                        <a href="<?= $fee['receipt_path'] ?>" target="_blank" class="receipt-link">
                                                            <i class="fas fa-file-pdf"></i> View PDF
                                                        </a>
                                                    <?php endif; ?>
                                                <?php else: ?>
                                                    <span class="no-receipt">No receipt</span>
                                                <?php endif; ?>
                                            </td>
                                            <td data-label="Actions">
                                                <div class="action-buttons">
                                                    <a href="?edit=<?= $fee['id'] ?>&view_payments=1" class="btn-edit">
                                                        <i class="fas fa-edit"></i>
                                                    </a>
                                                    <a href="?approve=<?= $fee['id'] ?>&view_payments=1" class="btn-approve">
                                                        <i class="fas fa-check"></i>
                                                    </a>
                                                    <a href="?delete=<?= $fee['id'] ?>&view_payments=1" class="btn-delete" onclick="return confirm('Are you sure you want to delete this fee record?')">
                                                        <i class="fas fa-trash"></i>
                                                    </a>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                    
                    <!-- Unpaid Students Section -->
                    <h3 class="section-title">Unpaid Students</h3>
                    
                    <!-- Current Month -->
                    <div class="month-header"><?= date('F Y') ?></div>
                    <?php if (empty($unpaid_current_month)): ?>
                        <div class="empty-state">
                            <i class="fas fa-user-check"></i>
                            <p>All students have paid for this month</p>
                        </div>
                    <?php else: ?>
                        <div class="table-container">
                            <table class="fees-table">
                                <thead>
                                    <tr>
                                        <th>Student</th>
                                        <th>Class</th>
                                        <th>Amount</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($unpaid_current_month as $fee): ?>
                                        <tr>
                                            <td data-label="Student">
                                                <div style="font-weight: 600;"><?= $fee['student_number'] ?> - <?= $fee['first_name'] ?> <?= $fee['last_name'] ?></div>
                                            </td>
                                            <td data-label="Class">
                                                <?php if ($fee['class_name']): ?>
                                                    <span class="class-badge"><?= $fee['class_name'] ?></span>
                                                <?php else: ?>
                                                    <span style="color: #999;">General Fee</span>
                                                <?php endif; ?>
                                            </td>
                                            <td data-label="Amount">Rs.<?= number_format($fee['amount'], 2) ?></td>
                                            <td data-label="Actions">
                                                <div class="action-buttons">
                                                    <a href="?mark_paid=<?= $fee['enrollment_id'] ?>&view_payments=1" class="btn-mark-paid">
                                                        <i class="fas fa-money-bill"></i> Mark Paid
                                                    </a>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                    
                    <!-- Previous Month -->
                    <div class="month-header"><?= date('F Y', strtotime('-1 month')) ?></div>
                    <?php if (empty($unpaid_previous_month)): ?>
                        <div class="empty-state">
                            <i class="fas fa-user-check"></i>
                            <p>All students have paid for this month</p>
                        </div>
                    <?php else: ?>
                        <div class="table-container">
                            <table class="fees-table">
                                <thead>
                                    <tr>
                                        <th>Student</th>
                                        <th>Class</th>
                                        <th>Amount</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($unpaid_previous_month as $fee): ?>
                                        <tr>
                                            <td data-label="Student">
                                                <div style="font-weight: 600;"><?= $fee['student_number'] ?> - <?= $fee['first_name'] ?> <?= $fee['last_name'] ?></div>
                                            </td>
                                            <td data-label="Class">
                                                <?php if ($fee['class_name']): ?>
                                                    <span class="class-badge"><?= $fee['class_name'] ?></span>
                                                <?php else: ?>
                                                    <span style="color: #999;">General Fee</span>
                                                <?php endif; ?>
                                            </td>
                                            <td data-label="Amount">Rs.<?= number_format($fee['amount'], 2) ?></td>
                                            <td data-label="Actions">
                                                <div class="action-buttons">
                                                    <a href="?mark_paid=<?= $fee['enrollment_id'] ?>&view_payments=1" class="btn-mark-paid">
                                                        <i class="fas fa-money-bill"></i> Mark Paid
                                                    </a>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
                
                <!-- Form Container -->
                <div class="form-container">
                    <div class="form-header">
                        <i class="fas fa-plus-circle"></i>
                        <h2>Add Monthly Fee</h2>
                        <p>Create a new monthly fee record for a student</p>
                    </div>
                    <form method="POST" id="feeForm" enctype="multipart/form-data">
                        <div class="form-group">
                            <label for="student_id">Student <span class="required">*</span></label>
                            <select id="student_id" name="student_id" required>
                                <option value="">--Select Student--</option>
                                <?php foreach ($students as $student): ?>
                                    <option value="<?= $student['id'] ?>">
                                        <?= htmlspecialchars($student['student_number']) ?> - <?= $student['first_name'] ?> <?= $student['last_name'] ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="class_id">Class <span class="required">*</span></label>
                            <select id="class_id" name="class_id" required>
                                <option value="">--Select Class--</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="amount">Amount <span class="required">*</span></label>
                            <input type="number" id="amount" name="amount" placeholder="0.00" step="0.01" min="0" required>
                        </div>
                        <div class="form-group">
                            <label for="receipt">Receipt (Optional)</label>
                            <div class="file-upload">
                                <input type="file" id="receipt" name="receipt" accept="image/*,.pdf">
                                <label for="receipt" class="file-upload-label">
                                    <i class="fas fa-cloud-upload-alt"></i> Click to upload receipt
                                </label>
                                <div id="fileName" class="file-name"></div>
                            </div>
                        </div>
                        <div id="monthSelector" class="month-selector">
                            <div class="form-group">
                                <label for="fee_month">Fee Month <span class="required">*</span></label>
                                <input type="month" id="fee_month" name="fee_month" required>
                            </div>
                            <div id="feeMessage" class="fee-message">
                                Fee for this month has already been paid.
                            </div>
                        </div>
                        <button type="submit" name="add_fee" class="btn-submit" id="submitBtn">
                            <i class="fas fa-plus"></i> Add Fee
                        </button>
                    </form>
                </div>
            </div>
        </main>
    </div>
    
    <!-- Edit Fee Modal -->
    <div id="editFeeModal" class="modal">
        <div class="modal-content">
            <span class="close">&times;</span>
            <div class="modal-header">
                <i class="fas fa-edit"></i>
                <h2>Edit Fee Details</h2>
                <p>Update the payment information below</p>
            </div>
            <?php if ($edit_fee): ?>
                <form method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="fee_id" value="<?= $edit_fee['id'] ?>">
                    <input type="hidden" name="existing_receipt" value="<?= $edit_fee['receipt_path'] ?>">
                    
                    <div class="form-group">
                        <label>Student</label>
                        <input type="text" value="<?= $edit_fee['student_number'] ?> - <?= $edit_fee['first_name'] ?> <?= $edit_fee['last_name'] ?>" readonly>
                    </div>
                    
                    <div class="form-group">
                        <label>Class</label>
                        <input type="text" value="<?= $edit_fee['class_name'] ?: 'General Fee' ?>" readonly>
                    </div>
                    
                    <div class="form-group">
                        <label for="edit_amount">Amount <span class="required">*</span></label>
                        <input type="number" id="edit_amount" name="amount" value="<?= $edit_fee['amount'] ?>" step="0.01" min="0" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="edit_payment_date">Payment Date <span class="required">*</span></label>
                        <input type="date" id="edit_payment_date" name="payment_date" value="<?= $edit_fee['payment_date'] ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="edit_fee_month">Fee Month <span class="required">*</span></label>
                        <input type="month" id="edit_fee_month" name="fee_month" value="<?= $edit_fee['fee_month'] ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label>Current Receipt</label>
                        <div class="existing-receipt">
                            <?php if ($edit_fee['receipt_path']): ?>
                                <strong>Existing Receipt:</strong>
                                <?php 
                                $file_ext = pathinfo($edit_fee['receipt_path'], PATHINFO_EXTENSION);
                                if (in_array(strtolower($file_ext), ['jpg', 'jpeg', 'png'])): ?>
                                    <img src="<?= $edit_fee['receipt_path'] ?>" alt="Receipt" onclick="window.open('<?= $edit_fee['receipt_path'] ?>', '_blank')">
                                <?php else: ?>
                                    <a href="<?= $edit_fee['receipt_path'] ?>" target="_blank">
                                        <i class="fas fa-file-pdf"></i> View PDF
                                    </a>
                                <?php endif; ?>
                                <p style="margin-top: 5px; font-size: 12px; color: #666;">Upload a new receipt to replace this one</p>
                            <?php else: ?>
                                <p style="color: #999;">No receipt uploaded</p>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="edit_receipt">New Receipt (Optional)</label>
                        <div class="file-upload">
                            <input type="file" id="edit_receipt" name="receipt" accept="image/*,.pdf">
                            <label for="edit_receipt" class="file-upload-label">
                                <i class="fas fa-cloud-upload-alt"></i> Click to upload new receipt
                            </label>
                            <div id="editFileName" class="file-name"></div>
                        </div>
                    </div>
                    
                    <button type="submit" name="update_fee" class="btn-submit">
                        <i class="fas fa-save"></i> Update Fee
                    </button>
                </form>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Fee History Modal -->
    <div id="feeHistoryModal" class="modal">
        <div class="modal-content">
            <span class="close">&times;</span>
            <div class="modal-header">
                <i class="fas fa-history"></i>
                <h2>Fee History</h2>
                <p>View the change history for this fee record</p>
            </div>
            <?php if (isset($current_fee)): ?>
                <div class="history-details">
                    <h3>Current Fee Details</h3>
                    <p><strong>Student:</strong> <?= $current_fee['student_number'] ?> - <?= $current_fee['first_name'] ?> <?= $current_fee['last_name'] ?></p>
                    <p><strong>Class:</strong> <?= $current_fee['class_name'] ?: 'General Fee' ?></p>
                    <p><strong>Amount:</strong> Rs.<?= number_format($current_fee['amount'], 2) ?></p>
                    <p><strong>Payment Date:</strong> <?= date('M d, Y', strtotime($current_fee['payment_date'])) ?></p>
                    <p><strong>Fee Month:</strong> <?= date('F Y', strtotime($current_fee['fee_month'] . '-01')) ?></p>
                    <p><strong>Status:</strong> <?= $current_fee['approved'] ? 'Approved' : 'Pending Approval' ?></p>
                </div>
                
                <?php if (empty($fee_history)): ?>
                    <div class="empty-state">
                        <i class="fas fa-history"></i>
                        <p>No history records found for this fee.</p>
                    </div>
                <?php else: ?>
                    <div class="table-container">
                        <table class="history-table">
                            <thead>
                                <tr>
                                    <th>Change Type</th>
                                    <th>Changed By</th>
                                    <th>Changed At</th>
                                    <th>Previous Amount</th>
                                    <th>Previous Payment Date</th>
                                    <th>Previous Fee Month</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($fee_history as $history): ?>
                                    <tr>
                                        <td data-label="Change Type">
                                            <span class="history-type-badge history-type-<?= $history['change_type'] ?>">
                                                <?= ucfirst($history['change_type']) ?>
                                            </span>
                                        </td>
                                        <td data-label="Changed By"><?= $history['changed_by_name'] ?></td>
                                        <td data-label="Changed At"><?= date('M d, Y H:i', strtotime($history['changed_at'])) ?></td>
                                        <td data-label="Previous Amount">Rs.<?= number_format($history['amount'], 2) ?></td>
                                        <td data-label="Previous Payment Date"><?= date('M d, Y', strtotime($history['payment_date'])) ?></td>
                                        <td data-label="Previous Fee Month"><?= date('F Y', strtotime($history['fee_month'] . '-01')) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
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
        
        // Handle student selection to populate classes
        const studentSelect = document.getElementById('student_id');
        const classSelect = document.getElementById('class_id');
        const amountInput = document.getElementById('amount');
        const monthSelector = document.getElementById('monthSelector');
        const feeMonthInput = document.getElementById('fee_month');
        const feeMessage = document.getElementById('feeMessage');
        const submitBtn = document.getElementById('submitBtn');
        const receiptInput = document.getElementById('receipt');
        const fileName = document.getElementById('fileName');
        
        // Display selected file name
        receiptInput.addEventListener('change', function() {
            if (this.files && this.files[0]) {
                fileName.textContent = `Selected: ${this.files[0].name}`;
            } else {
                fileName.textContent = '';
            }
        });
        
        studentSelect.addEventListener('change', function() {
            const studentId = this.value;
            
            if (studentId) {
                // Fetch classes for this student
                fetch(`get_student_classes.php?student_id=${studentId}`)
                    .then(response => response.json())
                    .then(data => {
                        // Clear existing options
                        classSelect.innerHTML = '<option value="">--Select Class--</option>';
                        
                        // Add class options
                        data.forEach(classItem => {
                            const option = document.createElement('option');
                            option.value = classItem.id;
                            option.textContent = `${classItem.name} - Rs. ${classItem.class_fee}`;
                            option.setAttribute('data-fee', classItem.class_fee);
                            option.setAttribute('data-payment-method', classItem.fee_payment_method);
                            classSelect.appendChild(option);
                        });
                    })
                    .catch(error => console.error('Error fetching classes:', error));
            } else {
                // Reset class dropdown if no student selected
                classSelect.innerHTML = '<option value="">--Select Class--</option>';
                monthSelector.classList.remove('show');
            }
        });
        
        // Handle class selection to populate amount and show month selector
        classSelect.addEventListener('change', function() {
            const selectedOption = this.options[this.selectedIndex];
            const classFee = selectedOption.getAttribute('data-fee');
            const paymentMethod = selectedOption.getAttribute('data-payment-method');
            
            if (classFee) {
                amountInput.value = classFee;
            }
            
            // Show month selector if a class is selected
            if (this.value !== "") {
                monthSelector.classList.add('show');
                
                // Set default month to current month
                const currentDate = new Date();
                const currentYear = currentDate.getFullYear();
                const currentMonth = String(currentDate.getMonth() + 1).padStart(2, '0');
                feeMonthInput.value = `${currentYear}-${currentMonth}`;
                
                // Check if fee for this month already exists
                checkFeeExists();
                
                // If it's a monthly payment class, set minimum to 6 months ago
                if (paymentMethod === 'monthly') {
                    // For demo purposes, we'll set min to 6 months ago
                    const minDate = new Date();
                    minDate.setMonth(minDate.getMonth() - 6);
                    const minYear = minDate.getFullYear();
                    const minMonth = String(minDate.getMonth() + 1).padStart(2, '0');
                    feeMonthInput.setAttribute('min', `${minYear}-${minMonth}`);
                }
            } else {
                monthSelector.classList.remove('show');
            }
        });
        
        // Check if fee for selected month already exists
        feeMonthInput.addEventListener('change', checkFeeExists);
        
        function checkFeeExists() {
            const studentId = studentSelect.value;
            const classId = classSelect.value;
            const feeMonth = feeMonthInput.value;
            
            if (studentId && classId && feeMonth) {
                fetch(`check_fee_exists.php?student_id=${studentId}&class_id=${classId}&fee_month=${feeMonth}`)
                    .then(response => response.json())
                    .then(data => {
                        if (data.exists) {
                            feeMessage.classList.add('show');
                            submitBtn.disabled = true;
                        } else {
                            feeMessage.classList.remove('show');
                            submitBtn.disabled = false;
                        }
                    })
                    .catch(error => console.error('Error checking fee:', error));
            }
        }
        
        // Form validation
        const form = document.getElementById('feeForm');
        form.addEventListener('submit', function(e) {
            const amount = document.getElementById('amount').value;
            const studentId = document.getElementById('student_id').value;
            const classId = document.getElementById('class_id').value;
            const feeMonth = document.getElementById('fee_month').value;
            
            if (studentId === '') {
                e.preventDefault();
                alert('Please select a student');
                return;
            }
            
            if (classId === '') {
                e.preventDefault();
                alert('Please select a class');
                return;
            }
            
            if (amount <= 0) {
                e.preventDefault();
                alert('Amount must be greater than 0');
                return;
            }
            
            if (feeMonth === '') {
                e.preventDefault();
                alert('Please select a fee month');
                return;
            }
            
            // Check if file is selected and validate size
            if (receiptInput.files && receiptInput.files[0]) {
                const fileSize = receiptInput.files[0].size;
                const maxSize = 5 * 1024 * 1024; // 5MB
                
                if (fileSize > maxSize) {
                    e.preventDefault();
                    alert('File size must be less than 5MB');
                    return;
                }
            }
            
            // Check if fee already exists (double check)
            if (submitBtn.disabled) {
                e.preventDefault();
                alert('Fee for this month has already been paid.');
                return;
            }
        });
        
        // Export to CSV function
        function exportToCSV() {
            const table = document.querySelector('.payment-details .fees-table');
            if (!table) return;
            
            const rows = table.querySelectorAll('tr');
            let csv = [];
            
            // Get headers
            const headers = [];
            const headerCells = rows[0].querySelectorAll('th');
            headerCells.forEach(cell => {
                headers.push(cell.textContent.trim());
            });
            csv.push(headers.join(','));
            
            // Get data rows
            for (let i = 1; i < rows.length; i++) {
                const row = [];
                const cells = rows[i].querySelectorAll('td');
                cells.forEach(cell => {
                    row.push('"' + cell.textContent.trim() + '"');
                });
                csv.push(row.join(','));
            }
            
            // Create download link
            const csvContent = csv.join('\n');
            const blob = new Blob([csvContent], { type: 'text/csv' });
            const url = window.URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.setAttribute('hidden', '');
            a.setAttribute('href', url);
            a.setAttribute('download', 'payment_details.csv');
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
        }
        
        // Modal functionality
        const editModal = document.getElementById('editFeeModal');
        const historyModal = document.getElementById('feeHistoryModal');
        const closeBtns = document.querySelectorAll('.close');
        const editReceiptInput = document.getElementById('edit_receipt');
        const editFileName = document.getElementById('editFileName');
        
        // Display selected file name for edit modal
        if (editReceiptInput) {
            editReceiptInput.addEventListener('change', function() {
                if (this.files && this.files[0]) {
                    editFileName.textContent = `Selected: ${this.files[0].name}`;
                } else {
                    editFileName.textContent = '';
                }
            });
        }
        
        // Open edit modal if edit parameter is in URL
        if (window.location.search.indexOf('edit=') > -1) {
            editModal.style.display = 'block';
        }
        
        // Open history modal if view_history parameter is in URL
        if (window.location.search.indexOf('view_history=') > -1) {
            historyModal.style.display = 'block';
        }
        
        // Close modal when clicking on close button
        closeBtns.forEach(btn => {
            btn.onclick = function() {
                editModal.style.display = 'none';
                historyModal.style.display = 'none';
                // Remove edit and view_history parameters from URL
                const url = new URL(window.location);
                url.searchParams.delete('edit');
                url.searchParams.delete('view_history');
                window.history.replaceState({}, '', url);
            }
        });
        
        // Close modal when clicking outside of it
        window.onclick = function(event) {
            if (event.target == editModal) {
                editModal.style.display = 'none';
                // Remove edit parameter from URL
                const url = new URL(window.location);
                url.searchParams.delete('edit');
                window.history.replaceState({}, '', url);
            }
            if (event.target == historyModal) {
                historyModal.style.display = 'none';
                // Remove view_history parameter from URL
                const url = new URL(window.location);
                url.searchParams.delete('view_history');
                window.history.replaceState({}, '', url);
            }
        }
    </script>
</body>
</html>