# DEPLOY-01 — Preparación integral del corte

27/10/2026. Intervención local, sin producción, auditorías remotas, despliegue, recursos remotos nuevos, commit, push, merge, reset o limpieza del checkout. No se implementó ECO-03, Nexo, fiscalidad nueva ni cambios de diseño.

## A. Repositorio y corte

Rama `fix/work-order-layout`; el HEAD y las 36 entradas de worktree, ramas, rutas ausentes/prunables y modificaciones se registran en [inventario Git](deploy-01-git-inventory.json). Se conservaron los 303 archivos pendientes iniciales. No se integraron automáticamente otras ramas o copias.

[Manifiesto candidato](deploy-01-candidate-manifest.json): 1.677 archivos de fuente, bytes y SHA-256; clasificación por coincidencia con TIME-02/ECO-01/ECO-02/STAB-03 y trabajo concurrente. Los archivos pueden pertenecer a varios incrementos. La clasificación no atribuye cada línea de archivos mezclados. El candidato incluye el estado integrado real, no un parche selectivo listo para main. No se han autorizado los cambios ajenos por incluirlos en la verificación.

TIME-02 conserva sus 62 huellas y STAB-03 todas las suyas. Las diferencias del manifiesto ECO-02 son las cuatro ya documentadas por STAB-03. Las diferencias respecto al ECO-01 previo se conservan como dependencias de los incrementos posteriores y del corte integrado, sin sustituir sus informes históricos.

Fuentes congeladas y copia de vendor fuera del checkout, sin `.env` real, storage ni contexto Cloud. Node_modules local compartido para las comprobaciones, sin instalar/modificar dependencias. Árbol npm y requisitos Composer comprobados; no se acredita una instalación limpia en el futuro runtime. [Artefactos generados](deploy-01-artifact-manifest.json): 748 archivos de build/Wayfinder con hashes; nunca incluir `public/hot` o caché de otro entorno.

## B. Staging utilizado

No hay un staging remoto certificado por esta intervención. El plan PWA anterior propone recursos futuros y descarta previews cuya separación no está probada. `.cloud/config.json` sigue seleccionando producción y quedó intacto. No se consultó Cloud ni se reutilizaron buckets o bases externas.

Se usó staging de pruebas local: copia aislada de Laravel/frontend y bases sintéticas PostgreSQL del contenedor existente `apple-dev-postgres`, marcado localmente. El servicio local estaba detenido y se arrancó; no se creó ni conectó un recurso remoto. El ejecutor solo admite nombres fijos y marcas sintéticas; no acepta URL/base arbitraria. El ensayo incremental comprueba además el identificador del clúster antes de `migrate:fresh`. El entorno de procesos se construye por allowlist, sin heredar secretos de integraciones. Cada suite PG tiene storage propio.

Versiones comprobadas: PHP 8.5.12, Node 25.4.0, PG 18.6, tzdb PHP 2026.5 y tzdata del contenedor 2026c-r0; aplicación Europe/Madrid, sesión PG UTC. Requisitos y variables en el [runbook](deploy-01-runbook.md). No se levantó otro servidor ni una URL remota; no se ejecutó revisión visual. Laravel y frontend se verifican mediante pruebas, generación y build. No equivale a un staging web revisado en móvil.

## C. Migración incremental

[Ensayo real](deploy-01-incremental-proof.json): primero se construye el esquema **anterior a TIME-02**, se introducen históricos sintéticos y después `artisan migrate` aplica las diez migraciones temporales/económicas posteriores en orden. No es solo `migrate:fresh` al esquema actual ni una reversión de tablas con evidencia.

Once tablas verificadas, incluidas facturas de venta/compra, gasto, pago parcial exacto, asiento de dos líneas equilibrado y AuditLog, además de series/ejercicios/cuentas y el vencimiento ambiguo. Se comparan filas existentes completas, permitiendo únicamente columnas añadidas, y recuentos. Cero reescrituras de históricos o reservas automáticas. La hora repetida permanece sin offset inventado. Segunda ejecución de `migrate` correcta sin repetir cambios.

