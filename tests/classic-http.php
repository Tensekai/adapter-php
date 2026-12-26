<?php
declare(strict_types=1);
use Tensekai\Adapters\Php\{Php,Request,Response};
require_once dirname(__DIR__).'/vendor/autoload.php';
$bootstrap=static function(){return ['neutral'=>42];};
$handler=static function($app,Request $request):Response{
    if($request->path()==='/stream'){
        return Response::streamed(static function(){echo "data: first\n\n";flush();usleep(100000);echo "data: last\n\n";},[['Content-Type','text/event-stream']]);
    }
    if($request->path()==='/cookies')return new Response(201,[['Set-Cookie','a=1'],['Set-Cookie','b=2']],'ok');
    if($request->path()==='/head')return Response::text('body');
    return Response::json(['neutral'=>$app['neutral'],'query'=>$request->query,'form'=>$request->form,'cookie'=>$request->cookies,'header'=>$request->header('x-test')]);
};
if(Php::serve($bootstrap,$handler))return;
