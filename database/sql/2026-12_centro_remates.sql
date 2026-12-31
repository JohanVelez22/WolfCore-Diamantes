-- WCD-REQ-011 · Centro de Remates: revisar, aplazar las excepciones y confirmar en una sola pantalla.
-- Ficha: docs/modulos/4-centro-remates.md. Orden de dirección del 28-dic-2026.
--
--   Preparar    fn_remate_preparar pone en proceso de remate (estado 8) los candidatos. Bajo demanda: ninguna fecha es obligatoria.
--   Clasificar  fn_remate_evaluar dice en qué está CADA contrato de la sede y por qué. Es la única que decide: la usan la
--               pantalla, el resumen, la confirmación y los informes.
--   Aplazar     fn_remate_aplazar guarda motivo, fecha, quién lo registró y quién lo autorizó, contrato por contrato. Lo que
--               registra una cajera queda PROPUESTO hasta que la gerencia lo autorice con su propio usuario. No toca capital,
--               intereses, vencimiento, caja, tasas ni inventario.
--   Confirmar   fn_remate_confirmar remata SOLO los contratos elegidos, con todos sus artículos. Si algo cambió desde el resumen
--               no hace nada. El retiro lo hace la función de siempre (fn_remate_retirar): mismas filas en retiro y caja que hoy.
--   Comprar     fn_remate_comprar: después y aparte. Los artículos rematados se compran uno por uno o juntos, una sola vez.
--
-- Reglas definidas por Alejandra (dirección) el 28-dic-2026: candidato a los 4 meses de calendario sin pagar; 5 meses es
-- referencia, no límite; nada se remata solo; decide la gerencia; el contrato se remata completo. Reemplazan, solo aquí, los
-- «5 meses completos» y el corte del día 17 de las pantallas de siempre, que siguen igual.
-- Renovación (dirección, 28-dic-2026, responde la 072; WCD-REQ-012): pagar al menos un mes saca el contrato de remate en la misma
-- operación. Queda debiendo lo que falta y con ese mismo número de meses hábiles: no vuelve a entrar hasta que se acaben.
-- WCD-REQ-014 (pregunta 073, opción B): los hábiles bajan uno por cada mes cumplido desde el pago, y para volver a entrar deben
-- cumplirse las dos cosas: hábiles en cero y cuatro meses debidos. Debía cinco y paga uno el 10 de junio: candidato el 10 de octubre.
-- WCD-REQ-015 (pregunta 074, opción A): el perfil ADMINISTRADOR compra los artículos rematados con un permiso propio (170), que no abre
-- «Compras Vencidas Almacén». Quien ya tiene ese permiso (35) sigue comprando igual.
--
-- Agrega tablas, funciones, disparadores, ajustes y menús 159 a 170. De lo existente solo cambia dipei.fn_compras_vencidas: deja de
-- listar los contratos con meses hábiles.
-- Requiere (Proyectodiamantes) 2026-11_remates, _diamante_remate_conceptos y _diamante_remate_auto; y (WolfCore)
-- 2026-12_prorrogas_entre_sedes, 2026-12_abono_capital_mismo_contrato y 2026-12_reglas_caja_bajas_permisos.
-- Orden: va de ÚLTIMA. Si se corre rol_aplicacion.sql o cualquier otra migración después, se repite este archivo.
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
-- Motivos con su texto listo. {fecha} y {sucursal} se cambian al guardar; {responsable}, al autorizar.
CREATE TABLE IF NOT EXISTS dipei.remate_plantilla (
	codigo              varchar(8) PRIMARY KEY CHECK (codigo ~ '^AP[0-9]{2,4}$'),
	nombre              varchar(60) NOT NULL,
	texto               varchar(300) NOT NULL DEFAULT '',
	clase               varchar(12) NOT NULL CHECK (clase IN ('PROMESA', 'GESTION', 'VERIFICACION', 'AUTORIZACION', 'OTRO')),
	plazo               varchar(8) NOT NULL DEFAULT 'FECHA' CHECK (plazo IN ('HOY', 'MANANA', 'SEMANA', 'QUINCENA', 'FINMES', 'MES', 'FECHA')), -- fecha que se propone. MES: el siguiente mes de cada contrato
	pide_fecha          boolean NOT NULL DEFAULT true,
	pide_observacion    boolean NOT NULL DEFAULT false,
	pide_sucursal       boolean NOT NULL DEFAULT false,
	bloquea             boolean NOT NULL DEFAULT false,   -- true: el contrato no se remata hasta que alguien lo verifique
	permite_varios      boolean NOT NULL DEFAULT true,
	orden               smallint NOT NULL DEFAULT 0,
	activo              boolean NOT NULL DEFAULT true,
	actualizado         timestamptz NOT NULL DEFAULT now()
);
COMMENT ON TABLE dipei.remate_plantilla IS 'Motivos de aplazamiento con su observación automática (WCD-REQ-011).';

INSERT INTO dipei.remate_plantilla (codigo, nombre, texto, clase, plazo, pide_fecha, pide_observacion, pide_sucursal, bloquea, orden) VALUES
	('AP01', 'Dar un mes adicional', 'Se autoriza ampliar el plazo de consideración del remate hasta el {fecha}.', 'AUTORIZACION', 'MES', true, false, false, false, 1),
	('AP02', 'Ayuda al cliente', 'La administración autoriza un plazo adicional, hasta el {fecha}, para facilitar la recuperación del artículo.', 'AUTORIZACION', 'FECHA', true, false, false, false, 2),
	('AP03', 'Cliente viene hoy', 'Cliente informa que se presentará durante el día de hoy.', 'PROMESA', 'HOY', true, false, false, false, 3),
	('AP04', 'Cliente viene mañana', 'Cliente se compromete a presentarse el {fecha}.', 'PROMESA', 'MANANA', true, false, false, false, 4),
	('AP05', 'Cliente viene esta semana', 'Cliente se compromete a presentarse antes del {fecha}.', 'PROMESA', 'SEMANA', true, false, false, false, 5),
	('AP06', 'Compromiso de pago', 'El cliente manifestó que realizará el pago el {fecha}.', 'PROMESA', 'FECHA', true, false, false, false, 6),
	('AP07', 'Renovación pendiente', 'Cliente manifiesta intención de renovar el contrato el {fecha}.', 'PROMESA', 'FECHA', true, false, false, false, 7),
	('AP08', 'Abono a capital pendiente', 'Cliente realizará un abono a capital el {fecha}.', 'PROMESA', 'FECHA', true, false, false, false, 8),
	('AP09', 'Esperar quincena', 'Se autoriza esperar hasta la quincena del {fecha}.', 'AUTORIZACION', 'QUINCENA', true, false, false, false, 9),
	('AP10', 'Esperar fin de mes', 'Se autoriza esperar hasta el fin de mes, {fecha}.', 'AUTORIZACION', 'FINMES', true, false, false, false, 10),
	('AP11', 'Pendiente de contactar al cliente', 'Pendiente de establecer comunicación con el cliente. Se revisa el {fecha}.', 'GESTION', 'FECHA', true, false, false, false, 11),
	('AP12', 'Autorización de gerencia', 'Gerencia autoriza aplazar el remate hasta el {fecha}. Autorizó {responsable}.', 'AUTORIZACION', 'FECHA', true, false, false, false, 12),
	('AP13', 'Caso especial', 'El contrato requiere tratamiento excepcional. Plazo hasta el {fecha}.', 'AUTORIZACION', 'FECHA', true, false, false, false, 13),
	('AP14', 'Pago en otra sucursal', 'Existe un pago pendiente de conciliación en {sucursal}. Se revisa el {fecha}.', 'VERIFICACION', 'MANANA', true, false, true, true, 14),
	('AP15', 'Verificación pendiente', 'Se requiere revisar información del contrato. Se revisa el {fecha}.', 'VERIFICACION', 'MANANA', true, false, false, true, 15),
	('AP16', 'Otro motivo', '', 'OTRO', 'FECHA', true, true, false, false, 99),
	('AP17', 'Visita programada', 'El cliente tiene prevista una visita a la sucursal el {fecha}.', 'PROMESA', 'FECHA', true, false, false, false, 5),
	('AP18', 'Renovación reciente', 'Se debe verificar una renovación reciente. Se revisa el {fecha}.', 'VERIFICACION', 'MANANA', true, false, false, true, 15),
	('AP19', 'Acuerdo con el cliente', 'Existe un acuerdo comercial pendiente de cumplimiento. Se revisa el {fecha}.', 'PROMESA', 'FECHA', true, false, false, false, 8)
ON CONFLICT (codigo) DO NOTHING;
-- WCD-REQ-013 (orden del 29-dic-2026): los textos de dirección, y fecha de revisión en todos los motivos. Lo que un administrador haya cambiado se respeta
UPDATE dipei.remate_plantilla t SET nombre = v.nombre, texto = v.texto, plazo = v.plazo, pide_fecha = true, actualizado = now()
  FROM (VALUES
	('AP06', 'Cliente se compromete a realizar el pago el {fecha}.', 'Compromiso de pago', 'El cliente manifestó que realizará el pago el {fecha}.', 'FECHA'),
	('AP12', 'Aplazamiento autorizado por {responsable} hasta el {fecha}.', 'Autorización de gerencia', 'Gerencia autoriza aplazar el remate hasta el {fecha}. Autorizó {responsable}.', 'FECHA'),
	('AP13', 'Se concede un plazo adicional, hasta el {fecha}, por situación especial autorizada.', 'Caso especial', 'El contrato requiere tratamiento excepcional. Plazo hasta el {fecha}.', 'FECHA'),
	('AP14', 'Pendiente de confirmar el pago informado en {sucursal}.', 'Pago en otra sucursal', 'Existe un pago pendiente de conciliación en {sucursal}. Se revisa el {fecha}.', 'MANANA'),
	('AP15', 'Contrato pendiente de revisión administrativa.', 'Verificación pendiente', 'Se requiere revisar información del contrato. Se revisa el {fecha}.', 'MANANA')
  ) AS v (codigo, antes, nombre, texto, plazo) WHERE t.codigo = v.codigo AND t.texto = v.antes;
UPDATE dipei.remate_plantilla SET orden = 99 WHERE codigo = 'AP16' AND orden = 16; -- «Otro motivo» va de último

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
	bloquea             boolean NOT NULL DEFAULT false,
	es_promesa          boolean NOT NULL DEFAULT false,
	fk_usuario          integer NOT NULL REFERENCES dipei.usuario (usuario_id),   -- registrado por
	creado              timestamptz NOT NULL DEFAULT now(),
	fk_usuario_autoriza integer REFERENCES dipei.usuario (usuario_id),            -- autorizado por: siempre un usuario con el permiso 168
	autorizado          timestamptz,
	estado              varchar(12) NOT NULL DEFAULT 'VIGENTE' CHECK (estado IN ('PROPUESTO', 'RECHAZADO', 'VIGENTE', 'CUMPLIDO', 'INCUMPLIDO', 'REEMPLAZADO', 'RESUELTO')),
	resultado           varchar(300),
	fk_prorroga         integer REFERENCES dipei.prorroga (prorroga_id),
	fk_usuario_cierre   integer REFERENCES dipei.usuario (usuario_id),
	cerrado             timestamptz,
	CONSTRAINT remate_aplazamiento_cierre_ck CHECK ((estado IN ('VIGENTE', 'PROPUESTO')) = (cerrado IS NULL)),
	CONSTRAINT remate_aplazamiento_autoriza_ck CHECK (estado <> 'VIGENTE' OR fk_usuario_autoriza IS NOT NULL)
);
CREATE UNIQUE INDEX IF NOT EXISTS ux_remate_aplazamiento_vigente ON dipei.remate_aplazamiento (fk_compra) WHERE estado IN ('VIGENTE', 'PROPUESTO');
CREATE INDEX IF NOT EXISTS ix_remate_aplazamiento_compra ON dipei.remate_aplazamiento (fk_compra, aplazamiento_id);
CREATE INDEX IF NOT EXISTS ix_remate_aplazamiento_sede ON dipei.remate_aplazamiento (fk_negocio, estado, fecha_compromiso);
CREATE INDEX IF NOT EXISTS ix_remate_aplazamiento_lote ON dipei.remate_aplazamiento (fk_lote);
COMMENT ON TABLE dipei.remate_aplazamiento IS 'Aplazamientos y promesas del remate, uno por contrato (WCD-REQ-011). Solo los escriben fn_remate_*. No cambian el contrato.';

