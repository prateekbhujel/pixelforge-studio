<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credit_ledger_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('generation_id')->nullable()->constrained('generations')->nullOnDelete();
            $table->string('type', 48);
            $table->bigInteger('amount_nanodollars');
            $table->bigInteger('balance_after_nanodollars');
            $table->string('idempotency_key', 128)->unique();
            $table->string('description', 255);
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['user_id', 'created_at']);
            $table->index('generation_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_ledger_entries');
    }
};
