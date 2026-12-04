# Historial recuperado de develop — 04/12/2026

Registro histórico, no plan vigente. Reúne las secciones del roadmap que solo
existían en la copia local de `develop` (respaldo
`backup/develop-wip-2026-12-04`) y que no estaban en `main` ni en las ramas de
saneamiento. El texto se conserva tal como se escribió: fechas, commits, rutas
`/tmp` y estados («local», «parcial», «no publicado») describen la situación de
ese momento y no se han vuelto a comprobar.

El estado vigente está en [roadmap.md](roadmap.md). El trabajo de cada bloque
continúa en su rama:

| Bloque | Rama |
| --- | --- |
| COM-01A.2 — acuerdos comerciales | `feature/com-01a2-commercial-agreements` |
| CTRL-01 — control y regularización | `feature/ctrl-01-economic-review` |
| FIN-02/03/05 — 303, 390, 347 y calendario | `feature/fin-fiscal-303-calendar` |
| REG-2026 — regularización histórica | integrada en `main` (UNI-FR) |

Las líneas «Sección original» indican bajo qué apartado del roadmap de develop
figuraba cada bloque.

> Sección original: Roadmap unificado de Arevantes › Informes Móvil 08 — 01/11/2026

## Recuperación de localhost — avance 10/11/2026

Copia de seguridad del repositorio y archivos de trabajo (sin dependencias reinstalables) y volcado PostgreSQL local en `~/Developer/Arevantes/backups/localhost-20261110/`. El volcado se restauró en una base temporal: 212 tablas públicas y 235 migraciones, iguales a la fuente; la base temporal se eliminó. Laravel Cloud confirma `c75d50b4231be1b8a046f912534a4116b824e701` como despliegue activo. Worktree independiente `~/Developer/Arevantes/production-sync-20261110/` basado en ese commit con componentes y pantalla COM-01 recuperados y adaptados de forma inicial a la navegación de producción; dependencias instaladas, build y 10 pruebas/39 aserciones correctas. La base habitual no se ha migrado. En una segunda restauración temporal se aplicaron correctamente 25 migraciones pendientes de producción; esto no demuestra por sí solo equivalencia funcional ni conservación de datos semántica. La vista previa `--pretend` falló porque una migración depende de objetos creados por migraciones precedentes no ejecutadas; la ejecución real en la copia temporal sí terminó. Pendiente reconstrucción desde cero, revisión de impacto y preservación selectiva de desarrollos contables e inmovilizado locales, regresión amplia, integración en localhost y comparación visual/funcional. COM-01A.2 no iniciado; producción intacta.

Actualización de recuperación: esquema de producción reconstruido desde cero en PostgreSQL temporal sin errores; base temporal eliminada. Inventario de 29 archivos locales distintos identificado. Recuperados en esta copia los archivos contables que admitieron combinación sin conflicto; cuatro archivos de contabilidad siguen pendientes de resolución manual (plan de cuentas, corrección de gasto, registro de acreedores y gestor de cuentas de proveedor). Hasta resolverlos y verificar la interacción con los controles de producción, esta copia no está lista para servir localhost ni para migrar la base habitual. Tres referencias de worktrees temporales inexistentes se limpiaron; no se eliminaron copias físicas ni respaldos.

Actualización adicional: integración manual preliminar de las cuatro zonas contables en la copia aislada, manteniendo la validación explícita de cuentas de producción y los controles locales de inmovilizado y líneas fiscales. No está validada: la regresión inicial SQLite ejecutó 52 pruebas, 28 correctas, y detectó errores al crear facturas históricas sin la identidad que ahora exige producción. La generación automática anterior de cuentas de proveedor también contradice el contrato explícito de producción y requiere adaptar flujo y pruebas sin asignar cuentas silenciosamente. Se conserva localhost anterior y no se aplican migraciones a su base. COM-01A.2 sigue pendiente de paridad. No considerar cerrados los conflictos hasta aprobar pruebas de integración y PostgreSQL.

SYNC-LOCAL, progreso de regresión: de los 24 errores iniciales, 23 provenían de fixtures de facturas sin número documental y uno de la ruta de inmovilizado ausente. Las pruebas usan identidad sintética completa y asociaciones contables explícitas; no se restauró la creación automática de cuentas. Se recuperaron las rutas de consulta y consola de inmovilizado y acreedores. La vista previa de un activo ya registrado bloquea el duplicado antes de recalcular su acreedor. Regresión inicial: 52/52 y 277 aserciones en SQLite y PostgreSQL temporal. Suite SQLite: 1.216 correctas, 59 omitidas, 16.422 aserciones; 107 pruebas frontend correctas. Regresión PostgreSQL separada: 138/138, 1.304 aserciones, y cuatro pruebas concurrentes correctas (134 aserciones); cada grupo utilizó base temporal independiente, eliminada después. Tras añadir una prueba negativa de cuenta no revisada y completar las rutas, 36 pruebas focalizadas/667 aserciones correctas. Build y TypeScript correctos; el catálogo frontend sigue señalando 80 cadenas faltantes, algunas ya presentes en la base de producción y otras correspondientes a las pantallas recuperadas. No se ha completado la preservación funcional ni la comparación visual, ni se han aplicado migraciones a la base habitual; localhost sigue en e6c1931. No afirmar paridad ni iniciar COM-01A.2 antes de cerrar esas verificaciones.

SYNC-LOCAL — revisión de traducciones y omisiones: 29 cadenas de inmovilizado y COM-01 añadidas al catálogo ES/EN; seis cadenas heredadas de navegación, notificaciones y CRM también incorporadas. Quedan 45 avisos en páginas heredadas de notificaciones/contacto; el chequeo de catálogo aún falla y no se declara cobertura completa. La suite actualizada pasó con 1.217 pruebas y 59 omitidas. Los nombres de las omitidas incluyen PostgreSQL, concurrencia, protección de roles y recuperación; de ellas se ejecutaron por separado en PostgreSQL temporal 11 de concurrencia económica, cuatro de identidad de facturas y seis fiscales (todas correctas), además de las cuatro pruebas concurrentes contables ya documentadas. Las restantes no se dan por verificadas. Las instrucciones permanentes de localhost impiden abrir un puerto alternativo para una instancia de revisión previa; no se ha comparado visualmente la integración ni activado, no se han aplicado migraciones a la base habitual y COM-01A.2 sigue pendiente.

SYNC-LOCAL — comprobación posterior: los procesos de 8000 y 5173 siguen sirviendo la copia `~/Sites/arevantes.com`; no se han cambiado. Repetidas 56 pruebas críticas de integración contable, navegación y COM-01, 805 aserciones, correctas. El catálogo conserva 45 cadenas heredadas pendientes. Sigue sin existir comparación visual autenticada de la integración: las instrucciones solicitan una instancia temporal aislada previa y a la vez reservan localhost:8000 como única URL, sin puertos alternativos. No se ha migrado ni sustituido la instancia habitual, y SYNC-LOCAL continúa pendiente.

> Sección original: Roadmap unificado de Arevantes › Informes Móvil 08 — 01/11/2026

## SYNC-LOCAL — activación del 10/11/2026

`localhost:8000` sirve desde `~/Sites/arevantes.com` el árbol integrado basado en producción `c75d50b4231be1b8a046f912534a4116b824e701`, con los cambios locales COM-01 y contables recuperados. La referencia Git de la copia sigue en `e6c1931`: la integración está sin registrar y no debe confundirse la referencia HEAD con el código servido. Se aplicaron 25 migraciones a PostgreSQL de desarrollo tras ensayarlas sobre una restauración actualizada; volcado anterior y configuración original preservados en `~/Developer/Arevantes/backups/localhost-20261110/`. Sin migraciones pendientes. La configuración local usa PostgreSQL en loopback y deshabilita servicios externos, colas y tareas programadas durante la revisión; restaurar esas capacidades requiere configuración local explícita, no se considera paridad de integraciones externas.

Verificado: login y sidebar, dashboard Comercial comparado con producción en lectura, CRM en escritorio/tableta/móvil, ficha COM-01 en los tres tamaños con instalación DEMO-COM01A y vista previa 1500 × 2,5 % = 37,50 €, inmovilizado local existente, alta y consulta de cliente ficticio `PRUEBA SYNC Cliente ficticio` (/people/8). La identidad de interfaz usa temporalmente el SVG canónico por configuración local; el logo personalizado y su referencia en BD se conservan. Pruebas posteriores a la integración: 63 casos/894 aserciones; branding siete casos/89 aserciones; TypeScript y build correctos. Previamente: 1.217 casos SQLite correctos, 59 omitidos, y pruebas seleccionadas PostgreSQL y de concurrencia registradas arriba. La consola de desarrollo muestra aviso React de un selector en presupuestos; requiere revisión. Quedan 45 cadenas heredadas sin catálogo y comprobación manual integral de los flujos financieros/permisos en la copia activada. No se declara aún paridad completa ni COM-01A.2 operativo. No commit, push ni despliegue.

## Regularización histórica de facturas recibidas 2026 — 10/11/2026

| Identificador | Estado | Dependencias | Criterio de aceptación |
| --- | --- | --- | --- |
| REG-2026-01 | Parcial: formulario, edición, CSV y PDF privado conectados | Revisión completa de incidencias, accesibilidad y tratamientos fiscales adicionales | Alta y CSV revisables, con errores y trazabilidad, sin efectos económicos. |
| REG-2026-02 | Parcial: confirmación del caso nacional sencillo con PDF verificado | Recepción acreditada, tratamientos fiscales adicionales y revisión de todos los caminos concurrentes | PostgreSQL aislado: seis pruebas de carreras, 38 aserciones, incluidas identidad repetida, cierres de mes/año y preparación/protección IVA. El cierre anual ensayado parte de meses cerrados; la prueba no agota todos los órdenes posibles. Véase [integridad y publicación](regularizacion-2026-integridad-publicacion.md). |
| REG-2026-03 | Parcial: permiso específico, flag desactivado por defecto y rutas protegidas | Comparación de dependencias con producción, revisión selectiva, CI y copia recuperable comprobada | Acceso administrativo protegido, 403 con flag desactivado y recorrido visual sintético en localhost:8000. Repetición PostgreSQL: 1.254 aprobadas, 59 omitidas, cero fallos o errores; concurrencia REG-2026 separada: seis aprobadas. No listo para publicar. |

Actualización local 28/11/2026: la confirmación ya normaliza una fecha de recepción idéntica a la fecha de emisión, dato duplicado que no aporta un hecho fiscal adicional y que bloqueaba espuriamente facturas sencillas importadas. Una fecha de recepción diferente sigue bloqueando el registro y explica de forma expresa que necesita revisión documental y fiscal; los campos desconocidos se enumeran en vez de ocultarse tras un aviso genérico. La interfaz aclara que el número solicitado es el de la factura del proveedor, nunca la orden o el número interno de contabilización; el ERP asigna los identificadores internos al registrar. «Notas» son observaciones internas. «Referencia documental» es el identificador complementario del justificante (albarán, contrato o expediente), distinto de ambos números; aún no existe un campo estructurado para ella y se conserva temporalmente en notas con el prefijo `Ref. documental:`. Dependencia abierta: contrato aditivo con campo tipado y trazable de referencia documental, mapeo CSV y persistencia separada en el gasto, sin reescribir filas históricas. Aceptación: confirmar una factura simple con fecha de recepción igual a emisión, rechazar una recepción distinta sin crear gasto/asiento y mostrar la razón accionable; verificar manualmente la fila de producción antes de confirmarla. No se modifican datos de producción ni se activa confirmación automática.

Separación de ejercicios: facturación calcula saldos de ejercicios anteriores con pagos y rectificaciones hasta el cierre, sin sumar asientos de apertura a las obligaciones; los movimientos se consultan por fecha efectiva. Se añadió confirmación entre ejercicios en las rutas ordinarias identificadas y comprobación visual autenticada de la advertencia sin registrar el pago. Candidata selectiva local `reg2026/candidata-ejercicio`, commit `8cc9966`, desde `590e69b`. Pruebas propias: 85 pruebas/1.250 aserciones y seis carreras/38 aserciones en bases PostgreSQL aisladas. Pendiente: validar históricamente cancelaciones o saldos heredados sin trazas completas, cubrir todos los circuitos ordinarios, integrar saldos históricos en todas las vistas de tesorería e informes, y disponer de una recuperación acreditada. No publicar aún.


Selector de ejercicio, continuación local: el año seleccionado se conserva en sesión; facturas de clientes/proveedores se filtran por emisión y movimientos por fecha efectiva. REG-2026 muestra una limitación y rechaza escrituras con 2024 o 2025 seleccionados; una fecha contable de otro año requiere confirmación expresa. Verificación PostgreSQL aislada: 82 pruebas, 1.144 aserciones en facturación, gastos, contabilidad, IVA, finanzas y fiscal; concurrencia REG-2026 separada: seis pruebas y 38 aserciones superadas. Revisión visual autenticada: selector 2025/2026 y limitación de REG-2026. Pendientes: saldos históricos a cierre (actualmente usan pagos acumulados), advertencia/confirmación para operaciones ordinarias de otro ejercicio, revisión completa de compras, tesorería, cierres y modelos, integración selectiva y recuperación verificable. No apto para producción.

Publicación REG-2026, 15/11/2026: la copia actualizada de PostgreSQL y los 16 objetos privados se cifraron, restauraron y cotejaron localmente; se verificaron las tres migraciones en un esquema aislado equivalente. La candidata selectiva `e175544` superó 93 pruebas PostgreSQL (1.384 aserciones), seis de concurrencia (38 aserciones), TypeScript y compilación. El CI de GitHub aprobó calidad, pero la suite PHP 8.4 terminó con ocho fallos y dos errores de correo corporativo, también reproducidos en el commit de producción `c75d50b`; PHP 8.5 quedó cancelado. Los dos fallos adicionales propios de la primera candidata quedaron corregidos y no reaparecieron. En ese momento la publicación quedó bloqueada; véase la actualización siguiente.

Actualización de publicación: corregido el aislamiento sintético de los tests de correo, el PR #163 se fusionó y las suites completas de PHP 8.4 y 8.5 y calidad pasaron en el commit `ce46b14`. La copia de producción se renovó y restauró antes de migrar; se cotejaron 11 tablas críticas y 16 objetos privados. Laravel Cloud activó ese commit y las tres migraciones de REG-2026 se aplicaron una vez. Se comprobó que facturas, pagos y asientos existentes permanecen idénticos, las consultas ordinarias responden y la ruta de regularización devuelve 403. En ese momento la opción permanecía desactivada y su uso requería autorización adicional.

Activación autorizada: el permiso específico se asignó al perfil exclusivo de administradores y el cambio se registró como evento de seguridad. Tras desplegar la configuración, el acceso se verificó con una sesión administrativa; los usuarios sin rol administrador siguen excluidos. No se registraron facturas ni preparaciones y se cotejaron sin cambios las tablas económicas y los objetos privados.


Continuación local: la regularización admite fechas de emisión de 2026 hasta el día actual, sin el antiguo corte fijo de noviembre. Tras confirmar, el pago acreditado se introduce desde la ficha habitual con su fecha y fuente real; se detectan reintentos y coincidencias completas de pagos en facturas históricas. Verificado en PostgreSQL aislado: 30 pruebas/348 aserciones en la candidata y en la copia local; seis pruebas concurrentes/38 aserciones. La ampliación a 2024–2025 y tratamientos fiscales no soportados sigue pendiente. Activación y permiso habilitados solo en desarrollo local; sin publicación.


Seguimiento 13/11/2026: producción sigue en `c75d50b`; PostgreSQL corresponde al proyecto Supabase Arevantes. Candidata selectiva local `590e69b`: 78 pruebas dirigidas y seis carreras superadas; suite completa del commit `590e69b` con seis fallos reproducidos en base; CI, recuperación y recorrido visual pendientes. Supabase confirma que el plan gratuito no incluye backups programados ni PITR; R2 figura en Laravel Cloud, vínculo exacto y recuperación de objetos pendientes. Respaldos y restauración no acreditados. Publicación bloqueada. Véase [integridad y publicación](regularizacion-2026-integridad-publicacion.md).

## SYNC-LOCAL — aceptación financiera parcial, 10/11/2026

La instancia integrada permanece en `localhost:8000`, con PostgreSQL local y sin trabajadores de cola ni programador activos. La cola está configurada en `database`: los trabajos pueden quedar pendientes en la base local, pero no se procesan durante la revisión. Las integraciones externas permanecen desactivadas.

Se corrigió el selector de presupuestos: los filtros vacíos se serializan como objeto y la interfaz tolera respuestas antiguas con un array. Verificados el valor inicial, cambio mediante teclado y visualización móvil; 19 pruebas de presupuestos y 214 aserciones correctas. El catálogo conserva 43 cadenas heredadas pendientes en notificaciones y contacto; su resolución completa queda como deuda independiente de i18n.

En navegador se verificaron asiento equilibrado, rechazo de asiento descuadrado, contabilización y reverso; alta de proveedor ficticio, asociación expresa de cuenta revisada, gasto con base e IVA y edición auditada; y borrador de factura sin asiento. También se consultó tesorería. Las pruebas de perfiles denegaron rutas financieras directas a usuario operativo y a perfil sin permisos; el perfil comercial predeterminado dispone de `view-finance` y puede consultar importes según la configuración existente. La ausencia de datos financieros en las respuestas del dashboard sin permiso, incluso en recargas parciales, está cubierta por pruebas automatizadas.

Regresión posterior a la corrección: 96 pruebas y 1.624 aserciones en PostgreSQL temporal; 59 pruebas y 889 aserciones financieras focalizadas; 107 pruebas frontend, TypeScript y compilación correctos. Quedan sin completar en navegador los recorridos de cierre contable, rechazo de cuenta sin revisar, correcciones prohibidas, duplicados y reversos de tesorería, y la comprobación integral de exposición en todas las respuestas. Las pruebas automatizadas no sustituyen esas comprobaciones solicitadas. Por ello SYNC-LOCAL sigue pendiente de aceptación completa y COM-01A.2 no se ha iniciado.

Los datos sintéticos conservados incluyen el gasto `EXP-2026-00018` de 121 € pendiente con su asiento, que afecta a los totales locales, el proveedor y su cuenta revisada, la factura en borrador `DRAFT-INV-NSGBYRF8` de 12,10 € sin asiento, y un asiento de 1 € con su reverso. Los usuarios temporales de prueba se eliminaron. No se han hecho commit, push ni despliegue.

SYNC-LOCAL — controles adicionales: creado el ejercicio sintético 2035 y cerrado únicamente enero, sin documentos previos. El borrador equilibrado `D-SYNC-CIERRE-2035` (/accounting/entries/75) fue rechazado al intentar contabilizarlo desde navegador; conserva dos líneas y no hay asientos contabilizados en 2035. Un usuario operativo recibió 403 al acceder al asiento. El periodo y el borrador quedan como datos de prueba, sin efectos en saldos.

El proveedor ficticio `PRUEBA SYNC proveedor sin revisar` (/suppliers/11) aparece en la bandeja con propuestas de cuentas aún no creadas; falta intentar su uso en una reclasificación y comprobar el rechazo. Sobre `EXP-2026-00018` se registró un pago ficticio en caja de 121 € (`PRUEBA-SYNC-PAGO-001`), se comprobó que la URL de edición devuelve 403 mientras figura pagado y se anuló desde el circuito autorizado. El pago permanece en historial, su asiento `AST-2026-000074` tiene reverso `AST-2026-000075`, y el gasto vuelve a pendiente con 121 € de saldo. No se comprobó todavía la repetición de identidad de operación ni los bloqueos de conciliación y cierre para tesorería.

La cuenta administrativa sintética se conserva como autor de la trazabilidad; su contraseña temporal fue sustituida por una aleatoria no conservada. El usuario operativo temporal y su sesión se retiraron. Persisten pendientes los demás casos de corrección protegida y la inspección de payloads para los cuatro perfiles. SYNC-LOCAL continúa sin aceptación completa; COM-01A.2 sigue sin iniciarse.

## SYNC-LOCAL — aceptación proporcional, 11/11/2026

**APROBADO** para la revisión local según los criterios acordados. Las verificaciones manuales de navegación, COM-01, cierre, gasto pagado y reverso figuran arriba; la reclasificación histórica se verifica con el comando existente, sin añadir una interfaz que producción no tiene. En PostgreSQL desechable se comprobó que la cuenta sin asociación revisada bloquea la aplicación sin modificar documento, asiento ni cuentas, y que la cuenta revisada permite la corrección conservando el asiento original. También pasaron comprobaciones de correcciones con ejercicio cerrado o declaración preparada, cancelación de pago conciliado, periodo cerrado, reversos y permisos. Las pruebas de concurrencia con conexiones independientes verificaron solicitudes repetidas y cancelaciones.

Las respuestas Inertia y rutas revisadas cubren administrador, comercial, técnico y perfil sin permisos; la respuesta financiera es nula sin `view-finance`, y la ficha comercial ajena se deniega. El perfil comercial vigente incluye `view-finance`, `manage-treasury` y `manage-accounting`, entre otros permisos existentes; no se ha cambiado esta política. Esto no constituye una auditoría exhaustiva de todos los endpoints. Resultados: 70 casos/1.150 aserciones focalizadas correctos; dos casos de concurrencia fallaron inicialmente por faltar el marcador de seguridad de base desechable y, tras marcar una base temporal nueva, pasaron con 70 aserciones; 20 casos/106 aserciones de cuenta y COM-01 y 27 casos/934 aserciones de respuestas/permisos pasaron por separado. Las bases temporales se eliminaron.

Localhost se ha arrancado con el script del proyecto en modo de revisión, sin trabajadores ni programador; PostgreSQL apunta a `127.0.0.1/arevantes`, el correo se registra localmente y los trabajos de cola pueden quedar pendientes sin procesarse. Las integraciones externas permanecen desactivadas. Los 43 avisos de traducción heredada siguen como deuda independiente. Respaldo anterior disponible en `~/Developer/Arevantes/backups/localhost-20261110/`; sin commit, push ni despliegue.

## COM-01A.2 — inicio, 11/11/2026

Estado **parcial, no operativo en navegador**. Añadido un servicio de cálculo puro con aritmética decimal exacta para comisión fija, porcentaje o tramos progresivos e incentivos unitarios de batería y cargador; redondea una vez al final y devuelve datos pendientes cuando falta una base o un recuento necesario. Rechaza porcentajes inválidos, tramos solapados y cantidades negativas. No persiste acuerdos, no determina vigencias ni autorizaciones y no crea liquidaciones. Diez pruebas de cálculo/17 aserciones correctas; formato PHP correcto.

Pendiente para aceptación: persistencia y editor, aprobación y versionado inmutable, vigencias e historial, asignaciones compartidas, permisos contractuales, simulación con acuerdo guardado, pruebas PostgreSQL y de concurrencia, interfaz y revisión visual. No se ha aplicado migración adicional. La ficha preliminar permanece en `/commercial/people`, pero no expone todavía el nuevo cálculo de acuerdos. COM-01B no iniciado.

## COM-01A.2 — avance de persistencia y autorizaciones, 11/11/2026

Estado **parcial; no revisable todavía como módulo**. Preparadas tres migraciones aditivas para acuerdos, versiones y decisiones; permisos contractuales independientes; y repartos históricos por oportunidad o instalación. No se han aplicado a la base habitual. La concesión inicial de los nuevos permisos está limitada al perfil administrador; los permisos financieros preexistentes no se han alterado. La propuesta de separación de cambios para revisión, sin ejecutar commits, está en `docs/plans/com01a2-commit-proposal.md`.

En servicios, un acuerdo por comercial y ámbito general admite borradores, edición auditada, envío, rechazo y aprobación; las versiones aprobadas no se editan mediante el modelo, la consulta por fecha no reactiva una versión antigua tras vencer una posterior y se rechaza aprobar condiciones retroactivas. Los repartos pueden quedar incompletos en borrador y su confirmación requiere 100 % exacto; no cambian el propietario operativo. Los acuerdos vinculados a un reparto se validan por titular y vigencia. Los permisos de edición, aprobación, consulta y asignación son independientes de contabilidad.

Pruebas PostgreSQL sobre bases desechables: 13 casos/122 aserciones de flujos, autorización y cálculo; una prueba concurrente/14 aserciones con dos procesos y conexiones independientes cubre reintento y dos aprobaciones incompatibles. Formato PHP correcto. No se han creado rutas ni pantallas para estos servicios ni se han aplicado migraciones a `arevantes`; la ficha preliminar continúa siendo la única visible. Tampoco se han creado datos de demostración nuevos en la base habitual.

Pendiente: terminar invariantes y protección de cambios por todas las vías, excepciones y prioridades, historial y edición completos de asignaciones, fuentes económicas verificadas, desglose y reparto de simulaciones con acuerdos guardados, rutas e interfaz autorizadas, concesión revisada de permisos propios, ensayos de migración sobre copia de desarrollo, aplicación segura local, pruebas de extremo a extremo, concurrencia adicional y revisión visual. No hay liquidaciones ni pagos COM-01B. No declarar COM-01A.2 terminada.

## COM-01A.2 — integración local parcial, 11/11/2026

Estado **parcial, no aceptado como fase completa**. En la base `arevantes` se aplicaron las cuatro migraciones `2026_11_11_120000` a `120300` después de ensayar instalación desde cero, actualización y reversión sobre una restauración temporal. Volcado previo restaurado y conservado en `~/Developer/Arevantes/backups/localhost-20261110/database-before-com01a2-20261111-184430.dump`. Las versiones aprobadas, decisiones y repartos confirmados tienen protección adicional mediante triggers PostgreSQL; los formularios de condiciones usan revisión para detectar cambios obsoletos.

Desde `/commercial/people/2/agreements`, un usuario autorizado puede crear y editar borradores de regla porcentual, fija o progresiva, indicar incentivos, enviar a revisión y aprobar o rechazar. Las versiones aprobadas se consultan por separado, indicando el momento de sustitución. Desde la misma pantalla se pueden preparar y confirmar repartos por oportunidad o instalación; se ha verificado en navegador un reparto ficticio 60/40 de `DEMO-COM01A`. El dashboard Comercial permanece independiente. Los permisos contractuales se añadieron sin modificar los permisos financieros anteriores; inicialmente están concedidos al perfil administrador.

La simulación de solo lectura utiliza una versión aprobada y reparto confirmado vigentes, con factura emitida, bloqueada, vinculada a la operación y asiento contabilizado coherente. Para la base porcentual se usa expresamente el neto sin IVA de esa factura; rectificaciones y datos incompletos bloquean el cálculo. Las cantidades de baterías y cargadores todavía carecen de fuente verificada y producen estado no calculable cuando existe incentivo. La prueba PostgreSQL aislada con factura ficticia de 1.500 € verifica 2,5 % = 37,50 € sin crear asientos durante la simulación. No se ha comprobado un resultado positivo de simulación en navegador con factura emitida local.

Datos sintéticos conservados: comercial `/commercial/people/2` con versión porcentual 1 y versión 2 desde 12/11/2026; comercial ficticio `/commercial/people/13` con regla fija de 50 €; reparto 60/40 en `DEMO-COM01A`; factura vinculada en borrador `DRAFT-INV-ROWH0CV7` (/sales/2), 1.500 € de base y 1.815 € con IVA, sin emitir ni asiento. El primer acuerdo sintético aprobado no define la nueva base de factura y por tanto no es calculable; la segunda versión sí la define. La cuenta administrativa temporal se cerró y su contraseña se sustituyó por una aleatoria no conservada.

Verificado en navegador: alta, edición, envío y aprobación de acuerdo, consulta de versiones y confirmación de reparto; revisión visual de formularios en escritorio, tableta y móvil, con correcciones de contraste y fecha. PostgreSQL aislado: 36 pruebas/883 aserciones, incluidas concurrencia, protección, permisos, Comercial y simulación; 107 pruebas frontend, TypeScript, lint focalizado, formato y build correctos. La simulación positiva solo se ha ejecutado en pruebas automatizadas aisladas.

Pendiente para completar COM-01A.2: excepciones negociadas y prioridades, evidencia verificable de equipamiento para incentivos, demostración completa de tramos y simulación positiva en navegador con datos locales legítimamente emitidos y contabilizados, ampliar la cobertura de concurrencia y autorización, y revisión funcional completa. Los datos de prueba no generan liquidaciones ni pagos de comisiones. Sin commit, push ni despliegue.

## COM-01A.2 — excepciones y simulación aislada, 13/11/2026

Estado **BLOQUEADO para aceptación integral**. Se añadió persistencia de excepciones negociadas con ámbito general u operación, prioridad, vigencia, motivo y decisiones; la excepción específica prevalece sobre la general y, en el mismo ámbito, prevalece la prioridad mayor. Se rechazan empates solapados y se protegen las excepciones aprobadas contra cambios directos en PostgreSQL. La simulación presenta la excepción aplicada y el desglose incremental sin redondeos intermedios. Ejemplo verificado por pruebas: factura neta de 1.500 € al 2,5 % = 37,50 €; una excepción porcentual del 3 % produce 45,00 € antes del reparto. Las rutas de acuerdos son `/commercial/people/{comercial}/agreements`.

