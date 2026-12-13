![OtitBD](branding/logo-wordmark.png)

A free, public, non-profit digital memorial for Bangladesh — a quiet place for families to keep the photos, videos, and stories of loved ones who have passed away.

---

## About

OtitBD (earlier called স্মৃতিঘর / Smritighor) is a non-profit project to give every family in Bangladesh a simple, dignified, and permanent online memorial page for the people they've lost.

Features:

• Bangla-first, with Bengali numerals, built for slow mobile connections
• Search by name, filtered by District, Upazila, Union, and Village
• No religious symbols of any faith — a serene, garden-like, non-denominational design
• A public cost ledger showing what each memorial costs to host, plus a Contribute option to fund pages beyond their currently funded year
• Mobile (390px) is the primary design target, with desktop (1440px) supported alongside it

## Why non-commercial

OtitBD exists to serve grieving families, not to generate profit, and no one's memory of a loved one should sit behind someone else's paywall. That is why this project is released under the PolyForm Noncommercial License 1.0.0 (see LICENSE): anyone may use, study, and contribute to the code for any non-commercial purpose, but it may not be copied and resold or monetized. See CONTRIBUTING.md if you would like to help build it.

## Status

• Brand and design language: in progress
• Home page: mockup
• Search results page: mockup
• Memorial page: mockup
• Backend and data model: in progress (Laravel app)

## Stack

- Laravel 13, PHP 8.4+, PostgreSQL 16
- Blade + Livewire 4, Tailwind CSS, Vite
- Redis for queues
- Cloudflare R2 for media (direct browser uploads), Cloudflare CDN
- Login by phone OTP

## Local setup

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan migrate
composer dev          # queue worker, logs and Vite
```

## Checks

```bash
php artisan test --compact     # uses the PostgreSQL database otitbd_test
vendor/bin/pint --dirty
vendor/bin/phpstan analyse
npm run build
```

## Read first

- [PRODUCT.md](PRODUCT.md): users, journeys, home page
- [DESIGN.md](DESIGN.md): the look
- [docs/decisions.md](docs/decisions.md): what is decided and what is still open

## License

PolyForm Noncommercial License 1.0.0 (see LICENSE) — free for any non-commercial use; commercial use requires separate permission from KarbarX Technologies.
