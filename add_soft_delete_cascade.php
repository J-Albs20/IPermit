<?php
/**
 * Deleting or restoring an establishment now does the same to its permits, inspections, health certificates
 * and sanitary orders. Also adds a loading state to Restore. Run add_soft_delete.php first.
 *     php add_soft_delete_cascade.php
 * Nothing is changed unless every expected line is found. Running it twice is safe.
 */
$new = [];

$new['backend/app/Models/Concerns/HidesWithEstablishment.php'] = <<<'EOF'
<?php

namespace App\Models\Concerns;

/**
 * Hides records whose deleted_at is set (when their establishment is deleted).
 * Not Laravel's SoftDeletes on purpose: deleting one record by itself works as before.
 */
trait HidesWithEstablishment
{
    public static function bootHidesWithEstablishment(): void
    {
        static::addGlobalScope('not_deleted', fn ($q) => $q->whereNull($q->getModel()->getTable().'.deleted_at'));
    }
}

EOF;

$new['backend/database/migrations/2027_01_01_000002_add_deleted_at_to_related_records.php'] = <<<'EOF'
<?php

use App\Models\HealthCard;
use App\Models\Inspection;
use App\Models\Permit;
use App\Models\SanitaryOrder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const MODELS = [Permit::class, Inspection::class, HealthCard::class, SanitaryOrder::class];

    public function up(): void
    {
        foreach (self::MODELS as $model) {
            $table = (new $model)->getTable();
            if (! Schema::hasColumn($table, 'deleted_at')) {
                Schema::table($table, fn (Blueprint $t) => $t->timestamp('deleted_at')->nullable());
            }
        }
    }

    public function down(): void
    {
        foreach (self::MODELS as $model) {
            Schema::table((new $model)->getTable(), fn (Blueprint $t) => $t->dropColumn('deleted_at'));
        }
    }
};

EOF;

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

class EstablishmentTrashController extends Controller
{
    public function index()
    {
        return response()->json(Establishment::onlyTrashed()->orderByDesc('deleted_at')->get());
    }

    public function destroy(Establishment $establishment)
    {
        DB::transaction(function () use ($establishment) {
            $establishment->delete();
            // Related records get the same time stamp, so Restore knows what went with it.
            $stamp = $establishment->fresh()->getRawOriginal('deleted_at');
            foreach ($this->related($establishment) as $query) {
                $query->whereNull('deleted_at')->toBase()->update(['deleted_at' => $stamp]);
            }
        });

        return response()->json(['message' => 'Moved to Deleted items.']);
    }

    public function restore(int $id)
    {
        $establishment = Establishment::onlyTrashed()->findOrFail($id);

        DB::transaction(function () use ($establishment) {
            $stamp = $establishment->getRawOriginal('deleted_at');
            foreach ($this->related($establishment) as $query) {
                $query->where('deleted_at', $stamp)->toBase()->update(['deleted_at' => null]);
            }
            $establishment->restore();
        });

        return response()->json(['message' => 'Restored.']);
    }

    /** Every record that belongs to this establishment, hidden or not. */
    private function related(Establishment $e): array
    {
        $permits = Permit::withoutGlobalScope('not_deleted')->where('establishment', $e->entity_no);
        $permitIds = (clone $permits)->pluck('permit_id');

        return [
            $permits,
            Inspection::withoutGlobalScope('not_deleted')->whereIn('permit_id', $permitIds),
            HealthCard::withoutGlobalScope('not_deleted')->whereIn('permit_id', $permitIds),
            SanitaryOrder::withoutGlobalScope('not_deleted')->where('establishment_id', $e->id),
        ];
    }
}

EOF;

$problems = [];
$write = [];
$edit = function (string $file, string $old, string $replacement) use (&$write, &$problems) {
    if (!is_file($file)) {
        $problems[] = "Missing file: $file";
        return;
    }
    $raw = $write[$file] ?? file_get_contents($file);
    $crlf = str_contains($raw, "\r\n");
    $text = str_replace("\r\n", "\n", $raw);
    $replacement = str_replace("\r\n", "\n", $replacement);
    if (str_contains($text, $replacement))
        return;
    if (substr_count($text, $old) !== 1) {
        $problems[] = "$file: expected line not found once: " . trim($old);
        return;
    }
    $text = str_replace($old, $replacement, $text);
    $write[$file] = $crlf ? str_replace("\n", "\r\n", $text) : $text;
};

foreach (['Permit', 'Inspection', 'HealthCard', 'SanitaryOrder'] as $model) {
    $open = "class $model extends Model\n{\n";
    $edit("backend/app/Models/$model.php", $open, $open . "    use \\App\\Models\\Concerns\\HidesWithEstablishment;\n\n");
}
// New document numbers must still count hidden records, or a number would be used twice.
$edit('backend/app/Services/DocumentNumber.php', '$model::query()->where($column', '$model::withoutGlobalScope(\'not_deleted\')->where($column');

$controllerFile = 'backend/app/Http/Controllers/Api/EstablishmentTrashController.php';
$component = 'frontend/src/components/SoftDelete.jsx';
if (!is_file($controllerFile) || !is_file($component)) {
    $problems[] = 'Run add_soft_delete.php first.';
} else {
    if (!str_contains(file_get_contents($controllerFile), 'private function related'))
        $write[$controllerFile] = $controller;
    $edit($component, "  const restore = async (id) => {\n", "  const restore = async (id) => {\n    setRestoring(id);\n");
    $edit($component, "  const [rows, setRows] = useState(null); // null = closed\n", "  const [rows, setRows] = useState(null); // null = closed\n  const [restoring, setRestoring] = useState(null);\n");
    $edit($component, "      window.location.reload();\n    } catch (x) {\n      toast(errorMessage(x), 'error');\n", "      window.location.reload();\n    } catch (x) {\n      setRestoring(null);\n      toast(errorMessage(x), 'error');\n");
    $edit($component, '<Button size="sm" variant="secondary" onClick={() => restore(e.id)}>Restore</Button>', '<Button size="sm" variant="secondary" loading={restoring === e.id} disabled={restoring !== null} onClick={() => restore(e.id)}>{restoring === e.id ? \'Restoring…\' : \'Restore\'}</Button>');
}
foreach ($new as $file => $content) {
    if (!is_file($file))
        $write[$file] = $content;
}

if ($problems) {
    echo "Nothing was changed.\n" . implode("\n", array_unique($problems)) . "\n";
    exit(1);
}
foreach ($write as $file => $content) {
    if (!is_dir(dirname($file)))
        mkdir(dirname($file), 0777, true);
    file_put_contents($file, $content);
    echo "Updated: $file\n";
}
echo $write ? "Done.\n" : "Already installed.\n";