Se ensayó la migración aditiva `2026_11_13_100000_create_commercial_exceptions` sobre una restauración y se aplicó a `arevantes` local. Respaldo previo: `~/Developer/Arevantes/backups/localhost-20261110/database-before-com01a2-exceptions-20261113-102930.dump`. Pruebas finales PostgreSQL aisladas: 18 casos, 129 aserciones, incluida concurrencia de acuerdos; TypeScript, lint del archivo modificado y build correctos. Las pruebas anteriores de integración cubrieron 27 casos y 357 aserciones. La concurrencia específica de aprobación de excepciones y la revisión completa de autorización y tamaños siguen pendientes.

En la copia desechable `arevantes_com01a2_ui_20261113_test`, mediante la interfaz y circuitos normales, se creó el comercial y operación `DEMO-COM01A2`, acuerdo aprobado al 2,5 %, reparto confirmado al 100 % y factura ficticia `FAC-2026-00001` con base 1.500 € y total 1.815 €. En navegador se comprobó versión 1, base y resultado 37,50 €; repetir la consulta conservó 78 asientos y cero pagos en esa copia. La factura previa de 1.500 € de la base habitual no se emitió. Esa demostración no se ha reproducido aún en la base habitual; el usuario temporal y documentos de ensayo solo existen en la copia. Localhost se ha restaurado a `arevantes`.

La clasificación de equipos existente admite texto libre y carece de certificación de inventario completo y trazabilidad obligatoria; no acredita cantidades históricas de baterías o cargadores. Los incentivos que precisan esas cantidades permanecen no calculables. Pendiente definir y verificar evidencia estructurada y completa, cubrir casos positivos y negativos, demostrar en navegador tramos, excepciones y reparto entre comerciales, probar concurrencia específica y completar revisión responsive. No se han creado liquidaciones ni ejecutado acciones en producción; no hay commit, push ni despliegue.

Verificación frontend adicional: 107 pruebas correctas (`npm run test:frontend`).

## COM-01A.2 — aceptación funcional y dependencia de equipos, 13/11/2026

**Núcleo funcional: pendiente de aceptación. Incentivos automáticos: pendientes, con bloqueo seguro.** Las líneas de presupuesto y venta disponen de producto opcional y cantidad; una oferta no acredita instalación y una factura no acredita puesta en servicio. Los equipos de instalación admiten producto, número de serie y documento de compra opcionales, y categoría libre. Los números de serie y movimientos pueden relacionarse con instalación, producto y documentos, pero esos enlaces no son obligatorios ni certifican por sí mismos que el conjunto registrado sea completo. No se han interpretado descripciones libres ni convertido ausencias en cero.

Dependencia de Almacén/Compras y Proyectos/Instalaciones: habilitar una clasificación estructurada inequívoca de batería/cargador, origen documental y vínculo trazable entre operación, instalación y equipo; registrar el estado elegible y sus fechas, distinguir unidades facturadas de instaladas y permitir acreditar que el registro de unidades pertinentes está completo. Aceptación: demostrar con datos verificables cantidades positivas y cero documentado, exclusión de equipos sin origen o no elegibles, tratamiento de sustituciones y fechas históricas, y pruebas positivas y negativas; hasta entonces el simulador debe mantener no disponible la cantidad y bloquear el incentivo asociado.

Prueba nueva `CommercialExceptionConcurrencyTest` con procesos y conexiones PostgreSQL independientes: ensaya reintentos simultáneos sobre la misma excepción, dos aprobaciones con prioridad y vigencia ambiguas, vigencias no solapadas y prioridades distintas. Los escenarios verifican decisiones únicas y ausencia de aprobaciones parciales. La aceptación del núcleo sigue pendiente de demostrar en navegador los tramos y las excepciones, reparto 60/40 con política de céntimos comprobada, recorrido positivo en `arevantes` sin alterar documentos ajenos y revisión en tres tamaños. Actualmente el simulador calcula el resultado por comercial y redondea su participación por separado: para una comisión común divisible entre varios participantes aún debe establecerse y comprobarse una distribución de céntimos que conserve exactamente el total. Si las condiciones individuales difieren, no debe suponerse que existe una comisión común.

Verificación de esta revisión: 9 pruebas PostgreSQL y 81 aserciones, incluyendo cuatro escenarios concurrentes de excepciones; 107 pruebas frontend, TypeScript, lint de la pantalla de acuerdos y formato PHP de los archivos de concurrencia correctos. No se han creado nuevos documentos, usuarios ni migraciones en `arevantes` durante esta revisión. La compilación correcta registrada en la revisión previa no sustituye la demostración de navegador pendiente.

## COM-01A.2 — reparto monetario, 13/11/2026

Estado: **núcleo no aprobado; corrección monetaria aún no integrada**. Se ha preparado `CommissionAllocator` para una bolsa común: redondea el total a céntimos con mitad hacia arriba, reparte por restos mayores y desempata por identificador ascendente del comercial. Pruebas: 37,50 € al 60/40 produce 22,50 € y 15,00 €; se verifican un céntimo, empate, tres participantes, orden independiente y redondeo inicial. Las reglas de reparto no están conectadas todavía al simulador ni a la persistencia, por lo que no debe considerarse corregido el comportamiento existente ni disponible una modalidad común o individual. Los repartos anteriores carecen de modalidad y no deben reinterpretarse; falta un cambio aditivo y explícito que permita marcarlos pendientes de revisión y seleccionar la modalidad en versiones nuevas, con permisos y condiciones propias para cada comercial.

La revisión autenticada de `/commercial/people/2/agreements` muestra el reparto histórico 60/40 y que no hay factura emitida vinculada. No se ha emitido la factura previa ni creado documentos nuevos. Pendientes las demostraciones de tramos, excepciones y ambas modalidades, el recorrido contable sintético en la base habitual, la revisión visual en tres tamaños y la comprobación de ausencia de efectos financieros. Incentivos por equipos siguen pendientes y bloqueados por falta de evidencia completa. Pruebas de esta iteración: 16 PostgreSQL y 101 aserciones, incluidas concurrencia y cálculo; 107 frontend y formato PHP de los dos archivos nuevos. Sin migraciones, commit, push ni despliegue.

También han pasado TypeScript, lint de la pantalla y compilación en esta iteración; la compilación advierte sobre paquetes grandes.

## CTRL-01 — Control y Regularización (16/11/2026)

Estado: implementación local preparada, **beta no activada ni aceptada**. Independiente de COM-01A.2; sin publicación, commit ni integraciones externas.

- Ruta: `/administration/economic-review`; acceso desde Administración de plataforma, condicionado a rol administrador y `manage-admin` en cada acción del servidor.
- Implantado: dashboard de registros reales con filtros, alta, ficha, revisión con motivo y responsable, historial completo por versión, instalación/cliente/documentos de venta relacionados, advertencias de posibles duplicados, vínculos verificables por tipo e ID, adjuntos privados acumulativos con SHA-256. No existe borrado HTTP. UUID e identidad económica únicos; bloqueo de fila y control de versión en edición.
- Separación económica: no escribe facturas, gastos, pagos, asientos ni declaraciones. Entradas/salidas excluyen descartados; pendientes excluyen regularizados y descartados; regularizados se muestran aparte. EUR solamente. No calcula IVA deducible ni deduce ingresos omitidos de diferencias entre conjuntos que pueden solaparse.
- Migración aditiva preparada: `2026_11_16_230000_create_economic_reviews.php` (registro, eventos, adjuntos). **No aplicada a arevantes**.
- Verificación: 5 pruebas focalizadas / 38 aserciones aprobadas en SQLite aislado (alta con instalación, consulta, revisión, historial, permisos de rutas, validación, duplicados, reenvío, edición obsoleta, regularización/descarte sin motivo, vínculo inexistente y adjuntos privados). TypeScript y build aprobados; build mantiene aviso de chunks grandes. Formato PHP/TSX aplicado solo a archivos nuevos.
- Bloqueo concreto: `pg_dump` contra `127.0.0.1:5432`, base `arevantes`, rechazado con `Operation not permitted` por el entorno de ejecución. No se obtuvo respaldo verificable, no se restauró PostgreSQL temporal, no se aplicó migración local y no se sembraron datos habituales. El navegador llegó a la ruta pero mostró error por tabla inexistente; se añadió respuesta 503 explícita mientras falta activar el esquema. No hay aceptación visual de escritorio/móvil.
- Datos DEMO-CTRL01: exclusivamente efímeros en pruebas aisladas; ninguno persistido en la base habitual.
- Pendiente inmediato / criterio de aceptación: desde un entorno con acceso autorizado al PostgreSQL local, crear y restaurar respaldo en una base temporal, ensayar la migración y pruebas allí, aplicar **solo esta migración** a arevantes, sembrar exclusivamente DEMO-CTRL01 y verificar con sesión administrativa el ciclo completo en escritorio y móvil. No ejecutar migrate:fresh en arevantes. No marcar entregado hasta realizarlo.
- Limitaciones beta: vínculos por identificador, sin buscador de documentos; revisión de correspondencia/importes manual; selección de instalaciones sin paginación; no acredita contabilización solo por vincular un registro. Siguiente mejora tras aceptación: buscador de documentos y comprobación de correspondencia entre tercero, instalación e importe del vínculo.

### COM-01A.2 — modalidades y reparto conectado, 16/11/2026

Implementadas modalidades explícitas en nuevas versiones de reparto: bolsa común con acuerdo de referencia y distribución por restos mayores (desempate por ID ascendente), y derechos individuales calculados sobre la base completa de cada acuerdo sin aplicar automáticamente el porcentaje de participación. Los repartos anteriores sin modalidad se conservan y el simulador los muestra pendientes de revisión. El resultado detalla participantes cuando los permisos permiten consultar acuerdos ajenos; no genera asientos ni pagos. Los incentivos sin evidencia de equipos continúan bloqueados. En esta entrega no hay opción contractual para aplicar la participación a un derecho individual: para usar esa regla se necesita una condición contractual explícita y su implementación.

La migración aditiva `2026_11_16_100000_add_commission_modes_to_assignments` se ensayó en una restauración y se aplicó en `arevantes`. Respaldo previo restaurado en `~/Developer/Arevantes/backups/localhost-20261110/database-before-com01-modes-20261116.dump`. En localhost se creó el reparto ficticio confirmado versión 2 de `DEMO-COM01A`, fecha 16/11, 60/40, y la nueva factura ficticia emitida `FAC-2026-00001` (`/sales/3`), base 1.500 €, IVA 315 €, mediante circuito ordinario. En `/commercial/people/2/agreements?simulation_assignment=2&simulation_invoice=3&simulation_date=2026-11-16` se verificaron 37,50 € totales y reparto 22,50 €/15,00 €. Antes y después de repetir la simulación había 79 asientos y cero pagos.

Para el 17/11 se confirmó la versión 3 ficticia con derechos individuales. En `/commercial/people/2/agreements?simulation_assignment=3&simulation_invoice=3&simulation_date=2026-11-17` se verificaron acuerdo porcentual 37,50 €, acuerdo fijo 50,00 € y total agregado 87,50 €. Esta versión futura sustituye al reparto de bolsa común a partir de esa fecha. El antiguo borrador `/sales/2` no se emitió. Pasaron 17 pruebas PostgreSQL con 108 aserciones, incluidos excepciones y concurrencia, TypeScript, lint y build. Quedan pendientes las demostraciones visuales de tramos y excepciones y la revisión responsive completa; por ello el núcleo aún no se declara aprobado. Sin COM-01B, commit, push ni despliegue.

### CTRL-01 — Diagnóstico del bloqueo de activación (16/11/2026)

- Recurso denegado identificado: apertura de socket TCP hacia `127.0.0.1:5432` desde el ejecutor; reproducción independiente con `socket.connect` devuelve `errno=1 (Operation not permitted)` y `psql` falla en el mismo punto, antes de autenticar. No se han podido verificar los privilegios SQL.
- PostgreSQL está escuchando en ese puerto (proceso local `container`). `pg_dump`, `pg_restore` y `psql` existen en `/opt/homebrew/bin`; clientes PostgreSQL 18.6.
- Destino `storage/app/private/ctrl01`: pertenece al usuario, modo 0700; escritura y lectura comprobadas. Escritura en el temporal del usuario también comprobada. Cambiar el destino no resuelve la denegación del socket.
- Comando que falla: `pg_dump --host=127.0.0.1 --port=5432 --username=developer --dbname=arevantes --no-password --format=custom --file=<destino privado>/arevantes-before-ctrl01-<fecha>.dump`. Los archivos de cero bytes NO son respaldos válidos y no autorizan continuar.
- La sesión no dispone de herramienta para solicitar acceso adicional al socket; las elevaciones del ejecutor están deshabilitadas. No se han usado sudo, cambios globales, desactivación de protecciones ni vías alternativas para eludir la restricción.
- Preparado el comando local `php scripts/local/activate-ctrl01.php`, a ejecutar desde la raíz del proyecto en un terminal del usuario con acceso normal a PostgreSQL. El script solo admite entorno local y base arevantes sobre loopback; se detiene si falla el respaldo o su restauración temporal, ensaya la migración y las pruebas focalizadas antes de aplicar exclusivamente CTRL-01 y preparar ejemplos sintéticos idempotentes. La ejecución en esta sesión se detuvo en el respaldo; no se ha validado aquí su recorrido completo.
- Estado de entrega: **NO OPERATIVA**. Migración habitual sin aplicar; sin DEMO persistidos; respaldo recuperable, ensayo PostgreSQL y aceptación visual pendientes. Producción y COM-01A.2 intactos.

### COM-01A.2 — demostración de tramos y excepciones, 16/11/2026

