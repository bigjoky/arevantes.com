# POST-01 — Supervisión posdespliegue, 28/10/2026

> **Actualización SEC-01:** el acceso fiscal anónimo fue corregido y verificado en producción el28/10/2026; se ha cerrado el bloqueo P0 y el cierre técnico de publicación. Las observaciones de este informe se conservan como evidencia previa. Los pendientes documentales/operativos y la incertidumbre sobre accesos anteriores permanecen separados. [Resultado SEC-01](/Users/joaquinarevalobueno/.codex/state/plugins/codex-security/scans/arevantes.com/artifacts-748858810c795b8d1d92969a709724d9e100f6f36f95f1bdd7cd9e0af3597350/findings/sec01-fixed.md).

**Producción operativa. Supervisión completada; cierre definitivo sin reservas pendiente de corregir POST-01.SEC-01.** No se ha corregido durante esta intervención, limitada expresamente a lectura. [Evidencia redactada](post-01-supervision-2026-10-28.json).

## A. Estado general

Activo `5473a9045a7be07d6f54df6de382a689071f66d0`, deployment `depl-a315ca58-cbcb-4116-aa10-abc9cdef77c1`, succeeded/running. Finalizó 27/10 a las 23:25:43 Europe/Madrid; ERP reabierto a las 23:28:46. Se mantienen 249 migraciones registradas: las diez TIME/ECO de PROD-02 están aplicadas. Una instancia App y una réplica.

Comprobadas 12 pantallas privadas en HTTP interno autenticado con base en transacción READ ONLY y sesión/caché efímeras: dashboard, CRM, oportunidad, presupuestos, propuesta, proyectos, expediente, planificación, gestión de órdenes, facturación, cobros y factura histórica: 200/Inertia. Perfil comercial existente: administración y pagos devuelven 403. Cinco lecturas móviles autenticadas en proceso: 200. No se emitieron ni renovaron tokens: no equivale a probar login móvil, renovación, entrega push o ciclo completo en dispositivo físico.

Web pública, login, salud, manifiesto PWA, service worker, offline e iconos: 200. Tres API móviles sin credenciales: 401 esperado. Los 280 archivos referenciados por el manifiesto compilado existen; no se certifica uso standalone, instalación u offline en teléfonos físicos.

## B. Errores y anomalías

Logs Cloud: 17 páginas, cursor agotado, 1.581 eventos entre 27/10 23:25:43 y 28/10 10:23:19 Europe/Madrid. Cero HTTP 500 y ninguna excepción o SQLSTATE de aplicación en esa ventana. Cinco 503 corresponden exclusivamente al mantenimiento. Se registraron 83 respuestas 403, 28 respuestas 401 y una 419; el código HTTP aislado no acredita fallo de autenticación. Auditoría de seguridad desde el despliegue: dos login_succeeded y ningún fallo registrado. La interpretación de created_at legado usa Europe/Madrid, zona de la aplicación.

Hay 646 respuestas 404. De ellas, 262 forman una ráfaga de un minuto con URLs mal construidas `/build/assets/assets/...`; los nombres sí existen en el manifiesto. Su origen no está acreditado y no se considera demostrado un defecto de la aplicación. Mantener seguimiento por ruta/origen. El centro de acciones registra 60 avisos de rendimiento, máximo 4,3 s, principalmente consultas PostgreSQL; otras pantallas, aproximadamente 1–2,4 s.

Logs Supabase desde publicación hasta 28/10 10:22 Europe/Madrid: sin ERROR/FATAL/PANIC en el agregado consultado; un SQLSTATE 08006 con severidad LOG, clasificado como evento de conexión que requiere contexto si se repite. No equivale a demostrar pérdida de datos. En la observación actual: UTC, cero locks esperando, cero sesiones esperando Lock, cero transacciones antiguas idle, cero deadlocks acumulados desde el reset publicado, cero índices inválidos y 16 triggers activos.

