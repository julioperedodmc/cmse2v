# Revisión integral de CMS E2V

Fecha: 15 de noviembre de 2026. Checkout: `af891c4c5a31342c60d78423b2fb3c26521f1a63` y archivos locales presentes. Implementación y despliegue de correcciones: pendientes.

Se revisaron los módulos del proyecto completo y sus contratos: autenticación, API móvil, usuarios/roles, panel Filament, empresas, vehículos, tarjetas/billeteras, cobro, tarifas, SteVe, SAP, reportes, promociones/notificaciones, esquema, frontend, dependencias y despliegue. Se usó el grafo para el inventario y relaciones, y se contrastó con el código actual.

Esta revisión amplía el plan de billeteras y tarjetas. No equivale a leer cada byte de los 570 archivos versionados: los binarios, paquetes de actualización, assets de terceros y scripts históricos tuvieron inventario/comprobaciones dirigidas, no una auditoría semántica exhaustiva. No se auditó el interior de cada dependencia de terceros. La revisión es de fuente local y pruebas aisladas, no una confirmación del estado de producción.

## Cobertura y comprobaciones

| Área | Alcance y resultado |
|---|---|
| Inventario | 570 archivos versionados; 155 entradas bajo app, 19 controladores, 13 policies, 8 servicios, 25 modelos y 71 entradas de Filament. Los conteos de directorios se solapan. |
| Rutas | 132 rutas registradas, 57 de API; contraste de middleware en las entradas críticas. |
| PHP | 425 archivos PHP versionados fuera de vendor y storage revisados con php -l. 423 pasan; public/debug-db.php y public/test-db.php tienen errores de sintaxis en línea 3. No se ejecutaron scripts de reparación, limpieza ni instalación. |
| Esquema | Las 78 migraciones se ejecutan durante las pruebas con SQLite en memoria; contraste de columnas y relaciones con los flujos revisados. Esto no verifica DDL, collation, bloqueos ni rendimiento de MySQL/MariaDB. |
| Suite existente | 9 pruebas, 22 aserciones: pasan con entorno de prueba y clave sintética. Son pruebas de ejemplo, validación de entrada Apple y webhook Libélula; no cubren el conjunto del producto. |
| Diagnóstico añadido | 18 pruebas, 50 aserciones: pasan reproduciendo los defectos, no demostrando su corrección. Incluyen HTTP falso y datos sintéticos, Livewire y SQLite en memoria. Se adjuntan fuera de tests/ para no confundirlas con regresiones de comportamiento deseado. |
| Frontend | npm ci --ignore-scripts completó; npm run build falla al resolver laravel-echo. No hubo cambios en package.json ni locks. |
| Dependencias | Auditorías de los locks de Composer y npm; archivos JSON adjuntos. Los avisos no equivalen a vulnerabilidades explotables demostradas. |
| Despliegue | Revisión de Dockerfile, ambos compose, nginx y scripts. No se construyó ni desplegó una imagen, ni se ejecutó el instalador. |
| Producción/dispositivos | Sin consultas ni cambios de producción, sin órdenes reales a cargadores y sin pruebas en app móvil/dispositivo. No hay importes de pérdida cuantificados en esta revisión. |

Las pruebas se ejecutaron con APP_ENV=testing, SQLite :memory:, credenciales sintéticas, correo y cola en memoria/síncronos y llamadas HTTP simuladas o bloqueadas. Para la conexión SteVe se configuró también SQLite temporal en las pruebas diagnósticas. Los archivos secretos solo se verificaron por ubicación, cabeceras y presencia de campos; no se probaron ni se transcriben sus valores.

## Relación con el plan anterior

Los problemas originales y H1–H9 siguen documentados en el [plan de billeteras y tarjetas](/Users/julio/Projects/cmse2v/outputs/plan-billeteras-tarjetas/plan.html). Esta revisión no los considera corregidos. R15 amplía H1 con el efecto de volver a importar una sesión cerrada. Los reportes públicos ya estaban en la etapa 0 y no se cuentan de nuevo como un hallazgo independiente. Los demás puntos identifican rutas o causas concretas que conviene incorporar al trabajo del proyecto.

## Hallazgos priorizados

