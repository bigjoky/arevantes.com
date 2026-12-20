# Contabilidad — diagnóstico y propuesta de simplificación

19/12/2026. Revisión de código (rama `claude/accounting-module-review-004baf`) y de la
interfaz servida en `http://localhost:8000` (copia `local/integracion`, con datos
locales). Solo lectura: no se ha modificado código ni datos. `accounting:health`
local: 81 asientos contabilizados, 0 descuadrados, 0 sin ejercicio; 2 proveedores sin
cuenta de compras y 1 sin cuenta de servicios.

## 1. Conclusión

El motor contable es sólido (contabilización equilibrada, numeración bajo bloqueo,
correcciones trazables, cierres y decimales exactos en la parte nueva). La sensación
de caos viene de **la capa de producto**: dos generaciones de pantallas conviven,
las mismas funciones se repiten en varios sitios, varias tareas importantes están
escondidas y el vocabulario es técnico o está a medio traducir.

No hace falta otro motor. Hace falta **reordenar lo que ya existe** en 5 destinos
claros y retirar la pantalla antigua.

## 2. Inventario actual

- 12 páginas en `resources/js/pages/accounting` (8.400 líneas con componentes).
  Las dos mayores son dos generaciones distintas de la misma página:
  `index.tsx` (2.121 líneas, antigua) y `workspace.tsx` (1.418, nueva).
- 8 controladores y 31 servicios contables; 45 rutas `accounting/*`.
- 3 navegaciones: `WorkspaceNavigation` (sidebar real), `accounting-navigation.ts`
  (ya no la usa nadie) y la navegación inglesa de `WorkspaceNavigation::section('ACC')`.

## 3. Problemas encontrados

### A. Dos aplicaciones contables en una (crítico para la claridad)

`AccountingController@index` decide en tiempo de ejecución qué página pintar:

- Pantalla nueva (`workspace.tsx`): asientos, plan contable, informes, vista general.
- Pantalla antigua (`index.tsx`): `view=parties`, `view=mappings`, `area=management`
  y `financial_category` (enlaces desde Finanzas).

Consecuencias visibles:

- Al entrar en «Mapeos contables» cambia todo el diseño: doble migas de pan
  (`Finanzas > Contabilidad` dos veces), título de pestaña «Accounting», subtítulo
  equivocado («Diario, libro mayor general e informes…»), botón «Más opciones»
  y el menú lateral deja de marcar la sección.
- La pantalla antigua calcula en cada visita el diario, todas las cuentas, mayor y
  pérdidas y ganancias aunque solo vaya a mostrar mapeos (coste innecesario).
- La pantalla antigua usa `float` y `round()`; la nueva usa `BigDecimal`. Su mayor
  calcula el signo con `type` y no con la naturaleza efectiva
  (`AccountingAccountPolicy::nature`), y el patrimonio suma por `type` en vez de
  `effective_type`. Hoy esas vistas no se muestran, pero el código sigue vivo.
- `ChartOfAccountsController@index` también bifurca: sin `mode=manage` pinta la
  pantalla nueva; con `mode=manage`, otra distinta (`accounts.tsx`). Hay 4 sitios
  para una cuenta: plan contable, gestión de cuentas, ficha y «uso de la cuenta».

### B. Tareas clave escondidas o duplicadas

| Tarea | Dónde está hoy | Problema |
| --- | --- | --- |
| Cerrar / reabrir mes | Botón al pie de la vista general «Ejercicio, cierres y mapeos» → pantalla antigua | Prácticamente invisible; es la tarea mensual más importante |
| Cierre y apertura de ejercicio | Pantalla antigua + Empresa › Configuración fiscal | Repartido en dos módulos |
| Sincronizar asientos | «Más opciones» de la pantalla antigua | Ya corre solo cada 5 min; el botón confunde |
| Cuenta por categoría de gasto / tipo de IVA | «Mapeos» (antigua) **y** «Configuración contable» (`control.tsx`, asignaciones por ficha) | Dos sitios para decidir la misma cuenta |
| Corregir un asiento | «Revertir» (diario), «Corrección» (ficha del asiento) y «Reclasificación» (por lotes) | Tres conceptos para el usuario; no se explica cuándo usar cada uno |
| Revisar incidencias | «Revisión contable» (bandeja) + `accounting:health` (solo consola) | La bandeja no incluye los avisos del informe de salud |
| Importación de asientos | Pestaña visible en Asientos | No existe: capacidad no disponible mostrada como destino |
| Libros oficiales | Entrada del menú | No existe aún; ocupa un hueco del menú |

### C. Cabecera y navegación sobrecargadas

- Los tres botones «Configuración contable», «Revisión contable» y «Reclasificación
  contable» se repiten en cabecera de asientos, plan contable, informes y vista general.
  Son tareas de administración, no de consulta diaria.
- Informes tiene 7 pestañas (Balance, PyG, Diario, Mayor, Sumas y saldos, Patrimonio,
  Flujos) que no caben en pantalla; las dos últimas no tienen datos reales.
