<?php

namespace App\Http\Controllers\Web\Platform;

use App\Http\Controllers\Web\Concerns\RendersUnpaginatedLists;
use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Services\Organization\OrganizationAccountService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class OrganizationController extends Controller
{
    use RendersUnpaginatedLists;

    public function __construct(
        protected OrganizationAccountService $accounts,
    ) {}

    public function index(Request $request): View
    {
        $organizations = Organization::query()
            ->with('subscriptions.plan')
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->when($request->filled('type'), fn ($query) => $query->where('type', $request->string('type')))
            ->when($request->string('search')->isNotEmpty(), function ($query) use ($request) {
                $search = '%'.$request->string('search')->trim().'%';

                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', $search)
                        ->orWhere('slug', 'like', $search)
                        ->orWhere('contact_email', 'like', $search);
                });
            })
            ->orderByDesc('created_at');

        $organizations = $this->listResults($organizations);

        $stats = [
            'total' => Organization::query()->count(),
            'active' => Organization::query()->where('status', Organization::STATUS_ACTIVE)->count(),
            'pending' => Organization::query()->where('status', Organization::STATUS_PENDING)->count(),
            'suspended' => Organization::query()->where('status', Organization::STATUS_SUSPENDED)->count(),
        ];

        return view('platform.organizations.index', [
            'organizations' => $organizations,
            'stats' => $stats,
            'statuses' => Organization::statuses(),
            'types' => Organization::types(),
        ]);
    }

    public function show(Organization $organization): View
    {
        $organization->load(['subscriptions.plan', 'members.user', 'profile']);

        // Danh sách tài khoản quản trị của tổ chức (để Super Admin đặt lại mật khẩu).
        $accounts = $this->accounts->filterOrganizationAccounts(
            $this->accounts->listAccounts($organization)
        );

        return view('platform.organizations.show', [
            'organization' => $organization,
            'accounts' => $accounts,
        ]);
    }
}
