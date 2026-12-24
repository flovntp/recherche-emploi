<?php

use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__).'/vendor/autoload.php';

// .env est optionnel : les valeurs par défaut sont dans config/services.yaml (parameters: env(NOM)).
$fichierEnv = dirname(__DIR__).'/.env';
if (method_exists(Dotenv::class, 'bootEnv') && is_readable($fichierEnv)) {
    (new Dotenv())->bootEnv($fichierEnv);
}
$_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = 'test';
$_SERVER['APP_DEBUG'] = $_ENV['APP_DEBUG'] ??= $_SERVER['APP_DEBUG'] ?? '1';

if ($_SERVER['APP_DEBUG']) {
    umask(0000);
}
