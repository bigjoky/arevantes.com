# DEPLOY-01 — Publicación controlada y recuperación

Preparado el 27/10/2026. **No ejecutado en producción.** Los comandos de publicación no están autorizados. No usar `.cloud/config.json`: selecciona producción. El plan PWA remoto es una propuesta anterior, no un staging certificado. No se consultó ni modificó Cloud en DEPLOY-01.

## Corte y orden de dependencias

1. Revisar `deploy-01-candidate-manifest.json`, SHA de base, archivos nuevos y diferencias concurrentes. El corte integra el código real pendiente; no es una selección limpia de cuatro parches. Las categorías se solapan y no atribuyen líneas de archivos mezclados. Cualquier variación de SHA invalida la evidencia de ese archivo y requiere reconciliación. No reset, clean, stash, merge o publicación automática.
2. Congelar escritores y artefacto; conservar `composer.lock`, `package-lock.json`, parches Composer y fuentes. En checkout aislado instalar dependencias del lock. No ejecutar `composer setup`: migra y crea configuración automáticamente.
3. Generar autoload y rutas Wayfinder antes de TypeScript. `npm run build` genera acciones/rutas ignoradas y `public/build` (manifest, fuentes y assets). No copiar `public/hot`, cachés de configuración/rutas, `.env`, claves, base SQLite o storage local. Calcular huellas del artefacto final. Comprobar PHP/extensiones y Node contra el runtime elegido: lo probado aquí es PHP 8.5.12 / Node 25.4.0 / PG 18.6; Node 24 y el PostgreSQL real de destino necesitan repetición si difieren.
4. Orden de migraciones del corte: TIME `030000` columnas UTC → `031000` reprogramaciones → `040000` guardas → `041000` índices (25/10); ECO `090000` idempotencia → `091000` índices heredados → `100000` registro compartido → `101000` guardas de identidad → `102000` ámbito receptor → `103000` efectos (26/10). Las migraciones anteriores concurrentes de documentos/plantillas/expedientes son dependencias del corte integrado. El estado real del destino determina las pendientes; no se infiere de localhost.

## Preparación local reproducible

`python3 scripts/deployment/freeze-candidate.py` crea una copia fuera del checkout, con manifiesto, sin secretos ni almacenamiento. Vendor se copia; node_modules se comparte en lectura para esta ronda: no ejecutar instalación npm en paralelo. Para reconstrucción independiente usar locks e instalaciones propias en el destino preparado.

En la copia: `composer dump-autoload --no-scripts`, `npm run build`, `npm run types:check`, `npm run lint:check`, `npm run test:frontend`, `php artisan test --compact`. No lanzar build/generación de rutas a la vez que TypeScript.

PostgreSQL local existente: `container system start`, `container start apple-dev-postgres`. No crea recursos remotos. `python3 scripts/deployment/local-checks.py incremental` aprovisiona exclusivamente base marcada sintética y ejecuta esquema anterior con datos → migraciones incrementales → conservación/idempotencia. Modos `postgres`, `economic-race`, `identity-race`, `temporal-race` usan bases locales distintas; cada modo aísla también storage. Nunca ejecutar suites concurrentes compartiendo `Storage::fake`.

`python3 scripts/deployment/local-checks.py preflight` es solo local, sobre la base incremental marcada. Devuelve 1 si hay bloqueantes o revisión manual: una hora ambigua sintética no equivale a fallo del diagnóstico. No repara datos. `python3 scripts/testing/stab03-recovery.py` reutiliza el ensayo de recuperación; solo bases sintéticas autorizadas por marca y comprobación del clúster.

Laravel y frontend se ejercitan en las pruebas y build; no se levanta otra URL. Para revisión visual futura, comprobar primero 8000, mantener la única instancia oficial `./scripts/dev-local.sh` y configurar la copia servida exclusivamente con base sintética propia. No cambiar la base de la instancia de negocio ni anunciar como visible una copia de pruebas que no se sirve.

## Configuración de staging aislado

No copiar un `.env` real. Obtener credenciales exclusivamente del recurso QA identificado; una APP_KEY nueva es clave sintética, no una credencial de producción. DB PostgreSQL exclusivo con rol QA y clientes compatibles (`pg_dump` al menos versión mayor del servidor); UTF-8, soporte PL/pgSQL, índices parciales/expresión, `timestamptz(6)` y privilegios DDL para migraciones. La cuenta de lectura de auditoría no necesita DDL.

Usar `APP_TIMEZONE=Europe/Madrid`, sesión PG UTC (comprobar `SHOW timezone`), tzdata coherente en PHP/SO/PG y conversión explícita de instantes. Mantener fechas de calendario como fechas. La ejecución observada usa tzdb PHP 2026.5; registrar versión de SO/PG también en destino, y comprobar transiciones, no solo nombre de zona.

`APP_ENV=testing` para ensayos CLI; para web QA, entorno propio, `APP_DEBUG=false`, cookies/nombre/prefijo de caché exclusivos y APP_KEY propia. `DB_URL` vacío o conexión QA validada. `PRIVATE_FILESYSTEM_DISK=local` con raíz privada de la copia; si se usa objeto remoto, bucket y claves QA exclusivos. Nunca R2/S3 real.

Web QA sin worker/scheduler: `QUEUE_CONNECTION=database` con conexión QA y cola exclusiva (no sync para tráfico manual); `MAIL_MAILER=log`, broadcast null/log, SSR desactivado, backups y restauraciones automáticos deshabilitados. Sin credenciales de Deye, Huawei, APNs, IA, banca, contabilidad, Slack, inbox, SMTP, AWS o webhooks. No ejecutar `composer dev`, que inicia cola/scheduler. En pruebas automatizadas sync se limita a fixtures y transportes/fakes del test.

