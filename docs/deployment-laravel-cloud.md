# Publicación habitual de Arevantes en Laravel Cloud

Procedimiento vigente desde el 28/10/2026. Sustituye las instrucciones antiguas de push-to-deploy y migraciones automáticas. Configurarlo no publica código ni cambia producción.

## Destino y configuración

Aplicación `Arevantes`, entorno `production`, rama `main`, región `eu-central-1`. Identificadores públicos en `.cloud/config.json`; perfil operativo en [`scripts/production-release-profile.json`](../scripts/production-release-profile.json). El perfil es una referencia versionada, no una configuración que Cloud importe automáticamente. No contiene secretos.

Mantener en Cloud: push-to-deploy desactivado, hook automático desactivado y deploy command vacío. Sin `php artisan migrate --force` en build, hook ni arranque. Workers y scheduler permanecen desactivados hasta autorización operativa específica. No cambiar integraciones ni consumir la cola histórica `default` (jobs 1–6) al publicar. Las guardas OPS-01 son un candidato local, no se presuponen activas en producción.

Build habitual, conservando las opciones efectivas necesarias del entorno:

```sh
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
npm ci
npm run build
php artisan optimize
```

No usar `composer setup`: incluye migraciones. Las credenciales, APP_KEY y almacenamiento privado existentes se conservan; no ejecutar migraciones de archivos como parte de una publicación ordinaria.

## Flujo de cada cambio

1. Implementar el alcance solicitado, preservando el trabajo concurrente y usando únicamente localhost:8000 para la comprobación local.
2. Ejecutar pruebas relevantes, estilo de los archivos afectados y `npm run build`. Añadir comprobación de tipos cuando cambien contratos TypeScript. Usar PostgreSQL para consultas, locks o migraciones que dependan de PostgreSQL. Los cambios exclusivamente documentales requieren revisión de enlaces, configuración y diff, sin reconstruir la aplicación.
3. Preparar commit selectivo. Revisar `git diff --cached`, archivos nuevos y **todo el rango desde el main remoto**, no solo el último commit. Si hay cambios ajenos en la ascendencia, construir el candidato en una copia limpia del main remoto con los commits propios necesarios. No resetear ni sobrescribir trabajo ajeno, ni hacer force-push. Actualizar las referencias remotas y comprobar de nuevo el diff antes de integrar. Push a main solo con la publicación solicitada y comprobando que el despliegue automático sigue apagado.
4. Comprobar brevemente destino, versión activa, estado y configuración efectiva de Cloud. Revisar si hay migraciones pendientes no relacionadas: no ejecutarlas incidentalmente. Desplegar manualmente el candidato exacto mediante CLI y monitorizar hasta estado final.
5. Verificar SHA activo, deployment correcto, `/up`, `/login` y las rutas afectadas. Las rutas privadas se verifican autenticadas: una redirección al login no prueba que funcionen. Revisar errores recientes del alcance modificado sin crear comunicaciones ni movimientos económicos de prueba.
6. Informar brevemente: cambio, pruebas, commit/deployment y resultado; mencionar solo limitaciones reales. Registrar estado local/publicado en el roadmap cuando corresponda, sin abrir una nueva fase de despliegue.

Antes de usar el CLI, consultar la ayuda de la versión instalada para `deploy`, `deploy:monitor` y las operaciones necesarias. Usar `-n`, destino explícito y monitorización tras cada despliegue. No reutilizar comandos históricos sin comprobar su firma. Si main cambia antes de iniciar el deploy, revisar el nuevo candidato: no publicar un SHA distinto inadvertidamente.

## Migraciones y riesgos concretos

Sin migraciones: no ejecutar comandos de migración. Con migraciones aditivas: revisar pendientes y compatibilidad entre código antiguo/nuevo; aplicar únicamente las aprobadas en el orden necesario y comprobar su registro. SEC-01 ya aplicada debe seguir registrada: no retirarla ni revertirla.

Si se necesita coordinación, activar mantenimiento y controlar únicamente los escritores afectados. No depender de un hook que ejecute todas las pendientes. Las migraciones destructivas, cambios de seguridad/contabilidad, reescrituras históricas o incompatibilidades requieren comprobaciones específicas y autorización para cualquier acción destructiva; explicar el riesgo concreto. No ocultarlo bajo un despliegue ordinario.

Conservar backups y custodia existentes. Para cambios ordinarios no repetir restauraciones o certificaciones completas. Comprobar la recuperación pertinente cuando el cambio pueda alterar datos o documentos. Un rollback de código exige compatibilidad con el esquema; nunca restaurar destructivamente producción ni revertir seguridad para recuperar una versión.

## Parada y fallos

Si falla el build no publicar. Si falla el deployment, revisar la causa y la versión realmente activa antes de reintentar. No activar colas/scheduler ni desactivar protecciones como solución automática. Verificar rutas y errores tras la corrección. La supervisión OPS-01 y sus decisiones de integración continúan separadas de este flujo.

Los antiguos informes DEPLOY/PROD quedan como evidencia histórica, no como requisitos repetitivos para cada cambio. El workflow SSH legado no es un mecanismo de publicación habitual.
