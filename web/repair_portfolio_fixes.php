<?php

declare(strict_types=1);

use Drupal\Core\DrupalKernel;
use Symfony\Component\HttpFoundation\Request;

header('Content-Type: text/plain; charset=utf-8');

// CHANGE THIS to a long, random secret before uploading.
$secret = 'andreisandu#ejmecher#rau';

if (!hash_equals($secret, (string) ($_GET['token'] ?? ''))) {
    http_response_code(403);
    exit("Access denied.\n");
}

try {
    // Bootstrap Drupal 11.
    $autoloader = require __DIR__ . '/autoload.php';
    $request = Request::createFromGlobals();

    $kernel = DrupalKernel::createFromRequest(
        $request,
        $autoloader,
        'prod'
    );

    $kernel->boot();

    // Load Drupal's editable core.extension configuration.
    $config = \Drupal::configFactory()->getEditable('core.extension');

    $modules = $config->get('module');

    if (!is_array($modules)) {
        throw new RuntimeException('Unexpected module configuration.');
    }

    if (!array_key_exists('portfolio_fixes', $modules)) {
        exit("INFO: portfolio_fixes is already absent. No changes made.\n");
    }

    // Remove only the missing module.
    unset($modules['portfolio_fixes']);

    // Save using Drupal's Configuration API.
    $config->set('module', $modules)->save();

    // Verify the change.
    $verify = \Drupal::config('core.extension')->get('module');

    if (isset($verify['portfolio_fixes'])) {
        throw new RuntimeException('Verification failed.');
    }

    echo "SUCCESS: portfolio_fixes removed from core.extension.\n";
    echo "Drupal saved the configuration successfully.\n";
    echo "No other modules were intentionally changed.\n";

} catch (Throwable $e) {
    http_response_code(500);
    echo "ERROR: " . $e->getMessage() . "\n";
}
