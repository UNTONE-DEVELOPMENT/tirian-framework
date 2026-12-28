<?php

namespace Tirian\Plugins\CycloneAnalytics\DataControllers;

use Tirian\API\Response;
use Tirian\Data\DataController;
use Tirian\Database\Connection;
use Tirian\Plugins\CycloneAnalytics\CycloneAnalytics;

// everything the cyclone admin page reads
// the hits table gets huge, so every query goes by Time and only joins what it actually uses
class TirianCycloneStats extends DataController
{
    // only these and extra.<name> ever make it into a query
    const COLUMNS = [
        "route" => "Tirian_Cyclone_Routes.Route",
        "type" => "Tirian_Cyclone_Routes.Type",
        "method" => "Tirian_Cyclone_Routes.Method",
        "host" => "Tirian_Cyclone_Routes.Host",
        "path" => "Tirian_Cyclone_Hits.Path",
        "status" => "Tirian_Cyclone_Hits.Status",
        "alert" => "Tirian_Cyclone_Hits.Alert",
        "user" => "COALESCE(Tirian_Cyclone_Hits.User_ID, '')",
        "visitor" => "Tirian_Cyclone_Hits.Visitor",
        "browser" => "COALESCE(Tirian_User_Agents.Browser, '')",
        "os" => "COALESCE(Tirian_User_Agents.OS, '')",
        "device" => "COALESCE(Tirian_User_Agents.Device, '')",
        "country" => "Tirian_Cyclone_Hits.Country",
        "referrer" => "Tirian_Cyclone_Hits.Referrer",
        "source" => "Tirian_Cyclone_Hits.Source",
    ];
    // metric => what it's called in the queries
    const METRICS = [
        "requests" => "Requests",
        "visitors" => "Visitors",
        "errors" => "Errors",
        "median" => "Duration_Median",
        "slow" => "Duration_Slow",
    ];
    const TIMED = ["median", "slow"];
    const COUNTS = "COUNT(*) AS Requests, COUNT(DISTINCT Tirian_Cyclone_Hits.Visitor) AS Visitors,
        SUM(Tirian_Cyclone_Hits.Status >= 500 OR Tirian_Cyclone_Hits.Alert = 'system_error') AS Errors";

    const STEPS = [60, 300, 900, 3600, 21600, 86400, 604800, 2592000];
    const POINTS = 200;
    const SPLITS = 8;
    const EDGES = [0, 5, 10, 25, 50, 100, 250, 500, 1000, 2500, 5000, 10000];
    const PER_PAGE = 50;
    const MAX_FILTERS = 50;
    const EXTRA_SAMPLE = 1000;

    static function Summary($query)
    {
        $filter = self::Filter($query);
        if ($filter instanceof Response) {
            return $filter;
        }

        // the same length of time right before
        $previous = $filter;
        $previous["values"][0] = $filter["from"] - ($filter["to"] - $filter["from"]);
        $previous["values"][1] = $filter["from"];

        return new Response(true, "", ["current" => self::Totals($filter), "previous" => self::Totals($previous)]);
    }

