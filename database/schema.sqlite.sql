-- Vet Clinic CRM — SQLite schema (development/testing mirror of schema.mysql.sql)
PRAGMA foreign_keys = ON;

CREATE TABLE users (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  role TEXT NOT NULL CHECK (role IN ('admin','doctor','reception','customer')),
  full_name TEXT NOT NULL,
  mobile TEXT NOT NULL UNIQUE,
  email TEXT UNIQUE,
  password_hash TEXT NOT NULL,
  is_active INTEGER NOT NULL DEFAULT 1,
  last_login_at TEXT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX idx_users_role ON users(role);

CREATE TABLE doctors (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER NOT NULL UNIQUE REFERENCES users(id) ON DELETE RESTRICT,
  specialty TEXT NULL,
  default_visit_minutes INTEGER NOT NULL DEFAULT 30,
  buffer_after_minutes INTEGER NULL,
  is_available INTEGER NOT NULL DEFAULT 1,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE customers (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER UNIQUE REFERENCES users(id) ON DELETE RESTRICT,
  full_name TEXT NOT NULL,
  mobile TEXT NOT NULL UNIQUE,
  email TEXT NULL,
  address TEXT NULL,
  notes TEXT NULL,
  created_by INTEGER REFERENCES users(id) ON DELETE SET NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX idx_customers_name ON customers(full_name);

CREATE TABLE animals (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  customer_id INTEGER NOT NULL REFERENCES customers(id) ON DELETE RESTRICT,
  name TEXT NOT NULL,
  species TEXT NOT NULL DEFAULT 'other' CHECK (species IN ('dog','cat','bird','rabbit','reptile','fish','other')),
  breed TEXT NULL,
  gender TEXT NOT NULL DEFAULT 'unknown' CHECK (gender IN ('male','female','unknown')),
  birth_date TEXT NULL,
  weight_kg REAL NULL,
  color TEXT NULL,
  microchip TEXT NULL,
  is_neutered INTEGER NOT NULL DEFAULT 0,
  allergies TEXT NULL,
  chronic_conditions TEXT NULL,
  current_medications TEXT NULL,
  notes TEXT NULL,
  photo_path TEXT NULL,
  registered_by TEXT NOT NULL DEFAULT 'staff' CHECK (registered_by IN ('customer','staff')),
  has_completed_visit INTEGER NOT NULL DEFAULT 0,
  first_visit_at TEXT NULL,
  is_active INTEGER NOT NULL DEFAULT 1,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX idx_animals_customer ON animals(customer_id);
CREATE INDEX idx_animals_unvisited ON animals(customer_id, has_completed_visit, is_active);
CREATE INDEX idx_animals_microchip ON animals(microchip);
CREATE INDEX idx_animals_species ON animals(species);
CREATE INDEX idx_animals_visited ON animals(has_completed_visit, is_active);

CREATE TABLE animal_photos (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  animal_id INTEGER NOT NULL REFERENCES animals(id) ON DELETE CASCADE,
  path TEXT NOT NULL,
  is_primary INTEGER NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX idx_photos_animal ON animal_photos(animal_id);

CREATE TABLE services (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL,
  duration_minutes INTEGER NOT NULL DEFAULT 30,
  price REAL NULL,
  is_active INTEGER NOT NULL DEFAULT 1,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE appointments (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  animal_id INTEGER NOT NULL REFERENCES animals(id) ON DELETE RESTRICT,
  customer_id INTEGER NOT NULL REFERENCES customers(id) ON DELETE RESTRICT,
  doctor_id INTEGER NOT NULL REFERENCES doctors(id) ON DELETE RESTRICT,
  service_id INTEGER REFERENCES services(id) ON DELETE SET NULL,
  starts_at TEXT NOT NULL,
  ends_at TEXT NOT NULL,
  duration_minutes INTEGER NOT NULL,
  buffer_minutes INTEGER NOT NULL DEFAULT 0,
  status TEXT NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','confirmed','completed','cancelled','no_show')),
  source TEXT NOT NULL DEFAULT 'staff' CHECK (source IN ('customer','staff')),
  notes TEXT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX idx_appt_doctor_time ON appointments(doctor_id, starts_at, ends_at);
CREATE INDEX idx_appt_animal ON appointments(animal_id);
CREATE INDEX idx_appt_customer ON appointments(customer_id);
CREATE INDEX idx_appt_status_time ON appointments(status, starts_at);

CREATE TABLE visits (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  animal_id INTEGER NOT NULL REFERENCES animals(id) ON DELETE RESTRICT,
  customer_id INTEGER NOT NULL REFERENCES customers(id) ON DELETE RESTRICT,
  doctor_id INTEGER NOT NULL REFERENCES doctors(id) ON DELETE RESTRICT,
  appointment_id INTEGER UNIQUE REFERENCES appointments(id) ON DELETE SET NULL,
  visit_date TEXT NOT NULL,
  chief_complaint TEXT NULL,
  examination TEXT NULL,
  diagnosis TEXT NULL,
  treatment TEXT NULL,
  prescription TEXT NULL,
  weight_kg REAL NULL,
  temperature_c REAL NULL,
  next_visit_date TEXT NULL,
  status TEXT NOT NULL DEFAULT 'draft' CHECK (status IN ('draft','completed','cancelled')),
  created_by INTEGER REFERENCES users(id) ON DELETE SET NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX idx_visits_animal_status ON visits(animal_id, status);
CREATE INDEX idx_visits_doctor_date ON visits(doctor_id, visit_date);
CREATE INDEX idx_visits_customer ON visits(customer_id);

CREATE TABLE vaccinations (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  animal_id INTEGER NOT NULL REFERENCES animals(id) ON DELETE CASCADE,
  vaccine_name TEXT NOT NULL,
  administered_date TEXT NOT NULL,
  next_due_date TEXT NULL,
  clinic_name TEXT NULL,
  notes TEXT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX idx_vacc_animal ON vaccinations(animal_id);
CREATE INDEX idx_vacc_due ON vaccinations(next_due_date, animal_id);

CREATE TABLE reminders (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  animal_id INTEGER REFERENCES animals(id) ON DELETE CASCADE,
  customer_id INTEGER REFERENCES customers(id) ON DELETE CASCADE,
  appointment_id INTEGER REFERENCES appointments(id) ON DELETE CASCADE,
  type TEXT NOT NULL DEFAULT 'custom' CHECK (type IN ('appointment','next_visit','vaccination','custom')),
  due_at TEXT NOT NULL,
  channel TEXT NOT NULL DEFAULT 'internal',
  status TEXT NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','sent','cancelled','failed')),
  message TEXT NULL,
  sent_at TEXT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX idx_reminders_status_due ON reminders(status, due_at);
CREATE INDEX idx_reminders_animal ON reminders(animal_id);

CREATE TABLE settings (
  key TEXT PRIMARY KEY,
  value TEXT NULL,
  updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE backup_logs (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  filename TEXT NULL,
  size_bytes INTEGER NULL,
  destination TEXT NOT NULL DEFAULT 'local' CHECK (destination IN ('local','telegram','bale','email')),
  status TEXT NOT NULL DEFAULT 'success' CHECK (status IN ('success','failed')),
  message TEXT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX idx_backup_created ON backup_logs(created_at);

CREATE TABLE audit_logs (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
  action TEXT NOT NULL,
  entity TEXT NULL,
  entity_id INTEGER NULL,
  meta TEXT NULL,
  ip TEXT NULL,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX idx_audit_user_time ON audit_logs(user_id, created_at);
CREATE INDEX idx_audit_action ON audit_logs(action);

CREATE TABLE login_attempts (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  mobile TEXT NOT NULL,
  ip TEXT NULL,
  success INTEGER NOT NULL DEFAULT 0,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX idx_login_mobile_time ON login_attempts(mobile, created_at);
