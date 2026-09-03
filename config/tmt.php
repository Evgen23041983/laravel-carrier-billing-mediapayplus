<?php

return [
    'api_key' => env('TMT_API_KEY', 'd13fb08a261c7c'),
    'api_secret' => env('TMT_API_SECRET', 'ab29d5e63b0b03'),
    'api_urls' => [
        env('TMT_API_URL', 'https://api.tmtvelocity.com/standard/json/'),
        env('TMT_API_URL2', 'https://api-us1.tmtvelocity.com/standard/json/'),
        env('TMT_API_URL3', 'https://api-us2.tmtvelocity.com/standard/json/'),
    ],
];
