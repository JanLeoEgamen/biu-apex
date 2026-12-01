<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Setting;
use App\Support\MergePoint;
use App\Support\ScheduledSyncs;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class SystemConfigurationController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:view system configuration', only: ['index']),
            new Middleware('permission:edit system configuration', only: ['update']),
        ];
    }

    public function index(): View
    {
        return view('system-configuration.index', [
            'scheduledSyncs' => ScheduledSyncs::allowed(),
            'testMode' => MergePoint::testMode(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            // No SVG on purpose: it can carry scripts and would be served from our own origin.
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:1024'],
            'remove_logo' => ['boolean'],
            'scheduled_syncs' => ['boolean'],
            'test_mode' => ['boolean'],
        ]);

        // An unticked box sends nothing, which means off.
        $values = ['name' => $validated['name'], ScheduledSyncs::SETTING => $request->boolean('scheduled_syncs') ? '1' : '0'];
        $before = Setting::values();
        $oldLogo = $before['logo'] ?? null;

        // Only when the form sends it: a request without the field must never switch live runs on.
        if ($request->has('test_mode')) {
            $values['test_mode'] = $request->boolean('test_mode') ? '1' : '0';
        }

        if ($request->hasFile('logo')) {
            // A failed write returns false; stop before the old logo is thrown away.
            $values['logo'] = $request->file('logo')->store('logos', 'public') ?: abort(500, 'The logo could not be saved.');
        } elseif ($request->boolean('remove_logo')) {
            $values['logo'] = null;
        }

        Setting::put($values);

        if ($changes = AuditLog::diff($before, Setting::values())) {
            AuditLog::record('Changed the system configuration', changes: $changes);
        }

        if ($oldLogo && array_key_exists('logo', $values)) {
            Storage::disk('public')->delete($oldLogo);
        }

        return to_route('system-configuration.index')->with('status', 'system-configuration-updated');
    }
}
