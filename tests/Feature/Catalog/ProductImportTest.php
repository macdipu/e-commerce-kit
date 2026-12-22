<?php

use App\Domain\Access\Permission as P;
use App\Domain\Access\Role;
use App\Domain\Catalog\Import\ImportException;
use App\Domain\Catalog\Import\ImportFile;
use App\Domain\Catalog\Import\ImportRunner;
use App\Domain\Catalog\Import\RemotePhoto;
use App\Domain\Catalog\Jobs\ImportProducts;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\InventoryMovement;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductDetail;
use App\Domain\Catalog\Models\ProductImport;
use App\Domain\Catalog\Services\InventoryService;
use App\Livewire\Admin\ProductImport\Create;
use App\Livewire\Admin\ProductImport\Show;
use App\Livewire\Admin\Products\Index;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = staff(Role::SuperAdmin);
    $this->actingAs($this->admin);
});

/** Open the file as staff do, and start it. */
function importFile(string $csv, string $status = 'draft'): ProductImport
{
    $import = app(ImportRunner::class)->open($csv, 'list.csv', auth()->user());
    Livewire::test(Show::class, ['import' => $import])->set('newStatus', $status)->call('start')->assertHasNoErrors();

    return $import->refresh();
}

/** @return list<string> mistakes of the whole file, nothing saved */
function importMistakes(string $csv): array
{
    $import = app(ImportRunner::class)->open($csv, 'list.csv', auth()->user());
    $planner = ImportRunner::planner(auth()->user(), 'draft')->prepare($import->items);

    return collect($import->items)->flatMap(fn ($i) => $planner->plan($i)['errors'])->all();
}

it('adds new products with categories, tags, details and stock', function () {
    $age = ProductDetail::query()->create(['name' => 'Age', 'slug' => 'age', 'kind' => 'choice', 'is_filter' => true]);
    $age->choices()->createMany([['label' => '3–5 years', 'position' => 0], ['label' => '6–8 years', 'position' => 1]]);
    Category::query()->create(['name' => 'Toys', 'slug' => 'toys', 'is_active' => true]);

    $import = importFile("\xEF\xBB\xBFName,SKU,Price,Compare-at price,Cost price,Stock,Categories,Tags,Age,Description,Whatever\n"
        ."কাঠের ট্রেন,train-1,\"৳1,250.50\",১৪৫০,800,২০,Toys > Trains,gift; wood,3–5 years; 6–8 years,\"Two\n\nparts <script>x</script>\",zzz\n"
        ."Ball,,250,,,,,,,,\n");

    expect($import->only(['status', 'created_count', 'failed_count', 'position', 'items']))->toBe(['status' => 'done', 'created_count' => 2, 'failed_count' => 0, 'position' => 2, 'items' => null]);
    $train = Product::query()->where('sku', 'TRAIN-1')->sole();
    expect($train->only(['name', 'price', 'compare_at_price', 'cost_price', 'stock']))->toBe(['name' => 'কাঠের ট্রেন', 'price' => 125050, 'compare_at_price' => 145000, 'cost_price' => 80000, 'stock' => 20])
        ->and($train->status->value)->toBe('draft')
        ->and($train->categories->pluck('name')->sort()->values()->all())->toBe(['Toys', 'Trains'])
        ->and($train->categories->firstWhere('name', 'Trains')->parent()->value('name'))->toBe('Toys')
        ->and($train->tags->pluck('name')->sort()->values()->all())->toBe(['gift', 'wood'])
        ->and($train->detailRows())->toBe(['Age' => '3–5 years, 6–8 years'])
        ->and($train->description)->not->toContain('<script');
    $move = InventoryMovement::query()->where('product_id', $train->id)->sole();
    expect($move->change)->toBe(20)->and($move->user_id)->toBe($this->admin->id);
    expect(Product::query()->where('name', 'Ball')->sole()->sku)->not->toBeEmpty();
});

it('adds a product with variations from rows that belong together', function () {
    importFile("Name,SKU,Price,Stock,Option 1,Value 1,Option 2,Value 2\nShirt,S-R-M,450,10,Colour,Red,Size,M\nShirt,S-R-L,480,5,Colour,Red,Size,L\n,S-B-M,,3,,Blue,,M\nCap,CAP,100,1,,,,\n", 'active');

    $shirt = Product::query()->where('name', 'Shirt')->sole();
    expect($shirt->isVariable())->toBeTrue()->and($shirt->price)->toBe(45000)->and($shirt->stock)->toBe(18)->and($shirt->status->value)->toBe('active')
        ->and($shirt->options()->with('values')->get()->mapWithKeys(fn ($o) => [$o->name => $o->values->pluck('value')->all()])->all())->toBe(['Colour' => ['Red', 'Blue'], 'Size' => ['M', 'L']])
        ->and($shirt->variants()->orderBy('position')->pluck('price', 'sku')->all())->toBe(['S-R-M' => 45000, 'S-R-L' => 48000, 'S-B-M' => 45000]);
    $this->get($shirt->url())->assertOk()->assertSee('Shirt');
});

