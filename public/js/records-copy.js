// SCR-05 学習記録: テーブル名・列名・参照先をクリックでコピーする（docs/screens/SCR-05_records.md 4.1.2）。
// JavaScript が動かなくても、名前は1回のクリックで全体が選ばれる（CSS の user-select: all）ため、Cmd + C でコピーできる。
(() => {
    const status = document.getElementById('records-copy-status');
    let timer;

    const show = (message) => {
        if (!status) {
            return;
        }
        // HTML として解釈しないよう textContent で入れる
        status.textContent = message;
        clearTimeout(timer);
        timer = setTimeout(() => {
            status.textContent = '';
        }, 2000);
    };

    document.addEventListener('click', async (event) => {
        const button = event.target instanceof Element ? event.target.closest('[data-copy]') : null;
        if (!button) {
            return;
        }

        // テーブル名は開閉の見出し（summary）の中にあるため、押しても開閉しないようにする
        event.preventDefault();

        const text = button.getAttribute('data-copy') ?? '';
        try {
            await navigator.clipboard.writeText(text);
            show(`${text} をコピーしました`);
        } catch {
            show('コピーできませんでした。選んで Cmd + C でコピーしてください。');
        }
    });
})();
