<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payrolls', function (Blueprint $table) {
            $table->decimal('reimbursements', 15, 2)->default(0)->after('bonus');
        });

        Schema::table('payroll_details', function (Blueprint $table) {
            $table->string('tipe')->change();
        });
    }

    public function down(): void
    {
        DB::table('payroll_details')
            ->where('tipe', 'reimbursement')
            ->update(['tipe' => 'bonus']);

        Schema::table('payroll_details', function (Blueprint $table) {
            $table->enum('tipe', ['base', 'overtime', 'penalty', 'bonus'])->change();
        });

        Schema::table('payrolls', function (Blueprint $table) {
            $table->dropColumn('reimbursements');
        });
    }
};
