<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrgServiceCategory extends Model
{
    protected $fillable = [
        'org_company_id',
        'name',
        'slug',
        'icon',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function services()
    {
        return $this->hasMany(OrgService::class);
    }
}
