# Operaciones — diagnóstico y propuesta de simplificación

22/12/2026. Revisión del código (rama `claude/operaciones-module-review-6c241f`, igual a
`main` en `53c4667d`) y de la interfaz servida en `http://localhost:8000` (copia
`local/integracion`, que tiene cambios propios en esta área). El diagnóstico
(apartados 1–4) describe el estado anterior a la fase 1, cuyo resultado está en el
apartado 7. Los fallos marcados **[probado]** se reprodujeron con pruebas
desechables en SQLite en memoria, ya eliminadas.

Límite: la base local tiene 0 órdenes de trabajo, 0 vehículos y 0 perfiles de técnico, así
que las fichas con datos se han revisado en código y pruebas, no visualmente. No se ha
consultado producción.

## 1. Conclusión

La sensación de caos tiene dos causas distintas:

1. **Capa de producto:** conviven dos generaciones de pantallas, la misma tarea está en
   varios sitios y para cerrar una orden hay que saltar de una generación a la otra.
2. **Reglas demasiado rígidas:** a diferencia de Contabilidad, aquí también falla el
   fondo. Las validaciones de disponibilidad impiden planificar y cerrar trabajos normales.

El orden correcto es desbloquear primero y reordenar después.

## 2. Fallos que impiden trabajar

| ID | Fallo | Origen |
| --- | --- | --- |
| B1 | **[probado]** No se puede planificar una obra de más de un día. La noche cuenta como trabajo: supera la capacidad diaria y, aun ampliándola, queda «fuera del horario laboral» | `TechnicianSchedule::assertAvailable` y `assertWorkingHours` |
| B2 | **[probado]** Con jornada partida (8–14 y 15–17) no se puede planificar una orden de 8 a 17: la pausa cuenta como trabajo | Igual |
| B3 | **[probado]** Una orden asignada sin fecha bloquea al técnico para cualquier día futuro. Con dos, ninguna se puede programar para ese técnico | `TechnicianSchedule`, «horario incompleto» |
| B4 | **[probado]** Una llamada antigua pendiente con inicio y sin fin bloquea también su agenda | Igual, actividades CRM |
| B5 | **[probado]** Cerrar una instalación o puesta en marcha vuelve a comprobar la disponibilidad: sin fecha prevista no se cierra fuera de horario, y tampoco si el técnico tiene otra orden sin fecha | `WorkOrderStateManager::transition` |
| B6 | **[probado]** Las 15 plantillas activas en local exigen fotos clasificadas, pero la ficha nueva sube archivos sin clasificar. La orden no se puede cerrar con ellos | `OrderEvidenceUpload` frente a `WorkOrderCompletionGuard` |
| B7 | La firma del cliente es obligatoria para cerrar y no está en la ficha nueva; solo en «Gestionar orden» (y en la API móvil) | `work-orders/show.tsx` |
| B8 | **[probado]** Un técnico sin horario configurado nunca aparece disponible y no se puede confirmar la planificación. El horario se configura en una pantalla fuera del menú | `ScheduleForm`, `/operations/field-service` |

## 3. Fallos de datos y comportamiento

- **[probado]** En vista Mes, pulsar «Mes» en Agenda o «Filtrar» en Planificación salta al
  mes anterior: diciembre pasa a noviembre. Se reenvía el primer día visible (30/11).
- **[probado]** Al bloquear una orden desde la web se pierde el motivo: ni se pide ni se
  guarda. La API móvil sí lo exige.
- **[probado]** En una orden finalizada se pueden desmarcar tareas obligatorias, sustituir
  la firma del cliente y cambiar título y tipo.
- **[probado]** «Próximos trabajos» del móvil solo muestra instalaciones: un mantenimiento
  dentro de dos días no aparece.
- **[probado]** Planificación pasa de 39 a 109 consultas con 20 órdenes y el panel de 49 a
  128: unas 4 más por orden. Agenda y lista se mantienen estables (15 y 16).
- «Reprogramar» aparece en órdenes en curso, finalizadas y canceladas, donde el servidor
  lo rechaza.
- La disponibilidad informa de un solo impedimento cada vez; se corrige uno y sale otro.
- Asignar por primera vez exige un «motivo» de reprogramación.
- Los contadores por estado de la lista no respetan los filtros aplicados.

## 4. Por qué resulta caótico

### A. Dos aplicaciones en una

