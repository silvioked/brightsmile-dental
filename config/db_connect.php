<?php
declare(strict_types=1);

namespace App\Config;

use PDO;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * Secure Singleton Database Connection using PDO.
 * Supports both Local XAMPP (MySQL) and Supabase / Vercel (PostgreSQL),
 * with automatic idempotent multi-branch schema migration.
 */
final class Database
{
    private static ?PDO $instance = null;

    // Local XAMPP Defaults (Used automatically when running on localhost)
    private const DB_HOST    = '127.0.0.1';
    private const DB_PORT    = '3306';
    private const DB_NAME    = 'dental_clinic_db';
    private const DB_USER    = 'root';
    private const DB_PASS    = '';
    private const DB_CHARSET = 'utf8mb4';

    private function __construct() {}
    private function __clone() {}

    /**
     * Read environment variable reliably across CLI, Apache, and Vercel PHP-FPM ($_ENV / $_SERVER / getenv).
     */
    private static function env(string $key, string $default = ''): string
    {
        if (isset($_ENV[$key]) && $_ENV[$key] !== '') {
            return (string) $_ENV[$key];
        }
        if (isset($_SERVER[$key]) && $_SERVER[$key] !== '') {
            return (string) $_SERVER[$key];
        }
        $val = getenv($key);
        return ($val !== false && $val !== '') ? (string) $val : $default;
    }

    /**
     * Parse a PostgreSQL URI safely even when the password contains special characters.
     */
    private static function parsePostgresUri(string $uri): ?array
    {
        $uri = trim($uri);
        $cleaned = preg_replace('#^(postgres(?:ql)?://)#i', '', $uri);
        if ($cleaned === null || $cleaned === $uri) {
            return null;
        }

        $atPos = strrpos($cleaned, '@');
        if ($atPos === false) {
            return null;
        }

        $credentials = substr($cleaned, 0, $atPos);
        $hostAndPath = substr($cleaned, $atPos + 1);

        $colonPos = strpos($credentials, ':');
        if ($colonPos !== false) {
            $user = rawurldecode(substr($credentials, 0, $colonPos));
            $pass = rawurldecode(substr($credentials, $colonPos + 1));
            if (str_starts_with($pass, '[') && str_ends_with($pass, ']')) {
                $pass = substr($pass, 1, -1);
            }
        } else {
            $user = rawurldecode($credentials);
            $pass = '';
        }

        $qPos = strpos($hostAndPath, '?');
        if ($qPos !== false) {
            $hostAndPath = substr($hostAndPath, 0, $qPos);
        }

        $slashPos = strpos($hostAndPath, '/');
        if ($slashPos !== false) {
            $hostPort = substr($hostAndPath, 0, $slashPos);
            $dbname   = substr($hostAndPath, $slashPos + 1) ?: 'postgres';
        } else {
            $hostPort = $hostAndPath;
            $dbname   = 'postgres';
        }

        $portPos = strrpos($hostPort, ':');
        if ($portPos !== false) {
            $host = substr($hostPort, 0, $portPos);
            $port = substr($hostPort, $portPos + 1) ?: '5432';
        } else {
            $host = $hostPort;
            $port = '5432';
        }

        return [
            'host' => $host,
            'port' => $port,
            'user' => $user,
            'pass' => $pass,
            'name' => $dbname,
        ];
    }