| ID | Prioridad | Hallazgo | Evidencia |
|---|---|---|---|
| R01 | Crítica | Un cliente puede acreditarse saldo sin pagar | Reproducido con SQLite y HTTP bloqueado |
| R02 | Crítica | Un fallo de factura puede terminar en un segundo descuento | Reproducido con respuestas HTTP simuladas |
| R03 | Crítica | staff_admin puede crear un super_admin | Reproducido mediante Livewire y el formulario real |
| R04 | Alta | Clientes comunes pueden consultar y modificar marcas de sincronización SAP | Reproducido a través de las rutas HTTP |
| R05 | Alta | Scripts públicos modifican registros contables sin autenticación | Confirmado por código y ubicación; no ejecutados |
| R06 | Alta | El login remoto restaura contraseñas predeterminadas | Reproducido en la base temporal |
| R07 | Alta | Claves privadas y configuración con secretos están versionadas | Confirmado mediante inventario Git; valores omitidos |
| R08 | Alta | Google Login acepta un token destinado a otra aplicación | Reproducido con tokeninfo simulado |
| R09 | Alta | Login y recuperación por PIN carecen de límite de intentos | Confirmado en código y middleware de rutas |
| R10 | Media | Restablecer la contraseña conserva accesos anteriores | Reproducido con un token Sanctum previo |
| R11 | Alta | El recurso de estaciones permite editar sin permiso de infraestructura | Reproducido en las comprobaciones reales del recurso |
| R12 | Alta | La parada del control remoto usa columnas y estados incompatibles | Esquema temporal y camino HTTP comprobados; MySQL no ejecutado |
| R13 | Alta | La sincronización reactiva estaciones deshabilitadas | Reproducido ejecutando el comando con fuente simulada |
| R14 | Media | La selección de Redis está anulada en el código | Confirmado por lectura de la implementación |
| R15 | Alta | Reprocesar históricos puede poner en cero una sesión ya cobrada | Confirmado por código; ampliación del hallazgo H1 del plan |
| R16 | Alta | El comando de reintento puede facturar consumos ya cubiertos al recargar | Reproducido con BillingService simulado |
| R17 | Media | El checkout envía CI aunque el cliente elija NIT | Reproducido inspeccionando el payload HTTP simulado |
| R18 | Media | Los endpoints PDF dependen de un paquete ausente | Ausencia confirmada en composer.lock y autoload local |
| R19 | Alta | El frontend no compila con las dependencias declaradas | Reproducido tras npm ci --ignore-scripts |
| R20 | Alta | La imagen PHP omite GD, exigido por una dependencia de producción | Contrato Dockerfile/composer.lock confirmado; imagen no construida |
| R21 | Alta | El instalador cambia la base de las rutas de Docker Compose | Confirmado por resolución de rutas; instalador no ejecutado |
| R22 | Alta | Los manifiestos no levantan todos los procesos necesarios | Confirmado en los dos compose versionados; estado remoto no verificado |
| R23 | Media | Una promoción programada se envía antes de su fecha | Reproducido con notificaciones simuladas |
| R24 | Media | Los reportes mezclan monedas o eligen solo la última | Confirmado por las consultas y el esquema multimoneda |
| R25 | Media | El resumen ejecutivo publica energía como ingreso total | Confirmado por asignación de la respuesta |
| R26 | Media | El reporte de saldos suma de nuevo las devoluciones de sobrecobro | Confirmado por la fórmula; impacto real pendiente |
| R27 | Alta | Los locks incluyen dependencias con avisos de seguridad | Auditorías actuales de Composer y npm |
| R28 | Media | El límite de crédito postpago no se aplica durante la carga | Reproducido en el servicio de débito |
| R29 | Media | La página de retorno de pago refleja entrada dentro de JavaScript | Reproducido inspeccionando la respuesta, sin ejecutar JavaScript |
| R30 | Media | Los filtros temporales y los escritores no siguen una convención uniforme | Confirmado por código; efecto según APP_TIMEZONE y datos desplegados |
| R31 | Media | Las migraciones no crean la tabla de notificaciones de Laravel | Reproducido tras migrar SQLite desde cero |

### R01 · Crítica · Un cliente puede acreditarse saldo sin pagar

La ruta autenticada POST /api/v1/mobile/wallet/topup acepta el importe, incrementa la billetera y crea RECHARGE COMPLETED sin comprobar un pago ni exigir un permiso de caja. La prueba pasó de saldo 0 a 100 sin enviar ninguna petición HTTP. El límite de 10.000 es por petición y no soluciona la falta de autorización.

**Evidencia:** Reproducido con SQLite y HTTP bloqueado.

**Corrección propuesta:** Retirar esta capacidad de la API de clientes o convertirla en solicitud pendiente. Acreditar únicamente contra un pago confirmado e idempotente; cualquier operación manual debe tener autorización propia y auditoría.

**Fuente:** [app/Http/Controllers/Api/V1/Mobile/WalletController.php:122](/Users/julio/Projects/cmse2v/app/Http/Controllers/Api/V1/Mobile/WalletController.php:122), [routes/api.php:74](/Users/julio/Projects/cmse2v/routes/api.php:74).

### R02 · Crítica · Un fallo de factura puede terminar en un segundo descuento

createPayment reutiliza el movimiento CHARGE para emitir la factura. Si falla la petición, markFailed cambia ese movimiento ya cobrado a FAILED. Una confirmación posterior pasa por markCompleted y suma otra vez su importe negativo a la billetera. Prueba: saldo 90 tras un consumo ya descontado; falla la factura, llega confirmación y el saldo baja a 80. Además se reemplaza metadata del movimiento.

**Evidencia:** Reproducido con respuestas HTTP simuladas.

**Corrección propuesta:** Separar el estado de emisión fiscal del estado del movimiento contable. Un consumo confirmado no debe volver a aplicarse por reintentar una factura. Conservar metadata y registrar intentos de factura por separado.

**Fuente:** [app/Services/LibelulaPaymentService.php:216](/Users/julio/Projects/cmse2v/app/Services/LibelulaPaymentService.php:216), [app/Services/LibelulaPaymentService.php:513](/Users/julio/Projects/cmse2v/app/Services/LibelulaPaymentService.php:513), [app/Services/LibelulaPaymentService.php:840](/Users/julio/Projects/cmse2v/app/Services/LibelulaPaymentService.php:840), [app/Services/BillingService.php:777](/Users/julio/Projects/cmse2v/app/Services/BillingService.php:777).

### R03 · Crítica · staff_admin puede crear un super_admin

El recurso de usuarios permite entrar y crear a staff_admin. Su selector de roles expone todos los roles sin filtrar ni autorizar su asignación. La prueba creó desde ese formulario un usuario con super_admin. La protección de edición de usuarios que ya son super_admin no impide esta vía.

**Evidencia:** Reproducido mediante Livewire y el formulario real.

