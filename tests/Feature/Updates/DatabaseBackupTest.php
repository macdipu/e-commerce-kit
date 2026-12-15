<?php

use App\Domain\Updates\DatabaseBackup;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Only two throw-away tables are backed up and restored, so the rest of the test database is safe.
beforeEach(function () {
    if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
        $this->markTestSkipped('MySQL/MariaDB only.');
    }
    Schema::dropIfExists('hs_bk_notes');
    Schema::dropIfExists('hs_bk_new');
    Schema::create('hs_bk_notes', function ($t) {
        $t->id();
        $t->text('body')->nullable();
        $t->decimal('amount', 10, 2)->nullable();
    });
    $this->backup = new DatabaseBackup(['hs_bk_notes', 'hs_bk_new']);
    $this->file = sys_get_temp_dir().'/hs-backup-'.uniqid().'.sql.gz';
});

afterEach(function () {
    Schema::dropIfExists('hs_bk_notes');
    Schema::dropIfExists('hs_bk_new');
    @unlink($this->file);
});

it('restores exactly what was backed up, including awkward text', function () {
    $rows = [
        ['body' => "Line one\nLine two; with semicolon;\n", 'amount' => '12.50'],
        ['body' => "O'Brien \ back\slash \"quotes\" \r\n tab\t and \0 null byte", 'amount' => null],
        ['body' => 'বাংলা লেখা ✓ emoji 🍯', 'amount' => '0.00'],
        ['body' => null, 'amount' => '-3.10'],
    ];
    DB::table('hs_bk_notes')->insert($rows);

    $this->backup->dump($this->file);

    DB::table('hs_bk_notes')->delete();
    Schema::create('hs_bk_new', fn ($t) => $t->id()); // made by the failed update

    $this->backup->restore($this->file);

    expect(Schema::hasTable('hs_bk_new'))->toBeFalse()
        ->and(DB::table('hs_bk_notes')->orderBy('id')->get(['body', 'amount'])->map(fn ($r) => (array) $r)->all())->toBe($rows);
});
