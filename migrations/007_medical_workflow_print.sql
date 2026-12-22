-- Additive only. Apply after 006. Existing documents and their QR/access hashes stay untouched.
CREATE TABLE IF NOT EXISTS medical_document_short_codes (
  code_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS medical_print_tickets (
  ticket_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
  document_id BIGINT NOT NULL,
  expires_epoch BIGINT UNSIGNED NOT NULL,
  INDEX (expires_epoch),
  CONSTRAINT fk_print_ticket_doc FOREIGN KEY (document_id) REFERENCES medical_documents(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS color_vision_certificates (
  id BIGINT AUTO_INCREMENT PRIMARY KEY, visit_id BIGINT NOT NULL,
  patient_id BIGINT NOT NULL, doctor_id INT NOT NULL,
  certificate_no VARCHAR(40) NOT NULL UNIQUE, exam_date DATE NOT NULL,
  purpose VARCHAR(255) NOT NULL, color_vision VARCHAR(40) NOT NULL,
  conclusion MEDIUMTEXT NOT NULL, created_at DATETIME NOT NULL,
  INDEX (visit_id), INDEX (patient_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT IGNORE INTO ams_schema_migrations(version,applied_at)
SELECT '007_medical_workflow_print',NOW()
WHERE EXISTS (SELECT 1 FROM ams_schema_migrations WHERE version='006_medical_pdf_v2')
AND (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='medical_document_short_codes' AND COLUMN_NAME IN ('code_hash'))=1
AND (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='medical_print_tickets' AND COLUMN_NAME IN ('ticket_hash','document_id','expires_epoch'))=3
AND (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='color_vision_certificates' AND COLUMN_NAME IN ('id','visit_id','patient_id','doctor_id','certificate_no','exam_date','purpose','color_vision','conclusion','created_at'))=10;