**Corrección propuesta:** Autorizar expresamente los roles asignables en el servidor para crear y actualizar. Reservar super_admin y la gestión de roles privilegiados al superadministrador.

**Fuente:** [app/Filament/Resources/UserResource.php:28](/Users/julio/Projects/cmse2v/app/Filament/Resources/UserResource.php:28), [app/Filament/Resources/UserResource.php:71](/Users/julio/Projects/cmse2v/app/Filament/Resources/UserResource.php:71), [app/Policies/UserPolicy.php:33](/Users/julio/Projects/cmse2v/app/Policies/UserPolicy.php:33).

### R04 · Alta · Clientes comunes pueden consultar y modificar marcas de sincronización SAP

El grupo /api/v1/sap usa solo auth:sanctum. Con un usuario común, las pruebas obtuvieron el correo de otro cliente en export y marcaron a ese cliente como sincronizado. La API exporta clientes, movimientos y sesiones globales.

**Evidencia:** Reproducido a través de las rutas HTTP.

**Corrección propuesta:** Usar identidad de integración y permisos o capacidades específicos, con comprobación en ambos endpoints. Limitar y auditar los ids que se marcan sincronizados.

**Fuente:** [routes/api.php:126](/Users/julio/Projects/cmse2v/routes/api.php:126), [app/Http/Controllers/Api/V1/Sap/SapExportController.php:29](/Users/julio/Projects/cmse2v/app/Http/Controllers/Api/V1/Sap/SapExportController.php:29), [app/Http/Controllers/Api/V1/Sap/SapExportController.php:52](/Users/julio/Projects/cmse2v/app/Http/Controllers/Api/V1/Sap/SapExportController.php:52).

### R05 · Alta · Scripts públicos modifican registros contables sin autenticación

public/fix-prefix.php y public/fix-transactions.php arrancan Laravel y ejecutan UPDATE sobre movimientos sin comprobar sesión, permiso ni método HTTP. Al estar dentro del directorio público pueden ejecutarse directamente si el servidor los publica; no pasan por los middleware de routes/api.php. El proxy versionado dirige todas las rutas a artisan serve. La exposición efectiva del servidor actual no se comprobó.

**Evidencia:** Confirmado por código y ubicación; no ejecutados.

**Corrección propuesta:** Sacar estas tareas del directorio público y convertirlas en comandos administrativos con precondiciones, modo de prueba y auditoría. Revisar si se accedió a ellas antes de corregir datos.

**Fuente:** [public/fix-prefix.php:13](/Users/julio/Projects/cmse2v/public/fix-prefix.php:13), [public/fix-transactions.php:14](/Users/julio/Projects/cmse2v/public/fix-transactions.php:14), [nginx/conf.d/default.conf:9](/Users/julio/Projects/cmse2v/nginx/conf.d/default.conf:9).

### R06 · Alta · El login remoto restaura contraseñas predeterminadas

showLogin y login invocan ensureDefaultUsersExist, que hace updateOrInsert con contraseñas literales para cinco operadores. Abrir el login vuelve a reemplazar una contraseña previamente cambiada. También hay autenticación alternativa mediante usuario y contraseña en la URL, sin regeneración explícita de sesión al autenticar.

**Evidencia:** Reproducido en la base temporal.

**Corrección propuesta:** Crear operadores una sola vez mediante un proceso administrativo, retirar credenciales literales y el acceso mediante URL, rotar las claves afectadas y regenerar la sesión al autenticar.

**Fuente:** [app/Http/Controllers/RemoteControlController.php:16](/Users/julio/Projects/cmse2v/app/Http/Controllers/RemoteControlController.php:16), [app/Http/Controllers/RemoteControlController.php:65](/Users/julio/Projects/cmse2v/app/Http/Controllers/RemoteControlController.php:65), [app/Http/Controllers/RemoteControlController.php:152](/Users/julio/Projects/cmse2v/app/Http/Controllers/RemoteControlController.php:152).

### R07 · Alta · Claves privadas y configuración con secretos están versionadas

Git incluye dos archivos de clave privada en nginx/ssl, .env.fixed y un respaldo de entorno en deploy-backups. Se verificaron las cabeceras de clave privada y campos de configuración no vacíos, sin publicar sus valores ni probar su vigencia. También existen credenciales de respaldo literales en servicios y se registra el payload de Libélula con appkey. Una regla .gitignore nueva no quita archivos ya versionados.

**Evidencia:** Confirmado mediante inventario Git; valores omitidos.

**Corrección propuesta:** Inventariar y rotar los secretos vigentes afectados; retirar claves y entornos de futuros paquetes y del repositorio según el procedimiento acordado. Usar configuración obligatoria sin claves de respaldo y ocultar secretos de los logs.

**Fuente:** [.gitignore:1](/Users/julio/Projects/cmse2v/.gitignore:1), [app/Services/SteveService.php:58](/Users/julio/Projects/cmse2v/app/Services/SteveService.php:58), [app/Services/LibelulaPaymentService.php:194](/Users/julio/Projects/cmse2v/app/Services/LibelulaPaymentService.php:194), [app/Models/SystemSetting.php:56](/Users/julio/Projects/cmse2v/app/Models/SystemSetting.php:56).

### R08 · Alta · Google Login acepta un token destinado a otra aplicación

Se consulta tokeninfo, pero la validación de aud está comentada. Una respuesta con correo de un usuario existente y audiencia ajena generó un token de sesión del CMS. Tampoco se exige email_verified en este camino. La prueba usó datos sintéticos, no un token real de un tercero.

