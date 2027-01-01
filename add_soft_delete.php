<?php
/**
 * Adds soft delete to establishments. Run from the project folder (the one holding backend/ and frontend/):
 *     php add_soft_delete.php
 * It checks every file first and changes nothing if any expected line is missing. Running it twice is safe.
 */

$edits = [
    'backend/app/Models/Establishment.php' => [
        ["class Establishment extends Model\n{\n", "class Establishment extends Model\n{\n    use \\Illuminate\\Database\\Eloquent\\SoftDeletes;\n\n"],
        // Old permits and inspections must still find a deleted business.
        ["static::query()->pluck('id', 'entity_no')", "static::withTrashed()->pluck('id', 'entity_no')"],
    ],
    'backend/app/Models/Permit.php' => [
        ["return \$this->belongsTo(Establishment::class, 'establishment', 'entity_no');", "return \$this->belongsTo(Establishment::class, 'establishment', 'entity_no')->withTrashed();"],
    ],
    'backend/app/Models/Inspection.php' => [
        ["return \$this->hasOneThrough(Establishment::class, Permit::class, 'permit_id', 'entity_no', 'permit_id', 'establishment');", "return \$this->hasOneThrough(Establishment::class, Permit::class, 'permit_id', 'entity_no', 'permit_id', 'establishment')->withTrashed();"],
    ],
    'backend/app/Models/HealthCard.php' => [
        ["return \$this->hasOneThrough(Establishment::class, Permit::class, 'permit_id', 'entity_no', 'permit_id', 'establishment');", "return \$this->hasOneThrough(Establishment::class, Permit::class, 'permit_id', 'entity_no', 'permit_id', 'establishment')->withTrashed();"],
    ],
    'backend/app/Http/Controllers/Api/PermitController.php' => [
        ["\$est = Establishment::where('entity_no', \$d['entity_no'])->first();\n", "\$est = Establishment::withTrashed()->where('entity_no', \$d['entity_no'])->first();\n        abort_if(\$est?->trashed(), 422, 'This establishment is in Deleted items. Ask an admin to restore it first.');\n"],
    ],
    'frontend/src/pages/EstablishmentDetails.jsx' => [
        ["from '../lib/api';\n", "from '../lib/api';\nimport { DeleteEstablishment } from '../components/SoftDelete';\n"],
        ["<Button variant=\"secondary\" icon={Pencil}", "<DeleteEstablishment id={e.id} name={e.business_name} />\n            <Button variant=\"secondary\" icon={Pencil}"],
    ],
    'frontend/src/pages/Permits.jsx' => [
        ["from '../lib/api';\n", "from '../lib/api';\nimport { DeletedEstablishments } from '../components/SoftDelete';\n"],
        ["actions={\n          <>\n", "actions={\n          <>\n            <DeletedEstablishments />\n"],
    ],
];

$new = [];

$new['backend/database/migrations/2027_01_01_000001_add_soft_deletes_to_establishments.php'] = <<<'EOF'
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('establishments', fn (Blueprint $table) => $table->softDeletes());
    }

    public function down(): void
    {
        Schema::table('establishments', fn (Blueprint $table) => $table->dropSoftDeletes());
    }
};

EOF;

$new['backend/app/Http/Controllers/Api/EstablishmentTrashController.php'] = <<<'EOF'
<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Establishment;

class EstablishmentTrashController extends Controller
{
    public function index()
    {
        return response()->json(Establishment::onlyTrashed()->orderByDesc('deleted_at')->get());
    }

    public function destroy(Establishment $establishment)
    {
        $establishment->delete(); // soft delete: only sets deleted_at

        return response()->json(['message' => 'Moved to Deleted items.']);
    }

    public function restore(int $id)
    {
        Establishment::onlyTrashed()->findOrFail($id)->restore();

        return response()->json(['message' => 'Restored.']);
    }
}

EOF;

$new['frontend/src/components/SoftDelete.jsx'] = <<<'EOF'
import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import api, { errorMessage } from '../lib/api';
import { useAuth } from '../context/AuthContext';
import { Button, Modal, useToast } from './ui';

