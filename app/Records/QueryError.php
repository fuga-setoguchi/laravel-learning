<?php

declare(strict_types=1);

namespace App\Records;

/** SQL を実行しなかった・失敗した理由（docs/screens/SCR-05_records.md 6.4） */
final readonly class QueryError
{
    /**
     * @param  string  $message  PostgreSQL のエラーの文言、またはアプリの文言
     * @param  list<string>  $notes  添える日本語の説明
     */
    public function __construct(
        public string $message,
        public array $notes = [],
    ) {}
}
