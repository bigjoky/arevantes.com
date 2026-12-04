# Roadmap unificado de Arevantes

## Estado vigente y orden de ejecución — 06/10/2026

**Actualización ACC-PGC.04a (06/10):** primer circuito de adquisición de
inmovilizado implementado y aplicado en localhost/develop a EXP-2026-00004.
Registro propio, coste 65,29 € en 217 y proveedor individual 523000000577;
IVA 13,71 € y pago 79 € conservados. Adquisición 07/01/2026, amortización
pendiente de política, sin vida útil ni método inferidos. Los 17 gastos locales
tienen ahora tercero/cuenta individual; no significa que todas sus categorías
de coste o su deducibilidad estén validadas. Estado de producción no modificado.
Consolas `accounting:capitalize` (vista previa/aplicación supervisada) y
`accounting:fixed-assets` (consulta). Alcance inicial: gastos completos históricos
con acreedor genérico, EUR y evidencia coherente; no documentos mixtos ni activos
ya individualizados. Próximos pasos: UI de adquisiciones y correcciones de activos,
política de amortización, revisión documental y costes restantes, después cierre,
existencias/divisas y continuidad fiscal 303/390/347. Se mantiene el roadmap previo.
El estado del 05/10 que sigue es histórico y queda actualizado por esta nota.

**ACC-PGC.04a — consulta web (06/10):** disponible localmente en Contabilidad →
Inmovilizado (`/accounting/fixed-assets`). Registro de solo lectura con búsqueda,
paginación por cursor, gasto de origen, proveedor, cuentas, fecha/coste, asiento
y autor. Acceso y visibilidad sujetos a `view-finance`; no habilita alta manual,
corrección ni amortización sin backend seguro. Componentes existentes, sin
anticipar un rediseño de sección. Traducción ES/EN y estructura adaptable por
tarjetas. Verificados permisos, consulta/búsqueda sin generar asientos, TypeScript,
catálogo, ESLint y build. Revisión visual pendiente: Chrome no está disponible
para Playwright. No publicado. La política de amortización y la edición trazable
siguen siendo los siguientes pasos, no se da por completo el módulo.

