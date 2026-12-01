<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Records\QueryError;
use App\Records\QueryResult;
use App\Records\ReaderUnavailable;
use App\Records\ReadOnlyQueryRunner;
use App\Records\SampleQueries;
use App\Records\SchemaReader;
use App\Records\UnsafeReaderConnection;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * SCR-05 学習記録（SQL）（docs/screens/SCR-05_records.md）。
 * SQL の実行は状態を変えないため GET で受け取る（?sql=）。実行は App\Records に任せる。
 */
class RecordsController extends Controller
{
    public function __invoke(Request $request, ReadOnlyQueryRunner $runner, SchemaReader $schema): View
    {
        $sql = $request->query('sql');
        $sql = is_string($sql) ? $sql : '';

        try {
            $tables = $schema->tables();
            $schemaError = null;
        } catch (ReaderUnavailable|UnsafeReaderConnection $e) {
            $tables = [];
            $schemaError = $e->getMessage();
        }

        $result = $runner->run($sql);
        // SQL を実行したときだけ、実行した時刻を表示する（4章 No.2）
        $executed = $result instanceof QueryResult || ($result instanceof QueryError && $result->executed);

        return view('records', [
            'sql' => $sql,
            'result' => $result,
            'executedAt' => $executed ? now()->format('H:i:s') : null,
            'tables' => $tables,
            'schemaError' => $schemaError,
            'samples' => SampleQueries::all(),
            'maxLength' => config()->integer('learning.records.max_length'),
            'maxRows' => config()->integer('learning.records.max_rows'),
        ]);
    }
}
