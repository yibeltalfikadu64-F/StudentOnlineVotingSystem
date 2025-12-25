<?php
// add_position.php
// Admin page for managing positions

// Include database configuration
require_once '../config/db.php';

// Initialize variables
$message = '';
$message_type = '';
$positions = [];
$position_data = [];
$edit_mode = false;
$edit_id = null;

// Check if admin is logged in
if (!isset($_GET['admin_token']) || $_GET['admin_token'] !== 'admin123') {
    header("Location: admin_login.php");
    exit();
}

// Get all positions
$sql = "SELECT * FROM positions ORDER BY position_id";
$positions = dbQuery($sql);

// Get statistics
$sql = "SELECT 
            p.position_id,
            p.position_name,
            p.is_active,
            COUNT(c.candidate_id) as candidate_count,
            COUNT(v.vote_id) as vote_count
        FROM positions p
        LEFT JOIN candidates c ON p.position_id = c.position_id
        LEFT JOIN votes v ON c.candidate_id = v.candidate_id
        GROUP BY p.position_id
        ORDER BY p.position_id";
$position_stats = dbQuery($sql);

// Handle form submission for adding/editing
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $position_name = trim($_POST['position_name'] ?? '');
    $position_description = trim($_POST['position_description'] ?? '');
    $max_votes = isset($_POST['max_votes']) ? (int)$_POST['max_votes'] : 1;
    $is_active = isset($_POST['is_active']) ? 1 : 0;
    $position_id = isset($_POST['position_id']) ? (int)$_POST['position_id'] : null;
    
    $errors = [];
    
    // Validation
    if (empty($position_name)) {
        $errors[] = "Position name is required";
    } elseif (strlen($position_name) > 100) {
        $errors[] = "Position name must be less than 100 characters";
    }
    
    if (empty($position_description)) {
        $errors[] = "Position description is required";
    } elseif (strlen($position_description) > 255) {
        $errors[] = "Position description must be less than 255 characters";
    }
    
    if ($max_votes < 1) {
        $errors[] = "Maximum votes must be at least 1";
    } elseif ($max_votes > 10) {
        $errors[] = "Maximum votes cannot exceed 10";
    }
    
    // Check for duplicate position name (excluding current position in edit mode)
    if (!empty($position_name)) {
        $sql = "SELECT COUNT(*) as count FROM positions WHERE position_name = ?";
        $params = [$position_name];
        $types = "s";
        
        if ($position_id) {
            $sql .= " AND position_id != ?";
            $params[] = $position_id;
            $types .= "i";
        }
        
        $duplicate_check = dbQuery($sql, $params, $types);
        
        if (!empty($duplicate_check) && $duplicate_check[0]['count'] > 0) {
            $errors[] = "Position name already exists";
        }
    }
    
    if (empty($errors)) {
        try {
            dbBeginTransaction();
            
            if ($position_id && $edit_mode) {
                // Update existing position
                $sql = "UPDATE positions SET 
                        position_name = ?, 
                        position_description = ?, 
                        max_votes = ?, 
                        is_active = ? 
                        WHERE position_id = ?";
                
                $params = [$position_name, $position_description, $max_votes, $is_active, $position_id];
                $types = "ssiii";
                
                $result = dbQuery($sql, $params, $types);
                
                if ($result && $result['affected_rows'] > 0) {
                    dbCommit();
                    $message = "Position updated successfully!";
                    $message_type = "success";
                    $edit_mode = false;
                    $_POST = [];
                    
                    // Refresh positions list
                    $positions = dbQuery("SELECT * FROM positions ORDER BY position_id");
                } else {
                    throw new Exception("Failed to update position");
                }
                
            } else {
                // Insert new position
                $sql = "INSERT INTO positions (position_name, position_description, max_votes, is_active) 
                        VALUES (?, ?, ?, ?)";
                
                $params = [$position_name, $position_description, $max_votes, $is_active];
                $types = "ssii";
                
                $result = dbQuery($sql, $params, $types);
                
                if ($result) {
                    dbCommit();
                    $message = "Position added successfully!";
                    $message_type = "success";
                    
                    // Get the newly added position
                    $sql = "SELECT * FROM positions WHERE position_id = ?";
                    $new_position = dbQuery($sql, [dbLastInsertId()], "i");
                    
                    if (!empty($new_position)) {
                        $position_data = $new_position[0];
                    }
                    
                    $_POST = [];
                    
                    // Refresh positions list
                    $positions = dbQuery("SELECT * FROM positions ORDER BY position_id");
                } else {
                    throw new Exception("Failed to add position");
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
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $edit_id = (int)$_GET['edit'];
    $sql = "SELECT * FROM positions WHERE position_id = ?";
    $position = dbQuery($sql, [$edit_id], "i");
    
    if (!empty($position)) {
        $position_data = $position[0];
        $edit_mode = true;
        
        // Pre-fill form with position data
        $_POST['position_name'] = $position_data['position_name'];
        $_POST['position_description'] = $position_data['position_description'];
        $_POST['max_votes'] = $position_data['max_votes'];
        $_POST['is_active'] = $position_data['is_active'];
        $_POST['position_id'] = $position_data['position_id'];
    } else {
        $message = "Position not found";
        $message_type = "error";
    }
}

// Handle delete request
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $delete_id = (int)$_GET['delete'];
    
    // Check if position exists
    $sql = "SELECT * FROM positions WHERE position_id = ?";
    $position = dbQuery($sql, [$delete_id], "i");
    
    if (!empty($position)) {
        // Check if position has candidates
        $sql = "SELECT COUNT(*) as candidate_count FROM candidates WHERE position_id = ?";
        $candidate_check = dbQuery($sql, [$delete_id], "i");
        
        if (!empty($candidate_check) && $candidate_check[0]['candidate_count'] > 0) {
            $message = "Cannot delete position that has candidates. Remove candidates first.";
            $message_type = "error";
        } else {
            // Check if position has votes
            $sql = "SELECT COUNT(*) as vote_count FROM votes v 
                    JOIN candidates c ON v.candidate_id = c.candidate_id 
                    WHERE c.position_id = ?";
            $vote_check = dbQuery($sql, [$delete_id], "i");
            
            if (!empty($vote_check) && $vote_check[0]['vote_count'] > 0) {
                $message = "Cannot delete position that has votes. Remove votes first.";
                $message_type = "error";
            } else {
                try {
                    dbBeginTransaction();
                    
                    $sql = "DELETE FROM positions WHERE position_id = ?";
                    $result = dbQuery($sql, [$delete_id], "i");
                    
                    if ($result && $result['affected_rows'] > 0) {
                        dbCommit();
                        $message = "Position deleted successfully!";
                        $message_type = "success";
                        
                        // Refresh positions list
                        $positions = dbQuery("SELECT * FROM positions ORDER BY position_id");
                    } else {
                        throw new Exception("Failed to delete position");
                    }
                    
                } catch (Exception $e) {
                    dbRollback();
                    $message = "Error: " . $e->getMessage();
                    $message_type = "error";
                }
            }
        }
    } else {
        $message = "Position not found";
        $message_type = "error";
    }
    
    // Refresh page to update list
    header("Location: add_position.php?admin_token=admin123&message=" . urlencode($message) . "&type=" . $message_type);
    exit();
}

// Handle toggle active status
if (isset($_GET['toggle']) && is_numeric($_GET['toggle'])) {
    $toggle_id = (int)$_GET['toggle'];
    
    try {
        dbBeginTransaction();
        
        // Get current status
        $sql = "SELECT is_active FROM positions WHERE position_id = ?";
        $current = dbQuery($sql, [$toggle_id], "i");
        
        if (!empty($current)) {
            $new_status = $current[0]['is_active'] ? 0 : 1;
            
            $sql = "UPDATE positions SET is_active = ? WHERE position_id = ?";
            $result = dbQuery($sql, [$new_status, $toggle_id], "ii");
            
            if ($result && $result['affected_rows'] > 0) {
                dbCommit();
                $message = "Position status updated!";
                $message_type = "success";
                
                // Refresh positions list
                $positions = dbQuery("SELECT * FROM positions ORDER BY position_id");
            } else {
                throw new Exception("Failed to update position status");
            }
        }
        
    } catch (Exception $e) {
        dbRollback();
        $message = "Error: " . $e->getMessage();
        $message_type = "error";
    }
    
    // Refresh page
    header("Location: add_position.php?admin_token=admin123&message=" . urlencode($message) . "&type=" . $message_type);
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Positions - Admin Panel</title>
    <link rel="stylesheet" href="css/admin.css">
    <link rel="stylesheet" href="../style/adminCss/add_position.css">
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
                    <a href="add_position.php?admin_token=admin123" class="nav-link active">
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
                <h1><i class="fas fa-bullhorn"></i> <?php echo $edit_mode ? 'Edit Position' : 'Manage Positions'; ?></h1>
                <p class="page-subtitle"><?php echo $edit_mode ? 'Update position details' : 'Add new positions or manage existing ones'; ?></p>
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
            <?php if ($message_type === 'success' && !$edit_mode && !empty($position_data)): ?>
                <div class="success-card">
                    <div class="success-header">
                        <i class="fas fa-check-circle"></i>
                        <h3>Position Added Successfully!</h3>
                    </div>
                    <div class="success-details">
                        <div class="detail-row">
                            <span class="detail-label">Position Name:</span>
                            <span class="detail-value"><?php echo htmlspecialchars($position_data['position_name']); ?></span>
                        </div>
                        <div class="detail-row">
                            <span class="detail-label">Description:</span>
                            <span class="detail-value"><?php echo htmlspecialchars($position_data['position_description']); ?></span>
                        </div>
                        <div class="detail-row">
                            <span class="detail-label">Max Votes:</span>
                            <span class="detail-value"><?php echo $position_data['max_votes']; ?> per voter</span>
                        </div>
                        <div class="detail-row">
                            <span class="detail-label">Status:</span>
                            <span class="detail-value status-<?php echo $position_data['is_active'] ? 'active' : 'inactive'; ?>">
                                <i class="fas fa-<?php echo $position_data['is_active'] ? 'check' : 'times'; ?>"></i>
                                <?php echo $position_data['is_active'] ? 'Active' : 'Inactive'; ?>
                            </span>
                        </div>
                        <div class="detail-row">
                            <span class="detail-label">Position ID:</span>
                            <span class="detail-value badge">#<?php echo $position_data['position_id']; ?></span>
                        </div>
                    </div>
                    <div class="success-actions">
                        <button class="btn-secondary" onclick="resetForm()">
                            <i class="fas fa-plus"></i> Add Another Position
                        </button>
                        <a href="add_candidate.php?admin_token=admin123" class="btn-primary">
                            <i class="fas fa-user-plus"></i> Add Candidates Now
                        </a>
                    </div>
                </div>
            <?php endif; ?>

            <div class="content-grid">
                <!-- Left Column: Add/Edit Form -->
                <div class="content-left">
                    <div class="form-card">
                        <div class="form-header">
                            <h2><i class="fas fa-<?php echo $edit_mode ? 'edit' : 'plus'; ?>"></i> 
                                <?php echo $edit_mode ? 'Edit Position' : 'Add New Position'; ?>
                            </h2>
                            <p class="form-subtitle">
                                <?php echo $edit_mode ? 'Update position details below' : 'Fill in the details to create a new position'; ?>
                            </p>
                        </div>

                        <form method="POST" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']) . '?admin_token=admin123'; ?>" id="positionForm">
                            <?php if ($edit_mode): ?>
                                <input type="hidden" name="position_id" value="<?php echo $position_data['position_id']; ?>">
                            <?php endif; ?>
                            
                            <div class="form-group">
                                <label for="position_name">
                                    <i class="fas fa-tag"></i> Position Name *
                                </label>
                                <input type="text" 
                                       name="position_name" 
                                       id="position_name" 
                                       class="form-control" 
                                       placeholder="e.g., President, Vice President, Secretary"
                                       value="<?php echo isset($_POST['position_name']) ? htmlspecialchars($_POST['position_name']) : ''; ?>"
                                       required
                                       maxlength="100">
                                <div class="form-hint">
                                    <i class="fas fa-info-circle"></i> Enter a clear and descriptive position title (max 100 characters)
                                </div>
                            </div>

                            <div class="form-group">
                                <label for="position_description">
                                    <i class="fas fa-align-left"></i> Position Description *
                                </label>
                                <textarea name="position_description" 
                                          id="position_description" 
                                          class="form-textarea" 
                                          rows="4" 
                                          placeholder="Describe the responsibilities and role of this position"
                                          required
                                          maxlength="255"><?php echo isset($_POST['position_description']) ? htmlspecialchars($_POST['position_description']) : ''; ?></textarea>
                                <div class="char-counter">
                                    <span id="descCharCount">0</span> / 255 characters
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-col">
                                    <div class="form-group">
                                        <label for="max_votes">
                                            <i class="fas fa-vote-yea"></i> Maximum Votes *
                                        </label>
                                        <input type="number" 
                                               name="max_votes" 
                                               id="max_votes" 
                                               class="form-control" 
                                               min="1" 
                                               max="10" 
                                               value="<?php echo isset($_POST['max_votes']) ? $_POST['max_votes'] : '1'; ?>"
                                               required>
                                        <div class="form-hint">
                                            <i class="fas fa-info-circle"></i> Number of candidates a voter can select (usually 1)
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="form-col">
                                    <div class="form-group">
                                        <label for="is_active" class="checkbox-label">
                                            <input type="checkbox" 
                                                   name="is_active" 
                                                   id="is_active" 
                                                   value="1"
                                                   <?php echo (isset($_POST['is_active']) && $_POST['is_active']) || (!$edit_mode) ? 'checked' : ''; ?>>
                                            <span class="checkmark"></span>
                                            <i class="fas fa-toggle-on"></i> Active Position
                                        </label>
                                        <div class="form-hint">
                                            <i class="fas fa-info-circle"></i> Active positions appear in voting ballots
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="form-actions">
                                <?php if ($edit_mode): ?>
                                    <a href="add_position.php?admin_token=admin123" class="btn-secondary">
                                        <i class="fas fa-times"></i> Cancel Edit
                                    </a>
                                    <button type="submit" class="btn-primary">
                                        <i class="fas fa-save"></i> Update Position
                                    </button>
                                <?php else: ?>
                                    <button type="reset" class="btn-secondary">
                                        <i class="fas fa-redo"></i> Clear Form
                                    </button>
                                    <button type="submit" class="btn-primary">
                                        <i class="fas fa-plus"></i> Add Position
                                    </button>
                                <?php endif; ?>
                            </div>
                        </form>
                    </div>

                    <!-- Position Guidelines -->
                    <div class="guidelines-card">
                        <h3><i class="fas fa-lightbulb"></i> Position Guidelines</h3>
                        <div class="guidelines-list">
                            <div class="guideline">
                                <i class="fas fa-check-circle"></i>
                                <div>
                                    <h4>Clear Naming</h4>
                                    <p>Use descriptive names like "Student Union President" rather than just "President"</p>
                                </div>
                            </div>
                            <div class="guideline">
                                <i class="fas fa-check-circle"></i>
                                <div>
                                    <h4>Detailed Description</h4>
                                    <p>Clearly outline responsibilities and expectations for each position</p>
                                </div>
                            </div>
                            <div class="guideline">
                                <i class="fas fa-check-circle"></i>
                                <div>
                                    <h4>Active Status</h4>
                                    <p>Only mark positions as active when they're ready for candidate registration</p>
                                </div>
                            </div>
                            <div class="guideline">
                                <i class="fas fa-check-circle"></i>
                                <div>
                                    <h4>Vote Limits</h4>
                                    <p>Set appropriate vote limits based on election rules</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Right Column: Positions List -->
                <div class="content-right">
                    <div class="positions-card">
                        <div class="card-header">
                            <h3><i class="fas fa-list-ol"></i> All Positions</h3>
                            <div class="header-actions">
                                <span class="badge"><?php echo count($positions); ?> Total</span>
                                <span class="active-count">
                                    <?php 
                                    $active_count = array_filter($positions, function($p) {
                                        return $p['is_active'];
                                    });
                                    echo count($active_count) . ' Active';
                                    ?>
                                </span>
                            </div>
                        </div>

                        <?php if (empty($positions)): ?>
                            <div class="empty-state">
                                <i class="fas fa-bullhorn-slash"></i>
                                <h4>No Positions Yet</h4>
                                <p>No positions have been created yet. Use the form to add the first position.</p>
                            </div>
                        <?php else: ?>
                            <div class="positions-list">
                                <?php foreach ($positions as $position): 
                                    // Get statistics for this position
                                    $stats = array_filter($position_stats, function($stat) use ($position) {
                                        return $stat['position_id'] == $position['position_id'];
                                    });
                                    $stats = !empty($stats) ? array_values($stats)[0] : null;
                                ?>
                                    <div class="position-item <?php echo $position['is_active'] ? 'active' : 'inactive'; ?>">
                                        <div class="position-header">
                                            <div class="position-title">
                                                <h4><?php echo htmlspecialchars($position['position_name']); ?></h4>
                                                <div class="position-meta">
                                                    <span class="meta-item">
                                                        <i class="fas fa-hashtag"></i> ID: <?php echo $position['position_id']; ?>
                                                    </span>
                                                    <span class="meta-item">
                                                        <i class="fas fa-vote-yea"></i> Max Votes: <?php echo $position['max_votes']; ?>
                                                    </span>
                                                    <span class="meta-item status-badge <?php echo $position['is_active'] ? 'active' : 'inactive'; ?>">
                                                        <i class="fas fa-<?php echo $position['is_active'] ? 'check' : 'times'; ?>"></i>
                                                        <?php echo $position['is_active'] ? 'Active' : 'Inactive'; ?>
                                                    </span>
                                                </div>
                                            </div>
                                            <div class="position-actions">
                                                <a href="?admin_token=admin123&edit=<?php echo $position['position_id']; ?>" 
                                                   class="action-btn edit" title="Edit">
                                                    <i class="fas fa-edit"></i>
                                                </a>
                                                <a href="?admin_token=admin123&toggle=<?php echo $position['position_id']; ?>" 
                                                   class="action-btn toggle <?php echo $position['is_active'] ? 'deactivate' : 'activate'; ?>" 
                                                   title="<?php echo $position['is_active'] ? 'Deactivate' : 'Activate'; ?>"
                                                   onclick="return confirm('Are you sure you want to <?php echo $position['is_active'] ? 'deactivate' : 'activate'; ?> this position?')">
                                                    <i class="fas fa-<?php echo $position['is_active'] ? 'toggle-on' : 'toggle-off'; ?>"></i>
                                                </a>
                                                <a href="?admin_token=admin123&delete=<?php echo $position['position_id']; ?>" 
                                                   class="action-btn delete" 
                                                   title="Delete"
                                                   onclick="return confirmDelete('<?php echo addslashes($position['position_name']); ?>')">
                                                    <i class="fas fa-trash"></i>
                                                </a>
                                            </div>
                                        </div>
                                        
                                        <div class="position-body">
                                            <p class="position-description">
                                                <i class="fas fa-quote-left"></i>
                                                <?php echo htmlspecialchars($position['position_description']); ?>
                                            </p>
                                            
                                            <?php if ($stats): ?>
                                                <div class="position-stats">
                                                    <div class="stat-item">
                                                        <div class="stat-icon candidates">
                                                            <i class="fas fa-user-tie"></i>
                                                        </div>
                                                        <div class="stat-info">
                                                            <span class="stat-number"><?php echo $stats['candidate_count']; ?></span>
                                                            <span class="stat-label">Candidates</span>
                                                        </div>
                                                    </div>
                                                    <div class="stat-item">
                                                        <div class="stat-icon votes">
                                                            <i class="fas fa-vote-yea"></i>
                                                        </div>
                                                        <div class="stat-info">
                                                            <span class="stat-number"><?php echo $stats['vote_count']; ?></span>
                                                            <span class="stat-label">Votes</span>
                                                        </div>
                                                    </div>
                                                    <div class="stat-item">
                                                        <div class="stat-icon max-votes">
                                                            <i class="fas fa-poll"></i>
                                                        </div>
                                                        <div class="stat-info">
                                                            <span class="stat-number"><?php echo $position['max_votes']; ?></span>
                                                            <span class="stat-label">Max per Voter</span>
                                                        </div>
                                                    </div>
                                                </div>
                                            <?php endif; ?>
                                            
                                            <div class="position-links">
                                                <a href="add_candidate.php?admin_token=admin123&position=<?php echo $position['position_id']; ?>" 
                                                   class="link-btn small">
                                                    <i class="fas fa-user-plus"></i> Add Candidates
                                                </a>
                                                <a href="view_candidates.php?admin_token=admin123&position=<?php echo $position['position_id']; ?>" 
                                                   class="link-btn small">
                                                    <i class="fas fa-list"></i> View Candidates
                                                </a>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Statistics Summary -->
                    <div class="stats-summary">
                        <h3><i class="fas fa-chart-bar"></i> Position Statistics</h3>
                        <div class="stats-grid">
                            <div class="stat-summary">
                                <div class="summary-icon total">
                                    <i class="fas fa-layer-group"></i>
                                </div>
                                <div class="summary-info">
                                    <h4>Total Positions</h4>
                                    <p class="summary-number"><?php echo count($positions); ?></p>
                                </div>
                            </div>
                            <div class="stat-summary">
                                <div class="summary-icon active">
                                    <i class="fas fa-check-circle"></i>
                                </div>
                                <div class="summary-info">
                                    <h4>Active</h4>
                                    <p class="summary-number"><?php echo count(array_filter($positions, function($p) { return $p['is_active']; })); ?></p>
                                </div>
                            </div>
                            <div class="stat-summary">
                                <div class="summary-icon inactive">
                                    <i class="fas fa-times-circle"></i>
                                </div>
                                <div class="summary-info">
                                    <h4>Inactive</h4>
                                    <p class="summary-number"><?php echo count(array_filter($positions, function($p) { return !$p['is_active']; })); ?></p>
                                </div>
                            </div>
                            <div class="stat-summary">
                                <div class="summary-icon candidates">
                                    <i class="fas fa-user-tie"></i>
                                </div>
                                <div class="summary-info">
                                    <h4>Total Candidates</h4>
                                    <p class="summary-number">
                                        <?php 
                                        $total_candidates = array_sum(array_column($position_stats, 'candidate_count'));
                                        echo $total_candidates;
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
                    <p>Admin Panel v1.0 | Position Management</p>
                </div>
                <div class="footer-meta">
                    <span><i class="fas fa-bullhorn"></i> Positions: <?php echo count($positions); ?></span>
                    <span><i class="fas fa-calendar-alt"></i> <?php echo date('F j, Y'); ?></span>
                </div>
            </div>
        </div>
    </footer>

    <!-- JavaScript -->
    <script>
        // Character counter for description
        const descTextarea = document.getElementById('position_description');
        const descCharCount = document.getElementById('descCharCount');
        
        if (descTextarea && descCharCount) {
            descTextarea.addEventListener('input', function() {
                const length = this.value.length;
                descCharCount.textContent = length;
                
                // Change color when approaching limit
                if (length > 200) {
                    descCharCount.style.color = '#e74c3c';
                } else if (length > 150) {
                    descCharCount.style.color = '#f39c12';
                } else {
                    descCharCount.style.color = '#27ae60';
                }
            });
            
            // Initial count
            descCharCount.textContent = descTextarea.value.length;
        }

        // Character counter for position name
        const nameInput = document.getElementById('position_name');
        if (nameInput) {
            nameInput.addEventListener('input', function() {
                const length = this.value.length;
                if (length > 80) {
                    this.style.borderColor = '#f39c12';
                } else if (length > 95) {
                    this.style.borderColor = '#e74c3c';
                } else {
                    this.style.borderColor = '';
                }
            });
        }

        // Form validation
        document.getElementById('positionForm').addEventListener('submit', function(e) {
            const positionName = document.getElementById('position_name').value.trim();
            const positionDesc = document.getElementById('position_description').value.trim();
            const maxVotes = document.getElementById('max_votes').value;
            
            let errors = [];
            
            if (!positionName) {
                errors.push('Position name is required');
            } else if (positionName.length > 100) {
                errors.push('Position name must be less than 100 characters');
            }
            
            if (!positionDesc) {
                errors.push('Position description is required');
            } else if (positionDesc.length > 255) {
                errors.push('Position description must be less than 255 characters');
            }
            
            if (!maxVotes || maxVotes < 1 || maxVotes > 10) {
                errors.push('Maximum votes must be between 1 and 10');
            }
            
            if (errors.length > 0) {
                e.preventDefault();
                alert('Please fix the following errors:\n\n• ' + errors.join('\n• '));
            }
        });

        // Reset form function
        function resetForm() {
            document.getElementById('positionForm').reset();
            document.getElementById('descCharCount').textContent = '0';
            
            // Hide success card
            const successCard = document.querySelector('.success-card');
            if (successCard) {
                successCard.style.display = 'none';
            }
            
            // Scroll to form
            document.querySelector('.form-card').scrollIntoView({ behavior: 'smooth' });
        }

        // Confirm delete
        function confirmDelete(positionName) {
            return confirm(`Are you sure you want to delete the position "${positionName}"?\n\nNote: This action cannot be undone and will remove all associated candidates and votes.`);
        }

        // Auto-suggest descriptions based on position name
        document.getElementById('position_name').addEventListener('blur', function() {
            const positionName = this.value.toLowerCase();
            const descriptionTextarea = document.getElementById('position_description');
            
            if (positionName && descriptionTextarea && !descriptionTextarea.value.trim()) {
                const suggestions = {
                    'president': 'Head of the Student Union. Responsible for overseeing all union activities, representing students, and chairing meetings.',
                    'vice president': 'Assists the President and assumes responsibilities in their absence. Oversees specific committees and initiatives.',
                    'secretary': 'Handles documentation, meeting minutes, and official correspondence. Maintains union records and communications.',
                    'treasurer': 'Manages union finances, budgets, and financial reporting. Oversees fundraising and expenditure approvals.',
                    'public relations': 'Handles communication with students, media, and external organizations. Manages union marketing and events.',
                    'academic affairs': 'Represents student academic interests. Works with faculty on curriculum and academic policy matters.',
                    'social affairs': 'Organizes social events, activities, and student engagement initiatives. Builds community spirit.',
                    'sports': 'Oversees sports activities, teams, and athletic events. Promotes physical wellness among students.',
                    'welfare': 'Addresses student welfare issues, accommodation concerns, and support services. Advocates for student well-being.'
                };
                
                for (const [key, value] of Object.entries(suggestions)) {
                    if (positionName.includes(key)) {
                        descriptionTextarea.value = value;
                        descCharCount.textContent = value.length;
                        break;
                    }
                }
            }
        });

        // Validate max votes
        document.getElementById('max_votes').addEventListener('change', function() {
            let value = parseInt(this.value);
            if (value < 1) {
                this.value = 1;
            } else if (value > 10) {
                this.value = 10;
            }
        });

        // Toggle active status explanation
        const isActiveCheckbox = document.getElementById('is_active');
        if (isActiveCheckbox) {
            isActiveCheckbox.addEventListener('change', function() {
                const statusText = this.checked ? 'Active positions appear in voting ballots and can accept candidates.' : 'Inactive positions are hidden from voting and cannot accept new candidates.';
                alert(statusText);
            });
        }

        // Print page
        function printPage() {
            window.print();
        }

        // Filter positions by status
        function filterPositions(status) {
            const positionItems = document.querySelectorAll('.position-item');
            
            positionItems.forEach(item => {
                if (status === 'all') {
                    item.style.display = 'block';
                } else if (status === 'active' && item.classList.contains('active')) {
                    item.style.display = 'block';
                } else if (status === 'inactive' && item.classList.contains('inactive')) {
                    item.style.display = 'block';
                } else {
                    item.style.display = 'none';
                }
            });
        }
    </script>
</body>
</html>