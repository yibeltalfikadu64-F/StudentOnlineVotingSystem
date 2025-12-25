<?php
// vote_results.php
// Election Results Display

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
$positions = [];
$candidates = [];
$vote_counts = [];
$total_voters = 0;
$voted_students = 0;
$vote_percentage = 0;
$election_stats = [];

// Get all positions
$sql = "SELECT * FROM positions WHERE is_active = TRUE ORDER BY position_id";
$result = mysqli_query($conn, $sql);
if ($result) {
    while ($row = mysqli_fetch_assoc($result)) {
        $positions[$row['position_id']] = $row;
    }
}

// Get all candidates with vote counts
$sql = "SELECT 
            c.candidate_id,
            c.position_id,
            c.student_number,
            c.campaign_slogan,
            s.user_name,
            s.department,
            s.year_level,
            COUNT(v.vote_id) as vote_count
        FROM candidates c
        JOIN students s ON c.student_number = s.student_number
        LEFT JOIN votes v ON c.candidate_id = v.candidate_id
        GROUP BY c.candidate_id
        ORDER BY c.position_id, vote_count DESC";

$result = mysqli_query($conn, $sql);
if ($result) {
    while ($row = mysqli_fetch_assoc($result)) {
        $candidates[$row['position_id']][] = $row;
    }
}

// Get vote counts per position
foreach ($positions as $position_id => $position) {
    $sql = "SELECT 
                c.candidate_id,
                c.student_number,
                s.user_name,
                COUNT(v.vote_id) as vote_count
            FROM candidates c
            JOIN students s ON c.student_number = s.student_number
            LEFT JOIN votes v ON c.candidate_id = v.candidate_id
            WHERE c.position_id = ?
            GROUP BY c.candidate_id
            ORDER BY vote_count DESC";
    
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, "i", $position_id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    
    $position_votes = [];
    $total_position_votes = 0;
    
    while ($row = mysqli_fetch_assoc($result)) {
        $position_votes[] = $row;
        $total_position_votes += $row['vote_count'];
    }
    
    $vote_counts[$position_id] = [
        'votes' => $position_votes,
        'total' => $total_position_votes
    ];
    
    mysqli_stmt_close($stmt);
}

// Get election statistics
// Total number of students
$sql = "SELECT COUNT(*) as total FROM students";
$result = mysqli_query($conn, $sql);
$row = mysqli_fetch_assoc($result);
$total_voters = $row['total'];

// Number of students who voted
$sql = "SELECT COUNT(DISTINCT student_number) as voted FROM votes";
$result = mysqli_query($conn, $sql);
$row = mysqli_fetch_assoc($result);
$voted_students = $row['voted'];

// Calculate voting percentage
if ($total_voters > 0) {
    $vote_percentage = round(($voted_students / $total_voters) * 100, 2);
}

// Get voting trends by department
$sql = "SELECT 
            s.department,
            COUNT(DISTINCT s.student_number) as total_students,
            COUNT(DISTINCT v.student_number) as voted_students,
            ROUND((COUNT(DISTINCT v.student_number) * 100.0 / COUNT(DISTINCT s.student_number)), 2) as participation_rate
        FROM students s
        LEFT JOIN votes v ON s.student_number = v.student_number
        GROUP BY s.department
        ORDER BY participation_rate DESC";

$result = mysqli_query($conn, $sql);
$department_stats = [];
while ($row = mysqli_fetch_assoc($result)) {
    $department_stats[] = $row;
}

// Get recent votes
$sql = "SELECT 
            v.voted_at,
            s.user_name as voter_name,
            s2.user_name as candidate_name,
            p.position_name
        FROM votes v
        JOIN students s ON v.student_number = s.student_number
        JOIN candidates c ON v.candidate_id = c.candidate_id
        JOIN students s2 ON c.student_number = s2.student_number
        JOIN positions p ON v.position_id = p.position_id
        ORDER BY v.voted_at DESC
        LIMIT 10";

