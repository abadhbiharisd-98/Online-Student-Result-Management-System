-- SQLite / Cloudflare D1 Schema & Seed Data for Online Student Result System

DROP TABLE IF EXISTS `result_items`;
DROP TABLE IF EXISTS `results`;
DROP TABLE IF EXISTS `students`;
DROP TABLE IF EXISTS `subjects`;
DROP TABLE IF EXISTS `classes`;
DROP TABLE IF EXISTS `system_settings`;
DROP TABLE IF EXISTS `users`;

CREATE TABLE `classes` (
  `id` INTEGER PRIMARY KEY AUTOINCREMENT,
  `level` TEXT NOT NULL,
  `section` TEXT NOT NULL,
  `date_created` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

INSERT INTO `classes` (`id`, `level`, `section`, `date_created`) VALUES
(1, 'First', 'A', '2020-11-21 13:38:56'),
(2, 'First', 'B', '2020-11-21 13:39:21'),
(3, 'Second', 'A', '2020-11-21 13:43:11'),
(4, 'Second', 'B', '2020-11-21 13:46:24'),
(5, 'Third', 'A', '2020-11-21 13:46:33'),
(6, 'Fourth', 'A', '2020-11-21 13:46:46');

CREATE TABLE `subjects` (
  `id` INTEGER PRIMARY KEY AUTOINCREMENT,
  `subject_code` TEXT NOT NULL,
  `subject` TEXT NOT NULL,
  `description` TEXT NOT NULL DEFAULT '',
  `date_created` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

INSERT INTO `subjects` (`id`, `subject_code`, `subject`, `description`, `date_created`) VALUES
(1, '1101', 'Math', 'Mathematics', '2020-11-21 15:43:25'),
(2, '1102', 'English', 'History', '2020-11-21 15:46:30'),
(3, '1103', 'Science', 'Science', '2020-11-21 15:46:49');

CREATE TABLE `students` (
  `id` INTEGER PRIMARY KEY AUTOINCREMENT,
  `student_code` TEXT NOT NULL,
  `firstname` TEXT NOT NULL,
  `middlename` TEXT NOT NULL DEFAULT '',
  `lastname` TEXT NOT NULL,
  `gender` TEXT NOT NULL,
  `address` TEXT NOT NULL DEFAULT '',
  `class_id` INTEGER NOT NULL,
  `date_created` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

INSERT INTO `students` (`id`, `student_code`, `firstname`, `middlename`, `lastname`, `gender`, `address`, `class_id`, `date_created`) VALUES
(1, '62314', 'John', 'D', 'Smith', 'Female', 'Sample Address', 2, '2020-11-21 14:29:03'),
(2, '1415', 'Claire', 'G', 'Blake', 'Female', 'Sample Address', 1, '2020-11-25 16:45:05');

CREATE TABLE `results` (
  `id` INTEGER PRIMARY KEY AUTOINCREMENT,
  `student_id` INTEGER NOT NULL,
  `marks_percentage` TEXT NOT NULL,
  `class_id` INTEGER NOT NULL,
  `date_created` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

INSERT INTO `results` (`id`, `student_id`, `marks_percentage`, `class_id`, `date_created`) VALUES
(1, 1, '87.67', 1, '2020-11-21 16:57:05'),
(2, 2, '90.33', 1, '2020-11-25 16:45:52');

CREATE TABLE `result_items` (
  `id` INTEGER PRIMARY KEY AUTOINCREMENT,
  `result_id` INTEGER NOT NULL,
  `subject_id` INTEGER NOT NULL,
  `mark` REAL NOT NULL,
  `date_created` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

INSERT INTO `result_items` (`id`, `result_id`, `subject_id`, `mark`, `date_created`) VALUES
(1, 1, 2, 88, '2020-11-21 16:57:05'),
(2, 1, 1, 85, '2020-11-21 16:57:05'),
(3, 1, 3, 90, '2020-11-21 16:57:05'),
(4, 2, 2, 90, '2020-11-25 16:45:52'),
(5, 2, 1, 88, '2020-11-25 16:45:52'),
(6, 2, 3, 93, '2020-11-25 16:45:52');

CREATE TABLE `system_settings` (
  `id` INTEGER PRIMARY KEY AUTOINCREMENT,
  `name` TEXT NOT NULL,
  `email` TEXT NOT NULL DEFAULT '',
  `contact` TEXT NOT NULL DEFAULT '',
  `address` TEXT NOT NULL DEFAULT '',
  `cover_img` TEXT NOT NULL DEFAULT ''
);

INSERT INTO `system_settings` (`id`, `name`, `email`, `contact`, `address`, `cover_img`) VALUES
(1, 'Online Student Result System', 'info@sample.comm', '+6948 8542 623', '2102  Caldwell Road, Rochester, New York, 14608', '1605927480_download.jpg');

CREATE TABLE `users` (
  `id` INTEGER PRIMARY KEY AUTOINCREMENT,
  `firstname` TEXT NOT NULL,
  `middlename` TEXT NOT NULL DEFAULT '',
  `lastname` TEXT NOT NULL,
  `username` TEXT NOT NULL,
  `password` TEXT NOT NULL,
  `type` INTEGER NOT NULL DEFAULT 1,
  `contact` TEXT NOT NULL DEFAULT '',
  `email` TEXT NOT NULL DEFAULT '',
  `address` TEXT NOT NULL DEFAULT '',
  `avatar` TEXT NOT NULL DEFAULT '',
  `date_created` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

INSERT INTO `users` (`id`, `firstname`, `lastname`, `username`, `password`, `type`, `date_created`) VALUES
(1, 'Administrator', '', 'admin', '0192023a7bbd73250516f069df18b500', 1, '2020-11-20 13:25:41');
