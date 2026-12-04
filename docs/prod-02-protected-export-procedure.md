# PROD-02 — Operación concreta de recuperación pendiente de autorización

**Preparada, NO autorizada ni ejecutada.** No exportar registros ni PDFs reales al aprobar únicamente el tratamiento histórico de factura11. No crea recursos remotos, costes, mantenimiento o cambios de secretos/configuración productivos.

## Alcance y destino exactos

Origen: PostgreSQL del proyecto Supabase Arevantes `jwwuccgmlznebwevnxhi` usado por el entorno Cloud `env-a278002d-4d7c-4fc2-8920-1034fe592f20`; bucket privado R2 `fls-a2783db1-13f5-410f-ad95-c1a6ccaf92f3`. Comprobar identidad efectiva de conexiones al ejecutar, no confiar solo en nombres.

Destino propuesto, exclusivamente este Mac:

- Contenedor cifrado nuevo: `/Users/joaquinarevalobueno/.codex/arevantes/prod02-recovery/prod02-recovery.sparsebundle`, directorio700, sin sincronización a nube, fuera de Git/adjuntos/logs.
- Volumen privado montado: `/Volumes/AREVANTES_PROD02_RECOVERY`, permisos de propietario. Verificar que el mountpoint está efectivamente en la imagen cifrada antes de cualquier escritura. Abortar si el nombre ya existe o resuelve fuera del volumen previsto.
- Contenedor local nuevo `arevantes-prod02-protected-pg17`, imagen17.6 ya disponible, datos PostgreSQL montados **dentro del volumen cifrado**, puerto exclusivamente `127.0.0.1:55418`, sin aplicación web/PWA, workers, scheduler, mail o integraciones. No usar bases habituales/QA/sintéticas existentes.
- Base nueva `arevantes_prod02_protected_restore_verify_test`, marcador único `arevantes:prod02:protected-disposable:v1`, rol/clave locales nuevos. No importar contraseñas de roles productivos ni configuración de conexión al destino. Comprobar marcador+clúster+puerto antes de restore.

El destino todavía **no existe**; esas condiciones se verifican después de autorizar y antes de copiar. FileVault local figura activo, pero no sustituye la imagen cifrada ni acredita por sí solo aislamiento. La aprobación permite crear este recurso **local** sin coste adicional, no servicios de pago.

## Datos incluidos y exposición

Esquema/datos ERP `public`: clientes/contactos/direcciones, personal/usuarios referenciados, oportunidades/propuestas/proyectos, documentos fiscales y líneas, identidades fiscales, cobros/pagos/banca/conciliaciones/asientos, operaciones/inventario/compras/gastos, referencias/versiones documentales y AuditLog. Puede contener datos personales y fiscales, hashes de contraseñas, sesiones/tokens, IPs y payloads de colas/cache. Se conservarán cifrados para fidelidad del respaldo; **nunca se usarán para autenticar usuarios ni ejecutar trabajos en el destino**. No arrancar Laravel contra la copia.

Archivos: originales actuales e históricos referenciados por ERP/AuditLog/versiones y evidencias necesarias para sus relaciones. Inventario cerrado de referencias obtenido del mismo snapshot DB; no descargar indiscriminadamente el bucket. Incluir originales recibidos/emitidos, versiones y adjuntos referenciados cuando existan. La factura11 permanece como carencia acreditada, sin archivo fabricado. No extraer schemas gestionados Supabase auth/storage/vault ni datos de otros sistemas; inventariar previamente dependencias y abortar si ese alcance impide una restauración fiel del ERP. No afirmar recuperación de todo el proyecto Supabase a partir de public.

No copiar `.env`, APP_KEY, claves API, credenciales de PostgreSQL/R2 ni tokens de control plane a Git, informes o configuración del destino. Material sensible ya contenido en filas del ERP se identifica y permanece dentro del perímetro cifrado, sin servicio que lo consuma. Claves maestras necesarias para una recuperación operativa futura deben permanecer bajo custodia separada del propietario; esta prueba no acredita autenticación/integraciones productivas restauradas.

## Cifrado, transporte y custodia

1. Imagen de disco AES-256/APFS cifrada con clave nueva de alta entropía. Clave custodiada en el llavero macOS del propietario, no junto a la imagen ni en argumentos, chat, portapapeles, `.env`, logs o historial de shell. Probar montaje/desmontaje con datos sintéticos antes de copiar. No exportar si falla el control de cifrado/mount/permisos.
2. Dump y paquete documental con cifrado autenticado **libsodium secretstream XChaCha20-Poly1305** y manifiesto HMAC-SHA256, reutilizando el formato probado por BackupCipher. Clave de32 bytes nueva e independiente de APP_KEY y de la imagen; custodia separada en llavero del propietario, fuera del paquete. No modificar secretos de producción.
3. PostgreSQL por TLS con validación de certificado/hostname y endpoint explícito, conexión de lectura; pg_dump18.6 verificado contra servidor17.6. R2 por HTTPS autenticado, solo list/head/get sobre referencias autorizadas. No URLs prefirmadas en informes ni secretos en argv. Credenciales de origen disponibles únicamente en memoria mediante canal seguro autorizado; si falta cuenta/scope de lectura o transporte seguro, detener antes de transferir. No extraer credenciales en texto mediante Tinker/command logs. El conector MCP de metadatos no concede acceso a bytes ni sustituye estas credenciales.
4. SQL/archivos descifrados únicamente dentro del volumen montado y de PGDATA montado en él; nunca `/tmp` general, carpeta del repositorio, escritorio sincronizado o almacenamiento de la VM fuera de ese volumen. Apagar swap/hibernación o acreditar su protección cifrada si el sistema pudiera volcar secretos fuera del perímetro; no cambiar ajustes del sistema sin autorización adicional. Logs solo conteos, códigos, hashes y nombres técnicos mínimos; sin snapshots personales ni bytes PDF.

