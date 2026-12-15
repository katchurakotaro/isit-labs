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

