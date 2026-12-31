DROP TABLE IF EXISTS `#__sfpagebuilder_sections`;
DROP TABLE IF EXISTS `#__sfpagebuilder_settings`;
DROP TABLE IF EXISTS `#__sfpagebuilder_elements`;
DROP TABLE IF EXISTS `#__sfpagebuilder_keys`;
DROP TABLE IF EXISTS `#__sfpagebuilder_connections`;
DROP TABLE IF EXISTS `#__sfpagebuilder_pages`;
DELETE FROM `#__history` WHERE `item_id` LIKE 'com\_sfpagebuilder.page.%';
