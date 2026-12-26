# Probar el programa original y el nuevo lado a lado

WCD-QA-007. Sirve para comprobar que el programa nuevo da los mismos resultados que el que está en uso, con operaciones reales y sin tocar producción.

Cada programa trabaja sobre **su propia copia** de la misma base. Se hacen las mismas operaciones en los dos y se compara todo lo que quedó escrito, tabla por tabla y columna por columna, además de las consultas y los informes. No se envía nada a Mekano, a la DIAN, por correo ni por WhatsApp.

> Los dos programas **no** pueden trabajar a la vez sobre la misma base: por eso son dos copias. Los guiones se niegan a usar una base cuyo nombre no termine en `_prueba`.

## 1. Preparar el equipo (una sola vez)

| Hace falta | Para qué |
|---|---|
| Carpeta del programa original | Se copia aparte; la carpeta no se modifica |
| PHP 7.4 | El original. En PHP 8 falla al renovar mayores y vehículos. En Windows: «PHP 7.4 VC15 x64 Thread Safe» del archivo de windows.php.net, descomprimido por ejemplo en `C:\php74` |
| PHP 8.3, Node y PostgreSQL | Los que ya usa el proyecto |
| Un respaldo del programa **original** | Uno que ya tenga las migraciones del nuevo no sirve; el guion lo avisa |

El `php.ini` de PHP 7.4 necesita `pgsql`, `mbstring`, `gd` y `openssl`, y **no** debe cargar `curl`: así el original no puede enviar nada.

```
cd C:\Proyectos\WolfCore-Diamantes
git pull
npm install --no-save playwright
npx playwright install chromium
copy .env.comparacion.example .env.comparacion
```

Llenar `.env.comparacion` (carpetas, claves de PostgreSQL, respaldo y sede). Ese archivo no se sube a GitHub. Si el equipo ya tiene Chrome, en `NAVEGADOR` se puede poner su ruta y no hace falta el segundo `npx`.

## 2. Crear las dos copias

```
node tests/Comparacion/preparar.cjs
```

Restaura el respaldo, cambia nombres, cédulas, teléfonos, placas y claves, crea los usuarios `prueba.admin` y `prueba.cajero`, aplica las migraciones a la copia del nuevo y copia el original con la conexión a su copia. Los valores, las fechas y los consecutivos no cambian.

Para volver a empezar con las dos copias iguales (unos segundos):

```
node tests/Comparacion/preparar.cjs reponer
```

## 3. Abrir los dos programas

```
node tests/Comparacion/servidores.cjs
```

Original en `http://127.0.0.1:8301/` y nuevo en `http://127.0.0.1:8302/`. Esa ventana se deja abierta.

## 4. Comparación automática

```
node tests/Comparacion/preparar.cjs reponer
node tests/Comparacion/lado_a_lado.cjs contratos renovaciones retroventas almacen ventas separados caja anulaciones
node tests/Comparacion/consultas.cjs
```

* `lado_a_lado.cjs` abre los dos programas y hace en cada uno las mismas operaciones por la pantalla, como una persona.
* `consultas.cjs` pide las mismas consultas e informes: lo que debe cada contrato, renovaciones, retiros, caja diaria y acumulada, acumulado por usuario, inventarios, facturas, tiquetes, clientes y archivos planos.
* Sin nombres de grupo se hace todo. El grupo `reglas` hace a propósito operaciones que los dos resuelven distinto; va al final, y después hay que reponer las copias.

### Repetir un día de trabajo real

```
node tests/Comparacion/preparar.cjs reponer
DIA=2026-12-17 node tests/Comparacion/lado_a_lado.cjs dia
```

Vuelve a hacer en los dos programas los contratos, las compras de almacén y los movimientos de caja de ese día, con sus artículos y valores, y otras tantas renovaciones y retroventas de contratos que deben. Sin `DIA` toma el último día completo del respaldo. En PowerShell: `$env:DIA='2026-12-17'; node tests/Comparacion/lado_a_lado.cjs dia`.

## 5. Comparación a mano, con operaciones del día

1. `node tests/Comparacion/a_mano.cjs empezar`
2. Abrir los dos programas en dos ventanas y hacer **la misma operación en los dos, en el mismo orden**: el contrato, la renovación o el egreso que se acaba de hacer en la sede, con la misma cédula, valor, plazo y porcentaje.
3. `node tests/Comparacion/a_mano.cjs comparar` cuando se quiera. Se puede repetir.

Recomendación: un turno completo de una sede, con contratos, renovaciones, retiros, una venta, un separado, ingresos, egresos y una anulación, y al final el Informe de Caja en los dos.

## 6. Cómo leer el resultado

| Dice | Significa |
|---|---|
| `IGUAL` | Los dos mostraron y guardaron lo mismo |
| `SABIDA` | Cambia solo en lo que se decidió cambiar; dice cuál regla |
| `DISTINTO` | Un descuadre por revisar. Dice la tabla, la columna y los dos valores |
| `SIN DATOS` | En esa copia no hay un contrato que sirva para el caso |

Los guiones terminan con error si queda algún `DISTINTO`. Con `INFORME=ruta.md` dejan el detalle en un archivo; **no se sube al repositorio**, lleva datos de la copia.

### Diferencias esperadas

Están en `tests/Comparacion/conocidas.cjs`, cada una limitada a sus campos: si en el mismo caso cambia otra cosa, sale `DISTINTO`.

| Diferencia | Regla |
|---|---|
| El vencimiento cae de 1 a 4 días después | Día hábil y conservación del día 29, 30 o 31 (`FINANCIAL-FORMULAS.md` §2). El interés es el mismo |
| Registro del medio de pago de una venta | D-16 |
| Caja de menores con abonos de separados | D-17 |
| Sobrecosto en una compra de almacén | D-18 |
| Caja al anular el retiro de un vehículo | D-19 |
| Meses de un contrato ya retirado | D-20 |
| Abono a capital en el mismo contrato y prórrogas entre sedes | D-08 y D-09. `preparar.cjs` las deja apagadas para comparar |
| Aprobación de bajas y de cierres con diferencia | D-14. También quedan apagadas para comparar |
| Meses adelantados | R-001: el nuevo recibe hasta 3 y avisa que no se devuelven; el original no tiene tope. Lo cobrado es igual |

No se comparan la hora de guardado, la bitácora `evento` (el nuevo anota más) ni `log_facte_fe` y `factura.estado_dian` (envío a Mekano, aplazado).

## 7. Qué no cubre

* Impresoras, cámara y fotos: se revisan a mano.
* Usar los dos programas a la vez sobre la base de producción. El orden del cambio está en `CONVIVENCIA-DESPLIEGUE.md`.
