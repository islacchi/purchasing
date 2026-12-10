<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Preplist;
use App\Models\ProcuringEntity;
use App\Models\Project;
use App\Models\ProjectItem;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ActivityLogTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $this->seed(AdminUserSeeder::class);

        return User::where('name', 'admin')->firstOrFail();
    }

    public function test_preplist_create_writes_activity_log_row(): void
    {
        $user = $this->admin();

        $entity = ProcuringEntity::create([
            'name' => 'DOH Region VII',
            'type' => 'Regional Office',
        ]);

        $project = Project::create([
            'procuring_entity_id' => $entity->id,
            'created_by' => $user->id,
            'title' => 'Purchase of pharma supplies',
            'reference_no' => 'RF-2026-0042',
            'mode_of_procurement' => 'small_value',
            'amount_awarded' => 482000.00,
            'date_awarded' => '2026-07-03',
            'delivery_days' => 30,
            'notes' => 'Quarterly procurement of pharmaceutical supplies.',
        ]);

        $category = ItemCategory::create(['name' => 'drugs and medicines']);

        $item = Item::create([
            'category_id' => $category->id,
            'name' => 'Mefenamic Capsule - 500mg',
            'unit' => 'Box',
            'default_min_shelf_life_months' => 0,
        ]);

        $projectItem = ProjectItem::create([
            'project_id' => $project->id,
            'item_id' => $item->id,
            'quantity' => 50,
            'unit_cost' => 320.00,
            'awarded_unit_price' => 305.00,
            'fulfillment_status' => 'pending',
        ]);

        $this->actingAs($user)->post(route('preplist.store'), [
            'name' => 'July Region VII batch',
            'sources' => [$projectItem->id],
        ])->assertSessionHasNoErrors();

        $preplist = Preplist::firstOrFail();

        $this->assertDatabaseCount('activity_logs', 1);

        $log = ActivityLog::firstOrFail();

        $this->assertSame($user->id, $log->user_id);
        $this->assertSame('admin', $log->user_name);
        $this->assertSame('Administrator', $log->role_name);
        $this->assertSame('Created', $log->action);
        $this->assertSame('Preplist', $log->module);
        $this->assertSame('July Region VII batch', $log->record_label);
        $this->assertSame(Preplist::class, $log->subject_type);
        $this->assertSame($preplist->id, $log->subject_id);
        $this->assertNotNull($log->created_at);
    }

    public function test_supplier_create_writes_activity_log_row(): void
    {
        $user = $this->admin();

        $this->actingAs($user)->post(route('entities.store', ['type' => 'supplier']), [
            'name' => 'Triple Tact',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseCount('activity_logs', 1);

        $log = ActivityLog::firstOrFail();

        $this->assertSame('Created', $log->action);
        $this->assertSame('Entities', $log->module);
        $this->assertSame('Triple Tact', $log->record_label);
        $this->assertSame(Supplier::class, $log->subject_type);
        $this->assertSame($user->id, $log->user_id);
    }

    public function test_settings_logs_page_shows_real_activity_rows(): void
    {
        $user = $this->admin();

        $this->actingAs($user)->post(route('entities.store', ['type' => 'supplier']), [
            'name' => 'Triple Tact',
        ])->assertSessionHasNoErrors();

        $this->actingAs($user)
            ->get(route('settings.logs'))
            ->assertOk()
            ->assertSee('Triple Tact')
            ->assertSee('Entities')
            ->assertSee('Created')
            ->assertDontSee('dummy data');
    }

    public function test_settings_logs_page_swaps_inverted_date_range(): void
    {
        $user = $this->admin();
        $today = now()->toDateString();
        $yesterday = now()->subDay()->toDateString();

        $this->actingAs($user)->post(route('entities.store', ['type' => 'supplier']), [
            'name' => 'Triple Tact',
        ])->assertSessionHasNoErrors();

        $this->actingAs($user)
            ->get(route('settings.logs', ['from_date' => $today, 'to_date' => $yesterday]))
            ->assertOk()
            ->assertSee('range was swapped')
            ->assertSee('Triple Tact');
    }

    public function test_settings_logs_page_ignores_malformed_dates(): void
    {
        $user = $this->admin();

        $this->actingAs($user)
            ->get(route('settings.logs', ['from_date' => 'not-a-date', 'to_date' => '2026-02-31']))
            ->assertOk()
            ->assertSee('was not recognized');
    }

    public function test_settings_logs_date_range_includes_the_whole_end_day(): void
    {
        $user = $this->admin();
        $base = [
            'user_id' => $user->id,
            'user_name' => $user->name,
            'role_name' => 'Administrator',
            'action' => 'Created',
            'module' => 'Entities',
            'subject_type' => 'App\\Models\\Supplier',
            'subject_id' => 1,
        ];

        ActivityLog::create($base + [
            'record_label' => 'Old record',
            'created_at' => now()->subDays(2)->setTime(8, 0),
        ]);
        ActivityLog::create($base + [
            'record_label' => 'Late record',
            'created_at' => now()->setTime(23, 30),
        ]);

        $today = now()->toDateString();

        $this->actingAs($user)
            ->get(route('settings.logs', ['from_date' => $today, 'to_date' => $today]))
            ->assertOk()
            ->assertSee('Late record')
            ->assertDontSee('Old record');
    }

    public function test_failed_preplist_create_writes_no_activity_log_row(): void
    {
        $user = $this->admin();

        $this->actingAs($user)->post(route('preplist.store'), [
            'name' => 'Missing sources',
        ])->assertSessionHasErrors('sources');

        $this->assertDatabaseCount('activity_logs', 0);
    }
}
