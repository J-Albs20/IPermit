<?php
/**
 * Lets an inspector's photo of an establishment become its picture on the map and the sanitary permit.
 * Run from the folder that holds backend/ and frontend/:  php add_store_photo.php
 * Nothing is changed unless every expected line is found. Running it twice is safe.
 */

$controller = <<<'EOF'
<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Inspection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class EstablishmentPhotoController extends Controller
{
    /** POST /api/inspector/inspections/{id}/establishment-photo  (photo) */
    public function store(Request $request, string $id)
    {
        $request->validate(['photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048']]);

        // Only inspections assigned to this inspector.
        $inspection = Inspection::query()->byInspector($request->user()->personnel_id)->findOrFail($id);
        $est = $inspection->establishment;
        abort_if(! $est, 422, 'This inspection has no establishment.');

        $path = $request->file('photo')->store('logos', 'public');
        abort_if(! $path, 500, 'The photo could not be saved.');

        $old = $est->logo_path;
        $est->update(['logo_path' => $path]);
        if ($old) {
            Storage::disk('public')->delete($old);
        }

        return response()->json(['message' => 'Photo saved.', 'logo_url' => $est->logo_url]);
    }
}

EOF;

$routeBlock = <<<'EOF'

// Inspector's photo of the establishment
Route::middleware(['auth:sanctum', 'role:inspector'])->post(
    'inspector/inspections/{id}/establishment-photo',
    [\App\Http\Controllers\Api\Mobile\EstablishmentPhotoController::class, 'store']
)->where('id', 'IS-[0-9]{4}-[0-9]{6}');

EOF;

$routes = 'backend/routes/api.php';
$print = 'frontend/src/lib/print.js';
$map = 'frontend/src/pages/GisMap.jsx';
$problems = [];
$write = [];

foreach ([$routes, $print, $map] as $file) {
    if (!is_file($file)) {
        $problems[] = "Missing file: $file";
        continue;
    }
    $raw = file_get_contents($file);
    $crlf = str_contains($raw, "\r\n");
    $text = str_replace("\r\n", "\n", $raw);
    $before = $text;

    if ($file === $routes && !str_contains($text, 'EstablishmentPhotoController')) {
        $text = rtrim($text) . "\n" . str_replace("\r\n", "\n", $routeBlock);
    }
    if ($file === $print && !str_contains($text, 'pm-photo')) {
        $anchor = '<p class="pm-lbl">';
        if (substr_count($text, $anchor) !== 1) {
            $problems[] = "$file: permit layout line not found once";
        } else {
            $img = '${e.logo_url ? `<img class="pm-photo" src="${esc(e.logo_url)}" alt="" style="float:right;width:24mm;height:24mm;object-fit:cover;border:1px solid #555">` : \'\'}';
            $text = str_replace($anchor, $img . "\n  " . $anchor, $text);
        }
    }
    if ($file === $map && !str_contains($text, 'e.logo_url')) {
        if (!str_contains($text, 'e.photo_url')) {
            $problems[] = "$file: the popup picture line (e.photo_url) was not found";
        } else {
            $text = str_replace('e.photo_url', '(e.logo_url || e.photo_url)', $text);
        }
    }
    if ($text !== $before)
        $write[$file] = $crlf ? str_replace("\n", "\r\n", $text) : $text;
}

$target = 'backend/app/Http/Controllers/Api/Mobile/EstablishmentPhotoController.php';
if (!is_file($target))
    $write[$target] = $controller;

if ($problems) {
    echo "Nothing was changed.\n" . implode("\n", $problems) . "\n";
    exit(1);
}
foreach ($write as $file => $content) {
    file_put_contents($file, $content);
    echo "Updated: $file\n";
}
echo $write ? "Done.\n" : "Already installed.\n";