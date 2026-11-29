# Prueba Técnica Magento 2

Aquí dejo la evidencia visual y los archivos entregados, los pasos para instalar y probar la solución, las decisiones y supuestos que tomé durante el desarrollo, y las respuestas de las secciones teórica y de administración.

## Resultados y estructura de la entrega

Archivos creados en el repositorio para el módulo y el tema:

```text
app/
├── code/Vendor/HelloWorld/
│   ├── Block/Product/View/Description.php
│   ├── Controller/Index/Index.php
│   ├── etc/
│   │   ├── frontend/di.xml
│   │   ├── frontend/routes.xml
│   │   └── module.xml
│   └── registration.php
└── design/frontend/Vendor/customtheme/
    ├── Magento_Theme/layout/default.xml
    ├── web/
    │   ├── css/source/_extend.less
    │   └── images/logo.png
    ├── registration.php
    └── theme.xml
```

Controlador en `/helloworld/index/index`:

![Controlador HelloWorld](docs/helloworld.png)

Ficha de producto con el tema `Vendor/customtheme` (logo nuevo y título en rojo) y el override de descripción en la pestaña Details:

![Ficha de producto con tema custom y override](docs/pdp-customtheme-override.png)

Atributo `Fabricante` visible en la pestaña More Information:

![Atributo Fabricante en More Information](docs/pdp-fabricante.png)

## Instalación, decisiones técnicas y supuestos

Con los archivos de `app/code/Vendor/HelloWorld` y `app/design/frontend/Vendor/customtheme` copiados en una instancia de Magento 2, habilito el módulo y actualizo con `bin/magento module:enable Vendor_HelloWorld`, `bin/magento setup:upgrade` y `bin/magento cache:clean`. Después asigno **Vendor Custom Theme** en **Content > Design > Configuration** (al final del documento está el detalle completo de registro). Para validar los cambios basta con entrar a `/helloworld/index/index` y luego abrir cualquier ficha de producto para revisar el logo en el header, el título en rojo y la línea extra al final de la descripción.

Sobre la implementación tomé estas decisiones y supuestos:
* Para `/helloworld/index/index` implementé `HttpGetActionInterface` con `RawFactory` (`text/plain; charset=UTF-8`), ya que solo había que devolver un texto en pantalla y no valía la pena heredar del `Action` clásico ni cargar un layout XML.
* En el punto 2 hice el override de `Magento\Catalog\Block\Product\View\Description` con `<preference>` en `etc/frontend/di.xml` y `<sequence>` hacia `Magento_Catalog` porque el enunciado pide explícitamente sobrescribir esa clase. Dentro de `toHtml()` valido `$this->getNameInLayout() === 'product.info.description'` y `trim($html) !== ''`, porque en `catalog_product_view.xml` Magento usa ese mismo bloque para pintar el SKU y la descripción corta. También dejé el texto literal `Descripción modificada por Vendor_Module` tal cual viene en la guía aunque el módulo se llame `Vendor_HelloWorld`.
* En el punto 3 el enunciado menciona crear el tema `customtheme` "en este nuevo módulo", pero como Magento registra los temas de frontend en `app/design/frontend/` (`ComponentRegistrar::THEME`), lo ubiqué en `app/design/frontend/Vendor/customtheme` heredando de `Magento/luma`.
* El logo nuevo está en `web/images/logo.png` y queda configurado en `Magento_Theme/layout/default.xml` con `logo_file` (`images/logo.png`, `60x60`), asumiendo que la tienda no tiene otro logo subido manualmente desde el Admin en **Content > Design > Configuration > Header**. Para poner el título del producto en rojo usé `web/css/source/_extend.less` apuntando a `.catalog-product-view .page-title-wrapper.product .page-title`.

## Preguntas Teóricas

### 1. ¿Qué diferencia hay entre bloques, layouts y templates en Magento?
El layout es el XML (como `default.xml` o `catalog_product_view.xml`) donde se define la estructura de la página: qué contenedores y bloques se cargan, en qué orden van y qué template usa cada uno. El block (`.php`) es la clase que prepara los datos para la vista y maneja el caché de ese bloque, aunque hoy en Magento 2 prefiero usar el bloque base `Magento\Framework\View\Element\Template` e inyectarle un `ViewModel` desde el XML para no recargar bloques. El template (`.phtml`) recibe esos datos y arma el HTML escapando las salidas con `$escaper`.