**Evidencia:** Reproducido con tokeninfo simulado.

**Corrección propuesta:** Verificar audiencia permitida, emisor, expiración y correo verificado antes de vincular o autenticar. Mantener una identidad estable por proveedor y reglas explícitas de vinculación.

**Fuente:** [app/Http/Controllers/Api/V1/Mobile/AuthController.php:173](/Users/julio/Projects/cmse2v/app/Http/Controllers/Api/V1/Mobile/AuthController.php:173).

### R09 · Alta · Login y recuperación por PIN carecen de límite de intentos

Las rutas de login, envío de PIN y reset tienen únicamente el grupo api, sin throttle ni RateLimiter de aplicación. El PIN tiene seis dígitos y vigencia de 15 minutos, pero los intentos fallidos no se cuentan ni invalidan el desafío. El throttle del broker configurado en auth.php no se aplica a este reset implementado manualmente. No se hizo fuerza bruta.

**Evidencia:** Confirmado en código y middleware de rutas.

**Corrección propuesta:** Limitar por cuenta e IP, con contador por desafío, caducidad y bloqueo temporal; aplicar también un intervalo mínimo entre envíos. No depender únicamente de una protección externa no documentada.

**Fuente:** [routes/api.php:29](/Users/julio/Projects/cmse2v/routes/api.php:29), [app/Http/Controllers/Api/V1/Mobile/AuthController.php:446](/Users/julio/Projects/cmse2v/app/Http/Controllers/Api/V1/Mobile/AuthController.php:446), [app/Http/Controllers/Api/V1/Mobile/AuthController.php:494](/Users/julio/Projects/cmse2v/app/Http/Controllers/Api/V1/Mobile/AuthController.php:494).

### R10 · Media · Restablecer la contraseña conserva accesos anteriores

resetPassword cambia la contraseña y elimina el PIN, pero deja activos los tokens personales existentes. La prueba mantuvo un token creado antes del reset. El cambio desde perfil también conserva esos tokens.

**Evidencia:** Reproducido con un token Sanctum previo.

**Corrección propuesta:** Revocar los tokens y sesiones que corresponda al recuperar una cuenta; definir explícitamente la política para el cambio ordinario de contraseña y permitir revisar dispositivos.

**Fuente:** [app/Http/Controllers/Api/V1/Mobile/AuthController.php:537](/Users/julio/Projects/cmse2v/app/Http/Controllers/Api/V1/Mobile/AuthController.php:537), [app/Http/Controllers/Api/V1/Mobile/AuthController.php:419](/Users/julio/Projects/cmse2v/app/Http/Controllers/Api/V1/Mobile/AuthController.php:419).

### R11 · Alta · El recurso de estaciones permite editar sin permiso de infraestructura

StationResource devuelve true en canEdit y canDelete y no limita su consulta por empresa. La policy existente de Station corresponde a App\Models\Steve\Station, no al modelo App\Models\Station de este recurso. Un enterprise_admin sin permisos de estaciones superó canViewAny y canEdit en la prueba.

**Evidencia:** Reproducido en las comprobaciones reales del recurso.

**Corrección propuesta:** Asociar una policy al modelo correcto, quitar los permisos incondicionales y definir el alcance por empresa para cuentas corporativas. Validar también las acciones de sus conectores.

**Fuente:** [app/Filament/Resources/StationResource.php:25](/Users/julio/Projects/cmse2v/app/Filament/Resources/StationResource.php:25), [app/Policies/Steve/StationPolicy.php:5](/Users/julio/Projects/cmse2v/app/Policies/Steve/StationPolicy.php:5), [app/Models/User.php:21](/Users/julio/Projects/cmse2v/app/Models/User.php:21).

### R12 · Alta · La parada del control remoto usa columnas y estados incompatibles

La consulta usa charging_sessions.charge_box_id, que no existe en las migraciones del CMS, compara CHARGING en vez de Active y confunde el número OCPP del conector con su id interno. Después pretende guardar finished_at, también ajeno al modelo. En SQLite se confirmó la columna ausente y que el camino no envía orden; MySQL debería rechazar la columna. La aceptación de una orden tampoco confirma el fin físico.

**Evidencia:** Esquema temporal y camino HTTP comprobados; MySQL no ejecutado.

**Corrección propuesta:** Buscar por station_id y por la relación al conector, usar estados del CMS y esperar confirmación de SteVe antes del cierre financiero.

**Fuente:** [app/Http/Controllers/RemoteControlController.php:115](/Users/julio/Projects/cmse2v/app/Http/Controllers/RemoteControlController.php:115), [database/migrations/2026_02_05_000008_create_charging_sessions_table.php:12](/Users/julio/Projects/cmse2v/database/migrations/2026_02_05_000008_create_charging_sessions_table.php:12).

### R13 · Alta · La sincronización reactiva estaciones deshabilitadas

SyncSteveStatus actualiza cada estación con is_active=true y name="Station ..." aunque ya exista. La prueba cambió una estación deshabilitada a habilitada y reemplazó su nombre. StationController ejecuta ese comando al listar estaciones, de modo que una consulta de la app puede provocar esos cambios.

**Evidencia:** Reproducido ejecutando el comando con fuente simulada.

**Corrección propuesta:** Separar los campos operativos importados de los administrativos. Aplicar nombre y habilitación predeterminados solo al crear, y sacar la sincronización completa de la petición de lectura.

