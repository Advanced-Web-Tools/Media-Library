<?php
namespace MediaLibrary\collections;
use model\{Model, ModelCollection};
use object\ObjectCollection;

/** A bounded collection: the base framework constructor otherwise selects the whole table. */
final class ModelPage extends ModelCollection
{
    public function __construct(private Model $prototype, int $limit, int $offset)
    {
        \database\DatabaseManager::__construct();
        $this->useConnectionFrom($prototype);
        $this->obCollection = (new ObjectCollection())->setKey('id')->setStrictType(Model::class);
        foreach ($prototype->getModels($limit, $offset) as $model) $this->obCollection->add($model);
    }
    public function getModel(): string { return $this->prototype::class; }
}
