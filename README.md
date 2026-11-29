# Prueba Técnica Magento 2 — Respuestas

Este README reúne las respuestas de la prueba técnica de Magento 2: las siete preguntas teóricas iniciales, la configuración en el Administrador y, al final, los pasos para registrar y habilitar el módulo y el tema creados en el repositorio.

## Preguntas Teóricas

### 1. ¿Qué diferencia hay entre bloques, layouts y templates en Magento?
* El **layout** es el XML por *layout handle* (por ejemplo `default.xml` o `catalog_product_view.xml`) que arma la estructura de la página: define contenedores, bloques, su orden y el template que usa cada uno.
* El **block** (`.php`) prepara los datos de vista y participa en el caché de bloque (clave/TTL con `getCacheKeyInfo()` / `getCacheLifetime()` y tags de invalidación con `IdentityInterface`), aunque en Magento 2 moderno conviene usar el bloque genérico `Magento\Framework\View\Element\Template` e inyectarle un `ViewModel` (`ArgumentInterface`) desde el XML (por ejemplo con argumento `view_model`, leído como `$block->getViewModel()`).
* El **template** (`.phtml`) solo renderiza el HTML final consumiendo esos datos y escapando salidas con `$escaper`.

### 2. ¿Qué es Dependency Injection (DI) y en qué archivo se suele configurar?
Es el patrón con el que el `ObjectManager` resuelve e inyecta las dependencias de una clase por constructor en lugar de instanciarlas adentro con `new` o llamar `ObjectManager::getInstance()`.

* Se configura en `etc/di.xml` global o por área (`etc/frontend/di.xml`, `etc/adminhtml/di.xml`) usando nodos raíz como `preference`, `type` (donde también se declaran los `<plugin>`) y `virtualType`.
* Al correr `bin/magento setup:di:compile`, Magento genera en `generated/code/` los interceptors, factories (para crear múltiples instancias nuevas bajo demanda) y proxies (para carga perezosa de dependencias pesadas), además de los metadatos en `generated/metadata/`.

### 3. Diferencia entre `preference`, `plugin` y `observer` (y cuándo usar cada uno)
* Una **`preference`** reemplaza una clase o vincula una interfaz a su implementación concreta en `di.xml`. Sirve bien para interfaces propias, pero sobre clases del core hay que evitarla porque si dos módulos declaran `preference` sobre la misma clase, colisionan y gana solo uno según el orden de carga.
* Un **`plugin`** (interceptor) envuelve métodos `public` (siempre que ni la clase ni el método sean `final`, ni sea `static` o `__construct`) con `before`, `after` o `around` sin tocar la clase original. Es la opción por defecto para extender comportamiento entre módulos, procurando evitar `around` cuando basta `before`/`after` porque añade overhead y omitir `$proceed()` corta la cadena de ejecución.
* Un **`observer`** reacciona a un evento explícito configurado en `events.xml`. Se usa cuando ya existe un evento en ese punto del flujo y solo necesitas ejecutar lógica adicional o ajustar los objetos que llegan en el evento sin cambiar la firma del método origen.

### 4. ¿Qué es un patch (Data/Schema Patch) y para qué se utiliza?
Desde Magento 2.3 el esquema declarativo (`db_schema.xml`) reemplazó a `InstallSchema`/`UpgradeSchema`, y los patches reemplazaron a `InstallData`/`UpgradeData` (y migraciones de esquema que `db_schema.xml` no cubre). Son clases PHP de ejecución única que implementan `apply()`, `getDependencies()` y `getAliases()`, corren con `bin/magento setup:upgrade` y quedan registradas en la tabla `patch_list`. No son idempotentes por defecto (por eso existe `patch_list`), y solo los Data Patches pueden implementar `PatchRevertableInterface` para revertirse en `module:uninstall`; los Schema Patches no son revertibles.

Los **Data Patches** (`DataPatchInterface`, en `Setup/Patch/Data/`) se usan para crear o migrar datos como atributos de producto/cliente, páginas CMS o configuración inicial; los **Schema Patches** (`SchemaPatchInterface`, en `Setup/Patch/Schema/`) quedan para transformaciones estructurales puntuales fuera de `db_schema.xml`.