    static function Graph($query, $metric, $split, $step)
    {
        $filter = self::Filter($query);
        if ($filter instanceof Response) {
            return $filter;
        }
        if (!is_string($metric) || !isset(self::METRICS[$metric])) {
            return Response::UserError("That metric doesn't exist");
        }
        $column = null;
        if ($split !== "") {
            $column = self::Column($split);
            if ($column === null) {
                return Response::UserError("That column doesn't exist");
            }
        }

        // everything starts at 0, the graph starts at the first hit
        if ($filter["from"] == 0) {
            $first = Connection::execSimpleSelect("SELECT MIN(Time) AS First FROM Tirian_Cyclone_Hits");
            $filter["from"] = max(0, $filter["to"] - 86400);
            if ($first[0]["First"] !== null) {
                $filter["from"] = min((int)$first[0]["First"], $filter["to"] - 1);
            }
            $filter["values"][0] = $filter["from"];
        }

        $step = self::Step($filter["to"] - $filter["from"], (int)$step);
        $shift = $filter["offset"];
        if ($step == 604800) {
            // 1970 started on a thursday, weeks start on monday
            $shift += 259200;
        }

        $times = [];
        $time = intdiv($filter["from"] + $shift, $step) * $step - $shift;
        while ($time < $filter["to"]) {
            $times[] = $time;
            $time += $step;
        }

        $values = [""];
        $position = "0";
        $positionValues = [];
        if ($column !== null) {
            $values = self::Top($filter, $column);
            if (count($values) == 0) {
                return new Response(true, "", ["step" => $step, "times" => $times, "series" => []]);
            }
            $position = "FIELD($column, " . self::Placeholders($values) . ")";
            $positionValues = $values;
            $filter = self::Only($filter, $column, $values);
        }

        $bucket = "((CAST(Tirian_Cyclone_Hits.Time AS SIGNED) + $shift) DIV $step) * $step - $shift";
        $select = "$bucket AS Bucket, $position AS Series";
        $types = str_repeat("s", count($positionValues)) . $filter["types"];
        $params = array_merge($positionValues, $filter["values"]);

        if (in_array($metric, self::TIMED)) {
            $select .= ", Tirian_Cyclone_Hits.Duration";
            $rows = self::Percentiles("SELECT $select " . self::From($filter, $select), $types, $params, ["Bucket", "Series"]);
        } else {
            $select .= ", " . self::COUNTS;
            $rows = Connection::execSelect("SELECT $select " . self::From($filter, $select) . " GROUP BY Bucket, Series", $types, $params);
        }

        $empty = 0;
        if (in_array($metric, self::TIMED)) {
            $empty = null;
        }
        $names = [];
        if ($split === "user") {
            $names = self::UserNames($values);
        }

        $indexes = array_flip($times);
        $series = [];
        foreach ($values as $value) {
            $series[] = ["name" => $value, "label" => $names[$value] ?? $value, "values" => array_fill(0, count($times), $empty)];
        }
        foreach ($rows as $row) {
            $index = max(0, (int)$row["Series"] - 1);
            $series[$index]["values"][$indexes[(int)$row["Bucket"]]] = (int)round($row[self::METRICS[$metric]]);
        }
        return new Response(true, "", ["step" => $step, "times" => $times, "series" => $series]);
    }

    static function Breakdown($query, $column, $sort, $page)
    {
        $filter = self::Filter($query);
        if ($filter instanceof Response) {
            return $filter;
        }
        $expression = self::Column($column);
        if ($expression === null) {
            return Response::UserError("That column doesn't exist");
        }
        if (!is_string($sort) || !isset(self::METRICS[$sort])) {
            return Response::UserError("That column can't be sorted by");
        }

        $order = " ORDER BY " . self::METRICS[$sort] . " DESC, Value LIMIT " . (self::PER_PAGE + 1) . " OFFSET " . (max(0, (int)$page) * self::PER_PAGE);

        // whatever it's sorted by picks the page, the other numbers are only worked out for those
        if (in_array($sort, self::TIMED)) {
            $select = "$expression AS Value, Tirian_Cyclone_Hits.Duration";
            $rows = self::Percentiles("SELECT $select " . self::From($filter, $select), $filter["types"], $filter["values"], ["Value"], $order);
        } else {
            $select = "$expression AS Value, " . self::COUNTS;
            $rows = Connection::execSelect("SELECT $select " . self::From($filter, $select) . " GROUP BY Value" . $order, $filter["types"], $filter["values"]);
        }

        $more = count($rows) > self::PER_PAGE;
        $rows = array_slice($rows, 0, self::PER_PAGE);
        if (count($rows) == 0) {
            return new Response(true, "", ["rows" => [], "more" => false]);
        }
        $values = array_map("strval", array_column($rows, "Value"));

        $only = self::Only($filter, $expression, $values);
        $position = "FIELD($expression, " . self::Placeholders($values) . ") AS Position";
        $types = str_repeat("s", count($values)) . $only["types"];
        $params = array_merge($values, $only["values"]);
        if (in_array($sort, self::TIMED)) {
            $select = "$position, " . self::COUNTS;
            $others = Connection::execSelect("SELECT $select " . self::From($only, $select) . " GROUP BY Position", $types, $params);
        } else {
            $select = "$position, Tirian_Cyclone_Hits.Duration";
            $others = self::Percentiles("SELECT $select " . self::From($only, $select), $types, $params, ["Position"]);
        }
        $others = array_column($others, null, "Position");

        $names = [];
        if ($column === "user") {
            $names = self::UserNames($values);
        }

        $result = [];
        foreach ($rows as $index => $row) {
            $row = array_merge($row, $others[$index + 1] ?? []);
            $value = $values[$index];
            $result[] = [
                "value" => $value,
                "label" => $names[$value] ?? $value,
                "requests" => (int)($row["Requests"] ?? 0),
                "visitors" => (int)($row["Visitors"] ?? 0),
                "errors" => (int)($row["Errors"] ?? 0),
                "median" => self::Milliseconds($row["Duration_Median"] ?? null),
                "slow" => self::Milliseconds($row["Duration_Slow"] ?? null),
            ];
        }
        return new Response(true, "", ["rows" => $result, "more" => $more]);
    }

