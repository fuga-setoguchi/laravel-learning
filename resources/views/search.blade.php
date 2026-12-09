@extends('layouts.app')

@section('title', '検索')

{{-- SCR-06 検索（docs/screens/SCR-06_search.md）。強調した文は SnippetBuilder がエスケープ済みの HtmlString --}}
@section('content')
    <h1>検索</h1>

    {{-- 状態を変えない操作のため GET で送る（docs/02_architecture.md 3.3） --}}
    <form method="GET" action="{{ route('search') }}" role="search" class="search-form">
        <input type="search" name="q" value="{{ $query }}" maxlength="{{ $maxLength }}" aria-label="キーワード"
            placeholder="キーワード（空白で区切ると、すべてを含むレッスン）">
        <button type="submit">検索</button>
    </form>

    @if ($error !== null)
        <p role="alert">{{ $error }}</p>
    @elseif ($hits !== null)
        @if ($hits === [])
            <p>{{ __('search.not_found', ['query' => $query]) }}</p>
        @else
            <p>{{ __('search.count', ['query' => $query, 'count' => count($hits)]) }}</p>

            @foreach ($hits as $hit)
                <a href="{{ $hit->url }}" class="search-result">
                    <article>
                        <p class="search-result-meta">
                            <small>第{{ $hit->lesson->chapter->id }}章 / {{ $hit->lesson->number() }}</small>
                            <span>
                                @unless ($hit->completed)
                                    <small class="search-result-badge">未受講</small>
                                @endunless
                                @if ($hit->count > 0)
                                    <small>{{ $hit->count }} か所</small>
                                @endif
                            </span>
                        </p>
                        <h2 class="search-result-title">{{ $hit->title }}</h2>
                        @foreach ($hit->snippets as $snippet)
                            <p class="search-result-snippet">{{ $snippet }}</p>
                        @endforeach
                    </article>
                </a>
            @endforeach
        @endif
    @endif
@endsection
