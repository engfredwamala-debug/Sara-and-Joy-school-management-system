-- Sara and Joy Schools Management System Database Schema
-- Created for PHP/XAMPP implementation

-- Create database
CREATE DATABASE IF NOT EXISTS sara_joy_schools;
USE sara_joy_schools;

-- Branches table
CREATE TABLE branches (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL UNIQUE,
    address TEXT,
    phone VARCHAR(20),
    email VARCHAR(100),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Insert default branches
INSERT INTO branches (name, address, phone, email) VALUES
('Paradise Campus', 'Paradise Campus Address', '000-0000-001', 'paradise@sarajoyschools.edu'),
('Signature Campus', 'Signature Campus Address', '000-0000-002', 'signature@sarajoyschools.edu'),
('Kinder Craze Campus', 'Kinder Craze Campus Address', '000-0000-003', 'kindercraze@sarajoyschools.edu');

-- Users table
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    email VARCHAR(100) NOT NULL UNIQUE,
    phone VARCHAR(20),
    address TEXT NULL,
    password_hash VARCHAR(255) NOT NULL,
    full_name VARCHAR(100) NOT NULL,
    role ENUM('director', 'admin', 'bursar', 'teacher') NOT NULL,
    branch_id INT NULL,
    is_global_bursar BOOLEAN DEFAULT FALSE,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE SET NULL
);

-- Students table
CREATE TABLE students (
    id INT AUTO_INCREMENT PRIMARY KEY,
    admission_number VARCHAR(20) NOT NULL UNIQUE,
    full_name VARCHAR(100) NOT NULL,
    other_names VARCHAR(100),
    date_of_birth DATE,
    gender ENUM('male', 'female', 'other'),
    address TEXT,
    parent_name VARCHAR(100),
    parent_phone VARCHAR(20),
    parent_email VARCHAR(100),
    parent_occupation VARCHAR(100),
    mother_name VARCHAR(100),
    mother_phone VARCHAR(20),
    mother_occupation VARCHAR(100),
    emergency_contact VARCHAR(100),
    emergency_contact_phone VARCHAR(20),
    emergency_contact_relationship VARCHAR(100),
    introduced_by_someone ENUM('yes','no') DEFAULT 'no',
    introducer_name VARCHAR(100),
    introducer_contact VARCHAR(100),
    religion VARCHAR(50),
    religion_other VARCHAR(100),
    branch_id INT NOT NULL,
    class VARCHAR(50),
    section VARCHAR(10),
    admission_date DATE,
    health_problems_details TEXT,
    additional_details TEXT,
    school_relatives TEXT,
    place_of_residence VARCHAR(150),
    tribe_nationality VARCHAR(100),
    former_school VARCHAR(150),
    student_type ENUM('day','boarding') NOT NULL DEFAULT 'day',
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE RESTRICT
);

-- Academic records table
CREATE TABLE academic_records (
    id INT AUTO_INCREMENT PRIMARY KEY,
    student_id INT NOT NULL,
    teacher_id INT NOT NULL,
    subject VARCHAR(100) NOT NULL,
    term VARCHAR(20) NOT NULL,
    academic_year VARCHAR(20) NOT NULL,
    assessment_type ENUM('test', 'exam', 'assignment', 'project') NOT NULL,
    score DECIMAL(5,2) NOT NULL,
    max_score DECIMAL(5,2) NOT NULL,
    grade VARCHAR(5),
    remarks TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
    FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Financial records table
CREATE TABLE financial_records (
    id INT AUTO_INCREMENT PRIMARY KEY,
    student_id INT NOT NULL,
    bursar_id INT NOT NULL,
    transaction_type ENUM('fee_payment', 'fine', 'refund', 'other') NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    description TEXT,
    payment_method VARCHAR(50),
    transaction_date DATE NOT NULL,
    term VARCHAR(20),
    academic_year VARCHAR(20),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
    FOREIGN KEY (bursar_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Fee structure table
CREATE TABLE fee_structure (
    id INT AUTO_INCREMENT PRIMARY KEY,
    branch_id INT NOT NULL,
    class VARCHAR(50) NOT NULL,
    fee_type VARCHAR(100) NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    term VARCHAR(20),
    academic_year VARCHAR(20),
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE CASCADE
);

-- Create default Director user
INSERT INTO users (username, email, password_hash, full_name, role, branch_id) VALUES
('director', 'director@sarajoyschools.edu', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'System Director', 'director', NULL);

-- Create indexes for better performance
CREATE INDEX idx_users_role ON users(role);
CREATE INDEX idx_users_branch ON users(branch_id);
CREATE INDEX idx_students_branch ON students(branch_id);
CREATE INDEX idx_academic_student ON academic_records(student_id);
CREATE INDEX idx_academic_teacher ON academic_records(teacher_id);
CREATE INDEX idx_financial_student ON financial_records(student_id);
CREATE INDEX idx_financial_bursar ON financial_records(bursar_id);

-- Classes structure table
CREATE TABLE IF NOT EXISTS classes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    branch_id INT NOT NULL,
    class_name VARCHAR(100) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_branch_class (branch_id, class_name),
    FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE CASCADE
);

-- Insert default classes for branches
INSERT INTO classes (branch_id, class_name) VALUES
-- Paradise Campus Classes
(1, 'Kinder One'),
(1, 'Kinder Two'),
(1, 'Kinder Three'),
(1, 'Primary One'),
(1, 'Primary Two'),
(1, 'Primary Three'),
(1, 'Primary Four'),
(1, 'Primary Five'),
(1, 'Primary Six'),
(1, 'Primary Seven'),
-- Signature Campus Classes
(2, 'Primary One'),
(2, 'Primary Two'),
(2, 'Primary Three'),
(2, 'Primary Four'),
(2, 'Primary Five'),
(2, 'Primary Six'),
(2, 'Primary Seven'),
-- Kinder Craze Campus Classes
(3, 'Kinder One'),
(3, 'Kinder Two'),
(3, 'Kinder Three');

CREATE INDEX idx_classes_branch ON classes(branch_id);