**Fuente:** [app/Console/Commands/SyncSteveStatus.php:46](/Users/julio/Projects/cmse2v/app/Console/Commands/SyncSteveStatus.php:46), [app/Http/Controllers/Api/V1/Mobile/StationController.php:25](/Users/julio/Projects/cmse2v/app/Http/Controllers/Api/V1/Mobile/StationController.php:25).

### R14 · Media · La selección de Redis está anulada en el código

SteveDataSource::source devuelve siempre mysql. Las opciones STEVE_DATA_SOURCE y STEVE_FORCE_REDIS_READS, el README y gran parte del código Redis no gobiernan las lecturas. Un despliegue configurado para Redis continúa dependiendo de MySQL.

**Evidencia:** Confirmado por lectura de la implementación.

**Corrección propuesta:** Restablecer una selección explícita y verificable, o retirar la opción hasta soportarla. Añadir una comprobación de arranque que indique la fuente efectiva y validar ambos modos.

**Fuente:** [app/Services/SteveDataSource.php:40](/Users/julio/Projects/cmse2v/app/Services/SteveDataSource.php:40), [config/steve.php:12](/Users/julio/Projects/cmse2v/config/steve.php:12).

### R15 · Alta · Reprocesar históricos puede poner en cero una sesión ya cobrada

El updateOrCreate de SyncSteveSessions escribe total_cost=0, tarifa y propietario actuales incluso cuando encuentra una sesión existente. No respeta financial_locked_at. Con --since o una resincronización, una sesión financieramente cerrada puede perder su total publicado sin cambiar el descuento real. El monitor omite las sesiones Completed. La colisión de transaction_id solo se advierte en ese comando y después se actualiza la misma clave.

**Evidencia:** Confirmado por código; ampliación del hallazgo H1 del plan.

**Corrección propuesta:** Impedir que la importación operativa reescriba campos financieros cerrados. Identificar transacciones por origen y generación de SteVe, y separar importación de reconstrucción financiera autorizada.

**Fuente:** [app/Console/Commands/SyncSteveSessions.php:110](/Users/julio/Projects/cmse2v/app/Console/Commands/SyncSteveSessions.php:110), [app/Console/Commands/SyncSteveSessions.php:124](/Users/julio/Projects/cmse2v/app/Console/Commands/SyncSteveSessions.php:124), [app/Console/Commands/MonitorActiveTransactions.php:96](/Users/julio/Projects/cmse2v/app/Console/Commands/MonitorActiveTransactions.php:96).

### R16 · Alta · El comando de reintento puede facturar consumos ya cubiertos al recargar

billing:retry-invoices toma toda sesión Completed sin invoice_url y llama triggerInvoice sin respetar la política recharge. En esa política es normal que una sesión no tenga factura propia porque el dinero se facturó al entrar. La prueba confirmó la llamada bajo recharge; no emitió una factura externa.

**Evidencia:** Reproducido con BillingService simulado.

**Corrección propuesta:** Reintentar únicamente obligaciones fiscales pendientes registradas expresamente, conservando la política aplicada al dinero y la idempotencia. No deducir que hay una factura pendiente solo por una URL vacía.

**Fuente:** [app/Console/Commands/RetryInvoicing.php:20](/Users/julio/Projects/cmse2v/app/Console/Commands/RetryInvoicing.php:20), [app/Services/BillingService.php:627](/Users/julio/Projects/cmse2v/app/Services/BillingService.php:627).

### R17 · Media · El checkout envía CI aunque el cliente elija NIT

WalletController pasa doc_type, pero createPayment lee codigo_tipo_documento y usa CI por defecto. El NIT se conserva como número, pero la clasificación enviada no corresponde a lo elegido. La prueba solicitó NIT y comprobó CI en el payload.

**Evidencia:** Reproducido inspeccionando el payload HTTP simulado.

**Corrección propuesta:** Unificar el contrato entre controlador y servicio y probar CI, NIT y complemento. Guardar los datos fiscales usados en la operación para que un cambio posterior del perfil no altere su interpretación.

**Fuente:** [app/Http/Controllers/Api/V1/Mobile/WalletController.php:240](/Users/julio/Projects/cmse2v/app/Http/Controllers/Api/V1/Mobile/WalletController.php:240), [app/Services/LibelulaPaymentService.php:137](/Users/julio/Projects/cmse2v/app/Services/LibelulaPaymentService.php:137).

### R18 · Media · Los endpoints PDF dependen de un paquete ausente

Los controladores importan Barryvdh\DomPDF\Facade\Pdf y ejecutan Pdf::loadView, pero barryvdh/laravel-dompdf no está declarado ni instalado. class_exists devolvió false. Las descargas que alcancen esas llamadas fallarán. downloadHistory además no tiene ruta en routes/api.php.

**Evidencia:** Ausencia confirmada en composer.lock y autoload local.

**Corrección propuesta:** Declarar e integrar la dependencia PDF requerida o usar el generador previsto por el proyecto. Validar una descarga autenticada de recibo y de sesión, y decidir si se publica la ruta de historial.

**Fuente:** [app/Http/Controllers/Api/V1/Mobile/WalletController.php:12](/Users/julio/Projects/cmse2v/app/Http/Controllers/Api/V1/Mobile/WalletController.php:12), [app/Http/Controllers/Api/V1/Mobile/ChargingSessionController.php:431](/Users/julio/Projects/cmse2v/app/Http/Controllers/Api/V1/Mobile/ChargingSessionController.php:431), [composer.json:9](/Users/julio/Projects/cmse2v/composer.json:9).

### R19 · Alta · El frontend no compila con las dependencias declaradas

