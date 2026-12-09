-- Tablas para: extras dentro de un extra, productos ocultos de una familia de bebida,
-- mensajes de Contáctanos y Configuración Xetux.
-- Es lo mismo que la migración 2026_12_09_120000_create_admin_link_tables.php.
-- Se puede correr varias veces: no toca tablas que ya existan.

CREATE TABLE IF NOT EXISTS `extra_extra` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `parent_extra_id` INT NOT NULL,
  `child_extra_id` INT NOT NULL,
  `sort_order` INT NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `extra_extra_parent_extra_id_child_extra_id_unique` (`parent_extra_id`, `child_extra_id`),
  KEY `extra_extra_child_extra_id_index` (`child_extra_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `extra_hidden_products` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `extra_id` INT NOT NULL,
  `xetux_product_id` INT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `extra_hidden_products_extra_id_xetux_product_id_unique` (`extra_id`, `xetux_product_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `contact_messages` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(100) NOT NULL,
  `email` VARCHAR(150) NOT NULL,
  `message` TEXT NOT NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `contact_messages_created_at_index` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `xetux_product_mappings` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `type` VARCHAR(30) NOT NULL,
  `logical_key` VARCHAR(100) NOT NULL,
  `xetux_product_name` VARCHAR(150) NOT NULL,
  `label` VARCHAR(100) NULL DEFAULT NULL,
  `sort_order` INT NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `xetux_product_mappings_type_logical_key_unique` (`type`, `logical_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