-- WCD-FIX-042: fk_compra_origen guarda el NÚMERO del contrato (así lo escriben las pantallas de siempre), pero la llave de 2026-11 lo buscaba entre
-- los id internos. Donde ese id no existe, la compra de un contrato vencido se rechazaba; donde existe, es el de otro contrato y no comprobaba nada.
ALTER TABLE dipei.compra DROP CONSTRAINT IF EXISTS fk_compra_origen;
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
	codigo          varchar(20) NOT NULL,                 -- el caso el día del remate
	grupo           varchar(12) NOT NULL,                 -- REMATADO, o el grupo en que quedó
	explicacion     varchar(400) NOT NULL,
	capital         numeric(16,2) NOT NULL,
	sobrecosto      numeric(16,2),
	meses_vencidos  integer,
	fk_retiro       integer REFERENCES dipei.retiro (retiro_id),
	PRIMARY KEY (fk_acta, fk_compra)
);
CREATE INDEX IF NOT EXISTS ix_remate_acta_detalle_compra ON dipei.remate_acta_detalle (fk_compra);
COMMENT ON TABLE dipei.remate_acta IS 'Acta de cada remate confirmado. El PDF y el Excel salen de aquí: imprimirlos no repite movimientos.';

-- Cada artículo rematado y con qué compra entró después al almacén. Rematado y comprado son dos cosas distintas.
CREATE TABLE IF NOT EXISTS dipei.remate_articulo (
	fk_deco         integer PRIMARY KEY REFERENCES dipei.deco (deco_id),
	fk_acta         integer NOT NULL REFERENCES dipei.remate_acta (acta_id),
	fk_compra       integer NOT NULL REFERENCES dipei.compra (compra_id),
	valor           numeric(16,2) NOT NULL,               -- costo: lo que se prestó por el artículo
	fk_compra_nueva integer REFERENCES dipei.compra (compra_id),
	precio          numeric(16,2),
	fk_usuario      integer REFERENCES dipei.usuario (usuario_id),
	comprado        timestamptz
);
CREATE INDEX IF NOT EXISTS ix_remate_articulo_acta ON dipei.remate_articulo (fk_acta);
CREATE INDEX IF NOT EXISTS ix_remate_articulo_compra ON dipei.remate_articulo (fk_compra);
COMMENT ON TABLE dipei.remate_articulo IS 'Artículos en remate y su compra posterior (WCD-REQ-011). Los escriben fn_remate_confirmar y fn_remate_comprar.';

-- Fecha prevista de cada sede. Solo informa y propone fechas; no remata nada sola.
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

-- La foto de cada renovación: qué debía, qué pagó y cómo quedó. La escribe el disparador de dipei.prorroga dentro del mismo pago.
CREATE TABLE IF NOT EXISTS dipei.remate_renovacion (
	fk_prorroga     integer PRIMARY KEY REFERENCES dipei.prorroga (prorroga_id) ON DELETE CASCADE,
	fk_compra       integer NOT NULL REFERENCES dipei.compra (compra_id) ON DELETE CASCADE,
	fecha           date NOT NULL,
	estado_antes    varchar(12) NOT NULL,
	estado_despues  varchar(12) NOT NULL,
	sale            boolean NOT NULL,
	fk_lote         integer REFERENCES dipei.remate_lote (lote_id),
	debidos         integer NOT NULL,
	pagados         integer NOT NULL,
	pendientes      integer NOT NULL CHECK (pendientes >= 0),
	habiles         integer CHECK (habiles >= 0),
	habiles_hasta   date,
	remate_desde    date,
	reconstruida    boolean NOT NULL DEFAULT false,
	creado          timestamptz NOT NULL DEFAULT now(),
	anulada         timestamptz
);
CREATE INDEX IF NOT EXISTS ix_remate_renovacion_compra ON dipei.remate_renovacion (fk_compra, fk_prorroga DESC) WHERE anulada IS NULL;
COMMENT ON TABLE dipei.remate_renovacion IS 'Meses debidos, pagados, pendientes y hábiles de cada renovación, y si sacó el contrato de remate (WCD-REQ-012).';

DO $$
DECLARE
	t record;
BEGIN
	FOR t IN SELECT * FROM (VALUES ('remate_aplazamiento', 'aplazamiento_id'), ('remate_acta', 'acta_id'), ('remate_plantilla', 'codigo'),
	                               ('remate_sede', 'fk_negocio'), ('remate_regla', 'regla_id'), ('remate_articulo', 'fk_deco')) AS v(tabla, llave) LOOP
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
-- 2. Ajustes (Centro de Configuración). La gracia y el aviso nacen en 0.
-- ---------------------------------------------------------------------------------------------------------------------
INSERT INTO dipei.configuracion (clave, grupo, orden, nombre, descripcion, tipo, valor, valor_defecto, minimo, maximo, unidad) VALUES
	('remate_meses', 'operaciones', 11, 'Remate: meses para ser candidato', 'Meses de calendario sin pagar para que un contrato aparezca como candidato en el Centro de Remates. Dirección definió 4.', 'entero', '4', '4', 1, 36, 'meses'),
	('remate_meses_referencia', 'operaciones', 11, 'Remate: meses de referencia', 'Al llegar a estos meses el contrato pide atención prioritaria y, si los pasa, una justificación para rematarlo. No es un límite. Dirección definió 5.', 'entero', '5', '5', 1, 36, 'meses'),
	('remate_gracia_dias', 'operaciones', 12, 'Remate: días de gracia', 'Días que se esperan de más antes de que un contrato entre al remate. Con 0 no hay gracia, como hoy.', 'entero', '0', '0', 0, 90, 'días'),
	('remate_aplazamientos_alerta', 'operaciones', 13, 'Remate: avisar por aplazamientos repetidos', 'Desde cuántos aplazamientos seguidos, sin que el cliente pague, se avisa. Con 0 no avisa.', 'entero', '0', '0', 0, 50, 'veces'),
	('renovacion_resultado', 'operaciones', 14, 'Renovación: mostrar cómo queda el contrato', 'Mostrar en la renovación los meses que quedan y si sale de remate. 1 lo muestra, 0 lo oculta. No cambia lo que se cobra ni la salida de remate.', 'entero', '1', '1', 0, 1, NULL)
ON CONFLICT (clave) DO UPDATE SET nombre = EXCLUDED.nombre, descripcion = EXCLUDED.descripcion, minimo = EXCLUDED.minimo, maximo = EXCLUDED.maximo;

CREATE OR REPLACE FUNCTION dipei.fn_remate_ajuste(clavex varchar) RETURNS integer LANGUAGE sql STABLE SET search_path = dipei, pg_temp AS $f$
	SELECT COALESCE((SELECT c.valor::integer FROM dipei.configuracion c WHERE c.clave = clavex AND c.valor ~ '^[0-9]{1,6}$'), 0);
$f$;

-- Quien decide: administrador, o perfil con el permiso 168 (Confirmar remate y autorizar aplazamientos)
CREATE OR REPLACE FUNCTION dipei.fn_remate_gerencia(usuarioid integer) RETURNS boolean LANGUAGE sql STABLE SET search_path = dipei, pg_temp AS $f$
	SELECT EXISTS (SELECT 1 FROM dipei.usuario u JOIN dipei.perfil p ON p.perfil_id = u.fk_perfil WHERE u.usuario_id = usuarioid AND u.usuario_estado
		AND (dipei.fn_usuario_administrador(usuarioid) OR substr(p.perfil_control, 168, 1) = '1'));
$f$;

-- ---------------------------------------------------------------------------------------------------------------------
-- 2b. Meses debidos, pendientes y hábiles (WCD-REQ-012). Aquí está la fórmula; las pantallas de los tres módulos solo la leen.
--     Debidos y pendientes salen de fn_compra_liquidacion, lo que ve y cobra la cajera: el mes empezado cuenta completo.
--     Para ser candidato cuentan los meses cumplidos, igual que en fn_remate_evaluar.
-- ---------------------------------------------------------------------------------------------------------------------
CREATE OR REPLACE FUNCTION dipei.fn_remate_cumplidos(desde date, hasta date) RETURNS integer LANGUAGE sql IMMUTABLE SET search_path = dipei, pg_temp AS $f$
	SELECT m - (desde + make_interval(months => m) > hasta)::integer
	  FROM (SELECT ((date_part('year', hasta) - date_part('year', desde)) * 12 + date_part('month', hasta) - date_part('month', desde))::integer AS m) q;
$f$;

-- WCD-REQ-016 (pregunta 075): el plazo termina en el día de referencia del contrato. Cumplidos los meses desde el pago, espera al siguiente
-- corte: contrato del 28 que paga el 10 de junio y queda con cuatro, 28 de octubre. Da días de más, nunca de menos.
CREATE OR REPLACE FUNCTION dipei.fn_remate_plazo(contrato date, pago date, meses integer) RETURNS date LANGUAGE sql IMMUTABLE SET search_path = dipei, pg_temp AS $f$
	SELECT CASE WHEN x.corte >= x.minimo THEN x.corte ELSE (contrato + make_interval(months => x.n + 1))::date END
	  FROM (SELECT q.minimo, q.n, (contrato + make_interval(months => q.n))::date AS corte
	          FROM (SELECT m.minimo, ((date_part('year', m.minimo) - date_part('year', contrato)) * 12 + date_part('month', m.minimo) - date_part('month', contrato))::integer AS n
	                  FROM (SELECT (pago + make_interval(months => meses))::date AS minimo) m) q) x;
$f$;

-- Hasta cuándo tiene meses hábiles un contrato, o NULL. Manda la última renovación sin anular.
CREATE OR REPLACE FUNCTION dipei.fn_remate_habiles_hasta(comprax integer, dia date) RETURNS date LANGUAGE sql STABLE SET search_path = dipei, pg_temp AS $f$
	SELECT u.habiles_hasta FROM (SELECT r.habiles, r.habiles_hasta FROM dipei.remate_renovacion r WHERE r.fk_compra = comprax AND r.anulada IS NULL ORDER BY r.fk_prorroga DESC LIMIT 1) u
	 WHERE u.habiles > 0 AND u.habiles_hasta > dia;
$f$;

-- meses_a_pagar = 0: cómo está hoy. Con 1 o más: cómo quedaría al pagarlos, sin guardar nada.
CREATE OR REPLACE FUNCTION dipei.fn_contrato_meses(comprax integer, hoy date, meses_a_pagar integer DEFAULT 0)
RETURNS TABLE (debidos integer, pagados integer, pendientes integer, habiles integer, habiles_hasta date, remate_desde date, estado_antes varchar, estado_despues varchar, sale_remate boolean, ultima_renovacion date)
LANGUAGE plpgsql STABLE SET search_path = dipei, pg_temp AS $f$
DECLARE
	c dipei.compra;
	l record;
	u dipei.remate_renovacion;
	n integer = GREATEST(0, COALESCE(meses_a_pagar, 0));
	ya integer = 0;
	pide integer;
	gracia integer = dipei.fn_remate_ajuste('remate_gracia_dias');
	con_habiles boolean;
	cumple boolean;
