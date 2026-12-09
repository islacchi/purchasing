<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\PoCartItem;
use App\Models\Preplist;
use App\Models\PreplistItem;
use App\Models\ProcuringEntity;
use App\Models\Project;
use App\Models\ProjectItem;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Quotation;
use App\Models\QuotationItem;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MixedBoxSizeTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $this->seed(AdminUserSeeder::class);

        return User::where('name', 'admin')->firstOrFail();
    }

    private function entity(): ProcuringEntity
    {
        return ProcuringEntity::create([
            'name' => 'DOH Region VII',
            'type' => 'Regional Office',
        ]);
    }

    private function project(User $user, ProcuringEntity $entity, array $overrides = []): Project
    {
        return Project::create(array_merge([
            'procuring_entity_id' => $entity->id,
            'created_by' => $user->id,
            'title' => 'Purchase of pharma supplies',
            'reference_no' => 'RF-2026-0042',
            'mode_of_procurement' => 'small_value',
            'amount_awarded' => 482000.00,
            'date_awarded' => '2026-07-03',
            'delivery_days' => 30,
        ], $overrides));
    }

    private function item(array $overrides = []): Item
    {
        $category = ItemCategory::firstOrCreate([
            'name' => $overrides['category'] ?? 'drugs and medicines',
        ]);

        return Item::create([
            'category_id' => $category->id,
            'name' => $overrides['name'] ?? 'Shared Item',
            'unit' => $overrides['unit'] ?? 'Box',
            'default_min_shelf_life_months' => 0,
            'box_size' => $overrides['box_size'] ?? null,
        ]);
    }

    private function projectItem(Project $project, Item $item, array $overrides = []): ProjectItem
    {
        return ProjectItem::create(array_merge([
            'project_id' => $project->id,
            'item_id' => $item->id,
            'quantity' => 5,
            'unit_cost' => 10.00,
            'awarded_unit_price' => 9.00,
            'fulfillment_status' => 'pending',
        ], $overrides));
    }

    private function compile(User $user, array $sources): Preplist
    {
        $this->actingAs($user)
            ->post(route('preplist.store'), [
                'name' => 'Mixed pack batch',
                'sources' => array_map(fn (ProjectItem $source) => $source->id, $sources),
            ])
            ->assertSessionHasNoErrors();

        return Preplist::query()->latest('id')->firstOrFail();
    }

    private function line(): PreplistItem
    {
        return PreplistItem::query()
            ->with(['item', 'sources.projectItem.item'])
            ->firstOrFail();
    }

    private function quotation(User $user, Preplist $preplist, Supplier $supplier): Quotation
    {
        Storage::disk('local')->put('quotations/test-'.$supplier->id.'.xlsx', 'dummy-content');

        return Quotation::create([
            'preplist_id' => $preplist->id,
            'supplier_id' => $supplier->id,
            'created_by' => $user->id,
            'rfq_number' => 'RFQ-'.now()->year.'-0001',
            'generated_at' => now(),
            'document_path' => 'quotations/test-'.$supplier->id.'.xlsx',
            'document_name' => 'quotation.xlsx',
            'document_size' => strlen('dummy-content'),
        ]);
    }

    public function test_blank_source_inherits_the_only_explicit_pack(): void
    {
        $user = $this->admin();
        $entity = $this->entity();
        $item = $this->item();

        $blank = $this->projectItem(
            $this->project($user, $entity, ['title' => 'Project A', 'reference_no' => 'RF-A']),
            $item,
            ['quantity' => 5],
        );
        $packed = $this->projectItem(
            $this->project($user, $entity, ['title' => 'Project B', 'reference_no' => 'RF-B']),
            $item,
            ['quantity' => 3, 'box_size' => 100, 'box_size_overridden' => true],
        );

        $this->compile($user, [$blank, $packed]);
        $line = $this->line();

        $this->assertFalse($line->hasMixedBoxSizes());
        $this->assertSame(100, $line->boxSize());
        $this->assertSame(800, $line->remainingPieces());
        $this->assertSame(8, $line->displayQuantity());
        $this->assertSame('Box', $line->displayUnit());

        $blankSource = $line->sources->firstWhere('project_item_id', $blank->id);
        $this->assertSame(100, $line->sourceBoxSize($blankSource));
        $this->assertTrue($line->sourceInheritsBoxSize($blankSource));
        $this->assertSame(500, $line->sourcePieces($blankSource));
        $this->assertSame(5, $line->sourceDisplayQuantity($blankSource));

        $this->actingAs($user)
            ->get(route('preplist.show', ['preplist' => $line->preplist_id]))
            ->assertOk()
            ->assertSee('inherits 100/box from another project');
    }

    public function test_conflicting_packs_show_the_line_total_in_pieces(): void
    {
        $user = $this->admin();
        $entity = $this->entity();
        $item = $this->item();

        $hundred = $this->projectItem(
            $this->project($user, $entity, ['title' => 'Project A', 'reference_no' => 'RF-A']),
            $item,
            ['quantity' => 5, 'box_size' => 100, 'box_size_overridden' => true],
        );
        $fifty = $this->projectItem(
            $this->project($user, $entity, ['title' => 'Project B', 'reference_no' => 'RF-B']),
            $item,
            ['quantity' => 3, 'box_size' => 50, 'box_size_overridden' => true],
        );

        $preplist = $this->compile($user, [$hundred, $fifty]);
        $line = $this->line();

        $this->assertTrue($line->hasMixedBoxSizes());
        $this->assertNull($line->boxSize());
        $this->assertSame([100, 50], $line->boxSizes());
        $this->assertSame(650, $line->remainingPieces());
        $this->assertSame(650, $line->displayQuantity());
        $this->assertSame('pcs', $line->displayUnit());

        $sourceA = $line->sources->firstWhere('project_item_id', $hundred->id);
        $sourceB = $line->sources->firstWhere('project_item_id', $fifty->id);
        $this->assertSame(500, $line->sourcePieces($sourceA));
        $this->assertSame(150, $line->sourcePieces($sourceB));
        $this->assertSame(5, $line->sourceDisplayQuantity($sourceA));
        $this->assertSame(3, $line->sourceDisplayQuantity($sourceB));
        $this->assertSame('Box', $line->sourceDisplayUnit($sourceA));

        $this->actingAs($user)
            ->get(route('preplist.show', ['preplist' => $preplist->id]))
            ->assertOk()
            ->assertSee('Mixed box sizes (100 / 50)')
            ->assertSee('650')
            ->assertSee('500 pcs')
            ->assertSee('150 pcs');
    }

    public function test_saving_a_blank_pack_does_not_clear_another_projects_pack(): void
    {
        $user = $this->admin();
        $entity = $this->entity();

        $payload = [
            'procuring_entity_id' => $entity->id,
            'mode_of_procurement' => 'small_value',
            'amount_awarded' => 5000,
            'date_awarded' => '2026-07-03',
            'delivery_days' => 30,
        ];

        $this->actingAs($user)->post(route('projects.store'), $payload + [
            'title' => 'Project A',
            'reference_no' => 'RF-A',
            'items' => [[
                'description' => 'Shared Item',
                'category' => 'drugs and medicines',
                'unit' => 'Box',
                'box_size' => 100,
                'quantity' => 5,
                'in_stock' => 0,
                'unit_cost' => 10,
                'quoted_price' => 9,
            ]],
        ])->assertSessionHasNoErrors();

        $this->actingAs($user)->post(route('projects.store'), $payload + [
            'title' => 'Project B',
            'reference_no' => 'RF-B',
            'items' => [[
                'description' => 'Shared Item',
                'category' => 'drugs and medicines',
                'unit' => 'Box',
                'box_size' => null,
                'quantity' => 3,
                'in_stock' => 0,
                'unit_cost' => 10,
                'quoted_price' => 9,
            ]],
        ])->assertSessionHasNoErrors();

        $this->assertSame(1, Item::query()->count());
        $item = Item::query()->firstOrFail();
        $this->assertSame(100, (int) $item->box_size);

        $packed = ProjectItem::query()
            ->whereHas('project', fn ($query) => $query->where('reference_no', 'RF-A'))
            ->firstOrFail();
        $blank = ProjectItem::query()
            ->whereHas('project', fn ($query) => $query->where('reference_no', 'RF-B'))
            ->firstOrFail();

        $this->assertSame(100, $packed->boxSize());
        $this->assertNull($blank->boxSize());
        $this->assertTrue((bool) $blank->box_size_overridden);

        $preplist = $this->compile($user, [$packed, $blank]);
        $line = $this->line();

        $this->assertFalse($line->hasMixedBoxSizes());
        $this->assertSame(100, $line->boxSize());
        $this->assertSame(800, $line->remainingPieces());
        $this->assertSame(8, $line->displayQuantity());
    }

    public function test_quotation_comparison_uses_pieces_for_a_mixed_line(): void
    {
        $user = $this->admin();
        $entity = $this->entity();
        $item = $this->item();
        $supplier = Supplier::create(['name' => 'Mixed Pack Supplier']);

        $hundred = $this->projectItem(
            $this->project($user, $entity, ['title' => 'Project A', 'reference_no' => 'RF-A']),
            $item,
            ['quantity' => 5, 'box_size' => 100, 'box_size_overridden' => true],
        );
        $fifty = $this->projectItem(
            $this->project($user, $entity, ['title' => 'Project B', 'reference_no' => 'RF-B']),
            $item,
            ['quantity' => 3, 'box_size' => 50, 'box_size_overridden' => true],
        );

        $preplist = $this->compile($user, [$hundred, $fifty]);
        $line = $this->line();
        $quotation = $this->quotation($user, $preplist, $supplier);

        QuotationItem::create([
            'quotation_id' => $quotation->id,
            'preplist_item_id' => $line->id,
            'unit_price' => 500.00,
            'supplier_box_size' => 50,
            'quoted_at' => now(),
        ]);

        $this->actingAs($user)
            ->get(route('quotation.show-preplist', ['preplist' => $preplist->id]))
            ->assertOk()
            ->assertSee('Mixed packs (100 / 50)')
            ->assertSee('650 pcs')
            ->assertSee('Mixed source packs · 13 boxes needed');
    }

    public function test_comparison_labels_the_normalised_price_per_piece(): void
    {
        $user = $this->admin();
        $entity = $this->entity();
        $item = $this->item(); // catalog unit: Box
        $supplier = Supplier::create(['name' => 'Small Box Supplier']);

        $source = $this->projectItem($this->project($user, $entity), $item, ['quantity' => 5]);

        $preplist = $this->compile($user, [$source]);
        $line = $this->line();
        $quotation = $this->quotation($user, $preplist, $supplier);

        QuotationItem::create([
            'quotation_id' => $quotation->id,
            'preplist_item_id' => $line->id,
            'unit_price' => 105.00,
            'supplier_box_size' => 5,
            'quoted_at' => now(),
        ]);

        $this->actingAs($user)
            ->get(route('quotation.show-preplist', ['preplist' => $preplist->id]))
            ->assertOk()
            // 105 per box of 5 = 21 per piece: the normalised price is
            // labelled pc, not the item's catalog unit (Box).
            ->assertSee('21.00')
            ->assertSee('/ pc')
            ->assertSee('Lowest per-pc price')
            ->assertSee('box of 5');
    }

    public function test_cart_orders_enough_supplier_boxes_to_cover_mixed_pieces(): void
    {
        $user = $this->admin();
        $entity = $this->entity();
        $item = $this->item();
        $supplier = Supplier::create(['name' => 'Mixed Pack Supplier']);

        $hundred = $this->projectItem(
            $this->project($user, $entity, ['title' => 'Project A', 'reference_no' => 'RF-A']),
            $item,
            ['quantity' => 5, 'box_size' => 100, 'box_size_overridden' => true, 'awarded_unit_price' => 12.00],
        );
        $fifty = $this->projectItem(
            $this->project($user, $entity, ['title' => 'Project B', 'reference_no' => 'RF-B']),
            $item,
            ['quantity' => 3, 'box_size' => 50, 'box_size_overridden' => true, 'awarded_unit_price' => 9.00],
        );

        $preplist = $this->compile($user, [$hundred, $fifty]);
        $line = $this->line();
        $quotation = $this->quotation($user, $preplist, $supplier);

        $quotationItem = QuotationItem::create([
            'quotation_id' => $quotation->id,
            'preplist_item_id' => $line->id,
            'unit_price' => 500.00,
            'supplier_box_size' => 50,
            'quoted_at' => now(),
        ]);

        $this->actingAs($user)
            ->post(route('po-cart.add'), ['quotation_item_id' => $quotationItem->id])
            ->assertSessionHasNoErrors();

        $this->assertSame(13, (int) PoCartItem::query()->firstOrFail()->qty);

        $this->actingAs($user)
            ->get(route('po-cart'))
            ->assertOk()
            ->assertSee('mixed packs (100 / 50)')
            ->assertSee('650 needed');

        $this->actingAs($user)
            ->post(route('po-cart.checkout'))
            ->assertSessionHasNoErrors();

        $po = PurchaseOrder::query()->firstOrFail();
        $poLine = PurchaseOrderItem::query()->firstOrFail();

        $this->assertSame(13, (int) $poLine->qty);
        $this->assertSame(50, (int) $poLine->box_size);
        $this->assertTrue($poLine->trackedInPieces());
        $this->assertSame(650, $poLine->orderedPieces());

        // "Quoted Price" comes from the projects, not the supplier's live
        // quotation. Two projects share this line (12.00 and 9.00), so the
        // column is labelled "Average Quoted Price" and shows 10.50.
        $this->assertSame(10.5, $poLine->projectQuotedPrice());

        $this->assertSame(650, (int) $poLine->allocations()->sum('qty'));

        $this->actingAs($user)
            ->get(route('purchase-order.show', ['purchaseOrder' => $po->id]))
            ->assertOk()
            ->assertSee('Average Quoted Price')
            ->assertSee('Mixed box sizes (100 / 50)')
            ->assertSee('650 pcs ordered in supplier boxes.')
            ->assertSee('10.50');

        $this->actingAs($user)
            ->get(route('purchase-order.pdf', ['purchaseOrder' => $po->id]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_local_purchase_of_a_mixed_line_stays_in_pieces(): void
    {
        $user = $this->admin();
        $entity = $this->entity();
        $item = $this->item();
        $supplier = Supplier::create(['name' => 'Local Store']);

        $hundred = $this->projectItem(
            $this->project($user, $entity, ['title' => 'Project A', 'reference_no' => 'RF-A']),
            $item,
            ['quantity' => 5, 'box_size' => 100, 'box_size_overridden' => true],
        );
        $fifty = $this->projectItem(
            $this->project($user, $entity, ['title' => 'Project B', 'reference_no' => 'RF-B']),
            $item,
            ['quantity' => 3, 'box_size' => 50, 'box_size_overridden' => true],
        );

        $preplist = $this->compile($user, [$hundred, $fifty]);
        $line = $this->line();

        $this->actingAs($user)
            ->post(route('preplist.local-purchase.store', ['preplist' => $preplist->id]), [
                'supplier_id' => $supplier->id,
                'selected' => [$line->id],
                'lines' => [$line->id => ['qty' => 650, 'unit_price' => '10.00']],
            ])
            ->assertSessionHasNoErrors();

        $poLine = PurchaseOrderItem::query()->firstOrFail();
        $this->assertSame(650, (int) $poLine->qty);
        $this->assertNull($poLine->box_size);
        $this->assertSame(650, $poLine->orderedPieces());
        $this->assertSame(650, (int) $poLine->allocations()->sum('qty'));
    }

    public function test_a_mixed_line_receipt_credits_each_project_exactly_its_pieces(): void
    {
        $user = $this->admin();
        $entity = $this->entity();
        $item = $this->item();
        $supplier = Supplier::create(['name' => 'Local Store']);

        $hundred = $this->projectItem(
            $this->project($user, $entity, ['title' => 'Project A', 'reference_no' => 'RF-A']),
            $item,
            ['quantity' => 5, 'box_size' => 100, 'box_size_overridden' => true],
        );
        $fifty = $this->projectItem(
            $this->project($user, $entity, ['title' => 'Project B', 'reference_no' => 'RF-B']),
            $item,
            ['quantity' => 3, 'box_size' => 50, 'box_size_overridden' => true],
        );

        $preplist = $this->compile($user, [$hundred, $fifty]);
        $line = $this->line();

        $this->actingAs($user)
            ->post(route('preplist.local-purchase.store', ['preplist' => $preplist->id]), [
                'supplier_id' => $supplier->id,
                'selected' => [$line->id],
                'lines' => [$line->id => ['qty' => 650, 'unit_price' => '10.00']],
            ])
            ->assertSessionHasNoErrors();

        $po = PurchaseOrder::query()->firstOrFail();
        $poLine = PurchaseOrderItem::query()->firstOrFail();

        // The mixed line has no pack, so it is received in pieces. Each
        // project is credited its own pieces (500 + 150), never multiplied
        // by its requirement pack again.
        $this->actingAs($user)
            ->post(route('purchase-order.bought', ['purchaseOrder' => $po->id]), [
                'quantities' => [$poLine->id => 650],
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(650, (int) $poLine->fresh()->receipts()->sum('received_qty'));
        $this->assertSame(500, (int) $hundred->fresh()->in_stock);
        $this->assertSame(150, (int) $fifty->fresh()->in_stock);
    }
}
