# DEPLOY-02 — Certificación local y preparación de staging

27/10/2026. **Sin acceso a producción, staging remoto, recursos de pago, commit, push, merge o despliegue.** No se desarrolló ECO-03, Nexo ni otro módulo. No se modificaron reglas fiscales ni históricos reales.

## A. Candidato y manifiesto

[Manifiesto](deploy-02-candidate-manifest.json): **1.687 fuentes**, identificadas por ruta, tamaño, modo y SHA-256. El digest identifica contenido local, no un nuevo commit ni la versión de producción. Se propone el conjunto integrado para QA; no se retiraron funcionalidades para reducirlo. Informes y roadmap se entregan como documentación acompañante; el review i18n permanece en el corte porque es entrada de pruebas.

Las referencias DEPLOY-01 y STAB-03 se localizaron realmente bajo `docs/`. Al comenzar, **cero diferencias** frente a las 1.677 fuentes del manifiesto DEPLOY-01. Sus assets correspondían a una copia de build separada: en el checkout habitual había 168 ausentes y 275 diferentes, por lo que no se certificaron como equivalentes. Se generó y verificó un artefacto nuevo.

Se revisaron 36 entradas de worktree y sus estados sin integrar ninguna otra copia. TIME-02 conserva sus 62 hashes. De STAB-03 cambia únicamente la prueba de recuperación, ampliada para versiones anteriores y auditoría; sus protecciones no se rebajan. [Drift e invalidaciones](deploy-02-drift-review.json), [Git](deploy-02-git-review.json).

## B. Dependencias y trabajo concurrente

[Clasificación verificable](deploy-02-change-classification.json): **384 fuentes pendientes respecto al HEAD local y 1.303 de contexto sin cambios**. No equivale a 384 novedades de DEPLOY-02 ni a una comparación con producción, que no se consultó. Etiquetas solapadas: funcionalidad existente, errores, migraciones, integridad/seguridad, frontend, identidad/PDF, documentación, configuración/operación y cambios ajenos a estabilización; los generados figuran aparte.

[Matriz de unidades](deploy-02-dependencies.md): TIME debe viajar con modelos/escritores/consultas/auxiliares/guardas/índices; economía con idempotencia, identidad, efectos, archivo y permisos. Expedientes, móvil, web y PDF comparten contratos. Separarlos exige otro corte y repetir sus pruebas, no copiar solo pantallas. Se conserva web corporativa, marca, expedientes municipales, móvil/PWA y los restantes módulos.

Decisión pendiente: `public/brand/arevantes-logo-light.svg` **ya estaba eliminado antes de esta fase**. No se restauró ni se borró nada adicional; no hay referencias actuales de ejecución, pero consumidores externos/cachés antiguos no están acreditados. Su retirada o compatibilidad debe aprobarse antes de publicar.

## C. Staging e aislamiento real

QA local: **http://127.0.0.1:8027**, independiente de la instancia habitual `localhost:8000`, cuyo proceso y base no se sustituyeron. La URL adicional es la excepción expresamente autorizada para DEPLOY-02. Se sirve una copia propia con build estático; no se abre otro Vite ni se inicia scheduler/worker.

Base `arevantes_deploy02_qa_test`, rol `deploy02_qa` sin superusuario/CREATEDB/CREATEROLE, clave aleatoria propia, configuración y credenciales privadas0600. Cookie, sesiones, caché/prefijo, cola y almacenamiento documental exclusivos. Mail log, disco local, backups automáticos deshabilitados, entorno saneado sin herencia de claves de integración; endpoints de fabricantes/geocodificación deshabilitados hacia loopback. El acceso conocido del usuario factory se retiró; admin/técnico usan secretos QA distintos. La preparación rechaza recursos o cuentas QA ya existentes, evitando un reset accidental.

Comparte **el clúster y hardware locales de desarrollo**, no es aislamiento físico. Esto explica la necesidad de serializar reconstrucciones. No se certificó un staging remoto ni se usaron previews, buckets, claves o datos productivos. `.cloud/config.json` quedó excluido e intacto; no se ejecutó el CLI Cloud. El plan remoto previo sigue siendo una propuesta, no evidencia de recursos actuales autorizados.

