<?php

namespace Tests\Feature;

use App\Models\ImportJob;
use App\Models\Role;
use App\Models\User;
use App\Services\Auth\AuthorizationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ImportDraftScopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_import_draft_metadata_rejects_invalid_mapping_and_accepts_omission(): void
    {
        app(AuthorizationService::class)->syncDefaults();
        $this->actingAs($this->createSuperAdmin());
        $this->post(route('admin.imports.store'), ['type' => 'products'])->assertRedirect()->assertSessionHasNoErrors();
        $draft = ImportJob::query()->sole();
        $this->assertSame('draft', $draft->status);
        $this->assertNull($draft->column_mapping);
        foreach (['{invalid', '[]', 'null', '{"name":4}', '{"name":""}', '{"name":{"nested":"x"}}'] as $mapping) {
            $this->post(route('admin.imports.store'), ['type' => 'products', 'column_mapping' => $mapping])
                ->assertSessionHasErrors('column_mapping');
        }
        $this->post(route('admin.imports.store'), ['type' => 'unknown'])->assertSessionHasErrors('type');
        $this->assertDatabaseCount('import_jobs', 1);
        $this->assertSame(0, (int) $draft->fresh()->rows_processed);
    }

    public function test_import_draft_is_honestly_labeled_and_creates_no_commerce_data(): void
    {
        app(AuthorizationService::class)->syncDefaults();
        $admin = $this->createSuperAdmin();
        $this->actingAs($admin)->withSession(['locale' => 'en'])
            ->get(route('admin.imports.index'))->assertOk()
            ->assertSee('This creates a safe draft only. It does not import any data yet.');

        $snapshot = static function (): array {
            $result = [];
            foreach (['products', 'users', 'orders', 'payments', 'inventory_lots', 'inventory_movements'] as $table) {
                $result[$table] = DB::table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
            }
            return $result;
        };
        $before = $snapshot();
        $payload = ['type' => 'products', 'file_name' => 'synthetic-draft.csv',
            'column_mapping' => '{"name":"Product Name","base_price":"Price"}'];

        $this->post(route('admin.imports.store'), $payload)->assertRedirect()
            ->assertSessionHasNoErrors();
        $draft = ImportJob::where('file_name', $payload['file_name'])->sole();
        $this->assertSame('draft', $draft->status);
        $this->assertSame(['name' => 'Product Name', 'base_price' => 'Price'], $draft->column_mapping);
        $this->assertSame(0, (int) $draft->rows_processed);
        $this->assertSame(0, (int) $draft->rows_failed);
        $this->assertSame($before, $snapshot());

        $count = ImportJob::count();
        $this->post(route('admin.imports.store'), ['type' => '', 'file_name' => null, 'column_mapping' => null])
            ->assertSessionHasErrors('type');
        $this->assertSame($count, ImportJob::count());

        $cashier = User::factory()->create(['role_as' => 1]);
        $cashier->roles()->sync([Role::where('slug', 'cashier')->firstOrFail()->id]);
        $this->actingAs($cashier->fresh())->get(route('admin.imports.index'))->assertForbidden();
        $this->post(route('admin.imports.store'), $payload)->assertForbidden();
        $this->assertSame($count, ImportJob::count());
    }
}
