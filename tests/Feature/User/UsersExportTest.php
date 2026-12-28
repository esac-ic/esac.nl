<?php

namespace Tests\Feature\User;

use App\Exports\UsersExport;
use App\Models\Certificate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use TestCase;

/** The "Active members" export: every column under its own heading, nothing internal. */
class UsersExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_column_is_under_its_heading()
    {
        $user = User::withoutEvents(fn () => User::factory()->member()->create([
            'email' => 'piet@example.org', 'IBAN' => 'NL91ABNA0417164300', 'incasso' => true,
            'eboekhouden_id' => 42, 'eboekhouden_sync_error' => 'internal sync error',
            'emergencyname' => 'Initial', 'emergencyrelation' => 'Father',
        ]));
        $certificate = new Certificate();
        $certificate->name = 'Klimvaardigheid 1';
        $certificate->abbreviation = 'KV1';
        $certificate->save();
        $user->certificates()->attach($certificate);

        $export = app(UsersExport::class);
        $headings = $export->headings();
        $row = array_values($export->collection()->sole());

        $this->assertCount(count($headings), $row);
        $column = fn (string $heading) => $row[array_search($heading, $headings, true)];
        $this->assertSame($user->id, $column('#'));
        $this->assertSame('piet@example.org', $column('Email address'));
        $this->assertSame('NL91ABNA0417164300', $column('IBAN'));
        $this->assertSame('Father', $column('Emergency contact relationship'));
        $this->assertSame('KV1', $column('Certificates'));
        $this->assertNotContains('internal sync error', $row);
    }
}
