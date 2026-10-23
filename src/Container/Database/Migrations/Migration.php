<?php

declare(strict_types=1);

namespace River\Core\Database\Migrations;

abstract class Migration
{
    abstract public function up(): void;

    abstract public function down(): void;
}
