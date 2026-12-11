# River

Mali PHP framework po uzoru na Laravel i Slim. Namespace `River\Core\` je u `src/`, aplikacija (`App\`) u `app/`.

Zahtjevi: PHP 8.3+, MySQL (SQLite radi za većinu stvari), Composer.

## Pokretanje (Lerd)

```
cp .env.example .env
composer install
php craft migrate
php craft db:seed
```

Sajt je na `https://river.test`. MySQL, Mailpit i Redis dolaze iz Lerda (`lerd service start mysql` ako je zaspao).

## Šta ima

| | |
|---|---|
| Routing | `routes/web.php`, `routes/api.php`; grupe, `resource`, imenovane rute, route parametri, model binding |
| Middleware | CSRF, throttle (`ThrottleRequests::with(10, 1)`), CORS, auth (sesija i API token) |
| Validacija | `$request->validate([...])`, `Request` klase (`make:request`) |
| Baza | QueryBuilder, Model (`hasMany`, `belongsTo`, `belongsToMany`, eager loading, `withCount`), soft deletes, `Schema::create/table`, migracije, seederi |
| Eventi | `event(new X)`, listeneri (klasa, closure, wildcard), model eventi i observeri |
| Queue | `Job`, `dispatch()`, `database` driver, `queue:work`, retry/backoff, failed jobs, listeneri u redu (`ShouldQueue`) |
| Mail | SMTP, `Mailable` (`make:mail`) |
| Ostalo | sesije, file cache, logger, Blade-lite view-ovi, `tinker` |

## Craft komande

```
php craft list
```

Najčešće: `migrate`, `migrate:rollback`, `migrate:fresh`, `migrate:status`, `db:seed`, `route:list`, `cache:clear`, `tinker`,
`make:controller|model|migration|middleware|request|mail|provider|seeder|job`,
`queue:work|failed|retry|forget|flush|clear|restart`, `config:cache|clear`, `optimize`, `optimize:clear`.

## Queue

```php
class SendInvoice extends Job
{
    public int $tries = 5;
    public array $backoff = [10, 60, 300];      // sekundi između pokušaja

    public function __construct(private Invoice $invoice) {}   // modeli se u redu čuvaju kao id
    public function handle(Mailer $mailer): void { /* ... */ } // zavisnosti se ubacuju
}

SendInvoice::dispatch($invoice);
dispatch((new SendInvoice($invoice))->onQueue('mail')->delay(60));
```

`QUEUE_CONNECTION=sync` izvršava odmah (default), `database` upisuje u tabelu `jobs`. Worker: `php craft queue:work --queue=high,default`.
Listener koji implementira `ShouldQueue` ide u red umjesto da se izvrši u requestu.

## Testovi

```
vendor/bin/phpunit
```

Testovi koriste bazu čije ime završava na `_test` (`river_test`) i odbijaju da rade nad drugom. Pomoćnici u `tests/TestCase.php`:
`get/post/put/delete`, `loginAs`, `actingAs`, `fakeMail()`, `fakeEvents()`, `fakeQueue()`.

## Scheduler

Zakazani poslovi se definišu u `routes/console.php`:

    $schedule->command('tasks:remind')->dailyAt('08:00')->timezone('Europe/Sarajevo')->withoutOverlapping();
    $schedule->call(fn() => cleanup())->hourly();
    $schedule->job(App\Jobs\SendDigest::class)->mondays()->at('07:00');

Na serveru je dovoljan jedan cron red: `* * * * * php /putanja/craft schedule:run`.
Frekvencije: `everyMinute/FiveMinutes/...`, `hourly`, `hourlyAt`, `daily`, `dailyAt`, `twiceDaily`, `weekly`, `weeklyOn`, `monthly`, `monthlyOn`, `cron('...')`;
dani: `weekdays`, `weekends`, `mondays`...`sundays`, `days(1, 3)`; uslovi: `when`, `skip`, `environments`, `timezone`.
`php craft schedule:list` pokaže raspored i sljedeće pokretanje, a `schedule:run --at="2026-12-11 08:00"` simulira vrijeme.

## Fajlovi i upload

```php
// forma: enctype="multipart/form-data"
$data = $request->validate([
    'avatar' => 'required|image|max:2048',          // KB; image = jpg/png/gif/webp (SVG ne)
    'docs'   => 'array|max:5',
    'docs.*' => 'file|mimes:pdf,txt|max:5120',      // mimes se provjerava po SADRŽAJU, ne po imenu
]);

$path = $request->file('avatar')->store('avatars', 'public');   // "avatars/<random>.png"
```

- Diskovi su u `config/filesystems.php`: `local` (`storage/app`, privatno) i `public` (`storage/app/public`, URL `/storage`). Za javni disk jednom pokreni `php craft storage:link`.
- `Storage::put/get/exists/delete`, `Storage::disk('public')->url($path)`; putanje ne mogu izaći iz diska (`..` baca izuzetak).
- `UploadedFile` nikad ne vjeruje klijentu: tip i ekstenzija dolaze iz sadržaja, ime je slučajno (`hashName()`), originalno ime je samo za prikaz (`clientName()`).
- Privatne fajlove vrati kroz kontroler koji provjeri vlasnika: `Response::file($disk->path($p), $name, $mime, inline: false)` (šalje `nosniff`; cijeli fajl ide u memoriju, pa je za fajlove do nekoliko MB).
- Zahtjev veći od `post_max_size` daje 413. `upload_max_filesize` / `post_max_size` u PHP-u i `client_max_body_size` u nginxu moraju biti veći od tvog limita.
- Testovi: `Storage::fake('public')` (privremeni folder, čisti se sam) i `Upload::image('a.png')`, `Upload::pdf()`, `Upload::text()` iz `River\Core\Testing\Upload`; `$this->post('/x', ['avatar' => Upload::image()])` šalje pravi multipart.

