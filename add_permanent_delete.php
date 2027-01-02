<?php
/**
 * Adds "Delete permanently" to Deleted items (admin only). Run the soft delete installers first.
 * From the folder that holds backend/ and frontend/:  php add_permanent_delete.php
 */
$controller = <<<'EOF'
<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Establishment;
use App\Models\HealthCard;
use App\Models\Inspection;
use App\Models\Permit;
use App\Models\SanitaryOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class EstablishmentPurgeController extends Controller
{
    public function destroy(int $id)
    {
        // Only something already in Deleted items can be removed for good.
        $est = Establishment::onlyTrashed()->findOrFail($id);
        $files = [$est->logo_path];

        DB::transaction(function () use ($est, &$files) {
            $permits = Permit::withoutGlobalScope('not_deleted')->where('establishment', $est->entity_no)->get();
            $ids = $permits->pluck('permit_id');

            SanitaryOrder::withoutGlobalScope('not_deleted')->where('establishment_id', $est->id)->get()->each->delete();

            foreach (Inspection::withoutGlobalScope('not_deleted')->whereIn('permit_id', $ids)->get() as $inspection) {
                $files = array_merge($files, $inspection->photos()->pluck('path')->all(), [$inspection->owner_signature_path]);
                $inspection->delete();
            }

            // Employees and their health certificates are kept.
            HealthCard::withoutGlobalScope('not_deleted')->whereIn('permit_id', $ids)->toBase()->update(['deleted_at' => null]);
            DB::table('employees')->where('establishment_id', $est->id)->update(['establishment_id' => null]);
            $permits->each->delete();
            $est->forceDelete();
        });

        try {
            Storage::disk('public')->delete(array_values(array_filter($files)));
        } catch (\Throwable $e) {
            report($e); // the records are already gone; leftover files are only logged
        }

        return response()->json(['message' => 'Deleted permanently.']);
    }
}

EOF;

$button = <<<'EOF'
import { useState } from 'react';
import api, { errorMessage } from '../lib/api';
import { Button, Input, useToast } from './ui';

export default function PurgeButton({ id, name, onDone }) {
  const toast = useToast();
  const [asking, setAsking] = useState(false);
  const [typed, setTyped] = useState('');
  const [busy, setBusy] = useState(false);

  const purge = async () => {
    setBusy(true);
    try {
      await api.delete(`/deleted-establishments/${id}`);
      toast('Deleted permanently.');
      onDone();
    } catch (x) {
      toast(errorMessage(x), 'error');
      setBusy(false);
    }
  };

  if (!asking) return <Button size="sm" variant="danger" onClick={() => setAsking(true)}>Delete permanently</Button>;

  return (
    <div className="w-full">
      <p className="mb-1 text-[13px]">This cannot be undone. Type <b>DELETE</b> to erase <b>{name}</b> and its records. Employees and health certificates are kept.</p>
      <div className="flex gap-2">
        <Input value={typed} onChange={(ev) => setTyped(ev.target.value)} aria-label="Type DELETE to confirm" placeholder="DELETE" autoComplete="off" />
        <Button size="sm" variant="secondary" disabled={busy} onClick={() => { setAsking(false); setTyped(''); }}>Cancel</Button>
        <Button size="sm" variant="danger" loading={busy} disabled={busy || typed.trim() !== 'DELETE'} onClick={purge}>Erase</Button>
      </div>
    </div>
  );
}

EOF;

$routeBlock = <<<'EOF'

// Permanent delete (admin only)
Route::middleware(['auth:sanctum', 'role:admin'])->delete('deleted-establishments/{id}', [\App\Http\Controllers\Api\EstablishmentPurgeController::class, 'destroy']);

EOF;

$migration = <<<'EOF'
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Lets an employee stay after the establishment is erased.
        Schema::table('employees', fn (Blueprint $t) => $t->unsignedBigInteger('establishment_id')->nullable()->change());
    }

    public function down(): void {}
};

EOF;

$routes = 'backend/routes/api.php';
$soft = 'frontend/src/components/SoftDelete.jsx';
foreach ([$routes, $soft, 'backend/app/Models/Concerns/HidesWithEstablishment.php'] as $f) {
    if (!is_file($f)) {
        echo "Nothing was changed.\nMissing file: $f (run the soft delete installers first)\n";
        exit(1);
    }
}
$r = file_get_contents($routes);
$s = file_get_contents($soft);
if (!str_contains($s, 'PurgeButton')) {
    $pattern = '/onClick=\{\(\) => restore\(e\.id\)\}>.*?<\/Button>/';
    if (preg_match_all($pattern, $s) !== 1) {
        echo "Nothing was changed.\nThe Restore button was not found in $soft\n";
        exit(1);
    }
    $s = preg_replace_callback($pattern, fn($m) => $m[0] . "\n                <PurgeButton id={e.id} name={e.business_name} onDone={() => setRows((list) => list.filter((x) => x.id !== e.id))} />", $s);
    $s = "import PurgeButton from './PurgeButton';\n" . str_replace('flex items-center justify-between gap-3', 'flex flex-wrap items-center justify-between gap-3', $s);
    file_put_contents($soft, $s);
}
if (!str_contains($r, 'EstablishmentPurgeController'))
    file_put_contents($routes, rtrim($r) . "\n" . $routeBlock);
file_put_contents('backend/app/Http/Controllers/Api/EstablishmentPurgeController.php', $controller);
file_put_contents('frontend/src/components/PurgeButton.jsx', $button);
file_put_contents('backend/database/migrations/2027_01_03_000001_keep_employees_after_delete.php', $migration);
echo "Done.\n";