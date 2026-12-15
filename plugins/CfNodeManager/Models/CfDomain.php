<?php

namespace Plugin\CfNodeManager\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CfDomain extends Model
{
    protected $table = 'cf_domains';

    protected $guarded = ['id'];

    protected $hidden = ['worker_admin_ciphertext'];

    protected $casts = [
        'group_ids' => 'array',
        'enabled' => 'boolean',
        'deployed_at' => 'datetime',
        'last_verified_at' => 'datetime',
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(CfAccount::class, 'account_id');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(CfDeployLog::class, 'cf_domain_id');
    }
}
