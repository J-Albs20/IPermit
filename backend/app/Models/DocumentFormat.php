<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * What the administrator changed in a printed document. The built-in wording lives in the web app (src/lib/documentFormats.js);
 * this table only keeps the differences, so deleting a row brings the original format back.
 * FIELDS is the list of things that can be changed: text (one line), long (a paragraph), bool, rows (1 to 6).
 * Keep it in step with FIELDS in src/lib/documentFormats.js.
 */
class DocumentFormat extends Model
{
    public const FIELDS = [
        'office' => [
            'republic' => 'text', 'province' => 'text', 'city' => 'text', 'city_short' => 'text',
            'facility' => 'text', 'health_facility' => 'text', 'name' => 'text', 'region' => 'text',
        ],
        'permit' => [
            'title' => 'text', 'issued_to' => 'text', 'registered_caption' => 'text', 'nature_caption' => 'text', 'address_label' => 'text',
            'permit_no_label' => 'text', 'issued_label' => 'text', 'expires_label' => 'text', 'law' => 'long',
            'recommend_label' => 'text', 'approved_label' => 'text', 'show_payment' => 'bool',
            'or_no_label' => 'text', 'or_amount_label' => 'text', 'or_date_label' => 'text',
            'banner' => 'long', 'footer' => 'text',
        ],
        'health_card_front' => [
            'republic_line' => 'text', 'seal_caption' => 'text', 'smoking_caption' => 'text', 'show_form_no' => 'bool', 'form_no' => 'text',
            'title' => 'text', 'reg_label' => 'text', 'photo_text' => 'text', 'law' => 'long',
            'name_label' => 'text', 'occupation_label' => 'text', 'age_label' => 'text', 'sex_label' => 'text', 'nationality_label' => 'text',
            'work_label' => 'text', 'patient_sig' => 'text', 'inspector_label' => 'text', 'head_label' => 'text',
            'show_dates' => 'bool', 'issued_label' => 'text', 'expires_label' => 'text',
        ],
        'health_card_back' => [
            'title' => 'text', 'notice' => 'long', 'col_date' => 'text', 'col_kind' => 'text', 'col_result' => 'text', 'rows' => 'rows',
            'show_t1' => 'bool', 't1' => 'text', 'show_t2' => 'bool', 't2' => 'text', 'show_t3' => 'bool', 't3' => 'text',
        ],
    ];

    protected $fillable = ['key', 'settings', 'updated_by'];

    protected function casts(): array
    {
        return ['settings' => 'array'];
    }

    /** [key => the settings that differ from the built-in format]. Empty before the migration has run. */
    public static function overrides(): array
    {
        if (! Schema::hasTable('document_formats')) {
            return [];
        }

        return static::query()->get(['key', 'settings'])->mapWithKeys(fn ($r) => [$r->key => $r->settings ?? []])->all();
    }
}
