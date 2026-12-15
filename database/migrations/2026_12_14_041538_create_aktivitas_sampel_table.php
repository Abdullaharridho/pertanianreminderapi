
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aktivitas_sampel', function (Blueprint $table) {
            $table->id();

            $table->foreignId('sampel_id')
                ->constrained('sampel')
                ->restrictOnDelete();

            $table->foreignId('user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->string('aktivitas', 100);

            $table->text('keterangan')->nullable();

            $table->timestamps();

            $table->index(['sampel_id', 'created_at']);
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aktivitas_sampel');
    }
};
