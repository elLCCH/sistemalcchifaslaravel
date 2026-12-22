-- Ejecutar una sola vez en una base existente que ya tenga rubros_evaluacion.
-- Las instalaciones nuevas ya incluyen estas columnas en el SQL de creación.
ALTER TABLE rubros_evaluacion
  ADD COLUMN ponderacion DECIMAL(6,2) NULL AFTER es_asistencia,
  ADD COLUMN fijo_final TINYINT(1) NOT NULL DEFAULT 0 AFTER ponderacion;

-- Conserva la ubicación final de las asistencias ya existentes.
UPDATE rubros_evaluacion
SET fijo_final = 1
WHERE es_asistencia = 1;