BEGIN
	SELECT * INTO c FROM dipei.compra x WHERE x.compra_id = comprax AND x.fk_tipo_compra IN (1, 3, 4);
	IF c.compra_id IS NULL THEN
		RETURN;
	END IF;
	SELECT * INTO l FROM dipei.fn_compra_liquidacion(comprax, hoy);
	debidos = 0;
	IF l.valor_mes > 0 THEN
		ya = ceil(l.pagado / l.valor_mes - 0.0001); -- un mes pagado en parte no cuenta como mes completo sin pagar (WCD-FIX-061)
		debidos = GREATEST(0, ceil(l.meses - l.pagado / l.valor_mes - 0.0001));
	END IF;
	pagados = n;
	pendientes = GREATEST(0, debidos - n);
	SELECT max(p.prorroga_fecha) INTO ultima_renovacion FROM dipei.prorroga p WHERE p.fk_compra = comprax AND p.prorroga_activa;
	SELECT r.* INTO u FROM dipei.remate_renovacion r WHERE r.fk_compra = comprax AND r.anulada IS NULL ORDER BY r.fk_prorroga DESC LIMIT 1;
	con_habiles = COALESCE(u.habiles > 0 AND u.habiles_hasta > hoy, false);
	pide = COALESCE((SELECT max((SELECT g.meses FROM dipei.remate_regla g WHERE g.activa AND COALESCE(g.fk_negocio, c.fk_negocio) = c.fk_negocio AND COALESCE(g.fk_grupo, s.fk_grupo) = s.fk_grupo
			  ORDER BY (g.fk_negocio IS NOT NULL)::integer + (g.fk_grupo IS NOT NULL)::integer DESC, g.meses DESC LIMIT 1))
		  FROM dipei.deco x LEFT JOIN dipei.subgrupo s ON s.subgrupo_id = x.fk_subgrupo WHERE x.fk_compra = comprax AND x.deco_estado), dipei.fn_remate_ajuste('remate_meses'));
	-- Mayores y vehículos no pasan por el Centro: solo cuentan como en remate si alguna pantalla los puso en ese estado
	cumple = c.fk_tipo_compra = 1 AND l.valor_mes > 0 AND NOT con_habiles AND dipei.fn_remate_cumplidos(c.compra_fechaco, hoy - gracia) - ya >= pide AND c.compra_fecvenci <= hoy - gracia;
	estado_antes = CASE
		WHEN NOT c.compra_estado OR c.fk_estado_compra NOT IN (1, 8) THEN 'CERRADO'
		WHEN (cumple OR c.fk_estado_compra = 8) AND EXISTS (SELECT 1 FROM dipei.remate_aplazamiento a WHERE a.fk_compra = comprax AND a.estado = 'VIGENTE') THEN 'APLAZADO'
		WHEN c.fk_estado_compra = 8 THEN 'REMATE'
		WHEN cumple THEN 'CANDIDATO'
		WHEN debidos = 0 THEN 'AL_DIA'
		WHEN con_habiles THEN 'DESBLOQUEADO'
		ELSE 'VIGENTE' END;
	sale_remate = n > 0 AND estado_antes IN ('REMATE', 'CANDIDATO', 'APLAZADO');
	estado_despues = estado_antes;
	IF n > 0 AND estado_antes <> 'CERRADO' THEN
		estado_despues = CASE WHEN pendientes = 0 THEN 'AL_DIA' WHEN sale_remate OR con_habiles THEN 'DESBLOQUEADO' ELSE 'VIGENTE' END;
		IF sale_remate OR con_habiles THEN
			habiles = pendientes;
			habiles_hasta = dipei.fn_remate_plazo(c.compra_fechaco, hoy, habiles);
		END IF;
	ELSIF con_habiles THEN
		-- Los que faltan hasta el corte en que se acaban, contando el empezado
		habiles = dipei.fn_remate_cumplidos(hoy, u.habiles_hasta);
		habiles = LEAST(u.habiles, habiles + (hoy + make_interval(months => habiles) < u.habiles_hasta)::integer);
		habiles_hasta = u.habiles_hasta;
	ELSIF u.habiles > 0 AND estado_antes IN ('REMATE', 'CANDIDATO', 'APLAZADO') THEN
		habiles = 0; -- los tuvo, se acabaron y volvió a consideración
		habiles_hasta = u.habiles_hasta;
	END IF;
	IF c.fk_tipo_compra = 1 AND estado_antes <> 'CERRADO' THEN
		remate_desde = GREATEST((c.compra_fechaco + make_interval(months => ya + n + pide))::date + gracia,
			CASE WHEN n > 0 THEN dipei.fn_vencimiento_mover(c.compra_fechaco, c.compra_fecvenci, n) ELSE c.compra_fecvenci END + gracia, habiles_hasta);
	END IF;
	RETURN NEXT;
END;
$f$;

-- Entradas, salidas y renovaciones de un contrato, de la más nueva a la más vieja. Las renovaciones traen la foto del momento.
DROP FUNCTION IF EXISTS dipei.fn_contrato_remates(integer);
CREATE OR REPLACE FUNCTION dipei.fn_contrato_remates(comprax integer)
RETURNS TABLE (fecha date, movimiento varchar, motivo varchar, usuario varchar, sede varchar, fk_prorroga integer, debidos integer, pagados integer, pendientes integer, habiles integer, habiles_hasta date, remate_desde date, anulada boolean, momento timestamp)
LANGUAGE sql STABLE SET search_path = dipei, pg_temp AS $f$
	SELECT m.fecha, m.movimiento::varchar, m.motivo::varchar, u.usuario_usuario::varchar, dipei.fn_sede_nombre(m.negocio)::varchar, m.prorroga, m.debidos, m.pagados, m.pendientes, m.habiles, m.habiles_hasta, m.remate_desde, m.anulada, m.momento
	  FROM (
		SELECT r.fecha, r.creado AT TIME ZONE 'America/Bogota' AS momento, CASE WHEN r.sale THEN 'SALIDA' ELSE 'RENOVACION' END AS movimiento,
			'Renovó ' || r.pagados || CASE WHEN r.pagados = 1 THEN ' mes' ELSE ' meses' END || CASE WHEN r.sale THEN ' y salió de remate' ELSE '' END || CASE WHEN r.anulada IS NOT NULL THEN '. Renovación anulada' ELSE '' END AS motivo,
			p.fk_usuario AS quien, COALESCE((SELECT s.fk_negocio_recibe FROM dipei.prorroga_sede s WHERE s.fk_prorroga = p.prorroga_id LIMIT 1), p.fk_nego) AS negocio,
			r.fk_prorroga AS prorroga, r.debidos, r.pagados, r.pendientes, r.habiles, r.habiles_hasta, r.remate_desde, r.anulada IS NOT NULL AS anulada
		  FROM dipei.remate_renovacion r JOIN dipei.prorroga p ON p.prorroga_id = r.fk_prorroga WHERE r.fk_compra = comprax
		UNION ALL
		-- Lo que se hace en una misma operación queda con la misma hora: así se sabe qué lote o qué pago movió el estado
		SELECT h.fecha_hora_modificacion::date, h.fecha_hora_modificacion, CASE WHEN h.estado_nuevo = '8' THEN 'ENTRADA' ELSE 'SALIDA' END,
			CASE WHEN h.estado_nuevo = '8' AND v.fk_prorroga IS NOT NULL THEN 'Se anuló la renovación que lo había sacado'
				WHEN h.estado_nuevo = '8' THEN 'Entró al proceso de remate'
				WHEN h.estado_nuevo = '2' THEN 'Se retiró estando en remate'
				ELSE 'Salió sin pago: no se seleccionó o se canceló el remate' END,
			COALESCE(v.quien, a.fk_usuario, z.fk_usuario_cierre), c.fk_negocio, NULL, NULL, NULL, NULL, NULL, NULL, NULL, false
		  FROM dipei.historial_estado_compra h JOIN dipei.compra c ON c.compra_id = h.compra_id
		  LEFT JOIN LATERAL (SELECT x.fk_prorroga, (SELECT e.fk_usuario FROM dipei.evento e WHERE e.evento_tabla = 'prorroga' AND e.evento_key = x.fk_prorroga ORDER BY e.evento_id DESC LIMIT 1) AS quien
			  FROM dipei.remate_renovacion x WHERE x.fk_compra = comprax AND x.anulada AT TIME ZONE 'America/Bogota' = h.fecha_hora_modificacion ORDER BY x.fk_prorroga DESC LIMIT 1) v ON h.estado_nuevo = '8'
		  LEFT JOIN dipei.remate_lote a ON a.fk_negocio = c.fk_negocio AND a.lote_creado AT TIME ZONE 'America/Bogota' = h.fecha_hora_modificacion
		  LEFT JOIN dipei.remate_lote z ON z.fk_negocio = c.fk_negocio AND z.lote_cerrado AT TIME ZONE 'America/Bogota' = h.fecha_hora_modificacion
		 WHERE h.compra_id = comprax AND h.estado_anterior IS DISTINCT FROM h.estado_nuevo AND (h.estado_nuevo = '8' OR h.estado_anterior = '8')
		   AND NOT (h.estado_anterior = '8' AND EXISTS (SELECT 1 FROM dipei.remate_renovacion r WHERE r.fk_compra = comprax AND r.creado AT TIME ZONE 'America/Bogota' = h.fecha_hora_modificacion))
	  ) m LEFT JOIN dipei.usuario u ON u.usuario_id = m.quien
	 ORDER BY m.momento DESC, m.prorroga DESC NULLS LAST;
$f$;

-- ---------------------------------------------------------------------------------------------------------------------
-- 3. La clasificación. Una fila por contrato normal de la sede: activo, en remate, o que ya pasó por el lote abierto.
--    grupo: CANDIDATO, APLAZADO, REVISAR, RENOVADO, VIGENTE, PROCESADO. codigo: el caso exacto. explicacion: por qué.
--    hoy = fecha del usuario (promesas). Los meses se miden con la fecha del lote, si hay uno abierto.
--    Meses de calendario: del 31 de octubre, los 4 meses se cumplen el 28 de febrero (29 si es bisiesto).
-- ---------------------------------------------------------------------------------------------------------------------
DROP FUNCTION IF EXISTS dipei.fn_remate_evaluar(integer, date);
CREATE OR REPLACE FUNCTION dipei.fn_remate_evaluar(negocioid integer, hoy date)
RETURNS TABLE (compra_id integer, numero integer, fk_persona integer, grupo varchar, codigo varchar, explicacion varchar, en_lote boolean, capital numeric,
	meses_sin_pagar integer, meses_regla integer, meses_pagados integer, vence date, dias_vencido integer, aplazamiento_id integer, fecha_compromiso date, aplazamientos integer, pago_otra_sede boolean, pago_reciente boolean,
	dias_sueltos integer, siguiente_mes date, propuesto boolean)
