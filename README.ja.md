# Documint

Documint は、Markdown ファイルから整った Web ページを公開するための、小規模な PHP 製静的サイトジェネレーターです。

プロジェクトディレクトリ内の Markdown ファイルを走査して HTML に変換し、テンプレートを適用します。また、ページ一覧、カテゴリーページ、サイトマップなどの補助ページも生成します。

English: [README.md](README.md)

<div align="center">
<p>
<a href="https://github.com/shun126/Documint/stargazers"><img src="https://img.shields.io/github/stars/shun126/Documint?style=social"></a>
<a href="https://github.com/shun126/Documint/blob/main/LICENSE"><img src="https://img.shields.io/github/license/shun126/Documint"></a>
<a href="https://github.com/shun126/Documint/releases"><img src="https://img.shields.io/github/v/release/shun126/Documint"></a>
<a href="https://github.com/shun126/Documint/releases"><img src="https://img.shields.io/github/downloads/shun126/Documint/total"></a>
</p>
</div>

## 機能

- Markdown ファイルを HTML ページに変換します。
- `{{title}}`、`{{body}}`、`{{sidebar}}` を使用して `template.html` を適用します。
- 現在のディレクトリまたは親ディレクトリから `sidebar.md` を探索します。
- サーバー側の処理を使わずに、すべてのページをブラウザーで全文検索できます。
- `_page_list/index.html` を自動生成します。
- ページにカテゴリーを割り当て、カテゴリー別の一覧ページを生成します。
- フェンスコードブロックから Mermaid と PlantUML の図を描画します。
- `{{html}} ... {{/html}}` を使用して生の HTML を明示的に埋め込みます。
- `.md` ファイルへのリンクを、生成された `.html` ファイルへのリンクに書き換えます。

## はじめに

Markdown ファイルを `_documint` ディレクトリと同じ階層に配置し、PHP Web サーバー経由で `_documint/index.php` を開きます。

ローカルで開発する場合:

```powershell
php -S localhost:8000 -t .
```

次の URL を開きます。

```text
http://localhost:8000/_documint/index.php
```

Documint は Markdown ファイルと同じ場所に `.html` ファイルを生成し、さらに次のファイルも生成します。

- `_page_list/index.html`
- `_page_list/category-*.html`
- `sitemap.xml`

ページを生成する前に、`_documint/config.sample.php` を `_documint/config.php` にコピーします。

```bash
cp _documint/config.sample.php _documint/config.php
```

次に、`_documint/config.php` の生成用 ID とパスワードを変更します。

```php
define('DOCUMINT_AUTH_ID', 'admin');
define('DOCUMINT_AUTH_PASSWORD', 'your-password');
```

初期パスワードを変更するまで、ブラウザーからは生成できません。`config.php` は Git の管理対象外で、リリースパッケージには `config.sample.php` だけが含まれるため、更新しても設定は上書きされません。GitHub Pages のように PHP を実行しない環境では内容がそのまま読めてしまうため、公開するファイルに `config.php` を含めないでください。

CI などのコマンドライン環境から実行する場合は、`--id`、`--password`、`--mode` を渡して認証し、生成モードを選択します。

```bash
php _documint/index.php --id=admin --password=your-password --mode=site
php _documint/index.php --id=admin --password=your-password --mode=readme-index
```

ブラウザーから正しいIDとパスワードで生成すると、認証状態はログイン時点から1時間維持されます。その間は生成のたびにIDとパスワードを再入力する必要はありません。共有端末では、作業後に画面の「ログアウト」を押してください。CLI実行ではセッションを使用せず、従来どおり実行ごとに認証情報が必要です。

`--mode=site` では、各 Markdown ファイルと同じ名前の HTML ファイルを生成します。`--mode=readme-index` では、それ以外の Markdown ファイルは通常どおり生成しつつ、すべての `README.md` を同じディレクトリの `README.html` ではなく `index.html` として生成します。`README.md` と `index.md` が同じディレクトリにある場合、どちらも `index.html` を生成するためエラーになります。サイトマップの URL に CI 固有の値が必要な場合は、`--root-url` と `--base-path` も指定できます。コマンドラインで渡したパスワードはシェル履歴に残る場合があるため注意してください。

CLI 実行は成功すると終了ステータス `0` を返します。生成エラーが発生した場合は、復旧可能な生成処理を完了した後、エラーを標準エラー出力へ書き込み、終了ステータス `1` で終了します。

```bash
php _documint/index.php --id=admin --password=your-password --mode=site --root-url=https://example.com --base-path=docs
```

### 警告

次の問題がある場合は警告を表示し、サイトの生成は続けます。

