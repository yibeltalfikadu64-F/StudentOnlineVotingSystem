<?php
// dashboard.php
// Student voting dashboard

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
$student = null;
$positions = [];
$candidates = [];
$error = '';
$success = '';
$has_voted = false;

// Check if student is logged in via token
if (!isset($_GET['token']) || !isset($_GET['type']) || $_GET['type'] !== 'student') {
    header("Location: student_login.php");
    exit();
}

$student_number = trim($_GET['token']);

// Get student information
$sql = "SELECT * FROM students WHERE student_number = ?";
$stmt = mysqli_prepare($conn, $sql);
if (!$stmt) {
    die("Database error: " . mysqli_error($conn));
}

mysqli_stmt_bind_param($stmt, "s", $student_number);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

if (mysqli_num_rows($result) !== 1) {
    mysqli_stmt_close($stmt);
    header("Location: student_login.php");
    exit();
}

$student = mysqli_fetch_assoc($result);
mysqli_stmt_close($stmt);

$has_voted = $student['has_voted'];

// Get active positions
$sql = "SELECT * FROM positions WHERE is_active = TRUE ORDER BY position_id";
$result = mysqli_query($conn, $sql);
if ($result) {
    while ($row = mysqli_fetch_assoc($result)) {
        $positions[$row['position_id']] = $row;
    }
}

// Get candidates for each position
$sql = "SELECT c.*, s.user_name, s.department, s.year_level 
        FROM candidates c 
        JOIN students s ON c.student_number = s.student_number 
        ORDER BY c.position_id, c.candidate_id";
$result = mysqli_query($conn, $sql);
if ($result) {
    while ($row = mysqli_fetch_assoc($result)) {
        $candidates[$row['position_id']][] = $row;
    }
}

// Handle voting submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$has_voted) {
    $position_votes = $_POST['votes'] ?? [];
    $all_valid = true;
    $vote_errors = [];
    
    // Validate that we have votes for all positions
    foreach ($positions as $position_id => $position) {
        if (!isset($position_votes[$position_id]) || empty($position_votes[$position_id])) {
            $vote_errors[$position_id] = "Please select a candidate for " . $position['position_name'];
            $all_valid = false;
        }
    }
    
    if ($all_valid) {
        // Begin transaction
        mysqli_begin_transaction($conn);
        
        try {
            // Insert votes
            foreach ($position_votes as $position_id => $candidate_id) {
                $sql = "INSERT INTO votes (student_number, position_id, candidate_id) VALUES (?, ?, ?)";
                $stmt = mysqli_prepare($conn, $sql);
                mysqli_stmt_bind_param($stmt, "sii", $student_number, $position_id, $candidate_id);
                
                if (!mysqli_stmt_execute($stmt)) {
                    throw new Exception("Failed to record vote for position $position_id");
                }
                mysqli_stmt_close($stmt);
            }
            
            // Update student's voting status
            $sql = "UPDATE students SET has_voted = TRUE WHERE student_number = ?";
            $stmt = mysqli_prepare($conn, $sql);
            mysqli_stmt_bind_param($stmt, "s", $student_number);
            
            if (!mysqli_stmt_execute($stmt)) {
                throw new Exception("Failed to update voting status");
            }
            mysqli_stmt_close($stmt);
            
            // Commit transaction
            mysqli_commit($conn);
            
            $success = "Your vote has been successfully recorded! Thank you for participating.";
            $has_voted = true;
            $student['has_voted'] = true;
            
        } catch (Exception $e) {
            // Rollback transaction on error
            mysqli_rollback($conn);
            $error = "An error occurred while processing your vote. Please try again. Error: " . $e->getMessage();
        }
    } else {
        $error = "Please complete your vote by selecting candidates for all positions.";
    }
}

