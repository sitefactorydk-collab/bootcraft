DROP TABLE IF EXISTS `#__bootcraft_articles`;
DROP TABLE IF EXISTS `#__bootcraft_sections`;
DROP TABLE IF EXISTS `#__bootcraft_settings`;
DROP TABLE IF EXISTS `#__bootcraft_elements`;
DROP TABLE IF EXISTS `#__bootcraft_keys`;
DROP TABLE IF EXISTS `#__bootcraft_connections`;
DROP TABLE IF EXISTS `#__bootcraft_pages`;
DELETE FROM `#__history` WHERE `item_id` LIKE 'com\_bootcraft.page.%';
DELETE FROM `#__history` WHERE `item_id` LIKE 'com\_bootcraft.article.%';
