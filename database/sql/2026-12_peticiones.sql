-- WCD-REQ-001 · Bandeja de peticiones (docs/modulos/7-avisos-peticiones.md)
-- Tabla NUEVA para Laravel; no cambia ninguna tabla ni función existente de dipei (ADR-002).
-- Aplicada solo en la base de laboratorio. Producción: requiere autorización del dueño.
-- Idempotente: se puede correr varias veces.

-- El archivo está en UTF-8; en Windows psql asume otra codificación y dañaría las tildes.
SET client_encoding TO 'UTF8';
CREATE TABLE IF NOT EXISTS dipei.peticion (
	peticion_id              serial PRIMARY KEY,
	fk_negocio               integer NOT NULL REFERENCES dipei.negocio(negocio_id),
	fk_usuario_solicita      integer NOT NULL REFERENCES dipei.usuario(usuario_id),
	peticion_tipo            varchar(30) NOT NULL,
	peticion_datos           text NOT NULL,          -- JSON con lo que se pide (número de compra, valor nuevo...)
	peticion_resumen         varchar(300) NOT NULL,  -- texto que ve el administrador
	peticion_motivo          varchar(300) NOT NULL,
	peticion_estado          varchar(12) NOT NULL DEFAULT 'pendiente'
	                         CHECK (peticion_estado IN ('pendiente', 'aprobada', 'rechazada', 'fallida')),
	peticion_fecha           timestamptz NOT NULL DEFAULT now(),
	fk_usuario_resuelve      integer REFERENCES dipei.usuario(usuario_id),
	peticion_fecha_resuelve  timestamptz,
	peticion_respuesta       varchar(300),           -- motivo del rechazo o nota del administrador
	peticion_resultado       varchar(300)            -- qué se aplicó o por qué falló
);

CREATE INDEX IF NOT EXISTS ix_peticion_estado_fecha ON dipei.peticion (peticion_estado, peticion_fecha DESC);
CREATE INDEX IF NOT EXISTS ix_peticion_solicita ON dipei.peticion (fk_usuario_solicita, peticion_fecha DESC);

GRANT SELECT, INSERT, UPDATE ON dipei.peticion TO wolfcore;
GRANT USAGE, SELECT ON SEQUENCE dipei.peticion_peticion_id_seq TO wolfcore;

-- WCD-REQ-003: peticiones que nacen en la pantalla normal (modo revisión) y aviso al usuario cuando se resuelven.
ALTER TABLE dipei.peticion ADD COLUMN IF NOT EXISTS peticion_origen varchar(60);           -- pantalla donde se pidió
ALTER TABLE dipei.peticion ADD COLUMN IF NOT EXISTS peticion_visto boolean NOT NULL DEFAULT false; -- el usuario ya vio la respuesta
CREATE INDEX IF NOT EXISTS ix_peticion_sin_ver ON dipei.peticion (fk_usuario_solicita) WHERE NOT peticion_visto AND peticion_estado <> 'pendiente';
