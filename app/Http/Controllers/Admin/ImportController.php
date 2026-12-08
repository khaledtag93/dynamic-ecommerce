<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ImportJob;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ImportController extends Controller
{
    public function index(Request $request)
    {
        $jobs = ImportJob::latest('id')->paginate(20)->withQueryString();

        if ($request->header('X-Live-List') === '1') {
            return response()->view('admin.imports._results', compact('jobs'));
        }

        $stats = [
            'total' => ImportJob::count(),
            'draft' => ImportJob::where('status', 'draft')->count(),
            'named_files' => ImportJob::whereNotNull('file_name')->where('file_name', '!=', '')->count(),
        ];

        return view('admin.imports.index', compact('jobs', 'stats'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(['products', 'customers', 'orders'])],
            'file_name' => ['nullable', 'string', 'max:255'],
            'column_mapping' => ['nullable', 'string', 'max:16000'],
        ]);

        $mapping = null;
        if (filled($data['column_mapping'] ?? null)) {
            $decoded = json_decode($data['column_mapping']);
            if (! $decoded instanceof \stdClass || json_last_error() !== JSON_ERROR_NONE) {
                throw ValidationException::withMessages(['column_mapping' => __('Enter a JSON object mapping fields to source column names.')]);
            }
            $mapping = (array) $decoded;
            foreach ($mapping as $field => $column) {
                if (trim((string) $field) === '' || ! is_string($column) || trim($column) === ''
                    || mb_strlen((string) $field) > 255 || mb_strlen($column) > 255) {
                    throw ValidationException::withMessages(['column_mapping' => __('Enter a JSON object mapping fields to source column names.')]);
                }
            }
        }

        ImportJob::create([
            'type' => $data['type'],
            'file_name' => $data['file_name'] ?? null,
            'status' => 'draft',
            'column_mapping' => $mapping,
            'meta' => ['future_ready' => true],
        ]);

        return back()->with('success', __('Import job draft created successfully.'));
    }
}
