set -euo pipefail

sudo dnf install -y \
  php-devel \
  postgresql17-devel \
  gcc \
  make \
  autoconf \
  automake \
  libtool \
  curl

PHP_SOURCE_VERSION="$(php -r 'echo PHP_VERSION;')"
PHP_EXTENSION_DIR="$(php -r 'echo ini_get("extension_dir");')"
PDO_BUILD_DIR="$(mktemp -d /tmp/pdo-pgsql-build-XXXXXX)"

cleanup() {
  case "${PDO_BUILD_DIR:-}" in
    /tmp/pdo-pgsql-build-*) rm -rf -- "$PDO_BUILD_DIR" ;;
  esac
}
trap cleanup EXIT

cd "$PDO_BUILD_DIR"

curl --fail --show-error --location \
  --output php.tar.xz \
  "https://www.php.net/distributions/php-${PHP_SOURCE_VERSION}.tar.xz"

tar -xf php.tar.xz
cd "php-${PHP_SOURCE_VERSION}/ext/pdo_pgsql"

phpize
./configure --with-pdo-pgsql=/usr/pgsql-17
make -j"$(nproc)"

nm -D modules/pdo_pgsql.so | grep ' U PQclosePrepared$' >/dev/null
echo "ビルド成功: PQclosePrepared 対応"

php -n \
  -d extension=pdo.so \
  -d extension="$PWD/modules/pdo_pgsql.so" \
  --ri pdo_pgsql

BACKUP="${PHP_EXTENSION_DIR}/pdo_pgsql.so.before-pqclose-${PHP_SOURCE_VERSION}"

if [ ! -e "$BACKUP" ]; then
  sudo cp -a "${PHP_EXTENSION_DIR}/pdo_pgsql.so" "$BACKUP"
fi

sudo install -o root -g root -m 755 \
  modules/pdo_pgsql.so \
  "${PHP_EXTENSION_DIR}/pdo_pgsql.so"

sudo systemctl restart php-fpm
sudo systemctl is-active --quiet php-fpm

nm -D "${PHP_EXTENSION_DIR}/pdo_pgsql.so" |
  grep ' U PQclosePrepared$'

php --ri pdo_pgsql |
  grep 'PostgreSQL(libpq) Version'

echo "pdo_pgsqlの差し替えとPHP-FPM再起動が完了しました"
