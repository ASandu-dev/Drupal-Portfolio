<?php

declare(strict_types=1);

namespace Drupal\x402_paywall\Routing;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Routing\RouteSubscriberBase;
use Drupal\x402_paywall\Service\RoutePath;
use Symfony\Component\Routing\RouteCollection;

/**
 * Applies configured catalogue and article path prefixes to the routes.
 */
final class RouteSubscriber extends RouteSubscriberBase {

  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
  ) {
  }

  /**
   * {@inheritdoc}
   */
  protected function alterRoutes(RouteCollection $collection): void {
    $config = $this->configFactory->get('x402_paywall.settings');
    $catalogue = RoutePath::normalise((string) ($config->get('catalogue_prefix') ?? ''), '/x402/catalog');
    $article = RoutePath::normalise((string) ($config->get('article_prefix') ?? ''), '/x402/content');

    if ($route = $collection->get('x402_paywall.catalogue')) {
      $route->setPath($catalogue);
    }
    if ($route = $collection->get('x402_paywall.article')) {
      $route->setPath($article . '/{identifier}');
    }
  }

}
