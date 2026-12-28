<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Logger\Unit;

use PHPUnit\Framework\TestCase;
use TinyBlocks\Logger\StreamLogger;

final class StreamWritingTest extends TestCase
{
    public function testLogWhenReaderIsLateThenTheWholeEntryArrives(): void
    {
        /** @Given a reader that starts to read a moment after the pipe is full */
        $reader = PipeReader::running(commands: 'sleep 0.02; content=$(cat); printf %s "$content"');

        /** @And a logger that writes to the pipe, which does not wait for the reader */
        $logger = StreamLogger::builder()->withStream(stream: $reader->handle())->build();

        /** @And a text several times longer than what the pipe holds */
        $report = implode(',', range(1, 60000));

        /** @When logging it */
        $logger->info(message: 'report.created', context: ['report' => $report]);

        /** @Then every byte of the entry was delivered, once and in order */
        $template = 'key=report.created data={"report":"%s"}';

        self::assertStringEndsWith(sprintf($template, $report), $reader->received());
    }

    public function testLogWhenReaderIsGoneThenTheEntryIsNotRepeated(): void
    {
        /** @Given two connected sockets */
        $sockets = (array)stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);

        /** @And the first one does not wait for the second */
        stream_set_blocking($sockets[0], false);

        /** @And the second one was closed */
        fclose($sockets[1]);

        /** @And a logger that writes to the first one */
        $logger = StreamLogger::builder()->withStream(stream: $sockets[0])->build();

        /** @And a list of the notices that PHP raises */
        $notices = [];

        /** @And a handler that fills it */
        set_error_handler(static function (int $level, string $notice) use (&$notices): bool {
            $notices[] = $notice;

            return $level === E_NOTICE;
        });

        /** @When logging an entry */
        $logger->info(message: 'report.created');

        /** @Then the failure was met once and the logger returned */
        restore_error_handler();

        self::assertCount(1, $notices);
        self::assertStringContainsString('Broken pipe', $notices[0]);
    }

    public function testLogWhenReaderGoesAwayThenTheRestIsNotRepeated(): void
    {
        /** @Given a reader that goes away a moment after the pipe is full */
        $reader = PipeReader::running(commands: 'sleep 0.02');

        /** @And a logger that writes to the pipe, which does not wait for the reader */
        $logger = StreamLogger::builder()->withStream(stream: $reader->handle())->build();

        /** @And a list of the notices that PHP raises */
        $notices = [];

        /** @And a handler that fills it */
        set_error_handler(static function (int $level, string $notice) use (&$notices): bool {
            $notices[] = $notice;

            return $level === E_NOTICE;
        });

        /** @When logging an entry longer than what a pipe holds */
        $logger->info(message: 'report.created', context: ['report' => str_repeat('a', 200000)]);

        /** @Then the failure was met once and the logger returned */
        restore_error_handler();

        self::assertCount(1, $notices);
        self::assertStringContainsString('Broken pipe', $notices[0]);
    }

    public function testLogWhenNobodyReadsThenTheEntryIsGivenUpAfterAShortWait(): void
    {
        /** @Given two connected sockets */
        $sockets = (array)stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);

        /** @And the first one does not wait for the second, which nobody reads */
        stream_set_blocking($sockets[0], false);

        /** @And a logger that writes to it */
        $logger = StreamLogger::builder()->withStream(stream: $sockets[0])->build();

        /** @And the instant before the entry */
        $startedAt = microtime(true);

        /** @When logging an entry longer than what the socket holds */
        $logger->info(message: 'report.created', context: ['report' => str_repeat('a', 2000000)]);

        /** @Then the logger waited for a tenth of a second and returned */
        $elapsed = (microtime(true) - $startedAt);

        self::assertGreaterThan(0.09, $elapsed);
        self::assertLessThan(1.0, $elapsed);
    }
}
