# SeoMatch SDK for PHP

[![CI](https://github.com/Kemavo/seomatch-sdk-php/actions/workflows/ci.yml/badge.svg)](https://github.com/Kemavo/seomatch-sdk-php/actions/workflows/ci.yml)
[![Licencja: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

SeoMatch SDK for PHP pozwala własnej stronie w PHP przyjmować artykuły, które publikuje na niej
[SeoMatch](https://seomatch.net). SeoMatch wywołuje endpoint na Twojej stronie, a SDK sprawdza klucz API, waliduje
każde wywołanie i przekazuje je Twojemu kodowi jako typowane, niezmienne zdarzenie. To Ty decydujesz, gdzie i jak
artykuły są zapisywane i wyświetlane.

[Specyfikacja protokołu (EN)](docs/API.md) | [Zmiany](CHANGELOG.md) | [Bezpieczeństwo](SECURITY.md) | [English](README.md)

## Przegląd

- **Jeden endpoint** na wszystkie wywołania SeoMatch: czyste PHP (gotowy folder), Laravel, Symfony albo dowolny
  framework PSR-15.
- **Typowane zdarzenia**: `ArticleCreated`, `TitleChanged`, `ArticlePublished`, `StatusChanged`, `ImageAdded` i inne.
  Implementujesz po jednej metodzie dla każdego zdarzenia, które Cię interesuje.
- **Bezpieczne domyślnie**: porównanie klucza API w stałym czasie, limity rozmiaru, obrazki sprawdzane po zawartości,
  żadnych szczegółów w odpowiedziach z błędem.
- **Bez zależności**: PHP 8.1 lub nowszy. Działa bez Composera i bez `mbstring`, więc także na hostingu współdzielonym.

SDK niczego nie zapisuje. Artykuły zapisuje Twój handler: we własnej bazie danych, plikach albo CMS-ie.

## Pierwsze kroki

### Wymagania

- PHP 8.1 lub nowszy.
- HTTPS na stronie: SeoMatch wywołuje tylko adresy `https://`, a klucz API idzie w każdym żądaniu.
- Konto SeoMatch z dostępem do integracji „Własna strona (PHP / API)”.

### Instalacja

Pakietu nie ma jeszcze w Packagist. Zainstaluj go z GitHuba przez Composera:

```bash
composer config repositories.seomatch-sdk vcs https://github.com/Kemavo/seomatch-sdk-php
composer require kemavo/seomatch-sdk:dev-main
```

Bez Composera pobierz repozytorium (**Code > Download ZIP**), rozpakuj je poza katalogiem publicznym i dołącz
`require '/sciezka/do/seomatch-sdk-php/autoload.php';`.

### Klucz API

Klucz to GUID wspólny dla SeoMatch i Twojej strony. Wygeneruj go:

```bash
php vendor/bin/seomatch key
```

Nie trzymaj go w repozytorium kodu, tylko np. w zmiennej środowiskowej `SEOMATCH_API_KEY`.

## Szybki start

Najszybciej uruchomisz zwykłą stronę w PHP z gotowym folderem [examples/drop-in](examples/drop-in):

1. Skopiuj folder na stronę jako `/seomatch` (na Apache zostaw `.htaccess`; na nginx użyj
   [examples/nginx.conf](examples/nginx.conf)).
2. Ustaw dla PHP zmienną `SEOMATCH_API_KEY` (Apache `SetEnv`, nginx `fastcgi_param` albo panel hostingu).
3. Uzupełnij miejsca TODO w `SeoMatchArticleHandler.php`: tam zapisujesz dane do swojej bazy.
4. Sprawdź: `https://twoja-strona.pl/seomatch/api` odpowiada `{"status":"ok"}`.

W kodzie cały endpoint wygląda tak:

```php
<?php

use Kemavo\SeoMatch\Server;
use Kemavo\SeoMatch\ServerOptions;

require __DIR__ . '/vendor/autoload.php';

$server = new Server(
    new ServerOptions(apiKey: getenv('SEOMATCH_API_KEY') ?: ''),
    new MyArticleHandler(),
);
$server->run();
```

## Handler

Rozszerz `ArticleEventHandler` i nadpisz potrzebne zdarzenia. Wymagana jest tylko metoda `onArticleCreated()`;
pozostałe zdarzenia klasa bazowa przyjmuje i pomija.

```php
<?php

use Kemavo\SeoMatch\ArticleEventHandler;
use Kemavo\SeoMatch\ArticleReference;
use Kemavo\SeoMatch\Events\ArticleCreated;
use Kemavo\SeoMatch\Events\ArticlePublished;
use Kemavo\SeoMatch\Events\DraftContentChanged;
use Kemavo\SeoMatch\Events\StatusChanged;
use Kemavo\SeoMatch\Events\TitleChanged;
use Kemavo\SeoMatch\Exceptions\ArticleNotFoundException;

final class MyArticleHandler extends ArticleEventHandler
{
    public function __construct(private readonly PDO $db)
    {
    }

    public function onArticleCreated(ArticleCreated $event): ArticleReference
    {
        $this->db->exec("INSERT INTO articles (status) VALUES ('Draft')");
        $id = (int) $this->db->lastInsertId();

        // SeoMatch zapamiętuje oba: id wraca w każdym kolejnym wywołaniu, a adres to link do artykułu.
        return new ArticleReference($id, 'https://twoja-strona.pl/blog/' . $id);
    }

    public function onTitleChanged(TitleChanged $event): void
    {
        $this->update($event->articleId, 'title', $event->title);
    }

    public function onDraftContentChanged(DraftContentChanged $event): void
    {
        $this->update($event->articleId, 'draft', $event->html);
    }

    public function onArticlePublished(ArticlePublished $event): void
    {
        if ($event->usesStoredDraft()) {
            // Starsze wersje SeoMatch publikują bez treści: opublikuj zapisany szkic.
            $this->mustExist($event->articleId);
            $this->db->prepare('UPDATE articles SET content = draft WHERE id = ? AND draft IS NOT NULL')
                ->execute([$event->articleId]);

            return;
        }

        $this->update($event->articleId, 'content', $event->html);
    }

    public function onStatusChanged(StatusChanged $event): void
    {
        $this->update($event->articleId, 'status', $event->status->value);
    }

    private function update(string $id, string $column, ?string $value): void
    {
        $this->mustExist($id);
        $this->db->prepare("UPDATE articles SET {$column} = ? WHERE id = ?")->execute([$value, $id]);
    }

    private function mustExist(string $id): void
    {
        $exists = $this->db->prepare('SELECT 1 FROM articles WHERE id = ?');
        $exists->execute([$id]);
        if ($exists->fetchColumn() === false) {
            throw new ArticleNotFoundException($id); // SeoMatch dostanie 404
        }
    }
}
```

Zasady dla handlera:

- **Idempotentność**: SeoMatch może wysłać to samo zdarzenie ponownie. Ustawiaj wartości, nie dopisuj ich.
- **Dowolna kolejność**: po `ArticleCreated` zdarzenia mogą przyjść w dowolnej kolejności. Artykuł powinien pojawić się
  na stronie, gdy ma status `Show` i opublikowaną treść, niezależnie od tego, co przyjdzie później.
- **Brak artykułu**: dla nieznanego id rzuć `ArticleNotFoundException`. Każdy inny wyjątek kończy się odpowiedzią 500,
  trafia do logu, a SeoMatch oznacza wywołanie jako nieudane.
- **Szybkość**: SeoMatch czeka na odpowiedź do 60 sekund. Wolniejszą pracę przenieś do kolejki.

Jeśli wolisz zaimplementować wszystkie metody sam, użyj interfejsu `ArticleEventHandlerInterface`.

## Ustawienia w panelu SeoMatch

1. W SeoMatch otwórz **Integracje** i wybierz platformę **Własna strona (PHP / API)**.
2. **Adres endpointu**: adres Twojego endpointu, np. `https://twoja-strona.pl/seomatch`. Tylko `https://`, bez `?`
   i `#`. `/api` na końcu nie jest potrzebne, ale nie przeszkadza.
3. **Klucz API**: ten sam GUID co w `ServerOptions` (wielkość liter nie ma znaczenia).
4. Zapisz. SeoMatch od razu sprawdzi połączenie (`GET .../api` z kluczem). Komunikat, że strona odrzuciła klucz API,
   oznacza odpowiedź 401 albo 403.

SeoMatch zapisuje przy artykule wynik każdego wywołania: kod HTTP i początek odpowiedzi, np.
`{"error":"payload_too_large",...}`.

## Zdarzenia

Każde zdarzenie to niezmienny obiekt z przestrzeni nazw `Kemavo\SeoMatch\Events`. Wszystkie oprócz `ArticleCreated`
mają `articleId`, czyli id zwrócone przez `onArticleCreated()`.

| Metoda handlera | Zdarzenie i właściwości | Kiedy |
|---|---|---|
| `onArticleCreated` | `ArticleCreated`: `organizationId`, `projectId`, `userId` (GUID-y albo `null`) | SeoMatch tworzy artykuł. Zwróć `ArticleReference` (id i pełny adres URL). |
| `onTitleChanged` | `TitleChanged`: `?string $title` | Zmiana tytułu; `null` oznacza usunięcie. |
| `onDescriptionChanged` | `DescriptionChanged`: `?string $description` | Zmiana opisu (meta description). |
| `onCultureChanged` | `CultureChanged`: `?string $culture` | Zmiana języka, np. `pl-pl`. |
| `onPermissionChanged` | `PermissionChanged`: `?string $permission` | Zmiana tego, kto może czytać artykuł. |
| `onDraftContentChanged` | `DraftContentChanged`: `?string $html`, `?string $userId` | Nowy szkic treści. Opublikowany artykuł się nie zmienia. |
| `onArticlePublished` | `ArticlePublished`: `?string $html`, `usesStoredDraft()` | Publikacja treści. HTML `null` (starsze wersje SeoMatch): opublikuj zapisany szkic, a bez szkicu zostaw obecną treść. |
| `onStatusChanged` | `StatusChanged`: `ArticleStatus $status` | `Show` pokazuje artykuł na liście; `Unpublish` zostawia tylko dostęp z linku; `Hide`, `Verification`, `Draft`, `Archives` ukrywają go. |
| `onFlagsChanged` | `FlagsChanged`: `list<string> $flags`, `has()` | Pełny zestaw flag, np. `Ai`. |
| `onPublishedDateChanged` | `PublishedDateChanged`: `?DateTimeImmutable $date` | Data publikacji (UTC); `null` oznacza usunięcie. |
| `onExpiresDateChanged` | `ExpiresDateChanged`: `?DateTimeImmutable $date` | Data, po której artykuł nie powinien być pokazywany. |
| `onImageAdded` | `ImageAdded`: `name`, `ImageType $type`, `bytes`, `mimeType`, `extension`, `width`, `height`, `fileName()` | Obrazek. `Header` to obrazek główny. Bajty to sprawdzony PNG, JPEG, GIF, WebP albo AVIF; ta sama nazwa (`name`) zastępuje obrazek. |

Dokładne żądania stojące za każdym zdarzeniem opisuje [docs/API.md](docs/API.md).

## Konfiguracja

`ServerOptions` przyjmuje argumenty nazwane albo tablicę przez `ServerOptions::fromArray()` (klucze snake_case)
lub bezpośrednio w `new Server([...], $handler)`.

| Opcja | Klucz w tablicy | Domyślnie | Opis |
|---|---|---|---|
| `apiKey` | `api_key` | wymagane | Klucz API (GUID). Lista pozwala przyjmować kilka kluczy podczas ich wymiany. |
| `basePath` | `base_path` | `null` | Ścieżka endpointu, np. `/seomatch`. `null` znajduje `/api` na końcu dowolnej ścieżki. |
| `maxBodyBytes` | `max_body_bytes` | 16 MiB | Największe żądanie JSON. |
| `maxImageBytes` | `max_image_bytes` | 10 MiB | Największy obrazek. |
| `assumeTimezone` | `assume_timezone` | `UTC` | Strefa czasowa dat wysłanych bez przesunięcia. |
| `logger` | `logger` | `null` | Logger PSR-3 albo `callable(string $level, string $message, array $context)`. Nigdy nie dostaje klucza ani treści żądań. |
| `debug` | `debug` | `false` | Dodaje treść wyjątku do odpowiedzi 500. Nigdy na produkcji. |

## Frameworki

`Server::run()` obsługuje bieżące żądanie PHP. We frameworku zbuduj `Kemavo\SeoMatch\Http\Request` z żądania
frameworka, wywołaj `$server->handle($request)` i zwróć `Response` (`status`, `headers`, `body`):

- **Laravel**: [examples/laravel](examples/laravel): handler z query builderem i dyskiem `public`, service provider,
  kontroler i trasa bez CSRF.
- **Symfony**: [examples/symfony](examples/symfony): handler z Doctrine DBAL, konfiguracja usług i kontroler.
- **PSR-15** (Slim, Mezzio i inne): `Kemavo\SeoMatch\Bridge\Psr15\SeoMatchRequestHandler`. Wymaga
  `psr/http-server-handler` i fabryki PSR-17, np. `nyholm/psr7`; samo SDK ich nie wymaga.

Skieruj każdą metodę HTTP pod `/seomatch/{cokolwiek}` do endpointu. SeoMatch uwierzytelnia się nagłówkiem
`X-Api-Key`, więc wyłącz dla tych tras ochronę CSRF i logowanie sesją.

## Rozwiązywanie problemów

- **SeoMatch pisze, że strona odrzuciła klucz API (HTTP 401 albo 403).** Przy 401 klucz w panelu i w `ServerOptions`
  się różni. Porównaj `curl https://twoja-strona.pl/seomatch/api` (`{"status":"ok"}`) z
  `curl -H "X-Api-Key: TWOJ-KLUCZ" https://twoja-strona.pl/seomatch/api` (powinno zwrócić `seomatch-sdk-php`). SDK
  nigdy nie odpowiada 403: taki kod pochodzi od zapory lub WAF (np. ModSecurity, Cloudflare albo filtra botów
  reagującego na `User-Agent: SeoMatch/1.0`). Przepuść żądania do folderu endpointu.
- **Adres zwraca 404 albo stronę główną.** Żądania nie docierają do endpointu. Na Apache sprawdź, czy `.htaccess` jest
  w folderze i czy działa `mod_rewrite` (`AllowOverride FileInfo`); na nginx dodaj blok z `examples/nginx.conf`.
  W CMS-ie folder musi istnieć na dysku, żeby jego `.htaccess` miał pierwszeństwo.
- **413 albo obrazki się nie wysyłają.** Żądanie przekracza limit: podnieś `post_max_size` w PHP,
  `client_max_body_size` na nginx albo `LimitRequestBody` na Apache, a w razie potrzeby `maxBodyBytes` /
  `maxImageBytes`.
- **500 `server_misconfigured`** (folder drop-in): nie znaleziono SDK albo klucza. Przyczyna jest w logu błędów PHP;
  klucz nigdy tam nie trafia.
- **500 `internal_error`**: Twój handler rzucił wyjątek. Ustaw `logger`, żeby go zobaczyć, albo na czas pracy włącz
  `debug`.

## Bezpieczeństwo

- Klucz jest porównywany w stałym czasie i nigdy nie trafia do logów. Bez klucza endpoint odpowiada tylko
  `{"status":"ok"}` na `/api` i 401 na każdą trasę artykułów; Twój handler nie jest wtedy wywoływany.
- Rozmiar żądań jest ograniczony. Obrazki są rozpoznawane po zawartości (PNG, JPEG, GIF, WebP, AVIF; SVG jest
  odrzucane), a ich nazwy to GUID-y, więc nazwy plików ze zdarzenia są bezpieczne.
- Treść HTML pochodzi z Twojego konta SeoMatch i trafia do Ciebie bez zmian. Jeśli Twoja strona tego wymaga, oczyść ją
  przed wyświetleniem.
- Podatności zgłaszaj prywatnie: zob. [SECURITY.md](SECURITY.md).

## Rozwój

```bash
composer update
vendor/bin/phpunit
vendor/bin/phpstan analyse
bash tests/e2e/run.sh     # wbudowany serwer PHP i curl, bez Composera
```

CI uruchamia PHPUnit i PHPStan (poziom 9) na PHP 8.1–8.4 oraz test end-to-end, który odtwarza dokładne wywołania
SeoMatch bez Composera i bez `mbstring`.

## Licencja

[MIT](LICENSE). Copyright (c) 2026 Kemavo.
