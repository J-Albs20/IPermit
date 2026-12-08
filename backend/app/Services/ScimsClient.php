<?php

namespace App\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Talks to the SCIMS API. This is the ONLY place that knows how SCIMS looks.
 *
 * The address, the login method and where the list sits in the answer are set in .env (config/scims.php).
 *
 * Field names: SCIMS and our forms rarely call things the same. For every form field we look for a list of common
 * names (case, underscores and camelCase do not matter, nested objects are searched too). If SCIMS uses a name we do
 * not know, add it in .env (SCIMS_MAP_INDIVIDUAL / SCIMS_MAP_JURIDICAL) — no code change needed.
 */
class ScimsClient
{
    /** What we look for, per form field, in order of preference. */
    private const ALIASES = [
        'individuals' => [
            'vamos_id' => ['id', 'entity_id', 'entity_no', 'entity_number', 'vamos_id', 'individual_id', 'person_id', 'uuid'],
            'first_name' => ['first_name', 'given_name', 'fname', 'firstname'],
            'middle_name' => ['middle_name', 'mname', 'middle_initial', 'middlename'],
            'last_name' => ['last_name', 'surname', 'family_name', 'lname', 'lastname'],
            'suffix' => ['suffix', 'name_suffix', 'extension_name', 'ext'],
            'gender' => ['gender', 'sex'],
            'birthdate' => ['birthdate', 'birth_date', 'date_of_birth', 'dob', 'birthday'],
            'nationality' => ['nationality', 'citizenship', 'citizen'],
            'occupation' => ['occupation', 'job_position', 'job_title', 'profession', 'position'],
            'address' => ['address', 'full_address', 'complete_address', 'residential_address', 'address_line', 'address_line_1', 'street'],
            'barangay' => ['barangay', 'barangay_name', 'brgy', 'brgy_name'],
        ],
        'juridicals' => [
            'vamos_id' => ['id', 'entity_id', 'entity_no', 'entity_number', 'vamos_id', 'juridical_id', 'uuid'],
            'business_id' => ['business_id', 'bin_etracs', 'business_no', 'business_number', 'bin', 'registration_no', 'registration_number', 'reg_no'],
            'business_name' => ['business_name', 'trade_name', 'name', 'company_name', 'establishment_name', 'registered_name', 'juridical_name', 'entity_name', 'corporate_name', 'firm_name', 'juri_name'],
            'owner_name' => ['owner_name', 'owner', 'owner_full_name', 'proprietor', 'proprietor_name', 'representative', 'authorized_representative', 'contact_person', 'president', 'taxpayer_name'],
            'address' => ['address', 'business_address', 'full_address', 'complete_address', 'street_address', 'address_line', 'location', 'business_location'],
            'barangay' => ['barangay', 'barangay_name', 'brgy', 'brgy_name', 'business_barangay'],
            'nature_of_business' => ['nature_of_business', 'business_nature', 'nature', 'line_of_business', 'business_line', 'business_activity', 'activity'],
            'entity_no' => ['entity_no', 'entity_number', 'entity_id', 'vamos_id', 'id'],
            'etracs_id' => ['etracs_id', 'etracs', 'bin_etracs', 'etracs_no', 'business_id', 'bin'],
            'status' => ['verification_status', 'status', 'is_verified', 'verified'],
            'street' => ['street', 'street_name', 'address_line_1'],
            'city' => ['city', 'city_name', 'municipality', 'city_municipality'],
            'province' => ['province', 'province_name'],
        ],
    ];

    /** Names an employee's occupation / status / type may go by in SCIMS. */
    private const EMPLOYEE_ALIASES = [
        'occupation' => ['occupation', 'position', 'job_position', 'job_title', 'designation'],
        'employment_status' => ['employment_status', 'status'],
        'employment_type' => ['employment_type', 'type_of_employment', 'type'],
    ];

    public function enabled(): bool
    {
        return config('scims.enabled') && config('scims.base_url') !== '';
    }

