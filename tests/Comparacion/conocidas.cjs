/**
 * WCD-QA-007: diferencias a propósito entre el original y el nuevo (docs/DIFERENCIAS_APROBADAS.md). Solo se admiten en los campos que nombra
 * `campos`; cualquier otra cuenta como descuadre. `siempre`: puede salir en cualquier operación, no solo en los casos que la citan.
 */
/** El vencimiento solo se admite si el del nuevo cae de 1 a 4 días después. */
const de1a4 = (d) => {
    const [a, b] = [...d.matchAll(/«(\d{4}-\d\d-\d\d)»/g)].map((m) => Date.parse(m[1]) / 864e5);
    return b - a >= 1 && b - a <= 4;
};
const CONOCIDAS = {
    contrato: { regla: 'el contrato vence en día hábil o conserva el día 29 a 31 (cambia 1 a 4 días, nunca el interés)', campos: /fecvenci|fecha_vence|\.vencimiento/, siempre: true, vale: de1a4 },
    pago: { regla: 'D-16: el original guarda el medio de pago con el número del retiro y, si son varios artículos, solo el último', campos: /^facturas_medios_pago/, siempre: true },
    vehiculo: { regla: 'D-19: al anular el retiro de un vehículo el nuevo anula también su caja', campos: /^caja/ },
    adelanto: { regla: 'R-001: el nuevo avisa que los meses adelantados no se devuelven', campos: /^pantalla\.\d+\.agregar$/ },
    tope: { regla: 'R-001: no se aceptan más meses de los permitidos', campos: /./ },
    abono: { regla: 'D-08: abono a capital', campos: /./ },
};
/** En consultas.cjs: se prueban contra «nombre de la consulta · diferencia». `si` exige otra diferencia en la misma consulta. */
const CONOCIDAS_CONSULTAS = [
    { regla: 'los meses de un contrato ya retirado salen mal en los dos programas (H-14, por decidir)', es: /^contratos .*\(estado 2\) meses(Vencidos)?:/ },
    { regla: 'D-18: una compra de almacén no debe sobrecosto', es: /^contratos de almacén.*\(estado 1\)/ },
    { regla: 'el contrato vence en día hábil o conserva el día 29 a 31', es: /(^contratos .* vencimiento:| · solo cambia el vencimiento: )/ },
    // El total solo se admite distinto si en el mismo informe aparece un separado que el original no lista
    { regla: 'D-17: los informes de caja de menores y por usuario incluyen los abonos y cancelaciones de separados', es: /^(caja menores: .*(abono separado|cancelacion sep|total:|registros:)|acumulado por usuario.*(abono separado|cancelacion sep|total))/i, si: /solo en el nuevo: .*(abono separado|cancelacion sep)/i },
];
/** La regla que explica una diferencia: la del caso, si la tiene, o una de las que pueden salir en cualquier operación. */
const conocida = (d, ...delCaso) => [...delCaso.filter(Boolean), ...Object.values(CONOCIDAS).filter((c) => c.siempre)].find((c) => c.campos.test(d.split(': ')[0]) && (!c.vale || c.vale(d)));
module.exports = { conocida, CONOCIDAS, CONOCIDAS_CONSULTAS };
