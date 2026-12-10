<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Announcement extends Model
{
    protected $fillable = ['request_key', 'admin_id', 'category', 'title', 'message'];
}
