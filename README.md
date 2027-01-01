# Tensekai PHP adapter

Framework-free Composer adapter for a neutral bootstrap and a per-request handler. The same application runs on ordinary PHP/Classic and on the Tensekai registered Isekai runtime. The exact adapter reached native qualification. Version v0.3.0 is available on [Packagist](https://packagist.org/packages/tensekai/adapter-php).

Tensekai release status and security scope: [beta evaluation](https://github.com/Tensekai/Tensekai/blob/main/docs/manual/release-security-review.md). Compatibility qualification is not independent security certification.

## Install

```sh
composer require tensekai/adapter-php:^0.3
```

Public version: `v0.3.0` on [Packagist](https://packagist.org/packages/tensekai/adapter-php).

Place `Madosho` in the application root with `isekai=true` to request Isekai. The engine recognizes only an eligible entrypoint and an installed official package. Without native admission the adapter executes the same handler once on ordinary PHP/Classic.

`public/index.php`:

```php
<?php
declare(strict_types=1);
use Tensekai\Adapters\Php\Php;
use Tensekai\Adapters\Php\Request;
use Tensekai\Adapters\Php\Response;
require_once dirname(__DIR__).'/vendor/autoload.php';
$bootstrap=static function(){
    return ['items'=>['red','blue']];
};
$handler=static function($app,Request $request):Response{
    return Response::json(['items'=>$app['items'],'path'=>$request->path()]);
};
if (Php::serve($bootstrap,$handler)) return;
```

For `GET /` the expected JSON is `{"items":["red","blue"],"path":"/"}`. Verify it in Classic (`isekai=false`) and Isekai; the actual worker must report `TENSEKAI_CORE_DEFAULT_ACTIVE source=registered-snapshot` before Isekai is considered active. A successful HTTP response alone is not proof of admission.

Setup must be neutral; keep source, autoloading, service construction and static routing in bootstrap. Never capture a real user's identity, session, DB lease or perform irreversible work in bootstrap. Handler executes once per actual request. A third optional neutral warmup callable runs only during Isekai admission; do not replay real routes to warm caches.

## Request/response contract

Request exposes method, URI, path, raw body, ordered headers, canonical server metadata, query, form, cookies and files. `header()` is case-insensitive; `json()` parses JSON on demand. Return a `Response`, string, or `[status, orderedHeaderPairs, body]` tuple. Use `Response::json/text/html`, or construct a Response with ordered header pairs including repeated Set-Cookie. Do not `echo` or send headers from a normal buffered handler; return a response, never call `exit`. The engine supplies native PHP request-body, uploads, session and shutdown lifecycle when admitted. Native-resource and restoration failures retire the affected app; there is no replay in Classic.

## Streaming

In Classic streaming needs no declaration. In Isekai explicitly declare paths in the application's Madosho, e.g.:
```toml
isekai=true
streaming_routes=["/events"]
```
Return `Response::streamed(static function(){ echo "data: ready\n\n"; flush(); }, [['Content-Type','text/event-stream']])`. Undeclared Isekai stream callbacks are not executed; the request returns 501. Static downloads are served by Tensekai directly. Native session must be closed before committing a live stream.

## Qualification

The candidate was tested on PHP 8.1–8.6, with PHP 8.5 the default runtime. PHP 8.1 and 8.2 are upstream EOL as of 1 January 2027 ([PHP support policy](https://www.php.net/supported-versions.php)); use a maintained runtime for internet-facing deployments. The frozen candidate was qualified on PHP 8.1–8.6 in [the full native gates](https://github.com/Tensekai/Tensekai/actions/runs/52227878526). Native multipart uploads in Isekai require PHP 8.4+ (`request_parse_body`); on PHP 8.1–8.3 native multipart is explicitly refused with 501, and ordinary Classic uploads retain stock PHP behavior. Stock PHP package tests and actual Tensekai Classic/Isekai qualification are separate. Custom framework integration should use a small application-owned bridge that returns the same response contract, not duplicate the runtime.

## Exact Classic vs Isekai benchmark

On frozen Tensekai core `94bfb2e3c7aabfb1c1f5734f1cc2419aa1bdbd44`, this exact adapter source `aee801513a92e74b4a7b48fa52eb77279316e627` was measured on GitHub Actions using PHP 8.5.14, two dedicated server CPUs, separate loader/database CPUs, C64 and four repetitions on each matched runner. Every response was checked; zero errors across these adapter measurements. SQL rows use +5 ms added database latency. Classic uses the ordinary request lifecycle; Isekai uses the eligible registered adapter. NoSQL = no database access. Compare within each row, not across runner instances. [Exact CI](https://github.com/Tensekai/Tensekai/actions/runs/52237442682) · [Full metrics and methodology](https://github.com/Tensekai/Tensekai/blob/main/docs/benchmark-evidence/2026-12-28/FINAL-MATCHED.md). Numeric RPS are validated successful responses, PSS in MiB.

| Workload | Classic RPS | Isekai RPS | Isekai / Classic | Classic PSS | Isekai PSS | Classic p99 (ms) | Isekai p99 (ms) |
|---|---:|---:|---:|---:|---:|---:|---:|
| mysql5  | 387 | 🟢 3,686 | 9.52× | 51.4 | 324.8 | 167.07 | 21.95 |
| nosql  | 29,237 | 🔴 28,446 | 0.97× | 50.0 | 314.7 | 4.28 | 4.54 |
| pg5 /sql | 194 | 🟢 3,088 | 15.90× | 51.8 | 321.4 | 331.38 | 21.86 |
| pg5 /repeat | 129 | 🟢 2,073 | 16.04× | 52.2 | 321.7 | 498.20 | 33.05 |

This is an exact candidate measurement, not a throughput guarantee or universal security certification. The adapter is published on Packagist; this benchmark does not claim universal application compatibility.

