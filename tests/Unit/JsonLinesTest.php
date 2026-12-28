<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Logger\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TinyBlocks\Logger\Correlation;
use TinyBlocks\Logger\Metrics\CloudWatch\EmbeddedMetricFormat;
use TinyBlocks\Logger\Metrics\Metric;
use TinyBlocks\Logger\StreamLogger;
use TinyBlocks\Logger\TelemetryLogger;

final class JsonLinesTest extends TestCase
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

    #[DataProvider('contextProvider')]
    public function testLogWhenJsonLinesThenDataIsAnObject(array $context, string $expected): void
    {
        /** @Given a logger that writes JSON lines */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withJsonLines()
            ->build();

        /** @When logging the context */
        $logger->info(message: 'order.placed', context: $context);

        /** @Then the data is a JSON object, whatever the keys are */
        self::assertStringContainsString($expected, $this->logStream->contents());
    }

    #[DataProvider('textProvider')]
    public function testLogWhenJsonLinesThenEveryTextIsReadBack(string $text): void
    {
        /** @Given a logger that writes JSON lines, with the text as its component and its correlation */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: $text)
            ->withJsonLines()
            ->withCorrelation(correlation: Correlation::from(correlationId: $text))
            ->build();

        /** @When logging the text as the key and in the context */
        $logger->info(message: $text, context: ['note' => $text]);

        /** @Then the entry is one line and gives the same text back in every column */
        $line = $this->logStream->contents();

        self::assertSame(1, substr_count($line, "\n"));
        self::assertSame(
            [
                'component'      => $text,
                'correlation_id' => $text,
                'level'          => 'INFO',
                'key'            => $text,
                'data'           => ['note' => $text]
            ],
            array_slice((array)json_decode($line, true), 1)
        );
    }

    public function testLogWhenJsonLinesThenTheEntryIsOneJsonObject(): void
    {
        /** @Given a logger that writes JSON lines */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: 'order-service')
            ->withJsonLines()
            ->withCorrelation(correlation: Correlation::from(correlationId: 'req-1'))
            ->build();

        /** @When logging an entry */
        $logger->info(message: 'order.placed', context: ['orderId' => 42]);

        /** @Then the line has the six fields, with the time in milliseconds */
        self::assertMatchesRegularExpression(
            '/^\{"time":"\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d\.\d{3}[+-]\d\d:\d\d","component":"order-service",'
            . '"correlation_id":"req-1","level":"INFO","key":"order.placed","data":\{"orderId":42\}\}\n$/',
            $this->logStream->contents()
        );
    }

    public function testLogWhenJsonLinesGivenAfterATemplateThenTheEntryIsJson(): void
    {
        /** @Given a telemetry logger told to follow a template and then to write JSON lines */
        $logger = TelemetryLogger::builder(format: EmbeddedMetricFormat::default())
            ->withStream(stream: $this->logStream->handle())
            ->withTemplate(template: "%4\$s|%5\$s|%6\$s\n")
            ->withJsonLines()
            ->build();

        /** @When logging an entry */
        $logger->info(message: 'order.placed');

        /** @Then the entry is a JSON object */
        self::assertStringEndsWith(
            "\"level\":\"INFO\",\"key\":\"order.placed\",\"data\":{}}\n",
            $this->logStream->contents()
        );
    }

    public function testLogWhenTemplateGivenAfterJsonLinesThenTheTemplateWins(): void
    {
        /** @Given a logger told to write JSON lines and then to follow a template */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withJsonLines()
            ->withTemplate(template: "%4\$s|%5\$s|%6\$s\n")
            ->build();

        /** @When logging an entry */
        $logger->info(message: 'order.placed');

        /** @Then the entry follows the template */
        self::assertSame("INFO|order.placed|[]\n", $this->logStream->contents());
    }

    public function testMetricWhenEntriesAreJsonLinesThenItKeepsTheShapeOfItsFormat(): void
    {
        /** @Given a telemetry logger that writes JSON lines */
        $logger = TelemetryLogger::builder(format: EmbeddedMetricFormat::default())
            ->withStream(stream: $this->logStream->handle())
            ->withJsonLines()
            ->build();

        /** @When writing a metric */
        $logger->metric(metric: Metric::of(name: 'OrderPlaced', namespace: 'Acme/Orders'));

        /** @Then the line is what the format renders */
        self::assertStringStartsWith(
            '{"component":"","correlation_id":"","OrderPlaced":1,"_aws":{',
            $this->logStream->contents()
        );
    }

    public static function textProvider(): iterable
    {
        yield 'quotes' => ['text' => 'user said "yes"'];
        yield 'line break' => ['text' => "first\nsecond"];
        yield 'class name' => ['text' => 'Call to undefined method App\Orders\Order::total()'];
        yield 'accents and spaces' => ['text' => "São Paulo,\tnº 5"];
    }

    public static function contextProvider(): iterable
    {
        yield 'no context' => ['context' => [], 'expected' => '"data":{}}'];
        yield 'list' => ['context' => ['a', ['b']], 'expected' => '"data":{"0":"a","1":["b"]}}'];
        yield 'key that starts with a control' => [
            'context'  => ["\0id" => 7],
            'expected' => '"data":{"\u0000id":7}}'
        ];
    }
}
