<?php

declare(strict_types=1);

namespace Beziworld\PocztaPolska\Data;

/**
 * A printed document returned by getPrintForParcel (PrintResultType).
 *
 * The guid is null when all parcels were printed into one file.
 */
final readonly class Label
{
    public function __construct(
        public string $content,
        public ?string $guid = null,
    ) {}
}
