-- TAR UMT Facility Booking System
-- Author: Alvin Tey, Goh Jia Zhe, Chan Soon Kit, Wilson Tey
-- Module: Shared (all modules)
--
-- Script 3 of 3: adds the initial data (facility categories and their booking policies).
-- Run the three scripts in order on MySQL 8 (or MariaDB 10.11 in XAMPP):
--   01_create_database.sql -> 02_create_tables.sql -> 03_initial_data.sql
--
-- Booking policy defaults: 120-minute maximum booking, 14 days in advance,
-- 3 active bookings per user per category, 15-minute check-in period.
-- No user accounts are included. Create them with: php artisan facility:staff and php artisan facility:student

USE `tarumt_facility_booking`;

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!50503 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

LOCK TABLES `facility_categories` WRITE;
/*!40000 ALTER TABLE `facility_categories` DISABLE KEYS */;
INSERT INTO `facility_categories` (`id`, `name`, `created_at`, `updated_at`) VALUES (1,'Sports Facility','2026-12-13 00:00:00','2026-12-13 00:00:00');
INSERT INTO `facility_categories` (`id`, `name`, `created_at`, `updated_at`) VALUES (2,'Discussion Room','2026-12-13 00:00:00','2026-12-13 00:00:00');
INSERT INTO `facility_categories` (`id`, `name`, `created_at`, `updated_at`) VALUES (3,'Seminar Room','2026-12-13 00:00:00','2026-12-13 00:00:00');
/*!40000 ALTER TABLE `facility_categories` ENABLE KEYS */;
UNLOCK TABLES;

LOCK TABLES `booking_policies` WRITE;
/*!40000 ALTER TABLE `booking_policies` DISABLE KEYS */;
INSERT INTO `booking_policies` (`id`, `facility_category_id`, `max_duration_minutes`, `max_advance_days`, `max_active_bookings`, `check_in_grace_minutes`, `created_at`, `updated_at`) VALUES (1,1,120,14,3,15,'2026-12-13 00:00:00','2026-12-13 00:00:00');
INSERT INTO `booking_policies` (`id`, `facility_category_id`, `max_duration_minutes`, `max_advance_days`, `max_active_bookings`, `check_in_grace_minutes`, `created_at`, `updated_at`) VALUES (2,2,120,14,3,15,'2026-12-13 00:00:00','2026-12-13 00:00:00');
INSERT INTO `booking_policies` (`id`, `facility_category_id`, `max_duration_minutes`, `max_advance_days`, `max_active_bookings`, `check_in_grace_minutes`, `created_at`, `updated_at`) VALUES (3,3,120,14,3,15,'2026-12-13 00:00:00','2026-12-13 00:00:00');
/*!40000 ALTER TABLE `booking_policies` ENABLE KEYS */;
UNLOCK TABLES;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;
