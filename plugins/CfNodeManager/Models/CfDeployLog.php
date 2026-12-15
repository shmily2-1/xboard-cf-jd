<?php

namespace Plugin\CfNodeManager\Models;

use Illuminate\Database\Eloquent\Model;

class CfDeployLog extends Model
{
    protected $table = 'cf_deploy_logs';

    protected $guarded = ['id'];
}