Acceso: archivo privado `storage/qa-credentials.json` en la copia QA, fuera del repositorio. La ubicación concreta se recoge en el informe de acceso local; ningún secreto se publica en los manifiestos.

## D. Versiones

PHP requerido por Composer: **^8.4.1**; probado **8.5.12**, requisitos/extensiones Composer satisfechos. Dependencias npm comprobadas. El root package no declara engines de Node; los engines reales de los paquetes se registran en [compatibilidad](deploy-02-runtime-compatibility.json).

El alias Homebrew `node@24` apunta a Node25.4.0: no prueba Node24. Se obtuvo un **Node24.22.1 temporal en caché npm**, sin cambiar el alias, el sistema, las dependencias del proyecto ni producción. Compilación, TypeScript, ESLint, i18n y las **59 pruebas frontend** pasan tanto en24.22.1 como en25.4.0. El artefacto principal se construye con24.22.1. No se cuentan las repeticiones como casos nuevos.

PostgreSQL/clientes18.6 locales. PHP tzdb2026.5, PostgreSQL tzdata2026c y Node24 tz2026e/ICU78.3: los nombres de versión difieren; las pruebas de Madrid (fold/gap/instantes/calendario) pasan. No se afirma equivalencia mundial ni futura. Tras actualizar tzdata hay que repetir verificaciones y revisar los índices funcionales temporales. ACL, políticas y particularidades del proveedor remoto tampoco se certifican con el PostgreSQL local. El runtime productivo actual y su PG externo no se inspeccionaron; la referencia histórica Cloud de23/10 indicaba PHP8.5/Node24.

## E. Migraciones y rendimiento

[Prueba incremental](deploy-02-incremental-proof.json): esquema anterior a TIME-02, **10.000 entregas y 2.000 facturas de proveedor adicionales**, más documentos, pagos, asiento equilibrado, banco/conciliación, series, proveedores, empresa, archivo asociado y auditoría. Perfil de carga elegido para QA; no medición ni garantía del volumen empresarial real.

Se verifican **16 tablas**, valores originales completos/recuentos, referencia documental y bytes SHA-256. Cero reservas históricas creadas; hora repetida sin UTC inventado. Diez migraciones TIME/ECO pendientes de esa base se aplican en orden y la segunda ejecución es idempotente. Las migraciones concurrentes anteriores están incluidas al construir la base representativa; la lista de pendientes real de producción sigue desconocida.

Último ensayo: **203 ms** de aplicación tras liberar el bloqueo. Un lector controlado bloqueó DDL: se obtuvo **55P03 a los2.028 ms**, conservando10.001 entregas, y después se migró correctamente. Límites2s/60s, sin subir parámetros del servidor. ALTER, guardas e índices no concurrentes requieren ventana; no extrapolar tiempos a producción. **12.960 aserciones**.

## F. Recuperación PostgreSQL y documental

**7 casos reales, 101 aserciones**: cifrado/firma/checksum, destinos marcados, exclusión de restauraciones concurrentes, errores parciales, conservación si se pierde autorización y rechazo de guardas ausentes. Restore real con inventarios de213 tablas/248 migraciones, restricciones/índices y16 triggers; huellas de20 tablas críticas.

El ensayo conjunto valida **PDF actual y versión previa**, bytes/SHA-256 y asociación con la auditoría restaurada. Detecta ausencia y alteración. La copia de archivos es independiente; SQL sigue declarando `pdf_files_recovered=false`. Las métricas adicionales acreditan el paquete sintético probado, no el almacenamiento real ni todos los tipos documentales del ERP.

Se encontró y corrigió una carencia real: el snapshot de corrección usaba serialización que ocultaba ruta/hash privados; ahora los conserva explícitamente en **auditorías futuras**. El modelo sigue ocultándolos normalmente. No se regeneran originales ni se rellenan auditorías antiguas. El token de revisión cambia; un formulario viejo debe recargar. Pruebas de corrección y recuperación repetidas.

