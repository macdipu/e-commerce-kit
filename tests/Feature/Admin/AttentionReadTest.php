<?php

use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Product;
use App\Domain\Customers\Models\Customer;
use App\Domain\Questions\Models\ProductQuestion;
use App\Domain\Reports\Attention;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    Cache::flush();
    $this->product = Product::query()->create(['type' => 'simple', 'name' => 'Cotton panjabi', 'slug' => 'cotton-panjabi', 'price' => 125000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $this->shopper = Customer::query()->create(['phone' => '01711000222', 'name' => 'Rima Akter']);
});

function askQuestion(Product $product, Customer $shopper, string $text): ProductQuestion
{
    Cache::flush(); // counts are cached for 30 seconds; tests need the fresh numbers

    return ProductQuestion::query()->create(['product_id' => $product->id, 'customer_id' => $shopper->id, 'question' => $text]);
}

it('shows a new item as unread with the red dot', function () {
    askQuestion($this->product, $this->shopper, 'Is it cotton?');
    $moderator = staff(Role::Moderator);

    expect(Attention::for($moderator)->unread())->toBe(['questions' => true]);

    $this->actingAs($moderator)->get(route('admin.questions.index'))
        ->assertOk()
        ->assertSee('Mark all as read')
        ->assertSee('1 new');
});

it('marks everything read, keeps the work listed, and the dot goes away', function () {
    askQuestion($this->product, $this->shopper, 'Is it cotton?');
    $moderator = staff(Role::Moderator);

    $this->actingAs($moderator)->postJson(route('admin.attention.read-all'))
        ->assertOk()
        ->assertJson(['unread_count' => 0, 'unread' => ['questions' => false]]);

    $attention = Attention::for($moderator);
    expect($attention->unreadCount())->toBe(0)
        ->and($attention->counts()['questions'])->toBe(1); // the question still waits for an answer

    $this->actingAs($moderator)->get(route('admin.questions.index'))
        ->assertOk()
        ->assertSee('Unanswered questions')
        ->assertSee('class="count read"', false);
});

it('becomes unread again only when something new arrives', function () {
    $this->travelTo(now()->subMinutes(10));
    askQuestion($this->product, $this->shopper, 'Is it cotton?');
    $moderator = staff(Role::Moderator);
    Attention::for($moderator)->markRead('questions');
    $this->travelBack();

    Cache::flush();
    expect(Attention::for($moderator)->unreadCount())->toBe(0);

    askQuestion($this->product, $this->shopper, 'Do you have XXL?');
    expect(Attention::for($moderator)->unread())->toBe(['questions' => true]);
});

it('keeps read state per staff member', function () {
    askQuestion($this->product, $this->shopper, 'Is it cotton?');
    $one = staff(Role::Moderator);
    $two = staff(Role::Moderator);

    Attention::for($one)->markRead();

    expect(Attention::for($one)->unreadCount())->toBe(0)
        ->and(Attention::for($two)->unreadCount())->toBe(1);
});

it('marks one item read and opens its list', function () {
    askQuestion($this->product, $this->shopper, 'Is it cotton?');
    $moderator = staff(Role::Moderator);

    $this->actingAs($moderator)->post(route('admin.attention.open', 'questions'))
        ->assertRedirect(route('admin.questions.index'));

    expect(Attention::for($moderator)->unreadCount())->toBe(0);
});

it('never lets staff mark or open items they may not see', function () {
    $moderator = staff(Role::Moderator); // reviews and questions only

    $this->actingAs($moderator)->post(route('admin.attention.read', 'pending'))->assertNotFound();
    $this->actingAs($moderator)->post(route('admin.attention.open', 'pending'))->assertNotFound();
    $this->actingAs($moderator)->post('/'.trim(config('hellosquare.admin_path', 'admin'), '/').'/attention/anything/read')->assertNotFound();

    expect(DB::table('attention_reads')->where('key', 'pending')->exists())->toBeFalse();
});

it('marking all read only touches the items this person can see', function () {
    $moderator = staff(Role::Moderator);
    Attention::for($moderator)->markRead();

    $keys = DB::table('attention_reads')->where('user_id', $moderator->id)->pluck('key')->sort()->values()->all();
    expect($keys)->toBe(['questions', 'reviews']);
});

it('needs a signed-in staff member', function () {
    $this->post(route('admin.attention.read-all'))->assertRedirect();
    expect(DB::table('attention_reads')->count())->toBe(0);
});
