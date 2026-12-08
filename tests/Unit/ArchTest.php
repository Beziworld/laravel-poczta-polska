<?php

declare(strict_types=1);

arch('every source file declares strict types')
    ->expect('Beziworld\PocztaPolska')
    ->toUseStrictTypes();

arch('no debugging statements are left behind')
    ->expect(['dd', 'dump', 'ray', 'var_dump', 'print_r', 'die'])
    ->not->toBeUsed();

arch('data objects are immutable')
    ->expect('Beziworld\PocztaPolska\Data')
    ->toBeReadonly();

arch('exceptions share the package base exception')
    ->expect('Beziworld\PocztaPolska\Exceptions')
    ->toExtend('Beziworld\PocztaPolska\Exceptions\PocztaPolskaException')
    ->ignoring('Beziworld\PocztaPolska\Exceptions\PocztaPolskaException');

arch('enums live in the Enums namespace')
    ->expect('Beziworld\PocztaPolska\Enums')
    ->toBeEnums();

it('retries requests only through the retry policy', function (): void {
    $sources = '';

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/../../src')) as $file) {
        if ($file instanceof SplFileInfo && $file->isFile() && $file->getFilename() !== 'RetryPolicy.php') {
            $sources .= (string) file_get_contents($file->getPathname());
        }
    }

    expect($sources)->not->toContain('->retry(');
});
