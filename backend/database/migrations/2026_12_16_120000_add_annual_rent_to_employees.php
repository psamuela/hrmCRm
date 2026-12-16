<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Rent an employee pays in a year: 20% of it (at most ₦500,000) is taken off their taxable income. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', fn (Blueprint $t) => $t->decimal('annual_rent', 14, 2)->default(0)->after('basic_salary'));
    }

    public function down(): void
    {
        Schema::table('employees', fn (Blueprint $t) => $t->dropColumn('annual_rent'));
    }
};
