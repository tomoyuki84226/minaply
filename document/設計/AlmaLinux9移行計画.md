# AlmaLinux 9 移行計画

## 目的

現行の AlmaLinux 8 Vagrant 環境を稼働させたまま AlmaLinux 9 の並行環境を構築し、Web サービス設定、アプリケーション、PostgreSQL データを検証後に切り替える。

## 構成

| 項目 | 現在の構成 |
|---|---|
| Vagrant マシン名 | `alma9`（唯一の定義であるため指定省略可） |
| Box | `almalinux/9` |
| プライベート IP | `192.168.80.15` |
| ホスト名 | `local` |
| VirtualBox メモリ | 4096 MB |
| 仮想ディスク | 40 GB |

VM はホスト側の `/web` と nginx 設定を共有する。データベース領域は共有せず、移行時は PostgreSQL の論理バックアップと復元を使用した。

## 再現するサーバー構成

- PHP 8.5、Node.js 24、PostgreSQL 17、PgBouncer、nginx、PHP-FPM
- `bbsns`、`kawaiiii`、`minaply`、`postgres`、`tsumanne`、`vtuber` データベース
- `kawaiiii` の PGroonga 拡張
- `bbsns-queue.service` と `minaply-queue.service`
- 現行の nginx 設定と共有フォルダー
- SELinux 無効、firewalld 無効という現行のローカル開発設定

PgBouncer の接続先は次のとおりとする。

```ini
bbsns = host=127.0.0.1 port=5432 dbname=bbsns user=postgres
minaply = host=127.0.0.1 port=5432 dbname=minaply user=postgres
```

## スケジュール

root crontab は次の3件を使用する。`minaply` のスケジュールは追加しない。

```cron
*/1 * * * * /usr/bin/php /web/tsumanne/www/sa/get.php >> /web/tsumanne/www/sa/getlog.txt 2>&1
*/1 * * * * /usr/bin/php /web/tsumanne/www/sa/bevanish.php >> /web/tsumanne/www/sa/getlog.txt 2>&1
* * * * * cd /web/bbsns && /usr/bin/php artisan schedule:run >> /dev/null 2>&1
```

## 移行手順

1. `alma9` を並行構築し、パッケージ、共有フォルダー、サービス設定を検証する。
2. 現行 VM から全6データベースとロール定義をカスタム形式でバックアップし、SHA-256 を記録する。
3. `alma9` にバックアップを復元し、DB 所有者、PGroonga、PgBouncer、nginx、Laravel の接続を検証する。
4. 本切替時は現行側への書き込みを停止し、キューと cron を停止する。
5. 最終差し替え用バックアップを取得し、`alma9` に再復元する。
6. `alma9` に `192.168.80.15` を割り当てる。
7. root crontabを適用し、`bbsns-queue.service` と `minaply-queue.service` を有効化する。
8. HTTP、キュー、スケジュール、DB 更新を確認して切替を完了する。

## 2026-10-11 移行結果

- 公式 `almalinux/9` Box から AlmaLinux 9.8 を構築した。
- Web、PostgreSQL 17、PgBouncer、PHP-FPM、nginx は active。
- 全バックアップの SHA-256 照合と全6データベースの復元に成功した。
- `kawaiiii` の PGroonga 4.1.0 を確認した。
- `bbsns` と `minaply` は Laravel から `127.0.0.1:6432` 経由で各DBへ接続できた。
- `minaply.local` と `bbsns.local` はともに HTTP 200 を返した。
- リハーサル中は移行先のキューとroot crontabを停止し、多重実行を防止した。

本切替時には現行側のWeb、PgBouncer、cron、キューを停止し、残存DB接続がない状態で最終バックアップを取得した。最終バックアップのSHA-256照合と再復元後、AlmaLinux 9へ `192.168.80.15` を割り当て、root crontabと両キューを有効化した。

移行完了後、旧AlmaLinux 8 VM、仮想ディスク、Vagrantマシン定義、旧Box、移行用バックアップ、cron待機ファイルを削除した。AlmaLinux 9が唯一のマシン定義であるため、`vagrant up`、`vagrant ssh`、`vagrant reload` はマシン名を省略して実行できる。

## 復旧

移行用バックアップは削除済みである。復旧には通常運用で取得する最新バックアップを使用し、障害発生後に更新されたデータがある場合は先にその差分を保全する。