$result = mysqli_query($conn, $sql);
$recent_votes = [];
while ($row = mysqli_fetch_assoc($result)) {
    $recent_votes[] = $row;
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Election Results - Student Union Voting</title>
    <link rel="stylesheet" href="../style/StudCss/vote_result.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>
    <!-- Header -->
    <header class="results-header">
        <div class="container">
            <div class="header-content">
                <div class="logo">
                    <i class="fas fa-chart-line"></i>
                    <span>Election Results</span>
                </div>
                <div class="header-actions">
                    <a href="student_login.php" class="back-btn">
                        <i class="fas fa-arrow-left"></i> Back to Login
                    </a>
                    <a href="dashboard.php" class="dashboard-btn">
                        <i class="fas fa-tachometer-alt"></i> Dashboard
                    </a>
                </div>
            </div>
        </div>
    </header>

    <!-- Main Content -->
    <main class="results-main">
        <div class="container">
            <!-- Election Overview -->
            <section class="overview-section">
                <div class="section-header">
                    <h1><i class="fas fa-poll"></i> Student Union Election Results</h1>
                    <p class="section-subtitle">Live election results and statistics</p>
                </div>
                
                <div class="stats-grid">
                    <div class="stat-card">
                        <div class="stat-icon total-voters">
                            <i class="fas fa-users"></i>
                        </div>
                        <div class="stat-info">
                            <h3>Total Voters</h3>
                            <p class="stat-number"><?php echo $total_voters; ?></p>
                            <p class="stat-label">Registered Students</p>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon voted">
                            <i class="fas fa-vote-yea"></i>
                        </div>
                        <div class="stat-info">
                            <h3>Votes Cast</h3>
                            <p class="stat-number"><?php echo $voted_students; ?></p>
                            <p class="stat-label">Students Voted</p>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-card percentage">
                            <div class="stat-icon percentage-icon">
                                <i class="fas fa-chart-pie"></i>
                            </div>
                            <div class="stat-info">
                                <h3>Participation</h3>
                                <p class="stat-number"><?php echo $vote_percentage; ?>%</p>
                                <p class="stat-label">Voting Rate</p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="stat-card">
                        <div class="stat-icon positions">
                            <i class="fas fa-bullhorn"></i>
                        </div>
                        <div class="stat-info">
                            <h3>Positions</h3>
                            <p class="stat-number"><?php echo count($positions); ?></p>
                            <p class="stat-label">Contested Positions</p>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Results by Position -->
            <section class="results-section">
                <div class="section-header">
                    <h2><i class="fas fa-trophy"></i> Results by Position</h2>
                    <p class="section-subtitle">Detailed results for each position</p>
                </div>
                
                <?php if (empty($positions)): ?>
                    <div class="empty-state">
                        <i class="fas fa-clipboard-list"></i>
                        <h3>No Active Positions</h3>
                        <p>There are no active positions in the current election.</p>
                    </div>
                <?php else: ?>
                    <div class="positions-results">
                        <?php foreach ($positions as $position_id => $position): ?>
                            <div class="position-result">
                                <div class="position-header">
                                    <h3><?php echo htmlspecialchars($position['position_name']); ?></h3>
                                    <span class="total-votes">
                                        <i class="fas fa-chart-bar"></i>
                                        <?php echo $vote_counts[$position_id]['total']; ?> Total Votes
                                    </span>
                                </div>
                                <p class="position-description">
                                    <?php echo htmlspecialchars($position['position_description']); ?>
                                </p>
                                
                                <?php if (isset($vote_counts[$position_id]['votes']) && !empty($vote_counts[$position_id]['votes'])): 
                                    $position_votes = $vote_counts[$position_id]['votes'];
                                    $max_votes = max(array_column($position_votes, 'vote_count'));
                                ?>
                                    <div class="candidates-results">
                                        <?php foreach ($position_votes as $index => $candidate): 
                                            $vote_count = $candidate['vote_count'];
                                            $percentage = $vote_counts[$position_id]['total'] > 0 ? 
                                                round(($vote_count / $vote_counts[$position_id]['total']) * 100, 2) : 0;
                                            $is_winner = ($vote_count > 0 && $vote_count == $max_votes && $max_votes > 0);
                                        ?>
                                            <div class="candidate-result <?php echo $is_winner ? 'winner' : ''; ?>">
                                                <div class="candidate-rank">
                                                    <span class="rank-number">#<?php echo $index + 1; ?></span>
                                                    <?php if ($is_winner): ?>
                                                        <span class="winner-badge">
                                                            <i class="fas fa-crown"></i> Leading
                                                        </span>
                                                    <?php endif; ?>
                                                </div>
                                                
                                                <div class="candidate-info">
                                                    <div class="candidate-avatar">
                                                        <i class="fas fa-user-graduate"></i>
                                                    </div>
                                                    <div class="candidate-details">
                                                        <h4><?php echo htmlspecialchars($candidate['user_name']); ?></h4>
                                                        <p class="candidate-meta">
                                                            <?php 
                                                            // Get candidate details from candidates array
                                                            $candidate_details = null;
                                                            if (isset($candidates[$position_id])) {
                                                                foreach ($candidates[$position_id] as $cand) {
                                                                    if ($cand['candidate_id'] == $candidate['candidate_id']) {
                                                                        $candidate_details = $cand;
                                                                        break;
                                                                    }
                                                                }
                                                            }
                                                            
                                                            if ($candidate_details):
                                                            ?>
                                                                <?php echo htmlspecialchars($candidate_details['department']); ?> • 
                                                                <?php echo htmlspecialchars($candidate_details['year_level']); ?>
                                                                <?php if (!empty($candidate_details['campaign_slogan'])): ?>
                                                                    <br><small><i>"<?php echo htmlspecialchars($candidate_details['campaign_slogan']); ?>"</i></small>
                                                                <?php endif; ?>
                                                            <?php endif; ?>
                                                        </p>
                                                    </div>
                                                </div>
                                                
                                                <div class="vote-stats">
                                                    <div class="vote-count">
                                                        <i class="fas fa-vote-yea"></i>
                                                        <span><?php echo $vote_count; ?> votes</span>
                                                    </div>
                                                    <div class="vote-percentage">
                                                        <div class="percentage-bar">
                                                            <div class="percentage-fill" style="width: <?php echo $percentage; ?>%"></div>
                                                        </div>
                                                        <span class="percentage-text"><?php echo $percentage; ?>%</span>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php else: ?>
                                    <div class="no-results">
                                        <i class="fas fa-user-slash"></i>
                                        <p>No candidates registered for this position</p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>

            <!-- Statistics & Charts -->
            <section class="charts-section">
                <div class="section-header">
                    <h2><i class="fas fa-chart-bar"></i> Statistics & Analytics</h2>
                </div>
                
                <div class="charts-grid">
                    <!-- Department Participation -->
                    <div class="chart-card">
                        <h3><i class="fas fa-university"></i> Department Participation</h3>
                        <div class="chart-container">
                            <canvas id="departmentChart"></canvas>
                        </div>
                    </div>
                    
                    <!-- Voting Timeline -->
                    <div class="chart-card">
                        <h3><i class="fas fa-calendar-alt"></i> Recent Votes</h3>
                        <div class="recent-votes">
                            <?php if (!empty($recent_votes)): ?>
                                <div class="votes-list">
                                    <?php foreach ($recent_votes as $vote): ?>
                                        <div class="vote-item">
                                            <div class="vote-time">
                                                <i class="fas fa-clock"></i>
                                                <?php echo date('H:i', strtotime($vote['voted_at'])); ?>
                                            </div>
                                            <div class="vote-details">
                                                <strong><?php echo htmlspecialchars($vote['voter_name']); ?></strong> voted for 
                                                <strong><?php echo htmlspecialchars($vote['candidate_name']); ?></strong>
                                                <span class="vote-position">(<?php echo htmlspecialchars($vote['position_name']); ?>)</span>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <div class="empty-chart">
                                    <i class="fas fa-vote-yea"></i>
                                    <p>No votes recorded yet</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <!-- Summary Stats -->
                    <div class="chart-card">
                        <h3><i class="fas fa-info-circle"></i> Election Summary</h3>
                        <div class="summary-stats">
                            <div class="summary-item">
                                <span class="summary-label">Total Positions:</span>
                                <span class="summary-value"><?php echo count($positions); ?></span>
                            </div>
                            <div class="summary-item">
                                <span class="summary-label">Total Candidates:</span>
                                <span class="summary-value">
                                    <?php 
                                    $total_candidates = 0;
                                    foreach ($candidates as $pos_candidates) {
                                        $total_candidates += count($pos_candidates);
                                    }
                                    echo $total_candidates;
                                    ?>
                                </span>
                            </div>
                            <div class="summary-item">
                                <span class="summary-label">Total Votes Cast:</span>
                                <span class="summary-value">
                                    <?php 
                                    $total_votes = 0;
                                    foreach ($vote_counts as $position) {
                                        $total_votes += $position['total'];
                                    }
                                    echo $total_votes;
                                    ?>
                                </span>
                            </div>
                            <div class="summary-item">
                                <span class="summary-label">Voting Started:</span>
                                <span class="summary-value">
                                    <?php 
                                    $sql = "SELECT MIN(voted_at) as start_time FROM votes";
                                    $temp_conn = new mysqli($host, $username, $password, $dbname);
                                    $result = mysqli_query($temp_conn, $sql);
                                    if ($result && $row = mysqli_fetch_assoc($result) && $row['start_time']) {
                                        echo date('M d, Y', strtotime($row['start_time']));
                                    } else {
                                        echo 'Not started';
                                    }
                                    $temp_conn->close();
                                    ?>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
        </div>
    </main>

    <!-- Footer -->
    <footer class="results-footer">
        <div class="container">
            <div class="footer-content">
                <div class="footer-info">
                    <h3><i class="fas fa-vote-yea"></i> Student Union Voting System</h3>
                    <p>Live election results and analytics dashboard</p>
                </div>
                <div class="footer-actions">
                    <button class="print-btn" onclick="window.print()">
                        <i class="fas fa-print"></i> Print Results
                    </button>
                    <button class="refresh-btn" onclick="window.location.reload()">
                        <i class="fas fa-sync-alt"></i> Refresh Data
                    </button>
                </div>
            </div>
            <p class="copyright">
                &copy; <?php echo date('Y'); ?> Student Union Election Committee. All rights reserved.
                <span class="last-updated">Last updated: <?php echo date('F j, Y H:i:s'); ?></span>
            </p>
        </div>
    </footer>

    <!-- JavaScript -->
    <script>
        // Initialize department participation chart
        document.addEventListener('DOMContentLoaded', function() {
            const departmentData = <?php echo json_encode($department_stats); ?>;
            
            if (departmentData.length > 0) {
                const ctx = document.getElementById('departmentChart').getContext('2d');
                const labels = departmentData.map(dept => dept.department);
                const participationRates = departmentData.map(dept => parseFloat(dept.participation_rate));
                const totalStudents = departmentData.map(dept => dept.total_students);
                const votedStudents = departmentData.map(dept => dept.voted_students);
                
                // Generate colors
                const colors = generateColors(departmentData.length);
                
                new Chart(ctx, {
                    type: 'bar',
                    data: {
                        labels: labels,
                        datasets: [
                            {
                                label: 'Participation Rate %',
                                data: participationRates,
                                backgroundColor: colors,
                                borderColor: colors.map(color => color.replace('0.9', '1')),
                                borderWidth: 1,
                                yAxisID: 'y'
                            }
                        ]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        scales: {
                            x: {
                                title: {
                                    display: true,
                                    text: 'Department'
                                }
                            },
                            y: {
                                type: 'linear',
                                display: true,
                                position: 'left',
                                title: {
                                    display: true,
                                    text: 'Participation Rate (%)'
                                },
                                min: 0,
                                max: 100
                            }
                        },
                        plugins: {
                            tooltip: {
                                callbacks: {
                                    label: function(context) {
                                        const index = context.dataIndex;
                                        return [
                                            `Participation: ${context.parsed.y}%`,
                                            `Total Students: ${totalStudents[index]}`,
                                            `Voted: ${votedStudents[index]}`
                                        ];
                                    }
                                }
                            },
                            legend: {
                                display: false
                            }
                        }
                    }
                });
            }
        });
        
        function generateColors(count) {
            const colors = [];
            const hueStep = 360 / count;
            
            for (let i = 0; i < count; i++) {
                const hue = i * hueStep;
                colors.push(`hsla(${hue}, 70%, 60%, 0.9)`);
            }
            
            return colors;
        }
        
        // Print functionality
        function printResults() {
            window.print();
        }
        
        // Auto-refresh every 60 seconds
        setTimeout(function() {
            window.location.reload();
        }, 60000);
    </script>
</body>
</html>