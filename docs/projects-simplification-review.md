# Proyectos — diagnóstico y propuesta de simplificación

22/12/2026. Revisión de código (rama `claude/interesting-diffie-abad35`, `53c4667d`) y de
la interfaz servida en `http://localhost:8000` (copia `local/integracion`, con datos
locales y usuario administrador). Solo lectura: no se ha modificado código ni datos, ni
se ha pulsado ninguna acción que guarde o borre. No se ha ejecutado PHPUnit.

Límite: en local solo hay 3 proyectos (1 finalizado y 2 de demostración), sin órdenes de
trabajo, equipos, contratos ni incidencias. Las pantallas de esas funciones se han visto
vacías; su comportamiento con datos se ha leído en el código. No se ha consultado producción.

**Actualización del 23/12/2026:** las fases 0, 1, 2, 3 y 4 se implantaron después de este diagnóstico, que
describe la situación anterior. El estado vigente está en PRJ-SIMPLE del [roadmap](roadmap.md).

## 1. Conclusión

La base es buena: el paso de presupuesto a proyecto, los bloqueos técnicos y económicos, el
cálculo de márgenes y la auditoría están bien resueltos. El caos viene de que **un mismo
registro se presenta como dos cosas**: «Proyecto» e «Instalación» son la misma ficha, con
dos menús, dos listas, dos altas y dos direcciones. Encima conviven la pantalla nueva
(que informa pero casi no deja hacer nada) y la antigua (que tiene las funciones reales,
escondidas tras «Gestionar instalación»).

No hace falta otro motor. Hace falta **una sola ficha de proyecto, una sola lista y un solo
espacio de postventa**, y corregir antes unos pocos riesgos sobre los datos.

## 2. Inventario actual

| Destino | Qué es | Observación |
| --- | --- | --- |
| `/execution` | Panel de proyectos | No está en el submenú; se llega pulsando «Proyectos» |
| `/execution/projects` y `/installations` | Dos listas del mismo registro | En local muestran las mismas 3 filas |
| `/execution/projects/{id}` y `/installations/{id}` | La misma ficha con 8 y 7 pestañas | Cambian la miga y el menú activo |
| `/installations/{id}?tab=manage` | Pantalla antigua (`legacy-show.tsx`, 2.178 líneas) | 3.209 px de alto; reúne las funciones que faltan en la ficha |
| `/installations/create`, `/execution/projects/create` | Dos altas | La segunda solo lista presupuestos aceptados |
| `/engineering` | Expedientes técnicos | Fuera del submenú |
| `/after-sales?view=installations`, `/after-sales`, `/maintenance`, `/assets`, `/contracts-services`, `/after-sales/quality` y mejoras | Siete pantallas de postventa | Con nombres, cabeceras y menú activo distintos |
| `/installations/{id}/municipal-procedures` | Trámites municipales | Solo en `local/integracion` |

## 3. Problemas encontrados

«Visto» = comprobado en pantalla o en la base local. «Código» = leído, sin reproducir.

### A. Errores y riesgos sobre los datos

1. **Borrar una instalación no pide confirmación ni comprueba nada** (botón visto;
   comportamiento en código y reglas de la base comprobadas). `legacy-show.tsx:1875` envía el
   borrado con un clic e `InstallationController::destroy` no pone condiciones. La base
   elimina en cascada presupuestos, órdenes de trabajo, equipos, reservas de material,
   incidencias, planes de mantenimiento, actividades, monitorización y, en local, trámites
   municipales. Facturas, compras y gastos se conservan pero pierden el vínculo. Solo se
   impide si existen revisiones económicas, porque la base lo rechaza.
2. **Enlace a una página inexistente** (código y prueba automática). El bloque «Proyecto»
   enlaza a `/execution/projects/{id}`, que devuelve 404 si no hay referencia. El alta manual
   no la genera, así que esas instalaciones tampoco aparecen en la lista de proyectos.
3. **Aceptar un presupuesto hace retroceder el proyecto** (código).
   `QuoteStatusWorkflow.php:100` pone la instalación vinculada en «Aprobada» sin mirar si ya
   estaba en curso o terminada.
