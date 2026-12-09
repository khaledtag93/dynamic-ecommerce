<?php

namespace Tests\Feature;

use App\Http\Livewire\Admin\Product\Index as ProductIndex;
use App\Models\Category;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Livewire;
use Tests\TestCase;

class SharedExperienceQualificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalog_uses_complete_arabic_phrases_after_filter_refresh_and_preserves_merchant_names(): void
    {
        $admin = $this->createSuperAdmin();
        Category::create([
            'name' => 'Merchant Original Name', 'slug' => 'merchant-original-name',
            'description' => 'Synthetic category', 'meta_title' => 'QA',
            'meta_keyword' => 'QA', 'meta_description' => 'QA', 'status' => 0,
        ]);

        $this->actingAs($admin)->withSession(['locale' => 'ar']);
        app()->setLocale('ar');
        $expected = [
            'Catalog workspace' => 'مساحة عمل الكتالوج',
            'Use this page for fast catalog operations, then jump into create, categories, or bulk cleanup from the same workspace.' => 'أدر الكتالوج بسرعة وانتقل من هنا إلى إضافة المنتجات أو إدارة التصنيفات أو الإجراءات الجماعية.',
            'Products needing content review' => 'منتجات تحتاج إلى مراجعة المحتوى',
            'Low and unavailable stock' => 'المخزون المنخفض وغير المتوفر',
            'Currently visible products' => 'المنتجات الظاهرة حاليًا',
            'Current merchandising selection' => 'المنتجات المختارة للعرض المميز',
            'Filter workspace' => 'تصفية الكتالوج',
            'Search, narrow, and reset the catalog list without leaving the page.' => 'ابحث وصفِّ قائمة الكتالوج وأعد ضبطها دون مغادرة الصفحة.',
            'All Categories' => 'كل التصنيفات',
            'Featured only' => 'المنتجات المميزة فقط',
            'Not featured' => 'غير مميزة',
            'Bulk selection' => 'تحديد جماعي',
        ];

        foreach ($expected as $key => $value) {
            $this->assertSame($value, __($key));
        }
        $response = $this->get(route('admin.products.index'))->assertOk();
        $response->assertSee('مساحة عمل الكتالوج')->assertSee('تصفية الكتالوج')
            ->assertSee('كل التصنيفات')->assertSee('منتجات تحتاج إلى مراجعة المحتوى')
            ->assertSee('Merchant Original Name');

        Livewire::test(ProductIndex::class)
            ->set('search', 'no-matching-product')
            ->assertSet('search', 'no-matching-product')
            ->assertSee('مساحة عمل الكتالوج')
            ->assertSee('تصفية الكتالوج')
            ->assertSee('Merchant Original Name');

        $this->withSession(['locale' => 'en'])->get(route('admin.products.index'))
            ->assertOk()->assertSee('Catalog workspace')->assertSee('Filter workspace')
            ->assertSee('Merchant Original Name');
    }

    public function test_large_pagination_localizes_summary_and_keeps_query_fragment_current_page_and_boundaries(): void
    {
        foreach (['ar', 'en'] as $locale) {
            app()->setLocale($locale);
            foreach ([1, 10, 4407] as $page) {
                $count = $page === 4407 ? 8 : 12;
                $paginator = new LengthAwarePaginator(range(1, $count), 52880, 12, $page, [
                    'path' => 'http://localhost/admin/growth/operations', 'pageName' => 'trigger_page',
                ]);
                $paginator->appends(['status' => 'failed'])->fragment('growth-trigger-log');
                $html = (string) $paginator->links();
                $this->assertStringContainsString('flowra-pagination', $html);
                $this->assertStringContainsString('aria-current="page"', $html);
                $this->assertStringContainsString('page-item flex-shrink-0', $html);
                $this->assertStringContainsString('page-link text-nowrap', $html);
                $first = (($page - 1) * 12) + 1;
                $last = $first + $count - 1;
                $summary = $locale === 'ar'
                    ? "عرض النتائج من {$first} إلى {$last} من أصل 52880"
                    : "Showing {$first} to {$last} of 52880 results";
                $this->assertStringContainsString($summary, $html);
                $this->assertStringContainsString('status=failed', $html);
                $this->assertStringContainsString('trigger_page=', $html);
                $this->assertStringContainsString('#growth-trigger-log', $html);
                $this->assertSame($page !== 1, str_contains($html, 'rel="prev"'));
                $this->assertSame($page !== 4407, str_contains($html, 'rel="next"'));
            }
        }
    }

    public function test_cashier_barcode_input_has_native_required_guard_in_both_locales(): void
    {
        $admin = $this->createSuperAdmin();
        foreach (['ar', 'en'] as $locale) {
            $html = $this->actingAs($admin)->withSession(['locale' => $locale])
                ->get(route('admin.pos.index'))->assertOk()->getContent();
            $document = new \DOMDocument();
            $document->loadHTML('<meta charset="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new \DOMXPath($document);
            $this->assertSame(1, $xpath->query('//input[@id="posBarcodeInput" and @name="barcode" and @required and @aria-required="true"]')->length);
        }
    }
}
