<?php

return [
    'catalogue_url' => env(
        'XETUX_CATALOGUE_URL',
        'http://chefmargaroprueba.xetux.net/posadmin-xs/api/WebCatalogue'
    ),
    'api_key' => env('XETUX_API_KEY'),
    'combo_family_ids' => [1, 7, 8, 9],

    // Productos incluidos en combos (sin costo): salsas gratuitas vs extras de salsa de pago (family 25).
    'included_sauce_family_ids' => [24],
    // Bebidas elegibles como incluidas en combos (aguas, té, jugos, refrescos).
    'included_drink_family_ids' => [2, 4, 5, 30, 2033],
    // Acompañantes que pueden ir incluidos (raciones, guarniciones). La 13 también trae toppings; esos se filtran al listar.
    'included_extra_family_ids' => [10, 13, 18, 33],

    // Wasabi y Jengibre: 1 euro, y el cliente reparte 2 piezas.
    'wasabi_ginger_pieces' => 2,
    'wasabi_ginger_options' => [
        ['id' => 133, 'name' => 'WASABI', 'sku' => 'XPRO2610000173', 'family_id' => 1033],
        ['id' => 134, 'name' => 'JENGIBRE', 'sku' => 'XPRO2610000175', 'family_id' => 1033],
    ],

    // Un extra por familia: el cliente elige el sabor (producto) al agregarlo.
    // El extra de Refresco 1L se creó con la familia 31. En el catálogo actual es 2033.
    'drink_family_aliases' => [
        31 => 2033,
    ],
    // COCA-COLA 1L sigue en la familia 30, con la descripción del 1.5L. El nombre lo identifica.
    'one_liter_products_in_family' => [
        30 => 2033,
    ],
    'drink_extra_families' => [
        2 => ['title' => 'Agua', 'description' => 'Elige el agua.'],
        4 => ['title' => 'Té', 'description' => 'Elige el té.'],
        2033 => ['title' => 'Refresco 1L', 'description' => 'Elige el refresco de 1 litro.'],
        30 => ['title' => 'Refresco 1.5L', 'description' => 'Elige el refresco de 1.5 litros.'],
        5 => ['title' => 'Jugos', 'description' => 'Elige el jugo.'],
    ],

    'send_url' => env(
        'XETUX_SEND_URL',
        'https://chefmargaroprueba.xetux.net.xetux.online/xspos/api/XPosXPedidos/Send'
    ),

    'key_xpedidos' => env('XETUX_API_KEY', '096fc2e4-66df-4d71-9b5a-5d3290d75d6d'),
    'key_xpos' => env('XETUX_KEY_XPOS', '0x06C902AA18266716BDF02E8541BCB9AC'),
    'xpos_order_number' => env('XETUX_XPOS_ORDER_NUMBER', '1'),

    'system_type_id' => 1,
    'payform_id' => 1,

    // La web muestra priceNet + IVA a 2 decimales. A Xetux se envía priceNet, sin IVA.
    'tax_rate' => 0.0,
    'catalog_price_tax_rate' => 0.16,

    /*
     * El catálogo ecommerce y el POS no comparten el mismo id.
     * El id 51 del gateway es COMBO MIX (XPROM2509000008), pero en el POS
     * el itemId 51 es VASOS CON HIELO (XPROD200041). El id 44 es COMBO PANAS
     * (XPROM2509000002) en el gateway y RACION DE CAMARON (XPROD200034) en el POS.
     * Al enviar el pedido hay que usar el itemId del POS.
     */
    'pos_item_id_by_sku' => [
        'XPROM2509000008' => 76,
        'XPROM2509000002' => 67,
    ],
    'pos_item_id_by_gateway_id' => [
        51 => 76,
        44 => 67,
    ],
];