### 2. ¿Qué es Dependency Injection (DI) y en qué archivo se suele configurar?
Consiste en pasarle a una clase sus dependencias por el constructor en vez de hacer `new` adentro o llamar al `ObjectManager` a mano. En Magento se configura en `etc/di.xml` (global o por área, por ejemplo `etc/frontend/di.xml` o `etc/adminhtml/di.xml`), que es donde declaro las `preference`, los nodos `type` (con sus hijos `<arguments>` y `<plugin>`) y los `virtualType`, además de apoyarse en `Factory` y `Proxy` generados en `generated/code/`.

### 3. Diferencia entre `preference`, `plugin` y `observer` (y cuándo usar cada uno)
Una `preference` reemplaza una clase por otra o vincula una interfaz con su implementación en `di.xml`. La uso para mis propias interfaces, pero en clases del core trato de evitarla porque si dos módulos declaran `preference` sobre la misma clase chocan y solo queda activa una.

Un `plugin` intercepta métodos públicos con `before`, `after` o `around` sin reemplazar la clase original. Es lo que uso por defecto cuando necesito cambiar entradas o salidas de un método de otro módulo, tratando de usar `before` o `after` en lugar de `around` para no meter sobrecarga ni arriesgarme a cortar la ejecución si no se llama a `$proceed()`.

Un `observer` escucha un evento que Magento dispara con `Event\ManagerInterface::dispatch` y se registra en `events.xml`. Lo uso cuando ya existe un evento justo en el punto que necesito (por ejemplo después de guardar un cliente o hacer login) y solo quiero correr lógica adicional sin modificar lo que devuelve el método original.

### 4. ¿Qué es un patch (Data/Schema Patch) y para qué se utiliza?
Desde Magento 2.3 reemplazaron a los antiguos `InstallData` y `UpgradeData` (junto con `db_schema.xml` para las tablas). Son clases en `Setup/Patch/Data/` o `Setup/Patch/Schema/` que se ejecutan al correr `bin/magento setup:upgrade` y quedan guardadas en la tabla `patch_list` para que Magento las corra una sola vez.

Los Data Patches los uso para crear o actualizar atributos de producto/cliente, bloques CMS o configuraciones iniciales del módulo; los Schema Patches quedan solo para ajustes de base de datos que `db_schema.xml` no cubre.

### 5. ¿Qué es el cache en Magento y cómo se limpia desde consola?
Es la capa donde Magento guarda configuración XML unificada, layouts, bloques HTML, traducciones y páginas completas (Full Page Cache) para no armar todo desde cero en cada petición.

Por consola uso `bin/magento cache:clean` (`c:c`), que borra únicamente lo que Magento tiene marcado con sus tags de caché (o un tipo puntual como `bin/magento cache:clean layout full_page`), y `bin/magento cache:flush` (`c:f`), que vacía todo el motor de caché; con este último tengo cuidado en servidores donde Redis comparte base de datos con las sesiones para no sacar a los usuarios logueados.

### 6. ¿Qué son los scopes de configuración (`global`, `website`, `store view`)?
Son los tres niveles jerárquicos de configuración en **Stores > Configuration** (consultados en código con `ScopeConfigInterface::getValue()`), donde el nivel más bajo sobrescribe al de arriba: `Global` -> `Website` -> `Store View`.

En `Global` defino el valor por defecto para toda la instalación; en `Website` separo reglas de negocio cuando hay sitios distintos (precios, métodos de pago, envíos o clientes; el catálogo raíz va en el nivel `Store` / Store Group); y en `Store View` cambio la parte visual o de idioma, como textos traducidos, tema asignado o moneda mostrada.

### 7. Explica cómo funciona el sistema de eventos en Magento y da un ejemplo de uso
Se basa en el patrón Observer: en algún punto del flujo una clase lanza `dispatch('nombre_evento', ['datos' => $objeto])` mediante `Event\ManagerInterface`, y cualquier módulo interesado registra un `<observer>` en su `etc/events.xml` (o por área, teniendo en cuenta que el checkout usa `webapi_rest`) apuntando a una clase que implemente `ObserverInterface` y su método `execute()`.

Por ejemplo, cuando necesito enviar un pedido nuevo a un sistema externo o ERP, escucho `sales_order_place_after` (o `sales_order_save_commit_after` validando que sea nuevo) para dejar el pedido en una cola o tabla pendiente de envío por cron, en vez de hacer la llamada HTTP directo durante el pago y frenar el checkout si el servicio externo tarda en responder.

---

## Configuración en el Administrador

