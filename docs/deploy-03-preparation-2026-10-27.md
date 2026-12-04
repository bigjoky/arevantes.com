# DEPLOY-03 — Preparación de staging remoto independiente

27/10/2026. **PREPARADO PARA APROVISIONAMIENTO AUTORIZADO**, sujeto a aprobar presupuesto regional y controles indicados antes de crear recursos. No es certificación remota, autorización Git, despliegue ni aptitud productiva. El checker se ha probado con fixtures; infraestructura real todavía no existe como QA autorizado.

## A. Infraestructura identificada

[Metadatos Cloud saneados](deploy-03-cloud-metadata.json): CLI0.6.0, consultas de control plane desde `/tmp`, campos limitados, sin variables/secretos, runtime aplicativo ni datos de negocio. `.cloud/config.json` identifica organización org-a277fe9c-01e8-4862-838b-884f249f0d62, aplicación app-a278002b-6929-4213-a40e-4ab5c197e220 y entorno productivo env-a278002d-4d7c-4fc2-8920-1034fe592f20. No se usó ese contexto para operar.

Arevantes: Frankfurt, producción main, PHP8.5/Node24, Flex512MB/1 réplica, sin hibernación, push-to-deploy activo. Dos previews, hibernación habilitada y mismo tamaño; no tienen certificación de aislamiento. Los tres tienen `deployCommand=php artisan migrate --force`. `usesDeployHook=false` deshabilita el disparador HTTP, **no** ese comando ni el despliegue por push. Scheduler false y listas de background processes vacías en instancias consultadas; no demuestra ausencia de cron externo.

Tres buckets privados R2 EU: producción y dos previews. No se inspeccionaron scopes de claves. Listas de clústeres DB/cachés administrados vacías: **no demuestra inexistencia de conexiones externas**. Endpoint/versión/roles productivos desconocidos deliberadamente. No aplicación QA independiente identificada en el inventario consultado. No se consultó plan/facturación. CI tests/lint no publica; workflow manual emergency-recover-production sí puede ejecutar recuperación/migraciones y no se invocó. Documentación antigua SSH no sustituye al mecanismo Cloud actual.

## B. Propuesta definitiva

Preferencia: organización QA independiente (evita compartir secretos, roles y límite de gasto con producción), plan Growth para acceso Basic Auth, aplicación `Arevantes-ERP-QA`, entorno `validation`, Frankfurt eu-central-1. URL técnica exclusiva HTTPS protegida; vanity opcional, sin nuevo dominio de pago. Nombres propuestos sin IDs inventados. Flex1GiB/1 réplica, scale-to-zero; comprobar memoria durante certificación. Alternativa512MB solo tras prueba de carga/OOM. Sin Redis, Reverb ni workers: PG exclusivo para sesiones/cache/colas con cookie host-only y prefijos/queue QA propios.

Clúster PG dedicado, no rama/base dentro de clúster productivo. Rol QA exclusivo, sin superuser/createdb/createrole/membresías ajenas; TLS verify-full, conexiones UTC, app Europe/Madrid. Mantener ownership compatible con RLS existente: un runtime no-owner sin políticas verificadas puede romper acceso. Separación de migrator/runtime se valida antes de imponerla; no desactivar RLS. Dos buckets privados (documentos y backups), claves independientes restringidas por bucket, PDFs sintéticos y hashes/versiones/auditoría. Ningún archivo productivo.

APP_ENV=production deliberadamente para conservar CSP/HSTS existentes en AddSecurityHeaders; APP_DEBUG=false. La segregación se demuestra por IDs, scopes y red. APP_KEY nueva, cookie QA Secure/HttpOnly/lax, SESSION_DOMAIN vacío, APP_URL QA; no editar identidad corporativa. Config de build/cache específica del destino, sin reutilizar config cache local. Correo log; fabricantes, banca, IA, APNs, Slack, webhooks/importaciones y geocodificación externa cerrados. Solo salida autorizada a PG/storage/control de plataforma; build downloads separados del runtime. No asumir que Cloud Growth ofrece firewall de salida: obtener evidencia o seleccionar alternativa antes de instalar código con capacidad de conexión.

## C. Arquitectura y dependencias

