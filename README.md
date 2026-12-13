# OtitBD

OtitBD ([otitbd.com](https://otitbd.com)) is a **non-profit digital memorial for Bangladesh**.
Families keep the photos, videos and stories of loved ones who have passed away,
on a calm page that lasts. Nobody profits: every taka of cost is shown in a public ledger.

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
