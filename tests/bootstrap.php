<?php

use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__).'/vendor/autoload.php';

// .env est optionnel : les valeurs par défaut sont dans config/services.yaml (parameters: env(NOM)).
$fichierEnv = dirname(__DIR__).'/.env';
if (method_exists(Dotenv::class, 'bootEnv') && is_readable($fichierEnv)) {
    (new Dotenv())->bootEnv($fichierEnv);
} elseif (is_readable(dirname(__DIR__).'/.env.test')) {
    // .env illisible (bac à sable) : les valeurs fictives de test remplacent une variable vide comme APP_SECRET.
    (new Dotenv())->overload(dirname(__DIR__).'/.env.test');
}
$_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = 'test';
$_SERVER['APP_DEBUG'] = $_ENV['APP_DEBUG'] ??= $_SERVER['APP_DEBUG'] ?? '1';

if ($_SERVER['APP_DEBUG']) {
    umask(0000);
}
