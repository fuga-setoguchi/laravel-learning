<?php

declare(strict_types=1);

namespace App\Records;

/** サンプルのクエリ（docs/screens/SCR-05_records.md 5章） */
final readonly class SampleQuery
{
    public function __construct(
        public string $title,
        public string $sql,
    ) {}
}
