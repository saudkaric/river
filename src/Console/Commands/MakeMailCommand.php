<?php

declare(strict_types=1);

namespace River\Core\Console\Commands;

class MakeMailCommand extends GeneratorCommand
{
    protected string $name = 'make:mail';
    protected string $description = 'Create a new mailable (e.g. make:mail InvoiceMail)';

    protected function directory(): string     { return 'app/Mail'; }
    protected function rootNamespace(): string { return 'App\Mail'; }

    protected function stub(string $namespace, string $class): string
    {
        return str_replace(['{{namespace}}', '{{class}}'], [$namespace, $class], <<<'STUB'
        <?php

        declare(strict_types=1);

        namespace {{namespace}};

        use River\Core\Mail\Mailable;

        class {{class}} extends Mailable
        {
            public function build(): static
            {
                return $this->subject('Subject')
                    ->view('emails.example');
            }
        }

        STUB);
    }
}