La cadena app.js → bootstrap.js → echo.js importa laravel-echo y pusher-js. Ninguno está declarado en package.json. npm ci terminó correctamente y npm run build falló al resolver laravel-echo; no es solo ausencia inicial de node_modules.

**Evidencia:** Reproducido tras npm ci --ignore-scripts.

**Corrección propuesta:** Declarar las dependencias de broadcasting compatibles y reconstruir desde el lock. Verificar la conexión a Reverb tras obtener un build correcto.

**Fuente:** [resources/js/echo.js:1](/Users/julio/Projects/cmse2v/resources/js/echo.js:1), [resources/js/bootstrap.js:12](/Users/julio/Projects/cmse2v/resources/js/bootstrap.js:12), [package.json:1](/Users/julio/Projects/cmse2v/package.json:1).

### R20 · Alta · La imagen PHP omite GD, exigido por una dependencia de producción

phpoffice/phpspreadsheet exige ext-gd en composer.lock. Dockerfile.cms instala libpng-dev, pero no compila ni habilita gd; sus extensiones añadidas son pdo_mysql, intl, mbstring, zip y redis. Una instalación de Composer con comprobación de plataforma en esa imagen no satisface el contrato.

**Evidencia:** Contrato Dockerfile/composer.lock confirmado; imagen no construida.

**Corrección propuesta:** Instalar y habilitar GD y comprobar todos los requisitos con Composer dentro de la imagen final; no omitir la comprobación de plataforma.

**Fuente:** [Dockerfile.cms:3](/Users/julio/Projects/cmse2v/Dockerfile.cms:3), [composer.lock:1](/Users/julio/Projects/cmse2v/composer.lock:1).

### R21 · Alta · El instalador cambia la base de las rutas de Docker Compose

install_ubuntu.sh copia deployment/docker-compose.full.yml a la raíz. Ese compose conserva context: ../ y el volumen ../:/app, correctos si se usa desde deployment, pero al copiarlo apuntan al directorio padre del proyecto. Puede construir desde el contexto incorrecto y montar un directorio sin artisan.

**Evidencia:** Confirmado por resolución de rutas; instalador no ejecutado.

**Corrección propuesta:** Usar el archivo en su ubicación con una base de proyecto explícita o corregir las rutas al copiarlo. Verificar docker compose config antes de construir o iniciar servicios.

**Fuente:** [deployment/install_ubuntu.sh:72](/Users/julio/Projects/cmse2v/deployment/install_ubuntu.sh:72), [deployment/docker-compose.full.yml:51](/Users/julio/Projects/cmse2v/deployment/docker-compose.full.yml:51).

### R22 · Alta · Los manifiestos no levantan todos los procesos necesarios

El compose raíz inicia web, Redis y monitor, pero no scheduler ni worker de cola. El compose completo tampoco incluye el monitor. Hay scripts de bucle y soporte de Reverb/escucha Redis, pero no están conectados como servicios en esos manifiestos. Un despliegue nuevo siguiendo únicamente esos archivos queda incompleto; podrían existir servicios externos en producción.

**Evidencia:** Confirmado en los dos compose versionados; estado remoto no verificado.

**Corrección propuesta:** Documentar y supervisar web, monitor, scheduler, workers y servicios de broadcasting que se usen. Incorporar comprobaciones de vida y retraso de sincronización, además de la disponibilidad HTTP.

**Fuente:** [docker-compose.yml:3](/Users/julio/Projects/cmse2v/docker-compose.yml:3), [deployment/docker-compose.full.yml:49](/Users/julio/Projects/cmse2v/deployment/docker-compose.full.yml:49), [bootstrap/app.php:27](/Users/julio/Projects/cmse2v/bootstrap/app.php:27), [scripts/sync_loop.sh:15](/Users/julio/Projects/cmse2v/scripts/sync_loop.sh:15).

### R23 · Media · Una promoción programada se envía antes de su fecha

PromotionObserver comprueba is_active, tipo, broadcasted_at y end_at, pero omite start_at. Crear una promoción push para dentro de dos días notificó inmediatamente en la prueba. GeneralNotification tampoco implementa ShouldQueue: la difusión se hace de forma síncrona y no mantiene un resultado por destinatario para reintentos.

**Evidencia:** Reproducido con notificaciones simuladas.

**Corrección propuesta:** Despachar al llegar start_at mediante trabajo programado, con cola y estado de entrega por destinatario. Marcar el resultado de cada envío sin dar por entregada toda la campaña cuando haya fallos.

**Fuente:** [app/Observers/PromotionObserver.php:28](/Users/julio/Projects/cmse2v/app/Observers/PromotionObserver.php:28), [app/Notifications/GeneralNotification.php:22](/Users/julio/Projects/cmse2v/app/Notifications/GeneralNotification.php:22).

### R24 · Media · Los reportes mezclan monedas o eligen solo la última

Los reportes ejecutivo y dashboard suman total_cost sin agrupar o convertir por currency y exponen importes como BOB. ChargingStatsOverview hace lo contrario: toma la moneda de la última sesión y excluye todas las demás. El modelo permite BOB y USD, por lo que dos pantallas pueden presentar totales incompatibles.

**Evidencia:** Confirmado por las consultas y el esquema multimoneda.

**Corrección propuesta:** Presentar totales separados por moneda o una conversión explícita con tipo y fecha. Nunca etiquetar como BOB una suma que no garantice esa moneda.

