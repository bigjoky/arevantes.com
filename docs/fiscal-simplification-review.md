# Fiscal — diagnóstico y propuesta de simplificación

22/12/2026. Revisión de código, pruebas de reproducción en una copia aislada e interfaz
servida en `http://localhost:8000` (copia `local/integracion`, datos locales). El diagnóstico
se hizo sin modificar código ni datos; la fase 0 se publicó después (PR 222) y las fases 1 a 4
están implementadas en la rama `claude/fiscal-fase-1`, sin publicar. Lo que sigue describe
cómo estaba antes; el estado actual y los límites están en FISCAL-SIMPLE de `roadmap.md`.

Versión de referencia: la rama del PR `bigjoky/arevantes.com#220`
(`claude/erp-fiscal-adaptation-6336ca`), abierta y sin fusionar, que es la más completa.
`main` solo tiene una parte: ni borradores 303/390/347, ni ficheros AEAT, ni calendario.

Cada hallazgo indica cómo se sabe: **[probado]** con prueba o datos locales,
**[visto]** en pantalla, **[leído]** solo en código.

## 1. Conclusión

1. **Hay un error de cálculo grave**: el libro de facturas emitidas pierde facturas y el
   IVA repercutido sale de menos. Está también en `main`. Va antes que cualquier rediseño.
2. **El caos es real y tiene una causa concreta**: el mismo trabajo (el 303 trimestral)
   está repartido en cinco pantallas, dos registros de presentación y dos cálculos de IVA
   que dan cifras distintas.
3. **Falta función en pantalla, no motor**: calendario de vencimientos, inversión del
   sujeto pasivo, IVA de importación y conciliación de lo presentado ya están programados,
   pero ninguna pantalla los usa.

No hace falta reescribir el motor. Hace falta corregirlo, dejar una sola fuente por dato y
**una sola pantalla por trimestre**.

## 2. Inventario

- 45 servicios en `app/Services/Tax`; unas 15.400 líneas con páginas y componentes.
- 14 páginas (7.691 líneas). Las mayores: `fiscal/workspace.tsx` (1.425), `tax/index.tsx`
  (1.227), `tax/model303.tsx` (936) y `tax/declaration-drafts.tsx` (796).
- Menú: Impuestos, Modelos y Periodos fiscales, con 12 pestañas. Fuera del menú quedan
  `/tax`, `/tax/issued`, `/tax/received`, `/tax/models/303`, `/tax/declarations`,
  `/corporate-tax`, `/company-fiscal`, `/company-fiscal/census` y las fichas de
  clasificación, a las que se llega por enlaces sueltos.

## 3. Errores de cálculo

### 3.1 El libro de emitidas solo conserva una factura por tipo de IVA — crítico [probado]

`VatReport::issued()` devuelve los grupos con el tipo («21.00») como clave y `flatMap` los
mezcla: cada factura sustituye a la anterior del mismo tipo. El código es idéntico en
`main`, `local/integracion` y el PR 220, y existe desde el 13/07/2026.

| Comprobación | Esperado | Obtenido |
| --- | --- | --- |
| 4T 2026 local, 6 documentos emitidos | IVA 317,63 € (cuenta 477) | 1 factura, IVA 2,63 € |
| Prueba: facturas de 1.000, 2.000 y 100 € al 21 % en 1T | casilla 07 = 3.100; 09 = 651 | casilla 07 = 100; 09 = 21 |

Afecta al libro y su CSV, la liquidación, la vista previa del 303 y los ficheros 303 y 390.
El 347 no usa este libro.

- La **liquidación interna** sí se bloquea, porque exige que libros y contabilidad cuadren.
- El **303 para la AEAT no se bloquea**: con el descuadre de la prueba, la propuesta sale con
  cero avisos (`DeclarationProposal::model303` no mira la conciliación).
- Los tests actuales no lo detectan: ninguno falla con el error presente.

**Arreglo**: añadir `->values()` a esa agrupación, una prueba con varias facturas del mismo
tipo y un bloqueo del fichero cuando libros y contabilidad no cuadren. Probado en la copia:
la prueba da 3.100 / 651, cuadra con contabilidad y los tests fiscales siguen pasando.

**Comprobar aparte**: cualquier libro, CSV o cifra de IVA repercutido sacada de Arevantes
desde julio, si se usó para presentar o se envió a la asesoría. No se ha consultado producción.

### 3.2 Dos cálculos de IVA distintos [probado]

El panel (`FiscalWorkspace`) cuenta solo gastos de tipo factura, en euros, por fecha de
emisión. `/tax` (`VatReport`) cuenta también tiques y simplificadas, por fecha de registro.

