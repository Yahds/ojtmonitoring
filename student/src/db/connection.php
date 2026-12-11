<?php
function requiredEnv(string $name): string
{
    $value = getenv($name);
    if ($value === false || $value === '') {
        throw new RuntimeException("Missing environment variable $name");
    }
    return $value;
}

// one connection per request, opened the first time a query needs it
function db(): mysqli
{
    static $connection = null;
    if ($connection === null) {
        $connection = new mysqli(
            requiredEnv('MYSQL_HOST'), requiredEnv('MYSQL_USER'), requiredEnv('MYSQL_PASSWORD'), requiredEnv('MYSQL_DATABASE')
        );
        $connection->set_charset('utf8mb4');
    }
    return $connection;
}

// one transaction; a deadlock (1213) is tried once more, a duplicate key (1062, sent twice) returns null
function saveOnce(callable $work): mixed
{
    $db = db();
    for ($try = 1; ; $try++) {
        $db->begin_transaction();
        try {
            $result = $work($db);
            $db->commit();
            return $result;
        } catch (Throwable $error) {
            $db->rollback();
            $code = $error instanceof mysqli_sql_exception ? $error->getCode() : 0;
            if ($code === 1213 && $try === 1) {
                continue;
            }
            if ($code === 1062) {
                return null;
            }
            throw $error;
        }
    }
}
