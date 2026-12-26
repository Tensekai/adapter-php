<?php
declare(strict_types=1);
namespace Tensekai\Adapters\Php;

/**
 * One entrypoint, two execution modes. Only the engine may admit a snapshot.
 * The application must make its bootstrap neutral: no request-specific
 * identities, externally visible effects, open sessions or native resources.
 */
final class Php
{
    private static function internal(string $function): bool
    {
        return function_exists($function)&&(new \ReflectionFunction($function))->isInternal();
    }

    /**
     * Bootstrap returns state. Handler receives that state and a Request.
     * Warmup, if provided, runs only during an admitted neutral snapshot.
     * In Classic/stock PHP, execute the same bootstrap and handler once.
     */
    public static function serve(callable $bootstrap,callable $handler,?callable $neutralWarmup=null): bool
    {
        if(self::internal('tensekai_snapshot_registration') && \tensekai_snapshot_registration()){
            // Registration has been admitted by the engine; never replay on an error.
            foreach(['tensekai_snapshot_register','tensekai_snapshot_canonical_metadata',
                     'tensekai_snapshot_finalize_shutdown'] as $required){
                if(!self::internal($required))throw new \RuntimeException('Tensekai snapshot ABI unavailable');
            }
            if(!\tensekai_snapshot_canonical_metadata())
                throw new \RuntimeException('Canonical Tensekai snapshot metadata required');
            $state=$bootstrap();
            if($neutralWarmup!==null)$neutralWarmup($state);
            $dispatch=static fn(string $method,string $uri,string $body,array $headers,array $server):array =>
                self::dispatchNative($state,$handler,$method,$uri,$body,$headers,$server);
            if(!\tensekai_snapshot_register($dispatch,true))
                throw new \RuntimeException('Tensekai snapshot registration failed');
            return true;
        }
        $request=Request::fromGlobals();
        $state=$bootstrap();
        $response=Response::normalize($handler($state,$request));
        self::emitClassic($request,$response);
        return true;
    }

    private static function bodyAllowed(string $method,int $status):bool
    {
        return $method!=='HEAD'&&!in_array($status,[204,205,304],true);
    }

    private static function emitClassic(Request $request,Response $response):void
    {
        if(headers_sent())throw new \RuntimeException('Handler already emitted output before Response');
        http_response_code($response->status);
        foreach($response->headers as [$name,$value])header($name.': '.$value,false);
        if(!self::bodyAllowed($request->method,$response->status))return;
        if($response->stream!==null){($response->stream)();return;}
        echo $response->body;
    }

    /** @internal Invoked only by the registered native request dispatcher. */
    private static function dispatchNative(mixed $state,callable $handler,string $method,string $uri,
        string $body,array $headers,array $server):array
    {
        $prior=[$_SERVER,$_GET,$_POST,$_COOKIE,$_FILES,$_REQUEST];
        try{
            try{
                $request=Request::fromNative($method,$uri,$body,$headers,$server);
                $request->installGlobals();
                $response=Response::normalize($handler($state,$request));
            }catch(RequestException $e){
                $response=Response::text($e->getMessage(),$e->status);
            }catch(\Throwable $e){
                // Application exception: no replay. Do not expose private exception data.
                error_log('Tensekai PHP handler failed: '.$e::class);
                $response=Response::text('Internal Server Error',500);
            }
            $allowed=self::bodyAllowed($method,$response->status);
            if($response->stream!==null&&$allowed){
                $declared=self::internal('tensekai_snapshot_stream_requested')&&
                    \tensekai_snapshot_stream_requested();
                if(!$declared||!\tensekai_snapshot_stream_start($response->status,$response->headers)){
                    \tensekai_snapshot_finalize_shutdown();
                    return [501,[],'Streaming route is not enabled'];
                }
                $ok=true;
                try{($response->stream)();}catch(\Throwable $e){$ok=false;error_log('Tensekai PHP streaming callback failed: '.$e::class);}
                $tail=\tensekai_snapshot_finalize_shutdown();
                if($tail!==null&&$tail!=='')$ok=\tensekai_snapshot_stream_write($tail)&&$ok;
                \tensekai_snapshot_stream_end($ok);
                return [$response->status,[],''];
            }
            $tail=\tensekai_snapshot_finalize_shutdown();
            $content=$response->body;
            if($tail!==null&&$allowed)$content.=$tail;
            return [$response->status,$response->headers,$allowed?$content:''];
        }finally{
            [$_SERVER,$_GET,$_POST,$_COOKIE,$_FILES,$_REQUEST]=$prior;
        }
    }
}
