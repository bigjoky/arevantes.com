# Finanzas — diagnóstico y propuesta de simplificación

19/12/2026. Revisión de código (rama `claude/finance-module-review-d332c4`, sobre `main`)
y de la interfaz servida en `http://localhost:8000` (copia `local/integracion`, datos
locales). Solo lectura: no se ha modificado código ni datos, ni se ha confirmado ninguna
conciliación, importación o pago durante la revisión.

Datos locales en el momento de la revisión: 2 cuentas BBVA (una sin movimientos),
90 movimientos importados hasta el 31/08/2026 (85 sin conciliar, 5 conciliados),
1 factura de cliente pendiente (1.815,00 €) y 7 gastos pendientes (2.455,91 €).

## 1. Conclusión

Los cimientos son buenos (importación Norma 43/CSV con deduplicación, conciliación
controlada con bloqueo y reversión, reglas versionadas, previsión con escenarios). El
caos viene de tres cosas:

1. **Dos generaciones de pantallas a la vez**, igual que en Contabilidad. La nueva
   (Resumen, Tesorería, Previsiones, Bancos) es correcta pero incompleta; la antigua
   («Más herramientas» y «Herramientas bancarias avanzadas») sigue siendo la única
   forma de hacer tareas clave y está traducida a máquina.
2. **Las cifras no cuadran entre sí** por dos errores de datos que el usuario ve en
   cada pantalla (saldo inicial y gastos sin vencimiento, §3.A).
3. **La tarea diaria —poner al día el banco— no se puede terminar desde la pantalla
   nueva**: 85 de 90 movimientos siguen «Sin conciliar» porque la opción de
   contabilizarlos (cuotas de Seguridad Social, comisiones, tarjeta) solo existe en la
   pantalla antigua.

No hace falta otro motor. Hace falta **arreglar dos cálculos, llevar las acciones a
la pantalla nueva, retirar la antigua y quitar lo que se repite**.

## 2. Inventario actual

| Pieza | Tamaño | Notas |
| --- | --- | --- |
| `pages/finance/index.tsx` (antigua, `/finance?view=manage`) | 4.173 líneas | ~20 bloques en una sola página |
| `pages/finance/workspace.tsx` (nueva) | 1.162 | Resumen, Tesorería (4 pestañas), Previsiones (3 pestañas) |
| `pages/banking/legacy-index.tsx` (antigua, `/banking?view=manage`) | 3.552 | Productos financieros, contabilización de movimientos, reglas |
| `pages/finance/banks.tsx` (nueva) | 466 | Cuentas, Conciliación, Importación, Reglas |
| `components/banking/reconciliation-workspace.tsx` | 1.102 | Diálogo de conciliación |
| `FinanceController` / `BankingController` / `FinanceWorkspaceController` | 1.321 / 928 / 79 | El primero decide en tiempo de ejecución qué pantalla pintar |
| Rutas `finance/*` y `banking/*` | 46 | |

`FinanceController@index` bifurca: sin `view=manage` delega en `FinanceWorkspaceController`;
con él calcula todo el año (cobros, pagos, ventas, compras, gastos, presupuesto, riesgo,
compromisos, escenarios de suministro…) en `float` aunque solo se mire un bloque.
`banking/index.tsx` es un selector que elige entre `banks.tsx` y `legacy-index.tsx`.

## 3. Problemas encontrados

### A. Cifras que no cuadran (errores funcionales)

