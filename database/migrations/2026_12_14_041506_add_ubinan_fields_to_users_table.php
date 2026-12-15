
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 100)->unique();
            $table->string('no_hp', 20)->nullable();
            $table->string('role', 20)->default('petugas')->index();
            $table->boolean('is_active')->default(true);
            $table->boolean('must_change_password')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['username']);
            $table->dropIndex(['role']);

            $table->dropColumn([
                'username',
                'no_hp',
                'role',
                'is_active',
                'must_change_password',
            ]);
        });
    }
};
