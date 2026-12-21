# Ola 3 · Gerencia: resumen ejecutivo en PDF y etiquetas de Vitrina

| | |
|---|---|
| Estado | Verificado en Diamantes (laboratorio, copia anonimizada `diamond_app_prueba`) · sin activar en Nginx |
| Riesgo | Bajo (solo lectura; genera PDF) |
| Permisos | 113 resumen ejecutivo · 117 etiquetas |

## 1. Origen (CodeIgniter, solo referencia: Proyectodiamantes 3.9.0)

* `gerencia_pdf` (GET) → `gerencia/C_Gerencia::pdf` (FPDF, carta).
* `vitrina_etiquetas` (POST) → `gerencia/C_Vitrina::etiquetas` → `M_Vitrina::paraEtiquetas` + `helpers/etiquetas_helper.php` (Code128 y QR dibujados con rectángulos).

## 2. Especificación (sin cambios de regla)

* Resumen: mismo período que la pantalla; frases automáticas, balance y tasas, próximos a vencer y tabla por clase.
* Etiquetas: hasta 300 artículos de compra directa del negocio; plantillas `carta_3x10` (por defecto) y `carta_4x13`; formato `qr` o Code128; `saltar` deja libres las primeras etiquetas de la hoja. Sin artículos: aviso «Elija al menos un artículo para imprimir etiquetas.» y vuelta a la vitrina.

## 3. Implementación (Laravel)

* **Controladores:** `HerramientasGerencialesController::pdf`, `VitrinaController::etiquetas`.
* **Servicio:** `VitrinaService::paraEtiquetas`.
* **Librerías:** la misma FPDF de CodeIgniter y copia literal de `etiquetas_helper.php` en `app/Support/Pdf/Terceros/etiquetas.php` (`Documentos::cargarEtiquetas()`, `Qr::cargarLibreria()`).
* **Rutas:** `routes/ci/1-herramientas-gerenciales.php`, `routes/ci/1-vitrina.php`.

## 4. Diferencias con el original

* Ninguna en los PDF. Cambian en cada petición, en las dos aplicaciones, la fecha de creación de FPDF y la hora del nombre de las etiquetas; la paridad iguala esos valores (`normalizar_cabeceras`, nuevo en el ejecutor).

## 5. Pruebas

* PHPUnit `tests/Feature/Gerencia/GerenciaEscriturasTest.php::test_etiquetas_de_vitrina_en_pdf_o_aviso_sin_articulos`.
* Paridad `tests/Paridad/casos/3-gerencia-pdf.php` (14 casos + 2 avisos): resumen con varios períodos, etiquetas en las dos plantillas y los dos formatos, valores raros, sin artículos, accesos.

## 6. Verificación y activación

* **2026-12-21, Diamantes, laboratorio:** 16/16 iguales (PDF byte a byte salvo la fecha de creación).
