# Publicación productiva verificada

Versión `5473a9045a7be07d6f54df6de382a689071f66d0`, deployment `depl-a315ca58-cbcb-4116-aa10-abc9cdef77c1`. Finalizó el 27/10/2026 a las 23:25:43 Europe/Madrid. Mantenimiento retirado a las 23:28:46. [Recibo técnico](prod-02-production-release-verified.json).

- Candidato certificado integrado con main; conservadas mejoras posteriores de móvil/PWA y numeración. Copia local con cambios concurrentes preservada.
- Copia final cifrada: 214 tablas, 96.407 filas y 13 archivos referenciados recuperados y verificados. Baseline conservado; diez migraciones ensayadas en otra copia. Retención máxima hasta el 03/11/2026 a las 22:49:51 Europe/Madrid; retirada y claves requieren autorización específica, sin borrado automático.
- Diez migraciones productivas aplicadas: 239 → 249. Datos originales de 211 tablas no volátiles comparados por hash sin diferencias; 16 triggers activos, cero índices inválidos. Registro fiscal con RLS para impedir acceso por permisos heredados de Supabase. SSL obligatorio verificado.
- 1.029 pruebas Laravel aprobadas y 42 omitidas por entorno; 59 frontend; TypeScript, lint y compilación correctos. Tras la protección RLS, 20 pruebas de identidad aprobadas, una omitida en SQLite y comprobación real PostgreSQL de denegación de escritura anónima con permisos heredados.
- Producción: auditoría temporal estricta correcta; auditoría económica sin colisiones, descuadres ni huérfanos contables. Lecturas autenticadas en proceso y READ ONLY de dashboard, presupuestos, propuesta, oportunidad y expediente: 200/Inertia. Web, login, salud, PWA y 14 assets: correctos. Las rutas privadas HTTP sin sesión redirigen al login.
- Factura histórica 11: carencia de original previamente aceptada, descarga ordinaria bloqueada. Dos PDF antiguos sin referencia en los directorios de documentos 4/13 conservan hash coherente con el nombre; sus originales vinculados son íntegros. Su atribución histórica sigue pendiente, no se modificaron ni se presentaron como originales acreditados. Están fuera de la extracción autorizada de archivos referenciados.
- Despliegue automático y hook de migraciones permanecen desactivados para evitar próximas publicaciones sin coordinación. Scheduler y workers ya estaban sin configurar; no se iniciaron procesos ni se consumieron trabajos pendientes.

Estos resultados sustituyen los bloqueos de publicación de informes anteriores. No certifican la conservación legal de originales históricos ausentes ni la atribución de PDF sin referencia.