Las pantallas y componentes del área suman 8.812 líneas. Más de la mitad son dos pantallas
antiguas: `operations/index.tsx` (2.471) y `work-orders/index.tsx` (2.396).

| Tarea | Sitios actuales |
| --- | --- |
| Ver qué hay esta semana | Panel, Planificación, Agenda, calendario por técnico, «Gestionar orden» y Semana/Mes de Actividades |
| Ver la orden | Ficha nueva (8 pestañas) y «Gestionar orden» (todo en una columna) |
| Resumen con contadores | Panel (6), Actividades (6 distintos) y Gestionar orden (4 distintos) |
| Reprogramar | 4 formularios: planificación/ficha, gestión, por lotes y arrastrando |
| Crear una orden | Pantalla nueva, diálogo antiguo, desde actividad, incidencia e ingeniería |

- «Actividades» se titula «Operaciones» y pierde las pestañas de la sección. Sus vistas
  Semana y Mes llevan a Planificación **[probado]**, así que la previsión de capacidad, el
  arrastre y el calendario mensual ya no son accesibles desde su navegación.
- Solo en la pantalla antigua: firma, clasificar evidencias, publicar documentos al
  cliente, reservar el kit, pedir material, horas manuales, editar los datos de la orden y
  reprogramar en bloque. No se puede retirar sin trasladarlo.

### B. Navegación

- Vehículos, calendarios de técnicos y servicio de campo no marcan sección. Planificación
  muestra un enlace suelto «Calendario · nombre» por cada persona.
- «Escenarios» y «Solicitudes de planificación» (3.446 líneas) son simulaciones de cartera
  comercial. Comparten nivel con el trabajo diario sin ser la misma tarea.
- La matriz mensual tiene 28–42 columnas de 100 px: hay que desplazarse en horizontal.
- La «Agenda» no es un calendario, sino dos listas. «Semana» y «Lista» muestran lo mismo.
- Los administradores aparecen siempre como técnicos aunque no hagan trabajo de campo.
- «Próximas instalaciones › Ver todos» lleva a Instalaciones y «Requieren atención › Ver
  todos» a la lista completa, sin filtro.

### C. Idioma

«Servicio de campaña» (campo), «Junta» (tablero), «1 actividades paralelas»
(coincidentes), «Cuadro» (fecha), «encuesta» (visita técnica), «comisionado» (puesta en
marcha), «Pruebas requeridas (key sobre la vidalabel)». Quedan en inglés `Task`, `Visit`,
`Meeting`, `All priorities`, `All owners`, y se ven códigos como `pending` o `high`.

### D. Formularios

- Nueva orden: 11 campos sin orden lógico. La fecha va después del botón que la necesita,
  la búsqueda de instalación recarga la página y borra lo escrito, y se pide título aunque
  la plantilla ya lo tiene.
- Horario del técnico: hasta 56 campos por persona, sin «copiar a todos los días» ni un
  horario habitual de partida.
- Plantillas: se crean, pero no hay pantalla para editarlas ni desactivarlas, aunque el
  servidor lo permite.

## 5. Propuesta

```
Operaciones            Hoy: qué se hace, qué va tarde y qué falta por planificar
├── Calendario         único: día / semana / mes / lista, por técnico, con pendientes al lado
├── Órdenes            lista y una sola ficha
└── Equipo y ajustes   técnicos y horarios · vehículos · plantillas
```

1. **Un calendario.** Une Planificación, Agenda, calendarios individuales y las visitas de
   Actividades. Las tareas y llamadas sin visita quedan como lista «Tareas».
2. **Una ficha de orden** con cuatro pestañas: Trabajo (tareas, fotos, firma), Materiales,
   Horas e Historial. Arriba, siempre, **«Qué falta para cerrar»** con acceso directo a
   cada requisito y un botón principal según el estado: Empezar, Finalizar.
3. **Avisar en vez de bloquear.** Siguen bloqueando el solape real, la ausencia, el
   festivo, la baja laboral y la cualificación. Capacidad, horario y datos incompletos
   pasan a aviso, que se confirma con un motivo registrado.
4. **Horas de trabajo reales:** solo cuentan las que caen dentro del turno. Así son válidas
   las obras de varios días y la jornada partida.
5. **Disponibilidad automática** al elegir fecha, sin botón de consulta y con todos los
   motivos a la vez.
