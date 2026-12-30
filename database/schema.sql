-- =====================================================================
-- VetCRM — Veterinary Clinic CRM
-- اسکیمای کامل نصب تازه (Fresh Install Schema)
-- سازگار با: MySQL 5.7+ / MariaDB 10.4+ — InnoDB — utf8mb4
-- تاریخ‌ها میلادی ذخیره می‌شوند؛ نمایش شمسی در لایه نمایش است (R-15).
-- این فایل توسط نصاب تحت وب (public/install) اجرا می‌شود و باید با
-- docs/01-database.md هم‌زمان و هم‌تغییر نگهداری شود.
-- =====================================================================

SET NAMES utf8mb4;
SET time_zone = '+00:00';
SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION';

-- ---------------------------------------------------------------------
-- 1) users — حساب‌های ورود همه نقش‌ها
-- ---------------------------------------------------------------------
CREATE TABLE users (
    id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    role           ENUM('admin','doctor','reception','customer') NOT NULL,
    display_name   VARCHAR(120) NOT NULL,
    mobile         VARCHAR(15)  NOT NULL COMMENT 'نرمال‌شده: 11 رقم با صفر اول',
    email          VARCHAR(190) NULL,
    password_hash  VARCHAR(255) NULL COMMENT 'NULL یعنی حساب OTP-only',
    avatar_path    VARCHAR(255) NULL,
    is_active      TINYINT(1)   NOT NULL DEFAULT 1,
    last_login_at  DATETIME     NULL,
    last_login_ip  VARCHAR(45)  NULL,
    created_at     DATETIME     NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     DATETIME     NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at     DATETIME     NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_mobile (mobile),
    UNIQUE KEY uq_users_email (email),
    KEY idx_users_role (role)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 2) auth_otps — کدهای یک‌بارمصرف ورود مشتری (R-02)
