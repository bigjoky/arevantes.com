# Ejecución de la autorización PROD-02 — 27/10/2026

A. **Tratamiento histórico aceptado y documentado**, solo factura11; sin certificar cumplimiento jurídico ni escribir datos económicos.

B. **Extracción detenida antes de copiar** en la puerta de permisos. Identidades Supabase/R2 coinciden. Imagen APFS dentro de sparsebundle AES-256 creada, dos claves distintas en llavero, propietarios activados, permisos700, Time Machine excluido y marcador antiindexación. Cifrado autenticado con fixture sintético, rechazo de alteración y de contraseña incorrecta de la imagen verificados; llave correcta reabre. La imagen queda desmontada, sin datos productivos.

La conexión existente tiene escritura/CREATEDB/CREATEROLE/BYPASSRLS. Al asumir pg_read_all_data ve0 facturas frente a4 reales; modo pg_dump devuelve42501 por RLS. El rol supabase_read_only_user tiene lectura/BYPASSRLS y LOGIN, pero no se puede asumir desde la conexión actual y no hay conexión configurada para él. No se generó un backup vacío ni se modificaron permisos para eludirlo. Se ofrece el mecanismo oficial de acceso temporal al propietario.

C. Restauración PostgreSQL productiva: **no ejecutada**.

D. Recuperación documental productiva/corte conjunto: **no ejecutados**, sin archivos reales transferidos ni snapshot mantenido.

E. Diez migraciones sobre copia protegida: **no ejecutadas**; certificación sintética17.6 anterior conservada.

F. **1.687 fuentes y modos intactos**. Sin código de negocio cambiado, commit, push, mantenimiento o migraciones productivas. Se añaden recibos e instrucciones/helper de llavero fuera del candidato. No se destruyeron claves, imagen, originales o backups.

G. Pendiente inmediato: obtener acceso temporal del propietario al rol lector, con instrucciones verificadas en [este archivo](prod-02-reader-access-instructions.md). El propietario pidió instrucciones; no debe buscar ni pegar contraseñas internas. Con la credencial disponible se reanudará la autorización vigente tras verificar precondiciones. Control de escritores/hook/Git sigue pendiente de la recuperación, como exige el runbook.

H. **DESPLIEGUE BLOQUEADO en acceso de lectura previo a extracción**. No se solicita repetir la autorización de la copia ni aceptar pérdidas. [Evidencia técnica](prod-02-authorized-execution-2026-10-27.json).
