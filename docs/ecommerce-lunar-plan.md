# Tienda «Suministros Arevantes» con Lunar — propuesta ECOM-01

Fecha: 15/12/2026. Estado: **plan y decisiones aprobados el 15/12/2026**; fases 0 a 3 implantadas en local (§8 a §10), sin publicar.
Anexo del roadmap unificado, no un programa paralelo. La prioridad
fiscal al 01/01/2027 se mantiene.

## 1. Lunar: lo verificado

| Aspecto | Dato | Fuente |
| --- | --- | --- |
| Versión estable | `lunarphp/lunar` **1.5.0** (26/08/2026) | Packagist |
| Requisitos 1.5 | `php ^8.3`, `laravel/framework ^12.0\|^13.0`, `filament/filament ^4.1`, ext `bcmath`, `exif`, `intl` | composer.json 1.x |
| PHP 8.5 | El rango lo admite, pero la documentación no lo declara probado. Se verifica con la suite | — |
| 2.x | `2.0.0-beta.2` (01/12/2026), Filament 5, inventario por ubicación. **No estable** | Packagist, docs |
| Bases de datos | MySQL 8+ y PostgreSQL 9.4+ | docs instalación |
| Núcleo (`lunarphp/core`) | spatie/laravel-medialibrary, spatie/laravel-activitylog, laravel/scout, lunarphp/nestedset | composer.json |
| Panel (`lunarphp/lunar`) | Filament 4 + Livewire, spatie/laravel-permission ^6.12, barryvdh/laravel-dompdf | composer.json |
| Tablas | Prefijo configurable `lunar_` (`config/lunar/database.php`), `disable_migrations` para versionarlas en la app | docs |
| Personal del panel | Modelo y tabla propios (*staff*), separados de `users` | docs |
| Clientes | `Lunar\Models\Customer` con pivote `customer_user` hacia el modelo de `auth.providers.users.model`; grupos de clientes (precios, visibilidad, impuestos y envíos) | docs |
| Stock | Un entero por variante (`stock`, `backorder`, `purchasable = always\|in_stock`). Sin almacenes ni reservas en 1.x | docs |
| Impuestos | TaxZone (país/provincia/CP), TaxClass, TaxRate; precios con o sin IVA (`stored_inclusive_of_tax`) | docs |
| Pagos | Oficial: `lunarphp/stripe` (PayPal y Opayo, en alfa, según la página). **Redsys no existe**, ni oficial ni de la comunidad | docs |
| Envíos | `lunarphp/table-rate-shipping` (tarifas por peso/importe, gratuito y recogida) | docs |
| Referencias de pedido | Generador sustituible (`OrderReferenceGeneratorInterface`) | docs |
| Telemetría | Activa por defecto; se desactiva con `Telemetry::optOut()` | docs |

Recomendación: **Lunar 1.5** (estable, Laravel 13 y Filament 4). Planificar la
migración a 2.x cuando sea estable; aporta inventario por ubicación, que encaja
con los almacenes de Arevantes.

## 2. Hallazgos que condicionan el diseño

1. **Laravel 13.39**, no 12. Lunar 1.5 lo admite.
2. **Colisión de tabla `permissions`**: Arevantes ya tiene `permissions` (perfiles de
   permisos) y spatie/laravel-permission la crea con ese nombre. Antes del primer
   `migrate` hay que renombrar en `config/permission.php` las tablas de spatie
   (`lunar_permissions`, `lunar_roles`, `lunar_model_has_*`, `lunar_role_has_permissions`).
   `media` y `activity_log` no existen hoy, pero conviene prefijarlas también.
   `products` no colisiona porque Lunar usa `lunar_products`.
3. **`User` es personal interno** con perfiles y `hasRole()` propio. Los clientes
   web no deben ser `User`: tendrían acceso a la autenticación del ERP. A `User`
   **no** se le añade el `HasRoles` de spatie, porque chocaría con su `hasRole()`.
4. **El portal del cliente funciona con enlaces con token**, no con contraseña.
   La tienda necesita una identidad de comprador propia (guard `shop`).