-- jit apagado: compilar la consulta tardaba más de 2 segundos y ejecutarla, menos de una décima
LANGUAGE sql STABLE SET search_path = dipei, pg_temp SET jit = off AS $f$
WITH base AS MATERIALIZED (
	SELECT l.lote_id, COALESCE(l.lote_fecha_vencidos, hoy) AS fecha,
		COALESCE(l.lote_fecha_vencidos, hoy) - dipei.fn_remate_ajuste('remate_gracia_dias') AS mide, dipei.fn_remate_ajuste('remate_meses') AS meses, dipei.fn_remate_ajuste('remate_meses_referencia') AS referencia,
		-- Desde cuándo una renovación cuenta como «de este periodo»: el último remate confirmado o, si no hay, un mes
		COALESCE((SELECT max(a.fecha) FROM dipei.remate_acta a WHERE a.fk_negocio = negocioid), (COALESCE(l.lote_fecha_vencidos, hoy) - interval '1 month')::date) AS desde
	  FROM (SELECT 1) uno LEFT JOIN dipei.remate_lote l ON l.fk_negocio = negocioid AND l.lote_estado = 'A' AND l.fk_tipo_compra = 1
), contratos AS (
	SELECT c.*, b.lote_id, b.fecha, b.mide, b.desde, b.meses, b.referencia, d.decision, d.decision_motivo, d.decision_fecha_aplazamiento, d.fk_usuario AS decidio
	  FROM base b
	  JOIN LATERAL (
		SELECT v.* FROM dipei.compra v WHERE v.fk_negocio = negocioid AND v.fk_tipo_compra = 1 AND v.compra_estado AND v.fk_estado_compra IN (1, 8)
		UNION ALL
		SELECT v.* FROM dipei.remate_decision x JOIN dipei.compra v ON v.compra_id = x.fk_compra
		 WHERE x.fk_lote = b.lote_id AND x.activo AND NOT (v.compra_estado AND v.fk_estado_compra IN (1, 8))) c ON true
	  LEFT JOIN dipei.remate_decision d ON d.fk_lote = b.lote_id AND d.fk_compra = c.compra_id AND d.activo AND d.decision_origen IS DISTINCT FROM 'PRORROGA' -- el pago ya lo aparta con sus meses hábiles
), medidos AS (
	SELECT c.*, q.meses - (c.compra_fechaco + make_interval(months => q.meses) > c.mide)::integer AS transcurridos,
		-- Después de un abono, lo pagado por adelantado puede cubrir parte de un mes: ese mes no está completo sin pagar (WCD-FIX-061)
		ceil(c.compra_valpro / COALESCE(NULLIF(c.compra_valorico * c.compra_sobre, 0), 1) - 0.0001)::integer AS pagados,
		art.cuantos, art.meses_regla, pro.suma, pro.ultima, pro.otra_sede, abo.hay AS con_abono, hab.pendientes AS queda, hab.habiles, hab.habiles_hasta AS protegido,
		a.aplazamiento_id AS ap_id, a.motivo AS ap_motivo, a.texto AS ap_texto, a.fecha_compromiso AS ap_fecha, a.bloquea AS ap_bloquea, a.es_promesa AS ap_promesa, COALESCE(a.estado = 'PROPUESTO', false) AS ap_propuesto,
		(SELECT count(*) FROM dipei.remate_aplazamiento h WHERE h.fk_compra = c.compra_id AND h.estado NOT IN ('PROPUESTO', 'RECHAZADO') AND h.creado > COALESCE(pro.creada, '-infinity'))::integer AS seguidos,
		EXISTS (SELECT 1 FROM dipei.retiro r WHERE r.fk_compra = c.compra_id AND r.retiro_estado) AS retirado
	  FROM contratos c
	  CROSS JOIN LATERAL (SELECT ((date_part('year', c.mide) - date_part('year', c.compra_fechaco)) * 12 + date_part('month', c.mide) - date_part('month', c.compra_fechaco))::integer AS meses) q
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
	  -- Renovó estando en remate o para rematar: mientras tenga meses hábiles no es candidato (WCD-REQ-012)
	  LEFT JOIN LATERAL (
		SELECT u.* FROM (SELECT r.pendientes, r.habiles, r.habiles_hasta FROM dipei.remate_renovacion r WHERE r.fk_compra = c.compra_id AND r.anulada IS NULL ORDER BY r.fk_prorroga DESC LIMIT 1) u
		 WHERE u.habiles > 0 AND u.habiles_hasta > c.fecha) hab ON true
	  LEFT JOIN dipei.remate_aplazamiento a ON a.fk_compra = c.compra_id AND a.estado IN ('VIGENTE', 'PROPUESTO')
), regla AS (
	SELECT m.*, m.transcurridos - m.pagados AS sin_pagar, r.pide, m.mide - (m.compra_fechaco + make_interval(months => m.transcurridos))::date AS sueltos,
		-- Un festivo puede correr el vencimiento: mientras el cliente tenga plazo de pagar, no es candidato
		m.transcurridos - m.pagados >= r.pide AND m.compra_fecvenci <= m.mide AND m.protegido IS NULL AS cumple,
		-- Lo que no cuadra no se remata hasta corregirlo
		CASE
			WHEN COALESCE(m.cuantos, 0) = 0 THEN 'no tiene artículos registrados'
			WHEN m.compra_valorico <= 0 THEN 'el capital está en cero'
			WHEN m.compra_sobre <= 0 THEN 'la tasa está en cero'
			WHEN m.retirado THEN 'ya tiene un retiro registrado y sigue activo'
			WHEN NOT m.con_abono AND m.compra_valorico <> m.compra_valactual THEN 'el capital inicial y el actual son distintos y no hay abono registrado'
			WHEN NOT m.con_abono AND mod(m.compra_valpro, m.compra_valorico * m.compra_sobre) <> 0 THEN 'lo pagado no completa meses exactos'
			WHEN NOT m.con_abono AND m.compra_valpro <> COALESCE(m.suma, 0) THEN 'lo pagado en el contrato no coincide con sus renovaciones'
		END AS problema
	  FROM medidos m
	  CROSS JOIN LATERAL (SELECT COALESCE(m.meses_regla, m.meses) AS pide) r
), clasificados AS (
	SELECT r.*, CASE
			WHEN r.fk_estado_compra NOT IN (1, 8) OR NOT r.compra_estado THEN 'PROCESADO'
			WHEN r.ap_propuesto AND (r.cumple OR r.fk_estado_compra = 8) THEN 'POR_AUTORIZAR'
			WHEN r.ap_id IS NOT NULL AND r.ap_bloquea AND (r.cumple OR r.fk_estado_compra = 8) THEN 'POR_VERIFICAR'
			WHEN r.problema IS NOT NULL AND (r.cumple OR r.fk_estado_compra = 8) THEN 'INCONSISTENTE'
			WHEN NOT r.cumple AND r.otra_sede IS NOT NULL AND r.ultima >= r.desde THEN 'PAGO_OTRA_SEDE'
			WHEN NOT r.cumple AND (r.ultima >= r.desde OR r.protegido IS NOT NULL) THEN 'RENOVADO'
			WHEN NOT r.cumple AND r.compra_fecvenci >= hoy THEN 'VIGENTE'
			WHEN NOT r.cumple THEN 'EN_ESPERA'
			WHEN r.ap_id IS NOT NULL AND r.ap_fecha < hoy THEN CASE WHEN r.ap_promesa THEN 'PROMESA_VENCIDA' ELSE 'PLAZO_VENCIDO' END
			WHEN r.ap_id IS NOT NULL THEN 'APLAZADO'
			WHEN r.decision = 'APLAZAR' AND r.decision_fecha_aplazamiento < hoy THEN 'PLAZO_VENCIDO'
			WHEN r.decision = 'APLAZAR' THEN 'APLAZADO'
			WHEN r.decision = 'NO' THEN 'NO_REMATAR'
			WHEN r.lote_id IS NOT NULL AND r.fk_estado_compra = 1 THEN 'FUERA_DEL_LOTE'
			WHEN r.sin_pagar > r.referencia THEN 'ESPECIAL'
			WHEN r.sin_pagar = r.referencia THEN 'PRIORITARIO'
			WHEN r.sin_pagar = r.pide AND r.sueltos = 0 THEN 'DISPONIBLE'
			ELSE 'EN_CONSIDERACION' END AS caso
	  FROM regla r
)
SELECT k.compra_id, k.compra_compra, k.fk_persona,
	(CASE k.caso WHEN 'DISPONIBLE' THEN 'CANDIDATO' WHEN 'EN_CONSIDERACION' THEN 'CANDIDATO' WHEN 'PRIORITARIO' THEN 'CANDIDATO' WHEN 'ESPECIAL' THEN 'CANDIDATO' WHEN 'APLAZADO' THEN 'APLAZADO' WHEN 'NO_REMATAR' THEN 'APLAZADO' WHEN 'VIGENTE' THEN 'VIGENTE' WHEN 'EN_ESPERA' THEN 'VIGENTE'
		WHEN 'RENOVADO' THEN 'RENOVADO' WHEN 'PAGO_OTRA_SEDE' THEN 'RENOVADO' WHEN 'PROCESADO' THEN 'PROCESADO' ELSE 'REVISAR' END)::varchar,
	k.caso::varchar,
	left(CASE k.caso
		WHEN 'PROCESADO' THEN 'El contrato ya no está activo: se retiró, canceló o anuló después de preparar el remate.'
		WHEN 'POR_AUTORIZAR' THEN 'Se pidió aplazarlo (' || lower(k.ap_motivo) || CASE WHEN k.ap_fecha IS NOT NULL THEN ', hasta el ' || to_char(k.ap_fecha, 'DD/MM/YYYY') ELSE '' END || ') y falta que la gerencia lo autorice.'
		WHEN 'POR_VERIFICAR' THEN k.ap_motivo || '. ' || k.ap_texto || ' No se remata hasta que alguien lo verifique.'
		WHEN 'INCONSISTENTE' THEN 'Hay información que no cuadra: ' || k.problema || '. No se remata hasta corregirla.'
		WHEN 'PAGO_OTRA_SEDE' THEN 'Pagó en ' || k.otra_sede || ' el ' || to_char(k.ultima, 'DD/MM/YYYY') || '. El pago ya cuenta, aunque el dinero no haya llegado. No se remata.' || CASE WHEN k.protegido IS NULL THEN '' ELSE ' Queda debiendo ' || k.queda || CASE WHEN k.queda = 1 THEN ' mes' ELSE ' meses' END || ', con plazo hasta el ' || to_char(k.protegido, 'DD/MM/YYYY') || '.' END
		WHEN 'RENOVADO' THEN 'Renovó el ' || to_char(k.ultima, 'DD/MM/YYYY') || ' y ahora vence el ' || to_char(k.compra_fecvenci, 'DD/MM/YYYY') || '. No se remata.' || CASE WHEN k.protegido IS NULL THEN '' ELSE ' Queda debiendo ' || k.queda || CASE WHEN k.queda = 1 THEN ' mes' ELSE ' meses' END || ', con plazo hasta el ' || to_char(k.protegido, 'DD/MM/YYYY') || '.' END
		WHEN 'VIGENTE' THEN 'El contrato todavía no cumple el plazo establecido: vence el ' || to_char(k.compra_fecvenci, 'DD/MM/YYYY') || '.'
		WHEN 'EN_ESPERA' THEN 'El contrato todavía no cumple el plazo establecido. Venció el ' || to_char(k.compra_fecvenci, 'DD/MM/YYYY') || '. Lleva ' || GREATEST(k.sin_pagar, 0) || ' de los ' || k.pide || ' meses sin pagar que se piden para el remate.'
		WHEN 'PROMESA_VENCIDA' THEN 'Prometió para el ' || to_char(k.ap_fecha, 'DD/MM/YYYY') || ' (' || lower(k.ap_motivo) || ') y no ha pagado. Decida si se aplaza otra vez o se incluye.'
		WHEN 'PLAZO_VENCIDO' THEN 'El plazo del ' || to_char(COALESCE(k.ap_fecha, k.decision_fecha_aplazamiento), 'DD/MM/YYYY') || ' ya pasó (' || lower(COALESCE(k.ap_motivo, k.decision_motivo)) || '). Decida si se aplaza otra vez o se incluye.'
		WHEN 'APLAZADO' THEN COALESCE(k.ap_motivo || CASE WHEN k.ap_fecha IS NOT NULL THEN ' hasta el ' || to_char(k.ap_fecha, 'DD/MM/YYYY') ELSE '' END || '. ' || k.ap_texto,
			k.decision_motivo || CASE WHEN k.decision_fecha_aplazamiento IS NOT NULL THEN ' Hasta el ' || to_char(k.decision_fecha_aplazamiento, 'DD/MM/YYYY') || '.' ELSE '' END)
		WHEN 'NO_REMATAR' THEN 'Se decidió no rematarlo en este lote' || COALESCE(': ' || k.decision_motivo, '') || '.'
		WHEN 'FUERA_DEL_LOTE' THEN 'Ya es candidato, pero no entró cuando se preparó el remate. Pulse «Actualizar lista» para incluirlo.'
		ELSE 'Lleva ' || k.sin_pagar || ' meses' || CASE WHEN k.sueltos > 0 THEN ' y ' || k.sueltos || CASE WHEN k.sueltos = 1 THEN ' día' ELSE ' días' END ELSE '' END || ' sin pagar. Venció el ' || to_char(k.compra_fecvenci, 'DD/MM/YYYY') || '. '
			|| CASE k.caso WHEN 'ESPECIAL' THEN 'Pasó de los ' || k.referencia || ' meses: revíselo; para rematarlo se escribe la justificación.' WHEN 'PRIORITARIO' THEN 'Llegó a los ' || k.referencia || ' meses: necesita una decisión de la gerencia.'
				ELSE 'La gerencia decide si se remata o se aplaza.' END
			|| CASE WHEN k.ultima >= k.desde THEN ' OJO: el ' || to_char(k.ultima, 'DD/MM/YYYY') || ' hizo un pago, pero no alcanzó a ponerse al día.' ELSE '' END END, 400)::varchar,
	k.fk_estado_compra = 8 AND k.compra_estado, k.compra_valorico, GREATEST(k.sin_pagar, 0), k.pide, k.pagados, k.compra_fecvenci, GREATEST(hoy - k.compra_fecvenci, 0),
	k.ap_id, COALESCE(k.ap_fecha, CASE WHEN k.caso IN ('APLAZADO', 'PLAZO_VENCIDO') THEN k.decision_fecha_aplazamiento END), k.seguidos, k.otra_sede IS NOT NULL, COALESCE(k.ultima >= k.desde, false),
	k.sueltos, (k.compra_fechaco + make_interval(months => k.transcurridos + 1))::date, k.ap_propuesto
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
-- fechax = con qué fecha se revisan los vencimientos: hoy o una anterior.
CREATE OR REPLACE FUNCTION dipei.fn_remate_preparar(negocioid integer, usuarioid integer, hoy date, fechax date) RETURNS integer
LANGUAGE plpgsql SECURITY DEFINER SET search_path = dipei, pg_temp AS $f$
DECLARE
	lote integer;
	nuevos integer[];