    public static function getConnection(): PDO
    {
        if (self::$instance === null) {
            $databaseUrl = self::env('DATABASE_URL')
                ?: self::env('POSTGRES_URL')
                ?: self::env('SUPABASE_DB_URL');

            $driver = self::env('DB_DRIVER');
            $host   = self::env('DB_HOST') ?: self::env('POSTGRES_HOST', self::DB_HOST);
            $port   = self::env('DB_PORT');
            $name   = self::env('DB_NAME') ?: self::env('POSTGRES_DATABASE', self::DB_NAME);
            $user   = self::env('DB_USER') ?: self::env('POSTGRES_USER', self::DB_USER);
            $pass   = self::env('DB_PASS') !== ''
                ? self::env('DB_PASS')
                : self::env('POSTGRES_PASSWORD', self::DB_PASS);

            if ($databaseUrl !== '') {
                $parsed = self::parsePostgresUri($databaseUrl);
                if ($parsed !== null) {
                    $driver = 'pgsql';
                    $host   = $parsed['host'];
                    $port   = $parsed['port'];
                    $user   = $parsed['user'];
                    $pass   = $parsed['pass'];
                    $name   = $parsed['name'];
                }
            } elseif ($driver === '' && (str_contains($host, 'supabase.co') || str_contains($host, 'supabase.com'))) {
                $driver = 'pgsql';
            } elseif ($driver === '') {
                $driver = 'mysql';
            }

            if ($driver === 'pgsql') {
                $port = $port !== '' ? $port : '5432';
                $dsn  = sprintf('pgsql:host=%s;port=%s;dbname=%s;sslmode=require', $host, $port, $name);
            } else {
                $port = $port !== '' ? $port : self::DB_PORT;
                $dsn  = sprintf(
                    'mysql:host=%s;port=%s;dbname=%s;charset=%s',
                    $host,
                    $port,
                    $name,
                    self::DB_CHARSET
                );
            }

            $options = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => ($driver === 'pgsql'),
                PDO::ATTR_STRINGIFY_FETCHES  => false,
            ];

            try {
                self::$instance = new PDO($dsn, $user, $pass, $options);
                self::ensureMultiBranchSchema(self::$instance, $driver);
            } catch (PDOException $e) {
                // Automatic Supabase Pooler Cluster Fallback (aws-0 <-> aws-1) if tenant not found on aws-0
                if ($driver === 'pgsql' && str_contains($host, 'aws-0-') && str_contains($e->getMessage(), 'not found')) {
                    try {
                        $altHost = str_replace('aws-0-', 'aws-1-', $host);
                        $altDsn  = sprintf('pgsql:host=%s;port=%s;dbname=%s;sslmode=require', $altHost, $port, $name);
                        self::$instance = new PDO($altDsn, $user, $pass, $options);
                        self::ensureMultiBranchSchema(self::$instance, $driver);
                        return self::$instance;
                    } catch (PDOException $e2) {
                        $e = $e2;
                    }
                }
                error_log('[Database Connection Error]: ' . $e->getMessage());
                http_response_code(500);
                $hint = ($databaseUrl === '' && !in_array($_SERVER['HTTP_HOST'] ?? 'localhost', ['localhost', '127.0.0.1'], true))
                    ? ' (DATABASE_URL environment variable is not set in Vercel Settings -> Environment Variables)'
                    : ' (' . $e->getMessage() . ')';
                throw new RuntimeException('Database connection error' . $hint);
            }
        }

