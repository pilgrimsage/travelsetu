<?php

use App\Support\Tenancy\MySqlTenancy;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            MySqlTenancy::install();
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            MySqlTenancy::remove();
        }
    }
};
