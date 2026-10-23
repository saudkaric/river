<?php

declare(strict_types=1);

use River\Core\Database\DB;
use River\Core\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('alter table users add column password varchar(255) null');
    }

    public function down(): void
    {
        DB::statement('alter table users drop column password');
    }
};
