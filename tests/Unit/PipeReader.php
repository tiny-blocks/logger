<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Logger\Unit;

final readonly class PipeReader
{
    private function __construct(private mixed $input, private mixed $output, private mixed $process)
    {
    }

    public static function running(string $commands): PipeReader
    {
        $template = 'echo ready; %s';
        $process = proc_open(sprintf($template, $commands), [['pipe', 'r'], ['pipe', 'w']], $pipes);

        stream_set_blocking($pipes[0], false);
        fgets($pipes[1]);

        return new PipeReader(input: $pipes[0], output: $pipes[1], process: $process);
    }

    public function handle(): mixed
    {
        return $this->input;
    }

    public function received(): string
    {
        fclose($this->input);

        $content = (string)stream_get_contents($this->output);

        fclose($this->output);
        proc_close($this->process);

        return $content;
    }
}
