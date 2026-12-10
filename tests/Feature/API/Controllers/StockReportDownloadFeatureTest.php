<?php

declare(strict_types=1);

namespace Tests\Feature\API\Controllers;

use App\Models\Part;
use App\Models\PartCategory;
use Tests\Base\FeatureTestCase;

final class StockReportDownloadFeatureTest extends FeatureTestCase
{
    public function test_admin_can_download_low_stock_csv(): void
    {
        $admin = $this->createAdmin();
        $part = Part::factory()->lowStock()->create([
            'sku' => 'LOW-001',
            'name' => 'Low stock test part',
        ]);

        $response = $this->withHeader('X-Auth-Token', $admin->api_token)
            ->actingAs($admin)
            ->get('/api/stock/reports/low-stock.csv');

        $response->assertOk();
        $response->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $content = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
        $this->assertStringContainsString($part->sku, $content);
    }

    public function test_low_stock_csv_writes_the_category_name_not_the_column_label(): void
    {
        $admin = $this->createAdmin();
        $category = PartCategory::factory()->create(['name' => 'Fastenings']);
        Part::factory()->lowStock()->create([
            'sku' => 'CAT-001',
            'part_category_id' => $category->id,
        ]);

        $content = $this->withHeader('X-Auth-Token', $admin->api_token)
            ->actingAs($admin)
            ->get('/api/stock/reports/low-stock.csv')
            ->streamedContent();

        // SQLite turns a nonexistent identifier into a text literal, so a wrong
        // `select(['category_id'])` does not crash here — it writes the literal
        // word "category_id" into the category column. On MySQL/PostgreSQL it is a 500.
        $this->assertStringContainsString('Fastenings', $content);
        $this->assertStringNotContainsString('category_id', $content);
    }

    public function test_admin_can_download_inventory_csv(): void
    {
        $admin = $this->createAdmin();
        $part = Part::factory()->create([
            'sku' => 'INV-001',
            'name' => 'Inventory test part',
        ]);

        $response = $this->withHeader('X-Auth-Token', $admin->api_token)
            ->actingAs($admin)
            ->get('/api/stock/reports/inventory.csv');

        $response->assertOk();
        $response->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $content = $response->streamedContent();
        $this->assertStringContainsString($part->sku, $content);
    }
}