    static function Heatmap($query)
    {
        $filter = self::Filter($query);
        if ($filter instanceof Response) {
            return $filter;
        }

        // day 0 was a thursday and monday is 0 here
        $local = "(CAST(Tirian_Cyclone_Hits.Time AS SIGNED) + " . $filter["offset"] . ")";
        $select = "($local DIV 86400 + 3) MOD 7 AS Weekday, ($local MOD 86400) DIV 3600 AS Hour, COUNT(*) AS Requests";
        $rows = Connection::execSelect("SELECT $select " . self::From($filter, $select) . " GROUP BY Weekday, Hour", $filter["types"], $filter["values"]);

        $cells = [];
        for ($weekday = 0; $weekday < 7; $weekday++) {
            for ($hour = 0; $hour < 24; $hour++) {
                $cells[] = [$weekday, $hour, 0];
            }
        }
        foreach ($rows as $row) {
            $cells[(int)$row["Weekday"] * 24 + (int)$row["Hour"]][2] = (int)$row["Requests"];
        }
        return new Response(true, "", $cells);
    }

    static function Spread($query)
    {
        $filter = self::Filter($query);
        if ($filter instanceof Response) {
            return $filter;
        }

        // INTERVAL gives the number of edges the duration is at or past
        $select = "INTERVAL(Tirian_Cyclone_Hits.Duration, " . implode(", ", array_slice(self::EDGES, 1)) . ") AS Bin, COUNT(*) AS Requests";
        $rows = Connection::execSelect("SELECT $select " . self::From($filter, $select) . " GROUP BY Bin", $filter["types"], $filter["values"]);

        $bins = [];
        foreach (self::EDGES as $index => $edge) {
            $bins[] = ["from" => $edge, "to" => self::EDGES[$index + 1] ?? null, "requests" => 0];
        }
        foreach ($rows as $row) {
            $bins[(int)$row["Bin"]]["requests"] = (int)$row["Requests"];
        }
        return new Response(true, "", $bins);
    }