## Preflight y severidades

Antes de migrar, con autorización del destino: inventariar schema/migraciones, columnas UTC, funciones/triggers habilitados, índices válidos, versiones, timezone y clientes persistentes. Ejecutar `time:audit-instants --json --strict` dentro de una sesión de lectura controlada y snapshot repetible; el comando temporal original es lectura pero no instala por sí mismo transacción READ ONLY. Para esquema sin auxiliares, inventariar ausencia como dependencia de migración antes de invocarlo. Ejecutar `received-invoices:audit --strict` (producción exige además autorización humana y su flag explícito). No ejecutar aquí esos comandos contra producción.

| Clasificación | Efecto y resolución |
| --- | --- |
| Bloqueante | Divergencia UTC, trigger obligatorio ausente/deshabilitado, índice inválido, migración incompatible/colisión, numeración duplicada, contador inválido o recuperación no probada: cancelar publicación |
| Requiere revisión manual | Hora ambigua/inexistente, identidad inferida/incompleta, duplicado entre módulos, pago/asiento/conciliación inconsistente, original ausente/alterado o archivo sin referencia: decidir por registro antes de autorizar; no borrar/fusionar/regenerar |
| Advertencia | Legado inequívoco sin evidencia UTC y deuda i18n: conservar y acordar tratamiento; no marcar convertido |
| Informativo | Inventario de escritores, esquema y configuración. No acredita que todos los clientes externos estén actualizados |

Numeración: detectar duplicados de números almacenados, series con contador no positivo, ejercicio/serie incompatible y contadores anteriores al máximo efectivamente emitido; este último requiere interpretación del prefijo y revisión específica. Los huecos de secuencia PG son normales y no se rellenan. El script local cubre duplicados/contador positivo, no certifica todos los formatos históricos. Validar bloqueos transaccionales con las carreras fiscales/económicas.

## Ventana de publicación futura (requiere autorización)

1. Aprobar SHA/manifest/artefacto, datos y almacenamiento de destino, hallazgos y responsables. Confirmar que el hook de despliegue no ejecutará migraciones antes de detener escritores. Desactivar auto deploy o aplicar una ventana equivalente autorizada; no publicar simplemente mediante push a main.
2. Verificar backup PostgreSQL autenticado/cifrado y respaldo independiente de PDF, claves y auditoría. Restaurar en destino desechable marcado y comparar integridad. Registrar RPO/RTO de cada componente. Backup SQL solo no permite declarar recuperación completa.
3. Entrar en mantenimiento y bloquear también APIs móviles, portal, webhooks/importaciones y accesos SQL. Detener scheduler (`schedule:work` y cron), workers/listeners y procesos persistentes; drenar o detener explícitamente jobs en curso, sin vaciar ni borrar colas. `queue:restart` por sí solo no acredita detención.
4. Inventariar jobs serializados e instancias antiguas. Asegurar cero escritores antiguos, incluso externos. Las guardas rechazan pares inconsistentes; algunos inserts legados sin auxiliar siguen admitidos por compatibilidad histórica: no garantizan ausencia de coexistencia insegura.
5. Instalar artefacto revisado sin iniciar workers. No copiar cachés de otro entorno; generar configuración/rutas/cache con variables reales del destino y verificar conexiones sin imprimir secretos.
6. Backup final y preflight previo; ejecutar migraciones pendientes en orden con tiempos y límites acordados. En este ensayo `lock_timeout=2s`, `statement_timeout=60s`; no extrapolar a volumen real. Si hay espera/bloqueo/error, conservar evidencia y cancelar reanudación, sin deshabilitar guardas.
7. Auditorías autorizadas posteriores: migraciones, columnas/tipos/índices/triggers, identidades, asientos/pagos, originales SHA-256, numeración y auditoría. Validar `/up`, login/permisos, API y recorridos sintéticos seguros sin emitir documentos ni enviar mensajes reales.
8. Reiniciar todos los procesos con la nueva versión; comprobar SHA/configuración de web y workers. Solo después de validar, habilitar entradas y scheduler de forma coordinada. No reenviar jobs/integraciones hasta revisar su compatibilidad e idempotencia.
9. Monitorizar 500, 23514/23505/FK, cola/fallidos, latencia, bloqueos, diferencias UTC, vencimientos y descargas. Nombrar actor y ventana. Instalación/visuales en teléfonos físicos siguen pendientes si no se ejecutan.

## Cancelación y recuperación

Cancelar si falla cualquier puerta, aparece conexión compartida, hallazgo no resuelto, escritor antiguo, original alterado o hash distinto del corte. Mantener mantenimiento, entradas y procesos detenidos. Preferir corrección hacia delante compatible con evidencia. No ejecutar downs para retirar columnas UTC, reservas, asientos o archivos.

Volver a un binario antiguo solo es válido tras demostrar compatibilidad con el esquema y formatos nuevos. El historial de deploy de Cloud no prueba esa compatibilidad. Si se necesita recuperación de desastre, restaurar DB y archivos como una unidad coherente en recursos aislados autorizados, verificar claves/referencias/hashes/AuditLog y decidir corte de tráfico con responsable. No restaurar automáticamente sobre la base de negocio. Conservar copia del estado fallido y acciones/actor/motivo; cualquier pérdida dentro del RPO requiere decisión expresa.
