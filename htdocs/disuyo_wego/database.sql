-- ============================================================
-- DISUYO_WEGODB - Flight Booking System
-- ============================================================

CREATE DATABASE IF NOT EXISTS DISUYO_WEGODB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE DISUYO_WEGODB;

-- ============================================================
-- CORE TABLES
-- ============================================================

CREATE TABLE IF NOT EXISTS User (
    User_Id      INT AUTO_INCREMENT PRIMARY KEY,
    User_FName   VARCHAR(50)  NOT NULL,
    User_LName   VARCHAR(50)  NOT NULL,
    User_Email   VARCHAR(100) UNIQUE,
    User_Pass    VARCHAR(255) NOT NULL,
    User_Phone   VARCHAR(20)  NOT NULL,
    User_Country VARCHAR(50)  NOT NULL,
    User_CreDate DATE         NOT NULL
);

CREATE TABLE IF NOT EXISTS Travel_Provider (
    TProv_Id   INT AUTO_INCREMENT PRIMARY KEY,
    TProv_Name VARCHAR(50)               NOT NULL,
    TProv_Type ENUM('Hotel','Airline')   NOT NULL,
    TProv_Email VARCHAR(100)             NOT NULL,
    TProv_Ctry VARCHAR(50)              NOT NULL,
    TProv_Pass VARCHAR(255)             NOT NULL DEFAULT '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
    TProv_Status ENUM('active','inactive') NOT NULL DEFAULT 'active'
);

CREATE TABLE IF NOT EXISTS Payment (
    Pymt_Id         INT AUTO_INCREMENT PRIMARY KEY,
    Pymt_Method     ENUM('Credit Card','Gcash','Paypal') NOT NULL,
    Pymt_Date       DATE           NOT NULL,
    Pymt_Status     ENUM('Paid','Failed','Refunded')     NOT NULL,
    Pymt_AmountPaid DECIMAL(10,2)  NOT NULL
);

CREATE TABLE IF NOT EXISTS Booking (
    Book_Id     INT AUTO_INCREMENT PRIMARY KEY,
    User_Id     INT,
    TProv_Id    INT,
    Pymt_Id     INT           NOT NULL,
    Book_Date   DATE          NOT NULL,
    Book_Status ENUM('Pending','Confirmed','Cancelled') NOT NULL,
    Book_Total  DECIMAL(10,2) NOT NULL,
    Book_Ref    VARCHAR(20)   UNIQUE,
    FOREIGN KEY (User_Id)  REFERENCES User(User_Id),
    FOREIGN KEY (TProv_Id) REFERENCES Travel_Provider(TProv_Id),
    FOREIGN KEY (Pymt_Id)  REFERENCES Payment(Pymt_Id)
);

CREATE TABLE IF NOT EXISTS Flight (
    Flght_Id      INT AUTO_INCREMENT PRIMARY KEY,
    TProv_Id      INT,
    Flght_No      VARCHAR(20)    NOT NULL,
    Flght_DepAir  VARCHAR(20)    NOT NULL,
    Flght_ArrAir  VARCHAR(10)    NOT NULL,
    Flght_DepTime DATETIME       NOT NULL,
    Flght_ArrTime DATETIME       NOT NULL,
    Flight_Price  DECIMAL(10,2)  NOT NULL,
    Flight_PriceBusiness DECIMAL(10,2) DEFAULT NULL,
    Flight_SeatsEco  INT NOT NULL DEFAULT 150,
    Flight_SeatsBiz  INT NOT NULL DEFAULT 20,
    Flight_BookedEco INT NOT NULL DEFAULT 0,
    Flight_BookedBiz INT NOT NULL DEFAULT 0,
    Flight_Status ENUM('active','cancelled','completed') DEFAULT 'active',
    FOREIGN KEY (TProv_Id) REFERENCES Travel_Provider(TProv_Id)
);

CREATE TABLE IF NOT EXISTS Passenger (
    Pass_Id    INT AUTO_INCREMENT PRIMARY KEY,
    Book_Id    INT,
    Pass_FName VARCHAR(50)  NOT NULL,
    Pass_LName VARCHAR(50)  NOT NULL,
    Pass_Dob   DATE         NOT NULL,
    Pass_PassNo VARCHAR(20) NOT NULL,
    FOREIGN KEY (Book_Id) REFERENCES Booking(Book_Id)
);

CREATE TABLE IF NOT EXISTS Airport (
    Air_Id      INT AUTO_INCREMENT PRIMARY KEY,
    Air_Code    VARCHAR(5)   UNIQUE NOT NULL,
    Air_Name    VARCHAR(200) NOT NULL,
    Air_City    VARCHAR(100) NOT NULL,
    Air_Country VARCHAR(100) NOT NULL
);

CREATE TABLE IF NOT EXISTS Admin (
    Admin_Id   INT AUTO_INCREMENT PRIMARY KEY,
    Admin_User VARCHAR(50)  UNIQUE NOT NULL,
    Admin_Pass VARCHAR(255) NOT NULL,
    Admin_Email VARCHAR(100)
);

