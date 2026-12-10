<?php

namespace Tests\Feature\Products;

use App\Modules\Identity\Models\User;
use App\Modules\Products\Enums\CategoryPriceType;
use App\Modules\Products\Models\Category;
use App\Modules\Products\Models\Tag;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class CategoryCapabilityFormTest extends TestCase
{
    use RefreshDatabase;

    public function test_creating_a_category_persists_its_capabilities_and_enabled_tags(): void
    {
        $admin = User::factory()->administrator()->create();
        $vegetarian = Tag::query()->create(['name' => 'Vegetariana', 'slug' => 'vegetariana']);
        $spicy = Tag::query()->create(['name' => 'Picante', 'slug' => 'picante']);

        $this->actingAs($admin)->post(route('admin.product-categories.store'), [
            'name' => 'Pizzas',
            'sort_order' => 1,
            'is_active' => true,
            'price_type' => 'pizza',
            'ingredients_enabled' => true,
            'description_enabled' => false,
            'enabled_tags' => [$vegetarian->id, $spicy->id],
        ])->assertRedirect(route('admin.products.index'));

        $category = Category::query()->where('slug', 'pizzas')->sole();
        $this->assertSame(CategoryPriceType::Pizza, $category->price_type);
        $this->assertTrue($category->ingredients_enabled);
        $this->assertFalse($category->description_enabled);
        $this->assertEqualsCanonicalizing([$vegetarian->id, $spicy->id], $category->enabledTags()->pluck('tags.id')->all());
    }

    public function test_updating_a_category_changes_capabilities_and_syncs_enabled_tags(): void
    {
        $admin = User::factory()->administrator()->create();
        $category = Category::query()->create(['name' => 'Pizzas', 'slug' => 'pizzas', 'sort_order' => 1, 'is_active' => true, 'price_type' => 'pizza']);
        $vegetarian = Tag::query()->create(['name' => 'Vegetariana', 'slug' => 'vegetariana']);
        $spicy = Tag::query()->create(['name' => 'Picante', 'slug' => 'picante']);
        $category->enabledTags()->attach([$vegetarian->id, $spicy->id]);

        $this->actingAs($admin)->put(route('admin.product-categories.update', $category), [
            'name' => 'Pizzas',
            'sort_order' => 1,
            'is_active' => true,
            'price_type' => 'empanada',
            'ingredients_enabled' => false,
            'description_enabled' => true,
            'enabled_tags' => [$vegetarian->id],
        ])->assertRedirect(route('admin.products.index'));

        $category->refresh();
        $this->assertSame(CategoryPriceType::Empanada, $category->price_type);
        $this->assertEqualsCanonicalizing([$vegetarian->id], $category->enabledTags()->pluck('tags.id')->all());
    }

    public function test_capability_fields_are_optional_and_default_to_simple(): void
    {
        $admin = User::factory()->administrator()->create();

        $this->actingAs($admin)->post(route('admin.product-categories.store'), [
            'name' => 'Bebidas',
            'sort_order' => 1,
            'is_active' => true,
        ])->assertRedirect(route('admin.products.index'));

        $category = Category::query()->where('slug', 'bebidas')->sole();
        $this->assertSame(CategoryPriceType::Simple, $category->price_type);
        $this->assertTrue($category->description_enabled);
        $this->assertFalse($category->ingredients_enabled);
        $this->assertSame([], $category->enabledTags()->pluck('tags.id')->all());
    }

    public function test_enabled_tags_must_reference_existing_tags(): void
    {
        $admin = User::factory()->administrator()->create();

        $this->actingAs($admin)
            ->from(route('admin.products.index'))
            ->post(route('admin.product-categories.store'), [
                'name' => 'Pizzas',
                'sort_order' => 1,
                'is_active' => true,
                'enabled_tags' => [999999],
            ])->assertSessionHasErrors(['enabled_tags.0']);

        $this->assertSame(0, Category::query()->count());
    }
}
