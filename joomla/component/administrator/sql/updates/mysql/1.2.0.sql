-- 1.2.0: headers that stay at the top. The same column as in install.mysql.sql.
ALTER TABLE `#__bootcraft_parts` ADD COLUMN `sticky` varchar(10) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'never' AFTER `menu_items`;