- 存在しない `.md` ファイルや、ページとして生成されない `.md` ファイルへのリンクがある。
- `setup.md#instal` や `#nothing` のように、存在しない見出しへのリンクがある。ブラウザーと同じく、大文字と小文字は区別します。生の HTML に書いた `id` もリンク先として使えます。生の HTML で書いたリンクと、`.php` など別の拡張子で出力するページへのリンクは調べません。
- 以前に生成した HTML の元になる Markdown やカテゴリーがなくなっている。このような HTML は `sitemap.xml` に含まれません。

CLI では、警告を標準エラー出力へ書き込みます。CI などで警告を失敗として扱う場合は、`--strict` を指定します。警告があると、終了ステータスが `1` になります。

```bash
php _documint/index.php --id=admin --password=your-password --mode=site --strict
```

不要になった HTML を削除するには、`--clean` を指定するか、ブラウザーの画面で削除のチェックボックスを選択します。Documint は生成したファイルを `_page_list/.generated-files.json` に記録し、記録した後に内容が変わっていないファイルだけを削除します。自分で書いた HTML や編集した HTML は残ります。生成中にエラーが発生した場合は、何も削除しません。

チュートリアルは [docs/README.md](docs/README.md) を参照してください。

## テンプレートタグ

HTML テンプレートでは、次のプレースホルダーを使用できます。

```text
{{title}}
{{body}}
{{sidebar}}
{{search}}
{{home_path}}
{{root_path}}
{{documint_version}}
```

- `{{title}}` はページタイトルに置き換えられます。
- `{{body}}` は変換された Markdown 本文に置き換えられます。
- `{{sidebar}}` は変換された `sidebar.md` の内容に置き換えられます。`sidebar.md` 自体のページは生成されないため、ページ一覧や `sitemap.xml` には載りません。
- `{{search}}` は検索欄に置き換えられます。
- `{{home_path}}` はホームページへのパスに置き換えられます。`index` のページ、なければ `README` のページ、どちらもなければページ一覧を指します。
- `{{root_path}}` はサイトのフォルダーへのパスに置き換えられます。`./` や `../` のような形になります。
- `{{documint_version}}` は Documint のバージョンに置き換えられます。

パスはページごとの相対パスなので、どの URL で公開してもリンクが動きます。

```html
<a href="{{home_path}}">Home</a>
<a href="{{root_path}}_page_list/index.html">Page Index</a>
<link rel="stylesheet" href="{{root_path}}style.css">
```

### 検索

標準テンプレートには検索欄があります。自分で用意した `template.html` に追加する場合は、表示したい位置に `{{search}}` と書き、ページを生成し直してください。GitHub Pages などの静的ホスティングでも動きます。

- タイトル、見出し、カテゴリー、本文を検索します。空白で区切ると、すべての語を含むページだけを表示します。
- 語は文字列の一部にも一致するため、日本語も検索できます。大文字と小文字、全角と半角は区別しません。
- 検索結果を選ぶと、検索した語を最も多く含む見出しに移動します。すべての語がページのタイトルに含まれる場合は、ページの先頭を開きます。
- テンプレートに `<html lang="ja">` と書くと、検索欄の表示が日本語になります。それ以外は英語です。

ページの文章は `_page_list/search-index.json` に出力され、検索欄を最初に使うときにブラウザーが読み込みます。次のものは検索できません。

- `sidebar.md`、図、スクリプト、Documint が生成していない HTML ファイル。
- 拡張子が `.html` と `.htm` 以外のページの見出しと本文。サーバー側のコードを含む可能性があるためです。タイトルとカテゴリーは検索できます。

## Markdown タグ

### ページタイトル

`{{title Page Title}}` を使用すると、ページタイトルを明示的に設定できます。

```text
{{title Getting Started}}
```

省略した場合は、最初のレベル 1 の見出しから Markdown の記号やバッジを除いた文字がタイトルになります。見出しがなければファイル名になります。

Markdown ページごとに出力ファイルの拡張子を変更するには、
`{{output_extension php}}` を指定します。先頭のピリオドは省略可能で、値には半角英数字だけを使用できます。
省略した場合の拡張子は `html` です。
元の Markdown を保護するため `md` は指定できません。また、`sitemap.xml` はサイトマップ用、`template.html` は HTML テンプレート用に予約されています。

```text
{{title Dynamic Page}}
{{output_extension php}}
```

この例でも通常と同じテンプレート処理を行いますが、Markdown ファイルと同じ場所へ `.php` 拡張子で出力します。
ほかの Markdown ページからこのソースへのリンクも、生成される `.php` のパスへ書き換えられます。
ほかの有効な拡張子で生成したページもサイトマップに含まれます。

この指定は、Markdown ファイル内の最初の `# Heading` より優先されます。

### 見出しへのリンクと目次

見出しには、GitHub と同じ規則で `id` が付きます。同じリンクが、GitHub 上の表示でも生成したサイトでも動きます。

