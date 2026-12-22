<?php
return [
    'app_name' => 'CardForge',
    'tagline' => 'Shareable digital business cards with QR, vCard and lead capture.',
    'nav' => [['dashboard', 'Dashboard'], ['cards', 'My Cards'], ['leads', 'Leads'], ['analytics', 'Analytics']],
    'tables' => [
        "CREATE TABLE IF NOT EXISTS cards (id {ID}, user_id INT NOT NULL, slug VARCHAR(60) NOT NULL UNIQUE, name VARCHAR(120) NOT NULL, title VARCHAR(120) NOT NULL DEFAULT '', company VARCHAR(120) NOT NULL DEFAULT '', photo_file VARCHAR(80) NOT NULL DEFAULT '', phone VARCHAR(40) NOT NULL DEFAULT '', whatsapp VARCHAR(40) NOT NULL DEFAULT '', email VARCHAR(190) NOT NULL DEFAULT '', website VARCHAR(255) NOT NULL DEFAULT '', address VARCHAR(255) NOT NULL DEFAULT '', bio VARCHAR(600) NOT NULL DEFAULT '', socials TEXT NOT NULL, services VARCHAR(600) NOT NULL DEFAULT '', theme VARCHAR(30) NOT NULL DEFAULT 'indigo', color VARCHAR(7) NOT NULL DEFAULT '', visibility TEXT NOT NULL, is_published INT NOT NULL DEFAULT 0, is_default INT NOT NULL DEFAULT 0, created_at VARCHAR(19) NOT NULL, updated_at VARCHAR(19) NOT NULL)",
        "CREATE TABLE IF NOT EXISTS leads (id {ID}, card_id INT NOT NULL, name VARCHAR(120) NOT NULL, phone VARCHAR(40) NOT NULL DEFAULT '', email VARCHAR(190) NOT NULL DEFAULT '', message VARCHAR(1000) NOT NULL DEFAULT '', is_read INT NOT NULL DEFAULT 0, ip_hash VARCHAR(64) NOT NULL DEFAULT '', created_at VARCHAR(19) NOT NULL)",
        "CREATE TABLE IF NOT EXISTS card_events (id {ID}, card_id INT NOT NULL, kind VARCHAR(20) NOT NULL, ip_hash VARCHAR(64) NOT NULL, day VARCHAR(10) NOT NULL, created_at VARCHAR(19) NOT NULL)",
    ],
];
