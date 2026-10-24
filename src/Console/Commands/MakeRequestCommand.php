<?php

declare(strict_types=1);

namespace River\Core\Console\Commands;

class MakeRequestCommand extends GeneratorCommand
{
    protected string $name = 'make:request';
    protected string $description = 'Create a new form request (e.g. make:request StorePostRequest)';

    protected function directory(): string     { return 'app/Requests'; }
    protected function rootNamespace(): string { return 'App\Requests'; }

    protected function stub(string $namespace, string $class): string
    {
        return str_replace(['{{namespace}}', '{{class}}'], [$namespace, $class], <<<'STUB'
        <?php

        declare(strict_types=1);

        namespace {{namespace}};

        use River\Core\Http\FormRequest;

        class {{class}} extends FormRequest
        {
            public function authorize(): bool
            {
                return true;
            }

            public function rules(): array
            {
                return [
                    //
                ];
            }
        }

        STUB);
    }
}
