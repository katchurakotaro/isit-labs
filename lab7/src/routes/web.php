<?php
use App\Controllers\{HomeController, ClassController, TrainerController, ProfileController};

$router->get('/', [HomeController::class, 'index'], 'home');
$router->get('/classes', [ClassController::class, 'index'], 'classes.index');
$router->get('/classes/create', [ClassController::class, 'create'], 'classes.create');
$router->post('/classes', [ClassController::class, 'store'], 'classes.store');
$router->get('/classes/{id}', [ClassController::class, 'show'], 'classes.show');
$router->get('/trainers', [TrainerController::class, 'index'], 'trainers.index');
$router->get('/trainers/{id}', [TrainerController::class, 'show'], 'trainers.show');
$router->get('/classes/{id}/edit', [ClassController::class, 'edit'], 'classes.edit');
$router->post('/classes/{id}/edit', [ClassController::class, 'update'], 'classes.update');
$router->post('/classes/{id}/delete', [ClassController::class, 'delete'], 'classes.delete');
$router->post('/classes/{id}/book', [ClassController::class, 'book'], 'classes.book');
$router->post('/classes/{id}/cancel', [ClassController::class, 'cancel'], 'classes.cancel');
$router->post('/profile', [ProfileController::class, 'select'], 'profile.select');
$router->get('/membership', [ProfileController::class, 'membership'], 'membership');
$router->get('/bookings', [ProfileController::class, 'bookings'], 'bookings');
