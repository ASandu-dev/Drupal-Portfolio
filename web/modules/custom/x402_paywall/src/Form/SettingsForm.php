<?php

declare(strict_types=1);

namespace Drupal\x402_paywall\Form;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Routing\RouteBuilderInterface;
use Drupal\x402_paywall\Service\BundleFormConfigurator;
use Drupal\x402_paywall\Service\NetworkPolicy;
use Drupal\x402_paywall\Service\RoutePath;
use Drupal\x402_paywall\Service\SecretProviderInterface;
use Drupal\x402_paywall\Service\WorkerHealthCheck;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Configures the x402 paywall without exporting any secret.
 */
final class SettingsForm extends ConfigFormBase {

  private const CONFIG_NAME = 'x402_paywall.settings';

  public function __construct(
    ConfigFactoryInterface $config_factory,
    TypedConfigManagerInterface $typed_config_manager,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly BundleFormConfigurator $bundleFormConfigurator,
    private readonly WorkerHealthCheck $workerHealth,
    private readonly NetworkPolicy $networkPolicy,
    private readonly SecretProviderInterface $secretProvider,
    private readonly RouteBuilderInterface $routeBuilder,
  ) {
    parent::__construct($config_factory, $typed_config_manager);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get('config.factory'),
      $container->get('config.typed'),
      $container->get('entity_type.manager'),
      $container->get('x402_paywall.bundle_form_configurator'),
      $container->get('x402_paywall.worker_health'),
      $container->get('x402_paywall.network_policy'),
      $container->get('x402_paywall.secret_provider'),
      $container->get('router.builder'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'x402_paywall_settings';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return [self::CONFIG_NAME];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $config = $this->config(self::CONFIG_NAME);
    $form = parent::buildForm($form, $form_state);

    $form['enabled'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable signed origin endpoints'),
      '#default_value' => (bool) $config->get('enabled'),
      '#description' => $this->t('When disabled, signed origin requests fail closed with HTTP 403.'),
    ];

    $nodeTypes = $this->entityTypeManager->getStorage('node_type')->loadMultiple();
    $options = [];
    foreach ($nodeTypes as $id => $nodeType) {
      $options[$id] = $nodeType->label() . ' (' . $id . ')';
    }
    $selected = $config->get('bundles') ?? [];
    $selected = is_array($selected) ? array_keys(array_filter($selected, static fn ($value): bool => (bool) $value)) : [];
    $form['bundles'] = [
      '#type' => 'checkboxes',
      '#title' => $this->t('Enabled content bundles'),
      '#options' => $options,
      '#default_value' => $selected,
      '#description' => $this->t('Only nodes from these bundles can be protected and listed in the catalogue.'),
    ];

    $form['default_price'] = [
      '#type' => 'number',
      '#title' => $this->t('Default price (USDC atomic units)'),
      '#min' => 1,
      '#step' => 1,
      '#required' => TRUE,
      '#default_value' => (int) ($config->get('default_price') ?? 20000),
      '#description' => $this->t('For 6-decimal USDC, 20000 is $0.02.'),
    ];

    $form['network'] = [
      '#type' => 'select',
      '#title' => $this->t('x402 network'),
      '#options' => [
        NetworkPolicy::TESTNET => 'Base Sepolia (testnet)',
        NetworkPolicy::MAINNET => 'Base mainnet (explicit opt-in required)',
      ],
      '#default_value' => $config->get('network') ?? NetworkPolicy::TESTNET,
      '#description' => $this->t('Mainnet is rejected unless explicitly enabled in settings.php.'),
    ];

    $form['asset'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Asset identifier (optional)'),
      '#maxlength' => 128,
      '#default_value' => (string) ($config->get('asset') ?? ''),
      '#description' => $this->t('Optional token identifier included in catalogue and article payloads.'),
    ];

    $form['catalogue_prefix'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Catalogue route path'),
      '#required' => TRUE,
      '#default_value' => (string) ($config->get('catalogue_prefix') ?? '/x402/catalog'),
      '#description' => $this->t('Absolute path, for example /x402/catalog.'),
    ];

    $form['article_prefix'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Article route path prefix'),
      '#required' => TRUE,
      '#default_value' => (string) ($config->get('article_prefix') ?? '/x402/content'),
      '#description' => $this->t('Absolute path prefix; the node identifier is appended.'),
    ];

    $form['key_id'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Origin key id'),
      '#required' => TRUE,
      '#maxlength' => 128,
      '#default_value' => (string) ($config->get('key_id') ?? 'default'),
      '#description' => $this->t('Must match the key id used by the Worker. The secret itself is never stored in config.'),
    ];

    $form['worker_url'] = [
      '#type' => 'url',
      '#title' => $this->t('Worker base URL (optional)'),
      '#maxlength' => 255,
      '#default_value' => (string) ($config->get('worker_url') ?? ''),
      '#description' => $this->t('Used only for the health check. The configured catalogue route path is appended.'),
    ];

    $secretConfigured = $this->hasConfiguredSecret((string) ($config->get('key_id') ?? 'default'));
    $form['secret_status'] = [
      '#type' => 'item',
      '#title' => $this->t('Origin secret'),
      '#markup' => $secretConfigured
        ? $this->t('Configured in settings.php (value never displayed or exported).')
        : $this->t('Not configured. Set $settings[\'x402_paywall\'][\'origin_secret\'] in settings.php. Signed routes will fail closed.'),
    ];

    $form['actions']['test'] = [
      '#type' => 'submit',
      '#value' => $this->t('Test connection'),
      '#submit' => ['::testConnection'],
      '#limit_validation_errors' => [],
    ];

    $result = $form_state->get('x402_test_result');
    if (is_array($result)) {
      $form['health_result'] = [
        '#type' => 'item',
        '#title' => $this->t('Last test result'),
        '#markup' => $this->t('@status: @message', [
          '@status' => (string) ($result['status'] ?? 'unknown'),
          '@message' => (string) ($result['message'] ?? ''),
        ]),
      ];
    }

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    parent::validateForm($form, $form_state);

    $network = (string) $form_state->getValue('network');
    $networkError = $this->networkPolicy->validate($network);
    if ($networkError !== NULL) {
      $form_state->setErrorByName('network', $networkError);
    }

    $price = $form_state->getValue('default_price');
    if (!is_numeric($price) || (int) $price < 1) {
      $form_state->setErrorByName('default_price', $this->t('The default price must be a positive integer.'));
    }

    $catalogue = (string) $form_state->getValue('catalogue_prefix');
    $article = (string) $form_state->getValue('article_prefix');
    if (!RoutePath::isValid($catalogue)) {
      $form_state->setErrorByName('catalogue_prefix', $this->t('Enter an absolute, safe route path.'));
    }
    if (!RoutePath::isValid($article)) {
      $form_state->setErrorByName('article_prefix', $this->t('Enter an absolute, safe route path prefix.'));
    }
    if (RoutePath::normalise($catalogue, '/x402/catalog') === RoutePath::normalise($article, '/x402/content')) {
      $form_state->setErrorByName('article_prefix', $this->t('The catalogue and article paths must be different.'));
    }

    $keyId = trim((string) $form_state->getValue('key_id'));
    if ($keyId === '' || strlen($keyId) > 128) {
      $form_state->setErrorByName('key_id', $this->t('Enter a key id of 1 to 128 characters.'));
    }

    $workerUrl = trim((string) $form_state->getValue('worker_url'));
    if ($workerUrl !== '') {
      $parts = parse_url($workerUrl);
      if (!is_array($parts) || !isset($parts['scheme'], $parts['host']) || !in_array($parts['scheme'], ['http', 'https'], TRUE) || isset($parts['user']) || isset($parts['pass'])) {
        $form_state->setErrorByName('worker_url', $this->t('Enter an http(s) URL without embedded credentials.'));
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $config = $this->configFactory()->getEditable(self::CONFIG_NAME);
    $values = $form_state->getValues();

    $bundles = [];
    foreach ((array) ($values['bundles'] ?? []) as $bundle => $enabled) {
      if ($enabled) {
        $bundles[$bundle] = TRUE;
      }
    }

    $config
      ->set('enabled', (bool) ($values['enabled'] ?? FALSE))
      ->set('bundles', $bundles)
      ->set('default_price', (int) $values['default_price'])
      ->set('network', (string) $values['network'])
      ->set('asset', trim((string) ($values['asset'] ?? '')))
      ->set('catalogue_prefix', RoutePath::normalise((string) $values['catalogue_prefix'], '/x402/catalog'))
      ->set('article_prefix', RoutePath::normalise((string) $values['article_prefix'], '/x402/content'))
      ->set('key_id', trim((string) $values['key_id']))
      ->set('worker_url', trim((string) ($values['worker_url'] ?? '')))
      ->save();

    $this->bundleFormConfigurator->sync($bundles);
    $this->routeBuilder->rebuild();
    $this->messenger()->addStatus($this->t('The x402 paywall configuration has been saved.'));
  }

  /**
   * Tests the Worker catalogue and local signature path.
   */
  public function testConnection(array &$form, FormStateInterface $form_state): void {
    $result = $this->workerHealth->check();
    $form_state->set('x402_test_result', $result);
    $form_state->setRebuild(TRUE);

    $type = match ($result['status']) {
      'ok' => 'status',
      'warning', 'skipped' => 'warning',
      default => 'error',
    };
    $this->messenger()->addMessage($this->t('x402 test connection: @message', ['@message' => $result['message']]), $type);
  }

  /**
   * Reports whether a secret exists without exposing its value.
   */
  private function hasConfiguredSecret(string $keyId): bool {
    $secrets = $this->secretProvider->getSecrets();
    return array_key_exists($keyId, $secrets);
  }

}
