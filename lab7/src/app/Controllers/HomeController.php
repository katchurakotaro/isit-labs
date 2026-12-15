<?php
declare(strict_types=1);
namespace App\Controllers;

final class HomeController extends Controller
{
    public function index(): void
    {
        $data = $this->store->read();
        $counts = array_count_values(array_column($data['schedule'], 'status'));
        view('home', ['title' => 'Главная', 'counts' => $counts, 'total' => count($data['classes']), 'trainers' => count($data['trainers'])]);
    }
}
