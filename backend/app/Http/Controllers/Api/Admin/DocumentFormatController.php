<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\DocumentFormat;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;

/** Administrator only: edit the wording and options of the printed documents. Everyone reads them through /api/meta. */
class DocumentFormatController extends Controller
{
    /**
     * PUT /api/admin/document-formats/{key}
     * `settings` is sent as one JSON string, so a field that was cleared on purpose (an empty string) is kept as empty
     * and not turned into null by the request middleware.
     */
    public function update(Request $request, string $key)
    {
        abort_unless(array_key_exists($key, DocumentFormat::FIELDS), 404);

        $raw = json_decode((string) $request->input('settings'), true);
        if (! is_array($raw)) {
            return response()->json(['message' => 'The settings are not valid.'], 422);
        }

        $fields = DocumentFormat::FIELDS[$key];
        $rules = [];
        foreach ($fields as $field => $type) {
            $rules[$field] = match ($type) {
                'bool' => ['boolean'],
                'rows' => ['integer', 'between:1,6'],
                'long' => ['string', 'max:1000'],
                default => ['string', 'max:200'],
            };
        }
        $clean = Validator::make(Arr::only($raw, array_keys($fields)), $rules)->validate();

        // booleans and numbers are stored as such
        foreach ($clean as $field => $value) {
            $clean[$field] = match ($fields[$field]) {
                'bool' => (bool) $value,
                'rows' => (int) $value,
                default => $value,
            };
        }

        DocumentFormat::updateOrCreate(['key' => $key], ['settings' => $clean, 'updated_by' => $request->user()->entity_no]);

        return response()->json(['key' => $key, 'settings' => $clean]);
    }

    /** DELETE /api/admin/document-formats/{key}: back to the built-in format. */
    public function destroy(string $key)
    {
        abort_unless(array_key_exists($key, DocumentFormat::FIELDS), 404);
        DocumentFormat::where('key', $key)->delete();

        return response()->json(['message' => 'The built-in format is back.']);
    }
}
