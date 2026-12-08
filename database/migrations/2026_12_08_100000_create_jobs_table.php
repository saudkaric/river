<?php

declare(strict_types=1);

use River\Core\Database\Migrations\Migration;
use River\Core\Database\Schema\Blueprint;
use River\Core\Database\Schema\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jobs', function (Blueprint $table) {
            $table->id();
            $table->string('queue');
            $table->longText('payload');
            $table->integer('attempts')->default(0);
            $table->bigInteger('reserved_at')->nullable();
            $table->bigInteger('available_at');
            $table->bigInteger('created_at');
            $table->index(['queue', 'reserved_at', 'available_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('jobs');
    }
};
