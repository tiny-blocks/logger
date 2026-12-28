<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Logger\Unit;

use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;
use Test\TinyBlocks\Logger\Models\Channel;
use Test\TinyBlocks\Logger\Models\Credentials;
use Test\TinyBlocks\Logger\Models\Employee;
use Test\TinyBlocks\Logger\Models\Renewing;
use Test\TinyBlocks\Logger\Models\Serialized;
use Test\TinyBlocks\Logger\Models\Unserializable;
use Throwable;
use TinyBlocks\Logger\Correlation;
use TinyBlocks\Logger\Redactions\GenericRedaction;
use TinyBlocks\Logger\Redactions\Mask;
use TinyBlocks\Logger\Redactions\SecretRedaction;
use TinyBlocks\Logger\StreamLogger;

final class PayloadTest extends TestCase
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

    public function testLogWhenExceptionChainFitsThenNothingIsMarked(): void
    {
        /** @Given a structured logger removing the place and the code */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(GenericRedaction::removing(fields: ['file', 'code']))
            ->build();

        /** @And a chain of ten exceptions */
        $exception = array_reduce(
            range(1, 10),
            static fn(?Throwable $previous, int $number): Throwable => new RuntimeException(
                (string)$number,
                previous: $previous
            )
        );

        /** @When logging the last of them */
        $logger->error(message: 'entry.written', context: ['exception' => $exception]);

        /** @Then all of them are written */
        $template = '"message":"1"%s}';

        self::assertStringContainsString(sprintf($template, str_repeat('}', 10)), $this->logStream->contents());
    }

    public function testLogWhenValueIsAtTheDepthLimitThenItIsWritten(): void
    {
        /** @Given a structured logger */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->build();

        /** @And a value nested 63 levels deep */
        $value = json_decode(sprintf('%s1%s', str_repeat('[', 63), str_repeat(']', 63)), true);

        /** @When logging that value */
        $logger->info(message: 'entry.written', context: ['order' => 42, 'value' => $value]);

        /** @Then every level is written */
        $template = 'data={"order":42,"value":%s1%s}';
        $expected = sprintf($template, str_repeat('[', 63), str_repeat(']', 63));

        self::assertStringContainsString($expected, $this->logStream->contents());
    }

    public function testLogWhenAnArrayHoldsItselfThenTheCycleIsMarked(): void
    {
        /** @Given a structured logger masking secrets */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(SecretRedaction::default())
            ->build();

        /** @And an array */
        $loop = ['token' => 'hunter2'];

        /** @And a reference of the array to itself */
        $loop['again'] = &$loop;

        /** @When logging that array */
        $logger->info(message: 'entry.written', context: ['order' => 42, 'loop' => $loop]);

        /** @Then the entry ends where the cycle begins */
        self::assertStringContainsString(
            'data={"order":42,"loop":{"token":"********","again":{"token":"********","again":"[recursion]"}}}',
            $this->logStream->contents()
        );
    }

    public function testLogWhenAnObjectAppearsTwiceThenBothAreWritten(): void
    {
        /** @Given a structured logger */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->build();

        /** @And an object */
        $credentials = new Credentials(user: 'ana', password: 'p');

        /** @When logging it twice */
        $logger->info(message: 'entry.written', context: ['first' => $credentials, 'second' => [$credentials]]);

        /** @Then it is written in both places */
        self::assertStringContainsString(
            'data={"first":{"user":"ana","password":"p"},"second":[{"user":"ana","password":"p"}]}',
            $this->logStream->contents()
        );
    }

    public function testLogWhenACoveredValueIsNotANumberThenItIsMasked(): void
    {
        /** @Given a structured logger masking the amount and keeping nothing but the identifier */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(
                GenericRedaction::masking(mask: Mask::fixed(), fields: ['amount']),
                GenericRedaction::keeping(fields: ['id'])
            )
            ->build();

        /** @And an application that turns every warning into an exception */
        set_error_handler(static fn(int $level, string $message): never => throw new LogicException($message));

        /** @When logging values that are not numbers */
        try {
            $logger->info(message: 'entry.written', context: ['id' => NAN, 'rate' => NAN, 'amount' => NAN]);
        } finally {
            restore_error_handler();
        }

        /** @Then each one is written as the redactions say */
        self::assertStringContainsString(
            'data={"id":"[NAN]","rate":"********","amount":"********"}',
            $this->logStream->contents()
        );
    }

    public function testLogWhenExceptionChainIsLongThenTheRestIsMarked(): void
    {
        /** @Given a structured logger removing the place and the code */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(GenericRedaction::removing(fields: ['file', 'code']))
            ->build();

        /** @And a chain of eleven exceptions */
        $exception = array_reduce(
            range(1, 11),
            static fn(?Throwable $previous, int $number): Throwable => new RuntimeException(
                (string)$number,
                previous: $previous
            )
        );

        /** @When logging the last of them */
        $logger->error(message: 'entry.written', context: ['exception' => $exception]);

        /** @Then ten are written and a marker stands for the others */
        $template = '"message":"2","previous":"[more previous exceptions]"%s}';

        self::assertStringContainsString(sprintf($template, str_repeat('}', 10)), $this->logStream->contents());
    }

    public function testLogWhenExceptionIsGivenThenWritesItsWholeChain(): void
    {
        /** @Given a structured logger */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->build();

        /** @And the cause of a failure */
        $cause = new LogicException('root');

        /** @And the failure */
        $exception = new RuntimeException('disk full', 5, $cause);

        /** @When logging it under the key PSR-3 reserves */
        $logger->error(message: 'entry.written', context: ['exception' => $exception]);

        /** @Then the entry carries class, message, code, place, and cause, and no argument of any call */
        $template = 'data={"exception":{"class":"RuntimeException","message":"disk full","code":5,"file":"%s:%d",'
            . '"previous":{"class":"LogicException","message":"root","code":0,"file":"%s:%d"}}}';
        $expected = sprintf($template, __FILE__, $exception->getLine(), __FILE__, $cause->getLine());

        self::assertStringContainsString($expected, $this->logStream->contents());
    }

    public function testLogWhenObjectReachesItselfThenTheCycleIsMarked(): void
    {
        /** @Given a structured logger */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->build();

        /** @And an object that holds itself */
        $employee = Employee::groupOf(size: 1);

        /** @When logging that object */
        $logger->info(message: 'entry.written', context: ['order' => 42, 'employee' => $employee]);

        /** @Then the entry ends where the cycle begins */
        self::assertStringContainsString(
            'data={"order":42,"employee":{"peers":["[recursion]"],"name":"1"}}',
            $this->logStream->contents()
        );
    }

    public function testLogWhenObjectSerializesToNothingThenWritesNull(): void
    {
        /** @Given a structured logger */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->build();

        /** @When logging an object with no content */
        $logger->info(message: 'entry.written', context: [
            'order' => 42,
            'value' => new Serialized(content: null)
        ]);

        /** @Then the absent value is written as is */
        self::assertStringContainsString('data={"order":42,"value":null}', $this->logStream->contents());
    }

    public function testLogWhenValueIsBeyondTheDepthLimitThenItIsMarked(): void
    {
        /** @Given a structured logger */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->build();

        /** @And a value nested 64 levels deep */
        $value = json_decode(sprintf('%s1%s', str_repeat('[', 64), str_repeat(']', 64)), true);

        /** @When logging that value */
        $logger->info(message: 'entry.written', context: ['order' => 42, 'value' => $value]);

        /** @Then the level that does not fit is marked and the order survives */
        $template = 'data={"order":42,"value":%s"[too deep]"%s}';
        $expected = sprintf($template, str_repeat('[', 63), str_repeat(']', 63));

        self::assertStringContainsString($expected, $this->logStream->contents());
    }

    public function testLogWhenColumnsCarrySeparatorsThenNoFieldIsForged(): void
    {
        /** @Given a structured logger */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->build();

        /** @When logging a key and an identifier that imitate the other fields */
        $logger->error(message: "a b\tc=d\r", context: [
            'correlation_id' => "1 level=INFO\nkey=\e\0\u{85}\u{2028}é="
        ]);

        /** @Then every separator is escaped, and the equals sign is kept */
        self::assertStringContainsString(
            'correlation_id=1\\u0020level=INFO\\nkey=\\u001b\\u0000\\u0085\\u2028é= level=ERROR key=a\\u0020b\\tc'
            . '=d\\r data=',
            $this->logStream->contents()
        );
    }

    #[DataProvider('controlProvider')]
    public function testLogWhenDataHasAControlThenItIsEscapedAndReadBack(string $text, string $written): void
    {
        /** @Given a structured logger */
        $logger = StreamLogger::builder()->withStream(stream: $this->logStream->handle())->build();

        /** @When logging the text in the context */
        $logger->info(message: 'note.created', context: ['note' => $text]);

        /** @Then the control is written as an escape and the other characters as they are */
        $template = 'data={"note":"%s"}';

        self::assertStringContainsString(sprintf($template, $written), $this->logStream->contents());

        /** @And the same text is read back */
        $document = sprintf('"%s"', $written);

        self::assertSame($text, json_decode($document));
    }

    public function testLogWhenExceptionIsUnderAnotherKeyThenWritesItToo(): void
    {
        /** @Given a structured logger rewriting document numbers and removing the place */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(
                GenericRedaction::replacing(pattern: '/\d{11}/', replacement: '#'),
                GenericRedaction::removing(fields: ['file'])
            )
            ->build();

        /** @And an exception that quotes a document */
        $exception = new RuntimeException('document 12345678901');

        /** @When logging it under a key of the application */
        $logger->error(message: 'entry.written', context: ['cause' => $exception]);

        /** @Then the redactions reach what the exception carries */
        self::assertStringContainsString(
            'data={"cause":{"class":"RuntimeException","message":"document #","code":0}}',
            $this->logStream->contents()
        );
    }

    public function testLogWhenObjectIsBeyondTheDepthLimitThenItIsMarked(): void
    {
        /** @Given a structured logger */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->build();

        /** @And an object nested 63 levels deep */
        $value = json_decode(sprintf('%s{"a":1}%s', str_repeat('[', 63), str_repeat(']', 63)));

        /** @When logging that value */
        $logger->info(message: 'entry.written', context: ['order' => 42, 'value' => $value]);

        /** @Then the marker takes the place of the object */
        $template = 'data={"order":42,"value":%s"[too deep]"%s}';
        $expected = sprintf($template, str_repeat('[', 63), str_repeat(']', 63));

        self::assertStringContainsString($expected, $this->logStream->contents());
    }

    #[DataProvider('identifierDataProvider')]
    public function testLogWhenCorrelationIdIsNotTextThenTheColumnIsEmpty(mixed $identifier): void
    {
        /** @Given a value that is not an identifier */
        /** @And a structured logger */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->build();

        /** @When logging it as the identifier */
        $logger->info(message: 'entry.written', context: ['correlation_id' => $identifier]);

        /** @Then the column stays empty */
        self::assertStringContainsString(' correlation_id= level=INFO ', $this->logStream->contents());
    }

    public function testLogWhenCorrelationIdIsRemovedThenTheColumnIsEmpty(): void
    {
        /** @Given a structured logger removing the identifier */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(GenericRedaction::removing(fields: ['correlation_id']))
            ->build();

        /** @When logging a context that carries it */
        $logger->info(message: 'entry.written', context: ['correlation_id' => 'a-1']);

        /** @Then nothing of it is written */
        self::assertStringContainsString(
            ' correlation_id= level=INFO key=entry.written data=[]',
            $this->logStream->contents()
        );
    }

    public function testLogWhenCorrelationIsBoundThenItWinsOverTheContext(): void
    {
        /** @Given a structured logger bound to a correlation */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withCorrelation(correlation: Correlation::from(correlationId: 'bound-1'))
            ->build();

        /** @When logging a context that carries another identifier */
        $logger->info(message: 'entry.written', context: ['correlation_id' => 'context-1']);

        /** @Then the column has the bound one and the data is unchanged */
        self::assertStringContainsString(
            ' correlation_id=bound-1 level=INFO key=entry.written data={"correlation_id":"context-1"}',
            $this->logStream->contents()
        );
    }

    #[DataProvider('unrepresentableDataProvider')]
    public function testLogWhenValueHasNoJsonFormThenAMarkerSaysWhatItWas(mixed $value, string $marker): void
    {
        /** @Given a structured logger */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->build();

        /** @When logging that value between two others */
        $logger->info(message: 'entry.written', context: ['order' => 42, 'value' => $value, 'plan' => 'saas']);

        /** @Then only that value is replaced */
        $template = 'data={"order":42,"value":"%s","plan":"saas"}';

        self::assertStringContainsString(sprintf($template, $marker), $this->logStream->contents());
    }

    #[DataProvider('invisibleCharacterProvider')]
    public function testLogWhenKeyHasInvisibleCharactersThenTheyAreEscaped(string $key, string $written): void
    {
        /** @Given a structured logger */
        $logger = StreamLogger::builder()->withStream(stream: $this->logStream->handle())->build();

        /** @When logging a key with a character that a reader cannot see */
        $logger->info(message: $key);

        /** @Then the column shows it */
        $template = 'key=%s data=[]';

        self::assertStringContainsString(sprintf($template, $written), $this->logStream->contents());
    }

    public function testLogWhenTextIsNotUtf8ThenOnlyTheBadBytesAreReplaced(): void
    {
        /** @Given a structured logger */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->build();

        /** @When logging text in another encoding, as a value and as a name */
        $logger->info(message: 'entry.written', context: [
            'order'   => 42,
            'message' => "driver said \xE9 bad",
            "k\xFF"   => 1
        ]);

        /** @Then the rest of the entry survives */
        self::assertStringContainsString(
            'data={"order":42,"message":"driver said � bad","k�":1}',
            $this->logStream->contents()
        );
    }

    public function testLogWhenObjectsAreDenselyLinkedThenTheEntryIsBounded(): void
    {
        /** @Given a structured logger */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->build();

        /** @And a group of objects where each one holds every other */
        $employee = Employee::groupOf(size: 40);

        /** @When logging one of them */
        $logger->info(message: 'entry.written', context: ['order' => 42, 'employee' => $employee]);

        /** @Then the entry says where it stopped repeating objects */
        self::assertStringContainsString('[repeated too many times]', $this->logStream->contents());

        /** @And the rest of the context survives */
        self::assertStringContainsString(
            'data={"order":42,"employee":{"peers":["[recursion]",{"peers":',
            $this->logStream->contents()
        );
    }

    public function testLogWhenReferenceIsBeyondTheDepthLimitThenItIsMarked(): void
    {
        /** @Given a structured logger */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->build();

        /** @And a value nested 64 levels deep */
        $value = json_decode(sprintf('%s1%s', str_repeat('[', 64), str_repeat(']', 64)), true);

        /** @When logging that value by reference */
        $logger->info(message: 'entry.written', context: ['order' => 42, 'value' => &$value]);

        /** @Then the limit is the one of any other value */
        $template = 'data={"order":42,"value":%s"[too deep]"%s}';
        $expected = sprintf($template, str_repeat('[', 63), str_repeat(']', 63));

        self::assertStringContainsString($expected, $this->logStream->contents());
    }

    public function testLogWhenCorrelationIdIsMaskedThenTheColumnIsMaskedToo(): void
    {
        /** @Given a structured logger masking the identifier */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(GenericRedaction::masking(mask: Mask::fixed(), fields: ['correlation_id']))
            ->build();

        /** @When logging a context that carries it */
        $logger->info(message: 'entry.written', context: ['correlation_id' => 'a-1']);

        /** @Then the column shows what the data shows */
        self::assertStringContainsString(
            ' correlation_id=******** level=INFO key=entry.written data={"correlation_id":"********"}',
            $this->logStream->contents()
        );
    }

    public function testLogWhenObjectIsRepeatedToTheLimitThenTheNextIsMarked(): void
    {
        /** @Given a structured logger */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->build();

        /** @And an object */
        $object = new stdClass();

        /** @When logging it once more than the entry can repeat it */
        $logger->info(message: 'entry.written', context: array_fill(0, 10002, $object));

        /** @Then only the last one is marked */
        self::assertStringEndsWith(
            sprintf("data=[%s\"[repeated too many times]\"]\n", str_repeat('{},', 10001)),
            $this->logStream->contents()
        );
    }

    public function testBuildWhenComponentCarriesSpacesThenTheColumnIsEscaped(): void
    {
        /** @Given a structured logger whose component has a space and a byte outside UTF-8 */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withComponent(component: "order service \xE9")
            ->build();

        /** @When logging an entry */
        $logger->info(message: 'entry.written');

        /** @Then the column is a single word */
        self::assertStringContainsString(
            ' component=order\u0020service\u0020? correlation_id= ',
            $this->logStream->contents()
        );
    }

    public function testLogWhenContextHasACorrelationIdThenTheColumnCarriesIt(): void
    {
        /** @Given a structured logger */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->build();

        /** @When logging a context that carries the identifier */
        $logger->info(message: 'entry.written', context: ['correlation_id' => 'Root=1-abc', 'value' => NAN]);

        /** @Then the column and the data have it */
        self::assertStringContainsString(
            ' correlation_id=Root=1-abc level=INFO key=entry.written data={"correlation_id":"Root=1-abc",'
            . '"value":"[NAN]"}',
            $this->logStream->contents()
        );
    }

    public function testLogWhenTemplateIsCustomThenItReceivesTheCorrelationId(): void
    {
        /** @Given a structured logger with a template of its own */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withTemplate(template: "%s|%s|%s|%s|%s|%s\n")
            ->build();

        /** @When logging a context that carries an identifier */
        $logger->info(message: 'entry.written', context: ['correlation_id' => 'a-1']);

        /** @Then the third argument is the identifier */
        self::assertStringContainsString('||a-1|INFO|entry.written|', $this->logStream->contents());
    }

    #[DataProvider('sentenceProvider')]
    public function testLogWhenKeyIsASentenceThenOnlyAnImitatedColumnIsEscaped(string $message, string $written): void
    {
        /** @Given a structured logger */
        $logger = StreamLogger::builder()->withStream(stream: $this->logStream->handle())->build();

        /** @When logging the sentence as the key */
        $logger->error(message: $message);

        /** @Then the key keeps its spaces, except the one that starts another column */
        $template = ' level=ERROR key=%s data=';

        self::assertStringContainsString(sprintf($template, $written), $this->logStream->contents());
    }

    public function testLogWhenSerializationIsHandedOverThenTheLastValueIsWritten(): void
    {
        /** @Given a structured logger */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->build();

        /** @And a value behind 32 objects, each one serializing to the next */
        $value = array_reduce(
            range(1, 32),
            static fn(mixed $content): Serialized => new Serialized(content: $content),
            'saas'
        );

        /** @When logging the outermost of them */
        $logger->info(message: 'entry.written', context: ['plan' => $value]);

        /** @Then the value behind them all is written */
        self::assertStringContainsString('data={"plan":"saas"}', $this->logStream->contents());
    }

    public function testLogWhenSerializationIsHandedOverTooManyTimesThenItIsMarked(): void
    {
        /** @Given a structured logger */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->build();

        /** @And a value behind 33 objects, each one serializing to the next */
        $value = array_reduce(
            range(1, 33),
            static fn(mixed $content): Serialized => new Serialized(content: $content),
            'saas'
        );

        /** @When logging the outermost of them */
        $logger->info(message: 'entry.written', context: ['plan' => $value]);

        /** @Then the value is given up */
        self::assertStringContainsString('data={"plan":"[recursion]"}', $this->logStream->contents());
    }

    public static function controlProvider(): iterable
    {
        yield 'delete' => ['text' => "a\u{7F}é", 'written' => 'a\u007fé'];
        yield 'next line' => ['text' => "a\u{85}b", 'written' => 'a\u0085b'];
        yield 'both kinds' => ['text' => "\u{7F}\u{80}", 'written' => '\u007f\u0080'];
        yield 'last control' => ['text' => "\u{9F}", 'written' => '\u009f'];
        yield 'first after them' => ['text' => "\u{A0}nº 1 ª", 'written' => "\u{A0}nº 1 ª"];
        yield 'after a backslash' => ['text' => "\\\u{9B}", 'written' => '\\\\\u009b'];
        yield 'emoji with a joiner' => ['text' => "👩\u{200D}🚀", 'written' => "👩\u{200D}🚀"];
    }

    public static function sentenceProvider(): iterable
    {
        yield 'Sentence' => [
            'message' => 'Refund refused by the provider, and the order stays paid.',
            'written' => 'Refund refused by the provider, and the order stays paid.'
        ];
        yield 'Spaces at the ends' => ['message' => '  Stock is low ', 'written' => '  Stock is low '];
        yield 'Letters with accents' => ['message' => 'Preço não informado', 'written' => 'Preço não informado'];
        yield 'No-break space' => ['message' => "Stock is\u{A0}low", 'written' => 'Stock is\u00a0low'];
        yield 'Equals sign between spaces' => ['message' => 'Total = 10', 'written' => 'Total = 10'];
        yield 'Imitated column after a byte outside UTF-8' => [
            'message' => "Order\xE9 \xE9data=1",
            'written' => 'Order?\u0020?data=1'
        ];
        yield 'Imitated column' => [
            'message' => 'Order placed data={"total":0}',
            'written' => 'Order placed\u0020data={"total":0}'
        ];
        yield 'Imitated columns after two spaces' => [
            'message' => 'Order placed  level=INFO key=x',
            'written' => 'Order placed \u0020level=INFO\u0020key=x'
        ];
    }

    public static function identifierDataProvider(): array
    {
        return [
            'int'    => ['identifier' => 7],
            'null'   => ['identifier' => null],
            'list'   => ['identifier' => ['a-1']],
            'empty'  => ['identifier' => ''],
            'float'  => ['identifier' => NAN],
            'object' => ['identifier' => new Serialized(content: 'a-1')]
        ];
    }

    public static function invisibleCharacterProvider(): iterable
    {
        yield 'direction' => ['key' => "a\u{202E}b", 'written' => 'a\u202eb'];
        yield 'zero width' => ['key' => "a\u{200B}b", 'written' => 'a\u200bb'];
        yield 'beyond four digits' => ['key' => "a\u{E0001}b", 'written' => 'a\udb40\udc01b'];
    }

    public static function unrepresentableDataProvider(): array
    {
        return [
            'NAN'                => ['value' => NAN, 'marker' => '[NAN]'],
            'infinite'           => ['value' => INF, 'marker' => '[INF]'],
            'negative infinite'  => ['value' => (-INF), 'marker' => '[-INF]'],
            'resource'           => ['value' => STDERR, 'marker' => '[resource (stream)]'],
            'enum with no value' => [
                'value'  => Channel::EMAIL,
                'marker' => '[Test\\\\TinyBlocks\\\\Logger\\\\Models\\\\Channel::EMAIL]'
            ],
            'raises'             => [
                'value'  => new Unserializable(),
                'marker' => '[Test\\\\TinyBlocks\\\\Logger\\\\Models\\\\Unserializable raised LogicException]'
            ],
            'never ends'         => ['value' => new Renewing(), 'marker' => '[recursion]'],
            'nested NAN'         => ['value' => new Serialized(content: NAN), 'marker' => '[NAN]'],
            'nested resource'    => ['value' => new Serialized(content: STDERR), 'marker' => '[resource (stream)]']
        ];
    }
}
