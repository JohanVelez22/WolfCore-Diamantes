# Continuidad del trabajo autónomo

Punto de retome para cualquier agente (Claude, Codex u otro). Se actualiza al terminar cada etapa. Leer antes `STATE.md` y `REPORTE_AVANCES.md`.

## Reglas R-001 y R-007 de Johan (2026-12-26, 10:01, hora de Colombia)

* Hechas en laboratorio: hasta 3 meses adelantados sin devolución (WCD-FIN-013) y descuento de un retiro con aprobación (WCD-FIN-014). Fichas en `docs/modulos/4-renovaciones.md` y `4-retroventas.md`.
* Cada una tiene su SQL, que se puede repetir, y su interruptor. Sin el SQL las dos aplicaciones siguen como antes.
* El diseño de siempre no tiene cómo pedir el descuento: la base lo rechaza y explica que lo aprueba un administrador.

## Cierre de Contratos y Renovaciones: orden definitiva de Alejandra (2026-12-26, 8:51, hora de Colombia)

* La orden es **de Alejandra**; la envió Johan. Pide el recorrido completo de los dos módulos en laboratorio, los 30 casos, Windows e impresora si hay acceso, y fusionar solo etapas verificadas. Sin producción, datos históricos, pagos ni envíos reales.
* Hecho: WCD-FIX-021, WCD-UX-020 y WCD-QA-005. La orden se repite con `tests/Interfaz/cierre_orden.cjs` (`ACTUAL=1` diseño de siempre, `MOVIL=1` celular).
* Windows (equipo del dueño, copia aislada, versiones anteriores a este cierre: `19b1843` y `27346e1`): pasan las pruebas automáticas, las pantallas de artículos y de renovar en Edge, el botón Quitar en todos los tamaños, el 7,5 % y los vencimientos con las funciones reales. **No se probó guardar** (inventario, caja, comprobante, anulación, sucursales), porque ese equipo no tiene una base `_prueba` completa, ni el papel, porque no hay impresora de 80 mm.
* La paridad `4-cierre-caja` supone que el contrato sintético 990410 no tiene fotos. Si una prueba del navegador dejó `public/imagen/13/compras/990410`, el cierre se guarda y el caso siguiente falla: quitar esa carpeta del laboratorio.
* Johan respondió la pregunta 011: tasas enteras del 4 al 10 % (WCD-FIX-022, `BUSINESS-RULES.md`, Q-08). Siguen abiertas las decisiones de `docs/modulos/4-cuentas-entre-sedes.md` §6.

## Contratos y Renovaciones: orden de Alejandra (2026-12-24, 15:31, hora de Colombia)

* La orden de cerrar los dos módulos y resolver el porcentaje decimal es **de Alejandra**, no de Johan. Johan la envió y pidió registrarla así.
* Alcance: 7,5 % validado contra la liquidación del servidor, regresiones de tasas, reconteo hasta reimprimir, los dos diseños y repetir la aceptación. Sin producción, datos reales, envíos externos ni reglas nuevas.
* Hecho en WCD-FIX-018 sobre WolfCore PR 32 y Proyectodiamantes PR 18.
* Codex prueba en Windows, en una copia aislada, y tiene allí su propia corrección del 7,5 % sin publicar. Los casos de su informe ($75.000 por un mes y $150.000 por dos) son parte de `tests/Interfaz/tasas_renovacion.cjs`. Al actualizar ese equipo debe quedar la versión de `main`, no las dos.

## Última actualización: 2026-12-22 14:15 (hora de Colombia)

| | |
|---|---|
| Última tarea completada | WCD-UI-001 (recorrido visual y accesibilidad), WCD-DOC-011 (plan de despliegue y reversión) e integración del parche de Codex `codex/integracion-pr4` (WCD-QA-002/003, WCD-UX-003/004) |
| Trabajo en ejecución | Orden maestra del 2026-12-22 14:04: rediseño (E7), manuales y procedimientos (E10), medición de rendimiento |
| Último commit en GitHub | `main` = `31d19c2` (WolfCore). Proyectodiamantes `main` con PRs 1 a 10 |
| Publicación | **Autorizada por el dueño el 2026-12-22 14:07 para cada etapa validada**: rama `claude/project-thread-cjm2vh` → PR → fusión a `main`, y aviso en el reporte de la etapa. Producción, bases reales y envíos siguen requiriendo autorización aparte |
| Laboratorio de la nube | PostgreSQL 16 en 127.0.0.1:5432, base `diamond_app_prueba`; CodeIgniter en 8201 (rama local `lab/integracion` = `main`), Laravel en 8202, proxy en 8200 (`/home/user/lab/scripts/proxy.js`). Si el contenedor se reinicia: `pg_ctlcluster 16 main start` y arrancar los tres (ver `GUIA-PRUEBA-LOCAL.md` §4) |
| Laboratorio del dueño | Windows, `C:\Proyectos\WolfCore-Diamantes\.lab` (CI 8201, Laravel 8202, PostgreSQL 5434). No accesible desde la nube; versión sin confirmar |
| Últimas pruebas (sobre lo fusionado) | Paridad 2077 sin diferencias; PHPUnit 287/287 (1367 aserciones); `e2e_operaciones` 42/42; concurrencia y doble envío HTTP sin diferencias; validador 103/107 (4 = permisos del cajero de laboratorio); Proyectodiamantes `verificar_todo.sh` en orden |

## Problemas pendientes

| Prioridad | Problema | Siguiente paso |
|---|---|---|
| P2 | E7: fallas menores de axe (`heading-order`, `eventos` con 200 nombres distintos del texto, encabezados de tabla vacíos en Modificar compras) | Corregir en las dos aplicaciones y repetir `tests/Interfaz/recorrido_visual.cjs` |
| P2 | Manuales de uso (E10) | Uno por módulo, desde las fichas de `docs/modulos/` |
| P3 | Observaciones del dueño abiertas (Corregir datos parcial, historial de abonos, tiquete en blanco de mayores, `codificar_password`, rematar fija fecha) | Documentadas; no cambiar reglas sin su confirmación |

## Dependencias

* Codex: su integración `codex/integracion-pr4` (desde `a68133f`) llegó como parche el 2026-12-22 y quedó integrada en `main` (WCD-QA-002/003, WCD-UX-003/004). Próximas entregas de Codex: mismo camino (parche o rama), aplicar en una rama de prueba, batería completa y PR.

## Decisiones pendientes del dueño

1. Hacer privado el repositorio WolfCore-Diamantes.
2. Autorizar la publicación y fusión de cada etapa nueva.
3. Ventana para aplicar en producción `2026-12_indice_retiro_movimiento.sql` y `2026-12_anular_retiro_vehiculo.sql`.
4. Quién tiene el permiso 102 (descargar la base) en producción.
5. Facturación electrónica, Mekano y DIAN: al final.

## Próxima acción concreta

Rendimiento medido antes y después (tablero, búsqueda de clientes y contratos, exportes, PDF) con `lab/scripts/tiempos.php`; luego las fallas menores de axe.
