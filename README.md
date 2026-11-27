# TopEquipos

A Laravel web application for managing equipment records and their operational lifecycle.

## Overview

TopEquipos centralizes equipment information and related records in a structured application. It is designed to make equipment data easier to maintain, locate, and audit over time.

## Features

- Manage equipment records, including relevant identification and descriptive data.
- Organize supporting catalogs such as brands, types, models, suppliers, contacts, locations, and sectors.
- Track equipment status, including activation and deactivation.
- Keep a history of changes and equipment-related events.
- Register invoices and their line items.
- Associate equipment purchases with supplier and invoice information.
- Search, filter, sort, and paginate equipment and history records.
- Support equipment images and warranty-related information.

## Technology

- PHP 8.2+
- Laravel 12
- MySQL-compatible database
- Blade
- JavaScript
- Vite
- Tailwind CSS

## Local setup

1. Clone the repository.
2. Install PHP dependencies:

   ```bash
   composer install
   ```

3. Create your local environment file:

   ```bash
   cp .env.example .env
   ```

4. Configure the database connection in `.env`.
5. Generate the application key:

   ```bash
   php artisan key:generate
   ```

6. Run database migrations:

   ```bash
   php artisan migrate
   ```

7. Install frontend dependencies and build the assets:

   ```bash
   npm install
   npm run build
   ```

8. Start the development server:

   ```bash
   php artisan serve
   ```

Open the local URL shown by Artisan in your browser.

## Development

For a local development environment with Vite:

```bash
composer run dev
```

Run the automated tests with:

```bash
php artisan test
```

## Configuration and security

Use your own local database and environment variables. Do not commit `.env` files, production credentials, customer information, or internal company data.

## Project status

This repository demonstrates a business-oriented Laravel application, including CRUD workflows, relational data management, history tracking, and invoice handling.
