# Tensekai PHP adapter

Framework-free Composer adapter for a neutral bootstrap and a per-request handler. The same application runs on ordinary PHP/Classic and on the Tensekai registered Isekai runtime. This candidate package is under qualification.

## Install

`composer require tensekai/adapter-php` (after package publication).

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

The candidate targets PHP 8.1–8.6, with PHP 8.5 the default runtime. The feature matrix is pending native qualification. Native multipart uploads in Isekai require PHP 8.4+ (`request_parse_body`); on PHP 8.1–8.3 native multipart is explicitly refused with 501, and ordinary Classic uploads retain stock PHP behavior. Stock PHP package tests and actual Tensekai Classic/Isekai qualification are separate. Framework integration such as Ariel should use a small private bridge that returns the same response contract, not duplicate the runtime.
