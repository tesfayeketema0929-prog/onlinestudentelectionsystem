-- Database schema for University E-Voting System

CREATE DATABASE IF NOT EXISTS evote_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE evote_db;

-- Admins table
CREATE TABLE IF NOT EXISTS admins (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    must_change_password TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Seed default admin (username: admin, password: admin123)
INSERT INTO admins (username, password_hash, must_change_password)
VALUES (
    'admin',
    -- password: admin123
    '$2y$10$XmRL6d6n7HhCqTg4A7O6ieVwMsXvypZxqFvIjf7H1eJ2f8AD3qT5K',
    1
)
ON DUPLICATE KEY UPDATE username = username;

-- Voters table
CREATE TABLE IF NOT EXISTS voters (
    id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(150) NOT NULL,
    student_id VARCHAR(20) NOT NULL UNIQUE,
    email VARCHAR(190) NULL,
    has_voted TINYINT(1) NOT NULL DEFAULT 0
);

-- Candidates table
CREATE TABLE IF NOT EXISTS candidates (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    position VARCHAR(100) NOT NULL,
    photo_path VARCHAR(255) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Votes table
CREATE TABLE IF NOT EXISTS votes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    voter_id INT NOT NULL,
    candidate_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_votes_voter FOREIGN KEY (voter_id) REFERENCES voters(id) ON DELETE CASCADE,
    CONSTRAINT fk_votes_candidate FOREIGN KEY (candidate_id) REFERENCES candidates(id) ON DELETE CASCADE
);

-- Voting time window (single row table)
CREATE TABLE IF NOT EXISTS vote_time (
    id INT PRIMARY KEY DEFAULT 1,
    start_time DATETIME NULL,
    end_time DATETIME NULL,
    ranking_limit INT NOT NULL DEFAULT 3
);

INSERT INTO vote_time (id, start_time, end_time)
VALUES (1, NULL, NULL)
ON DUPLICATE KEY UPDATE id = id;

CREATE TABLE IF NOT EXISTS voter_otps (
    voter_id INT PRIMARY KEY,
    otp_hash CHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_voter_otps_voter FOREIGN KEY (voter_id) REFERENCES voters(id) ON DELETE CASCADE
);