4. **Estado editable a mano y también automático** (visto y código). El formulario ofrece los
   8 estados sin comprobaciones; las órdenes de trabajo los vuelven a escribir después.
5. **Facturado calculado de tres formas** (código). El recorrido ignora los abonos, el cierre
   los resta y los costes excluyen además las anuladas. Con un abono, el recorrido puede
   decir «Comprobado» y el cierre exigir una excepción.
6. **Guardar puede borrar el presupuesto estimado** (código). Quien edita sin permiso de
   finanzas recibe el campo vacío y lo guarda vacío. Ningún perfil local reúne hoy esa
   combinación; falta comprobar producción.
7. **«Siguiente paso» desorienta** (visto). A un proyecto finalizado en 2023 le pide
   «Preparar presupuesto», porque toma el primer bloque sin completar en orden fijo.
8. **Situación financiera vacía** (visto). La pantalla antigua muestra una insignia en blanco
   y «—»: el servidor no envía ese dato.
9. **«Valor total» del panel mezcla cosas** (código): suma cancelados, junta presupuestos
   aceptados con estimaciones y lleva IVA, mientras Costes trabaja sin IVA.

### B. Lo mismo en varios sitios

- «Proyectos» e «Instalaciones» duplican menú, lista, filtros y ficha.
- Tras crear o editar un proyecto se acaba en `/installations/{id}`: cambia el menú activo y
  se pierde el contexto.
- La pestaña «Instalación» solo contiene un enlace a la ficha en la que ya se está. La
  pestaña «Presupuesto» muestra número, fecha e importe, o una frase si no hay.
- El resumen repite cliente, tipo, estado, potencia y fechas en la cabecera, el recorrido,
  «Información general», «Instalación» e «Hitos».
- Los costes salen en la ficha nueva y en la antigua con presentaciones distintas.
- El panel repite en el gráfico las mismas cifras que en las tarjetas.

### C. Lo importante está escondido y lo secundario delante

- Personas vinculadas, monitorización, incidencias, actividades, alta de equipos, garantías,
  asistente Arevia y notas solo se gestionan en la pantalla antigua.
- El resumen abre con 10 bloques. En un proyecto sin datos, 7 dicen «Sin registrar» y al menos 9
  «Responsable: Sin asignar», antes de ver cliente o dirección. En móvil mide 4.028 px,
  unas cinco pantallas.
- El panel no dice qué requiere atención: ni bloqueados, ni atrasados, ni sin técnico, ni
  terminados sin facturar.
- El cierre del expediente es un formulario con seis decisiones distintas en un desplegable y
  motivo obligatorio en todas.
- «Nuevo proyecto» no crea nada: si no hay presupuestos aceptados, es una página sin salida.
- La lista usa 7 fases, 3 selectores, más filtros, orden y dirección; su columna de acciones
  «···» solo abre la ficha.

### D. Postventa repartida

- «Postventa», «Atención al cliente», «Mantenimiento», «Activos», «Contratos y servicios»,
  «Calidad del servicio» y «Mejoras» son pantallas sueltas sin navegación común.
- «Activos» marca Instalaciones en el menú; «Atención al cliente» y «Calidad» no marcan nada.
- «Atención al cliente» y «Calidad» abren con 7 y 10 indicadores, casi todos a cero.
- En «Calidad», «Aplicar filtros» tapa el selector Responsable y «Limpiar» se corta a unos
  1.200 px de ancho.
- `renderWorkspace` carga todas las instalaciones, incidencias y planes sin paginar.

### E. Idioma y formularios

- Visto en pantalla: «lead», «updated», «Survey», «System kW», «Panels», «Inverter»,
  «healthy», «Installation operating normally», «Plant code», «Last sync», «Margen committed»,
  «Editar installation».
- Traducciones que confunden: «Anular» por «Cancelar», «Propietario comercial» por
  «Comercial responsable», «Finalizados» como estado de un solo proyecto.
- El mismo estado cambia de nombre: «Pendiente» en la ficha, «lead» en el formulario.
- El formulario de edición tiene 47 campos y 2.613 px; mezcla datos de obra, estado, fechas
  que ya calculan las órdenes, monitorización y legalización.
