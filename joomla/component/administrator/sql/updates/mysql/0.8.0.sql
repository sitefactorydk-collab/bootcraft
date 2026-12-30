ALTER TABLE `#__sfpagebuilder_connections` MODIFY `access` varchar(50) NOT NULL;

CREATE TABLE IF NOT EXISTS `#__sfpagebuilder_elements` (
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
