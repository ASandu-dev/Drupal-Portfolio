# x402 AI Content

Signed, no-store JSON endpoints that expose published Intelligence Reports to an
AI worker, plus a narrowly scoped JSON:API field-access rule that hides blog
post bodies from anonymous API consumers.

No existing module, theme, content type, field, view or `config/sync` file is
modified by this module.

## Settings

Secrets are environment-specific and belong in `settings.php`, never in
exported config:

```php
$settings['x402_origin_secrets'] = [
  'worker-key-1' => '<shared-secret>',
];
```

A single secret may instead be configured as
`$settings['x402_origin_secret'] = '<shared-secret>';`, which is normalised to
key id `default`. Secrets are never logged.

## Routes

- `GET /ai-content/catalog` — `{ "data": [...], "meta": { "count": N } }`
  with id, uuid, alias, slug, title, published, excerpt, reading_time and tags.
  Catalog items never contain bodies. `excerpt` comes only from
  `field_excerpt`; when that field is empty the catalog returns an empty
  excerpt rather than deriving one from the body.
- `GET /ai-content/{identifier}` — accepts a node id, UUID, `/blog/...` alias
  slug or bare alias slug, and adds `markdown` and `html` to the item payload.
  Unknown or unpublished articles return
  `{"error":"Article not found"}` with HTTP 404.

All responses include:

```text
Cache-Control: no-store, no-cache, must-revalidate, private
X-Robots-Tag: noindex, nofollow, noarchive
```

## Signature contract (frozen)

Worker requests must send:

```text
X-X402-Key-Id: <string>
X-X402-Timestamp: <unix seconds>
X-X402-Nonce: <32 lowercase hex chars>
X-X402-Signature: <64 lowercase hex chars>
```

The canonical string is eight newline-joined lines with no trailing newline:

```text
x402-origin-v1
{timestamp}
{nonce}
{keyId}
{METHOD}
{path}
{canonicalQuery}
{sha256Hex(body)}
```

The canonical query is computed from the raw `QUERY_STRING` server variable,
not from Symfony's `getQueryString()` (which re-parses with `parse_str` and
would collapse duplicate keys and rewrite dots). Each `&`-separated segment is
decoded with `urldecode` (so `+` becomes a space and `%XX` is decoded), the
pairs are sorted by key then value using byte order (`strcmp`), and each pair is
re-encoded with `rawurlencode` and joined as `key=value`. This is byte-for-byte
identical to the Worker's `canonicalQuery()` in `src/sign.ts`, including
duplicate keys, dotted keys and percent-encoded reserved characters. Empty body
hashes to
`e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855`.

Malformed percent-encoding or invalid UTF-8 never widens access: PHP and the
Worker decode differently in such cases, so the signatures diverge and the
request is rejected (403). This is intentional fail-closed behaviour.

Missing or malformed headers, timestamps more than 300 seconds from server
time, unknown key ids, bad HMACs and replayed nonces all produce HTTP 403 with
a zero cache max-age. With no configured secrets the routes return HTTP 503.
Nonces are claimed atomically using the `cache.x402_nonce` bin and `@lock`,
with a 600-second TTL; lock acquisition failure rejects the request.

## JSON:API field access

`FieldAccessHooks` denies `view` of the `body` field only when all of the
following hold: operation is `view`, entity type is `node`, field is `body`,
bundle is `blog_post`, account is anonymous and the current route has
`_is_jsonapi === TRUE`. Write operations and human-rendered blog pages are
unaffected. Authenticated service accounts retain body access.

## Tests

- Unit: `tests/src/Unit/OriginSignatureVerifierTest.php` and
  `tests/src/Unit/MarkdownConverterTest.php`.
- Kernel: `tests/src/Kernel/ContentRoutesTest.php` and
  `tests/src/Kernel/JsonApiFieldAccessTest.php`. The field-access suite covers
  collections, individual resources, a sparse fieldset that asks for `body`, an
  anonymous `filter[body]` request (403), an authenticated filter, bundle
  scoping, neutral access outside JSON:API routes and the human page.
- Functional: `tests/src/Functional/HumanBlogAccessTest.php` and
  `tests/src/Functional/N8nCompatibilityTest.php`.

With Drupal's test tooling installed:

```bash
vendor/bin/phpunit -c web/core/phpunit.xml.dist \
  web/modules/custom/x402_content/tests/src/Unit
vendor/bin/phpunit -c web/core/phpunit.xml.dist \
  web/modules/custom/x402_content/tests/src/Kernel
vendor/bin/phpunit -c web/core/phpunit.xml.dist \
  web/modules/custom/x402_content/tests/src/Functional
```

This repository does not include `drupal/core-dev` (G8 is not approved), so
Drupal's PHPUnit runner is unavailable here. Kernel and functional tests are
written but not executable in the current dependency set. Unit tests use
plain `PHPUnit\Framework\TestCase` so they can also be run with a temporary
PHPUnit phar outside the repository, bootstrapped with `vendor/autoload.php`
plus a PSR-4 mapping for `Drupal\x402_content\` and
`Drupal\Tests\x402_content\`.

## n8n compatibility scope

`N8nCompatibilityTest` is a **representative contract test only**. It replays
the raw JSON:API create/patch/read sequence a workflow would perform; it is
not a real n8n workflow export. The real export must be supplied before
claiming end-to-end workflow compatibility.
