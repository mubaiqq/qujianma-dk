USE express_pickup;

CREATE TABLE IF NOT EXISTS ai_providers (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  display_name VARCHAR(80) NOT NULL,
  base_url VARCHAR(500) NOT NULL,
  api_key_ciphertext TEXT NOT NULL,
  api_key_hint VARCHAR(20) NOT NULL DEFAULT '',
  model_name VARCHAR(160) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 0,
  last_test_status ENUM('untested','success','failed') NOT NULL DEFAULT 'untested',
  last_test_message VARCHAR(255) NOT NULL DEFAULT '',
  last_tested_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_ai_user_active(user_id,is_active),
  CONSTRAINT fk_ai_provider_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

DROP PROCEDURE IF EXISTS pickup_add_ai_columns;
DELIMITER //
CREATE PROCEDURE pickup_add_ai_columns()
BEGIN
  IF NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='incoming_messages' AND column_name='ai_status') THEN
    ALTER TABLE incoming_messages
      ADD ai_status ENUM('legacy','pending','success','not_pickup','failed','no_config') NOT NULL DEFAULT 'legacy' AFTER parse_status,
      ADD ai_provider_id BIGINT UNSIGNED NULL AFTER ai_status,
      ADD ai_model VARCHAR(160) NOT NULL DEFAULT '' AFTER ai_provider_id,
      ADD ai_result_json JSON NULL AFTER ai_model,
      ADD ai_error VARCHAR(500) NOT NULL DEFAULT '' AFTER ai_result_json,
      ADD ai_processed_at DATETIME NULL AFTER ai_error,
      ADD ai_attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0 AFTER ai_processed_at,
      ADD KEY idx_message_ai_status(user_id,ai_status,received_at),
      ADD CONSTRAINT fk_message_ai_provider FOREIGN KEY(ai_provider_id) REFERENCES ai_providers(id) ON DELETE SET NULL;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='stations' AND column_name='address') THEN
    ALTER TABLE stations
      ADD address VARCHAR(255) NOT NULL DEFAULT '' AFTER normalized_name,
      ADD use_count INT UNSIGNED NOT NULL DEFAULT 0 AFTER address,
      ADD last_used_at DATETIME NULL AFTER use_count;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='parcels' AND column_name='pickup_time_text') THEN
    ALTER TABLE parcels ADD pickup_time_text VARCHAR(80) NOT NULL DEFAULT '' AFTER courier_name;
  END IF;
END//
DELIMITER ;
CALL pickup_add_ai_columns();
DROP PROCEDURE pickup_add_ai_columns;