- «Libro Diario» aparece como informe y como pestaña de asientos (mismo dato).
- Configuración, Revisión y Reclasificación no tienen migas de pan ni marcan el
  menú lateral; usan «Volver a Contabilidad».
- El plan contable muestra filtros de fecha «Desde/Hasta» sin explicar que afectan
  al saldo, y la columna «Acciones» se parte en dos líneas.

### D. Idioma y vocabulario

- Textos fijos en inglés dentro de las páginas (`'Entry templates'`,
  `Process due entries`, `Finance`, `VAT`, `Fiscal years`, `Sync now`,
  `Trial balance`, `Profit & loss`, `Audited reopening reason`…). En pantalla salen
  traducidos a máquina: «Plantillas de entrada», «Entradas debidas al proceso».
- Plantillas de sistema sembradas en inglés en la migración
  (`Bank fees`, `Record fees charged by the bank.`, `626 debit 100%`).
- Códigos técnicos visibles: `asset_217`, `fuel`, `materials`, `Otro`.
- Textos de ayuda largos y defensivos («Diagnóstico informativo. Ninguna incidencia
  reclasifica ni modifica el histórico automáticamente», «Selección supervisada…»)
  que el usuario tiene que leer antes de poder actuar.

### E. Formularios

- «Nuevo asiento»: cada apunte ocupa dos filas (cuenta/descripción y debe/haber) y no
  muestra totales ni descuadre mientras se escribe hasta guardar.
- Mapeos: una fila con su propio botón «Guardar» por categoría; la categoría
  «Equipos para procesos de información» aparece sin cuenta.
- Reclasificación: 11 filtros antes de ver un solo apunte.

## 4. Propuesta: cinco destinos

```
Contabilidad
├── Resumen        situación, avisos pendientes y estado de los meses (cerrar / reabrir)
├── Asientos       diario con borradores, periódicos y plantillas; nuevo asiento; corregir
├── Cuentas        plan contable + ficha de cuenta con su mayor y su uso (una sola pantalla)
├── Informes       Balance · Pérdidas y ganancias · Sumas y saldos · Mayor · Terceros
└── Ajustes        reglas de cuentas (categorías, IVA, fichas), plantillas, ejercicio y cierres
```

Reglas:

1. **Una sola pantalla por tarea.** Retirar `index.tsx`; sus funciones vivas
   (terceros, mapeos, cierre de meses) pasan a Informes, Ajustes y Resumen.
   Retirar `accounting-navigation.ts`. Unificar plan contable y gestión de cuentas.
2. **Cierre de mes visible** en Resumen: tira con los 12 meses y su estado,
   cerrar/reabrir con motivo. El cierre de ejercicio va en Ajustes › Ejercicio.
3. **Un solo «Corregir»** en la ficha del asiento que guía: anular (reversión),
   corregir importes/cuentas (corrección) o mover varios apuntes (reclasificación).
4. **Avisos en lugar de botones**: Revisión contable pasa a ser el bloque «Pendiente
   de revisar» del Resumen, con contador; incorpora los avisos de `accounting:health`.
   Se quitan los tres botones repetidos de las cabeceras.
5. **No mostrar lo que no existe**: fuera «Importación», «Libros oficiales»,
   «Patrimonio» y «Flujos» del menú hasta que tengan backend; siguen en el roadmap.
6. **Español completo**: mover textos a `lang/es.json`/`en.json`, traducir plantillas
   de sistema con una migración de datos y ocultar códigos técnicos.
7. **Formulario de asiento compacto**: una fila por apunte (cuenta · concepto · debe ·
   haber), totales y diferencia en vivo, botón contabilizar desactivado si descuadra.

## 5. Fases propuestas

| Fase | Contenido | Riesgo |
| --- | --- | --- |
| 1. Orden y limpieza | Menú de 5 destinos; quitar botones repetidos y pestañas sin backend; migas y menú activo en todas las páginas; textos ES/EN y plantillas de sistema en español | Bajo: sin cambios de datos |
| 2. Retirar la pantalla antigua (hecha en rama) | Terceros → Informes; mapeos → Ajustes (fusionado con asignaciones); cierre de meses → Resumen; eliminar `index.tsx` y la rama del controlador; redirecciones de URLs antiguas | Medio: requiere pruebas de cierres y permisos |
| 3. Cuentas unificadas (hecha en rama) | Plan contable + gestión + ficha + uso en una pantalla con panel lateral | Medio |
| 4. Tareas guiadas (hecha en rama) | «Corregir» único; formulario de asiento compacto con descuadre en vivo; bandeja de revisión dentro del Resumen | Medio |
| 5. Pendientes de roadmap | Importación, libros oficiales, patrimonio, flujos, diarios/series | Ya registrados (UI-SIDEBAR-0x, UI-JOURNAL-0x) |

Cada fase se valida con la suite Laravel, TypeScript, ESLint, catálogo ES/EN y
revisión visual en `localhost:8000` (escritorio y móvil) antes de darla por cerrada.
Ninguna fase se considera publicada por estar probada en local.
