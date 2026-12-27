<?php
declare(strict_types=1);
namespace Tensekai\Adapters\Php;

final class Request
{
    /** @param list<array{string,string}> $headers */
    public function __construct(
        public readonly string $method,
        public readonly string $uri,
        public readonly string $body,
        public readonly array $headers,
        public readonly array $server,
        public readonly array $query,
        public readonly array $form,
        public readonly array $cookies,
        public readonly array $files,
    ) {}

    /** Values in their original order; names are case-insensitive. */
    public function headerValues(string $name): array
    {
        $name = strtolower($name);
        $values = [];
        foreach ($this->headers as [$field,$value]) {
            if (strtolower($field) === $name) $values[] = $value;
        }
        return $values;
    }

    public function header(string $name, ?string $default = null): ?string
    {
        return $this->headerValues($name)[0] ?? $default;
    }

    public function path(): string
    {
        $pos = strpos($this->uri, '?');
        return $pos === false ? $this->uri : substr($this->uri,0,$pos);
    }

    public function json(): mixed
    {
        return json_decode($this->body,true,512,JSON_THROW_ON_ERROR);
    }

    /** Classic SAPI owns the request metadata and PHP upload handling. */
    public static function fromGlobals(): self
    {
        $server = $_SERVER;
        $body = file_get_contents('php://input');
        if ($body === false) throw new \RuntimeException('Cannot read request body');
        return new self(
            (string)($server['REQUEST_METHOD'] ?? 'GET'),
            (string)($server['REQUEST_URI'] ?? '/'),
            $body, self::headersFromServer($server), $server,
            $_GET,$_POST,$_COOKIE,$_FILES,
        );
    }

    /** @internal Only called with the engine's canonical ingress metadata. */
    public static function fromNative(string $method,string $uri,string $body,array $headers,array $server): self
    {
        if (($server['REQUEST_METHOD'] ?? null) !== $method ||
            ($server['REQUEST_URI'] ?? null) !== $uri) {
            throw new \RuntimeException('Invalid Tensekai request metadata');
        }
        if ($headers === []) $headers = self::headersFromServer($server);
        foreach ($headers as $pair) {
            if (!is_array($pair) || count($pair)!==2 || !is_string($pair[0]??null) || !is_string($pair[1]??null))
                throw new \RuntimeException('Invalid Tensekai header vector');
        }
        $query=[];$form=[];$files=[];$cookies=[];
        $rawQuery=(string)($server['QUERY_STRING']??'');
        if ($rawQuery!=='') parse_str($rawQuery,$query);
        $type=strtolower(trim(explode(';',(string)($server['CONTENT_TYPE']??''),2)[0]));
        if (str_starts_with($type,'multipart/') && $type!=='multipart/form-data')
            throw new RequestException(415,'Unsupported multipart media type');
        if ($type==='multipart/form-data') {
            // request_parse_body is available from PHP 8.4. Older runtimes
            // keep stock Classic uploads; never hand-parse native bodies.
            if (!function_exists('request_parse_body') || !(new \ReflectionFunction('request_parse_body'))->isInternal())
                throw new RequestException(501,'Native multipart requires PHP 8.4 or newer');
            try { [$form,$files]=request_parse_body(); }
            catch (\RequestParseBodyException) { throw new RequestException(400,'Invalid multipart body'); }
            // The native parser owns and cleans uploaded temporary files.
            $body='';
        } elseif ($type==='application/x-www-form-urlencoded' &&
            in_array($method,['POST','PUT','PATCH','DELETE'],true)) {
            parse_str($body,$form);
        }
        $cookie=(string)($server['HTTP_COOKIE']??'');
        if ($cookie!=='') foreach (explode(';',$cookie) as $part) {
            $pair=explode('=',trim($part),2);
            if(count($pair)!==2||$pair[0]==='')continue;
            $name=str_replace(['.',' '],'_',rawurldecode($pair[0]));
            if(str_contains($name,'['))throw new RequestException(501,'Nested cookie names are unsupported in Isekai');
            if(!array_key_exists($name,$cookies))$cookies[$name]=rawurldecode($pair[1]);
        }
        return new self($method,$uri,$body,$headers,$server,$query,$form,$cookies,$files);
    }

    private static function headersFromServer(array $server): array
    {
        $out=[];
        foreach ($server as $key=>$value) {
            if (!is_string($key)||!is_scalar($value))continue;
            if (str_starts_with($key,'HTTP_')) $name=substr($key,5);
            elseif (in_array($key,['CONTENT_TYPE','CONTENT_LENGTH'],true)) $name=$key;
            else continue;
            $out[]=[strtolower(str_replace('_','-',$name)),(string)$value];
        }
        return $out;
    }

    /** Match PHP request_order; POST is populated only for POST requests. */
    public function installGlobals(): void
    {
        $_SERVER=$this->server;$_GET=$this->query;$_POST=$this->method==='POST'?$this->form:[];
        $_COOKIE=$this->cookies;$_FILES=$this->files;
        $order=ini_get('request_order')?:ini_get('variables_order');
        if($order==='GP'){
            $_REQUEST=$_POST===[]?$_GET:($_GET===[]?$_POST:array_replace_recursive($_GET,$_POST));
            return;
        }
        $_REQUEST=[];
        foreach(str_split($order) as $source){
            $values=match($source){'G'=>$_GET,'P'=>$_POST,'C'=>$_COOKIE,default=>[]};
            if($values!==[])$_REQUEST=$_REQUEST===[]?$values:array_replace_recursive($_REQUEST,$values);
        }
    }
}
