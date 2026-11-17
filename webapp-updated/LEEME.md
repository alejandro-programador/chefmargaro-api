# Chef Margaro · Ecommerce V14

Abre `index.html` en un navegador para probar la versión editable. Conserva los archivos y la carpeta `assets/` juntos. El proyecto usa HTML, CSS y JavaScript, sin instalación ni compilación. El HTML autónomo que acompaña la entrega incluye los recursos incrustados y se puede abrir con doble clic.

## Archivos

| Archivo | Función |
| --- | --- |
| `index.html` | Estructura general, regiones de navegación y carga de los scripts |
| `brandboard.css` | Paleta, superficies, contraste, tipografías y medidas compartidas |
| `styles.css` | Diseño adaptable, tipografía, componentes y fondos de la marca |
| `marca.css` | Identidad visual de los flyers, portada, fondos y paleta |
| `chef.js` y `chef.css` | Recomendación del chef, foto original y seis ingredientes interactivos |
| `configurator.js` y `configurator.css` | Armadores por producto, validación y restauración de elecciones |
| `checkout.js` y `checkout.css` | Checkout de tres pasos, mapa, programación y opciones de pago de prueba |
| `tracking.js` y `tracking.css` | Seguimiento simulado para delivery o retiro |
| `compras.css` | Carrito fijo en móvil, filtro de rolls y sugerencias |
| `info-v5.css` | Presentación del contenido de marca y el formulario de contacto |
| `catalog.js` | Catálogo de muestra con 30 productos observados en las cinco sedes, precios, fotos y rutas de origen |
| `app.js` | Secciones del catálogo, navegación, búsqueda y filtros, selección de sede, acciones del carrito y estado local |
| `commerce.js` | Ficha, edición de artículos, carrito, confirmación e historial |
| `sections.js` | Sedes, Nosotros, Contacto, Ayuda y Políticas |
| `assets/` | Fotografías, logotipo, tipografías y patrones de sushi |
| `photos.js` y `photos.css` | Encuadre uniforme basado en los límites visibles de cada foto |
| `inicio.css` | Presentación de los planes, la franja de Margarito y la sección de Instagram |
| `AUDITORIA-WEB.md` | Inventario por producto, opciones verificadas, límites de la prueba e integración |

El fondo de las fotografías combina la base oscura `--product-studio`, el patrón oficial difuminado `assets/pattern-light.png` y el brochazo rojo `assets/product-brush.svg`. Las capas se aplican en `marca.css` a la ficha, las tarjetas y las miniaturas del carrito. Las fotos originales conservan su canal alfa.

El selector de inicio usa IDs del catálogo en `homePlans` dentro de `app.js`. La franja de Margarito abre la recomendación interactiva. Los tres Reels de `instagramReels` usan los reproductores oficiales incrustados, con las portadas de Instagram. La página carga sus marcos cerca del área visible. El reproductor requiere conexión y depende de la disponibilidad pública de cada publicación.

## Identidad del BrandBoard

La interfaz usa negro `#000000` para la base y blanco `#FFFFFF` para texto y contraste. Combina el rojo `#E30613` con el extremo oficial `#AC0000` en el degradado de portada y categorías. Las superficies y los bordes se derivan de negro y blanco. Los textos pequeños de énfasis usan una mezcla de rojo y blanco para conservar contraste sobre negro.

Los títulos usan LEMON MILK, la firma de portada usa Arkhip y el acento del Roll Mixto usa Nature Beauty cuando están instaladas. Poppins acompaña los controles y el texto de lectura, con Georgia como respaldo de Nature Beauty. El paquete usa referencias locales para las tipografías del manual. Para producción, añade los archivos web autorizados a las reglas `@font-face` de `brandboard.css`.

`photos.js` registra el rectángulo visible de cada recorte, medido con el canal alfa. `photos.css` fija los márgenes por superficie y ajusta la escala según el ancho y alto visibles. Si se sustituye una foto, actualiza también sus dimensiones y límites por ID de producto.

## Navegación

| Ruta | Vista |
| --- | --- |
| `#/` | Inicio |
| `#/recomendacion` | Roll mixto de camarón y cangrejo, con ingredientes interactivos |
| `#/menu` | Catálogo con categorías, búsqueda y ordenamiento |
| `#/menu/sin-topping`, `#/menu/con-toppings`, `#/menu/pollo`, `#/menu/extras` | Vistas filtradas por sección |
| `#/producto/combo/32` | Ejemplo de ficha. La ruta añade el identificador de origen de `catalog.js`, sin la barra inicial |
| `#/carrito` | Carrito y cantidades |
| `#/editar/0` | Ejemplo de edición del primer artículo del carrito |
| `#/pedido` | Datos del cliente, delivery o retiro, y datos del pago |
| `#/confirmacion` | Confirmación de la simulación |
| `#/pedidos` | Historial local |
| `#/seguimiento/CM-…` | Seguimiento de un pedido de prueba por su identificador local |
| `#/sedes`, `#/nosotros`, `#/contacto`, `#/ayuda`, `#/politicas` | Secciones informativas |

## Flujo de prueba

Para probar el armador, abre Combo Full, elige Recomendación del chef, selecciona un topping por grupo, cuatro salsas y una bebida. Puedes editar el artículo desde el carrito. Usa datos ficticios al pedir y prueba elegir entrega inmediata o programada, una zona de ejemplo o retiro y un método de pago. Confirma el pedido de prueba, abre su seguimiento y prueba avanzar de estado o repetirlo. El carrito y el historial usan almacenamiento local. Los datos de contacto, cédula, dirección y pago quedan fuera del historial.

La vista general agrupa el catálogo en 5 combos sin topping, 4 con toppings, 3 combos de pollo crispy y 18 extras. El Combo Recargado está en Con toppings porque incluye ensalada Dinamita. El orden se aplica dentro de cada sección. Al integrar el menú dinámico, define la pertenencia de cada producto junto con su ficha en el servicio de catálogo.

## Integración en la tienda oficial

- Aplica las vistas al código de la tienda actual y carga el catálogo, la disponibilidad y las opciones de cada producto por sede desde los servicios existentes. Usa los identificadores reales para conservar vínculos, variantes y configuraciones, incluidos los productos con precios «Desde».
- Obtén del servidor los precios y monedas vigentes, la cobertura y las tarifas de delivery, las opciones de retiro, los impuestos aplicables y el total final. Valida la selección y el total al confirmar el pedido.
- Conecta la identificación y sesión, el carrito, los métodos de pago, la creación del pedido y su historial y estado con la infraestructura existente. El número de pedido y la confirmación deben proceder del servidor. La vista de prueba no envía pedidos ni realiza cobros.
- Conecta los contenidos, enlaces y condiciones de compra y privacidad que Chef Margaro utiliza en su tienda. La página de políticas incluida orienta a los canales oficiales.

Conserva el HTML autónomo como referencia visual de esta revisión. Edita la copia separada para adaptar los componentes al proyecto de producción.

La recomendación usa el PNG original sin recorte adicional. En `chef.js`, `x` e `y` son porcentajes de ese lienzo cuadrado. Conserva la proporción al integrar la foto y actualiza las coordenadas si cambia el encuadre. Llama a `ChefRoll.init(contenedor)` después de montar la sección. El mismo contenido se puede integrar en la portada y en su página propia.

Consulta [AUDITORIA-WEB.md](AUDITORIA-WEB.md) para revisar el inventario completo y los estados oficiales observados. Para habilitar el armado manual hace falta cargar las listas y dependencias del configurador existente. Los horarios, el envío, los pagos y el seguimiento contenidos en esta versión son demostrativos.