Última medición sintética: **69 ms** para aplicar las migraciones; `lock_timeout=2s`, `statement_timeout=60s`. No hubo error ni timeout en este ensayo; no se provocó aquí una espera DDL prolongada. No extrapolar esos tiempos a producción ni afirmar ausencia de bloqueos bajo carga real. La consulta de pendientes del destino real sigue sin ejecutar.

## D. Preflight temporal y económico

[Salida local completa](deploy-01-local-preflight.json). Ejecutor local con marca y clúster comprobados, transacción `REPEATABLE READ, READ ONLY`; sin reparaciones. Inventaría 35 auxiliares UTC, tipos/precisión, índices requeridos/válidos, constraints y 16 triggers, migraciones, configuración horaria, clasificación temporal y auditoría económica. Comprueba números almacenados duplicados y contadores positivos; interpretación de prefijos y máximo emitido requiere revisión específica.

Resultado esperado: **exit 1 por revisión manual**, no error del diagnóstico. Cero bloqueantes estructurales en este dataset; una hora repetida sintética, una compra histórica con identidad inferida y una factura sintética emitida sin original requieren revisión. Tres publicaciones del seed sin auxiliar UTC son advertencia. No hay archivos huérfanos en el storage independiente del preflight. No son hallazgos de clientes reales ni autorización para corregirlos.

Severidades y efectos en runbook. Antes de las migraciones, la ausencia del nuevo esquema es una dependencia, no datos inexistentes. El comando económico conserva funcionamiento pre-ECO-02, probado por las suites existentes. Compatibilidad de escritores externos no puede deducirse de la BD.

## E. Recuperación y custodia

STAB-03 repetido: **7 pruebas / 94 aserciones**, con cifrado/firma, dump/restore reales, validación de esquema, 20 tablas críticas, índices, restricciones, AuditLog y 16 triggers. Se comprueba rechazo de destino sin marca, corrupción, concurrencia, guarda ausente y conservación del destino si se pierde autorización de limpieza.

Recuperación documental **separada**: bytes originales SHA-256 recuperados, alteración rechazada y ausencia detectada. El resultado SQL conserva `pdf_files_recovered=false`; solo el ensayo independiente de archivos prueba su propia custodia sintética. No se usaron claves ni almacenes de producción y no se declara recuperación completa del entorno real.

## F. Escritores y procesos

[Inventario estático](deploy-01-writer-inventory.json): 994 referencias con archivo/línea; controladores, servicios, jobs, modelos, SQL, APIs móviles y scheduler. Es una ayuda de revisión, no prueba de exhaustividad dinámica de clientes externos.

La ventana debe detener web/portal/API móvil/webhooks, workers/listeners, scheduler/cron y procesos persistentes/importadores. Scheduler actual incluye fabricantes, contabilidad, inbox, recordatorios/SLA, vencimientos, backup y retención: no ejecutarlo en staging con integraciones reales. También revisar jobs serializados y conexiones directas externas. Los cinco jobs actuales de `app/Jobs` y las tareas del scheduler se conservan.

Las pruebas temporales rechazan escritores que dejan un auxiliar desfasado; las económicas rechazan identidades/efectos incompatibles. Sin embargo, se admiten ciertos inserts legados sin UTC por compatibilidad histórica: **los triggers no sustituyen la detención de escritores antiguos**. No se debilitó ninguna protección. No se acredita que clientes instalados fuera del repositorio estén actualizados.

## G. Pruebas y regresiones

[Evidencia exacta](deploy-01-verification-2026-10-27.json), con omisiones individualizadas. Las ejecuciones repetidas no se suman como casos únicos y los grupos se solapan.

