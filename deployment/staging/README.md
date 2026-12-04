# Propuesta sin aprovisionar

Estos archivos NO son configuración Cloud importable ni un `.env` utilizable. No están cargados por Laravel, CI ni `dev-local.sh`. No copiar el contexto `.cloud` de la raíz. No contienen credenciales ni autorizaciones.

`policy.template.json` bloquea deliberadamente (`approved:false`, destinos y hashes nulos). Después de autorización, el operador prepara una copia privada con allowlist de los recursos nuevos y hashes de claves nuevas, revisada por un segundo responsable. No completar con valores productivos ni guardar secretos/inventarios privados en Git. `approved:true` no sustituye la autorización humana.

El inventario privado es JSON normalizado: campos `FIELDS`, `SECRETS`, `PROOFS`, `OFF` y controles explícitos en `scripts/deployment/staging_guard.py`. Los tests contienen un ejemplo exclusivamente sintético. No es un lector de `.env`: no ignora conexiones alternativas ni demuestra que un inventario manual refleje la configuración efectiva. Cada prueba booleana requiere recibo externo fechado, actor, destino y hash, conservado privadamente. Cualquier desconocido se registra como falso/ausente y bloquea.

Antes de conectar la aplicación o ejecutar un comando de escritura:

```sh
python3 /ruta/al/candidato/scripts/deployment/staging_guard.py /ruta/privada/policy.json /ruta/privada/inventory.json
```

Ejecutar desde directorio exclusivo QA, sin contexto Cloud o con IDs QA coincidentes. Códigos: 0 controles satisfechos, 1 rechazo, 2 entrada ilegible/inválida. Solo se imprimen códigos de error, nunca entradas. El checker no ejecuta comandos posteriores: el operador debe detener la secuencia ante cualquier código distinto de cero. No existe bypass ni ejecutor remoto en esta fase.

Normalización obligatoria por el operador, ANTES del bootstrap Laravel que podría conectar servicios:

| Inventario | Origen real que debe contrastarse |
| --- | --- |
| app/environment | Metadatos Cloud explícitos, token de alcance QA, contexto local |
| db_* y db_url | DB_HOST/DATABASE_URL/DB_URL según config/database.php; conexiones completas, URL descompuesta y configuración cacheada del artefacto |
| cache/session/queue y connection_overrides | Configuración efectiva completa de cache, session, queue, failed jobs, locks y conexiones alternativas; todas sobre PG QA |
| storage/backup | filesystems.private/default, AWS_*, POSTGRES_BACKUP_*, paths reales y permisos IAM; claves separadas por bucket |
| app_key y hashes | APP_KEY nueva; hashes de secretos nuevos emitidos para QA y denylist productiva aprobada sin exportar secretos productivos |
| integrations/webhooks | services, mail, broadcasting, notificaciones, banca, IA, fabricantes, APNs y rutas públicas/importaciones; inventario exhaustivo de variables y defaults |
| procesos | Todas las instancias, managed queues, cron externos, hooks, push-to-deploy y procesos persistentes |
| proofs | Evidencias de TLS/acceso, grants, scope de claves, egress, runtime y manifiestos; no autodeclaración automática |

Los defaults Nominatim/GeoNames son externos aunque sus credenciales estén vacías. Sustituirlos por endpoints loopback cerrados para QA, bloquear salida de red y probar que los flujos no llaman al proveedor real. Sesión: cookie host-only QA (`SESSION_DOMAIN` vacío), Secure/HttpOnly/SameSite=lax. URL exclusiva HTTPS. APP_ENV=production conserva CSP/HSTS actuales: la identidad QA depende de recursos y permisos, nunca del texto APP_ENV.

No usar los ejecutores DEPLOY-02 locales contra remoto: exigen localhost y bases marcadas. La adaptación remota se revisará después de autorización, con guards de destino antes de cada escritura/restore. Los tests de este directorio solo prueban el checker offline; no certifican la infraestructura.
