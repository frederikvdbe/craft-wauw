<?php

return [
    'login' => ['template' => '_pages/login'],
    'register' => ['template' => '_pages/register'],
    'welcome' => ['template' => '_pages/welcome'],
    'forgot-password' => ['template' => '_pages/forgotPassword'],
    'set-password' => ['template' => '_pages/setPassword'],
    'verify-email' => ['template' => '_pages/verifyEmail'],

    'member-zone' => ['template' => '_pages/overview'],
    'member-zone/my-details' => ['template' => '_pages/myDetails'],
    'member-zone/invoicing' => ['template' => '_pages/invoicing'],
    'member-zone/shipping-address' => ['template' => '_pages/shippingAddress'],
    'member-zone/order-history' => ['template' => '_pages/orderHistory'],
    'member-zone/vip-preview' => ['template' => '_pages/vipPreview'],
    'member-zone/favourites' => ['template' => '_pages/favourites'],
    'member-zone/security' => ['template' => '_pages/security'],
    'member-zone/reservation/<reference:[\w\-]+>' => ['template' => '_pages/reservation'],

    'checkout' => ['template' => '_pages/checkout'],
    'checkout/thank-you' => ['template' => '_pages/thankYou'],
];
