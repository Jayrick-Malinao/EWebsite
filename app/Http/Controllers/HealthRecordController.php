<?php

namespace App\Http\Controllers;

use App\Models\HealthRecord;
use App\Models\Resident;
use App\Rules\PersonName;
use App\Rules\PhilippineMobileNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class HealthRecordController extends Controller
{
    /**
     * Display a listing of health records.
     */
    public function index(Request $request): View
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
        ]);

        $search = $request->string('search')->trim()->toString();

        $healthRecords = HealthRecord::query()
            ->with('resident')
            ->when($search !== '', function ($query) use ($search) {
                $query->whereHas('resident', function ($query) use ($search) {
                    $query->whereNameMatches($search)
                        ->orWhere('philhealth_number', 'like', "%{$search}%");
                });
            })
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return view('health-records.index', [
            'healthRecords' => $healthRecords,
            'search' => $search,
        ]);
    }

    /**
     * Show the form for creating a health record.
     */
    public function create(): View
    {
        /*
         * Only residents without an existing health record
         * can be selected for a new health record.
         */
        $residents = Resident::query()
            ->whereDoesntHave('healthRecord')
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get();

        return view('health-records.create', [
            'residents' => $residents,
        ]);
    }

    /**
     * Store a newly created health record.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateHealthRecord($request);
        $validated['emergency_contact_name'] = $this->joinEmergencyContactName($validated);
        unset(
            $validated['emergency_contact_first_name'],
            $validated['emergency_contact_middle_name'],
            $validated['emergency_contact_last_name']
        );

        /*
         * Protect against creating a second health record
         * for the same resident.
         */
        if (
            HealthRecord::query()
                ->where('resident_id', $validated['resident_id'])
                ->exists()
        ) {
            return back()
                ->withErrors([
                    'resident_id' => 'This resident already has a health record.',
                ])
                ->withInput();
        }

        HealthRecord::create($validated);

        return redirect()
            ->route('health-records.index')
            ->with('success', 'Health record created successfully.');
    }

    /**
     * Display a specific health record.
     */
    public function show(HealthRecord $healthRecord): View
    {
        $healthRecord->load('resident');

        return view('health-records.show', [
            'healthRecord' => $healthRecord,
        ]);
    }

    /**
     * Show the form for editing a health record.
     */
    public function edit(HealthRecord $healthRecord): View
    {
        $healthRecord->load('resident');

        return view('health-records.edit', [
            'healthRecord' => $healthRecord,
            'emergencyContactNameParts' => $this->splitEmergencyContactName(
                $healthRecord->emergency_contact_name
            ),
        ]);
    }

    /**
     * Update a health record.
     */
    public function update(
        Request $request,
        HealthRecord $healthRecord
    ): RedirectResponse {
        $validated = $this->validateHealthRecord(
            $request,
            $healthRecord
        );
        $validated['emergency_contact_name'] = $this->joinEmergencyContactName($validated);
        unset(
            $validated['emergency_contact_first_name'],
            $validated['emergency_contact_middle_name'],
            $validated['emergency_contact_last_name']
        );

        /*
         * The resident_id rule keeps this health record assigned
         * to its original resident.
         */
        $healthRecord->update($validated);

        return redirect()
            ->route('health-records.index')
            ->with('success', 'Health record updated successfully.');
    }

    /**
     * Delete a health record.
     */
    public function destroy(HealthRecord $healthRecord): RedirectResponse
    {
        $healthRecord->delete();

        return redirect()
            ->route('health-records.index')
            ->with('success', 'Health record deleted successfully.');
    }

    /**
     * Validate health record data.
     */
    private function validateHealthRecord(
        Request $request,
        ?HealthRecord $healthRecord = null
    ): array {
        foreach ([
            'allergies',
            'chronic_conditions',
            'medical_history',
            'current_medications',
            'disabilities',
            'family_medical_history',
            'emergency_contact_first_name',
            'emergency_contact_middle_name',
            'emergency_contact_last_name',
            'notes',
        ] as $field) {
            $value = $request->input($field);
            if (is_string($value) && $value !== '') {
                $request->merge([
                    $field => mb_strtoupper(mb_substr($value, 0, 1, 'UTF-8'), 'UTF-8')
                        .mb_substr($value, 1, null, 'UTF-8'),
                ]);
            }
        }

        return $request->validate([
            'resident_id' => [
                'required',
                'integer',
                $healthRecord
                    ? Rule::in([(string) $healthRecord->resident_id])
                    : 'exists:residents,id',
                Rule::unique('health_records', 'resident_id')
                    ->ignore($healthRecord?->id),
            ],

            'blood_type' => [
                'nullable',
                Rule::in(['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-']),
            ],

            'allergies' => [
                'nullable',
                'string',
                'max:5000',
            ],

            'chronic_conditions' => [
                'nullable',
                'string',
                'max:5000',
            ],

            'medical_history' => [
                'nullable',
                'string',
                'max:5000',
            ],

            'current_medications' => [
                'nullable',
                'string',
                'max:5000',
            ],

            'disabilities' => [
                'nullable',
                'string',
                'max:5000',
            ],

            'family_medical_history' => [
                'nullable',
                'string',
                'max:5000',
            ],

            'emergency_contact_first_name' => [
                'nullable',
                'string',
                'max:100',
                new PersonName($healthRecord !== null),
            ],

            'emergency_contact_middle_name' => [
                'nullable',
                'string',
                'max:100',
                new PersonName($healthRecord !== null),
            ],

            'emergency_contact_last_name' => [
                'nullable',
                'string',
                'max:100',
                new PersonName($healthRecord !== null),
            ],

            'emergency_contact_number' => [
                'nullable',
                'string',
                'max:13',
                new PhilippineMobileNumber($healthRecord ? null : $request),
            ],

            'emergency_contact_relationship' => [
                'nullable',
                'string',
                'max:100',
            ],

            'notes' => [
                'nullable',
                'string',
                'max:5000',
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function joinEmergencyContactName(array $validated): ?string
    {
        $nameParts = array_filter([
            $validated['emergency_contact_first_name'] ?? null,
            $validated['emergency_contact_middle_name'] ?? null,
            $validated['emergency_contact_last_name'] ?? null,
        ], fn (?string $namePart): bool => filled($namePart));

        return $nameParts === [] ? null : implode(' ', $nameParts);
    }

    /**
     * @return array{first_name: string, middle_name: string, last_name: string}
     */
    private function splitEmergencyContactName(?string $name): array
    {
        $nameParts = preg_split('/\s+/', trim((string) $name), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return [
            'first_name' => $nameParts[0] ?? '',
            'middle_name' => count($nameParts) > 2
                ? implode(' ', array_slice($nameParts, 1, -1))
                : '',
            'last_name' => count($nameParts) > 1 ? $nameParts[array_key_last($nameParts)] : '',
        ];
    }
}
