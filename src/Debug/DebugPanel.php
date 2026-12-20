<?php

namespace Tirian\Debug;

use Tirian\Config\ConfigProvider;
use Tirian\Config\FrameworkConfig;

// puts timings and config warnings into html pages in dev
// timings are in <script type="application/json" id="tirian-timings"> right before </body>
class DebugPanel
{
    static function Inject($html)
    {
        $warnings = [];
        if (FrameworkConfig::IsDev()) {
            $warnings = FrameworkConfig::Warnings();
        }
        if (!Timings::Enabled() && count($warnings) == 0) {
            return $html;
        }

        Timings::FinishAll();
        $data = [
            "timings" => Timings::Get(),
            "warnings" => $warnings,
        ];

        $extra = "";
        foreach ($warnings as $warning) {
            $extra .= '<div style="background:#fc0;color:#000;padding:6px 10px;font:13px monospace">' . e($warning) . "</div>\n";
        }
        if (Timings::Enabled()) {
            $json = json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE);
            $extra .= '<script type="application/json" id="tirian-timings">' . $json . "</script>\n";
        }

        $position = strripos($html, "</body>");
        if ($position === false) {
            return $html . $extra;
        }
        return substr($html, 0, $position) . $extra . substr($html, $position);
    }
}
