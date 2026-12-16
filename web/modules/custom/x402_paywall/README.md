# x402 Paywall

A reusable Drupal 11 module that exposes eligible published content through
signed, non-cacheable origin endpoints for an external x402 payment Worker.

The module does not verify payments, hold wallet addresses, or settle transfers.
It only publishes a catalogue and protected articles after the Worker proves it
holds a valid signed request. Human-facing site access is unchanged.

## Install

```bash
composer require drupal/x402_paywall
drush en x402_paywall -y
drush cr
```

The module installs safe defaults:

- paywall disabled;
- no bundles enabled;
- `base-sepolia` testnet;
- default price `20000` USDC atomic units (`$0.02` for 6-decimal USDC);
- `/x402/catalog` and `/x402/content` route prefixes;
- key id `default`;
- no Worker URL.

Mainnet (`base`) is rejected unless the site owner explicitly opts in.

## Secret provisioning

Never put the origin secret in exported configuration or Git. Add it to
`settings.php` (or a gitignored `settings.local.php`) via the environment:

```php
$settings['x402_paywall'] = [
  'origin_secret' => getenv('X402_ORIGIN_SECRET') ?: '',
  // Optional multi-key rotation:
  // 'origin_secrets' => ['default' => getenv('X402_ORIGIN_SECRET') ?: ''],
  // Required only for an explicitly approved mainnet deployment:
  // 'allow_mainnet' => FALSE,
];
```

The admin form displays only whether a secret exists for the selected key id.
It never displays or exports the value.

## Admin setup

1. Visit `/admin/config/services/x402`.
2. Enable signed origin endpoints.
3. Select one or more node bundles. Any content type can be used; the module
   adds `x402_protected`, `x402_price` and `x402_status` base fields to nodes.
4. Set the default price, network, asset identifier, route prefixes and key id.
5. Optionally set the Worker base URL and use **Test connection**.
6. On each article, enable `x402 protected` and keep `x402 status` set to
   `active`. A positive `x402 price` overrides the default price.
7. Clear caches if route prefixes changed.

Protection is reversible: unchecking `x402 protected` removes the article from
the catalogue without deleting content or fields.

## Drush helpers

```bash
drush x402:status
drush x402:config-check
drush x402:health
drush x402:enable-protection 123
drush x402:disable-protection 123
drush x402:set-price 123 20000
```

## Origin contract

Request headers:

- `X-X402-Key-Id`
- `X-X402-Timestamp`
- `X-X402-Nonce`
- `X-X402-Signature`

Canonical string:

```text
x402-origin-v1
<timestamp>
<nonce>
<keyId>
METHOD
path
canonicalQuery
sha256Hex(body)
```

The signature is HMAC-SHA256 over that string. Timestamps outside a 300-second
window, malformed headers, unknown key ids, bad signatures and replayed nonces
are rejected with HTTP 403. Missing origin secrets, disabled paywalls and
unauthorised mainnet configuration fail closed.

Endpoints:

- `GET /x402/catalog` — signed, no-store catalogue of eligible content.
- `GET /x402/content/{identifier}` — signed, no-store JSON containing safe
  metadata plus Markdown body.

Catalogue items expose only `id`, `identifier`, `title`, `description`,
`price`, `network`, `asset`, `endpoint`, `published` and `status`. Bodies,
authors and other node metadata are not included in the catalogue.

## JSON:API protection

For enabled bundles, anonymous `view` access to the `body` field is denied on
JSON:API routes. This closes direct anonymous body retrieval while leaving
normal human page rendering unchanged.

## Verification

```bash
SIMPLETEST_DB='sqlite://localhost/:memory:' vendor/bin/phpunit \
  -c web/core/phpunit.xml.dist \
  web/modules/custom/x402_paywall/tests/src/Unit \
  web/modules/custom/x402_paywall/tests/src/Kernel
```

The tests cover install/uninstall, config schema, admin form validation,
generic bundle eligibility, catalogue filtering, per-article pricing, signed
article retrieval, signature failures, replay rejection, fail-closed states,
Drush command registration, config checking and health reporting.
