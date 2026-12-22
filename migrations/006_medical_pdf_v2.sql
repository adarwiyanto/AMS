-- Additive migration for MariaDB and MySQL. Import after 005.
CREATE TABLE IF NOT EXISTS health_certificate_measurements (
  health_certificate_id BIGINT PRIMARY KEY,
  blood_pressure VARCHAR(15) NULL,
  pulse SMALLINT UNSIGNED NULL,
  respiratory_rate SMALLINT UNSIGNED NULL,
  temperature_c DECIMAL(4,1) NULL,
  height_cm DECIMAL(5,1) NULL,
  weight_kg DECIMAL(5,1) NULL,
  bmi DECIMAL(6,1) NULL,
  visual_od VARCHAR(24) NULL,
  visual_os VARCHAR(24) NULL,
  color_vision VARCHAR(40) NULL,
  CONSTRAINT fk_health_measurements_certificate FOREIGN KEY (health_certificate_id) REFERENCES health_certificates(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS medical_document_layout_versions (
  document_id BIGINT PRIMARY KEY,
  engine_version SMALLINT UNSIGNED NOT NULL,
  CONSTRAINT fk_layout_document FOREIGN KEY (document_id) REFERENCES medical_documents(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT IGNORE INTO ams_schema_migrations(version,applied_at) SELECT '006_medical_pdf_v2',NOW()
WHERE EXISTS (SELECT 1 FROM ams_schema_migrations WHERE version='005_medical_documents')
AND (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='health_certificate_measurements' AND COLUMN_NAME IN ('health_certificate_id','blood_pressure','pulse','respiratory_rate','temperature_c','height_cm','weight_kg','bmi','visual_od','visual_os','color_vision'))=11
AND (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='medical_document_layout_versions' AND COLUMN_NAME IN ('document_id','engine_version'))=2;
