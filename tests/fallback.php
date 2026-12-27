<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use Tensekai\Adapters\Php\{Php,Request,Response,RequestException};
function check(bool $condition,string $message):void {
    if(!$condition)throw new RuntimeException($message);
}
// A userland function is never a native registration capability.
function tensekai_snapshot_registration():bool {return true;}
function tensekai_snapshot_register(callable $handler,bool $canonical=false):bool {throw new RuntimeException('spoof accepted');}
$server=['REQUEST_METHOD'=>'POST','REQUEST_URI'=>'/test?x%5Ba%5D=1&x%5Bboth%5D=g','QUERY_STRING'=>'x%5Ba%5D=1&x%5Bboth%5D=g',
    'CONTENT_TYPE'=>'application/x-www-form-urlencoded','HTTP_COOKIE'=>'one=1; one=2; escaped=a%2Bb','HTTP_X_TEST'=>'hello'];
$r=Request::fromNative('POST',$server['REQUEST_URI'],'x%5Bb%5D=2&x%5Bboth%5D=p',[],$server);
check($r->query===['x'=>['a'=>'1','both'=>'g']],'query');
check($r->form===['x'=>['b'=>'2','both'=>'p']],'form');
check($r->cookies===['one'=>'1','escaped'=>'a+b'],'cookie first wins');
check($r->header('X-Test')==='hello'&&$r->path()==='/test','headers/path');
try{$r->method='GET';throw new Exception('request lost immutability');}catch(Error $e){}
$response=Response::text('immutable');
try{$response->body='changed';throw new Exception('response lost immutability');}catch(Error $e){}
if(PHP_VERSION_ID<80400){
    $multipart=$server;$multipart['CONTENT_TYPE']='multipart/form-data; boundary=fixture';
    try{Request::fromNative('POST',$multipart['REQUEST_URI'],'',[],$multipart);throw new Exception('unsupported multipart accepted');}
    catch(RequestException $e){check($e->status===501,'legacy native multipart refusal');}
}
$r->installGlobals();
if(ini_get('request_order')==='GP')check($_REQUEST===['x'=>['a'=>'1','both'=>'p','b'=>'2']],'GP merge excludes cookies');
try{Request::fromNative('GET',$server['REQUEST_URI'],'',[],$server);throw new Exception('metadata bypass');}catch(RuntimeException $e){check($e->getMessage()==='Invalid Tensekai request metadata','metadata mismatch');}
$bad=$server;$bad['HTTP_COOKIE']='nested[x]=1';
try{Request::fromNative('POST',$bad['REQUEST_URI'],'',[],$bad);throw new Exception('nested cookie accepted');}catch(RequestException $e){check($e->status===501,'nested cookie refusal');}
check(Response::normalize([201,[['Set-Cookie','a=1'],['Set-Cookie','b=2']],'ok'])->status===201,'tuple');
foreach([[['X-Test',"bad\r\nInjected: true"]],[['Connection','close']],[['Content-Length','2']]] as $badHeaders){
    try{new Response(200,$badHeaders,'a');throw new Exception('invalid header accepted');}catch(InvalidArgumentException){}
}
$_SERVER=['REQUEST_METHOD'=>'GET','REQUEST_URI'=>'/classic'];$_GET=$_POST=$_COOKIE=$_FILES=[];
$count=0;
ob_start();
Php::serve(static function()use(&$count){++$count;return ['hello'=>'world'];},static fn($app,Request $request)=>Response::json(['value'=>$app['hello'],'path'=>$request->path()]),static function(){throw new RuntimeException('neutral warmup must not fire in stock PHP');});
$body=ob_get_clean();
check($count===1&&$body==='{"value":"world","path":"\/classic"}','ordinary execution once');
echo "TENSEKAI_PHP_PACKAGE_FALLBACK_OK\n";
