<?php

namespace App\Models;

use App\Models\DocumentTag;
use App\Models\ReleaseInfo;
use App\Models\TransactionLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Transaction extends Model
{
    protected $table = 'transactions';
    protected $guarded = [];


    public function transactionLogs(): HasMany
    {
        return $this->hasMany(TransactionLog::class);
    }

    public function tags(): BelongsToMany
    {
         return $this->belongsToMany(DocumentTag::class, 'document_with_tag', 'transaction_id', 'document_tag_id');
    }

    public function releaseInfos(): HasMany
    {
        return $this->hasMany(ReleaseInfo::class, 'transaction_id');
    }
}
