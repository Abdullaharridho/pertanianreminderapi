
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('riwayat_perkiraan_panen', function (Blueprint $table) {
            $table->id();

            $table->foreignId('sampel_id')
                ->constrained('sampel')
                ->restrictOnDelete();

            $table->date('tanggal_sebelumnya')->nullable();
            $table->date('tanggal_baru');

            $table->foreignId('diubah_oleh')
                ->constrained('users')
                ->restrictOnDelete();

            $table->text('alasan_perubahan')->nullable();

            $table->timestamps();

            $table->index(['sampel_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('riwayat_perkiraan_panen');
    }
};
