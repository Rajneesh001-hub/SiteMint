<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AppController as C;
Route::get('/api/session',[C::class,'session']);
Route::post('/api/auth/{action}',[C::class,'auth'])->whereIn('action',['login','register','logout'])->middleware('throttle:10,1');
Route::get('/api/public/{slug}',[C::class,'publicData']);
Route::post('/api/barista',[C::class,'barista'])->middleware('throttle:12,1');
Route::get('/media/{media}',[C::class,'media']);
Route::middleware('auth')->prefix('api')->group(function(){
 Route::get('/businesses',[C::class,'index']);Route::post('/businesses',[C::class,'create'])->middleware('throttle:15,1');
 Route::get('/businesses/{business}',[C::class,'show']);Route::delete('/businesses/{business}',[C::class,'delete']);
 foreach(['process','identity','fact','save','brief','regenerate','publish','unpublish','upload'] as $action)Route::post('/businesses/{business}/'.$action,[C::class,$action])->middleware('throttle:30,1');
 Route::post('/businesses/{business}/conflicts/{conflict}',[C::class,'resolve']);
 Route::post('/businesses/{business}/sources/{source}',[C::class,'source']);Route::delete('/businesses/{business}/sources/{source}',[C::class,'removeSource']);
});
Route::get('/site/{slug}',[C::class,'publicPage']);
Route::get('/login',fn()=>view('app'))->name('login');
Route::get('/{path?}',fn()=>view('app'))->where('path','(?!api|media|site|build).*');