## Autorizacija (Gate i policies)

```php
gate()->define('admin', fn($user) => $user->role === 'admin');
gate()->before(fn($user, $ability) => $user?->role === 'admin' ? true : null);   // admin sve smije

// App\Policies\NotePolicy se pronalazi sam za App\Models\Note (ili config/auth.php: 'policies' => [Note::class => NotePolicy::class])
class NotePolicy { public function update(User $user, Note $note): bool { return $user->id === $note->user_id; } }

authorize('update', $note);          // 403 ako ne smije (u kontroleru)
can('create', Note::class);          // bool; metoda create($user), klasa nije argument
$user->can('update', $note);         // trait River\Core\Auth\Authorizable na User modelu
```

```
@can('update', $note) <a href="...">Edit</a> @endcan
@cannot('delete', $note) ... @endcannot
```

Gost je odbijen osim ako prvi parametar prima null (`?User $user`). Nepoznata sposobnost ili nepostojeća metoda u policyju = zabranjeno. Metoda `before($user, $ability)` u policyju može odlučiti sve (true/false) ili vratiti null.

## Factories

```php
// database/factories/NoteFactory.php  (php craft make:factory NoteFactory)
class NoteFactory extends Factory
{
    public function definition(): array
    {
        return ['user_id' => UserFactory::new(), 'title' => $this->fake()->sentence(3), 'body' => $this->fake()->paragraph()];
    }
}

// model: use HasFactory;
Note::factory()->create();                                  // sa novim korisnikom
Note::factory()->for($user)->count(5)->create();            // niz od 5 za postojećeg korisnika
Note::factory()->make();                                    // bez baze
Note::factory()->state(['pinned' => true])->create(['title' => 'Fiksno']);
Task::factory()->sequence(['priority' => 'low'], ['priority' => 'high'])->count(4)->create();
```

Factory zaobilazi `$fillable`. `fake()` ima `name/email/sentence/paragraph/words/numberBetween/boolean/randomElement/date/slug/uuid`. Nakon dodavanja `Database\Factories\` u composer.json pokreni `composer dump-autoload`.

## Za aplikacije na frameworku

- Test helperi (`TestCase`, `FakeMailer`, `FakeQueue`, `FakeDispatcher`, `TestResponse`) su u `src/Testing`. Aplikacija ima tanak `tests/TestCase.php` koji nasljeđuje `River\Core\Testing\TestCase` (po potrebi preklopi `$host` i `$userModel`).
- Komande aplikacije se registruju u `config/app.php`: `'commands' => [App\Console\Commands\MojaKomanda::class]`.
- Primjer aplikacije: [`../notes`](../notes) (Notes & Tasks), koja učitava `../river/src` kroz `composer.json`.

## Produkcija

**1. Okruženje (`.env`)**

```
APP_ENV=production
APP_DEBUG=false
APP_URL=https://tvoj-domen.com        # https => secure session cookie
DB_*, MAIL_*
QUEUE_CONNECTION=database
TRUSTED_PROXIES=...                   # vidi ispod
```

**2. Iza proxyja / load balancera.** Bez `TRUSTED_PROXIES` aplikacija vidi IP proxyja, pa svi klijenti dijele isti rate limit.
Navedi IP adrese ili CIDR raspone proxyja, odvojene zarezom (`10.0.0.0/8,172.16.0.0/12`). Tada se `X-Forwarded-For` i `X-Forwarded-Proto`
uvažavaju samo kad zahtjev stvarno dolazi sa tog proxyja, a klijent je prva adresa zdesna koja nije vaš proxy.
`*` koristi samo ako je aplikacija dostupna isključivo preko proxyja, jer inače svako može slati lažni header.

**3. Deploy**

```
composer install --no-dev --optimize-autoloader
php craft migrate
php craft optimize          # kešira config (i env() vrijednosti u njemu)
php craft queue:restart     # workeri izlaze nakon trenutnog joba, supervisor ih diže s novim kodom
```

Nakon izmjene `.env` ili `config/` ponovo pokreni `php craft optimize` (ili `php craft optimize:clear` za razvoj).

**4. Web server.** Document root je `public/`, sve što nije fajl ide na `public/index.php`:

```nginx
location / { try_files $uri /index.php?$query_string; }
location ~ \.php$ { fastcgi_pass unix:/run/php/php-fpm.sock; include fastcgi_params; fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name; }
```

`storage/` mora biti upisiv za korisnika PHP-FPM-a. Sesije i cache su na disku (`storage/`), pa za više servera treba dijeljeni disk.

**5. Queue worker pod supervisorom**

```ini
[program:river-worker]
command=php /var/www/river/craft queue:work --sleep=3 --max-time=3600
autostart=true
autorestart=true
numprocs=2
process_name=%(program_name)s_%(process_num)02d
stopwaitsecs=3600
user=www-data
```

`retry_after` u `config/queue.php` (90 s) mora biti veći od najdužeg joba, inače ga drugi worker uzme dok prvi još radi.
Neuspjeli jobovi: `queue:failed`, `queue:retry all`.
