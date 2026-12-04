# COM-01, TES-01 y FV-01: auditoría y propuesta técnica — 10/11/2026

Estado: trabajo local parcial, sin publicación. Auditoría estática del código de este checkout, no inventario de datos ni certificación de producción. Los diseños siguientes son propuestas, no capacidades activas. No se han introducido datos ni migraciones.

## Mapa y reutilización

| Dominio | Fuente actual y relaciones | Riesgo o dependencia |
| --- | --- | --- |
| Personal y permisos | `User.person_id` → `Person`; `PermissionProfile`, `Permission`, excepciones por usuario y `PermissionResolver`; gates en `AppServiceProvider` | Los permisos comerciales y financieros actuales no equivalen a autorización individual para comisiones ni caja reservada. |
| CRM | `Opportunity.person_id`, `owner_user_id`, `installation_id`; etapas e histórico `OpportunityStageHistory` | Propietario individual actual no prueba reparto histórico. La conversión existente usa cierres won/(won+lost); periodos y cohortes deben indicarse. |
| Instalaciones | `Installation.person_id`, `commercial_user_id`, órdenes, presupuestos, compras y oportunidades | La asignación actual no es un historial ni demuestra que todas las operaciones estén vinculadas; no sumar por cliente como sustituto. |
| Presupuestos | `Quote` → oportunidad/instalación/persona, líneas, versiones e historial; venta `SalesDocument.quote_id` | Versiones y documentos derivados no son ventas independientes; importe presupuestado no es ingreso. |
| Facturación y cobros | `SalesDocument` → instalación, documento origen, líneas y `SalesDocumentPayment`; facturas y abonos emitidos; pagos parciales y anulación | Separar neto sin IVA, IVA y cobro bruto; abono no es cobro. Referencia a instalación puede faltar. Revisar el signo efectivo de abonos antes de agregar. |
| Costes | Movimientos de stock y líneas con `unit_cost` nullable, órdenes y `TimeEntry`, compras, gastos | `ProjectProfitability` usa float y sustituye costes ausentes por cero. `TimeEntry.cost` usa float; una tasa cero por defecto no demuestra coste conocido. Evitar doble imputación compra/consumo y servicios/gastos. |
| Tesorería y contabilidad | `BankTransaction`, conciliaciones, `SupplierPayment`, cobros, `JournalEntry`, `AccountingSynchronizer`, cuenta 570 | Ya hay método efectivo y contabilización; no existe aquí un libro físico de caja ni garantía de control legal integral. No generar otro asiento para un mismo origen. |
| Catálogo | `Product`, componentes, proveedores/precios, existencias y reservas | Hay precio/coste, líneas de negocio y stock; no se ha demostrado cobertura estructurada suficiente para compatibilidad eléctrica, disponibilidad futura ni vigencia comercial. |
| Proyectos | La instalación es el vínculo operativo económico disponible; `PortfolioProject` corresponde al portafolio web | No introducir un proyecto económico duplicado ni confundir portfolio con instalación. |
| Documentos y IA | Hay archivos de documentos, conocimiento y servicios de IA existentes | No se ha acreditado autorización, tratamiento, proveedor, retención o aislamiento para facturas eléctricas de clientes. No enviar documentos a IA. |

Antecedente importante: `docs/economic-integrity-audit-2026-10-26.md` identifica riesgo de doble identidad entre compras y gastos. Sus pruebas históricas no son pruebas ejecutadas en esta intervención. El código actual de `SalesDocumentPayment` sí contiene anulación y enlace a reverso; no debe asumirse que una fotografía documental antigua describe todo el estado actual.

## Centro económico por instalación: contrato propuesto

Proyección de lectura, no tabla de importes maestros. Cada dato lleva valor decimal o null, moneda, fecha/intervalo, estado, fuente y cobertura (completa/parcial/desconocida). Un cero requiere evidencia de cobertura completa. Estados: estimado (presupuesto vigente y estimaciones), comprometido (pedido/contrato no consumido), devengado (hecho económico, pendiente de documento cuando corresponda), facturado (documentos emitidos netos de rectificaciones), cobrado (recibos activos), pagado (pagos activos). No son sinónimos ni deben sumarse entre estados. Identificar vinculaciones ausentes en una cola de revisión, sin inferirlas por coincidencia.