| Síntoma visible | Causa | Efecto |
| --- | --- | --- |
| «Saldo bancario registrado» 1.154,45 € frente a «Último saldo de extracto» 1.592,97 € en la misma cuenta | La cuenta tiene saldo inicial 0,00 € y el primer extracto empezaba en 438,52 €; al importar no se toma el saldo inicial del extracto | El saldo que se ve en Resumen, Tesorería, Previsiones y Bancos está mal en 438,52 €; la previsión parte de una base errónea |
| «Pagos pendientes» 2.455,91 €, pero «Próximos pagos» vacío, «Pagos previstos» 0,00 € y «Vencimientos próximos» 0,00 € | Los 7 gastos pendientes no tienen fecha de vencimiento; la previsión y las listas los descartan sin decirlo | La previsión a 30/90 días ignora todo lo que hay que pagar y muestra un saldo optimista |
| «Vencimientos próximos (7 días)» 0,00 € con una factura de cliente vencida | Solo cuenta de hoy a +7 días; lo vencido no entra | El indicador oculta justo lo urgente |
| «Próximos cobros» muestra 16/11/2026 para una factura que vence el 16/12/2026 | La tabla reutilizada de Facturación pinta la fecha de emisión bajo la columna «Fecha» | Fecha engañosa en una lista de vencimientos |
| Tres saldos distintos para la misma cuenta: registrado 1.154,45 €, extracto 1.592,97 €, contable −180,62 € (diferencia 1.773,59 €) | Saldo inicial (fila 1) + 85 movimientos sin contabilizar | Ninguno se explica; el usuario no sabe cuál creer |
| Resumen: «Flujo bancario del periodo 0,00 €» | El periodo por defecto es el mes actual y el último extracto es de agosto | Primera impresión: todo a cero |
| Pantalla antigua: «Efectivo neto −151,05 €», DSO 438 días, DPO 393 días | Calcula caja con cobros/pagos registrados en Facturación, no con el banco, y los ratios sobre un año casi vacío | Segunda «verdad» de caja que contradice a la nueva |

### B. La tarea diaria no se puede terminar en la pantalla nueva

| Tarea | Dónde está hoy | Problema |
| --- | --- | --- |
| Contabilizar un movimiento sin factura (Seguridad Social, comisión, cuota de tarjeta, traspaso) | Solo «Herramientas bancarias avanzadas» | El diálogo nuevo «Revisar movimiento» solo permite vincular a una operación del ERP; para el 94 % de los movimientos no hay nada que hacer |
| Contabilización en bloque | Solo pantalla antigua | |
| Traspaso entre cuentas propias | Solo pantalla antigua | |
| Tarjetas de crédito y pólizas | Solo pantalla antigua (y en inglés: «Shared limit», «This card») | Ni siquiera aparecen en «Cuentas bancarias» |
| Presupuesto anual (alta, CSV, copia, aprobación) | Solo `/finance?view=manage` | Sin entrada en el menú |
| Seguimiento de cobros (reclamaciones, promesas) | Solo `/finance?view=manage` | Duplica a medias la gestión de cobros de Facturación |
| Remesas de pago SEPA (lotes, aprobación, fichero, ejecución) | Solo `/finance?view=manage` | Funcionalidad valiosa enterrada al final de una página de 20 bloques |
| Alertas financieras y su configuración | Solo `/finance?view=manage` | |

### C. Repeticiones

- **«Cuentas bancarias» y «Conciliación»** muestran la misma lista de movimientos con
  columnas casi iguales y el mismo botón; también la repite «Tesorería › Movimientos».
  Tres listas para los mismos 90 movimientos.
- **«Tesorería › Análisis»** son exactamente los dos gráficos del Resumen.
- **Previsiones manuales**: se crean en «Previsiones» (nueva) y en «Artículos de
  tesorería previstos» (antigua), con formularios distintos.
- **Previsión a 13 semanas** (antigua) y **Previsiones › Vista general** (nueva):
  mismo cálculo, dos gráficos.
- **Posición de IVA** (antigua) repite Fiscal; **margen por instalación** repite
  Proyectos; **antigüedad de saldos y cuentas por cobrar/pagar** repiten Facturación ›
  Cobros y pagos.
- **Accesos móviles** (Tesorería, Vencimientos, Cobros y pagos, Bancos) repiten el menú.

### D. Navegación y cabeceras

- Bancos tiene **migas dobles** («Finanzas › Banca» y debajo «Finanzas › Bancos y
  conciliación»).
- El botón **«Más herramientas»** lleva a otra aplicación (título de pestaña «Finance»,
  subtítulo «Efectivo, pronósticos, posición fiscal y margen de instalación rastreado»,
  botones «Contabilidad / Banca / Exportación»).
