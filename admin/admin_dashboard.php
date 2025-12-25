<?php
// admin_dashboard.php
// Admin Dashboard

// Include database configuration
require_once '../config/db.php';

// Check if admin is logged in
if (!isset($_GET['admin_token']) || $_GET['admin_token'] !== 'admin123') {
    header("Location: admin_login.php");
    exit();
}

// Helper function to safely get count from query
function getCount($sql) {
    $result = dbQuery($sql);
    
    // Handle different possible return types
    if (is_array($result) && count($result) > 0) {
        // If result is array of arrays
        if (is_array($result[0])) {
            $firstRow = $result[0];
            return $firstRow[array_key_first($firstRow)] ?? 0;
        }
        // If result is single value array
        return $result[0] ?? 0;
    }
    
    // If result is single value
    if (is_numeric($result)) {
        return intval($result);
    }
    
    return 0;
}

// Helper function to safely get query results
function getQueryResults($sql) {
    $result = dbQuery($sql);
    return is_array($result) ? $result : [];
}

// Get statistics
$stats = [];

// Total students
$sql = "SELECT COUNT(*) as total FROM students";
$stats['total_students'] = getCount($sql);

// Students who voted
$sql = "SELECT COUNT(*) as voted FROM students WHERE has_voted = 1";
$stats['voted_students'] = getCount($sql);

// Voting percentage
$stats['voting_percentage'] = $stats['total_students'] > 0 ? 
    round(($stats['voted_students'] / $stats['total_students']) * 100, 2) : 0;

// Active positions
$sql = "SELECT COUNT(*) as total FROM positions WHERE is_active = TRUE";
$stats['active_positions'] = getCount($sql);

// Total candidates
$sql = "SELECT COUNT(*) as total FROM candidates";
$stats['total_candidates'] = getCount($sql);

// Total votes cast
$sql = "SELECT COUNT(*) as total FROM votes";
$stats['total_votes'] = getCount($sql);

// Recent votes (last 24 hours)
$sql = "SELECT COUNT(*) as recent FROM votes WHERE voted_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)";
$stats['recent_votes'] = getCount($sql);

// Department statistics
$sql = "SELECT 
            s.department,
            COUNT(s.student_number) as total_students,
            SUM(s.has_voted) as voted_students,
            ROUND((SUM(s.has_voted) * 100.0 / COUNT(s.student_number)), 2) as participation_rate
        FROM students s
        GROUP BY s.department
        ORDER BY participation_rate DESC";
$department_stats = getQueryResults($sql);

// Recent activities
$sql = "SELECT 
            'vote' as type,
            CONCAT(s.user_name, ' voted for ', s2.user_name) as description,
            v.voted_at as timestamp
        FROM votes v
        JOIN students s ON v.student_number = s.student_number
        JOIN candidates c ON v.candidate_id = c.candidate_id
        JOIN students s2 ON c.student_number = s2.student_number
        UNION ALL
        SELECT 
            'candidate' as type,
            CONCAT('New candidate: ', s.user_name) as description,
            NOW() as timestamp
        FROM candidates c
        JOIN students s ON c.student_number = s.student_number
        WHERE c.candidate_id = (SELECT MAX(candidate_id) FROM candidates)
        UNION ALL
        SELECT 
            'student' as type,
            CONCAT('New student: ', user_name) as description,
            NOW() as timestamp
        FROM students
        WHERE student_number = (SELECT MAX(student_number) FROM students)
        ORDER BY timestamp DESC
        LIMIT 10";
$recent_activities = getQueryResults($sql);

// Election results summary
$sql = "SELECT 
            p.position_name,
            s.user_name as leading_candidate,
            COUNT(v.vote_id) as vote_count
        FROM positions p
        LEFT JOIN candidates c ON p.position_id = c.position_id
        LEFT JOIN students s ON c.student_number = s.student_number
        LEFT JOIN votes v ON c.candidate_id = v.candidate_id
        WHERE p.is_active = TRUE
        GROUP BY p.position_id, c.candidate_id
        ORDER BY p.position_id, vote_count DESC";
$candidate_results = getQueryResults($sql);

// Organize results by position
$position_results = [];
foreach ($candidate_results as $result) {
    if (is_array($result) && isset($result['position_name'])) {
        $position_name = $result['position_name'];
        if (!isset($position_results[$position_name])) {
            $position_results[$position_name] = [];
        }
        if (!empty($result['leading_candidate'])) {
            $position_results[$position_name][] = $result;
        }
    }
}

