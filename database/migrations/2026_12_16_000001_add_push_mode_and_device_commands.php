<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Push-mode (ADMS) support for newer ZKTeco terminals such as SenseFace 2A.
 * - zkteco_devices.comm_mode: 'pull' (K50 over UDP 4370) or 'push' (device calls /iclock/*)
 * - zkteco_device_commands: queue of commands the device collects on /iclock/getrequest
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('zkteco_devices', 'comm_mode')) {
            Schema::table('zkteco_devices', function (Blueprint $table) {
                $table->string('comm_mode', 10)->default('pull')->after('port');
                $table->string('push_version', 20)->nullable()->after('comm_mode');
            });
        }

        if (! Schema::hasTable('zkteco_device_commands')) {
            Schema::create('zkteco_device_commands', function (Blueprint $table) {
                $table->id();
                $table->string('serial_number', 64)->index();
                $table->unsignedBigInteger('member_id')->nullable()->index();
                $table->string('kind', 30)->default('user');
                $table->text('command');
                $table->string('status', 10)->default('pending'); // pending, sent, done, failed
                $table->integer('return_code')->nullable();
                $table->unsignedTinyInteger('attempts')->default(0);
                $table->timestamp('sent_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();

                $table->index(['serial_number', 'status']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('zkteco_device_commands');

        if (Schema::hasColumn('zkteco_devices', 'comm_mode')) {
            Schema::table('zkteco_devices', function (Blueprint $table) {
                $table->dropColumn(['comm_mode', 'push_version']);
            });
        }
    }
};
