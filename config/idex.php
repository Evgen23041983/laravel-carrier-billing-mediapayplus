<?php

return [

    'base_url'         => env('IDEX_BASE_URL', 'https://idex.smsksa.co'),
    'callback_user'    => env('IDEX_CALLBACK_USER', ''),
    'callback_password' => env('IDEX_CALLBACK_PASSWORD', ''),

    /*
    |--------------------------------------------------------------------------
    | Channel ID → short code (for callback lookup)
    |--------------------------------------------------------------------------
    */
    'channel_to_sc' => [
        '200001' => '602002',
        '200002' => '300346',
    ],

];