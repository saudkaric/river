<?php

declare(strict_types=1);

namespace River\Core\Queue;

/** Umjesto cijelog modela u payload ide samo klasa i id; worker ga učita svježeg iz baze. */
final class ModelIdentifier
{
    public function __construct(
        public readonly string $class,
        public readonly int|string $id,
    ) {}
}