export function DeleteEstablishment({ id, name }) {
  const { isAdmin } = useAuth();
  const toast = useToast();
  const navigate = useNavigate();
  const [open, setOpen] = useState(false);
  const [busy, setBusy] = useState(false);
  if (!isAdmin) return null;

  const remove = async () => {
    setBusy(true);
    try {
      await api.delete(`/establishments/${id}`);
      toast('Moved to Deleted items.');
      navigate('/permits');
    } catch (x) {
      toast(errorMessage(x), 'error');
      setBusy(false);
    }
  };

  return (
    <>
      <Button variant="secondary" onClick={() => setOpen(true)}>Delete</Button>
      {open && (
        <Modal title="Delete establishment" onClose={() => setOpen(false)}
          footer={<><Button variant="secondary" onClick={() => setOpen(false)}>Cancel</Button><Button loading={busy} onClick={remove}>Delete</Button></>}>
          <p>Delete <b>{name}</b>? Its records are kept, and an admin can restore it.</p>
        </Modal>
      )}
    </>
  );
}

export function DeletedEstablishments() {
  const { isAdmin } = useAuth();
  const toast = useToast();
  const [rows, setRows] = useState(null); // null = closed
  if (!isAdmin) return null;

  const show = () => api.get('/deleted-establishments')
    .then((r) => setRows(r.data))
    .catch((x) => toast(errorMessage(x), 'error'));

  const restore = async (id) => {
    try {
      await api.post(`/deleted-establishments/${id}/restore`);
      window.location.reload();
    } catch (x) {
      toast(errorMessage(x), 'error');
    }
  };

  return (
    <>
      <Button variant="secondary" onClick={show}>Deleted items</Button>
      {rows && (
        <Modal title="Deleted establishments" onClose={() => setRows(null)}
          footer={<Button variant="secondary" onClick={() => setRows(null)}>Close</Button>}>
          {!rows.length && <p>Nothing has been deleted.</p>}
          <ul>
            {rows.map((e) => (
              <li key={e.id} className="flex items-center justify-between gap-3 border-b border-line py-2">
                <span>{e.business_name}</span>
                <Button size="sm" variant="secondary" onClick={() => restore(e.id)}>Restore</Button>
              </li>
            ))}
          </ul>
        </Modal>
      )}
    </>
  );
}

EOF;

$routes = 'backend/routes/api.php';
$routeBlock = <<<'EOF'

// Soft delete for establishments (admin only)
Route::middleware(['auth:sanctum', 'role:admin'])->group(function () {
    Route::get('deleted-establishments', [\App\Http\Controllers\Api\EstablishmentTrashController::class, 'index']);
    Route::post('deleted-establishments/{id}/restore', [\App\Http\Controllers\Api\EstablishmentTrashController::class, 'restore']);
    Route::delete('establishments/{establishment}', [\App\Http\Controllers\Api\EstablishmentTrashController::class, 'destroy']);
});

EOF;

$write = [];
$problems = [];
$edits[$routes] = [];

foreach ($edits as $file => $pairs) {
    if (!is_file($file)) {
        $problems[] = "Missing file: $file";
        continue;
    }
    $raw = file_get_contents($file);
    $crlf = str_contains($raw, "\r\n");
    $text = str_replace("\r\n", "\n", $raw);
    $before = $text;
    foreach ($pairs as [$old, $replacement]) {
        $replacement = str_replace("\r\n", "\n", $replacement);
        $old = str_replace("\r\n", "\n", $old);
        if (str_contains($text, $replacement))
            continue; // already done
        if (substr_count($text, $old) !== 1) {
            $problems[] = "$file: expected line not found once: " . trim($old);
            continue;
        }
        $text = str_replace($old, $replacement, $text);
    }
    if ($file === $routes && !str_contains($text, 'EstablishmentTrashController')) {
        $text = rtrim($text) . "\n" . str_replace("\r\n", "\n", $routeBlock);
    }
    if ($text !== $before)
        $write[$file] = $crlf ? str_replace("\n", "\r\n", $text) : $text;
}
foreach ($new as $file => $content) {
    if (!is_file($file))
        $write[$file] = $content;
}

if ($problems) {
    echo "Nothing was changed.\n" . implode("\n", $problems) . "\n";
    exit(1);
}
foreach ($write as $file => $content) {
    file_put_contents($file, $content);
    echo "Updated: $file\n";
}
echo $write ? "Done.\n" : "Already installed.\n";