<?php
// view_results.php
// Admin page for viewing detailed election results

// Include database configuration
require_once '../config/db.php';

// Check if admin is logged in
if (!isset($_GET['admin_token']) || $_GET['admin_token'] !== 'admin123') {
    header("Location: admin_login.php");
    exit();
}

// Get filter parameters
$position_filter = isset($_GET['position']) ? intval($_GET['position']) : 0;
$department_filter = isset($_GET['department']) ? $_GET['department'] : '';
$export = isset($_GET['export']);

// Get all positions for filter dropdown
$sql = "SELECT position_id, position_name FROM positions WHERE is_active = TRUE ORDER BY position_name";
$positions = dbQuery($sql);

// Get all departments for filter dropdown
$sql = "SELECT DISTINCT department FROM students ORDER BY department";
$departments = dbQuery($sql);

// Get overall statistics
$sql = "SELECT 
            COUNT(DISTINCT s.student_number) as total_students,
            SUM(s.has_voted) as voted_students,
            COUNT(DISTINCT p.position_id) as total_positions,
            COUNT(DISTINCT c.candidate_id) as total_candidates,
            COUNT(DISTINCT v.vote_id) as total_votes
        FROM students s
        CROSS JOIN positions p
        LEFT JOIN candidates c ON p.position_id = c.position_id
        LEFT JOIN votes v ON c.candidate_id = v.candidate_id
        WHERE p.is_active = TRUE";
$overall_stats = dbQuery($sql);
$stats = !empty($overall_stats) ? $overall_stats[0] : [];

// Calculate voting percentage
$stats['voting_percentage'] = $stats['total_students'] > 0 ? 
    round(($stats['voted_students'] / $stats['total_students']) * 100, 2) : 0;

// Get detailed election results
$sql_params = [];
$sql_types = "";
$sql = "SELECT 
            p.position_id,
            p.position_name,
            p.position_description,
            c.candidate_id,
            s.student_number,
            s.user_name as candidate_name,
            s.department,
            s.year_level,
            c.campaign_slogan,
            COUNT(v.vote_id) as vote_count,
            GROUP_CONCAT(DISTINCT CONCAT(v2.student_number, '|', s2.user_name) ORDER BY v2.voted_at DESC SEPARATOR ';') as recent_voters
        FROM positions p
        LEFT JOIN candidates c ON p.position_id = c.position_id
        LEFT JOIN students s ON c.student_number = s.student_number
        LEFT JOIN votes v ON c.candidate_id = v.candidate_id
        LEFT JOIN votes v2 ON c.candidate_id = v2.candidate_id
        LEFT JOIN students s2 ON v2.student_number = s2.student_number
        WHERE p.is_active = TRUE";

// Apply filters
if ($position_filter > 0) {
    $sql .= " AND p.position_id = ?";
    $sql_params[] = $position_filter;
    $sql_types .= "i";
}

if ($department_filter) {
    $sql .= " AND s.department = ?";
    $sql_params[] = $department_filter;
    $sql_types .= "s";
}

$sql .= " GROUP BY p.position_id, c.candidate_id
          ORDER BY p.position_id, vote_count DESC, candidate_name";

$results_data = dbQuery($sql, $sql_params, $sql_types);

// Organize results by position
$position_results = [];
foreach ($results_data as $row) {
    $position_id = $row['position_id'];
    if (!isset($position_results[$position_id])) {
        $position_results[$position_id] = [
            'position_name' => $row['position_name'],
            'position_description' => $row['position_description'],
            'total_votes' => 0,
            'candidates' => []
        ];
    }
    
    if ($row['candidate_id']) {
        $position_results[$position_id]['candidates'][] = $row;
        $position_results[$position_id]['total_votes'] += $row['vote_count'];
    }
}

// Calculate percentages for each candidate
foreach ($position_results as &$position) {
    foreach ($position['candidates'] as &$candidate) {
        $candidate['vote_percentage'] = $position['total_votes'] > 0 ? 
            round(($candidate['vote_count'] / $position['total_votes']) * 100, 2) : 0;
    }
}

// Get voting timeline (last 7 days)
$sql = "SELECT 
            DATE(voted_at) as vote_date,
            COUNT(*) as vote_count,
            COUNT(DISTINCT student_number) as unique_voters
        FROM votes
        WHERE voted_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
        GROUP BY DATE(voted_at)
        ORDER BY vote_date";
$voting_timeline = dbQuery($sql);

// Get department-wise voting statistics
$sql = "SELECT 
            s.department,
            COUNT(DISTINCT s.student_number) as total_students,
            SUM(s.has_voted) as voted_students,
            ROUND((SUM(s.has_voted) * 100.0 / COUNT(DISTINCT s.student_number)), 2) as participation_rate,
            COUNT(DISTINCT v.vote_id) as total_votes
        FROM students s
        LEFT JOIN votes v ON s.student_number = v.student_number
        GROUP BY s.department
        ORDER BY participation_rate DESC";
