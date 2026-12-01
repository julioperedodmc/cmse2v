# Verificación de H1–H9 en producción

Consultas de solo lectura realizadas el 15 de noviembre de 2026. La captura principal corresponde a las **18:57:36 de Bolivia (22:57:36 UTC)** y la de auditoría a las **19:00:20 (23:00:20 UTC)**. No se modificaron datos, tarifas, servicios ni archivos del servidor. No se enviaron órdenes a cargadores, solicitudes de facturación ni pagos.

Se revisó `stevedb` en MySQL 8.0.46: **11.664 sesiones**, **19.269 movimientos**, 1.749 billeteras, 1.921 tarjetas, las nueve tarifas conservadas y 9.972 transacciones físicas de SteVe. Las sesiones del CMS abarcan del 27/05/2026 al 15/11/2026. Las fechas de las evidencias CSV se conservan en UTC. No se incluyeron nombres, correos, placas, credenciales ni tokens de clientes en la extracción.

Los resultados confirman problemas de historial y persistencia del vehículo, y permiten descartar algunas exposiciones en los registros conservados. **No sustentan un importe global de pérdida ni una orden de cobro o devolución histórica.**

## Estado desplegado y diferencias con el análisis local

La aplicación está configurada en **UTC**, con Laravel v12.67.0 y Carbon 3.13.2. Se compararon hashes de siete archivos relevantes. Coinciden con el checkout el controlador móvil de sesiones, `SyncSteveSessions` y `SteveDataSource`. Difieren `BillingService`, `MonitorActiveTransactions`, `ChargingSession` y `Tariff`: se conservaron copias de estos cuatro archivos y se revisaron sus diferencias. Las diferencias incluyen cambios para concesionarias, parqueo y moneda; no corrigen los caminos de H1–H9 aquí señalados. Este contraste verifica los archivos en disco, no una imagen del código que ya tengan cargado los procesos PHP de larga duración.

La tarifa de noviembre fue actualizada el **13/11 a las 15:02:06 de Bolivia**. Sus bloques actuales son 00:00:00–06:59:59, 07:00:00–17:59:59, 18:00:00–22:59:59 y 23:00:00–23:59:59. Por tanto, la descripción antigua del hueco de un minuto ya no representa su configuración vigente. El algoritmo de intervalos conservado en disco aún deja un segundo entre esos límites. No se reestimó aquí la pérdida histórica por huecos de tarifa, que es un problema anterior y separado de H9.

## Resultados por hallazgo

