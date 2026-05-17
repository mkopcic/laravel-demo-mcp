# laravel-demo-mcp

MCP server za upravljanje korisnicima, ulogama i aktivnostima Laravel PostgreSQL demo projekta.

Spaja se direktno na PostgreSQL bazu Laravel aplikacije (`laravel-postgresql-demo`) i izlaže CRUD operacije, statistike i audit logove kao MCP alate (tools), resurse (resources) i promptove (prompts).

## Zahtjevi

- PHP 8.2+
- Composer
- PostgreSQL (ista baza kao `laravel-postgresql-demo`)
- Extensija `pdo_pgsql`

## Instalacija

```bash
cd C:\laragon\www\laravel-demo-mcp
composer install
```

## Konfiguracija

Kopiraj `.env.example` u `.env` i provjeri podatke za bazu:

```bash
cp .env.example .env
```

```dotenv
DB_HOST=127.0.0.1
DB_PORT=15432
DB_DATABASE=postgresql_test
DB_USERNAME=postgres
DB_PASSWORD=
```

## Pokretanje

```bash
php server.php
```

## Testiranje

```bash
vendor/bin/phpunit
```

## Test s MCP Inspectorom

```bash
npx @modelcontextprotocol/inspector php server.php
```

---

## Tools

| Naziv | Opis |
|-------|------|
| `get_users` | Paginirana lista korisnika s ulogama |
| `get_user` | Detalji jednog korisnika (ID) |
| `create_user` | Kreiraj novog korisnika s lozinkom i ulogom |
| `update_user` | Ažuriraj ime/email korisnika |
| `assign_role` | Dodijeli ulogu korisniku (sync) |
| `delete_user` | Obriši korisnika |
| `get_activities` | Lista activity log zapisa, po potrebi filtrirano po korisniku |
| `get_stats` | Statistike: korisnici po ulogama, aktivnosti, top korisnici |

## Resources

| URI | Opis |
|-----|------|
| `users://list` | Svi korisnici s ulogama |
| `users://{id}` | Jedan korisnik po ID-u |
| `roles://list` | Sve uloge s brojem korisnika |
| `activity://recent` | Zadnjih 100 activity log unosa |
| `config://app` | Konfiguracija aplikacije i live statistike |

## Prompts

| Naziv | Opis |
|-------|------|
| `user_report` | Generira prompt za korisnički izvještaj (format, period, grupiranje) |
| `audit_log` | Generira prompt za analizu audit loga (severity, limit) |

---

## Konfiguracija u Claude Desktopu

Dodaj u `claude_desktop_config.json` pored postojećeg `laravel-boost` servera:

```json
{
  "mcpServers": {
    "laravel-boost": {
      "command": "php",
      "args": ["C:\\laragon\\www\\laravel-postgresql-demo\\artisan", "boost:mcp"]
    },
    "laravel-demo-mcp": {
      "command": "php",
      "args": ["C:\\laragon\\www\\laravel-demo-mcp\\server.php"]
    }
  }
}
```

> **Napomena:** `laravel-boost` server pruža razvojne alate (database-query, tinker, list-routes...),
> a `laravel-demo-mcp` pruža poslovnu logiku (CRUD korisnika, uloge, audit).
