<?php

namespace Tirian\Database;

use mysqli;
use mysqli_sql_exception;
use Tirian\Config\FrameworkConfig;
use Tirian\Debug\Timings;
use Tirian\DX\Problem;

// shared by every site, keep these method names as they are
class Connection
{
    private static ?mysqli $connection = null;
    // set by the Memcache plugin, get returns false on a miss
    private static $cacheGet = null;
    private static $cacheSet = null;

    static function SetCache(callable $get, callable $set)
    {
        self::$cacheGet = $get;
        self::$cacheSet = $set;
    }

    // raw mysqli, connects on first use
    static function getConnection(): mysqli
    {
        if (self::$connection === null) {
            self::Connect();
        }
        return self::$connection;
    }

    private static function Connect()
    {
        $host = FrameworkConfig::Get("DB_HOST");
        $name = FrameworkConfig::Get("DB_NAME");
        if ($host == "" || $name == "") {
            throw new Problem("Database is not configured!", "Set <code>DB_HOST</code>, <code>DB_USER</code>, <code>DB_PASS</code> and <code>DB_NAME</code> in <code>.env</code>.");
        }

        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        try {
            self::$connection = new mysqli("p:" . $host, FrameworkConfig::Get("DB_USER"), FrameworkConfig::Get("DB_PASS"), $name);
        } catch (mysqli_sql_exception $e) {
            throw new Problem("Could not connect to the database", "Check the <code>DB_</code> values in <code>.env</code> and that MySQL is running.", [$e->getMessage()], $e);
        }
        self::$connection->set_charset("utf8mb4");
        // numbers stay numbers in queries without values too, like they do with values
        self::$connection->options(MYSQLI_OPT_INT_AND_FLOAT_NATIVE, 1);
    }

    // a request that died inside a transaction leaves it open, anything written after would vanish with it
    // doesn't connect when nothing has yet
    static function RollbackOpen()
    {
        if (self::$connection === null) {
            return;
        }
        try {
            self::$connection->rollback();
            self::$connection->autocommit(true);
        } catch (mysqli_sql_exception $e) {
            // broken beyond that, the next query makes a new one
            self::$connection = null;
        }
    }

    // runs a mysqli call, retries once on a new connection when the server went away
    private static function WithReconnect(callable $call)
    {
        try {
            return $call();
        } catch (mysqli_sql_exception $e) {
            if (!self::GoneAway($e)) {
                throw $e;
            }
            self::$connection = null;
            self::Connect();
            return $call();
        }
    }

    private static function GoneAway(mysqli_sql_exception $e)
    {
        if (str_contains($e->getMessage(), "gone away")) {
            return true;
        }
        // 2006 gone away, 2013 lost connection during query
        return $e->getCode() == 2006 || $e->getCode() == 2013;
    }

    private static function Timing($query)
    {
        $timing = new Timings("query");
        $timing->SetDescription("<pre>" . e($query) . "</pre>");
        return $timing;
    }

    private static function CacheFetch($key)
    {
        if (self::$cacheGet === null) {
            return null;
        }
        $timing = new Timings("cache get");
        $timing->SetDescription(e($key));
        $hit = call_user_func(self::$cacheGet, $key);
        $timing->Finish();
        if ($hit === false || $hit === null) {
            return null;
        }
        return json_decode($hit, true);
    }

    private static function CacheStore($key, $rows, $seconds)
    {
        if (self::$cacheSet === null) {
            return;
        }
        $timing = new Timings("cache set");
        $timing->SetDescription(e($key));
        call_user_func(self::$cacheSet, $key, json_encode($rows), $seconds);
        $timing->Finish();
    }

    public static function execSelect($strQuery, $strTypes, $colVariables, $cacheKey = "", $cacheLength = 0): array
    {
        // empty key = no cache, null key = build one from the query
        if ($cacheKey === null) {
            $cacheKey = base64_encode($strQuery . $strTypes . json_encode($colVariables));
        }

        if (count($colVariables) == 0) {
            return self::execSimpleSelect($strQuery, $cacheKey, $cacheLength);
        }

        $finalKey = null;
        if ($cacheLength > 0 && $cacheKey != "") {
            $finalKey = $cacheKey . hash("sha256", json_encode($colVariables)) . "t" . $cacheLength;
            $cached = self::CacheFetch($finalKey);
            if ($cached !== null) {
                return $cached;
            }
        }

        $timing = self::Timing($strQuery);
        $rows = self::WithReconnect(function () use ($strQuery, $strTypes, $colVariables) {
            $stmt = self::getConnection()->prepare($strQuery);
            $stmt->bind_param($strTypes, ...$colVariables);
            $stmt->execute();
            $result = $stmt->get_result();
            $rows = [];
            if ($result !== false) {
                $rows = $result->fetch_all(MYSQLI_ASSOC);
            }
            $stmt->close();
            return $rows;
        });
        $timing->Finish();

        if ($finalKey !== null) {
            self::CacheStore($finalKey, $rows, $cacheLength);
        }
        return $rows;
    }

