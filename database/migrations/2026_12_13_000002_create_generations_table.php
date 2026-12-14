<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('generations', function (Blueprint $table): void {
            $table->uuid('id');
            $table->primary('id');
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->uuid('retried_from_id')->nullable();
            $table->string('provider_id', 128)->nullable()->unique();
            $table->string('request_idempotency_key', 64)->unique();
            $table->string('status', 32)->index();
            $table->text('prompt');
            $table->unsignedInteger('prompt_char_count');
            $table->string('size', 16);
            $table->string('quality', 16);
            $table->json('reference_images');
            $table->bigInteger('estimated_provider_cost_nanodollars');
            $table->bigInteger('estimated_billed_cost_nanodollars');
            $table->bigInteger('max_provider_cost_nanodollars');
            $table->bigInteger('held_cost_nanodollars');
            $table->bigInteger('provider_cost_nanodollars')->nullable();
            $table->bigInteger('billed_cost_nanodollars')->nullable();
            $table->json('rates_snapshot')->nullable();
            $table->json('usage_snapshot')->nullable();
            $table->text('image_url')->nullable();
            $table->timestamp('image_url_expires_at')->nullable();
            $table->string('error_code', 64)->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable()->index();
            $table->timestamp('settled_at')->nullable();
            $table->timestamps();

            $table->foreign('retried_from_id')->references('id')->on('generations')->nullOnDelete();
            $table->index(['user_id', 'created_at']);
            $table->index(['status', 'updated_at']);
            $table->index(['status', 'completed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('generations');
    }
};