5. **«Suministros» ya significa otra cosa** en Arevantes: puntos de suministro
   eléctrico (CUPS, `energy-supply-roadmap.md`). Para no confundir menús,
   permisos e informes, propongo la clave interna `supplies_store` y la etiqueta
   «Tienda Suministros». Lo decide el usuario.
6. **No hay factura simplificada de venta**. Las ventas tienen `order`,
   `delivery_note`, `invoice` y `credit_note`. Una venta B2C web exige factura
   simplificada o completa, dentro del mismo servicio de emisión, numeración y
   VERI\*FACTU (`fiscal-readiness-2027.md`).
7. **No hay pasarela de pago** en el código. Los cobros se registran en
   `SalesDocumentPayment`, con idempotencia y conciliación bancaria.
8. **La web pública es Inertia/React** (`welcome`, `pages/public`). Una tienda en
   Livewire o Blade rompería la coherencia visual. Lunar funciona sin interfaz
   (*headless*), así que el escaparate se hace en React.
9. Producción usa **PostgreSQL**, y los tests, SQLite en memoria. Las migraciones de Lunar
   se prueban en ambos.

## 3. Mapa de solapamientos y fuente de verdad

| Dominio | Arevantes | Lunar | Fuente de verdad y sincronización |
| --- | --- | --- | --- |
| Artículo | `Product` (SKU, tipo, unidad, IVA, cuentas, coste, PVP, series, componentes, códigos de barras) | `Product` + `ProductVariant` (atributos, colecciones, marcas, medios, URL y SEO) | **Arevantes** para identidad, SKU, IVA, cuentas, coste y seguimiento de stock y series. **Lunar** para la presentación web. Tabla puente `lunar_variant_product_links` (variante ↔ `products.id`). Solo los artículos marcados «vendible en tienda» y con área `supplies_store` |
| Stock | `StockBalance` por almacén, `StockReservation`, movimientos, recuentos, mermas, series | `variant.stock` (entero) | **Arevantes**. Se publica en Lunar como disponible = saldo de los almacenes de la tienda − reservas activas. Recálculo en cola tras cada movimiento o reserva, más una conciliación nocturna. Lunar nunca escribe stock |
| Reserva y salida | `StockReservations` y `SalesStockAllocator` con `sales_document_id` | descuenta al comprar | Al confirmarse el pago se crea en Arevantes un pedido de venta con reserva, en una transacción con bloqueo. La salida real la registra el albarán. Si falta stock, el pedido queda «pendiente de stock», sin sobreventa silenciosa |
| Precio | `sale_price` (decimal) | `prices` en céntimos por moneda y grupo, con precios escalonados | Decisión del usuario (§6). Propuesta: PVP web en Lunar (grupo «retail»), con alerta si queda por debajo del coste |
| IVA | `TaxRate` con cuentas 477/472 y libros | TaxClass, TaxRate y TaxZone | **Arevantes**. Clases de Lunar derivadas de `TaxRate` (21/10/4/0). Al convertir el pedido, Arevantes recalcula y, si difiere en más de 0,01 €, el pedido va a revisión sin facturar. Venta solo a península y Baleares salvo otra decisión: Canarias, Ceuta y Melilla (IGIC/IPSI) y la UE (OSS) quedan fuera de la fase 1 |
| Cliente | `Person` (CRM, facturación, consentimientos, portal) | `Customer`, `Address`, `CustomerGroup` y `customer_user` | **Person**. Cada `Customer` se enlaza a una `Person` (`person_id`). La deduplicación por NIF o email se hace con revisión, sin fusión automática. Comprador web = cuenta `ShopAccount` (guard `shop`) enlazada a `Person`, o compra como invitado. Consentimientos en `CustomerConsent` |
| Pedido | `SalesDocument` (`order` → `delivery_note` → `invoice`, abonos), huella, PDF archivado y asiento | `Order`, `OrderLine`, `Transaction`, estados | Lunar conserva el pedido comercial (carrito, envío, pago). **Toda la documentación fiscal es de Arevantes**: pedido de venta, albarán y factura (simplificada o completa) con su serie `WEB`, asiento, IVA y VERI\*FACTU. Lunar no emite facturas ni PDF fiscales |
| Pago | `SalesDocumentPayment`, conciliación y remesas | `Transaction` (driver) | La pasarela confirma por webhook con firma. Lunar registra la transacción y Arevantes crea el cobro con `idempotency_key` = id de la transacción. Comisiones como gasto y liquidaciones de la pasarela conciliadas con el banco |
| Devolución | `credit_note`, `GoodsReturn` | `Transaction` de tipo refund | Desistimiento de 14 días: abono rectificativo en Arevantes, entrada de stock y reembolso por la pasarela con la misma idempotencia |
| Área de negocio | `BusinessLineCatalog` (solar, hvac, ev_charger, electrical, security), `business_lines` en `Product` | Channel | Nueva área `supplies_store` en el catálogo (aditiva). Los informes de ventas por área la incluyen. Lunar usa un solo canal `webstore` |
| Permisos | `Permission` + `PermissionProfile`, Gates | Staff + spatie | Nuevos permisos `view-store`, `manage-store-catalog`, `manage-store-orders`. El acceso al panel de Lunar depende de ellos (§6) |
| API móvil v1 | Sanctum, OpenAPI | — | Sin cambios hasta la fase 5. Después, solo endpoints aditivos (pedidos web por preparar) |
| Web pública | Inertia/React | — | Escaparate en React con `lunarphp/core` como motor de carrito, precios y pedidos |