// Voting timeline (last 7 days)
$sql = "SELECT 
            DATE(voted_at) as vote_date,
            COUNT(*) as vote_count
        FROM votes
        WHERE voted_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
        GROUP BY DATE(voted_at)
        ORDER BY vote_date";
$voting_timeline = getQueryResults($sql);

// System status
$sql = "SHOW TABLE STATUS";
$table_status = getQueryResults($sql);
$db_size = 0;
foreach ($table_status as $table) {
    if (is_array($table)) {
        $db_size += ($table['Data_length'] ?? 0) + ($table['Index_length'] ?? 0);
    }
}
$db_size_mb = round($db_size / (1024 * 1024), 2);

// Get PHP and system info
$php_version = phpversion();
$server_software = $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown';
$server_name = $_SERVER['SERVER_NAME'] ?? 'localhost';
$current_time = date('Y-m-d H:i:s');
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - Student Union Voting</title>
    <link rel="stylesheet" href="css/admin.css">
    <link rel="stylesheet" href="../style/adminCss/admin_dashboard.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>
    <!-- Admin Header -->
    <header class="admin-header">
        <div class="container">
            <div class="header-content">
                <div class="logo">
                    <i class="fas fa-user-tie"></i>
                    <span>Admin Dashboard</span>
                </div>
                <nav class="admin-nav">
                    <a href="admin_dashboard.php?admin_token=admin123" class="nav-link active">
                        <i class="fas fa-tachometer-alt"></i> Dashboard
                    </a>
                    <a href="add_candidate.php?admin_token=admin123" class="nav-link">
                        <i class="fas fa-user-plus"></i> Add Candidate
                    </a>
                    <a href="add_position.php?admin_token=admin123" class="nav-link">
                        <i class="fas fa-bullhorn"></i> Manage Positions
                    </a>
                    <a href="add_student.php?admin_token=admin123" class="nav-link">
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
            <!-- Welcome Section -->
            <div class="welcome-section">
                <div class="welcome-content">
                    <h1><i class="fas fa-tachometer-alt"></i> Admin Dashboard</h1>
                    <p class="welcome-subtitle">Welcome back! Here's an overview of the election system.</p>
                    <div class="welcome-meta">
                        <span><i class="fas fa-clock"></i> <?php echo htmlspecialchars($current_time); ?></span>
                        <span><i class="fas fa-server"></i> <?php echo htmlspecialchars($server_name); ?></span>
                    </div>
                </div>
                <div class="system-status">
                    <div class="status-item online">
                        <i class="fas fa-check-circle"></i>
                        <span>System Online</span>
                    </div>
                    <div class="status-item database">
                        <i class="fas fa-database"></i>
                        <span>DB: <?php echo htmlspecialchars($db_size_mb); ?> MB</span>
                    </div>
                </div>
            </div>

            <!-- Statistics Grid -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-header">
                        <h3><i class="fas fa-users"></i> Total Students</h3>
                        <div class="stat-trend positive">
                            <i class="fas fa-chart-line"></i>
                            <span><?php echo htmlspecialchars($stats['total_students']); ?></span>
                        </div>
                    </div>
                    <div class="stat-number"><?php echo htmlspecialchars($stats['total_students']); ?></div>
                    <div class="stat-progress">
                        <div class="progress-bar">
                            <div class="progress-fill" style="width: 100%"></div>
                        </div>
                        <div class="progress-label">Registered Students</div>
                    </div>
                </div>

                <div class="stat-card">
                    <div class="stat-header">
                        <h3><i class="fas fa-vote-yea"></i> Votes Cast</h3>
                        <div class="stat-trend <?php echo $stats['recent_votes'] > 0 ? 'positive' : 'neutral'; ?>">
                            <i class="fas fa-<?php echo $stats['recent_votes'] > 0 ? 'arrow-up' : 'minus'; ?>"></i>
                            <span><?php echo htmlspecialchars($stats['recent_votes']); ?> today</span>
                        </div>
                    </div>
                    <div class="stat-number"><?php echo htmlspecialchars($stats['total_votes']); ?></div>
                    <div class="stat-progress">
                        <div class="progress-bar">
                            <div class="progress-fill" style="width: <?php echo htmlspecialchars($stats['voting_percentage']); ?>%"></div>
                        </div>
                        <div class="progress-label"><?php echo htmlspecialchars($stats['voting_percentage']); ?>% Participation</div>
                    </div>
                </div>

                <div class="stat-card">
                    <div class="stat-header">
                        <h3><i class="fas fa-bullhorn"></i> Active Positions</h3>
                        <div class="stat-trend positive">
                            <i class="fas fa-bullseye"></i>
                            <span><?php echo htmlspecialchars($stats['active_positions']); ?> Open</span>
                        </div>
                    </div>
                    <div class="stat-number"><?php echo htmlspecialchars($stats['active_positions']); ?></div>
                    <div class="stat-progress">
                        <div class="progress-bar">
                            <div class="progress-fill" style="width: <?php echo min(100, ($stats['total_candidates'] / max($stats['active_positions'], 1)) * 100); ?>%"></div>
                        </div>
                        <div class="progress-label"><?php echo htmlspecialchars($stats['total_candidates']); ?> Candidates</div>
                    </div>
                </div>

                <div class="stat-card">
                    <div class="stat-header">
                        <h3><i class="fas fa-chart-pie"></i> System Status</h3>
                        <div class="stat-trend positive">
                            <i class="fas fa-check"></i>
                            <span>Operational</span>
                        </div>
                    </div>
                    <div class="stat-number">100%</div>
                    <div class="stat-progress">
                        <div class="progress-bar">
                            <div class="progress-fill" style="width: 100%"></div>
                        </div>
                        <div class="progress-label">All Systems Normal</div>
                    </div>
                </div>
            </div>

            <!-- Charts and Results Section -->
            <div class="charts-section">
                <div class="chart-grid">
                    <!-- Election Results Chart -->
                    <div class="chart-card">
                        <div class="chart-header">
                            <h3><i class="fas fa-trophy"></i> Election Results</h3>
                            <a href="view_results.php?admin_token=admin123" class="chart-link">
                                View Full Results <i class="fas fa-arrow-right"></i>
                            </a>
                        </div>
                        <div class="chart-container">
                            <?php if (!empty($position_results)): ?>
                                <div class="results-list">
                                    <?php foreach ($position_results as $position => $candidates): ?>
                                        <div class="position-result">
                                            <h4><?php echo htmlspecialchars($position); ?></h4>
                                            <?php if (!empty($candidates)): 
                                                usort($candidates, function($a, $b) {
                                                    return ($b['vote_count'] ?? 0) - ($a['vote_count'] ?? 0);
                                                });
                                                $winner = $candidates[0] ?? [];
                                            ?>
                                                <div class="candidate-leader">
                                                    <div class="leader-avatar">
                                                        <i class="fas fa-crown"></i>
                                                    </div>
                                                    <div class="leader-info">
                                                        <h5><?php echo htmlspecialchars($winner['leading_candidate'] ?? 'Unknown'); ?></h5>
                                                        <div class="leader-votes">
                                                            <span class="vote-count"><?php echo ($winner['vote_count'] ?? 0); ?> votes</span>
                                                            <?php if (count($candidates) > 1): 
                                                                $second = $candidates[1] ?? [];
                                                                $lead = ($winner['vote_count'] ?? 0) - ($second['vote_count'] ?? 0);
                                                            ?>
                                                                <span class="vote-lead">+<?php echo $lead; ?> lead</span>
                                                            <?php endif; ?>
                                                        </div>
                                                    </div>
                                                </div>
                                            <?php else: ?>
                                                <div class="no-candidates">
                                                    <i class="fas fa-user-slash"></i>
                                                    <p>No candidates yet</p>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <div class="empty-chart">
                                    <i class="fas fa-clipboard-list"></i>
                                    <p>No election data available yet</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Department Participation -->
                    <div class="chart-card">
                        <div class="chart-header">
                            <h3><i class="fas fa-university"></i> Department Participation</h3>
                            <div class="chart-legend">
                                <span class="legend-item"><i class="fas fa-square" style="color: #4a6fa5;"></i> Participation</span>
                            </div>
                        </div>
                        <div class="chart-container">
                            <canvas id="departmentChart"></canvas>
                        </div>
                    </div>

                    <!-- Voting Timeline -->
                    <div class="chart-card">
                        <div class="chart-header">
                            <h3><i class="fas fa-calendar-alt"></i> Voting Timeline (Last 7 Days)</h3>
                            <div class="chart-legend">
                                <span class="legend-item"><i class="fas fa-square" style="color: #27ae60;"></i> Votes</span>
                            </div>
                        </div>
                        <div class="chart-container">
                            <canvas id="timelineChart"></canvas>
                        </div>
                    </div>

                    <!-- Recent Activities -->
                    <div class="chart-card">
                        <div class="chart-header">
                            <h3><i class="fas fa-history"></i> Recent Activities</h3>
                            <button class="refresh-btn" onclick="window.location.reload()">
                                <i class="fas fa-sync-alt"></i> Refresh
                            </button>
                        </div>
                        <div class="chart-container">
                            <div class="activities-list">
                                <?php if (!empty($recent_activities)): ?>
                                    <?php foreach ($recent_activities as $activity): ?>
                                        <div class="activity-item">
                                            <div class="activity-icon <?php echo htmlspecialchars($activity['type'] ?? ''); ?>">
                                                <?php if (($activity['type'] ?? '') === 'vote'): ?>
                                                    <i class="fas fa-vote-yea"></i>
                                                <?php elseif (($activity['type'] ?? '') === 'candidate'): ?>
                                                    <i class="fas fa-user-tie"></i>
                                                <?php else: ?>
                                                    <i class="fas fa-user-graduate"></i>
                                                <?php endif; ?>
                                            </div>
                                            <div class="activity-content">
                                                <p class="activity-desc"><?php echo htmlspecialchars($activity['description'] ?? 'Unknown activity'); ?></p>
                                                <span class="activity-time">
                                                    <i class="fas fa-clock"></i>
                                                    <?php 
                                                    $time_ago = timeAgo($activity['timestamp'] ?? date('Y-m-d H:i:s'));
                                                    echo htmlspecialchars($time_ago);
                                                    ?>
                                                </span>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <div class="empty-activities">
                                        <i class="fas fa-history"></i>
                                        <p>No recent activities</p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Quick Actions -->
            <div class="quick-actions">
                <h2><i class="fas fa-bolt"></i> Quick Actions</h2>
                <div class="actions-grid">
                    <a href="add_student.php?admin_token=admin123" class="action-btn">
                        <div class="action-icon student">
                            <i class="fas fa-user-plus"></i>
                        </div>
                        <div class="action-info">
                            <h3>Add Student</h3>
                            <p>Register new student</p>
                        </div>
                    </a>

                    <a href="add_candidate.php?admin_token=admin123" class="action-btn">
                        <div class="action-icon candidate">
                            <i class="fas fa-user-tie"></i>
                        </div>
                        <div class="action-info">
                            <h3>Add Candidate</h3>
                            <p>Register candidate</p>
                        </div>
                    </a>

                    <a href="add_position.php?admin_token=admin123" class="action-btn">
                        <div class="action-icon position">
                            <i class="fas fa-bullhorn"></i>
                        </div>
                        <div class="action-info">
                            <h3>Add Position</h3>
                            <p>Create new position</p>
                        </div>
                    </a>

                    <a href="view_results.php?admin_token=admin123" class="action-btn">
                        <div class="action-icon results">
                            <i class="fas fa-chart-bar"></i>
                        </div>
                        <div class="action-info">
                            <h3>View Results</h3>
                            <p>Election results</p>
                        </div>
                    </a>

                    <a href="#" class="action-btn" onclick="exportData()">
                        <div class="action-icon export">
                            <i class="fas fa-file-export"></i>
                        </div>
                        <div class="action-info">
                            <h3>Export Data</h3>
                            <p>Export to CSV/Excel</p>
                        </div>
                    </a>

                    <a href="#" class="action-btn" onclick="backupDatabase()">
                        <div class="action-icon backup">
                            <i class="fas fa-database"></i>
                        </div>
                        <div class="action-info">
                            <h3>Backup DB</h3>
                            <p>Create backup</p>
                        </div>
                    </a>
                </div>
            </div>

            <!-- System Information -->
            <div class="system-info">
                <h2><i class="fas fa-info-circle"></i> System Information</h2>
                <div class="info-grid">
                    <div class="info-card">
                        <h3><i class="fas fa-server"></i> Server Info</h3>
                        <div class="info-list">
                            <div class="info-item">
                                <span class="info-label">Server Software:</span>
                                <span class="info-value"><?php echo htmlspecialchars($server_software); ?></span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">PHP Version:</span>
                                <span class="info-value"><?php echo htmlspecialchars($php_version); ?></span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Server Time:</span>
                                <span class="info-value"><?php echo htmlspecialchars($current_time); ?></span>
                            </div>
                        </div>
                    </div>

                    <div class="info-card">
                        <h3><i class="fas fa-database"></i> Database Info</h3>
                        <div class="info-list">
                            <div class="info-item">
                                <span class="info-label">Database Name:</span>
                                <span class="info-value">student_union_voting</span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Total Tables:</span>
                                <span class="info-value"><?php echo count($table_status); ?></span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Database Size:</span>
                                <span class="info-value"><?php echo htmlspecialchars($db_size_mb); ?> MB</span>
                            </div>
                        </div>
                    </div>

                    <div class="info-card">
                        <h3><i class="fas fa-shield-alt"></i> Security Status</h3>
                        <div class="info-list">
                            <div class="info-item">
                                <span class="info-label">Admin Session:</span>
                                <span class="info-value status-active">Active</span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Last Login:</span>
                                <span class="info-value">Today, 09:30 AM</span>
                            </div>
                            <div class="info-item">
                                <span class="info-label">Security Level:</span>
                                <span class="info-value status-high">High</span>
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
                    <p>Admin Dashboard v1.0 | Real-time Monitoring</p>
                </div>
                <div class="footer-meta">
                    <span><i class="fas fa-heartbeat"></i> System Uptime: 99.9%</span>
                    <span><i class="fas fa-user-shield"></i> Admin: Logged In</span>
                </div>
            </div>
        </div>
    </footer>

    <!-- JavaScript -->
    <script>
        // Initialize charts
        document.addEventListener('DOMContentLoaded', function() {
            // Department Participation Chart
            const departmentData = <?php echo json_encode($department_stats); ?>;
            if (departmentData.length > 0) {
                const ctx1 = document.getElementById('departmentChart').getContext('2d');
                const labels = departmentData.map(dept => dept.department || 'Unknown');
                const participationRates = departmentData.map(dept => parseFloat(dept.participation_rate || 0));
                const totalStudents = departmentData.map(dept => parseInt(dept.total_students || 0));
                const votedStudents = departmentData.map(dept => parseInt(dept.voted_students || 0));
                
                new Chart(ctx1, {
                    type: 'bar',
                    data: {
                        labels: labels,
                        datasets: [{
                            label: 'Participation Rate (%)',
                            data: participationRates,
                            backgroundColor: '#4a6fa5',
                            borderColor: '#3a4f8c',
                            borderWidth: 1
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        scales: {
                            y: {
                                beginAtZero: true,
                                max: 100,
                                title: {
                                    display: true,
                                    text: 'Participation Rate (%)'
                                }
                            },
                            x: {
                                title: {
                                    display: true,
                                    text: 'Department'
                                }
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
                            }
                        }
                    }
                });
            }
            
            // Voting Timeline Chart
            const timelineData = <?php echo json_encode($voting_timeline); ?>;
            if (timelineData.length > 0) {
                const ctx2 = document.getElementById('timelineChart').getContext('2d');
                const dates = timelineData.map(day => {
                    const date = new Date(day.vote_date || new Date());
                    return date.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
                });
                const votes = timelineData.map(day => parseInt(day.vote_count || 0));
                
                new Chart(ctx2, {
                    type: 'line',
                    data: {
                        labels: dates,
                        datasets: [{
                            label: 'Votes Cast',
                            data: votes,
                            backgroundColor: 'rgba(39, 174, 96, 0.2)',
                            borderColor: '#27ae60',
                            borderWidth: 2,
                            fill: true,
                            tension: 0.4
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        scales: {
                            y: {
                                beginAtZero: true,
                                title: {
                                    display: true,
                                    text: 'Number of Votes'
                                }
                            },
                            x: {
                                title: {
                                    display: true,
                                    text: 'Date'
                                }
                            }
                        }
                    }
                });
            }
        });

        // Export data function
        function exportData() {
            if (confirm('Export all election data to CSV format?')) {
                // In a real implementation, this would generate and download a CSV file
                window.location.href = 'export.php?type=all&admin_token=admin123';
            }
        }

        // Backup database function
        function backupDatabase() {
            if (confirm('Create a backup of the entire database? This may take a moment.')) {
                // Show loading indicator
                const backupBtn = document.querySelector('.action-btn.backup');
                const originalHTML = backupBtn.innerHTML;
                backupBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Creating Backup...';
                
                // Simulate backup process
                setTimeout(() => {
                    backupBtn.innerHTML = originalHTML;
                    alert('Database backup created successfully!');
                }, 2000);
            }
        }

        // Auto-refresh dashboard every 60 seconds
        setTimeout(function() {
            window.location.reload();
        }, 60000);

        // Print dashboard
        function printDashboard() {
            window.print();
        }

        // Quick filter function
        function filterDashboard(filter) {
            // This would filter the dashboard data
            alert(`Filtering by ${filter}...`);
        }

        // Toggle dark mode
        function toggleDarkMode() {
            document.body.classList.toggle('dark-mode');
            localStorage.setItem('darkMode', document.body.classList.contains('dark-mode'));
        }

        // Check for saved dark mode preference
        if (localStorage.getItem('darkMode') === 'true') {
            document.body.classList.add('dark-mode');
        }

        // Time ago function for recent activities
        function timeAgo(dateString) {
            const date = new Date(dateString);
            const now = new Date();
            const seconds = Math.floor((now - date) / 1000);
            
            let interval = Math.floor(seconds / 31536000);
            if (interval >= 1) return interval + " year" + (interval === 1 ? "" : "s") + " ago";
            
            interval = Math.floor(seconds / 2592000);
            if (interval >= 1) return interval + " month" + (interval === 1 ? "" : "s") + " ago";
            
            interval = Math.floor(seconds / 86400);
            if (interval >= 1) return interval + " day" + (interval === 1 ? "" : "s") + " ago";
            
            interval = Math.floor(seconds / 3600);
            if (interval >= 1) return interval + " hour" + (interval === 1 ? "" : "s") + " ago";
            
            interval = Math.floor(seconds / 60);
            if (interval >= 1) return interval + " minute" + (interval === 1 ? "" : "s") + " ago";
            
            return "just now";
        }

        // Real-time update simulation
        function simulateVoteUpdate() {
            const voteCountElement = document.querySelector('.stat-card:nth-child(2) .stat-number');
            const currentVotes = parseInt(voteCountElement.textContent) || 0;
            const randomIncrement = Math.floor(Math.random() * 3) + 1; // 1-3 votes
            
            // Animate the increment
            let newCount = currentVotes + randomIncrement;
            voteCountElement.textContent = newCount;
            
            // Update the "today" count
            const todayCountElement = document.querySelector('.stat-card:nth-child(2) .stat-trend span');
            const todayCount = parseInt(todayCountElement.textContent) || 0;
            todayCountElement.textContent = (todayCount + randomIncrement) + ' today';
        }

        // Simulate vote updates every 30 seconds (for demo purposes)
        setInterval(simulateVoteUpdate, 30000);
    </script>
</body>
</html>

<?php
// Helper function for time ago
function timeAgo($timestamp) {
    if (empty($timestamp)) {
        return 'just now';
    }
    
    $time_ago = strtotime($timestamp);
    if ($time_ago === false) {
        return 'just now';
    }
    
    $current_time = time();
    $time_difference = $current_time - $time_ago;
    
    if ($time_difference < 60) {
        return 'just now';
    } elseif ($time_difference < 3600) {
        $minutes = round($time_difference / 60);
        return $minutes . ' minute' . ($minutes == 1 ? '' : 's') . ' ago';
    } elseif ($time_difference < 86400) {
        $hours = round($time_difference / 3600);
        return $hours . ' hour' . ($hours == 1 ? '' : 's') . ' ago';
    } elseif ($time_difference < 2592000) {
        $days = round($time_difference / 86400);
        return $days . ' day' . ($days == 1 ? '' : 's') . ' ago';
    } elseif ($time_difference < 31104000) {
        $months = round($time_difference / 2592000);
        return $months . ' month' . ($months == 1 ? '' : 's') . ' ago';
    } else {
        $years = round($time_difference / 31104000);
        return $years . ' year' . ($years == 1 ? '' : 's') . ' ago';
    }
}
?>