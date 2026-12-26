/**
 * WCD-QA-006: diferencias a propósito entre el original y el nuevo (docs/DIFERENCIAS_APROBADAS.md). Solo se admiten en los campos que nombra
 * `campos`; cualquier otra cuenta como descuadre. `siempre`: puede salir en cualquier operación, no solo en los casos que la citan.
 */
const CONOCIDAS = {
    contrato: { regla: 'el contrato vence en día hábil o conserva el día 29 a 31 (cambia 1 a 4 días, nunca el interés)', campos: /fecvenci|fecha_vence|\.vencimiento/, siempre: true },
    pago: { regla: 'D-14: el original guarda el medio de pago con el número del retiro y, si son varios artículos, solo el último', campos: /^facturas_medios_pago/, siempre: true },
    vehiculo: { regla: 'D-17: al anular el retiro de un vehículo el nuevo anula también su caja', campos: /^caja/ },
    tope: { regla: 'R-001: no se aceptan más meses de los permitidos', campos: /./ },
    abono: { regla: 'D-08: abono a capital', campos: /./ },
};
/** En consultas.cjs: se prueban contra «nombre de la consulta · diferencia». `si` exige otra diferencia en la misma consulta. */
const CONOCIDAS_CONSULTAS = [
    { regla: 'los meses de un contrato ya retirado salen mal en los dos programas (H-14, por decidir)', es: /^contratos .*\(estado 2\) meses(Vencidos)?:/ },
    { regla: 'D-16: una compra de almacén no debe sobrecosto', es: /^contratos de almacén.*\(estado 1\)/ },
    { regla: 'el contrato vence en día hábil o conserva el día 29 a 31', es: /(^contratos .* vencimiento:| · solo cambia el vencimiento: )/ },
    // El total solo se admite distinto si en el mismo informe aparece un separado que el original no lista
    { regla: 'D-15: el informe de caja de menores incluye los abonos y cancelaciones de separados', es: /^caja menores: .*(abono separado|cancelacion sep|total:)/i, si: /solo en el nuevo: .*(abono separado|cancelacion sep)/i },
];
module.exports = { CONOCIDAS, CONOCIDAS_CONSULTAS };
