<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Services\AppOptionsService;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SettingsController extends Controller
{
    public function __construct(
        protected AppOptionsService $optionsService
    ) {}

    public function index(): Response
    {
        return Inertia::render('Settings/Index', [
            'options' => $this->optionsService->all(),
            'productCategories' => Category::orderBy('name')->get(),
        ]);
    }

    public function updateGroup(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'group' => 'required|string|in:'.implode(',', AppOptionsService::ALLOWED_GROUPS),
            'items' => 'required|array|min:1',
        ]);

        $updated = $this->optionsService->updateGroup($validated['group'], $validated['items']);

        AuditLogger::log(
            action: 'update',
            module: 'settings',
            description: "Updated custom option list: {$validated['group']}",
            newValues: ['count' => count($updated)]
        );

        return redirect()->back()->with('success', 'কাস্টম অপশন আপডেট হয়েছে।');
    }

    public function addItem(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'group' => 'required|string|in:'.implode(',', AppOptionsService::ALLOWED_GROUPS),
            'label' => 'required|string|max:80',
            'value' => 'nullable|string|max:80',
            'extra' => 'nullable|string|max:50',
        ]);

        $updated = $this->optionsService->addItem(
            group: $validated['group'],
            label: $validated['label'],
            value: $validated['value'] ?? null,
            extra: $validated['extra'] ?? null
        );

        AuditLogger::log(
            action: 'create',
            module: 'settings',
            description: "Added '{$validated['label']}' to {$validated['group']}"
        );

        if ($request->wantsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'success' => true,
                'group' => $validated['group'],
                'items' => $updated,
            ]);
        }

        return redirect()->back()->with('success', "'{$validated['label']}' যোগ করা হয়েছে।");
    }

    public function removeItem(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'group' => 'required|string|in:'.implode(',', AppOptionsService::ALLOWED_GROUPS),
            'identifier' => 'required|string|max:100',
        ]);

        $this->optionsService->removeItem($validated['group'], $validated['identifier']);

        AuditLogger::log(
            action: 'delete',
            module: 'settings',
            description: "Removed '{$validated['identifier']}' from {$validated['group']}"
        );

        return redirect()->back()->with('success', 'অপশনটি মুছে ফেলা হয়েছে।');
    }
}
