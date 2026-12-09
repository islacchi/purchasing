<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\ProcuringEntity;
use App\Models\Project;
use App\Models\ProjectItem;
use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProjectItemSuggestionTest extends TestCase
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

    private function project(User $user, ProcuringEntity $entity, string $title = 'Purchase of pharma supplies'): Project
    {
        return Project::create([
            'procuring_entity_id' => $entity->id,
            'created_by' => $user->id,
            'title' => $title,
            'reference_no' => 'RF-'.uniqid(),
            'mode_of_procurement' => 'small_value',
        ]);
    }

    private function item(string $name, string $unit = 'box', ?int $boxSize = 100, string $category = 'drugs and medicines'): Item
    {
        $categoryModel = ItemCategory::firstOrCreate(['name' => $category]);

        return Item::create([
            'category_id' => $categoryModel->id,
            'name' => $name,
            'unit' => $unit,
            'box_size' => $boxSize,
        ]);
    }

    private function addLine(Project $project, Item $item): ProjectItem
    {
        return ProjectItem::create([
            'project_id' => $project->id,
            'item_id' => $item->id,
            'quantity' => 10,
            'unit_cost' => 12.50,
            'fulfillment_status' => 'pending',
        ]);
    }

    public function test_item_suggestions_return_previously_added_item_descriptions(): void
    {
        $user = $this->admin();
        $project = $this->project($user, $this->entity());
        $item = $this->item('Paracetamol 500mg tablet', 'tablet', 100);
        $this->addLine($project, $item);

        // Only the description is sent to the form; category, unit, box size,
        // and usage counts are deliberately omitted.
        $this->actingAs($user)
            ->getJson(route('projects.item-suggestions', ['q' => 'para']))
            ->assertOk()
            ->assertExactJson([
                'items' => [
                    ['name' => 'Paracetamol 500mg tablet'],
                ],
            ]);
    }

    public function test_item_suggestions_exclude_items_never_added_to_a_project(): void
    {
        $user = $this->admin();
        $this->item('Never used medicine');

        $this->actingAs($user)
            ->getJson(route('projects.item-suggestions', ['q' => 'never']))
            ->assertOk()
            ->assertJsonCount(0, 'items');
    }

    public function test_item_suggestions_rank_prefix_matches_above_contains_matches(): void
    {
        $user = $this->admin();
        $entity = $this->entity();
        $project = $this->project($user, $entity);

        $prefix = $this->item('Ampicillin 500mg capsule');
        $contains = $this->item('Co-Ampicillin 500mg capsule');

        $this->addLine($project, $prefix);
        $this->addLine($project, $contains);
        $this->addLine($project, $contains);

        $this->actingAs($user)
            ->getJson(route('projects.item-suggestions', ['q' => 'ampi']))
            ->assertOk()
            ->assertJsonPath('items.0.name', 'Ampicillin 500mg capsule')
            ->assertJsonPath('items.1.name', 'Co-Ampicillin 500mg capsule');
    }

    public function test_item_suggestions_rank_frequently_used_items_higher(): void
    {
        $user = $this->admin();
        $entity = $this->entity();
        $project = $this->project($user, $entity);

        $rare = $this->item('Paracetamol 500mg tablet', 'tablet');
        $common = $this->item('Paracetamol syrup', 'bottle');

        $this->addLine($project, $rare);
        $this->addLine($project, $common);
        $this->addLine($project, $common);

        $this->actingAs($user)
            ->getJson(route('projects.item-suggestions', ['q' => 'paracetamol']))
            ->assertOk()
            ->assertJsonPath('items.0.name', 'Paracetamol syrup')
            ->assertJsonPath('items.1.name', 'Paracetamol 500mg tablet');
    }

    public function test_item_suggestions_rank_recently_used_items_higher_when_usage_ties(): void
    {
        $user = $this->admin();
        $entity = $this->entity();
        $project = $this->project($user, $entity);

        $older = $this->item('Salbutamol 100mcg inhaler', 'inhaler');
        $newer = $this->item('Salbutamol nebulizer', 'bottle');

        $this->addLine($project, $older);
        $this->addLine($project, $newer);

        $this->actingAs($user)
            ->getJson(route('projects.item-suggestions', ['q' => 'salbutamol']))
            ->assertOk()
            ->assertJsonPath('items.0.name', 'Salbutamol nebulizer')
            ->assertJsonPath('items.1.name', 'Salbutamol 100mcg inhaler');
    }

    public function test_item_suggestions_match_every_word_in_any_order(): void
    {
        $user = $this->admin();
        $project = $this->project($user, $this->entity());
        $this->addLine($project, $this->item('Paracetamol 500mg tablet', 'tablet'));

        $this->actingAs($user)
            ->getJson(route('projects.item-suggestions', ['q' => '500mg para']))
            ->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.name', 'Paracetamol 500mg tablet');
    }

    public function test_item_suggestions_are_capped_at_eight_results(): void
    {
        $user = $this->admin();
        $entity = $this->entity();
        $project = $this->project($user, $entity);

        for ($i = 1; $i <= 12; $i++) {
            $this->addLine($project, $this->item('Widget item '.$i));
        }

        $this->actingAs($user)
            ->getJson(route('projects.item-suggestions', ['q' => 'widget']))
            ->assertOk()
            ->assertJsonCount(8, 'items');
    }

    public function test_item_suggestions_return_nothing_for_a_blank_query(): void
    {
        $user = $this->admin();
        $project = $this->project($user, $this->entity());
        $this->addLine($project, $this->item('Paracetamol 500mg tablet'));

        $this->actingAs($user)
            ->getJson(route('projects.item-suggestions', ['q' => '   ']))
            ->assertOk()
            ->assertJsonCount(0, 'items');
    }

    public function test_item_suggestions_require_authentication(): void
    {
        $this->getJson(route('projects.item-suggestions', ['q' => 'para']))
            ->assertUnauthorized();
    }

    public function test_project_form_wires_up_item_suggestions(): void
    {
        $user = $this->admin();

        $this->actingAs($user)
            ->get(route('projects.create'))
            ->assertOk()
            ->assertSee('data-suggestions-url="'.route('projects.item-suggestions').'"', false)
            ->assertSee('itemSuggestionPanel', false);
    }
}
