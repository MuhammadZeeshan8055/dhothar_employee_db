-- Employee leave date ranges (run once in phpMyAdmin / MySQL)

CREATE TABLE IF NOT EXISTS `employee_leave` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `employee_id` int(11) NOT NULL,
  `leave_from` date NOT NULL,
  `leave_to` date NOT NULL,
  `reason` varchar(255) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_employee` (`employee_id`),
  KEY `idx_leave_dates` (`leave_from`, `leave_to`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
