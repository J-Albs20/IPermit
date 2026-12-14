<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\Establishment;
use App\Models\HealthCard;
use App\Models\Inspection;
use App\Models\Permit;
use App\Models\ReceiptInfo;
use App\Models\Personnel;
use App\Models\SanitaryOrder;
use App\Models\User;
use App\Services\DocumentNumber;
use App\Services\InspectionScorer;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * DEMO DATA for local development and the capstone defense. Do not seed this into a real database.
 * Office logins (web): admin@example.com / staff@example.com. Inspector logins (mobile app only):
 * inspector1@example.com / inspector2@example.com. Every password is "password".
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::create(['name' => 'CHO Admin', 'email' => 'admin@example.com', 'password' => 'password', 'role' => 'admin', 'entity_no' => 'CHOADM0001']);
        User::create(['name' => 'CHO Staff', 'email' => 'staff@example.com', 'password' => 'password', 'role' => 'staff', 'entity_no' => 'CHOSTF0001']);

        // ---- Personnel (placeholders: replace with the office's real staff) ----
        $head = Personnel::create(['entity_no' => 'IND0000001', 'full_name' => 'Ray S. Marabillo', 'position' => 'Sanitary Inspector IV', 'role' => 'inspector', 'is_head' => true]);
        $inspectors = collect([$head]);
        foreach ([['Harfel D. Dolubio', 'Sanitary Inspector I'], ['Audrey G. Jimena', 'Sanitary Inspector I'], ['Marc Edchelle Lipa', 'Sanitary Inspector I']] as $i => [$name, $pos]) {
            $inspectors->push(Personnel::create(['entity_no' => 'IND000001'.$i, 'full_name' => $name, 'position' => $pos, 'role' => 'inspector']));
        }
        $aides = collect();
        foreach (['Ma. Jenysa Aguanta', 'Graziel Marie Moreño', 'Dionesio Delima', 'Neiron Bendijo', 'Janet Lopez', 'Rico Salas'] as $i => $name) {
            $aides->push(Personnel::create(['entity_no' => 'IND000002'.$i, 'full_name' => $name, 'position' => 'Sanitation Aide', 'role' => 'aide']));
        }
        $physician = Personnel::create(['entity_no' => 'IND0000030', 'full_name' => 'Jabbel Y. Jayawon, M.D.', 'position' => 'City Health Officer', 'role' => 'physician', 'is_head' => true]);
        Personnel::create(['entity_no' => 'IND0000031', 'full_name' => 'Arnel Laurence Q. Portuguez, M.D.', 'position' => 'CGDH-I / City Health Officer', 'role' => 'physician']);

        // ---- Establishments ----
        mt_srand(11);
        $barangays = ['Barangay I', 'Barangay II', 'Barangay III', 'Barangay IV', 'Barangay V', 'Rizal', 'Punao', 'Codcod', 'Palampas', 'Nataban', 'Prosperidad', 'Guadalupe'];
        $food = [
            ['Lola Nena\'s Eatery', 'Eatery / Carinderia'], ['Vamos Bakery', 'Bakery'], ['Punao Lechon House', 'Restaurant'],
            ['Kapitan\'s Grill', 'Restaurant'], ['Sweet Tooth Cakes', 'Bakery'], ['Mang Tonyo Pares', 'Eatery / Carinderia'],
            ['Cafe Dakbayan', 'Coffee shop'], ['Sari-Sari ni Helen', 'Sari-sari store'], ['Uncle Cud\'s Water Refilling Station', 'Water refilling station'],
            ['Tañon Strait Seafood', 'Restaurant'], ['Gaisano Grocery Mart', 'Grocery'], ['Fresh Pick Fruit Stand', 'Retail food'],
            ['Nataban Meat Shop', 'Meat shop'], ['Aling Rosa Turon', 'Food stall'], ['Plaza Burger Hub', 'Fast food'],
            ['Ate Mila\'s Sari-Sari', 'Sari-sari store'], ['Crystal Clear Water Station', 'Water refilling station'], ['Bagong Buhay Canteen', 'Canteen'],
        ];
        $nonFood = [
            ['Megs Sports Center', 'Amusement'], ['Glow Beauty Salon', 'Beauty salon'], ['Rizal Hardware', 'Hardware'],
            ['Island Barbershop', 'Barbershop'], ['Palampas Piggery', 'Piggery / Poultry'], ['Sunrise Pension House', 'Lodging'],
            ['Ramos Dental Clinic', 'Clinic'], ['Quick Wash Laundry', 'Laundry'], ['Golden Gym', 'Fitness gym'],
            ['Antonieco Poultry Farm', 'Piggery / Poultry'], ['City Spa & Massage', 'Spa'], ['Prosperidad Funeral Homes', 'Funeral parlor'],
            ['Bright Minds Learning Center', 'School'], ['Mabuhay Boarding House', 'Lodging'],
        ];
        $owners = ['Juan dela Cruz', 'Maria Santos', 'Pedro Reyes', 'Ana Villanueva', 'Jose Ramos', 'Liza Gonzales', 'Mario Bautista', 'Helen Garing', 'Antonieco Purisima', 'Jerome Wong', 'Rosa Mendoza', 'Carlo Dizon'];
        $streets = ['Rizal St.', 'Mabini St.', 'Luzuriaga St.', 'Bonifacio St.', 'Quezon Ave.', 'Newtown Subdivision', 'Hacienda Rd.', 'Port Area'];
        $jobs = [['Cashier', 'Fulltime'], ['Cook', 'Fulltime'], ['Server', 'Part-time'], ['Baker', 'Fulltime'], ['Stock Clerk', 'Fulltime'], ['Helper', 'Part-time'], ['Attendant', 'Fulltime']];
        $first = ['Mark', 'Joy', 'Ben', 'Liza', 'Rey', 'Tess', 'Dan', 'Mae', 'Nico', 'Gina', 'Paul', 'Rina', 'Leo', 'Kate', 'Ivan'];
        $last = ['Alvarez', 'Bello', 'Cruz', 'Dela Pena', 'Estrada', 'Flores', 'Garcia', 'Hernandez', 'Ilagan', 'Jimenez', 'Lopez', 'Navarro'];

        $list = collect($food)->map(fn ($r) => [...$r, 'food'])->merge(collect($nonFood)->map(fn ($r) => [...$r, 'non_food']))->shuffle();
        $today = now()->startOfDay();
        $year = $today->year;

        $made = [];
        foreach ($list as $n => [$name, $nature, $class]) {
            $brgy = $barangays[$n % count($barangays)];
            $est = Establishment::create([
                'entity_no' => 'BUS'.str_pad((string) (4900 + $n * 7), 6, '0', STR_PAD_LEFT),
                'etracs_id' => 'B1422024'.str_pad((string) (100312 + $n), 7, '0', STR_PAD_LEFT),
                'business_name' => $name,
                'owner_name' => $owners[$n % count($owners)],
                'nature_of_business' => $nature,
                'classification' => $class,
                'street' => $streets[$n % count($streets)],
                'barangay' => $brgy,
                'city' => 'San Carlos City',
                'province' => 'Negros Occidental',
                'latitude' => round(10.4936 + (mt_rand(-400, 400) / 10000), 7),
                'longitude' => round(123.4175 + (mt_rand(-400, 400) / 10000), 7),
            ]);
            for ($k = 0, $count = mt_rand(2, 6); $k < $count; $k++) {
                [$job, $status] = $jobs[mt_rand(0, count($jobs) - 1)];
                $est->employees()->create([
                    'entity_no' => 'IND'.str_pad((string) (50000 + $n * 10 + $k), 7, '0', STR_PAD_LEFT),
                    'full_name' => $first[mt_rand(0, 14)].' '.chr(65 + mt_rand(0, 25)).'. '.$last[mt_rand(0, 11)],
                    'occupation' => $job, 'employment_status' => $status, 'employment_type' => 'Current Work',
                ]);
            }
            $made[] = $est;
        }

        // ---- Permits: last year for most, this year for most of those (the rest still need renewal) ----
        foreach ($made as $n => $est) {
            $hasLast = $n % 9 !== 0;                  // some are brand new this year
            $renewedThisYear = $n % 5 !== 0 || ! $hasLast; // every fifth one has not renewed yet (but each has at least one permit)

            if ($hasLast) {
                $issued = Carbon::create($year - 1, mt_rand(1, 6), mt_rand(2, 27));
                $this->permit($est, $issued, 'New', $inspectors->random(), $physician);
            }
            if ($renewedThisYear) {
                $issued = Carbon::create($year, mt_rand(1, min(11, $today->month)), mt_rand(2, 27));
                if ($issued->isFuture()) {
                    $issued = $today->copy()->subDays(mt_rand(1, 20));
                }
                $this->permit($est, $issued, $hasLast ? 'Renewal' : 'New', $inspectors->random(), $physician);
            }
        }

        // ---- Health certificates: about 60% of this year's employees, plus some people with no establishment ----
        $nationalities = ['Filipino', 'Filipino', 'Filipino', 'Chinese'];
        foreach (Employee::with('establishment.permits')->get() as $emp) {
            $p = $emp->establishment->permits->first(fn ($p) => $p->created_at->year === $year);
            if ($p && mt_rand(1, 10) <= 6) {
                HealthCard::create([
                    'hc_no' => DocumentNumber::healthCard($year), 'created_by' => 'CHOSTF0001',
                    'issued_at' => $p->issued_at, 'expires_at' => $p->expires_at,
                    'entity_no' => $emp->entity_no, 'full_name' => $emp->full_name, 'occupation' => $emp->occupation,
                    'age' => mt_rand(18, 58), 'sex' => mt_rand(0, 1) ? 'Male' : 'Female', 'nationality' => $nationalities[mt_rand(0, 3)],
                    'work_address' => array_filter(['street' => $emp->establishment->street, 'barangay' => $emp->establishment->barangay, 'city' => $emp->establishment->city, 'province' => $emp->establishment->province]) ?: null,
                    'permit_id' => $p->permit_id,
                    'inspector_id' => $p->inspector_id, 'physician_id' => $p->physician_id,
                ]);
            }
        }
        $walkIns = [['Rosalinda Tubada', 'Fish vendor'], ['Danilo Pacheco', 'Market vendor'], ['Jenny Rose Alcantara', 'Food handler'], ['Michael Tan', 'Cook'], ['Evelyn Sarmiento', 'Dishwasher'], ['Roberto Lim', 'Vendor']];
        foreach ($walkIns as $i => [$name, $job]) {
            $issued = Carbon::create($year, mt_rand(1, min(11, $today->month)), mt_rand(2, 26));
            if ($issued->isFuture()) {
                $issued = $today->copy()->subDays(mt_rand(1, 20));
            }
            HealthCard::create([
                'hc_no' => DocumentNumber::healthCard($year), 'created_by' => 'CHOSTF0001',
                'issued_at' => $issued, 'expires_at' => $issued->copy()->endOfYear(),
                'entity_no' => 'IND'.str_pad((string) (90000 + $i), 7, '0', STR_PAD_LEFT), 'full_name' => $name, 'occupation' => $job,
                'age' => mt_rand(20, 60), 'sex' => $i % 2 ? 'Male' : 'Female', 'nationality' => 'Filipino',
                'work_address' => $i % 3 === 0 ? ['street' => 'Public Market', 'barangay' => 'Poblacion', 'city' => 'San Carlos City', 'province' => 'Negros Occidental'] : null,
                'inspector_id' => $inspectors->random()->id, 'physician_id' => $physician->id,
            ]);
        }

        // ---- Inspections this year (food ones carry the checklist) ----
        foreach (Establishment::with('permits')->get() as $n => $est) {
            if (! $est->permits->contains(fn ($p) => $p->created_at->year === $year) || $n % 3 === 2) {
                continue;
            }
            $date = Carbon::create($year, mt_rand(1, min(11, $today->month)), mt_rand(2, 26));
            if ($date->isFuture()) {
                $date = $today->copy()->subDays(mt_rand(3, 25));
            }
            $isFood = $est->classification === 'food';
            $failed = $isFood ? collect(range(1, 20))->shuffle()->take([0, 0, 1, 1, 2, 3, 5, 8, 12][mt_rand(0, 8)])->sort()->values() : collect();
            $score = $isFood ? InspectionScorer::score($failed->count()) : ['demerit_total' => 0, 'rating' => null, 'standard' => null];

            $insp = Inspection::create([
                'establishment_id' => $est->id, 'created_by' => 'CHOSTF0001',
                'inspector_id' => $inspectors->random()->id,
                'inspected_on' => $date,
                'personnel_count' => $est->employees()->count(),
                'certificate_count' => HealthCard::ofEstablishment($est->id)->ofYear($year)->count(),
                'violations' => $failed->isEmpty() ? null : 'See checklist.',
                'demerit' => $isFood ? Inspection::demeritCode($failed) : null,
            ] + $score);
            $insp->setAideIds($aides->random(mt_rand(1, 3))->pluck('id')->all());
            $insp->save();
            foreach ($failed as $no) {
                $insp->items()->create([
                    'item_no' => $no,
                    'assessment' => 'Not compliant at the time of inspection.',
                    'corrective_measure' => 'Correct within 15 days and report to the City Health Office.',
                ]);
            }

            // A few poor results get a sanitary order.
            if ($isFood && $failed->count() >= 8) {
                $order = SanitaryOrder::create([
                    'establishment_id' => $est->id, 'inspection_id' => $insp->inspection_id, 'sequence' => 1,
                    'inspected_on' => $date, 'processed_on' => $date->copy()->addDay(),
                    'violations_noted' => $failed->map(fn ($no) => $no.'. '.config('sanitary.items')[$no])->implode("\n"),
                    'order_text' => "You are given 15 days to comply with the recommendations noted.\nFailure of compliance will be subject to legal action.",
                    'head_inspector_id' => $head->id, 'physician_id' => $physician->id,
                ]);
                $order->personnel()->sync(array_merge([$insp->inspector_id], $insp->aides->pluck('id')->all()));
            }
        }

        // ---- Inspector logins for the mobile app, with inspections scheduled for them ----
        foreach ([[$inspectors[0], 'inspector1@example.com'], [$inspectors[1], 'inspector2@example.com']] as [$person, $email]) {
            User::create(['name' => $person->full_name, 'email' => $email, 'password' => 'password', 'role' => 'inspector', 'personnel_id' => $person->id]);
        }
        $due = Establishment::whereHas('permits', fn ($q) => $q->whereYear('created_at', $year))->withCount('employees')->inRandomOrder()->take(10)->get();
        foreach ($due as $i => $est) {
            $day = $today->copy()->addDays([-2, -1, 0, 1, 1, 2, 3, 4, 6, 8][$i]);
            Inspection::create([
                'establishment_id' => $est->id, 'inspector_id' => $inspectors[$i % 2]->id,
                'status' => Inspection::PENDING, 'scheduled_for' => $day, 'inspected_on' => $day,
                'personnel_count' => $est->employees_count,
                'certificate_count' => HealthCard::ofEstablishment($est->id)->ofYear($year)->count(),
            ]);
        }
    }

    private function permit(Establishment $est, Carbon $issued, string $type, Personnel $inspector, Personnel $physician): void
    {
        $permit = Permit::create([
            'permit_no' => DocumentNumber::permit($issued->year),
            'establishment_id' => $est->id,
            'application_type' => $type,
            'type_establishment' => $est->typeLabel(),
            'created_by' => 'CHOSTF0001',
            'status' => $issued->copy()->endOfYear()->isPast() ? 'EXPIRED' : strtoupper($type),
            'issued_at' => $issued->toDateString(),
            'expires_at' => $issued->copy()->endOfYear()->toDateString(),
            'inspector_id' => $inspector->id,
            'physician_id' => $physician->id,
        ]);
        ReceiptInfo::record($permit->permit_id, ReceiptInfo::CEDULA, (string) mt_rand(1000000, 9999999), $issued->toDateString(), 0);
        ReceiptInfo::record($permit->permit_id, ReceiptInfo::OFFICIAL, (string) mt_rand(1000000, 9999999), $issued->toDateString(), $est->classification === 'food' ? 500 : 300);
    }
}
