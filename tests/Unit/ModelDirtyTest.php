<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tests\Support\PlainModel;

class ModelDirtyTest extends TestCase
{
    public function testNewModelWithAttributesIsDirty(): void
    {
        $model = new PlainModel(['name' => 'A']);

        $this->assertTrue($model->isDirty());
        $this->assertTrue($model->isDirty('name'));
        $this->assertFalse($model->isClean());
    }

    public function testCleanAfterLoadingFromRow(): void
    {
        $model = (new PlainModel())->newFromRow(['id' => 1, 'name' => 'A']);

        $this->assertFalse($model->isDirty());
        $this->assertTrue($model->isClean());
        $this->assertTrue($model->isClean('name'));
    }

    public function testChangingAnAttributeMakesOnlyThatKeyDirty(): void
    {
        $model = (new PlainModel())->newFromRow(['id' => 1, 'name' => 'A', 'email' => 'a@x']);
        $model->name = 'B';

        $this->assertTrue($model->isDirty());
        $this->assertTrue($model->isDirty('name'));
        $this->assertTrue($model->isDirty(['email', 'name']), 'bar jedno od polja');
        $this->assertFalse($model->isDirty('email'));
        $this->assertTrue($model->isClean('email'));
    }

    public function testSettingTheSameValueKeepsItClean(): void
    {
        $model = (new PlainModel())->newFromRow(['id' => 1, 'name' => 'A']);
        $model->name = 'A';

        $this->assertFalse($model->isDirty('name'));
    }
}