BEGIN
	IF fechax IS NULL OR fechax > hoy OR fechax < hoy - 366 THEN
		RAISE EXCEPTION 'REMATE: el remate se prepara con la fecha de hoy o una anterior. Con una fecha futura solo se puede consultar';
	END IF;
	PERFORM pg_advisory_xact_lock(hashtext('remate'), negocioid);
	SELECT lote_id INTO lote FROM dipei.remate_lote WHERE fk_negocio = negocioid AND lote_estado = 'A' FOR UPDATE;
	IF lote IS NOT NULL AND NOT EXISTS (SELECT 1 FROM dipei.remate_lote l WHERE l.lote_id = lote AND l.fk_tipo_compra = 1) THEN
		RAISE EXCEPTION 'REMATE: hay un remate abierto de otro tipo de contrato en esta sucursal. Termínelo o cancélelo antes';
	END IF;
	nuevos = ARRAY(SELECT e.compra_id FROM dipei.fn_remate_evaluar(negocioid, CASE WHEN lote IS NULL THEN fechax ELSE hoy END) e WHERE NOT e.en_lote AND e.grupo IN ('CANDIDATO', 'APLAZADO', 'REVISAR')
	                AND NOT EXISTS (SELECT 1 FROM dipei.remate_decision d WHERE d.fk_lote = lote AND d.fk_compra = e.compra_id AND d.activo AND d.decision_origen IS DISTINCT FROM 'PRORROGA'));
	UPDATE dipei.remate_decision SET activo = false WHERE fk_lote = lote AND fk_compra = ANY (nuevos) AND activo AND decision_origen = 'PRORROGA';
	IF lote IS NULL THEN
		-- Igual que «Proceso de Remate»: lo que hubiera suelto en remate, de cualquier tipo, vuelve a vigente
		UPDATE dipei.compra SET fk_estado_compra = 1 WHERE fk_negocio = negocioid AND fk_estado_compra = 8;
		INSERT INTO dipei.fecha_retiro (fk_negocio, fk_tipo_compra, fecha_retiro) VALUES (negocioid, 1, fechax)
		ON CONFLICT (fk_negocio, fk_tipo_compra) DO UPDATE SET fecha_retiro = EXCLUDED.fecha_retiro;
	END IF;
	UPDATE dipei.compra SET fk_estado_compra = 8 WHERE compra.compra_id = ANY (nuevos) AND compra.fk_estado_compra = 1 AND compra.compra_estado;
	IF lote IS NULL THEN
		lote = dipei.fn_remate_lote_abrir(negocioid, 1, fechax, usuarioid);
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
-- Si lo registra la gerencia queda autorizado de una vez; si lo registra otra persona, queda PROPUESTO.
-- Con el motivo «Dar un mes adicional» y sin fecha, cada contrato queda hasta su siguiente mes contractual.
CREATE OR REPLACE FUNCTION dipei.fn_remate_aplazar(compras integer[], negocioid integer, usuarioid integer, hoy date, plantillax varchar, fechax date, observacionx varchar, sucursalx integer)
RETURNS TABLE (compra_id integer, numero integer, guardado boolean, mensaje varchar)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = dipei, pg_temp AS $f$
DECLARE
	p dipei.remate_plantilla%ROWTYPE;
	lote dipei.remate_lote%ROWTYPE;
	r record;
	hasta date;
	nuevo integer;
	alerta integer = dipei.fn_remate_ajuste('remate_aplazamientos_alerta');
	gerencia boolean = dipei.fn_remate_gerencia(usuarioid);
BEGIN
	observacionx = NULLIF(btrim(regexp_replace(COALESCE(observacionx, ''), '\s+', ' ', 'g')), '');
	SELECT * INTO p FROM dipei.remate_plantilla t WHERE t.codigo = plantillax;
	IF p.codigo IS NULL OR NOT p.activo THEN
		RAISE EXCEPTION 'REMATE: ese motivo ya no está disponible. Elija otro';
	ELSIF COALESCE(cardinality(compras), 0) = 0 THEN
		RAISE EXCEPTION 'REMATE: marque por lo menos un contrato';
	ELSIF cardinality(compras) > 1 AND NOT p.permite_varios THEN
		RAISE EXCEPTION 'REMATE: el motivo «%» se usa contrato por contrato', p.nombre;
	ELSIF p.pide_fecha AND fechax IS NULL AND p.plazo <> 'MES' THEN
		RAISE EXCEPTION 'REMATE: escriba hasta qué fecha se aplaza';
	ELSIF fechax < hoy THEN
		RAISE EXCEPTION 'REMATE: la fecha no puede ser anterior a hoy';
	ELSIF fechax > hoy + 366 THEN
		RAISE EXCEPTION 'REMATE: la fecha está a más de un año. Revísela';
	ELSIF p.pide_observacion AND COALESCE(length(observacionx), 0) < 5 THEN
		RAISE EXCEPTION 'REMATE: con el motivo «%» debe escribir la observación', p.nombre;
	ELSIF p.pide_sucursal AND (sucursalx IS NULL OR sucursalx = negocioid OR NOT EXISTS (SELECT 1 FROM dipei.negocio n WHERE n.negocio_id = sucursalx)) THEN
		RAISE EXCEPTION 'REMATE: elija la sucursal donde el cliente dice que pagó';
	END IF;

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
		ELSIF NOT gerencia AND r.aplazamiento_id IS NOT NULL AND NOT r.propuesto AND COALESCE(r.fecha_compromiso >= hoy, true) THEN
			mensaje = 'Ya tiene un aplazamiento autorizado. Solo la gerencia puede cambiarlo.';
		ELSE
			guardado = true;
			hasta = CASE WHEN p.pide_fecha THEN COALESCE(fechax, CASE WHEN r.siguiente_mes > hoy THEN r.siguiente_mes ELSE (hoy + interval '1 month')::date END) END;
			mensaje = CASE WHEN NOT gerencia THEN 'Registrado. Falta que la gerencia lo autorice.'
				WHEN alerta > 0 AND r.aplazamientos + 1 >= alerta THEN 'Es el aplazamiento seguido número ' || (r.aplazamientos + 1) || ' sin que el cliente pague.'
				WHEN r.aplazamiento_id IS NOT NULL THEN 'Reemplaza el aplazamiento que tenía.' ELSE '' END;
			UPDATE dipei.remate_aplazamiento a
			   SET estado = CASE WHEN a.es_promesa AND a.estado = 'VIGENTE' AND a.fecha_compromiso < hoy THEN 'INCUMPLIDO' ELSE 'REEMPLAZADO' END, cerrado = now(), fk_usuario_cierre = usuarioid,
			       resultado = CASE WHEN a.es_promesa AND a.estado = 'VIGENTE' AND a.fecha_compromiso < hoy THEN 'Llegó la fecha y no pagó. Se aplazó otra vez.' ELSE 'Se cambió por otro aplazamiento.' END
			 WHERE a.fk_compra = r.id AND a.estado IN ('VIGENTE', 'PROPUESTO');
			INSERT INTO dipei.remate_aplazamiento (fk_compra, fk_negocio, fk_lote, fk_plantilla, motivo, texto, observacion, fecha_compromiso, fk_negocio_informado, bloquea, es_promesa, fk_usuario, estado)
			VALUES (r.id, negocioid, lote.lote_id, p.codigo, p.nombre, left(COALESCE(NULLIF(replace(replace(p.texto, '{fecha}', COALESCE(to_char(hasta, 'DD/MM/YYYY'), '')), '{sucursal}', COALESCE(dipei.fn_sede_nombre(sucursalx), '')), ''), observacionx), 400),
				CASE WHEN p.texto <> '' THEN observacionx END, hasta, CASE WHEN p.pide_sucursal THEN sucursalx END, p.bloquea, p.clase = 'PROMESA', usuarioid, 'PROPUESTO') RETURNING aplazamiento_id INTO nuevo;
			IF gerencia THEN
				PERFORM dipei.fn_remate_autorizar(ARRAY[nuevo], negocioid, usuarioid, true, NULL);
			END IF;
		END IF;
		RETURN NEXT;
	END LOOP;
END;
$f$;

-- La gerencia autoriza o rechaza, con su propio usuario, lo que registró otra persona
CREATE OR REPLACE FUNCTION dipei.fn_remate_autorizar(ids integer[], negocioid integer, usuarioid integer, aprueba boolean, notax varchar) RETURNS integer
LANGUAGE plpgsql SECURITY DEFINER SET search_path = dipei, pg_temp AS $f$
DECLARE
	lote integer;
	quien varchar = (SELECT u.usuario_nombre FROM dipei.usuario u WHERE u.usuario_id = usuarioid);
	a record;
	hechos integer = 0;
BEGIN
	IF NOT dipei.fn_remate_gerencia(usuarioid) THEN
		RAISE EXCEPTION 'REMATE: solo la gerencia o un administrador autoriza aplazamientos';
	ELSIF NOT aprueba AND COALESCE(length(btrim(notax)), 0) < 5 THEN
		RAISE EXCEPTION 'REMATE: escriba por qué no se autoriza';
	END IF;
	SELECT l.lote_id INTO lote FROM dipei.remate_lote l WHERE l.fk_negocio = negocioid AND l.lote_estado = 'A' AND l.fk_tipo_compra = 1 FOR UPDATE;
	FOR a IN SELECT x.*, c.fk_estado_compra FROM dipei.remate_aplazamiento x JOIN dipei.compra c ON c.compra_id = x.fk_compra
	          WHERE x.aplazamiento_id = ANY (ids) AND x.fk_negocio = negocioid AND x.estado = 'PROPUESTO' ORDER BY x.aplazamiento_id FOR UPDATE OF x LOOP
		IF aprueba THEN
			UPDATE dipei.remate_aplazamiento x SET estado = 'VIGENTE', fk_usuario_autoriza = usuarioid, autorizado = now(), texto = left(replace(x.texto, '{responsable}', quien), 400) WHERE x.aplazamiento_id = a.aplazamiento_id;
			IF lote IS NOT NULL AND a.fk_estado_compra = 8 THEN
				-- La misma decisión que muestran Retirar Vencidos, la hoja de decisiones y el historial de siempre
				PERFORM dipei.fn_remate_decidir(lote, ARRAY[a.fk_compra], 'APLAZAR', left(concat_ws(' — ', a.motivo, replace(a.texto, '{responsable}', quien), a.observacion), 300)::varchar, a.fecha_compromiso, usuarioid, negocioid);
			END IF;
		ELSE
			UPDATE dipei.remate_aplazamiento x SET estado = 'RECHAZADO', resultado = left('No se autorizó: ' || btrim(notax), 300), cerrado = now(), fk_usuario_cierre = usuarioid WHERE x.aplazamiento_id = a.aplazamiento_id;
		END IF;
		hechos = hechos + 1;
	END LOOP;
	IF hechos = 0 THEN
		RAISE EXCEPTION 'REMATE: esos aplazamientos ya se resolvieron. Actualice la pantalla';
	END IF;
	RETURN hechos;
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
	IF NOT dipei.fn_remate_gerencia(usuarioid) THEN
		RAISE EXCEPTION 'REMATE: solo la gerencia o un administrador quita un aplazamiento';
	ELSIF a.aplazamiento_id IS NULL OR a.estado <> 'VIGENTE' THEN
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
	ELSIF NOT dipei.fn_remate_gerencia(usuarioid) THEN
		RAISE EXCEPTION 'REMATE: solo la gerencia o un administrador incluye un contrato aplazado';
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
-- 6. Confirmar: solo los contratos elegidos, cada uno con todos sus artículos. Todo o nada, y una sola vez por lote.
--    Los candidatos que no se eligieron vuelven a vigente y salen de nuevo la próxima vez.
-- ---------------------------------------------------------------------------------------------------------------------
CREATE OR REPLACE FUNCTION dipei.fn_remate_confirmar(loteid integer, negocioid integer, usuarioid integer, hoy date, elegidos integer[], huellax varchar, observacionx varchar) RETURNS integer
LANGUAGE plpgsql SECURITY DEFINER SET search_path = dipei, pg_temp AS $f$
DECLARE
	lote dipei.remate_lote%ROWTYPE;
	acta integer;
	listos integer[];
	en_remate integer;
	retirados integer;
	desde_retiro integer;
	r record;
	control record;