Margen verificado = ingreso elegible sin IVA menos costes efectivamente imputables sin duplicidad, solo cuando existe cobertura certificada de materiales, horas, servicios y otros costes; rentabilidad = margen / ingreso elegible, null si ingreso cero o cobertura insuficiente. Comisiones son coste separado, con criterio explícito de inclusión. Diferenciar acumulado de vida de instalación y periodo de ocurrencia; jamás deducir coste de compra y consumo del mismo material a la vez. El seguimiento de cobertura y tratamiento de IVA no recuperable requiere decisión contable.

## COM-01: modelo y controles propuestos

- Reutilizar usuario/personal. Añadir ficha comercial solo para atributos comerciales, referenciada a usuario, sin replicar identidad. Una tabla de asignaciones históricas a oportunidad e instalación con vigencia, proporción decimal y evidencia; vigilar suma y solapamiento bajo bloqueo transaccional.
- Objetivos versionados por comercial, periodo, unidad, medida y ámbito; null cuando no exista objetivo. Métricas con definición, fechas y permisos; no presentar margen incompleto como real.
- Regla con identidad y versiones inmutables publicadas: vigencia por fecha efectiva, prioridad explícita, categoría, base, tramos, condiciones, tratamiento de impago/cancelación y contrato. Índices/constraints y serialización por ámbito para impedir que dos reglas aplicables compartan prioridad; con categorías jerárquicas o comodines se necesita validación de intersección de ámbitos, no solo índice por campos. Ambigüedad bloquea liquidación.
- Liquidación y líneas: idempotency key única y huella de intención; origen, comercial, asignación, moneda, base, cálculo, snapshot canónico de versión y evidencia. Estados estimada → devengada → aprobada → pagada; anulación/correcciones como eventos y contrapartidas, nunca edición silenciosa de snapshot. Modelar pago parcial con enlaces a pagos existentes y saldo calculado; no marcar pagada hasta completar. Aprobación distinta del cálculo y auditoría de actor, momento, motivo y autorización excepcional.
- Control de concurrencia: bloquear en orden clave de intención → instalación/origen → regla/asignaciones → liquidación → pagos; validación y escritura en una transacción. Unicidad por evento económico y beneficiario, no por importe. Las rectificativas y cambios retroactivos deben producir ajustes identificados, no alterar el pasado.
- Este checkout solo incorpora una operación aritmética aislada de porcentaje en `CommissionCalculation`, no un motor de reglas ni una liquidación. No está conectada a rutas ni datos; una base desconocida devuelve null y las correcciones negativas requieren otro flujo.

## Matriz propuesta de permisos (ninguno concedido por este documento)

| Acción | Permiso nuevo propuesto | Alcance y restricciones |
| --- | --- | --- |
| Ver rendimiento propio | `commercial.performance.own` | Solo asignaciones propias; sin costes o remuneración ajena. |
| Comparar equipo | `commercial.performance.team` | Ámbito de equipo autorizado; valores económicos sujetos a permiso específico. |
| Ver liquidaciones propias / ajenas | `commission.view.own` / `commission.view.team` | Filtrado en consulta y política de recurso, incluida API y exportación. |
| Gestionar reglas y excepciones | `commission.rules.manage` | Versionado, motivo y auditoría; no implica aprobación ni pago. |
| Aprobar / registrar pago | `commission.approve` / `commission.pay` | Separación de funciones, control de importe, vínculo al pago autorizado. |
| Ver / operar caja | `cash.view` / `cash.record` | Solo cajas asignadas; detalle y anexos fuera de respuestas generales. |
| Conciliar / corregir / administrar | `cash.reconcile` / `cash.reverse` / `cash.manage` | Doble control para diferencias y reversos; auditoría también de accesos sensibles. |
| FV ver/editar/aprobar/borrar | `pv.view`, `pv.edit`, `pv.validate`, `pv.delete` | Acceso por expediente e instalación; presupuesto requiere además permiso real de presupuestos. |

Cada gate debe pasar por el resolvedor y políticas en servidor; verificar denegaciones, ámbito propio, consultas parciales Inertia, API, búsquedas, exportaciones y archivos. Los roles actuales no conceden automáticamente nuevos permisos sensibles. Definir administradores, segregación y retención con responsables antes de activar.

## TES-01: especificación lista para implementación condicionada

