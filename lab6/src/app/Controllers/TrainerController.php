<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Models\ClassRepository;

final class TrainerController extends Controller
{
    public function index(): void
    {
        view('trainers/index', ['title' => 'Тренеры', 'trainers' => $this->store->read()['trainers']]);
    }

    public function show(string $id): void
    {
        $data = $this->store->read();
        $trainer = ClassRepository::findBy($data['trainers'], 'id', $this->id($id));
        if (!$trainer) notFound();
        $items = (new ClassRepository($this->store))->all();
        $items = array_filter($items, fn($item) => $item['trainerId'] === $trainer['id'] && (profile() !== 'trainer' || $trainer['id'] === 2));
        view('trainers/show', ['title' => $trainer['name'], 'trainer' => $trainer, 'items' => $items]);
    }
}
