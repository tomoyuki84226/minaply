# Laravel

## SQL

- 必要なカラムのみ select する。* は指定しない。 exists などの集計では 1 を使用する。

## Eloquentモデル

- Eloquentモデルの設定は、従来形式のプロパティで定義する。
- 一括代入を許可する属性は、`#[Fillable(...)]` ではなく `protected $fillable = [...]` で定義する。
- 配列・JSON変換時に非表示にする属性は、`#[Hidden(...)]` ではなく `protected $hidden = [...]` で定義する。
- 履歴など、書き換えの発生が予測されないテーブルでは updated_at を作成しない。
- 作成日時に当たるものは created_at を使用し、別のカラムを作らない。

# React

- 指定の日時自体や何時何分までを表示するときは、クライアントの時間帯設定に合わせる。表記も言語設定に合わせる。経過時間の場合は関係無し。

## ページコンポーネント

- ページ単位のコンポーネントは、URLとファイルの対応が分かる構成で `resources/js/pages` に配置する。
- `pages` 以下のディレクトリ構造とファイル名はURLに対応させる。ルートページは `index.tsx`、動的なパスパラメータは `[userId].tsx` のように角括弧を使用し、存在しないページは `404.tsx` とする。
- ページコンポーネントはデフォルトエクスポートする。動的なパスパラメータはページコンポーネント内でReact Routerから取得する。
- `resources/js/components/App.tsx` はURLとページコンポーネントの対応付けを責務とし、ページ固有の表示や状態管理を実装しない。
- 複数ページで使用する表示部品は `resources/js/components`、型は `resources/js/types`、表示を持たない共通処理は `resources/js/lib` に配置し、ページコンポーネント内で重複させない。

# フロントエンド

## ウインドウタイトル

- トップページは `minaply` のみとし、それ以外のページはタイトルの末尾に必ず ` - minaply` を付ける。
- Reactではトップページ以外の各ページで `resources/js/lib/useDocumentTitle.ts` の `useDocumentTitle` に末尾のサイト名を含めずにタイトルを渡す。

## 規約の適用

- AIエージェントが新規に作成するコードは、この文書の規約を守る。
- 実装判断は、この文書と `document/設計` 内の機能別設計だけで完結させる。他のプロジェクトのコードや文書を前提にしない。
- 修正対象またはその周辺にこの文書と異なる既存コードがあっても、人間が意図して選択した実装として尊重する。依頼された変更に必要でない限り、規約へ合わせるための書き換え、命名変更、構造変更は行わない。
- 既存コードを変更する必要がある場合も、元の意図と振る舞いを維持する。規約への準拠が依頼内容と衝突する、または既存の意図を判断できない場合は、変更前に人間へ確認する。
- この規約は新規コードの基準であり、既存コードを一括して改修する根拠にはしない。

## HTTP通信

- HTTP通信には `fetch` を使用する。通常のファイルアップロードも `fetch` を使用する。
- アップロードの経過時間、所要時間、残り時間などを画面に表示するため、アップロード進捗イベントが必要な場合に限り `XMLHttpRequest` を使用する。
- 上記以外の理由で、新規コードに `XMLHttpRequest` を使用しない。
- APIから取得して画面に表示したデータは `resources/js/lib/dataCache.ts` を使用し、React Routerの `location.key` で識別したブラウザ履歴エントリ単位でキャッシュする。ブラウザの戻る・進むで同じ履歴エントリへ戻った場合は現在の表示状態を復元し、リンク操作などで同じURLへ新しく遷移した場合は別の履歴エントリとしてAPIから再取得する。無限スクロールでは、取得済みの項目だけでなく次のカーソルと続きの有無も同じキャッシュへ保存する。
- 作成、編集、削除によって表示中のデータを変更した場合は、画面のstateと対応するキャッシュを同時に更新する。


## 基本方針

- モーダル、カード、ファイル項目、状態表示は、要素数を増やしすぎず、見出し、本文、状態、操作の順に内容を整理する。
- 要素のまとまりは、余白、境界線、薄い背景色、角丸で表現する。色や影は、情報の階層または操作状態を区別する場合に限って使用する。
- 複数の項目を並べる責務は各項目ではなく親の一覧コンテナが持つ。可変列にはCSS Grid、横方向または縦方向の一列の配置にはFlexboxを基本とする。
- 複雑な段組みにはCSS GridまたはFlexboxを使用する。単純な回り込みには `float`、インライン方向の配置には `inline-block` を使用してよい。段組みのために `table-cell` は使用しない。
- 状態は短い文で明示する。例えば「アップロード中」「アップロード済み」「処理に失敗しました」のように、利用者が現在の状態または次の行動を判断できる文言にする。

