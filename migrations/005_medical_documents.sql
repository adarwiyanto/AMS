-- Additive only. Run through tools/migrate_medical_documents.php during deployment.
CREATE TABLE IF NOT EXISTS ams_schema_migrations (
  version VARCHAR(100) PRIMARY KEY, applied_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS medical_document_sequences (
  sequence_key VARCHAR(32) PRIMARY KEY, last_number INT UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS health_certificates (
  id BIGINT AUTO_INCREMENT PRIMARY KEY, visit_id BIGINT NOT NULL,
  patient_id BIGINT NOT NULL, doctor_id INT NOT NULL,
  certificate_no VARCHAR(40) NOT NULL UNIQUE, exam_date DATE NOT NULL,
  purpose VARCHAR(255) NOT NULL, occupation VARCHAR(150) NOT NULL DEFAULT '',
  findings MEDIUMTEXT NOT NULL, conclusion MEDIUMTEXT NOT NULL,
  expires_at DATE NULL, created_at DATETIME NOT NULL,
  INDEX (visit_id), INDEX (patient_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS medical_documents (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  document_type VARCHAR(24) NOT NULL, source_id BIGINT NOT NULL,
  document_number VARCHAR(80) NOT NULL UNIQUE, revision INT UNSIGNED NOT NULL,
  patient_id BIGINT NOT NULL, patient_label VARCHAR(150) NOT NULL,
  doctor_name VARCHAR(150) NOT NULL, issued_by INT NOT NULL,
  verification_url VARCHAR(255) NOT NULL,
  token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
  access_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  pdf_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  pdf_bytes LONGBLOB NOT NULL,
  print_pdf_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
  print_pdf_bytes LONGBLOB NULL,
  status ENUM('valid','revoked','replaced') NOT NULL DEFAULT 'valid',
  issued_at DATETIME NOT NULL, expires_at DATE NULL,
  revoked_at DATETIME NULL, revoked_by INT NULL, revoked_reason VARCHAR(255) NULL,
  replaced_by BIGINT NULL,
  UNIQUE KEY document_version (document_type,source_id,revision),
  INDEX (patient_id), INDEX (issued_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS medical_document_access (
  document_id BIGINT NOT NULL, client_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, window_start DATETIME NOT NULL,
  attempts INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY(document_id,client_hash,window_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS other_medical_letters (
 id BIGINT AUTO_INCREMENT PRIMARY KEY, letter_type ENUM('lab','radiology','other') NOT NULL,
 visit_id BIGINT NOT NULL, patient_id BIGINT NOT NULL, doctor_id INT NOT NULL,
 letter_no VARCHAR(40) NOT NULL UNIQUE, destination VARCHAR(255) NOT NULL,
 content MEDIUMTEXT NOT NULL, notes MEDIUMTEXT NOT NULL, created_at DATETIME NOT NULL,
 INDEX (visit_id), INDEX (patient_id), INDEX (letter_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
