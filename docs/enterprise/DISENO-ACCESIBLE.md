# Diseño accesible WolfCore Diamantes (WCD-UX-005 y WCD-UX-006)

Orden del dueño del 23-dic-2026: la aplicación la usan empleados mayores. Este documento resume qué se consultó, qué se aprendió y qué se aplicó. Todo vive en la **vista previa** del diseño nuevo (cookie `wc_interfaz=nueva`); sin esa cookie el HTML sigue idéntico a CodeIgniter y la paridad no cambia.

## 1. Referencias consultadas

| Fuente | Qué se tomó |
|---|---|
| W3C WAI, *Developing websites for older people* (w3.org/WAI/older-users/developing/) | Texto que se agranda hasta 200 % sin perder nada; contraste mínimo 4,5:1; no depender solo del color; foco visible; navegación igual en todas las pantallas; etiquetas e instrucciones antes del campo; errores claros y revisión antes de enviar; poder detener el movimiento; tiempos ajustables. |
| W3C, *What's new in WCAG 2.2* (w3.org/WAI/standards-guidelines/wcag/new-in-22/) | 2.4.11 el foco no queda tapado; 2.5.8 objetivos de al menos 24 px (aquí usamos 48 px o más); 2.4.13 apariencia del foco (2 px y 3:1); 3.3.7 no pedir dos veces lo mismo; 3.3.8 inicio de sesión sin pruebas de memoria; 3.2.6 la ayuda siempre en el mismo sitio. |
| GOV.UK Design System, *Password input* (design-system.service.gov.uk/components/password-input/) | Contraseña oculta por omisión con botón "Mostrar" en palabras; `autocomplete="current-password"`, `spellcheck="false"`, `autocapitalize="none"`; siempre se puede pegar; sin `maxlength`; al fallar no decir si el error fue el usuario o la contraseña; devolver el campo a tipo contraseña al enviar. |
| GOV.UK Design System, *Error message* (design-system.service.gov.uk/components/error-message/) | El mensaje dice qué pasó y cómo arreglarlo, junto al campo, con borde de error y la palabra "Error" para lectores de pantalla; se conserva lo que la persona ya escribió. |
| GOV.UK, escala tipográfica (design-system.service.gov.uk/styles/type-scale/) | Cuerpo de 19 px en todas las pantallas y tamaños en `rem` para que el zoom del navegador funcione. |
| USWDS, *Table* (designsystem.digital.gov/components/table/) | Números alineados a la derecha; cifras de ancho fijo (tabular) para comparar importes; unidades coherentes en una misma columna; tablas anchas con desplazamiento en el celular. |
| USWDS, tipografía (designsystem.digital.gov/components/typography/) | Cuerpo de 16 px o más, interlineado de 1,5 o más, líneas de 45 a 90 caracteres. |
| Carbon, tabla de datos | Alturas de fila de 24 a 64 px; para personas mayores elegimos la grande (48 px) en la vista cómoda. |
| Material (48 dp) y Apple HIG (44 pt) | Tamaño mínimo táctil: usamos 48 px en botones y campos. |
| Fluent, Stripe, QuickBooks, Odoo, Shopify, Mercado Pago, Bancolombia, Nu | Se revisaron como patrón general (resumen arriba, acciones principales grandes, importes destacados, confirmación con el verbo de la acción). No se copió marca, color ni recurso de ninguno. |

## 2. Decisiones aplicadas

1. **Letra**: 18 px por omisión (112,5 % de la raíz, en `rem`); "Grande" 20 px y "Extragrande" 22 px. El zoom del navegador sigue sirviendo.
2. **Panel "Ver"** (botón `Aa Ver` de la barra superior): letra, colores claro/oscuro, alto contraste, vista cómoda o compacta y reducir movimiento. Se guarda en ese computador (`localStorage` `wc-pref`). Lo inicial es cómoda y clara.
3. **Controles**: en vista cómoda campos y botones de 48 px o más (`3rem` con 18 px = 54 px); botones grandes de 56 px; separación entre botones vecinos; etiquetas en negrita y visibles.
4. **Foco**: contorno de 3 px separado 2 px del control y halo dorado; en oscuro, contorno amarillo.
5. **Importes**: en tablas, toda celda que solo tiene un valor en pesos se alinea a la derecha con cifras tabulares y sin partir la línea (USWDS). Las tarjetas de cifras van de tres en tres con letra de 18 px para que no se aprieten.
6. **Estados**: siempre icono más palabra ("Sin cerrar", "Faltante", "Cuadrada"); nunca solo color.
7. **Celular**: la barra superior cabe en una línea con letra de 18 px (el tema claro/oscuro queda dentro de "Ver" y la palabra "Ver" se oculta visualmente, el botón conserva su nombre).
8. **Movimiento**: nada se mueve si la persona elige "Reducir movimiento" o si el sistema lo pide (`prefers-reduced-motion`).

## 3. Paleta y contraste (comprobado)

| Color | Uso | Sobre blanco | Sobre #F3F6FA |
|---|---|---|---|
| #172B3A | texto | 14,55:1 | — |
| #102C46 | títulos, barra lateral | 14,28:1 | — |
| #175CD3 | enlaces y botón principal | 5,99:1 | 5,52:1 |
| #087F78 | turquesa | 4,86:1 | 4,49:1 (no pasa: para texto se usa #07706A) |
| #157347 | verde de éxito | 5,87:1 | — |
| #B42318 | alerta | 6,57:1 | — |
| #C89B3C | dorado | 2,56:1 (solo decoración) | — (sobre #092038: 6,44:1) |
| #7A5C17 | dorado para texto | 6,23:1 | 5,75:1 |

## 4. Inicio de sesión (WCD-UX-006)

Se conserva el formulario original centrado, con el logo, los mismos campos y la misma autenticación. Solo cambia el fondo. **Decisión del dueño (23-dic, 8:40 a. m.): «me gusta con los diamantes atrás» → B queda por omisión (WCD-UX-007).** Las otras dos se siguen pudiendo ver para comparar:

| Opción | Dirección | Qué es |
|---|---|---|
| Original | `/?fondo=original` | El fondo de siempre, con campos y botón más grandes. |
| A · Degradado petróleo | `/?fondo=a` | Azul profundo #092038 → #102C46 → petróleo → turquesa #087F78 con una luz suave arriba. Sin figuras. |
| B · Diamantes facetados (elegida) | `/` o `/?fondo=b` | El mismo degradado con diamantes facetados dibujados (SVG propio) solo en los bordes. Quietos; el botón "Activar movimiento suave" los mueve muy despacio (28 a 44 s) y "Detener movimiento" los para. El botón no aparece si la persona o el sistema piden reducir el movimiento. |

Para cambiarla sin tocar código: `WOLFCORE_FONDO_LOGIN=original`, `a` o `b` en el `.env`.

## 5. Cómo probarlo

* Nube (laboratorio): `http://127.0.0.1:8200/interfaz_nueva` con sesión, luego `/`, `/?fondo=a`, `/?fondo=b`, `cierre_caja`, `ingresos`.
* Windows: `git pull`, `C:\Proyectos\WolfCore-Diamantes\.lab\iniciar.cmd` y las mismas direcciones en `http://127.0.0.1:8202/`. No hay nada que solo funcione en la nube: son vistas y estilos.
* Pruebas: `php artisan test --compact tests/Feature/Acceso/InicioTest.php`.
