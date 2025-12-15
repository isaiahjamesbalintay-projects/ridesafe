-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Nov 03, 2025 at 08:03 AM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `tbs_rbac`
--

-- --------------------------------------------------------

--
-- Table structure for table `bookings`
--

CREATE TABLE `bookings` (
  `id` int(10) UNSIGNED NOT NULL,
  `passenger_id` int(10) UNSIGNED NOT NULL,
  `driver_id` int(10) UNSIGNED NOT NULL,
  `pickup_address` text DEFAULT NULL,
  `dropoff_address` text DEFAULT NULL,
  `pickup_lat` decimal(10,7) DEFAULT NULL,
  `pickup_lng` decimal(10,7) DEFAULT NULL,
  `dropoff_lat` decimal(10,7) DEFAULT NULL,
  `dropoff_lng` decimal(10,7) DEFAULT NULL,
  `status` enum('pending','accepted','declined','canceled','completed') NOT NULL DEFAULT 'pending',
  `passenger_note` text DEFAULT NULL,
  `driver_note` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `bookings`
--

INSERT INTO `bookings` (`id`, `passenger_id`, `driver_id`, `pickup_address`, `dropoff_address`, `pickup_lat`, `pickup_lng`, `dropoff_lat`, `dropoff_lng`, `status`, `passenger_note`, `driver_note`, `created_at`, `updated_at`) VALUES
(0, 2, 3, 'Panan', 'Bancal', 15.0252000, 120.7447000, NULL, NULL, 'accepted', NULL, NULL, '2025-11-03 13:49:07', '2025-11-03 14:57:41'),
(0, 7, 8, 'Bancal', 'Villar', 15.0252000, 120.7447000, NULL, NULL, 'accepted', NULL, NULL, '2025-11-03 14:57:14', '2025-11-03 14:57:41'),
(0, 7, 8, 'Palis', 'Panan', 15.0252000, 120.7447000, NULL, NULL, 'pending', NULL, NULL, '2025-11-03 14:58:50', '2025-11-03 14:58:50');

-- --------------------------------------------------------

--
-- Table structure for table `driver_profiles`
--

CREATE TABLE `driver_profiles` (
  `user_id` int(10) UNSIGNED NOT NULL,
  `toda_member` tinyint(1) NOT NULL DEFAULT 0,
  `birthdate` date DEFAULT NULL,
  `address` text NOT NULL,
  `profile_picture` varchar(255) DEFAULT NULL,
  `is_available` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `driver_profiles`
--

INSERT INTO `driver_profiles` (`user_id`, `toda_member`, `birthdate`, `address`, `profile_picture`, `is_available`, `created_at`, `updated_at`) VALUES
(3, 0, NULL, 'Poonbato', NULL, 1, '2025-11-03 13:44:35', '2025-11-03 13:44:35'),
(4, 0, NULL, 'Villar', NULL, 1, '2025-11-03 13:44:35', '2025-11-03 13:44:35'),
(3, 1, NULL, 'Poonbato', NULL, 1, '2025-11-03 14:09:43', '2025-11-03 14:09:43'),
(3, 1, NULL, 'Poonbato', NULL, 1, '2025-11-03 14:09:57', '2025-11-03 14:09:57'),
(3, 1, NULL, 'Poonbato', NULL, 1, '2025-11-03 14:10:04', '2025-11-03 14:10:04'),
(3, 0, NULL, '', 'http://localhost/online_tbs_bot/public/uploads/drivers/driver_3_1762150745.png', 0, '2025-11-03 14:19:05', '2025-11-03 14:19:05'),
(3, 0, NULL, '', 'http://localhost/online_tbs_bot/public/uploads/drivers/driver_3_1762150750.png', 0, '2025-11-03 14:19:10', '2025-11-03 14:19:10'),
(3, 0, NULL, '', 'http://localhost/online_tbs_bot/public/uploads/drivers/driver_3_1762150760.png', 0, '2025-11-03 14:19:20', '2025-11-03 14:19:20'),
(3, 0, NULL, '', '/online_tbs_bot/public/uploads/drivers/driver_3_1762150958.png', 0, '2025-11-03 14:22:38', '2025-11-03 14:22:38'),
(3, 0, NULL, 'Poonbato', NULL, 1, '2025-11-03 14:22:44', '2025-11-03 14:22:44'),
(3, 0, NULL, '', '/online_tbs_bot/public/uploads/drivers/driver_3_1762150981.png', 0, '2025-11-03 14:23:01', '2025-11-03 14:23:01'),
(6, 0, NULL, 'San Juan', NULL, 1, '2025-11-03 14:52:51', '2025-11-03 14:52:51'),
(8, 1, NULL, 'Pako', NULL, 1, '2025-11-03 14:56:15', '2025-11-03 14:56:15'),
(6, 1, NULL, 'San Juan', NULL, 1, '2025-11-03 14:58:17', '2025-11-03 14:58:17'),
(6, 1, NULL, 'San Juan', NULL, 1, '2025-11-03 15:01:04', '2025-11-03 15:01:04');

-- --------------------------------------------------------

--
-- Table structure for table `notifications`
--

CREATE TABLE `notifications` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `type` varchar(50) NOT NULL,
  `payload` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`payload`)),
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `notifications`
--

