<?php

namespace App\Support;

use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class AuditLogger
{
    /** Fire-and-forget audit trail write — never blocks or fails the request. */
    public static function log(Request $request, string $action, string $resourceType, $resourceId = null, array $metadata = []): void
    {
        try {
            AuditLog::create([
                'user_id' => $request->user()?->id,
                'action' => $action,
                'resource_type' => $resourceType,
                'resource_id' => $resourceId === null ? '' : (string) $resourceId,
                'ip_address' => $request->ip(),
                'metadata' => $metadata,
            ]);
        } catch (\Throwable $e) {
            Log::error('ثبت گزارش ممیزی ناموفق بود: '.$e->getMessage());
        }
    }
}
