-- WCD-REQ-011 · Centro de Remates: revisar, aplazar las excepciones y confirmar en una sola pantalla.
-- Ficha: docs/modulos/4-centro-remates.md. Orden de dirección del 28-dic-2026.
--
--   Preparar    fn_remate_preparar pone en proceso de remate (estado 8) los contratos que cumplen la regla de vencidos.
--   Clasificar  fn_remate_evaluar dice en qué está CADA contrato de la sede y por qué. Es la única que decide: la usan la
--               pantalla, el resumen, la confirmación y los informes.
--   Aplazar     fn_remate_aplazar guarda motivo, fecha y responsable, contrato por contrato. No toca capital, intereses,
--               vencimiento, caja, tasas ni inventario.
--   Confirmar   fn_remate_confirmar vuelve a revisar todo; si algo cambió desde el resumen no hace nada. El retiro lo hace la
--               función de siempre (fn_remate_retirar): mismas filas en retiro, detalle y caja que hoy. Guarda el acta.
--
-- La regla NO cambia: son los parámetros de vencidos de siempre (hoy, 5 meses completos sin pagar) y el corte del día 17 del
-- mes anterior. Los límites de aplazamientos, la gracia, las reglas por sede o categoría y el ingreso al almacén por lote
-- quedan APAGADOS hasta que dirección los apruebe.
--
-- Agrega tablas, funciones, disparadores, ajustes y menús 159 a 169. No cambia ninguna función existente de dipei.
-- Requiere (Proyectodiamantes) 2026-11_remates, _diamante_remate_conceptos y _diamante_remate_auto; y (WolfCore)
-- 2026-12_prorrogas_entre_sedes, 2026-12_abono_capital_mismo_contrato y 2026-12_reglas_caja_bajas_permisos.
-- Idempotente. Como postgres. Aplicada solo en la base de laboratorio. Producción: requiere autorización de dirección.
-- Reversión: database/sql/reversion/2026-12_centro_remates_revertir.sql (apaga menús y disparadores; no borra datos).

SET client_encoding TO 'UTF8';
BEGIN;

DO $$
BEGIN
	IF to_regclass('dipei.remate_decision') IS NULL OR to_regclass('dipei.prorroga_sede') IS NULL OR to_regclass('dipei.abono_capital') IS NULL
	   OR to_regprocedure('dipei.fn_usuario_administrador(integer)') IS NULL OR to_regprocedure('dipei.fn_remate_retirar(integer, integer[], integer, integer, date)') IS NULL THEN
		RAISE EXCEPTION 'Falta una migración: vea en la cabecera de este archivo las que van antes';
	END IF;
END
$$;

-- ---------------------------------------------------------------------------------------------------------------------
-- 1. Tablas
-- ---------------------------------------------------------------------------------------------------------------------
-- Motivos con su texto listo. {fecha}, {sucursal} y {responsable} se cambian al guardar.
CREATE TABLE IF NOT EXISTS dipei.remate_plantilla (
	codigo              varchar(8) PRIMARY KEY CHECK (codigo ~ '^AP[0-9]{2,4}$'),
	nombre              varchar(60) NOT NULL,
	texto               varchar(300) NOT NULL DEFAULT '',
	clase               varchar(12) NOT NULL CHECK (clase IN ('PROMESA', 'GESTION', 'VERIFICACION', 'AUTORIZACION', 'OTRO')),
	plazo               varchar(8) NOT NULL DEFAULT 'FECHA' CHECK (plazo IN ('HOY', 'MANANA', 'SEMANA', 'FECHA')), -- fecha que propone la pantalla
	pide_fecha          boolean NOT NULL DEFAULT true,
	pide_observacion    boolean NOT NULL DEFAULT false,
	pide_sucursal       boolean NOT NULL DEFAULT false,
	pide_responsable    boolean NOT NULL DEFAULT false,
	bloquea             boolean NOT NULL DEFAULT false,   -- true: el contrato no se remata hasta que alguien lo verifique
	permite_varios      boolean NOT NULL DEFAULT true,
	orden               smallint NOT NULL DEFAULT 0,
	activo              boolean NOT NULL DEFAULT true,
	actualizado         timestamptz NOT NULL DEFAULT now()
);
COMMENT ON TABLE dipei.remate_plantilla IS 'Motivos de aplazamiento con su observación automática (WCD-REQ-011).';

INSERT INTO dipei.remate_plantilla (codigo, nombre, texto, clase, plazo, pide_fecha, pide_observacion, pide_sucursal, pide_responsable, bloquea, orden) VALUES
	('AP01', 'Promesa de pago', 'Cliente se compromete a realizar el pago el {fecha}.', 'PROMESA', 'FECHA', true, false, false, false, false, 1),
	('AP02', 'Cliente viene hoy', 'Cliente informa que se presentará durante el día de hoy.', 'PROMESA', 'HOY', true, false, false, false, false, 2),
	('AP03', 'Cliente viene mañana', 'Cliente informa que se presentará el {fecha}.', 'PROMESA', 'MANANA', true, false, false, false, false, 3),
	('AP04', 'Cliente viene esta semana', 'Cliente se compromete a presentarse antes del {fecha}.', 'PROMESA', 'SEMANA', true, false, false, false, false, 4),
	('AP05', 'Abono pendiente', 'Cliente realizará un abono a capital el {fecha}.', 'PROMESA', 'FECHA', true, false, false, false, false, 5),
	('AP06', 'Renovación pendiente', 'Cliente manifiesta intención de renovar el contrato el {fecha}.', 'PROMESA', 'FECHA', true, false, false, false, false, 6),
	('AP07', 'Contacto pendiente', 'Pendiente de gestionar contacto con el cliente.', 'GESTION', 'FECHA', true, false, false, false, false, 7),
	('AP08', 'Pago pendiente', 'Pendiente de verificar el pago informado por el cliente.', 'VERIFICACION', 'HOY', false, false, false, false, true, 8),
	('AP09', 'Pago en otra sucursal', 'Pendiente de verificar el pago informado en {sucursal}.', 'VERIFICACION', 'HOY', false, false, true, false, true, 9),
	('AP10', 'Autorización administrativa', 'Aplazamiento autorizado por {responsable} hasta el {fecha}.', 'AUTORIZACION', 'FECHA', true, false, false, true, false, 10),
	('AP11', 'Situación especial', 'Aplazamiento autorizado hasta el {fecha}.', 'AUTORIZACION', 'FECHA', true, false, false, false, false, 11),
	('AP12', 'Verificación de artículo', 'Pendiente de verificación física del artículo.', 'VERIFICACION', 'HOY', false, false, false, false, true, 12),
	('AP13', 'Inconsistencia', 'Contrato pendiente de revisión por inconsistencia de información.', 'VERIFICACION', 'HOY', false, false, false, false, true, 13),
	('AP14', 'Revisión administrativa', 'Pendiente de decisión administrativa.', 'VERIFICACION', 'HOY', false, false, false, false, true, 14),
	('AP15', 'Otro motivo', '', 'OTRO', 'FECHA', true, true, false, false, false, 15)
ON CONFLICT (codigo) DO NOTHING;

CREATE TABLE IF NOT EXISTS dipei.remate_aplazamiento (
	aplazamiento_id     serial PRIMARY KEY,
	fk_compra           integer NOT NULL REFERENCES dipei.compra (compra_id),
	fk_negocio          integer NOT NULL REFERENCES dipei.negocio (negocio_id),
	fk_lote             integer REFERENCES dipei.remate_lote (lote_id),
	fk_plantilla        varchar(8) NOT NULL REFERENCES dipei.remate_plantilla (codigo),
	motivo              varchar(60) NOT NULL,             -- nombre de la plantilla ese día: si después la cambian, la historia no
	texto               varchar(400) NOT NULL,            -- observación automática ya escrita
	observacion         varchar(300),
	fecha_compromiso    date,
	fk_negocio_informado integer REFERENCES dipei.negocio (negocio_id), -- sucursal donde el cliente dice que pagó
	responsable         varchar(80),                      -- quien autorizó, cuando el motivo lo pide
	bloquea             boolean NOT NULL DEFAULT false,
	es_promesa          boolean NOT NULL DEFAULT false,
	fk_usuario          integer NOT NULL REFERENCES dipei.usuario (usuario_id),
	creado              timestamptz NOT NULL DEFAULT now(),
	estado              varchar(12) NOT NULL DEFAULT 'VIGENTE' CHECK (estado IN ('VIGENTE', 'CUMPLIDO', 'INCUMPLIDO', 'REEMPLAZADO', 'RESUELTO')),
	resultado           varchar(300),
	fk_prorroga         integer REFERENCES dipei.prorroga (prorroga_id),
	fk_usuario_cierre   integer REFERENCES dipei.usuario (usuario_id),
	cerrado             timestamptz,
	CONSTRAINT remate_aplazamiento_cierre_ck CHECK ((estado = 'VIGENTE') = (cerrado IS NULL))
);
CREATE UNIQUE INDEX IF NOT EXISTS ux_remate_aplazamiento_vigente ON dipei.remate_aplazamiento (fk_compra) WHERE estado = 'VIGENTE';
CREATE INDEX IF NOT EXISTS ix_remate_aplazamiento_compra ON dipei.remate_aplazamiento (fk_compra, aplazamiento_id);
CREATE INDEX IF NOT EXISTS ix_remate_aplazamiento_sede ON dipei.remate_aplazamiento (fk_negocio, estado, fecha_compromiso);
CREATE INDEX IF NOT EXISTS ix_remate_aplazamiento_lote ON dipei.remate_aplazamiento (fk_lote);
COMMENT ON TABLE dipei.remate_aplazamiento IS 'Aplazamientos y promesas del remate, uno por contrato (WCD-REQ-011). Solo los escriben fn_remate_*. No cambian el contrato.';

CREATE INDEX IF NOT EXISTS ix_compra_origen ON dipei.compra (fk_negocio, fk_compra_origen) WHERE fk_compra_origen IS NOT NULL;

