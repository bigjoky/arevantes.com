# OPS-01 — Auditoría y recuperación controlada, 28/10/2026

**Dictamen: BLOQUEADO para activación productiva.** Auditoría y protecciones locales completadas; ninguna ejecución real, cambio de cola o integración productiva activada. [Evidencia redactada](ops-01-evidence-2026-10-28.json).

## A. Estado actual

Aplicación5473a9045a7be07d6f54df6de382a689071f66d0, deploymentdepl-a315ca58-cbcb-4116-aa10-abc9cdef77c1. SeguridadSEC-01 versionada4550293 y250 migraciones. Una App Flex512MB, una réplica. Colas database/default, retry_after90s, after_commit=false; cero workers/procesos Cloud, scheduler desactivado. P2D/hook y comando automático de migraciones siguen apagados/vacíos.

Seis jobs, todos inmediatamente elegibles por available_at antiguo, attempts0, reserved_atnull; cero failed_jobs. La comprobación final confirma mismos seis IDs, colas y SHA-256 de payload, sin cambios. Ausencia de fallidos no acredita funcionamiento cuando no existe worker.

Correo efectivo **log**, sin host SMTP ni clave Resend: no se acredita envío de correo. APNs sin credenciales completas y ningún dispositivo habilitado para el destinatario de esos tres avisos. Arevia usa Ollama con destino loopback y modelo arevia:0.1; embeddingsnomic-embed-text. Que Ollama no tenga API key no es por sí mismo un error; su disponibilidad/modelos en Cloud no se verificaron mediante llamadas. Deye/Huawei tienen campos de credenciales presentes, pero no se conectó a fabricantes ni se certifica salud. AI_INCLUDE_PERSONAL_DATA=false no equivale a autorizar un proveedor.

Los últimos health_checks persistidos son del15/08/2026: sus healthy de cola/scheduler/fabricantes están obsoletos y no contradicen la inspección actual. No se ejecutó system:health-check: consulta proveedores externos, incluido Ollama.

## B. Clasificación individual

Fechas en UTC para no confundir la hora repetida de Madrid; job6 corresponde a25/10 02:39:28UTC+02:00, primera ocurrencia. Referencias DEST son seudónimos de auditoría; no incluyen nombres, emails, tokens, direcciones ni contenido de conversaciones.

| Job | Tipo y creación UTC | Objeto / destinatario | Clase y motivo |
|---|---|---|---|
|1|GenerateAreviaReply ·21/09 09:17:37|Respuesta2, DEST-1; conversación y titular existen, permiso use-ai vigente|**C**. Sigue queued, sin contenido ni auditoría de generación, sin turno posterior. Más de un mes pendiente: titular debe confirmar vigencia o reformular. No ejecutar de forma retroactiva |
|2|GenerateAreviaReply ·23/09 18:02:19|Respuesta4, DEST-2; conversación y titular existen, permiso use-ai vigente|**C**. Mismas condiciones; decisión individual, no deducir vigencia de queued |
|3|GeocodeInstallation ·10/10 13:43:49|Instalación9, scheduled|**B**. Ambas coordenadas y fecha de geocodificación ya registradas; operación innecesaria. Que el handler actual previsiblemente salga sin acción no justifica consumir o borrar el histórico |
|4|SendWorkOrderPush ·23/10 22:41:04|Orden1 completed, DEST-3, asignación coincide; permiso de operaciones vigente|**B**. Aviso antiguo de orden terminada; objeto cambió después. Sin dispositivos/APNs disponibles |
|5|SendWorkOrderPush ·24/10 06:47:05|Orden1 completed, mismo DEST-3|**B**. Otra notificación histórica de orden terminada. No reemitir; el emisor activo no tiene ledger de entrega que permita garantizar deduplicación externa |
|6|SendWorkOrderPush ·25/10 00:39:28|Orden2 planned, DEST-3, asignación coincide|**C**. Objeto actualizado después, sin dispositivos habilitados y APNs sin configurar. Si todavía hace falta aviso, decidir y generar uno desde estado actual, no reenviar el payload viejo |