**Aceptación pendiente del caso de excepción rechazada en navegador.** Se creó y aprobó la versión sintética 3 del comercial 2, vigente desde el 18/11: del 0 al 1.000 € al 2 % y el exceso al 3 %. Con `FAC-2026-00001`, la [simulación local](http://localhost:8000/commercial/people/2/agreements?simulation_assignment=3&simulation_invoice=3&simulation_date=2026-11-18) muestra 20 € + 15 € = 35 €. El 19/11 rigen excepciones sintéticas aprobadas: general del 4 % prioridad 100, específica de instalación del 5 % prioridad 1 y específica del 6 % prioridad 2. Se comprobó en navegador que el borrador específico no se aplicaba (60 € general), que después de aprobarlo prevaleció la específica (75 €) y que al aprobar la específica de mayor prioridad se aplicó la excepción #3 (90 €), identificando versión, alcance y motivo. URL: `/commercial/people/2/agreements?simulation_assignment=3&simulation_invoice=3&simulation_date=2026-11-19`.

El flujo actual de excepciones permite borrador y aprobación, pero no ofrece una acción de rechazo en navegador; no se fabricó un rechazo en la base habitual. En PostgreSQL aislado se verificó que el resolver ignora una excepción con estado rechazado y que solo aplica aprobadas. Si se necesita demostrar un rechazo mediante la interfaz, queda pendiente ese flujo; no debe confundirse con el rechazo ya existente de versiones de acuerdos. Los incentivos por equipos sin evidencia siguen no disponibles.

Revisión visual de acuerdos, excepciones, repartos y simulador en 1440×900, 768×1024 y 390×844; consola del navegador sin errores. Corregido el texto espurio en importes y la pérdida de selección de factura, reparto y fecha al volver a cargar resultados. Se repitieron ambos ejemplos, bolsa 37,50 € (22,50/15,00) y derechos 87,50 € (37,50/50,00). Repetir simulaciones conservó 79 asientos y cero pagos. Pruebas focalizadas PostgreSQL: 12 y 69 aserciones; TypeScript y lint correctos. Sin cambios de CTRL-01, servicios externos, commit, push ni despliegue.

Verificación adicional del cierre: 107 pruebas frontend y compilación correctas tras ajustar la pantalla. La URL de revisión visual final mantiene seleccionados reparto, factura y fecha.

### COM-01A.2 — núcleo funcional aprobado, 17/11/2026

**COM-01A.2 — NÚCLEO FUNCIONAL APROBADO** para acuerdos, versiones, excepciones, repartos y simulaciones, con el alcance verificado en las entradas anteriores. Se añadió envío de excepciones a revisión y rechazo exclusivo de excepciones pendientes, con autorización contractual, revisión de concurrencia, motivo obligatorio y confirmación expresa; la decisión registra responsable, fecha y motivo. Se conserva la aprobación directa de borradores preexistentes y no se permite rechazar excepciones aprobadas. No fue necesaria una migración.

En `/commercial/people/2/agreements?simulation_assignment=3&simulation_invoice=3&simulation_date=2026-11-19` se creó la excepción ficticia #4 (instalación 2, prioridad 50, 20 %), se envió a revisión y se rechazó desde la interfaz. El historial muestra creación, envío y rechazo con responsable y motivo. La simulación continúa aplicando la excepción aprobada #3, prioridad 2, y muestra 90,00 €; el rechazo de mayor prioridad no se aplica. Los recuentos antes y después fueron 79 asientos y cero pagos. Revisión visual de la acción en escritorio 1440×900 y móvil 390×844. Las pruebas focalizadas PostgreSQL pasaron: 4 pruebas, 66 aserciones, incluyendo autorización, motivo, confirmación, repetición, estados incompatibles, historial y simulación. TypeScript, lint y build correctos.

Los incentivos automáticos de batería y cargador siguen pendientes de la integración con evidencia verificable de cantidades en Almacén/Compras y Proyectos/Instalaciones, y se mantienen bloqueados cuando esa evidencia falta. Sin cambios de CTRL-01, migraciones, servicios externos, commit, push ni despliegue.

### CTRL-01 — Verificación tras activación por el usuario (17/11/2026)

Estado actual: **registro y consulta activos en localhost; aceptación integral pendiente**. Esta actualización sustituye el estado previo de esquema sin aplicar, sin declarar completada la aceptación de Beta 0.1.

- Se reutiliza la instancia 8000; lsof confirma cwd del proceso PHP en `arevantes.com/public`. Dashboard administrativo con cinco movimientos DEMO-CTRL01 persistidos: entradas 162,34 €, salidas 76,78 €, importe pendiente 239,12 €, cinco pendientes. Ficha CTRL-4 enlazada a instalación ficticia #3 y revisión contable con historial de alta y modificación; salida de navegador CTRL-5 presente.
- Existe respaldo privado `storage/app/private/ctrl01/arevantes-before-ctrl01-20261116205528.dump` de aproximadamente 2,2 MB, modo 0600; pg_restore --list lee correctamente su catálogo. El usuario confirma ejecución del activador. Esta sesión sigue sin conexión TCP autorizada a PostgreSQL: no se ha comprobado de nuevo la restauración temporal, el registro de migraciones ni los conteos de tablas oficiales. No se ha repetido la activación ni aplicado migraciones adicionales.
- Repetidas las cinco pruebas focalizadas en SQLite efímero: 38 aserciones aprobadas, incluidos duplicados, autorización 403 y adjuntos privados. TypeScript aprobado. No equivalen a comprobación PostgreSQL ni al recorrido completo de navegador.
- Revisión móvil 390×844: detectado y corregido desbordamiento de controles en MovementForm mediante mínimos de anchura y columna explícita; captura posterior confirma campos dentro de la pantalla. Dashboard y ficha consultables desde sesión administrativa. La carga del justificante sintético no pudo completarse: el selector de archivos automatizado falla al establecer el archivo; no se ha acreditado adjunto persistido en localhost.
- Pendiente para aceptación completa: comprobar carga/descarga privada real, duplicado y 403 con sesión no autorizada en navegador, restauración y ensayo PostgreSQL acreditados y ausencia de efectos contables mediante conteos antes/después. Sin cambios de COM-01A.2, producción, commit, push ni despliegue.

### CTRL-01 — Dos controles de cierre (17/11/2026)

Estado: registro activo; **no se declara OPERATIVA Y VERIFICADA EN LOCALHOST**, pues la restauración PostgreSQL sigue sin acreditarse.

- Única prueba de navegador con PDF sintético pequeño: en CTRL-4, `waitForEvent('filechooser')`, clic en `input[type=file]` y `chooser.setFiles(['/tmp/DEMO-CTRL01-prueba.pdf'], {timeout:10000})` terminaron sin error; lectura DOM posterior de `input.files` devolvió `[]`. No se envió el formulario. El intento falla en el mecanismo de selección automatizada, antes de validación, autorización, almacenamiento o respuesta de subida; no demuestra fallo del sistema de adjuntos. No se ha modificado ese sistema.
- Alternativa TCP bloqueada: `curl -sS --max-time 5 -o /tmp/ctrl01-http-probe -w '%{http_code}\n' http://localhost:8000/administration/economic-review` devuelve curl 7 / HTTP 000. La alternativa ejecutada son peticiones autenticadas al kernel HTTP de Laravel en SQLite y disco de pruebas aislados, no TCP contra localhost ni contra CTRL-4 habitual. Comando reproducible: `php artisan test --compact tests/Feature/EconomicReviewTest.php --filter=pdf_attachment`. **1 prueba / 24 aserciones aprobadas**: PDF real, POST de revisión, movimiento correcto, bytes y SHA-256 correctos, descarga administrativa 200, rutas directas `/storage/...` y `/storage/private/...` denegadas 403, otro movimiento 404, comercial 403 en descarga y subida, reintento idéntico con versión anterior rechazado sin duplicar archivo, adjunto ni evento. Confirmada raíz configurada `storage/app/private`; no existe `public/storage`. No se acredita carga visual persistida en localhost ni deduplicación global por contenido al realizar otra revisión deliberada con nueva versión.
- Respaldos inventariados: cuatro dumps en `storage/app/private/ctrl01` y cinco en `~/Developer/Arevantes/backups/localhost-20261110`. Tres vacíos, inválidos. Los seis no vacíos pasan catálogo, extracción de migrations y lectura/descompresión completa (`pg_restore --file=- <archivo>` hacia `/dev/null`), pero ninguno contiene tablas ni migración CTRL-01. Todos son anteriores; no incluyen las cinco operaciones actuales. Archivo específico: `arevantes-before-ctrl01-20261116205528.dump`, 2.284.324 bytes, SHA-256 `21f8b983fb26b9b15141b50dc845650c0158979db619066a5ce8e6d99413600b`. Esto acredita legibilidad, no restaurabilidad ni cotejo con un hash previo.
- Bloqueo exacto: socket TCP a `127.0.0.1:5432` devuelve `PermissionError(1, 'Operation not permitted')`, antes de autenticación. Ejecutado `createdb --host=127.0.0.1 --port=5432 --username=developer --no-password ctrl01_verify_20261117`; error: `createdb: error: connection to server at "127.0.0.1", port 5432 failed: Operation not permitted`. No se creó base temporal. No hay mecanismo autorizado de elevación disponible; no se intentaron elusiones, sudo ni cambios de permisos.
- Comando de restauración documentado, **no ejecutado** por fallar createdb: `pg_restore --host=127.0.0.1 --port=5432 --username=developer --no-password --dbname=ctrl01_verify_20261117 --no-owner --no-privileges --exit-on-error storage/app/private/ctrl01/arevantes-before-ctrl01-20261116205528.dump`. Al ser respaldo anterior, para ensayar CTRL-01 requeriría aplicar exclusivamente su migración en esa copia temporal; no se ha hecho. No se presenta el respaldo como restaurado/verificado.
- En esta ejecución no se enviaron escrituras ni se ejecutaron migraciones, restauraciones o semillas sobre la base habitual. No se pudo cotejar de nuevo su contenido SQL por la denegación. Solo prueba focalizada y roadmap; producción, COM-01A.2 y contabilidad sin cambios, sin commit/push/despliegue ni servicios externos.


### CTRL-01 — Recuperación acreditada y cierre local (17/11/2026)

**CTRL-01 Beta 0.1 verificada en local**, con la salvedad expresa de que la carga visual automatizada sigue sin acreditarse. Esta entrada sustituye el bloqueo externo de recuperación de las entradas anteriores. No se repiten las pruebas de adjuntos ya aprobadas (24 aserciones HTTP autenticadas en entorno aislado); su implementación se conserva. El selector automatizado terminaba sin seleccionar el archivo (`input.files=[]`), antes del envío al servidor; no se atribuye a un defecto del servidor.

- Acceso real a `127.0.0.1:5432` permitido en esta ejecución; conexión PDO y herramientas PostgreSQL correctas. No fue necesaria elevación ni cambios de permisos o protecciones.
- Respaldo actual posterior a CTRL-01: `/Users/joaquinarevalobueno/Sites/arevantes.com/storage/app/private/ctrl01/arevantes-current-ctrl01-20261117-124029.dump`. Creado el **17/11/2026 a las 13:40:29 Europe/Madrid**, formato custom de pg_dump, permisos 0600; tamaño 2300567 bytes. SHA-256: `4e548e190bbd8ae701bd902152766c45c0e054d90aa985afa127939e2ce2884a`. El directorio privado existente se conserva; no se han incluido credenciales en comandos impresos ni documentación.
- Restauración real con `pg_restore --no-owner --no-privileges --exit-on-error` en base independiente `ctrl01_recovery_20261117124029_72b912`, creada exclusivamente para este ensayo. Comparadas **239 tablas**: conteos y SHA-256 de todas sus filas ordenadas, valores/estado de secuencias, esquema completo sin propietarios/ACL; incluye tablas, índices, relaciones, restricciones y políticas. Normalización limitada a tokens aleatorios restrict/unrestrict de pg_dump y formas equivalentes del cast de arrays literales varchar a text: PostgreSQL reescribe esas expresiones durante la restauración. No se ignoran tablas ni datos.
- El respaldo definitivo utiliza snapshot exportado desde transacción de solo lectura para cotejar el mismo estado consistente. Se restauran una sola entrada de la migración `2026_11_16_230000_create_economic_reviews`, las tres tablas CTRL-01, **5 operaciones DEMO-CTRL01**, sus historiales y relaciones sin huérfanos. Cotejo posterior de origen confirma tablas, filas y secuencias iguales a antes de este respaldo; no se alteraron datos habituales ni se aplicaron migraciones.
- Base temporal eliminada tras el éxito. Las copias temporales de los intentos previos se eliminaron también; los respaldos se conservan. Informe privado: `/Users/joaquinarevalobueno/Sites/arevantes.com/storage/app/private/ctrl01/recovery-20261117-124029.json` (modo 0600), con huellas y resultados. El primer cotejo textual se detuvo por las expresiones equivalentes de arrays; al reutilizar ese primer dump después cambió el estado del origen y se rechazó la comparación de datos. La aceptación corresponde únicamente al nuevo dump consistente y verificación final satisfactoria documentados aquí.
- Alcance del respaldo: **PostgreSQL**; pg_dump no incluye los archivos de adjuntos del disco privado. La aceptación no acredita carga visual automatizada ni recuperación de archivos fuera de PostgreSQL.
- Sin cambios del módulo, COM-01A.2, contabilidad o producción; sin commit, push, despliegue, integraciones externas, colas ni tareas. Solo recuperación y documentación.

## CTRL-01 — Beta 0.2: conciliación documental y dashboard privado (17/11/2026)

**Estado: APROBADA EN LOCALHOST**, con los límites de esta beta indicados abajo. URL: `http://localhost:8000/administration/economic-review`. No publicada. Se conserva el esquema y los movimientos de Beta 0.1, sin modificar COM-01A.2.

### Implantado

- Entrada convertida en dashboard propio: entradas/salidas registradas, volumen y número pendientes, conciliadas, regularizaciones acreditadas, documentación insuficiente, discrepancias, posibles duplicados, antigüedad máxima y media de días desde registro hasta conciliación (muestra explícita). Importes EUR de registros persistidos; no son saldos ni IVA deducible.
- Progreso por etapas con numerador, denominador y porcentaje reales: registro, documentación, conciliación, revisión contable/fiscal y regularización. Base: operaciones del periodo/instalación/tipo/estado/medio, excluidos descartados. La bandeja filtra el listado, no cambia el denominador del dashboard. Cada etapa abre sus operaciones. Las etapas son acumulativas y sus importes no se suman.
- Evidencia aditiva `review_evidence`: documento, huella de datos comprobados, responsable, fecha y decisión por etapa. Secuencia obligatoria; no hay avance automático por coincidencia de importes. Documentación pendiente/régimen sin verificar impiden acreditar etapa. Una discrepancia de importe impide confirmar conciliación. La regularización requiere vínculo válido, decisión y todas las etapas previas. Los históricos no se rellenan ni se reinterpretan como evidencia.
- Vinculación por tipo e identificador a factura emitida, factura de proveedor, gasto, cobro, pago o asiento. Validación de existencia/estado, dirección económica, moneda e instalación, también a través del documento padre de cobros/pagos. Documentos anulados y borradores rechazados. Asientos con importe no comparable: decisión manual, nunca suma automática de débitos/créditos. Datos comprobados o documento cambiados invalidan las etapas vigentes; decisiones previas quedan en eventos. Bloqueo de fila/versionado y rechazo de un documento ya conciliado por otra operación.
- Ficha con origen y documento, fechas, importes, diferencia del par, estado de verificación y decisiones legibles. Resumen por instalación de entradas/salidas, conciliados, pendientes y discrepancias. Documentación económica relacionada: hasta 20 registros recientes por tipo, sin sumar facturas con sus cobros ni documentos derivados. No se interpreta una diferencia como deuda o ingreso omitido.
- Bandeja filtrable: documentación, conciliación, discrepancias, duplicados, revisión contable/fiscal, regularizados y etapas. Listado y alta accesibles sin crear pantallas adicionales. Evolución mensual de entradas/salidas, medios de pago, estados e instalaciones con pendientes. Agregaciones mensuales/medios/estados en SQL; documentos cargados por lotes para evitar consulta por cada movimiento. Evidencias vigentes se contrastan en memoria para los registros del filtro; no se ha hecho ensayo de carga masiva.
- Solo administradores con `manage-admin`, autorización en todas las rutas, sin introducir datos privados en props compartidas o rutas nuevas. Se conserva el mecanismo de adjuntos privado y el historial. El módulo solo escribe sus tablas: no genera ni edita facturas, pagos, gastos, asientos o declaraciones; los períodos/documentos oficiales permanecen bajo sus circuitos existentes.

### Migración y recuperación

- Única migración habitual aplicada: `2026_11_17_180000_add_evidence_to_economic_reviews.php`, columna JSON nullable sin backfill. Ensayo previo en restauración PostgreSQL independiente; conservación de filas CTRL y tablas anteriores comprobada antes de pruebas destructivas exclusivamente temporales.
- Respaldo previo restaurado: `storage/app/private/ctrl01/arevantes-current-ctrl01-20261117-164327.dump`, informe privado `recovery-20261117-164327.json`. Restauración, cotejo de 239 tablas/esquema/secuencias y pruebas PostgreSQL aprobados; base temporal eliminada antes de aplicar la migración local.
- Respaldo posterior con seis operaciones y evidencias restaurado también: `storage/app/private/ctrl01/arevantes-current-ctrl01-20261117-164839.dump`, SHA-256 `9eaadcb7b85885a668e350eef52a47e5cd64dca711baa42c436da722464842fa`, informe `recovery-20261117-164839.json`; base temporal eliminada. Los dumps no incluyen archivos privados ajenos a PostgreSQL.

### Verificación y datos de revisión

- Pruebas focalizadas: 8 pruebas / 136 aserciones aprobadas en PostgreSQL temporal y SQLite efímero. Cubren flujo de evidencias, invalidación por cambio documental, incompatibilidades de dirección/instalación, diferencias, filtros de periodo, acceso administrativo/denegación sin payload privado, historial, duplicados, versión obsoleta y PDF privado/reintento. TypeScript y build aprobados; permanece el aviso general de bundles grandes. No se ejecutaron suites generales.
- Revisión visual en 1280×720, 768×1024 y 390×844: dashboard, progreso, gráficos, filtros/listado, alta, ficha y cuatro decisiones consecutivas. Corregidos desbordamiento mínimo de selects, selección de filtro tras navegación, acceso a pendientes por instalación y reinicio del formulario con versión persistida tras guardar. Consola sin errores.
- Se mantienen los cinco movimientos DEMO-CTRL01 sin editar sus históricos. Creado solo `CTRL-6`, referencia conceptual `DEMO-CTRL02 conciliación documental de prueba`, con vínculo de solo lectura a factura sintética existente #3 e instalación ficticia #2. Se completaron las cuatro etapas explícitas con motivos que identifican el ensayo y ausencia de efecto fiscal. No se crearon facturas de prueba nuevas ni se modificó la factura/instalación/acuerdo COM-01A.2.
- Dashboard al cierre: 6 operaciones; entradas registradas 1.977,34 EUR, salidas 76,78 EUR; cinco pendientes por volumen 239,12 EUR; una conciliada y una regularización interna acreditada, ambas la misma operación sintética; cada etapa acreditada 1/6 (16,7 %). No son actividad real ni saldos oficiales.
- Cotejo antes/después del recorrido: huellas y conteos idénticos en las siete tablas oficiales comprobadas (`sales_documents`, `sales_document_payments`, `supplier_payments`, `expenses`, `journal_entries`, `journal_lines`, `tax_returns`). No se repitieron auditorías anteriores, no se hicieron commit/push/despliegue ni se activaron integraciones, colas o tareas.

### Límites

Vínculo único por operación y selección mediante tipo/ID; no reparto parcial ni conciliación de múltiples documentos, ni interpretación automática de rectificativas/reembolsos. Identidad del tercero y tratamiento contable/fiscal se comprueban por decisión administrativa motivada; no hay prueba automática de presentación fiscal. Consultas preparadas para esta beta, sin benchmark masivo. La carga visual automatizada del selector de archivos sigue sin acreditarse, aunque el endpoint privado y su reintento están verificados; no se atribuye ese límite al servidor. No hay exportación ni ejecución de correcciones.

### Beta 0.3 — Estadísticas privadas avanzadas (PENDIENTE)

Tendencias temporales; análisis por instalación, tercero y categoría; antigüedad y concentración; medios de pago; indicadores de conciliación/regularización; filtros y comparativas de periodos. Depende de uso y evidencias de Beta 0.2. Aceptación: consultas contrastables, periodos comparables y privacidad administrativa mantenida. No implementada ahora.

### Beta 0.4 — Regularización asistida (PENDIENTE)

Preparación de expedientes y propuestas de corrección documental, contable y fiscal, referenciando documentos/asientos existentes. Validación humana antes de ejecutar cualquier corrección, mediante circuitos oficiales y sus protecciones. Aceptación: ninguna corrección implícita y trazabilidad de decisión/evidencia. No implementada ahora.

### Beta 0.5 — Informes (PENDIENTE)

Informes por periodo, instalación y estado; exportaciones autorizadas; historial de decisiones/evidencias y seguimiento de pendientes. Depende de definiciones y privacidad de fases anteriores. Aceptación: reconciliación de cifras con filtros de origen y comprobación de autorización en cada exportación. No implementada ahora.

## CTRL-01 — Beta 0.3: estadísticas privadas y comisiones (cierre 18/11/2026)

**Estado: CTRL-01 Beta 0.3 APROBADA EN LOCALHOST.** Esta entrada sustituye el estado pendiente de Beta 0.3 indicado en la planificación anterior. URL: `http://localhost:8000/administration/economic-review`. Sin publicación ni despliegue.

### Alcance implantado

- Dashboard existente ampliado con naturaleza económica, instalación, tercero, comercial, intervalo/mes y tramos de antigüedad. Los indicadores abren los registros que los componen. Se conservan evolución mensual, medios de pago, progreso con denominador explícito y tiempo medio de conciliación. Los volúmenes con asiento vigente vinculado y sin asiento verificado se identifican por separado; una referencia contable no equivale a prueba de regularización fiscal. Solo se agregan importes de movimientos persistidos, nunca importes de simulaciones como si fueran pagos.
- Naturaleza `commercial_commission`, beneficiario del registro de usuarios comerciales, fecha efectiva, medio de pago, instalación u oportunidad, acuerdo/versión aprobados y referencias opcionales a reparto/factura de simulación. Referencias a evidencia de recepción, origen documentado de fondos y tratamiento fiscal revisado; se reutilizan adjuntos privados, versionado e historial. Las condiciones contractuales no se copian ni se editan desde CTRL-01.
- Consulta de COM-01 mediante `AgreementWorkflow` y `SavedAgreementSimulation`, de solo lectura y con sus permisos originales. Se comprueba beneficiario, aprobación, vigencia, pertenencia del reparto y factura a la operación. La simulación se identifica expresamente como referencia, no liquidación aprobada, obligación exigible o pago. Sin referencia económica verificable, no se inventa una diferencia.
- La falta de acuerdo aplicable/documentación impide avanzar hasta regularización. La acreditación documental de efectivo requiere referencia de recepción y archivo privado; las etapas contable/fiscal y de regularización requieren referencia del tratamiento fiscal, además de las evidencias secuenciales existentes. Una diferencia frente a la simulación bloquea el avance de conciliación mientras se revisa. Los registros pueden permanecer pendientes sin inventar justificantes ni retenciones.
- Acceso general: rol administrador y `manage-admin`. Acceso a comisiones: además `view-commercial-sensitive-amounts` y `view-other-commercial-agreements`; la simulación conserva sus permisos específicos. Un administrador sin esos permisos no recibe las comisiones en agregados, listado, ficha, datos contractuales, relacionados ni adjuntos. Permisos de Tesorería o COM-01 por sí solos no habilitan CTRL-01. No se añaden exportadores ni rutas públicas.

### Migración, recuperación y datos locales

- Migración aditiva `2026_11_17_190000_add_commission_classification_to_economic_reviews`: naturaleza económica, beneficiario con FK restrictiva y metadatos JSON. Consta aplicada una sola vez en `arevantes`; no se han aplicado migraciones en este cierre. No se rellenaron clasificaciones de registros anteriores ni se modificaron históricos.
- Respaldo previo restaurado y cotejado en PostgreSQL temporal antes de la aplicación: `storage/app/private/ctrl01/arevantes-current-ctrl01-20261117-172820.dump`, SHA-256 `7b8f028f8f200c57e4439791f7171259adf8fbcbb2574e9e4e78ec6ccf29038f`; informe privado `recovery-20261117-172820.json`. Ensayo de la migración y batería focalizada satisfactorios; copia temporal eliminada. El respaldo PostgreSQL no incluye los archivos del disco privado.
- Conservados los seis movimientos anteriores. Único ejemplo nuevo: CTRL-7, `DEMO-CTRL03 comisión en efectivo pendiente`, salida sintética de 40 EUR, comercial ficticio #2, instalación ficticia #2, acuerdo #1 versión 2 (ID #2), reparto #3 y factura de prueba existente #3. Referencia simulada 37,50 EUR, diferencia 2,50 EUR; sin evidencia de recepción ni tratamiento fiscal acreditado, continúa pendiente. Alta y revisión motivada guardadas. No representa un pago real ni se ha generado recibo ficticio.
- Dashboard general previamente comprobado: siete operaciones sintéticas; entradas 1.977,34 EUR, salidas 116,78 EUR, seis pendientes por 279,12 EUR. En el filtro de comisión del 17/11: una operación, 40 EUR registrados/pendientes, cero pagos documentados y una diferencia. La referencia simulada de 37,50 EUR no incrementa los desembolsos.

### Verificación final (18/11/2026)

- Acceso efectivo al repositorio original y a PostgreSQL local `arevantes` confirmado. `lsof` confirma puerto 8000 servido por PHP desde `/Users/joaquinarevalobueno/Sites/arevantes.com/public`; se reutiliza la instancia existente.
- Batería final PostgreSQL: **13 pruebas, 286 aserciones, todas aprobadas**, exclusivamente `EconomicReviewTest.php` y `EconomicReviewCommissionTest.php`, sobre una base temporal independiente, eliminada al terminar. Incluye autorización/privacidad, agregados y filtros, reintentos sin doble cómputo, propiedad contractual, referencias de simulación y pertenencia de operación, efectivo sin evidencia suficiente, adjuntos privados e inexistencia de escrituras contables/contractuales desde CTRL-01. La diferencia respecto a las 284 aserciones anteriores corresponde a la comprobación adicional de reparto de otra instalación.
- TypeScript aprobado. Build actualizado y aprobado porque los ajustes visuales del 17/11 eran posteriores al manifiesto compilado anterior. Permanece el aviso general de bundles grandes, sin error de compilación. En este cierre no se ha reconstruido el módulo ni cambiado su lógica.
- Versión integrada Beta 0.3 y CTRL-7 confirmados mediante recarga en navegador autenticado. Se conserva la revisión visual previa de escritorio, tablet y móvil, incluidos alta, consulta, filtros combinados de periodo/comercial/instalación y revisión motivada. Corregidos durante la implementación el contraste móvil mediante tokens del ERP y el uso de instalación opcional al resolver documentos. No hay nueva auditoría general.
- Cotejo de conteos y SHA-256 de filas de **22 tablas protegidas** antes/después del cierre, incluidas contabilidad, facturas/pagos, usuarios/instalaciones y tablas comerciales: sin modificaciones. Sin efectos en producción, acuerdos o repartos COM-01A.2, libros oficiales ni declaraciones. Sin commit, push, despliegue, colas, tareas programadas o integraciones externas.

### Limitaciones y pendientes reales

- Una operación conserva un único documento principal; no hay liquidaciones automáticas, reparto parcial de desembolsos entre documentos, ejecución de pagos ni cálculo de retenciones. Las referencias a simulación requieren IDs de reparto y factura; el tercero y el tratamiento fiscal requieren revisión humana documentada. La evidencia adjunta no se interpreta automáticamente como recepción firmada válida.
- La carga visual automatizada del selector de archivos continúa sin acreditarse, según la limitación documentada en Beta 0.1; las rutas y almacenamiento privados y el reintento están cubiertos por pruebas HTTP autenticadas. No se presenta como defecto del servidor sin evidencia adicional.
- Estadísticas y comprobación de evidencia adecuadas al alcance actual; no se ha hecho benchmark de grandes volúmenes. No existen exportaciones nuevas. No queda un bloqueo de repositorio, PostgreSQL, pruebas o compilación para el cierre local de Beta 0.3.

### Siguiente fase — Beta 0.4: regularización asistida (PENDIENTE, NO INICIADA)

Preparación de expedientes y propuestas de corrección documental, contable y fiscal; incluir pagos de comisiones y sus obligaciones documentales y tributarias. Dependencias: evidencia y decisiones de CTRL-01 y circuitos oficiales existentes. Criterio de aceptación: validación humana antes de toda corrección, referencias verificables y respeto de permisos, períodos cerrados y declaraciones protegidas. No ejecutar correcciones desde la beta actual.

### Beta 0.5 — Informes y trazabilidad (PENDIENTE)

Informes por periodo, instalación, tercero, comercial y estado; exportaciones autorizadas, evidencias, historial de decisiones y seguimiento de operaciones pendientes. Criterio de aceptación: cifras reproducibles desde los filtros de origen y autorización en cada consulta/exportación. No implementada en esta entrega.

## CTRL-01 — Beta 0.4: expedientes de regularización asistida (cierre 24/11/2026)

**Estado: CTRL-01 Beta 0.4 APROBADA EN LOCALHOST.** Esta entrada sustituye la planificación pendiente de Beta 0.4 de las entregas anteriores. Implementación incremental sobre Beta 0.3; no se inicia Beta 0.5 ni COM-01B. Revisión: `http://localhost:8000/administration/economic-review`; bandeja: `/administration/economic-review/cases`.

### Recorrido operativo

- Expedientes persistentes con referencia única `REG-CTRL-AAAA-NNNNN`, responsable autorizado, apertura, naturaleza de incidencia, documentación disponible/pendiente y uno o varios movimientos originales. El volumen asociado se deriva de movimientos únicos en EUR; no se crean copias ni saldos oficiales. Se conservan la instalación/tercero y las instantáneas iniciales de cada relación.
- Flujo: Abierto → En análisis → Propuesta preparada → Aprobado para regularización → Pendiente de ejecución/acreditación → Regularizado. Devolución a análisis motivada, nuevas propuestas sin sobrescribir las anteriores, cierre sin ajuste justificado y reapertura autorizada de expedientes cerrados. Cada decisión conserva usuario, fecha, motivo y estados anterior/posterior. El cierre bloquea nuevas propuestas/evidencias hasta una reapertura auditable.
- Propuestas de solicitud documental, relación de cobros, revisión de ingresos, compras, clasificación de gastos, tesorería, comisiones y revisión especializada. Motivo, importe, responsable, tratamiento recomendado y referencias validadas a documentos existentes; sin ejecutar correcciones desde CTRL-01. Los documentos pendientes todavía inexistentes se describen expresamente.
- Evidencias privadas nuevas o adjuntos de movimientos existentes, referencias oficiales y duplicados comprobables. Validación de pertenencia del movimiento/adjunto, dirección económica, instalación, moneda y vigencia del documento; huellas de archivos y firmas documentales. Una nueva versión del mismo documento puede acreditarse mediante una evidencia adicional, conservando la anterior. No hay eliminación ni edición silenciosa de evidencias.
- La regularización requiere aprobación vigente respecto a las versiones de los movimientos, y evidencia oficial compatible para cada operación: asiento publicado no revertido y diferencia económica cero cuando el documento tiene importe comparable. En asientos, el importe requiere revisión humana: no se interpreta el total de las dos partidas como importe de efectivo. Si los movimientos/documentos cambian, se invalida la acreditación y aparece atención pendiente. Aprobación interna y referencia contable no certifican presentación ni cumplimiento tributario.
- Las comisiones reutilizan `CommissionReview`, acuerdos/versiones y simulaciones COM-01A.2 solo en lectura. La falta de acuerdo, justificante de efectivo, referencia de recepción, revisión fiscal o conciliación mantiene el expediente pendiente; una simulación no se suma como pago ni se convierte en liquidación aprobada. No se implementan liquidaciones COM-01B.
- Dashboard existente con estados, volumen pendiente/acreditado separado, antigüedad y tramos enlazados, naturaleza, instalaciones, cohorte mensual y bandeja de atención. Filtros por periodo de apertura, estado, naturaleza, responsable e instalación; los importes del filtro de instalación incluyen solo sus movimientos. Los importes globales deduplican por movimiento y dan prioridad a su incidencia abierta dentro de los filtros, aunque exista en varios expedientes. Cada indicador abre su listado de origen.
- Acceso en servidor: administrador y `manage-admin`; comisiones requieren además los permisos sensibles originales. Se comprueba también la clasificación actual de movimientos, aunque el expediente se abriera antes como otra naturaleza. Aprobaciones, cierres y reaperturas requieren `manage-accounting`. No se exponen rutas de almacenamiento ni payloads de expedientes/comisiones a perfiles no autorizados. Bloqueos de filas, versión optimista, claves UUID con huella de solicitud y bloqueo transaccional por clave impiden duplicados y decisiones concurrentes obsoletas.

### PostgreSQL, respaldo y migración

- Acceso real al repositorio original y PostgreSQL local `127.0.0.1:5432/arevantes` confirmado. Se reutiliza el PHP de puerto 8000, cwd `/Users/joaquinarevalobueno/Sites/arevantes.com/public`.
- Nuevo respaldo privado previo: `storage/app/private/ctrl01/arevantes-current-ctrl04-20261124-091016.dump`, SHA-256 `09859fd00f6760840be6cd2d0c56ed363584cacb47f31a741248e8d402e49b0e`. Restauración PostgreSQL temporal acreditada con cotejo de columnas y de todas las filas de las 239 tablas existentes. Informe: `storage/app/private/ctrl01/ctrl04-recovery-20261124-091016.json`; archivos con permisos 0600. El dump incluye PostgreSQL, no archivos adjuntos del disco privado.
- Migración aditiva única `2026_11_18_010000_create_economic_review_cases`: cinco tablas nuevas (expedientes, relaciones, propuestas, evidencias e historial), claves foráneas restrictivas, referencia y claves de idempotencia únicas. Ensayada sobre la restauración antes de aplicarse una vez a `arevantes`; ninguna tabla de negocio preexistente fue alterada por la migración.
- El primer cotejo concurrente detectó actividad de `cache`/`sessions`, no cambios de negocio. Un ensayo de `RefreshDatabase` sobre la copia restaurada encontró `out of shared memory` / `max_locks_per_transaction` al eliminar muchas tablas a la vez; no se cambiaron protecciones ni parámetros PostgreSQL. Se separó la restauración/ensayo/concurrencia de la batería de pruebas en una base temporal vacía independiente. Todas las bases temporales propias se eliminaron. Nunca se usó `migrate:fresh` en la base habitual.
- Cotejo final: 232 tablas preexistentes de negocio, incluidas contabilidad, facturas, pagos, declaraciones y COM-01, con conteos y SHA-256 idénticos al respaldo. Además, los siete movimientos anteriores y sus eventos permanecen exactamente iguales. Solo se excluyen del cotejo global las tablas runtime (`cache`, `cache_locks`, `sessions`, `web_vital_samples`), migraciones y las tablas CTRL-01 con nuevas altas autorizadas. Informe privado `ctrl04-final-integrity.json`.

### Datos sintéticos y verificación

- Cinco expedientes `REG-CTRL-2026-00001` a `00005`, todos descritos como `DEMO-CTRL04`: ingreso pendiente de documentación (75 EUR); compra con justificante insuficiente (30 EUR, en análisis); diferencia de conciliación de 5 EUR frente a una factura sintética existente (movimiento registrado de 1.810 EUR, propuesta preparada); comisión existente de 40 EUR pendiente de revisión; y expediente acreditado sobre el movimiento sintético previo de 1.815 EUR. Solo se crearon tres movimientos nuevos (CTRL-8 a CTRL-10), sin cambiar los siete anteriores ni generar documentos fiscales, pagos, acuerdos o asientos.
- Dashboard de expedientes sin filtros: cinco expedientes; uno abierto, dos en análisis, una propuesta y uno regularizado. Pendientes: cuatro movimientos únicos / 1.955 EUR. Acreditado sin otra incidencia abierta en estos filtros: un movimiento / 1.815 EUR. Son datos sintéticos, no actividad real ni saldos contables.
- Batería final focalizada en PostgreSQL temporal: **23 pruebas, 555 aserciones, todas aprobadas** (`EconomicReviewTest`, `EconomicReviewCommissionTest`, `EconomicReviewCaseTest`). Apertura múltiple, referencias, propuesta/aprobación/devolución, cierre con evidencia y sin ajuste, reapertura, cambios documentales, formularios obsoletos, idempotencia, permisos/payloads, comisiones no acreditadas, adjuntos privados, filtros de periodo/instalación/antigüedad, importes únicos y ausencia de escrituras contables implícitas. Concurrencia real adicional en procesos independientes: **tres carreras, siete comprobaciones aprobadas**, sobre copia PostgreSQL temporal (alta repetida, acción repetida y dos propuestas con misma versión).
- TypeScript y build aprobados sobre la versión final. Persiste el aviso general de chunks mayores de 500 kB. Sin suite general ni auditoría nueva. Registros privados: `ctrl04-tests-final.log`, `ctrl04-typescript.log`, `ctrl04-build-final.log` y `ctrl04-validation-20261124.json` en `storage/app/private/ctrl01/`.
- Navegador autenticado: ficha del movimiento → formulario de apertura con operación preseleccionada; expediente #5 → evidencia oficial existente → análisis → propuesta con documento afectado → aprobación → acreditación pendiente → regularización. Siete eventos persistentes, diferencia cero, referencia vigente y sin modificación del movimiento original. KPI Regularizados abre exclusivamente el expediente correspondiente. Corregido un montaje visual del panel de expedientes dentro del bucle de tarjetas: ahora hay un único panel integrado.
- Revisión visual de escritorio (1336×953), tableta (820×1180) y móvil (390×844): ficha, bandeja/filtros, apertura y dashboard; ancho del documento igual al viewport en móvil/tableta. SVG y navegación canónicos del ERP conservados. Evidencias locales privadas: `ctrl04-dashboard-desktop.jpg`, `ctrl04-dashboard-mobile.jpg`, `ctrl04-dashboard-tablet.jpg`, `ctrl04-case-verified.jpg`.

### Límites y siguiente fase

- La ejecución de correcciones sigue exclusivamente en los circuitos oficiales con sus protecciones de periodos/documentos; CTRL-01 solo prepara y acredita referencias. No se certifica fiscalidad automáticamente ni se interpreta un archivo como recepción auténtica sin revisión humana.
- Se conserva la limitación anterior del selector visual automatizado de archivos: no acreditado. Los adjuntos y su autorización, privacidad, integridad y reintentos están verificados mediante HTTP autenticado; no se atribuye un fallo al servidor. No se ha hecho benchmark de grandes volúmenes ni añadido exportaciones o conciliación parcial automática. La apertura enumera los 200 movimientos más recientes y añade el seleccionado desde su ficha para acceder también a registros anteriores.
- **Siguiente fase: Beta 0.5 — Informes y trazabilidad (PENDIENTE, NO INICIADA)**: informes por periodo, instalación, tercero, comercial y estado, exportaciones autorizadas, evidencias e historial. No forma parte de esta entrega.
- Sin producción, modificaciones de COM-01A.2, COM-01B, integraciones externas, colas, tareas programadas, commit, push ni despliegue. No quedan bloqueos técnicos para aprobar esta beta en localhost.

## CTRL-01 — Punto de recuperación Betas 0.1–0.4 (27/11/2026)

**Estado del punto integral: BLOQUEADO por PostgreSQL local no disponible.** Se mantiene la aprobación funcional de Beta 0.4 y su última batería de 23 pruebas/555 aserciones; no se repiten auditorías ni suites.

- HEAD real: `e6c1931956acc2edb0988da36dda23620db97652`. Inventario de 343 archivos seguidos modificados y 694 no seguidos; no se atribuye ese conjunto global a CTRL-01.
- Separación preparada: 29 archivos exclusivos y fragmentos de `routes/web.php`, `app/Support/WorkspaceNavigation.php`, `docs/roadmap.md`. Contexto compatible y parche selectivo privados en `storage/app/private/ctrl01/recovery-beta04-20261127-162945/`. Inventario completo: `RECOVERY.md`, `exclusive-files.txt`, `shared-files.txt`, `dependencies.json`, `other-pending-files.txt` y huellas de trabajo.
- Recuperación de fuentes comprobada en temporal: parche aplicable, 32 archivos reconstruidos exactamente, 1.981 archivos ajenos coincidentes por SHA-256 y sintaxis de 21 PHP aprobada. No se tocó el índice ni se crearon referencias Git. El único cambio de trabajo es esta entrada documental.
- Dependencia real: COM-01A.2 local (acuerdos, versiones y simulación), permisos, shell/modelos oficiales y toolchain actuales de SYNC-LOCAL. Varios servicios comerciales no existen en HEAD: el parche no es autónomo sobre esa revisión desnuda. Se conserva todo el contexto de fuentes por separado; no se absorben los demás módulos en el commit propuesto.
- Propuesta no ejecutada: un commit `recovery(ctrl01): preserve approved betas 0.1–0.4`, contenido exacto de `ctrl01-approved.patch`, sobre base compatible; referencia propuesta `recovery/ctrl-01-beta-04`. La integración de dependencias compartidas debe identificarse antes de autorizarlo. Sin commit, rama, etiqueta, staging ni push.
- PostgreSQL: PDO `SQLSTATE[08006]`, `connection to server at "127.0.0.1", port 5432 failed: Connection refused`; no listener en 5432, `pg_isready` sin respuesta y servicio PostgreSQL 18 sin iniciar. No se ha creado dump actualizado ni restauración temporal; el respaldo anterior no se presenta como validación de este punto. Requiere iniciar la instancia existente desde el Mac, sin `initdb`, sudo ni permisos globales. Verificador privado preparado para dump/restauración/cotejo y eliminación exclusiva de su base temporal; no aplica migraciones.
- Inventario físico de carpetas privadas propias de CTRL: cero archivos encontrados en esta captura; no acredita ausencia de referencias en PostgreSQL. Archivo e inventario separados; correspondencia con la base pendiente. Configuración/credenciales y documentos oficiales ajenos quedan fuera del paquete de fuentes y fuera de Git.
- Para pasar a LISTO PARA AUTORIZACIÓN: respaldo posterior a Beta 0.4 restaurado, cinco expedientes comprobados, adjuntos referenciados íntegros y copia temporal eliminada. Sin producción, cambios en COM-01A.2, funcionalidades nuevas ni Beta 0.5.

## CTRL-01 — Recuperación PostgreSQL y cierre del punto Betas 0.1–0.4 (27/11/2026)

**Estado actual: LISTO PARA AUTORIZACIÓN.** Sustituye el bloqueo inicial documentado en la entrada anterior; la aprobación funcional de Beta 0.4 y sus 23 pruebas/555 aserciones no se repiten.

- Conexión real `127.0.0.1:5432/arevantes`, PostgreSQL 18.6. El listener actual pertenece a `container`; el clúster Homebrew está detenido. SQL identifica el directorio efectivo `/var/lib/postgresql/18/docker`. No se arrancó ni reconfiguró ninguna instancia. La CLI administrativa del contenedor está restringida, pero SQL funciona; no se acredita el motivo histórico de la parada previa.
- Respaldo actualizado privado: `storage/app/private/ctrl01/recovery-beta04-20261127-162945/arevantes-ctrl01-beta04-20261127-164116.dump`. Fecha UTC `2026-11-27T16:41:22+00:00`, 2337599 bytes, SHA-256 `7105afb79ca6e9eb433ad4f721065732eed0a16ffaf40c7ee6cf828acbf0549e`.
- Restauración temporal satisfactoria: 244 tablas y todas sus filas, columnas y secuencias cotejadas; cuatro migraciones CTRL, ocho tablas, cinco expedientes sintéticos, relaciones sin huérfanos. Evidencias documentales restauradas y regularización revalidada desde la aplicación con la copia en solo lectura. Ninguna nueva migración ni alteración de la base habitual; huellas finales iguales. Todas las copias temporales propias eliminadas sin forzar sesiones.
- Dos evidencias de expediente son referencias documentales SQL; cero rutas físicas de adjuntos en las tablas CTRL. Archivo documental verificado, válido y vacío: `private-ctrl01-files-verified.tar.gz`, con inventarios `private-files.json` / `case-evidence-links.json`; extracción temporal comprobada. No se afirma que existan PDFs físicos. Configuración local y clave original preservadas en copia privada 0600, fuera de Git y sin divulgar contenido.
- Separación Git conservada: no se rehace el inventario de los 1.981 archivos ajenos. Los 29 exclusivos y las dependencias directas/rutas/navegación actuales coinciden con la captura; HEAD `e6c1931956acc2edb0988da36dda23620db97652` e índice intactos. Base compatible SYNC-LOCAL + COM-01A.2 en `compatible-source-context.tar.gz` (SHA-256 `52dfaeb59d239af4e99ee0c27f733fcee4c4940de21a5c7565749efa5b446e44`); el parche CTRL no es autónomo sobre HEAD desnudo.
- Orden de recuperación: verificar huellas → extraer contexto en directorio nuevo → aplicar parche CTRL y cierre documental → reponer configuración privada y dependencias → restaurar dump en base PostgreSQL nueva → extraer archivo documental → verificar casos/evidencias. Procedimiento, informes y propuesta exacta de commit/referencia en `RECOVERY.md` del directorio privado. El cierre documental tiene un parche separado; no altera la separación del código.
- No se requieren comandos manuales para desbloquear el servicio ahora. Sin cambios de COM-01A.2, producción, commits, ramas/etiquetas permanentes, push, despliegue, descartes, nuevas funcionalidades, migraciones ni Beta 0.5.

## Planificación de tesorería fiscal — 27/11/2026

| Elemento | Estado y dependencias | Criterio de aceptación |
| --- | --- | --- |
| Consulta de modelos 303 en previsiones | Implantación local inicial, lectura de declaraciones y pagos registrados; sin movimientos de caja automáticos. No se ofrece como histórico ni en contexto multiempresa. | Mostrar periodo, estado, resultado, tratamiento y pago con enlace al origen; distinguir ausencia de registros de funcionalidad no disponible. Verificación local: sintaxis PHP, TypeScript y FinancialDashboardTest (6 pruebas, 152 aserciones); pendiente revisión visual y pruebas específicas del contrato fiscal. |
| Obligaciones y calendario fiscal | Pendiente: censo vigente, periodicidad, calendario oficial versionado, excepciones y evidencia de presentación/pago. | Cada obligación tiene identidad, vencimiento verificable, estado, importe y trazabilidad; estimaciones separadas de declaraciones y sin duplicar previsiones o pagos. |
| Compensaciones y devoluciones | Pendiente: movimientos de arrastre y aplicación, solicitud y cobro de devoluciones con evidencia y conciliación. | Reconstruir saldo disponible por periodo sin sumar resultados negativos como saldo vigente; distinguir devolución solicitada, prevista y cobrada. |
| Liquidez y escenarios fiscales | Pendiente: obligaciones fechadas, conciliación bancaria, saldos iniciales fiables y vínculo explícito con previsiones manuales. | Integrar una sola vez flujos fiscales fechados en escenarios y calcular déficit y fecha con hipótesis visibles; no tratar compensaciones como cobros. |
| Cobertura de impuestos y permisos | Pendiente: ampliar más allá del modelo 303 y comprobar acceso y separación por empresa. | Aplicabilidad sustentada en censo; acceso conforme a permisos y aislamiento de empresa, con pruebas de datos vacíos, parciales y duplicados. |


### Programa fiscal y tesorería unificado — 27/11/2026

Esta tabla conecta el trabajo de planificación con FIN-02, FIN-03, FIN-05, UI-FISC y UI-FIN existentes; no sustituye sus criterios ni convierte los objetivos históricos en compromisos cumplidos. Orden funcional: 303 → 390 → 347; 111/115 y 200 dependen de aplicabilidad censal y alcance real. La previsión financiera requiere además los controles de tesorería y conciliación.

| Fase | Estado y dependencias | Aceptación |
| --- | --- | --- |
| 1. Base fiscal fiable (FIN-02, FIN-03.303, UI-FISC-04–06, 10, 22) | Parcial: censo versionado, revisión documental y conciliación existentes; faltan devengo completo, compensaciones, ajustes y exactitud decimal integral. | 303 reproducible por casilla, periodo, versión, fuente y revisión; pruebas con gestoría y excepciones; ningún cálculo preliminar presentado como definitivo. |
| 2. Expedientes y obligaciones (FIN-03, UI-FISC-12–17) | Parcial: declaraciones 303/200 y evidencia; faltan obligación aplicable, calendario contrastado y vencimiento por modalidad. | Identidad única por empresa/modelo/periodo, censo y fuente versionada; fechas verificadas, estados y evidencia auditables; no inferir fechas de presentación. |
| 3. Compensaciones y devoluciones (FIN-03.303, UI-FISC-06/21) | Pendiente: saldos de origen, aplicaciones posteriores, solicitudes y cobros reconciliados. | Trazabilidad de origen a aplicación/cobro, sin doble consumo; histórico y correcciones auditables; conciliar con 303 y contabilidad. |
| 4. Tesorería fiscal (UI-FISC-21, UI-FIN-13/15/17/18) | Consulta local 303 mejorada; faltan vencimientos confirmados, identidad compartida con previsiones manuales y reconciliación. | Una obligación aparece una sola vez; distinguir estimación, declaración y pago, descontar cobros/pagos parciales y mostrar hipótesis, saldo mínimo y déficit sin convertir compensaciones en caja. |
| 5. Modelos adicionales y cierre (FIN-05/06, UI-FISC-11/18/24) | Pendiente tras 303: 390 y 347, retenciones según censo, cierre fiscal independiente y validación integral. | Conciliación entre modelos, evidencia y periodos; permisos, recuperación, pruebas concurrentes y aceptación de gestoría antes de declarar cada modelo operativo. |

Incremento local de fase 4: la consulta de previsiones muestra el pendiente de pago o devolución exclusivamente en 303 registrados como presentados con justificante íntegro y pagos dentro del resultado; usa aritmética decimal y señala evidencia ausente. Los resultados a compensar no son saldo disponible. La consulta es por ejercicio seleccionado y no reconstruye el saldo histórico, ni asigna fechas, ni suma estos resultados al escenario de caja. Pruebas específicas de contrato y permisos en `FiscalTreasuryPlanningTest`; producción no modificada.

## Preparación fiscal y financiera para 2027 — replanificación 27/11/2026

Este corte **actualiza** los plazos históricos FIN-01–07 y los anexos; no declara superadas sus puertas. Responsable funcional propuesto: administración/gestoría; responsable técnico: equipo ERP; aceptación conjunta por propiedad. Las fechas siguientes son objetivos internos, no vencimientos legales. No se ha comprobado el censo real ni validado el cumplimiento de AREVANTES.

### Base normativa contrastada el 27/11/2026

- El [RDL 43/2026](https://www.boe.es/eli/es/rdl/2026/11/24/43) modifica el plazo SIF. La [nota actual de la AEAT](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/nota-informativa-ampliacion-plazo-adaptacion-facturacion.html) indica adaptación **antes del 06/10/2028**. Sustituye las fechas 2027 que figuran en entradas históricas; comprobar convalidación y cambios posteriores. El objetivo interno 2027 no es un vencimiento legal SIF.
- Factura electrónica B2B y SIF son obligaciones distintas. El [RD 238/2026, disposición final cuarta](https://www.boe.es/buscar/doc.php?id=BOE-A-2026-7295), establece plazos según volumen de operaciones y la entrada en vigor de la orden de desarrollo; verificar la [Orden HAC/1028/2026](https://www.boe.es/eli/es/o/2026/10/02/hac1028), su fecha efectiva y el volumen de la entidad antes de fijar el plazo B2B. No inferirlo de la forma societaria ni de la fecha SIF.
- La [AEAT sobre plazos 303](https://sede.agenciatributaria.gob.es/Sede/empresas/impuesto-sobre-valor-anadido/informacion/presentar-declaracion-iva/plazo-presentacion.html) distingue periodicidad trimestral/mensual y días inhábiles. El [calendario consultado](https://sede.agenciatributaria.gob.es/Sede/calendario-contribuyente.html) solo ofrece 2026; cargar 2027 cuando se publique y revisar modalidad, territorio y domiciliación. La AEAT publica [1/02/2027 para el 303 del 4T 2026](https://sede.agenciatributaria.gob.es/Sede/ayuda/contenidos-lectura-facil/calendario-contribuyente-2026-simplificado-personas-fisicas/calendario-anual/febrero-2027/hasta-1-febrero-2027.html); confirmar aplicabilidad y plazo de domiciliación por separado.
- Las [instrucciones 303 de 2026](https://sede.agenciatributaria.gob.es/Sede/todas-gestiones/impuestos-tasas/iva/modelo-303-iva-autoliquidacion_/instrucciones-2026/instrucciones-02-12-2t-4t-2026.html) distinguen compensación y solicitud de devolución; no asignar fecha de cobro ni convertir resultado negativo en crédito disponible sin seguimiento.

### Entregas propuestas antes del cambio de ejercicio

| Fecha interna | Responsable propuesto | Trabajo y dependencia | Criterio de salida / alternativa |
| --- | --- | --- | --- |
| 30/11 | Administración + gestoría | Confirmar entidad, territorio, censo 2026/2027, actividad, SII/REDEME, periodicidad, modelos aplicables, ejercicio, volumen y factura B2B; inventariar herramientas de emisión. | Matriz firmada con fuentes, vigencias y decisiones; si falta información, obligación en revisión y proceso de gestoría vigente. |
| 04/12 | ERP + administración | Diagnóstico FIN-01/02: conciliación de libros y mayor, identidad de emitidas/recibidas, revisiones, anticipos, retenciones, pagos y saldos iniciales. | Diferencias individualizadas, propietario y resolución; pruebas sobre copia aislada y ningún ajuste automático. |
| 09/12 | ERP | Resolver dependencia de 2027 en `Model303Preview`: actualmente `periodExplicit` exige año 2026 y trimestres 2–4; revisar además filtros y protecciones de periodo. | Casos 2026/2027, cruces de ejercicio y periodos bloqueados probados; no alterar retroactivamente evidencia ni afirmar que el 303 esté completo. |
| 11/12 | ERP + gestoría | FIN-03.303: conciliación por casilla y trazabilidad, revisión de devengo/deducción, ajustes y cadena de compensaciones; comparar con casos de referencia y declaraciones reales autorizadas. | Casos positivos/negativos, rectificativas, cambio de ejercicio y evidencia reproducibles; discrepancias bloquean su uso como declaración y se usa gestoría. |
| 15/12 | ERP + administración | Modelo de obligaciones y calendario con fecha, modalidad, fuente, vigencia, aplicabilidad y auditoría; vínculo explícito entre declaración, pagos y previsiones manuales. | Sin fecha verificada no aparece evento de caja; saldos parciales, duplicados, compensación y devolución comprobados; pruebas de permisos y concurrencia. |
| 18/12 | ERP + gestoría | Preparar 390 y después 347 conforme al censo; mapear conciliación con libros y 303, y verificar diseños y reglas oficiales del ejercicio. | Revisión y casos de prueba por modelo; no habilitar salida oficial ni presentación si falta aceptación. Modelos no listos se gestionan por circuito externo. |
| 21/12 | ERP + administración | FIN-06: ensayo aislado de cierre 2026/apertura 2027, series, arrastres, permisos, recuperación, fechas y tesorería; revisión responsive y accesible. | Restauración demostrada, conciliación de apertura y ausencia de duplicados; incidencias críticas cerradas o alternativa documentada. |
| 22–30/12 | Propiedad + gestoría + ERP | Decisión de disponibilidad por capacidad, estabilización y manual de contingencia. | Acta por capacidad y datos reales; si no supera puertas, conservar emisión y gestión fiscal actuales y no automatizar presentaciones, pagos ni previsiones inciertas. |

### Seguimiento posterior y límites

- SIF/VERI*FACTU (FIN-04, UI-BILL-19): plan técnico y pruebas en entorno habilitado con registros, cadena, integridad, QR, incidencias, reintentos y respuestas; validar modalidad, certificación y plazo aplicable antes de activación. Ningún envío real por defecto.
- Factura electrónica B2B (UI-BILL-20): validar aplicabilidad y plazo individual, sintaxis, interoperabilidad, recepción, estados de pago y conservación. Programar desarrollo y ensayos con margen previo al plazo aplicable, de forma independiente a SIF.
- Tesorería: primero obligaciones fechadas y compensaciones auditables; después escenarios y déficit sin doble cómputo. La vista local actual es informativa, limitada a 303 del ejercicio, y no sustituye la planificación completa.
- Revisión visual solicitada 27/11: **pendiente**, Mac bloqueado; la instancia 8000 pertenece a esta copia (`public`). Retomar con sesión autenticada y comprobar escritorio, tablet y móvil, estados vacío/no disponible, texto y navegación sin registrar operaciones.
- Vigilancia: revisar BOE y AEAT al menos semanalmente hasta el cierre, al publicarse el calendario 2027 y antes de cada activación. Registrar versión, fecha, impacto, responsable y decisión; la gestoría valida la aplicación a la entidad.


### FIN-02 / FIN-03.303 — revisión documental 2027, incremento local 27/11/2026

- **Implantado local:** `FiscalDeductionPeriod` admite registro y deducción dentro del mismo ejercicio para 1T–4T 2027 y mantiene 2T–4T 2026. La fecha no puede preceder a la factura ni ser futura, ni la deducción preceder al registro; se mantienen revisión de evidencia, permisos, bloqueos del ejercicio y periodos/303 protegidos. Los formularios toman el ejercicio de la factura. No se modifica snapshot fiscal ni contable por consultar.
- **303 2027 no disponible:** la [AEAT consultada](https://sede.agenciatributaria.gob.es/Sede/procedimientoini/G414.shtml) publica instrucciones de 2026. El diseño de casillas `303-2026-2T-4T-v4` continúa limitado a ese ámbito; 2027 muestra documentos pendientes o diferidos, sin importes de casilla ni conciliaciones/comparaciones ficticias a cero. `ready=false`; no se crea declaración ni pago. El censo se consulta como hasta ahora y no se presume aplicabilidad. La clasificación documental no acredita por sí sola una deducción definitiva.
- **Pendiente FIN-02/FIN-03.303:** validar contra instrucciones oficiales 2027 y gestoría una versión independiente por casilla, censo y operaciones admitidas; contrastar cálculos y regresiones antes de activarla. Las deducciones entre ejercicios siguen rechazadas: necesitan diseño de concurrencia y bloqueos de ambos ejercicios, validez de plazos y salvaguardas de declaraciones históricas. Periodicidad mensual, tratamientos especiales, compensaciones y emisión de modelos permanecen fuera del alcance. 1T 2026 conserva la limitación deliberada de diseño.
- **Verificación local:** 67 pruebas de revisión documental, impuestos, censo, 303 y comparaciones (869 aserciones), TypeScript y Pint. Comprobación general i18n falla por 603 cadenas del espacio de trabajo; las nuevas cadenas cuentan con entradas ES/EN. La revisión visual continúa aplazada; sin publicación ni modificación de producción.

### FIN-02 / FIN-03.303 — contraste normativo y diagnóstico 2026–2027, 27/11/2026

Esta actualización prevalece sobre la limitación histórica de 1T 2026 indicada arriba. Consulta de fuentes oficiales el 27/11/2026: [instrucciones AEAT 01/1T 2026](https://sede.agenciatributaria.gob.es/Sede/todas-gestiones/impuestos-tasas/iva/modelo-303-iva-autoliquidacion_/instrucciones-2026.html), [02–12/2T–4T 2026](https://sede.agenciatributaria.gob.es/Sede/todas-gestiones/impuestos-tasas/iva/modelo-303-iva-autoliquidacion_/instrucciones-2026/instrucciones-02-12-2t-4t-2026.html), [Pre303 IVA deducible 2026](https://sede.agenciatributaria.gob.es/Sede/iva/pre-303/2026/iva-deducible.html), [Orden HAC/27/2026](https://www.boe.es/eli/es/o/2026/01/22/hac27), y [catálogo AEAT 303](https://sede.agenciatributaria.gob.es/Sede/procedimientoini/G414.shtml). Las instrucciones de ambos tramos identifican 01–09 para 4/10/21 %, 14–15 para modificaciones y 28–31 para cuotas interiores corrientes/de inversión; las reglas y la identificación fiscal de cada operación requieren evidencia. La Orden HAC/27/2026 afecta a 303 desde 2T o febrero y al 390 de 2026, con particularidades de determinados carburantes que este ERP no calcula. No se ha encontrado un diseño 303 específico de 2027 en el catálogo consultado: revisar publicaciones posteriores antes de activarlo. La [Orden HAC/1161/2026](https://sede.agenciatributaria.gob.es/Sede/iva/novedades-iva/novedades-normativa-2026/orden-hac-1161-2026.html) contempla régimen simplificado 2027; su aplicabilidad a AREVANTES no se ha establecido y el régimen no se habilita por este incremento.

| Área | Estado 2026 y tratamiento para 2027 | Dependencia / criterio de aceptación |
| --- | --- | --- |
| Censo y aplicabilidad | Parcial: `CompanyCensus` revisado/versionado por año e identidad; la proyección informa del censo, no lo sustituye ni autoriza presentación. | Gestoría confirma modelo, régimen, territorio, periodicidad, SII/REDEME, prorrata y datos reales para cada año; censo desconocido no acredita resultado. |
| Periodos y versiones | Parcial local: 1T 2026 incorpora `303-2026-1T-v1` y fuente propia; 2T–4T conservan `303-2026-2T-4T-v4`. 2027 permanece sin casillas validadas. | Revisiones por fecha/periodo explícito; protección de origen y destino. Ejercicios cruzados, mensualidad y periodos no naturales requieren dominio y bloqueo concurrente propios. |
| Emitidas y devengo | Preliminar: candidatos 4/10/21 para facturas españolas y rectificativas; elegibilidad documental no acredita devengo ni clase fiscal. | Clasificación fiscal de operación y revisión de exentas/no sujetas/ISP/territorio y devengo; muestras contrastadas por gestoría antes de aceptación. |
| Recibidas y deducibilidad | Parcial: revisión auditada de compras/gastos, evidencia, periodo y cuotas deducibles; limitada a condiciones nacionales ordinarias y controles existentes. | Clasificar y justificar cada caso, periodos, prorrata y excepciones; evidencia incompleta u obsoleta queda pendiente. |
| Anticipos, rectificaciones y ajustes | Parcial: hay documentos rectificativos y agrupación diagnóstica; no están modelados todos los supuestos de devengo, modificación y ajustes. | Trazabilidad de origen, causa y periodo, ausencia de duplicados y validación fiscal por caso; no tratar toda rectificativa como acreditación de la casilla. |
| Compensaciones y devoluciones | Parcial: opción y movimientos de liquidaciones existentes; no hay libro de saldos, aplicaciones y devolución conciliada. | Arrastre, aplicación, rectificación y cobro con origen y evidencia; sin sumar resultados negativos como saldo disponible. |
| Liquidación, evidencia y conciliación | Parcial: `VatReport`, `VatLedger`, `VatSettlement`, diagnóstico y comparación con snapshot; conciliación no equivale a conformidad. El flujo de liquidación heredado conserva sus propias reglas y no constituye el expediente completo 303. | Decimal integral, evidencia y fuentes reconciliadas, cálculo reproducible por casilla, protección y pruebas de concurrencia; no activar presentación o pago desde la vista previa. |
| Modelos posteriores | 390 y 347 siguen pendientes según aplicabilidad. | Aceptar primero 303; después 390 y 347 con diseños oficiales, conciliaciones y contraste de gestoría. |

Incremento local: revisión de gasto/compra en 1T 2026 y vista previa limitada de los mismos candidatos ya soportados para 2T–4T, con su propia fuente y versión. No acredita que las operaciones sean fiscalmente correctas, ni el resultado completo o la presentación; `ready=false`. No cambia datos ni snapshots históricos al consultar. Se conservan bloqueos de ejercicios, periodos y declaraciones y no se generan pagos. 2027 sigue `supported=false`. Verificación: 70 pruebas, 920 aserciones en revisión documental, censo, modelos, liquidación y conciliación; TypeScript, Pint y diff --check correctos. Pendiente contraste de datos reales de AREVANTES con gestoría y revisión visual aplazada.


### FIN-03.303 / UI-FISC-04 — diagnóstico de IVA emitido, incremento local

La proyección añade una fila diagnóstica por línea agrupada del libro de emitidas, con enlace al documento e indicación de si es candidato preliminar. Muestra falta de clasificación y revisión del devengo para todos los casos; también identifica periodo sin versión, país de cliente ausente/no español, tipo de IVA fuera de alcance, rectificativa e indicios registrados de cobro previo/aceptación. Los indicadores no determinan por sí solos localización, naturaleza de anticipo, devengo ni tratamiento de la rectificación. Las agrupaciones, importes, libros y snapshots no se modifican, y el diagnóstico no autoriza presentación ni pagos.

Pendiente: clasificación fiscal auditable por operación, evidencia del devengo y cobros anticipados, causa de rectificación y su vinculación; cubrir cobros previos a facturas no emitidas, operaciones sin fecha, territorios, exenciones e inversión de sujeto pasivo. El libro actual usa fecha de emisión y solo facturas bloqueadas, por lo que este diagnóstico no constituye inventario completo de anticipos ni acredita que las casillas candidatas sean correctas. 2027 continúa sin diseño validado; contraste de censo y casos reales con gestoría sigue pendiente. Verificación local: 59 pruebas fiscales y 733 aserciones; TypeScript, Pint y diff --check correctos. Revisión visual pendiente. No se ha publicado ni se han ejecutado operaciones financieras.

### FIN-03.303 / UI-FISC-04 — revisión fiscal de emitidas, incremento local

Implementada revisión separada y con historial aditivo para facturas emitidas ordinarias: persona administradora con `manage-tax` confirma expresamente operación interior ordinaria, localización, devengo y ausencia de anticipos/rectificación, aporta fecha, motivo y referencia. Solo facturas bloqueadas con identidad básica, líneas a tipos 4/10/21 y devengo en el trimestre natural de emisión; rechaza indicios de anticipo/aceptación, rectificativas y cobros anteriores al devengo. No se infiere localización del país ni se determina automáticamente el devengo. La evidencia v2 incluye identidad de emisor/destinatario, importes y datos de línea, estado y notas de factura, cobros activos y anulados, sus referencias, anulaciones y vínculos bancarios/contables; los cambios posteriores dejan la revisión obsoleta en el diagnóstico. La pantalla autorizada permite consultar todas las versiones, autor, fecha, confirmaciones, motivo, referencia, huella y snapshot. La consulta 303 informa del estado, sin alterar candidatos ni activar preparación, presentación o pago; 2027 sigue sin diseño de casillas soportado. Las revisiones v1 que existan al desplegar v2 serán obsoletas por cambio de huella y necesitarán revisión expresa; en la base local consultada no hay revisiones existentes.

La escritura sigue el orden de bloqueo de los flujos financieros: factura y después ejercicio. Rechaza meses cerrados o 303 preparados/presentados en el trimestre. No admite periodos entre ejercicios o fuera de su ámbito, ni perfiles sin autorización. Una revisión es evidencia de una confirmación humana, no certificación fiscal; los indicadores solo cubren datos conocidos en el ERP. La fecha de devengo debe acreditarse externamente y gestoría debe validar localización, documentación, devengo y deducibilidad. El circuito no cubre cobros ajenos a la factura, ajustes, anticipo previo independiente, rectificativas ni todas las excepciones normativas; esas operaciones siguen pendientes.

**Alcance futuro de anticipos y rectificativas (diseño, sin clasificación automática):** la AEAT indica que el devengo general ocurre al ponerse el bien a disposición o finalizarse el servicio, en ciertos servicios continuados al hacerse exigible el precio y, para pagos anticipados, al cobrar cada importe; hay excepciones, incluidas determinadas operaciones intracomunitarias exentas. La fecha de la factura y los flags `collect_before_invoice`/`is_acceptance_invoice` no son prueba suficiente del hecho imponible, su territorio ni el vínculo jurídico con el pago. El ERP vincula `sales_document_payments` con una factura o borrador y registra `paid_at`, importe, método, referencia, notas, eventual origen bancario y anulación; aún no conserva una asignación fiscal explícita de cada cobro a una línea/prestación, territorio, base/tipo ni evidencia de entrega/prestación/contrato. El inventario local consultado el 27/11/2026 solo contiene 1 factura emitida bloqueada, 0 indicadores de anticipo/aceptación, 0 recibos, 0 cobros anteriores a factura y 0 rectificativas. No hay casos reales locales que permitan validar el comportamiento fiscal.

Las rectificativas sí guardan `source_document_id` hacia la factura origen, pero el flujo actual crea un borrador negativo por el total y las líneas de esa factura, usa una nota genérica “Correction of invoice …”, limita el acumulado emitido al total original y reutiliza el primer borrador de rectificación. Falta causa tipificada y prueba documental, fecha de la circunstancia rectificada, identificar diferencias por base/tipo/cuota, historial de notificación/envío y elección justificada del periodo y vía de regularización. La LIVA (arts. 80 y 89) y AEAT requieren causa, identificación de factura(s) origen y detalle de rectificación; el plazo y periodo dependen de si cambia la base por una causa legal o corrige error, de si aumenta o disminuye la cuota y de otras circunstancias. Por ello deben seguir fuera de clasificación automática hasta que la gestoría valide casos, documentos, plazos y tratamiento en el 303. **Siguiente diseño:** primero construir un expediente de evidencia que una anticipo↔cobro↔hito/operación y rectificativa↔factura(s) origen↔causa/diferencias, con fechas y estados explícitos; mantener tipo/periodo 303 nullable, sin tocar asientos ni snapshots, y añadir clasificación revisada solo tras aceptación de gestoría.

**Criterios de aceptación pendientes de gestoría antes de ampliar UI-FISC-04:** (1) decidir qué prueba acredita entrega, prestación, exigibilidad o anticipo y cómo se distribuye un cobro parcial entre operaciones y tipos; (2) aprobar reglas de territorio, excepción y periodo en el 303 con casos nominativos anonimizados y su soporte; (3) para rectificativas validar vínculo(s) de origen, causa jurídica, fecha/plazo, diferencias por tipo y base, documento enviado al destinatario, signo y método/periodo de regularización; (4) conciliar cada caso con libro registro, asiento y 303 aprobado, preservando la autoliquidación original y bloqueando dobles cómputos; (5) aceptar regresiones para anticipo anterior/posterior a factura, pago parcial/anulado, rectificación al alza/a la baja, ejercicio distinto, causas del art. 80 y corrección de error. Hasta completar estos criterios el diagnóstico solo explica indicios y el cálculo 2026/2027 permanece sin clasificación fiscal automática para esos casos.

Fuentes oficiales consultadas el 27/11/2026: [AEAT, momento del devengo](https://sede.agenciatributaria.gob.es/Sede/iva/calculo-iva-repercutido-clientes/que-momento-tengo-que-repercutir-iva.html) (regla general, operaciones continuadas, pagos anticipados y excepciones); [AEAT, facturas rectificativas](https://sede.agenciatributaria.gob.es/Sede/iva/facturacion-registro/facturacion-iva/facturas-rectificativas.html) (causa, referencia de facturas, contenido y plazo); [BOE, Ley 37/1992 consolidada, arts. 75, 80 y 89](https://www.boe.es/buscar/act.php?id=BOE-A-1992-28740&p=20261007&tn=1) (devengo, modificación de base y periodo/procedimiento de rectificación). Ámbito: operaciones interiores del régimen general consideradas por el 303 español; las especialidades requieren análisis separado. Confirmado por fuente: reglas generales y requisitos documentales; pendiente de interpretación por la gestoría: localización, calificación del cobro y causa/periodo de cada caso de AREVANTES; pendiente de datos: documentos probatorios, asignaciones, entregas/prestaciones y expediente real.

La migración `2026_11_27_200000_create_issued_fiscal_reviews` ya existe en PostgreSQL local `arevantes`; comprobado que hay 0 filas de revisión. Las pruebas concurrentes usan exclusivamente la base PostgreSQL aislada `arevantes_codex_issued_concurrency_test`, recreada y sembrada localmente; tres carreras con procesos/conexiones independientes (cierre mensual, preparación y contabilización reales de `VatSettlement`, y anulación real de cobro) pasan con 20 aserciones y demuestran bloqueo mutuo, rechazo por periodo cerrado/protegido, conservación del snapshot de la autoliquidación y rechazo por huella obsoleta. Pruebas SQLite de revisión, diagnóstico 303, cálculo previo y liquidación: 23 pruebas/297 aserciones pasan. `npm run types:check` y Pint focalizado pasan. El `git diff --check` global detecta espacios finales preexistentes en `resources/js/pages/expenses/index.tsx` y `resources/js/pages/purchases/inbox/show.tsx`; no corresponden a este cambio. No se publicó ni se modificó producción ni la base local de negocio con las pruebas concurrentes. Revisión visual pendiente. Aceptación de gestoría pendiente para las reglas y los casos de 2026; 2027 continúa sin casillas validadas. Secuencia conservada: completar 303, luego evaluar 390 y 347.

### FIN-02 / FIN-03.303 / UI-FISC-04 — expediente documental de anticipos y rectificativas, incremento local 27/11/2026

**Estado:** implantado local como expediente aditivo y versionado; no cambia la clasificación de emitidas, las casillas/importes del 303, su preparación, contabilización, presentación o pago. Resuelve el siguiente paso documental de FIN-02/FIN-03.303 y deja todavía pendiente la clasificación fiscal exigida por UI-FISC-04.

**Fundamento normativo consultado el 27/11/2026 y ámbito:** [AEAT, momento del devengo](https://sede.agenciatributaria.gob.es/Sede/iva/calculo-iva-repercutido-clientes/que-momento-tengo-que-repercutir-iva.html) describe la regla general de puesta a disposición/realización, exigibilidad en ciertos servicios continuados, pago anticipado y sus excepciones; [AEAT, facturas rectificativas](https://sede.agenciatributaria.gob.es/Sede/iva/facturacion-registro/facturacion-iva/facturas-rectificativas.html) recoge la causa, referencia a factura(s) original(es), contenido y plazo; [Ley 37/1992 consolidada, arts. 75, 80 y 89](https://www.boe.es/buscar/act.php?id=BOE-A-1992-28740&p=20261007&tn=1) regula devengo, modificación de base y rectificación de cuotas. Ámbito considerado: documentación de operaciones emitidas para el IVA español, sin asumir régimen, territorio o tratamiento del caso particular. Estas fuentes no permiten al ERP decidir si un cobro registrado constituye anticipo de una operación concreta ni asignar por sí solos fecha o periodo fiscal.

**Contrato y trazabilidad:** nueva migración `issued_fiscal_event_cases`, `issued_fiscal_event_versions` y `issued_fiscal_event_links`. Un expediente es `advance` o `rectification`, no mutable en su identidad; cada edición crea una versión append-only con autor, instante de registro, fecha que consta en la evidencia, motivo, referencia, confirmación, referencias documentales declaradas, diferencias/asignaciones expresamente introducidas, vínculos ERP, snapshot serializado y SHA-256. Las versiones y vínculos no se actualizan o eliminan desde los modelos. Ante cambios posteriores del documento, líneas, cobro (incluido anulado), banco/conciliación, presupuesto o envío relacionado, la huella deja de estar vigente y la revisión aparece obsoleta.

- **Anticipo:** permite vincular un cobro (activo o anulado) a un documento de operación y opcionalmente a presupuesto, línea/hito y registro de entrega/envío; recoge asignaciones de importe/tipo solo como declaraciones documentales aportadas por el revisor. Se valida que cobro y línea pertenezcan al documento seleccionado. Un pago parcial no se completa ni distribuye automáticamente; flags de anticipo/aceptación y fecha del cobro no determinan el devengo.
- **Rectificativa:** permite vincular una nota de crédito con una o más facturas originales bloqueadas y registrar causa y diferencias firmadas de base/tipo/cuota al alza o a la baja. Compara el vínculo elegido con `source_document_id` real; cuando no coincide o hay varios orígenes no representados por esa relación única del ERP, el expediente sigue pendiente. No calcula periodo, vía, signo fiscal ni casilla.
- Los estados `evidence_pending`, `evidence_stale` y `evidence_complete_unvalidated` describen exclusivamente suficiencia documental/huella: “completa” no equivale a aprobación de gestoría ni clasificación. No se suben archivos en este incremento: las referencias y detalles se capturan manualmente como JSON y los selectores muestran solo hasta 500 documentos/cobros/presupuestos/envíos y 1.000 líneas recientes; la consulta/paginación escalable y adjuntos probatorios deben preceder a una operación masiva. Distribución fiscal de cobros, orígenes múltiples normalizados, causas tipificadas, plazos/notificación y aplicación contable/fiscal siguen pendientes.

**Protecciones e integración:** endpoints de consulta/escritura protegidos por `can:manage-tax`, con el gate administrativo adicional que ya usa la revisión fiscal de emitidas; historial y snapshots solo se serializan por esa ruta autorizada. La escritura bloquea primero el expediente y luego, en orden estable, presupuesto → documentos → cobros → líneas → envíos → ejercicios; vuelve a cargar las fuentes bajo bloqueo y rechaza periodos/ejercicios cerrados o indisponibles y trimestres 303 preparados/presentados. La fecha documental solo participa en la puerta de protección histórica; no se convierte en fecha de devengo. El diagnóstico 303 añade un aviso descriptivo para expediente vinculado u obsoleto; candidatos, grupos y cifras son idénticos antes/después. `ready=false`; 2027 conserva `supported=false` y casillas no disponibles.

**Datos locales revisados sin exponer datos personales:** al 27/11/2026 hay 1 factura emitida bloqueada, 0 indicadores de anticipo/aceptación, 0 cobros, 0 cobros previos a factura, 0 rectificativas y 0 expedientes/revisiones fiscales. Por ello no existe muestra real de AREVANTES con que aceptar tratamiento o periodo; las pruebas emplean fixtures sintéticos.

**Verificación local:** `IssuedFiscalEventEvidenceTest`, `Model303PreviewTest` y `IssuedFiscalReviewTest`: 17 pruebas y 238 aserciones; cubren operación y cobro parcial vinculados sin mutación financiera, recibo anulado/incompleto, huella obsoleta y cifras 303 invariantes, diferencias rectificativas al alza/a la baja sin asignación de periodo, origen incorrecto/múltiple, censo temporal 2027 no soportado, permisos, periodo cerrado, declaración presentada, historial autorizado y append-only. Regresión fiscal ampliada (incluye `TaxTest`, `VatLedgerTest`, liquidación, censo y revisiones de compra/gasto): 72 pruebas y 1.014 aserciones. `FiscalConcurrencyTest` en PostgreSQL aislado `arevantes_codex_issued_concurrency_test`: 10 pruebas y 78 aserciones; incluye dos conexiones concurrentes que agregan versiones al mismo expediente (consecutivas, sin asiento ni declaración) además de regresiones de cierre mensual, liquidación y anulación concurrentes. `npm run types:check`, ESLint focalizado, Pint focalizado y diff check de rutas afectadas pasan. No se usaron ni la base local de negocio ni producción como base de pruebas; no se inició servidor ni se hizo revisión visual.

**Carencias y aceptación de gestoría:** (1) confirmar con documentos reales anonimizados qué evidencia acredita puesta a disposición, prestación, exigibilidad, pago anticipado y excepción; (2) validar localización/régimen y asignación de cobro parcial a operación, base y tipo; (3) fijar causas, referencias, fechas, plazos y procedimiento/periodo de rectificación tanto al alza como a la baja; (4) resolver modelo de varios orígenes, anticipos previos a factura y adjuntos probatorios; (5) conciliar los casos contra libro, asiento, snapshot y 303 aprobado, con prueba explícita de no duplicación. Hasta esa aprobación, ninguna evidencia se convierte en devengo, clasificación, periodo o importe fiscal. Para 2027 no hay casillas validadas por este incremento.

**Siguiente paso recomendado:** revisión funcional autenticada del formulario y el historial cuando se levante el aplazamiento visual; después, sesión de gestoría con casos sintéticos y anonimizados para aprobar el esquema documental y sus criterios. Solo entonces diseñar un incremento separado de clasificación y asignación fiscal, con reglas por año/periodo versionadas y pruebas contra los casos aprobados. Mantener secuencia: cerrar 303 primero, luego 390 y después 347.

### FIN-02 / FIN-03.303 / UI-FISC-04 — paquete de validación para gestoría, 27/11/2026

**Propósito y límite:** esta matriz prepara decisiones, no son transacciones reales de AREVANTES ni reglas del motor. Debe rellenarse por la gestoría con identificadores anonimizados y referencia al documento soporte; todos los campos de importe, devengo, localización, causa, procedimiento y periodo 303 permanecen sin validar hasta obtener respuesta escrita. Se revisaron los modelos `IssuedFiscalEventCase/Version/Link`, `IssuedFiscalEventEvidence`, controlador y pantalla, snapshots/fingerprints y `Model303Preview`/`TaxController`. El expediente es aditivo: anticipo puede enlazar un cobro y documento de operación, con presupuesto/línea/entrega opcionales; rectificativa enlaza una nota de crédito, factura(s) origen y diferencias informadas por el usuario. Las versiones guardan actor/fecha, motivo, referencias y huella; los estados describen solo evidencia. El 303 muestra avisos, no altera cálculos ni prepara una autoliquidación.

**Límites técnicos que condicionan la validación:** no hay adjuntos ni repositorio de pruebas en el expediente, por lo que el paquete de gestoría debe conservar por separado los soportes cifrados y citar su referencia; `details` y `source_references` se introducen manualmente como JSON. Los selectores exponen como máximo 500 documentos, cobros, presupuestos y envíos, 1.000 líneas; el historial lista hasta 200 expedientes. El diagnóstico 303 solo recibe casos vinculados directamente con una factura que esté en el libro consultado. Una evidencia unida solamente a pedido, albarán, presupuesto o borrador previo no se propaga automáticamente a la factura posterior; no se debe dar por revisada esa factura por similitud de cliente, descripción, fecha o importe. `SalesDocument.source_document_id` conserva una sola factura de origen para rectificativas, aunque la captura de evidencia admita varias. Estas restricciones requieren aceptación o incremento técnico propio antes de usarlo como proceso masivo.

#### Reglas oficiales confirmadas para preparar preguntas (consulta 27/11/2026)

- **Devengo (AEAT, Manual IVA 2026 y art. 75 LIVA):** regla general en entrega al ponerse el bien a disposición o al ejecutarse el servicio; en operaciones de tracto sucesivo/continuado, exigibilidad de la parte de precio de cada percepción, con regla anual cuando no se pacta precio/exigibilidad o se establece superior a un año natural; los anticipos previos a la operación devengan al cobrarse por la cuantía efectivamente percibida, con excepciones, entre ellas ciertas entregas intracomunitarias exentas. Obras para administraciones públicas, servicios continuados, pagos a cuenta y entregas intracomunitarias tienen reglas específicas. La fecha de factura, una cuota vencida, el flag `collect_before_invoice`, la aceptación del presupuesto o un ingreso bancario aislado no resuelven por sí solos que un pago sea anticipo de esa prestación.
- **Territorio:** el IVA español se aplica en Península y Baleares; Canarias, Ceuta y Melilla quedan fuera de ese ámbito. La localización de servicios depende, entre otros hechos, de si el destinatario actúa como empresario, sede/establecimiento que recibe el servicio y tipo de servicio; entregas de bienes requieren lugar de puesta a disposición, transporte y reglas particulares. Por tanto, país o dirección del cliente no bastan.
- **Factura rectificativa (AEAT, Manual IVA 2026; RD 1619/2012):** debe expedirse por incumplimiento formal de factura, cuota incorrecta o causa del art. 80 LIVA; tan pronto se conoce la causa y, por regla general, dentro de cuatro años desde devengo o desde la circunstancia que permite modificar base. Debe expresar la naturaleza rectificativa, causa, identificación de factura(s) rectificada(s) y rectificación; el importe se puede expresar como diferencia positiva/negativa o como valores corregidos indicando la diferencia. Debe remitirse antes del día 16 del mes siguiente a su expedición. Hay excepciones para ciertas devoluciones de mercancías/envases y descuentos por volumen o procedimientos autorizados.
- **Causa del art. 80 y soportes:** el Manual IVA 2026 enumera, entre otras, contraprestación provisional que se concreta, devolución de envases reutilizables, descuento/bonificación posterior, operación que queda sin efecto o cambio de precio, concurso e impago/incobrable sujetos a requisitos, plazos y documentación específicos. Para determinados casos de insolvencia/impago requiere prueba del cobro reclamado, remisión de factura rectificativa y comunicación electrónica a AEAT dentro del plazo aplicable. “Impagada”, “anulada”, “descuento” o “abono” en una nota libre no prueban por sí solos una causa del art. 80.
- **Cuota repercutida y modelo 303 (art. 89 LIVA y Manual IVA 2026):** el sentido al alza/a la baja de una cuota no decide por sí solo casilla o periodo. La regla distingue causas del art. 80 o error fundado de derecho frente a otras causas; para minoraciones también existen opciones/procedimientos y un límite temporal, con reintegro al destinatario cuando corresponda. Además, los errores u omisiones de una autoliquidación 303 se corrigen mediante autoliquidación rectificativa desde 3T/septiembre 2024, con exclusiones —por ejemplo, cuotas indebidamente repercutidas que requieren solicitud de rectificación—. No confundir rectificar factura con rectificar 303 ya presentado.

Fuentes oficiales consultadas el 27/11/2026: [AEAT, devengo](https://sede.agenciatributaria.gob.es/Sede/iva/calculo-iva-repercutido-clientes/que-momento-tengo-que-repercutir-iva.html) (generalidades y especialidades); [AEAT, Manual IVA 2026, devengo](https://sede.agenciatributaria.gob.es/Sede/ayuda/manuales-videos-folletos/manuales-practicos/manual-iva-2026/capitulo-04-sujetos-pasivos-repercusion-impositivo/cuando-se-producen-operaciones-efectos-devengo/entregas-bienes-prestaciones-servicios-devengo.html) (detalle de pagos parciales, servicios continuados y excepciones); [AEAT, adquisiciones intracomunitarias y pagos anticipados](https://sede.agenciatributaria.gob.es/Sede/ayuda/manuales-videos-folletos/manuales-practicos/manual-iva-2026/capitulo-04-sujetos-pasivos-repercusion-impositivo/cuando-se-producen-operaciones-efectos-devengo/adquisiciones-intracomunitarias.html); [AEAT, territorio IVA 2026](https://sede.agenciatributaria.gob.es/Sede/ayuda/manuales-videos-folletos/manuales-practicos/manual-iva-2026/capitulo-02-introduccion/territorio-que-se-aplica-impuesto.html) y [regla general de localización de servicios](https://sede.agenciatributaria.gob.es/Sede/ayuda/manuales-videos-folletos/manuales-practicos/manual-iva-2026/capitulo-03-entregas-realizadas-empresarios-profesionales/entregas-bienes-servic-realizadas-empresarios-profesionales/operaciones-realizadas-territorio/prestaciones-servicios/regla-general.html); [AEAT, Manual IVA 2026, modificación de base](https://sede.agenciatributaria.gob.es/Sede/ayuda/manuales-videos-folletos/manuales-practicos/manual-iva-2026/capitulo-04-sujetos-pasivos-repercusion-impositivo/importe-sobre-que-se-aplica-bi/entregas-bienes-prestaciones-servicios/modificacion-base-imponible.html); [AEAT, Manual IVA 2026, facturas rectificativas](https://sede.agenciatributaria.gob.es/Sede/ayuda/manuales-videos-folletos/manuales-practicos/manual-iva-2026/capitulo-10-obligac-formales-suj-registro/obligaciones-materia-facturacion/facturas-rectificacion.html); [AEAT, rectificación de cuotas repercutidas](https://sede.agenciatributaria.gob.es/Sede/ayuda/manuales-videos-folletos/manuales-practicos/manual-iva-2026/capitulo-04-sujetos-pasivos-repercusion-impositivo/repercusion-impuesto-destinatario.html); [AEAT, rectificación de autoliquidación 303](https://sede.agenciatributaria.gob.es/Sede/ayuda/manuales-videos-folletos/manuales-practicos/manual-iva-2026/capitulo-08-gestion-iva/modelo-303-autoliquidacion-rectificativa.html); [BOE, Ley 37/1992 consolidada, actualización publicada 07/10/2026, arts. 75, 80 y 89](https://www.boe.es/buscar/act.php?id=BOE-A-1992-28740&p=20261007&tn=1). El ámbito de estos textos es la regulación del IVA español; para operaciones fuera del territorio, regímenes especiales o supuestos transfronterizos hay que contrastar sus reglas particulares. La existencia de una norma general se considera confirmada; la aplicación a cada transacción de AREVANTES queda pendiente de gestoría y soporte documental.

#### Matriz de casos para completar con operaciones anonimizadas

| ID / escenario sintético (sin importes ni identidad) | Regla/fuente que orienta (confirmada) | Evidencia que debe recopilar AREVANTES | Dato o decisión que debe responder la gestoría | Criterio de aceptación previo a diseño de regla |
| --- | --- | --- | --- | --- |
| A-01 — Cobro parcial antes de emitir factura y antes de entregar/prestar | Anticipo previo: devengo al cobro por lo efectivamente percibido, salvo excepción legal. AEAT devengo; art. 75 LIVA. | Contrato/pedido aceptado, prestación y entregable, recibo bancario, fecha valor/abono real, conciliación, documento y aplicación del cobro a una prestación/línea/tipo. | ¿El cobro es pago anticipado de esta operación o depósito/garantía reembolsable? ¿Dónde se localiza, qué base/tipo y qué parte está efectivamente cobrada? | Identificar evidencia bancaria frente a registro ERP; validar la asignación parcial y el evento; resto no cobrado queda separado; asesoría documenta territorio, cuota y periodo sin inferirlos del flag o factura posterior. |
| A-02 — Cobro tras una factura emitida, pero antes de completar un servicio o hito | La factura no fija por sí sola el devengo; regla de servicio prestado, anticipo real o exigibilidad continuada depende del hecho contractual. Art. 75 LIVA; AEAT Manual IVA 2026. | Factura y versión, contrato/hitos, acta de avance/aceptación, cronograma y exigibilidad, cuenta bancaria y pago aplicado. | ¿Qué parte facturada corresponde a servicio ya ejecutado, anticipo cobrado o pago de un hito exigible? ¿Se produjo devengo antes o con ese pago? | Reconciliar base ya declarada con cada evento para excluir doble cómputo; criterio por hecho/evento aprobado, no a partir de `issue_date` o `is_acceptance_invoice`. |
| A-03 — Varios cobros parciales, cobro revertido o recibo anulado | Solo el anticipo efectivamente percibido produce el efecto de anticipo; el registro de anulación no demuestra si fondos nunca llegaron o fueron devueltos posteriormente. Art. 75 LIVA; AEAT devengo. | Todos los movimientos con fecha de abono y devolución, extracto, reconciliaciones y reversos, razón y clave de anulación, aplicación a factura/hito. | ¿Cuál fue la secuencia real de fondos? ¿Una devolución deshizo total/parcialmente la operación o es una anulación interna sin cobro? ¿Qué regla temporal aplica a la devolución? | Caso por movimiento con importes respaldados; importe de cobro y devolución no se compensan automáticamente; asesoría confirma base, cuota, ajuste y periodo. Si falta extracto o conexión de origen, se mantiene pendiente. |
| A-04 — Certificaciones/hitos de obra o servicio; cliente privado frente a Administración pública | Entrega/puesta a disposición, servicio prestado y ejecución de obra a Administración tienen reglas distintas; los anticipos pueden devengar antes de recepción. Art. 75 LIVA; AEAT Manual IVA 2026. | Contrato y naturaleza de obra, certificado, medición, acta de recepción parcial/final, destinatario y condición pública/privada, factura, calendario y cobros. | ¿Es ejecución de obra a Administración o prestación ordinaria? ¿Qué acto acredita recepción? ¿Cómo se tratan anticipos y certificaciones? | Un expediente por hecho, distinguiendo recepción pública, puesta a disposición y anticipo; aceptación jurídica de la naturaleza del contrato y de las fechas. |
| A-05 — Servicio continuado con pagos periódicos, exigibilidad anual o fecha no pactada | En tracto sucesivo el devengo sigue la exigibilidad de cada percepción; en ciertos pactos sin exigibilidad o superior a un año puede devengarse por proporción al 31/12. Art. 75.Uno.2º LIVA; AEAT Manual IVA 2026. | Contrato vigente y cambios, calendario de precios, periodicidad, factura, prestación, hitos de cobro y recibos. | ¿La obligación es de tracto sucesivo? ¿Qué importes y fechas son exigibles? ¿Opera regla proporcional anual o alguna especialidad? | Conciliar cada tramo exigible con sus evidencias; no extrapolar periodicidad mensual ni usar fecha de emisión como calendario. La gestoría firma la interpretación del contrato. |
| A-06 — Servicio para cliente fuera de Península/Baleares, cliente B2B/B2C o prestación con excepción | El TAI del IVA español excluye Canarias, Ceuta y Melilla; la regla general de servicios distingue cliente empresario/particular y puede variar por clase de servicio. AEAT Manual IVA 2026, territorio y localización. | Identidad/NIF-IVA y estatus del destinatario, sede/establecimiento que recibe el servicio, tipo concreto de servicio, contrato, lugar de ejecución y factura. | ¿Qué regla de localización aplica y quién es destinatario real? ¿Sujeta, no sujeta, exenta, inversión del sujeto pasivo u otra declaración? ¿Qué evidencia permite decidirlo? | Decisión individual con regla/cita y evidencia de estatus/establecimiento/servicio; no usar el país del perfil de cliente como proxy ni llevar automáticamente a casillas 4/10/21. |
| A-07 — Entrega de bienes con transporte internacional, Canarias/Ceuta/Melilla o entrega intracomunitaria exenta con anticipo | La localización depende de lugar/transporte y hay reglas de devengo específicas; el anticipo no se trata igual en determinadas entregas intracomunitarias exentas. Art. 75 y arts. 68/25 LIVA; AEAT devengo y territorio. | Pedido, prueba de transporte/entrega, albarán, Incoterm si procede, NIF-IVA validado, salida/entrada aduanera y cobros ligados a la entrega. | ¿Es entrega nacional, exportación, operación a Canarias/Ceuta/Melilla o entrega intracomunitaria exenta? ¿Qué excepción al anticipo y qué fecha específica aplica? | Asesoría identifica régimen y documentos mínimos de transporte/estatus; el país/dirección del cliente o una línea de IVA no basta. Sin soporte, importe/periodo permanece no disponible. |
| R-01 — Cuota mal calculada o factura defectuosa; rectificación positiva de cuota | Debe rectificarse; plazo general de cuatro años. Para aumento no debido a art. 80/error fundado hay vía diferente y restricción si cliente no actúa como empresario, salvo elevación legal del tipo. Arts. 89.1 y 89.3 LIVA; AEAT Manual IVA 2026. | Original y rectificativa, cálculo y tipo vigentes en devengo, razón técnica, fecha en que se detectó, condición del destinatario, evidencia de emisión y remisión. | ¿Es error de hecho, error fundado de derecho, nueva base del art. 80 o cambio legal de tipo? ¿Puede aumentarse la repercusión a este destinatario? ¿Complementaria de periodo, liquidación rectificativa u otra vía? | La causa jurídica y condición del cliente deben estar identificadas; el signo del delta no puede seleccionar automáticamente el tratamiento. Registrar opinión y periodo/instrumento propuestos por gestoría. |
| R-02 — Minoración de cuota por precio reducido, devolución, descuento o terminación de operación | El art. 80 contiene causas específicas; el art. 89 permite distintas vías para cuotas menores, con obligación de reintegrar exceso al destinatario cuando corresponda. | Acuerdo de descuento/devolución, producto/envase y devolución física, liquidación de precio, resolución o rescisión, factura(s), nota de crédito, fecha de causa, envío y reembolso/compensación al cliente. | ¿Qué apartado legal cubre la causa? ¿Cuándo surge? ¿Qué vía y periodo se eligen y cómo se prueba reintegro al cliente? | Clasificar causa antes de decidir periodo; reconciliar documento, devolución/compensación y liquidación sin tratar automáticamente toda nota de crédito como minoración de base del mismo trimestre. |
| R-03 — Base provisional que se regulariza al conocerse precio final | La AEAT recoge modificación cuando se conoce contraprestación fijada provisionalmente, incluida cuota diferencial al tipo aplicable al devengo. Art. 80.Uno LIVA; AEAT Manual IVA 2026. | Condiciones de precio provisional, cálculo inicial, factura original, medición/cierre final, fecha de determinación, cálculo firmado y factura rectificada/remitida. | ¿La provisión fue fundada y realmente provisional? ¿Cuál es hecho y periodo de rectificación? ¿Aplica tipo del devengo original? | Guardar cálculo inicial/final, causalidad y aprobación del tipo/periodo; no sustituir importes históricos ni aplicar tipo actual sin confirmación. |
| R-04 — Cliente impagado, concurso, crédito incobrable o pago parcial después de la minoración | Art. 80 contempla mecanismos y plazos estrictos: requisitos pueden incluir auto y ventanas temporales, reclamación fehaciente, libros, destinatario, envío y comunicación AEAT; existen exclusiones y ajustes por cobro posterior. AEAT Manual IVA 2026. | Saldo y vencimientos, cobros parciales, relación, reclamación judicial/notarial u otro medio admitido, auto/BOE, certificado público, mayor/libros, factura rectificativa, envío y acuse, justificante de comunicación AEAT. | ¿Qué causa concreta y ventana aplica (incluido tamaño del empresario/plazo alternativo)? ¿Está permitido reducir? ¿Qué plazo de comunicación, efecto de pagos parciales posteriores y periodo? | Checklist legal específico cumplido y fechas calculadas/revisadas por asesoría; “moroso” o `paid_amount` insuficiente nunca habilitan ajuste. Si falta un requisito/plazo, no clasificar. |
| R-05 — Rectificativa que identifica varias facturas, rappel o corrección agrupada | Se pueden reunir varias facturas si se identifican todas; hay excepción para descuentos por volumen y casos autorizados en que basta el periodo referenciado. AEAT Manual IVA 2026, facturas rectificativas. | Listado completo de originales con serie/número/fecha, destinatario, periodo del descuento, regla contractual, cálculo por tipo y copia de autorización AEAT si se invoca. | ¿Es realmente descuento por volumen/procedimiento autorizado? ¿Qué documentos deben identificarse? ¿Cómo relaciona cada diferencia con periodo/tipo? | Cuadrar suma de diferencias con todas las originales, sin asumir que el vínculo único `source_document_id` representa todo; asesoría aprueba referencia de periodo o autorización aplicable. |
| R-06 — Diferencia de factura que afecta a un 303 ya presentado | Rectificar factura/IVA repercutido bajo LIVA y rectificar una autoliquidación 303 son decisiones distintas. Desde 3T/septiembre 2024 rige autoliquidación rectificativa para errores/omisiones del 303, con exclusiones y procedimientos como solicitud de rectificación en determinados supuestos. AEAT Manual IVA 2026, art. 89 LIVA. | Factura original y rectificativa, 303 y justificante de presentación, casillas/snapshot originales, cobros o devoluciones, comunicaciones y resultado de la liquidación. | ¿La cuota corresponde a un periodo no declarado aún o exige corregir declaración presentada? ¿Autoliquidación rectificativa 303 o solicitud de rectificación? ¿Número/periodo de declaración afectada y efectos de ingresos/devoluciones? | Resolver primero documento y obligación sustantiva; después, con un circuito/modelo independiente y autorizado, determinar rectificación del 303. Este expediente no crea ni modifica declaraciones ni snapshots. |
| R-07 — Envío y notificación de rectificativa | La factura rectificativa debe remitirse en plazo general y ciertas reducciones del art. 80 requieren acreditar remisión y comunicación específica a AEAT. AEAT Manual IVA 2026. | Copia final inmutable, versión/huella, destinatario, canal, fecha de envío, resultado/acuse/rechazo, reclamación/justificación de incidencias y justificante AEAT. | ¿Basta el registro `DocumentDelivery` del ERP o se exige prueba/medio complementario? ¿Se notificó dentro del plazo y a destinatario correcto? ¿Qué documentos presentar ante AEAT? | Diferenciar documento preparado, enviado, entregado y recibido; huella que coincida con la versión rectificativa y plazo validado. El evento de envío no acredita por sí mismo la comunicación especial a AEAT. |
| X-01 — Censo y ejercicio aplicable a todos los escenarios | Norma depende de ubicación, naturaleza, condición del destinatario, régimen y obligación del sujeto pasivo; el 303 anual/semestral/mensual y casillas dependen del modelo/obligación vigente. El perfil censal del ERP es versionado pero no sustituye la confirmación. | Certificado/datos censales por periodo, actividad/epígrafe, sede/establecimientos, régimen general/especial, criterio de caja, SII/REDEME, periodicidad, prorrata, régimen foral si existiera, estatus B2B/B2C. | Confirmar para cada ejercicio 2026/2027 territorio, régimen, obligaciones, periodicidad y cambios en fecha efectiva; para 2027, adjuntar referencia oficial del diseño aplicable antes de proponer casillas. | Gestoría completa y firma el mapa censal fechado. Si hay vacío, contradicción o cambio de ejercicio, casos quedan pendientes; no se hereda la regla 2026 a 2027 ni se habilita casilla por defecto. |

#### Plantilla de respuesta y control de decisión

Para cada fila, la gestoría deberá completar: (a) identificador de caso anonimizado; (b) hecho imponible y condición del cliente comprobados; (c) territorio/regla y artículo aplicable; (d) fecha/hecho determinante y prueba; (e) importe/base/tipo/cuota contrastados con factura, pago, libro y banco, indicando “desconocido” si falta; (f) causa rectificativa, plazo de emisión/envío/comunicación; (g) vía de factura y, en su caso, vía de autoliquidación 303; (h) periodo/año propuesto y motivo; (i) efecto contable y conciliación con asiento/snapshot, sin reescribir historia; (j) aprobador, fecha y referencia de dictamen. Adjuntar soporte fuera del expediente actual con control de acceso; no incluir nombre, NIF, cuenta bancaria u otros datos personales en la matriz compartida.

**Puertas de aceptación:** no marcar “validado” hasta que estén completas y firmadas las decisiones de gestoría para un caso real anónimo y su caso negativo/límite; se reproduzca el resultado esperado contra factura, recibo, libro, contabilidad y, si existe, 303 presentado; se demuestre no duplicación y protección histórica; y se autoricen por separado reglas/casillas y ejercicio al que aplican. Aprobaciones para 2026 no implican 2027. La matriz no autoriza cambios de datos, clasificación ni presentación.

**Siguiente paso:** completar esta matriz con la gestoría utilizando expedientes anonimizados de AREVANTES y guardar dictámenes/referencias en almacenamiento documental autorizado. Resolver primero el censo y las reglas 2026 del 303; diseñar cambios versionados únicamente para los casos aprobados, y contrastar 2027 de forma independiente con instrucciones oficiales publicadas. Después del cierre verificable del 303, continuar con 390 y luego 347. No se realizaron modificaciones de código/datos ni pruebas funcionales en este incremento documental; no hubo revisión visual, publicación ni acceso a producción/base de negocio.

### FIN-02 / FIN-03.303 / UI-FISC-04 — auditoría de respuestas de gestoría y diseño condicionado, 27/11/2026

**Resultado de la auditoría:** en los artefactos fiscales versionados localizados —roadmap y anexos de disponibilidad, modelos y revisión— no se encontraron respuestas firmadas, referencias de dictamen ni casos anonimizados incorporados que completen A-01…A-07, R-01…R-07 o X-01. La matriz anterior permanece como plantilla de consulta: sus filas no son aprobaciones. Esto describe el material revisado en el repositorio; no afirma que no existan documentos fuera de él. No se consultaron correo, almacenamiento documental externo, datos personales ni base de negocio. Por tanto, **no hay decisión de gestoría que habilite hoy una regla o clasificación fiscal de estos escenarios para 2026**. Las reglas generales citadas en la matriz siguen distinguiéndose de la interpretación del caso y de la confirmación censal de AREVANTES.

**Control de aceptación por decisión:** cada respuesta futura debe identificar el caso anonimizado y su documento fuente verificable; contener evidencia suficiente y su referencia/huella, ejercicio, periodo propuesto, motivo jurídico y conciliación de los hechos; indicar autor/aprobador, fecha y aprobación expresa; y ser consistente con el censo y con el documento, cobro, libro y, cuando exista, declaración protegida. Respuesta sin alguno de esos elementos, contradictoria con otra evidencia o aprobada para un ejercicio distinto queda `pendiente`, sin valor fiscal predeterminado. Una explicación general sin evidencia del caso no convierte una norma confirmada en regla operativa.

**Comparación con el sistema actual y dependencias para el incremento mínimo:**

- El expediente `IssuedFiscalEventCase/Version/Link` es aditivo, conserva snapshots y huellas y detecta cambios en fuentes explícitamente enlazadas; los estados documentales no son aprobación de gestoría. La versión admite referencias/detalles manuales, pero no contiene un dictamen aprobado tipado con ejercicio, periodo propuesto, motivo, fuente y autoridad verificables como contrato de regla; tampoco conserva adjuntos probatorios en el propio ERP. Antes de aceptar un dictamen como entrada operativa hace falta un registro de aprobación con referencia segura e inmutable (o adjunto autorizado), huella y permisos de lectura/escritura/auditoría.
- En anticipos se puede registrar un cobro y un documento, con presupuesto/línea/envío opcionales, pero no hay asignación fiscal comprobada del pago entre hechos imponibles, líneas, bases o tipos. La huella no resuelve por sí sola si hubo fondos efectivamente percibidos ni una devolución bancaria completa. No se puede deducir periodo ni importe fiscal.
- En rectificativas se puede enlazar una nota con varios originales declarados y capturar causa/deltas aportados, pero el vínculo ERP `source_document_id` es único; la selección múltiple no crea una relación contable/fiscal normalizada. No se validan aritméticamente causa, plazos, notificación, diferencias por tipo ni vía de regularización. No se puede convertir el signo de un delta en periodo o procedimiento.
- `Model303Preview`/diagnóstico solo informa del expediente asociado directamente a la factura consultada; vínculos a presupuesto, entrega o borrador no se propagan a la factura emitida. Una propagación futura requiere vínculo explícito y auditable, con revisión de huella y sin asociar por cliente, texto, importe o fecha. El 303 sigue siendo previo/no oficial y no autoriza presentación ni pago.
- El gate fiscal y la protección actual de periodos/documentos deben cubrir cualquier escritura futura. Una nueva versión de evidencia o aprobación deberá comprobar bajo el orden de bloqueo existente que ninguna fuente cambió y que el ejercicio/periodo no está cerrado o con declaración preparada/presentada; pruebas concurrentes deben incluir cierre y preparación. Snapshots de expediente y 303 previos no se reescriben.

**Siguiente incremento más pequeño:** dado que no hay decisiones aceptadas, el siguiente paso implementable hoy es completar y registrar una respuesta aprobada para **un** caso de 2026, con soporte anonimizado autorizado. No se justifica todavía modificar la clasificación del 303. Tras esa aprobación, limitar un incremento de código a ese único escenario: contrato de regla inmutable versionado por `ejercicio + periodo` (identificador/versión, vigencia, fuente oficial, aprobación y huella del dictamen, ámbito y estado); referencia append-only desde la versión revisada del expediente a esa regla; y una salida explícita `pendiente/no_disponible` cuando falte evidencia, censo, consistencia o soporte. El periodo solo se asigna si la decisión aprobada lo determina con la evidencia presente. No propagar la regla a otros casos, periodos o años, y no mapear a casillas hasta contar con aprobación separada de esa salida y cobertura probada. Para 2027 se mantiene `unsupported`/no disponible, sin herencia de reglas 2026.

**Pruebas de aceptación del futuro incremento (a concretar únicamente tras recibir el caso aprobado):**

1. Positiva: fixture anonimizado del escenario y periodo exactos reproduce la decisión firmada y referencia la versión de regla y huella fuente; no cambia documento, cobro, asiento, conciliación ni declaración.
2. Negativas: falta firma, evidencia o censo; conflicto entre fuentes; caso fuera del alcance; vínculo roto o evidencia obsoleta dejan periodo/clasificación como no disponible, nunca cero fabricado ni regla aproximada.
3. Históricas: recalcular/consultar la regla nueva no altera snapshots 2026 existentes ni revisiones anteriores; la actualización crea nueva versión y conserva quién, cuándo y por qué.
4. Protecciones: periodo cerrado o declaración preparada/presentada rechaza el cambio; permiso insuficiente no permite consultar soporte restringido ni escribir; 2027 sigue no disponible.
5. Concurrencia en PostgreSQL de pruebas aislada: carrera entre alta de aprobación/revisión y cierre del periodo o preparación del 303 produce un único resultado serializado, rechaza evidencia obsoleta y no modifica declaración, asientos ni movimientos financieros.

**Verificación de este incremento documental:** la búsqueda se acotó a documentación fiscal versionada y artefactos de aprobación/caso dentro del repositorio; se inspeccionaron la matriz, el expediente y sus límites de persistencia/huella, la integración informativa y el estado de `Model303Preview`. No se encontró material aprobado incorporado. No hubo cambios de código, modelos, datos, adjuntos, reglas, permisos, snapshots ni UI; no se ejecutaron pruebas funcionales porque no se implementó comportamiento. Se comprobará el formato del diff de `docs/roadmap.md` únicamente. El bloqueo real para activar tratamiento es externo: falta la respuesta firmada y su evidencia anonimizada, además de las validaciones censales que correspondan. La secuencia permanece 303 → 390 → 347.

### FIN-02 / FIN-03.303 — reorientación a implementación de normativa AEAT publicada, 28/11/2026

**Dirección del producto:** el objetivo es adaptar el ERP a la normativa y a los diseños oficiales de AEAT/BOE. La gestoría puede aportar datos censales de AREVANTES, soporte documental de operaciones y resolver hechos que no constan en el sistema; no es requisito para implementar una norma ya publicada ni autoridad para sustituirla. La matriz anterior sirve como inventario de casos y como control de datos faltantes, no como puerta general que paralice el desarrollo normativo. Separar siempre: (1) norma/diseño oficial confirmado, que se implementa con pruebas; (2) censo y hechos concretos de la empresa, que se muestran como faltantes cuando no constan; (3) decisiones de negocio o evidencia factual que no deriva de la norma y tampoco debe inventarse.

**Actualización normativa desde la revisión anterior (fuentes consultadas el 28/11/2026):**

- AEAT publica el [Manual práctico de IVA 2026](https://sede.agenciatributaria.gob.es/Sede/ayuda/26manual/IVA.html), informativo, con índice completo que incluye devengo, deducciones, regímenes, gestión 303, rectificaciones de autoliquidación, facturas y libros. Para el modelo 303, AEAT señala que la [Orden HAC/27/2026](https://www.boe.es/eli/es/o/2026/01/22/hac27) modifica los modelos, con primera aplicación en febrero de 2026, para deducir el pago a cuenta específico del apartado XI.3.b del anexo LIVA en la autoliquidación que incluya la posterior entrega sujeta no exenta garantizada. Esto es una regla confirmada del modelo; no autoriza aplicar esa deducción a anticipos ordinarios ni sin identificar en ERP los hechos específicos de ese supuesto.
- Se publicó el [Real Decreto-ley 43/2026, de 24 de noviembre (BOE-A-2026-24701)](https://www.boe.es/diario_boe/txt.php?id=BOE-A-2026-24701), publicado 25/11 y vigente desde 26/11/2026, con novedades de IVA de efectos desde 01/01/2027: incorpora el régimen especial de declaración anual para pequeños empresarios/profesionales (REDA) y ajusta el encaje de los obligados a declarar; introduce reglas de opción/renuncia censal, permanencia/exclusión y tratamiento transitorio, además de mantener ciertos límites de módulos. También prorroga/ajusta plazos de adaptación del Reglamento de sistemas informáticos de facturación en relación con la factura electrónica. Por ello ya no es correcto describir todo 2027 como “sin normativa”; lo no disponible es la especificación completa del modelo 303 2027/casillas en las fuentes AEAT consultadas y la aplicabilidad censal de AREVANTES. REDA, módulos, criterio de caja y demás regímenes permanecen fuera del motor actual hasta que exista perfil censal confirmado y cobertura funcional específica.
- AEAT mantiene publicado el [catálogo/gestión del modelo 303](https://sede.agenciatributaria.gob.es/Sede/iva/gestiones-iva.html) con formulario y simulador para ejercicio 2026; la búsqueda de 28/11 no encontró instrucciones ni diseño de casillas 303 2027. El Manual IVA 2026 advierte que su contenido es informativo; la fuente normativa vinculante sigue siendo ley, reglamento y orden del modelo.

**Consecuencia sobre FIN-02 / FIN-03.303:** continuar la implementación de forma incremental desde las fuentes oficiales, sin esperar firma de gestoría para cada regla jurídica. En 2026, el siguiente trabajo debe priorizar auditoría contra el Manual 2026, las instrucciones 303 1T y 2T–4T ya citadas y la Orden HAC/27/2026; detectar cobertura ausente en clasificación, ajuste específico del pago a cuenta, rectificaciones de autoliquidación y conciliación. Cada regla debe quedar identificada por ejercicio/periodo y fuente, y cubrirse con casos sintéticos. En 2027, no reutilizar motor/casillas 2026: preparar primero una versión separada que modele únicamente cambios normativos con efecto publicado (incluido REDA como régimen censal no habilitado por defecto); dejar el cálculo/casillas 303 como no disponible hasta publicación de instrucciones/diseño oficial 2027. No confundir “no disponible” con cero ni con ausencia de obligación.

**Alcance mínimo inmediato recomendado:** ejecutar un inventario comparativo de requisitos oficiales 2026 contra `Model303Preview`, reglas versionadas, revisiones emitidas/recibidas y liquidación; convertir el gap principal del ajuste de pago a cuenta HAC/27 en requisito con condición legal explícita y estado no disponible hasta que el ERP modele evidencia suficiente (naturaleza del pago, depósito/garantía específico, entrega posterior sujeta y no exenta, importe efectivamente deducible y periodo); añadir soporte normativo 2027 como metadatos/reglas de régimen/periodicidad solo cuando el censo sea explícito, pero no casillas. Después implementar el gap 2026 más pequeño cuyo origen y resultado estén completamente determinados por la fuente y datos existentes. Nunca inferir censo, territorio, devengo, base o condición económica ausente.

**Datos que requieren fuente empresarial, no aprobación normativa de gestoría:** identidad y periodos censales de AREVANTES; opción/renuncia a regímenes, inscripción SII/REDEME y periodicidad; documentos y evidencia de que una operación concreta reúne los hechos de una norma; correspondencia entre pago, entrega, libro y asiento. Si no están disponibles, el ERP debe indicar qué dato falta y permitir completarlo con fuente/huella autorizadas. La interpretación jurídica de una norma general no debe modelarse como respuesta privada ni aceptar configuraciones que contradigan AEAT/BOE.

**Criterios de aceptación y pruebas para el trabajo siguiente:** fuente oficial y vigencia por regla; tests de caja positiva, exclusiones y dato ausente; 1T frente a 2T–4T 2026; no aplicar pago a cuenta especial a un anticipo común; periodos, censos y regímenes fuera de alcance explícitos; preservar revisiones/snapshots históricos y no mutar factura, pago, asiento ni liquidación; permiso y protecciones contra periodos/declaraciones cerrados; concurrencia en base PostgreSQL aislada para cambios de revisión y cierre/preparación; 2027 sin casillas hasta diseño oficial y sin herencia implícita 2026; `ready=false` y ningún efecto de presentación/pago. Registrar en roadmap prueba, fuente, alcance y limitación efectiva.

**Estado de esta actualización:** solo cambia el roadmap; no se modifica código ni dato fiscal en este turno. Se consultaron fuentes oficiales AEAT/BOE el 28/11/2026. El `git diff --check -- docs/roadmap.md` pasa. No se ejecutaron pruebas de aplicación por tratarse de una reorientación documental. No se accedió a correo, base de negocio ni producción; sin publicación, declaración, pago ni revisión visual. Mantener la secuencia 303 → 390 → 347.

### FIN-02 / FIN-03.303 — contexto normativo versionado 2026/2027, incremento local 28/11/2026

**Implementado localmente:** `Model303RegulatoryContext` expone a `Model303Preview` el contexto legal correspondiente al ejercicio, separado de los importes y de la disponibilidad de cálculo. Para 2026 el preview conserva sus versiones por periodo `303-2026-1T-v1` y `303-2026-2T-4T-v4`; identifica la regla de HAC/27 para pagos a cuenta garantizados en carburantes, con primera aplicación trimestral 2T 2026 o mensual febrero 2026, pero `calculable=false` porque ERP no modela la base legal del pago, garantía, entrega posterior cualificada y periodo del pago. El formulario no la presenta como anticipo ordinario ni incorpora importe supuesto.

Para 2027 el contexto indica de forma estructurada —sin calcular cuota, crear retorno o asumir elegibilidad— el REDA del RDL 43/2026: sujetos que pueden optar, umbral legal de 85.000 euros, periodo anual, pagos a cuenta de abril/julio/octubre, regímenes excluidos, opción censal y renuncia mínima de tres años. La ruta 303 sigue `supported=false`, `ready=false`, sin versión ni URL/instrucción 2026 heredada, casillas `unavailable` y todas las filas pendientes; el formulario informa del cambio legal y de la falta de confirmación censal para la empresa. No se activa REDA ni se altera la frecuencia trimestral/mensual de cuentas de AREVANTES.

**Auditoría de dependencias:** `VatReport` agrupa por fecha de emisión/registro y documentos disponibles; sus tablas no identifican pago 319, garantía, condición de carburante de depósito fiscal, extracción del depósito ni factura posterior afectada. `SalesDocumentPayment` y otros pagos no sustituyen estos campos. Por tanto, el ajuste específico de HAC/27 no puede calcularse ni conciliarse con `VatLedger`/snapshot actual. Contrato mínimo futuro: entidad/evento de pago a cuenta 319 con identificador y periodo, importe efectivamente presentado/pagado, depósito y producto legalmente incluidos, rol del operador, aval o exención de garantía con referencia, factura de entrega posterior y vínculo explícito, IVA de la entrega y casilla del modelo del periodo correspondiente; evidencia y huellas de fuentes, con protección de ambos periodos al enlazar. Hasta ese contrato, la regla permanece visible pero no disponible.

El contexto normativo no escribe expedientes, censo, libros, asientos, conciliaciones, declaraciones o snapshots; no crea presentación/pago. La diferencia entre periodos 1T y 2T–4T 2026 se mantiene en versiones/fuentes propias; las reglas sustantivas y diseños no se mezclan. El censo existente no prueba si AREVANTES es sujeto elegible para REDA ni su opción/exclusión, y no se extrapola perfil 2026 al 2027.

**Fuentes oficiales contrastadas el 28/11/2026:** [AEAT, Manual práctico IVA 2026](https://sede.agenciatributaria.gob.es/Sede/ayuda/26manual/IVA.html), índice y alcance informativo; [AEAT, novedad de modelos 303/322/353 2026](https://sede.agenciatributaria.gob.es/Sede/ayuda/manuales-videos-folletos/manuales-practicos/manual-iva-2026/capitulo-01-novedades-destacar-2026/modelos-303-322-353.html); [BOE, Orden HAC/27/2026](https://www.boe.es/diario_boe/txt.php?id=BOE-A-2026-1761), arts. 2, disposición final única y anexos (trimestral desde 2T, mensual desde febrero; supuesto limitado a carburantes extraídos de depósito fiscal y posterior entrega garantizada); [BOE, RDL 43/2026](https://www.boe.es/diario_boe/txt.php?id=BOE-A-2026-24701), art. 3 (LIVA arts. 120, cap. XII y DT 13; RIVA arts. 30, 33 y 71; vigencia general desde 26/11/2026 y reglas REDA desde 01/01/2027); [AEAT, gestiones modelo 303](https://sede.agenciatributaria.gob.es/Sede/iva/gestiones-iva.html), catálogo consultado sin diseño 303 2027 publicado. Ámbito: IVA territorio común y reglas/modelo estatal; no cubre fueros ni regímenes especializados del ERP.

**Verificación:** `Model303PreviewTest` unidad y feature: 16 pruebas, 196 aserciones pasaron, incluidos periodo de primera aplicación HAC/27 y campos legales REDA. Ocho suites fiscales de censo, ledger, liquidación, emitidas, compras/gastos y expediente: 67 pruebas, 926 aserciones pasaron. `npm run types:check`, JSON de idiomas, Pint focalizado y `git diff --check` de rutas modificadas pasan. `npm run i18n:check` sigue fallando globalmente por 666 cadenas ya ausentes en distintos archivos del espacio de trabajo; no se atribuye a este cambio. La prueba PostgreSQL fiscal se ejecutó solo en `arevantes_deploy01_fiscal_concurrency_test`, con marca `arevantes:deploy01:synthetic:v1`; 9/10 pruebas (71 aserciones) pasaron y una carrera existente de emisión de factura, `test_concurrent_invoice_issue_uses_one_number_and_one_accounting_entry`, falló al decodificar la salida del worker (`JsonException: Syntax error`, `FiscalConcurrencyTest.php:86`): el proceso produjo salida no JSON. Es una incidencia real del test/flujo de emisión, aún sin causa raíz confirmada; no afecta al preview, que es de solo lectura. La base local de negocio y producción no se usaron. Sin revisión visual ni operaciones fiscales.

**Pendiente:** esquema de documentos 319/garantía/entrega y evidencia necesario para ejecutar HAC/27; diseño/instrucciones del 303 2027 y cobertura independiente de anualidad REDA y sus anticipos; confirmación censal de AREVANTES por ejercicio; diagnóstico de la prueba de concurrencia de emisión. Este incremento no declara conformidad integral fiscal ni hace oficiales los cálculos preliminares. Mantener orden 303 → 390 → 347.

### Alcance de modelos fiscales solicitado por el usuario, replanificación 28/11/2026

**Cartera autorizada:** adaptar por ejercicio fiscal los modelos **303, 390, 111, 190, 115 y 200**, conforme a instrucciones, diseños de registro y normativa oficial aplicables a cada ejercicio. No ampliar a otros modelos por analogía o conveniencia. El modelo 319 no queda como entregable ni flujo independiente: solo se reconsiderará si se acredita que el supuesto de carburantes en depósito fiscal forma parte de la actividad de AREVANTES. Las referencias normativas a HAC/27/2026 permanecen como regla condicional de su ámbito; no activan un caso, formulario o cálculo para AREVANTES.

**Secuencia de trabajo:** (1) cerrar el diagnóstico y las reglas del 303 del ejercicio en curso; (2) conciliar y desarrollar el 390 anual que corresponde al 303 y al libro del mismo ejercicio; (3) desarrollar retenciones por naturaleza de renta y periodo para 111, y su resumen anual 190; (4) habilitar 115 solo para rentas de inmuebles urbanos efectivamente sujetas a retención según censo/contratos; (5) adaptar el cálculo anual 200 a las instrucciones del ejercicio declarado y al cierre contable/fiscal correspondiente. Los modelos anuales y periódicos deben mantener sus propias reglas/versión y fuentes; no asumir que ejercicio contable, año natural y periodo de declaración son equivalentes en 200 o en declaraciones mensuales.

**Inventario preliminar del repositorio (código/documentación, sin consultar datos de negocio):**

| Modelo | Estado de código observado | Bloqueos concretos para considerarlo adaptado |
| --- | --- | --- |
| 303 | Vista previa `Model303Preview`, libros `VatReport`/`VatLedger`, revisión censal y fiscal, liquidación `VatSettlement`; cálculo preliminar y limitada cobertura 2026. | Completar matriz de casillas e instrucciones del ejercicio, aplicar solo censo soportado, periodos/periodicidad, ajustes y conciliación; preservar `ready=false` donde falten reglas o evidencia. |
| 390 | Hay historial de reglas/diseño 2026 en roadmap y modificación HAC/27/2026; no se identificó un flujo completo de resumen anual vinculado y conciliado al 303. | Contrato del ejercicio, cobertura por casilla, reconciliación 303/390/libros y exenciones de obligación confirmadas por norma/censo; 2027 requiere diseño propio cuando se publique. |
| 111 | Retención numérica genérica en `Expense` y contabilización a cuenta 4751; no se encontró libro tipado de perceptores/rentas ni declaración-liquidación 111. | Distinguir trabajo, profesionales, otras rentas y especie; conservar identidad/clave/subclave y devengo exigibles; determinar trimestral o mensual con censo y obligación; no sumar todo `withholding_amount`. |
| 190 | No se encontró declaración informativa ni detalle anual por perceptor y clave. | Necesita registros anuales reconciliados con pagos/rentas e importes retenidos incluso cuando tipo sea cero cuando la norma lo exija, rectificaciones/reintegros y diseño del ejercicio. El arrendamiento urbano pertenece al circuito informativo específico indicado por la AEAT, no se mezcla a ciegas con 190. |
| 115 | No se encontró modelo periódico específico; el campo genérico de retención de gastos no identifica arrendamiento/subarrendamiento de inmueble urbano ni arrendador/rentas exentas. | Habilitar solo con contrato, inmueble urbano, naturaleza/renta y datos censales acreditados; periodos/retención, exclusiones y conciliación de pagos según regla vigente. |
| 200 | Existe `CorporateTaxReturn`/`CorporateTaxCalculator` y vista corporativa preliminar con datos manuales de ajustes, BIN, deducciones, retenciones y pagos. | No es adaptación completa de los diseños por ejercicio: faltan una matriz oficial versionada de casillas/regímenes, conciliación con cuentas anuales/cierre, límites legales por periodo impositivo, evidencias de ajustes y pruebas de cada régimen soportado. |

**Fuentes oficiales consultadas el 28/11/2026 y límite temporal:** [AEAT instrucciones del modelo 111](https://sede.agenciatributaria.gob.es/Sede/todas-gestiones/impuestos-tasas/pagos-cuenta/modelo-111-retenciones-ingresos-cuenta-irpf-autoliquidacion/instrucciones.html) define rentas incluidas y plazos trimestrales/mensuales según obligado; [AEAT gestiones 190](https://sede.agenciatributaria.gob.es/Sede/irpf/retenciones-ingresos-cuenta-pagos-fraccionados/retenciones-ingresos-cuenta/modelo-190.html) y [diseño lógico 190 ejercicio 2025](https://sede.agenciatributaria.gob.es/static_files/Sede/Disenyo_registro/DR_100_199/archivos_25/DISENOS_LOGICOS_190_2025.pdf) son la especificación disponible consultada para el anual más reciente; no se presume que sea el diseño 2026. [AEAT modelo 115](https://sede.agenciatributaria.gob.es/Sede/ayuda/manuales-videos-folletos/manuales-practicos/guia-practica-cumplimentacion-modelo-censal-036/capitulo-09-retenciones-ingresos-cuenta/modelo-115.html) delimita su objeto a rentas por arrendamiento/subarrendamiento de inmuebles urbanos, con sus exclusiones; [AEAT diseños 200–299](https://sede.agenciatributaria.gob.es/Sede/ayuda/disenos-registro/modelos-200-299.html) publica diseño para ejercicio 2025 y [manual práctico de Sociedades 2025](https://sede.agenciatributaria.gob.es/Sede/manuales/sociedades_.html), no un diseño del modelo 200 para periodos impositivos futuros; [AEAT novedades del 390 2026](https://sede.agenciatributaria.gob.es/Sede/eu_es/ayuda/manuales-videos-folletos/manuales-practicos/manual-iva-2026/capitulo-01-novedades-destacar-2026/modelo-390.html) identifica el cambio HAC/27 desde ejercicio 2026. Las instrucciones/diseños publicados se aplicarán por su ejercicio: por ejemplo, el 200 disponible actualmente es para ejercicio 2025 y el 190 anual disponible es ejercicio 2025. No se extrapolan automáticamente a ejercicio 2026/2027.

**Datos de la empresa frente a la norma:** código de actividad, obligaciones censales, periodicidad 111/115, naturaleza y destinatario de cada renta, arrendamientos, cierres de ejercicio y regímenes del impuesto deben proceder del censo, contratos, contabilidad y documentos reales; cuando falten, cada modelo mostrará dato/importe no disponible. Eso no bloquea codificar reglas oficiales generales ni autoriza inventar que AREVANTES está obligada o exenta.

**Siguiente incremento recomendado:** seguir con el **303** hasta completar la cobertura oficial 2026/periodo correspondiente y sus pruebas de casillas; separar 390 como paso anual siguiente. En este alcance no se implementó expediente ni modelo 319. La aclaración reemplaza cualquier sugerencia anterior de priorizar su pantalla o expediente. La secuencia de retenciones queda 111 → 190; 115 se implementará por separado si los registros soportan la renta inmobiliaria, y 200 sigue el ejercicio fiscal y el cierre. Todo permanece local; sin presentaciones ni pagos.

### FIN-02 / FIN-03.303 — auditoría de casillas del 303 2026 y gap acotado, 28/11/2026

**Auditoría por periodo:** se contrastaron las instrucciones oficiales AEAT de 2026 para 1T y 2T–4T por separado. Para el régimen general soportado, ambos diseños mantienen las casillas 01–09 para operaciones gravadas al 4/10/21 %, 14–15 para modificaciones, y 28 en adelante para cuotas deducibles, pero contienen diferencias adicionales de periodo (incluida la casilla 112 desde 2T, y casillas anuales/rectificativas cuyos datos no están cubiertos por el motor). El código asigna fuentes/versiones diferentes a 1T (`303-2026-1T-v1`) y 2T–4T. El incremento previo añadió la salida informativa de la casilla 112 sin cambiar la versión posterior, lo que impedía reproducir qué contrato produjo ese resultado; se corrige ahora a `303-2026-2T-4T-v5`. No se deben interpretar estos candidatos limitados como cobertura completa del formulario. En particular, el preview solo agrupa ventas domésticas candidatas y compras/gastos con clasificación vigente: no calcula tipos cero, recargos, intracomunitarias, inversión del sujeto pasivo, ajustes, regímenes especiales, compensaciones arrastradas, resultados rectificativos ni resultado final. El régimen/censo trimestral general debe seguir confirmado y una igualdad de conciliación no autoriza presentación.

**Gap implementado:** se versiona el contrato que publica la casilla 112 no disponible desde 2T hasta 4T 2026: el código usa `303-2026-2T-4T-v5`, manteniendo `303-2026-1T-v1` para 1T. La casilla 112 lleva importe `null` y motivo explícito de falta de evidencia del pago/entrega elegibles. En 1T no se expone; 2027 permanece sin casillas ni herencia del diseño 2026. La auditoría no encontró un nuevo importe de casilla que pueda calcularse de extremo a extremo con los datos y las clasificaciones soportadas: anticipo, territorio, naturaleza/deducibilidad completa y ajustes carecen de evidencia o contrato suficientes, por lo que el incremento no fuerza una cifra. No se añadieron modelos, registros, relaciones, clasificación o flujo de 319. Los importes generales ya calculados no se alteran. Vista previa y conciliación siguen en solo lectura, `ready=false`; declaraciones protegidas, snapshots, libros y movimientos no se escriben. Snapshots de liquidaciones guardadas permanecen bajo su contrato `vat-settlement-v1`; el cambio de versión afecta solo a la salida reproducible del preview y no reescribe evidencia histórica.

**Normativa y fuentes, consultadas 28/11/2026:** [AEAT instrucciones 303 2026 1T](https://sede.agenciatributaria.gob.es/Sede/todas-gestiones/impuestos-tasas/iva/modelo-303-iva-autoliquidacion_/instrucciones-2026.html) y [AEAT instrucciones 303 2026 2T–4T](https://sede.agenciatributaria.gob.es/Sede/todas-gestiones/impuestos-tasas/iva/modelo-303-iva-autoliquidacion_/instrucciones-2026/instrucciones-02-12-2t-4t-2026.html), ámbito estatal/territorio común: casillas, reglas por periodo y soporte únicamente informativo; [Orden HAC/27/2026, BOE-A-2026-1761](https://www.boe.es/eli/es/o/2026/01/22/hac27), artículos 2 y disposición final única: el diseño 303 modificado aplica desde 2T o febrero 2026; instrucciones 2T–4T definen casilla 112 y su derecho limitado, ligado a pagos de 319 por entregas posteriores elegibles. El código no puede comprobar esos requisitos con los hechos actuales de AREVANTES; eso es carencia de datos de actividad y evidencia, no una razón para imputar cero.

**Cartera y dependencias (sin implementación en este incremento):** FIN-02 y FIN-03.303 continúan abiertos hasta una matriz versionada de casillas por ejercicio/periodo y trazabilidad suficiente para cada bloque. 390: Orden HAC/27/2026 cambia su diseño con aplicación al ejercicio 2026; requiere contrato anual propio, acumulación y conciliación contra los cuatro periodos 303 y contra libros, más control de obligación/exoneración. 111: falta un libro de retenciones que distinga renta y perceptor; el campo genérico de gastos no basta para categorías y claves del 111. 190: requiere detalle anual por perceptor/clave/subclave y acumulados conciliados con 111; el diseño 2026 no se extrapola desde el publicado para ejercicio 2025. 115: circuito separado para arrendamiento/subarrendamiento de inmueble urbano, con inmueble, arrendador, naturaleza del pago y excepciones; no se deriva de retención genérica. 200: el ejercicio/período impositivo se determinará por la regla tributaria y el cierre de la entidad, que pueden no coincidir con el año natural; `CorporateTaxCalculator` sigue siendo preliminar y requiere diseños oficiales del ejercicio, cuentas y ajustes versionados. No se presupone obligación censal ni actividad sujeta de la empresa para esos modelos. La secuencia de proyecto autorizada es 303 → 390; retenciones 111 → 190, 115 por separado según hechos/censo; 200 por periodo impositivo. No añadir 319 u otros modelos sin instrucción/evidencia de relación con la actividad.

**Verificación del gap:** `php artisan test tests/Unit/Model303PreviewTest.php tests/Feature/Model303PreviewTest.php tests/Feature/TaxTest.php tests/Feature/VatSettlementWorkflowTest.php`: 31 pruebas y 493 aserciones correctas. Regresiones de revisiones fiscales y evidencia obsoleta (`ExpenseFiscalReviewTest`, `PurchaseFiscalReviewTest`, `IssuedFiscalReviewTest`): 32 pruebas y 538 aserciones correctas, incluidos permisos, declaraciones protegidas e históricos. `npm run types:check`, Pint focalizado y `git diff --check` correctos. Los tests cubren 1T sin casilla 112, 2T–4T con estado no disponible/importe nulo, versión por periodo, 2027 separado, no creación de declaraciones/asientos y snapshot de una declaración presentada sin mutación. La suite de concurrencia PostgreSQL sigue bloqueada: `python3 scripts/deployment/local-checks.py fiscal-race` devuelve “Frozen testing source required; never run against the usual application or QA web copy.” No se eludió el control ni se usó la base de negocio. La incidencia previa del worker no JSON en `FiscalConcurrencyTest` queda sin diagnóstico. No hubo acceso a producción, envío/pago, despliegue ni revisión visual.

### FIN-02 / FIN-03.303 — deducción en ejercicio posterior (cruce 2026→2027), incremento local 03/12/2026

**Entrega de la fila 09/12 de la replanificación:** la revisión fiscal de facturas recibidas (gastos y compras) exigía que factura, registro y periodo de deducción pertenecieran al mismo año. Eso impedía el caso habitual de cierre: factura de diciembre de 2026 recibida y registrada en enero de 2027, deducible en el 1T 2027 (LIVA art. 99: el derecho se ejerce en el periodo de recepción o en los posteriores, dentro del plazo de caducidad). `FiscalDeductionPeriod` compara ahora el periodo de deducción con el de registro como índice año·trimestre: se admite un periodo posterior aunque sea de otro ejercicio soportado (2026–2027) y se sigue rechazando cualquier periodo anterior al registro, un registro anterior a la factura o futuro, y años no soportados. `explicit()` aplica la misma regla, de modo que una revisión 2026→2027 se considera vigente.

**Protecciones añadidas:** `lockTargetYear()` exige que el ejercicio que contiene el trimestre de deducción exista y esté abierto, y lo bloquea (`lockForUpdate`) después del ejercicio de la factura, manteniendo orden ascendente; también se bloquea el ejercicio del periodo ya guardado al reasignar o retirar. `protectionIssues()` trata como protegido un periodo cuyo ejercicio esté cerrado, además de meses cerrados y declaraciones preparadas/presentadas. Sin el ejercicio 2027 creado, la asignación cruzada se rechaza sin guardar nada. No se crean ejercicios, asientos, declaraciones ni pagos; la fecha de la factura y los libros por fecha no cambian. El 303 de 2027 sigue `supported=false` y `ready=false`: el documento aparece en 2026 4T como diferido y en 2027 1T como pendiente, nunca como importe calculado. Textos de ayuda ES/EN actualizados en las pantallas de clasificación.

**Verificación:** prueba unitaria nueva `FiscalDeductionPeriodTest` (9 pruebas, 9 aserciones) aprobada con PHP 8.3 en entorno aislado; con la versión anterior falla el caso registro 2026 → deducción 2027. Nuevas pruebas de integración en `ExpenseFiscalReviewTest` y `PurchaseFiscalReviewTest` (ejercicio 2027 inexistente, periodo anterior al registro, asignación correcta sin mutar factura/asientos, vistas 2026 4T y 2027 1T, ejercicio de destino cerrado bloqueando reasignación y retirada, una sola auditoría). Pint, `php -l`, TypeScript, Prettier y JSON de idiomas correctos. **Verificación en el Mac del usuario (03/12/2026):** `php artisan test tests/Unit/FiscalDeductionPeriodTest.php tests/Feature/ExpenseFiscalReviewTest.php tests/Feature/PurchaseFiscalReviewTest.php tests/Feature/Model303PreviewTest.php tests/Feature/TaxTest.php`: **53 pruebas, 894 aserciones, todas aprobadas**, incluidas las dos nuevas de cruce de ejercicio. Incremento aceptado en local. Sin cambios de base de datos, producción, commit ni despliegue. Secuencia 303 → 390 sin cambios.

### FIN-01 — prueba de concurrencia de emisión de facturas, 03/12/2026

La incidencia del 28/11 (`test_concurrent_invoice_issue_uses_one_number_and_one_accounting_entry`, `JsonException: Syntax error` al decodificar la salida del worker) **no se reproduce**: ejecutada en el Mac sobre la base aislada `arevantes_deploy01_fiscal_concurrency_test`, pasa (1 prueba, 10 aserciones: un único número de serie y un único asiento). Revisión de código de la emisión y del worker sin hallar escrituras directas en la salida; dompdf solo imprime avisos con su modo de depuración, desactivado. Causa del fallo anterior sin confirmar; se trata como intermitente o dependiente del estado de la copia de entonces. Mejora aplicada: `FiscalConcurrencyTest` decodifica la salida de los workers con `workerResult()`, que si no es un único objeto JSON falla mostrando STDOUT y STDERR completos, en lugar de un `JsonException` sin contexto. Pendiente: ejecutar el archivo `FiscalConcurrencyTest` completo varias veces para descartar intermitencia antes de cerrar la incidencia.

**Cierre (03/12/2026):** el archivo completo se ejecutó tres veces seguidas en el Mac con `DB_CONNECTION=pgsql DB_DATABASE=arevantes_deploy01_fiscal_concurrency_test php artisan test tests/Feature/FiscalConcurrencyTest.php`: **3/3 ejecuciones aprobadas, 10 pruebas y 78 aserciones en cada una** (ninguna omitida; 65–77 s por ejecución), incluida la emisión concurrente de facturas. No hubo fallo que diagnosticar ni cambio de código en este paso. Incidencia **cerrada** como no reproducible; si reaparece, `workerResult()` mostrará la salida completa del worker para identificar la causa. Solo se usó la base aislada; ni la base de negocio ni producción.

### FIN-05 / fila 15/12 — modelo de obligaciones fiscales y calendario AEAT 2026 (parte independiente del censo), incremento local 03/12/2026

**Implementado (diseño aprobado por el usuario el 03/12/2026):** migración `2026_12_03_100000_create_fiscal_obligations` con tres tablas protegidas por `BackendTableSecurity`. (1) `fiscal_calendar_deadlines`: catálogo oficial independiente de la empresa con modelo, ejercicio, periodo (`1T`–`4T`, `01`–`12`, `0A`), modalidad (trimestral/mensual/anual), tipo de plazo (presentación o domiciliación, por separado), inicio y fin, condición, URL, fecha «actualizado» de la página, fecha de consulta, huella SHA-256, versión de catálogo, estado `published`/`superseded` y vigencia; índice único parcial sobre los publicados. Una corrección crea un registro nuevo y marca el anterior como sustituido (`valid_to`, `superseded_by_id`); nada se sobrescribe ni se borra. (2) `fiscal_obligations`: empresa, modelo, ejercicio, periodo, modalidad, plazo de presentación enlazado (nulo si no hay fecha verificada), aplicabilidad (`pending_census`/`applicable`/`not_applicable`), versión de censo, estado, autoría y motivo; identidad única empresa + modelo + ejercicio + periodo. (3) `fiscal_obligation_events`: auditoría de solo añadido (el modelo impide modificar o borrar eventos; la FK impide borrar obligaciones con eventos).

`AeatCalendar2026` transcribe 100 plazos, cada uno con su URL; `fiscal:calendar-load {año}` los carga de forma idempotente. `FiscalObligationRegistry` es el alta explícita, solo para administradores con `manage-tax`, con motivo obligatorio; bloquea la fila de la empresa, rechaza duplicados y la mezcla de modalidades en el mismo modelo y ejercicio, y registra un evento `created` con la huella del plazo. La aplicabilidad solo se decide con una respuesta explícita de un censo revisado y vigente; hoy el censo solo cubre el 303. Un censo en borrador, desactualizado o inexistente deja `pending_census`, y una modalidad que contradiga el censo revisado se rechaza. 111, 115, 390, 190 y 200 quedan siempre «pendiente de censo». `FiscalObligationCalendar` (solo lectura, `manage-tax`) devuelve, por modelo y periodo, presentación y domiciliación, o `null` si la fuente no las muestra. Para un año sin calendario publicado devuelve `available=false` con `not_published_by_aeat`. Siempre devuelve `ready=false`, `cash_events=[]`, `treasury_link=not_connected` y `cash_event=null` por entrada. No se conecta con `FinancialForecastItem`, `TaxReturn` ni pagos. No se generan obligaciones automáticamente. Textos de validación ES/EN añadidos.

**Fuentes (AEAT, consultadas el 03/12/2026):** [plazos de presentación y domiciliación 2026](https://sede.agenciatributaria.gob.es/Sede/ayuda/calendario-contribuyente/calendario-contribuyente-2026/plazos-presentacion-autoliquidaciones-domiciliacion-bancaria.html), actualizada el 07/10/2026: 303, 111 y 115 trimestrales (4T 2025–3T 2026) y mensuales (12/2025–11/2026), y 200 del ejercicio 2025 (domiciliación 1–22/07, presentación 1–27/07) con la condición `tax_period_matches_calendar_year`, por lo que no se enlaza a ninguna obligación hasta acreditar ese hecho de la empresa. [«Hasta el 30 de enero»](https://sede.agenciatributaria.gob.es/Sede/ayuda/calendario-contribuyente/calendario-contribuyente-2026/calendario-anual/enero/hasta-30-enero.html), actualizada el 28/01/2026: 390 del ejercicio 2025, solo fecha final. [«Hasta el 1 de febrero de 2027»](https://sede.agenciatributaria.gob.es/Sede/ayuda/contenidos-lectura-facil/calendario-contribuyente-2026-simplificado-personas-fisicas/calendario-anual/febrero-2027/hasta-1-febrero-2027.html), calendario 2026 simplificado, actualizada el 16/12/2025: 303 4T 2026, solo fecha final y sin domiciliación. La [portada del calendario](https://sede.agenciatributaria.gob.es/Sede/calendario-contribuyente.html) solo ofrece 2026, así que **2027 = no disponible**. Ninguna página leída muestra el 190; tampoco 111/115 del 4T 2026, los mensuales de 12/2026 ni el 390/190 del ejercicio 2026: quedan no disponibles. Las fechas se transcribieron de las páginas citadas mediante extracción automatizada; conviene una segunda revisión humana fecha a fecha antes de usarlas como referencia operativa.

**Pruebas:**
- SQLite, `FiscalObligationCalendarTest` (nuevo): 9 pruebas, 56 aserciones. Cubren carga idempotente; 2027 no disponible; fechas, fuentes y ausencias; corrección que sustituye sin reescribir la obligación enlazada; alta sin censo y auditada una vez; eventos inmutables; unicidad y modalidad; sin enlace cuando no hay fecha verificada; censo revisado (sí/no/contradicción) frente a borrador o identidad cambiada; permisos 403; ninguna previsión ni declaración creada.
- Suites fiscales relacionadas, junto con la nueva: `FiscalDeductionPeriodTest`, `ExpenseFiscalReviewTest`, `PurchaseFiscalReviewTest`, `Model303PreviewTest` (unidad y feature), `TaxTest`, `VatSettlementWorkflowTest` y `CompanyCensusTest`: 86 pruebas y 1.187 aserciones aprobadas.
- PostgreSQL aislado `arevantes_deploy01_fiscal_concurrency_test`: `FiscalConcurrencyTest` completo, 11 pruebas y 86 aserciones aprobadas. Incluye la nueva carrera de alta simultánea (ambos workers bloqueados; resultado: una obligación, un evento y un rechazo por `period`). `BackendTableSecurityTest`, ampliado con las tres tablas: 1 prueba, 111 aserciones aprobadas.
- Pint en los ficheros tocados, `npm run types:check`, JSON de idiomas y `git diff --check`: correctos.
- Prettier e `i18n:check` siguen con avisos previos (39 ficheros de `resources/` y 100 cadenas ausentes) en ficheros no tocados; ninguna cadena nueva figura entre ellas.

**Incidencia durante el trabajo:** al añadir las traducciones, una reescritura completa de `lang/es.json` y `lang/en.json` eliminó tres claves duplicadas que estaban en HEAD («Review reason» ×2 y «The approved scenario failed its integrity check.») y cambió el valor visible de «Review reason» en ES. Se restauraron línea a línea comparando con HEAD. Riesgo residual: si había duplicados añadidos solo en cambios locales sin commit, no son detectables.

**Límites y pendientes:** sin interfaz, ruta ni controlador (no se ha proporcionado diseño). La aplicabilidad de 111, 115, 390, 190 y 200, y la condición de periodo natural del 200, dependen de ampliar el censo. Falta cargar el calendario 2027 cuando la AEAT lo publique, y el 190 y los plazos que no aparecen en las páginas leídas cuando se verifiquen. Queda pendiente el vínculo explícito con declaración, pagos y previsiones manuales (saldos parciales, duplicados, compensación y devolución) del resto de la fila 15/12; sin fecha verificada seguirá sin haber evento de caja. Solo trabajo local; sin commit, despliegue, base de negocio ni producción.

### FIN-05 / fila 15/12 — vínculo obligación–declaración–pagos–previsión manual y candidato de caja, incremento local 03/12/2026

**Decisión del usuario (03/12/2026):** incluir las previsiones manuales en este incremento, lo que levanta la restricción «no conectar todavía» del incremento anterior. Diseño aprobado: vínculos auditados, estado de liquidación de solo lectura y candidato de caja informativo, sin escribir en tesorería.

**Segunda verificación del calendario:** una segunda transcripción, independiente, de la [página de plazos y domiciliación](https://sede.agenciatributaria.gob.es/Sede/ayuda/calendario-contribuyente/calendario-contribuyente-2026/plazos-presentacion-autoliquidaciones-domiciliacion-bancaria.html) (actualizada el 07/10/2026) coincide con las 98 fechas de 303, 111, 115 y 200 del catálogo `aeat-calendar-2026-v1`: 0 discrepancias. Las otras 2 entradas (390 del ejercicio 2025 y 303 del 4T 2026) solo tienen una lectura. La portada del calendario AEAT sigue ofreciendo solo 2026. La revisión humana fecha a fecha sigue recomendada.

**Implementado:**
- Migración `2026_12_04_100000_create_fiscal_obligation_links` y modelo `FiscalObligationLink`. Un vínculo apunta a una declaración (`tax_return`) o a una previsión manual (`forecast_item`) y nunca se borra: la única transición permitida es `active → released`, con autor y motivo; el modelo rechaza cualquier otra modificación. Índices únicos parciales: un vínculo activo por obligación y tipo, por declaración y por previsión.
- `FiscalObligationLinks`, solo para administradores con `manage-tax`; las previsiones exigen además `manage-treasury`. Requiere motivo y una obligación abierta. Bloquea la obligación y después el registro destino, y deja eventos `linked`/`unlinked` con una instantánea del destino.
  - Una declaración solo se acepta si es un 303 trimestral de IVA del mismo ejercicio y trimestre. Para el 303 mensual y para 111, 115, 390, 190 y 200 el estado es `link_unavailable`, porque `TaxReturn` solo registra IVA trimestral.
  - Una previsión solo se acepta si está `planned`, no es recurrente y no procede de un escenario ni de un plan de mantenimiento.
- `FiscalObligationSettlement`, de solo lectura, con importes en BigDecimal. Estados de la declaración: `no_declaration`, `not_filed`, `evidence_pending` (misma regla de justificante que `FiscalWorkspace::hasEvidence`), `payable`, `partially_paid`, `paid`, `compensate`, `refund_requested`, `refunded`, `zero_result` e `inconsistent`. Avisa con `payments_mismatch` si `paid_amount` no coincide con la suma de `TaxReturnPayment`.
- **Candidato de caja (salida):** solo cuando se cumplen a la vez aplicabilidad `applicable` según el censo revisado, plazo de presentación publicado sin condición, declaración presentada con justificante y saldo a pagar mayor que cero. Fecha: fin del plazo de presentación vigente. En cualquier otro caso es `null` y se indica el motivo (`applicability_*`, `no_verified_deadline`, `declaration_not_filed_with_evidence`, `compensation_without_cash`, `refund_without_official_date` o `nothing_outstanding`).
- **Previsión enlazada:** se informa sin modificarla, con avisos `possible_double_count`, `forecast_amount_differs`, `forecast_date_differs`, `forecast_direction_differs`, `forecast_without_outstanding_amount` y `deadline_superseded`.
- `FiscalObligationCalendar` incorpora el estado de liquidación por obligación, cada `cash_event` y la lista `cash_events`, con `treasury_link=read_only` y `ready=false`.
- No se crean, modifican ni borran declaraciones, pagos, asientos ni previsiones.
- Textos ES/EN añadidos por inserción de líneas, sin reescribir los ficheros.

**Pruebas:**
- `FiscalObligationSettlementTest` (nuevo): 5 pruebas y 44 aserciones. Cubre la correspondencia modelo y periodo, la unicidad por ambos lados, liberar y volver a enlazar, la inmutabilidad, los permisos, todos los estados (parcial, discrepancia de pagos, compensación, devolución, cero e incoherente), las condiciones del candidato de caja, el doble cómputo y que la previsión y la declaración quedan intactas.
- Suites fiscales relacionadas (las dos nuevas, `FiscalTreasuryPlanningTest`, `FiscalDeductionPeriodTest`, `ExpenseFiscalReviewTest`, `PurchaseFiscalReviewTest`, `Model303PreviewTest` unidad y feature, `TaxTest`, `VatSettlementWorkflowTest` y `CompanyCensusTest`): 93 pruebas y 1.254 aserciones aprobadas.
- PostgreSQL aislado `arevantes_deploy01_fiscal_concurrency_test`: `FiscalConcurrencyTest` completo, 12 pruebas y 95 aserciones. Incluye la nueva carrera de enlace concurrente, cuyo resultado es un vínculo activo, un evento y un rechazo `target`. `BackendTableSecurityTest`, con la nueva tabla: 1 prueba y 121 aserciones.
- Pint, `types:check`, JSON de idiomas y `git diff --check`: correctos.
- Prettier e `i18n:check` mantienen los mismos avisos previos (39 ficheros y 100 cadenas), ninguno en ficheros o textos de este trabajo.

**Límites y pendientes:**
- La domiciliación acreditada para un saldo pendiente no está modelada, así que el candidato usa el fin del plazo de presentación. Un pago domiciliado ya registrado reduce el pendiente.
- Las devoluciones no tienen fecha de caja.
- No hay declaraciones en el ERP para 303 mensual, 111, 115, 390, 190 ni 200 (`CorporateTaxReturn` no se ha enlazado), así que sus obligaciones no pueden pasar de «sin declaración enlazable».
- Sin interfaz ni ruta, porque no hay diseño proporcionado.
- La vista de tesorería existente (`FiscalTreasuryPlanning`) no consume todavía los candidatos. Integrarla, y decidir cómo se excluye la previsión manual duplicada en los totales, requiere diseño y decisión.
- Solo trabajo local; sin commit, despliegue, base de negocio ni producción.

### FIN-05 / fila 15/12 — candidatos fiscales en la previsión de tesorería sin doble cómputo, incremento local 03/12/2026

**Decisión del usuario (03/12/2026):** los candidatos de caja fiscales entran en los totales de la previsión a 90 días y en las alertas. En pantalla solo se añaden los datos para el panel y una línea de texto; las columnas y el detalle esperan a un diseño proporcionado (criterio de `AGENTS.md`).

**Implementado:**
- **`FiscalCashEvents`, fuente única de solo lectura.** Solo funciona con un único `CompanyProfile`. Recorre las obligaciones abiertas con declaración enlazada y devuelve sus candidatos de `FiscalObligationSettlement`, cada uno con la previsión manual planificada a la que sustituye.
- **`TreasuryForecast`.** Solo para el año en curso, añade cada candidato cuya fecha cae dentro del horizonte (13 semanas):
  - Lo añade como salida `fiscal_obligation`, con su importe completo en todos los escenarios, etiqueta «Modelo 303 1T 2026» y enlace a `/fiscal/declaraciones/303/{id}`.
  - Un plazo vencido con saldo pendiente se mueve a hoy, como el resto de vencimientos, con la etiqueta «(vencido)».
  - La previsión manual enlazada se excluye del cálculo solo si su candidato entra en el horizonte. Si el candidato queda fuera, o no existe (censo pendiente, no presentada, compensación, devolución, pagada), la previsión manual sigue contando.
  - Las previsiones no enlazadas no se tocan y no se infiere si son impuestos.
  - El resultado expone `fiscal = {available, events, replacedForecastItems}`.
  - `FinancialAlertService` usa el mismo `build`, sin lógica propia.
- **`FiscalTreasuryPlanning`.** Contrato aditivo `obligation` por fila de declaración: estado de liquidación, candidato, bloqueos, avisos, modelo, periodo, ejercicio y aplicabilidad.
- **`FinanceWorkspaceController`.** Añade `fiscalPlanning.replacedForecasts` y `fiscalPlanning.fiscalEvents`, tomados del mismo `build` que pinta la previsión.
- **Interfaz.**
  - Se sustituye el párrafo del panel «Planificación fiscal · IVA registrado», que afirmaba que la previsión no incluía declaraciones. El nuevo indica cuántos pagos de IVA incluye, con qué condiciones y cuántas previsiones manuales enlazadas se sustituyen.
  - El tipo TS y la etiqueta de origen «Fiscal obligation» en `finance/index.tsx` evitan un origen sin etiqueta.
  - Textos ES/EN «Modelo :model :period :year» y «:label (vencido)».
- No se escribe en previsiones, pagos, declaraciones ni asientos.

**Pruebas:**
- `FiscalTreasuryForecastTest` (nuevo): 5 pruebas, 41 aserciones. Cubre:
  - el candidato una sola vez y con el mismo importe en los escenarios probable y conservador y en el contrato numérico heredado;
  - la exclusión solo de la previsión enlazada y que la no enlazada sigue contando;
  - la previsión manual cuenta sin candidato o con el saldo pagado;
  - el vencido se mueve a hoy con su etiqueta;
  - un candidato fuera del horizonte no sustituye nada;
  - otro año o varias empresas no reciben eventos;
  - los datos de `/finance?area=forecasts` coinciden con el cálculo;
  - ninguna previsión ni pago se modifica.
- Suites de finanzas y fiscales (`FiscalTreasuryPlanningTest`, `FinanceTest`, `FinanceRedesignTest`, `FinanceMobileTest`, obligaciones, liquidación, deducción, revisiones de gastos y compras, 303, `TaxTest`, `VatSettlementWorkflowTest` y `CompanyCensusTest`): 138 pruebas y 2.146 aserciones aprobadas.
- Otros consumidores de la previsión y `ActionCenterTest`: 48 pruebas, 41 aprobadas y 7 omitidas por requerir PostgreSQL, con 838 aserciones.
- PostgreSQL aislado: `FiscalConcurrencyTest` completo, 12 pruebas y 95 aserciones. Este incremento no añade bloqueos.
- Pint, `types:check`, Prettier de los ficheros tocados, JSON de idiomas y `git diff --check`: correctos.
- `format:check` e `i18n:check` mantienen los avisos previos (39 ficheros y 100 cadenas).

**Incidencia controlada:**
- `prettier --write` se ejecutó sobre `finance/index.tsx` y `finance/workspace.tsx`. Ninguno figuraba en los avisos previos de Prettier, así que solo se formateó el código nuevo.
- Para `index.tsx`, que tenía muchos cambios locales sin commit, se comprobó que la versión de la rama `feature/finance-mobile-05` (`1f60621`), más las dos líneas nuevas, coincide byte a byte con el resultado. Se restauró con exactamente esas dos líneas añadidas.

**Límites y pendientes:**
- La previsión solo incluye el 303 trimestral (único con declaración en el ERP) y solo para el año en curso.
- La domiciliación pendiente no se modela; la fecha es el fin del plazo de presentación.
- Las devoluciones siguen sin fecha de cobro.
- Sin columnas nuevas en pantalla hasta recibir diseño.
- Revisión visual no realizada.
- Solo trabajo local; sin commit, despliegue, base de negocio ni producción.

> Sección original: UNI-FR — fase 3 (implementación), 03/12/2026

## Secuencia fiscal confirmada por el usuario — 303 → 390 → 347, 03/12/2026

**Decisión del usuario (03/12/2026), que prevalece sobre la cartera del 28/11 en este punto:** el modelo **347** es una obligación que también hay que cubrir. Se **añade** a la cartera autorizada (303, 390, 111, 190, 115, 200 y 347). La fila 18/12 («390 y después 347») se mantiene.

**Orden de trabajo:**
1. **303.** Terminar el ejercicio en curso (2026) y las adaptaciones específicas de los ejercicios anteriores **2025** y **2024**, cada uno con sus instrucciones y diseños oficiales por periodo. Un ejercicio no hereda reglas ni casillas de otro.
2. **390** de cada ejercicio (2024, 2025 y 2026), conciliado con los 303 y los libros del mismo ejercicio.
3. **347** de cada ejercicio, una vez terminados los 390.

Las retenciones (111 → 190), el 115 y el 200 siguen en la cartera, después de esta secuencia salvo nueva indicación. Se mantienen los criterios de siempre: fuentes AEAT/BOE por ejercicio y periodo, no inventar datos, distinguir «no disponible» de cero, `ready=false` mientras falte evidencia y no reescribir históricos.

> Sección original: UNI-FR — fase 3 (implementación), 03/12/2026

## FIN-03.303 — diseños oficiales por ejercicio y trimestre 2024, 2025 y 2026, incremento local 03/12/2026

**Contexto:** primer incremento de la secuencia confirmada (303 del ejercicio en curso y adaptaciones de 2025 y 2024). Hasta ahora el motor solo admitía 2026, y un documento al 0 % aparecía como «tipo fuera de alcance».

**Fuentes oficiales (AEAT, consultadas el 03/12/2026):**
- **2024**, tres diseños por periodo:
  - [01–08, 1T y 2T](https://sede.agenciatributaria.gob.es/Sede/todas-gestiones/impuestos-tasas/iva/modelo-303-iva-autoliquidacion_/instrucciones.html): 0 % en 150–152, 4 % en 01–03, 5 % en 153–155, 10 % en 04–06 y 21 % en 07–09.
  - [09–12 y 3T](https://sede.agenciatributaria.gob.es/Sede/todas-gestiones/impuestos-tasas/iva/modelo-303-iva-autoliquidacion_/instrucciones/instrucciones-09-12-3t-4t-2024.html): para 09/3T, 5 % en 153–155, y las casillas 165–167 «no pueden tener contenido».
  - [4T](https://sede.agenciatributaria.gob.es/Sede/todas-gestiones/impuestos-tasas/iva/modelo-303-iva-autoliquidacion_/instrucciones/instrucciones-4t-2024.html): 7,5 % en 153–155 y 2 % en 165–167.
  - En los tres, las modificaciones (14–15) no se desglosan por tipos, y las adquisiciones a tipo cero o exentas no se incluyen en el IVA deducible.
- **2025:** [página de instrucciones](https://sede.agenciatributaria.gob.es/Sede/todas-gestiones/impuestos-tasas/iva/modelo-303-iva-autoliquidacion_/instrucciones-2025.html) y su PDF (`Inst_mod_303_2025.pdf`, 34 páginas, leído localmente): 0 % en 150–152, 4 %, 10 % y 21 % en 01–09, y modificaciones en 14–15. Las casillas 153–155 y 165–167 figuran en la cabecera sin ningún tipo asignado, por lo que no se usan. Las reglas de deducción (28–41) coinciden en lo usado.
- **2026:** se mantienen las fuentes 1T y 2T–4T. Ambas páginas tienen las casillas 150–152 al 0 %.

**Implementado:**
- `Model303Design` registra cada diseño oficial con versión y fuente: `303-2024-1T-2T-v1`, `303-2024-3T-v1`, `303-2024-4T-v1`, `303-2025-v1`, `303-2026-1T-v2` y `303-2026-2T-4T-v6`. Las dos versiones de 2026 se incrementan porque el contrato de salida añade `zero_rate`; no se reescriben instantáneas guardadas (`vat-settlement-v1`).
- `Model303Preview` usa el diseño del ejercicio y trimestre consultados.
  - Mantiene 4 %, 10 %, 21 % y modificaciones en las posiciones 0–3 y añade detrás los tipos propios del periodo.
  - Un tipo que no pertenece al diseño del periodo queda pendiente con `rate_not_supported` y no se fuerza en otra casilla. Ejemplos: 5 % en el 4T 2024; 5 %, 7,5 % o 2 % en 2025 o 2026.
  - El 0 % nunca se calcula, porque el ERP no distingue una operación a tipo cero de una exenta. El documento queda pendiente con `zero_rate_unverified`, y `zero_rate` informa de las casillas 150–152 como no disponibles, con importe `null` y el número de documentos.
  - La casilla 112 solo aparece desde el 2T 2026.
- `Model303RegulatoryContext` incluye 2024 (con fuente por periodo y el cambio de tipos del 4T) y 2025. 2023 sigue sin soporte y 2027 no se calcula.
- `FiscalDeductionPeriod` admite periodos de deducción 2024–2027. Con ello se pueden clasificar recibidas de 2024 y 2025, incluido el cruce 2024→2025 y 2025→2026, siempre que el ejercicio de destino exista y esté abierto. Un ejercicio cerrado sigue bloqueando cualquier cambio.
- Etiqueta ES/EN del nuevo diagnóstico en `tax/model303.tsx`: solo dos líneas, que cumplen Prettier. El fichero ya tenía avisos previos de formato.

**Pruebas:**
- `Model303DesignTest` (nuevo): 6 pruebas. Cubre versiones y fuentes por ejercicio y trimestre, la casilla de cada tipo de 2024 por periodo, que 2025 y 2026 no heredan tipos de 2024, el 0 % sin cálculo, la 112 solo desde el 2T 2026 y el contexto por año.
- `FiscalDeductionPeriodTest`: 3 casos más.
- Feature `Model303PreviewTest`: nueva prueba de 2024 y 2025 por trimestre, sin crear declaraciones ni asientos.
- `ExpenseFiscalReviewTest`: nueva prueba de gasto de 2025 deducido en 2025 con la versión `303-2025-v1`, factura de diciembre de 2025 deducida en el 1T 2026 y diferida en el 4T 2025, y ejercicio 2025 cerrado que bloquea cambios.
- Unitarias: 29 pruebas y 172 aserciones.
- Suites fiscales y de tesorería relacionadas: 123 pruebas y 1.777 aserciones aprobadas.
- PostgreSQL aislado `FiscalConcurrencyTest`: 12 pruebas y 95 aserciones.
- Pint, `types:check`, JSON de idiomas y `git diff --check`: correctos. `i18n:check` sigue con 100 cadenas previas.

**Límites y pendientes del 303:**
- Solo periodos trimestrales: el 303 mensual no tiene declaración ni vista previa en el ERP.
- Siguen sin cálculo:
  - adquisiciones intracomunitarias (10–11) e inversión del sujeto pasivo (12–13);
  - recargo de equivalencia;
  - información adicional (59, 60 y 120–123);
  - resultado, compensaciones de periodos anteriores (110, 78 y 87) y regularizaciones anuales (43, 44 y 68);
  - casillas de rectificación de autoliquidaciones.
- En 2024 y 2025, los ejercicios cerrados bloquean nuevas clasificaciones. Falta decidir si el uso de esos ejercicios es conciliar con las declaraciones ya presentadas o calcular.
- `ready=false` siempre; sin presentación ni pago.

> Sección original: UNI-FR — publicación en producción, 03/12/2026

## FIN-03.303 — histórico de 303 presentados y conciliación por casilla, incremento local 03/12/2026

**Decisión del usuario (03/12/2026):** 2024 y 2025 se usan para guardar en el ERP el histórico de presentaciones y comprobar que cuadra, no para recalcular. No se reabren ejercicios ni se tocan libros. Diseño aprobado antes de crear la migración.

**Hecho:**
- Tabla `filed_tax_declarations` (migración `2026_12_05_100000`), con RLS mediante `BackendTableSecurity`, en la que solo se añaden registros: el modelo lanza `LogicException` al actualizar o borrar. Cada registro guarda:
  - empresa, modelo, ejercicio, trimestre y tipo de presentación;
  - enlace a la presentación que corrige;
  - número de justificante (único por modelo), CSV y fecha de presentación;
  - versión y fuente del diseño;
  - casillas declaradas;
  - PDF del justificante con su SHA-256;
  - autor y motivo.
- Índices de integridad:
  - un índice parcial impide más de una original por periodo;
  - `corrects_filing_id` es único, de modo que cada presentación se corrige una sola vez y la cadena del periodo es lineal.
- No se usa `tax_returns`, porque una declaración «presentada» ahí bloquea asientos y correcciones del periodo y entra en tesorería.
- `Model303Design::filingKinds()` y `declaredBoxes()` definen lo que se acepta en cada versión:
  - **Tipos de presentación:**
    - 1T–2T 2024: original y complementaria.
    - 3T–4T 2024: original, complementaria y autoliquidación rectificativa.
    - 2025 y 2026: original y rectificativa.
    - Ninguna versión citada describe la «sustitutiva», así que no existe.
  - **Casillas siempre aceptadas:**
    - base y cuota de cada tipo del diseño, más 14 y 15;
    - 150 y 152;
    - 28–31;
    - 46, 64, 66, 69, 71, 77, 78, 87 y 110.
  - **Casillas solo en determinadas presentaciones:**
    - 70 y 109, solo en correcciones;
    - 108 y 111, solo en rectificativas;
    - 112, solo de 2T a 4T de 2026.
  - **Casillas no aceptadas:**
    - las casillas de tipo (02, 05, 08, 151…), porque las fija el diseño;
    - 27 y 45, porque ninguna de las instrucciones citadas las describe.
- `FiledDeclarationRegistry::record()`:
  - exige ser admin con `manage-tax`, justificante, CSV y motivo;
  - la fecha debe ser posterior al fin del periodo y no futura;
  - comprueba que el PDF lo es por sus bytes (`%PDF-`) y que no supera 10 MB;
  - una casilla vacía no se guarda: queda «no informada», nunca cero;
  - los importes se guardan con BigDecimal y dos decimales;
  - una corrección exige el justificante corregido, que debe ser la última presentación del periodo y no posterior a ella;
  - bloquea `CompanyProfile` para serializar las altas;
  - si falla la transacción, borra el PDF.
- `FiledDeclarationRegistry::current()` devuelve la última presentación de la cadena.
- `FiledDeclarationReconciliation`, de solo lectura y siempre con `ready=false`:
  - **Por casilla**, compara lo declarado con el candidato del ERP. Estados: `matches`, `differs` con la diferencia, `not_declared`, `erp_no_candidates`, `no_data` y `erp_not_calculated`. Nunca indica «coincide» si falta alguno de los dos importes.
  - **Liquidación contable del ERP:** compara su resultado con la casilla 46, porque `tax_returns` solo guarda totales.
  - **Fórmulas internas del justificante:**
    - `71 = 69 − 70 + 109` y `87 = 110 − 78`;
    - las casillas en blanco cuentan como cero y se listan en `blank_as_zero`.
  - **Integridad del PDF:** `intact`, `altered` o `missing`.
  - **Versión del diseño:** indica si la de la presentación sigue siendo la vigente.
  - **Pendientes del ERP:** emitidos, recibidos y documentos al 0 %.
- `Model303Projection`: el cálculo del 303 que hacía `TaxController::model303` se ha extraído a un servicio, sin cambiar su comportamiento, para que la conciliación lo reutilice.

**Fuentes:** las instrucciones AEAT ya citadas en `Model303Design`:
- tres páginas de 2024, una de 2025 y dos de 2026;
- texto íntegro del PDF de 2025 para las fórmulas 69/71/87 y las casillas 70, 108, 109, 110 y 111.

**Pruebas:**
- `FiledDeclarationRegistryTest`: 5 pruebas, 77 aserciones.
- `FiscalConcurrencyTest` en PostgreSQL aislado: 14 pruebas y 112 aserciones, ejecutado 3/3 veces. Incluye dos carreras nuevas: dos originales simultáneas y dos correcciones de la misma presentación.
- `BackendTableSecurityTest` en PostgreSQL: 1 prueba, 131 aserciones.
- Regresión fiscal y de tesorería, incluidas `ExpenseFiscalReviewTest`, `PurchaseFiscalReviewTest`, `Model303PreviewTest` (unitaria y de integración), `TaxTest` y `VatSettlementWorkflowTest`: 111 pruebas, 1.573 aserciones.
- Pint, `git diff --check`, `npm run types:check` y JSON ES/EN correctos; 14 traducciones añadidas al final, línea a línea.

**Límites:**
- **Origen de las casillas:** para 2024 y 2026, las casillas de resultado se tomaron de las páginas AEAT. Esas páginas se leyeron truncadas, y parte de su contenido viene de un resumen. Conviene que una persona revise el catálogo de casillas de 2024 y 2026.
- **Casillas no recogidas en esta versión:**
  - 10–13;
  - recargo de equivalencia;
  - 32–41;
  - 59/60 y 120–126;
  - 65, 68, 72 y 76;
  - régimen simplificado.

  Si un justificante las trae, de momento no se pueden registrar.
- **Alcance:** no se lee el PDF automáticamente y no se cubre el 303 mensual.
- **Liquidaciones del ERP con cifras:** el ERP no guarda el detalle de su liquidación por casillas, solo totales.
- **Sin pantalla:** no hay ruta ni interfaz hasta que exista un diseño proporcionado.
- **Sin ejecución sobre datos reales:** no se ha usado con datos reales ni con la base «arevantes».

**Pendiente:**
- pantalla de alta y consulta del histórico, cuando haya diseño;
- ampliar el catálogo de casillas con revisión humana;
- 303 mensual;
- casillas 10–13, recargo y regularizaciones;
- después, el 390 de cada año y luego el 347.

> Sección original: UI-AUDIT — revisión visual de modo claro y oscuro, incremento local 03/12/2026

## FIN-03.303 — 303 mensual (fase 1, sin migraciones), incremento local 03/12/2026

**Decisión del usuario (03/12/2026):** la empresa ha presentado siempre el 303 trimestral. Solo se hace la fase 1, sin migraciones. La fase 2 queda en cartera.

**Hecho:**
- **`Model303Design::quarterForMonth()`, `designQuarter()` y `forPeriod()`:** cada mes usa la versión que la AEAT le aplica.
  - 2024:
    - meses 01–08: «Instrucciones para 01 a 08, 1T y 2T de 2024», con el 5 %;
    - mes 09: «09 a 12 y 3T», donde el 5 % figura como «Para 09/3T»;
    - meses 10–12: «4T», donde el 2 % y el 7,5 % figuran como «Para 10 a 12/4T».
  - 2025: una sola versión para todos los meses.
  - 2026: mes 01 con «01-1T»; meses 02–12 con «02 a 12 y 2T a 4T», que incluye la casilla 112.
  - Los tipos de presentación y las casillas aceptadas siguen la versión del mes. Por ejemplo, la rectificativa solo existe desde 09/2024.
- **`VatReport::make($year, null, $month)`:** genera el informe de un mes concreto.
  - Los informes trimestrales conservan exactamente su forma anterior, sin clave `month`, porque de ella dependen las huellas de las liquidaciones ya guardadas.
  - No admite pedir a la vez trimestre y mes.
- **`Model303Preview` y `Model303Projection::month()`:**
  - calculan el 303 mensual de las facturas emitidas;
  - las recibidas quedan pendientes con `deduction_month_unavailable`, porque las revisiones guardan un trimestre de deducción y no se reparte entre meses;
  - la llamada trimestral no ha cambiado.
- **Histórico:**
  - `FiledDeclarationRegistry` acepta los periodos 01–12 como mensuales;
  - rechaza mezclar mensual y trimestral en un mismo ejercicio;
  - rechaza la periodicidad que contradiga un censo revisado y vigente; sin censo revisado no se presupone nada.
- **Conciliación mensual:** `FiledDeclarationReconciliation::forPeriod()` admite el periodo como texto y concilia meses contra la proyección mensual. Como la liquidación del ERP es solo trimestral, para un mes devuelve `monthly_settlement_unavailable`.

**Fuentes:** las seis páginas de instrucciones del 303 de la AEAT ya citadas. Sus títulos indican los meses que cubre cada una.

**Pruebas:**
- `Model303DesignTest`: 8 pruebas, 104 aserciones.
- `FiledDeclarationRegistryTest`: 8 pruebas, 94 aserciones.
- Regresión fiscal y de tesorería, incluidas las cinco suites de referencia: 116 pruebas, 1.628 aserciones.
- `FiscalConcurrencyTest` en PostgreSQL aislado: 14 pruebas y 112 aserciones, ejecutado 3/3 veces.
- Pint, `git diff --check`, JSON ES/EN y `npm run types:check` correctos.
- Traducciones: se renombró la clave que yo había añadido («…fiscal year and period») y se añadió una nueva.

**Límites:**
- **Lectura incompleta de las fuentes:**
  - el inicio de la casilla 112 en el mes 02/2026 se deduce del alcance de la versión «02 a 12»;
  - el número 112 sale de la parte resumida de la lectura;
  - quién está obligado a presentar mensualmente (art. 71.3 RIVA, apartado 5º añadido desde 2025) no se ha verificado en el texto literal.
- **Sin pantalla ni ruta mensual.**

**Pendiente (fase 2, solo si la empresa pasara a mensual):**
- mes de deducción en las clasificaciones de gastos y compras;
- liquidación mensual en el ERP, con sus bloqueos de periodo y su tesorería.

> Sección original: UI-AUDIT — revisión visual de modo claro y oscuro, incremento local 03/12/2026

## FIN-03.303 — casillas 10–13 (IVA autoliquidado) y sus deducciones, incremento local 03/12/2026

**Decisión del usuario (03/12/2026):**
- Aprobó el diseño.
- Autorizó descargar los diseños de registro oficiales del 303.
- No indicó qué operaciones de este tipo tiene la empresa.

**Fuentes:**
- Diseños de registro AEAT, descargados el 03/12/2026 en local fuera del repositorio. Están enlazados desde `sede.agenciatributaria.gob.es/Sede/ayuda/disenos-registro/` («Modelos 300-399» y «Ejercicios anteriores»):

  | Fichero | Aplicación | Actualizado | SHA-256 |
  |---|---|---|---|
  | `DR303e24.xlsx` | hasta 08/2T de 2024 | 01/04/24 | `8b1f74b5…` |
  | `DR303e24v200.xlsx` | desde 09/3T de 2024 | 29/11/24 | `2095dd63…` |
  | `DR303e25.xlsx` | 2025 | 04/12/2025 | `6c3d7eeb…` |
  | `DR303e26v101.xlsx` | 2026 | 28/01/26 | `0be8b156…` |

- **Casillas 10–13 y 28–41:** las cuatro versiones las describen de forma idéntica.
  - Devengado:
    - 10/11: «Adquisiciones intracomunitarias de bienes y servicios».
    - 12/13: «Otras operaciones con inversión del sujeto pasivo (excepto adq. intracom)».
  - Deducible:
    - 28–31: «operaciones interiores», corrientes o con bienes de inversión.
    - 32–35: «importaciones».
    - 36/37: «En adquisiciones intracomunitarias de bienes y servicios corrientes».
    - 38/39: «En adquisiciones intracomunitarias de bienes de inversión».
    - 40/41: «Rectificación de deducciones».
  - Totales: 27 «Total cuota devengada» y 45 «Total a deducir».
- **Instrucciones (2024, 2025 y 2026):** las casillas 12–13 corresponden al art. 84.Uno.2.º y 4.º LIVA, para operaciones distintas de las de 10–11.
- **Casilla 71 en 2026:** el diseño 2026 la define como `[69] − [70] + [109] − [112]`.

**Hecho:**
- **Tabla de revisiones:** `self_assessed_vat_reviews` (migración `2026_12_06_100000`), con RLS. Solo admite añadir registros: el modelo lanza `LogicException` al actualizar o borrar. Es vigente la última revisión mientras la huella de la evidencia del gasto no cambie.
- **`SelfAssessedVat::review()`:**
  - **Gastos admitidos:** con régimen `intra_community` o `reverse_charge`, en EUR, con base positiva y sin IVA repercutido.
  - **Tipos de operación:**
    - intracomunitaria de bienes;
    - intracomunitaria de servicios;
    - inversión del sujeto pasivo nacional, con proveedor español y fundamento legal;
    - servicios de proveedor de fuera de la UE.
  - **NIF-IVA:** obligatorio en las intracomunitarias, con el prefijo del Estado miembro del proveedor (Grecia, `EL`).
  - **Mención en la factura:** debe confirmarse.
  - **Tipo de IVA:** lo elige el revisor y debe existir en el diseño del periodo de devengo.
  - **Cuota:** base × tipo, redondeada a dos decimales (BigDecimal, redondeo al alza en la mitad).
  - **Parte deducible:** explícita, entre cero y la cuota.
  - **Periodos:** devengo y deducción explícitos; la deducción nunca es anterior al devengo.
  - **Bloqueos:**
    - fila del gasto y, en orden ascendente, todos los ejercicios afectados, incluidos los periodos de la revisión anterior;
    - ejercicios abiertos;
    - periodos contables y periodos de deducción no protegidos;
    - ninguna liquidación preparada o presentada que cubra la fecha del gasto.
  - **Token de revisión optimista:** combina la huella de la evidencia con la última revisión.
  - **Permisos:** admin con `manage-tax`.
- **Casillas de deducción:**
  - intracomunitarias: 36/37, o 38/39 si son bienes de inversión (no se admite para servicios);
  - inversión del sujeto pasivo nacional y servicios de fuera de la UE: 28/29 o 30/31. La asignación a operaciones interiores se hace por exclusión, según las descripciones del diseño de registro.
- **`Model303Preview`:**
  - Nueva clave `self_assessed`: casillas devengadas 10–13 en el trimestre de devengo y deducciones 28–31 y 36–39 en el de deducción.
  - Las bases no se prorratean.
  - Los gastos con revisión vigente salen de los recibidos pendientes; sin revisión, siguen pendientes y nunca se calculan como cero.
  - En mensual, la clave vale `unavailable` porque las revisiones guardan trimestres.
  - Los grupos existentes no cambian, así que la conciliación con libros y las pantallas actuales quedan igual.
  - `Model303Preview::boxes()` combina todas las casillas calculadas.
- **`Model303Projection`:** pasa las revisiones del trimestre.
- **`FiledDeclarationReconciliation`:**
  - usa `boxes()`, así que concilia también 10–13, 28–31 y 36–39;
  - aplica la fórmula de la casilla 71 que corresponde al diseño.
- **Histórico (`Model303Design::LAYOUT_BOXES`):** acepta además 10–13, 27, 32–41 y 45. El ERP no calcula 27, 32–35, 40–41 ni 45.

**Pruebas:**
- `SelfAssessedVatTest`: 5 pruebas, 55 aserciones. Cubren:
  - intracomunitaria en 10/11 y 36/37;
  - inversión del sujeto pasivo nacional (inversión, deducida en 4T) y servicio de EE. UU. en 12/13 y 28–31;
  - validaciones, permisos y deducción cero;
  - revisiones que solo se añaden y que dejan de ser vigentes cuando cambia el gasto;
  - liquidación presentada y ejercicio cerrado;
  - mensual no disponible y conciliación de un 303 presentado.
- `FiscalConcurrencyTest` en PostgreSQL aislado: 15 pruebas y 119 aserciones, ejecutado 3/3 veces. Incluye la carrera nueva de dos revisiones con el mismo token.
- `BackendTableSecurityTest` en PostgreSQL: 1 prueba, 141 aserciones.
- Regresión fiscal y de tesorería, incluidas las cinco suites de referencia: 121 pruebas, 1.690 aserciones.
- Pint, `git diff --check`, `npm run types:check` y JSON ES/EN correctos; 16 traducciones añadidas al final.

**Límites:**
- **Compras:** solo cubre gastos. Las compras (`purchase_documents`) no tienen régimen fiscal y su revisión exige proveedor español.
- **Importaciones (32–35):** no se calculan, porque requieren el DUA.
- **Fuera de alcance:**
  - base en divisa (art. 79.Once LIVA);
  - prorrata;
  - Irlanda del Norte (XI);
  - validación VIES del NIF-IVA.
- **Devengo y tipo:** las reglas de devengo de los arts. 75 y 76 LIVA no se validan; el periodo y el tipo son responsabilidad del revisor.
- **Información adicional:** las casillas 59/60 y 120–126 no se derivan.
- **Sin pantalla:** no hay ruta ni interfaz hasta que exista un diseño. La clave `self_assessed` aún no se muestra en la pantalla del 303.
- **Sin datos reales:** no se ha probado con datos reales.

**Pendiente:**
- pantalla de revisión;
- extender a compras cuando tengan régimen fiscal;
- importaciones, recargo y regularizaciones (43, 44, 68);
- después, el 390 y el 347.

> Sección original: UI-AUDIT — revisión visual de modo claro y oscuro, incremento local 03/12/2026

## FIN-03.303 — importaciones (32–35) y casillas condicionadas por el censo (44, 65, 66, 68), incremento local 04/12/2026

- **Estado:** implantado en local, sin commit ni publicación. Diseño aprobado por el usuario el 04/12/2026. `ready=false` en todo momento.
- **Fuentes:**
  - Diseños de registro DR303e24, DR303e24v200, DR303e25 y DR303e26v101 (los mismos hashes que en la entrada de las casillas 10–13). En los cuatro, las casillas 32–33 («Importaciones de bienes corrientes»), 34–35 («de bienes de inversión»), 44, 64, 65, 66 y 68 tienen el mismo texto.
  - Las fórmulas son «Suma de resultados ([46]+[58]+[76]) [64]» y «Resultado de la autoliquidación ([66]+[77]−[78]+[68]+[108]) [69]». DR303e24 no incluye 108.
  - Instrucciones del modelo 303 (2025):
    - la casilla 65 es el 100 % para quien no tributa conjuntamente al Estado y a las haciendas forales;
    - la 66 coincide con la 64 salvo en esa tributación conjunta;
    - la 68 queda reservada a esa tributación.
  - LIVA, arts. 97.Uno.3.º y 99 (deducción del IVA a la importación con el DUA).

**Implantado:**
- **Migración `2026_12_07_100000_create_import_vat_reviews`:**
  - tabla de solo inserción, con RLS mediante `BackendTableSecurity::restrict`;
  - guarda el MRN, la fecha del DUA, la base y la cuota del DUA, si es inversión, el IVA deducible, el periodo de deducción, la confirmación del DUA, la huella y la instantánea de la evidencia, el diseño, el autor, la fuente y el motivo.
- **`ImportVat`:**
  - Requisitos del gasto: solo factura con identidad completa, régimen `import` y sin IVA repercutido. La divisa del gasto no importa, porque los importes salen del DUA tal como figuran, sin recalcular.
  - **MRN:** debe ser español (`AAES` + 14 caracteres) y su año debe coincidir con la fecha del DUA, que no puede ser futura.
  - **Deducción:** el periodo no puede ser anterior al trimestre del DUA y debe tener diseño oficial; el deducible va entre 0 y la cuota.
  - **Token y bloqueos:**
    - token optimista;
    - bloqueo del gasto, luego bloqueo consultivo por MRN en PostgreSQL y luego todos los ejercicios afectados en orden ascendente;
    - ejercicio y periodo contable abiertos;
    - protección del periodo anterior y del nuevo;
    - rechazo si una liquidación preparada o presentada cubre la fecha del gasto.
  - **Un DUA solo se deduce una vez:** se rechaza el MRN que ya tiene una revisión vigente en otro gasto.
  - La revisión vigente deja de serlo si cambia la evidencia del gasto.
- **`Model303Preview` y `Model303Projection`:**
  - Nueva clave `imports`: deducciones 32/33 y 34/35 en el trimestre que fija la revisión. La base no se prorratea y con deducible cero no se deduce nada.
  - Los gastos revisados salen de los recibidos pendientes.
  - En mensual vale `unavailable` (`quarterly_reviews_only`).
  - `Model303Preview::boxes()` incluye 32–35; la casilla 77 no se produce.
- **`Model303CensusRules`** y nueva sección `census_checks` en `FiledDeclarationReconciliation`. Solo con un censo revisado y vigente del ejercicio:
  - Con territorio común: 65 = 100, 66 = 64 (`incomplete` si falta la 64) y 68 vacía o cero.
  - Con prorrata `none`: 44 vacía o cero.
  - En otro caso, `unavailable` con motivo: `census_not_reviewed`, `territory_not_common` o `prorrata_not_modelled`.
  - Nunca se escribe ni se rellena nada.
- **Fórmula interna nueva `69 = 66 + 77 − 78 + 68 + 108`:** las casillas vacías cuentan como cero y se listan en `blank_as_zero`.
- **Histórico (`Model303Design::CENSUS_BOXES`):** acepta además 44, 65 y 68. Siguen rechazadas 42, 43, 58 y 76, que no están en el catálogo, y por eso no se añade la fórmula de la 64.

**Pruebas:**
- `ImportVatTest`: 4 pruebas, 50 aserciones. Cubren:
  - 32/33 corriente y 34/35 de inversión, con deducción parcial en 4T;
  - validaciones de MRN, fecha, importes, periodo, confirmación, permisos y régimen;
  - un DUA en dos gastos y deducción cero;
  - revisiones que solo se añaden y que dejan de ser vigentes;
  - liquidación presentada y ejercicio cerrado;
  - mensual no disponible y conciliación de un 303 presentado.
- `FiledDeclarationRegistryTest`: 9 pruebas, 119 aserciones (nueva: comprobaciones censales y fórmula 69).
- `FiscalConcurrencyTest` en PostgreSQL aislado (`arevantes_deploy01_fiscal_concurrency_test`): 16 pruebas, 126 aserciones, 3/3 veces. Incluye la carrera nueva: dos gastos distintos con el mismo MRN, de la que solo uno queda registrado.
- `BackendTableSecurityTest` en PostgreSQL: 1 prueba, 151 aserciones (añade `import_vat_reviews`).
- Regresión, incluidas las cinco suites de referencia, `SelfAssessedVatTest` y `Model303DesignTest`: 77 pruebas, 1.396 aserciones. Suite unitaria: 114 pruebas, 2.481 aserciones.
- Pint, `git diff --check` y `npm run types:check` correctos; 11 traducciones ES y 13 EN añadidas al final.
- **Incidencias anteriores, no introducidas aquí:**
  - Prettier ya marcaba `lang/*.json` en HEAD.
  - `TranslationCoverageTest` falla por 36 mensajes de ficheros comerciales y de usuarios no tocados en este incremento.

**Límites:**
- **Casilla 77** (IVA a la importación liquidado por la Aduana pendiente de ingreso): fuera de alcance; depende de una opción censal no modelada.
- **Importaciones fuera de gastos:** solo cubre gastos; las compras (`purchase_documents`) no tienen régimen fiscal.
- **Comprobaciones del DUA:**
  - no se valida el dígito de control del MRN ni se consulta a la AEAT;
  - el tipo de IVA del DUA no se comprueba, porque un DUA puede mezclar tipos.
- **Tributación conjunta y prorrata:** con territorio foral o mixto, o con prorrata general o especial, las casillas 44, 65, 66 y 68 quedan «no disponible».
- **Recargo de equivalencia** (16–26, 156–158, 168–170): «no disponible». Las facturas emitidas no tienen campo de recargo y las líneas de recargo de gastos no están soportadas. Que el ERP no lo repercuta no demuestra cero si se factura fuera del ERP.
- **Casilla 43** (regularización de bienes de inversión): «no disponible»; ni la prorrata anual ni la regularización por venta están modeladas.
- **Sin pantalla** de revisión de importaciones hasta que exista un diseño, y sin datos reales.

**Pendiente:**
- pantalla de importaciones y de comprobaciones censales, cuando haya diseño;
- recargo, solo si el negocio factura a minoristas en recargo; exige cambiar la facturación;
- 43 y prorrata, si la empresa pasa a prorrata;
- 77, si se opta por diferir el IVA a la importación;
- siguiente paso de la secuencia: el 390 de 2024, 2025 y 2026; después, el 347.

**Criterio de aceptación:**
- una revisión de importación vigente aparece en 32–35 del trimestre de deducción y se concilia con el 303 presentado;
- con un censo revisado de territorio común y sin prorrata, 44, 65, 66 y 68 se comparan con lo declarado;
- sin censo revisado, nada se concluye.