## 4. Funcionalidad que no debe perderse

**Lunar aporta y Arevantes no tiene:** carrito y *checkout*, variantes y atributos,
colecciones jerárquicas, marcas, medios con conversiones, URL y SEO, descuentos y
cupones, grupos de clientes con precios escalonados, tarifas de envío, búsqueda
(Scout) y el panel de *merchandising*.

**Arevantes aporta y Lunar no tiene:** almacenes y furgonetas, reservas, series,
recuentos, mermas, compras y reaprovisionamiento, numeración fiscal por ejercicio,
huella, factura rectificativa, asientos, 303/390/347, VERI\*FACTU, CRM, portal,
instalaciones y órdenes de trabajo.

Regla: ninguna de las dos pierde nada. Lunar no reimplementa stock ni facturación,
y Arevantes no reimplementa carrito ni *merchandising*. La sincronización solo va
en la dirección de su fuente de verdad.

## 5. Riesgos

- **Doble facturación o numeración**: Lunar no emite facturas. Su referencia de
  pedido (`WEB-00000001`) no es un número fiscal. Una restricción única en
  `sales_documents` por pedido de Lunar y un comando idempotente de conversión.
- **VERI\*FACTU**: las facturas web pasan por el mismo servicio de emisión, así
  que heredan la remisión en cuanto exista. Abrir la tienda antes de esa fecha no
  crea otro sistema de facturación.
- **Factura simplificada**: requiere un tipo nuevo, una serie y un tratamiento en
  los libros y en el 303 (y su canje por factura completa si el cliente la pide).
  Es un cambio fiscal: va a la rama fiscal unificada y se coordina con su roadmap.
- **Normativa de consumo y comercio electrónico**: aviso legal, condiciones de
  venta, desistimiento, garantías, RGPD, cookies y precios con IVA. Los textos
  legales los aporta el usuario; no se inventan.
- **Migraciones en producción**: alrededor de 60 tablas `lunar_*` nuevas, aditivas.
  Se versionan en `database/migrations` (`disable_migrations=true`), se ensayan en
  PostgreSQL local y se despliegan con la tienda desactivada (`STORE_ENABLED=false`).
- **Dependencias**: Filament 4, Livewire 3, spatie permission, medialibrary,
  activitylog y Scout, con más peso en Composer y otro *frontend* (el panel). Hay
  que comprobar `intl`, `exif` y `bcmath` en Laravel Cloud y la convivencia
  `dompdf/dompdf ^3.1` ↔ `barryvdh/laravel-dompdf ^3`.
- **Rendimiento**: el recálculo de stock y precios va en cola; el escaparate se
  cachea y su búsqueda usa el driver `database` de Scout, sin servicio externo.