**A:0; B:3; C:3; D:0 por corrupción/incompatibilidad estructural de payload.** Los seis tipos/campos escalares son compatibles con el código actualmente activo. Hay, sin embargo, defectos operativos globales que bloquean su ejecución: no se interpretan como seis payloads corruptos.

Attempts0/reserved_atnull no prueban ausencia de ejecuciones manuales o copias antiguas. Arevia no tiene response_generated/failed para esas respuestas. Push carece de recibos duraderos y no se verificaron registros de Apple. La geocodificación existente no puede atribuirse inequívocamente a esta fila. No se ha ejecutado ningún handle para investigar.

## C. Riesgos confirmados

- Arevia serializa timeout240s con retry_after90s: otro worker podría reservar la fila mientras el primero sigue ejecutándose. Su generación puede hacer dos llamadas de180s por reparación de citas, además de recuperación de fuentes.
- El push activo no revalida destinatario, permisos, revisión o caducidad al ejecutar. No tiene idempotencia duradera y puede repetir dispositivos ya atendidos tras un fallo parcial. Si falta configuración, el cliente retorna sin enviar, lo que puede parecer procesamiento correcto.
- Arevia activa marca processing y vuelve a generar sin reservar una intención ni rechazar respuestas completadas. Usa el último turno al ejecutar; reintentos pueden duplicar generación o responder un contexto distinto.
- Geocodificación activa no revalida dirección/coordenadas tras recibir la respuesta: una edición concurrente podría quedar sobrescrita. La comprobación truthy también confundía coordenadas0 con ausentes.
- El scheduler existente registra fabricantes, descubrimiento, correo/avisos, contabilidad sync/recurring, facturas vencidas, compras/inbox, mantenimiento, indexación y limpieza. Cron no reproduce todos los minutos perdidos, pero estos comandos pueden seleccionar pendientes antiguos y producir efectos retroactivos. **No activar el scheduler de5473a90.**
- Estos tres jobs no crean por sí mismos facturas, cobros o asientos. No se ejecutaron procesos económicos para comprobarlo; el scheduler económico permanece fuera de la activación propuesta y requiere revisión específica de alcance/periodos.

## D. Correcciones locales, no publicadas

Commit **49c91a780392788057ac97ef5ac286dc61f47f32**, rama **fix/ops-01-controlled-jobs**, copia de trabajo `/Users/joaquinarevalobueno/.codex/worktrees/publish-customer-journey/arevantes.com`. Sin push ni despliegue; main remoto sigue4550293 y producción conserva5473a90. La instancia habitual8000 no se cambió ni se anuncia como demo de estas guardas.

