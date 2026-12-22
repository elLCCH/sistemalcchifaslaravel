-- Ejecutar una sola vez en una base existente con las tablas del registro.
-- Para bases nuevas, estas columnas ya están en el SQL de creación.
ALTER TABLE rubros_evaluacion
  ADD COLUMN clase ENUM('NOTA', 'TEXTO') NOT NULL DEFAULT 'NOTA' AFTER tipo;

ALTER TABLE notas_rubro
  ADD COLUMN valor_texto TEXT NULL AFTER nota;