BEGIN
	SELECT * INTO lote FROM dipei.remate_lote l WHERE l.lote_id = loteid AND l.fk_negocio = negocioid FOR UPDATE;
	IF NOT dipei.fn_remate_gerencia(usuarioid) THEN
		RAISE EXCEPTION 'REMATE: solo la gerencia o un administrador confirma el remate';
	ELSIF lote.lote_id IS NULL OR lote.fk_tipo_compra <> 1 THEN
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
	SELECT 0, e.compra_id, e.codigo, CASE WHEN e.grupo = 'CANDIDATO' AND e.en_lote AND e.compra_id = ANY (elegidos) THEN 'REMATADO' ELSE e.grupo END, e.explicacion, e.capital, e.fk_persona FROM dipei.fn_remate_evaluar(negocioid, hoy) e
	 WHERE e.en_lote OR e.grupo NOT IN ('VIGENTE');
	listos = ARRAY(SELECT f.fk_compra FROM remate_foto f WHERE f.grupo = 'REMATADO' ORDER BY 1);
	IF cardinality(listos) = 0 THEN
		RAISE EXCEPTION 'REMATE: marque los contratos que se van a rematar';
	ELSIF cardinality(listos) <> (SELECT count(DISTINCT x) FROM unnest(elegidos) x) THEN
		RAISE EXCEPTION 'REMATE: alguno de los contratos marcados ya no se puede rematar. Revise el resumen nuevo antes de confirmar';
	ELSIF COALESCE(length(btrim(observacionx)), 0) < 5 AND EXISTS (SELECT 1 FROM remate_foto f WHERE f.grupo = 'REMATADO' AND f.codigo = 'ESPECIAL') THEN
		RAISE EXCEPTION 'REMATE: hay contratos con más de % meses sin pagar. Escriba la justificación', dipei.fn_remate_ajuste('remate_meses_referencia');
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
	  FROM dipei.retiro t WHERE t.retiro_id > desde_retiro AND t.fk_negocio = negocioid AND t.retiro_tipo = 'R' AND t.fk_compra = f.fk_compra AND f.grupo = 'REMATADO';
	SELECT count(*) AS n, count(f.fk_retiro) AS con_retiro, COALESCE(sum(f.capital), 0) AS capital, COALESCE(sum(f.sobrecosto), 0) AS sobre, count(DISTINCT f.fk_persona) AS clientes,
	       (SELECT count(*) FROM dipei.deco d WHERE d.fk_compra = ANY (listos) AND d.deco_estado) AS articulos,
	       (SELECT COALESCE(sum(x.caja_ingreso), 0) FROM dipei.caja x JOIN remate_foto g ON g.fk_retiro = x.fk_numero AND x.fk_caja_tipo = 22 AND x.fk_negocio = negocioid) AS caja
	  INTO control FROM remate_foto f WHERE f.grupo = 'REMATADO';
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
	-- Todos los artículos del contrato quedan en remate, o no queda ninguno
	INSERT INTO dipei.remate_articulo (fk_deco, fk_acta, fk_compra, valor) SELECT d.deco_id, acta, d.fk_compra, d.deco_valor FROM dipei.deco d WHERE d.fk_compra = ANY (listos) AND d.deco_estado
	-- Contrato cuyo retiro se anuló y se remata otra vez (WCD-FIX-034): el artículo pasa al acta nueva, salvo que ya esté comprado
	ON CONFLICT (fk_deco) DO UPDATE SET fk_acta = EXCLUDED.fk_acta, valor = EXCLUDED.valor, fk_compra_nueva = NULL, precio = NULL, fk_usuario = NULL, comprado = NULL
	 WHERE NOT EXISTS (SELECT 1 FROM dipei.compra n WHERE n.compra_id = remate_articulo.fk_compra_nueva AND n.compra_estado);
	GET DIAGNOSTICS en_remate = ROW_COUNT;
	IF en_remate <> control.articulos THEN
		RAISE EXCEPTION 'REMATE: estos artículos ya se compraron en un remate anterior que después se anuló: %. Anule primero esa compra. No se registró ningún cambio',
			(SELECT string_agg('«' || btrim(d.deco_descrip) || '» del contrato ' || c.compra_compra, ', ' ORDER BY d.deco_id) FROM dipei.remate_articulo q JOIN dipei.deco d ON d.deco_id = q.fk_deco
			   JOIN dipei.compra c ON c.compra_id = q.fk_compra WHERE q.fk_compra = ANY (listos) AND q.fk_acta <> acta);
	END IF;
	UPDATE dipei.remate_sede s SET proxima_fecha = hoy + s.cada_dias, actualizado = now() WHERE s.fk_negocio = negocioid AND s.proxima_fecha <= hoy;
	RETURN acta;
END;
$f$;

-- Compra de almacén con que ya se ingresó un contrato rematado, o NULL. fk_compra_origen guarda el NÚMERO del contrato, no su id.
CREATE OR REPLACE FUNCTION dipei.fn_remate_ingresado(negocioid integer, numerox integer, desde date) RETURNS integer LANGUAGE sql STABLE SET search_path = dipei, pg_temp AS $f$
	SELECT c.compra_id FROM dipei.compra c WHERE c.fk_negocio = negocioid AND c.fk_compra_origen = numerox AND c.fk_tipo_compra IN (2, 5) AND c.compra_tipo = 'R' AND c.compra_estado AND c.compra_fechaco >= desde
	 ORDER BY c.compra_id LIMIT 1;
$f$;

-- Artículos rematados con acta y en qué va cada uno. Si alguien compró el contrato por «Compras Vencidas Almacén», la base no sabe
-- cuáles artículos entraron: con un solo artículo es ese; con varios queda REVISAR y no se deja comprar otra vez a ciegas.
CREATE OR REPLACE FUNCTION dipei.fn_remate_articulos(negocioid integer)
RETURNS TABLE (deco integer, acta integer, compra integer, origen integer, valor numeric, estado varchar, compra_nueva integer, precio numeric)
LANGUAGE sql STABLE SET search_path = dipei, pg_temp AS $f$
	SELECT q.fk_deco, q.fk_acta, q.fk_compra, c.compra_compra, q.valor,
		(CASE WHEN NOT r.retiro_estado THEN 'ANULADO' WHEN n.compra_id IS NOT NULL THEN 'COMPRADO' WHEN v.otra IS NULL THEN 'EN_REMATE' WHEN count(*) OVER (PARTITION BY q.fk_compra) = 1 THEN 'COMPRADO' ELSE 'REVISAR' END)::varchar,
		COALESCE(n.compra_id, v.otra), COALESCE(CASE WHEN n.compra_id IS NOT NULL THEN q.precio END, (SELECT x.compra_valsal FROM dipei.compra x WHERE x.compra_id = v.otra))
	  FROM dipei.remate_articulo q
	  JOIN dipei.remate_acta a ON a.acta_id = q.fk_acta AND a.fk_negocio = negocioid
	  JOIN dipei.compra c ON c.compra_id = q.fk_compra
	  JOIN dipei.remate_acta_detalle d ON d.fk_acta = q.fk_acta AND d.fk_compra = q.fk_compra
	  JOIN dipei.retiro r ON r.retiro_id = d.fk_retiro
	  LEFT JOIN dipei.compra n ON n.compra_id = q.fk_compra_nueva AND n.compra_estado -- si anulan la compra, el artículo vuelve a estar pendiente
	  LEFT JOIN LATERAL (SELECT min(x.compra_id) AS otra FROM dipei.compra x WHERE x.fk_negocio = negocioid AND x.fk_compra_origen = c.compra_compra AND x.fk_tipo_compra IN (2, 5) AND x.compra_tipo = 'R'
		AND x.compra_estado AND x.compra_fechaco >= a.fecha AND NOT EXISTS (SELECT 1 FROM dipei.remate_articulo y WHERE y.fk_compra_nueva = x.compra_id)) v ON true
$f$;

-- Compra de artículos rematados: la misma operación de «Compras Vencidas Almacén» (compra tipo 2, caja 6), sin volver a digitar el
-- contrato, el artículo ni el costo. juntos = una compra por contrato con los artículos marcados; si no, una por artículo.
CREATE OR REPLACE FUNCTION dipei.fn_remate_comprar(negocioid integer, usuarioid integer, hoy date, decos integer[], precios numeric[], juntos boolean) RETURNS integer[]
LANGUAGE plpgsql SECURITY DEFINER SET search_path = dipei, pg_temp AS $f$
DECLARE
	r record;
	numerox integer;
	nueva integer;
	hechas integer[] = '{}';
BEGIN
	IF COALESCE(cardinality(decos), 0) = 0 OR cardinality(decos) <> COALESCE(cardinality(precios), 0) THEN
		RAISE EXCEPTION 'REMATE: marque los artículos y escriba el precio de venta de cada uno';
	ELSIF cardinality(decos) <> (SELECT count(DISTINCT x) FROM unnest(decos) x) THEN
		RAISE EXCEPTION 'REMATE: hay un artículo repetido en la compra';
	END IF;
	PERFORM dipei.fn_consecutivo_esperar(negocioid);
	PERFORM 1 FROM dipei.remate_articulo q WHERE q.fk_deco = ANY (decos) ORDER BY q.fk_deco FOR UPDATE;
	FOR r IN SELECT p.id, p.precio, x.estado, x.origen, btrim(d.deco_descrip) AS articulo FROM unnest(decos, precios) AS p (id, precio) LEFT JOIN dipei.fn_remate_articulos(negocioid) x ON x.deco = p.id LEFT JOIN dipei.deco d ON d.deco_id = p.id LOOP
		IF r.estado IS NULL OR r.estado = 'ANULADO' THEN
			RAISE EXCEPTION 'REMATE: ese artículo no está en remate en esta sucursal';
		ELSIF r.estado = 'COMPRADO' THEN
			RAISE EXCEPTION 'REMATE: el artículo «%» del contrato % ya se compró. No se registró ningún cambio', r.articulo, r.origen;
		ELSIF r.estado = 'REVISAR' THEN
			RAISE EXCEPTION 'REMATE: el contrato % ya tiene una compra hecha en Compras Vencidas Almacén. Revise cuáles artículos entraron', r.origen;
		ELSIF r.precio IS NULL OR r.precio <= 0 THEN
			RAISE EXCEPTION 'REMATE: escriba el precio de venta de «%»', r.articulo;
		END IF;
	END LOOP;
	FOR r IN SELECT x.compra, x.origen, array_agg(p.id ORDER BY p.id) AS ids, sum(x.valor) AS costo, sum(p.precio) AS precio
	           FROM unnest(decos, precios) AS p (id, precio) JOIN dipei.fn_remate_articulos(negocioid) x ON x.deco = p.id
	          GROUP BY x.compra, x.origen, CASE WHEN juntos THEN 0 ELSE p.id END ORDER BY x.origen, min(p.id) LOOP
		numerox = (SELECT COALESCE(max(c.compra_compra), 0) + 1 FROM dipei.compra c WHERE c.fk_negocio = negocioid AND c.fk_tipo_compra = 2);
		nueva = dipei.fn_compra_nueva((SELECT n.fk_persona FROM dipei.negocio n WHERE n.negocio_id = negocioid), negocioid, usuarioid, (SELECT c.fk_avaluador FROM dipei.compra c WHERE c.compra_id = r.compra),
			numerox, 2, hoy, 0, r.costo, 0, NULL, '', 3, (SELECT COALESCE(max(x.compra_id), -999) FROM dipei.compra x WHERE x.compra_id = r.origen), true, r.precio);
		INSERT INTO dipei.deco (deco_conse, fk_compra, fk_subgrupo, deco_descrip, deco_peso, deco_peso_oro, deco_valor, deco_valminven, deco_estado, deco_valor_min_admin)
		SELECT row_number() OVER (ORDER BY d.deco_conse), nueva, d.fk_subgrupo, d.deco_descrip, d.deco_peso, d.deco_peso_oro, d.deco_valor, d.deco_valor, true, d.deco_valor FROM dipei.deco d WHERE d.deco_id = ANY (r.ids);
		UPDATE dipei.remate_articulo q SET fk_compra_nueva = nueva, fk_usuario = usuarioid, comprado = now(), precio = p.precio
		  FROM unnest(decos, precios) AS p (id, precio) WHERE q.fk_deco = p.id AND q.fk_deco = ANY (r.ids);
		hechas = hechas || nueva;
	END LOOP;
	RETURN hechas;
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
			UPDATE dipei.remate_aplazamiento a SET estado = CASE WHEN a.fk_usuario_autoriza IS NULL THEN 'PROPUESTO' ELSE 'VIGENTE' END, resultado = NULL, cerrado = NULL, fk_usuario_cierre = NULL, fk_prorroga = NULL
			 WHERE a.fk_prorroga = NEW.prorroga_id AND a.estado = 'CUMPLIDO'
			   AND NOT EXISTS (SELECT 1 FROM dipei.remate_aplazamiento v WHERE v.fk_compra = NEW.fk_compra AND v.estado IN ('VIGENTE', 'PROPUESTO'));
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
	 WHERE a.fk_compra = NEW.fk_compra AND a.estado IN ('VIGENTE', 'PROPUESTO');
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
	IF EXISTS (SELECT 1 FROM dipei.remate_aplazamiento a WHERE a.fk_compra = NEW.fk_compra AND a.estado IN ('VIGENTE', 'PROPUESTO')) THEN
		RAISE EXCEPTION 'REMATE: el contrato % tiene un aplazamiento sin cerrar. Ciérrelo en el Centro de Remates antes de rematarlo', NEW.retiro_compra;
	ELSIF dipei.fn_remate_habiles_hasta(NEW.fk_compra, NEW.retiro_fecha) IS NOT NULL THEN
		RAISE EXCEPTION 'REMATE: el contrato % renovó y salió de remate. Tiene plazo hasta el %', NEW.retiro_compra, to_char(dipei.fn_remate_habiles_hasta(NEW.fk_compra, NEW.retiro_fecha), 'DD/MM/YYYY');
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