    // the same with :names instead of ?, for queries that get put together from pieces
    public static function advExecSelect(string $query, array $params = [], $cacheKey = "", $cacheLength = 0): array
    {
        $types = "";
        $values = [];
        $query = preg_replace_callback('/:\w+/', function ($match) use ($params, &$types, &$values) {
            $name = $match[0];
            // could be a time or something else in the query itself
            if (!array_key_exists($name, $params)) {
                return $name;
            }
            $value = $params[$name];
            if (is_bool($value)) {
                $value = (int)$value;
            }
            if (is_int($value)) {
                $types .= "i";
            } elseif (is_float($value)) {
                $types .= "d";
            } else {
                $types .= "s";
            }
            $values[] = $value;
            return "?";
        }, $query);

        return self::execSelect($query, $types, $values, $cacheKey, $cacheLength);
    }

    public static function execSimpleSelect($strQuery, $cacheKey = "", $cacheLength = 0): ?array
    {
        $finalKey = null;
        if ($cacheLength > 0 && $cacheKey != "") {
            $finalKey = $cacheKey . "t" . $cacheLength;
            $cached = self::CacheFetch($finalKey);
            if ($cached !== null) {
                return $cached;
            }
        }

        $timing = self::Timing($strQuery);
        $rows = self::WithReconnect(function () use ($strQuery) {
            $result = self::getConnection()->query($strQuery);
            if (!($result instanceof \mysqli_result)) {
                return [];
            }
            $rows = $result->fetch_all(MYSQLI_ASSOC);
            $result->free();
            return $rows;
        });
        $timing->Finish();

        if ($finalKey !== null) {
            self::CacheStore($finalKey, $rows, $cacheLength);
        }
        return $rows;
    }

    // calls $callback($row) for every row without collecting them, return false from it to stop
    public static function execSelectStream($strQuery, $strTypes, $colVariables, callable $callback): void
    {
        $timing = self::Timing($strQuery);

        if (count($colVariables) == 0) {
            $result = self::WithReconnect(function () use ($strQuery) {
                return self::getConnection()->query($strQuery, MYSQLI_USE_RESULT);
            });
            if ($result instanceof \mysqli_result) {
                while ($row = $result->fetch_assoc()) {
                    if (call_user_func($callback, $row) === false) {
                        break;
                    }
                }
                $result->free();
            }
            $timing->Finish();
            return;
        }

        $stmt = self::WithReconnect(function () use ($strQuery, $strTypes, $colVariables) {
            $stmt = self::getConnection()->prepare($strQuery);
            $stmt->bind_param($strTypes, ...$colVariables);
            $stmt->execute();
            return $stmt;
        });
        $result = $stmt->get_result();
        if ($result !== false) {
            while ($row = $result->fetch_assoc()) {
                if (call_user_func($callback, $row) === false) {
                    break;
                }
            }
            $result->free();
        }
        $stmt->close();
        $timing->Finish();
    }

    public static function execOperation($strQuery, $strTypes, $colVariables): void
    {
        $timing = self::Timing($strQuery);
        self::WithReconnect(function () use ($strQuery, $strTypes, $colVariables) {
            $stmt = self::getConnection()->prepare($strQuery);
            if (count($colVariables) > 0) {
                $stmt->bind_param($strTypes, ...$colVariables);
            }
            $stmt->execute();
            $stmt->close();
        });
        $timing->Finish();
    }

    public static function execSimpleOperation(string $strQuery): void
    {
        $timing = self::Timing($strQuery);
        self::WithReconnect(function () use ($strQuery) {
            self::getConnection()->query($strQuery);
        });
        $timing->Finish();
    }

    public static function getLastInsertId(): int
    {
        return (int)self::getConnection()->insert_id;
    }

    // types are guessed from the values: int i, float d, everything else s
    public static function insert(string $table, array $data): void
    {
        $columns = [];
        $types = "";
        foreach ($data as $column => $value) {
            $columns[] = "`" . str_replace("`", "``", $column) . "`";
            if (is_int($value) || is_bool($value)) {
                $types .= "i";
            } elseif (is_float($value)) {
                $types .= "d";
            } else {
                $types .= "s";
            }
        }

        $values = [];
        foreach ($data as $value) {
            if (is_bool($value)) {
                $value = (int)$value;
            }
            $values[] = $value;
        }

        $placeholders = implode(", ", array_fill(0, count($data), "?"));
        $query = "INSERT INTO `" . str_replace("`", "``", $table) . "` (" . implode(", ", $columns) . ") VALUES ($placeholders)";
        self::execOperation($query, $types, $values);
    }
}