CREATE TABLE IF NOT EXISTS dipei.remate_borrador (
	fk_lote     integer NOT NULL REFERENCES dipei.remate_lote (lote_id),
	fk_usuario  integer NOT NULL REFERENCES dipei.usuario (usuario_id),
	datos       jsonb NOT NULL,
	guardado    timestamptz NOT NULL DEFAULT now(),
	PRIMARY KEY (fk_lote, fk_usuario)
);
COMMENT ON TABLE dipei.remate_borrador IS 'Cómo dejó cada persona la pantalla del remate: filtro, búsqueda, marcados y nota.';

CREATE TABLE IF NOT EXISTS dipei.remate_acta (
	acta_id         serial PRIMARY KEY,
	fk_lote         integer NOT NULL UNIQUE REFERENCES dipei.remate_lote (lote_id),  -- un lote solo se remata una vez
	fk_negocio      integer NOT NULL REFERENCES dipei.negocio (negocio_id),
	numero          integer NOT NULL,
	fecha           date NOT NULL,                        -- fecha de caja del retiro
	fecha_vencidos  date NOT NULL,                        -- fecha con la que se revisaron los vencimientos
	contratos       integer NOT NULL,
	articulos       integer NOT NULL,
	clientes        integer NOT NULL,
	capital         numeric(16,2) NOT NULL,
	sobrecosto      numeric(16,2) NOT NULL,
	aplazados       integer NOT NULL DEFAULT 0,
	por_revisar     integer NOT NULL DEFAULT 0,
	renovados       integer NOT NULL DEFAULT 0,
	observacion     varchar(300),
	fk_usuario      integer NOT NULL REFERENCES dipei.usuario (usuario_id),
	creado          timestamptz NOT NULL DEFAULT now(),
	UNIQUE (fk_negocio, numero)
);
CREATE TABLE IF NOT EXISTS dipei.remate_acta_detalle (
	fk_acta         integer NOT NULL REFERENCES dipei.remate_acta (acta_id),
	fk_compra       integer NOT NULL REFERENCES dipei.compra (compra_id),
	codigo          varchar(20) NOT NULL,                 -- cómo quedó: LISTO = rematado
	grupo           varchar(12) NOT NULL,
	explicacion     varchar(400) NOT NULL,
	capital         numeric(16,2) NOT NULL,
	sobrecosto      numeric(16,2),
	meses_vencidos  integer,
	fk_retiro       integer REFERENCES dipei.retiro (retiro_id),
	PRIMARY KEY (fk_acta, fk_compra)
);
CREATE INDEX IF NOT EXISTS ix_remate_acta_detalle_compra ON dipei.remate_acta_detalle (fk_compra);
COMMENT ON TABLE dipei.remate_acta IS 'Acta de cada remate confirmado. El PDF y el Excel salen de aquí: imprimirlos no repite movimientos.';

-- Calendario de cada sede. cada_dias vacío = sin frecuencia aprobada.
CREATE TABLE IF NOT EXISTS dipei.remate_sede (
	fk_negocio      integer PRIMARY KEY REFERENCES dipei.negocio (negocio_id),
	proxima_fecha   date,
	cada_dias       smallint CHECK (cada_dias BETWEEN 1 AND 366),
	nota            varchar(200),
	fk_usuario      integer REFERENCES dipei.usuario (usuario_id),
	actualizado     timestamptz NOT NULL DEFAULT now()
);
-- Meses sin pagar distintos para una sede o una categoría. Nace inactiva; solo un administrador la activa.
CREATE TABLE IF NOT EXISTS dipei.remate_regla (
	regla_id        serial PRIMARY KEY,
	fk_negocio      integer REFERENCES dipei.negocio (negocio_id),
	fk_grupo        integer REFERENCES dipei.grupo (grupo_id),
	meses           smallint NOT NULL CHECK (meses BETWEEN 1 AND 36),
	activa          boolean NOT NULL DEFAULT false,
	motivo          varchar(200) NOT NULL,
	fk_usuario      integer NOT NULL REFERENCES dipei.usuario (usuario_id),
	actualizado     timestamptz NOT NULL DEFAULT now(),
	CONSTRAINT remate_regla_alcance_ck CHECK (fk_negocio IS NOT NULL OR fk_grupo IS NOT NULL)
);
CREATE UNIQUE INDEX IF NOT EXISTS ux_remate_regla_alcance ON dipei.remate_regla (COALESCE(fk_negocio, 0), COALESCE(fk_grupo, 0));

DO $$
DECLARE
	t record;