-- WCD-REQ-012 · La renovación saca el contrato de remate. fn_prorroga_nueva ya lo devuelve a vigente; aquí, dentro del mismo pago, queda
-- la foto de los meses, que es lo que impide que la siguiente lista lo vuelva a incluir. Si el pago falla, no queda nada.
CREATE OR REPLACE FUNCTION dipei.fn_remate_renovacion_guardar() RETURNS trigger LANGUAGE plpgsql SECURITY DEFINER SET search_path = dipei, pg_temp AS $f$
BEGIN
	-- El contrato todavía no tiene sumado este pago: se ve como estaba antes
	INSERT INTO dipei.remate_renovacion (fk_prorroga, fk_compra, fecha, estado_antes, estado_despues, sale, fk_lote, debidos, pagados, pendientes, habiles, habiles_hasta, remate_desde)
	SELECT NEW.prorroga_id, NEW.fk_compra, NEW.prorroga_fecha, m.estado_antes, m.estado_despues, m.sale_remate,
		(SELECT o.lote_id FROM dipei.compra c JOIN dipei.remate_lote o ON o.fk_negocio = c.fk_negocio AND o.fk_tipo_compra = c.fk_tipo_compra AND o.lote_estado = 'A' WHERE c.compra_id = NEW.fk_compra AND c.fk_estado_compra = 8),
		m.debidos, m.pagados, m.pendientes, m.habiles, m.habiles_hasta, m.remate_desde
	  FROM dipei.fn_contrato_meses(NEW.fk_compra, NEW.prorroga_fecha, NEW.prorroga_meses) m
	ON CONFLICT (fk_prorroga) DO NOTHING;
	RETURN NULL;
END;
$f$;
DROP TRIGGER IF EXISTS tr_remate_a_renovacion ON dipei.prorroga; -- la «a» la hace correr antes de cerrar el aplazamiento
CREATE TRIGGER tr_remate_a_renovacion AFTER INSERT ON dipei.prorroga FOR EACH ROW WHEN (NEW.prorroga_activa) EXECUTE FUNCTION dipei.fn_remate_renovacion_guardar();

-- Anular esa renovación: se van los meses hábiles. Vuelve al remate de donde salió solo si sigue abierto y no hay otra renovación después;
-- si no, la siguiente lista lo evalúa con lo que deba.
CREATE OR REPLACE FUNCTION dipei.fn_remate_renovacion_anular() RETURNS trigger LANGUAGE plpgsql SECURITY DEFINER SET search_path = dipei, pg_temp AS $f$
DECLARE
	r dipei.remate_renovacion;
BEGIN
	UPDATE dipei.remate_renovacion SET anulada = now() WHERE fk_prorroga = NEW.prorroga_id AND anulada IS NULL RETURNING * INTO r;
	IF r.fk_lote IS NOT NULL AND EXISTS (SELECT 1 FROM dipei.remate_lote o WHERE o.lote_id = r.fk_lote AND o.lote_estado = 'A')
	   AND NOT EXISTS (SELECT 1 FROM dipei.prorroga p WHERE p.fk_compra = NEW.fk_compra AND p.prorroga_activa AND p.prorroga_id > NEW.prorroga_id) THEN
		UPDATE dipei.remate_decision SET activo = false WHERE fk_lote = r.fk_lote AND fk_compra = NEW.fk_compra AND activo AND decision_origen = 'PRORROGA';
		UPDATE dipei.compra SET fk_estado_compra = 8 WHERE compra_id = NEW.fk_compra AND fk_estado_compra = 1 AND compra_estado;
	END IF;
	RETURN NULL;
END;
$f$;
DROP TRIGGER IF EXISTS tr_remate_a_renovacion_anular ON dipei.prorroga;
CREATE TRIGGER tr_remate_a_renovacion_anular AFTER UPDATE OF prorroga_activa ON dipei.prorroga FOR EACH ROW WHEN (OLD.prorroga_activa AND NOT NEW.prorroga_activa) EXECUTE FUNCTION dipei.fn_remate_renovacion_anular();

-- Con el contrato ya retirado o rematado, o con otra renovación hecha contando con esta, anularla dejaría cuentas que no cuadran:
-- primero se anula lo que vino después
CREATE OR REPLACE FUNCTION dipei.fn_remate_renovacion_proteger() RETURNS trigger LANGUAGE plpgsql SECURITY DEFINER SET search_path = dipei, pg_temp AS $f$
BEGIN
	IF EXISTS (SELECT 1 FROM dipei.retiro t WHERE t.fk_compra = NEW.fk_compra AND t.retiro_estado) THEN
		RAISE EXCEPTION 'DL: El contrato ya se retiró o se remató después de esta renovación. Anule primero ese retiro. No se anuló nada.' USING ERRCODE = 'P0001';
	ELSIF EXISTS (SELECT 1 FROM dipei.remate_renovacion r WHERE r.fk_compra = NEW.fk_compra AND r.fk_prorroga > NEW.prorroga_id AND r.anulada IS NULL AND r.habiles IS NOT NULL) THEN
		RAISE EXCEPTION 'DL: Hay otra renovación más nueva y sus meses hábiles dependen de esta. Anule primero la más nueva. No se anuló nada.' USING ERRCODE = 'P0001';
	END IF;
	RETURN NEW;
END;
$f$;
DROP TRIGGER IF EXISTS tr_remate_renovacion_proteger ON dipei.prorroga;
CREATE TRIGGER tr_remate_renovacion_proteger BEFORE UPDATE OF prorroga_activa ON dipei.prorroga FOR EACH ROW WHEN (OLD.prorroga_activa AND NOT NEW.prorroga_activa) EXECUTE FUNCTION dipei.fn_remate_renovacion_proteger();

-- WCD-FIX-040 · Con un artículo ya comprado para el almacén, anular el remate dejaría el contrato vigente sin su prenda (o con ella vendida):
-- primero se anula esa compra. Vale para Anular en los dos programas.
CREATE OR REPLACE FUNCTION dipei.fn_remate_retiro_proteger() RETURNS trigger LANGUAGE plpgsql SECURITY DEFINER SET search_path = dipei, pg_temp AS $f$
DECLARE
	comprados text;
BEGIN
	SELECT string_agg('«' || btrim(d.deco_descrip) || '» (código ' || n.compra_compra || ')', ', ' ORDER BY d.deco_id) INTO comprados
	  FROM dipei.remate_articulo q JOIN dipei.compra n ON n.compra_id = q.fk_compra_nueva AND n.compra_estado JOIN dipei.deco d ON d.deco_id = q.fk_deco
	 WHERE q.fk_compra = NEW.fk_compra AND EXISTS (SELECT 1 FROM dipei.remate_acta_detalle x WHERE x.fk_acta = q.fk_acta AND x.fk_retiro = NEW.retiro_id);
	IF comprados IS NULL THEN -- o el contrato completo, por la pantalla Compras Vencidas Almacén
		SELECT 'el contrato (código ' || n.compra_compra || ')' INTO comprados
		  FROM dipei.remate_acta_detalle x JOIN dipei.remate_acta a ON a.acta_id = x.fk_acta JOIN dipei.compra c ON c.compra_id = x.fk_compra
		  JOIN dipei.compra n ON n.compra_id = dipei.fn_remate_ingresado(a.fk_negocio, c.compra_compra, a.fecha)
		 WHERE x.fk_retiro = NEW.retiro_id LIMIT 1;
	END IF;
	IF comprados IS NOT NULL THEN
		RAISE EXCEPTION 'DL: De este remate ya se compró para el almacén: %. Anule primero esa compra. No se anuló nada.', comprados USING ERRCODE = 'P0001';
	END IF;
	RETURN NEW;
END;
$f$;
DROP TRIGGER IF EXISTS tr_remate_retiro_proteger ON dipei.retiro;
CREATE TRIGGER tr_remate_retiro_proteger BEFORE UPDATE OF retiro_estado ON dipei.retiro FOR EACH ROW WHEN (OLD.retiro_estado AND NOT NEW.retiro_estado) EXECUTE FUNCTION dipei.fn_remate_retiro_proteger();

-- Ninguna pantalla, vieja o nueva, vuelve a poner en remate un contrato con meses hábiles
CREATE OR REPLACE FUNCTION dipei.fn_remate_proteger_habiles() RETURNS trigger LANGUAGE plpgsql SECURITY DEFINER SET search_path = dipei, pg_temp AS $f$
BEGIN
	IF dipei.fn_remate_habiles_hasta(NEW.compra_id, (now() AT TIME ZONE 'America/Bogota')::date) IS NOT NULL THEN
		NEW.fk_estado_compra = OLD.fk_estado_compra;
	END IF;
	RETURN NEW;
END;
$f$;
DROP TRIGGER IF EXISTS tr_remate_proteger_habiles ON dipei.compra;
CREATE TRIGGER tr_remate_proteger_habiles BEFORE UPDATE OF fk_estado_compra ON dipei.compra FOR EACH ROW WHEN (OLD.fk_estado_compra = 1 AND NEW.fk_estado_compra = 8) EXECUTE FUNCTION dipei.fn_remate_proteger_habiles();

-- Y las listas de vencidos de siempre (los dos programas usan esta función) tampoco los muestran
DO $$
DECLARE
	f text = pg_get_functiondef('dipei.fn_compras_vencidas(date,integer,integer,integer,integer,integer,integer,date,boolean)'::regprocedure);
	ancla text = 'AND compra_fecvenci < fechaCorte';