- **Seguridad**: el panel de Lunar queda tras su propio inicio de sesión y
  permisos. Los webhooks se verifican con firma, el guard `shop` va aislado del
  ERP y `/lunar` lleva *rate limit*.
- **Privacidad**: desactivar la telemetría de Lunar.

## 6. Decisiones del usuario (15/12/2026)

| Decisión | Elección | Consecuencia |
| --- | --- | --- |
| Pasarela | **Redsys** (TPV virtual del banco; Bizum si el comercio lo tiene contratado) | Driver propio `PaymentType` de Lunar: redirección firmada (HMAC-SHA256), notificación en línea verificada e idempotente, devoluciones (operación 3). Pruebas con el entorno de test de Redsys. Las claves reales las configura el usuario en producción; nunca en el repositorio |
| Ubicación | **Subdominio `ecommerce.arevantes.com`** (configurable con `STORE_DOMAIN`) | `Route::domain()` sobre la misma aplicación y el mismo despliegue. En local, `ecommerce.localhost:8000` sobre la instancia única de 8000. Cookie de sesión propia del subdominio y DNS y dominio en Laravel Cloud a cargo del usuario |
| Panel | **Panel de Lunar** (Filament) en `arevantes.com/lunar`, para el personal autorizado | Fichas, fotos, colecciones, precios y descuentos. Stock, documentos fiscales, cobros y contabilidad siguen en Arevantes. Las pantallas del ERP enlazan al panel. Menú «Tienda» |
| Ámbito | **B2C y B2B en península y Baleares**, con IVA | Factura simplificada o completa si el cliente da NIF. Sin Canarias, Ceuta, Melilla ni UE |
| Envíos | **Tarifas propias** (table-rate-shipping), envío gratis desde un umbral y **recogida en almacén** | El seguimiento del transportista se introduce a mano en el albarán |
| Compradores | **Cuenta de comprador + invitado** | Modelo `ShopAccount` con guard `shop`, separado de `users`, enlazado a `Person`. El invitado se enlaza o crea una `Person` con revisión de duplicados |
| Precio web | **Maestro en Lunar** | Arevantes avisa si el PVP web queda por debajo del coste del artículo |
| Área | Clave interna `supplies_store`; marca «Suministros Arevantes»; menú «Tienda» | Sin colisión con «Suministros» (CUPS) |
| Versión | Lunar **1.5** estable | Migración a 2.x cuando sea estable |

Pendiente de aportar por el usuario antes de la apertura: textos legales
(aviso legal, condiciones de venta, desistimiento, privacidad y cookies),
contrato y claves de Redsys, DNS del subdominio y umbral de envío gratis.

## 7. Fases (cada una entregable por separado)

| Fase | Contenido | Criterio de aceptación |
| --- | --- | --- |
| **0 · Base** | Composer con Lunar 1.5, tablas spatie renombradas, migraciones versionadas, telemetría desactivada, `STORE_ENABLED=false`, área `supplies_store`, permisos nuevos, `LunarUser` en `User` sin `HasRoles` | Suite completa en SQLite y PostgreSQL. Ninguna ruta ni pantalla existente cambia. `migrate` y `rollback` limpios en PostgreSQL |
| **1 · Catálogo** | Puente artículo ↔ variante, publicación desde Arevantes, sincronización de stock disponible en cola, impuestos derivados y acceso al panel según la decisión 3 | Publicar o retirar un artículo. Stock web = saldo − reservas. Tests de sincronización y de que no se escribe stock desde Lunar |
| **2 · Escaparate y carrito** | Páginas React en `ecommerce.arevantes.com` (listado, ficha, carrito), cuentas `shop` e invitado, tarifas de envío y recogida, textos legales aportados | Navegación, carrito persistente, precios con IVA y accesibilidad. Sin pago real |
| **3 · Pago y pedido** | Driver Redsys (redirección, notificación firmada, Bizum, devoluciones), `Order` → `SalesDocument` pedido + reserva + cobro idempotente | Pago y devolución en el entorno de pruebas de Redsys. Reintentos de webhook sin duplicados. Sin stock → pendiente |
| **4 · Fiscal** (rama fiscal) | Factura simplificada y serie `WEB`, albarán al enviar, factura al expedir, asiento, IVA en libros y 303, abonos por desistimiento | Libro diario y 303 cuadran con los pedidos de prueba. Numeración sin huecos. Huella y PDF archivado |
| **5 · Operación** | Preparación y expedición, panel de pedidos web en Arevantes, informes por área, API móvil aditiva (preparación de pedidos), conciliación de liquidaciones de la pasarela | Recorrido completo en local, del pedido al cobro conciliado. OpenAPI actualizado |
| **6 · Apertura** | Revisión legal, carga de catálogo, `STORE_ENABLED=true` en producción | Solo con la confirmación explícita del usuario |

