<?php

return [
    'push' => [
        'new-order-title' => 'New Order #:increment_id',
        'new-order-body' => ':customer — :total',
        'guest-customer' => 'Guest Customer',
    ],

    'telegram' => [
        'new-order-title' => 'New Order #:increment_id',
        'customer' => 'Customer',
        'phone' => 'Phone',
        'total' => 'Grand Total',
        'payment-method' => 'Payment Method',
        'items' => 'Items (:count)',
        'more-items' => '+ :count more item(s)',
        'time' => 'Time',
        'view-order' => 'View Order in Dashboard',
        'open-dashboard' => 'Open Dashboard',
        'test-title' => 'Telegram Order Alerts Active',
        'test-body' => 'Your Bonbon store is connected. You will receive instant alerts here whenever a new order is placed.',
    ],
];
