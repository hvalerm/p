-- Antes de ejecutar, respaldar la base y comprobar que la vista existente
-- coincide con la definicion de produccion usada aqui. Seleccionar la base
-- OpenDoors y adaptar la referencia a empresas si tiene otro nombre.
-- Consultar SHOW CREATE VIEW v_od_locales y conservar su DEFINER y permisos:
-- ejecutar la recreacion como el DEFINER original o agregarlo explicitamente.
-- El DDL no es atomico.
ALTER TABLE locales
  MODIFY latitud DECIMAL(10,7) NULL DEFAULT NULL,
  MODIFY longitud DECIMAL(10,7) NULL DEFAULT NULL;

-- Una vista SELECT * ya creada no incorpora automaticamente columnas nuevas.
CREATE OR REPLACE ALGORITHM=MERGE SQL SECURITY DEFINER VIEW v_od_locales AS
SELECT t.* FROM locales t
WHERE EXISTS (
    SELECT 1 FROM empresas.empresas_modulos em
    INNER JOIN empresas.modulos m ON m.idModulo = em.idModulo
    WHERE em.idEmpresa = t.idEmpresa AND m.nombreModulo = 'OpenDoors'
      AND m.habilitado = 1 AND em.habilitado = 1
      AND em.licenciaExpira > UTC_TIMESTAMP()
) WITH CASCADED CHECK OPTION;
