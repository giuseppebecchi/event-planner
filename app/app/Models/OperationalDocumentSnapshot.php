<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OperationalDocumentSnapshot extends Model
{
    protected $fillable = ['fingerprint', 'slug', 'language', 'title', 'version', 'content'];
}
