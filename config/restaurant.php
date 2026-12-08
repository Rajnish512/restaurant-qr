<?php

return [
    'name' => env('RESTAURANT_NAME', 'Saffron & Stone'),
    'hero_image' => '/menu/pizza.webp',
    'hero_title' => 'Good food.',
    'hero_subtitle' => 'Great company.',
    'tagline' => 'Italian kitchen & bar',
    'description' => 'Seasonal plates, house-made pasta, and a little something sweet.',
    'currency' => env('RESTAURANT_CURRENCY', 'INR'),
    'locale' => env('RESTAURANT_LOCALE', 'en-IN'),
    // Used to decide where "today" starts and ends in the daily summary.
    'timezone' => env('RESTAURANT_TIMEZONE', 'Asia/Kolkata'),
    // Daily database backups kept in storage/app/backups.
    'backups_to_keep' => (int) env('RESTAURANT_BACKUPS_TO_KEEP', 14),
    // Public portfolio demo: shows a staff login on the sign-in page, opens a
    // sample table from the menu, turns off photo uploads and account changes,
    // and lets `restaurant:demo-reset` wipe and reseed the data every night.
    'demo' => (bool) env('RESTAURANT_DEMO', false),
    'demo_login' => [
        'email' => env('RESTAURANT_DEMO_EMAIL', 'staff@saffron.demo'),
        'password' => env('RESTAURANT_DEMO_PASSWORD', 'saffron-demo'),
    ],
    'categories' => [
        'small' => 'Small plates',
        'pasta' => 'Pasta',
        'pizza' => 'Pizza',
        'dessert' => 'Dessert',
        'drinks' => 'Drinks',
    ],
    // Starter menu, copied into the database the first time migrations run.
    // After that, staff edit dishes at /staff/menu and changes here are ignored.
    // Prices are in hundredths of the configured currency.
    'items' => [
        ['id' => 'burrata', 'name' => 'Burrata & blistered tomatoes', 'category' => 'small', 'description' => 'Creamy burrata, warm cherry tomatoes, basil oil, and grilled sourdough.', 'price' => 44500, 'image' => '/menu/burrata.webp', 'tag' => 'Vegetarian'],
        ['id' => 'rigatoni', 'name' => 'Spicy vodka rigatoni', 'category' => 'pasta', 'description' => 'House rigatoni in a silky tomato cream sauce with Calabrian chili.', 'price' => 49500, 'image' => '/menu/rigatoni.webp', 'tag' => 'Spicy'],
        ['id' => 'tiramisu', 'name' => 'Classic tiramisu', 'category' => 'dessert', 'description' => 'Espresso-soaked ladyfingers, mascarpone, and dark cocoa.', 'price' => 32500, 'image' => '/menu/tiramisu.webp', 'tag' => null],
        ['id' => 'pizza', 'name' => 'Hot honey pepperoni', 'category' => 'pizza', 'description' => 'Wood-fired pizza with crisp pepperoni, mozzarella, and chili honey.', 'price' => 59500, 'image' => '/menu/pizza.webp', 'tag' => 'Spicy'],
        ['id' => 'salad', 'name' => 'Arugula & parmesan', 'category' => 'small', 'description' => 'Peppery arugula, shaved parmesan, and a bright lemon dressing.', 'price' => 32500, 'image' => '/menu/salad.webp', 'tag' => null],
        ['id' => 'spritz', 'name' => 'Blood orange spritz', 'category' => 'drinks', 'description' => 'Blood orange, bitter aperitivo, prosecco, and a splash of soda.', 'price' => 42500, 'image' => '/menu/spritz.webp', 'tag' => null],
        ['id' => 'arancini', 'name' => 'Wild mushroom arancini', 'category' => 'small', 'description' => 'Crisp mushroom risotto bites with slow-cooked tomato dip.', 'price' => 34500, 'image' => '/menu/arancini.jpg', 'tag' => null],
        ['id' => 'tagliatelle', 'name' => 'Basil pesto tagliatelle', 'category' => 'pasta', 'description' => 'Fresh ribbons of pasta tossed with basil, pine nuts, and shaved parmesan.', 'price' => 52500, 'image' => '/menu/tagliatelle.jpg', 'tag' => null],
        ['id' => 'mushroom-pizza', 'name' => 'Wild mushroom pizza', 'category' => 'pizza', 'description' => 'Wood-fired white pizza with roasted mushrooms, mozzarella, and thyme.', 'price' => 57500, 'image' => '/menu/mushroom-pizza.jpg', 'tag' => 'Vegetarian'],
        ['id' => 'limonata', 'name' => 'Sparkling limonata', 'category' => 'drinks', 'description' => 'Fresh lemon, sparkling water, and a touch of cane sugar over ice.', 'price' => 15500, 'image' => '/menu/limonata.jpg', 'tag' => 'Alcohol-free'],
        ['id' => 'espresso', 'name' => 'Double espresso', 'category' => 'drinks', 'description' => 'Two shots of our house roast with notes of dark chocolate.', 'price' => 12500, 'image' => '/menu/espresso.jpg', 'tag' => 'Alcohol-free'],
        ['id' => 'negroni', 'name' => 'Classic Negroni', 'category' => 'drinks', 'description' => 'Gin, bitter aperitivo, and sweet vermouth with an orange twist.', 'price' => 47500, 'image' => '/menu/negroni.jpg', 'tag' => 'Cocktail'],
    ],
];
