<?php

namespace App\Http\Middleware;

use App\Services\AppOptionsService;
use App\Services\EmployeeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        $options = [];
        try {
            $options = app(AppOptionsService::class)->all();
        } catch (\Throwable) {
            $options = app(AppOptionsService::class)->defaults();
        }

        $user = $request->user();
        $isVisitor = false;
        if ($user) {
            $isVisitor = $user->primary_role === 'visitor'
                || (! in_array($user->primary_role, ['owner', 'admin', 'manager', 'cashier', 'staff'], true) && $user->hasRole('visitor'));
        }

        $unmarkedCount = 0;
        if ($user) {
            $today = now()->toDateString();
            $unmarkedCount = (int) Cache::remember("rn_unmarked_staff_{$today}", 60, function () use ($today): int {
                return count(app(EmployeeService::class)->getMissingAttendanceAlerts($today));
            });
        }

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->primary_role,
                    'is_super_admin' => (bool) $user->is_super_admin,
                    'is_visitor' => $isVisitor,
                ] : null,
            ],
            'appOptions' => $options,
            'unmarked_staff_count' => $unmarkedCount,
            'flash' => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
                'info' => $request->session()->get('info'),
                'warning' => $request->session()->get('warning'),
            ],
        ];
    }
}
