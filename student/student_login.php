<?php
// student_login.php
// Student login without session management

// Database configuration
$host = "localhost";
$dbname = "student_union_voting";
$username = "root"; // Change as needed
$password = ""; // Change as needed

// Create connection
$conn = new mysqli($host, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Initialize variables
$error = '';
$login_success = false;
$student_data = null;

// Check if form is submitted
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $student_number = trim($_POST['student_number'] ?? '');
    $password_input = trim($_POST['password'] ?? '');

    if ($student_number === '' || $password_input === '') {
        $error = "All fields are required!";
    } else {
        // Get student by student_number ONLY
        $sql = "SELECT student_number, user_name, password, has_voted 
                FROM students 
                WHERE student_number = ?";

        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) {
            die("Database error: " . mysqli_error($conn));
        }

        mysqli_stmt_bind_param($stmt, "s", $student_number);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);

        if (mysqli_num_rows($result) === 1) {
            $student = mysqli_fetch_assoc($result);

            // Verify password (HASHED - but sample data uses plain text)
            // For now using direct comparison for sample data
            // For production, use: if (password_verify($password_input, $student['password']))
            if ($password_input !== $student['password']) {
                $error = "Invalid student number or password!";
            } elseif ($student['has_voted']) {
                $error = "You have already voted!";
            } else {
                // Get full student info for display
                $full_info_sql = "SELECT * FROM students WHERE student_number = ?";
                $stmt2 = mysqli_prepare($conn, $full_info_sql);
                mysqli_stmt_bind_param($stmt2, "s", $student_number);
                mysqli_stmt_execute($stmt2);
                $full_result = mysqli_stmt_get_result($stmt2);
                $student_data = mysqli_fetch_assoc($full_result);
                mysqli_stmt_close($stmt2);
                
                $login_success = true;
            }
        } else {
            $error = "Invalid student number or password!";
        }

        mysqli_stmt_close($stmt);
    }
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Login - Student Union Voting System</title>
    <link rel="stylesheet" href="../style/StudCss/student_login.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
    <div class="container">
        <!-- Left Panel -->
        <div class="left-panel">
            <div class="logo">
                <i class="fas fa-vote-yea logo-icon"></i>
                <span>Student Union</span>
            </div>
            <p class="tagline">Your voice matters. Cast your vote for the future of our student community.</p>
            
            <div class="features">
                <div class="feature">
                    <div class="feature-icon">
                        <i class="fas fa-lock"></i>
                    </div>
                    <div>
                        <h3>Secure Voting</h3>
                        <p>Your vote is confidential and secure</p>
                    </div>
                </div>
                <div class="feature">
                    <div class="feature-icon">
                        <i class="fas fa-user-check"></i>
                    </div>
                    <div>
                        <h3>One Vote Per Student</h3>
                        <p>Each student can vote only once</p>
                    </div>
                </div>
                <div class="feature">
                    <div class="feature-icon">
                        <i class="fas fa-chart-bar"></i>
                    </div>
                    <div>
                        <h3>Real-time Results</h3>
                        <p>View election results instantly</p>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Right Panel -->
        <div class="right-panel">
            <div class="login-form">
                <h1 class="form-title">Student Login</h1>
                <p class="form-subtitle">Enter your credentials to access the voting system</p>
                
                <!-- Display error message -->
                <?php if ($error): ?>
                    <div class="message error">
                        <i class="fas fa-exclamation-circle"></i>
                        <?php echo htmlspecialchars($error); ?>
                    </div>
                <?php endif; ?>
                
                <!-- Login Form -->
                <?php if (!$login_success): ?>
                    <form method="POST" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>">
                        <div class="form-group">
                            <label for="student_number">
                                <i class="fas fa-id-card"></i> Student Number
                            </label>
                            <input type="text" 
                                   id="student_number" 
                                   name="student_number" 
                                   class="form-control" 
                                   placeholder="Enter your student number"
                                   required
                                   value="<?php echo isset($_POST['student_number']) ? htmlspecialchars($_POST['student_number']) : ''; ?>">
                        </div>
                        
                        <div class="form-group">
                            <label for="password">
                                <i class="fas fa-key"></i> Password
                            </label>
                            <input type="password" 
                                   id="password" 
                                   name="password" 
                                   class="form-control" 
                                   placeholder="Enter your password"
                                   required>
                        </div>
                        
                        <button type="submit" class="login-btn">
                            <i class="fas fa-sign-in-alt"></i> Login to Vote
                        </button>
                    </form>
                    
                    <div class="form-footer">
                        <p>Need help? <a href="#" class="help-link">Contact Administrator</a></p>
                        <p>Sample credentials: INU1500 / 12345678</p>
                    </div>
                <?php else: ?>
                    <!-- Display student information after successful login -->
                    <div class="student-info">
                        <div class="welcome-card">
                            <div class="welcome-header">
                                <i class="fas fa-user-circle"></i>
                                <h2>Welcome, <?php echo htmlspecialchars($student_data['user_name']); ?>!</h2>
                            </div>
                            
                            <div class="student-details">
                                <div class="detail-item">
                                    <span class="detail-label">Student Number:</span>
                                    <span class="detail-value"><?php echo htmlspecialchars($student_data['student_number']); ?></span>
                                </div>
                                <div class="detail-item">
                                    <span class="detail-label">Email:</span>
                                    <span class="detail-value"><?php echo htmlspecialchars($student_data['email']); ?></span>
                                </div>
                                <div class="detail-item">
                                    <span class="detail-label">Department:</span>
                                    <span class="detail-value"><?php echo htmlspecialchars($student_data['department']); ?></span>
                                </div>
                                <div class="detail-item">
                                    <span class="detail-label">Year Level:</span>
                                    <span class="detail-value"><?php echo htmlspecialchars($student_data['year_level']); ?></span>
                                </div>
                                <div class="detail-item">
                                    <span class="detail-label">Voting Status:</span>
                                    <span class="detail-value not-voted">
                                        <i class="fas fa-check-circle"></i> Ready to Vote
                                    </span>
                                </div>
                            </div>
                            
                            <div class="action-buttons">
                                <a href="dashboard.php?token=<?php echo urlencode($student_data['student_number']); ?>&type=student" 
                                   class="action-btn vote-btn">
                                    <i class="fas fa-vote-yea"></i> Go to Dashboard
                                </a>
                                
                                <a href="student_login.php" class="action-btn logout-btn">
                                    <i class="fas fa-sign-out-alt"></i> Logout
                                </a>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</body>
</html>