<?php

declare(strict_types=1);

namespace App\Records;

/** テーブルと列の一覧の、1列（docs/screens/SCR-05_records.md 4.1） */
final readonly class ColumnSchema
{
    /**
     * @param  string  $type  短い型名（varchar、timestamp など）
     * @param  string|null  $reference  外部キーの参照先（questions.id）
     * @param  list<string>  $values  列挙値の列の、取りうる値
     * @param  string|null  $description  名前だけでは意味が分からない列の説明
     */
    public function __construct(
        public string $name,
        public string $type,
        public ?string $reference = null,
        public array $values = [],
        public ?string $description = null,
    ) {}
}