6. **Nueva orden en tres pasos:** instalación y tipo → plantilla propuesta → cuándo y
   quién. El título se rellena solo.
7. **Escenarios y Solicitudes** salen de las pestañas diarias; la URL y los datos se
   conservan. Conviene mirar antes su uso real en Empresa › Uso de la plataforma.

## 6. Fases

| Fase | Contenido | Riesgo |
| --- | --- | --- |
| 1. Desbloquear | B1–B8, salto de mes, motivo de bloqueo y protección de órdenes finalizadas; prueba por cada fallo | Medio: cambia reglas de validación, sin migraciones previstas |
| 2. Una sola ficha | Trasladar lo exclusivo de «Gestionar orden», «Qué falta para cerrar», retirar la pantalla antigua y redirigir sus URL | Medio |
| 3. Un calendario | Unir las vistas, retirar la pantalla antigua de Actividades, menú nuevo y consultas estables | Medio |
| 4. Equipo y altas | Equipo y ajustes, horario rápido, edición de plantillas y nueva orden guiada | Bajo |

La corrección de textos se hace en cada pantalla que se toca. Antes de integrar hay que
conciliar con `local/integracion`, que cambia el alcance por usuario (SEC-ASSIGN) y la
firma en los mismos archivos. Cada fase exige suite Laravel, TypeScript, ESLint, catálogo
ES/EN y revisión visual en `localhost:8000`. Probar en local no equivale a publicar.

## 7. Fase 1 — resultado

22/12/2026. Implantada en la copia local, sin migraciones y sin publicar. Cada fallo tiene su prueba en `OperationsUnblockedPlanningTest`.

| Antes | Ahora |
| --- | --- |
| B1, B2: la noche y la pausa contaban como trabajo | Solo cuentan los minutos dentro del turno |
| B3, B4: trabajo sin fecha bloqueaba la agenda | Sin fecha no influye; con solo inicio o fin, avisa únicamente ese día |
| B5: cerrar comprobaba la disponibilidad | Se comprueba al empezar, no al cerrar; la cualificación sí se exige |
| B6, B7: fotos sin clasificar y firma en otra pantalla | La ficha clasifica las fotos, recoge la firma y muestra «Qué falta para cerrar» |
| B8: sin horario no se podía planificar | Aviso que se confirma con un motivo, guardado en el historial |
| El filtro de mes saltaba al anterior | Conserva la fecha elegida |
| Se perdía el motivo de bloqueo | Obligatorio, guardado y visible |
| Una orden finalizada se podía alterar | Tareas, firma, datos y evidencias protegidos, en web y móvil; los archivos añadidos después del cierre sí se pueden eliminar |
| «Próximos trabajos» solo mostraba instalaciones | Muestra todos los tipos |

Bloquean sin excepción: solape, ausencia, festivo, baja laboral, técnico no disponible, zona
de servicio, cualificación, fechas inválidas y más de 31 días. Avisan: capacidad, horario y
datos incompletos.

Menú: «Agenda» deja de ser una entrada propia y queda dentro de Planificación; se añade
«Equipo y vehículos» (horarios, plantillas y vehículos), con el permiso
`manage-installations`.

Pendiente: aceptación del usuario; OPS-SIMPLE-05 y OPS-SIMPLE-06 del roadmap.

## 8. Fase 2 — resultado

22/12/2026. Implantada en la copia local, sin migraciones y sin publicar.

La orden tiene una sola pantalla. Arriba, siempre, «Qué falta para cerrar» con enlace a cada
requisito y el botón que toca: «Empezar», «Finalizar» o «Reanudar». Debajo, cuatro pestañas:

| Pestaña | Contiene |
| --- | --- |
| Trabajo | Datos, instrucciones, avisos de planificación, tareas, fotos y documentos, firma |
| Materiales | Preparación, material previsto y su coste, compras, reservas y consumo |
| Horas | Temporizador, horas y kilómetros, alta manual, borrado y coste |
| Historial | Cambios de planificación y de vehículo, actividad |

De «Gestionar orden» (2.391 líneas, eliminada) han pasado a la ficha: editar datos, reservar
todo lo previsto, pedir lo que falta a un proveedor, liberar reservas, horas a mano, publicar y
retirar documentos, versiones del paquete de entrega, enviar PDF a validación y borrar archivos.
La reprogramación en bloque está en el listado y admite confirmar avisos con motivo.