- Integraciones desactivadas por defecto y puntos de despacho que respetan esa disponibilidad sin romper creación de órdenes/proyectos; Arevia informa indisponibilidad antes de crear una respuesta pendiente.
- Jobs nuevos separados en ops-push, ops-arevia y ops-geocode; se conserva default histórico sin consumirlo. Payloads anteriores carecen de metadatos de vigencia y revisión y se rechazan; **no se les añade ahora una fecha fresca para hacerlos pasar**.
- Vigencia mediante epoch UTC y huella de objeto/estado/destinatario; revalidación de permisos, estado y contexto. Propuesta conservadora:10minpush,15minArevia,1hgeocoding, pendiente de aprobación operativa.
- Una reserva duradera en AuditLog, bajo lock de la fila de negocio, impide repetir el handler para la misma revisión, incluso entre procesos. No hay tablas ni módulos de negocio nuevos. Metadatos de ejecución con UTC explícito; sin mensajes privados.
- Una reserva se conserva ante un fallo o aceptación externa incierta; no se vuelve a ejecutar automáticamente. Esto **no garantiza entrega exactamente una vez del proveedor**, ni un solo HTTP interno: APNs puede atender varios dispositivos, Arevia reparar citas y Nominatim hacer reintentos GET. Incertidumbre/efectos parciales requieren revisión, no borrado de la reserva.
- Geocodificación usa comprobación y escritura bajo lock tras la llamada: no sobrescribe dirección editada ni coordenadas existentes/cero ni expedientes cerrados. Arevia vuelve a comprobar turno/propietario/permisos antes de publicar, no pisa respuesta ya completada y contempla interrupción de un intento iniciado. Los mensajes que no llegaron a empezar y quedaron bloqueados se mantienen para decisión humana, no se fabrican respuestas.
- Se conserva el aviso nuevo de actualización por finalización sin reabrir órdenes; las asignaciones o revisiones antiguas no se reutilizan.
- after_commit=true y retry_after600 como valores propuestos; el guard rechaza presupuesto insuficiente. Un intento por job, timeouts90spush/geocode y480sArevia. APNs tiene timeouts explícitos y errores4xx/5xx no se presentan como éxito, salvo token inválido terminal gestionado deshabilitando ese dispositivo.
- Scheduler local: disabled por defecto; heartbeat_only únicamente system:heartbeat cada minuto con onOneServer/withoutOverlapping. El perfil approved_full conserva el catálogo anterior para revisión explícita: **no está autorizado ni recomendado para esta recuperación**.

La idempotencia depende de conservar el AuditLog de reservas y de que se ejecuten las guardas; no se permite limpiar reservas para forzar un replay. Si no se puede determinar el resultado externo, hay que revisar antes de crear una intención nueva.

## E. Pruebas

Solo fixtures sintéticos, HTTP/IA simulados y bases locales nuevas marcadas PostgreSQL17.6. Ningún job productivo, proveedor real o documentación histórica se utilizó para pruebas destructivas.

- Suite general: **1.041 aprobadas,48 omitidas,15.010 aserciones,0 fallos**; se conserva explícitamente el alcance de las omisiones.
- PostgreSQL17.6:40 casos funcionales/163 aserciones, más una carrera real entre dos procesos, con una única ejecución de efecto sintético. Pasada final de guardas+carrera:13 casos/57 aserciones, que incluye casos repetidos; no se suma a40 como pruebas únicas. Conjunto seleccionado distinto PostgreSQL:41 casos.
- Incluye duplicación/reintento, proveedor de aceptación incierta, órdenes terminadas, destinatario/permisos cambiados, expiración, tres formas de payload antiguo, contexto Arevia posterior, interrupción, resultado de geocodificación obsoleto, coordenadas0 y reserva demasiado corta.
- schedule:list local: disabled produce0 eventos; heartbeat_only produce1, sin ejecutar la tarea. Sintaxis, Pint, cobertura de traducción backend y diff correctos.
- La regresión inicial detectó incompatibilidad de guardas con emisores síncronos y dos expectativas de disponibilidad: corregidas en emisores/pruebas explícitamente aprobadas antes de la suite final. No se ocultaron esos fallos ajustando producción.
- PostgreSQL sintético se vuelve a detener; no se abrió ni se prorrogó la copia cifrada de recuperación. No se realizó verificación externa de entrega Apple, disponibilidad del modelo o fabricantes porque falta autorización.

## F. Configuración recomendada, exclusivamente futura

**Prerrequisito: publicación aprobada de la versiónOPS probada. Las variables nuevas no protegen el código5473a90, que todavía no las conoce.** No activar procesos sobre esa versión pensando que ya dispone de las guardas.

