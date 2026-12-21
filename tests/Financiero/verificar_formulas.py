#!/usr/bin/env python3
"""
Verificación independiente de las fórmulas de docs/enterprise/FINANCIAL-FORMULAS.md (§1 liquidación y §2 vencimiento).

Calcula en Python, sin la base, lo mismo que dipei.fn_compra_liquidacion y dipei.fn_vencimiento_mover, y lo compara con
lo que devuelven esas funciones para todos los contratos vigentes o en remate. Solo lee. Usar SOLO contra una copia
_prueba: PGHOST, PGUSER, PGPASSWORD y PGDATABASE (por defecto diamond_app_prueba) vienen del entorno.

    PGHOST=127.0.0.1 PGUSER=wolfcore PGPASSWORD=... python3 tests/Financiero/verificar_formulas.py
"""
import calendar
import os
import subprocess
import sys
from datetime import date, timedelta
from decimal import Decimal

BASE = os.environ.get('PGDATABASE', 'diamond_app_prueba')
if not BASE.endswith('_prueba'):
    sys.exit('Solo contra copias _prueba (PGDATABASE=%s).' % BASE)
FECHAS = ['2025-12-31', '2026-01-31', '2026-02-28', '2026-03-31', '2026-06-30', '2026-12-21']
VIGENTES = 'c.fk_estado_compra IN (1, 8) AND c.compra_estado AND c.fk_tipo_compra IN (1, 3, 4)'


def consulta(sql):
    salida = subprocess.run(['psql', '-d', BASE, '-AF|', '-tc', sql], check=True, capture_output=True, text=True).stdout
    return [linea.split('|') for linea in salida.splitlines() if linea]


def edad(desde, hasta):
    """age(hasta, desde) de PostgreSQL en años, meses y días."""
    a, m, d = hasta.year - desde.year, hasta.month - desde.month, hasta.day - desde.day
    if d < 0:
        m -= 1
        mes_anterior, anio = (hasta.month - 1 or 12), (hasta.year if hasta.month > 1 else hasta.year - 1)
        d += calendar.monthrange(anio, mes_anterior)[1]
    if m < 0:
        a, m = a - 1, m + 12
    return a, m, d


def sumar_meses(fecha, n):
    anio, mes = fecha.year + (fecha.month - 1 + n) // 12, (fecha.month - 1 + n) % 12 + 1
    return date(anio, mes, min(fecha.day, calendar.monthrange(anio, mes)[1]))


def main():
    valores = ','.join("(date '%s')" % f for f in FECHAS)
    filas = consulta(f"""SELECT c.compra_fechaco, c.compra_valactual, c.compra_sobre, COALESCE(c.compra_valpro, 0), v.d, l.meses, l.valor_mes, l.debe
        FROM dipei.compra c CROSS JOIN (VALUES {valores}) v(d), LATERAL dipei.fn_compra_liquidacion(c.compra_id, v.d) l WHERE {VIGENTES}""")
    malas = 0
    for fechaco, capital, sobre, pagado, fecha, meses_sql, valor_mes_sql, debe_sql in filas:
        fc, fe = date.fromisoformat(fechaco), date.fromisoformat(fecha)
        a, m, d = edad(fc, fe)
        meses = 0 if fc > fe else max(1, a * 12 + m + (1 if d > 0 else 0))
        valor_mes = Decimal(capital) * Decimal(sobre)
        debe = max(Decimal(0), meses * valor_mes - Decimal(pagado))
        malas += (meses, valor_mes, debe) != (int(meses_sql), Decimal(valor_mes_sql), Decimal(debe_sql))
    print(f'§1 liquidación: {len(filas)} cálculos, {malas} diferencias')

    habil = consulta("SELECT COALESCE((SELECT valor FROM dipei.configuracion WHERE clave = 'vencimiento_dia_habil'), '1')")[0][0] == '1'
    festivos = {date.fromisoformat(f[0]) for f in consulta('SELECT fecha FROM dipei.festivo WHERE activo')}
    filas2 = consulta(f"""SELECT c.compra_fechaco, c.compra_fecvenci, k, dipei.fn_vencimiento_mover(c.compra_fechaco, c.compra_fecvenci, k)
        FROM dipei.compra c CROSS JOIN generate_series(0, 3) k WHERE {VIGENTES}""")
    malas2 = 0
    for fechaco, vence, k, resultado in filas2:
        fc = date.fromisoformat(fechaco)
        vn = date.fromisoformat(vence) if vence else fc
        n = int((vn - fc).days / 30.436875 + 0.5) + int(k)  # round() de PostgreSQL: mitad hacia arriba
        r = sumar_meses(fc, max(n, 0))
        while habil and (r.isoweekday() == 7 or r in festivos):
            r += timedelta(days=1)
        malas2 += r != date.fromisoformat(resultado)
    print(f'§2 vencimiento: {len(filas2)} cálculos, {malas2} diferencias')
    sys.exit(1 if malas or malas2 else 0)


if __name__ == '__main__':
    main()