```mermaid
flowchart LR
  U[Revisor autorizado] --> TLS[TLS y Basic Auth en TODOS los hostnames]
  TLS --> A[Aplicación QA independiente / 1 réplica]
  A --> P[Clúster PostgreSQL QA / UTC]
  A --> D[Bucket documentos sintéticos]
  P --> R[Restore QA desechable autorizado]
  D --> R
  B[Bucket backups QA / otra clave] --> R
  A -. sin workers ni scheduler .-> Q[Colas y caché solo PG QA]
  G[Commit QA autorizado + locks + hashes] --> A
  X[Producción: sin vínculos, claves ni operaciones]
```

Dependencias bloqueantes por orden: autorización/coste → recursos y scopes → TLS/acceso/red → runtime/artefacto → aislamiento demostrado → permiso de instalación/migración → ensayos remotos → aceptación. Producción sigue otro proceso de aprobación.

## D. Configuración y herramientas

[Política bloqueada](../deployment/staging/policy.template.json), [contrato de normalización](../deployment/staging/README.md), [checker offline](../scripts/deployment/staging_guard.py), [tests](../tests/deploy03/test_staging_guard.py). Nada se carga automáticamente en Laravel/Cloud/CI. No se creó `.env` remoto funcional ni token. La plantilla tiene aprobación falsa, campos sin resolver y denylist de aplicación productiva, tres entornos y buckets conocidos. No se preparó comando capaz de aprovisionar/migrar: autorización es una barrera humana separada.

## E. Garantías y límites del control

El checker rechaza identidad diferente de allowlist aprobada, secretos que no coincidan con hashes QA o coincidan con denylist, DB_URL con host/usuario/base/password distinto o parámetros de override, bucket/key de backup compartidos, Redis, conexiones alternativas, APIs/webhooks/SMTP activos, scheduler/workers/push/hooks/jobs, comando de deploy no vacío, runtime o artefacto distinto, falta de pruebas y contexto Cloud discordante. No imprime valores. No lee el entorno productivo para obtener hashes. Allowlist QA nueva más prueba de scope es obligatoria cuando inventario productivo no está disponible.

**No demuestra por sí solo aislamiento:** recibe inventario normalizado privado; un `proof:true` requiere evidencia independiente. Falta implementar y revisar la recolección remota efectiva tras autorización. Auditor segundo compara todas las conexiones/config cache con control plane y ACL. Probar negativos con canarios QA prohibidos o simulador IAM; nunca escribir en producción para demostrar denegación. Probar grants y ausencia de membresías mediante catálogos de QA y scopes de emisión; no iniciar conexiones productivas. Registrar recibos con fecha/actor/destino/hash, redactar secretos. No arrancar aplicación ni migrar antes de aprobar estos controles.

Retirada: revocar usuarios/claves QA, apagar procesos, exportar evidencia/backups sintéticos según retención acordada y eliminar recursos solamente autorizado, confirmando IDs dos veces. No tocar nombres similares productivos. No fijar límite de gasto a organización compartida: podría pausar producción.

## F. Runtime