    /** @return list<array<string, string>> */
    public function individuals(string $query): array
    {
        return $this->search('individuals', $query);
    }

    /** @return list<array<string, string>> */
    public function juridicals(string $query): array
    {
        return $this->search('juridicals', $query);
    }

    /** One person by entity number: GET {base}/individuals/{entity_no}. Returns [] when SCIMS has no such person. */
    public function individual(string $entityNo): array
    {
        $key = 'scims:individual:'.md5(mb_strtolower($entityNo));

        return Cache::remember($key, now()->addMinutes(config('scims.cache_minutes')), function () use ($entityNo) {
            $response = $this->send('individuals', fn ($http, $params) => $http->get(
                config('scims.paths.individuals').'/'.rawurlencode($entityNo),
                $this->extraQuery('individuals', $params)
            ));
            if ($response->status() === 404) {
                return [];
            }
            $json = $response->throw()->json();
            $row = is_array($json) && is_array($json['data'] ?? null) && ! array_is_list($json['data']) ? $json['data'] : $json;

            return is_array($row) && $row !== [] ? $this->map('individuals', $row) : [];
        });
    }

    /** SCIMS's untouched answer (no cache, no error thrown) — used by `php artisan scims:test`. */
    public function raw(string $kind, string $query): Response
    {
        return $this->request($kind, $query);
    }

    /** The records in SCIMS's answer, exactly as SCIMS sent them (at most 10). */
    public function rows(Response $response): array
    {
        $json = $response->json();
        $key = (string) config('scims.list_key');

        $rows = $key !== '' ? data_get($json, $key) : $json;
        if ($rows === null && is_array($json) && array_is_list($json)) {
            $rows = $json; // the answer is a plain list even though a list key is set
        }
        $rows = is_array($rows) && array_is_list($rows) ? $rows : [];

        return collect($rows)->filter(fn ($row) => is_array($row))->take(10)->values()->all();
    }

    /** Turns SCIMS's answer into the short list of matches our forms use. */
    public function fromResponse(string $kind, Response $response): array
    {
        return array_map(
            fn (array $row) => $kind === 'juridicals' ? $this->juridical($row) : $this->map($kind, $row),
            $this->rows($response)
        );
    }

    /** One juridical the way the New Sanitary Permit form uses it: its details plus its employees. */
    public function juridical(array $row): array
    {
        // The business's own fields are read WITHOUT its employees, whose entity_no / status / names would
        // otherwise be mistaken for the business's (the finder looks inside nested records too).
        $out = $this->map('juridicals', $this->withoutEmployees($row));
        $out['entity_no'] = $out['entity_no'] !== '' ? $out['entity_no'] : $out['vamos_id'];
        $out['employees'] = $this->employees($row);

        return $out;
    }

    private function withoutEmployees(array $row): array
    {
        unset($row['employees']);
        foreach ($row as $key => $value) {
            if (is_array($value) && ! array_is_list($value)) {
                $row[$key] = $this->withoutEmployees($value);
            }
        }

        return $row;
    }

    /** The employees SCIMS lists under a juridical: entity no, full name, occupation, status, type of employment. */
    public function employees(array $row): array
    {
        $list = [];
        foreach (['employees', 'data.employees', 'attributes.employees', 'employer.employees', 'organization.employees'] as $path) {
            $found = data_get($row, $path);
            if (is_array($found) && array_is_list($found) && $found !== []) {
                $list = $found;
                break;
            }
        }

        $out = [];
        foreach ($list as $emp) {
            if (! is_array($emp)) {
                continue;
            }
            $person = $this->map('individuals', $emp);
            $index = $this->index($this->flatten($emp));
            $entity = $person['vamos_id'];
            $name = trim(implode(' ', array_filter([
                $person['first_name'],
                $person['middle_name'] !== '' ? mb_strtoupper(mb_substr($person['middle_name'], 0, 1)).'.' : '',
                $person['last_name'],
                $person['suffix'],
            ])));
            if ($entity === '' || $name === '') {
                continue;
            }
            $row2 = ['entity_no' => $entity, 'full_name' => $name];
            foreach (self::EMPLOYEE_ALIASES as $field => $aliases) {
                $row2[$field] = $this->find($index, $aliases)[0];
            }
            $out[] = $row2;
        }

        return $out;
    }

