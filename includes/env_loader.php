<?php
// includes/env_loader.php - Shared .env loader with fallback for unquoted whitespace

if (!function_exists('loadProjectEnv')) {
    /**
     * Load environment variables from the project .env file.
     */
    function loadProjectEnv(string $rootDir = ''): void
    {
        $rootDir = $rootDir !== '' ? $rootDir : dirname(__DIR__);
        $envPath = $rootDir . '/.env';
        if (!file_exists($envPath)) {
            return;
        }

        if (file_exists($rootDir . '/vendor/autoload.php')) {
            require_once $rootDir . '/vendor/autoload.php';
        }

        if (class_exists('Dotenv\Dotenv')) {
            try {
                $dotenv = Dotenv\Dotenv::createImmutable($rootDir);
                $dotenv->load();
                return;
            } catch (\Throwable $e) {
                error_log('Dotenv load warning: ' . $e->getMessage());
            }
        }

        $lines = @file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!$lines) {
            return;
        }

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#') || !str_contains($trimmed, '=')) {
                continue;
            }
            [$key, $value] = explode('=', $trimmed, 2);
            $key = trim($key);
            $value = trim($value);
            if (
                (str_starts_with($value, '"') && str_ends_with($value, '"')) ||
                (str_starts_with($value, "'") && str_ends_with($value, "'"))
            ) {
                $value = substr($value, 1, -1);
            }
            if ($key !== '' && !isset($_ENV[$key])) {
                $_ENV[$key] = $value;
            }
        }
    }
}
?>
