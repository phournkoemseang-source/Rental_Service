<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A copy of an uploaded photo. The server's own disk is wiped whenever the host
 * restarts, so photos are kept here and put back on disk when first asked for.
 */
class StoredFile extends Model
{
    protected $fillable = ['path', 'mime', 'data'];

    protected $hidden = ['data'];
}
