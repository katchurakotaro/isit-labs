<?php
declare(strict_types=1);

use App\Controllers\Api\{ClassApiController, TrainerApiController, ClientApiController};

foreach ([
    'classes' => ClassApiController::class,
    'trainers' => TrainerApiController::class,
    'clients' => ClientApiController::class,
] as $resource => $controller) {
    $base = '/api/' . $resource;
    $name = 'api.' . $resource;
    $router->get($base, [$controller, 'index'], $name . '.index');
    $router->get($base . '/{id}', [$controller, 'show'], $name . '.show');
    $router->post($base, [$controller, 'store'], $name . '.store');
    $router->add('PUT', $base . '/{id}', [$controller, 'update'], $name . '.put');
    $router->add('PATCH', $base . '/{id}', [$controller, 'update'], $name . '.patch');
    $router->add('DELETE', $base . '/{id}', [$controller, 'delete'], $name . '.delete');
}
$router->get('/api/trainers/{id}/classes', [TrainerApiController::class, 'classes'], 'api.trainers.classes');
$router->get('/api/schedule', [ClassApiController::class, 'index'], 'api.schedule');


$router->post('/api/auth/login', [App\Controllers\Api\AuthController::class,'login'], 'auth.login');
$router->get('/api/auth/me', [App\Controllers\Api\AuthController::class,'me'], 'auth.me');
$router->post('/api/auth/logout', [App\Controllers\Api\AuthController::class,'logout'], 'auth.logout');
$router->get('/api/trainer/classes', [ClassApiController::class,'mine'], 'trainer.mine');
$router->get('/api/trainer/classes/{id}/participants', [App\Controllers\Api\BookingController::class,'participants'], 'trainer.participants');
$router->get('/api/memberships/me', [App\Controllers\Api\BookingController::class,'membership'], 'memberships.me');
$router->get('/api/bookings/me', [App\Controllers\Api\BookingController::class,'mine'], 'bookings.me');
$router->post('/api/classes/{id}/book', [App\Controllers\Api\BookingController::class,'book'], 'booking.create');
$router->add('DELETE','/api/classes/{id}/book', [App\Controllers\Api\BookingController::class,'cancel'], 'booking.cancel');


$async = App\Controllers\Api\AsyncController::class;
$router->get('/api/notifications', [$async,'notifications'], 'notifications');
$router->post('/api/reports', [$async,'create'], 'reports.create');
$router->get('/api/reports/{id}', [$async,'show'], 'reports.show');
$router->get('/api/reports/{id}/download', [$async,'download'], 'reports.download');
$router->get('/api/queue/stats', [$async,'stats'], 'queue.stats');

$events = App\Controllers\Api\EventApiController::class;
$router->get('/api/events',[$events,'index'],'events.index');
$router->get('/api/debug/error',[$events,'debug'],'events.debug');

$router->get('/api/search',[App\Controllers\Api\SearchApiController::class,'index'],'search.index');

$ai=App\Controllers\Api\AiApiController::class;
$router->post('/api/classes/{id}/ai/summary',[$ai,'summary'],'ai.summary');
$router->post('/api/classes/{id}/ai/classify',[$ai,'classify'],'ai.classify');
$router->post('/api/classes/{id}/ai/preparation',[$ai,'preparation'],'ai.preparation');
$router->post('/api/ai/describe',[$ai,'describe'],'ai.describe');
$router->post('/api/ai/ask',[$ai,'ask'],'ai.ask');
$router->post('/api/trainers/{id}/ai/summary',[$ai,'createScheduleSummary'],'ai.schedule');
$router->get('/api/ai/jobs/{id}',[$ai,'showJob'],'ai.job');
$router->get('/api/ai/status',[$ai,'status'],'ai.status');