INSERT INTO `notifications` (`id`, `user_id`, `type`, `payload`, `is_read`, `created_at`) VALUES
(0, 3, 'booking.request', '{\"booking_id\": \"0\", \"passenger_id\": \"2\", \"pickup_address\": \"Panan\", \"dropoff_address\": \"Bancal\"}', 0, '2025-11-03 13:49:07'),
(0, 2, 'booking.accepted', '{\"booking_id\": \"0\", \"status\": \"accepted\", \"driver_id\": \"3\"}', 0, '2025-11-03 14:26:54'),
(0, 8, 'booking.request', '{\"booking_id\": \"0\", \"passenger_id\": \"7\", \"pickup_address\": \"Bancal\", \"dropoff_address\": \"Villar\"}', 0, '2025-11-03 14:57:14'),
(0, 7, 'booking.accepted', '{\"booking_id\": \"0\", \"status\": \"accepted\", \"driver_id\": \"8\"}', 0, '2025-11-03 14:57:41'),
(0, 8, 'booking.request', '{\"booking_id\": \"0\", \"passenger_id\": \"7\", \"pickup_address\": \"Palis\", \"dropoff_address\": \"Panan\"}', 0, '2025-11-03 14:58:50');

-- --------------------------------------------------------

--
-- Table structure for table `passenger_profiles`
--

CREATE TABLE `passenger_profiles` (
  `user_id` int(10) UNSIGNED NOT NULL,
  `address` text NOT NULL,
  `profile_picture` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `passenger_profiles`
--

INSERT INTO `passenger_profiles` (`user_id`, `address`, `profile_picture`, `created_at`, `updated_at`) VALUES
(2, 'Villar', NULL, '2025-11-02 14:29:39', '2025-11-02 14:29:39'),
(5, 'Belbel', NULL, '2025-11-02 16:39:45', '2025-11-02 16:39:45'),
(7, 'Villar', NULL, '2025-11-03 14:49:07', '2025-11-03 14:49:07');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(10) UNSIGNED NOT NULL,
  `first_name` varchar(100) NOT NULL,
  `middle_name` varchar(100) DEFAULT NULL,
  `last_name` varchar(100) NOT NULL,
  `email` varchar(190) NOT NULL,
  `gender` enum('Male','Female','Other') NOT NULL,
  `age` int(10) UNSIGNED NOT NULL,
  `address` text NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` enum('admin','passenger','driver') NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `must_reset_password` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `first_name`, `middle_name`, `last_name`, `email`, `gender`, `age`, `address`, `password_hash`, `role`, `is_active`, `must_reset_password`, `created_at`, `updated_at`) VALUES
(1, 'Admin', NULL, 'User', 'admin@example.com', 'Other', 30, 'Head Office', '$2b$10$A4bijGXkPuMbN0iNSKKXYuDyRgwU.5pkg05ympnwld5PbIZFHPZdi', 'admin', 1, 0, '2025-11-02 06:28:59', '2025-11-02 06:28:59'),
(2, 'Isaiah James', 'Gonzales', 'Balintay', 'isaiahjamesbalintay@gmail.com', 'Male', 21, 'Villar', '$2y$10$We2AMXJn8rCWMCGmx5kXAuBzynTfv7drlA.BPSfTD0p2q6SKKYuQi', 'passenger', 1, 0, '2025-11-02 06:29:39', '2025-11-02 06:29:39'),
(5, 'Natan', NULL, 'Sy', 'natansy@gmail.com', 'Male', 35, 'Belbel', '$2y$10$ncxkYBxp22kshyoRvhTc8uSm.1dyNdJp/DRyPalFKDrACGK3X3jo6', 'passenger', 1, 0, '2025-11-02 08:39:45', '2025-11-02 08:39:45'),
(6, 'Isaac', NULL, 'Balintay', 'isaac@gmail.com', 'Male', 24, 'San Juan', '$2y$10$4MVcTDvAhlb7jlRvwQB/A.QHTgRWVQzZc02F.9DrSo/uOIhZb9fAO', 'driver', 1, 0, '2025-11-03 06:32:16', '2025-11-03 06:32:16'),
(7, 'Jr', NULL, 'Domz', 'jdomz@gmail.com', 'Male', 25, 'Villar', '$2y$10$r0cW62WrzOjM4GhfqN.RDuuND.CFcATffm0OPSDx70Oi.acHk/DDu', 'passenger', 1, 0, '2025-11-03 06:49:07', '2025-11-03 06:49:07'),
(8, 'Juan', NULL, 'Delacruz', 'jd@gmail.com', 'Male', 44, 'Pako', '$2y$10$6a9C.XC3s6ylSNG8ULltqep.qvrWnY5tf37.kYuI2/VxkFUFmRZza', 'driver', 1, 0, '2025-11-03 06:55:30', '2025-11-03 06:55:30');

-- --------------------------------------------------------

--
-- Table structure for table `user_locations`
--

CREATE TABLE `user_locations` (
  `user_id` int(10) UNSIGNED NOT NULL,
  `lat` decimal(10,7) DEFAULT NULL,
  `lng` decimal(10,7) DEFAULT NULL,
  `updated_at` datetime NOT NULL
) ;

--
-- Dumping data for table `user_locations`
--

INSERT INTO `user_locations` (`user_id`, `lat`, `lng`, `updated_at`) VALUES
(2, 15.0252000, 120.7447000, '2025-11-03 07:28:21'),
(5, 15.4805000, 120.6002000, '2025-11-02 09:39:54'),
(6, 15.1606116, 120.6090775, '2025-11-03 07:53:57'),
(7, 15.0252000, 120.7447000, '2025-11-03 07:58:26'),
(8, 15.0252000, 120.7447000, '2025-11-03 07:56:25');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`),
  ADD KEY `idx_role` (`role`),
  ADD KEY `idx_is_active` (`is_active`);

--
-- Indexes for table `user_locations`
--
ALTER TABLE `user_locations`
  ADD PRIMARY KEY (`user_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `user_locations`
--
ALTER TABLE `user_locations`
  ADD CONSTRAINT `fk_user_locations_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
