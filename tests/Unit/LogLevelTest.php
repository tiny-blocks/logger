<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Logger\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\InvalidArgumentException;
use stdClass;
use Stringable;
use Test\TinyBlocks\Logger\Models\Channel;
use Test\TinyBlocks\Logger\Models\Plan;
use TinyBlocks\Logger\LogLevel;
use TinyBlocks\Logger\StreamLogger;

final class LogLevelTest extends TestCase
{
    private InMemoryStream $logStream;

    protected function setUp(): void
    {
        $this->logStream = InMemoryStream::create();
    }

    protected function tearDown(): void
    {
        $this->logStream->close();
    }

    #[DataProvider('writtenLevels')]
    public function testLogWhenLevelIsALogLevelThenWritesIt(LogLevel $level, string $written): void
    {
        /** @Given a structured logger that discards nothing */
        $logger = StreamLogger::builder()->withStream(stream: $this->logStream->handle())->build();

        /** @When logging through the PSR-3 entry point with a case of the enum */
        $logger->log($level, 'order.reviewed');

        /** @Then the entry carries that level */
        self::assertStringContainsString($written, $this->logStream->contents());
    }

    public function testLogWhenAtMinimumLevelThenWritesTheEntry(): void
    {
        /** @Given a structured logger that discards anything below warning */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'order-service')
            ->withMinimumLevel(minimumLevel: LogLevel::WARNING)
            ->build();

        /** @When logging exactly at the minimum level */
        $logger->warning(message: 'stock.low', context: ['remaining' => 2]);

        /** @Then the entry reaches the stream */
        self::assertStringContainsString('level=WARNING', $this->logStream->contents());
    }

    #[DataProvider('levelsWithSeverity')]
    public function testSeverityWhenLevelGivenThenReturnsItsRank(LogLevel $level, int $severity): void
    {
        /** @Given a log level and the rank it holds in the PSR-3 scale */

        /** @When reading the severity of the level */
        $rank = $level->severity();

        /** @Then the rank matches its position in the scale */
        self::assertSame($severity, $rank);
    }

    public function testLogWhenBelowMinimumLevelThenWritesNothing(): void
    {
        /** @Given a structured logger that discards anything below warning */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'order-service')
            ->withMinimumLevel(minimumLevel: LogLevel::WARNING)
            ->build();

        /** @When logging below the minimum level */
        $logger->info(message: 'order.placed', context: ['orderId' => 42]);

        /** @Then nothing reaches the stream */
        self::assertSame('', $this->logStream->contents());
    }

    public function testIsAtLeastWhenSameLevelThenReachesThreshold(): void
    {
        /** @Given a threshold at the error level */
        $threshold = LogLevel::ERROR;

        /** @When comparing the same level against it */
        $reaches = LogLevel::ERROR->isAtLeast(threshold: $threshold);

        /** @Then the level reaches the threshold */
        self::assertTrue($reaches);
    }

    public function testLogWhenLevelIsLowercaseThenResolvesTheLevel(): void
    {
        /** @Given a structured logger */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'order-service')
            ->build();

        /** @When logging through the PSR-3 entry point with a lowercase level */
        $logger->log('notice', 'order.reviewed');

        /** @Then the level is resolved and written in upper case */
        self::assertStringContainsString('level=NOTICE', $this->logStream->contents());
    }

    public function testIsAtLeastWhenLouderLevelThenReachesThreshold(): void
    {
        /** @Given a threshold at the warning level */
        $threshold = LogLevel::WARNING;

        /** @When comparing a more severe level against it */
        $reaches = LogLevel::CRITICAL->isAtLeast(threshold: $threshold);

        /** @Then the level reaches the threshold */
        self::assertTrue($reaches);
    }

    public function testIsAtLeastWhenQuieterLevelThenMissesThreshold(): void
    {
        /** @Given a threshold at the warning level */
        $threshold = LogLevel::WARNING;

        /** @When comparing a less severe level against it */
        $reaches = LogLevel::NOTICE->isAtLeast(threshold: $threshold);

        /** @Then the level misses the threshold */
        self::assertFalse($reaches);
    }

    public function testLogWhenLevelIsStringableThenResolvesTheLevel(): void
    {
        /** @Given a level that is an object with a text */
        $level = new class implements Stringable {
            public function __toString(): string
            {
                return 'alert';
            }
        };

        /** @And a structured logger */
        $logger = StreamLogger::builder()->withStream(stream: $this->logStream->handle())->build();

        /** @When logging through the PSR-3 entry point with that level */
        $logger->log($level, 'order.reviewed');

        /** @Then the text of the object is resolved */
        self::assertStringContainsString('level=ALERT', $this->logStream->contents());
    }

    #[DataProvider('unsupportedLevels')]
    public function testLogWhenLevelIsUnsupportedThenUnknownLogLevel(mixed $level, string $message): void
    {
        /** @Given a structured logger */
        $logger = StreamLogger::builder()->withStream(stream: $this->logStream->handle())->build();

        /** @Then an error that PSR-3 callers can catch describes the level */
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        /** @When logging through the PSR-3 entry point with that level */
        $logger->log($level, 'order.reviewed');
    }

    public static function writtenLevels(): array
    {
        return [
            'debug'     => [LogLevel::DEBUG, 'level=DEBUG key=order.reviewed'],
            'info'      => [LogLevel::INFO, 'level=INFO key=order.reviewed'],
            'notice'    => [LogLevel::NOTICE, 'level=NOTICE key=order.reviewed'],
            'warning'   => [LogLevel::WARNING, 'level=WARNING key=order.reviewed'],
            'error'     => [LogLevel::ERROR, 'level=ERROR key=order.reviewed'],
            'critical'  => [LogLevel::CRITICAL, 'level=CRITICAL key=order.reviewed'],
            'alert'     => [LogLevel::ALERT, 'level=ALERT key=order.reviewed'],
            'emergency' => [LogLevel::EMERGENCY, 'level=EMERGENCY key=order.reviewed']
        ];
    }

    public static function unsupportedLevels(): array
    {
        return [
            'null'             => [null, 'Unknown log level: [null].'],
            'array'            => [['info'], 'Unknown log level: [array].'],
            'float'            => [NAN, 'Unknown log level: [float].'],
            'number'           => [200, 'Unknown log level: 200.'],
            'object'           => [new stdClass(), 'Unknown log level: [stdClass].'],
            'boolean'          => [true, 'Unknown log level: [bool].'],
            'resource'         => [fopen('php://memory', 'rb'), 'Unknown log level: [resource (stream)].'],
            'unknown text'     => ['verbose', 'Unknown log level: verbose.'],
            'backed enum case' => [Plan::SAAS, 'Unknown log level: [Test\\TinyBlocks\\Logger\\Models\\Plan].'],
            'pure enum case'   => [Channel::EMAIL, 'Unknown log level: [Test\\TinyBlocks\\Logger\\Models\\Channel].']
        ];
    }

    public static function levelsWithSeverity(): array
    {
        return [
            'debug'     => [LogLevel::DEBUG, 0],
            'info'      => [LogLevel::INFO, 1],
            'notice'    => [LogLevel::NOTICE, 2],
            'warning'   => [LogLevel::WARNING, 3],
            'error'     => [LogLevel::ERROR, 4],
            'critical'  => [LogLevel::CRITICAL, 5],
            'alert'     => [LogLevel::ALERT, 6],
            'emergency' => [LogLevel::EMERGENCY, 7]
        ];
    }
}
