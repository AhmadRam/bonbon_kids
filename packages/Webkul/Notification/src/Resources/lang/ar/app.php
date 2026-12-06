<?php

return [
    'push' => [
        'new-order-title' => 'طلب جديد #:increment_id',
        'new-order-body' => ':customer — :total',
        'guest-customer' => 'عميل زائر',
    ],

    'telegram' => [
        'new-order-title' => 'طلب جديد #:increment_id',
        'customer' => 'العميل',
        'phone' => 'الهاتف',
        'total' => 'الإجمالي',
        'payment-method' => 'طريقة الدفع',
        'items' => 'المنتجات (:count)',
        'more-items' => '+ :count منتجات أخرى',
        'time' => 'التوقيت',
        'view-order' => 'عرض الطلب في لوحة التحكم',
        'open-dashboard' => 'فتح لوحة التحكم',
        'test-title' => 'تم تفعيل إشعارات الطلبات على التلغرام',
        'test-body' => 'تم ربط متجر Bonbon بنجاح. ستصلك رسالة فورية هنا فور وصول أي طلب جديد.',
    ],
];
