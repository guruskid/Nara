<?php

namespace App\Services\Admin;

use App\Models\AdminActivityLog;
use App\Models\AdminUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

final class AuditService
{
    /**
     * @param  array<string, mixed>  $metadata
     */
    public function log(
        string $action,
        string $description,
        ?Model $subject = null,
        array $metadata = [],
        ?AdminUser $admin = null,
        ?Request $request = null,
    ): AdminActivityLog {
        $admin ??= auth('admin')->user();
        $request ??= request();

        return AdminActivityLog::create([
            'admin_user_id' => $admin?->id,
            'action' => $action,
            'subject_type' => $subject !== null ? $subject::class : null,
            'subject_id' => $subject?->getKey(),
            'description' => $description,
            'ip_address' => $request?->ip(),
            'user_agent' => mb_substr((string) $request?->userAgent(), 0, 1000),
            'metadata' => $metadata,
            'created_at' => now(),
        ]);
    }
}
