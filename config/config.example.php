<?php
/* Copy to config/config.php (or run public/install.php), then delete install.php.
   Without config.php the app runs in DEMO mode on local SQLite. */
return [
    'app_name' => 'CardForge',              // placeholder brand — rename freely
    'base_url' => 'https://example.com',    // public base URL (used in QR codes / vCard / reset links)
    'app_key' => 'change-me-random-string', // salts analytics IP hashes
    'db_host' => 'localhost',
    'db_port' => 3306,
    'db_name' => 'digital_business_cards',
    'db_user' => 'db_user',
    'db_pass' => 'db_password',
    // Email/SMTP is NOT connected in this build (password reset links cannot be
    // emailed until the owner adds an SMTP sender). Payments and Apple/Google
    // Wallet passes are likewise not connected. See README.
];