| Grupo | Aprobadas | Omitidas | Fallos | Aserciones |
| --- | ---: | ---: | ---: | ---: |
| Suite general | 1.020 | 39 | 0 | 14.902 |
| PG temporal/económico/documental/seguridad/API relacionadas | 276 | 1 | 0 | 3.197 |
| Actualización incremental | 1 | 0 | 0 | 943 |
| Concurrencia económica | 11 | 0 | 0 | 69 |
| Concurrencia identidad ECO-02 | 4 | 0 | 0 | 25 |
| Concurrencia temporal | 4 | 0 | 0 | 20 |
| Concurrencia fiscal/numeración | 4 | 0 | 0 | 34 |
| Concurrencia expedientes | 2 | 0 | 0 | 16 |
| Privilegios tablas backend | 1 | 0 | 0 | 81 |
| Salud PG | 2 | 0 | 0 | 8 |
| Recuperación | 7 | 0 | 0 | 94 |

Frontend: **56 aprobadas**. TypeScript, ESLint, build, plataforma Composer, dependencias npm, formato/sintaxis y diff comprobados. Build mantiene aviso de tamaño. **i18n: 211 candidatos pendientes, no aprobado**. La prueba de privilegios omitida en el grupo PG se ejecutó en su propia base `_concurrency_test`; las omisiones generales de carreras/recuperación/PG no se presentan como aprobadas por la suite SQLite.

Incidencias de integración resueltas, sin cambiar lógica de negocio:

- Prueba de orden asumía secuencia 1; PG no revierte secuencias. Se comprueba formato/año sin imponer ese valor.
- Cuatro carreras fiscales fallaban antes de competir por fixture sin identidad fiscal ECO-02. Se usa el fixture fiscal completo existente; no se relajan restricciones ni expectativas de concurrencia.
- Dos ejecuciones paralelas compartían `Storage::fake`: ausencias de PDF cruzadas. Se aísla storage por suite; ambas pasan después.
- Primera comprobación TypeScript se inició antes de generar Wayfinder. Se ordenan build/generación → tipos; no se omiten módulos.
- Se crea configuración `.env` sintética sin secretos en la copia para eliminar la advertencia de lectura de archivo ausente; no se copia configuración real.

## H. Riesgos y bloqueos

Pendientes reales: autorización/identificación del destino, preflight real y decisiones individuales sobre históricos, verificación de versiones/extensiones y tzdata de destino (Node 24 no probado aquí: el alias Homebrew node@24 apunta a Node 25.4.0), staging web representativo, backup y archivos reales, prueba de compatibilidad de todos los escritores externos, revisión del conjunto concurrente y deuda i18n. Auditoría visual escritorio/móvil y teléfonos físicos **no ejecutadas**. No confundir preparación de comandos con validación de esos recursos.

## I. Publicación y recuperación

[Runbook detallado](deploy-01-runbook.md): puertas previas, orden de migraciones, mantenimiento, detención de escritores, artefacto, auditorías, reanudación, monitorización, cancelación y recuperación coordinada BD/archivos. Prohíbe rollback destructivo de UTC, reservas o evidencia y exige demostrar compatibilidad antes de volver a un binario antiguo. El hook Cloud histórico de migración automática necesita coordinarse antes de una futura publicación.

## J. Roadmap

Actualizado manteniendo separados local, staging de pruebas, preparación, autorización, despliegue y verificación en producción. TIME-02/ECO-01/ECO-02/STAB-03 siguen sin publicarse por esta intervención.

## K. Dictamen

**NO APTO PARA SOLICITAR AUTORIZACIÓN DE DESPLIEGUE** del corte integrado todavía. La preparación y los ensayos locales están realizados; las puertas de destino, históricos, almacenamiento y escritores no se han verificado. No se pide acceso ni se actúa sobre producción de forma implícita. Siguiente paso: revisión del corte y staging web autorizado con configuración/volumen representativos; después, diagnóstico real autorizado y resolución de hallazgos antes de solicitar publicación.
