<?php

declare(strict_types=1);

namespace App\Records;

/** テーブルと列の一覧の、1テーブル（docs/screens/SCR-05_records.md 4.1） */
final readonly class TableSchema
{
    /**
     * @param  list<ColumnSchema>  $columns
     * @param  bool  $open  最初から開いておくか（学習記録のテーブル）
     */
    public function __construct(
        public string $name,
        public array $columns,
        public bool $open,
    ) {}
}
