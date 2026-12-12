# Publicación de Arevantes en Laravel Cloud

## Destino de producción

- Organización: `Joaquin`
- Aplicación: `Arevantes`
- Entorno: `production`
- Rama desplegada: `main`
- Región: `eu-central-1`
- URL técnica: `https://arevantes-production-qb0eq7.laravel.cloud`

Los identificadores públicos del destino están versionados en `.cloud/config.json`. Las claves API,
variables de entorno y credenciales nunca se guardan en el repositorio.

## Flujo de publicación

Publicación selectiva 05/10/2026: PR131, español predeterminado e inglés opcional,
sin fiscalidad pendiente de develop ni nuevas migraciones. Versión efectiva
`v2026.10.05.2`, commit `f5890858f81fbabc0429aac95b1f8eecd4e2f843`, deployment
`depl-a2e82a80-ddc1-460a-81fc-b038e2266f30` confirmado correcto. `/up` y `/login`
HTTP 200; HTML del login sin cookies en español. La etiqueta `v2026.10.05.1`
se creó antes del merge y referencia el baseline previo: no identifica este cambio.

1. Integrar mediante pull request los cambios verificados de `develop` en `main`.
2. Crear la etiqueta de versión correspondiente.
3. Laravel Cloud inicia automáticamente el despliegue de `main` en `production` mediante Push to
   Deploy.
4. Monitorizar el despliegue desde Laravel Cloud o con el CLI:

   ```bash
   cloud deploy:monitor Arevantes production -n
   ```

5. Si el cambio incluye migraciones, el despliegue las aplica solo (`php artisan migrate --force`).
   Comprobar después que no queda ninguna pendiente (ver «Migraciones»).
6. Confirmar que la versión publicada coincide con el commit de `main` y comprobar:

   ```bash
   curl --fail --show-error --silent https://arevantes-production-qb0eq7.laravel.cloud/up
   curl --fail --show-error --silent https://arevantes-production-qb0eq7.laravel.cloud/login >/dev/null
   ```

## Despliegue manual controlado

Si Push to Deploy no inicia el despliegue, se puede lanzar manualmente desde una copia limpia de
`main`:

```bash
cloud deploy Arevantes production -n
cloud deploy:monitor Arevantes production -n
```

Nunca se considera terminada una publicación hasta que el monitor indique éxito y las comprobaciones
HTTP respondan correctamente.

## Configuración actual

Configuración del entorno `production` verificada con `cloud environment:get` el 08/12/2026.
Laravel Cloud ejecuta este build:

```bash
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
composer patches-repatch --no-interaction
npm ci
npm run build
php artisan optimize
```

Y, como comando de despliegue (`deployCommand`), al activar cada versión:

```bash
php artisan migrate --force
```

Push to Deploy está activo sobre `main`. Cualquier cambio en estos comandos, variables, dominio,
base de datos o caché debe revisarse primero en el entorno y documentarse en la misma pull request.

## Migraciones

**Cada despliegue aplica automáticamente todas las migraciones pendientes**, en un solo lote. No hay
que ejecutarlas a mano. Consecuencias:

- Toda migración que llegue a `main` se aplicará en producción con el siguiente despliegue. Debe
  revisarse en la pull request como cualquier otro cambio: aditiva, reversible y sin reescribir
  datos históricos salvo decisión expresa.
- Si una migración falla, el despliegue termina como fallido. Revisar su log en Laravel Cloud y
  comprobar qué versión quedó activa antes de reintentar.

Después de cada despliegue con migraciones, comprobar (solo lectura):

```bash
cloud command:run <environment-id> --cmd="php artisan migrate:status --pending --no-ansi" -n
cloud environment:logs Arevantes production --minutes=30 -n
```

La primera orden debe responder `No pending migrations`; en los logs no debe haber errores 5xx en
torno al despliegue. `<environment-id>` es el `environment_id` de `.cloud/config.json`. Ejemplo:
VEN-RC, 08/12/2026 (PR #171): el despliegue de `c460cb26` aplicó
`2026_12_08_090000_add_cadastral_reference_to_installations_and_sales_documents` en el lote 92.

Ejecutar una migración a mano con `--path` queda reservado a recuperaciones, por ejemplo si se
desactivara el comando de despliegue:

```bash
cloud command:run <environment-id> --cmd="php artisan migrate --force --path=database/migrations/<fichero>.php --no-ansi" -n
```

Si se decide volver a aplicarlas a mano, el cambio es vaciar el comando de despliegue en Laravel
Cloud y actualizar esta sección en la misma pull request.

## Persistencia y almacenamiento privado

- La base de datos de producción usa PostgreSQL.
- Los documentos privados se almacenan mediante `PRIVATE_FILESYSTEM_DISK=s3` en el bucket privado
  `arevantes-production-private`, ubicado en `eu-central-1`.
- Facturas, justificantes fiscales, documentos laborales, partes, firmas y fuentes de conocimiento
  se sirven siempre mediante controladores autenticados.

Antes de activar el bucket en un entorno que todavía conserve archivos locales, ejecutar:

```bash
php artisan storage:migrate-private local s3
```

El comando copia sin borrar el origen, omite objetos idénticos y verifica SHA-256 después de cada
escritura. Solo después de una migración correcta se configura `PRIVATE_FILESYSTEM_DISK=s3`.

## Controles de producción

- Mantener `APP_DEBUG=false` y un `APP_KEY` exclusivo para el entorno.
- Verificar periódicamente las copias de PostgreSQL y realizar pruebas de restauración.
- Ejecutar las colas como procesos persistentes y el scheduler mediante Laravel Cloud.
- Validar autenticación, CRM, finanzas, documentos privados, correo y `/up` después de cambios de
  infraestructura.

## Recuperación

El workflow SSH heredado no forma parte del flujo de publicación. La recuperación debe priorizar el
historial de despliegues de Laravel Cloud. Mientras siga existiendo el alojamiento anterior, su
procedimiento queda documentado en [`deployment-github.md`](deployment-github.md) únicamente como
referencia temporal.
