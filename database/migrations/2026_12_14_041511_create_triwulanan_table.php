
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('triwulanan', function (Blueprint $table) {
            $table->id();

            $table->string('nama_triwulan', 20);
            $table->year('tahun');

            $table->text('keterangan')->nullable();

            $table->string('status', 20)->default('aktif');

            $table->timestamps();

            $table->unique(
                ['nama_triwulan', 'tahun'],
                'triwulanan_periode_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('triwulanan');
    }
};
