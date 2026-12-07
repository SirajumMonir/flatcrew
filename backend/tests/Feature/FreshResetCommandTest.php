<?php

namespace Tests\Feature;

use App\Models\BazarExpense;
use App\Models\Deposit;
use App\Models\Flat;
use App\Models\FlatJoinRequest;
use App\Models\Meal;
use App\Models\MealRequest;
use App\Models\Message;
use App\Models\MessageReaction;
use App\Models\MessageRead;
use App\Models\MonthlyBill;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FreshResetCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_fresh_reset_command_wipes_all_tenant_data_and_storage_while_preserving_schema(): void
    {
        Storage::fake('public');

        $flat = Flat::factory()->create(['name' => 'Alpha Tower', 'flat_code' => 'FC-RESET1']);
        $manager = User::factory()->create([
            'flat_id' => $flat->id,
            'role' => 'manager',
            'status' => 'active',
            'email' => 'reset.mgr@flatcrew.test',
        ]);
        $flat->update(['created_by' => $manager->id]);

        $member = User::factory()->create([
            'flat_id' => $flat->id,
            'role' => 'member',
            'status' => 'active',
            'email' => 'reset.mem@flatcrew.test',
        ]);
        $member->createToken('test_token');

        Meal::create([
            'flat_id' => $flat->id,
            'user_id' => $member->id,
            'date' => '2026-12-07',
            'morning_meal' => true,
            'noon_meal' => false,
            'night_meal' => true,
        ]);
        MealRequest::create([
            'flat_id' => $flat->id,
            'user_id' => $member->id,
            'date' => '2026-12-07',
            'meal_slot' => 'noon_meal',
            'requested_state' => true,
            'status' => 'pending',
        ]);
        FlatJoinRequest::create([
            'flat_id' => $flat->id,
            'user_id' => $member->id,
            'status' => 'approved',
        ]);
        Deposit::create([
            'flat_id' => $flat->id,
            'user_id' => $member->id,
            'amount' => 1000,
            'payment_method' => 'Cash',
            'date' => '2026-12-07',
        ]);

        $receiptPath = UploadedFile::fake()->create('receipt.jpg', 10)->store('receipts', 'public');
        BazarExpense::create([
            'flat_id' => $flat->id,
            'user_id' => $manager->id,
            'title' => 'Groceries',
            'amount' => 450,
            'category' => 'bazar',
            'receipt_image' => $receiptPath,
            'date' => '2026-12-07',
        ]);

        MonthlyBill::create([
            'flat_id' => $flat->id,
            'month_year' => '2026-12',
            'electricity_bill' => 500,
            'gas_bill' => 200,
            'wifi_bill' => 300,
            'maid_bill' => 250,
            'other_fixed' => 0,
        ]);

        $chatPath = UploadedFile::fake()->create('photo.jpg', 10)->store('chat_media', 'public');
        $message = Message::create([
            'flat_id' => $flat->id,
            'user_id' => $manager->id,
            'body' => 'Clean start soon',
            'media_url' => '/storage/' . $chatPath,
            'media_type' => 'image',
        ]);
        MessageReaction::create([
            'flat_id' => $flat->id,
            'message_id' => $message->id,
            'user_id' => $member->id,
            'emoji' => '👍',
        ]);
        MessageRead::create([
            'flat_id' => $flat->id,
            'message_id' => $message->id,
            'user_id' => $member->id,
            'read_at' => now(),
        ]);

        $this->artisan('flatcrew:fresh-reset', ['--force' => true])
            ->assertExitCode(0);

        foreach ([
            'flats',
            'users',
            'meals',
            'meal_requests',
            'flat_join_requests',
            'deposits',
            'bazar_expenses',
            'monthly_bills',
            'messages',
            'message_reactions',
            'message_reads',
            'personal_access_tokens',
        ] as $table) {
            $this->assertDatabaseCount($table, 0);
        }

        // Schema and migrations remain completely intact
        $this->assertTrue(Schema::hasTable('migrations'));
        $this->assertGreaterThan(0, \Illuminate\Support\Facades\DB::table('migrations')->count());

        Storage::disk('public')->assertMissing($receiptPath);
        Storage::disk('public')->assertMissing($chatPath);

        // Fresh onboarding works immediately with previously used emails
        $this->postJson('/api/register', [
            'mode' => 'create',
            'flat_name' => 'Brand New Lobby',
            'name' => 'Fresh Manager',
            'email' => 'reset.mgr@flatcrew.test',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ])->assertCreated()
            ->assertJsonPath('user.role', 'manager');
    }
}
