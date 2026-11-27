<?php

declare(strict_types=1);

namespace App\Records;

use RuntimeException;

/** 読み取り専用の接続が、スーパーユーザーや別の DB につながっていた（docs/screens/SCR-05_records.md 6.2 の 4） */
final class UnsafeReaderConnection extends RuntimeException {}
