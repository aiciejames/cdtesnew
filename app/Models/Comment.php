<?php

namespace App\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Comment extends Model
{
    protected $table = 'comments';
    protected $guarded = [];


    public function users(): HasMany
    {
        $this->hasMany(User::class, 'user_id');
    }
}
