CREATE DATABASE auto_assist;
USE auto_assist;

CREATE TABLE users (
    user_id INT AUTO_INCREMENT PRIMARY KEY,
    user_name VARCHAR(50) NOT NULL,
    user_password VARCHAR(255) NOT NULL,
    user_email VARCHAR(50) NOT NULL UNIQUE,
    user_date_joined DATETIME DEFAULT CURRENT_TIMESTAMP,
    user_dob DATE,
    user_phone VARCHAR(20)
);

CREATE TABLE role(
    role_id INT AUTO_INCREMENT PRIMARY KEY,
    role_name VARCHAR(20) NOT NULL UNIQUE
);

INSERT INTO role (role_name) VALUES
('Rider'),
('Mechanic'),
('Admin');

CREATE TABLE role_assignment(
    role_assignment_id INT AUTO_INCREMENT PRIMARY KEY,
    role_assignment_user_id INT NOT NULL,
    role_assignment_role_id INT NOT NULL,
    FOREIGN KEY (role_assignment_user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    FOREIGN KEY (role_assignment_role_id) REFERENCES role(role_id) ON DELETE CASCADE
);

CREATE TABLE location (
    location_id INT AUTO_INCREMENT PRIMARY KEY,
    location_user_id INT NOT NULL,
    location_name VARCHAR(50),
    location_latitude VARCHAR(50),
    location_longitude VARCHAR(50),
    FOREIGN KEY (location_user_id) REFERENCES users(user_id) ON DELETE CASCADE
);

CREATE TABLE vehicles (
    vehicle_id INT AUTO_INCREMENT PRIMARY KEY,
    vehicle_user_id INT NOT NULL,
    vehicle_model VARCHAR(100) NOT NULL,
    vehicle_year INT NOT NULL,
    vehicle_license_plate VARCHAR(20) NOT NULL UNIQUE,
    vehicle_color VARCHAR(30),
    vehicle_vin VARCHAR(50),
    vehicle_created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (vehicle_user_id) REFERENCES users(user_id) ON DELETE CASCADE
);

CREATE TABLE services (
    service_id INT AUTO_INCREMENT PRIMARY KEY,
    service_name VARCHAR(100) NOT NULL,
    service_description TEXT,
    service_price DECIMAL(10,2) NOT NULL,
    service_duration INT NOT NULL,
    service_active BOOLEAN DEFAULT TRUE,
    service_created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

INSERT INTO services 
(service_name, service_description, service_price, service_duration, service_active) VALUES
('Oil & Filter Change', 'Replace engine oil and filter.', 2500.00, 45, TRUE),
('Full Service Maintenance', 'General full service.', 7500.00, 120, TRUE),
('Engine Diagnostic Scan', 'Electronic diagnostic check.', 1500.00, 30, TRUE),
('Brake Pads Replacement', 'Replace front brake pads.', 4500.00, 90, TRUE),
('Wheel Alignment', 'Four-wheel alignment.', 2500.00, 40, TRUE),
('Tire Replacement', 'Fit and balance tire.', 500.00, 20, TRUE),
('Battery Replacement', 'Battery installation labor.', 800.00, 20, TRUE),
('Car Wash & Detailing', 'Exterior + interior cleaning.', 1000.00, 60, TRUE),
('Suspension Inspection', 'Check suspension system.', 3000.00, 90, TRUE),
('Air Conditioning Service', 'AC refrigerant check.', 3500.00, 60, TRUE);

CREATE TABLE appointments (
    appointment_id INT AUTO_INCREMENT PRIMARY KEY,
    appointment_user_id INT NOT NULL,
    appointment_mechanic_id INT NULL,
    appointment_vehicle_id INT NOT NULL,
    appointment_service_id INT NOT NULL,
    appointment_date DATETIME NOT NULL,
    appointment_status ENUM(
        'pending',
        'confirmed',
        'in_progress',
        'completed',
        'cancelled',
        'cancelled_by_mechanic'
    ) DEFAULT 'pending',
    appointment_notes TEXT NULL,
    appointment_location_name VARCHAR(100) NULL,
    appointment_latitude VARCHAR(50) NULL,
    appointment_longitude VARCHAR(50) NULL,
    appointment_accepted_at TIMESTAMP NULL,
    appointment_cancellation_reason TEXT NULL,
    appointment_cancelled_at TIMESTAMP NULL,
    appointment_completed_at TIMESTAMP NULL,
    appointment_estimated_duration INT NULL,
    appointment_actual_duration INT NULL,
    appointment_created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (appointment_user_id) REFERENCES users(user_id),
    FOREIGN KEY (appointment_mechanic_id) REFERENCES users(user_id),
    FOREIGN KEY (appointment_vehicle_id) REFERENCES vehicles(vehicle_id),
    FOREIGN KEY (appointment_service_id) REFERENCES services(service_id)
);

CREATE TABLE mechanic_profiles (
    profile_id INT AUTO_INCREMENT PRIMARY KEY,
    profile_user_id INT NOT NULL UNIQUE,
    profile_bio TEXT,
    profile_experience_years INT DEFAULT 0,
    profile_specialization VARCHAR(255),
    profile_hourly_rate DECIMAL(10,2) DEFAULT 0,
    profile_rating DECIMAL(3,2) DEFAULT 0,
    profile_total_jobs INT DEFAULT 0,
    profile_is_available BOOLEAN DEFAULT TRUE,
    profile_created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    profile_updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (profile_user_id) REFERENCES users(user_id) ON DELETE CASCADE
);

CREATE TABLE mechanic_skills (
    skill_id INT AUTO_INCREMENT PRIMARY KEY,
    skill_user_id INT NOT NULL,
    skill_service_id INT NOT NULL,
    skill_experience_level ENUM('beginner', 'intermediate', 'expert') DEFAULT 'intermediate',
    skill_created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (skill_user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    FOREIGN KEY (skill_service_id) REFERENCES services(service_id) ON DELETE CASCADE,
    UNIQUE KEY unique_mechanic_skill (skill_user_id, skill_service_id)
);

CREATE TABLE mechanic_availability (
    availability_id INT AUTO_INCREMENT PRIMARY KEY,
    availability_user_id INT NOT NULL,
    availability_day ENUM('monday','tuesday','wednesday','thursday','friday','saturday','sunday') NOT NULL,
    availability_start_time TIME NOT NULL,
    availability_end_time TIME NOT NULL,
    availability_is_active BOOLEAN DEFAULT TRUE,
    FOREIGN KEY (availability_user_id) REFERENCES users(user_id) ON DELETE CASCADE
);

CREATE TABLE job_reviews (
    review_id INT AUTO_INCREMENT PRIMARY KEY,
    review_appointment_id INT NOT NULL UNIQUE,
    review_rating INT NOT NULL CHECK (review_rating BETWEEN 1 AND 5),
    review_comment TEXT,
    review_created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (review_appointment_id) REFERENCES appointments(appointment_id) ON DELETE CASCADE
);