No se han trasladado, por estar ya en otras pantallas: tira semanal, nueva orden, programar,
firma y tareas duplicadas.

Direcciones antiguas: `/work-orders/manage`, `/work-orders?create=1` y las ocho pestañas
anteriores llevan a su sitio nuevo. Los costes siguen ocultos sin `view-finance`.

Cambios de comportamiento:

- Un comercial solo abre órdenes propias o de sus instalaciones. La pantalla retirada le dejaba
  abrir cualquiera; el listado y la ficha ya no.
- Solo se ofrece reservar material a quien el servidor se lo permite: el técnico asignado o un
  administrador.
- Los contadores del listado siguen los demás filtros.

Pendiente: aceptación del usuario; OPS-SIMPLE-05 y 06 del roadmap.

## 9. Fase 3 — resultado

23/12/2026. Implantada en la copia local, sin migraciones y sin publicar.

Menú de Operaciones: **Hoy**, **Calendario** (con la pestaña Tareas), **Órdenes** y **Equipo y
ajustes**.

| Pantalla | Contiene |
| --- | --- |
| Hoy | Trabajos y visitas del día, lo que requiere atención, lo pendiente de planificar, incidencias, mantenimiento y material |
| Calendario | Órdenes, visitas y reuniones con hora; día, semana, mes y lista; una fila por persona; «Por planificar» al lado |
| Tareas | Lo que no ocupa un hueco: tareas, llamadas, recordatorios y visitas sin fecha |

- Una actividad está en Calendario o en Tareas, nunca en las dos. Si pertenece a una orden, solo
  se ve la orden.
- Arrastrar una orden a otro día o persona abre el formulario con la hora y la duración
  conservadas; no se guarda nada hasta confirmarlo. También hay botón, sin arrastrar.
- Al elegir a una persona se ven su turno, festivos, ausencias y horas libres. Solo los ven ella
  y un administrador.
- En móvil el calendario es siempre una lista por días.
- La carga de seis semanas se calcula solo al abrirla.
- La disponibilidad se comprueba para todas las órdenes a la vez: calendario, panel y tareas
  hacen las mismas consultas con 10 que con 50 órdenes (`OperationsCalendarTest`).

Retiradas: `index`, `planning`, `agenda` e `individual-calendar`, y sus versiones móviles. Sus
direcciones llevan a la pantalla nueva y conservan los filtros. Escenarios y Solicitudes salen de
las pestañas diarias; su dirección y sus datos se mantienen. Un administrador los abre desde «Carga de
trabajo de las próximas seis semanas», en el calendario.

Corregido de paso: en escritorio, «Más filtros» del listado de órdenes no se podía abrir.

Pendiente: aceptación del usuario; OPS-SIMPLE-05 y 06 del roadmap.

## 10. Fase 4 — resultado

23/12/2026. Implantada en la copia local, sin publicar.

- **Equipo y ajustes** tiene tres pestañas: Técnicos y horarios, Plantillas de trabajo y Vehículos.
- **Técnicos y horarios:** una línea por persona. El horario habitual se aplica de una vez a los
  días marcados. Un horario vacío se guarda como «sin configurar».
- **Plantillas:** se crean, editan y desactivan. Las órdenes ya creadas no cambian. Una plantilla
  con contratos de mantenimiento activos no se puede desactivar ni cambiar de línea o tipo.
- **Nueva orden:** tres pasos. Busca la instalación sin recargar, propone plantilla, título y hora
  de fin, y comprueba la disponibilidad sola. Se puede crear sin fecha.
- **Reprogramar** comprueba la disponibilidad sin pulsar ningún botón.

### Equipo de personas en cada orden (OPS-SIMPLE-10)

Petición del usuario: a una instalación va más de una persona y hay que registrar quiénes van y
qué hace cada una.

- Cada orden conserva una persona responsable y suma a las demás. Cada persona puede tener varias
  funciones: electricista, montaje de estructura, montaje de placas, inversor y baterías, puesta en
  marcha, seguridad y trabajos en altura, y ayudante. Las mismas valen para todos los tipos de
  trabajo.
- Solo administración decide el equipo, al crear la orden o en su ficha («Quién va»). El historial
  guarda cada cambio.
