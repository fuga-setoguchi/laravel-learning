@extends('layouts.app')

@section('title', $lesson->title)

{{-- SCR-03 7章 読むだけの画面。問題は解かせず、何も記録しない --}}
@section('content')
    @if ($backToSearch !== null)
        <p><a href="{{ $backToSearch }}">← 検索結果に戻る</a></p>
    @endif

    <x-lesson-header :lesson="$lesson" />

    @if ($lesson->progress === null)
        <article>
            <p>まだ受講していないレッスンです。</p>
            <a href="{{ route('lessons.show', $lesson) }}" role="button">事前の問いから受講する</a>
        </article>
    @endif

    <x-lesson-sources :lesson="$lesson" />

    {{-- 本文は Markdown::toHtml（安全な設定）の HTML。検索から開いたときは HtmlHighlighter が <mark> を足したもの --}}
    <div>{{ $body }}</div>

    @if ($backToSearch !== null)
        <p><a href="{{ $backToSearch }}">← 検索結果に戻る</a></p>
    @endif
@endsection