**POST-01.SEC-01 — P0 confirmado, acceso fiscal anónimo.** `public.received_invoice_candidates`, propiedad de postgres, no tiene security_invoker y concede SELECT a anon/authenticated. Dentro de una transacción READ ONLY con SET LOCAL ROLE anon se observan **10 filas de la vista**, frente a cero filas visibles de cada tabla de origen protegida. No se extrajo el contenido. La comprobación anterior al despliegue protegió la nueva tabla, pero no cubrió esta vía por vista; no se da por cerrada esta puerta de seguridad. Las 215 tablas mantienen RLS, incluido el registro de identidad. Referencia oficial: [Security Definer View](https://supabase.com/docs/guides/database/database-linter?lint=0010_security_definer_view).

Requiere una intervención autorizada posterior: revisar acceso requerido por Laravel, propietario/grants de la vista y security_invoker o revocación de acceso público, con regresiones de auditores e identidad en PostgreSQL. No se elige ni aplica una migración aquí.

Avisos adicionales: cinco funciones con search_path mutable ([diagnóstico](https://supabase.com/docs/guides/database/database-linter?lint=0011_function_search_path_mutable)). El aviso de EXECUTE público sobre rls_auto_enable se contextualiza: devuelve event_trigger y tiene search_path=pg_catalog; no se ha invocado ni se demuestra que pueda explotarse mediante RPC. Las 215 tablas sin políticas RLS corresponden al cierre de acceso directo para roles Data API en una arquitectura de backend Laravel; no se habilitan políticas genéricas.

## C. Integridad económica y temporal

Reutilizados `time:audit-instants --json --strict` y `received-invoices:audit --allow-production`; SELECT/REPEATABLE READ READ ONLY, sin reparaciones ni reservas. Temporal: 99 valores legados inequívocos, 81 vacíos, cero ambiguos, inexistentes o divergentes. Cero valores precisos nuevos: no se presenta la creación de columnas UTC como conversión de históricos.

Identidad compartida: sin colisiones, identidades incompletas/inferidas pendientes ni bloqueos de índices. Cero duplicaciones por creation_key, cobros/pagos inconsistentes, referencias huérfanas o asientos posted descuadrados. Comprobación separada de los cuatro documentos de venta: sumas de recibos coinciden con paid_amount y los estados de factura coinciden con el cálculo vigente, considerando abonos. Dos facturas pagadas y una vencida; no se alteran vencimientos ni se cobran importes.

El auditor económico conserva tres observaciones documentales, no cero: carencia de original de factura 11 y dos objetos sin referencia. Exit 0 indica ejecución correcta del comando; no significa ausencia de esas observaciones.

## D. Custodia documental

FAC-2026-00002 conserva **DOCUMENTO HISTÓRICO SIN ORIGINAL ARCHIVADO ACREDITADO — LIMITACIÓN DEL SISTEMA ANTERIOR**. Datos intactos y descarga ordinaria bloqueada. No se regeneró ni se extendió la aceptación histórica a otras facturas.

Los originales vinculados a documentos 4/13 superan SHA-256. Los dos PDF sin referencia, en sus directorios, conservan las huellas observadas al publicar; tamaño 66.570/65.878 bytes, cabecera PDF y nombre igual a SHA-256. LastModified: 25/10/2026 16:51:22Z y 16:32:25Z. CreationDate/ModDate internos coherentes con esos momentos, pero son metadatos no autenticados, no prueba de emisión. Sus bytes difieren de los originales vigentes. Cero referencias exactas de ruta en AuditLog. No se acredita su atribución histórica y no se vinculan, renombran, eliminan ni exportan. La comparación de metadatos no sustituye revisión documental autorizada.

## E. Backups y recuperación

Imagen cifrada existente montada explícitamente **read-only**, con WritableMedia=false/WritableVolume=false. Verificados cuatro manifiestos firmados, diez paquetes con descifrado autenticado hacia /dev/null y 52 comprobaciones SHA de archivos originales/restaurados en ambos cortes. Referencias de los volúmenes/ext4, recibos de restauración y claves de llavero disponibles. PostgreSQL de recuperación no se inició; volumen desmontado al terminar. No se rehízo innecesariamente el ensayo SQL ya certificado ni se afirma cobertura de los dos PDF fuera del inventario autorizado de referencias.

Vencimiento conservado: **03/11/2026 a las 22:49:51 Europe/Madrid**. No se ha prorrogado ni programado borrado automático. [Operación de retirada preparada, pendiente de autorización](post-01-recovery-retirement-procedure.md). El respaldo es un corte de publicación, no una garantía de continuidad/RPO para todas las escrituras posteriores.

## F. Intervenciones pendientes

| Prioridad | Incidencia | Criterio de cierre |
|---|---|---|
| P0 | Vista fiscal legible por anon/authenticated | Acceso público indebido denegado, backend y auditores operativos, prueba negativa PG y verificación productiva autorizada |
| P1 | Seis trabajos antiguos pendientes: tres SendWorkOrderPush, dos GenerateAreviaReply, uno GeocodeInstallation; cero reservados/fallidos | Revisar vigencia y efectos de cada trabajo; decidir tratamiento trazable y aprobar puesta en marcha, sin comunicaciones retroactivas indiscriminadas |
| P1 con fecha | Retirada de copia antes del vencimiento | Autorización específica, operación acotada, comprobaciones previas y recibo; ninguna ampliación o eliminación automática |
| P1 documental | Dos PDF sin referencia y carencia histórica aceptada de FAC-2026-00002 | Atribución mediante evidencia y autorización para cualquier vínculo/cambio; no fabricar originales |
| P2 | Centro de acciones lento y 404 mal formados | Medir, localizar origen y corregir solo con alcance aprobado; verificar latencia y rutas correctas |
| P2 | search_path/grants de funciones | Revisión por función y contexto de ejecución; no debilitar controles para silenciar avisos |

Push-to-deploy, deploy hook y deployCommand permanecen desactivados/vacíos. Scheduler y workers no configurados; no se han activado ni se ha consumido la cola. Las omisiones operativas no se presentan como servicios activos.

## G. Roadmap y alcance publicado

Actualizado el estado vigente al inicio del roadmap y una matriz POST-01 al final. Los estados anteriores de no publicación se conservan como historial fechado, sustituidos únicamente para el candidato efectivamente publicado: TIME-02, ECO-01/ECO-02, STAB-03, web corporativa, identidad, expedientes y móvil/PWA incluidos en 5473a90. No se considera publicado cualquier cambio local posterior ni completos los pendientes de contenido web, categoría redes, dispositivos físicos, staging remoto independiente, automatismos, anulación trazable de cobros, Nexo o contabilidad futura.

## H. Siguiente incremento recomendado

Primero resolver el P0 de acceso fiscal y aprobar el procedimiento de próximas publicaciones. Después, como siguiente incremento funcional del ERP existente, **anulación trazable de cobros de clientes ya contabilizados**, conforme al roadmap: autorización, motivo, contrapartida contable/conciliación y conservación del recibo original. Solo se recomienda; no se ha iniciado diseño, código, pruebas destructivas ni migraciones.

Sin commits, push, despliegues, cambios de configuración productiva o mutaciones de negocio durante POST-01. Las lecturas autenticadas se hicieron en memoria; no se crearon cuentas o tokens. Dos llamadas iniciales del harness temporal usaron un método inexistente de CacheManager y fallaron antes de las consultas; se corrigió el harness, no la aplicación, y se repitieron correctamente. Esos errores de consola se distinguen de los HTTP 500 de usuarios. Las peticiones de salud generan únicamente la telemetría normal de acceso.