| IVA soportado local | Panel | `/tax` |
| --- | --- | --- |
| 1T 2026 | 405,78 € | 439,95 € |
| 3T 2026 | 7,57 € | 14,52 € |

Además, los tiques y facturas simplificadas entran como IVA deducible al 100 %. Como norma
general la deducción exige factura completa o simplificada con los datos del destinatario:
**el criterio debe confirmarlo la asesoría**.

### 3.3 Lo pendiente de compensar no llega al trimestre siguiente [probado]

Con un 1T presentado a compensar (−100 €) y un 2T de 210 €, la liquidación da 210 € a pagar,
no 110 €, y el asiento lleva 210 € a la 4750. El borrador del 303 sí tiene las casillas 110
y 78, así que asiento y pago no coincidirían con el modelo.

### 3.4 Impuesto sobre Sociedades

- **Resultado duplicado al reabrir un ejercicio [probado]**: 1.000 € antes de cerrar, 1.000 €
  cerrado, **2.000 € reabierto**. `CorporateTaxCalculator::accountingResult` excluye el cierre
  pero no su reversión.
- **Plazo calculado siempre el 26 de julio [probado]**: el plazo es el 25, o el siguiente día
  hábil. Para el ejercicio 2026 el 26/07/2027 es correcto por casualidad (el 25 es domingo);
  para 2024, 2027, 2028 y 2029 da un día de más.
- **[leído]** La base negativa se recorta a 0 y no queda registrada para compensar; los
  ajustes se teclean sin límites; no genera asiento ni pago, y no existe el modelo 202.

### 3.5 Menores [leído]

- IVA del transporte fijo al 21 % aunque existe `PurchaseSetting.shipping_tax_percent`.
- El pago del IVA usa cuentas genéricas 572/570, sin elegir banco.

## 4. Por qué resulta caótico

### A. El 303 está repartido en cinco sitios [visto]

| Pantalla | Qué hace | Qué confunde |
| --- | --- | --- |
| Modelos | Dos tarjetas «Modelo 303» («Abrir preparación» y «Abrir ficheros») | No dice cuál es la buena |
| `/tax` | Liquidación contable, asiento, presentación y pago | Marca «Impuestos», no «Modelos» |
| `/tax/models/303` | Casillas y diagnósticos | Avisa de que «no es una declaración ni se puede presentar» |
| `/tax/declarations` | Versiones, fichero AEAT y justificante | Tabla de campos «DP30301#11», huella SHA-256 |
| Clasificación por factura | Revisar cada documento | Una pantalla por factura, nada en bloque |

### B. La presentación se registra dos veces [leído]

`tax_returns` y `filed_tax_declarations` guardan cada uno fecha, referencia y justificante
sin relacionarse. Solo el primero protege el periodo y permite pagar; solo el segundo
alimenta las casillas del trimestre siguiente. Quien registre uno solo deja el otro a medias.
«Modelos» únicamente lista el primero, así que un 390 o 347 presentado nunca aparece.

### C. Hecho pero sin pantalla [leído]

| Función | Situación | Consecuencia |
| --- | --- | --- |
| Calendario y obligaciones | Solo se carga por consola; 0 registros locales | «Próximo vencimiento: Pendiente de verificar» siempre |
| Impuestos en la previsión de tesorería | Depende de las obligaciones | Los impuestos no aparecen en la caja prevista |
| Inversión del sujeto pasivo e intracomunitarias | Servicio con pruebas | No se pueden registrar |
| IVA de importación | Servicio con pruebas | No se puede registrar |
| Conciliación de 303/390/347 presentados | Servicio con pruebas | No se ve si lo presentado coincide |

### D. Pantallas que no responden [visto]

- El panel no contesta a «¿cuánto me toca y cuándo?»: «Resultado IVA definitivo: No
  disponible», aunque `/tax` lo calcula. En móvil mide 4.255 px de alto.
- Pestañas sin contenido real: Otros impuestos, Retenciones, Modelos informativos,
  Periodos de retenciones y Cierre fiscal.
- «Configuración fiscal» se repite en varias pantallas; los ejercicios están en «Periodos» y
  en Empresa; los tipos de IVA, en «Impuestos» y en Contabilidad › Ajustes.
- La pantalla de ficheros abre siempre en 2026 y 1T, sea cual sea la fecha.

### E. Idioma [visto]

Inglés suelto («AEAT instructions for 2026», «Permanent positive adjustments», «Issued VAT
review diagnostics», «quarter 4»), traducciones automáticas erróneas («Tasa de IVA», «Salida
de documentos IVA», «Ventana de relleno» por plazo de presentación, «Partido» por cliente,
«bloquear el acuerdo») y avisos defensivos que hay que leer antes de poder actuar.

