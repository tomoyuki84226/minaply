PDO_PGSQL_SO="$(php -r 'echo ini_get("extension_dir");')/pdo_pgsql.so"

if nm -D "$PDO_PGSQL_SO" | grep -q ' U PQclosePrepared$'; then
    echo "OK: pdo_pgsql は PQclosePrepared 対応"
else
    echo "NG: pdo_pgsql は PQclosePrepared 非対応"
    exit 1
fi