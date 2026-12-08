<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $name
 * @property string $token
 */
class DiningTable extends Model
{
    public $timestamps = false;

    protected $fillable = ['name', 'token'];
}
