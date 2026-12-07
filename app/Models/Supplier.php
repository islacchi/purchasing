<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Supplier extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'name',
        'address',
        'contact_person',
        'contact_no',
        'email',
    ];
}
