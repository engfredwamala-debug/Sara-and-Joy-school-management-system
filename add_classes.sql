-- Add classes for Kinder Craze and Signature Campus branches
-- This script inserts sample students with the appropriate classes for each branch

USE sara_joy_schools;

-- Insert sample students for Kinder Craze Campus with Kinder One, Kinder Two, Kinder Three
INSERT INTO students (admission_number, full_name, date_of_birth, gender, branch_id, class, admission_date) VALUES
('K001', 'Sample Student K1', '2018-03-15', 'female', 3, 'Kinder One', '2024-01-15'),
('K002', 'Sample Student K2', '2017-06-20', 'male', 3, 'Kinder Two', '2024-01-15'),
('K003', 'Sample Student K3', '2016-09-10', 'female', 3, 'Kinder Three', '2024-01-15');

-- Insert sample students for Signature Campus with Primary One through Primary Seven
INSERT INTO students (admission_number, full_name, date_of_birth, gender, branch_id, class, admission_date) VALUES
('S001', 'Sample Student P1', '2017-04-12', 'male', 2, 'Primary One', '2024-01-15'),
('S002', 'Sample Student P2', '2016-07-18', 'female', 2, 'Primary Two', '2024-01-15'),
('S003', 'Sample Student P3', '2015-10-22', 'male', 2, 'Primary Three', '2024-01-15'),
('S004', 'Sample Student P4', '2014-01-30', 'female', 2, 'Primary Four', '2024-01-15'),
('S005', 'Sample Student P5', '2013-05-14', 'male', 2, 'Primary Five', '2024-01-15'),
('S006', 'Sample Student P6', '2012-08-25', 'female', 2, 'Primary Six', '2024-01-15'),
('S007', 'Sample Student P7', '2011-11-08', 'male', 2, 'Primary Seven', '2024-01-15');

-- Alternative approach: Create a classes table for better management
-- Uncomment and run if you want a separate classes table

/*
CREATE TABLE classes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    branch_id INT NOT NULL,
    class_name VARCHAR(50) NOT NULL,
    class_level VARCHAR(20),
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE CASCADE,
    UNIQUE KEY unique_branch_class (branch_id, class_name)
);

-- Insert classes for Kinder Craze Campus (branch_id = 3)
INSERT INTO classes (branch_id, class_name, class_level) VALUES
(3, 'Kinder One', 'Kindergarten'),
(3, 'Kinder Two', 'Kindergarten'),
(3, 'Kinder Three', 'Kindergarten');

-- Insert classes for Signature Campus (branch_id = 2)
INSERT INTO classes (branch_id, class_name, class_level) VALUES
(2, 'Primary One', 'Primary'),
(2, 'Primary Two', 'Primary'),
(2, 'Primary Three', 'Primary'),
(2, 'Primary Four', 'Primary'),
(2, 'Primary Five', 'Primary'),
(2, 'Primary Six', 'Primary'),
(2, 'Primary Seven', 'Primary');
*/