カード型のファイル項目と状態表示の例:

```tsx
<section className="attachment-list" aria-label="添付ファイル一覧">
    <article className="file-card">
        <header className="header">
            <h2>sample.png</h2>
            <p className="status">アップロード済み</p>
        </header>
        <p className="summary">PNG画像、2.4 MB</p>
        <div className="actions">
            <button type="button">削除</button>
        </div>
    </article>
</section>
```

```scss
.attachment-list {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(18rem, 100%), 1fr));
    gap: 1rem;
}

.file-card {
    padding: 1rem;
    border: 1px solid var(--color-border);
    border-radius: 0.5rem;
    background: var(--color-board);

    > .header {
        display: flex;
        align-items: start;
        justify-content: space-between;
        gap: 1rem;

        > .status {
            margin: 0;
        }
    }
}
```

## HTML・JSX

- HTMLおよび利用者に表示するテキストでは、全角の英数字と記号を使用せず、半角で記述する。
- モーダルを除き、通常のHTML要素だけで実現できる機能は、その要素が持つ標準機能を使用する。JavaScriptや独自コンポーネントで同じ機能を再実装しない。
- 入力には `input`、`select`、`textarea`、開閉可能な補足には `details` / `summary`、進捗には `progress`、値の範囲表示には `meter` など、目的に合う要素を選ぶ。見た目だけを理由に本来の要素を `div` や `span` へ置き換えない。
- テキスト入力の `input` では、既定値に依存せず `type="text"` を明記する。
- フォームの制約は `required`、`type`、`minlength`、`maxlength`、`min`、`max`、`pattern`、`autocomplete` などの標準属性で表現できるものを先に使用する。サーバー側のバリデーションは省略しない。
- アイコンや簡単な図形の代わりに絵文字で意味を表現できる場合は、絵文字を使用する。その用途だけの画像、SVG、アイコンフォント、アイコンライブラリは追加しない。
- 絵文字だけでは意味が曖昧になる場合は、短いテキストを併記する。操作ボタンを絵文字だけで表示する場合は、ボタンに操作内容を示す `aria-label` を付ける。
- 装飾として置く絵文字は `aria-hidden="true"` とし、状態や重要な情報を絵文字だけで伝えない。
- ページの骨格には、内容に応じて `header`、`nav`、`main`、`footer` を使用する。`h1` はページの主見出しとして適切な位置に配置し、必ずしも `header` の内側に置く必要はない。
- 独立して意味を持つ内容は `article`、見出しを持つひとまとまりは `section`、項目の集合は `ul` / `ol` / `dl` を使用する。レイアウトだけを目的とした `div` は、Grid/Flexのコンテナやオーバーレイなど必要な場合に限る。
- 見出しレベルはページ構造に従い、見た目の大きさを理由にレベルを飛ばさない。
- クリック操作に `a` を使用しない。
- 画像には用途に応じた `alt` を指定する。装飾画像は `alt=""` とする。
- コンポーネントのルート要素には、その責務を示すクラスを1つ付ける。子要素のクラスは見た目ではなく役割で命名する。
- クラス名は英小文字の kebab-case とする。コンポーネントのルートには責務を表す名前を付け、子要素には `header`、`media`、`actions` のような単純な役割名を付ける。親子関係とスコープはSCSSの段組みで表現する。
- `&__media` や `&--compact` のように、親セレクタへ文字列を結合してクラス名を生成しない。BEM形式の長いクラス名をHTML・JSXへ持ち込まず、単純なクラス名を親コンポーネントの内側で使用する。
- 状態は `is-loading`、`is-selected`、`is-disabled` のように `is-` で始まる独立したクラスで表す。バリエーションにも `compact` など独立したクラスを使用し、親クラス名との結合で表さない。
- Tailwind等のユーティリティクラスをHTML・JSXに列挙して見た目を作らない。HTML・JSXから余白や色の詳細が読み取れる状態ではなく、文書構造とコンポーネント構造が読み取れる状態にする。
- インラインの `style` は、測定結果、座標、進捗率など実行時にしか決まらない値に限る。固定値とレスポンシブな寸法はSCSSに置く。

