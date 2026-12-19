<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Json;
use App\Core\Events;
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
        $this->event('created',$row['id'],array_keys($fields));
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
        $this->event('updated',$id,array_keys($fields));
        if (static::RESOURCE === 'trainers') \App\Jobs\Jobs::dispatch('search_index',['trainer_id'=>$id]);
        jsonResponse($row);
    }

    public function delete(string $id): void
    {
        requireRole('admin');
        $id=$this->id($id);
        $this->repository()->delete($id);
        $this->invalidateTrainerData();
        $this->event('deleted',$id,[]);
        jsonResponse(null, 204);
    }

    private function event(string $action,int $id,array $fields): void
    {
        $entity = static::RESOURCE === 'trainers' ? 'trainer' : 'client';
        Events::log($entity . '_' . $action,'Операция с ' . $entity,
            ['entity_type'=>$entity,'entity_id'=>$id,'details'=>['fields'=>$fields]]);
    }

    private function invalidateTrainerData(): void
    {
        if (static::RESOURCE === 'trainers') ReadCache::trainersChanged();
    }
}
