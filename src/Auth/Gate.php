<?php

declare(strict_types=1);

namespace River\Core\Auth;

use Closure;
use InvalidArgumentException;
use ReflectionFunction;
use ReflectionMethod;
use River\Core\Container\Container;

/**
 * Autorizacija: "smije li ovaj korisnik ovo uraditi (nad ovim modelom)?"
 *
 *   gate()->define('admin', fn($user) => $user->role === 'admin');
 *   gate()->policy(Note::class, NotePolicy::class);        // ili samo App\Policies\NotePolicy za App\Models\Note
 *
 *   can('update', $note);            // bool, za prijavljenog korisnika
 *   authorize('update', $note);      // baca AuthorizationException (403)
 *   can('create', Note::class);      // metoda create($user) u NotePolicy
 *
 * Gost je uvijek odbijen, osim ako prvi parametar provjere prima null (?User $user).
 */
class Gate
{
    /** @var array<string, Closure> */
    private array $abilities = [];

    /** @var array<class-string, class-string> */
    private array $policies = [];

    /** @var Closure[] */
    private array $before = [];

    private ?object $userOverride = null;
    private bool $hasUserOverride = false;

    /** @param ?Closure $userResolver vraća prijavljenog korisnika (ili null) */
    public function __construct(private Container $container, private ?Closure $userResolver = null) {}

    public function define(string $ability, callable $callback): static
    {
        $this->abilities[$ability] = Closure::fromCallable($callback);

        return $this;
    }

    public function policy(string $model, string $policy): static
    {
        $this->policies[$model] = $policy;

        return $this;
    }

    /** Provjera koja se izvršava prva: vrati true/false da odlučiš, ili null da se nastavi. fn($user, $ability, ...$args) */
    public function before(callable $callback): static
    {
        $this->before[] = Closure::fromCallable($callback);

        return $this;
    }

    /** Ista pravila za nekog drugog korisnika (npr. u testovima ili u jobu). null = gost. */
    public function forUser(?object $user): static
    {
        $clone = clone $this;
        $clone->userOverride = $user;
        $clone->hasUserOverride = true;

        return $clone;
    }

    public function user(): ?object
    {
        if ($this->hasUserOverride) {
            return $this->userOverride;
        }

        return $this->userResolver !== null ? ($this->userResolver)() : null;
    }

    public function has(string $ability): bool
    {
        return isset($this->abilities[$ability]);
    }

    public function check(string $ability, mixed ...$arguments): bool
    {
        $user = $this->user();

        foreach ($this->before as $before) {
            $decided = $before($user, $ability, ...$arguments);

            if ($decided !== null) {
                return (bool) $decided;
            }
        }

        $callback = $this->resolve($ability, $arguments, $user);

        if ($callback === null) {
            return false;   // nepoznata sposobnost = zabranjeno
        }

        if ($user === null && !$this->acceptsGuest($callback[0])) {
            return false;
        }

        return (bool) ($callback[0])($user, ...$callback[1]);
    }

    public function allows(string $ability, mixed ...$arguments): bool
    {
        return $this->check($ability, ...$arguments);
    }

    public function denies(string $ability, mixed ...$arguments): bool
    {
        return !$this->check($ability, ...$arguments);
    }

    /** Sve sposobnosti moraju proći. */
    public function all(array $abilities, mixed ...$arguments): bool
    {
        foreach ($abilities as $ability) {
            if (!$this->check($ability, ...$arguments)) {
                return false;
            }
        }

        return true;
    }

    /** Barem jedna sposobnost mora proći. */
    public function any(array $abilities, mixed ...$arguments): bool
    {
        foreach ($abilities as $ability) {
            if ($this->check($ability, ...$arguments)) {
                return true;
            }
        }

        return false;
    }

    /** @throws AuthorizationException */
    public function authorize(string $ability, mixed ...$arguments): void
    {
        if (!$this->check($ability, ...$arguments)) {
            throw new AuthorizationException();
        }
    }

    /**
     * @return array{0: Closure, 1: array}|null  [funkcija koja prima ($user, ...$args), preostali argumenti]
     */
    private function resolve(string $ability, array $arguments, ?object $user): ?array
    {
        if (isset($this->abilities[$ability])) {
            return [$this->abilities[$ability], $arguments];
        }

        $subject = $arguments[0] ?? null;
        $class = is_object($subject) ? $subject::class : (is_string($subject) && class_exists($subject) ? $subject : null);

        if ($class === null) {
            return null;
        }

        $policyClass = $this->policyFor($class);

        if ($policyClass === null) {
            return null;
        }

        $policy = $this->container->make($policyClass);

        // before() u policyju: true/false odlučuje, null nastavlja
        if (method_exists($policy, 'before')) {
            $decided = $policy->before($user, $ability, ...$arguments);

            if ($decided !== null) {
                return [fn() => (bool) $decided, []];
            }
        }

        $method = lcfirst(str_replace(' ', '', ucwords(str_replace(['-', '_'], ' ', $ability))));

        if (!method_exists($policy, $method) || !(new ReflectionMethod($policy, $method))->isPublic()) {
            return null;
        }

        // gate()->check('create', Note::class): klasa nije argument metode
        $rest = is_object($subject) ? $arguments : array_slice($arguments, 1);

        return [Closure::fromCallable([$policy, $method]), $rest];
    }

    private function policyFor(string $class): ?string
    {
        if (isset($this->policies[$class])) {
            return $this->policies[$class];
        }

        foreach (class_parents($class) ?: [] as $parent) {
            if (isset($this->policies[$parent])) {
                return $this->policies[$parent];
            }
        }

        // App\Models\Note => App\Policies\NotePolicy
        $guesses = [];

        if (str_contains($class, '\\Models\\')) {
            $guesses[] = str_replace('\\Models\\', '\\Policies\\', $class) . 'Policy';
        }

        $guesses[] = $class . 'Policy';

        foreach ($guesses as $guess) {
            if (class_exists($guess)) {
                return $guess;
            }
        }

        return null;
    }

    private function acceptsGuest(Closure $callback): bool
    {
        $parameter = (new ReflectionFunction($callback))->getParameters()[0] ?? null;

        if ($parameter === null) {
            return false;
        }

        return $parameter->getType()?->allowsNull() ?? false;
    }
}