    /** The juridical whose entity number is exactly this one (used to refresh a business's employees). */
    public function juridicalByEntity(string $entityNo): ?array
    {
        foreach ($this->juridicals($entityNo) as $row) {
            if (($row['entity_no'] ?? '') === $entityNo) {
                return $row;
            }
        }

        return null;
    }

    public function mapIndividual(array $row): array
    {
        return $this->map('individuals', $row);
    }

    public function mapJuridical(array $row): array
    {
        return $this->map('juridicals', $row);
    }

    /** Plain values for one record: ['first_name' => 'Juan', ...]. */
    public function map(string $kind, array $row): array
    {
        return array_map(fn (array $field) => $field['value'], $this->mapWithSource($kind, $row));
    }

    /**
     * For every form field: the value, the SCIMS field it came from (null = not found) and the names we looked for.
     *
     * @return array<string, array{value: string, from: ?string, tried: list<string>}>
     */
    public function mapWithSource(string $kind, array $row): array
    {
        $kind = $kind === 'juridicals' ? 'juridicals' : 'individuals';
        $flat = $this->flatten($row);
        $index = $this->index($flat);
        $overrides = $this->overrides($kind);

        $out = [];
        foreach (self::ALIASES[$kind] as $field => $aliases) {
            $tried = array_values(array_unique(array_merge($overrides[$field] ?? [], $aliases)));
            [$value, $from] = $this->find($index, $tried);
            $out[$field] = ['value' => $value, 'from' => $from, 'tried' => $tried];
        }

        $out = $this->composeAddress($out, $flat);

        if ($kind === 'individuals') {
            $out = $this->splitFullName($out, $index);
            if ($out['gender']['value'] !== '') {
                $out['gender']['value'] = match (strtoupper(substr($out['gender']['value'], 0, 1))) { 'M' => 'Male', 'F' => 'Female', default => '' };
            }
            if ($out['birthdate']['value'] !== '') {
                $out['birthdate']['value'] = preg_match('/^\d{4}-\d{2}-\d{2}/', $out['birthdate']['value']) ? substr($out['birthdate']['value'], 0, 10) : '';
            }
        } else {
            $out = $this->composeOwner($out, $index);
        }

        return $out;
    }

    /* ---------------- finding values in SCIMS's records ---------------- */

    /** Nested records become 'owner.first_name' => 'Maria'. Empty values are left out. */
    private function flatten(array $row, string $prefix = ''): array
    {
        $out = [];
        foreach ($row as $key => $value) {
            $path = $prefix === '' ? (string) $key : $prefix.'.'.$key;
            if (is_array($value)) {
                $out += $this->flatten($value, $path);
            } elseif (is_scalar($value) && trim((string) $value) !== '') {
                $out[$path] = trim((string) $value);
            }
        }

        return $out;
    }

    private function normalise(string $name): string
    {
        return preg_replace('/[^a-z0-9]/', '', strtolower($name)); // "Business_Name", "businessName", "business name" all match
    }

    /**
     * Lookup table: every ending of every path points at its value, shallowest records first.
     * "attributes.owner.first_name" can therefore be found as "first_name", "owner.first_name" or the whole path.
     */
    private function index(array $flat): array
    {
        $paths = array_keys($flat);
        usort($paths, fn ($a, $b) => substr_count($a, '.') <=> substr_count($b, '.')); // stable: top level first

        $map = [];
        foreach ($paths as $path) {
            $parts = explode('.', $path);
            for ($i = count($parts) - 1; $i >= 0; $i--) {
                $map[$this->normalise(implode('.', array_slice($parts, $i)))] ??= [$path, $flat[$path]];
            }
        }

        return $map;
    }

