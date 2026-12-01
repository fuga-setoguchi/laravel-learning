@extends('layouts.app')

@section('title', '学習記録（SQL）')

{{-- SCR-05 学習記録（SQL）（docs/screens/SCR-05_records.md）。列名・値・エラーはすべて {{ }} でエスケープする --}}
@section('content')
    {{-- 見出し・テーブルと列・入力欄と結果の3つを、CSS のグリッドで画面の幅に合わせて並べる（3章） --}}
    <div class="records-layout">
        <div class="records-title">
            <h1>学習記録（SQL）</h1>
            <p>読み取り専用です。SELECT などの読み取りの文だけ実行できます。</p>
        </div>

        <div class="records-main">

            {{-- 状態を変えない操作のため GET で送る（6章・docs/02_architecture.md 3.3） --}}
            <form method="GET" action="{{ route('records') }}">
                <label for="sql">SQL</label>
                <textarea id="sql" name="sql" rows="8" maxlength="{{ $maxLength }}" spellcheck="false" class="records-sql">{{ $sql }}</textarea>
                <div class="records-run">
                    <button type="submit">実行する</button>
                    @if ($executedAt !== null)
                        <span role="status">{{ $executedAt }} に実行しました</span>
                    @endif
                </div>
            </form>

            @if ($result instanceof \App\Records\QueryError)
                <section aria-label="結果">
                    <h2>結果</h2>
                    <div role="alert">
                        <pre class="records-error">{{ $result->message }}</pre>
                        @foreach ($result->notes as $note)
                            <p>{{ $note }}</p>
                        @endforeach
                    </div>
                </section>
            @elseif ($result instanceof \App\Records\QueryResult)
                <section aria-label="結果">
                    <h2>結果 <small>{{ count($result->rows) }} 行（{{ $result->milliseconds }} ms）</small></h2>
                    @if ($result->truncated)
                        <p>{{ __('records.truncated', ['max' => $maxRows]) }}</p>
                    @endif
                    <div class="records-result">
                        <table>
                            <thead>
                                <tr>
                                    @foreach ($result->columns as $column)
                                        <th scope="col">{{ $column }}</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($result->rows as $row)
                                    <tr>
                                        @foreach ($row as $value)
                                            @if ($value === null)
                                                <td class="records-null">NULL</td>
                                            @else
                                                <td>{{ $value }}</td>
                                            @endif
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endif

            <details open class="records-samples">
                <summary>サンプルのクエリ</summary>
                <ul>
                    @foreach ($samples as $sample)
                        <li>
                            <a href="{{ route('records', ['sql' => $sample->sql]) }}">{{ $sample->title }}</a>
                        </li>
                    @endforeach
                </ul>
            </details>
        </div>

        {{-- テーブルと列（4.1）。幅が広い画面では右に固定し、狭い画面では入力欄の上に置く --}}
        <section class="records-schema" aria-labelledby="records-schema-title">
            <h2 id="records-schema-title">テーブルと列</h2>
            {{-- 見出しの下だけをスクロールする（3.1） --}}
            <div class="records-schema-body">
                @if ($schemaError !== null)
                    <p role="alert">{{ $schemaError }}</p>
                @endif
                @foreach ($tables as $table)
                    <details @if ($table->open) open @endif>
                        <summary><strong><button type="button" class="records-copy" data-copy="{{ $table->name }}" title="クリックでコピー">{{ $table->name }}</button></strong>（{{ count($table->columns) }}）</summary>
                        <ul>
                            @foreach ($table->columns as $column)
                                <li>
                                    <button type="button" class="records-copy" data-copy="{{ $column->name }}" title="クリックでコピー">{{ $column->name }}</button> <small>{{ $column->type }}</small>
                                    @if ($column->reference !== null)
                                        <br><small>→ <button type="button" class="records-copy" data-copy="{{ $column->reference }}" title="クリックでコピー">{{ $column->reference }}</button></small>
                                    @endif
                                    @if ($column->values !== [])
                                        <br><small>{{ implode(' | ', $column->values) }}</small>
                                    @endif
                                    @if ($column->description !== null)
                                        <br><small class="records-column-description">{{ $column->description }}</small>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </details>
                @endforeach
            </div>
        </section>
    </div>

    {{-- コピーしたことを知らせる領域（4.1.2）。読み上げにも伝わる --}}
    <p id="records-copy-status" class="records-copy-status" role="status" aria-live="polite"></p>
@endsection

@push('scripts')
    <script src="{{ asset('js/records-copy.js') }}"></script>
@endpush
