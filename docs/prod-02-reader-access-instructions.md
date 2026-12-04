# Acceso temporal de lectura para el ensayo autorizado

No cambiar contraseñas de PostgreSQL ni usar la clave service_role/API como contraseña. El rol `supabase_read_only_user` existe y puede iniciar sesión, pero no hay una credencial de conexión de ese rol disponible para el ejecutor. El acceso temporal permite autenticarse con un token del propietario mapeado a ese rol.

1. Abrir https://supabase.com/dashboard/project/jwwuccgmlznebwevnxhi/database/settings e iniciar sesión como propietario.
2. En **Enable temporary access**, habilitar el acceso temporal si está deshabilitado. Autorizar al propio usuario a asumir **solo `supabase_read_only_user`**, con caducidad de **1 hora**. No mapear a postgres/service_role. El proyecto17.6.1.155 supera el mínimo17.6.1.081 documentado; no requiere actualizar PostgreSQL. Esta es una configuración de acceso del proveedor, no una modificación de facturas/datos. Solo la realiza el propietario; el agente no la ha cambiado.
3. Abrir https://supabase.com/dashboard/account/tokens y crear un token **scoped** limitado exclusivamente a `jwwuccgmlznebwevnxhi`, con **Database JIT → Read** y caducidad corta (1 hora si está disponible; la autorización del rol debe expirar en1h en todo caso). Sin Read-write, organizaciones u otros proyectos. Si no aparece la selección de permisos, no crear un token clásico de acceso completo: los scoped se distribuyen gradualmente. Indicar qué opción falta para revisar alternativa, sin compartir secretos.
4. En Terminal de este Mac ejecutar:

```sh
python3 /Users/joaquinarevalobueno/.codex/worktrees/ffe1/arevantes.com/docs/prod-02-store-reader-token.py
```

Introducir el token en el prompt oculto. El helper solo lo almacena en llavero: servicio `AREVANTES.PROD02.SOURCE.READER`, cuenta `jwwuccgmlznebwevnxhi`. No se conecta a Supabase, exporta, altera producción ni sobreescribe una entrada existente. No pegar tokens en el chat ni añadirlos a `.env`/comandos. Si se usa portapapeles para la entrada, evitar gestores de portapapeles/sincronización y retirarlo tras guardarlo.

5. Confirmar en el chat únicamente **«Token guardado»**. El ejecutor validará identidad/rol, lectura completa bajo RLS, TLS y vigencia antes de extraer; si falla, no copiar. Con pooler temporal requiere `options=-c jit=on`; el ejecutor configura esto en memoria, no hay que introducir comandos con contraseñas.

Fuentes oficiales: https://supabase.com/docs/guides/platform/temporary-access y https://supabase.com/docs/guides/platform/personal-access-tokens . No se prometen labels adicionales o disponibilidad de scoped si la cuenta no los muestra.

El volumen cifrado está creado, verificado y desmontado. Solo contiene pruebas sintéticas de protección. La aprobación de la extracción sigue vigente; el reloj de retención productiva aún no comienza porque no se han copiado datos productivos.
