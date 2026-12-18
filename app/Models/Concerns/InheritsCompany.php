<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

/**
 * El registro toma la empresa de su padre, y no se puede guardar si son de empresas distintas.
 */
trait InheritsCompany
{
    /** Nombre de la relación con el registro del que depende (grupo, publicación...). */
    abstract protected function companyRelation(): string;

    protected static function bootInheritsCompany(): void
    {
        static::saving(function (self $model) {
            $name = $model->companyRelation();
            $relation = $model->{$name}();

            $columns = ['org_company_id', $relation->getForeignKeyName()];
            if ($relation instanceof MorphTo) {
                $columns[] = $relation->getMorphType();
            }

            if (! $model->isDirty($columns)) {
                return;
            }

            // La relación pudo quedar cargada con el padre anterior (o con null): se lee de nuevo
            $parent = $model->unsetRelation($name)->{$name};

            if (! $parent) {
                return;
            }

            $model->org_company_id ??= $parent->org_company_id;

            if ((int) $model->org_company_id !== (int) $parent->org_company_id) {
                throw new LogicException(class_basename($model).' no puede pertenecer a una empresa distinta a la de su padre.');
            }
        });
    }
}
