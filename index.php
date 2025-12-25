<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Union Voting System</title>
    <link rel="stylesheet" href="style/index.css">
</head>
<body>
    <div class="container">
        <header>
            <h1>🏛️ Student Union Voting System</h1>
            <p>Cast your vote for the future leaders of our university</p>
        </header>
        
        <main class="main-content">
            <div class="welcome-section">
                <h2>Welcome to Student Union Elections</h2>
                <p>Participate in the democratic process and choose your representatives for a better campus experience.</p>
                
                <div class="options">
                    <div class="option-card">
                        <h3>Student Login</h3>
                        <p>Access your voting dashboard to cast your vote</p>
                        <a href="student/student_login.php" class="btn btn-primary">Login as Student</a>
                    </div>
                    
                    <div class="option-card">
                        <h3>Admin Login</h3>
                        <p>Manage elections, candidates, and view results</p>
                        <a href="admin/admin_login.php" class="btn btn-secondary">Login as Admin</a>
                    </div>
                </div>
            </div>
            
            <div class="features">
                <h2>Why Use Our System?</h2>
                <div class="feature-grid">
                    <div class="feature">
                        <h3>🔒 Secure Voting</h3>
                        <p>One student, one vote with secure authentication</p>
                    </div>
                    <div class="feature">
                        <h3>📊 Real-time Results</h3>
                        <p>View election results instantly after voting</p>
                    </div>
                    <div class="feature">
                        <h3>👥 Multiple Positions</h3>
                        <p>Vote for different student union positions</p>
                    </div>
                    <div class="feature">
                        <h3>📋 Candidate Profiles</h3>
                        <p>View candidate information and their manifestos</p>
                    </div>
                </div>
            </div>
        </main>
        
        <footer>
            <p>&copy; <?php echo date('Y'); ?> University Student Union. All rights reserved.</p>
            <p>Made with ❤️ for student democracy</p>
        </footer>
    </div>
</body>
</html>