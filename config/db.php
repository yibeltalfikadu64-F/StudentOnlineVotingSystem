<?php
// db.php - Database Configuration File

/**
 * Database Configuration
 */
define('DB_HOST', 'localhost');
define('DB_USER', 'root');          // Change this to your MySQL username
define('DB_PASS', '');              // Change this to your MySQL password
define('DB_NAME', 'student_union_voting');

/**
 * Error Reporting Configuration
 */
define('DISPLAY_ERRORS', true);     // Set to false in production
define('LOG_ERRORS', true);         // Set to true to log errors

/**
 * Application Constants
 */
define('APP_NAME', 'Student Union Voting System');
define('APP_VERSION', '1.0.0');
define('APP_URL', 'http://localhost/student_voting'); // Change this to your actual URL
define('MAX_LOGIN_ATTEMPTS', 5);    // Maximum failed login attempts
define('SESSION_TIMEOUT', 1800);    // Session timeout in seconds (30 minutes)
define('VOTE_TIMEOUT', 1800);       // Vote session timeout (30 minutes)

/**
 * Security Settings
 */
define('PASSWORD_MIN_LENGTH', 8);
define('REQUIRE_PASSWORD_COMPLEXITY', true);
define('ALLOWED_FILE_TYPES', ['jpg', 'jpeg', 'png', 'gif']);
define('MAX_FILE_SIZE', 2097152);   // 2MB in bytes

/**
 * Email Configuration (for future enhancements)
 */
define('SMTP_HOST', 'smtp.gmail.com');      // Change as needed
define('SMTP_PORT', 587);                   // Change as needed
define('SMTP_USER', 'your-email@gmail.com'); // Change as needed
define('SMTP_PASS', 'your-password');       // Change as needed
define('ADMIN_EMAIL', 'admin@studentunion.edu');

/**
 * Database Connection Class
 */
class Database {
    private $host;
    private $user;
    private $pass;
    private $dbname;
    private $connection;
    private static $instance = null;
    
    /**
     * Private constructor to prevent direct object creation
     */
    private function __construct() {
        $this->host = DB_HOST;
        $this->user = DB_USER;
        $this->pass = DB_PASS;
        $this->dbname = DB_NAME;
        $this->connect();
    }
    
    /**
     * Get the singleton instance
     */
    public static function getInstance() {
        if (self::$instance == null) {
            self::$instance = new Database();
        }
        return self::$instance;
    }
    
    /**
     * Establish database connection
     */
    private function connect() {
        try {
            $this->connection = new mysqli($this->host, $this->user, $this->pass, $this->dbname);
            
            if ($this->connection->connect_error) {
                throw new Exception("Connection failed: " . $this->connection->connect_error);
            }
            
            // Set character set to UTF-8
            $this->connection->set_charset("utf8mb4");
            
            // Set timezone to UTC
            $this->connection->query("SET time_zone = '+00:00'");
            
        } catch (Exception $e) {
            $this->logError("Database Connection Error: " . $e->getMessage());
            
            // Display error if enabled
            if (DISPLAY_ERRORS) {
                die("Database connection error. Please try again later.");
            } else {
                die("System maintenance in progress. Please try again later.");
            }
        }
    }
    
    /**
     * Get the database connection
     */
    public function getConnection() {
        // Reconnect if connection is lost
        if (!$this->connection || !$this->connection->ping()) {
            $this->connect();
        }
        return $this->connection;
    }
    
    /**
     * Execute a query with parameters
     */
    public function query($sql, $params = [], $types = "") {
        $conn = $this->getConnection();
        
        // Prepare statement
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            $this->logError("Prepare failed: " . $conn->error . " | SQL: " . $sql);
            return false;
        }
        
        // Bind parameters if provided
        if (!empty($params)) {
            // If types not provided, auto-detect types
            if (empty($types)) {
                $types = $this->detectParamTypes($params);
            }
            
            $bind_params = array_merge([$types], $params);
            $refs = array();
            
            foreach ($bind_params as $key => $value) {
                $refs[$key] = &$bind_params[$key];
            }
            
            call_user_func_array([$stmt, 'bind_param'], $refs);
        }
        
        // Execute statement
        if (!$stmt->execute()) {
            $this->logError("Execute failed: " . $stmt->error . " | SQL: " . $sql);
            $stmt->close();
            return false;
        }
        
