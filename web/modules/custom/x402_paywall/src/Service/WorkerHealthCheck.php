<?php

declare(strict_types=1);

namespace Drupal\x402_paywall\Service;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use GuzzleHttp\ClientInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Throwable;

/**
 * Checks local origin signing and Worker catalogue reachability.
 */
final class WorkerHealthCheck {

  public function __construct(
    private readonly ClientInterface $httpClient,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly SecretProviderInterface $secretProvider,
    private readonly NetworkPolicy $networkPolicy,
    private readonly OriginSignatureVerifier $verifier,
    private readonly TimeInterface $time,
    private readonly ConfigCheck $configCheck,
    private readonly LoggerInterface $logger,
  ) {
  }

  /**
   * Runs the health check and returns a safe, secret-free result.
   *
   * @return array{status: string, message: string, details: array<string, mixed>}
   *   The health result.
   */
  public function check(): array {
    $config = $this->configFactory->get('x402_paywall.settings');
    $configResult = $this->configCheck->check();
    if (!$configResult['ok']) {
      return [
        'status' => 'error',
        'message' => 'Configuration is invalid.',
        'details' => $this->details($configResult),
      ];
    }

    $local = $this->localSignatureCheck();
    if (!$local['ok']) {
      return [
        'status' => 'error',
        'message' => 'The local origin signature self-check failed.',
        'details' => $local + $this->details($configResult),
      ];
    }

    $workerUrl = trim((string) ($config->get('worker_url') ?? ''));
    if ($workerUrl === '') {
      return [
        'status' => 'skipped',
        'message' => 'Worker URL is not configured; local origin signature self-check passed.',
        'details' => $local + $this->details($configResult),
      ];
    }

    $cataloguePath = RoutePath::normalise((string) ($config->get('catalogue_prefix') ?? ''), '/x402/catalog');
    $url = rtrim($workerUrl, '/') . $cataloguePath;
    try {
      $response = $this->httpClient->request('GET', $url, [
        'timeout' => 5,
        'connect_timeout' => 3,
        'http_errors' => FALSE,
        'headers' => ['Accept' => 'application/json'],
      ]);
      $status = $response->getStatusCode();
      $details = $local + $this->details($configResult) + ['worker_http_status' => $status];

      if ($status < 200 || $status >= 300) {
        return [
          'status' => 'error',
          'message' => sprintf('Worker catalogue returned HTTP %d.', $status),
          'details' => $details,
        ];
      }

      $payload = json_decode((string) $response->getBody(), TRUE);
      if (!is_array($payload)) {
        return [
          'status' => 'warning',
          'message' => 'Worker catalogue responded but did not return valid JSON.',
          'details' => $details,
        ];
      }

      $details['catalogue_count'] = is_array($payload['data'] ?? NULL) ? count($payload['data']) : 0;
      return [
        'status' => 'ok',
        'message' => 'Worker catalogue is reachable and the local origin signature self-check passed.',
        'details' => $details,
      ];
    }
    catch (Throwable $exception) {
      $this->logger->warning('x402 paywall health check could not reach the Worker catalogue: @class', [
        '@class' => $exception::class,
      ]);
      return [
        'status' => 'error',
        'message' => 'Worker catalogue is not reachable.',
        'details' => $local + $this->details($configResult),
      ];
    }
  }

  /**
   * Signs and verifies a catalogue request locally.
   *
   * @return array{ok: bool, key_id?: string, path?: string, error?: string}
   *   The self-check result.
   */
  private function localSignatureCheck(): array {
    $config = $this->configFactory->get('x402_paywall.settings');
    $keyId = (string) ($config->get('key_id') ?? 'default');
    $secrets = $this->secretProvider->getSecrets();
    if (!isset($secrets[$keyId])) {
      return ['ok' => FALSE, 'error' => 'No configured origin secret for the selected key id.'];
    }

    $path = RoutePath::normalise((string) ($config->get('catalogue_prefix') ?? ''), '/x402/catalog');
    $timestamp = (string) $this->time->getCurrentTime();
    $nonce = bin2hex(random_bytes(16));
    $request = Request::create($path, 'GET');
    $canonical = implode("\n", [
      'x402-origin-v1',
      $timestamp,
      $nonce,
      $keyId,
      'GET',
      $path,
      '',
      hash('sha256', ''),
    ]);
    $request->headers->set('X-X402-Key-Id', $keyId);
    $request->headers->set('X-X402-Timestamp', $timestamp);
    $request->headers->set('X-X402-Nonce', $nonce);
    $request->headers->set('X-X402-Signature', hash_hmac('sha256', $canonical, $secrets[$keyId]));

    try {
      $result = $this->verifier->verify($request);
    }
    catch (Throwable $exception) {
      return ['ok' => FALSE, 'error' => 'The verifier rejected the self-check.'];
    }

    return $result->isAllowed()
      ? ['ok' => TRUE, 'key_id' => $keyId, 'path' => $path]
      : ['ok' => FALSE, 'error' => 'The verifier rejected the self-check.'];
  }

  /**
   * Converts a config check to safe details.
   *
   * @param array{ok: bool, errors: string[], warnings: string[], info: string[]} $result
   *   The config check result.
   *
   * @return array<string, mixed>
   *   Safe details.
   */
  private function details(array $result): array {
    return [
      'config_ok' => $result['ok'],
      'errors' => $result['errors'],
      'warnings' => $result['warnings'],
      'info' => $result['info'],
    ];
  }

}
