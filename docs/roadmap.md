# Roadmap unificado de Arevantes

## ENG-ENERGY — Suministros y estudio energético, 26/12/2026

**Estado: primera entrega publicada el 26/12/2026 con la PR #253.**
Diseño completo y siguientes entregas en [energía/CUPS](energy-supply-roadmap.md).

| ID | Alcance | Estado | Verificación y aceptación |
| --- | --- | --- | --- |
| ENG-ENERGY-01 | Ficha de suministro en Cliente › Suministros y en la oportunidad: CUPS, dirección, tarifa, potencia por periodo, comercializadora, distribuidora, fases, autoconsumo existente, consumos por fechas y documentos privados. Se vincula a oportunidades y a una instalación. Un CUPS tiene un solo titular vigente y conserva los anteriores | Publicado con la PR #253 (26/12/2026). Migración aditiva `2026_12_26_150000_create_supply_points`, ejecutada en producción | `SupplyPointTest` en SQLite y PostgreSQL aislado: permisos entre comerciales, CUPS repetido, consumo parcial y estimado, discrepancias, fusión y cambio de cliente. Recorrido comprobado en `localhost:8000` |
| ENG-ENERGY-02 | Importar consumos por CSV de la distribuidora con vista previa | Pendiente; depende de 01 y de un CSV real de muestra | Huecos, duplicados, unidades y cambio horario detectados antes de guardar |
| ENG-ENERGY-03 | Simulación de producción, ahorro y retorno, con y sin batería, enlazada al presupuesto | Pendiente; depende de 01 y de fijar precios de la energía e hipótesis. Con totales sin curva solo cabe un rango orientativo | Cálculos contrastados y revisión de un técnico antes de mostrarlo al cliente |
| ENG-ENERGY-04 | Consulta a Datadis con autorización del titular | Pendiente de alta y condiciones de acceso | Autorización, revocación y límites comprobados |
| ENG-ENERGY-05 | Suministros en la visita de la app móvil | Pendiente; va en el proyecto de la app | Mismos permisos y reglas que la web |

- Las fases solo se registran con CIE, documento de la distribuidora o visita; si no, «Sin comprobar».
- El total de doce meses indica los días con datos. La estimación anual va aparte y exige al menos 28 días.
- Si la instalación vinculada tiene otro CUPS, fases o potencia, se avisa y no se corrige ninguno.
- La ficha de instalación aún no muestra el suministro: el vínculo se ve desde el cliente y la oportunidad.

## MOB-ACCESS — Órdenes ajenas y firma en persona, 26/12/2026