    /** @return array{0: string, 1: ?string} [value, where it was found] */
    private function find(array $index, array $candidates): array
    {
        foreach ($candidates as $candidate) {
            $hit = $index[$this->normalise($candidate)] ?? null;
            if ($hit !== null) {
                return [$hit[1], $hit[0]];
            }
        }

        return ['', null];
    }

    /** SCIMS gives one "name" for a person: split it into first / last when the separate fields are missing. */
    private function splitFullName(array $out, array $index): array
    {
        if ($out['first_name']['value'] !== '' || $out['last_name']['value'] !== '') {
            return $out;
        }

        [$full, $from] = $this->find($index, ['full_name', 'complete_name', 'display_name', 'name', 'fullname']);
        if ($full === '') {
            return $out;
        }

        if (str_contains($full, ',')) {                       // "DELA CRUZ, JUAN SANTOS"
            [$last, $first] = array_map('trim', explode(',', $full, 2));
        } else {                                              // "Juan Santos Dela Cruz": last word is the surname
            $words = preg_split('/\s+/', $full);
            $last = count($words) > 1 ? array_pop($words) : '';
            $first = implode(' ', $words);
        }
        $out['first_name'] = ['value' => $first, 'from' => $from.' (split)', 'tried' => $out['first_name']['tried']];
        $out['last_name'] = ['value' => $last, 'from' => $last !== '' ? $from.' (split)' : null, 'tried' => $out['last_name']['tried']];

        return $out;
    }

    /**
     * With include=address SCIMS may send the address as an object ({"address": {"street": ..., "barangay": ..., "city": ...}})
     * instead of one text. Join its parts into one line when no single address text was found.
     */
    private function composeAddress(array $out, array $flat): array
    {
        $order = ['unit', 'house_no', 'building', 'upblb_num', 'street', 'purok', 'sitio', 'subdivision', 'barangay', 'barangay_name', 'city', 'municipality', 'city_municipality', 'province'];
        $found = [];
        $prefix = null;
        $flatParts = false;
        foreach (array_keys($flat) as $path) {
            // only the record's own address object (address.* or attributes.address.* ...), never owner.address.*
            if (preg_match('/^((?:attributes|data|details)\.)?address\./', $path, $m) && ($prefix === null || strlen($m[0]) < strlen($prefix))) {
                $prefix = $m[0];
            }
        }
        if ($prefix === null) {
            // SCIMS "juridical" sends the pieces flat: upblb_num, subdivision, street, barangay, city, province.
            if ($out['address']['value'] !== '') {
                return $out;
            }
            foreach (['', 'attributes.', 'data.', 'details.'] as $try) {
                foreach ($order as $part) {
                    if (isset($flat[$try.$part])) {
                        $prefix = $try;
                        break 2;
                    }
                }
            }
            if ($prefix === null) {
                return $out;
            }
            $flatParts = true;
        } elseif ($out['address']['value'] !== '' && ! str_starts_with((string) $out['address']['from'], $prefix) && $out['address']['from'] !== rtrim($prefix, '.')) {
            return $out;
        }
        // A single address text already found outside the address object (e.g. "address_line") is kept; one that is only a
        // piece of the object (e.g. just address.street) is replaced by the joined line.
        foreach ($order as $part) {
            foreach ([$part, $part.'.name'] as $suffix) {
                if (isset($flat[$prefix.$suffix]) && ! in_array($flat[$prefix.$suffix], $found, true)) {
                    $found[] = $flat[$prefix.$suffix];
                    continue 2;
                }
            }
        }
        // Loose top-level pieces count as an address only when there are at least two (e.g. a lone "barangay" is not an address).
        if ($found !== [] && ($flatParts === false || count($found) >= 2)) {
            $out['address'] = ['value' => implode(', ', $found), 'from' => ($prefix === '' ? 'street + barangay + city' : rtrim($prefix, '.')).' (joined)', 'tried' => $out['address']['tried']];
        }

        return $out;
    }

