<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Support\Tenancy\Tenancy;
use Illuminate\Notifications\DatabaseNotification;

/**
 * In-app notification, stored with Laravel's database-notification schema
 * (`notifications` table) so `$user->notify(...)` works out of the box.
 *
 * Title and message are kept in the JSON `data` column; `read_at` NULL means
 * unread. The `unread()` / `read()` scopes come from DatabaseNotification.
 *
 * @property array<string, mixed> $data
 */
class Notification extends DatabaseNotification
{
    use BelongsToOrganization;

    protected function casts(): array
    {
        return [
            'data' => 'array',
            'read_at' => 'datetime',
        ];
    }

    public function getTitleAttribute(): ?string
    {
        return $this->data['title'] ?? null;
    }

    public function getMessageAttribute(): ?string
    {
        return $this->data['message'] ?? null;
    }

    public static function tenancy(): Tenancy
    {
        return Tenancy::Personal;
    }
}