### 5. ¿Qué es el cache en Magento y cómo se limpia desde consola?
Es el almacenamiento intermedio de XML compilado, layouts, bloques HTML, traducciones y Full Page Cache (FPC) para no reconstruir todo en cada request.

* Desde consola se usa `bin/magento cache:clean` (`c:c`), que borra únicamente las entradas asociadas a tags de Magento y permite limpiar tipos puntuales (`bin/magento cache:clean layout full_page`), o `bin/magento cache:flush` (`c:f`), que vacía por completo el backend de caché.
* Con `cache:flush` hay que tener cuidado en producción si Redis comparte base de datos entre caché y sesiones, porque cierra las sesiones activas de los usuarios; según el cambio desplegado, también puede hacer falta purgar Varnish o limpiar `generated/`.

### 6. ¿Qué son los scopes de configuración (`global`, `website`, `store view`)?
Son los niveles jerárquicos de configuración en `Stores > Configuration`, consultados en código con `ScopeConfigInterface::getValue()`, donde el nivel inferior sobrescribe al superior en la cadena `Global/Default` > `Website` > `Store View`.

* `Global` aplica a toda la instancia; `Website` separa unidades comerciales independientes (precios, pagos, envíos y base de clientes); y `Store View` define idioma, traducciones, tema y moneda visual (internamente identificado como `ScopeInterface::SCOPE_STORE` / `'stores'`).
* El nivel `Store` (*Store Group*) pertenece a la jerarquía estructural de `Stores > All Stores` para agrupar Store Views bajo una misma *Root Category*, no a los scopes de `Stores > Configuration`.

### 7. Explica cómo funciona el sistema de eventos en Magento y da un ejemplo de uso
Sigue el patrón Observer: un módulo dispara el evento con `Event\ManagerInterface::dispatch('nombre_evento', ['clave' => $data])`, los módulos suscriptos declaran su `<observer>` en `etc/events.xml` (o por área) y la clase implementa `ObserverInterface` ejecutando `execute(Observer $observer)`.

Por ejemplo, para sincronizar pedidos con un ERP conviene escuchar `sales_order_save_commit_after` (ya confirmado el `COMMIT` SQL, o publicar un mensaje en RabbitMQ / tabla outbox para cron tras ese commit) en vez de hacer llamadas HTTP síncronas dentro de `sales_order_place_after`, porque una petición síncrona bloquea el checkout si el ERP falla y `sales_order_place_after` corre antes de que cierre la transacción en base de datos.

---

## Configuración en el Administrador

### 1. ¿En qué ruta del Administrador se pueden configurar las URLs amigables (SEO) de productos y categorías?
* La configuración global del catálogo está en **Stores > Settings > Configuration > Catalog > Catalog > Search Engine Optimization**, donde se ajustan `Product URL Suffix`, `Category URL Suffix`, `Use Categories Path for Product URLs`, `Create Permanent Redirect for URLs if URL Key Changed`, `Generate "category/product" URL Rewrites` y los meta tags canónicos de categorías y productos.
* Para quitar `index.php` de las URLs del storefront se habilita `Use Web Server Rewrites` en **Stores > Settings > Configuration > General > Web > Search Engine Optimization**, y el `URL Key` individual de cada ficha se edita en la pestaña **Search Engine Optimization** dentro de **Catalog > Products** o **Catalog > Categories**.

### 2. Crea un atributo de producto tipo texto llamado "Fabricante" y haz que se muestre en la ficha de producto. Explica los pasos.
1. Ir a **Stores > Attributes > Product** y hacer clic en **Add New Attribute**.
2. En **Attribute Properties** (*Properties*): configurar **Default Label** como `Fabricante` y **Catalog Input Type for Store Owner** como `Text Field`; en **Advanced Attribute Properties**, definir **Attribute Code** como `fabricante` (si se deja vacío, Magento lo autogenera a partir del *Default Label*).
3. En **Storefront Properties**: cambiar **Visible on Catalog Pages on Storefront** a **Yes** y guardar el atributo.
4. Ir a **Stores > Attributes > Attribute Set**, abrir el set **Default** (o el set asignado al producto), arrastrar `fabricante` desde **Unassigned Attributes** al grupo **Product Details** y guardar.
5. Ir a **Catalog > Products**, editar el producto, diligenciar el campo **Fabricante** y guardar.
6. Limpiar caché (**System > Cache Management** o `bin/magento cache:clean`) y verificar en el storefront que el valor aparezca en la pestaña **More Information** de la ficha de producto.