it('changes only what the file gives, and does nothing the second time', function () {
    $csv = "SKU,Price,Stock,Name\nA-1,300,7,\n";
    importFile("Name,SKU,Price,Cost price,Stock,Brand,Categories\nKite,A-1,200,120,10,Fly,Outdoor\n");
    $kite = Product::query()->where('sku', 'A-1')->sole();

    expect(importFile($csv)->updated_count)->toBe(1)
        ->and($kite->refresh()->only(['name', 'price', 'cost_price', 'stock', 'brand']))->toBe(['name' => 'Kite', 'price' => 30000, 'cost_price' => 12000, 'stock' => 7, 'brand' => 'Fly'])
        ->and($kite->categories->pluck('name')->all())->toBe(['Outdoor']);
    $moves = InventoryMovement::query()->count();
    expect(importFile($csv)->same_count)->toBe(1)->and(InventoryMovement::query()->count())->toBe($moves);
});

it('changes one variation by its SKU and keeps the others', function () {
    importFile("Name,SKU,Price,Stock,Option 1,Value 1\nShirt,V-M,450,10,Size,M\nShirt,V-L,480,5,Size,L\n");
    importFile("Name,SKU,Price,Stock,Option 1,Value 1\nShirt,V-M,500,2,Size,M\n");

    $shirt = Product::query()->where('name', 'Shirt')->sole();
    expect($shirt->variants()->pluck('stock', 'sku')->sortKeys()->all())->toBe(['V-L' => 5, 'V-M' => 2])
        ->and($shirt->price)->toBe(48000)->and($shirt->stock)->toBe(7);
    expect(importMistakes("SKU,Price\n{$shirt->sku},1\n"))->toHaveCount(1);
});

it('takes the shop\'s own export back without changing anything', function () {
    importFile("Name,SKU,Price,Compare-at price,Stock,Categories,Status\nKite,A-1,200,250,10,Toys > Outdoor,active\n=cmd,A-2,20,,1,,draft\n");
    importFile("Name,SKU,Price,Stock,Option 1,Value 1\nShirt,V-M,450,10,Size,M\nShirt,V-L,480,5,Size,L\n");
    $download = Livewire::test(Index::class)->call('export');
    $csv = base64_decode($download->effects['download']['content']);

    $import = importFile($csv);
    expect($import->only(['same_count', 'updated_count', 'created_count', 'failed_count']))->toBe(['same_count' => 3, 'updated_count' => 0, 'created_count' => 0, 'failed_count' => 0]);
});

it('explains mistakes and imports the rest', function () {
    $csv = "Name,SKU,Price,Compare-at price,Stock,Status,Shelf\n"
        ."Good,G-1,100,,5,,B2\n"
        ."No price,G-2,,,,\n"
        ."Bad price,G-3,ten,,,\n"
        ."Bad sale,G-4,100,90,,\n"
        ."Twice,G-1,100,,,\n"
        ."Half,G-5,100,,1.5,\n"
        ."Odd,G-6,100,,,maybe\n"
        ."Long,1.23E+11,100,,,\n"
        .",G-7,100,,,\n";
    $page = Livewire::test(Show::class, ['import' => app(ImportRunner::class)->open($csv, 'x.csv', $this->admin)]);
    $page->assertSee('1 new')->assertSee('8 with a mistake')->assertSee('Excel shortened the SKU')->assertSee('Import 1 product')->assertSee('Shelf');
    expect(Product::query()->count())->toBe(0);

    $page->call('start');
    expect(Product::query()->pluck('name')->all())->toBe(['Good']);
    $import = ProductImport::query()->sole();
    expect($import->failed_count)->toBe(8)->and($import->problems[0])->toMatchArray(['line' => 3, 'name' => 'No price'])
        ->and($import->problems[3]['text'])->toContain('G-1');
});

it('never makes the same product twice', function () {
    importFile("Name,Price\nKite,100\n");
    expect(importMistakes("Name,Price\nkite,100\n"))->toHaveCount(1)
        ->and(importMistakes("Name,Price\nBall,100\nBall,120\n"))->toHaveCount(1);

    $import = importFile("Name,Price\nDrum,100\n");
    ImportProducts::dispatchSync($import->id);                       // the job ran again
    Livewire::test(Show::class, ['import' => $import])->call('start'); // or start was pressed twice
    expect(Product::query()->where('name', 'Drum')->count())->toBe(1);
});

it('refuses files it cannot read', function (string $raw, string $why) {
    expect(fn () => ImportFile::read($raw))->toThrow(ImportException::class, $why);
})->with([
    ["Nam\xE9,Price\nx,1", 'cannot be read'],
    ["Foo,Bar\nx,1", 'column names'],
    ["Name,Price\n", 'no products'],
    ["Name,Price,Price\nx,1,2", 'twice'],
    ["Name,Price\n".str_repeat("x,1\n", ImportFile::MAX_ROWS + 1), 'more than'],
]);