```tsx
<main className="timeline-page">
    <header className="header">
        <h1>タイムライン</h1>
        <nav aria-label="タイムラインの表示切り替え">...</nav>
    </header>
    <section className="post-list" aria-label="投稿一覧">
        <article className="post-card">...</article>
    </section>
</main>
```

## SCSS

- スタイルはSCSSで記述し、Viteのエントリポイントも `.scss` とする。新しい `.css` ファイル、CSS Modules、CSS-in-JSは作成しない。外部ライブラリが配布するCSSは除く。
- SCSSは原則として `resources/scss` に置く。エントリポイントを `resources/scss/app.scss`、共通部品を `resources/scss/components/_*.scss`、ページ固有のものを `resources/scss/pages/_*.scss` とする。
- コンポーネントでは、人間がグローバルスタイルに定義した `--color-text`、`--color-border`、`--color-board`、`--color-board-close`、`--radius-box` を使用できる。新しいグローバル変数が必要な場合は人間へ追加を依頼する。
- サイト全体へ適用するグローバルスタイルの作成、変更、削除は人間が行う。AIエージェントは既存のグローバルスタイルを前提として利用し、グローバルスタイル自体は変更しない。人間が行ったグローバルな指定は許可された実装として扱い、コンポーネント側から自動的に打ち消さない。
- 新規コンポーネントでは、ユーティリティクラスとSCSSによる装飾を混在させない。既存コンポーネントが別方式で実装されている場合は自動的に移行せず、必要な変更と規約を両立できないときは人間へ確認する。
- 人間が管理するグローバルスタイルでは、`input`、`select`、`textarea`、チェックボックス、ラジオボタンなどフォームの入力項目へ共通の外観や配置を指定してよい。AIエージェントはこの指定を作成、変更、削除しない。
- AIエージェントは、明示的に依頼された場合を除き、コンポーネントSCSSでフォームの入力項目へ外観を変えるスタイルを追加・変更しない。ブラウザ標準または人間が既に指定した外観を維持する。
- レイアウト上必要な親要素の配置や、入力項目に対応する `label`、説明、バリデーションメッセージのスタイルは設定してよい。ただし、AIエージェントが追加する指定を入力項目自身へ波及させない。
- バリデーションエラー時も、明示的な指示がなければ入力項目の色、境界線、背景などを変更せず、直下のエラーメッセージで示す。
- コンポーネントのルートクラスでスタイルをスコープし、他の画面へ波及する裸の `article`、`section`、`h2` などのセレクタをコンポーネントSCSSに書かない。人間が管理するグローバルスタイルを除き、要素セレクタはリセットまたはページの骨格に限る。
- SCSSのネストはコンポーネントのルートから3段程度までにする。詳細度を上げる目的で不要な親要素を連ねない。`!important` は原則使用しない。
- 色、境界線、本文幅、重なり順など、複数箇所で共有する値は変数またはCSSカスタムプロパティにする。一度しか使わない寸法まで変数化しない。
- 文字と部品の寸法には主に `rem` / `em`、コンテナには `%`、`min()`、`max()`、`clamp()` を使用する。境界線やアイコンなど物理的に固定したいものを除き、ページ全体をpx固定にしない。
- `box-sizing: border-box` を全要素に適用する。メディアは `max-width: 100%` を基本とし、親要素からはみ出させない。
- `hover` だけに意味を持たせず、キーボード操作のため `:focus-visible` も定義する。動きを加える場合は `prefers-reduced-motion` を考慮する。

```scss
.post-card {
    position: relative;
    overflow: hidden;
    border: 1px solid var(--color-border);
    border-radius: 0.5rem;
    background: var(--color-board);

    > .media {
        overflow: hidden;
        aspect-ratio: 16 / 9;
        margin: 0;
        background: var(--color-board-close);
    }

    &.is-selected {
        outline: 2px solid var(--color-text);
        outline-offset: 2px;
    }
}
```

## ページ幅と段組み

- ページヘッダーと本文は中央寄せし、読みやすい最大幅を設定する。外側には画面幅に応じた余白を確保する。
- 同種のカード一覧は、一覧コンテナをGrid、各項目を `article` とする。カード自身ではなく一覧コンテナが列数と間隔を管理する。
- 通常のカード一覧は `repeat(auto-fit, minmax(...))` を基本とし、入るだけ横に並べる。狭い画面では1列にし、カード幅をコンテナいっぱいにする。
- 固定された日付・カテゴリごとに列を持つ画面はFlexboxを使用し、各列に `min-width` を設定して横スクロールを許可する。狭い画面で一度に一列だけ見せる場合は各列を `100%` 幅とする。
- カード内の画像と説明の左右配置はGridを使用し、説明に必要な幅がなくなるブレークポイントで縦配置に切り替える。
- ブレークポイントは端末名ではなく、内容が窮屈になる幅に置く。コンポーネント単位で判断し、サイト全体で機械的に同じ値を使わない。
- JavaScriptで列数や通常時の高さを決めない。画像比率は `aspect-ratio`、可変列はGrid、ビューポート内の高さは `dvh` とCSSの計算で表現する。実測が必要な特殊な埋め込み表示のみJavaScriptを使用する。