### 3. ¿Cómo se crea una regla de precio en carrito desde el administrador y qué opciones principales permite configurar?
Se crea en **Marketing > Promotions > Cart Price Rules** pulsando **Add New Rule**. El formulario se divide en cinco bloques principales:
* **Rule Information:** `Rule Name`, `Description`, `Active`, `Websites`, `Customer Groups`, `Coupon` (`No Coupon` o `Specific Coupon` con `Coupon Code`, `Uses per Coupon` y `Uses per Customer`), rango de fechas `From`/`To` y `Priority`.
* **Conditions:** Árbol de condiciones sobre atributos del carrito (subtotal, cantidad, método de pago/envío, dirección) o ítems para decidir cuándo se activa la regla.
* **Actions:** Tipo de descuento en `Apply` (porcentaje por producto, monto fijo por producto, monto fijo sobre todo el carrito o *Buy X get Y free*), `Discount Amount`, `Maximum Qty Discount is Applied To`, `Discount Qty Step (Buy X)`, `Apply to Shipping Amount`, `Discard subsequent rules`, reglas de envío gratis y filtro de ítems elegibles del carrito.
* **Labels:** Texto del descuento mostrado en el frontend por defecto y por Store View.
* **Manage Coupon Codes:** Generación masiva de códigos cuando se activa `Use Auto Generation` en el cupón.

### 4. ¿Dónde configurarías el correo de contacto general de la tienda?
* La identidad de correo **General Contact** (`Sender Name` y `Sender Email`) se configura en **Stores > Settings > Configuration > General > Store Email Addresses > General Contact**.
* Si además necesitas definir qué buzón recibe los mensajes enviados desde el formulario de contacto del storefront, eso se ajusta en **Stores > Settings > Configuration > General > Contacts > Email Options** (`Send Emails To` y `Email Sender`).

---

## Registro y habilitación del módulo y el tema

### ¿Qué pasos seguirías para registrar y habilitar el módulo y el tema una vez creados?

**Módulo (`Vendor_HelloWorld`):**
1. Se registra con `app/code/Vendor/HelloWorld/registration.php` (`ComponentRegistrar::MODULE`) y `app/code/Vendor/HelloWorld/etc/module.xml`.
2. Para habilitarlo y aplicarlo desde consola:
   ```bash
   bin/magento module:enable Vendor_HelloWorld
   bin/magento setup:upgrade
   bin/magento cache:clean
   ```
   `module:enable` registra `'Vendor_HelloWorld' => 1` en `app/etc/config.php`, y `setup:upgrade` valida dependencias del módulo y aplica su esquema declarativo o patches en caso de existir. En modo producción se ejecuta además `bin/magento setup:di:compile` y `bin/magento setup:static-content:deploy` si el módulo aporta estáticos.

**Tema (`Vendor/customtheme`):**
1. Se registra con `app/design/frontend/Vendor/customtheme/registration.php` (`ComponentRegistrar::THEME`, `'frontend/Vendor/customtheme'`) y `app/design/frontend/Vendor/customtheme/theme.xml` (`<title>Vendor Custom Theme</title>` y `<parent>Magento/luma</parent>`).
2. Al ejecutar `bin/magento setup:upgrade`, Magento lo da de alta en la tabla `theme`.
3. Para asignarlo a la tienda: entrar en el Administrador a **Content > Design > Configuration**, editar el scope correspondiente, seleccionar **Vendor Custom Theme** en *Applied Theme* y guardar.
4. En modo developer, limpiar archivos preprocesados y caché; en modo producción, ejecutar `bin/magento setup:static-content:deploy` antes de limpiar caché:
   ```bash
   rm -rf var/view_preprocessed/* pub/static/frontend/*
   bin/magento cache:clean
   ```
