<?php

namespace Tirian\Debug;

use Tirian\Config\ConfigProvider;
use Tirian\Config\FrameworkConfig;
use Tirian\Plugins\Admin\Admin;

// puts what the dev menu shows into html pages in dev, anything else is left alone
// it's in <script type="application/json" id="tirian-timings"> right before </body>
class DebugPanel
{
    static function Inject($html)
    {
        if (!Timings::Enabled() || !self::IsHtml()) {
            return $html;
        }

        $warnings = [];
        if (FrameworkConfig::IsDev()) {
            $warnings = FrameworkConfig::Warnings();
        }

        Timings::FinishAll();
        $data = Timings::Export();
        $data["warnings"] = $warnings;
        $data["admin"] = null;
        // after the timings, so checking this isn't one of them
        if (Admin::IsEnabled() && Admin::CanAccess()) {
            $data["admin"] = Admin::PATH;
        }

        $json = json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE);
        $extra = '<script type="application/json" id="tirian-timings">' . $json . "</script>\n";

        $position = strripos($html, "</body>");
        if ($position === false) {
            return $html . $extra;
        }
        return substr($html, 0, $position) . $extra . substr($html, $position);
    }

    // views can set their own Content-Type, php sends html when nothing did
    private static function IsHtml()
    {
        foreach (headers_list() as $header) {
            $header = strtolower($header);
            if (str_starts_with($header, "content-type:")) {
                return str_contains($header, "text/html");
            }
        }
        return true;
    }
}
