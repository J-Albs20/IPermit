<?php

return [
    'enabled' => (bool) env('SCIMS_ENABLED', false),

    // The web address of the API, without the endpoint, e.g. https://scims.example.gov.ph/api
    'base_url' => rtrim((string) env('SCIMS_BASE_URL', ''), '/'),

    'auth_type' => env('SCIMS_AUTH_TYPE', 'bearer'),
    'auth_name' => env('SCIMS_AUTH_NAME'),
    'api_key' => env('SCIMS_API_KEY'),
    'username' => env('SCIMS_USERNAME'),
    'password' => env('SCIMS_PASSWORD'),

    // Seconds to wait for SCIMS before giving up (staff can still type the details by hand).
    'timeout' => (int) env('SCIMS_TIMEOUT', 8),

    // Repeated searches are answered from memory for this many minutes (faster, and gentler on SCIMS).
    'cache_minutes' => (int) env('SCIMS_CACHE_MINUTES', 5),

    // The address of each lookup (added to the base address) and the name of the search parameter.
    'paths' => [
        'individuals' => env('SCIMS_PATH_INDIVIDUALS', '/individuals'),
        'juridicals' => env('SCIMS_PATH_JURIDICALS', '/juridicals'),
    ],
    'search_param' => env('SCIMS_SEARCH_PARAM', 'search'),

    // Fixed extra query parameters per lookup, "name=value;name=value" (e.g. include=employees so SCIMS sends the employees).
    'query' => [
        'individuals' => env('SCIMS_QUERY_INDIVIDUALS'),
        'juridicals' => env('SCIMS_QUERY_JURIDICALS'),
    ],

    // Field names. The system already recognises common names (business_name, businessName, trade_name, owner.full_name ...).
    // If SCIMS uses something else, tell it here:  SCIMS_MAP_JURIDICAL="business_name=regName;owner_name=owner.fullName"
    //   format: formField=scimsField[,anotherScimsField];nextField=...   (nested fields use dots)
    'map' => [
        'individuals' => env('SCIMS_MAP_INDIVIDUAL'),
        'juridicals' => env('SCIMS_MAP_JURIDICAL'),
    ],

    // Where the list of matches sits in SCIMS's answer:  data = {"data":[...]}   result.items = nested   (empty) = the answer is the list.
    'list_key' => env('SCIMS_LIST_KEY', 'data'),
];