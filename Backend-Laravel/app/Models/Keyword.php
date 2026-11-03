<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['word'])]
class Keyword extends Model
{
    public function records(): BelongsToMany
    {
        return $this->belongsToMany(Record::class, 'record_keywords')->withPivot('weight');
    }
}