- Planificación, Equipos y Documentos pueden mostrar códigos internos sin traducir (código).

## 4. Propuesta: tres destinos y una ficha

```
Proyectos
├── Resumen     qué requiere atención hoy; cifras solo como apoyo
├── Proyectos   única lista (incluye las instalaciones); único alta
└── Postventa   Incidencias · Mantenimiento · Equipos y garantías · Contratos · Calidad

Ficha del proyecto
├── Resumen                fase, siguiente paso, datos esenciales, personas y notas
├── Trabajo                visitas, órdenes, planificación, incidencias y actividades
├── Materiales y equipos   necesidades, reservas, equipos instalados y monitorización
├── Documentos             expediente técnico, legalización, trámites y archivos
└── Dinero                 presupuesto, facturas, cobros, costes y margen
```

Reglas:

1. **Un registro, un nombre, una dirección.** Todo es «Proyecto». Las direcciones de
   `/installations` redirigen a la ficha única. «Instalación» queda como tipo de trabajo.
2. **Referencia siempre.** Toda alta recibe su PRJ. Las antiguas sin referencia se listan
   para completarlas; no se inventan referencias históricas.
3. **Una barra de seis fases** (Preparación, Aprobado, Programado, En curso, Terminado,
   Cerrado) y un solo siguiente paso, calculado según la fase real.
4. **El trabajo mueve el estado.** A mano solo se cancela o se reabre, con motivo. Un cambio
   de presupuesto nunca hace retroceder una obra empezada.
5. **Archivar en lugar de borrar.** Solo se elimina un proyecto sin actividad, con confirmación.
6. **Cierre como lista de comprobación**: cada requisito con su estado y su acción; el motivo
   solo se pide para una excepción. Se conservan los permisos actuales.
7. **Un «Nuevo proyecto»**: desde presupuesto aceptado o directo, en el mismo formulario corto.
8. **Un solo cálculo de facturado y cobrado** para recorrido, cierre y costes.
9. **Vacío no es lo mismo que no disponible**, y un bloque sin datos no ocupa una tarjeta.
10. **Español completo**, con un único nombre por estado.

## 5. Fases propuestas

| Fase | Contenido | Riesgo |
| --- | --- | --- |
| 0. Proteger datos | Borrado seguro; que un presupuesto no haga retroceder la obra; presupuesto estimado protegido; facturado único; enlace 404; insignia vacía | Bajo-medio: pocas líneas, con pruebas; sin migraciones |
| 1. Orden y lenguaje | Menú de tres destinos; menú activo y migas; volver siempre a la ficha del proyecto; textos en español; siguiente paso correcto; fuera pestaña «Instalación» y acciones falsas | Bajo: sin cambios de datos |
| 2. Ficha única | Cinco pestañas; traer las funciones de la pantalla antigua y retirarla; formulario corto por secciones; cierre como lista; redirecciones | Medio-alto: es la fase mayor; exige pruebas de permisos |
| 3. Lista, alta y Resumen | Una lista; alta única con referencia; Resumen de pendientes; estado gobernado por el trabajo | Medio: afecta a estados y a instalaciones sin referencia |
| 4. Postventa única | Un espacio con cinco apartados y navegación común; listas paginadas; indicadores solo con datos | Medio |

Dependencias:

- **Trámites municipales** y los permisos por comercial solo están en `local/integracion`. La
  fase 2 debe partir de una base que los incluya.
- **Operaciones** se revisa en otra sesión. La pestaña Trabajo enlaza a sus órdenes y agenda;
  no crea otras.
- `tests/Feature/ProjectsRedesignTest.php` fija el menú actual y el 404: debe actualizarse.
- Antes de las fases 0 y 3 conviene contar en producción, solo lectura, instalaciones sin
  referencia y perfiles con edición sin finanzas.

Cada fase se valida con la suite Laravel, TypeScript, ESLint, catálogo ES/EN y revisión en
`localhost:8000` (escritorio y móvil). Ninguna se considera publicada por funcionar en local.
