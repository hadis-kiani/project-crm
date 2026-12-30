-- ============================================================================
-- ClinicCRM — V001_initial_schema
-- منبع اجرایی نصاب تحت وب (cPanel / MySQL 5.7+ / MariaDB 10.4+)
-- Engine: InnoDB | Charset: utf8mb4 | Collation: utf8mb4_unicode_ci
-- مرجع مستندات: docs/02-database.md
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 1;

-- ----------------------------------------------------------------------------
-- 1. مهاجرت‌ها
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `schema_migrations` (
  `version`     VARCHAR(32)  NOT NULL,
  `name`        VARCHAR(180) NOT NULL,
  `checksum`    CHAR(64)     NULL,
  `applied_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`version`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. نقش‌ها و مجوزها (RBAC)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `roles` (
  `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `slug`        VARCHAR(60)  NOT NULL,
  `name_fa`     VARCHAR(120) NOT NULL,
  `description` VARCHAR(255) NULL,
  `is_system`   TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_roles_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `permissions` (
  `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `slug`        VARCHAR(100) NOT NULL,
  `name_fa`     VARCHAR(150) NOT NULL,
  `module`      VARCHAR(60)  NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_permissions_slug` (`slug`),
  KEY `idx_permissions_module` (`module`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `role_permissions` (
  `role_id`       BIGINT UNSIGNED NOT NULL,
  `permission_id` BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (`role_id`, `permission_id`),
  KEY `idx_rp_permission` (`permission_id`),
  CONSTRAINT `fk_rp_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rp_permission` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. کاربران، نشست‌ها و OTP
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
  `id`                   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `role_id`              BIGINT UNSIGNED NOT NULL,
  `full_name`            VARCHAR(150) NOT NULL,
  `mobile`               VARCHAR(20)  NOT NULL,
  `email`                VARCHAR(190) NULL,
  `password_hash`        VARCHAR(255) NOT NULL,
  `status`               ENUM('active','inactive','locked') NOT NULL DEFAULT 'active',
  `failed_login_attempts` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `locked_until`         DATETIME     NULL,
  `last_login_at`        DATETIME     NULL,
  `created_at`           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`           DATETIME     NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_mobile` (`mobile`),
  UNIQUE KEY `uq_users_email` (`email`),
  KEY `idx_users_role_status` (`role_id`, `status`),
  CONSTRAINT `fk_users_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `user_sessions` (
  `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`    BIGINT UNSIGNED NOT NULL,
  `token_hash` CHAR(64)     NOT NULL,
  `expires_at` DATETIME     NOT NULL,
  `ip_address` VARCHAR(45)  NULL,
  `user_agent` VARCHAR(255) NULL,
  `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_sessions_token` (`token_hash`),
  KEY `idx_sessions_user` (`user_id`),
  KEY `idx_sessions_expires` (`expires_at`),
  CONSTRAINT `fk_sessions_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `otp_codes` (
  `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`    BIGINT UNSIGNED NULL,
  `mobile`     VARCHAR(20)  NOT NULL,
  `code_hash`  CHAR(64)     NOT NULL,
  `purpose`    VARCHAR(40)  NOT NULL DEFAULT 'login',
  `expires_at` DATETIME     NOT NULL,
  `used_at`    DATETIME     NULL,
  `attempts`   TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_otp_mobile_purpose` (`mobile`, `purpose`, `expires_at`),
  CONSTRAINT `fk_otp_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. مشتریان و پرسنل
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `customers` (
  `id`                   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`              BIGINT UNSIGNED NULL,
  `full_name`            VARCHAR(150) NOT NULL,
  `mobile`               VARCHAR(20)  NOT NULL,
  `email`                VARCHAR(190) NULL,
  `national_code`        CHAR(10)     NULL,
  `address`              TEXT         NULL,
  `city`                 VARCHAR(100) NULL,
  `notes`                TEXT         NULL,
  `max_unvisited_override` TINYINT UNSIGNED NULL COMMENT 'پوشش سقف سراسری حیوان ویزیت‌نشده برای این مشتری',
  `status`               ENUM('active','blocked') NOT NULL DEFAULT 'active',
  `created_by`           BIGINT UNSIGNED NULL,
  `created_at`           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`           DATETIME     NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_customers_mobile` (`mobile`),
  UNIQUE KEY `uq_customers_user` (`user_id`),
  UNIQUE KEY `uq_customers_national_code` (`national_code`),
  KEY `idx_customers_status_created` (`status`, `created_at`),
  CONSTRAINT `fk_customers_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_customers_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `staff` (
  `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`     BIGINT UNSIGNED NOT NULL,
  `specialty`   VARCHAR(120) NULL COMMENT 'تخصص پزشک',
  `license_no`  VARCHAR(60)  NULL,
  `bio`         TEXT         NULL,
  `calendar_color` VARCHAR(16) NOT NULL DEFAULT '#0d6efd',
  `is_vet`      TINYINT(1)   NOT NULL DEFAULT 1,
  `is_active`   TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`  DATETIME     NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_staff_user` (`user_id`),
  CONSTRAINT `fk_staff_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `staff_working_hours` (
  `id`            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `staff_id`      BIGINT UNSIGNED NOT NULL,
  `weekday`       TINYINT UNSIGNED NOT NULL COMMENT '0=یکشنبه … 6=شنبه',
  `start_time`    TIME         NOT NULL,
  `end_time`      TIME         NOT NULL,
  `is_off`        TINYINT(1)   NOT NULL DEFAULT 0,
  `slot_minutes`  SMALLINT UNSIGNED NOT NULL DEFAULT 30,
  `buffer_minutes` SMALLINT UNSIGNED NOT NULL DEFAULT 10,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_working_hours_staff_day` (`staff_id`, `weekday`),
  CONSTRAINT `fk_wh_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `staff_blocked_times` (
  `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `staff_id`   BIGINT UNSIGNED NOT NULL,
  `start_at`   DATETIME     NOT NULL,
  `end_at`     DATETIME     NOT NULL,
  `reason`     VARCHAR(255) NULL,
  `created_by` BIGINT UNSIGNED NULL,
  `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_blocked_staff_start` (`staff_id`, `start_at`),
  CONSTRAINT `fk_blocked_staff` FOREIGN KEY (`staff_id`) REFERENCES `staff` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. حیوانات و حساسیت‌ها (وضعیت ویزیت‌نشده)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `animals` (
  `id`                   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `customer_id`          BIGINT UNSIGNED NOT NULL,
  `name`                 VARCHAR(100) NOT NULL,
  `species`              ENUM('dog','cat','bird','rodent','reptile','fish','other') NOT NULL DEFAULT 'dog',
  `breed`                VARCHAR(100) NULL,
  `gender`               ENUM('male','female','unknown') NOT NULL DEFAULT 'unknown',
  `birth_date`           DATE         NULL,
  `estimated_age_months` SMALLINT UNSIGNED NULL,
  `weight_kg`            DECIMAL(6,2) NULL,
  `color_marks`          VARCHAR(255) NULL,
  `microchip_no`         VARCHAR(64)  NULL,
  `has_allergies`        TINYINT(1)   NOT NULL DEFAULT 0,
  `allergies`            TEXT         NULL COMMENT 'خلاصه حساسیت‌ها از فرم مودال',
  `chronic_conditions`   TEXT         NULL,
  `photo_path`           VARCHAR(255) NULL,
  `photo_thumb_path`     VARCHAR(255) NULL,
  `status`               ENUM('unvisited','visited') NOT NULL DEFAULT 'unvisited'
                         COMMENT 'unvisited تا زمانی که هیچ پزشکی ویزیت نهایی‌شده ثبت نکند',
  `source`               ENUM('customer_panel','staff_panel') NOT NULL DEFAULT 'customer_panel',
  `created_by`           BIGINT UNSIGNED NULL,
  `first_visit_at`       DATETIME     NULL,
  `last_visit_at`        DATETIME     NULL,
  `visit_count`          SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `created_at`           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`           DATETIME     NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_animals_microchip` (`microchip_no`),
  KEY `idx_animals_customer_status` (`customer_id`, `status`),
  KEY `idx_animals_status_created` (`status`, `created_at`),
  KEY `idx_animals_customer_name` (`customer_id`, `name`),
  CONSTRAINT `fk_animals_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_animals_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `animal_allergies` (
  `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `animal_id`  BIGINT UNSIGNED NOT NULL,
  `allergen`   VARCHAR(150) NOT NULL,
  `reaction`   VARCHAR(255) NULL,
  `severity`   ENUM('mild','moderate','severe') NOT NULL DEFAULT 'mild',
  `notes`      TEXT         NULL,
  `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_allergies_animal` (`animal_id`),
  CONSTRAINT `fk_allergies_animal` FOREIGN KEY (`animal_id`) REFERENCES `animals` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. خدمات و محصولات
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `services` (
  `id`               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name_fa`          VARCHAR(150) NOT NULL,
  `category`         VARCHAR(80)  NULL,
  `duration_minutes` SMALLINT UNSIGNED NOT NULL DEFAULT 30,
  `default_price`    DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `description`      TEXT         NULL,
  `is_active`        TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at`       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_services_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `products` (
  `id`            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name_fa`       VARCHAR(150) NOT NULL,
  `sku`           VARCHAR(80)  NOT NULL,
  `category`      ENUM('drug','vaccine','food','supply') NOT NULL DEFAULT 'drug',
  `unit`          VARCHAR(30)  NOT NULL DEFAULT 'عدد',
  `unit_price`    DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `cost_price`    DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `stock_qty`     INT UNSIGNED NOT NULL DEFAULT 0,
  `reorder_level` INT UNSIGNED NOT NULL DEFAULT 5,
  `expiry_date`   DATE         NULL,
  `is_active`     TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`    DATETIME     NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_products_sku` (`sku`),
  KEY `idx_products_category_active` (`category`, `is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. نوبت‌دهی (بافر استراحت)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `appointments` (
  `id`                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `customer_id`         BIGINT UNSIGNED NOT NULL,
  `animal_id`           BIGINT UNSIGNED NOT NULL,
  `vet_id`              BIGINT UNSIGNED NOT NULL,
  `service_id`          BIGINT UNSIGNED NULL,
  `scheduled_start`     DATETIME     NOT NULL,
  `scheduled_end`       DATETIME     NOT NULL,
  `duration_minutes`    SMALLINT UNSIGNED NOT NULL DEFAULT 30,
  `buffer_minutes`      SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'اسنپ‌شات بافر لحظه رزرو',
  `status`              ENUM('pending','confirmed','in_progress','completed','cancelled','no_show')
                        NOT NULL DEFAULT 'pending',
  `calendar_preference` ENUM('jalali','gregorian') NOT NULL DEFAULT 'jalali',
  `source`              ENUM('customer_panel','staff_panel','phone') NOT NULL DEFAULT 'customer_panel',
  `reason`              VARCHAR(255) NULL,
  `notes`               TEXT         NULL,
  `cancel_reason`       VARCHAR(255) NULL,
  `cancelled_at`        DATETIME     NULL,
  `cancelled_by`        BIGINT UNSIGNED NULL,
  `created_by`          BIGINT UNSIGNED NULL,
  `created_at`          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`          DATETIME     NULL,
  PRIMARY KEY (`id`),
  KEY `idx_appointments_vet_start` (`vet_id`, `scheduled_start`, `status`),
  KEY `idx_appointments_start_status` (`scheduled_start`, `status`),
  KEY `idx_appointments_animal` (`animal_id`, `scheduled_start`),
  KEY `idx_appointments_customer` (`customer_id`, `scheduled_start`),
  CONSTRAINT `fk_appt_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_appt_animal` FOREIGN KEY (`animal_id`) REFERENCES `animals` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_appt_vet` FOREIGN KEY (`vet_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_appt_service` FOREIGN KEY (`service_id`) REFERENCES `services` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_appt_canceller` FOREIGN KEY (`cancelled_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_appt_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `appointment_logs` (
  `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `appointment_id` BIGINT UNSIGNED NOT NULL,
  `from_status`    VARCHAR(30)  NULL,
  `to_status`      VARCHAR(30)  NOT NULL,
  `note`           VARCHAR(255) NULL,
  `changed_by`     BIGINT UNSIGNED NULL,
  `created_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_appt_logs_appt` (`appointment_id`, `created_at`),
  CONSTRAINT `fk_appt_logs_appt` FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_appt_logs_user` FOREIGN KEY (`changed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. ویزیت و پرونده پزشکی
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `visits` (
  `id`              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `appointment_id`  BIGINT UNSIGNED NULL,
  `animal_id`       BIGINT UNSIGNED NOT NULL,
  `customer_id`     BIGINT UNSIGNED NOT NULL,
  `vet_id`          BIGINT UNSIGNED NOT NULL,
  `visit_at`        DATETIME     NOT NULL,
  `visit_type`      ENUM('consultation','vaccination','grooming','surgery','follow_up','emergency','checkup')
                    NOT NULL DEFAULT 'consultation',
  `chief_complaint` TEXT         NULL,
  `diagnosis`       TEXT         NULL,
  `treatment_plan`  TEXT         NULL,
  `clinical_notes`  TEXT         NULL,
  `temperature_c`   DECIMAL(4,1) NULL,
  `weight_kg`       DECIMAL(6,2) NULL,
  `heart_rate`      SMALLINT UNSIGNED NULL,
  `follow_up_at`    DATETIME     NULL,
  `status`          ENUM('draft','finalized') NOT NULL DEFAULT 'draft'
                    COMMENT 'فقط finalized وضعیت حیوان را به visited تغییر می‌دهد',
  `created_by`      BIGINT UNSIGNED NULL,
  `created_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      DATETIME     NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_visits_appointment` (`appointment_id`),
  KEY `idx_visits_animal_at` (`animal_id`, `visit_at`),
  KEY `idx_visits_vet_at` (`vet_id`, `visit_at`),
  CONSTRAINT `fk_visits_appt` FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_visits_animal` FOREIGN KEY (`animal_id`) REFERENCES `animals` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_visits_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_visits_vet` FOREIGN KEY (`vet_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_visits_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `visit_items` (
  `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `visit_id`       BIGINT UNSIGNED NOT NULL,
  `item_type`      ENUM('service','drug','vaccine','lab') NOT NULL DEFAULT 'service',
  `ref_id`         BIGINT UNSIGNED NULL,
  `ref_name`       VARCHAR(180) NOT NULL,
  `quantity`       DECIMAL(10,2) NOT NULL DEFAULT 1.00,
  `unit_price`     DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `discount_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `total_price`    DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `notes`          VARCHAR(255) NULL,
  PRIMARY KEY (`id`),
  KEY `idx_visit_items_visit` (`visit_id`),
  KEY `idx_visit_items_ref` (`item_type`, `ref_id`),
  CONSTRAINT `fk_vi_visit` FOREIGN KEY (`visit_id`) REFERENCES `visits` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `prescriptions` (
  `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `visit_id`       BIGINT UNSIGNED NOT NULL,
  `animal_id`      BIGINT UNSIGNED NOT NULL,
  `vet_id`         BIGINT UNSIGNED NOT NULL,
  `drug_name`      VARCHAR(180) NOT NULL,
  `dosage`         VARCHAR(120) NOT NULL,
  `frequency`      VARCHAR(120) NOT NULL,
  `duration_days`  SMALLINT UNSIGNED NULL,
  `instructions`   TEXT         NULL,
  `issued_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_rx_visit` (`visit_id`),
  KEY `idx_rx_animal` (`animal_id`, `issued_at`),
  CONSTRAINT `fk_rx_visit` FOREIGN KEY (`visit_id`) REFERENCES `visits` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rx_animal` FOREIGN KEY (`animal_id`) REFERENCES `animals` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_rx_vet` FOREIGN KEY (`vet_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `vaccinations` (
  `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `animal_id`      BIGINT UNSIGNED NOT NULL,
  `visit_id`       BIGINT UNSIGNED NULL,
  `vet_id`         BIGINT UNSIGNED NOT NULL,
  `vaccine_name`   VARCHAR(150) NOT NULL,
  `dose`           VARCHAR(80)  NULL,
  `administered_at` DATETIME    NOT NULL,
  `next_due_at`    DATE         NULL COMMENT 'مبنای یادآور واکسن توسط Cron',
  `notes`          TEXT         NULL,
  `created_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_vax_animal_due` (`animal_id`, `next_due_at`),
  KEY `idx_vax_due` (`next_due_at`),
  CONSTRAINT `fk_vax_animal` FOREIGN KEY (`animal_id`) REFERENCES `animals` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_vax_visit` FOREIGN KEY (`visit_id`) REFERENCES `visits` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_vax_vet` FOREIGN KEY (`vet_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `lab_results` (
  `id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `visit_id`     BIGINT UNSIGNED NOT NULL,
  `animal_id`    BIGINT UNSIGNED NOT NULL,
  `vet_id`       BIGINT UNSIGNED NOT NULL,
  `test_name`    VARCHAR(150) NOT NULL,
  `result_text`  TEXT         NULL,
  `file_path`    VARCHAR(255) NULL,
  `performed_at` DATETIME     NULL,
  PRIMARY KEY (`id`),
  KEY `idx_lab_visit` (`visit_id`),
  CONSTRAINT `fk_lab_visit` FOREIGN KEY (`visit_id`) REFERENCES `visits` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_lab_animal` FOREIGN KEY (`animal_id`) REFERENCES `animals` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_lab_vet` FOREIGN KEY (`vet_id`) REFERENCES `staff` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `visit_attachments` (
  `id`            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `visit_id`      BIGINT UNSIGNED NOT NULL,
  `file_path`     VARCHAR(255) NOT NULL,
  `original_name` VARCHAR(255) NOT NULL,
  `mime_type`     VARCHAR(100) NOT NULL,
  `size_bytes`    INT UNSIGNED NOT NULL DEFAULT 0,
  `uploaded_by`   BIGINT UNSIGNED NULL,
  `created_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_va_visit` (`visit_id`),
  CONSTRAINT `fk_va_visit` FOREIGN KEY (`visit_id`) REFERENCES `visits` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_va_user` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 9. مالی و انبار
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `invoices` (
  `id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `invoice_no`   VARCHAR(40)  NOT NULL,
  `customer_id`  BIGINT UNSIGNED NOT NULL,
  `animal_id`    BIGINT UNSIGNED NULL,
  `visit_id`     BIGINT UNSIGNED NULL,
  `issued_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `due_at`       DATETIME     NULL,
  `subtotal`     DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `discount`     DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `tax`          DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `total`        DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `paid_amount`  DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `status`       ENUM('draft','issued','partially_paid','paid','cancelled') NOT NULL DEFAULT 'draft',
  `notes`        TEXT         NULL,
  `created_by`   BIGINT UNSIGNED NULL,
  `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`   DATETIME     NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_invoices_no` (`invoice_no`),
  KEY `idx_invoices_customer` (`customer_id`, `issued_at`),
  KEY `idx_invoices_status` (`status`, `issued_at`),
  CONSTRAINT `fk_inv_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_inv_animal` FOREIGN KEY (`animal_id`) REFERENCES `animals` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_inv_visit` FOREIGN KEY (`visit_id`) REFERENCES `visits` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_inv_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `invoice_items` (
  `id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `invoice_id`   BIGINT UNSIGNED NOT NULL,
  `description`  VARCHAR(255) NOT NULL,
  `quantity`     DECIMAL(10,2) NOT NULL DEFAULT 1.00,
  `unit_price`   DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `discount`     DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `total`        DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (`id`),
  KEY `idx_inv_items_invoice` (`invoice_id`),
  CONSTRAINT `fk_ii_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `payments` (
  `id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `invoice_id`   BIGINT UNSIGNED NOT NULL,
  `customer_id`  BIGINT UNSIGNED NOT NULL,
  `amount`       DECIMAL(12,2) NOT NULL,
  `method`       ENUM('cash','card','transfer','online') NOT NULL DEFAULT 'cash',
  `paid_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `reference_no` VARCHAR(80)  NULL,
  `received_by`  BIGINT UNSIGNED NULL,
  `notes`        TEXT         NULL,
  PRIMARY KEY (`id`),
  KEY `idx_payments_invoice` (`invoice_id`),
  KEY `idx_payments_date` (`paid_at`),
  CONSTRAINT `fk_pay_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_pay_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_pay_receiver` FOREIGN KEY (`received_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `stock_movements` (
  `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_id`  BIGINT UNSIGNED NOT NULL,
  `type`        ENUM('in','out','adjustment') NOT NULL,
  `quantity`    INT          NOT NULL,
  `ref_type`    VARCHAR(40)  NULL,
  `ref_id`      BIGINT UNSIGNED NULL,
  `note`        VARCHAR(255) NULL,
  `created_by`  BIGINT UNSIGNED NULL,
  `created_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_stock_product_date` (`product_id`, `created_at`),
  CONSTRAINT `fk_stock_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_stock_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 10. تنظیمات، اعلان‌ها، Cron، بکاپ و ممیزی
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `settings` (
  `id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `setting_key`  VARCHAR(120) NOT NULL,
  `setting_value` TEXT        NULL,
  `setting_type` ENUM('string','int','float','bool','json','file') NOT NULL DEFAULT 'string',
  `setting_group` VARCHAR(60) NOT NULL,
  `label_fa`     VARCHAR(180) NOT NULL,
  `is_public`    TINYINT(1)   NOT NULL DEFAULT 0,
  `is_editable`  TINYINT(1)   NOT NULL DEFAULT 1,
  `updated_by`   BIGINT UNSIGNED NULL,
  `updated_at`   DATETIME     NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_settings_key` (`setting_key`),
  KEY `idx_settings_group` (`setting_group`),
  CONSTRAINT `fk_settings_user` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `notification_templates` (
  `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `slug`        VARCHAR(80)  NOT NULL,
  `channel`     ENUM('in_app','sms','email','telegram','bale') NOT NULL DEFAULT 'in_app',
  `subject`     VARCHAR(180) NULL,
  `body`        TEXT         NOT NULL,
  `is_active`   TINYINT(1)   NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_templates_slug_channel` (`slug`, `channel`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `notifications` (
  `id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `customer_id`  BIGINT UNSIGNED NULL,
  `user_id`      BIGINT UNSIGNED NULL,
  `channel`      ENUM('in_app','sms','email','telegram','bale') NOT NULL DEFAULT 'in_app',
  `event_slug`   VARCHAR(80)  NOT NULL,
  `recipient`    VARCHAR(190) NULL,
  `payload_json` TEXT         NULL,
  `status`       ENUM('pending','sent','failed','skipped') NOT NULL DEFAULT 'pending',
  `scheduled_at` DATETIME     NULL,
  `sent_at`      DATETIME     NULL,
  `attempts`     TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `last_error`   TEXT         NULL,
  `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_notifications_due` (`status`, `scheduled_at`),
  KEY `idx_notifications_customer` (`customer_id`, `created_at`),
  CONSTRAINT `fk_notif_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_notif_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `cron_runs` (
  `id`              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `job_slug`        VARCHAR(80)  NOT NULL,
  `started_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `finished_at`     DATETIME     NULL,
  `status`          ENUM('running','success','failed') NOT NULL DEFAULT 'running',
  `processed_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `message`         TEXT         NULL,
  PRIMARY KEY (`id`),
  KEY `idx_cron_job_start` (`job_slug`, `started_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `backups` (
  `id`                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `cron_run_id`        BIGINT UNSIGNED NULL,
  `filename`           VARCHAR(180) NOT NULL,
  `file_path`          VARCHAR(255) NOT NULL,
  `size_bytes`         BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `backup_type`        ENUM('db','full') NOT NULL DEFAULT 'db',
  `status`             ENUM('pending','created','delivered','failed') NOT NULL DEFAULT 'pending',
  `sha256`             CHAR(64)     NULL,
  `delivery_channel`   ENUM('none','telegram','bale') NOT NULL DEFAULT 'none',
  `delivery_message_id` VARCHAR(80) NULL,
  `delivery_error`     TEXT         NULL,
  `created_at`         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `delivered_at`       DATETIME     NULL,
  PRIMARY KEY (`id`),
  KEY `idx_backups_created` (`created_at`),
  CONSTRAINT `fk_backups_cron` FOREIGN KEY (`cron_run_id`) REFERENCES `cron_runs` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `audit_logs` (
  `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`     BIGINT UNSIGNED NULL,
  `actor_type`  ENUM('user','system','cron','guest') NOT NULL DEFAULT 'user',
  `action`      VARCHAR(100) NOT NULL,
  `entity_type` VARCHAR(80)  NULL,
  `entity_id`   BIGINT UNSIGNED NULL,
  `before_json` TEXT         NULL,
  `after_json`  TEXT         NULL,
  `ip_address`  VARCHAR(45)  NULL,
  `user_agent`  VARCHAR(255) NULL,
  `created_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_audit_created` (`created_at`),
  KEY `idx_audit_entity` (`entity_type`, `entity_id`),
  KEY `idx_audit_action` (`action`, `created_at`),
  CONSTRAINT `fk_audit_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- Seed Data (توسط نصاب تحت وب اجرا می‌شود)
-- ============================================================================

INSERT INTO `roles` (`id`, `slug`, `name_fa`, `description`) VALUES
  (1, 'super_admin',    'مدیر کل',           'دسترسی کامل به تنظیمات، وایت‌لیبل، بکاپ و تمام ماژول‌ها'),
  (2, 'clinic_manager', 'مدیر کلینیک',       'مدیریت پرسنل، مشتریان، مالی و گزارش‌ها'),
  (3, 'veterinarian',   'پزشک دامپزشک',      'ویزیت، پرونده پزشکی، نسخه و واکسن'),
  (4, 'receptionist',   'پذیرش و نوبت‌دهی',  'ثبت مشتری/حیوان، نوبت‌دهی و پیگیری'),
  (5, 'accountant',     'حسابدار',           'صورتحساب، پرداخت و انبار'),
  (6, 'customer',       'مشتری',             'دسترسی محدود به حیوانات و نوبت‌های خود')
ON DUPLICATE KEY UPDATE `name_fa` = VALUES(`name_fa`);

INSERT INTO `permissions` (`slug`, `name_fa`, `module`) VALUES
  ('settings.view',      'مشاهده تنظیمات',        'settings'),
  ('settings.edit',      'ویرایش تنظیمات',        'settings'),
  ('whitelabel.edit',    'ویرایش وایت‌لیبل',      'settings'),
  ('backup.manage',      'مدیریت بکاپ و Cron',    'settings'),
  ('users.manage',       'مدیریت کاربران و نقش‌ها','users'),
  ('customer.view',      'مشاهده مشتریان',        'customers'),
  ('customer.manage',    'ثبت و ویرایش مشتریان',  'customers'),
  ('animal.view_all',    'مشاهده تمام حیوانات',    'animals'),
  ('animal.manage_all',  'مدیریت تمام حیوانات',    'animals'),
  ('animal.manage_own',  'مدیریت حیوانات خود',    'animals'),
  ('appointment.view',   'مشاهده نوبت‌ها',        'appointments'),
  ('appointment.manage', 'رزرو و تغییر نوبت',     'appointments'),
  ('visit.view',         'مشاهده پرونده پزشکی',   'visits'),
  ('visit.create',       'ثبت ویزیت و نسخه',      'visits'),
  ('invoice.view',       'مشاهده صورتحساب',       'billing'),
  ('invoice.manage',     'صدور صورتحساب و پرداخت','billing'),
  ('inventory.manage',   'مدیریت انبار',          'inventory'),
  ('report.view',        'مشاهده گزارش‌ها',       'reports'),
  ('audit.view',         'مشاهده لاگ ممیزی',      'security')
ON DUPLICATE KEY UPDATE `name_fa` = VALUES(`name_fa`);

-- تخصیص مجوزها به نقش‌ها (super_admin تمام مجوزها را می‌گیرد)
INSERT INTO `role_permissions` (`role_id`, `permission_id`)
SELECT 1, `id` FROM `permissions`
ON DUPLICATE KEY UPDATE `role_id` = VALUES(`role_id`);

INSERT INTO `role_permissions` (`role_id`, `permission_id`)
SELECT 2, `id` FROM `permissions` WHERE `module` <> 'settings' OR `slug` = 'settings.view'
ON DUPLICATE KEY UPDATE `role_id` = VALUES(`role_id`);

INSERT INTO `role_permissions` (`role_id`, `permission_id`)
SELECT 3, `id` FROM `permissions`
WHERE `slug` IN ('customer.view','animal.view_all','appointment.view','appointment.manage','visit.view','visit.create','invoice.view','report.view')
ON DUPLICATE KEY UPDATE `role_id` = VALUES(`role_id`);

INSERT INTO `role_permissions` (`role_id`, `permission_id`)
SELECT 4, `id` FROM `permissions`
WHERE `slug` IN ('customer.view','customer.manage','animal.view_all','animal.manage_all','appointment.view','appointment.manage','visit.view','invoice.view')
ON DUPLICATE KEY UPDATE `role_id` = VALUES(`role_id`);

INSERT INTO `role_permissions` (`role_id`, `permission_id`)
SELECT 5, `id` FROM `permissions`
WHERE `slug` IN ('customer.view','animal.view_all','invoice.view','invoice.manage','inventory.manage','report.view')
ON DUPLICATE KEY UPDATE `role_id` = VALUES(`role_id`);

INSERT INTO `role_permissions` (`role_id`, `permission_id`)
SELECT 6, `id` FROM `permissions`
WHERE `slug` IN ('animal.manage_own','appointment.view','appointment.manage','visit.view')
ON DUPLICATE KEY UPDATE `role_id` = VALUES(`role_id`);

-- تنظیمات پیش‌فرض (جزئیات کامل: docs/04-settings-white-label.md)
INSERT INTO `settings` (`setting_key`, `setting_value`, `setting_type`, `setting_group`, `label_fa`, `is_public`, `is_editable`) VALUES
  ('clinic.name',                          'کلینیک دامپزشکی',              'string', 'clinic',       'نام کلینیک',                         1, 1),
  ('clinic.logo_path',                     NULL,                            'file',   'clinic',       'لوگوی کلینیک',                       1, 1),
  ('clinic.favicon_path',                  NULL,                            'file',   'clinic',       'آیکون نمایشی (Favicon)',             1, 1),
  ('clinic.phone',                         NULL,                            'string', 'clinic',       'شماره تماس کلینیک',                  1, 1),
  ('clinic.address',                       NULL,                            'string', 'clinic',       'نشانی کلینیک',                       1, 1),
  ('clinic.timezone',                      'Asia/Tehran',                   'string', 'clinic',       'منطقه زمانی',                        0, 0),
  ('whitelabel.enabled',                   '0',                             'bool',   'whitelabel',   'فعال‌سازی حالت وایت‌لیبل',           0, 1),
  ('whitelabel.brand_name',                NULL,                            'string', 'whitelabel',   'نام برند سفارشی',                    1, 1),
  ('whitelabel.powered_by_visible',        '1',                             'bool',   'whitelabel',   'نمایش امضای سازنده',                 0, 1),
  ('whitelabel.primary_color',             '#0d6efd',                       'string', 'whitelabel',   'رنگ اصلی',                           1, 1),
  ('whitelabel.secondary_color',           '#6c757d',                       'string', 'whitelabel',   'رنگ ثانویه',                         1, 1),
  ('whitelabel.login_bg_path',             NULL,                            'file',   'whitelabel',   'تصویر پس‌زمینه صفحه ورود',           1, 1),
  ('whitelabel.custom_css',                NULL,                            'string', 'whitelabel',   'CSS سفارشی',                         0, 1),
  ('security.domain_lock_enabled',         '1',                             'bool',   'security',     'قفل دسترسی به دامنه مجاز',           0, 1),
  ('security.allowed_hosts',               '["localhost"]',                 'json',   'security',     'دامنه‌های مجاز',                     0, 1),
  ('security.root_path_lock',              '0',                             'bool',   'security',     'قفل مسیر روت دامنه (فقط صفحه ورود در روت)', 0, 1),
  ('security.session_ttl_minutes',         '480',                           'int',    'security',     'مدت اعتبار نشست (دقیقه)',            0, 1),
  ('security.max_login_attempts',          '5',                             'int',    'security',     'حداکثر تلاش ناموفق ورود',            0, 1),
  ('animals.max_unvisited_per_customer',   '3',                             'int',    'animals',      'سقف حیوان ویزیت‌نشده هر مشتری',      1, 1),
  ('animals.max_photo_size_kb',            '2048',                          'int',    'animals',      'حداکثر حجم عکس حیوان (KB)',          1, 1),
  ('animals.allowed_photo_mimes',          '["image/jpeg","image/png","image/webp"]', 'json', 'animals', 'فرمت‌های مجاز عکس',                1, 1),
  ('appointments.buffer_minutes',          '10',                            'int',    'appointments', 'بافر استراحت بین نوبت‌ها (دقیقه)',  1, 1),
  ('appointments.slot_minutes',            '30',                            'int',    'appointments', 'مدت پیش‌فرض هر نوبت (دقیقه)',       1, 1),
  ('appointments.allow_customer_booking',  '1',                             'bool',   'appointments', 'اجازه رزرو آنلاین توسط مشتری',       1, 1),
  ('appointments.max_advance_days',        '60',                            'int',    'appointments', 'حداکثر روزهای قابل رزرو از پیش',     1, 1),
  ('appointments.cancellation_minutes_before', '120',                       'int',    'appointments', 'مهلت لغو نوبت قبل از شروع (دقیقه)', 1, 1),
  ('calendar.default',                     'jalali',                        'string', 'calendar',     'تقویم پیش‌فرض (jalali/gregorian)',   1, 1),
  ('calendar.allow_user_switch',           '1',                             'bool',   'calendar',     'امکان تغییر تقویم توسط کاربر',       1, 1),
  ('reminders.appointment_enabled',        '1',                             'bool',   'reminders',    'فعال‌سازی یادآور نوبت',              0, 1),
  ('reminders.appointment_hours_before',   '24',                            'int',    'reminders',    'ساعت پیش از نوبت برای یادآور',       0, 1),
  ('reminders.vaccination_enabled',        '1',                             'bool',   'reminders',    'فعال‌سازی یادآور واکسن',             0, 1),
  ('reminders.vaccination_days_before',    '7',                             'int',    'reminders',    'روز پیش از سررسید واکسن',            0, 1),
  ('reminders.channel',                    'sms',                           'string', 'reminders',    'کانال یادآورها',                     0, 1),
  ('backup.enabled',                       '1',                             'bool',   'backup',       'فعال‌سازی بکاپ خودکار',              0, 1),
  ('backup.schedule',                      '0 2 * * *',                     'string', 'backup',       'زمان‌بندی Cron بکاپ',                0, 1),
  ('backup.retention_days',                '14',                            'int',    'backup',       'نگهداری بکاپ‌ها (روز)',              0, 1),
  ('backup.include_uploads',               '0',                             'bool',   'backup',       'شامل‌کردن پوشه آپلودها',            0, 1),
  ('backup.delivery_channel',              'none',                          'string', 'backup',       'کانال ارسال بکاپ (none/telegram/bale)', 0, 1),
  ('backup.telegram_bot_token',            NULL,                            'string', 'backup',       'توکن ربات تلگرام',                   0, 1),
  ('backup.telegram_chat_id',              NULL,                            'string', 'backup',       'شناسه چت تلگرام',                    0, 1),
  ('backup.bale_bot_token',                NULL,                            'string', 'backup',       'توکن ربات بله',                      0, 1),
  ('backup.bale_chat_id',                  NULL,                            'string', 'backup',       'شناسه چت بله',                       0, 1),
  ('backup.max_file_mb',                   '45',                            'int',    'backup',       'حداکثر حجم ارسال به Bot API (MB)',   0, 0)
ON DUPLICATE KEY UPDATE `setting_group` = VALUES(`setting_group`);

INSERT INTO `notification_templates` (`slug`, `channel`, `subject`, `body`) VALUES
  ('appointment_reminder', 'sms',    'یادآور نوبت',   'جناب آقای/سرکار خانم {customer_name}: نوبت {animal_name} در {visit_date} ساعت {visit_time} می‌باشد. {clinic_name}'),
  ('appointment_reminder', 'in_app', 'یادآور نوبت',   'نوبت {animal_name} در {visit_date} ساعت {visit_time}'),
  ('vaccination_reminder', 'sms',    'یادآور واکسن',  'زمان تزریق دوز بعدی واکسن {vaccine_name} برای {animal_name} فرا رسیده است. {clinic_name}'),
  ('vaccination_reminder', 'in_app', 'یادآور واکسن',  'واکسن {vaccine_name} {animal_name} سررسید نزدیک دارد'),
  ('backup_report',        'telegram','گزارش بکاپ',   'بکاپ {filename} با حجم {size_mb} MB تهیه شد.'),
  ('backup_report',        'bale',    'گزارش بکاپ',   'بکاپ {filename} با حجم {size_mb} MB تهیه شد.')
ON DUPLICATE KEY UPDATE `body` = VALUES(`body`);

INSERT INTO `schema_migrations` (`version`, `name`, `checksum`) VALUES
  ('V001', 'initial_schema', SHA2('V001_initial_schema', 256))
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);
