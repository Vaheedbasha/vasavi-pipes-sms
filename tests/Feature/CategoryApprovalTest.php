<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoryApprovalTest extends TestCase
{
    use RefreshDatabase;

    public function test_categories_cannot_be_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $category = Category::create(['name' => 'Keep me']);

        $this->assertFalse($admin->can('delete', $category));
    }
}
