<?php

return [
    'url' => env('AUTH_SERVER_URL'),
    'client_id' => env('AUTH_CLIENT_ID'),
    'client_secret' => env('AUTH_CLIENT_SECRET'),
    // Moet exact gelijk zijn aan de callback die op de aanmeldserver geregistreerd is.
    'redirect' => env('AUTH_REDIRECT_URI'),
    // Vraag alleen wat de app nodig heeft: profile, email of roster (de eigen klassen van wie zich aanmeldt).
    'scopes' => ['profile'],
    'timeout' => 10,
];
