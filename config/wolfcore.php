<?php

/*
|--------------------------------------------------------------------------
| WolfCore: convivencia con CodeIgniter 3 (migración por módulos)
|--------------------------------------------------------------------------
| Cada instancia (diamantes, dollar) tiene su propio .env.<instancia>, cargado en bootstrap/app.php
| según WOLFCORE_INSTANCIA. Los valores por defecto son los de config/config.php de CodeIgniter
| (WolfCore Diamantes 3.8.0), para que Laravel lea y escriba exactamente la misma sesión.
*/

return [

    'instancia' => env('WOLFCORE_INSTANCIA', 'diamantes'),

    // base_url() de CodeIgniter: las vistas migradas generan los mismos enlaces y cargan los mismos assets
    'url_base' => rtrim((string) env('CI_BASE_URL', env('APP_URL', 'http://localhost')), '/').'/',

    // Carpeta pública de CodeIgniter (su FCPATH, donde están assets/): asset_v() versiona los CSS/JS propios con
    // la fecha de modificación del archivo, igual que CodeIgniter. Vacía: los enlaces salen sin ?v=.
    // WCD-UI-002: permite activar la vista previa del diseño nuevo (cookie wc_interfaz=nueva por navegador)
    'interfaz_nueva' => (bool) env('WOLFCORE_INTERFAZ_NUEVA', true),
    // WCD-UX-035: diseño con el que abre un navegador que todavía no ha elegido: 'nueva' en la demostración; vacío, el de siempre
    'interfaz_inicial' => (string) env('WOLFCORE_INTERFAZ_INICIAL', ''),
    // WCD-UX-006/007: fondo del inicio de sesión con el diseño nuevo: 'b' diamantes facetados (elegido por el dueño
    // el 23-dic), 'a' degradado petróleo u 'original'
    'fondo_login' => env('WOLFCORE_FONDO_LOGIN', 'b'),

    // WCD-AI-001: Diamantes AI en modo de solo consulta. Proveedor 'simulador' = plantillas locales, sin red.
    // Un proveedor externo necesita autorización del dueño (docs/modulos/7-diamantes-ai.md).
    // WCD-NOT-001: avisos a administradores y gerencia por WhatsApp y Telegram. Apagados; solo canal simulado.
    // Destinatarios: "Nombre|whatsapp|573001112233;Nombre|telegram|123456789" (no se versionan: van en el .env).
    'avisos' => [
        'activo' => (bool) env('WOLFCORE_AVISOS', false),
        'canal' => env('WOLFCORE_AVISOS_CANAL', 'simulador'),
        'destinatarios' => env('WOLFCORE_AVISOS_DESTINATARIOS', ''),
    ],

    // WCD-AI-002: Diamantes AI por WhatsApp y Telegram (solo consulta, solo números autorizados). Apagado; canal simulado.
    // Contactos: "Nombre|telegram|123456789|13,22;Nombre|whatsapp|573001112233|13" (no se versionan: van en el .env).
    'asistente_canal' => [
        'activo' => (bool) env('WOLFCORE_AI_CANAL', false),
        'contactos' => env('WOLFCORE_AI_CANAL_CONTACTOS', ''),
        'hora_resumen' => env('WOLFCORE_AI_CANAL_HORA_RESUMEN', '07:30'),
    ],

    // WCD-REQ-001: bandeja de peticiones (un usuario pide, un administrador aprueba y el cambio se aplica solo).
    // Necesita la tabla de database/sql/2026-12_peticiones.sql: apagada hasta que esa tabla exista en la base.
    // WCD-AUT-001: Centro de Automatizaciones (historial JSON por líneas; nunca ejecuta de verdad desde la pantalla).
    'automatizaciones' => [
        'historial' => env('WOLFCORE_AUTOMATIZACIONES_HISTORIAL', storage_path('logs/automatizaciones.jsonl')),
    ],

    'peticiones' => [
        'activo' => (bool) env('WOLFCORE_PETICIONES', false),
        'tabla' => env('WOLFCORE_PETICIONES_TABLA', 'dipei.peticion'),
    ],

    'asistente' => [
        'activo' => (bool) env('WOLFCORE_ASISTENTE', true),
        'proveedor' => env('WOLFCORE_ASISTENTE_PROVEEDOR', 'simulador'),
    ],

    'ruta_publica_ci' => env('CI_RUTA_PUBLICA', ''),

    'sesion' => [
        // sess_cookie_name / sess_save_path / sess_expiration de CodeIgniter
        'cookie' => env('CI_SESION_COOKIE', 'ci_session_diamond'),
        'ruta' => env('CI_SESION_RUTA') ?: rtrim(sys_get_temp_dir(), '/\\'),
        'expiracion' => (int) env('CI_SESION_EXPIRACION', 14400),
        // Formato del id que acepta CodeIgniter (_sid_regexp): 32 caracteres [0-9a-v] con
        // session.sid_length=26 y session.sid_bits_per_character=5 (PHP 8.3 de FlyEnv)
        'patron_id' => env('CI_SESION_PATRON_ID', '[0-9a-v]{32}'),
        'bits_por_caracter' => (int) env('CI_SESION_BITS_POR_CARACTER', 5),
        'largo_id' => (int) env('CI_SESION_LARGO_ID', 32),
        'samesite' => 'Lax',
        // Opción 2 de la política de sesión (WCD-SEC-007, elegida por el dueño el 2026-12-22, ACTIVA por defecto): al cerrar
        // o iniciar sesión borra también los ids que la sesión rotó cada 5 minutos. CI_SESION_BORRAR_ROTADOS=0 la apaga;
        // debe valer lo mismo que SESS_BORRAR_ROTADOS de CodeIgniter.
        'borrar_rotados' => (bool) env('CI_SESION_BORRAR_ROTADOS', true),
    ],

    'csrf' => [
        'campo' => env('CI_CSRF_NOMBRE', 'csrf_diamond'),
        'cookie' => env('CI_CSRF_COOKIE', 'csrf_diamond'),
        'expiracion' => (int) env('CI_CSRF_EXPIRACION', 28800),
        // csrf_exclude_uris de CodeIgniter
        'excluir' => ['api/mensajes-auto', 'mensajes/C_TareaAutomaticaWp/ejecutarTarea'],
    ],

    // Política de contenido; {nonce} se reemplaza por el nonce guardado en la sesión (dl_csp_nonce)
    'csp' => env('CSP_POLITICA', "default-src 'self'; script-src 'self' 'nonce-{nonce}' 'unsafe-eval' connect.facebook.net; style-src 'self' 'unsafe-inline'; font-src 'self' data:; img-src 'self' data: blob:; media-src 'self' blob:; connect-src 'self' *.facebook.com connect.facebook.net; frame-src 'self' blob: *.facebook.com; worker-src 'self' blob:; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'"),

    // Consulta pública del contrato por QR (consulta_qr/C_info_contrato): firma HMAC con la MISMA llave que
    // APP_ENCRYPTION_KEY de CodeIgniter (si difieren, los QR impresos por una no se aceptan en la otra) y
    // QR_FIRMA_DESDE (Y-m-d): desde esa fecha de creación del contrato se exige la firma; vacía = se aceptan
    // todos los QR sin firma, como en CodeIgniter.
    'qr' => [
        'llave' => (string) env('APP_ENCRYPTION_KEY', ''),
        'firma_desde' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) env('QR_FIRMA_DESDE', '')) ? (string) env('QR_FIRMA_DESDE') : '',
        'max_intentos_ip' => 5,
        'max_intentos_contrato' => 10,
    ],

    'login' => [
        // Bloqueo por usuario (dipei.loguear / dipei.login_bloqueo_segundos)
        'max_fallos' => (int) (env('LOGIN_MAX_FALLOS') ?: 5),
        'bloqueo_minutos' => (int) (env('LOGIN_BLOQUEO_MINUTOS') ?: 15),
        // Límite por IP (V-16). 'fija' = Diamantes (cuenta fallos en la ventana; espera la ventana completa),
        // 'deslizante' = Dollar (espera hasta que el fallo más antiguo de la ventana salga de ella)
        'ip_modo' => env('LOGIN_IP_MODO', 'fija'),
        // Vacío o sin definir = 30 (como CodeIgniter); 0 = desactivado. Diamantes usa LOGIN_MAX_FALLOS_IP, Dollar LOGIN_IP_MAX_FALLOS
        'ip_max_fallos' => (int) (in_array($v = env('LOGIN_MAX_FALLOS_IP', env('LOGIN_IP_MAX_FALLOS')), [null, ''], true) ? 30 : $v),
        // Ventana del modo deslizante (Dollar: LOGIN_IP_MINUTOS, 15 por defecto)
        'ip_minutos' => (int) (env('LOGIN_IP_MINUTOS') ?: 15),
        // IP de los proxys de confianza (PROXY_IPS de CodeIgniter); solo detrás de ellos se acepta X-Forwarded-For
        'proxys' => array_filter(array_map('trim', explode(',', (string) env('PROXY_IPS', '')))),
    ],

    // WCD-SEC-002: bases sobre las que se permiten migrate, db:wipe, db:seed... (App\Support\ProteccionBase)
    'patron_base_desechable' => env('WOLFCORE_PATRON_BASE_DESECHABLE', '/_(prueba|test|sintetica)$/'),

    // 0 = ninguna operación contacta Mekano, WhatsApp ni AWS (pruebas)
    'integraciones_externas' => (bool) env('INTEGRACIONES_EXTERNAS', false),

    // Copias de seguridad (application/config/respaldos.php de CodeIgniter): las mismas variables de su .env. Laravel solo
    // las lee (pantalla y Estado del Sistema); los respaldos los hace CodeIgniter.
    'respaldos' => [
        'dir' => env('BACKUP_DIR', ''),
        'pg_dump' => env('PG_DUMP_PATH', ''),
        'pg_restore' => env('PG_RESTORE_PATH', ''),
        'esquema' => env('BACKUP_ESQUEMA', ''),
        'retener_diarios' => env('BACKUP_RETENER_DIARIOS', ''),
        'retener_semanales' => env('BACKUP_RETENER_SEMANALES', ''),
        'retener_mensuales' => env('BACKUP_RETENER_MENSUALES', ''),
        'retener_manuales_dias' => env('BACKUP_RETENER_MANUALES_DIAS', ''),
        'incluir_archivos' => env('BACKUP_INCLUIR_ARCHIVOS', ''),
        'alerta_horas' => env('BACKUP_ALERTA_HORAS', ''),
    ],

];
