<?php
// the progress of a pass of the benchmark (compute-sizes.php, bench.php), on stderr.
//
// in a terminal, one line redrawn in place: a colored bar, the step, the elapsed time, the estimated time left and the
// step running or done. the failures are kept above the bar. NO_COLOR disables the colors
//
//   sizes ███████████░░░░░░░░░░░░░░░░░  3/42   7%  0.4s, ~5.2s left  tailwind.css  tbela99/css - 2.4.0
//
// otherwise (a pipe, a file, a CI log), one line per (file x library), with its result:
//
//   [ 3/42   7%] 0.4s, ~5.2s left  sizes  tailwind.css  tbela99/css - 2.4.0: 1,624,129 bytes (-31.8%)

declare(strict_types=1);

final class Progress
{
    private const BAR = 28;

    private int $done = 0;
    private float $start;
    private bool $tty;
    private bool $colors;

    public function __construct(private string $pass, private int $total)
    {
        $this->start = microtime(true);
        $this->tty = stream_isatty(STDERR);
        $this->colors = $this->tty && getenv('NO_COLOR') === false;

        if ($this->tty) {
            $this->draw('');
        } else {
            fwrite(STDERR, "$pass: $total steps\n");
        }
    }

    /** a step starts: its file and its library are shown while it runs */
    public function start(string $fixture, string $library): void
    {
        if ($this->tty) {
            $this->draw($this->color('2', "$fixture  $library"));
        }
    }

    /** a step is done: its file, its library and its result */
    public function step(string $fixture, string $library, string $result): void
    {
        $this->done++;
        $failed = str_starts_with($result, 'failed');

        if (!$this->tty) {
            fwrite(STDERR, sprintf('[%s] %s  %s  %s  %s: %s' . "\n", $this->counter(), $this->times(), $this->pass, $fixture, $library, $result));
            return;
        }

        if ($failed) {
            // the failures stay above the bar
            fwrite(STDERR, "\r\e[2K" . $this->color('31', '✗') . " $fixture  $library: " . $this->color('31', $result) . "\n");
        }

        $this->draw("$fixture  $library: " . $this->color($failed ? '31' : '32', $result));
    }

    /** the end of the pass */
    public function end(): void
    {
        $line = sprintf('%s: %d steps in %s', $this->pass, $this->done, self::duration(microtime(true) - $this->start));

        if ($this->tty) {
            $this->draw('');
            fwrite(STDERR, "\n" . $this->color('1;32', '✓') . " $line\n");
            return;
        }

        fwrite(STDERR, "$line\n");
    }

    /** redraw the line of the bar in place */
    private function draw(string $status): void
    {
        $ratio = $this->total > 0 ? $this->done / $this->total : 1;
        $filled = (int) round($ratio * self::BAR);
        $bar = $this->color('32', str_repeat('█', $filled)) . $this->color('2', str_repeat('░', self::BAR - $filled));
        $line = $this->color('1;36', $this->pass) . " $bar " . $this->color('1', $this->counter()) . '  ' . $this->color('33', $this->times());

        // the line is cut to the width of the terminal: a line that wraps is not redrawn in place
        $width = self::columns() - 1;
        $room = $width - self::visible($line) - 2;
        $line .= $room > 1 ? '  ' . self::cut($status, $room) : '';

        fwrite(STDERR, "\r\e[2K" . $line . ($this->colors ? "\e[0m" : ''));
    }

    private function counter(): string
    {
        $width = strlen((string) $this->total);

        return sprintf("%{$width}d/%d %3d%%", $this->done, $this->total, $this->total > 0 ? intdiv($this->done * 100, $this->total) : 100);
    }

    private function times(): string
    {
        $elapsed = microtime(true) - $this->start;

        if ($this->done === 0) {
            return self::duration($elapsed);
        }

        return sprintf('%s, ~%s left', self::duration($elapsed), self::duration($elapsed / $this->done * ($this->total - $this->done)));
    }

    private function color(string $code, string $text): string
    {
        return $this->colors && $text !== '' ? "\e[{$code}m$text\e[0m" : $text;
    }

    /** the length of a text without its escape sequences */
    private static function visible(string $text): int
    {
        return mb_strlen((string) preg_replace('/\e\[[0-9;]*m/', '', $text));
    }

    /** cut a text with escape sequences to a visible length */
    private static function cut(string $text, int $length): string
    {
        if (self::visible($text) <= $length) {
            return $text;
        }

        $out = '';
        $count = 0;

        foreach (preg_split('/(\e\[[0-9;]*m)/', $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) as $part) {
            if ($part[0] === "\e") {
                $out .= $part;
                continue;
            }

            $part = mb_substr($part, 0, max(0, $length - 1 - $count));
            $out .= $part;
            $count += mb_strlen($part);

            if ($count >= $length - 1) {
                break;
            }
        }

        return $out . '…';
    }

    private static function columns(): int
    {
        static $columns = null;

        if ($columns === null) {
            $columns = (int) (getenv('COLUMNS') ?: 0);

            if ($columns <= 0) {
                $columns = (int) trim((string) @shell_exec('tput cols 2>/dev/null'));
            }

            if ($columns <= 0) {
                $columns = 80;
            }
        }

        return $columns;
    }

    private static function duration(float $seconds): string
    {
        return $seconds < 60 ? sprintf('%.1fs', $seconds) : sprintf('%dm%02ds', intdiv((int) $seconds, 60), (int) $seconds % 60);
    }
}