$department_stats = dbQuery($sql);

// Get recent votes (last 10)
$sql = "SELECT 
            v.voted_at,
            s.user_name as voter_name,
            s.department as voter_department,
            s2.user_name as candidate_name,
            p.position_name
        FROM votes v
        JOIN students s ON v.student_number = s.student_number
        JOIN candidates c ON v.candidate_id = c.candidate_id
        JOIN students s2 ON c.student_number = s2.student_number
        JOIN positions p ON v.position_id = p.position_id
        ORDER BY v.voted_at DESC
        LIMIT 10";
$recent_votes = dbQuery($sql);

// Get winners for each position
$winners = [];
foreach ($position_results as $position_id => $position) {
    if (!empty($position['candidates'])) {
        usort($position['candidates'], function($a, $b) {
            return $b['vote_count'] - $a['vote_count'];
        });
        
        $winners[$position_id] = $position['candidates'][0];
    }
}

// Export functionality
if ($export) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=election_results_' . date('Y-m-d_H-i') . '.csv');
    
    $output = fopen('php://output', 'w');
    
    // CSV headers
    fputcsv($output, ['Election Results Report', date('Y-m-d H:i:s')]);
    fputcsv($output, []); // Empty row
    
    // Overall statistics
    fputcsv($output, ['Overall Statistics']);
    fputcsv($output, ['Total Students', $stats['total_students']]);
    fputcsv($output, ['Voted Students', $stats['voted_students']]);
    fputcsv($output, ['Voting Percentage', $stats['voting_percentage'] . '%']);
    fputcsv($output, ['Total Positions', $stats['total_positions']]);
    fputcsv($output, ['Total Candidates', $stats['total_candidates']]);
    fputcsv($output, ['Total Votes', $stats['total_votes']]);
    fputcsv($output, []); // Empty row
    
    // Position-wise results
    fputcsv($output, ['Position-wise Results']);
    foreach ($position_results as $position_id => $position) {
        fputcsv($output, ['Position:', $position['position_name']]);
        fputcsv($output, ['Description:', $position['position_description']]);
        fputcsv($output, ['Total Votes:', $position['total_votes']]);
        fputcsv($output, []); // Empty row
        fputcsv($output, ['Rank', 'Candidate Name', 'Student Number', 'Department', 'Year', 'Votes', 'Percentage']);
        
        $rank = 1;
        foreach ($position['candidates'] as $candidate) {
            fputcsv($output, [
                $rank,
                $candidate['candidate_name'],
                $candidate['student_number'],
                $candidate['department'],
                $candidate['year_level'],
                $candidate['vote_count'],
                $candidate['vote_percentage'] . '%'
            ]);
            $rank++;
        }
        fputcsv($output, []); // Empty row
    }
    
    fclose($output);
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Election Results - Admin Panel</title>
    <link rel="stylesheet" href="css/admin.css">
    <link rel="stylesheet" href="../style/adminCss/view_results.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>
    <!-- Admin Header -->
    <header class="admin-header">
        <div class="container">
            <div class="header-content">
                <div class="logo">
                    <i class="fas fa-chart-bar"></i>
                    <span>Election Results</span>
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
                    <a href="add_student.php?admin_token=admin123" class="nav-link">
                        <i class="fas fa-user-graduate"></i> Manage Students
                    </a>
                    <a href="view_results.php?admin_token=admin123" class="nav-link active">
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
                <h1><i class="fas fa-trophy"></i> Election Results Dashboard</h1>
                <p class="page-subtitle">Detailed analysis and statistics of the student union election</p>
            </div>

            <!-- Filters -->
            <div class="filters-card">
                <h3><i class="fas fa-filter"></i> Filter Results</h3>
                <form method="GET" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>" class="filter-form">
                    <input type="hidden" name="admin_token" value="admin123">
                    
                    <div class="filter-row">
                        <div class="filter-group">
                            <label for="position"><i class="fas fa-bullhorn"></i> Position</label>
                            <select name="position" id="position" class="form-select">
                                <option value="0">All Positions</option>
                                <?php foreach ($positions as $position): ?>
                                    <option value="<?php echo $position['position_id']; ?>"
                                        <?php echo $position_filter == $position['position_id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($position['position_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="filter-group">
                            <label for="department"><i class="fas fa-building"></i> Department</label>
                            <select name="department" id="department" class="form-select">
                                <option value="">All Departments</option>
                                <?php foreach ($departments as $dept): ?>
                                    <option value="<?php echo htmlspecialchars($dept['department']); ?>"
                                        <?php echo $department_filter == $dept['department'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($dept['department']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="filter-actions">
                            <button type="submit" class="btn-primary">
                                <i class="fas fa-search"></i> Apply Filters
                            </button>
                            <a href="view_results.php?admin_token=admin123" class="btn-secondary">
                                <i class="fas fa-redo"></i> Clear Filters
                            </a>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Statistics Overview -->
            <div class="stats-overview">
                <h2><i class="fas fa-chart-pie"></i> Election Overview</h2>
                <div class="stats-grid">
                    <div class="stat-card total">
                        <div class="stat-icon">
                            <i class="fas fa-users"></i>
                        </div>
                        <div class="stat-info">
                            <h3>Total Students</h3>
                            <p class="stat-number"><?php echo $stats['total_students']; ?></p>
                            <p class="stat-detail">Registered Voters</p>
                        </div>
                    </div>
                    
                    <div class="stat-card voted">
                        <div class="stat-icon">
                            <i class="fas fa-vote-yea"></i>
                        </div>
                        <div class="stat-info">
                            <h3>Votes Cast</h3>
                            <p class="stat-number"><?php echo $stats['voted_students']; ?></p>
                            <p class="stat-detail"><?php echo $stats['voting_percentage']; ?>% Participation</p>
                        </div>
                    </div>
                    
                    <div class="stat-card positions">
                        <div class="stat-icon">
                            <i class="fas fa-bullhorn"></i>
                        </div>
                        <div class="stat-info">
                            <h3>Positions</h3>
                            <p class="stat-number"><?php echo $stats['total_positions']; ?></p>
                            <p class="stat-detail">Contested Positions</p>
                        </div>
                    </div>
                    
                    <div class="stat-card candidates">
                        <div class="stat-icon">
                            <i class="fas fa-user-tie"></i>
                        </div>
                        <div class="stat-info">
                            <h3>Candidates</h3>
                            <p class="stat-number"><?php echo $stats['total_candidates']; ?></p>
                            <p class="stat-detail">Total Candidates</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Results Actions -->
            <div class="actions-bar">
                <div class="actions-left">
                    <button class="action-btn" onclick="window.print()">
                        <i class="fas fa-print"></i> Print Report
                    </button>
                    <a href="view_results.php?admin_token=admin123&export=1<?php 
                        echo $position_filter ? '&position=' . $position_filter : '';
                        echo $department_filter ? '&department=' . urlencode($department_filter) : '';
                    ?>" class="action-btn">
                        <i class="fas fa-file-export"></i> Export CSV
                    </a>
                    <button class="action-btn" onclick="refreshResults()">
                        <i class="fas fa-sync-alt"></i> Refresh Data
                    </button>
                </div>
                <div class="actions-right">
                    <span class="last-updated">
                        <i class="fas fa-clock"></i> Last updated: <?php echo date('F j, Y H:i:s'); ?>
                    </span>
                </div>
            </div>

            <!-- Main Results -->
            <div class="main-results">
                <?php if (empty($position_results)): ?>
                    <div class="empty-results">
                        <i class="fas fa-clipboard-list"></i>
                        <h3>No Results Available</h3>
                        <p>There are no election results to display yet.</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($position_results as $position_id => $position): 
                        $position_total_votes = $position['total_votes'];
                        $candidates = $position['candidates'];
                        usort($candidates, function($a, $b) {
                            return $b['vote_count'] - $a['vote_count'];
                        });
                        $winner = !empty($candidates) ? $candidates[0] : null;
                    ?>
                        <div class="position-results-card">
                            <div class="position-header">
                                <div class="position-title">
                                    <h3><i class="fas fa-bullhorn"></i> <?php echo htmlspecialchars($position['position_name']); ?></h3>
                                    <p class="position-description"><?php echo htmlspecialchars($position['position_description']); ?></p>
                                </div>
                                <div class="position-stats">
                                    <span class="total-votes">
                                        <i class="fas fa-chart-bar"></i>
                                        Total Votes: <strong><?php echo $position_total_votes; ?></strong>
                                    </span>
                                    <?php if ($winner): ?>
                                        <span class="winning-votes">
                                            <i class="fas fa-trophy"></i>
                                            Winning Votes: <strong><?php echo $winner['vote_count']; ?></strong>
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            
                            <div class="results-content">
                                <!-- Candidates Results -->
                                <div class="candidates-results">
                                    <h4><i class="fas fa-user-tie"></i> Candidates Performance</h4>
                                    
                                    <?php if (empty($candidates)): ?>
                                        <div class="no-candidates">
                                            <i class="fas fa-user-slash"></i>
                                            <p>No candidates for this position</p>
                                        </div>
                                    <?php else: ?>
                                        <div class="results-table">
                                            <table class="results-table">
                                                <thead>
                                                    <tr>
                                                        <th width="60">Rank</th>
                                                        <th>Candidate</th>
                                                        <th width="120">Department</th>
                                                        <th width="100">Year</th>
                                                        <th width="120">Votes</th>
                                                        <th width="150">Percentage</th>
                                                        <th width="150">Status</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php foreach ($candidates as $index => $candidate): 
                                                        $is_winner = ($index === 0 && $candidate['vote_count'] > 0);
                                                    ?>
                                                        <tr class="<?php echo $is_winner ? 'winner' : ''; ?>">
                                                            <td>
                                                                <div class="rank-badge rank-<?php echo $index + 1; ?>">
                                                                    #<?php echo $index + 1; ?>
                                                                </div>
                                                            </td>
                                                            <td>
                                                                <div class="candidate-info">
                                                                    <div class="candidate-avatar">
                                                                        <i class="fas fa-user-graduate"></i>
                                                                    </div>
                                                                    <div class="candidate-details">
                                                                        <h5><?php echo htmlspecialchars($candidate['candidate_name']); ?></h5>
                                                                        <p class="candidate-meta">
                                                                            <span><i class="fas fa-id-card"></i> <?php echo htmlspecialchars($candidate['student_number']); ?></span>
                                                                            <?php if (!empty($candidate['campaign_slogan'])): ?>
                                                                                <span class="slogan" title="<?php echo htmlspecialchars($candidate['campaign_slogan']); ?>">
                                                                                    <i class="fas fa-quote-left"></i> "<?php echo htmlspecialchars(substr($candidate['campaign_slogan'], 0, 50)); ?>"
                                                                                </span>
                                                                            <?php endif; ?>
                                                                        </p>
                                                                    </div>
                                                                </div>
                                                            </td>
                                                            <td>
                                                                <span class="dept-badge"><?php echo htmlspecialchars($candidate['department']); ?></span>
                                                            </td>
                                                            <td>
                                                                <span class="year-badge"><?php echo htmlspecialchars($candidate['year_level']); ?></span>
                                                            </td>
                                                            <td>
                                                                <div class="vote-count">
                                                                    <i class="fas fa-vote-yea"></i>
                                                                    <strong><?php echo $candidate['vote_count']; ?></strong>
                                                                </div>
                                                            </td>
                                                            <td>
                                                                <div class="percentage-bar">
                                                                    <div class="bar-bg">
                                                                        <div class="bar-fill" style="width: <?php echo $candidate['vote_percentage']; ?>%"></div>
                                                                    </div>
                                                                    <span class="percentage-text"><?php echo $candidate['vote_percentage']; ?>%</span>
                                                                </div>
                                                            </td>
                                                            <td>
                                                                <?php if ($is_winner): ?>
                                                                    <span class="status-badge winner">
                                                                        <i class="fas fa-crown"></i> Winner
                                                                    </span>
                                                                <?php elseif ($candidate['vote_count'] > 0): ?>
                                                                    <span class="status-badge runner-up">
                                                                        <i class="fas fa-medal"></i> Runner-up
                                                                    </span>
                                                                <?php else: ?>
                                                                    <span class="status-badge no-votes">
                                                                        <i class="fas fa-times"></i> No Votes
                                                                    </span>
                                                                <?php endif; ?>
                                                            </td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                </tbody>
                                            </table>
                                        </div>
                                        
                                        <!-- Winner Announcement -->
                                        <?php if ($winner): ?>
                                            <div class="winner-announcement">
                                                <div class="winner-card">
                                                    <div class="winner-header">
                                                        <i class="fas fa-trophy"></i>
                                                        <h4>Winner Announcement</h4>
                                                    </div>
                                                    <div class="winner-content">
                                                        <div class="winner-avatar">
                                                            <i class="fas fa-crown"></i>
                                                        </div>
                                                        <div class="winner-details">
                                                            <h3><?php echo htmlspecialchars($winner['candidate_name']); ?></h3>
                                                            <p class="winner-meta">
                                                                <span><i class="fas fa-id-card"></i> <?php echo htmlspecialchars($winner['student_number']); ?></span>
                                                                <span><i class="fas fa-building"></i> <?php echo htmlspecialchars($winner['department']); ?></span>
                                                                <span><i class="fas fa-graduation-cap"></i> <?php echo htmlspecialchars($winner['year_level']); ?></span>
                                                            </p>
                                                            <?php if (!empty($winner['campaign_slogan'])): ?>
                                                                <p class="winner-slogan">
                                                                    <i class="fas fa-quote-left"></i> "<?php echo htmlspecialchars($winner['campaign_slogan']); ?>"
                                                                </p>
                                                            <?php endif; ?>
                                                            <div class="winner-stats">
                                                                <div class="stat-item">
                                                                    <span class="stat-label">Total Votes:</span>
                                                                    <span class="stat-value"><?php echo $winner['vote_count']; ?></span>
                                                                </div>
                                                                <div class="stat-item">
                                                                    <span class="stat-label">Vote Percentage:</span>
                                                                    <span class="stat-value"><?php echo $winner['vote_percentage']; ?>%</span>
                                                                </div>
                                                                <?php if (count($candidates) > 1): 
                                                                    $runner_up = $candidates[1];
                                                                    $vote_difference = $winner['vote_count'] - $runner_up['vote_count'];
                                                                ?>
                                                                    <div class="stat-item">
                                                                        <span class="stat-label">Lead Margin:</span>
                                                                        <span class="stat-value">+<?php echo $vote_difference; ?> votes</span>
                                                                    </div>
                                                                <?php endif; ?>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>
                                
                                <!-- Position Chart -->
                                <div class="position-chart">
                                    <h4><i class="fas fa-chart-pie"></i> Vote Distribution</h4>
                                    <div class="chart-container">
                                        <canvas id="chart_<?php echo $position_id; ?>"></canvas>
                                    </div>
                                    <div class="chart-legend" id="legend_<?php echo $position_id; ?>"></div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <!-- Additional Statistics -->
            <div class="additional-stats">
                <div class="stats-row">
                    <!-- Department Participation -->
                    <div class="stat-section">
                        <div class="section-header">
                            <h3><i class="fas fa-university"></i> Department Participation</h3>
                            <a href="#" class="view-all" onclick="showAllDepartments()">View All</a>
                        </div>
                        <div class="section-content">
                            <div class="dept-participation">
                                <?php if (!empty($department_stats)): ?>
                                    <?php foreach (array_slice($department_stats, 0, 5) as $dept): ?>
                                        <div class="dept-item">
                                            <div class="dept-info">
                                                <span class="dept-name"><?php echo htmlspecialchars($dept['department']); ?></span>
                                                <span class="dept-stats">
                                                    <span class="participation"><?php echo $dept['participation_rate']; ?>%</span>
                                                    <span class="votes">(<?php echo $dept['voted_students']; ?>/<?php echo $dept['total_students']; ?>)</span>
                                                </span>
                                            </div>
                                            <div class="participation-bar">
                                                <div class="bar-bg">
                                                    <div class="bar-fill" style="width: <?php echo min(100, $dept['participation_rate']); ?>%"></div>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <div class="empty-data">
                                        <i class="fas fa-university"></i>
                                        <p>No department data available</p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Recent Votes -->
                    <div class="stat-section">
                        <div class="section-header">
                            <h3><i class="fas fa-history"></i> Recent Votes</h3>
                            <a href="#" class="view-all" onclick="showAllVotes()">View All</a>
                        </div>
                        <div class="section-content">
                            <div class="recent-votes-list">
                                <?php if (!empty($recent_votes)): ?>
                                    <?php foreach ($recent_votes as $vote): ?>
                                        <div class="vote-item">
                                            <div class="vote-time">
                                                <i class="fas fa-clock"></i>
                                                <?php echo date('H:i', strtotime($vote['voted_at'])); ?>
                                            </div>
                                            <div class="vote-details">
                                                <span class="voter"><?php echo htmlspecialchars($vote['voter_name']); ?></span>
                                                voted for
                                                <span class="candidate"><?php echo htmlspecialchars($vote['candidate_name']); ?></span>
                                                <span class="position">(<?php echo htmlspecialchars($vote['position_name']); ?>)</span>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <div class="empty-data">
                                        <i class="fas fa-history"></i>
                                        <p>No recent votes</p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Voting Timeline -->
                    <div class="stat-section">
                        <div class="section-header">
                            <h3><i class="fas fa-calendar-alt"></i> Voting Timeline</h3>
                            <a href="#" class="view-all" onclick="showTimeline()">View Details</a>
                        </div>
                        <div class="section-content">
                            <div class="timeline-chart">
                                <canvas id="timelineChart"></canvas>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Summary Report -->
            <div class="summary-report">
                <div class="report-header">
                    <h2><i class="fas fa-file-alt"></i> Election Summary Report</h2>
                    <button class="btn-primary" onclick="generatePDF()">
                        <i class="fas fa-file-pdf"></i> Generate PDF Report
                    </button>
                </div>
                
                <div class="report-content">
                    <div class="report-section">
                        <h3><i class="fas fa-trophy"></i> Election Winners</h3>
                        <div class="winners-grid">
                            <?php foreach ($winners as $position_id => $winner): ?>
                                <div class="winner-item">
                                    <div class="winner-icon">
                                        <i class="fas fa-crown"></i>
                                    </div>
                                    <div class="winner-info">
                                        <h4><?php echo htmlspecialchars($position_results[$position_id]['position_name']); ?></h4>
                                        <p class="winner-name"><?php echo htmlspecialchars($winner['candidate_name']); ?></p>
                                        <p class="winner-details">
                                            <span><?php echo $winner['vote_count']; ?> votes</span>
                                            <span>(<?php echo $winner['vote_percentage']; ?>%)</span>
                                        </p>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    
                    <div class="report-section">
                        <h3><i class="fas fa-chart-line"></i> Key Statistics</h3>
                        <div class="key-stats">
                            <div class="key-stat">
                                <div class="stat-icon">
                                    <i class="fas fa-user-check"></i>
                                </div>
                                <div class="stat-details">
                                    <h4>Highest Participation</h4>
                                    <p class="stat-value">
                                        <?php if (!empty($department_stats)): 
                                            $highest = $department_stats[0];
                                            echo htmlspecialchars($highest['department']) . ' (' . $highest['participation_rate'] . '%)';
                                        else: ?>
                                            N/A
                                        <?php endif; ?>
                                    </p>
                                </div>
                            </div>
                            
                            <div class="key-stat">
                                <div class="stat-icon">
                                    <i class="fas fa-user-times"></i>
                                </div>
                                <div class="stat-details">
                                    <h4>Lowest Participation</h4>
                                    <p class="stat-value">
                                        <?php if (!empty($department_stats)): 
                                            $lowest = end($department_stats);
                                            echo htmlspecialchars($lowest['department']) . ' (' . $lowest['participation_rate'] . '%)';
                                        else: ?>
                                            N/A
                                        <?php endif; ?>
                                    </p>
                                </div>
                            </div>
                            
                            <div class="key-stat">
                                <div class="stat-icon">
                                    <i class="fas fa-poll"></i>
                                </div>
                                <div class="stat-details">
                                    <h4>Most Contested Position</h4>
                                    <p class="stat-value">
                                        <?php 
                                        $most_contested = null;
                                        $max_candidates = 0;
                                        foreach ($position_results as $position_id => $position) {
                                            $candidate_count = count($position['candidates']);
                                            if ($candidate_count > $max_candidates) {
                                                $max_candidates = $candidate_count;
                                                $most_contested = $position;
                                            }
                                        }
                                        echo $most_contested ? htmlspecialchars($most_contested['position_name']) . ' (' . $max_candidates . ' candidates)' : 'N/A';
                                        ?>
                                    </p>
                                </div>
                            </div>
                            
                            <div class="key-stat">
                                <div class="stat-icon">
                                    <i class="fas fa-vote-yea"></i>
                                </div>
                                <div class="stat-details">
                                    <h4>Total Voting Time</h4>
                                    <p class="stat-value">
                                        <?php 
                                        $sql = "SELECT TIMESTAMPDIFF(HOUR, MIN(voted_at), MAX(voted_at)) as hours FROM votes";
                                        $time_result = dbQuery($sql);
                                        if (!empty($time_result) && $time_result[0]['hours']) {
                                            echo $time_result[0]['hours'] . ' hours';
                                        } else {
                                            echo 'Ongoing';
                                        }
                                        ?>
                                    </p>
                                </div>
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
                    <p>Election Results Report | Generated on <?php echo date('F j, Y H:i:s'); ?></p>
                </div>
                <div class="footer-meta">
                    <span><i class="fas fa-chart-bar"></i> Positions: <?php echo count($position_results); ?></span>
                    <span><i class="fas fa-user-tie"></i> Candidates: <?php echo $stats['total_candidates']; ?></span>
                    <span><i class="fas fa-vote-yea"></i> Votes: <?php echo $stats['total_votes']; ?></span>
                </div>
            </div>
        </div>
    </footer>

    <!-- JavaScript -->
    <script>
        // Initialize charts for each position
        document.addEventListener('DOMContentLoaded', function() {
            // Generate colors for charts
            function generateColors(count) {
                const colors = [];
                const hueStep = 360 / count;
                
                for (let i = 0; i < count; i++) {
                    const hue = i * hueStep;
                    colors.push(`hsl(${hue}, 70%, 60%)`);
                }
                
                return colors;
            }
            
            // Create pie charts for each position
            <?php foreach ($position_results as $position_id => $position): ?>
                <?php if (!empty($position['candidates'])): ?>
                    const ctx<?php echo $position_id; ?> = document.getElementById('chart_<?php echo $position_id; ?>').getContext('2d');
                    const labels<?php echo $position_id; ?> = <?php echo json_encode(array_map(function($c) {
                        return $c['candidate_name'] . ' (' . $c['vote_count'] . ' votes)';
                    }, $position['candidates'])); ?>;
                    const data<?php echo $position_id; ?> = <?php echo json_encode(array_column($position['candidates'], 'vote_count')); ?>;
                    const colors<?php echo $position_id; ?> = generateColors(<?php echo count($position['candidates']); ?>);
                    
                    new Chart(ctx<?php echo $position_id; ?>, {
                        type: 'pie',
                        data: {
                            labels: labels<?php echo $position_id; ?>,
                            datasets: [{
                                data: data<?php echo $position_id; ?>,
                                backgroundColor: colors<?php echo $position_id; ?>,
                                borderWidth: 2,
                                borderColor: '#fff'
                            }]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            plugins: {
                                legend: {
                                    display: false
                                },
                                tooltip: {
                                    callbacks: {
                                        label: function(context) {
                                            const label = context.label || '';
                                            const value = context.raw || 0;
                                            const total = context.dataset.data.reduce((a, b) => a + b, 0);
                                            const percentage = Math.round((value / total) * 100);
                                            return `${label}: ${value} votes (${percentage}%)`;
                                        }
                                    }
                                }
                            }
                        }
                    });
                    
                    // Create custom legend
                    const legend<?php echo $position_id; ?> = document.getElementById('legend_<?php echo $position_id; ?>');
                    const legendItems = labels<?php echo $position_id; ?>.map((label, index) => {
                        return `
                            <div class="legend-item">
                                <span class="legend-color" style="background: ${colors<?php echo $position_id; ?>[index]}"></span>
                                <span class="legend-text">${label}</span>
                            </div>
                        `;
                    }).join('');
                    legend<?php echo $position_id; ?>.innerHTML = legendItems;
                <?php endif; ?>
            <?php endforeach; ?>
            
            // Create timeline chart
            const timelineCtx = document.getElementById('timelineChart').getContext('2d');
            const timelineData = <?php echo json_encode($voting_timeline); ?>;
            
            if (timelineData.length > 0) {
                const dates = timelineData.map(day => {
                    const date = new Date(day.vote_date);
                    return date.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
                });
                const votes = timelineData.map(day => day.vote_count);
                const voters = timelineData.map(day => day.unique_voters);
                
                new Chart(timelineCtx, {
                    type: 'line',
                    data: {
                        labels: dates,
                        datasets: [
                            {
                                label: 'Total Votes',
                                data: votes,
                                borderColor: '#4a6fa5',
                                backgroundColor: 'rgba(74, 111, 165, 0.1)',
                                borderWidth: 3,
                                fill: true,
                                tension: 0.4
                            },
                            {
                                label: 'Unique Voters',
                                data: voters,
                                borderColor: '#27ae60',
                                backgroundColor: 'rgba(39, 174, 96, 0.1)',
                                borderWidth: 3,
                                fill: true,
                                tension: 0.4
                            }
                        ]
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
                        },
                        plugins: {
                            legend: {
                                position: 'top',
                            }
                        }
                    }
                });
            }
        });

        // Refresh results
        function refreshResults() {
            const btn = event.target;
            const originalText = btn.innerHTML;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Refreshing...';
            btn.disabled = true;
            
            setTimeout(() => {
                window.location.reload();
            }, 1000);
        }

        // Generate PDF report
        function generatePDF() {
            alert('PDF generation would create a comprehensive election report.\n\nIn a production environment, this would use a library like jsPDF or generate a PDF on the server.');
            
            // Show loading state
            const btn = event.target;
            const originalHTML = btn.innerHTML;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Generating PDF...';
            btn.disabled = true;
            
            // Simulate PDF generation
            setTimeout(() => {
                btn.innerHTML = originalHTML;
                btn.disabled = false;
                
                // In real implementation, this would download the PDF
                // window.open('generate_pdf.php?admin_token=admin123', '_blank');
                
                // For demo, show success message
                const alertDiv = document.createElement('div');
                alertDiv.className = 'alert alert-success';
                alertDiv.innerHTML = `
                    <div class="alert-icon">
                        <i class="fas fa-check-circle"></i>
                    </div>
                    <div class="alert-content">
                        <h4>PDF Report Generated</h4>
                        <p>Election report has been generated successfully. <a href="#" onclick="downloadPDF()">Click here to download</a></p>
                    </div>
                `;
                
                document.querySelector('.page-header').parentNode.insertBefore(alertDiv, document.querySelector('.filters-card'));
                
                setTimeout(() => {
                    alertDiv.remove();
                }, 5000);
            }, 2000);
        }

        // Download PDF (demo)
        function downloadPDF() {
            alert('PDF download would start automatically in production.\n\nFor this demo, the PDF generation has been simulated.');
        }

        // View all departments
        function showAllDepartments() {
            event.preventDefault();
            const departments = <?php echo json_encode($department_stats); ?>;
            
            let html = '<div class="modal-content"><div class="modal-header">';
            html += '<h3><i class="fas fa-university"></i> All Department Statistics</h3>';
            html += '<button class="modal-close" onclick="closeModal()">&times;</button>';
            html += '</div><div class="modal-body"><div class="dept-table"><table>';
            html += '<thead><tr><th>Department</th><th>Total Students</th><th>Voted</th><th>Participation</th><th>Total Votes</th></tr></thead><tbody>';
            
            departments.forEach(dept => {
                html += `<tr>
                    <td><strong>${dept.department}</strong></td>
                    <td>${dept.total_students}</td>
                    <td>${dept.voted_students}</td>
                    <td><span class="percentage">${dept.participation_rate}%</span></td>
                    <td>${dept.total_votes}</td>
                </tr>`;
            });
            
            html += '</tbody></table></div></div></div>';
            
            showModal(html);
        }

        // View all votes
        function showAllVotes() {
            event.preventDefault();
            const votes = <?php echo json_encode($recent_votes); ?>;
            
            let html = '<div class="modal-content"><div class="modal-header">';
            html += '<h3><i class="fas fa-history"></i> Recent Votes History</h3>';
            html += '<button class="modal-close" onclick="closeModal()">&times;</button>';
            html += '</div><div class="modal-body"><div class="votes-table"><table>';
            html += '<thead><tr><th width="120">Time</th><th>Voter</th><th>Department</th><th>Candidate</th><th>Position</th></tr></thead><tbody>';
            
            votes.forEach(vote => {
                const time = new Date(vote.voted_at).toLocaleTimeString('en-US', { 
                    hour: '2-digit', 
                    minute: '2-digit',
                    hour12: true 
                });
                
                html += `<tr>
                    <td><span class="time-badge">${time}</span></td>
                    <td><strong>${vote.voter_name}</strong></td>
                    <td>${vote.voter_department}</td>
                    <td>${vote.candidate_name}</td>
                    <td>${vote.position_name}</td>
                </tr>`;
            });
            
            html += '</tbody></table></div></div></div>';
            
            showModal(html);
        }

        // Show timeline details
        function showTimeline() {
            event.preventDefault();
            
            let html = '<div class="modal-content"><div class="modal-header">';
            html += '<h3><i class="fas fa-calendar-alt"></i> Voting Timeline Details</h3>';
            html += '<button class="modal-close" onclick="closeModal()">&times;</button>';
            html += '</div><div class="modal-body">';
            html += '<div class="timeline-details"><canvas id="detailedTimeline"></canvas></div>';
            html += '</div></div>';
            
            showModal(html);
            
            // Initialize detailed timeline chart
            setTimeout(() => {
                const detailedCtx = document.getElementById('detailedTimeline').getContext('2d');
                const timelineData = <?php echo json_encode($voting_timeline); ?>;
                
                if (timelineData.length > 0) {
                    const dates = timelineData.map(day => {
                        const date = new Date(day.vote_date);
                        return date.toLocaleDateString('en-US', { weekday: 'short', month: 'short', day: 'numeric' });
                    });
                    const votes = timelineData.map(day => day.vote_count);
                    
                    new Chart(detailedCtx, {
                        type: 'bar',
                        data: {
                            labels: dates,
                            datasets: [{
                                label: 'Votes per Day',
                                data: votes,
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
            }, 100);
        }

        // Modal functions
        let currentModal = null;

        function showModal(content) {
            // Remove existing modal
            if (currentModal) {
                currentModal.remove();
            }
            
            // Create modal
            const modal = document.createElement('div');
            modal.className = 'modal';
            modal.innerHTML = content;
            
            // Add modal to body
            document.body.appendChild(modal);
            currentModal = modal;
            
            // Show modal
            setTimeout(() => {
                modal.style.display = 'flex';
                document.body.style.overflow = 'hidden';
            }, 10);
            
            // Close modal when clicking outside
            modal.addEventListener('click', function(e) {
                if (e.target === modal) {
                    closeModal();
                }
            });
        }

        function closeModal() {
            if (currentModal) {
                currentModal.style.display = 'none';
                setTimeout(() => {
                    currentModal.remove();
                    currentModal = null;
                }, 300);
                document.body.style.overflow = 'auto';
            }
        }

        // Print specific section
        function printSection(sectionId) {
            const originalContent = document.body.innerHTML;
            const sectionContent = document.getElementById(sectionId).innerHTML;
            
            document.body.innerHTML = `
                <html>
                <head>
                    <title>Election Results - Section Print</title>
                    <style>
                        body { font-family: Arial, sans-serif; padding: 20px; }
                        h1, h2, h3 { color: #333; }
                        table { width: 100%; border-collapse: collapse; margin: 20px 0; }
                        th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
                        th { background-color: #f2f2f2; }
                        .winner { background-color: #e8f7ef; }
                    </style>
                </head>
                <body>
                    <h1>Election Results Report</h1>
                    <p>Generated on: ${new Date().toLocaleDateString()}</p>
                    <hr>
                    ${sectionContent}
                </body>
                </html>
            `;
            
            window.print();
            document.body.innerHTML = originalContent;
            window.location.reload();
        }

        // Auto-refresh every 5 minutes
        setInterval(() => {
            const lastUpdated = document.querySelector('.last-updated');
            if (lastUpdated) {
                lastUpdated.innerHTML = `<i class="fas fa-clock"></i> Last updated: ${new Date().toLocaleString()}`;
            }
        }, 300000); // 5 minutes

        // Keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            // Ctrl + P for print
            if (e.ctrlKey && e.key === 'p') {
                e.preventDefault();
                window.print();
            }
            
            // Ctrl + R for refresh
            if (e.ctrlKey && e.key === 'r') {
                e.preventDefault();
                refreshResults();
            }
            
            // Ctrl + E for export
            if (e.ctrlKey && e.key === 'e') {
                e.preventDefault();
                const exportBtn = document.querySelector('[href*="export=1"]');
                if (exportBtn) exportBtn.click();
            }
        });

        // Highlight winners on page load
        setTimeout(() => {
            document.querySelectorAll('.winner').forEach(winner => {
                winner.style.animation = 'highlight 2s ease-in-out';
            });
        }, 1000);
    </script>
</body>
</html>