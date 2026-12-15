
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifikasi', function (Blueprint $table) {
            $table->id();

            $table->foreignId('sampel_id')
                ->constrained('sampel')
                ->restrictOnDelete();

            $table->foreignId('user_id')
                ->constrained('users')
                ->restrictOnDelete();

            $table->string('jenis_notifikasi', 20);
            // h7, h3, h1, h0, selesai

            $table->text('pesan');

            $table->dateTime('jadwal_kirim');

            $table->dateTime('terkirim_at')->nullable();

            $table->string('status', 20)->default('pending');
            // pending, sent, failed, cancelled

            $table->text('response_gateway')->nullable();

            $table->timestamps();

            $table->index(['status', 'jadwal_kirim']);
            $table->index(['sampel_id', 'jenis_notifikasi']);
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifikasi');
    }
};
