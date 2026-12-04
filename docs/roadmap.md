# Roadmap unificado de Arevantes

## Estado vigente y orden de ejecución — 05/10/2026

**Prioridad ACC-PGC.01 (05/10):** revisión solicitada frente al PGC del BOE.
Primera corrección estructural: emisores de facturas EUR conectados a maestros
de proveedores, cuentas 4000/4100 individualizadas, cuenta del gasto conservada
para sus pagos, recuperación no destructiva de maestros y diagnóstico contable.
Asientos automáticos unificados con motor validado, contador de sincronización
corregido y protección de cuentas con movimientos. Develop, no producción.
No se reescriben históricos. Auditoría y secuencia en
[revisión contable PGC](accounting-pgc-review-2026-10-05.md).
ACC-PGC.02: conciliar saldos genéricos y terceros históricos, sin reclasificación
silenciosa. ACC-PGC.03: naturaleza por línea de compra/venta y cuentas concretas
en cobros. ACC-PGC.04: inmovilizado, existencias, personal, divisas y cierre completo.
Estos requisitos alimentan el roadmap fiscal 303/390/347; no lo sustituyen ni
permiten declarar cumplimiento PGC completo antes de cerrar las puertas pendientes.
Verificación: 733 pruebas superadas, 5 omitidas, 10.863 aserciones; 61 contables
en PostgreSQL, 540 aserciones. Migración reversible comprobada y aplicada en local.
Recuperadas 5 identidades: 6 proveedores locales con ambas cuentas. Hash confirma
documentos/asientos/pagos intactos; 17 gastos históricos aún pendientes de conciliar.
Build, tipos, lint y ES/EN correctos. Limitación CRM/Arevia de la suite PostgreSQL
documentada en el informe; no forma parte del bloque contable declarado verificado.

**Incremento FIN-03.303, comparación de liquidaciones guardadas (05/10):**
en develop, pantalla del 303 con liquidación contable del mismo ejercicio/trimestre.
Cuotas guardadas frente a candidatas y saldo provisional en céntimos; este saldo
no es la casilla 71 oficial, porque no incorpora compensaciones ni otros ajustes.
Evidencia de libros guardada frente a libros actuales: documentos añadidos,
retirados y modificados, incluso identidad cambiada con importes iguales.
Sin liquidación o sin snapshot compatible no se declara equivalencia. Estados
preparado/presentado claramente protegidos; ninguna actualización automática de
snapshot, factura, asiento o liquidación. Una consulta limitada al periodo,
sin N+1 ni migraciones. `ready=false`; producción sin cambios.
Siguiente puerta: tratamiento auditado de diferencias y revisión de operaciones
emitidas; después controles de resultado/compensación y expediente fiscal nuevo.
No habilitar presentación por la mera coincidencia de totales. Continúa el orden
303 → 390 → 347, sin abandonar el resto del roadmap operativo.
Verificación final: 724 pruebas superadas, 5 omitidas, 10.820 aserciones; 36 pruebas
específicas y 435 aserciones también en PostgreSQL aislado, base temporal eliminada.
TypeScript, lint, ES/EN y formato comprobados. Referencia oficial 2026 contrastada
en el anexo fiscal. Sin cambios de datos fiscales reales.
Build correcto; mantiene los avisos de tamaño de bundles existentes. Guardas
adicionales rechazan snapshots con resúmenes incompletos o cuotas no numéricas.

**Incremento FIN-03.303, diagnóstico de conciliación (05/10):** nueva sección
«Conciliación del 303» en `/tax/models/303`, develop. Compara cuotas candidatas
con los libros por fecha de factura y saldos contables de IVA, conservando los
libros originales antes de incorporar documentos de otro periodo. Diferencias
por documento: pendiente de revisión, asignado a otro periodo, incorporado desde
otro periodo o cuota documental distinta. Acumulación por céntimos y documento;
las diferencias que se compensan entre sí siguen visibles individualmente.
Detecta discrepancias entre resumen y filas como diferencia sin explicar.
Evidencias pendientes o totales desconocidos impiden mostrar coincidencia.
Diagnóstico de solo lectura, sin consultas adicionales ni migraciones: no cambia
facturas, asientos ni liquidaciones. Coincidencia numérica no habilita presentar.
Las liquidaciones compatibles aún utilizan libros originales; no se sustituye
su cálculo por candidatos incompletos. Primera fase de la puerta de conciliación
completada; siguiente: comparación con borradores guardados y tratamiento auditado
de diferencias antes de habilitar preparación fiscal nueva. Producción sin cambios.
Suite completa: 718 superadas, 5 omitidas, 10.769 aserciones.
30 pruebas específicas, 387 aserciones también en PostgreSQL aislado; base temporal
eliminada. TypeScript, lint, ES/EN y formato comprobados. Build correcto,
con avisos existentes de tamaño de bundles; sin nuevas dependencias de UI.

**Incremento FIN-03.303, periodos explícitos también en gastos (05/10):**
en develop, revisión con referencia documental, fecha de registro, ejercicio y
trimestre de deducción. Comparte validación y protección de periodos con compras,
sin cambiar fechas, importes, pagos ni asientos de la factura. Conserva la base
documental completa y la cuota realmente deducible, incluso con deducción parcial.
Proyección preliminar v4: candidato una sola vez en el destino; asignación a otro
periodo visible en origen; evidencia obsoleta pendiente en destino. Revisiones
anteriores sin periodo explícito necesitan nueva confirmación, sin backfill.
Alcance: mismo ejercicio 2026, 2T–4T, operaciones interiores soportadas. No
presentable ni desplegado en producción. Siguiente puerta fiscal: conciliar la
proyección con libros y liquidaciones compatibles antes de preparar declaraciones;
después ampliar portes, deducción parcial de compras y ejercicios/regímenes.
Mantiene el orden integrado del 303, 390 y 347 y el resto del roadmap operativo.
Verificación: 714 pruebas superadas, 5 omitidas, 10.751 aserciones; 32 pruebas
específicas y 411 aserciones también en PostgreSQL aislado. Migración reversible
comprobada y aplicada en localhost; base temporal eliminada. TypeScript, lint,
catálogo bilingüe y formato comprobados. Build correcto; conserva los avisos
de tamaño de bundles existentes. No se modifican datos fiscales reales.

**Publicación selectiva del idioma (05/10):** español nativo desplegado en
producción por PR131, versión efectiva `v2026.10.05.2`, commit
`f5890858f81fbabc0429aac95b1f8eecd4e2f843`. Laravel Cloud confirmó
`depl-a2e82a80-ddc1-460a-81fc-b038e2266f30` con éxito; `/up` y `/login` HTTP 200,
login sin preferencias con `lang="es"`. Inglés explícito conservado. Publicación
solo del idioma: no lleva funciones/migraciones fiscales pendientes de develop.
Requisito de reconciliación main/develop completado (05/10): conflictos históricos
resueltos por bloque tras comprobar que las correcciones publicadas ya estaban
conservadas. Ninguna clave/valor de traducción publicado se pierde; código funcional
idéntico al develop probado. 710 pruebas superadas, 5 omitidas, 10.688 aserciones.
Evidencia en [registro de reconciliación](branch-reconciliation-2026-10-05.md).
La publicación fiscal sigue necesitando sus puertas funcionales y de preparación;
reconciliar Git no equivale a validar un modelo oficial ni a desplegarlo.

**Incremento FIN-03.303, periodo de deducción de compras (05/10):** revisión
auditada con fecha de registro, ejercicio y trimestre de deducción explícitos.
Sin rellenar retrospectivamente revisiones guardadas: las antiguas sin periodo
quedan pendientes de nueva confirmación. Modelo preliminar v3 distingue fecha
de factura y periodo asignado; una compra revisada puede deducirse en un trimestre
posterior compatible de 2026 (2T–4T), sin modificar sus fechas ni libros existentes.
La factura aparece una sola vez como candidata en el trimestre seleccionado y
en el de origen se muestra como asignada a otro periodo. Evidencia modificada
queda pendiente también en el destino, no desaparece silenciosamente.
Autor, motivo, referencia y cambios de periodo conservados en auditoría.
No se admite registro anterior a factura/futuro ni trimestre anterior al registro.
Protegidos origen, registro, periodo de deducción anterior y nuevo; un origen
contable cerrado o ya preparado/presentado sigue bloqueado, sin bypass para
históricos. Solo compras interiores ya admitidas; la extensión a gastos se completa
en el incremento v4 descrito arriba. Sigue no presentable; los libros y liquidación compatibles
no se recalculan con esta proyección. Pendiente
conciliar diferencias con libros/liquidaciones, asignar portes documentales,
deducción parcial de compras y otros ejercicios/regímenes. Develop, no producción.
Verificación: 710 pruebas superadas, 5 omitidas y 10.688 aserciones; 28 pruebas
específicas y 348 aserciones también en PostgreSQL aislado. Migración reversible
y aplicada en localhost; base temporal eliminada. TypeScript, lint y ES/EN correctos.

**Incremento FIN-03.303, revisión fiscal de compras y español nativo (05/10):**
la plataforma arranca en español tanto pública como autenticada, incluso con
APP_LOCALE heredado en inglés; elección explícita de inglés conservada en sesión.
Revisión desde documentos del 303 en `/tax/purchases/{purchaseDocument}/classification`:
solo administradores, clase corriente/inversión/pendiente, autor, fecha, motivo,
referencia documental y snapshot fiscal, con historial auditable. Confirmación
humana de cotejo con factura, EUR, IVA interior general sin caja, clase única,
deducción íntegra y mismo trimestre de factura. Primer alcance: facturas
registradas, proveedor ES con identidad conservada, tipos 4/10/21 y desglose
exacto, incluidas líneas libres. Portes, diferencias, deducción parcial, casos
mixtos, rectificativas y otros regímenes siguen pendientes. Revisión vigente
alimenta candidatos 28/29 o 30/31 sin recalcular céntimos ni modificar libros,
pagos o asientos. Cambios fiscales invalidan revisión; pagos y recepción de stock
no. Formularios obsoletos rechazados; cierre de ejercicio/mes o liquidación
preparada/presentada protege la revisión. Migración reversible aplicada en
localhost tras ensayos en PostgreSQL aislado. Develop; no presentación oficial
ni despliegue a producción en este corte. Próximo: periodo registral/deducción
explícito, asignación documental de portes/diferencias y deducción parcial.
Verificado: 705 pruebas superadas, 5 omitidas y 10.597 aserciones; 25 pruebas
específicas y 249 aserciones también en PostgreSQL aislado. Migración reversible;
base temporal eliminada. ES/EN, TypeScript y lint correctos. No se han clasificado
compras reales ni modificado importes o pagos automáticamente.

**Incremento FIN-03.303, diagnóstico documental de compras (05/10):** el 303
muestra en la evidencia recibida los motivos concretos de bloqueo de cada compra,
con enlace al documento: registro, identidad fiscal conservada, país, portes,
desglose y diferencias entre líneas y cabecera. Las líneas personalizadas sin
producto de inventario también se comprueban. Se usan los céntimos almacenados,
sin recalcular cuotas ni atribuir automáticamente IVA a portes o diferencias.
La estimación histórica del 21 % de portes permanece solo en el libro compatible;
no habilita deducción en las casillas oficiales. Consulta de solo lectura, sin
migraciones, cambios de facturas, pagos ni asientos. Compras siguen pendientes:
el siguiente corte es revisión fiscal persistida/auditada, clase de operación,
deducibilidad y periodo registral, antes de alimentar 28/29 o 30/31. No sustituye
la revisión humana ni acredita por sí solo el tratamiento territorial del IVA.
Disponible en develop; pendiente producción. Verificado: 697 pruebas superadas,
5 omitidas y 10.492 aserciones; 14 pruebas específicas/94 aserciones también en
PostgreSQL aislado, cuya base se eliminó al terminar. TypeScript, lint y ES/EN
correctos. La base real de localhost no necesitó migraciones ni modificaciones.

**Incremento FIN-02.C/FIN-03.303, perfil censal (05/10):** configuración anual
en `/company-fiscal/census`, accesible desde Configuración fiscal y Modelo 303.
Obligación 303, régimen, periodicidad, administración, criterio de caja propio
y recibido, prorrata, REDEME y SII con «pendiente» explícito. Versiones nuevas
en cada guardado, autor, motivo, referencia censal y snapshot de identidad;
sin sobrescribir historial ni autoasignar obligaciones. Revisar exige datos
completos, referencia y confirmación para todo el año. No consulta el censo AEAT.
Cambio de identidad o un borrador posterior invalidan el estado revisado.
Ejercicio cerrado o IVA preparado/presentado impiden nuevas versiones. El 303
muestra vigencia y alcance (general trimestral, territorio común, sin caja,
prorrata, REDEME/SII) pero sigue no presentable. Regímenes adicionales y cambios
censales dentro del ejercicio requieren tratamiento por periodos, no anual.
Verificado: 690 pruebas generales superadas, 5 omitidas y 10.458 aserciones;
22 pruebas específicas en PostgreSQL con 226 aserciones. Migración reversible
y aplicada en localhost; base aislada eliminada. TypeScript, lint y ES/EN
correctos. Pendiente producción; no se ha configurado ni revisado ningún perfil
real automáticamente. Próximo corte: compras, fechas registrales/deducción y
clasificación de operaciones adicionales del 303.

**Incremento FIN-03.303, clasificación de gastos (05/10):** formulario específico
desde los documentos del Modelo 303 en develop. Selección interior corriente /
bienes de inversión / pendiente, con confirmación explícita de territorio IVA,
ausencia de criterio de caja, clase única, deducción documental y mismo periodo
de la factura. Autor, motivo, evidencia y cambios conservados en auditoría.
Casillas candidatas 28/29 y 30/31 solo para gastos con evidencia documental
vigente y revisión válida; la base no se prorratea. Cambiar la factura invalida
la revisión; pagos por sí solos no la invalidan. No cambia facturas ni asientos.
Bloqueo por ejercicio/mes cerrado y liquidación preparada o presentada. Casos
mixtos, deducción cero, regímenes especiales, compras y periodos de deducción
posteriores siguen pendientes; no asignación automática de históricos.
Migración local aplicada tras prueba en PostgreSQL aislado. Pendiente producción.
Verificación: suite general con 682 pruebas superadas, 5 omitidas y 10.371
aserciones. Pruebas específicas de revisión y proyección también en PostgreSQL.
PostgreSQL: 15 pruebas y 158 aserciones superadas; migración reversible y base
aislada eliminada tras los ensayos. TypeScript, ES/EN y lint verificados.

**Incremento FIN-03.303 en develop (05/10):** primera pantalla propia de Modelo
303 desde IVA, de solo lectura y alineada con las casillas AEAT 2T–4T/2026.
Evidencia documental para candidatos 01–09 y rectificaciones 14/15, preservando
importes redondeados de origen. Operaciones ambiguas y todas las deducciones
pendientes de clasificación explícita; compensaciones y resultado oficial no
calculados. No habilita exportación ni presentación. Continúa con perfil censal,
clasificación persistida y periodo de deducción antes de completar totales.
Suite general: 673 pruebas superadas, 5 omitidas (incluidas las que requieren
conexiones PostgreSQL independientes); 10.268 aserciones. Sin cambios en datos
de producción ni asientos por consultar esta pantalla.

Esta sección es el punto de entrada y prevalece sobre los estados de las notas
históricas inferiores. No se eliminan tareas anteriores ni se crean planes
paralelos. Cada entrega actualiza esta cola, su evidencia y el siguiente paso.

**Producción:** `v2026.10.04.1` (PR #130, deployment
`depl-a2e76b9e-c4bd-4532-88af-287228dc6b58`): revisión de gastos históricos
activa para administradores, con filtros por pagos, comparación y adopción de
evidencia cuando importes y líneas fiscales coinciden exactamente. El cálculo
documental agrupado conserva vista previa y evidencia versionada.
También publicados: edición unificada de gastos, anulación
trazable de pagos, líneas libres de compras, adjuntos, logo y banca.
Comprobación visual autenticada de Safari aún pendiente: las pruebas automatizadas
y comprobaciones remotas no sustituyen esa validación.

| Orden | Bloque | Estado vigente | Siguiente entrega / puerta de salida |
| --- | --- | --- | --- |
| 1 | FIN-01, integridad | Abierto; concurrencia PostgreSQL verificada para numeración, emisión directa y borrador/contabilización de IVA en develop | Extender ensayos a conversiones, rectificaciones, pagos y cierres; revisar todos los accesos de emisión antes de cerrar el bloque |
| 2 | FIN-02.B, libros y conciliación | Implementado en develop; incluye borrador, aprobación y contabilización separados; pendiente publicación | Subcuentas, libros y liquidación revisable; completar pruebas de concurrencia independientes y puertas de publicación |
| 3 | FIN-02.B, cuotas de los libros | Implementado en develop; pendiente publicación | IVA soportado/deducible/no deducible separado en libro, resumen y CSV; verificar compatibilidad de liquidación |
| 4 | FIN-02.A/B, cálculo y normalización | Cálculo documental y revisión histórica publicados y activos para administradores | Validación visual autenticada; compras, regímenes adicionales, portes, fechas registrales y preparación sin asientos implícitos |
| 5 | FIN-02.C, identidad y perfil | Directorio parcial y perfil censal anual versionado en develop | Completar direcciones/snapshot e integración, duplicados, cambios censales por periodo y validación con asesoría |
| 6 | FIN-03.303 | Proyección preliminar y clasificación auditada de gastos en develop; no presentable | Clasificar compras y casos adicionales, perfil censal, fechas registrales/deducción, compensaciones y expediente trazable; objetivo interno 30/10 |
| 7 | FIN-04 y FIN-05.390 | Planificados | VERI*FACTU en pruebas y resumen anual/exoneración 390; objetivos internos 13/11 |
| 8 | FIN-05.347 y otros modelos aplicables | Planificados | Terceros, exclusiones y trimestres; objetivo interno 27/11; conservar 111/115, 190/180, 349 y 200/202 |
| 9 | FIN-06/07 | Planificados | Ensayo integral 11/12, activación aprobada 18/12 y estabilización hasta 31/12; objetivo operativo 01/01/2027 |

La numeración indica prioridad, no autorización para saltar dependencias. El
incremento de subcuentas adelanta un defecto concreto de conciliación; no cierra
FIN-01 ni sustituye la integración del motor decimal. Los objetivos temporales
siguen siendo internos, no plazos tributarios ni garantías de conformidad.

**Backlog transversal conservado:** arquitectura de 20 áreas y secciones propias,
formularios coherentes, ES/EN, móvil, rendimiento p75, permisos por rol, agilidad
comercial, energía/CUPS, Ingeniería y horizontes 1–4. Se ejecutan dentro del corte
afectado o después de estabilizar sus dependencias fiscales. No reintroducir
«visitados recientemente» ni favoritos en el sidebar. La app móvil mantiene su
proyecto independiente y contratos comunes con la web.

Referencias de ejecución: [modelos 303/390/347](fiscal-models-303-390-347.md),
[preparación fiscal](fiscal-readiness-2027.md) y [energía/CUPS](energy-supply-roadmap.md).
No hay envío AEAT ni pagos automáticos habilitados por este roadmap.

## Implantación del nuevo diseño por secciones — 05/10/2026

Decisión del usuario: aplicar los diseños sección por sección. En **cada sección**,
los datos y acciones del diseño que todavía no estén disponibles se incorporan a
este roadmap, con preparación de interfaz y contrato para su futura conexión.
Esta regla se aplica al libro diario y a todos los siguientes cortes. No se
presupone el contenido de diseños que aún no se hayan proporcionado.

Por cada corte se debe:

1. Contrastar cada campo, filtro, pestaña y acción del diseño con el modelo,
   payload, rutas y permisos reales; reutilizar capacidades existentes.
2. Preparar componentes y tipos aditivos compatibles con el payload actual.
   Distinguir datos no suministrados de datos consultados y vacíos; no inventar
   documentos, nombres, importes, auditoría ni enlaces para completar el diseño.
3. Registrar aquí las carencias con identificador, estado, dependencias y criterio
   de aceptación. Una interfaz preparada no equivale a backend implantado.
4. Conectar las acciones solo cuando existan rutas y autorización en servidor.
   Conservar las funciones vigentes, documentar las ausentes y preparar su flujo.
5. Verificar con datos reales estados poblados, vacíos, no disponibles y errores,
   permisos, ES/EN, teclado, móvil y escritorio. Registrar las comprobaciones
   pendientes antes de considerar una sección terminada o publicada.

### UI-SIDEBAR — Componente común de navegación, 06/10/2026

Prioridad indicada por el usuario: completar primero el sidebar del diseño,
después continuar con el resto de la página. El ajuste anterior solo cambiaba
la paleta del diario; este corte modifica el componente compartido.

- Preparado: ancho de 238 px, fondo verde, marca de agua vectorial, palabra
  AREVANTES y línea verde, iconos finos, filas de 35 px, selección activa y grupos
  separados. El menú personal pasa a la cabecera y el pie muestra la empresa real
  y el ejercicio del contexto, con acceso autorizado a configuración fiscal.
- En el contexto financiero se presentan enlaces directos en Contabilidad,
  Gestión y Configuración. Se derivan de la navegación autorizada del servidor;
  las áreas restantes siguen accesibles desde «Otras áreas». Fuera de ese contexto
  se conserva la estructura de áreas con el nuevo componente visual.
- Balances, resultados, mayor, terceros y mapeos utilizan URLs con `view` para
  abrir las capacidades existentes. No se presentan como módulos nuevos ni se
  duplican informes. Continúa pendiente separarlos en endpoints propios y cargar
  únicamente los datos de cada vista, según UI-JOURNAL-08 y el plan transversal.

| ID | Pendiente del diseño | Preparación y criterio de aceptación |
| --- | --- | --- |
| UI-SIDEBAR-01 | Destino independiente «Asientos» | No existe separado del diario. Definir diferencia funcional, ruta y permiso; preparar su enlace cuando exista, sin duplicar el mismo destino con otra etiqueta |
| UI-SIDEBAR-02 | «Series y diarios» y «Periodos contables» como destinos propios | Series, ejercicio y cierre están distribuidos entre configuración y opciones contables. Separar pantallas reutilizando esas funciones; conservar bloqueo y permisos; incorporar enlaces autorizados |
| UI-SIDEBAR-03 | «Libros oficiales» e «Informes» con índice propio | Libros emitidos/recibidos e informes actuales se conservan con su nombre real; definir índice y alcance de libros oficiales antes de usar esa etiqueta; no confundir libros de IVA con libros legalizados |
| UI-SIDEBAR-04 | Selector directo de empresa y ejercicio del pie | Empresa actual real y acceso a configuración preparados. No existe cambio de empresa activo; solo permitir selección cuando haya catálogo autorizado y alcance definido. Selector de ejercicio debe conservar filtros y corresponder al ejercicio seleccionado de cada módulo |
| UI-SIDEBAR-05 | Aceptación visual y responsive | Comparar con la referencia en Safari con sesión local, verificar selección, navegación por teclado, colapsado y móvil; registrar validación e integración en develop |

Validación local del corte: Vite, TypeScript global, catálogo ES/EN, ESLint y
formato de los archivos modificados, Pint y Composer correctos. Suite Laravel:
733 pruebas correctas, 5 omitidas y 10.863 aserciones. Comprobado visualmente en
Safari con sesión real del entorno local: logo, dimensiones, grupos, selección del
diario, usuario en cabecera y empresa/ejercicio al pie. Preparación compatible con
colapsado y móvil; su aceptación visual e interacción siguen pendientes porque
el Mac se bloqueó durante la revisión. Aplicado y recompilado en develop local,
conservando los cambios contables ajenos que ya estaban en ese checkout.

### UI-JOURNAL — Libro diario, asientos y apuntes

Referencia: diseño adjunto del usuario «Libro diario, asientos y apuntes.png».
Estado: **interfaz implementada localmente y contrato preparado; backend adicional,
validación visual autenticada e integración/publicación pendientes**.

Disponible actualmente: fecha, número, concepto, tipo técnico, estado, líneas,
cuentas, debe/haber, documento de origen cuando exista, alta manual, reversión,
sincronización, cierres e informes. Lista/detalle, búsqueda y filtros locales,
exportación CSV de la selección y paleta del diseño implementados. Las opciones
contables se conservan en «Más opciones».

Contrato aditivo preparado en `resources/js/types/accounting-journal.ts`, consumido
por `resources/js/pages/accounting/index.tsx`: `journal`, `notes`, `documents` e
`history`. Campos ausentes (`undefined`) significan capacidad no suministrada;
`null` o arrays vacíos significan consulta realizada sin contenido. El controlador
actual todavía no emite estos campos. No inferir un diario «General» del tipo,
ni observaciones del concepto, ni adjuntos a partir del enlace al origen.

| ID | Capacidad pendiente / preparación actual | Dependencias y siguiente implantación | Criterio de aceptación |
| --- | --- | --- | --- |
| UI-JOURNAL-01 | Diario contable: columna, campo de detalle y selector preparados; selector deshabilitado sin catálogo | Definir asociación con series/diarios existentes y reglas de asignación; suministrar catálogo autorizado completo, no solo diarios de los asientos cargados; enlazar con configuración | Nombres reales en lista y detalle; filtro global; históricos sin asociación siguen visibles; no asignar diarios ficticios |
| UI-JOURNAL-02 | Observaciones: sección y campo opcional preparados | Confirmar si existe información reutilizable en origen o si requiere persistencia propia; definir autor, revisión y permisos de modificación | Observaciones reales separadas del concepto; ausencia y vacío distinguibles; cambios auditados sin alterar contabilidad |
| UI-JOURNAL-03 | Adjuntos: lista, contador, nombre, tamaño, fecha, consulta y descarga preparados | Reutilizar adjuntos de gastos/compras/ventas que correspondan al origen; definir adjuntos directos de asiento si se necesitan; emitir URLs autorizadas y metadatos del contrato | Lista completa sin duplicados; contador real; consulta/descarga con comprobación de acceso; no exponer rutas privadas ni mostrar PDF ficticio |
| UI-JOURNAL-04 | Historial: pestaña y cronología preparadas | Reutilizar auditoría existente; entregar eventos del asiento y relaciones de reversión, con actor/fecha; definir alcance de eventos del origen | Eventos reales ordenados y trazables; acceso autorizado; ninguna actividad inventada; reversión identificable |
| UI-JOURNAL-05 | Editar: flujo planificado; acción no habilitada | No existe ruta de edición de asiento en las rutas contables revisadas; definir borradores editables frente a correcciones por reversión/nuevo asiento, con permisos y controles de periodo/documento de origen | No modificar silenciosamente asientos contabilizados; periodo cerrado protegido; validación de líneas, motivo y auditoría; acción solo cuando el servidor la autorice |
| UI-JOURNAL-06 | Duplicar: flujo planificado; acción no habilitada | No existe ruta de duplicado revisada; reutilizar formulario manual con datos precargados, nueva fecha/número y confirmación antes de contabilizar; no copiar vínculos del origen automáticamente | Abrir propuesta editable; no contabilizar al pulsar duplicar; nuevo número asignado en servidor; balance y permisos verificados |
| UI-JOURNAL-07 | Filtros avanzados, paginación y exportación completa | El controlador limita a 250 asientos; búsqueda, filtros y CSV actuales solo operan sobre los cargados. Preparar consultas en servidor y exportación con idénticos filtros, incluidos diario, estado e importes | Filtrar todo el ejercicio sin truncamiento silencioso; totales y recuentos coherentes; exportación etiquetada y autorizada; filtros persistentes al cambiar selección |
| UI-JOURNAL-08 | Navegación contable y cabecera común del diseño | Continuar la separación de destinos financieros ya planificada; reutilizar navegación por permisos, búsqueda global, ejercicio, notificaciones y usuario; mantener acciones de cabecera existentes | Diario e informes con URL propia; selección de ejercicio coherente; cabecera/sidebar fieles al diseño sin perder accesos reales; no introducir favoritos en sidebar |
| UI-JOURNAL-09 | Tipos y estados en lenguaje de usuario | Preparar catálogo ES/EN para tipos, estados, fechas y nuevas etiquetas; evitar exponer códigos técnicos | Español e inglés completos; catálogo i18n validado; estado contable y reversión diferenciados. Nuevas etiquetas ES/EN ya incorporadas y comprobadas en este corte |
| UI-JOURNAL-10 | Verificación e integración | Entorno Laravel y rutas Wayfinder preparados; compilación y tipos globales comprobados; queda comprobar con autenticación y datos representativos | Compilación/tipos globales, lint, formato y pruebas proporcionales; revisión visual con referencia en escritorio/móvil; publicar solo tras validación |

Orden dentro del corte: 01–04 (datos de lectura) → 07 y 09 (consulta completa e
idioma) → 05–06 (operaciones, tras definir integridad) → 08 y 10 (integración y
aceptación). Se preservan las prioridades y dependencias FIN-01/FIN-02 y el resto
del roadmap; sin fechas nuevas ni declaración de capacidades como publicadas.
La preparación actual de 05–08 es especificación de flujo/dependencias; no existen
endpoints nuevos ni una implementación operativa de esas capacidades.

Validación de integración del 05/10: compilación Vite, TypeScript global, ESLint y
formato de los archivos modificados, catálogo ES/EN y `composer validate --strict`
correctos. Suite Laravel: 733 pruebas correctas, 5 omitidas y 10.863 aserciones.
PR de integración: [#132](https://github.com/bigjoky/arevantes.com/pull/132).
Revisión visual autenticada pendiente; no considerar cerrada UI-JOURNAL-10.

## Registro de entregas y detalle conservado

### 05/10/2026 — Concurrencia fiscal con conexiones independientes (FIN-01)

- Ensayo reproducible con dos procesos PHP y conexiones PostgreSQL separadas.
  La prueba exige que ambas conexiones estén esperando bloqueos reales antes
  de liberarlos; no se limita a repetir peticiones secuenciales o usar mocks.
- Crear el mismo borrador simultáneamente produce un único expediente sin
  asiento; contabilizar el mismo aprobado produce un único asiento cuadrado.
- Numerar dos documentos produce números distintos y avanza dos posiciones.
  Emitir la misma factura simultáneamente consume una sola numeración y genera
  un solo asiento, conservando el documento emitido y bloqueado.
- Cuatro pruebas, 34 aserciones en base PostgreSQL temporal aislada. Arnés
  protegido por driver y nombre terminado en `_concurrency_test`; se omite en
  SQLite y bases normales. Tiempos de espera acotados y procesos limpiados.
- No se alteró código de emisión ni datos reales: estos casos verifican los
  bloqueos existentes. FIN-01 sigue abierto para conversiones, rectificaciones,
  pagos, cierres y auditoría completa de permisos.
- Regresión focalizada de IVA/emisión: 20 correctas, 4 omitidas en SQLite,
  352 aserciones; formato y sintaxis correctos. Base temporal eliminada tras
  finalizar. Sin cambios de interfaz ni despliegue requerido para este ensayo.

### 04/10/2026 — Comparación documental del borrador de IVA (FIN-02.B)

- En develop: comparar la evidencia del borrador con los libros actuales antes
  de actualizarlo. Recuenta documentos añadidos, retirados y modificados, sin
  compensar cambios entre documentos ni confundir el orden de filas con cambios.
- Muestra identidad, fecha, bases, cuotas y desglose por tipo; compara IVA
  devengado, soportado, deducible/no deducible y resultado. Cambios contables se
  señalan aparte. Vista acotada a 50 documentos, con recuentos completos.
- Actualizar guarda la huella anterior y el resumen de diferencias en el
  historial; la auditoría del expediente conserva el snapshot anterior. La
  aprobación previa sigue invalidada y debe revisarse otra vez.
- Alcance contable, sin presentación AEAT ni cambios automáticos de documentos.
  Regresión: 667 correctas, 1 omitida y 10.214 aserciones; 8 específicas de
  comparación/flujo. Persistencia e historial comprobados en PostgreSQL aislado
  (5 pruebas, 59 aserciones); la base temporal se eliminó al terminar.
  Tipos, lint, catálogo ES/EN y compilación correctos. Pendiente publicación
  con el flujo revisable de liquidación.

### 04/10/2026 — Controles previos visibles de liquidación (FIN-02.B)

- En develop: lista de comprobaciones actuales para borrador y vista previa:
  conciliación, movimientos, equilibrio, ejercicio, periodo y cuentas activas
  contabilizables. Los borradores también contrastan su huella con los libros.
- La pantalla señala cada bloqueo, incluidas las cuentas afectadas, y deshabilita
  aprobación/contabilización cuando procede. El servidor vuelve a comprobarlo:
  un periodo cerrado o una cuenta desactivada no llega hasta JournalPoster.
- Los controles son contables; no certifican conformidad censal o del 303.
  Se conservan los siguientes pasos: concurrencia independiente de FIN-01,
  perfil censal, fuentes fiscales completas, sin actividad y casillas 303.
- PostgreSQL aislado: 26 pruebas y 292 aserciones; base temporal eliminada.
  Regresión: 664 correctas, 1 omitida y 10.200 aserciones. Tipos, lint, catálogo
  ES/EN, formato y compilación correctos. Pendiente publicación con el flujo
  de borradores.

### 04/10/2026 — Revisión y contabilización separadas de IVA (FIN-02.B)

- En develop: crear borrador → revisar/aprobar con motivo → contabilizar.
  Crear y aprobar no generan asientos. Solo un expediente aprobado puede
  contabilizarse; la presentación continúa reservada a los ya contabilizados.
- Evidencia versionada de documentos de los libros, resumen, tipos, cuentas y
  propuesta de asiento, con huella SHA-256. Un cambio de entradas obliga a
  actualizar el borrador y aprobarlo otra vez; se conserva el historial de
  revisión con autor, motivo y fecha. Los expedientes previos siguen operativos.
- Transiciones bajo bloqueo del expediente; contabilización y comprobación
  toman también el bloqueo de ejercicio utilizado por JournalPoster. Repeticiones
  no duplican asientos; los errores de contabilización revierten la operación.
- Alcance contable, no modelo 303 oficial ni presentación AEAT. Siguen pendientes
  pruebas de concurrencia con conexiones independientes para todo FIN-01,
  perfil fiscal, casos sin actividad y cobertura normativa/regímenes adicionales.
- PostgreSQL aislado: 24 pruebas y 269 aserciones; base temporal eliminada.
  Regresión completa: 662 correctas, 1 omitida y 10.177 aserciones. Tipos,
  lint, traducciones y compilación verificados. Sin cambios en documentos reales
  ni publicación.

### 04/10/2026 — Vista previa contable de liquidación de IVA (FIN-02.B)

- En develop: el resumen trimestral muestra una vista previa de cuentas, debe,
  haber y totales del asiento de liquidación. Consulta sin escrituras y acción
  identificada expresamente como preparar y contabilizar.
- Preparar ya no sincroniza todos los documentos de forma implícita: requiere
  conciliación previa y rechaza diferencias sin generar asientos ni expediente.
  La propuesta y la contabilización comparten la composición del asiento.
- Se conserva el circuito existente de liquidación; no se etiqueta como modelo
  303 oficial. Pendientes revisión/aprobación separadas, control de concurrencia,
  periodos sin actividad, perfil censal y snapshot completo antes de cerrar FIN-02.
- Verificación: 21 pruebas específicas y 230 aserciones; regresión completa
  con 659 correctas, 1 omitida y 10.138 aserciones. Tipos, lint y catálogo ES/EN
  y compilación correctos. Pendiente publicación con los incrementos de
  libros/subcuentas.

### 04/10/2026 — Revisión asistida de gastos históricos (FIN-02.A/B)

- Publicado mediante PR #130, commit `f32461f40f92ff43fb31bd682e789ab10a6f8875`,
  versión `v2026.10.04.1`; despliegue correcto el 04/10/2026 a las 23:12 Madrid.
  Rutas, activación, migración e índice verificados remotamente; `/up` y `/login`
  responden 200. No se modificó ningún gasto real durante la comprobación.
- Regresión de publicación: 638 correctas, 1 omitida, 9.983 aserciones.
  GitHub confirmó calidad y pruebas en PHP 8.4 y 8.5. La validación visual
  autenticada en Safari sigue pendiente y no se da por realizada.
- Nueva cola administrativa paginada desde Gastos para documentos aún no
  versionados. Clasifica cada gasto sin modificarlo y explica bloqueos por pagos,
  moneda, régimen, retención, desglose, ejercicio, periodo o declaración protegida.
- Los compatibles abren la edición con el cálculo documental seleccionado y un
  motivo inicial. Siguen siendo obligatorios la vista previa reciente, el motivo
  de corrección, el control de revisión y todas las comprobaciones contables.
- No existe migración masiva ni escritura al visitar la cola. Los gastos pagados,
  con pagos parciales, periodos cerrados o declaraciones preparadas/presentadas no
  ofrecen edición; solo evidencia sin impacto cuando la coincidencia es exacta.
  Acceso exclusivo de administrador con permisos financieros.
- Consulta acotada a 50 registros y apoyada por índice parcial de documentos sin
  evidencia, evitando penalizar los ya revisados. Sin recalcular históricos.
- Filtros en servidor para todos, con pagos y sin pagos. Los documentos
  compatibles muestran en solo lectura base, IVA matemático, IVA documental,
  ajuste, total, pagos y saldo. La comparación de un gasto protegido nunca
  habilita edición ni escritura.
- Cierre del ciclo histórico: un administrador puede adjuntar evidencia a un
  gasto protegido solo si subtotal, IVA, total y cada línea fiscal coinciden
  exactamente con el cálculo reproducible. La operación bloquea el registro,
  comprueba revisión optimista, conserva motivo y autor en auditoría y no cambia
  pagos, importes, líneas fiscales ni asientos. Diferencias e incompatibilidades
  continúan bloqueadas para corrección contable expresa.
- Bloque documental/correcciones verificado en PostgreSQL aislado: 21 pruebas y
  170 aserciones; la base temporal se eliminó al terminar. Regresión completa:
  658 correctas, 1 omitida y 10.128 aserciones; compilación, tipos, lint, formato
  y catálogo ES/EN correctos.


### 29/09/2026 — Vista previa documental de gastos (FIN-02.A/B)

Activación local y posterior publicación en producción solicitadas por el
usuario. Producción `v2026.09.29.1`, PR #129, commit `ea6f8f9c`, deployment
`depl-a2dcbed9-7d75-4753-bc80-ab0eb78890a2` correcto y activo. Configuración,
columnas, migración y ruta comprobadas remotamente; `/up` y `/login` responden
200. No se han recalculado históricos. Pendiente comprobación visual autenticada.
- Panel común ES/EN en alta y edición: base, IVA calculado, cuota documental,
  diferencia de redondeo, total e IVA deducible. Motivo del ajuste conservado.
- Vista previa calculada en servidor, sin crear gastos ni asientos. Guardado
  sujeto a una revisión cifrada ligada al usuario y al cálculo, válida 15 minutos;
  cambios fiscales o caducidad obligan a revisar nuevamente. Peticiones limitadas.
- Identificadores estables de líneas; cambios del formulario invalidan la vista
  y cancelan solicitudes pendientes. Un documento versionado no permite volver
  silenciosamente al cálculo anterior.
- Activación sigue deshabilitada por defecto. Sin migrar datos reales, sin
  publicación en producción y sin envío AEAT. Pendiente prueba visual autenticada
  antes de activar; se mantienen los límites de EUR y regímenes soportados.
- Verificación específica: 10 pruebas de cálculo/persistencia/vista previa;
  36 pruebas fiscales y de gastos sobre PostgreSQL aislado (366 aserciones).
  Suite completa: 654 correctas, 1 omitida y 10.074 aserciones; compilación,
  tipos, lint y catálogo bilingüe comprobados.


Las notas siguientes conservan decisiones, alcance y pruebas de cada corte.
«Pendiente de publicar» en una nota antigua describe aquel momento; para el estado
actual consultar la tabla anterior y la última publicación verificada.

## FIN-02.A — persistencia del cálculo documental de gastos — 29/09/2026

- Adaptador `grouped_v1` para filas fiscales de gastos: base documental, cuota
  agrupada por tipo y reparto de deducibilidad. Identificadores de línea estables,
  cadenas decimales exactas y límites del almacenamiento `numeric(12,2)`.
- Alta y corrección pueden guardar `tax_calculation_version` y snapshot con
  entradas, cuotas originales, resultado, motivos y huella SHA-256 reproducible.
  La auditoría de corrección conserva también la evidencia anterior. Esta huella
  no es un registro VERI*FACTU ni una certificación fiscal.
- Opción explícita de servidor `FISCAL_GROUPED_EXPENSE_CALCULATION`, **false por
  defecto**, y rol administrador. No activada en localhost ni producción, ni
  ofrecida aún en formularios. No habilitar hasta completar vista previa y UI.
- Una edición versionada nunca cae al cálculo legado: se recalcula con su
  versión compatible o se bloquea si está deshabilitada/desconocida. Datos de
  snapshot enviados por el cliente no se aceptan como evidencia calculada.
- Alcance inicial EUR y regímenes general/exento/no sujeto, sin recargos ni
  retenciones; casos incompatibles se rechazan. Las filas fiscales no sustituyen
  todavía a componentes/precios de productos en compras. Cálculos contables
  existentes conservan sus adaptadores: no se declara completada la migración decimal.
- Migración aditiva nullable, sin backfill. El rollback se bloquea si existe
  evidencia; nunca borrar snapshots para forzarlo. No se ha aplicado a datos reales.
- Siguiente entrega: vista previa del servidor y formularios con cuotas por grupo,
  motivo de ajuste y conservación de identificadores; después adaptador de compras.
- Verificado: 652 pruebas generales superadas, una omitida y 10.060 comprobaciones;
  bloque PostgreSQL: 34 pruebas y 352 comprobaciones. Compilación, formato y
  catálogo bilingüe correctos. Corregida además una prueba fiscal antigua que
  confundía el contador de asientos creados con su identificador real.

## FIN-02.B — desglose de cuotas en libros — 29/09/2026

- La columna `vat` del informe representa siempre la cuota documental completa.
  El libro recibido añade `deductible_vat` y `non_deductible_vat`; resumen y tipos
  separan también las tres magnitudes. La liquidación y la comparación contable
  siguen usando exclusivamente la parte deducible, sin cambiar cuotas persistidas.
- La pantalla muestra columnas propias y distingue «Base + IVA» del neto pagadero.
  El CSV recibido pasa a `supported_vat`, `base_plus_vat`, `deductible_vat` y
  `non_deductible_vat`; quienes procesen ese CSV deben adaptar las cabeceras.
  El CSV emitido mantiene su estructura anterior.
- Recargo de equivalencia no se suma como IVA ni duplica la base en este libro.
  Compras y gastos históricos sin desglose conservan el tratamiento previo de
  deducción íntegra por compatibilidad: no constituye una validación fiscal nueva.
  Queda pendiente revisar esos históricos y los regímenes con el perfil censal.
- No se recalculan documentos, pagos ni declaraciones existentes. Próximo tramo:
  retomar adaptadores/persistencia del motor decimal y clasificar portes y fechas
  registrales; seguir separando preparación, aprobación y presentación.
- Verificado: 644 pruebas generales superadas, una omitida y 10.016 comprobaciones;
  20 pruebas fiscales PostgreSQL y 219 comprobaciones. Compilación, TypeScript,
  ESLint, formato y catálogo bilingüe correctos. Pendiente validación visual
  autenticada y publicación aislada; no desplegado todavía en producción.

## FIN-02.B — conciliación y liquidación por subcuenta — 28/09/2026

- Nuevo lector contable de solo lectura: 472/477, descendientes por `parent_code`
  y cuentas mapeadas explícitamente por tipos de IVA. No usa prefijos arbitrarios;
  valida naturaleza de activo/pasivo y evita duplicados y bucles de jerarquía.
- Conserva movimientos de cuentas/tipos inactivos; excluye asientos no
  contabilizados, apertura/cierre y sus reversiones, y liquidaciones tributarias.
  Incluye correcciones operativas con su signo real.
- Informe con detalle de cuentas y totales. Liquidación compensatoria contra
  esas mismas cuentas, con signo inverso cuando corresponda, y desglose guardado
  en snapshot. No modifica liquidaciones ni documentos anteriores.
- Sin migraciones. El perfil fiscal, los portes, las fechas registrales y la
  separación de vista previa/preparación siguen pendientes; no es un 303 oficial.
- Verificación: 638 pruebas generales superadas, una omitida, 9.968 comprobaciones;
  fiscalidad en PostgreSQL aislado: 14 pruebas y 171 comprobaciones. Sin tocar
  documentos reales ni activar cambios en producción.
- Próximo corte funcional: separar cuota soportada/deducible en libros y exportación;
  después retomar adaptadores y persistencia del motor decimal. Concurrencia FIN-01
  continúa abierta y es puerta de aceptación global, no un bloque completado.

## Producción verificada: edición unificada de gastos — 28/09/2026

- Publicada `v2026.09.28.3`, PR #128, commit de producción
  `4f7464322410f7687c4a3d05a5a3014980603b19`.
- Cloud `depl-a2db5330-0419-49f5-b22a-0a44ef2965e1`: succeeded, 1m57s;
  `currentDeploymentId` confirmado, sin otros despliegues en curso.
- Edición administrativa de gastos pendientes activa y corrección separada del
  proveedor retirada. Se conservan el historial y las protecciones contables.
- Rama de publicación aislada: 596 pruebas superadas, una omitida y 7.766
  comprobaciones; PostgreSQL: 21 pruebas y 211 comprobaciones. CI PHP 8.4/8.5,
  calidad, TypeScript, traducciones y compilación aprobados.
- Comprobación remota de solo lectura: `/up` y `/login` HTTP 200; rutas
  `expenses.edit` y `expenses.update` activas, `expenses.issuer.update` ausente,
  servicio de corrección disponible y `fiscal_entities` todavía ausente.
- Sin migraciones ni cambios de documentos/pagos reales. El directorio fiscal y
  el motor decimal aislado permanecen en desarrollo; no se altera su planificación.
  Pendiente comprobación visual autenticada en Safari. Tras registrar ajustes,
  aplicar correcciones hacia delante: no volver a código que ignore su historial.


## Simplificación de la ficha de gastos — 28/09/2026

Retirados el formulario y la ruta independientes de corrección de nombres del
proveedor. La acción única es **Editar gasto**, con sus permisos y protecciones.
Se conserva el historial anterior de correcciones del emisor, sin borrar datos.
Los gastos pagados ya no tienen una vía alternativa para modificar el emisor.


## Corrección administrativa de gastos pendientes — 28/09/2026

Implementada en `develop` la acción **Editar gasto** en la ficha, exclusiva para
administradores con permisos de gestión. Permite corregir categoría, proveedor,
instalación, documento, emisor, fechas, moneda, desglose fiscal, retención y notas.
Los adjuntos siguen gestionándose desde la ficha. El número interno, autor y
pagos no se sobrescriben desde el formulario.

- Motivo obligatorio, copia anterior/posterior y autor en auditoría, con historial
  visible y detección de formularios obsoletos.
- Bloqueo de gastos pagados y de ejercicios/períodos cerrados o declaraciones
  preparadas/presentadas. Un cambio de fecha comprueba origen y destino.
- Conserva asientos originales; compensa valores anteriores y contabiliza los
  nuevos dentro de la misma transacción. Una discrepancia previa documento/libro
  bloquea la corrección para revisión, sin ocultarla.
- Pagos parciales conservados; el nuevo total no puede ser inferior a lo pagado.
  Cambiar proveedor o moneda exige cancelar antes los pagos existentes.
- Reutiliza las validaciones de alta; no activa aún el motor decimal aislado ni
  recalcula históricos. Sin migraciones ni cambios de datos reales.
- PostgreSQL aislado: 25 pruebas, 248 comprobaciones superadas. Regresión general:
  636 pruebas superadas, una omitida y 9.990 comprobaciones. Compilación,
  TypeScript, traducciones ES/EN y formato revisados. Pendiente prueba visual
  autenticada y despliegue; no habilitado todavía en producción.


## FIN-02.A — primer incremento del motor decimal — 28/09/2026

Implementado `SupplierInvoiceCalculator` como servicio puro y versionado, todavía
sin conectar con formularios, persistencia, asientos ni informes de producción.
No se recalculan documentos históricos. FIN-02.A sigue abierto.

- Importes decimales exactos, bases documentales con motivo de ajuste e IVA
  redondeado por grupo; reparto determinista de céntimos por identificador estable.
- Cuota documental con diferencia máxima de 0,02 EUR por grupo en esta primera
  política técnica, sin multiplicarla por líneas. No es una tolerancia legal.
- Deducibilidad parcial y abonos con inversión exacta de los importes.
- Conservado el caso de referencia: base 3,46 + cuota documental 0,34 = 3,80 EUR.
- Alcance inicial: EUR, magnitudes positivas, factura o abono completo, IVA
  ordinario, exención y no sujeción. Regímenes y campos no soportados se rechazan.
- Pruebas específicas: 28 casos, 2.105 comprobaciones, incluyendo 500 líneas,
  reordenación, límites de reparto y matriz de tipos/deducibilidad.
- Regresión general: 629 pruebas superadas, una omitida y 9.931 comprobaciones;
  formato PHP y validación de dependencias correctos.

Siguiente entrega: adaptadores de gastos/compras, conservación del cálculo y su
versión, límites de almacenamiento, vista previa y validación de formularios.
Antes de activar: resolver recargos, retenciones, líneas de signo mixto y demás
regímenes aplicables; probar integración contable sin cambiar históricos.


## Prioridad de modelos 303, 390 y 347 — 28/09/2026

Preparado el [plan detallado de los tres modelos](fiscal-models-303-390-347.md),
anexo de esta misma secuencia y basado en documentación AEAT revisada. No implica
que los modelos estén implementados, certificados ni habilitados para presentar.

- FIN-02.A (09/10): motor decimal, bases documentales, IVA agrupado, perfil fiscal,
  identidad unificada, fechas registrales y libros conciliados. Corregir antes
  los portes asumidos al 21 %, la consulta de subcuentas 472/477 y la mezcla de
  vista previa con generación de asientos detectadas en los servicios actuales.
- FIN-03.303 (30/10): borrador por casillas, compensaciones, validación contable,
  expediente y rectificación según reglas aplicables. El 3T/2026 debe seguir el
  circuito verificado de asesoría; no esperar al desarrollo para su presentación.
- FIN-05.390 (13/11): resumen anual desde libros, contraste con los 303 y control
  de obligación/exoneración; información anual del último 303 cuando corresponda.
- FIN-05.347 (27/11): terceros por NIF/país y clave, umbral, IVA incluido, períodos,
  exclusiones, anticipos/abonos y contraste de discrepancias sin envíos automáticos.
- FIN-06/07: ensayo integral hasta 11/12 y activación controlada hasta 18/12;
  reserva de estabilización y objetivo operativo 01/01/2027 conservados.
- Formatos y calendario por ejercicio sujetos a validación oficial; perfiles no
  soportados bloqueados. Preparar/exportar nunca equivale a presentar o pagar.
  Confirmar perfil censal y completar histórico 2026 con la asesoría.

Se conservan el resto de modelos aplicables, VERI*FACTU y las mejoras ya acordadas.
Este corte modifica planificación, no cálculos ni datos fiscales de producción.

## Criterio de cálculo de facturas de proveedor — 28/09/2026

Se incorpora la propuesta del usuario al siguiente bloque fiscal de importes/IVA.
**Diseño acordado para implementar; no cambia todavía el cálculo en producción.**

- Diagnóstico del código: compras redondea base a dos decimales por línea y luego
  calcula/redondea su IVA; la conversión a factura también limita el precio unitario
  a dos decimales. Gastos suma las cuotas calculadas o introducidas de cada fila
  fiscal. Ninguno de estos flujos normaliza aún todo el IVA por grupo impositivo.
- Conservar cálculo decimal de alta precisión para cantidades, precios y descuentos,
  evitando `float` como representación monetaria. Definir escalas, límites y regla
  de redondeo comunes en servidor y vista previa, sin reducir antes el precio unitario.
- Separar base calculada y **base documental de línea**: permitir introducir el
  importe neto que aparece en la factura del proveedor, sin falsear precio/cantidad.
  Guardar ambas bases, diferencia, origen y motivo de ajuste cuando corresponda.
- Agrupar bases documentales por tipo de IVA y tratamiento fiscal compatible;
  calcular y redondear una vez la cuota de cada grupo. Mantener separados recargo
  de equivalencia, exenciones/no sujeción e inversión del sujeto pasivo. Deducibilidad
  y retenciones no deben alterar la base documental ni duplicarla.
- Permitir registrar la **cuota documental del proveedor por grupo**, comparándola
  con la calculada y mostrando el ajuste. No sustituir automáticamente una cuota
  real por otra calculada, ni multiplicar tolerancias por el número de líneas.
  Las diferencias fuera de la política aprobada requieren revisión explícita.
- Si se necesitan cuotas por línea para abonos o informes, repartir los céntimos
  del grupo de forma determinista, garantizando que su suma coincida exactamente
  con el grupo. Incluir portes con el grupo fiscal que corresponda.
- Alinear registro de gastos, facturas derivadas de compras, abonos, PDF, asientos,
  libros fiscales y conciliación. Versionar el criterio: documentos contabilizados
  no se recalculan al visualizarlos; las correcciones usan el circuito auditable.
- Casos de aceptación: precios unitarios con más de dos decimales, descuentos,
  varios tipos, portes, deducibilidad parcial y abonos parciales; dos bases de 0,03
  al 21 % producen una cuota agrupada de 0,01 (no 0,02 por suma de redondeos).
  Conservar el caso documental confirmado de base 3,46, cuota 0,34 y total 3,80,
  registrando la diferencia frente al cálculo automático, sin inventar un céntimo.
- Secuencia: motor decimal y pruebas de grupos; entradas documentales y vista previa;
  persistencia/versionado y correcciones; integración contable/fiscal y despliegue
  aislado tras verificar PostgreSQL. Se mantienen las demás fases del roadmap.

## Corrección trazable de pagos de gastos — 28/09/2026

- Publicada **v2026.09.28.2**, PR #127, commit
  `94ba61aa4def2bf9af3ff651c4d4adb09ee9a098`. Despliegue activo
  `depl-a2da77fb-d72d-4ed0-9699-c2e3d0f0cfc3` completado en 1 min 50 s.
  Tras confirmar ausencia de despliegues activos/en cola y retraso del evento
  automático, se inició uno manual. Verificados `/up` y `/login` HTTP 200,
  ruta de anulación y cuatro columnas de historial; directorio fiscal excluido.
- Implementada anulación administrativa con motivo obligatorio. Conserva importe,
  fecha, origen y referencia del pago original; añade autor, momento, motivo,
  enlace al asiento de reversión y auditoría antes/después.
- La reversión usa la fecha original, únicamente en ejercicio y mes abiertos.
  Es una corrección del registro: no ordena devoluciones ni cancela transferencias.
  Después puede registrarse el pago correcto desde el formulario habitual.
- Los pagos anulados quedan visibles en el historial, pero excluidos de saldos,
  candidaturas de conciliación y sumas operativas. Los asientos conservan acceso
  a su pago de origen. No se permite borrar un gasto con pagos históricos.
- Bloqueados pagos conciliados o generados por banca: deben deshacerse desde banca.
  Protección conservadora de períodos con declaraciones preparadas o presentadas,
  tanto de la fecha del pago como del gasto. No reabre ni modifica declaraciones.
- Exclusivo de administrador con permiso de pagos; validación del gasto propietario,
  bloqueo ante doble envío y frente a conciliación concurrente, reversión y auditoría
  en una sola transacción. Si falla cualquier paso, saldo y registro se conservan.
- Verificado en desarrollo: 601 pruebas generales / 7814 aserciones, una exclusiva
  de PostgreSQL omitida; 42 pruebas PostgreSQL / 625 aserciones tras ampliar controles
  de permisos e historial. Build, TypeScript, ESLint y traducciones correctos.
  Rama de publicación: 593 pruebas correctas / 7744 aserciones y una omitida;
  42 pruebas PostgreSQL / 625 aserciones. CI PHP 8.4/8.5 y calidad aprobados.
  Migración aplicada en localhost y producción. Pendiente comprobación visual
  autenticada; no se han usado pagos reales para una prueba de anulación.
- Operación: después de usar anulaciones, no volver a una versión de código anterior
  que desconozca `voided_at`, porque contaría pagos anulados. Corregir hacia delante.
  El rollback de esquema se bloquea si existen anulaciones para preservar historial.
- Próximos bloques, sin sustituir el roadmap fiscal: corrección de importes e IVA de
  gastos existentes; fechas de recepción/registro/deducción y protección de períodos;
  completar directorio fiscal, modelos y preparación de VeriFactu para 01/01/2027.
  No se han anulado pagos reales ni realizado transferencias durante las pruebas.

## Compras libres y verificación de conciliación — 28/09/2026

- Publicada **v2026.09.28.1**, PR #126, commit
  `16f046ef94578a7c48a6cdaace95f4d4fa338835`. Despliegue activo
  `depl-a2da0684-ac34-4079-bb53-68247fee3b95` completado sin errores.
  Verificados `/up` y `/login` HTTP 200, producto nullable en líneas de compra,
  tipo de asiento de 64 caracteres y directorio fiscal incompleto excluido.
- Implementadas líneas personalizadas sin producto en solicitudes y pedidos:
  descripción, cantidad, coste, descuento e IVA; selección explícita «Línea
  personalizada (sin inventario)» junto al catálogo, en español e inglés.
- Conservadas en conversión a pedido y factura, PDF y aprobaciones por importe.
  No crean artículos, tarifas de proveedor ni entradas de almacén. Los pedidos
  mixtos reciben únicamente sus productos con control de existencias.
- Los costes de líneas libres facturadas se incluyen en rentabilidad de proyectos.
  Migración incremental nullable con rollback bloqueado si existen líneas libres.
- Validación: develop 593 pruebas correctas / 7746 aserciones y una omitida
  exclusiva de PostgreSQL. Rama aislada de release PR #126: 585 pruebas correctas /
  7664 aserciones y una omitida; PostgreSQL aislado: 41 pruebas / 661 aserciones.
  Build, tipos, ESLint y catálogo bilingüe correctos. Migración aplicada a localhost.
  Sin comprobación visual autenticada en Safari en esta entrega.
- Conciliación: ampliadas las pruebas de pagos de gastos con subcuenta bancaria,
  anulación y reintento, y conciliación automática con reclasificación contable.
  La corrección previa de `entry_kind` ya está aplicada en producción (64 caracteres).
  Los registros locales encontrados corresponden al límite anterior de 20;
  no se ha reproducido un nuevo error con la versión actual. Pendiente que el
  usuario confirme entorno y aporte un nuevo error si persiste. No se han
  conciliado movimientos reales para probar.
- Se mantienen las siguientes fases fiscales: corrección administrativa trazable
  de pagos e importes, directorio fiscal y asignación a períodos sin alterar
  declaraciones presentadas. Esta entrega no activa el directorio incompleto.


## Publicación operativa y avance fiscal — 27/09/2026 — v2026.09.27.2

- Publicada PR #125 desde una rama aislada de producción, sin el directorio
  fiscal incompleto. Commit `ffe024c5b6415ac78cd58bb6971c25c5ca12fdc6`;
  despliegue activo `depl-a2d920b5-4f85-44e2-aef5-d00540af7d9a` completado.
- Disponible: adjuntos posteriores en gastos, sustitución/eliminación de logo,
  Cuaderno 43 con oficinas de origen distintas y UTF-8, errores JSON para Safari
  y cuotas de IVA editables al registrar gastos nuevos con tolerancia de ±0,02.
- Se preservan los espacios de las referencias AEB usados en identificadores
  históricos para no duplicar movimientos importados anteriormente.
- La prueba PostgreSQL detectó y corrigió otro error 500: `bank_reclassification`
  (21 caracteres) no cabía en `journal_entries.entry_kind` (20). Migración a 64
  conservando el valor por defecto; rollback bloqueado si truncaría información.
- Verificación de release: 581 pruebas generales / 7610 aserciones, una prueba
  exclusiva de PostgreSQL omitida en SQLite; 46 pruebas PostgreSQL / 614 aserciones
  en base aislada, build, tipos, traducciones, ESLint y CI PHP 8.4/8.5 correctos.
- Comprobación posterior: `/up` y `/login` HTTP 200; petición JSON no autenticada
  devuelve 401 JSON; ruta de adjuntos y migración activas, columna de 64 caracteres,
  sin tabla de directorio fiscal. No se modificaron documentos o pagos reales,
  ni se importó el extracto del usuario. Pendiente comprobación visual autenticada
  en la aplicación instalada de Safari.
- Siguiente prioridad: corrección administrativa de pagos ya contabilizados con
  reversión y trazabilidad; después importes de gastos existentes, líneas libres
  de compra y asignación a períodos fiscales sin alterar declaraciones presentadas.
## Correcciones operativas de finanzas y compras — 27/09/2026

Se añaden al roadmap existente, sin sustituir las fases fiscales ni el directorio
de entidades. Orden de ejecución y criterios de aceptación:

1. **Evidencias y logo**: permitir adjuntos después de crear o pagar un gasto,
   con permisos, validación y limpieza de archivos si falla la escritura;
   sustituir/eliminar el logo sin perder el anterior ante errores de validación
   o persistencia, y renovar la imagen mostrada. Publicado en v2026.09.27.2.
2. **BBVA Cuaderno 43**: reproducir con el fichero del usuario (solicitado), sin
   importar movimientos reales. Corregida la conversión de referencias y registros
   Windows-1252 a UTF-8 después de separar sus campos de longitud fija; mensajes
   comprensibles cuando la vista previa recibe HTML o una sesión caducada.
   Prueba sintética con Ñ, tildes y puntos suspensivos. El usuario confirma
   aplicación web instalada desde Safari y aporta el extracto real. Reproducido
   un rechazo adicional: el registro 22 contiene oficina de origen, que puede
   diferir de la de la cuenta; posiciones 3–6 libres. Eliminada la comparación
   incorrecta, manteniendo cabecera, IBAN, pie, bloques y control de totales.
   Vista previa local del fichero real: 90 movimientos, 01/01–31/08/2026,
   JSON válido y controles cuadrados, sin importar ni copiar el extracto al repo.
   Causa del mensaje genérico en Safari: la política global de excepciones
   ignoraba `Accept: application/json` y redirigía los errores de validación.
   Restaurado `expectsJson()` para responder 422 con errores estructurados.
   Referencia: Cuaderno 43, apartado 1.2 (publicado por Bankinter):
   https://docs.bankinter.com/file_source/empresas/estaticos/stf/plataformas/empresas/gestion/ficheros/formatos_fichero/norma_43_castellano.pdf
   Publicado en v2026.09.27.2; pendiente verificación visual autenticada en Safari.
   Validación tras corregir el caso real: 581 pruebas correctas / 7652 aserciones,
   una comprobación exclusiva de PostgreSQL omitida en SQLite. No se han escrito
   movimientos del fichero aportado en ninguna cuenta local ni de producción.
3. **Pagos erróneos**: acción administrativa de anular/corregir con motivo,
   historial antes/después y asiento de reversión, seguida de nuevo pago con
   fecha correcta. Comprobar conciliaciones, ejercicios/períodos cerrados,
   saldos y doble envío. No borrar silenciosamente pagos contabilizados.
4. **Importes e IVA del proveedor**: cuotas editables por línea y ajuste explícito
   de redondeo documentado; recalcular saldo, deducibilidad y retenciones.
   Primera entrega publicada: cuota editable al registrar un gasto nuevo,
   suma de cuotas redondeadas por línea y límite existente de ±0,02 por línea
   comprobado en céntimos enteros. Cambiar base o tipo restablece el cálculo.
   Probados ambos límites, asiento equilibrado, deducibilidad y rechazo de
   importes negativos, exceso de tolerancia o más de dos decimales.
   Correcciones de gastos existentes con auditoría, reversión/nuevo asiento y
   protección de declaraciones presentadas. No modificar importes históricos
   sin motivo ni utilizar una tolerancia ilimitada.
5. **Compras con líneas libres**: descripción, cantidad, precio, descuento e IVA
   sin producto. Conservarlas en pedido, PDF, conversión, factura y abono; jamás
   generar stock, reservas ni catálogo de proveedor a partir de ellas. Revisar
   aprobaciones, rentabilidad, recepción mixta y nulos antes de permitir guardarlas.
6. **Orden documental y período fiscal**: separar fecha de factura, recepción,
   contabilización y período de deducción. La lista de gastos ya se ordena por
   fecha; añadir filtros/agrupación por trimestre y período de presentación.
   Congelar declaraciones presentadas y proponer períodos posteriores elegibles,
   con confirmación y control de duplicados, no mover la fecha original ni aplicar
   la misma regla a IVA soportado, repercutido, rectificaciones y criterio de caja.
   Validar plazos, situaciones especiales y trazabilidad con el asesor fiscal.

Referencia de diseño fiscal: AEAT, requisitos para deducir IVA:
https://sede.agenciatributaria.gob.es/Sede/iva/que-iva-soportado-puedo-deducir/que-requisitos-debo-cumplir-poder-iva.html
La deducción requiere justificante y registro y está sujeta, en general, al plazo
de cuatro años; no equivale a trasladar indiscriminadamente facturas de trimestre.

Validación del primer bloque: 580 pruebas correctas / 7642 aserciones (una
comprobación exclusiva de PostgreSQL omitida en SQLite), compilación y TypeScript
correctos, catálogo bilingüe completo. Los nuevos adjuntos conservan los importes
y estado del gasto y limpian archivos si falla la persistencia. Las pruebas del
logo cubren sustitución, eliminación y conservación ante un reemplazo inválido.
Este bloque está en producción como v2026.09.27.2; no publicar todo develop
mientras el directorio fiscal siga pendiente. El punto 4 tiene su primera entrega
para gastos nuevos publicada; las correcciones históricas y puntos 3, 5 y 6 siguen abiertos.

## Directorio fiscal — ficha canónica y direcciones — 27/09/2026

- Implementación local, aún no publicada: catálogo propio bajo Personas y
  Empresas → Directorio fiscal, reservado a administradores. Una ficha por
  país + NIF normalizado, varios nombres comerciales y hasta 30 direcciones
  etiquetadas: domicilio fiscal (uno actual), social y establecimientos.
- Identidad protegida contra reasignación, motivo de edición obligatorio,
  versión del formulario para evitar sobreescrituras simultáneas y auditoría
  antes/después en la misma transacción. Desactivar no borra la ficha ni facturas.
- Integración de nombres con gastos: las fichas activas del directorio tienen
  prioridad sobre los nombres históricos, ofreciendo selección cuando existen
  varias marcas. País seleccionable y guardado en nuevos gastos; búsqueda y
  duplicados separan países. Los gastos antiguos sin país no se reescriben y
  siguen como candidatos heredados en la búsqueda ES, pendientes de revisión.
- No se han importado ni fusionado automáticamente identidades anteriores;
  no se modifican proveedores, documentos emitidos, pagos ni asientos.
- Pendiente antes de completar la fase: selección y copia fija de la dirección
  en nuevas facturas, enlace explícito con clientes/proveedores y conciliación
  de identidades históricas. Unificar los selectores geográficos con el
  componente común y realizar validación visual autenticada antes de publicar.
- Verificación: 574 pruebas PHP / 7598 aserciones, build, TypeScript, ESLint y
  catálogo bilingüe correctos; migración aplicada en PostgreSQL local. Cubiertos
  conflictos de identidad, país, formularios obsoletos, permisos, auditoría y
  rollback, conservación de facturas/proveedores e inactivación del autocompletado.
  Sin publicación de esta fase: el directorio fiscal permanece en develop hasta
  cerrar copia fija de direcciones, integración geográfica y validación visual.

## Corrección urgente del historial de gastos — 27/09/2026

- Causa del error 500 al corregir la razón social: PostgreSQL limita
  `audit_logs.event` a 20 caracteres y `expense_issuer_corrected` tiene 24.
- Migración incremental a 255 caracteres, sin reescribir documentos ni
  movimientos contables. La reversión se bloquea si truncaría eventos existentes.
- Verificado el flujo completo en PostgreSQL aislado: 7 pruebas y 68
  aserciones, incluidos permisos, concurrencia y reversión sin pérdida del historial.
- Compilación correcta y suite general SQLite correcta; la capacidad real del
  campo se comprueba en PostgreSQL porque SQLite no limita los varchar.
- Publicación aislada desde producción, sin incluir el directorio fiscal
  pendiente de desarrollo. Publicado el 27/09/2026 mediante PR #124:
  commit `a10754adfd9521314aed5caa2427e070ae2ee1d2`, despliegue
  `depl-a2d89059-4072-4bd9-bc77-de5e2a16b5aa` completado y activo.
- Verificación posterior: columna de 255 caracteres y migración aplicada en
  producción; `/up` y `/login` HTTP 200. EXP-2026-00002 conserva sus datos y
  fecha de modificación; no se corrigió ninguna factura en nombre del usuario.
- Suite aislada: 568 pruebas SQLite correctas / 7523 aserciones (la prueba
  específica de capacidad se ejecuta en PostgreSQL); CI PHP 8.4/8.5 y calidad
  correctos. Integrado también en develop y validado con el directorio fiscal.

## Directorio fiscal y memoria de emisores — 26/09/2026

- Fase 1 implementada en local: búsqueda exacta por NIF/CIF normalizado desde
  gastos históricos y proveedores activos. Autocompleta campos vacíos cuando
  solo existe una combinación de razón social/nombre comercial; ofrece elegir
  si existen variantes. No sobrescribe datos escritos ni enlaza proveedores a
  ciegas. Al cambiar el NIF se descartan los nombres autocompletados anteriores.
- Búsqueda limitada y protegida por permisos de gastos y finanzas, con índices
  de normalización para PostgreSQL/SQLite y sin devolver importes, IBAN ni
  contactos. Respuestas tardías canceladas y entrada manual si falla la búsqueda.
  La misma normalización protege la detección de facturas duplicadas: cambiar
  puntos, guiones o espacios del NIF no evita el bloqueo de duplicados.
- Fase 2 pendiente: ficha fiscal canónica por país + identificación normalizada,
  vinculada a proveedores/clientes sin duplicar sus funciones. Varias marcas y
  establecimientos por entidad; domicilios fiscal, social y operativos con etiqueta,
  vigencia y dirección estructurada. No tratar automáticamente una marca como
  otra empresa ni mezclar sujetos de países distintos con identificaciones similares.
- Fase 3 pendiente: importar identidades históricas con revisión de conflictos,
  deduplicación y fusión auditada; congelar la dirección y razón social de cada
  factura para que cambios del directorio nunca modifiquen documentación anterior.
  La fase 1 no es una validación censal ante AEAT ni un directorio completo.
- Caso identificado EXP-2026-00002 (/expenses/3): lectura de producción confirma
  gasto pagado, razón social «E. S. LA PEÑITA, S. A.» y nombre comercial
  «E. S. Universidad». Se preservan ambos conceptos y no se tocan pagos/asientos.
  La herramienta administrativa permite corregir solo los nombres con histórico.
- Verificado: 566 pruebas PHP y 7516 aserciones; build, TypeScript, ESLint y
  catálogo bilingüe. Índices y consulta validados en PostgreSQL local; suite en
  SQLite. No se ha hecho validación visual autenticada.
- Publicado: PR #123, commit 970f198065a4f2ad8c82bda4445bbd6a8d9e3c23,
  despliegue depl-a2d73df5-77ab-40c2-b989-9f5821b3b420 completado el 26/09/2026
  a las 20:12:52 UTC. Producción confirma ambos índices, ruta de corrección y
  búsqueda del emisor de EXP-2026-00002; gasto sin cambios, estado pagado.
  Salud y acceso responden HTTP 200. Las fases 2 y 3 siguen pendientes.

## Recuperación administrativa: CRM, agenda y compras — 26/09/2026

- OPP-2026-00005: confirmado el archivado en producción. La ficha normal
  excluía registros archivados y devolvía 404. Nueva pantalla de recuperación
  en el enlace original; restauración atómica e idempotente, con actor e
  histórico conservados. Las rutas de edición siguen rechazando archivados.
- Agenda: corregida la política que permitía gestionar actividades al
  comercial pero no al administrador. Mantiene restricciones de técnicos y
  actividades ligadas a órdenes de trabajo. Probadas las vistas día, semana,
  mes y tablero, reprogramación, finalización y eliminación administrativa.
  El 404 concreto de la cita sigue pendiente de identificar con su enlace;
  el defecto confirmado de permisos produce 403, no 404.
- PC-2026-00001: diagnóstico de producción de solo lectura: pedido abierto,
  sin recepciones, devoluciones, facturas ni pagos; ejercicio 2026 abierto.
  Prueba del cambio 15/09/2026 a 29/05/2026 conservando entrega 03/06/2026,
  número e histórico. Formulario administrativo visible sin desplegar panel.
  No se relajan protecciones fiscales ni se ha alterado el registro real.
- Publicado en producción: PR #122, commit 0c524c3966e13b313d32447a5d7b24ca348a007a,
  despliegue depl-a2d65b1f-92c2-4148-ae7b-237b68c1727b finalizado correctamente
  el 26/09/2026 a las 09:38 UTC. Verificados ruta de archivados y permiso admin
  de agenda en el servidor; no se ha modificado el estado de OPP-2026-00005 ni
  la fecha real de PC-2026-00001. Sin migraciones en esa publicación.
  Se mantienen el roadmap fiscal y los demás frentes previamente acordados.

## Gastos — herramientas de corrección administrativa — 26/09/2026

- Primer incremento: corregir razón social y nombre comercial registrados en un
  gasto, con motivo obligatorio, historial antes/después y protección contra
  formularios obsoletos. Solo administradores; operación y auditoría atómicas.
- No cambia NIF, proveedor vinculado, importes, impuestos, pagos, asientos,
  adjuntos ni declaraciones archivadas. No modifica otras facturas ni la ficha
  maestra del proveedor. El listado y la ficha priorizan el nombre documental.
- Caso solicitado: «E.S. LA PEÑITA, S.A.», EXP-2026-00002 (/expenses/3).
  La razón social ya corresponde a esa entidad; el nombre comercial es distinto
  y se conserva, sin intervenciones silenciosas sobre el registro de producción.
- Pendiente: correcciones de NIF/número/fechas; correcciones económicas con
  contrapartidas contables, revisión de pagos y periodos cerrados. Esta entrega
  no habilita edición universal ni implementa todavía esas contrapartidas.
- Verificado localmente: 559 pruebas PHP, 7444 aserciones, build, TypeScript,
  ESLint y catálogo bilingüe. Incluye gasto pagado, preservación de asientos,
  rechazo de formulario obsoleto y rollback si falla la auditoría. Publicado
  junto a la memoria de emisores en la versión 2026.09.26.2. Mantiene los demás
  frentes del roadmap.

## Compras — corregir fechas de pedidos guardados — 20/09/2026

- Corrección del hueco posterior a la publicación 2026.09.20.1: la conversión
  admitía fecha, pero la ficha del pedido guardado no permitía rectificarla.
- Implementación local: sección administrativa «Corregir fechas del pedido de
  compra», fecha documental, entrega prevista y motivo obligatorio. Registro
  transaccional del actor, momento real, fechas y números anterior/nuevo.
- Mantiene importes, líneas, creación técnica y bloqueo operativo. En cambio de
  ejercicio asigna número de la serie destino y conserva referencia anterior.
- Requiere ejercicios abiertos; no corrige pedidos cerrados ni con recepciones,
  devoluciones, facturas o pagos. Un pedido enviado no se renumera entre ejercicios.
  No modifica facturas de proveedor ni asientos contables asociados.
- Validación local: 554 pruebas PHP (7385 aserciones), build, TypeScript, ESLint
  y catálogo bilingüe aprobados. Publicación preparada, pendiente de CI y Cloud;
  los demás frentes del roadmap fiscal, CRM y arquitectura siguen vigentes.

## Publicación 2026.09.20.1 — preparada

- Alcance: niveles de interés y seguimiento rápido CRM, selector de puestos RRHH
  y primera entrega de fechas históricas para administradores descrita abajo.
- Sin migraciones nuevas ni modificación de datos existentes. Se conservan los
  cierres fiscales, permisos, auditoría y bloqueo de documentos emitidos.
- Validación previa: 549 pruebas PHP y 5 pruebas de helpers CRM; TypeScript,
  ESLint, catálogo bilingüe y compilación verificados. La publicación requiere
  CI, integración develop → main, éxito de Cloud y comprobación HTTP posterior.
- No amplía el alcance a todas las fechas: las limitaciones y siguientes tareas
  de documentación histórica siguen registradas en el apartado correspondiente.

## RRHH y documentación histórica — 20/09/2026

- Implementado localmente: puesto de RRHH seleccionable desde catálogo central
  `config/staff.php`, validado en servidor. No concede permisos de acceso. Se
  permite conservar el puesto antiguo del propio empleado, pero no crear texto
  arbitrario. Pendiente: gestión del catálogo desde Administración de Plataforma.
- Implementado localmente: administrador puede elegir fecha en conversiones de
  solicitud/oferta de proveedor a pedido, propuesta a pedido/albarán/factura y
  pedido/albarán a documento derivado. Numeración según ejercicio de la fecha;
  facturas derivadas siguen en borrador. Emitir una factura propone su fecha
  documental existente en vez de sustituirla por hoy.
- Seguimientos de oportunidades: administrador puede introducir una fecha
  vencida; comerciales mantienen la restricción futura en la siguiente acción.
- Las altas directas de propuestas, pedidos, facturas y facturas de proveedor
  ya aceptan fecha documental anterior: no se elimina la coherencia entre fecha
  de emisión y vencimiento ni la validación de ejercicio/serie abiertos.
- No se reescriben `created_at`, auditorías, documentos emitidos ni cierres.
  **Pendiente, no cubierto aún:** fecha comercial de origen de oportunidad
  independiente de `created_at`; corrección auditada de fechas de documentos
  ya registrados; inventario completo del resto de flujos (abonos, proyectos,
  operaciones, recurrencias). No considerar esta entrega habilitación universal.
- Verificación: pruebas de catálogo/legado, rol administrador frente a comercial,
  ejercicio histórico y cierre, numeración, vencimiento relativo y auditoría.
  Mantiene prioridad fiscal y todas las tareas CRM/arquitectura anteriores.

## CRM — agilidad del equipo comercial — 20/09/2026

Objetivo: cerrar cada gestión con resultado y próximo paso, sin volver a editar
toda la oportunidad. Complementa los niveles de interés y no desplaza fiscalidad.

- Primer incremento local: resultados frecuentes editables al completar una
  actividad, que se añaden sin borrar notas; accesos de seguimiento mañana/en
  una semana a las 09:00 locales, manteniendo fecha y hora manuales. No envían
  mensajes, cambian etapas ni guardan hasta confirmar. Los días son naturales.
- Próximo: vista «Mi jornada» con vencidas, hoy y oportunidades sin próxima
  acción; filtros por responsable y permisos existentes, sin exponer carteras.
- Después: contacto desde la ficha, captura móvil breve de notas de visita,
  seguimiento de propuestas pendientes y alertas de oportunidades estancadas.
- Criterios transversales: no duplicar actividades por reintentos, conservar
  historial y permisos, comprobar móvil y medir pasos/tiempo de registro antes
  de afirmar una mejora de rendimiento. No sustituir el trabajo por automatismos
  que contacten clientes o cambien valoraciones sin confirmación.

## CRM — valoración comercial por niveles — 20/09/2026

Formulario de oportunidades: sustituido el porcentaje manual por Sin valorar
(10), Poco interesado (25), Interesado (40), Muy interesado (60) y Listo para
decidir (80). Son pesos internos orientativos, no probabilidades calibradas.
Ficha y tarjetas muestran el nivel; los informes mantienen el contrato numérico.
Cambiar entre etapas abiertas conserva la valoración; Ganada/Perdida mantienen
100/0 y no permiten modificar el nivel. Valores históricos fuera de la escala
se muestran como valoración anterior y no se redondean al guardar otros cambios.
Sin migración ni recalculo del histórico. Siguiente mejora: criterios observables
de cualificación y calibración de pesos con cierres reales, sin confundir interés
con aceptación de propuesta ni alterar el programa fiscal prioritario.

## Preparación de publicación acumulada — 19/09/2026

Integrados los cambios locales de navegación, favoritos, separación de secciones,
libros de IVA, protección de emisión/edición/pagos e identidad fiscal histórica.
La rama de publicación incorpora también las correcciones de main hasta ae096d9,
incluida PUR-500 (PR #115): eliminación de la ordenación heredada en DISTINCT.
La nota de diagnóstico anterior se conserva como historial, no como estado actual.

Producción comprobada: PostgreSQL, main, Push to Deploy activo. Las dos migraciones
nuevas son aditivas: issuer_snapshot nullable y permisos de emisión/rectificación
copiados de los accesos anteriores. No se modifican facturas históricas ni se
introducen cambios de credenciales. Archivos privados de conexión quedan excluidos.

ARCH-01 y ENG-ENERGY se publican como planificación; no como funciones terminadas.
FIN-01 conserva pendientes el ensayo de concurrencia con conexiones independientes
y la idempotencia de pagos parciales. La publicación solo se dará por completada
tras CI, despliegue y comprobaciones del entorno de producción.

## Arquitectura maquetada y diagnóstico de Compras — 19/09/2026

### ARCH-01 — implementar la nueva arquitectura maquetada

Solicitud incorporada, pendiente de identificar el archivo/enlace y versión
de la maqueta. No se presupone que sea idéntica al mapa anterior de veinte áreas.
Hasta contrastarla, ese mapa sigue siendo la referencia funcional vigente.

1. Inventariar pantallas y recorridos de la maqueta y mapearlos a rutas, permisos,
   entidades y funcionalidades actuales; registrar diferencias y dependencias.
2. Definir componentes comunes de sección, listado, ficha y formulario, con
   variantes móvil, estados vacíos/error/carga y traducciones ES/EN.
3. Migrar por recorridos completos: Compras y documentos; Finanzas, Contabilidad
   y Fiscalidad; después el resto de áreas. Conservar URLs compatibles, filtros,
   historial, permisos y datos; no realizar una sustitución global de golpe.
4. Validar cada corte con pruebas de autorización y negocio, comprobación visual
   escritorio/móvil, accesibilidad y medición de carga antes/después.
5. Publicar por incrementos verificados y con reversión definida. Mantener el
   programa fiscal 2027 y ENG-ENERGY, sin reiniciar ni sustituir sus pendientes.

Decisiones invariables: sin «Visitados recientemente», sin rótulo «Espacio de
trabajo» y favoritos únicamente en la barra superior.

### PUR-500 — conversión de solicitud/propuesta a pedido

Diagnóstico: PurchaseOrderApprovalWorkflow::requirements obtiene tipos de
producto con DISTINCT desde la relación lines(), que añade ORDER BY position.
PostgreSQL rechaza esa consulta porque position no está en la selección.
Reproducido el 19/09/2026 en PostgreSQL local mediante una transacción de solo
lectura y un ID inexistente, sin leer documentos de clientes ni crear pedidos.
La misma consulta sin esa ordenación se ejecuta correctamente.

Corrección propuesta: eliminar la ordenación heredada únicamente en la consulta
de tipos (reorder()), conservando el orden de las líneas del documento y las
reglas de aprobación. Añadir regresión PostgreSQL para conversión, reglas de
producto/servicio, umbral de aprobación y ausencia de efectos parciales.
Estado: fallo técnico reproducido, corrección todavía no implementada en este
diagnóstico. Para vincularlo al incidente concreto faltan entorno y número de
propuesta o traza. No consta revisión de logs de producción ni despliegue.

## Protección del saldo en liquidaciones de IVA — 13/09/2026

Continuación fiscal: el registro de pago/devolución recarga y bloquea la
liquidación antes de comprobar su estado y saldo pendiente. Se rechaza una
petición obsoleta que exceda el saldo sin crear movimiento ni asiento.
La guía PostgreSQL orienta una transacción corta, sin llamadas externas,
que mantiene pago, asiento y actualización del saldo como una sola operación.
Prueba de regresión para IVA a pagar y devolución. No equivale a un ensayo
simultáneo con conexiones PostgreSQL independientes ni añade idempotencia
de reintentos parciales; ambos controles siguen pendientes en FIN-01.
Se conserva la prioridad fiscal 2027 y el diseño ENG-ENERGY ya incorporado.

## Incremento de interfaz y fiscalidad — 13/09/2026

- Favoritos trasladados a una barra superior horizontal con alta/baja y accesos;
  eliminados los favoritos y el rótulo «Espacio de trabajo» del sidebar.
  No se recupera «Visitados recientemente» ni su registro.
- IVA: liquidación, libro de emitidas y libro de recibidas tienen destinos
  independientes en el sidebar. Cambiar ejercicio/trimestre conserva el libro
  actual. Preparar, registrar presentación y pagar se muestran según manage-tax,
  el mismo permiso que protege las rutas; no según el rol nominal administrador.
  No se ha añadido presentación telemática ni certificación fiscal.
- Próximo tramo fiscal: continuar FIN-01 (concurrencia PostgreSQL y separación
  restante de permisos), después controles de liquidación/modelos y VERI*FACTU.
  Contabilidad y Gastos conservan pendiente su separación de vistas.
- Incorporado [ENG-ENERGY: suministros CUPS y estudio energético](energy-supply-roadmap.md).
  Secuencia: ficha y evidencias → curvas y calidad → escenarios técnicos →
  conector autorizado → móvil. Diseño, no integración disponible todavía.
  Se intercala tras estabilizar FIN-01 sin desplazar el objetivo fiscal 2027.

## Corrección transversal de navegación — 13/09/2026

- Decisión permanente del usuario: eliminar «Visitados recientemente» y dejar de registrar visitas. No reintroducir esta función sin una nueva petición explícita. Se conservan los favoritos y se limpia el historial antiguo al cargar los accesos.
- Inventario: Stock, Reservas, Movimientos y Almacenes disponen de URL y acceso propio en el sidebar, sin pestañas internas que los mezclen. Los enlaces anteriores de planificación siguen admitidos.
- Catálogo: Productos y servicios, Proveedores y Configuración pasan a destinos independientes; proveedores permanece en Personas y Empresas y la configuración del catálogo en Inventario. Se reutilizan los formularios existentes y se conserva la autorización en servidor.
- Auditoría de navegación: quedan por separar las vistas de Contabilidad (diario, balances, mayor, terceros y mapeos), Fiscalidad (resumen y libros) y Gastos (gastos y pendientes de pago). El portal tiene navegación propia de cliente (resumen, documentos, soporte, actividad y preferencias); no debe trasladarse al sidebar interno ni ampliar permisos.
- Siguiente incremento: separar esos destinos financieros preservando filtros, cierres y acciones; después reducir los datos cargados por pantalla y verificar móvil con datos reales. Esta corrección complementa el programa fiscal 2027; no sustituye ni cierra el roadmap anterior.

Este documento ordena la evolución del ERP web, sus APIs y los consumidores
móviles. `develop` es la línea común de integración del desarrollo web. La app
móvil mantiene su repositorio y ciclo de compilación independientes, pero debe
respetar los mismos contratos API, permisos y estados de negocio.

El roadmap se organiza por horizontes de capacidad, no por módulos aislados ni
por fechas artificiales. Ningún área debe avanzar al horizonte siguiente si las
dependencias que comparte con las demás siguen incompletas.

Excepción de calendario acordada el 12/09/2026: finanzas, contabilidad,
facturación, modelos fiscales aplicables y VERI*FACTU tienen como objetivo
operativo el **01/01/2027**. El programa prioritario siguiente ordena sus
dependencias sin eliminar los horizontes ni los trabajos pendientes anteriores.

## Alcance de negocio común

La plataforma trabaja con un catálogo canónico de cinco líneas operativas:

1. instalaciones fotovoltaicas;
2. recarga de vehículo eléctrico;
3. climatización;
4. instalaciones eléctricas;
5. alarmas y sistemas de seguridad.

Mantenimiento, reparación, puesta en marcha y posventa son capacidades
transversales aplicables a esas líneas, no ramas comerciales desconectadas.

## Principios de evolución

- Un dato se define una vez y se reutiliza en CRM, oferta, proyecto, operación,
  suministro, finanzas, portal, analítica, Arevia y API.
- Los permisos del servidor determinan también la navegación, las acciones y
  los datos visibles en web y móvil.
- Cada proyecto conserva trazabilidad desde el origen del lead hasta la
  instalación, activos, intervención, documento, cobro y resultado económico.
- Las automatizaciones proponen o preparan acciones; los cambios sensibles
  mantienen aprobación humana y auditoría.
- Los datos históricos siguen siendo válidos durante cualquier ampliación de
  catálogo o migración.
- La configuración específica de una línea no contamina las fichas técnicas de
  las demás.

### Gobierno continuo del roadmap

Este documento es acumulativo y constituye la única secuencia de evolución de
la plataforma. Una incidencia, corrección urgente o nueva idea no sustituye los
horizontes ya acordados ni crea un roadmap paralelo: se incorpora al tramo que
corresponda por dependencia, riesgo y valor, y el desarrollo continúa después
desde el siguiente punto pendiente.

Cada corte debe mantener simultáneamente:

1. el objetivo funcional de los horizontes previamente planificados;
2. las mejoras transversales de rendimiento, traducción, responsive, permisos y
   consistencia de interfaz que afecten a ese objetivo;
3. las nuevas tareas aceptadas, con prioridad, estado y criterio de salida;
4. una actualización de este documento que indique qué se ejecutó, qué cambió y
   cuál es el siguiente corte lineal.

Las tareas pueden adelantarse cuando resuelvan un bloqueo o una regresión, pero
después se retorna a la secuencia pendiente. Ninguna tarea se considera
completada solo por existir código: requiere validación proporcional, publicación
y trazabilidad en el roadmap. Las propuestas futuras permanecen visibles aunque
un corte posterior cambie su orden o alcance.

## Prioridad vigente — Preparación fiscal al 01/01/2027

Actualización de planificación al 28/09/2026: FIN-02 se concreta con motor decimal
y libros normalizados; FIN-03 prioriza el 303 (30/10), y FIN-05 adelanta el 390
al 13/11 y el 347 al 27/11. Véase el [anexo de ejecución 303/390/347](fiscal-models-303-390-347.md)
para alcance, dependencias, fuentes y aceptación. La revisión inicial que sigue
es histórica; las entregas publicadas se registran al comienzo de este documento.

Estado a 12/09/2026: revisión inicial realizada y primer incremento FIN-01
implementado localmente; pendiente de integración/publicación y del resto de
criterios del corte. No hay remisión AEAT habilitada.
El diagnóstico y los criterios verificables están en
[la revisión fiscal](fiscal-readiness-2027.md), anexo de este roadmap, no una
secuencia independiente. No se considera que un cálculo interno o un CSV de
libros sea un modelo oficial ni que una huella documental sea VERI*FACTU.

| Corte | Fecha objetivo interna | Entrega y criterio de salida | Estado |
| --- | --- | --- | --- |
| FIN-01 | 25/09/2026 | Integridad de emisión, identidad histórica de emisor/proveedor, concurrencia y permisos. Regresiones que prueben documentos estables y ausencia de doble emisión. | Tres incrementos locales: integridad, datos históricos y permisos manuales de emisión/rectificación; pendientes concurrencia PostgreSQL, resto de accesos y publicación |
| FIN-02 | 09/10/2026 | Perfil fiscal versionado y libros conciliados: cuotas soportadas/deducibles separadas, operaciones tipificadas, retenciones, compensaciones y pagos tributarios contra cuenta concreta. Casos incompatibles bloqueados, sin supuestos fiscales silenciosos. | Pendiente; depende de FIN-01 y confirmación censal |
| FIN-03 | 30/10/2026 | Expediente de modelos: borradores trazables por casilla, revisión, versiones, validación y salida oficial cuando exista diseño publicado. Prioridad 303; 111/115 según obligaciones. Contraste con gestoría y casos de referencia. | Pendiente; depende de FIN-02 |
| FIN-04 | 13/11/2026 | VERI*FACTU en pruebas: registro inmutable de alta/anulación, encadenamiento y huella oficial, XML/XSD, QR, cola transaccional, autenticación y respuestas AEAT. Reintentos sin duplicar registros; ninguna remisión real. | Pendiente; diseño tras FIN-01, aceptación tras FIN-02 |
| FIN-05 | 27/11/2026 | Modelos restantes aplicables: 190/180, 347/349/390 y 200/202; conciliaciones cruzadas y revisión fiscal. Distinguir preparación de datos de exportadores aún pendientes de diseños oficiales. | Pendiente; alcance condicionado al perfil censal |
| FIN-06 | 11/12/2026 | Ensayo integral web/API, cierre/apertura 2026–2027, carga, recuperación, certificados, permisos, ES/EN y móvil web. Declaración responsable por versión y manual operativo revisados. | Pendiente; depende de FIN-03/04/05 |
| FIN-07 | 18/12/2026 | Puesta en marcha controlada y decisión documentada de activación real; monitorización de colas, rechazos y caducidad del certificado. Contingencia ensayada sin borrar ni reiniciar cadenas. | Pendiente; solo si FIN-06 supera aceptación |
| Reserva | 19–31/12/2026 | Estabilización y correcciones; sin ampliaciones no esenciales. Disponibilidad operativa objetivo el 01/01/2027. | Planificado |

Las fechas son objetivos de ejecución, no garantía de conformidad ni calendario
tributario. El alcance depende de confirmar entidad, territorio, obligaciones,
SII/REDEME y regímenes especiales. Los diseños y calendarios oficiales de cada
ejercicio se revalidarán al publicarse. No se fabricarán exportaciones oficiales
con formatos todavía no publicados. La preparación/revisión de declaraciones
permanece separada de su presentación y de los pagos reales.

La modalidad objetivo es VERI*FACTU con remisión, sujeta a aplicabilidad y
validación técnica. La emisión desde cualquier origen comercial converge en un
único servicio; la app móvil no emitirá facturas fiscales offline por una vía
paralela. No se habilitan envíos reales por desplegar código ni se transforma el
histórico en emisiones nuevas.

Se conservan pendientes las reprogramaciones/cancelaciones desde Ingeniería,
la medición de rendimiento p75 y los horizontes 1–4. Los bloqueos operativos y
regresiones mantienen prioridad inmediata; traducción, responsive, rendimiento
y permisos se ejecutan dentro de cada corte fiscal. La ampliación funcional
no esencial retorna a la secuencia previa después del hito fiscal.

## Arquitectura funcional objetivo — 20 áreas

La navegación, los permisos, la búsqueda y los futuros límites de dominio se
alinearán sobre estas veinte áreas. Esta taxonomía no obliga a mostrar veinte
entradas abiertas a todos los usuarios: el sidebar será jerárquico, plegable y
derivado de permisos, sin accesos recientes y con favoritos en la barra superior. Las rutas y datos
existentes se migrarán de forma compatible, sin renombrados masivos ni módulos
vacíos.

|   # | Área                         | Código | Cobertura principal                                |
| --: | ---------------------------- | :----: | -------------------------------------------------- |
|   1 | Personas y Empresas          |  PTY   | Clientes, proveedores y contactos                  |
|   2 | CRM                          |  CRM   | Leads y oportunidades                              |
|   3 | Ventas                       |  SAL   | Propuestas, pedidos y contratos comerciales        |
|   4 | Ingeniería                   |  ENG   | Estudios, cálculos y diseños                       |
|   5 | Proyectos                    |  PRJ   | Gestión integral de instalaciones                  |
|   6 | Planificación                |  PLN   | Agenda, recursos, cargas y escenarios              |
|   7 | Operaciones / SAT            |  OPS   | Órdenes de trabajo e intervención                  |
|   8 | Compras                      |  PUR   | Aprovisionamiento                                  |
|   9 | Inventario                   |  INV   | Stock y almacenes                                  |
|  10 | Activos                      |  AST   | Vehículos, herramientas y equipos                  |
|  11 | Mantenimiento                |  MNT   | Preventivo y correctivo                            |
|  12 | Finanzas                     |  FIN   | Facturación, cobros, pagos y tesorería             |
|  13 | Contabilidad                 |  ACC   | PGC, impuestos y contabilidad                      |
|  14 | Recursos Humanos             |  HRM   | Personal, horarios y PRL                           |
|  15 | Documentación                |  DOC   | Expedientes y documentos                           |
|  16 | Dirección / BI               |   BI   | KPIs, planificación y rentabilidad                 |
|  17 | Calidad                      |  QMS   | No conformidades, inspecciones y mejora            |
|  18 | Atención al cliente          |   CS   | Tickets, incidencias y posventa                    |
|  19 | Contratos y Servicios        |  CTR   | Recurrencia, garantías y SLA                       |
|  20 | Administración de Plataforma |  SYS   | Configuración, permisos, auditoría e integraciones |

### Programa transversal de experiencia y rendimiento

Este programa se ejecuta en cortes verticales junto al roadmap funcional y tiene
prioridad sobre añadir pantallas que amplíen deuda de interfaz.

| Prioridad | Trabajo                           | Estado y criterio de salida                                                                                                                                                                                                                                                                                                                                                                                                      |
| --------- | --------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| P0        | Direcciones editables             | Primer corte completado. País, provincia, municipio y localidad guardados reconstruyen sus listas dependientes al crear y editar clientes e instalaciones; los catálogos estables se cachean durante 24 horas.                                                                                                                                                                                                                   |
| P0        | Rendimiento medible               | Instrumentación y primera optimización ejecutadas. `Server-Timing` mide aplicación y SQL; los excesos registran solo metadatos técnicos. El panel difiere datos y código del mapa. LCP, INP y CLS se muestrean ahora por pantalla y dispositivo, sin URL, usuario ni IP, con retención de 90 días e informe de percentiles. Pendiente recoger una línea base suficiente en producción y optimizar el siguiente punto demostrado. |
| P0        | Localización completa             | En curso. España ya conserva `Spain` como valor canónico y se presenta como `España` en formularios españoles. Ningún otro texto visible puede quedar mezclado y los demás catálogos seguirán el mismo patrón.                                                                                                                                                                                                                   |
| P0        | Adaptación móvil integral         | En curso continuo. Cada ficha, tabla, diálogo y acción principal debe funcionar desde 320 px sin desbordamiento, pérdida de información ni acciones inaccesibles.                                                                                                                                                                                                                                                                |
| P1        | Sistema único de formularios      | En curso avanzado. Cliente, instalación, propuesta y alta de gasto comparten secciones, jerarquía visual, resumen accesible de errores, estado de guardado y barra de acciones adaptable. El patrón se extenderá por cortes a los formularios operativos restantes.                                                                                                                                                              |
| P1        | Terceros según naturaleza         | Cuarto corte completado. Particular, empresa, comunidad y organismo público adaptan identidad, contactos, representación e información fiscal. Clientes y proveedores disponen de contactos por responsabilidad y firmantes autorizados; ventas y compras congelan la identidad histórica en sus documentos derivados.                                                                                                           |
| P1        | Sidebar y arquitectura de módulos | Cuarto corte completado. Ingeniería y Planificación completan el recorrido hasta la orden operativa, con revisión, disponibilidad e idempotencia. Pendiente extender el historial técnico a reprogramaciones y cancelaciones de la orden. |

La optimización se considera terminada únicamente con mediciones antes/después;
la traducción y el responsive se validan sobre las rutas realmente autorizadas a
cada rol, no mediante una revisión visual parcial del perfil administrador.

La primera línea base del build identifica tres objetivos claros: el núcleo de
aplicación ronda 597 kB, las gráficas 352 kB y el mapa —ya separado del núcleo—
1.042 kB antes de gzip. El mapa ha dejado de descargarse y de serializar todas las
instalaciones durante la entrada al panel; su código y payload se cargan al pedirlo.
El siguiente corte de rendimiento recogerá tiempos, consultas y tamaño de respuesta
en las rutas principales y decidirá con esos datos el próximo objetivo.

## Base consolidada

Esta es la línea de partida ya disponible y sobre la que se construyen los
próximos horizontes.

| Área              | Capacidad consolidada                                                                                                                                                   |
| ----------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| CRM y ventas      | Captación multicanal y móvil, contactos, oportunidades, cartera, agenda, rutas offline, consentimiento, SLA, scoring, ofertas, aprobaciones y atribución de conversión. |
| Operaciones       | Instalaciones multirramo, planificación, órdenes, agenda técnica, checklists, mantenimiento, activos, números de serie, RMA, incidencias y sincronización móvil.        |
| Suministro        | Catálogo y composiciones, clasificación por línea de negocio, compras, aprobaciones, reservas, reposición, calidad, criticidad, plazos y alternativas de proveedor.     |
| Finanzas          | Contabilidad, facturación, banca, conciliación, anticipos, riesgo de cobro, tesorería, alertas y bloqueo operativo por excepciones.                                     |
| Recursos humanos  | Expediente, contratos, ausencias, controles sensibles y capacidad técnica compartida con Operaciones.                                                                   |
| Portal de cliente | Acceso protegido a instalaciones, documentos, aceptaciones, certificados e incidencias.                                                                                 |
| Web pública       | Captación multirramo, formulario conectado al CRM, SEO técnico, metadatos sociales, accesibilidad y experiencia responsive.                                             |
| Analítica         | Indicadores autorizados, drilldowns acotados, alertas e informes programados.                                                                                           |
| Arevia            | Contexto autorizado, conocimiento gobernado, citas, propuestas de acciones y soporte a instalaciones de las cinco líneas.                                               |
| Plataforma        | Perfiles y permisos, navegación autorizada, auditoría, copias, observabilidad, geocodificación y despliegue continuo.                                                   |
| App móvil         | Trabajo técnico y área comercial offline, geolocalización, rutas, captación, sincronización e intereses de las cinco líneas.                                            |

## Roadmap de la web pública multirramo

La web presenta a Arevantes como un único equipo técnico con tres líneas
comerciales de primer nivel: energía y movilidad, instalaciones eléctricas, y
alarmas y sistemas de seguridad. El mantenimiento y la atención posventa son
capacidades transversales, no una cuarta línea aislada.

### Fase 1 — Posicionamiento y captación común

- Reorganizar la portada como entrada corporativa a las tres líneas y publicar
  una página indexable y compartible para cada servicio.
- Mantener un único formulario conectado al CRM, conservando la línea de
  interés desde cada acceso para reducir fricción y mejorar la atribución.
- Actualizar SEO, datos estructurados y tarjeta social para reflejar el negocio
  multirramo sin promesas, cifras ni acreditaciones no verificadas.
- Garantizar navegación por teclado, contraste, movimiento reducido y jerarquía
  semántica en móvil y escritorio.

### Fase 2 — Páginas de servicio y confianza

- Ampliar las páginas de energía, electricidad y seguridad con preguntas
  frecuentes, objeciones y contenidos especializados por tipo de proyecto.
- Incorporar procesos, tipologías de proyecto y entregables documentales
  reales de cada línea.
- Consolidar el portfolio público con listado, fichas indexables y una selección
  destacada en portada. El área privada permite crear borradores, vincularlos a
  una instalación, ordenar imágenes y controlar su publicación.
- Publicar casos de uso solo cuando dispongan de alcance, ubicación pública,
  permiso e información verificable; nunca inventar resultados comerciales ni
  exponer direcciones, personas o metadatos de localización de las fotografías.

Incremento completado el 25 de agosto de 2026:

- cada página de servicio responde dudas específicas con contenido visible y
  datos estructurados `FAQPage` equivalentes;
- los proyectos publicados se relacionan automáticamente con su servicio sin
  mostrar borradores ni casos pertenecientes a otra línea;
- el acceso desde la web pública fuerza una navegación completa hacia login o
  panel, y el área «Web y proyectos» verifica autorización administrativa en
  servidor;
- el siguiente corte de esta fase debe ampliar procesos y tipologías con casos
  verificados de electricidad y seguridad a medida que exista material apto
  para publicación.

### Fase 3 — Crecimiento medible

- Medir visitas a cada línea, clics de contacto, inicio y finalización del
  formulario, y oportunidades cualificadas por origen.
- Priorizar rendimiento y Core Web Vitals antes de añadir contenido pesado o
  animaciones adicionales.
- Evolucionar contenidos locales por área de servicio y necesidad real, sin
  generar páginas duplicadas ni orientadas exclusivamente a buscadores.

### Indicadores de seguimiento

- Tasa de finalización del formulario y errores por campo.
- Oportunidades creadas por línea de negocio y fuente.
- Clics en llamadas a la acción por sección.
- Entradas orgánicas a páginas de servicio.
- Visitas a fichas de proyecto y clics hacia contacto desde el portfolio.
- LCP, INP y CLS en móvil y escritorio.
- Consultas que llegan correctamente clasificadas al CRM.

## Horizonte 1 — Operar las nuevas líneas de extremo a extremo

Objetivo: que electricidad y seguridad puedan recorrer el ciclo completo con el
mismo nivel operativo que las líneas existentes.

| Área              | Incremento de este horizonte                                                                                                     | Criterio de salida                                                                                                |
| ----------------- | -------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------- |
| CRM y ventas      | Plantillas de descubrimiento, cualificación y oferta específicas para electricidad y seguridad; forecast segmentado por línea.   | Un lead puede convertirse en oferta y proyecto sin recurrir a texto libre para los datos esenciales.              |
| Operaciones       | Plantillas de visita, ejecución, puesta en marcha y entrega; ficha de equipos, mediciones, pruebas y documentación por línea.    | Cada orden nace con checklist, competencias, materiales y evidencias exigibles según su línea y tipo de trabajo.  |
| Suministro        | Familias de materiales, kits y servicios reutilizables para cuadros, protecciones, cableado, alarmas, CCTV y control de accesos. | Una oferta puede resolver su composición y detectar disponibilidad o carencias antes de aprobar la planificación. |
| Finanzas          | Márgenes, hitos de facturación, anticipos y exposición de compras desglosados por línea y proyecto.                              | El responsable puede conocer margen previsto, comprometido y real sin cálculos externos.                          |
| Recursos humanos  | Matriz de competencias, habilitaciones, disponibilidad y asignación compatible con cada intervención.                            | El sistema advierte asignaciones incompatibles y explica la capacidad disponible sin exponer datos sensibles.     |
| Portal de cliente | Hitos, documentación de entrega, manuales y certificados adaptados al tipo de instalación.                                       | El cliente ve únicamente sus entregables y el estado real del proyecto.                                           |
| Analítica         | Embudo, ingresos, margen, plazo, incidencias y carga operativa comparables por línea.                                            | Los cuadros utilizan el catálogo canónico y permiten comparar las cinco ramas con definiciones comunes.           |
| Arevia            | Briefings y propuestas basados en las fichas, checklists y procedimientos propios de electricidad y seguridad.                   | Las evaluaciones cubren todas las combinaciones de línea y estado sin inventar requisitos ni datos.               |
| Plataforma        | Contratos API versionados para catálogos, plantillas y campos técnicos; auditoría de cambios sensibles.                          | Web y móvil validan los mismos valores y la compatibilidad se prueba antes de publicar.                           |
| App móvil         | Visita técnica, evidencias, seriales, pruebas y cierre offline para electricidad y seguridad.                                    | Un técnico puede completar una intervención de ambas líneas sin depender de la interfaz web.                      |

## Horizonte 2 — Convertir instalaciones en servicio recurrente

Objetivo: que la relación no termine con la entrega y que mantenimiento y
posventa sean predecibles, trazables y comercializables.

| Área              | Incremento de este horizonte                                                                        | Criterio de salida                                                                           |
| ----------------- | --------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------- |
| CRM y ventas      | Renovaciones, ampliaciones, venta cruzada y campañas basadas en activos, antigüedad y vencimientos. | Cada oportunidad recurrente conserva su causa, instalación origen y resultado.               |
| Operaciones       | Planes preventivos versionados, frecuencias, SLA, garantías, revisiones y escalados por criticidad. | Las intervenciones futuras se generan sin duplicados y con la versión de plantilla correcta. |
| Suministro        | Stock preventivo y repuestos mínimos ligados a la base instalada y a los planes activos.            | La reposición distingue demanda prevista, reserva operativa y consumo real.                  |
| Finanzas          | Contratos recurrentes, facturación periódica, provisión de costes y rentabilidad del ciclo de vida. | Ingresos, costes y deuda se reconcilian por contrato e instalación.                          |
| Recursos humanos  | Turnos, guardias y coste planificado coordinados con SLA y desplazamientos.                         | La capacidad recurrente se reserva antes de aceptar compromisos incompatibles.               |
| Portal de cliente | Próximas revisiones, garantías, comunicaciones proactivas y seguimiento de incidencias.             | El cliente entiende qué está cubierto, qué está pendiente y cuándo se actuará.               |
| Analítica         | Retención, renovación, attach rate, recurrencia, coste de servicio y fiabilidad por línea.          | Cada métrica tiene definición, periodo, población y responsable visibles.                    |
| Arevia            | Detección explicable de renovaciones, riesgos y siguientes acciones sujetas a aprobación.           | Toda recomendación enlaza datos operativos y fuentes autorizadas.                            |
| Plataforma        | Automatizaciones idempotentes, colas observables y preferencias de comunicación gobernadas.         | Reintentos y fallos no duplican contratos, tareas, mensajes ni documentos.                   |
| App móvil         | Agenda recurrente, historial resumido, consumo de repuestos y cierre con conformidad del cliente.   | La intervención queda sincronizada con evidencias y costes aun tras trabajar offline.        |

## Horizonte 3 — Planificar con escenarios compartidos

Objetivo: tomar decisiones de venta, capacidad, compra y caja sobre una misma
previsión, sin comprometer operaciones antes de su aprobación.

| Área              | Incremento de este horizonte                                                                  | Criterio de salida                                                                              |
| ----------------- | --------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------- |
| CRM y ventas      | Forecast por cohortes, probabilidad calibrada y escenarios de cierre por línea.               | El forecast explica cambios y conserva la diferencia entre dato confirmado y supuesto.          |
| Operaciones       | Simulación de calendario, cuadrillas, rutas, materiales y alternativas de ejecución.          | Los escenarios muestran impactos en fecha, coste, SLA y carga antes de confirmar.               |
| Suministro        | Conversión gobernada de carencias en solicitudes de oferta y comparación de alternativas.     | Ningún escenario crea compras comprometidas sin aprobación y trazabilidad.                      |
| Finanzas          | Simulación integrada de caja, cobros, pagos, impuestos y financiación.                        | Tesorería puede comparar escenario base, riesgo y alternativa con las mismas fechas operativas. |
| Recursos humanos  | Capacidad y coste por competencia, turno, ausencia y subcontratación potencial.               | Operaciones recibe disponibilidad agregada y compatible con privacidad.                         |
| Portal de cliente | Fechas previstas y comunicaciones derivadas solo de planes confirmados.                       | El portal nunca presenta simulaciones internas como compromisos.                                |
| Analítica         | Objetivos versionados, desviaciones explicadas y comparación plan-real.                       | Cada desviación llega a su dato origen y a la versión del plan utilizada.                       |
| Arevia            | Comparación de escenarios y borradores de decisión con límites de riesgo.                     | Una persona aprueba cualquier efecto económico, contractual o externo.                          |
| Plataforma        | Motor común de escenarios, versiones y aprobaciones reutilizable por áreas.                   | Todas las áreas consumen el mismo identificador y estado de escenario.                          |
| App móvil         | Replanificación recibida de forma segura y resolución guiada de conflictos de sincronización. | El usuario distingue con claridad trabajo confirmado, cambiado o pendiente de resolución.       |

## Horizonte 4 — Optimización y automatización gobernada

Objetivo: mejorar rendimiento y escala después de disponer de datos fiables y
procesos estables.

- Optimización de rutas, capacidad, inventario y caja con restricciones reales.
- Mantenimiento basado en condición cuando existan fuentes de telemetría
  verificables para la línea correspondiente.
- Detección de anomalías de margen, plazos, consumo, fallos y calidad.
- Aprobaciones automáticas únicamente dentro de límites explícitos, reversibles
  y auditables.
- Evaluación continua de Arevia por precisión, cobertura, citas y utilidad.
- Modularización progresiva del backend por dominios cuando reduzca acoplamiento
  medible, sin separar procesos que todavía comparten transacciones críticas.

## Secuencia de dependencia del siguiente incremento

El trabajo del Horizonte 1 debe avanzar en este orden:

1. plantillas comerciales y técnicas por línea;
2. competencias, documentación y evidencias requeridas;
3. kits de catálogo y composición de oferta;
4. planificación de materiales y personal;
5. ejecución web y móvil offline;
6. entrega documental y portal de cliente;
7. margen, indicadores y evaluación de Arevia.

Las áreas se desarrollan en vertical sobre una misma historia de negocio. No se
considera terminado un formulario si todavía no existe validación de servidor,
uso operativo, visibilidad autorizada y prueba del flujo que lo consume.

## Métricas comunes de avance

Las métricas se segmentarán por línea de negocio y conservarán una definición
única:

- tiempo desde captación hasta primera respuesta, oferta, aprobación e inicio;
- conversión, valor ganado, margen previsto y margen real;
- desviación de fecha y coste por proyecto;
- utilización y sobrecarga por competencia;
- disponibilidad de materiales y carencias bloqueantes;
- cumplimiento de checklist, documentación y primera resolución;
- incidencias, recurrencia, renovación y coste de servicio;
- sincronizaciones móviles pendientes, fallidas o en conflicto;
- propuestas de Arevia aceptadas, descartadas o corregidas.

Los objetivos numéricos se fijarán cuando exista una línea base suficiente; el
roadmap no convierte estimaciones sin evidencia en compromisos.

## Definición de incremento alineado

Un incremento solo puede cerrarse cuando incluye, en proporción a su riesgo:

1. modelo y migración reversibles y compatibles con datos históricos;
2. autorización, validación y aislamiento por rol en el servidor;
3. interfaz accesible, estados vacíos, carga, error y recuperación;
4. trazabilidad de cambios sensibles y aprobaciones necesarias;
5. contrato API y comportamiento offline cuando interviene la app móvil;
6. pruebas del flujo principal, permisos y regresión cruzada;
7. tipos, formato, compilación y revisión de rendimiento;
8. documentación operativa y actualización de este roadmap;
9. integración en `develop`, revisión remota y despliegue monitorizado.

## Cortes operativos completados — 24 de agosto de 2026

El primer vertical del Horizonte 1 queda conectado de extremo a extremo:

- el presupuesto fija la línea de negocio y filtra el catálogo compatible;
- la aceptación resuelve automáticamente la plantilla de visita técnica;
- las órdenes conservan una instantánea de competencias, checklist, evidencias
  mínimas y documentos de entrega;
- electricidad y seguridad disponen de definiciones de sondeo, instalación y
  puesta en marcha;
- web y móvil clasifican la evidencia y aplican las mismas condiciones de cierre;
- el progreso permanece disponible en el contrato móvil y en modo offline.

El segundo vertical une planificación de materiales y personas:

- la viabilidad de material se anticipa desde el presupuesto;
- al crear una orden de instalación se reserva automáticamente el kit disponible;
- las reservas generales del proyecto se vinculan a la primera orden que las
  necesita, evitando duplicidades;
- una compra solo cubre la fecha planificada cuando su entrega esperada o
  confirmada llega a tiempo;
- el plan diferencia material prometido de stock físicamente disponible y no
  permite iniciar el trabajo hasta que este último exista;
- competencias, capacidad y zona producen una lista común de técnicos aptos;
- operaciones y la app móvil comparten el estado listo, en riesgo o bloqueado.

El tercer vertical protege la replanificación y el trabajo offline:

- los cambios de fecha, horario, técnico, prioridad y disponibilidad de material
  avanzan la versión de sincronización de la orden;
- checklist, evidencias y consumos independientes continúan enviándose aunque
  otra acción de la misma orden necesite revisión;
- inicio, cambio de estado y cierre conservan la versión sobre la que decidió el
  técnico y detectan una replanificación concurrente;
- la bandeja móvil explica qué cambió y muestra la planificación vigente;
- el usuario puede revisar la orden, reaplicar su acción sobre la última versión
  o aceptar el servidor y descartar únicamente esa acción local;
- una acción reaplicada mantiene su clave idempotente y rebasa las siguientes
  acciones de la misma orden para evitar duplicados y conflictos artificiales.

La continuidad comercial dispone además de un expediente de oportunidad:

- cada oportunidad tiene una ficha permanente que sustituye la edición como
  destino principal desde pipeline, búsqueda, cliente y oferta;
- creación, responsable inicial, última edición y cambios de etapa conservan
  autor, fecha y motivo;
- notas, actividades y cambios de datos forman una cronología comercial común;
- cada revisión de oferta exige una nota de modificación y conserva importe,
  líneas, margen, autor y versión;
- aceptación o rechazo de una oferta actualiza la oportunidad sin perder el
  origen, canal ni responsable del cambio;
- las acciones se cierran desde el propio expediente con autor, fecha y
  resultado; la siguiente acción planificada toma el relevo automáticamente y
  el mismo flujo permite añadir un seguimiento nuevo sin duplicar los ya
  pendientes;
- la auditoría técnica continúa separada del histórico de negocio visible para
  que el expediente sea útil sin exponer metadatos administrativos sensibles.

La superficie de trabajo comercial queda simplificada y gobernada:

- propuestas dispone de permiso propio, listado paginado, filtros operativos y
  aprobación cruzada; administración puede gestionar cualquier propuesta pero
  nunca aprobar una creada por el mismo usuario;
- pedidos, albaranes y facturas permanecen separados como documentos de venta;
- el pipeline concentra el trabajo diario y las alertas accionables, mientras
  forecast, conversión y SLA se cargan únicamente en análisis comercial;
- scoring e histórico se consultan solo en el expediente, evitando repetirlos
  dentro del formulario de edición y reduciendo el payload del tablero.

El cuarto vertical completa la entrega documental al cliente:

- solar, climatización, recarga eléctrica, electricidad y seguridad disponen de
  plantillas de instalación y puesta en marcha con un paquete de entrega
  explícito;
- los PDF nacen como internos o pendientes de validación y solo administración
  puede publicarlos o retirarlos del portal;
- cada entregable conserva versión, revisor, publicador, fechas y documento al
  que sustituye, sin permitir borrar una versión que ya formó parte del
  histórico;
- publicar una revisión sustituye automáticamente la versión anterior y evita
  que el cliente descargue documentación obsoleta;
- el portal agrupa la versión vigente por instalación y línea de negocio, junto
  con el estado y el hito de finalización confirmados;
- la migración conserva los documentos históricos y traduce la visibilidad
  anterior al nuevo flujo sin convertir archivos internos en públicos.

El quinto vertical cierra el Horizonte 1 con una lectura económica común:

- un único cálculo por cartera reconcilia oferta aceptada, coste planificado,
  compras aún comprometidas, consumos, horas, desplazamientos, servicios de
  proveedor, gastos, facturación y cobro;
- el expediente distingue margen previsto, comprometido y real, desglosa sus
  fuentes y avisa cuando faltan costes o documentos por validar;
- dirección y finanzas comparan las cinco líneas con idénticas definiciones,
  incluyendo los proyectos solares históricos clasificados como `solar_pv`;
- cada proyecto enlaza su expediente y los documentos origen, y el umbral de
  riesgo requiere una erosión mínima del 10 % o margen comprometido negativo;
- las cifras solo se calculan y entregan a usuarios con permiso financiero;
  técnicos y perfiles no autorizados no las reciben ni en la interfaz ni en el
  contexto de Arevia;
- Arevia puede explicar desviaciones y calidad del dato, pero mantiene sus
  acciones como borradores sujetos a confirmación humana.

## Corte ejecutado — Servicio recurrente y posventa

El primer vertical del Horizonte 2 ya convierte una instalación entregada en un
plan contractual versionado con cobertura, activos incluidos, frecuencia, SLA,
vigencia, aviso de renovación y próximas intervenciones. Cada revisión exige una
nota y conserva una instantánea inmutable; el ticket registra la versión que
originó la visita y la orden la entrega también a la app móvil para trabajar sin
conexión.

CRM prepara, solo por acción humana, una oportunidad de renovación enlazada con
el cliente, la instalación y la oportunidad ganada de origen. Finanzas mantiene
una previsión recurrente diferenciada de una factura; el portal publica solo los
planes activos y confirmados, con su alcance y equipos cubiertos. La generación
operativa sigue siendo idempotente y no duplica tickets abiertos ni órdenes.

## Corte ejecutado — Demanda preventiva y salud recurrente

El segundo vertical del Horizonte 2 enlaza cada plan versionado con repuestos
esperados por visita, probabilidad de uso y stock mínimo deseado. Suministro
compara esta demanda con existencias, reservas de proyecto y entradas
confirmadas, descuenta las visitas que ya tienen ticket abierto y conserva las
fuentes por plan y versión. El resultado es estrictamente una previsión: no crea
reservas, solicitudes de oferta, pedidos ni movimientos de almacén.

Analítica define attach rate, ARR, renovación, cumplimiento SLA, first-time fix
y coste real del servicio sobre una población y periodo visibles, con desglose
por línea. Los costes quedan restringidos a perfiles financieros. Posventa añade
la carga recurrente aún no comprometida a la capacidad semanal y alerta sobre
semanas sobrecargadas o planes críticos sin responsable, sin generar ni
planificar órdenes automáticamente.

Arevia recibe los planes autorizados y la demanda preventiva mediante fuentes
identificables, junto con una regla explícita: cualquier contacto de renovación,
reserva, compra, compromiso de agenda o comunicación al cliente debe permanecer
como borrador hasta que una persona autorizada lo revise y confirme.

## Corte ejecutado — Compromiso operativo y margen del ciclo

El tercer vertical del Horizonte 2 incorpora una aprobación humana e idempotente
antes de convertir la previsión recurrente en compromiso interno. Cada ciclo
congela versión contractual, responsable, semana, capacidad disponible,
duración, desplazamiento y costes previstos. El sistema rechaza planes sin
responsable, fuera del horizonte de seis semanas, con una versión obsoleta o en
una semana sobrecargada. Aprobar el ciclo no crea una orden de trabajo ni
publica una fecha al cliente.

Suministro puede convertir una carencia preventiva vigente en un objetivo de
reposición aprobado, conservando periodo, producto, cantidad y fuentes por plan
y versión. Este objetivo permanece expresamente separado de reservas,
movimientos, solicitudes de oferta y pedidos. Las previsiones financieras ya no
se sobrescriben al revisar el contrato: cada combinación de plan, versión y
vencimiento conserva su propio registro.

Posventa y Analítica comparan ingreso y margen previstos con ingreso liquidado,
horas, desplazamientos y materiales emitidos para los tickets de la misma
versión y periodo. Los importes solo se entregan a perfiles financieros; el
resto recibe estado operativo sin campos económicos. Arevia distingue fuentes
previstas y objetivos aprobados, pero mantiene compras, agenda y comunicaciones
externas bajo confirmación humana.

## Corte ejecutado — Facturación recurrente y comunicación gobernada

El cuarto vertical del Horizonte 2 enlaza cada compromiso contractual aprobado
con un único expediente de facturación. La preparación es idempotente, conserva
importe neto, impuesto, vencimiento, nota y autor, y genera exclusivamente una
factura en borrador. Su contenido contractual no puede alterarse desde la
edición general; la emisión fiscal continúa siendo una acción humana separada.

La factura, sus cobros y el abono corrector permanecen vinculados al ciclo y a
la versión exacta del plan. El estado recurrente acompaña borrador, emisión,
vencimiento, cobro parcial o completo y abono. Analítica utiliza el ingreso neto
en proporción a los cobros registrados, con las previsiones históricas
liquidadas únicamente como compatibilidad para ciclos anteriores.

Cada ciclo puede preparar un aviso de mantenimiento y otro de facturación sin
duplicados. El canal procede de la preferencia vigente del cliente; la
confirmación se bloquea cuando existe oposición al contacto, falta el dato de
destino o están desactivados los avisos de mantenimiento. Borrador,
confirmación y entrega conservan autores, fechas y evidencia operativa.

El portal recibe solo comunicaciones confirmadas o entregadas y nunca muestra
borradores, simulaciones ni importes internos. Los perfiles sin autorización
comercial no reciben el contenido de los avisos, y los perfiles sin permiso
financiero no reciben el expediente recurrente ni sus importes.

## Corte ejecutado — Materialización y planificación del servicio recurrente

El quinto vertical del Horizonte 2 convierte cada compromiso aprobado en una
única pareja de ticket y orden de trabajo. La materialización bloquea el ciclo,
utiliza la versión contractual exacta y una instantánea técnica de plantilla,
duración, habilidades, checklist, evidencias y documentación. Un segundo
intento devuelve la misma orden y el generador automático omite los ciclos
gobernados todavía pendientes, evitando trabajos paralelos para una misma
visita.

La capacidad se contrasta de nuevo con el técnico aprobado y los materiales
preventivos disponibles se reservan directamente para la orden. La fecha nace
como planificación interna: no aparece en el portal ni permite sincronizar la
orden móvil hasta una confirmación humana. La API móvil recibe entonces el
contrato operativo, activos, checklist, evidencias y reservas, sin instantáneas
de capacidad, previsiones ni importes económicos.

Cada cambio posterior crea una revisión de agenda, conserva la fecha anterior
como histórica, retira temporalmente la orden de la sincronización móvil y
prepara una nueva revisión del aviso confirmado. El portal distingue fechas y
comunicaciones vigentes de las históricas; nada se sobrescribe ni se publica de
nuevo hasta confirmar la última planificación.

## Corte ejecutado — Cierre y continuidad del servicio recurrente

El sexto vertical del Horizonte 2 convierte la finalización de la orden en el
único cierre válido del ciclo recurrente. La transacción bloquea plan,
compromiso, ticket y orden en un orden estable, exige una agenda confirmada y
captura una sola conciliación de checklist, evidencias, firma, materiales
consumidos, reservas liberadas, horas, desplazamiento y activos atendidos. Los
reintentos móviles devuelven el mismo resultado y no vuelven a avanzar fechas,
costes ni contadores.

El ticket se resuelve desde la orden y ya no puede cerrarse manualmente mientras
el ciclo gobernado siga abierto. La próxima visita avanza hasta el periodo
siguiente sin saltos, cada activo conserva su último servicio, contador y evento
trazable, y el consumo real reduce existencias para alimentar la previsión de
reposición sin crear compras automáticas. Analítica usa el coste congelado del
cierre en lugar de recalcular un pasado mutable.

El portal recibe un resumen operativo sin costes internos y mantiene separada
la publicación documental: completar el trabajo no publica certificados ni
adjuntos. Posventa y la API móvil exponen únicamente métricas operativas; las
instantáneas técnicas, económicas y de capacidad permanecen fuera de esos
contratos.

## Corte ejecutado — Desviaciones y calidad del servicio recurrente

Cada cierre recurrente compara el alcance contractual congelado con su ejecución
real y detecta, sin duplicados, desviaciones de duración, desplazamiento, consumo
de materiales, reaperturas, evidencias y documentación. Las tolerancias se
definen por línea de negocio y cada hallazgo abre una revisión interna con
gravedad, responsable, vencimiento, activos afectados e histórico inmutable de
asignación, confirmación, descarte, resolución o reapertura.

Posventa separa la operación diaria de un área específica de calidad. Solo las
desviaciones confirmadas reducen la puntuación de salud recurrente, señalan los
activos afectados y acompañan la lectura de rentabilidad contractual. Los
hallazgos abiertos o descartados nunca alteran indicadores históricos. El coste
de materiales permanece oculto para perfiles sin permiso financiero.

El análisis puede reconciliar ciclos históricos, pero no modifica planes, no
crea compras u objetivos de reposición, no contacta con clientes y no prepara
renovaciones o propuestas. Cada una de esas consecuencias continúa requiriendo
una decisión humana separada y trazable.

## Corrección transversal ejecutada — origen real de pagos y personal

El pago de gastos y facturas de proveedor mantiene la forma de pago y exige
además su origen real. Transferencias y adeudos seleccionan una cuenta bancaria
activa; las tarjetas se limitan a productos financieros configurados; caja y
otros medios usan un auxiliar compatible; y los importes adelantados por el
personal identifican a la persona acreedora. El asiento conserva el auxiliar
seleccionado y el historial muestra de dónde salió el dinero, evitando agrupar
toda la tesorería en las cuentas genéricas 570 o 572.

Cada integrante del personal dispone de auxiliares individuales 460 para
anticipos y 465 para cantidades pendientes. Los tres últimos dígitos coinciden
siempre con los de su identificación; una secuencia intermedia resuelve
colisiones sin romper esa regla. La generación se ejecuta al crear o actualizar
la ficha y se aplica retroactivamente a la plantilla existente. Cuando una
persona paga un gasto, el auxiliar 465 deja contabilizada la deuda que deberá
liquidarse en el circuito de reembolso, sin duplicar el pago del proveedor.

## Corte ejecutado — Acción correctiva y aprendizaje recurrente

Las desviaciones confirmadas de un mismo plan de mantenimiento pueden agruparse
en un expediente CAPA con causa raíz, responsable, vencimiento y línea base
congelada. Cada expediente separa acciones correctivas de preventivas, exige
evidencia para completarlas y conserva un histórico inmutable de activación,
ejecución, verificación, cierre o reapertura.

La verificación espera el número configurado de ciclos posteriores comparables.
Contrasta la tasa normalizada de desviaciones y el exceso medio sobre tolerancia
antes y después, mientras muestra por separado el cambio de carga planificada
por ciclo. Así, una reducción de actividad no se interpreta como mejora. La
decisión humana puede confirmar o contradecir la recomendación calculada, pero
debe dejar nota y queda vinculada a la instantánea empleada.

El plan puede preparar propuestas para plantilla de trabajo, stock preventivo,
alcance de mantenimiento o renovación. Estas propuestas son artefactos de
análisis: no modifican configuración, no reservan material, no alteran contratos
y no crean oportunidades por sí mismas.

## Corte ejecutado — Decisiones de mejora transversales

Las propuestas CAPA llegan a una bandeja común que filtra en servidor el ámbito
de cada persona: Operaciones gobierna plantillas y alcance recurrente, Suministro
revisa stock preventivo y CRM decide renovaciones. Un perfil no recibe títulos,
motivos, destinos ni históricos pertenecientes a otra área. La bandeja se integra
en la navegación autorizada y en el centro de acciones sin abrir el resto del
módulo de calidad a roles que no deben consultarlo.

Cada propuesta congela la referencia, versión, contenido y huella del destino en
el momento de prepararse. Antes de aprobar se vuelve a leer la configuración
vigente; cualquier cambio de plantilla, plan, materiales u oportunidad bloquea
la aprobación. El área puede devolverla, revisar el cambio propuesto y reenviarla
sobre una nueva instantánea, conservando contador, decisiones y eventos CAPA.

Aprobar, rechazar, devolver y reenviar exige una nota y registra persona y fecha.
La aprobación no modifica plantillas, existencias, contratos ni oportunidades:
solo declara que el cambio está autorizado para pasar a un circuito de aplicación
posterior y controlado.

## Corte ejecutado — Aplicación controlada de mejoras

Una propuesta aprobada requiere una segunda confirmación sobre una vista previa
del destino y de la versión vigente. El sistema vuelve a comprobar su huella bajo
bloqueo y rechaza la ejecución si plantilla, plan, materiales u oportunidad han
cambiado desde la aprobación. Cada intento conserva entrada, persona, resultado o
error; un reintento posterior a un éxito devuelve el mismo resultado sin repetir
el efecto.

Los adaptadores limitan expresamente cada aplicación: Operaciones puede añadir un
control obligatorio a la plantilla o incorporar texto al alcance mediante una
nueva versión del plan; Suministro puede aprobar un objetivo de reposición para
un producto preventivo con carencia vigente; CRM puede preparar la oportunidad de
renovación mediante el flujo existente. No se crean pedidos, reservas ni mensajes
al cliente, y la ficha CAPA conserva destino anterior, destino resultante y autor.

La bandeja distingue decisiones pendientes, propuestas listas para aplicar y
aplicaciones completadas. También alimenta el centro de acciones y mantiene el
aislamiento por área tanto al consultar como al ejecutar.

## Corte ejecutado — Seguimiento de implantación de mejoras

Cada mejora aplicada identifica automáticamente los primeros ciclos, órdenes,
objetivos de reposición u oportunidades que consumen su versión exacta. La
bandeja distingue una mejora todavía no utilizada, una implantación cuyo destino
ha desaparecido o perdido el cambio, una adopción aún bajo observación, un uso
sin eficacia suficiente y un resultado eficaz frente a la línea base CAPA.

Las tasas observadas solo utilizan ciclos comparables completados y desviaciones
confirmadas o resueltas de las mismas categorías que originaron el expediente.
Se muestran adopción, ciclos requeridos, consumidores y resultado sin exponer
costes internos. El histórico no se recalifica cuando aparece una versión
posterior: una segunda decisión autorizada enlaza el sucesor aplicado, conserva
los consumidores de la versión anterior y transfiere el seguimiento activo sin
revertir ni reescribir trabajos terminados.

## Corte ejecutado — Primer escenario compartido

El Horizonte 3 comienza con una fotografía inmutable de la cartera comercial
seleccionada. Administración puede congelar hasta cincuenta oportunidades abiertas
en un horizonte definido; cada versión conserva autor, huella, datos confirmados de
oportunidad y propuesta, composición conocida y las hipótesis explícitas de horas,
coste material cuando todavía no existe propuesta y plazo de cobro.

La comparación calcula valor confirmado y ponderado, demanda de capacidad,
materiales esperados y entradas y salidas mensuales de caja. Los cambios posteriores
en las oportunidades no reescriben escenarios ya congelados. El proceso registra un
evento de seguridad y no crea órdenes, reservas, objetivos de reposición, compras,
previsiones contables, pagos ni comunicaciones al cliente.

## Corte ejecutado — Comparación de escenarios y referencias operativas

Cada escenario se clasifica como base, riesgo o alternativa. Los dos últimos exigen
un escenario base congelado y conservan diferencias de cartera, ingreso ponderado,
coste material, demanda de capacidad, sobrecarga y faltas de stock. No se comparan
consultas vivas: los deltas quedan almacenados con la misma huella del escenario.

La fotografía operativa captura fecha, periodo y capacidad disponible, planificada y
remanente, junto con existencias, reservas y stock libre de cada producto implicado.
La interfaz muestra tanto la referencia como sus diferencias y mantiene las
hipótesis separadas. Las claves foráneas están indexadas y la captura se realiza
antes de una transacción de escritura mínima. Ningún escenario crea o altera
órdenes, reservas, movimientos, compras, pagos ni comunicaciones.

## Corte ejecutado — Aprobación gobernada de escenarios

Los escenarios nuevos fijan una vigencia de 24 horas para su fotografía de capacidad
y stock. La aprobación administrativa bloquea el registro durante la decisión,
compara la huella mostrada por la interfaz con la persistida y recalcula la huella de
todo el contenido congelado. Una referencia caducada, una pantalla obsoleta, una
alteración del contenido o una aprobación concurrente detienen el proceso.

La decisión conserva aprobador, fecha, nota y huella aprobada, y registra un evento
de seguridad. Los escenarios anteriores a este control deben volver a congelarse.
La aprobación no crea órdenes, reservas, movimientos, compras, pagos, previsiones ni
comunicaciones; solo identifica de forma auditable el escenario elegido.

## Corte ejecutado — Solicitudes preliminares por área

Un escenario aprobado y todavía vigente puede generar una sola vez cuatro
solicitudes independientes: operaciones, almacén, compras y finanzas. Cada una copia
únicamente su carga de trabajo, materiales, faltas o caja, conserva la huella
aprobada y añade una huella propia del contenido. Todas nacen como borrador y no
consultan después datos vivos para reescribir su fotografía.

La bandeja filtra las solicitudes según los permisos reales de cada usuario. La
confirmación exige una nota, compara la huella mostrada, recalcula la integridad,
bloquea decisiones concurrentes y registra responsable, fecha y evento de
seguridad. Ni la generación ni la confirmación crean agendas, órdenes, reservas,
compras, pagos o previsiones.

## Corte ejecutado — Previsualización y segunda autorización

Cada solicitud confirmada puede preparar y renovar una previsualización contra el
estado vivo: operaciones recalcula capacidad, almacén existencias y reservas,
compras proveedores activos y finanzas periodos contables. La fotografía conserva
conflictos bloqueantes, huella propia, autor, fecha y una clave UUID de idempotencia.

Antes de la segunda autorización se recalculan los datos. Cualquier cambio obliga a
renovar la previsualización; tampoco se admiten contenido alterado, pestañas
obsoletas, conflictos pendientes ni que el mismo usuario que confirmó conceda la
segunda decisión. La preparación y autorización registran eventos de seguridad y
siguen sin crear ningún recurso real.

## Corte ejecutado — Ejecución final idempotente por área

La ejecución consume atómicamente la clave autorizada y vuelve a comprobar huella,
escenario, solicitud, previsualización y datos vivos. Una solicitud solo puede
ejecutarse una vez. Operaciones crea tareas de agenda vinculadas a cada oportunidad;
almacén crea reservas únicamente con instalación, almacén y disponibilidad válidos.

Compras y finanzas conservan borradores trazables dentro del resultado de ejecución,
sin emitir pedidos ni crear previsiones contables nativas. Cada resultado guarda
responsable, fecha, huella y los identificadores creados, y emite un evento de
seguridad. Los escenarios nuevos conservan además la asignación de materiales por
oportunidad e instalación para que las reservas no pierdan su destino.

## Corte ejecutado — Promoción nativa y seguimiento del resultado

Los borradores ejecutados de compras y finanzas requieren una promoción explícita
posterior. La operación vuelve a comprobar la huella de ejecución y es idempotente:
compras agrupa las faltas por proveedor recomendado y crea solicitudes de oferta en
borrador; finanzas genera cobros y pagos materiales planificados por mes. Ninguna
promoción envía solicitudes, convierte pedidos, aprueba pagos ni liquida previsiones;
cada documento entra en el circuito nativo de su área para continuar la revisión.

Tareas, reservas, solicitudes de oferta y previsiones conservan una clave foránea
indexada hacia la solicitud de planificación. La bandeja consulta sus estados vivos y
muestra completadas, bloqueadas, vencidas o sin asignar, reservas activas, consumidas,
liberadas o caducadas, y el importe y estado actual de los documentos promovidos. Así,
la evolución operativa no reescribe el escenario aprobado y un reintento no duplica
recursos.

## Corte ejecutado — Navegación, excepciones y resultado frente al plan

Cada solicitud ejecutada enlaza ahora con una vista nativa filtrada por su propia
procedencia. Operaciones muestra exclusivamente las tareas generadas, almacén abre
la pestaña de reservas incluyendo su ciclo completo, compras aísla sus solicitudes
de oferta y finanzas desplaza la vista a sus previsiones. Los cuatro módulos indican
el filtro activo, lo conservan al refinar la vista cuando corresponde y permiten
volver al conjunto general.

La bandeja destaca tareas sin asignar o vencidas y reservas activas ya caducadas.
También compara el resultado vivo con el aprobado mediante magnitudes equivalentes:
tareas creadas y terminadas, unidades reservadas y consumidas, unidades e importe
solicitados, y cobros y pagos materiales previstos. Los cálculos se obtienen de los
recursos vinculados y no modifican la huella ni la fotografía del escenario.

## Corte ejecutado — Resolución gobernada de excepciones

Las solicitudes de operaciones permiten asignar en bloque únicamente sus tareas
abiertas y todavía sin responsable. La decisión exige responsable, fecha objetivo y
nota; excluye trabajos ajenos, completados o cancelados y queda registrada como
evento de seguridad. Los técnicos pueden consultar y trabajar sus tareas, pero no
gobernar la asignación global del escenario.

Las solicitudes de almacén permiten renovar o liberar en bloque exclusivamente sus
reservas activas ya caducadas. La renovación exige una nueva fecha futura y la
liberación queda limitada a la misma procedencia. Ambas operaciones bloquean solo la
solicitud y las filas afectadas durante una transacción corta, rechazan reintentos sin
excepciones pendientes y registran actor, nota e identificadores afectados.

## Corte ejecutado — Revisiones y cierre formal del escenario

Los escenarios aprobados disponen de hitos de revisión correlativos e inmutables.
Cada revisión conserva actor, fecha, explicación, resultado actual por área,
recursos vinculados, excepciones pendientes y una huella verificable, sin modificar
la fotografía aprobada ni el estado de los recursos nativos.

El cierre exige una revisión vigente, la ejecución completa de las solicitudes de
área y la promoción de los borradores de compras y finanzas. Una confirmación
explícita permite reconocer las excepciones que aún permanezcan abiertas. El cierre
conserva responsable, fecha, nota, fotografía final y huella propia, y bloquea nuevas
revisiones sin cancelar ni reescribir tareas, reservas, documentos o previsiones ya
creados. Las operaciones usan bloqueos breves, claves foráneas indexadas y
restricciones únicas para evitar secuencias duplicadas y carreras de cierre.

## Corte ejecutado — Aprendizaje desde escenarios cerrados

Cada escenario cerrado transforma su fotografía final inmutable en una lectura
plan-real por operaciones, inventario, compras y finanzas. Las magnitudes conservan
valor planificado, observado, desviación absoluta y porcentual, unidad y severidad;
el resumen distingue métricas alineadas, en observación y significativamente
desviadas.

Las áreas con desviaciones reciben una recomendación explicada para revisar
capacidad, finalización, materiales, precios, cobros o pagos en el siguiente
escenario. La lectura referencia la huella del cierre, no hace consultas vivas y
declara expresamente que nunca aplica cambios automáticos sobre supuestos o datos
maestros.

Este corte añade también la primera instrumentación transversal de rendimiento.
Las respuestas web publican tiempos de aplicación y SQL en `Server-Timing`; las que
superan los presupuestos configurables registran únicamente ruta, método, estado,
duración, tiempo de base de datos, tamaño y correlación. Así se podrá priorizar con
datos reales sin guardar payloads ni información del cliente.

## Corte ejecutado — Carga progresiva del panel

El panel inicial ya no consulta ni serializa el inventario completo de instalaciones
para construir el mapa, ni descarga automáticamente su motor cartográfico de cerca
de 1 MB. Las métricas y la agenda aparecen primero; una acción explícita obtiene los
datos mediante un endpoint autorizado y carga el módulo visual en ese momento. La
intención por teclado o puntero precarga únicamente el código para reducir la espera
sin anticipar datos sensibles.

El payload cartográfico se comparte durante 30 segundos para absorber aperturas y
refrescos próximos. El sondeo periódico del resumen continúa siendo ligero y el mapa
solo se actualiza después de que la persona lo haya abierto. La interfaz conserva
estados bilingües de carga, error y reintento, navegación por teclado y una altura
adaptada a móvil.

## Corte ejecutado — Calibración versionada entre escenarios

Los cierres inmutables ya pueden analizarse de forma agregada por línea de negocio,
área y métrica. El sistema exige al menos tres escenarios monorrama comparables,
una desviación mínima del 10 % y una dirección coincidente en el 75 % de la muestra;
los escenarios mixtos, las métricas sin base porcentual y los patrones insuficientes
no generan propuestas.

Cada patrón válido crea una propuesta persistente e idempotente con versión, tamaño
de muestra, consistencia, desviación media, totales plan-real y huellas de todos los
cierres de origen. Una nueva evidencia produce una nueva versión sin reescribir las
anteriores. Administración puede aceptarla o descartarla con una nota obligatoria;
la decisión, el responsable y la evidencia quedan auditados. Incluso aceptada, la
propuesta nunca modifica supuestos, recursos ni datos maestros automáticamente.

## Corte ejecutado — Referencias de calibración aplicadas por una persona

Aceptar una propuesta exige ahora fijar un valor de referencia válido para el
supuesto relacionado: horas por oportunidad, porcentaje de material sin propuesta
confirmada o días de cobro. La aceptación sigue sin cambiar ningún escenario. En el
formulario de uno nuevo, Administración ve el valor actual, la referencia y su
diferencia, y debe elegir expresamente «usar referencia».

La referencia solo puede utilizarse si toda la cartera seleccionada pertenece a su
misma línea de negocio. Cambiar las oportunidades o editar manualmente el supuesto
la deselecciona. El servidor vuelve a verificar estado aceptado, rama y coincidencia
exacta del valor; al congelar, incorpora a la fotografía la propuesta y versión, la
huella de evidencia, el supuesto, el valor anterior y el aplicado. Así el efecto se
podrá evaluar después sin alterar ni perder el origen de la decisión.

## Corte ejecutado — Evaluación del efecto de las calibraciones

Los escenarios cerrados que aplicaron una referencia pueden compararse ahora con el
patrón inmutable que la originó. El sistema exige que propuesta, huella, área,
métrica y unidad sigan coincidiendo; calcula desviación original, desviación
observada y mejora absoluta en puntos porcentuales, y conserva los valores plan-real
y la huella del cierre dentro de una evaluación propia.

Cada horizonte genera como máximo una evaluación idempotente y cada propuesta
mantiene su secuencia versionada. Una reducción clara recomienda conservar, un
empeoramiento claro retirar y la zona intermedia revisar. Administración decide
entre esas tres opciones con nota obligatoria. La recomendación y la decisión quedan
auditadas, pero ninguna modifica la propuesta aceptada, su valor ni el escenario ya
cerrado.

## Corte ejecutado — Core Web Vitals propios y respetuosos con la privacidad

La plataforma puede medir LCP, INP y CLS reales por pantalla Inertia y clase de
dispositivo. La captura se activa por muestreo configurable, respeta Do Not Track y
carga la librería de medición de forma diferida. Solo conserva el nombre técnico de
la pantalla, métrica, valor, variación, dispositivo, tipo de navegación, despliegue
y fecha; no almacena URL, parámetros, usuario ni dirección IP. El servidor calcula
la clasificación contra los umbrales estándar, valida rangos y limita la ingestión.

Las muestras caducan automáticamente a los 90 días. El comando
`performance:web-vitals-report` resume por pantalla, métrica y dispositivo los
percentiles p50, p75 y p95 y el porcentaje saludable, con ventana y muestra mínima
configurables. La siguiente optimización se elegirá cuando producción aporte una
muestra suficiente, evitando conclusiones basadas en visitas aisladas.

## Corte ejecutado — Gobierno agregado de versiones de calibración

Las calibraciones aceptadas agregan ahora sus evaluaciones humanas decididas en
revisiones inmutables y versionadas. Cada revisión exige al menos tres resultados,
conserva sus huellas y decisiones, calcula la distribución entre mantener, revisar
y retirar, y solo recomienda una dirección cuando alcanza un 75 % de consistencia;
los patrones mixtos se declaran como evidencia insuficiente.

Administración decide expresamente si mantiene activa la referencia, la sustituye
por una versión aceptada más reciente de la misma serie o la bloquea por evidencia
insuficiente. La sustitución marca las versiones anteriores como no utilizables en
escenarios nuevos y conserva el vínculo con la sucesora. Ninguna recomendación se
aplica sola ni modifica escenarios congelados o cerrados, cuyos valores, versiones
y huellas permanecen intactos.

## Corte ejecutado — Formularios base y naturaleza del cliente

Clientes e instalaciones comparten ahora un armazón de formulario reutilizable:
secciones con título y ayuda, resumen accesible de validación, espaciado coherente,
estado de procesamiento y acciones persistentes que ocupan todo el ancho en móvil.
La nueva base reduce diferencias de interacción sin acoplar la lógica propia de
cada módulo.

El formulario de cliente reacciona al elegir particular, empresa, comunidad u
organismo público. Las entidades jurídicas muestran y exigen razón social e
identificación fiscal junto a la persona de contacto principal; un particular no
arrastra una razón social anterior. El servidor aplica las mismas reglas que la
interfaz y mantiene compatibilidad con las actualizaciones parciales antiguas. Los
textos y ayudas incorporados en cliente e instalación tienen versión completa en
español e inglés.

## Corte ejecutado — Propuestas y gastos sobre el sistema común

La edición de propuestas separa ahora contexto, aceptación y pago, partidas,
resumen comercial y trazabilidad de la revisión. Conserva las líneas de catálogo,
los componentes personalizados de hasta cinco niveles, el cálculo de totales y el
borrador previo al envío, pero presenta los errores de todo el documento en un
resumen común y mantiene la acción principal accesible en móvil.

El alta de gasto organiza documento y proveedor, desglose fiscal, retención y
totales, justificantes y notas. La acción de registro permanece visible durante el
desplazamiento y los campos fiscales conservan sus errores individuales. Los dos
flujos, incluidos estados, ayudas y controles complejos de componentes, responden
ahora al selector temporal de español o inglés.

## Corte ejecutado — Identidad fiscal, representantes y contactos

La ficha del cliente distingue ahora identidad operativa e identidad de
facturación sin obligar a duplicar datos: los campos fiscales vacíos heredan los
datos generales. También registra plazo de pago, dirección fiscal independiente
y un contacto de facturación que queda congelado junto a cada nueva propuesta,
documento de venta o factura recurrente.

Los contactos pueden asumir varias responsabilidades —representación legal,
facturación, comercial, técnica o administración de fincas—, identificarse como
firmantes autorizados y editarse desde la propia ficha. El servidor exige correo
para facturación y documento más representación legal para un firmante. Siempre
se conserva exactamente un contacto principal mientras existan contactos, incluso
al eliminar el vigente, y las fusiones de duplicados preservan los nuevos datos.

## Corte ejecutado — Plazos de pago comerciales

El plazo definido en la ficha del cliente deja de ser meramente informativo. Una
propuesta nueva lo utiliza para el vencimiento de su anticipo; cambiar de cliente
actualiza la sugerencia y sigue permitiendo un ajuste explícito. Las facturas
directas calculan su vencimiento desde la fecha de emisión y recalculan la
sugerencia al cambiar cliente o fecha.

Las facturas creadas desde una propuesta aceptada toman el plazo de la instantánea
fiscal de la propuesta, no el valor actual del cliente. Así, un cambio contractual
posterior no altera las condiciones de una oferta ya emitida. El servidor aplica
los mismos valores aunque un cliente API omita el vencimiento y conserva 30 días
como respaldo para registros históricos sin plazo.

## Próximo corte recomendado

### Corrección transversal — pantallas por área y entorno local (12/09/2026)

Se incorpora la petición de separar las pantallas interiores, conservando el
sidebar actual y el programa fiscal. Primer corte local: Atención al cliente,
Mantenimiento, Activos y Contratos y servicios tienen componentes de página y
breadcrumbs propios. Calidad del servicio elimina la dependencia visual de
posventa. Se retira la barra transversal que agrupaba las cinco áreas.

Los formularios y tipos compartidos se reutilizan sin duplicar entidades:
mantenimiento prioriza visitas/materiales y contratos muestra vencimientos,
cuotas y renovaciones; los indicadores ya se solicitan por contexto. Pendiente
ampliar esta separación al resto de áreas, separar los formularios largos por
responsabilidad y validar los flujos con datos y a tamaños móviles estrechos.

PostgreSQL local responde desde Laravel y el contenedor, con volumen persistente.
Se corrige `APP_URL` al puerto local 8000. La documentación operativa está en
[PostgreSQL local](postgresql-local.md), sin contraseñas versionadas.
No hay publicación a producción en este corte ni cambios al calendario fiscal.

Validación: 535 pruebas / 7.107 aserciones, TypeScript, catálogo bilingüe y build
correctos. Revisión visual en la sesión local de Safari de las áreas separadas
con los datos disponibles (sin registros de planes/activos); no sustituye el
ensayo pendiente con registros reales y pantallas móviles. Las guías React y
PostgreSQL orientaron la reutilización de componentes y la comprobación del
entorno sin recrear ni borrar la base.

### Siguiente corte fiscal

**FIN-01 — Integridad de facturación**, conforme a la prioridad fiscal acordada
el 12/09/2026: reproducir y cubrir las emisiones concurrentes, congelar el emisor
fiscal al emitir y utilizar la identidad histórica del proveedor en los libros.
Tres incrementos implementados: revalidación bajo bloqueo al emitir, editar y
borrar; snapshot del emisor en emisión directa/rectificativa y anticipo; identidad
histórica del proveedor en los libros. Las regresiones cubren peticiones obsoletas
y la denegación de mutaciones al perfil de consulta financiera. Pendiente:
pruebas concurrentes con conexiones PostgreSQL independientes. Emitir y preparar
rectificativas ya tienen permisos propios con migración compatible de perfiles
y excepciones (13/09/2026); quedan consulta, cobros, borradores y revisión del
circuito automático de anticipos. No activar todavía remisiones a AEAT ni cambiar documentos
emitidos históricos.

Se conserva a continuación del programa fiscal el corte anterior: extender la
trazabilidad de órdenes de Ingeniería a reprogramaciones/cancelaciones y a la
sustitución explícita de órdenes canceladas. Mantener las mediciones en
producción con `Server-Timing` y percentiles p75, aplicadas ahora también a
facturación, libros y conciliación.

## Corte ejecutado — Favoritos y accesos recientes personales

El sidebar permite añadir y quitar la sección actual de favoritos y recuperar las
cinco últimas secciones visitadas. La selección se guarda por usuario en servidor
para conservarla entre sesiones y dispositivos, con presentación común en móvil
y escritorio y etiquetas en español e inglés.

Solo se aceptan destinos presentes en la navegación autorizada. Los accesos que
pierden autorización se eliminan al volver a cargar el área privada, y los datos
brutos no se exponen en el objeto de usuario. Las precargas no registran visitas;
las recargas de la misma sección no generan escrituras. La modificación de
favoritos es idempotente y las actualizaciones concurrentes se serializan.

La conexión revisable entre Ingeniería y Planificación se completa en el corte siguiente.

## Corte ejecutado — Solicitud técnica de planificación

Un expediente aprobado y vinculado a un proyecto puede solicitar planificación
con una nota obligatoria. Operaciones recibe su alcance, solución, riesgos y
normativa en la bandeja de solicitudes, y acepta o rechaza con justificación.
Ingeniería muestra la decisión, los responsables y sus fechas en el mismo expediente.

El servidor comprueba permisos, versión e integridad del contenido aprobado al
solicitar y revisar, bloquea solicitudes duplicadas y decisiones repetidas, y
registra cada acción en el historial. La aceptación no programa recursos ni
genera órdenes, compras o reservas. Las solicitudes rechazadas conservan su
decisión final; la reapertura con revisiones será un incremento explícito.

La interfaz bilingüe reutiliza un componente adaptable entre ambas áreas.
El siguiente corte incorpora fecha, responsable y horas sobre las solicitudes
aceptadas, manteniendo el seguimiento de rendimiento y el resto del roadmap.

## Corte ejecutado — Propuestas de programación técnica

Operaciones propone fecha, responsable y horas estimadas sobre una solicitud
técnica aceptada. La propuesta se somete a aprobación o rechazo con nota; cada
alternativa posterior a un rechazo crea un registro nuevo y conserva las
decisiones anteriores. Ingeniería puede consultar este historial en su expediente.

El servidor controla permisos, versión técnica, propuesta abierta e integridad
de los datos antes de aprobar; rechaza fechas pasadas y esfuerzos fuera del
intervalo de 0,25 a 24 horas en incrementos de 15 minutos. Las decisiones se
registran con autor y fecha y se reflejan en el historial del expediente.

La fecha aprobada representa una intención de programación: todavía no bloquea
agenda. El siguiente corte comprueba ausencias y solapes antes de crear una orden
revisable. La interfaz comparte formularios
adaptables y traducción completa entre Ingeniería y Planificación.

## Corte ejecutado — Disponibilidad por franja horaria

Una propuesta aprobada permite comprobar una hora de inicio usando sus horas
estimadas. Se contrastan disponibilidad del perfil de servicio, capacidad diaria,
órdenes existentes, ausencias y vigencia laboral cuando existe ficha de empleo.
La carga incluye los tramos de órdenes que comienzan la jornada anterior.
Los horarios incompletos y la falta de capacidad configurada bloquean el resultado.

Las ausencias aprobadas bloquean y las pendientes avisan, sin exponer sus motivos.
La consulta valida permisos, versión y huella de la propuesta, no reserva recursos
y presenta hora de comprobación y zona horaria. Cambiar la hora limpia el resultado.
La creación de la orden repite la comprobación dentro de su transacción;
un resultado favorable por sí solo no constituye una reserva ni autorización.

## Corte ejecutado — Orden operativa desde Ingeniería

Una propuesta aprobada con disponibilidad favorable permite crear explícitamente
una orden planificada. La transacción bloquea propuesta, responsable y referencias
laborales, revalida agenda y ausencias y aplica habilidades, zona y controles
financieros mediante el circuito nativo de órdenes. Las ausencias pendientes
deben resolverse antes de crear trabajo, aunque la consulta previa solo avise.

La orden conserva el alcance técnico, checklist y condiciones de su plantilla;
actualiza la planificación del proyecto, genera su actividad y aplica las reservas
y notificaciones habituales. La pantalla informa de estos efectos antes de crearla.
La propuesta guarda orden, actor, fecha y hora inicial, y el expediente registra
el evento. Los reintentos devuelven la misma orden y una hora distinta se rechaza.
Una cancelación posterior no permite recrearla implícitamente.

Se completa así el recorrido de aprobación técnica, solicitud, propuesta,
disponibilidad y creación operativa. El siguiente incremento enlazará también
reprogramaciones y cancelaciones con el expediente de origen.

## Corte ejecutado — Expediente técnico gobernado de Ingeniería

Ingeniería deja de depender de notas libres dentro de la instalación. Cada
estudio, cálculo, diseño o informe técnico dispone de código ENG, línea de
negocio, alcance, condiciones del emplazamiento, cálculos, solución propuesta,
riesgos, normativa y conclusiones. Puede vincularse a una oportunidad, a un
proyecto o a ambos, y el servidor impide asociar una oportunidad a un proyecto
distinto.

El ciclo separa borrador, revisión, aprobación y entrega a ejecución. Cada cambio
del borrador crea una versión inmutable con autor, motivo y huella SHA-256; la
aprobación y la entrega comprueban la versión y huella abiertas para evitar
decisiones sobre contenido obsoleto. La entrega exige un proyecto y solo registra
el hito gobernado: no cambia el estado de la instalación ni crea órdenes de
trabajo, compras o reservas.

La ficha muestra el contenido técnico, versiones y trazabilidad completa de
eventos y responsables. El formulario usa el sistema visual común, los diálogos
se adaptan a móvil y las fichas largas aplican renderizado diferido. Los perfiles
con consulta de instalaciones pueden leer ENG; solo quienes gestionan
instalaciones pueden editar o decidir. Los expedientes se incorporan también a
la búsqueda global y sus resultados enlazan directamente a la ficha resaltada.
Todo el flujo está cubierto en español e inglés.

## Corte ejecutado — Dominios de servicio y carga contextual

La antigua pantalla única de posventa se divide en cuatro accesos estables sin
duplicar registros ni reglas: Atención al cliente abre tickets y SLA;
Mantenimiento abre planes preventivos y correctivos con capacidad; Activos abre
el parque instalado y sus garantías; Contratos y Servicios abre cobertura,
renovaciones, facturación recurrente y economía del servicio. AST, MNT y CTR se
incorporan así al mismo nivel que el resto de áreas objetivo.

Cada URL solicita únicamente su contexto. La entrada de tickets ya no serializa
planes, garantías, previsión de capacidad ni economía; Activos tampoco carga el
histórico contractual, y los cálculos de capacidad y rentabilidad se ejecutan
solo en Mantenimiento y Contratos respectivamente. Los formularios y acciones
siguen utilizando el mismo ciclo de vida gobernado, por lo que no aparecen copias
divergentes de un contrato o plan.

Activos presenta además un inventario responsive de los equipos instalados con
estado, modelo, serie, intervenciones, último servicio y garantía, enlazado con la
ficha de instalación. Las garantías serializadas abandonan la tabla rígida y se
editan mediante fichas adaptables. Las nuevas rutas heredan el permiso operativo,
se prueban también por acceso directo y conservan traducción completa en español
e inglés. Ingeniería no se publica todavía: sus notas técnicas actuales no
constituyen el expediente versionado y auditable que exige esa área.

## Corte ejecutado — Primera migración del sidebar a las 20 áreas

La navegación deja de concentrar clientes, oportunidades, propuestas,
instalaciones, catálogo y compras en tres bloques genéricos. Cada flujo existente
se presenta ahora dentro de su área funcional y con su código estable: PTY, CRM,
SAL, PRJ, PLN, OPS, PUR, INV, FIN, ACC, HRM, DOC, BI, QMS, CS y SYS. Los grupos
vacíos se eliminan después de aplicar permisos, por lo que ningún perfil descubre
un área o una URL que no pueda visitar.

Proveedores dispone de un acceso semántico propio dentro de Personas y Empresas,
aunque conserva el formulario y controlador común del catálogo para evitar
duplicación. Productos y servicios permanece en Inventario. Este patrón permite
migrar progresivamente rutas antiguas sin romper marcadores ni enlaces internos.
Los códigos se transportan desde el servidor hasta el sidebar, se muestran en la
jerarquía expandida y también contextualizan los tooltips del modo compacto.

Las pruebas cubren tanto la composición exacta de las áreas según permisos como
la denegación por URL directa y las dos entradas semánticas del catálogo. La
traducción incorpora todos los títulos nuevos para mantener íntegramente español
e inglés durante la transición.

## Corte ejecutado — Productos y documentos de compra unificados

El maestro de productos y servicios separa identidad, precios y planificación,
ramas de negocio, composición reutilizable e inventario. Los errores de campos y
componentes aparecen en un resumen común, la acción de guardado permanece
accesible y el diálogo se adapta a la altura y anchura real del dispositivo.

El alta de solicitudes de oferta y pedidos comparte el mismo patrón con bloques
de cabecera, líneas y notas. Las líneas abandonan la tabla rígida de 60 rem y se
editan como fichas sin duplicar campos entre móvil y escritorio; muestran el total
calculado, permiten añadir o retirar partidas y mantienen visibles todos sus
errores. El total estimado y la cantidad de líneas acompañan a la acción final.

## Corte ejecutado — Formulario y dirección de proveedores

El alta y la edición del proveedor ya usan el mismo sistema visual que clientes,
instalaciones, propuestas y gastos: secciones de identidad, dirección y pago,
resumen accesible de errores y acción principal persistente. País, provincia,
municipio, localidad y código postal reutilizan el catálogo geográfico común y
reconstruyen correctamente sus listas al volver a editar.

El selector mantiene el código ISO que exige el maestro de proveedores sin
mostrarlo como una etiqueta técnica, y la localidad se incorpora tanto a la ficha
como a la instantánea histórica de compras. En móvil, el listado deja de depender
de una tabla ancha y presenta fichas completas con las mismas acciones autorizadas.

## Corte ejecutado — Contactos e identidad histórica de proveedores

La ficha de inteligencia de proveedor admite múltiples contactos con
responsabilidades explícitas de compras, facturación, logística, calidad,
soporte técnico o representación legal. Puede señalarse un contacto principal y
un firmante autorizado; el servidor valida sus datos y promociona otro contacto
si se elimina el principal.

Cada solicitud de oferta, pedido, factura o rectificativa de compra conserva una
instantánea de razón social, NIF, dirección, condiciones de pago, cuentas
bancarias y contactos relevantes. Los documentos derivados heredan la instantánea
de su origen, y tanto la ficha como el PDF utilizan esa identidad histórica aunque
la ficha maestra del proveedor cambie posteriormente.

## Corrección transversal — idioma temporal de la plataforma

La cabecera privada permite seleccionar Español o English sin modificar el
perfil permanente del usuario. La elección se valida en servidor, permanece
solo en la sesión activa y actualiza el idioma de Laravel, los mensajes
traducibles, los metadatos de accesibilidad y las propiedades compartidas con
la interfaz. Cuando falte una cadena se conserva el texto de respaldo, de modo
que el selector puede convivir con la traducción progresiva de cada sección sin
mostrar claves técnicas ni bloquear la navegación.

### Corte completado — circuito comercial bilingüe

Propuestas, documentos de venta y el flujo operativo de pedidos, albaranes,
facturas y faltas de stock disponen ya de terminología coherente en español e
inglés. La localización incluye títulos de página, campos y ayudas de formularios,
estados, acciones, mensajes vacíos y textos dinámicos con cantidades o referencias.
La interfaz utiliza **propuesta** para la oferta comercial, **pedido** para el
documento de venta previo al albarán y **factura rectificativa** para los abonos,
evitando traducciones literales incompatibles con el uso administrativo español.

### UI-HOME — Inicio financiero, 06/10/2026

Referencia: «ChatGPT Image 6 Oct 2026, 06_54_00.png». Inicio financiero por
permiso `view-finance`, sidebar contable común, cabecera con ejercicio, tarjetas,
gráfico mensual, estado, saldos, accesos, últimos asientos/documentos, conciliación
y actividad contable. El mapa y la agenda permanecen en «Resumen operativo»;
los perfiles sin acceso financiero mantienen su inicio operativo.

Contratos aditivos en `FinancialOverview` y resumen de solo lectura en
`FinancialDashboardSummary`. Ingresos/gastos/resultados proceden de líneas
contabilizadas, excluyendo cierre; comparación con el mismo periodo anterior,
sin porcentaje si no existe base. Meses futuros se muestran sin valores. Saldos
son movimientos contables del ejercicio, incluido asiento de apertura cuando
exista: 57, 430, 400/410 y 472/477/4700/4750; no sustituyen extractos bancarios.
La fecha es real, el porcentaje indica avance del calendario y no porcentaje de
trabajo terminado. Documentos y accesos respetan permisos de sus fuentes.

| ID | Capacidad y estado | Dependencias y criterio de aceptación |
| --- | --- | --- |
| UI-HOME-01 | IVA a ingresar: contrato nullable y tarjeta preparada; pendiente | Conectar cálculo fiscal autorizado del periodo/modelo 303 con periodo y estado declarativo explícitos. No equiparar el saldo contable de IVA con cuota a ingresar; contrastar rectificaciones y compensaciones |
| UI-HOME-02 | Cola de documentos por procesar: contador nullable; pendiente | Definir estados de recepción, extracción, validación y contabilización, permisos y fuentes. Contador real sin duplicados; distinguir indisponible de cero |
| UI-HOME-03 | Tareas y vencimientos: conciliación bancaria real implantada; resto pendiente | Agregar revisión de facturas, modelos tributarios, cierre mensual y provisiones desde fuentes autorizadas. Contrato de tarea con enlace, cantidad y fecha nullable preparado; vencimientos reales y acciones persistentes antes de permitir completar tareas |
| UI-HOME-04 | Actividad reciente: contabilización real implantada; agregado pendiente | Incorporar facturas, cobros/pagos e informes a partir de eventos auditados. Actor, fecha y destino con permisos de cada fuente; no exponer datos privados de auditoría |
| UI-HOME-05 | Documentos recientes: gastos, facturas de venta y compra autorizadas implantadas; otros pendientes | Incorporar nóminas, adjuntos/cola y estados de procesamiento definidos en UI-HOME-02. No llamar «Procesado» a un documento comercial emitido/borrador; ordenar fuentes con fechas e identidad estable |
| UI-HOME-06 | Búsqueda: buscador global existente conservado; alcance contable pendiente | Extender endpoint a cuentas, asientos y documentos con permisos y navegación a detalle. Mantener descripción de alcance actual hasta disponer de resultados financieros |
| UI-HOME-07 | Accesos rápidos: destinos existentes habilitados por permiso; libros oficiales/informes pendientes | Reutilizar índices pendientes UI-SIDEBAR-03. Nuevo asiento abre formulario sin contabilizar; entrada concreta enlaza al detalle. No duplicar etiquetas para destinos inexistentes |
| UI-HOME-08 | Ejercicio y empresa: ejercicio seleccionable; cambio de empresa pendiente | Cambiar año actualiza todo el resumen y conserva contexto; ejercicio no configurado señalado; multiempresa depende de UI-SIDEBAR-04. No mostrar roles inventados ni una empresa ficticia |
| UI-HOME-09 | Saldos: alcance contable explícito implantado; conciliación ampliada pendiente | Validar integridad de aperturas, cobertura de subcuentas/proveedores de inmovilizado y periodos cerrados; enlazar tesorería con extractos conciliados si se quiere saldo disponible. No considerar ausencia de apertura como saldo real de banco |
| UI-HOME-10 | Verificación e integración | Compilación, tipos, formato/lint y pruebas de cálculos, periodos, permisos, vacío e indisponible. Comparar referencia en escritorio/móvil autenticados y registrar publicación en develop separadamente de trabajo local |

Comprobación local: Safari autenticado muestra Inicio con el sidebar contable,
cuatro métricas y paneles completos en escritorio; se conserva el tema oscuro
seleccionado por el usuario. Comprobado responsive a 402 px; cabecera adaptada, tablas con desplazamiento interno. Pendiente comparación en tema claro.
Suite local: 743 pruebas, 738 correctas, 5 omitidas, 10.977 aserciones;
compilación, TypeScript, ESLint de archivos modificados, Pint y catálogo ES/EN.
Enlaces verificados en Safari: alta manual abre formulario y el enlace a un
asiento selecciona su detalle. No se ha enviado ningún formulario contable.
Los documentos de Gastos conservan su moneda original al mostrar importes;
no se presentan como euros ni se convierten con un cambio supuesto.

### UI-SIDEBAR-CANONICAL — Arquitectura definitiva, 06/10/2026

Sustituye la organización plana de UI-SIDEBAR: fuente canónica en
`WorkspaceNavigation::definition()`, filtrada con los gates existentes. Inicio
más nueve módulos y 30 secciones; escritorio, tablet y móvil consumen la misma
respuesta autorizada. Preferencias locales por usuario; la ruta activa abre su
módulo. Los informes, plantillas, herramientas auxiliares y favoritos conservan
sus rutas y pasan a navegación interna. No se han publicado estos cambios.

| Capacidad | Estado / dependencia / aceptación |
| --- | --- |
| Navegación canónica | Implantada: Comercial (CRM, Clientes, Presupuestos); Proyectos (Proyectos, Instalaciones, Postventa); Operaciones (Planificación, Órdenes de trabajo, Agenda); Almacén y compras (Productos, Inventario, Proveedores, Compras); Facturación (Facturas de clientes, Facturas de proveedores, Cobros y pagos); Contabilidad (nodo padre navegable a Vista general; subsecciones Asientos, Plan contable, Informes contables, Libros oficiales); Finanzas (Tesorería, Bancos y conciliación, Previsiones); Fiscal (Impuestos, Modelos, Periodos fiscales); Empresa (Personal, Documentos, Configuración) |
| Registro de proyectos | Preparado con acceso a expedientes técnicos; pendiente entidad de proyecto independiente, permisos y relación con instalaciones/expedientes; validar ciclo completo sin duplicación |
| Agenda | Preparada con enlace al resumen operativo existente; pendiente agenda independiente, calendario real y permisos de eventos |
| Asientos | Actualizado localmente el 23/10/2026: listado con filtros/búsqueda/orden/paginación backend y ficha completa; creación/edición de borradores y contabilización con decimales exactos. Plantillas/periódicos existentes conservados; importación pendiente. Véase UI-ACC-04/05/06/25. |
| Informes | Diario, Mayor, situación, resultados, sumas/saldos y terceros existentes; patrimonio neto y flujos de efectivo pendientes de fuentes contables, métodos de cálculo y contraste con ejercicios cerrados |
| Libros oficiales | Vista implantada localmente con cinco tarjetas y pestañas; consultas Diario/Balance y libros de IVA existentes. Generación oficial, versiones, descargas de artefactos y legalización pendientes; formatos e integridad requieren dominio propio. Libros de IVA no sustituyen libros mercantiles. Véase UI-ACC-16/17/18/19. |
| Facturación | Conserva documentos de ventas y gastos existentes; pendiente índice dedicado de facturas de clientes/proveedores y cobros/pagos con filtros, vínculos y estados reales |
| Periodos fiscales | Vista implantada localmente: ejercicios reales y periodos trimestrales únicamente con censo vigente que confirme 303 trimestral y ejercicio natural. Pendientes entidad/calendario por impuesto y cierre independiente; véase UI-FISC-15/16/17/18. |
| Documentos de empresa | Base de conocimiento conservada; pendiente índice documental corporativo, adjuntos, clasificación, búsqueda y permisos por documento |
| Empresa y ejercicio | Pie usa contexto real, arquitectura existente conservada; multiempresa y selector completo dependen de UI-SIDEBAR-04. No se ofrecen empresas ficticias |
| Validación | Rutas existentes preservadas; hubs rechazan secciones no autorizadas; comprobar navegación profunda, persistencia, escritorio y drawer tablet/móvil. Entrega local sin commit, push ni merge |

Validación local de este corte: 740 pruebas correctas, 5 omitidas, 11.367
aserciones; 11 aserciones frontend de navegación, TypeScript, ESLint dirigido,
Pint, catálogo ES/EN y build correctos. Safari autenticado verificó el árbol y
el despliegue de Contabilidad. Corrección de contraste en tema claro aplicada;
verificación visual final de esta corrección y del drawer móvil/tablet pendiente
por uso concurrente de Safari. Informe: `docs/sidebar-navigation-review.md`.

### UI-SHELL — Layout general aprobado, 06/10/2026

Consolidación del layout privado existente, sin alterar la arquitectura canónica
del sidebar. `AppShell`/`AppSidebarLayout` integran sidebar y área principal;
`AppSidebarHeader` es la topbar común. `PageShell` admite full, standard, focused
(y formularios) y master-detail; no existe max-width universal. `PageHeader`
recibe breadcrumbs, título, descripción, metadatos, acciones y navegación
secundaria. Las tabs internas consumen la navegación autorizada existente y
no duplican los módulos principales. Scroll de documento, sidebar fijo,
topbar sticky, tablas con viewport local y safe areas declaradas.

Migración: Inicio financiero y operativo; páginas contables (diario/asientos,
mayor, saldos, balances, resultados, mapeos); plan contable; plantillas/periódicos;
hubs de vista general, informes y libros oficiales; formulario de cliente en
modo focused. Las páginas privadas restantes heredan la topbar/shell y los
usuarios de PageShell/PageHeader reciben la API común. Portales, páginas públicas
y autenticación conservan sus layouts especiales.

| ID | Estado / dependencia / aceptación |
| --- | --- |
| UI-SHELL-01 | Implantado: topbar compacta, acciones de página, breadcrumbs discretos, tabs con overflow horizontal, modalidades de contenido y tokens limitados al shell. Mantener contrastes y probar acciones reales sin alterar sus permisos |
| UI-SHELL-02 | Búsqueda existente reutilizada: clientes, oportunidades, instalaciones/expedientes, órdenes, ventas, compras y proveedores por gates; ⌘/Ctrl+K, combobox, flechas, Enter y Escape, diálogo móvil. Pendiente añadir presupuestos, productos, asientos y documentos con fuentes/permisos reales; no crear índices ficticios. Una command palette de acciones/navegación es evolución pendiente, no backend implantado |
| UI-SHELL-03 | Selector de ejercicio trasladado al pie del sidebar, conservando ruta/filtros. Empresa real conservada; cambio de empresa depende del contexto multiempresa anterior. Idioma, favoritos y Arevia siguen disponibles en herramientas, sin barras permanentes duplicadas |
| UI-SHELL-04 | Asientos: acciones existentes y CSV filtrado integrados en PageHeader; nuevo asiento mantiene formulario/backend y requiere manageAccounting/ejercicio abierto; tabs de Todos/Borradores/Periódicos/Plantillas. Importación preparada como capacidad no disponible (UI-SIDEBAR-CANONICAL), sin botón funcional falso |
| UI-SHELL-05 | Drawer único por debajo de 1024 px; topbar móvil por debajo de 640 px; acción contable principal inferior y acciones secundarias en sheet. Tablas existentes conservan scroll horizontal; listas/cards móviles específicas se abordarán por módulo, sin reducir columnas a texto ilegible |
| UI-SHELL-06 | Verificado con sesión autenticada en navegador independiente: escritorio 1440×900, iPad 834×1112 y móvil 390×844; drawer, Escape, búsqueda, menús, acciones y ausencia de overflow global. Ejercicio conservado entre Asientos y Periódicos. Sin errores ni warnings de consola. Informe: docs/app-shell-review.md |

La validación visual pendiente del corte anterior UI-SIDEBAR queda resuelta en
UI-SHELL-06: contraste del sidebar y drawer comprobados en navegador independiente.

### UI-HOME — Inicio definitivo, 06/10/2026

Inicio reutiliza el shell aprobado y FinancialDashboardSummary existente. Se
implanta bienvenida dinámica sin breadcrumbs, cuatro KPI, gráfico mensual
Recharts con tabla alternativa, estado real del ejercicio, saldos, accesos a
acciones autorizadas y documentos/tareas/actividad en composición 2:1:1.
En móvil: KPI en una columna, tareas antes de documentos y lista documental
compacta. La vista operativa se conserva para perfiles sin view-finance.
No se cambian sidebar, routing, modelos contables ni dependencias.

| ID | Estado / dependencias / aceptación |
| --- | --- |
| UI-HOME-01 | Implantado: datos contables reales por ejercicio y corte temporal; comparación previa sin divisor válido devuelve null. Verificar cuentas de ingreso/gasto, exclusión del cierre y ausencia de cifras del mockup |
| UI-HOME-02 | Implantado: fechas y progreso diario a partir de FiscalYear, limitado a 0–100; sin ejercicio configurado, fechas/progreso no disponibles. Prueba de periodo personalizado, antes y después del mismo |
| UI-HOME-03 | Pendiente conexión del KPI IVA a ingresar: existen VatReport, VatSettlement y Model303Preview, pero no un importe fiscal validado/periodo elegido en el contrato de Inicio. Definir periodo, procedencia y distinción de estimación frente a declaración; reutilizar fuentes existentes sin cargar libros/documentos completos en cada apertura. Aceptar con trazabilidad y sin confundir saldo 472/477 con deuda a ingresar |
| UI-HOME-04 | Pendiente contador unificado de documentos por procesar: definir fuentes, estados y permisos de gastos, ventas y compras; evitar doble conteo. Mantener null (capacidad no integrada), diferenciándolo de cero documentos consultados |
| UI-HOME-05 | Parcial implantado: tareas reales de conciliación bancaria. Otras obligaciones, revisiones y vencimientos dependen de fuentes y permisos propios; aceptar con enlaces a acciones reales, sin task manager nuevo ni checkboxes que aparenten completar tareas |
| UI-HOME-06 | Parcial implantado: actividad real por posted_at de asientos. Extensión a cobros, pagos y documentos depende del audit log/eventos existentes, permiso por evento, orden temporal y deduplicación; no generar un segundo historial |
| UI-HOME-07 | Pendiente Nuevo proyecto: no hay creación de entidad de proyecto independiente. Depende de UI-SIDEBAR-CANONICAL. Se omite la acción; no se etiqueta como proyecto una instalación para rellenar el diseño |
| UI-HOME-08 | Deuda detectada: el P&G existente consulta el año completo sin filtro posted, mientras Inicio conserva posted hasta as_of. Reutiliza la misma convención de signo/tipo de cuenta y exclusión del cierre, pero pueden diferir por borradores/fechas futuras. Armonizar posteriormente el alcance en una fuente contable única y contrastar ambos informes con fixtures; no rehacer Contabilidad en esta fase |
| UI-HOME-09 | Contexto actual de una empresa: nombre real dinámico; los datos pertenecen al ERP actual, sin aislamiento multiempresa ficticio. Selección/filtrado multiempresa depende de UI-SIDEBAR-04 y contexto autorizado de empresa |
| UI-HOME-10 | Rendimiento: listas limitadas a cinco por fuente y relaciones eager; agregación contable existente por cuenta/fecha, doce valores mensuales en props. Revisar crecimiento de esa agregación con profiling antes de introducir cache o resumen mensual. Carga actual síncrona de Inertia: no skeleton artificial; errores aislados/reintento por widget dependen de una futura carga parcial real |
| UI-HOME-11 | Verificación técnica: 45 tests de Dashboard/FinancialDashboard correctos (457 aserciones), incluyendo privacidad en reload parcial, fuentes, comparativas y progreso. TypeScript, ESLint dirigido, i18n y build comprobados; visual responsive e informe en docs/home-dashboard-review.md |


### UI-COMMERCIAL — Dashboard comercial definitivo, 06/10/2026

Página independiente `/commercial`; conserva CRM, Clientes y Presupuestos y el shell canónico. Datos agregados con permisos por dominio, ámbito propio heredado de AnalyticsFilter y periodos reales. Informe: docs/commercial-dashboard-review.md.

| ID | Estado / dependencia / aceptación |
| --- | --- |
| UI-COMMERCIAL-01 | Implantado: cuatro KPI autorizados, gráfico Recharts con tabla alternativa, pipeline, presupuestos, clientes, eventos y tareas reales. 59 pruebas/1.444 aserciones; responsive 1440, 1024, 834 y 390 px. Sin cifras del mockup |
| UI-COMMERCIAL-02 | Pendiente catálogo configurable de etapas: hoy existen siete etapas en OpportunityCatalog, no lead_stages ni trece estados del diseño. Depende de decisión funcional y migración reversible del CRM; aceptar preservando historiales, transiciones, cierres y automatizaciones. No crear etapas desde este dashboard |
| UI-COMMERCIAL-03 | Parcial: objetivo de ingresos reutiliza FinancialBudget revenue, prorrateado por días, solo ámbito de equipo con view-finance. Objetivos comerciales individuales/mensuales propios y configuración dependen de entidad, permisos y asignación; aceptar con trazabilidad y sin presentar presupuesto financiero como cuota individual |
| UI-COMMERCIAL-04 | Pendiente seguimiento/inactividad >90 días: lifecycle_status no constituye última interacción comercial. Depende de definición de interacción y fuente consolidada; aceptar con fechas verificables y scope propio/equipo |
| UI-COMMERCIAL-05 | Pendiente comparaciones históricas de pipeline/presupuestos: se muestran estados actuales de registros creados/emitidos en el periodo. No existen snapshots equivalentes para delta histórico; aceptar con reconstrucción temporal verificable, sin comparar stocks actuales como históricos |
| UI-COMMERCIAL-06 | Pendiente normalización de importes: ventas netas sin IVA según Analytics; presupuestos amount según Quote (total). Definir base homogénea sin alterar fuentes silenciosamente; aceptar con descuentos, impuestos y abonos contrastados. Las series son métricas distintas |
| UI-COMMERCIAL-07 | Parcial actividad: OpportunityEvent y QuoteStatusHistory existentes, seis resultados por fuente y seis combinados. Unificación de cambios de clientes y otros eventos depende del audit log existente y permisos por evento; aceptar deduplicación y trazabilidad. No crear task manager ni historial paralelo |
| UI-COMMERCIAL-08 | Parcial tareas: acciones CRM pending/in_progress con oportunidad y vencimiento dentro del periodo. Tareas sin oportunidad/fecha o futuras fuera del periodo requieren contrato funcional; aceptar navegación real y permisos, sin checkboxes ficticios |
| UI-COMMERCIAL-09 | Ámbito propio heredado: oportunidades por owner_user_id, presupuestos por created_by y clientes relacionados con oportunidades propias. Reasignación comercial de presupuestos y propiedad autónoma de clientes dependen de reglas/modelos existentes; aceptar exclusión de datos ajenos sin ampliar accesos |
| UI-COMMERCIAL-10 | Rendimiento: agregaciones SQL, doce buckets, relaciones eager y límites de listas; consulta estable comprobada con veinte oportunidades. Cache/materialización e índices adicionales requieren profiling real y análisis de planes, sin migraciones especulativas |


### UI-CRM — CRM operativo definitivo, 06/10/2026

Se conserva `/opportunities` como CRM independiente de `/commercial`. Kanban
principal, tabla paginada y agenda mensual sobre CrmActivity existente. Shell,
sidebar, Inicio, dashboard Comercial, Clientes y Presupuestos no se rediseñan.
Detalle, alta, notas e historial reutilizan los flujos existentes.

| ID | Estado / dependencia / aceptación |
| --- | --- |
| UI-CRM-01 | Implantado: catálogo de siete etapas servido por OpportunityCatalog al índice y detalle; scroll horizontal independiente, cards reales, responsables, valor, antigüedad y estados vacíos. Las trece etapas conceptuales dependen de UI-COMMERCIAL-02; no se han añadido ni equiparado Accepted con Installed ni Rejected con Lost |
| UI-CRM-02 | Implantado: ocho cards iniciales por etapa, agregado SQL completo y navegación por lotes de ocho manteniendo primer lote visible. Window ROW_NUMBER en una consulta para selección, relaciones eager. Tabla de 25 filas, orden y filtros en URL; resumen inferior limitado a ocho cards cargadas, no listado completo |
| UI-CRM-03 | Implantado: movimiento HTML nativo y selector accesible; etapa visible permanece canónica hasta respuesta. PATCH mínimo con expected_stage y lockForUpdate, servicio de transiciones e historial existente. Fallos muestran feedback, sin optimistic stage ficticio. Lost utiliza formulario existente con motivo. Sin librería nueva ni realtime |
| UI-CRM-04 | Implantado: búsqueda remota con debounce 350 ms por referencia/título/cliente/email/teléfono/instalación; responsable y origen canónicos, estado global separado de etapa, fecha de creación y seguimiento. Filtros guardados amplían claves existentes; estados loading/error y filtros móviles en Sheet |
| UI-CRM-05 | Implantado: agenda mensual por due_at de CrmActivity pending/in_progress, filtrada por oportunidades, con 25 filas y paginación; no segundo modelo de calendario. No sustituye Agenda /operations ni mezcla permisos de operaciones. Pendiente cuadrícula mensual avanzada/reprogramación si aporta valor; aceptar reutilizando esas actividades y permisos |
| UI-CRM-06 | Implantado: detalle con deep link y pantalla completa existente; edición de card fuera del primer lote soportada. Notas son OpportunityEvent note_added según modelo actual, no lead_notes; timeline conserva autor/fecha/cambios y relaciones Quote. Drawer de detalle opcional pendiente: depende de navegación Inertia del detalle y misma autorización; aceptar refresh/back/forward y sin timeline duplicada |
| UI-CRM-07 | Permisos existentes conservados: manage-customers mediante PermissionResolver/perfiles/overrides en backend, no rol Manager/Captador inventado. CRM actual permite ámbito de equipo a quien tiene ese gate; owner=me es filtro, no frontera de seguridad. Ámbitos propios y separación Captador/Comercial/Manager requieren definición funcional y policy común para índice/detalle/alta/edición/notas/tareas/presupuestos; aceptar pruebas negativas directas por endpoint. No se ha confundido el scope analítico del dashboard Comercial con una policy CRM inexistente |
| UI-CRM-08 | Pendiente campos no presentes: potencia estimada, lat/long del lead y trece estados comerciales/postventa. No se inventan en cards ni se añaden columnas. Dependen de modelo/relaciones reales; aceptar trazabilidad de instalación y semántica de estados sin duplicar Lead/Opportunity |
| UI-CRM-09 | Rendimiento operativo verificado con 29 oportunidades y consulta estable; componentes no recorren pipeline completo. Deuda heredada: análisis comercial legacy y selectores completos de clientes/instalaciones/orígenes ganados del formulario. Evolución a lookup paginado/carga diferida y resumen analítico SQL depende de profiling; aceptar preservando edición de relaciones antiguas y métricas. Métricas legacy del payload operativo salvo totales monetarios se calculan sobre cards cargadas y no se presentan como KPI globales; análisis mantiene su fuente completa |
| UI-CRM-10 | Verificación: 53 pruebas, 1.267 aserciones (CRM, Opportunity, Comercial, navegación y seguridad de presupuestos), TypeScript, ESLint dirigido, i18n y build correctos. Kanban/Tabla/agenda/ficha/formulario revisados con datos reales; iPad 834/1024 y móvil 390 sin overflow global, desktop 1440. Informe docs/crm-redesign-review.md. Ningún dato ficticio insertado en el entorno conectado ni publicación Git |

### Corrección incremental de navegación Comercial (2026-10-06)

- Estado: implantado localmente, pendiente de revisión; sin publicación ni operaciones Git de entrega.
- Comercial es el padre navegable a `/commercial`; sus únicos hijos son CRM (`/opportunities`), Clientes (`/people`) y Presupuestos (`/quotes`). Sustituye la estructura anterior con hijo Comercial redundante.
- Capacidad compartida aditiva `navigable` para nodos con ruta e hijos, aplicada únicamente a Comercial. Enlace y botón del acordeón independientes; etiquetas accesibles, teclado y objetivo táctil de 44 px.
- Se conserva la clave de preferencias existente. El dashboard respeta el grupo contraído; entrar en una ruta hija muestra su contexto activo. Se conserva el cierre manual en la página actual.
- Dependencias: destinos existentes y sus permisos; no requiere nuevos datos, migraciones, dependencias ni trabajo funcional del CRM/dashboard.
- Aceptación: dashboard y CRM conservados, tres hijos correctos, coincidencia de rutas y estados activos, apertura/cierre sin navegación, persistencia y navegación responsive verificadas.
- Verificación: 24 tests PHP (766 aserciones), 16 aserciones frontend de navegación, TypeScript, ESLint y build; comprobación interactiva de escritorio, tablet y móvil.

### Comercial → Clientes: ficha 360º (2026-10-06)

La navegación canónica no cambia: Comercial abre `/commercial`; Clientes abre
`/people`; cada cliente conserva `/people/{id}`. Estado: **implantado localmente,
pendiente de revisión**, sin commit, push, merge ni publicación.

| Capacidad | Estado | Dependencias y criterio de aceptación |
| --- | --- | --- |
| Listado, búsqueda, filtros y ordenación | Implantado | `Person` con categoría customer; consulta remota con debounce, filtros reales de tipo/estado/provincia/origen/etiqueta/relaciones/archivo, orden y paginación en URL. Agregaciones sin N+1. |
| Ficha 360º y deep link | Implantado | Lista y detalle en escritorio; detalle separado en tablet/móvil. Refrescar, pestañas y volver conservan el contexto de búsqueda/página. |
| CRM y Presupuestos | Implantado | Oportunidades y presupuestos reales por person_id; enlaces al registro original; presupuesto nuevo preselecciona cliente. No duplica workflows. |
| Proyectos e Instalaciones | Implantado | Proyectos son expedientes técnicos relacionados por oportunidad/instalación. Instalaciones incluyen titular y relación compartida. Mantiene su distinción. |
| Facturación y volumen | Implantado | Gate real manage-installations. Volumen = suma de amount (IVA incluido) de invoice con estado issued/partial/paid/overdue, todos los periodos. Excluye draft/cancelled, no descuenta rectificativas: facturación bruta emitida, no ingreso neto. Sin permiso, no se consulta ni serializa el importe. |
| Actividad | Implantado con alcance definido | CrmActivity, OpportunityEvent, presupuestos, facturas y órdenes de trabajo, paginados y ordenados por fecha. La columna Última actividad CRM usa MAX(created_at) de actividades directas del cliente, sin instalación/orden. No utiliza Person.updated_at ni representa última interacción de todos los dominios. |
| Documentos | Integración disponible | Adjuntos kind=document de órdenes de trabajo vinculadas a instalaciones del cliente, con nombre, origen, tamaño, fecha y descarga autorizada. Técnicos: solo sus órdenes. No expone rutas privadas de almacenamiento. |
| Contactos y direcciones | Conservado e integrado | CustomerContact permite contactos múltiples y roles. Reutiliza formularios existentes de contacto/etiquetas/consentimiento. Dirección general y fiscal diferenciadas; ubicaciones de instalaciones independientes. |
| Comercial responsable del cliente | Pendiente | No existe asignación directa en Person. Definir propiedad y scopes, contrato aditivo y permisos; migración y backfill revisados. Aceptación: responsable real visible y filtro autorizado sin confundirlo con owner de oportunidades o commercial de instalaciones. |
| Repositorio documental central del cliente | Pendiente | Definir vínculo directo cliente-documento y sus permisos sobre sistema existente. Aceptación: documentos por origen, con búsqueda/paginación y autorización de descarga; sin inventar archivos ni duplicar gestor documental. |
| Última interacción consolidada | Pendiente | Unificar eventos comerciales, propuestas, facturación y actividades, distinguiendo interacción de edición de datos. Aceptación: fecha agregada trazable y filtros de actividad/inactividad con alcance por permisos. |
| Sectores, imagen y sedes múltiples | Pendiente de necesidad funcional | No existe catálogo de sectores ni imagen de cliente; usa tipos reales e iniciales. Direcciones general/fiscal y ubicaciones de instalación ya disponibles. Definir catálogo y relación de sedes si se requieren; no incorporar almacenamiento solo por el mockup. |
| Identificación fiscal y duplicados | Validación existente conservada | Validación básica del formulario y coincidencias limitadas por NIF/email/teléfono normalizado en la ficha. No es verificación fiscal completa ni deduplicación automática. Pendiente: definir política fiscal/duplicados si se necesita endurecerla. |

Verificación: suite Clientes/CRM/Portal/Comercial/Navegación, tests frontend de
URLs/formato/navegación, TypeScript, ESLint, catálogo bilingüe, Prettier, Pint y
build. Validación interactiva a 1536, 834 y 390 px, las siete pestañas de relaciones,
recarga, regreso con filtros, edición real y presupuesto preseleccionado.
El detalle de fuentes, permisos, límites y resultados está en
`docs/customers-redesign-review.md`.


### Corrección UX incremental de Clientes — 7 de octubre de 2026

Estado: implantado y verificado localmente, pendiente de entrega Git.
Sustituye el master/detail simultáneo de la fase anterior por listado → ficha
360º independiente, ambos a todo el ancho disponible del AppShell. Las rutas
reales `/people` y `/people/{person}` y los parámetros del listado se conservan.
Se reutiliza CustomerDetail, con breadcrumb de cliente, regreso visible,
resumen responsivo y pestañas completas. No cambia backend, queries, permisos,
modelos, relaciones ni los módulos conectados. Las carencias documentadas en la
fase anterior siguen pendientes con las mismas dependencias.

Aceptación verificada: ningún listado simultáneo en la ficha; regreso con
búsqueda, orden y tamaño de página; deep link, refresh y atrás/adelante; siete
pestañas; formularios existentes de edición y presupuesto; escritorio 1536 px,
tablet 834 px y móvil 390 px sin desbordamiento. Pasan 19 tests PHP (328
aserciones), 15 aserciones de navegación frontend, ESLint, TypeScript, i18n,
Prettier y build. Ver `docs/customers-full-page-correction.md`.

### Comercial → Presupuestos: rediseño funcional (7 octubre 2026)

Implementado sobre Quote y sus servicios existentes: listado/ficha independientes,
filtros/orden/paginación/KPI backend, vistas de consulta Kanban y agenda, versiones,
duplicación, precisión decimal por línea, permisos relacionados, control de versión,
archivo privado del PDF exacto de nuevos envíos y auditoría paginada. Se mantienen
los cinco estados reales, el PDF corporativo y los efectos de aceptación/rechazo.
No se incorporan los datos ficticios de la imagen. Informe: `quotes-redesign-review.md`.

| ID | Estado y alcance | Dependencias | Criterio de aceptación |
|---|---|---|---|
| UI-QUOTES-01 | Pendiente: estado Preparado independiente | Definición comercial, workflow y migración de estados aprobada; compatibilidad con CRM/portal | Diferenciar preparado de aprobación; transiciones, permisos, KPI y versión verificables; no mapear pending approval como Preparado |
| UI-QUOTES-02 | Pendiente: responsable comercial autónomo | Reglas de asignación, modelo/permisos y relación con responsable CRM | Autor y comercial separados, reasignación auditada y filtros coherentes; no renombrar created_by como comercial |
| UI-QUOTES-03 | Pendiente: potencia y tipología contractual | Fuente técnica por servicio y unidad, modelo existente de proyecto/instalación | Mostrar datos reales o ausencia explícita, sin extraer kW de textos ni introducir cifras del mock |
| UI-QUOTES-04 | Parcial: nuevos originales PDF archivados; históricos anteriores sin original | Archivo privado original antiguo, inventario de storage y política de conservación/backups | Recuperar solo binarios originales acreditados por entrega/hash; no regenerar un documento histórico y llamarlo original |
| UI-QUOTES-05 | Pendiente: librería de documentos técnicos adicionales | Modelo documental/almacenamiento existente, relaciones y permisos | Fichas técnicas/esquemas reales vinculados al presupuesto con trazabilidad y acceso autorizado |
| UI-QUOTES-06 | Parcial: Mail real reutilizado; entrega externa y resiliencia operacional pendientes | Transporte real configurado, pruebas con destinatario autorizado, diseño de outbox/idempotencia | Fallos no marcan Enviado; reintentos no duplican envíos; registrar aceptación del proveedor sin equipararla a recepción; evitar bloqueo prolongado durante transporte |
| UI-QUOTES-07 | Parcial: consulta Kanban y agenda de página; calendario mensual/DnD pendientes | Endpoint acotado por intervalo, transición válida y permisos backend | Fechas reales del intervalo, volumen controlado, cambios auditados; sin arrastre que eluda workflow/aprobación |
| UI-QUOTES-08 | Pendiente: scopes comerciales individuales | Policy común acordada para índice/detalle/alta/edición/PDF/envío | Acceso consistente en todos los endpoints y relaciones, sin convertir el filtro Autor en protección aparente |
| UI-QUOTES-09 | Parcial: control optimista en nueva UI; clientes antiguos opcionales | Auditoría de consumidores previos y estrategia de compatibilidad | Versiones esperadas obligatorias tras migrar consumidores, conflictos visibles y ningún overwrite silencioso |
| UI-QUOTES-10 | Pendiente: selectores remotos a gran escala | Endpoint de autocomplete con permisos/búsqueda/paginación | No descargar todos los clientes/autores al aumentar el volumen; filtros y contexto conservados |

Aceptación de esta fase: 39 tests PHP (601 aserciones), 16 aserciones frontend,
ESLint, TypeScript, i18n, Pint, Prettier y build; comprobación de PostgreSQL local
además de tests SQLite. Ningún correo ni conversión de negocio real ejecutados
para validar el diseño; fixtures solo en tests. No se requiere migración.

### Proyectos: dashboard, proyectos, instalaciones y Postventa — 7 octubre 2026

Estado: implantado y verificado localmente; sin entrega Git. El padre Proyectos
abre `/execution`; su chevron mantiene la expansión independiente y sus únicos
hijos son Proyectos, Instalaciones y Postventa. Se preservan Sidebar/AppShell y
las pantallas canónicas anteriores. El dominio operativo existente es
`Installation.project_reference`: se implementa su proyección como proyecto,
sin duplicar entidades ni utilizar los proyectos públicos `PortfolioProject`.

Dashboard con agregaciones SQL por cohorte de creación, estados actuales,
valor autorizado del último presupuesto aceptado o estimación, potencia FV en
kW, líneas de servicio y fechas de instalaciones/órdenes/planes. Listado y ficha
independientes, filtros/orden/paginación persistidos en URL, pestañas de consulta
con carga contextual y enlaces a la gestión existente. Postventa reutiliza
instalaciones finalizadas, planes e incidencias y sus scopes de asignación.
La conversión aceptada presupuesto → proyecto conserva su transacción y
protección contra duplicados. No se incorporan cifras del mock ni revisiones
anuales ficticias. Informe completo de 28 puntos: `projects-redesign-review.md`.

| ID | Estado y alcance | Dependencias | Criterio de aceptación |
|---|---|---|---|
| UI-PROJECTS-01 | Parcial: unidad operativa actual basada en Installation; proyecto autónomo y relación 1:N pendientes | Decisión de dominio, modelo/migración y políticas; preservar Quote/Opportunity/Installation y numeración | Un proyecto puede agrupar instalaciones físicas distintas sin copiar registros ni perder referencias; migración y conversión idempotentes |
| UI-PROJECTS-02 | Pendiente: taxonomía de instalación residencial/industrial/comunidad/comercial/pública | Campo y catálogo de uso del emplazamiento, validación, normalización de históricos | Clasificación real e independiente de service_type; agregación, filtros y permisos consistentes; sin inferirla del nombre del cliente |
| UI-PROJECTS-03 | Parcial: valor aceptado/estimado disponible; base homogénea y evolución histórica pendientes | Definir IVA/moneda de estimated_budget, instantáneas históricas y periodo operativo | Total comparable con base financiera explícita, registros incompletos visibles y variaciones calculadas desde periodos equivalentes; no sumar versiones del presupuesto |
| UI-PROJECTS-04 | Parcial: fechas e hitos existentes; fin planificado, legalización y cierre administrativo pendientes | Campos/eventos operativos con transición y responsables reales | Separar fecha prevista de finalización efectiva; hitos auditados, pendientes explícitos y fechas clave consultables sin usar CRM como ejecución |
| UI-PROJECTS-05 | Parcial: adjuntos privados de órdenes y expedientes técnicos; biblioteca documental unificada e informe de proyecto pendientes | Modelo documental y storage existentes, vínculos/ACL, generador de informes reales | Descargar documentos propios autorizados; integrar PDFs/dossiers/materiales sin endpoints ni reportes simulados |
| UI-PROJECTS-06 | Parcial: actividad auditada de instalación/órdenes; timeline consolidado pendiente | Eventos de presupuesto, ingeniería, materiales, mantenimiento y tickets; políticas de visibilidad | Historia consolidada paginada y ordenada, sin exponer snapshots financieros ni duplicar eventos |
| UI-PROJECTS-07 | Parcial: planificación, equipos y materiales existentes integrados; gestión heredada aún extensa | Formularios y endpoints actuales, paginación/autocomplete y payloads por sección | Mantener mutaciones operativas y trazabilidad sin descargar grafos completos al abrir una ficha ni crear inventario paralelo |
| UI-PROJECTS-08 | Parcial: Gate/scopes actuales respetados; segregación multiempresa e individual de proyectos pendiente | Contexto corporativo real y políticas comunes de instalaciones/proyectos; modelo actual sin company_id | Todas las lecturas/mutaciones/destinos aplican la misma segregación; filtros de cliente/técnico nunca sustituyen una policy |
| UI-PROJECTS-09 | Parcial: listados y relaciones paginados, agregados SQL y eager loading; selectores y widget isolation pendientes | Autocomplete autorizado/paginado, índices con EXPLAIN sobre volumen real, contratos de fallos por widget | Complejidad estable por página; no descargar todos los clientes/técnicos; fallo secundario visible sin fabricar métricas ni inutilizar widgets independientes |
| UI-PROJECTS-10 | Parcial: planes/tickets reales y fecha siguiente existentes; programa postventa y garantías avanzadas pendientes | Reglas de cobertura/frecuencia/garantía y servicios existentes, estados y pruebas | Revisiones según plan real, incidencias autorizadas y continuidad trazable; instalación finalizada sin plan conserva ausencia explícita |
| UI-PROJECTS-11 | Parcial: PRJ existente en conversión; numeración manual unificada pendiente | Auditoría de referencias históricas y edición manual, reglas de unicidad/normalización | Alta y edición no duplican referencias; conservar códigos existentes y la conversión bloqueada/idempotente |

Validación: 128 tests PHP (2317 aserciones), 63 aserciones frontend entre navegación
canónica/clientes/presupuestos/proyectos, ESLint completo, TypeScript, i18n,
Prettier de los archivos nuevos y build. Verificación visual en escritorio
1536 × 1024, tablet 834 × 1194 y móvil 390 × 844 con PostgreSQL local, incluidas
URL, filtros, regreso y tabs. Único aviso de build: chunks grandes ya existentes.
No hay migración ni librerías adicionales. No se han ejecutado correos,
conversiones ni cambios de datos de negocio real para probar el diseño.

### Operaciones: panel, planificación, OT y Agenda — 7 octubre 2026

Estado: implantación local, sin commit/push/merge. Operaciones es padre navegable
(`/operations`), con chevron independiente y exactamente tres hijos:
Planificación (`/operations/planning`), Órdenes de trabajo (`/work-orders`) y
Agenda (`/operations/agenda`). Se conserva la gestión de actividades en
`/operations/activities` y las herramientas documentales, firma, cronómetro y
consumos en `/work-orders/manage`. Enlaces antiguos con `work_order` abren la
ficha independiente; parámetros históricos de Operaciones conservan su destino.

El panel usa fechas de ejecución y completed_at, conteos SQL y proyección semanal
acotada. La matriz trabaja con técnicos reales, valida solapamientos, capacidad,
cualificación y zona mediante TechnicianSchedule; reprogramación transaccional,
registro de motivo y comprobación optimista de updated_at. OT: creación sobre
WorkOrderFactory, listado paginado y ficha a todo el ancho con pestañas paginadas
solo al solicitarlas. Agenda proyecta OT y actividades independientes sin copiar
entidades ni duplicar las actividades enlazadas a una OT. Zona Europe/Madrid
(configurable); entrada ISO normalizada en servidor. Informe: `operations-redesign-review.md`.

| ID | Estado y alcance | Dependencias | Criterio de aceptación |
|---|---|---|---|
| UI-OPS-01 | Implantado: cuatro áreas, padre navegable, lista y ficha independiente | Modelos y permisos existentes; shell canónico | Texto e icono abren panel; chevron no navega; tres hijos; deep links y regreso funcionales |
| UI-OPS-02 | Parcial: planificación por técnico; equipos/cuadrillas y vehículos pendientes | No existe relación operativa Team/Crew/Vehicle; decisión de modelo, disponibilidad y asignación | Recursos reales vinculados sin duplicar Personal; validación de disponibilidad y conflictos; técnicos conservan su scope |
| UI-OPS-03 | Parcial: carga expresada como trabajos reales; porcentaje semanal pendiente | Calendario efectivo de capacidad, ausencias, festivos y disponibilidad homogénea por recurso | Fórmula horas planificadas/capacidad disponible con periodos equivalentes y datos incompletos explícitos; ningún 78% ficticio |
| UI-OPS-04 | Implantado: asignación/reprogramación mediante formulario accesible; DnD diferido | Componente accesible, backend WorkOrderRescheduler y bloqueo existente | DnD opcional usa la misma API, valida versión, revierte errores y ofrece control equivalente por teclado |
| UI-OPS-05 | Parcial: checklist existente consultable/completable; CRUD de tareas individuales pendiente | Endpoints/políticas para añadir y editar WorkOrderChecklistItem | CRUD con posición, obligatoriedad y auditoría; ningún checklist genérico creado por la UI; plantillas existentes preservadas |
| UI-OPS-06 | Parcial: reservas, archivos, fotos, partes horarios y gestión existente integrados; migración de formularios auxiliares pendiente | Reutilizar WorkOrderMaterialsController, attachments/publication/signature y time entries | Formularios en las nuevas pestañas con permisos, errores inline y consultas paginadas; no pasar a gestión histórica para operar |
| UI-OPS-07 | Parcial: parte de horas y firma existentes; PDF/impresión corporativa de parte de trabajo pendiente | No hay generador de parte OT; definir plantilla corporativa y permiso documental | Generación descargable desde datos reales, marca AREVANTES, firma existente y sin inventar nuevos documentos |
| UI-OPS-08 | Parcial: Agenda por periodos en lista; cuadrícula gráfica mensual y fuentes adicionales pendientes | No hay biblioteca de calendario/scheduler; confirmar fechas autorizadas de instalación, mantenimiento e hitos | Proyección por rango sin crear CalendarEvent duplicados; cada evento tiene fuente/deep link; reprogramación usa API común |
| UI-OPS-09 | Parcial: versión esperada en nueva planificación/workflow; clientes históricos opcionales | Migrar clientes previos y rescheduling por lotes | Versión requerida tras migración, conflicto visible sin overwrite; transacción y bloqueo de técnicos conservados |
| UI-OPS-10 | Parcial: numeración WO segura y workflow real preservados; inicio resumido sin started_at propio | Inicio real en TimeEntry + AuditLog; decisión sobre campo específico y migración | Ningún inicio inferido de fecha prevista; actor/fecha trazables y varias OT por instalación verificadas; reglas de cierre de instalación explícitas |
| UI-OPS-11 | Parcial: selectores limitados/búsqueda y proyecciones acotadas; gran escala pendiente | Autocomplete remoto, paginación de técnicos y planificación densa | No cargar todo el directorio/histórico; truncamiento visible; selección de recurso/rango conserva permisos y contexto |

La base local visible no contiene OT; la comprobación visual usa esos vacíos
reales. Asignaciones, conflictos, progreso y cierre se verifican con fixtures
exclusivamente en la base aislada de tests. No se insertan datos del mock ni se
alteran trabajos reales para demostrar la interfaz. Validación y límites
concretos figuran en el informe; ninguna migración o dependencia nueva requerida.

Validación de la fase: 154 tests PHP / 3059 aserciones y 63 aserciones frontend;
ESLint, TypeScript, i18n, Pint, Prettier y build correctos. Comprobación visual
con datos vacíos reales en escritorio, tablet y móvil; prueba de filtros GET y
creación contextual sin guardar OT en la base visible. Snapshot Git y revisión
de 28 puntos conservados en los documentos del área.

### Almacén y compras — diseño por secciones (8 de octubre de 2026)

Referencia: diseño aportado «ChatGPT Image 8 Oct 2026, 22_17_46.png» y especificación de Almacén y compras. Implantación **local, sin publicación ni commit**. Auditoría detallada: `docs/supply-redesign-review.md`.

El sidebar mantiene exactamente Productos, Inventario, Proveedores y Compras. El padre abre `/supply`; su chevron despliega los hijos. No se añade Agenda ni un hijo Dashboard. Se reutilizan los productos, almacenes, proveedores, pedidos, reservas, movimientos, recepciones y números de serie existentes. Las cifras del diseño no son datos de la aplicación.

| ID | Estado y capacidad | Dependencias | Criterio de aceptación |
| --- | --- | --- | --- |
| UI-SUP-01 | Implantado local: resumen, cuatro listados y fichas completas | Shell canónico y gates existentes | Padre navegable; listados con búsqueda/filtros/paginación; fichas sin split; volver conserva filtros y pestaña por URL; no cambios al sidebar compartido |
| UI-SUP-02 | Implantado local: stock físico, reservas, disponible y pedidos en tránsito | StockMovementLine, StockBalance y StockPositionService | La compra no crea stock; la reserva no consume; disponibilidad excluye cuarentena; cantidades decimales y unidades reales |
| UI-SUP-03 | Implantado local: necesidades manuales y agrupación por instalación/material | InstallationMaterialRequirement, reservas y consumos existentes | Alta autorizada sin duplicar necesidad manual; agregación suma necesidades sin multiplicar las reservas; disponible global y déficit explican que el stock se comparte y no descuentan pedidos |
| UI-SUP-04 | Parcial: origen presupuesto/manual existente; priorización y cobertura específica por OT pendientes | ProjectMaterialPlanner, relaciones existentes y reglas de asignación por OT | Necesidad conserva origen, fecha, prioridad, OT y cantidades cubiertas por pedido; sin duplicar requerimientos ni repartir varias veces el mismo disponible |
| UI-SUP-05 | Implantado local: recepción parcial y protección de reintentos | GoodsReceipt, StockLedger, nueva purchase_receipt_requests y clave de operación | Una clave idéntica produce una sola recepción/incidencia; cambiar payload provoca conflicto; transacción indivisible; series validadas y stock sólo por cantidad aceptada |
| UI-SUP-06 | Implantado local: entregas y devoluciones internas físicas | Warehouses reales, reservas, StockLedger, destinatario User opcional y entrega de origen | Conserva stock global, desplaza compromiso de instalación, no crea consumo, limita retorno a lo entregado, muestra receptor y origen; serie retornada pertenece a entrega original |
| UI-SUP-07 | Parcial: consumo por OT real e idempotente; preparación física independiente pendiente | WorkOrderMaterialConsumer y stock/reservas existentes; definir preparación por cantidad y actor | Preparar no consume; entrega separada de preparación y consumo; cantidad preparada parcial con fecha, responsable y cancelación auditada |
| UI-SUP-08 | Implantado local: cuarentena por almacén no utilizable; liberación controlada pendiente | Campo Warehouse.is_usable aditivo, almacén real de cuarentena, evaluación de calidad | Daño mantiene existencia física con disponible cero; no reserva/entrega/consume; no cambiar flag de un almacén con movimientos/reservas; liberar daño requiere decisión auditada específica |
| UI-SUP-09 | Parcial: series existentes y trazas recepción/traslado/consumo/devolución | SerialNumber, SerialNumberEvent y origen compra existentes | Serial instalado enlaza instalación y compra/proveedor; devoluciones verifican entrega; ficha nueva integra historial paginado y garantía sin datos inferidos |
| UI-SUP-10 | Parcial: histórico unit_cost conservado; valoración uniforme pendiente | Decisión contable sobre PMP/FIFO, costes de transporte y material sin coste | Valoración reproducible por almacén/fecha; movimientos históricos inmutables; consumo no sustituye política de valoración por precio actual de catálogo |
| UI-SUP-11 | Pendiente: categorías del diseño, marca, fabricante, EAN e imágenes de catálogo | Modelo taxonómico y almacenamiento de imágenes autorizados | Filtros y pestañas sólo con categorías reales; relaciones normalizadas; imágenes propias; sin deducir marca/categoría del nombre |
| UI-SUP-12 | Parcial: unidades reales y almacenes existentes; conversiones y ubicaciones detalladas pendientes | Unit, Warehouse; definir conversiones, estantes, vehículos/equipos y asignación de receptor | Conversiones exactas por producto; almacén/ubicación física trazable; destinatario no se inventa a partir del creador; no crear obras como almacenes automáticamente |
| UI-SUP-13 | Parcial: documentos, PDF y eventos de compra existentes reutilizados | PurchaseDocumentEvent, PDF, archivos/adjuntos existentes y auditoría | Adjuntos de entrega/recepción y actividad general unificada con permisos, fecha real y paginación; albaranes internos requieren plantilla aprobada |
| UI-SUP-14 | Parcial: factura derivada y contabilidad existentes preservadas | PurchaseInvoiceMatcher, contabilización existente | Ningún movimiento genera asientos/facturas nuevos implícitos; migrar herramientas auxiliares a pestañas manteniendo aprobación, cotejo y reglas fiscales |
| UI-SUP-15 | Parcial: permisos reales y redacción de importes/costes en nuevas vistas | Gates manage-catalog/view-purchases/manage-purchases/receive-purchases/view-finance | Usuario técnico recibe sin costes ni editor financiero; gestión financiera histórica requiere view-finance; añadir permisos granulares de entrega/reserva/preparación tras acordar matriz |
| UI-SUP-16 | Parcial: continuidad entre ejercicios; aislamiento multientidad pendiente | No existe company_id universal en este dominio; contexto fiscal real | Cambiar ejercicio no reinicia stock; futura separación empresarial con migración y pruebas de no fuga entre entidades |
| UI-SUP-17 | Parcial: páginas de 15, relaciones batch y sólo pestaña consultada; gran escala pendiente | Selectores remotos, inventario agregado SQL paginado y series mensuales agrupadas SQL | No cargar catálogo/directorio completo en editores; paginar contactos/relaciones; medir consultas y tiempos con volumen representativo |
| UI-SUP-18 | Verificado local: escritorio y responsive; pruebas de concurrencia PostgreSQL simultánea pendientes | Base PostgreSQL de pruebas aislada y dos conexiones/procesos independientes | Dos reservas/recepciones simultáneas nunca sobreasignan/duplican; índices únicos y bloqueo de almacenes ordenado; no usar datos reales como fixtures |
| UI-SUP-19 | Parcial: gráficos con cantidades de registros reales; indicadores monetarios/taxonomía pendientes | Valoración histórica y categorías reales | No sumar unidades distintas ni valorar consumos con precios de catálogo; gráfico y KPIs indican unidades/periodo; ausencia de capacidad diferente de conjunto vacío |
| UI-SUP-20 | Parcial: reuso de formularios operativos históricos | Migración incremental de reservas, movimientos, almacenes, series y compras auxiliares | Formularios adaptados al diseño sin perder endpoints ni permisos; estados de envío/errores y confirmaciones accesibles; no considerar rediseñada una herramienta histórica sólo por enlazarla |

Verificación: pruebas backend de stock, recepción parcial/reintentos, seriales, cuarentena, consumo y permisos; regresión de operaciones, compras, asignaciones y torre de suministro; typecheck, lint, catálogo bilingüe y build. Las pruebas automatizadas emplean SQLite en memoria. La migración aditiva se aplicó también a PostgreSQL **local**, sin crear registros de negocio de prueba. La ejecución simultánea real sobre PostgreSQL queda pendiente y no se considera verificada por el bloqueo escrito en código.


## Facturación — diseño por secciones (11/10/2026)

Estado de trabajo **local**, rama `ai/sidebar-navigation-redesign`; no publicado. Se reutilizan los dominios reales y el shell. La ausencia de capacidad se representa como `false`/`null`, distinta de una consulta vacía. Informe: [billing-redesign-review.md](billing-redesign-review.md).

| ID | Estado y capacidad | Dependencias | Criterio de aceptación |
|---|---|---|---|
| UI-BILL-01 | Implantado local: dashboard y tres entradas canónicas | WorkspaceNavigation, shell compartido y gates existentes | Padre /billing navegable; exactamente clientes, proveedores y cobros/pagos; sin publicación ni cambio del shell. |
| UI-BILL-02 | Implantado local: seis indicadores y evolución real; comparativas parciales | BillingWorkspace, fechas fiscales y pagos efectivos | Emisión incluye rectificativas; cobros/pagos por fecha efectiva; saldos abiertos de todos los ejercicios. Comparativas y sparklines de saldos requieren snapshots históricos reproducibles. |
| UI-BILL-03 | Implantado local: listas y fichas completas | SalesDocument, PurchaseDocument y Expense | Filtros, orden y paginación backend; ficha a pantalla completa; facturas de proveedor independientes de pedidos; un pedido no se cuenta como factura. |
| UI-BILL-04 | Implantado local: estados documentales y financieros separados | Documentos originales, pagos activos, créditos vinculados y vencimiento | Saldo exacto no negativo; parcial distinto de emitida/recibida; vencida sólo si fecha anterior a hoy; saldo a favor visible sin asignación ficticia. |
| UI-BILL-05 | Parcial: cobros/pagos con bloqueo, decimales e idempotencia | Servicios contables y fuentes financieras existentes; UUID único aditivo | Reintento idéntico no duplica; payload cambiado rechazado; exceso rechazado; permiso y fuente real. Ampliar interfaz de lotes reutilizando PaymentBatch sin otro motor. |
| UI-BILL-06 | Parcial: numeración existente reutilizada | FiscalYear, series, locks y restricciones existentes | No numerar borradores ni duplicados; emisión repetida rechazada; validar carrera real PostgreSQL aislada con dos procesos antes de declarar concurrencia verificada. |
| UI-BILL-07 | Parcial: PDF archivado para nuevas emisiones | DocumentPdf corporativo, disco privado y hash SHA256 | PDF emitido idéntico tras cambio de empresa; archivo ausente/alterado falla. Auditar archivo histórico de facturas antiguas sin reconstruirlas como originales; reconciliar posibles archivos huérfanos tras rollback. |
| UI-BILL-08 | Parcial: rectificativa completa de cliente protegida | Relación source_document_id y serie de rectificativas existente | Reintentar reutiliza documento; agregado emitido no supera original. Rectificación parcial, causas fiscales, devolución/compensación y ciclo múltiple requieren reglas y pruebas específicas; compras conservan sus flujos existentes. |
| UI-BILL-09 | Parcial: anticipo asociado a aceptación existente | AcceptancePayment y conversión existente de presupuesto | No tratar cualquier cobro como anticipo fiscal. Anticipos genéricos, aplicación entre facturas, devolución y exceso requieren asignación trazable e integración contable/fiscal. |
| UI-BILL-10 | Parcial: facturación parcial de presupuesto existente | QuoteBillingPlan y SalesDocumentConversion | Mantener porcentajes/secuencia/origen existentes. Hitos contractuales únicos, certificaciones y asignaciones pendientes; instalación terminada no genera factura automática. |
| UI-BILL-11 | Pendiente: necesidades de facturación contractuales | Catálogo de hitos, condiciones contractuales y asignación de importes | Contrato capabilities.contractualNeeds=false y needs=null; mostrar no disponible. Tras implantar, necesidades sin doble facturación y navegación al origen real. |
| UI-BILL-12 | Parcial: cálculo e impuestos originales preservados | TaxLines, retención Expense, revisiones fiscales y cálculos existentes | Mostrar neto, impuesto y retención real; no fijar IVA21 para todo. Migrar cálculos legacy restantes de float a decimal exacto con regresión de redondeos y rectificaciones. |
| UI-BILL-13 | Parcial: histórico de pagos anulados de gastos | ExpensePaymentCancellation y asientos/periodos existentes | Pago anulado separado de saldo activo. Anulación general de cobros/pagos de compra requiere contraasiento, periodo abierto, conciliación y auditoría; no habilitar borrado como sustituto. |
| UI-BILL-14 | Pendiente: calendarios de vencimiento múltiples | Modelo de cuotas/asignación e integración con tesorería | Importes y fechas de cuotas reales suman total; saldo distribuido sin duplicación. Mientras tanto usar únicamente due_date existente, no inventar cuotas. |
| UI-BILL-15 | Parcial: formas y fuentes financieras existentes | SupplierPaymentSourceResolver, cuentas, tarjetas y empleados | Selector real con permiso y validación backend; fondos de empleado trazables. Automatismos bancarios y conciliación requieren servicios existentes y pruebas, sin reglas monetarias legales inventadas. |
| UI-BILL-16 | Pendiente: aislamiento multientidad y multimoneda | company_id transversal, scopes, migración y tipos de cambio históricos | No fuga entre empresas. Esta proyección EUR no suma divisas heterogéneas; ampliar tras especificar política de conversión, moneda y contexto empresarial. |
| UI-BILL-17 | Parcial: documentos y entrega por email existentes | DocumentDelivery, correo y PDF corporativo reutilizados | Registro de entrega real y errores existentes; no afirmar envío por abrir modal. Probar proveedor simulado, archivo histórico y fallos; no enviar correos reales durante validación. |
| UI-BILL-18 | Parcial: integración de dominios existente | Presupuestos, instalaciones, compras, AccountingSynchronizer y tesorería | Links al origen real y ausencia explícita; no nuevo motor ni stock por factura; integración contractual con proyectos requiere relación normalizada cuando falte. |
| UI-BILL-19 | Pendiente: SIF / VERI*FACTU | Auditoría normativa por entidad/régimen, registros, cadena, QR, incidencias y remisión | capabilities.sif=false; hash de PDF no es cadena fiscal. Evidenciar requisitos aplicables e implementar motor probado antes de declarar cumplimiento o habilitar remisión. |
| UI-BILL-20 | Pendiente: factura electrónica estructurada | Aplicabilidad B2B, RD238/2026, SPFE/OrdenHAC1028/2026, formatos y transporte | capabilities.structuredInvoice=false; PDF/email no equivalen a factura estructurada. Validar formato, autenticidad, recepción, estados y conservación con integración autorizada. |
| UI-BILL-21 | Parcial: permisos reales reutilizados | Gates view-finance, manage-installations, manage-treasury, issue-invoices, prepare-credit-notes, manage-purchase-payments y manage-catalog | Redactar importes no autorizados también en backend; no deducir permisos del nombre del rol. Matriz más granular requiere decisión explícita y tests. |
| UI-BILL-22 | Parcial: agregación SQL y páginas acotadas | Índices aditivos, agrupación mensual SQL y selectores existentes | No agrupar todas las filas en navegador. Pendiente medir gran volumen, autocomplete de terceros y paginación de líneas/historial de fichas. |
| UI-BILL-23 | Parcial: formularios históricos preservados | Enlaces de gestión view=manage y formularios originales | Nueva interfaz sirve acciones autorizadas principales. Editores auxiliares, revisión fiscal, lotes y configuración conservan flujo original; adaptar diseño sin considerar un enlace como rediseño completo. |
| UI-BILL-24 | Verificado local: escritorio, tablet y móvil | Shell existente, cards móviles y Sheet de filtros | 1440×1000, 820×1180 y 390×844; sin overflow de página; filtro móvil GET devuelve seis pendientes reales; no usar datos simulados en base local. |
| UI-BILL-25 | Parcial: pruebas y migración local | SQLite en memoria, PostgreSQL local para lectura y esquema | 68 pruebas/1061 assertions; build, lint y types. Carrera simultánea, aislamiento empresarial, normativa y correo real no verificados; no confundir locks escritos con ejecución concurrente probada. |

Verificación: 68 pruebas backend pasan con 1.061 comprobaciones; 13 pertenecen a esta fase. Base de pruebas SQLite aislada; migración aditiva aplicada a PostgreSQL local y lectura visual de sus datos reales. No se han creado registros de negocio para rellenar el diseño, enviado correos ni presentado una certificación fiscal. Build pasa con aviso de chunks generales superiores a 500 kB; lint global, tipos y catálogo bilingüe pasan. La revisión de concurrencia PostgreSQL simultánea y capacidades fiscales pendientes conserva su estado pendiente.

## Finanzas · rediseño por secciones (11/10/2026)

Referencia: mockup de cuatro pantallas aprobado y especificación de Finanzas. Implantación local en `ai/sidebar-navigation-redesign`; informe de revisión con 31 puntos en `docs/finance-redesign-review.md`. No publicación, Nexo ni datos de muestra. Se reutilizan bancos, extractos, conciliación, reglas, facturas, pagos y TreasuryForecast; no una segunda verdad financiera.

| ID | Estado y alcance | Dependencias | Criterio de aceptación |
| --- | --- | --- | --- |
| UI-FIN-01 | Implantado local: navegación y cuatro vistas | Shell canónico y gates existentes | Parent Finanzas navegable /finance con chevron independiente y exactamente Tesorería, Bancos y conciliación, Previsiones; rutas/deep links históricos conservados. |
| UI-FIN-02 | Implantado local: dashboard real | FinanceWorkspace, BillingWorkspace, BankAccount/Transaction | Seis KPIs SQL; no cifras ilustrativas, crecimiento inventado ni suma de páginas frontend. Saldo registrado y estimación etiquetados correctamente. |
| UI-FIN-03 | Implantado local: tesorería y deduplicación | Extractos y BankReconciliation | Flujo efectivo usa extractos EUR; pagos sin vínculo se listan por separado y no se suman a saldo. Transferencias propias activas excluidas del flujo consolidado; ambos movimientos conservados. |
| UI-FIN-04 | Implantado local: posición por cuenta | Saldo inicial, operación y moneda | Apertura más operaciones hasta hoy; sin reinicio por ejercicio. Monedas distintas no sumadas como EUR; pendientes no restados otra vez. |
| UI-FIN-05 | Pendiente: saldo disponible confirmado | Fecha de control, retenciones, pólizas y confirmación bancaria | availableBalance=false/available=null hasta fórmula de disponibilidad verificable por cuenta y fecha; no equiparar saldo registrado, contable y disponible. |
| UI-FIN-06 | Pendiente: histórico de saldos fiables | Fecha/importe de apertura y extractos completos | historicalBalances=false; gráficos actuales son flujos de extractos. Reconstrucción debe identificar periodos cubiertos, huecos y fecha de corte sin aparentar confirmación. |
| UI-FIN-07 | Implantado local: consulta/alta/edición/desactivación | Backend existente y endpoint PATCH con gate manage-treasury | IBAN oculto en consulta; editar nombre/entidad/estado conserva movimientos. No eliminación de cuenta con historial ni modificación arbitraria de moneda/apertura. |
| UI-FIN-08 | Reutilizado y reforzado: CSV/Norma43 | Importadores, hash por cuenta, preview, transaction y bloqueo de cuenta | Vista previa y validación antes de inserción; dos reintentos no crean duplicados; mantener origen/fecha/usuario/resultados. Prueba simultánea PostgreSQL pendiente en FIN-19. |
| UI-FIN-09 | Reutilizado e integrado: conciliación manual | Candidatos y relaciones únicas existentes | Revisar importe/fecha/referencia/candidato antes de confirmar; pago existente solo se vincula. Factura seleccionada crea pago únicamente mediante servicio autorizado. No autoacción al consultar. |
| UI-FIN-10 | Pendiente: conciliación agrupada | Modelo de asignación N:M con importes y comisiones | Un movimiento con varias facturas o varias asignaciones conserva importes exactos y trazabilidad; no forzar relación 1:1 para casos que el dominio necesita. |
| UI-FIN-11 | Reutilizado: reglas versionadas | BankReconciliationRuleEngine y gates de tesorería/contabilidad | Preview explicable, aplicación autorizada y reversión existentes. Ninguna regla IA ni conciliación por mera coincidencia de importe. |
| UI-FIN-12 | Parcial: reversión trazada | Contraasientos y AuditLog existentes | Nuevo UI pide motivo; evento guarda usuario/fecha/motivo/snapshot. Pendiente conservar entidades de anulación íntegramente y exigir motivo a clientes antiguos sin romper compatibilidad. |
| UI-FIN-13 | Implantado local: previsión 7/30/60/90 | TreasuryForecast existente y obligaciones con fecha | Saldo inicial + entradas - salidas; hipótesis visibles 90/70/100% y probabilidad manual. Rectificativas emitidas reducen cobro; datos sin fecha no se inventan. Sin cuenta EUR base, forecast.available=false y closing=null. |
| UI-FIN-14 | Implantado local: previsión manual idempotente | FinancialForecastItem.operation_key único, transacción, autorización y auditoría | Reenvío mismo token/datos conserva un registro, otros datos error; cancelación conserva fila. No crear pagos reales por recurrencia. Casos simultáneos ver FIN-19. |
| UI-FIN-15 | Parcial: vencimientos y resumen mensual | Facturación y eventos del motor existente | Listado paginado, link al origen, flujos y saldo de cierre separados por mes. Pendiente tabla paginada unificada de todos los eventos con impacto, filtros estado/origen/tipo y resumen semanal. |
| UI-FIN-16 | Parcial: clasificación de movimientos | Categoría financiera de contrapartida contable explícita | Solo asignación simple no revertida con categoría real; resto Sin clasificar. Pendiente categorías por conciliación, reparto de líneas y reglas completas; no inferir categoría por texto o importe. |
| UI-FIN-17 | Pendiente: multientidad y cuentas asignadas | Claves de sociedad, políticas y relaciones de obligación a cuenta | multiCompany=false. Segregación real en SQL/autorización y pruebas cruzadas antes de consolidar varias empresas. Forecast por cuenta no asigna obligaciones globales arbitrariamente. |
| UI-FIN-18 | Parcial: exactitud monetaria heredada | BigDecimal, control bancario y PurchaseCommitmentAnalysis | Nuevo DTO y sumas de proyección exactos; consumidor anterior compatible. Pendiente convertir cálculos float restantes de compromisos, control, créditos y multidivisa; currency conversion solo con tipo/fecha autorizados. |
| UI-FIN-19 | Pendiente: concurrencia PostgreSQL probada | Base aislada de prueba y dos conexiones/procesos reales | Verificar imports simultáneos, doble conciliación, reversión y reintento manual; una sola relación/pago/token y rollback coherente. Locks/índices escritos y pruebas SQLite no equivalen a carrera probada. |
| UI-FIN-20 | Parcial: performance | SQL, eager sums, páginas 10/25 y filtros backend | No cargar movimientos completos en React. Pendiente benchmark con gran volumen, paginar candidatos/historial/selectores y motor de obligaciones; ordenar/buscar tercero/proyecto en lista bancaria por campos normalizados. |
| UI-FIN-21 | Reutilizado: integración compras/proyectos/contabilidad | Facturas derivadas, compromiso residual, JournalPoster y AccountingSynchronizer | No presupuesto/oportunidad tratado como cobro garantizado; no orden confundida con factura ni doble obligación; no asientos ficticios. Relaciones de hitos/anticipos normalizadas pendientes. |
| UI-FIN-22 | Verificado local: responsive y permisos | Shell existente, tarjetas móviles, gates y datos locales | 1440×1000, 820×1180 y 390×844 sin overflow de página; importes reales, IBAN enmascarado, 403 al no autorizado; no nóminas individuales expuestas. |
| UI-FIN-23 | Parcial: gestión avanzada preservada | view=manage, formularios originales y deep links | Importación/reglas integradas; productos bancarios, lotes, automatismos, fiscal, presupuestos y edición avanzada conservan gestión anterior. Su acceso no equivale a adaptación visual completa. |
| UI-FIN-24 | Verificación: pruebas y build | SQLite aislada y PostgreSQL local de lectura | 90 pruebas relacionadas/1.880 assertions; tipos, lint, catálogo y build pasan. Suite global con incidencias adicionales documentadas en informe; no certificación de seguridad multientidad ni de concurrencia real. |

La migración aditiva de token de previsión se aplicó a PostgreSQL local; las pruebas usan SQLite aislada. No se han insertado datos de negocio para rellenar el diseño ni ejecutado movimientos financieros reales durante la verificación. Las capacidades incompletas permanecen false/null o en estado explícito y se planifican aquí.

## Fiscal — diseño por secciones, 11/10/2026 (solo local)

Referencia visual y especificación de Fiscal/Dashboard, Impuestos, Modelos y Periodos recibidas el 11/10. Incremento sobre la rama existente, sin publicar ni integrar. No altera el orden fiscal 303 → 390 → 347 ni sustituye las puertas FIN-03. Informe completo: [fiscal-redesign-review.md](fiscal-redesign-review.md).

| ID | Estado / capacidad | Dependencias | Criterio de aceptación |
| --- | --- | --- | --- |
| UI-FISC-01 | Implantado local: Fiscal padre navegable, exactamente tres hijos y detalle a pantalla completa | WorkspaceNavigation, AppShell y permisos vigentes | Padre abre /fiscal; chevron independiente; hijo activo expandido, deep links originales y ejercicio conservados; sin hijo Dashboard |
| UI-FISC-02 | Implantado local: cuatro vistas responsive y estados diferenciados | PageShell/PageHeader y componentes existentes | Desktop/tablet/móvil sin overflow global; consultas vacías no se confunden con capacidad ausente; no copiar cifras del mockup |
| UI-FISC-03 | Implantado local: IVA y retenciones documentales exactos con fuentes paginadas | Documentos existentes, DECIMAL, SQL SUM y BigDecimal | Excluir borradores/cancelados y gastos fuera de ámbito EUR/factura; rectificativas con signo; cada importe trazable; ningún agregado documental prepara o presenta por sí mismo |
| UI-FISC-04 | Pendiente: devengo fiscal completo de emitidas y anticipos | Clasificación de operaciones emitidas, snapshot/versión y normativa aplicable | Ordinarias/rectificativas/anticipos/exentas/no sujetas/ISP correctamente clasificados por fecha aplicable, sin duplicación; diagnóstico individual de fuentes excluidas |
| UI-FISC-05 | Parcial: revisión y deducibilidad originales conservadas; agregado confirmado pendiente | ExpenseFiscalReview, PurchaseFiscalReview, Model303Preview y conciliación FIN-03 | Reutilizar revisiones actuales con evidencia válida, periodo explícito y cuotas no deducibles/pendientes separadas; no asumir deducción total de legacy ni leer todos los libros en cada render |
| UI-FISC-06 | Pendiente: resultado 303 completo/confirmado | Puertas FIN-03.303, compensaciones, ajustes, normativa y censo | Resultado reproducible y versionado con fuentes/ajustes, revisión y ámbito; nullable hasta validación; no usar repercutido menos soportado como definitivo |
| UI-FISC-07 | Implantado local: catálogo real de tipos y alta aditiva de IVA | TaxRate, manage-tax + view-finance y auditoría | Crear tipo decimal no modifica porcentajes históricos/default; validaciones backend, evento auditado; retenciones no se activan como IVA en consumidores genéricos |
| UI-FISC-08 | Pendiente: vigencias, códigos y ciclo de activación/edición de tipos | TaxRate aditivo, consumidores de facturas/líneas/cuentas y periodos protegidos | Fechas explícitas sin solapamientos; porcentaje usado histórico inmutable; modificación mediante versión/nuevo tipo; no exponer borrado o activación sin backend autorizado |
| UI-FISC-09 | Parcial: exención de catálogo conservada; tratamientos especiales de operaciones pendientes | TaxRate.kind, evidencia fiscal por línea/documento y normativa | Porcentaje cero no sustituye clase fiscal; distinguir exención, no sujeción e ISP sin reescribir documentos; distribución por tratamiento solo sobre datos verificados |
| UI-FISC-10 | Implantado local: resumen de censo y acceso al editor versionado existente | CompanyProfile/CompanyCensusVersion, revisión de identidad, manage-tax y admin | Censo actual/revisado condiciona aplicabilidad/periodicidad; identidad modificada invalida el resumen; mantener motivo, referencia y protección de periodos preparados |
| UI-FISC-11 | Pendiente: clasificación/obligaciones de retenciones y catálogo integrado | ExpenseTaxLine/Expense, personal cuando exista, naturaleza profesional/trabajo/alquiler/otras | Mostrar categorías separadas y periodicidad/modelo aplicable revisados; sin agrupar todo en 111; alta/activación no se habilita hasta consumidores distingan kind fiscal |
| UI-FISC-12 | Parcial: capacidades 303/200 y declaraciones reales; catálogo de obligaciones completo pendiente | Censo, TaxReturn, CorporateTaxReturn y fuentes oficiales | No activar modelos por existencia del cálculo; 200 y restantes requieren aplicabilidad verificada; modelos informativos sin resultado económico ficticio |
| UI-FISC-13 | Implantado local: listado y ficha de declaración, resultado guardado y evidencia | TaxReturn/CorporateTaxReturn y servicios originales | Separar borrador/revisión/preparación/presentación; archivo privado y SHA-256 coincidente más fecha/referencia; falta/corrupción/inaccesibilidad => evidencia pendiente, sin mutar el registro |
| UI-FISC-14 | Parcial: registro manual de presentación original preservado | Endpoints y evidencias existentes, almacenamiento privado y permisos | No simular remisión AEAT; hash prueba integridad, no autenticidad; validar procedimiento/justificante real; endurecer transacciones/reintentos simultáneos de file y de Sociedades antes de ampliar automatismos |
| UI-FISC-15 | Pendiente: calendario aplicable y vencimientos internos | Obligaciones por sociedad, fuente/versionado AEAT, periodicidad, días inhábiles y domiciliación | Guardar fecha/procedencia/modalidad confirmadas y actualizar normativa; próximos vencimientos y filtros reales; no derivar fecha de filing_date o dar por válido deadline legacy 200 sin revisión |
| UI-FISC-16 | Parcial: consulta de ejercicios/series reales y periodos IVA condicionados por censo | FiscalYear, TaxReturn y CompanyCensus | Fechas YYYY-MM-DD sin desfase UTC; consulta no crea registros; trimestre solo con censo confirmado y ejercicio natural; ejercicios mensuales/no naturales necesitan dominio/verificación propia |
| UI-FISC-17 | Pendiente: gestión independiente de periodos por impuesto | Periodicidad revisada y entidades equivalentes auditadas antes de migrar | Límites coherentes, no solapamientos, protección concurrente, cierre/reapertura auditados; no confundir meses contables con periodos tributarios ni suponer retenciones trimestrales |
| UI-FISC-18 | Pendiente: cierre fiscal independiente y checklist automático completo | Obligaciones, evidencia de presentaciones, incidencias/revisiones y permisos específicos | Cerrar solo con criterios explícitos cumplidos; reapertura con motivo/auditoría y controles concurrentes; cierre contable no acredita cierre fiscal |
| UI-FISC-19 | Pendiente: segregación backend por sociedad | Modelo de empresa activa y company_id/contexto coherente en todas las fuentes/rutas/evidencias | Pruebas de lectura/escritura/descarga cruzadas negativas; nuevas vistas rechazan múltiples CompanyProfile con 409 y multiCompany=false; FiscalEntity no representa empresa activa; no afirmar aislamiento de rutas legacy |
| UI-FISC-20 | Parcial: documentos/exportaciones existentes preservados | Almacenamiento privado y exportación CSV original | Consultar justificantes autorizados; adaptar anexos/requerimientos/historial y exportaciones al diseño sin gestor duplicado; PDF/CSV de trabajo no se anuncian importables/presentados ante AEAT |
| UI-FISC-21 | Parcial: integraciones contable y financiera existentes preservadas | VatLedger/VatSettlement, TaxReturnPayment, TreasuryForecast | Una obligación, sin duplicar documento ni pago; diferenciar estimado/declarado/pendiente/pagado; no trasladar KPI documental a tesorería ni pagar automáticamente |
| UI-FISC-22 | Pendiente: migración de floats legacy y cobertura de cálculos Sociedades | VatReport/VatLedger/VatSettlement/CorporateTaxCalculator, redondeos/reglas oficiales y fixtures de regresión | Decimal exacto de extremo a extremo, histórico reproducible, umbrales/versiones comprobados; no reescritura masiva durante rediseño |
| UI-FISC-23 | Parcial: flujos avanzados originales accesibles | Páginas /tax, /tax/models/303, /company-fiscal/census, /company-fiscal y /corporate-tax | Acceso no equivale a rediseño completo de formularios de revisión/presentación/ejercicios; adaptar incrementalmente sin cambiar transiciones ni permisos |
| UI-FISC-24 | Parcial: validación local y suite fiscal; concurrencia específica pendiente | SQLite aislada, PostgreSQL local de lectura, entorno *_concurrency_test y EXPLAIN con volumen real | Pruebas funcionales/permisos/evidencia/fechas y regresión, responsive y build; concurrencia simultánea y límites de volumen no declarados verificados por tests omitidos |

Verificación final de esta fase: 142 pruebas relacionadas (138 correctas, 4 omitidas, 2019 aserciones); tipos, lint, ES/EN, 22 comprobaciones de navegación y compilación correctos. Revisión visual de las cuatro vistas a 1440, 820 y 390 px sin desbordamiento horizontal. La suite general conserva las cuatro incidencias de fases anteriores, detalladas en el informe. Sin commit, push, merge, migraciones ni datos de negocio creados para completar el diseño; producción sin cambios.

### Contabilidad — diseño por secciones, 23/10/2026 (solo local)

Implementación incremental de las cinco vistas. Informe de los 37 puntos, límites y pruebas: [accounting-redesign-review.md](accounting-redesign-review.md). Reutiliza el dominio existente; no se considera publicada y no añade facturación, fiscalidad ni código Nexo.

| ID | Estado y capacidad | Dependencias | Criterio de aceptación |
| --- | --- | --- | --- |
| UI-ACC-01 | Implantado local: cinco destinos y navegación de detalle | WorkspaceNavigation, gates y shell existentes | Jerarquía canónica conservada, Vista general explícita, Informes abre Balance, enlaces antiguos y ejercicio preservados |
| UI-ACC-02 | Implantado local: indicadores, grupos y gráficos desde posted | LedgerAccount/JournalLine/JournalEntry | Debe/Haber exactos; draft excluido; resultado separado de patrimonio; ausencia de movimientos no se rellena con mockup |
| UI-ACC-03 | Parcial: ecuación y balance provisional por naturaleza | Integridad del plan, aperturas y periodificación | Diferencia visible; no se presenta como definitivo ni balance estatutario; validar signo de correctoras y saldos previos |
| UI-ACC-04 | Implantado local: listado de asientos | Consultas SQL, permisos | Búsqueda/fecha/estado/tipo/cuenta/ejercicio, ordenación y paginación backend sin límite silencioso 250 |
| UI-ACC-05 | Implantado local: borradores y ficha completa | Misma entidad JournalEntry, líneas y audit log | Crear/editar en ejercicio/mes abierto, excluir de informes, validar al postear; mismo ID, número definitivo único; reintento sin duplicado |
| UI-ACC-06 | Implantado local: normalización monetaria JournalPoster | Brick Math y DECIMAL existentes | No floats al validar/normalizar escritura; HALF_UP por línea, suma exacta, negativos/no finitos/doble lado/descuadre y límite de columna rechazados |
| UI-ACC-07 | Parcial: inmutabilidad ORM y reversión | Modelos y poster existentes | No editar/borrar posted mediante endpoints/ORM; reversión trazada, original preservado, sin repetición. Pendiente protección ante SQL directo y todos los procesos externos |
| UI-ACC-08 | Implantado local: plan/ficha y acceso a gestión | LedgerAccount y ChartOfAccountsController | Cuentas reales, jerarquía/procedencia conservadas, filtros/paginación, desactivación y cuentas con movimientos protegidas; no borrar históricos |
| UI-ACC-09 | Parcial: saldos de cuentas y grupos | Sumas SQL de apuntes posted | Inicial, Debe/Haber y final coherentes por ejercicio; Mayor con orden estable y ventana antes de paginar. Pendiente agregación de padres por jerarquía, sin inferir saldo agregado de padre sin movimientos |
| UI-ACC-10 | Implantado local: Diario y Mayor de trabajo | Fuente común de apuntes | Diario incluye cada línea; Mayor exige cuenta; saldo acumulado entre páginas, fechas y filtros consistentes; detalles a página completa |
| UI-ACC-11 | Parcial: sumas y saldos de trabajo | Inicial del ejercicio y apuntes del periodo | Mostrar inicial neto, Debe/Haber y final neto exactos; incluir cuentas con inicial aunque sin movimiento del periodo; validar continuidad con aperturas |
| UI-ACC-12 | Pendiente: matriz oficial de estados PGC | Modelo normal/abreviado/PYMES aplicable y mapeo versionado de cuentas | Activo/pasivo corriente/no corriente, patrimonio y PyG explotación/financiero/impuesto; trazabilidad, sumas y casos oficiales revisados por asesoría |
| UI-ACC-13 | Pendiente: comparativas y detalle de informes | Periodos comparables con datos reales y matriz UI-ACC-12 | No fabricar ejercicio anterior ni porcentajes con denominador inválido; mismos filtros en pantalla/exportación |
| UI-ACC-14 | Pendiente: ECPN y EFE contables | Matriz y movimientos patrimoniales/clasificación de flujos | Reconciliar con balances; no sustituir EFE por gráfico bancario ni inventar movimientos |
| UI-ACC-15 | Parcial: CSV completo de apuntes contabilizados | Respuesta stream, permisos y filtros | Exportar sin límite 250, sin drafts, con periodo/cuenta/búsqueda/tipo y mitigación de fórmulas; CSV de trabajo, no libro legalizado; PDF/XLSX de estados pendientes |
| UI-ACC-16 | Parcial: libros oficiales, consulta y capacidades explícitas | Diario, Balance y libros de IVA existentes | Cinco tarjetas, pestañas mercantiles/fiscales/configuración; sin botones de generación/estado legalizado ficticios; IVA no sustituye libros mercantiles |
| UI-ACC-17 | Pendiente: generación/versiones de libros oficiales | Modelo de libro/artefacto/evidencia, empresa/ejercicio, formato aplicable, almacenamiento privado y permisos | Integridad previa, usuario/fecha/filtros/hash/versiones sin sobrescribir; inventarios/cuentas anuales completos, no un balance suelto |
| UI-ACC-18 | Pendiente: actas y socios vinculados | Documentos societarios reales y permisos | No inventar decisiones/participaciones; referencias documentales auditadas sin crear sistema societario paralelo |
| UI-ACC-19 | Pendiente: legalización verificable | Formatos, procedimiento y justificantes del Registro Mercantil | Diferenciar preparado/generado/pendiente/legalizado/incidencia; evidencia antes de legalizado; sin simular presentación |
| UI-ACC-20 | Parcial: periodos/cierre/apertura existentes preservados | AccountingPeriodManager/FiscalYearClosing/DocumentNumber | Draft bloquea cierres y se excluye de balances legacy; continuidad y apertura única requieren revisión completa de carreras y reglas; no afirmar cierre integral validado |
| UI-ACC-21 | Parcial: integraciones de facturación/tesorería/fiscal existentes | source/event, synchronizer, documentos, bancos y cálculos fiscales | Factura/abono/cobro/pago con trazabilidad sin duplicación; no sync al abrir vista. Revisar fallbacks 700/600, divisas/anticipos/naturaleza/retenciones y transferencias contables antes de ampliarlas |
| UI-ACC-22 | Pendiente: aislamiento multiempresa completo | Contexto empresa activa y company_id coherente en todo el ledger | Pruebas negativas lectura/escritura/exportación cruzada; mientras, nuevas/antiguas rutas accounting rechazan múltiples CompanyProfile con 409; no declarar segregación integral por este guard |
| UI-ACC-23 | Parcial: auditoría de cuentas/apuntes/asientos | AuditableObserver y AuditLog | Eventos de creación/cambios/reversión y draft, actor y fecha; borrado de líneas de draft auditado. Historial de libros/cierres y retención requieren circuito propio |
| UI-ACC-24 | Pendiente: ensayo multiproceso y edición obsoleta | PostgreSQL aislado, worker/barrier y contexto transaccional | Probar contador/posteo doble/reversión/close/open/reintentos source/event; detectar edición obsoleta; los tests SQLite secuenciales no acreditan concurrencia real |
| UI-ACC-25 | Pendiente: importador de asientos | Formato confirmado, preview, cuentas/ejercicio, reglas, duplicados y auditoría | No insertar sin validación y confirmación; rechazar descuadre; resultado trazado e idempotente; no simular importación |
| UI-ACC-26 | Pendiente: notas/diarios/terceros/centros y adjuntos adicionales | Contratos de detalle UI-JOURNAL, datos reales y permisos | undefined/capacidad ausente distinguida de null/[] consultado vacío; no inventar campos o documentos |
| UI-ACC-27 | Parcial: diseño, accesibilidad y validación | Componentes del shell y CSS scoped | Cinco vistas responsive, foco, etiquetas ES/EN, contraste; formularios avanzados existentes preservados; pruebas/tipos/lint/build y reporte real de fallos |
| UI-ACC-28 | Pendiente: precisión integral de servicios legacy | Campaña de casos, cálculos de cierre/plantillas/fiscal y equivalencias verificadas | Migrar floats fuera de JournalPoster sin alterar históricos; reconciliar resultado y cierres/reaperturas, no solo redondear al final |

Actualiza el alcance histórico de UI-JOURNAL-01/07/10 y de los hubs del shell: el nuevo listado tiene consulta backend y ficha completa; se conserva el acceso de gestión legacy para mapeos/cierres/terceros. La duplicación de asientos, diarios y adjuntos aún no se anuncia como disponible. Pruebas de concurrencia, dominio de libros y validación contable de estados continúan pendientes.

Verificación final: 120 pruebas relacionadas correctas (2374 aserciones), 25 comprobaciones frontend de navegación y cinco vistas verificadas a 1440/820/390 px sin desbordamiento de documento. Suite general: 848 pruebas, 839 correctas, cuatro incidencias preexistentes y cinco omitidas; no se declara toda la suite verde. Tipos/lint correctos; detalle de ES/EN/build en el informe. Sin commit/push/merge; producción sin cambios.

## UI-COMP — Empresa: diseño y administración corporativa, 23/10/2026

Referencia: imagen «ChatGPT Image 23 Oct 2026, 01_47_22» y especificación
«AREVANTES ERP — IMPLEMENTACIÓN DEFINITIVA DEL MÓDULO EMPRESA».
Implantación local en `ai/sidebar-navigation-redesign`; no publicada ni integrada
mediante commit/push/merge. Informe: [company-redesign-review.md](company-redesign-review.md).

Se reutilizan Person/Staff, el dominio laboral HR, permisos, auditoría,
CompanyProfile, datos fiscales, seguridad y herramientas administrativas. El
archivo KnowledgeDocument mantiene su función de conocimiento de IA. Al no
existir un archivo corporativo compatible, se añade un archivo mínimo separado,
privado y versionado, sin copiar documentos laborales, facturas o adjuntos previos.

| ID | Estado y alcance | Dependencias | Criterio de aceptación / verificación |
| --- | --- | --- | --- |
| UI-COMP-01 | Implantado local: Empresa navega al dashboard; hijos Personal, Documentos y Configuración | Navegación autorizada existente | Texto/icono navegan, chevron independiente, exactamente tres hijos, detalle mantiene selección; pruebas PHP/JS y revisión en navegador |
| UI-COMP-02 | Implantado local: dashboard real | Perfiles laborales, documentos autorizados, contratos y tareas existentes | No contar usuarios ni personas sin perfil como empleados activos; excluir colaboradores externos del KPI de empleados; conteo global de vencimientos independiente del preview limitado; null restringido distinto de 0 consultado |
| UI-COMP-03 | Implantado local: Personal y ficha completa | Person, HrEmploymentProfile, departamentos e historial existentes | Filtros/paginación SQL; alta transaccional sin usuario automático; número laboral único; edición con huella, conflicto 409 al quedar obsoleta; retorno conserva filtros |
| UI-COMP-04 | Implantado local: contratos, acreditaciones documentales y ausencias administrativas | HrContractChange, HrEmploymentDocument y HrLeaveRequest | Historial y documentos paginados, fechas/estado reales; no motivos/diagnósticos/adjuntos médicos en Empresa; documentos laborales de otros empleados requieren permiso sensible, incluso por enlace antiguo |
| UI-COMP-05 | Implantado local: archivo corporativo privado | Migración aditiva 2026_10_23_020000 y disco privado existente | Carga PDF/imagen/Word <=12 MB validada por contenido/extensión; metadatos, categorías, acceso restringido/administración de personal, autor, expiración; búsqueda y paginación SQL |
| UI-COMP-06 | Implantado local: versiones y trazabilidad documental | UI-COMP-05, AuditLog y SecurityEventRecorder | No sobrescribir versiones por ORM; descarga autorizada, vínculo documento/versión, hash íntegro, sin rutas de disco en DTO; bloqueo/revisión, reintento inicial idempotente; rollback de BD limpia nuevos archivos; archivar conserva historial |
| UI-COMP-07 | Implantado local: Configuración y accesos a herramientas reales | CompanyProfile y endpoints existentes con sus permisos | Editar datos corporativos sin copiar credenciales/IBAN al payload; identidad canónica; enlaces autorizados a usuarios, series, seguridad, auditoría y copias; sin exportaciones/restauraciones ficticias |
| UI-COMP-08 | Implantado local: adaptación visual y validación | Shell existente, CSS de Empresa, ES/EN | Cuatro vistas revisadas a 1440/820/390 px, ficha profesional y carga móvil; formularios etiquetados/foco, tablas con scroll interno y tarjetas móviles; tipos/lint/catálogo/build y pruebas documentados |
| UI-COMP-09 | Pendiente: contexto multiempresa integral | Empresa activa en sesión, pertenencia de HR/usuarios/almacenamiento e índices/autorización en todo el ERP | Aplicar empresa a todas las consultas, escrituras, descargas y exportaciones con pruebas IDOR; mientras exista más de un CompanyProfile, nuevas rutas Empresa bloquean con 409. No equivale a segregación global de HR legacy |
| UI-COMP-10 | Pendiente: registro estructurado de formación | Modelo aprobado de formación, emisor, realización, acreditación y permisos | Registrar curso y acreditación sin inferirlo de un PDF; caducidades consultables, auditoría y filtros SQL. Hoy solo se consultan certificados/prevención existentes y autorizados |
| UI-COMP-11 | Pendiente: carpetas y relaciones corporativas | Dominio de carpetas real y relación autorizada con empleado/proyecto/OT/cliente/proveedor | Crear/mover carpetas y enlaces sin duplicar archivos; aislar datos sensibles; validar permisos de ambos extremos y evitar referencias huérfanas; categorías actuales no se llaman carpetas |
| UI-COMP-12 | Pendiente: checklist/porcentaje verificable de configuración | Definición de criterios, denominador y evidencia por apartado | Cada estado deriva de validación real; distinguir no configurado/no consultado/no autorizado; no mostrar 85% ni conexiones activas por existir un formulario |
| UI-COMP-13 | Pendiente: conexiones y notificaciones corporativas | Catálogo de integraciones aprobado, verificaciones reales, configuración de canales y auditoría | Conectar/verificar/desconectar con permisos, errores y secretos protegidos; cambiar canales corporativos solo con backend; hoy se conservan las herramientas existentes, sin estado de salud simulado |
| UI-COMP-14 | Pendiente: archivo reforzado y ciclo de retención | Política de retención/recuperación, antivirus configurado, bloqueo de BD/almacenamiento y operaciones | Validar recuperación real y escaneo operativo; los eventos ORM impiden sobrescritura pero no sustituyen un almacén WORM ni restricciones de escritura directa SQL. No se ofrece eliminación definitiva |
| UI-COMP-15 | Pendiente: concurrencia integral entre formularios antiguos/nuevos | Unificación de bloqueos/revisión HR y CompanyProfile, pruebas PostgreSQL simultáneas | Dos sesiones reales no pierden cambios entre rutas legacy y nuevas; hoy se verifica edición obsoleta y bloqueo del flujo nuevo, no se certifica el sistema legacy completo |
| UI-COMP-16 | Pendiente: calendario/listados completos de alertas y notificaciones | Servicio común de vencimientos y política de deduplicación | Alertas ligadas al origen con permisos; no duplicar tareas al consultar; dashboard actual muestra próximos 30 días y previews acotados, total KPI global |
| UI-COMP-17 | Pendiente: revisión transversal de privacidad HR antigua | Matriz de acceso sensible y flujos HR fuera de Empresa | Revisar todos los endpoints/exports/tareas/mutaciones antiguos. Este corte protege DTO profesionales y accesos directos a fichas/documentos/lectura de ausencias; no declara una auditoría exhaustiva del ERP |

Verificación del corte: 100 pruebas dirigidas aprobadas (1165 aserciones), 30
aserciones de navegación frontend; compilación y controles frontend correctos.
Suite global: 871 pruebas, 862 aprobadas, 3 fallos y 1 error anteriores en Catálogo,
Analítica ejecutiva, identidad de proveedor y escenario de planificación; 5 omitidas.
Las últimas paginaciones se verificaron adicionalmente con la selección dirigida.
La migración fue aplicada únicamente a PostgreSQL local. No se crearon registros
de negocio de demostración en esa base; fixtures y cargas de prueba se ejecutaron
en SQLite aislado y almacenamiento temporal.

## Publicación general solicitada — 23/10/2026

El usuario autoriza publicar el diseño acumulado y continuar los detalles por
incrementos. Candidato reconciliado con `develop` y las funciones vigentes de
`main`; copia privada previa verificada y tablas nuevas protegidas frente a
API pública. Ver [registro de lanzamiento](release-general-redesign-2026-10-23.md).
Las limitaciones de UI-COMP y de cada sección siguen abiertas; la publicación
no las convierte en capacidades implantadas. Confirmación productiva pendiente
del despliegue y smoke tests, sin datos locales de demostración.

## 2026-10-23 — Instancia local única de desarrollo

Se unifica la revisión local de este trabajo en `http://localhost:8000`, servida
por la copia de este chat, con las plantillas de instalaciones de propuestas.
Se detiene el servidor de la copia anterior; no quedan servidores de aplicación
en 8001 ni 8023. Vite usa 5173 únicamente como auxiliar de recarga automática.
`./scripts/dev-local.sh` fija ambos puertos y rechaza arrancar otra instancia si
están ocupados. El criterio queda registrado en `AGENTS.md` para los siguientes
cambios. Las bases de otras copias no se borran ni se mezclan.

Verificación local: `/login` devuelve 200, el formulario de nueva propuesta abre
en el navegador con las cuatro plantillas de demostración y el proceso de
arranque queda separado de la sesión de comandos. El trabajo continúa local;
no implica publicación ni integración automática de otras ramas.

## 2026-10-23 — Plantillas de instalaciones para propuestas

Implantado el guardado, actualización y eliminación de instalaciones predefinidas
con permiso `manage-quotes`. La creación/edición de propuestas permite consultar
sus líneas y añadirlas manteniendo las existentes. Se copian precios con tres
decimales, IVA incluido, descuentos, opciones y componentes anidados con nuevos
identificadores; las propuestas existentes quedan independientes de la plantilla.
No se guardan datos de cliente/proyecto en la plantilla ni se generan documentos
al guardarla. La migración crea una tabla nueva sin modificar presupuestos.

Verificación: 915 pruebas correctas, seis omitidas, TypeScript, ESLint, Pint y
build. Ensayo en navegador: plantilla solar de 12 paneles, ajuste a 14 y guardado
de borrador y nueva plantilla, conservando las 12 unidades de la original.
Los ejemplos/precios y usuario demo se restringen a local/testing mediante un
seeder explícito. La publicación autorizada se tramita por PR a main y se valida
con el monitor de Laravel Cloud y comprobaciones de rutas, esquema y assets.

## 2026-10-23 — Habilidades técnicas mediante casillas

Se sustituye la introducción de códigos de habilidades por una lista de casillas
con nombres legibles en perfiles de técnicos y en nuevas plantillas de trabajo.
El catálogo reúne las capacidades estándar y las ya utilizadas en perfiles,
plantillas y órdenes, preservando las habilidades personalizadas. Los códigos
internos permanecen estables para mantener las asignaciones existentes.
Los avisos de asignación y la lista de plantillas muestran los nombres legibles.
Desmarcar todas las casillas vacía correctamente la lista del técnico. Se conservan
los permisos de gestión de instalaciones y las comprobaciones de disponibilidad.

Verificación: 12 pruebas relevantes / 66 aserciones, tipos, ESLint y revisión en
navegador de selección y guardado de Electricidad e Instalaciones solares en el
usuario ficticio local. Sin migraciones ni cambios a perfiles de producción
como parte de la publicación.


### Órdenes de trabajo: contenido cortado bajo el calendario (2026-10-24)

- Implantado en local: listado y detalle apilados hasta pantallas amplias (2xl), columnas sin anchura mínima intrínseca y desplazamiento horizontal limitado a cada tabla. Cabecera del detalle adaptable a varias filas.
- Verificación: TypeScript y ESLint correctos. La base local no contiene órdenes; pendiente comprobación visual con una orden y publicación en producción.
- Criterio de aceptación: listado y detalle legibles sin solapamientos ni contenido cortado en la división, manteniendo accesibles las acciones y el desplazamiento de tablas.


<!-- Preserved production review before release integration -->

# Roadmap unificado de Arevantes

## Identidad corporativa — 25/10/2026

- **BRAND.01 · Implantado e integrado en local:** maestro `public/brand/arevantes-logo.svg`, idéntico a `Group.svg`, SHA-256 `ccf9d9cb2ef4a56ed3ba9e89f8f87cd51ff378a10e8671ff971dbc7607a10394`. Único SVG oficial; retiradas variante antigua y recreaciones del shell y PDF. Sidebar y navegación conservados; retirado el símbolo decorativo sesgado para no deformar la marca.
- **BRAND.02 · Implantado y probado:** edición directa de Empresa → Configuración → Logo y marca, archivos privados, campo existente `CompanyProfile.logo_path`, permiso `manage-tax`, sin migraciones. Servicio `CompanyBrand`, contrato Inertia `branding`, fallback oficial para recurso no configurado/ausente y restauración. SVG validado con lista permitida y bloqueo de contenido activo/referencias externas, sin modificar los aceptados. Raster existentes admitidos. Vistas públicas reciben maestro; área autenticada y documentos reciben recurso configurado.
- **BRAND.03 · Resuelto y verificado:** soporte de los colores estáticos Display P3 del maestro en el lector SVG de Dompdf mediante parche Composer bloqueado por hash. Conversión de espacio de color a sRGB al emitir vectores PDF; no altera el archivo ni genera otra versión ni rasteriza. Alcance y límites en `patches/README.md`. Pruebas de ambos colores y ausencia de objetos raster; revisión visual de las tres páginas del presupuesto. Servicios/plantillas de venta y compra probados. PDF archivados inmutables.
- **BRAND.04 · Integrado y comprobado en la instancia única:** cambios de `d539` fusionados en `ffe1`, respetando trabajo ajeno; visible en `http://localhost:8000/company/settings`. Comprobados en navegador subida, guardado, persistencia tras recargar, restauración y carga del maestro. Inicialización local al SVG oficial con archivo WebP previo conservado; cuenta QA temporal eliminada. No publicado en producción.
- **Verificación:** 37 pruebas, 380 aserciones; TypeScript, build, Pint, ESLint y Prettier correctos. SVG idéntico byte por byte. Captura en `output/playwright/company-branding-restored.png`; detalles y archivos en [implementación del branding](company-branding.md).

- **Ajuste solicitado de sidebar:** retirada la línea decorativa CSS `::after` bajo el logo; presentación blanca exclusivamente dentro de `.sidebar-brand` con filtro CSS, autorizada expresamente por el usuario. El trazo integrado en el SVG se conserva y se ve blanco junto con el resto del logo. Maestro y colores de las demás vistas/PDF intactos.

- **BRAND.05 · Nuevos originales, implantados en local:** `logo.svg` sustituye el maestro principal (`arevantes-logo.svg`, SHA-256 `a8874c40789e6cc39489e0c0598784151c15cb8fd9cb9fad29407984d483907e`); `logo_dark.svg` se incorpora como variante oficial para fondo oscuro (`arevantes-logo-dark.svg`, SHA-256 `269be205829ef12a4a39ab21e78543d3463664ea1a5eef4ba17d5195512526f9`). Ambos conservados byte por byte. Contrato Inertia aditivo para variante oscura y fallback; componente común elige según tema o fondo explícito. Sidebar y panel oscuro de acceso usan variante oscura sin filtros; previsualización de Empresa sobre blanco mantiene principal. Una personalización existente mantiene su propio recurso en ambos temas, sin sustituirla por otra marca. Pruebas de selección de tema/fondo, contrato y hashes. Esta actualización posterior a v2026.10.25.2 está integrada en localhost:8000, no publicada.

## Estado vigente y orden de ejecución — 05/10/2026

**Prioridad ACC-PGC.01 (05/10):** revisión solicitada frente al PGC del BOE.
Primera corrección estructural: emisores de facturas EUR conectados a maestros
de proveedores, cuentas 4000/4100 individualizadas, cuenta del gasto conservada
para sus pagos, recuperación no destructiva de maestros y diagnóstico contable.
Asientos automáticos unificados con motor validado, contador de sincronización
corregido y protección de cuentas con movimientos. Develop, no producción.
No se reescriben históricos. Auditoría y secuencia en
[revisión contable PGC](accounting-pgc-review-2026-10-05.md).
ACC-PGC.02: conciliar saldos genéricos y terceros históricos, sin reclasificación
silenciosa. ACC-PGC.03: naturaleza por línea de compra/venta y cuentas concretas
en cobros. ACC-PGC.04: inmovilizado, existencias, personal, divisas y cierre completo.
Estos requisitos alimentan el roadmap fiscal 303/390/347; no lo sustituyen ni
permiten declarar cumplimiento PGC completo antes de cerrar las puertas pendientes.
Verificación: 733 pruebas superadas, 5 omitidas, 10.863 aserciones; 61 contables
en PostgreSQL, 540 aserciones. Migración reversible comprobada y aplicada en local.
Recuperadas 5 identidades: 6 proveedores locales con ambas cuentas. Hash confirma
documentos/asientos/pagos intactos; 17 gastos históricos aún pendientes de conciliar.
Build, tipos, lint y ES/EN correctos. Limitación CRM/Arevia de la suite PostgreSQL
documentada en el informe; no forma parte del bloque contable declarado verificado.

**Incremento FIN-03.303, comparación de liquidaciones guardadas (05/10):**
en develop, pantalla del 303 con liquidación contable del mismo ejercicio/trimestre.
Cuotas guardadas frente a candidatas y saldo provisional en céntimos; este saldo
no es la casilla 71 oficial, porque no incorpora compensaciones ni otros ajustes.
Evidencia de libros guardada frente a libros actuales: documentos añadidos,
retirados y modificados, incluso identidad cambiada con importes iguales.
Sin liquidación o sin snapshot compatible no se declara equivalencia. Estados
preparado/presentado claramente protegidos; ninguna actualización automática de
snapshot, factura, asiento o liquidación. Una consulta limitada al periodo,
sin N+1 ni migraciones. `ready=false`; producción sin cambios.
Siguiente puerta: tratamiento auditado de diferencias y revisión de operaciones
emitidas; después controles de resultado/compensación y expediente fiscal nuevo.
No habilitar presentación por la mera coincidencia de totales. Continúa el orden
303 → 390 → 347, sin abandonar el resto del roadmap operativo.
Verificación final: 724 pruebas superadas, 5 omitidas, 10.820 aserciones; 36 pruebas
específicas y 435 aserciones también en PostgreSQL aislado, base temporal eliminada.
TypeScript, lint, ES/EN y formato comprobados. Referencia oficial 2026 contrastada
en el anexo fiscal. Sin cambios de datos fiscales reales.
Build correcto; mantiene los avisos de tamaño de bundles existentes. Guardas
adicionales rechazan snapshots con resúmenes incompletos o cuotas no numéricas.

**Incremento FIN-03.303, diagnóstico de conciliación (05/10):** nueva sección
«Conciliación del 303» en `/tax/models/303`, develop. Compara cuotas candidatas
con los libros por fecha de factura y saldos contables de IVA, conservando los
libros originales antes de incorporar documentos de otro periodo. Diferencias
por documento: pendiente de revisión, asignado a otro periodo, incorporado desde
otro periodo o cuota documental distinta. Acumulación por céntimos y documento;
las diferencias que se compensan entre sí siguen visibles individualmente.
Detecta discrepancias entre resumen y filas como diferencia sin explicar.
Evidencias pendientes o totales desconocidos impiden mostrar coincidencia.
Diagnóstico de solo lectura, sin consultas adicionales ni migraciones: no cambia
facturas, asientos ni liquidaciones. Coincidencia numérica no habilita presentar.
Las liquidaciones compatibles aún utilizan libros originales; no se sustituye
su cálculo por candidatos incompletos. Primera fase de la puerta de conciliación
completada; siguiente: comparación con borradores guardados y tratamiento auditado
de diferencias antes de habilitar preparación fiscal nueva. Producción sin cambios.
Suite completa: 718 superadas, 5 omitidas, 10.769 aserciones.
30 pruebas específicas, 387 aserciones también en PostgreSQL aislado; base temporal
eliminada. TypeScript, lint, ES/EN y formato comprobados. Build correcto,
con avisos existentes de tamaño de bundles; sin nuevas dependencias de UI.

**Incremento FIN-03.303, periodos explícitos también en gastos (05/10):**
en develop, revisión con referencia documental, fecha de registro, ejercicio y
trimestre de deducción. Comparte validación y protección de periodos con compras,
sin cambiar fechas, importes, pagos ni asientos de la factura. Conserva la base
documental completa y la cuota realmente deducible, incluso con deducción parcial.
Proyección preliminar v4: candidato una sola vez en el destino; asignación a otro
periodo visible en origen; evidencia obsoleta pendiente en destino. Revisiones
anteriores sin periodo explícito necesitan nueva confirmación, sin backfill.
Alcance: mismo ejercicio 2026, 2T–4T, operaciones interiores soportadas. No
presentable ni desplegado en producción. Siguiente puerta fiscal: conciliar la
proyección con libros y liquidaciones compatibles antes de preparar declaraciones;
después ampliar portes, deducción parcial de compras y ejercicios/regímenes.
Mantiene el orden integrado del 303, 390 y 347 y el resto del roadmap operativo.
Verificación: 714 pruebas superadas, 5 omitidas, 10.751 aserciones; 32 pruebas
específicas y 411 aserciones también en PostgreSQL aislado. Migración reversible
comprobada y aplicada en localhost; base temporal eliminada. TypeScript, lint,
catálogo bilingüe y formato comprobados. Build correcto; conserva los avisos
de tamaño de bundles existentes. No se modifican datos fiscales reales.

**Publicación selectiva del idioma (05/10):** español nativo desplegado en
producción por PR131, versión efectiva `v2026.10.05.2`, commit
`f5890858f81fbabc0429aac95b1f8eecd4e2f843`. Laravel Cloud confirmó
`depl-a2e82a80-ddc1-460a-81fc-b038e2266f30` con éxito; `/up` y `/login` HTTP 200,
login sin preferencias con `lang="es"`. Inglés explícito conservado. Publicación
solo del idioma: no lleva funciones/migraciones fiscales pendientes de develop.
Requisito de reconciliación main/develop completado (05/10): conflictos históricos
resueltos por bloque tras comprobar que las correcciones publicadas ya estaban
conservadas. Ninguna clave/valor de traducción publicado se pierde; código funcional
idéntico al develop probado. 710 pruebas superadas, 5 omitidas, 10.688 aserciones.
Evidencia en [registro de reconciliación](branch-reconciliation-2026-10-05.md).
La publicación fiscal sigue necesitando sus puertas funcionales y de preparación;
reconciliar Git no equivale a validar un modelo oficial ni a desplegarlo.

**Incremento FIN-03.303, periodo de deducción de compras (05/10):** revisión
auditada con fecha de registro, ejercicio y trimestre de deducción explícitos.
Sin rellenar retrospectivamente revisiones guardadas: las antiguas sin periodo
quedan pendientes de nueva confirmación. Modelo preliminar v3 distingue fecha
de factura y periodo asignado; una compra revisada puede deducirse en un trimestre
posterior compatible de 2026 (2T–4T), sin modificar sus fechas ni libros existentes.
La factura aparece una sola vez como candidata en el trimestre seleccionado y
en el de origen se muestra como asignada a otro periodo. Evidencia modificada
queda pendiente también en el destino, no desaparece silenciosamente.
Autor, motivo, referencia y cambios de periodo conservados en auditoría.
No se admite registro anterior a factura/futuro ni trimestre anterior al registro.
Protegidos origen, registro, periodo de deducción anterior y nuevo; un origen
contable cerrado o ya preparado/presentado sigue bloqueado, sin bypass para
históricos. Solo compras interiores ya admitidas; la extensión a gastos se completa
en el incremento v4 descrito arriba. Sigue no presentable; los libros y liquidación compatibles
no se recalculan con esta proyección. Pendiente
conciliar diferencias con libros/liquidaciones, asignar portes documentales,
deducción parcial de compras y otros ejercicios/regímenes. Develop, no producción.
Verificación: 710 pruebas superadas, 5 omitidas y 10.688 aserciones; 28 pruebas
específicas y 348 aserciones también en PostgreSQL aislado. Migración reversible
y aplicada en localhost; base temporal eliminada. TypeScript, lint y ES/EN correctos.

**Incremento FIN-03.303, revisión fiscal de compras y español nativo (05/10):**
la plataforma arranca en español tanto pública como autenticada, incluso con
APP_LOCALE heredado en inglés; elección explícita de inglés conservada en sesión.
Revisión desde documentos del 303 en `/tax/purchases/{purchaseDocument}/classification`:
solo administradores, clase corriente/inversión/pendiente, autor, fecha, motivo,
referencia documental y snapshot fiscal, con historial auditable. Confirmación
humana de cotejo con factura, EUR, IVA interior general sin caja, clase única,
deducción íntegra y mismo trimestre de factura. Primer alcance: facturas
registradas, proveedor ES con identidad conservada, tipos 4/10/21 y desglose
exacto, incluidas líneas libres. Portes, diferencias, deducción parcial, casos
mixtos, rectificativas y otros regímenes siguen pendientes. Revisión vigente
alimenta candidatos 28/29 o 30/31 sin recalcular céntimos ni modificar libros,
pagos o asientos. Cambios fiscales invalidan revisión; pagos y recepción de stock
no. Formularios obsoletos rechazados; cierre de ejercicio/mes o liquidación
preparada/presentada protege la revisión. Migración reversible aplicada en
localhost tras ensayos en PostgreSQL aislado. Develop; no presentación oficial
ni despliegue a producción en este corte. Próximo: periodo registral/deducción
explícito, asignación documental de portes/diferencias y deducción parcial.
Verificado: 705 pruebas superadas, 5 omitidas y 10.597 aserciones; 25 pruebas
específicas y 249 aserciones también en PostgreSQL aislado. Migración reversible;
base temporal eliminada. ES/EN, TypeScript y lint correctos. No se han clasificado
compras reales ni modificado importes o pagos automáticamente.

**Incremento FIN-03.303, diagnóstico documental de compras (05/10):** el 303
muestra en la evidencia recibida los motivos concretos de bloqueo de cada compra,
con enlace al documento: registro, identidad fiscal conservada, país, portes,
desglose y diferencias entre líneas y cabecera. Las líneas personalizadas sin
producto de inventario también se comprueban. Se usan los céntimos almacenados,
sin recalcular cuotas ni atribuir automáticamente IVA a portes o diferencias.
La estimación histórica del 21 % de portes permanece solo en el libro compatible;
no habilita deducción en las casillas oficiales. Consulta de solo lectura, sin
migraciones, cambios de facturas, pagos ni asientos. Compras siguen pendientes:
el siguiente corte es revisión fiscal persistida/auditada, clase de operación,
deducibilidad y periodo registral, antes de alimentar 28/29 o 30/31. No sustituye
la revisión humana ni acredita por sí solo el tratamiento territorial del IVA.
Disponible en develop; pendiente producción. Verificado: 697 pruebas superadas,
5 omitidas y 10.492 aserciones; 14 pruebas específicas/94 aserciones también en
PostgreSQL aislado, cuya base se eliminó al terminar. TypeScript, lint y ES/EN
correctos. La base real de localhost no necesitó migraciones ni modificaciones.

**Incremento FIN-02.C/FIN-03.303, perfil censal (05/10):** configuración anual
en `/company-fiscal/census`, accesible desde Configuración fiscal y Modelo 303.
Obligación 303, régimen, periodicidad, administración, criterio de caja propio
y recibido, prorrata, REDEME y SII con «pendiente» explícito. Versiones nuevas
en cada guardado, autor, motivo, referencia censal y snapshot de identidad;
sin sobrescribir historial ni autoasignar obligaciones. Revisar exige datos
completos, referencia y confirmación para todo el año. No consulta el censo AEAT.
Cambio de identidad o un borrador posterior invalidan el estado revisado.
Ejercicio cerrado o IVA preparado/presentado impiden nuevas versiones. El 303
muestra vigencia y alcance (general trimestral, territorio común, sin caja,
prorrata, REDEME/SII) pero sigue no presentable. Regímenes adicionales y cambios
censales dentro del ejercicio requieren tratamiento por periodos, no anual.
Verificado: 690 pruebas generales superadas, 5 omitidas y 10.458 aserciones;
22 pruebas específicas en PostgreSQL con 226 aserciones. Migración reversible
y aplicada en localhost; base aislada eliminada. TypeScript, lint y ES/EN
correctos. Pendiente producción; no se ha configurado ni revisado ningún perfil
real automáticamente. Próximo corte: compras, fechas registrales/deducción y
clasificación de operaciones adicionales del 303.

**Incremento FIN-03.303, clasificación de gastos (05/10):** formulario específico
desde los documentos del Modelo 303 en develop. Selección interior corriente /
bienes de inversión / pendiente, con confirmación explícita de territorio IVA,
ausencia de criterio de caja, clase única, deducción documental y mismo periodo
de la factura. Autor, motivo, evidencia y cambios conservados en auditoría.
Casillas candidatas 28/29 y 30/31 solo para gastos con evidencia documental
vigente y revisión válida; la base no se prorratea. Cambiar la factura invalida
la revisión; pagos por sí solos no la invalidan. No cambia facturas ni asientos.
Bloqueo por ejercicio/mes cerrado y liquidación preparada o presentada. Casos
mixtos, deducción cero, regímenes especiales, compras y periodos de deducción
posteriores siguen pendientes; no asignación automática de históricos.
Migración local aplicada tras prueba en PostgreSQL aislado. Pendiente producción.
Verificación: suite general con 682 pruebas superadas, 5 omitidas y 10.371
aserciones. Pruebas específicas de revisión y proyección también en PostgreSQL.
PostgreSQL: 15 pruebas y 158 aserciones superadas; migración reversible y base
aislada eliminada tras los ensayos. TypeScript, ES/EN y lint verificados.

**Incremento FIN-03.303 en develop (05/10):** primera pantalla propia de Modelo
303 desde IVA, de solo lectura y alineada con las casillas AEAT 2T–4T/2026.
Evidencia documental para candidatos 01–09 y rectificaciones 14/15, preservando
importes redondeados de origen. Operaciones ambiguas y todas las deducciones
pendientes de clasificación explícita; compensaciones y resultado oficial no
calculados. No habilita exportación ni presentación. Continúa con perfil censal,
clasificación persistida y periodo de deducción antes de completar totales.
Suite general: 673 pruebas superadas, 5 omitidas (incluidas las que requieren
conexiones PostgreSQL independientes); 10.268 aserciones. Sin cambios en datos
de producción ni asientos por consultar esta pantalla.

Esta sección es el punto de entrada y prevalece sobre los estados de las notas
históricas inferiores. No se eliminan tareas anteriores ni se crean planes
paralelos. Cada entrega actualiza esta cola, su evidencia y el siguiente paso.

**Producción:** `v2026.10.04.1` (PR #130, deployment
`depl-a2e76b9e-c4bd-4532-88af-287228dc6b58`): revisión de gastos históricos
activa para administradores, con filtros por pagos, comparación y adopción de
evidencia cuando importes y líneas fiscales coinciden exactamente. El cálculo
documental agrupado conserva vista previa y evidencia versionada.
También publicados: edición unificada de gastos, anulación
trazable de pagos, líneas libres de compras, adjuntos, logo y banca.
Comprobación visual autenticada de Safari aún pendiente: las pruebas automatizadas
y comprobaciones remotas no sustituyen esa validación.

| Orden | Bloque | Estado vigente | Siguiente entrega / puerta de salida |
| --- | --- | --- | --- |
| 1 | FIN-01, integridad | Abierto; concurrencia PostgreSQL verificada para numeración, emisión directa y borrador/contabilización de IVA en develop | Extender ensayos a conversiones, rectificaciones, pagos y cierres; revisar todos los accesos de emisión antes de cerrar el bloque |
| 2 | FIN-02.B, libros y conciliación | Implementado en develop; incluye borrador, aprobación y contabilización separados; pendiente publicación | Subcuentas, libros y liquidación revisable; completar pruebas de concurrencia independientes y puertas de publicación |
| 3 | FIN-02.B, cuotas de los libros | Implementado en develop; pendiente publicación | IVA soportado/deducible/no deducible separado en libro, resumen y CSV; verificar compatibilidad de liquidación |
| 4 | FIN-02.A/B, cálculo y normalización | Cálculo documental y revisión histórica publicados y activos para administradores | Validación visual autenticada; compras, regímenes adicionales, portes, fechas registrales y preparación sin asientos implícitos |
| 5 | FIN-02.C, identidad y perfil | Directorio parcial y perfil censal anual versionado en develop | Completar direcciones/snapshot e integración, duplicados, cambios censales por periodo y validación con asesoría |
| 6 | FIN-03.303 | Proyección preliminar y clasificación auditada de gastos en develop; no presentable | Clasificar compras y casos adicionales, perfil censal, fechas registrales/deducción, compensaciones y expediente trazable; objetivo interno 30/10 |
| 7 | FIN-04 y FIN-05.390 | Planificados | VERI*FACTU en pruebas y resumen anual/exoneración 390; objetivos internos 13/11 |
| 8 | FIN-05.347 y otros modelos aplicables | Planificados | Terceros, exclusiones y trimestres; objetivo interno 27/11; conservar 111/115, 190/180, 349 y 200/202 |
| 9 | FIN-06/07 | Planificados | Ensayo integral 11/12, activación aprobada 18/12 y estabilización hasta 31/12; objetivo operativo 01/01/2027 |

La numeración indica prioridad, no autorización para saltar dependencias. El
incremento de subcuentas adelanta un defecto concreto de conciliación; no cierra
FIN-01 ni sustituye la integración del motor decimal. Los objetivos temporales
siguen siendo internos, no plazos tributarios ni garantías de conformidad.

**Backlog transversal conservado:** arquitectura de 20 áreas y secciones propias,
formularios coherentes, ES/EN, móvil, rendimiento p75, permisos por rol, agilidad
comercial, energía/CUPS, Ingeniería y horizontes 1–4. Se ejecutan dentro del corte
afectado o después de estabilizar sus dependencias fiscales. No reintroducir
«visitados recientemente» ni favoritos en el sidebar. La app móvil mantiene su
proyecto independiente y contratos comunes con la web.

Referencias de ejecución: [modelos 303/390/347](fiscal-models-303-390-347.md),
[preparación fiscal](fiscal-readiness-2027.md) y [energía/CUPS](energy-supply-roadmap.md).
No hay envío AEAT ni pagos automáticos habilitados por este roadmap.

## Implantación del nuevo diseño por secciones — 05/10/2026

Decisión del usuario: aplicar los diseños sección por sección. En **cada sección**,
los datos y acciones del diseño que todavía no estén disponibles se incorporan a
este roadmap, con preparación de interfaz y contrato para su futura conexión.
Esta regla se aplica al libro diario y a todos los siguientes cortes. No se
presupone el contenido de diseños que aún no se hayan proporcionado.

Por cada corte se debe:

1. Contrastar cada campo, filtro, pestaña y acción del diseño con el modelo,
   payload, rutas y permisos reales; reutilizar capacidades existentes.
2. Preparar componentes y tipos aditivos compatibles con el payload actual.
   Distinguir datos no suministrados de datos consultados y vacíos; no inventar
   documentos, nombres, importes, auditoría ni enlaces para completar el diseño.
3. Registrar aquí las carencias con identificador, estado, dependencias y criterio
   de aceptación. Una interfaz preparada no equivale a backend implantado.
4. Conectar las acciones solo cuando existan rutas y autorización en servidor.
   Conservar las funciones vigentes, documentar las ausentes y preparar su flujo.
5. Verificar con datos reales estados poblados, vacíos, no disponibles y errores,
   permisos, ES/EN, teclado, móvil y escritorio. Registrar las comprobaciones
   pendientes antes de considerar una sección terminada o publicada.

### UI-SIDEBAR — Componente común de navegación, 06/10/2026

Prioridad indicada por el usuario: completar primero el sidebar del diseño,
después continuar con el resto de la página. El ajuste anterior solo cambiaba
la paleta del diario; este corte modifica el componente compartido.

- Preparado: ancho de 238 px, fondo verde, marca de agua vectorial, palabra
  AREVANTES y línea verde, iconos finos, filas de 35 px, selección activa y grupos
  separados. El menú personal pasa a la cabecera y el pie muestra la empresa real
  y el ejercicio del contexto, con acceso autorizado a configuración fiscal.
- En el contexto financiero se presentan enlaces directos en Contabilidad,
  Gestión y Configuración. Se derivan de la navegación autorizada del servidor;
  las áreas restantes siguen accesibles desde «Otras áreas». Fuera de ese contexto
  se conserva la estructura de áreas con el nuevo componente visual.
- Balances, resultados, mayor, terceros y mapeos utilizan URLs con `view` para
  abrir las capacidades existentes. No se presentan como módulos nuevos ni se
  duplican informes. Continúa pendiente separarlos en endpoints propios y cargar
  únicamente los datos de cada vista, según UI-JOURNAL-08 y el plan transversal.

| ID | Pendiente del diseño | Preparación y criterio de aceptación |
| --- | --- | --- |
| UI-SIDEBAR-01 | Destino independiente «Asientos» | No existe separado del diario. Definir diferencia funcional, ruta y permiso; preparar su enlace cuando exista, sin duplicar el mismo destino con otra etiqueta |
| UI-SIDEBAR-02 | «Series y diarios» y «Periodos contables» como destinos propios | Series, ejercicio y cierre están distribuidos entre configuración y opciones contables. Separar pantallas reutilizando esas funciones; conservar bloqueo y permisos; incorporar enlaces autorizados |
| UI-SIDEBAR-03 | «Libros oficiales» e «Informes» con índice propio | Libros emitidos/recibidos e informes actuales se conservan con su nombre real; definir índice y alcance de libros oficiales antes de usar esa etiqueta; no confundir libros de IVA con libros legalizados |
| UI-SIDEBAR-04 | Selector directo de empresa y ejercicio del pie | Empresa actual real y acceso a configuración preparados. No existe cambio de empresa activo; solo permitir selección cuando haya catálogo autorizado y alcance definido. Selector de ejercicio debe conservar filtros y corresponder al ejercicio seleccionado de cada módulo |
| UI-SIDEBAR-05 | Aceptación visual y responsive | Comparar con la referencia en Safari con sesión local, verificar selección, navegación por teclado, colapsado y móvil; registrar validación e integración en develop |

Validación local del corte: Vite, TypeScript global, catálogo ES/EN, ESLint y
formato de los archivos modificados, Pint y Composer correctos. Suite Laravel:
733 pruebas correctas, 5 omitidas y 10.863 aserciones. Comprobado visualmente en
Safari con sesión real del entorno local: logo, dimensiones, grupos, selección del
diario, usuario en cabecera y empresa/ejercicio al pie. Preparación compatible con
colapsado y móvil; su aceptación visual e interacción siguen pendientes porque
el Mac se bloqueó durante la revisión. Aplicado y recompilado en develop local,
conservando los cambios contables ajenos que ya estaban en ese checkout.

### UI-JOURNAL — Libro diario, asientos y apuntes

Referencia: diseño adjunto del usuario «Libro diario, asientos y apuntes.png».
Estado: **interfaz implementada localmente y contrato preparado; backend adicional,
validación visual autenticada e integración/publicación pendientes**.

Disponible actualmente: fecha, número, concepto, tipo técnico, estado, líneas,
cuentas, debe/haber, documento de origen cuando exista, alta manual, reversión,
sincronización, cierres e informes. Lista/detalle, búsqueda y filtros locales,
exportación CSV de la selección y paleta del diseño implementados. Las opciones
contables se conservan en «Más opciones».

Contrato aditivo preparado en `resources/js/types/accounting-journal.ts`, consumido
por `resources/js/pages/accounting/index.tsx`: `journal`, `notes`, `documents` e
`history`. Campos ausentes (`undefined`) significan capacidad no suministrada;
`null` o arrays vacíos significan consulta realizada sin contenido. El controlador
actual todavía no emite estos campos. No inferir un diario «General» del tipo,
ni observaciones del concepto, ni adjuntos a partir del enlace al origen.

| ID | Capacidad pendiente / preparación actual | Dependencias y siguiente implantación | Criterio de aceptación |
| --- | --- | --- | --- |
| UI-JOURNAL-01 | Diario contable: columna, campo de detalle y selector preparados; selector deshabilitado sin catálogo | Definir asociación con series/diarios existentes y reglas de asignación; suministrar catálogo autorizado completo, no solo diarios de los asientos cargados; enlazar con configuración | Nombres reales en lista y detalle; filtro global; históricos sin asociación siguen visibles; no asignar diarios ficticios |
| UI-JOURNAL-02 | Observaciones: sección y campo opcional preparados | Confirmar si existe información reutilizable en origen o si requiere persistencia propia; definir autor, revisión y permisos de modificación | Observaciones reales separadas del concepto; ausencia y vacío distinguibles; cambios auditados sin alterar contabilidad |
| UI-JOURNAL-03 | Adjuntos: lista, contador, nombre, tamaño, fecha, consulta y descarga preparados | Reutilizar adjuntos de gastos/compras/ventas que correspondan al origen; definir adjuntos directos de asiento si se necesitan; emitir URLs autorizadas y metadatos del contrato | Lista completa sin duplicados; contador real; consulta/descarga con comprobación de acceso; no exponer rutas privadas ni mostrar PDF ficticio |
| UI-JOURNAL-04 | Historial: pestaña y cronología preparadas | Reutilizar auditoría existente; entregar eventos del asiento y relaciones de reversión, con actor/fecha; definir alcance de eventos del origen | Eventos reales ordenados y trazables; acceso autorizado; ninguna actividad inventada; reversión identificable |
| UI-JOURNAL-05 | Editar: flujo planificado; acción no habilitada | No existe ruta de edición de asiento en las rutas contables revisadas; definir borradores editables frente a correcciones por reversión/nuevo asiento, con permisos y controles de periodo/documento de origen | No modificar silenciosamente asientos contabilizados; periodo cerrado protegido; validación de líneas, motivo y auditoría; acción solo cuando el servidor la autorice |
| UI-JOURNAL-06 | Duplicar: flujo planificado; acción no habilitada | No existe ruta de duplicado revisada; reutilizar formulario manual con datos precargados, nueva fecha/número y confirmación antes de contabilizar; no copiar vínculos del origen automáticamente | Abrir propuesta editable; no contabilizar al pulsar duplicar; nuevo número asignado en servidor; balance y permisos verificados |
| UI-JOURNAL-07 | Filtros avanzados, paginación y exportación completa | El controlador limita a 250 asientos; búsqueda, filtros y CSV actuales solo operan sobre los cargados. Preparar consultas en servidor y exportación con idénticos filtros, incluidos diario, estado e importes | Filtrar todo el ejercicio sin truncamiento silencioso; totales y recuentos coherentes; exportación etiquetada y autorizada; filtros persistentes al cambiar selección |
| UI-JOURNAL-08 | Navegación contable y cabecera común del diseño | Continuar la separación de destinos financieros ya planificada; reutilizar navegación por permisos, búsqueda global, ejercicio, notificaciones y usuario; mantener acciones de cabecera existentes | Diario e informes con URL propia; selección de ejercicio coherente; cabecera/sidebar fieles al diseño sin perder accesos reales; no introducir favoritos en sidebar |
| UI-JOURNAL-09 | Tipos y estados en lenguaje de usuario | Preparar catálogo ES/EN para tipos, estados, fechas y nuevas etiquetas; evitar exponer códigos técnicos | Español e inglés completos; catálogo i18n validado; estado contable y reversión diferenciados. Nuevas etiquetas ES/EN ya incorporadas y comprobadas en este corte |
| UI-JOURNAL-10 | Verificación e integración | Entorno Laravel y rutas Wayfinder preparados; compilación y tipos globales comprobados; queda comprobar con autenticación y datos representativos | Compilación/tipos globales, lint, formato y pruebas proporcionales; revisión visual con referencia en escritorio/móvil; publicar solo tras validación |

Orden dentro del corte: 01–04 (datos de lectura) → 07 y 09 (consulta completa e
idioma) → 05–06 (operaciones, tras definir integridad) → 08 y 10 (integración y
aceptación). Se preservan las prioridades y dependencias FIN-01/FIN-02 y el resto
del roadmap; sin fechas nuevas ni declaración de capacidades como publicadas.
La preparación actual de 05–08 es especificación de flujo/dependencias; no existen
endpoints nuevos ni una implementación operativa de esas capacidades.

Validación de integración del 05/10: compilación Vite, TypeScript global, ESLint y
formato de los archivos modificados, catálogo ES/EN y `composer validate --strict`
correctos. Suite Laravel: 733 pruebas correctas, 5 omitidas y 10.863 aserciones.
PR de integración: [#132](https://github.com/bigjoky/arevantes.com/pull/132).
Revisión visual autenticada pendiente; no considerar cerrada UI-JOURNAL-10.

## Registro de entregas y detalle conservado

### 05/10/2026 — Concurrencia fiscal con conexiones independientes (FIN-01)

- Ensayo reproducible con dos procesos PHP y conexiones PostgreSQL separadas.
  La prueba exige que ambas conexiones estén esperando bloqueos reales antes
  de liberarlos; no se limita a repetir peticiones secuenciales o usar mocks.
- Crear el mismo borrador simultáneamente produce un único expediente sin
  asiento; contabilizar el mismo aprobado produce un único asiento cuadrado.
- Numerar dos documentos produce números distintos y avanza dos posiciones.
  Emitir la misma factura simultáneamente consume una sola numeración y genera
  un solo asiento, conservando el documento emitido y bloqueado.
- Cuatro pruebas, 34 aserciones en base PostgreSQL temporal aislada. Arnés
  protegido por driver y nombre terminado en `_concurrency_test`; se omite en
  SQLite y bases normales. Tiempos de espera acotados y procesos limpiados.
- No se alteró código de emisión ni datos reales: estos casos verifican los
  bloqueos existentes. FIN-01 sigue abierto para conversiones, rectificaciones,
  pagos, cierres y auditoría completa de permisos.
- Regresión focalizada de IVA/emisión: 20 correctas, 4 omitidas en SQLite,
  352 aserciones; formato y sintaxis correctos. Base temporal eliminada tras
  finalizar. Sin cambios de interfaz ni despliegue requerido para este ensayo.

### 04/10/2026 — Comparación documental del borrador de IVA (FIN-02.B)

- En develop: comparar la evidencia del borrador con los libros actuales antes
  de actualizarlo. Recuenta documentos añadidos, retirados y modificados, sin
  compensar cambios entre documentos ni confundir el orden de filas con cambios.
- Muestra identidad, fecha, bases, cuotas y desglose por tipo; compara IVA
  devengado, soportado, deducible/no deducible y resultado. Cambios contables se
  señalan aparte. Vista acotada a 50 documentos, con recuentos completos.
- Actualizar guarda la huella anterior y el resumen de diferencias en el
  historial; la auditoría del expediente conserva el snapshot anterior. La
  aprobación previa sigue invalidada y debe revisarse otra vez.
- Alcance contable, sin presentación AEAT ni cambios automáticos de documentos.
  Regresión: 667 correctas, 1 omitida y 10.214 aserciones; 8 específicas de
  comparación/flujo. Persistencia e historial comprobados en PostgreSQL aislado
  (5 pruebas, 59 aserciones); la base temporal se eliminó al terminar.
  Tipos, lint, catálogo ES/EN y compilación correctos. Pendiente publicación
  con el flujo revisable de liquidación.

### 04/10/2026 — Controles previos visibles de liquidación (FIN-02.B)

- En develop: lista de comprobaciones actuales para borrador y vista previa:
  conciliación, movimientos, equilibrio, ejercicio, periodo y cuentas activas
  contabilizables. Los borradores también contrastan su huella con los libros.
- La pantalla señala cada bloqueo, incluidas las cuentas afectadas, y deshabilita
  aprobación/contabilización cuando procede. El servidor vuelve a comprobarlo:
  un periodo cerrado o una cuenta desactivada no llega hasta JournalPoster.
- Los controles son contables; no certifican conformidad censal o del 303.
  Se conservan los siguientes pasos: concurrencia independiente de FIN-01,
  perfil censal, fuentes fiscales completas, sin actividad y casillas 303.
- PostgreSQL aislado: 26 pruebas y 292 aserciones; base temporal eliminada.
  Regresión: 664 correctas, 1 omitida y 10.200 aserciones. Tipos, lint, catálogo
  ES/EN, formato y compilación correctos. Pendiente publicación con el flujo
  de borradores.

### 04/10/2026 — Revisión y contabilización separadas de IVA (FIN-02.B)

- En develop: crear borrador → revisar/aprobar con motivo → contabilizar.
  Crear y aprobar no generan asientos. Solo un expediente aprobado puede
  contabilizarse; la presentación continúa reservada a los ya contabilizados.
- Evidencia versionada de documentos de los libros, resumen, tipos, cuentas y
  propuesta de asiento, con huella SHA-256. Un cambio de entradas obliga a
  actualizar el borrador y aprobarlo otra vez; se conserva el historial de
  revisión con autor, motivo y fecha. Los expedientes previos siguen operativos.
- Transiciones bajo bloqueo del expediente; contabilización y comprobación
  toman también el bloqueo de ejercicio utilizado por JournalPoster. Repeticiones
  no duplican asientos; los errores de contabilización revierten la operación.
- Alcance contable, no modelo 303 oficial ni presentación AEAT. Siguen pendientes
  pruebas de concurrencia con conexiones independientes para todo FIN-01,
  perfil fiscal, casos sin actividad y cobertura normativa/regímenes adicionales.
- PostgreSQL aislado: 24 pruebas y 269 aserciones; base temporal eliminada.
  Regresión completa: 662 correctas, 1 omitida y 10.177 aserciones. Tipos,
  lint, traducciones y compilación verificados. Sin cambios en documentos reales
  ni publicación.

### 04/10/2026 — Vista previa contable de liquidación de IVA (FIN-02.B)

- En develop: el resumen trimestral muestra una vista previa de cuentas, debe,
  haber y totales del asiento de liquidación. Consulta sin escrituras y acción
  identificada expresamente como preparar y contabilizar.
- Preparar ya no sincroniza todos los documentos de forma implícita: requiere
  conciliación previa y rechaza diferencias sin generar asientos ni expediente.
  La propuesta y la contabilización comparten la composición del asiento.
- Se conserva el circuito existente de liquidación; no se etiqueta como modelo
  303 oficial. Pendientes revisión/aprobación separadas, control de concurrencia,
  periodos sin actividad, perfil censal y snapshot completo antes de cerrar FIN-02.
- Verificación: 21 pruebas específicas y 230 aserciones; regresión completa
  con 659 correctas, 1 omitida y 10.138 aserciones. Tipos, lint y catálogo ES/EN
  y compilación correctos. Pendiente publicación con los incrementos de
  libros/subcuentas.

### 04/10/2026 — Revisión asistida de gastos históricos (FIN-02.A/B)

- Publicado mediante PR #130, commit `f32461f40f92ff43fb31bd682e789ab10a6f8875`,
  versión `v2026.10.04.1`; despliegue correcto el 04/10/2026 a las 23:12 Madrid.
  Rutas, activación, migración e índice verificados remotamente; `/up` y `/login`
  responden 200. No se modificó ningún gasto real durante la comprobación.
- Regresión de publicación: 638 correctas, 1 omitida, 9.983 aserciones.
  GitHub confirmó calidad y pruebas en PHP 8.4 y 8.5. La validación visual
  autenticada en Safari sigue pendiente y no se da por realizada.
- Nueva cola administrativa paginada desde Gastos para documentos aún no
  versionados. Clasifica cada gasto sin modificarlo y explica bloqueos por pagos,
  moneda, régimen, retención, desglose, ejercicio, periodo o declaración protegida.
- Los compatibles abren la edición con el cálculo documental seleccionado y un
  motivo inicial. Siguen siendo obligatorios la vista previa reciente, el motivo
  de corrección, el control de revisión y todas las comprobaciones contables.
- No existe migración masiva ni escritura al visitar la cola. Los gastos pagados,
  con pagos parciales, periodos cerrados o declaraciones preparadas/presentadas no
  ofrecen edición; solo evidencia sin impacto cuando la coincidencia es exacta.
  Acceso exclusivo de administrador con permisos financieros.
- Consulta acotada a 50 registros y apoyada por índice parcial de documentos sin
  evidencia, evitando penalizar los ya revisados. Sin recalcular históricos.
- Filtros en servidor para todos, con pagos y sin pagos. Los documentos
  compatibles muestran en solo lectura base, IVA matemático, IVA documental,
  ajuste, total, pagos y saldo. La comparación de un gasto protegido nunca
  habilita edición ni escritura.
- Cierre del ciclo histórico: un administrador puede adjuntar evidencia a un
  gasto protegido solo si subtotal, IVA, total y cada línea fiscal coinciden
  exactamente con el cálculo reproducible. La operación bloquea el registro,
  comprueba revisión optimista, conserva motivo y autor en auditoría y no cambia
  pagos, importes, líneas fiscales ni asientos. Diferencias e incompatibilidades
  continúan bloqueadas para corrección contable expresa.
- Bloque documental/correcciones verificado en PostgreSQL aislado: 21 pruebas y
  170 aserciones; la base temporal se eliminó al terminar. Regresión completa:
  658 correctas, 1 omitida y 10.128 aserciones; compilación, tipos, lint, formato
  y catálogo ES/EN correctos.


### 29/09/2026 — Vista previa documental de gastos (FIN-02.A/B)

Activación local y posterior publicación en producción solicitadas por el
usuario. Producción `v2026.09.29.1`, PR #129, commit `ea6f8f9c`, deployment
`depl-a2dcbed9-7d75-4753-bc80-ab0eb78890a2` correcto y activo. Configuración,
columnas, migración y ruta comprobadas remotamente; `/up` y `/login` responden
200. No se han recalculado históricos. Pendiente comprobación visual autenticada.
- Panel común ES/EN en alta y edición: base, IVA calculado, cuota documental,
  diferencia de redondeo, total e IVA deducible. Motivo del ajuste conservado.
- Vista previa calculada en servidor, sin crear gastos ni asientos. Guardado
  sujeto a una revisión cifrada ligada al usuario y al cálculo, válida 15 minutos;
  cambios fiscales o caducidad obligan a revisar nuevamente. Peticiones limitadas.
- Identificadores estables de líneas; cambios del formulario invalidan la vista
  y cancelan solicitudes pendientes. Un documento versionado no permite volver
  silenciosamente al cálculo anterior.
- Activación sigue deshabilitada por defecto. Sin migrar datos reales, sin
  publicación en producción y sin envío AEAT. Pendiente prueba visual autenticada
  antes de activar; se mantienen los límites de EUR y regímenes soportados.
- Verificación específica: 10 pruebas de cálculo/persistencia/vista previa;
  36 pruebas fiscales y de gastos sobre PostgreSQL aislado (366 aserciones).
  Suite completa: 654 correctas, 1 omitida y 10.074 aserciones; compilación,
  tipos, lint y catálogo bilingüe comprobados.


Las notas siguientes conservan decisiones, alcance y pruebas de cada corte.
«Pendiente de publicar» en una nota antigua describe aquel momento; para el estado
actual consultar la tabla anterior y la última publicación verificada.

## FIN-02.A — persistencia del cálculo documental de gastos — 29/09/2026

- Adaptador `grouped_v1` para filas fiscales de gastos: base documental, cuota
  agrupada por tipo y reparto de deducibilidad. Identificadores de línea estables,
  cadenas decimales exactas y límites del almacenamiento `numeric(12,2)`.
- Alta y corrección pueden guardar `tax_calculation_version` y snapshot con
  entradas, cuotas originales, resultado, motivos y huella SHA-256 reproducible.
  La auditoría de corrección conserva también la evidencia anterior. Esta huella
  no es un registro VERI*FACTU ni una certificación fiscal.
- Opción explícita de servidor `FISCAL_GROUPED_EXPENSE_CALCULATION`, **false por
  defecto**, y rol administrador. No activada en localhost ni producción, ni
  ofrecida aún en formularios. No habilitar hasta completar vista previa y UI.
- Una edición versionada nunca cae al cálculo legado: se recalcula con su
  versión compatible o se bloquea si está deshabilitada/desconocida. Datos de
  snapshot enviados por el cliente no se aceptan como evidencia calculada.
- Alcance inicial EUR y regímenes general/exento/no sujeto, sin recargos ni
  retenciones; casos incompatibles se rechazan. Las filas fiscales no sustituyen
  todavía a componentes/precios de productos en compras. Cálculos contables
  existentes conservan sus adaptadores: no se declara completada la migración decimal.
- Migración aditiva nullable, sin backfill. El rollback se bloquea si existe
  evidencia; nunca borrar snapshots para forzarlo. No se ha aplicado a datos reales.
- Siguiente entrega: vista previa del servidor y formularios con cuotas por grupo,
  motivo de ajuste y conservación de identificadores; después adaptador de compras.
- Verificado: 652 pruebas generales superadas, una omitida y 10.060 comprobaciones;
  bloque PostgreSQL: 34 pruebas y 352 comprobaciones. Compilación, formato y
  catálogo bilingüe correctos. Corregida además una prueba fiscal antigua que
  confundía el contador de asientos creados con su identificador real.

## FIN-02.B — desglose de cuotas en libros — 29/09/2026

- La columna `vat` del informe representa siempre la cuota documental completa.
  El libro recibido añade `deductible_vat` y `non_deductible_vat`; resumen y tipos
  separan también las tres magnitudes. La liquidación y la comparación contable
  siguen usando exclusivamente la parte deducible, sin cambiar cuotas persistidas.
- La pantalla muestra columnas propias y distingue «Base + IVA» del neto pagadero.
  El CSV recibido pasa a `supported_vat`, `base_plus_vat`, `deductible_vat` y
  `non_deductible_vat`; quienes procesen ese CSV deben adaptar las cabeceras.
  El CSV emitido mantiene su estructura anterior.
- Recargo de equivalencia no se suma como IVA ni duplica la base en este libro.
  Compras y gastos históricos sin desglose conservan el tratamiento previo de
  deducción íntegra por compatibilidad: no constituye una validación fiscal nueva.
  Queda pendiente revisar esos históricos y los regímenes con el perfil censal.
- No se recalculan documentos, pagos ni declaraciones existentes. Próximo tramo:
  retomar adaptadores/persistencia del motor decimal y clasificar portes y fechas
  registrales; seguir separando preparación, aprobación y presentación.
- Verificado: 644 pruebas generales superadas, una omitida y 10.016 comprobaciones;
  20 pruebas fiscales PostgreSQL y 219 comprobaciones. Compilación, TypeScript,
  ESLint, formato y catálogo bilingüe correctos. Pendiente validación visual
  autenticada y publicación aislada; no desplegado todavía en producción.

## FIN-02.B — conciliación y liquidación por subcuenta — 28/09/2026

- Nuevo lector contable de solo lectura: 472/477, descendientes por `parent_code`
  y cuentas mapeadas explícitamente por tipos de IVA. No usa prefijos arbitrarios;
  valida naturaleza de activo/pasivo y evita duplicados y bucles de jerarquía.
- Conserva movimientos de cuentas/tipos inactivos; excluye asientos no
  contabilizados, apertura/cierre y sus reversiones, y liquidaciones tributarias.
  Incluye correcciones operativas con su signo real.
- Informe con detalle de cuentas y totales. Liquidación compensatoria contra
  esas mismas cuentas, con signo inverso cuando corresponda, y desglose guardado
  en snapshot. No modifica liquidaciones ni documentos anteriores.
- Sin migraciones. El perfil fiscal, los portes, las fechas registrales y la
  separación de vista previa/preparación siguen pendientes; no es un 303 oficial.
- Verificación: 638 pruebas generales superadas, una omitida, 9.968 comprobaciones;
  fiscalidad en PostgreSQL aislado: 14 pruebas y 171 comprobaciones. Sin tocar
  documentos reales ni activar cambios en producción.
- Próximo corte funcional: separar cuota soportada/deducible en libros y exportación;
  después retomar adaptadores y persistencia del motor decimal. Concurrencia FIN-01
  continúa abierta y es puerta de aceptación global, no un bloque completado.

## Producción verificada: edición unificada de gastos — 28/09/2026

- Publicada `v2026.09.28.3`, PR #128, commit de producción
  `4f7464322410f7687c4a3d05a5a3014980603b19`.
- Cloud `depl-a2db5330-0419-49f5-b22a-0a44ef2965e1`: succeeded, 1m57s;
  `currentDeploymentId` confirmado, sin otros despliegues en curso.
- Edición administrativa de gastos pendientes activa y corrección separada del
  proveedor retirada. Se conservan el historial y las protecciones contables.
- Rama de publicación aislada: 596 pruebas superadas, una omitida y 7.766
  comprobaciones; PostgreSQL: 21 pruebas y 211 comprobaciones. CI PHP 8.4/8.5,
  calidad, TypeScript, traducciones y compilación aprobados.
- Comprobación remota de solo lectura: `/up` y `/login` HTTP 200; rutas
  `expenses.edit` y `expenses.update` activas, `expenses.issuer.update` ausente,
  servicio de corrección disponible y `fiscal_entities` todavía ausente.
- Sin migraciones ni cambios de documentos/pagos reales. El directorio fiscal y
  el motor decimal aislado permanecen en desarrollo; no se altera su planificación.
  Pendiente comprobación visual autenticada en Safari. Tras registrar ajustes,
  aplicar correcciones hacia delante: no volver a código que ignore su historial.


## Simplificación de la ficha de gastos — 28/09/2026

Retirados el formulario y la ruta independientes de corrección de nombres del
proveedor. La acción única es **Editar gasto**, con sus permisos y protecciones.
Se conserva el historial anterior de correcciones del emisor, sin borrar datos.
Los gastos pagados ya no tienen una vía alternativa para modificar el emisor.


## Corrección administrativa de gastos pendientes — 28/09/2026

Implementada en `develop` la acción **Editar gasto** en la ficha, exclusiva para
administradores con permisos de gestión. Permite corregir categoría, proveedor,
instalación, documento, emisor, fechas, moneda, desglose fiscal, retención y notas.
Los adjuntos siguen gestionándose desde la ficha. El número interno, autor y
pagos no se sobrescriben desde el formulario.

- Motivo obligatorio, copia anterior/posterior y autor en auditoría, con historial
  visible y detección de formularios obsoletos.
- Bloqueo de gastos pagados y de ejercicios/períodos cerrados o declaraciones
  preparadas/presentadas. Un cambio de fecha comprueba origen y destino.
- Conserva asientos originales; compensa valores anteriores y contabiliza los
  nuevos dentro de la misma transacción. Una discrepancia previa documento/libro
  bloquea la corrección para revisión, sin ocultarla.
- Pagos parciales conservados; el nuevo total no puede ser inferior a lo pagado.
  Cambiar proveedor o moneda exige cancelar antes los pagos existentes.
- Reutiliza las validaciones de alta; no activa aún el motor decimal aislado ni
  recalcula históricos. Sin migraciones ni cambios de datos reales.
- PostgreSQL aislado: 25 pruebas, 248 comprobaciones superadas. Regresión general:
  636 pruebas superadas, una omitida y 9.990 comprobaciones. Compilación,
  TypeScript, traducciones ES/EN y formato revisados. Pendiente prueba visual
  autenticada y despliegue; no habilitado todavía en producción.


## FIN-02.A — primer incremento del motor decimal — 28/09/2026

Implementado `SupplierInvoiceCalculator` como servicio puro y versionado, todavía
sin conectar con formularios, persistencia, asientos ni informes de producción.
No se recalculan documentos históricos. FIN-02.A sigue abierto.

- Importes decimales exactos, bases documentales con motivo de ajuste e IVA
  redondeado por grupo; reparto determinista de céntimos por identificador estable.
- Cuota documental con diferencia máxima de 0,02 EUR por grupo en esta primera
  política técnica, sin multiplicarla por líneas. No es una tolerancia legal.
- Deducibilidad parcial y abonos con inversión exacta de los importes.
- Conservado el caso de referencia: base 3,46 + cuota documental 0,34 = 3,80 EUR.
- Alcance inicial: EUR, magnitudes positivas, factura o abono completo, IVA
  ordinario, exención y no sujeción. Regímenes y campos no soportados se rechazan.
- Pruebas específicas: 28 casos, 2.105 comprobaciones, incluyendo 500 líneas,
  reordenación, límites de reparto y matriz de tipos/deducibilidad.
- Regresión general: 629 pruebas superadas, una omitida y 9.931 comprobaciones;
  formato PHP y validación de dependencias correctos.

Siguiente entrega: adaptadores de gastos/compras, conservación del cálculo y su
versión, límites de almacenamiento, vista previa y validación de formularios.
Antes de activar: resolver recargos, retenciones, líneas de signo mixto y demás
regímenes aplicables; probar integración contable sin cambiar históricos.


## Prioridad de modelos 303, 390 y 347 — 28/09/2026

Preparado el [plan detallado de los tres modelos](fiscal-models-303-390-347.md),
anexo de esta misma secuencia y basado en documentación AEAT revisada. No implica
que los modelos estén implementados, certificados ni habilitados para presentar.

- FIN-02.A (09/10): motor decimal, bases documentales, IVA agrupado, perfil fiscal,
  identidad unificada, fechas registrales y libros conciliados. Corregir antes
  los portes asumidos al 21 %, la consulta de subcuentas 472/477 y la mezcla de
  vista previa con generación de asientos detectadas en los servicios actuales.
- FIN-03.303 (30/10): borrador por casillas, compensaciones, validación contable,
  expediente y rectificación según reglas aplicables. El 3T/2026 debe seguir el
  circuito verificado de asesoría; no esperar al desarrollo para su presentación.
- FIN-05.390 (13/11): resumen anual desde libros, contraste con los 303 y control
  de obligación/exoneración; información anual del último 303 cuando corresponda.
- FIN-05.347 (27/11): terceros por NIF/país y clave, umbral, IVA incluido, períodos,
  exclusiones, anticipos/abonos y contraste de discrepancias sin envíos automáticos.
- FIN-06/07: ensayo integral hasta 11/12 y activación controlada hasta 18/12;
  reserva de estabilización y objetivo operativo 01/01/2027 conservados.
- Formatos y calendario por ejercicio sujetos a validación oficial; perfiles no
  soportados bloqueados. Preparar/exportar nunca equivale a presentar o pagar.
  Confirmar perfil censal y completar histórico 2026 con la asesoría.

Se conservan el resto de modelos aplicables, VERI*FACTU y las mejoras ya acordadas.
Este corte modifica planificación, no cálculos ni datos fiscales de producción.

## Criterio de cálculo de facturas de proveedor — 28/09/2026

Se incorpora la propuesta del usuario al siguiente bloque fiscal de importes/IVA.
**Diseño acordado para implementar; no cambia todavía el cálculo en producción.**

- Diagnóstico del código: compras redondea base a dos decimales por línea y luego
  calcula/redondea su IVA; la conversión a factura también limita el precio unitario
  a dos decimales. Gastos suma las cuotas calculadas o introducidas de cada fila
  fiscal. Ninguno de estos flujos normaliza aún todo el IVA por grupo impositivo.
- Conservar cálculo decimal de alta precisión para cantidades, precios y descuentos,
  evitando `float` como representación monetaria. Definir escalas, límites y regla
  de redondeo comunes en servidor y vista previa, sin reducir antes el precio unitario.
- Separar base calculada y **base documental de línea**: permitir introducir el
  importe neto que aparece en la factura del proveedor, sin falsear precio/cantidad.
  Guardar ambas bases, diferencia, origen y motivo de ajuste cuando corresponda.
- Agrupar bases documentales por tipo de IVA y tratamiento fiscal compatible;
  calcular y redondear una vez la cuota de cada grupo. Mantener separados recargo
  de equivalencia, exenciones/no sujeción e inversión del sujeto pasivo. Deducibilidad
  y retenciones no deben alterar la base documental ni duplicarla.
- Permitir registrar la **cuota documental del proveedor por grupo**, comparándola
  con la calculada y mostrando el ajuste. No sustituir automáticamente una cuota
  real por otra calculada, ni multiplicar tolerancias por el número de líneas.
  Las diferencias fuera de la política aprobada requieren revisión explícita.
- Si se necesitan cuotas por línea para abonos o informes, repartir los céntimos
  del grupo de forma determinista, garantizando que su suma coincida exactamente
  con el grupo. Incluir portes con el grupo fiscal que corresponda.
- Alinear registro de gastos, facturas derivadas de compras, abonos, PDF, asientos,
  libros fiscales y conciliación. Versionar el criterio: documentos contabilizados
  no se recalculan al visualizarlos; las correcciones usan el circuito auditable.
- Casos de aceptación: precios unitarios con más de dos decimales, descuentos,
  varios tipos, portes, deducibilidad parcial y abonos parciales; dos bases de 0,03
  al 21 % producen una cuota agrupada de 0,01 (no 0,02 por suma de redondeos).
  Conservar el caso documental confirmado de base 3,46, cuota 0,34 y total 3,80,
  registrando la diferencia frente al cálculo automático, sin inventar un céntimo.
- Secuencia: motor decimal y pruebas de grupos; entradas documentales y vista previa;
  persistencia/versionado y correcciones; integración contable/fiscal y despliegue
  aislado tras verificar PostgreSQL. Se mantienen las demás fases del roadmap.

## Corrección trazable de pagos de gastos — 28/09/2026

- Publicada **v2026.09.28.2**, PR #127, commit
  `94ba61aa4def2bf9af3ff651c4d4adb09ee9a098`. Despliegue activo
  `depl-a2da77fb-d72d-4ed0-9699-c2e3d0f0cfc3` completado en 1 min 50 s.
  Tras confirmar ausencia de despliegues activos/en cola y retraso del evento
  automático, se inició uno manual. Verificados `/up` y `/login` HTTP 200,
  ruta de anulación y cuatro columnas de historial; directorio fiscal excluido.
- Implementada anulación administrativa con motivo obligatorio. Conserva importe,
  fecha, origen y referencia del pago original; añade autor, momento, motivo,
  enlace al asiento de reversión y auditoría antes/después.
- La reversión usa la fecha original, únicamente en ejercicio y mes abiertos.
  Es una corrección del registro: no ordena devoluciones ni cancela transferencias.
  Después puede registrarse el pago correcto desde el formulario habitual.
- Los pagos anulados quedan visibles en el historial, pero excluidos de saldos,
  candidaturas de conciliación y sumas operativas. Los asientos conservan acceso
  a su pago de origen. No se permite borrar un gasto con pagos históricos.
- Bloqueados pagos conciliados o generados por banca: deben deshacerse desde banca.
  Protección conservadora de períodos con declaraciones preparadas o presentadas,
  tanto de la fecha del pago como del gasto. No reabre ni modifica declaraciones.
- Exclusivo de administrador con permiso de pagos; validación del gasto propietario,
  bloqueo ante doble envío y frente a conciliación concurrente, reversión y auditoría
  en una sola transacción. Si falla cualquier paso, saldo y registro se conservan.
- Verificado en desarrollo: 601 pruebas generales / 7814 aserciones, una exclusiva
  de PostgreSQL omitida; 42 pruebas PostgreSQL / 625 aserciones tras ampliar controles
  de permisos e historial. Build, TypeScript, ESLint y traducciones correctos.
  Rama de publicación: 593 pruebas correctas / 7744 aserciones y una omitida;
  42 pruebas PostgreSQL / 625 aserciones. CI PHP 8.4/8.5 y calidad aprobados.
  Migración aplicada en localhost y producción. Pendiente comprobación visual
  autenticada; no se han usado pagos reales para una prueba de anulación.
- Operación: después de usar anulaciones, no volver a una versión de código anterior
  que desconozca `voided_at`, porque contaría pagos anulados. Corregir hacia delante.
  El rollback de esquema se bloquea si existen anulaciones para preservar historial.
- Próximos bloques, sin sustituir el roadmap fiscal: corrección de importes e IVA de
  gastos existentes; fechas de recepción/registro/deducción y protección de períodos;
  completar directorio fiscal, modelos y preparación de VeriFactu para 01/01/2027.
  No se han anulado pagos reales ni realizado transferencias durante las pruebas.

## Compras libres y verificación de conciliación — 28/09/2026

- Publicada **v2026.09.28.1**, PR #126, commit
  `16f046ef94578a7c48a6cdaace95f4d4fa338835`. Despliegue activo
  `depl-a2da0684-ac34-4079-bb53-68247fee3b95` completado sin errores.
  Verificados `/up` y `/login` HTTP 200, producto nullable en líneas de compra,
  tipo de asiento de 64 caracteres y directorio fiscal incompleto excluido.
- Implementadas líneas personalizadas sin producto en solicitudes y pedidos:
  descripción, cantidad, coste, descuento e IVA; selección explícita «Línea
  personalizada (sin inventario)» junto al catálogo, en español e inglés.
- Conservadas en conversión a pedido y factura, PDF y aprobaciones por importe.
  No crean artículos, tarifas de proveedor ni entradas de almacén. Los pedidos
  mixtos reciben únicamente sus productos con control de existencias.
- Los costes de líneas libres facturadas se incluyen en rentabilidad de proyectos.
  Migración incremental nullable con rollback bloqueado si existen líneas libres.
- Validación: develop 593 pruebas correctas / 7746 aserciones y una omitida
  exclusiva de PostgreSQL. Rama aislada de release PR #126: 585 pruebas correctas /
  7664 aserciones y una omitida; PostgreSQL aislado: 41 pruebas / 661 aserciones.
  Build, tipos, ESLint y catálogo bilingüe correctos. Migración aplicada a localhost.
  Sin comprobación visual autenticada en Safari en esta entrega.
- Conciliación: ampliadas las pruebas de pagos de gastos con subcuenta bancaria,
  anulación y reintento, y conciliación automática con reclasificación contable.
  La corrección previa de `entry_kind` ya está aplicada en producción (64 caracteres).
  Los registros locales encontrados corresponden al límite anterior de 20;
  no se ha reproducido un nuevo error con la versión actual. Pendiente que el
  usuario confirme entorno y aporte un nuevo error si persiste. No se han
  conciliado movimientos reales para probar.
- Se mantienen las siguientes fases fiscales: corrección administrativa trazable
  de pagos e importes, directorio fiscal y asignación a períodos sin alterar
  declaraciones presentadas. Esta entrega no activa el directorio incompleto.


## Publicación operativa y avance fiscal — 27/09/2026 — v2026.09.27.2

- Publicada PR #125 desde una rama aislada de producción, sin el directorio
  fiscal incompleto. Commit `ffe024c5b6415ac78cd58bb6971c25c5ca12fdc6`;
  despliegue activo `depl-a2d920b5-4f85-44e2-aef5-d00540af7d9a` completado.
- Disponible: adjuntos posteriores en gastos, sustitución/eliminación de logo,
  Cuaderno 43 con oficinas de origen distintas y UTF-8, errores JSON para Safari
  y cuotas de IVA editables al registrar gastos nuevos con tolerancia de ±0,02.
- Se preservan los espacios de las referencias AEB usados en identificadores
  históricos para no duplicar movimientos importados anteriormente.
- La prueba PostgreSQL detectó y corrigió otro error 500: `bank_reclassification`
  (21 caracteres) no cabía en `journal_entries.entry_kind` (20). Migración a 64
  conservando el valor por defecto; rollback bloqueado si truncaría información.
- Verificación de release: 581 pruebas generales / 7610 aserciones, una prueba
  exclusiva de PostgreSQL omitida en SQLite; 46 pruebas PostgreSQL / 614 aserciones
  en base aislada, build, tipos, traducciones, ESLint y CI PHP 8.4/8.5 correctos.
- Comprobación posterior: `/up` y `/login` HTTP 200; petición JSON no autenticada
  devuelve 401 JSON; ruta de adjuntos y migración activas, columna de 64 caracteres,
  sin tabla de directorio fiscal. No se modificaron documentos o pagos reales,
  ni se importó el extracto del usuario. Pendiente comprobación visual autenticada
  en la aplicación instalada de Safari.
- Siguiente prioridad: corrección administrativa de pagos ya contabilizados con
  reversión y trazabilidad; después importes de gastos existentes, líneas libres
  de compra y asignación a períodos fiscales sin alterar declaraciones presentadas.
## Correcciones operativas de finanzas y compras — 27/09/2026

Se añaden al roadmap existente, sin sustituir las fases fiscales ni el directorio
de entidades. Orden de ejecución y criterios de aceptación:

1. **Evidencias y logo**: permitir adjuntos después de crear o pagar un gasto,
   con permisos, validación y limpieza de archivos si falla la escritura;
   sustituir/eliminar el logo sin perder el anterior ante errores de validación
   o persistencia, y renovar la imagen mostrada. Publicado en v2026.09.27.2.
2. **BBVA Cuaderno 43**: reproducir con el fichero del usuario (solicitado), sin
   importar movimientos reales. Corregida la conversión de referencias y registros
   Windows-1252 a UTF-8 después de separar sus campos de longitud fija; mensajes
   comprensibles cuando la vista previa recibe HTML o una sesión caducada.
   Prueba sintética con Ñ, tildes y puntos suspensivos. El usuario confirma
   aplicación web instalada desde Safari y aporta el extracto real. Reproducido
   un rechazo adicional: el registro 22 contiene oficina de origen, que puede
   diferir de la de la cuenta; posiciones 3–6 libres. Eliminada la comparación
   incorrecta, manteniendo cabecera, IBAN, pie, bloques y control de totales.
   Vista previa local del fichero real: 90 movimientos, 01/01–31/08/2026,
   JSON válido y controles cuadrados, sin importar ni copiar el extracto al repo.
   Causa del mensaje genérico en Safari: la política global de excepciones
   ignoraba `Accept: application/json` y redirigía los errores de validación.
   Restaurado `expectsJson()` para responder 422 con errores estructurados.
   Referencia: Cuaderno 43, apartado 1.2 (publicado por Bankinter):
   https://docs.bankinter.com/file_source/empresas/estaticos/stf/plataformas/empresas/gestion/ficheros/formatos_fichero/norma_43_castellano.pdf
   Publicado en v2026.09.27.2; pendiente verificación visual autenticada en Safari.
   Validación tras corregir el caso real: 581 pruebas correctas / 7652 aserciones,
   una comprobación exclusiva de PostgreSQL omitida en SQLite. No se han escrito
   movimientos del fichero aportado en ninguna cuenta local ni de producción.
3. **Pagos erróneos**: acción administrativa de anular/corregir con motivo,
   historial antes/después y asiento de reversión, seguida de nuevo pago con
   fecha correcta. Comprobar conciliaciones, ejercicios/períodos cerrados,
   saldos y doble envío. No borrar silenciosamente pagos contabilizados.
4. **Importes e IVA del proveedor**: cuotas editables por línea y ajuste explícito
   de redondeo documentado; recalcular saldo, deducibilidad y retenciones.
   Primera entrega publicada: cuota editable al registrar un gasto nuevo,
   suma de cuotas redondeadas por línea y límite existente de ±0,02 por línea
   comprobado en céntimos enteros. Cambiar base o tipo restablece el cálculo.
   Probados ambos límites, asiento equilibrado, deducibilidad y rechazo de
   importes negativos, exceso de tolerancia o más de dos decimales.
   Correcciones de gastos existentes con auditoría, reversión/nuevo asiento y
   protección de declaraciones presentadas. No modificar importes históricos
   sin motivo ni utilizar una tolerancia ilimitada.
5. **Compras con líneas libres**: descripción, cantidad, precio, descuento e IVA
   sin producto. Conservarlas en pedido, PDF, conversión, factura y abono; jamás
   generar stock, reservas ni catálogo de proveedor a partir de ellas. Revisar
   aprobaciones, rentabilidad, recepción mixta y nulos antes de permitir guardarlas.
6. **Orden documental y período fiscal**: separar fecha de factura, recepción,
   contabilización y período de deducción. La lista de gastos ya se ordena por
   fecha; añadir filtros/agrupación por trimestre y período de presentación.
   Congelar declaraciones presentadas y proponer períodos posteriores elegibles,
   con confirmación y control de duplicados, no mover la fecha original ni aplicar
   la misma regla a IVA soportado, repercutido, rectificaciones y criterio de caja.
   Validar plazos, situaciones especiales y trazabilidad con el asesor fiscal.

Referencia de diseño fiscal: AEAT, requisitos para deducir IVA:
https://sede.agenciatributaria.gob.es/Sede/iva/que-iva-soportado-puedo-deducir/que-requisitos-debo-cumplir-poder-iva.html
La deducción requiere justificante y registro y está sujeta, en general, al plazo
de cuatro años; no equivale a trasladar indiscriminadamente facturas de trimestre.

Validación del primer bloque: 580 pruebas correctas / 7642 aserciones (una
comprobación exclusiva de PostgreSQL omitida en SQLite), compilación y TypeScript
correctos, catálogo bilingüe completo. Los nuevos adjuntos conservan los importes
y estado del gasto y limpian archivos si falla la persistencia. Las pruebas del
logo cubren sustitución, eliminación y conservación ante un reemplazo inválido.
Este bloque está en producción como v2026.09.27.2; no publicar todo develop
mientras el directorio fiscal siga pendiente. El punto 4 tiene su primera entrega
para gastos nuevos publicada; las correcciones históricas y puntos 3, 5 y 6 siguen abiertos.

## Directorio fiscal — ficha canónica y direcciones — 27/09/2026

- Implementación local, aún no publicada: catálogo propio bajo Personas y
  Empresas → Directorio fiscal, reservado a administradores. Una ficha por
  país + NIF normalizado, varios nombres comerciales y hasta 30 direcciones
  etiquetadas: domicilio fiscal (uno actual), social y establecimientos.
- Identidad protegida contra reasignación, motivo de edición obligatorio,
  versión del formulario para evitar sobreescrituras simultáneas y auditoría
  antes/después en la misma transacción. Desactivar no borra la ficha ni facturas.
- Integración de nombres con gastos: las fichas activas del directorio tienen
  prioridad sobre los nombres históricos, ofreciendo selección cuando existen
  varias marcas. País seleccionable y guardado en nuevos gastos; búsqueda y
  duplicados separan países. Los gastos antiguos sin país no se reescriben y
  siguen como candidatos heredados en la búsqueda ES, pendientes de revisión.
- No se han importado ni fusionado automáticamente identidades anteriores;
  no se modifican proveedores, documentos emitidos, pagos ni asientos.
- Pendiente antes de completar la fase: selección y copia fija de la dirección
  en nuevas facturas, enlace explícito con clientes/proveedores y conciliación
  de identidades históricas. Unificar los selectores geográficos con el
  componente común y realizar validación visual autenticada antes de publicar.
- Verificación: 574 pruebas PHP / 7598 aserciones, build, TypeScript, ESLint y
  catálogo bilingüe correctos; migración aplicada en PostgreSQL local. Cubiertos
  conflictos de identidad, país, formularios obsoletos, permisos, auditoría y
  rollback, conservación de facturas/proveedores e inactivación del autocompletado.
  Sin publicación de esta fase: el directorio fiscal permanece en develop hasta
  cerrar copia fija de direcciones, integración geográfica y validación visual.

## Corrección urgente del historial de gastos — 27/09/2026

- Causa del error 500 al corregir la razón social: PostgreSQL limita
  `audit_logs.event` a 20 caracteres y `expense_issuer_corrected` tiene 24.
- Migración incremental a 255 caracteres, sin reescribir documentos ni
  movimientos contables. La reversión se bloquea si truncaría eventos existentes.
- Verificado el flujo completo en PostgreSQL aislado: 7 pruebas y 68
  aserciones, incluidos permisos, concurrencia y reversión sin pérdida del historial.
- Compilación correcta y suite general SQLite correcta; la capacidad real del
  campo se comprueba en PostgreSQL porque SQLite no limita los varchar.
- Publicación aislada desde producción, sin incluir el directorio fiscal
  pendiente de desarrollo. Publicado el 27/09/2026 mediante PR #124:
  commit `a10754adfd9521314aed5caa2427e070ae2ee1d2`, despliegue
  `depl-a2d89059-4072-4bd9-bc77-de5e2a16b5aa` completado y activo.
- Verificación posterior: columna de 255 caracteres y migración aplicada en
  producción; `/up` y `/login` HTTP 200. EXP-2026-00002 conserva sus datos y
  fecha de modificación; no se corrigió ninguna factura en nombre del usuario.
- Suite aislada: 568 pruebas SQLite correctas / 7523 aserciones (la prueba
  específica de capacidad se ejecuta en PostgreSQL); CI PHP 8.4/8.5 y calidad
  correctos. Integrado también en develop y validado con el directorio fiscal.

## Directorio fiscal y memoria de emisores — 26/09/2026

- Fase 1 implementada en local: búsqueda exacta por NIF/CIF normalizado desde
  gastos históricos y proveedores activos. Autocompleta campos vacíos cuando
  solo existe una combinación de razón social/nombre comercial; ofrece elegir
  si existen variantes. No sobrescribe datos escritos ni enlaza proveedores a
  ciegas. Al cambiar el NIF se descartan los nombres autocompletados anteriores.
- Búsqueda limitada y protegida por permisos de gastos y finanzas, con índices
  de normalización para PostgreSQL/SQLite y sin devolver importes, IBAN ni
  contactos. Respuestas tardías canceladas y entrada manual si falla la búsqueda.
  La misma normalización protege la detección de facturas duplicadas: cambiar
  puntos, guiones o espacios del NIF no evita el bloqueo de duplicados.
- Fase 2 pendiente: ficha fiscal canónica por país + identificación normalizada,
  vinculada a proveedores/clientes sin duplicar sus funciones. Varias marcas y
  establecimientos por entidad; domicilios fiscal, social y operativos con etiqueta,
  vigencia y dirección estructurada. No tratar automáticamente una marca como
  otra empresa ni mezclar sujetos de países distintos con identificaciones similares.
- Fase 3 pendiente: importar identidades históricas con revisión de conflictos,
  deduplicación y fusión auditada; congelar la dirección y razón social de cada
  factura para que cambios del directorio nunca modifiquen documentación anterior.
  La fase 1 no es una validación censal ante AEAT ni un directorio completo.
- Caso identificado EXP-2026-00002 (/expenses/3): lectura de producción confirma
  gasto pagado, razón social «E. S. LA PEÑITA, S. A.» y nombre comercial
  «E. S. Universidad». Se preservan ambos conceptos y no se tocan pagos/asientos.
  La herramienta administrativa permite corregir solo los nombres con histórico.
- Verificado: 566 pruebas PHP y 7516 aserciones; build, TypeScript, ESLint y
  catálogo bilingüe. Índices y consulta validados en PostgreSQL local; suite en
  SQLite. No se ha hecho validación visual autenticada.
- Publicado: PR #123, commit 970f198065a4f2ad8c82bda4445bbd6a8d9e3c23,
  despliegue depl-a2d73df5-77ab-40c2-b989-9f5821b3b420 completado el 26/09/2026
  a las 20:12:52 UTC. Producción confirma ambos índices, ruta de corrección y
  búsqueda del emisor de EXP-2026-00002; gasto sin cambios, estado pagado.
  Salud y acceso responden HTTP 200. Las fases 2 y 3 siguen pendientes.

## Reutilización puntual de numeración comercial — 26/10/2026

- Eliminado en producción el duplicado OPP-2026-00010 con PRE-2026-00006,
  versiones, actividades e historiales; cliente conservado. Sin facturas,
  pedidos, envíos ni aceptación vinculados. Ausencia verificada tras commit.
- Implementada reserva explícita de un solo uso para ambos códigos, con motivo
  y consumo transaccional. No se rellenan otros huecos ni se reutilizan IDs.
  CRM, web, móvil y renovaciones comparten contador de oportunidades; los
  presupuestos mantienen su serie. Continuación prevista: OPP 00015 y PRE 00008.
- Verificado localmente: compilación, 92 pruebas de flujos afectados (1066
  aserciones) y seis pruebas PostgreSQL con procesos independientes (48
  aserciones), incluidas carreras de reservas y primera inicialización.
- Suite completa SQLite: 951 pruebas correctas, 10 omitidas y 14494 aserciones;
  los cinco casos de reservas pasan también en PostgreSQL (21 aserciones).
  Script de activación ejecutado dos veces en PostgreSQL local aislado: mantiene
  exactamente dos reservas pendientes, sin adelantar la serie.
- La publicación aplica la migración y activa las reservas 10/6 sin altas
  ficticias ni modificación de los contadores existentes. El estado y las
  comprobaciones de producción se registran en la PR #158; procedimiento
  en `docs/commercial-number-reservations.md`.

## Recuperación administrativa: CRM, agenda y compras — 26/09/2026

- OPP-2026-00005: confirmado el archivado en producción. La ficha normal
  excluía registros archivados y devolvía 404. Nueva pantalla de recuperación
  en el enlace original; restauración atómica e idempotente, con actor e
  histórico conservados. Las rutas de edición siguen rechazando archivados.
- Agenda: corregida la política que permitía gestionar actividades al
  comercial pero no al administrador. Mantiene restricciones de técnicos y
  actividades ligadas a órdenes de trabajo. Probadas las vistas día, semana,
  mes y tablero, reprogramación, finalización y eliminación administrativa.
  El 404 concreto de la cita sigue pendiente de identificar con su enlace;
  el defecto confirmado de permisos produce 403, no 404.
- PC-2026-00001: diagnóstico de producción de solo lectura: pedido abierto,
  sin recepciones, devoluciones, facturas ni pagos; ejercicio 2026 abierto.
  Prueba del cambio 15/09/2026 a 29/05/2026 conservando entrega 03/06/2026,
  número e histórico. Formulario administrativo visible sin desplegar panel.
  No se relajan protecciones fiscales ni se ha alterado el registro real.
- Publicado en producción: PR #122, commit 0c524c3966e13b313d32447a5d7b24ca348a007a,
  despliegue depl-a2d65b1f-92c2-4148-ae7b-237b68c1727b finalizado correctamente
  el 26/09/2026 a las 09:38 UTC. Verificados ruta de archivados y permiso admin
  de agenda en el servidor; no se ha modificado el estado de OPP-2026-00005 ni
  la fecha real de PC-2026-00001. Sin migraciones en esa publicación.
  Se mantienen el roadmap fiscal y los demás frentes previamente acordados.

## Gastos — herramientas de corrección administrativa — 26/09/2026

- Primer incremento: corregir razón social y nombre comercial registrados en un
  gasto, con motivo obligatorio, historial antes/después y protección contra
  formularios obsoletos. Solo administradores; operación y auditoría atómicas.
- No cambia NIF, proveedor vinculado, importes, impuestos, pagos, asientos,
  adjuntos ni declaraciones archivadas. No modifica otras facturas ni la ficha
  maestra del proveedor. El listado y la ficha priorizan el nombre documental.
- Caso solicitado: «E.S. LA PEÑITA, S.A.», EXP-2026-00002 (/expenses/3).
  La razón social ya corresponde a esa entidad; el nombre comercial es distinto
  y se conserva, sin intervenciones silenciosas sobre el registro de producción.
- Pendiente: correcciones de NIF/número/fechas; correcciones económicas con
  contrapartidas contables, revisión de pagos y periodos cerrados. Esta entrega
  no habilita edición universal ni implementa todavía esas contrapartidas.
- Verificado localmente: 559 pruebas PHP, 7444 aserciones, build, TypeScript,
  ESLint y catálogo bilingüe. Incluye gasto pagado, preservación de asientos,
  rechazo de formulario obsoleto y rollback si falla la auditoría. Publicado
  junto a la memoria de emisores en la versión 2026.09.26.2. Mantiene los demás
  frentes del roadmap.

## Compras — corregir fechas de pedidos guardados — 20/09/2026

- Corrección del hueco posterior a la publicación 2026.09.20.1: la conversión
  admitía fecha, pero la ficha del pedido guardado no permitía rectificarla.
- Implementación local: sección administrativa «Corregir fechas del pedido de
  compra», fecha documental, entrega prevista y motivo obligatorio. Registro
  transaccional del actor, momento real, fechas y números anterior/nuevo.
- Mantiene importes, líneas, creación técnica y bloqueo operativo. En cambio de
  ejercicio asigna número de la serie destino y conserva referencia anterior.
- Requiere ejercicios abiertos; no corrige pedidos cerrados ni con recepciones,
  devoluciones, facturas o pagos. Un pedido enviado no se renumera entre ejercicios.
  No modifica facturas de proveedor ni asientos contables asociados.
- Validación local: 554 pruebas PHP (7385 aserciones), build, TypeScript, ESLint
  y catálogo bilingüe aprobados. Publicación preparada, pendiente de CI y Cloud;
  los demás frentes del roadmap fiscal, CRM y arquitectura siguen vigentes.

## Publicación 2026.09.20.1 — preparada

- Alcance: niveles de interés y seguimiento rápido CRM, selector de puestos RRHH
  y primera entrega de fechas históricas para administradores descrita abajo.
- Sin migraciones nuevas ni modificación de datos existentes. Se conservan los
  cierres fiscales, permisos, auditoría y bloqueo de documentos emitidos.
- Validación previa: 549 pruebas PHP y 5 pruebas de helpers CRM; TypeScript,
  ESLint, catálogo bilingüe y compilación verificados. La publicación requiere
  CI, integración develop → main, éxito de Cloud y comprobación HTTP posterior.
- No amplía el alcance a todas las fechas: las limitaciones y siguientes tareas
  de documentación histórica siguen registradas en el apartado correspondiente.

## RRHH y documentación histórica — 20/09/2026

- Implementado localmente: puesto de RRHH seleccionable desde catálogo central
  `config/staff.php`, validado en servidor. No concede permisos de acceso. Se
  permite conservar el puesto antiguo del propio empleado, pero no crear texto
  arbitrario. Pendiente: gestión del catálogo desde Administración de Plataforma.
- Implementado localmente: administrador puede elegir fecha en conversiones de
  solicitud/oferta de proveedor a pedido, propuesta a pedido/albarán/factura y
  pedido/albarán a documento derivado. Numeración según ejercicio de la fecha;
  facturas derivadas siguen en borrador. Emitir una factura propone su fecha
  documental existente en vez de sustituirla por hoy.
- Seguimientos de oportunidades: administrador puede introducir una fecha
  vencida; comerciales mantienen la restricción futura en la siguiente acción.
- Las altas directas de propuestas, pedidos, facturas y facturas de proveedor
  ya aceptan fecha documental anterior: no se elimina la coherencia entre fecha
  de emisión y vencimiento ni la validación de ejercicio/serie abiertos.
- No se reescriben `created_at`, auditorías, documentos emitidos ni cierres.
  **Pendiente, no cubierto aún:** fecha comercial de origen de oportunidad
  independiente de `created_at`; corrección auditada de fechas de documentos
  ya registrados; inventario completo del resto de flujos (abonos, proyectos,
  operaciones, recurrencias). No considerar esta entrega habilitación universal.
- Verificación: pruebas de catálogo/legado, rol administrador frente a comercial,
  ejercicio histórico y cierre, numeración, vencimiento relativo y auditoría.
  Mantiene prioridad fiscal y todas las tareas CRM/arquitectura anteriores.

## CRM — agilidad del equipo comercial — 20/09/2026

Objetivo: cerrar cada gestión con resultado y próximo paso, sin volver a editar
toda la oportunidad. Complementa los niveles de interés y no desplaza fiscalidad.

- Primer incremento local: resultados frecuentes editables al completar una
  actividad, que se añaden sin borrar notas; accesos de seguimiento mañana/en
  una semana a las 09:00 locales, manteniendo fecha y hora manuales. No envían
  mensajes, cambian etapas ni guardan hasta confirmar. Los días son naturales.
- Próximo: vista «Mi jornada» con vencidas, hoy y oportunidades sin próxima
  acción; filtros por responsable y permisos existentes, sin exponer carteras.
- Después: contacto desde la ficha, captura móvil breve de notas de visita,
  seguimiento de propuestas pendientes y alertas de oportunidades estancadas.
- Criterios transversales: no duplicar actividades por reintentos, conservar
  historial y permisos, comprobar móvil y medir pasos/tiempo de registro antes
  de afirmar una mejora de rendimiento. No sustituir el trabajo por automatismos
  que contacten clientes o cambien valoraciones sin confirmación.

## CRM — valoración comercial por niveles — 20/09/2026

Formulario de oportunidades: sustituido el porcentaje manual por Sin valorar
(10), Poco interesado (25), Interesado (40), Muy interesado (60) y Listo para
decidir (80). Son pesos internos orientativos, no probabilidades calibradas.
Ficha y tarjetas muestran el nivel; los informes mantienen el contrato numérico.
Cambiar entre etapas abiertas conserva la valoración; Ganada/Perdida mantienen
100/0 y no permiten modificar el nivel. Valores históricos fuera de la escala
se muestran como valoración anterior y no se redondean al guardar otros cambios.
Sin migración ni recalculo del histórico. Siguiente mejora: criterios observables
de cualificación y calibración de pesos con cierres reales, sin confundir interés
con aceptación de propuesta ni alterar el programa fiscal prioritario.

## Preparación de publicación acumulada — 19/09/2026

Integrados los cambios locales de navegación, favoritos, separación de secciones,
libros de IVA, protección de emisión/edición/pagos e identidad fiscal histórica.
La rama de publicación incorpora también las correcciones de main hasta ae096d9,
incluida PUR-500 (PR #115): eliminación de la ordenación heredada en DISTINCT.
La nota de diagnóstico anterior se conserva como historial, no como estado actual.

Producción comprobada: PostgreSQL, main, Push to Deploy activo. Las dos migraciones
nuevas son aditivas: issuer_snapshot nullable y permisos de emisión/rectificación
copiados de los accesos anteriores. No se modifican facturas históricas ni se
introducen cambios de credenciales. Archivos privados de conexión quedan excluidos.

ARCH-01 y ENG-ENERGY se publican como planificación; no como funciones terminadas.
FIN-01 conserva pendientes el ensayo de concurrencia con conexiones independientes
y la idempotencia de pagos parciales. La publicación solo se dará por completada
tras CI, despliegue y comprobaciones del entorno de producción.

## Arquitectura maquetada y diagnóstico de Compras — 19/09/2026

### ARCH-01 — implementar la nueva arquitectura maquetada

Solicitud incorporada, pendiente de identificar el archivo/enlace y versión
de la maqueta. No se presupone que sea idéntica al mapa anterior de veinte áreas.
Hasta contrastarla, ese mapa sigue siendo la referencia funcional vigente.

1. Inventariar pantallas y recorridos de la maqueta y mapearlos a rutas, permisos,
   entidades y funcionalidades actuales; registrar diferencias y dependencias.
2. Definir componentes comunes de sección, listado, ficha y formulario, con
   variantes móvil, estados vacíos/error/carga y traducciones ES/EN.
3. Migrar por recorridos completos: Compras y documentos; Finanzas, Contabilidad
   y Fiscalidad; después el resto de áreas. Conservar URLs compatibles, filtros,
   historial, permisos y datos; no realizar una sustitución global de golpe.
4. Validar cada corte con pruebas de autorización y negocio, comprobación visual
   escritorio/móvil, accesibilidad y medición de carga antes/después.
5. Publicar por incrementos verificados y con reversión definida. Mantener el
   programa fiscal 2027 y ENG-ENERGY, sin reiniciar ni sustituir sus pendientes.

Decisiones invariables: sin «Visitados recientemente», sin rótulo «Espacio de
trabajo» y favoritos únicamente en la barra superior.

### PUR-500 — conversión de solicitud/propuesta a pedido

Diagnóstico: PurchaseOrderApprovalWorkflow::requirements obtiene tipos de
producto con DISTINCT desde la relación lines(), que añade ORDER BY position.
PostgreSQL rechaza esa consulta porque position no está en la selección.
Reproducido el 19/09/2026 en PostgreSQL local mediante una transacción de solo
lectura y un ID inexistente, sin leer documentos de clientes ni crear pedidos.
La misma consulta sin esa ordenación se ejecuta correctamente.

Corrección propuesta: eliminar la ordenación heredada únicamente en la consulta
de tipos (reorder()), conservando el orden de las líneas del documento y las
reglas de aprobación. Añadir regresión PostgreSQL para conversión, reglas de
producto/servicio, umbral de aprobación y ausencia de efectos parciales.
Estado: fallo técnico reproducido, corrección todavía no implementada en este
diagnóstico. Para vincularlo al incidente concreto faltan entorno y número de
propuesta o traza. No consta revisión de logs de producción ni despliegue.

## Protección del saldo en liquidaciones de IVA — 13/09/2026

Continuación fiscal: el registro de pago/devolución recarga y bloquea la
liquidación antes de comprobar su estado y saldo pendiente. Se rechaza una
petición obsoleta que exceda el saldo sin crear movimiento ni asiento.
La guía PostgreSQL orienta una transacción corta, sin llamadas externas,
que mantiene pago, asiento y actualización del saldo como una sola operación.
Prueba de regresión para IVA a pagar y devolución. No equivale a un ensayo
simultáneo con conexiones PostgreSQL independientes ni añade idempotencia
de reintentos parciales; ambos controles siguen pendientes en FIN-01.
Se conserva la prioridad fiscal 2027 y el diseño ENG-ENERGY ya incorporado.

## Incremento de interfaz y fiscalidad — 13/09/2026

- Favoritos trasladados a una barra superior horizontal con alta/baja y accesos;
  eliminados los favoritos y el rótulo «Espacio de trabajo» del sidebar.
  No se recupera «Visitados recientemente» ni su registro.
- IVA: liquidación, libro de emitidas y libro de recibidas tienen destinos
  independientes en el sidebar. Cambiar ejercicio/trimestre conserva el libro
  actual. Preparar, registrar presentación y pagar se muestran según manage-tax,
  el mismo permiso que protege las rutas; no según el rol nominal administrador.
  No se ha añadido presentación telemática ni certificación fiscal.
- Próximo tramo fiscal: continuar FIN-01 (concurrencia PostgreSQL y separación
  restante de permisos), después controles de liquidación/modelos y VERI*FACTU.
  Contabilidad y Gastos conservan pendiente su separación de vistas.
- Incorporado [ENG-ENERGY: suministros CUPS y estudio energético](energy-supply-roadmap.md).
  Secuencia: ficha y evidencias → curvas y calidad → escenarios técnicos →
  conector autorizado → móvil. Diseño, no integración disponible todavía.
  Se intercala tras estabilizar FIN-01 sin desplazar el objetivo fiscal 2027.

## Corrección transversal de navegación — 13/09/2026

- Decisión permanente del usuario: eliminar «Visitados recientemente» y dejar de registrar visitas. No reintroducir esta función sin una nueva petición explícita. Se conservan los favoritos y se limpia el historial antiguo al cargar los accesos.
- Inventario: Stock, Reservas, Movimientos y Almacenes disponen de URL y acceso propio en el sidebar, sin pestañas internas que los mezclen. Los enlaces anteriores de planificación siguen admitidos.
- Catálogo: Productos y servicios, Proveedores y Configuración pasan a destinos independientes; proveedores permanece en Personas y Empresas y la configuración del catálogo en Inventario. Se reutilizan los formularios existentes y se conserva la autorización en servidor.
- Auditoría de navegación: quedan por separar las vistas de Contabilidad (diario, balances, mayor, terceros y mapeos), Fiscalidad (resumen y libros) y Gastos (gastos y pendientes de pago). El portal tiene navegación propia de cliente (resumen, documentos, soporte, actividad y preferencias); no debe trasladarse al sidebar interno ni ampliar permisos.
- Siguiente incremento: separar esos destinos financieros preservando filtros, cierres y acciones; después reducir los datos cargados por pantalla y verificar móvil con datos reales. Esta corrección complementa el programa fiscal 2027; no sustituye ni cierra el roadmap anterior.

Este documento ordena la evolución del ERP web, sus APIs y los consumidores
móviles. `develop` es la línea común de integración del desarrollo web. La app
móvil mantiene su repositorio y ciclo de compilación independientes, pero debe
respetar los mismos contratos API, permisos y estados de negocio.

El roadmap se organiza por horizontes de capacidad, no por módulos aislados ni
por fechas artificiales. Ningún área debe avanzar al horizonte siguiente si las
dependencias que comparte con las demás siguen incompletas.

Excepción de calendario acordada el 12/09/2026: finanzas, contabilidad,
facturación, modelos fiscales aplicables y VERI*FACTU tienen como objetivo
operativo el **01/01/2027**. El programa prioritario siguiente ordena sus
dependencias sin eliminar los horizontes ni los trabajos pendientes anteriores.

## Alcance de negocio común

La plataforma trabaja con un catálogo canónico de cinco líneas operativas:

1. instalaciones fotovoltaicas;
2. recarga de vehículo eléctrico;
3. climatización;
4. instalaciones eléctricas;
5. alarmas y sistemas de seguridad.

Mantenimiento, reparación, puesta en marcha y posventa son capacidades
transversales aplicables a esas líneas, no ramas comerciales desconectadas.

## Principios de evolución

- Un dato se define una vez y se reutiliza en CRM, oferta, proyecto, operación,
  suministro, finanzas, portal, analítica, Arevia y API.
- Los permisos del servidor determinan también la navegación, las acciones y
  los datos visibles en web y móvil.
- Cada proyecto conserva trazabilidad desde el origen del lead hasta la
  instalación, activos, intervención, documento, cobro y resultado económico.
- Las automatizaciones proponen o preparan acciones; los cambios sensibles
  mantienen aprobación humana y auditoría.
- Los datos históricos siguen siendo válidos durante cualquier ampliación de
  catálogo o migración.
- La configuración específica de una línea no contamina las fichas técnicas de
  las demás.

### Gobierno continuo del roadmap

Este documento es acumulativo y constituye la única secuencia de evolución de
la plataforma. Una incidencia, corrección urgente o nueva idea no sustituye los
horizontes ya acordados ni crea un roadmap paralelo: se incorpora al tramo que
corresponda por dependencia, riesgo y valor, y el desarrollo continúa después
desde el siguiente punto pendiente.

Cada corte debe mantener simultáneamente:

1. el objetivo funcional de los horizontes previamente planificados;
2. las mejoras transversales de rendimiento, traducción, responsive, permisos y
   consistencia de interfaz que afecten a ese objetivo;
3. las nuevas tareas aceptadas, con prioridad, estado y criterio de salida;
4. una actualización de este documento que indique qué se ejecutó, qué cambió y
   cuál es el siguiente corte lineal.

Las tareas pueden adelantarse cuando resuelvan un bloqueo o una regresión, pero
después se retorna a la secuencia pendiente. Ninguna tarea se considera
completada solo por existir código: requiere validación proporcional, publicación
y trazabilidad en el roadmap. Las propuestas futuras permanecen visibles aunque
un corte posterior cambie su orden o alcance.

## Prioridad vigente — Preparación fiscal al 01/01/2027

Actualización de planificación al 28/09/2026: FIN-02 se concreta con motor decimal
y libros normalizados; FIN-03 prioriza el 303 (30/10), y FIN-05 adelanta el 390
al 13/11 y el 347 al 27/11. Véase el [anexo de ejecución 303/390/347](fiscal-models-303-390-347.md)
para alcance, dependencias, fuentes y aceptación. La revisión inicial que sigue
es histórica; las entregas publicadas se registran al comienzo de este documento.

Estado a 12/09/2026: revisión inicial realizada y primer incremento FIN-01
implementado localmente; pendiente de integración/publicación y del resto de
criterios del corte. No hay remisión AEAT habilitada.
El diagnóstico y los criterios verificables están en
[la revisión fiscal](fiscal-readiness-2027.md), anexo de este roadmap, no una
secuencia independiente. No se considera que un cálculo interno o un CSV de
libros sea un modelo oficial ni que una huella documental sea VERI*FACTU.

| Corte | Fecha objetivo interna | Entrega y criterio de salida | Estado |
| --- | --- | --- | --- |
| FIN-01 | 25/09/2026 | Integridad de emisión, identidad histórica de emisor/proveedor, concurrencia y permisos. Regresiones que prueben documentos estables y ausencia de doble emisión. | Tres incrementos locales: integridad, datos históricos y permisos manuales de emisión/rectificación; pendientes concurrencia PostgreSQL, resto de accesos y publicación |
| FIN-02 | 09/10/2026 | Perfil fiscal versionado y libros conciliados: cuotas soportadas/deducibles separadas, operaciones tipificadas, retenciones, compensaciones y pagos tributarios contra cuenta concreta. Casos incompatibles bloqueados, sin supuestos fiscales silenciosos. | Pendiente; depende de FIN-01 y confirmación censal |
| FIN-03 | 30/10/2026 | Expediente de modelos: borradores trazables por casilla, revisión, versiones, validación y salida oficial cuando exista diseño publicado. Prioridad 303; 111/115 según obligaciones. Contraste con gestoría y casos de referencia. | Pendiente; depende de FIN-02 |
| FIN-04 | 13/11/2026 | VERI*FACTU en pruebas: registro inmutable de alta/anulación, encadenamiento y huella oficial, XML/XSD, QR, cola transaccional, autenticación y respuestas AEAT. Reintentos sin duplicar registros; ninguna remisión real. | Pendiente; diseño tras FIN-01, aceptación tras FIN-02 |
| FIN-05 | 27/11/2026 | Modelos restantes aplicables: 190/180, 347/349/390 y 200/202; conciliaciones cruzadas y revisión fiscal. Distinguir preparación de datos de exportadores aún pendientes de diseños oficiales. | Pendiente; alcance condicionado al perfil censal |
| FIN-06 | 11/12/2026 | Ensayo integral web/API, cierre/apertura 2026–2027, carga, recuperación, certificados, permisos, ES/EN y móvil web. Declaración responsable por versión y manual operativo revisados. | Pendiente; depende de FIN-03/04/05 |
| FIN-07 | 18/12/2026 | Puesta en marcha controlada y decisión documentada de activación real; monitorización de colas, rechazos y caducidad del certificado. Contingencia ensayada sin borrar ni reiniciar cadenas. | Pendiente; solo si FIN-06 supera aceptación |
| Reserva | 19–31/12/2026 | Estabilización y correcciones; sin ampliaciones no esenciales. Disponibilidad operativa objetivo el 01/01/2027. | Planificado |

Las fechas son objetivos de ejecución, no garantía de conformidad ni calendario
tributario. El alcance depende de confirmar entidad, territorio, obligaciones,
SII/REDEME y regímenes especiales. Los diseños y calendarios oficiales de cada
ejercicio se revalidarán al publicarse. No se fabricarán exportaciones oficiales
con formatos todavía no publicados. La preparación/revisión de declaraciones
permanece separada de su presentación y de los pagos reales.

La modalidad objetivo es VERI*FACTU con remisión, sujeta a aplicabilidad y
validación técnica. La emisión desde cualquier origen comercial converge en un
único servicio; la app móvil no emitirá facturas fiscales offline por una vía
paralela. No se habilitan envíos reales por desplegar código ni se transforma el
histórico en emisiones nuevas.

Se conservan pendientes las reprogramaciones/cancelaciones desde Ingeniería,
la medición de rendimiento p75 y los horizontes 1–4. Los bloqueos operativos y
regresiones mantienen prioridad inmediata; traducción, responsive, rendimiento
y permisos se ejecutan dentro de cada corte fiscal. La ampliación funcional
no esencial retorna a la secuencia previa después del hito fiscal.

## Arquitectura funcional objetivo — 20 áreas

La navegación, los permisos, la búsqueda y los futuros límites de dominio se
alinearán sobre estas veinte áreas. Esta taxonomía no obliga a mostrar veinte
entradas abiertas a todos los usuarios: el sidebar será jerárquico, plegable y
derivado de permisos, sin accesos recientes y con favoritos en la barra superior. Las rutas y datos
existentes se migrarán de forma compatible, sin renombrados masivos ni módulos
vacíos.

|   # | Área                         | Código | Cobertura principal                                |
| --: | ---------------------------- | :----: | -------------------------------------------------- |
|   1 | Personas y Empresas          |  PTY   | Clientes, proveedores y contactos                  |
|   2 | CRM                          |  CRM   | Leads y oportunidades                              |
|   3 | Ventas                       |  SAL   | Propuestas, pedidos y contratos comerciales        |
|   4 | Ingeniería                   |  ENG   | Estudios, cálculos y diseños                       |
|   5 | Proyectos                    |  PRJ   | Gestión integral de instalaciones                  |
|   6 | Planificación                |  PLN   | Agenda, recursos, cargas y escenarios              |
|   7 | Operaciones / SAT            |  OPS   | Órdenes de trabajo e intervención                  |
|   8 | Compras                      |  PUR   | Aprovisionamiento                                  |
|   9 | Inventario                   |  INV   | Stock y almacenes                                  |
|  10 | Activos                      |  AST   | Vehículos, herramientas y equipos                  |
|  11 | Mantenimiento                |  MNT   | Preventivo y correctivo                            |
|  12 | Finanzas                     |  FIN   | Facturación, cobros, pagos y tesorería             |
|  13 | Contabilidad                 |  ACC   | PGC, impuestos y contabilidad                      |
|  14 | Recursos Humanos             |  HRM   | Personal, horarios y PRL                           |
|  15 | Documentación                |  DOC   | Expedientes y documentos                           |
|  16 | Dirección / BI               |   BI   | KPIs, planificación y rentabilidad                 |
|  17 | Calidad                      |  QMS   | No conformidades, inspecciones y mejora            |
|  18 | Atención al cliente          |   CS   | Tickets, incidencias y posventa                    |
|  19 | Contratos y Servicios        |  CTR   | Recurrencia, garantías y SLA                       |
|  20 | Administración de Plataforma |  SYS   | Configuración, permisos, auditoría e integraciones |

### Programa transversal de experiencia y rendimiento

Este programa se ejecuta en cortes verticales junto al roadmap funcional y tiene
prioridad sobre añadir pantallas que amplíen deuda de interfaz.

| Prioridad | Trabajo                           | Estado y criterio de salida                                                                                                                                                                                                                                                                                                                                                                                                      |
| --------- | --------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| P0        | Direcciones editables             | Primer corte completado. País, provincia, municipio y localidad guardados reconstruyen sus listas dependientes al crear y editar clientes e instalaciones; los catálogos estables se cachean durante 24 horas.                                                                                                                                                                                                                   |
| P0        | Rendimiento medible               | Instrumentación y primera optimización ejecutadas. `Server-Timing` mide aplicación y SQL; los excesos registran solo metadatos técnicos. El panel difiere datos y código del mapa. LCP, INP y CLS se muestrean ahora por pantalla y dispositivo, sin URL, usuario ni IP, con retención de 90 días e informe de percentiles. Pendiente recoger una línea base suficiente en producción y optimizar el siguiente punto demostrado. |
| P0        | Localización completa             | En curso. España ya conserva `Spain` como valor canónico y se presenta como `España` en formularios españoles. Ningún otro texto visible puede quedar mezclado y los demás catálogos seguirán el mismo patrón.                                                                                                                                                                                                                   |
| P0        | Adaptación móvil integral         | En curso continuo. Cada ficha, tabla, diálogo y acción principal debe funcionar desde 320 px sin desbordamiento, pérdida de información ni acciones inaccesibles.                                                                                                                                                                                                                                                                |
| P1        | Sistema único de formularios      | En curso avanzado. Cliente, instalación, propuesta y alta de gasto comparten secciones, jerarquía visual, resumen accesible de errores, estado de guardado y barra de acciones adaptable. El patrón se extenderá por cortes a los formularios operativos restantes.                                                                                                                                                              |
| P1        | Terceros según naturaleza         | Cuarto corte completado. Particular, empresa, comunidad y organismo público adaptan identidad, contactos, representación e información fiscal. Clientes y proveedores disponen de contactos por responsabilidad y firmantes autorizados; ventas y compras congelan la identidad histórica en sus documentos derivados.                                                                                                           |
| P1        | Sidebar y arquitectura de módulos | Cuarto corte completado. Ingeniería y Planificación completan el recorrido hasta la orden operativa, con revisión, disponibilidad e idempotencia. Pendiente extender el historial técnico a reprogramaciones y cancelaciones de la orden. |

La optimización se considera terminada únicamente con mediciones antes/después;
la traducción y el responsive se validan sobre las rutas realmente autorizadas a
cada rol, no mediante una revisión visual parcial del perfil administrador.

La primera línea base del build identifica tres objetivos claros: el núcleo de
aplicación ronda 597 kB, las gráficas 352 kB y el mapa —ya separado del núcleo—
1.042 kB antes de gzip. El mapa ha dejado de descargarse y de serializar todas las
instalaciones durante la entrada al panel; su código y payload se cargan al pedirlo.
El siguiente corte de rendimiento recogerá tiempos, consultas y tamaño de respuesta
en las rutas principales y decidirá con esos datos el próximo objetivo.

## Base consolidada

Esta es la línea de partida ya disponible y sobre la que se construyen los
próximos horizontes.

| Área              | Capacidad consolidada                                                                                                                                                   |
| ----------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| CRM y ventas      | Captación multicanal y móvil, contactos, oportunidades, cartera, agenda, rutas offline, consentimiento, SLA, scoring, ofertas, aprobaciones y atribución de conversión. |
| Operaciones       | Instalaciones multirramo, planificación, órdenes, agenda técnica, checklists, mantenimiento, activos, números de serie, RMA, incidencias y sincronización móvil.        |
| Suministro        | Catálogo y composiciones, clasificación por línea de negocio, compras, aprobaciones, reservas, reposición, calidad, criticidad, plazos y alternativas de proveedor.     |
| Finanzas          | Contabilidad, facturación, banca, conciliación, anticipos, riesgo de cobro, tesorería, alertas y bloqueo operativo por excepciones.                                     |
| Recursos humanos  | Expediente, contratos, ausencias, controles sensibles y capacidad técnica compartida con Operaciones.                                                                   |
| Portal de cliente | Acceso protegido a instalaciones, documentos, aceptaciones, certificados e incidencias.                                                                                 |
| Web pública       | Captación multirramo, formulario conectado al CRM, SEO técnico, metadatos sociales, accesibilidad y experiencia responsive.                                             |
| Analítica         | Indicadores autorizados, drilldowns acotados, alertas e informes programados.                                                                                           |
| Arevia            | Contexto autorizado, conocimiento gobernado, citas, propuestas de acciones y soporte a instalaciones de las cinco líneas.                                               |
| Plataforma        | Perfiles y permisos, navegación autorizada, auditoría, copias, observabilidad, geocodificación y despliegue continuo.                                                   |
| App móvil         | Trabajo técnico y área comercial offline, geolocalización, rutas, captación, sincronización e intereses de las cinco líneas.                                            |

## Roadmap de la web pública multirramo

La web presenta a Arevantes como un único equipo técnico con tres líneas
comerciales de primer nivel: energía y movilidad, instalaciones eléctricas, y
alarmas y sistemas de seguridad. El mantenimiento y la atención posventa son
capacidades transversales, no una cuarta línea aislada.

### Fase 1 — Posicionamiento y captación común

- Reorganizar la portada como entrada corporativa a las tres líneas y publicar
  una página indexable y compartible para cada servicio.
- Mantener un único formulario conectado al CRM, conservando la línea de
  interés desde cada acceso para reducir fricción y mejorar la atribución.
- Actualizar SEO, datos estructurados y tarjeta social para reflejar el negocio
  multirramo sin promesas, cifras ni acreditaciones no verificadas.
- Garantizar navegación por teclado, contraste, movimiento reducido y jerarquía
  semántica en móvil y escritorio.

### Fase 2 — Páginas de servicio y confianza

- Ampliar las páginas de energía, electricidad y seguridad con preguntas
  frecuentes, objeciones y contenidos especializados por tipo de proyecto.
- Incorporar procesos, tipologías de proyecto y entregables documentales
  reales de cada línea.
- Consolidar el portfolio público con listado, fichas indexables y una selección
  destacada en portada. El área privada permite crear borradores, vincularlos a
  una instalación, ordenar imágenes y controlar su publicación.
- Publicar casos de uso solo cuando dispongan de alcance, ubicación pública,
  permiso e información verificable; nunca inventar resultados comerciales ni
  exponer direcciones, personas o metadatos de localización de las fotografías.

Incremento completado el 25 de agosto de 2026:

- cada página de servicio responde dudas específicas con contenido visible y
  datos estructurados `FAQPage` equivalentes;
- los proyectos publicados se relacionan automáticamente con su servicio sin
  mostrar borradores ni casos pertenecientes a otra línea;
- el acceso desde la web pública fuerza una navegación completa hacia login o
  panel, y el área «Web y proyectos» verifica autorización administrativa en
  servidor;
- el siguiente corte de esta fase debe ampliar procesos y tipologías con casos
  verificados de electricidad y seguridad a medida que exista material apto
  para publicación.

### Fase 3 — Crecimiento medible

- Medir visitas a cada línea, clics de contacto, inicio y finalización del
  formulario, y oportunidades cualificadas por origen.
- Priorizar rendimiento y Core Web Vitals antes de añadir contenido pesado o
  animaciones adicionales.
- Evolucionar contenidos locales por área de servicio y necesidad real, sin
  generar páginas duplicadas ni orientadas exclusivamente a buscadores.

### Indicadores de seguimiento

- Tasa de finalización del formulario y errores por campo.
- Oportunidades creadas por línea de negocio y fuente.
- Clics en llamadas a la acción por sección.
- Entradas orgánicas a páginas de servicio.
- Visitas a fichas de proyecto y clics hacia contacto desde el portfolio.
- LCP, INP y CLS en móvil y escritorio.
- Consultas que llegan correctamente clasificadas al CRM.

## Horizonte 1 — Operar las nuevas líneas de extremo a extremo

Objetivo: que electricidad y seguridad puedan recorrer el ciclo completo con el
mismo nivel operativo que las líneas existentes.

| Área              | Incremento de este horizonte                                                                                                     | Criterio de salida                                                                                                |
| ----------------- | -------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------- |
| CRM y ventas      | Plantillas de descubrimiento, cualificación y oferta específicas para electricidad y seguridad; forecast segmentado por línea.   | Un lead puede convertirse en oferta y proyecto sin recurrir a texto libre para los datos esenciales.              |
| Operaciones       | Plantillas de visita, ejecución, puesta en marcha y entrega; ficha de equipos, mediciones, pruebas y documentación por línea.    | Cada orden nace con checklist, competencias, materiales y evidencias exigibles según su línea y tipo de trabajo.  |
| Suministro        | Familias de materiales, kits y servicios reutilizables para cuadros, protecciones, cableado, alarmas, CCTV y control de accesos. | Una oferta puede resolver su composición y detectar disponibilidad o carencias antes de aprobar la planificación. |
| Finanzas          | Márgenes, hitos de facturación, anticipos y exposición de compras desglosados por línea y proyecto.                              | El responsable puede conocer margen previsto, comprometido y real sin cálculos externos.                          |
| Recursos humanos  | Matriz de competencias, habilitaciones, disponibilidad y asignación compatible con cada intervención.                            | El sistema advierte asignaciones incompatibles y explica la capacidad disponible sin exponer datos sensibles.     |
| Portal de cliente | Hitos, documentación de entrega, manuales y certificados adaptados al tipo de instalación.                                       | El cliente ve únicamente sus entregables y el estado real del proyecto.                                           |
| Analítica         | Embudo, ingresos, margen, plazo, incidencias y carga operativa comparables por línea.                                            | Los cuadros utilizan el catálogo canónico y permiten comparar las cinco ramas con definiciones comunes.           |
| Arevia            | Briefings y propuestas basados en las fichas, checklists y procedimientos propios de electricidad y seguridad.                   | Las evaluaciones cubren todas las combinaciones de línea y estado sin inventar requisitos ni datos.               |
| Plataforma        | Contratos API versionados para catálogos, plantillas y campos técnicos; auditoría de cambios sensibles.                          | Web y móvil validan los mismos valores y la compatibilidad se prueba antes de publicar.                           |
| App móvil         | Visita técnica, evidencias, seriales, pruebas y cierre offline para electricidad y seguridad.                                    | Un técnico puede completar una intervención de ambas líneas sin depender de la interfaz web.                      |

## Horizonte 2 — Convertir instalaciones en servicio recurrente

Objetivo: que la relación no termine con la entrega y que mantenimiento y
posventa sean predecibles, trazables y comercializables.

| Área              | Incremento de este horizonte                                                                        | Criterio de salida                                                                           |
| ----------------- | --------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------- |
| CRM y ventas      | Renovaciones, ampliaciones, venta cruzada y campañas basadas en activos, antigüedad y vencimientos. | Cada oportunidad recurrente conserva su causa, instalación origen y resultado.               |
| Operaciones       | Planes preventivos versionados, frecuencias, SLA, garantías, revisiones y escalados por criticidad. | Las intervenciones futuras se generan sin duplicados y con la versión de plantilla correcta. |
| Suministro        | Stock preventivo y repuestos mínimos ligados a la base instalada y a los planes activos.            | La reposición distingue demanda prevista, reserva operativa y consumo real.                  |
| Finanzas          | Contratos recurrentes, facturación periódica, provisión de costes y rentabilidad del ciclo de vida. | Ingresos, costes y deuda se reconcilian por contrato e instalación.                          |
| Recursos humanos  | Turnos, guardias y coste planificado coordinados con SLA y desplazamientos.                         | La capacidad recurrente se reserva antes de aceptar compromisos incompatibles.               |
| Portal de cliente | Próximas revisiones, garantías, comunicaciones proactivas y seguimiento de incidencias.             | El cliente entiende qué está cubierto, qué está pendiente y cuándo se actuará.               |
| Analítica         | Retención, renovación, attach rate, recurrencia, coste de servicio y fiabilidad por línea.          | Cada métrica tiene definición, periodo, población y responsable visibles.                    |
| Arevia            | Detección explicable de renovaciones, riesgos y siguientes acciones sujetas a aprobación.           | Toda recomendación enlaza datos operativos y fuentes autorizadas.                            |
| Plataforma        | Automatizaciones idempotentes, colas observables y preferencias de comunicación gobernadas.         | Reintentos y fallos no duplican contratos, tareas, mensajes ni documentos.                   |
| App móvil         | Agenda recurrente, historial resumido, consumo de repuestos y cierre con conformidad del cliente.   | La intervención queda sincronizada con evidencias y costes aun tras trabajar offline.        |

## Horizonte 3 — Planificar con escenarios compartidos

Objetivo: tomar decisiones de venta, capacidad, compra y caja sobre una misma
previsión, sin comprometer operaciones antes de su aprobación.

| Área              | Incremento de este horizonte                                                                  | Criterio de salida                                                                              |
| ----------------- | --------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------- |
| CRM y ventas      | Forecast por cohortes, probabilidad calibrada y escenarios de cierre por línea.               | El forecast explica cambios y conserva la diferencia entre dato confirmado y supuesto.          |
| Operaciones       | Simulación de calendario, cuadrillas, rutas, materiales y alternativas de ejecución.          | Los escenarios muestran impactos en fecha, coste, SLA y carga antes de confirmar.               |
| Suministro        | Conversión gobernada de carencias en solicitudes de oferta y comparación de alternativas.     | Ningún escenario crea compras comprometidas sin aprobación y trazabilidad.                      |
| Finanzas          | Simulación integrada de caja, cobros, pagos, impuestos y financiación.                        | Tesorería puede comparar escenario base, riesgo y alternativa con las mismas fechas operativas. |
| Recursos humanos  | Capacidad y coste por competencia, turno, ausencia y subcontratación potencial.               | Operaciones recibe disponibilidad agregada y compatible con privacidad.                         |
| Portal de cliente | Fechas previstas y comunicaciones derivadas solo de planes confirmados.                       | El portal nunca presenta simulaciones internas como compromisos.                                |
| Analítica         | Objetivos versionados, desviaciones explicadas y comparación plan-real.                       | Cada desviación llega a su dato origen y a la versión del plan utilizada.                       |
| Arevia            | Comparación de escenarios y borradores de decisión con límites de riesgo.                     | Una persona aprueba cualquier efecto económico, contractual o externo.                          |
| Plataforma        | Motor común de escenarios, versiones y aprobaciones reutilizable por áreas.                   | Todas las áreas consumen el mismo identificador y estado de escenario.                          |
| App móvil         | Replanificación recibida de forma segura y resolución guiada de conflictos de sincronización. | El usuario distingue con claridad trabajo confirmado, cambiado o pendiente de resolución.       |

## Horizonte 4 — Optimización y automatización gobernada

Objetivo: mejorar rendimiento y escala después de disponer de datos fiables y
procesos estables.

- Optimización de rutas, capacidad, inventario y caja con restricciones reales.
- Mantenimiento basado en condición cuando existan fuentes de telemetría
  verificables para la línea correspondiente.
- Detección de anomalías de margen, plazos, consumo, fallos y calidad.
- Aprobaciones automáticas únicamente dentro de límites explícitos, reversibles
  y auditables.
- Evaluación continua de Arevia por precisión, cobertura, citas y utilidad.
- Modularización progresiva del backend por dominios cuando reduzca acoplamiento
  medible, sin separar procesos que todavía comparten transacciones críticas.

## Secuencia de dependencia del siguiente incremento

El trabajo del Horizonte 1 debe avanzar en este orden:

1. plantillas comerciales y técnicas por línea;
2. competencias, documentación y evidencias requeridas;
3. kits de catálogo y composición de oferta;
4. planificación de materiales y personal;
5. ejecución web y móvil offline;
6. entrega documental y portal de cliente;
7. margen, indicadores y evaluación de Arevia.

Las áreas se desarrollan en vertical sobre una misma historia de negocio. No se
considera terminado un formulario si todavía no existe validación de servidor,
uso operativo, visibilidad autorizada y prueba del flujo que lo consume.

## Métricas comunes de avance

Las métricas se segmentarán por línea de negocio y conservarán una definición
única:

- tiempo desde captación hasta primera respuesta, oferta, aprobación e inicio;
- conversión, valor ganado, margen previsto y margen real;
- desviación de fecha y coste por proyecto;
- utilización y sobrecarga por competencia;
- disponibilidad de materiales y carencias bloqueantes;
- cumplimiento de checklist, documentación y primera resolución;
- incidencias, recurrencia, renovación y coste de servicio;
- sincronizaciones móviles pendientes, fallidas o en conflicto;
- propuestas de Arevia aceptadas, descartadas o corregidas.

Los objetivos numéricos se fijarán cuando exista una línea base suficiente; el
roadmap no convierte estimaciones sin evidencia en compromisos.

## Definición de incremento alineado

Un incremento solo puede cerrarse cuando incluye, en proporción a su riesgo:

1. modelo y migración reversibles y compatibles con datos históricos;
2. autorización, validación y aislamiento por rol en el servidor;
3. interfaz accesible, estados vacíos, carga, error y recuperación;
4. trazabilidad de cambios sensibles y aprobaciones necesarias;
5. contrato API y comportamiento offline cuando interviene la app móvil;
6. pruebas del flujo principal, permisos y regresión cruzada;
7. tipos, formato, compilación y revisión de rendimiento;
8. documentación operativa y actualización de este roadmap;
9. integración en `develop`, revisión remota y despliegue monitorizado.

## Cortes operativos completados — 24 de agosto de 2026

El primer vertical del Horizonte 1 queda conectado de extremo a extremo:

- el presupuesto fija la línea de negocio y filtra el catálogo compatible;
- la aceptación resuelve automáticamente la plantilla de visita técnica;
- las órdenes conservan una instantánea de competencias, checklist, evidencias
  mínimas y documentos de entrega;
- electricidad y seguridad disponen de definiciones de sondeo, instalación y
  puesta en marcha;
- web y móvil clasifican la evidencia y aplican las mismas condiciones de cierre;
- el progreso permanece disponible en el contrato móvil y en modo offline.

El segundo vertical une planificación de materiales y personas:

- la viabilidad de material se anticipa desde el presupuesto;
- al crear una orden de instalación se reserva automáticamente el kit disponible;
- las reservas generales del proyecto se vinculan a la primera orden que las
  necesita, evitando duplicidades;
- una compra solo cubre la fecha planificada cuando su entrega esperada o
  confirmada llega a tiempo;
- el plan diferencia material prometido de stock físicamente disponible y no
  permite iniciar el trabajo hasta que este último exista;
- competencias, capacidad y zona producen una lista común de técnicos aptos;
- operaciones y la app móvil comparten el estado listo, en riesgo o bloqueado.

El tercer vertical protege la replanificación y el trabajo offline:

- los cambios de fecha, horario, técnico, prioridad y disponibilidad de material
  avanzan la versión de sincronización de la orden;
- checklist, evidencias y consumos independientes continúan enviándose aunque
  otra acción de la misma orden necesite revisión;
- inicio, cambio de estado y cierre conservan la versión sobre la que decidió el
  técnico y detectan una replanificación concurrente;
- la bandeja móvil explica qué cambió y muestra la planificación vigente;
- el usuario puede revisar la orden, reaplicar su acción sobre la última versión
  o aceptar el servidor y descartar únicamente esa acción local;
- una acción reaplicada mantiene su clave idempotente y rebasa las siguientes
  acciones de la misma orden para evitar duplicados y conflictos artificiales.

La continuidad comercial dispone además de un expediente de oportunidad:

- cada oportunidad tiene una ficha permanente que sustituye la edición como
  destino principal desde pipeline, búsqueda, cliente y oferta;
- creación, responsable inicial, última edición y cambios de etapa conservan
  autor, fecha y motivo;
- notas, actividades y cambios de datos forman una cronología comercial común;
- cada revisión de oferta exige una nota de modificación y conserva importe,
  líneas, margen, autor y versión;
- aceptación o rechazo de una oferta actualiza la oportunidad sin perder el
  origen, canal ni responsable del cambio;
- las acciones se cierran desde el propio expediente con autor, fecha y
  resultado; la siguiente acción planificada toma el relevo automáticamente y
  el mismo flujo permite añadir un seguimiento nuevo sin duplicar los ya
  pendientes;
- la auditoría técnica continúa separada del histórico de negocio visible para
  que el expediente sea útil sin exponer metadatos administrativos sensibles.

La superficie de trabajo comercial queda simplificada y gobernada:

- propuestas dispone de permiso propio, listado paginado, filtros operativos y
  aprobación cruzada; administración puede gestionar cualquier propuesta pero
  nunca aprobar una creada por el mismo usuario;
- pedidos, albaranes y facturas permanecen separados como documentos de venta;
- el pipeline concentra el trabajo diario y las alertas accionables, mientras
  forecast, conversión y SLA se cargan únicamente en análisis comercial;
- scoring e histórico se consultan solo en el expediente, evitando repetirlos
  dentro del formulario de edición y reduciendo el payload del tablero.

El cuarto vertical completa la entrega documental al cliente:

- solar, climatización, recarga eléctrica, electricidad y seguridad disponen de
  plantillas de instalación y puesta en marcha con un paquete de entrega
  explícito;
- los PDF nacen como internos o pendientes de validación y solo administración
  puede publicarlos o retirarlos del portal;
- cada entregable conserva versión, revisor, publicador, fechas y documento al
  que sustituye, sin permitir borrar una versión que ya formó parte del
  histórico;
- publicar una revisión sustituye automáticamente la versión anterior y evita
  que el cliente descargue documentación obsoleta;
- el portal agrupa la versión vigente por instalación y línea de negocio, junto
  con el estado y el hito de finalización confirmados;
- la migración conserva los documentos históricos y traduce la visibilidad
  anterior al nuevo flujo sin convertir archivos internos en públicos.

El quinto vertical cierra el Horizonte 1 con una lectura económica común:

- un único cálculo por cartera reconcilia oferta aceptada, coste planificado,
  compras aún comprometidas, consumos, horas, desplazamientos, servicios de
  proveedor, gastos, facturación y cobro;
- el expediente distingue margen previsto, comprometido y real, desglosa sus
  fuentes y avisa cuando faltan costes o documentos por validar;
- dirección y finanzas comparan las cinco líneas con idénticas definiciones,
  incluyendo los proyectos solares históricos clasificados como `solar_pv`;
- cada proyecto enlaza su expediente y los documentos origen, y el umbral de
  riesgo requiere una erosión mínima del 10 % o margen comprometido negativo;
- las cifras solo se calculan y entregan a usuarios con permiso financiero;
  técnicos y perfiles no autorizados no las reciben ni en la interfaz ni en el
  contexto de Arevia;
- Arevia puede explicar desviaciones y calidad del dato, pero mantiene sus
  acciones como borradores sujetos a confirmación humana.

## Corte ejecutado — Servicio recurrente y posventa

El primer vertical del Horizonte 2 ya convierte una instalación entregada en un
plan contractual versionado con cobertura, activos incluidos, frecuencia, SLA,
vigencia, aviso de renovación y próximas intervenciones. Cada revisión exige una
nota y conserva una instantánea inmutable; el ticket registra la versión que
originó la visita y la orden la entrega también a la app móvil para trabajar sin
conexión.

CRM prepara, solo por acción humana, una oportunidad de renovación enlazada con
el cliente, la instalación y la oportunidad ganada de origen. Finanzas mantiene
una previsión recurrente diferenciada de una factura; el portal publica solo los
planes activos y confirmados, con su alcance y equipos cubiertos. La generación
operativa sigue siendo idempotente y no duplica tickets abiertos ni órdenes.

## Corte ejecutado — Demanda preventiva y salud recurrente

El segundo vertical del Horizonte 2 enlaza cada plan versionado con repuestos
esperados por visita, probabilidad de uso y stock mínimo deseado. Suministro
compara esta demanda con existencias, reservas de proyecto y entradas
confirmadas, descuenta las visitas que ya tienen ticket abierto y conserva las
fuentes por plan y versión. El resultado es estrictamente una previsión: no crea
reservas, solicitudes de oferta, pedidos ni movimientos de almacén.

Analítica define attach rate, ARR, renovación, cumplimiento SLA, first-time fix
y coste real del servicio sobre una población y periodo visibles, con desglose
por línea. Los costes quedan restringidos a perfiles financieros. Posventa añade
la carga recurrente aún no comprometida a la capacidad semanal y alerta sobre
semanas sobrecargadas o planes críticos sin responsable, sin generar ni
planificar órdenes automáticamente.

Arevia recibe los planes autorizados y la demanda preventiva mediante fuentes
identificables, junto con una regla explícita: cualquier contacto de renovación,
reserva, compra, compromiso de agenda o comunicación al cliente debe permanecer
como borrador hasta que una persona autorizada lo revise y confirme.

## Corte ejecutado — Compromiso operativo y margen del ciclo

El tercer vertical del Horizonte 2 incorpora una aprobación humana e idempotente
antes de convertir la previsión recurrente en compromiso interno. Cada ciclo
congela versión contractual, responsable, semana, capacidad disponible,
duración, desplazamiento y costes previstos. El sistema rechaza planes sin
responsable, fuera del horizonte de seis semanas, con una versión obsoleta o en
una semana sobrecargada. Aprobar el ciclo no crea una orden de trabajo ni
publica una fecha al cliente.

Suministro puede convertir una carencia preventiva vigente en un objetivo de
reposición aprobado, conservando periodo, producto, cantidad y fuentes por plan
y versión. Este objetivo permanece expresamente separado de reservas,
movimientos, solicitudes de oferta y pedidos. Las previsiones financieras ya no
se sobrescriben al revisar el contrato: cada combinación de plan, versión y
vencimiento conserva su propio registro.

Posventa y Analítica comparan ingreso y margen previstos con ingreso liquidado,
horas, desplazamientos y materiales emitidos para los tickets de la misma
versión y periodo. Los importes solo se entregan a perfiles financieros; el
resto recibe estado operativo sin campos económicos. Arevia distingue fuentes
previstas y objetivos aprobados, pero mantiene compras, agenda y comunicaciones
externas bajo confirmación humana.

## Corte ejecutado — Facturación recurrente y comunicación gobernada

El cuarto vertical del Horizonte 2 enlaza cada compromiso contractual aprobado
con un único expediente de facturación. La preparación es idempotente, conserva
importe neto, impuesto, vencimiento, nota y autor, y genera exclusivamente una
factura en borrador. Su contenido contractual no puede alterarse desde la
edición general; la emisión fiscal continúa siendo una acción humana separada.

La factura, sus cobros y el abono corrector permanecen vinculados al ciclo y a
la versión exacta del plan. El estado recurrente acompaña borrador, emisión,
vencimiento, cobro parcial o completo y abono. Analítica utiliza el ingreso neto
en proporción a los cobros registrados, con las previsiones históricas
liquidadas únicamente como compatibilidad para ciclos anteriores.

Cada ciclo puede preparar un aviso de mantenimiento y otro de facturación sin
duplicados. El canal procede de la preferencia vigente del cliente; la
confirmación se bloquea cuando existe oposición al contacto, falta el dato de
destino o están desactivados los avisos de mantenimiento. Borrador,
confirmación y entrega conservan autores, fechas y evidencia operativa.

El portal recibe solo comunicaciones confirmadas o entregadas y nunca muestra
borradores, simulaciones ni importes internos. Los perfiles sin autorización
comercial no reciben el contenido de los avisos, y los perfiles sin permiso
financiero no reciben el expediente recurrente ni sus importes.

## Corte ejecutado — Materialización y planificación del servicio recurrente

El quinto vertical del Horizonte 2 convierte cada compromiso aprobado en una
única pareja de ticket y orden de trabajo. La materialización bloquea el ciclo,
utiliza la versión contractual exacta y una instantánea técnica de plantilla,
duración, habilidades, checklist, evidencias y documentación. Un segundo
intento devuelve la misma orden y el generador automático omite los ciclos
gobernados todavía pendientes, evitando trabajos paralelos para una misma
visita.

La capacidad se contrasta de nuevo con el técnico aprobado y los materiales
preventivos disponibles se reservan directamente para la orden. La fecha nace
como planificación interna: no aparece en el portal ni permite sincronizar la
orden móvil hasta una confirmación humana. La API móvil recibe entonces el
contrato operativo, activos, checklist, evidencias y reservas, sin instantáneas
de capacidad, previsiones ni importes económicos.

Cada cambio posterior crea una revisión de agenda, conserva la fecha anterior
como histórica, retira temporalmente la orden de la sincronización móvil y
prepara una nueva revisión del aviso confirmado. El portal distingue fechas y
comunicaciones vigentes de las históricas; nada se sobrescribe ni se publica de
nuevo hasta confirmar la última planificación.

## Corte ejecutado — Cierre y continuidad del servicio recurrente

El sexto vertical del Horizonte 2 convierte la finalización de la orden en el
único cierre válido del ciclo recurrente. La transacción bloquea plan,
compromiso, ticket y orden en un orden estable, exige una agenda confirmada y
captura una sola conciliación de checklist, evidencias, firma, materiales
consumidos, reservas liberadas, horas, desplazamiento y activos atendidos. Los
reintentos móviles devuelven el mismo resultado y no vuelven a avanzar fechas,
costes ni contadores.

El ticket se resuelve desde la orden y ya no puede cerrarse manualmente mientras
el ciclo gobernado siga abierto. La próxima visita avanza hasta el periodo
siguiente sin saltos, cada activo conserva su último servicio, contador y evento
trazable, y el consumo real reduce existencias para alimentar la previsión de
reposición sin crear compras automáticas. Analítica usa el coste congelado del
cierre en lugar de recalcular un pasado mutable.

El portal recibe un resumen operativo sin costes internos y mantiene separada
la publicación documental: completar el trabajo no publica certificados ni
adjuntos. Posventa y la API móvil exponen únicamente métricas operativas; las
instantáneas técnicas, económicas y de capacidad permanecen fuera de esos
contratos.

## Corte ejecutado — Desviaciones y calidad del servicio recurrente

Cada cierre recurrente compara el alcance contractual congelado con su ejecución
real y detecta, sin duplicados, desviaciones de duración, desplazamiento, consumo
de materiales, reaperturas, evidencias y documentación. Las tolerancias se
definen por línea de negocio y cada hallazgo abre una revisión interna con
gravedad, responsable, vencimiento, activos afectados e histórico inmutable de
asignación, confirmación, descarte, resolución o reapertura.

Posventa separa la operación diaria de un área específica de calidad. Solo las
desviaciones confirmadas reducen la puntuación de salud recurrente, señalan los
activos afectados y acompañan la lectura de rentabilidad contractual. Los
hallazgos abiertos o descartados nunca alteran indicadores históricos. El coste
de materiales permanece oculto para perfiles sin permiso financiero.

El análisis puede reconciliar ciclos históricos, pero no modifica planes, no
crea compras u objetivos de reposición, no contacta con clientes y no prepara
renovaciones o propuestas. Cada una de esas consecuencias continúa requiriendo
una decisión humana separada y trazable.

## Corrección transversal ejecutada — origen real de pagos y personal

El pago de gastos y facturas de proveedor mantiene la forma de pago y exige
además su origen real. Transferencias y adeudos seleccionan una cuenta bancaria
activa; las tarjetas se limitan a productos financieros configurados; caja y
otros medios usan un auxiliar compatible; y los importes adelantados por el
personal identifican a la persona acreedora. El asiento conserva el auxiliar
seleccionado y el historial muestra de dónde salió el dinero, evitando agrupar
toda la tesorería en las cuentas genéricas 570 o 572.

Cada integrante del personal dispone de auxiliares individuales 460 para
anticipos y 465 para cantidades pendientes. Los tres últimos dígitos coinciden
siempre con los de su identificación; una secuencia intermedia resuelve
colisiones sin romper esa regla. La generación se ejecuta al crear o actualizar
la ficha y se aplica retroactivamente a la plantilla existente. Cuando una
persona paga un gasto, el auxiliar 465 deja contabilizada la deuda que deberá
liquidarse en el circuito de reembolso, sin duplicar el pago del proveedor.

## Corte ejecutado — Acción correctiva y aprendizaje recurrente

Las desviaciones confirmadas de un mismo plan de mantenimiento pueden agruparse
en un expediente CAPA con causa raíz, responsable, vencimiento y línea base
congelada. Cada expediente separa acciones correctivas de preventivas, exige
evidencia para completarlas y conserva un histórico inmutable de activación,
ejecución, verificación, cierre o reapertura.

La verificación espera el número configurado de ciclos posteriores comparables.
Contrasta la tasa normalizada de desviaciones y el exceso medio sobre tolerancia
antes y después, mientras muestra por separado el cambio de carga planificada
por ciclo. Así, una reducción de actividad no se interpreta como mejora. La
decisión humana puede confirmar o contradecir la recomendación calculada, pero
debe dejar nota y queda vinculada a la instantánea empleada.

El plan puede preparar propuestas para plantilla de trabajo, stock preventivo,
alcance de mantenimiento o renovación. Estas propuestas son artefactos de
análisis: no modifican configuración, no reservan material, no alteran contratos
y no crean oportunidades por sí mismas.

## Corte ejecutado — Decisiones de mejora transversales

Las propuestas CAPA llegan a una bandeja común que filtra en servidor el ámbito
de cada persona: Operaciones gobierna plantillas y alcance recurrente, Suministro
revisa stock preventivo y CRM decide renovaciones. Un perfil no recibe títulos,
motivos, destinos ni históricos pertenecientes a otra área. La bandeja se integra
en la navegación autorizada y en el centro de acciones sin abrir el resto del
módulo de calidad a roles que no deben consultarlo.

Cada propuesta congela la referencia, versión, contenido y huella del destino en
el momento de prepararse. Antes de aprobar se vuelve a leer la configuración
vigente; cualquier cambio de plantilla, plan, materiales u oportunidad bloquea
la aprobación. El área puede devolverla, revisar el cambio propuesto y reenviarla
sobre una nueva instantánea, conservando contador, decisiones y eventos CAPA.

Aprobar, rechazar, devolver y reenviar exige una nota y registra persona y fecha.
La aprobación no modifica plantillas, existencias, contratos ni oportunidades:
solo declara que el cambio está autorizado para pasar a un circuito de aplicación
posterior y controlado.

## Corte ejecutado — Aplicación controlada de mejoras

Una propuesta aprobada requiere una segunda confirmación sobre una vista previa
del destino y de la versión vigente. El sistema vuelve a comprobar su huella bajo
bloqueo y rechaza la ejecución si plantilla, plan, materiales u oportunidad han
cambiado desde la aprobación. Cada intento conserva entrada, persona, resultado o
error; un reintento posterior a un éxito devuelve el mismo resultado sin repetir
el efecto.

Los adaptadores limitan expresamente cada aplicación: Operaciones puede añadir un
control obligatorio a la plantilla o incorporar texto al alcance mediante una
nueva versión del plan; Suministro puede aprobar un objetivo de reposición para
un producto preventivo con carencia vigente; CRM puede preparar la oportunidad de
renovación mediante el flujo existente. No se crean pedidos, reservas ni mensajes
al cliente, y la ficha CAPA conserva destino anterior, destino resultante y autor.

La bandeja distingue decisiones pendientes, propuestas listas para aplicar y
aplicaciones completadas. También alimenta el centro de acciones y mantiene el
aislamiento por área tanto al consultar como al ejecutar.

## Corte ejecutado — Seguimiento de implantación de mejoras

Cada mejora aplicada identifica automáticamente los primeros ciclos, órdenes,
objetivos de reposición u oportunidades que consumen su versión exacta. La
bandeja distingue una mejora todavía no utilizada, una implantación cuyo destino
ha desaparecido o perdido el cambio, una adopción aún bajo observación, un uso
sin eficacia suficiente y un resultado eficaz frente a la línea base CAPA.

Las tasas observadas solo utilizan ciclos comparables completados y desviaciones
confirmadas o resueltas de las mismas categorías que originaron el expediente.
Se muestran adopción, ciclos requeridos, consumidores y resultado sin exponer
costes internos. El histórico no se recalifica cuando aparece una versión
posterior: una segunda decisión autorizada enlaza el sucesor aplicado, conserva
los consumidores de la versión anterior y transfiere el seguimiento activo sin
revertir ni reescribir trabajos terminados.

## Corte ejecutado — Primer escenario compartido

El Horizonte 3 comienza con una fotografía inmutable de la cartera comercial
seleccionada. Administración puede congelar hasta cincuenta oportunidades abiertas
en un horizonte definido; cada versión conserva autor, huella, datos confirmados de
oportunidad y propuesta, composición conocida y las hipótesis explícitas de horas,
coste material cuando todavía no existe propuesta y plazo de cobro.

La comparación calcula valor confirmado y ponderado, demanda de capacidad,
materiales esperados y entradas y salidas mensuales de caja. Los cambios posteriores
en las oportunidades no reescriben escenarios ya congelados. El proceso registra un
evento de seguridad y no crea órdenes, reservas, objetivos de reposición, compras,
previsiones contables, pagos ni comunicaciones al cliente.

## Corte ejecutado — Comparación de escenarios y referencias operativas

Cada escenario se clasifica como base, riesgo o alternativa. Los dos últimos exigen
un escenario base congelado y conservan diferencias de cartera, ingreso ponderado,
coste material, demanda de capacidad, sobrecarga y faltas de stock. No se comparan
consultas vivas: los deltas quedan almacenados con la misma huella del escenario.

La fotografía operativa captura fecha, periodo y capacidad disponible, planificada y
remanente, junto con existencias, reservas y stock libre de cada producto implicado.
La interfaz muestra tanto la referencia como sus diferencias y mantiene las
hipótesis separadas. Las claves foráneas están indexadas y la captura se realiza
antes de una transacción de escritura mínima. Ningún escenario crea o altera
órdenes, reservas, movimientos, compras, pagos ni comunicaciones.

## Corte ejecutado — Aprobación gobernada de escenarios

Los escenarios nuevos fijan una vigencia de 24 horas para su fotografía de capacidad
y stock. La aprobación administrativa bloquea el registro durante la decisión,
compara la huella mostrada por la interfaz con la persistida y recalcula la huella de
todo el contenido congelado. Una referencia caducada, una pantalla obsoleta, una
alteración del contenido o una aprobación concurrente detienen el proceso.

La decisión conserva aprobador, fecha, nota y huella aprobada, y registra un evento
de seguridad. Los escenarios anteriores a este control deben volver a congelarse.
La aprobación no crea órdenes, reservas, movimientos, compras, pagos, previsiones ni
comunicaciones; solo identifica de forma auditable el escenario elegido.

## Corte ejecutado — Solicitudes preliminares por área

Un escenario aprobado y todavía vigente puede generar una sola vez cuatro
solicitudes independientes: operaciones, almacén, compras y finanzas. Cada una copia
únicamente su carga de trabajo, materiales, faltas o caja, conserva la huella
aprobada y añade una huella propia del contenido. Todas nacen como borrador y no
consultan después datos vivos para reescribir su fotografía.

La bandeja filtra las solicitudes según los permisos reales de cada usuario. La
confirmación exige una nota, compara la huella mostrada, recalcula la integridad,
bloquea decisiones concurrentes y registra responsable, fecha y evento de
seguridad. Ni la generación ni la confirmación crean agendas, órdenes, reservas,
compras, pagos o previsiones.

## Corte ejecutado — Previsualización y segunda autorización

Cada solicitud confirmada puede preparar y renovar una previsualización contra el
estado vivo: operaciones recalcula capacidad, almacén existencias y reservas,
compras proveedores activos y finanzas periodos contables. La fotografía conserva
conflictos bloqueantes, huella propia, autor, fecha y una clave UUID de idempotencia.

Antes de la segunda autorización se recalculan los datos. Cualquier cambio obliga a
renovar la previsualización; tampoco se admiten contenido alterado, pestañas
obsoletas, conflictos pendientes ni que el mismo usuario que confirmó conceda la
segunda decisión. La preparación y autorización registran eventos de seguridad y
siguen sin crear ningún recurso real.

## Corte ejecutado — Ejecución final idempotente por área

La ejecución consume atómicamente la clave autorizada y vuelve a comprobar huella,
escenario, solicitud, previsualización y datos vivos. Una solicitud solo puede
ejecutarse una vez. Operaciones crea tareas de agenda vinculadas a cada oportunidad;
almacén crea reservas únicamente con instalación, almacén y disponibilidad válidos.

Compras y finanzas conservan borradores trazables dentro del resultado de ejecución,
sin emitir pedidos ni crear previsiones contables nativas. Cada resultado guarda
responsable, fecha, huella y los identificadores creados, y emite un evento de
seguridad. Los escenarios nuevos conservan además la asignación de materiales por
oportunidad e instalación para que las reservas no pierdan su destino.

## Corte ejecutado — Promoción nativa y seguimiento del resultado

Los borradores ejecutados de compras y finanzas requieren una promoción explícita
posterior. La operación vuelve a comprobar la huella de ejecución y es idempotente:
compras agrupa las faltas por proveedor recomendado y crea solicitudes de oferta en
borrador; finanzas genera cobros y pagos materiales planificados por mes. Ninguna
promoción envía solicitudes, convierte pedidos, aprueba pagos ni liquida previsiones;
cada documento entra en el circuito nativo de su área para continuar la revisión.

Tareas, reservas, solicitudes de oferta y previsiones conservan una clave foránea
indexada hacia la solicitud de planificación. La bandeja consulta sus estados vivos y
muestra completadas, bloqueadas, vencidas o sin asignar, reservas activas, consumidas,
liberadas o caducadas, y el importe y estado actual de los documentos promovidos. Así,
la evolución operativa no reescribe el escenario aprobado y un reintento no duplica
recursos.

## Corte ejecutado — Navegación, excepciones y resultado frente al plan

Cada solicitud ejecutada enlaza ahora con una vista nativa filtrada por su propia
procedencia. Operaciones muestra exclusivamente las tareas generadas, almacén abre
la pestaña de reservas incluyendo su ciclo completo, compras aísla sus solicitudes
de oferta y finanzas desplaza la vista a sus previsiones. Los cuatro módulos indican
el filtro activo, lo conservan al refinar la vista cuando corresponde y permiten
volver al conjunto general.

La bandeja destaca tareas sin asignar o vencidas y reservas activas ya caducadas.
También compara el resultado vivo con el aprobado mediante magnitudes equivalentes:
tareas creadas y terminadas, unidades reservadas y consumidas, unidades e importe
solicitados, y cobros y pagos materiales previstos. Los cálculos se obtienen de los
recursos vinculados y no modifican la huella ni la fotografía del escenario.

## Corte ejecutado — Resolución gobernada de excepciones

Las solicitudes de operaciones permiten asignar en bloque únicamente sus tareas
abiertas y todavía sin responsable. La decisión exige responsable, fecha objetivo y
nota; excluye trabajos ajenos, completados o cancelados y queda registrada como
evento de seguridad. Los técnicos pueden consultar y trabajar sus tareas, pero no
gobernar la asignación global del escenario.

Las solicitudes de almacén permiten renovar o liberar en bloque exclusivamente sus
reservas activas ya caducadas. La renovación exige una nueva fecha futura y la
liberación queda limitada a la misma procedencia. Ambas operaciones bloquean solo la
solicitud y las filas afectadas durante una transacción corta, rechazan reintentos sin
excepciones pendientes y registran actor, nota e identificadores afectados.

## Corte ejecutado — Revisiones y cierre formal del escenario

Los escenarios aprobados disponen de hitos de revisión correlativos e inmutables.
Cada revisión conserva actor, fecha, explicación, resultado actual por área,
recursos vinculados, excepciones pendientes y una huella verificable, sin modificar
la fotografía aprobada ni el estado de los recursos nativos.

El cierre exige una revisión vigente, la ejecución completa de las solicitudes de
área y la promoción de los borradores de compras y finanzas. Una confirmación
explícita permite reconocer las excepciones que aún permanezcan abiertas. El cierre
conserva responsable, fecha, nota, fotografía final y huella propia, y bloquea nuevas
revisiones sin cancelar ni reescribir tareas, reservas, documentos o previsiones ya
creados. Las operaciones usan bloqueos breves, claves foráneas indexadas y
restricciones únicas para evitar secuencias duplicadas y carreras de cierre.

## Corte ejecutado — Aprendizaje desde escenarios cerrados

Cada escenario cerrado transforma su fotografía final inmutable en una lectura
plan-real por operaciones, inventario, compras y finanzas. Las magnitudes conservan
valor planificado, observado, desviación absoluta y porcentual, unidad y severidad;
el resumen distingue métricas alineadas, en observación y significativamente
desviadas.

Las áreas con desviaciones reciben una recomendación explicada para revisar
capacidad, finalización, materiales, precios, cobros o pagos en el siguiente
escenario. La lectura referencia la huella del cierre, no hace consultas vivas y
declara expresamente que nunca aplica cambios automáticos sobre supuestos o datos
maestros.

Este corte añade también la primera instrumentación transversal de rendimiento.
Las respuestas web publican tiempos de aplicación y SQL en `Server-Timing`; las que
superan los presupuestos configurables registran únicamente ruta, método, estado,
duración, tiempo de base de datos, tamaño y correlación. Así se podrá priorizar con
datos reales sin guardar payloads ni información del cliente.

## Corte ejecutado — Carga progresiva del panel

El panel inicial ya no consulta ni serializa el inventario completo de instalaciones
para construir el mapa, ni descarga automáticamente su motor cartográfico de cerca
de 1 MB. Las métricas y la agenda aparecen primero; una acción explícita obtiene los
datos mediante un endpoint autorizado y carga el módulo visual en ese momento. La
intención por teclado o puntero precarga únicamente el código para reducir la espera
sin anticipar datos sensibles.

El payload cartográfico se comparte durante 30 segundos para absorber aperturas y
refrescos próximos. El sondeo periódico del resumen continúa siendo ligero y el mapa
solo se actualiza después de que la persona lo haya abierto. La interfaz conserva
estados bilingües de carga, error y reintento, navegación por teclado y una altura
adaptada a móvil.

## Corte ejecutado — Calibración versionada entre escenarios

Los cierres inmutables ya pueden analizarse de forma agregada por línea de negocio,
área y métrica. El sistema exige al menos tres escenarios monorrama comparables,
una desviación mínima del 10 % y una dirección coincidente en el 75 % de la muestra;
los escenarios mixtos, las métricas sin base porcentual y los patrones insuficientes
no generan propuestas.

Cada patrón válido crea una propuesta persistente e idempotente con versión, tamaño
de muestra, consistencia, desviación media, totales plan-real y huellas de todos los
cierres de origen. Una nueva evidencia produce una nueva versión sin reescribir las
anteriores. Administración puede aceptarla o descartarla con una nota obligatoria;
la decisión, el responsable y la evidencia quedan auditados. Incluso aceptada, la
propuesta nunca modifica supuestos, recursos ni datos maestros automáticamente.

## Corte ejecutado — Referencias de calibración aplicadas por una persona

Aceptar una propuesta exige ahora fijar un valor de referencia válido para el
supuesto relacionado: horas por oportunidad, porcentaje de material sin propuesta
confirmada o días de cobro. La aceptación sigue sin cambiar ningún escenario. En el
formulario de uno nuevo, Administración ve el valor actual, la referencia y su
diferencia, y debe elegir expresamente «usar referencia».

La referencia solo puede utilizarse si toda la cartera seleccionada pertenece a su
misma línea de negocio. Cambiar las oportunidades o editar manualmente el supuesto
la deselecciona. El servidor vuelve a verificar estado aceptado, rama y coincidencia
exacta del valor; al congelar, incorpora a la fotografía la propuesta y versión, la
huella de evidencia, el supuesto, el valor anterior y el aplicado. Así el efecto se
podrá evaluar después sin alterar ni perder el origen de la decisión.

## Corte ejecutado — Evaluación del efecto de las calibraciones

Los escenarios cerrados que aplicaron una referencia pueden compararse ahora con el
patrón inmutable que la originó. El sistema exige que propuesta, huella, área,
métrica y unidad sigan coincidiendo; calcula desviación original, desviación
observada y mejora absoluta en puntos porcentuales, y conserva los valores plan-real
y la huella del cierre dentro de una evaluación propia.

Cada horizonte genera como máximo una evaluación idempotente y cada propuesta
mantiene su secuencia versionada. Una reducción clara recomienda conservar, un
empeoramiento claro retirar y la zona intermedia revisar. Administración decide
entre esas tres opciones con nota obligatoria. La recomendación y la decisión quedan
auditadas, pero ninguna modifica la propuesta aceptada, su valor ni el escenario ya
cerrado.

## Corte ejecutado — Core Web Vitals propios y respetuosos con la privacidad

La plataforma puede medir LCP, INP y CLS reales por pantalla Inertia y clase de
dispositivo. La captura se activa por muestreo configurable, respeta Do Not Track y
carga la librería de medición de forma diferida. Solo conserva el nombre técnico de
la pantalla, métrica, valor, variación, dispositivo, tipo de navegación, despliegue
y fecha; no almacena URL, parámetros, usuario ni dirección IP. El servidor calcula
la clasificación contra los umbrales estándar, valida rangos y limita la ingestión.

Las muestras caducan automáticamente a los 90 días. El comando
`performance:web-vitals-report` resume por pantalla, métrica y dispositivo los
percentiles p50, p75 y p95 y el porcentaje saludable, con ventana y muestra mínima
configurables. La siguiente optimización se elegirá cuando producción aporte una
muestra suficiente, evitando conclusiones basadas en visitas aisladas.

## Corte ejecutado — Gobierno agregado de versiones de calibración

Las calibraciones aceptadas agregan ahora sus evaluaciones humanas decididas en
revisiones inmutables y versionadas. Cada revisión exige al menos tres resultados,
conserva sus huellas y decisiones, calcula la distribución entre mantener, revisar
y retirar, y solo recomienda una dirección cuando alcanza un 75 % de consistencia;
los patrones mixtos se declaran como evidencia insuficiente.

Administración decide expresamente si mantiene activa la referencia, la sustituye
por una versión aceptada más reciente de la misma serie o la bloquea por evidencia
insuficiente. La sustitución marca las versiones anteriores como no utilizables en
escenarios nuevos y conserva el vínculo con la sucesora. Ninguna recomendación se
aplica sola ni modifica escenarios congelados o cerrados, cuyos valores, versiones
y huellas permanecen intactos.

## Corte ejecutado — Formularios base y naturaleza del cliente

Clientes e instalaciones comparten ahora un armazón de formulario reutilizable:
secciones con título y ayuda, resumen accesible de validación, espaciado coherente,
estado de procesamiento y acciones persistentes que ocupan todo el ancho en móvil.
La nueva base reduce diferencias de interacción sin acoplar la lógica propia de
cada módulo.

El formulario de cliente reacciona al elegir particular, empresa, comunidad u
organismo público. Las entidades jurídicas muestran y exigen razón social e
identificación fiscal junto a la persona de contacto principal; un particular no
arrastra una razón social anterior. El servidor aplica las mismas reglas que la
interfaz y mantiene compatibilidad con las actualizaciones parciales antiguas. Los
textos y ayudas incorporados en cliente e instalación tienen versión completa en
español e inglés.

## Corte ejecutado — Propuestas y gastos sobre el sistema común

La edición de propuestas separa ahora contexto, aceptación y pago, partidas,
resumen comercial y trazabilidad de la revisión. Conserva las líneas de catálogo,
los componentes personalizados de hasta cinco niveles, el cálculo de totales y el
borrador previo al envío, pero presenta los errores de todo el documento en un
resumen común y mantiene la acción principal accesible en móvil.

El alta de gasto organiza documento y proveedor, desglose fiscal, retención y
totales, justificantes y notas. La acción de registro permanece visible durante el
desplazamiento y los campos fiscales conservan sus errores individuales. Los dos
flujos, incluidos estados, ayudas y controles complejos de componentes, responden
ahora al selector temporal de español o inglés.

## Corte ejecutado — Identidad fiscal, representantes y contactos

La ficha del cliente distingue ahora identidad operativa e identidad de
facturación sin obligar a duplicar datos: los campos fiscales vacíos heredan los
datos generales. También registra plazo de pago, dirección fiscal independiente
y un contacto de facturación que queda congelado junto a cada nueva propuesta,
documento de venta o factura recurrente.

Los contactos pueden asumir varias responsabilidades —representación legal,
facturación, comercial, técnica o administración de fincas—, identificarse como
firmantes autorizados y editarse desde la propia ficha. El servidor exige correo
para facturación y documento más representación legal para un firmante. Siempre
se conserva exactamente un contacto principal mientras existan contactos, incluso
al eliminar el vigente, y las fusiones de duplicados preservan los nuevos datos.

## Corte ejecutado — Plazos de pago comerciales

El plazo definido en la ficha del cliente deja de ser meramente informativo. Una
propuesta nueva lo utiliza para el vencimiento de su anticipo; cambiar de cliente
actualiza la sugerencia y sigue permitiendo un ajuste explícito. Las facturas
directas calculan su vencimiento desde la fecha de emisión y recalculan la
sugerencia al cambiar cliente o fecha.

Las facturas creadas desde una propuesta aceptada toman el plazo de la instantánea
fiscal de la propuesta, no el valor actual del cliente. Así, un cambio contractual
posterior no altera las condiciones de una oferta ya emitida. El servidor aplica
los mismos valores aunque un cliente API omita el vencimiento y conserva 30 días
como respaldo para registros históricos sin plazo.

## Próximo corte recomendado

### Corrección transversal — pantallas por área y entorno local (12/09/2026)

Se incorpora la petición de separar las pantallas interiores, conservando el
sidebar actual y el programa fiscal. Primer corte local: Atención al cliente,
Mantenimiento, Activos y Contratos y servicios tienen componentes de página y
breadcrumbs propios. Calidad del servicio elimina la dependencia visual de
posventa. Se retira la barra transversal que agrupaba las cinco áreas.

Los formularios y tipos compartidos se reutilizan sin duplicar entidades:
mantenimiento prioriza visitas/materiales y contratos muestra vencimientos,
cuotas y renovaciones; los indicadores ya se solicitan por contexto. Pendiente
ampliar esta separación al resto de áreas, separar los formularios largos por
responsabilidad y validar los flujos con datos y a tamaños móviles estrechos.

PostgreSQL local responde desde Laravel y el contenedor, con volumen persistente.
Se corrige `APP_URL` al puerto local 8000. La documentación operativa está en
[PostgreSQL local](postgresql-local.md), sin contraseñas versionadas.
No hay publicación a producción en este corte ni cambios al calendario fiscal.

Validación: 535 pruebas / 7.107 aserciones, TypeScript, catálogo bilingüe y build
correctos. Revisión visual en la sesión local de Safari de las áreas separadas
con los datos disponibles (sin registros de planes/activos); no sustituye el
ensayo pendiente con registros reales y pantallas móviles. Las guías React y
PostgreSQL orientaron la reutilización de componentes y la comprobación del
entorno sin recrear ni borrar la base.

### Siguiente corte fiscal

**FIN-01 — Integridad de facturación**, conforme a la prioridad fiscal acordada
el 12/09/2026: reproducir y cubrir las emisiones concurrentes, congelar el emisor
fiscal al emitir y utilizar la identidad histórica del proveedor en los libros.
Tres incrementos implementados: revalidación bajo bloqueo al emitir, editar y
borrar; snapshot del emisor en emisión directa/rectificativa y anticipo; identidad
histórica del proveedor en los libros. Las regresiones cubren peticiones obsoletas
y la denegación de mutaciones al perfil de consulta financiera. Pendiente:
pruebas concurrentes con conexiones PostgreSQL independientes. Emitir y preparar
rectificativas ya tienen permisos propios con migración compatible de perfiles
y excepciones (13/09/2026); quedan consulta, cobros, borradores y revisión del
circuito automático de anticipos. No activar todavía remisiones a AEAT ni cambiar documentos
emitidos históricos.

Se conserva a continuación del programa fiscal el corte anterior: extender la
trazabilidad de órdenes de Ingeniería a reprogramaciones/cancelaciones y a la
sustitución explícita de órdenes canceladas. Mantener las mediciones en
producción con `Server-Timing` y percentiles p75, aplicadas ahora también a
facturación, libros y conciliación.

## Corte ejecutado — Favoritos y accesos recientes personales

El sidebar permite añadir y quitar la sección actual de favoritos y recuperar las
cinco últimas secciones visitadas. La selección se guarda por usuario en servidor
para conservarla entre sesiones y dispositivos, con presentación común en móvil
y escritorio y etiquetas en español e inglés.

Solo se aceptan destinos presentes en la navegación autorizada. Los accesos que
pierden autorización se eliminan al volver a cargar el área privada, y los datos
brutos no se exponen en el objeto de usuario. Las precargas no registran visitas;
las recargas de la misma sección no generan escrituras. La modificación de
favoritos es idempotente y las actualizaciones concurrentes se serializan.

La conexión revisable entre Ingeniería y Planificación se completa en el corte siguiente.

## Corte ejecutado — Solicitud técnica de planificación

Un expediente aprobado y vinculado a un proyecto puede solicitar planificación
con una nota obligatoria. Operaciones recibe su alcance, solución, riesgos y
normativa en la bandeja de solicitudes, y acepta o rechaza con justificación.
Ingeniería muestra la decisión, los responsables y sus fechas en el mismo expediente.

El servidor comprueba permisos, versión e integridad del contenido aprobado al
solicitar y revisar, bloquea solicitudes duplicadas y decisiones repetidas, y
registra cada acción en el historial. La aceptación no programa recursos ni
genera órdenes, compras o reservas. Las solicitudes rechazadas conservan su
decisión final; la reapertura con revisiones será un incremento explícito.

La interfaz bilingüe reutiliza un componente adaptable entre ambas áreas.
El siguiente corte incorpora fecha, responsable y horas sobre las solicitudes
aceptadas, manteniendo el seguimiento de rendimiento y el resto del roadmap.

## Corte ejecutado — Propuestas de programación técnica

Operaciones propone fecha, responsable y horas estimadas sobre una solicitud
técnica aceptada. La propuesta se somete a aprobación o rechazo con nota; cada
alternativa posterior a un rechazo crea un registro nuevo y conserva las
decisiones anteriores. Ingeniería puede consultar este historial en su expediente.

El servidor controla permisos, versión técnica, propuesta abierta e integridad
de los datos antes de aprobar; rechaza fechas pasadas y esfuerzos fuera del
intervalo de 0,25 a 24 horas en incrementos de 15 minutos. Las decisiones se
registran con autor y fecha y se reflejan en el historial del expediente.

La fecha aprobada representa una intención de programación: todavía no bloquea
agenda. El siguiente corte comprueba ausencias y solapes antes de crear una orden
revisable. La interfaz comparte formularios
adaptables y traducción completa entre Ingeniería y Planificación.

## Corte ejecutado — Disponibilidad por franja horaria

Una propuesta aprobada permite comprobar una hora de inicio usando sus horas
estimadas. Se contrastan disponibilidad del perfil de servicio, capacidad diaria,
órdenes existentes, ausencias y vigencia laboral cuando existe ficha de empleo.
La carga incluye los tramos de órdenes que comienzan la jornada anterior.
Los horarios incompletos y la falta de capacidad configurada bloquean el resultado.

Las ausencias aprobadas bloquean y las pendientes avisan, sin exponer sus motivos.
La consulta valida permisos, versión y huella de la propuesta, no reserva recursos
y presenta hora de comprobación y zona horaria. Cambiar la hora limpia el resultado.
La creación de la orden repite la comprobación dentro de su transacción;
un resultado favorable por sí solo no constituye una reserva ni autorización.

## Corte ejecutado — Orden operativa desde Ingeniería

Una propuesta aprobada con disponibilidad favorable permite crear explícitamente
una orden planificada. La transacción bloquea propuesta, responsable y referencias
laborales, revalida agenda y ausencias y aplica habilidades, zona y controles
financieros mediante el circuito nativo de órdenes. Las ausencias pendientes
deben resolverse antes de crear trabajo, aunque la consulta previa solo avise.

La orden conserva el alcance técnico, checklist y condiciones de su plantilla;
actualiza la planificación del proyecto, genera su actividad y aplica las reservas
y notificaciones habituales. La pantalla informa de estos efectos antes de crearla.
La propuesta guarda orden, actor, fecha y hora inicial, y el expediente registra
el evento. Los reintentos devuelven la misma orden y una hora distinta se rechaza.
Una cancelación posterior no permite recrearla implícitamente.

Se completa así el recorrido de aprobación técnica, solicitud, propuesta,
disponibilidad y creación operativa. El siguiente incremento enlazará también
reprogramaciones y cancelaciones con el expediente de origen.

## Corte ejecutado — Expediente técnico gobernado de Ingeniería

Ingeniería deja de depender de notas libres dentro de la instalación. Cada
estudio, cálculo, diseño o informe técnico dispone de código ENG, línea de
negocio, alcance, condiciones del emplazamiento, cálculos, solución propuesta,
riesgos, normativa y conclusiones. Puede vincularse a una oportunidad, a un
proyecto o a ambos, y el servidor impide asociar una oportunidad a un proyecto
distinto.

El ciclo separa borrador, revisión, aprobación y entrega a ejecución. Cada cambio
del borrador crea una versión inmutable con autor, motivo y huella SHA-256; la
aprobación y la entrega comprueban la versión y huella abiertas para evitar
decisiones sobre contenido obsoleto. La entrega exige un proyecto y solo registra
el hito gobernado: no cambia el estado de la instalación ni crea órdenes de
trabajo, compras o reservas.

La ficha muestra el contenido técnico, versiones y trazabilidad completa de
eventos y responsables. El formulario usa el sistema visual común, los diálogos
se adaptan a móvil y las fichas largas aplican renderizado diferido. Los perfiles
con consulta de instalaciones pueden leer ENG; solo quienes gestionan
instalaciones pueden editar o decidir. Los expedientes se incorporan también a
la búsqueda global y sus resultados enlazan directamente a la ficha resaltada.
Todo el flujo está cubierto en español e inglés.

## Corte ejecutado — Dominios de servicio y carga contextual

La antigua pantalla única de posventa se divide en cuatro accesos estables sin
duplicar registros ni reglas: Atención al cliente abre tickets y SLA;
Mantenimiento abre planes preventivos y correctivos con capacidad; Activos abre
el parque instalado y sus garantías; Contratos y Servicios abre cobertura,
renovaciones, facturación recurrente y economía del servicio. AST, MNT y CTR se
incorporan así al mismo nivel que el resto de áreas objetivo.

Cada URL solicita únicamente su contexto. La entrada de tickets ya no serializa
planes, garantías, previsión de capacidad ni economía; Activos tampoco carga el
histórico contractual, y los cálculos de capacidad y rentabilidad se ejecutan
solo en Mantenimiento y Contratos respectivamente. Los formularios y acciones
siguen utilizando el mismo ciclo de vida gobernado, por lo que no aparecen copias
divergentes de un contrato o plan.

Activos presenta además un inventario responsive de los equipos instalados con
estado, modelo, serie, intervenciones, último servicio y garantía, enlazado con la
ficha de instalación. Las garantías serializadas abandonan la tabla rígida y se
editan mediante fichas adaptables. Las nuevas rutas heredan el permiso operativo,
se prueban también por acceso directo y conservan traducción completa en español
e inglés. Ingeniería no se publica todavía: sus notas técnicas actuales no
constituyen el expediente versionado y auditable que exige esa área.

## Corte ejecutado — Primera migración del sidebar a las 20 áreas

La navegación deja de concentrar clientes, oportunidades, propuestas,
instalaciones, catálogo y compras en tres bloques genéricos. Cada flujo existente
se presenta ahora dentro de su área funcional y con su código estable: PTY, CRM,
SAL, PRJ, PLN, OPS, PUR, INV, FIN, ACC, HRM, DOC, BI, QMS, CS y SYS. Los grupos
vacíos se eliminan después de aplicar permisos, por lo que ningún perfil descubre
un área o una URL que no pueda visitar.

Proveedores dispone de un acceso semántico propio dentro de Personas y Empresas,
aunque conserva el formulario y controlador común del catálogo para evitar
duplicación. Productos y servicios permanece en Inventario. Este patrón permite
migrar progresivamente rutas antiguas sin romper marcadores ni enlaces internos.
Los códigos se transportan desde el servidor hasta el sidebar, se muestran en la
jerarquía expandida y también contextualizan los tooltips del modo compacto.

Las pruebas cubren tanto la composición exacta de las áreas según permisos como
la denegación por URL directa y las dos entradas semánticas del catálogo. La
traducción incorpora todos los títulos nuevos para mantener íntegramente español
e inglés durante la transición.

## Corte ejecutado — Productos y documentos de compra unificados

El maestro de productos y servicios separa identidad, precios y planificación,
ramas de negocio, composición reutilizable e inventario. Los errores de campos y
componentes aparecen en un resumen común, la acción de guardado permanece
accesible y el diálogo se adapta a la altura y anchura real del dispositivo.

El alta de solicitudes de oferta y pedidos comparte el mismo patrón con bloques
de cabecera, líneas y notas. Las líneas abandonan la tabla rígida de 60 rem y se
editan como fichas sin duplicar campos entre móvil y escritorio; muestran el total
calculado, permiten añadir o retirar partidas y mantienen visibles todos sus
errores. El total estimado y la cantidad de líneas acompañan a la acción final.

## Corte ejecutado — Formulario y dirección de proveedores

El alta y la edición del proveedor ya usan el mismo sistema visual que clientes,
instalaciones, propuestas y gastos: secciones de identidad, dirección y pago,
resumen accesible de errores y acción principal persistente. País, provincia,
municipio, localidad y código postal reutilizan el catálogo geográfico común y
reconstruyen correctamente sus listas al volver a editar.

El selector mantiene el código ISO que exige el maestro de proveedores sin
mostrarlo como una etiqueta técnica, y la localidad se incorpora tanto a la ficha
como a la instantánea histórica de compras. En móvil, el listado deja de depender
de una tabla ancha y presenta fichas completas con las mismas acciones autorizadas.

## Corte ejecutado — Contactos e identidad histórica de proveedores

La ficha de inteligencia de proveedor admite múltiples contactos con
responsabilidades explícitas de compras, facturación, logística, calidad,
soporte técnico o representación legal. Puede señalarse un contacto principal y
un firmante autorizado; el servidor valida sus datos y promociona otro contacto
si se elimina el principal.

Cada solicitud de oferta, pedido, factura o rectificativa de compra conserva una
instantánea de razón social, NIF, dirección, condiciones de pago, cuentas
bancarias y contactos relevantes. Los documentos derivados heredan la instantánea
de su origen, y tanto la ficha como el PDF utilizan esa identidad histórica aunque
la ficha maestra del proveedor cambie posteriormente.

## Corrección transversal — idioma temporal de la plataforma

La cabecera privada permite seleccionar Español o English sin modificar el
perfil permanente del usuario. La elección se valida en servidor, permanece
solo en la sesión activa y actualiza el idioma de Laravel, los mensajes
traducibles, los metadatos de accesibilidad y las propiedades compartidas con
la interfaz. Cuando falte una cadena se conserva el texto de respaldo, de modo
que el selector puede convivir con la traducción progresiva de cada sección sin
mostrar claves técnicas ni bloquear la navegación.

### Corte completado — circuito comercial bilingüe

Propuestas, documentos de venta y el flujo operativo de pedidos, albaranes,
facturas y faltas de stock disponen ya de terminología coherente en español e
inglés. La localización incluye títulos de página, campos y ayudas de formularios,
estados, acciones, mensajes vacíos y textos dinámicos con cantidades o referencias.
La interfaz utiliza **propuesta** para la oferta comercial, **pedido** para el
documento de venta previo al albarán y **factura rectificativa** para los abonos,
evitando traducciones literales incompatibles con el uso administrativo español.

### UI-HOME — Inicio financiero, 06/10/2026

Referencia: «ChatGPT Image 6 Oct 2026, 06_54_00.png». Inicio financiero por
permiso `view-finance`, sidebar contable común, cabecera con ejercicio, tarjetas,
gráfico mensual, estado, saldos, accesos, últimos asientos/documentos, conciliación
y actividad contable. El mapa y la agenda permanecen en «Resumen operativo»;
los perfiles sin acceso financiero mantienen su inicio operativo.

Contratos aditivos en `FinancialOverview` y resumen de solo lectura en
`FinancialDashboardSummary`. Ingresos/gastos/resultados proceden de líneas
contabilizadas, excluyendo cierre; comparación con el mismo periodo anterior,
sin porcentaje si no existe base. Meses futuros se muestran sin valores. Saldos
son movimientos contables del ejercicio, incluido asiento de apertura cuando
exista: 57, 430, 400/410 y 472/477/4700/4750; no sustituyen extractos bancarios.
La fecha es real, el porcentaje indica avance del calendario y no porcentaje de
trabajo terminado. Documentos y accesos respetan permisos de sus fuentes.

| ID | Capacidad y estado | Dependencias y criterio de aceptación |
| --- | --- | --- |
| UI-HOME-01 | IVA a ingresar: contrato nullable y tarjeta preparada; pendiente | Conectar cálculo fiscal autorizado del periodo/modelo 303 con periodo y estado declarativo explícitos. No equiparar el saldo contable de IVA con cuota a ingresar; contrastar rectificaciones y compensaciones |
| UI-HOME-02 | Cola de documentos por procesar: contador nullable; pendiente | Definir estados de recepción, extracción, validación y contabilización, permisos y fuentes. Contador real sin duplicados; distinguir indisponible de cero |
| UI-HOME-03 | Tareas y vencimientos: conciliación bancaria real implantada; resto pendiente | Agregar revisión de facturas, modelos tributarios, cierre mensual y provisiones desde fuentes autorizadas. Contrato de tarea con enlace, cantidad y fecha nullable preparado; vencimientos reales y acciones persistentes antes de permitir completar tareas |
| UI-HOME-04 | Actividad reciente: contabilización real implantada; agregado pendiente | Incorporar facturas, cobros/pagos e informes a partir de eventos auditados. Actor, fecha y destino con permisos de cada fuente; no exponer datos privados de auditoría |
| UI-HOME-05 | Documentos recientes: gastos, facturas de venta y compra autorizadas implantadas; otros pendientes | Incorporar nóminas, adjuntos/cola y estados de procesamiento definidos en UI-HOME-02. No llamar «Procesado» a un documento comercial emitido/borrador; ordenar fuentes con fechas e identidad estable |
| UI-HOME-06 | Búsqueda: buscador global existente conservado; alcance contable pendiente | Extender endpoint a cuentas, asientos y documentos con permisos y navegación a detalle. Mantener descripción de alcance actual hasta disponer de resultados financieros |
| UI-HOME-07 | Accesos rápidos: destinos existentes habilitados por permiso; libros oficiales/informes pendientes | Reutilizar índices pendientes UI-SIDEBAR-03. Nuevo asiento abre formulario sin contabilizar; entrada concreta enlaza al detalle. No duplicar etiquetas para destinos inexistentes |
| UI-HOME-08 | Ejercicio y empresa: ejercicio seleccionable; cambio de empresa pendiente | Cambiar año actualiza todo el resumen y conserva contexto; ejercicio no configurado señalado; multiempresa depende de UI-SIDEBAR-04. No mostrar roles inventados ni una empresa ficticia |
| UI-HOME-09 | Saldos: alcance contable explícito implantado; conciliación ampliada pendiente | Validar integridad de aperturas, cobertura de subcuentas/proveedores de inmovilizado y periodos cerrados; enlazar tesorería con extractos conciliados si se quiere saldo disponible. No considerar ausencia de apertura como saldo real de banco |
| UI-HOME-10 | Verificación e integración | Compilación, tipos, formato/lint y pruebas de cálculos, periodos, permisos, vacío e indisponible. Comparar referencia en escritorio/móvil autenticados y registrar publicación en develop separadamente de trabajo local |

Comprobación local: Safari autenticado muestra Inicio con el sidebar contable,
cuatro métricas y paneles completos en escritorio; se conserva el tema oscuro
seleccionado por el usuario. Comprobado responsive a 402 px; cabecera adaptada, tablas con desplazamiento interno. Pendiente comparación en tema claro.
Suite local: 743 pruebas, 738 correctas, 5 omitidas, 10.977 aserciones;
compilación, TypeScript, ESLint de archivos modificados, Pint y catálogo ES/EN.
Enlaces verificados en Safari: alta manual abre formulario y el enlace a un
asiento selecciona su detalle. No se ha enviado ningún formulario contable.
Los documentos de Gastos conservan su moneda original al mostrar importes;
no se presentan como euros ni se convierten con un cambio supuesto.

### UI-SIDEBAR-CANONICAL — Arquitectura definitiva, 06/10/2026

Sustituye la organización plana de UI-SIDEBAR: fuente canónica en
`WorkspaceNavigation::definition()`, filtrada con los gates existentes. Inicio
más nueve módulos y 30 secciones; escritorio, tablet y móvil consumen la misma
respuesta autorizada. Preferencias locales por usuario; la ruta activa abre su
módulo. Los informes, plantillas, herramientas auxiliares y favoritos conservan
sus rutas y pasan a navegación interna. No se han publicado estos cambios.

| Capacidad | Estado / dependencia / aceptación |
| --- | --- |
| Navegación canónica | Implantada: Comercial (CRM, Clientes, Presupuestos); Proyectos (Proyectos, Instalaciones, Postventa); Operaciones (Planificación, Órdenes de trabajo, Agenda); Almacén y compras (Productos, Inventario, Proveedores, Compras); Facturación (Facturas de clientes, Facturas de proveedores, Cobros y pagos); Contabilidad (nodo padre navegable a Vista general; subsecciones Asientos, Plan contable, Informes contables, Libros oficiales); Finanzas (Tesorería, Bancos y conciliación, Previsiones); Fiscal (Impuestos, Modelos, Periodos fiscales); Empresa (Personal, Documentos, Configuración) |
| Registro de proyectos | Preparado con acceso a expedientes técnicos; pendiente entidad de proyecto independiente, permisos y relación con instalaciones/expedientes; validar ciclo completo sin duplicación |
| Agenda | Preparada con enlace al resumen operativo existente; pendiente agenda independiente, calendario real y permisos de eventos |
| Asientos | Actualizado localmente el 23/10/2026: listado con filtros/búsqueda/orden/paginación backend y ficha completa; creación/edición de borradores y contabilización con decimales exactos. Plantillas/periódicos existentes conservados; importación pendiente. Véase UI-ACC-04/05/06/25. |
| Informes | Diario, Mayor, situación, resultados, sumas/saldos y terceros existentes; patrimonio neto y flujos de efectivo pendientes de fuentes contables, métodos de cálculo y contraste con ejercicios cerrados |
| Libros oficiales | Vista implantada localmente con cinco tarjetas y pestañas; consultas Diario/Balance y libros de IVA existentes. Generación oficial, versiones, descargas de artefactos y legalización pendientes; formatos e integridad requieren dominio propio. Libros de IVA no sustituyen libros mercantiles. Véase UI-ACC-16/17/18/19. |
| Facturación | Conserva documentos de ventas y gastos existentes; pendiente índice dedicado de facturas de clientes/proveedores y cobros/pagos con filtros, vínculos y estados reales |
| Periodos fiscales | Vista implantada localmente: ejercicios reales y periodos trimestrales únicamente con censo vigente que confirme 303 trimestral y ejercicio natural. Pendientes entidad/calendario por impuesto y cierre independiente; véase UI-FISC-15/16/17/18. |
| Documentos de empresa | Base de conocimiento conservada; pendiente índice documental corporativo, adjuntos, clasificación, búsqueda y permisos por documento |
| Empresa y ejercicio | Pie usa contexto real, arquitectura existente conservada; multiempresa y selector completo dependen de UI-SIDEBAR-04. No se ofrecen empresas ficticias |
| Validación | Rutas existentes preservadas; hubs rechazan secciones no autorizadas; comprobar navegación profunda, persistencia, escritorio y drawer tablet/móvil. Entrega local sin commit, push ni merge |

Validación local de este corte: 740 pruebas correctas, 5 omitidas, 11.367
aserciones; 11 aserciones frontend de navegación, TypeScript, ESLint dirigido,
Pint, catálogo ES/EN y build correctos. Safari autenticado verificó el árbol y
el despliegue de Contabilidad. Corrección de contraste en tema claro aplicada;
verificación visual final de esta corrección y del drawer móvil/tablet pendiente
por uso concurrente de Safari. Informe: `docs/sidebar-navigation-review.md`.

### UI-SHELL — Layout general aprobado, 06/10/2026

Consolidación del layout privado existente, sin alterar la arquitectura canónica
del sidebar. `AppShell`/`AppSidebarLayout` integran sidebar y área principal;
`AppSidebarHeader` es la topbar común. `PageShell` admite full, standard, focused
(y formularios) y master-detail; no existe max-width universal. `PageHeader`
recibe breadcrumbs, título, descripción, metadatos, acciones y navegación
secundaria. Las tabs internas consumen la navegación autorizada existente y
no duplican los módulos principales. Scroll de documento, sidebar fijo,
topbar sticky, tablas con viewport local y safe areas declaradas.

Migración: Inicio financiero y operativo; páginas contables (diario/asientos,
mayor, saldos, balances, resultados, mapeos); plan contable; plantillas/periódicos;
hubs de vista general, informes y libros oficiales; formulario de cliente en
modo focused. Las páginas privadas restantes heredan la topbar/shell y los
usuarios de PageShell/PageHeader reciben la API común. Portales, páginas públicas
y autenticación conservan sus layouts especiales.

| ID | Estado / dependencia / aceptación |
| --- | --- |
| UI-SHELL-01 | Implantado: topbar compacta, acciones de página, breadcrumbs discretos, tabs con overflow horizontal, modalidades de contenido y tokens limitados al shell. Mantener contrastes y probar acciones reales sin alterar sus permisos |
| UI-SHELL-02 | Búsqueda existente reutilizada: clientes, oportunidades, instalaciones/expedientes, órdenes, ventas, compras y proveedores por gates; ⌘/Ctrl+K, combobox, flechas, Enter y Escape, diálogo móvil. Pendiente añadir presupuestos, productos, asientos y documentos con fuentes/permisos reales; no crear índices ficticios. Una command palette de acciones/navegación es evolución pendiente, no backend implantado |
| UI-SHELL-03 | Selector de ejercicio trasladado al pie del sidebar, conservando ruta/filtros. Empresa real conservada; cambio de empresa depende del contexto multiempresa anterior. Idioma, favoritos y Arevia siguen disponibles en herramientas, sin barras permanentes duplicadas |
| UI-SHELL-04 | Asientos: acciones existentes y CSV filtrado integrados en PageHeader; nuevo asiento mantiene formulario/backend y requiere manageAccounting/ejercicio abierto; tabs de Todos/Borradores/Periódicos/Plantillas. Importación preparada como capacidad no disponible (UI-SIDEBAR-CANONICAL), sin botón funcional falso |
| UI-SHELL-05 | Drawer único por debajo de 1024 px; topbar móvil por debajo de 640 px; acción contable principal inferior y acciones secundarias en sheet. Tablas existentes conservan scroll horizontal; listas/cards móviles específicas se abordarán por módulo, sin reducir columnas a texto ilegible |
| UI-SHELL-06 | Verificado con sesión autenticada en navegador independiente: escritorio 1440×900, iPad 834×1112 y móvil 390×844; drawer, Escape, búsqueda, menús, acciones y ausencia de overflow global. Ejercicio conservado entre Asientos y Periódicos. Sin errores ni warnings de consola. Informe: docs/app-shell-review.md |

La validación visual pendiente del corte anterior UI-SIDEBAR queda resuelta en
UI-SHELL-06: contraste del sidebar y drawer comprobados en navegador independiente.

### UI-HOME — Inicio definitivo, 06/10/2026

Inicio reutiliza el shell aprobado y FinancialDashboardSummary existente. Se
implanta bienvenida dinámica sin breadcrumbs, cuatro KPI, gráfico mensual
Recharts con tabla alternativa, estado real del ejercicio, saldos, accesos a
acciones autorizadas y documentos/tareas/actividad en composición 2:1:1.
En móvil: KPI en una columna, tareas antes de documentos y lista documental
compacta. La vista operativa se conserva para perfiles sin view-finance.
No se cambian sidebar, routing, modelos contables ni dependencias.

| ID | Estado / dependencias / aceptación |
| --- | --- |
| UI-HOME-01 | Implantado: datos contables reales por ejercicio y corte temporal; comparación previa sin divisor válido devuelve null. Verificar cuentas de ingreso/gasto, exclusión del cierre y ausencia de cifras del mockup |
| UI-HOME-02 | Implantado: fechas y progreso diario a partir de FiscalYear, limitado a 0–100; sin ejercicio configurado, fechas/progreso no disponibles. Prueba de periodo personalizado, antes y después del mismo |
| UI-HOME-03 | Pendiente conexión del KPI IVA a ingresar: existen VatReport, VatSettlement y Model303Preview, pero no un importe fiscal validado/periodo elegido en el contrato de Inicio. Definir periodo, procedencia y distinción de estimación frente a declaración; reutilizar fuentes existentes sin cargar libros/documentos completos en cada apertura. Aceptar con trazabilidad y sin confundir saldo 472/477 con deuda a ingresar |
| UI-HOME-04 | Pendiente contador unificado de documentos por procesar: definir fuentes, estados y permisos de gastos, ventas y compras; evitar doble conteo. Mantener null (capacidad no integrada), diferenciándolo de cero documentos consultados |
| UI-HOME-05 | Parcial implantado: tareas reales de conciliación bancaria. Otras obligaciones, revisiones y vencimientos dependen de fuentes y permisos propios; aceptar con enlaces a acciones reales, sin task manager nuevo ni checkboxes que aparenten completar tareas |
| UI-HOME-06 | Parcial implantado: actividad real por posted_at de asientos. Extensión a cobros, pagos y documentos depende del audit log/eventos existentes, permiso por evento, orden temporal y deduplicación; no generar un segundo historial |
| UI-HOME-07 | Pendiente Nuevo proyecto: no hay creación de entidad de proyecto independiente. Depende de UI-SIDEBAR-CANONICAL. Se omite la acción; no se etiqueta como proyecto una instalación para rellenar el diseño |
| UI-HOME-08 | Deuda detectada: el P&G existente consulta el año completo sin filtro posted, mientras Inicio conserva posted hasta as_of. Reutiliza la misma convención de signo/tipo de cuenta y exclusión del cierre, pero pueden diferir por borradores/fechas futuras. Armonizar posteriormente el alcance en una fuente contable única y contrastar ambos informes con fixtures; no rehacer Contabilidad en esta fase |
| UI-HOME-09 | Contexto actual de una empresa: nombre real dinámico; los datos pertenecen al ERP actual, sin aislamiento multiempresa ficticio. Selección/filtrado multiempresa depende de UI-SIDEBAR-04 y contexto autorizado de empresa |
| UI-HOME-10 | Rendimiento: listas limitadas a cinco por fuente y relaciones eager; agregación contable existente por cuenta/fecha, doce valores mensuales en props. Revisar crecimiento de esa agregación con profiling antes de introducir cache o resumen mensual. Carga actual síncrona de Inertia: no skeleton artificial; errores aislados/reintento por widget dependen de una futura carga parcial real |
| UI-HOME-11 | Verificación técnica: 45 tests de Dashboard/FinancialDashboard correctos (457 aserciones), incluyendo privacidad en reload parcial, fuentes, comparativas y progreso. TypeScript, ESLint dirigido, i18n y build comprobados; visual responsive e informe en docs/home-dashboard-review.md |


### UI-COMMERCIAL — Dashboard comercial definitivo, 06/10/2026

Página independiente `/commercial`; conserva CRM, Clientes y Presupuestos y el shell canónico. Datos agregados con permisos por dominio, ámbito propio heredado de AnalyticsFilter y periodos reales. Informe: docs/commercial-dashboard-review.md.

| ID | Estado / dependencia / aceptación |
| --- | --- |
| UI-COMMERCIAL-01 | Implantado: cuatro KPI autorizados, gráfico Recharts con tabla alternativa, pipeline, presupuestos, clientes, eventos y tareas reales. 59 pruebas/1.444 aserciones; responsive 1440, 1024, 834 y 390 px. Sin cifras del mockup |
| UI-COMMERCIAL-02 | Pendiente catálogo configurable de etapas: hoy existen siete etapas en OpportunityCatalog, no lead_stages ni trece estados del diseño. Depende de decisión funcional y migración reversible del CRM; aceptar preservando historiales, transiciones, cierres y automatizaciones. No crear etapas desde este dashboard |
| UI-COMMERCIAL-03 | Parcial: objetivo de ingresos reutiliza FinancialBudget revenue, prorrateado por días, solo ámbito de equipo con view-finance. Objetivos comerciales individuales/mensuales propios y configuración dependen de entidad, permisos y asignación; aceptar con trazabilidad y sin presentar presupuesto financiero como cuota individual |
| UI-COMMERCIAL-04 | Pendiente seguimiento/inactividad >90 días: lifecycle_status no constituye última interacción comercial. Depende de definición de interacción y fuente consolidada; aceptar con fechas verificables y scope propio/equipo |
| UI-COMMERCIAL-05 | Pendiente comparaciones históricas de pipeline/presupuestos: se muestran estados actuales de registros creados/emitidos en el periodo. No existen snapshots equivalentes para delta histórico; aceptar con reconstrucción temporal verificable, sin comparar stocks actuales como históricos |
| UI-COMMERCIAL-06 | Pendiente normalización de importes: ventas netas sin IVA según Analytics; presupuestos amount según Quote (total). Definir base homogénea sin alterar fuentes silenciosamente; aceptar con descuentos, impuestos y abonos contrastados. Las series son métricas distintas |
| UI-COMMERCIAL-07 | Parcial actividad: OpportunityEvent y QuoteStatusHistory existentes, seis resultados por fuente y seis combinados. Unificación de cambios de clientes y otros eventos depende del audit log existente y permisos por evento; aceptar deduplicación y trazabilidad. No crear task manager ni historial paralelo |
| UI-COMMERCIAL-08 | Parcial tareas: acciones CRM pending/in_progress con oportunidad y vencimiento dentro del periodo. Tareas sin oportunidad/fecha o futuras fuera del periodo requieren contrato funcional; aceptar navegación real y permisos, sin checkboxes ficticios |
| UI-COMMERCIAL-09 | Ámbito propio heredado: oportunidades por owner_user_id, presupuestos por created_by y clientes relacionados con oportunidades propias. Reasignación comercial de presupuestos y propiedad autónoma de clientes dependen de reglas/modelos existentes; aceptar exclusión de datos ajenos sin ampliar accesos |
| UI-COMMERCIAL-10 | Rendimiento: agregaciones SQL, doce buckets, relaciones eager y límites de listas; consulta estable comprobada con veinte oportunidades. Cache/materialización e índices adicionales requieren profiling real y análisis de planes, sin migraciones especulativas |


### UI-CRM — CRM operativo definitivo, 06/10/2026

Se conserva `/opportunities` como CRM independiente de `/commercial`. Kanban
principal, tabla paginada y agenda mensual sobre CrmActivity existente. Shell,
sidebar, Inicio, dashboard Comercial, Clientes y Presupuestos no se rediseñan.
Detalle, alta, notas e historial reutilizan los flujos existentes.

| ID | Estado / dependencia / aceptación |
| --- | --- |
| UI-CRM-01 | Implantado: catálogo de siete etapas servido por OpportunityCatalog al índice y detalle; scroll horizontal independiente, cards reales, responsables, valor, antigüedad y estados vacíos. Las trece etapas conceptuales dependen de UI-COMMERCIAL-02; no se han añadido ni equiparado Accepted con Installed ni Rejected con Lost |
| UI-CRM-02 | Implantado: ocho cards iniciales por etapa, agregado SQL completo y navegación por lotes de ocho manteniendo primer lote visible. Window ROW_NUMBER en una consulta para selección, relaciones eager. Tabla de 25 filas, orden y filtros en URL; resumen inferior limitado a ocho cards cargadas, no listado completo |
| UI-CRM-03 | Implantado: movimiento HTML nativo y selector accesible; etapa visible permanece canónica hasta respuesta. PATCH mínimo con expected_stage y lockForUpdate, servicio de transiciones e historial existente. Fallos muestran feedback, sin optimistic stage ficticio. Lost utiliza formulario existente con motivo. Sin librería nueva ni realtime |
| UI-CRM-04 | Implantado: búsqueda remota con debounce 350 ms por referencia/título/cliente/email/teléfono/instalación; responsable y origen canónicos, estado global separado de etapa, fecha de creación y seguimiento. Filtros guardados amplían claves existentes; estados loading/error y filtros móviles en Sheet |
| UI-CRM-05 | Implantado: agenda mensual por due_at de CrmActivity pending/in_progress, filtrada por oportunidades, con 25 filas y paginación; no segundo modelo de calendario. No sustituye Agenda /operations ni mezcla permisos de operaciones. Pendiente cuadrícula mensual avanzada/reprogramación si aporta valor; aceptar reutilizando esas actividades y permisos |
| UI-CRM-06 | Implantado: detalle con deep link y pantalla completa existente; edición de card fuera del primer lote soportada. Notas son OpportunityEvent note_added según modelo actual, no lead_notes; timeline conserva autor/fecha/cambios y relaciones Quote. Drawer de detalle opcional pendiente: depende de navegación Inertia del detalle y misma autorización; aceptar refresh/back/forward y sin timeline duplicada |
| UI-CRM-07 | Permisos existentes conservados: manage-customers mediante PermissionResolver/perfiles/overrides en backend, no rol Manager/Captador inventado. CRM actual permite ámbito de equipo a quien tiene ese gate; owner=me es filtro, no frontera de seguridad. Ámbitos propios y separación Captador/Comercial/Manager requieren definición funcional y policy común para índice/detalle/alta/edición/notas/tareas/presupuestos; aceptar pruebas negativas directas por endpoint. No se ha confundido el scope analítico del dashboard Comercial con una policy CRM inexistente |
| UI-CRM-08 | Pendiente campos no presentes: potencia estimada, lat/long del lead y trece estados comerciales/postventa. No se inventan en cards ni se añaden columnas. Dependen de modelo/relaciones reales; aceptar trazabilidad de instalación y semántica de estados sin duplicar Lead/Opportunity |
| UI-CRM-09 | Rendimiento operativo verificado con 29 oportunidades y consulta estable; componentes no recorren pipeline completo. Deuda heredada: análisis comercial legacy y selectores completos de clientes/instalaciones/orígenes ganados del formulario. Evolución a lookup paginado/carga diferida y resumen analítico SQL depende de profiling; aceptar preservando edición de relaciones antiguas y métricas. Métricas legacy del payload operativo salvo totales monetarios se calculan sobre cards cargadas y no se presentan como KPI globales; análisis mantiene su fuente completa |
| UI-CRM-10 | Verificación: 53 pruebas, 1.267 aserciones (CRM, Opportunity, Comercial, navegación y seguridad de presupuestos), TypeScript, ESLint dirigido, i18n y build correctos. Kanban/Tabla/agenda/ficha/formulario revisados con datos reales; iPad 834/1024 y móvil 390 sin overflow global, desktop 1440. Informe docs/crm-redesign-review.md. Ningún dato ficticio insertado en el entorno conectado ni publicación Git |

### Corrección incremental de navegación Comercial (2026-10-06)

- Estado: implantado localmente, pendiente de revisión; sin publicación ni operaciones Git de entrega.
- Comercial es el padre navegable a `/commercial`; sus únicos hijos son CRM (`/opportunities`), Clientes (`/people`) y Presupuestos (`/quotes`). Sustituye la estructura anterior con hijo Comercial redundante.
- Capacidad compartida aditiva `navigable` para nodos con ruta e hijos, aplicada únicamente a Comercial. Enlace y botón del acordeón independientes; etiquetas accesibles, teclado y objetivo táctil de 44 px.
- Se conserva la clave de preferencias existente. El dashboard respeta el grupo contraído; entrar en una ruta hija muestra su contexto activo. Se conserva el cierre manual en la página actual.
- Dependencias: destinos existentes y sus permisos; no requiere nuevos datos, migraciones, dependencias ni trabajo funcional del CRM/dashboard.
- Aceptación: dashboard y CRM conservados, tres hijos correctos, coincidencia de rutas y estados activos, apertura/cierre sin navegación, persistencia y navegación responsive verificadas.
- Verificación: 24 tests PHP (766 aserciones), 16 aserciones frontend de navegación, TypeScript, ESLint y build; comprobación interactiva de escritorio, tablet y móvil.

### Comercial → Clientes: ficha 360º (2026-10-06)

La navegación canónica no cambia: Comercial abre `/commercial`; Clientes abre
`/people`; cada cliente conserva `/people/{id}`. Estado: **implantado localmente,
pendiente de revisión**, sin commit, push, merge ni publicación.

| Capacidad | Estado | Dependencias y criterio de aceptación |
| --- | --- | --- |
| Listado, búsqueda, filtros y ordenación | Implantado | `Person` con categoría customer; consulta remota con debounce, filtros reales de tipo/estado/provincia/origen/etiqueta/relaciones/archivo, orden y paginación en URL. Agregaciones sin N+1. |
| Ficha 360º y deep link | Implantado | Lista y detalle en escritorio; detalle separado en tablet/móvil. Refrescar, pestañas y volver conservan el contexto de búsqueda/página. |
| CRM y Presupuestos | Implantado | Oportunidades y presupuestos reales por person_id; enlaces al registro original; presupuesto nuevo preselecciona cliente. No duplica workflows. |
| Proyectos e Instalaciones | Implantado | Proyectos son expedientes técnicos relacionados por oportunidad/instalación. Instalaciones incluyen titular y relación compartida. Mantiene su distinción. |
| Facturación y volumen | Implantado | Gate real manage-installations. Volumen = suma de amount (IVA incluido) de invoice con estado issued/partial/paid/overdue, todos los periodos. Excluye draft/cancelled, no descuenta rectificativas: facturación bruta emitida, no ingreso neto. Sin permiso, no se consulta ni serializa el importe. |
| Actividad | Implantado con alcance definido | CrmActivity, OpportunityEvent, presupuestos, facturas y órdenes de trabajo, paginados y ordenados por fecha. La columna Última actividad CRM usa MAX(created_at) de actividades directas del cliente, sin instalación/orden. No utiliza Person.updated_at ni representa última interacción de todos los dominios. |
| Documentos | Integración disponible | Adjuntos kind=document de órdenes de trabajo vinculadas a instalaciones del cliente, con nombre, origen, tamaño, fecha y descarga autorizada. Técnicos: solo sus órdenes. No expone rutas privadas de almacenamiento. |
| Contactos y direcciones | Conservado e integrado | CustomerContact permite contactos múltiples y roles. Reutiliza formularios existentes de contacto/etiquetas/consentimiento. Dirección general y fiscal diferenciadas; ubicaciones de instalaciones independientes. |
| Comercial responsable del cliente | Pendiente | No existe asignación directa en Person. Definir propiedad y scopes, contrato aditivo y permisos; migración y backfill revisados. Aceptación: responsable real visible y filtro autorizado sin confundirlo con owner de oportunidades o commercial de instalaciones. |
| Repositorio documental central del cliente | Pendiente | Definir vínculo directo cliente-documento y sus permisos sobre sistema existente. Aceptación: documentos por origen, con búsqueda/paginación y autorización de descarga; sin inventar archivos ni duplicar gestor documental. |
| Última interacción consolidada | Pendiente | Unificar eventos comerciales, propuestas, facturación y actividades, distinguiendo interacción de edición de datos. Aceptación: fecha agregada trazable y filtros de actividad/inactividad con alcance por permisos. |
| Sectores, imagen y sedes múltiples | Pendiente de necesidad funcional | No existe catálogo de sectores ni imagen de cliente; usa tipos reales e iniciales. Direcciones general/fiscal y ubicaciones de instalación ya disponibles. Definir catálogo y relación de sedes si se requieren; no incorporar almacenamiento solo por el mockup. |
| Identificación fiscal y duplicados | Validación existente conservada | Validación básica del formulario y coincidencias limitadas por NIF/email/teléfono normalizado en la ficha. No es verificación fiscal completa ni deduplicación automática. Pendiente: definir política fiscal/duplicados si se necesita endurecerla. |

Verificación: suite Clientes/CRM/Portal/Comercial/Navegación, tests frontend de
URLs/formato/navegación, TypeScript, ESLint, catálogo bilingüe, Prettier, Pint y
build. Validación interactiva a 1536, 834 y 390 px, las siete pestañas de relaciones,
recarga, regreso con filtros, edición real y presupuesto preseleccionado.
El detalle de fuentes, permisos, límites y resultados está en
`docs/customers-redesign-review.md`.


### Corrección UX incremental de Clientes — 7 de octubre de 2026

Estado: implantado y verificado localmente, pendiente de entrega Git.
Sustituye el master/detail simultáneo de la fase anterior por listado → ficha
360º independiente, ambos a todo el ancho disponible del AppShell. Las rutas
reales `/people` y `/people/{person}` y los parámetros del listado se conservan.
Se reutiliza CustomerDetail, con breadcrumb de cliente, regreso visible,
resumen responsivo y pestañas completas. No cambia backend, queries, permisos,
modelos, relaciones ni los módulos conectados. Las carencias documentadas en la
fase anterior siguen pendientes con las mismas dependencias.

Aceptación verificada: ningún listado simultáneo en la ficha; regreso con
búsqueda, orden y tamaño de página; deep link, refresh y atrás/adelante; siete
pestañas; formularios existentes de edición y presupuesto; escritorio 1536 px,
tablet 834 px y móvil 390 px sin desbordamiento. Pasan 19 tests PHP (328
aserciones), 15 aserciones de navegación frontend, ESLint, TypeScript, i18n,
Prettier y build. Ver `docs/customers-full-page-correction.md`.

### Comercial → Presupuestos: rediseño funcional (7 octubre 2026)

Implementado sobre Quote y sus servicios existentes: listado/ficha independientes,
filtros/orden/paginación/KPI backend, vistas de consulta Kanban y agenda, versiones,
duplicación, precisión decimal por línea, permisos relacionados, control de versión,
archivo privado del PDF exacto de nuevos envíos y auditoría paginada. Se mantienen
los cinco estados reales, el PDF corporativo y los efectos de aceptación/rechazo.
No se incorporan los datos ficticios de la imagen. Informe: `quotes-redesign-review.md`.

| ID | Estado y alcance | Dependencias | Criterio de aceptación |
|---|---|---|---|
| UI-QUOTES-01 | Pendiente: estado Preparado independiente | Definición comercial, workflow y migración de estados aprobada; compatibilidad con CRM/portal | Diferenciar preparado de aprobación; transiciones, permisos, KPI y versión verificables; no mapear pending approval como Preparado |
| UI-QUOTES-02 | Pendiente: responsable comercial autónomo | Reglas de asignación, modelo/permisos y relación con responsable CRM | Autor y comercial separados, reasignación auditada y filtros coherentes; no renombrar created_by como comercial |
| UI-QUOTES-03 | Pendiente: potencia y tipología contractual | Fuente técnica por servicio y unidad, modelo existente de proyecto/instalación | Mostrar datos reales o ausencia explícita, sin extraer kW de textos ni introducir cifras del mock |
| UI-QUOTES-04 | Parcial: nuevos originales PDF archivados; históricos anteriores sin original | Archivo privado original antiguo, inventario de storage y política de conservación/backups | Recuperar solo binarios originales acreditados por entrega/hash; no regenerar un documento histórico y llamarlo original |
| UI-QUOTES-05 | Pendiente: librería de documentos técnicos adicionales | Modelo documental/almacenamiento existente, relaciones y permisos | Fichas técnicas/esquemas reales vinculados al presupuesto con trazabilidad y acceso autorizado |
| UI-QUOTES-06 | Parcial: Mail real reutilizado; entrega externa y resiliencia operacional pendientes | Transporte real configurado, pruebas con destinatario autorizado, diseño de outbox/idempotencia | Fallos no marcan Enviado; reintentos no duplican envíos; registrar aceptación del proveedor sin equipararla a recepción; evitar bloqueo prolongado durante transporte |
| UI-QUOTES-07 | Parcial: consulta Kanban y agenda de página; calendario mensual/DnD pendientes | Endpoint acotado por intervalo, transición válida y permisos backend | Fechas reales del intervalo, volumen controlado, cambios auditados; sin arrastre que eluda workflow/aprobación |
| UI-QUOTES-08 | Pendiente: scopes comerciales individuales | Policy común acordada para índice/detalle/alta/edición/PDF/envío | Acceso consistente en todos los endpoints y relaciones, sin convertir el filtro Autor en protección aparente |
| UI-QUOTES-09 | Parcial: control optimista en nueva UI; clientes antiguos opcionales | Auditoría de consumidores previos y estrategia de compatibilidad | Versiones esperadas obligatorias tras migrar consumidores, conflictos visibles y ningún overwrite silencioso |
| UI-QUOTES-10 | Pendiente: selectores remotos a gran escala | Endpoint de autocomplete con permisos/búsqueda/paginación | No descargar todos los clientes/autores al aumentar el volumen; filtros y contexto conservados |

Aceptación de esta fase: 39 tests PHP (601 aserciones), 16 aserciones frontend,
ESLint, TypeScript, i18n, Pint, Prettier y build; comprobación de PostgreSQL local
además de tests SQLite. Ningún correo ni conversión de negocio real ejecutados
para validar el diseño; fixtures solo en tests. No se requiere migración.

### Proyectos: dashboard, proyectos, instalaciones y Postventa — 7 octubre 2026

Estado: implantado y verificado localmente; sin entrega Git. El padre Proyectos
abre `/execution`; su chevron mantiene la expansión independiente y sus únicos
hijos son Proyectos, Instalaciones y Postventa. Se preservan Sidebar/AppShell y
las pantallas canónicas anteriores. El dominio operativo existente es
`Installation.project_reference`: se implementa su proyección como proyecto,
sin duplicar entidades ni utilizar los proyectos públicos `PortfolioProject`.

Dashboard con agregaciones SQL por cohorte de creación, estados actuales,
valor autorizado del último presupuesto aceptado o estimación, potencia FV en
kW, líneas de servicio y fechas de instalaciones/órdenes/planes. Listado y ficha
independientes, filtros/orden/paginación persistidos en URL, pestañas de consulta
con carga contextual y enlaces a la gestión existente. Postventa reutiliza
instalaciones finalizadas, planes e incidencias y sus scopes de asignación.
La conversión aceptada presupuesto → proyecto conserva su transacción y
protección contra duplicados. No se incorporan cifras del mock ni revisiones
anuales ficticias. Informe completo de 28 puntos: `projects-redesign-review.md`.

| ID | Estado y alcance | Dependencias | Criterio de aceptación |
|---|---|---|---|
| UI-PROJECTS-01 | Parcial: unidad operativa actual basada en Installation; proyecto autónomo y relación 1:N pendientes | Decisión de dominio, modelo/migración y políticas; preservar Quote/Opportunity/Installation y numeración | Un proyecto puede agrupar instalaciones físicas distintas sin copiar registros ni perder referencias; migración y conversión idempotentes |
| UI-PROJECTS-02 | Pendiente: taxonomía de instalación residencial/industrial/comunidad/comercial/pública | Campo y catálogo de uso del emplazamiento, validación, normalización de históricos | Clasificación real e independiente de service_type; agregación, filtros y permisos consistentes; sin inferirla del nombre del cliente |
| UI-PROJECTS-03 | Parcial: valor aceptado/estimado disponible; base homogénea y evolución histórica pendientes | Definir IVA/moneda de estimated_budget, instantáneas históricas y periodo operativo | Total comparable con base financiera explícita, registros incompletos visibles y variaciones calculadas desde periodos equivalentes; no sumar versiones del presupuesto |
| UI-PROJECTS-04 | Parcial: fechas e hitos existentes; fin planificado, legalización y cierre administrativo pendientes | Campos/eventos operativos con transición y responsables reales | Separar fecha prevista de finalización efectiva; hitos auditados, pendientes explícitos y fechas clave consultables sin usar CRM como ejecución |
| UI-PROJECTS-05 | Parcial: adjuntos privados de órdenes y expedientes técnicos; biblioteca documental unificada e informe de proyecto pendientes | Modelo documental y storage existentes, vínculos/ACL, generador de informes reales | Descargar documentos propios autorizados; integrar PDFs/dossiers/materiales sin endpoints ni reportes simulados |
| UI-PROJECTS-06 | Parcial: actividad auditada de instalación/órdenes; timeline consolidado pendiente | Eventos de presupuesto, ingeniería, materiales, mantenimiento y tickets; políticas de visibilidad | Historia consolidada paginada y ordenada, sin exponer snapshots financieros ni duplicar eventos |
| UI-PROJECTS-07 | Parcial: planificación, equipos y materiales existentes integrados; gestión heredada aún extensa | Formularios y endpoints actuales, paginación/autocomplete y payloads por sección | Mantener mutaciones operativas y trazabilidad sin descargar grafos completos al abrir una ficha ni crear inventario paralelo |
| UI-PROJECTS-08 | Parcial: Gate/scopes actuales respetados; segregación multiempresa e individual de proyectos pendiente | Contexto corporativo real y políticas comunes de instalaciones/proyectos; modelo actual sin company_id | Todas las lecturas/mutaciones/destinos aplican la misma segregación; filtros de cliente/técnico nunca sustituyen una policy |
| UI-PROJECTS-09 | Parcial: listados y relaciones paginados, agregados SQL y eager loading; selectores y widget isolation pendientes | Autocomplete autorizado/paginado, índices con EXPLAIN sobre volumen real, contratos de fallos por widget | Complejidad estable por página; no descargar todos los clientes/técnicos; fallo secundario visible sin fabricar métricas ni inutilizar widgets independientes |
| UI-PROJECTS-10 | Parcial: planes/tickets reales y fecha siguiente existentes; programa postventa y garantías avanzadas pendientes | Reglas de cobertura/frecuencia/garantía y servicios existentes, estados y pruebas | Revisiones según plan real, incidencias autorizadas y continuidad trazable; instalación finalizada sin plan conserva ausencia explícita |
| UI-PROJECTS-11 | Parcial: PRJ existente en conversión; numeración manual unificada pendiente | Auditoría de referencias históricas y edición manual, reglas de unicidad/normalización | Alta y edición no duplican referencias; conservar códigos existentes y la conversión bloqueada/idempotente |

Validación: 128 tests PHP (2317 aserciones), 63 aserciones frontend entre navegación
canónica/clientes/presupuestos/proyectos, ESLint completo, TypeScript, i18n,
Prettier de los archivos nuevos y build. Verificación visual en escritorio
1536 × 1024, tablet 834 × 1194 y móvil 390 × 844 con PostgreSQL local, incluidas
URL, filtros, regreso y tabs. Único aviso de build: chunks grandes ya existentes.
No hay migración ni librerías adicionales. No se han ejecutado correos,
conversiones ni cambios de datos de negocio real para probar el diseño.

### Operaciones: panel, planificación, OT y Agenda — 7 octubre 2026

Estado: implantación local, sin commit/push/merge. Operaciones es padre navegable
(`/operations`), con chevron independiente y exactamente tres hijos:
Planificación (`/operations/planning`), Órdenes de trabajo (`/work-orders`) y
Agenda (`/operations/agenda`). Se conserva la gestión de actividades en
`/operations/activities` y las herramientas documentales, firma, cronómetro y
consumos en `/work-orders/manage`. Enlaces antiguos con `work_order` abren la
ficha independiente; parámetros históricos de Operaciones conservan su destino.

El panel usa fechas de ejecución y completed_at, conteos SQL y proyección semanal
acotada. La matriz trabaja con técnicos reales, valida solapamientos, capacidad,
cualificación y zona mediante TechnicianSchedule; reprogramación transaccional,
registro de motivo y comprobación optimista de updated_at. OT: creación sobre
WorkOrderFactory, listado paginado y ficha a todo el ancho con pestañas paginadas
solo al solicitarlas. Agenda proyecta OT y actividades independientes sin copiar
entidades ni duplicar las actividades enlazadas a una OT. Zona Europe/Madrid
(configurable); entrada ISO normalizada en servidor. Informe: `operations-redesign-review.md`.

| ID | Estado y alcance | Dependencias | Criterio de aceptación |
|---|---|---|---|
| UI-OPS-01 | Implantado: cuatro áreas, padre navegable, lista y ficha independiente | Modelos y permisos existentes; shell canónico | Texto e icono abren panel; chevron no navega; tres hijos; deep links y regreso funcionales |
| UI-OPS-02 | Parcial: planificación por técnico; equipos/cuadrillas y vehículos pendientes | No existe relación operativa Team/Crew/Vehicle; decisión de modelo, disponibilidad y asignación | Recursos reales vinculados sin duplicar Personal; validación de disponibilidad y conflictos; técnicos conservan su scope |
| UI-OPS-03 | Parcial: carga expresada como trabajos reales; porcentaje semanal pendiente | Calendario efectivo de capacidad, ausencias, festivos y disponibilidad homogénea por recurso | Fórmula horas planificadas/capacidad disponible con periodos equivalentes y datos incompletos explícitos; ningún 78% ficticio |
| UI-OPS-04 | Implantado: asignación/reprogramación mediante formulario accesible; DnD diferido | Componente accesible, backend WorkOrderRescheduler y bloqueo existente | DnD opcional usa la misma API, valida versión, revierte errores y ofrece control equivalente por teclado |
| UI-OPS-05 | Parcial: checklist existente consultable/completable; CRUD de tareas individuales pendiente | Endpoints/políticas para añadir y editar WorkOrderChecklistItem | CRUD con posición, obligatoriedad y auditoría; ningún checklist genérico creado por la UI; plantillas existentes preservadas |
| UI-OPS-06 | Parcial: reservas, archivos, fotos, partes horarios y gestión existente integrados; migración de formularios auxiliares pendiente | Reutilizar WorkOrderMaterialsController, attachments/publication/signature y time entries | Formularios en las nuevas pestañas con permisos, errores inline y consultas paginadas; no pasar a gestión histórica para operar |
| UI-OPS-07 | Parcial: parte de horas y firma existentes; PDF/impresión corporativa de parte de trabajo pendiente | No hay generador de parte OT; definir plantilla corporativa y permiso documental | Generación descargable desde datos reales, marca AREVANTES, firma existente y sin inventar nuevos documentos |
| UI-OPS-08 | Parcial: Agenda por periodos en lista; cuadrícula gráfica mensual y fuentes adicionales pendientes | No hay biblioteca de calendario/scheduler; confirmar fechas autorizadas de instalación, mantenimiento e hitos | Proyección por rango sin crear CalendarEvent duplicados; cada evento tiene fuente/deep link; reprogramación usa API común |
| UI-OPS-09 | Parcial: versión esperada en nueva planificación/workflow; clientes históricos opcionales | Migrar clientes previos y rescheduling por lotes | Versión requerida tras migración, conflicto visible sin overwrite; transacción y bloqueo de técnicos conservados |
| UI-OPS-10 | Parcial: numeración WO segura y workflow real preservados; inicio resumido sin started_at propio | Inicio real en TimeEntry + AuditLog; decisión sobre campo específico y migración | Ningún inicio inferido de fecha prevista; actor/fecha trazables y varias OT por instalación verificadas; reglas de cierre de instalación explícitas |
| UI-OPS-11 | Parcial: selectores limitados/búsqueda y proyecciones acotadas; gran escala pendiente | Autocomplete remoto, paginación de técnicos y planificación densa | No cargar todo el directorio/histórico; truncamiento visible; selección de recurso/rango conserva permisos y contexto |

La base local visible no contiene OT; la comprobación visual usa esos vacíos
reales. Asignaciones, conflictos, progreso y cierre se verifican con fixtures
exclusivamente en la base aislada de tests. No se insertan datos del mock ni se
alteran trabajos reales para demostrar la interfaz. Validación y límites
concretos figuran en el informe; ninguna migración o dependencia nueva requerida.

Validación de la fase: 154 tests PHP / 3059 aserciones y 63 aserciones frontend;
ESLint, TypeScript, i18n, Pint, Prettier y build correctos. Comprobación visual
con datos vacíos reales en escritorio, tablet y móvil; prueba de filtros GET y
creación contextual sin guardar OT en la base visible. Snapshot Git y revisión
de 28 puntos conservados en los documentos del área.

### Almacén y compras — diseño por secciones (8 de octubre de 2026)

Referencia: diseño aportado «ChatGPT Image 8 Oct 2026, 22_17_46.png» y especificación de Almacén y compras. Implantación **local, sin publicación ni commit**. Auditoría detallada: `docs/supply-redesign-review.md`.

El sidebar mantiene exactamente Productos, Inventario, Proveedores y Compras. El padre abre `/supply`; su chevron despliega los hijos. No se añade Agenda ni un hijo Dashboard. Se reutilizan los productos, almacenes, proveedores, pedidos, reservas, movimientos, recepciones y números de serie existentes. Las cifras del diseño no son datos de la aplicación.

| ID | Estado y capacidad | Dependencias | Criterio de aceptación |
| --- | --- | --- | --- |
| UI-SUP-01 | Implantado local: resumen, cuatro listados y fichas completas | Shell canónico y gates existentes | Padre navegable; listados con búsqueda/filtros/paginación; fichas sin split; volver conserva filtros y pestaña por URL; no cambios al sidebar compartido |
| UI-SUP-02 | Implantado local: stock físico, reservas, disponible y pedidos en tránsito | StockMovementLine, StockBalance y StockPositionService | La compra no crea stock; la reserva no consume; disponibilidad excluye cuarentena; cantidades decimales y unidades reales |
| UI-SUP-03 | Implantado local: necesidades manuales y agrupación por instalación/material | InstallationMaterialRequirement, reservas y consumos existentes | Alta autorizada sin duplicar necesidad manual; agregación suma necesidades sin multiplicar las reservas; disponible global y déficit explican que el stock se comparte y no descuentan pedidos |
| UI-SUP-04 | Parcial: origen presupuesto/manual existente; priorización y cobertura específica por OT pendientes | ProjectMaterialPlanner, relaciones existentes y reglas de asignación por OT | Necesidad conserva origen, fecha, prioridad, OT y cantidades cubiertas por pedido; sin duplicar requerimientos ni repartir varias veces el mismo disponible |
| UI-SUP-05 | Implantado local: recepción parcial y protección de reintentos | GoodsReceipt, StockLedger, nueva purchase_receipt_requests y clave de operación | Una clave idéntica produce una sola recepción/incidencia; cambiar payload provoca conflicto; transacción indivisible; series validadas y stock sólo por cantidad aceptada |
| UI-SUP-06 | Implantado local: entregas y devoluciones internas físicas | Warehouses reales, reservas, StockLedger, destinatario User opcional y entrega de origen | Conserva stock global, desplaza compromiso de instalación, no crea consumo, limita retorno a lo entregado, muestra receptor y origen; serie retornada pertenece a entrega original |
| UI-SUP-07 | Parcial: consumo por OT real e idempotente; preparación física independiente pendiente | WorkOrderMaterialConsumer y stock/reservas existentes; definir preparación por cantidad y actor | Preparar no consume; entrega separada de preparación y consumo; cantidad preparada parcial con fecha, responsable y cancelación auditada |
| UI-SUP-08 | Implantado local: cuarentena por almacén no utilizable; liberación controlada pendiente | Campo Warehouse.is_usable aditivo, almacén real de cuarentena, evaluación de calidad | Daño mantiene existencia física con disponible cero; no reserva/entrega/consume; no cambiar flag de un almacén con movimientos/reservas; liberar daño requiere decisión auditada específica |
| UI-SUP-09 | Parcial: series existentes y trazas recepción/traslado/consumo/devolución | SerialNumber, SerialNumberEvent y origen compra existentes | Serial instalado enlaza instalación y compra/proveedor; devoluciones verifican entrega; ficha nueva integra historial paginado y garantía sin datos inferidos |
| UI-SUP-10 | Parcial: histórico unit_cost conservado; valoración uniforme pendiente | Decisión contable sobre PMP/FIFO, costes de transporte y material sin coste | Valoración reproducible por almacén/fecha; movimientos históricos inmutables; consumo no sustituye política de valoración por precio actual de catálogo |
| UI-SUP-11 | Pendiente: categorías del diseño, marca, fabricante, EAN e imágenes de catálogo | Modelo taxonómico y almacenamiento de imágenes autorizados | Filtros y pestañas sólo con categorías reales; relaciones normalizadas; imágenes propias; sin deducir marca/categoría del nombre |
| UI-SUP-12 | Parcial: unidades reales y almacenes existentes; conversiones y ubicaciones detalladas pendientes | Unit, Warehouse; definir conversiones, estantes, vehículos/equipos y asignación de receptor | Conversiones exactas por producto; almacén/ubicación física trazable; destinatario no se inventa a partir del creador; no crear obras como almacenes automáticamente |
| UI-SUP-13 | Parcial: documentos, PDF y eventos de compra existentes reutilizados | PurchaseDocumentEvent, PDF, archivos/adjuntos existentes y auditoría | Adjuntos de entrega/recepción y actividad general unificada con permisos, fecha real y paginación; albaranes internos requieren plantilla aprobada |
| UI-SUP-14 | Parcial: factura derivada y contabilidad existentes preservadas | PurchaseInvoiceMatcher, contabilización existente | Ningún movimiento genera asientos/facturas nuevos implícitos; migrar herramientas auxiliares a pestañas manteniendo aprobación, cotejo y reglas fiscales |
| UI-SUP-15 | Parcial: permisos reales y redacción de importes/costes en nuevas vistas | Gates manage-catalog/view-purchases/manage-purchases/receive-purchases/view-finance | Usuario técnico recibe sin costes ni editor financiero; gestión financiera histórica requiere view-finance; añadir permisos granulares de entrega/reserva/preparación tras acordar matriz |
| UI-SUP-16 | Parcial: continuidad entre ejercicios; aislamiento multientidad pendiente | No existe company_id universal en este dominio; contexto fiscal real | Cambiar ejercicio no reinicia stock; futura separación empresarial con migración y pruebas de no fuga entre entidades |
| UI-SUP-17 | Parcial: páginas de 15, relaciones batch y sólo pestaña consultada; gran escala pendiente | Selectores remotos, inventario agregado SQL paginado y series mensuales agrupadas SQL | No cargar catálogo/directorio completo en editores; paginar contactos/relaciones; medir consultas y tiempos con volumen representativo |
| UI-SUP-18 | Verificado local: escritorio y responsive; pruebas de concurrencia PostgreSQL simultánea pendientes | Base PostgreSQL de pruebas aislada y dos conexiones/procesos independientes | Dos reservas/recepciones simultáneas nunca sobreasignan/duplican; índices únicos y bloqueo de almacenes ordenado; no usar datos reales como fixtures |
| UI-SUP-19 | Parcial: gráficos con cantidades de registros reales; indicadores monetarios/taxonomía pendientes | Valoración histórica y categorías reales | No sumar unidades distintas ni valorar consumos con precios de catálogo; gráfico y KPIs indican unidades/periodo; ausencia de capacidad diferente de conjunto vacío |
| UI-SUP-20 | Parcial: reuso de formularios operativos históricos | Migración incremental de reservas, movimientos, almacenes, series y compras auxiliares | Formularios adaptados al diseño sin perder endpoints ni permisos; estados de envío/errores y confirmaciones accesibles; no considerar rediseñada una herramienta histórica sólo por enlazarla |

Verificación: pruebas backend de stock, recepción parcial/reintentos, seriales, cuarentena, consumo y permisos; regresión de operaciones, compras, asignaciones y torre de suministro; typecheck, lint, catálogo bilingüe y build. Las pruebas automatizadas emplean SQLite en memoria. La migración aditiva se aplicó también a PostgreSQL **local**, sin crear registros de negocio de prueba. La ejecución simultánea real sobre PostgreSQL queda pendiente y no se considera verificada por el bloqueo escrito en código.


## Facturación — diseño por secciones (11/10/2026)

Estado de trabajo **local**, rama `ai/sidebar-navigation-redesign`; no publicado. Se reutilizan los dominios reales y el shell. La ausencia de capacidad se representa como `false`/`null`, distinta de una consulta vacía. Informe: [billing-redesign-review.md](billing-redesign-review.md).

| ID | Estado y capacidad | Dependencias | Criterio de aceptación |
|---|---|---|---|
| UI-BILL-01 | Implantado local: dashboard y tres entradas canónicas | WorkspaceNavigation, shell compartido y gates existentes | Padre /billing navegable; exactamente clientes, proveedores y cobros/pagos; sin publicación ni cambio del shell. |
| UI-BILL-02 | Implantado local: seis indicadores y evolución real; comparativas parciales | BillingWorkspace, fechas fiscales y pagos efectivos | Emisión incluye rectificativas; cobros/pagos por fecha efectiva; saldos abiertos de todos los ejercicios. Comparativas y sparklines de saldos requieren snapshots históricos reproducibles. |
| UI-BILL-03 | Implantado local: listas y fichas completas | SalesDocument, PurchaseDocument y Expense | Filtros, orden y paginación backend; ficha a pantalla completa; facturas de proveedor independientes de pedidos; un pedido no se cuenta como factura. |
| UI-BILL-04 | Implantado local: estados documentales y financieros separados | Documentos originales, pagos activos, créditos vinculados y vencimiento | Saldo exacto no negativo; parcial distinto de emitida/recibida; vencida sólo si fecha anterior a hoy; saldo a favor visible sin asignación ficticia. |
| UI-BILL-05 | Parcial: cobros/pagos con bloqueo, decimales e idempotencia | Servicios contables y fuentes financieras existentes; UUID único aditivo | Reintento idéntico no duplica; payload cambiado rechazado; exceso rechazado; permiso y fuente real. Ampliar interfaz de lotes reutilizando PaymentBatch sin otro motor. |
| UI-BILL-06 | Parcial: numeración existente reutilizada | FiscalYear, series, locks y restricciones existentes | No numerar borradores ni duplicados; emisión repetida rechazada; validar carrera real PostgreSQL aislada con dos procesos antes de declarar concurrencia verificada. |
| UI-BILL-07 | Parcial: PDF archivado para nuevas emisiones | DocumentPdf corporativo, disco privado y hash SHA256 | PDF emitido idéntico tras cambio de empresa; archivo ausente/alterado falla. Auditar archivo histórico de facturas antiguas sin reconstruirlas como originales; reconciliar posibles archivos huérfanos tras rollback. |
| UI-BILL-08 | Parcial: rectificativa completa de cliente protegida | Relación source_document_id y serie de rectificativas existente | Reintentar reutiliza documento; agregado emitido no supera original. Rectificación parcial, causas fiscales, devolución/compensación y ciclo múltiple requieren reglas y pruebas específicas; compras conservan sus flujos existentes. |
| UI-BILL-09 | Parcial: anticipo asociado a aceptación existente | AcceptancePayment y conversión existente de presupuesto | No tratar cualquier cobro como anticipo fiscal. Anticipos genéricos, aplicación entre facturas, devolución y exceso requieren asignación trazable e integración contable/fiscal. |
| UI-BILL-10 | Parcial: facturación parcial de presupuesto existente | QuoteBillingPlan y SalesDocumentConversion | Mantener porcentajes/secuencia/origen existentes. Hitos contractuales únicos, certificaciones y asignaciones pendientes; instalación terminada no genera factura automática. |
| UI-BILL-11 | Pendiente: necesidades de facturación contractuales | Catálogo de hitos, condiciones contractuales y asignación de importes | Contrato capabilities.contractualNeeds=false y needs=null; mostrar no disponible. Tras implantar, necesidades sin doble facturación y navegación al origen real. |
| UI-BILL-12 | Parcial: cálculo e impuestos originales preservados | TaxLines, retención Expense, revisiones fiscales y cálculos existentes | Mostrar neto, impuesto y retención real; no fijar IVA21 para todo. Migrar cálculos legacy restantes de float a decimal exacto con regresión de redondeos y rectificaciones. |
| UI-BILL-13 | Parcial: histórico de pagos anulados de gastos | ExpensePaymentCancellation y asientos/periodos existentes | Pago anulado separado de saldo activo. Anulación general de cobros/pagos de compra requiere contraasiento, periodo abierto, conciliación y auditoría; no habilitar borrado como sustituto. |
| UI-BILL-14 | Pendiente: calendarios de vencimiento múltiples | Modelo de cuotas/asignación e integración con tesorería | Importes y fechas de cuotas reales suman total; saldo distribuido sin duplicación. Mientras tanto usar únicamente due_date existente, no inventar cuotas. |
| UI-BILL-15 | Parcial: formas y fuentes financieras existentes | SupplierPaymentSourceResolver, cuentas, tarjetas y empleados | Selector real con permiso y validación backend; fondos de empleado trazables. Automatismos bancarios y conciliación requieren servicios existentes y pruebas, sin reglas monetarias legales inventadas. |
| UI-BILL-16 | Pendiente: aislamiento multientidad y multimoneda | company_id transversal, scopes, migración y tipos de cambio históricos | No fuga entre empresas. Esta proyección EUR no suma divisas heterogéneas; ampliar tras especificar política de conversión, moneda y contexto empresarial. |
| UI-BILL-17 | Parcial: documentos y entrega por email existentes | DocumentDelivery, correo y PDF corporativo reutilizados | Registro de entrega real y errores existentes; no afirmar envío por abrir modal. Probar proveedor simulado, archivo histórico y fallos; no enviar correos reales durante validación. |
| UI-BILL-18 | Parcial: integración de dominios existente | Presupuestos, instalaciones, compras, AccountingSynchronizer y tesorería | Links al origen real y ausencia explícita; no nuevo motor ni stock por factura; integración contractual con proyectos requiere relación normalizada cuando falte. |
| UI-BILL-19 | Pendiente: SIF / VERI*FACTU | Auditoría normativa por entidad/régimen, registros, cadena, QR, incidencias y remisión | capabilities.sif=false; hash de PDF no es cadena fiscal. Evidenciar requisitos aplicables e implementar motor probado antes de declarar cumplimiento o habilitar remisión. |
| UI-BILL-20 | Pendiente: factura electrónica estructurada | Aplicabilidad B2B, RD238/2026, SPFE/OrdenHAC1028/2026, formatos y transporte | capabilities.structuredInvoice=false; PDF/email no equivalen a factura estructurada. Validar formato, autenticidad, recepción, estados y conservación con integración autorizada. |
| UI-BILL-21 | Parcial: permisos reales reutilizados | Gates view-finance, manage-installations, manage-treasury, issue-invoices, prepare-credit-notes, manage-purchase-payments y manage-catalog | Redactar importes no autorizados también en backend; no deducir permisos del nombre del rol. Matriz más granular requiere decisión explícita y tests. |
| UI-BILL-22 | Parcial: agregación SQL y páginas acotadas | Índices aditivos, agrupación mensual SQL y selectores existentes | No agrupar todas las filas en navegador. Pendiente medir gran volumen, autocomplete de terceros y paginación de líneas/historial de fichas. |
| UI-BILL-23 | Parcial: formularios históricos preservados | Enlaces de gestión view=manage y formularios originales | Nueva interfaz sirve acciones autorizadas principales. Editores auxiliares, revisión fiscal, lotes y configuración conservan flujo original; adaptar diseño sin considerar un enlace como rediseño completo. |
| UI-BILL-24 | Verificado local: escritorio, tablet y móvil | Shell existente, cards móviles y Sheet de filtros | 1440×1000, 820×1180 y 390×844; sin overflow de página; filtro móvil GET devuelve seis pendientes reales; no usar datos simulados en base local. |
| UI-BILL-25 | Parcial: pruebas y migración local | SQLite en memoria, PostgreSQL local para lectura y esquema | 68 pruebas/1061 assertions; build, lint y types. Carrera simultánea, aislamiento empresarial, normativa y correo real no verificados; no confundir locks escritos con ejecución concurrente probada. |

Verificación: 68 pruebas backend pasan con 1.061 comprobaciones; 13 pertenecen a esta fase. Base de pruebas SQLite aislada; migración aditiva aplicada a PostgreSQL local y lectura visual de sus datos reales. No se han creado registros de negocio para rellenar el diseño, enviado correos ni presentado una certificación fiscal. Build pasa con aviso de chunks generales superiores a 500 kB; lint global, tipos y catálogo bilingüe pasan. La revisión de concurrencia PostgreSQL simultánea y capacidades fiscales pendientes conserva su estado pendiente.

## Finanzas · rediseño por secciones (11/10/2026)

Referencia: mockup de cuatro pantallas aprobado y especificación de Finanzas. Implantación local en `ai/sidebar-navigation-redesign`; informe de revisión con 31 puntos en `docs/finance-redesign-review.md`. No publicación, Nexo ni datos de muestra. Se reutilizan bancos, extractos, conciliación, reglas, facturas, pagos y TreasuryForecast; no una segunda verdad financiera.

| ID | Estado y alcance | Dependencias | Criterio de aceptación |
| --- | --- | --- | --- |
| UI-FIN-01 | Implantado local: navegación y cuatro vistas | Shell canónico y gates existentes | Parent Finanzas navegable /finance con chevron independiente y exactamente Tesorería, Bancos y conciliación, Previsiones; rutas/deep links históricos conservados. |
| UI-FIN-02 | Implantado local: dashboard real | FinanceWorkspace, BillingWorkspace, BankAccount/Transaction | Seis KPIs SQL; no cifras ilustrativas, crecimiento inventado ni suma de páginas frontend. Saldo registrado y estimación etiquetados correctamente. |
| UI-FIN-03 | Implantado local: tesorería y deduplicación | Extractos y BankReconciliation | Flujo efectivo usa extractos EUR; pagos sin vínculo se listan por separado y no se suman a saldo. Transferencias propias activas excluidas del flujo consolidado; ambos movimientos conservados. |
| UI-FIN-04 | Implantado local: posición por cuenta | Saldo inicial, operación y moneda | Apertura más operaciones hasta hoy; sin reinicio por ejercicio. Monedas distintas no sumadas como EUR; pendientes no restados otra vez. |
| UI-FIN-05 | Pendiente: saldo disponible confirmado | Fecha de control, retenciones, pólizas y confirmación bancaria | availableBalance=false/available=null hasta fórmula de disponibilidad verificable por cuenta y fecha; no equiparar saldo registrado, contable y disponible. |
| UI-FIN-06 | Pendiente: histórico de saldos fiables | Fecha/importe de apertura y extractos completos | historicalBalances=false; gráficos actuales son flujos de extractos. Reconstrucción debe identificar periodos cubiertos, huecos y fecha de corte sin aparentar confirmación. |
| UI-FIN-07 | Implantado local: consulta/alta/edición/desactivación | Backend existente y endpoint PATCH con gate manage-treasury | IBAN oculto en consulta; editar nombre/entidad/estado conserva movimientos. No eliminación de cuenta con historial ni modificación arbitraria de moneda/apertura. |
| UI-FIN-08 | Reutilizado y reforzado: CSV/Norma43 | Importadores, hash por cuenta, preview, transaction y bloqueo de cuenta | Vista previa y validación antes de inserción; dos reintentos no crean duplicados; mantener origen/fecha/usuario/resultados. Prueba simultánea PostgreSQL pendiente en FIN-19. |
| UI-FIN-09 | Reutilizado e integrado: conciliación manual | Candidatos y relaciones únicas existentes | Revisar importe/fecha/referencia/candidato antes de confirmar; pago existente solo se vincula. Factura seleccionada crea pago únicamente mediante servicio autorizado. No autoacción al consultar. |
| UI-FIN-10 | Pendiente: conciliación agrupada | Modelo de asignación N:M con importes y comisiones | Un movimiento con varias facturas o varias asignaciones conserva importes exactos y trazabilidad; no forzar relación 1:1 para casos que el dominio necesita. |
| UI-FIN-11 | Reutilizado: reglas versionadas | BankReconciliationRuleEngine y gates de tesorería/contabilidad | Preview explicable, aplicación autorizada y reversión existentes. Ninguna regla IA ni conciliación por mera coincidencia de importe. |
| UI-FIN-12 | Parcial: reversión trazada | Contraasientos y AuditLog existentes | Nuevo UI pide motivo; evento guarda usuario/fecha/motivo/snapshot. Pendiente conservar entidades de anulación íntegramente y exigir motivo a clientes antiguos sin romper compatibilidad. |
| UI-FIN-13 | Implantado local: previsión 7/30/60/90 | TreasuryForecast existente y obligaciones con fecha | Saldo inicial + entradas - salidas; hipótesis visibles 90/70/100% y probabilidad manual. Rectificativas emitidas reducen cobro; datos sin fecha no se inventan. Sin cuenta EUR base, forecast.available=false y closing=null. |
| UI-FIN-14 | Implantado local: previsión manual idempotente | FinancialForecastItem.operation_key único, transacción, autorización y auditoría | Reenvío mismo token/datos conserva un registro, otros datos error; cancelación conserva fila. No crear pagos reales por recurrencia. Casos simultáneos ver FIN-19. |
| UI-FIN-15 | Parcial: vencimientos y resumen mensual | Facturación y eventos del motor existente | Listado paginado, link al origen, flujos y saldo de cierre separados por mes. Pendiente tabla paginada unificada de todos los eventos con impacto, filtros estado/origen/tipo y resumen semanal. |
| UI-FIN-16 | Parcial: clasificación de movimientos | Categoría financiera de contrapartida contable explícita | Solo asignación simple no revertida con categoría real; resto Sin clasificar. Pendiente categorías por conciliación, reparto de líneas y reglas completas; no inferir categoría por texto o importe. |
| UI-FIN-17 | Pendiente: multientidad y cuentas asignadas | Claves de sociedad, políticas y relaciones de obligación a cuenta | multiCompany=false. Segregación real en SQL/autorización y pruebas cruzadas antes de consolidar varias empresas. Forecast por cuenta no asigna obligaciones globales arbitrariamente. |
| UI-FIN-18 | Parcial: exactitud monetaria heredada | BigDecimal, control bancario y PurchaseCommitmentAnalysis | Nuevo DTO y sumas de proyección exactos; consumidor anterior compatible. Pendiente convertir cálculos float restantes de compromisos, control, créditos y multidivisa; currency conversion solo con tipo/fecha autorizados. |
| UI-FIN-19 | Pendiente: concurrencia PostgreSQL probada | Base aislada de prueba y dos conexiones/procesos reales | Verificar imports simultáneos, doble conciliación, reversión y reintento manual; una sola relación/pago/token y rollback coherente. Locks/índices escritos y pruebas SQLite no equivalen a carrera probada. |
| UI-FIN-20 | Parcial: performance | SQL, eager sums, páginas 10/25 y filtros backend | No cargar movimientos completos en React. Pendiente benchmark con gran volumen, paginar candidatos/historial/selectores y motor de obligaciones; ordenar/buscar tercero/proyecto en lista bancaria por campos normalizados. |
| UI-FIN-21 | Reutilizado: integración compras/proyectos/contabilidad | Facturas derivadas, compromiso residual, JournalPoster y AccountingSynchronizer | No presupuesto/oportunidad tratado como cobro garantizado; no orden confundida con factura ni doble obligación; no asientos ficticios. Relaciones de hitos/anticipos normalizadas pendientes. |
| UI-FIN-22 | Verificado local: responsive y permisos | Shell existente, tarjetas móviles, gates y datos locales | 1440×1000, 820×1180 y 390×844 sin overflow de página; importes reales, IBAN enmascarado, 403 al no autorizado; no nóminas individuales expuestas. |
| UI-FIN-23 | Parcial: gestión avanzada preservada | view=manage, formularios originales y deep links | Importación/reglas integradas; productos bancarios, lotes, automatismos, fiscal, presupuestos y edición avanzada conservan gestión anterior. Su acceso no equivale a adaptación visual completa. |
| UI-FIN-24 | Verificación: pruebas y build | SQLite aislada y PostgreSQL local de lectura | 90 pruebas relacionadas/1.880 assertions; tipos, lint, catálogo y build pasan. Suite global con incidencias adicionales documentadas en informe; no certificación de seguridad multientidad ni de concurrencia real. |

La migración aditiva de token de previsión se aplicó a PostgreSQL local; las pruebas usan SQLite aislada. No se han insertado datos de negocio para rellenar el diseño ni ejecutado movimientos financieros reales durante la verificación. Las capacidades incompletas permanecen false/null o en estado explícito y se planifican aquí.

## Fiscal — diseño por secciones, 11/10/2026 (solo local)

Referencia visual y especificación de Fiscal/Dashboard, Impuestos, Modelos y Periodos recibidas el 11/10. Incremento sobre la rama existente, sin publicar ni integrar. No altera el orden fiscal 303 → 390 → 347 ni sustituye las puertas FIN-03. Informe completo: [fiscal-redesign-review.md](fiscal-redesign-review.md).

| ID | Estado / capacidad | Dependencias | Criterio de aceptación |
| --- | --- | --- | --- |
| UI-FISC-01 | Implantado local: Fiscal padre navegable, exactamente tres hijos y detalle a pantalla completa | WorkspaceNavigation, AppShell y permisos vigentes | Padre abre /fiscal; chevron independiente; hijo activo expandido, deep links originales y ejercicio conservados; sin hijo Dashboard |
| UI-FISC-02 | Implantado local: cuatro vistas responsive y estados diferenciados | PageShell/PageHeader y componentes existentes | Desktop/tablet/móvil sin overflow global; consultas vacías no se confunden con capacidad ausente; no copiar cifras del mockup |
| UI-FISC-03 | Implantado local: IVA y retenciones documentales exactos con fuentes paginadas | Documentos existentes, DECIMAL, SQL SUM y BigDecimal | Excluir borradores/cancelados y gastos fuera de ámbito EUR/factura; rectificativas con signo; cada importe trazable; ningún agregado documental prepara o presenta por sí mismo |
| UI-FISC-04 | Pendiente: devengo fiscal completo de emitidas y anticipos | Clasificación de operaciones emitidas, snapshot/versión y normativa aplicable | Ordinarias/rectificativas/anticipos/exentas/no sujetas/ISP correctamente clasificados por fecha aplicable, sin duplicación; diagnóstico individual de fuentes excluidas |
| UI-FISC-05 | Parcial: revisión y deducibilidad originales conservadas; agregado confirmado pendiente | ExpenseFiscalReview, PurchaseFiscalReview, Model303Preview y conciliación FIN-03 | Reutilizar revisiones actuales con evidencia válida, periodo explícito y cuotas no deducibles/pendientes separadas; no asumir deducción total de legacy ni leer todos los libros en cada render |
| UI-FISC-06 | Pendiente: resultado 303 completo/confirmado | Puertas FIN-03.303, compensaciones, ajustes, normativa y censo | Resultado reproducible y versionado con fuentes/ajustes, revisión y ámbito; nullable hasta validación; no usar repercutido menos soportado como definitivo |
| UI-FISC-07 | Implantado local: catálogo real de tipos y alta aditiva de IVA | TaxRate, manage-tax + view-finance y auditoría | Crear tipo decimal no modifica porcentajes históricos/default; validaciones backend, evento auditado; retenciones no se activan como IVA en consumidores genéricos |
| UI-FISC-08 | Pendiente: vigencias, códigos y ciclo de activación/edición de tipos | TaxRate aditivo, consumidores de facturas/líneas/cuentas y periodos protegidos | Fechas explícitas sin solapamientos; porcentaje usado histórico inmutable; modificación mediante versión/nuevo tipo; no exponer borrado o activación sin backend autorizado |
| UI-FISC-09 | Parcial: exención de catálogo conservada; tratamientos especiales de operaciones pendientes | TaxRate.kind, evidencia fiscal por línea/documento y normativa | Porcentaje cero no sustituye clase fiscal; distinguir exención, no sujeción e ISP sin reescribir documentos; distribución por tratamiento solo sobre datos verificados |
| UI-FISC-10 | Implantado local: resumen de censo y acceso al editor versionado existente | CompanyProfile/CompanyCensusVersion, revisión de identidad, manage-tax y admin | Censo actual/revisado condiciona aplicabilidad/periodicidad; identidad modificada invalida el resumen; mantener motivo, referencia y protección de periodos preparados |
| UI-FISC-11 | Pendiente: clasificación/obligaciones de retenciones y catálogo integrado | ExpenseTaxLine/Expense, personal cuando exista, naturaleza profesional/trabajo/alquiler/otras | Mostrar categorías separadas y periodicidad/modelo aplicable revisados; sin agrupar todo en 111; alta/activación no se habilita hasta consumidores distingan kind fiscal |
| UI-FISC-12 | Parcial: capacidades 303/200 y declaraciones reales; catálogo de obligaciones completo pendiente | Censo, TaxReturn, CorporateTaxReturn y fuentes oficiales | No activar modelos por existencia del cálculo; 200 y restantes requieren aplicabilidad verificada; modelos informativos sin resultado económico ficticio |
| UI-FISC-13 | Implantado local: listado y ficha de declaración, resultado guardado y evidencia | TaxReturn/CorporateTaxReturn y servicios originales | Separar borrador/revisión/preparación/presentación; archivo privado y SHA-256 coincidente más fecha/referencia; falta/corrupción/inaccesibilidad => evidencia pendiente, sin mutar el registro |
| UI-FISC-14 | Parcial: registro manual de presentación original preservado | Endpoints y evidencias existentes, almacenamiento privado y permisos | No simular remisión AEAT; hash prueba integridad, no autenticidad; validar procedimiento/justificante real; endurecer transacciones/reintentos simultáneos de file y de Sociedades antes de ampliar automatismos |
| UI-FISC-15 | Pendiente: calendario aplicable y vencimientos internos | Obligaciones por sociedad, fuente/versionado AEAT, periodicidad, días inhábiles y domiciliación | Guardar fecha/procedencia/modalidad confirmadas y actualizar normativa; próximos vencimientos y filtros reales; no derivar fecha de filing_date o dar por válido deadline legacy 200 sin revisión |
| UI-FISC-16 | Parcial: consulta de ejercicios/series reales y periodos IVA condicionados por censo | FiscalYear, TaxReturn y CompanyCensus | Fechas YYYY-MM-DD sin desfase UTC; consulta no crea registros; trimestre solo con censo confirmado y ejercicio natural; ejercicios mensuales/no naturales necesitan dominio/verificación propia |
| UI-FISC-17 | Pendiente: gestión independiente de periodos por impuesto | Periodicidad revisada y entidades equivalentes auditadas antes de migrar | Límites coherentes, no solapamientos, protección concurrente, cierre/reapertura auditados; no confundir meses contables con periodos tributarios ni suponer retenciones trimestrales |
| UI-FISC-18 | Pendiente: cierre fiscal independiente y checklist automático completo | Obligaciones, evidencia de presentaciones, incidencias/revisiones y permisos específicos | Cerrar solo con criterios explícitos cumplidos; reapertura con motivo/auditoría y controles concurrentes; cierre contable no acredita cierre fiscal |
| UI-FISC-19 | Pendiente: segregación backend por sociedad | Modelo de empresa activa y company_id/contexto coherente en todas las fuentes/rutas/evidencias | Pruebas de lectura/escritura/descarga cruzadas negativas; nuevas vistas rechazan múltiples CompanyProfile con 409 y multiCompany=false; FiscalEntity no representa empresa activa; no afirmar aislamiento de rutas legacy |
| UI-FISC-20 | Parcial: documentos/exportaciones existentes preservados | Almacenamiento privado y exportación CSV original | Consultar justificantes autorizados; adaptar anexos/requerimientos/historial y exportaciones al diseño sin gestor duplicado; PDF/CSV de trabajo no se anuncian importables/presentados ante AEAT |
| UI-FISC-21 | Parcial: integraciones contable y financiera existentes preservadas | VatLedger/VatSettlement, TaxReturnPayment, TreasuryForecast | Una obligación, sin duplicar documento ni pago; diferenciar estimado/declarado/pendiente/pagado; no trasladar KPI documental a tesorería ni pagar automáticamente |
| UI-FISC-22 | Pendiente: migración de floats legacy y cobertura de cálculos Sociedades | VatReport/VatLedger/VatSettlement/CorporateTaxCalculator, redondeos/reglas oficiales y fixtures de regresión | Decimal exacto de extremo a extremo, histórico reproducible, umbrales/versiones comprobados; no reescritura masiva durante rediseño |
| UI-FISC-23 | Parcial: flujos avanzados originales accesibles | Páginas /tax, /tax/models/303, /company-fiscal/census, /company-fiscal y /corporate-tax | Acceso no equivale a rediseño completo de formularios de revisión/presentación/ejercicios; adaptar incrementalmente sin cambiar transiciones ni permisos |
| UI-FISC-24 | Parcial: validación local y suite fiscal; concurrencia específica pendiente | SQLite aislada, PostgreSQL local de lectura, entorno *_concurrency_test y EXPLAIN con volumen real | Pruebas funcionales/permisos/evidencia/fechas y regresión, responsive y build; concurrencia simultánea y límites de volumen no declarados verificados por tests omitidos |

Verificación final de esta fase: 142 pruebas relacionadas (138 correctas, 4 omitidas, 2019 aserciones); tipos, lint, ES/EN, 22 comprobaciones de navegación y compilación correctos. Revisión visual de las cuatro vistas a 1440, 820 y 390 px sin desbordamiento horizontal. La suite general conserva las cuatro incidencias de fases anteriores, detalladas en el informe. Sin commit, push, merge, migraciones ni datos de negocio creados para completar el diseño; producción sin cambios.

### Contabilidad — diseño por secciones, 23/10/2026 (solo local)

Implementación incremental de las cinco vistas. Informe de los 37 puntos, límites y pruebas: [accounting-redesign-review.md](accounting-redesign-review.md). Reutiliza el dominio existente; no se considera publicada y no añade facturación, fiscalidad ni código Nexo.

| ID | Estado y capacidad | Dependencias | Criterio de aceptación |
| --- | --- | --- | --- |
| UI-ACC-01 | Implantado local: cinco destinos y navegación de detalle | WorkspaceNavigation, gates y shell existentes | Jerarquía canónica conservada, Vista general explícita, Informes abre Balance, enlaces antiguos y ejercicio preservados |
| UI-ACC-02 | Implantado local: indicadores, grupos y gráficos desde posted | LedgerAccount/JournalLine/JournalEntry | Debe/Haber exactos; draft excluido; resultado separado de patrimonio; ausencia de movimientos no se rellena con mockup |
| UI-ACC-03 | Parcial: ecuación y balance provisional por naturaleza | Integridad del plan, aperturas y periodificación | Diferencia visible; no se presenta como definitivo ni balance estatutario; validar signo de correctoras y saldos previos |
| UI-ACC-04 | Implantado local: listado de asientos | Consultas SQL, permisos | Búsqueda/fecha/estado/tipo/cuenta/ejercicio, ordenación y paginación backend sin límite silencioso 250 |
| UI-ACC-05 | Implantado local: borradores y ficha completa | Misma entidad JournalEntry, líneas y audit log | Crear/editar en ejercicio/mes abierto, excluir de informes, validar al postear; mismo ID, número definitivo único; reintento sin duplicado |
| UI-ACC-06 | Implantado local: normalización monetaria JournalPoster | Brick Math y DECIMAL existentes | No floats al validar/normalizar escritura; HALF_UP por línea, suma exacta, negativos/no finitos/doble lado/descuadre y límite de columna rechazados |
| UI-ACC-07 | Parcial: inmutabilidad ORM y reversión | Modelos y poster existentes | No editar/borrar posted mediante endpoints/ORM; reversión trazada, original preservado, sin repetición. Pendiente protección ante SQL directo y todos los procesos externos |
| UI-ACC-08 | Implantado local: plan/ficha y acceso a gestión | LedgerAccount y ChartOfAccountsController | Cuentas reales, jerarquía/procedencia conservadas, filtros/paginación, desactivación y cuentas con movimientos protegidas; no borrar históricos |
| UI-ACC-09 | Parcial: saldos de cuentas y grupos | Sumas SQL de apuntes posted | Inicial, Debe/Haber y final coherentes por ejercicio; Mayor con orden estable y ventana antes de paginar. Pendiente agregación de padres por jerarquía, sin inferir saldo agregado de padre sin movimientos |
| UI-ACC-10 | Implantado local: Diario y Mayor de trabajo | Fuente común de apuntes | Diario incluye cada línea; Mayor exige cuenta; saldo acumulado entre páginas, fechas y filtros consistentes; detalles a página completa |
| UI-ACC-11 | Parcial: sumas y saldos de trabajo | Inicial del ejercicio y apuntes del periodo | Mostrar inicial neto, Debe/Haber y final neto exactos; incluir cuentas con inicial aunque sin movimiento del periodo; validar continuidad con aperturas |
| UI-ACC-12 | Pendiente: matriz oficial de estados PGC | Modelo normal/abreviado/PYMES aplicable y mapeo versionado de cuentas | Activo/pasivo corriente/no corriente, patrimonio y PyG explotación/financiero/impuesto; trazabilidad, sumas y casos oficiales revisados por asesoría |
| UI-ACC-13 | Pendiente: comparativas y detalle de informes | Periodos comparables con datos reales y matriz UI-ACC-12 | No fabricar ejercicio anterior ni porcentajes con denominador inválido; mismos filtros en pantalla/exportación |
| UI-ACC-14 | Pendiente: ECPN y EFE contables | Matriz y movimientos patrimoniales/clasificación de flujos | Reconciliar con balances; no sustituir EFE por gráfico bancario ni inventar movimientos |
| UI-ACC-15 | Parcial: CSV completo de apuntes contabilizados | Respuesta stream, permisos y filtros | Exportar sin límite 250, sin drafts, con periodo/cuenta/búsqueda/tipo y mitigación de fórmulas; CSV de trabajo, no libro legalizado; PDF/XLSX de estados pendientes |
| UI-ACC-16 | Parcial: libros oficiales, consulta y capacidades explícitas | Diario, Balance y libros de IVA existentes | Cinco tarjetas, pestañas mercantiles/fiscales/configuración; sin botones de generación/estado legalizado ficticios; IVA no sustituye libros mercantiles |
| UI-ACC-17 | Pendiente: generación/versiones de libros oficiales | Modelo de libro/artefacto/evidencia, empresa/ejercicio, formato aplicable, almacenamiento privado y permisos | Integridad previa, usuario/fecha/filtros/hash/versiones sin sobrescribir; inventarios/cuentas anuales completos, no un balance suelto |
| UI-ACC-18 | Pendiente: actas y socios vinculados | Documentos societarios reales y permisos | No inventar decisiones/participaciones; referencias documentales auditadas sin crear sistema societario paralelo |
| UI-ACC-19 | Pendiente: legalización verificable | Formatos, procedimiento y justificantes del Registro Mercantil | Diferenciar preparado/generado/pendiente/legalizado/incidencia; evidencia antes de legalizado; sin simular presentación |
| UI-ACC-20 | Parcial: periodos/cierre/apertura existentes preservados | AccountingPeriodManager/FiscalYearClosing/DocumentNumber | Draft bloquea cierres y se excluye de balances legacy; continuidad y apertura única requieren revisión completa de carreras y reglas; no afirmar cierre integral validado |
| UI-ACC-21 | Parcial: integraciones de facturación/tesorería/fiscal existentes | source/event, synchronizer, documentos, bancos y cálculos fiscales | Factura/abono/cobro/pago con trazabilidad sin duplicación; no sync al abrir vista. Revisar fallbacks 700/600, divisas/anticipos/naturaleza/retenciones y transferencias contables antes de ampliarlas |
| UI-ACC-22 | Pendiente: aislamiento multiempresa completo | Contexto empresa activa y company_id coherente en todo el ledger | Pruebas negativas lectura/escritura/exportación cruzada; mientras, nuevas/antiguas rutas accounting rechazan múltiples CompanyProfile con 409; no declarar segregación integral por este guard |
| UI-ACC-23 | Parcial: auditoría de cuentas/apuntes/asientos | AuditableObserver y AuditLog | Eventos de creación/cambios/reversión y draft, actor y fecha; borrado de líneas de draft auditado. Historial de libros/cierres y retención requieren circuito propio |
| UI-ACC-24 | Pendiente: ensayo multiproceso y edición obsoleta | PostgreSQL aislado, worker/barrier y contexto transaccional | Probar contador/posteo doble/reversión/close/open/reintentos source/event; detectar edición obsoleta; los tests SQLite secuenciales no acreditan concurrencia real |
| UI-ACC-25 | Pendiente: importador de asientos | Formato confirmado, preview, cuentas/ejercicio, reglas, duplicados y auditoría | No insertar sin validación y confirmación; rechazar descuadre; resultado trazado e idempotente; no simular importación |
| UI-ACC-26 | Pendiente: notas/diarios/terceros/centros y adjuntos adicionales | Contratos de detalle UI-JOURNAL, datos reales y permisos | undefined/capacidad ausente distinguida de null/[] consultado vacío; no inventar campos o documentos |
| UI-ACC-27 | Parcial: diseño, accesibilidad y validación | Componentes del shell y CSS scoped | Cinco vistas responsive, foco, etiquetas ES/EN, contraste; formularios avanzados existentes preservados; pruebas/tipos/lint/build y reporte real de fallos |
| UI-ACC-28 | Pendiente: precisión integral de servicios legacy | Campaña de casos, cálculos de cierre/plantillas/fiscal y equivalencias verificadas | Migrar floats fuera de JournalPoster sin alterar históricos; reconciliar resultado y cierres/reaperturas, no solo redondear al final |

Actualiza el alcance histórico de UI-JOURNAL-01/07/10 y de los hubs del shell: el nuevo listado tiene consulta backend y ficha completa; se conserva el acceso de gestión legacy para mapeos/cierres/terceros. La duplicación de asientos, diarios y adjuntos aún no se anuncia como disponible. Pruebas de concurrencia, dominio de libros y validación contable de estados continúan pendientes.

Verificación final: 120 pruebas relacionadas correctas (2374 aserciones), 25 comprobaciones frontend de navegación y cinco vistas verificadas a 1440/820/390 px sin desbordamiento de documento. Suite general: 848 pruebas, 839 correctas, cuatro incidencias preexistentes y cinco omitidas; no se declara toda la suite verde. Tipos/lint correctos; detalle de ES/EN/build en el informe. Sin commit/push/merge; producción sin cambios.

## UI-COMP — Empresa: diseño y administración corporativa, 23/10/2026

Referencia: imagen «ChatGPT Image 23 Oct 2026, 01_47_22» y especificación
«AREVANTES ERP — IMPLEMENTACIÓN DEFINITIVA DEL MÓDULO EMPRESA».
Implantación local en `ai/sidebar-navigation-redesign`; no publicada ni integrada
mediante commit/push/merge. Informe: [company-redesign-review.md](company-redesign-review.md).

Se reutilizan Person/Staff, el dominio laboral HR, permisos, auditoría,
CompanyProfile, datos fiscales, seguridad y herramientas administrativas. El
archivo KnowledgeDocument mantiene su función de conocimiento de IA. Al no
existir un archivo corporativo compatible, se añade un archivo mínimo separado,
privado y versionado, sin copiar documentos laborales, facturas o adjuntos previos.

| ID | Estado y alcance | Dependencias | Criterio de aceptación / verificación |
| --- | --- | --- | --- |
| UI-COMP-01 | Implantado local: Empresa navega al dashboard; hijos Personal, Documentos y Configuración | Navegación autorizada existente | Texto/icono navegan, chevron independiente, exactamente tres hijos, detalle mantiene selección; pruebas PHP/JS y revisión en navegador |
| UI-COMP-02 | Implantado local: dashboard real | Perfiles laborales, documentos autorizados, contratos y tareas existentes | No contar usuarios ni personas sin perfil como empleados activos; excluir colaboradores externos del KPI de empleados; conteo global de vencimientos independiente del preview limitado; null restringido distinto de 0 consultado |
| UI-COMP-03 | Implantado local: Personal y ficha completa | Person, HrEmploymentProfile, departamentos e historial existentes | Filtros/paginación SQL; alta transaccional sin usuario automático; número laboral único; edición con huella, conflicto 409 al quedar obsoleta; retorno conserva filtros |
| UI-COMP-04 | Implantado local: contratos, acreditaciones documentales y ausencias administrativas | HrContractChange, HrEmploymentDocument y HrLeaveRequest | Historial y documentos paginados, fechas/estado reales; no motivos/diagnósticos/adjuntos médicos en Empresa; documentos laborales de otros empleados requieren permiso sensible, incluso por enlace antiguo |
| UI-COMP-05 | Implantado local: archivo corporativo privado | Migración aditiva 2026_10_23_020000 y disco privado existente | Carga PDF/imagen/Word <=12 MB validada por contenido/extensión; metadatos, categorías, acceso restringido/administración de personal, autor, expiración; búsqueda y paginación SQL |
| UI-COMP-06 | Implantado local: versiones y trazabilidad documental | UI-COMP-05, AuditLog y SecurityEventRecorder | No sobrescribir versiones por ORM; descarga autorizada, vínculo documento/versión, hash íntegro, sin rutas de disco en DTO; bloqueo/revisión, reintento inicial idempotente; rollback de BD limpia nuevos archivos; archivar conserva historial |
| UI-COMP-07 | Implantado local: Configuración y accesos a herramientas reales | CompanyProfile y endpoints existentes con sus permisos | Editar datos corporativos sin copiar credenciales/IBAN al payload; identidad canónica; enlaces autorizados a usuarios, series, seguridad, auditoría y copias; sin exportaciones/restauraciones ficticias |
| UI-COMP-08 | Implantado local: adaptación visual y validación | Shell existente, CSS de Empresa, ES/EN | Cuatro vistas revisadas a 1440/820/390 px, ficha profesional y carga móvil; formularios etiquetados/foco, tablas con scroll interno y tarjetas móviles; tipos/lint/catálogo/build y pruebas documentados |
| UI-COMP-09 | Pendiente: contexto multiempresa integral | Empresa activa en sesión, pertenencia de HR/usuarios/almacenamiento e índices/autorización en todo el ERP | Aplicar empresa a todas las consultas, escrituras, descargas y exportaciones con pruebas IDOR; mientras exista más de un CompanyProfile, nuevas rutas Empresa bloquean con 409. No equivale a segregación global de HR legacy |
| UI-COMP-10 | Pendiente: registro estructurado de formación | Modelo aprobado de formación, emisor, realización, acreditación y permisos | Registrar curso y acreditación sin inferirlo de un PDF; caducidades consultables, auditoría y filtros SQL. Hoy solo se consultan certificados/prevención existentes y autorizados |
| UI-COMP-11 | Pendiente: carpetas y relaciones corporativas | Dominio de carpetas real y relación autorizada con empleado/proyecto/OT/cliente/proveedor | Crear/mover carpetas y enlaces sin duplicar archivos; aislar datos sensibles; validar permisos de ambos extremos y evitar referencias huérfanas; categorías actuales no se llaman carpetas |
| UI-COMP-12 | Pendiente: checklist/porcentaje verificable de configuración | Definición de criterios, denominador y evidencia por apartado | Cada estado deriva de validación real; distinguir no configurado/no consultado/no autorizado; no mostrar 85% ni conexiones activas por existir un formulario |
| UI-COMP-13 | Pendiente: conexiones y notificaciones corporativas | Catálogo de integraciones aprobado, verificaciones reales, configuración de canales y auditoría | Conectar/verificar/desconectar con permisos, errores y secretos protegidos; cambiar canales corporativos solo con backend; hoy se conservan las herramientas existentes, sin estado de salud simulado |
| UI-COMP-14 | Pendiente: archivo reforzado y ciclo de retención | Política de retención/recuperación, antivirus configurado, bloqueo de BD/almacenamiento y operaciones | Validar recuperación real y escaneo operativo; los eventos ORM impiden sobrescritura pero no sustituyen un almacén WORM ni restricciones de escritura directa SQL. No se ofrece eliminación definitiva |
| UI-COMP-15 | Pendiente: concurrencia integral entre formularios antiguos/nuevos | Unificación de bloqueos/revisión HR y CompanyProfile, pruebas PostgreSQL simultáneas | Dos sesiones reales no pierden cambios entre rutas legacy y nuevas; hoy se verifica edición obsoleta y bloqueo del flujo nuevo, no se certifica el sistema legacy completo |
| UI-COMP-16 | Pendiente: calendario/listados completos de alertas y notificaciones | Servicio común de vencimientos y política de deduplicación | Alertas ligadas al origen con permisos; no duplicar tareas al consultar; dashboard actual muestra próximos 30 días y previews acotados, total KPI global |
| UI-COMP-17 | Pendiente: revisión transversal de privacidad HR antigua | Matriz de acceso sensible y flujos HR fuera de Empresa | Revisar todos los endpoints/exports/tareas/mutaciones antiguos. Este corte protege DTO profesionales y accesos directos a fichas/documentos/lectura de ausencias; no declara una auditoría exhaustiva del ERP |

Verificación del corte: 100 pruebas dirigidas aprobadas (1165 aserciones), 30
aserciones de navegación frontend; compilación y controles frontend correctos.
Suite global: 871 pruebas, 862 aprobadas, 3 fallos y 1 error anteriores en Catálogo,
Analítica ejecutiva, identidad de proveedor y escenario de planificación; 5 omitidas.
Las últimas paginaciones se verificaron adicionalmente con la selección dirigida.
La migración fue aplicada únicamente a PostgreSQL local. No se crearon registros
de negocio de demostración en esa base; fixtures y cargas de prueba se ejecutaron
en SQLite aislado y almacenamiento temporal.

## Publicación general solicitada — 23/10/2026

El usuario autoriza publicar el diseño acumulado y continuar los detalles por
incrementos. Candidato reconciliado con `develop` y las funciones vigentes de
`main`; copia privada previa verificada y tablas nuevas protegidas frente a
API pública. Ver [registro de lanzamiento](release-general-redesign-2026-10-23.md).
Las limitaciones de UI-COMP y de cada sección siguen abiertas; la publicación
no las convierte en capacidades implantadas. Confirmación productiva pendiente
del despliegue y smoke tests, sin datos locales de demostración.

## 2026-10-23 — Instancia local única de desarrollo

Se unifica la revisión local de este trabajo en `http://localhost:8000`, servida
por la copia de este chat, con las plantillas de instalaciones de propuestas.
Se detiene el servidor de la copia anterior; no quedan servidores de aplicación
en 8001 ni 8023. Vite usa 5173 únicamente como auxiliar de recarga automática.
`./scripts/dev-local.sh` fija ambos puertos y rechaza arrancar otra instancia si
están ocupados. El criterio queda registrado en `AGENTS.md` para los siguientes
cambios. Las bases de otras copias no se borran ni se mezclan.

Verificación local: `/login` devuelve 200, el formulario de nueva propuesta abre
en el navegador con las cuatro plantillas de demostración y el proceso de
arranque queda separado de la sesión de comandos. El trabajo continúa local;
no implica publicación ni integración automática de otras ramas.

## 2026-10-23 — Plantillas de instalaciones para propuestas

Implantado el guardado, actualización y eliminación de instalaciones predefinidas
con permiso `manage-quotes`. La creación/edición de propuestas permite consultar
sus líneas y añadirlas manteniendo las existentes. Se copian precios con tres
decimales, IVA incluido, descuentos, opciones y componentes anidados con nuevos
identificadores; las propuestas existentes quedan independientes de la plantilla.
No se guardan datos de cliente/proyecto en la plantilla ni se generan documentos
al guardarla. La migración crea una tabla nueva sin modificar presupuestos.

Verificación: 915 pruebas correctas, seis omitidas, TypeScript, ESLint, Pint y
build. Ensayo en navegador: plantilla solar de 12 paneles, ajuste a 14 y guardado
de borrador y nueva plantilla, conservando las 12 unidades de la original.
Los ejemplos/precios y usuario demo se restringen a local/testing mediante un
seeder explícito. La publicación autorizada se tramita por PR a main y se valida
con el monitor de Laravel Cloud y comprobaciones de rutas, esquema y assets.

## 2026-10-23 — Habilidades técnicas mediante casillas

Se sustituye la introducción de códigos de habilidades por una lista de casillas
con nombres legibles en perfiles de técnicos y en nuevas plantillas de trabajo.
El catálogo reúne las capacidades estándar y las ya utilizadas en perfiles,
plantillas y órdenes, preservando las habilidades personalizadas. Los códigos
internos permanecen estables para mantener las asignaciones existentes.
Los avisos de asignación y la lista de plantillas muestran los nombres legibles.
Desmarcar todas las casillas vacía correctamente la lista del técnico. Se conservan
los permisos de gestión de instalaciones y las comprobaciones de disponibilidad.

Verificación: 12 pruebas relevantes / 66 aserciones, tipos, ESLint y revisión en
navegador de selección y guardado de Electricidad e Instalaciones solares en el
usuario ficticio local. Sin migraciones ni cambios a perfiles de producción
como parte de la publicación.

## Menú móvil — 23/10/2026

| ID | Estado | Dependencias | Criterio de aceptación / evidencia |
| --- | --- | --- | --- |
| UI-MOB-NAV-01 | Implantado local en 8000 | Radix Sheet y auth.navigation existentes | Panel fixed visible sobre overlay; cierres X/Escape/exterior/navegación, foco y scroll restaurados; navegación y permisos existentes. Ver mobile-navigation-review.md; 14 pruebas frontend y 11 pruebas de permisos (515 aserciones), tipos/lint/build correctos |
| UI-MOB-NAV-02 | Pendiente validación en Safari iPhone y modo instalado | iPhone físico o simulador iOS disponible y sesión autorizada | Repetir aperturas, navegación, scroll, rotación y barras Safari expandidas/contraídas; controles fuera de safe areas y sin bloqueo residual. Pruebas a 320/390/820/1440 px en navegador de escritorio no equivalen a esta validación |

No se añaden capacidades de negocio ni se duplican catálogos de rutas. Este corte
permanece local y no modifica el sidebar desktop aprobado.

## PWA adaptativa iOS / Android — 23/10/2026

El nuevo corte es local en 8000 y conserva el trabajo anterior. La corrección
anterior del drawer sí se publicó como v2026.10.23.4 (f79866655e90b34c491c261158d8c747808ac9b6);
el rediseño PWA posterior no forma parte de ese despliegue.

| ID | Estado | Dependencias | Criterio de aceptación |
| --- | --- | --- | --- |
| UI-PWA-01 | Implantado local: shell móvil y cinco destinos autorizados | Inertia, auth.navigation, Radix y shell existentes | Una barra inferior, Menú completo buscable, grupos y favoritos reales, cabecera sin drawer principal; historial/retroceso de Inertia y escritorio conservado |
| UI-PWA-02 | Implantado local: Inicio financiero, Agenda y detalles | FinancialOverview, OperationsWorkspace y fichas existentes | Métricas sin demo; eventos cronológicos con origen/rango/zona horaria y enlaces; vistas táctiles y tablas de evolución legibles; fichas a una columna y vuelta contextual |
| UI-PWA-03 | Implantado local: búsqueda, cuenta y acciones disponibles | GlobalSearch, selector corporativo y QuickCreate existentes | Cancelación de consulta obsoleta, agrupación/filtro/error, datos de cuenta reales, acciones solo autorizadas, hoja Radix y logout con vaciado de prefetch/historial cifrado |
| UI-PWA-04 | Implantado local: manifest/caché/actualización | Manifest y worker existentes, iconos corporativos aprobados | ID estable, Inicio como arranque; solo aviso offline e iconos en CacheStorage; datos privados/escrituras siempre red; activación explícita sin recarga automática; bloquear actualización si hay formulario abierto |
| UI-PWA-05 | Pendiente: bandeja completa de notificaciones | Endpoint paginado personal, read individual, prioridades reales, autorización y pruebas IDOR | Todas/no leídas/importantes y contador total real; no inferir prioridad ni total desde preview limitado. Hoy se reutilizan los últimos cinco avisos no leídos y marcar todos; contratos aditivos en types/mobile.ts |
| UI-PWA-06 | Implantado local: crear tarea operativa personal | Endpoint /operations/activities y permiso manageOperations existentes | Hoja móvil con título, vencimiento, prioridad y asignación al usuario actual; procesamiento/errores del backend y bloqueo sin conexión. No hay otro sistema de tareas; asociaciones avanzadas en el formulario existente de Operaciones |
| UI-PWA-07 | Pendiente: Web Push | Suscripciones por usuario/dispositivo, VAPID/servicio, revocación/logout y consentimiento contextual | Alta/baja tras gesto explícito y verificación de entrega; iOS Home Screen y Chrome Android real, sin prometer entrega garantizada. No solicitar permisos automáticamente |
| UI-PWA-08 | Pendiente: icono maskable certificado | Recurso corporativo aprobado con zona segura verificada | Máscaras Android no recortan la marca; se conservan iconos any y apple-touch-icon, sin declarar maskable un archivo no verificado |
| UI-PWA-09 | Pendiente validación en dispositivos reales | iPhone/Safari y Android/Chrome, instalación y sesión autorizada | Safe areas, teclado, rotación, gestos/retroceso, logout+atrás, pérdida de conexión y actualización en modo instalado. Emulación de tamaño desktop no equivale a estas pruebas |

| UI-PWA-10 | Pendiente: medición y ajuste de rendimiento en dispositivo | Dispositivos reales, métricas de carga y revisión de chunks existentes | Medir Inicio/Agenda y formularios con red móvil; separar gráficos pesados si la medición lo exige. Continúa el aviso previo de chunks >500 kB; no se añade una dependencia de animación ni se afirma rendimiento nativo |

Evidencias y alcance de cada pantalla en `docs/pwa-native-review.md`. No se crea
otra aplicación, otra entidad calendario ni caché de operaciones privadas.

### Estabilización posterior de la PWA — E-01 / E-02 (23/10/2026)

| ID | Estado | Dependencias | Criterio de aceptación / evidencia |
| --- | --- | --- | --- |
| UI-PWA-E01 | Corregido local; pendiente certificación en teléfonos | Form Inertia, Dialog/Sheet Radix y endpoint operativo existentes | Cierre limpio directo; cambios requieren Seguir editando/Descartar; cancelar conserva título/fecha/prioridad/errores; reset solo al descarte o éxito. Botón/Escape/exterior/retroceso protegidos; guard de petición/doble envío. 10 pruebas frontend nuevas y 2 backend; recorrido de cierres real en viewport móvil. Sin persistencia del borrador ni cambios de negocio. |
| UI-PWA-E02 | Corregido local; pendiente VoiceOver/TalkBack | Foco del shell móvil y retroceso Inertia | Tras Menú → retroceso nativo, foco en BUTTON Menú comprobado. Confirmación enfoca Seguir editando; cancelar devuelve foco a la hoja. |
| UI-PWA-QA | Propuesta preparada, infraestructura NO creada | Aprobación, presupuesto, barrera de ingreso verificada, corte Git autorizado, recursos QA aislados y TLS | Aplicación QA separada sin recursos/secretos productivos, datos sintéticos y cuentas por rol; prueba iPhone/Android normal e instalada, red lenta/errores/sesión/actualizaciones. Detalles y límites en docs/pwa-e01-correction-and-staging-proposal.md. |

Auditoría QA privada (23/10/2026): `docs/pwa-private-staging-execution-plan.md`
y fotografía SHA-256 de los 40 archivos pendientes en
`docs/pwa-qa-source-inventory.json`. Cloud confirma Basic Auth en edge para
Growth+; plan contratado pendiente de verificar en Billing. No se confirma
allowlist de entrada. Propuesta: aplicación independiente, PostgreSQL y bucket
QA exclusivos, sesiones/cache database, sin workers/scheduler/integraciones.
Infraestructura, cambio de plan, corte Git y publicación siguen sin autorizar.

### Publicación directa PWA autorizada — 24/10/2026

El usuario autoriza llevar el corte PWA actual a producción sin crear staging.
Se prepara desde main en una copia aislada con E-01/E-02 y los archivos nuevos,
conservando el trabajo local y el hotfix anterior. Sin migraciones nuevas ni
infraestructura adicional. Las validaciones físicas de UI-PWA-09 y las demás
capacidades pendientes continúan abiertas. Evidencia de preparación y límites
en `docs/pwa-production-release.md`; el éxito se confirma en Cloud tras CI.


### Órdenes de trabajo: contenido cortado bajo el calendario (2026-10-24)

- Implantado en local: listado y detalle apilados hasta pantallas amplias (2xl), columnas sin anchura mínima intrínseca y desplazamiento horizontal limitado a cada tabla. Cabecera del detalle adaptable a varias filas.
- Verificación: TypeScript y ESLint correctos. Vista móvil comprobada con una orden ficticia local; pendiente publicación en producción.
- Criterio de aceptación: listado y detalle legibles sin solapamientos ni contenido cortado en la división, manteniendo accesibles las acciones y el desplazamiento de tablas.


### Cierre de órdenes: consulta de evidencias compatible con PostgreSQL (2026-10-24)

- Corregido el orden heredado por fecha en la consulta agrupada de evidencias, que causaba un error 500 al completar una orden en producción. Las validaciones de firma, fotos, checklist y materiales se conservan.
- Verificación: 10 pruebas / 85 aserciones correctas; regresión falla sin el arreglo; consulta corregida probada en PostgreSQL de producción sin modificar la orden. Publicación pendiente.

## Recorrido de captación a instalación y cierre — 24/10/2026

Estado: versión local revisada y publicación autorizada por el usuario el 24/10/2026; despliegue en preparación, todavía sin confirmar. Se conserva una única instancia http://localhost:8000 y la base SQLite local de demostración; PostgreSQL se usa en bases desechables separadas para pruebas. Auditoría y reglas detalladas en [customer-installation-journey-review.md](customer-installation-journey-review.md).

| ID | Estado y alcance | Dependencias / decisión | Criterio de aceptación |
|---|---|---|---|
| JOURNEY-01 | Implantado local: captación web por email o teléfono, resolución por teléfono y deduplicación PostgreSQL | Person, Opportunity, resolver, consentimiento y SLA existentes | Un contacto sin email entra; falta de ambos canales se valida; reintentos no duplican el mismo interés |
| JOURNEY-02 | Implantado local: aceptación en papel | Workflow y QuoteStatusHistory ampliado, almacenamiento privado y gate manage-quotes | Fecha, firmante, actor, motivo, versión y justificante; validación de vigencia en fecha real de firma; sin duplicar anticipo ni emitir factura |
| JOURNEY-03 | Implantado local: proyecto sin programación obligatoria y reutilización de visita/proyecto | Vínculos reales de oportunidad y actividades; bloqueo de presupuesto y oportunidad | Sin fecha/técnico no se crea visita; vínculo ambiguo o proyecto incompatible se rechaza; dos peticiones simultáneas comparten proyecto |
| JOURNEY-04 | Implantado local: recorrido compartido en oportunidad y proyecto | Servicios de CRM, presupuestos, operaciones, inventario y finanzas actuales | Estados independientes, responsable cuando consta, siguiente acción autorizada y enlaces con contexto; no disponible y sin registrar diferenciados |
| JOURNEY-05 | Implantado local: preparación de orden sin anticipo y control común de ejecución | FinancialClearanceGuard, TechnicalExecutionGuard y TechnicianSchedule | Se permite preparar sin reservar material; la ejecución mantiene anticipo, habilidades, disponibilidad, ausencias y validación técnica; dispensa administrativa motivada |
| JOURNEY-06 | Implantado local: claridad de cobro y emisión | Hitos y contabilidad existentes conservados | Cobro no emite automáticamente; fechas de borrador no se muestran como emisión; cantidades editadas respetan cobros y total contratado |
| JOURNEY-07 | Implantado local: materiales con estados separados, aviso de clasificación y aprovisionamiento por proyecto | Catálogo y componentes; validación técnica de necesidades | Necesario, pedido, recibido neto, reservado, consumido y disponible se distinguen; stock no utilizable no figura disponible; no duplicar aprovisionamiento entre órdenes |
| JOURNEY-08 | Implantado local: corrección del almacén de recepción | Ledger, series, reservas, GoodsReceipt y auditoría existentes | Traslado compensatorio único, cantidades originales conservadas, reintentos seguros; salidas posteriores/material reservado o series no disponibles bloquean la corrección |
| JOURNEY-09 | Implantado local: distinción de plantillas | QuoteTemplate y WorkOrderTemplate existentes | Creación comercial visible y separada de habilidades/checklists técnicos; actualizar plantilla no cambia propuestas existentes |
| JOURNEY-10 | Implantado local: ejecución, entrega y cierre separados | Confirmación humana de entrega; tareas explícitamente obligatorias; revisión económica | Varias órdenes contempladas; una visita no hace retroceder ejecución; cierre y reapertura auditados con revisión entera contra decisiones simultáneas |
| JOURNEY-11 | Implantado local: excepción al cierre económico aprobada por el usuario | Permiso de administración, autorización expresa y motivo obligatorio | Cierra con pendientes económicos conservados y visibles; registra actor, fecha, motivo, importes y facturas pendientes. No omite requisitos de ejecución/entrega. Pruebas de autorización, motivo, auditoría y conservación de documentos aprobadas |
| JOURNEY-12 | Pendiente: clasificación histórica de tareas y conceptos libres | Revisión por una persona responsable; posible revisión de presupuesto aceptado | No inventar que una línea libre es material ni que una tarea histórica acredita legalización; avisos y revisión visibles |
| JOURNEY-13 | Pendiente: volumen alto, calendario laboral completo y recursos colectivos | UI-OPS-02/03/11, cuadrillas/vehículos, paginación de recursos | No inferir disponibilidad efectiva de calendarios inexistentes ni certificar preparación por datos incompletos |

Verificación local completada: suite general 938 aprobadas / 8 omitidas (14.362 aserciones); PostgreSQL aislado 43 aprobadas / 443 aserciones y concurrencia con conexiones independientes 2 aprobadas / 16 aserciones; compras/recepciones 11 aprobadas / 172 aserciones; TypeScript, ESLint, Pint y compilación correctos. Revisión visual escritorio 1440 px y móvil 390 px, incluida aceptación en papel, creación sin fecha/técnico, bloqueo de cierre y corrección en compras. Detalle, límites y enlaces de revisión en `docs/customer-installation-journey-review.md`. Regla económica de cierre confirmada: excepción administrativa expresa y motivada. No se han modificado datos ni ejecutado acciones en producción.


Actualización de cierre económico (24/10/2026): decisión del usuario confirmada. Administración puede autorizar expresamente una excepción económica con motivo obligatorio. Se conservan cobros y facturas pendientes y su visibilidad; la auditoría registra actor, fecha, motivo e importes/documentos de la decisión. La excepción no omite órdenes o documentación obligatoria ni emite facturas o registra cobros. Implantado solo en local. Sustituye el criterio económico provisional anterior.


### CRM: apertura de oportunidades con proyecto vinculado (25/10/2026)

- Error reproducido localmente y confirmado con una consulta de lectura en producción: la relación de instalación del CRM solo cargaba campos de identidad. El recorrido leía requisitos, estado económico y revisión ausentes, y fallaba al formatear `updated_at`.
- Corrección: el recorrido recupera el proyecto persistido completo antes de evaluar sus estados; no se oculta la ausencia de datos con valores por defecto. Sin migraciones ni cambios en documentos o cobros.
- Regresión HTTP: abrir oportunidad con propuesta aceptada y proyecto vinculado debe responder 200 y conservar requisitos, revisión, fecha de actualización, entrega y cierre reales. La prueba falla con el código anterior; incluye acceso a la propuesta vinculada.
- Estado: corregido localmente; pruebas y despliegue del hotfix en preparación.

## Comercial Móvil 01 — Candidata 01D / integración 01E (26/10/2026)

Corte aprobado para preparar PR desde main, sin publicación productiva. Se integra
exclusivamente el alcance y las correcciones descritos en
[commercial-mobile-release.md](commercial-mobile-release.md), conservando los
contratos, permisos, formularios, cálculos y PDFs existentes. No se copia el roadmap
concurrente completo ni se incorporan sus otros cambios.

| ID | Estado / capacidad real | Dependencias | Criterio de aceptación |
|---|---|---|---|
| CM-01 | CRM, Clientes y Presupuestos adaptados a móvil; candidato aprobado | Backend y permisos existentes | Tarjetas/fichas y formularios utilizables, datos reales, sin acciones sin autorización |
| CM-R01 | Corregido en candidata: Menú → Volver conserva borrador y contexto | Historial Inertia y guardas existentes | Volver al mismo formulario mantiene valores, sin descarte y con foco recuperado |
| CM-R02 | Corregido en candidata: continuidad 1023/1024 y hoja de tareas | Shell estable y diálogos existentes | Una sola instancia del formulario, valores/errores conservados y cierre correcto tras Adelante en escritorio |
| CM-VERIFY | 01D: 50 frontend, 90 backend/1633 aserciones, build/tipos/lint y 70 comprobaciones de viewport correctos | Corte SHA-256 documentado; CI de la futura PR | Repetir controles sobre el commit de integración y revisar CI antes del merge |
| CM-DEVICE | Pendiente: iPhone/Android físicos, teclado, safe areas, accesibilidad y actualización | Entorno HTTPS de pruebas autorizado y datos sintéticos | Recorridos de instalación/navegación/formularios/sesión/actualización sin pérdida accidental de trabajo |
| CM-SLOW | Pendiente: guardado válido con latencia y doble toque en dispositivo | Entorno de prueba y herramientas de red | Un único guardado, errores y borrador conservados; guardas automatizadas ya verificadas |
| CM-I18N | Deuda preexistente: 79 cadenas; no aumentada por el corte | Trabajo de traducción independiente | Resolver en fase propia sin mezclar cambios ajenos a esta integración |

Las tarjetas CRM distinguen pipeline cargado de listado paginado; Tabla permite
recorrer resultados. No se fabrican registros ni etapas. La ausencia de una
capacidad pendiente no se representa como un dato consultado vacío. Publicación,
merge, manifest, service worker e infraestructura requieren su autorización aparte.

### Iconos de PWA y aplicación web — 26/10/2026

- UI-PWA-ICONS-01 — Implantado en código local: nueva identidad facilitada por el usuario. `Icon-iOS-Default-1024@1x.png` origina los PNG opacos de Apple de 180, 167 y 152 px; el SVG proporcionado origina el favicon vectorial, el ICO de 16/32/48 px y los iconos Android de 192/512 px. El SVG conserva el dibujo visible, convierte los colores Display P3 a sRGB y elimina el bitmap oculto por el fondo opaco. No se cambia el logotipo de la navegación interna.
- Android dispone además de un icono de 512 px con `purpose: maskable`, fondo opaco y la marca dentro de la zona circular segura. Se actualizan el manifiesto, los enlaces Apple/favicon y la versión de caché pública del service worker; se mantiene la activación de actualizaciones por el usuario.
- Verificación: 9 pruebas de PWA y navegación aprobadas; dimensiones y opacidad de los seis PNG, resoluciones del ICO y zona segura del icono adaptable comprobadas. Revisión visual de Apple, Android y máscara circular en `output/icons/preview.png` (artefacto local, no versionado).
- Pendiente — UI-PWA-ICONS-02: publicación y comprobación de instalación real en iPhone/iPad y Android. Dependencias: desplegar este corte y comprobar cómo cada dispositivo actualiza el icono de instalaciones anteriores. Criterio de aceptación: favicon nuevo en navegador y nueva marca en pantalla de inicio, sin recortes de la A ni la línea verde. Una instalación existente puede conservar el icono anterior hasta que el sistema lo actualice o se reinstale el acceso.
- Las variantes nativas Clear/Tinted y watchOS del export no se anuncian como disponibles: esta aplicación sirve una PWA, sin catálogo nativo de iconos de Apple. Se usa la variante estándar mediante los enlaces `apple-touch-icon` admitidos por Safari.
- Estado: publicación en producción autorizada el 26/10/2026; integración del cambio sobre main y despliegue en preparación. Verificación HTTP remota y validación física de instalaciones existentes pendientes.

### PDF de presupuestos: cabecera corporativa única — 26/10/2026

- PDF-QUOTE-HEADER-01 — Corregido en la copia local: `pdf.quote` combinaba el `header` fijo de Dompdf con una tabla `continuation-header` que volvía a imprimir logo, referencia y versión al empezar la composición de la primera partida. Solo esa página recibía las dos cabeceras.
- Solución estructural: se elimina del HTML la tabla redundante y su CSS. El salto previo a la composición se conserva en `scope-details-start`, independiente de la cabecera. El encabezado fijo ya incluye referencia y versión y sigue siendo el único responsable de la identidad en todas las páginas. Sin cambios en SVG canónico, tipografía, colores, márgenes, líneas divisorias, pies, cálculos, condiciones ni autorizaciones de exportación.
- Regresión: cuatro casos con presupuestos cortos, composición y tablas extensas con saltos automáticos. La prueba cuenta los frames realmente pintados por Dompdf por página (cabecera, logotipo y pie), verifica ausencia de la continuación redundante y que las partidas y los importes persistidos no cambian. Con la plantilla original fallan los dos casos con composición (dos logos en las páginas 2/5); con la corrección pasan los cuatro.
- Verificación: 15 pruebas de `QuotePdfTest`, `QuoteCompositionTest` y `QuoteOptionSelectionTest` aprobadas, 145 aserciones; Pint y `git diff --check` correctos. PDF sintético principal de cinco páginas en `output/pdf/quote-20-components.pdf`, inspeccionado visualmente; una cabecera/pie por página, numeración correcta y texto dentro de los límites. La primera página es idéntica píxel a píxel a la original. La comparación de todos los textos antes/después solo elimina la referencia y el texto de la cabecera redundante; importes, IVA, partidas y condiciones permanecen iguales. Evidencia local en `output/pdf/validation.json` (no versionada).
- Fuente disponible: el nombre solicitado `PRE-2026-00006-sin-marca.pdf` no existía en la ruta indicada. Se revisó el `PRE-2026-00006.pdf` del Escritorio: versión 3, tres páginas y el mismo defecto en la segunda página. No se modificó el archivo del usuario ni ningún dato productivo.
- PDF-QUOTE-HEADER-02 — Limitación de validación: los ejemplos mínimos de la plantilla vigente, incluso sin partidas, paginan a dos páginas al conservar todos sus bloques. No se presenta como verificado un presupuesto completo de una página ni se compacta o rediseña la plantilla para forzarlo. Pendiente disponer de un ejemplo real de una página para ampliar esa comprobación específica; la unicidad del encabezado se prueba en cada página renderizada.
- Estado: implantado y verificado localmente sobre main; publicación en producción autorizada por el usuario. Preparación de PR, CI y despliegue; la verificación productiva se registrará tras confirmar su éxito.
## Operaciones Móvil 02 (26/10/2026)

Estado: implementación en checkout independiente desde main `dc7074e`, pendiente de publicación. No se modifica producción, Comercial, identidad, manifest, worker ni Cloud.

| Capacidad | Estado y dependencia | Criterio de aceptación |
|---|---|---|
| Inicio y órdenes móviles | Implantado: resúmenes reales, Mis trabajos, búsqueda y filtros existentes, tarjetas y escritorio conservado | Técnico solo consulta órdenes autorizadas; estado/fechas/consulta mantienen el contrato del backend |
| Ficha y ejecución | Implantado: instrucciones, observaciones, ubicación registrada, checklist, transiciones, temporizador/partes y adjuntos privados | No se omiten firma, checklist, evidencias, autorización por registro ni reglas de cierre |
| Formularios y agenda | Implantado: guardas publicadas reutilizadas, bloqueo síncrono de envíos, errores/valores conservados y retorno seguro a vista/fecha original | Menú → Volver, descarte y 1023/1024 mantienen una sola instancia y el borrador |
| Prioridad propia de orden | No disponible en el contrato/modelo de orden; no se deduce del tipo ni de la actividad asociada | Definir origen y semántica autorizados antes de añadir campo y filtro |
| Llamada/email directo | Pendiente de proyección autorizada y validada de contactos de cliente; se conserva acceso a su ficha | Mostrar enlaces solo con datos reales válidos y permisos adecuados |
| Múltiples técnicos | El contrato operativo usa un responsable asignado; no se fabrica un equipo | Definir asignaciones múltiples y autorización antes de ampliar la proyección |
| Evidencias especializadas | Fotos/PDF privados disponibles; clasificación documental y firmas siguen en gestión existente | La carga móvil no publica ni certifica automáticamente; ampliaciones reutilizarán requisitos/documentos existentes |
| Gestión avanzada heredada | Accesible por enlaces existentes; no se reconstruyen sus formularios administrativos en esta entrega | Migrar sus controles solo con revisión de contratos y guardas de cada formulario; no afirmar protección nueva en esa pantalla |
| Verificación física | Pendiente iPhone/Android instalados: teclado, cámara mediante selector de archivos, safe areas y lectores de pantalla | Recorrido con datos sintéticos en HTTPS autorizado; no solicitar ubicación/cámara anticipadamente |

Verificación y límites de esta entrega: [operations-mobile-02.md](operations-mobile-02.md). El backend de partes acepta kilometraje nullable pero la columna existente es no nula: el nuevo formulario normaliza vacío a cero, probado con guardado real en SQLite QA. No se alteró la API ni el esquema; revisar coherencia de esa validación en una corrección de backend independiente si se amplía su uso.

## Anulación trazable de cobros de clientes — 28/10/2026

Implementación y verificación local terminadas; publicación autorizada por el propietario, pendiente de comprobar el deployment efectivo. Integrada en el detalle del cobro de Facturación, accesible desde Tesorería, sin módulo nuevo.

- Administrador con permisos efectivos de administración, gestión de instalaciones y Tesorería; motivo obligatorio, confirmación expresa, revisión y clave idempotente. Conserva cobro original, actor, fecha UTC, motivo y enlaces contables.
- Reutiliza JournalPoster: contrapartida de las líneas originales en su fecha/periodo abierto; también revierte la imputación 438→430 de anticipos ya facturados. No modifica asientos contabilizados ni genera devoluciones bancarias. Recalcula cobrado, saldo, factura y anticipo mediante servicios existentes.
- Bloquea cobros conciliados o procedentes del banco, ejercicios/periodos cerrados, declaraciones preparadas/presentadas y asientos previamente revertidos o incoherentes. La corrección bancaria de estos cobros queda fuera de este incremento; no se deshacen conciliaciones automáticamente.
- Excluye anulaciones de proyecciones activas de Facturación, Tesorería, cierres e indicadores; conserva el acceso histórico desde factura/asientos. Evita borrar el documento padre con historial de cobros anulados y repetir la creación con una clave anulada.
- Migración aditiva `2026_10_28_171540_add_cancellation_history_to_sales_document_payments`: cinco columnas anulables, claves foráneas y unicidad de la clave de anulación; no reescribe histórico. Down bloqueado si hay anulaciones.
- Verificado: regresión económica PostgreSQL17.6 (102 pruebas/1654 aserciones); tres carreras reales en dos procesos (28 aserciones), comprobación final de cobros/traducciones (18 pruebas/99 aserciones), suite general1055 aprobadas/49 omitidas. Tipos, lint de TSX afectados, ES/EN, build y estilo revisados. Pruebas solo con datos sintéticos. La carrera se ejecuta aislada por su preparación destructiva de la base de pruebas marcada.
- Criterio de cierre: migración única verificada, deployment del commit selectivo, rutas200 y guardas OPS/colas históricas intactas. Workers, scheduler e integraciones no se activan.

## Proyectos e Instalaciones Móvil 03 — 28/10/2026

Estado: implantado en checkout independiente, pendiente de autorización de publicación. Ver [informe](projects-mobile-03.md).

| Capacidad | Estado / dependencia | Criterio de aceptación |
|---|---|---|
| Listados y fichas móviles | Implantado: tarjetas hasta 1023 px, filtros existentes y tablas desde 1024 | Sin desbordamientos en siete viewports, contratos y permisos conservados |
| Técnica por servicio | Implantado: proyección aditiva de campos registrados; ausencias explícitas | Sin estimaciones presentadas como hechos ni datos FV en otros servicios |
| Navegación proyecto/instalación/orden/Postventa | Implantado: destinos existentes y retorno local saneado | Orden vuelve a pestaña, filtros y página de su origen sin admitir URLs externas |
| Formularios y diálogos | Implantado: guardas publicadas adaptadas a Inertia Form | Descarte confirmado, valores/errores conservados, una petición por envío |
| Redes | Pendiente de contrato técnico específico autorizado; tipo/notas existentes conservados | Definir campos, catálogo y permisos antes de añadir controles; no inferirlos de FV |
| Dispositivos físicos | Pendiente iOS/Android en HTTPS autorizado | Instalación, teclado, safe areas y lectores comprobados en dispositivos reales |

Verificación local: 78 pruebas frontend, 40 backend (764 aserciones), build/tipos/lint/i18n y 91 comprobaciones de viewport satisfactorias. No publicado.


## Conciliación bancaria y resolución de discrepancias — 29/10/2026

Implementado y verificado localmente; publicación autorizada pendiente de comprobar el deployment efectivo. Amplía Bancos y conciliación, sin crear módulos paralelos.

- Filtros, pendientes bancarios y ERP paginados, sugerencias explicables y búsqueda manual. Las sugerencias no ejecutan conciliaciones ni generan cobros, pagos o ajustes.
- Asignaciones parciales N:M con importes pendientes, validación de cuenta, divisa, estado y periodos; transacciones, locks, revisión e idempotencia. Confirmación y motivo obligatorios.
- Desconciliación con permiso administrativo específico, motivo, confirmación e historial conservado; revierte únicamente la reclasificación contable asociada. Conserva el cobro/pago original. Su anulación sigue siendo una acción separada.
- Discrepancias clasificadas y documentadas sin inventar movimientos para cuadrar diferencias. Operaciones originadas desde el propio banco permanecen protegidas frente a la desconciliación hasta disponer de una corrección contable específica.
- Migración propia aditiva en columnas, sin reescritura histórica; sustituye unicidad 1:1 por pares activos únicos para admitir parciales e historial. Requiere mantenimiento coordinado y ejecución explícita de ese único archivo. Rollback automático bloqueado; recuperación mediante corrección hacia delante revisada.
- Fechas nuevas de confirmación/corrección en UTC con presentación Europe/Madrid; las fechas históricas ambiguas no se convierten en instantes supuestos.
- Verificación: suite general 1.071 aprobadas/50 omitidas; PostgreSQL17.6 económico 103 pruebas/1.462 aserciones; cuatro carreras reales en dos procesos (42 aserciones). Tipos, lint afectado, traducciones, compilación y Pint aprobados. Datos sintéticos; sin pruebas económicas en producción.
- Criterio de cierre: commit selectivo, migración única sin cambios en columnas históricas, SHA efectivo y rutas privadas verificadas. Colas históricas, workers, scheduler e integraciones permanecen intactos/desactivados.
## Almacén y Compras Móvil 04 — 29/10/2026

Estado: implantado localmente en checkout independiente; no publicado. Ver [verificación y límites](supply-mobile-04.md).

| Capacidad | Estado / dependencia | Criterio de aceptación |
|---|---|---|
| Catálogo, stock, necesidades, reservas y compras móviles | Implantado sobre contratos existentes | 119 comprobaciones responsive, tablas desde 1024 y permisos conservados |
| Entrega, consumo, devolución y recepción parcial | Implantado con confirmación, guardas y servicios existentes | Una operación por confirmación, errores preservan valores y trazabilidad sin doble descuento |
| Navegación instalación/orden/materiales | Implantado con enlaces mínimos y retorno saneado | Filtros y origen conservados, destinos externos rechazados |
| Preparación y entregas pendientes | Pendiente de contrato de estados, permisos y transiciones | Definir backend autorizado antes de mostrar cifras o acciones; no confundir traslado registrado con pendiente |
| Restricción individual por almacén | Pendiente de modelo ACL autorizado; gates actuales respetados | Definir asignación y políticas de lectura/escritura antes de exponer filtrado por usuario |
| Idempotencia de reservas entre pestañas/reintentos independientes | Pendiente de contrato servidor; guardas locales y bloqueos existentes conservados | Misma clave/reintento devuelve misma reserva sin duplicar; definir alcance y pruebas concurrentes antes de modificar esquema |
| Validación física y concurrencia adicional | Pendiente iOS/Android HTTPS y ensayo PostgreSQL aislado | Verificar teclado, lectores, instalación/caché y carreras sin afectar producción |

Verificación: 85 frontend, 49 backend/1036 aserciones, build/tipos/lint/i18n/Pint correctos. Sin migraciones ni cambios de infraestructura o reglas económicas.


## Conciliación bancaria publicada — 29/10/2026

Publicado y verificado: commit `093845b4a48f5f7fce80c23c75fb0824d3b74b06` (funcionalidad `d77adcc` y ajuste de fecha fiscal), deployment `depl-a318af86-d059-4b81-ba26-76f66a677f25`, finalizado a las 09:58:17 Europe/Madrid. [Evidencia](bank-reconciliation-publication-2026-10-29.json).

- Bancos y conciliación incorpora filtros, pendientes ERP, búsqueda y sugerencias explicables, conciliaciones parciales N:M, discrepancias e historial. Confirmación, motivo, permisos, revisión, locks e idempotencia; sin conciliación automática ni movimientos ficticios.
- Desconciliar conserva el cobro/pago y revierte únicamente su reclasificación bancaria. Operaciones originadas desde el banco siguen protegidas hasta disponer de corrección contable específica. Anular cobros es una acción separada.
- Migración propia aplicada251→252 bajo mantenimiento; históricos sin reescritura, columnas originales de nueve tablas económicas idénticas por hash. Nuevos instantes en UTC; no se inventan offsets históricos. Mantenimiento retirado.
- Suite general1.071 aprobadas/50 omitidas; PostgreSQL17.6 económico103 pruebas/1.462 aserciones; cuatro carreras reales/42 aserciones; ajuste fiscal final22 pruebas/263 aserciones en ambos motores. Tipos, lint, traducciones, build y Pint correctos. Escritorio/móvil con datos sintéticos y red interceptada; no se han probado acciones económicas sobre producción.
- GET autenticados de conciliación, candidatos, cobros, Finanzas, factura y asiento200; /up y /login200, acceso bancario anónimo302. Fuentes efectivas verificadas. El lote remoto agotó su tiempo y se sustituyó por comprobaciones separadas aprobadas. Sin archivos de logs de aplicación disponibles en el contenedor; monitor de deployments sin errores y rutas afectadas sin500.
- Seis jobs históricos intactos:3/4/5 cuarentena y1/2/6 default; tres trabajos nuevos7/8/9 también conservados pendientes. Ninguno ejecutado o reservado. Workers, scheduler, integraciones OPS, push-to-deploy y migraciones automáticas desactivados. Backups, retención y originales documentales no modificados.

Cierre verificado. No se inicia conciliación automática, Nexo ni ECO-03.


## ACC-01 — Control del plan de cuentas y rectificaciones (29/10/2026)

- Estado: publicado y verificado en producción el 29/10/2026. Código `26abc366b98f2bb5ed4db27a69518c3a41376958`; deployment `depl-a31942d0-2fdf-4b92-bdd1-4ae32d544e9a` succeeded.
- Implementado: gestión y usos de cuentas, asignaciones expresas futuras, jerarquía configurable, conceptos ES/EN, borradores equilibrados, anotaciones y ajustes trazables/idempotentes, búsqueda del diario en servidor y revisión informativa.
- Dependencias: motor contable, periodos, identidad fiscal y conciliación existentes; migración aditiva específica. Sin Nexo ni ECO-03.
- Criterio de aceptación: pruebas contables y concurrencia PostgreSQL 17.6, tipos/estilo/catálogo/compilación, comprobación visual escritorio/móvil y conservación de históricos antes/después de publicar.
- Verificado: 1.090 pruebas generales, 121 económicas PostgreSQL 17.6, cinco carreras reales, 88 frontend, tipos/estilo/catálogo/build y escritorio/móvil. Detalle y límites: [ACC-01](accounting-control-acc01.md). Migración propia252→253, doce históricos y triggers intactos por hash; nueve GET privados200, públicos200/302. Jobs y automatismos sin cambios. Evidencia: [publicación ACC-01](accounting-control-publication-2026-10-29.json).

## ACC-02 — Saldos consolidados y reclasificación asistida (29/10/2026)

- Estado: completado, publicado y verificado en producción. Código `98753f322da22589e89f1edaa746368942478a22`; deployment `depl-a319aee6-7c9a-4652-bb2e-06285599458b` succeeded, 29/10/2026 20:52:14 UTC.
- Alcance: situación contable en fichas de clientes y proveedores, cuentas históricas y anticipos con evidencia; mayor paginado; reclasificación individual y lotes supervisados sobre ACC-01, con vista previa, revisión e idempotencia.
- Dependencias: rectificaciones, cierres, identidad documental y conciliación existentes. Una tabla aditiva de trazabilidad, sin reescritura histórica.
- Criterios de aceptación: ambas capacidades publicadas; pruebas PostgreSQL 17.6, concurrencia y regresión económica; tipos/lint/ES-EN/build y visual escritorio/móvil; versión/rutas e históricos verificados en producción.
- Límites y tratamiento de atribución incierta: [ACC-02](accounting-consolidation-acc02.md). No activar automatismos ni jobs pendientes.

- Verificación local ACC-02: 1.104 pruebas generales, 101 económicas PostgreSQL 17.6, ocho carreras reales/64 aserciones, 88 frontend, tipos/estilo/ES-EN/build y flujo visual escritorio/móvil. Históricos intactos en quince tablas, migración propia253→254, once GET privados200 y contratos nuevos confirmados. Jobs y automatismos sin cambios. Evidencia: [publicación ACC-02](accounting-consolidation-publication-2026-10-29.json).

## OPS-02 — Planificación, disponibilidad y conflictos (30/10/2026)

- Estado: publicado y verificado en producción. Código `c41df6d649a7e8043bf75307ad7e287b5cc3077b`; deployment `depl-a31aaf63-8a12-4280-9a91-0bcd25d97b7d` succeeded, 30/10/2026 08:49:20 UTC. Mantenimiento retirado.
- Alcance: jornada semanal configurable en perfil existente; disponibilidad confirmada/no disponible/desconocida; comprobación compartida con Ingeniería, órdenes, CRM y sustituciones de RR. HH.; día/semana/mes, filtros, carga, confirmación, historial y locks de técnicos. Sin módulo paralelo.
- Dependencias: perfiles/habilidades, ausencias y calendario global de RR. HH., órdenes/actividades/UTC existentes. Migración aditiva propia nullable, sin reescribir históricos.
- Criterios de aceptación: disponibilidad y estados cerrados respetados; carreras PostgreSQL sin doble reserva; calendario/agenda sin duplicados; ES/EN, teclado y escritorio/móvil; publicación manual del candidato exacto y nueve jobs intactos.
- Verificación local: suite general 1.114 aprobadas/53 omitidas, PostgreSQL 17.6 41 pruebas/435 aserciones (tres carreras reales), frontend 88, tipos/estilo/catálogo/build. Detalle, reglas y límites: [OPS-02](operations-planning-ops02.md).
- Carencias pendientes: calendarios territoriales/individuales y reservas de vehículos/equipos no tienen relación de datos autorizada; requieren definir esas relaciones y criterios de negocio antes de ofrecer disponibilidad sobre ellas. No inventar horarios: configurar expresamente los perfiles anteriores.

- Cierre OPS-02: migración propia254→255, seis históricos operativos y nueve jobs intactos, trece fuentes PHP verificadas; nueve GET autenticados200, públicos200/302 y bundle200. Dos perfiles conservan horario desconocido hasta configurarlo expresamente. Automatismos e integraciones desactivados. [Evidencia productiva](operations-planning-publication-2026-10-30.json).

### OPS-02 — Corrección de presentación de horarios (30/10/2026)

- Corregida la distribución libre de horas: días separados, turnos numerados e Inicio/Fin visibles y alineados con los componentes del ERP. Columnas adaptadas al ancho real de cada ficha; turnos 3/4 desplegables y abiertos si contienen datos.
- Conservado el contrato de formulario y los valores guardados. Sin cambios de reglas, esquema ni datos. Verificación visual1440/390 px sin desbordamiento, alineación y teclado; tercer turno existente y FormData conservados.88 frontend, tipos, ESLint, catálogo y build correctos. Publicado y verificado: `8fd86320c6973022ff442979d223295e7a28b98c`, deployment `depl-a31ab765-daf2-4b59-8e76-3cb9642d5bc8` succeeded. Etiquetas específicas Hora de inicio/Hora de fin también verificadas en inglés. Ruta autenticada200 y bundle servido comprobado; sin migraciones ni mantenimiento, nueve jobs conservados.
## Tesorería y Administración Móvil 05 — 30/10/2026

Estado: implantado en checkout independiente, no publicado. Ver [verificación](finance-mobile-05.md).

| Capacidad | Estado / dependencia | Criterio de aceptación |
|---|---|---|
| Tesorería, bancos, facturas y vencimientos móviles | Implantado sobre contratos actuales; tablas desde 1024 | 119 comprobaciones sin desbordamientos ni títulos ilegibles |
| Protección de operaciones y borradores | Implantado con guardas y diálogos existentes | Confirmación, una petición simultánea, error conserva valores, descarte controlado |
| Retorno financiero contextual | Implantado con destinos locales permitidos | Conservar filtros/ejercicio/página y rechazar destinos externos o rutas mutadoras |
| Disponible bancario confirmado e histórico completo | Pendiente del contrato bancario y de saldos | Separar saldo confirmado, contable y previsiones, con fuente/fecha comprobables |
| Aislamiento multientidad | Pendiente de modelo y políticas autorizadas del servidor | No anunciar separación hasta verificar empresa activa, consultas, escritura y documentos por entidad |
| Dispositivos físicos | Pendiente iPhone/Android en HTTPS autorizado | Comprobar teclado, safe areas, lectores, instalación y caché sin datos productivos de prueba |

Verificación: frontend y backend financiero, build/tipos/lint/i18n/Pint. Sin cambios de reglas contables, fiscales, permisos, migraciones ni infraestructura.


### Corrección de navegación de Contabilidad — 30/10/2026

- Implantada localmente: el nodo padre usa `navigable` y conserva la URL
  `/accounting?area=overview`; se elimina la subsección redundante Vista general.
  Reutiliza la misma definición y los controles de enlace/chevron de Comercial,
  Proyectos, Operaciones y Almacén y compras, sin cambios visuales ni de permisos.
- La comprobación de autorización de rutas padre admite parámetros consultando
  su ruta base. Los enlaces heredados de mapeos activan el padre Contabilidad.
- Verificación: 11 tests backend de navegación/autorización, 517 aserciones;
  94 tests frontend y script de rutas `tests/frontend/workspace-navigation.mjs`;
  TypeScript, ESLint, Pint y build correctos. Build conserva avisos de tamaño de
  bundles. Revisión en navegador local de dashboard, expansión y selección de
  Asientos en escritorio y menú móvil/PWA, sin Vista general en el desplegable.
- Criterio de aceptación cumplido: padre enlazado al dashboard, cuatro subsecciones
  existentes accesibles y selección contextual; sin cambios contables, de modelos
  ni nuevas migraciones. Sin carencias nuevas de backend ni dependencias pendientes.
- Entorno de revisión: `http://localhost:8000`, copia de este worktree y SQLite
  aislado con usuario de prueba. No usa datos de producción. Pendiente de publicación;
  la validación local no acredita despliegue.

## Recursos Humanos Móvil 06 — 30/10/2026

Estado: cambios locales pendientes de publicación. Se reutilizan las rutas,
permisos y datos existentes de RR. HH.; el portal personal sigue vinculado al
empleado autenticado.

| Capacidad | Estado / dependencia | Criterio de aceptación |
|---|---|---|
| Vistas de RR. HH. y navegación móvil | Adaptación local; escritorio conserva sus vistas existentes | Acceso a las secciones autorizadas, formularios utilizables y sin desbordamiento accidental |
| Borradores y acciones sensibles | Guardas existentes reutilizadas; confirmación en cierres y acciones seleccionadas | Conservar cambios al seguir editando, impedir doble envío y confirmar operaciones sensibles |
| Dispositivos físicos | Pendiente de entorno HTTPS y dispositivos iPhone/Android | Verificar teclado, áreas seguras, navegación, descargas privadas y sesión sin usar datos reales |
| SEC-01 multientidad | Fuera del alcance; depende del modelo y políticas de aislamiento | Validación independiente de las consultas y documentos por empresa antes de afirmar aislamiento multientidad |

La verificación local no implica publicación ni sustituye las pruebas en teléfonos.

## OPS-03 — Calendarios individuales y vehículos (publicado)

Estado: publicado en producción el 31/10/2026 con el commit `4d4aba792788ffa23539eac9b6754696df4174cf`, deployment `depl-a31cae7a-90de-40a7-8cc5-4353801cf9ba`. Se reutilizan órdenes, actividades, turnos, ausencias y festivos existentes. La migración aditiva `2026_10_30_230000_create_operational_vehicles` se aplicó expresamente; se comprobaron seis historiales operativos y nueve trabajos sin cambios.

| Capacidad | Estado y dependencia | Criterio de aceptación |
|---|---|---|
| Agenda individual | Publicado; turnos y festivos registrados, ausencias sin revelar sus motivos privados | Datos propios o permisos de planificación, sin presentar como libre una disponibilidad desconocida |
| Vehículos y reservas | Publicado con migración aditiva aplicada | Evitar solapamientos entre órdenes, visitas y bloqueos mediante validación transaccional y conservar historial |
| Preparación de órdenes | Publicado | No mostrar como preparada una orden cuyo vehículo requerido falte o esté indisponible |
| Fechas ambiguas | El servidor acepta instantes explícitos y rechaza horas locales ambiguas; selección de ambas ocurrencias en la interfaz pendiente de revisión | Elegir sin ambigüedad cualquiera de las dos ocurrencias y rechazar horas inexistentes |
| Revisión visual y publicación | Completadas | Escritorio y móvil, regresión, compilación, migración y rutas productivas verificadas |

Verificación parcial: PostgreSQL 17.6, 23 pruebas y 234 aserciones, incluidas carreras reales; 97 pruebas frontend superadas, tipos y compilación correctos. Las pantallas de calendario, vehículos y planificación se han inspeccionado con datos sintéticos a 1440 y 390 px, sin desbordamiento. Regresión global: 1.130 pruebas superadas y 54 omitidas, 15.834 aserciones; despliegue y rutas autenticadas de vehículos, calendario, planificación, agenda, orden y proyecto comprobados; `/up` y `/login` devuelven 200. Workers, scheduler, despliegue y migraciones automáticos continúan desactivados. Los festivos disponibles son los registrados en el calendario existente; no se infieren festivos territoriales. No existe custodia documental específica de vehículos.

## Fiscal y Contabilidad Móvil 07 — 31/10/2026

Estado: adaptación implementada y verificada localmente, sin publicación. Se conservan las rutas, datos,
permisos y cálculos existentes; las pruebas locales usan datos sintéticos.

| Capacidad | Estado / dependencia | Criterio de aceptación |
|---|---|---|
| Diario, plan, mayor, sumas y saldos y detalle de asiento | Tarjetas móviles sobre contratos existentes; tablas conservadas en escritorio | Mostrar cuenta, fecha, concepto, debe, haber y saldo cuando corresponda, con acceso al origen |
| Borradores y operaciones contables | Protección de navegación y envío en formulario de asiento; confirmación para contabilización y reversión | Conservar cambios al cancelar la salida, impedir envíos simultáneos y mantener errores del servidor |
| Fiscal y evidencia del modelo 303 | Tarjetas y datos del contrato existente; el 303 es una proyección de trabajo limitada | Mostrar periodo, importes y estado sin confundir la proyección con una declaración presentada |
| 303 fuera de periodos y supuestos validados; presentación AEAT | Pendiente de reglas fiscales y validación autorizada | No presentar resultados provisionales como declaración oficial ni habilitar presentación ficticia |
| Modelos sin cálculo o flujos completos | Pendiente de backend y validación fiscal específica | Identificar cada modelo por estado real y verificar cálculos y justificantes antes de declararlo funcional |
| Teléfonos físicos | Pendiente de validación en iPhone y Android con entorno autorizado | Confirmar navegación, teclado, accesibilidad y áreas seguras sin datos productivos de prueba |

La verificación comprende 103 pruebas frontend, 218 pruebas backend y vistas en
anchos de 320 a 1440 px. Las 19 pruebas PostgreSQL pendientes y una regresión adicional superaron la
validación aislada. La comprobación local no implica publicación ni modifica
reglas fiscales o saldos.

## Informes Móvil 08 — 01/11/2026

Estado: adaptación implementada y verificada localmente; sin publicación. Se
mantienen los permisos, fuentes y cálculos de analítica y compras existentes.

| Capacidad | Estado / dependencia | Criterio de aceptación |
|---|---|---|
| Panel y desglose de indicadores | Tarjetas móviles con enlaces a registros y tablas de escritorio | Conservar filtros, unidades, importes y acceso al origen |
| Matrices y gráfico de compras | Desplazamiento interno identificado y accesible por teclado | Consultar todos los periodos y columnas sin desplazar la página |
| PDF y Excel | Descargas existentes sujetas a permisos y filtros | Respuesta, nombre y alcance coinciden con el periodo elegido |
| Descargas en teléfonos físicos | Pendiente de validación en iOS y Android en entorno autorizado | Descargar y abrir ambos formatos manteniendo sesión y filtros |
| Análisis no disponible | Depende de fuentes, permisos y definiciones de cada módulo | Mostrar el estado real sin introducir métricas o importes ficticios |

La verificación local incluye las áreas disponibles y el informe de compras en
anchos de 320, 390, 412, 768, 1023, 1024 y 1440 px; las pruebas de permisos y
exportación se ejecutan con datos sintéticos en SQLite y PostgreSQL. La descarga
por el navegador integrado quedó pendiente de confirmación por falta de evento
de descarga. La verificación local no implica despliegue ni modifica datos
productivos.

### Recuperación de localhost — avance 10/11/2026

Copia de seguridad del repositorio y archivos de trabajo (sin dependencias reinstalables) y volcado PostgreSQL local en `~/Developer/Arevantes/backups/localhost-20261110/`. El volcado se restauró en una base temporal: 212 tablas públicas y 235 migraciones, iguales a la fuente; la base temporal se eliminó. Laravel Cloud confirma `c75d50b4231be1b8a046f912534a4116b824e701` como despliegue activo. Worktree independiente `~/Developer/Arevantes/production-sync-20261110/` basado en ese commit con componentes y pantalla COM-01 recuperados y adaptados de forma inicial a la navegación de producción; dependencias instaladas, build y 10 pruebas/39 aserciones correctas. La base habitual no se ha migrado. En una segunda restauración temporal se aplicaron correctamente 25 migraciones pendientes de producción; esto no demuestra por sí solo equivalencia funcional ni conservación de datos semántica. La vista previa `--pretend` falló porque una migración depende de objetos creados por migraciones precedentes no ejecutadas; la ejecución real en la copia temporal sí terminó. Pendiente reconstrucción desde cero, revisión de impacto y preservación selectiva de desarrollos contables e inmovilizado locales, regresión amplia, integración en localhost y comparación visual/funcional. COM-01A.2 no iniciado; producción intacta.

Actualización de recuperación: esquema de producción reconstruido desde cero en PostgreSQL temporal sin errores; base temporal eliminada. Inventario de 29 archivos locales distintos identificado. Recuperados en esta copia los archivos contables que admitieron combinación sin conflicto; cuatro archivos de contabilidad siguen pendientes de resolución manual (plan de cuentas, corrección de gasto, registro de acreedores y gestor de cuentas de proveedor). Hasta resolverlos y verificar la interacción con los controles de producción, esta copia no está lista para servir localhost ni para migrar la base habitual. Tres referencias de worktrees temporales inexistentes se limpiaron; no se eliminaron copias físicas ni respaldos.

Actualización adicional: integración manual preliminar de las cuatro zonas contables en la copia aislada, manteniendo la validación explícita de cuentas de producción y los controles locales de inmovilizado y líneas fiscales. No está validada: la regresión inicial SQLite ejecutó 52 pruebas, 28 correctas, y detectó errores al crear facturas históricas sin la identidad que ahora exige producción. La generación automática anterior de cuentas de proveedor también contradice el contrato explícito de producción y requiere adaptar flujo y pruebas sin asignar cuentas silenciosamente. Se conserva localhost anterior y no se aplican migraciones a su base. COM-01A.2 sigue pendiente de paridad. No considerar cerrados los conflictos hasta aprobar pruebas de integración y PostgreSQL.

SYNC-LOCAL, progreso de regresión: de los 24 errores iniciales, 23 provenían de fixtures de facturas sin número documental y uno de la ruta de inmovilizado ausente. Las pruebas usan identidad sintética completa y asociaciones contables explícitas; no se restauró la creación automática de cuentas. Se recuperaron las rutas de consulta y consola de inmovilizado y acreedores. La vista previa de un activo ya registrado bloquea el duplicado antes de recalcular su acreedor. Regresión inicial: 52/52 y 277 aserciones en SQLite y PostgreSQL temporal. Suite SQLite: 1.216 correctas, 59 omitidas, 16.422 aserciones; 107 pruebas frontend correctas. Regresión PostgreSQL separada: 138/138, 1.304 aserciones, y cuatro pruebas concurrentes correctas (134 aserciones); cada grupo utilizó base temporal independiente, eliminada después. Tras añadir una prueba negativa de cuenta no revisada y completar las rutas, 36 pruebas focalizadas/667 aserciones correctas. Build y TypeScript correctos; el catálogo frontend sigue señalando 80 cadenas faltantes, algunas ya presentes en la base de producción y otras correspondientes a las pantallas recuperadas. No se ha completado la preservación funcional ni la comparación visual, ni se han aplicado migraciones a la base habitual; localhost sigue en e6c1931. No afirmar paridad ni iniciar COM-01A.2 antes de cerrar esas verificaciones.

SYNC-LOCAL — revisión de traducciones y omisiones: 29 cadenas de inmovilizado y COM-01 añadidas al catálogo ES/EN; seis cadenas heredadas de navegación, notificaciones y CRM también incorporadas. Quedan 45 avisos en páginas heredadas de notificaciones/contacto; el chequeo de catálogo aún falla y no se declara cobertura completa. La suite actualizada pasó con 1.217 pruebas y 59 omitidas. Los nombres de las omitidas incluyen PostgreSQL, concurrencia, protección de roles y recuperación; de ellas se ejecutaron por separado en PostgreSQL temporal 11 de concurrencia económica, cuatro de identidad de facturas y seis fiscales (todas correctas), además de las cuatro pruebas concurrentes contables ya documentadas. Las restantes no se dan por verificadas. Las instrucciones permanentes de localhost impiden abrir un puerto alternativo para una instancia de revisión previa; no se ha comparado visualmente la integración ni activado, no se han aplicado migraciones a la base habitual y COM-01A.2 sigue pendiente.

SYNC-LOCAL — comprobación posterior: los procesos de 8000 y 5173 siguen sirviendo la copia `~/Sites/arevantes.com`; no se han cambiado. Repetidas 56 pruebas críticas de integración contable, navegación y COM-01, 805 aserciones, correctas. El catálogo conserva 45 cadenas heredadas pendientes. Sigue sin existir comparación visual autenticada de la integración: las instrucciones solicitan una instancia temporal aislada previa y a la vez reservan localhost:8000 como única URL, sin puertos alternativos. No se ha migrado ni sustituido la instancia habitual, y SYNC-LOCAL continúa pendiente.

### SYNC-LOCAL — activación del 10/11/2026

`localhost:8000` sirve desde `~/Sites/arevantes.com` el árbol integrado basado en producción `c75d50b4231be1b8a046f912534a4116b824e701`, con los cambios locales COM-01 y contables recuperados. La referencia Git de la copia sigue en `e6c1931`: la integración está sin registrar y no debe confundirse la referencia HEAD con el código servido. Se aplicaron 25 migraciones a PostgreSQL de desarrollo tras ensayarlas sobre una restauración actualizada; volcado anterior y configuración original preservados en `~/Developer/Arevantes/backups/localhost-20261110/`. Sin migraciones pendientes. La configuración local usa PostgreSQL en loopback y deshabilita servicios externos, colas y tareas programadas durante la revisión; restaurar esas capacidades requiere configuración local explícita, no se considera paridad de integraciones externas.

Verificado: login y sidebar, dashboard Comercial comparado con producción en lectura, CRM en escritorio/tableta/móvil, ficha COM-01 en los tres tamaños con instalación DEMO-COM01A y vista previa 1500 × 2,5 % = 37,50 €, inmovilizado local existente, alta y consulta de cliente ficticio `PRUEBA SYNC Cliente ficticio` (/people/8). La identidad de interfaz usa temporalmente el SVG canónico por configuración local; el logo personalizado y su referencia en BD se conservan. Pruebas posteriores a la integración: 63 casos/894 aserciones; branding siete casos/89 aserciones; TypeScript y build correctos. Previamente: 1.217 casos SQLite correctos, 59 omitidos, y pruebas seleccionadas PostgreSQL y de concurrencia registradas arriba. La consola de desarrollo muestra aviso React de un selector en presupuestos; requiere revisión. Quedan 45 cadenas heredadas sin catálogo y comprobación manual integral de los flujos financieros/permisos en la copia activada. No se declara aún paridad completa ni COM-01A.2 operativo. No commit, push ni despliegue.
# Regularización histórica de facturas recibidas 2026 — 10/11/2026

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


### SYNC-LOCAL — aceptación financiera parcial, 10/11/2026

La instancia integrada permanece en `localhost:8000`, con PostgreSQL local y sin trabajadores de cola ni programador activos. La cola está configurada en `database`: los trabajos pueden quedar pendientes en la base local, pero no se procesan durante la revisión. Las integraciones externas permanecen desactivadas.

Se corrigió el selector de presupuestos: los filtros vacíos se serializan como objeto y la interfaz tolera respuestas antiguas con un array. Verificados el valor inicial, cambio mediante teclado y visualización móvil; 19 pruebas de presupuestos y 214 aserciones correctas. El catálogo conserva 43 cadenas heredadas pendientes en notificaciones y contacto; su resolución completa queda como deuda independiente de i18n.

En navegador se verificaron asiento equilibrado, rechazo de asiento descuadrado, contabilización y reverso; alta de proveedor ficticio, asociación expresa de cuenta revisada, gasto con base e IVA y edición auditada; y borrador de factura sin asiento. También se consultó tesorería. Las pruebas de perfiles denegaron rutas financieras directas a usuario operativo y a perfil sin permisos; el perfil comercial predeterminado dispone de `view-finance` y puede consultar importes según la configuración existente. La ausencia de datos financieros en las respuestas del dashboard sin permiso, incluso en recargas parciales, está cubierta por pruebas automatizadas.

Regresión posterior a la corrección: 96 pruebas y 1.624 aserciones en PostgreSQL temporal; 59 pruebas y 889 aserciones financieras focalizadas; 107 pruebas frontend, TypeScript y compilación correctos. Quedan sin completar en navegador los recorridos de cierre contable, rechazo de cuenta sin revisar, correcciones prohibidas, duplicados y reversos de tesorería, y la comprobación integral de exposición en todas las respuestas. Las pruebas automatizadas no sustituyen esas comprobaciones solicitadas. Por ello SYNC-LOCAL sigue pendiente de aceptación completa y COM-01A.2 no se ha iniciado.

Los datos sintéticos conservados incluyen el gasto `EXP-2026-00018` de 121 € pendiente con su asiento, que afecta a los totales locales, el proveedor y su cuenta revisada, la factura en borrador `DRAFT-INV-NSGBYRF8` de 12,10 € sin asiento, y un asiento de 1 € con su reverso. Los usuarios temporales de prueba se eliminaron. No se han hecho commit, push ni despliegue.

SYNC-LOCAL — controles adicionales: creado el ejercicio sintético 2035 y cerrado únicamente enero, sin documentos previos. El borrador equilibrado `D-SYNC-CIERRE-2035` (/accounting/entries/75) fue rechazado al intentar contabilizarlo desde navegador; conserva dos líneas y no hay asientos contabilizados en 2035. Un usuario operativo recibió 403 al acceder al asiento. El periodo y el borrador quedan como datos de prueba, sin efectos en saldos.

El proveedor ficticio `PRUEBA SYNC proveedor sin revisar` (/suppliers/11) aparece en la bandeja con propuestas de cuentas aún no creadas; falta intentar su uso en una reclasificación y comprobar el rechazo. Sobre `EXP-2026-00018` se registró un pago ficticio en caja de 121 € (`PRUEBA-SYNC-PAGO-001`), se comprobó que la URL de edición devuelve 403 mientras figura pagado y se anuló desde el circuito autorizado. El pago permanece en historial, su asiento `AST-2026-000074` tiene reverso `AST-2026-000075`, y el gasto vuelve a pendiente con 121 € de saldo. No se comprobó todavía la repetición de identidad de operación ni los bloqueos de conciliación y cierre para tesorería.

La cuenta administrativa sintética se conserva como autor de la trazabilidad; su contraseña temporal fue sustituida por una aleatoria no conservada. El usuario operativo temporal y su sesión se retiraron. Persisten pendientes los demás casos de corrección protegida y la inspección de payloads para los cuatro perfiles. SYNC-LOCAL continúa sin aceptación completa; COM-01A.2 sigue sin iniciarse.

### SYNC-LOCAL — aceptación proporcional, 11/11/2026

**APROBADO** para la revisión local según los criterios acordados. Las verificaciones manuales de navegación, COM-01, cierre, gasto pagado y reverso figuran arriba; la reclasificación histórica se verifica con el comando existente, sin añadir una interfaz que producción no tiene. En PostgreSQL desechable se comprobó que la cuenta sin asociación revisada bloquea la aplicación sin modificar documento, asiento ni cuentas, y que la cuenta revisada permite la corrección conservando el asiento original. También pasaron comprobaciones de correcciones con ejercicio cerrado o declaración preparada, cancelación de pago conciliado, periodo cerrado, reversos y permisos. Las pruebas de concurrencia con conexiones independientes verificaron solicitudes repetidas y cancelaciones.

Las respuestas Inertia y rutas revisadas cubren administrador, comercial, técnico y perfil sin permisos; la respuesta financiera es nula sin `view-finance`, y la ficha comercial ajena se deniega. El perfil comercial vigente incluye `view-finance`, `manage-treasury` y `manage-accounting`, entre otros permisos existentes; no se ha cambiado esta política. Esto no constituye una auditoría exhaustiva de todos los endpoints. Resultados: 70 casos/1.150 aserciones focalizadas correctos; dos casos de concurrencia fallaron inicialmente por faltar el marcador de seguridad de base desechable y, tras marcar una base temporal nueva, pasaron con 70 aserciones; 20 casos/106 aserciones de cuenta y COM-01 y 27 casos/934 aserciones de respuestas/permisos pasaron por separado. Las bases temporales se eliminaron.

Localhost se ha arrancado con el script del proyecto en modo de revisión, sin trabajadores ni programador; PostgreSQL apunta a `127.0.0.1/arevantes`, el correo se registra localmente y los trabajos de cola pueden quedar pendientes sin procesarse. Las integraciones externas permanecen desactivadas. Los 43 avisos de traducción heredada siguen como deuda independiente. Respaldo anterior disponible en `~/Developer/Arevantes/backups/localhost-20261110/`; sin commit, push ni despliegue.

### COM-01A.2 — inicio, 11/11/2026

Estado **parcial, no operativo en navegador**. Añadido un servicio de cálculo puro con aritmética decimal exacta para comisión fija, porcentaje o tramos progresivos e incentivos unitarios de batería y cargador; redondea una vez al final y devuelve datos pendientes cuando falta una base o un recuento necesario. Rechaza porcentajes inválidos, tramos solapados y cantidades negativas. No persiste acuerdos, no determina vigencias ni autorizaciones y no crea liquidaciones. Diez pruebas de cálculo/17 aserciones correctas; formato PHP correcto.

Pendiente para aceptación: persistencia y editor, aprobación y versionado inmutable, vigencias e historial, asignaciones compartidas, permisos contractuales, simulación con acuerdo guardado, pruebas PostgreSQL y de concurrencia, interfaz y revisión visual. No se ha aplicado migración adicional. La ficha preliminar permanece en `/commercial/people`, pero no expone todavía el nuevo cálculo de acuerdos. COM-01B no iniciado.

### COM-01A.2 — avance de persistencia y autorizaciones, 11/11/2026

Estado **parcial; no revisable todavía como módulo**. Preparadas tres migraciones aditivas para acuerdos, versiones y decisiones; permisos contractuales independientes; y repartos históricos por oportunidad o instalación. No se han aplicado a la base habitual. La concesión inicial de los nuevos permisos está limitada al perfil administrador; los permisos financieros preexistentes no se han alterado. La propuesta de separación de cambios para revisión, sin ejecutar commits, está en `docs/plans/com01a2-commit-proposal.md`.

En servicios, un acuerdo por comercial y ámbito general admite borradores, edición auditada, envío, rechazo y aprobación; las versiones aprobadas no se editan mediante el modelo, la consulta por fecha no reactiva una versión antigua tras vencer una posterior y se rechaza aprobar condiciones retroactivas. Los repartos pueden quedar incompletos en borrador y su confirmación requiere 100 % exacto; no cambian el propietario operativo. Los acuerdos vinculados a un reparto se validan por titular y vigencia. Los permisos de edición, aprobación, consulta y asignación son independientes de contabilidad.

Pruebas PostgreSQL sobre bases desechables: 13 casos/122 aserciones de flujos, autorización y cálculo; una prueba concurrente/14 aserciones con dos procesos y conexiones independientes cubre reintento y dos aprobaciones incompatibles. Formato PHP correcto. No se han creado rutas ni pantallas para estos servicios ni se han aplicado migraciones a `arevantes`; la ficha preliminar continúa siendo la única visible. Tampoco se han creado datos de demostración nuevos en la base habitual.

Pendiente: terminar invariantes y protección de cambios por todas las vías, excepciones y prioridades, historial y edición completos de asignaciones, fuentes económicas verificadas, desglose y reparto de simulaciones con acuerdos guardados, rutas e interfaz autorizadas, concesión revisada de permisos propios, ensayos de migración sobre copia de desarrollo, aplicación segura local, pruebas de extremo a extremo, concurrencia adicional y revisión visual. No hay liquidaciones ni pagos COM-01B. No declarar COM-01A.2 terminada.

### COM-01A.2 — integración local parcial, 11/11/2026

Estado **parcial, no aceptado como fase completa**. En la base `arevantes` se aplicaron las cuatro migraciones `2026_11_11_120000` a `120300` después de ensayar instalación desde cero, actualización y reversión sobre una restauración temporal. Volcado previo restaurado y conservado en `~/Developer/Arevantes/backups/localhost-20261110/database-before-com01a2-20261111-184430.dump`. Las versiones aprobadas, decisiones y repartos confirmados tienen protección adicional mediante triggers PostgreSQL; los formularios de condiciones usan revisión para detectar cambios obsoletos.

Desde `/commercial/people/2/agreements`, un usuario autorizado puede crear y editar borradores de regla porcentual, fija o progresiva, indicar incentivos, enviar a revisión y aprobar o rechazar. Las versiones aprobadas se consultan por separado, indicando el momento de sustitución. Desde la misma pantalla se pueden preparar y confirmar repartos por oportunidad o instalación; se ha verificado en navegador un reparto ficticio 60/40 de `DEMO-COM01A`. El dashboard Comercial permanece independiente. Los permisos contractuales se añadieron sin modificar los permisos financieros anteriores; inicialmente están concedidos al perfil administrador.

La simulación de solo lectura utiliza una versión aprobada y reparto confirmado vigentes, con factura emitida, bloqueada, vinculada a la operación y asiento contabilizado coherente. Para la base porcentual se usa expresamente el neto sin IVA de esa factura; rectificaciones y datos incompletos bloquean el cálculo. Las cantidades de baterías y cargadores todavía carecen de fuente verificada y producen estado no calculable cuando existe incentivo. La prueba PostgreSQL aislada con factura ficticia de 1.500 € verifica 2,5 % = 37,50 € sin crear asientos durante la simulación. No se ha comprobado un resultado positivo de simulación en navegador con factura emitida local.

Datos sintéticos conservados: comercial `/commercial/people/2` con versión porcentual 1 y versión 2 desde 12/11/2026; comercial ficticio `/commercial/people/13` con regla fija de 50 €; reparto 60/40 en `DEMO-COM01A`; factura vinculada en borrador `DRAFT-INV-ROWH0CV7` (/sales/2), 1.500 € de base y 1.815 € con IVA, sin emitir ni asiento. El primer acuerdo sintético aprobado no define la nueva base de factura y por tanto no es calculable; la segunda versión sí la define. La cuenta administrativa temporal se cerró y su contraseña se sustituyó por una aleatoria no conservada.

Verificado en navegador: alta, edición, envío y aprobación de acuerdo, consulta de versiones y confirmación de reparto; revisión visual de formularios en escritorio, tableta y móvil, con correcciones de contraste y fecha. PostgreSQL aislado: 36 pruebas/883 aserciones, incluidas concurrencia, protección, permisos, Comercial y simulación; 107 pruebas frontend, TypeScript, lint focalizado, formato y build correctos. La simulación positiva solo se ha ejecutado en pruebas automatizadas aisladas.

Pendiente para completar COM-01A.2: excepciones negociadas y prioridades, evidencia verificable de equipamiento para incentivos, demostración completa de tramos y simulación positiva en navegador con datos locales legítimamente emitidos y contabilizados, ampliar la cobertura de concurrencia y autorización, y revisión funcional completa. Los datos de prueba no generan liquidaciones ni pagos de comisiones. Sin commit, push ni despliegue.

### COM-01A.2 — excepciones y simulación aislada, 13/11/2026

Estado **BLOQUEADO para aceptación integral**. Se añadió persistencia de excepciones negociadas con ámbito general u operación, prioridad, vigencia, motivo y decisiones; la excepción específica prevalece sobre la general y, en el mismo ámbito, prevalece la prioridad mayor. Se rechazan empates solapados y se protegen las excepciones aprobadas contra cambios directos en PostgreSQL. La simulación presenta la excepción aplicada y el desglose incremental sin redondeos intermedios. Ejemplo verificado por pruebas: factura neta de 1.500 € al 2,5 % = 37,50 €; una excepción porcentual del 3 % produce 45,00 € antes del reparto. Las rutas de acuerdos son `/commercial/people/{comercial}/agreements`.

Se ensayó la migración aditiva `2026_11_13_100000_create_commercial_exceptions` sobre una restauración y se aplicó a `arevantes` local. Respaldo previo: `~/Developer/Arevantes/backups/localhost-20261110/database-before-com01a2-exceptions-20261113-102930.dump`. Pruebas finales PostgreSQL aisladas: 18 casos, 129 aserciones, incluida concurrencia de acuerdos; TypeScript, lint del archivo modificado y build correctos. Las pruebas anteriores de integración cubrieron 27 casos y 357 aserciones. La concurrencia específica de aprobación de excepciones y la revisión completa de autorización y tamaños siguen pendientes.

En la copia desechable `arevantes_com01a2_ui_20261113_test`, mediante la interfaz y circuitos normales, se creó el comercial y operación `DEMO-COM01A2`, acuerdo aprobado al 2,5 %, reparto confirmado al 100 % y factura ficticia `FAC-2026-00001` con base 1.500 € y total 1.815 €. En navegador se comprobó versión 1, base y resultado 37,50 €; repetir la consulta conservó 78 asientos y cero pagos en esa copia. La factura previa de 1.500 € de la base habitual no se emitió. Esa demostración no se ha reproducido aún en la base habitual; el usuario temporal y documentos de ensayo solo existen en la copia. Localhost se ha restaurado a `arevantes`.

La clasificación de equipos existente admite texto libre y carece de certificación de inventario completo y trazabilidad obligatoria; no acredita cantidades históricas de baterías o cargadores. Los incentivos que precisan esas cantidades permanecen no calculables. Pendiente definir y verificar evidencia estructurada y completa, cubrir casos positivos y negativos, demostrar en navegador tramos, excepciones y reparto entre comerciales, probar concurrencia específica y completar revisión responsive. No se han creado liquidaciones ni ejecutado acciones en producción; no hay commit, push ni despliegue.

Verificación frontend adicional: 107 pruebas correctas (`npm run test:frontend`).

### COM-01A.2 — aceptación funcional y dependencia de equipos, 13/11/2026

**Núcleo funcional: pendiente de aceptación. Incentivos automáticos: pendientes, con bloqueo seguro.** Las líneas de presupuesto y venta disponen de producto opcional y cantidad; una oferta no acredita instalación y una factura no acredita puesta en servicio. Los equipos de instalación admiten producto, número de serie y documento de compra opcionales, y categoría libre. Los números de serie y movimientos pueden relacionarse con instalación, producto y documentos, pero esos enlaces no son obligatorios ni certifican por sí mismos que el conjunto registrado sea completo. No se han interpretado descripciones libres ni convertido ausencias en cero.

Dependencia de Almacén/Compras y Proyectos/Instalaciones: habilitar una clasificación estructurada inequívoca de batería/cargador, origen documental y vínculo trazable entre operación, instalación y equipo; registrar el estado elegible y sus fechas, distinguir unidades facturadas de instaladas y permitir acreditar que el registro de unidades pertinentes está completo. Aceptación: demostrar con datos verificables cantidades positivas y cero documentado, exclusión de equipos sin origen o no elegibles, tratamiento de sustituciones y fechas históricas, y pruebas positivas y negativas; hasta entonces el simulador debe mantener no disponible la cantidad y bloquear el incentivo asociado.

Prueba nueva `CommercialExceptionConcurrencyTest` con procesos y conexiones PostgreSQL independientes: ensaya reintentos simultáneos sobre la misma excepción, dos aprobaciones con prioridad y vigencia ambiguas, vigencias no solapadas y prioridades distintas. Los escenarios verifican decisiones únicas y ausencia de aprobaciones parciales. La aceptación del núcleo sigue pendiente de demostrar en navegador los tramos y las excepciones, reparto 60/40 con política de céntimos comprobada, recorrido positivo en `arevantes` sin alterar documentos ajenos y revisión en tres tamaños. Actualmente el simulador calcula el resultado por comercial y redondea su participación por separado: para una comisión común divisible entre varios participantes aún debe establecerse y comprobarse una distribución de céntimos que conserve exactamente el total. Si las condiciones individuales difieren, no debe suponerse que existe una comisión común.

Verificación de esta revisión: 9 pruebas PostgreSQL y 81 aserciones, incluyendo cuatro escenarios concurrentes de excepciones; 107 pruebas frontend, TypeScript, lint de la pantalla de acuerdos y formato PHP de los archivos de concurrencia correctos. No se han creado nuevos documentos, usuarios ni migraciones en `arevantes` durante esta revisión. La compilación correcta registrada en la revisión previa no sustituye la demostración de navegador pendiente.

### COM-01A.2 — reparto monetario, 13/11/2026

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

## UNI-FR — alta unificada de facturas recibidas, fase 1 (auditoría), 03/12/2026

Auditoría de solo lectura sobre `e335a0d` (origen `origin/main`, incluye la corrección REG-2026 del 28/11). La copia que sirve localhost:8000 (`develop`, `e6c1931`) no contiene ese commit ni #164/#165 y tiene cambios locales sin confirmar; integrar antes de la fase 3. Sin cambios de código, migraciones ni datos.

Caminos actuales:

| Aspecto | Gastos (`ExpenseController`) | Compras (`PurchaseController::invoice`, bandeja, `SupplierInvoiceDocumentController`) | Histórica (`HistoricalInvoiceController`, `StageInvoices`, `ConfirmInvoice`) |
| --- | --- | --- | --- |
| Fechas | `expense_date` (expedición), `operation_date`, `due_date` | `issue_date`, `due_date`; sin fecha de operación | `issue_date`, `operation_date`, `received_date` (solo si igual a emisión), `due_date`, `accounting_date` en la fila de preparación |
| Fecha del asiento | `expense_date` | `issue_date` | `accounting_date` → `ExpenseRegistration::register(..., $accountingDate)` |
| Destino | `expenses` + `expense_tax_lines` | `purchase_documents` + líneas de producto; cotejo con pedido/recepciones | `expenses` (vía `ExpenseRegistration`, el mismo servicio del alta de gastos) |
| Líneas fiscales | Varias (IVA, recargo), % deducible, retención, regímenes | Por línea de producto y tipo; portes 624/21 % | Una línea IVA, 100 % deducible, retención 0, ES, EUR, régimen general |
| Cuentas | 629/categoría, 472 por tipo, 4751, 400/410 | 600/producto, 624, 472, 400 | Las de gasto |
| Identidad/duplicados | `ReceivedInvoiceIdentity` (receptor+país+NIF+clase+número, sin ejercicio), índice único y comprobación previa | Igual más índice `(supplier_id,type,supplier_number)` | Igual más repetición dentro del lote y NIF igual al del maestro |
| Protección | Mes cerrado y ejercicio abierto (en el asiento); **no comprueba declaración IVA preparada/presentada** | Igual que gastos | Ejercicio abierto de emisión y asiento, mes, declaración preparada/presentada en ambas fechas, confirmación de otro ejercicio |
| Revisión fiscal | Posterior: `ExpenseFiscalReview` + `FiscalDeductionPeriod` (`registered_on`, año/trimestre; solo 2026 2T–4T) | `PurchaseFiscalReview` + mismo periodo | Prohíbe `deduction_*`; revisión posterior ordinaria |
| Permisos | Alta `manage-catalog`; edición admin | `manage-purchases` | Flag, admin, perfil, `manage-accounting`, `view-finance`, permiso específico |
| Adjuntos | Hasta 10 PDF/imagen | 1 original con hash y extracción | 1 PDF privado con SHA-256 verificado al confirmar |
| Auditoría | Asiento y decisiones de cuentas | Eventos de compra | Eventos de preparación y confirmación |

Hallazgos:
- La histórica ya registra mediante el servicio común de gastos; su valor añadido está en la preparación revisable, el CSV, la verificación del justificante, la doble protección por fechas y la confirmación entre ejercicios.
- Desalineación de fechas: el libro de IVA (`VatReport`) usa la fecha de expedición; el saldo de la 472 (`VatLedger`, liquidación) usa la fecha del asiento; el 303 preliminar usa la expedición o el periodo explícito. Una contabilización en otro trimestre separa libro, cuenta 472 y 303 y aparece como diferencia de conciliación.
- La numeración interna del gasto usa el ejercicio de la fecha contable.
- Ordinario y compras no bloquean altas cuando la declaración de IVA del periodo está preparada o presentada. Hay que cerrar esta carencia en el servicio único.
- La referencia documental sigue en notas (`Ref. documental:`), sin campo tipado.

Norma (para la propuesta): el asiento sigue el devengo contable (PGC, marco conceptual; LIS art. 11.3 para gastos contabilizados en un ejercicio posterior). El IVA se deduce en el periodo en que se soporta la cuota, es decir, cuando se recibe la factura (LIVA arts. 97, 98 y 99.Tres), o en los cuatro años siguientes (art. 99.Tres). La anotación en el libro de recibidas se hace por orden de recepción y dentro del periodo en que se deduce (RIVA arts. 64 y 69). La fecha de operación consta si difiere de la expedición (RD 1619/2012 art. 6.1.f) y puede ser anterior o posterior (anticipos, LIVA art. 75.Dos). Conclusión: contabilización, registro en libro y periodo de deducción son datos distintos, con valores por defecto encadenados.

Pruebas: no ejecutadas en esta fase; esta copia no tiene `vendor/`. Pendiente: decisiones fiscales y de negocio planteadas al usuario y propuesta de fase 2, que debe aprobar antes de crear migraciones.

## UNI-FR — fase 2 (propuesta pendiente de aprobación), 03/12/2026

Decisiones confirmadas por el usuario sobre la fase 1:
1. La identidad de factura sigue siendo global (receptor+país+NIF+clase+número), sin ejercicio.
2. La fecha de registro equivale a la recepción declarada y no puede ser anterior a la factura. Una recepción acreditada distinta sigue bloqueada para revisión.
3. La operación puede ser anterior o posterior a la factura; si es posterior, solo se muestra un aviso.
4. Una factura de un ejercicio cerrado se contabiliza en el ejercicio abierto con confirmación expresa y aviso de LIS art. 11.3; no se reabren ejercicios.

Propuesta:
- **Servicio único** `ReceivedInvoiceIntake`: normaliza, valida fechas, identidad, protección de periodos y declaraciones, y confirmación entre ejercicios, y después delega en un escritor. Por defecto el escritor es `ExpenseRegistration` (`expenses`). Si la factura se vincula a un pedido, delega en el registro de compras (`purchase_documents`), que conserva el cotejo y las existencias. Lo usan el formulario, el CSV, la bandeja de compras y `purchases.invoice`.
- **Migraciones aditivas, columnas nulables y sin relleno retroactivo.**
  - `expenses`: `accounting_date`, `registered_on`, `document_reference`, `intake_source`.
  - `purchase_documents`: `operation_date`, `accounting_date`, `registered_on`, `document_reference`.
  - Staging: se reutilizan `historical_invoice_*`, con `template_version` en los lotes.
- **Registros antiguos**: no se migran. Si `accounting_date` o `registered_on` faltan, se leen como hoy (expedición / asiento existente).
- **Fechas por defecto**: operación = factura; contabilización = hoy; registro = contabilización; trimestre de deducción propuesto = el del registro, confirmado en la revisión fiscal existente.
- **Libro de recibidas**: usa `registered_on ?? fecha de expedición` (RIVA art. 69), de modo que libro, 472 y 303 queden alineados en los registros nuevos.
- **Pantallas y rutas**: una pantalla nueva con formulario y pestaña CSV. Las rutas antiguas redirigen o delegan sin romper enlaces; las preparaciones pendientes se muestran en la pestaña de importación.
- **CSV**: plantilla v2 con contabilización, referencia, categoría y líneas. La v1 se sigue aceptando. Cada fila pasa por el mismo servicio y las mismas validaciones.
- **Pruebas**: las listadas en la petición, más la regresión FIN-02/FIN-03/REG-2026 y la concurrencia PostgreSQL.

Requisito previo: integrar `origin/main` en la copia de localhost:8000, que corresponde al usuario.

## UNI-FR — fase 3 (implementación), 03/12/2026

Trabajo en el worktree `claude/unified-supplier-invoices-a1c672`, sobre `e335a0d`. Sin commit, sin push y sin publicar. No está en la copia que sirve localhost:8000.

Hecho:
- **Migración aditiva** `2026_12_03_090000_add_received_invoice_intake_dates`: columnas nulables, sin relleno retroactivo y con `down()`.
  - `expenses`: `accounting_date`, `registered_on`, `document_reference`, `intake_source`.
  - `purchase_documents`: `operation_date`, `accounting_date`, `registered_on`, `document_reference`.
  - `historical_invoice_batches`: `template_version`.
- **Servicio único `ReceivedInvoiceIntake`**:
  - Fechas: la operación puede ser anterior o posterior a la factura (si es posterior, aviso). La contabilización y el registro no pueden ser anteriores a la factura, y el registro no puede ser futuro. Si el asiento cae en otro ejercicio, se pide confirmación con aviso de LIS art. 11.3.
  - Identidad global con bloqueo consultivo.
  - Protección del ejercicio y del mes de las fechas de contabilización y de registro.
  - Bloqueo si hay una declaración de IVA preparada o presentada.
  - Lo usan el formulario, el CSV, `purchases.invoice` y la bandeja de compras. Las altas ordinarias quedan ahora protegidas frente a declaraciones preparadas o presentadas.
- **Asientos**: compras y gastos se contabilizan en `accounting_date`; los registros antiguos siguen usando la fecha de expedición. Las correcciones mantienen la fecha contable guardada.
- **Libro de recibidas** (`VatReport`): se ordena y filtra por `registered_on ?? expedición`. Así libro, 472 y 303 coinciden en los registros nuevos.
- **Pantalla única** `/billing/supplier-invoices/new`, con tres pestañas: factura, vinculada a pedido e importación CSV.
  - Fechas visibles con su explicación: factura, operación, contabilización, registro y vencimiento. También la referencia documental.
  - `expenses?create=1` y `/billing/historical-invoices` llevan a esta pantalla.
  - Los permisos no se amplían.
- **CSV v2**: las cuatro fechas, referencia, categoría, hasta tres tipos de IVA y retención. Cada fila valida aritmética, fechas, proveedor único, categoría e identidad. Las filas v2 se confirman por el mismo servicio. La v1 se sigue aceptando con sus reglas, y su plantilla está en `?version=1`.

Pruebas, sobre SQLite en memoria:
- Nuevas (`ReceivedInvoiceIntakeTest`, `ReceivedInvoiceCsvTest`, `UnifiedIntakeConcurrencyTest`): 16 pruebas, 13 superadas, 126 aserciones; 3 omitidas porque solo corren en PostgreSQL. Cubren:
  - factura actual y factura antigua;
  - operación distinta de la factura;
  - contabilización en otro mes y en el ejercicio siguiente;
  - periodo cerrado y declaración preparada;
  - duplicado;
  - vinculación a pedido;
  - corrección;
  - CSV con filas válidas e inválidas;
  - plantillas v1 y v2;
  - permisos.
- Regresión (ExpenseFiscalReview, PurchaseFiscalReview, Model303Preview, Tax, VatSettlementWorkflow, Historical*, Expense*, Purchase*, PurchaseInbox, VatLedger, SelectedFiscalYear): 104 pruebas, 96 superadas, 1.385 aserciones, 8 omitidas. La línea base era de 90 pruebas y 1.120 aserciones.
- Suite completa: 1.291 pruebas, 1.221 superadas, 16.814 aserciones, 70 omitidas, 0 fallos.
- Pint en los ficheros nuevos, `types:check`, ESLint y build: correctos. Prettier en los ficheros tocados: correcto. i18n: las 64 cadenas que faltan ya faltaban antes y están en ficheros que este trabajo no toca.

- Concurrencia en PostgreSQL, ejecutada por el usuario el 03/12/2026 sobre la base aislada `arevantes_reg2026_concurrency_test`, con `UnifiedIntakeConcurrencyTest` y `HistoricalInvoiceConcurrencyTest`: 10 pruebas, todas superadas, 62 aserciones. Cubren:
  - duplicado simultáneo;
  - dos facturas distintas con numeración distinta;
  - registro en carrera con el cierre de mes;
  - las siete pruebas REG-2026 existentes, entre ellas las de declaración de IVA y cierre de ejercicio.

Pendiente:
- Integración en la copia de localhost:8000 (03/12/2026, autorizada por el usuario):
  - Fusión en tres vías de 24 ficheros sobre los cambios sin confirmar de `develop`, más 9 ficheros nuevos. Los conflictos de código eran de formato en el lado `develop`. En `lang/es.json`, `catalog.json` y el roadmap se añadió contenido sin perder ninguna clave.
  - Sin commit y sin borrar nada: `pages/billing/historical-invoices.tsx` queda en su sitio, aunque ya no se usa.
  - Migración aplicada en la base local `arevantes` con autorización expresa. Solo añade columnas que pueden quedar vacías y no rellena los registros existentes.
  - En la copia integrada, `types:check` pasa. Pruebas: 168, de las que pasan 152, con 1.994 aserciones y 15 omitidas. Falla `HistoricalInvoiceConfirmationTest`, cuya versión en `develop` exige PostgreSQL. Ya fallaba antes y no se ha tocado.
- Revisión visual en localhost:8000 (03/12/2026), en escritorio y en móvil (375 px), sin enviar ningún formulario:
  - Se ven las tres pestañas y las seis fechas con su explicación. La fecha de operación sigue a la de factura, y el aviso de LIS art. 11.3 aparece cuando cambia el ejercicio.
  - No hay desbordamiento horizontal en móvil. `/expenses?create=1` y `/billing/historical-invoices` llevan a la pantalla nueva.
  - Corregido: el estado de la fila CSV aparecía como «registered». La entrada `registered` del catálogo, que ya existía, pisa la traducción de «Registered»; el panel usa ahora «Registrada».
  - Pestañas en móvil: ahora forman una rejilla de una columna por pestaña con texto centrado y caben en una sola fila; desde `sm` se mantiene la barra horizontal. Verificado a 375 px.
  - Error de consola «An unknown error occurred when fetching the script»: es el registro de `commercial-field-sw.js`, ya existente.
    - Lo rechaza el navegador integrado del entorno de trabajo, pero el script responde 200 con `application/javascript` y su sintaxis es válida.
    - La aplicación ya captura el fallo, así que no se cambia nada.
    - Falta confirmar en Chrome o Safari reales que el registro funciona.
- La pestaña de pedido factura las líneas pendientes. Ajustar líneas, portes o diferencias se sigue haciendo en la ficha de compra, que ya usa las mismas fechas y el mismo servicio.
- CSV v2: solo proveedores españoles y régimen general.
- La preparación sigue limitada a la ventana de ejercicios 2024–2026.

### Secuencia fiscal confirmada por el usuario — 303 → 390 → 347, 03/12/2026

**Decisión del usuario (03/12/2026), que prevalece sobre la cartera del 28/11 en este punto:** el modelo **347** es una obligación que también hay que cubrir. Se **añade** a la cartera autorizada (303, 390, 111, 190, 115, 200 y 347). La fila 18/12 («390 y después 347») se mantiene.

**Orden de trabajo:**
1. **303.** Terminar el ejercicio en curso (2026) y las adaptaciones específicas de los ejercicios anteriores **2025** y **2024**, cada uno con sus instrucciones y diseños oficiales por periodo. Un ejercicio no hereda reglas ni casillas de otro.
2. **390** de cada ejercicio (2024, 2025 y 2026), conciliado con los 303 y los libros del mismo ejercicio.
3. **347** de cada ejercicio, una vez terminados los 390.

Las retenciones (111 → 190), el 115 y el 200 siguen en la cartera, después de esta secuencia salvo nueva indicación. Se mantienen los criterios de siempre: fuentes AEAT/BOE por ejercicio y periodo, no inventar datos, distinguir «no disponible» de cero, `ready=false` mientras falte evidencia y no reescribir históricos.

### FIN-03.303 — diseños oficiales por ejercicio y trimestre 2024, 2025 y 2026, incremento local 03/12/2026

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

## UNI-FR — publicación en producción, 03/12/2026

- PR #166 fusionada en `main` como merge commit `7971f8e`, que incluye `98203b4` (alta unificada) y `f455a68` (contrato de exclusiones i18n de `deploy02`).
- Antes de fusionar, CI en verde: PHP 8.4, PHP 8.5 y lint. El primer intento falló porque `tests/deploy02-i18n.test.mjs` no tenía revisadas las 15 exclusiones nuevas. Lección: ejecutar también `npm run test:frontend` antes de abrir la PR.
- Laravel Cloud desplegó `depl-a35fdcd2-ea80-4fc7-aa2d-89abe3812370` sin errores, con el commit `7971f8e` de la rama `main`, a las 18:08:28 UTC.
- Migración: el despliegue **no** la ejecutó. El entorno tiene `deployCommand` vacío y el build no incluye `migrate`. `migrate:status --pending` la mostraba pendiente.
  - Se aplicó con `cloud command:run`: `php artisan migrate --force --path=database/migrations/2026_12_03_090000_add_received_invoice_intake_dates.php`, con resultado DONE en 849 ms y salida 0.
  - Ya no quedan migraciones pendientes.
  - Entre las 18:08:19 y las 18:12:20, los logs no muestran respuestas 5xx ni errores de columna. Solo hay un «error waiting on adopted process» a las 18:09:03, del reinicio de procesos.
- Comprobaciones tras el despliegue: `/up` y `/login` responden 200, y `/billing/supplier-invoices/new` redirige a `/login` sin sesión.
- Etiqueta `v2026.12.03.1`.
- Pendiente:
  - Revisar la pantalla en producción con una sesión real.
  - Corregir `docs/deployment-laravel-cloud.md`: dice que el despliegue ejecuta `migrate --force`, pero las migraciones se aplican a mano con `cloud command:run`. Otra opción es configurar `php artisan migrate --force` como comando de despliegue.
  - Incorporar `main` a `develop`, que no contiene esta rama.


### FIN-03.303 — histórico de 303 presentados y conciliación por casilla, incremento local 03/12/2026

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

## UI-AUDIT — revisión visual de modo claro y oscuro, incremento local 03/12/2026

**Revisado:** web pública (`/`, `/servicios`, `/contacto`, `/proyectos`) y las diez portadas del ERP (inicio, comercial, proyectos, operaciones, almacén y compras, facturación, contabilidad, finanzas, fiscal, empresa). Cada una en claro y en oscuro, a 1024 px y a 375 px. Contraste WCAG medido elemento a elemento con un script en el navegador, más capturas. También se inventariaron las clases de color fijas de `resources/js`: 137 apariciones en 42 ficheros sin variante `dark:`. Muchas son puntos o fondos sólidos que valen en los dos modos, y `app.css` ya convierte `bg-white` y `text-slate-900` dentro del shell.

**Corregido, solo CSS y clases, verificado en ambos modos:**
- Contador de avisos de la barra superior: en claro, el texto y el fondo eran del mismo rojo (contraste 1:1). Ahora el texto es blanco (`action-center.tsx`).
- Finanzas en oscuro se quedaba entera en claro, con lienzo y tarjetas blancos y «Más herramientas» invisible. Se añade su paleta oscura en `finance.css`.
- Proyectos en oscuro: título, cifras y enlaces en azul marino sobre fondo oscuro (1.07:1). Se añade la paleta oscura en `app.css`, incluidas las etiquetas de estado.
- Parrilla de planificación de Operaciones en oscuro: cabecera clara con texto blanco (1.02:1) y bordes blancos. Se corrigen también las tablas, los filtros y las etiquetas.
- Etiquetas de estado de facturación (`billing-state`):
  - en claro, «Pendiente», «Borrador», «Vencida», «Emitida» y «Pagada» subían de entre 2.4 y 4.3:1 a 4.5:1 o más;
  - en oscuro tenían fondo claro, y en las tarjetas móviles el texto quedaba gris sobre ese fondo. Ahora usan una paleta oscura común.
- Tablas, tarjetas móviles y panel «Información clave» de facturación, que también usan Finanzas y Fiscal: tenían fondos y enlaces claros en oscuro.
- Paginación de Fiscal: el número de la página activa salía azul sobre verde (1.17:1) en claro. La regla de enlaces de `fiscal.css` ya no afecta a los botones.
- Gráficos de Inicio y Comercial: en oscuro, las series «Presupuestos», «Gastos» y «Resultado» casi no se veían (1.3 a 2.8:1). Ahora usan variables con valor para cada modo, y el texto de las leyendas de los gráficos del shell usa el color del texto principal.

**Comprobaciones:** `npm run types:check`, `npm run test:frontend` (107/107) y ESLint en los TSX tocados pasan. Prettier queda limpio en todo lo añadido; los CSS ya tenían diferencias de formato antes de este cambio.

**Pendiente, para que decida el usuario:**
- ~~**Tokens incoherentes**~~: resuelto con la escala oscura única. Ver «UI-AUDIT.2» más abajo.
- **Contraste justo en textos secundarios:** quedan entre 3.3 y 4.4:1 en claro. Son los textos de estado vacío, las cabeceras de tabla con `#62778b` sobre `#f5f5f5` y los `small` de facturación (`#8c9eb0`, 2.75:1). Requieren decidir un gris secundario común más oscuro.
- **Leyenda propia de Facturación** (`.billing-legend`): «Cobros» en `#71d3ab` sobre blanco (1.8:1). Como el texto toma el color de la serie, la corrección cambia la identidad del gráfico.
- **Tamaño de letra:** etiquetas de estado y tablas de facturación en 9–10 px, por debajo de lo legible en móvil.
- **Desbordamiento (resuelto en UI-AUDIT.3):** en Operaciones a 1024 px, la tarjeta de planificación (`ops-planning-layout`) mide 1128 px y queda recortada. En Contabilidad a 1024 px, `shell-actions` sobresale 28 px.
- **Web pública:** es solo en claro por diseño y no sigue la preferencia oscura del sistema. Sin incidencias de contraste ni desbordamiento a 375 px.
- **Sin revisar:** pantallas de detalle y formularios de cada área. Las 137 clases fijas inventariadas en TSX quedan sin tocar: sobre todo `legal/show.tsx`, `commercial-people/agreements.tsx`, `billing/historical-invoices.tsx`, `planning-scenarios/index.tsx` y los `text-*-700` sin `dark:` de `work-orders`, `installation-form` y `accounting/index`.

### FIN-03.303 — 303 mensual (fase 1, sin migraciones), incremento local 03/12/2026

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

### UI-AUDIT.2 — escala oscura única, incremento local 03/12/2026

Lo aprobó el usuario: «unifica los colores del modo oscuro en una sola escala».

**Tono base: 165 (verde) con croma bajo.** Es el tono que ya usaban el fondo oscuro raíz, facturación y almacén, y el verde de marca del sidebar (`#003c32`) y del primario (`#007e59`). Con croma de 0,012–0,018 los neutros se leen como grises cálidos y armonizan con el sidebar verde sin teñir el contenido. Los neutros grises (`oklch(0.205/0.269 0 0)`) chocaban con ese fondo verdoso.

**Escala (`resources/css/app.css`, bloque `.dark`):**

| Variable | Valor | Uso |
| --- | --- | --- |
| `--dk-canvas` | `oklch(0.18 0.012 165)` | fondo de página (`--background`, `--shell-canvas`) |
| `--dk-surface-1` | `oklch(0.22 0.014 165)` | tarjetas y paneles (`--card`) |
| `--dk-surface-2` | `oklch(0.26 0.014 165)` | cabeceras de tabla, campos, popovers (`--muted`, `--secondary`, `--popover`) |
| `--dk-surface-3` | `oklch(0.31 0.018 165)` | hover y elementos activos (`--accent`) |
| `--dk-border` / `--dk-border-strong` | `oklch(0.35 / 0.42 …)` | bordes y bordes de campos (`--border`, `--input`) |
| `--dk-text` / `--dk-text-muted` | `oklch(0.97 0.006 165)` / `oklch(0.77 0.016 165)` | texto principal y secundario |
| `--dk-accent`, `-strong`, `-muted`, `-surface`, `-fill`, `--dk-on-accent` | 0,84 / 0,72 / 0,47 / 0,30 / 0,53 en tono 165; blanco | texto verde, series, bordes, fondos tintados, botón primario |
| `--dk-sidebar`, `-accent`, `-border`, `-text` | `oklch(0.23 0.04 165)`… | barra lateral; sustituye el `#003c32` fijo en oscuro |
| `--dk-link` | `oklch(0.81 0.08 240)` | enlaces de tablas |
| `--dk-success/info/warning/danger/neutral` (+ `-surface`) | tono semántico y superficie translúcida | etiquetas de estado |

**Qué se ha cambiado:**
- Los tokens estándar (`--background`, `--card`, `--muted`, `--border`, `--sidebar-*`…) apuntan a la escala.
- `.arevantes-shell` en oscuro ya no fija `--border` en gris neutro ni el `--muted-foreground` neutro. Su `--sidebar` y el fondo fijo de `[data-sidebar='sidebar']`, incluido el degradado del menú móvil, usan la escala.
- Todos los literales de color dentro de reglas `.dark` de sección usan ahora variables (148 sustituciones, además del bloque `.dark` raíz reescrito a mano): `#101b1a`, `#172522`, `#1d2d29`, `#14211e`, `#223832`, el oklch 165 de facturación y almacén, los verdes `#7ddcaf`/`#76d5ad`/`#79d8b2`/`#8bdabb`… Están en `accounting.css`, `company.css`, `billing.css`, `supply.css`, `fiscal.css`, `finance.css`, `mobile-app.css` y en los bloques de proyectos, operaciones, clientes, presupuestos e inicio de `app.css`. Solo quedan dos sombras negras.
- Restos claros encontrados al verificar y llevados a la escala: iconos de KPI de Comercial, tooltips de Recharts, bordes de cabecera y paginación de paneles de facturación (también en Empresa, Contabilidad y Fiscal), chips y estados de Inicio, pestañas de Contabilidad, leyenda e importes de Facturación, «Más filtros» de Operaciones y nota de capacidad de Inicio en móvil.
- Todas las reglas nuevas empiezan por `.dark`: el modo claro no cambia por construcción.

**Verificación (navegador, `http://localhost:8000`):**
- Antes de tocar nada se guardó una referencia por página y ancho: contraste de cada texto en oscuro y una huella de color, fondo y bordes de cada elemento en claro.
- Diez portadas más la portada pública, a 1024 y a 375 px. A 375 px, la referencia de la pública se tomó después del cambio porque la página se recargaba sola durante la medición.
- En claro, 0 elementos cambiados en todas. En oscuro, 0 textos que bajen de su contraste anterior por debajo de 4,5:1.
- Textos que estaban por debajo de 4,5:1 y ahora no: 7 en Contabilidad, 5 en Facturación, 1 en Operaciones móvil, 1 en Inicio móvil y 2 en Finanzas móvil.
- Solo quedan, en Facturación, dos «●» decorativos de la leyenda a 4,49:1. Como indicador gráfico basta con 3:1.
- Ningún borde claro (luminosidad media > 200) en oscuro en las diez portadas.
- Comprobado también el menú lateral móvil en oscuro.
- `npm run types:check` y `npm run test:frontend` (107/107) pasan. Prettier queda limpio en todas las líneas tocadas.

**Pendiente:**
- Los colores de modo claro de las secciones siguen en hex propios. Una escala clara equivalente sería el paso siguiente si se quiere el mismo criterio en los dos modos.
- Los chips de colores pastel de los módulos del menú móvil siguen siendo claros en oscuro. Son legibles, pero no usan la escala.
- Las clases Tailwind fijas en TSX (`text-*-700`, `bg-white`…) quedan fuera de esta escala. Siguen pendientes, como indica la sección anterior.
- Las pantallas de detalle y los formularios no se han revisado en oscuro.
- ~~Contabilidad a 1024 px: la cabecera comprime el título y los botones desbordan.~~ Resuelto en UI-AUDIT.3.

### UI-AUDIT.3 — desbordamientos de Operaciones y Contabilidad, incremento local 03/12/2026

**Implantado (solo CSS, `resources/css/app.css`):**
- Operaciones: dentro de `@media (max-width: 1100px)`, `.ops-dashboard-main` pasa de `1fr` a `minmax(0, 1fr)`. La columna ya no se ensancha hasta el ancho mínimo de la parrilla de planificación. La parrilla conserva su propio desplazamiento horizontal; la página no lo tiene.
- Cabecera común (`.shell-page-heading` y `.shell-actions`): entre 640 y 1279 px, la cabecera admite salto de línea, el título reserva al menos 240 px y las acciones pueden encogerse y saltar de línea, alineadas a la derecha. En Contabilidad a 1024 px, el selector de año y los cuatro botones pasan debajo del título y no se pierde ninguno. Por encima de 1279 px y por debajo de 640 px (donde la cabecera ya era una columna) las reglas no aplican.

**Verificación (navegador, `localhost:8000`, claro y oscuro):**
- `scrollWidth == clientWidth` a 1024, 768 y 375 px en las diez portadas (Inicio, Comercial, Proyectos, Operaciones, Almacén y compras, Facturación, Contabilidad, Finanzas, Fiscal, Empresa). El título de la cabecera mide entre 268 y 728 px según la página; ninguno queda a 0.
- A 1280 px, posiciones y tamaños de la cabecera idénticos a los previos en las diez portadas. Se compararon reaplicando las reglas anteriores sobre la misma página. Una primera versión sin límite de ancho sí cambiaba Facturación, Contabilidad y Finanzas a 1280 px y se descartó.

**Pendiente:**
- A 1280 px, Contabilidad sigue comprimiendo el título a unos 200 px en dos líneas, sin desbordar. Se mantiene así por el requisito de no cambiar nada a partir de 1280 px.
- Las pantallas de detalle no se han revisado a estos anchos. Corresponde al punto de acciones en móvil.

### UI-AUDIT.4 — gris secundario común, incremento local 03/12/2026

**Implantado (CSS):**
- Nuevo token `--text-secondary` en `app.css`: `#566a7d` en claro (5,6:1 sobre blanco; 5,1:1 sobre `#f5f5f5`; 4,8:1 sobre el verde claro más oscuro de las superficies) y `var(--dk-text-muted)` en oscuro. Se declara en `:root`, `.dark` y `.arevantes-shell`, de modo que también sirve fuera del shell.
- `--muted-foreground` del shell (antes `#62778b`, 4,25:1 sobre `#f5f5f5`) y los `--muted-foreground` propios de Contabilidad, Empresa y Facturación pasan a `var(--text-secondary)`.
- Se sustituyen por el token los grises secundarios fijos que no llegaban a 4,5:1: estados vacíos (`.billing-empty`, `.projects-empty`, `.ops-empty`…), cabeceras de tabla, `small` de Facturación (`#8c9eb0`, 2,5:1), notas, etiquetas de filtros, paginación y textos de tarjetas móviles. Archivos: `app.css` (Proyectos y Operaciones), `accounting.css`, `billing.css`, `company.css`, `fiscal.css` y `mobile-app.css`.
- Ajustes de color de acento en texto pequeño que tampoco llegaban: pestaña activa de Contabilidad y Empresa (`#00865e` → `#007e59`, el verde primario del shell; el borde no cambia), enlaces de Proyectos (`#008b68` → `#007e59`) e importes negativos de Facturación (`#f23541` → `#c0202b`, el mismo rojo de «Vencida»).

**Verificación (navegador, claro y oscuro, 1024 y 375 px, diez portadas):** 0 textos por debajo de 4,5:1 (3:1 en texto grande), salvo los indicadores «●» de Facturación, que se tratan en UI-AUDIT.5. En oscuro no aparece ninguno nuevo.

**Pendiente:** quedan unos 80 grises fijos de modo claro en CSS de sección que ya pasan 4,5:1 y no se han tocado. Pueden migrarse al token cuando se revise cada sección.

### UI-AUDIT.5 — leyenda de Cobros y textos pequeños de Facturación, incremento local 03/12/2026

**Implantado:**
- `resources/js/pages/billing/dashboard.tsx`: la leyenda pasa de «● Facturación / ● Cobros» (texto coloreado; «Cobros» en `#71d3ab`, 1,8:1) a una muestra circular de 10 px con `aria-hidden` seguida del texto. Los textos usan las claves «Facturación» y «Cobros», que ya existían en el catálogo. Las claves «● Facturación» y «● Cobros» quedan sin uso en `catalog.json`.
- `billing.css`: las series se definen como `--billing-series-invoiced` y `--billing-series-received` en `.billing-workspace` y las usan el gráfico y la leyenda. El texto de la leyenda va en `var(--foreground)` a 12 px, con salto de línea si no cabe.
- **Tono de series ajustado:** «Cobros» pasa de `#7bdeb0` (1,6:1 sobre blanco) a `#2ba57a` (3,1:1), y «Facturación» de `#009565` a `#00694f` (6,5:1) para que las dos líneas sigan distinguiéndose. En oscuro se usan `var(--dk-accent)` y `#2ba57a` (5,5:1 sobre la superficie).
- Todos los tamaños de 9, 10 y 11 px de `billing.css` pasan a 12 px: estados, tablas y sus cabeceras, `small`, leyenda, paginación, filtros, tarjetas móviles y vencimientos. Ninguno era mayúscula espaciada, así que no aplica la excepción de 11 px. Como `billing.css` también se usa en Finanzas, el cambio la alcanza.

**Verificación:** la página no tiene desplazamiento horizontal a 1024 ni a 375 px, en claro ni en oscuro. A 375 px, sin saltos raros en tarjetas ni estados. A 1024 px, las tablas ya se desplazaban dentro de su propio contenedor (`.billing-table-wrap`, `overflow-x: auto`) y ahora lo hacen algo más (de 30–128 px a 79–193 px de exceso). La página no se desplaza. `tests/deploy02-i18n.test.mjs` pasa (6/6). `npm run i18n:check` ya fallaba antes por 658 textos de otros archivos; no incluye los de la leyenda.

**Pendiente:**
- Los «●» de color de «Vencimientos próximos» y del resumen por estado son indicadores gráficos. El ámbar (`#ffb743`) queda a 1,7:1 sobre blanco, por debajo del 3:1 de elementos gráficos.
- Revisar el ancho de columnas de las tablas de Facturación a 1024 px para reducir el desplazamiento interno.

### UI-AUDIT.6 — acciones de cabecera en móvil, incremento local 03/12/2026

**Solución común:** no hace falta un patrón nuevo. Por debajo de 640 px, `.shell-page-heading` ya es una columna y `.shell-actions` ocupa el 100 % con `flex-wrap: wrap`. Entre 640 y 1279 px se aplica la regla de UI-AUDIT.3. Las pantallas con muchas acciones ya usan el patrón existente «Más acciones» (por ejemplo, el detalle de factura). La acción principal queda siempre en la primera fila.

**Corregido:**
- En oscuro, los botones `outline` de la cabecera de las fichas de Facturación (por ejemplo, `/sales/3`: «Corregir factura», «Cobrar», «PDF»…) tenían fondo blanco y texto claro, porque `.billing-workspace .bg-background` fija `#fff` y su variante oscura solo cubría `.billing-panel`. Se amplía la regla oscura a `.billing-workspace .shell-actions .bg-background` (`billing.css`).

**Verificación (claro y oscuro):** `scrollWidth == clientWidth` a 375, 768 y 1024 px en las diez portadas y en `/sales/3`, `/billing/suppliers/expense/18`, `/opportunities`, `/quotes`, `/people`, `/accounting/accounts`, `/accounting/fixed-assets` y `/workspace/modules/accounting/books`. Ningún botón de cabecera queda fuera de la pantalla. Lo único que pasa del borde son pestañas dentro de barras con desplazamiento propio («Actividad», «Pagos», «Cuentas financieras»), y es lo esperado. A partir de 1280 px no cambia nada (UI-AUDIT.3).

**Pendiente:**
- A 375 px, el detalle de factura reparte siete acciones en cuatro filas. Se podrían pasar más acciones secundarias a «Más acciones», pero es una decisión de diseño.
- El título de la pestaña de `/accounting/fixed-assets` está en inglés («Fixed assets»).

### UI-AUDIT.7 — leyendas de gráficos en móvil, incremento local 03/12/2026

**Solución común (`app.css`, `@media (max-width: 1023px)`):** todas las leyendas Recharts del shell (`.recharts-default-legend`) pasan a flex con salto de línea y separación de 6 × 14 px. Cada elemento queda como `inline-flex`, con una muestra de 12 px y texto de 12 px. El color del texto es el común (`--foreground`, regla ya existente `.recharts-legend-item-text`). La muestra de la leyenda de Facturación (UI-AUDIT.5) sube también a 12 px en ese tramo. No hay reglas por gráfico. A partir de 1024 px no cambia nada.

**Antes:** Comercial tenía texto de 11 px y muestras de 10 px. Finanzas y Fiscal, texto de 16 px heredado y muestras de 14 px. Las leyendas largas de Fiscal se apilaban sin separación.

**Verificación (claro y oscuro, 375 y 768 px):** Comercial, Finanzas, Fiscal y Facturación sin desplazamiento horizontal. Todas las leyendas quedan dentro del ancho, con texto de 12 px, muestras de 12 px y color de texto `oklch(0.145 0 0)` en claro y `--dk-text` en oscuro (≥ 4,5:1). En Inicio y Contabilidad, los gráficos con leyenda no se muestran por debajo de 1024 px, así que no aplica.

### UI-AUDIT.8 — tamaños de letra mínimos en móvil, incremento local 03/12/2026

**Regla común (`app.css`):** un único punto de corte, `max-width: 767px`.
- Tokens en `:root`: `--fs-min-8/9/10/11` (lectura), `--fs-caps-10/11` (mayúscula espaciada) y `--fs-micro-9/10` (micro-etiquetas). En escritorio valen el tamaño original. Por debajo de 768 px, lectura → 12 px, mayúscula espaciada → 11 px, micro-etiquetas de 10 px → 11 px.
- Las 130 declaraciones `font-size` de 8, 9, 10 y 11 px de `app.css`, `accounting.css`, `company.css`, `fiscal.css`, `finance.css`, `mobile-app.css`, `supply.css` y `public-site.css` pasan a usar estos tokens. `billing.css` ya estaba a 12 px por UI-AUDIT.5.
- En el mismo bloque móvil: las utilidades `text-[9px]`, `text-[10px]` y `text-[11px]` (20 usos en 13 TSX) pasan a 12 px; `<small>` por defecto (80 %) queda en `max(12px, 80%)`; y los campos de formulario (`input` de texto, `select`, `textarea`) a 16 px con `!important` para evitar el zoom de iOS. El `!important` es necesario porque las reglas de sección tienen más especificidad.
- Desde 768 px los tokens valen lo mismo que antes, así que 768 px y ≥1280 px no cambian.

**Excepciones (11 px o menos en móvil, a propósito):**
- Mayúscula espaciada a 11 px: `.av-eyebrow` (web pública) y las etiquetas de grupo del menú lateral.
- Micro-etiquetas a 11 px: textos de la barra inferior (`.mobile-tabbar`: «Inicio», «Menú»…), `.ops-badge` y `.supply-badge`.
- `.mobile-count` (9 px): es el punto «•» de aviso, decorativo.
- Los ejes de los gráficos Recharts (`fontSize` 10–11 en TSX, SVG) no cambian; no son texto de lectura corrida. Se deja anotado.
- El `<span>` oculto que Recharts usa para medir texto aparece en el barrido, pero no es visible.

**Verificación:** a 375 px, ningún texto visible por debajo de 12 px fuera de las excepciones, en las diez portadas, `/people`, `/sales/3` y la portada pública. No hay campos por debajo de 16 px y la página no tiene desplazamiento horizontal, en claro ni en oscuro.

### UI-AUDIT.9 — espaciados en móvil, incremento local 03/12/2026

**Escala común (`app.css`, `:root`):** `--space-gutter-mobile: 16px`, `--space-section-mobile: 16px`, `--space-card-mobile: 16px`, `--space-stack-mobile: 8px`, `--touch-target: 44px` y `--mobile-fab-clearance: 64px`. Las secciones deben usarlas en lugar de literales cuando se revisen. Por ahora, las reglas comunes de abajo las consumen.

**Medido a 375 px (diez portadas, `/people`, `/sales/3`):**
- Márgenes laterales: 16 px en todas. Correcto, sin cambios.
- Bottom nav: `.mobile-app` ya reservaba 66 + 16 px, así que no había contenido oculto bajo la barra. El «+» flotante (52 px, a 136 px del borde) sí tapaba la última línea del contenido en todas las páginas (por ejemplo «Evolución mensual» en Inicio y el importe de la última tarjeta en Facturación).
- Controles de 36–40 px de alto: campos y botones de filtros de Contabilidad, selects de Clientes y botones de cabecera.
- En Clientes, el select «Tipo» se salía de su tarjeta. El elemento de la rejilla no podía estrecharse (`min-width: auto`). Fallo previo, independiente del tamaño de letra.

**Implantado:**
- `@media (max-width: 1023px)`: `.mobile-app .mobile-page-content` añade `padding-bottom: var(--mobile-fab-clearance)`. Al final del scroll, el contenido termina entre 10 y 98 px por encima del «+» en todas las páginas medidas (Inicio, 61 px).
- `@media (max-width: 767px)`: dentro de `main`, botones, selects y campos de texto tienen `min-height: var(--touch-target)`. Quedan fuera las tablas, las casillas y los interruptores.
- Clientes: `.customers-filter` y su `select` con `min-width: 0` y `width: 100%`.

**Verificación:** sin desplazamiento horizontal a 375 y 768 px en claro y en oscuro. A partir de 1024 px no aplica ninguna de estas reglas.

**Excepciones y pendiente:**
- Los enlaces de texto («Ver todos», migas de pan, «Ver CRM») siguen por debajo de 44 px de alto (17–32 px). Cumplen el mínimo AA de 24 × 24 px salvo las migas (17 px). Agrandar su zona táctil cambiaría la composición; queda como propuesta.
- Las secciones aún no consumen `--space-*` en sus CSS. La migración de literales es el paso siguiente.

### UI-AUDIT.10 — colores fijos de TSX sin variante oscura, incremento local 03/12/2026

**Criterio:** para que el modo claro no cambie, no se sustituyen clases. A cada clase fija se le añade su variante `dark:` con un token del tema. Mapeo: grises de texto 800–950 → `dark:text-foreground`; grises 400–700 → `dark:text-muted-foreground`; `bg-white` → `dark:bg-card`; fondos grises 50–100 → `dark:bg-muted`; bordes grises 100–300 → `dark:border-border`; rojo, verde, ámbar, azul y violeta 600–900 de texto → su tono 300; fondos de color 50–100 → `dark:bg-<color>-500/15`; bordes de color 100–300 → `dark:border-<color>-500/40`. Solo se aplica si la línea no tenía ya una variante oscura de esa propiedad.

**Implantado:** 83 líneas en 26 TSX. Los de más cambios son `commercial-people/agreements.tsx` (15), `planning-scenarios/index.tsx` (11), `installations/installation-form.tsx` y `accounting/index.tsx` (5 cada uno). Además:
- `commercial-people/agreements.tsx`: la página tenía `dark:[&_input]:bg-white dark:[&_input]:text-slate-900`, que forzaba campos blancos en oscuro. Pasa a `dark:[&_input]:bg-card dark:[&_input]:text-foreground`, coherente con el fondo oscuro de la página.
- `billing/dashboard.tsx`: leyenda (UI-AUDIT.5).
- De 186 apariciones sin variante oscura quedan 68, todas a propósito.

**Se dejan sin variante, y por qué:**
- Rellenos sólidos con texto blanco (`bg-emerald-600 text-white`, insignias `bg-emerald-700`, puntos `bg-green-600` y `bg-amber-500`, marcadores de `installation-map.tsx`): funcionan igual en los dos modos.
- Tintes con transparencia (`bg-emerald-500/5`, `border-emerald-500/30`) y superposiciones `bg-black/80` de `ui/dialog` y `ui/sheet`: válidos en ambos modos.
- `layouts/auth/auth-split-layout.tsx` (`bg-zinc-900` con texto blanco): panel de imagen, oscuro en los dos modos.
- Los componentes `ui/*` de shadcn no se tocan.
- ~~`pages/legal/show.tsx` (19)~~: usa fondos claros fijos (`bg-[#f7f8f4]`), así que añadir texto claro en oscuro lo dejaría ilegible. Se revierte aquí. Resuelto en UI-AUDIT.11, con fondos y textos oscuros a la vez.
- `pages/billing/historical-invoices.tsx` (28): **sin uso**; lo sustituye `components/received-invoices/csv-panel.tsx`. No se toca ni se borra.
- Las clases que ya aplica `app.css` dentro del shell (`.dark .arevantes-shell :is(.bg-white, .bg-slate-50…)`) quedan además cubiertas por esa regla.

**i18n:** no se ha cambiado ningún texto visible. Como hallazgo, `after-sales/improvement-decision-inbox.tsx` tiene insignias en inglés sin traducir («Effective in use», «Applied», «Approved for application»).

**Verificación:** en claro, sin cambios por construcción (solo se añaden variantes `dark:`). En oscuro, contraste ≥ 4,5:1 sin incidencias en `/accounting`, `/work-orders/manage` y `/commercial/people/2/agreements` (se abrieron navegando, sin enviar nada). `npm run types:check` pasa y `npm run test:frontend` da 107/107. Prettier: los 12 archivos que estaban formateados se reformatean (orden de clases) y quedan limpios; los 7 que ya no lo estaban (`accounting/index`, `operations/index`, `quotes/show`, `tax/issued-classification`, `tax/issued-event-evidence`, `work-orders/index`, `billing/dashboard`) no se reformatean para no tocar líneas ajenas. ESLint: 5 errores previos de imports y líneas en blanco en `economic-review/show.tsx` y `tax/issued-classification.tsx`, ajenos a este cambio.

### UI-AUDIT.11 — web pública en modo oscuro y selector de tema, incremento local 04/12/2026

**Mecanismo:** el mismo que el ERP. `initializeTheme()` pone la clase `dark` en `html` a partir de `appearance` (localStorage y cookie), y por defecto sigue al sistema. La web pública no tiene preferencia propia: el tema que se elige en la web vale también en el ERP, y al revés.

**Implantado:**
- `public-site.css`: al final del archivo hay un bloque `.dark .av-site` que usa la escala oscura única (`--dk-*`):
  - `--av-paper` → `--dk-canvas` y `--av-ink` → `--dk-text`, con `color-scheme: dark`;
  - superficies: héroe, `av-tinted`, `av-benefits` y `av-brands` → `surface-1`; tarjetas de proyecto y foto ausente → `surface-2`;
  - el degradado del héroe usa `--dk-canvas` (horizontal en escritorio, vertical a ≤760 px), así que el titular sigue sobre fondo oscuro;
  - textos secundarios → `--dk-text-muted`; bordes → `--dk-border` y `--dk-border-strong`;
  - botón principal y filtro activo → `--dk-accent-fill`, y el botón claro de la banda de llamada a la acción → fondo `--dk-text` con verde de marca;
  - campos del formulario de contacto → `surface-2`, borde fuerte y texto claro; error → `--dk-danger`; aviso de estado → `--dk-success-surface`.
- **Marca:** se conservan sin cambios `--av-green` (banda de llamada a la acción), las fotos, `av-network-art`, los pies de foto y las viñetas. El logotipo usa la variante oscura que ya existía (`canonicalDarkLogoUrl`, `arevantes-logo-dark.svg`); no se ha creado ninguna.
- `pages/legal/show.tsx` (aviso legal, privacidad y cookies): se añaden variantes `dark:` con los tokens `--dk-*` para fondo, cabecera, textos, tarjetas, tabla, enlaces y pie. El logotipo cambia a `brand.darkLogoUrl` en oscuro.
- **Selector de tema (cabecera pública):** el componente `ThemeSwitch` está en `components/appearance-tabs.tsx` y reutiliza `useAppearance`.
  - Es un grupo `role="group"` («Tema de color») con tres botones de icono: claro, oscuro y sistema.
  - Cada botón lleva `aria-label`, `title` y `aria-pressed`, y se maneja con teclado (Tab, Intro y Espacio).
  - El estado visible es un relleno verde de marca en claro y `--dk-accent-fill` en oscuro.
  - En escritorio va al final de la navegación. A ≤760 px va dentro del menú móvil con botones de 44 px, porque junto al logo y la hamburguesa no cabe a 375.
  - En `site-header.tsx` no se añade ningún literal; los textos están en `appearance-tabs.tsx`.
  - Clave nueva en `catalog.json`: «Tema de color» (en/es). Las etiquetas de los botones se unifican en UI-AUDIT.12.

**Verificación:**
- Páginas: `/`, `/servicios`, `/servicios/energia`, `/proyectos`, `/proyectos/autoconsumo-vivienda-rural-axarquia`, `/empresa`, `/proceso`, `/contacto` (el formulario no se envía), `/privacidad`, `/cookies` y `/aviso-legal`.
- Resultado a 1280, 1024 y 375 px, en claro y oscuro: 0 textos por debajo de 4,5:1 (3:1 en texto grande) y `scrollWidth == clientWidth`.
- Hubo un fallo y se corrigió: «Cuéntanos tu proyecto» de la banda final daba 2,53:1 en oscuro por especificidad (`:is()`).
- El selector cambia la clase, el logotipo y `aria-pressed`. Al terminar se dejó `appearance=system`.
- En claro no hay cambios por construcción: todas las reglas nuevas van bajo `.dark`, salvo el propio selector.
- `npm run types:check` pasa; `test:frontend` da 107/107; `tests/deploy02-i18n.test.mjs` da 6/6; ESLint y Prettier no dan errores en los archivos tocados.
- `npm run i18n:check` sigue en 658 textos ausentes, todos previos; ninguno es de este cambio.

**Pendiente:**
- ~~El borde de los campos en oscuro (`--dk-border-strong` sobre `surface-2`) queda por debajo de 3:1.~~ Resuelto en UI-AUDIT.12 en la escala común (`--dk-input-border`).
- ~~`appearance-tabs.tsx` (`AppearanceToggleTab`, ajustes del ERP) sigue con las etiquetas «Light», «Dark» y «System».~~ El catálogo traducía «Light» como «Luz». Resuelto en UI-AUDIT.12.

### UI-AUDIT.12 — etiquetas de tema y borde de campos en oscuro, incremento local 04/12/2026

**Etiquetas del selector de tema (web y ERP):**
- `components/appearance-tabs.tsx` tiene una sola lista `themeOptions` con «Claro», «Oscuro» y «Sistema», compartida por `AppearanceToggleTab` (ajustes del ERP) y `ThemeSwitch` (cabecera pública).
- En inglés se muestran Light, Dark y System en los dos sitios.
- Los botones del ERP también llevan ya `type="button"` y `aria-pressed`.
- Catálogo:
  - claves nuevas «Claro» (en Light) y «Oscuro» (en Dark);
  - en «Sistema», en pasa de «Sistema» a «System»; también es correcto para los usos «Sistema» como autor por defecto (presupuestos, oportunidades, contabilidad y expediente de RR. HH.);
  - en «Light», es pasa de «Luz» a «Claro»;
  - se retiran las claves «Tema claro», «Tema oscuro» y «Tema del sistema» de UI-AUDIT.11.
- «Light» no tiene otros usos en el código (`resources/js`, `app`, `resources/views`), así que no hace falta separar significados. «System» sí aparece como autor por defecto en varias pantallas en inglés; no se toca.

**Borde de campos en oscuro (escala común):**
- Token nuevo `--dk-input-border: oklch(0.58 0.014 165)`. En `.dark`, `--input` apunta a él (antes `--dk-border-strong`, 0.42).
- Contraste frente a la superficie donde se apoya el campo: lienzo 4,41:1, `surface-1` 4,05:1, `surface-2` 3,63:1 y `surface-3` 3,07:1. Antes era de 1,55 a 2,23:1.
- Afecta también a los otros controles que usan `border-input`: botón `outline`, `toggle`, casilla y OTP. También ganan los 3:1 de componente no textual.
- El fondo `dark:bg-input/30` de los campos shadcn se aclara un poco. El texto y el marcador de posición siguen por encima de 4,5:1.
- Secciones que redefinían `--input` en oscuro y pasan al token: `accounting.css` y `company.css` (antes `--dk-border-strong`) y `supply.css` (antes `--dk-border`).
- Reglas oscuras de campo con `border-color: var(--border)` que pasan a `var(--input)`: `billing.css`, `fiscal.css`, `supply.css` y `accounting-mobile07.css` (libro diario).
- `app.css` tiene una regla nueva, solo en oscuro y dentro del shell:
  - aplica `border-color: var(--input)` a `input`, `select` y `textarea` que no tienen clase Tailwind `border-*`;
  - quedan fuera las casillas, los radios, los rangos, los archivos, el color, `:focus` y `[aria-invalid='true']`;
  - cubre los muchos campos con CSS de sección que usan `var(--border)` en los dos modos, como los filtros del CRM y de Clientes.
- Web pública: los campos del formulario de contacto usan `--dk-input-border`.
- El modo claro no cambia: todo va bajo `.dark`.

**Verificación (navegador, oscuro, sin enviar ningún formulario):**
- Campos con borde por debajo de 3:1 frente a su superficie:

  | Página | Campos | Por debajo de 3:1 |
  |---|---|---|
  | `/contacto` | 6 | 0 |
  | `/billing` | 3 | 0 |
  | `/opportunities` | 14 | 0 (antes 11) |
  | `/people` | 6 | 0 (antes 5) |
  | `/quotes` | 9 | 0 (antes 8) |
  | `/accounting/accounts` | 7 | 0 (antes 6) |
  | `/workspace/modules/accounting/books` | 2 | 0 (antes 1) |
  | `/sales/3` | 1 | 0 |
  | `/billing/suppliers/expense/18` | 1 | 0 |
  | `/commercial/people/2/agreements` | 49 | 0 |
  | `/work-orders/manage` | 1 | 0 |
  | `/settings/appearance` | 1 | 0 |

- En `/settings/appearance` el selector muestra «Claro», «Oscuro» y «Sistema» con `aria-pressed` correcto.
- `npm run types:check` pasa; `test:frontend` da 107/107; `tests/deploy02-i18n.test.mjs` da 6/6; ESLint y Prettier sin errores en `appearance-tabs.tsx` y `public-site.css`.
- `npm run i18n:check` sigue en 658, todos previos; ninguno de los nuevos textos falta.
- Las CSS de sección tocadas (`app`, `accounting`, `company`, `supply`, `billing`, `fiscal`, `accounting-mobile07`) ya no pasaban Prettier antes de este cambio. No se reformatean para no tocar líneas ajenas.

**Pendiente:** la página de ajustes de apariencia del ERP (`settings/appearance.tsx`) sigue con título y descripción en inglés en el código («Appearance settings»). Depende del catálogo y queda fuera de este alcance.

### FIN-03.303 — casillas 10–13 (IVA autoliquidado) y sus deducciones, incremento local 03/12/2026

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

### UI-AUDIT.13 — verificación independiente y avisos contables, incremento local 04/12/2026

- **Estado:** implantado en local, sin commit ni publicación.
- **Verificación:**
  - `types:check` correcto, `test:frontend` 107/107, `build` correcto; los errores de ESLint son todos anteriores.
  - Auditoría automática en el navegador (desbordamiento, letra < 11,5 px, contraste WCAG AA) de `/`, `/dashboard`, `/commercial`, `/operations`, `/supply`, `/billing`, `/accounting`, `/finance`, `/fiscal`, `/company` y `/billing/supplier-invoices/new`, en oscuro a 375 px y en claro a 1280 px.
  - Resultado: sin desbordamiento horizontal y sin contraste insuficiente, salvo un falso positivo (el rótulo sobre la imagen de la portada).
- **Correcciones en `resources/css/accounting.css`:**
  - `.accounting-notice` mantenía fondo claro en modo oscuro (contraste 1,96:1). Ahora usa `--dk-surface-1` y `--dk-border`.
  - Variantes oscuras para `.accounting-state` (y `.draft`) y `.accounting-alert`, con la escala `--dk-*` de estado.
  - `.accounting-muted` en claro pasa de `#728394` (3,7:1) a `#5b6b7a` (≈5,5:1).
- **Pendiente, a decidir:** en escritorio quedan textos de 10–11 px (etiquetas de KPI y gráficos de `/dashboard`, `/fiscal` y `/supply`). Es una decisión de densidad de diseño; los ajustes de UI-AUDIT solo cubrían móvil.
- **Criterio de aceptación:** la misma auditoría sin desbordamiento ni contraste < 4,5:1 (3:1 en texto grande) en ambos modos.

**Confirmación del usuario (04/12/2026):** la inversión del sujeto pasivo nacional y los servicios de proveedores de fuera de la UE se deducen en 28–31, como operaciones interiores. Queda confirmado el criterio por exclusión aplicado en `SelfAssessedVat::boxes()`; no hay cambios de código.

### FIN-03.303 — importaciones (32–35) y casillas condicionadas por el censo (44, 65, 66, 68), incremento local 04/12/2026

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

### FIN-05.390 — histórico, cálculo anual, obligación y conciliación del 390 (2024, 2025 y 2026), incremento local 04/12/2026

- **Estado:** implantado en local, sin commit ni publicación y sin migraciones. Plan aprobado por el usuario el 04/12/2026. `ready=false` en todo momento.
- **Confirmación del usuario (04/12/2026):** Arevantes se dedica sobre todo a instalaciones fotovoltaicas, además de eléctricas, de alarmas y de videovigilancia, con transporte ocasional de paquetería. No se dedica solo al arrendamiento de inmuebles urbanos, así que esa exoneración no le aplica. Se guarda como `Model390Obligation::ACTIVITY_BASIS`.
- **Fuentes** (AEAT, consultadas el 04/12/2026; SHA-256):
  - Diseños de registro:
    - `dr390e2024.xlsx`, v1.03: `8be79bacc86034c3c7951d2ea671c030800ed9a4cc3f52b9e5d407bc19bc03f0`;
    - `dr390e2025.xlsx`, v1.02: `6d33d8a4245976e55dc31ff85065b420f76d1588110dc1eb541a8039c5e3f252`;
    - `dr390e2026.xlsx`, v1.00: `5ce047995347c2b5ad6e5d4e407f126eeb9bd214602ed7c99e9f85175176ec15`.
  - Instrucciones:
    - 2024 (`instr390.pdf`): `2af493936c21232f596df92f48768ebb92a928237103ef4dfefba1921816a0f3`;
    - 2025 (`Instrucciones_modelo_390-2025.pdf`): `26028dcb993675bf91cdf9b9fb50742c473c5fe6680735e29acdc3c560d3301d`.
  - Las instrucciones de 2026 aún no están publicadas.
  - Los diseños 2024 y 2025 tienen las mismas 375 casillas con el mismo texto. El de 2026 añade la casilla 112 (pago a cuenta por entregas de gasolinas, gasóleos y biocarburantes) y solo cambia los nombres forales de las casillas 88–90.

**Implantado:**
- **Catálogos `database/data/model390/dr390e{2024,2025,2026}.php`:**
  - generados sin editar desde el diseño de cada ejercicio, con texto, signo (N/Num), página y hash;
  - excluyen las casillas que se repiten por actividad o sector (66 y 114–118).
- **`Model390Design`:**
  - Versión por ejercicio. 2026 queda marcado como provisional.
  - Tipos de presentación según el diseño: original, sustitutiva y sustitutiva por concurso (art. 80.Tres LIVA). El 390 no tiene complementaria.
  - Mapas de casillas por tipo, con sus totales.
  - Fórmulas literales de las instrucciones 2024/2025: 33, 34, 47, 84, 86 y 108.
  - **Errata:** las dos ediciones imprimen «+46» en la fórmula 34. La 46 es una modificación del recargo que la 47 ya suma, y falta la 646, la cuota al 10 % de criterio de caja. Se aplica 646.
- **`FiledDeclarationRegistry`:**
  - admite el 390 con periodo `0A` y periodicidad `annual`, con las mismas reglas de justificante, cadena de sustituciones y bloqueo de empresa;
  - en las casillas sin signo del diseño (Num) rechaza los negativos;
  - `current()` acepta el modelo.
- **`Model390Projection`:**
  - Reagrupa por tipo los documentos y revisiones de las cuatro previsualizaciones trimestrales del 303, así que las deducciones caen en el trimestre de su revisión. No suma los resultados de los 303.
  - **Devengado:** general por tipo, rectificativas en 29/30, intracomunitarias de bienes y de servicios por tipo, y otras inversiones del sujeto pasivo en 27/28.
  - **Deducible:** interior corriente y de inversión por tipo, intracomunitario (bienes corrientes, bienes de inversión y servicios) por tipo, e importaciones solo en totales (52–55). Se calculan también los totales de cada sección.
  - Las filas sin tipo, o con un tipo sin casilla, se cuentan en `rate_without_box`; nunca se descartan en silencio.
  - `year_complete` es falso mientras el ejercicio no ha terminado o algún trimestre no está soportado.
- **`Model390Obligation`:** se basa en un censo revisado y vigente.
  - Exonerada: con SII, con REDEME, o en régimen simplificado trimestral en territorio común.
  - No obligada: sin autoliquidaciones periódicas.
  - Obligada: régimen general en territorio común.
  - «No disponible»: sin censo revisado, o con régimen mixto o territorio foral.
- **`Model390Reconciliation`** compara el 390 vigente de varias formas:
  - **Casilla a casilla con el ERP**, con los mismos estados que en el 303.
  - **Con la última presentación de cada 303 del año:**
    - por tipo, según el diseño de cada trimestre;
    - 14/15 contra 29+649+31 y 30+650+32;
    - 10–13, 27, 28–41, 44, 45, 46, 77 y 78 contra sus equivalentes;
    - 95 contra la suma de los resultados positivos de la casilla 69;
    - 97+98 contra |71| del último periodo si es negativo.
    - Si falta algún 303, la comprobación queda `incomplete` con los periodos que faltan.
  - **Fórmulas internas**, solo con instrucciones publicadas.
  - Incluye también la obligación, el estado del justificante y `ready=false`.
- **`Model303Projection` deja de ser `final`**, para poder sustituirlo por un doble en pruebas. No cambia su comportamiento.

**Pruebas:**
- `Model390Test`: 7 pruebas, 73 aserciones. Cubren:
  - catálogos y hashes, casilla 112 solo en 2026, signos y 2026 provisional;
  - registro, rechazos y sustitutiva;
  - obligación en sus 7 escenarios;
  - cálculo anual con dobles de las previsualizaciones trimestrales y con revisiones reales;
  - conciliación con 303 incompletos y completos, ERP y fórmulas;
  - 2026 sin fórmulas.
- `FiscalConcurrencyTest` en PostgreSQL aislado: 17 pruebas, 133 aserciones, 3/3 veces. Incluye la carrera nueva de dos 390 originales del mismo año, de la que solo uno queda registrado.
- Regresión (las cinco suites de referencia, `ImportVatTest`, `FiledDeclarationRegistryTest`, `SelfAssessedVatTest`, `Model303DesignTest` y `Model303PreviewTest` unitario y funcional): todo correcto. Suite unitaria: 114 pruebas, 2.481 aserciones.
- Pint, `git diff --check` y `npm run types:check` correctos; 2 traducciones ES/EN añadidas al final.
- `TranslationCoverageTest` mantiene el fallo anterior, ajeno a este incremento.

**Límites:**
- **Datos que el ERP no distingue:** no calcula volumen de operaciones (99–108), operaciones específicas (230–232 y otras), 0 % (700/701, 716/717, 720/721), recargo, regímenes especiales, prorrata (sección 12), sectores diferenciados (sección 13), territorio (sección 8) ni resultados (33, 34, 47, 64, 65, 84–86, 95–98).
- **Datos de la página 1:** actividades, CNAE e IAE, representantes y la marca del 347 no se guardan. El histórico guarda solo casillas numéricas.
- **Importaciones:** sin desglose por tipo.
- **Modificaciones:** el 303 no separa las intragrupo ni las de concurso, así que la comparación de 14/15 se hace contra la suma de las del 390.
- **Casilla 95:** usa la 69 de cada periodo. Con la casilla 112 de 2026 habrá que revisarla cuando se publiquen las instrucciones.
- **Sin pantalla ni datos reales:** no hay pantalla hasta que exista un diseño, y no se ha probado con datos reales. No genera fichero ni presenta nada.

**Pendiente:**
- registrar los 390 de 2024 y 2025 con sus justificantes y revisar la conciliación con datos reales;
- revisar las fórmulas y la casilla 112 cuando se publiquen las instrucciones de 2026;
- pantalla, cuando haya diseño;
- siguiente paso: el 347.

**Criterio de aceptación:**
- los 390 de 2024 y 2025 registrados cuadran con sus cuatro 303 o con diferencias explicadas;
- las fórmulas internas cuadran;
- el ERP muestra qué casillas no calcula;
- la obligación sale del censo revisado.

### FIN-05.347 — histórico, cálculo por tercero, obligación y conciliación del 347 (2024, 2025 y 2026), incremento local 04/12/2026

- **Estado:** implantado en local, sin commit ni publicación. Diseño y migración aprobados por el usuario el 04/12/2026. `ready=false` en todo momento. Sin interfaz hasta que haya un diseño proporcionado.
- **Criterios confirmados por el usuario (04/12/2026):**
  - las facturas recibidas se asignan al trimestre de su periodo de deducción revisado, no a la fecha de la factura;
  - el código de provincia se toma de los dos primeros dígitos del código postal (01–52), porque la ficha del cliente no tiene ese código.
- **Fuente:** diseño lógico AEAT «Modelo 347 – Ejercicio 2025 y siguientes» (`DR_300_399/archivos/347.pdf`, SHA-256 `14583ea5ee04441356c4572d30630d46bfe0818366e575ac186370dd3fe38361`, consultado el 04/12/2026). No hay diseño propio de 2024: se usa el mismo y 2024 queda como provisional, solo para el histórico. Umbrales del RGAT: 3.005,06 € por tercero y clave; metálico por encima de 6.000 €.

**Implantado:**
- **Migración `2026_12_08_100000_create_filed_declared_party_records`:**
  - tabla `filed_declared_party_records`, de solo anexión y con RLS;
  - guarda los registros de declarado de cada 347 presentado: NIF, representante, nombre, provincia o país, clave, marcas (local de negocio, criterio de caja, inversión del sujeto pasivo, depósito no aduanero), importe anual y trimestral, metálico con su ejercicio, transmisiones de inmuebles e importe por criterio de caja;
  - los trimestres vacíos quedan en blanco, no a cero;
  - es única por presentación, NIF, clave, marcas y ejercicio del metálico.
  - El nombre de la tabla no lleva cifras porque `BackendTableSecurity` solo acepta letras y guiones bajos.
- **`Model347Design`:**
  - tipos de presentación original, complementaria y sustitutiva;
  - claves A–G;
  - normalización del NIF español (DNI, NIE, K/L/M y entidades);
  - provincia a partir del código postal;
  - validación de los registros según el diseño.
- **`FiledDeclarationRegistry`:**
  - admite el 347 con periodo `0A` y periodicidad anual;
  - pide el número de declarados y el importe total anual de la cabecera;
  - guarda los registros en la misma transacción que la presentación, con el bloqueo de empresa.
- **`Model347Projection`:** un registro por NIF, clave y marca, IVA incluido, solo si el total del tercero en la clave supera el umbral.
  - Ventas (clave B) por fecha de expedición; las rectificativas restan.
  - Compras (clave A) por su revisión fiscal vigente: gastos y facturas de proveedor revisados, e inversión del sujeto pasivo interior con su marca.
  - **Excluidos por norma:** clientes o proveedores extranjeros, adquisiciones intracomunitarias (349), importaciones y gastos con retención (190/180).
  - **Pendientes de revisión:** sin país del cliente, NIF ausente o inválido, anticipos, regímenes exento o no sujeto, y documentos sin revisión vigente.
  - Metálico: solo cobros de clientes superiores a 6.000 € en el ejercicio, en el registro B del tercero; nunca pagos propios. El metálico de facturas de otros ejercicios queda pendiente.
  - No se calculan arrendamiento de locales, transmisiones de inmuebles, criterio de caja ni claves C–G (`NOT_CALCULATED`).
- **`Model347Obligation`:**
  - «No disponible» sin censo revisado, con territorio foral, régimen distinto del general o criterio de caja (como sujeto pasivo o como destinatario);
  - exonerada con SII;
  - obligada si hay algún tercero por encima del umbral;
  - «no obligada» solo con el ejercicio cerrado y sin pendientes; si no, «no disponible» (`erp_incomplete`).
- **`Model347Reconciliation`:**
  - registros en vigor: la última original o sustitutiva más las complementarias posteriores;
  - compara tercero a tercero el importe anual, los trimestres y el metálico;
  - estados: coincide, difiere, falta en el ERP (indicando si está por debajo del umbral), falta en la declaración, o no calculado por el ERP;
  - comprueba en cada presentación que el número de declarados y el total anual cuadran con sus registros;
  - el resumen de inmuebles no se comprueba porque esos registros no se teclean.

**Verificación (04/12/2026):**
- `Model347Test`: 5 pruebas y 57 aserciones.
- `FiscalConcurrencyTest` con complementarias concurrentes del 347 (cadena lineal y sin registros huérfanos), `BackendTableSecurityTest` y `Model347Test`: 24/24 en PostgreSQL aislado (`arevantes_deploy01_fiscal_concurrency_test`).
- Regresión fiscal (`ExpenseFiscalReviewTest`, `PurchaseFiscalReviewTest`, `Model303PreviewTest` Unit y Feature, `TaxTest`, `VatSettlementWorkflowTest`, 390, registro, importaciones y autorrepercusión): 92 pruebas y 1.516 aserciones.
- Pint y `types:check` en verde.
- 10 traducciones nuevas en ES y EN. Prettier ya marcaba `lang/*.json` antes de este cambio.

**Pendiente (criterio de aceptación):**
- Anticipos: imputarlos al ejercicio en que se cobran y separarlos de la factura posterior.
- Metálico de otros ejercicios: un registro propio con el ejercicio de origen.
- Revisión de NIF y país de los clientes que hoy quedan pendientes.
- Interfaz, cuando haya diseño.
- Integración en la rama fiscal `feature/fin-fiscal-303-calendar`.

### FIN-06 — borradores y ficheros de presentación de los modelos 303, 390 y 347 (2026), incremento local 04/12/2026

- **Estado:** implantado en local. Plan, migración y «pantalla mínima» aprobados por el usuario el 04/12/2026. Commit local en `feature/fin-fiscal-303-calendar`, sin push ni publicación.
- **Alcance:** Arevantes prepara el fichero y la persona lo importa en el formulario de la AEAT para revisarlo y presentarlo allí. Arevantes no presenta nada. Solo se generan ficheros desde 2026; 2024 y 2025 quedan como histórico.
- **Fuentes oficiales (consultadas el 04/12/2026):**
  - 303: diseño de registro `DR303e26v101.xlsx`, SHA-256 `0be8b156da2250c6b11f6253e0165221ed2e549ec4c65a562021bec6b9b8489b`.
  - 390: diseño de registro `dr390e2026.xlsx`.
  - 347: diseño lógico «Ejercicio 2025 y siguientes», SHA-256 `14583ea5…38361`.
  - Los diseños 303 y 390 se convierten sin editarlos a `database/data/aeat_layouts/*.php`.

**Implantado:**
- **Formato de los ficheros:**
  - 303 y 390: sobre `<T…>` de la página 0 seguido de las páginas, sin saltos de línea;
  - 347: un registro de declarante y uno por declarado, de 500 posiciones cada uno, separados por CRLF;
  - codificación ISO-8859-1;
  - los alfanuméricos van en mayúsculas y sin signos, los numéricos con ceros a la izquierda y los negativos con «N».
  - Nunca se trunca ni se redondea: un valor que no cabe en el diseño bloquea el fichero (`layout_error`).
- **Origen de cada valor:**
  - ERP (casillas de `Model303Preview` y proyección 347), empresa, censo, presentación anterior (casilla 110), fórmula del propio diseño (27, 45, 46, 64, 66, 69, 71, 78 y 87) o valor tecleado;
  - un valor tecleado exige un motivo de al menos 10 caracteres y debe caber en el diseño.
- **Migración `2026_12_09_100000_create_tax_declaration_drafts`:**
  - tablas `tax_declaration_drafts` (versiones) y `tax_declaration_exports` (ficheros generados, con SHA-256 y tamaño);
  - de solo anexión y con RLS.
- **Flujo:**
  - guardar versión con revisión optimista y bloqueo de empresa;
  - confirmar solo si se cumplen todas las comprobaciones;
  - generar el fichero solo desde la última versión confirmada, repitiendo las comprobaciones en ese momento.
- **Comprobaciones:**
  - los bloqueos de la propuesta (censo, obligación, documentos pendientes, ejercicio no terminado, instrucciones del 390 de 2026 aún no publicadas);
  - el ERP ha cambiado desde que se guardó la versión;
  - campos obligatorios y documentos al 0 % sin clasificar;
  - fórmulas del diseño;
  - tipo de declaración según el resultado, e IBAN español para domiciliación o devolución;
  - periodo terminado;
  - original ya presentada, o justificante corregido que no es el vigente.
- **Pantalla mínima `/tax/declarations`:**
  - solo administradores con `manage-tax`;
  - muestra cada campo con su valor, origen y descripción oficial, y permite teclear valores con motivo;
  - lista las comprobaciones que no se cumplen;
  - acciones: guardar, confirmar y generar el fichero; descarga de los ficheros con su SHA-256;
  - sin diseño proporcionado: estilo de las páginas fiscales actuales;
  - «No disponible» si falta el diseño del ejercicio o la tabla, nunca vacío.
- Los campos de desarrollador de la página 0 quedan en blanco.

**Verificación (04/12/2026):**
- `DeclarationFilingFileTest`: 6 pruebas y 100 aserciones, con los campos leídos en las posiciones del diseño oficial e incluyendo el flujo completo de la pantalla.
- Regresión fiscal (`Model347Test`, `ExpenseFiscalReviewTest`, `PurchaseFiscalReviewTest`, `Model303PreviewTest`, `TaxTest`, `VatSettlementWorkflowTest`, `BackendTableSecurityTest`): 62 pruebas y 1 omitida (solo PostgreSQL), con 1.225 aserciones.
- PostgreSQL aislado (`FiscalConcurrencyTest` con guardado y confirmación concurrentes desde la misma revisión, `BackendTableSecurityTest` y `DeclarationFilingFileTest`): 26/26.
- Pint, `types:check`, ESLint y Prettier en verde en los ficheros tocados.
- Traducciones:
  - 64 textos de pantalla en `resources/js/i18n/catalog.json`;
  - 14 mensajes de servidor en `lang/es.json` y `lang/en.json`;
  - los 36 fallos de `TranslationCoverageTest` son anteriores (mensajes comerciales).

**Pendiente (criterio de aceptación):**
- **Aceptación real:** que el usuario importe el primer fichero de cada modelo en el formulario de la AEAT sin errores. Hasta entonces los ficheros se consideran no validados.
- **390 de 2026:** bloqueado hasta que la AEAT publique sus instrucciones.
- **Base local `arevantes`:** el usuario autorizó las migraciones el 04/12/2026.
  - Se aplicaron las cinco migraciones (`2026_12_05` a `2026_12_09`) tras una copia `pg_dump` en `storage/app/private/backups/arevantes-antes-fin04-fin06-20261204-155415.dump`.
  - `/tax/models/303` vuelve a cargar.
  - `/tax/declarations` muestra la propuesta real del 1T, bloqueada por «documentos pendientes de revisión fiscal».
- **111 y 190:** no se empiezan hasta que el usuario valide las importaciones de los ficheros 303, 390 y 347.
- **Interfaz definitiva:** cuando haya diseño.
