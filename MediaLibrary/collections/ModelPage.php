<?php

namespace MediaLibrary\collections;

use dbms\facade\DataBase;
use model\{Model, ModelCollection};
use object\ObjectCollection;

final class ModelPage extends ModelCollection
{
    public function __construct(private Model $prototype, int $limit, int $offset, DataBase $database = new DataBase())
    {
        $this->obCollection = (new ObjectCollection())->setKey('id')->setStrictType(Model::class);
        foreach ($database->source($prototype->source)->limit($limit, $offset)->get() as $row) {
            $model = clone $prototype;
            $model->useDatabase($database)->fromArray($row);
            $model->setSelectorValue($row[$model->selectorField] ?? null);
            $this->obCollection->add($model);
        }
    }

    public function getModel(): string { return $this->prototype::class; }
}
