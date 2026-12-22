# Librerías de impresión copiadas de CodeIgniter

Copias **sin cambios de comportamiento** de las librerías que usa Proyectodiamantes 3.9.0 para los PDF, para que
Laravel imprima exactamente los mismos documentos (decisión del dueño, 2026-12-21: "la misma FPDF de hoy").
No pasan por Pint (`pint.json`) para que sigan siendo comparables línea a línea con el original.

| Carpeta | Origen (`application/libraries/` de Proyectodiamantes) | Nota |
|---|---|---|
| `fpdf/fpdf.php` | `fpdf.php` | FPDF 1.81 modificada (tamaños `oficio`, `pos`, `mletter`, `contrato`, `estiquer`, `letter2`; Header/Footer propios; arreglos de PHP 8). No equivale a `setasign/fpdf`. |
| `fpdf/font/` | `font/` | Métricas de las fuentes base. |
| `fpdf/pdf_html.php` | `pdf_html.php` | Único cambio: `require_once` con ruta explícita (en Linux `FPDF.php` no existe). |
| `phpqrcode/` | `qrcode/` | phpqrcode (LGPL). Se carga con la configuración de `Ciqrcode` en `App\Support\Pdf\Qr`. |
| `documentos.php` | `helpers/imprimibles/documentos_helper.php` | Port con cambios solo de plataforma (log, ruta pública, ruta del QR, sesión); detalle al inicio del archivo. |
| `etiquetas.php` | `helpers/etiquetas_helper.php` | Etiquetas de Vitrina (Code128 y QR con rectángulos). Único cambio: sin la guarda `BASEPATH`. |
| `remates.php` | `helpers/imprimibles/remates_helper.php` | Listado de decisión del remate. Único cambio: sin la guarda `BASEPATH`. |
