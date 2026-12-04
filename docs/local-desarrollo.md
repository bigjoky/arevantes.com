# Desarrollo y revisión local de Arevantes

La única URL para probar el ERP es [http://localhost:8000](http://localhost:8000). Vite usa 5173 exclusivamente para recursos y recarga; no es una URL alternativa de revisión.

Antes de arrancar, ejecutar `lsof -nP -iTCP:8000 -sTCP:LISTEN` y `lsof -nP -iTCP:5173 -sTCP:LISTEN`. Si 8000 está ocupado, reutilizar esa instancia. Identificar su copia con `lsof -a -p PID -d cwd -Fn`; integrar en ella los cambios de otras copias y verificar que están presentes antes de anunciar que se ven en localhost. No sustituir ni detener procesos ajenos sin identificar su origen.

La copia que servía localhost al preparar este documento es `/Users/joaquinarevalobueno/Sites/arevantes.com`. Para un arranque nuevo, desde la copia que se vaya a servir, ejecutar `./scripts/dev-local.sh` o `composer dev`. Ambos usan 8000 para Laravel y 5173 para Vite y rehúsan arrancar cuando los puertos están ocupados. El script también inicia cola, registros y planificador, como el comando de desarrollo anterior.

Antes de iniciar los procesos o ejecutar migraciones, comprobar el entorno efectivo y que la base sea de desarrollo local e independiente de producción. La configuración observada en la instancia existente indica `APP_ENV=local`, PostgreSQL en `127.0.0.1:5432` y base `arevantes`; esto identifica el destino local, pero no certifica el origen ni la naturaleza de sus datos. Usar datos sintéticos y una base de pruebas aislada para pruebas destructivas. No ejecutar `migrate:fresh` contra la base de desarrollo ni tocar producción.

Una comprobación local no es una publicación. No realizar migraciones remotas, despliegue, commit ni push sin autorización expresa.
