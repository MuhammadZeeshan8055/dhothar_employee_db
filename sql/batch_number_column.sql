-- Batch number column
-- Run once in phpMyAdmin / MySQL (optional if helper auto-adds it)

ALTER TABLE `add_employee_details`
  ADD COLUMN `batch_number` varchar(50) DEFAULT NULL AFTER `company_name`;
