-- 1.0.0-beta3: layouts of modules. The same statement as in install.mysql.sql.
CREATE TABLE IF NOT EXISTS `#__bootcraft_modules` (
  `module_id` int unsigned NOT NULL,
  `content` mediumtext NOT NULL,
  `modified` datetime NOT NULL,
  `modified_by` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`module_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;
