<?php

namespace Webkul\Notification\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Webkul\Notification\Contracts\PushSubscription as PushSubscriptionContract;
use Webkul\User\Models\AdminProxy;

class PushSubscription extends Model implements PushSubscriptionContract
{
    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'push_subscriptions';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'admin_id',
        'endpoint',
        'endpoint_hash',
        'public_key',
        'auth_token',
        'content_encoding',
        'user_agent',
    ];

    /**
     * Get the admin user that owns the push subscription.
     */
    public function admin(): BelongsTo
    {
        return $this->belongsTo(AdminProxy::modelClass(), 'admin_id');
    }
}
