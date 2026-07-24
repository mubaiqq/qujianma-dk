DELIMITER //
CREATE PROCEDURE migrate_station_settings()
BEGIN
  IF NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='stations' AND column_name='courier_names') THEN
    ALTER TABLE stations ADD courier_names VARCHAR(255) NOT NULL DEFAULT '' AFTER address;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='stations' AND column_name='is_manual') THEN
    ALTER TABLE stations ADD is_manual TINYINT(1) NOT NULL DEFAULT 0 AFTER courier_names;
  END IF;
END//
CALL migrate_station_settings()//
DROP PROCEDURE migrate_station_settings//
DELIMITER ;