-- ============================================================
-- SAMPLE DATA
-- ============================================================

INSERT INTO Admin (Admin_User, Admin_Pass, Admin_Email) VALUES
('admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin@disuyo-wego.com');
-- Password: password

INSERT INTO Airport (Air_Code, Air_Name, Air_City, Air_Country) VALUES
('MNL','Ninoy Aquino International Airport','Manila','Philippines'),
('CEB','Mactan-Cebu International Airport','Cebu','Philippines'),
('DVO','Francisco Bangoy International Airport','Davao','Philippines'),
('ILO','Iloilo International Airport','Iloilo','Philippines'),
('SIN','Singapore Changi Airport','Singapore','Singapore'),
('HKG','Hong Kong International Airport','Hong Kong','China'),
('NRT','Narita International Airport','Tokyo','Japan'),
('BKK','Suvarnabhumi Airport','Bangkok','Thailand'),
('KUL','Kuala Lumpur International Airport','Kuala Lumpur','Malaysia'),
('DXB','Dubai International Airport','Dubai','UAE'),
('SYD','Sydney Airport','Sydney','Australia'),
('LAX','Los Angeles International Airport','Los Angeles','USA');

INSERT INTO Travel_Provider (TProv_Name, TProv_Type, TProv_Email, TProv_Ctry, TProv_Pass, TProv_Status) VALUES
('Philippine Airlines','Airline','pal@disuyo-wego.com','Philippines','$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi','active'),
('Cebu Pacific','Airline','cebupac@disuyo-wego.com','Philippines','$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi','active'),
('AirAsia','Airline','airasia@disuyo-wego.com','Malaysia','$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi','active');
-- Password for all providers: password

INSERT INTO Flight (TProv_Id, Flght_No, Flght_DepAir, Flght_ArrAir, Flght_DepTime, Flght_ArrTime, Flight_Price, Flight_PriceBusiness, Flight_SeatsEco, Flight_SeatsBiz, Flight_Status) VALUES
(1,'PR101','MNL','CEB', DATE_ADD(NOW(), INTERVAL 2 DAY), DATE_ADD(NOW(), INTERVAL 2 DAY) + INTERVAL 70 MINUTE,  2500.00, 5500.00, 120, 20, 'active'),
(1,'PR202','CEB','MNL', DATE_ADD(NOW(), INTERVAL 3 DAY), DATE_ADD(NOW(), INTERVAL 3 DAY) + INTERVAL 75 MINUTE,  2800.00, 6000.00, 120, 20, 'active'),
(2,'G5101','MNL','SIN', DATE_ADD(NOW(), INTERVAL 4 DAY), DATE_ADD(NOW(), INTERVAL 4 DAY) + INTERVAL 240 MINUTE, 4500.00, NULL,    150,  0, 'active'),
(2,'G5202','MNL','HKG', DATE_ADD(NOW(), INTERVAL 5 DAY), DATE_ADD(NOW(), INTERVAL 5 DAY) + INTERVAL 180 MINUTE, 5000.00, NULL,    150,  0, 'active'),
(1,'PR303','MNL','NRT', DATE_ADD(NOW(), INTERVAL 7 DAY), DATE_ADD(NOW(), INTERVAL 7 DAY) + INTERVAL 300 MINUTE, 8000.00,18000.00, 100, 30, 'active'),
(3,'AK101','MNL','KUL', DATE_ADD(NOW(), INTERVAL 5 DAY), DATE_ADD(NOW(), INTERVAL 5 DAY) + INTERVAL 210 MINUTE, 3800.00, NULL,    180,  0, 'active'),
(2,'G5305','MNL','BKK', DATE_ADD(NOW(), INTERVAL 6 DAY), DATE_ADD(NOW(), INTERVAL 6 DAY) + INTERVAL 195 MINUTE, 3200.00, NULL,    150,  0, 'active'),
(1,'PR404','CEB','SIN', DATE_ADD(NOW(), INTERVAL 5 DAY), DATE_ADD(NOW(), INTERVAL 5 DAY) + INTERVAL 195 MINUTE, 5500.00,11000.00, 100, 20, 'active'),
(3,'AK202','MNL','DXB', DATE_ADD(NOW(), INTERVAL 9 DAY), DATE_ADD(NOW(), INTERVAL 9 DAY) + INTERVAL 480 MINUTE,12000.00, NULL,    180,  0, 'active'),
(1,'PR505','MNL','DVO', DATE_ADD(NOW(), INTERVAL 2 DAY), DATE_ADD(NOW(), INTERVAL 2 DAY) + INTERVAL 95 MINUTE,  1800.00, 4000.00, 120, 20, 'active');

INSERT INTO User (User_FName, User_LName, User_Email, User_Pass, User_Phone, User_Country, User_CreDate) VALUES
('Juan','Dela Cruz','user@disuyo-wego.com','$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi','09171234567','Philippines',CURDATE());
-- Password: password