- Cada persona queda ocupada: cuenta en su disponibilidad, calendario, horas libres, carga de
  trabajo, avisos y ausencias. Al mover la orden se comprueba a todo el equipo.
- Todo el equipo ve la orden, marca tareas, sube pruebas y registra sus horas, también en la API
  móvil (`crew`, `can_lead`). Cambiar el estado, cerrar, consumir material y recoger la firma
  corresponde a la persona responsable o a administración.
- Las habilidades de la plantilla se exigen solo a la persona responsable.
- Al cambiar de responsable, la nueva persona recibe las funciones de la anterior, que deja el
  equipo. En una ausencia, el sustituto ocupa el puesto de quien falta.

### Personas sin usuario en el equipo (OPS-SIMPLE-12)

Petición del usuario del 23/12/2026. Además de usuarios, en un equipo pueden ir:

- **Personal propio sin usuario:** sale de sus fichas de personal. Se comprueban contrato,
  ausencias, festivos y otras órdenes. Si se le crea un usuario técnico o administrador, conserva
  su puesto y pasa a ver la orden; si se le retira, sigue en el equipo.
- **Personal externo:** nombre y empresa. Se añade desde la propia orden y queda en una lista que
  administración corrige o desactiva en «Técnicos y horarios». Solo se comprueban otras órdenes.

No se guarda su horario: el programa dice «Sin choques conocidos», nunca «Disponible». No pueden
ser responsables, no acceden al programa y no tienen fila propia en el calendario; su nombre sale
en la orden.

### Horas y coste de personas sin usuario (OPS-SIMPLE-13)

Petición del usuario del 23/12/2026. En la pestaña Horas de la orden, «Añadir horas a mano» ofrece
también a quienes van en el equipo sin usuario. Las apunta quien gestiona instalaciones, porque
estas personas no pueden usar el temporizador.

- Su coste suma en la orden, en el margen del proyecto y en los informes, como el de los demás.
- Se propone el último coste por hora usado con esa persona. En su defecto, el habitual para
  personal propio; para externos queda vacío y hay que escribirlo.
- **«Su coste llega en una factura»** (solo externos): guarda horas y kilómetros con coste cero para
  no contarlo dos veces. Para que cuente en el margen, la factura debe asignarse al proyecto; el
  programa no comprueba que se haya hecho.
- Quien no ve costes puede apuntar horas: se usa el último coste de esa persona sin mostrárselo.
  Si no lo hay, se usa el coste por hora general, también con externos.
- Salir del equipo o recibir un usuario no borra las horas ya registradas.

## 11. Fase 5 — resultado (OPS-SIMPLE-05)

23/12/2026. Publicada (PR 240), junto con los festivos en medio de una obra.

Un aviso (fuera de horario, por encima de la capacidad diaria o datos incompletos) ya no impide
planificar. El formulario lo enseña, pide «Motivo para planificar igualmente» y guarda en la
auditoría quién lo confirmó, los avisos y el motivo. Funciona igual en:

- visitas y actividades, desde el calendario, Tareas y la ficha del cliente;
- convertir una visita en orden;
- la primera visita al crear un proyecto, con o sin presupuesto;
- la visita de un ciclo de mantenimiento;
- la orden creada desde un expediente de ingeniería, que antes daba por bloqueado cualquier aviso.

Reglas:

- Solapes, ausencias, festivos, técnico no disponible, zona y cualificación siguen bloqueando.
- Se enseñan todos los avisos a la vez, también el de persona sin ficha de personal con vehículo.
- Si después cambian la fecha, la persona o el vehículo, se vuelve a preguntar.
- Editar las notas o el estado de una visita ya confirmada no vuelve a pedir el motivo.
- Los errores de la visita al crear un proyecto se ven ahora junto a su campo.

La confirmación de una orden se ve en su pestaña Actividad. La de una visita queda en la auditoría;
su ficha todavía no la muestra.

### Festivo en medio de una obra (OPS-SIMPLE-06)

Decisión del usuario del 23/12/2026. Una obra de varios días puede incluir un festivo: cuenta como
día sin trabajo, igual que un fin de semana, y no suma horas ni aparece como choque en el calendario
de la persona. Sigue bloqueando si el trabajo empieza o termina en festivo. Vale para órdenes,
visitas y personas del equipo sin usuario.

Pendiente: aceptación del usuario; mostrar el equipo en la aplicación móvil (OPS-SIMPLE-11).