## 8. Implantado en local (15/12/2026) — fases 0 y 1, sin publicar

**Fase 0 · Base**

- `lunarphp/lunar ^1.5` (1.5.0, Filament 4) con 55 paquetes nuevos y **ningún
  paquete existente actualizado**. `composer require -W` subía 61 paquetes
  ajenos (Laravel 13.46, Symfony 8.2…) y se descartó.
- Migraciones de Lunar versionadas en `database/migrations/lunar`
  (`disable_migrations=true`), cargadas por `StoreServiceProvider`. En
  producción, como el resto: `migrate --path=database/migrations/lunar`.
- Tablas de spatie con prefijo (`config/permission.php`). La migración de Lunar
  **omitía crear `permissions` si ya existía** y habría reutilizado en silencio
  la tabla de perfiles de Arevantes. `media` y `activity_log` conservan su
  nombre porque Lunar los fija en sus migraciones (ver nota de nombres reservados).
- Telemetría desactivada (`Telemetry::optOut()`). Por defecto enviaba a diario
  el número de pedidos, el importe total y el hash del dominio.
- Se retiran los `Route::model()` de Lunar. Secuestraban `{product}`, `{taxRate}`,
  `{transaction}`, `{asset}` y `{tag}` de rutas de Arevantes.
- El `Gate::after` global del panel solo actúa con cuentas `Staff`. Antes añadía
  una consulta en cada petición del ERP y fallaría con un `App\Models\User`.
- Los listeners de seguridad (login y logout) ignoran la sesión `staff`, que
  deriva de una sesión de Arevantes ya registrada.
- `morph_prefix` sigue en `null`: Lunar escribe `'product_variant'` a mano.
  Arevantes guarda clases completas en sus columnas *morph*, así que no hay choque.
- **No** se añade `LunarUser` a `User`: los compradores serán cuentas `shop`
  (fase 2). Las columnas `user_id` de Lunar (pedidos y carritos) quedan nulas.
- Panel en `arevantes.com/lunar`: `EnsureStorePanelAccess` exige la sesión del
  ERP con permisos de tienda, crea o actualiza la cuenta `Staff` enlazada
  (`lunar_staff.user_id`, contraseña inutilizable) y recalcula sus permisos en
  cada carga de página. Doble factor: el de Arevantes. Entrada «Tienda online» en
  Almacén y compras → Productos (`/store/panel`).
- Permisos nuevos (solo para el perfil de administración):
  `manage-store-catalog` (catálogo y colecciones), `manage-store-orders`
  (pedidos, clientes y descuentos) y `manage-store-settings` (administrador
  del panel).
- Área `supplies_store` («Tienda Suministros Arevantes») en los artículos. No es
  un tipo de instalación.
- Recursos de Filament publicados en `composer install`
  (`filament:assets`) y excluidos de Git.

**Fase 1 · Catálogo**

- `store:sync` (programable con `STORE_STOCK_SYNC_APPROVED`, 05:45 Europe/Madrid)
  y `StoreSetup` crean, de forma idempotente, español, euro, el canal `webstore`,
  los grupos Particulares y Empresas, los atributos Nombre y Descripción, el tipo
  «Suministro», España y el IVA. Sustituyen a `lunar:install`, que crearía inglés,
  dólar y un administrador propio.
