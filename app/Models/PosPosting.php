<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['inventory_record_id', 'submission_token', 'action', 'value', 'note'])]
class PosPosting extends Model
{
    public const UPDATED_AT = null;
}
