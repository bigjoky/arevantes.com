# Propuesta de separación de cambios locales — COM-01A.2

No se ha creado ningún commit ni modificado el índice Git. La copia servida conserva
HEAD `e6c1931956acc2edb0988da36dda23620db97652`, mientras su contenido integrado
parte funcionalmente de `c75d50b4231be1b8a046f912534a4116b824e701`. El árbol
mezcla modificaciones registradas y cientos de archivos nuevos de la integración,
además de desarrollos locales; no es seguro seleccionar todo el directorio como un
único cambio de COM-01A.2.

Propuesta sujeta a revisión y autorización separada:

1. Usar `c75d50b4231be1b8a046f912534a4116b824e701` como referencia ya existente
   de producción. Preparar un cambio revisable con los desarrollos locales
   recuperados de contabilidad, navegación, identidad, COM-01 preliminar,
   pruebas y documentación, contrastados contra ese commit. Validar cada archivo
   compartido y los ficheros nuevos; no incluir configuración `.env`, secretos,
   dependencias instaladas ni datos de desarrollo.
2. Preparar un segundo cambio para COM-01A.2 con sus migraciones, modelos,
   servicios, autorizaciones, interfaz y pruebas una vez completados y verificados.
   Los archivos compartidos con el primer cambio requieren selección por bloques.
3. Conservar los respaldos de `~/Developer/Arevantes/backups/localhost-20261110/`
   y comprobar que cada cambio propuesto reproduce el comportamiento antes de
   solicitar autorización para crear cualquier commit.

La propuesta no certifica todavía una lista exhaustiva de archivos ni autoriza
reordenar o descartar el trabajo actual. No se ha ejecutado commit, push ni despliegue.
