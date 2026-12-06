<?php

namespace App\Http\Controllers\Web\Platform;

use App\Http\Controllers\Web\Concerns\RendersUnpaginatedLists;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class ActivityLogController extends Controller
{
    use RendersUnpaginatedLists;

    public function index(Request $request): View
    {
        $logs = ActivityLog::query()
            ->acrossOrganizations()
            ->when($request->filled('organization_id'), fn ($query) => $query->where('organization_id', $request->integer('organization_id')))
            ->when($request->filled('action'), fn ($query) => $query->where('action', 'like', '%'.$request->string('action')->trim().'%'))
            ->orderByDesc('created_at');

        $logs = $this->listResults($logs);

        return view('platform.logs.index', [
            'logs' => $logs,
        ]);
    }
}