1. Entidades aditivas: caja/custodio con ámbito; movimiento inmutable (tipo, fecha efectiva y zona, importe decimal, moneda, actor, caja, origen y justificante restringido); traspaso con dos patas atómicas; arqueo con importe contado, esperado y diferencia; evento de revisión. Relacionar pago/cobro y asiento existentes, identificando un único origen; unique por origen/evento y clave de idempotencia. Prohibir borrado; reverso enlazado y motivo bajo bloqueo de caja, con sincronización contable existente.
2. Crear/registrar una operación y su efecto autorizado en la misma transacción; bloquear cajas en orden de ID, comprobar saldo y autorización, repetir con misma clave y huella devuelve resultado, clave con contenido distinto falla. Reconciliación y diferencias con responsable independiente. Determinar tratamiento de fecha de negocio y cortes cerrados.
3. Evaluar la operación completa, no la fracción: identificar contrato/operación y sumar todas sus partes, con moneda y fecha jurídica. El artículo 7 de la Ley 7/2012 establece la prohibición aplicable a operaciones desde 1.000 EUR cuando interviene empresario/profesional, y condiciones específicas para determinados pagadores no residentes; consultar texto vigente y validar con asesoría antes de poner reglas en producción: https://www.boe.es/buscar/act.php?id=BOE-A-2012-13416 . Si importe total, identidad o vinculación es desconocida, bloquear y enviar a revisión, no declarar legal automáticamente. El control debe interceptar también rutas existentes de cobros/pagos en efectivo; un submódulo aislado no cubre el riesgo.
4. Histórico: informe de solo lectura de cobros/pagos y asientos 570, conciliación por identificadores y evidencia, clasificación de diferencias y revisión humana; no insertar movimientos o asientos retroactivos. Inventario de permisos, backups, retención y anexos antes de pruebas con datos reales.

## FV-01: especificación lista para implementación condicionada

1. Expediente ligado a instalación/persona existente; carga privada, límites de tamaño, tipos comprobados por contenido, análisis de malware y procesamiento aislado, hashes y acceso autorizado. Definir calendario de retención/borrado, copias y conservación legal antes de activar. OCR local o proveedor aprobado contractualmente: dato extraído, página/zona, confianza, revisión humana, fuente y versión. Ningún documento real a IA sin garantías. La ausencia de proveedor es capacidad no disponible.
2. Datos: CUPS, periodo, potencia por periodo, consumos y tarifa, fechas e importes con unidades y origen; distinguir lecturas/consumos facturados, estimados y entradas manuales. Validar coherencia y permitir corregir conservando trazabilidad. Solicitar anualidad, ubicación, orientación/inclinación/sombras, horarios, batería y vehículo; valores incompletos se declaran como tales.
3. Motor determinista versionado: fuente de irradiación verificable (por ejemplo PVGIS de la Comisión Europea, https://joint-research-centre.ec.europa.eu/photovoltaic-geographical-information-system-pvgis_en ), coordenadas, periodo y versión registrados; hipótesis sobre pérdidas, degradación, tarifas, calendario y horizonte. Simular balance horario y escenarios de incertidumbre, sin inventar perfiles ni atribuir precisión inexistente. Separar salida preliminar de verificada por técnico.
4. Catálogo: normalizar ficha técnica versionada de panel, inversor, batería y cargador; compatibilidad de tensión/corriente/string, potencia, fases, comunicaciones, garantías y límites; capturar precio vigente, stock y margen con procedencia. Si falta parámetro, combinación no verificada y no proponible como compatible. Optimización multiobjetivo por coste, autoconsumo, ahorro, retorno y disponibilidad; mostrar alternativas con/sin almacenamiento/cargador y restricciones.
5. Crear borrador de `Quote` mediante los servicios existentes, con líneas procedentes de productos reales, snapshot de hipótesis y referencias; no aprobación ni emisión automática. Requiere validación técnica/comercial y permiso de creación.

## Verificación necesaria antes de activar

Pruebas PostgreSQL sobre bases desechables: precisión y límites, cobertura desconocida, exclusiones de abonos, permisos y fugas en todas las vías, reglas solapadas simultáneas, reparto y pagos concurrentes, idempotencia con huella distinta, reversos y conservación de evidencia, operaciones de caja fraccionadas, facturas de muestra sin datos reales, OCR y compatibilidad con entradas incompletas, y flujo frontend completo. Migraciones siempre aditivas, sin backfill ficticio; ensayar instalación y rollback sin destruir evidencias. No se declara lista ninguna de estas fases sin dichas pruebas.
