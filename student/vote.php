<?php
require_once '../config/db.php';

// Check if student is logged in
if (!isset($_SESSION['student_number'])) {
    header("Location: student_login.php");
    exit();
}

// Check if student has already voted
$student_number = $_SESSION['student_number'];
$sql = "SELECT has_voted FROM students WHERE student_number = ?";
$result = dbQuery($sql, [$student_number], "s");

if (!empty($result) && $result[0]['has_voted']) {
    header("Location: already_voted.php");
    exit();
}

// Get all active positions
$sql = "SELECT * FROM positions WHERE is_active = TRUE ORDER BY sort_order";
$positions = dbQuery($sql);

// Get candidates for each position
$candidates_by_position = [];
foreach ($positions as $position) {
    $sql = "SELECT c.*, s.user_name, s.department, s.year_level 
            FROM candidates c 
            JOIN students s ON c.student_number = s.student_number 
            WHERE c.position_id = ? AND c.is_active = TRUE 
            ORDER BY s.user_name";
    $candidates = dbQuery($sql, [$position['position_id']], "i");
    $candidates_by_position[$position['position_id']] = $candidates;
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_vote'])) {
    $errors = [];
    $votes = [];
    
    // Collect all votes
    foreach ($positions as $position) {
        $position_id = $position['position_id'];
        $candidate_id = $_POST['position_' . $position_id] ?? null;
        
        if (empty($candidate_id)) {
            $errors[] = "Please select a candidate for " . $position['position_name'];
        } else {
            $votes[$position_id] = $candidate_id;
        }
    }
    
    if (empty($errors)) {
        try {
            dbBeginTransaction();
            
            // Insert votes for each position
            foreach ($votes as $position_id => $candidate_id) {
                $sql = "INSERT INTO votes (student_number, position_id, candidate_id, ip_address, user_agent) 
                        VALUES (?, ?, ?, ?, ?)";
                $ip_address = $_SERVER['REMOTE_ADDR'];
                $user_agent = $_SERVER['HTTP_USER_AGENT'];
                
                dbQuery($sql, [$student_number, $position_id, $candidate_id, $ip_address, $user_agent], "siiss");
            }
            
            // Mark student as voted
            $sql = "UPDATE students SET has_voted = TRUE WHERE student_number = ?";
            dbQuery($sql, [$student_number], "s");
            
            dbCommit();
            
            // Update session
            $_SESSION['has_voted'] = true;
            
            // Redirect to success page
            header("Location: vote_success.php");
            exit();
            
        } catch (Exception $e) {
            dbRollback();
            $error_message = "Error submitting vote: " . $e->getMessage();
        }
    } else {
        $error_message = implode("<br>", $errors);
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Vote - Student Union Elections</title>
    <style>
        /* Basic styles for the voting page */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 20px;
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
        }

        .header {
            text-align: center;
            color: white;
            margin-bottom: 40px;
            padding: 30px;
            background: rgba(255, 255, 255, 0.1);
            backdrop-filter: blur(10px);
            border-radius: 15px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
        }

        .header h1 {
            font-size: 2.5rem;
            margin-bottom: 10px;
        }

        .header p {
            font-size: 1.2rem;
            opacity: 0.9;
        }

        .voting-form {
            background: white;
            border-radius: 15px;
            padding: 40px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.2);
        }

        .position-section {
            margin-bottom: 50px;
            padding: 30px;
            border: 2px solid #e0e0e0;
            border-radius: 10px;
            transition: all 0.3s ease;
        }

        .position-section:hover {
            border-color: #3498db;
            box-shadow: 0 5px 20px rgba(52, 152, 219, 0.1);
        }

        .position-section.current {
            border-color: #3498db;
            background: #f8fafc;
        }

        .position-header {
            margin-bottom: 25px;
            padding-bottom: 15px;
            border-bottom: 2px solid #3498db;
        }

        .position-header h2 {
            color: #2c3e50;
            font-size: 1.8rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .position-header .position-number {
            background: #3498db;
            color: white;
            width: 36px;
            height: 36px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
        }

        .position-description {
            color: #666;
            font-size: 1.1rem;
            margin-bottom: 25px;
            padding: 15px;
            background: #f8f9fa;
            border-radius: 8px;
            border-left: 4px solid #3498db;
        }

        .candidates-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
            margin-top: 20px;
        }

        .candidate-card {
            background: white;
            border: 2px solid #e0e0e0;
            border-radius: 10px;
            padding: 25px;
            cursor: pointer;
            transition: all 0.3s ease;
            position: relative;
        }

        .candidate-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
            border-color: #3498db;
        }

        .candidate-card.selected {
            border-color: #27ae60;
            background: #f0fff4;
            box-shadow: 0 5px 20px rgba(39, 174, 96, 0.2);
        }

        .candidate-card input[type="radio"] {
            position: absolute;
            opacity: 0;
            width: 0;
            height: 0;
        }

        .candidate-info h3 {
            color: #2c3e50;
            margin-bottom: 10px;
            font-size: 1.4rem;
        }

        .candidate-meta {
            color: #666;
            font-size: 0.95rem;
            margin-bottom: 15px;
        }

        .candidate-slogan {
            color: #3498db;
            font-style: italic;
            padding: 10px;
            background: #f8fafc;
            border-radius: 5px;
            border-left: 3px solid #3498db;
            margin-top: 15px;
        }

        .selection-indicator {
            position: absolute;
            top: -10px;
            right: -10px;
            background: #27ae60;
            color: white;
            width: 30px;
            height: 30px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.8rem;
            opacity: 0;
            transform: scale(0);
            transition: all 0.3s ease;
        }

        .candidate-card.selected .selection-indicator {
            opacity: 1;
            transform: scale(1);
        }

        /* Navigation */
        .navigation {
            display: flex;
            justify-content: space-between;
            margin-top: 40px;
            padding-top: 30px;
            border-top: 2px solid #e0e0e0;
        }

        .btn {
            padding: 15px 35px;
            border: none;
            border-radius: 50px;
            font-size: 1.1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .btn-prev {
            background: #95a5a6;
            color: white;
        }

        .btn-prev:hover {
            background: #7f8c8d;
            transform: translateX(-5px);
        }

        .btn-next {
            background: #3498db;
            color: white;
        }

        .btn-next:hover {
            background: #2980b9;
            transform: translateX(5px);
        }

        .btn-submit {
            background: #27ae60;
            color: white;
            width: 100%;
            justify-content: center;
            margin-top: 20px;
        }

        .btn-submit:hover {
            background: #219653;
            transform: translateY(-3px);
            box-shadow: 0 10px 25px rgba(39, 174, 96, 0.3);
        }

        .btn:disabled {
            opacity: 0.5;
            cursor: not-allowed;
            transform: none !important;
        }

        /* Progress bar */
        .progress-container {
            margin-bottom: 40px;
        }

        .progress-header {
            display: flex;
            justify-content: space-between;
            margin-bottom: 10px;
            color: white;
        }

        .progress-bar {
            height: 10px;
            background: rgba(255, 255, 255, 0.2);
            border-radius: 5px;
            overflow: hidden;
        }

        .progress-fill {
            height: 100%;
            background: #27ae60;
            border-radius: 5px;
            width: 0%;
            transition: width 0.5s ease;
        }

        /* Error message */
        .error-message {
            background: #e74c3c;
            color: white;
            padding: 15px 25px;
            border-radius: 10px;
            margin-bottom: 30px;
            display: flex;
            align-items: center;
            gap: 15px;
            animation: slideIn 0.3s ease;
        }

        @keyframes slideIn {
            from {
                opacity: 0;
                transform: translateY(-20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* Required indicator */
        .required {
            color: #e74c3c;
            font-size: 1.2rem;
            margin-left: 5px;
        }

        /* Instructions */
        .instructions {
            background: #fff3cd;
            color: #856404;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 30px;
            border-left: 4px solid #ffc107;
        }

        .instructions h3 {
            margin-bottom: 10px;
            color: #856404;
        }

        .instructions ul {
            padding-left: 20px;
        }

        .instructions li {
            margin-bottom: 8px;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .container {
                padding: 10px;
            }
            
            .header {
                padding: 20px;
                margin-bottom: 20px;
            }
            
            .header h1 {
                font-size: 2rem;
            }
            
            .voting-form {
                padding: 20px;
            }
            
            .position-section {
                padding: 20px;
                margin-bottom: 30px;
            }
            
            .position-header h2 {
                font-size: 1.5rem;
            }
            
            .candidates-grid {
                grid-template-columns: 1fr;
            }
            
            .btn {
                padding: 12px 25px;
                font-size: 1rem;
            }
            
            .navigation {
                flex-direction: column;
                gap: 15px;
            }
            
            .navigation .btn {
                width: 100%;
                justify-content: center;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>Student Union Elections</h1>
            <p>Cast your vote for the student union representatives</p>
            <div class="progress-container">
                <div class="progress-header">
                    <span>Progress</span>
                    <span id="progress-text">0/<?php echo count($positions); ?> positions</span>
                </div>
                <div class="progress-bar">
                    <div class="progress-fill" id="progress-fill"></div>
                </div>
            </div>
        </div>

        <?php if (isset($error_message)): ?>
            <div class="error-message">
                <i class="fas fa-exclamation-triangle"></i>
                <div>
                    <strong>Please fix the following errors:</strong>
                    <p><?php echo $error_message; ?></p>
                </div>
            </div>
        <?php endif; ?>

        <div class="instructions">
            <h3><i class="fas fa-info-circle"></i> Voting Instructions</h3>
            <ul>
                <li>You must vote for <strong>EVERY position</strong> listed below</li>
                <li>Click on a candidate card to select your choice</li>
                <li>Review your selections before submitting</li>
                <li>Once submitted, you cannot change your vote</li>
                <li>Your vote is anonymous and confidential</li>
            </ul>
        </div>

        <form method="POST" action="" class="voting-form" id="votingForm">
            <input type="hidden" name="submit_vote" value="1">
            
            <?php foreach ($positions as $index => $position): ?>
                <div class="position-section" id="position-<?php echo $position['position_id']; ?>">
                    <div class="position-header">
                        <h2>
                            <span class="position-number"><?php echo $index + 1; ?></span>
                            <?php echo htmlspecialchars($position['position_name']); ?>
                            <span class="required">*</span>
                        </h2>
                    </div>
                    
                    <?php if (!empty($position['description'])): ?>
                        <div class="position-description">
                            <?php echo htmlspecialchars($position['description']); ?>
                        </div>
                    <?php endif; ?>
                    
                    <div class="candidates-grid">
                        <?php 
                        $candidates = $candidates_by_position[$position['position_id']] ?? [];
                        if (empty($candidates)): ?>
                            <div style="grid-column: 1 / -1; text-align: center; padding: 30px; background: #f8f9fa; border-radius: 10px;">
                                <h3>No candidates registered for this position</h3>
                                <p>You can skip this position or contact the election committee</p>
                            </div>
                        <?php else: ?>
                            <?php foreach ($candidates as $candidate): ?>
                                <label class="candidate-card">
                                    <input type="radio" 
                                           name="position_<?php echo $position['position_id']; ?>" 
                                           value="<?php echo $candidate['candidate_id']; ?>" 
                                           class="candidate-radio"
                                           required>
                                    <div class="selection-indicator">
                                        <i class="fas fa-check"></i>
                                    </div>
                                    <div class="candidate-info">
                                        <h3><?php echo htmlspecialchars($candidate['user_name']); ?></h3>
                                        <div class="candidate-meta">
                                            <p><strong>Department:</strong> <?php echo htmlspecialchars($candidate['department']); ?></p>
                                            <p><strong>Year:</strong> <?php echo htmlspecialchars($candidate['year_level']); ?></p>
                                        </div>
                                        <?php if (!empty($candidate['campaign_slogan'])): ?>
                                            <div class="candidate-slogan">
                                                "<?php echo htmlspecialchars($candidate['campaign_slogan']); ?>"
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </label>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
            
            <div class="navigation">
                <button type="button" class="btn btn-prev" id="prevBtn" onclick="prevPosition()">
                    <i class="fas fa-arrow-left"></i> Previous Position
                </button>
                
                <button type="button" class="btn btn-next" id="nextBtn" onclick="nextPosition()">
                    Next Position <i class="fas fa-arrow-right"></i>
                </button>
            </div>
            
            <div style="text-align: center; margin-top: 50px;">
                <button type="submit" class="btn btn-submit">
                    <i class="fas fa-paper-plane"></i> Submit Your Vote
                </button>
                <p style="color: #666; margin-top: 15px; font-size: 0.9rem;">
                    <i class="fas fa-shield-alt"></i> Your vote is secure and anonymous
                </p>
            </div>
        </form>
    </div>

    <script>
        // Position navigation
        let currentPosition = 0;
        const positionSections = document.querySelectorAll('.position-section');
        
        function updateNavigation() {
            document.getElementById('prevBtn').style.display = currentPosition === 0 ? 'none' : 'flex';
            document.getElementById('nextBtn').style.display = currentPosition === positionSections.length - 1 ? 'none' : 'flex';
            
            // Show only current position
            positionSections.forEach((section, index) => {
                if (index === currentPosition) {
                    section.classList.add('current');
                    section.style.display = 'block';
                } else {
                    section.classList.remove('current');
                    section.style.display = 'none';
                }
            });
            
            // Update progress
            const totalPositions = positionSections.length;
            const completed = document.querySelectorAll('.candidate-card.selected').length;
            const progress = (completed / totalPositions) * 100;
            
            document.getElementById('progress-fill').style.width = progress + '%';
            document.getElementById('progress-text').textContent = completed + '/' + totalPositions + ' positions';
        }
        
        function nextPosition() {
            if (currentPosition < positionSections.length - 1) {
                currentPosition++;
                updateNavigation();
                scrollToTop();
            }
        }
        
        function prevPosition() {
            if (currentPosition > 0) {
                currentPosition--;
                updateNavigation();
                scrollToTop();
            }
        }
        
        function scrollToTop() {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }
        
        // Candidate selection
        document.querySelectorAll('.candidate-card').forEach(card => {
            const radio = card.querySelector('.candidate-radio');
            
            card.addEventListener('click', () => {
                // Deselect all cards in this position
                const positionId = radio.name;
                document.querySelectorAll(`input[name="${positionId}"]`).forEach(r => {
                    r.closest('.candidate-card').classList.remove('selected');
                });
                
                // Select current card
                radio.checked = true;
                card.classList.add('selected');
                
                // Auto-advance to next position after selection
                setTimeout(() => {
                    const hasNext = currentPosition < positionSections.length - 1;
                    if (hasNext) {
                        nextPosition();
                    }
                }, 500);
                
                updateNavigation();
            });
        });
        
        // Form validation
        document.getElementById('votingForm').addEventListener('submit', function(e) {
            const allSelected = Array.from(document.querySelectorAll('.position-section')).every(section => {
                const positionId = section.id.replace('position-', '');
                const selected = section.querySelector('.candidate-radio:checked');
                return selected !== null;
            });
            
            if (!allSelected) {
                e.preventDefault();
                alert('Please complete your vote by selecting candidates for all positions!');
                
                // Find first unselected position
                const unselectedSections = Array.from(document.querySelectorAll('.position-section')).filter(section => {
                    const selected = section.querySelector('.candidate-radio:checked');
                    return selected === null;
                });
                
                if (unselectedSections.length > 0) {
                    const firstUnselected = unselectedSections[0];
                    firstUnselected.style.display = 'block';
                    firstUnselected.scrollIntoView({ behavior: 'smooth' });
                    
                    // Highlight the position
                    firstUnselected.style.animation = 'none';
                    setTimeout(() => {
                        firstUnselected.style.animation = 'pulse 1.5s infinite';
                    }, 10);
                    
                    // Add pulse animation
                    const style = document.createElement('style');
                    style.textContent = `
                        @keyframes pulse {
                            0% { box-shadow: 0 0 0 0 rgba(231, 76, 60, 0.7); }
                            70% { box-shadow: 0 0 0 10px rgba(231, 76, 60, 0); }
                            100% { box-shadow: 0 0 0 0 rgba(231, 76, 60, 0); }
                        }
                    `;
                    document.head.appendChild(style);
                }
            }
        });
        
        // Initialize
        document.addEventListener('DOMContentLoaded', () => {
            updateNavigation();
            
            // Pre-select if returning to page
            document.querySelectorAll('.candidate-radio:checked').forEach(radio => {
                radio.closest('.candidate-card').classList.add('selected');
            });
            
            // Add confirmation dialog
            const submitBtn = document.querySelector('.btn-submit');
            if (submitBtn) {
                submitBtn.addEventListener('click', function(e) {
                    if (!confirm('Are you sure you want to submit your vote?\n\nYou cannot change your vote after submission.')) {
                        e.preventDefault();
                    }
                });
            }
        });
    </script>
</body>
</html>