<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('shops', 'photos')) {
            Schema::table('shops', function (Blueprint $table) {
                $table->text('photos')->nullable();
            });
        }

        if (!Schema::hasTable('stored_files')) {
            Schema::create('stored_files', function (Blueprint $table) {
                $table->id();
                $table->string('path')->unique();
                $table->string('mime', 100);
                $table->binary('data');
                $table->timestamps();
            });
            // Laravel's binary() is a 64 KB BLOB on MySQL; photos need more.
            if (DB::getDriverName() === 'mysql') {
                DB::statement('ALTER TABLE stored_files MODIFY data LONGBLOB NOT NULL');
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('stored_files');
        if (Schema::hasColumn('shops', 'photos')) {
            Schema::table('shops', function (Blueprint $table) {
                $table->dropColumn('photos');
            });
        }
    }
};
