-- 1.1.0: headers and footers. The same statement as in install.mysql.sql.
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
