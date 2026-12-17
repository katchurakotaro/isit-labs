<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Json;
use App\Models\PeopleRepository;
use App\Models\ReadCache;

abstract class PeopleApiController extends ApiController
{
    protected const RESOURCE = '';
    abstract protected function rules(): array;

    protected function repository(): PeopleRepository { return new PeopleRepository(static::RESOURCE); }

    public function index(): void
    {
        $this->readAccess();
        $this->replyList(static::RESOURCE === 'trainers' ? ReadCache::trainers() : $this->repository()->all());
    }

    public function show(string $id): void { $this->readAccess(); jsonResponse($this->repository()->find($this->id($id))); }

    private function readAccess(): void
    {
        if (static::RESOURCE === 'clients') requireRole('admin');
    }

    public function store(): void
    {
        requireRole('admin');
        $fields = $this->fields(Json::object(), $this->rules());
        $row = $this->repository()->save($fields, null);
        $this->invalidateTrainerData();
        header('Location: ' . route('api.' . static::RESOURCE . '.show', ['id' => $row['id']]));
        jsonResponse($row, 201);
    }

    public function update(string $id): void
    {
        requireRole('admin');
        $id = $this->id($id);
        $partial = $_SERVER['REQUEST_METHOD'] === 'PATCH';
        $fields = $this->fields(Json::object(), $this->rules(), $partial);
        $row = $this->repository()->save($fields, $id);
        $this->invalidateTrainerData();
        jsonResponse($row);
    }

    public function delete(string $id): void
    {
        requireRole('admin');
        $this->repository()->delete($this->id($id));
        $this->invalidateTrainerData();
        jsonResponse(null, 204);
    }

    private function invalidateTrainerData(): void
    {
        if (static::RESOURCE === 'trainers') ReadCache::trainersChanged();
    }
}