Aceptación técnica: backup autenticado, cero diferencias de filas/estructura comprobadas, guardas/FK efectivas, referencias y cada archivo del corte coherentes, versiones anteriores presentes y errores detectados. RPO/RTO medidos en evidencia; **no hay objetivos empresariales nuevos aprobados**. No se declara SLA ni RTO global del ERP; el tiempo de SQL no acredita por sí solo todo el almacenamiento. El campo actual `rpo_seconds` mide antigüedad desde `completed_at`: no demuestra por sí solo el instante transaccional del snapshot ni la pérdida máxima de datos. Esa interpretación y la recuperación completa de archivos deben medirse contra objetivos aprobados antes de producción.

## G. Preflight e históricos

[Salida de lectura](deploy-02-local-preflight.json) y [consultas complementarias](deploy-02-additional-diagnostics.csv). Transacción repeatable-read/read-only, inventario de35 auxiliares UTC, índices/guardas y auditoría económica. El preflight usa el mismo almacenamiento sintético que la migración, no un directorio vacío que falsee ausencias.

Resultado esperado: revisión manual, sin reparación. Una hora repetida,10.000 vencimientos legados inequívocos y3 publicaciones seed sin auxiliar;2.001 referencias económicas inferidas. El original del fixture está presente y su hash coincide. Las consultas adicionales señalan una conciliación con estado bancario legado pendiente y una numeración sintética sin serie nativa. Son anomalías deliberadas/visibles del dataset, no hallazgos productivos.

Pruebas positivas/negativas de conciliación y contador: **1/8**, filas de prueba revertidas. Las secuencias internas PostgreSQL pueden avanzar aunque se revierta la transacción; sus huecos no se rellenan ni se confunden con numeración fiscal. La consulta del máximo interpreta solo formato nativo de ventas; formatos históricos y otras asociaciones requieren revisión, nunca renumeración inferida. Severidades: bloqueantes estructurales/colisiones/divergencia/contador nativo; revisión manual para ambigüedad, identidades, pagos/conciliaciones y custodia; advertencias e información separadas. El procedimiento productivo está preparado y **no ejecutado**.

## H. Escritores efectivos

[Matriz](deploy-02-writer-matrix.json):21 familias contrastadas con controladores/servicios y pruebas, separadas de las994 referencias estáticas originales. Una referencia no acredita ejecución ni cobertura de cada línea. Incluye API móvil, portal, trabajos, scheduler, SQL y límites del inventario externo.

Importante: GET de portal/vistas/descargas también escribe. Debe cerrarse tráfico y detener todos los procesos/versiones antiguos, revisar payloads en cola y reanudar coordinadamente. Algunos inserts legados sin auxiliar siguen admitidos; las guardas no sustituyen la parada. No se auditó ni certificó código de clientes externos desconocidos.

## I. Idiomas

[Inventario de211 candidatos](deploy-02-i18n-review.json): **182 visibles pendientes fuera del HEAD +13 heredados traducidos**,6 nombres/contacto invariantes y10 identificadores técnicos excluidos con ruta/razón exactas. Todos esos candidatos precedían esta fase; “nuevo” no atribuye autoría ni significa añadido en DEPLOY-02. Cadenas de pruebas:0 en ese inventario de fuentes.

201 entradas ES/EN cubiertas por pruebas del traductor real;195 traducciones y6 invariantes. Se preservan rutas, IDs, acciones y servicios. “Pedido” de materiales se aclara como **Material pedido** para evitar su colisión con pedido de venta. Checker global: **0 faltantes, 5.440 textos visibles,10 exclusiones revisadas y6.191 entradas bilingües**. Esto acredita el inventario estático, no una auditoría manual de todo texto dinámico/backend.

## J. Pruebas exactas

[Evidencia](deploy-02-verification-2026-10-27.json), con omisiones individualizadas. Los grupos se solapan; no sumar repeticiones ni omisiones como casos aprobados.

