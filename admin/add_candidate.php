<?php
// add_candidate.php
// Admin page for adding candidates

// Include database configuration
require_once '../config/db.php';

// Initialize variables
$message = '';
$message_type = ''; // success, error, warning
$students = [];
$positions = [];
$candidate_data = [];

// Check if admin is logged in (simple token check)
if (!isset($_GET['admin_token']) || $_GET['admin_token'] !== 'admin123') {
    header("Location: admin_login.php");
    exit();
}

// Get all students for dropdown
$sql = "SELECT student_number, user_name, department, year_level 
        FROM students 
        ORDER BY user_name";
$students = dbQuery($sql);

// Get active positions for dropdown
$sql = "SELECT position_id, position_name 
        FROM positions 
        WHERE is_active = TRUE 
        ORDER BY position_name";
$positions = dbQuery($sql);

// Get existing candidates (for checking duplicates)
$sql = "SELECT c.*, s.user_name, p.position_name 
        FROM candidates c 
        JOIN students s ON c.student_number = s.student_number 
        JOIN positions p ON c.position_id = p.position_id 
        ORDER BY c.position_id, s.user_name";
$existing_candidates = dbQuery($sql);

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $student_number = trim($_POST['student_number'] ?? '');
    $position_id = trim($_POST['position_id'] ?? '');
    $campaign_slogan = trim($_POST['campaign_slogan'] ?? '');
    
    // Validate inputs
    $errors = [];
    
    if (empty($student_number)) {
        $errors[] = "Please select a student";
    }
    
    if (empty($position_id)) {
        $errors[] = "Please select a position";
    }
    
    if (empty($campaign_slogan)) {
        $errors[] = "Campaign slogan is required";
    } elseif (strlen($campaign_slogan) > 255) {
        $errors[] = "Campaign slogan must be less than 255 characters";
    }
    
    // Check if student exists
    if (!empty($student_number) && !studentExists($student_number)) {
        $errors[] = "Selected student does not exist";
    }
    
    // Check if position exists and is active
    if (!empty($position_id)) {
        $sql = "SELECT position_name FROM positions WHERE position_id = ? AND is_active = TRUE";
        $position_check = dbQuery($sql, [$position_id], "i");
        
        if (empty($position_check)) {
            $errors[] = "Selected position is not active or does not exist";
        }
    }
    
    // Check if student is already a candidate for any position
    if (!empty($student_number)) {
        $sql = "SELECT COUNT(*) as count FROM candidates WHERE student_number = ?";
        $existing_count = dbQuery($sql, [$student_number], "s");
        
        if (!empty($existing_count) && $existing_count[0]['count'] > 0) {
            // Get the existing candidacy details
            $sql = "SELECT p.position_name FROM candidates c 
                    JOIN positions p ON c.position_id = p.position_id 
                    WHERE c.student_number = ?";
            $existing_candidate = dbQuery($sql, [$student_number], "s");
            
            if (!empty($existing_candidate)) {
                $errors[] = "This student is already a candidate for position: " . $existing_candidate[0]['position_name'];
            }
        }
    }
    
    // Check if student is already a candidate for this specific position
    if (!empty($student_number) && !empty($position_id)) {
        $sql = "SELECT COUNT(*) as count FROM candidates WHERE student_number = ? AND position_id = ?";
        $existing_specific = dbQuery($sql, [$student_number, $position_id], "si");
        
        if (!empty($existing_specific) && $existing_specific[0]['count'] > 0) {
            $errors[] = "This student is already a candidate for this position";
        }
    }
    
    // If no errors, insert candidate
    if (empty($errors)) {
        try {
            dbBeginTransaction();
            
            $sql = "INSERT INTO candidates (student_number, position_id, campaign_slogan) VALUES (?, ?, ?)";
            $result = dbQuery($sql, [$student_number, $position_id, $campaign_slogan], "sis");
            
            if ($result) {
                dbCommit();
                
                $message = "Candidate successfully added!";
                $message_type = "success";
                
                // Get the newly added candidate details for display
                $sql = "SELECT c.*, s.user_name, p.position_name 
                        FROM candidates c 
                        JOIN students s ON c.student_number = s.student_number 
                        JOIN positions p ON c.position_id = p.position_id 
                        WHERE c.candidate_id = ?";
                $new_candidate = dbQuery($sql, [dbLastInsertId()], "i");
                
                if (!empty($new_candidate)) {
                    $candidate_data = $new_candidate[0];
                }
                
                // Clear form
                $_POST = [];
                
            } else {
                throw new Exception("Failed to add candidate");
            }
            
        } catch (Exception $e) {
            dbRollback();
            $message = "Error adding candidate: " . $e->getMessage();
            $message_type = "error";
        }
    } else {
        $message = implode("<br>", $errors);
        $message_type = "error";
    }
}

