<?php

namespace App\Http\Controllers\App;

use App\Enums\Channel;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Leads\LeadImporter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LeadImportController extends Controller
{
    private const SAMPLE = [
        ['Name', 'Phone', 'Email', 'Channel', 'Destination', 'Travel date', 'Nights', 'Adults', 'Children', 'Hotel category', 'Budget per person', 'Notes'],
        ['Asha Verma', '+91 55500 12345', 'asha@example.com', 'WhatsApp', 'Bhutan', '2027-04-12', '5', '2', '1', '4 Star', '45000', 'Wants a vegetarian menu'],
        ['Rohan Mehta', '+91 55500 67890', '', 'Instagram', 'Goa', '2027-05-02', '3', '4', '0', '3 Star', '18000', ''],
    ];

    public function sample(): StreamedResponse
    {
        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            foreach (self::SAMPLE as $row) {
                fputcsv($out, $row, ',', '"', '');
            }
        }, 'leads-sample.csv', ['Content-Type' => 'text/csv']);
    }

    /** Reads the file and shows what will happen. Nothing is saved yet. */
    public function preview(Request $request, LeadImporter $importer): JsonResponse
    {
        $request->validate([
            'file' => ['required_without:text', 'nullable', 'file', 'max:5120', 'extensions:csv,txt,xlsx,xls'],
            'text' => ['required_without:file', 'nullable', 'string', 'max:500000'],
        ], ['file.required_without' => 'Choose a file or paste your rows.', 'text.required_without' => 'Choose a file or paste your rows.', 'file.extensions' => 'Use a CSV or Excel file.']);

        return response()->json($importer->preview($request->hasFile('file') ? $importer->rowsFromFile($request->file('file')) : $importer->rowsFromText($request->string('text'))));
    }

    public function store(Request $request, LeadImporter $importer): RedirectResponse
    {
        $data = $request->validate([
            'rows' => ['required', 'array', 'max:'.LeadImporter::MAX_ROWS],
            'rows.*.name' => ['required', 'string', 'max:120'],
            'rows.*.phone' => ['nullable', 'string', 'max:32'],
            'rows.*.email' => ['nullable', 'email', 'max:255'],
            'rows.*.channel' => ['required', Rule::enum(Channel::class)],
            'rows.*.source' => ['nullable', 'string', 'max:255'],
            'rows.*.destination' => ['nullable', 'string', 'max:120'],
            'rows.*.travel_date' => ['nullable', 'date'],
            'rows.*.nights' => ['nullable', 'integer', 'between:1,60'],
            'rows.*.adults' => ['nullable', 'integer', 'between:1,500'],
            'rows.*.children' => ['nullable', 'integer', 'between:0,200'],
            'rows.*.hotel_category' => ['nullable', 'string', 'max:40'],
            'rows.*.budget_per_person' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'rows.*.pickup' => ['nullable', 'string', 'max:120'],
            'rows.*.drop_off' => ['nullable', 'string', 'max:120'],
            'rows.*.language' => ['nullable', 'string', 'max:40'],
            'rows.*.notes' => ['nullable', 'string', 'max:2000'],
            'assigned_to' => ['nullable', Rule::exists('users', 'id')->where('agency_id', agency()->id)->where('is_active', true)],
            'skip_duplicates' => ['boolean'],
        ]);
        $result = $importer->import($data['rows'], isset($data['assigned_to']) ? User::query()->find($data['assigned_to']) : null, $data['skip_duplicates'] ?? true);

        return $this->done("{$result['made']} leads were added.".($result['skipped'] ? " {$result['skipped']} were already here and were left out." : ''));
    }
}
