# Auditoría de la tienda oficial · Chef Margaro V6

Fuente: navegación pública de [theweb.chefmargaro.com](https://theweb.chefmargaro.com/). Se observaron los listados y las opciones que pudieron abrirse sin completar un pedido. Los datos de abajo son una referencia para implementar el rediseño; no sustituyen el catálogo ni la validación de producción.

## Catálogo y sedes

Caracas · La Florida, Caracas · Catia, Valencia, Maracay y Barquisimeto mostraron los mismos **30 productos con los mismos nombres y precios de lista**: 12 rutas de combo (9 de sushi y 3 de pollo crispy) y 18 extras. En **La Florida** el filtro de disponibilidad devolvió **30 Disponible / 0 No disponible**. No se verificó el mismo filtro en las otras sedes.

La disponibilidad a nivel de producto no garantiza la de sus variantes. Las cinco bebidas sin sabores de La Florida son un caso concreto. La V6 conserva el precio de Agua **Ref Desde 1.00**; no lo trata como un precio fijo.

| Ruta | Nombre en catálogo | Precio de lista | Configuración observada |
| --- | --- | --- | --- |
| `/combo/32` | Combo Recargado | Ref 35.00 | Chef: 3 pasos, 4 salsas y 1 bebida. Roll por roll: 9 pasos. |
| `/combo/12` | Súper Torta 50 Rolls | Ref 27.00 | Chef: 3 pasos, 4 salsas y 1 bebida. Roll por roll: 9 pasos. |
| `/combo/13` | Combo Mix 40 Rolls | Ref 28.00 | Chef: 3 pasos, 3 salsas y 1 bebida. Roll por roll: 8 pasos. |
| `/combo/14` | Combo Panas 40 Rolls | Ref 22.00 | Chef: 2 pasos, 3 salsas. Roll por roll: 7 pasos. |
| `/combo/15` | Combito 20 Rolls | Ref 11.00 | Armado manual: 4 pasos; el primer bloque no ofreció opciones verificables. |
| `/combo/16` | Pequeñin 10 Rolls | Ref 7.00 | Armado manual: 3 pasos; el primer bloque no ofreció opciones verificables. |
| `/combo/17` | Combo Full 50 Rolls | Ref 34.00 | Chef: 4 pasos, toppings para cinco grupos de 10 rolls, 4 salsas y 1 bebida. Roll por roll: 10 pasos. |
| `/combo/18` | Combo Pareja 20 Rolls | Ref 14.00 | Armado manual: 5 pasos; el primer bloque no ofreció opciones verificables. |
| `/combo/19` | Combo Individual 10 Rolls | Ref 8.00 | Armado manual: 4 pasos; el primer bloque no ofreció opciones verificables. |
| `/combo/20` | Combo Familiar | Ref 22.00 | 1 paso: elige 1 bebida. |
| `/combo/21` | Combo Dúo | Ref 12.00 | Directo, sin configurador observado. |
| `/combo/22` | Combo Personal | Ref 7.00 | Directo, sin configurador observado. |
| `/extra/45` | Ceviche | Ref 9.00 | Directo. |
| `/extra/44` | Jugos | Ref 2.00 | Pide un sabor; no mostró opciones en La Florida. |
| `/extra/43` | Refresco 1.5L | Ref 2.00 | Pide un sabor; no mostró opciones en La Florida. |
| `/extra/42` | Refresco 1L | Ref 1.50 | Pide un sabor; no mostró opciones en La Florida. |
| `/extra/41` | Té | Ref 2.00 | Pide un sabor; no mostró opciones en La Florida. |
| `/extra/40` | Agua | Ref Desde 1.00 | Pide un sabor; no mostró opciones en La Florida. |
| `/extra/39` | Ración de papas fritas | Ref 4.00 | Directo. |
| `/extra/27` | ESPECIAL DE POLLO | Ref 0.50 | Directo. |
| `/extra/26` | KETCHUP | Ref 0.50 | Directo. |
| `/extra/25` | Fuji | Ref 0.50 | Directo. |
| `/extra/24` | Anguila | Ref 0.50 | Directo. |
| `/extra/22` | Soya | Ref 0.50 | Directo. |
| `/extra/21` | Brownie | Ref 1.50 | Directo. |
| `/extra/17` | Wasabi y Jengibre | Ref 1.00 | 2 selecciones entre Wasabi y Jengibre; admite repetir una de las dos. |
| `/extra/15` | Ensalada de Cangrejo | Ref 6.00 | Directo. |
| `/extra/9` | WAKAME | Ref 2.00 | Directo. |
| `/extra/8` | Ensalada Dinamita | Ref 7.00 | Directo. |
| `/extra/7` | Ración de camarones | Ref 7.00 | Directo. |

## Reglas verificadas y límites

- **Modo chef:** cuando la ficha ofreció ambos modos, primero se eligió el armado. Las salsas observadas fueron **SOYA**, **ANGUILA** y **FUJI**. En el Recargado pudo llenarse la cuota repitiendo SOYA. Las bebidas verificadas para Recargado, Súper Torta, Mix, Full y Familiar fueron: **COCA COLA 1.5 L**, **FRESCOLITA 1.5L**, **FANTA NARANJA 1.5L**, **FANTA UVA 1.5L**, **CHINOTTO 1,5L**, **PEPSI 1.5L**, **GOLDEN KOLITA 1.5L**, **7UP 1.5L**, **GOLDEN MANZANITA 1.5L**, **GOLDEN NARANJA 1.5L**, **GOLDEN PIÑA 1.5L** y **FANTA TORONJA 1.5 L**.
- **Combo Full:** recorrido chef completo: elección del armado → cinco elecciones de topping, una por grupo de diez rolls → cuatro salsas → una bebida. En cada grupo se ofrecieron **Topping crunch** y **Topping de ensalada dinamita**, sin recargo observado.
- **Roll por roll:** el primer bloque de Full, «TUS PRIMEROS 10 ROLLS», mostró **Textura**, **Rolls** y **Complemento** sin valores elegibles en las **cinco sedes**. Se observó el mismo formulario inicial en La Florida en las otras fichas manuales revisadas, incluido Recargado. La ayuda visible fue «Elige solo plátano, solo aguacate o solo proteína.» No se pudieron recorrer los pasos posteriores: sus títulos, dependencias, valores y reglas de precio no se verificaron. Los conteos de progreso del cuadro provienen de la interfaz; cualquier esquema visual posterior al bloqueo es orientativo.
- **Extras:** los cinco selectores de bebida mostraron «Elige un sabor» y «No hay sabores disponibles en este momento» en La Florida. No se extrapola esa ausencia a las otras sedes. Wasabi y Jengibre permitió repetir una opción hasta completar dos, sin cambio de precio observado.

En V6, las elecciones verificadas generan un resumen guardado en el carrito local. Los pasos con datos faltantes muestran el bloqueo y un enlace a la ficha oficial. No se rellenan listas con valores del menú impreso ni se interpreta el bloqueo como un agotado de todo el producto.

## Checkout y paso a producción

El checkout público pidió nombre, correo, teléfono/WhatsApp y cédula, seguidos del tipo de entrega. Por **retiro** se llegó a Datos del pago, donde se observaron **Efectivo**, **Transferencia bancaria** y **Pago móvil**. En la prueba previa de **delivery**, el mapa quedó esperando ubicación; no se verificaron zonas, tarifas ni tiempos reales. No se enviaron pedidos ni se realizó ningún cobro.

Para publicar, el rediseño debe usar los servicios de la tienda y conservar estas responsabilidades en el servidor:

1. **Catálogo y armado por sede.** Obtener precio y stock vigentes, grupos requeridos, opciones y recargos. Resolver selectores dependientes según la sede, el producto y las selecciones previas; distinguir una lista vacía real de una carga pendiente o fallida.
2. **Estado de compra.** Revalidar carrito y pedidos repetidos con el catálogo activo. Volver a cotizar tras cambiar de sede, dirección o método de entrega. Los servicios reales deben devolver radio de cobertura, tarifa, total, horarios y cupos para retiro o delivery programado.
3. **Pago, pedido y seguimiento.** Cargar métodos y datos de pago válidos para la sede, verificar el importe y crear el pedido en el servidor. Conectar el identificador, comprobantes, historial y estados de seguimiento a los servicios oficiales. El checkout, la programación, las tarifas y los estados de V6 son de demostración.

La interfaz pública permitió contrastar estos recorridos; el código, los servicios internos y las reglas no expuestas quedan fuera de esta auditoría.
