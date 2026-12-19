-- Migration: Dynamic UPI & QR Payment System + UTR Verification
ALTER TABLE payment_settings
  MODIFY COLUMN active_gateway ENUM('upi_qr','razorpay','cashfree','demo_test') NOT NULL DEFAULT 'upi_qr',
  ADD COLUMN upi_enabled TINYINT(1) NOT NULL DEFAULT 1 AFTER active_gateway,
  ADD COLUMN upi_id VARCHAR(120) NOT NULL DEFAULT 'pyqlab@upi' AFTER upi_enabled,
  ADD COLUMN upi_merchant_name VARCHAR(120) NOT NULL DEFAULT 'PYQLAB' AFTER upi_id,
  ADD COLUMN upi_qr_note_prefix VARCHAR(30) NOT NULL DEFAULT 'PYQ' AFTER upi_merchant_name,
  ADD COLUMN static_qr_image VARCHAR(255) NULL DEFAULT NULL AFTER upi_qr_note_prefix;

UPDATE payment_settings
  SET active_gateway = 'upi_qr', upi_enabled = 1
  WHERE id = 1 AND active_gateway = 'demo_test';

ALTER TABLE orders
  MODIFY COLUMN status ENUM('pending','pending_verification','paid','failed','rejected','refunded') NOT NULL DEFAULT 'pending',
  MODIFY COLUMN payment_status ENUM('pending','pending_verification','paid','success','failed','rejected','refunded') NOT NULL DEFAULT 'pending',
  ADD COLUMN utr_number VARCHAR(50) NULL DEFAULT NULL AFTER payment_method,
  ADD COLUMN payment_proof VARCHAR(255) NULL DEFAULT NULL AFTER utr_number,
  ADD COLUMN verified_by BIGINT UNSIGNED NULL DEFAULT NULL AFTER paid_at,
  ADD COLUMN verified_at DATETIME NULL DEFAULT NULL AFTER verified_by,
  ADD COLUMN rejection_reason TEXT NULL DEFAULT NULL AFTER verified_at,
  ADD UNIQUE KEY uk_orders_utr (utr_number);
