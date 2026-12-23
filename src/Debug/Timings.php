<?php

namespace Tirian\Debug;

class Timings implements \JsonSerializable
{
    static $enabled = false;
    static $finished = [];
    static $running = [];
    static $curId = 0;

    private string $name = "";
    private ?string $description = null;
    private int $id = 0;
    private int $colour = 0;
    public float $startTime = 0;
    private ?float $finishTime = null;
    public string $trace = "";

    public static function Enable()
    {
        self::$enabled = true;
    }

    public static function Enabled()
    {
        return self::$enabled;
    }

    public function __construct(string $name, bool $instant = false)
    {
        // does nothing when timings are off
        if (!self::$enabled) {
            return;
        }

        $this->startTime = microtime(true);
        $this->id = self::$curId++;
        $this->name = $name;
        $this->colour = crc32($name) % 361;

        if ($instant) {
            $this->finishTime = $this->startTime;
            self::$finished[] = $this;
        } else {
            self::$running[] = $this;
        }

        $this->trace = implode("\n", array_map(function ($frame) {
            $file = $frame['file'] ?? '[internal]';
            $line = $frame['line'] ?? '';
            $func = $frame['function'] ?? '';
            return "$file:$line - $func()";
        }, debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS)));
    }

    public function Quick(callable $quick)
    {
        $quick();
        $this->Finish();
    }

    public function SetDescription(string $description): Timings
    {
        $this->description = $description;
        return $this;
    }

    public function Finish()
    {
        if (!self::$enabled) {
            return;
        }

        if ($this->finishTime === null) {
            $this->finishTime = microtime(true);
            self::$finished[] = $this;

            $key = array_search($this, self::$running, true);
            if ($key !== false) {
                unset(self::$running[$key]);
            }
        }
    }

    public static function StFinish()
    {
        $last = array_pop(self::$running);
        if ($last) {
            $last->Finish();
        }
    }

    public static function FinishAll()
    {
        foreach (self::$running as $timing) {
            $timing->Finish();
        }
    }

    public static function Get()
    {
        if (!self::$enabled) {
            return [];
        }
        return self::$finished;
    }

    // what the dev menu draws, pages and api responses both send this
    public static function Export()
    {
        return [
            "start" => $_SERVER["REQUEST_TIME_FLOAT"],
            "finish" => microtime(true),
            "timings" => self::Get(),
        ];
    }

    public function jsonSerialize(): mixed
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'start' => $this->startTime,
            'finish' => $this->finishTime,
            'trace' => $this->trace,
            'colour' => $this->colour
        ];
    }
}
