CREATE TABLE IF NOT EXISTS notification_preferences (
 user_id BIGINT UNSIGNED PRIMARY KEY,
 new_pending_enabled TINYINT(1) NOT NULL DEFAULT 1,
 daily_enabled TINYINT(1) NOT NULL DEFAULT 0,
 daily_time TIME NOT NULL DEFAULT '20:00:00',
 timezone VARCHAR(64) NOT NULL DEFAULT 'Asia/Shanghai',
 last_daily_sent_date DATE NULL,
 last_overdue_sent_date DATE NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 CONSTRAINT fk_notification_pref_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
SET @has_last_overdue := (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='notification_preferences' AND column_name='last_overdue_sent_date');
SET @ddl := IF(@has_last_overdue=0,'ALTER TABLE notification_preferences ADD COLUMN last_overdue_sent_date DATE NULL AFTER last_daily_sent_date','SELECT 1');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;
CREATE TABLE IF NOT EXISTS push_subscriptions (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id BIGINT UNSIGNED NOT NULL,
 endpoint VARCHAR(2048) NOT NULL,
 endpoint_hash CHAR(64) NOT NULL,
 p256dh VARCHAR(255) NOT NULL,
 auth VARCHAR(255) NOT NULL,
 content_encoding VARCHAR(32) NOT NULL DEFAULT 'aes128gcm',
 user_agent VARCHAR(500) NOT NULL DEFAULT '',
 last_success_at DATETIME NULL,
 last_error VARCHAR(255) NOT NULL DEFAULT '',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_push_endpoint(endpoint_hash),
 INDEX idx_push_user(user_id),
 CONSTRAINT fk_push_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
