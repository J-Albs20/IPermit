<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Services\ScimsClient;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Administrator only: tries one real SCIMS lookup and tells, in plain words, where it stops working: the settings, the
 * connection, SCIMS's answer, or the way the answer is read. It shows what the server sees, because on a hosted server the
 * logs are hard to read. Secrets (the key, the password) are never shown.
 */
class ScimsTestController extends Controller
{
    /** GET /api/admin/scims/test?kind=juridicals|individuals&q=... */
    public function __invoke(Request $request, ScimsClient $scims)
    {
        $data = $request->validate([
            'kind' => ['nullable', Rule::in(['juridicals', 'individuals'])],
            'q' => ['required', 'string', 'min:2', 'max:100'],
        ]);
        $kind = $data['kind'] ?? 'juridicals';
        $config = $this->config($kind);

        if (! $scims->enabled()) {
            return response()->json(['ok' => false, 'stage' => 'settings', 'config' => $config,
                'error' => 'SCIMS is switched off. SCIMS_ENABLED must be true and SCIMS_BASE_URL must have the address.']);
        }

        $started = microtime(true);
        try {
            $response = $scims->raw($kind, $data['q']);
        } catch (Throwable $e) {
            return response()->json(['ok' => false, 'stage' => 'connection', 'config' => $config,
                'error' => $this->redact(class_basename($e).': '.$e->getMessage())]);
        }
        $ms = (int) round((microtime(true) - $started) * 1000);

        if ($response->failed()) {
            return response()->json(['ok' => false, 'stage' => 'response', 'config' => $config, 'status' => $response->status(), 'ms' => $ms,
                'error' => 'SCIMS answered with the HTTP status '.$response->status().'.',
                'body' => $this->redact(mb_substr(trim($response->body()), 0, 500))]);
        }

        $json = $response->json();
        $rows = $scims->rows($response);
        if (! $rows) {
            return response()->json(['ok' => true, 'stage' => 'read', 'config' => $config, 'status' => $response->status(), 'ms' => $ms, 'count' => 0,
                'note' => 'SCIMS answered, but no records were found in the place the system looks (SCIMS_LIST_KEY). Either nothing matches this search, or the list is somewhere else in the answer.',
                'answer_keys' => is_array($json) ? array_slice(array_keys($json), 0, 20) : [], 'body' => $this->redact(mb_substr(trim($response->body()), 0, 300))]);
        }

        $mapped = $scims->fromResponse($kind, $response)[0] ?? [];
        $employees = is_array($mapped['employees'] ?? null) ? count($mapped['employees']) : null;
        unset($mapped['employees']);

        return response()->json(['ok' => true, 'stage' => 'read', 'config' => $config, 'status' => $response->status(), 'ms' => $ms, 'count' => count($rows),
            'raw_keys' => array_slice(array_keys($rows[0]), 0, 40), 'first' => $mapped, 'employees_in_first' => $employees]);
    }

    /** The settings that matter, without any secret. */
    private function config(string $kind): array
    {
        return [
            'enabled' => (bool) config('scims.enabled'),
            'base_url' => (string) config('scims.base_url'),
            'path' => (string) config("scims.paths.{$kind}"),
            'auth_type' => (string) config('scims.auth_type'),
            'auth_name' => (string) (config('scims.auth_name') ?: ''),
            'key_set' => (string) config('scims.api_key') !== '',
            'login_set' => (string) config('scims.username') !== '',
            'search_param' => (string) config('scims.search_param'),
            'query' => (string) config("scims.query.{$kind}"),
            'list_key' => (string) config('scims.list_key'),
            'timeout' => (int) config('scims.timeout'),
        ];
    }

    /** Takes the key and the password out of any text that is shown. */
    private function redact(string $text): string
    {
        $secrets = array_filter([config('scims.api_key'), config('scims.password')], fn ($s) => is_string($s) && strlen($s) >= 4);
        foreach ($secrets as $secret) {
            $text = str_replace([$secret, urlencode($secret), rawurlencode($secret)], '***', $text);
        }

        return $text;
    }
}
