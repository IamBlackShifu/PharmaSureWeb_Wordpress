<?php
 define('ABSPATH', __DIR__);
 function network_home_url($path) { return 'https://example.test' . $path; }
 function wp_login_url($redirect) { return 'https://example.test/wp-login.php?redirect_to=' . rawurlencode($redirect); }
 function esc_url($value) { return htmlspecialchars($value, ENT_QUOTES); }
 function esc_html($value) { return htmlspecialchars($value, ENT_QUOTES); }
 echo '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{margin:0}</style><link rel="stylesheet" href="../wp-content/themes/pharmasure-portal/style.css"><link rel="stylesheet" href="../wp-content/themes/pharmasure-portal/landing.css"><body>';
 include __DIR__ . '/../wp-content/themes/pharmasure-portal/landing.php';
 echo '</body></html>';