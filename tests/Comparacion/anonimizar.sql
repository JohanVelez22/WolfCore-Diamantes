-- WCD-QA-006: cambia los datos personales y las claves de una copia recién restaurada del programa original y crea los usuarios de prueba.
-- La ejecuta preparar.cjs: psql -v clave=… -v sede=… -v admin=… -v cajero=… -f anonimizar.sql. No toca valores, fechas ni consecutivos.
\set ON_ERROR_STOP on

BEGIN;

DO $$
BEGIN
    IF current_database() !~ '_prueba$' THEN
        RAISE EXCEPTION 'Solo se corre en una copia cuyo nombre termine en _prueba (esta es %)', current_database();
    END IF;
END $$;

-- Los disparadores de auditoría registrarían cada cambio de abajo en dipei.evento; en la copia no hace falta.
SET session_replication_role = replica;

-- ---------------------------------------------------------------- clientes
-- La cédula nueva puede coincidir con una real que todavía no se ha cambiado: primero un valor temporal único
UPDATE dipei.persona SET persona_cedula = 'T' || persona_id WHERE persona_id > 0;
UPDATE dipei.persona p SET
    persona_nombre    = (ARRAY['JOSE','LUISA','CARLOS ANDRES','MARIA','DANIEL SERGIO','NATALIA','OSCAR','LUISA ADRIANA','JUAN PABLO','ANA MARIA',
                               'JORGE','PAULA','ANDRES FELIPE','CAROLINA','LUIS','DIANA','SANTIAGO','VALENTINA','CAMILO','SANDRA'])[(p.persona_id % 20) + 1],
    persona_apellido  = (ARRAY['TORRES CARDENAS','RUIZ ARIAS','MEJIA GARCIA','GOMEZ HERNANDEZ','BEDOYA ZAPATA','RIOS GUERRERO','VALENCIA RESTREPO',
                               'LOPEZ OSORIO','MARIN CASTAÑO','GIRALDO RAMIREZ','HENAO SALAZAR','OCAMPO DUQUE','CARDONA RIOS','ARANGO VELEZ',
                               'QUINTERO LOAIZA','GALLEGO MONTOYA','ZULUAGA PATIÑO','VARGAS MUÑOZ','CASTRO BETANCUR','RAMIREZ OSPINA'])[((p.persona_id / 20) % 20) + 1],
    persona_cedula    = (10000000 + p.persona_id::bigint * 37)::text,
    persona_telefono  = '300' || lpad(((p.persona_id::bigint * 7919) % 10000000)::text, 7, '0'),
    persona_direccion = 'CALLE ' || (p.persona_id % 120 + 1) || ' # ' || ((p.persona_id::bigint * 3) % 90 + 1) || '-' || (p.persona_id % 80 + 10),
    persona_email     = CASE WHEN p.persona_email IS NULL OR btrim(p.persona_email) = '' THEN p.persona_email
                             ELSE 'cliente' || p.persona_id || '@ejemplo.com' END
WHERE p.persona_id > 0;  -- los ids negativos son registros del sistema

-- ---------------------------------------------------------------- empleados y avaluadores
UPDATE dipei.usuario u SET
    usuario_nombre         = 'EMPLEADO ' || u.usuario_id,
    usuario_identificacion = (20000000 + u.usuario_id)::text,
    usuario_telefono       = '310' || lpad(u.usuario_id::text, 7, '0'),
    usuario_email          = CASE WHEN u.usuario_email IS NULL THEN NULL ELSE 'empleado' || u.usuario_id || '@ejemplo.com' END,
    usuario_direccion      = CASE WHEN u.usuario_direccion IS NULL THEN NULL ELSE 'CARRERA ' || (u.usuario_id % 50 + 1) END,
    -- clave aleatoria que nadie conoce: los usuarios reales no pueden entrar a la copia
    usuario_password       = md5(gen_random_uuid()::text)
WHERE u.usuario_id > 0;

UPDATE dipei.avaluador a SET
    avaluador_nombre    = 'AVALUADOR ' || a.avaluador_id,
    avaluador_telefono  = '320' || lpad(a.avaluador_id::text, 7, '0'),
    avaluador_direccion = 'CALLE ' || (a.avaluador_id % 50 + 1);

-- ---------------------------------------------------------------- otros datos personales
UPDATE dipei.vehiculo SET vehiculo_placa = 'PRB' || lpad((vehiculo_id % 1000)::text, 3, '0');
UPDATE dipei.log_wp SET telefono='3000000000', mensaje='anonimizado';

-- ---------------------------------------------------------------- claves y tokens de integraciones
UPDATE dipei.facte SET facte_password = 'anonimizado';
UPDATE dipei.wp_waba SET token_acceso = 'anonimizado';



UPDATE dipei.log_facte_fe SET tercero='anonimizado', referencia=NULL, nota=NULL, respuesta=NULL;
UPDATE dipei.evento SET evento_descripcion='anonimizado' WHERE evento_tabla IN ('persona','usuario','avaluador','vehiculo');
UPDATE dipei.wp_cuenta SET tel_activo='3000000000', id_phone_number='0', control_room_id='x', jid='x';

-- Las secuencias del respaldo pueden venir atrasadas
SELECT setval('dipei.usuario_usuario_id_seq', greatest((SELECT max(usuario_id) FROM dipei.usuario), (SELECT last_value FROM dipei.usuario_usuario_id_seq)));
INSERT INTO dipei.usuario (usuario_usuario, usuario_password, usuario_estado, usuario_admin, fk_negocio_id, usuario_nombre, fk_perfil)
SELECT u, md5(:'clave'), true, a, :sede, n, p FROM (VALUES (:'admin', true, 'Administrador de prueba', 1), (:'cajero', false, 'Cajero de prueba', 4)) v (u, a, n, p);
SET session_replication_role = origin;
COMMIT;