| Hallazgo | Evidencia actual | Conclusión y límite |
|---|---|---|
| **H1 · cierre financiero** | Las **9.968 `Completed`** tienen `financial_locked_at`; en todas coincide `total_cost` con `debited_amount` dentro de 0,01. Hay **22 `CreditStopped`** sin cierre, además de tres cargas activas al corte. | No aparece el patrón `Completed` sin marca de cierre o con delta final pendiente. La marca sigue escribiéndose antes de finalizar: su presencia no prueba por sí sola el débito ni la factura. Los casos especiales se detallan abajo. |
| **H2 · recargo por tiempo** | Las **nueve tarifas** tienen el recargo deshabilitado. Las **8.430 sesiones completadas con copia completa de tarifa** también lo guardan deshabilitado; las otras 1.538 tienen una copia incompleta. Todas las sesiones tienen `time_fee = 0`. La reproducción pura con Carbon desplegado devuelve 0 para el caso que debería dar 180 Bs. | El defecto existe, pero **no se identifica una deuda histórica por este concepto**: el recargo estaba deshabilitado en las configuraciones disponibles. Las copias incompletas impiden asegurar cada configuración histórica. |
| **H3 · autorización de parada** | El controlador desplegado coincide con el local: al recibir `transaction_id` explícito omite la búsqueda por propietario y estación. Se analizaron **56.669 `STOP_REQUEST`**. | Vulnerabilidad presente en el código desplegado. **No se demuestra abuso** con esta auditoría: el registro no distingue la ruta de origen y mezcla identificadores de usuarios móviles con los de operadores remotos. No se intentó parar una sesión ajena. |
| **H4 · tarifa guardada** | El cálculo desplegado sigue leyendo la relación de tarifa actual. **38 sesiones** tienen precios en su copia que difieren de los precios actuales. En **una** sesión difieren además el precio de su copia y el del desglose cobrado. Hay **12 sesiones** cuyo intervalo cruza el último `updated_at` de su tarifa; seis corresponden al cambio de noviembre. | La exposición es real. Los 38 casos no equivalen a 38 cobros erróneos: una copia puede conservar correctamente un precio anterior. El único desacuerdo directo debe revisarse; los cambios de horario y las copias incompletas impiden fijar un total histórico fiable. |
| **H5 · movimientos reescritos** | **532 cargas móviles completadas** tienen una recarga creada durante su intervalo. En un subconjunto verificable de **451 cargas, pertenecientes a 217 billeteras**, un `CHARGE` seguido inmediatamente por una `RECHARGE` de igual billetera y moneda no satisface la ecuación cronológica de saldos. | **Inconsistencia cronológica confirmada**. No representa por sí sola dinero perdido: se comparan los saldos posteriores de registros que han sido actualizados en momentos distintos. No se suman estas diferencias como pérdida. |
| **H6 · límite de 20 cierres** | El límite sigue en el código. Todos los **9.972 identificadores físicos** tienen algún registro CMS; hay 9.969 transacciones físicas terminadas y tres abiertas. | No hay identificadores físicos completamente ausentes del CMS al corte. Eso no prueba que se procesaran todos los cierres correctamente: existen referencias colisionadas y estados `CreditStopped`. Sin historia de ejecuciones y caídas no se puede atribuir una omisión concreta al límite de 20. |
| **H7 · estimación de la app** | El controlador desplegado conserva el cálculo con precio único y el descarte de valores cero. **832 cargas completadas** tienen energía repartida entre más de un bloque en su desglose final. | La diferencia de cálculo existe y esas cargas tuvieron exposición al cruce de bloques. **No se conserva el importe que la app mostró en cada momento**, por lo que no se cuantifica una diferencia histórica de pantalla ni una pérdida financiera por H7. |
| **H8 · vehículo** | **Ninguna de las 11.664 sesiones** tiene `vehicle_id`, marca, modelo o placa. El controlador envía esos atributos y el modelo desplegado sigue omitiéndolos en `$fillable`. Hay **9.501 cargas móviles completadas**; en 9.333, de 1.291 usuarios, existe actualmente un vehículo registrado con fecha anterior al inicio. La restricción de vehículo está activada hoy. | **Ausencia de persistencia confirmada** y defecto presente. No puede asegurarse qué vehículo seleccionó cada cliente históricamente, ni que la restricción estuviera activada siempre. No debe asignarse retrospectivamente el vehículo actual del perfil. |
| **H9 · intervalo de varios días** | La sesión más larga conservada dura **4 h 39 min 1 s**. Ninguna sesión cerrada excede la ventana de días que contempla el algoritmo. La reproducción sintética con el método desplegado asigna 72 de 96 kWh. | El defecto está presente, pero **no se identifican sesiones reales expuestas a su límite de días** en los datos conservados. Los huecos entre bloques son otro defecto y no se cuentan aquí como H9. |

## Casos que requieren revisión antes de regularizar

### Cierre y referencias: no volver a cobrar por una discrepancia de enlace

De las 22 sesiones `CreditStopped`, **13 tienen una fecha de inicio incompatible con la transacción física que hoy ocupa su identificador**. Las otras nueve sí coinciden en identificador y fecha aproximada: tres tienen energía cero y seis suman **0,32 kWh**, con costo y débito registrados en cero. Las seis corresponden a tarjetas físicas. Son inicios breves detenidos por crédito y no se califican automáticamente como deuda. Además, sus sesiones están etiquetadas como USD mientras la tarifa correspondiente está en BOB: no debe calcularse una regularización ignorando esa discrepancia.