// Check if student has already voted in the database (in case of refresh)
if ($has_voted) {
    // Get the student's votes to display
    $sql = "SELECT v.*, p.position_name, c.candidate_id, s.user_name as candidate_name 
            FROM votes v 
            JOIN positions p ON v.position_id = p.position_id 
            JOIN candidates c ON v.candidate_id = c.candidate_id 
            JOIN students s ON c.student_number = s.student_number 
            WHERE v.student_number = ? 
            ORDER BY p.position_id";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, "s", $student_number);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    
    $student_votes = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $student_votes[$row['position_id']] = $row;
    }
    mysqli_stmt_close($stmt);
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Dashboard - Voting System</title>
    <link rel="stylesheet" href="../style/StudCss/dashboard.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
    <!-- Header -->
    <header class="dashboard-header">
        <div class="container">
            <div class="header-content">
                <div class="logo">
                    <i class="fas fa-vote-yea"></i>
                    <span>Student Union Voting</span>
                </div>
                <div class="student-info">
                    <div class="student-badge">
                        <i class="fas fa-user-graduate"></i>
                        <div class="student-details">
                            <span class="student-name"><?php echo htmlspecialchars($student['user_name']); ?></span>
                            <span class="student-id"><?php echo htmlspecialchars($student['student_number']); ?></span>
                        </div>
                    </div>
                    <a href="student_login.php" class="logout-btn">
                        <i class="fas fa-sign-out-alt"></i> Logout
                    </a>
                </div>
            </div>
        </div>
    </header>

    <!-- Main Content -->
    <main class="dashboard-main">
        <div class="container">
            <!-- Welcome Section -->
            <div class="welcome-section">
                <h1><i class="fas fa-hand-peace"></i> Welcome, <?php echo htmlspecialchars($student['user_name']); ?>!</h1>
                <p class="welcome-message">
                    <?php if ($has_voted): ?>
                        Thank you for participating in the Student Union Election. Your vote has been recorded.
                    <?php else: ?>
                        Cast your vote for the Student Union Election. Your voice matters!
                    <?php endif; ?>
                </p>
                
                <!-- Status Badge -->
                <div class="status-badge <?php echo $has_voted ? 'voted' : 'not-voted'; ?>">
                    <i class="fas <?php echo $has_voted ? 'fa-check-circle' : 'fa-clock'; ?>"></i>
                    <span><?php echo $has_voted ? 'VOTE SUBMITTED' : 'READY TO VOTE'; ?></span>
                </div>
            </div>

            <!-- Messages -->
            <?php if ($error): ?>
                <div class="alert error">
                    <i class="fas fa-exclamation-circle"></i>
                    <span><?php echo htmlspecialchars($error); ?></span>
                </div>
            <?php endif; ?>
            
            <?php if ($success): ?>
                <div class="alert success">
                    <i class="fas fa-check-circle"></i>
                    <span><?php echo htmlspecialchars($success); ?></span>
                </div>
            <?php endif; ?>

            <!-- Dashboard Content -->
            <div class="dashboard-content">
                <?php if ($has_voted): ?>
                    <!-- Vote Confirmation -->
                    <div class="vote-confirmation">
                        <div class="confirmation-header">
                            <i class="fas fa-vote-yea"></i>
                            <h2>Your Vote Has Been Recorded</h2>
                        </div>
                        
                        <div class="confirmation-details">
                            <div class="summary-card">
                                <h3><i class="fas fa-clipboard-check"></i> Voting Summary</h3>
                                <div class="summary-list">
                                    <?php foreach ($positions as $position_id => $position): ?>
                                        <div class="summary-item">
                                            <div class="position-title"><?php echo htmlspecialchars($position['position_name']); ?></div>
                                            <div class="candidate-choice">
                                                <i class="fas fa-user-check"></i>
                                                <span>
                                                    <?php 
                                                    if (isset($student_votes[$position_id])) {
                                                        echo htmlspecialchars($student_votes[$position_id]['candidate_name']);
                                                    } else {
                                                        echo "Not recorded";
                                                    }
                                                    ?>
                                                </span>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            
                            <div class="action-cards">
                                <div class="action-card">
                                    <i class="fas fa-chart-bar"></i>
                                    <h3>View Results</h3>
                                    <p>See live election results</p>
                                    <a href="results.php" class="card-btn">
                                        <i class="fas fa-eye"></i> View Results
                                    </a>
                                </div>
                                
                                <div class="action-card">
                                    <i class="fas fa-history"></i>
                                    <h3>Voting History</h3>
                                    <p>Review your voting activity</p>
                                    <a href="#" class="card-btn">
                                        <i class="fas fa-list"></i> View History
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php else: ?>
                    <!-- Voting Form -->
                    <form method="POST" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']) . '?token=' . urlencode($student_number) . '&type=student'; ?>">
                        <div class="voting-form">
                            <div class="form-header">
                                <i class="fas fa-ballot"></i>
                                <h2>Student Union Election Ballot</h2>
                                <p class="form-instruction">Select one candidate for each position</p>
                            </div>
                            
                            <div class="positions-container">
                                <?php foreach ($positions as $position_id => $position): ?>
                                    <div class="position-card">
                                        <div class="position-header">
                                            <h3><?php echo htmlspecialchars($position['position_name']); ?></h3>
                                            <span class="position-badge">Select 1 Candidate</span>
                                        </div>
                                        
                                        <p class="position-description">
                                            <?php echo htmlspecialchars($position['position_description']); ?>
                                        </p>
                                        
                                        <div class="candidates-list">
                                            <?php if (isset($candidates[$position_id]) && count($candidates[$position_id]) > 0): ?>
                                                <?php foreach ($candidates[$position_id] as $candidate): ?>
                                                    <div class="candidate-option">
                                                        <input type="radio" 
                                                               name="votes[<?php echo $position_id; ?>]" 
                                                               value="<?php echo $candidate['candidate_id']; ?>" 
                                                               id="candidate_<?php echo $candidate['candidate_id']; ?>"
                                                               <?php echo (isset($_POST['votes'][$position_id]) && $_POST['votes'][$position_id] == $candidate['candidate_id']) ? 'checked' : ''; ?>>
                                                        <label for="candidate_<?php echo $candidate['candidate_id']; ?>">
                                                            <div class="candidate-info">
                                                                <div class="candidate-avatar">
                                                                    <i class="fas fa-user"></i>
                                                                </div>
                                                                <div class="candidate-details">
                                                                    <h4><?php echo htmlspecialchars($candidate['user_name']); ?></h4>
                                                                    <p class="candidate-meta">
                                                                        <?php echo htmlspecialchars($candidate['department']); ?> • 
                                                                        <?php echo htmlspecialchars($candidate['year_level']); ?>
                                                                    </p>
                                                                    <?php if (!empty($candidate['campaign_slogan'])): ?>
                                                                        <p class="candidate-slogan">
                                                                            <i class="fas fa-quote-left"></i>
                                                                            <?php echo htmlspecialchars($candidate['campaign_slogan']); ?>
                                                                        </p>
                                                                    <?php endif; ?>
                                                                </div>
                                                            </div>
                                                        </label>
                                                    </div>
                                                <?php endforeach; ?>
                                            <?php else: ?>
                                                <div class="no-candidates">
                                                    <i class="fas fa-users-slash"></i>
                                                    <p>No candidates registered for this position</p>
                                                </div>
                                            <?php endif; ?>
                                            
                                            <?php if (isset($vote_errors[$position_id])): ?>
                                                <div class="field-error">
                                                    <i class="fas fa-exclamation-triangle"></i>
                                                    <?php echo htmlspecialchars($vote_errors[$position_id]); ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            
                            <div class="form-actions">
                                <button type="button" class="btn-secondary" onclick="window.location.href='student_login.php'">
                                    <i class="fas fa-times"></i> Cancel
                                </button>
                                <button type="submit" class="btn-primary">
                                    <i class="fas fa-paper-plane"></i> Submit Vote
                                </button>
                            </div>
                            
                            <div class="voting-note">
                                <i class="fas fa-info-circle"></i>
                                <p><strong>Important:</strong> Once you submit your vote, you cannot change it. Please review your selections carefully before submitting.</p>
                            </div>
                        </div>
                    </form>
                <?php endif; ?>
                
                <!-- Student Information Card -->
                <div class="info-card">
                    <div class="info-header">
                        <i class="fas fa-id-card"></i>
                        <h3>Student Information</h3>
                    </div>
                    <div class="info-content">
                        <div class="info-row">
                            <span class="info-label">Full Name:</span>
                            <span class="info-value"><?php echo htmlspecialchars($student['user_name']); ?></span>
                        </div>
                        <div class="info-row">
                            <span class="info-label">Student Number:</span>
                            <span class="info-value"><?php echo htmlspecialchars($student['student_number']); ?></span>
                        </div>
                        <div class="info-row">
                            <span class="info-label">Email:</span>
                            <span class="info-value"><?php echo htmlspecialchars($student['email']); ?></span>
                        </div>
                        <div class="info-row">
                            <span class="info-label">Department:</span>
                            <span class="info-value"><?php echo htmlspecialchars($student['department']); ?></span>
                        </div>
                        <div class="info-row">
                            <span class="info-label">Year Level:</span>
                            <span class="info-value"><?php echo htmlspecialchars($student['year_level']); ?></span>
                        </div>
                        <div class="info-row">
                            <span class="info-label">Voting Status:</span>
                            <span class="info-value status-<?php echo $has_voted ? 'voted' : 'pending'; ?>">
                                <i class="fas fa-<?php echo $has_voted ? 'check' : 'clock'; ?>"></i>
                                <?php echo $has_voted ? 'Vote Submitted' : 'Pending'; ?>
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <!-- Footer -->
    <footer class="dashboard-footer">
        <div class="container">
            <p>Student Union Voting System &copy; <?php echo date('Y'); ?>. All rights reserved.</p>
            <p class="footer-links">
                <a href="#"><i class="fas fa-question-circle"></i> Help Center</a>
                <a href="#"><i class="fas fa-shield-alt"></i> Privacy Policy</a>
                <a href="#"><i class="fas fa-file-contract"></i> Terms of Service</a>
            </p>
        </div>
    </footer>

    <!-- JavaScript -->
    <script>
        // Form validation
        document.addEventListener('DOMContentLoaded', function() {
            const form = document.querySelector('form');
            if (form) {
                form.addEventListener('submit', function(e) {
                    const radioGroups = document.querySelectorAll('input[type="radio"]');
                    let allChecked = true;
                    
                    // Check each position has a selection
                    const positionIds = <?php echo json_encode(array_keys($positions)); ?>;
                    
                    positionIds.forEach(positionId => {
                        const radios = document.querySelectorAll(`input[name="votes[${positionId}]"]`);
                        let positionChecked = false;
                        
                        radios.forEach(radio => {
                            if (radio.checked) positionChecked = true;
                        });
                        
                        if (!positionChecked) {
                            allChecked = false;
                            // Highlight the position card
                            const positionCard = document.querySelector(`input[name="votes[${positionId}]"]`).closest('.position-card');
                            positionCard.classList.add('missing-selection');
                        }
                    });
                    
                    if (!allChecked) {
                        e.preventDefault();
                        alert('Please select a candidate for each position before submitting.');
                    } else {
                        // Confirm submission
                        if (!confirm('Are you sure you want to submit your vote? You cannot change it after submission.')) {
                            e.preventDefault();
                        }
                    }
                });
            }
            
            // Remove highlight when radio is selected
            const radios = document.querySelectorAll('input[type="radio"]');
            radios.forEach(radio => {
                radio.addEventListener('change', function() {
                    const positionCard = this.closest('.position-card');
                    positionCard.classList.remove('missing-selection');
                });
            });
        });
    </script>
</body>
</html>