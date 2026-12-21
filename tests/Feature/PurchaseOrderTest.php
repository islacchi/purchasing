<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\ItemCategory;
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
use App\Support\PurchaseOrderCreator;
use Carbon\Carbon;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchaseOrderTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $this->seed(AdminUserSeeder::class);

        return User::where('name', 'admin')->firstOrFail();
    }

    private function viewer(): User
    {
        $this->seed(AdminUserSeeder::class);

        return User::where('email', 'user2@example.com')->firstOrFail();
    }

    private function procurementOfficer(): User
    {
        $this->seed(AdminUserSeeder::class);

        return User::where('email', 'user1@example.com')->firstOrFail();
    }

    private static int $poSequence = 9000;

    private function makePurchaseOrder(User $user, string $status = PurchaseOrder::STATUS_DRAFT): PurchaseOrder
    {
        // Fixtures are built as an administrator; the $user argument only sets
        // who owns the created rows (used by the delete tests as the actor).
        $quoted = $this->quotedQuotation($this->admin());
        $quotation = $quoted['quotation'];

        $purchaseOrder = PurchaseOrder::create([
            'quotation_id' => $quotation->id,
            'supplier_id' => $quoted['supplier']->id,
            'created_by' => $user->id,
            'po_number' => sprintf('PO-%d-%04d', now()->year, ++self::$poSequence),
            'status' => $status,
            'issued_on' => $status === PurchaseOrder::STATUS_DRAFT ? null : today(),
        ]);

        foreach ($quoted['items'] as $item) {
            PurchaseOrderItem::create([
                'purchase_order_id' => $purchaseOrder->id,
                'quotation_item_id' => $item['quotation_item']->id,
                'item_id' => $item['preplist_item']->item_id,
                'qty' => 10,
                'unit_price' => $item['quotation_item']->unit_price,
            ]);
        }

        return $purchaseOrder->fresh(['items']);
    }

    private function entity(array $overrides = []): ProcuringEntity
    {
        return ProcuringEntity::create(array_merge([
            'name' => 'DOH Region VII',
            'type' => 'Regional Office',
        ], $overrides));
    }

    private function project(User $user, ProcuringEntity $entity, array $overrides = []): Project
    {
        $attributes = array_merge([
            'procuring_entity_id' => $entity->id,
            'created_by' => $user->id,
            'title' => 'Purchase of pharma supplies',
            'reference_no' => 'RF-2026-0042',
            'mode_of_procurement' => 'small_value',
            'amount_awarded' => 482000.00,
            'date_awarded' => '2026-07-03',
            'delivery_days' => 30,
            'notes' => 'Quarterly procurement of pharmaceutical supplies.',
        ], $overrides);

        if (
            empty($attributes['delivery_due_date'])
            && ! empty($attributes['date_awarded'])
            && ! empty($attributes['delivery_days'])
        ) {
            $attributes['delivery_due_date'] = Carbon::parse($attributes['date_awarded'])
                ->addDays((int) $attributes['delivery_days'])
                ->toDateString();
        }

        return Project::create($attributes);
    }

    private function item(array $overrides = []): Item
    {
        $category = ItemCategory::firstOrCreate([
            'name' => $overrides['category'] ?? 'drugs and medicines',
        ]);

        return Item::create([
            'category_id' => $category->id,
            'name' => $overrides['name'] ?? 'Mefenamic Capsule - 500mg',
            'unit' => $overrides['unit'] ?? 'Box',
            'default_min_shelf_life_months' => $overrides['default_min_shelf_life_months'] ?? 0,
        ]);
    }

    private function projectItem(Project $project, Item $item, array $overrides = []): ProjectItem
    {
        return ProjectItem::create(array_merge([
            'project_id' => $project->id,
            'item_id' => $item->id,
            'quantity' => 50,
            'unit_cost' => 320.00,
            'awarded_unit_price' => 305.00,
            'fulfillment_status' => 'pending',
        ], $overrides));
    }

    private function compile(User $user, array $payload): Preplist
    {
        $this->actingAs($user)
            ->post(route('preplist.store'), $payload)
            ->assertSessionHasNoErrors();

        return Preplist::query()->latest('id')->firstOrFail();
    }

    private static int $rfqSequence = 4200;

    /**
     * Build a quoted quotation with two items and return its context.
     *
     * @return array{quotation: Quotation, supplier: Supplier, preplist: Preplist, items: array<int, array{preplist_item: PreplistItem, quotation_item: QuotationItem}>}
     */
    private function quotedQuotation(User $user): array
    {
        $entity = $this->entity();
        $project = $this->project($user, $entity);
        $firstItem = $this->item(['name' => 'AlphaItemAlpha']);
        $secondItem = $this->item(['name' => 'BetaItemBeta', 'category' => 'supplies and equipments']);
        $firstSource = $this->projectItem($project, $firstItem, ['quantity' => 30]);
        $secondSource = $this->projectItem($project, $secondItem, ['quantity' => 20]);
        $supplier = Supplier::firstOrCreate(['name' => 'Triple Tact']);

        $preplist = $this->compile($user, [
            'name' => 'July Region VII batch',
            'sources' => [$firstSource->id, $secondSource->id],
            'shelf_life' => [$firstSource->id => 9, $secondSource->id => 3],
        ]);

        $preplistItems = PreplistItem::query()->orderBy('item_id')->get()->keyBy('item_id');
        $preplistItemOne = $preplistItems[$firstItem->id];
        $preplistItemTwo = $preplistItems[$secondItem->id];

        $quotation = Quotation::create([
            'preplist_id' => $preplist->id,
            'supplier_id' => $supplier->id,
            'created_by' => $user->id,
            'rfq_number' => sprintf('RFQ-%d-%04d', (int) now()->year, ++self::$rfqSequence),
            'generated_at' => now(),
        ]);

        $quotationItemOne = QuotationItem::create([
            'quotation_id' => $quotation->id,
            'preplist_item_id' => $preplistItemOne->id,
            'min_remaining_months' => 9,
            'unit_price' => 305.00,
            'quoted_at' => now(),
        ]);

        $quotationItemTwo = QuotationItem::create([
            'quotation_id' => $quotation->id,
            'preplist_item_id' => $preplistItemTwo->id,
            'min_remaining_months' => 3,
            'unit_price' => 250.00,
            'quoted_at' => now(),
        ]);

        return [
            'quotation' => $quotation,
            'supplier' => $supplier,
            'preplist' => $preplist,
            'items' => [
                ['preplist_item' => $preplistItemOne, 'quotation_item' => $quotationItemOne],
                ['preplist_item' => $preplistItemTwo, 'quotation_item' => $quotationItemTwo],
            ],
        ];
    }

    private function storePayload(Quotation $quotation): array
    {
        $items = [];

        foreach ($quotation->items as $quotationItem) {
            $items[$quotationItem->id] = [
                'quotation_item_id' => (string) $quotationItem->id,
                'included' => '1',
                'qty' => '10',
                'min_remaining_months' => '9',
            ];
        }

        return [
            'quotation_id' => $quotation->id,
            'expected_delivery' => '2026-10-15',
            'payment_terms' => '30 days from delivery',
            'deliver_to' => 'DOH Region VII Warehouse, Cebu City',
            'notes' => 'Deliver in a single shipment.',
            'items' => $items,
        ];
    }

    public function test_purchase_order_lines_are_written_alphabetically(): void
    {
        $user = $this->admin();
        $quoted = $this->quotedQuotation($user);
        $first = $quoted['items'][0];  // AlphaItemAlpha
        $second = $quoted['items'][1]; // BetaItemBeta

        // Reversed input order on purpose.
        $purchaseOrder = PurchaseOrderCreator::createFor($user->id, [
            [
                'quotation_item' => $second['quotation_item'],
                'preplist_item' => $second['preplist_item'],
                'qty' => 5,
                'unit_price' => 250.00,
                'min_remaining_months' => 0,
            ],
            [
                'quotation_item' => $first['quotation_item'],
                'preplist_item' => $first['preplist_item'],
                'qty' => 5,
                'unit_price' => 305.00,
                'min_remaining_months' => 0,
            ],
        ]);

        $names = $purchaseOrder->items()->with('item')->get()->pluck('item.name')->all();

        $this->assertSame(['AlphaItemAlpha', 'BetaItemBeta'], $names);

        // The PO page renders the lines in the same order.
        $content = $this->actingAs($user)
            ->get(route('purchase-order.show', ['purchaseOrder' => $purchaseOrder->id]))
            ->assertOk()
            ->getContent();

        $this->assertLessThan(strpos($content, 'BetaItemBeta'), strpos($content, 'AlphaItemAlpha'));
    }

    public function test_purchase_order_index_shows_empty_state_when_none_exist(): void
    {
        $user = $this->admin();

        $this->actingAs($user)
            ->get(route('purchase-order'))
            ->assertOk()
            ->assertSee('No purchase orders yet');
    }

    public function test_create_page_shows_the_real_quotation(): void
    {
        $user = $this->admin();
        $quoted = $this->quotedQuotation($user);
        $quotation = $quoted['quotation'];

        $this->actingAs($user)
            ->get(route('purchase-order.create', ['rfq' => $quotation->id]))
            ->assertOk()
            ->assertSee($quoted['supplier']->name)
            ->assertSee('AlphaItemAlpha')
            ->assertSee('BetaItemBeta')
            ->assertSee('₱305.00')
            ->assertSee(route('purchase-order.store'), false);
    }

    public function test_posting_the_create_form_persists_the_draft_purchase_order(): void
    {
        $user = $this->admin();
        $quoted = $this->quotedQuotation($user);
        $quotation = $quoted['quotation'];

        $response = $this->actingAs($user)
            ->post(route('purchase-order.store'), $this->storePayload($quotation));

        $purchaseOrder = PurchaseOrder::query()->firstOrFail();

        // Creating the draft PO also returns the Excel document as a download.
        $response->assertStatus(200);

        $this->assertSame(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            $response->headers->get('Content-Type'),
        );

        $this->assertStringContainsString(
            'attachment; filename="'.$purchaseOrder->po_number.'.xlsx"',
            (string) $response->headers->get('Content-Disposition'),
        );

        // The generated file is a real workbook carrying the PO details.
        $temporaryPath = tempnam(sys_get_temp_dir(), 'po_workbook_');
        file_put_contents($temporaryPath, $response->getContent());

        $zip = new \ZipArchive;
        $zip->open($temporaryPath);
        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        unlink($temporaryPath);

        $this->assertIsString($sheetXml);
        $this->assertStringContainsString($purchaseOrder->po_number, $sheetXml);
        $this->assertStringContainsString('PURCHASE ORDER', $sheetXml);
        $this->assertStringContainsString('AlphaItemAlpha', $sheetXml);
        $this->assertStringContainsString('₱ ', $sheetXml);

        // Quotation-based POs must not expose the projects' quoted price to
        // the supplier: the quoted-price column is omitted from the workbook.
        $this->assertStringNotContainsString('Quoted Price', $sheetXml);
        $this->assertStringNotContainsString('Average Quoted Price', $sheetXml);
        $this->assertDoesNotMatchRegularExpression('/<c r="I\d+"/', $sheetXml);

        $this->assertMatchesRegularExpression('/^PO-'.now()->year.'-\d{4}$/', $purchaseOrder->po_number);
        $this->assertSame(PurchaseOrder::STATUS_DRAFT, $purchaseOrder->status);
        $this->assertSame($quotation->id, $purchaseOrder->quotation_id);
        $this->assertSame($quoted['supplier']->id, $purchaseOrder->supplier_id);
        $this->assertNotNull($purchaseOrder->expected_delivery_on);

        $this->assertDatabaseCount('purchase_order_items', 2);

        $this->assertDatabaseHas('purchase_order_items', [
            'purchase_order_id' => $purchaseOrder->id,
            'qty' => 10,
            'unit_price' => 305.00,
        ]);

        $this->actingAs($user)
            ->get(route('purchase-order'))
            ->assertOk()
            ->assertSee($purchaseOrder->po_number)
            ->assertSee($quoted['supplier']->name)
            ->assertSee('Draft')
            ->assertSee('July Region VII batch');
    }

    public function test_an_item_already_on_a_purchase_order_is_hidden_and_refused_again(): void
    {
        $user = $this->admin();
        $quoted = $this->quotedQuotation($user);
        $quotation = $quoted['quotation'];

        $firstQuotationItem = $quotation->items()->orderBy('id')->firstOrFail();
        $firstPreplistItem = $firstQuotationItem->preplistItem;

        // Order only the first item of the quotation.
        $payload = $this->storePayload($quotation);
        $payload['items'] = [$firstQuotationItem->id => $payload['items'][$firstQuotationItem->id]];

        $this->actingAs($user)
            ->post(route('purchase-order.store'), $payload)
            ->assertStatus(200);

        $purchaseOrder = PurchaseOrder::query()->firstOrFail();

        // The preparation page hides the ordered item and keeps the rest.
        $this->actingAs($user)
            ->get(route('purchase-order.create', ['rfq' => $quotation->id]))
            ->assertOk()
            ->assertSee('already on a purchase order')
            ->assertDontSee($firstPreplistItem->item->name);

        // A second supplier quoting the same requirement cannot order it again.
        $secondSupplier = Supplier::create(['name' => 'Second Supplier']);
        $secondQuotation = Quotation::create([
            'preplist_id' => $quotation->preplist_id,
            'supplier_id' => $secondSupplier->id,
            'created_by' => $user->id,
            'rfq_number' => sprintf('RFQ-%d-%04d', (int) now()->year, ++self::$rfqSequence),
            'generated_at' => now(),
        ]);
        $secondQuotationItem = QuotationItem::create([
            'quotation_id' => $secondQuotation->id,
            'preplist_item_id' => $firstPreplistItem->id,
            'unit_price' => 90.00,
            'quoted_at' => now(),
        ]);

        $this->actingAs($user)
            ->post(route('purchase-order.store'), [
                'quotation_id' => $secondQuotation->id,
                'items' => [
                    $secondQuotationItem->id => [
                        'quotation_item_id' => (string) $secondQuotationItem->id,
                        'included' => '1',
                        'qty' => '5',
                        'min_remaining_months' => '0',
                    ],
                ],
            ])
            ->assertSessionHasErrors('items');

        $this->assertDatabaseCount('purchase_orders', 1);
        $this->assertStringContainsString(
            $purchaseOrder->po_number,
            (string) session('errors')?->first('items'),
        );
    }

    public function test_posting_the_create_form_via_the_json_payload_persists_the_draft(): void
    {
        $user = $this->admin();
        $quoted = $this->quotedQuotation($user);
        $quotation = $quoted['quotation'];

        // Same shape as storePayload() but posted as the JSON payload.
        $items = [];
        foreach ($quotation->items as $quotationItem) {
            $items[$quotationItem->id] = [
                'quotation_item_id' => (string) $quotationItem->id,
                'included' => '1',
                'qty' => '10',
                'min_remaining_months' => '9',
            ];
        }

        $this->actingAs($user)
            ->post(route('purchase-order.store'), [
                'quotation_id' => $quotation->id,
                'poItems_json' => json_encode($items),
            ])
            ->assertOk();

        $purchaseOrder = PurchaseOrder::query()->firstOrFail();

        $this->assertSame(PurchaseOrder::STATUS_DRAFT, $purchaseOrder->status);
        $this->assertSame($quotation->id, $purchaseOrder->quotation_id);
        $this->assertDatabaseCount('purchase_order_items', 2);
    }

    public function test_posting_the_form_allocates_quantities_across_the_project_sources(): void
    {
        $user = $this->admin();
        $entity = $this->entity();
        $projectOne = $this->project($user, $entity, ['title' => 'Project One', 'reference_no' => 'RF-2026-0101']);
        $projectTwo = $this->project($user, $entity, ['title' => 'Project Two', 'reference_no' => 'RF-2026-0102']);

        $item = $this->item(['name' => 'AlphaItemAlpha']);
        $projectItemOne = $this->projectItem($projectOne, $item, ['quantity' => 30]);
        $projectItemTwo = $this->projectItem($projectTwo, $item, ['quantity' => 20]);
        $supplier = Supplier::firstOrCreate(['name' => 'Triple Tact']);

        $preplist = $this->compile($user, [
            'name' => 'November batch',
            'sources' => [$projectItemOne->id, $projectItemTwo->id],
            'shelf_life' => [$projectItemOne->id => 1, $projectItemTwo->id => 1],
        ]);

        $preplistItem = PreplistItem::firstOrFail();

        $quotation = Quotation::create([
            'preplist_id' => $preplist->id,
            'supplier_id' => $supplier->id,
            'created_by' => $user->id,
            'rfq_number' => 'RFQ-'.now()->year.'-0099',
            'generated_at' => now(),
        ]);

        $quotationItem = QuotationItem::create([
            'quotation_id' => $quotation->id,
            'preplist_item_id' => $preplistItem->id,
            'min_remaining_months' => 1,
            'unit_price' => 100.00,
            'quoted_at' => now(),
        ]);

        $this->actingAs($user)
            ->post(route('purchase-order.store'), [
                'quotation_id' => $quotation->id,
                'expected_delivery' => '2026-10-15',
                'items' => [
                    $quotationItem->id => [
                        'quotation_item_id' => (string) $quotationItem->id,
                        'included' => '1',
                        'qty' => '25',
                        'min_remaining_months' => '1',
                    ],
                ],
            ])
            ->assertStatus(200);

        $purchaseOrderItem = PurchaseOrderItem::firstOrFail();

        $this->assertDatabaseHas('purchase_order_item_allocations', [
            'purchase_order_item_id' => $purchaseOrderItem->id,
            'project_item_id' => $projectItemOne->id,
            'qty' => 15,
        ]);
        $this->assertDatabaseHas('purchase_order_item_allocations', [
            'purchase_order_item_id' => $purchaseOrderItem->id,
            'project_item_id' => $projectItemTwo->id,
            'qty' => 10,
        ]);
    }

    public function test_posting_more_than_requested_is_rejected(): void
    {
        $user = $this->admin();
        $quoted = $this->quotedQuotation($user);
        $quotation = $quoted['quotation'];

        $payload = $this->storePayload($quotation);
        $payload['items'][$quoted['items'][0]['quotation_item']->id]['qty'] = '999';

        $this->actingAs($user)
            ->post(route('purchase-order.store'), $payload)
            ->assertSessionHasErrors('items');

        $this->assertDatabaseCount('purchase_orders', 0);
    }

    public function test_posting_with_no_selected_items_is_rejected(): void
    {
        $user = $this->admin();
        $quoted = $this->quotedQuotation($user);
        $quotation = $quoted['quotation'];

        $payload = $this->storePayload($quotation);

        foreach ($payload['items'] as $rowId => $row) {
            $payload['items'][$rowId]['included'] = '0';
        }

        $this->actingAs($user)
            ->post(route('purchase-order.store'), $payload)
            ->assertSessionHasErrors('items');

        $this->assertDatabaseCount('purchase_orders', 0);
    }

    public function test_send_receive_and_cancel_workflow(): void
    {
        $user = $this->admin();
        $quoted = $this->quotedQuotation($user);
        $quotation = $quoted['quotation'];

        $purchaseOrder = PurchaseOrder::create([
            'quotation_id' => $quotation->id,
            'supplier_id' => $quoted['supplier']->id,
            'created_by' => $user->id,
            'po_number' => 'PO-'.now()->year.'-0001',
            'status' => PurchaseOrder::STATUS_DRAFT,
        ]);

        // The send action only exists while the order is a draft.
        $this->actingAs($user)
            ->get(route('purchase-order.show', ['purchaseOrder' => $purchaseOrder->id]))
            ->assertOk()
            ->assertSee('Send to supplier');

        // Send requires a draft order.
        $this->actingAs($user)
            ->post(route('purchase-order.send', ['purchaseOrder' => $purchaseOrder->id]))
            ->assertRedirect(route('purchase-order.show', ['purchaseOrder' => $purchaseOrder->id]));

        $this->assertSame(PurchaseOrder::STATUS_SENT, $purchaseOrder->fresh()->status);

        $this->actingAs($user)
            ->get(route('purchase-order.show', ['purchaseOrder' => $purchaseOrder->id]))
            ->assertOk()
            ->assertDontSee('Send to supplier');

        $items = QuotationItem::with('preplistItem')->get();

        // The purchase order has no lines yet, so create them from the quotation.
        foreach ($items as $quotationItem) {
            PurchaseOrderItem::create([
                'purchase_order_id' => $purchaseOrder->id,
                'quotation_item_id' => $quotationItem->id,
                'item_id' => $quotationItem->preplistItem->item_id,
                'qty' => (int) $quotationItem->preplistItem->sources->sum('qty'),
                'unit_price' => $quotationItem->unit_price,
            ]);
        }

        $lines = PurchaseOrderItem::query()->orderBy('id')->get();
        $firstLine = $lines->first();
        $secondLine = $lines->last();

        // Receive the first line.
        $this->actingAs($user)
            ->post(route('purchase-order.receive', ['purchaseOrder' => $purchaseOrder->id, 'purchaseOrderItem' => $firstLine->id]))
            ->assertRedirect(route('purchase-order.show', ['purchaseOrder' => $purchaseOrder->id]));

        $this->assertSame(PurchaseOrder::STATUS_PARTIALLY_RECEIVED, $purchaseOrder->fresh()->status);
        $this->assertDatabaseCount('purchase_order_receipts', 1);

        // Receive the second line.
        $this->actingAs($user)
            ->post(route('purchase-order.receive', ['purchaseOrder' => $purchaseOrder->id, 'purchaseOrderItem' => $secondLine->id]));

        $this->assertSame(PurchaseOrder::STATUS_COMPLETED, $purchaseOrder->fresh()->status);

        // A completed order cannot be cancelled.
        $this->actingAs($user)
            ->post(route('purchase-order.cancel', ['purchaseOrder' => $purchaseOrder->id]), ['reason' => 'Too late'])
            ->assertSessionHasErrors('purchase_order');

        $this->assertSame(PurchaseOrder::STATUS_COMPLETED, $purchaseOrder->fresh()->status);
    }

    public function test_received_line_cannot_be_unmarked(): void
    {
        $user = $this->admin();
        $quoted = $this->quotedQuotation($user);
        $quotation = $quoted['quotation'];

        $purchaseOrder = PurchaseOrder::create([
            'quotation_id' => $quotation->id,
            'supplier_id' => $quoted['supplier']->id,
            'created_by' => $user->id,
            'po_number' => 'PO-'.now()->year.'-0002',
            'status' => PurchaseOrder::STATUS_SENT,
            'issued_on' => today(),
        ]);

        $quotationItem = $quotation->items->first();

        $line = PurchaseOrderItem::create([
            'purchase_order_id' => $purchaseOrder->id,
            'quotation_item_id' => $quotationItem->id,
            'item_id' => $quotationItem->preplistItem->item_id,
            'qty' => 10,
            'unit_price' => 305.00,
        ]);

        $this->actingAs($user)
            ->post(route('purchase-order.receive', ['purchaseOrder' => $purchaseOrder->id, 'purchaseOrderItem' => $line->id]));
        $this->assertSame(PurchaseOrder::STATUS_COMPLETED, $purchaseOrder->fresh()->status);

        // Once received, the line is locked — a direct un-marking attempt is refused.
        $this->actingAs($user)
            ->post(route('purchase-order.receive', ['purchaseOrder' => $purchaseOrder->id, 'purchaseOrderItem' => $line->id]))
            ->assertSessionHasErrors('purchase_order');

        $this->assertSame(PurchaseOrder::STATUS_COMPLETED, $purchaseOrder->fresh()->status);
        $this->assertDatabaseCount('purchase_order_receipts', 1);
    }

    public function test_cancelled_order_cannot_be_sent_or_received(): void
    {
        $user = $this->admin();
        $quoted = $this->quotedQuotation($user);
        $quotation = $quoted['quotation'];

        $purchaseOrder = PurchaseOrder::create([
            'quotation_id' => $quotation->id,
            'supplier_id' => $quoted['supplier']->id,
            'created_by' => $user->id,
            'po_number' => 'PO-'.now()->year.'-0003',
            'status' => PurchaseOrder::STATUS_DRAFT,
        ]);

        $this->actingAs($user)
            ->post(route('purchase-order.cancel', ['purchaseOrder' => $purchaseOrder->id]), ['reason' => 'Changed supplier'])
            ->assertSessionHas('status');

        $this->assertSame(PurchaseOrder::STATUS_CANCELLED, $purchaseOrder->fresh()->status);

        $this->actingAs($user)
            ->post(route('purchase-order.send', ['purchaseOrder' => $purchaseOrder->id]))
            ->assertSessionHasErrors('purchase_order');

        $quotationItem = $quotation->items->first();

        $line = PurchaseOrderItem::create([
            'purchase_order_id' => $purchaseOrder->id,
            'quotation_item_id' => $quotationItem->id,
            'item_id' => $quotationItem->preplistItem->item_id,
            'qty' => 10,
            'unit_price' => 305.00,
        ]);

        $this->actingAs($user)
            ->post(route('purchase-order.receive', ['purchaseOrder' => $purchaseOrder->id, 'purchaseOrderItem' => $line->id]))
            ->assertSessionHasErrors('purchase_order');

        $this->assertDatabaseCount('purchase_order_receipts', 0);
    }

    public function test_purchase_order_index_paginates_ten_per_page(): void
    {
        $user = $this->admin();

        for ($i = 0; $i < 12; $i++) {
            $this->makePurchaseOrder($user);
        }

        $pageOne = $this->actingAs($user)->get(route('purchase-order'))->assertOk();
        $pageOne->assertSee('aria-label="Pagination Navigation"', false)
            ->assertSee('page=2', false);

        $orders = $pageOne->viewData('purchaseOrders');
        $this->assertSame(10, $orders->count());
        $this->assertSame(12, $orders->total());
        $this->assertSame(1, $orders->currentPage());
        $this->assertNotNull($orders->nextPageUrl());

        $pageTwo = $this->actingAs($user)->get(route('purchase-order', ['page' => 2]))->assertOk();
        $this->assertSame(2, $pageTwo->viewData('purchaseOrders')->count());
        $pageTwo->assertSee('PO-2026-9001')
            ->assertSee('PO-2026-9002')
            ->assertDontSee('PO-2026-9012');
    }

    public function test_purchase_order_index_search_filters_server_side(): void
    {
        $user = $this->admin();
        $match = $this->makePurchaseOrder($user);
        $this->makePurchaseOrder($user);

        $this->actingAs($user)
            ->get(route('purchase-order', ['q' => $match->po_number]))
            ->assertOk()
            ->assertSee($match->po_number)
            ->assertDontSee('PO-2026-9002');
    }

    public function test_purchase_order_index_status_filter_shows_empty_state_when_nothing_matches(): void
    {
        $user = $this->admin();
        $this->makePurchaseOrder($user, PurchaseOrder::STATUS_DRAFT);

        $this->actingAs($user)
            ->get(route('purchase-order', ['status' => PurchaseOrder::STATUS_COMPLETED]))
            ->assertOk()
            ->assertSee('No purchase orders match the current filters.');
    }

    public function test_partial_receipt_keeps_the_order_partially_received_until_fully_covered(): void
    {
        $user = $this->admin();
        $purchaseOrder = $this->makePurchaseOrder($user, PurchaseOrder::STATUS_SENT);
        $line = $purchaseOrder->items->first();

        $this->actingAs($user)
            ->post(route('purchase-order.receive', ['purchaseOrder' => $purchaseOrder->id, 'purchaseOrderItem' => $line->id]), [
                'received_qty' => 4,
            ])
            ->assertSessionHasNoErrors();

        $line->refresh();
        $this->assertSame(4, (int) $line->receipts()->sum('received_qty'));
        $this->assertSame(6, $line->remainingQty());
        $this->assertFalse($line->isReceived());
        $this->assertSame(PurchaseOrder::STATUS_PARTIALLY_RECEIVED, $purchaseOrder->fresh()->status);

        $this->actingAs($user)
            ->post(route('purchase-order.receive', ['purchaseOrder' => $purchaseOrder->id, 'purchaseOrderItem' => $line->id]), [
                'received_qty' => 6,
            ])
            ->assertSessionHasNoErrors();

        $line->refresh();
        $this->assertSame(10, (int) $line->receipts()->sum('received_qty'));
        $this->assertTrue($line->isReceived());
    }

    public function test_cancelling_a_partly_received_order_cancels_only_the_lacking_quantity(): void
    {
        $user = $this->admin();
        $entity = $this->entity();
        $projectOne = $this->project($user, $entity, [
            'title' => 'Cancellation Project One',
            'reference_no' => 'RF-2026-0710',
        ]);
        $projectTwo = $this->project($user, $entity, [
            'title' => 'Cancellation Project Two',
            'reference_no' => 'RF-2026-0712',
        ]);

        $item = $this->item(['name' => 'CancelRemainderItem']);
        $projectItemOne = $this->projectItem($projectOne, $item, ['quantity' => 60]);
        $projectItemTwo = $this->projectItem($projectTwo, $item, ['quantity' => 40]);

        $preplist = $this->compile($user, [
            'name' => 'Cancellation batch',
            'sources' => [$projectItemOne->id, $projectItemTwo->id],
            'shelf_life' => [$projectItemOne->id => 0, $projectItemTwo->id => 0],
        ]);

        $supplier = Supplier::firstOrCreate(['name' => 'Cancelling Supplier']);
        $preplistItem = PreplistItem::query()->firstOrFail();

        $quotation = Quotation::create([
            'preplist_id' => $preplist->id,
            'supplier_id' => $supplier->id,
            'created_by' => $user->id,
            'rfq_number' => sprintf('RFQ-%d-%04d', (int) now()->year, ++self::$rfqSequence),
            'generated_at' => now(),
        ]);

        $quotationItem = QuotationItem::create([
            'quotation_id' => $quotation->id,
            'preplist_item_id' => $preplistItem->id,
            'min_remaining_months' => 0,
            'unit_price' => 25.00,
            'quoted_at' => now(),
        ]);

        $this->actingAs($user)
            ->post(route('purchase-order.store'), [
                'quotation_id' => $quotation->id,
                'items' => [
                    $quotationItem->id => [
                        'quotation_item_id' => (string) $quotationItem->id,
                        'included' => '1',
                        'qty' => '100',
                        'min_remaining_months' => '0',
                    ],
                ],
            ])
            ->assertOk();

        $purchaseOrder = PurchaseOrder::query()->latest('id')->firstOrFail();
        $line = $purchaseOrder->items()->firstOrFail();
        $purchaseOrder->update(['status' => PurchaseOrder::STATUS_SENT, 'issued_on' => today()]);

        // 100 ordered, 50 delivered. The receiver splits that delivery 25/25
        // across the two projects, so the cancellation must leave those
        // explicit delegations exactly where they were.
        $this->actingAs($user)
            ->post(route('purchase-order.receive', [
                'purchaseOrder' => $purchaseOrder->id,
                'purchaseOrderItem' => $line->id,
            ]), [
                'received_qty' => 50,
                'delegations' => [
                    $projectItemOne->id => 25,
                    $projectItemTwo->id => 25,
                ],
            ])
            ->assertSessionHasNoErrors();

        $projectItemOne->refresh();
        $projectItemTwo->refresh();
        $this->assertSame(25, (int) $projectItemOne->in_stock);
        $this->assertSame(25, (int) $projectItemTwo->in_stock);

        $line->refresh();
        $this->assertSame(50, $line->receivedQty());
        $this->assertSame(50, $line->remainingPieces());

        // The confirmation names the lacking quantity instead of implying the
        // already received stock will be cancelled too.
        $this->actingAs($user)
            ->get(route('purchase-order.show', ['purchaseOrder' => $purchaseOrder->id]))
            ->assertOk()
            ->assertSee('Cancel order for the lacking 50?');

        $this->actingAs($user)
            ->post(route('purchase-order.cancel', ['purchaseOrder' => $purchaseOrder->id]), [
                'reason' => 'Supplier could only deliver half',
            ])
            ->assertSessionHasNoErrors();

        $purchaseOrder->refresh();
        $line->refresh();

        $this->assertSame(PurchaseOrder::STATUS_CANCELLED, $purchaseOrder->status);
        $this->assertSame(50, $line->cancelledQty());
        $this->assertSame(100, $line->orderedPieces());
        $this->assertSame(50, $line->receivedQty());
        $this->assertSame(0, $line->remainingPieces());
        $this->assertFalse($line->isReceived());
        $this->assertSame('cancelled', $line->receiptState());
        $this->assertSame(1, $line->receipts()->count());

        // Both project shares stay exactly where the receiver put them.
        $projectItemOne->refresh();
        $projectItemTwo->refresh();
        $this->assertSame(25, (int) $projectItemOne->in_stock);
        $this->assertSame(25, (int) $projectItemTwo->in_stock);
        $this->assertSame('partial', $projectItemOne->fulfillment_status);
        $this->assertSame('partial', $projectItemTwo->fulfillment_status);

        $this->assertDatabaseHas('purchase_order_receipt_allocations', [
            'project_item_id' => $projectItemOne->id,
            'qty' => 25,
        ]);
        $this->assertDatabaseHas('purchase_order_receipt_allocations', [
            'project_item_id' => $projectItemTwo->id,
            'qty' => 25,
        ]);
    }

    public function test_cancelling_a_piece_tracked_line_cancels_the_exact_lacking_pieces(): void
    {
        $user = $this->admin();
        $entity = $this->entity();
        $project = $this->project($user, $entity, [
            'title' => 'Boxed Cancellation Project',
            'reference_no' => 'RF-2026-0711',
        ]);

        $item = $this->item(['name' => 'BoxedCancelItem']);
        $item->update(['box_size' => 50]);
        $projectItem = $this->projectItem($project, $item, ['quantity' => 1]);

        $preplist = $this->compile($user, [
            'name' => 'Boxed cancellation batch',
            'sources' => [$projectItem->id],
            'shelf_life' => [$projectItem->id => 0],
        ]);

        $supplier = Supplier::firstOrCreate(['name' => 'Boxed Cancelling Supplier']);
        $preplistItem = PreplistItem::query()->firstOrFail();

        $quotation = Quotation::create([
            'preplist_id' => $preplist->id,
            'supplier_id' => $supplier->id,
            'created_by' => $user->id,
            'rfq_number' => sprintf('RFQ-%d-%04d', (int) now()->year, ++self::$rfqSequence),
            'generated_at' => now(),
        ]);

        $quotationItem = QuotationItem::create([
            'quotation_id' => $quotation->id,
            'preplist_item_id' => $preplistItem->id,
            'min_remaining_months' => 0,
            'unit_price' => 25.00,
            'supplier_box_size' => 30,
            'quoted_at' => now(),
        ]);

        // Two of the supplier's 30-piece boxes cover the 50-piece need: the
        // line is piece-tracked at 60 pieces.
        $this->actingAs($user)
            ->post(route('purchase-order.store'), [
                'quotation_id' => $quotation->id,
                'items' => [
                    $quotationItem->id => [
                        'quotation_item_id' => (string) $quotationItem->id,
                        'included' => '1',
                        'qty' => '2',
                        'min_remaining_months' => '0',
                    ],
                ],
            ])
            ->assertOk();

        $purchaseOrder = PurchaseOrder::query()->latest('id')->firstOrFail();
        $line = $purchaseOrder->items()->firstOrFail();
        $this->assertSame(60, $line->orderedPieces());
        $purchaseOrder->update(['status' => PurchaseOrder::STATUS_SENT, 'issued_on' => today()]);

        $this->actingAs($user)
            ->post(route('purchase-order.receive', [
                'purchaseOrder' => $purchaseOrder->id,
                'purchaseOrderItem' => $line->id,
            ]), ['received_qty' => 50])
            ->assertSessionHasNoErrors();

        $this->assertSame(10, $line->fresh()->remainingPieces());

        $this->actingAs($user)
            ->get(route('purchase-order.show', ['purchaseOrder' => $purchaseOrder->id]))
            ->assertOk()
            ->assertSee('Cancel order for the lacking 10?');

        $this->actingAs($user)
            ->post(route('purchase-order.cancel', ['purchaseOrder' => $purchaseOrder->id]))
            ->assertSessionHasNoErrors();

        $line->refresh();

        // Cancellation is counted in base pieces, not boxes: the 10 loose
        // pieces close the line without touching the 50 already received.
        $this->assertSame(10, $line->cancelledQty());
        $this->assertSame(60, $line->orderedPieces());
        $this->assertSame(50, $line->receivedQty());
        $this->assertSame(0, $line->remainingPieces());

        $projectItem->refresh();
        $this->assertSame(50, (int) $projectItem->in_stock);
        $this->assertSame('fulfilled', $projectItem->fulfillment_status);
    }

    public function test_receiving_a_shared_line_asks_where_to_delegate_the_stock(): void
    {
        $user = $this->admin();
        $entity = $this->entity();
        $projectOne = $this->project($user, $entity, ['title' => 'Delegation Project One', 'reference_no' => 'RF-2026-0701']);
        $projectTwo = $this->project($user, $entity, ['title' => 'Delegation Project Two', 'reference_no' => 'RF-2026-0702']);

        $item = $this->item(['name' => 'DelegatedItemAlpha']);
        $projectItemOne = $this->projectItem($projectOne, $item, ['quantity' => 30]);
        $projectItemTwo = $this->projectItem($projectTwo, $item, ['quantity' => 20]);
        $supplier = Supplier::firstOrCreate(['name' => 'Delegating Supplier']);

        $preplist = $this->compile($user, [
            'name' => 'Shared line batch',
            'sources' => [$projectItemOne->id, $projectItemTwo->id],
            'shelf_life' => [$projectItemOne->id => 6, $projectItemTwo->id => 6],
        ]);

        $preplistItem = PreplistItem::firstOrFail();

        $quotation = Quotation::create([
            'preplist_id' => $preplist->id,
            'supplier_id' => $supplier->id,
            'created_by' => $user->id,
            'rfq_number' => 'RFQ-'.now()->year.'-0701',
            'generated_at' => now(),
        ]);

        $quotationItem = QuotationItem::create([
            'quotation_id' => $quotation->id,
            'preplist_item_id' => $preplistItem->id,
            'min_remaining_months' => 6,
            'unit_price' => 100.00,
            'quoted_at' => now(),
        ]);

        $this->actingAs($user)
            ->post(route('purchase-order.store'), [
                'quotation_id' => $quotation->id,
                'items' => [
                    $quotationItem->id => [
                        'quotation_item_id' => (string) $quotationItem->id,
                        'included' => '1',
                        'qty' => '25',
                        'min_remaining_months' => '6',
                    ],
                ],
            ])
            ->assertOk();

        $purchaseOrder = PurchaseOrder::query()->latest('id')->firstOrFail();
        $line = $purchaseOrder->items()->firstOrFail();
        $purchaseOrder->update(['status' => PurchaseOrder::STATUS_SENT, 'issued_on' => today()]);

        // The shared line exposes its project destinations to the receive
        // modal so the receiver can choose where the stock lands.
        $this->actingAs($user)
            ->get(route('purchase-order.show', ['purchaseOrder' => $purchaseOrder->id]))
            ->assertOk()
            ->assertSee('data-po-recipients', false)
            ->assertSee('Delegation Project One')
            ->assertSee('Quantity to delegate');

        // The source projects need 30 and 20, so a 25-unit order allocates
        // 15 to the first project and the remainder to the second.
        $this->assertDatabaseHas('purchase_order_item_allocations', [
            'purchase_order_item_id' => $line->id,
            'project_item_id' => $projectItemOne->id,
            'qty' => 15,
        ]);
        $this->assertDatabaseHas('purchase_order_item_allocations', [
            'purchase_order_item_id' => $line->id,
            'project_item_id' => $projectItemTwo->id,
            'qty' => 10,
        ]);

        // A project can never receive more than its own remaining
        // requirement: project two only needs 20 units, so a 25-unit share is
        // refused even though it matches the line's outstanding quantity.
        $this->actingAs($user)
            ->post(route('purchase-order.receive', [
                'purchaseOrder' => $purchaseOrder->id,
                'purchaseOrderItem' => $line->id,
            ]), [
                'received_qty' => 25,
                'delegations' => [
                    $projectItemOne->id => 0,
                    $projectItemTwo->id => 25,
                ],
            ])
            ->assertSessionHasErrors('purchase_order');

        $this->assertSame(0, $line->receipts()->count());

        // The whole delivery must be assigned before it is recorded.
        $this->actingAs($user)
            ->post(route('purchase-order.receive', [
                'purchaseOrder' => $purchaseOrder->id,
                'purchaseOrderItem' => $line->id,
            ]), [
                'received_qty' => 10,
                'delegations' => [
                    $projectItemOne->id => 4,
                    $projectItemTwo->id => 4,
                ],
            ])
            ->assertSessionHasErrors('purchase_order');

        $this->assertSame(0, $line->receipts()->count());

        // First delivery: 10 units, delegated 8 to project one and 2 to two.
        $this->actingAs($user)
            ->post(route('purchase-order.receive', [
                'purchaseOrder' => $purchaseOrder->id,
                'purchaseOrderItem' => $line->id,
            ]), [
                'received_qty' => 10,
                'delegations' => [
                    $projectItemOne->id => 8,
                    $projectItemTwo->id => 2,
                ],
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(8, (int) $projectItemOne->fresh()->in_stock);
        $this->assertSame(2, (int) $projectItemTwo->fresh()->in_stock);

        // Second delivery: the remaining 15 units, delegated 12 to project
        // one and 3 to project two.
        $this->actingAs($user)
            ->post(route('purchase-order.receive', [
                'purchaseOrder' => $purchaseOrder->id,
                'purchaseOrderItem' => $line->id,
            ]), [
                'received_qty' => 15,
                'delegations' => [
                    $projectItemOne->id => 12,
                    $projectItemTwo->id => 3,
                ],
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(20, (int) $projectItemOne->fresh()->in_stock);
        $this->assertSame(5, (int) $projectItemTwo->fresh()->in_stock);

        $this->assertDatabaseHas('purchase_order_receipt_allocations', [
            'project_item_id' => $projectItemOne->id,
            'qty' => 8,
        ]);
        $this->assertDatabaseHas('purchase_order_receipt_allocations', [
            'project_item_id' => $projectItemTwo->id,
            'qty' => 3,
        ]);
    }

    public function test_a_line_covered_past_the_requirement_is_labelled_extra_not_partial(): void
    {
        $user = $this->admin();
        $entity = $this->entity();
        $projectOne = $this->project($user, $entity, ['title' => 'Extra Project One', 'reference_no' => 'RF-2026-0801']);
        $projectTwo = $this->project($user, $entity, ['title' => 'Extra Project Two', 'reference_no' => 'RF-2026-0802']);

        $item = $this->item(['name' => 'ExtraLabelItem']);
        $projectItemOne = $this->projectItem($projectOne, $item, ['quantity' => 50]);
        $projectItemTwo = $this->projectItem($projectTwo, $item, ['quantity' => 30]);
        $supplier = Supplier::firstOrCreate(['name' => 'Extra Label Supplier']);

        $preplist = $this->compile($user, [
            'name' => 'Extra label batch',
            'sources' => [$projectItemOne->id, $projectItemTwo->id],
            'shelf_life' => [$projectItemOne->id => 0, $projectItemTwo->id => 0],
        ]);

        $preplistItem = PreplistItem::firstOrFail();

        $quotation = Quotation::create([
            'preplist_id' => $preplist->id,
            'supplier_id' => $supplier->id,
            'created_by' => $user->id,
            'rfq_number' => sprintf('RFQ-%d-%04d', (int) now()->year, ++self::$rfqSequence),
            'generated_at' => now(),
        ]);

        $quotationItem = QuotationItem::create([
            'quotation_id' => $quotation->id,
            'preplist_item_id' => $preplistItem->id,
            'min_remaining_months' => 0,
            'unit_price' => 100.00,
            'supplier_box_size' => 30,
            'quoted_at' => now(),
        ]);

        // 80 pieces required, bought in boxes of 30: 3 boxes = 90 pieces,
        // so 10 pieces can never be received into a project.
        $this->actingAs($user)
            ->post(route('purchase-order.store'), [
                'quotation_id' => $quotation->id,
                'items' => [
                    $quotationItem->id => [
                        'quotation_item_id' => (string) $quotationItem->id,
                        'included' => '1',
                        'qty' => '3',
                        'min_remaining_months' => '0',
                    ],
                ],
            ])
            ->assertOk();

        $purchaseOrder = PurchaseOrder::query()->latest('id')->firstOrFail();
        $line = $purchaseOrder->items()->firstOrFail();
        $purchaseOrder->update(['status' => PurchaseOrder::STATUS_SENT, 'issued_on' => today()]);

        // 70 of the 80 required pieces: genuinely short, so Partial.
        $this->actingAs($user)
            ->post(route('purchase-order.receive', [
                'purchaseOrder' => $purchaseOrder->id,
                'purchaseOrderItem' => $line->id,
            ]), [
                'received_qty' => 70,
                'delegations' => [
                    $projectItemOne->id => 40,
                    $projectItemTwo->id => 30,
                ],
            ])
            ->assertSessionHasNoErrors();

        $this->actingAs($user)
            ->get(route('purchase-order.show', ['purchaseOrder' => $purchaseOrder->id]))
            ->assertOk()
            ->assertSee('Partial')
            // 10 pieces short of the requirement, and 10 of the outstanding
            // quantity are box surplus - both are spelled out.
            ->assertSee('10 pcs still needed')
            ->assertDontSee('full ordered quantity not received');

        // The last 10 cover the requirement: the remaining 10 is box overage.
        $this->actingAs($user)
            ->post(route('purchase-order.receive', [
                'purchaseOrder' => $purchaseOrder->id,
                'purchaseOrderItem' => $line->id,
            ]), [
                'received_qty' => 10,
                'delegations' => [$projectItemOne->id => 10],
            ])
            ->assertSessionHasNoErrors();

        $this->actingAs($user)
            ->get(route('purchase-order.show', ['purchaseOrder' => $purchaseOrder->id]))
            ->assertOk()
            ->assertSee('Extra')
            // The requirement is covered, but 10 of the 90 ordered pieces were
            // never received - the page must say so instead of looking done.
            ->assertSee('10 pcs surplus')
            ->assertSee('full ordered quantity not received');
    }

    public function test_the_full_ordered_delivery_can_be_received_when_part_of_it_is_surplus(): void
    {
        $user = $this->admin();
        $entity = $this->entity();
        $projectOne = $this->project($user, $entity, ['title' => 'Surplus Project One', 'reference_no' => 'RF-2026-0901']);
        $projectTwo = $this->project($user, $entity, ['title' => 'Surplus Project Two', 'reference_no' => 'RF-2026-0902']);

        $item = $this->item(['name' => 'SurplusItem']);
        $projectItemOne = $this->projectItem($projectOne, $item, ['quantity' => 200]);
        $projectItemTwo = $this->projectItem($projectTwo, $item, ['quantity' => 151]);
        $supplier = Supplier::firstOrCreate(['name' => 'Surplus Supplier']);

        $preplist = $this->compile($user, [
            'name' => 'Surplus batch',
            'sources' => [$projectItemOne->id, $projectItemTwo->id],
            'shelf_life' => [$projectItemOne->id => 0, $projectItemTwo->id => 0],
        ]);

        $preplistItem = PreplistItem::firstOrFail();

        $quotation = Quotation::create([
            'preplist_id' => $preplist->id,
            'supplier_id' => $supplier->id,
            'created_by' => $user->id,
            'rfq_number' => sprintf('RFQ-%d-%04d', (int) now()->year, ++self::$rfqSequence),
            'generated_at' => now(),
        ]);

        $quotationItem = QuotationItem::create([
            'quotation_id' => $quotation->id,
            'preplist_item_id' => $preplistItem->id,
            'min_remaining_months' => 0,
            'unit_price' => 100.00,
            'supplier_box_size' => 10,
            'quoted_at' => now(),
        ]);

        // 351 pieces required, bought in boxes of 10: 36 boxes = 360.
        $this->actingAs($user)
            ->post(route('purchase-order.store'), [
                'quotation_id' => $quotation->id,
                'items' => [
                    $quotationItem->id => [
                        'quotation_item_id' => (string) $quotationItem->id,
                        'included' => '1',
                        'qty' => '36',
                        'min_remaining_months' => '0',
                    ],
                ],
            ])
            ->assertOk();

        $purchaseOrder = PurchaseOrder::query()->latest('id')->firstOrFail();
        $line = $purchaseOrder->items()->firstOrFail();
        $this->assertSame(360, $line->orderedPieces());
        $purchaseOrder->update(['status' => PurchaseOrder::STATUS_SENT, 'issued_on' => today()]);

        // The whole delivery is recorded even though only 351 pieces can be
        // delegated to the projects: the other 9 are surplus.
        $this->actingAs($user)
            ->post(route('purchase-order.receive', [
                'purchaseOrder' => $purchaseOrder->id,
                'purchaseOrderItem' => $line->id,
            ]), [
                'received_qty' => 360,
                'delegations' => [
                    $projectItemOne->id => 200,
                    $projectItemTwo->id => 151,
                ],
            ])
            ->assertSessionHasNoErrors();

        $receipt = $line->receipts()->firstOrFail();
        $this->assertSame(360, (int) $receipt->received_qty);
        $this->assertSame(351, (int) $receipt->allocations()->sum('qty'));
        $this->assertTrue($line->fresh()->isReceived());
        $this->assertSame(200, (int) $projectItemOne->fresh()->in_stock);
        $this->assertSame(151, (int) $projectItemTwo->fresh()->in_stock);

        $this->actingAs($user)
            ->get(route('purchase-order.show', ['purchaseOrder' => $purchaseOrder->id]))
            ->assertOk()
            ->assertSee('9 pcs surplus received');
    }

    public function test_receipt_quantity_cannot_exceed_the_outstanding_quantity(): void
    {
        $user = $this->admin();
        $purchaseOrder = $this->makePurchaseOrder($user, PurchaseOrder::STATUS_SENT);
        $line = $purchaseOrder->items->first();

        $this->actingAs($user)
            ->post(route('purchase-order.receive', ['purchaseOrder' => $purchaseOrder->id, 'purchaseOrderItem' => $line->id]), [
                'received_qty' => 11,
            ])
            ->assertSessionHasErrors('purchase_order');

        $this->assertSame(0, $purchaseOrder->items()->first()->receipts()->sum('received_qty'));
        $this->assertSame(PurchaseOrder::STATUS_SENT, $purchaseOrder->fresh()->status);
    }

    public function test_supplier_pack_mismatch_on_the_quotation_path_stays_piece_accurate(): void
    {
        $user = $this->admin();
        $entity = $this->entity();
        $project = $this->project($user, $entity, ['title' => 'Boxed project', 'reference_no' => 'RF-2026-0311']);
        // 12 boxes of 50 required, 2 boxes (100 pieces) on hand: 10 internal
        // boxes (500 pieces) still open.
        $item = $this->item(['name' => 'Boxed ItemDelta']);
        $item->update(['box_size' => 50]); // Pack state is not part of this fixture's defaults.
        $projectItem = $this->projectItem($project, $item, ['quantity' => 12, 'in_stock' => 100]);
        $preplist = $this->compile($user, [
            'name' => 'Boxed batch',
            'sources' => [$projectItem->id],
            'shelf_life' => [$projectItem->id => 0],
        ]);

        $supplier = Supplier::firstOrCreate(['name' => 'Triple Tact']);
        $preplistItem = PreplistItem::query()->firstOrFail();

        $quotation = Quotation::create([
            'preplist_id' => $preplist->id,
            'supplier_id' => $supplier->id,
            'created_by' => $user->id,
            'rfq_number' => sprintf('RFQ-%d-%04d', (int) now()->year, ++self::$rfqSequence),
            'generated_at' => now(),
        ]);

        $quotationItem = QuotationItem::create([
            'quotation_id' => $quotation->id,
            'preplist_item_id' => $preplistItem->id,
            'min_remaining_months' => 0,
            'unit_price' => 305.00,
            'supplier_box_size' => 30,
            'quoted_at' => now(),
        ]);

        // The order page switches the quantity to their boxes: 17 of their
        // 30s cover the 500 open pieces (10 boxes of 50).
        $this->actingAs($user)
            ->get(route('purchase-order.create', ['rfq' => $quotation->id]))
            ->assertOk()
            ->assertSee('value="17"', false)
            ->assertSee('their boxes', false);

        // Beyond the cap is rejected...
        $this->actingAs($user)
            ->post(route('purchase-order.store'), [
                'quotation_id' => $quotation->id,
                'items' => [
                    $quotationItem->id => [
                        'quotation_item_id' => (string) $quotationItem->id,
                        'included' => '1',
                        'qty' => '18',
                        'min_remaining_months' => '0',
                    ],
                ],
            ])
            ->assertSessionHasErrors('items');

        $this->assertDatabaseCount('purchase_orders', 0);

        // ...and a valid quantity writes the PO with the supplier's pack
        // snapshot on the line — reconciled in base pieces.
        $this->actingAs($user)
            ->post(route('purchase-order.store'), [
                'quotation_id' => $quotation->id,
                'items' => [
                    $quotationItem->id => [
                        'quotation_item_id' => (string) $quotationItem->id,
                        'included' => '1',
                        'qty' => '6',
                        'min_remaining_months' => '0',
                    ],
                ],
            ])
            ->assertStatus(200); // the PO workbook download

        $po = PurchaseOrder::query()->firstOrFail();
        $line = PurchaseOrderItem::query()->firstOrFail();
        $this->assertSame(6, (int) $line->qty);
        $this->assertSame(30, (int) $line->box_size);
        $this->assertTrue($line->trackedInPieces());
        $this->assertSame(180, $line->orderedPieces());

        $this->actingAs($user)
            ->post(route('purchase-order.send', ['purchaseOrder' => $po->id]))
            ->assertRedirect(route('purchase-order.show', ['purchaseOrder' => $po->id]));

        // First delivery: 4 of their boxes (120 pieces) land — that is part
        // of the order, not 4 of the requirement's 50s. Stay open.
        $this->actingAs($user)
            ->post(route('purchase-order.receive', ['purchaseOrder' => $po->id, 'purchaseOrderItem' => $line->id]), [
                'received_qty' => 120,
            ])
            ->assertSessionHasNoErrors();

        $projectItem->refresh();
        $this->assertSame(220, (int) $projectItem->in_stock); // 100 + 120 actually arrived
        $this->assertSame('partial', $projectItem->fulfillment_status);
        $this->assertSame(PurchaseOrder::STATUS_PARTIALLY_RECEIVED, $po->fresh()->status);

        // The last 2 boxes (60 pieces) complete the order — yet the project
        // stays partial at 280 of 600: the delivery was right, and so is the
        // requirement still outstanding.
        $this->actingAs($user)
            ->post(route('purchase-order.receive', ['purchaseOrder' => $po->id, 'purchaseOrderItem' => $line->id]), [
                'received_qty' => 60,
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(PurchaseOrder::STATUS_COMPLETED, $po->fresh()->status);
        $this->assertTrue($line->fresh()->isReceived());

        $projectItem->refresh();
        $this->assertSame(280, (int) $projectItem->in_stock);
        $this->assertSame('partial', $projectItem->fulfillment_status);
        $this->assertSame(7, $projectItem->remainingQuantity()); // 320 pieces = 7 of our boxes open
    }

    public function test_direct_po_of_a_boxless_item_with_a_supplier_box_orders_their_boxes(): void
    {
        $user = $this->admin();
        $entity = $this->entity();
        $project = $this->project($user, $entity);
        // No item pack at all: the requirement is 200 plain pieces.
        $item = $this->item(['name' => 'BoxlessDirectItem']);
        $projectItem = $this->projectItem($project, $item, ['quantity' => 200]);

        $preplist = $this->compile($user, [
            'name' => 'Boxless direct batch',
            'sources' => [$projectItem->id],
            'shelf_life' => [$projectItem->id => 0],
        ]);

        $supplier = Supplier::firstOrCreate(['name' => 'Triple Tact']);
        $preplistItem = PreplistItem::query()->firstOrFail();

        $quotation = Quotation::create([
            'preplist_id' => $preplist->id,
            'supplier_id' => $supplier->id,
            'created_by' => $user->id,
            'rfq_number' => sprintf('RFQ-%d-%04d', (int) now()->year, ++self::$rfqSequence),
            'generated_at' => now(),
        ]);

        $quotationItem = QuotationItem::create([
            'quotation_id' => $quotation->id,
            'preplist_item_id' => $preplistItem->id,
            'unit_price' => 100.00,
            'supplier_box_size' => 100,
            'quoted_at' => now(),
        ]);

        $payload = fn (string $qty) => [
            'quotation_id' => $quotation->id,
            'items' => [
                $quotationItem->id => [
                    'quotation_item_id' => (string) $quotationItem->id,
                    'included' => '1',
                    'qty' => $qty,
                    'min_remaining_months' => '0',
                ],
            ],
        ];

        // The line is priced per supplier box: 200 pieces is not a valid
        // quantity (it would total ₱20,000 for a ₱200 requirement).
        $this->actingAs($user)
            ->post(route('purchase-order.store'), $payload('200'))
            ->assertSessionHasErrors('items');

        $this->assertDatabaseCount('purchase_orders', 0);

        // 2 of their boxes cover the 200 pieces at ₱100 each.
        $this->actingAs($user)
            ->post(route('purchase-order.store'), $payload('2'))
            ->assertStatus(200);

        $line = PurchaseOrderItem::query()->firstOrFail();
        $this->assertSame(2, (int) $line->qty);
        $this->assertSame(100, (int) $line->box_size);
        $this->assertSame(200, $line->orderedPieces());
        $this->assertEqualsWithDelta(200.00, $line->extendedTotal(), 0.01);
        $this->assertSame(200, (int) $line->allocations()->sum('qty'));
    }

    public function test_the_ordered_brand_is_snapshotted_and_the_received_brand_is_recorded(): void
    {
        $user = $this->admin();
        $quoted = $this->quotedQuotation($user);
        $quotation = $quoted['quotation'];

        $quotationItem = $quotation->items()->orderBy('id')->firstOrFail();
        $quotationItem->update(['brand' => 'BrandAlpha']);

        $this->actingAs($user)
            ->post(route('purchase-order.store'), $this->storePayload($quotation))
            ->assertStatus(200);

        $po = PurchaseOrder::query()->firstOrFail();
        $line = $po->items()->where('quotation_item_id', $quotationItem->id)->firstOrFail();

        // The line carries the brand that was ordered.
        $this->assertSame('BrandAlpha', $line->brand);

        $this->actingAs($user)->post(route('purchase-order.send', ['purchaseOrder' => $po->id]));

        // Receiving records the brand that actually arrived.
        $this->actingAs($user)
            ->post(route('purchase-order.receive', ['purchaseOrder' => $po->id, 'purchaseOrderItem' => $line->id]), [
                'received_qty' => 10,
                'brand' => 'BrandDelivered',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('BrandDelivered', $line->receipts()->firstOrFail()->brand);
    }

    public function test_receive_toggle_rejects_stale_expected_state(): void
    {
        $user = $this->admin();
        $purchaseOrder = $this->makePurchaseOrder($user, PurchaseOrder::STATUS_SENT);

        $item = $purchaseOrder->items->first();

        $this->actingAs($user)
            ->post(route('purchase-order.receive', ['purchaseOrder' => $purchaseOrder->id, 'purchaseOrderItem' => $item->id]), [
                'expected_received' => '0',
            ])
            ->assertRedirect(route('purchase-order.show', ['purchaseOrder' => $purchaseOrder->id]))
            ->assertSessionHas('status', 'Line marked as received.');

        $this->actingAs($user)
            ->post(route('purchase-order.receive', ['purchaseOrder' => $purchaseOrder->id, 'purchaseOrderItem' => $item->id]), [
                'expected_received' => '0',
            ])
            ->assertRedirect(route('purchase-order.show', ['purchaseOrder' => $purchaseOrder->id]))
            ->assertSessionHasErrors('purchase_order');

        $this->assertTrue($item->fresh()->isReceived());
    }

    public function test_administrator_can_delete_a_draft_purchase_order_and_its_rows(): void
    {
        $admin = $this->admin();
        $purchaseOrder = $this->makePurchaseOrder($admin, PurchaseOrder::STATUS_DRAFT);

        $this->actingAs($admin)
            ->delete(route('purchase-order.destroy', ['purchaseOrder' => $purchaseOrder->id]))
            ->assertRedirect(route('purchase-order'))
            ->assertSessionHas('status');

        $this->assertDatabaseMissing('purchase_orders', ['id' => $purchaseOrder->id]);
        $this->assertDatabaseCount('purchase_order_items', 0);
    }

    public function test_administrator_can_delete_a_cancelled_purchase_order(): void
    {
        $admin = $this->admin();
        $purchaseOrder = $this->makePurchaseOrder($admin, PurchaseOrder::STATUS_CANCELLED);

        $this->actingAs($admin)
            ->delete(route('purchase-order.destroy', ['purchaseOrder' => $purchaseOrder->id]))
            ->assertRedirect(route('purchase-order'))
            ->assertSessionHas('status');

        $this->assertDatabaseMissing('purchase_orders', ['id' => $purchaseOrder->id]);
    }

    public function test_administrator_cannot_delete_a_sent_purchase_order(): void
    {
        $admin = $this->admin();
        $purchaseOrder = $this->makePurchaseOrder($admin, PurchaseOrder::STATUS_SENT);

        $this->actingAs($admin)
            ->delete(route('purchase-order.destroy', ['purchaseOrder' => $purchaseOrder->id]))
            ->assertRedirect(route('purchase-order'))
            ->assertSessionHasErrors('purchase_order');

        $this->assertDatabaseHas('purchase_orders', ['id' => $purchaseOrder->id]);
    }

    public function test_administrator_cannot_delete_a_completed_purchase_order(): void
    {
        $admin = $this->admin();
        $purchaseOrder = $this->makePurchaseOrder($admin, PurchaseOrder::STATUS_COMPLETED);

        $this->actingAs($admin)
            ->delete(route('purchase-order.destroy', ['purchaseOrder' => $purchaseOrder->id]))
            ->assertRedirect(route('purchase-order'))
            ->assertSessionHasErrors('purchase_order');

        $this->assertDatabaseHas('purchase_orders', ['id' => $purchaseOrder->id]);
    }

    public function test_a_viewer_cannot_delete_a_draft_purchase_order(): void
    {
        $viewer = $this->viewer();
        $purchaseOrder = $this->makePurchaseOrder($viewer, PurchaseOrder::STATUS_DRAFT);

        $this->actingAs($viewer)
            ->delete(route('purchase-order.destroy', ['purchaseOrder' => $purchaseOrder->id]))
            ->assertForbidden();

        $this->assertDatabaseHas('purchase_orders', ['id' => $purchaseOrder->id]);
    }

    public function test_a_procurement_officer_cannot_delete_a_draft_purchase_order(): void
    {
        $officer = $this->procurementOfficer();
        $purchaseOrder = $this->makePurchaseOrder($officer, PurchaseOrder::STATUS_DRAFT);

        $this->actingAs($officer)
            ->delete(route('purchase-order.destroy', ['purchaseOrder' => $purchaseOrder->id]))
            ->assertForbidden();

        $this->assertDatabaseHas('purchase_orders', ['id' => $purchaseOrder->id]);
    }

    public function test_delete_action_is_only_shown_to_administrators_for_draft_or_cancelled_orders(): void
    {
        $admin = $this->admin();
        $draft = $this->makePurchaseOrder($admin, PurchaseOrder::STATUS_DRAFT);

        $this->actingAs($admin)
            ->get(route('purchase-order.show', ['purchaseOrder' => $draft->id]))
            ->assertOk()
            ->assertSee('id="poDeleteBtn"', false)
            ->assertSee('Delete order');

        $this->actingAs($this->viewer())
            ->get(route('purchase-order.show', ['purchaseOrder' => $draft->id]))
            ->assertOk()
            ->assertDontSee('id="poDeleteBtn"', false);

        $sent = $this->makePurchaseOrder($admin, PurchaseOrder::STATUS_SENT);

        $this->actingAs($admin)
            ->get(route('purchase-order.show', ['purchaseOrder' => $sent->id]))
            ->assertOk()
            ->assertDontSee('id="poDeleteBtn"', false);

        // The destroy endpoint URL is identical to the GET show route, so the
        // index only carries the delete button when the order is deletable.
        $content = $this->actingAs($admin)
            ->get(route('purchase-order'))
            ->assertOk()
            ->getContent();

        // The delete endpoint URL matches the show route, so count the
        // destructive forms instead: exactly the draft one should render.
        $draftForm = 'action="'.route('purchase-order.destroy', ['purchaseOrder' => $draft->id]).'"';
        $sentForm = 'action="'.route('purchase-order.destroy', ['purchaseOrder' => $sent->id]).'"';

        $this->assertSame(1, substr_count($content, $draftForm));
        $this->assertSame(0, substr_count($content, $sentForm));
    }

    public function test_cancel_action_is_not_shown_once_the_order_is_closed(): void
    {
        $admin = $this->admin();

        $draft = $this->makePurchaseOrder($admin, PurchaseOrder::STATUS_DRAFT);
        $this->actingAs($admin)
            ->get(route('purchase-order.show', ['purchaseOrder' => $draft->id]))
            ->assertOk()
            ->assertSee('id="poCancelBtn"', false);

        foreach ([PurchaseOrder::STATUS_CANCELLED, PurchaseOrder::STATUS_COMPLETED] as $status) {
            $closed = $this->makePurchaseOrder($admin, $status);

            $this->actingAs($admin)
                ->get(route('purchase-order.show', ['purchaseOrder' => $closed->id]))
                ->assertOk()
                ->assertDontSee('id="poCancelBtn"', false);
        }
    }

    public function test_unknown_quotation_and_purchase_order_return_not_found(): void
    {
        $user = $this->admin();

        $this->actingAs($user)
            ->get('purchase-order/create/99999')
            ->assertNotFound();

        $this->actingAs($user)
            ->get('purchase-order/99999')
            ->assertNotFound();
    }

    public function test_viewer_sees_receive_checkboxes_as_restricted_modal_triggers(): void
    {
        $admin = $this->admin();
        $viewer = $this->viewer();

        $purchaseOrder = $this->makePurchaseOrder($admin, PurchaseOrder::STATUS_SENT);

        $this->actingAs($viewer)
            ->get(route('purchase-order.show', ['purchaseOrder' => $purchaseOrder->id]))
            ->assertOk()
            ->assertSee('data-access-restricted-modal-toggle', false)
            ->assertDontSee('onchange="this.form.submit()"', false);
    }
}