En el cruce por identificador numérico hay **21 sesiones** con fecha inicial distinta en más de 60 segundos a la transacción física actual: 13 `CreditStopped` y ocho `Completed`. El identificador por sí solo no es una identidad histórica fiable.

Al comparar el débito acumulado de cada `Completed` con los movimientos `CHARGE`/devolución que conservan su referencia y usuario, hay **40 excepciones de enlace**: 20 sesiones renombradas con `OLD-COLLISION` y 20 sin usuario ni tarjeta actuales. Las otras **9.928** coinciden dentro de 0,01. Una referencia renombrada puede haber dejado el movimiento enlazado al identificador original; un usuario eliminado puede explicar la falta de un vínculo actual. Por eso estas 40 excepciones **no prueban 40 cobros omitidos**, y `debited_amount` no sustituye la evidencia del movimiento ni del saldo.

Archivos: [credit-stopped.csv](credit-stopped.csv), [physical-identity-mismatches.csv](physical-identity-mismatches.csv), [ledger-link-review.csv](ledger-link-review.csv).

### Tarifa: una discrepancia directa de precio

La sesión **27 / Tx 26**, iniciada el 29/05, guarda precio de bloque 2 de **1,773 Bs/kWh**, mientras su desglose usa **1,77 Bs/kWh** para 48,1 kWh. La diferencia aritmética sobre esas cantidades es **−0,1443 Bs**: el desglose cobra menos que lo que resultaría usando esa copia. Es una discrepancia nominal, no una instrucción de recobro, y requiere verificar la regla de precio vigente y las cantidades sin redondear antes de decidir una corrección.

No se encontraron cambios de `App\Models\Tariff` en la consulta específica a `activity_log`. `updated_at` no identifica los campos que cambiaron, puede ser posterior a otros cambios y no prueba el instante efectivo de aplicación. Por eso los 12 intervalos cruzados se entregan como candidatos, no como cobros erróneos demostrados.

Archivos: [snapshot-rate-differences.csv](snapshot-rate-differences.csv), [snapshot-vs-current-prices.csv](snapshot-vs-current-prices.csv), [sessions-spanning-tariff-update.csv](sessions-spanning-tariff-update.csv).

### Historial: ejemplo verificable de H5

En la billetera **75**, el consumo **19874**, asociado a la Tx **9928**, conserva fecha de creación 15/11 15:58:54 UTC, importe −60,40 Bs y `balance_after` 51,65 Bs, actualizado al cierre 16:37:35 UTC. La recarga siguiente **19880** se creó a las 16:29:45, quedó actualizada a las 16:36:10 y registra +50 Bs con saldo posterior 53,14 Bs.

Al leerlos en orden de creación, el saldo esperado tras la recarga sería **51,65 + 50 = 101,65 Bs**, distinto del registrado. El consumo anterior muestra ya un saldo de cierre posterior a esa recarga: no es una instantánea del saldo en su fecha original. El caso confirma la pérdida de coherencia cronológica, **no una falta de 48,51 Bs en la billetera**.

El subconjunto de 451 exige movimientos consecutivos de la misma billetera y moneda, consumo móvil, recarga positiva completada dentro de la sesión según las marcas disponibles y actualización del consumo posterior a la recarga. `updated_at` no equivale necesariamente al instante de pago ni sustituye una auditoría de cada cambio. El conjunto de 532 usa la fecha de creación de la recarga y es una población de exposición más amplia.

Archivo: [chronological-ledger-discrepancies.csv](chronological-ledger-discrepancies.csv). Los desfases no deben sumarse ni usarse para ajustar saldos.

### Órdenes de parada: identidad ambigua