**Fuente:** [app/Http/Controllers/Api/V1/Mobile/ExecutiveReportController.php:117](/Users/julio/Projects/cmse2v/app/Http/Controllers/Api/V1/Mobile/ExecutiveReportController.php:117), [app/Http/Controllers/Api/V1/Mobile/DashboardReportController.php:38](/Users/julio/Projects/cmse2v/app/Http/Controllers/Api/V1/Mobile/DashboardReportController.php:38), [app/Filament/Widgets/ChargingStatsOverview.php:19](/Users/julio/Projects/cmse2v/app/Filament/Widgets/ChargingStatsOverview.php:19).

### R25 · Media · El resumen ejecutivo publica energía como ingreso total

La consulta calcula SUM(total_cost) y SUM(energy_cost) por separado. Sin embargo, kpis.total_revenue_bob se rellena con totalEnergyCost y no con totalRevenueBob. Los cargos de conexión y tiempo y los descuentos no se representan igual que en los rankings, que usan total_cost.

**Evidencia:** Confirmado por asignación de la respuesta.

**Corrección propuesta:** Definir la métrica de ingreso y usarla de forma uniforme en KPIs y desgloses. Separar explícitamente energía, conexión, penalidad y descuento.

**Fuente:** [app/Http/Controllers/Api/V1/Mobile/ExecutiveReportController.php:117](/Users/julio/Projects/cmse2v/app/Http/Controllers/Api/V1/Mobile/ExecutiveReportController.php:117), [app/Http/Controllers/Api/V1/Mobile/ExecutiveReportController.php:271](/Users/julio/Projects/cmse2v/app/Http/Controllers/Api/V1/Mobile/ExecutiveReportController.php:271).

### R26 · Media · El reporte de saldos suma de nuevo las devoluciones de sobrecobro

getClientBalances calcula recargas − costo final de sesiones + CREDIT/REFUND. El costo final ya representa lo consumido después de devolver el exceso. Ejemplo sintético: entra 100, se descuenta provisionalmente 50 y se devuelve 10; el saldo es 60, pero 100 − 40 + 10 da 70. Tampoco filtra estado de los créditos en todas esas consultas.

**Evidencia:** Confirmado por la fórmula; impacto real pendiente.

**Corrección propuesta:** Conciliar por el libro de movimientos o por costo final, con una definición consistente para ajustes y devoluciones. No sumar la devolución de un adelanto si ya se resta el costo neto definitivo.

**Fuente:** [app/Http/Controllers/Api/V1/Mobile/ExecutiveReportController.php:739](/Users/julio/Projects/cmse2v/app/Http/Controllers/Api/V1/Mobile/ExecutiveReportController.php:739), [app/Http/Controllers/Api/V1/Mobile/ExecutiveReportController.php:814](/Users/julio/Projects/cmse2v/app/Http/Controllers/Api/V1/Mobile/ExecutiveReportController.php:814), [app/Services/BillingService.php:584](/Users/julio/Projects/cmse2v/app/Services/BillingService.php:584).

### R27 · Alta · Los locks incluyen dependencias con avisos de seguridad

composer audit --locked devolvió 23 avisos en 10 paquetes, incluidos Laravel, Symfony y PhpSpreadsheet. npm audit --package-lock-only devolvió 12 entradas de paquetes vulnerables, incluidas dos críticas en herramientas de desarrollo/transitivas. La gravedad de un aviso no demuestra explotación en este proyecto: hay que comprobar el camino usado y separar dependencias de producción y desarrollo.

**Evidencia:** Auditorías actuales de Composer y npm.

**Corrección propuesta:** Actualizar de forma controlada y validar compatibilidad. Priorizar los componentes alcanzables desde peticiones reales; conservar las auditorías adjuntas y volver a ejecutarlas después del cambio.

**Fuente:** [composer.lock:1](/Users/julio/Projects/cmse2v/composer.lock:1), [package-lock.json:1](/Users/julio/Projects/cmse2v/package-lock.json:1).

### R28 · Media · El límite de crédito postpago no se aplica durante la carga

processInitialFee y processIncrementalDebit devuelven true de inmediato para is_postpaid. credit_limit se guarda y se muestra, pero no se consulta en el cobro. Una billetera ya por debajo de su límite pasó la comprobación incremental de la prueba. Por otro lado, el inicio móvil exige saldo positivo fijo aunque la billetera sea postpago.

**Evidencia:** Reproducido en el servicio de débito.

**Corrección propuesta:** Definir el saldo disponible incluyendo crédito autorizado y consumo reservado, y aplicarlo de forma uniforme al inicio, durante la carga y al cerrar. Decidir cómo se gestionan los excesos por retraso del medidor.

**Fuente:** [app/Services/BillingService.php:177](/Users/julio/Projects/cmse2v/app/Services/BillingService.php:177), [app/Services/BillingService.php:387](/Users/julio/Projects/cmse2v/app/Services/BillingService.php:387), [app/Http/Controllers/Api/V1/Mobile/ChargingSessionController.php:257](/Users/julio/Projects/cmse2v/app/Http/Controllers/Api/V1/Mobile/ChargingSessionController.php:257).

### R29 · Media · La página de retorno de pago refleja entrada dentro de JavaScript

/payment-return-app concatena tx_id directamente dentro de un string de script. Una entrada con comillas se devolvió sin codificación para ese contexto; permite romper el string e introducir JavaScript en una página del mismo origen. No hay validación numérica del id.

**Evidencia:** Reproducido inspeccionando la respuesta, sin ejecutar JavaScript.

**Corrección propuesta:** Validar el formato del identificador y serializar la URL con codificación segura para JavaScript; no concatenar entrada del usuario en scripts.

