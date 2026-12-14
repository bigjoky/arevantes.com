# Impresos oficiales

Copias de impresos públicos que la app rellena con los datos del trámite. Están
guardadas con estructura PDF simple (sin flujos de objetos) para poder rellenar
sus campos desde `App\Support\Pdf\AcroFormFiller`; el contenido no se modifica.

| Archivo | Impreso | Fuente | Consultado |
| --- | --- | --- | --- |
| `malaga/modelo-339-v13.pdf` | Mod. 339 V. 13, bonificación del IBI por energía solar | Sede Electrónica de Málaga, trámite 6269000058789839899500 | 13/12/2026 |
| `malaga/solicitud-general-v18.pdf` | Mod. 000 V. 18, solicitud general de GESTRISAM | Sede Electrónica de Málaga, trámite 6269000058789822599500 | 14/12/2026 |

Para actualizar una versión: descargar el impreso de la fuente oficial, guardarlo
con `pdf-lib` (`save({ useObjectStreams: false, updateFieldAppearances: false })`),
revisar los nombres de los campos en `MunicipalOfficialForm` y ejecutar
`MunicipalOfficialFormTest`.
