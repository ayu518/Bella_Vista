-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Nov 30, 2026 at 05:19 AM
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
-- Database: `bella_vista_db`
--

-- --------------------------------------------------------

--
-- Table structure for table `allergens`
--

CREATE TABLE `allergens` (
  `id` int(11) NOT NULL,
  `allergen_name` varchar(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `allergens`
--

INSERT INTO `allergens` (`id`, `allergen_name`) VALUES
(2, 'Dairy'),
(3, 'Fish'),
(1, 'Peanuts'),
(4, 'Shellfish');

-- --------------------------------------------------------

--
-- Table structure for table `categories`
--

CREATE TABLE `categories` (
  `id` int(11) NOT NULL,
  `category_name` varchar(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `categories`
--

INSERT INTO `categories` (`id`, `category_name`) VALUES
(1, 'Appetizers'),
(2, 'Main Course'),
(3, 'Pasta'),
(4, 'Desserts'),
(5, 'Drinks'),
(6, 'Desserts & Drinks');

-- --------------------------------------------------------

--
-- Table structure for table `customer_accounts`
--

CREATE TABLE `customer_accounts` (
  `id` int(11) NOT NULL,
  `full_name` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `customer_accounts`
--

INSERT INTO `customer_accounts` (`id`, `full_name`, `email`, `password`, `created_at`) VALUES
(1, 'John Aeiou Manito', 'john@gmail.com', '$2y$10$dqFvfWHlcMqpnPDj4rnljucNzuIenVvHPZ1Qg6q44JMJM5n9sh..S', '2026-11-26 07:18:26'),
(2, 'dea', 'dea@gmail.com', '$2y$10$kf1sr1O1KEQj4lCA7QW8m.l9Huu1dXQ9geFeaLNtHFg0R6/aYh4Ii', '2026-11-28 02:44:11');

-- --------------------------------------------------------

--
-- Table structure for table `ingredients`
--

CREATE TABLE `ingredients` (
  `id` int(11) NOT NULL,
  `ingredient_name` varchar(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `ingredients`
--

INSERT INTO `ingredients` (`id`, `ingredient_name`) VALUES
(9, 'Butter'),
(5, 'Cheese'),
(1, 'Chicken'),
(6, 'Fish'),
(8, 'Garlic'),
(4, 'Milk'),
(3, 'Peanuts'),
(2, 'Rice'),
(7, 'Shrimp');

-- --------------------------------------------------------

--
-- Table structure for table `ingredient_allergens`
--

CREATE TABLE `ingredient_allergens` (
  `id` int(11) NOT NULL,
  `ingredient_id` int(11) NOT NULL,
  `allergen_id` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `ingredient_allergens`
--

INSERT INTO `ingredient_allergens` (`id`, `ingredient_id`, `allergen_id`) VALUES
(1, 3, 1),
(4, 4, 2),
(3, 5, 2),
(5, 6, 3),
(7, 7, 4),
(2, 9, 2);

-- --------------------------------------------------------

--
-- Table structure for table `leftovers`
--

CREATE TABLE `leftovers` (
  `id` int(11) NOT NULL,
  `menu_item_id` int(11) DEFAULT NULL,
  `item_name` varchar(150) NOT NULL,
  `quantity` int(11) NOT NULL,
  `preparation_time` datetime NOT NULL,
  `safe_until` datetime DEFAULT NULL,
  `allocation` enum('Available','Donation','Staff Meal','Disposed') DEFAULT 'Available',
  `recorded_by` int(11) NOT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `safety_status` enum('Pending','Approved safe','Unsafe','Expired') NOT NULL DEFAULT 'Pending',
  `recipient` varchar(150) DEFAULT NULL,
  `assessed_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `menu_items`
--

CREATE TABLE `menu_items` (
  `id` int(11) NOT NULL,
  `category_id` int(11) DEFAULT NULL,
  `item_name` varchar(150) NOT NULL,
  `description` text DEFAULT NULL,
  `price` decimal(10,2) NOT NULL,
  `cost` decimal(10,2) NOT NULL DEFAULT 0.00,
  `image` varchar(255) DEFAULT NULL,
  `is_available` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `sold` int(11) NOT NULL DEFAULT 0,
  `is_deleted` tinyint(1) NOT NULL DEFAULT 0,
  `production_cost` decimal(10,2) NOT NULL DEFAULT 0.00
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `menu_items`
--

INSERT INTO `menu_items` (`id`, `category_id`, `item_name`, `description`, `price`, `cost`, `image`, `is_available`, `created_at`, `sold`, `is_deleted`, `production_cost`) VALUES
(1, 2, 'Garlic Butter Chicken', 'Tender chicken cooked with garlic and butter.', 280.00, 0.00, NULL, 1, '2026-11-20 08:31:30', 1, 1, 0.00),
(2, 2, 'Filipino Pork Adobo', 'Classic Filipino pork adobo served with rice.', 250.00, 0.00, NULL, 1, '2026-11-20 08:31:30', 0, 1, 0.00),
(3, 3, 'Creamy Carbonara', 'Creamy pasta with cheese and bacon.', 220.00, 0.00, NULL, 1, '2026-11-20 08:31:30', 0, 1, 0.00),
(4, 4, 'Chocolate Cake', 'Rich chocolate cake for dessert.', 150.00, 0.00, NULL, 1, '2026-11-20 08:31:30', 5, 1, 0.00),
(5, 5, 'Fresh Lemonade', 'Refreshing freshly prepared lemonade.', 90.00, 0.00, NULL, 1, '2026-11-20 08:31:30', 5, 1, 0.00),
(6, 2, 'Crispy Pata', 'Crispy deep-fried pork leg served with a savory dipping sauce.', 650.00, 0.00, NULL, 1, '2026-11-23 18:09:03', 0, 0, 0.00),
(7, 2, 'Beef Kare-Kare', 'Tender beef cooked in rich peanut sauce with vegetables.', 450.00, 0.00, NULL, 1, '2026-11-23 18:09:03', 0, 0, 0.00),
(8, 2, 'Grilled Salmon', 'Fresh salmon fillet grilled and served with a flavorful sauce.', 500.00, 0.00, 'https://cdn.prod.website-files.com/697085dbdcc21b73dfd7abcf/69d7502adcd4f3ad36db56d1_grilling%20av%20fisk%20laks%20filet.png', 1, '2026-11-23 18:09:03', 0, 0, 0.00),
(9, 1, 'Caesar Salad', 'Fresh lettuce tossed with Caesar dressing, croutons, and cheese.', 220.00, 0.00, 'https://snapcalorie-webflow-website.s3.us-east-2.amazonaws.com/media/recipe_pics_v2/medium/easy_mostly_traditional_caesar_salad.jpg', 1, '2026-11-23 18:09:03', 0, 0, 0.00),
(10, 1, 'Sinigang na Hipon', 'Shrimp in a traditional Filipino sour soup with fresh vegetables.', 380.00, 0.00, NULL, 1, '2026-11-23 18:09:03', 0, 0, 0.00),
(11, 1, 'Mushroom Soup', 'Creamy soup prepared with fresh mushrooms.', 180.00, 0.00, NULL, 1, '2026-11-23 18:09:03', 0, 0, 0.00),
(12, 6, 'Halo-Halo Cheesecake', 'A creamy cheesecake inspired by the classic Filipino halo-halo dessert.', 250.00, 0.00, 'https://static01.nyt.com/images/2023/11/28/multimedia/ND-Halo-Halo-cglf/ND-Halo-Halo-cglf-jumbo.jpg', 1, '2026-11-23 18:09:03', 0, 0, 0.00),
(13, 6, 'Fresh Fruit Shakes', 'Refreshing fruit shake made with fresh fruits.', 150.00, 0.00, NULL, 1, '2026-11-23 18:09:03', 0, 0, 0.00),
(14, 6, 'Iced Tea', 'Refreshing chilled iced tea.', 90.00, 0.00, NULL, 1, '2026-11-23 18:09:03', 0, 0, 0.00),
(15, 2, 'SInigang na Baboy', 'A classic, comforting Filipino soup featuring tender pork and assorted local vegetables simmered in a rich, savory, and distinctly sour tamarind-based broth.', 250.00, 0.00, 'https://as1.ftcdn.net/jpg/13/79/90/20/1000_F_1379902026_Pd20xbwG4gijqu3X8g7I0i4JGdtYQjHc.jpg', 1, '2026-11-27 05:11:04', 0, 1, 0.00),
(16, 2, 'Sinigang na Baboy', 'A classic, comforting Filipino soup featuring tender pork and assorted local vegetables simmered in a rich, savory, and distinctly sour tamarind-based broth.', 250.00, 0.00, 'https://as1.ftcdn.net/jpg/13/79/90/20/1000_F_1379902026_Pd20xbwG4gijqu3X8g7I0i4JGdtYQjHc.jpg', 1, '2026-11-27 05:21:28', 0, 0, 0.00);

-- --------------------------------------------------------

--
-- Table structure for table `menu_item_ingredients`
--

CREATE TABLE `menu_item_ingredients` (
  `id` int(11) NOT NULL,
  `menu_item_id` int(11) NOT NULL,
  `ingredient_id` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `menu_item_ingredients`
--

INSERT INTO `menu_item_ingredients` (`id`, `menu_item_id`, `ingredient_id`) VALUES
(1, 10, 7);

-- --------------------------------------------------------

--
-- Table structure for table `orders`
--

CREATE TABLE `orders` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `reservation_id` int(11) DEFAULT NULL,
  `order_type` enum('Dine-in','Pre-order') DEFAULT 'Dine-in',
  `order_status` enum('Scheduled','Pending','Preparing','Served','Cancelled') DEFAULT 'Pending',
  `total_amount` decimal(10,2) DEFAULT 0.00,
  `payment_status` enum('Unpaid','Downpayment','Paid') DEFAULT 'Unpaid',
  `payment_method` enum('Cash','Card','Online','GCash','Bank Transfer') DEFAULT NULL,
  `order_notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `customer_name` varchar(100) DEFAULT NULL,
  `customer_email` varchar(100) DEFAULT NULL,
  `customer_phone` varchar(30) DEFAULT NULL,
  `pickup_date` date DEFAULT NULL,
  `pickup_time` time DEFAULT NULL,
  `deposit_percentage` decimal(5,2) NOT NULL DEFAULT 0.00,
  `required_deposit` decimal(10,2) NOT NULL DEFAULT 0.00,
  `reservation_fee_credit` decimal(10,2) NOT NULL DEFAULT 0.00,
  `amount_paid` decimal(10,2) NOT NULL DEFAULT 0.00,
  `remaining_balance` decimal(10,2) NOT NULL DEFAULT 0.00,
  `payment_verification_status` enum('Not Submitted','Pending','Verified','Rejected') NOT NULL DEFAULT 'Not Submitted',
  `payment_proof` varchar(255) DEFAULT NULL,
  `payment_verified_at` datetime DEFAULT NULL,
  `payment_verified_by` int(11) DEFAULT NULL,
  `payment_reference` varchar(100) DEFAULT NULL,
  `claimed_at` datetime DEFAULT NULL,
  `food_refund_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `food_refund_status` enum('Not Applicable','Pending','Processing','Refunded','Not Eligible') NOT NULL DEFAULT 'Not Applicable',
  `food_refunded_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `orders`
--

INSERT INTO `orders` (`id`, `user_id`, `reservation_id`, `order_type`, `order_status`, `total_amount`, `payment_status`, `payment_method`, `order_notes`, `created_at`, `customer_name`, `customer_email`, `customer_phone`, `pickup_date`, `pickup_time`, `deposit_percentage`, `required_deposit`, `reservation_fee_credit`, `amount_paid`, `remaining_balance`, `payment_verification_status`, `payment_proof`, `payment_verified_at`, `payment_verified_by`, `payment_reference`, `claimed_at`, `food_refund_amount`, `food_refund_status`, `food_refunded_at`) VALUES
(1, NULL, NULL, 'Pre-order', 'Served', 240.00, 'Unpaid', 'Online', NULL, '2026-11-20 09:42:00', 'Aeiou Manito', 'john.aeiou25@gmail.com', '09171120140', NULL, NULL, 0.00, 0.00, 0.00, 0.00, 0.00, 'Not Submitted', NULL, NULL, NULL, NULL, '2026-11-24 23:27:47', 0.00, 'Not Applicable', NULL),
(2, NULL, NULL, 'Pre-order', 'Cancelled', 370.00, 'Unpaid', 'Cash', NULL, '2026-11-20 09:42:51', 'Aeiou Manito', 'john.aeiou25@gmail.com', '09171120140', NULL, NULL, 0.00, 0.00, 0.00, 0.00, 0.00, 'Not Submitted', NULL, NULL, NULL, NULL, NULL, 0.00, 'Not Applicable', NULL),
(3, NULL, NULL, 'Pre-order', 'Served', 150.00, 'Unpaid', 'Cash', NULL, '2026-11-20 09:44:59', 'Aeiou Manito', 'john.aeiou25@gmail.com', '09171120140', NULL, NULL, 0.00, 0.00, 0.00, 0.00, 0.00, 'Not Submitted', NULL, NULL, NULL, NULL, '2026-11-25 00:49:42', 0.00, 'Not Applicable', NULL),
(4, NULL, NULL, 'Pre-order', 'Cancelled', 150.00, 'Unpaid', 'Cash', NULL, '2026-11-20 09:45:43', 'Aeiou Manito', 'john.aeiou25@gmail.com', '09171120140', NULL, NULL, 0.00, 0.00, 0.00, 0.00, 0.00, 'Not Submitted', NULL, NULL, NULL, NULL, NULL, 0.00, 'Not Applicable', NULL),
(5, NULL, NULL, 'Pre-order', 'Served', 90.00, 'Unpaid', 'Cash', NULL, '2026-11-20 10:56:55', 'andrea', 'john.aeiou25@gmail.com', '09171120140', NULL, NULL, 0.00, 0.00, 0.00, 0.00, 0.00, 'Not Submitted', NULL, NULL, NULL, NULL, '2026-11-25 00:49:38', 0.00, 'Not Applicable', NULL),
(6, NULL, 9, 'Dine-in', 'Scheduled', 770.00, 'Unpaid', 'GCash', 'Dine-in pre-order. Awaiting reservation check-in.', '2026-11-23 15:18:13', 'Aeiou Manito', 'john.aeiou25@gmail.com', '09171120140', NULL, NULL, 100.00, 770.00, 0.00, 0.00, 770.00, 'Rejected', 'uploads/payment_proofs/dinein_9_c56f85b2d33c9613.png', NULL, NULL, NULL, NULL, 0.00, 'Not Applicable', NULL),
(7, NULL, 10, 'Dine-in', 'Scheduled', 1470.00, 'Downpayment', 'GCash', 'Dine-in pre-order. Awaiting reservation check-in.', '2026-11-23 16:28:52', 'Aeiou Manito', 'john.aeiou25@gmail.com', '09171120140', NULL, NULL, 30.00, 441.00, 0.00, 441.00, 1029.00, 'Verified', 'uploads/payment_proofs/dinein_10_cce1faa1b3b05cc4.png', '2026-11-24 00:30:15', 1, NULL, NULL, 0.00, 'Not Applicable', NULL),
(8, NULL, NULL, 'Pre-order', 'Served', 480.00, 'Unpaid', 'Online', NULL, '2026-11-23 17:10:46', 'andrea', 'john.aeiou25@gmail.com', '09171120140', NULL, NULL, 0.00, 0.00, 0.00, 0.00, 0.00, 'Not Submitted', NULL, NULL, NULL, NULL, '2026-11-25 00:49:36', 0.00, 'Not Applicable', NULL),
(9, NULL, 12, 'Dine-in', 'Scheduled', 2240.00, 'Downpayment', 'GCash', 'Dine-in pre-order. Awaiting reservation check-in.', '2026-11-23 17:23:33', 'Aeiou Manito', 'john.aeiou25@gmail.com', '09171120140', NULL, NULL, 30.00, 672.00, 0.00, 672.00, 1568.00, 'Verified', 'uploads/payment_proofs/dinein_12_7cf3fc11afe88d95.png', '2026-11-24 01:26:48', 1, NULL, NULL, 0.00, 'Not Applicable', NULL),
(10, NULL, 23, 'Dine-in', 'Scheduled', 2510.00, 'Unpaid', NULL, 'Food payment is payable on-site through QR Payment or Cash. Verified reservation fee is credited toward the food bill.', '2026-11-24 07:38:44', 'Aeiou Manito', 'john.aeiou25@gmail.com', '09171120140', NULL, NULL, 0.00, 0.00, 0.00, 0.00, 2510.00, 'Not Submitted', NULL, NULL, NULL, NULL, NULL, 0.00, 'Not Applicable', NULL),
(11, NULL, 25, 'Dine-in', 'Served', 3450.00, 'Downpayment', 'GCash', 'Food payment is payable on-site through QR Payment or Cash. Verified reservation fee is credited toward the food bill.', '2026-11-24 07:53:19', 'Aeiou Manito', 'john.aeiou25@gmail.com', '09171120140', NULL, NULL, 0.00, 0.00, 3400.00, 3400.00, 50.00, 'Verified', 'uploads/payment_proofs/reservation_25_0513e94df3065426.png', '2026-11-24 15:59:37', 1, '1234567', NULL, 0.00, 'Not Applicable', NULL),
(12, NULL, 26, 'Dine-in', 'Scheduled', 3520.00, 'Unpaid', 'GCash', 'Food payment is payable on-site through QR Payment or Cash. Verified reservation fee is credited toward the food bill.', '2026-11-24 08:40:13', 'Aeiou Manito', 'john.aeiou25@gmail.com', '09171120140', NULL, NULL, 0.00, 0.00, 0.00, 0.00, 3520.00, 'Pending', 'uploads/payment_proofs/reservation_26_42e034949dcb4830.png', NULL, NULL, '123456', NULL, 0.00, 'Not Applicable', NULL),
(13, NULL, 27, 'Dine-in', 'Scheduled', 4490.00, 'Unpaid', 'GCash', 'Food payment is payable on-site through QR Payment or Cash. Verified reservation fee is credited toward the food bill.', '2026-11-24 10:18:37', 'Aeiou Manito', 'john.aeiou25@gmail.com', '09171120140', NULL, NULL, 0.00, 0.00, 0.00, 0.00, 4490.00, 'Pending', 'uploads/payment_proofs/reservation_27_97bb76b7151ac11a.png', NULL, NULL, '111111234567', NULL, 0.00, 'Not Applicable', NULL),
(14, NULL, 28, 'Dine-in', 'Cancelled', 3670.00, 'Unpaid', NULL, 'Food payment is payable on-site through QR Payment or Cash. Verified reservation fee is credited toward the food bill.', '2026-11-24 16:31:05', 'Juan Dela Cruz', 'juan.delacruz@example.com', '09171234567', NULL, NULL, 0.00, 0.00, 0.00, 0.00, 3670.00, 'Not Submitted', NULL, NULL, NULL, NULL, NULL, 0.00, 'Not Applicable', NULL),
(15, NULL, 30, 'Dine-in', 'Served', 5590.00, 'Paid', 'Cash', 'Food payment option: online_downpayment. Reservation fee and food payment are submitted together when online payment is required.', '2026-11-25 04:47:55', 'Johm Dela Cruz', 'johm.delacruz@example.com', '09171234567', NULL, NULL, 30.00, 1677.00, 3100.00, 5590.00, 0.00, 'Verified', 'uploads/payment_proofs/payment_30_ddee1a98608ea778.png', '2026-11-25 12:49:06', 1, '1234567', '2026-11-25 12:52:42', 0.00, 'Not Applicable', NULL),
(16, NULL, 33, 'Dine-in', 'Served', 960.00, 'Downpayment', 'Cash', 'Food payment option: online_downpayment. Reservation fee and food payment are submitted together when online payment is required.', '2026-11-25 16:21:23', 'Aldrich Dela Cruz', 'aldrich.delacruz@example.com', '09171234567', NULL, NULL, 30.00, 138.00, 500.00, 776.00, 184.00, 'Verified', 'uploads/payment_proofs/payment_33_96782c29ff19f85e.png', '2026-11-26 00:22:34', 1, '1234567', '2026-11-26 00:31:48', 0.00, 'Not Applicable', NULL),
(17, 1, 34, 'Dine-in', 'Scheduled', 2550.00, 'Unpaid', 'GCash', 'Food payment option: online_full. Reservation fee and food payment are submitted together when online payment is required.', '2026-11-26 07:34:26', 'John Aeiou Manito', 'john@gmail.com', '05648795231', NULL, NULL, 100.00, 2550.00, 0.00, 0.00, 2550.00, 'Pending', 'uploads/payment_proofs/payment_34_4b2aeb09def7843d.png', NULL, NULL, '1150545', NULL, 0.00, 'Not Applicable', NULL),
(18, 1, 35, 'Dine-in', 'Scheduled', 1610.00, 'Downpayment', 'GCash', 'Food payment option: online_downpayment. Reservation fee and food payment are submitted together when online payment is required.', '2026-11-26 09:46:09', 'John Aeiou Manito', 'john@gmail.com', '05648795231', NULL, NULL, 30.00, 483.00, 0.00, 483.00, 1127.00, 'Verified', 'uploads/payment_proofs/payment_35_5e05ec8401121bf3.png', '2026-11-26 17:51:13', 1, '1234567', NULL, 0.00, 'Not Applicable', NULL),
(19, 1, 36, 'Dine-in', 'Scheduled', 1830.00, 'Downpayment', 'GCash', 'Food payment option: online_downpayment. Reservation fee and food payment are submitted together when online payment is required.', '2026-11-26 09:47:12', 'John Aeiou Manito', 'john@gmail.com', '05648795231', NULL, NULL, 30.00, 549.00, 0.00, 549.00, 1281.00, 'Verified', 'uploads/payment_proofs/payment_36_cc3957b1d624bcae.png', '2026-11-26 17:51:04', 1, '1234567', NULL, 0.00, 'Not Applicable', NULL),
(20, 1, 39, 'Dine-in', 'Scheduled', 12590.00, 'Downpayment', 'GCash', 'Food payment option: online_downpayment. Reservation fee and food payment are submitted together when online payment is required.', '2026-11-26 15:14:51', 'John Aeiou Manito', 'john@gmail.com', '05648795231', NULL, NULL, 30.00, 2847.00, 3100.00, 5947.00, 6643.00, 'Verified', 'uploads/payment_proofs/payment_39_2eb8859314c0f376.png', '2026-11-26 23:16:01', 1, '123456', NULL, 2847.00, 'Refunded', '2026-11-26 23:39:49'),
(21, 2, 45, 'Dine-in', 'Pending', 1150.00, 'Paid', 'GCash', 'Food payment option: online_full. Reservation fee and food payment are submitted together when online payment is required.', '2026-11-28 02:53:02', 'dea', 'dea@gmail.com', '09875461234', NULL, NULL, 100.00, 1150.00, 0.00, 1150.00, 0.00, 'Verified', 'uploads/payment_proofs/payment_45_08e8f88b4a0aa57f.png', '2026-11-28 10:59:01', 1, '7639264528', NULL, 0.00, 'Not Applicable', NULL),
(22, 2, 46, 'Dine-in', 'Pending', 1270.00, 'Unpaid', 'Cash', 'Food payment option: onsite_cash. Reservation fee and food payment are submitted together when online payment is required.', '2026-11-28 03:02:55', 'dea', 'dea@gmail.com', '2142543241', NULL, NULL, 0.00, 0.00, 0.00, 0.00, 1270.00, 'Not Submitted', NULL, NULL, NULL, NULL, NULL, 0.00, 'Not Applicable', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `order_items`
--

CREATE TABLE `order_items` (
  `id` int(11) NOT NULL,
  `order_id` int(11) NOT NULL,
  `menu_item_id` int(11) NOT NULL,
  `quantity` int(11) NOT NULL,
  `item_price` decimal(10,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `order_items`
--

INSERT INTO `order_items` (`id`, `order_id`, `menu_item_id`, `quantity`, `item_price`) VALUES
(1, 1, 5, 1, 90.00),
(2, 1, 4, 1, 150.00),
(3, 2, 5, 1, 90.00),
(4, 2, 1, 1, 280.00),
(5, 3, 4, 1, 150.00),
(6, 4, 4, 1, 150.00),
(7, 5, 5, 1, 90.00),
(8, 6, 4, 1, 150.00),
(9, 6, 5, 2, 90.00),
(10, 6, 3, 2, 220.00),
(11, 7, 4, 3, 150.00),
(12, 7, 5, 3, 90.00),
(13, 7, 2, 3, 250.00),
(14, 8, 4, 2, 150.00),
(15, 8, 5, 2, 90.00),
(16, 9, 4, 3, 150.00),
(17, 9, 5, 5, 90.00),
(18, 9, 2, 2, 250.00),
(19, 9, 1, 3, 280.00),
(20, 10, 14, 8, 90.00),
(21, 10, 5, 2, 90.00),
(22, 10, 3, 2, 220.00),
(23, 10, 8, 1, 520.00),
(24, 10, 6, 1, 650.00),
(25, 11, 9, 3, 220.00),
(26, 11, 13, 3, 150.00),
(27, 11, 6, 2, 650.00),
(28, 11, 8, 2, 520.00),
(29, 12, 9, 2, 220.00),
(30, 12, 11, 2, 180.00),
(31, 12, 10, 3, 380.00),
(32, 12, 4, 2, 150.00),
(33, 12, 14, 7, 90.00),
(34, 12, 6, 1, 650.00),
(35, 13, 9, 2, 220.00),
(36, 13, 10, 6, 380.00),
(37, 13, 13, 4, 150.00),
(38, 13, 6, 1, 650.00),
(39, 13, 8, 1, 520.00),
(40, 14, 11, 3, 180.00),
(41, 14, 10, 2, 380.00),
(42, 14, 4, 1, 150.00),
(43, 14, 14, 3, 90.00),
(44, 14, 6, 3, 650.00),
(45, 15, 13, 1, 150.00),
(46, 15, 9, 3, 220.00),
(47, 15, 14, 5, 90.00),
(48, 15, 6, 5, 650.00),
(49, 15, 1, 2, 280.00),
(50, 15, 8, 1, 520.00),
(51, 16, 11, 2, 180.00),
(52, 16, 9, 1, 220.00),
(53, 16, 10, 1, 380.00),
(54, 17, 9, 1, 220.00),
(55, 17, 10, 1, 380.00),
(56, 17, 6, 3, 650.00),
(57, 18, 9, 3, 220.00),
(58, 18, 13, 2, 150.00),
(59, 18, 6, 1, 650.00),
(60, 19, 9, 4, 220.00),
(61, 19, 13, 2, 150.00),
(62, 19, 6, 1, 650.00),
(63, 20, 8, 4, 520.00),
(64, 20, 1, 1, 280.00),
(65, 20, 7, 4, 450.00),
(66, 20, 6, 6, 650.00),
(67, 20, 9, 5, 220.00),
(68, 20, 10, 5, 380.00),
(69, 20, 14, 17, 90.00),
(70, 21, 16, 2, 250.00),
(71, 21, 6, 1, 650.00),
(72, 22, 9, 2, 220.00),
(73, 22, 14, 2, 90.00),
(74, 22, 6, 1, 650.00);

-- --------------------------------------------------------

--
-- Table structure for table `payments`
--

CREATE TABLE `payments` (
  `id` int(11) NOT NULL,
  `order_id` int(11) DEFAULT NULL,
  `reservation_id` int(11) DEFAULT NULL,
  `amount` decimal(10,2) NOT NULL,
  `payment_method` enum('Cash','Card','Online') NOT NULL,
  `payment_status` enum('Pending','Completed','Failed') DEFAULT 'Pending',
  `transaction_reference` varchar(150) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `reservations`
--

CREATE TABLE `reservations` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `table_id` int(11) NOT NULL,
  `reservation_date` date NOT NULL,
  `reservation_time` time NOT NULL,
  `guest_count` int(11) NOT NULL,
  `reservation_fee` decimal(10,2) DEFAULT 0.00,
  `status` enum('Pending','Confirmed','Seated','Cancelled','No-show','Completed') DEFAULT 'Pending',
  `special_request` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `customer_name` varchar(100) DEFAULT NULL,
  `customer_email` varchar(100) DEFAULT NULL,
  `customer_phone` varchar(30) DEFAULT NULL,
  `reservation_fee_paid_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `reservation_fee_payment_status` enum('Not Required','Unpaid','Pending','Verified','Rejected') NOT NULL DEFAULT 'Unpaid',
  `reservation_fee_payment_method` enum('Cash','Card','Online','GCash','Bank Transfer') DEFAULT NULL,
  `reservation_fee_payment_proof` varchar(255) DEFAULT NULL,
  `reservation_fee_verified_at` datetime DEFAULT NULL,
  `reservation_fee_verified_by` int(11) DEFAULT NULL,
  `outside_food_acknowledged` tinyint(1) NOT NULL DEFAULT 0,
  `booking_type` enum('Reservation Only','Dine-in Pre-order') NOT NULL DEFAULT 'Reservation Only',
  `reservation_fee_payment_reference` varchar(100) DEFAULT NULL,
  `completed_at` datetime DEFAULT NULL,
  `cancellation_fee_status` varchar(30) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `reservations`
--

INSERT INTO `reservations` (`id`, `user_id`, `table_id`, `reservation_date`, `reservation_time`, `guest_count`, `reservation_fee`, `status`, `special_request`, `created_at`, `customer_name`, `customer_email`, `customer_phone`, `reservation_fee_paid_amount`, `reservation_fee_payment_status`, `reservation_fee_payment_method`, `reservation_fee_payment_proof`, `reservation_fee_verified_at`, `reservation_fee_verified_by`, `outside_food_acknowledged`, `booking_type`, `reservation_fee_payment_reference`, `completed_at`, `cancellation_fee_status`) VALUES
(9, NULL, 5, '2026-11-24', '14:05:00', 5, 500.00, 'Cancelled', '', '2026-11-23 15:04:13', 'Aeiou Manito', 'john.aeiou25@gmail.com', '09171120140', 0.00, 'Unpaid', NULL, NULL, NULL, NULL, 1, 'Dine-in Pre-order', NULL, NULL, NULL),
(10, NULL, 5, '2026-11-24', '17:30:00', 6, 500.00, 'No-show', '', '2026-11-23 16:28:10', 'Aeiou Manito', 'john.aeiou25@gmail.com', '09171120140', 0.00, 'Unpaid', NULL, NULL, NULL, NULL, 1, 'Dine-in Pre-order', NULL, NULL, NULL),
(12, NULL, 5, '2026-11-24', '12:00:00', 6, 500.00, 'Cancelled', '', '2026-11-23 17:22:38', 'Aeiou Manito', 'john.aeiou25@gmail.com', '09171120140', 0.00, 'Unpaid', NULL, NULL, NULL, NULL, 1, 'Dine-in Pre-order', NULL, NULL, NULL),
(13, NULL, 5, '2026-11-24', '14:00:00', 6, 500.00, 'Cancelled', '', '2026-11-24 04:32:23', 'charina', 'charina@gmail.com', '09286473821', 0.00, 'Unpaid', NULL, NULL, NULL, NULL, 1, 'Dine-in Pre-order', NULL, NULL, NULL),
(14, NULL, 5, '2026-11-24', '14:00:00', 6, 500.00, 'Cancelled', '', '2026-11-24 04:32:33', 'charina', 'charina@gmail.com', '09286473821', 0.00, 'Unpaid', NULL, NULL, NULL, NULL, 1, 'Dine-in Pre-order', NULL, NULL, NULL),
(15, NULL, 5, '2026-11-24', '14:00:00', 6, 500.00, 'Cancelled', '', '2026-11-24 04:32:46', 'charina', 'charina@gmail.com', '09286473821', 0.00, 'Unpaid', NULL, NULL, NULL, NULL, 1, 'Dine-in Pre-order', NULL, NULL, NULL),
(16, NULL, 5, '2026-11-24', '14:00:00', 6, 500.00, 'No-show', '', '2026-11-24 04:34:19', 'charina', 'charina@gmail.com', '09286473821', 0.00, 'Unpaid', NULL, NULL, NULL, NULL, 1, 'Dine-in Pre-order', NULL, NULL, NULL),
(17, NULL, 5, '2026-11-24', '14:00:00', 6, 500.00, 'Completed', '', '2026-11-24 04:36:10', 'charina', 'charina@gmail.com', '09286473821', 500.00, 'Verified', 'Bank Transfer', 'uploads/payment_proofs/reservation_17_6bd34406fc1f4ece.png', '2026-11-24 13:11:32', 1, 1, 'Dine-in Pre-order', NULL, '2026-11-26 17:58:20', NULL),
(18, NULL, 5, '2026-11-25', '20:20:00', 7, 500.00, 'Cancelled', '', '2026-11-24 05:20:46', 'charina', 'charina@gmail.com', '09286473821', 0.00, 'Unpaid', NULL, NULL, NULL, NULL, 1, 'Reservation Only', NULL, NULL, NULL),
(19, NULL, 5, '2026-11-25', '15:10:00', 7, 500.00, 'Cancelled', '', '2026-11-24 06:41:39', 'charina', 'charina@gmail.com', '09286473821', 0.00, 'Unpaid', NULL, NULL, NULL, NULL, 1, 'Reservation Only', NULL, NULL, NULL),
(20, NULL, 7, '2026-11-24', '17:00:00', 8, 500.00, 'No-show', '', '2026-11-24 06:58:05', 'charina', 'charina@gmail.com', '09286473821', 0.00, 'Unpaid', NULL, NULL, NULL, NULL, 1, 'Reservation Only', NULL, NULL, NULL),
(21, NULL, 5, '2026-11-24', '17:00:00', 7, 500.00, 'No-show', '', '2026-11-24 07:00:30', 'charina', 'charina@gmail.com', '09286473821', 0.00, 'Unpaid', NULL, NULL, NULL, NULL, 1, 'Reservation Only', NULL, NULL, NULL),
(22, NULL, 1, '2026-11-24', '17:00:00', 2, 0.00, 'Completed', '', '2026-11-24 07:01:21', 'charina', 'charina@gmail.com', '09286473821', 0.00, 'Unpaid', NULL, NULL, NULL, NULL, 1, 'Reservation Only', NULL, '2026-11-26 00:29:04', NULL),
(23, NULL, 1, '2026-11-24', '17:00:00', 2, 0.00, 'Completed', '', '2026-11-24 07:19:44', 'Aeiou Manito', 'john.aeiou25@gmail.com', '09171120140', 0.00, 'Not Required', NULL, NULL, NULL, NULL, 1, 'Reservation Only', NULL, '2026-11-26 17:58:24', NULL),
(24, NULL, 8, '2026-11-24', '18:00:00', 15, 2500.00, 'No-show', '', '2026-11-24 07:48:33', 'Aeiou Manito', 'john.aeiou25@gmail.com', '09171120140', 0.00, 'Unpaid', NULL, NULL, NULL, NULL, 1, 'Reservation Only', NULL, NULL, NULL),
(25, NULL, 8, '2026-11-24', '18:00:00', 18, 3400.00, 'Completed', '', '2026-11-24 07:49:30', 'Aeiou Manito', 'john.aeiou25@gmail.com', '09171120140', 3400.00, 'Verified', 'GCash', 'uploads/payment_proofs/reservation_25_0513e94df3065426.png', '2026-11-24 15:59:37', 1, 1, 'Reservation Only', '1234567', '2026-11-26 17:58:27', NULL),
(26, NULL, 5, '2026-11-25', '17:00:00', 7, 500.00, 'No-show', '', '2026-11-24 08:39:07', 'Aeiou Manito', 'john.aeiou25@gmail.com', '09171120140', 500.00, 'Verified', 'GCash', 'uploads/payment_proofs/reservation_26_42e034949dcb4830.png', '2026-11-24 23:53:22', 1, 1, 'Reservation Only', '123456', NULL, NULL),
(27, NULL, 9, '2026-11-24', '22:00:00', 17, 3100.00, 'Completed', '', '2026-11-24 10:15:21', 'Aeiou Manito', 'john.aeiou25@gmail.com', '09171120140', 3100.00, 'Verified', 'GCash', 'uploads/payment_proofs/reservation_27_97bb76b7151ac11a.png', '2026-11-25 00:52:34', 1, 1, 'Reservation Only', '111111234567', '2026-11-26 17:58:32', NULL),
(28, NULL, 1, '2026-11-26', '18:00:00', 2, 0.00, 'Completed', 'Window-side seating, if available.', '2026-11-24 16:24:18', 'Juan Dela Cruz', 'juan.delacruz@example.com', '09171234567', 0.00, 'Not Required', NULL, NULL, NULL, NULL, 1, 'Reservation Only', NULL, NULL, NULL),
(29, NULL, 2, '2026-11-26', '18:00:00', 2, 0.00, 'Completed', 'Window-side seating, if available.', '2026-11-25 04:10:33', 'Juan Dela Cruz', 'juan.delacruz@example.com', '09171234567', 0.00, 'Unpaid', NULL, NULL, NULL, NULL, 1, 'Reservation Only', NULL, '2026-11-26 00:31:15', NULL),
(30, NULL, 8, '2026-11-26', '18:00:00', 17, 3100.00, 'Completed', '', '2026-11-25 04:27:26', 'Johm Dela Cruz', 'johm.delacruz@example.com', '09171234567', 3100.00, 'Verified', 'GCash', 'uploads/payment_proofs/payment_30_ddee1a98608ea778.png', '2026-11-25 12:49:06', 1, 1, 'Reservation Only', '1234567', NULL, NULL),
(31, NULL, 3, '2026-11-26', '18:00:00', 2, 0.00, 'Completed', '', '2026-11-25 07:08:56', 'Andrea Mendoza', 'amendoza@example.com', '09171234567', 0.00, 'Unpaid', NULL, NULL, NULL, NULL, 1, 'Reservation Only', NULL, '2026-11-26 00:33:46', NULL),
(32, NULL, 4, '2026-11-26', '18:00:00', 2, 0.00, 'No-show', '', '2026-11-25 07:10:44', 'Andrea Mendoza', 'amendoza@example.com', '09171234567', 0.00, 'Unpaid', NULL, NULL, NULL, NULL, 1, 'Reservation Only', NULL, NULL, NULL),
(33, NULL, 5, '2026-11-27', '10:00:00', 6, 500.00, 'Completed', '', '2026-11-25 15:45:59', 'Aldrich Dela Cruz', 'aldrich.delacruz@example.com', '09171234567', 500.00, 'Verified', 'Bank Transfer', 'uploads/payment_proofs/payment_33_96782c29ff19f85e.png', '2026-11-26 00:21:54', 1, 1, 'Reservation Only', '1234567', '2026-11-26 00:32:39', NULL),
(34, 1, 2, '2026-11-26', '16:40:00', 2, 0.00, 'No-show', '', '2026-11-26 07:32:46', 'John Aeiou Manito', 'john@gmail.com', '05648795231', 0.00, 'Not Required', NULL, NULL, NULL, NULL, 1, 'Reservation Only', NULL, NULL, NULL),
(35, 1, 2, '2026-11-26', '18:50:00', 2, 0.00, 'No-show', '', '2026-11-26 09:45:26', 'John Aeiou Manito', 'john@gmail.com', '05648795231', 0.00, 'Not Required', NULL, NULL, NULL, NULL, 1, 'Reservation Only', NULL, NULL, NULL),
(36, 1, 1, '2026-11-27', '16:00:00', 2, 0.00, 'Cancelled', '', '2026-11-26 09:46:38', 'John Aeiou Manito', 'john@gmail.com', '05648795231', 0.00, 'Not Required', NULL, NULL, NULL, NULL, 1, 'Reservation Only', NULL, NULL, 'No Fee'),
(37, 1, 8, '2026-11-27', '10:00:00', 11, 2500.00, 'Cancelled', '', '2026-11-26 15:03:18', 'John Aeiou Manito', 'john@gmail.com', '05648795231', 0.00, 'Unpaid', NULL, NULL, NULL, NULL, 1, 'Reservation Only', NULL, NULL, 'Non-Refundable'),
(38, 1, 8, '2026-11-27', '12:10:00', 11, 2500.00, 'Cancelled', '', '2026-11-26 15:06:06', 'John Aeiou Manito', 'john@gmail.com', '05648795231', 0.00, 'Unpaid', NULL, NULL, NULL, NULL, 1, 'Reservation Only', NULL, NULL, 'Non-Refundable'),
(39, 1, 8, '2026-11-27', '10:00:00', 17, 3100.00, 'Cancelled', '', '2026-11-26 15:12:18', 'John Aeiou Manito', 'john@gmail.com', '05648795231', 3100.00, 'Verified', 'GCash', 'uploads/payment_proofs/payment_39_2eb8859314c0f376.png', '2026-11-26 23:16:01', 1, 1, 'Dine-in Pre-order', '123456', NULL, 'Non-Refundable'),
(40, 1, 5, '2026-11-27', '10:00:00', 7, 500.00, 'Cancelled', '', '2026-11-26 15:40:58', 'John Aeiou Manito', 'john@gmail.com', '05648795231', 0.00, 'Unpaid', NULL, NULL, NULL, NULL, 1, 'Reservation Only', NULL, NULL, 'Unpaid - Non-Refundable'),
(41, 1, 5, '2026-11-27', '12:10:00', 8, 500.00, 'Cancelled', '', '2026-11-26 15:57:44', 'John Aeiou Manito', 'john@gmail.com', '05648795231', 0.00, 'Unpaid', NULL, NULL, NULL, NULL, 1, 'Reservation Only', NULL, NULL, 'Unpaid - Non-Refundable'),
(42, 1, 5, '2026-11-27', '14:20:00', 8, 500.00, 'Cancelled', '', '2026-11-26 16:01:16', 'John Aeiou Manito', 'john@gmail.com', '05648795231', 0.00, 'Unpaid', NULL, NULL, NULL, NULL, 1, 'Reservation Only', NULL, NULL, 'Unpaid - Non-Refundable'),
(43, 1, 5, '2026-11-27', '10:00:00', 8, 500.00, 'No-show', '', '2026-11-26 16:21:11', 'John Aeiou Manito', 'john@gmail.com', '05648795231', 500.00, 'Verified', 'GCash', 'uploads/payment_proofs/payment_43_208d38b0a0988815.png', '2026-11-27 00:21:50', 1, 1, 'Reservation Only', '1234567', NULL, NULL),
(44, 1, 1, '2026-11-28', '10:00:00', 3, 0.00, 'Completed', '', '2026-11-27 05:39:44', 'John Aeiou Manito', 'john@gmail.com', '05648795231', 0.00, 'Not Required', NULL, NULL, NULL, NULL, 1, 'Reservation Only', NULL, '2026-11-30 10:53:39', NULL),
(45, 2, 3, '2026-11-28', '12:40:00', 2, 0.00, 'Completed', '', '2026-11-28 02:53:02', 'dea', 'dea@gmail.com', '09875461234', 0.00, 'Not Required', NULL, NULL, NULL, NULL, 1, 'Dine-in Pre-order', NULL, '2026-11-30 10:53:25', NULL),
(46, 2, 2, '2026-11-28', '12:10:00', 2, 0.00, 'Completed', '', '2026-11-28 03:02:55', 'dea', 'dea@gmail.com', '2142543241', 0.00, 'Not Required', NULL, NULL, NULL, NULL, 1, 'Dine-in Pre-order', NULL, '2026-11-30 10:53:31', NULL),
(47, 2, 1, '2026-12-01', '10:00:00', 2, 0.00, 'Pending', '', '2026-11-30 02:46:34', 'andeng', 'dea@gmail.com', '09152634678', 0.00, 'Not Required', NULL, NULL, NULL, NULL, 1, 'Reservation Only', NULL, NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `restaurant_tables`
--

CREATE TABLE `restaurant_tables` (
  `id` int(11) NOT NULL,
  `table_name` varchar(30) NOT NULL,
  `table_type` enum('Standard','Family','VIP') NOT NULL,
  `min_capacity` int(11) NOT NULL,
  `max_capacity` int(11) NOT NULL,
  `reservation_fee` decimal(10,2) DEFAULT 0.00,
  `status` enum('Available','Reserved','Occupied','Clean-up') DEFAULT 'Available'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `restaurant_tables`
--

INSERT INTO `restaurant_tables` (`id`, `table_name`, `table_type`, `min_capacity`, `max_capacity`, `reservation_fee`, `status`) VALUES
(1, 'S1', 'Standard', 2, 4, 0.00, 'Available'),
(2, 'S2', 'Standard', 2, 4, 0.00, 'Available'),
(3, 'S3', 'Standard', 2, 4, 0.00, 'Available'),
(4, 'S4', 'Standard', 2, 4, 0.00, 'Available'),
(5, 'F1', 'Family', 5, 8, 500.00, 'Available'),
(6, 'F2', 'Family', 5, 8, 500.00, 'Available'),
(7, 'F3', 'Family', 5, 8, 500.00, 'Available'),
(8, 'VIP Room 1', 'VIP', 1, 20, 2500.00, 'Available'),
(9, 'VIP Room 2', 'VIP', 1, 20, 2500.00, 'Available');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `full_name` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('manager','kitchen','admin') NOT NULL DEFAULT 'manager',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `full_name`, `email`, `password`, `role`, `created_at`) VALUES
(1, 'Bella Vista Admin', 'admin@bellavista.com', '$2y$10$4wUla8ZJ44m2lwmbFb6d9.2/MV0UMMeSejFC0FA8BrbSlGQ7vDzOG', 'admin', '2026-11-20 09:53:51'),
(2, 'Kitchen Staff', 'kitchen@bellavista.com', '$2y$10$OOZkZwKZw8uOG.ApWwbEzuOD64oUjwkM7w72MC3VwAJUbAgy3SYG6', 'kitchen', '2026-11-20 10:51:10');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `allergens`
--
ALTER TABLE `allergens`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `allergen_name` (`allergen_name`);

--
-- Indexes for table `categories`
--
ALTER TABLE `categories`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `customer_accounts`
--
ALTER TABLE `customer_accounts`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_customer_email` (`email`);

--
-- Indexes for table `ingredients`
--
ALTER TABLE `ingredients`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `ingredient_name` (`ingredient_name`);

--
-- Indexes for table `ingredient_allergens`
--
ALTER TABLE `ingredient_allergens`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `ingredient_id` (`ingredient_id`,`allergen_id`),
  ADD KEY `allergen_id` (`allergen_id`);

--
-- Indexes for table `leftovers`
--
ALTER TABLE `leftovers`
  ADD PRIMARY KEY (`id`),
  ADD KEY `menu_item_id` (`menu_item_id`),
  ADD KEY `recorded_by` (`recorded_by`);

--
-- Indexes for table `menu_items`
--
ALTER TABLE `menu_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `category_id` (`category_id`);

--
-- Indexes for table `menu_item_ingredients`
--
ALTER TABLE `menu_item_ingredients`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `menu_item_id` (`menu_item_id`,`ingredient_id`),
  ADD KEY `ingredient_id` (`ingredient_id`);

--
-- Indexes for table `orders`
--
ALTER TABLE `orders`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `reservation_id` (`reservation_id`);

--
-- Indexes for table `order_items`
--
ALTER TABLE `order_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `order_id` (`order_id`),
  ADD KEY `menu_item_id` (`menu_item_id`);

--
-- Indexes for table `payments`
--
ALTER TABLE `payments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `order_id` (`order_id`),
  ADD KEY `reservation_id` (`reservation_id`);

--
-- Indexes for table `reservations`
--
ALTER TABLE `reservations`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `table_id` (`table_id`);

--
-- Indexes for table `restaurant_tables`
--
ALTER TABLE `restaurant_tables`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `table_name` (`table_name`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `allergens`
--
ALTER TABLE `allergens`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `categories`
--
ALTER TABLE `categories`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `customer_accounts`
--
ALTER TABLE `customer_accounts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `ingredients`
--
ALTER TABLE `ingredients`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `ingredient_allergens`
--
ALTER TABLE `ingredient_allergens`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `leftovers`
--
ALTER TABLE `leftovers`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `menu_items`
--
ALTER TABLE `menu_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=17;

--
-- AUTO_INCREMENT for table `menu_item_ingredients`
--
ALTER TABLE `menu_item_ingredients`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `orders`
--
ALTER TABLE `orders`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=23;

--
-- AUTO_INCREMENT for table `order_items`
--
ALTER TABLE `order_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=75;

--
-- AUTO_INCREMENT for table `payments`
--
ALTER TABLE `payments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `reservations`
--
ALTER TABLE `reservations`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=48;

--
-- AUTO_INCREMENT for table `restaurant_tables`
--
ALTER TABLE `restaurant_tables`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `ingredient_allergens`
--
ALTER TABLE `ingredient_allergens`
  ADD CONSTRAINT `ingredient_allergens_ibfk_1` FOREIGN KEY (`ingredient_id`) REFERENCES `ingredients` (`id`),
  ADD CONSTRAINT `ingredient_allergens_ibfk_2` FOREIGN KEY (`allergen_id`) REFERENCES `allergens` (`id`);

--
-- Constraints for table `leftovers`
--
ALTER TABLE `leftovers`
  ADD CONSTRAINT `leftovers_ibfk_1` FOREIGN KEY (`menu_item_id`) REFERENCES `menu_items` (`id`),
  ADD CONSTRAINT `leftovers_ibfk_2` FOREIGN KEY (`recorded_by`) REFERENCES `users` (`id`);

--
-- Constraints for table `menu_items`
--
ALTER TABLE `menu_items`
  ADD CONSTRAINT `menu_items_ibfk_1` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`);

--
-- Constraints for table `menu_item_ingredients`
--
ALTER TABLE `menu_item_ingredients`
  ADD CONSTRAINT `menu_item_ingredients_ibfk_1` FOREIGN KEY (`menu_item_id`) REFERENCES `menu_items` (`id`),
  ADD CONSTRAINT `menu_item_ingredients_ibfk_2` FOREIGN KEY (`ingredient_id`) REFERENCES `ingredients` (`id`);

--
-- Constraints for table `orders`
--
ALTER TABLE `orders`
  ADD CONSTRAINT `orders_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `orders_ibfk_2` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`id`);

--
-- Constraints for table `order_items`
--
ALTER TABLE `order_items`
  ADD CONSTRAINT `order_items_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`),
  ADD CONSTRAINT `order_items_ibfk_2` FOREIGN KEY (`menu_item_id`) REFERENCES `menu_items` (`id`);

--
-- Constraints for table `payments`
--
ALTER TABLE `payments`
  ADD CONSTRAINT `payments_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`),
  ADD CONSTRAINT `payments_ibfk_2` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`id`);

--
-- Constraints for table `reservations`
--
ALTER TABLE `reservations`
  ADD CONSTRAINT `reservations_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `reservations_ibfk_2` FOREIGN KEY (`table_id`) REFERENCES `restaurant_tables` (`id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
