CREATE TABLE video_import_settings (id TINYINT PRIMARY KEY, uuid CHAR(36) NOT NULL UNIQUE, low_queue INT NOT NULL DEFAULT 10, paused BOOLEAN NOT NULL DEFAULT 0, review_changes BOOLEAN NOT NULL DEFAULT 1) ENGINE=InnoDB;
INSERT INTO video_import_settings(id,uuid) VALUES(1,UUID());
CREATE TABLE video_import_sources (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(100) NOT NULL, connection_key VARCHAR(80) UNIQUE NOT NULL, uuid CHAR(36) UNIQUE NOT NULL, uploader BIGINT NOT NULL, enabled BOOLEAN DEFAULT 0, policy VARCHAR(16) DEFAULT 'review', fallback BIGINT DEFAULT NULL, config JSON NOT NULL, categories JSON NOT NULL, health VARCHAR(190) DEFAULT 'Unchecked', available BIGINT DEFAULT 0, checked DATETIME, created DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TABLE video_import_category_maps (
 source INT UNSIGNED NOT NULL, category BIGINT NOT NULL, action VARCHAR(16) NOT NULL, targets JSON NOT NULL, PRIMARY KEY(source,category), FOREIGN KEY(source) REFERENCES video_import_sources(id)
) ENGINE=InnoDB;
CREATE TABLE video_import_schedules (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,name VARCHAR(100) NOT NULL,enabled BOOLEAN DEFAULT 0,source INT UNSIGNED,filters JSON NOT NULL,minutes INT NOT NULL,qty INT NOT NULL,method VARCHAR(20) NOT NULL,days VARCHAR(20) NOT NULL,opens TIME,closes TIME,zone VARCHAR(80) NOT NULL,cap INT NOT NULL,jitter INT NOT NULL,last_run DATETIME,next_run DATETIME, cursor_id BIGINT DEFAULT 0, KEY due(enabled,next_run)
) ENGINE=InnoDB;
CREATE TABLE video_import_items (
 id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT, source INT UNSIGNED NOT NULL, original BIGINT NOT NULL, origin_uuid CHAR(36) NOT NULL, destination BIGINT UNIQUE, schedule INT UNSIGNED, status VARCHAR(24) NOT NULL, priority INT NOT NULL DEFAULT 0,shuffle DOUBLE NOT NULL, snapshot JSON NOT NULL, overrides JSON NOT NULL, categories JSON NOT NULL, views BIGINT DEFAULT 0, actor BIGINT, approved DATETIME, published DATETIME, checked DATETIME, retries INT DEFAULT 0,retry_at DATETIME,error VARCHAR(250),created DATETIME DEFAULT CURRENT_TIMESTAMP, updated DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE(source,original), UNIQUE(origin_uuid,original), KEY pending(status,schedule,approved), KEY randompick(status,shuffle), KEY maintenance(status,checked),KEY calendar(schedule,published),FOREIGN KEY(source) REFERENCES video_import_sources(id)
) ENGINE=InnoDB;
CREATE TABLE video_import_categories(vid BIGINT NOT NULL, category BIGINT NOT NULL,PRIMARY KEY(vid,category),KEY(category,vid)) ENGINE=InnoDB;
CREATE TABLE video_import_logs(id BIGINT PRIMARY KEY AUTO_INCREMENT,source INT,original BIGINT,destination BIGINT,schedule INT,actor BIGINT,action VARCHAR(40),result VARCHAR(250),created DATETIME DEFAULT CURRENT_TIMESTAMP,KEY(created),KEY(source,original)) ENGINE=InnoDB;
CREATE TABLE video_import_jobs(id BIGINT PRIMARY KEY AUTO_INCREMENT,source INT,actor BIGINT,action VARCHAR(24),payload JSON,cursor_id BIGINT DEFAULT 0,total INT DEFAULT 0,status VARCHAR(16) DEFAULT 'pending',created DATETIME DEFAULT CURRENT_TIMESTAMP,KEY(status,id)) ENGINE=InnoDB;
ALTER TABLE video ENGINE=InnoDB, ADD import_item_id BIGINT UNSIGNED NULL, ADD UNIQUE KEY imported(import_item_id);
ALTER TABLE channel ENGINE=InnoDB;
ALTER TABLE signup ENGINE=InnoDB;
ALTER TABLE tags ENGINE=InnoDB;
