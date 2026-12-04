# Aplicación de diseños por secciones

Al aplicar un diseño proporcionado por el usuario, seguir el criterio permanente
«Implantación del nuevo diseño por secciones» de `docs/roadmap.md`:

- Revisar campos, filtros, acciones y permisos contra las capacidades reales.
- Implementar la interfaz y preparar contratos aditivos para los datos pendientes.
- Registrar en el roadmap unificado cada carencia con dependencias, estado y
  criterio de aceptación; actualizar también lo implantado y su verificación.
- Distinguir capacidad no disponible de datos consultados y vacíos. No fabricar
  datos ni habilitar acciones sin backend autorizado.
- Aplicar este criterio al libro diario y a las siguientes secciones. No anticipar
  diseños aún no proporcionados ni considerar publicado el trabajo local.

# Instancia local única

- Usar `http://localhost:8000` como única URL local de Arevantes.
- Iniciar esta copia con `./scripts/dev-local.sh`; Vite usa 5173 solo como auxiliar de recarga automática.
- Antes de iniciar un servidor, comprobar si 8000 ya está en uso y reutilizar la instancia; no abrir puertos alternativos.
- Los cambios de otras ramas o copias deben integrarse en la copia que sirve esa instancia antes de anunciarlos como visibles.
- Mantener separadas la base local y producción. Una prueba local no equivale a publicación.

# Desarrollo y publicación habitual

- Seguir `docs/deployment-laravel-cloud.md` y el perfil local `scripts/production-release-profile.json`.
- Cuando el usuario solicite publicar: implementar, probar el alcance afectado, verificar compilación, commit y push selectivos, desplegar manualmente en Laravel Cloud, monitorizar y comprobar las rutas afectadas. Informar brevemente.
- No abrir nuevas fases DEPLOY ni repetir auditorías generales o certificaciones de recuperación para cambios ordinarios compatibles. Añadir comprobaciones específicas solo ante riesgos reales de seguridad, contabilidad, datos o incompatibilidad.
- Revisar el diff staged y la ascendencia completa del candidato; no publicar cambios concurrentes ajenos, secretos ni archivos locales. No usar `git add .` en una copia con trabajo concurrente.
- Mantener push-to-deploy y migraciones automáticas desactivados. Revisar las migraciones pendientes antes de publicar; ejecutar únicamente las verificadas mediante una operación explícita coordinada, nunca desde un hook genérico.
- Mantener backups, custodia documental y controles de seguridad. No consumir los seis jobs históricos ni activar workers, scheduler o integraciones como efecto de configurar o realizar un despliegue; requieren autorización específica.
- Configurar este procedimiento no autoriza cambios en producción. Una solicitud posterior de publicación sí autoriza el flujo habitual para ese cambio compatible.