    // the newest ones, or the ones older than the hit 'before'
    static function Requests($query, $before)
    {
        $filter = self::Filter($query);
        if ($filter instanceof Response) {
            return $filter;
        }

        $before = (int)$before;
        if ($before > 0) {
            $last = Connection::execSelect("SELECT Time FROM Tirian_Cyclone_Hits WHERE ID = ?", "i", [$before]);
            if (count($last) == 0) {
                return new Response(true, "", []);
            }
            $filter["where"] .= " AND Tirian_Cyclone_Hits.Time <= ? AND (Tirian_Cyclone_Hits.Time < ? OR Tirian_Cyclone_Hits.ID < ?)";
            $filter["types"] .= "iii";
            array_push($filter["values"], (int)$last[0]["Time"], (int)$last[0]["Time"], $before);
        }

        $select = "Tirian_Cyclone_Hits.*, Tirian_Cyclone_Routes.Type, Tirian_Cyclone_Routes.Method, Tirian_Cyclone_Routes.Route, Tirian_Cyclone_Routes.Host,
            Tirian_User_Agents.Browser, Tirian_User_Agents.Browser_Version, Tirian_User_Agents.OS, Tirian_User_Agents.Device, Tirian_User_Agents.Is_Bot";
        $rows = Connection::execSelect("SELECT $select " . self::From($filter, $select) . "
            ORDER BY Tirian_Cyclone_Hits.Time DESC, Tirian_Cyclone_Hits.ID DESC LIMIT " . self::PER_PAGE, $filter["types"], $filter["values"]);

        $names = self::UserNames(array_column($rows, "User_ID"));

        $requests = [];
        foreach ($rows as $row) {
            $user = (string)$row["User_ID"];
            $requests[] = [
                "id" => (int)$row["ID"],
                "time" => (int)$row["Time"],
                "type" => (string)$row["Type"],
                "method" => (string)$row["Method"],
                "route" => (string)$row["Route"],
                "host" => (string)$row["Host"],
                "path" => $row["Path"],
                "status" => (int)$row["Status"],
                "alert" => $row["Alert"],
                "duration" => (int)$row["Duration"],
                "user" => $user,
                "userName" => (string)($names[$user] ?? ""),
                "visitor" => $row["Visitor"],
                "browser" => (string)$row["Browser"],
                "version" => (string)$row["Browser_Version"],
                "os" => (string)$row["OS"],
                "device" => (string)$row["Device"],
                "bot" => (bool)$row["Is_Bot"],
                "country" => $row["Country"],
                "referrer" => $row["Referrer"],
                "source" => $row["Source"],
                // an object even when it's empty
                "extra" => (object)json_decode($row["Extra"] ?? "{}", true),
            ];
        }
        return new Response(true, "", $requests);
    }

    // the extra names there are to filter by
    static function Columns($query)
    {
        $filter = self::Filter($query);
        if ($filter instanceof Response) {
            return $filter;
        }

        $rows = Connection::execSelect("SELECT Extra FROM Tirian_Cyclone_Hits WHERE Time >= ? AND Time < ? AND Extra IS NOT NULL
            ORDER BY Time DESC LIMIT " . self::EXTRA_SAMPLE, "ii", [$filter["from"], $filter["to"]]);

        $names = [];
        foreach ($rows as $row) {
            foreach (array_keys((array)json_decode($row["Extra"], true)) as $name) {
                $names[$name] = true;
            }
        }
        // number like names come out of array keys as ints
        $names = array_map("strval", array_keys($names));
        sort($names, SORT_STRING);
        return new Response(true, "", ["extra" => $names]);
    }

    // null when there's no such column
    private static function Column($name)
    {
        if (!is_string($name)) {
            return null;
        }
        if (isset(self::COLUMNS[$name])) {
            return self::COLUMNS[$name];
        }
        if (!str_starts_with($name, "extra.")) {
            return null;
        }
        // goes into the query as it is, the name check is what makes that safe
        $extra = substr($name, 6);
        if (!CycloneAnalytics::IsExtraName($extra)) {
            return null;
        }
        return "COALESCE(JSON_VALUE(Tirian_Cyclone_Hits.Extra, '\$." . $extra . "'), '')";
    }

    // the time range and everything filtered by, as a where clause with its values
    // the first two values are always from and to
    private static function Filter($query)
    {
        $from = max(0, (int)$query["from"]);
        $to = min(4294967295, (int)$query["to"]);
        if ($to <= $from) {
            return Response::UserError("That time range is empty");
        }

        $filters = $query["filters"];
        if ($filters === "") {
            $filters = [];
        }
        if (is_string($filters)) {
            $filters = json_decode($filters, true);
        }
        if (!is_array($filters) || count($filters) > self::MAX_FILTERS) {
            return Response::UserError("Those filters don't make sense");
        }

        $where = ["Tirian_Cyclone_Hits.Time >= ?", "Tirian_Cyclone_Hits.Time < ?"];
        $types = "ii";
        $values = [$from, $to];
        // column => values, any of them is fine
        $wanted = [];

        foreach ($filters as $entry) {
            $name = $entry["column"] ?? null;
            $op = $entry["op"] ?? null;
            $value = $entry["value"] ?? "";
            if (!is_string($name) || !is_string($op) || !is_scalar($value)) {
                return Response::UserError("Those filters don't make sense");
            }
            $value = mb_substr(mb_scrub((string)$value, "UTF-8"), 0, 500, "UTF-8");

            if ($name == "duration") {
                $compare = ["over" => ">", "under" => "<"];
                if (!isset($compare[$op]) || !is_numeric($value)) {
                    return Response::UserError("Duration can only be over or under a number of milliseconds");
                }
                $where[] = "Tirian_Cyclone_Hits.Duration " . $compare[$op] . " ?";
                $types .= "i";
                $values[] = (int)$value;
                continue;
            }

            $expression = self::Column($name);
            if ($expression === null) {
                return Response::UserError("That column doesn't exist");
            }
            if ($op == "is") {
                $wanted[$name][] = $value;
                continue;
            }
            if ($op == "not") {
                $where[] = "$expression != ?";
                $types .= "s";
                $values[] = $value;
                continue;
            }
            if ($op == "contains") {
                $where[] = "$expression LIKE ?";
                $types .= "s";
                $values[] = "%" . addcslashes($value, "%_\\") . "%";
                continue;
            }
            return Response::UserError("That filter doesn't exist");
        }

        foreach ($wanted as $name => $any) {
            $expression = self::Column($name);
            // without the COALESCE the user index works
            if ($name === "user" && !in_array("", $any, true)) {
                $expression = "Tirian_Cyclone_Hits.User_ID";
            }
            $where[] = "$expression IN (" . self::Placeholders($any) . ")";
            $types .= str_repeat("s", count($any));
            $values = array_merge($values, $any);
        }

        if (!empty($query["hideBots"])) {
            $where[] = "COALESCE(Tirian_User_Agents.Is_Bot, 0) = 0";
        }

        return [
            "from" => $from,
            "to" => $to,
            "offset" => max(-86400, min(86400, (int)$query["offset"])),
            "where" => implode(" AND ", $where),
            "types" => $types,
            "values" => $values,
        ];
    }

    // FROM and WHERE, joining the tables that the select or the filters mention
    private static function From($filter, $select)
    {
        $used = $select . $filter["where"];
        $from = "FROM Tirian_Cyclone_Hits";
        if (str_contains($used, "Tirian_Cyclone_Routes.")) {
            $from .= " LEFT JOIN Tirian_Cyclone_Routes ON Tirian_Cyclone_Routes.ID = Tirian_Cyclone_Hits.Route_ID";
        }
        if (str_contains($used, "Tirian_User_Agents.")) {
            $from .= " LEFT JOIN Tirian_User_Agents ON Tirian_User_Agents.ID = Tirian_Cyclone_Hits.Agent_ID";
        }
        return $from . " WHERE " . $filter["where"];
    }

    private static function Placeholders($values)
    {
        return implode(", ", array_fill(0, count($values), "?"));
    }

    // the filter narrowed down to some values of a column
    private static function Only($filter, $expression, $values)
    {
        $filter["where"] .= " AND $expression IN (" . self::Placeholders($values) . ")";
        $filter["types"] .= str_repeat("s", count($values));
        $filter["values"] = array_merge($filter["values"], $values);
        return $filter;
    }

    // $inner selects the $groups and Duration
    // PERCENTILE_CONT is only a window function, so it gets squashed to a row per group around it
    private static function Percentiles($inner, $types, $values, $groups, $order = "")
    {
        $names = implode(", ", $groups);
        $over = "";
        $columns = "";
        if (count($groups) > 0) {
            $over = "PARTITION BY $names";
            $columns = "$names, ";
        }
        $query = "SELECT $columns
            PERCENTILE_CONT(0.5) WITHIN GROUP (ORDER BY Duration) OVER ($over) AS Duration_Median,
            PERCENTILE_CONT(0.95) WITHIN GROUP (ORDER BY Duration) OVER ($over) AS Duration_Slow
            FROM ($inner) AS Hits";

        if (count($groups) == 0) {
            // every row says the same
            return Connection::execSelect($query . " LIMIT 1", $types, $values);
        }
        return Connection::execSelect("SELECT $names, MAX(Duration_Median) AS Duration_Median, MAX(Duration_Slow) AS Duration_Slow
            FROM ($query) AS Times GROUP BY $names" . $order, $types, $values);
    }

    private static function Totals($filter)
    {
        $select = self::COUNTS;
        $counts = Connection::execSelect("SELECT $select " . self::From($filter, $select), $filter["types"], $filter["values"]);

        $select = "Tirian_Cyclone_Hits.Duration";
        $times = self::Percentiles("SELECT $select " . self::From($filter, $select), $filter["types"], $filter["values"], []);

        return [
            "requests" => (int)$counts[0]["Requests"],
            "visitors" => (int)$counts[0]["Visitors"],
            "errors" => (int)$counts[0]["Errors"],
            "median" => self::Milliseconds($times[0]["Duration_Median"] ?? null),
            "slow" => self::Milliseconds($times[0]["Duration_Slow"] ?? null),
        ];
    }

    private static function Milliseconds($value)
    {
        if ($value === null) {
            return null;
        }
        return (int)round($value);
    }

    // the values with the most requests
    private static function Top($filter, $expression)
    {
        $select = "$expression AS Value, COUNT(*) AS Requests";
        $rows = Connection::execSelect("SELECT $select " . self::From($filter, $select) . "
            GROUP BY Value ORDER BY Requests DESC, Value LIMIT " . self::SPLITS, $filter["types"], $filter["values"]);
        return array_map("strval", array_column($rows, "Value"));
    }

    // the asked for step when it isn't silly, otherwise the smallest one with few enough points
    private static function Step($length, $asked)
    {
        if (in_array($asked, self::STEPS, true) && $length / $asked <= self::POINTS * 5) {
            return $asked;
        }
        foreach (self::STEPS as $step) {
            if ($length / $step <= self::POINTS) {
                return $step;
            }
        }
        return self::STEPS[count(self::STEPS) - 1];
    }

    // id => name from the site's provider
    private static function UserNames($ids)
    {
        $wanted = [];
        foreach ($ids as $id) {
            if ($id === null || $id === "") {
                continue;
            }
            if (ctype_digit((string)$id)) {
                $id = (int)$id;
            }
            $wanted[$id] = $id;
        }
        if (count($wanted) == 0) {
            return [];
        }
        return CycloneAnalytics::Provider()->UserNames(array_values($wanted));
    }
}
