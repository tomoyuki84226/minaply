# コマンド実行環境

このプロジェクトでは Vagrant を使用している。

Composer、JavaScript の依存関係のインストールやコンパイル、Laravel の Artisan コマンド、テストなど、サーバー環境で実行するのが適切なコマンドは、ホスト OS 上で直接実行せず、Vagrant 環境にログインして `/web/minaply` で実行すること。

対象となるコマンドの例:

- `composer install`、`composer update` などの Composer コマンド
- `npm install`、`npm run dev`、`npm run build` などの JavaScript 関連コマンド
- `php artisan ...` などの Laravel コマンド
- PHPUnit、Pest、Laravel のテストコマンド
- PHP やサーバー側の実行環境に依存する各種コマンド

Vagrant コマンドは実行ツールの作業ディレクトリ（`workdir`）にプロジェクトの親ディレクトリ（`D:\tomoyuki\documents\www`）を指定し、ホスト側では1回につき1コマンドを単独で実行する。`Set-Location` や `cd` を前置せず、コマンドの先頭を `vagrant` にする。

対話実行では `vagrant ssh` でログイン後、VM内で `cd /web/minaply` を実行する。非対話実行では次のようにVM内の作業ディレクトリを指定する。

```text
vagrant ssh -c "cd /web/minaply && npm run typecheck"
```

Vagrant が起動していない場合は、`vagrant ssh` の前に `vagrant up` を実行すること。
`vagrant up` と `vagrant reload` は、VMの起動後に共有フォルダーを登録・マウントするため、コマンドが完了するまで待つこと。途中で実行を打ち切ると、VMがrunningでも `/web` が空のままになる場合がある。
VMがrunningなのに `/web/minaply` が存在しない場合は、`vagrant reload` を実行して完了まで待ち、共有フォルダーを復旧してから作業を続けること。

composerとnodeパッケージで不足しているものがあればその場で導入して良い。
dnf apt は指示を仰ぐこと。

# Git の操作

Git コマンドはプロジェクトのルートを作業ディレクトリに指定し、1回につき1コマンドを単独で実行する。`git add`、`git diff --cached --check`、`git commit` などは連結せず、それぞれの結果を確認してから次へ進む。

# このプロジェクトの設計

document/設計 ディレクトリを参照・編集する

AIエージェントは少なくとも以下を参照してコーディングの前提とする
* 全般.md
* CODING.md

設計書を自動で書き加えるのは齟齬が発生する場合と、AIエージェントがその後のトークンの消費を節約することに役立つと判断したらときのみ。

# データベースマイグレーションの変更

現在はリリース前であるため、既存のテーブルに変更を加える場合は修正ファイルを作成せず、テーブル作成のファイルを修正する。

それに合わせてSQLを直接実行してカラムを追加する。

# 指示に対する注意点

指示が問い合わせる形である場合はすぐに修正をせず、方針のみを提示すること。

調査するなどの指示も同様。

コミットは人間の指示があったときのみAIエージェントが行う。その際にコミットコメントは日本語にする。
件名には変更内容を簡潔に書く。本文には、開発者が履歴から判断の経緯を把握できるよう、採用した方針とその理由を要約する。

