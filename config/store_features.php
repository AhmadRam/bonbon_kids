<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Under 1 Dinar Category & Cart Upsell
    |--------------------------------------------------------------------------
    */
    'under_one_dinar' => [
        'slug' => 'under-1-dinar',
        'hide_from_storefront' => false,
        'enforce_min_cart_to_buy' => false,
        'show_popup_on_browse' => false,
        'show_temu_checkout_offer' => true,
        'min_cart_subtotal' => 10.0,
        'max_upsell_items' => 12,
    ],

    /*
    |--------------------------------------------------------------------------
    | Build Your Bundle (Mix & Match)
    |--------------------------------------------------------------------------
    */
    'build_bundle' => [
        'enabled' => true,
        'tiers' => [
            1 => ['discount_percent' => 0, 'popular' => false],
            2 => ['discount_percent' => 5, 'popular' => false],
            3 => ['discount_percent' => 10, 'popular' => false],
            4 => ['discount_percent' => 15, 'popular' => true],
            5 => ['discount_percent' => 20, 'popular' => false],
        ],
    ],
];
