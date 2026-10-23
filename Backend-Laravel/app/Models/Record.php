<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * A research record (thesis, capstone or faculty publication) that belongs to a user (its author).
 * Fillable lists the columns that may be mass assigned with Record::create([...]).
 */
#[Fillable(['record', 'description', 'status', 'user_id'])]
class Record extends Model
{
    // Gives the model access to factories (used by seeders and tests).
    use HasFactory;
}