// Handle candidate deletion
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $candidate_id = $_GET['delete'];
    
    // Check if candidate exists
    $sql = "SELECT * FROM candidates WHERE candidate_id = ?";
    $candidate = dbQuery($sql, [$candidate_id], "i");
    
    if (!empty($candidate)) {
        // Check if candidate has votes
        $sql = "SELECT COUNT(*) as vote_count FROM votes WHERE candidate_id = ?";
        $vote_check = dbQuery($sql, [$candidate_id], "i");
        
        if (!empty($vote_check) && $vote_check[0]['vote_count'] > 0) {
            $message = "Cannot delete candidate who has already received votes. Remove votes first.";
            $message_type = "error";
        } else {
            try {
                dbBeginTransaction();
                
                $sql = "DELETE FROM candidates WHERE candidate_id = ?";
                $result = dbQuery($sql, [$candidate_id], "i");
                
                if ($result && $result['affected_rows'] > 0) {
                    dbCommit();
                    $message = "Candidate successfully deleted!";
                    $message_type = "success";
                } else {
                    throw new Exception("Failed to delete candidate");
                }
                
            } catch (Exception $e) {
                dbRollback();
                $message = "Error deleting candidate: " . $e->getMessage();
                $message_type = "error";
            }
        }
    } else {
        $message = "Candidate not found";
        $message_type = "error";
    }
    
    // Refresh page to update list
    header("Location: add_candidate.php?admin_token=admin123&message=" . urlencode($message) . "&type=" . $message_type);
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add Candidate - Admin Panel</title>
    <link rel="stylesheet" href="../style/adminCss/add_candidate.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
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
                    <a href="add_candidate.php?admin_token=admin123" class="nav-link active">
                        <i class="fas fa-user-plus"></i> Add Candidate
                    </a>
                    <a href="manage_positions.php?admin_token=admin123" class="nav-link">
                        <i class="fas fa-bullhorn"></i> Manage Positions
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
                <h1><i class="fas fa-user-plus"></i> Add New Candidate</h1>
                <p class="page-subtitle">Register students as candidates for election positions</p>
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
            <?php if ($message_type === 'success' && !empty($candidate_data)): ?>
                <div class="success-card">
                    <div class="success-header">
                        <i class="fas fa-check-circle"></i>
                        <h3>Candidate Added Successfully!</h3>
                    </div>
                    <div class="success-details">
                        <div class="detail-row">
                            <span class="detail-label">Candidate Name:</span>
                            <span class="detail-value"><?php echo htmlspecialchars($candidate_data['user_name']); ?></span>
                        </div>
                        <div class="detail-row">
                            <span class="detail-label">Student Number:</span>
                            <span class="detail-value"><?php echo htmlspecialchars($candidate_data['student_number']); ?></span>
                        </div>
                        <div class="detail-row">
                            <span class="detail-label">Position:</span>
                            <span class="detail-value"><?php echo htmlspecialchars($candidate_data['position_name']); ?></span>
                        </div>
                        <div class="detail-row">
                            <span class="detail-label">Campaign Slogan:</span>
                            <span class="detail-value">"<?php echo htmlspecialchars($candidate_data['campaign_slogan']); ?>"</span>
                        </div>
                        <div class="detail-row">
                            <span class="detail-label">Candidate ID:</span>
                            <span class="detail-value badge">#<?php echo $candidate_data['candidate_id']; ?></span>
                        </div>
                    </div>
                    <div class="success-actions">
                        <button class="btn-secondary" onclick="resetForm()">
                            <i class="fas fa-plus"></i> Add Another Candidate
                        </button>
                        <a href="manage_candidates.php?admin_token=admin123" class="btn-primary">
                            <i class="fas fa-list"></i> View All Candidates
                        </a>
                    </div>
                </div>
            <?php endif; ?>

            <div class="content-grid">
                <!-- Left Column: Add Candidate Form -->
                <div class="content-left">
                    <div class="form-card">
                        <div class="form-header">
                            <h2><i class="fas fa-user-edit"></i> Candidate Registration Form</h2>
                            <p class="form-subtitle">Fill in the details below to register a new candidate</p>
                        </div>

                        <form method="POST" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']) . '?admin_token=admin123'; ?>" id="candidateForm">
                            <div class="form-group">
                                <label for="student_number">
                                    <i class="fas fa-user-graduate"></i> Select Student
                                </label>
                                <select name="student_number" id="student_number" class="form-select" required>
                                    <option value="">-- Choose a Student --</option>
                                    <?php foreach ($students as $student): ?>
                                        <option value="<?php echo htmlspecialchars($student['student_number']); ?>"
                                            <?php echo (isset($_POST['student_number']) && $_POST['student_number'] == $student['student_number']) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($student['user_name']); ?> 
                                            (<?php echo htmlspecialchars($student['student_number']); ?>)
                                            - <?php echo htmlspecialchars($student['department']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="form-hint">
                                    <i class="fas fa-info-circle"></i> Only students not already registered as candidates are shown
                                </div>
                            </div>

                            <div class="form-group">
                                <label for="position_id">
                                    <i class="fas fa-bullhorn"></i> Select Position
                                </label>
                                <select name="position_id" id="position_id" class="form-select" required>
                                    <option value="">-- Choose a Position --</option>
                                    <?php foreach ($positions as $position): ?>
                                        <option value="<?php echo $position['position_id']; ?>"
                                            <?php echo (isset($_POST['position_id']) && $_POST['position_id'] == $position['position_id']) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($position['position_name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="form-hint">
                                    <i class="fas fa-info-circle"></i> Only active positions are shown
                                </div>
                            </div>

                            <div class="form-group">
                                <label for="campaign_slogan">
                                    <i class="fas fa-quote-left"></i> Campaign Slogan
                                </label>
                                <textarea name="campaign_slogan" id="campaign_slogan" class="form-textarea" 
                                          rows="3" placeholder="Enter candidate's campaign slogan (max 255 characters)" 
                                          required><?php echo isset($_POST['campaign_slogan']) ? htmlspecialchars($_POST['campaign_slogan']) : ''; ?></textarea>
                                <div class="char-counter">
                                    <span id="charCount">0</span> / 255 characters
                                </div>
                            </div>

                            <div class="form-group">
                                <label for="candidate_photo">
                                    <i class="fas fa-camera"></i> Candidate Photo (Optional)
                                </label>
                                <div class="file-upload">
                                    <input type="file" id="candidate_photo" name="candidate_photo" 
                                           class="file-input" accept="image/*">
                                    <label for="candidate_photo" class="file-label">
                                        <i class="fas fa-cloud-upload-alt"></i>
                                        <span>Choose photo...</span>
                                    </label>
                                    <div class="file-hint">
                                        <i class="fas fa-info-circle"></i> Max size: 2MB | Formats: JPG, PNG, GIF
                                    </div>
                                </div>
                            </div>

                            <div class="form-actions">
                                <button type="reset" class="btn-secondary">
                                    <i class="fas fa-redo"></i> Clear Form
                                </button>
                                <button type="submit" class="btn-primary">
                                    <i class="fas fa-user-plus"></i> Register Candidate
                                </button>
                            </div>
                        </form>
                    </div>

                    <!-- Quick Stats -->
                    <div class="stats-card">
                        <h3><i class="fas fa-chart-pie"></i> Quick Statistics</h3>
                        <div class="stats-grid">
                            <div class="stat-item">
                                <div class="stat-icon total-students">
                                    <i class="fas fa-users"></i>
                                </div>
                                <div class="stat-info">
                                    <h4>Total Students</h4>
                                    <p class="stat-number"><?php echo count($students); ?></p>
                                </div>
                            </div>
                            <div class="stat-item">
                                <div class="stat-icon total-positions">
                                    <i class="fas fa-bullhorn"></i>
                                </div>
                                <div class="stat-info">
                                    <h4>Active Positions</h4>
                                    <p class="stat-number"><?php echo count($positions); ?></p>
                                </div>
                            </div>
                            <div class="stat-item">
                                <div class="stat-icon total-candidates">
                                    <i class="fas fa-user-tie"></i>
                                </div>
                                <div class="stat-info">
                                    <h4>Registered Candidates</h4>
                                    <p class="stat-number"><?php echo count($existing_candidates); ?></p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Right Column: Existing Candidates -->
                <div class="content-right">
                    <div class="candidates-card">
                        <div class="card-header">
                            <h3><i class="fas fa-list-ol"></i> Existing Candidates</h3>
                            <div class="header-actions">
                                <span class="badge"><?php echo count($existing_candidates); ?> Total</span>
                                <a href="manage_candidates.php?admin_token=admin123" class="btn-small">
                                    <i class="fas fa-cog"></i> Manage All
                                </a>
                            </div>
                        </div>

                        <?php if (empty($existing_candidates)): ?>
                            <div class="empty-state">
                                <i class="fas fa-user-slash"></i>
                                <h4>No Candidates Yet</h4>
                                <p>No candidates have been registered yet. Use the form to add the first candidate.</p>
                            </div>
                        <?php else: ?>
                            <div class="candidates-list">
                                <?php 
                                $current_position = '';
                                foreach ($existing_candidates as $candidate): 
                                    if ($current_position !== $candidate['position_name']):
                                        $current_position = $candidate['position_name'];
                                ?>
                                    <div class="position-group">
                                        <div class="position-header">
                                            <h4><?php echo htmlspecialchars($candidate['position_name']); ?></h4>
                                            <span class="position-count">
                                                <?php 
                                                $position_count = array_filter($existing_candidates, function($c) use ($candidate) {
                                                    return $c['position_name'] === $candidate['position_name'];
                                                });
                                                echo count($position_count) . ' candidate(s)';
                                                ?>
                                            </span>
                                        </div>
                                <?php endif; ?>
                                
                                <div class="candidate-item">
                                    <div class="candidate-avatar">
                                        <i class="fas fa-user-graduate"></i>
                                    </div>
                                    <div class="candidate-details">
                                        <h5><?php echo htmlspecialchars($candidate['user_name']); ?></h5>
                                        <p class="candidate-meta">
                                            <span><i class="fas fa-id-card"></i> <?php echo htmlspecialchars($candidate['student_number']); ?></span>
                                            <?php if (!empty($candidate['campaign_slogan'])): ?>
                                                <span class="candidate-slogan" title="<?php echo htmlspecialchars($candidate['campaign_slogan']); ?>">
                                                    <i class="fas fa-quote-left"></i> "<?php 
                                                    echo strlen($candidate['campaign_slogan']) > 50 
                                                        ? substr(htmlspecialchars($candidate['campaign_slogan']), 0, 50) . '...' 
                                                        : htmlspecialchars($candidate['campaign_slogan']); 
                                                    ?>"
                                                </span>
                                            <?php endif; ?>
                                        </p>
                                    </div>
                                    <div class="candidate-actions">
                                        <a href="edit_candidate.php?admin_token=admin123&id=<?php echo $candidate['candidate_id']; ?>" 
                                           class="action-btn edit" title="Edit">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                        <a href="?admin_token=admin123&delete=<?php echo $candidate['candidate_id']; ?>" 
                                           class="action-btn delete" 
                                           title="Delete"
                                           onclick="return confirm('Are you sure you want to delete this candidate?\n\nCandidate: <?php echo addslashes($candidate['user_name']); ?>\nPosition: <?php echo addslashes($candidate['position_name']); ?>')">
                                            <i class="fas fa-trash"></i>
                                        </a>
                                    </div>
                                </div>
                                
                                <?php 
                                // Check if next candidate has different position
                                $next_index = array_search($candidate, $existing_candidates) + 1;
                                if ($next_index >= count($existing_candidates) || 
                                    $existing_candidates[$next_index]['position_name'] !== $current_position):
                                ?>
                                    </div> <!-- Close position-group -->
                                <?php endif; ?>
                                
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Position Summary -->
                    <div class="summary-card">
                        <h3><i class="fas fa-clipboard-list"></i> Position Summary</h3>
                        <div class="summary-list">
                            <?php 
                            // Group candidates by position
                            $positions_summary = [];
                            foreach ($existing_candidates as $candidate) {
                                $position_name = $candidate['position_name'];
                                if (!isset($positions_summary[$position_name])) {
                                    $positions_summary[$position_name] = 0;
                                }
                                $positions_summary[$position_name]++;
                            }
                            
                            // Add positions with no candidates
                            foreach ($positions as $position) {
                                if (!isset($positions_summary[$position['position_name']])) {
                                    $positions_summary[$position['position_name']] = 0;
                                }
                            }
                            
                            ksort($positions_summary);
                            ?>
                            
                            <?php foreach ($positions_summary as $position_name => $candidate_count): ?>
                                <div class="summary-item">
                                    <div class="summary-position">
                                        <i class="fas fa-bullhorn"></i>
                                        <span><?php echo htmlspecialchars($position_name); ?></span>
                                    </div>
                                    <div class="summary-count">
                                        <span class="count-badge <?php echo $candidate_count > 0 ? 'has-candidates' : 'no-candidates'; ?>">
                                            <?php echo $candidate_count; ?> candidates
                                        </span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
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
                    <p>Admin Panel v1.0 | Candidate Management</p>
                </div>
                <div class="footer-meta">
                    <span><i class="fas fa-database"></i> Total Candidates: <?php echo count($existing_candidates); ?></span>
                    <span><i class="fas fa-calendar-alt"></i> <?php echo date('F j, Y'); ?></span>
                </div>
            </div>
        </div>
    </footer>

    <!-- JavaScript Libraries -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

    <!-- JavaScript -->
    <script>
        // Initialize Select2
        $(document).ready(function() {
            $('#student_number').select2({
                placeholder: '-- Choose a Student --',
                allowClear: true,
                width: '100%'
            });
            
            $('#position_id').select2({
                placeholder: '-- Choose a Position --',
                allowClear: true,
                width: '100%'
            });
        });

        // Character counter for campaign slogan
        const sloganTextarea = document.getElementById('campaign_slogan');
        const charCount = document.getElementById('charCount');
        
        if (sloganTextarea && charCount) {
            sloganTextarea.addEventListener('input', function() {
                const length = this.value.length;
                charCount.textContent = length;
                
                // Change color when approaching limit
                if (length > 200) {
                    charCount.style.color = '#e74c3c';
                } else if (length > 150) {
                    charCount.style.color = '#f39c12';
                } else {
                    charCount.style.color = '#27ae60';
                }
            });
            
            // Initial count
            charCount.textContent = sloganTextarea.value.length;
        }

        // File upload preview
        const fileInput = document.getElementById('candidate_photo');
        const fileLabel = document.querySelector('.file-label span');
        
        if (fileInput && fileLabel) {
            fileInput.addEventListener('change', function() {
                if (this.files && this.files[0]) {
                    const fileName = this.files[0].name;
                    fileLabel.textContent = fileName;
                    
                    // Validate file size (2MB)
                    if (this.files[0].size > 2 * 1024 * 1024) {
                        alert('File size must be less than 2MB');
                        this.value = '';
                        fileLabel.textContent = 'Choose photo...';
                    }
                    
                    // Validate file type
                    const allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif'];
                    if (!allowedTypes.includes(this.files[0].type)) {
                        alert('Only JPG, PNG, and GIF images are allowed');
                        this.value = '';
                        fileLabel.textContent = 'Choose photo...';
                    }
                }
            });
        }

        // Form validation
        document.getElementById('candidateForm').addEventListener('submit', function(e) {
            const studentNumber = document.getElementById('student_number').value;
            const positionId = document.getElementById('position_id').value;
            const campaignSlogan = document.getElementById('campaign_slogan').value.trim();
            
            let errors = [];
            
            if (!studentNumber) {
                errors.push('Please select a student');
            }
            
            if (!positionId) {
                errors.push('Please select a position');
            }
            
            if (!campaignSlogan) {
                errors.push('Campaign slogan is required');
            } else if (campaignSlogan.length > 255) {
                errors.push('Campaign slogan must be less than 255 characters');
            }
            
            if (errors.length > 0) {
                e.preventDefault();
                alert('Please fix the following errors:\n\n• ' + errors.join('\n• '));
            }
        });

        // Reset form function
        function resetForm() {
            document.getElementById('candidateForm').reset();
            $('#student_number').val(null).trigger('change');
            $('#position_id').val(null).trigger('change');
            document.getElementById('charCount').textContent = '0';
            document.querySelector('.file-label span').textContent = 'Choose photo...';
            
            // Hide success card
            const successCard = document.querySelector('.success-card');
            if (successCard) {
                successCard.style.display = 'none';
            }
            
            // Scroll to form
            document.querySelector('.form-card').scrollIntoView({ behavior: 'smooth' });
        }

        // Auto-suggest campaign slogans based on position
        document.getElementById('position_id').addEventListener('change', function() {
            const positionText = this.options[this.selectedIndex].text;
            const sloganTextarea = document.getElementById('campaign_slogan');
            
            if (positionText && sloganTextarea && !sloganTextarea.value.trim()) {
                const suggestions = {
                    'President': ['Unity and Progress', 'Voice for All Students', 'Building a Better Future Together'],
                    'Vice President': ['Supporting Student Initiatives', 'Working Hand in Hand', 'Bridge to Success'],
                    'Secretary': ['Transparency in Action', 'Documenting Our Journey', 'Your Voice, Accurately Recorded']
                };
                
                for (const [key, values] of Object.entries(suggestions)) {
                    if (positionText.includes(key)) {
                        sloganTextarea.placeholder = 'Suggestions: ' + values.join(', ');
                        break;
                    }
                }
            }
        });

        // Filter students who are already candidates
        function filterCandidateStudents() {
            // This would typically be done server-side
            // For now, we'll just show all students
            console.log('Filtering students...');
        }

        // Confirm before deleting
        function confirmDelete(candidateName, positionName) {
            return confirm(`Are you sure you want to delete this candidate?\n\nCandidate: ${candidateName}\nPosition: ${positionName}`);
        }

        // Print page
        function printPage() {
            window.print();
        }
    </script>
</body>
</html>