<?php

namespace Tirian\Plugins\CycloneAnalytics\Api;

use Tirian\API\API;
use Tirian\API\ApiRoutes;
use Tirian\Plugins\CycloneAnalytics\DataControllers\TirianCycloneStats;

// /api/tirian/cyclone/..., for the admin page
class TirianCyclone extends ApiRoutes
{
    public static $path = "tirian/cyclone";

    const ROUTE = ["tirianAdmin"];

    #[API(method: 'POST', path: 'summary', route: self::ROUTE)]
    function Summary()
    {
        return TirianCycloneStats::Summary($this->Query());
    }

    #[API(method: 'POST', path: 'graph', route: self::ROUTE)]
    function Graph()
    {
        return TirianCycloneStats::Graph($this->Query(), $_POST["metric"] ?? "requests", $_POST["split"] ?? "", $_POST["step"] ?? 0);
    }

    #[API(method: 'POST', path: 'breakdown', route: self::ROUTE)]
    function Breakdown()
    {
        return TirianCycloneStats::Breakdown($this->Query(), $_POST["column"] ?? "route", $_POST["sort"] ?? "requests", $_POST["page"] ?? 0);
    }

    #[API(method: 'POST', path: 'heatmap', route: self::ROUTE)]
    function Heatmap()
    {
        return TirianCycloneStats::Heatmap($this->Query());
    }

    #[API(method: 'POST', path: 'spread', route: self::ROUTE)]
    function Spread()
    {
        return TirianCycloneStats::Spread($this->Query());
    }

    #[API(method: 'POST', path: 'requests', route: self::ROUTE)]
    function Requests()
    {
        return TirianCycloneStats::Requests($this->Query(), $_POST["before"] ?? 0);
    }

    #[API(method: 'POST', path: 'columns', route: self::ROUTE)]
    function Columns()
    {
        return TirianCycloneStats::Columns($this->Query());
    }

    private function Query()
    {
        return [
            "from" => $_POST["from"] ?? 0,
            "to" => $_POST["to"] ?? 0,
            "filters" => $_POST["filters"] ?? "",
            "hideBots" => $_POST["hideBots"] ?? 0,
            "offset" => $_POST["offset"] ?? 0,
        ];
    }
}