- Los filtros **Periodo y Cuenta** aparecen en Previsiones, donde el periodo no se usa y
  elegir una cuenta desactiva la previsión.
- Pie fijo en todas las vistas con avisos técnicos («aislamiento multientidad:
  capacidades pendientes…»).
- Fechas de gráfico en formato técnico (`2026-03`, `2027-01-09`).

### E. Idioma

La pantalla antigua de Finanzas, la de Bancos avanzada y la pestaña «Reglas» (que la
reutiliza) están escritas en inglés y traducidas a máquina en pantalla:
«Importar declaraciones», «Vista previa · 0 fósforos», «Puesto a cuenta», «Para
recoger», «Partido», «Predicción de pruebas y perforación», «Red ordenada»,
«maturidades», «Efectivo / Efectivo» (entradas y salidas con la misma etiqueta),
«Pending over 7 days», «Shared limit», «No payment batches prepared»…
Categorías financieras sembradas en inglés («Customer collections», «Debt service»,
«Payroll payments») y códigos técnicos visibles (`customer_collections`).

### F. Formularios y textos

- Conceptos bancarios en bruto: «Concept 15/321 ADEUDO DE CUOTA… 0000000000 ADEUDO DE
  CU OTA DE LA SEGURI». No se limpia el prefijo Norma 43 ni el código relleno de ceros.
- El selector de cuenta de las reglas lista **todo el plan contable** empezando por el
  grupo 1 («100 · Capital social»…), cuando un movimiento bancario casi siempre va a 6, 7,
  4 o 5.
- El diálogo de conciliación pide «Motivo» e «Importe a conciliar» antes de saber si
  hay algo que vincular.
- Textos defensivos repetidos («Una sugerencia no es una conciliación confirmada»,
  «Saldo registrado no equivale a disponible confirmado») en cada vista.

## 4. Propuesta: cuatro destinos

```
Finanzas
├── Resumen       saldo real por cuenta, qué cobrar y pagar (vencido + próximos), previsión 90 días, avisos
├── Bancos        cuentas y tarjetas · movimientos con UNA bandeja «por revisar» · importar extracto · reglas
├── Previsión     previsión con escenarios, partidas manuales y lo que falta por fechar
└── Presupuesto   presupuesto anual frente a real · remesas de pago · alertas
```

Reglas:

1. **Cuadrar primero.** Tomar el saldo inicial del primer extracto (con confirmación y
   registro de auditoría) y mostrar un único «Saldo» por cuenta, con su fecha y, aparte,
   «Pendiente de contabilizar». Los gastos sin vencimiento entran en la previsión en su
   fecha de gasto (o hoy si ya pasó) marcados «sin fecha», y se pueden fechar desde ahí.
   «Por cobrar/pagar» = vencido + próximos.
2. **Una sola lista de movimientos** con filtro «Por revisar / Conciliados /
   Contabilizados». Desde cada movimiento, un único «Resolver» que ofrece: vincular a
   cobro/pago o factura · contabilizar a una cuenta (con sugerencias de 6/7/4/5 y
   plantillas de comisiones, Seguridad Social, tarjeta) · marcar como traspaso entre
   cuentas · crear regla con lo elegido. Contabilización en bloque para lo que encaje con
   una regla.
3. **Retirar las dos pantallas antiguas.** Lo útil se reparte: tarjetas y pólizas →
   Bancos › Cuentas; presupuesto, remesas y alertas → Presupuesto; seguimiento de cobros
   → Facturación › Cobros y pagos (donde ya está la lista); IVA, margen, antigüedad y
   riesgo → se quitan de Finanzas porque ya viven en Fiscal, Proyectos y Facturación.
4. **Sin repeticiones**: fuera «Tesorería › Análisis», la lista duplicada de Bancos,
   los accesos móviles que repiten el menú y la segunda previsión.
5. **No mostrar lo que no existe**: fuera los avisos de «saldo disponible confirmado» y
   «multientidad» del pie; siguen en el roadmap (UI-FIN).
