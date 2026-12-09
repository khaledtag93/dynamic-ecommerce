<?php

namespace Tests\Feature;

use Illuminate\Pagination\LengthAwarePaginator;
use Tests\TestCase;

class CatalogPaginationExperienceContractTest extends TestCase
{
    public function test_catalog_observed_copy_has_explicit_bilingual_values(): void
    {
        $ar = json_decode(file_get_contents(lang_path('ar.json')), true, 512, JSON_THROW_ON_ERROR);
        $en = json_decode(file_get_contents(lang_path('en.json')), true, 512, JSON_THROW_ON_ERROR);
        $keys = ['Exporting...',
            'Catalog workspace',
            'Use this page for fast catalog operations, then jump into create, categories, or bulk cleanup from the same workspace.',
            'Filtered',
            'Jump directly into the catalog queues your team works most often.',
            'Exit operational view',
            'Products needing content review',
            'Low and unavailable stock',
            'Currently visible products',
            'Current merchandising selection',
            'Filter workspace',
            'Search, narrow, and reset the catalog list without leaving the page.',
            'Livewire updates these results automatically as you work.',
            'All Categories',
            'Featured only',
            'Not featured',
            'Bulk selection',
            'Select rows on this page or across filtered results, then run safe bulk actions.',
            'filtered products',
            'Hide',
            'Mark as featured',
            'Remove from featured',
            'Variant Product',
            'Simple Product',
            'Products selected',
            'Bulk destructive action',
            'Delete selected products?',
            'This permanently removes the selected products and their managed product images.',
            'Review the count carefully. This action cannot be undone.',
            'Delete selected products',
            'Destructive action',
            'Delete product?',
            'This permanently removes the product and its managed product images.',
            'This action cannot be undone.',
            'Delete product',
            'The product selection changed. Please review and confirm the deletion again.',
            'The selected products changed. Please review and confirm the deletion again.',
            'Activate selected products?',
            'Selected products will become visible in the storefront. Products that still need content review will remain flagged for attention.',
            'Activate selected',
            'Hide selected products?',
            'Selected products will be hidden from the storefront without deleting their catalog records.',
            'Hide selected',
            'Showing :first to :last of :total results',
            'Pagination navigation',
            'Go to page :page',
            'Previous page',
            'Next page',
            'Next'];
        foreach ($keys as $key) {
            $this->assertNotEmpty($en[$key] ?? null, $key);
            $this->assertNotEmpty($ar[$key] ?? null, $key);
            $this->assertNotSame($en[$key], $ar[$key], $key);
        }
    }

    public function test_shared_bootstrap_paginator_retains_navigation_query_and_localized_summary(): void
    {
        foreach (['ar', 'en'] as $locale) {
            app()->setLocale($locale);
            $paginator = new LengthAwarePaginator(range(1, 12), 52880, 12, 2200, [
                'path' => '/admin/growth/operations',
                'pageName' => 'log_page',
            ]);
            $paginator->appends(['search' => 'sample'])->fragment('growth-trigger-log');
            $html = $paginator->links('pagination::bootstrap-5')->toHtml();
            $this->assertStringContainsString(__('Pagination navigation'), $html);
            $this->assertStringContainsString($locale === 'ar' ? 'من أصل' : 'of', $html);
            $this->assertStringContainsString('52880', $html);
            $this->assertStringContainsString('aria-current="page"', $html);
            $this->assertStringContainsString('log_page=2199#growth-trigger-log', $html);
            $this->assertStringContainsString('log_page=2201#growth-trigger-log', $html);
            $this->assertStringContainsString('search=sample', $html);
            $this->assertLessThan(25, substr_count($html, 'class="page-item'));
        }
    }
}