### F. Exceso de fricción [leído]

Motivo de 10 caracteres para guardar, doble confirmación y revisión factura a factura: en
local, 0 de 19 gastos revisados. Ver exige `view-finance`, liquidar `manage-tax`, y generar
ficheros `manage-tax` más rol de administrador.

## 5. Propuesta

```
Fiscal
├── Resumen        cuánto sale este trimestre, cuándo vence y qué falta
├── IVA            un trimestre, una pantalla: el 303 completo
├── Facturas       emitidas y recibidas, con revisión en bloque y CSV
├── Otros modelos  390, 347 y 200: plazo, estado y justificante
└── Ajustes        datos censales y calendario
```

**La pantalla de IVA** sustituye a las cinco actuales. Cuatro trimestres arriba y pasos en
orden; cada uno dice si está hecho y qué falta:

1. **Facturas** — cuántas faltan por revisar, con acceso directo y en bloque.
2. **Cuadre** — libros frente a contabilidad; si no cuadra, qué documento lo causa.
3. **Resultado** — a pagar o a compensar, descontado lo pendiente. Casillas en un desplegable.
4. **Presentar** — descargar el fichero, enlace a la AEAT y registrar el justificante **una vez**.
5. **Pagar** — elegir banco, o dejarlo pendiente de compensar.

El asiento se genera al registrar la presentación, no como trámite aparte.

Reglas:

1. **Un solo cálculo de IVA** para panel, libros, liquidación y modelos.
2. **Un solo registro de presentación**, que protege el periodo, permite pagar y alimenta el
   trimestre siguiente.
3. **Revisar excepciones, no todo**: proponer la clasificación de facturas nacionales
   corrientes y confirmar en bloque; a mano, solo las dudosas.
4. **No mostrar lo que no existe**: retenciones (111/115/190) y 202, al roadmap.
5. **Cada dato en un sitio**: ejercicios y series en Empresa; tipos de IVA en Contabilidad.
6. **Español llano**; versiones, huellas y códigos de campo, en «Detalle técnico».
7. **Se conserva la trazabilidad**: versiones, justificantes y auditoría no se eliminan. Las
   direcciones antiguas redirigen.

## 6. Fases

| Fase | Contenido | Riesgo |
| --- | --- | --- |
| 0. Corregir cálculos (publicada) | 3.1 y Sociedades (3.4: reapertura y plazo). El bloqueo del 303 por descuadre queda para el PR 220, donde está ese código | Bajo: pocos cambios, con pruebas |
| 1. Orden y limpieza (hecha en rama) | Menú de 5 destinos, fuera pestañas vacías y repetidas, español completo, Resumen con resultado y bloqueos | Bajo: sin cambios de datos |
| 2. Pantalla única de IVA (hecha en rama) | Pasos, un solo cálculo (3.2), compensación (3.3) y registro único de presentación | Alto: migración y asientos |
| 3. Revisión en bloque (hecha en rama) | Propuesta automática y confirmación múltiple; pantallas de inversión del sujeto pasivo e importación | Medio |
| 4. Plazos y otros modelos (hecha en rama) | Calendario visible y conectado a Tesorería; 390, 347 y 200 en una lista con su conciliación | Medio |

Dependencias: el PR 220 toca los mismos ficheros. La fase 0 no depende de él; las fases 1 a 4
deben partir de `main` con el PR 220 ya fusionado. La fase 2 necesita el criterio de la
asesoría sobre tiques y simplificadas.

## 7. Comprobaciones

- Tests fiscales de la rama del PR 220: 277 ejecutados, 253 correctos, 24 omitidos, 0 fallos.
- Con el arreglo de 3.1, mismo resultado. En una ejecución en paralelo falló un test del 347
  (`file_unreadable`); repetido aislado pasó 3 de 3, y su bloque completo también. Lo más
  probable es que las ejecuciones simultáneas compartieran la carpeta temporal de ficheros.
- Los tests usan SQLite, donde una factura del día 1 del trimestre queda fuera del libro.
  Comprobado que en PostgreSQL ese día sí entra: afecta a los tests, no a la aplicación.
- Fases 1 a 4, sobre el código final con `main` incorporado: batería completa en SQLite, 1.642
  correctas, 85 omitidas y 0 fallos; 95 pruebas fiscales en PostgreSQL 18 desechable, todas
  correctas; migración aplicada, revertida y vuelta a aplicar. Pantallas revisadas en escritorio
  y móvil con datos de prueba.
- No revisado en las fases 1 a 4: datos reales en `localhost:8000`.
- No revisado: producción, presentación real en la AEAT y validez de los ficheros generados.
