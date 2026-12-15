<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Json;
use App\Models\PeopleRepository;

abstract class PeopleApiController extends ApiController
{
    protected const RESOURCE = '';
    abstract protected function rules(): array;

    protected function repository(): PeopleRepository { return new PeopleRepository(static::RESOURCE); }

    public function index(): void { $this->replyList($this->repository()->all()); }

    public function show(string $id): void { jsonResponse($this->repository()->find($this->id($id))); }

    public function store(): void
    {
        $fields = $this->fields(Json::object(), $this->rules());
        $row = $this->repository()->save($fields, null);
        header('Location: ' . route('api.' . static::RESOURCE . '.show', ['id' => $row['id']]));
        jsonResponse($row, 201);
    }

    public function update(string $id): void
    {
        $id = $this->id($id);
        $partial = $_SERVER['REQUEST_METHOD'] === 'PATCH';
        $fields = $this->fields(Json::object(), $this->rules(), $partial);
        jsonResponse($this->repository()->save($fields, $id, $partial));
    }

    public function delete(string $id): void
    {
        $this->repository()->delete($this->id($id));
        jsonResponse(null, 204);
    }
}
