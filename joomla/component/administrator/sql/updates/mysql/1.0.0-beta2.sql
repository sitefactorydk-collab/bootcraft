-- 1.0.0-beta2: layouts of articles. The same statement as in install.mysql.sql.
CREATE TABLE IF NOT EXISTS `#__bootcraft_articles` (
  `article_id` int unsigned NOT NULL,
  `content` mediumtext NOT NULL,
  `text` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `active` tinyint NOT NULL DEFAULT 1,
  `modified` datetime NOT NULL,
  `modified_by` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`article_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;
