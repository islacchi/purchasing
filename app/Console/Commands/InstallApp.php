<?php

namespace App\Console\Commands;

use Database\Seeders\AdminUserSeeder;
use Database\Seeders\RichSampleDataSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use PDO;
use PDOException;
use Throwable;

class InstallApp extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:install
                            {--force : Run without confirmation prompts}
                            {--demo : Also seed the rich sample data}
                            {--no-seed : Skip the default roles and accounts}
                            {--no-create-database : Fail instead of creating a missing database}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Prepare this device to run the app: check requirements, configure .env, create the database, migrate and seed';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->components->info('Purchasing installer');

        if (! $this->checkRequirements()) {
            return self::FAILURE;
        }

        $this->prepareEnvironment();
        $this->prepareStorage();

        if (! $this->prepareDatabase()) {
            return self::FAILURE;
        }

        if (! $this->runMigrations()) {
            return self::FAILURE;
        }

        if (! $this->option('no-seed')) {
            $this->seedDatabase();
        }

        if (app()->configurationIsCached()) {
            $this->call('config:clear');
        }

        $this->newLine();
        $this->components->info('Ready. Start it with: php artisan serve');
        $this->line('  Open:     http://127.0.0.1:8000');

        if (! $this->option('no-seed')) {
            $this->line('  Accounts: admin / admin · user1 / user1 · user2 / user2');
            $this->components->warn('Change the default passwords after the first login.');
        }

        return self::SUCCESS;
    }

    /**
     * Check the PHP version, extensions and the driver for the configured DB.
     */
    private function checkRequirements(): bool
    {
        $this->components->info('Checking requirements');

        $ok = true;

        if (version_compare(PHP_VERSION, '8.2.0', '<')) {
            $this->components->error('PHP 8.2 or newer is required (found '.PHP_VERSION.').');
            $ok = false;
        } else {
            $this->components->twoColumnDetail('PHP '.PHP_VERSION, '<fg=green>OK</>');
        }

        $extensions = ['openssl', 'mbstring', 'zip', 'pdo', 'fileinfo', 'dom', 'xml'];
        $connection = (string) config('database.default');
        $driver = (string) config("database.connections.{$connection}.driver", 'mysql');
        $extensions[] = match ($driver) {
            'sqlite' => 'pdo_sqlite',
            'pgsql' => 'pdo_pgsql',
            'sqlsrv' => 'pdo_sqlsrv',
            default => 'pdo_mysql',
        };

        foreach ($extensions as $extension) {
            if (extension_loaded($extension)) {
                $this->components->twoColumnDetail('ext-'.$extension, '<fg=green>OK</>');
            } else {
                $this->components->error('Missing PHP extension: '.$extension);
                $ok = false;
            }
        }

        return $ok;
    }

    /**
     * Create .env from the example and generate the application key.
     */
    private function prepareEnvironment(): void
    {
        $this->components->info('Preparing environment');

        $env = base_path('.env');

        if (! file_exists($env)) {
            copy(base_path('.env.example'), $env);
            $this->components->twoColumnDetail('.env', 'created from .env.example');
        } else {
            $this->components->twoColumnDetail('.env', 'present');
        }

        if (trim((string) config('app.key')) === '') {
            $this->call('key:generate', ['--force' => true]);
            $this->components->twoColumnDetail('APP_KEY', 'generated');
        } else {
            $this->components->twoColumnDetail('APP_KEY', 'present');
        }
    }

    /**
     * Make sure the writable runtime directories exist.
     */
    private function prepareStorage(): void
    {
        $this->components->info('Preparing storage');

        $directories = [
            'storage/framework/cache/data',
            'storage/framework/sessions',
            'storage/framework/views',
            'storage/logs',
            'storage/app/private',
            'storage/app/private/backups',
            'storage/app/private/quotations',
            'bootstrap/cache',
        ];

        foreach ($directories as $directory) {
            $path = base_path($directory);

            if (! is_dir($path)) {
                mkdir($path, 0755, true);
            }

            if (is_writable($path)) {
                $this->components->twoColumnDetail($directory, '<fg=green>writable</>');
            } else {
                $this->components->warn($directory.' is not writable - fix its permissions.');
            }
        }
    }

    /**
     * Connect to the database server and create the database if needed.
     */
    private function prepareDatabase(): bool
    {
        $this->components->info('Preparing database');

        $connection = (string) config('database.default');
        $config = (array) config("database.connections.{$connection}");
        $driver = (string) ($config['driver'] ?? 'mysql');

        if ($driver === 'sqlite') {
            $database = (string) ($config['database'] ?? ':memory:');

            if ($database !== '' && $database !== ':memory:') {
                $path = str_starts_with($database, DIRECTORY_SEPARATOR) || preg_match('/^[A-Za-z]:[\\\\\\/]/', $database)
                    ? $database
                    : base_path($database);

                if (! is_dir(dirname($path))) {
                    mkdir(dirname($path), 0755, true);
                }

                if (! file_exists($path)) {
                    touch($path);
                    $this->components->twoColumnDetail($database, 'created');
                }
            }
        } elseif ($driver === 'mysql') {
            if (! $this->prepareMysqlDatabase($config)) {
                return false;
            }
        }

        try {
            // No DB::purge() here: on an in-memory SQLite connection it would
            // drop the database. The connection has not been opened yet at
            // this point, so it will pick up the configured database name.
            DB::connection($connection)->getPdo();
            $this->components->twoColumnDetail('Connection', '<fg=green>OK</> ('.$driver.')');
        } catch (Throwable $exception) {
            $this->components->error('Could not connect to the database: '.$exception->getMessage());
            $this->line('  Check DB_CONNECTION / DB_HOST / DB_PORT / DB_DATABASE / DB_USERNAME / DB_PASSWORD in .env.');

            return false;
        }

        return true;
    }

    /**
     * Verify (and optionally create) the MySQL database named in .env.
     *
     * @param  array<string, mixed>  $config
     */
    private function prepareMysqlDatabase(array $config): bool
    {
        $host = (string) ($config['host'] ?? '127.0.0.1');
        $port = (string) ($config['port'] ?? '3306');
        $database = (string) ($config['database'] ?? '');
        $username = (string) ($config['username'] ?? 'root');
        $password = (string) ($config['password'] ?? '');
        $socket = $config['unix_socket'] ?? null;

        $dsn = $socket
            ? 'mysql:unix_socket='.$socket
            : 'mysql:host='.$host.';port='.$port;

        try {
            $pdo = new PDO($dsn, $username, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        } catch (PDOException $exception) {
            $this->components->error('Cannot reach the MySQL/MariaDB server: '.$exception->getMessage());
            $this->line('  Is the database service running? Are the DB_* values in .env correct?');

            return false;
        }

        if ($database === '') {
            $this->components->error('DB_DATABASE is empty in .env.');

            return false;
        }

        $exists = $pdo->prepare('SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = ?');
        $exists->execute([$database]);

        if ($exists->fetchColumn() !== false) {
            $this->components->twoColumnDetail('Database '.$database, 'present');

            return true;
        }

        if ($this->option('no-create-database')) {
            $this->components->error('Database "'.$database.'" does not exist (--no-create-database given).');

            return false;
        }

        if (! preg_match('/^[A-Za-z0-9_]+$/', $database)) {
            $this->components->error('Database name "'.$database.'" contains unsupported characters; create it manually.');

            return false;
        }

        if (! $this->option('force') && ! $this->confirm('Database "'.$database.'" does not exist. Create it?', true)) {
            return false;
        }

        $pdo->exec('CREATE DATABASE IF NOT EXISTS `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $this->components->twoColumnDetail('Database '.$database, 'created');

        return true;
    }

    /**
     * Run every pending migration.
     */
    private function runMigrations(): bool
    {
        $this->components->info('Running migrations');

        try {
            $exit = $this->call('migrate', ['--force' => true]);
        } catch (Throwable $exception) {
            $this->components->error('Migration failed: '.$exception->getMessage());

            return false;
        }

        return $exit === self::SUCCESS;
    }

    /**
     * Seed roles, the default accounts, and optionally the demo data.
     */
    private function seedDatabase(): void
    {
        $this->components->info('Seeding');

        $this->call('db:seed', ['--class' => AdminUserSeeder::class, '--force' => true]);

        if ($this->option('demo')) {
            $this->call('db:seed', ['--class' => RichSampleDataSeeder::class, '--force' => true]);
        }
    }
}