- IVA: una clase de Lunar por cada tipo activo de Arevantes (`store_tax_class_links`),
  zona España con precios mostrados con IVA.
- Publicación desde la ficha del artículo (bloque «Tienda online»). Requisitos:
  área de la tienda, artículo activo, producto físico, control de stock,
  referencia e IVA activo. Retirar pasa la ficha de Lunar a borrador y
  volver a publicar reutiliza la misma variante.
- Ficha web inicial con nombre, descripción y PVP de Arevantes. Después, la
  ficha y el precio se gestionan en Lunar, y la ficha de Arevantes avisa si el
  precio web sin IVA queda por debajo del precio de compra.
- Stock web = existencias de los almacenes de la tienda (`STORE_WAREHOUSES`;
  por defecto, el almacén por defecto) − reservas activas, en unidades enteras.
  Se recalcula en cola tras cada movimiento o reserva, y por la noche.
- `StoreVariantGuard`: en las variantes enlazadas, Lunar no puede cambiar la
  referencia, el IVA, el stock ni la regla de venta; el resto de la ficha sí.
  Una variante sin artículo de Arevantes queda sin stock y no se puede vender.
- Cambios en Arevantes (referencia, IVA, desactivación, retirada del área) se
  trasladan solos. Si el artículo deja de cumplir los requisitos, se retira.

**Verificación:** ver la entrada ECOM-01 del roadmap.

**Pendiente o conocido (no bloquea las fases 0 y 1):**

- Las actualizaciones masivas de reservas (`->update()` sin eventos) no lanzan
  el recálculo inmediato: las cubre la conciliación nocturna, y la fase 3
  comprobará el stock real al confirmar el pedido.
- Nombres reservados: `media` y `activity_log` quedan para Lunar.
- Las migraciones de Lunar se copian a `database/migrations/lunar` y son
  nuestras: `2022_05_10_100000_fix_last_four_on_transactions_table` lleva un
  `down()` corregido para PostgreSQL (el original no podía revertirse). Al
  actualizar Lunar hay que comparar las migraciones nuevas del paquete.
- El panel de Lunar sigue en inglés en parte de sus textos; el paquete trae `es`,
  pero falta revisarlo en el navegador local.
- Falta la comprobación visual en `localhost:8000`: esta rama no la sirve la
  instancia única y hay que integrarla antes.
