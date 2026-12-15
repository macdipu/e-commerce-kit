<?php

use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Category;
use App\Livewire\Admin\Products\Form;
use Livewire\Livewire;

it('sets category and sub category from the two design selects and keeps other listings', function () {
    $men = Category::query()->create(['name' => 'Men', 'slug' => 'men']);
    $panjabi = Category::query()->create(['name' => 'Panjabi', 'slug' => 'panjabi', 'parent_id' => $men->id]);
    $women = Category::query()->create(['name' => 'Women', 'slug' => 'women']);
    $sale = Category::query()->create(['name' => 'Sale', 'slug' => 'sale']);

    $form = Livewire::actingAs(staff(Role::Manager))->test(Form::class)
        ->call('pickCategory', (string) $men->id)
        ->call('pickSubCategory', (string) $panjabi->id);
    expect(array_map('intval', $form->get('categoryIds')))->toBe([$men->id, $panjabi->id]);

    // A product also listed elsewhere keeps that listing.
    $form->set('categoryIds', [$men->id, $panjabi->id, $sale->id]);
    expect(array_map('intval', $form->get('categoryIds')))->toBe([$men->id, $panjabi->id, $sale->id]);

    // A sub category that does not belong to the main category is ignored.
    $form->call('pickSubCategory', (string) $women->id);
    expect(array_map('intval', $form->get('categoryIds')))->toBe([$men->id, $sale->id]);

    // A new main category clears the sub category; unknown ids are ignored.
    $form->call('pickSubCategory', (string) $panjabi->id)->call('pickCategory', (string) $women->id);
    expect(array_map('intval', $form->get('categoryIds')))->toBe([$women->id, $sale->id]);
    $form->call('pickCategory', '999999');
    expect(array_map('intval', $form->get('categoryIds')))->toBe([$sale->id]);

    $form->call('removeCategory', $sale->id);
    expect($form->get('categoryIds'))->toBe([]);
});

it('turns a one-price product into one with variations from "Add option"', function () {
    Livewire::actingAs(staff(Role::Manager))->test(Form::class)
        ->assertSet('type', 'simple')
        ->call('startVariations')
        ->assertSet('type', 'variable')
        ->assertCount('options', 1);
});

it('keeps the product form behind its permissions', function () {
    Livewire::actingAs(staff(Role::Sales))->test(Form::class)->assertForbidden();
});
