<?php

namespace MediaLibrary\models;

use dbms\facade\DataBase;
use dbms\query\Filter;
use model\Model;

abstract class MediaModel extends Model
{
    public ?int $id = null;
    public ?int $admin_id = null;

    public function __construct(?int $id = null, protected readonly bool $loadRelations = true, ?DataBase $database = null)
    {
        parent::__construct($id, $this->tableName(), database: $database);
    }

    public function useConnectionFrom(self $model): static
    {
        return $this->useDatabase($model->db);
    }

    public function existsInDatabase(): bool
    {
        return $this->selectorValue !== null;
    }

    public function findBy(array $values): array
    {
        $conditions = [];
        foreach ($values as $field => $value) {
            $conditions[] = $value === null ? Filter::isNull($field) : Filter::eq($field, $value);
        }
        $query = $this->db->source($this->source);
        if ($conditions !== []) {
            $query = $query->where(Filter::allOf(...$conditions));
        }
        return array_map(function (array $row): static {
            $record = new static(loadRelations: $this->loadRelations, database: $this->db);
            $record->fromArray($row);
            $record->setSelectorValue($row['id']);
            return $record;
        }, $query->get());
    }

    public function transaction(callable $callback): mixed
    {
        return $this->db->transaction($callback);
    }

    protected function relation(string $class, ?int $id): ?Model
    {
        if ($id === null || !$this->loadRelations) {
            return null;
        }
        $model = is_subclass_of($class, self::class)
            ? new $class($id, database: $this->db)
            : new $class($id, $this->db);
        return $model->selectorValue === null ? null : $model;
    }

    protected function persistenceAttributes(): array
    {
        $attributes = [];
        foreach ($this->writableAttributes() as $name) {
            $attributes[$name] = $this->{$name};
        }
        return $attributes;
    }

    abstract protected function tableName(): string;
    abstract protected function writableAttributes(): ?array;
}
