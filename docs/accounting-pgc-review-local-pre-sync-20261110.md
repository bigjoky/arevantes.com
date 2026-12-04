# Revisión contable PGC — 05/10/2026

Referencia: [publicación BOE aportada](https://www.boe.es/biblioteca_juridica/abrir_pdf.php?id=PUB-PB-2024-227)
y [RD 1514/2007 consolidado](https://www.boe.es/buscar/act.php?id=BOE-A-2007-19884).
La publicación contiene 534 páginas y su actualización indicada es 21/12/2024.
El catálogo local declara 898 cuentas PGC. Catálogo, automatización y cumplimiento
de las normas de registro/valoración son capas diferentes: no se certifica
cumplimiento integral por importar cuentas ni por cuadrar Debe/Haber.

## Hallazgo que explica la falta de proveedores

Diagnóstico de localhost previo al cambio: 1 proveedor, su cuenta asignada, 6
cuentas con prefijo 400 (incluidas generales), 17 gastos y los 17 sin proveedor,
39 asientos. No son cifras verificadas de producción. El observador sí generaba
cuentas al guardar un proveedor, pero introducir un emisor fiscal en gastos no
creaba la ficha. Se utilizaba la 410 genérica y los saldos por tercero omitían los
gastos sin vínculo. La ficha fiscal y el catálogo de proveedores estaban desconectados.

PGC: 400 incluye aprovisionamientos y servicios del proceso productivo;
410 corresponde a servicios que no tienen esa condición. No se decide únicamente
por el nombre de la empresa ni por el hecho de llamarla «proveedor» en la UI.

## Correcciones implementadas en develop

- Nuevas facturas EUR con identidad fiscal completa: reutilizar o registrar
  proveedor por país y NIF normalizado; identidad existente no sobrescrita con
  el texto de otra factura. Duplicidades requieren selección explícita.
- Dos subcuentas por proveedor: 4000 y 4100, prefijo monetario EUR. Códigos de
  12 cifras terminados en los tres últimos dígitos numéricos del NIF. Secuencia
  intermedia evita colisiones; sin NIF, identificador interno como fallback.
  Las cuentas antiguas no se renumeran al cambiar NIF o nombre; excepciones se
  revisan con trazabilidad antes de una eventual reclasificación.
- Facturas nuevas desde gastos: categoría 60 → 400; otras categorías → 410
  como alcance provisional del circuito de gastos, no como regla universal PGC.
  Cuenta elegida guardada en el documento y utilizada por factura y pagos.
  Categorías especiales, compras de inmovilizado, operaciones vinculadas y
  servicios productivos que no estén mapeados a 60 necesitan revisión específica.
- Gastos históricos sin campo nuevo mantienen la elección anterior. No se
  vinculan retrospectivamente ni se transfieren saldos genéricos silenciosamente.
- Recuperación de maestros desde emisores de facturas: simulación por defecto,
  aplicación explícita, omite identidades con razones sociales contradictorias.
  No cambia gastos, impuestos, pagos, asientos ni declaraciones.
- Motor automático utiliza JournalPoster: ejercicio abierto existente, cuentas
  activas/imputables, importes válidos, equilibrio y eventos sin duplicar.
  Revisión mensual repetida dentro del bloqueo del ejercicio.
- Contador de sincronización reparado: acumuladores en closures por valor
  devolvían cero aunque se crearan asientos. Iteración por lotes y retorno real.
- JournalPoster normaliza cada línea a céntimos y rechaza negativos/no finitos.
- No borrar cuentas vinculadas a proveedores/clientes/gastos. No cambiar
  naturaleza o jerarquía de cuentas con movimientos, que alteraría informes
  históricos sin un asiento de reclasificación.
- Saldos de terceros muestran 400 y 410 en filas separadas; enlace del mayor
  sigue apuntando a una cuenta real, no a una concatenación inválida.
- Migración sin backfill financiero; PostgreSQL con FK e índices. SQLite evita
  reconstrucciones que destruyen los índices funcionales preexistentes. Rollback
  bloqueado cuando ya existen asignaciones persistidas.

## Matriz de revisión y trabajo pendiente

| Circuito revisado | Evidencia / limitación | Próxima puerta |
| --- | --- | --- |
| Plan de cuentas y mantenimiento | Catálogo/hierarquía/versionado presentes; controles reforzados | Matriz oficial de estados financieros y modificaciones trazables |
| Proveedores/acreedores/clientes | Proveedores nuevos corregidos; clientes siguen numeración histórica | Recuperación y conciliación por tercero, cuentas antiguas y sufijos de clientes |
| Compras y abonos | Coste por producto; línea sin producto cae en 600, diferencia fiscal puede caer en 21% | Naturaleza por línea: 60/62/2; cuota documental y portes, sin inferir IVA residual |
| Gastos, IVA y retenciones | Cuota documental/deducción parcial y 4751 presentes | Clasificación por naturaleza, supuestos especiales y evidencia deducible |
| Ventas y abonos | Producto mapea ingreso; sin producto cae en 700 | Diferenciar mercancías/servicios, devengo y reconocimiento NRV 14 |
| Pagos y cobros | Pagos proveedor tienen origen específico; cobro cliente utiliza 570/572 genéricas | Cuenta bancaria/tarjeta concreta también en cobros y anticipos |
| Personal/reembolsos | 460/465 generadas; 465 usada para gastos pagados por empleado | Separar remuneraciones, anticipos y reembolsos con política validada |
| Diario y reversión | Motor unificado y controles de periodo/idempotencia | Pruebas concurrentes y restricciones de inmutabilidad en todos los canales |
| Periodificación | Plantillas, devengos y reversión implementados | Casos 480/485, resultado por periodo y revisión de fallos |
| Cierre/reapertura/apertura | Servicios presentes, meses cerrados y asientos compensatorios | Validar cierre completo, secuencias e idempotencia de apertura/reapertura |
| Existencias | Stock físico no basta como valoración contable | NRV 10, método de coste, variación 61/71, deterioros y conciliación con grupo 3 |
| Inmovilizado | No se ha demostrado circuito contable integral desde compras | NRV 2/3, altas, amortización 68/28, bajas y deterioros |
| Divisas | Contabilización nominal sin acreditar conversión completa | NRV 11, moneda funcional, 668/768 y cuentas monetarias adecuadas |
| Fiscal 303/390/347/200 | Proyecciones y liquidaciones compatibles no son presentación oficial | Continuar anexo fiscal; compensaciones, clasificación y ficheros validados |

## Operación segura

```sh
php artisan accounting:health
php artisan accounting:supplier-masters
php artisan accounting:supplier-masters --apply
```

El último comando crea/recupera maestros y subcuentas, no reclasifica históricos.
`accounting:sync` genera asientos faltantes: **no usarlo como herramienta de
diagnóstico** ni ejecutarlo indiscriminadamente en producción. Tras recuperar
maestros, conciliar saldos genéricos 400/410 por factura y pagos, elegir cuenta
correcta y corregir por asientos auditados solo en periodos permitidos. Los periodos
cerrados y declaraciones preparadas/presentadas requieren su circuito de revisión.

Producción sin cambios en esta entrega. Pendiente verificación/recuperación allí
y revisión con asesoría de las políticas contables y casos de referencia.

## Verificación y resultado local

Suite SQLite completa: 738 pruebas, 733 superadas y 5 omitidas; 10.863 aserciones.
Selección contable PostgreSQL: 61 pruebas y 540 aserciones, todas superadas.
El primer intento del fichero mixto AccountingTest tuvo un fallo ajeno al circuito
contable: búsqueda de factura en Arevia/CRM con diferencias de comparación de
texto PostgreSQL/SQLite. Se mantiene como deuda técnica, no se presenta ese
fichero mixto completo como verde en PostgreSQL. La selección contable excluye
las tres pruebas Arevia y añade gastos, pagos y libro de IVA.
TypeScript, lint, ES/EN, formato y build correctos; avisos existentes de bundles.
Migración probada en ambos sentidos en base PostgreSQL aislada y aplicada en
localhost; base temporal eliminada. Reversión posterior a asignaciones se bloquea
para no destruir las relaciones contables.

Recuperación local: 5 identidades elegibles, ninguna ambigua; 6 proveedores finales,
todos con cuenta de proveedores y de servicios. Comparación hash antes/después
confirma que gastos, compras, asientos, líneas y pagos no cambiaron. Diagnóstico:
898 cuentas PGC, ningún padre ausente, 39 asientos, ninguno descuadrado ni sin
ejercicio. Los 17 gastos históricos siguen sin vínculo y sin cuenta congelada:
**esto está pendiente**, no se oculta ni se cuenta como saneamiento terminado.

## ACC-PGC.02 — evidencia histórica de terceros (en curso)

`php artisan accounting:creditor-audit` es un diagnóstico exclusivamente de lectura.
Enumera gastos sin proveedor/cuenta congelada, identidad fiscal incompatible con
el proveedor, varias coincidencias por país/NIF y divisas pendientes de revisión.
No propone una cuenta definitiva ni enlaza documentos. La coincidencia de NIF es
evidencia para revisar, no autorización para reclasificar un asiento.

Agrega movimientos contabilizados de las cuentas 400/410, incluyendo reversiones;
el saldo acreedor se expresa en céntimos. No equivale a facturas pendientes: puede
incluir apertura, ajustes y asientos manuales. El informe no certifica cumplimiento
ni cubre todavía compras, anticipos, inmovilizado o conciliación por documento.
Consultas agrupadas y carga de proveedores por lotes siguiendo la guía PostgreSQL.

Resultado local: 17 gastos requieren revisión; 15 tienen una única coincidencia
fiscal y 2 ninguna. La cuenta genérica 410 tiene 191,31 € de débitos, 2.526,22 €
de créditos y saldo acreedor 2.334,91 €. No se modificaron registros financieros.
Producción no inspeccionada ni desplegada en este incremento.
Verificación del bloque de integridad de proveedores: 11 pruebas y 54 aserciones
superadas tanto en SQLite como en PostgreSQL aislado, incluidos los dos nuevos
casos de auditoría. Base de pruebas eliminada; formato y diff correctos.

### Corrección histórica individual — mecanismo técnico, no saneamiento completo

`accounting:creditor-correction {expense} {supplier} {account}` devuelve una vista
previa sin escrituras. La cuenta se elige expresamente entre las cuentas del
proveedor: no se infiere definitivamente 400/410 por la categoría. Referencia:
[PGC, grupo 4](https://www.boe.es/buscar/act.php?id=BOE-A-2007-19884), que distingue
proveedores y acreedores por servicios; la naturaleza de cada operación requiere
revisión, no solo una coincidencia fiscal.

La opción `--apply` exige `--admin`, `--revision` (huella de la vista previa) y
`--reason` (al menos 10 caracteres). Solo administrador con `manage-catalog`.
Bloqueos: no factura EUR, NIF/país incompatible o ambiguo, proveedor inactivo,
cuenta no válida, asignación ya congelada, pagos históricos incluso anulados,
importe pagado/estado pagado, ejercicio/mes cerrado, declaración preparada o
presentada, falta de asiento original o diferencia entre documento y libro.
Se exige que la cuenta original sea genérica 400/410 y esté disponible.

Transacción por documento: bloquea gasto, declaraciones existentes del periodo,
ejercicio, proveedor y cuentas; recalcula la evidencia y verifica la huella.
Genera un asiento con cargo al acreedor genérico y abono al individual, en la fecha
original y únicamente si el periodo sigue abierto. Conserva el asiento original,
base, IVA, retenciones, importe, fechas y líneas fiscales; actualiza el vínculo y
cuenta congelada. Auditoría guarda actor, motivo, evidencia y nuevo asiento.
Una segunda aplicación queda bloqueada. No hay migración/backfill financiero.

Limitaciones explícitas: herramienta de consola, aún sin pantalla; no resuelve
facturas pagadas, abonos, anticipos, moneda extranjera, periodos cerrados ni casos
con discrepancias previas. No certifica PGC ni permite dar por conciliado el saldo
global. No sustituye una revisión de todas las vías de escritura/concurrencia.
No se ejecutó `--apply` sobre documentos reales, ni en local ni en producción.

Vista previa local usando la cuenta de servicios solo como escenario: 5 casos
técnicamente elegibles (cuenta/naturaleza pendiente de revisión), 9 con histórico
de pagos, 2 sin coincidencia fiscal y 3 que no cumplen factura EUR. Los motivos
se solapan: no deben sumarse como documentos distintos. Producción sin cambios.

Verificación específica en PostgreSQL aislado: 25 pruebas, 138 aserciones
superadas (corrección histórica, integridad de proveedores y edición del gasto).
Incluye conservación de asiento/IVA, saldo genérico tras reclasificación, pagos
anulados, mes cerrado, NIF/cuenta incorrectos, declaración protegida, duplicados,
permisos y huella desactualizada. Base temporal eliminada. El proceso inicial
detectó dos campos obligatorios ausentes en el fixture de declaración fiscal
(`snapshot`, `prepared_at`); corregidos en el test, sin alterar el esquema.
Suite SQLite completa tras la corrección del fixture: 747 pruebas, 742 superadas
y 5 omitidas, 10.900 aserciones. Formato, sintaxis, catálogos ES/EN y diff correctos.
No hay cambios de UI, ni se afirma haber validado todos los circuitos contables.

### Ampliación: gastos con pagos activos — ACC-PGC.02

Se amplía el mismo comando a pagos activos completos/parciales. La vista previa
comprueba que el total pagado del gasto coincide con sus pagos, que ninguno excede
la deuda y que cada pago conserva un único asiento original contabilizado y
coherente (fecha, cuenta acreedora, importe y cuenta de financiación específica).
Pago anterior a factura, histórico de anulaciones y discrepancias requieren un
circuito específico: siguen bloqueados. Ejercicios, meses y declaraciones
protegidas se revisan también para **cada fecha de pago**, no solo la factura.
La huella incluye asientos de pagos y protección de todos los periodos afectados.

Aplicación atómica: asiento de deuda (cargo genérico/abono individual) y asiento
de cada pago (cargo individual/abono genérico), en sus fechas originales. No se
modifican pagos, banco/caja/tarjeta/empleado, importes, fechas, conciliaciones ni
líneas fiscales. Exige también `manage-purchase-payments` cuando hay pagos.
Auditoría conserva los identificadores de todos los asientos. Los bloqueos siguen
el orden gasto/pagos, declaraciones, ejercicios, proveedor y cuentas. Consultas
de asientos/periodos agrupadas para evitar una consulta por cada pago.

Anulación posterior: si existe reclasificación del pago, valida su posición neta
original + ajuste y revierte contra la cuenta individual conservada en el gasto.
Así no reaparece una deuda genérica después de cancelar. Conserva los controles
de conciliación bancaria, fechas y protección fiscal del circuito de anulación.
No se permiten anulaciones si la posición reclasificada no coincide con el pago.

Vista previa local actualizada, cuenta de servicios usada solo como escenario:
12 casos técnicamente elegibles, 2 sin identidad coincidente, 3 fuera de factura
EUR, 1 con pago anulado y 1 con diferencia en los asientos de pago. Los motivos
se solapan. Nada aplicado a documentos reales ni desplegado en producción.

PostgreSQL aislado: 39 pruebas, 246 aserciones superadas (integridad de terceros,
corrección histórica, edición y anulación de pagos). Nuevos casos: pago completo,
parcial, cuentas de financiación específicas, varios pagos, anulación posterior,
periodo de pago cerrado, pagos sin asiento/totales discordantes, evidencia
desactualizada y rollback de todos los asientos si falla la auditoría.
Suite SQLite completa: 753 pruebas, 748 superadas y 5 omitidas, 10.928 aserciones.
Base PostgreSQL temporal eliminada; formato, catálogos ES/EN y diff correctos.
Sin cambios de UI ni certificación de todos los circuitos PGC.

### Aplicación supervisada en localhost/develop — 05/10

Se ejecutó realmente la corrección, no solo su vista previa. Destino validado:
entorno `local`, PostgreSQL `127.0.0.1`, base `arevantes`, rama `develop`.
No se ejecutó en producción. Los apartados anteriores que indican «nada aplicado»
describen el estado anterior a esta intervención, no el estado vigente.

La asignación de tercero también admite facturas simplificadas y recibos con
razón social/NIF/país coincidentes y completos. No los convierte en facturas ni
valida su deducibilidad: tipo documental, cálculo fiscal y clasificación se
conservan. La creación de nuevos gastos con esos datos permite recuperar/reusar
el proveedor; recibos sin identificación completa no generan un tercero supuesto.

Selección revisada: EXP-00001/00002 (lavado y reunión/restauración) y
EXP-00012/00013/00014/00015/00017 (telecomunicaciones) a sus cuentas individuales
410; EXP-00003/00006/00007/00008/00009/00010/00011 (combustible según categoría y
emisor) a sus cuentas 400. Todos los números corresponden a EXP-2026.
Se creó el maestro identificado de CENTROS COMERCIALES CARREFOUR, S.A., sin
modificar el emisor documental ni mezclarlo con SUPERMERCADOS CHAMPION.

Aplicación en una transacción local con auditoría por documento y motivo explícito.
14 gastos enlazados/con cuenta congelada; 23 asientos adicionales (14 de deuda y
9 de pago). 7 proveedores, todos con ambas cuentas. 62 asientos contabilizados,
ninguno descuadrado ni sin ejercicio. Se compararon hashes antes/después:
campos del gasto salvo vínculo/cuenta/updated_at; líneas de impuestos; pagos
incluidos anulados; transacciones bancarias y conciliaciones; asientos originales
con sus líneas. Todos preservados. Saldos netos de cuentas ajenas a 400/410 sin
variación. La clasificación del coste en 629 no se tocó: sigue siendo prioridad
separada, no se presenta la individualización como cumplimiento PGC completo.

Tres excepciones sin forzar: EXP-2026-00004 y EXP-2026-00005 requieren verificar
la naturaleza del suministro/servicio; EXP-2026-00016 tiene histórico de pago
anulado y requiere revisión de reversión. Mantienen su cuenta genérica.
Saldo acreedor genérico 410 restante: 2.006,85 €, correspondiente al gasto 00005.
Saldo acreedor PETROPRIX individual 400000000892: 328,06 €. Las demás cuentas
individualizadas afectadas quedan con saldo cero por sus pagos conservados.

Verificación de esta ampliación: 39 pruebas/236 aserciones en PostgreSQL aislado;
suite SQLite completa 755 pruebas, 750 superadas, 5 omitidas, 10.932 aserciones.
Sin interfaz nueva: el asiento original sigue mostrando la cuenta histórica;
su reclasificación y el saldo neto son la evidencia de la cuenta actual.

### Resolución de excepciones y primera corrección de coste — 05/10

Lectura visual de los adjuntos existentes: EXP-2026-00004 contiene un teléfono
HONOR X5C de 79 €, no combustible. No se cambia a inmovilizado ni gasto menor
sin conocer la política de la empresa; consulta al usuario pendiente. La cuenta
523/217 y el tratamiento del gasto, si procede, necesitan un circuito específico,
no debe forzarse 400 por ser una compra física. El PDF de EXP-2026-00005 describe
«Reparto»: transporte de terceros, propuesta 624 contrastada con PGC grupo 6.
El documento no muestra NIF del emisor: registrar esta incidencia fiscal y pedir
factura completa; individualizar el acreedor no valida su deducibilidad ni el IVA.

Ampliación del control de pagos anulados: admite únicamente pago original y
reversión explícitamente vinculada, ambos contabilizados, misma fecha, cuentas
e importes coherentes y posición neta cero. No genera asiento para ese pago
anulado, solo para el activo sustituto. Historias incompletas o distintas siguen
bloqueadas. La evidencia/fingerprint incluye ambos movimientos y sus periodos.

El editor preserva ahora las filas e identificadores de impuestos cuando sus
campos contables no cambian. Una modificación de categoría no debe eliminar y
recrear líneas de IVA idénticas. Comparación normalizada sobre campos persistidos;
las modificaciones reales de impuestos siguen su circuito existente.

Aplicación local real: EXP-00005 a 410000000977, nuevo asiento 64;
EXP-00016 a 410000000974, asientos 65/66 para deuda/pago activo. Se mantiene el
pago anulado 12, su reversión 37 y el pago sustituto 13 sin cambios documentales.
EXP-00005 pasa a categoría «Transporte y reparto», cuenta 624, mediante
ExpenseCorrection y asientos compensatorios 67/68; no se renombra ni remapea la
categoría general, para no afectar retroactivamente al resto de documentos.

Guardas: solo base local `arevantes` en 127.0.0.1, transacción conjunta y comparación
hash antes/después de datos financieros, filas/IDs de IVA, pagos, bancos,
conciliaciones y asientos originales. Únicas modificaciones de documento admitidas:
tercero/cuenta congelada, categoría del gasto 00005 y updated_at. Saldos fuera de
400/410 y 624/629 sin cambios. 16 gastos individualizados, 1 pendiente (00004),
67 asientos contabilizados sin descuadre ni ejercicio ausente. Producción intacta.

Verificación: 31 pruebas y 204 aserciones superadas en SQLite y PostgreSQL aislado;
incluye reversión exacta + pago activo y conservación de IDs fiscales al editar
categoría. Sigue sin existir una certificación integral ni deducibilidad validada.

Suite SQLite completa: 756 pruebas, 751 superadas, 5 omitidas, 10.940 aserciones.
Base PostgreSQL de pruebas eliminada; formato y diff correctos.

Confirmación posterior del usuario: EXP-2026-00004 se registra como inmovilizado.
Se conserva la instrucción en AuditLog `fixed_asset_classification_requested`.
No hay módulo contable de inmovilizados en el estado actual (InstallationAsset
no equivale a un registro de activos propios con valor contable/amortización).
Siguiente ACC-PGC.04a: registro de adquisición, cuenta 217 propuesta para equipo
informático/móvil, proveedor de inmovilizado 523 individual y reclasificación
trazable de coste/deuda/pago. El activo no está todavía dado de alta ni capitalizado;
no se asigna vida útil, método ni amortización automáticamente. También debe
revisarse su tipo documental: el adjunto es factura, el registro actual es recibo.

## Actualización 06/10 — primera adquisición de inmovilizado

Implementado registro `accounting_fixed_assets`, proveedor de inmovilizado 523
individual con sufijo NIF y capitalización supervisada. Vista previa con huella,
administrador, motivo y transacción conjunta. Conserva originales y reclasifica
deuda/pagos al acreedor 523 y coste al activo 21 seleccionado. Incluye IVA no
deducible en el coste cuando consta en las líneas fiscales. Bloquea duplicados,
evidencia obsoleta, periodos protegidos y deuda pendiente a largo plazo sin revisión.
No permite editar el documento capitalizado por el editor ordinario ni eliminar
su proveedor/cuenta. La migración no permite rollback destructivo con datos.

Aplicación real solo en localhost `arevantes`, develop: EXP-2026-00004, teléfono
HONOR X5C PLUS 128 GB, adquirido 07/01/2026. Activo 1, proveedor 9 PROMOVIL 3.0 SL,
cuenta 523000000577, coste 65,29 € en 217, asiento de capitalización 71. IVA
13,71 €, total/pago 79 € sin cambios. Se conserva su tipo actual `receipt`:
la reclasificación documental a factura sigue pendiente, no se certifica deducción.
Estado `depreciation_policy_pending`: sin vida útil, método ni cuotas inferidos.

Verificación mediante hashes: IVA con IDs, pagos activos/anulados, bancos,
conciliaciones y asientos preexistentes íntegros; únicamente tercero/cuenta,
categoría y timestamp de ese gasto modificados. 17/17 gastos locales con acreedor
individual, 70 asientos contabilizados equilibrados y con ejercicio. No implica
validación de los costes 629 restantes, cierre completo ni estado de producción.

Alcance inicial por consola: `accounting:capitalize` y `accounting:fixed-assets`.
Todavía no hay pantalla propia, amortización, bajas, correcciones de activos ni
adquisiciones mixtas/por líneas; este circuito inicial exige gasto histórico
completo con cuenta acreedora genérica. Se bloquea la edición ordinaria mientras
no exista el circuito específico de correcciones. Producción intacta.

Validación final: SQLite completa 762 pruebas,
757 superadas, 5 omitidas, 10.971 aserciones; selección financiera PostgreSQL
48 pruebas/289 aserciones. Incluye protección de proveedor y editor ordinario;
la base PostgreSQL aislada se eliminó tras las pruebas, sin tocar `arevantes`.
Migración PostgreSQL vacía con rollback y reaplicación
correctos. TypeScript, traducciones, ESLint, Pint y build Vite correctos; se mantiene
el aviso de chunks grandes del build. No equivale a una auditoría integral certificada.

### Consulta web posterior — 06/10

Nueva ruta GET `/accounting/fixed-assets`, permiso `view-finance`, navegación de
Contabilidad y ficha de consulta en tarjetas con búsqueda por activo/proveedor/
gasto y paginación por cursor ID. Relaciones cargadas conjuntamente para evitar
consultas por tarjeta. Expone coste de adquisición, no valor neto ficticio: todavía
no hay amortización ni bajas contabilizadas. Incluye referencia al asiento, vínculo
al gasto y autor; no hay acciones de escritura. Sin cambios en los datos locales.

Pruebas dirigidas de capitalización y navegación: 17/17 y 172 aserciones. Build,
TypeScript, catálogo ES/EN y ESLint correctos. Revisión visual no realizada: el
Chrome requerido por Playwright no está instalado; no se alteraron credenciales.
No desplegado en producción. Se mantienen pendientes UI de adquisición y
corrección, política y calendario de amortización, revisión del tipo documental.
Suite SQLite completa posterior: 764 pruebas, 759 superadas, 5 omitidas,
11.000 aserciones. No se ha ejecutado una nueva suite PostgreSQL en este incremento
de consulta; la selección PostgreSQL anterior corresponde al circuito de adquisición.