        return self::$instance;
    }

    /**
     * Automatically migrate existing single-branch databases to Multi-Branch (Maasin City Branch, Bato Leyte Branch)
     * with isolated users, services, and appointments per branch.
     */
    private static function ensureMultiBranchSchema(PDO $pdo, string $driver): void
    {
        try {
            // Fast check: if branches table already exists, ensure branch 1 & 2 names are Maasin City Branch & Bato Leyte Branch
            $check = $pdo->query("SELECT name FROM branches WHERE id IN (1, 2)");
            if ($check && ($rows = $check->fetchAll(PDO::FETCH_COLUMN))) {
                foreach ($rows as $rName) {
                    if (stripos((string) $rName, 'Place') !== false) {
                        $pdo->exec("UPDATE branches SET code = 'MAASIN', name = 'Maasin City Branch', location = 'Maasin City, Southern Leyte' WHERE id = 1");
                        $pdo->exec("UPDATE branches SET code = 'BATO', name = 'Bato Leyte Branch', location = 'Bato, Leyte' WHERE id = 2");
                        $pdo->exec("UPDATE services SET description = 'Deep ultrasonic scaling with fluoride varnish at Bato Leyte Branch.' WHERE branch_id = 2 AND name = 'Oral Prophylaxis & Fluoride'");
                        break;
                    }
                }
                return;
            }
        } catch (Throwable $e) {
            // Table does not exist yet — proceed with migration
        }

        try {
            if ($driver === 'pgsql') {
                $pdo->exec("
                    CREATE TABLE IF NOT EXISTS branches (
                        id SERIAL PRIMARY KEY,
                        code VARCHAR(32) NOT NULL UNIQUE,
                        name VARCHAR(100) NOT NULL,
                        location VARCHAR(191) DEFAULT NULL,
                        is_active SMALLINT NOT NULL DEFAULT 1,
                        created_at TIMESTAMPTZ DEFAULT CURRENT_TIMESTAMP
                    )
                ");
                $pdo->exec("
                    INSERT INTO branches (id, code, name, location, is_active) VALUES
                    (1, 'MAASIN', 'Maasin City Branch', 'Maasin City, Southern Leyte', 1),
                    (2, 'BATO', 'Bato Leyte Branch', 'Bato, Leyte', 1)
                    ON CONFLICT (code) DO NOTHING
                ");
                $pdo->exec("SELECT setval(pg_get_serial_sequence('branches', 'id'), (SELECT GREATEST(MAX(id), 2) FROM branches))");

                $pdo->exec("ALTER TABLE users ADD COLUMN IF NOT EXISTS branch_id INTEGER NOT NULL DEFAULT 1");
                $pdo->exec("ALTER TABLE services ADD COLUMN IF NOT EXISTS branch_id INTEGER NOT NULL DEFAULT 1");
                $pdo->exec("ALTER TABLE appointments ADD COLUMN IF NOT EXISTS branch_id INTEGER NOT NULL DEFAULT 1");
                $pdo->exec("ALTER TABLE services DROP CONSTRAINT IF EXISTS services_name_key");
            } else {
                $pdo->exec("
                    CREATE TABLE IF NOT EXISTS `branches` (
                        `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                        `code` VARCHAR(32) NOT NULL UNIQUE,
                        `name` VARCHAR(100) NOT NULL,
                        `location` VARCHAR(191) DEFAULT NULL,
                        `is_active` TINYINT(1) NOT NULL DEFAULT 1,
                        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
                ");
                $pdo->exec("
                    INSERT IGNORE INTO `branches` (`id`, `code`, `name`, `location`, `is_active`) VALUES
                    (1, 'MAASIN', 'Maasin City Branch', 'Maasin City, Southern Leyte', 1),
                    (2, 'BATO', 'Bato Leyte Branch', 'Bato, Leyte', 1)
                ");

                try { $pdo->exec("ALTER TABLE `users` ADD COLUMN `branch_id` INT UNSIGNED NOT NULL DEFAULT 1"); } catch (Throwable $e) {}
                try { $pdo->exec("ALTER TABLE `services` ADD COLUMN `branch_id` INT UNSIGNED NOT NULL DEFAULT 1"); } catch (Throwable $e) {}
                try { $pdo->exec("ALTER TABLE `appointments` ADD COLUMN `branch_id` INT UNSIGNED NOT NULL DEFAULT 1"); } catch (Throwable $e) {}
                try { $pdo->exec("ALTER TABLE `services` DROP INDEX `name`"); } catch (Throwable $e) {}
            }

            // Assign Dr. Marcus Santos (user id 3) to Bato Leyte Branch (branch_id = 2)
            $pdo->exec("UPDATE users SET branch_id = 2 WHERE id = 3");

            // Seed isolated demo Staff & Patient for Bato Leyte Branch (branch_id = 2) if not already present
            $defaultHash = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'; // password
            $checkStaffB = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
            $checkStaffB->execute([':email' => 'frontdesk.b@dentalclinic.local']);
            if (!$checkStaffB->fetch()) {
                $insUser = $pdo->prepare('
                    INSERT INTO users (role_id, branch_id, first_name, last_name, email, phone, password_hash)
                    VALUES (:role_id, 2, :first_name, :last_name, :email, :phone, :hash)
                ');
                $insUser->execute([
                    ':role_id'    => 3,
                    ':first_name' => 'Bianca',
                    ':last_name'  => 'Lim',
                    ':email'      => 'frontdesk.b@dentalclinic.local',
                    ':phone'      => '+639170000014',
                    ':hash'       => $defaultHash,
                ]);
                $insUser->execute([
                    ':role_id'    => 4,
                    ':first_name' => 'Maria',
                    ':last_name'  => 'Clara',
                    ':email'      => 'patient.b@dentalclinic.local',
                    ':phone'      => '+639170000015',
                    ':hash'       => $defaultHash,
                ]);
            }

            // Seed isolated dental services for Bato Leyte Branch (branch_id = 2) if none exist yet
            $checkSvcB = $pdo->query('SELECT COUNT(*) FROM services WHERE branch_id = 2');
            if ($checkSvcB && (int) $checkSvcB->fetchColumn() === 0) {
                $insSvc = $pdo->prepare('
                    INSERT INTO services (branch_id, name, description, duration_minutes, price, is_active)
                    VALUES (2, :name, :desc, :dur, :price, 1)
                ');
                $branchBServices = [
                    ['Oral Prophylaxis & Fluoride', 'Deep ultrasonic scaling with fluoride varnish at Bato Leyte Branch.', 45, 1650.00],
                    ['Surgical Wisdom Tooth Extraction', 'Minor oral surgery for impacted third molars.', 60, 4500.00],
                    ['Root Canal Therapy (Endodontics)', 'Specialized canal cleaning and obturation.', 90, 6800.00],
                    ['Cosmetic Laser Teeth Whitening', 'In-office LED chairside whitening session.', 60, 5500.00],
                ];
                foreach ($branchBServices as [$sName, $sDesc, $sDur, $sPrice]) {
                    $insSvc->execute([
                        ':name'  => $sName,
                        ':desc'  => $sDesc,
                        ':dur'   => $sDur,
                        ':price' => $sPrice,
                    ]);
                }
            }
        } catch (Throwable $e) {
            error_log('[Multi-Branch Auto-Migration Warning]: ' . $e->getMessage());
        }
    }
}
