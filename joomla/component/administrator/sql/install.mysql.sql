CREATE TABLE IF NOT EXISTS `#__bootcraft_pages` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `asset_id` int unsigned NOT NULL DEFAULT 0,
  `title` varchar(255) NOT NULL DEFAULT '',
  `alias` varchar(400) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT '',
  `content` mediumtext NOT NULL,
  `published` tinyint NOT NULL DEFAULT 0,
  `access` int unsigned NOT NULL DEFAULT 1,
  `language` char(7) NOT NULL DEFAULT '*',
  `metadesc` text NOT NULL,
  `robots` varchar(50) NOT NULL DEFAULT '',
  `publish_up` datetime NULL DEFAULT NULL,
  `publish_down` datetime NULL DEFAULT NULL,
  `created` datetime NOT NULL,
  `created_by` int unsigned NOT NULL DEFAULT 0,
  `modified` datetime NOT NULL,
  `modified_by` int unsigned NOT NULL DEFAULT 0,
  `checked_out` int unsigned NULL DEFAULT NULL,
  `checked_out_time` datetime NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_alias` (`alias`(191)),
  KEY `idx_published` (`published`),
  KEY `idx_access` (`access`),
  KEY `idx_language` (`language`),
  KEY `idx_created_by` (`created_by`),
  KEY `idx_checked_out` (`checked_out`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__bootcraft_connections` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned NOT NULL,
  `client` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `name` varchar(100) NOT NULL DEFAULT '',
  `host` varchar(255) NOT NULL DEFAULT '',
  `access` varchar(50) NOT NULL,
  `credential` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `created` int unsigned NOT NULL,
  `last_used` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__bootcraft_keys` (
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

CREATE TABLE IF NOT EXISTS `#__bootcraft_elements` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `type` varchar(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `approved` mediumtext NULL,
  `draft` mediumtext NULL,
  `revision` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `created` datetime NOT NULL,
  `created_by` int unsigned NOT NULL DEFAULT 0,
  `modified` datetime NOT NULL,
  `modified_by` int unsigned NOT NULL DEFAULT 0,
  `approved_time` datetime NULL DEFAULT NULL,
  `approved_by` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_type` (`type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__bootcraft_settings` (
  `name` varchar(50) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `value` mediumtext NOT NULL,
  `revision` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `modified` datetime NOT NULL,
  `modified_by` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__bootcraft_sections` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(100) NOT NULL,
  `content` mediumtext NOT NULL,
  `created` datetime NOT NULL,
  `created_by` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_title` (`title`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__bootcraft_articles` (
  `article_id` int unsigned NOT NULL,
  `content` mediumtext NOT NULL,
  `text` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `active` tinyint NOT NULL DEFAULT 1,
  `modified` datetime NOT NULL,
  `modified_by` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`article_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__bootcraft_modules` (
  `module_id` int unsigned NOT NULL,
  `content` mediumtext NOT NULL,
  `modified` datetime NOT NULL,
  `modified_by` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`module_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__bootcraft_parts` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(255) NOT NULL DEFAULT '',
  `kind` varchar(10) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `position` varchar(50) NOT NULL DEFAULT '',
  `content` mediumtext NOT NULL,
  `published` tinyint NOT NULL DEFAULT 0,
  `language` char(7) NOT NULL DEFAULT '*',
  `assignment` varchar(10) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'all',
  `menu_items` text NOT NULL,
  `sticky` varchar(10) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'never',
  `created` datetime NOT NULL,
  `created_by` int unsigned NOT NULL DEFAULT 0,
  `modified` datetime NOT NULL,
  `modified_by` int unsigned NOT NULL DEFAULT 0,
  `checked_out` int unsigned NULL DEFAULT NULL,
  `checked_out_time` datetime NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_published` (`published`),
  KEY `idx_checked_out` (`checked_out`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;