| ID | Alcance | Estado | Verificación y aceptación |
| --- | --- | --- | --- |
| MOB-ACCESS-01 | En la app, un comercial solo consulta con Arevia, o vincula a un gasto, una merma o una petición de almacén, las órdenes que puede abrir en la web: las suyas, las que creó y las de sus instalaciones. Antes valía cualquier orden, y Arevia recibía sus instrucciones y su lista de comprobación. El técnico no cambia: las órdenes a las que va, solo o en equipo. Regla única en `MobileInstallationAccess::workOrders()` | Publicado el 26/12/2026 (PR #251). Sin migraciones ni cambios de contrato | `MobileAreviaTest`, `MobileExpenseClaimsTest`, `MobileStockLossesVehiclesTest` y `MobileWarehouseRequestsTest`: la orden ajena se rechaza y la propia se acepta |
| MOB-ACCESS-02 | La firma del cliente recogida en persona en la app se ve y se descarga en la ficha web del presupuesto, y el recorrido del proyecto indica quién firmó. Antes se archivaba, pero la descarga devolvía 404 | Publicado el 26/12/2026 (PR #251). Sirve también para las firmas ya recogidas | `MobileCustomersQuotesTest`: la oficina la descarga; otro comercial recibe 403 |
| MOB-ACCESS-03 | La app no recibe el teléfono ni el correo de quien pidió no ser contactado en la ficha de instalación, la cartera, la agenda y la ruta del comercial, ni al captar un contacto. Es la regla que ya seguían avisos, «Hoy» y la ficha de cliente. El nombre y la dirección se mantienen; en la web no cambia nada | Fusionado en `main` el 26/12/2026 (PR #252) y traído a la copia local. Los campos ya podían ser nulos en el contrato | `MobileInstallationTest` y `MobileV1Test`: con la marca van a null, sin ella se ven, y los datos guardados no cambian |

## AST-01 — Herramientas, equipos y material de uso propio, 22/12/2026

**Estado: implantado y probado en la rama `claude/erp-purchase-functionality-2a9015`; integrado en `local/integracion`; sin publicar.**
Compras (pedidos e inventario) y Gastos (facturas recibidas) ya existían, pero nada decía qué
posee la empresa. Almacén y compras › **Herramientas y equipos** (`/company-items`) lo cubre.

- **Compra:** varias líneas por compra; una ficha por herramienta o equipo y una por material con
  su cantidad. Admite fechas pasadas, para poner al día lo comprado durante el año.
- **Factura:** se enlaza un gasto o una factura de proveedor ya registrados. Aquí no se crean
  gastos, pagos ni asientos, y lo enlazado no puede superar la base imponible (1 € de margen).
- **Gastos por revisar:** gastos de «Herramientas y equipos», «Materiales» o con cuenta del grupo 2
  que no tienen ficha. «Sin factura» lista las fichas a las que les falta.
- **Movimientos:** entrega, devolución, reparación, consumo de material, pérdida y baja, con historial.
- **Permisos:** `manage-catalog`; costes, facturas y gastos por revisar exigen además `view-finance`.
- **Datos:** migración aditiva `2026_12_22_180000` (tres tablas, privadas en PostgreSQL).
- **Verificación:** 1.721 pruebas en SQLite, 1.636 correctas, 85 omitidas y ninguna fallida;
  `CompanyItemTest` 8/8 también en PostgreSQL; 114 pruebas de frontend, tipos, lint y build.
  Pantallas revisadas con datos de ejemplo en escritorio y móvil, fuera del ERP.

| ID | Pendiente | Depende de | Criterio de aceptación |
| --- | --- | --- | --- |
| AST-02 | Amortización del inmovilizado | ACC-PGC.04; criterio de la asesoría (umbral y coeficientes) | Cuadro por bien y asiento periódico revisable; nada automático sin confirmar |
| AST-03 | «Mis herramientas» para técnicos | Permiso propio de consulta | Cada técnico ve solo lo que tiene entregado, sin costes |
| AST-04 | Fotos y documentos de la ficha | Almacenamiento privado existente | Subir, ver y borrar con permisos; la factura sigue en el gasto |
| AST-05 | Avisos de garantía y revisiones periódicas | Notificaciones existentes | Aviso antes del vencimiento, sin duplicados |

## FIN-SIMPLE — Simplificación de Finanzas, 19/12/2026

Diagnóstico y fases en [finance-simplification-review.md](finance-simplification-review.md).
Decisión del usuario del 19/12/2026: ejecutar la fase 1 (FIN-SIMPLE-01 a 03). Un único cambio de dato,
explícito y auditado (saldo inicial); sin migraciones. Fases 2, 3 y 4
implantadas en rama después, a petición del usuario (20 y 21/12/2026); nada publicado.

| ID | Elemento | Estado | Criterio de aceptación |
| --- | --- | --- | --- |
| FIN-SIMPLE-01 | Saldo inicial de la cuenta tomado del primer extracto (acción confirmada y auditada); un único saldo por cuenta con «pendiente de contabilizar» aparte | Implementado en rama | Bancos › Cuentas propone el saldo inicial que implica el primer extracto vigente (`FinanceWorkspace::openingProposal`); `POST banking/accounts/{account}/opening-balance` con `manage-treasury`, bloqueo y comprobación de que la propuesta no ha cambiado; evento `bank_opening_balance_aligned` en `AuditLog`; no toca movimientos ni asientos. Tarjeta de cuenta con «N movimientos por revisar» y panel «Banco frente a contabilidad» (saldo según banco, en contabilidad, pendiente de contabilizar). `FinanceRedesignTest`. Pendiente aceptación visual en `localhost:8000` |
| FIN-SIMPLE-02 | Gastos y facturas sin vencimiento visibles en previsión y listas («sin fecha»), vencidos incluidos en «Vencimientos» y fecha de vencimiento en «Próximos cobros/pagos» | Implementado en rama | `TreasuryForecast` sitúa lo que no tiene vencimiento en su fecha de documento (u hoy si ya pasó) y devuelve `undated` (número e importes) que Previsiones explica; indicador «Vencido o vence en 7 días» incluye lo vencido y cita lo que no tiene fecha; listas «Por cobrar/Por pagar» con columna «Vence» y pendiente (`InvoiceTable due`), sin fecha al final. `FinanceRedesignTest`, `FinanceTest` (el aviso de liquidez del caso pasa a dispararse, correcto) |
| FIN-SIMPLE-03 | Orden: migas sin duplicar en Bancos; fuera «Tesorería › Análisis», accesos móviles duplicados y pie técnico; Periodo/Cuenta solo donde filtran; fechas legibles en gráficos | Implementado en rama | Resumen abre en el último mes con movimientos si el actual está vacío; Periodo/Cuenta fuera de Previsiones; meses y días legibles en gráficos y resumen por periodo; textos de indicadores en lenguaje llano; catálogo ES/EN sin textos de Finanzas pendientes. `FinanceRedesignTest`, `WorkspaceNavigationAuthorizationTest`. Pendiente aceptación visual en `localhost:8000` |
| FIN-SIMPLE-04 | Bandeja única de movimientos con «Resolver»: vincular, contabilizar, traspaso, crear regla; contabilización en bloque; conceptos Norma 43 limpios | Implementado en rama (20/12/2026) | Bancos pasa a Cuentas · Movimientos · Importación · Reglas; «Conciliación» y la lista duplicada de Cuentas se funden en Movimientos, que abre en «Por revisar» (`status=open`, `tab=reconciliation` redirige). «Resolver» ofrece: cuenta propuesta por regla, vincular (cobro, pago, impuesto o traspaso, con el control existente), contabilizar con reparto y selector de cuentas filtrado, y crear regla (solo propone; se aplica desde Reglas). Contabilización en bloque por página. Concepto legible recompuesto del registro 22 y categoría AEB; descripción original intacta. Mismos endpoints y permisos (`manage-accounting` para contabilizar y reglas). `FinanceRedesignTest`. Fuera de alcance: deshacer contabilización y gestión de reglas siguen en «Herramientas bancarias avanzadas» hasta FIN-SIMPLE-05. Pendiente aceptación visual en `localhost:8000` |
| FIN-SIMPLE-05 | Retirar `finance/index.tsx` y `banking/legacy-index.tsx`: tarjetas y pólizas a Bancos › Cuentas; destino Presupuesto (presupuesto, remesas, alertas); seguimiento de cobros a Facturación; redirecciones de `view=manage` | Implementado en rama (20/12/2026) | Nuevo destino Finanzas › Presupuesto (`/finance?area=budget`, página `finance/budget`): avisos con seguimiento, presupuesto anual (gobierno, versiones, plantilla, importación, umbrales), pagos pendientes con «Preparar pago», remesas (aprobar, SEPA, confirmar, anular) y categorías. `/finance?view=manage` y `/banking?view=manage` redirigen; los enlaces del Centro de acciones y los recordatorios apuntan al nuevo destino. Bancos › Cuentas muestra tarjetas y pólizas; Importación permite revertir una importación; Movimientos añade «Deshacer» contabilización y traspaso (mismos endpoints y permisos). IBAN siempre enmascarado. Facturación › ficha de factura emitida muestra y edita el seguimiento del cobro (`PUT /finance/collections/{id}`, `manage-treasury`; presentación compartida en `CollectionFollowUp`). Previsiones añade «Liquidar» con importe y fecha reales (antes solo en la pantalla antigua). Retirados de Finanzas por vivir en su destino: IVA (Fiscal), margen de proyectos (Proyectos), facturas vencidas y pendientes (Facturación), escenario de suministro (Torre de control de suministro), posición bancaria (Bancos) y previsión de tesorería (Previsiones). Los análisis que no tenían otra pantalla se recuperan en FIN-SIMPLE-05c. Con un ejercicio cerrado, Presupuesto vuelve al Resumen con un aviso. `FinanceRedesignTest`, `FinanceTest`, `ActionCenterTest`, `ActionReminderTest`. Pendiente: aceptación visual en `localhost:8000` y FIN-SIMPLE-05b |
| FIN-SIMPLE-05b | Presupuesto calcula y envía solo lo que la página muestra | Implementado en rama (21/12/2026) | La respuesta de `area=budget` deja de llevar 12 bloques (totales, IVA, antigüedad, cobros, riesgo, rentabilidad, compromisos, escenario de suministro, previsión, acierto, indicadores y posición bancaria); cada cálculo sigue en su pantalla y sus pruebas lo comprueban allí. Los avisos no cambian. Se elimina `Finance\ProjectProfitability`, sin otros usos: el margen por proyecto vive en `ProjectMarginPortfolio`. Las partidas previstas solo se cargan al llegar desde una solicitud de planificación. `FinanceTest` comprueba que esos bloques no vuelven. |
| FIN-SIMPLE-05c | Recuperar los análisis que quedaron sin pantalla al retirar la antigua: antigüedad de saldos, riesgo de cobro por cliente, compromisos de compra y acierto de las previsiones | Implementado en rama (21/12/2026) | Facturación › Cobros y pagos › «Antigüedad y riesgo» (`tab=analysis`): tramos calculados con los mismos documentos que «Pendientes», incluida una columna sin vencimiento; el riesgo solo para el ejercicio abierto; las cifras de clientes siguen el permiso de facturas de cliente. Compras › «Compromisos de compra» (`view=commitments`, `view-finance`): todos los pedidos sin facturar, también los que se pagarán el año siguiente. Previsiones › Detalle: acierto de las liquidadas en el ejercicio (`ForecastAccuracy`). `FinanceRedesignTest`. Pendiente: aceptación visual en `localhost:8000` |
| FIN-SIMPLE-06 | Español completo en Bancos, Reglas, presupuesto y remesas; categorías financieras traducidas sin códigos técnicos visibles | Implementado en rama (21/12/2026) | Textos de Presupuesto, remesas, tarjetas y pólizas, importación y reglas reescritos en español llano, con su inglés en el catálogo; avisos del servidor en `lang/es.json`; las 12 categorías del sistema se renombran por migración (`2026_12_21_090000`) sin tocar códigos, vínculos ni nombres editados a mano; los códigos ya no se ven y el de una categoría nueva se genera a partir del nombre. `check-catalog` sin textos de Finanzas pendientes. |
| FIN-SIMPLE-07 | Los tiques y otros gastos sin factura pendientes de pago cuentan igual en Resumen, Cobros y pagos, antigüedad, panel de Facturación y previsión | Implementado en rama (21/12/2026) | `BillingWorkspace::payables` es la única fuente de «pendiente de pago» de esas pantallas; el listado de facturas recibidas sigue mostrando solo facturas; un tique enlaza a su ficha de gasto. Prueba: mismo importe en todas las pantallas (`FinanceRedesignTest`). |
| FIN-CAT-01 | 18 categorías financieras útiles para una instaladora, con la caja real calculada para todas y el reparto de cuentas editable en pantalla | Implementado en rama (21/12/2026) | Migración `2026_12_21_190000_refine_financial_categories` (reversible; respeta nombres, cuentas y tipos cambiados a mano; no toca asientos). `CashFlowActuals` es la única fuente de caja real de la comparación, el resumen, la evolución mensual y los avisos: cobros y pagos registrados, pagos de impuestos y movimientos del banco contabilizados; excluye traspasos, movimientos por revisar y lo pagado con tarjeta o por un empleado hasta su recibo o reembolso. Cuentas nuevas 62800001 (combustible) y 62900001 (viajes), creadas al principio como 62810000 y 62910000 y renumeradas en FIN-EXPCAT-01; los tipos de gasto materiales, combustible, viajes, servicios y suministros dejan la 629. Presupuesto › Reparto de cuentas (`manage-accounting`, auditado). `FinancialCategoriesTest`. Pendiente: que la asesoría confirme las cuentas por tipo de gasto; la correspondencia entre cuenta y categoría de caja está fijada en código. |
| FIN-BANK-01 | Resolver por grupos los movimientos que el banco ya identifica (nóminas, Seguridad Social, tarjeta, comisiones y tributos) | Implementado en rama (21/12/2026) | Bancos › Movimientos › «Resolver por grupos» (`manage-accounting`). `BankMovementGroups` agrupa por el código de concepto del banco y propone cuenta; no contabiliza sin confirmación y usa la contabilización múltiple existente. Marca lo que coincide en importe y fecha con un pago o gasto registrado; las reglas tienen preferencia; transferencias y recibos quedan fuera. Con tarjetas en cuentas distintas, la cuenta la elige la persona. `BankMovementGroupsTest`. Pendiente: que la asesoría confirme las cuentas propuestas (465, 476, 626, 631). |
| PERF-DB-01 | Un solo viaje por consulta a la base de datos | Implementado en rama (21/12/2026) | En producción cada consulta tardaba 63 ms porque el conector preparaba, ejecutaba y liberaba por separado (3 viajes de 21 ms entre eu-central-1 y eu-west-1). `config/database.php` activa `Pgsql::ATTR_DISABLE_PREPARES`: 21 ms por consulta, sin emular parámetros. Se desactiva con `DB_SINGLE_ROUND_TRIP=false`. Centro de acciones medido en producción: 4,7–5,6 s → 1,7 s, mismo contenido; además no se actualiza en pestañas ocultas. Batería completa en PostgreSQL 18 con ambos modos: mismos resultados. `DatabaseRoundTripTest`. Pendiente: aplicación (Fráncfort) y base de datos (Irlanda) siguen en regiones distintas; 51 pruebas no pasan en PostgreSQL en ninguno de los dos modos y hay que revisarlas. |
| FIN-BANK-03 | Tarjetas de débito asignadas a su cuenta bancaria, para pagar a proveedores y conciliar | Implementado en rama (23/12/2026) | Nuevo tipo `debit_card` en `bank_financial_products`: sin límite, deuda ni recibo; el pago se contabiliza en la cuenta 572 de su banco. Se elige en «Tarjeta» al registrar el pago. Solo se concilia con movimientos de su cuenta; si el banco escribe los cuatro últimos dígitos, el movimiento muestra la tarjeta y la propuesta sube (`same_card`). Los pagos a crédito dejan de proponerse en la cuenta y salen de «operaciones sin banco». Con pagos registrados no se puede cambiar el tipo ni la cuenta de la tarjeta de débito. `BankCardTest`. Pendiente: aceptación visual en `localhost:8000`. |
| FIN-BANK-04 | Movimientos de las tarjetas de crédito, comprobados contra los pagos registrados | Implementado en rama (23/12/2026) | Bancos › Tarjetas (`tab=cards`), por tarjeta y mes: movimientos importados, pagos que faltan en el extracto y recibos cargados. Migración `2026_12_23_210000` (`bank_card_imports`, `bank_card_movements`). Importación CSV con comprobación previa, signo de las compras, duplicados y deshacer. Cada línea se vincula a un pago de esa tarjeta por el mismo importe (administración), se contabiliza contra la deuda (`manage-accounting`) o se descarta con motivo; todo se puede deshacer y queda auditado. Un pago vinculado no se puede anular sin deshacer el vínculo. `BankCardTest`. Pendiente: aceptación visual y probar un extracto real del banco. |
| FIN-BANK-05 | Extracto de tarjeta en Excel o PDF | Pendiente | Depende de FIN-BANK-04 y de un extracto real de muestra. Hoy solo se admite CSV. Aceptación: importar el archivo tal como lo da el banco. |
| FIN-BANK-06 | Reparto del recibo común entre las tarjetas que comparten límite | Implementado en rama (24/12/2026) | En «Resolver», los cargos que el banco identifica como recibo de tarjeta ofrecen «Repartir el recibo entre las tarjetas» (`CardBillSplit`, `GET banking/transactions/{id}/card-bill`). Usa las compras del periodo cobrado según el día de cierre y de cargo: el extracto importado de cada tarjeta y, si no hay, los pagos registrados. Descuenta lo ya cobrado de ese periodo, agrupa las tarjetas con la misma cuenta y muestra la diferencia sin repartirla. No contabiliza hasta confirmar. Sin migración. `CardBillSplitTest`. Pendiente: aceptación visual y un recibo real con los extractos importados; sin ellos la mayoría de recibos quedará con diferencia. |

## PRJ-SIMPLE — Simplificación de Proyectos, 22/12/2026

Diagnóstico y fases en [projects-simplification-review.md](projects-simplification-review.md).
Fases 0, 1 y 2 aprobadas por el usuario el 22/12/2026 y fase 3 el 23/12/2026; implantadas con
pruebas e integradas en la copia local, sin publicar. Fase 4 implantada el 23/12/2026.
«Instalaciones» deja de ser un destino: `/installations` lleva a la lista única de proyectos.

| ID | Elemento | Estado y dependencias | Criterio de aceptación |
| --- | --- | --- | --- |
| PRJ-SIMPLE-01 | Fase 0: borrado seguro de proyectos | Implantado con prueba. No hay archivo: se indica cambiar el estado a Cancelado. Toda tabla nueva vinculada a proyectos debe clasificarse en `ProjectDeletion` | Con registros vinculados no se elimina y se dice cuáles; vacío pide confirmación; la prueba falla si aparece una tabla sin clasificar |
| PRJ-SIMPLE-02 | Fase 0: aceptar un presupuesto o crear una visita no hace retroceder una obra | Implantado con prueba, también en la conversión de actividad a orden | Programado, en curso y terminado conservan su estado; el importe sí se actualiza |
| PRJ-SIMPLE-03 | Fase 0: editar sin `view-finance` conserva el importe estimado | Implantado con prueba; el campo no se muestra sin permiso. Sin revisar si algún importe de producción se borró antes | Guardar sin ese permiso no cambia el importe |
| PRJ-SIMPLE-04 | Fase 0: un solo cálculo de facturado y cobrado | Implantado con prueba en recorrido y cierre (`ProjectBilling`), con el mismo criterio que costes | Los abonos restan y las facturas anuladas no cuentan |
| PRJ-SIMPLE-05 | Fase 0: proyectos sin referencia y situación del anticipo | Implantado con prueba; un alta manual recibe referencia | Ningún enlace de la ficha devuelve 404; la situación del anticipo solo aparece con permiso |
| PRJ-SIMPLE-06 | Fase 1: menú, migas, siguiente paso y español | Implantado: menú Proyectos y Postventa, lista única, fases, siguiente paso según estado, textos revisados en ficha, lista, alta, edición y gestión | Un proyecto terminado no pide presupuesto; sin códigos internos en esas pantallas |
| PRJ-SIMPLE-07 | Fase 2: ficha única de cinco pestañas y retirada de `legacy-show.tsx` | Implantado con prueba: Resumen, Trabajo, Materiales y equipos, Documentos y Dinero. Personas, monitorización, garantías, Arevia y borrado están en la ficha; el historial se abre desde Resumen. «Situación» muestra presupuesto y cobros solo a administración, al comercial del proyecto o a quien puede abrir ese presupuesto, y la oportunidad solo a administración y a quien la lleva (23/12/2026). Edición por secciones: datos y emplazamiento a la vista; ficha técnica, legalización, fechas y notas se abren cuando hacen falta (23/12/2026). Al editar, cada comercial elige solo entre sus clientes, también al guardar; el que ya tiene el proyecto se conserva (`ProjectIntakeAndStateTest`) | Todas las funciones antiguas disponibles con sus permisos; las direcciones de `/installations` redirigen |
| PRJ-SIMPLE-08 | Fase 2: cierre como lista de comprobación | Implantado con prueba: la lista coincide con lo que el cierre acepta. Sigue reservado a `manage-admin`. Sin motivo en los pasos normales; obligatorio al cerrar con pendientes económicos, reabrir o no exigir validación técnica | Cada requisito muestra estado y acción; motivo obligatorio solo en excepciones |
| PRJ-SIMPLE-09 | Fase 3: un solo formulario de alta | Implantado con prueba (23/12/2026): `/execution/projects/create` sirve con presupuesto aceptado o sin él; `/installations/create` y el botón del presupuesto llevan allí. Sin `manage-quotes` se crea igual, sin ofrecer presupuestos. Admite visita inicial y, sin presupuesto, registrar una instalación ya terminada con su fecha. Una referencia no se borra al editar. Pendiente: contar en producción los proyectos sin referencia. Cada comercial elige solo entre sus clientes, también al guardar | Una sola pantalla de alta; los proyectos antiguos sin referencia se listan para completar, sin inventarlas |
| PRJ-SIMPLE-10 | Fase 3: Resumen de pendientes y estado gobernado por las órdenes de trabajo | Implantado con prueba (23/12/2026): `ProjectAttention` alimenta el Resumen y el filtro de la lista con la misma regla. «Terminados sin facturar» exige `manage-quotes` y `view-finance`, y fuera de administración solo muestra los propios; sin presupuesto aceptado cuenta si lo terminó una orden y no tiene facturas. El estado sale del formulario; cancelar o reabrir pide motivo, queda en auditoría y no se admite con órdenes abiertas o expediente cerrado. Las órdenes dan también fecha de visita y de inicio. El valor del Resumen suma solo presupuestos aceptados. Retirados los gráficos de estado, tipo y potencia | Bloqueados, atrasados, sin técnico y terminados sin facturar enlazan a su proyecto; a mano solo cancelar o reabrir con motivo |
| PRJ-SIMPLE-11 | Fase 4: Postventa en un solo espacio | Implantado con prueba (23/12/2026): `/after-sales`, `/maintenance`, `/assets`, `/contracts-services` y `/quality/service` comparten cabecera, pestañas y filtros. `AfterSalesLists` pagina y cuenta en servidor con el alcance previo (el técnico, lo suyo y lo no asignado). «Instalaciones terminadas» pasa a Mantenimiento y «Mejoras» a Calidad; las direcciones anteriores siguen funcionando y Compras conserva su acceso a mejoras. Los indicadores sin datos no se muestran. Corregido: incidencia sin técnico que tomaba el primero de la lista, historial y capacidad inaccesibles en escritorio, avisos de mantenimiento que abrían incidencias, y valoración del cliente sin campo. Prueba: `AfterSalesSpaceTest` | Incidencias, mantenimiento, equipos, contratos y calidad con navegación común y listas paginadas |

## FISCAL-SIMPLE — Simplificación de Fiscal, 22/12/2026

Diagnóstico y fases en [fiscal-simplification-review.md](fiscal-simplification-review.md).
Decisión del usuario del 22/12/2026: ejecutar la fase 0, publicada ese día con el PR 222. Ese mismo día pidió completar las fases 1 a 4 en un único PR; su publicación requiere fusionar el PR 224. Integrado en la copia local (`local/integracion`) el 22/12/2026.

| ID | Elemento | Estado | Criterio de aceptación |
| --- | --- | --- | --- |
| FISCAL-SIMPLE-01 | Fase 0, urgente: el libro de emitidas incluye todas las facturas del mismo tipo de IVA (`VatReport::issued`) | Publicado (22/12/2026, PR 222) | `TaxTest::test_issued_book_keeps_every_document_that_shares_a_vat_rate`: tres facturas y una rectificativa con tipos 21 y 10 % aparecen en libro y CSV y cuadran con contabilidad. Con los datos locales, el 4T 2026 pasa de 1 a 6 facturas y de 2,63 a 317,63 €, diferencia 0. Los borradores de liquidación afectados piden actualizarse. Pendiente: revisar en producción lo ya presentado o enviado a la asesoría |
| FISCAL-SIMPLE-02 | El 303 no se genera si libros y contabilidad no cuadran | Publicado (22/12/2026, PR 220) | `DeclarationProposal` devuelve `books_do_not_match_accounting` con la misma regla que la liquidación (libros frente a 472/477), que impide confirmar y generar el fichero; el importe de la diferencia se ve en la vista previa del 303. `DeclarationReconciliationBlockerTest`, con libros y contabilidad reales. El 390 queda fuera: hoy está bloqueado por falta de instrucciones de 2026 |
| FISCAL-SIMPLE-03 | Fase 0: Sociedades excluye la reversión del cierre y calcula el plazo del 25 de julio, trasladado al lunes si cae en fin de semana | Publicado (22/12/2026, PR 222) | `AccountingTest` comprueba el mismo resultado tras cerrar y tras reabrir; `CorporateTaxDeadlineTest`, ejercicios 2024 a 2029 y uno partido. No tiene en cuenta festivos |
| FISCAL-SIMPLE-04 | Fase 1: menú Resumen, IVA, Facturas, Otros modelos y Ajustes; fuera pestañas vacías y bloques repetidos; español completo | Implementado en la rama `claude/fiscal-fase-1` (22/12/2026), sin publicar | El Resumen da, por trimestre, el mismo resultado que IVA y enumera los mismos bloqueos que el fichero del 303 (`FiscalRedesignTest`). `/fiscal/impuestos` y `/fiscal/periodos` redirigen. Sin textos fiscales visibles pendientes en el catálogo. Once pantallas revisadas a 1280 y 390 px con datos de prueba, sin errores ni desbordes. Pendiente: verlo con datos reales en `localhost:8000`. El plazo sale «No disponible» mientras no se cargue el calendario (FISCAL-SIMPLE-09) |
| FISCAL-SIMPLE-05 | Fase 2: un solo cálculo de IVA para panel, libros, liquidación y modelos | Implementado en la rama `claude/fiscal-fase-1` (22/12/2026), sin publicar. Pendiente: criterio de la asesoría sobre tiques y simplificadas | Resumen, IVA, libros y 303 salen del mismo cálculo, con los ajustes de autorrepercusión, importación y diferimiento (`VatAdjustments`). `FiscalRedesignTest` y `TaxTest`. Los tiques y las simplificadas conservan la regla anterior y salen en «Necesitan revisión propia» hasta que la asesoría confirme si se deducen |
| FISCAL-SIMPLE-06 | Fase 2: lo pendiente de compensar se aplica en el trimestre siguiente | Implementado en la rama `claude/fiscal-fase-1` (22/12/2026), sin publicar | `VatFilingFlowTest`: 1T −100 € y 2T 210 € dan 110 € en liquidación, asiento, pago y casilla 71. Solo se arrastra lo presentado; si no consta el trimestre anterior, se avisa. En el 4T se elige compensar o devolver |
| FISCAL-SIMPLE-07 | Fase 2: 303 en una pantalla por pasos y un único registro de presentación | Implementado en la rama `claude/fiscal-fase-1` (22/12/2026), sin publicar | Migración `2026_12_22_170000`, solo añade columnas; ida y vuelta comprobada en PostgreSQL 18 desechable. Pantalla IVA con cinco pasos: facturas, cuadre, resultado, presentar y pagar. El justificante se registra una vez (`VatFiling`), protege el periodo, genera el asiento y permite el pago desde una cuenta bancaria. Si los libros no explican lo presentado, se guarda igual y el asiento queda pendiente con el motivo. Requiere rol de administrador. Límite: una complementaria o rectificativa se registra, pero no cambia la liquidación |
| FISCAL-SIMPLE-08 | Fase 3: revisión de facturas en bloque; pantallas de inversión del sujeto pasivo e IVA de importación | Implementado en la rama `claude/fiscal-fase-1` (22/12/2026), sin publicar | `QuarterReviewTest`: las corrientes se confirman juntas, o todas o ninguna, con auditoría y hasta 200 por vez; las dudosas quedan aparte con su motivo. Los gastos sin IVA que deducir y las compras con portes de un solo tipo ya no bloquean. Pantalla de autorrepercusión e importación con su asiento, que se anula y rehace al corregir |
| FISCAL-SIMPLE-09 | Fase 4: calendario visible y conectado a Tesorería; 390, 347 y 200 con plazo, estado y conciliación | Implementado en la rama `claude/fiscal-fase-1` (22/12/2026), sin publicar. Pendiente en producción: pulsar «Cargar plazos» en Ajustes | `VatFilingFlowTest`: con el calendario cargado y el censo revisado, cada 303 presentado entra en Tesorería con su plazo y lo que queda por pagar. 390, 347 y 200 muestran plazo, estado y diferencias con lo presentado; sin plazo oficial se indica «no disponible» (hoy, el 347 y las anuales de 2026) |
| FISCAL-SIMPLE-10 | Retenciones (111/115/190), modelo 202 y bases negativas de Sociedades | Capacidad no disponible, sin planificar | Fuera del menú hasta tener backend |
| FISCAL-SIMPLE-11 | El panel financiero (`FinancialDashboardSummary`) y la comparación por categorías (`FinancialTaxonomyComparison`) excluyen también la reversión del cierre | Publicado (22/12/2026, PR 222) | `AccountingTest::test_closing_regularizes_income_and_generates_next_year_opening`: tras reabrir, ambas mantienen los 100 € de ingresos en lugar de 200 € |
| FISCAL-SIMPLE-12 | Las tablas `issued_fiscal_*` retiran el acceso de la API pública de Supabase, como el resto de tablas fiscales | Publicado (22/12/2026, PR 220) | Migración `2026_12_22_160000`, idempotente y sin cambios de datos. En PostgreSQL desechable con los permisos por defecto de Supabase, `anon` y `authenticated` pierden el acceso y la seguridad por filas queda activa; `BackendTableSecurityTest` incluye las cuatro tablas |
| FISCAL-SIMPLE-13 | Los gastos en otra moneda entran en el libro de recibidas por su importe original, como si fueran euros (`VatReport::received`) | Implementado en la rama `claude/fiscal-fase-1` (22/12/2026), sin publicar | `VatFilingFlowTest`: un gasto en dólares sin tipo de cambio no suma y queda pendiente; al indicarlo entra en euros en libro, liquidación, contabilidad y 303. El tipo lo escribe la persona; no se consulta el del Banco de España |
| FISCAL-SIMPLE-14 | Ventas exentas, al 0 % o a clientes de otro país: clasificación propia en el 303 | Capacidad no disponible; depende de definir con la asesoría las casillas 59, 60, 120, 122 y 150 | Hoy impiden generar el fichero, aunque la presentación se puede registrar. Hecho cuando se clasifiquen desde la revisión y el fichero salga con ellas |
| FISCAL-SIMPLE-15 | Autorrepercusión en compras de almacén (`PurchaseDocument`) a proveedores de la UE | Capacidad no disponible; hoy solo existe para gastos | Una compra de la UE se revisa como un gasto y genera su asiento |
| FISCAL-SIMPLE-16 | Autorrepercusión que se declara en un trimestre y se deduce en otro | Asiento manual; la pantalla lo avisa y el cuadre lo reclama | El asiento se genera repartido entre los dos trimestres |
| FISCAL-SIMPLE-17 | Primera revisión del censo de un año con presentaciones ya registradas | Implementado en la rama `claude/fiscal-fase-1` (22/12/2026), sin publicar | `CompanyCensusTest`: la primera revisión se permite; desde entonces el año queda protegido |

## OPS-SIMPLE — Simplificación de Operaciones, 22/12/2026

Diagnóstico, evidencias y fases en
[operations-simplification-review.md](operations-simplification-review.md). Decisión
del usuario del 22/12/2026: ejecutar la fase 1. Implantada en
`local/integracion` (22/12/2026).
Fases 1 a 4, permisos, equipo de cada orden, personas sin usuario y sus horas: publicados
el 23/12/2026 con la PR 232 (`f1aaeeac`, despliegue `depl-a387cf72`, tres migraciones aplicadas).

| ID | Elemento | Dependencias | Estado | Criterio de aceptación |
| --- | --- | --- | --- | --- |
| OPS-SIMPLE-01 | Desbloquear planificación y cierre (B1–B8), salto de mes, motivo de bloqueo y órdenes finalizadas protegidas | Conciliado con SEC-ASSIGN: permisos y firma se comprueban sobre el registro bloqueado | Implantado en local (fase 1), publicado el 23/12/2026 (PR 232) | `OperationsUnblockedPlanningTest` (una prueba por fallo). Suite Laravel 22/12/2026: 1.865 pruebas, 1.749 superadas, 115 omitidas y 1 error previo ajeno (`StorePaymentTest`, reembolso); interfaz 113 de 114, con 1 fallo previo ajeno (gestión de cuentas); tsc y eslint sin errores. Revisado en `localhost:8000` en escritorio y móvil, con la ficha sobre datos de ejemplo no guardados. Pendiente aceptación del usuario |
| OPS-SIMPLE-02 | Una sola ficha de orden con «Qué falta para cerrar»; retirar `/work-orders/manage` | OPS-SIMPLE-01; continúa UI-OPS-05/06 | Implantado en local (fase 2), publicado el 23/12/2026 (PR 232) | Ninguna función perdida; URL antiguas redirigidas; costes ocultos sin `view-finance`. `OperationsSingleOrderPageTest` y pruebas de la pantalla antigua trasladadas a la ficha. Acceso: un comercial solo abre órdenes propias o de sus instalaciones, igual que en el listado; la pantalla retirada no lo comprobaba. Suite Laravel 22/12/2026: 1.877 pruebas, 1.761 superadas, 115 omitidas y 1 error previo ajeno (`StorePaymentTest`); interfaz 115 de 116, con 1 fallo previo ajeno (gestión de cuentas); tsc y eslint sin errores. Revisado en `localhost:8000` en escritorio y a 375 px, con datos de ejemplo no guardados. Pendiente aceptación del usuario |
| OPS-SIMPLE-03 | Un calendario que une Planificación, Agenda, calendarios individuales y visitas; menú nuevo | OPS-SIMPLE-01; continúa UI-OPS-08 | Implantado en la copia local el 23/12/2026, publicado el 23/12/2026 (PR 232); pendiente de aceptación del usuario. Calendario (día, semana, mes y lista, por persona), Tareas y panel «Hoy»; direcciones antiguas redirigidas. Prueba automática: mismas consultas con 10 que con 50 órdenes. Detalle en `docs/operations-simplification-review.md`, apartado 9 | Sin duplicados; consultas estables al crecer las órdenes; escritorio y móvil |
| OPS-SIMPLE-04 | Equipo y ajustes, horario rápido, edición de plantillas y nueva orden guiada | OPS-SIMPLE-03 | Implantado en la copia local (fase 4), 23/12/2026, publicado el 23/12/2026 (PR 232); pendiente de aceptación del usuario. Detalle en `docs/operations-simplification-review.md`, apartado 10 | Técnico configurable desde el menú; plantillas editables; textos ES/EN completos. `OperationsTeamSettingsTest`, `operations-team.test.mjs`. Suite Laravel 23/12/2026: 1.949 pruebas, 1.833 superadas, 115 omitidas y 1 error previo ajeno (`StorePaymentTest`); interfaz 127 de 128, con 1 fallo previo ajeno (gestión de cuentas); tsc y compilación sin errores |
| OPS-SIMPLE-05 | Confirmar avisos de capacidad, horario o datos incompletos también en visitas y actividades de CRM, conversión de oportunidades, visita desde presupuesto, ciclos de posventa y expedientes de ingeniería | OPS-SIMPLE-01 | Publicado el 23/12/2026 (PR 240); pendiente de aceptación del usuario. Detalle en `docs/operations-simplification-review.md`, apartado 11 | Confirmación con motivo auditado en cada flujo; solapes, ausencias, festivos y cualificación siguen bloqueando. `ScheduleWarningConfirmationTest` y `EngineeringDossierTest` |
| OPS-SIMPLE-06 | Obra de varios días que incluye un festivo | OPS-SIMPLE-01; decisión del usuario | Publicado el 23/12/2026 (PR 240). Decisión del usuario: un festivo en medio es un día sin trabajo, como un fin de semana; solo bloquea si el trabajo empieza o termina en él | `OperationsUnblockedPlanningTest` y `WorkOrderCrewTest` cubren el festivo intermedio, el inicial y el final |
| OPS-SIMPLE-07 | Cada acción sobre una orden exige poder abrirla: el técnico, solo las asignadas; el resto, las propias o de sus instalaciones; el administrador, todas | SEC-ASSIGN | Implantado en local, 23/12/2026, publicado el 23/12/2026 (PR 232) | `WorkOrderActionAccessTest`: 20 direcciones devuelven 403 sobre una orden ajena sin cambiar nada; comercial de la instalación, técnico asignado y administrador conservan el acceso. La API móvil ya lo comprobaba |
| OPS-SIMPLE-08 | El comercial reprograma las órdenes que puede abrir, sin cambiar técnico, vehículo ni instalación; la firma la recoge la persona asignada o un administrador; quien crea una orden puede abrirla | OPS-SIMPLE-07 | Implantado en local, 23/12/2026, publicado el 23/12/2026 (PR 232) | Decisión del usuario del 23/12/2026. `WorkOrderActionAccessTest`: fechas con aviso y confirmación, también en bloque; rechazo al cambiar técnico, vehículo o instalación; firma rechazada al comercial; quien crea la orden la abre y otro comercial no. La consulta de disponibilidad sigue siendo solo de administración: el comercial recibe los avisos al guardar |
| OPS-SIMPLE-09 | Al crear una orden, el desplegable de instalaciones y su búsqueda solo muestran las que la persona lleva o las de sus clientes; administración, todas | OPS-SIMPLE-08 | Implantado en local, 23/12/2026, publicado el 23/12/2026 (PR 232) | `WorkOrderActionAccessTest`: lo ofrecido coincide con lo que el servidor acepta al guardar; la búsqueda y un enlace con una instalación ajena no revelan su nombre |
| OPS-SIMPLE-10 | Varias personas en cada orden, con la función de cada una | OPS-SIMPLE-04 | Implantado en la copia local, 23/12/2026, publicado el 23/12/2026 (PR 232); requiere la migración `2026_12_23_120000_create_work_order_crew`; pendiente de aceptación del usuario | Todas quedan ocupadas y acceden a la orden; solo la persona responsable o administración cambia su estado y recoge la firma; historial de cambios. `WorkOrderCrewTest`, `operations-crew.test.mjs` |
| OPS-SIMPLE-11 | Mostrar el equipo y ocultar los controles de cierre en la aplicación móvil | OPS-SIMPLE-10 publicado | Pendiente. La API ya envía `crew` y `can_lead` y rechaza esas acciones a quien no es responsable | La aplicación enseña quién va y su función, y no ofrece cerrar ni firmar a quien no puede |
| OPS-SIMPLE-12 | Incluir en el equipo a personal sin usuario y a personas externas | OPS-SIMPLE-10 | Implantado en la copia local, 23/12/2026, publicado el 23/12/2026 (PR 232); requiere la migración `2026_12_23_150000_add_people_without_account_to_work_order_crew`; pendiente de aceptación del usuario. Detalle en `docs/operations-simplification-review.md`, apartado 10 | Nadie va a dos trabajos a la vez ni durante una ausencia; no reciben acceso; conservan el puesto al crear o retirar su usuario. `WorkOrderCrewTest`, `operations-crew.test.mjs`. Suite Laravel 23/12/2026: 1.955 pruebas, 1.839 superadas, 115 omitidas y 1 error previo ajeno (`StorePaymentTest`); interfaz 128 de 129, con 1 fallo previo ajeno (gestión de cuentas) |
| OPS-SIMPLE-13 | Registrar horas y coste de quienes van sin usuario | OPS-SIMPLE-12 | Implantado en la copia local, 23/12/2026, publicado el 23/12/2026 (PR 232); requiere la migración `2026_12_23_180000_add_people_without_account_to_time_entries`; pendiente de aceptación del usuario. Detalle en `docs/operations-simplification-review.md`, apartado 10 | Horas y coste por persona en la orden y en el margen, sin duplicar la factura de la subcontrata. `WorkOrderCrewTest`. Suite Laravel 23/12/2026: 1.956 pruebas, 1.840 superadas, 115 omitidas y 1 error previo ajeno (`StorePaymentTest`); interfaz 128 de 129, con 1 fallo previo ajeno (gestión de cuentas) |
| OPS-SIMPLE-14 | Pantalla para añadir y quitar los festivos de la empresa, por año | OPS-SIMPLE-06 | Publicado el 23/12/2026 (PR 242). Propone los nacionales comunes de cada ejercicio abierto y del año siguiente; los autonómicos, los locales y los traslados de domingo se añaden a mano | `HolidayCalendarTest` contrasta 2024, 2025 y 2026 con las resoluciones del BOE; administración puede cambiarlos y el resto solo verlos. Cargados en producción los nacionales de 2024 a 2027 |
| OPS-SIMPLE-15 | Proponer los festivos publicados: nacionales y autonómicos desde los datos abiertos del BOE, locales del municipio desde festivos.io | OPS-SIMPLE-14; migración `2026_12_24_090000_create_official_holiday_lists_table`; `OPS_HOLIDAYS_APPROVED` y el planificador de producción para la búsqueda diaria (`holidays:check`, 08:20), activados el 24/12/2026; es la única tarea programada. El planificador ya está encendido: cualquier otro permiso `*_APPROVED` que se active empezará a ejecutarse tras el siguiente despliegue | Publicado el 23/12/2026 (PR 244). Se busca con un botón y nada se añade sin aceptarlo. festivos.io no es fuente oficial (CC BY 4.0): sus días salen «por confirmar». Límite conocido: en Arán no se retira el festivo catalán que sustituye el propio | `PublishedHolidaysTest`: una tabla del BOE con otro formato se rechaza y se avisa; si una fuente falla, la otra sigue; solo administración |
| OPS-SIMPLE-16 | Festivos locales por centro de trabajo: cada persona tiene los del municipio de su almacén; cada trámite, los de su ayuntamiento; y se avisa si es festivo donde está la obra | OPS-SIMPLE-15; migración `2026_12_24_120000_scope_local_holidays_to_towns`; asignar el centro en cada ficha laboral | Publicado el 24/12/2026 (PR 246). El municipio sale de la ciudad y el código postal del almacén; sin centro asignado cuenta el almacén principal. La migración asigna el centro a quien ya lo tenía escrito a mano con el nombre o la ciudad de un almacén. El aviso de la obra usa festivos.io, no es oficial y no impide planificar. Límite: el domicilio del interesado (artículo 30.6 de la Ley 39/2015) no se suma al plazo, para avisar antes y nunca después | `PublishedHolidaysTest`: mismo día, bloqueado en Málaga y libre en Baena, en planificación, vacaciones, calendario y plazos |
| SEC-ASSIGN-FORMS | Los formularios de presupuestos y documentos de venta solo ofrecen y aceptan clientes e instalaciones propios, también al editar; el selector de cuentas contables oculta las cuentas a nombre de clientes ajenos; administración, todos | SEC-ASSIGN; OPS-SIMPLE-09 | Implantado en local, 23/12/2026, publicado el 23/12/2026 (PR 230) | `SalesFormAccessTest`: listas, enlaces con cliente, instalación u oportunidad ajenos, guardado y edición. Un documento conserva la instalación que ya tenía |
| SEC-ASSIGN-SALES | Listados, totales, fichas, PDF y acciones de documentos de venta limitados a los que la persona ha creado y los de sus clientes o instalaciones; administración, todos | SEC-ASSIGN-FORMS | Implantado en local, 23/12/2026, publicado el 23/12/2026 (PR 230) | `SalesDocumentAccessTest`: una prueba por acción (403 y nada cambia; quien lleva el cliente no recibe 403), listados y totales de Ventas, pedidos por servir, Facturación y Cobros y pagos, asistente, centro de acciones, seguimiento de cobro y retirada de documentos compartidos |
| SEC-ASSIGN-FINANCE | El perfil Comercial ya no trae `view-finance`, `manage-treasury` ni `manage-accounting`: Finanzas, Contabilidad, Bancos, Fiscal, Gastos, facturas de proveedor, Cobros y pagos y registrar cobros quedan para administración, el perfil Finanzas y quien lo reciba a título individual. El asistente y los avisos diarios siguen el mismo permiso | SEC-ASSIGN-SALES; decisión del usuario del 23/12/2026 | Implantado en local, 23/12/2026, sin publicar; al publicar se aplica con una migración reversible | `FinanceAccessTest`: toda página de esos permisos responde 403 al comercial, el menú no lleva a ninguna cerrada, perfiles y permisos individuales se conservan |
| SEC-FINANCE-SPLIT | `view-finance` también gobierna precios de compra, costes, edición del catálogo y de proveedores, alta de pedidos de compra con precios y presupuesto estimado del proyecto; el perfil Comercial los pierde con SEC-ASSIGN-FINANCE | SEC-ASSIGN-FINANCE | Descartado por decisión del usuario, 23/12/2026: el perfil Comercial se queda sin compras con precios ni edición del catálogo | Un permiso propio para costes y catálogo, independiente de las cuentas de la empresa, asignado a los perfiles que decida el usuario y con una prueba por pantalla |
| SEC-ASSIGN-PROJECTS | Quien puede consultar proyectos los ve todos, pero solo los modifican administración, el comercial y el técnico del proyecto y quien lleva a su cliente | SEC-ASSIGN; decisión del usuario del 23/12/2026 | Implantado con prueba en local, sin publicar: `RequireAssignedProject` en toda dirección de `manage-installations` sobre un proyecto (edición, cancelación, reapertura, borrado, personas, equipos, RMA y trámites municipales con sus documentos). La ficha ajena avisa de que es de solo consulta; facturas y ventas no enlazan a editar un proyecto ajeno. Un comercial que da de alta un proyecto sin responsable ni cliente propio queda como su comercial. «Sin referencia» solo lista los que cada persona puede completar. Los proyectos sin comercial, técnico ni cliente asignado solo los modifica administración. Postventa sigue su propia regla (SEC-ASSIGN-AFTERSALES). Fuera de esta regla: sincronizar la monitorización y anotar eventos de equipos | Un proyecto ajeno devuelve 403 en todas esas direcciones y se puede consultar; administración, comercial, técnico y quien lleva al cliente conservan el acceso (`ProjectIntakeAndStateTest`) |
| SEC-ASSIGN-AFTERSALES | Cada comercial ve y cambia solo la postventa de los proyectos que lleva y de los de sus clientes: incidencias, mantenimiento, instalaciones terminadas, equipos y garantías, contratos, calidad y mejoras, con sus recuentos, indicadores y selectores. Lo mismo en el panel de proyectos, el centro de acciones y el asistente | SEC-ASSIGN-PROJECTS; decisión del usuario del 23/12/2026 | Implantado en local, 23/12/2026, sin publicar: `AfterSalesAccess` en las listas y `RequireAssignedAfterSales` en las 25 direcciones que cambian un registro. Administración lo ve todo; los técnicos conservan su alcance (lo asignado a ellos o sin asignar); los perfiles Compras y Finanzas, sin acceso a Postventa, siguen decidiendo las mejoras y facturas que les tocan. La postventa de un proyecto sin comercial ni cliente propio solo la ven administración y técnicos. Las políticas de plazos (SLA) son comunes. Fuera de esta regla: previsión de repuestos de Compras y Analítica, que suman toda la empresa | `AfterSalesAccessTest`: sobre un proyecto ajeno cada dirección devuelve 403 sin cambiar nada y ninguna lista, recuento ni selector lo incluye; quien lleva el proyecto y administración conservan el acceso |
| PRJ-SERVICE-CAPACITY | Un comercial puede aprobar la próxima visita de los planes de sus proyectos: la capacidad y la carga se calculan con todo el equipo técnico, no con su propio usuario | SEC-ASSIGN-AFTERSALES | Implantado en local, 23/12/2026, sin publicar. Los planes ajenos cuentan como carga, sin mostrar cuáles son; el técnico sigue viendo solo su semana | `RecurringServiceCommitmentTest`: la visita se aprueba si cabe en la semana del equipo y se rechaza si otra visita la llena |

## ACC-SIMPLE — Simplificación de Contabilidad, 19/12/2026

Diagnóstico y fases en [accounting-simplification-review.md](accounting-simplification-review.md).
Decisión del usuario del 19/12/2026: ejecutar la fase 1. Sin cambios de datos,
migraciones ni rutas nuevas; las capacidades sin backend salen del menú y siguen
registradas (UI-SIDEBAR-02/03, UI-JOURNAL-07).

| ID | Elemento | Estado | Criterio de aceptación |
| --- | --- | --- | --- |
| ACC-SIMPLE-01 | Menú: «Contabilidad» abre el Resumen (sin sección «Resumen» aparte) y debajo cuatro destinos: Asientos (todos, borradores, revisión pendiente, periódicos, plantillas, reclasificación), Cuentas, Informes (balance, PyG, sumas y saldos, mayor, diario, terceros) y Ajustes (reglas de cuentas y cuentas por categoría e IVA) | Implementado en rama | `WorkspaceNavigationAuthorizationTest`; reclasificación solo con `correct-journal-entries`; revisión pendiente no aparece suelta en Empresa; sin pendientes visibles en el menú |
| ACC-SIMPLE-02 | Cabeceras sin los botones repetidos de configuración, revisión y reclasificación; fuera las pestañas «Importación», «Patrimonio» y «Flujos» y la entrada «Libros oficiales» | Implementado en rama | Las URL antiguas siguen respondiendo con su aviso de capacidad no disponible; no se enlazan |
| ACC-SIMPLE-03 | Migas y menú activo en reglas, revisión, reclasificación, plantillas, mapeos, terceros y ejercicio; sin migas duplicadas | Implementado en rama | `tests/frontend/workspace-navigation.mjs` (Resumen frente al módulo, mapeos, cierres, fichas de terceros) |
| ACC-SIMPLE-04 | Cierre mensual en el Resumen: tira de 12 meses, cerrar con controles y reabrir con motivo; enlace al cierre del ejercicio (`/company-fiscal`) solo con `manage-tax` | Implementado en rama (fase 2) | Mismas rutas y permisos (`manage-staff`); `AccountingTest` cubre cierre, bloqueo y reapertura auditada; `/accounting?area=management` redirige al Resumen |
| ACC-SIMPLE-05 | Textos de plantillas, mapeos, terceros y cierre en español con su versión inglesa en el catálogo; plantillas de sistema mostradas en español sin modificar datos; Debe/Haber en lugar de `debit/credit`; códigos técnicos de categoría ocultos | Implementado en rama | `i18n:check` sin textos contables pendientes (el chequeo global sigue fallando por otras áreas) |
| ACC-SIMPLE-06 | Categoría de gasto con cuenta fuera del grupo 6 (p. ej. 217) muestra su cuenta actual en el selector | Implementado en rama | El selector ya no aparece vacío; guardar conserva la cuenta |
| ACC-SIMPLE-07 | Botón manual «Sincronizar ahora» retirado de la interfaz | Implementado en rama | La sincronización sigue cada 5 minutos (`accounting:sync`); la ruta se conserva |
| ACC-SIMPLE-08 | Fase 2: `accounting/index.tsx` retirado. Saldos de terceros como pestaña de Informes (`ThirdPartyBalances`); mapeos de categoría e IVA en Ajustes (`/accounting/control?tab=mappings`, guardar solo con `manage-accounting`); filtro por categoría financiera en Asientos; URL antiguas redirigidas | Implementado en rama (fase 2) | `AccountingTest` (mapeos, terceros, mayor, cierre); `view=mappings` → Ajustes, `view=parties` → Informes, `entry=` → ficha del asiento; pendiente aceptación visual en `localhost:8000` |
| ACC-SIMPLE-09 | Fase 3: Cuentas › Plan contable reúne lista, gestión, ficha y usos. Panel lateral con saldo, debe/haber, cuenta padre, subcuentas, origen y «Dónde se usa» con sus registros; Editar, Subcuenta y Eliminar (solo cuentas propias sin uso ni hijas) con `manage-ledger-accounts`; búsqueda también por nombre de cliente o proveedor y filtro por apuntes. Retiradas `accounts.tsx`, `account.tsx` y `account-usage.tsx` | Implementado en rama (fase 3) | `AccountingControlTest` (panel, usos, redirecciones), `AccountingTest` (alta, edición, borrado, búsqueda por tercero); `/accounting/accounts/{id}`, `…/usage` y `mode=manage` redirigen; pendiente aceptación visual en `localhost:8000` |
| ACC-SIMPLE-10 | Fase 4: «Corregir» único en la ficha del asiento (cambiar cuentas o conceptos, anular con reversión o reclasificar por lotes, con el motivo cuando una vía no está disponible); formulario de asiento compacto con totales y descuadre en vivo y botón para cuadrar con el último apunte; avisos de revisión pendiente en el Resumen (`review` solo en `area=overview` con `view-finance`, solo criterios con avisos) | Implantado en local (sin publicar) | AccountingControlTest (Resumen con `review` y sin él fuera del Resumen); tsc, eslint, prettier, pint y catálogo i18n sin textos de contabilidad pendientes. Aceptación: ninguna acción nueva en servidor; las rutas y permisos de corrección, reversión y reclasificación no cambian |
Historial de COM-01A.2, CTRL-01, SYNC-LOCAL, REG-2026 y FIN-03.303 recuperado de
la copia local de develop: [roadmap-historial-develop-20261204.md](roadmap-historial-develop-20261204.md).

## TRM-01 — Trámites municipales de instalaciones: Ayuntamiento de Málaga, 13/12/2026

Módulo para preparar y seguir la documentación que se presenta ante los
ayuntamientos, empezando por Málaga. Se accede desde la ficha del proyecto o
instalación («Trámites municipales», `/installations/{id}/municipal-procedures`).
Cada trámite (`municipal_procedures`, con historial en
`municipal_procedure_events`) pasa por borrador → listo → presentado →
requerimiento → concedido/denegado, o se archiva. La app **no presenta** ante el
ayuntamiento: «presentado» registra el número y la fecha de entrada que obtiene
el usuario en la sede electrónica.

Impresos y normas consultados el 13/12/2026 en fuentes oficiales y citados en
`App\Support\MunicipalProcedures\MunicipalityCatalog`:

- Declaración responsable de obra: formulario GMU2089 (DROBRAS 1.1) de la
  Gerencia de Urbanismo; Anexo I.1 de la ordenanza de licencias, epígrafe 6.
- Bonificación del ICIO: Ordenanza Fiscal n.º 4, artículo 8.1.b (BOP
  08/04/2025), 95 % para fotovoltaica conectada a red, antes de finalizar la obra.
- Bonificación del IBI: Ordenanza Fiscal n.º 1, artículo 14; modelo 339 v.13;
  15 % durante 3 años, solo uso vivienda, tope anual del 33 % del coste; lo
  presentado después del 31 de enero cuenta para el ejercicio siguiente.

La comprobación distingue datos disponibles, datos que faltan en la app,
impedimentos (licencia en lugar de declaración, plazo vencido, uso no vivienda,
instalación obligatoria, municipio distinto), avisos y documentos que se aportan
fuera de la app. Solo se precargan datos reales: base sin IVA del presupuesto
aceptado y fecha de finalización de la instalación. El PDF es un expediente
preparatorio (datos para el impreso, memoria técnica descriptiva e índice de
documentación) con aviso expreso de que no sustituye al impreso oficial.

| Elemento | Estado | Criterio de aceptación |
| --- | --- | --- |
| Catálogo de Málaga, trámites, comprobación, estados e historial | Implementado en rama `claude/modulo-documentacion-ayuntamientos-266fbe`; migración aplicada en localhost y pendiente en producción; pendiente publicación | `MunicipalProcedureTest`: flujo completo con registro de entrada, duplicado rechazado, edificio protegido bloquea la declaración, ICIO bloqueado tras finalizar, regla del 31 de enero y límite de 3 años del IBI, municipio distinto bloqueado, trámite de otra instalación devuelve 404 |
| Expediente PDF preparatorio | Implementado en rama; acceso con `manage-installations` | El PDF se genera; los campos sin dato se imprimen «—», nunca se inventan |
| Permisos | Consulta con `view-installations`; crear, editar, cambiar estado y PDF con `manage-installations` | Un usuario sin gestión recibe 403 al modificar |
| Textos ES/EN | Catálogo actualizado para la página y las comprobaciones | `npm run i18n:check` sin cadenas pendientes de esta página |
| Impresos oficiales rellenos: modelo 339 V. 13 (IBI) y solicitud general V. 18 (ICIO) | Implementado en rama, 14/12/2026. Plantillas y fuentes en `resources/forms/README.md` | `MunicipalOfficialFormTest`: los campos se rellenan solo con datos de la ficha y del trámite; teléfono y correo (autorización expresa), IBAN, lugar, fecha y firma quedan en blanco; la documentación solo se marca si está adjunta; la empresa figura como representante solo si el trámite lo indica |
| Rellenar el GMU2089 (declaración responsable) | No disponible: se presenta únicamente con el formulario de la Sede Electrónica | Confirmar con la GMU si admite el impreso rellenado fuera de la Sede antes de mapear sus campos |
| Presentación telemática | No disponible; no hay integración con la sede electrónica de Málaga | Requiere certificado de representante y una vía de presentación autorizada; fuera de alcance |
| Documentos del trámite | Implementado en rama, 14/12/2026; migración `2026_12_14_090000_create_municipal_procedure_attachments` pendiente en producción | `MunicipalProcedureAttachmentTest`: disco privado con hash, un documento exigido adjunto pasa a «Disponible», duplicados y tipos no admitidos rechazados, alta y baja en el historial, trámite archivado sin cambios, descarga solo con `manage-installations` |
| Listado general y avisos de plazos | Implementado en rama, 14/12/2026: `/municipal-procedures`, centro de acciones y recordatorio diario `crm:send-reminders` | `MunicipalProcedureDeadlineTest`: requerimiento con su fecha, IBI antes del 31 de enero e ICIO antes de la fecha programada de la instalación; sin fecha real no se muestra plazo |
| Clase de suelo y protección por consulta automática | No disponible; se declaran a mano | Consulta al planeamiento o informe urbanístico; mientras tanto la declara el usuario y bloquea si exige licencia |
| Datos de legalización en la instalación (CUPS, CAU, CIE y puesta en funcionamiento) | Implementado en rama, 14/12/2026; migración `2026_12_14_120000_add_legalisation_to_installations` pendiente en producción | `MunicipalProcedureFilingTest`: CUPS y CAU con letras de control, los trámites de IBI editables se completan solo donde están en blanco y queda en el historial; aviso si la fecha del trámite no coincide con la del CIE |
| Modelo de representación | Implementado en rama, 14/12/2026: Mod. 500 V. 15 (ICIO e IBI) y Mod. 010 (declaración responsable) | `MunicipalProcedureFilingTest`: solo se ofrece si presenta la empresa; contacto, fecha y firmas en blanco. Pendiente confirmar con la Gerencia que sigue admitiendo el Mod. 010, de 2014 |
| Paquete ZIP para presentar | Implementado en rama, 14/12/2026 | `MunicipalProcedureFilingTest`: orden de la documentación, el documento firmado sustituye al generado, `LEEME.txt` indica lo que falta o está sin firmar y no se crea si falta un archivo en el almacenamiento |
| Ahorro estimado de las bonificaciones | Implementado en rama, 19/12/2026: en la ficha del trámite y en el expediente PDF. ICIO: 3,8 % de la base y 95 % de bonificación (Ordenanza Fiscal n.º 4, artículos 4.3 y 8.1.b, texto de malaga.eu revisado el 19/12/2026). IBI: 15 % de la cuota durante los ejercicios aún alcanzables, con tope anual del 33 % del coste | `MunicipalProcedureFollowUpTest`: sin presupuesto o sin cuota del recibo no se estima nada; si la bonificación no procede no se muestra importe; después del 31 de enero se pierde el ejercicio en curso; se aplica el tope del 33 %. Pendiente comprobar el tipo contra el texto consolidado de 2025 |
| Plazo del requerimiento en días hábiles y escrito de contestación | Implementado en rama, 19/12/2026; migración `2026_12_19_090000_add_requirement_and_signature_requests_to_municipal_procedures` pendiente en localhost y en producción. 10 días hábiles por defecto desde el día siguiente a la notificación, sin sábados, domingos ni festivos del calendario laboral de RR. HH.; se puede indicar la fecha que fije el propio escrito | `MunicipalProcedureFollowUpTest`: el festivo se descuenta, avisa si un año no tiene festivos cargados y el escrito relaciona solo los documentos adjuntados después del requerimiento, con lugar, fecha y firma en blanco |
| Firma del titular por enlace | Implementado en rama, 19/12/2026: enlace de 14 días por correo o para copiar; el titular descarga el impreso y el modelo de representación rellenos y sube los PDF firmados, que se adjuntan al trámite. La app no firma: firma a mano o con su certificado | `MunicipalProcedureFollowUpTest`: un enlace nuevo sustituye al anterior, solo admite PDF y un archivo por documento, queda en el historial y se completa al recibirlos todos; caducado o anulado da 410; sin gestión, 403; solo en borrador, listo o requerimiento. El envío por correo exige un transporte real (en localhost está en `log`) |
| Firma electrónica dentro de la app | No disponible | Requiere un prestador de firma o la integración con AutoFirma/Cl@ve y su validación; mientras tanto el titular sube el PDF firmado |
| IBAN para la domiciliación del IBI | No se guarda deliberadamente | Se rellena directamente en el modelo 339 |
| Otros ayuntamientos | No disponible | Añadir la entrada en `MunicipalityCatalog` con sus impresos y normas revisados en fuente oficial |
| Tasa urbanística y epígrafe de la declaración | No disponible; el PDF no calcula tasas | Confirmar con la GMU el epígrafe y la tasa aplicables a autoconsumo antes de automatizarlos |

## INV-MERMAS — Registro de mermas y bajas de existencias, 04/12/2026

Carencia detectada: una placa solar rota no tenía dónde registrarse. El ajuste
manual restaba stock sin motivo, evidencias ni valor, y el almacén «no
utilizable» apartaba el material sin forma de darlo de baja. Contablemente las
compras se cargan a la cuenta 600 (método administrativo); por eso la rotura no
exige un asiento inmediato y su efecto llega con la variación de existencias del
cierre (ACC-PGC.04). Lo que faltaba era el justificante documental de cada merma.

| ID | Alcance | Estado | Dependencias | Criterio de aceptación |
| --- | --- | --- | --- | --- |
| INV-MERMAS.01 | Registro: producto, cantidad, nº de serie, motivo, responsable, instalación, fecha, descripción y fotos/parte. El material pasa a un almacén no utilizable con el movimiento `quarantine` o, si ya está allí, se registra sin otro movimiento | Implementado en rama; pendiente publicación | `StockLedger`, almacenes `is_usable`, series | No se puede entregar ni consumir desde cuarentena; las mismas unidades no se asignan a dos mermas abiertas |
| INV-MERMAS.02 | Decisión: baja definitiva (`write_off`, series en `written_off`, referencia del gestor RAEE) o devolución al stock (`quarantine_release`) con observaciones | Implementado en rama; pendiente publicación | INV-MERMAS.01 | Sin al menos una evidencia no hay baja; por encima de `purchase_settings.write_off_approval_threshold` (300 € por defecto) solo puede darla de baja quien tenga `approve-stock-write-offs`, y queda registrado quién la aprobó; la documentación de una merma resuelta no se borra |
| INV-MERMAS.03 | Registro por periodo en Inventario › Mermas con filtros, totales por estado, recuperado por reclamaciones y exportación CSV para la asesoría | Implementado en rama; pendiente publicación | INV-MERMAS.01 | Valor al `cost_price` del producto en el momento del registro; sin coste se muestra «Sin coste», nunca 0 € |
| INV-MERMAS.04 | Reclamación a proveedor, transportista o aseguradora: referencia, estado, importe reclamado y recuperado | Implementado en rama (solo datos) | — | El importe recuperado exige reclamación aceptada; no genera asiento |
| INV-MERMAS.05 | Asientos: indemnización recibida (440/778), abono de proveedor, deterioro de material con valor residual (693/39x) e incorporación de las bajas a la variación de existencias | Pendiente | ACC-PGC.04, criterio de valoración UI-SUP-10 y validación de la asesoría | Asiento propuesto y revisable, nunca automático sin aprobación; el inventario final excluye las unidades dadas de baja |
| INV-MERMAS.06 | Umbral de aprobación editable en la configuración de compras | Pendiente | Pantalla de configuración de compras | Cambio auditado; hoy solo se modifica en base de datos |

Verificación: `StockWriteOffTest` (cuarentena, series, evidencia obligatoria,
aprobación por umbral, devolución al stock, doble asignación, registro, CSV y
reclamaciones) y regresión de inventario, recuentos y suministro; typecheck,
lint, catálogo bilingüe y build. Requiere ejecutar la migración
`2026_12_04_120000_create_stock_write_offs` en producción y crear al menos un
almacén no utilizable («Material dañado»).

## ACC-PGC-01 — Subcuentas de clientes y proveedores conforme al PGC, 20/12/2026

Cuadro de cuentas: PGC (RD 1514/2007, texto consolidado BOE de 21/12/2024, con la
modificación del RD 1/2021) importado completo en `ledger_accounts` (grupos,
subgrupos y cuentas de 2 a 5 dígitos).

| ID | Alcance | Estado | Verificación y aceptación |
| --- | --- | --- | --- |
| ACC-PGC-01.1 | Número de cliente y de proveedor (`account_number`, único, 1–99.999) propuesto y editable en los formularios; da las subcuentas de 8 dígitos: cliente 718 → 43000718; proveedor 718 → 40000718 (mercaderías) y 41000718 (servicios y gastos). Se crean solas al dar de alta, con el nombre del tercero y su cuenta padre (4300, 4000, 4100). Un número con apuntes ya no se puede cambiar | Implantado en local (sin publicar) | ThirdPartyAccountsTest; AccountingControlTest; SupplierAccountingIntegrityTest |
| ACC-PGC-01.2 | Contabilización automática: facturas emitidas y recibidas, gastos y cobros usan la subcuenta del tercero sin confirmar nada en la factura; si un tercero no la tiene, se crea al contabilizar. Anticipos en 438/407 + número, creados con el primer anticipo. El bloque de cuentas de cada factura queda plegado y es opcional | Implantado en local (sin publicar) | ThirdPartyAccountsTest; CollectBeforeInvoiceTest |
| ACC-PGC-01.3 | Terceros existentes: `php artisan accounting:third-party-accounts` (vista previa) y `--apply`: asigna número (conserva el que ya traía la subcuenta: 43000007 → 7, 400000000711 → 711), crea las subcuentas y traspasa con un asiento de ajuste por tercero el saldo de sus subcuentas antiguas y la parte de 430/4300, 400/4000 y 410/4100 atribuida por sus documentos. Los cobros, pagos y abonos posteriores de documentos antiguos se aplican ya a la subcuenta nueva. No modifica asientos contabilizados; las cuentas antiguas siguen activas para poder anularlos y, si vuelven a tener saldo, basta con repetir el comando | Implantado; ejecutado en la base local | ThirdPartyAccountsTest. Producción: ejecutar primero sin `--apply` y revisar |
| ACC-PGC-01.4 | Solo las cuentas de 8 dígitos admiten apuntes; las de otra longitud agrupan o son de la numeración anterior. Cada cuenta del cuadro sin subcuentas tiene ya la suya (629 → 62900000, 700 → 70000000, 472 → 47200000) y lo que no tiene tercero, banco o detalle propio va a la general (430 → 43000000 «Clientes varios», 400 → 40000000, 410 → 41000000, 572 → 57200000). Las antiguas conservan su número (5720001 → 57200001). Un código corto escrito a mano se completa con ceros si no hay varias subcuentas. En una cuenta que no admite apuntes solo se puede anular lo ya apuntado o vaciar su saldo. El plan contable suma las subcuentas en su cuenta. `php artisan accounting:grouping-accounts` (vista previa) y `--apply` traspasan los saldos con un asiento e informan de los códigos en conflicto sin moverlos. Base normativa: el art. 2 del RD 1514/2007 no hace vinculantes la numeración ni los movimientos; los 8 dígitos son un criterio de la empresa (21/12/2026) | Implantado en local (sin publicar) | GroupingAccountsTest. Producción: ejecutar después de `accounting:third-party-accounts`, primero sin `--apply` |
| ACC-PGC-01.5 | Empleados (460/465), proveedores de inmovilizado (523) y bancos (572) con 8 dígitos: 465000000718 → 46500718; las altas nuevas proponen ya 8 dígitos | Implantado en local (sin publicar) | GroupingAccountsTest; ExpenseTest; ExpenseCapitalizationTest; BankingTest |

## FIN-NUM-01 — Numeración de facturas recibidas al cierre, 23/12/2026

| ID | Alcance | Estado | Verificación y aceptación |
| --- | --- | --- | --- |
| FIN-NUM-01.1 | Las facturas de proveedor, sus rectificativas y los gastos se registran sin número interno, en cualquier orden. Mientras tanto se muestran como «S/ fra.» y el número del proveedor (o «Pendiente de numerar» si no lo tienen); la contabilidad no cambia | Implantado en local (sin publicar) | ReceivedInvoiceNumberingTest; PurchaseTest; ExpenseTest |
| FIN-NUM-01.2 | Al registrar la presentación del 303 original de un trimestre se numeran sus documentos por fecha de factura (series EXP, FR y AR). El trimestre es el del libro de IVA: fecha de registro o, si falta, de expedición. Un trimestre posterior espera a los anteriores sin presentar que aún tengan documentos sin número. Las facturas con diferencias sin aprobar esperan | Implantado en local (sin publicar) | ReceivedInvoiceNumberingTest, en SQLite y PostgreSQL 18 |
| FIN-NUM-01.3 | El cierre del ejercicio numera por fecha todo lo que quede. El número asignado es definitivo: reabrir el ejercicio no lo cambia. Asignaciones y retiradas quedan en auditoría | Implantado en local (sin publicar) | ReceivedInvoiceNumberingTest |
| FIN-NUM-01.4 | Documentos numerados antes de este cambio: `php artisan invoices:release-numbers` (vista previa) y `--apply` retiran el número solo en ejercicios abiertos y trimestres sin liquidar, para darlo por fecha al cierre | Comando disponible; aplicarlo requiere decisión, en local y en producción | ReceivedInvoiceNumberingTest |

## FIN-EXPCAT-01 — Categorías de gasto propias y subcuentas numeradas desde el final, 23/12/2026

| ID | Alcance | Estado | Verificación y aceptación |
| --- | --- | --- | --- |
| FIN-EXPCAT-01.1 | Contabilidad › Ajustes › «Categorías de gasto e IVA»: crear, renombrar, desactivar y asignar cuenta a cada categoría; la cuenta puede ser una existente o una subcuenta nueva (`manage-accounting`; abrir cuentas exige además `manage-ledger-accounts`). Auditado. El cambio de cuenta no afecta a lo ya contabilizado | Implantado en local (sin publicar) | ExpenseCategoryManagementTest; creación y edición probadas en pantalla |
| FIN-EXPCAT-01.2 | Las subcuentas se numeran desde el último dígito (628 → 62800001, 62800002…), también en la propuesta de «Subcuenta» del plan contable. Clientes y proveedores conservan su propio número y no tienen propuesta | Implantado en local (sin publicar) | ExpenseCategoryManagementTest |
| FIN-EXPCAT-01.3 | 62810000 → 62800001 y 62910000 → 62900001 cambiando el código de la misma cuenta, sin asientos: sus apuntes la siguen | Aplicado en datos en local y en producción (23/12/2026, auditado como `ledger_account_renumbered`); la migración `2026_12_23_200000` lo repite en instalaciones nuevas y no hace nada donde ya está | Producción: mismos 285 apuntes y 98 asientos; saldos 358,69 y 27,36 |
| FIN-EXPCAT-01.4 | Los siete nombres originales pasan a español en la base (`2026_12_23_201000`), sin tocar los editados a mano | Implantado en local (sin publicar) | Al editar se ve el mismo nombre que en la lista |
| FIN-EXPCAT-01.5 | Eliminar una categoría sin uso | No disponible: se desactiva | Solo si ningún gasto, regla o nota de gasto la usa |

## PERF-STORE — Catálogo de la tienda, 23/12/2026

La aplicación está en Fráncfort (`eu-central-1`) y la base en Irlanda (`eu-west-1`): cada consulta
cuesta unos 21 ms aunque no haga nada. Medido en producción el 23/12/2026. Lo de las regiones
sigue pendiente en `PERF-DB-01`.

| Código | Carencia | Depende de | Estado | Criterio de aceptación |
| --- | --- | --- | --- | --- |
| PERF-STORE-01 | El catálogo de la tienda repetía consultas por cada artículo y formato (68 con 7 artículos) | — | Corregido con prueba y publicado el 23/12/2026 (PR 236): de unos 2 s a unos 1,3 s | El número de consultas no crece con los artículos publicados |

## SEARCH-01 — Búsquedas y errores propios de PostgreSQL, 21/12/2026

| ID | Elemento | Estado | Criterio de aceptación |
| --- | --- | --- | --- |
| SEARCH-01 | Los buscadores dan lo mismo con o sin mayúsculas y con o sin tildes («cordoba» encuentra «Córdoba»), también en PostgreSQL (producción y local) | Implementado en rama (21/12/2026), sin publicar | `LIKE` distingue mayúsculas en PostgreSQL y no en SQLite, por eso las pruebas no lo detectaban. Todas las búsquedas escritas por personas usan `whereSearch`/`orWhereSearch` (`App\Support\SearchText`), sin extensiones ni migraciones; «%» y «_» se buscan tal cual y la «ñ» equivale a «n». Siguen con `LIKE` los prefijos de cuentas y numeraciones, los textos internos y el teléfono de la API móvil (solo dígitos). `GlobalSearchTest`, `BankingTest` y `CaseInsensitiveSearchTest`, que impide volver a usar `LIKE` en búsquedas libres. |
| SEARCH-02 | Errores que solo aparecían en PostgreSQL | Implementado en rama (21/12/2026), sin publicar | (1) Los ajustes de la tienda y del CRM se guardan siempre en la fila 1, que es la que se lee; antes podían crearse en otra y no aplicarse. (2) La API móvil responde 422, y no 500, a un `client_uuid` mal formado. (3) La eficacia de un plan correctivo no cuenta el ciclo de partida: la fecha de corte en UTC se compara en la hora de la aplicación. (4) Existencias › Necesidades recibe reservado y consumido como números. |
| SEARCH-03 | Batería completa en PostgreSQL | Verificado en local (21/12/2026) | 1.563 pruebas sin fallos en SQLite y en PostgreSQL 18 desechable; antes 50 no pasaban en PostgreSQL, por los errores de SEARCH-02, por datos de prueba o por el nombre de la base, que debe terminar en `_test`. Pendiente: ejecutar también PostgreSQL en la integración continua, que hoy solo usa SQLite. Pendiente: comprobar en producción si `store_settings` o `crm_settings` tienen filas con id distinto de 1. |

## ECOM-01 — Tienda «Suministros Arevantes» con Lunar, 15/12/2026

Propuesta y decisiones en [ecommerce-lunar-plan.md](ecommerce-lunar-plan.md).
Estado: plan aprobado el 15/12/2026; fases 0–5 publicadas en producción
(PR #199). El 19/12/2026 se apagó el escaparate en producción
(`STORE_ENABLED=false`: estaba encendido sin artículos, entrega ni pago) hasta
la apertura; la fase 6 está en preparación. Escaparate local en
localhost:8000/tienda.
Fuente de verdad: Arevantes para artículo, stock, IVA, cliente (`Person`),
documentos fiscales, cobros y contabilidad; Lunar para carrito, *merchandising*
y precio web. Redsys, `ecommerce.arevantes.com`, panel de Lunar, B2C y B2B en
península y Baleares, tarifas propias y recogida, cuenta y compra como invitado.
Bloqueos conocidos: colisión de la tabla `permissions` con spatie (renombrar
antes de migrar); factura simplificada de venta inexistente (fase fiscal en la
rama fiscal unificada); textos legales, claves de Redsys y DNS a cargo del usuario.
Criterio de aceptación por fase en el anexo. Nada publicado.

Implantado (fases 0 y 1, detalle en el §8 del anexo):
- Lunar 1.5 sin tocar paquetes existentes; tablas de spatie con prefijo `lunar_`;
  telemetría desactivada; *bindings* de rutas de Lunar retirados; `Gate::after`
  de Lunar limitado a `Staff`; tienda tras `STORE_ENABLED` (apagada por defecto).
- Panel `/lunar` con la sesión de Arevantes: permisos `manage-store-catalog`,
  `manage-store-orders` y `manage-store-settings` (solo perfil administrador)
  generan el `Staff` enlazado; revocar cierra el panel. Enlace «Tienda online».
- Área «Tienda Suministros Arevantes» en el artículo; publicar/retirar desde la
  ficha de suministros con bloqueos (área, activo, tipo producto, control de
  stock, SKU, IVA). SKU, IVA y stock siguen a Arevantes; el panel no los edita.
- Stock web = disponible de los almacenes `STORE_WAREHOUSES` (entero hacia
  abajo), por eventos y `store:sync` (programado solo con `STORE_STOCK_SYNC_APPROVED`).

Verificación: 17 pruebas de tienda (126 aserciones) en SQLite y PostgreSQL; suite
completa en SQLite sin fallos propios (3 por ejecución concurrente, pasan solas);
en PostgreSQL quedan 5 fallos que también fallan sin estos cambios (decimales,
búsqueda y transacción abortada en `MobileInstallationWriteTest`); migrar,
revertir y volver a migrar limpio en PostgreSQL (se corrigió el `down()` de la
migración de Lunar `fix_last_four`); tsc, ESLint y `vite build` correctos.

Fase 2 (15/12/2026, diseño propuesto y aprobado): escaparate, ficha, carrito,
checkout sin pago y cuentas de comprador (guard `store`), detalle en el §9 del
anexo. Verificación: 11 pruebas nuevas (`StorefrontTest`), tipos, lint,
catálogo de traducciones de la tienda completo y `vite build`.

Fase 3 (15/12/2026): pago con Redsys (redirección firmada HMAC_SHA256_V1,
notificación en línea verificada e idempotente, retorno OK/KO, Bizum opcional y
devolución desde el panel de Lunar por la API REST) y, al confirmarse el pago,
pedido de venta de Arevantes con cliente y reserva en cola con reintentos; sin
stock libre en un almacén de la tienda queda «pendiente de stock». Detalle en el
§10 del anexo. Verificación: 8 pruebas nuevas (`StorePaymentTest`), 36 de tienda
en SQLite y PostgreSQL, migración reversible en PostgreSQL.

Cambio de criterio (15/12/2026, usuario): sin selector Particular/Empresa. El
tipo de cliente lo decide la cuenta: quien se registra como empresa queda en
«Particulares» con la solicitud en revisión, y el personal concede el acceso
metiendo al cliente en el grupo «Empresas» del panel de Lunar. Con acceso de
empresa ve precios sin IVA y Lunar le aplica los precios y descuentos de ese
grupo en catálogo y carrito; el checkout exige razón social y NIF. Invitados y
particulares, precios con IVA. Verificación: 38 pruebas de tienda.

Fase 4 (15/12/2026): factura y cobro en Arevantes. Al confirmarse el pago, el
pedido de venta se factura con sus mismas líneas, se registra el cobro de Redsys
(clave de idempotencia derivada de la transacción, 572 contra 438) y la factura
se emite al momento, porque el IVA se devenga con el cobro anticipado (art.
75.Dos LIVA). Particulares: factura simplificada, serie WEBS (título «Factura
simplificada»), hasta `STORE_SIMPLIFIED_INVOICE_LIMIT` (3.000 €). Empresas y
particulares que dan su NIF: factura completa, serie WEB. Por encima del límite
sin NIF queda un borrador cobrado y el enlace del pedido lo indica: el personal
completa el NIF y lo emite. La emisión es la misma que la de la pantalla de
ventas (servicio `SalesDocumentIssuer`: numeración, identidad fiscal, asiento,
PDF archivado con huella). Devolución total desde el panel de Lunar →
rectificativa emitida. Las series WEB y WEBS se crean para cada ejercicio y se
copian al abrir uno nuevo. Corregido de paso: con «Recogida en almacén» el pago
fallaba porque la dirección no tenía municipio. Verificación: 42 pruebas de
tienda en SQLite y PostgreSQL; la factura web entra en el libro de IVA
repercutido y cuadra con el diario.

Fase 5, primera tanda (15/12/2026): operación desde Arevantes.
- «Pedidos web» (Almacén → Pedidos web, permiso `manage-store-orders`): cada
  pedido pagado con su pedido de venta, reserva, factura y entrega, en pestañas
  «Requieren atención», «Por preparar», «Enviados o recogidos» y «Todos». La
  atención incluye pedidos sin pasar a Arevantes, errores, falta de stock,
  factura sin emitir y devoluciones parciales.
- La preparación y la expedición son las de siempre (albarán del pedido de
  venta). Al quedar entregado, el pedido de Lunar pasa a «Enviado» y el cliente
  lo ve en «Mi cuenta».
- Avisos en la campana a quien gestiona la tienda: pedido sin stock libre,
  factura que necesita NIF, pedido que no pudo pasar a Arevantes y solicitud de
  cuenta de empresa.
- Panel de Lunar con la apariencia de Arevantes: tipografía, escala verde de
  los temas claro y oscuro, logo, barra lateral, modo elegido en Arevantes,
  estados de pedido en castellano y acceso «Volver a Arevantes».
- Comprobado en local con una compra real en el sandbox de Redsys (tarjeta de
  pruebas, 3DS): factura WEBS-2026-00001 emitida y cobrada. En local, Redsys no
  devuelve al cliente ni notifica a `http://localhost`; la confirmación de esa
  operación autorizada se pasó con la clave de pruebas. En producción llega por
  la notificación firmada.
Verificación: 45 pruebas de tienda.

Fase 5, segunda tanda (15/12/2026):
- Reserva repartida: si ningún almacén de la web cubre el pedido entero pero
  entre todos sí, se reserva en varios (primero el de recogida). Si ni así, no se
  reserva nada y queda «pendiente de stock». «Pedidos web» muestra los almacenes.
- Correo al comprador cuando se le concede la cuenta de empresa, una sola vez
  (`store:notify-business-access`, cada cinco minutos solo con
  `STORE_CUSTOMER_MAIL_APPROVED`).
- API móvil v1, aditiva y de solo lectura: `GET /store/web-orders` y
  `GET /store/web-orders/{order}` con líneas y reservas por almacén (permiso de
  pedidos de la tienda; OpenAPI actualizado).
- «Resumen del mes» (`/store/web-orders/summary`): ventas facturadas (base, IVA,
  ticket medio, simplificadas y abonos), por tipo de cliente y entrega, artículos
  más vendidos y cobros de la pasarela por día con lo conciliado y lo pendiente
  en Bancos. La conciliación sigue siendo cobro a cobro en Bancos.
Verificación: 49 pruebas de tienda; migración probada en PostgreSQL.

Escaparate adaptable y con la marca de Arevantes (15/12/2026): logotipo
unificado de la plataforma, colores de Arevantes, cabecera compacta y fija en
móvil, filtros en franja hasta escritorio y rejillas por tamaño en catálogo, ficha,
carrito y pedido. Comprobado a 375, 768 y 1440 px sin desbordes.

ECOM-01-UI — Integrar la gestión de la tienda en Arevantes, por etapas. Hoy el
panel de Lunar se parece a Arevantes pero es otra aplicación: menú lateral propio
con secciones técnicas (canales, monedas, idiomas) arriba, sin la barra superior
de Arevantes (búsqueda global, avisos, acción rápida, empresa y ejercicio),
usuario abajo, pestañas en píldora, tablas y filtros de Filament, escritorio con
otros gráficos y rótulos en mayúsculas de palabra («Grupos De Clientes»).
Criterio de cada etapa: quien gestiona la tienda no percibe cambio de aplicación
en la parte terminada y no se pierde ninguna función de Lunar.
- Etapa 1, marco común (implantada en local, pendiente de publicar). Las
  pantallas de Lunar se abren en `/store/admin/…` dentro del marco de Arevantes:
  menú lateral, barra superior, empresa, ejercicio y usuario son los de
  Arevantes, y el panel incrustado oculta su menú y su barra. En «Almacén y
  compras» hay una sección «Tienda online» (pedidos web, resumen del mes,
  pedidos, clientes y descuentos con `manage-store-orders`; artículos,
  colecciones y marcas con `manage-store-catalog`). Las secciones técnicas
  (grupos de clientes, canales, monedas, idiomas, tipos de producto, atributos,
  opciones, etiquetas, impuestos, personal y actividad) pasan a «Configuración de
  la tienda», solo con `manage-store-settings`. 190 rótulos de Lunar en
  castellano normal (`lang/vendor/lunarpanel/es`). Abrir `/lunar/…` fuera del
  marco lleva a su pantalla en `/store/admin/…`. Seguridad: el panel no pasaba
  por las cabeceras de Arevantes y podía enmarcarse desde cualquier sitio; ahora
  solo Arevantes puede enmarcarlo (`X-Frame-Options: SAMEORIGIN`,
  `frame-ancestors 'self'`) y el resto de páginas sigue en `DENY`.
  Verificación: pruebas de tienda y navegación, y comparación de
  `/store/admin/orders` con `/sales` a 1440 y 375 px. Queda para la etapa 2: el
  contenido del panel (cabecera, pestañas, tablas, filtros) aún usa las piezas de
  Filament; en móvil el menú de Arevantes es el de su experiencia móvil.
- Etapa 2, piezas de página (implantada en local, pendiente de publicar). El
  tema del panel (`resources/views/store/panel-theme.blade.php`) aplica a las
  piezas de Filament los valores de Arevantes medidos en `/sales` y tomados de
  `billing.css` y `app.css`, en claro y oscuro: ruta 11 px, título 30 px,
  pestañas subrayadas a la izquierda, tabla en tarjeta con cabecera gris y filas
  con línea fina, insignias de estado de facturación (estados de pedido en
  ámbar, azul y verde con el mismo significado), botón principal verde de
  Arevantes, acciones secundarias de contorno y campos con su borde y radio.
  «Crear cliente» en vez de «Crear Cliente», y 26 textos que el castellano de
  Lunar no traía (pestañas de productos, cupones, imágenes…) ya traducidos.
  Verificación: listado y ficha de pedidos, clientes y productos comparados con
  `/sales` a 1440 y 375 px, en claro y oscuro. Sigue siendo de Filament (se
  resuelve en las etapas 3 y 4): la ficha del pedido y del artículo conservan su
  distribución (columna lateral, navegación por secciones a la derecha) y los
  filtros se abren en un desplegable en vez de la fila de filtros de
  facturación; el cambio de claro a oscuro en Arevantes se aplica al panel al
  recargar.
- Etapa 3, operación diaria nativa (implantada en local, pendiente de publicar).
  Ficha del pedido web en Arevantes (`/store/web-orders/{id}`, enlazada desde la
  lista): artículos y totales, cobros y devoluciones, preparación por almacén,
  pedido de venta, factura y rectificativa, y cliente y entrega. Acciones con
  `manage-store-orders`: cambiar el estado (el que ve el cliente; sin correos,
  como en Lunar, que no tiene ninguno configurado) y devolver dinero por la
  pasarela con importe, motivo y confirmación expresa; la devolución sigue el
  mismo camino que en Lunar (Redsys registra la devolución y, si es total, se
  emite la rectificativa). «Clientes de la tienda» (`/store/customers`):
  compradores con NIF, contacto, pedidos e importe, filtros (piden cuenta de
  empresa, empresas, particulares) y búsqueda; conceder y retirar la cuenta de
  empresa. El aviso por correo sale al conceder, una sola vez, y solo con
  `STORE_CUSTOMER_MAIL_APPROVED` (la tarea cada cinco minutos queda para lo que
  se conceda desde el panel de Lunar y ahora también respeta esa aprobación).
  El escritorio de Lunar lleva a «Resumen del mes». Verificación: pruebas del
  recorrido completo (ficha, estado, devolución rechazada por importe o sin
  confirmar y devolución total con su rectificativa; conceder sin y con correo;
  permisos) y revisión en el navegador. La ficha completa del cliente
  (direcciones) y la lista de pedidos de Lunar siguen en el panel.
- Etapa 4, catálogo y precios nativos (implantada en local, pendiente de publicar).
  En la ficha del artículo, bloque «Tienda online»: precio web y precio de
  empresa sin IVA (vacío = paga el precio web) y colecciones en las que aparece;
  «Textos e imágenes web» abre la ficha de Lunar dentro de Arevantes.
  «Promociones de la tienda» (`/store/discounts`, permiso de pedidos de la
  tienda, como en Lunar): descuentos automáticos por porcentaje o importe fijo,
  para particulares, empresas o ambos, opcionalmente limitados a colecciones,
  con compra mínima, fechas y máximo de usos; «Terminar» cierra la promoción sin
  borrarla. El carrito muestra el descuento aplicado y la base ya descontada, y
  el pedido de venta recoge el porcentaje de descuento de cada línea (el total
  sigue siendo el cobrado). Verificación: prueba de principio a fin (precios,
  colección, promoción del 10 % limitada a la colección, carrito, pago y pedido
  de venta con el descuento; validaciones y permisos) y revisión en el
  navegador. Siguen en el panel: crear colecciones y marcas, textos e imágenes,
  cupones y condiciones avanzadas de descuento (enlace «Avanzado»).
- Pendiente (etapa 4): cupones en el escaparate. Depende de decidir si se quieren
  códigos de cupón → campo de cupón en el carrito y en el checkout; hasta
  entonces solo se crean promociones automáticas desde Arevantes.
- Etapa 5, retirada del panel para el día a día (implantada en local, pendiente
  de publicar). `/lunar` y `/store/admin/*` solo se abren con «Administrar la
  tienda online» (`manage-store-settings`); los permisos de pedidos y de catálogo ya
  no dan acceso al panel ni crean cuenta «staff». Nuevas pantallas en Arevantes:
  «Artículos de la tienda» (`/store/products`: publicados, retirados, precio web
  y de empresa, stock web y colecciones, con enlace a la ficha) y «Colecciones»
  (`/store/collections`: crear, renombrar y borrar solo si está vacía). En la
  ficha del artículo, nombre y descripción web e imágenes (añadir, principal,
  quitar). El menú diario deja de enlazar al panel; los enlaces «Ver en el panel»
  solo aparecen a quien lo administra; el aviso de petición de cuenta de empresa
  lleva a «Clientes de la tienda». «Configuración de la tienda» reúne el panel
  completo (pedidos, artículos y clientes en Lunar, árbol de colecciones, marcas
  y descuentos avanzados). La búsqueda de clientes y artículos no distingue
  mayúsculas también en PostgreSQL. Verificación: pruebas de acceso (pedidos y
  catálogo reciben 403 en `/lunar` y `/store/admin/*`; configuración entra con
  cuenta de administrador), del catálogo web completo y del menú; revisión en el
  navegador. Fuera de alcance: subcolecciones, marcas y variantes con opciones,
  que siguen en el panel para quien lo administra.
- Marcas, medidas y formatos de venta (implantado en local, pendiente de
  publicar). En la ficha del artículo, bloque «Marca y medidas» (permiso de
  catálogo): marca (una sola lista; se elige o se escribe una nueva, sin
  duplicar por mayúsculas), largo, ancho, alto y peso del artículo sin embalar y
  del embalaje de una unidad, con el volumen calculado en m³ y litros. La marca
  es la misma en la tienda: al publicar o guardar se crea o enlaza la marca de
  Lunar, se ve en la ficha y la tarjeta web y sirve para buscar. En «Tienda
  online», «Formatos de venta» (permiso de catálogo de la tienda): si se vende
  por unidad suelta y sus packs (caja, paquete, blíster, bolsa, rollo o palé;
  unidades, medidas y peso con su volumen, precio web propio o, si se deja
  vacío, unidades × precio de la unidad de cada grupo, y a la venta o no). Cada
  pack es otra variante del mismo artículo de Lunar con opción «Formato»; el
  stock se sigue contando en unidades en Arevantes y cada pack ofrece los packs
  completos que caben; el carrito suma las unidades de todos los formatos del
  artículo. El pedido de venta recibe unidades (2 cajas de 10 = 20 unidades a
  precio de caja ÷ 10, con «2 × Caja de 10 unidades» en la descripción), así que
  reservas, salidas y factura no cambian. Por decisión del usuario los packs son
  solo de la tienda online. Verificación: prueba de principio a fin (marca sin
  duplicados y en Lunar, volúmenes, validaciones, precios propio y calculado y
  su recálculo al cambiar el precio, stock por packs, carrito por unidades, pago
  y pedido de venta en unidades, venta solo en pack, quitar un pack y permisos) y
  revisión en el navegador a 1440 px (volumen al escribir las medidas; caja de
  10 en el artículo de prueba: selector de formato, precio con IVA y «Sin
  stock» con 9 unidades; promoción nueva sin tipo ni destinatarios marcados).

Preparación de la apertura (19/12/2026), solo con «Administrar la tienda
online»:
- «Preparar la apertura» (`/store/opening`, primera sección de «Configuración de
  la tienda») y `store:opening-check` (sale con 1 si falta algo): datos de la
  empresa, condiciones de venta, desistimiento, almacén de la web, artículos
  publicados y con stock, envíos, TPV de Redsys (en pruebas cuenta como
  pendiente), Bizum, límite de la factura simplificada, correo saliente, avisos
  automáticos, subdominio y escaparate. Todo se calcula con la configuración
  real; lo que depende de la gestoría solo cuenta cuando alguien lo marca.
- «Envíos y recogida» (`/store/opening/shipping`): tarifas a península,
  Baleares y recogida, con IVA, editables en Arevantes. Vacía, se usa la del
  servidor (`STORE_SHIPPING_*`); sin ninguna, la opción no se ofrece.
- «Textos legales de la tienda» (`/store/opening/legal`): condiciones de venta y
  desistimiento en texto sin formato, publicados en `/condiciones` y
  `/desistimiento` y enlazados en el pie de la tienda. Sin los dos no se puede
  pagar; el comprador los acepta con una casilla y el pedido de Lunar guarda la
  fecha y la versión aceptada (`legal_acceptance`). Cambiar el texto crea
  versión nueva; guardarlo igual, no. Aviso legal, privacidad y cookies siguen
  siendo los de la web principal.
Verificación: 5 pruebas nuevas (`StoreOpeningTest`) y las de pago con la
aceptación; suite completa (1.437 pruebas). Compra de principio a fin en
localhost:8000 con el comercio de pruebas de Redsys y su tarjeta de prueba:
casilla obligatoria, pago autorizado, pedido de venta y factura simplificada
creados, aceptación guardada y devolución total por Redsys con rectificativa
emitida. Los textos de prueba se borraron después; el pedido de prueba queda en
la base local.

Stripe junto a Redsys (19/12/2026): si hay clave de Stripe
(`STORE_STRIPE_SECRET`, sk_test_… o sk_live_…), el checkout ofrece «Tarjeta,
Apple Pay o Google Pay» con Stripe Checkout (página de pago alojada en Stripe),
además de la tarjeta y Bizum de Redsys; con una sola pasarela solo se ofrece
esa. El pedido se confirma al volver el comprador (la sesión se lee de la API de
Stripe, nunca del navegador) y por el webhook firmado
`/tienda/stripe/webhook` (`STORE_STRIPE_WEBHOOK_SECRET`), los dos idempotentes;
importe o moneda distintos dejan el pago fallido y sin pedido. A partir del cobro
todo es igual que con Redsys: pedido de venta, reserva, factura, cobro «Stripe
pi_…» en la factura y devolución desde «Pedidos web» por la API de Stripe (con
clave de idempotencia) y rectificativa. «Resumen del mes» separa lo cobrado por
Stripe, que abona en sus propias remesas. La lista de apertura acepta Redsys o
Stripe en real. Verificación: 3 pruebas nuevas en `StorePaymentTest` (cobro,
factura y devolución; webhook con firma mala, caducada y repetida; sesión sin
pagar o con importe distinto).
Compra de prueba real con Stripe en localhost:8000 (21/12/2026, clave de prueba):
pago con la tarjeta de prueba, factura simplificada, reserva, devolución total
confirmada por Stripe, rectificativa y reserva liberada. Stripe Checkout queda
limitado a tarjeta (con Apple Pay y Google Pay): sin fijarlo ofrecía también
Klarna, Amazon Pay, Bancontact y EPS.

Packs e imágenes (21/12/2026): guardar dos veces los formatos sin recargar la
ficha daba error 500 en producción (el pack nuevo se enviaba otra vez sin su
identificador); ahora se reconoce por tipo y unidades, se puede quitar y volver a
añadir, e intercambiar unidades entre packs. Las imágenes de la web se guardaban
en el disco local del servidor, que en producción no se publica y se borra en
cada despliegue: van al almacén privado permanente (`PRIVATE_FILESYSTEM_DISK`) y
se sirven por `/imagenes-tienda/{id}/{archivo}`. Verificación: `StorePaymentTest`.

Fotos de artículo iguales (22/12/2026): al adjuntar una foto
desde la ficha o desde el panel de la tienda, `StoreProductImage` la gira según el
móvil, la deja en 1200 × 1200 sobre blanco con el artículo entero y centrado, y la
comprime en WebP (miniatura de 600 × 600 al momento). Con fondo blanco o
transparente el artículo ocupa siempre el 88 % del cuadro; con otro fondo la foto
se ve entera, sin recortar. El navegador
reduce antes las fotos grandes a 2400 de lado, porque el servidor (512 MB) se
reiniciaba al abrirlas; por encima de 6 megapíxeles el servidor las rechaza sin
abrirlas, también desde el panel. El catálogo,
la ficha y el carrito muestran cuadrados sin recorte. Las fotos anteriores se
preparan con `php artisan store:prepare-images` (`--dry-run` solo cuenta), que
conserva el original y salta las de más de 6 megapíxeles: esas se vuelven a subir
desde la ficha. No se
quitan fondos de color. Verificación: `StoreProductImageTest` (6 pruebas) y
`tests/shrink-photo.test.mjs`.

Gestión de marcas (22/12/2026): «Almacén y compras → Productos → Marcas»
(`/catalog/brands`, permiso `manage-catalog`) crea, renombra, une y borra marcas
(solo las que no tienen artículos) y les pone logotipo (JPG, PNG o WebP, 2 MB,
almacén privado). Los cambios se reflejan en la marca equivalente de la tienda y
el logotipo se ve en la ficha del artículo del escaparate. Verificación:
`ProductBrandTest`. Pendiente: filtrar por marca en el catálogo y en la tienda.

Precios con margen (22/12/2026): «Tienda online → Precios y márgenes»
(`/store/pricing`, permisos `manage-store-catalog` y `view-finance`). Precio de
venta sin IVA = precio de compra × (1 + margen %), por separado para particular
(cliente general) y empresa (instaladores). Manda el margen del artículo, después
el de su marca y después el general. Los precios con margen se recalculan solos al
cambiar el coste, la marca o un margen; los puestos a mano no se tocan, y lo ya
publicado sigue a mano hasta pasarlo a margen. Cada pack puede tener margen o
precio propio para particular y para empresa; si no, unidades × precio de la
unidad. Sin precio de compra no se calcula nada y queda el precio anterior.
Verificación: `StoreMarginsTest`. Pendiente: el precio de compra se mantiene a mano
en la ficha; las recepciones de compra no lo actualizan (depende de decidir si vale
el último precio o el medio; aceptado cuando una recepción recalcule la tienda).

Devolución total en la copia local (23/12/2026, sin publicar; en `main` ya
funcionaba): faltaba la columna `release_reason` de las reservas y el motivo de
la liberación se perdía. Se trae de `main` la migración
`2026_12_14_230000_link_stock_movements_to_reservations`, idéntica. También se
iguala con `main` la prueba de gestión de cuentas, que leía la pantalla retirada
`accounting/accounts.tsx`. Verificación: suite Laravel de 1.955 pruebas, 1.840
superadas, 115 omitidas y ningún fallo; interfaz 129 de 129. 
Quitar material de órdenes (23/12/2026, traído de `main`, `a3a1c695`; en la copia
local, sin publicar): en una orden abierta, su responsable libera lo reservado y no
usado, o devuelve al almacén lo que apuntó como usado, en la ficha de la orden y en
la API móvil (contrato 1.5.0). La devolución conserva el coste original y descuenta
el consumo y los costes de la orden. Solo vuelven las series que salieron con ese
material y que no son equipo de la instalación. Adaptado a la copia local: el resto
del equipo lo ve pero no lo cambia, y la oficina sigue pudiendo liberar lo que quedó
reservado en una orden cerrada. Verificación: suite Laravel de 1.964 pruebas sin fallos; `MobileRemoveMaterialTest`, también en
PostgreSQL. Quitar una línea de una solicitud de material y el recuento con series
devueltas llegaron con las fases de Almacén (párrafo siguiente). Pendiente:
mostrarlo en la aplicación móvil.

Almacén, fases 1 a 3 (23/12/2026, traído de `main`: `acd7a856`, `bc2a422f`,
`b27b73e3`, `802b8cac`, `f02e51b3`; en la copia local, sin publicar). Fase 1:
solicitudes de material (pedir, aprobar, rechazar, cancelar entera o por líneas) en
Inventario → Solicitudes y recepción de pedidos en Compras → Recepciones, con aviso
de material inesperado. Fase 2: furgonetas con responsable y vehículo, códigos de
barras por producto y traslados que llevan las reservas de la orden. Fase 3:
recuentos periódicos y ciegos, con repaso y confirmación de la oficina, y «lo que
espera hoy» en Suministro. API móvil: contrato 1.9.0. Adaptado a la copia local: el
equipo de la orden también puede pedir material para ella, cada comercial solo usa
lo suyo, las búsquedas ignoran tildes y las mermas son las de cuarentena (un
recuento anterior no descuenta otra vez lo ya enviado a cuarentena). Tres
migraciones aditivas. Verificación: suite Laravel de 1.989 pruebas sin fallos (115 omitidas)
e interfaz 129/129; las cuatro de Almacén, también en PostgreSQL.
Pendiente:
- Pantallas de la aplicación móvil → sesión propia de la app; aceptado cuando consuman
  el contrato 1.12.0.
- Preparación diaria de recuentos: desactivada hasta aprobar
  `OPS_STOCK_COUNTS_APPROVED`; a mano funciona desde Inventario → Recuentos.
  Aceptado cuando se apruebe y la lista del día aparezca sola.

Bandeja de avisos y «Hoy» de la API móvil (23/12/2026, traído de `main`: `728d4794`,
`60f1af20`, `177ebc93` y lo de recuentos de `802b8cac`; en la copia local, sin
publicar). «Hoy» reúne incidencias de monitorización, solapes, órdenes vencidas,
material sin preparar, actividades y oportunidades atrasadas y recuentos por hacer.
La bandeja lista los avisos, los marca como leídos y solo enlaza lo que el usuario
puede abrir. Las órdenes nuevas o reprogramadas se guardan también en la bandeja,
en la web y en el móvil; los avisos antiguos en inglés se muestran en español.
Órdenes y actividades incluyen el nombre y el teléfono del cliente (sin teléfono si
pidió no ser contactado). Contrato 1.10.0. Adaptado a la copia local: avisos y «Hoy»
cuentan a todo el equipo de la orden, no solo a su responsable. Sin migraciones.
Verificación: suite Laravel de 1.999 pruebas sin fallos (115 omitidas) e interfaz
129/129; las de «Hoy», avisos y recuentos, también en PostgreSQL.
Pendiente:
- Consulta propia de una oportunidad → no existe tampoco en `main`: el aviso la
  identifica y sus datos están en el panel comercial (`GET /commercial/dashboard`, hasta
  200 abiertas del comercial). Aceptado cuando se decida si hace falta una ficha
  propia y, si se crea, el aviso la abra y solo la vea quien la lleva.

Ficha de instalación de la API móvil (23/12/2026, traída de `main`: `7b7f7476`,
`94669b01`, `ecc07a62` y `c678c205`; en la copia local, sin publicar). Reúne sitio,
cliente, datos técnicos, monitorización, alertas, equipos con garantía y devolución
activa, incidencias abiertas e historial; permite pedir el resumen con IA, actualizar
la monitorización, dar de alta o sustituir equipos y abrir devoluciones e incidencias
sin duplicarlas al reintentar. Contrato 1.11.0. Permiso nuevo
`manage-installation-assets`: los técnicos gestionan equipos y devoluciones, en la web
solo en los proyectos que llevan y en el móvil en las instalaciones que pueden abrir.
Adaptado a la copia local: la abre todo el equipo de la orden, oculta teléfono y correo
de quien pidió no ser contactado y un identificador mal formado devuelve un error de
validación (en `main` falla en PostgreSQL). Dos migraciones aditivas.
Verificación: suite Laravel de 2.019 pruebas sin fallos (115 omitidas) e interfaz
129/129; las de la ficha y las de acceso a proyectos, también en PostgreSQL.
Pendiente:
- Pantallas de la ficha en la aplicación móvil → sesión propia de la app; aceptado cuando
  consuman el contrato 1.12.0.
- Resumen con IA y actualización de Huawei y Deye con datos reales → probados solo con
  servicios simulados; aceptado cuando se comprueben con una instalación conectada.

Clientes y presupuestos de la API móvil (23/12/2026, traídos de `main`: `720411cf`,
`fe046f8b`, `ec7a13f5` y `81132432`; en la copia local, sin publicar). Cada comercial
busca y abre solo sus clientes, con oportunidades, presupuestos, instalaciones e
historial; ve sus presupuestos con líneas, totales y PDF, y recoge la aceptación
firmada en persona sobre la versión exacta que vio el cliente. Captar un contacto no
modifica el cliente que lleva otro comercial, y el que nadie lleva queda a nombre de
quien lo capta. Un rechazo claro libera la petición para corregirla y reintentar. Los
avisos abren presupuestos y clientes propios. Contrato 1.12.0. Añadido en la copia
local: la web muestra y descarga la firma recogida en persona (en `main` se archiva,
pero no se puede abrir). Sin migraciones.
Verificación: suite Laravel de 2.041 pruebas (115 omitidas) e interfaz 129/129; una prueba
ajena (`SecurityAdministrationTest`, salud de Deye) falló una vez con el equipo saturado
y pasó al repetir su bloque completo. Las de clientes, presupuestos, captación y ficha
de instalación, también en PostgreSQL.
Pendiente:
- Comprobar desde la aplicación la firma en persona y el envío sin conexión → sesión
  propia de la app; aceptado cuando se acepte un presupuesto de prueba desde el móvil.
- Hecho el 26/12/2026: `main` ya descarga la firma en persona (MOB-ACCESS-02) y ya respondía
  con un error de validación al identificador mal formado (SEARCH-02).

Gastos, mermas y vehículos de la API móvil (23/12/2026, traídos de `main`: `b90c3f27`,
`8b730d84` y lo suyo de `1bb777a7`; en la copia local, sin publicar). Gastos: cada
usuario comunica el suyo con la foto del ticket (no se admite dos veces el mismo) y solo
un administrador lo aprueba, lo rechaza con motivo o lo marca como reembolsado en
Gastos comunicados; al aprobarlo se crea y contabiliza el gasto con su ticket. Mermas:
se comunican con foto y series, y la oficina las revisa en Mermas comunicadas.
Vehículos: se consultan los libres y se reservan al momento; la oficina ve al titular y
puede anular la reserva, con aviso. Órdenes y actividades indican su vehículo, y los
avisos abren cada ficha. Contrato 1.13.0. Adaptado a la copia local: confirmar una merma
no la descuenta con un ajuste, como en `main`, sino que la pasa al registro INV-MERMAS
(cuarentena, foto como evidencia, umbral de aprobación y baja o recuperación); puede
usar una orden todo su equipo y cada comercial solo las suyas. Cuatro migraciones
aditivas.
Verificación: suite Laravel de 2.060 pruebas sin fallos (115 omitidas) e interfaz 129/129;
las de gastos, mermas, vehículos y registro de mermas, también en PostgreSQL. Corregido
de paso: registrar una merma de material que ya estaba en cuarentena fallaba en
PostgreSQL.
Pendiente:
- Pantallas de la aplicación móvil → sesión propia de la app; aceptado cuando consuman
  el contrato 1.13.0.
- Reservar un vehículo real → depende de dar de alta los vehículos en Operaciones →
  Vehículos (la base local no tiene ninguno). Aceptado cuando se reserve uno desde el
  móvil y la oficina lo vea.
- Mermas en `main` → allí se confirman con un ajuste directo porque INV-MERMAS no está
  publicado. Aceptado cuando se publique INV-MERMAS y ambas copias usen la cuarentena.

Recursos humanos de la API móvil (23/12/2026, traído de `main`, `dd4837b7`; en la copia
local, sin publicar). Cada empleado consulta solo lo suyo: saldo de vacaciones y
permisos, solicitudes, tareas visibles, documentos compartidos y festivos; pide o
cancela ausencias (con justificante si la política lo exige), completa sus tareas y
descarga sus documentos, con registro de cada descarga. Reintentar no duplica. La web
«Mi RR. HH.» y el móvil usan ya las mismas reglas. Los avisos de ausencias y tareas
nuevos llevan a su solicitud o tarea; los anteriores no tienen destino en el móvil.
Contrato 1.14.0. Sin migraciones.
Verificación: suite Laravel de 2.068 pruebas sin fallos (115 omitidas) e interfaz 129/129;
`MobileHumanResourcesTest`, también en PostgreSQL.
Pendiente:
- Pantallas de la aplicación móvil → sesión propia de la app; aceptado cuando consuman
  el contrato 1.14.0.
- Usarlo con empleados reales → depende de que cada usuario esté vinculado a su ficha de
  Personal; sin vínculo se le indica. Aceptado cuando un empleado vea sus datos.

Arevia y passkeys de la API móvil (25/12/2026, traído de `main`: `59fd8894`, `6b42dd69`,
`39e41add` y lo suyo de `1bb777a7`; en la copia local, sin publicar). Contrato 1.16.0.
- Arevia: mismo hilo que la web. Desde el móvil solo entran registros que el usuario puede
  abrir en la app y no el historial de la web; solo responde, no cambia datos. Recibe las
  órdenes y actividades abiertas del propio usuario. Una respuesta interrumpida caduca y
  deja seguir el chat.
- Datos personales, también en la web y en los resúmenes de instalación: nombre, correo,
  teléfono y NIF de clientes no salen hacia un proveedor externo; viajan como código y el
  nombre se repone en el servidor. Aquí se añade el NIF de facturación.
- `AI_ENABLED=false` apaga toda la IA del servidor. Por defecto, encendida.
- Passkeys: las mismas que la web, con reto de un solo uso. Entrar con passkey vale como
  segundo factor; registrar una exige la contraseña. Se publica
  `/.well-known/apple-app-site-association`.
- Diferencia con `main`: preguntar por una orden exige poder abrirla (OPS-SIMPLE-07). En
  `main` un comercial puede hacerlo con cualquier orden.
Una migración aditiva: canal y contexto en `ai_messages`.
Verificación: suite Laravel de 2.157 pruebas sin fallos (115 omitidas) e interfaz 129/129; las de
Arevia, passkeys y apagado de la IA, también en PostgreSQL.
Pendiente:
- Pantallas de la aplicación móvil → sesión propia de la app; aceptado cuando consuman el
  contrato 1.16.0.
- Passkey con un iPhone real → exige el dominio público con HTTPS; en `localhost` no se
  puede. Aceptado cuando se registre una y se entre con ella.
- Preguntar por una orden ajena en `main` → publicar la regla de esta copia por PR
  selectiva. Aceptado cuando `main` responda 403.
- Direcciones de clientes → el filtro no las oculta. Aceptado cuando se decida si pueden
  enviarse al proveedor de IA.

Sesión y material no reservado de la API móvil (25/12/2026, traído de `main`: `ecfd7e4d` y
`f193e76a`; en la copia local, sin publicar). Contrato 1.18.0. Sin migraciones.
- La sesión del móvil caduca tras 90 días sin usarse (`MOBILE_TOKEN_IDLE_DAYS`), en lugar de
  a los 30 días fijos; cada uso la aplaza, con una escritura al día como mucho. Cerrar
  sesión la revoca al momento. `MOBILE_TOKEN_EXPIRATION_MINUTES` ya no se usa.
- `GET /stock/available` lista lo disponible por artículo y almacén utilizable.
- `POST /work-orders/{id}/materials/unplanned` reserva y gasta de una vez material que no
  estaba previsto. Reintentar no lo descuenta dos veces.
- Diferencias con `main`: una orden cerrada no admite material (aquí ya no se podría
  devolver) y el permiso, el estado y el cobro se comprueban con la orden bloqueada.
Verificación: suite Laravel de 2.165 pruebas sin fallos (115 omitidas) e interfaz 129/129; las de
sesión, material no reservado y retirada de material, también en PostgreSQL.
Pendiente:
- Pantallas de la aplicación móvil → sesión propia de la app; aceptado cuando consuman el
  contrato 1.18.0.

Entrada y avisos push de la API móvil (25/12/2026, traído de `main`, `9f377b00`; en la
copia local, sin publicar). Contrato 1.19.0. Sin migraciones.
- Se entra en la app sin distinguir mayúsculas en el correo. Diferencia con `main`: si dos
  cuentas solo se distinguen en eso, vale la que coincide exactamente.
- El registro del dispositivo admite identificadores de avisos de 32 a 100 bytes, no solo
  de 32, y el error nombra bien el campo.
Verificación: suite Laravel de 2.169 pruebas sin fallos (115 omitidas) e interfaz 129/129; las de
entrada y avisos push, también en PostgreSQL.
Pendiente:
- Recibir un aviso en un iPhone real → depende de las claves de Apple y de activar los
  avisos (`automation.approved.push`). Aceptado cuando llegue uno.

Mejoras tras la apertura (20/12/2026): (1) devolución total → el pedido web
pasa a «Devuelto», sale de «Por preparar» y «Requiere atención», y lo reservado
sin expedir se libera (vuelve a la venta en la web); el pedido de venta de
Arevantes se conserva con su rectificativa. (2) Correo de confirmación al
comprador cuando el pedido pasa a Arevantes, una sola vez y solo con
`STORE_CUSTOMER_MAIL_APPROVED`: artículos, entrega, total y botón para
descargar la factura emitida (enlace firmado de 60 días, sin cuenta); si la
factura queda pendiente, se dice. (3) «Mi cuenta» enlaza la factura de cada
pedido. (4) Con `STORE_DOMAIN` el pie enlaza la web principal con URL absoluta.
(5) Devolución de Stripe que falla después (webhook `refund.updated`,
`refund.failed` o `charge.refund.updated`, estado leído de la API): la
devolución deja de contar, el pedido vuelve a «Requiere atención» con el motivo
y el personal recibe aviso; la rectificativa ya emitida no se anula sola.
Verificación: pruebas nuevas o ampliadas en `StorePaymentTest` y
`StoreOpeningTest` (reserva liberada y stock web repuesto; correo único con
factura descargable y enlace sin firma rechazado; devolución fallida repetida
avisando una vez; pie con subdominio).

Avisos al comprador (20/12/2026), con los mismos límites que la confirmación
(una vez cada uno y solo con `STORE_CUSTOMER_MAIL_APPROVED`): «va de camino»
cuando el pedido de venta queda entregado en un envío (en una recogida,
entregado es que ya se lo llevó y no se avisa); «listo para recoger» con el
botón nuevo de «Pedidos web» en los pedidos de recogida pagados, que pasa el
pedido a «Listo para recoger» aunque los correos estén desactivados (el aviso
dice entonces que hay que llamar al cliente); y «devolución» tras una
devolución total, con la rectificativa descargable por enlace firmado. «Mi
cuenta» enlaza también la rectificativa. Verificación: 3 pruebas nuevas en
`StorePaymentTest` (recogida avisada una vez y entregada sin más correos;
envío avisado y botón rechazado si no es recogida; rectificativa en el correo,
descargable y rechazada sin firma).

Buscadores y «Mi cuenta» (20/12/2026): el HTML inicial de la tienda lleva
título, descripción, URL canónica y vista previa para compartir; las fichas
añaden datos de producto (schema.org `Product` con precio con IVA, moneda y
disponibilidad según el stock). Catálogo, fichas y textos legales se indexan;
carrito, pedido, pago, cuenta y búsquedas no (`noindex, follow`). Mapa del sitio
propio en `{tienda}/sitemap.xml` (catálogo, fichas publicadas y textos legales
publicados); con la tienda en el mismo dominio, el `sitemap.xml` de la web
principal incluye también esas direcciones. «Mi cuenta» abre el detalle de cada
pedido (artículos, entrega, totales, factura y rectificativa); solo lo ve su
comprador. Verificación: 2 pruebas en `StorefrontTest` (metadatos, datos de
producto e indexación; mapa sin artículos retirados) y 1 en `StorePaymentTest`
(detalle propio con factura, ajeno 404, sin sesión a «Entrar»).

Pendiente (dependencias → criterio de aceptación):
- Propuesta de condiciones de venta y desistimiento (22/12/2026) en
  `docs/tienda-textos-legales/`, contrastada con el TRLGDCU consolidado del BOE →
  pendiente de revisión por la asesoría y de que el usuario la publique.
- Función de desistimiento en línea (art. 106 bis TRLGDCU, añadido por el Real
  Decreto-ley 44/2026, en vigor el 25/01/2027) → implementada en rama el
  22/12/2026, sin publicar. «Desistir del contrato aquí» en el pie de la tienda,
  en la página de desistimiento, en el pedido de «Mi cuenta» y en el correo de
  confirmación; formulario sin cuenta (`/desistir`) en dos pasos con «Confirmar
  desistimiento», justificante descargable con contenido, fecha y hora, acuse por
  correo y aviso al personal. Se guarda toda declaración (`store_withdrawals`),
  aunque no se reconozca el pedido o parezca fuera de plazo; se gestiona en
  «Pedidos web» y no devuelve dinero por sí sola. Verificación:
  `StoreWithdrawalTest` (9 pruebas) y recorrido en localhost:8000. Pendiente: activar
  `STORE_CUSTOMER_MAIL_APPROVED` en producción (sin él, el acuse solo se ve y se
  descarga en pantalla, y la ley exige enviarlo) y publicar los textos.
- Condiciones en soporte duradero → el correo de confirmación no las incluye y
  solo sale con `STORE_CUSTOMER_MAIL_APPROVED`. Aceptado cuando todo pedido pagado
  envíe la confirmación con las condiciones y el modelo de desistimiento.
- La política de privacidad de la web solo describe el formulario de contacto →
  las compras se cubren en el apartado 17 de las condiciones. Aceptado cuando la
  política general incluya la tienda y las cuentas.
- Textos de condiciones de venta y desistimiento (usuario o asesoría) → los dos
  publicados en «Textos legales de la tienda» y el pago disponible.
- Importes de envío y recogida (usuario) → al menos una tarifa en «Envíos y
  recogida» y la entrega elegible en el checkout.
- Cuenta de Stripe y claves (usuario, cuenta bloqueada hasta el 23/12/2026):
  en Stripe, webhook a `https://<tienda>/stripe/webhook` con los eventos
  `checkout.session.*` y `refund.updated` → pago
  real con `sk_live_…` y su clave de webhook en el servidor.
- Conciliación de las remesas de Stripe (abono neto de comisiones, con su propio
  calendario) → la remesa se casa con sus cobros y la comisión de Stripe queda
  como gasto.
- Devolución fallida tras emitir la rectificativa (raro) → hoy se avisa y se
  resuelve a mano; si se repite, flujo para anular la rectificativa o registrar
  la devolución por otra vía desde «Pedidos web».
- Webhook de Stripe contra su entorno real de pruebas (Stripe CLI con la cuenta
  del usuario) → el pedido se confirma aunque el comprador no vuelva a la tienda.
  También sin probar en real: tarjeta rechazada, 3D Secure, devolución parcial,
  Apple Pay y Google Pay.
- Mapa del sitio y `robots.txt` con `STORE_DOMAIN` (hoy `public/robots.txt` es
  único y apunta al mapa de la web principal) → `robots.txt` por dominio que
  anuncie `{tienda}/sitemap.xml`, y alta del subdominio en Search Console
  (usuario).
- Seguimiento del transportista en el correo de «va de camino» (Arevantes no
  guarda número de seguimiento en el albarán) → campo en la expedición y
  enlace en el aviso.
- Aviso al comprador de una devolución parcial (hoy solo la total avisa, porque
  la rectificativa parcial la prepara el personal) → correo al emitirla.
- Horario y dirección de cada punto de recogida (no existen en Arevantes) →
  datos del almacén mostrados en el checkout y en el aviso de «listo».
- Portes por volumen o peso: decisión del usuario sobre tarifas → el checkout
  calcula el envío con el volumen y el peso de embalajes y packs (hoy los
  portes son fijos por zona y las medidas no intervienen).
- Filtro por marca en el escaparate: decisión de mostrarlo → selector de marca
  en el catálogo web (hoy la marca se ve y se busca, pero no filtra).
- Packs en presupuestos, pedidos y facturas de Arevantes: decisión del usuario
  (hoy los packs son solo de la tienda) → elegir formato en la línea y que
  cuente en unidades.
- Código de barras propio de cada pack (EAN de la caja): depende de lo anterior
  → leer la caja en almacén suma sus unidades.
- Precio por unidad de los packs en el pedido de venta: se redondea a céntimos
  (el total de la línea es el cobrado); si la gestoría quiere el precio exacto
  → mostrar el pack como línea con su precio y su equivalencia en unidades.
- Condiciones de empresa distintas del precio (pago aplazado o por
  transferencia, pedido mínimo, portes): decisión del usuario → se aplican por
  grupo de cliente en el checkout.
- Activar en producción el correo de cuenta de empresa
  (`STORE_CUSTOMER_MAIL_APPROVED=true`, con el correo saliente configurado) → el
  comprador recibe el aviso a los pocos minutos de concedérsela.
- Conciliación del cobro web con la liquidación del TPV (abono neto de
  comisiones en el banco) → el cobro registrado en 572 casa con el movimiento
  bancario y la comisión de Redsys queda como gasto.
- Confirmar con la gestoría el límite de la factura simplificada en la tienda
  (3.000 € como venta al por menor, art. 4 RD 1619/2012) → ajustar
  `STORE_SIMPLIFIED_INVOICE_LIMIT` si procede.
- Rectificativa de devoluciones parciales (Lunar no indica qué líneas ni qué
  tipo de IVA se devuelven) → el personal la prepara desde la factura; queda
  anotada en el pedido de Lunar (`arevantes_refund_pending`).
- Registro en tesorería del dinero devuelto por Redsys (Arevantes no tiene pagos
  a clientes) → la rectificativa deja saldo a favor del cliente hasta poder
  registrar la salida.
- Contrato y claves reales de Redsys, y alta de Bizum (usuario) → pago real en
  producción con `STORE_REDSYS_ENV=live`.
- Conciliación automática de las remesas de Redsys (depende de un extracto real
  del banco con abonos de TPV para conocer su texto y si llegan brutos o netos de
  comisión) → la remesa diaria se casa sola con sus cobros y la comisión se
  contabiliza como gasto.
- Preparar y expedir desde la app (albarán, salida de almacén y lectura de
  códigos) → el móvil hace lo que hoy hace la oficina con «Pedidos web».
- Plazos de entrega (usuario) → se muestran junto a cada opción de entrega.
- Recuperación de contraseña y verificación de correo del comprador → flujo
  probado con correo local.
- Limitar `ecommerce.arevantes.com` al escaparate (DNS y despliegue, fase 6) →
  las rutas de Arevantes no responden en ese dominio.
- Pago Redsys (fase 3; claves de pruebas del usuario) → cobro de pruebas
  registrado en Arevantes y conciliable.
- Factura simplificada y libro de IVA de la venta web (fase 4; rama fiscal
  unificada) → pedido pagado genera documento fiscal numerado.
- Pedido a reserva y salida de stock, envíos y recogida (fases 5–6) → la
  reserva del pedido reduce el stock web y la expedición lo consume.
- Actualizaciones masivas de reservas sin eventos → cubiertas por `store:sync`
  hasta que se emitan eventos; revisión de traducciones del panel; revisión
  visual en localhost:8000 tras integrar.

## VEN-RC — Referencia catastral de la vivienda en instalaciones y facturas, 08/12/2026

La referencia catastral es un dato del emplazamiento, no del cliente: se guarda
en la instalación (`installations.cadastral_reference`), se introduce en la ficha
de instalación (sección «Emplazamiento y geolocalización») y en el diálogo
«Crear proyecto» del presupuesto aceptado, y se muestra en el resumen del
proyecto. Se normaliza (mayúsculas, sin espacios ni guiones) y se valida con 20
caracteres y los dos caracteres de control del Catastro; no se consulta la Sede
Electrónica del Catastro.

Los documentos de venta guardan `site_snapshot` (dirección del emplazamiento y
referencia). Mientras el documento es borrador se toma de la instalación; al
emitir queda congelado y se imprime en el PDF archivado. Una rectificativa copia
la de la factura que corrige; la corrección administrativa de una factura
emitida la vuelve a tomar de la instalación. Las facturas ya emitidas y
archivadas no se modifican. La ficha de la factura muestra la referencia y avisa
antes de emitir si la instalación vinculada no la tiene.

| Elemento | Estado | Criterio de aceptación |
| --- | --- | --- |
| Campo, validación, formularios, PDF de factura, albarán y pedido | Implementado en rama; pendiente publicación y migración en producción | `CadastralReferenceTest`: referencia inválida rechazada, normalizada al guardar, impresa en borrador y emitida, congelada tras emitir y heredada por la rectificativa |
| Referencia en el PDF del presupuesto | Implementado en rama; pendiente publicación | Se toma de la instalación vinculada al generar el PDF (el presupuesto no se archiva ni su huella de envío la incluye); sin instalación o sin referencia no se imprime. `CadastralReferenceTest::test_quote_pdf_shows_the_reference_of_its_installation` |
| Consulta en la app móvil y en la API v1 | Implementado: API en esta rama (contrato `mobile-v1` 1.4.0, campo aditivo `installation.cadastral_reference` en órdenes y actividades); app en `feature/cadastral-reference` del repositorio Arevantes Campo, commit local sin remoto; pendiente publicación y nueva versión de la app | `MobileV1Test::test_mobile_work_orders_and_activities_expose_the_cadastral_reference`; la app la muestra en la tarjeta de ubicación y los datos offline anteriores sin el campo siguen funcionando |
| Edición desde la app móvil | No disponible; no hay endpoint de escritura de instalaciones en la API móvil | Endpoint idempotente y autorizado para técnicos asignados, con la misma validación del Catastro; mientras tanto se edita desde la web |
| Varias viviendas por instalación | No disponible; una referencia por instalación | Solo si aparece un caso real de instalación compartida |

## RED-00 — Rediseño funcional, fase 0: medición de uso, 04/12/2026

Auditoría funcional completa de producción (`main` tras PR #168): conviven dos
menús, pantallas nuevas con sus versiones `/manage`, estados duplicados entre
instalación y oportunidad, facturas de proveedor en `Expense` y
`PurchaseDocument`, tres fichas del mismo empleado y configuración en 12 sitios.
La propuesta organiza la plataforma en cinco fichas centrales (Cliente, Proyecto,
Empleado, Proveedor, Producto) y retira lo obsoleto por fases.

| Fase | Contenido | Estado | Criterio de aceptación |
| --- | --- | --- | --- |
| 0 | Registro diario de uso por pantalla y acción, informe en Administración › Uso de la plataforma, recuento de datos y `platform:usage-report` | Implementado en rama; pendiente publicación | 4 semanas de uso registrado en producción antes de decidir retiradas |
| 1 | Un solo menú, módulo Administración, configuración por módulo con lista de comprobación, festivos, quitar enlaces «pendiente» | Pendiente | Sin cambios de datos; cada destino del menú antiguo con sitio nuevo |
| 2 | Fichas centrales con pestañas; las pantallas antiguas redirigen | Pendiente; depende de la fase 0 | Cada acción de la pantalla antigua existe en la ficha |
| 3 | Un ciclo comercial y otro de ejecución; entrada única de facturas recibidas y migración de gastos | Pendiente; requiere revisión fiscal y contable | Libros de IVA y asientos cuadran antes y después de migrar |
| 4 | Borrado de pantallas, rutas y modelos redirigidos sin uso durante un mes | Pendiente | Informe de uso sin visitas a lo retirado |

Fase 0: la tabla `platform_usage_days` guarda por día solo el nombre de ruta,
método, usuario, perfil y número de usos; sin URL, parámetros, datos ni hora.
Se borra a los 180 días (`PLATFORM_USAGE_RETENTION_DAYS`) con
`data:prune-retention` y se desactiva con `PLATFORM_USAGE_ENABLED=false`.
Verificado con `PlatformUsageTest`. Antes de publicar, informar a la plantilla
de que se registra el uso de pantallas por usuario.

## SEC-ASSIGN — «cada uno lo suyo» en el CRM, 04/12/2026

**Estado: IMPLANTADO EN RAMA, sin publicar. Rama `feature/sec-assignment-boundaries` sobre `main`; suite completa en verde. Quedan SEC-ASSIGN-05 a 07.**
Origen: cambios sin confirmar de la copia `develop` (copia de seguridad
`backup/develop-wip-2026-12-04`), que cerraban clientes, oportunidades y
presupuestos a quien no fuese administrador.

Política decidida por el usuario el 04/12/2026: cada comercial gestiona lo suyo.
El administrador lo ve y gestiona todo.

| Registro | Es de un no administrador cuando… |
|---|---|
| Oportunidad | es su propietario (`owner_user_id`). Al crearla o editarla, el propietario queda fijado a él y el cliente, la oportunidad de origen y la instalación vinculados deben ser también suyos (403 si no). |
| Cliente | lo registró (`people.owner_user_id`, columna nueva) o trabaja en él: oportunidad propia, instalación de la que es comercial o técnico, orden de trabajo asignada o presupuesto que creó. |
| Presupuesto | es de su oportunidad o de su instalación, o lo creó él o es de un cliente suyo, siempre que no pertenezca a la oportunidad de otro comercial. |
| Plantilla de presupuesto | se lee compartida; solo la modifica su autor. |
| Actividad | está asignada a él o a su oportunidad; sus vínculos (cliente, oportunidad, instalación) deben ser suyos. Un no administrador solo se asigna actividades a sí mismo. |
| Instalación (para órdenes y actividades) | es su comercial o su técnico, o pertenece a un cliente suyo. |
| Orden de trabajo | está asignada a él o es de una instalación de la que es comercial o técnico. |
| Paneles de operaciones (actividades, planificación, agenda, panel, calendario, riesgo de material, capacidad) | abiertos a quien tenga el permiso del panel, pero cada no administrador ve solo sus actividades, sus órdenes, sus instalaciones, sus incidencias y mantenimientos, y su propio calendario. Puede convertir en orden de trabajo una actividad suya o de su instalación. La disponibilidad del equipo sigue reservada a administración. |

Alta por móvil: la búsqueda no revela el cliente de otro comercial
(`existing_customer_hidden: true`) y guardar una oportunidad con ese móvil devuelve
un error en `customer_phone` en vez de vincularlo. Un cliente sin asignar (sin
propietario ni registros vinculados) sí se muestra y la oportunidad lo reclama para
su propietario. Los clientes heredados no necesitan relleno: se ven por sus
registros vinculados; los que no tienen ninguno quedan para administración o para
quien los reclame.

Operaciones (decidido el 04/12/2026: «cada usuario ve sus necesidades en caso que
le corresponda»): se reabren los paneles que `develop` había cerrado a
administración, con alcance propio. Antes de `develop`, `main` mostraba todo el
equipo a quien tuviera `manage-installations`; ahora solo el administrador ve el
equipo completo y el trabajo sin asignar.

Se mantiene de `develop`: `AdministratorGuard`, borrado de usuarios con operaciones
móviles retenidas (migración `2026_11_17_190000`), escritor de firmas, idempotencia
móvil, auditorías `AuditPendingMobileOperations` y `AuditWorkOrderFiles`, y la
disponibilidad del equipo (`operations.planning.availability`) solo para
administración.

Verificación local (SQLite) del 04/12/2026: 1.373 pruebas, 1.276 correctas y 97
omitidas (necesitan PostgreSQL desechable); sin fallos. Las pruebas de límites
(`CustomerAssignmentBoundaryTest`, `OpportunityAssignmentBoundaryTest`,
`QuoteAssignmentBoundaryTest`, `OperationsActivityAssignmentBoundaryTest`) se
reescribieron para la política nueva. Las pruebas de `main` que daban a un comercial
registros ajenos ahora le asignan el cliente, la instalación o la actividad; la de
cola de planificación truncada usa un administrador, único que ve trabajo sin
asignar. Pendiente: Pint señala `routes/web.php` por reglas que ya fallan en `main`.

| Código | Carencia | Depende de | Estado | Criterio de aceptación |
|---|---|---|---|---|
| SEC-ASSIGN-01 | Decidir la política de acceso | Decisión del usuario | HECHO 04/12/2026 | Tabla anterior |
| SEC-ASSIGN-02 | Aplicar la política a clientes, oportunidades, presupuestos y actividades | SEC-ASSIGN-01 | HECHO en la rama | Pruebas de límites y de CRM en verde |
| SEC-ASSIGN-03 | Compatibilidad con la revisión de presupuestos (`claude/crm-flujo-completo-9278db`) | SEC-ASSIGN-02 | COMPROBADO 04/12/2026 en una fusión de prueba | `QuoteRevisionTest` y las pruebas de límites en verde (22 pruebas). Al integrar, `routes/web.php` choca: la ruta `quotes.revision.store` debe ir dentro del grupo `RequireVerifiableQuoteAssignment` |
| SEC-ASSIGN-04 | Alcance de los paneles de operaciones para comerciales y técnicos | Decisión del usuario (04/12/2026: lo propio) | HECHO en la rama | Cada proyección limitada a lo propio; `OperationsActivityAssignmentBoundaryTest` y suite completa en verde |
| SEC-ASSIGN-05 | Pantalla de administración para reasignar el propietario de un cliente | SEC-ASSIGN-02 | PENDIENTE | Un administrador cambia `owner_user_id` con auditoría; el comercial que recibe un error de móvil ajeno tiene a quién pedirlo |
| SEC-ASSIGN-06 | Aviso en el formulario de oportunidad cuando el móvil es de un cliente ajeno | SEC-ASSIGN-02 | PENDIENTE | La interfaz usa `existing_customer_hidden` y explica que debe pedir la reasignación |
| SEC-ASSIGN-07 | App móvil con el mismo alcance que la web para clientes y presupuestos | SEC-ASSIGN-02 | Implantado localmente el 23/12/2026, sin publicar esta copia | Pruebas que demuestren que un comercial no obtiene registros ajenos por la API móvil (`CommercialLeadOwnershipTest`, `MobileCustomersQuotesTest`). La búsqueda global ya devuelve solo clientes y oportunidades propios (`GlobalSearchTest`) |
| SEC-ASSIGN-PEOPLE | Un comercial podía añadir a su proyecto a un cliente ajeno y así abrir su ficha; el desplegable de personas y los filtros de Presupuestos mostraban nombres de clientes ajenos | SEC-ASSIGN-02 | Corregido con prueba en `fix/personas-proyecto-cliente-ajeno` y publicado el 23/12/2026 (PR 233) | Solo se ofrecen y aceptan clientes propios; quien ya figura en el proyecto conserva su vínculo; administración, todos |
| SEC-DEPS-01 | Dos paquetes con aviso de seguridad sin corregir: `openspout/openspout` 4 (lo exige Filament) y `laravel/ai` 0.8. El resto se actualizó con la PR 235 | Que Filament admita `openspout` 5; revisar los cambios incompatibles de `laravel/ai` 0.11 | Pendiente. La PR 235 está publicada el 23/12/2026 y llevada a la copia local | `composer audit` sin avisos y batería completa en verde |
| SEC-ASSIGN-AREVIA | Arevia en la web daba clientes y oportunidades de otros comerciales | SEC-ASSIGN-02 | Publicado (PR 230) y corregido en local, 23/12/2026. En producción Arevia sigue desactivada | `AreviaAssignmentBoundaryTest`: un comercial que pregunta a Arevia solo obtiene sus clientes y oportunidades; administración, todos |
| SEC-ASSIGN-AREVIA-TOTALS | El resumen general de Arevia daba a los comerciales totales de toda la empresa: clientes, oportunidades e instalaciones | SEC-ASSIGN-AREVIA; decisión del usuario del 23/12/2026 | Implantado en local, 23/12/2026, sin publicar. En producción Arevia sigue desactivada; publicarlo antes de activarla | `AreviaAssignmentBoundaryTest`: cada comercial solo suma lo suyo y el texto lo indica; administración, el total. Los técnicos conservan el recuento de instalaciones. Consultar un proyecto ajeno sigue permitido (SEC-ASSIGN-PROJECTS) |

## CRM — revisión del flujo oportunidad → cobro, 04/12/2026

Revisión estática del ciclo completo: oportunidad, presupuesto, aprobación, envío, aceptación, proyecto, documentos de venta, factura y cobro. La base (bloqueos, versionado, huella documental, auditoría y coherencia cliente/instalación/línea) es correcta; se detectaron cortes en la negociación.

**Implantado localmente (no publicado):**

- CRM-REV-01 — Revisión de presupuesto sobre la misma oportunidad. Un presupuesto enviado, caducado o rechazado se reabre como borrador con el mismo número y oportunidad (`POST quotes/{quote}/revision`, permiso `manage-quotes`, motivo obligatorio). Registra el cambio en el historial con canal `revision`, revoca los enlaces activos y, si la oportunidad estaba perdida, la devuelve a Negociación con valoración «Sin valorar» (10) y próxima acción. Al guardar se crea una nueva versión; el envío sigue exigiendo validez vigente y aprobación. Sustituye al duplicado como salida para caducados (el duplicado sigue sin conservar la oportunidad, a propósito). Aceptado y borrador no se reabren.
- CRM-REV-02 — Último día de validez. El enlace público y el portal del cliente consideraban caducado el presupuesto desde las 00:00 del último día; ahora la validez incluye ese día, igual que la gestión interna.
- Verificación: `QuoteRevisionTest` (rechazo → revisión → reenvío → aceptación y Ganada con un solo presupuesto por oportunidad; revocación de enlaces; estados no revisables y motivo; aceptación el último día). 157 pruebas de CRM, presupuestos, entregas, portal, cobro de aceptación, proyecto y traducciones; build, TypeScript y ESLint de la ficha. No hay validación visual autenticada en `localhost:8000`.

**Pendiente:**

| Id | Carencia | Dependencias | Estado | Criterio de aceptación |
| --- | --- | --- | --- | --- |
| CRM-REV-03 | Los presupuestos vencidos siguen como «enviado»; la caducidad solo se calcula al mostrar. | Programador de tareas; decidir si la caducidad cambia la etapa de la oportunidad. | Pendiente | Tarea diaria idempotente que pasa a `expired` los enviados con validez anterior a hoy, con historial `system`; listados y previsión dejan de contarlos como activos. |
| CRM-REV-04 | Perder la oportunidad manualmente no revoca los enlaces del presupuesto enviado; si el cliente acepta después, la aceptación falla sin explicación clara. | CRM-REV-01. | Pendiente | Al pasar a Perdida se revocan los enlaces activos o se bloquea con aviso; el cliente ve un mensaje comprensible y no queda aceptación parcial. |
| CRM-REV-05 | Una oportunidad puede marcarse Ganada sin presupuesto aceptado desde Cualificado o Visita técnica. | Decisión de negocio. | Por decidir | Política documentada; si se restringe, la transición exige presupuesto aceptado o motivo administrativo auditado. |
| CRM-REV-06 | La aprobación comercial no bloquea el registro ni queda en el historial del presupuesto. | — | Pendiente | Aprobación con bloqueo y entrada en la actividad del presupuesto con actor, decisión y nota. |
| CRM-REV-07 | La aceptación en papel con fecha anterior marca Ganada con la fecha de registro, no con la de la firma. | — | Pendiente | El historial de la oportunidad usa la fecha de aceptación declarada y conserva el momento real de registro. |

## CTRL-01 — Control y Regularización trasladado a rama revisable, 04/12/2026

**Estado: Betas 0.1–0.4 aprobadas en local (24/11/2026); en rama `feature/ctrl-01-economic-review`, apilada sobre `feature/com-01a2-commercial-agreements`, sin publicar.**
Depende de COM-01A.2 porque la revisión de comisiones usa versiones de acuerdo y
la simulación guardada. Origen: copia de seguridad `backup/develop-wip-2026-12-04`,
cuyo `docs/roadmap.md` conserva el historial de las betas. Los 29 archivos
exclusivos coinciden con la separación preparada el 27/11/2026.

Incluido: registro administrativo de revisión económica con evidencias y
clasificación de comisiones, panel y estadísticas avanzadas privadas, expedientes
de regularización asistida con propuestas y evidencias, cuatro migraciones
(`2026_11_16_230000` a `2026_11_18_010000`), rutas `administration/economic-review`
limitadas a `manage-admin`, entrada «Control y Regularización» solo para
administradores y el script local `scripts/local/activate-ctrl01.php`, que rehúsa
bases que no sean la de desarrollo en bucle local.

Verificación en la rama: suite completa con 1.350 pruebas correctas y 73 omitidas.
Se aplicó formato automático (Pint en 6 archivos PHP y ESLint/Prettier en las
páginas), sin cambios de comportamiento; TypeScript sin errores en el bloque.

Pendiente, con dependencias:

| Código | Carencia | Depende de | Criterio de aceptación |
|---|---|---|---|
| CTRL-01-B05 | Beta 0.5: informes y trazabilidad (no iniciada) | Aceptación de Betas 0.1–0.4 en la rama | Informes por periodo, instalación, tercero, comercial y estado, con exportaciones autorizadas e historial |
| CTRL-01-SEL | Selector visual de archivos no acreditado | Prueba de navegador | Subida desde la interfaz verificada en escritorio y móvil |
| CTRL-01-VOL | Sin prueba de volumen | Datos sintéticos grandes | Apertura y estadísticas con tiempos aceptables por encima de 200 movimientos |

## COM-01A.2 — acuerdos comerciales trasladados a rama revisable, 04/12/2026

**Estado: núcleo funcional aprobado en local el 17/11/2026; en rama `feature/com-01a2-commercial-agreements`, sin publicar.**
El trabajo existía solo como cambios sin confirmar en la copia `develop` que sirve
localhost. Se trasladó sobre `main` (`da4bade`) desde la copia de seguridad
`backup/develop-wip-2026-12-04`, que conserva también el historial detallado de
iteraciones (11/11–17/11) en su `docs/roadmap.md`.

Incluido: acuerdos por comercial con versiones inmutables, envío, aprobación y
rechazo; excepciones negociadas con ámbito, prioridad y vigencia; repartos por
oportunidad o instalación con modalidad de bolsa común (restos mayores) o
derechos individuales; simulación de solo lectura sobre factura emitida y
contabilizada; permisos contractuales independientes de contabilidad; seis
migraciones aditivas (`2026_11_11_120000` a `2026_11_16_100000`), entrada
«Comerciales» en la navegación y pantallas `/commercial/people`.

Verificación en la rama: suite completa con 1.327 pruebas correctas y 73 omitidas
(las de concurrencia necesitan PostgreSQL desechable marcado); Pint, Prettier,
ESLint y TypeScript sin errores en los archivos del bloque. Se añadieron a
`lang/es.json` 31 mensajes que tampoco estaban en `develop`.

Pendiente, con dependencias:

| Código | Carencia | Depende de | Criterio de aceptación |
|---|---|---|---|
| COM-01A.2-INC | Incentivos de batería y cargador | Evidencia estructurada de equipos en Almacén/Compras e Instalaciones | Cantidades positivas y cero documentado acreditados; hasta entonces el incentivo sigue bloqueado |
| COM-01A.2-PG | Concurrencia en PostgreSQL en la rama | Base desechable marcada | `CommercialAgreementConcurrencyTest` y `CommercialExceptionConcurrencyTest` pasan sin omitirse |
| COM-01A.2-EN | 6 mensajes nuevos sin traducción inglesa | — | Todos los mensajes del bloque tienen entrada en `lang/en.json` |
| COM-01B | Liquidaciones y pagos de comisiones | Aceptación de COM-01A.2 | No iniciado |

## FIN-02/03/05 — tramo fiscal trasladado a rama revisable, 04/12/2026

**Estado: incrementos locales del 27/11 al 04/12/2026; en rama `feature/fin-fiscal-303-calendar` sobre `main`, sin publicar.**
Origen: copia de seguridad `backup/develop-wip-2026-12-04`, cuyo `docs/roadmap.md`
conserva el historial detallado (FIN-02, FIN-03.303, FIN-05 y UI-FISC-04), más el
incremento FIN-05.390 posterior a esa copia, tomado de `develop` en coordinación
con la sesión fiscal.

Incluido: 303 con diseños oficiales 2024–2026, 303 mensual, casillas 10–13 de IVA
autoliquidado, IVA a la importación y reglas censales; proyección única del 303;
revisión fiscal de facturas emitidas y expediente de anticipos y rectificativas;
calendario AEAT 2026 y obligaciones fiscales con vínculos a declaraciones y pagos;
registro de declaraciones presentadas y conciliación por casilla; candidatos
fiscales en la previsión de tesorería sin doble cómputo; deducción en ejercicio
posterior; modelo 390 (histórico, cálculo anual, obligación y conciliación).
Siete migraciones aditivas (`2026_11_27_200000` a `2026_12_07_100000`).

Verificación en la rama: suite completa con 1.398 pruebas, 81 omitidas (concurrencia
en PostgreSQL desechable) y ninguna fallida. En la base local ya se ejecutaron las
migraciones hasta `2026_12_04_100000`; quedan pendientes `2026_12_05`, `2026_12_06`,
`2026_12_07` y `2026_12_08` (registros de declarado del 347).

Pendiente, con dependencias:

| Código | Carencia | Depende de | Criterio de aceptación |
|---|---|---|---|
| FIN-347 | Modelo 347 implantado (ver FIN-05.347). Faltan anticipos, metálico de otros ejercicios e interfaz | Diseño de interfaz y criterio de anticipos | El «Pendiente» de FIN-05.347 queda resuelto |
| FIN-PG | Concurrencia fiscal en PostgreSQL | Base desechable marcada | `FiscalConcurrencyTest` pasa sin omitirse |
| UI-AUDIT | Estilos oscuros de `fiscal.css` y `finance.css` | Rama UI-AUDIT | Se integran con el resto de UI-AUDIT, no en esta rama |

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

## ACC-ACREEDORES/INMOVILIZADO — integración de develop sobre main, 04/12/2026

Rama local `feature/acc-creditors-fixed-assets` (sin publicar). Recupera de develop la auditoría y la reclasificación revisada de acreedores históricos, la individualización de gastos identificados, la conciliación de pagos revertidos, la adquisición de inmovilizado desde un gasto revisado (`accounting:capitalize`) y el registro de inmovilizado de solo lectura (`/accounting/fixed-assets`).

Adaptación a la política vigente de main («validar asociaciones explícitas, nunca crear cuentas»): el ERP ya no aprovisiona subcuentas 400/410/523 por proveedor. La cuenta individual de proveedor de inmovilizado (523) debe asignarse de forma explícita y se valida con el nuevo rol `fixed_asset_creditor`; sin ella la vista previa queda bloqueada (`invalid_supplier_account`). El sincronizador reconoce un acreedor 523 y una categoría de grupo 2 tras capitalizar, y el uso de cuentas incluye `fixed_asset_payable_account_code` y `accounting_fixed_assets`.

Verificación: suite PHP completa 1.319 pruebas (70 omitidas) sin fallos; frontend 107/107; ESLint, Prettier y compilación correctos.

Pendiente:
- ACC-FA-01 — pantalla para asignar la cuenta 523 al proveedor. Dependencia: contrato de asignación de cuentas por entidad (`ENTITY_ROLES` de proveedor). Estado: pendiente. Aceptación: un administrador asigna una 523 activa y contabilizable; una cuenta incompatible se rechaza; queda traza de auditoría.
- ACC-FA-02 — política de amortización (vida útil, método, fecha de inicio). Estado: pendiente; los activos quedan en `depreciation_policy_pending` y no se infiere ningún dato. Aceptación: no se genera amortización sin política aprobada.
- ACC-FA-03 — adquisiciones y correcciones de activos desde la interfaz. Estado: pendiente; hoy solo por consola supervisada.

No se modifican datos locales ni de producción.

## UI-AUDIT — revisión visual de modo claro y oscuro, 03–04/12/2026

**Estado: publicado el 27/12/2026: el ERP con la PR #254, y la web pública y las páginas legales (UI-AUDIT.11) con la PR #255.**
Origen: cambios sin confirmar de la copia `develop` (copia de seguridad
`backup/develop-wip-2026-12-04`). Los CSS se fusionaron a tres bandas sobre la
versión actual de `main`, sin conflictos.

Fuera de esta rama:
- Ajustes de interfaz del cierre a administradores de `develop` en
  `crm-workspace.tsx`, `opportunities/index.tsx`, `opportunities/show.tsx` y
  `mobile-opportunities.tsx`: los sustituye la política SEC-ASSIGN.
- `accounting/fixed-assets.tsx` y `billing/historical-invoices.tsx`: van con sus
  bloques (inmovilizado y facturas históricas).
- `app-sidebar-layout.tsx`: solo deshacía el formato que ya tiene `main`.
- Las clases oscuras de `commercial-people/agreements.tsx` van en la rama COM-01A.2.

Verificación del 04/12/2026 en la rama: `npm run build` correcto,
`test:frontend` 107/107, `types:check` sin errores nuevos (solo los TS2307 de rutas
Wayfinder no generadas en la copia de trabajo), ESLint correcto en los 27 TSX y
suite PHP con 1.291 pruebas (1.221 correctas, 70 omitidas, sin fallos). Prettier ya
marcaba en `main` cuatro de los TSX tocados (`billing/dashboard`,
`operations/index`, `quotes/show`, `work-orders/index`); no se reformatean aquí.
Las comprobaciones visuales en navegador descritas abajo se hicieron en `develop`;
falta repetirlas sobre esta rama en http://localhost:8000 tras integrarla.

### Registro del trabajo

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

- **Estado:** publicado el 27/12/2026 con la PR #255. En producción, la portada, servicios, proyectos, empresa, contacto y los textos legales responden y llegan ya en oscuro desde el servidor.
- **Añadido al publicar:** el tema va en el HTML inicial, sin destello claro (`app.blade.php`), y el logotipo del pie cambia con el tema. La tienda sigue siempre en claro. `PublicSiteAppearanceTest` exige lo primero.
- **Pendiente en `local/integracion`:** traer esos dos arreglos y su prueba, que solo están en `main`. Aceptación: `app.blade.php`, `site-footer.tsx`, `store-layout.tsx` y la prueba coinciden con `main`.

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

### UI-AUDIT.14 — tema oscuro de Comercial en móvil, incremento local 26/12/2026

- **Estado:** publicado. Escritorio, el 26/12/2026 con la PR #253; móvil, pestañas de proveedor y escala `--dk-*` (UI-AUDIT 1–13), el 27/12/2026 con la PR #254.
  - Al publicar se añadieron la versión oscura de las etiquetas de estado de Fiscal y de Almacén y el gris común en las tarjetas móviles de Proyectos.
  - La web pública y las páginas legales en oscuro, con su selector de tema, se publicaron el 27/12/2026 con la PR #255 (UI-AUDIT.11).
  - Tampoco se publicó el fondo oscuro del código QR de la verificación en dos pasos, porque podría impedir escanearlo.
- **Causa:** `commercial-mobile.css` fijaba colores claros y `color-scheme: light` por debajo de 1024 px también con `.dark`. El panel «Situación contable» usa `.billing-panel`, que solo tenía versión oscura dentro de las secciones financieras.
- **Correcciones:**
  - Los colores de `commercial-mobile.css` pasan por variables `--cm-*`: mantienen el valor claro anterior y en oscuro apuntan a la escala `--dk-*`. Van en la raíz porque los diálogos se pintan fuera de `.arevantes-shell`.
  - `.billing-panel` tiene un oscuro común de baja especificidad, que cede ante las reglas propias de cada sección. Corrige las fichas de cliente y de proveedor.
  - Enlaces y pestaña activa de Presupuestos y página actual de Clientes usan `--dk-accent` en oscuro (antes 3,2–3,8:1). El aviso de clasificación de materiales del presupuesto recupera texto claro (antes 1,0:1).
- **Verificación en `http://localhost:8000`:** CRM, ficha y edición de oportunidad, clientes (listado, ficha, pestañas y formulario) y presupuestos (listado, ficha, pestañas y editor), a 375 px y 1280 px. En oscuro, ningún texto por debajo de 4,5:1 ni fondo claro. En claro, ningún elemento cambia de color, fondo o borde en las pantallas comparadas; los diálogos solo se comprobaron por contraste. Las portadas de Finanzas, Contabilidad, Facturación, Fiscal y Empresa no cambian en oscuro.
- **Prueba:** `tests/commercial-dark-theme.test.mjs` exige valor oscuro para cada variable y rechaza colores claros fijos en ese archivo.
- **Pestañas de proveedor (26/12):** `.supply-tabs` y la pestaña activa común `.shell-tab` usan la escala oscura (antes 3,3–4,0:1). Afecta también a la navegación de módulo de otras secciones, solo en oscuro.

## BRAND-01 — logotipo canónico de interfaz, 04/12/2026

Rama local `feature/brand-canonical-logo` (sin publicar). Nuevo ajuste `COMPANY_CANONICAL_INTERFACE_LOGO` (por defecto `false`): si se activa, la interfaz muestra el logotipo canónico (`/brand/arevantes-logo.svg` y su variante oscura) aunque exista un logotipo personalizado; el original subido no se borra ni se modifica. Se añade `public/brand/arevantes-logo-light.svg` como recurso de marca; aún no lo referencia ninguna pantalla.

Verificación: `ExpenseEvidenceAndCompanyLogoTest` cubre que el personalizado se conserva; suite PHP completa 1.294 pruebas (70 omitidas) sin fallos.

Pendiente: BRAND-02 — decidir el uso de la variante clara (cabeceras de documentos o fondos oscuros). Estado: pendiente de decisión de diseño. Aceptación: la variante solo se referencia donde el diseño aprobado lo indique.

## REG-2026 — corrección de fecha redundante y significado de campos, 28/11/2026

La confirmación normaliza una fecha de recepción idéntica a la fecha de emisión: es un dato duplicado que no aporta un hecho fiscal adicional y bloqueaba espuriamente facturas sencillas importadas. Una fecha de recepción diferente sigue bloqueando el registro y explica de forma expresa que necesita revisión documental y fiscal; los campos desconocidos se enumeran en vez de ocultarse tras un aviso genérico. La interfaz aclara que el número solicitado es el de la factura del proveedor, nunca la orden o el número interno de contabilización; el ERP asigna los identificadores internos al registrar. «Notas» son observaciones internas. «Referencia documental» es el identificador complementario del justificante (albarán, contrato o expediente), distinto de ambos números; aún no existe un campo estructurado para ella y se conserva temporalmente en notas con el prefijo `Ref. documental:`. Dependencia abierta: contrato aditivo con campo tipado y trazable de referencia documental, mapeo CSV y persistencia separada en el gasto, sin reescribir filas históricas. Aceptación: confirmar una factura simple con fecha de recepción igual a emisión, rechazar una recepción distinta sin crear gasto/asiento y mostrar la razón accionable; verificar manualmente la fila de producción antes de confirmarla. No se modifican datos de producción ni se activa confirmación automática.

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
[revisión contable PGC](accounting-pgc-review-local-pre-sync-20261110.md).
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
consumos en `/work-orders/manage` (retirada el 22/12/2026, ver OPS-SIMPLE-02). Enlaces antiguos con `work_order` abren la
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
[revisión contable PGC](accounting-pgc-review-local-pre-sync-20261110.md).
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
consumos en `/work-orders/manage` (retirada el 22/12/2026, ver OPS-SIMPLE-02). Enlaces antiguos con `work_order` abren la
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

- UI-PWA-ICONS-01 — Publicado en producción el 26/10/2026 mediante PR159 y versión `v2026.10.26.2`: nueva identidad facilitada por el usuario. `Icon-iOS-Default-1024@1x.png` origina los PNG opacos de Apple de 180, 167 y 152 px; el SVG proporcionado origina el favicon vectorial, el ICO de 16/32/48 px y los iconos Android de 192/512 px. El SVG conserva el dibujo visible, convierte los colores Display P3 a sRGB y elimina el bitmap oculto por el fondo opaco. No se cambia el logotipo de la navegación interna.
- Android dispone además de un icono de 512 px con `purpose: maskable`, fondo opaco y la marca dentro de la zona circular segura. Se actualizan el manifiesto, los enlaces Apple/favicon y la versión de caché pública del service worker; se mantiene la activación de actualizaciones por el usuario.
- Verificación: 9 pruebas de PWA y navegación aprobadas; dimensiones y opacidad de los seis PNG, resoluciones del ICO y zona segura del icono adaptable comprobadas. Revisión visual de Apple, Android y máscara circular en `output/icons/preview.png` (artefacto local, no versionado).
- Pendiente — UI-PWA-ICONS-02: comprobación de instalación real en iPhone/iPad y Android. Dependencias: comprobar cómo cada dispositivo actualiza el icono de instalaciones anteriores. Criterio de aceptación: favicon nuevo en navegador y nueva marca en pantalla de inicio, sin recortes de la A ni la línea verde. Una instalación existente puede conservar el icono anterior hasta que el sistema lo actualice o se reinstale el acceso.
- Las variantes nativas Clear/Tinted y watchOS del export no se anuncian como disponibles: esta aplicación sirve una PWA, sin catálogo nativo de iconos de Apple. Se usa la variante estándar mediante los enlaces `apple-touch-icon` admitidos por Safari.
- Verificación productiva: despliegue `depl-a3139bbf-9f5c-4c54-a663-40ee9d87d640` completado con commit `c34b497685ebdd95a28b440042131c4d7b0e6332`; hashes de diez archivos públicos iguales al commit aprobado, enlaces favicon/Apple presentes en `/login`, portada y `/up` correctos. CI PHP 8.4/8.5 y calidad aprobados. PR160 prepara la incorporación selectiva a develop; validación física pendiente.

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

### FIN-07 — presentación asistida del 303 4T y del 390 de 2026 y borrador PDF, incremento local 15/12/2026

- **Estado:** implantado en local. Diseño y migración aprobados por el usuario el 15/12/2026, incluidas las casillas propuestas desde el fichero con confirmación expresa. Commit local en `feature/fin-fiscal-303-calendar`, sin push ni publicación.
- **Objetivo:** presentar desde Arevantes el 303 del 4T de 2026 y el 390 de 2026, con un borrador PDF revisable antes de la presentación definitiva.

**Comprobaciones en la Sede de la AEAT (15/12/2026):**
- **No existe presentación directa por programa.** El 303 se presenta en el formulario web (importar fichero → «Firmar y enviar» con certificado, Cl@ve o eIDAS). El 390 se presenta por formulario o «Presentación (con fichero)». No hay servicio web, SOAP ni REST. La «Presentación por lotes» del 390 es otra página de la Sede con certificado.
  - Arevantes prepara el fichero y registra el justificante; la firma y el envío son siempre del usuario en la Sede.
- **Diseños:**
  - 390: `dr390e2026.xlsx` sin cambios (SHA-256 `5ce04799…ec15`, igual al usado en FIN-06).
  - 303: la Sede solo publica ya `DR303e27.xlsx` (SHA-256 `9070f275…0078`). Su Nota 4 dice que se usa «a partir del ejercicio 2027». Cambia la página 1 (campo nuevo de 1 posición en 1036) y la página 3 (casillas de resultado de anteriores autoliquidaciones, pago a cuenta de carburantes y rectificativa reordenados).
  - El 4T de 2026 sigue con `DR303e26v101`. Que la AEAT lo acepte solo se confirma con la primera importación real.
- **Borrador oficial:**
  - 303: el botón «Vista previa» del formulario da un PDF con los datos ya cumplimentados, «no válido para presentar»; exige identificarse.
  - 390: el formulario tiene «Vista previa» o «Borrador» en PDF. La vía con fichero solo muestra el contenido, sin PDF.
  - El simulador 390 (sin identificación) solo carga sesiones `.ses`, no ficheros externos.
- **Plazo del 390:** del 1 de enero al 1 de febrero de 2027, según la Sede. El del 303 4T no se ha localizado en las páginas leídas.
- **Instrucciones del 390 de 2026:** no publicadas; la última versión es la de 2025. El bloqueo `instructions_not_published` se mantiene.

**Propuesta:**
1. **Borrador PDF de Arevantes** (dompdf, sin migración):
   - Se genera para cualquier versión del borrador y para cada fichero exportado.
   - Se construye leyendo los bytes del fichero AEAT con el diseño oficial, mediante un lector nuevo (`AeatRecordReader`) inverso del escritor. Así el PDF muestra exactamente lo que importará la AEAT. Una prueba exige que lectura y contenido guardado coincidan.
   - Contenido:
     - marca de agua «BORRADOR — NO VÁLIDO PARA PRESENTACIÓN»;
     - NIF, ejercicio, periodo, tipo de presentación y versión;
     - casillas agrupadas por apartado, con número y descripción oficiales, valor, origen y motivo de lo tecleado;
     - comprobaciones y su estado;
     - versión y SHA-256 del diseño y del fichero, autor y fecha.
   - No imita el impreso de la AEAT: es un documento de revisión de Arevantes.
2. **Revisión oficial:** la pantalla indica el paso «Importar en la AEAT → Vista previa» para obtener el borrador oficial antes de firmar. Arevantes no lo automatiza.
3. **«Presentar en la AEAT»** (sin migración):
   - Lista de pasos con estado: versión confirmada, fichero generado, PDF descargado, enlace oficial del formulario del modelo y ejercicio, y justificante registrado.
   - Los enlaces oficiales se guardan en código con su fuente y fecha de consulta. Si el formulario del ejercicio no está publicado (390 de 2026 hoy), se muestra «No disponible».
4. **Registro de presentaciones (pantalla y rutas para `FiledDeclarationRegistry`):**
   - Datos: modelo, ejercicio, periodo, tipo, número de justificante, CSV, fecha, casillas del justificante, motivo y PDF.
   - Sirve primero para los 303 del 1T al 3T de 2026 presentados fuera de Arevantes (casilla 110 del 4T y totales del 390), y después para el 4T y el 390.
   - Al registrar desde un fichero exportado, las casillas se proponen con los valores del fichero y el usuario confirma expresamente que coinciden con el justificante. Cualquier diferencia queda marcada y bloquea la conciliación (decisión del usuario, 15/12/2026).
5. **Vínculo fichero–presentación** (una migración aditiva):
   - Columna nulable `tax_declaration_export_id` en `filed_tax_declarations`, con clave ajena, solo de anexión y sin relleno retroactivo.
   - La conciliación compara justificante, fichero y ERP casilla a casilla.
6. **Permisos:** administrador con `manage-tax`, como el resto del módulo fiscal.

**Pruebas previstas:**
- Lectura inversa de los tres modelos.
- PDF con marca de agua y SHA-256.
- Registro con justificante: duplicados, cadena de rectificativas y diferencias con el fichero.
- Pantalla y rutas, y acceso denegado.
- Concurrencia en PostgreSQL al registrar dos justificantes del mismo periodo.
- Regresión fiscal y traducciones.

**Dependencias para presentar en enero de 2027:**
- revisión de los documentos pendientes;
- justificantes del 303 del 1T al 3T de 2026;
- instrucciones del 390 de 2026;
- publicación en producción con sus migraciones (decisión del usuario);
- primera importación real del fichero en la AEAT como criterio de aceptación.

**Implantado (15/12/2026):**
- **`AeatRecordReader`:** lee el fichero con el mismo diseño que lo escribió (sobre del 303 y del 390, registros del 347). Comprueba las constantes y la longitud de cada página o registro, y compara el fichero con la versión guardada (`differences`).
- **`DeclarationDraftPdf`** con la vista `pdf.tax-declaration-draft`:
  - borrador PDF con marca de agua, construido desde los bytes del fichero;
  - indica si el fichero coincide con la versión guardada;
  - rutas `tax/declarations/drafts/{draft}/pdf` y `tax/declarations/exports/{export}/pdf`.
- **`AeatFilingLinks`:**
  - 303 de 2026: enlace oficial a «Presentación y servicio de ayuda Pre303», con su fuente (G414) y fecha de consulta;
  - 390 de 2026: «No disponible», porque la Sede (G412) solo ofrece 2025.
- **`DeclarationFileBoxes`:**
  - casillas del registro leídas del fichero (303 por casilla del diseño, 390 por casilla con el primer importe no nulo, 347 por resumen y declarados);
  - comparación justificante–fichero: `matches`, `differs`, `not_declared`, `no_file` y `file_unreadable`;
  - integrada como `file` en las conciliaciones del 303, el 390 y el 347.
- **`FiledDeclarationRegistry`:**
  - `tax_declaration_export_id` opcional; el fichero debe ser de una versión confirmada de la misma declaración, periodo y tipo;
  - exige `matches_export`;
  - un fichero, una presentación;
  - en el 347, si no se teclean declarados, se toman del fichero.
- **Migración `2026_12_15_100000_add_export_link_to_filed_tax_declarations`:**
  - columna nulable y única, con clave ajena en PostgreSQL;
  - en SQLite (solo pruebas) es una columna única sin clave ajena, para no reconstruir la tabla y perder el índice parcial de las originales.
- **Pantalla `/tax/declarations`:**
  - pasos de presentación;
  - enlaces al borrador PDF por versión y por fichero;
  - presentaciones registradas con su comparación;
  - formulario de registro con casillas propuestas, confirmación y PDF del justificante;
  - sin la migración muestra «No disponible».

**Verificación (15/12/2026):**
- `DeclarationFilingRegistrationTest`: 4 pruebas y 78 aserciones (lectura inversa del 303, el 390 y el 347; PDF; registro con y sin fichero; diferencias; 347 desde fichero).
- Regresión fiscal: 102 pruebas y 1.694 aserciones. La regresión detectó la pérdida del índice parcial en SQLite, ya corregida.
- PostgreSQL aislado (`FiscalConcurrencyTest` con dos registros simultáneos del mismo fichero, `BackendTableSecurityTest`, registro y ficheros): 40/40.
- Pint (el aviso en `VatSettlement.php` es anterior), `types:check`, ESLint y Prettier en verde.
- Traducciones: 30 textos en el catálogo y 4 mensajes de servidor en ES y EN.
- PDF revisado visualmente con datos sintéticos.

**Base local `arevantes` (15/12/2026):**
- Migración aplicada con autorización del usuario, tras una copia `pg_dump` en `storage/app/private/backups/arevantes-antes-fin07-20261215-131430.dump`.
- Se conservan el índice parcial de originales y la clave ajena del vínculo.
- `/tax/declarations` muestra el registro de justificantes.

**Pendiente (criterio de aceptación):**
- Registrar los justificantes del 303 del 1T al 3T de 2026.
- Revisar los documentos pendientes.
- Instrucciones del 390 de 2026 y apertura de su formulario: actualizar `AeatFilingLinks` y retirar el bloqueo tras revisarlas.
- Primera importación real en la AEAT.
- Publicación en producción (decisión del usuario).
- Registro manual de declarados del 347 sin fichero: no tiene pantalla (solo desde el fichero).

## Contabilidad — rectificativas de facturas con varias cuentas de ingreso, 23/12/2026 (solo local)

- **Problema:** si el ingreso de una factura está repartido entre dos cuentas (700 y 705) y no hay registro válido de la cuenta de cada línea, contabilizar su rectificativa se rechazaba siempre.
- **Corrección (`AccountingSynchronizer`):**
  - se usa la cuenta actual de cada línea (producto o servicio vinculado) solo si el conjunto de la factura reproduce al céntimo el ingreso contabilizado;
  - si no coincide, se mantiene el rechazo y no se crea ningún asiento;
  - afecta solo a los ingresos de ventas; las compras conservan su comportamiento.
- **Verificación:** `CreditNoteRevenueAccountsTest`, 3 pruebas. Regresión en la copia local y sobre el código publicado (`origin/main`), incluida una factura final que descuenta un anticipo.
- **Dependencia:** las líneas deben estar vinculadas a su servicio del catálogo.
- **Pendiente (criterio de aceptación):** publicar en producción (decisión del usuario). En la copia local, las facturas que descuentan anticipos necesitan además el reparto de anticipos ya publicado en `main`; sin él se mantiene el rechazo.

## Compras — el picking se contabiliza en compras, 23/12/2026 (solo local)

- **Problema:** el cargo adicional de una factura de compra iba siempre a 62400000 (Transportes), aunque fuera preparación de pedido (picking), que forma parte del coste de compra.
- **Implantado:**
  - campo aditivo `purchase_documents.shipping_concept` (`transport` por defecto, `picking`); las facturas existentes no cambian;
  - importe del cargo y selector «Tipo de cargo» en «Registrar factura recibida → Vinculada a pedido», que antes no permitía indicar ningún cargo; el selector está también en la gestión del pedido y en la bandeja de documentos;
  - el picking va a la cuenta de compras del material de mayor importe de la factura o, si no tiene líneas, a la cuenta de compras que corresponda al documento;
  - la nota de abono creada desde la factura hereda el tipo de cargo y devuelve el importe a la misma cuenta;
  - corregido: abonar solo el cargo adicional de una factura con varias cuentas de compra se rechazaba siempre.
- **Límite:** cada factura admite un único cargo adicional, transporte o picking. Si trae los dos, uno debe registrarse como línea del pedido.
- **Verificación:** `PurchasePickingChargeTest`, 5 pruebas, y regresión de compras, contabilidad, impuestos y finanzas en la copia local.
- **Pendiente (criterio de aceptación):** publicar en producción (decisión del usuario) y comprobar allí que una factura con picking se contabiliza en compras.

## Compras — IVA según factura en pedidos y facturas de proveedor, 26/12/2026

- **Problema:** el IVA de cada línea se calculaba siempre como base × tipo. Un pedido de 795,00 € quedaba en 794,99 € (657,02 € + 137,97 €) y no había forma de recoger el céntimo de redondeo del proveedor.
- **Implantado:**
  - campo opcional «IVA según factura» por línea al crear o editar un pedido y al registrar la factura desde la ficha del pedido; vacío, se calcula como antes;
  - admite hasta 2 céntimos de diferencia por línea, el margen que ya aplican los gastos; otra diferencia se rechaza con el importe calculado;
  - la factura de una línea completa al precio pedido hereda el IVA del pedido, también desde «Registrar factura recibida» y la bandeja de documentos;
  - el redondeo no pide aprobación por sí solo; las diferencias de precio o cantidad la siguen pidiendo;
  - abonar la línea completa devuelve el IVA de la factura;
  - sin migraciones: usa `purchase_document_lines.tax_amount`.
- **Límites:** en «Registrar factura recibida → Vinculada a pedido» no hay campo propio (se hereda del pedido). El IVA del transporte se sigue calculando.
- **Verificación:** `PurchaseDocumentaryVatTest` y regresión de compras en la copia local.
- **Publicado:** PR 249, en producción desde el 26/12/2026. El pedido PC-2026-00011 quedó allí en 795,00 €.

## Facturas recibidas — categoría sin valor por defecto, 26/12/2026

- **Problema:** «Registrar factura recibida» dejaba elegida la primera categoría por orden alfabético. Al crear «Alquiler de vehículos», las facturas en las que no se cambiaba la categoría se contabilizaban en 62100001.
- **Implantado:** la categoría empieza vacía («Elige una categoría») y es obligatoria. El servidor ya la exigía.
- **Límite:** los demás desplegables del formulario conservan su valor inicial.
- **Verificación:** `ReceivedInvoiceIntakeTest`, tipos y formato en la copia local.
- **Publicado:** PR 250, en producción desde el 26/12/2026. Comprobado allí que el campo empieza vacío; no se ha enviado una factura de prueba.