BEGIN
	IF position('fn_remate_habiles_hasta' IN f) = 0 THEN
		IF position(ancla IN f) = 0 THEN
			RAISE EXCEPTION 'dipei.fn_compras_vencidas no es la esperada: revise antes de seguir';
		END IF;
		EXECUTE replace(f, ancla, ancla || ' AND dipei.fn_remate_habiles_hasta(compra_id, fechaReal) IS NULL');
	END IF;
END
$$;

-- Los que ya habían renovado debiendo cuatro meses o más, antes de esta regla: se calcula su última renovación, sin tocar el contrato
INSERT INTO dipei.remate_renovacion (fk_prorroga, fk_compra, fecha, estado_antes, estado_despues, sale, debidos, pagados, pendientes, habiles, habiles_hasta, reconstruida, creado)
SELECT q.prorroga_id, q.compra_id, q.prorroga_fecha, 'CANDIDATO', CASE WHEN q.queda = 0 THEN 'AL_DIA' ELSE 'DESBLOQUEADO' END, true, q.queda + q.prorroga_meses, q.prorroga_meses, q.queda, q.queda, dipei.fn_remate_plazo(q.compra_fechaco, q.prorroga_fecha, q.queda), true, q.prorroga_fecha_creacion
  FROM (SELECT c.compra_id, c.compra_fechaco, p.*, GREATEST(0, ceil(l.meses - l.pagado / l.valor_mes - 0.0001))::integer AS queda
	  FROM dipei.compra c
	  JOIN LATERAL (SELECT x.prorroga_id, x.prorroga_fecha, x.prorroga_meses, x.prorroga_fecha_creacion FROM dipei.prorroga x WHERE x.fk_compra = c.compra_id AND x.prorroga_activa ORDER BY x.prorroga_id DESC LIMIT 1) p ON true
	  CROSS JOIN LATERAL dipei.fn_compra_liquidacion(c.compra_id, p.prorroga_fecha) l
	 WHERE c.compra_estado AND c.fk_estado_compra IN (1, 8) AND c.fk_tipo_compra = 1 AND l.valor_mes > 0 AND p.prorroga_meses > 0
	   AND dipei.fn_remate_cumplidos(c.compra_fechaco, p.prorroga_fecha) - round(l.pagado / l.valor_mes) + p.prorroga_meses >= dipei.fn_remate_ajuste('remate_meses')) q
ON CONFLICT (fk_prorroga) DO NOTHING;

-- ---------------------------------------------------------------------------------------------------------------------
-- 9. Menú y permisos, según el cuadro de dirección del 28-dic-2026: la cajera consulta, prepara, marca y registra aplazamientos;
--    la gerencia (perfiles no cajeros que hoy retiran vencidos, y ADMINISTRADOR) además autoriza y confirma. Consulta solo mira.
--    Las pantallas de siempre conservan sus permisos.
-- ---------------------------------------------------------------------------------------------------------------------
INSERT INTO dipei.menu (menu_id, menu_id_padre, menu_orden, menu_nombre, menu_referencia, menu_icono, menu_estado, menu_nivel, menu_nombre_largo, menu_link) VALUES
	(159, 1, 8, 'Remates', 'remates', 'fa fa-gavel', true, 1, 'Remates', false),
	(160, 159, 1, 'Preparar Remate', 'centro_remates', 'fa fa-list-check', true, 2, 'Centro de Remates: revisar, aplazar y confirmar', true),
	(161, 159, 2, 'Aplazamientos', 'remates_aplazamientos', 'fa fa-calendar-plus', true, 2, 'Aplazamientos del remate', true),
	(162, 159, 3, 'Promesas de Pago', 'remates_promesas', 'fa fa-handshake', true, 2, 'Promesas de pago de los clientes', true),
	(163, 159, 4, 'Pendientes de Revisión', 'remates_pendientes', 'fa fa-triangle-exclamation', true, 2, 'Contratos que necesitan revisión antes del remate', true),
	(164, 159, 5, 'Artículos Rematados', 'remates_articulos', 'fa fa-box-open', true, 2, 'Artículos rematados y su compra posterior', true),
	(165, 159, 6, 'Historial', 'remates_historial', 'fa fa-clock-rotate-left', true, 2, 'Historial de remates', true),
	(166, 159, 7, 'Informes y Actas', 'remates_informes', 'fa fa-chart-column', true, 2, 'Informes, gráficas y actas del remate', true),
	(167, 159, 8, 'Configuración', 'remates_configuracion', 'fa fa-gear', true, 2, 'Motivos, fechas y reglas del remate', true),
	(168, 159, 9, 'Confirmar Remate', 'centro_remates_confirmar', 'fa fa-check', false, 2, 'Gerencia: autorizar aplazamientos y confirmar remate', false),
	(169, 159, 10, 'Aplazar Varios', 'centro_remates_varios', 'fa fa-list', false, 2, 'Permiso para aplazar varios contratos a la vez', false),
	(170, 159, 11, 'Comprar Rematados', 'remates_comprar', 'fa fa-cart-arrow-down', false, 2, 'Permiso para comprar los artículos rematados', false)
ON CONFLICT (menu_id) DO UPDATE SET menu_nombre = EXCLUDED.menu_nombre, menu_referencia = EXCLUDED.menu_referencia, menu_icono = EXCLUDED.menu_icono, menu_nombre_largo = EXCLUDED.menu_nombre_largo,
	menu_estado = EXCLUDED.menu_estado, menu_id_padre = EXCLUDED.menu_id_padre, menu_orden = EXCLUDED.menu_orden;
SELECT setval('dipei.menu_id_seq', GREATEST((SELECT max(menu_id) FROM dipei.menu), (SELECT last_value FROM dipei.menu_id_seq)));

CREATE OR REPLACE FUNCTION pg_temp.dar_permiso(perfiles integer[], pos integer) RETURNS void LANGUAGE sql AS $f$
	UPDATE dipei.perfil
	   SET perfil_control = overlay(rpad(perfil_control, GREATEST(length(perfil_control), pos), '0') PLACING '1' FROM pos FOR 1)
	 WHERE perfil_id = ANY (perfiles)
	   AND substr(rpad(perfil_control, pos, '0'), pos, 1) <> '1';
$f$;
SELECT pg_temp.dar_permiso(ARRAY(SELECT perfil_id FROM dipei.perfil WHERE '1' IN (substr(perfil_control, 38, 1), substr(perfil_control, 66, 1))), p) FROM unnest(ARRAY[159, 164, 165, 166]) p;
SELECT pg_temp.dar_permiso(ARRAY(SELECT perfil_id FROM dipei.perfil WHERE substr(perfil_control, 38, 1) = '1' OR perfil_nombre IN ('ADMINISTRADOR', 'CAJERO')), p) FROM unnest(ARRAY[159, 160, 161, 162, 163, 164, 165, 169]) p;
SELECT pg_temp.dar_permiso(ARRAY(SELECT perfil_id FROM dipei.perfil WHERE (substr(perfil_control, 38, 1) = '1' OR perfil_nombre = 'ADMINISTRADOR') AND perfil_nombre NOT LIKE 'CAJERO%'), 168);
SELECT pg_temp.dar_permiso(ARRAY(SELECT perfil_id FROM dipei.perfil WHERE perfil_nombre = 'ADMINISTRADOR'), 170);
SELECT pg_temp.dar_permiso(ARRAY(SELECT perfil_id FROM dipei.perfil WHERE substr(perfil_control, 129, 1) = '1'), p) FROM unnest(ARRAY[159, 167]) p;

DO $$
DECLARE
	r record;
	f text;
	tablas text = 'dipei.remate_plantilla, dipei.remate_aplazamiento, dipei.remate_borrador, dipei.remate_acta, dipei.remate_acta_detalle, dipei.remate_articulo, dipei.remate_sede, dipei.remate_regla, dipei.remate_renovacion';
BEGIN
	FOR f IN SELECT p.oid::regprocedure::text FROM pg_proc p WHERE p.pronamespace = 'dipei'::regnamespace AND p.prosecdef AND p.proname ~ '^fn_(remate_|contrato_meses$|contrato_remates$)' LOOP
		EXECUTE 'REVOKE EXECUTE ON FUNCTION ' || f || ' FROM PUBLIC';
	END LOOP;
	FOR r IN SELECT DISTINCT grantee FROM information_schema.role_table_grants
	          WHERE table_schema = 'dipei' AND table_name = 'prorroga' AND privilege_type = 'INSERT' AND grantee NOT IN ('PUBLIC', current_user)
	            AND grantee NOT LIKE '%\_dueno' LOOP
		EXECUTE format('REVOKE ALL ON %s FROM %I', tablas, r.grantee);
		EXECUTE format('GRANT SELECT ON %s TO %I', tablas, r.grantee);
		FOR f IN SELECT p.oid::regprocedure::text FROM pg_proc p WHERE p.pronamespace = 'dipei'::regnamespace AND p.proname ~ '^fn_(remate_|contrato_meses$|contrato_remates$)' LOOP
			EXECUTE format('GRANT EXECUTE ON FUNCTION %s TO %I', f, r.grantee);
		END LOOP;
	END LOOP;
	-- Si rol_aplicacion.sql ya corrió, lo que se acaba de crear pasa al mismo dueño que lo demás: si no, las funciones no podrían leerlo
	SELECT pg_get_userbyid(relowner) INTO f FROM pg_class WHERE oid = 'dipei.prorroga'::regclass;
	IF f <> current_user THEN
		FOR r IN SELECT c.oid::regclass::text AS nombre FROM pg_class c WHERE c.relnamespace = 'dipei'::regnamespace AND c.relkind = 'r' AND c.relname LIKE 'remate\_%' AND pg_get_userbyid(c.relowner) = current_user LOOP
			EXECUTE format('ALTER TABLE %s OWNER TO %I', r.nombre, f);
		END LOOP;
		FOR r IN SELECT p.oid::regprocedure::text AS nombre FROM pg_proc p WHERE p.pronamespace = 'dipei'::regnamespace AND p.prosecdef AND p.proname LIKE 'fn\_remate\_%' AND pg_get_userbyid(p.proowner) = current_user LOOP
			EXECUTE format('ALTER FUNCTION %s OWNER TO %I', r.nombre, f);
		END LOOP;
		-- WCD-FIX-036: lo que crearon otras migraciones después de rol_aplicacion.sql sigue siendo del administrador, y las funciones de
		-- remates corren como ese dueño. Se le da el uso (él no inicia sesión y rol_aplicacion.sql se lo daría igual, como propietario).
		FOR r IN SELECT c.oid::regclass::text AS nombre, c.relkind FROM pg_class c
		          WHERE c.relnamespace = 'dipei'::regnamespace AND c.relkind IN ('r', 'p', 'v', 'm', 'S') AND NOT pg_has_role(f, c.relowner, 'USAGE') LOOP
			EXECUTE format(CASE r.relkind WHEN 'S' THEN 'GRANT USAGE, SELECT, UPDATE ON SEQUENCE %s TO %I' WHEN 'v' THEN 'GRANT SELECT ON %s TO %I' WHEN 'm' THEN 'GRANT SELECT ON %s TO %I'
				ELSE 'GRANT SELECT, INSERT, UPDATE, DELETE ON %s TO %I' END, r.nombre, f);
		END LOOP;
		FOR r IN SELECT p.oid::regprocedure::text AS nombre FROM pg_proc p WHERE p.pronamespace = 'dipei'::regnamespace AND p.prokind = 'f' AND NOT pg_has_role(f, p.proowner, 'USAGE') LOOP
			EXECUTE format('GRANT EXECUTE ON FUNCTION %s TO %I', r.nombre, f);
		END LOOP;
		SELECT string_agg(c.relname, ', ') INTO r FROM pg_class c
		 WHERE c.relnamespace = 'dipei'::regnamespace AND c.relkind IN ('r', 'p', 'v', 'm') AND NOT has_table_privilege(f, c.oid, 'SELECT');
		IF r.string_agg IS NOT NULL THEN
			RAISE EXCEPTION 'El dueño % no puede leer: %. Corra rol_aplicacion.sql (Proyectodiamantes) y repita este archivo', f, r.string_agg;
		END IF;
	END IF;
END
$$;

COMMIT;
