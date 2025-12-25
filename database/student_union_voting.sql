-- =========================
-- 1. CREATE DATABASE
-- =========================
CREATE DATABASE IF NOT EXISTS student_union_voting;
USE student_union_voting;

-- =========================
-- 2. STUDENTS TABLE (First - no dependencies)
-- =========================
CREATE TABLE students (
    student_number VARCHAR(100) PRIMARY KEY,
    user_name VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL,
    department VARCHAR(100) NOT NULL,
    year_level VARCHAR(50) NOT NULL,
    password VARCHAR(255) NOT NULL,
    has_voted BOOLEAN DEFAULT FALSE
) ENGINE=InnoDB;

-- =========================
-- 3. ADMINS TABLE (Second - no dependencies)
-- =========================
CREATE TABLE admins (
    admin_id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    email VARCHAR(100) NOT NULL
) ENGINE=InnoDB;

-- =========================
-- 4. POSITIONS TABLE (Third - no dependencies)
-- =========================
CREATE TABLE positions (
    position_id INT AUTO_INCREMENT PRIMARY KEY,
    position_name VARCHAR(100) NOT NULL,
    position_description VARCHAR(255) NOT NULL,
    max_votes INT DEFAULT 1,
    is_active BOOLEAN DEFAULT TRUE
) ENGINE=InnoDB;

-- =========================
-- 5. CANDIDATES TABLE (Fourth - depends on students and positions)
-- =========================
CREATE TABLE candidates (
    candidate_id INT AUTO_INCREMENT PRIMARY KEY,
    student_number VARCHAR(100) NOT NULL,
    position_id INT NOT NULL,
    campaign_slogan VARCHAR(255),
    CONSTRAINT fk_candidate_student
        FOREIGN KEY (student_number)
        REFERENCES students(student_number)
        ON DELETE CASCADE,
    CONSTRAINT fk_candidate_position
        FOREIGN KEY (position_id)
        REFERENCES positions(position_id)
        ON DELETE CASCADE
) ENGINE=InnoDB;

-- =========================
-- 6. VOTES TABLE (Last - depends on all other tables)
-- =========================
CREATE TABLE votes (
    vote_id INT AUTO_INCREMENT PRIMARY KEY,
    student_number VARCHAR(100) NOT NULL,
    position_id INT NOT NULL,
    candidate_id INT NOT NULL,
    voted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (student_number, position_id),
    CONSTRAINT fk_vote_student
        FOREIGN KEY (student_number)
        REFERENCES students(student_number)
        ON DELETE CASCADE,
    CONSTRAINT fk_vote_position
        FOREIGN KEY (position_id)
        REFERENCES positions(position_id)
        ON DELETE CASCADE,
    CONSTRAINT fk_vote_candidate
        FOREIGN KEY (candidate_id)
        REFERENCES candidates(candidate_id)
        ON DELETE CASCADE
) ENGINE=InnoDB;

-- =========================
-- 7. DEFAULT ADMIN INSERT
-- =========================
INSERT INTO admins (username, password, email)
VALUES ('admin', '12345678', 'admin@gmail.com');

-- =========================
-- 8. SAMPLE STUDENTS INSERT
-- =========================
INSERT INTO students (student_number, user_name, email, department, year_level, password) VALUES
('INU1500', 'Gebre', 'gebre@gmail.com', 'IS', '3rd Year', '12345678'),
('INU1501', 'Yibeltal', 'yibeltal@gmail.com', 'IS', '3rd Year', '12345678'),
('INU1502', 'Abebe', 'abebe@gmail.com', 'IS', '4th Year', '12345678');

-- =========================
-- 9. SAMPLE POSITIONS INSERT
-- =========================
INSERT INTO positions (position_name, position_description, max_votes) VALUES
('President', 'Head of Student Union', 1),
('Vice President', 'Assists the President', 1),
('Secretary', 'Handles documentation', 1);

-- =========================
-- 10. SAMPLE CANDIDATES INSERT
-- =========================
INSERT INTO candidates (student_number, position_id, campaign_slogan) VALUES
('INU1500', 1, 'Unity and Progress'),
('INU1501', 1, 'Voice for All Students'),
('INU1502', 2, 'Supporting Student Initiatives');








