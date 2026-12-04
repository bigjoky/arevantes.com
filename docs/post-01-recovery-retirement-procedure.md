# POST-01 — Operación de retirada de recuperación, pendiente de autorización

**Preparada; no ejecutada.** No es una orden de borrado ni una prórroga. Vencimiento máximo de la copia autorizada: **03/11/2026 22:49:51 Europe/Madrid**. No hay automatización de retirada. Si falta autorización al acercarse la fecha, escalar al propietario: no asumir autorización ni ampliar silenciosamente.

## Alcance que debe aprobar el propietario

Imagen exacta: `/Users/joaquinarevalobueno/.codex/arevantes/prod02-recovery/prod02-recovery.sparsebundle`; montaje previsto `/Volumes/AREVANTES_PROD02_RECOVERY`. Incluye baseline, cortes original/final, documentos referenciados, paquetes firmados y dos imágenes ext4 de recuperación. La evidencia redactada de Git/docs se conserva.

Contenedores de la recuperación: `arevantes-prod02-protected-pg17` y `arevantes-prod02-protected-pg17-icu`. Volúmenes `arevantes-prod02-protected-pgdata` y `arevantes-prod02-protected-pgdata-icu`: únicamente sus registros y symlinks que apunten inequívocamente dentro de esa imagen. No incluir apple-dev-postgres, servidores8000/QA, bases de desarrollo, contenedores sintéticos PROD-01 ni archivos ajenos.

Servicios de llavero que requieren aprobación explícita para destruirse, cuenta joaquinarevalobueno: `AREVANTES.PROD02.RECOVERY.image`, `.backup` y `.postgres`. Excluir `AREVANTES.PROD02.SOURCE.READER`, credenciales de Cloud, Supabase, R2 y producción. Nunca mostrar sus valores.

## Secuencia para una futura ejecución autorizada

1. Confirmar nueva autorización escrita con el alcance exacto, que no hay incidencia activa que requiera estos cortes y que existe política de backup vigente para la operación posterior. La necesidad de conservar no prorroga automáticamente esta autorización.
2. Revalidar identidad/rutas/propietario, symlinks, estado de contenedores y ausencia de procesos leyendo la imagen. No usar coincidencias parciales de nombres, comodines ni un comando genérico de limpieza Docker/container.
3. Confirmar exclusión de Time Machine, ausencia de sincronización cloud y posibles copias/snapshots adicionales. Inventariarlas sin eliminarlas automáticamente; revisar el alcance si existen.
4. Guardar recibo redactado con manifiestos y hashes, autor, motivo, fecha y referencias de autorización; conservarlo fuera del perímetro que se retirará. No conservar copias de datos reales ni valores de claves en ese recibo.
5. Detener exclusivamente contenedores incluidos y desmontar la imagen; retirar solo sus registros/volúmenes enlazados verificados, el sparsebundle exacto y las tres claves aprobadas. Evitar seguir symlinks fuera del destino. No modificar bases remotas ni producción.
6. Verificar ausencia del destino y claves, ausencia de montajes/volúmenes enlazados residuales, conservación de los recibos y funcionamiento del entorno de desarrollo. Registrar resultado y cualquier copia adicional que impida afirmar retirada completa.

Borrar archivos o claves no permite afirmar sobreescritura física verificable de SSD/APFS, ni retirada de snapshots o copias desconocidas. La evidencia final debe limitar su afirmación a las ubicaciones y claves efectivamente verificadas.
