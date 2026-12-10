-- ============================================================
-- Class Scheduler / Room Plotting System
-- Database: roomplot
--
-- Rebuilt to match the PHP application. The original reference
-- was roomploddb.sql, extended with every table and column the
-- pages actually query.
--
-- Import with:  mysql -u root < database/roomplot.sql
-- or open http://localhost/RMS%20ccsjdm/RoomPlot/database/setup.php
-- ============================================================

CREATE DATABASE IF NOT EXISTS roomplot
  CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE roomplot;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS password_reset_requests;
DROP TABLE IF EXISTS access_requests;
DROP TABLE IF EXISTS room_schedules;
DROP TABLE IF EXISTS professor_subjects;
DROP TABLE IF EXISTS sections;
DROP TABLE IF EXISTS subjects;
DROP TABLE IF EXISTS professors;
DROP TABLE IF EXISTS programs;
DROP TABLE IF EXISTS rooms;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS schools;
SET FOREIGN_KEY_CHECKS = 1;

-- ------------------------------------------------------------
-- Schools
-- ------------------------------------------------------------
CREATE TABLE schools (
  code VARCHAR(20) NOT NULL,
  name VARCHAR(150) NOT NULL,
  PRIMARY KEY (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ------------------------------------------------------------
-- Accounts
-- ------------------------------------------------------------
CREATE TABLE users (
  id INT(11) NOT NULL AUTO_INCREMENT,
  full_name VARCHAR(150) NOT NULL DEFAULT '',
  email VARCHAR(150) NOT NULL,
  employee_id VARCHAR(20) NOT NULL,
  password VARCHAR(255) NOT NULL,
  role VARCHAR(50) NOT NULL DEFAULT 'Viewer',
  access_level VARCHAR(20) NOT NULL DEFAULT 'viewer',
  school_code VARCHAR(20) DEFAULT NULL,
  must_change_password TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY email (email),
  UNIQUE KEY employee_id (employee_id),
  KEY school_code (school_code),
  CONSTRAINT users_school FOREIGN KEY (school_code) REFERENCES schools (code)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE access_requests (
  id INT(11) NOT NULL AUTO_INCREMENT,
  full_name VARCHAR(150) NOT NULL,
  email VARCHAR(150) NOT NULL,
  role VARCHAR(50) NOT NULL,
  department VARCHAR(50) NOT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'pending',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY status (status),
  KEY email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE password_reset_requests (
  id INT(11) NOT NULL AUTO_INCREMENT,
  email VARCHAR(150) NOT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'pending',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY status (status),
  KEY email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ------------------------------------------------------------
-- Rooms and schedules
-- ------------------------------------------------------------
CREATE TABLE rooms (
  id INT(11) NOT NULL AUTO_INCREMENT,
  room_no VARCHAR(10) NOT NULL,
  type VARCHAR(50) NOT NULL DEFAULT 'General Classroom',
  floor INT(11) NOT NULL DEFAULT 1,
  seats INT(11) NOT NULL DEFAULT 40,
  status VARCHAR(20) NOT NULL DEFAULT 'available',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY room_no (room_no),
  KEY floor (floor)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE room_schedules (
  id INT(11) NOT NULL AUTO_INCREMENT,
  room_id INT(11) NOT NULL,
  professor VARCHAR(150) NOT NULL,
  course VARCHAR(100) NOT NULL,
  program VARCHAR(20) NOT NULL,
  year_level VARCHAR(10) NOT NULL,
  section VARCHAR(10) NOT NULL,
  day_num TINYINT(4) NOT NULL,
  start_time TIME NOT NULL,
  end_time TIME NOT NULL,
  status ENUM('pending','submitted','approved','rejected') NOT NULL DEFAULT 'pending',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY room_day (room_id, day_num),
  KEY section_day (program, year_level, section, day_num),
  KEY professor (professor),
  CONSTRAINT room_schedules_room FOREIGN KEY (room_id) REFERENCES rooms (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ------------------------------------------------------------
-- Academic reference data
-- ------------------------------------------------------------
CREATE TABLE programs (
  id INT(11) NOT NULL AUTO_INCREMENT,
  code VARCHAR(20) NOT NULL,
  name VARCHAR(150) NOT NULL,
  chair VARCHAR(150) DEFAULT NULL,
  school_code VARCHAR(20) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY code (code),
  KEY school_code (school_code),
  CONSTRAINT programs_school FOREIGN KEY (school_code) REFERENCES schools (code)
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE sections (
  id INT(11) NOT NULL AUTO_INCREMENT,
  program_code VARCHAR(20) NOT NULL,
  year_level VARCHAR(10) NOT NULL,
  section_name VARCHAR(10) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY section_unique (program_code, year_level, section_name),
  CONSTRAINT sections_program FOREIGN KEY (program_code) REFERENCES programs (code)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE professors (
  id INT(11) NOT NULL AUTO_INCREMENT,
  name VARCHAR(150) NOT NULL,
  email VARCHAR(150) DEFAULT NULL,
  department VARCHAR(100) DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE subjects (
  id INT(11) NOT NULL AUTO_INCREMENT,
  code VARCHAR(30) NOT NULL,
  title VARCHAR(150) NOT NULL,
  units INT(11) NOT NULL DEFAULT 3,
  subject_type ENUM('major','minor') NOT NULL DEFAULT 'minor',
  hours DECIMAL(4,1) NOT NULL DEFAULT 3.0,
  program_code VARCHAR(20) DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY code (code),
  KEY program_code (program_code),
  CONSTRAINT subjects_program FOREIGN KEY (program_code) REFERENCES programs (code)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Which subjects each professor handles.
CREATE TABLE professor_subjects (
  professor_id INT(11) NOT NULL,
  subject_id INT(11) NOT NULL,
  PRIMARY KEY (professor_id, subject_id),
  CONSTRAINT ps_professor FOREIGN KEY (professor_id) REFERENCES professors (id) ON DELETE CASCADE,
  CONSTRAINT ps_subject FOREIGN KEY (subject_id) REFERENCES subjects (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ------------------------------------------------------------
-- Audit trail
-- ------------------------------------------------------------
CREATE TABLE audit_logs (
  id INT(11) NOT NULL AUTO_INCREMENT,
  user_email VARCHAR(150) DEFAULT NULL,
  employee_id VARCHAR(20) DEFAULT NULL,
  action VARCHAR(60) NOT NULL,
  target VARCHAR(150) NOT NULL DEFAULT '',
  details TEXT,
  ip_address VARCHAR(45) DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY created_at (created_at),
  KEY action (action),
  KEY user_email (user_email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ------------------------------------------------------------
-- Seed: schools
-- ------------------------------------------------------------
INSERT INTO schools (code, name) VALUES
('SBAA',   'School of Business Administration and Accountancy'),
('SAS',    'School of Arts and Sciences'),
('SED',    'School of Education'),
('SCJPAG', 'School of Criminal Justice and Public Administration and Governance');

-- ------------------------------------------------------------
-- Seed: demo accounts (Employee ID, email)
--   EMP-0001  haroldcacho16@gmail.com      Administrator
--   EMP-0002  admin@ccsjdm.edu.ph          Administrator
--   EMP-0003  dean@ccsjdm.edu.ph           Dean, SAS
--   EMP-0004  chair@ccsjdm.edu.ph          Program Chair, BSIT
--   EMP-0005  professor@ccsjdm.edu.ph      Professor, SAS
--   EMP-0006  mreyes@ccsjdm.edu.ph         Professor, SAS
--   EMP-0007  asantos@ccsjdm.edu.ph        Professor, SAS
--   EMP-0008  lcruz@ccsjdm.edu.ph          Professor, SAS
--   EMP-0009  rlim@ccsjdm.edu.ph           Professor, SBAA
--   EMP-0010  gdelacruz@ccsjdm.edu.ph      Professor, SED
--   EMP-0011  pgarcia@ccsjdm.edu.ph        Professor, SAS
--   EMP-0012  ebautista@ccsjdm.edu.ph      Professor, SCJPAG
-- ------------------------------------------------------------
INSERT INTO users (full_name, email, employee_id, password, role, access_level, school_code, must_change_password) VALUES
('Harold Cacho', 'haroldcacho16@gmail.com', 'EMP-0001',
 '$2y$10$QKEhrn0yB/GkSsGjYmV/a.eAWPPhj3T2QbVJZJuHbgCp.G89A4.XS',
 'Administrator', 'admin', NULL, 1),
('System Administrator', 'admin@ccsjdm.edu.ph', 'EMP-0002',
 '$2y$10$GJKzEWNXwq/A5Ceer0DUgOYjHUlQ2NwCAMyy9l.lNTtcXS6OfYp5O',
 'Administrator', 'admin', NULL, 1),
('Maria Santos', 'dean@ccsjdm.edu.ph', 'EMP-0003',
 '$2y$10$N.1zmmDQG6QJEdtnCwemj.hn7bXgFPfSDPOdUEZCx3DN41uVNFCHq',
 'Dean', 'editor', 'SAS', 0),
('Prof. Alan Santos', 'chair@ccsjdm.edu.ph', 'EMP-0004',
 '$2y$10$g0sbefU3BeS/xpBIYeqgcO1PQogkxq5PnC9BSyXOkV0ycgNnRFPqe',
 'Program Chair', 'editor', 'SAS', 0),
('Ms. Liza Cruz', 'professor@ccsjdm.edu.ph', 'EMP-0005',
 '$2y$10$XSkfOlmMdcAJ71obEi9wtemR/XvGmx8DRMDZjo1OIFVMz85B.01zi',
 'Professor', 'viewer', 'SAS', 0),
('Dr. Maria Reyes', 'mreyes@ccsjdm.edu.ph', 'EMP-0006',
 '$2y$10$XSkfOlmMdcAJ71obEi9wtemR/XvGmx8DRMDZjo1OIFVMz85B.01zi',
 'Professor', 'viewer', 'SAS', 0),
('Prof. Alan Santos', 'asantos@ccsjdm.edu.ph', 'EMP-0007',
 '$2y$10$XSkfOlmMdcAJ71obEi9wtemR/XvGmx8DRMDZjo1OIFVMz85B.01zi',
 'Professor', 'viewer', 'SAS', 0),
('Ms. Liza Cruz', 'lcruz@ccsjdm.edu.ph', 'EMP-0008',
 '$2y$10$XSkfOlmMdcAJ71obEi9wtemR/XvGmx8DRMDZjo1OIFVMz85B.01zi',
 'Professor', 'viewer', 'SAS', 0),
('Dr. Ramon Lim', 'rlim@ccsjdm.edu.ph', 'EMP-0009',
 '$2y$10$XSkfOlmMdcAJ71obEi9wtemR/XvGmx8DRMDZjo1OIFVMz85B.01zi',
 'Professor', 'viewer', 'SBAA', 0),
('Dr. Grace Dela Cruz', 'gdelacruz@ccsjdm.edu.ph', 'EMP-0010',
 '$2y$10$XSkfOlmMdcAJ71obEi9wtemR/XvGmx8DRMDZjo1OIFVMz85B.01zi',
 'Professor', 'viewer', 'SED', 0),
('Engr. Paolo Garcia', 'pgarcia@ccsjdm.edu.ph', 'EMP-0011',
 '$2y$10$XSkfOlmMdcAJ71obEi9wtemR/XvGmx8DRMDZjo1OIFVMz85B.01zi',
 'Professor', 'viewer', 'SAS', 0),
('Dr. Elena Bautista', 'ebautista@ccsjdm.edu.ph', 'EMP-0012',
 '$2y$10$XSkfOlmMdcAJ71obEi9wtemR/XvGmx8DRMDZjo1OIFVMz85B.01zi',
 'Professor', 'viewer', 'SCJPAG', 0);

-- ------------------------------------------------------------
-- Seed: programs, sections, professors, subjects
-- ------------------------------------------------------------
INSERT INTO programs (code, name, chair, school_code) VALUES
('BSEMC',  'BS in Entertainment and Multimedia Computing', 'Dr. Maria Reyes',      'SAS'),
('BSIT',   'BS in Information Technology',                  'Prof. Alan Santos',    'SAS'),
('BSCS',   'BS in Computer Science',                        'Ms. Liza Cruz',        'SAS'),
('BSBA',   'BS in Business Administration',                 'Dr. Ramon Lim',        'SBAA'),
('BSED',   'BS in Secondary Education',                     'Dr. Grace Dela Cruz',  'SED'),
('BSEE',   'BS in Electrical Engineering',                  'Engr. Paolo Garcia',   'SAS'),
('BSCrim', 'BS in Criminology',                             'Dr. Elena Bautista',   'SCJPAG'),
('GENED',  'General Education',                             '',                     'SAS');

INSERT INTO sections (program_code, year_level, section_name)
SELECT p.code, y.year_level, s.section_name
FROM programs p
CROSS JOIN (SELECT '1' AS year_level UNION ALL SELECT '2' UNION ALL SELECT '3' UNION ALL SELECT '4') y
CROSS JOIN (SELECT 'A' AS section_name UNION ALL SELECT 'B' UNION ALL SELECT 'C' UNION ALL SELECT 'D') s;

INSERT INTO professors (name, email, department) VALUES
('Dr. Maria Reyes',      'mreyes@ccsjdm.edu.ph',   'BSEMC'),
('Prof. Alan Santos',    'asantos@ccsjdm.edu.ph',  'BSIT'),
('Ms. Liza Cruz',        'lcruz@ccsjdm.edu.ph',    'BSCS'),
('Dr. Ramon Lim',        'rlim@ccsjdm.edu.ph',     'BSBA'),
('Dr. Grace Dela Cruz',  'gdelacruz@ccsjdm.edu.ph','BSED'),
('Engr. Paolo Garcia',   'pgarcia@ccsjdm.edu.ph',  'BSEE'),
('Dr. Elena Bautista',   'ebautista@ccsjdm.edu.ph','BSCrim');

INSERT INTO subjects (code, title, units, subject_type, hours, program_code) VALUES
('CS101',   'Introduction to Computing',       3, 'major', 5.0, 'BSCS'),
('MATH201', 'Discrete Mathematics',            3, 'minor', 3.0, NULL),
('ENG105',  'Purposive Communication',         3, 'minor', 3.0, NULL),
('PHY110',  'Physics for Engineers',           4, 'major', 5.0, 'BSEE'),
('IT101',   'Web Systems and Technologies',    3, 'major', 5.0, 'BSIT'),
('EMC101',  'Multimedia Arts and Design',      3, 'major', 5.0, 'BSEMC'),
('BA101',   'Principles of Management',        3, 'major', 5.0, 'BSBA'),
('ED101',   'Foundations of Education',        3, 'major', 5.0, 'BSED'),
('EE101',   'Electrical Circuits',             4, 'major', 5.0, 'BSEE'),
('CRIM101', 'Introduction to Criminology',     3, 'major', 5.0, 'BSCrim');

INSERT INTO professor_subjects (professor_id, subject_id) VALUES
((SELECT id FROM professors WHERE name = 'Dr. Maria Reyes'),     (SELECT id FROM subjects WHERE code = 'EMC101')),
((SELECT id FROM professors WHERE name = 'Dr. Maria Reyes'),     (SELECT id FROM subjects WHERE code = 'CS101')),
((SELECT id FROM professors WHERE name = 'Prof. Alan Santos'),   (SELECT id FROM subjects WHERE code = 'IT101')),
((SELECT id FROM professors WHERE name = 'Prof. Alan Santos'),   (SELECT id FROM subjects WHERE code = 'CS101')),
((SELECT id FROM professors WHERE name = 'Ms. Liza Cruz'),       (SELECT id FROM subjects WHERE code = 'CS101')),
((SELECT id FROM professors WHERE name = 'Ms. Liza Cruz'),       (SELECT id FROM subjects WHERE code = 'MATH201')),
((SELECT id FROM professors WHERE name = 'Dr. Ramon Lim'),       (SELECT id FROM subjects WHERE code = 'BA101')),
((SELECT id FROM professors WHERE name = 'Dr. Grace Dela Cruz'), (SELECT id FROM subjects WHERE code = 'ED101')),
((SELECT id FROM professors WHERE name = 'Dr. Grace Dela Cruz'), (SELECT id FROM subjects WHERE code = 'ENG105')),
((SELECT id FROM professors WHERE name = 'Engr. Paolo Garcia'),  (SELECT id FROM subjects WHERE code = 'PHY110')),
((SELECT id FROM professors WHERE name = 'Engr. Paolo Garcia'),  (SELECT id FROM subjects WHERE code = 'EE101')),
((SELECT id FROM professors WHERE name = 'Dr. Elena Bautista'),  (SELECT id FROM subjects WHERE code = 'CRIM101'));

-- ------------------------------------------------------------
-- Seed: 40 rooms (floors 2-5, rooms 01-10)
-- ------------------------------------------------------------
INSERT INTO rooms (room_no, type, floor, seats, status)
SELECT CONCAT(f.floor, LPAD(n.num, 2, '0')),
       CASE
         WHEN n.num <= 5 THEN 'General Classroom'
         WHEN n.num <= 8 THEN 'Computer Lab'
         WHEN n.num = 9  THEN 'EMC Lab'
         ELSE 'Drawing Room'
       END,
       f.floor,
       CASE
         WHEN n.num <= 5 THEN 40
         WHEN n.num <= 8 THEN 35
         WHEN n.num = 9  THEN 30
         ELSE 30
       END,
       'available'
FROM (SELECT 2 AS floor UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL SELECT 5) f
CROSS JOIN (SELECT 1 AS num UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL
            SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL
            SELECT 9 UNION ALL SELECT 10) n;

-- ------------------------------------------------------------
-- Seed: sample timetable
-- ------------------------------------------------------------
INSERT INTO room_schedules
(room_id, professor, course, program, year_level, section, day_num, start_time, end_time, status) VALUES
((SELECT id FROM rooms WHERE room_no='201'), 'Dr. Maria Reyes',    'CS101',   'BSEMC', '1','A',1,'08:00:00','09:30:00','submitted'),
((SELECT id FROM rooms WHERE room_no='305'), 'Prof. Alan Santos',  'IT101',   'BSIT',  '2','B',1,'09:00:00','10:30:00','approved'),
((SELECT id FROM rooms WHERE room_no='202'), 'Ms. Liza Cruz',      'CS101',   'BSCS',  '1','A',2,'10:00:00','11:30:00','submitted'),
((SELECT id FROM rooms WHERE room_no='301'), 'Dr. Ramon Lim',      'BA101',   'BSBA',  '1','A',3,'13:00:00','14:30:00','pending'),
((SELECT id FROM rooms WHERE room_no='201'), 'Dr. Maria Reyes',    'EMC101',  'BSEMC', '1','A',4,'08:00:00','09:30:00','submitted'),
((SELECT id FROM rooms WHERE room_no='305'), 'Prof. Alan Santos',  'IT101',   'BSIT',  '2','B',4,'09:00:00','10:30:00','approved'),
((SELECT id FROM rooms WHERE room_no='202'), 'Ms. Liza Cruz',      'MATH201', 'BSCS',  '1','A',4,'10:00:00','11:30:00','pending'),
((SELECT id FROM rooms WHERE room_no='401'), 'Dr. Grace Dela Cruz','ED101',   'BSED',  '1','A',5,'13:00:00','14:30:00','approved'),
((SELECT id FROM rooms WHERE room_no='209'), 'Dr. Maria Reyes',    'EMC101',  'BSEMC', '2','A',5,'15:00:00','16:30:00','submitted'),
((SELECT id FROM rooms WHERE room_no='410'), 'Engr. Paolo Garcia', 'EE101',   'BSEE',  '3','A',6,'08:00:00','09:30:00','pending'),
((SELECT id FROM rooms WHERE room_no='402'), 'Dr. Elena Bautista', 'CRIM101', 'BSCrim','1','A',2,'08:00:00','09:30:00','submitted');


