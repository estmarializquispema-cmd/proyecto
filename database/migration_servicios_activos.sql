ALTER TABLE `servicio`
    ADD COLUMN IF NOT EXISTS `activo` TINYINT(1) NOT NULL DEFAULT 1 AFTER `id_categoriaS`,
    ADD INDEX IF NOT EXISTS `idx_servicio_activo` (`activo`);

UPDATE `servicio` SET `activo` = 1 WHERE `activo` IS NULL;
