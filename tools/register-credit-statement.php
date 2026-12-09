<?php

declare(strict_types=1);

use App\Services\Finance\CardRefundConflict;
use App\Services\Finance\CreditStatementImportService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Validation\ValidationException;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

function readStatement(?string $file): array
{
    $source = 'php://stdin';
    if ($file !== null) {
        $source = realpath($file);
        $public = realpath(public_path());
        if ($source === false || !is_file($source) || $public === false) {
            throw new DomainException('La ruta debe identificar un archivo privado existente.');
        }
        $sourcePath = DIRECTORY_SEPARATOR === '\\' ? strtolower($source) : $source;
        $publicPath = DIRECTORY_SEPARATOR === '\\' ? strtolower($public) : $public;
        if (str_starts_with($sourcePath, $publicPath.DIRECTORY_SEPARATOR)) {
            throw new DomainException('El archivo del lote debe estar fuera del directorio público.');
        }
    }
    $json = file_get_contents($source, false, null, 0, 262145);
    if ($json === false || strlen($json) > 262144) {
        throw new DomainException('El lote debe ser legible y ocupar como máximo 256 KiB.');
    }
    $batch = json_decode(preg_replace('/^\xEF\xBB\xBF/', '', $json), true, 32, JSON_THROW_ON_ERROR);
    if (!is_array($batch)) {
        throw new DomainException('El lote debe ser un objeto JSON.');
    }

    return $batch;
}

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

try {
    $args = array_slice($argv, 1);
    $mode = 'preview';
    if (isset($args[0]) && in_array($args[0], ['--preview', '--apply', '--verify'], true)) {
        $mode = substr(array_shift($args), 2);
    }
    if (count($args) > 1 || isset($args[0]) && str_starts_with($args[0], '-')) {
        throw new DomainException('Uso: php tools/register-credit-statement.php [--preview|--apply|--verify] [lote.json]');
    }
    $batch = readStatement($args[0] ?? null);
    $result = $app->make(CreditStatementImportService::class)->run($batch, $mode);
    echo json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE).PHP_EOL;
} catch (Throwable $error) {
    $message = match (true) {
        $error instanceof ValidationException => implode(' ', array_merge(...array_values($error->errors()))),
        $error instanceof DomainException, $error instanceof CardRefundConflict, $error instanceof JsonException => $error->getMessage(),
        $error instanceof Illuminate\Database\RecordsNotFoundException,
        $error instanceof Illuminate\Database\MultipleRecordsFoundException => 'Cuenta, titular, categoría o mensualidad inexistente o ambigua.',
        default => 'La operación falló ('.class_basename($error).').',
    };
    fwrite(STDERR, $message.PHP_EOL);
    exit(1);
}
