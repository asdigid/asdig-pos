<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['name', 'email', 'phone', 'company', 'address', 'notes', 'profile'])]
class Customer extends Model
{
    use SoftDeletes;

    protected $casts = ['profile' => 'array'];
}