```text
[インストール手順](setup.md#インストール手順)
[About C#](languages.md#about-c)
```

英字は小文字に、空白はハイフンに変わり、記号は取り除かれます。日本語はそのまま使えます。1 つのページに同じ見出しが 2 回あると、2 つ目の `id` の末尾に `-1` が付きます。

`{{toc}}` を使用すると、そのページの見出しへのリンクをまとめた目次を表示できます。

```text
{{toc}}
{{toc 2-4}}
```

何も指定しない場合の範囲は `2-3` で、`##` と `###` が対象です。`{{category_list}}` などのタグが出力する見出しも含まれます。生の HTML で書いた見出しは含まれません。`sidebar.md` では `{{toc}}` を使用できません。

### カテゴリー

`{{category ...}}` を使用すると、ページに1つ以上のカテゴリーを割り当て、生成されたカテゴリーページへのリンクを出力できます。

```text
{{category Guide, Reference}}
```

複数のカテゴリーはカンマで区切ります。

カテゴリーページは `_page_list/category-{hash}.html` に生成されます。

### カテゴリー一覧

`{{category_list}}` を使用すると、すべてのカテゴリーについて、カテゴリーごとにまとめたページ一覧を出力できます。

```text
{{category_list}}
```

カテゴリーを絞り込むこともできます。

```text
{{category_list Guide}}
{{category_list Guide, Reference}}
```

見出しレベルも選択できます。

```text
{{category_list size=3}}
{{category_list size=3, Guide, Reference}}
```

見出しレベルには `1` から `6` までを指定できます。

何も指定しない場合は、カテゴリーごとに一覧を分けて表示します。2 つのカテゴリーに属するページは、2 回表示されます。`match` を指定すると、1 つの一覧にまとめ、各ページを 1 回だけ表示します。

```text
{{category_list match=all, Guide, Reference}}
{{category_list match=any, Guide, Reference}}
```

- `match=all`：すべてのカテゴリーに属するページを表示します（AND）。見出しは `Guide + Reference` になります。
- `match=any`：いずれかのカテゴリーに属するページを表示します（OR）。見出しは `Guide / Reference` になります。

オプションはカテゴリー名より前に書きます。順序は自由です。表示例は [Category Filters](docs/category-filter.md)（英語）を参照してください。

### ページ一覧

`{{page_list}}` を使用すると、検出されたすべての Markdown ページへのリンクを出力できます。

```text
{{page_list}}
```

Documint は `_page_list/index.html` にも全ページの一覧を生成します。

### ファイルのインクルード

三重波括弧を使用すると、別のファイルをインクルードできます。

```text
{{{ filename }}}
```

- `.pu` ファイルは PlantUML として描画されます。
- `.html` と `.htm` ファイルは HTML 断片としてインクルードされます。
- その他のファイルは Markdown としてインクルードされます。

ファイル名には、空白、ハイフン、アンダースコア、日本語なども使用できます。波括弧は使用できません。ファイルが存在しない場合は、生成時にエラーが表示されます。

### 生の HTML ブロック

Markdown ページ内へ生の HTML を直接記述する場合は、`{{html}} ... {{/html}}` を使用します。

```text
{{html}}
<div class="alert alert-info">This HTML is emitted as-is.</div>
{{/html}}
```

HTML ブロック内では、Markdown と Documint のタグは解釈されません。

## 図とコード

Documint は次のフェンスコードブロックをサポートします。

````text
```mermaid
graph TB
  Start --> End
```

```plantuml
@startuml
class Example
@enduml
```

```source
<p>This source block is emitted directly.</p>
```
````

また、`@startuml` で始まり `@enduml` で終わる PlantUML ブロックもサポートします。

#### PlantUML サーバー

PlantUML の図は外部のサーバーで描画されます。ページを開くと、閲覧者のブラウザーが図のソースを画像 URL の一部としてサーバーへ送信します。初期設定の送信先は、公開サーバーの `https://www.plantuml.com/plantuml` です。

社外に出せない図を扱う場合は、`_documint/config.php` で `DOCUMINT_PLANTUML_SERVER_URL` を設定し、ページを生成し直してください。

```php
// 自前のサーバーを使用する。URL の '/svg/' より前の部分を指定する。
define('DOCUMINT_PLANTUML_SERVER_URL', 'https://plantuml.example.com');
```

```php
// 外部へ送信せず、図のソースをそのまま表示する。
define('DOCUMINT_PLANTUML_SERVER_URL', '');
```

サーバーには閲覧者のブラウザーから接続できる必要があるため、`localhost` を指定すると自分の PC でしか表示されません。ページを HTTPS で公開する場合は、HTTPS のサーバーを指定してください。

## 謝辞

Documint は PHP Markdown パーサーとして [Parsedown](https://github.com/erusev/parsedown) を使用しています。
