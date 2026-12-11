<?php

declare(strict_types=1);

namespace River\Core\Http;

use River\Core\Exceptions\HttpException;

abstract class FormRequest extends Request
{
    private array $validated = [];

    /** @return array<string, string|array> */
    abstract public function rules(): array;

    /** Prilagođene poruke, npr. ['email.unique' => 'Email je zauzet.'] */
    public function messages(): array
    {
        return [];
    }

    /** Ko smije poslati ovaj request. false => 403. */
    public function authorize(): bool
    {
        return true;
    }

    public static function createFrom(Request $request): static
    {
        $new = new static(
            $request->method(),
            $request->uri(),
            $request->query(),
            $request->body(),
            $request->headers(),
            $request->server(),
            $request->allFiles(),
        );

        $new->setRouteParams($request->routeParams());

        return $new;
    }

    public function resolveAndValidate(): static
    {
        if (!$this->authorize()) {
            throw new HttpException(403, 'Forbidden');
        }

        $this->validated = $this->validate($this->rules(), $this->messages());

        return $this;
    }

    /** Samo polja koja imaju pravila u rules(). */
    public function validated(): array
    {
        return $this->validated;
    }
}