6. **Español completo**: textos de Bancos avanzada, Reglas, presupuesto y remesas a
   `lang/es.json`/`en.json`; categorías financieras traducidas con migración de datos;
   conceptos bancarios limpios (sin `Concept 15/321` ni `0000000000`) conservando el
   original en el detalle.
7. **Filtros que sirven**: Periodo y Cuenta solo donde filtran; por defecto, el periodo
   del último extracto si el mes actual no tiene movimientos.

## 5. Fases propuestas

| Fase | Contenido | Riesgo |
| --- | --- | --- |
| 1. Cifras correctas y orden | Saldo inicial desde el primer extracto (acción auditada); gastos sin vencimiento visibles en previsión y listas; vencidos dentro de «Vencimientos»; fecha de vencimiento en «Próximos cobros/pagos»; un único saldo por cuenta con «pendiente de contabilizar»; migas sin duplicar; fuera «Análisis», accesos móviles duplicados y pie técnico; filtros solo donde aplican; fechas legibles en gráficos | Bajo-medio: un cambio de dato (saldo inicial) con confirmación; el resto es presentación |
| 2. Bandeja única de Bancos | Fusionar «Cuentas bancarias» y «Conciliación»; «Resolver» con vincular / contabilizar / traspaso / crear regla; contabilización en bloque; conceptos limpios; selector de cuentas filtrado; Reglas en español | Medio: reutiliza `BankTransactionPoster`, `ControlledReconciliation` y transferencias existentes; pruebas de permisos (`manage-accounting` para contabilizar) |
| 3. Retirar pantallas antiguas | Tarjetas y pólizas a Bancos › Cuentas; nuevo destino Presupuesto (presupuesto, remesas, alertas); seguimiento de cobros a Facturación; eliminar `finance/index.tsx`, `banking/legacy-index.tsx` y las bifurcaciones de los controladores; redirecciones de `view=manage` | Medio-alto: muchas rutas y permisos (`approve-budgets`, `approve-payments`) |
| 4. Idioma y datos maestros | Categorías financieras en español (migración), catálogo ES/EN completo, sin códigos técnicos | Bajo |

Cada fase se valida con la suite Laravel (`FinanceTest`, `FinanceRedesignTest`,
`BankingTest`, `ControlledBankReconciliation*`, `WorkspaceNavigationAuthorizationTest`),
TypeScript, ESLint, catálogo ES/EN y revisión visual en `localhost:8000` (escritorio y
móvil). Ninguna fase se considera publicada por estar probada en local.

## 6. Fase 1 implantada (19/12/2026, en rama)

- **Saldo inicial**: Bancos › Cuentas avisa cuando el saldo inicial de una cuenta no
  coincide con el que implica su primer extracto y permite ajustarlo con confirmación.
  El cambio se registra en `AuditLog` y no toca movimientos ni asientos. Con los datos
  locales, BBVA Negocios pasaría de 1.154,45 € a 1.592,97 €, igual que el extracto.
- **Obligaciones sin fecha**: entran en la previsión en su fecha de documento (u hoy) y
  se explican; «Vencido o vence en 7 días» incluye lo vencido; «Por cobrar/Por pagar»
  muestran vencimiento y pendiente.
- **Orden**: migas únicas en Bancos; fuera «Análisis», accesos móviles duplicados y pie
  técnico; Periodo/Cuenta solo en Resumen y Tesorería; el Resumen abre en el último mes
  con movimientos; fechas legibles en gráficos.
- Detectado al probar: los gastos tipo tique pendientes no aparecen en Facturación ni en
  el Resumen, aunque la previsión sí los cuenta (FIN-SIMPLE-07).

## 7. Fase 2 implantada (20/12/2026, en rama)

- **Una sola lista de movimientos.** Bancos queda en Cuentas · Movimientos ·
  Importación · Reglas. Movimientos abre en «Por revisar» y sustituye a la
  pestaña Conciliación y a la lista repetida de Cuentas.