### 1. ¿En qué ruta del Administrador se pueden configurar las URLs amigables (SEO) de productos y categorías?
En **Stores > Settings > Configuration > Catalog > Catalog > Search Engine Optimization**, donde se cambian los sufijos de producto y categoría (por ejemplo `.html`), si se incluye la categoría en la ruta del producto, las redirecciones automáticas al cambiar la URL y las etiquetas canónicas. Además, en **Stores > Settings > Configuration > General > Web > Search Engine Optimization** se activa `Use Web Server Rewrites` para quitar `index.php`, y el `URL Key` particular de cada producto o categoría se edita dentro de su propia ficha en la pestaña **Search Engine Optimization**.

### 2. Crea un atributo de producto tipo texto llamado "Fabricante" y haz que se muestre en la ficha de producto. Explica los pasos.
1. Entrar a **Stores > Attributes > Product** y pulsar **Add New Attribute**.
2. En Properties poner `Fabricante` en **Default Label**, dejar **Catalog Input Type for Store Owner** como `Text Field`, y en Advanced Attribute Properties poner `fabricante` como **Attribute Code**.
3. En **Storefront Properties** activar **Visible on Catalog Pages on Storefront** en **Yes** y guardar.
4. Ir a **Stores > Attributes > Attribute Set**, abrir el set que use el producto (por ejemplo **Default**), arrastrar `fabricante` a la columna de atributos asignados (en **Product Details**) y guardar.
5. Abrir un producto en **Catalog > Products**, escribir un valor en el campo **Fabricante** y guardar.
6. Limpiar caché (`bin/magento cache:clean` o desde **System > Cache Management**) y comprobar en la tienda que aparezca en el tab **More Information** del producto.

### 3. ¿Cómo se crea una regla de precio en carrito desde el administrador y qué opciones principales permite configurar?
Se crea en **Marketing > Promotions > Cart Price Rules** dando clic en **Add New Rule**. Ahí se configuran principalmente:
* Los datos generales en **Rule Information**: nombre, si está activa, en qué websites y grupos de clientes aplica, fechas de vigencia, prioridad y si se activa sola o con código de cupón (incluyendo límite de usos por cupón y por cliente).
* Las condiciones en **Conditions**: reglas sobre el carrito (subtotal, cantidad de artículos, método de envío/pago, región) o sobre atributos de los productos del carrito.
* El descuento en **Actions**: si aplica un porcentaje, un descuento fijo por producto, un monto fijo a todo el carrito o promoción tipo Buy X get Y free, además de envío gratis, si frena reglas siguientes (`Discard subsequent rules`) y a qué ítems del carrito afecta.
* En **Labels** se define el texto del descuento para el cliente por tienda.

### 4. ¿Dónde configurarías el correo de contacto general de la tienda?
En **Stores > Settings > Configuration > General > Store Email Addresses > General Contact** se configuran el nombre y correo remitente del contacto general (`Sender Name` y `Sender Email`). Si también hay que cambiar el correo al que llegan los mensajes del formulario de contacto de la web, se hace en **Stores > Settings > Configuration > General > Contacts > Email Options** (`Send Emails To`).

---

## Registro y habilitación del módulo y el tema

### ¿Qué pasos seguirías para registrar y habilitar el módulo y el tema una vez creados?

**Módulo (`Vendor_HelloWorld`):**
1. Crear `app/code/Vendor/HelloWorld/registration.php` (con `ComponentRegistrar::MODULE`) y `app/code/Vendor/HelloWorld/etc/module.xml`.
2. Correr desde consola:
   ```bash
   bin/magento module:enable Vendor_HelloWorld
   bin/magento setup:upgrade
   bin/magento cache:clean
   ```
   Con eso Magento activa `'Vendor_HelloWorld' => 1` en `app/etc/config.php` y registra el módulo. Si el entorno está en modo producción, también corro `bin/magento setup:di:compile` y `bin/magento setup:static-content:deploy`.

**Tema (`Vendor/customtheme`):**
1. Crear `app/design/frontend/Vendor/customtheme/registration.php` (`ComponentRegistrar::THEME`, `'frontend/Vendor/customtheme'`) y `app/design/frontend/Vendor/customtheme/theme.xml` indicando `<parent>Magento/luma</parent>`.
2. Ejecutar `bin/magento setup:upgrade` para que Magento registre el tema en la tabla `theme`.
3. En el Admin ir a **Content > Design > Configuration**, editar la tienda, seleccionar **Vendor Custom Theme** y guardar.
4. En modo `developer`, limpiar preprocesados y caché para ver los cambios de LESS y layout:
   ```bash
   rm -rf var/view_preprocessed/* pub/static/frontend/*
   bin/magento cache:clean
   ```
   (Si la tienda está en modo producción, primero se limpian los estáticos previos, luego se compilan con `bin/magento setup:static-content:deploy` y al final se corre `bin/magento cache:clean`).