it('leaves the product alone when one part fails', function () {
    importFile("Name,SKU,Price,Stock\nKite,K-1,100,5\n");
    $this->mock(InventoryService::class)->shouldReceive('set')->andThrow(new RuntimeException('disk full'));
    $import = importFile("SKU,Price,Stock\nK-1,200,9\n");
    expect($import->status)->toBe('done')->and($import->failed_count)->toBe(1)->and(Product::query()->sole()->price)->toBe(10000);
});

it('works in the background and stops when the person may no longer do it', function () {
    Queue::fake();
    $import = importFile("Name,Price\nA,1\nB,2\n");
    Queue::assertPushed(ImportProducts::class, 1);
    expect($import->status)->toBe('running')->and(Product::query()->count())->toBe(0);
    Livewire::test(Show::class, ['import' => $import])->assertSee('0 of 2 done');

    User::query()->whereKey($this->admin->id)->update(['is_active' => false]);
    (new ImportProducts($import->id))->handle(app(ImportRunner::class));
    expect($import->refresh()->status)->toBe('stopped')->and(Product::query()->count())->toBe(0);
});

it('is only for staff who may add and change products', function () {
    $this->get(adminUrl('products'))->assertSee(adminUrl('products/import'), false);
    $import = app(ImportRunner::class)->open("Name,Price\nA,1\n", 'x.csv', $this->admin);
    $viewer = User::factory()->create();
    $viewer->givePermissionTo([P::ManageProducts->value, P::EditProducts->value]);

    $this->actingAs($viewer)->get(adminUrl('products/import'))->assertForbidden();
    $this->actingAs($viewer)->get(adminUrl('products/import/'.$import->id))->assertForbidden();
    Livewire::actingAs($viewer)->test(Create::class)->assertForbidden();
});

it('needs the stock and category permissions for those columns', function () {
    $some = User::factory()->create();
    $some->givePermissionTo([P::ManageProducts->value, P::EditProducts->value, P::CreateProducts->value]);
    $this->actingAs($some);

    expect(importMistakes("Name,Price,Stock\nA,1,5\n"))->toBe(['You may not change stock. Leave the Stock column out.'])
        ->and(importMistakes("Name,Price,Categories\nA,1,New one\n")[0])->toContain('may not make categories')
        ->and(importMistakes("Name,Price,Stock,Option 1,Value 1\nA,1,,Size,M\nA,1,5,Size,L\n"))->toHaveCount(1);
});

it('reads a file and gives a sample that works', function () {
    $sample = Livewire::test(Create::class)->call('sample');
    $csv = base64_decode($sample->effects['download']['content']);
    expect(importMistakes($csv))->toBe([]);

    Livewire::test(Create::class)->call('read', "Foo\nx", 'bad.csv')->assertHasErrors('file')
        ->call('read', $csv, 'good.csv')->assertHasNoErrors()->assertRedirect();
});

// --- Photos ------------------------------------------------------------------------------

function fakeLookup(array $hosts): void
{
    app()->bind(RemotePhoto::class, fn () => new class($hosts) extends RemotePhoto
    {
        public function __construct(private array $hosts) {}

        protected function lookup(string $host): array
        {
            return $this->hosts[$host] ?? [];
        }
    });
}

it('adds photos from public websites, once', function () {
    Storage::fake(config('hellosquare.media_disk'));
    fakeLookup(['pics.test' => ['93.184.216.34']]);
    ob_start();
    imagepng(imagecreatetruecolor(300, 200));
    $png = ob_get_clean();
    Http::fake(['https://pics.test/a.png' => Http::response($png), 'https://pics.test/page' => Http::response('<html>')]);

    $import = importFile("Name,SKU,Price,Photos\nKite,K-1,100,https://pics.test/a.png https://pics.test/page\n");
    $kite = Product::query()->sole();
    expect($kite->images()->count())->toBe(1)->and($import->created_count)->toBe(1)->and($import->problems[0]['text'])->toContain('Photo 2')->toContain('does not lead to a photo');
    expect(importFile("SKU,Photos\nK-1,https://pics.test/a.png\n")->same_count)->toBe(1);
});

it('never fetches an address inside the network', function (string $url) {
    fakeLookup(['inside.test' => ['10.0.0.5'], 'mixed.test' => ['93.184.216.34', '127.0.0.1'], 'cloud.test' => ['169.254.169.254'],
        '127.0.0.1' => ['127.0.0.1'], 'hop.test' => ['93.184.216.34'], 'zero.test' => ['0.0.0.0'], 'cgnat.test' => ['100.64.0.1']]);
    Http::fake(['http://hop.test/*' => Http::response('', 302, ['Location' => 'http://inside.test/secret']), '*' => Http::response('secret')]);

    expect(fn () => app(RemotePhoto::class)->fetch($url))->toThrow(ImportException::class);
    Http::assertNotSent(fn ($r) => ! str_starts_with($r->url(), 'http://hop.test/'));
})->with(['http://inside.test/a.png', 'http://mixed.test/a.png', 'http://cloud.test/latest', 'http://127.0.0.1/a.png', 'http://hop.test/a.png', 'http://zero.test/a',
    'http://cgnat.test/a', 'http://hop.test:8080/a.png', 'ftp://hop.test/a.png', 'http://user:pw@hop.test/a.png', 'http://[::1]/a.png']);
