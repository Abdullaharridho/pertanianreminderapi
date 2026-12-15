
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sampel', function (Blueprint $table) {
            $table->id();

            // Relasi periode
            $table->foreignId('triwulanan_id')
                ->constrained('triwulanan')
                ->restrictOnDelete();

            // Relasi petugas
            $table->foreignId('petugas_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            // Relasi import
            $table->foreignId('import_batch_id')
                ->nullable()
                ->constrained('import_batches')
                ->nullOnDelete();

            // Data dari Excel
            $table->string('kode_identitas', 50);
            $table->string('nama_kkpengelola', 255)->nullable();
            $table->text('alamat')->nullable();
            $table->string('segsls', 20)->nullable();
            $table->string('bulan', 20)->nullable();
            $table->string('tanaman', 50)->nullable();
            $table->string('status_sampel', 20)->nullable();
            $table->string('nks', 30)->nullable();
            $table->string('status2', 30)->nullable();
            $table->string('mode', 30)->nullable();
            $table->string('ssegsls', 20)->nullable();
            $table->string('hasil_pencacahan', 50)->nullable();

            // Monitoring panen
            $table->date('perkiraan_panen')->nullable();

            $table->string('status_pencacahan', 30)
                ->default('belum_update_fasih');

            $table->dateTime('selesai_at')->nullable();

            $table->timestamps();

            // Satu kode identitas hanya boleh sekali
            // dalam periode triwulan yang sama.
            $table->unique(
                ['triwulanan_id', 'kode_identitas'],
                'sampel_triwulan_kode_unique'
            );

            $table->index('petugas_id');
            $table->index('perkiraan_panen');
            $table->index('status_pencacahan');
            $table->index(['triwulanan_id', 'petugas_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sampel');
    }
};
