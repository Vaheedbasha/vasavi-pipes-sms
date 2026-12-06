<?php

namespace Tests\Feature;

use App\Enums\ApprovalStatus;
use App\Filament\Resources\Categories\Pages\ManageCategories;
use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CategoryApprovalTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_created_category_is_approved_directly_with_generated_code(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(ManageCategories::class)
            ->callAction('create', ['name' => 'Pneumatic'])
            ->assertHasNoActionErrors();

        $category = Category::firstWhere('name', 'Pneumatic');
        $this->assertSame(ApprovalStatus::Approved, $category->status);
        $this->assertMatchesRegularExpression('/^CAT-\d{4}$/', $category->code);
        $this->assertNotNull($category->decided_by);
    }

    public function test_operator_created_category_starts_as_draft_and_cannot_set_status(): void
    {
        $operator = User::factory()->create();
        $this->actingAs($operator);

        Livewire::test(ManageCategories::class)
            ->callAction('create', ['name' => 'Hydraulic', 'status' => 'approved'])
            ->assertHasNoActionErrors();

        $category = Category::firstWhere('name', 'Hydraulic');
        $this->assertSame(ApprovalStatus::Draft, $category->status);
        $this->assertSame($operator->id, $category->created_by);
        $this->assertNull(Category::selectable()->first());
    }

    public function test_full_submit_approve_flow_makes_category_selectable(): void
    {
        $operator = User::factory()->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($operator);
        $category = Category::create(['name' => 'Electrical']);
        Livewire::test(ManageCategories::class)->callTableAction('submit', $category);
        $this->assertSame(ApprovalStatus::PendingApproval, $category->fresh()->status);

        $this->actingAs($admin);
        Livewire::test(ManageCategories::class)->callTableAction('approve', $category);

        $category = $category->fresh();
        $this->assertSame(ApprovalStatus::Approved, $category->status);
        $this->assertSame($admin->id, $category->decided_by);
        $this->assertSame(1, Category::selectable()->count());
    }

    public function test_rejection_requires_reason_and_operator_can_resubmit(): void
    {
        $operator = User::factory()->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($operator);
        $category = Category::create(['name' => 'Lubricants']);
        $category->submit($operator);

        $this->actingAs($admin);
        Livewire::test(ManageCategories::class)
            ->callTableAction('reject', $category, ['reason' => ''])
            ->assertHasTableActionErrors(['reason']);
        $this->assertSame(ApprovalStatus::PendingApproval, $category->fresh()->status);

        Livewire::test(ManageCategories::class)->callTableAction('reject', $category, ['reason' => 'Duplicate of existing']);
        $this->assertSame(ApprovalStatus::Rejected, $category->fresh()->status);
        $this->assertSame('Duplicate of existing', $category->fresh()->rejection_reason);

        $this->actingAs($operator);
        Livewire::test(ManageCategories::class)->callTableAction('submit', $category);
        $this->assertSame(ApprovalStatus::PendingApproval, $category->fresh()->status);
    }

    public function test_operator_cannot_approve_or_edit_after_submission(): void
    {
        $operator = User::factory()->create();
        $this->actingAs($operator);
        $category = Category::create(['name' => 'Mechanical']);
        $category->submit($operator);

        Livewire::test(ManageCategories::class)->assertTableActionHidden('approve', $category);
        $this->assertSame(ApprovalStatus::PendingApproval, $category->fresh()->status);

        $this->assertFalse($operator->can('update', $category->fresh()));
        $this->assertFalse($operator->can('approve', $category->fresh()));
    }

    public function test_operator_sees_only_approved_and_own_categories(): void
    {
        $operatorA = User::factory()->create();
        $operatorB = User::factory()->create();

        $this->actingAs($operatorB);
        $others = Category::create(['name' => 'B draft']);

        $this->actingAs(User::factory()->admin()->create());
        $approved = Category::create(['name' => 'Approved one']);

        $this->actingAs($operatorA);
        $own = Category::create(['name' => 'A draft']);

        Livewire::test(ManageCategories::class)
            ->assertCanSeeTableRecords([$approved, $own])
            ->assertCanNotSeeTableRecords([$others]);
    }

    public function test_category_name_must_be_unique(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        Category::create(['name' => 'Pneumatic']);

        Livewire::test(ManageCategories::class)
            ->callAction('create', ['name' => 'pneumatic'])
            ->assertHasActionErrors(['name']);
    }

    public function test_categories_cannot_be_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $category = Category::create(['name' => 'Keep me']);

        $this->assertFalse($admin->can('delete', $category));
    }
}
