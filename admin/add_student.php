<?php
// add_student.php
// Admin page for managing students

// Include database configuration
require_once '../config/db.php';

// Initialize variables
$message = '';
$message_type = '';
$students = [];
$student_data = [];
$edit_mode = false;
$edit_id = null;

// Check if admin is logged in
if (!isset($_GET['admin_token']) || $_GET['admin_token'] !== 'admin123') {
    header("Location: admin_login.php");
    exit();
}

// Get all students with statistics
$sql = "SELECT 
            s.*,
            COUNT(DISTINCT c.candidate_id) as is_candidate,
            COUNT(DISTINCT v.vote_id) as has_voted_count
        FROM students s
        LEFT JOIN candidates c ON s.student_number = c.student_number
        LEFT JOIN votes v ON s.student_number = v.student_number
        GROUP BY s.student_number
        ORDER BY s.user_name";
$students = dbQuery($sql);

// Departments for dropdown
$departments = ['IS', 'CS', 'SE', 'IT', 'Other'];
$year_levels = ['1st Year', '2nd Year', '3rd Year', '4th Year', '5th Year', 'Graduate'];

// Handle form submission for adding/editing
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $student_number = trim($_POST['student_number'] ?? '');
    $user_name = trim($_POST['user_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $department = trim($_POST['department'] ?? '');
    $year_level = trim($_POST['year_level'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    $has_voted = isset($_POST['has_voted']) ? 1 : 0;
    
    $errors = [];
    
    // Validation
    if (empty($student_number)) {
        $errors[] = "Student number is required";
    } elseif (strlen($student_number) > 100) {
        $errors[] = "Student number must be less than 100 characters";
    }
    
    if (empty($user_name)) {
        $errors[] = "Student name is required";
    } elseif (strlen($user_name) > 100) {
        $errors[] = "Student name must be less than 100 characters";
    }
    
    if (empty($email)) {
        $errors[] = "Email is required";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Invalid email format";
    } elseif (strlen($email) > 100) {
        $errors[] = "Email must be less than 100 characters";
    }
    
    if (empty($department)) {
        $errors[] = "Department is required";
    }
    
    if (empty($year_level)) {
        $errors[] = "Year level is required";
    }
    
    // Password validation (only for new students or when changing password)
    $is_new_student = !isset($_POST['original_student_number']);
    if ($is_new_student) {
        if (empty($password)) {
            $errors[] = "Password is required for new students";
        } elseif (strlen($password) < 8) {
            $errors[] = "Password must be at least 8 characters";
        } elseif ($password !== $confirm_password) {
            $errors[] = "Passwords do not match";
        }
    } elseif (!empty($password)) {
        // Password change for existing student
        if (strlen($password) < 8) {
            $errors[] = "Password must be at least 8 characters";
        } elseif ($password !== $confirm_password) {
            $errors[] = "Passwords do not match";
        }
    }
    
    // Check for duplicate student number (excluding current student in edit mode)
    if (!empty($student_number)) {
        $sql = "SELECT COUNT(*) as count FROM students WHERE student_number = ?";
        $params = [$student_number];
        $types = "s";
        
        if (isset($_POST['original_student_number'])) {
            $original_student_number = $_POST['original_student_number'];
            $sql .= " AND student_number != ?";
            $params[] = $original_student_number;
            $types .= "s";
        }
        
        $duplicate_check = dbQuery($sql, $params, $types);
        
        if (!empty($duplicate_check) && $duplicate_check[0]['count'] > 0) {
            $errors[] = "Student number already exists";
        }
    }
    
    // Check for duplicate email
    if (!empty($email)) {
        $sql = "SELECT COUNT(*) as count FROM students WHERE email = ?";
        $params = [$email];
        $types = "s";
        
        if (isset($_POST['original_student_number'])) {
            $sql .= " AND student_number != ?";
            $params[] = $_POST['original_student_number'];
            $types .= "s";
        }
        
        $duplicate_email = dbQuery($sql, $params, $types);
        
        if (!empty($duplicate_email) && $duplicate_email[0]['count'] > 0) {
            $errors[] = "Email already exists";
        }
    }
    
    if (empty($errors)) {
        try {
            dbBeginTransaction();
            
            if (isset($_POST['original_student_number']) && $edit_mode) {
                // Update existing student
                $original_student_number = $_POST['original_student_number'];
                
                // Build SQL based on whether password is being changed
                if (!empty($password)) {
                    // Hash the password (in production, always hash passwords)
                    // For now, storing as plain text as per sample data
                    // $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                    $hashed_password = $password;
                    
                    $sql = "UPDATE students SET 
                            student_number = ?, 
                            user_name = ?, 
                            email = ?, 
                            department = ?, 
                            year_level = ?, 
                            password = ?, 
                            has_voted = ? 
                            WHERE student_number = ?";
                    
                    $params = [$student_number, $user_name, $email, $department, $year_level, $hashed_password, $has_voted, $original_student_number];
                    $types = "ssssssis";
                } else {
                    $sql = "UPDATE students SET 
                            student_number = ?, 
                            user_name = ?, 
                            email = ?, 
                            department = ?, 
                            year_level = ?, 
                            has_voted = ? 
                            WHERE student_number = ?";
                    
                    $params = [$student_number, $user_name, $email, $department, $year_level, $has_voted, $original_student_number];
                    $types = "sssssis";
                }
                
                $result = dbQuery($sql, $params, $types);
                
                if ($result && $result['affected_rows'] > 0) {
                    dbCommit();
                    $message = "Student updated successfully!";
                    $message_type = "success";
                    $edit_mode = false;
                    $_POST = [];
                    
                    // Refresh students list
                    $students = dbQuery("SELECT s.*,
                        COUNT(DISTINCT c.candidate_id) as is_candidate,
                        COUNT(DISTINCT v.vote_id) as has_voted_count
                        FROM students s
                        LEFT JOIN candidates c ON s.student_number = c.student_number
                        LEFT JOIN votes v ON s.student_number = v.student_number
                        GROUP BY s.student_number
                        ORDER BY s.user_name");
                } else {
                    throw new Exception("Failed to update student");
                }
                
            } else {
                // Insert new student
                // Hash the password (in production, always hash passwords)
                // For now, storing as plain text as per sample data
                // $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                $hashed_password = $password;
                
                $sql = "INSERT INTO students (student_number, user_name, email, department, year_level, password, has_voted) 
                        VALUES (?, ?, ?, ?, ?, ?, ?)";
                
                $params = [$student_number, $user_name, $email, $department, $year_level, $hashed_password, $has_voted];
                $types = "ssssssi";
                
                $result = dbQuery($sql, $params, $types);
                
                if ($result) {
                    dbCommit();
                    $message = "Student added successfully!";
                    $message_type = "success";
                    
                    // Get the newly added student
                    $sql = "SELECT * FROM students WHERE student_number = ?";
                    $new_student = dbQuery($sql, [$student_number], "s");
                    
                    if (!empty($new_student)) {
                        $student_data = $new_student[0];
                    }
                    
                    $_POST = [];
                    
                    // Refresh students list
                    $students = dbQuery("SELECT s.*,
                        COUNT(DISTINCT c.candidate_id) as is_candidate,
                        COUNT(DISTINCT v.vote_id) as has_voted_count
                        FROM students s
                        LEFT JOIN candidates c ON s.student_number = c.student_number
                        LEFT JOIN votes v ON s.student_number = v.student_number
                        GROUP BY s.student_number
                        ORDER BY s.user_name");
                } else {
                    throw new Exception("Failed to add student");
                }
            }
            
        } catch (Exception $e) {
            dbRollback();
            $message = "Error: " . $e->getMessage();
            $message_type = "error";
        }
    } else {
        $message = implode("<br>", $errors);
        $message_type = "error";
    }
}

// Handle edit request
if (isset($_GET['edit']) && !empty($_GET['edit'])) {
    $edit_id = trim($_GET['edit']);
    $sql = "SELECT * FROM students WHERE student_number = ?";
    $student = dbQuery($sql, [$edit_id], "s");
    
    if (!empty($student)) {
        $student_data = $student[0];
        $edit_mode = true;
        
        // Pre-fill form with student data
        $_POST['original_student_number'] = $student_data['student_number'];
        $_POST['student_number'] = $student_data['student_number'];
        $_POST['user_name'] = $student_data['user_name'];
        $_POST['email'] = $student_data['email'];
        $_POST['department'] = $student_data['department'];
        $_POST['year_level'] = $student_data['year_level'];
        $_POST['has_voted'] = $student_data['has_voted'];
        // Note: Password is not pre-filled for security
    } else {
        $message = "Student not found";
        $message_type = "error";
    }
}

// Handle delete request
if (isset($_GET['delete']) && !empty($_GET['delete'])) {
    $delete_id = trim($_GET['delete']);
    
    // Check if student exists
    $sql = "SELECT * FROM students WHERE student_number = ?";
    $student = dbQuery($sql, [$delete_id], "s");
    
    if (!empty($student)) {
        // Check if student is a candidate
        $sql = "SELECT COUNT(*) as candidate_count FROM candidates WHERE student_number = ?";
        $candidate_check = dbQuery($sql, [$delete_id], "s");
        
        if (!empty($candidate_check) && $candidate_check[0]['candidate_count'] > 0) {
            $message = "Cannot delete student who is a candidate. Remove candidate first.";
            $message_type = "error";
        } else {
            // Check if student has voted
            $sql = "SELECT COUNT(*) as vote_count FROM votes WHERE student_number = ?";
            $vote_check = dbQuery($sql, [$delete_id], "s");
            
            if (!empty($vote_check) && $vote_check[0]['vote_count'] > 0) {
                $message = "Cannot delete student who has voted. Remove votes first.";
                $message_type = "error";
            } else {
                try {
                    dbBeginTransaction();
                    
                    $sql = "DELETE FROM students WHERE student_number = ?";
                    $result = dbQuery($sql, [$delete_id], "s");
                    
                    if ($result && $result['affected_rows'] > 0) {
                        dbCommit();
                        $message = "Student deleted successfully!";
                        $message_type = "success";
                        
                        // Refresh students list
                        $students = dbQuery("SELECT s.*,
                            COUNT(DISTINCT c.candidate_id) as is_candidate,
                            COUNT(DISTINCT v.vote_id) as has_voted_count
                            FROM students s
                            LEFT JOIN candidates c ON s.student_number = c.student_number
                            LEFT JOIN votes v ON s.student_number = v.student_number
                            GROUP BY s.student_number
                            ORDER BY s.user_name");
                    } else {
                        throw new Exception("Failed to delete student");
                    }
                    
                } catch (Exception $e) {
                    dbRollback();
                    $message = "Error: " . $e->getMessage();
                    $message_type = "error";
                }
            }
        }
    } else {
        $message = "Student not found";
        $message_type = "error";
    }
    
    // Refresh page to update list
    header("Location: add_student.php?admin_token=admin123&message=" . urlencode($message) . "&type=" . $message_type);
    exit();
}

// Handle toggle voting status
if (isset($_GET['toggle_vote']) && !empty($_GET['toggle_vote'])) {
    $toggle_id = trim($_GET['toggle_vote']);
    
    try {
        dbBeginTransaction();
        
        // Get current voting status
        $sql = "SELECT has_voted FROM students WHERE student_number = ?";
        $current = dbQuery($sql, [$toggle_id], "s");
        
        if (!empty($current)) {
            $new_status = $current[0]['has_voted'] ? 0 : 1;
            
            $sql = "UPDATE students SET has_voted = ? WHERE student_number = ?";
            $result = dbQuery($sql, [$new_status, $toggle_id], "is");
            
            if ($result && $result['affected_rows'] > 0) {
                dbCommit();
                $message = "Student voting status updated!";
                $message_type = "success";
                
                // Refresh students list
                $students = dbQuery("SELECT s.*,
                    COUNT(DISTINCT c.candidate_id) as is_candidate,
                    COUNT(DISTINCT v.vote_id) as has_voted_count
                    FROM students s
                    LEFT JOIN candidates c ON s.student_number = c.student_number
                    LEFT JOIN votes v ON s.student_number = v.student_number
                    GROUP BY s.student_number
                    ORDER BY s.user_name");
            } else {
                throw new Exception("Failed to update voting status");
            }
        }
        
    } catch (Exception $e) {
        dbRollback();
        $message = "Error: " . $e->getMessage();
        $message_type = "error";
    }
    
    // Refresh page
    header("Location: add_student.php?admin_token=admin123&message=" . urlencode($message) . "&type=" . $message_type);
    exit();
}

// Handle bulk actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bulk_action'])) {
    $bulk_action = $_POST['bulk_action'];
    $selected_students = $_POST['selected_students'] ?? [];
    
    if (empty($selected_students)) {
        $message = "No students selected";
        $message_type = "error";
    } else {
        try {
            dbBeginTransaction();
            
            $success_count = 0;
            $error_count = 0;
            
            foreach ($selected_students as $student_number) {
                $student_number = trim($student_number);
                
                switch ($bulk_action) {
                    case 'mark_voted':
                        $sql = "UPDATE students SET has_voted = 1 WHERE student_number = ?";
                        $result = dbQuery($sql, [$student_number], "s");
                        if ($result && $result['affected_rows'] > 0) {
                            $success_count++;
                        } else {
                            $error_count++;
                        }
                        break;
                        
                    case 'mark_not_voted':
                        $sql = "UPDATE students SET has_voted = 0 WHERE student_number = ?";
                        $result = dbQuery($sql, [$student_number], "s");
                        if ($result && $result['affected_rows'] > 0) {
                            $success_count++;
                        } else {
                            $error_count++;
                        }
                        break;
                        
                    case 'reset_password':
                        // Reset to default password '12345678'
                        $default_password = '12345678';
                        $sql = "UPDATE students SET password = ? WHERE student_number = ?";
                        $result = dbQuery($sql, [$default_password, $student_number], "ss");
                        if ($result && $result['affected_rows'] > 0) {
                            $success_count++;
                        } else {
                            $error_count++;
                        }
                        break;
                }
            }
            
            dbCommit();
            
            if ($success_count > 0) {
                $message = "Bulk action completed: {$success_count} student(s) updated";
                if ($error_count > 0) {
                    $message .= ", {$error_count} failed";
                }
                $message_type = "success";
                
                // Refresh students list
                $students = dbQuery("SELECT s.*,
                    COUNT(DISTINCT c.candidate_id) as is_candidate,
                    COUNT(DISTINCT v.vote_id) as has_voted_count
                    FROM students s
                    LEFT JOIN candidates c ON s.student_number = c.student_number
                    LEFT JOIN votes v ON s.student_number = v.student_number
                    GROUP BY s.student_number
                    ORDER BY s.user_name");
            } else {
                $message = "No students were updated";
                $message_type = "error";
            }
            
        } catch (Exception $e) {
            dbRollback();
            $message = "Bulk action failed: " . $e->getMessage();
            $message_type = "error";
        }
    }
}

// Get statistics
$sql = "SELECT 
            COUNT(*) as total_students,
            SUM(has_voted) as voted_students,
            COUNT(DISTINCT department) as total_departments,
            COUNT(DISTINCT year_level) as total_year_levels
        FROM students";
$statistics = dbQuery($sql);
$stats = !empty($statistics) ? $statistics[0] : [];

// Get department distribution
$sql = "SELECT department, COUNT(*) as count FROM students GROUP BY department ORDER BY count DESC";
$department_distribution = dbQuery($sql);

// Get year level distribution
$sql = "SELECT year_level, COUNT(*) as count FROM students GROUP BY year_level ORDER BY year_level";
$year_level_distribution = dbQuery($sql);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Students - Admin Panel</title>
    <link rel="stylesheet" href="css/admin.css">
    <link rel="stylesheet" href="../style/adminCss/add_student.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
    <!-- Admin Header -->
    <header class="admin-header">
        <div class="container">
            <div class="header-content">
                <div class="logo">
                    <i class="fas fa-user-tie"></i>
                    <span>Admin Panel</span>
                </div>
                <nav class="admin-nav">
                    <a href="admin_dashboard.php?admin_token=admin123" class="nav-link">
                        <i class="fas fa-tachometer-alt"></i> Dashboard
                    </a>
                    <a href="add_candidate.php?admin_token=admin123" class="nav-link">
                        <i class="fas fa-user-plus"></i> Add Candidate
                    </a>
                    <a href="add_position.php?admin_token=admin123" class="nav-link">
                        <i class="fas fa-bullhorn"></i> Manage Positions
                    </a>
                    <a href="add_student.php?admin_token=admin123" class="nav-link active">
                        <i class="fas fa-user-graduate"></i> Manage Students
                    </a>
                    <a href="view_results.php?admin_token=admin123" class="nav-link">
                        <i class="fas fa-chart-bar"></i> View Results
                    </a>
                    <a href="admin_login.php" class="nav-link logout">
                        <i class="fas fa-sign-out-alt"></i> Logout
                    </a>
                </nav>
            </div>
        </div>
    </header>

    <!-- Main Content -->
    <main class="admin-main">
        <div class="container">
            <!-- Page Header -->
            <div class="page-header">
                <h1><i class="fas fa-user-graduate"></i> <?php echo $edit_mode ? 'Edit Student' : 'Manage Students'; ?></h1>
                <p class="page-subtitle"><?php echo $edit_mode ? 'Update student details' : 'Add new students or manage existing ones'; ?></p>
            </div>

            <!-- Messages -->
            <?php if ($message): ?>
                <div class="alert alert-<?php echo $message_type; ?>">
                    <div class="alert-icon">
                        <?php if ($message_type === 'success'): ?>
                            <i class="fas fa-check-circle"></i>
                        <?php elseif ($message_type === 'error'): ?>
                            <i class="fas fa-exclamation-circle"></i>
                        <?php else: ?>
                            <i class="fas fa-info-circle"></i>
                        <?php endif; ?>
                    </div>
                    <div class="alert-content">
                        <?php echo $message; ?>
                    </div>
                    <button class="alert-close" onclick="this.parentElement.style.display='none'">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
            <?php endif; ?>

            <!-- Success Confirmation -->
            <?php if ($message_type === 'success' && !$edit_mode && !empty($student_data)): ?>
                <div class="success-card">
                    <div class="success-header">
                        <i class="fas fa-check-circle"></i>
                        <h3>Student Added Successfully!</h3>
                    </div>
                    <div class="success-details">
                        <div class="detail-row">
                            <span class="detail-label">Student Name:</span>
                            <span class="detail-value"><?php echo htmlspecialchars($student_data['user_name']); ?></span>
                        </div>
                        <div class="detail-row">
                            <span class="detail-label">Student Number:</span>
                            <span class="detail-value"><?php echo htmlspecialchars($student_data['student_number']); ?></span>
                        </div>
                        <div class="detail-row">
                            <span class="detail-label">Email:</span>
                            <span class="detail-value"><?php echo htmlspecialchars($student_data['email']); ?></span>
                        </div>
                        <div class="detail-row">
                            <span class="detail-label">Department:</span>
                            <span class="detail-value"><?php echo htmlspecialchars($student_data['department']); ?></span>
                        </div>
                        <div class="detail-row">
                            <span class="detail-label">Year Level:</span>
                            <span class="detail-value"><?php echo htmlspecialchars($student_data['year_level']); ?></span>
                        </div>
                        <div class="detail-row">
                            <span class="detail-label">Voting Status:</span>
                            <span class="detail-value status-<?php echo $student_data['has_voted'] ? 'voted' : 'not-voted'; ?>">
                                <i class="fas fa-<?php echo $student_data['has_voted'] ? 'check' : 'times'; ?>"></i>
                                <?php echo $student_data['has_voted'] ? 'Already Voted' : 'Not Voted Yet'; ?>
                            </span>
                        </div>
                        <div class="detail-row">
                            <span class="detail-label">Default Password:</span>
                            <span class="detail-value password-note">12345678</span>
                        </div>
                    </div>
                    <div class="success-actions">
                        <button class="btn-secondary" onclick="resetForm()">
                            <i class="fas fa-plus"></i> Add Another Student
                        </button>
                        <a href="add_candidate.php?admin_token=admin123&student=<?php echo urlencode($student_data['student_number']); ?>" class="btn-primary">
                            <i class="fas fa-user-tie"></i> Register as Candidate
                        </a>
                    </div>
                </div>
            <?php endif; ?>

            <div class="content-grid">
                <!-- Left Column: Add/Edit Form -->
                <div class="content-left">
                    <div class="form-card">
                        <div class="form-header">
                            <h2><i class="fas fa-<?php echo $edit_mode ? 'edit' : 'user-plus'; ?>"></i> 
                                <?php echo $edit_mode ? 'Edit Student' : 'Add New Student'; ?>
                            </h2>
                            <p class="form-subtitle">
                                <?php echo $edit_mode ? 'Update student details below' : 'Fill in the details to register a new student'; ?>
                            </p>
                        </div>

                        <form method="POST" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']) . '?admin_token=admin123'; ?>" id="studentForm">
                            <?php if ($edit_mode): ?>
                                <input type="hidden" name="original_student_number" value="<?php echo htmlspecialchars($student_data['student_number']); ?>">
                            <?php endif; ?>
                            
                            <div class="form-row">
                                <div class="form-col">
                                    <div class="form-group">
                                        <label for="student_number">
                                            <i class="fas fa-id-card"></i> Student Number *
                                        </label>
                                        <input type="text" 
                                               name="student_number" 
                                               id="student_number" 
                                               class="form-control" 
                                               placeholder="e.g., INU1500"
                                               value="<?php echo isset($_POST['student_number']) ? htmlspecialchars($_POST['student_number']) : ''; ?>"
                                               required
                                               maxlength="100"
                                               <?php echo $edit_mode ? 'readonly' : ''; ?>>
                                        <div class="form-hint">
                                            <i class="fas fa-info-circle"></i> Unique identifier for the student
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="form-col">
                                    <div class="form-group">
                                        <label for="user_name">
                                            <i class="fas fa-user"></i> Full Name *
                                        </label>
                                        <input type="text" 
                                               name="user_name" 
                                               id="user_name" 
                                               class="form-control" 
                                               placeholder="e.g., John Doe"
                                               value="<?php echo isset($_POST['user_name']) ? htmlspecialchars($_POST['user_name']) : ''; ?>"
                                               required
                                               maxlength="100">
                                    </div>
                                </div>
                            </div>

                            <div class="form-group">
                                <label for="email">
                                    <i class="fas fa-envelope"></i> Email Address *
                                </label>
                                <input type="email" 
                                       name="email" 
                                       id="email" 
                                       class="form-control" 
                                       placeholder="e.g., john.doe@student.edu"
                                       value="<?php echo isset($_POST['email']) ? htmlspecialchars($_POST['email']) : ''; ?>"
                                       required
                                       maxlength="100">
                                <div class="form-hint">
                                    <i class="fas fa-info-circle"></i> Use institutional email if available
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-col">
                                    <div class="form-group">
                                        <label for="department">
                                            <i class="fas fa-building"></i> Department *
                                        </label>
                                        <select name="department" id="department" class="form-select" required>
                                            <option value="">-- Select Department --</option>
                                            <?php foreach ($departments as $dept): ?>
                                                <option value="<?php echo htmlspecialchars($dept); ?>"
                                                    <?php echo (isset($_POST['department']) && $_POST['department'] == $dept) ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($dept); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                                
                                <div class="form-col">
                                    <div class="form-group">
                                        <label for="year_level">
                                            <i class="fas fa-graduation-cap"></i> Year Level *
                                        </label>
                                        <select name="year_level" id="year_level" class="form-select" required>
                                            <option value="">-- Select Year Level --</option>
                                            <?php foreach ($year_levels as $year): ?>
                                                <option value="<?php echo htmlspecialchars($year); ?>"
                                                    <?php echo (isset($_POST['year_level']) && $_POST['year_level'] == $year) ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($year); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-col">
                                    <div class="form-group">
                                        <label for="password">
                                            <i class="fas fa-key"></i> <?php echo $edit_mode ? 'New Password' : 'Password *'; ?>
                                        </label>
                                        <input type="password" 
                                               name="password" 
                                               id="password" 
                                               class="form-control" 
                                               placeholder="<?php echo $edit_mode ? 'Leave blank to keep current' : 'Enter password'; ?>"
                                               <?php echo !$edit_mode ? 'required' : ''; ?>
                                               minlength="8">
                                        <div class="form-hint">
                                            <i class="fas fa-info-circle"></i> Minimum 8 characters
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="form-col">
                                    <div class="form-group">
                                        <label for="confirm_password">
                                            <i class="fas fa-key"></i> Confirm Password <?php echo !$edit_mode ? '*' : ''; ?>
                                        </label>
                                        <input type="password" 
                                               name="confirm_password" 
                                               id="confirm_password" 
                                               class="form-control" 
                                               placeholder="Confirm the password"
                                               <?php echo !$edit_mode ? 'required' : ''; ?>
                                               minlength="8">
                                    </div>
                                </div>
                            </div>

                            <div class="form-group">
                                <label for="has_voted" class="checkbox-label">
                                    <input type="checkbox" 
                                           name="has_voted" 
                                           id="has_voted" 
                                           value="1"
                                           <?php echo (isset($_POST['has_voted']) && $_POST['has_voted']) ? 'checked' : ''; ?>>
                                    <span class="checkmark"></span>
                                    <i class="fas fa-vote-yea"></i> Mark as Already Voted
                                </label>
                                <div class="form-hint">
                                    <i class="fas fa-info-circle"></i> Check this if the student has already cast their vote
                                </div>
                            </div>

                            <div class="form-actions">
                                <?php if ($edit_mode): ?>
                                    <a href="add_student.php?admin_token=admin123" class="btn-secondary">
                                        <i class="fas fa-times"></i> Cancel Edit
                                    </a>
                                    <button type="submit" class="btn-primary">
                                        <i class="fas fa-save"></i> Update Student
                                    </button>
                                <?php else: ?>
                                    <button type="reset" class="btn-secondary">
                                        <i class="fas fa-redo"></i> Clear Form
                                    </button>
                                    <button type="submit" class="btn-primary">
                                        <i class="fas fa-user-plus"></i> Add Student
                                    </button>
                                <?php endif; ?>
                            </div>
                        </form>
                    </div>

                    <!-- Quick Statistics -->
                    <div class="stats-card">
                        <h3><i class="fas fa-chart-pie"></i> Student Statistics</h3>
                        <div class="stats-grid">
                            <div class="stat-item">
                                <div class="stat-icon total">
                                    <i class="fas fa-users"></i>
                                </div>
                                <div class="stat-info">
                                    <h4>Total Students</h4>
                                    <p class="stat-number"><?php echo $stats['total_students'] ?? 0; ?></p>
                                </div>
                            </div>
                            <div class="stat-item">
                                <div class="stat-icon voted">
                                    <i class="fas fa-vote-yea"></i>
                                </div>
                                <div class="stat-info">
                                    <h4>Voted</h4>
                                    <p class="stat-number"><?php echo $stats['voted_students'] ?? 0; ?></p>
                                </div>
                            </div>
                            <div class="stat-item">
                                <div class="stat-icon departments">
                                    <i class="fas fa-building"></i>
                                </div>
                                <div class="stat-info">
                                    <h4>Departments</h4>
                                    <p class="stat-number"><?php echo $stats['total_departments'] ?? 0; ?></p>
                                </div>
                            </div>
                            <div class="stat-item">
                                <div class="stat-icon years">
                                    <i class="fas fa-graduation-cap"></i>
                                </div>
                                <div class="stat-info">
                                    <h4>Year Levels</h4>
                                    <p class="stat-number"><?php echo $stats['total_year_levels'] ?? 0; ?></p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Right Column: Students List & Bulk Actions -->
                <div class="content-right">
                    <!-- Bulk Actions -->
                    <div class="bulk-actions-card">
                        <div class="card-header">
                            <h3><i class="fas fa-tasks"></i> Bulk Actions</h3>
                        </div>
                        <form method="POST" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']) . '?admin_token=admin123'; ?>" id="bulkForm">
                            <div class="bulk-actions">
                                <div class="bulk-select">
                                    <label class="checkbox-label select-all">
                                        <input type="checkbox" id="selectAll">
                                        <span class="checkmark"></span>
                                        Select All
                                    </label>
                                </div>
                                <div class="bulk-options">
                                    <select name="bulk_action" id="bulk_action" class="form-select" required>
                                        <option value="">-- Choose Action --</option>
                                        <option value="mark_voted">Mark as Voted</option>
                                        <option value="mark_not_voted">Mark as Not Voted</option>
                                        <option value="reset_password">Reset Password</option>
                                    </select>
                                    <button type="submit" class="btn-small" onclick="return confirmBulkAction()">
                                        <i class="fas fa-play"></i> Apply
                                    </button>
                                </div>
                            </div>
                    </div>

                    <!-- Students List -->
                    <div class="students-card">
                        <div class="card-header">
                            <h3><i class="fas fa-list-ol"></i> All Students</h3>
                            <div class="header-actions">
                                <span class="badge"><?php echo count($students); ?> Total</span>
                                <button class="btn-small" onclick="exportStudents()">
                                    <i class="fas fa-download"></i> Export
                                </button>
                            </div>
                        </div>

                        <?php if (empty($students)): ?>
                            <div class="empty-state">
                                <i class="fas fa-user-slash"></i>
                                <h4>No Students Yet</h4>
                                <p>No students have been registered yet. Use the form to add the first student.</p>
                            </div>
                        <?php else: ?>
                            <div class="students-list">
                                <table class="students-table">
                                    <thead>
                                        <tr>
                                            <th width="40">
                                                <input type="checkbox" id="tableSelectAll">
                                            </th>
                                            <th>Student Info</th>
                                            <th width="100">Department</th>
                                            <th width="100">Year</th>
                                            <th width="120">Status</th>
                                            <th width="100">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($students as $student): ?>
                                            <tr class="student-item <?php echo $student['has_voted'] ? 'voted' : 'not-voted'; ?>">
                                                <td>
                                                    <input type="checkbox" name="selected_students[]" value="<?php echo htmlspecialchars($student['student_number']); ?>" class="student-checkbox">
                                                </td>
                                                <td>
                                                    <div class="student-info">
                                                        <div class="student-avatar">
                                                            <i class="fas fa-user-graduate"></i>
                                                        </div>
                                                        <div class="student-details">
                                                            <h5><?php echo htmlspecialchars($student['user_name']); ?></h5>
                                                            <p class="student-meta">
                                                                <span><i class="fas fa-id-card"></i> <?php echo htmlspecialchars($student['student_number']); ?></span>
                                                                <span><i class="fas fa-envelope"></i> <?php echo htmlspecialchars($student['email']); ?></span>
                                                                <?php if ($student['is_candidate'] > 0): ?>
                                                                    <span class="candidate-badge" title="Registered Candidate">
                                                                        <i class="fas fa-user-tie"></i> Candidate
                                                                    </span>
                                                                <?php endif; ?>
                                                            </p>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td>
                                                    <span class="department-badge"><?php echo htmlspecialchars($student['department']); ?></span>
                                                </td>
                                                <td>
                                                    <span class="year-badge"><?php echo htmlspecialchars($student['year_level']); ?></span>
                                                </td>
                                                <td>
                                                    <div class="status-cell">
                                                        <span class="status-badge <?php echo $student['has_voted'] ? 'voted' : 'not-voted'; ?>">
                                                            <i class="fas fa-<?php echo $student['has_voted'] ? 'check' : 'times'; ?>"></i>
                                                            <?php echo $student['has_voted'] ? 'Voted' : 'Not Voted'; ?>
                                                        </span>
                                                        <?php if ($student['has_voted']): ?>
                                                            <span class="vote-count">(<?php echo $student['has_voted_count']; ?> votes)</span>
                                                        <?php endif; ?>
                                                    </div>
                                                </td>
                                                <td>
                                                    <div class="action-buttons">
                                                        <a href="?admin_token=admin123&edit=<?php echo urlencode($student['student_number']); ?>" 
                                                           class="action-btn edit" title="Edit">
                                                            <i class="fas fa-edit"></i>
                                                        </a>
                                                        <a href="?admin_token=admin123&toggle_vote=<?php echo urlencode($student['student_number']); ?>" 
                                                           class="action-btn toggle" 
                                                           title="<?php echo $student['has_voted'] ? 'Mark as Not Voted' : 'Mark as Voted'; ?>"
                                                           onclick="return confirm('Are you sure you want to change voting status for <?php echo addslashes($student['user_name']); ?>?')">
                                                            <i class="fas fa-<?php echo $student['has_voted'] ? 'undo' : 'vote-yea'; ?>"></i>
                                                        </a>
                                                        <a href="add_candidate.php?admin_token=admin123&student=<?php echo urlencode($student['student_number']); ?>" 
                                                           class="action-btn candidate" title="Make Candidate">
                                                            <i class="fas fa-user-tie"></i>
                                                        </a>
                                                        <a href="?admin_token=admin123&delete=<?php echo urlencode($student['student_number']); ?>" 
                                                           class="action-btn delete" 
                                                           title="Delete"
                                                           onclick="return confirmDelete('<?php echo addslashes($student['user_name']); ?>')">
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
                        </form> <!-- Close bulk form -->
                    </div>

                    <!-- Distribution Charts -->
                    <div class="distribution-card">
                        <h3><i class="fas fa-chart-bar"></i> Student Distribution</h3>
                        <div class="distribution-tabs">
                            <button class="tab-btn active" onclick="showTab('department')">By Department</button>
                            <button class="tab-btn" onclick="showTab('year')">By Year Level</button>
                        </div>
                        
                        <div class="distribution-content">
                            <div id="department-distribution" class="tab-content active">
                                <?php if (!empty($department_distribution)): ?>
                                    <div class="distribution-list">
                                        <?php foreach ($department_distribution as $dept): ?>
                                            <div class="distribution-item">
                                                <div class="distribution-label">
                                                    <span><?php echo htmlspecialchars($dept['department']); ?></span>
                                                    <span class="distribution-count"><?php echo $dept['count']; ?></span>
                                                </div>
                                                <div class="distribution-bar">
                                                    <div class="bar-fill" style="width: <?php echo ($dept['count'] / $stats['total_students']) * 100; ?>%"></div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php else: ?>
                                    <div class="empty-distribution">
                                        <i class="fas fa-building"></i>
                                        <p>No department data available</p>
                                    </div>
                                <?php endif; ?>
                            </div>
                            
                            <div id="year-distribution" class="tab-content">
                                <?php if (!empty($year_level_distribution)): ?>
                                    <div class="distribution-list">
                                        <?php foreach ($year_level_distribution as $year): ?>
                                            <div class="distribution-item">
                                                <div class="distribution-label">
                                                    <span><?php echo htmlspecialchars($year['year_level']); ?></span>
                                                    <span class="distribution-count"><?php echo $year['count']; ?></span>
                                                </div>
                                                <div class="distribution-bar">
                                                    <div class="bar-fill" style="width: <?php echo ($year['count'] / $stats['total_students']) * 100; ?>%"></div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php else: ?>
                                    <div class="empty-distribution">
                                        <i class="fas fa-graduation-cap"></i>
                                        <p>No year level data available</p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <!-- Footer -->
    <footer class="admin-footer">
        <div class="container">
            <div class="footer-content">
                <div class="footer-info">
                    <h4><i class="fas fa-vote-yea"></i> Student Union Voting System</h4>
                    <p>Admin Panel v1.0 | Student Management</p>
                </div>
                <div class="footer-meta">
                    <span><i class="fas fa-user-graduate"></i> Students: <?php echo $stats['total_students'] ?? 0; ?></span>
                    <span><i class="fas fa-calendar-alt"></i> <?php echo date('F j, Y'); ?></span>
                </div>
            </div>
        </div>
    </footer>

    <!-- JavaScript -->
    <script>
        // Password strength indicator
        const passwordInput = document.getElementById('password');
        const confirmPasswordInput = document.getElementById('confirm_password');
        
        if (passwordInput) {
            passwordInput.addEventListener('input', function() {
                const password = this.value;
                const strength = checkPasswordStrength(password);
                
                // Remove existing strength indicator
                const existingIndicator = this.parentElement.querySelector('.strength-indicator');
                if (existingIndicator) {
                    existingIndicator.remove();
                }
                
                // Add strength indicator
                if (password.length > 0) {
                    const indicator = document.createElement('div');
                    indicator.className = 'strength-indicator ' + strength;
                    indicator.innerHTML = `<span>${strength.charAt(0).toUpperCase() + strength.slice(1)}</span>`;
                    this.parentElement.appendChild(indicator);
                }
            });
        }
        
        // Confirm password matching
        if (passwordInput && confirmPasswordInput) {
            confirmPasswordInput.addEventListener('input', function() {
                const password = passwordInput.value;
                const confirmPassword = this.value;
                
                // Remove existing match indicator
                const existingMatch = this.parentElement.querySelector('.match-indicator');
                if (existingMatch) {
                    existingMatch.remove();
                }
                
                // Add match indicator
                if (confirmPassword.length > 0) {
                    const matchIndicator = document.createElement('div');
                    matchIndicator.className = 'match-indicator ' + (password === confirmPassword ? 'match' : 'no-match');
                    matchIndicator.innerHTML = `<span>${password === confirmPassword ? '✓ Passwords match' : '✗ Passwords do not match'}</span>`;
                    this.parentElement.appendChild(matchIndicator);
                }
            });
        }
        
        function checkPasswordStrength(password) {
            if (password.length < 8) return 'weak';
            
            let score = 0;
            if (/[a-z]/.test(password)) score++;
            if (/[A-Z]/.test(password)) score++;
            if (/[0-9]/.test(password)) score++;
            if (/[^A-Za-z0-9]/.test(password)) score++;
            
            if (score >= 4) return 'strong';
            if (score >= 3) return 'good';
            return 'fair';
        }

        // Form validation
        document.getElementById('studentForm').addEventListener('submit', function(e) {
            const studentNumber = document.getElementById('student_number').value.trim();
            const userName = document.getElementById('user_name').value.trim();
            const email = document.getElementById('email').value.trim();
            const department = document.getElementById('department').value;
            const yearLevel = document.getElementById('year_level').value;
            const password = document.getElementById('password').value;
            const confirmPassword = document.getElementById('confirm_password').value;
            const isEditMode = <?php echo $edit_mode ? 'true' : 'false'; ?>;
            
            let errors = [];
            
            if (!studentNumber) {
                errors.push('Student number is required');
            }
            
            if (!userName) {
                errors.push('Student name is required');
            }
            
            if (!email) {
                errors.push('Email is required');
            } else if (!validateEmail(email)) {
                errors.push('Invalid email format');
            }
            
            if (!department) {
                errors.push('Department is required');
            }
            
            if (!yearLevel) {
                errors.push('Year level is required');
            }
            
            // Password validation
            if (!isEditMode && !password) {
                errors.push('Password is required for new students');
            } else if (password && password.length < 8) {
                errors.push('Password must be at least 8 characters');
            }
            
            if (password && password !== confirmPassword) {
                errors.push('Passwords do not match');
            }
            
            if (errors.length > 0) {
                e.preventDefault();
                alert('Please fix the following errors:\n\n• ' + errors.join('\n• '));
            }
        });
        
        function validateEmail(email) {
            const re = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            return re.test(email);
        }

        // Reset form function
        function resetForm() {
            document.getElementById('studentForm').reset();
            document.getElementById('department').selectedIndex = 0;
            document.getElementById('year_level').selectedIndex = 0;
            
            // Hide success card
            const successCard = document.querySelector('.success-card');
            if (successCard) {
                successCard.style.display = 'none';
            }
            
            // Remove indicators
            const indicators = document.querySelectorAll('.strength-indicator, .match-indicator');
            indicators.forEach(indicator => indicator.remove());
            
            // Scroll to form
            document.querySelector('.form-card').scrollIntoView({ behavior: 'smooth' });
        }

        // Confirm delete
        function confirmDelete(studentName) {
            return confirm(`Are you sure you want to delete the student "${studentName}"?\n\nNote: This action cannot be undone and will remove all associated data.`);
        }

        // Bulk actions
        const selectAllCheckbox = document.getElementById('selectAll');
        const tableSelectAllCheckbox = document.getElementById('tableSelectAll');
        const studentCheckboxes = document.querySelectorAll('.student-checkbox');
        
        if (selectAllCheckbox && tableSelectAllCheckbox) {
            selectAllCheckbox.addEventListener('change', function() {
                const isChecked = this.checked;
                studentCheckboxes.forEach(checkbox => {
                    checkbox.checked = isChecked;
                });
                tableSelectAllCheckbox.checked = isChecked;
            });
            
            tableSelectAllCheckbox.addEventListener('change', function() {
                const isChecked = this.checked;
                studentCheckboxes.forEach(checkbox => {
                    checkbox.checked = isChecked;
                });
                selectAllCheckbox.checked = isChecked;
            });
            
            studentCheckboxes.forEach(checkbox => {
                checkbox.addEventListener('change', function() {
                    const allChecked = Array.from(studentCheckboxes).every(cb => cb.checked);
                    const anyChecked = Array.from(studentCheckboxes).some(cb => cb.checked);
                    
                    selectAllCheckbox.checked = allChecked;
                    tableSelectAllCheckbox.checked = allChecked;
                    selectAllCheckbox.indeterminate = anyChecked && !allChecked;
                });
            });
        }
        
        function confirmBulkAction() {
            const selectedCount = document.querySelectorAll('.student-checkbox:checked').length;
            const action = document.getElementById('bulk_action').value;
            
            if (selectedCount === 0) {
                alert('Please select at least one student');
                return false;
            }
            
            if (!action) {
                alert('Please select an action to perform');
                return false;
            }
            
            const actionNames = {
                'mark_voted': 'Mark as Voted',
                'mark_not_voted': 'Mark as Not Voted',
                'reset_password': 'Reset Password'
            };
            
            return confirm(`Are you sure you want to ${actionNames[action].toLowerCase()} for ${selectedCount} selected student(s)?`);
        }

        // Export functionality
        function exportStudents() {
            // This would typically generate a CSV file
            // For now, just show an alert
            alert('Export functionality would generate a CSV file with all student data.\n\nThis feature can be implemented to export to Excel/CSV format.');
            
            // In a real implementation, you would:
            // 1. Gather all student data
            // 2. Convert to CSV format
            // 3. Trigger download
        }

        // Tab switching for distribution charts
        function showTab(tabName) {
            // Update tab buttons
            document.querySelectorAll('.tab-btn').forEach(btn => {
                btn.classList.remove('active');
            });
            event.target.classList.add('active');
            
            // Update tab content
            document.querySelectorAll('.tab-content').forEach(content => {
                content.classList.remove('active');
            });
            document.getElementById(tabName + '-distribution').classList.add('active');
        }

        // Auto-generate student number suggestion
        document.getElementById('user_name').addEventListener('blur', function() {
            const studentNumberInput = document.getElementById('student_number');
            if (!studentNumberInput.value && !<?php echo $edit_mode ? 'true' : 'false'; ?>) {
                const name = this.value.trim();
                if (name) {
                    // Generate a simple student number based on name initials
                    const initials = name.split(' ').map(word => word.charAt(0).toUpperCase()).join('');
                    const randomNum = Math.floor(Math.random() * 9000) + 1000;
                    const suggestedNumber = 'INU' + randomNum;
                    studentNumberInput.value = suggestedNumber;
                }
            }
        });

        // Password generator
        document.getElementById('generatePassword').onclick = function() {
            const chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789!@#$%^&*';
            let password = '';
            for (let i = 0; i < 12; i++) {
                password += chars.charAt(Math.floor(Math.random() * chars.length));
            }
            
            document.getElementById('password').value = password;
            document.getElementById('confirm_password').value = password;
            
            // Trigger input events to update indicators
            document.getElementById('password').dispatchEvent(new Event('input'));
            document.getElementById('confirm_password').dispatchEvent(new Event('input'));
        };

        // Email suggestion based on name
        document.getElementById('user_name').addEventListener('blur', function() {
            const emailInput = document.getElementById('email');
            if (!emailInput.value && this.value.trim()) {
                const name = this.value.trim().toLowerCase().replace(/\s+/g, '.');
                const suggestedEmail = name + '@student.edu';
                emailInput.value = suggestedEmail;
            }
        });

        // Print page
        function printPage() {
            window.print();
        }

        // Search functionality
        function searchStudents() {
            const searchTerm = document.getElementById('searchInput').value.toLowerCase();
            const rows = document.querySelectorAll('.student-item');
            
            rows.forEach(row => {
                const studentName = row.querySelector('h5').textContent.toLowerCase();
                const studentNumber = row.querySelector('p span:nth-child(1)').textContent.toLowerCase();
                const email = row.querySelector('p span:nth-child(2)').textContent.toLowerCase();
                
                const matches = studentName.includes(searchTerm) || 
                               studentNumber.includes(searchTerm) || 
                               email.includes(searchTerm);
                
                row.style.display = matches ? '' : 'none';
            });
        }
    </script>
</body>
</html>