**Prioridad ACC-PGC.01 (05/10):** revisión solicitada frente al PGC del BOE.
Primera corrección estructural: emisores de facturas EUR conectados a maestros
de proveedores, cuentas 4000/4100 individualizadas, cuenta del gasto conservada
para sus pagos, recuperación no destructiva de maestros y diagnóstico contable.
Asientos automáticos unificados con motor validado, contador de sincronización
corregido y protección de cuentas con movimientos. Develop, no producción.
No se reescriben históricos. Auditoría y secuencia en
[revisión contable PGC](accounting-pgc-review-2026-10-05.md).
ACC-PGC.02 en curso: informe de solo lectura `accounting:creditor-audit` para
identificar gastos sin tercero/cuenta congelada, emisores incompatibles o ambiguos,
divisas y movimientos/saldos contabilizados 400/410. Local: 17 gastos pendientes,
15 con un proveedor coincidente y 2 sin coincidencia; saldo acreedor genérico 410
de 2.334,91 €. No equivale a deuda exigible ni acredita el saldo de producción.
Corrección histórica individual disponible por consola: vista previa por gasto,
proveedor y cuenta elegida; aplicación explícita exige administrador, motivo y
huella vigente. Conserva asientos originales y genera reclasificación 400/410,
sin modificar base/IVA/importes. Ampliado a pagos activos contabilizados y
coherentes: reclasifica deuda y cada pago en sus fechas, conservando tesorería,
conciliaciones y documentos. Anulación posterior revierte el acreedor individual.
Bloquea pagos ya anulados, anticipos, identidad ambigua, periodos protegidos y
discrepancias contables. Aplicación local supervisada (05/10): 14 gastos ya
individualizados con sus pagos, 23 asientos de reclasificación, 7 proveedores.
Incluye recibos/facturas simplificadas con emisor fiscal identificado, sin cambiar
su tipo ni su IVA. Hash de importes, impuestos, pagos, bancos, conciliaciones y
asientos originales conservado; saldo de cuentas no acreedoras sin variación.
Revisión posterior de adjuntos: EXP-00005 es reparto, individualizado y trasladado
de coste 629 a 624 mediante corrección auditada; EXP-00016 individualizado tras
validar reversión exacta y pago sustituto. Total local: 16/17 gastos con acreedor
individual, 67 asientos contabilizados equilibrados. Solo EXP-2026-00004 pendiente:
es un teléfono, no combustible; usuario confirma inmovilizado. Prioridad siguiente:
ACC-PGC.04a, registro contable de activos, cuenta 217 propuesta y proveedor 523
individual, adquisición trazable desde el gasto, sin depreciación automática hasta
definir vida útil/método. No existe aún ese circuito; el gasto 00004 no se fuerza
a 400/410 ni se da por capitalizado. Confirmación registrada en auditoría local.
La factura adjunta de 00005 carece de NIF visible del emisor: solicitar documento
completo, sin dar por validada su deducción fiscal. La clasificación restante de costes 629 sigue pendiente de revisión:
individualizar 400/410 no corrige esa clasificación. Falta UI y resolución
supervisada de excepciones. No desplegado en producción.
Prioridad contable antes de nuevas funcionalidades fiscales: conciliar y corregir
con trazabilidad, sin reclasificación silenciosa. ACC-PGC.03: naturaleza por línea de compra/venta y cuentas concretas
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
- Suite aislada: 567 pruebas SQLite correctas / 7523 aserciones (la prueba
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

## COM-01 / TES-01 / FV-01 — auditoría y base parcial 10/11/2026

Detalle, relaciones, permisos propuestos y criterios técnicos: `docs/com-tes-fv-auditoria-arquitectura.md`. Sin publicación. El cálculo aislado de porcentaje no constituye liquidación operativa.

| ID | Estado | Dependencias | Criterio de aceptación |
| --- | --- | --- | --- |
| ECO-CENTRO-01 | Pendiente | Imputación completa, reconciliación compras/gastos, cobertura y tratamiento fiscal | Proyección por instalación con fuentes y estados, decimales exactos, desconocidos explícitos y sin duplicidad; pruebas por periodo y ciclo completo. |
| COM-01 | Parcial: aritmética aislada y arquitectura | Centro económico; permisos granulares, asignaciones históricas, reglas y contratos | Fichas, objetivos, comparación y liquidaciones completas con versiones, snapshots, reparto, aprobación, pagos parciales, correcciones, concurrencia e idempotencia verificadas; no calcular margen incompleto. |
| TES-01 | Especificación; implementación pendiente | Cajas y custodios, permisos, revisión legal vigente, integración de todos los escritores y contabilidad | Caja restringida con conciliación, reversos, pruebas concurrentes y control de valor total; histórico solo revisión sin fabricar hechos. |
| FV-01 | Especificación; implementación pendiente | Tratamiento documental autorizado, datos técnicos completos de catálogo, fuente de irradiación e hipótesis verificadas | Flujo seguro con revisión humana, motor determinista, incertidumbre y presupuesto preliminar, probado con muestras sintéticas y permiso de acceso. |

### COM-01 — incremento local 10/11/2026

Se amplió la aritmética aislada con tramos progresivos y cuantía fija y se añadió un contrato de cálculo de margen que exige importe y referencia de evidencia para cada categoría. Son componentes puros sin conexión al ERP: la presencia de una referencia no verifica por sí sola la evidencia ni autoriza liquidar. Ocho pruebas unitarias, 15 aserciones, aprobadas; Pint aprobado. Sigue pendiente implementar y probar la certificación real de cobertura, persistencia, reglas, permisos, flujos, pagos, concurrencia e interfaz descritos en COM-01. El coste y margen existentes aún no se han sustituido.

La instancia de localhost:8000 sirve otra copia (`~/Sites/arevantes.com`, commit distinto). Configura PostgreSQL en loopback y base `arevantes`, pero no se ha acreditado que sus datos sean sintéticos. El incremento de cálculo se ha integrado en la copia que sirve localhost; todavía no tiene interfaz ni conexión operativa. PostgreSQL responde; no se ejecutaron migraciones ni pruebas PostgreSQL para este incremento. No hay URL operativa de COM-01, datos de demostración ni verificación visual.

### COM-01A — pantalla inicial local 10/11/2026

Estado **parcial, no cerrado**: en la copia que sirve localhost se añadió `/commercial/people`, ficha con asignaciones actuales y vista previa manual de porcentaje; no guarda acuerdos ni crea liquidaciones. El alcance es lectura propia para usuarios con `manage-customers` y lectura de comerciales para administradores con dicho permiso; las instalaciones requieren además `view-installations`. No sustituye permisos granulares contractuales. Se creó en la base local autorizada un comercial ficticio y la instalación `DEMO-COM01A`, asociados mediante el campo actual, sin atribuirles histórico. Validado con navegador en escritorio 1440×900 y móvil 390×844, y una vista previa de 1.500 × 2,5 % = 37,50. Pruebas SQLite: 10 casos y 39 aserciones, incluidas las pruebas aritméticas previas; TypeScript y build aprobados. No hay script `test:frontend` en esta copia. No se ejecutaron migraciones ni pruebas PostgreSQL aisladas; la navegación real usa PostgreSQL local y registros ficticios.

Pendiente para COM-01A: fichas completas, permisos granulares y políticas, acuerdos editables/versionados e inmutables, documentos, concurrencia y prevención de solapamientos, asignaciones históricas compartidas y sus pruebas, reglas fija y por tramos en la interfaz, datos ficticios de acuerdos, controles PostgreSQL aislados y regresión integral. El dashboard comercial aprobado no existe en el commit que sirve esta copia; integrar esa capacidad de forma controlada antes de afirmar que se ha conservado la navegación solicitada.

### Sincronización local con producción — diagnóstico 10/11/2026

Laravel Cloud identifica el despliegue activo `depl-a329554d-0d87-4bde-acb7-c149c7f05c4c`, commit `c75d50b4231be1b8a046f912534a4116b824e701`. La copia que sirve localhost permanece en `e6c1931956acc2edb0988da36dda23620db97652` con cambios COM-01 sin registrar. La comparación entre commits afecta a 885 archivos; las historias divergen en 26 y 104 commits. Una simulación de fusión detectó conflictos en seis archivos, incluidos servicios contables y rutas. Hay numerosas migraciones adicionales y diferencias en migraciones anteriores; deben revisarse frente al esquema y datos locales antes de aplicarse. Diagnóstico de solo lectura: todavía no se ha integrado ni verificado la paridad, y COM-01A.2 sigue pendiente. No se ha modificado la base de datos ni producción.
