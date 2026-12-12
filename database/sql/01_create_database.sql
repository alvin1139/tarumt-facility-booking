-- TAR UMT Facility Booking System
-- Author: Alvin Tey, Goh Jia Zhe, Chan Soon Kit, Wilson Tey
-- Module: Shared (all modules)
--
-- Script 1 of 3: creates the database.
-- Run the three scripts in order on MySQL 8 (or MariaDB 10.11 in XAMPP):
--   01_create_database.sql -> 02_create_tables.sql -> 03_initial_data.sql
--
-- Afterwards set DB_DATABASE=tarumt_facility_booking in .env.

CREATE DATABASE IF NOT EXISTS `tarumt_facility_booking`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;