        // Get result
        $result = $stmt->get_result();
        
        // For SELECT queries, fetch all rows
        if (strpos(strtoupper($sql), 'SELECT') === 0) {
            $data = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
            $stmt->close();
            return $data;
        }
        
        // For INSERT, UPDATE, DELETE queries
        $affected_rows = $stmt->affected_rows;
        $insert_id = $stmt->insert_id;
        $stmt->close();
        
        return [
            'affected_rows' => $affected_rows,
            'insert_id' => $insert_id
        ];
    }
    
    /**
     * Execute a simple query without parameters
     */
    public function execute($sql) {
        $conn = $this->getConnection();
        
        if ($conn->multi_query($sql)) {
            do {
                if ($result = $conn->store_result()) {
                    $result->free();
                }
            } while ($conn->more_results() && $conn->next_result());
        }
        
        return !$conn->errno;
    }
    
    /**
     * Begin a transaction
     */
    public function beginTransaction() {
        $conn = $this->getConnection();
        return $conn->begin_transaction();
    }
    
    /**
     * Commit a transaction
     */
    public function commit() {
        $conn = $this->getConnection();
        return $conn->commit();
    }
    
    /**
     * Rollback a transaction
     */
    public function rollback() {
        $conn = $this->getConnection();
        return $conn->rollback();
    }
    
    /**
     * Escape string for safe SQL usage
     */
    public function escape($string) {
        $conn = $this->getConnection();
        return $conn->real_escape_string($string);
    }
    
    /**
     * Get last inserted ID
     */
    public function getLastInsertId() {
        $conn = $this->getConnection();
        return $conn->insert_id;
    }
    
    /**
     * Get number of affected rows
     */
    public function getAffectedRows() {
        $conn = $this->getConnection();
        return $conn->affected_rows;
    }
    
    /**
     * Check if table exists
     */
    public function tableExists($tableName) {
        $sql = "SHOW TABLES LIKE ?";
        $result = $this->query($sql, [$tableName], "s");
        return !empty($result);
    }
    
    /**
     * Get database schema information
     */
    public function getSchema($tableName = null) {
        if ($tableName) {
            $sql = "DESCRIBE " . $this->escape($tableName);
            return $this->query($sql);
        }
        
        // Get all tables
        $sql = "SHOW TABLES";
        $tables = $this->query($sql);
        
        $schema = [];
        foreach ($tables as $table) {
            $tableName = array_values($table)[0];
            $schema[$tableName] = $this->query("DESCRIBE " . $this->escape($tableName));
        }
        
        return $schema;
    }
    
    /**
     * Backup database
     */
    public function backup($backupPath = null) {
        if (!$backupPath) {
            $backupPath = __DIR__ . '/backups/backup_' . date('Y-m-d_H-i-s') . '.sql';
        }
        
        // Ensure backup directory exists
        $backupDir = dirname($backupPath);
        if (!is_dir($backupDir)) {
            mkdir($backupDir, 0755, true);
        }
        
        // Get all table names
        $tables = array_column($this->query("SHOW TABLES"), array_keys($this->query("SHOW TABLES")[0])[0]);
        
        $backupContent = "";
        $backupContent .= "-- Database Backup\n";
        $backupContent .= "-- Generated: " . date('Y-m-d H:i:s') . "\n";
        $backupContent .= "-- Database: " . DB_NAME . "\n\n";
        
        foreach ($tables as $table) {
            // Drop table if exists
            $backupContent .= "DROP TABLE IF EXISTS `$table`;\n\n";
            
            // Get table creation SQL
            $createTable = $this->query("SHOW CREATE TABLE `$table`");
            $backupContent .= $createTable[0]['Create Table'] . ";\n\n";
            
            // Get table data
            $rows = $this->query("SELECT * FROM `$table`");
            
            if (!empty($rows)) {
                $columns = array_keys($rows[0]);
                $backupContent .= "INSERT INTO `$table` (`" . implode('`, `', $columns) . "`) VALUES\n";
                
                $rowValues = [];
                foreach ($rows as $row) {
                    $values = array_map(function($value) {
                        if (is_null($value)) {
                            return 'NULL';
                        } else {
                            return "'" . $this->escape($value) . "'";
                        }
                    }, array_values($row));
                    
                    $rowValues[] = "(" . implode(', ', $values) . ")";
                }
                
                $backupContent .= implode(",\n", $rowValues) . ";\n\n";
            }
        }
        
        // Write to file
        if (file_put_contents($backupPath, $backupContent)) {
            return $backupPath;
        }
        
        return false;
    }
    
    /**
     * Auto-detect parameter types
     */
    private function detectParamTypes($params) {
        $types = '';
        foreach ($params as $param) {
            if (is_int($param)) {
                $types .= 'i'; // integer
            } elseif (is_float($param)) {
                $types .= 'd'; // double
            } elseif (is_string($param)) {
                $types .= 's'; // string
            } else {
                $types .= 'b'; // blob
            }
        }
        return $types;
    }
    
    /**
     * Log errors to file
     */
    private function logError($message) {
        if (LOG_ERRORS) {
            $logDir = __DIR__ . '/logs';
            if (!is_dir($logDir)) {
                mkdir($logDir, 0755, true);
            }
            
            $logFile = $logDir . '/error_' . date('Y-m-d') . '.log';
            $logMessage = date('Y-m-d H:i:s') . " - " . $message . "\n";
            file_put_contents($logFile, $logMessage, FILE_APPEND);
        }
    }
    
    /**
     * Prevent cloning
     */
    private function __clone() {}
    
    /**
     * Prevent unserialization
     */
    public function __wakeup() {
        throw new Exception("Cannot unserialize a singleton.");
    }
    
    /**
     * Destructor - close connection
     */
    public function __destruct() {
        if ($this->connection) {
            $this->connection->close();
        }
    }
}

