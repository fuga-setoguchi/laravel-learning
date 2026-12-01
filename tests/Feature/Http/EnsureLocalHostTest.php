<?php

declare(strict_types=1);

// docs/tests/README.md 6章

it('SEC-T01 Host が 127.0.0.1 / localhost でないリクエストは 400 になる', function (): void {
    $this->get('http://evil.example/')->assertStatus(400);
});

it('SEC-T02 Host が 127.0.0.1 / localhost なら、ポートによらず表示される', function (string $url): void {
    $this->get($url)->assertOk();
})->with(['http://127.0.0.1:8000/', 'http://localhost:8001/']);
