<?php
declare(strict_types=1);
namespace Tensekai\Adapters\Php;

final class Response
{
    /** @var list<array{string,string}> */
    public readonly array $headers;

    /**
     * Ordered header pairs preserve repeated Set-Cookie and other fields.
     * Framing and connection headers belong to the HTTP server.
     */
    public function __construct(public readonly int $status=200,array $headers=[],
        public readonly string $body='',public readonly ?\Closure $stream=null)
    {
        if($status<200||$status>599)throw new \InvalidArgumentException('Invalid response status');
        if($stream!==null&&$body!=='')throw new \InvalidArgumentException('A response cannot be buffered and streamed');
        $validated=[];
        foreach($headers as $pair){
            if(!is_array($pair)||count($pair)!==2||!is_string($pair[0]??null)||!is_string($pair[1]??null))
                throw new \InvalidArgumentException('Expected an ordered pair of header strings');
            [$name,$value]=$pair;
            if(!preg_match("/^[!#$%&'*+.^_~0-9A-Za-z\x60|-]+$/D",$name)||
                strpbrk($value,"\r\n\0")!==false||
                in_array(strtolower($name),['connection','transfer-encoding','content-length','keep-alive','proxy-connection','upgrade','te','trailer'],true))
                throw new \InvalidArgumentException('Invalid or transport-owned response header');
            $validated[]=[$name,$value];
        }
        $this->headers=$validated;
    }

    public static function json(mixed $data,int $status=200,array $headers=[]): self
    {
        return new self($status,[['Content-Type','application/json'],...$headers],
            json_encode($data,JSON_THROW_ON_ERROR));
    }

    public static function text(string $body,int $status=200,array $headers=[]): self
    {
        return new self($status,[['Content-Type','text/plain; charset=utf-8'],...$headers],$body);
    }

    public static function html(string $body,int $status=200,array $headers=[]): self
    {
        return new self($status,[['Content-Type','text/html; charset=utf-8'],...$headers],$body);
    }

    /** The callback emits chunks using echo/flush, once and only after commitment. */
    public static function streamed(callable $callback,array $headers=[],int $status=200): self
    {
        return new self($status,$headers,'',\Closure::fromCallable($callback));
    }

    public static function normalize(mixed $value): self
    {
        if($value instanceof self)return $value;
        if(is_string($value))return self::text($value);
        if(is_array($value)&&count($value)===3&&is_int($value[0]??null)&&
            is_array($value[1]??null)&&is_string($value[2]??null))
            return new self($value[0],$value[1],$value[2]);
        throw new \UnexpectedValueException('A handler must return Response, string, or [status, headers, body]');
    }
}