/**
 * Database helper functions
 */

/**
 * Get database connection instance
 */
function getDB() {
    return Database::getInstance()->getConnection();
}

/**
 * Execute a query and return results
 */
function dbQuery($sql, $params = [], $types = "") {
    return Database::getInstance()->query($sql, $params, $types);
}

/**
 * Execute a simple SQL command
 */
function dbExecute($sql) {
    return Database::getInstance()->execute($sql);
}

/**
 * Begin transaction
 */
function dbBeginTransaction() {
    return Database::getInstance()->beginTransaction();
}

/**
 * Commit transaction
 */
function dbCommit() {
    return Database::getInstance()->commit();
}

/**
 * Rollback transaction
 */
function dbRollback() {
    return Database::getInstance()->rollback();
}

/**
 * Escape string for SQL
 */
function dbEscape($string) {
    return Database::getInstance()->escape($string);
}

/**
 * Get last inserted ID
 */
function dbLastInsertId() {
    return Database::getInstance()->getLastInsertId();
}

/**
 * Check if student exists
 */
function studentExists($student_number) {
    $sql = "SELECT COUNT(*) as count FROM students WHERE student_number = ?";
    $result = dbQuery($sql, [$student_number], "s");
    return !empty($result) && $result[0]['count'] > 0;
}

/**
 * Check if admin exists
 */
function adminExists($username) {
    $sql = "SELECT COUNT(*) as count FROM admins WHERE username = ?";
    $result = dbQuery($sql, [$username], "s");
    return !empty($result) && $result[0]['count'] > 0;
}

/**
 * Verify student login
 */
function verifyStudentLogin($student_number, $password) {
    $sql = "SELECT * FROM students WHERE student_number = ?";
    $result = dbQuery($sql, [$student_number], "s");
    
    if (empty($result)) {
        return false;
    }
    
    $student = $result[0];
    
    // For now, using direct comparison since sample data has plain passwords
    // In production, use: return password_verify($password, $student['password']);
    return $password === $student['password'];
}

/**
 * Verify admin login
 */
function verifyAdminLogin($username, $password) {
    $sql = "SELECT * FROM admins WHERE username = ?";
    $result = dbQuery($sql, [$username], "s");
    
    if (empty($result)) {
        return false;
    }
    
    $admin = $result[0];
    
    // For now, using direct comparison since sample data has plain passwords
    // In production, use: return password_verify($password, $admin['password']);
    return $password === $admin['password'];
}

/**
 * Check if student has voted
 */
