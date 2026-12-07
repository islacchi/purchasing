<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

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
}
