<?php

declare(strict_types=1);

use River\Core\Database\Migrations\Migration;
use River\Core\Database\Schema\Blueprint;
use River\Core\Database\Schema\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('posts', function (Blueprint $table) {
            $table->id();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('posts');
    }
};