1. Mantener P2D/hook/migrate apagados. Retener default y tratar los seis IDs individualmente; nunca añadir default a una lista de colas operativas ni hacer queue:retry all.
2. Publicar guardas con OPS_*_APPROVED=false y OPS_SCHEDULER_PROFILE=disabled. Verificar código efectivo, reserva y estado de fuentes. No cambiar el mailerlog durante esta fase.
3. Tras aprobación por integración, elegir **una sola cola** para el primer piloto. Native worker Cloud: conexióndatabase, un proceso, cola explícitaops-geocode uops-push uops-arevia, tries1, sleep3s, rest1s, backoff60s, run-in-maintenance=false. Timeout90s para push/geo o480s paraArevia; DB_QUEUE_RETRY_AFTER=600 explícito y superior al timeout más margen. No iniciar tres procesos a la vez en Flex512 sin medición.
4. ParaArevia aprobar proveedor/endpoint/modelos, tratamiento de datos y disponibilidad. No instalar Ollama ni contratar infraestructura. ParaAPNs aprobar credenciales, dispositivos/destinatarios y efectos parciales; para geocoding aprobar el envío de direcciones al proveedor.
5. Scheduler, por separado y solo con aprobación: heartbeat_only cada minuto. Liveness no acredita salud funcional. system:health-check no está incluido porque contacta proveedores; sus recuentos agregan históricos y requieren lectura segmentada antes de usarlos como salud de colas nuevas. Fabricantes, contabilidad, correo, limpieza e inbox permanecen fuera.
6. Monitorizar por cola: antigüedad/cantidad, reservados, failed_jobs, bloqueos y reservas AuditLog sin final/uncertain, usando epochUTC nuevo. Distinguir default retenida de tráfico operativo. Alerta antes de la caducidad propuesta; resultados inciertos siempre humanos. No exponer payloads ni mensajes.
7. Parada futura inmediata de nuevas reservas: queue:pause database:<cola>, verificación de pausa y drenaje/revisión de trabajos en curso; no interrumpe un HTTP ya enviado. Después retirar/desactivar la configuración Cloud mediante operación aprobada. queue:restart solo recicla; Cloud repone procesos, y stop-when-empty no es una cuarentena. No usar esos mecanismos como garantía de parada. Reanudar explícitamente con queue:resume tras revisión.

Cloud aplica cambios de workers/scheduler guardando y redesplegando, y reinicia workers al publicar. Con nuevas réplicas se multiplican procesos: revisar recursos y exclusión antes. Fuentes: [Workers](https://laravel.com/cloud/docs/workers), [Scheduler](https://laravel.com/cloud/docs/scheduled-tasks), ayuda delCLI y código Laravel13 implantado.

## G. Operaciones que requieren autorización

- Quarentena/cancelación documentada de los jobsB3/4/5, conservando evidencia y payload privado. La propuesta más conservadora es mover a una cola retenida sin consumidor, no borrar registros.
- Decisión individual para1/2/6. ParaArevia, preferir confirmar/reformular y resolver los borradores pendientes con motivo/auditoría antes de permitir preguntas nuevas; no borrar conversaciones. Para6, decidir si se crea un aviso actual después de disponer deAPNs/dispositivo, no reenviar el texto histórico.
- Toda modificación de jobs o estados conversacionales debe comprobar en transacción ID+hash+attempts0+reserved_atnull y estado de negocio, registrar actor/motivo y abortar si cambió el corte. No hay script de borrado automático.
- Publicación del commitOPS, aprobación de ventanas/semántica de fallo, proveedor y configuración por integración, y alta por fases de workers y scheduler. Ninguna aprobación se infiere de que un job exista.

## H. Dictamen

**BLOQUEADO para activación controlada productiva hasta resolver las decisionesC, el tratamiento del backlog, la publicación de guardas y las autorizaciones por integración.** El candidato está probado localmente; producción sigue sin workers/scheduler y los seis trabajos intactos. No se ha iniciado Nexo, ECO-03, módulos nuevos ni automatización económica. Las incidenciasPDF/recuperación/retención/rendimiento de POST-01/SEC-01 siguen separadas.
