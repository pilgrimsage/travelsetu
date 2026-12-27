<?php

use App\Support\Tenancy\MySqlTenancy;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        MySqlTenancy::install();
    }

    public function down(): void
    {
        MySqlTenancy::remove();
    }
};
