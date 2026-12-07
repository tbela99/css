<?php
// the progress of a pass of the benchmark (compute-sizes.php, bench.php), on stderr: one line per (file x library), with
// the step, the elapsed time and the estimated time left
//
//   [ 3/42   7%] 0.4s, ~5.2s left  sizes  tailwind.css  tbela99/css - 2.4.0: 1,624,129 bytes (-31.8%)

declare(strict_types=1);

final class Progress
{
    private int $done = 0;
    private float $start;

    public function __construct(private string $pass, private int $total)
    {
        $this->start = microtime(true);
        fwrite(STDERR, "$pass: $total steps\n");
    }

    /** a step is done: its file, its library and its result */
    public function step(string $fixture, string $library, string $result): void
    {
        $this->done++;
        $elapsed = microtime(true) - $this->start;
        $left = $elapsed / $this->done * ($this->total - $this->done);
        $width = strlen((string) $this->total);

        fwrite(STDERR, sprintf(
            "[%{$width}d/%d %3d%%] %s, ~%s left  %s  %s  %s: %s\n",
            $this->done,
            $this->total,
            intdiv($this->done * 100, $this->total),
            self::duration($elapsed),
            self::duration($left),
            $this->pass,
            $fixture,
            $library,
            $result
        ));
    }

    /** the end of the pass */
    public function end(): void
    {
        fwrite(STDERR, sprintf("%s: %d steps in %s\n", $this->pass, $this->done, self::duration(microtime(true) - $this->start)));
    }

    private static function duration(float $seconds): string
    {
        return $seconds < 60 ? sprintf('%.1fs', $seconds) : sprintf('%dm%02ds', intdiv((int) $seconds, 60), (int) $seconds % 60);
    }
}
