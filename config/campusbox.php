<?php

return [
    // Schéma appky pre odkazy z e‑mailu (campusbox://login?token=…).
    'app_scheme' => env('CAMPUSBOX_APP_SCHEME', 'campusbox'),

    // Univerzitné domény, ktorým veríme pri overení e‑mailom. Platí aj pre subdomény (student.umb.sk).
    'university_domains' => [
        'umb.sk' => 'Univerzita Mateja Bela',
        'aku.sk' => 'Akadémia umení v Banskej Bystrici',
        'tuzvo.sk' => 'Technická univerzita vo Zvolene',
        'uniba.sk' => 'Univerzita Komenského',
        'stuba.sk' => 'Slovenská technická univerzita',
        'tuke.sk' => 'Technická univerzita v Košiciach',
        'upjs.sk' => 'Univerzita Pavla Jozefa Šafárika',
        'ukf.sk' => 'Univerzita Konštantína Filozofa',
        'uniza.sk' => 'Žilinská univerzita',
        'euba.sk' => 'Ekonomická univerzita v Bratislave',
    ],

    // Platby. Bez STRIPE_SECRET beží „fake“ brána (platba vždy prejde, nič sa nestrhne).
    // V produkcii ju treba výslovne povoliť cez PAYMENTS_FAKE=true (testovacia prevádzka pred Stripe).
    'payments_fake' => (bool) env('PAYMENTS_FAKE', false),
    'stripe' => [
        'key' => env('STRIPE_KEY'),
        'secret' => env('STRIPE_SECRET'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
    ],

    // Prihlásenie cez Apple / Google: povolené hodnoty „aud“ v identity tokene.
    'apple_audiences' => array_values(array_filter(explode(',', (string) env('APPLE_AUDIENCES', 'sk.campusbox.app,host.exp.Exponent')))),
    'google_audiences' => array_values(array_filter(explode(',', (string) env('GOOGLE_CLIENT_IDS', '')))),

    // Odhad vplyvu jedného zachráneného jedla (profil študenta).
    'impact' => ['co2_kg' => 2.5, 'food_kg' => 0.4, 'co2_per_km' => 0.17, 'milestone' => 30],

    // Pravidlá rezervácie.
    'cancel_minutes_before' => 30,
    'auto_refund_minutes_after' => 15,
];