Referencia certificada: PHP8.5.12, Node24.22.1, PG18.6, PHP tzdb2026.5, PG tzdata2026c-r0, Node ICU78.3/tz2026e. Cloud publica PHP8.5; metadata confirma selector Node24 actual, no sus patches. PG administrado permite seleccionar versión, pero no se verificó oferta exacta18.6 ni capacidad de fijar patch. [Runtimes oficiales](https://laravel.com/cloud/docs/runtimes), [PostgreSQL](https://laravel.com/cloud/docs/resources/databases/postgres).

Antes de instalar: capturar PHP/extensiones/intls/tzdb, Node/npm/ICU/tz, `SELECT version()`/TimeZone, tzdata del proveedor y clientes pg_dump/restore; comparar con recibos. Diferente patch/tzdata/plataforma no es fallo automático del producto pero invalida equivalencia: repetir pruebas temporales Madrid gap/fold/caducidad, SQL/concurrencia/DDL, recovery con clientes compatibles y build/frontend. Si no hay PG18, evaluar destino alternativo o recertificación explícita de versión ofertada, nunca degradar producción ni asumir compatibilidad.

## G. Candidato Git

Se mantienen 1.687 fuentes DEPLOY-02 sin divergencias de contenido en la nueva comprobación; digest registrado `84e5b6d694d27afc06635002830eee578746f6d6506fe9a30aedc20baa526dfe`. La evidencia nueva conserva comprobación de modos/eliminaciones y de los748 archivos generados en la copia congelada DEPLOY-02: cero divergencias; no son los assets de la instancia activa. Corte: 384 pendientes y1.303 contexto según clasificación DEPLOY-02, no son 384 cambios de esta intervención. Base HEAD e4484989e160c548eac0ae50120d08a8ef640962 no contiene necesariamente el candidato. No commit/push/merge. Revisar SVG claro eliminado previamente y consumidores externos antes de publicación; no restaurado ni borrado ahora. Dependencias/migraciones/permisos/esquema cubiertos por manifiesto y matriz anterior sin cambios de aplicación. Artefacto remoto se reconstruirá y tendrá sus propias huellas, no se presupone identidad con los748 generados localmente.

## H. Pruebas locales

`python3 -m unittest discover -s tests/deploy03 -v`: **7 tests aprobados**, con variantes de destinos, credenciales, automatismos, pruebas ausentes, overrides, URL y runtime, contexto productivo, salida sin secretos y exits0/1/2. Plantilla no resuelta rechazada. Checker no tiene llamadas de red ni ejecutor de operaciones. Los ejemplos son sintéticos. No equivalen a prueba IAM/egress real.

No se repite la batería DEPLOY-02: fuentes certificadas intactas; referencia1.020 Laravel aprobadas/40 omitidas y59 frontend, con alcance y limitaciones del informe previo. No se ejecutó ninguna prueba remota ni se usaron datos reales. No modificaciones de esquema, código Laravel/React, bases, servidores8000/8027 ni reglas económicas/temporales.

## I. Certificación remota preparada, NO ejecutada

| Ensayo | Evidencia exigida / bloqueo |
| --- | --- |
| Clean install/build | Commit completo, locks sin cambios, versiones reales, hashes artefacto; tipos/lint/i18n59 frontend |
| Aislamiento/TLS | 401 antes de Laravel en todos los dominios, login QA, cookie/headers, scopes/grants, red y negativos con canarios; cero secretos en logs |
| PG/migraciones | Fresh e incremental desde baseline sintético,16 tablas volumen DEPLOY-02, DDL bajo lock/timeouts, idempotencia/concurrencia, FK/índices/triggers y RLS |
| Temporal/económico | Gap/fold Madrid, límites de caducidad, instantes UTC; identidad fiscal única y carreras, importes/pagos/asientos, guardas sin desactivar |
| Originales/recuperación | Versiones PDF sintéticas y AuditLog, hash antes/después, SQL+archivos cifrados coherentes, fallo/reintento/restore aislado y tiempos medidos |
| Permisos/APIs | Anónimo/administrador/técnico; permisos insuficientes y códigos esperados, API y escritura idempotente |
| CRM/propuestas | Sin email, aceptación papel/digital, visita previa reutilizada, proyecto sin fecha/técnico, dobles envíos |
| Planning/operaciones | Material disponible/pendiente, habilidades/conflictos, varias órdenes, entrega y cierre con pendientes diferenciados |
| Compras/Gastos | Recepción parcial/corrección trazable, factura proveedor, originales e identidad, sin duplicados por retry |
| Facturación | Cobro parcial/completo sin emisión automática; emisión expresa, histórico/contabilidad/custodia preservados |
| Frontend/móvil | Navegador autenticado desktop1440/móvil390, Chrome y WebKit; screenshots, errores JS/overflow, HTTPS/SW/PWA y al menos dispositivo real pendiente |
| Seguridad/diagnóstico | Probar ausencia integraciones reales/cron/jobs y rutas públicas bloqueadas, auditorías strict sintéticas, logs redactados |

Adaptar fixtures/ejecutores locales que rechazan remoto antes de estos ensayos; no retirar sus guards. Un fallo abre incidencia con severidad, dependencia, criterio de aceptación y responsable en roadmap. Todos los recibos remotos hoy pendientes.

## J. Costes y alternativas

Fuentes oficiales consultadas27/10/2026: [planes/tarifas](https://laravel.com/cloud/pricing), [facturación/ejemplos](https://laravel.com/cloud/docs/pricing), [Basic Auth Growth+](https://laravel.com/cloud/docs/environments#http-basic-authentication). No se consultó la factura de la organización. USD, antes de impuestos/cambio; no aplicar gratis inicial a cuenta existente. Descartada página marketing antigua contradictoria. Catálogo Stripe Directory no disponible en CLI instalada; se usan fuentes directas del proveedor, sin compras ni registros.

**Referencia pública Ohio, NO presupuesto Frankfurt:** Flex1GB $0,01786/h (cap mensual de referencia$12); PG0,25CU a$0,106/CU-h; PG storage$0,50/GB-mes según ejemplos oficiales. Crecimiento fijado0,25CU inicialmente, no autoscaling sin límite. Objeto$0,02/GB-mes, A$0,005/1.000 y B$0,0005/1.000. No extrapolar tarifa regional ni respaldo/PITR incluido sin cotización. Fuentes con tablas dinámicas no permitieron verificar tarifa Frankfurt exacta; requisito pendiente ANTES de contratar.

| Escenario ilustrativo, misma referencia Ohio | Uso sin cuota/IVA |
| --- | --- |
| 60h/mes web1GB + PG0,25CU,2GB PG,2GB objetos (documentos+backup),1.000A/1.000B | 1,0716 +1,59 +1 +0,04 +0,0055 = **$3,7071** |
| Permanente durante28 días (672h), mismos volúmenes/ops | 12 +17,808 +1 +0,04 +0,0055 = **$30,8535** |
| Dormido todo el mes | Persistencia de referencia **$1,0455**, sin compute; cuota del plan persiste |

Organización QA Growth nueva añade$20/mes y dispone$5 crédito de uso: ejemplos mínimos totales$20 / $45,8535 / $20, si ese crédito está disponible íntegro y sin otros consumos. No aplica crédito QA adicional si comparte organización. Mes de30/31d, PITR/retención, tráfico, backups extra, wakeups y variación regional cambian total; el ejemplo28d no afirma cap PG. El coste permanente se recalcula con segundos reales y tarifa regional. No autorizar gasto basándose en la referencia Ohio.

Recomendación proporcionada: nueva app y recursos exclusivos; organización QA Growth ofrece límite presupuestario independiente y Basic Auth. Alternativa misma organización Growth existente: menor cuota incremental si ya contratada (plan desconocido), pero comparte gobierno/gasto; aprobar RBAC/scopes y nunca cambiar límite global por QA. Starter$5 requiere otra solución de acceso privado y egress verificada (Basic Auth nativo no disponible); no usarlo público. VM/contenedor aislado con PG y proxy: alternativa si Cloud no ofrece versión/egress requeridos, sin tarifa inventada ni selección de proveedor, mayor carga de parches/backup/TLS. Continuar solo QA local cuesta cero nuevo servicio y no sustituye certificación remota.

Apagar/hibernar compute y PG reduce uso; retiene coste de almacenamiento, cuota, posibles snapshots. No configurar monitores públicos que despierten staging continuamente. Workers/scheduler siguen apagados. Retirada definitiva es operación aparte con autorización.

## K. Runbook

[Runbook DEPLOY-03](deploy-03-runbook.md):15 etapas, con guards antes de escritura, Git completo y runtime, aprovisionamiento, instalación/migración separadas, ensayos/recuperación/aceptación; producción bloqueada. Conserva DEPLOY-02 para parada de escritores/preflight/históricos.

## L. Roadmap

Actualizado el roadmap unificado con estados, dependencias y aceptación. DEPLOY-01/02 completados localmente; DEPLOY-03 preparación local terminada, recursos y certificación remotos pendientes. Preflight productivo pendiente y sin nuevos despliegues en esta intervención.

## M. Autorizaciones concretas pendientes

1. Aprobar arquitectura, organización/propietarios, cotización Frankfurt y techo de gasto, retención y objetivos RPO/RTO. Obtener prueba de control de salida de red; si no disponible, aprobar alternativa antes de ERP remoto.
2. Aprobar revisión del corte completo y SVG, commit/rama QA y push solo QA; no main ni merge. No se necesita autorizar ahora producción para avanzar después con QA.
3. Autorizar creación de recursos QA explícitos y credenciales de alcance QA. Capturar IDs/versión, actualizar política privada y certificar aislamiento; no copia productiva.
4. Autorizar instalación, migraciones y pruebas sintéticas remotas, adaptación guardada de ejecutores y restore QA desechable. Obtener aceptación funcional con resultados reales.
5. Más adelante y por separado: preflight productivo de lectura, resolución de bloqueantes y eventual ventana/despliegue productivo. Ninguna de estas acciones concedida por este documento.

## N. Dictamen

**PREPARADO PARA APROVISIONAMIENTO AUTORIZADO** como paquete local de diseño, herramientas y procedimiento; política de ejecución bloqueada hasta completar aprobaciones/destinos/pruebas. **STAGING REMOTO NO CERTIFICADO. PRODUCCIÓN NO AUTORIZADA.** Runtime exacto, cotización Frankfurt, egress, scopes, capturador efectivo y adaptación remota de ensayos pendientes explícitos. No se ocultan como verificaciones realizadas.
