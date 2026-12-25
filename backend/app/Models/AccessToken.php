<?php

namespace App\Models;

use Laravel\Sanctum\PersonalAccessToken;

/** Notes "last used" at most every 10 minutes instead of writing to the database on every request. */
class AccessToken extends PersonalAccessToken
{
    protected $table = 'personal_access_tokens';

    public function save(array $options = [])
    {
        $last = $this->exists ? $this->getOriginal('last_used_at') : null;
        if ($last && array_keys($this->getDirty()) === ['last_used_at'] && $last->gt(now()->subMinutes(10))) {
            $this->syncOriginal();

            return true;
        }

        return parent::save($options);
    }
}