```scss
.post-list {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(20rem, 100%), 1fr));
    gap: 1rem;
    width: min(95%, 80rem);
    margin-inline: auto;
}

.date-columns {
    display: flex;
    overflow-x: auto;

    > .column {
        flex: 0 0 40rem;
        min-width: 0;
    }

    @media (max-width: 42rem) {
        > .column {
            flex-basis: 100%;
        }
    }
}
```

## モーダル

- モーダルは `resources/js/components/Modal.tsx` を使用する。画面や機能ごとにモーダルの構造、背景、閉じるボタン、フォーカス制御を作り直さない。
- 呼び出し側は `isOpen`、`onClose`、`title` と内容を渡す。背景クリックで閉じてはいけない場合だけ `closeOnBackdrop={false}` を指定する。
- モーダル共通の見た目や振る舞いを変更する必要がある場合は、利用側で上書きせず共通コンポーネントを修正する。ただし、他の利用箇所への影響を確認してから行う。
- バリデーションエラー以外のエラーや処理の応答にはモーダルを使用せず、エラーと応答の表示規約に従って `alert()` を使用する。
- キャンセルボタンを追加しない
- コンポーネント内にモーダルを設置するときは、React.Fragmentを使用してその直下に置く。上位要素の position および display による影響を避けるため。 

```tsx
<Modal isOpen={isProfileOpen} onClose={() => setProfileOpen(false)} title="プロフィールを編集">
    ...
</Modal>
```

## 状態と責務

- ローディング、エラー、選択中、無効などの状態は、クラスとテキストの両方で表現する。色だけで状態を伝えない。
- コンポーネントは自身の内部レイアウトを持ち、配置先での列数、外側の幅、一覧間隔は親コンポーネントが持つ。
- 同じカードを通常一覧、横長表示、埋め込み表示などで使う場合は、DOM構造を複製せず modifier または明示的なvariantで切り替える。
- 空の状態と読み込み中には、一覧とは別のメッセージ要素を用意し、レイアウトが壊れないようにする。

## HTTP通信

- HTTP通信には `fetch` を使用する。通常のファイルアップロードも `fetch` を使用する。
- アップロードの経過時間、所要時間、残り時間などを画面に表示するため、アップロード進捗イベントが必要な場合に限り `XMLHttpRequest` を使用する。
- 上記以外の理由で、新規コードに `XMLHttpRequest` を使用しない。

## エラーと応答の表示

- バリデーションエラーは、該当する入力項目の直下に表示する。フォーム上部への集約だけで済ませない。
- 複数の検証条件に違反していても、利用者が次に直す内容を明確にできる簡潔なメッセージを表示する。
- Bladeや静的HTMLへエラーメッセージを書き込む場合は、エラーメッセージに一意な `id` を付け、入力要素の `aria-describedby` から参照する。入力要素には `aria-invalid="true"` を設定する。
- Reactでは状態に応じて入力項目の直下へエラーメッセージをレンダーする。エラー表示との関連付けを目的とした `id`、`aria-describedby`、`aria-invalid` は必須としない。
- バリデーションエラー以外のエラーおよび処理の応答は、ブラウザ標準の `alert()` で表示する。この目的のためにトースト、独自通知欄、独自ダイアログを新設しない。
- API通信では成功・失敗を判定してから必要な応答を `alert()` で表示する。開発者向けの詳細、スタックトレース、内部識別子を利用者向けメッセージへ含めない。

Blade・静的HTMLの場合:

```html
<label for="display-name">表示名</label>
<input
    id="display-name"
    name="display_name"
    required
    aria-invalid="true"
    aria-describedby="display-name-error"
>
<p id="display-name-error" class="field-error">表示名を入力してください。</p>
```

Reactの場合:

```tsx
<label>
    表示名
    <input name="display_name" required />
</label>
{errors.displayName && (
    <p className="field-error">{errors.displayName}</p>
)}
```
