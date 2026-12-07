<?php

namespace Tests\Feature;

use App\Models\Deposit;
use App\Models\Flat;
use App\Models\Meal;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RbacAndManagerTransferTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_cannot_access_manager_only_mutations_but_can_view_and_chat(): void
    {
        $manager = User::factory()->create(['role' => 'manager']);
        $member = User::factory()->create(['role' => 'member']);
        $msg = Message::create([
            'flat_id' => $manager->flat_id,
            'user_id' => $manager->id,
            'body' => 'Monthly meeting tonight',
            'media_type' => 'text',
        ]);

        Sanctum::actingAs($member);

        // Blocked manager-only actions -> 403
        $this->postJson('/api/meals', [
            'date' => '2026-12-07',
            'morning_meal' => false,
            'noon_meal' => true,
            'night_meal' => true,
        ])->assertForbidden();
        $this->postJson('/api/deposits', [
            'user_id' => $member->id,
            'amount' => 500,
            'date' => '2026-12-06',
        ])->assertForbidden();
        $this->postJson('/api/expenses', [
            'title' => 'Rice',
            'amount' => 300,
            'category' => 'bazar',
            'date' => '2026-12-06',
        ])->assertForbidden();
        $this->putJson('/api/bills', [
            'month_year' => '2026-12',
            'wifi_bill' => 1000,
        ])->assertForbidden();
        $this->putJson('/api/manager/transfer', ['new_manager_id' => $member->id])->assertForbidden();
        $this->getJson('/api/join-requests')->assertForbidden();
        $this->deleteJson("/api/members/{$manager->id}")->assertForbidden();

        // Allowed read, meal request, and community chat actions (including same-flat pin/unpin)
        $this->getJson('/api/deposits')->assertOk();
        $this->getJson('/api/expenses')->assertOk();
        $this->getJson('/api/bills')->assertOk();
        $this->getJson('/api/finance/summary')->assertOk();
        $this->getJson('/api/members')->assertOk();
        $this->getJson('/api/messages')->assertOk();
        $this->patchJson("/api/messages/{$msg->id}/pin")->assertOk()->assertJsonPath('chat_message.is_pinned', true);
        $this->patchJson("/api/messages/{$msg->id}/pin")->assertOk()->assertJsonPath('chat_message.is_pinned', false);
        $this->postJson('/api/messages', ['body' => 'Hello flatmates!'])->assertCreated();
    }

    public function test_manager_can_perform_admin_actions_and_pin_notices(): void
    {
        $manager = User::factory()->create(['role' => 'manager']);
        $member = User::factory()->create(['role' => 'member']);
        $msg = Message::create([
            'flat_id' => $manager->flat_id,
            'user_id' => $manager->id,
            'body' => 'Gas bill due on 10th',
            'media_type' => 'text',
        ]);

        Sanctum::actingAs($manager);

        $this->postJson('/api/meals', [
            'user_id' => $member->id,
            'date' => '2026-12-07',
            'morning_meal' => true,
            'noon_meal' => false,
            'night_meal' => true,
        ])->assertOk();
        $this->postJson('/api/deposits', [
            'user_id' => $member->id,
            'amount' => 1500,
            'date' => '2026-12-06',
        ])->assertCreated();
        $this->postJson('/api/expenses', [
            'title' => 'Chicken & Rice',
            'amount' => 650,
            'category' => 'bazar',
            'date' => '2026-12-06',
        ])->assertCreated();
        $this->putJson('/api/bills', [
            'month_year' => '2026-12',
            'wifi_bill' => 1200,
        ])->assertOk();

        $this->patchJson("/api/messages/{$msg->id}/pin")
            ->assertOk()
            ->assertJsonPath('chat_message.is_pinned', true);

        $this->getJson('/api/messages')
            ->assertOk()
            ->assertJsonCount(1, 'pinned_messages')
            ->assertJsonPath('pinned_messages.0.id', $msg->id);

        $this->patchJson("/api/messages/{$msg->id}/pin")
            ->assertOk()
            ->assertJsonPath('chat_message.is_pinned', false);
    }

    public function test_manager_transfer_validates_target_and_swaps_roles_atomically(): void
    {
        $manager = User::factory()->create(['role' => 'manager', 'status' => 'active']);
        $member = User::factory()->create(['role' => 'member', 'status' => 'active']);
        $inactive = User::factory()->create(['role' => 'member', 'status' => 'inactive']);

        Sanctum::actingAs($manager);

        // Cannot transfer to self or inactive member
        $this->putJson('/api/manager/transfer', ['new_manager_id' => $manager->id])
            ->assertStatus(422);
        $this->putJson('/api/manager/transfer', ['new_manager_id' => $inactive->id])
            ->assertStatus(422);

        // Valid transfer
        $transfer = $this->putJson('/api/manager/transfer', ['new_manager_id' => $member->id]);
        $transfer->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('user.role', 'member')
            ->assertJsonPath('new_manager.id', $member->id)
            ->assertJsonPath('new_manager.role', 'manager');

        $this->assertDatabaseHas('users', ['id' => $manager->id, 'role' => 'member']);
        $this->assertDatabaseHas('users', ['id' => $member->id, 'role' => 'manager']);

        // Former manager is now blocked from manager-only endpoints
        Sanctum::actingAs($manager->fresh());
        $this->putJson('/api/bills', ['month_year' => '2026-12', 'wifi_bill' => 999])->assertForbidden();

        // New manager now has manager clearance
        Sanctum::actingAs($member->fresh());
        $this->putJson('/api/bills', ['month_year' => '2026-12', 'wifi_bill' => 1100])->assertOk();
    }

    public function test_manager_can_kick_member_and_immediately_revoke_access(): void
    {
        $manager = User::factory()->create(['role' => 'manager', 'status' => 'active']);
        $member = User::factory()->create([
            'flat_id' => $manager->flat_id,
            'role' => 'member',
            'status' => 'active',
            'email' => 'kicked@flatcrew.test',
        ]);
        $member->createToken('active_device_token');
        $this->assertDatabaseCount('personal_access_tokens', 1);

        Sanctum::actingAs($manager);

        // Manager cannot kick self
        $this->deleteJson("/api/members/{$manager->id}")->assertStatus(422);

        // Manager removes member from lobby -> hard-purged from users & tokens, freeing email immediately
        $this->deleteJson("/api/members/{$member->id}")
            ->assertOk()
            ->assertJsonPath('removed_user_id', $member->id)
            ->assertJsonPath('freed_email', 'kicked@flatcrew.test');

        $this->assertDatabaseMissing('users', [
            'id' => $member->id,
            'email' => 'kicked@flatcrew.test',
        ]);
        $this->assertDatabaseCount('personal_access_tokens', 0);

        // Freed email can immediately register a brand new flat without "email already taken"
        $this->postJson('/api/register', [
            'mode' => 'create',
            'flat_name' => 'Rejoined Flat',
            'name' => 'Rejoined Operator',
            'email' => 'kicked@flatcrew.test',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ])->assertCreated()
            ->assertJsonPath('user.email', 'kicked@flatcrew.test')
            ->assertJsonPath('user.role', 'manager');
    }

    public function test_manager_can_delete_lobby_with_full_cascade_purge_and_email_reuse(): void
    {
        $flat = Flat::factory()->create(['name' => 'Purge Tower', 'flat_code' => 'FC-PURGE1']);
        $manager = User::factory()->create([
            'flat_id' => $flat->id,
            'role' => 'manager',
            'status' => 'active',
            'email' => 'purge.mgr@flatcrew.test',
        ]);
        $flat->update(['created_by' => $manager->id]);

        $member = User::factory()->create([
            'flat_id' => $flat->id,
            'role' => 'member',
            'status' => 'active',
            'email' => 'purge.mem@flatcrew.test',
        ]);

        Meal::create([
            'flat_id' => $flat->id,
            'user_id' => $member->id,
            'date' => '2026-12-07',
            'morning_meal' => true,
            'noon_meal' => true,
            'night_meal' => false,
        ]);
        Deposit::create([
            'flat_id' => $flat->id,
            'user_id' => $member->id,
            'amount' => 1500,
            'payment_method' => 'Cash',
            'date' => '2026-12-07',
        ]);
        Message::create([
            'flat_id' => $flat->id,
            'user_id' => $manager->id,
            'body' => 'Final notice',
            'media_type' => 'text',
        ]);
        $manager->createToken('mgr_tok');
        $member->createToken('mem_tok');

        // Member cannot delete lobby (403)
        Sanctum::actingAs($member);
        $this->deleteJson('/api/lobby', ['confirm_code' => 'FC-PURGE1'])->assertForbidden();

        // Manager must provide matching flat invite code
        Sanctum::actingAs($manager);
        $this->deleteJson('/api/lobby', ['confirm_code' => 'WRONG-CODE'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['confirm_code']);

        // Valid delete cascades flat, all users, tenant rows, and tokens
        $this->deleteJson('/api/lobby', ['confirm_code' => 'fc-purge1'])
            ->assertOk()
            ->assertJsonPath('deleted_flat_id', $flat->id);

        $this->assertDatabaseMissing('flats', ['id' => $flat->id]);
        $this->assertDatabaseMissing('users', ['email' => 'purge.mgr@flatcrew.test']);
        $this->assertDatabaseMissing('users', ['email' => 'purge.mem@flatcrew.test']);
        $this->assertDatabaseCount('meals', 0);
        $this->assertDatabaseCount('deposits', 0);
        $this->assertDatabaseCount('messages', 0);
        $this->assertDatabaseCount('personal_access_tokens', 0);

        // Both Gmail/email addresses are now completely freed for fresh onboarding
        $this->postJson('/api/register', [
            'mode' => 'create',
            'flat_name' => 'Reborn Flat',
            'name' => 'Reborn Manager',
            'email' => 'purge.mgr@flatcrew.test',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ])->assertCreated()
            ->assertJsonPath('user.role', 'manager');
    }
}

