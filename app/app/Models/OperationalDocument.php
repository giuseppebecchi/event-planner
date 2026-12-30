<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OperationalDocument extends Model
{
    protected $fillable = ['title', 'version', 'content'];
}