function hasStudentVoted($student_number) {
    $sql = "SELECT has_voted FROM students WHERE student_number = ?";
    $result = dbQuery($sql, [$student_number], "s");
    
    if (empty($result)) {
        return false;
    }
    
    return (bool)$result[0]['has_voted'];
}

/**
 * Get student votes
 */
function getStudentVotes($student_number) {
    $sql = "SELECT v.*, p.position_name, c.candidate_id, s.user_name as candidate_name 
            FROM votes v 
            JOIN positions p ON v.position_id = p.position_id 
            JOIN candidates c ON v.candidate_id = c.candidate_id 
            JOIN students s ON c.student_number = s.student_number 
            WHERE v.student_number = ? 
            ORDER BY p.position_id";
    
    return dbQuery($sql, [$student_number], "s");
}

/**
 * Get election results
 */
function getElectionResults() {
    $sql = "SELECT 
                p.position_id,
                p.position_name,
                c.candidate_id,
                s.user_name as candidate_name,
                s.department,
                s.year_level,
                COUNT(v.vote_id) as vote_count
            FROM positions p
            LEFT JOIN candidates c ON p.position_id = c.position_id
            LEFT JOIN students s ON c.student_number = s.student_number
            LEFT JOIN votes v ON c.candidate_id = v.candidate_id
            WHERE p.is_active = TRUE
            GROUP BY p.position_id, c.candidate_id
            ORDER BY p.position_id, vote_count DESC";
    
    return dbQuery($sql);
}

/**
 * Get voting statistics
 */
function getVotingStatistics() {
    $stats = [];
    
    // Total students
    $sql = "SELECT COUNT(*) as total FROM students";
    $result = dbQuery($sql);
    $stats['total_students'] = $result[0]['total'] ?? 0;
    
    // Students who voted
    $sql = "SELECT COUNT(DISTINCT student_number) as voted FROM votes";
    $result = dbQuery($sql);
    $stats['voted_students'] = $result[0]['voted'] ?? 0;
    
    // Voting percentage
    if ($stats['total_students'] > 0) {
        $stats['voting_percentage'] = round(($stats['voted_students'] / $stats['total_students']) * 100, 2);
    } else {
        $stats['voting_percentage'] = 0;
    }
    
    // Total positions
    $sql = "SELECT COUNT(*) as total FROM positions WHERE is_active = TRUE";
    $result = dbQuery($sql);
    $stats['total_positions'] = $result[0]['total'] ?? 0;
    
    // Total candidates
    $sql = "SELECT COUNT(*) as total FROM candidates";
    $result = dbQuery($sql);
    $stats['total_candidates'] = $result[0]['total'] ?? 0;
    
    // Total votes cast
    $sql = "SELECT COUNT(*) as total FROM votes";
    $result = dbQuery($sql);
    $stats['total_votes'] = $result[0]['total'] ?? 0;
    
    return $stats;
}

/**
 * Initialize database if not exists
 */
function initializeDatabase() {
    $db = Database::getInstance();
    
    // Check if database exists
    $sql = "SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = ?";
    $result = $db->query($sql, [DB_NAME], "s");
    
    if (empty($result)) {
        // Create database
        $db->execute("CREATE DATABASE IF NOT EXISTS " . DB_NAME);
        $db->execute("USE " . DB_NAME);
        
        // Create tables
        $tables_sql = file_get_contents(__DIR__ . '/../sql/schema.sql');
        if ($tables_sql) {
            $db->execute($tables_sql);
        }
        
        return true;
    }
    
    return false;
}

/**
 * Test database connection
 */
function testDatabaseConnection() {
    try {
        $db = Database::getInstance();
        $conn = $db->getConnection();
        
        if ($conn->ping()) {
            return [
                'status' => 'success',
                'message' => 'Database connection successful',
                'host' => DB_HOST,
                'database' => DB_NAME,
                'version' => $conn->server_version
            ];
        } else {
            return [
                'status' => 'error',
                'message' => 'Database connection failed'
            ];
        }
    } catch (Exception $e) {
        return [
            'status' => 'error',
            'message' => $e->getMessage()
        ];
    }
}

// Initialize database on include (optional)
// initializeDatabase();

// Test connection on development
if (DISPLAY_ERRORS) {
    // testDatabaseConnection();
}