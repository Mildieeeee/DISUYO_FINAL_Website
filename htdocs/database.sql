-- WEGO Flight Booking System Database
-- Run this in phpMyAdmin or MySQL CLI

CREATE DATABASE IF NOT EXISTS DISUYO_WEGODB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE DISUYO_WEGODB;

-- Users table
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(100) NOT NULL,
    email VARCHAR(150) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    phone VARCHAR(20),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Admins table
CREATE TABLE IF NOT EXISTS admins (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    email VARCHAR(150),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Travel Providers table
CREATE TABLE IF NOT EXISTS providers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    company_name VARCHAR(150) NOT NULL,
    email VARCHAR(150) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    contact_person VARCHAR(100),
    phone VARCHAR(20),
    logo VARCHAR(255) DEFAULT NULL,
    status ENUM('active','inactive','pending') DEFAULT 'pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Airports table
CREATE TABLE IF NOT EXISTS airports (
    id INT AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(5) UNIQUE NOT NULL,
    name VARCHAR(200) NOT NULL,
    city VARCHAR(100) NOT NULL,
    country VARCHAR(100) NOT NULL
);

-- Flights table
CREATE TABLE IF NOT EXISTS flights (
    id INT AUTO_INCREMENT PRIMARY KEY,
    provider_id INT NOT NULL,
    flight_number VARCHAR(20) NOT NULL,
    origin_code VARCHAR(5) NOT NULL,
    destination_code VARCHAR(5) NOT NULL,
    departure_datetime DATETIME NOT NULL,
    arrival_datetime DATETIME NOT NULL,
    price_economy DECIMAL(10,2) NOT NULL,
    price_business DECIMAL(10,2),
    seats_economy INT NOT NULL DEFAULT 100,
    seats_business INT DEFAULT 20,
    seats_booked_economy INT DEFAULT 0,
    seats_booked_business INT DEFAULT 0,
    status ENUM('active','cancelled','completed','draft') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (provider_id) REFERENCES providers(id) ON DELETE CASCADE
);

-- Bookings table
CREATE TABLE IF NOT EXISTS bookings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    booking_ref VARCHAR(20) UNIQUE NOT NULL,
    user_id INT NOT NULL,
    flight_id INT NOT NULL,
    seat_class ENUM('economy','business') DEFAULT 'economy',
    passengers INT DEFAULT 1,
    total_price DECIMAL(10,2) NOT NULL,
    passenger_name VARCHAR(100) NOT NULL,
    passenger_email VARCHAR(150) NOT NULL,
    passenger_phone VARCHAR(20),
    status ENUM('confirmed','cancelled','pending') DEFAULT 'confirmed',
    booked_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id),
    FOREIGN KEY (flight_id) REFERENCES flights(id)
);

-- Insert default admin
INSERT INTO admins (username, password, email) VALUES
('admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin@wego.com');
-- Default admin password: password

-- Insert sample airports
INSERT INTO airports (code, name, city, country) VALUES
('MNL', 'Ninoy Aquino International Airport', 'Manila', 'Philippines'),
('CEB', 'Mactan–Cebu International Airport', 'Cebu', 'Philippines'),
('DVO', 'Francisco Bangoy International Airport', 'Davao', 'Philippines'),
('SIN', 'Singapore Changi Airport', 'Singapore', 'Singapore'),
('HKG', 'Hong Kong International Airport', 'Hong Kong', 'China'),
('NRT', 'Narita International Airport', 'Tokyo', 'Japan'),
('BKK', 'Suvarnabhumi Airport', 'Bangkok', 'Thailand'),
('KUL', 'Kuala Lumpur International Airport', 'Kuala Lumpur', 'Malaysia'),
('DXB', 'Dubai International Airport', 'Dubai', 'UAE'),
('SYD', 'Sydney Airport', 'Sydney', 'Australia'),
('LAX', 'Los Angeles International Airport', 'Los Angeles', 'USA'),
('LHR', 'Heathrow Airport', 'London', 'UK');

-- Insert sample provider
INSERT INTO providers (company_name, email, password, contact_person, phone, status) VALUES
('Philippine Airlines', 'pal@wego.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Juan dela Cruz', '+63-2-8855-8888', 'active'),
('Cebu Pacific', 'cebupac@wego.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Maria Santos', '+63-2-7020-8888', 'active');
-- Default provider password: password

-- Insert sample flights
INSERT INTO flights (provider_id, flight_number, origin_code, destination_code, departure_datetime, arrival_datetime, price_economy, price_business, seats_economy, seats_business, status) VALUES
(1, 'PR101', 'MNL', 'CEB', DATE_ADD(NOW(), INTERVAL 2 DAY), DATE_ADD(NOW(), INTERVAL 2 DAY) + INTERVAL 1 HOUR, 2500.00, 5500.00, 120, 20, 'active'),
(1, 'PR202', 'CEB', 'MNL', DATE_ADD(NOW(), INTERVAL 3 DAY), DATE_ADD(NOW(), INTERVAL 3 DAY) + INTERVAL 1 HOUR, 2800.00, 6000.00, 120, 20, 'active'),
(2, 'G5101', 'MNL', 'SIN', DATE_ADD(NOW(), INTERVAL 4 DAY), DATE_ADD(NOW(), INTERVAL 4 DAY) + INTERVAL 4 HOUR, 4500.00, 9000.00, 150, 0, 'active'),
(2, 'G5202', 'MNL', 'HKG', DATE_ADD(NOW(), INTERVAL 5 DAY), DATE_ADD(NOW(), INTERVAL 5 DAY) + INTERVAL 3 HOUR, 5000.00, 10000.00, 150, 0, 'active'),
(1, 'PR303', 'MNL', 'NRT', DATE_ADD(NOW(), INTERVAL 7 DAY), DATE_ADD(NOW(), INTERVAL 7 DAY) + INTERVAL 5 HOUR, 8000.00, 18000.00, 100, 30, 'active');

-- Insert sample user
INSERT INTO users (full_name, email, password, phone) VALUES
('John Doe', 'user@wego.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', '+63-917-000-0000');
-- Default user password: password
