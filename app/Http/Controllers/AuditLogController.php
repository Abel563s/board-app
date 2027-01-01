<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AuditLogController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('admin/audit-logs', [
            'logs' => ActivityLog::with('user:id,name,email')
                ->latest()
                ->paginate(50)
                ->withQueryString(),
        ]);
    }
}