-- ---------------------------------------------------------------------
CREATE TABLE auth_otps (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    mobile       VARCHAR(15) NOT NULL,
    code_hash    CHAR(64)    NOT NULL COMMENT 'SHA-256 کد OTP؛ کد خام هرگز ذخیره نمی‌شود',
    attempts     TINYINT UNSIGNED NOT NULL DEFAULT 0,
    expires_at   DATETIME    NOT NULL,
    consumed_at  DATETIME    NULL,
    ip_address   VARCHAR(45) NULL,
    created_at   DATETIME    NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_otps_mobile_expires (mobile, expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 3) customers — پروفایل مشتری (R-05)
-- ---------------------------------------------------------------------
CREATE TABLE customers (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id    BIGINT UNSIGNED NULL COMMENT 'حساب پورتال (اختیاری)؛ NULL یعنی فقط توسط پذیرش ثبت شده',
    full_name  VARCHAR(120) NOT NULL,
    mobile     VARCHAR(15)  NOT NULL,
    email      VARCHAR(190) NULL,
    address    VARCHAR(500) NULL,
    notes      TEXT         NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at DATETIME     NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME     NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME     NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_customers_user (user_id),
    UNIQUE KEY uq_customers_mobile (mobile),
    KEY idx_customers_name (full_name),
    CONSTRAINT fk_customers_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_customers_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 4) doctors — پروفایل حرفه‌ای پزشک (R-12)
-- ---------------------------------------------------------------------
CREATE TABLE doctors (
    id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id          BIGINT UNSIGNED NOT NULL,
    license_no       VARCHAR(60)  NULL COMMENT 'شماره نظام/مجوز',
    specialty        VARCHAR(120) NULL,
    bio              TEXT         NULL,
    consultation_fee DECIMAL(12,2) NOT NULL DEFAULT 0,
    is_accepting     TINYINT(1)   NOT NULL DEFAULT 1 COMMENT 'پذیرش نوبت جدید',
    created_at       DATETIME     NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME     NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_doctors_user (user_id),
    CONSTRAINT fk_doctors_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 5) services — خدمات و تعرفه پایه (R-13)
-- ---------------------------------------------------------------------
CREATE TABLE services (
    id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name             VARCHAR(150) NOT NULL,
    category         VARCHAR(80)  NULL,
    description      TEXT         NULL,
    base_price       DECIMAL(12,2) NOT NULL DEFAULT 0,
    duration_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 30,
    is_active        TINYINT(1)   NOT NULL DEFAULT 1,
    sort_order       SMALLINT     NOT NULL DEFAULT 0,
    created_at       DATETIME     NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME     NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_services_active_sort (is_active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 6) doctor_services — قیمت/مدت اختصاصی پزشک برای هر خدمت (R-13)
-- ---------------------------------------------------------------------
CREATE TABLE doctor_services (
    doctor_id        BIGINT UNSIGNED NOT NULL,
    service_id       BIGINT UNSIGNED NOT NULL,
    price            DECIMAL(12,2) NULL COMMENT 'NULL یعنی قیمت پایه خدمت',
    duration_minutes SMALLINT UNSIGNED NULL COMMENT 'NULL یعنی مدت پایه خدمت',
    PRIMARY KEY (doctor_id, service_id),
    KEY idx_doctor_services_service (service_id),
    CONSTRAINT fk_ds_doctor FOREIGN KEY (doctor_id) REFERENCES doctors(id) ON DELETE CASCADE,
    CONSTRAINT fk_ds_service FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 7) pets — حیوانات؛ قلب منطق ویزیت‌نشده/سقف (R-06..R-11)
--    وضعیت «ویزیت‌نشده» = نبود هیچ رکورد در visits (مرجع نهایی).
--    first_visit_at ستون کش است و در تراکنش اولین ویزیت مقدار می‌گیرد.
-- ---------------------------------------------------------------------
CREATE TABLE pets (
    id                   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    customer_id          BIGINT UNSIGNED NOT NULL,
    name                 VARCHAR(120) NOT NULL,
    species              ENUM('dog','cat','bird','rabbit','hamster','reptile','other') NOT NULL DEFAULT 'other',
    species_custom       VARCHAR(80)  NULL,
    breed                VARCHAR(120) NULL,
    gender               ENUM('male','female','unknown') NOT NULL DEFAULT 'unknown',
    birth_date           DATE         NULL COMMENT 'میلادی ذخیره می‌شود (R-15)',
    age_months_estimate  SMALLINT UNSIGNED NULL COMMENT 'وقتی تاریخ تولد نامشخص است',
    weight_kg            DECIMAL(6,2) NULL,
    color                VARCHAR(80)  NULL,
    microchip_no         VARCHAR(40)  NULL,
    is_neutered          TINYINT(1)   NOT NULL DEFAULT 0,
    photo_path           VARCHAR(255) NULL,
    allergies_summary    TEXT         NULL COMMENT 'خلاصه آماده‌نمایش از pet_allergies',
    chronic_conditions   TEXT         NULL,
    medical_notes        TEXT         NULL,
    first_visit_at       DATETIME     NULL COMMENT 'NULL = ویزیت‌نشده (R-09)',
    is_active            TINYINT(1)   NOT NULL DEFAULT 1 COMMENT '0 یعنی آرشیوشده (R-11)',
    created_via          ENUM('customer_portal','reception','admin') NOT NULL DEFAULT 'reception',
    created_at           DATETIME     NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at           DATETIME     NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at           DATETIME     NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_pets_id_customer (id, customer_id),
    KEY idx_pets_customer (customer_id),
    KEY idx_pets_customer_firstvisit (customer_id, first_visit_at),
    KEY idx_pets_name (name),
    KEY idx_pets_species (species),
    CONSTRAINT fk_pets_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 8) pet_allergies — حساسیت‌های ساخت‌یافته (R-07)
-- ---------------------------------------------------------------------
CREATE TABLE pet_allergies (
    id        BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    pet_id    BIGINT UNSIGNED NOT NULL,
    allergen  VARCHAR(150) NOT NULL,
    severity  ENUM('mild','moderate','severe') NOT NULL DEFAULT 'moderate',
    notes     VARCHAR(500) NULL,
    created_at DATETIME    NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_pet_allergies_pet (pet_id),
    CONSTRAINT fk_pet_allergies_pet FOREIGN KEY (pet_id) REFERENCES pets(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 9) doctor_schedules — شیفت هفتگی پزشک (R-14)
-- ---------------------------------------------------------------------
CREATE TABLE doctor_schedules (
    id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    doctor_id      BIGINT UNSIGNED NOT NULL,
    weekday        TINYINT UNSIGNED NOT NULL COMMENT '0=شنبه، 1=یکشنبه، ... 6=جمعه',
    start_time     TIME NOT NULL,
    end_time       TIME NOT NULL,
    slot_minutes   SMALLINT UNSIGNED NOT NULL DEFAULT 30,
    buffer_minutes SMALLINT UNSIGNED NULL COMMENT 'NULL یعنی بافر پیش‌فرض تنظیمات (R-16)',
    is_active      TINYINT(1) NOT NULL DEFAULT 1,
    created_at     DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_doctor_schedules_doctor_weekday (doctor_id, weekday),
    CONSTRAINT fk_dsched_doctor FOREIGN KEY (doctor_id) REFERENCES doctors(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 10) doctor_schedule_exceptions — مرخصی/ساعت کاری خاص یک روز (R-14)
-- ---------------------------------------------------------------------
CREATE TABLE doctor_schedule_exceptions (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    doctor_id       BIGINT UNSIGNED NOT NULL,
    exception_date  DATE NOT NULL,
    type            ENUM('day_off','custom_hours') NOT NULL DEFAULT 'day_off',
    start_time      TIME NULL,
    end_time        TIME NULL,
    note            VARCHAR(255) NULL,
    created_at      DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_sched_exc_doctor_date (doctor_id, exception_date),
    KEY idx_sched_exc_date (exception_date),
    CONSTRAINT fk_sched_exc_doctor FOREIGN KEY (doctor_id) REFERENCES doctors(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 11) appointments — نوبت‌ها (R-16, R-17, R-18)
--     buffer_minutes و duration_minutes اسنپ‌شات زمان رزرو هستند.
--     FK ترکیبی (pet_id, customer_id) تضمین می‌کند حیوان متعلق به همان مشتری باشد.
-- ---------------------------------------------------------------------
CREATE TABLE appointments (
    id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    customer_id      BIGINT UNSIGNED NOT NULL,
    pet_id           BIGINT UNSIGNED NOT NULL,
    doctor_id        BIGINT UNSIGNED NOT NULL,
    service_id       BIGINT UNSIGNED NULL,
    starts_at        DATETIME NOT NULL,
    duration_minutes SMALLINT UNSIGNED NOT NULL,
    buffer_minutes   SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    ends_at          DATETIME GENERATED ALWAYS AS (DATE_ADD(starts_at, INTERVAL duration_minutes MINUTE)) STORED,
    status           ENUM('pending','confirmed','done','cancelled','no_show') NOT NULL DEFAULT 'pending',
    source           ENUM('customer_portal','reception','admin','phone') NOT NULL DEFAULT 'reception',
    notes            TEXT NULL,
    reminder_sent_at DATETIME NULL,
    created_by       BIGINT UNSIGNED NULL,
    created_at       DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at       DATETIME NULL,
    PRIMARY KEY (id),
    KEY idx_appointments_doctor_start (doctor_id, starts_at),
    KEY idx_appointments_pet_start (pet_id, starts_at),
    KEY idx_appointments_customer_start (customer_id, starts_at),
    KEY idx_appointments_status_start (status, starts_at),
    CONSTRAINT fk_appointments_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE RESTRICT,
    CONSTRAINT fk_appointments_pet_customer FOREIGN KEY (pet_id, customer_id) REFERENCES pets(id, customer_id) ON DELETE RESTRICT,
    CONSTRAINT fk_appointments_doctor FOREIGN KEY (doctor_id) REFERENCES doctors(id) ON DELETE RESTRICT,
    CONSTRAINT fk_appointments_service FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE SET NULL,
    CONSTRAINT fk_appointments_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 12) visits — ویزیت‌های پزشکی (R-19)؛ وجود رکورد = حیوان «ویزیت‌شده»
-- ---------------------------------------------------------------------
CREATE TABLE visits (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    appointment_id  BIGINT UNSIGNED NULL,
    pet_id          BIGINT UNSIGNED NOT NULL,
    doctor_id       BIGINT UNSIGNED NOT NULL,
    visited_at      DATETIME NOT NULL,
    chief_complaint TEXT NULL,
    examination     TEXT NULL,
    diagnosis       TEXT NULL,
    treatment       TEXT NULL,
    body_temperature_c DECIMAL(4,1) NULL,
    weight_kg       DECIMAL(6,2) NULL,
    follow_up_date  DATE NULL,
    notes           TEXT NULL,
    created_by      BIGINT UNSIGNED NULL,
    created_at      DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_visits_appointment (appointment_id),
    KEY idx_visits_pet_time (pet_id, visited_at),
    KEY idx_visits_doctor_time (doctor_id, visited_at),
    CONSTRAINT fk_visits_appointment FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE SET NULL,
    CONSTRAINT fk_visits_pet FOREIGN KEY (pet_id) REFERENCES pets(id) ON DELETE RESTRICT,
    CONSTRAINT fk_visits_doctor FOREIGN KEY (doctor_id) REFERENCES doctors(id) ON DELETE RESTRICT,
    CONSTRAINT fk_visits_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 13) prescriptions — نسخه متصل به ویزیت (R-20)
-- ---------------------------------------------------------------------
CREATE TABLE prescriptions (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    visit_id   BIGINT UNSIGNED NOT NULL,
    notes      TEXT NULL,
    issued_at  DATETIME NULL,
    created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_prescriptions_visit (visit_id),
    CONSTRAINT fk_prescriptions_visit FOREIGN KEY (visit_id) REFERENCES visits(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 14) prescription_items — اقلام دارویی نسخه (R-20)
-- ---------------------------------------------------------------------
CREATE TABLE prescription_items (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    prescription_id BIGINT UNSIGNED NOT NULL,
    medicine_name   VARCHAR(200) NOT NULL,
    dosage          VARCHAR(120) NULL,
    frequency       VARCHAR(120) NULL,
    duration_days   SMALLINT UNSIGNED NULL,
    quantity        VARCHAR(60)  NULL,
    instructions    VARCHAR(500) NULL,
    sort_order      SMALLINT NOT NULL DEFAULT 0,
    created_at      DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_prescription_items_prescription (prescription_id),
    CONSTRAINT fk_pitems_prescription FOREIGN KEY (prescription_id) REFERENCES prescriptions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 15) pet_vaccinations — سوابق واکسیناسیون (R-21)
-- ---------------------------------------------------------------------
CREATE TABLE pet_vaccinations (
    id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    pet_id           BIGINT UNSIGNED NOT NULL,
    vaccine_name     VARCHAR(150) NOT NULL,
    administered_date DATE NOT NULL COMMENT 'ترزیق میلادی',
    next_due_date    DATE NULL COMMENT 'مبنای یادآور خودکار (R-22)',
    batch_no         VARCHAR(60) NULL,
    certificate_no   VARCHAR(60) NULL,
    administered_by  BIGINT UNSIGNED NULL COMMENT 'پزشک تزریق‌کننده',
    notes            TEXT NULL,
    created_by       BIGINT UNSIGNED NULL,
    created_at       DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_vaccinations_pet_date (pet_id, administered_date),
    KEY idx_vaccinations_next_due (next_due_date),
    CONSTRAINT fk_vaccinations_pet FOREIGN KEY (pet_id) REFERENCES pets(id) ON DELETE CASCADE,
    CONSTRAINT fk_vaccinations_doctor FOREIGN KEY (administered_by) REFERENCES doctors(id) ON DELETE SET NULL,
    CONSTRAINT fk_vaccinations_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 16) reminders — صف یادآورها (R-22)
-- ---------------------------------------------------------------------
CREATE TABLE reminders (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    customer_id   BIGINT UNSIGNED NOT NULL,
    pet_id        BIGINT UNSIGNED NULL,
    type          ENUM('vaccine','follow_up','checkup','custom') NOT NULL,
    title         VARCHAR(200) NOT NULL,
    message       TEXT NULL,
    due_date      DATE NOT NULL,
    status        ENUM('pending','sent','dismissed','failed') NOT NULL DEFAULT 'pending',
    channel       ENUM('sms','panel','telegram','bale') NOT NULL DEFAULT 'sms',
    related_type  VARCHAR(60) NULL COMMENT 'مثال: pet_vaccination / visit — برای جلوگیری از تکرار',
    related_id    BIGINT UNSIGNED NULL,
    sent_at       DATETIME NULL,
    created_at    DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_reminders_status_due (status, due_date),
    KEY idx_reminders_customer (customer_id),
    KEY idx_reminders_related (related_type, related_id),
    CONSTRAINT fk_reminders_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
    CONSTRAINT fk_reminders_pet FOREIGN KEY (pet_id) REFERENCES pets(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 17) notifications — صف ارسال اعلان با نتیجه و تلاش مجدد (R-23)
-- ---------------------------------------------------------------------
CREATE TABLE notifications (
    id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    customer_id      BIGINT UNSIGNED NULL,
    user_id          BIGINT UNSIGNED NULL,
    channel          ENUM('sms','telegram','bale','panel') NOT NULL,
    event            VARCHAR(80) NOT NULL COMMENT 'مثال: appointment_confirmed, vaccine_due, otp',
    message          TEXT NOT NULL,
    status           ENUM('queued','sent','failed') NOT NULL DEFAULT 'queued',
    attempts         TINYINT UNSIGNED NOT NULL DEFAULT 0,
    provider_response TEXT NULL,
    sent_at          DATETIME NULL,
    created_at       DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_notifications_status_created (status, created_at),
    KEY idx_notifications_customer (customer_id),
    CONSTRAINT fk_notifications_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
    CONSTRAINT fk_notifications_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 18) invoices — فاکتور (R-24)
-- ---------------------------------------------------------------------
CREATE TABLE invoices (
    id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    invoice_no     VARCHAR(30) NOT NULL,
    customer_id    BIGINT UNSIGNED NOT NULL,
    visit_id       BIGINT UNSIGNED NULL,
    appointment_id BIGINT UNSIGNED NULL,
    subtotal       DECIMAL(12,2) NOT NULL DEFAULT 0,
    discount       DECIMAL(12,2) NOT NULL DEFAULT 0,
    tax            DECIMAL(12,2) NOT NULL DEFAULT 0,
    total          DECIMAL(12,2) NOT NULL DEFAULT 0,
    status         ENUM('draft','issued','partially_paid','paid','cancelled') NOT NULL DEFAULT 'draft',
    issued_at      DATETIME NULL,
    notes          TEXT NULL,
    created_by     BIGINT UNSIGNED NULL,
    created_at     DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_invoices_no (invoice_no),
    KEY idx_invoices_customer_date (customer_id, created_at),
    KEY idx_invoices_status (status),
    CONSTRAINT fk_invoices_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE RESTRICT,
    CONSTRAINT fk_invoices_visit FOREIGN KEY (visit_id) REFERENCES visits(id) ON DELETE SET NULL,
    CONSTRAINT fk_invoices_appointment FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE SET NULL,
    CONSTRAINT fk_invoices_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 19) invoice_items — اقلام فاکتور (R-24)
-- ---------------------------------------------------------------------
CREATE TABLE invoice_items (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    invoice_id BIGINT UNSIGNED NOT NULL,
    service_id BIGINT UNSIGNED NULL,
    description VARCHAR(255) NOT NULL,
    quantity   DECIMAL(8,2) NOT NULL DEFAULT 1,
    unit_price DECIMAL(12,2) NOT NULL DEFAULT 0,
    amount     DECIMAL(12,2) NOT NULL DEFAULT 0,
    sort_order SMALLINT NOT NULL DEFAULT 0,
    created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_invoice_items_invoice (invoice_id),
    CONSTRAINT fk_iitems_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE,
    CONSTRAINT fk_iitems_service FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 20) payments — پرداخت‌ها (R-24)
-- ---------------------------------------------------------------------
CREATE TABLE payments (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    invoice_id    BIGINT UNSIGNED NOT NULL,
    amount        DECIMAL(12,2) NOT NULL,
    method        ENUM('cash','card','transfer','online','other') NOT NULL DEFAULT 'card',
    paid_at       DATETIME NOT NULL,
    tracking_code VARCHAR(80) NULL,
    notes         VARCHAR(500) NULL,
    recorded_by   BIGINT UNSIGNED NULL,
    created_at    DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_payments_invoice_paid (invoice_id, paid_at),
    CONSTRAINT fk_payments_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE RESTRICT,
    CONSTRAINT fk_payments_recorder FOREIGN KEY (recorded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 21) settings — تنظیمات کلینیک به‌صورت کلید/خانواده (R-10,R-16,R-23,R-25)
-- ---------------------------------------------------------------------
CREATE TABLE settings (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `key`       VARCHAR(120) NOT NULL,
    `value`     MEDIUMTEXT NULL COMMENT 'مقدار ساده یا JSON ',
    `group`     VARCHAR(60) NOT NULL DEFAULT 'general',
    description VARCHAR(300) NULL,
    updated_by  BIGINT UNSIGNED NULL,
    created_at  DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_settings_key (`key`),
    KEY idx_settings_group (`group`),
    CONSTRAINT fk_settings_updater FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 22) backups — لاگ بکاپ‌ها و مقصدهای ارسال (R-25d)
-- ---------------------------------------------------------------------
CREATE TABLE backups (
    id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    kind           ENUM('database','files','full') NOT NULL DEFAULT 'database',
    file_name      VARCHAR(255) NOT NULL,
    file_path      VARCHAR(500) NULL COMMENT 'مسیر داخل storage/backups (خارج از روت وب)',
    size_bytes     BIGINT UNSIGNED NULL,
    destinations   VARCHAR(255) NULL COMMENT 'کاما‌جدا: local,telegram,bale',
    status         ENUM('running','success','failed') NOT NULL DEFAULT 'running',
    error_message  TEXT NULL,
    triggered_by   ENUM('cron','manual','installer') NOT NULL DEFAULT 'cron',
    started_at     DATETIME NOT NULL,
    finished_at    DATETIME NULL,
    PRIMARY KEY (id),
    KEY idx_backups_status_started (status, started_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 23) audit_logs — لاگ فعالیت و رویدادهای حساس (R-04)
-- ---------------------------------------------------------------------
CREATE TABLE audit_logs (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id     BIGINT UNSIGNED NULL,
    action      VARCHAR(120) NOT NULL,
    entity_type VARCHAR(80) NULL,
    entity_id   BIGINT UNSIGNED NULL,
    old_values  JSON NULL,
    new_values  JSON NULL,
    ip_address  VARCHAR(45) NULL,
    user_agent  VARCHAR(500) NULL,
    created_at  DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_audit_entity (entity_type, entity_id),
    KEY idx_audit_user_time (user_id, created_at),
    KEY idx_audit_time (created_at),
    CONSTRAINT fk_audit_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 24) uploads — رجیستری فایل‌های آپلودشده (R-08, R-25c)
-- ---------------------------------------------------------------------
CREATE TABLE uploads (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    pet_id        BIGINT UNSIGNED NULL,
    uploaded_by   BIGINT UNSIGNED NULL,
    purpose       ENUM('pet_photo','logo','favicon','other') NOT NULL DEFAULT 'other',
    file_path     VARCHAR(255) NOT NULL,
    original_name VARCHAR(255) NULL,
    mime_type     VARCHAR(100) NULL,
    size_bytes    INT UNSIGNED NULL,
    created_at    DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_uploads_pet (pet_id),
    KEY idx_uploads_purpose (purpose),
    CONSTRAINT fk_uploads_pet FOREIGN KEY (pet_id) REFERENCES pets(id) ON DELETE CASCADE,
    CONSTRAINT fk_uploads_uploader FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 25) schema_versions — نسخه اعمال‌شده اسکیما برای نصاب/آپدیتر وب (R-25a)
-- ---------------------------------------------------------------------
CREATE TABLE schema_versions (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    version    VARCHAR(30) NOT NULL COMMENT 'مثال: 0001_initial',
    applied_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_schema_versions_version (version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- داده‌های اولیه تنظیمات (Seed) — مقادیر پیش‌فرض کلینیک
-- =====================================================================
INSERT INTO settings (`key`, `value`, `group`, description) VALUES
    ('general.clinic_name',               'کلینیک دامپزشکی',            'general',      'نام کلینیک (نمایش در همه پنل‌ها)'),
    ('general.clinic_phone',              '',                           'general',      'تلفن تماس کلینیک'),
    ('general.address',                   '',                           'general',      'آدرس کلینیک'),
    ('branding.primary_color',            '#0f766e',                    'branding',     'رنگ سازمانی وایت‌لیبل (R-25c)'),
    ('branding.logo_path',                '',                           'branding',     'مسیر لوگوی آپلودشده'),
    ('branding.favicon_path',             '',                           'branding',     'مسیر فاوآیکون'),
    ('branding.footer_text',              '',                           'branding',     'متن فوتر پنل‌ها'),
    ('pets.max_unvisited_per_customer',   '3',                          'pets',         'سقف حیوان ویزیت‌نشده هر مشتری (R-10)'),
    ('pets.allow_customer_add_pet',       '1',                          'pets',         'اجازه ثبت حیوان توسط مشتری از پورتال'),
    ('booking.allow_customer_booking',    '1',                          'booking',      'اجازه رزرو آنلاین نوبت توسط مشتری'),
    ('booking.default_buffer_minutes',    '10',                         'booking',      'بافر استراحت پیش‌فرض بین نوبت‌ها (R-16)'),
    ('booking.default_slot_minutes',      '30',                         'booking',      'مدت پیش‌فرض هر نوبت'),
    ('notifications.otp_enabled',         '0',                          'notifications','ورود مشتری با OTP پیامکی (R-02)'),
    ('notifications.sms_provider',        'kavenegar',                  'notifications','درگاه پیامک فعال (R-23)'),
    ('notifications.sms_api_key',         '',                           'notifications','کلید درگاه پیامک (محرمانه)'),
    ('notifications.sms_sender',          '',                           'notifications','شماره/خط ارسال پیامک'),
    ('security.login_throttle_attempts',  '5',                          'security',     'سقف تلاش ناموفق ورود'),
    ('backup.local_enabled',              '1',                          'backup',       'ذخیره محلی بکاپ در storage (R-25d)'),
    ('backup.retention_days',             '14',                         'backup',       'نگهداری بکاپ‌های محلی'),
    ('backup.telegram_enabled',           '0',                          'backup',       'ارسال بکاپ به تلگرام'),
    ('backup.telegram_bot_token',         '',                           'backup',       'توکن ربات تلگرام (محرمانه)'),
    ('backup.telegram_chat_id',           '',                           'backup',       'شناسه چت مقصد تلگرام'),
    ('backup.bale_enabled',               '0',                          'backup',       'ارسال بکاپ به بله'),
    ('backup.bale_bot_token',             '',                           'backup',       'توکن ربات بله (محرمانه)'),
    ('backup.bale_chat_id',               '',                           'backup',       'شناسه چت مقصد بله')
ON DUPLICATE KEY UPDATE
    `value` = VALUES(`value`),
    `group` = VALUES(`group`),
    description = VALUES(description);

INSERT INTO schema_versions (version) VALUES ('0001_initial')
ON DUPLICATE KEY UPDATE version = VALUES(version);
