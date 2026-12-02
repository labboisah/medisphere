<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KernelBridgeEntitlementCatalog extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'catalog' => 'array',
            'published_at' => 'datetime',
        ];
    }
}
