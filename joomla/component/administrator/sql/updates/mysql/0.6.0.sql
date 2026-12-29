-- 0.6.0: AI apps that users have connected, and their keys. The same statements as in install.mysql.sql.
CREATE TABLE IF NOT EXISTS `#__sfpagebuilder_connections` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned NOT NULL,
  `client` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `name` varchar(100) NOT NULL DEFAULT '',
  `host` varchar(255) NOT NULL DEFAULT '',
  `access` varchar(20) NOT NULL,
  `created` int unsigned NOT NULL,
  `last_used` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__sfpagebuilder_keys` (
  `fingerprint` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `connection_id` int unsigned NOT NULL,
  `kind` varchar(10) NOT NULL,
  `expires` int unsigned NOT NULL,
  `used` int unsigned NULL DEFAULT NULL,
  `proof` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '',
  PRIMARY KEY (`fingerprint`),
  KEY `idx_connection_id` (`connection_id`),
  KEY `idx_expires` (`expires`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;
