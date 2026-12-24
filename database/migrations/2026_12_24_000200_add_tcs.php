<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TCS, tax collected at source on trips abroad. The amount on an invoice and in
 * a payment keeps being all the money that changes hands. "tcs" says how much of
 * it is income tax for the government.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->text('pan')->nullable()->comment('Income tax number of the one who pays, encrypted. The TCS rate is higher without it');
        });

        Schema::table('trips', function (Blueprint $table) {
            $table->boolean('collects_tcs')->default(false)->comment('New invoices of this trip get TCS on top');
            $table->string('tcs_note', 200)->nullable()->comment('Why a trip abroad has no TCS');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->decimal('tcs', 14, 2)->default(0)->comment('The part of amount that is TCS');
            $table->decimal('tcs_percent', 5, 2)->default(0);
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->decimal('tcs', 14, 2)->default(0)->comment('The part of amount that is TCS, fixed when the money came in');
        });
    }

    public function down(): void
    {
        Schema::table('payments', fn (Blueprint $table) => $table->dropColumn('tcs'));
        Schema::table('invoices', fn (Blueprint $table) => $table->dropColumn(['tcs', 'tcs_percent']));
        Schema::table('trips', fn (Blueprint $table) => $table->dropColumn(['collects_tcs', 'tcs_note']));
        Schema::table('customers', fn (Blueprint $table) => $table->dropColumn('pan'));
    }
};