- `composer audit` señala avisos en paquetes que **ya estaban** (laravel/framework,
  symfony/*, web-auth/*, phpseclib…), ninguno de los añadidos. Revisión aparte.

## 9. Implantado en local (15/12/2026) — fase 2, sin publicar

Diseño propuesto por Claude y aprobado por el usuario el 15/12/2026 (lienzo
«Escaparate Suministros Arevantes — propuesta»).

- **Dónde se sirve:** `routes/store.php`, registrado por `StoreServiceProvider`
  en `STORE_DOMAIN` (producción: `ecommerce.arevantes.com`) o, sin dominio, bajo
  `/STORE_PATH` (`/tienda` en localhost:8000). Devuelve 404 mientras
  `STORE_ENABLED` sea false.
- **Catálogo** (`StoreCatalog`): solo artículos publicados, vivos en Lunar y
  activos en Arevantes. Búsqueda por nombre o referencia de Arevantes, filtro
  «solo con stock», orden por nombre o precio, categorías = colecciones de Lunar
  con algo visible (sin colecciones, el filtro no aparece). Precio de Lunar (sin
  IVA) más el tipo de su clase de impuesto.
- **Particular / Empresa:** en sesión (o el tipo de la cuenta). Particular ve
  precios con IVA; empresa, sin IVA. El total del carrito siempre lleva IVA.
- **Carrito** (`StoreCart`): modelo `Cart` de Lunar guardado en la sesión, sin
  `CartSession` para no asociar carritos a usuarios de Arevantes. Nunca supera el
  stock web; los artículos retirados se marcan y bloquean el pedido.
- **Envíos** (`StoreShipping`, modificador de Lunar): tarifa península, tarifa
  Baleares (CP 07) y recogida en cada almacén de `STORE_WAREHOUSES`, con precios
  `STORE_SHIPPING_*` / `STORE_PICKUP_PRICE` en euros con IVA. Sin valor, la opción
  aparece como «Tarifa pendiente de configurar» y no se puede elegir. Canarias,
  Ceuta y Melilla quedan fuera.
- **Cuentas:** guard `store` y tabla `store_buyers`, enlazada a un `Customer`
  de Lunar con su grupo (Particulares/Empresas). Un comprador nunca entra en
  Arevantes, y cerrar su sesión no cierra la de Arevantes. Compra como invitado
  con correo y teléfono.
- **Checkout:** datos (NIF obligatorio para empresa), entrega y resumen. El pago
  es la fase 3: el botón está desactivado, la pantalla lo dice y no se crea
  ningún pedido.

**Pendiente o conocido (fase 2):**

- Tarifas de envío y recogida, plazos y textos legales de venta (condiciones de
  venta, envíos y devoluciones): los aporta el usuario. Hasta entonces el pie
  enlaza solo aviso legal, privacidad y cookies de arevantes.com.
- Recuperación de contraseña y verificación de correo del comprador.
- En `ecommerce.arevantes.com` también responden las rutas de Arevantes (no
  tienen dominio): antes de la apertura hay que limitar ese dominio al escaparate.
- El catálogo se ordena en memoria (hasta 1000 artículos): basta para la
  apertura; con más artículos habrá que paginar en la consulta.
- La búsqueda usa el nombre de Arevantes, no el nombre web editado en Lunar.

## 10. Implantado en local (15/12/2026) — fase 3, sin publicar

- **Pasarela** (`RedsysGateway`): firma `HMAC_SHA256_V1` (clave por pedido con
  3DES y HMAC-SHA256), entorno de pruebas o real (`STORE_REDSYS_ENV`), número de
  pedido Redsys nuevo en cada intento. Sin `STORE_REDSYS_MERCHANT_CODE` y
  `STORE_REDSYS_SECRET` el pago no se ofrece. Bizum solo con `STORE_REDSYS_BIZUM`.
- **Pagar:** el checkout exige datos y entrega guardados y vuelve a comprobar el
  stock. Lunar crea (o reutiliza) el pedido en `awaiting-payment` con una
  transacción `intent` pendiente, y el comprador sale al TPV con el formulario
  firmado.
- **Confirmación:** la notificación en línea (`POST /redsys/notificacion`, sin
  sesión ni CSRF, validada por firma) y el retorno OK/KO aplican la misma
  respuesta con bloqueo e idempotencia: se comprueban firma, importe y moneda;
  si se autoriza, la transacción pasa a `capture` y el pedido a
  `payment-received`. Un pago denegado no toca el carrito y se puede reintentar.
  Un segundo cobro sobre un pedido ya pagado se registra y se avisa en el log
  para devolverlo.
- **Arevantes** (`CreateStoreSalesOrder` en cola, 5 intentos): cliente `Person`
  (solo se reutilizan los creados por la tienda, `data_source = store_web`, o el
  de la cuenta del comprador), pedido de venta en borrador con su número de serie,
  líneas que cuadran céntimo a céntimo con Lunar (envío como línea sin artículo),
  notas con la referencia web y la autorización, y reserva en un almacén de la
  tienda (primero el de recogida). Enlace en `store_order_links`, único por
  pedido Lunar. Sin stock libre: `stock_status = pending`.
- **Devoluciones:** el botón «Reembolsar» del panel de Lunar llama a Redsys
  (operación 3) y guarda la transacción `refund`; nunca supera lo cobrado.

**Pendiente o conocido (fase 3):**

- El cobro (`SalesDocumentPayment`) y la factura llegan en la fase 4 (§12).
- En local la notificación de Redsys no llega a `localhost`: la confirmación
  entra por el retorno OK, que Redsys firma igual.
- La devolución total genera la rectificativa en la fase 4 (§12).
- La reserva no se reparte entre almacenes, y nadie recibe aviso de los
  pedidos pendientes de stock (fase 5).

## 11. Cambio de criterio (15/12/2026) — tipo de cliente según la cuenta

A petición del usuario se retira el selector Particular/Empresa del escaparate.

- **Particular:** visitantes, invitados y cuentas sin acceso de empresa. Precios
  con IVA y precios del grupo «Particulares».
- **Empresa:** solo cuentas cuyo cliente de Lunar está en el grupo «Empresas».
  Registrarse como empresa crea la solicitud (`store_buyers.customer_type =
  business`) y deja la cuenta en «Particulares»; el personal la concede desde
  el panel (Clientes → grupos), donde ve la razón social y el NIF. Con acceso de
  empresa: precios sin IVA, precios y descuentos del grupo «Empresas»
  (configurables en el panel de Lunar) y factura a nombre de la empresa (razón
  social y NIF obligatorios en el checkout).
- El tipo nunca lo decide el formulario: un particular que envíe
  `customer_type = business` sigue comprando como particular.

## 12. Fase 4 — factura y cobro en Arevantes (15/12/2026)

Decisión del usuario: factura simplificada para particulares y completa para
empresas.

| Comprador | Factura | Serie |
|---|---|---|
| Empresa con acceso concedido | Completa | WEB |
| Particular que da su NIF | Completa | WEB |
| Particular sin NIF, hasta 3.000 € | Simplificada | WEBS |
| Particular sin NIF, más de 3.000 € | Borrador cobrado; el personal la emite con NIF | WEB |

Flujo, dentro del trabajo `CreateStoreSalesOrder` (idempotente y con reintentos):

1. Pedido de venta (fase 3).
2. Borrador de factura con las mismas líneas e importes que el pedido
   (`collect_before_invoice`), enlazado en `store_order_links.invoice_id`.
3. Cobro con tarjeta o Bizum por el importe cobrado por Redsys; si no coincide
   con la factura, se detiene y lo anota.
4. Emisión con `SalesDocumentIssuer`, el mismo servicio que usa la pantalla de
   ventas. La fecha es la del día del cobro, porque el IVA se devenga con el
   anticipo.

La devolución total desde el panel de Lunar emite la rectificativa (serie REC).
La parcial queda anotada en el pedido de Lunar para prepararla a mano.

## 13. Fase 5, primera tanda — operación y apariencia (15/12/2026)

- **Pedidos web en Arevantes** (`/store/web-orders`): lista de pedidos pagados
  con pedido de venta, reserva, factura y entrega, y lo que necesita atención.
- **Expedición:** albarán y salida del pedido de venta como cualquier venta. Al
  completarse la entrega, el pedido de Lunar pasa a `dispatched`.
- **Avisos** (`StoreOrderNotification`): sin stock, factura pendiente de NIF,
  fallo al pasar a Arevantes y solicitud de cuenta de empresa.
- **Panel de Lunar con la apariencia de Arevantes** (`store/panel-theme`):
  Instrument Sans, verde #007e59, grises con el tono 165 de la escala oscura,
  barra lateral de Arevantes, logo y modo de la cookie `appearance`. Los valores
  copian `resources/css/app.css`: si cambia la escala de Arevantes, se actualiza
  también esta vista.

## 14. Fase 5, segunda tanda (15/12/2026)

- **Reserva repartida** (`SalesStockAllocator::reserveAvailable`): solo si el
  conjunto de almacenes de la web cubre el pedido entero.
- **Correo de cuenta de empresa** (`StoreBusinessAccess`, `BusinessAccessGranted`):
  el panel de Lunar no emite eventos al cambiar los grupos del cliente, así que
  una tarea revisa cada cinco minutos y marca `business_notified_at`. Necesita
  `STORE_CUSTOMER_MAIL_APPROVED`.
- **API móvil**: `GET /api/mobile/v1/store/web-orders[/{order}]`, solo lectura.
- **Resumen del mes** (`StoreSalesSummary`): ventas desde las facturas emitidas y
  cobros por día para conciliar en Bancos.

Queda: conciliación automática de remesas (necesita un extracto real del banco)
y preparar o expedir desde la app.
