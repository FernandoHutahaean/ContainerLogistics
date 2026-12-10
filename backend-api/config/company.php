<?php

return [
    'name' => env('COMPANY_NAME', 'CV Putra Jaya Logistik'),
    'address' => env('COMPANY_ADDRESS'),
    'phone' => env('COMPANY_PHONE'),
    'email' => env('COMPANY_EMAIL'),
    'timezone' => env('BUSINESS_TIMEZONE', 'Asia/Jakarta'),
    'currency' => 'IDR',
    'assignment_buffer_minutes' => (int) env('ASSIGNMENT_BUFFER_MINUTES', 60),
];
