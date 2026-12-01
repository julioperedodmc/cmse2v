# Métricas de la transacción 6351

Fuente: consulta de solo lectura a SteVe de producción en 192.168.5.18, realizada el 14 de octubre de 2026. Tablas transaction, connector, charge_box y connector_meter_value.

## Equipo y sesión

- Cargador: EPSCBLP56; conector físico 2; connector_pk 4393.
- Fabricante: TCharge. Modelo: NEXT 800-TA2C.
- Número de serie del punto de carga: 0582520260513504.
- Firmware registrado al consultar: 3.65.1;125.25.40.22;125.25.40.22. No se dispone aquí de historial de firmware que confirme la versión durante la sesión.
- Protocolo: ocpp1.6J. Tipo de medidor y descripción: sin información.
- Identificador de autorización (id_tag): A0MML6E6.
- Inicio UTC: 2026-10-09 15:36:21.860000; Bolivia: 11:36:21.860000.
- Fin UTC: 2026-10-09 16:29:29.259000; Bolivia: 12:29:29.259000.
- Recepción del inicio UTC: 2026-10-09 15:36:22.538000.
- Recepción del fin UTC: 2026-10-09 16:29:29.929000.
- Duración calculada: 3187,399 segundos = 53 min 7,399 s.
- Actor del cierre: station. Motivo comunicado: Other; este valor no especifica la causa.
- Contador inicial: 30252400 Wh. Contador final de StopTransaction: 30295990 Wh.
- Energía por diferencia de contadores: 43590 Wh = 43,59 kWh.
- Potencia media por energía/duración: 49,233 kW.

## Mediciones

6370 filas, en 637 instantes distintos, con 10 filas por instante. Intervalo medio 5,008080 s; mínimo 5,006 s; máximo 5,070 s.

Primera muestra UTC: 2026-10-09 15:36:22.387000. Última: 2026-10-09 16:29:27.526000. Las fechas de metricas-6351.json están en UTC, según la zona de sesión MySQL consultada (SYSTEM / UTC).

| Métrica / ubicación | Filas | Inicio | Final | Mínimo | Máximo | Media de muestras |
|---|---:|---:|---:|---:|---:|---:|
| Energy.Active.Import.Register / Outlet (Wh) | 637 | 30252400 | 30295970 | 30252400 | 30295970 | 30275921,099 |
| SoC / EV (%) | 637 | 7 | 80 | 7 | 80 | 46,330 |
| Temperature / Body (°C) | 637 | 36 | 44 | 36 | 44 | 40,024 |
| Temperature / Outlet (°C), dos valores por instante | 1274 | 33 y 30 | 45 y 43 | 30 | 49 | 42,399 |
| Voltage / Outlet (V) | 637 | 277,2 | 323,4 | 277,2 | 324,2 | 304,997 |
| Power.Active.Import / Outlet (W) | 637 | 0 | 33854 | 0 | 76996 | 49225,538 |
| Current.Export / EV (A) | 637 | vacío | vacío | — | — | — |
| Current.Offered / Outlet (A) | 637 | vacío | vacío | — | — | — |
| Power.Active.Export / Outlet (W) | 637 | vacío | vacío | — | — | — |

Todas las filas tienen reading_context=Sample.Periodic, format=Raw y phase=null. Se preservaron todos los campos y todas las filas originales en metricas-6351.json.

## Límites de interpretación

- La batería subió 73 puntos porcentuales. No se consultaron datos del vehículo y no se puede deducir su capacidad útil con precisión de estas lecturas.
- Las dos temperaturas Outlet carecen de identificador de sensor o fase que permita distinguirlas. Sus estadísticas se presentan agrupadas, sin atribuirlas a sensores concretos. Existe una fila idéntica a otra en el conjunto original; se conservó.
- Las 1911 filas de Current.Export, Current.Offered y Power.Active.Export tienen value vacío. No representan valores medidos de cero. No hay una métrica Current.Import en este conjunto.
- La última lectura periódica de energía es 20 Wh inferior al contador de cierre; corresponde a un instante 1,733 s anterior al fin.
- Other no permite determinar si hubo fallo, corte solicitado o finalización por el vehículo. Para diagnosticar la causa se necesitan eventos y logs adicionales.
- El contador acumulado no es energía de esta sesión; la energía de sesión se calcula por diferencia.
