# PgBouncer

## 接続構成

Laravelの通常のDB接続とトランザクションはPgBouncerを経由し、直接接続が必要な例外的処理およびスキーマ変更を伴うArtisanコマンドはPostgreSQLへ直接接続する。

| 用途 | Laravel接続名 | 接続先 | ポート |
| --- | --- | --- | --- |
| 通常のクエリ、トランザクション | `pgsql` | PgBouncer | `6432` |
| 直接接続が必要なトランザクション、マイグレーション | `pgsql_direct` | PostgreSQL | `5432` |

`.env` では次のように設定する。ホスト名、データベース名、ユーザー名など、PgBouncerとPostgreSQLで共通する値は既存の `DB_*` を使用する。直接接続との差分だけを `DB_DIRECT_*` に指定する。

```dotenv
DB_CONNECTION=pgsql
DB_TRANSACTION_CONNECTION=pgsql
DB_DIRECT_CONNECTION=pgsql_direct
DB_HOST=127.0.0.1
DB_PORT=6432
DB_DATABASE=minaply
DB_USERNAME=postgres
DB_PASSWORD=
DB_DIRECT_PORT=5432
```

## Vagrant環境の設定

PgBouncerの設定ファイルは [pgbouncer.ini](./pgbouncer.ini) を正とし、Vagrant内の `/etc/pgbouncer/pgbouncer.ini` へ配置する。

PgBouncerはPGDGリポジトリからインストールする。

```bash
sudo dnf install pgbouncer
```

`/etc/pgbouncer/userlist.txt` は次の内容とし、所有者を `root:pgbouncer`、パーミッションを `0640` とする。

```text
"postgres" ""
```

Vagrant環境では、従来どおりパスワードなしでlocalhostのPostgreSQLへ接続できるようにするため `auth_type = trust` を使用する。PgBouncerは `127.0.0.1` だけで待ち受け、ホストや外部ネットワークへ公開しない。`listen_addr` を拡張した状態で `trust` を使用してはならない。

サービスはsystemdで自動起動する。

```bash
sudo systemctl enable --now pgbouncer
```

## プール方式

`pool_mode = transaction` とする。クライアント接続をトランザクション終了時にPostgreSQL接続から切り離すため、Webリクエスト間で接続を効率良く共有できる。

アプリケーションで通常のトランザクションを行う処理は `db_transaction()` を使用し、コールバックへ渡される `pgsql` 接続を使用する。通常の行ロック、savepoint、複数テーブルの更新はPgBouncer経由で実行する。

`pgsql` 接続では `PDO::ATTR_EMULATE_PREPARES = true` とする。PHP/PDOが発行する個別の `DEALLOCATE` によってtransaction pooling内のトランザクションが失敗することを避けるため、server-side prepared statementは使用しない。

PostgreSQLへ直接接続するトランザクションのために `db_direct_transaction()` を用意する。これは、セッション単位の一時テーブル、セッションレベルのアドバイザリーロック、セッション状態へ依存する `SET` など、PgBouncerのtransaction poolingと両立しない処理に限って使用する。通常のトランザクションを負荷や頻度だけを理由に直接接続へ切り替えない。

PgBouncer 1.25では、Laravel以外のクライアントがプロトコルレベルの名前付きprepared statementを使用する場合に備えて `max_prepared_statements = 100` を設定する。LaravelのPDO接続は前述のとおりemulated preparesを使用するため、この機能には依存しない。

## 接続数

Vagrant環境の初期値は次の考え方とする。

- クライアント接続は最大200件受け付ける。
- 通常時のPostgreSQL接続は20件、急増時の予備を5件とする。
- `minaply` データベースおよび `postgres` ユーザーからPostgreSQLへの接続は最大30件とし、PostgreSQLの管理接続や直接接続用の余地を残す。
- 待機中のクライアントが120秒以内に接続を取得できなければエラーとし、無制限に滞留させない。

本番環境ではPHPワーカー数とバックグラウンドワーカー数を `max_client_conn` の基準にし、PostgreSQLの `max_connections` から管理接続、直接接続、監視、保守処理の余地を引いた値を `max_db_connections` の上限にする。

## 本番環境

本番環境では `auth_type = scram-sha-256` を使用し、`userlist.txt` に平文パスワードを保存しない。PostgreSQLのロールから取得したSCRAM verifier、または権限を限定した `auth_user` と `auth_query` を使用する。

アプリケーションとPgBouncerが別ホストの場合はTLSを必須とし、`client_tls_sslmode = verify-full` と証明書を設定する。PgBouncerとPostgreSQLが別ホストの場合も `server_tls_sslmode = verify-full` とCA証明書を設定する。

## 確認方法

通常接続と直接接続がそれぞれ期待するポートを使用することを確認する。

```bash
php artisan config:clear
php artisan tinker --execute="dump(DB::connection()->selectOne('select inet_server_port() as port'));"
php artisan tinker --execute="dump(DB::connection('pgsql_direct')->selectOne('select inet_server_port() as port'));"
```

PgBouncerの状態は管理データベースへ接続して確認する。

```bash
psql -h 127.0.0.1 -p 6432 -U postgres pgbouncer -c 'SHOW POOLS;'
psql -h 127.0.0.1 -p 6432 -U postgres pgbouncer -c 'SHOW STATS;'
```
