<?php

require __DIR__.'/../vendor/autoload.php';

use App\Support\DevelopmentAppKey;

try {
    $contents = file_get_contents(__DIR__.'/../.env');
    if ($contents === false) {
        throw new RuntimeException('Missing local environment file.');
    }
    $key = getenv('APP_KEY');
    $environment = getenv('APP_ENV');
    $generate = DevelopmentAppKey::needsGeneration(
        $contents,
        $key === false ? null : $key,
        $environment === false ? null : $environment
    );
    exit($generate ? 10 : 0);
} catch (Throwable $exception) {
    // Dotenv parser errors can contain raw environment text; never print them.
    fwrite(STDERR, "Development setup refused: check local APP_ENV and APP_KEY configuration without replacing existing keys.\n");
    exit(1);
}