De las 56.669 solicitudes, 51.901 no tienen operador informado y se registran como sistema. En 4.575 coincide numéricamente el emisor con el propietario actual de la sesión y en 193 difiere. **Ninguno de estos dos cruces demuestra identidad de persona o autorización**, porque `operator_id` se reutiliza para usuarios móviles y operadores remotos; además, `SteveService::getOperatorName` consulta `remote_operators`. Los registros no guardan la ruta HTTP que originó cada orden ni permisos históricos.

Los 193 casos requieren revisión, sin calificarlos como ataques. La prioridad es corregir la autorización y registrar de forma inequívoca emisor, tipo de identidad, ruta, sesión, estación y permiso aplicado. Archivo: [stop-identity-review.csv](stop-identity-review.csv).

## Propuesta de regularización y orden de trabajo

1. **Correcciones hacia adelante:** proteger la parada ajena, asegurar cierre financiero atómico e idempotente, usar la tarifa guardada y movimientos inmutables, persistir el vehículo y unificar la estimación. Corregir H2 y H9 aunque no aparezca importe histórico regularizable en este corte.
2. **Revisión manual de cierres:** conciliar las 22 `CreditStopped`, las colisiones de identidad y las 40 excepciones de enlace con referencias originales, pagos y movimientos conservados. Estas listas se solapan y no se suman. No reejecutar el cierre para todas ni retirar las marcas financieras en bloque.
3. **Historial de H5:** conservar una copia de la evidencia anterior al cambio. Reconstruir la presentación cronológica únicamente donde haya respaldo de los débitos intermedios. No inventar saldos históricos ni abonar el desfase de `balance_after`. Solo si se demuestra un saldo final incorrecto, proponer un movimiento compensatorio específico.
4. **Tarifas:** revisar el desacuerdo de precio y los intervalos cruzados. Antes de cualquier corrección económica, fijar la versión histórica demostrable, energía, moneda, descuentos, factura y movimientos ya aplicados. Las copias incompletas no deben reemplazarse por la tarifa actual.
5. **Vehículos:** preservar los datos nuevos correctamente. Recuperar datos antiguos solo si existe evidencia de la selección concreta; tener hoy un vehículo en el perfil no basta. Los casos sin respaldo permanecen sin asignación histórica.
6. **H2 y H9:** no se propone cobrar importes antiguos a partir de estas pruebas. Para H2 la configuración disponible deshabilita el cargo; para H9 no hay sesiones que alcancen el límite defectuoso de días.

La ejecución de devoluciones, recobros, cambios de movimientos, reasignación de referencias o actualización de vehículos queda pendiente de una decisión específica con lista de casos y respaldo. Esta revisión no ejecutó ninguna regularización.

## Evidencia y reproducibilidad

- [summary.json](summary.json): conteos calculados automáticamente.
- [source-comparison.json](source-comparison.json): hashes de archivos desplegados y locales; copias de los cuatro diferentes en `deployed-source/`.
- `evidence.json.gz`: captura principal reducida a campos necesarios, sin secretos de conexión.
- `additional.json.gz`: auditoría de paradas, identidades y pruebas puras de Carbon/reparto; captura separada de la principal.
- [analyze.py](analyze.py): análisis local reproducible, sin conexión a producción.
- `collect.php`, `collect_additional.php`, `read_schema.php` y `read_tariff_history.php`: consultas reproducibles que leen las credenciales dentro del contenedor, sin copiarlas ni mostrarlas. Usan transacciones `READ ONLY`, aislamiento repetible y límite de tiempo por consulta.

No se arrancó Laravel ni se ejecutaron sus servicios de cobro, tareas, notificaciones o sincronización. Las reproducciones de H2/H9 son cálculos puros con autoload y modelos en memoria, sin escrituras. No se consultó la pasarela Libélula ni se verificó recepción de facturas en SAP. El inventario actual no recupera filas eliminadas, logs no conservados ni el estado visual histórico de la app. Los resultados describen las capturas indicadas y no garantizan que el sistema haya permanecido igual después.