BEGIN
	FOR t IN SELECT * FROM (VALUES ('remate_aplazamiento', 'aplazamiento_id'), ('remate_acta', 'acta_id'), ('remate_plantilla', 'codigo'),
	                               ('remate_sede', 'fk_negocio'), ('remate_regla', 'regla_id')) AS v(tabla, llave) LOOP
		EXECUTE format('DROP TRIGGER IF EXISTS tr_auditoria_insert ON dipei.%1$I; DROP TRIGGER IF EXISTS tr_auditoria_update ON dipei.%1$I; DROP TRIGGER IF EXISTS tr_auditoria_delete ON dipei.%1$I', t.tabla);
		EXECUTE format('CREATE TRIGGER tr_auditoria_insert AFTER INSERT ON dipei.%I FOR EACH ROW EXECUTE FUNCTION dipei.fn_auditoria(%L, '''')', t.tabla, t.llave);
		EXECUTE format('CREATE TRIGGER tr_auditoria_update AFTER UPDATE ON dipei.%I FOR EACH ROW EXECUTE FUNCTION dipei.fn_auditoria(%L, '''')', t.tabla, t.llave);
		EXECUTE format('CREATE TRIGGER tr_auditoria_delete AFTER DELETE ON dipei.%I FOR EACH ROW EXECUTE FUNCTION dipei.fn_auditoria(%L, '''')', t.tabla, t.llave);
	END LOOP;
	IF to_regprocedure('dipei.fn_negocio_solo_consulta()') IS NOT NULL THEN
		DROP TRIGGER IF EXISTS tr_negocio_solo_consulta ON dipei.remate_aplazamiento;
		CREATE TRIGGER tr_negocio_solo_consulta BEFORE INSERT ON dipei.remate_aplazamiento FOR EACH ROW EXECUTE FUNCTION dipei.fn_negocio_solo_consulta('fk_negocio');
		DROP TRIGGER IF EXISTS tr_negocio_solo_consulta ON dipei.remate_acta;
		CREATE TRIGGER tr_negocio_solo_consulta BEFORE INSERT ON dipei.remate_acta FOR EACH ROW EXECUTE FUNCTION dipei.fn_negocio_solo_consulta('fk_negocio');
	END IF;
END
$$;

-- ---------------------------------------------------------------------------------------------------------------------
-- 2. Ajustes (Centro de Configuración). En 0 o apagado: sin aprobar todavía.
-- ---------------------------------------------------------------------------------------------------------------------
INSERT INTO dipei.configuracion (clave, grupo, orden, nombre, descripcion, tipo, valor, valor_defecto, minimo, maximo, unidad) VALUES
	('remate_gracia_dias', 'operaciones', 12, 'Remate: días de gracia', 'Días que se esperan de más antes de que un contrato entre al remate. Con 0 no hay gracia, como hoy.', 'entero', '0', '0', 0, 90, 'días'),
	('remate_aplazamientos_alerta', 'operaciones', 13, 'Remate: avisar por aplazamientos repetidos', 'Desde cuántos aplazamientos seguidos, sin que el cliente pague, se avisa. Con 0 no avisa.', 'entero', '0', '0', 0, 50, 'veces'),
	('remate_aplazamientos_maximo', 'operaciones', 14, 'Remate: máximo de aplazamientos', 'Cuántas veces seguidas se puede aplazar un contrato sin que el cliente pague. Después solo un administrador. Con 0 no hay límite, como hoy.', 'entero', '0', '0', 0, 50, 'veces')
ON CONFLICT (clave) DO UPDATE SET nombre = EXCLUDED.nombre, descripcion = EXCLUDED.descripcion, minimo = EXCLUDED.minimo, maximo = EXCLUDED.maximo;
INSERT INTO dipei.configuracion (clave, grupo, orden, nombre, descripcion, tipo, valor, valor_defecto) VALUES
	('remate_ingreso_lote', 'operaciones', 15, 'Remate: ingresar al almacén los artículos de un acta', 'Permite ingresar al almacén, desde el acta, los artículos rematados sin digitarlos de nuevo. Apagado hasta que dirección lo apruebe.', 'booleano', '0', '0')
ON CONFLICT (clave) DO UPDATE SET nombre = EXCLUDED.nombre, descripcion = EXCLUDED.descripcion;

CREATE OR REPLACE FUNCTION dipei.fn_remate_ajuste(clavex varchar) RETURNS integer LANGUAGE sql STABLE SET search_path = dipei, pg_temp AS $f$
	SELECT COALESCE((SELECT c.valor::integer FROM dipei.configuracion c WHERE c.clave = clavex AND c.valor ~ '^[0-9]{1,6}$'), 0);
$f$;

-- ---------------------------------------------------------------------------------------------------------------------
-- 3. La clasificación. Una fila por contrato normal de la sede: activo, en remate, o que ya pasó por el lote abierto.
--    grupo: LISTO, APLAZADO, REVISAR, RENOVADO, VIGENTE, PROCESADO. codigo: el caso exacto. explicacion: por qué.
--    hoy = fecha del usuario (promesas). La regla de vencidos se mide con la fecha del lote, si hay uno abierto.
-- ---------------------------------------------------------------------------------------------------------------------
DROP FUNCTION IF EXISTS dipei.fn_remate_evaluar(integer, date);
CREATE OR REPLACE FUNCTION dipei.fn_remate_evaluar(negocioid integer, hoy date)
RETURNS TABLE (compra_id integer, numero integer, fk_persona integer, grupo varchar, codigo varchar, explicacion varchar, en_lote boolean, capital numeric,
	meses_sin_pagar integer, meses_regla integer, meses_pagados integer, vence date, dias_vencido integer, aplazamiento_id integer, fecha_compromiso date, aplazamientos integer, pago_otra_sede boolean, pago_reciente boolean)
-- jit apagado: compilar la consulta tardaba más de 2 segundos y ejecutarla, menos de una décima
LANGUAGE sql STABLE SET search_path = dipei, pg_temp SET jit = off AS $f$
WITH base AS MATERIALIZED (
	SELECT l.lote_id, COALESCE(l.lote_fecha_vencidos, hoy) AS fecha,
		COALESCE(l.lote_fecha_vencidos, hoy) - 1 - dipei.fn_remate_ajuste('remate_gracia_dias') AS mide,
		-- Desde cuándo una renovación cuenta como «de este periodo»: el último remate confirmado o, si no hay, un mes
		COALESCE((SELECT max(a.fecha) FROM dipei.remate_acta a WHERE a.fk_negocio = negocioid), (COALESCE(l.lote_fecha_vencidos, hoy) - interval '1 month')::date) AS desde
	  FROM (SELECT 1) uno LEFT JOIN dipei.remate_lote l ON l.fk_negocio = negocioid AND l.lote_estado = 'A' AND l.fk_tipo_compra = 1
), contratos AS (
	SELECT c.*, b.lote_id, b.fecha, b.mide, b.desde, d.decision, d.decision_motivo, d.decision_fecha_aplazamiento, d.fk_usuario AS decidio
	  FROM base b
	  JOIN LATERAL (
		SELECT v.* FROM dipei.compra v WHERE v.fk_negocio = negocioid AND v.fk_tipo_compra = 1 AND v.compra_estado AND v.fk_estado_compra IN (1, 8)
		UNION ALL
		SELECT v.* FROM dipei.remate_decision x JOIN dipei.compra v ON v.compra_id = x.fk_compra
		 WHERE x.fk_lote = b.lote_id AND x.activo AND NOT (v.compra_estado AND v.fk_estado_compra IN (1, 8))) c ON true
	  LEFT JOIN dipei.remate_decision d ON d.fk_lote = b.lote_id AND d.fk_compra = c.compra_id AND d.activo
), medidos AS (
	SELECT c.*, (date_part('year', age(c.mide, c.compra_fechaco)) * 12 + date_part('month', age(c.mide, c.compra_fechaco)))::integer AS transcurridos,
		(c.compra_valpro / COALESCE(NULLIF(c.compra_valorico * c.compra_sobre, 0), 1))::integer AS pagados,
		(date_trunc('month', c.mide - interval '1 month') + interval '16 days')::date AS corte,
		art.cuantos, art.meses_regla, pro.suma, pro.ultima, pro.otra_sede, abo.hay AS con_abono,
		a.aplazamiento_id AS ap_id, a.motivo AS ap_motivo, a.texto AS ap_texto, a.fecha_compromiso AS ap_fecha, a.bloquea AS ap_bloquea, a.es_promesa AS ap_promesa,
		(SELECT count(*) FROM dipei.remate_aplazamiento h WHERE h.fk_compra = c.compra_id AND h.creado > COALESCE(pro.creada, '-infinity'))::integer AS seguidos,
		EXISTS (SELECT 1 FROM dipei.retiro r WHERE r.fk_compra = c.compra_id AND r.retiro_estado) AS retirado
	  FROM contratos c
	  LEFT JOIN LATERAL (
		SELECT count(*) AS cuantos,
			max((SELECT g.meses FROM dipei.remate_regla g WHERE g.activa AND COALESCE(g.fk_negocio, negocioid) = negocioid AND COALESCE(g.fk_grupo, s.fk_grupo) = s.fk_grupo
			      ORDER BY (g.fk_negocio IS NOT NULL)::integer + (g.fk_grupo IS NOT NULL)::integer DESC, g.meses DESC LIMIT 1))::integer AS meses_regla
		  FROM dipei.deco x LEFT JOIN dipei.subgrupo s ON s.subgrupo_id = x.fk_subgrupo WHERE x.fk_compra = c.compra_id AND x.deco_estado) art ON true
	  LEFT JOIN LATERAL (
		SELECT sum(p.prorroga_valor) AS suma, max(p.prorroga_fecha) AS ultima, max(p.prorroga_fecha_creacion) AS creada,
			(SELECT dipei.fn_sede_nombre(ps.fk_negocio_recibe) FROM dipei.prorroga_sede ps WHERE ps.fk_compra = c.compra_id AND ps.estado <> 'ANULADA' AND ps.fecha_pago >= c.desde
			  ORDER BY ps.prorroga_sede_id DESC LIMIT 1) AS otra_sede
		  FROM dipei.prorroga p WHERE p.fk_compra = c.compra_id AND p.prorroga_activa) pro ON true
	  LEFT JOIN LATERAL (SELECT EXISTS (SELECT 1 FROM dipei.abono_capital b WHERE b.fk_compra = c.compra_id) AS hay) abo ON true
	  LEFT JOIN dipei.remate_aplazamiento a ON a.fk_compra = c.compra_id AND a.estado = 'VIGENTE'
), regla AS (
	SELECT m.*, m.transcurridos - m.pagados AS sin_pagar, r.pide,
		r.pide IS NOT NULL AND m.transcurridos - m.pagados >= r.pide AND m.compra_fecvenci < m.corte AS cumple,
		-- Lo que no cuadra no se remata hasta corregirlo
		CASE
			WHEN COALESCE(m.cuantos, 0) = 0 THEN 'no tiene artículos registrados'
			WHEN m.compra_valorico <= 0 THEN 'el capital está en cero'
			WHEN m.compra_sobre <= 0 THEN 'la tasa está en cero'
			WHEN m.retirado THEN 'ya tiene un retiro registrado y sigue activo'
			WHEN NOT m.con_abono AND m.compra_valorico <> m.compra_valactual THEN 'el capital inicial y el actual son distintos y no hay abono registrado'
			WHEN mod(m.compra_valpro, m.compra_valorico * m.compra_sobre) <> 0 THEN 'lo pagado no completa meses exactos'
			WHEN NOT m.con_abono AND m.compra_valpro <> COALESCE(m.suma, 0) THEN 'lo pagado en el contrato no coincide con sus renovaciones'
			WHEN r.pide IS NULL THEN 'no hay regla de vencidos para esa cantidad de renovaciones'
		END AS problema
	  FROM medidos m
	  LEFT JOIN LATERAL (
		SELECT COALESCE(m.meses_regla, min(p.parametro_meses)) AS pide FROM dipei.parametros_vencidos p
		 WHERE p.tipo_compra = 1 AND p.parametro_activo AND m.pagados BETWEEN p.parametro_desde AND COALESCE(p.parametro_hasta, 2147483647)) r ON true
), clasificados AS (
	SELECT r.*, CASE
			WHEN r.fk_estado_compra NOT IN (1, 8) OR NOT r.compra_estado THEN 'PROCESADO'
			WHEN r.ap_id IS NOT NULL AND r.ap_bloquea AND (r.cumple OR r.fk_estado_compra = 8) THEN 'POR_VERIFICAR'
			WHEN r.problema IS NOT NULL AND (r.cumple OR r.fk_estado_compra = 8) THEN 'INCONSISTENTE'
			WHEN NOT COALESCE(r.cumple, false) AND r.otra_sede IS NOT NULL AND r.ultima >= r.desde THEN 'PAGO_OTRA_SEDE'
			WHEN NOT COALESCE(r.cumple, false) AND r.ultima >= r.desde THEN 'RENOVADO'
			WHEN NOT COALESCE(r.cumple, false) AND r.compra_fecvenci >= hoy THEN 'VIGENTE'
			WHEN NOT COALESCE(r.cumple, false) THEN 'EN_ESPERA'
			WHEN r.ap_id IS NOT NULL AND r.ap_fecha < hoy THEN CASE WHEN r.ap_promesa THEN 'PROMESA_VENCIDA' ELSE 'PLAZO_VENCIDO' END
			WHEN r.ap_id IS NOT NULL THEN 'APLAZADO'
			WHEN r.decision = 'APLAZAR' AND r.decision_fecha_aplazamiento < hoy THEN 'PLAZO_VENCIDO'
			WHEN r.decision = 'APLAZAR' THEN 'APLAZADO'
			WHEN r.decision = 'NO' THEN 'NO_REMATAR'
			WHEN r.lote_id IS NOT NULL AND r.fk_estado_compra = 1 THEN 'FUERA_DEL_LOTE'
			ELSE 'LISTO' END AS caso
	  FROM regla r
)
SELECT k.compra_id, k.compra_compra, k.fk_persona,
	(CASE k.caso WHEN 'LISTO' THEN 'LISTO' WHEN 'APLAZADO' THEN 'APLAZADO' WHEN 'NO_REMATAR' THEN 'APLAZADO' WHEN 'VIGENTE' THEN 'VIGENTE' WHEN 'EN_ESPERA' THEN 'VIGENTE'
		WHEN 'RENOVADO' THEN 'RENOVADO' WHEN 'PAGO_OTRA_SEDE' THEN 'RENOVADO' WHEN 'PROCESADO' THEN 'PROCESADO' ELSE 'REVISAR' END)::varchar,
	k.caso::varchar,
	left(CASE k.caso
		WHEN 'PROCESADO' THEN 'El contrato ya no está activo: se retiró, canceló o anuló después de preparar el remate.'
		WHEN 'POR_VERIFICAR' THEN k.ap_motivo || '. ' || k.ap_texto || ' No se remata hasta que alguien lo verifique.'
		WHEN 'INCONSISTENTE' THEN 'Hay información que no cuadra: ' || k.problema || '. No se remata hasta corregirla.'
		WHEN 'PAGO_OTRA_SEDE' THEN 'Pagó en ' || k.otra_sede || ' el ' || to_char(k.ultima, 'DD/MM/YYYY') || '. El pago ya cuenta, aunque el dinero no haya llegado. No se remata.'
		WHEN 'RENOVADO' THEN 'Renovó el ' || to_char(k.ultima, 'DD/MM/YYYY') || ' y ahora vence el ' || to_char(k.compra_fecvenci, 'DD/MM/YYYY') || '. No se remata.'
		WHEN 'VIGENTE' THEN 'Está al día: vence el ' || to_char(k.compra_fecvenci, 'DD/MM/YYYY') || '.'
		WHEN 'EN_ESPERA' THEN 'Venció el ' || to_char(k.compra_fecvenci, 'DD/MM/YYYY') || CASE WHEN k.sin_pagar < k.pide
			THEN ', pero lleva ' || GREATEST(k.sin_pagar, 0) || ' de los ' || k.pide || ' meses sin pagar que pide la regla.' ELSE ', después del corte de este remate (' || to_char(k.corte, 'DD/MM/YYYY') || ').' END
		WHEN 'PROMESA_VENCIDA' THEN 'Prometió para el ' || to_char(k.ap_fecha, 'DD/MM/YYYY') || ' (' || lower(k.ap_motivo) || ') y no ha pagado. Decida si se aplaza otra vez o se incluye.'
		WHEN 'PLAZO_VENCIDO' THEN 'El plazo del ' || to_char(COALESCE(k.ap_fecha, k.decision_fecha_aplazamiento), 'DD/MM/YYYY') || ' ya pasó (' || lower(COALESCE(k.ap_motivo, k.decision_motivo)) || '). Decida si se aplaza otra vez o se incluye.'
		WHEN 'APLAZADO' THEN COALESCE(k.ap_motivo || CASE WHEN k.ap_fecha IS NOT NULL THEN ' hasta el ' || to_char(k.ap_fecha, 'DD/MM/YYYY') ELSE '' END || '. ' || k.ap_texto,
			k.decision_motivo || CASE WHEN k.decision_fecha_aplazamiento IS NOT NULL THEN ' Hasta el ' || to_char(k.decision_fecha_aplazamiento, 'DD/MM/YYYY') || '.' ELSE '' END)
		WHEN 'NO_REMATAR' THEN 'Se decidió no rematarlo en este lote' || COALESCE(': ' || k.decision_motivo, '') || '.'
		WHEN 'FUERA_DEL_LOTE' THEN 'Cumple la regla, pero no entró cuando se preparó el remate. Pulse «Actualizar lista» para incluirlo.'
		ELSE 'Lleva ' || k.sin_pagar || ' meses sin pagar (la regla pide ' || k.pide || '), venció el ' || to_char(k.compra_fecvenci, 'DD/MM/YYYY') || '. '
			|| CASE WHEN k.ultima >= k.desde THEN 'OJO: el ' || to_char(k.ultima, 'DD/MM/YYYY') || ' hizo un pago, pero no alcanzó a ponerse al día.' ELSE 'No tiene pagos recientes ni aplazamientos pendientes.' END END, 400)::varchar,
	k.fk_estado_compra = 8 AND k.compra_estado, k.compra_valorico, GREATEST(k.sin_pagar, 0), k.pide, k.pagados, k.compra_fecvenci, GREATEST(hoy - k.compra_fecvenci, 0),
	k.ap_id, COALESCE(k.ap_fecha, CASE WHEN k.caso IN ('APLAZADO', 'PLAZO_VENCIDO') THEN k.decision_fecha_aplazamiento END), k.seguidos, k.otra_sede IS NOT NULL, COALESCE(k.ultima >= k.desde, false)
  FROM clasificados k
$f$;
COMMENT ON FUNCTION dipei.fn_remate_evaluar(integer, date) IS 'Clasificación del remate, con su motivo (WCD-REQ-011). Única fuente para pantalla, resumen, confirmación e informes.';

-- Huella de lo que se vio en el resumen: si cambia un contrato, un pago o un estado, cambia la huella
CREATE OR REPLACE FUNCTION dipei.fn_remate_huella(negocioid integer, hoy date) RETURNS varchar LANGUAGE sql STABLE SET search_path = dipei, pg_temp AS $f$
	SELECT md5(COALESCE(string_agg(concat_ws(':', e.compra_id, e.codigo, e.capital, e.meses_sin_pagar, e.fecha_compromiso), '|' ORDER BY e.compra_id), ''))::varchar
	  FROM dipei.fn_remate_evaluar(negocioid, hoy) e WHERE e.en_lote OR e.grupo NOT IN ('VIGENTE');
$f$;

-- ---------------------------------------------------------------------------------------------------------------------
-- 4. Preparar, actualizar y cancelar
-- ---------------------------------------------------------------------------------------------------------------------
-- Con un lote abierto solo agrega los que faltan: no borra lo que ya se decidió. Sin candidatos devuelve NULL.
CREATE OR REPLACE FUNCTION dipei.fn_remate_preparar(negocioid integer, usuarioid integer, hoy date) RETURNS integer
LANGUAGE plpgsql SECURITY DEFINER SET search_path = dipei, pg_temp AS $f$
DECLARE
	lote integer;
	nuevos integer[];
BEGIN
	PERFORM pg_advisory_xact_lock(hashtext('remate'), negocioid);
	SELECT lote_id INTO lote FROM dipei.remate_lote WHERE fk_negocio = negocioid AND lote_estado = 'A' FOR UPDATE;
	IF lote IS NOT NULL AND NOT EXISTS (SELECT 1 FROM dipei.remate_lote l WHERE l.lote_id = lote AND l.fk_tipo_compra = 1) THEN
		RAISE EXCEPTION 'REMATE: hay un remate abierto de otro tipo de contrato en esta sucursal. Termínelo o cancélelo antes';
	END IF;
	nuevos = ARRAY(SELECT e.compra_id FROM dipei.fn_remate_evaluar(negocioid, hoy) e WHERE NOT e.en_lote AND e.grupo IN ('LISTO', 'APLAZADO', 'REVISAR')
	                AND NOT EXISTS (SELECT 1 FROM dipei.remate_decision d WHERE d.fk_lote = lote AND d.fk_compra = e.compra_id AND d.activo));
	IF lote IS NULL THEN
		-- Igual que «Proceso de Remate»: lo que hubiera suelto en remate, de cualquier tipo, vuelve a vigente
		UPDATE dipei.compra SET fk_estado_compra = 1 WHERE fk_negocio = negocioid AND fk_estado_compra = 8;
		INSERT INTO dipei.fecha_retiro (fk_negocio, fk_tipo_compra, fecha_retiro) VALUES (negocioid, 1, hoy)
		ON CONFLICT (fk_negocio, fk_tipo_compra) DO UPDATE SET fecha_retiro = EXCLUDED.fecha_retiro;
	END IF;
	UPDATE dipei.compra SET fk_estado_compra = 8 WHERE compra.compra_id = ANY (nuevos) AND compra.fk_estado_compra = 1 AND compra.compra_estado;
	IF lote IS NULL THEN
		lote = dipei.fn_remate_lote_abrir(negocioid, 1, hoy, usuarioid);
	ELSE
		UPDATE dipei.remate_lote SET lote_contratos = lote_contratos + cardinality(nuevos) WHERE lote_id = lote;
	END IF;
	RETURN lote;
END;
$f$;

CREATE OR REPLACE FUNCTION dipei.fn_remate_cancelar(loteid integer, negocioid integer, usuarioid integer) RETURNS integer
LANGUAGE plpgsql SECURITY DEFINER SET search_path = dipei, pg_temp AS $f$
DECLARE
	devueltos integer;
BEGIN
	PERFORM 1 FROM dipei.remate_lote WHERE lote_id = loteid AND fk_negocio = negocioid AND lote_estado = 'A' FOR UPDATE;
	IF NOT FOUND THEN
		RAISE EXCEPTION 'REMATE: este remate ya no está abierto';
	END IF;
	UPDATE dipei.remate_lote SET lote_estado = 'C', fk_usuario_cierre = usuarioid, lote_cerrado = now() WHERE lote_id = loteid;
	UPDATE dipei.compra SET fk_estado_compra = 1 WHERE fk_negocio = negocioid AND fk_estado_compra = 8;
	GET DIAGNOSTICS devueltos = ROW_COUNT;
	RETURN devueltos;
END;
$f$;

-- ---------------------------------------------------------------------------------------------------------------------
-- 5. Aplazar (uno o varios) y resolver
-- ---------------------------------------------------------------------------------------------------------------------
-- Revisa y guarda contrato por contrato: el que no se pueda aplazar sale con su motivo y no detiene a los demás.
-- probar = true solo dice qué pasaría.
CREATE OR REPLACE FUNCTION dipei.fn_remate_aplazar(compras integer[], negocioid integer, usuarioid integer, hoy date, plantillax varchar, fechax date, observacionx varchar,
	sucursalx integer, responsablex varchar, probar boolean DEFAULT false)
RETURNS TABLE (compra_id integer, numero integer, guardado boolean, mensaje varchar)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = dipei, pg_temp AS $f$
DECLARE
	p dipei.remate_plantilla%ROWTYPE;
	lote dipei.remate_lote%ROWTYPE;
	r record;
	textox varchar;
	maximo integer = dipei.fn_remate_ajuste('remate_aplazamientos_maximo');
	alerta integer = dipei.fn_remate_ajuste('remate_aplazamientos_alerta');
	administrador boolean = dipei.fn_usuario_administrador(usuarioid);
	previo integer;
BEGIN
	observacionx = NULLIF(btrim(regexp_replace(COALESCE(observacionx, ''), '\s+', ' ', 'g')), '');
	responsablex = NULLIF(btrim(COALESCE(responsablex, '')), '');
	SELECT * INTO p FROM dipei.remate_plantilla t WHERE t.codigo = plantillax;
	IF p.codigo IS NULL OR NOT p.activo THEN
		RAISE EXCEPTION 'REMATE: ese motivo ya no está disponible. Elija otro';
	ELSIF COALESCE(cardinality(compras), 0) = 0 THEN
		RAISE EXCEPTION 'REMATE: marque por lo menos un contrato';
	ELSIF cardinality(compras) > 1 AND NOT p.permite_varios THEN
		RAISE EXCEPTION 'REMATE: el motivo «%» se usa contrato por contrato', p.nombre;
	ELSIF p.pide_fecha AND fechax IS NULL THEN
		RAISE EXCEPTION 'REMATE: escriba hasta qué fecha se aplaza';
	ELSIF fechax < hoy THEN
		RAISE EXCEPTION 'REMATE: la fecha no puede ser anterior a hoy';
	ELSIF fechax > hoy + 366 THEN
		RAISE EXCEPTION 'REMATE: la fecha está a más de un año. Revísela';
	ELSIF p.pide_observacion AND COALESCE(length(observacionx), 0) < 5 THEN
		RAISE EXCEPTION 'REMATE: con el motivo «%» debe escribir la observación', p.nombre;
	ELSIF p.pide_responsable AND responsablex IS NULL THEN
		RAISE EXCEPTION 'REMATE: escriba quién autorizó el aplazamiento';
	ELSIF p.pide_sucursal AND (sucursalx IS NULL OR sucursalx = negocioid OR NOT EXISTS (SELECT 1 FROM dipei.negocio n WHERE n.negocio_id = sucursalx)) THEN
		RAISE EXCEPTION 'REMATE: elija la sucursal donde el cliente dice que pagó';
	END IF;
	textox = replace(replace(replace(p.texto, '{fecha}', COALESCE(to_char(fechax, 'DD/MM/YYYY'), '')), '{responsable}', COALESCE(responsablex, '')),
		'{sucursal}', COALESCE(dipei.fn_sede_nombre(sucursalx), ''));
	textox = left(COALESCE(NULLIF(btrim(textox), ''), observacionx), 400);

	-- El mismo bloqueo de la confirmación: no se aplaza mientras otra persona confirma
	SELECT * INTO lote FROM dipei.remate_lote l WHERE l.fk_negocio = negocioid AND l.lote_estado = 'A' AND l.fk_tipo_compra = 1 FOR UPDATE;

	FOR r IN SELECT pedido.id, e.* FROM (SELECT DISTINCT unnest(compras) AS id) pedido LEFT JOIN dipei.fn_remate_evaluar(negocioid, hoy) e ON e.compra_id = pedido.id ORDER BY e.numero LOOP
		compra_id = r.id;
		numero = r.numero;
		guardado = false;
		IF r.numero IS NULL THEN
			mensaje = 'No es un contrato activo de esta sucursal.';
		ELSIF r.grupo = 'PROCESADO' THEN
			mensaje = 'Ya no está activo.';
		ELSIF r.grupo IN ('VIGENTE', 'RENOVADO') THEN
			mensaje = 'No necesita aplazamiento: ' || lower(left(r.explicacion, 1)) || substr(r.explicacion, 2);
		ELSIF maximo > 0 AND r.aplazamientos >= maximo AND NOT administrador THEN
			mensaje = 'Ya se aplazó ' || r.aplazamientos || ' veces seguidas. Solo un administrador puede volver a aplazarlo.';
		ELSE
			guardado = true;
			mensaje = CASE WHEN alerta > 0 AND r.aplazamientos + 1 >= alerta THEN 'Es el aplazamiento seguido número ' || (r.aplazamientos + 1) || ' sin que el cliente pague.'
				WHEN r.aplazamiento_id IS NOT NULL THEN 'Reemplaza el aplazamiento que tenía.' ELSE '' END;
			IF NOT probar THEN
				UPDATE dipei.remate_aplazamiento a
				   SET estado = CASE WHEN a.es_promesa AND a.fecha_compromiso < hoy THEN 'INCUMPLIDO' ELSE 'REEMPLAZADO' END, cerrado = now(), fk_usuario_cierre = usuarioid,
				       resultado = CASE WHEN a.es_promesa AND a.fecha_compromiso < hoy THEN 'Llegó la fecha y no pagó. Se aplazó otra vez.' ELSE 'Se cambió por otro aplazamiento.' END
				 WHERE a.fk_compra = r.id AND a.estado = 'VIGENTE' RETURNING a.aplazamiento_id INTO previo;
				INSERT INTO dipei.remate_aplazamiento (fk_compra, fk_negocio, fk_lote, fk_plantilla, motivo, texto, observacion, fecha_compromiso, fk_negocio_informado, responsable, bloquea, es_promesa, fk_usuario)
				VALUES (r.id, negocioid, lote.lote_id, p.codigo, p.nombre, textox, observacionx, fechax, CASE WHEN p.pide_sucursal THEN sucursalx END,
					CASE WHEN p.pide_responsable THEN left(responsablex, 80) END, p.bloquea, p.clase = 'PROMESA', usuarioid);
				IF r.en_lote THEN
					-- La misma decisión que muestran Retirar Vencidos, la hoja de decisiones y el historial de siempre
					PERFORM dipei.fn_remate_decidir(lote.lote_id, ARRAY[r.id], 'APLAZAR', left(concat_ws(' — ', p.nombre, textox, observacionx), 300)::varchar, fechax, usuarioid, negocioid);
				END IF;
			END IF;
		END IF;
		RETURN NEXT;
	END LOOP;
END;
$f$;

-- El contrato vuelve a evaluarse: la verificación se hizo, o la promesa no se cumplió. No lo remata; solo quita el aplazamiento.
CREATE OR REPLACE FUNCTION dipei.fn_remate_resolver(aplazamientoid integer, negocioid integer, usuarioid integer, hoy date, notax varchar) RETURNS varchar
LANGUAGE plpgsql SECURITY DEFINER SET search_path = dipei, pg_temp AS $f$
DECLARE
	a dipei.remate_aplazamiento%ROWTYPE;
	nuevo varchar;
BEGIN
	notax = NULLIF(btrim(COALESCE(notax, '')), '');
	PERFORM 1 FROM dipei.remate_lote l WHERE l.fk_negocio = negocioid AND l.lote_estado = 'A' FOR UPDATE;
	SELECT * INTO a FROM dipei.remate_aplazamiento x WHERE x.aplazamiento_id = aplazamientoid AND x.fk_negocio = negocioid FOR UPDATE;
	IF a.aplazamiento_id IS NULL OR a.estado <> 'VIGENTE' THEN
		RAISE EXCEPTION 'REMATE: ese aplazamiento ya se cerró. Actualice la pantalla';
	ELSIF COALESCE(length(notax), 0) < 5 THEN
		RAISE EXCEPTION 'REMATE: escriba qué se verificó o por qué se quita el aplazamiento';
	END IF;
	nuevo = CASE WHEN a.es_promesa AND a.fecha_compromiso < hoy THEN 'INCUMPLIDO' ELSE 'RESUELTO' END;
	UPDATE dipei.remate_aplazamiento x SET estado = nuevo, resultado = left(notax, 300), cerrado = now(), fk_usuario_cierre = usuarioid WHERE x.aplazamiento_id = aplazamientoid;
	UPDATE dipei.remate_decision d SET activo = false FROM dipei.remate_lote l
	 WHERE l.lote_id = d.fk_lote AND l.lote_estado = 'A' AND l.fk_negocio = negocioid AND d.fk_compra = a.fk_compra AND d.activo AND d.decision = 'APLAZAR';
	RETURN nuevo;
END;
$f$;

-- «Incluir en el remate» para lo aplazado sin registro de aplazamiento (decisiones de la pantalla de siempre)
CREATE OR REPLACE FUNCTION dipei.fn_remate_incluir(compraid integer, negocioid integer, usuarioid integer, hoy date, notax varchar) RETURNS boolean
LANGUAGE plpgsql SECURITY DEFINER SET search_path = dipei, pg_temp AS $f$
DECLARE
	lote integer;
	vigente integer;
BEGIN
	SELECT x.aplazamiento_id INTO vigente FROM dipei.remate_aplazamiento x WHERE x.fk_compra = compraid AND x.fk_negocio = negocioid AND x.estado = 'VIGENTE';
	IF vigente IS NOT NULL THEN
		PERFORM dipei.fn_remate_resolver(vigente, negocioid, usuarioid, hoy, notax);
		RETURN true;
	ELSIF COALESCE(length(btrim(notax)), 0) < 5 THEN
		RAISE EXCEPTION 'REMATE: escriba por qué se incluye en el remate';
	END IF;
	SELECT l.lote_id INTO lote FROM dipei.remate_lote l WHERE l.fk_negocio = negocioid AND l.lote_estado = 'A' FOR UPDATE;
	IF lote IS NULL OR dipei.fn_remate_decidir(lote, ARRAY[compraid], 'SI', left(btrim(notax), 300)::varchar, NULL, usuarioid, negocioid) <> 1 THEN
		RAISE EXCEPTION 'REMATE: ese contrato no está en el remate abierto. Actualice la pantalla';
	END IF;
	RETURN true;
END;
$f$;

-- ---------------------------------------------------------------------------------------------------------------------
-- 6. Confirmar. Todo o nada, y una sola vez por lote.
-- ---------------------------------------------------------------------------------------------------------------------
CREATE OR REPLACE FUNCTION dipei.fn_remate_confirmar(loteid integer, negocioid integer, usuarioid integer, hoy date, huellax varchar, observacionx varchar) RETURNS integer
LANGUAGE plpgsql SECURITY DEFINER SET search_path = dipei, pg_temp AS $f$
DECLARE
	lote dipei.remate_lote%ROWTYPE;
	acta integer;
	listos integer[];
	retirados integer;
	desde_retiro integer;
	r record;
	control record;
BEGIN
	SELECT * INTO lote FROM dipei.remate_lote l WHERE l.lote_id = loteid AND l.fk_negocio = negocioid FOR UPDATE;
	IF lote.lote_id IS NULL OR lote.fk_tipo_compra <> 1 THEN
		RAISE EXCEPTION 'REMATE: no se encontró el remate';
	END IF;
	-- Doble clic, dos personas a la vez o un reintento: devuelve el acta que ya existe, sin repetir nada
	SELECT a.acta_id INTO acta FROM dipei.remate_acta a WHERE a.fk_lote = loteid;
	IF acta IS NOT NULL THEN
		RETURN acta;
	ELSIF lote.lote_estado <> 'A' THEN
		RAISE EXCEPTION 'REMATE: este remate ya se cerró desde otra pantalla. No se registró ningún cambio';
	END IF;
	-- Nadie cobra, renueva ni retira estos contratos mientras se confirma
	PERFORM 1 FROM dipei.compra c WHERE c.fk_negocio = negocioid AND c.fk_tipo_compra = 1 AND c.fk_estado_compra = 8 ORDER BY c.compra_id FOR UPDATE;
	IF dipei.fn_remate_huella(negocioid, hoy) IS DISTINCT FROM huellax THEN
		RAISE EXCEPTION 'REMATE: algo cambió desde que se hizo el resumen (un pago, una renovación o un aplazamiento). Revise el resumen nuevo antes de confirmar';
	END IF;

	CREATE TEMP TABLE IF NOT EXISTS remate_foto (LIKE dipei.remate_acta_detalle, fk_persona integer) ON COMMIT DROP;
	TRUNCATE remate_foto;
	INSERT INTO remate_foto (fk_acta, fk_compra, codigo, grupo, explicacion, capital, fk_persona)
	SELECT 0, e.compra_id, e.codigo, e.grupo, e.explicacion, e.capital, e.fk_persona FROM dipei.fn_remate_evaluar(negocioid, hoy) e
	 WHERE e.en_lote OR e.grupo NOT IN ('VIGENTE');
	listos = ARRAY(SELECT f.fk_compra FROM remate_foto f WHERE f.grupo = 'LISTO' ORDER BY 1);
	IF cardinality(listos) = 0 THEN
		RAISE EXCEPTION 'REMATE: no hay contratos listos para rematar';
	END IF;

	-- Lo que queda por revisar sale del lote con su explicación; no se remata ni se pierde de vista
	FOR r IN SELECT f.explicacion, array_agg(f.fk_compra) AS ids FROM remate_foto f JOIN dipei.compra c ON c.compra_id = f.fk_compra AND c.fk_estado_compra = 8
	          WHERE f.grupo = 'REVISAR' AND NOT EXISTS (SELECT 1 FROM dipei.remate_decision d WHERE d.fk_lote = loteid AND d.fk_compra = f.fk_compra AND d.activo AND d.decision = 'APLAZAR')
	          GROUP BY f.explicacion LOOP
		PERFORM dipei.fn_remate_decidir(loteid, r.ids, 'APLAZAR', left('Quedó por revisar: ' || r.explicacion, 300)::varchar, NULL, usuarioid, negocioid);
	END LOOP;

	desde_retiro = (SELECT COALESCE(max(retiro_id), 0) FROM dipei.retiro);
	retirados = dipei.fn_remate_retirar(loteid, listos, usuarioid, negocioid, hoy);

	UPDATE remate_foto f SET fk_retiro = t.retiro_id, sobrecosto = t.retiro_valor_sobre, meses_vencidos = t.retiro_meses_vencido
	  FROM dipei.retiro t WHERE t.retiro_id > desde_retiro AND t.fk_negocio = negocioid AND t.retiro_tipo = 'R' AND t.fk_compra = f.fk_compra AND f.grupo = 'LISTO';
	SELECT count(*) AS n, count(f.fk_retiro) AS con_retiro, COALESCE(sum(f.capital), 0) AS capital, COALESCE(sum(f.sobrecosto), 0) AS sobre, count(DISTINCT f.fk_persona) AS clientes,
	       (SELECT count(*) FROM dipei.deco d WHERE d.fk_compra = ANY (listos) AND d.deco_estado) AS articulos,
	       (SELECT COALESCE(sum(x.caja_ingreso), 0) FROM dipei.caja x JOIN remate_foto g ON g.fk_retiro = x.fk_numero AND x.fk_caja_tipo = 22 AND x.fk_negocio = negocioid) AS caja
	  INTO control FROM remate_foto f WHERE f.grupo = 'LISTO';
	IF retirados <> cardinality(listos) OR control.con_retiro <> control.n OR control.caja <> control.capital + control.sobre THEN
		RAISE EXCEPTION 'REMATE: los retiros o la caja no cuadran con el resumen (% de % contratos). No se registró ningún cambio', control.con_retiro, control.n;
	END IF;

	INSERT INTO dipei.remate_acta (fk_lote, fk_negocio, numero, fecha, fecha_vencidos, contratos, articulos, clientes, capital, sobrecosto, aplazados, por_revisar, renovados, observacion, fk_usuario)
	SELECT loteid, negocioid, COALESCE((SELECT max(a.numero) FROM dipei.remate_acta a WHERE a.fk_negocio = negocioid), 0) + 1, hoy, COALESCE(lote.lote_fecha_vencidos, hoy),
		control.n, control.articulos, control.clientes, control.capital, control.sobre, count(*) FILTER (WHERE f.grupo = 'APLAZADO'), count(*) FILTER (WHERE f.grupo = 'REVISAR'),
		count(*) FILTER (WHERE f.grupo = 'RENOVADO'), NULLIF(left(btrim(COALESCE(observacionx, '')), 300), ''), usuarioid
	  FROM remate_foto f RETURNING acta_id INTO acta;
	INSERT INTO dipei.remate_acta_detalle (fk_acta, fk_compra, codigo, grupo, explicacion, capital, sobrecosto, meses_vencidos, fk_retiro)
	SELECT acta, f.fk_compra, f.codigo, f.grupo, f.explicacion, f.capital, f.sobrecosto, f.meses_vencidos, f.fk_retiro FROM remate_foto f;
	UPDATE dipei.remate_sede s SET proxima_fecha = hoy + s.cada_dias, actualizado = now() WHERE s.fk_negocio = negocioid AND s.cada_dias IS NOT NULL AND s.proxima_fecha <= hoy;
	RETURN acta;
END;
$f$;

-- Compra de almacén con que ya se ingresó un contrato rematado, o NULL. fk_compra_origen guarda el NÚMERO del contrato, no su id.
CREATE OR REPLACE FUNCTION dipei.fn_remate_ingresado(negocioid integer, numerox integer, desde date) RETURNS integer LANGUAGE sql STABLE SET search_path = dipei, pg_temp AS $f$
	SELECT c.compra_id FROM dipei.compra c WHERE c.fk_negocio = negocioid AND c.fk_compra_origen = numerox AND c.fk_tipo_compra IN (2, 5) AND c.compra_tipo = 'R' AND c.compra_estado AND c.compra_fechaco >= desde
	 ORDER BY c.compra_id LIMIT 1;
$f$;

-- Ingreso al almacén de lo rematado en un acta: lo mismo que «Compras Vencidas Almacén», sin volver a digitar el contrato, el
-- artículo ni el costo (el capital). El precio de venta lo escribe la persona. Solo con el ajuste remate_ingreso_lote encendido.
CREATE OR REPLACE FUNCTION dipei.fn_remate_ingresar(actaid integer, negocioid integer, usuarioid integer, hoy date, compras integer[], precios numeric[]) RETURNS integer
LANGUAGE plpgsql SECURITY DEFINER SET search_path = dipei, pg_temp AS $f$
DECLARE
	r record;
	numerox integer;
	nueva integer;
	hechos integer = 0;
BEGIN
	IF dipei.fn_remate_ajuste('remate_ingreso_lote') <> 1 THEN
		RAISE EXCEPTION 'REMATE: el ingreso por acta está apagado. Dirección debe aprobarlo y encenderlo en Configuración';
	ELSIF COALESCE(cardinality(compras), 0) = 0 OR cardinality(compras) <> COALESCE(cardinality(precios), 0) THEN
		RAISE EXCEPTION 'REMATE: marque los artículos y escriba el precio de venta de cada uno';
	END IF;
	PERFORM dipei.fn_consecutivo_esperar(negocioid);
	FOR r IN SELECT p.id, p.precio, c.compra_compra AS origen, c.compra_valorico AS costo, c.fk_avaluador, n.fk_persona, a.fecha, d.fk_retiro
	           FROM unnest(compras, precios) AS p (id, precio)
	           LEFT JOIN dipei.remate_acta_detalle d ON d.fk_compra = p.id AND d.fk_acta = actaid AND d.grupo = 'LISTO'
	           LEFT JOIN dipei.remate_acta a ON a.acta_id = d.fk_acta AND a.fk_negocio = negocioid
	           LEFT JOIN dipei.compra c ON c.compra_id = p.id LEFT JOIN dipei.negocio n ON n.negocio_id = negocioid ORDER BY c.compra_compra LOOP
		IF r.fecha IS NULL OR NOT EXISTS (SELECT 1 FROM dipei.retiro t WHERE t.retiro_id = r.fk_retiro AND t.retiro_estado) THEN
			RAISE EXCEPTION 'REMATE: el contrato % no está rematado en esta acta', COALESCE(r.origen, r.id);
		ELSIF r.precio IS NULL OR r.precio <= 0 THEN
			RAISE EXCEPTION 'REMATE: escriba el precio de venta del contrato %', r.origen;
		ELSIF dipei.fn_remate_ingresado(negocioid, r.origen, r.fecha) IS NOT NULL THEN
			RAISE EXCEPTION 'REMATE: el contrato % ya se había ingresado al almacén. No se registró ningún cambio', r.origen;
		END IF;
		numerox = (SELECT COALESCE(max(c.compra_compra), 0) + 1 FROM dipei.compra c WHERE c.fk_negocio = negocioid AND c.fk_tipo_compra = 2);
		nueva = dipei.fn_compra_nueva(r.fk_persona, negocioid, usuarioid, r.fk_avaluador, numerox, 2, hoy, 0, r.costo, 0, NULL, '', 3, r.origen, true, r.precio);
		INSERT INTO dipei.deco (deco_conse, fk_compra, fk_subgrupo, deco_descrip, deco_peso, deco_peso_oro, deco_valor, deco_valminven, deco_estado, deco_valor_min_admin)
		SELECT d.deco_conse, nueva, d.fk_subgrupo, d.deco_descrip, d.deco_peso, d.deco_peso_oro, d.deco_valor, d.deco_valor, true, d.deco_valor FROM dipei.deco d WHERE d.fk_compra = r.id AND d.deco_estado;
		IF (SELECT COALESCE(sum(d.deco_valor), 0) FROM dipei.deco d WHERE d.fk_compra = nueva) <> r.costo THEN
			RAISE EXCEPTION 'REMATE: los artículos del contrato % no suman su capital. Ingréselo por la pantalla de siempre', r.origen;
		END IF;
		hechos = hechos + 1;
	END LOOP;
	RETURN hechos;
END;
$f$;

CREATE OR REPLACE FUNCTION dipei.fn_remate_borrador_guardar(loteid integer, negocioid integer, usuarioid integer, datosx jsonb) RETURNS timestamptz
LANGUAGE plpgsql SECURITY DEFINER SET search_path = dipei, pg_temp AS $f$
BEGIN
	IF pg_column_size(datosx) > 60000 OR NOT EXISTS (SELECT 1 FROM dipei.remate_lote l WHERE l.lote_id = loteid AND l.fk_negocio = negocioid AND l.lote_estado = 'A') THEN
		RAISE EXCEPTION 'REMATE: este remate ya no está abierto. Actualice la pantalla';
	END IF;
	INSERT INTO dipei.remate_borrador (fk_lote, fk_usuario, datos) VALUES (loteid, usuarioid, datosx)
	ON CONFLICT (fk_lote, fk_usuario) DO UPDATE SET datos = EXCLUDED.datos, guardado = now();
	RETURN now();
END;
$f$;

-- ---------------------------------------------------------------------------------------------------------------------
-- 7. Configuración: motivos, calendario y reglas
-- ---------------------------------------------------------------------------------------------------------------------
CREATE OR REPLACE FUNCTION dipei.fn_remate_plantilla_guardar(codigox varchar, usuarioid integer, nombrex varchar, textox varchar, activox boolean, bloqueax boolean, pidefecha boolean) RETURNS varchar
LANGUAGE plpgsql SECURITY DEFINER SET search_path = dipei, pg_temp AS $f$
BEGIN
	nombrex = NULLIF(btrim(COALESCE(nombrex, '')), '');
	textox = btrim(COALESCE(textox, ''));
	IF NOT dipei.fn_usuario_administrador(usuarioid) THEN
		RAISE EXCEPTION 'REMATE: solo un administrador cambia los motivos';
	ELSIF nombrex IS NULL OR length(nombrex) > 60 OR length(textox) > 300 THEN
		RAISE EXCEPTION 'REMATE: revise el nombre (hasta 60 letras) y el texto (hasta 300)';
	ELSIF textox LIKE '%{fecha}%' AND NOT pidefecha THEN
		RAISE EXCEPTION 'REMATE: el texto usa {fecha}: el motivo debe pedir la fecha';
	END IF;
	IF NULLIF(codigox, '') IS NULL THEN
		LOCK TABLE dipei.remate_plantilla IN SHARE ROW EXCLUSIVE MODE;
		codigox = 'AP' || lpad((SELECT max(substr(t.codigo, 3)::integer) + 1 FROM dipei.remate_plantilla t)::text, 2, '0');
		INSERT INTO dipei.remate_plantilla (codigo, nombre, texto, clase, pide_fecha, pide_observacion, bloquea, activo, orden)
		VALUES (codigox, nombrex, textox, CASE WHEN bloqueax THEN 'VERIFICACION' ELSE 'OTRO' END, pidefecha, textox = '', bloqueax, activox, substr(codigox, 3)::smallint);
	ELSE
		UPDATE dipei.remate_plantilla t SET nombre = nombrex, texto = textox, activo = activox, bloquea = bloqueax, pide_fecha = pidefecha,
			pide_observacion = t.pide_observacion OR textox = '', actualizado = now() WHERE t.codigo = codigox;
		IF NOT FOUND THEN
			RAISE EXCEPTION 'REMATE: ese motivo no existe';
		END IF;
	END IF;
	RETURN codigox;
END;
$f$;

CREATE OR REPLACE FUNCTION dipei.fn_remate_calendario_guardar(sedeid integer, usuarioid integer, fechax date, cadax integer, notax varchar) RETURNS void
LANGUAGE plpgsql SECURITY DEFINER SET search_path = dipei, pg_temp AS $f$
BEGIN
	IF NOT dipei.fn_usuario_administrador(usuarioid) THEN
		RAISE EXCEPTION 'REMATE: solo un administrador cambia las fechas de remate';
	ELSIF cadax IS NOT NULL AND cadax NOT BETWEEN 1 AND 366 THEN
		RAISE EXCEPTION 'REMATE: la frecuencia va de 1 a 366 días';
	END IF;
	INSERT INTO dipei.remate_sede (fk_negocio, proxima_fecha, cada_dias, nota, fk_usuario) VALUES (sedeid, fechax, cadax, NULLIF(left(btrim(COALESCE(notax, '')), 200), ''), usuarioid)
	ON CONFLICT (fk_negocio) DO UPDATE SET proxima_fecha = EXCLUDED.proxima_fecha, cada_dias = EXCLUDED.cada_dias, nota = EXCLUDED.nota, fk_usuario = EXCLUDED.fk_usuario, actualizado = now();
END;
$f$;

CREATE OR REPLACE FUNCTION dipei.fn_remate_regla_guardar(sedeid integer, grupoid integer, usuarioid integer, mesesx integer, activax boolean, motivox varchar) RETURNS integer
LANGUAGE plpgsql SECURITY DEFINER SET search_path = dipei, pg_temp AS $f$
DECLARE
	id integer;
BEGIN
	IF NOT dipei.fn_usuario_administrador(usuarioid) THEN
		RAISE EXCEPTION 'REMATE: solo un administrador cambia las reglas';
	ELSIF sedeid IS NULL AND grupoid IS NULL THEN
		RAISE EXCEPTION 'REMATE: elija una sucursal o una categoría';
	ELSIF mesesx IS NULL OR mesesx NOT BETWEEN 1 AND 36 THEN
		RAISE EXCEPTION 'REMATE: los meses van de 1 a 36';
	ELSIF COALESCE(length(btrim(motivox)), 0) < 5 THEN
		RAISE EXCEPTION 'REMATE: escriba quién aprobó la regla y por qué';
	END IF;
	INSERT INTO dipei.remate_regla (fk_negocio, fk_grupo, meses, activa, motivo, fk_usuario) VALUES (sedeid, grupoid, mesesx, COALESCE(activax, false), left(btrim(motivox), 200), usuarioid)
	ON CONFLICT (COALESCE(fk_negocio, 0), COALESCE(fk_grupo, 0)) DO UPDATE SET meses = EXCLUDED.meses, activa = EXCLUDED.activa, motivo = EXCLUDED.motivo, fk_usuario = EXCLUDED.fk_usuario, actualizado = now()
	RETURNING regla_id INTO id;
	RETURN id;
END;
$f$;

-- ---------------------------------------------------------------------------------------------------------------------
-- 8. Disparadores: el resto del programa no tiene que saber del Centro de Remates
-- ---------------------------------------------------------------------------------------------------------------------
-- El cliente renovó, abonó o retiró: la promesa quedó cumplida. Si después anulan esa renovación, vuelve a quedar pendiente.
CREATE OR REPLACE FUNCTION dipei.fn_remate_promesa_cumplida() RETURNS trigger LANGUAGE plpgsql SECURITY DEFINER SET search_path = dipei, pg_temp AS $f$
DECLARE
	quien integer = CASE WHEN current_setting('diamond.usuario_id', true) ~ '^[0-9]{1,9}$' THEN current_setting('diamond.usuario_id', true)::integer END;
	que varchar;
	cuando date;
BEGIN
	IF TG_TABLE_NAME = 'prorroga' THEN
		IF TG_OP = 'UPDATE' THEN
			UPDATE dipei.remate_aplazamiento a SET estado = 'VIGENTE', resultado = NULL, cerrado = NULL, fk_usuario_cierre = NULL, fk_prorroga = NULL
			 WHERE a.fk_prorroga = NEW.prorroga_id AND a.estado = 'CUMPLIDO'
			   AND NOT EXISTS (SELECT 1 FROM dipei.remate_aplazamiento v WHERE v.fk_compra = NEW.fk_compra AND v.estado = 'VIGENTE');
			RETURN NULL;
		END IF;
		que = 'Renovó';
		cuando = NEW.prorroga_fecha;
	ELSIF TG_TABLE_NAME = 'abono_capital' THEN
		que = 'Abonó a capital';
		cuando = NEW.abono_fecha;
	ELSE
		que = 'Retiró el artículo';
		cuando = NEW.retiro_fecha;
	END IF;
	UPDATE dipei.remate_aplazamiento a
	   SET estado = 'CUMPLIDO', cerrado = now(), fk_usuario_cierre = (SELECT u.usuario_id FROM dipei.usuario u WHERE u.usuario_id = quien),
	       resultado = que || ' el ' || to_char(cuando, 'DD/MM/YYYY') || CASE WHEN a.fecha_compromiso < cuando THEN ', después de la fecha prometida.' ELSE '.' END,
	       fk_prorroga = CASE WHEN TG_TABLE_NAME = 'prorroga' THEN (to_jsonb(NEW) ->> 'prorroga_id')::integer END
	 WHERE a.fk_compra = NEW.fk_compra AND a.estado = 'VIGENTE';
	RETURN NULL;
END;
$f$;
DROP TRIGGER IF EXISTS tr_remate_promesa_cumplida ON dipei.prorroga;
CREATE TRIGGER tr_remate_promesa_cumplida AFTER INSERT ON dipei.prorroga FOR EACH ROW WHEN (NEW.prorroga_activa) EXECUTE FUNCTION dipei.fn_remate_promesa_cumplida();
DROP TRIGGER IF EXISTS tr_remate_promesa_reabrir ON dipei.prorroga;
CREATE TRIGGER tr_remate_promesa_reabrir AFTER UPDATE OF prorroga_activa ON dipei.prorroga FOR EACH ROW WHEN (OLD.prorroga_activa AND NOT NEW.prorroga_activa) EXECUTE FUNCTION dipei.fn_remate_promesa_cumplida();
DROP TRIGGER IF EXISTS tr_remate_promesa_cumplida ON dipei.abono_capital;
CREATE TRIGGER tr_remate_promesa_cumplida AFTER INSERT ON dipei.abono_capital FOR EACH ROW EXECUTE FUNCTION dipei.fn_remate_promesa_cumplida();
DROP TRIGGER IF EXISTS tr_remate_promesa_cumplida ON dipei.retiro;
CREATE TRIGGER tr_remate_promesa_cumplida AFTER INSERT ON dipei.retiro FOR EACH ROW WHEN (NEW.retiro_tipo = 'C') EXECUTE FUNCTION dipei.fn_remate_promesa_cumplida();

-- Red de seguridad: por ninguna pantalla, vieja o nueva, se remata un contrato con aplazamiento vigente
CREATE OR REPLACE FUNCTION dipei.fn_remate_proteger_aplazado() RETURNS trigger LANGUAGE plpgsql SECURITY DEFINER SET search_path = dipei, pg_temp AS $f$
BEGIN
	IF EXISTS (SELECT 1 FROM dipei.remate_aplazamiento a WHERE a.fk_compra = NEW.fk_compra AND a.estado = 'VIGENTE') THEN
		RAISE EXCEPTION 'REMATE: el contrato % tiene un aplazamiento sin cerrar. Ciérrelo en el Centro de Remates antes de rematarlo', NEW.retiro_compra;
	END IF;
	RETURN NEW;
END;
$f$;
DROP TRIGGER IF EXISTS tr_remate_proteger_aplazado ON dipei.retiro;
CREATE TRIGGER tr_remate_proteger_aplazado BEFORE INSERT ON dipei.retiro FOR EACH ROW WHEN (NEW.retiro_tipo = 'R') EXECUTE FUNCTION dipei.fn_remate_proteger_aplazado();

-- Al abrir un lote (a mano, en la pantalla de siempre o el semanal) los aplazamientos que siguen vigentes pasan solos al lote
CREATE OR REPLACE FUNCTION dipei.fn_remate_arrastrar_aplazados() RETURNS trigger LANGUAGE plpgsql SECURITY DEFINER SET search_path = dipei, pg_temp AS $f$
BEGIN
	INSERT INTO dipei.remate_decision (fk_lote, fk_compra, fk_negocio, decision, decision_motivo, decision_fecha_aplazamiento, fk_usuario)
	SELECT NEW.lote_id, a.fk_compra, a.fk_negocio, 'APLAZAR', left(concat_ws(' — ', a.motivo, a.texto, a.observacion), 300), a.fecha_compromiso, a.fk_usuario
	  FROM dipei.remate_aplazamiento a JOIN dipei.compra c ON c.compra_id = a.fk_compra AND c.fk_estado_compra = 8 AND c.fk_tipo_compra = NEW.fk_tipo_compra
	 WHERE a.fk_negocio = NEW.fk_negocio AND a.estado = 'VIGENTE'
	   AND NOT EXISTS (SELECT 1 FROM dipei.remate_decision d WHERE d.fk_lote = NEW.lote_id AND d.fk_compra = a.fk_compra AND d.activo);
	RETURN NULL;
END;
$f$;
DROP TRIGGER IF EXISTS tr_remate_arrastrar_aplazados ON dipei.remate_lote;
CREATE TRIGGER tr_remate_arrastrar_aplazados AFTER INSERT OR UPDATE OF lote_contratos ON dipei.remate_lote FOR EACH ROW WHEN (NEW.lote_estado = 'A') EXECUTE FUNCTION dipei.fn_remate_arrastrar_aplazados();

-- ---------------------------------------------------------------------------------------------------------------------
-- 9. Menú y permisos. Los recibe quien hoy decide o retira remates: nadie gana ni pierde el poder de rematar.
-- ---------------------------------------------------------------------------------------------------------------------
INSERT INTO dipei.menu (menu_id, menu_id_padre, menu_orden, menu_nombre, menu_referencia, menu_icono, menu_estado, menu_nivel, menu_nombre_largo, menu_link) VALUES
	(159, 1, 8, 'Remates', 'remates', 'fa fa-gavel', true, 1, 'Remates', false),
	(160, 159, 1, 'Preparar Remate', 'centro_remates', 'fa fa-list-check', true, 2, 'Centro de Remates: revisar, aplazar y confirmar', true),
	(161, 159, 2, 'Aplazamientos', 'remates_aplazamientos', 'fa fa-calendar-plus', true, 2, 'Aplazamientos del remate', true),
	(162, 159, 3, 'Promesas de Pago', 'remates_promesas', 'fa fa-handshake', true, 2, 'Promesas de pago de los clientes', true),
	(163, 159, 4, 'Pendientes de Revisión', 'remates_pendientes', 'fa fa-triangle-exclamation', true, 2, 'Contratos que necesitan revisión antes del remate', true),
	(164, 159, 5, 'Artículos Rematados', 'remates_articulos', 'fa fa-box-open', true, 2, 'Artículos rematados y su ingreso al almacén', true),
	(165, 159, 6, 'Historial', 'remates_historial', 'fa fa-clock-rotate-left', true, 2, 'Historial de remates', true),
	(166, 159, 7, 'Informes y Actas', 'remates_informes', 'fa fa-chart-column', true, 2, 'Informes, gráficas y actas del remate', true),
	(167, 159, 8, 'Configuración', 'remates_configuracion', 'fa fa-gear', true, 2, 'Motivos, fechas y reglas del remate', true),
	(168, 159, 9, 'Confirmar Remate', 'centro_remates_confirmar', 'fa fa-check', false, 2, 'Permiso para confirmar el remate', false),
	(169, 159, 10, 'Aplazar Varios', 'centro_remates_varios', 'fa fa-list', false, 2, 'Permiso para aplazar varios contratos a la vez', false)
ON CONFLICT (menu_id) DO UPDATE SET menu_nombre = EXCLUDED.menu_nombre, menu_referencia = EXCLUDED.menu_referencia, menu_icono = EXCLUDED.menu_icono, menu_nombre_largo = EXCLUDED.menu_nombre_largo,
	menu_estado = EXCLUDED.menu_estado, menu_id_padre = EXCLUDED.menu_id_padre, menu_orden = EXCLUDED.menu_orden;
SELECT setval('dipei.menu_id_seq', GREATEST((SELECT max(menu_id) FROM dipei.menu), (SELECT last_value FROM dipei.menu_id_seq)));

CREATE OR REPLACE FUNCTION pg_temp.dar_permiso(perfiles integer[], pos integer) RETURNS void LANGUAGE sql AS $f$
	UPDATE dipei.perfil
	   SET perfil_control = overlay(rpad(perfil_control, GREATEST(length(perfil_control), pos), '0') PLACING '1' FROM pos FOR 1)
	 WHERE perfil_id = ANY (perfiles)
	   AND substr(rpad(perfil_control, pos, '0'), pos, 1) <> '1';
$f$;
SELECT pg_temp.dar_permiso(ARRAY(SELECT perfil_id FROM dipei.perfil WHERE '1' IN (substr(perfil_control, 38, 1), substr(perfil_control, 66, 1))), p) FROM unnest(ARRAY[159, 160, 161, 162, 163, 164, 165, 166]) p;
SELECT pg_temp.dar_permiso(ARRAY(SELECT perfil_id FROM dipei.perfil WHERE substr(perfil_control, 38, 1) = '1'), p) FROM unnest(ARRAY[168, 169]) p;
SELECT pg_temp.dar_permiso(ARRAY(SELECT perfil_id FROM dipei.perfil WHERE substr(perfil_control, 129, 1) = '1'), p) FROM unnest(ARRAY[159, 167]) p;

DO $$
DECLARE
	r record;
	f text;
	tablas text = 'dipei.remate_plantilla, dipei.remate_aplazamiento, dipei.remate_borrador, dipei.remate_acta, dipei.remate_acta_detalle, dipei.remate_sede, dipei.remate_regla';
BEGIN
	FOR f IN SELECT p.oid::regprocedure::text FROM pg_proc p WHERE p.pronamespace = 'dipei'::regnamespace AND p.prosecdef AND p.proname LIKE 'fn\_remate\_%' LOOP
		EXECUTE 'REVOKE EXECUTE ON FUNCTION ' || f || ' FROM PUBLIC';
	END LOOP;
	FOR r IN SELECT DISTINCT grantee FROM information_schema.role_table_grants
	          WHERE table_schema = 'dipei' AND table_name = 'prorroga' AND privilege_type = 'INSERT' AND grantee NOT IN ('PUBLIC', current_user)
	            AND grantee NOT LIKE '%\_dueno' LOOP
		EXECUTE format('REVOKE ALL ON %s FROM %I', tablas, r.grantee);
		EXECUTE format('GRANT SELECT ON %s TO %I', tablas, r.grantee);
		FOR f IN SELECT p.oid::regprocedure::text FROM pg_proc p WHERE p.pronamespace = 'dipei'::regnamespace AND p.proname LIKE 'fn\_remate\_%' LOOP
			EXECUTE format('GRANT EXECUTE ON FUNCTION %s TO %I', f, r.grantee);
		END LOOP;
	END LOOP;
END
$$;

COMMIT;
