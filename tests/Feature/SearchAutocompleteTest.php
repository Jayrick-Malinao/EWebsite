<?php

namespace Tests\Feature;

use App\Models\ChildHealth;
use App\Models\HealthRecord;
use App\Models\HealthVisit;
use App\Models\Household;
use App\Models\Immunization;
use App\Models\MaternalCare;
use App\Models\Resident;
use App\Models\SeniorCitizen;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SearchAutocompleteTest extends TestCase
{
    use RefreshDatabase;

    public function test_selected_full_resident_name_filters_each_clinical_list(): void
    {
        $this->withoutVite()->actingAs(User::factory()->create(['role' => 'System Administrator', 'status' => 'active']));
        $matching = Resident::create([
            'first_name' => 'Ana', 'middle_name' => 'Maria', 'last_name' => 'Santos',
            'suffix' => 'Jr.', 'birth_date' => '1980-01-01', 'gender' => 'Female',
        ]);
        $other = Resident::create([
            'first_name' => 'Ana', 'middle_name' => 'Maria', 'last_name' => 'Cruz',
            'birth_date' => '1980-01-01', 'gender' => 'Female',
        ]);

        foreach ([$matching, $other] as $resident) {
            HealthRecord::create(['resident_id' => $resident->id]);
            HealthVisit::create(['resident_id' => $resident->id, 'visit_date' => '2026-01-01']);
            Immunization::create(['resident_id' => $resident->id, 'vaccine_name' => 'Test vaccine', 'date_administered' => '2026-01-01']);
            MaternalCare::create(['resident_id' => $resident->id]);
            ChildHealth::create(['resident_id' => $resident->id, 'assessment_date' => '2026-01-01']);
            SeniorCitizen::create(['resident_id' => $resident->id]);
        }

        foreach ([
            'residents.index', 'health-records.index', 'health-visits.index',
            'immunizations.index', 'maternal-care.index', 'child-health.index', 'senior-citizens.index',
        ] as $route) {
            $this->get(route($route, ['search' => $matching->full_name]))
                ->assertOk()
                ->assertSee('data-search-autocomplete', false)
                ->assertSee('data-autocomplete-name="'.e($matching->full_name).'"', false)
                ->assertDontSee($other->full_name);
        }
    }

    public function test_household_and_staff_suggestions_use_matching_names(): void
    {
        $this->withoutVite()->actingAs(User::factory()->create(['role' => 'System Administrator', 'status' => 'active']));
        Household::create([
            'household_code' => 'HH-000001', 'household_head_name' => 'Mara Santos',
            'address' => 'Purok 1, Esperanza, Pilar, Sorsogon', 'status' => 'Active',
        ]);
        User::factory()->create(['name' => 'Mara Santos', 'role' => 'Health Worker', 'status' => 'active']);

        foreach (['households.index', 'users.index'] as $route) {
            $this->get(route($route, ['search' => 'Mara']))
                ->assertOk()
                ->assertSee('data-search-autocomplete', false)
                ->assertSee('data-autocomplete-name="Mara Santos"', false);
        }
    }
}
