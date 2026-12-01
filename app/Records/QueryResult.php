<?php

declare(strict_types=1);

namespace App\Records;

/** SQL を実行した結果（docs/screens/SCR-05_records.md 4.2） */
final readonly class QueryResult
{
    /**
     * @param  list<string>  $columns  列名（同じ名前の列もそのまま並べる）
     * @param  list<list<string|null>>  $rows  値（NULL は null、真偽値は true / false の文字列）
     * @param  bool  $truncated  上限を超えた行があったか
     */
    public function __construct(
        public array $columns,
        public array $rows,
        public bool $truncated,
        public int $milliseconds,
    ) {}
}
