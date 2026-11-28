<?php

declare(strict_types=1);

use Drupal\Core\DrupalKernel;
use Symfony\Component\HttpFoundation\Request;

header('Content-Type: text/plain; charset=utf-8');

$secret = 'REPLACE_WITH_A_NEW_RANDOM_SECRET';

if (!hash_equals($secret, (string) ($_GET['token'] ?? ''))) {
    http_response_code(403);
    exit("Access denied.\n");
}

try {
    $autoloader = require __DIR__ . '/autoload.php';
    $request = Request::createFromGlobals();

    $kernel = DrupalKernel::createFromRequest(
        $request,
        $autoloader,
        'prod'
    );

    $kernel->boot();

    $config = \Drupal::configFactory()->getEditable('core.extension');

    // Config is an object; get() retrieves its module array.
    $modules = $config->get('module');

    if (!is_array($modules)) {
        throw new RuntimeException('Invalid module configuration.');
    }

    if (!array_key_exists('portfolio_fixes', $modules)) {
        exit("Module already absent. No changes made.\n");
    }

    unset($modules['portfolio_fixes']);

    $config->set('module', $modules);
    $config->save();

    $verify = \Drupal::config('core.extension')->get('module');

    if (isset($verify['portfolio_fixes'])) {
        throw new RuntimeException('Verification failed.');
    }

    echo "SUCCESS: portfolio_fixes removed.\n";

} catch (Throwable $e) {
    http_response_code(500);
    echo "ERROR: " . $e->getMessage() . "\n";
}
