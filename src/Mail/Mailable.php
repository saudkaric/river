<?php

declare(strict_types=1);

namespace River\Core\Mail;

abstract class Mailable
{
    public ?string $subjectText = null;
    public ?string $viewName = null;
    public array $viewData = [];
    public ?array $sender = null;

    /** Ovdje pozovi subject() i view(). */
    abstract public function build(): static;

    protected function subject(string $subject): static
    {
        $this->subjectText = $subject;

        return $this;
    }

    protected function view(string $view, array $data = []): static
    {
        $this->viewName = $view;
        $this->viewData = $data;

        return $this;
    }

    protected function from(string $address, ?string $name = null): static
    {
        $this->sender = [$address, $name];

        return $this;
    }
}