    /** The owner as an object ({"owner": {"first_name": ..., "last_name": ...}}) becomes one name. */
    private function composeOwner(array $out, array $index): array
    {
        $mapped = $this->overrides('juridicals')['owner_name'] ?? [];   // a name set in .env always wins
        if ($out['owner_name']['value'] !== '' && $mapped !== []) {
            return $out;
        }

        $parts = [];
        $from = [];
        foreach (['first_name', 'middle_name', 'last_name'] as $part) {
            [$value, $path] = $this->find($index, ["owner.{$part}", "owner_{$part}", "proprietor.{$part}", "representative.{$part}"]);
            if ($value !== '') {
                $parts[] = $value;
                $from[] = $path;
            }
        }
        if ($parts !== []) {
            $out['owner_name'] = ['value' => implode(' ', $parts), 'from' => implode(' + ', $from), 'tried' => $out['owner_name']['tried']];
        } else {
            $out['owner_name']['value'] = trim(preg_replace('/\s+N\/A$/i', '', $out['owner_name']['value'])); // "... N/A" suffix
        }

        return $out;
    }

    /** SCIMS_MAP_JURIDICAL="business_name=regName,tradeName;owner_name=owner.fullName" -> extra names to look for first. */
    private function overrides(string $kind): array
    {
        $out = [];
        foreach (array_filter(array_map('trim', explode(';', (string) config("scims.map.{$kind}", '')))) as $pair) {
            if (! str_contains($pair, '=')) {
                continue;
            }
            [$field, $names] = array_map('trim', explode('=', $pair, 2));
            $out[$field] = array_values(array_filter(array_map('trim', explode(',', $names))));
        }

        return $out;
    }

    /* ---------------- talking to SCIMS ---------------- */

    private function search(string $kind, string $query): array
    {
        $key = "scims:{$kind}:".md5(mb_strtolower($query));

        return Cache::remember($key, now()->addMinutes(config('scims.cache_minutes')), function () use ($kind, $query) {
            return $this->fromResponse($kind, $this->request($kind, $query)->throw()); // a 4xx / 5xx answer becomes an exception
        });
    }

    /** Extra fixed query parameters for a kind (SCIMS_QUERY_*), e.g. include=...&expand=details. */
    private function extraQuery(string $kind, array $params = []): array
    {
        foreach (array_filter(array_map('trim', explode(';', (string) config("scims.query.{$kind}", '')))) as $pair) {
            if (str_contains($pair, '=')) {
                [$name, $value] = array_map('trim', explode('=', $pair, 2));
                $params[$name] = $value;
            }
        }

        return $params;
    }

    /** One search call to SCIMS, logged in the way .env says. */
    private function request(string $kind, string $query): Response
    {
        return $this->send($kind, fn ($http, $params) => $http->get(
            config("scims.paths.{$kind}"),
            $this->extraQuery($kind, [config('scims.search_param') => $query] + $params)
        ));
    }

    /** Builds the HTTP client with the login from .env and hands it (plus any login parameter) to $call. */
    private function send(string $kind, callable $call): Response
    {
        $http = Http::baseUrl(config('scims.base_url'))->acceptJson()->timeout(config('scims.timeout'));
        $params = [];
        $type = strtolower((string) config('scims.auth_type'));
        $name = config('scims.auth_name') ?: ($type === 'query' ? 'api_key' : 'X-API-KEY');

        switch ($type) {
            case 'none':
                break;
            case 'header':
                $http = $http->withHeaders([$name => (string) config('scims.api_key')]);
                break;
            case 'query':
                $params[$name] = (string) config('scims.api_key');
                break;
            case 'basic':
                $http = $http->withBasicAuth((string) config('scims.username'), (string) config('scims.password'));
                break;
            default: // bearer
                $http = $http->withToken((string) config('scims.api_key'));
        }

        return $call($http, $params);
    }
}