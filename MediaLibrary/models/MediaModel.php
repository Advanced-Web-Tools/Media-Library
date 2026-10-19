<?php
namespace MediaLibrary\models;
use model\Model;

abstract class MediaModel extends Model
{
    public ?int $id = null;
    public ?int $admin_id = null;

    public function __construct(?int $id = null, private bool $loadRelations = true)
    {
        parent::__construct();
        $this->model_source = $this->tableName();
        $this->selectByID($id);
    }

    public function loadWith(array $row): void { if ($this->loadRelations) parent::loadWith($row); }
    public function loadBelongsTo(array $row): void { if ($this->loadRelations) parent::loadBelongsTo($row); }
    public function loadHasMany(array $row): void { if ($this->loadRelations) parent::loadHasMany($row); }

    abstract protected function tableName(): string;
}
