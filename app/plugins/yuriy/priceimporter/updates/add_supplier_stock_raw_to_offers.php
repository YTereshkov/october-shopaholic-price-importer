<?php namespace Yuriy\PriceImporter\Updates;

use Schema;
use October\Rain\Database\Schema\Blueprint;
use October\Rain\Database\Updates\Migration;

class AddSupplierStockRawToOffers extends Migration
{
    private const TABLE = 'lovata_shopaholic_offers';

    public function up()
    {
        if (!Schema::hasColumn(self::TABLE, 'supplier_stock_raw')) {
            Schema::table(self::TABLE, static function (Blueprint $table) {
                $table->string('supplier_stock_raw')->nullable();
            });
        }
    }

    public function down()
    {
        if (Schema::hasColumn(self::TABLE, 'supplier_stock_raw')) {
            Schema::table(self::TABLE, static function (Blueprint $table) {
                $table->dropColumn('supplier_stock_raw');
            });
        }
    }
}
