<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Members now use a single "Full Name" field (stored in first_name).
 * Merge existing first_name + last_name into first_name and clear last_name.
 * Original values are kept in member_name_backups so down() can restore them.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('member_name_backups')) {
            Schema::create('member_name_backups', function (Blueprint $table) {
                $table->unsignedBigInteger('member_id')->primary();
                $table->string('first_name');
                $table->string('last_name');
                $table->timestamp('created_at')->nullable();
            });
        }

        DB::transaction(function () {
            $now = now();

            DB::table('members')
                ->where('last_name', '<>', '')
                ->orderBy('id')
                ->select(['id', 'first_name', 'last_name'])
                ->chunkById(200, function ($rows) use ($now) {
                    foreach ($rows as $row) {
                        DB::table('member_name_backups')->updateOrInsert(
                            ['member_id' => $row->id],
                            ['first_name' => $row->first_name, 'last_name' => $row->last_name, 'created_at' => $now]
                        );

                        $first = trim((string) $row->first_name);
                        $last = trim((string) $row->last_name);

                        // Same rule as Member::full_name: skip last name when it repeats the first.
                        $full = ($last === '' || strcasecmp($first, $last) === 0)
                            ? $first
                            : trim("{$first} {$last}");

                        DB::table('members')->where('id', $row->id)->update([
                            'first_name' => preg_replace('/\s+/', ' ', $full),
                            'last_name' => '',
                        ]);
                    }
                });
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('member_name_backups')) {
            return;
        }

        DB::table('member_name_backups')->orderBy('member_id')->each(function ($row) {
            DB::table('members')->where('id', $row->member_id)->update([
                'first_name' => $row->first_name,
                'last_name' => $row->last_name,
            ]);
        });

        Schema::drop('member_name_backups');
    }
};
