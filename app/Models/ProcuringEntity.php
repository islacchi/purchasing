<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProcuringEntity extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'name',
        'type',
        'address',
        'contact_person',
        'contact_no',
        'email',
    ];

    /**
     * Projects awarded to this procuring entity.
     */
    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }
}