| Grupo | Aprobadas | Omitidas | Fallos | Aserciones |
| --- | ---: | ---: | ---: | ---: |
| General Laravel,1.060 casos | 1.020 | 40 | 0 | 14.906 |
| PG relacionado | 276 | 1 | 0 | 3.201 |
| Incremental con volumen | 1 | 0 | 0 | 12.960 |
| Diagnóstico adicional | 1 | 0 | 0 | 8 |
| Carreras económicas | 11 | 0 | 0 | 69 |
| Carreras identidad | 4 | 0 | 0 | 25 |
| Carreras temporales | 4 | 0 | 0 | 20 |
| Carreras fiscales | 4 | 0 | 0 | 34 |
| Carreras expedientes | 2 | 0 | 0 | 16 |
| Privilegios backend | 1 | 0 | 0 | 81 |
| Salud | 2 | 0 | 0 | 8 |
| API móvil en PG | 39 | 0 | 0 | 258 |
| Recuperación | 7 | 0 | 0 | 101 |

Frontend59/59 en Node24 y25; tipos, lint, i18n, compilación, formato/sintaxis, dependencias/plataforma y diff aprobados. Aviso de tamaño de chunks pendiente. La omitida PG de privilegios se ejecuta separadamente. Las40 omisiones generales no se cuentan como aprobadas por SQLite.

QA web:14 comprobaciones HTTP, incluyendo acceso, propuesta/factura draft/PDF, Compras/Gastos/planning, negativos de técnico y anónimo y rechazo de contraseña factory. Navegador WebKit:6 pantallas a1440/390px,12 respuestas200, sin errores JS ni desbordamiento global. Capturas de propuesta y factura inspeccionadas; pestañas/tablas conservan scroll interno. Español/inglés y marca verificados. **No hay teléfonos físicos, instalación PWA standalone ni certificación de Chrome/Android.** El Chrome solicitado por defecto no estaba instalado; no se presentó WebKit como Chrome.

Fallos iniciales registrados: saturación de locks al reconstruir muchas bases en paralelo (64 locks/100 conexiones, sin cambios), fixture de revisión obsoleto tras pago, metadatos de auditoría ausentes y harness de permisos/redirect. Se corrigió el código donde correspondía; los demás ajustes son de prueba/orquestación. Un fixture de archivo intentó usar el helper protegido de emisión fuera de transacción: se sustituyó por un PDF sintético independiente, sin debilitar la protección.

Tras el primer recorrido completo se ampliaron únicamente fixtures/consultas/herramientas QA. Se repitieron sus pruebas afectadas, la general y acceso/aislamiento. El backend de ejecución no cambió después de pasar la regresión de custodia. El candidato final mantiene hashes comprobados; no se acredita una instalación limpia futura de dependencias: vendor se copió y node_modules se compartió en lectura, con locks/árbol/plataforma comprobados.

## K. Runbook

[Procedimiento definitivo](deploy-02-runbook.md):15 pasos, identificación/aprobaciones, entorno, backups y corte conjunto, preflight, parada de escritores, control del hook Cloud, instalación/migraciones, lecturas, reanudación, monitorización y recuperación. Sin downs destructivos ni retorno automático a binario incompatible. Node24 temporal y QA local reproducibles, sin cambiar la versión productiva.

## L. Roadmap

Actualizado con estados distintos: desarrollo local, verificación aislada, QA local certificado dentro de este alcance, staging remoto no certificado, preflight productivo pendiente, preparación para autorización, autorización/publicación/verificación productivas no realizadas por esta fase.

## M. Dictamen

- **APTO PARA STAGING REMOTO en el runtime validado**, como elegibilidad técnica del candidato: exige primero recursos aislados/TLS/acceso y autorización. **No es un staging remoto certificado ni permiso para desplegarlo.** Cualquier runtime distinto requiere su propia verificación.
- **NO APTO PARA SOLICITAR AUTORIZACIÓN DE PRODUCCIÓN** todavía: baseline/runtime/volumen reales sin inspeccionar, preflight e históricos pendientes, originales y respaldos reales no probados, escritores externos sin acreditar, RPO/RTO sin objetivos aprobados y corte concurrente/SVG pendientes de decisión.

Próximo paso preparado: aprobar la propuesta de corte y el entorno remoto aislado; validar allí sus recursos/versiones antes de usarlo. La futura auditoría real y publicación requieren autorización separada. No se presupone qué funcionalidades existen ya en producción ni se marca ninguna publicada por pasar estas pruebas.
