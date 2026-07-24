USE express_pickup;

CREATE TABLE IF NOT EXISTS share_links (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id BIGINT UNSIGNED NOT NULL,
 token_hash CHAR(64) NOT NULL UNIQUE,
 token_ciphertext TEXT NULL,
 expires_at DATETIME NOT NULL,
 revoked_at DATETIME NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 INDEX idx_share_user_active(user_id, revoked_at, expires_at),
 CONSTRAINT fk_share_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
SET @has_token_ciphertext := (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='share_links' AND column_name='token_ciphertext');
SET @ddl := IF(@has_token_ciphertext=0,'ALTER TABLE share_links ADD COLUMN token_ciphertext TEXT NULL AFTER token_hash','SELECT 1');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;
CREATE TABLE IF NOT EXISTS share_link_parcels (
 share_id BIGINT UNSIGNED NOT NULL,
 parcel_id BIGINT UNSIGNED NOT NULL,
 PRIMARY KEY(share_id, parcel_id),
 CONSTRAINT fk_share_item_share FOREIGN KEY(share_id) REFERENCES share_links(id) ON DELETE CASCADE,
 CONSTRAINT fk_share_item_parcel FOREIGN KEY(parcel_id) REFERENCES parcels(id) ON DELETE CASCADE
) ENGINE=InnoDB;
