# Empalme: del programa actual al nuevo (WCD-FIN-009)

Cómo comparar el programa que hoy usan las sedes con el nuevo, y en qué orden reemplazarlo. **Nada de esto toca producción**: las comparaciones se hacen sobre copias de un respaldo y solo leen.

## 1. Qué compara

| Comparación | Cómo |
|---|---|
| Totales por sede | Las mismas sumas en las dos copias: contratos, renovaciones, retroventas, ventas, separados, abonos, movimientos, facturas y caja |
| Cobros | Cada retroventa y renovación que cobró el programa actual, recalculada con `fn_compra_liquidacion` |
| Renovaciones por adelantado | Las que el programa actual acepta y `fn_prorroga_nueva` rechaza por pagar más meses de los que debe el contrato |
| Vencimientos | Días que se corre el vencimiento con la regla nueva (día hábil y corte de fin de mes) |

Los resultados con cifras del negocio no van en este repositorio, que es público: están en los archivos del proyecto.

No cubre valores de contratos nuevos, precios de venta, descuentos ni cierre de caja, que digita la persona. Esos se comparan en la etapa 2.

## 2. Repetir la comparación

Con un respaldo reciente, en el equipo de laboratorio. Las copias de un respaldo real llevan datos de clientes: no salen de ese equipo y no se suben al repositorio.

```powershell
# 1. Copia del programa actual
createdb -U postgres actual_prueba
pg_restore -U postgres --no-owner -d actual_prueba C:\ruta\respaldo.backup

# 2. Copia para el programa nuevo: la misma, más las migraciones en el orden de DEPLOY_CHECKLIST.md
createdb -U postgres -T actual_prueba nuevo_prueba
cd C:\Proyectos\proyectodiamantes
Select-String -Path DEPLOY_CHECKLIST.md -Pattern '^psql -U postgres -d <base> -f (sql/2026-\S+\.sql)' |
  ForEach-Object { psql -U postgres -v ON_ERROR_STOP=1 -d nuevo_prueba -f $_.Matches[0].Groups[1].Value }
cd C:\Proyectos\WolfCore-Diamantes
psql -U postgres -v ON_ERROR_STOP=1 -d nuevo_prueba -f database/sql/2026-12_abono_capital_mismo_contrato.sql
psql -U postgres -v ON_ERROR_STOP=1 -d nuevo_prueba -f database/sql/2026-12_prorrogas_entre_sedes.sql

# 3. Comparar (el usuario de la conexión necesita leer las dos copias)
php artisan wolfcore:empalme actual_prueba nuevo_prueba
php artisan wolfcore:empalme actual_prueba nuevo_prueba --desde=2026-12-01 --hasta=2026-12-31 --detalle
```

El comando rechaza bases cuyo nombre no termine en `_prueba`, `_test` o `_sintetica`, y corre en transacciones `READ ONLY`. Sale con código 1 si un total o un cobro no coincide. Los pasos se probaron en Linux; los de PowerShell no se han corrido en Windows.

Para los cobros, la copia nueva debe salir del mismo respaldo y sin operaciones encima: la función usa el capital de hoy, y un abono a capital posterior cambiaría el cálculo de cobros anteriores.

## 3. Orden propuesto

El programa actual y el nuevo **no pueden trabajar a la vez sobre la misma base**: las migraciones cambian las funciones de dinero y el programa actual manda valores calculados en el navegador (`SCHEMA-ALIGNMENT.md` §3). Todas las sedes comparten una sola base, así que tampoco se puede cambiar una sede sola. Por eso se compara en copias y se cambia de una vez, de noche.

| Etapa | Qué se hace | Para seguir |
|---|---|---|
| 1. Comparar cobros | §2 con cada respaldo nuevo, por ejemplo una vez por semana | 0 distintos |
| 2. Repetir un día real | En `nuevo_prueba`, hecha con el respaldo de la noche anterior, se digitan en el programa nuevo las operaciones de ese día de una sede. Se compara contra el respaldo del final del día con `--desde` y `--hasta` de esa fecha, mirando esa sede | Totales y cierre iguales en varios días, incluidos un fin de mes y un día de remate |
| 3. Ensayo del cambio | Respaldo, migraciones, pruebas y vuelta atrás completas en una copia, midiendo el tiempo | Cabe en una noche |
| 4. Cambio | Con autorización del dueño y caja cerrada: respaldo, migraciones, Proyectodiamantes y Laravel por fases (`PLAN-DESPLIEGUE-REVERSION.md` §4) | Comparación del §2 en 0 antes de abrir |
| 5. Retiro del actual | El respaldo de esa noche queda como consulta del programa actual, sin operar en él | Un cierre de mes sin diferencias |

En la etapa 2 se apagan los interruptores `abono_capital_mismo_contrato` y `prorroga_entre_sedes`: cambian a propósito la forma de registrar esas operaciones, y encendidos los totales no pueden coincidir.

La vuelta atrás es segura solo antes de abrir caja: después, restaurar el respaldo pierde las operaciones del día.

## 4. Histórico

Las excepciones históricas conocidas no se corrigen; aparecen iguales en las dos copias.
