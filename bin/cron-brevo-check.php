<?php

declare(strict_types=1);

/**
 * Point d’entrée Cron OVH (mutualisé).
 * Commande relative : bin/cron-brevo-check.php
 * Langage recommandé : PHP 8.5 (ou 8.6).
 */

use App\Kernel;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\StreamOutput;
use Symfony\Component\Dotenv\Dotenv;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo "Forbidden\n";
    exit(1);
}

$projectDir = dirname(__DIR__);
require $projectDir.'/vendor/autoload.php';

(new Dotenv())->bootEnv($projectDir.'/.env');

$_SERVER['APP_ENV'] = 'prod';
$_SERVER['APP_DEBUG'] = '0';
$_ENV['APP_ENV'] = 'prod';
$_ENV['APP_DEBUG'] = '0';
putenv('APP_ENV=prod');
putenv('APP_DEBUG=0');

$logDir = $projectDir.'/logs';
if (!is_dir($logDir) && !mkdir($logDir, 0775, true) && !is_dir($logDir)) {
    fwrite(STDERR, "Impossible de créer logs/\n");
    exit(1);
}

$logFile = $logDir.'/brevo-check.log';
$logHandle = fopen($logFile, 'ab');
if ($logHandle === false) {
    fwrite(STDERR, "Impossible d’ouvrir logs/brevo-check.log\n");
    exit(1);
}

fwrite($logHandle, sprintf("[%s] start\n", date('c')));

try {
    $kernel = new Kernel('prod', false);
    $application = new Application($kernel);
    $application->setAutoExit(false);

    $input = new ArrayInput([
        'command' => 'app:brevo:check-api-key',
    ]);
    $output = new StreamOutput($logHandle);
    $exitCode = $application->run($input, $output);
} catch (Throwable $exception) {
    fwrite($logHandle, sprintf("[%s] ERROR %s\n", date('c'), $exception->getMessage()));
    fclose($logHandle);
    fwrite(STDERR, $exception->getMessage()."\n");
    exit(1);
}

fwrite($logHandle, sprintf("[%s] done exit=%d\n", date('c'), $exitCode));
fclose($logHandle);

exit($exitCode);
