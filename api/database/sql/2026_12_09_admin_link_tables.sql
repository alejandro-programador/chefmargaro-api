-- Productos ocultos de una familia de bebida (ej. VASO NESTEA) para los extras de bebida.
-- En producción ya existen extra_extra, contact_messages y xetux_product_mappings
-- (las creó el otro dev); solo faltaba esta. Se puede correr varias veces.
-- Es la misma tabla que crea la migración 2026_12_09_120000_create_admin_link_tables.php.

CREATE TABLE IF NOT EXISTS `extra_hidden_products` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `extra_id` BIGINT UNSIGNED NOT NULL,
  `xetux_product_id` INT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `extra_hidden_products_extra_id_xetux_product_id_unique` (`extra_id`, `xetux_product_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