Riesgos concretos: sesión local comprometida con volumen abierto, copia involuntaria a una carpeta sincronizada, sesiones/tokens contenidos en DB, datos en logs/swap y un corte incoherente entre DB y objetos. Controles: propietario único, cifrado y claves separadas, mount comprobado, servicios apagados, acceso loopback, no ejecución de colas y manifiesto coherente. No presentar cifrado como protección contra un proceso que ya actúa bajo la sesión desbloqueada del propietario.

## Corte coherente y prueba

- Abrir snapshot PostgreSQL REPEATABLE READ/READ ONLY e identificar hora UTC/versión/esquema; mantenerlo mientras pg_dump usa ese snapshot y se construye el inventario de referencias actuales/históricas. Registrar también definiciones de roles/grants/RLS necesarias sin contraseñas.
- Para cada objeto referenciado, verificar bytes contra SHA-256 registrado y versión/metadata antes y después de la copia; proteger una copia inalterada. Distinguir los objetos sin hash previo. Un hash calculado ahora no prueba autenticidad histórica.
- Un snapshot DB no congela R2. Si un objeto mutable/sin versión verificable no permite demostrar correspondencia con el corte, **abortar la certificación**. No activar mantenimiento/locks de escritura, cambiar retención o fingir consistencia para resolverlo. Una pausa coordinada, si fuese necesaria, requerirá aprobación específica antes de ejecutarse.
- Cifrar los paquetes y verificar autenticación/manifiestos antes de restaurar. La prueba no toca producción como destino. Restaurar bajo roles locales confinados, sin privilegios/conexiones externas heredados. Antes de cargar DDL, revisar dependencias/FDW/jobs/extensiones/funciones con efectos externos; no ejecutar tareas del sistema restaurado.
- Comprobar tablas/filas críticas/definiciones, pagos/asientos, numeración, RLS/grants, índices/FK/triggers del **baseline real**, referencias/PDF/versiones/AuditLog y hashes. Ensayar migración del candidato en otra base marcada del mismo perímetro solo si está incluida en la autorización; preservar el baseline. Los10 triggers temporales y6 económicos nuevos se exigen después de migrar, no se inventan en el baseline.
- Probar rechazo de paquete alterado, original ausente/alterado y destino sin marcador, sin alterar la copia íntegra conservada. Registrar métricas de recuperación de SQL+archivos, no solo edad del backup. La carencia histórica11 sigue visible, con aprobación empresarial separada; no marcarla como recuperada.

## Retención y retirada propuesta

**Máximo7 días desde la extracción**, con apagado/desmontaje al terminar cada sesión. El responsable es el propietario de AREVANTES; una extensión requerirá aprobación explícita. No crear copias secundarias automáticas, snapshots/Time Machine del volumen montado ni sincronización. Antes de extraer verificar exclusiones y estado real; no cambiar políticas globales que afecten otros backups sin autorización.

Al finalizar o vencer el plazo: detener contenedor, desmontar, retirar roles/credenciales locales temporales y eliminar **solo** la imagen/copia local dedicada tras aprobación de retirada. Revocar/eliminar claves exclusivas mediante procedimiento verificable, comprobar que no quedan montajes, volúmenes VM, snapshots o duplicados. En SSD no prometer borrado por sobrescritura; la retirada de todas las claves exclusivas y copias es el mecanismo de borrado criptográfico. Si el llavero o sus backups conservan la clave, no declarar ese borrado demostrado. Retener únicamente recibos redactados sin datos personales; no borrar fuentes/archivos/backups productivos.

No se ha programado eliminación automática de datos ni se destruirá evidencia sin autorización. Si llega el plazo y falta aprobar retirada, mantener la copia desmontada/inaccesible y pedir resolución; no renovar tácitamente el uso ni afirmar que se cumplió el máximo de retención.

## Autorización específica solicitada

Aprobar **este origen, categorías, destino cifrado, claves separadas, restore local aislado y retención de7 días**, incluyendo la creación del contenedor local descrito y el ensayo de las10 migraciones sobre una copia aislada. No autoriza exportación antes de verificar sus precondiciones, reparación de factura11, cambios productivos, nuevas infraestructuras de pago o publicación con puertas pendientes.

Proporcionar acceso de **lectura de metadatos de backups/PITR** de Supabase y reglas de retención R2 si se desea completar esa evidencia; no requiere conceder permisos de restauración ni compartir tokens por chat. La CLI no tiene sesión y el conector actual no expone el inventario de backups.