- **«Resolver» en cada movimiento pendiente**, con las salidas posibles según
  permisos: la cuenta que propone una regla, vincular a un cobro, pago,
  impuesto o traspaso (mismo control auditado de antes), contabilizar
  directamente con reparto entre cuentas, o crear una regla a partir del
  concepto. La regla solo propone; no contabiliza nada hasta aplicarla.
- **Contabilización en bloque** de los movimientos seleccionados de la página,
  con una cuenta y un asiento por movimiento (todo o nada).
- **Conceptos legibles**: «ADEUDO DE CUOTA DE LA SEGURIDAD SOCIAL» o
  «TRANSFERENCIAS» en lugar de «Concept 04/007 · TRANSFERENCI AS», con la
  categoría AEB debajo. Se recompone del registro original de Norma 43; la
  descripción guardada no cambia.
- **Selector de cuentas** por código o nombre, que excluye la cuenta del banco y
  ordena primero las de gastos (cargos) o ingresos (abonos).
- Sigue en «Herramientas bancarias avanzadas» (fase 3): deshacer una
  contabilización y editar o aplicar reglas.

## 8. Fase 3 implantada (20/12/2026, en rama)

- **Pantallas antiguas retiradas.** `finance/index.tsx` (4.173 líneas) y
  `banking/legacy-index.tsx` se eliminan. `view=manage` redirige al destino
  nuevo en Finanzas y en Bancos.
- **Presupuesto**, nuevo destino del menú de Finanzas, con cuatro secciones:
  - Avisos.
  - Presupuesto anual.
  - Remesas de pago: pagos pendientes y remesas.
  - Categorías.
- **Bancos.**
  - Cuentas muestra tarjetas y pólizas.
  - Importación permite revertir.
  - Movimientos permite deshacer una contabilización o un traspaso.
- **Facturación.** La ficha de cada factura emitida lleva el seguimiento del
  cobro: estado, responsable, promesa e historial.
- **Previsiones.** Una previsión se liquida con su importe y fecha reales.
- **Fuera de Finanzas.** IVA, margen, vencidos y escenario de suministro se
  consultan en Fiscal, Proyectos, Facturación y la torre de control de
  suministro.
- **Análisis recuperados (FIN-SIMPLE-05c, 21/12/2026).** El diagnóstico daba por
  hecho que ya vivían en otro módulo y no era así. Ahora están en:
  - Facturación › Cobros y pagos: antigüedad de saldos y riesgo por cliente.
  - Compras: compromisos de compra.
  - Previsiones › Detalle: acierto de las previsiones.
- **Deuda registrada (FIN-SIMPLE-05b).** El servidor del Presupuesto sigue
  calculando esos datos hasta que sus pruebas se trasladen.

## Fase 4 implantada (21/12/2026, en rama)

- **Español llano** en Presupuesto, remesas, tarjetas y pólizas, importación de
  extractos y reglas, también en los avisos que envía el servidor.
- **Categorías financieras en español**, sin códigos a la vista. La migración solo
  cambia los nombres originales en inglés; al crear una categoría basta el nombre.
- **Tiques pendientes**: cuentan igual en Resumen, Cobros y pagos, antigüedad,
  panel de Facturación y previsión. No aparecen en el listado de facturas recibidas.

## Categorías financieras (FIN-CAT-01, 21/12/2026, en rama)

- **18 categorías**: 2 de ingresos, 8 de gastos, 3 de entradas y 5 de salidas de caja.
- **Caja real para todas**, con una sola fuente (`CashFlowActuals`). Lo pagado con
  tarjeta cuenta cuando se paga su recibo; lo adelantado por un empleado, al
  reembolsarlo. Los movimientos del banco por revisar no cuentan.
- **Reparto de cuentas** editable en Presupuesto. Mover una cuenta mueve las
  subcuentas que compartían su categoría y no cambia ningún asiento.
- **Límites**: los gastos ya contabilizados en la 629 siguen en «Servicios y otros
  gastos». Las cuentas por tipo de gasto debe confirmarlas la asesoría.
