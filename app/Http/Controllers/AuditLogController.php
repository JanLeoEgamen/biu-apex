<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Yajra\DataTables\Facades\DataTables;

// Read only on purpose: there is no route that changes or deletes an entry.
class AuditLogController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:view audit logs', only: ['index']),
        ];
    }

    // Display the page, and the table feed for its AJAX request.
    public function index(Request $request)
    {
        if (! $request->ajax()) {
            return view('audit-logs.index');
        }

        return DataTables::query(AuditLog::feed())
            // The browser names the columns to search and sort; only these reach the SQL.
            ->whitelist(['id', 'actor', 'action', 'subject', 'ip'])
            ->editColumn('created_at', fn (object $entry) => Carbon::parse($entry->created_at)
                ->setTimezone(config('mergepoint.timezone'))->format('Y-m-d H:i:s'))
            ->addColumn('details', fn (object $entry) => $this->details($entry->changes))
            ->only(['created_at', 'actor', 'action', 'subject', 'details', 'ip'])
            // Built and escaped in details(); every other column is escaped by DataTables.
            ->rawColumns(['details'])
            ->toJson();
    }

    // One line per changed field.
    private function details(?string $json): string
    {
        $lines = [];

        foreach (json_decode($json ?? '[]', true) as $field => $change) {
            $text = isset($change['added'])
                ? implode(', ', [
                    ...array_map(fn (string $value) => "+ $value", $change['added']),
                    ...array_map(fn (string $value) => "− $value", $change['removed']),
                ])
                : ($change[0] ?? '—').' → '.($change[1] ?? '—');

            $lines[] = '<div><span class="font-semibold">'.e(str_replace('_', ' ', $field)).':</span> '.e($text).'</div>';
        }

        return implode('', $lines);
    }
}
