<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        /*
        |--------------------------------------------------------------------------
        | Part Categories
        |--------------------------------------------------------------------------
        */

        Schema::connection('inventory')->create('part_categories', function (Blueprint $table) {
            $table->id();

            $table->string('name', 100)
                ->unique();

            $table->boolean('active')
                ->default(true);

            $table->timestamps();

            $table->softDeletes();

            $table->index([
                'active',
                'deleted_at',
            ]);
        });

        /*
        |--------------------------------------------------------------------------
        | VAT Rates
        |--------------------------------------------------------------------------
        */

        Schema::connection('inventory')->create('tax_rates', function (Blueprint $table) {
            $table->id();

            $table->string('name', 100);

            $table->decimal('percent', 5, 2);

            $table->boolean('is_default')
                ->default(false);

            $table->boolean('active')
                ->default(true);

            $table->timestamps();

            $table->softDeletes();

            $table->index([
                'active',
                'deleted_at',
            ]);
        });

        /*
        |--------------------------------------------------------------------------
        | Parts
        |--------------------------------------------------------------------------
        */

        Schema::connection('inventory')->create('parts', function (Blueprint $table) {
            $table->id();

            /*
            |--------------------------------------------------------------------------
            | Relationships
            |--------------------------------------------------------------------------
            */

            $table->foreignId('part_category_id')
                ->nullable()
                ->constrained('part_categories')
                ->nullOnDelete();

            $table->foreignId('tax_rate_id')
                ->nullable()
                ->constrained('tax_rates')
                ->nullOnDelete();

            /*
            |--------------------------------------------------------------------------
            | Identification
            |--------------------------------------------------------------------------
            */

            $table->string('sku', 100)
                ->unique();

            $table->string('name', 150);

            $table->text('description')
                ->nullable();

            $table->string('brand', 100)
                ->nullable();

            $table->string('manufacturer_ref', 100)
                ->nullable();

            $table->enum('unit_of_measure', [
                'unit',
                'meter',
                'liter',
                'kg',
                'pair',
                'set',
                'roll',
                'other',
            ])->default('unit');

            /*
            |--------------------------------------------------------------------------
            | Prices
            |--------------------------------------------------------------------------
            */

            $table->decimal('cost_price', 10, 2);

            $table->decimal('sale_price', 10, 2)
                ->nullable();

            /*
            |--------------------------------------------------------------------------
            | Stock Control
            |--------------------------------------------------------------------------
            */

            $table->integer('current_stock')
                ->default(0);

            $table->integer('min_stock')
                ->default(0);

            $table->integer('max_stock')
                ->nullable();

            $table->string('location', 150)
                ->nullable();

            /*
            |--------------------------------------------------------------------------
            | Management
            |--------------------------------------------------------------------------
            */

            $table->string('photo', 255)
                ->nullable();

            $table->boolean('active')
                ->default(true);

            $table->text('technical_notes')
                ->nullable();

            $table->timestamps();

            $table->softDeletes();

            /*
            |--------------------------------------------------------------------------
            | Indexes
            |--------------------------------------------------------------------------
            */

            $table->index('current_stock');

            $table->index([
                'active',
                'deleted_at',
            ]);

            $table->index([
                'part_category_id',
                'active',
            ]);
        });

        /*
        |--------------------------------------------------------------------------
        | Suppliers
        |--------------------------------------------------------------------------
        */

        Schema::connection('inventory')->create('suppliers', function (Blueprint $table) {
            $table->id();

            $table->string('name', 150);

            $table->string('nif', 30)
                ->nullable()
                ->unique();

            $table->string('contact', 100)
                ->nullable();

            $table->string('email', 150)
                ->nullable();

            $table->text('address')
                ->nullable();

            $table->integer('avg_lead_time_days')
                ->nullable();

            $table->timestamps();

            $table->softDeletes();

            $table->index([
                'name',
                'deleted_at',
            ]);
        });

        /*
        |--------------------------------------------------------------------------
        | Supplier ↔ Part Pivot
        |--------------------------------------------------------------------------
        */

        Schema::connection('inventory')->create('part_supplier', function (Blueprint $table) {
            $table->id();

            $table->foreignId('part_id')
                ->constrained('parts')
                ->cascadeOnDelete();

            $table->foreignId('supplier_id')
                ->constrained('suppliers')
                ->cascadeOnDelete();

            $table->decimal('price', 10, 2)
                ->nullable();

            $table->string('supplier_ref', 100)
                ->nullable();

            $table->integer('lead_time_days')
                ->nullable();

            $table->timestamps();

            $table->unique([
                'part_id',
                'supplier_id',
            ]);
        });
    }

    public function down(): void
    {
        Schema::connection('inventory')->dropIfExists('part_supplier');
        Schema::connection('inventory')->dropIfExists('suppliers');
        Schema::connection('inventory')->dropIfExists('parts');
        Schema::connection('inventory')->dropIfExists('tax_rates');
        Schema::connection('inventory')->dropIfExists('part_categories');
    }
};
