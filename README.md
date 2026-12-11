# River

Početna aplikacija (skeleton) za [River framework](../framework): aplikacija (`App\`) je u `app/`, a framework (`River\Core\`) dolazi kao composer paket `river/framework`.

Zahtjevi: PHP 8.3+, MySQL (SQLite radi za većinu stvari), Composer.


## Pokretanje (Lerd)

```
cp .env.example .env
composer install          # river/framework se uzima iz ../framework (path repozitorij u composer.json)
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

Dokumentacija po temama: [`../framework/docs`](../framework/docs) (queue, scheduler, fajlovi, autorizacija, factories, testovi).

## Craft komande

```
php craft list
```

Najčešće: `migrate`, `migrate:rollback`, `migrate:fresh`, `migrate:status`, `db:seed`, `route:list`, `cache:clear`, `tinker`,
`make:controller|model|migration|middleware|request|mail|provider|seeder|job|factory`,
`queue:work|failed|retry|forget|flush|clear|restart`, `config:cache|clear`, `optimize`, `optimize:clear`.

## Nova aplikacija na frameworku

- Test helperi su u frameworku (`River\Core\Testing`). Aplikacija ima tanak `tests/TestCase.php` koji nasljeđuje `River\Core\Testing\TestCase` (po potrebi preklopi `$host` i `$userModel`).
- Komande aplikacije se registruju u `config/app.php`: `'commands' => [App\Console\Commands\MojaKomanda::class]`.
- Primjer aplikacije: [`../notes`](../notes) (Notes & Tasks). Kao i ovaj skeleton, uzima framework iz `../framework` kroz `repositories` u `composer.json`; kad framework dobije verziju (tag) na GitHubu, zamijeni path repozitorij sa `vcs` i `"river/framework": "^1.0"`.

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
