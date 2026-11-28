<?php

namespace Tests\Feature;

use App\Models\MedicalInventory;
use App\Models\Resident;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MedicalInventoryDestroyTest extends TestCase
{
    use RefreshDatabase;

    public function test_inventory_with_stock_out_history_cannot_be_deleted(): void
    {
        $this->travelTo(now(config('app.timezone'))->setDate(2026, 11, 27)->setTime(9, 30));
        $user = User::factory()->create([
            'role' => 'Health Worker',
            'status' => 'active',
        ]);
        $resident = Resident::query()->create([
            'first_name' => 'Maria',
            'middle_name' => 'Santos',
            'last_name' => 'Dela Cruz',
            'birth_date' => '1990-04-12',
            'gender' => 'Female',
        ]);
        $inventory = MedicalInventory::query()->create([
            'medicine_name' => 'Paracetamol',
            'expiry_date' => '2026-12-01',
            'quantity' => 5,
        ]);
        $transaction = $inventory->transactions()->create([
            'resident_id' => $resident->id,
            'released_by_id' => $user->id,
            'method' => 'Handed directly to resident',
            'purpose' => 'Treatment',
            'quantity' => 1,
            'released_at' => '2026-11-16 09:30:00',
        ]);

        $response = $this->actingAs($user)
            ->followingRedirects()
            ->delete(route('medical-inventories.destroy', $inventory));

        $response->assertOk()
            ->assertSee('This inventory item cannot be deleted because it has stock-out transaction history. Update the inventory record instead to preserve its history.');
        $this->assertDatabaseHas('medical_inventories', [
            'id' => $inventory->id,
        ]);
        $this->assertDatabaseHas('medical_inventory_transactions', [
            'id' => $transaction->id,
            'medical_inventory_id' => $inventory->id,
        ]);
    }

    public function test_inventory_without_stock_out_history_can_be_deleted(): void
    {
        $this->travelTo(now(config('app.timezone'))->setDate(2026, 11, 27)->setTime(9, 30));
        $user = User::factory()->create([
            'role' => 'Health Worker',
            'status' => 'active',
        ]);
        $inventory = MedicalInventory::query()->create([
            'medicine_name' => 'Paracetamol',
            'expiry_date' => '2026-12-01',
            'quantity' => 5,
        ]);

        $response = $this->actingAs($user)
            ->delete(route('medical-inventories.destroy', $inventory));

        $response->assertRedirect(route('medical-inventories.index'))
            ->assertSessionHas('success', 'Medical inventory item deleted successfully.');
        $this->assertDatabaseMissing('medical_inventories', [
            'id' => $inventory->id,
        ]);
    }

    public function test_expired_inventory_without_transaction_history_can_be_deleted(): void
    {
        $this->travelTo(now(config('app.timezone'))->setDate(2026, 11, 27)->setTime(9, 30));
        $inventory = MedicalInventory::query()->create([
            'medicine_name' => 'Expired Paracetamol',
            'expiry_date' => '2026-11-26',
            'quantity' => 5,
        ]);

        $this->actingAs(User::factory()->create(['role' => 'Health Worker', 'status' => 'active']))
            ->delete(route('medical-inventories.destroy', $inventory))
            ->assertRedirect(route('medical-inventories.index'))
            ->assertSessionHas('success', 'Medical inventory item deleted successfully.');

        $this->assertDatabaseMissing('medical_inventories', ['id' => $inventory->id]);
    }

    public function test_expired_inventory_with_transaction_history_can_be_removed_from_directory(): void
    {
        $this->travelTo(now(config('app.timezone'))->setDate(2026, 11, 27)->setTime(9, 30));
        $user = User::factory()->create([
            'role' => 'Health Worker',
            'status' => 'active',
        ]);
        $resident = Resident::query()->create([
            'first_name' => 'Maria',
            'middle_name' => 'Santos',
            'last_name' => 'Dela Cruz',
            'birth_date' => '1990-04-12',
            'gender' => 'Female',
        ]);
        $inventory = MedicalInventory::query()->create([
            'medicine_name' => 'Expired Paracetamol',
            'expiry_date' => '2026-11-27',
            'quantity' => 5,
        ]);
        $transaction = $inventory->transactions()->create([
            'resident_id' => $resident->id,
            'released_by_id' => $user->id,
            'method' => 'Handed directly to resident',
            'purpose' => 'Treatment',
            'quantity' => 1,
            'released_at' => '2026-11-16 09:30:00',
        ]);

        $this->actingAs($user)
            ->delete(route('medical-inventories.destroy', $inventory))
            ->assertRedirect(route('medical-inventories.index'))
            ->assertSessionHas('success', 'Medical inventory item deleted successfully.');

        $this->assertSoftDeleted($inventory);
        $this->assertDatabaseHas('medical_inventory_transactions', [
            'id' => $transaction->id,
            'medical_inventory_id' => $inventory->id,
        ]);
        $this->assertSame($inventory->id, $transaction->fresh()->medicalInventory->id);

        $this->get(route('medical-inventories.index'))
            ->assertOk()
            ->assertDontSee($inventory->medicine_name)
            ->assertSee('Total: 0 units');
        $this->get(route('medical-inventories.stock-out'))
            ->assertOk()
            ->assertDontSee($inventory->medicine_name);
        $this->post(route('medical-inventories.stock-out.store'), [
            'medical_inventory_id' => $inventory->id,
            'resident_id' => $resident->id,
            'purpose' => 'Treatment',
            'quantity' => 1,
            'confirmation' => '1',
        ])->assertSessionHasErrors('medical_inventory_id');
        $this->delete(route('medical-inventories.destroy', $inventory))->assertNotFound();
    }
}