**Fuente:** [routes/web.php:9](/Users/julio/Projects/cmse2v/routes/web.php:9).

### R30 · Media · Los filtros temporales y los escritores no siguen una convención uniforme

applyFilters compara start_time directamente, pero gráficos y otros cálculos restan cuatro horas. DashboardReportController también usa fechas sin esa conversión. Con almacenamiento UTC pueden incluir días o meses distintos cerca de medianoche. Además SyncSteveSessions convierte desde UTC a APP_TIMEZONE antes de guardar, mientras MonitorActiveTransactions escribe el valor recibido sin conversión explícita; si APP_TIMEZONE cambia, divergen.

**Evidencia:** Confirmado por código; efecto según APP_TIMEZONE y datos desplegados.

**Corrección propuesta:** Fijar almacenamiento UTC y convertir los límites del período local a UTC antes de consultar. Compartir el mismo filtro y conversión para escrituras, KPIs y gráficos, con casos de medianoche y cambio de mes.

**Fuente:** [app/Http/Controllers/Api/V1/Mobile/ExecutiveReportController.php:53](/Users/julio/Projects/cmse2v/app/Http/Controllers/Api/V1/Mobile/ExecutiveReportController.php:53), [app/Http/Controllers/Api/V1/Mobile/ExecutiveReportController.php:225](/Users/julio/Projects/cmse2v/app/Http/Controllers/Api/V1/Mobile/ExecutiveReportController.php:225), [app/Http/Controllers/Api/V1/Mobile/DashboardReportController.php:26](/Users/julio/Projects/cmse2v/app/Http/Controllers/Api/V1/Mobile/DashboardReportController.php:26), [app/Console/Commands/SyncSteveSessions.php:76](/Users/julio/Projects/cmse2v/app/Console/Commands/SyncSteveSessions.php:76), [app/Console/Commands/MonitorActiveTransactions.php:160](/Users/julio/Projects/cmse2v/app/Console/Commands/MonitorActiveTransactions.php:160).

### R31 · Media · Las migraciones no crean la tabla de notificaciones de Laravel

GeneralNotification usa el canal database y NotificationController consulta la relación notifications de Laravel. Las migraciones crean charging_session_notifications para avisos de carga, pero no la tabla notifications con el esquema de Laravel. En una instalación limpia la prueba confirmó su ausencia y GET /api/v1/mobile/notifications devolvió 500. Una tabla creada manualmente en producción podría ocultar este defecto del despliegue.

**Evidencia:** Reproducido tras migrar SQLite desde cero.

**Corrección propuesta:** Agregar la migración del canal database, verificar el contrato y probar guardar, listar y marcar avisos como leídos sobre una base recién migrada.

**Fuente:** [app/Notifications/GeneralNotification.php:22](/Users/julio/Projects/cmse2v/app/Notifications/GeneralNotification.php:22), [app/Http/Controllers/Api/V1/Mobile/NotificationController.php:10](/Users/julio/Projects/cmse2v/app/Http/Controllers/Api/V1/Mobile/NotificationController.php:10), [database/migrations/2026_09_09_100000_create_charging_session_notifications_table.php:1](/Users/julio/Projects/cmse2v/database/migrations/2026_09_09_100000_create_charging_session_notifications_table.php:1).

## Orden propuesto de trabajo

1. Contener primero la acreditación sin pago (R01), el segundo descuento (R02), la escalada de roles (R03), la API SAP (R04), los scripts públicos (R05) y las credenciales del control remoto (R06). Inventariar y rotar los secretos vigentes expuestos (R07), sin probarlos ni publicar sus valores.
2. Corregir el control de acceso de Google, PIN y estaciones, y unir estas tareas a H3 del plan. Revisar evidencia de accesos y movimientos antes de proponer reparaciones históricas.
3. Corregir el cierre financiero del plan junto con R15 y R16; hacer inmutables los movimientos y separar la facturación del cobro. Cada pago, consumo y factura requiere idempotencia propia.
4. Restablecer un build reproducible y una imagen compatible; corregir las rutas del instalador y declarar todos los procesos necesarios antes de otro despliegue.
5. Unificar reportes, monedas, fechas, postpago y notificaciones. Ejecutar pruebas de integración con MySQL/MariaDB y después comprobar el comportamiento en el entorno desplegado.

## Evidencia adjunta y límites

- [Pruebas diagnósticas](/Users/julio/Projects/cmse2v/outputs/revision-integral-20261115/ProjectReviewTest.php): verifican el comportamiento defectuoso actual. **Que pasen no significa que el sistema esté corregido.** No forman parte de la suite normal del repositorio.
- [Auditoría Composer](/Users/julio/Projects/cmse2v/outputs/revision-integral-20261115/composer-audit.json) y [auditoría npm](/Users/julio/Projects/cmse2v/outputs/revision-integral-20261115/npm-audit.json): resultados del 15 de noviembre; las bases de avisos pueden cambiar.
- [Comprobación de sintaxis PHP](/Users/julio/Projects/cmse2v/outputs/revision-integral-20261115/php-lint.json).
- [Resultado de pruebas diagnósticas](/Users/julio/Projects/cmse2v/outputs/revision-integral-20261115/diagnostic-tests.txt) y [suite existente](/Users/julio/Projects/cmse2v/outputs/revision-integral-20261115/existing-tests.txt).

No se modificó código de la aplicación, esquema, datos de negocio ni el plan HTML durante esta revisión integral. Se instalaron dependencias npm declaradas para verificar el build y se generaron únicamente artefactos locales de revisión. No se hizo commit, push ni despliegue.
