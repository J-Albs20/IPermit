<?php

/*
 | Sanitary inspection rules (the "Sanitary Inspection of Food and Establishment" form).
 |
 |  - A food establishment is checked against the 20 items below. Every item that does not comply is marked with
 |    an X and costs `demerit_points` (5) points.
 |  - Rating (%) = 100 - total demerits, as printed on the form. Standards: Excellent 90-100%, Very Satisfactory
 |    70-89%, Satisfactory 50-69%. Anything lower is "Unsatisfactory".
 |  - A permit is "Expiring" for this many days before it expires.
 */
return [
    // The first administrator, created at start by `php artisan admin:ensure` when ADMIN_EMAIL and ADMIN_PASSWORD are set.
    'bootstrap_admin' => [
        'name' => env('ADMIN_NAME', 'Administrator'),
        'email' => env('ADMIN_EMAIL'),
        'password' => env('ADMIN_PASSWORD'),
    ],

    'expiring_days' => 30,

    'demerit_points' => 5,

    'standards' => [
        ['label' => 'Excellent', 'min' => 90],
        ['label' => 'Very Satisfactory', 'min' => 70],
        ['label' => 'Satisfactory', 'min' => 50],
    ],
    'below_standard' => 'Unsatisfactory',

    'items' => [
        1 => 'Cleaning Food Utensils',
        2 => 'Food Protection',
        3 => 'Kitchen',
        4 => 'Construction Premises',
        5 => 'Maintenance of Premises',
        6 => 'Toilet Provision',
        7 => 'Handwashing Facilities',
        8 => 'Water Supply',
        9 => 'Liquid Waste Management',
        10 => 'Solid Waste Management',
        11 => 'Wholesomeness of Food',
        12 => 'Protection of Food',
        13 => 'Vermin Control',
        14 => 'Cleanliness and Tidiness',
        15 => 'Personal Cleanliness',
        16 => 'Housekeeping and Management',
        17 => 'Condition of Appliances and Utensils',
        18 => 'Sanitary Conditions Appliances and Utensils',
        19 => 'Disease Control',
        20 => 'Miscellaneous',
    ],

    // The office header printed on permits, health cards and orders.
    'office' => [
        'republic' => 'Republic of the Philippines',
        'province' => 'Province of Negros Occidental',
        'city' => 'City of San Carlos',
        'city_short' => 'San Carlos City',
        'facility' => 'Primary Care Facility',                 // printed on the sanitary permit
        'health_facility' => 'Primary Health Care Facility',   // printed on the health certificate
        'name' => 'City Health Office',
        'region' => 'Department of Health, Region VI',
    ],

    // Where the city's barangays come from for the address dropdowns (frontend uses the PSGC API).
    'city' => 'San Carlos City',
    'province' => 'Negros Occidental',
];
