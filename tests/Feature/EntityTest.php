<?php

namespace Tests\Feature;

use App\Models\Preplist;
use App\Models\ProcuringEntity;
use App\Models\Quotation;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EntityTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $this->seed(AdminUserSeeder::class);

        return User::where('name', 'admin')->firstOrFail();
    }

    public function test_procuring_entity_profile_renders_related_projects(): void
    {
        $admin = $this->admin();
        $entity = ProcuringEntity::create([
            'name' => 'DOH Region VII',
            'type' => 'Regional Office',
            'address' => 'Osmeña Blvd, Cebu City',
        ]);

        $this->actingAs($admin)
            ->get(route('entities.show', ['type' => 'procuring_entity', 'id' => $entity->id]))
            ->assertOk()
            ->assertSee('DOH Region VII')
            ->assertSee('Related projects')
            ->assertSee('Portfolio');
    }

    public function test_supplier_profile_renders_related_history(): void
    {
        $admin = $this->admin();
        $supplier = Supplier::create([
            'name' => 'Greencore Pharmaceuticals',
            'contact_person' => 'P. Domingo',
        ]);

        $this->actingAs($admin)
            ->get(route('entities.show', ['type' => 'supplier', 'id' => $supplier->id]))
            ->assertOk()
            ->assertSee('Greencore Pharmaceuticals')
            ->assertSee('No RFQs sent to this supplier yet.')
            ->assertSee('Relationship');
    }

    public function test_entity_module_lists_real_database_records(): void
    {
        $entity = ProcuringEntity::create([
            'name' => 'DOH Region VII',
            'type' => 'Regional Office',
            'address' => 'Osmeña Blvd, Cebu City',
            'contact_person' => 'Dr. R. Villanueva',
            'contact_no' => '032-123-4567',
            'email' => 'doh.region7@gov.ph',
        ]);

        $supplier = Supplier::create([
            'name' => 'Triple Tact',
            'address' => 'Mandaue City, Cebu',
            'contact_person' => 'E. Lim',
            'contact_no' => '032-345-6789',
            'email' => 'sales@tripletact.com',
        ]);

        $this->actingAs($this->admin())
            ->get('/entities')
            ->assertOk()
            ->assertSee('DOH Region VII')
            ->assertSee('Triple Tact');
    }

    public function test_suppliers_tab_can_be_loaded_directly(): void
    {
        $this->actingAs($this->admin())
            ->get('/entities?tab=suppliers')
            ->assertOk()
            ->assertSee('data-active-tab="suppliers"', false);
    }

    public function test_procuring_entity_can_be_created_from_real_form(): void
    {
        $response = $this->actingAs($this->admin())
            ->post(route('entities.store', ['type' => 'procuring_entity']), [
                'name' => 'PGH Manila',
                'type' => 'Government Hospital',
                'address' => 'Taft Ave, Ermita, Manila',
                'contact_person' => 'N. Aquino',
                'contact_no' => '02-8554-8400',
                'email' => 'procurement@pgh.gov.ph',
            ]);

        $response->assertRedirect(route('entities', ['tab' => 'entities']));
        $response->assertSessionHas('status');
        $this->assertDatabaseHas('procuring_entities', [
            'name' => 'PGH Manila',
            'type' => 'Government Hospital',
        ]);
    }

    public function test_procuring_entity_form_offers_and_accepts_new_types(): void
    {
        $admin = $this->admin();
        $types = ['Rural Health Unit', 'Non Government Organization', 'Government Agency'];

        $this->actingAs($admin)
            ->get(route('entities.create', ['type' => 'procuring_entity']))
            ->assertOk();

        foreach ($types as $type) {
            $this->actingAs($admin)
                ->get(route('entities.create', ['type' => 'procuring_entity']))
                ->assertSee($type);

            $this->actingAs($admin)
                ->post(route('entities.store', ['type' => 'procuring_entity']), [
                    'name' => 'Sample '.$type,
                    'type' => $type,
                ])
                ->assertSessionHasNoErrors();

            $this->assertDatabaseHas('procuring_entities', [
                'name' => 'Sample '.$type,
                'type' => $type,
            ]);
        }
    }

    public function test_supplier_can_be_created_from_real_form(): void
    {
        $response = $this->actingAs($this->admin())
            ->post(route('entities.store', ['type' => 'supplier']), [
                'name' => 'GreenCore Pharmaceuticals',
                'address' => 'Quezon City, Metro Manila',
                'contact_person' => 'P. Domingo',
                'contact_no' => '02-8123-4455',
                'email' => 'orders@greencorepharma.ph',
            ]);

        $response->assertRedirect(route('entities', ['tab' => 'suppliers']));
        $response->assertSessionHas('status');
        $this->assertDatabaseHas('suppliers', [
            'name' => 'GreenCore Pharmaceuticals',
        ]);
    }

    public function test_procuring_entity_edit_form_shows_original_data(): void
    {
        $entity = ProcuringEntity::create([
            'name' => 'DOH Region VII',
            'type' => 'Regional Office',
            'address' => 'Osmeña Blvd, Cebu City',
            'contact_person' => 'Dr. R. Villanueva',
            'contact_no' => '032-123-4567',
            'email' => 'doh.region7@gov.ph',
        ]);

        $this->actingAs($this->admin())
            ->get(route('entities.edit', ['type' => 'procuring_entity', 'id' => $entity->id]))
            ->assertOk()
            ->assertSee('value="'.$entity->name.'"', false)
            ->assertSee($entity->address)
            ->assertSee('value="'.$entity->email.'"', false);
    }

    public function test_supplier_edit_form_shows_original_data(): void
    {
        $supplier = Supplier::create([
            'name' => 'GreenCore Pharmaceuticals',
            'address' => 'Quezon City, Metro Manila',
            'contact_person' => 'P. Domingo',
            'contact_no' => '02-8123-4455',
            'email' => 'orders@greencorepharma.ph',
        ]);

        $this->actingAs($this->admin())
            ->get(route('entities.edit', ['type' => 'supplier', 'id' => $supplier->id]))
            ->assertOk()
            ->assertSee('value="'.$supplier->name.'"', false)
            ->assertSee('value="'.$supplier->email.'"', false)
            ->assertSee(route('entities', ['tab' => 'suppliers']), false);
    }

    public function test_procuring_entity_can_be_updated(): void
    {
        $entity = ProcuringEntity::create([
            'name' => 'DOH Region VII',
            'type' => 'Regional Office',
        ]);

        $this->actingAs($this->admin())
            ->put(route('entities.update', ['type' => 'procuring_entity', 'id' => $entity->id]), [
                'name' => 'DOH Region VII Updated',
                'type' => 'Regional Office',
                'address' => 'Osmeña Blvd, Cebu City',
                'contact_person' => 'Dr. R. Villanueva',
                'contact_no' => '032-123-4567',
                'email' => 'doh.region7@gov.ph',
            ])
            ->assertRedirect(route('entities', ['tab' => 'entities']));

        $this->assertDatabaseHas('procuring_entities', [
            'id' => $entity->id,
            'name' => 'DOH Region VII Updated',
        ]);
    }

    public function test_procuring_entity_can_be_deleted(): void
    {
        $entity = ProcuringEntity::create([
            'name' => 'DOH Region VII',
            'type' => 'Regional Office',
        ]);

        $this->actingAs($this->admin())
            ->delete(route('entities.destroy', ['type' => 'procuring_entity', 'id' => $entity->id]))
            ->assertRedirect(route('entities', ['tab' => 'entities']));

        $this->assertDatabaseMissing('procuring_entities', [
            'id' => $entity->id,
        ]);
    }

    public function test_supplier_can_be_updated(): void
    {
        $supplier = Supplier::create([
            'name' => 'GreenCore Pharmaceuticals',
            'address' => 'Quezon City, Metro Manila',
        ]);

        $this->actingAs($this->admin())
            ->put(route('entities.update', ['type' => 'supplier', 'id' => $supplier->id]), [
                'name' => 'GreenCore Pharmaceuticals Updated',
                'address' => 'Makati City',
                'contact_person' => 'P. Domingo',
                'contact_no' => '02-8123-4455',
                'email' => 'orders@greencorepharma.ph',
            ])
            ->assertRedirect(route('entities', ['tab' => 'suppliers']));

        $this->assertDatabaseHas('suppliers', [
            'id' => $supplier->id,
            'name' => 'GreenCore Pharmaceuticals Updated',
        ]);
    }

    public function test_supplier_can_be_deleted(): void
    {
        $supplier = Supplier::create([
            'name' => 'GreenCore Pharmaceuticals',
        ]);

        $this->actingAs($this->admin())
            ->delete(route('entities.destroy', ['type' => 'supplier', 'id' => $supplier->id]))
            ->assertRedirect(route('entities', ['tab' => 'suppliers']));

        $this->assertDatabaseMissing('suppliers', [
            'id' => $supplier->id,
        ]);
    }

    public function test_a_supplier_name_can_be_reused_after_deletion(): void
    {
        $supplier = Supplier::create(['name' => 'NINE LIVES PHARMA']);

        $this->actingAs($this->admin())
            ->delete(route('entities.destroy', ['type' => 'supplier', 'id' => $supplier->id]))
            ->assertRedirect(route('entities', ['tab' => 'suppliers']));

        $this->actingAs($this->admin())
            ->post(route('entities.store', ['type' => 'supplier']), ['name' => 'NINE LIVES PHARMA'])
            ->assertRedirect(route('entities', ['tab' => 'suppliers']))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('suppliers', ['name' => 'NINE LIVES PHARMA']);
    }

    public function test_procuring_entities_are_alphabetical_and_filterable(): void
    {
        $user = $this->admin();
        ProcuringEntity::create(['name' => 'Zeta Hospital', 'type' => 'Government Hospital']);
        ProcuringEntity::create(['name' => 'Alpha Office', 'type' => 'Regional Office']);
        ProcuringEntity::create(['name' => 'Mid Clinic', 'type' => 'Regional Office']);

        $this->actingAs($user)
            ->get(route('entities', ['tab' => 'entities']))
            ->assertOk()
            ->assertSeeInOrder(['Alpha Office', 'Mid Clinic', 'Zeta Hospital']);

        $this->actingAs($user)
            ->get(route('entities', ['tab' => 'entities', 'q' => 'Zeta']))
            ->assertOk()
            ->assertSee('Zeta Hospital')
            ->assertDontSee('Alpha Office');

        $this->actingAs($user)
            ->get(route('entities', ['tab' => 'entities', 'entity_type' => 'Regional Office']))
            ->assertOk()
            ->assertSee('Alpha Office')
            ->assertSee('Mid Clinic')
            ->assertDontSee('Zeta Hospital');
    }

    public function test_procuring_entities_paginate_with_the_page_size(): void
    {
        $user = $this->admin();

        for ($i = 1; $i <= 12; $i++) {
            ProcuringEntity::create([
                'name' => sprintf('Entity %02d', $i),
                'type' => 'Regional Office',
            ]);
        }

        $this->actingAs($user)
            ->get(route('entities', ['tab' => 'entities', 'per_page' => 5]))
            ->assertOk()
            ->assertSee('Showing 1-5 of 12');

        $this->actingAs($user)
            ->get(route('entities', ['tab' => 'entities', 'per_page' => 5, 'page' => 2]))
            ->assertOk()
            ->assertSee('Showing 6-10 of 12');
    }

    public function test_suppliers_are_alphabetical_searchable_and_filterable(): void
    {
        $user = $this->admin();
        $quoted = Supplier::create(['name' => 'Zeta Supplier']);
        Supplier::create(['name' => 'Alpha Supplier']);
        Supplier::create(['name' => 'Mid Supplier']);

        $preplist = Preplist::create([
            'created_by' => $user->id,
            'name' => 'Supplier filter batch',
            'reference_no' => 'PL-2026-9001',
        ]);
        Quotation::create([
            'preplist_id' => $preplist->id,
            'supplier_id' => $quoted->id,
            'created_by' => $user->id,
            'rfq_number' => 'RFQ-2026-9001',
        ]);

        $this->actingAs($user)
            ->get(route('entities', ['tab' => 'suppliers']))
            ->assertOk()
            ->assertSeeInOrder(['Alpha Supplier', 'Mid Supplier', 'Zeta Supplier']);

        $this->actingAs($user)
            ->get(route('entities', ['tab' => 'suppliers', 'q' => 'Zeta']))
            ->assertOk()
            ->assertSee('Zeta Supplier')
            ->assertDontSee('Alpha Supplier');

        $this->actingAs($user)
            ->get(route('entities', ['tab' => 'suppliers', 'supplier_activity' => 'quoted']))
            ->assertOk()
            ->assertSee('Zeta Supplier')
            ->assertDontSee('Alpha Supplier');
    }

    public function test_suppliers_paginate_with_the_page_size(): void
    {
        $user = $this->admin();

        for ($i = 1; $i <= 12; $i++) {
            Supplier::create(['name' => sprintf('Supplier %02d', $i)]);
        }

        $this->actingAs($user)
            ->get(route('entities', ['tab' => 'suppliers', 'per_page' => 5]))
            ->assertOk()
            ->assertSee('Showing 1-5 of 12 suppliers');

        $this->actingAs($user)
            ->get(route('entities', ['tab' => 'suppliers', 'per_page' => 5, 'page' => 2]))
            ->assertOk()
            ->assertSee('Showing 6-10 of 12 suppliers');
    }
}
