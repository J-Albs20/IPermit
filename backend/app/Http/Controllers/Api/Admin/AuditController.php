<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Administrator only: read the audit log. */
class AuditController extends Controller
{
    public function index(Request $request)
    {
        $f = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'action' => ['nullable', Rule::in(['created', 'updated', 'deleted', 'login', 'login_failed', 'password_changed'])],
            'type' => ['nullable', Rule::in(array_keys(Audit::TYPES))],
            'user_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'per_page' => ['nullable', 'integer', 'between:5,100'],
        ]);

        $page = AuditLog::query()
            ->when($f['q'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->where('summary', 'like', "%{$v}%")->orWhere('actor', 'like', "%{$v}%")->orWhere('subject_id', 'like', "%{$v}%")))
            ->when($f['action'] ?? null, fn ($q, $v) => $q->where('action', $v))
            ->when($f['type'] ?? null, fn ($q, $v) => $q->where('subject_type', $v))
            ->when($f['user_id'] ?? null, fn ($q, $v) => $q->where('user_id', $v))
            ->when($f['from'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', $v.' 00:00:00'))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->where('created_at', '<=', $v.' 23:59:59'))
            ->orderByDesc('id')
            ->paginate($f['per_page'] ?? 25);

        return response()->json($page);
    }
}
