<?php

namespace Plugin\CfNodeManager\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CfAccount extends Model
{
    protected $table = 'cf_accounts';

    protected $guarded = ['id'];

    protected $hidden = ['token_ciphertext'];

    protected $casts = [
        'token_expires_at' => 'datetime',
        'last_verified_at' => 'datetime',
    ];

    public function domains(): HasMany
    {
        return $this->hasMany(CfDomain::class, 'account_id');
    }
}
