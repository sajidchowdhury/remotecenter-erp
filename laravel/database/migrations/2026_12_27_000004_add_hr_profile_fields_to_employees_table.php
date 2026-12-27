<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Add the missing HR profile fields to the employees table (employee form).
 *
 * The admin/employees/create form now collects the full HR profile. Most of
 * the requested fields already exist since
 * 2026_07_30_000004_add_hr_columns_to_employees_table.php:
 *   - father_name, mother_name (family)
 *   - bank_account             (salary disbursement)
 *   - department               (present department)
 *   - joining_date             (baseline schema)
 *
 * This migration adds the three fields that had NO column yet:
 *   - joining_department  varchar(100)  — the department the employee joined
 *                                         into (historical record, kept even
 *                                         after transfers)
 *   - referrer            varchar(100)  — who referred / recommended the
 *                                         employee (free-form name)
 *   - id_card_path        varchar(255)  — NID / ID card attachment path on
 *                                         the `local` (PRIVATE) disk.
 *
 * The ID card is sensitive PII: unlike employee photos (public disk) it is
 * stored on the private disk and streamed only through the role-gated
 * admin.employees.id-card.view route (admin/manager/hr), following the same
 * policy as damage-evidence attachments.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            if (!Schema::hasColumn('employees', 'joining_department')) {
                $table->string('joining_department', 100)->nullable()->after('department');
            }
            if (!Schema::hasColumn('employees', 'referrer')) {
                $table->string('referrer', 100)->nullable()->after('bank_account');
            }
            if (!Schema::hasColumn('employees', 'id_card_path')) {
                $table->string('id_card_path', 255)->nullable()->after('photo');
            }
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            foreach (['joining_department', 'referrer', 'id_card_path'] as $col) {
                if (Schema::hasColumn('employees', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
