<?php

declare(strict_types=1);

namespace Test\TinyBlocks\Logger\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;
use Test\TinyBlocks\Logger\Models\CardRedaction;
use Test\TinyBlocks\Logger\Models\Credentials;
use Test\TinyBlocks\Logger\Models\CredentialsRedaction;
use Test\TinyBlocks\Logger\Models\Employee;
use Test\TinyBlocks\Logger\Models\FieldAddition;
use Test\TinyBlocks\Logger\Models\Order;
use Test\TinyBlocks\Logger\Models\OrderRedaction;
use Test\TinyBlocks\Logger\Models\Serialized;
use TinyBlocks\Logger\Redactions\GenericRedaction;
use TinyBlocks\Logger\Redactions\Mask;
use TinyBlocks\Logger\Redactions\Redaction;
use TinyBlocks\Logger\Redactions\SecretRedaction;
use TinyBlocks\Logger\StreamLogger;
use TinyBlocks\Logger\StreamLoggerBuilder;

final class CustomRedactionTest extends TestCase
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

    #[DataProvider('parentDataProvider')]
    public function testRedactWhenParentIsInsideAnObjectThenItIsReached(mixed $order, string $expected): void
    {
        /** @Given a structured logger applying a strategy of the application under one parent */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(GenericRedaction::under(parent: 'customer', redaction: new CardRedaction()))
            ->build();

        /** @When logging an order that holds the parent */
        $logger->info(message: 'entry.written', context: ['order' => $order]);

        /** @Then the strategy is applied inside the parent, and the rest is written as it was */
        self::assertStringContainsString(sprintf('data={"order":%s}', $expected), $this->logStream->contents());
    }

    public function testRedactWhenStrategyNamesItsParameterThenItIsApplied(): void
    {
        /** @Given a structured logger with a strategy that gives its parameter a name of its own */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(new CardRedaction())
            ->build();

        /** @When logging the field the strategy knows */
        $logger->info(message: 'entry.written', context: ['card' => '4111']);

        /** @Then the strategy is applied */
        self::assertStringContainsString('data={"card":"[card]"}', $this->logStream->contents());
    }

    public function testRedactWhenParentIsInAnObjectThenLaterStrategiesSeeIt(): void
    {
        /** @Given a structured logger with a scoped strategy declared before one that replaces every order */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(
                GenericRedaction::under(parent: 'customer', redaction: new CardRedaction()),
                new OrderRedaction()
            )
            ->build();

        /** @When logging an order that holds the parent */
        $logger->info(message: 'entry.written', context: ['order' => new Order(customer: ['card' => '4111'])]);

        /** @Then the later strategy receives the order as it was logged */
        self::assertStringContainsString('data={"order":"[order]"}', $this->logStream->contents());
    }

    public function testRedactWhenParentIsReachedThenItsNeighborsStayAsLogged(): void
    {
        /** @Given a structured logger with a scoped strategy declared before one that replaces a type */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(
                GenericRedaction::under(parent: 'customer', redaction: new CardRedaction()),
                GenericRedaction::under(parent: 'order', redaction: new CredentialsRedaction())
            )
            ->build();

        /** @And an order with the parent and an object of that type */
        $order = new Order(customer: ['card' => '4111'])->relateTo(
            related: new Credentials(user: 'ana', password: 'pw')
        );

        /** @When logging it */
        $logger->info(message: 'entry.written', context: ['order' => $order]);

        /** @Then both strategies are applied */
        self::assertStringContainsString(
            'data={"order":{"related":"[credentials]","customer":{"card":"[card]"}}}',
            $this->logStream->contents()
        );
    }

    #[DataProvider('protectedDataProvider')]
    public function testRedactWhenObjectIsOpenedThenTheOtherStrategiesHoldInIt(
        array $context,
        string $expected,
        StreamLoggerBuilder $builder
    ): void {
        /** @Given a structured logger with a strategy declared beside the one of the parent */
        $logger = $builder->withStream(stream: $this->logStream->handle())->build();

        /** @When logging objects that are opened to reach the parent */
        $logger->info(message: 'entry.written', context: $context);

        /** @Then every strategy is applied inside them */
        self::assertStringContainsString(sprintf('data=%s', $expected), $this->logStream->contents());
    }

    public function testRedactWhenObjectsAreCircularThenLaterStrategiesSeeThem(): void
    {
        /** @Given a structured logger with a scoped strategy declared before one that replaces every order */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(
                GenericRedaction::under(parent: 'client', redaction: new CardRedaction()),
                new OrderRedaction()
            )
            ->build();

        /** @And an order */
        $order = new Order(customer: null);

        /** @And another one that refers to it, and the other way around */
        $order->relateTo(related: new Order(customer: null)->relateTo(related: $order));

        /** @When logging it, with no such parent in it */
        $logger->info(message: 'entry.written', context: ['order' => $order]);

        /** @Then the later strategy receives the order as it was logged */
        self::assertStringContainsString('data={"order":"[order]"}', $this->logStream->contents());
    }

    public function testRedactWhenObjectsAreDenselyLinkedThenTheParentIsMasked(): void
    {
        /** @Given a structured logger applying a strategy of the application under one parent */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(GenericRedaction::under(parent: 'customer', redaction: new CardRedaction()))
            ->build();

        /** @And an order related to a group of objects where each one holds every other */
        $order = new Order(customer: ['card' => '4111'])->relateTo(related: Employee::groupOf(size: 40));

        /** @When logging it */
        $logger->info(message: 'entry.written', context: ['order' => $order]);

        /** @Then the strategy is applied, and the entry says where it stopped repeating objects */
        self::assertStringContainsString('data={"order":{"related":{"peers":', $this->logStream->contents());
        self::assertStringContainsString('[repeated too many times]', $this->logStream->contents());
        self::assertStringContainsString('"customer":{"card":"[card]"}}}', $this->logStream->contents());
    }

    public function testRedactWhenScopeIsAbsentThenLaterStrategiesSeeTheObject(): void
    {
        /** @Given a structured logger with a scoped strategy declared before one that replaces a type */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(
                GenericRedaction::under(parent: 'customer', redaction: new CardRedaction()),
                new CredentialsRedaction()
            )
            ->build();

        /** @When logging an object of that type with no such parent in it */
        $logger->info(message: 'entry.written', context: ['login' => new Credentials(user: 'ana', password: 'pw')]);

        /** @Then the later strategy receives it as it was logged */
        self::assertStringContainsString('data={"login":"[credentials]"}', $this->logStream->contents());
    }

    public function testRedactWhenParentHoldsAnArrayThatRepeatsThenItEndsAtTheLoop(): void
    {
        /** @Given a payload with an object under the parent */
        $payload = ['customer' => ['card' => '4111'], 'holder' => new stdClass()];

        /** @And that object holding the payload again */
        $payload['holder']->payload = &$payload;

        /** @And a structured logger applying a strategy of the application under one parent */
        $logger = StreamLogger::builder()
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions(GenericRedaction::under(parent: 'customer', redaction: new CardRedaction()))
            ->build();

        /** @When logging the payload by reference */
        $logger->info(message: 'entry.written', context: ['payload' => &$payload]);

        /** @Then the value under the parent is written nowhere */
        self::assertStringNotContainsString('4111', $this->logStream->contents());
    }

    #[DataProvider('precedingDataProvider')]
    public function testRedactWhenStrategyIsAppliedThenItReceivesThePreviousOutput(
        string $expected,
        StreamLoggerBuilder $builder
    ): void {
        /** @Given a strategy that writes what it receives as PHP writes it */
        $receipt = new class () implements Redaction {
            public function redact(array $payload): array
            {
                return ['token' => var_export($payload['token'], true)];
            }
        };

        /** @And a structured logger applying it after the preceding ones */
        $logger = $builder
            ->withStream(stream: $this->logStream->handle())
            ->withRedactions($receipt)
            ->build();

        /** @When logging a number JSON cannot represent */
        $logger->info(message: 'entry.written', context: ['token' => INF]);

        /** @Then the strategy received what the preceding ones returned */
        self::assertStringContainsString(sprintf('data={"token":"%s"}', $expected), $this->logStream->contents());
    }

    public static function parentDataProvider(): array
    {
        $card = ['card' => '4111'];
        $circular = new Order(customer: $card);
        $circular->relateTo(related: ['back' => new Order(customer: null)->relateTo(related: $circular)]);
        $customer = (object)$card;
        $customer->customer = $customer;

        return [
            'array in an object'        => [
                'order'    => new Order(customer: $card),
                'expected' => '{"related":null,"customer":{"card":"[card]"}}'
            ],
            'object in an object'       => [
                'order'    => new Order(customer: (object)$card),
                'expected' => '{"related":null,"customer":{"card":"[card]"}}'
            ],
            'serialized object'         => [
                'order'    => new Serialized(content: ['customer' => $card]),
                'expected' => '{"customer":{"card":"[card]"}}'
            ],
            'list of objects'           => [
                'order'    => [new Order(customer: $card), (object)['id' => 7]],
                'expected' => '[{"related":null,"customer":{"card":"[card]"}},{"id":7}]'
            ],
            'object several levels up'  => [
                'order'    => (object)['line' => [(object)['order' => new Order(customer: $card)]]],
                'expected' => '{"line":[{"order":{"related":null,"customer":{"card":"[card]"}}}]}'
            ],
            'empty object next to it'   => [
                'order'    => new Order(customer: $card)->relateTo(related: new stdClass()),
                'expected' => '{"related":{},"customer":{"card":"[card]"}}'
            ],
            'numbered object above it'  => [
                'order'    => (object)[['customer' => $card]],
                'expected' => '{"0":{"customer":{"card":"[card]"}}}'
            ],
            'object found again'        => [
                'order'    => $circular,
                'expected' => '{"related":{"back":{"related":"[recursion]","customer":null}},'
                    . '"customer":{"card":"[card]"}}'
            ],
            'parent found again'        => [
                'order'    => ['customer' => $customer],
                'expected' => '{"customer":{"card":"[card]","customer":"[recursion]"}}'
            ],
            'scalar and null under it'  => [
                'order'    => new Order(customer: null)->relateTo(related: ['customer' => new Serialized(content: 7)]),
                'expected' => '{"related":{"customer":7},"customer":null}'
            ],
            'resource next to it'       => [
                'order'    => new Order(customer: $card)->relateTo(related: STDERR),
                'expected' => '{"related":"[resource (stream)]","customer":{"card":"[card]"}}'
            ]
        ];
    }

    public static function precedingDataProvider(): array
    {
        return [
            'nothing'            => ['expected' => "'[INF]'", 'builder' => StreamLogger::builder()],
            'a named one'        => [
                'expected' => "'***'",
                'builder'  => StreamLogger::builder()->withRedactions(
                    GenericRedaction::masking(mask: Mask::fixed(length: 3), fields: ['token'])
                )
            ],
            'another custom one' => [
                'expected' => 'NAN',
                'builder'  => StreamLogger::builder()->withRedactions(new FieldAddition(name: 'token', value: NAN))
            ]
        ];
    }

    public static function protectedDataProvider(): array
    {
        $secrets = SecretRedaction::default();
        $cards = GenericRedaction::under(parent: 'customer', redaction: new CardRedaction());
        $customer = ['card' => '4111', 'token' => 'abc'];
        $order = (object)['customer' => $customer, 'password' => 'hunter2'];
        $both = StreamLogger::builder()->withRedactions($secrets, $cards);
        $login = new Credentials(user: 'ana', password: 'hunter2');
        $cart = (object)['customer' => ['card' => '4111'], 'credentials' => (object)['user' => 'ana']];
        $cart->credentials->cart = $cart;
        $masked = '{"card":"[card]","token":"********"}';

        return [
            'parent is an object'          => [
                'context'  => ['customer' => (object)$customer],
                'expected' => sprintf('{"customer":%s}', $masked),
                'builder'  => $both
            ],
            'object above the parent'      => [
                'context'  => ['order' => $order],
                'expected' => sprintf('{"order":{"customer":%s,"password":"********"}}', $masked),
                'builder'  => $both
            ],
            'objects inside each other'    => [
                'context'  => ['cart' => (object)['order' => $order, 'jwt' => 'abc']],
                'expected' => sprintf(
                    '{"cart":{"order":{"customer":%s,"password":"********"},"jwt":"********"}}',
                    $masked
                ),
                'builder'  => $both
            ],
            'field removed before'         => [
                'context'  => ['order' => $order],
                'expected' => '{"order":{"customer":{"card":"[card]","token":"abc"}}}',
                'builder'  => StreamLogger::builder()->withRedactions(
                    GenericRedaction::removing(fields: ['password']),
                    $cards
                )
            ],
            'field masked in one place'    => [
                'context'  => ['order' => $order, 'other' => $order],
                'expected' => '{"order":{"customer":{"card":"[card]","token":"***"},"password":"hunter2"},'
                    . '"other":{"customer":{"card":"[card]","token":"abc"},"password":"hunter2"}}',
                'builder'  => StreamLogger::builder()->withRedactions(
                    GenericRedaction::under(
                        parent: 'order',
                        redaction: GenericRedaction::masking(mask: Mask::fixed(length: 3), fields: ['token'])
                    ),
                    $cards
                )
            ],
            'object hidden afterwards'     => [
                'context'  => ['order' => $order],
                'expected' => '{"order":"********"}',
                'builder'  => StreamLogger::builder()->withRedactions(
                    $cards,
                    GenericRedaction::masking(mask: Mask::fixed(), fields: ['order'])
                )
            ],
            'hidden object with a loop'    => [
                'context'  => ['cart' => $cart],
                'expected' => '{"cart":{"customer":{"card":"[card]"},"credentials":"********"}}',
                'builder'  => StreamLogger::builder()->withRedactions($cards, $secrets)
            ],
            'parent hidden afterwards'     => [
                'context'  => ['order' => (object)['customer' => (object)$customer]],
                'expected' => '{"order":{"customer":"********"}}',
                'builder'  => StreamLogger::builder()->withRedactions(
                    $cards,
                    GenericRedaction::masking(mask: Mask::fixed(), fields: ['customer'])
                )
            ],
            'two parents in an object'     => [
                'context'  => ['order' => (object)['owner' => $customer, 'customer' => $customer]],
                'expected' => sprintf('{"order":{"owner":%s,"customer":%s}}', $masked, $masked),
                'builder'  => StreamLogger::builder()->withRedactions(
                    $secrets,
                    GenericRedaction::under(parent: 'owner', redaction: new CardRedaction()),
                    $cards
                )
            ],
            'parent hidden in one place'   => [
                'context'  => ['account' => ['customer' => (object)$customer]],
                'expected' => '{"account":{"customer":"********"}}',
                'builder'  => StreamLogger::builder()->withRedactions(
                    $cards,
                    GenericRedaction::under(
                        parent: 'account',
                        redaction: GenericRedaction::masking(mask: Mask::fixed(), fields: ['customer'])
                    )
                )
            ],
            'parent itself hidden'         => [
                'context'  => ['customer' => (object)$customer],
                'expected' => '{"customer":"********"}',
                'builder'  => StreamLogger::builder()->withRedactions(
                    $cards,
                    GenericRedaction::masking(mask: Mask::fixed(), fields: ['customer'])
                )
            ],
            'type replaced afterwards'     => [
                'context'  => ['login' => (object)['customer' => $customer, 'owner' => $login]],
                'expected' => sprintf('{"login":{"customer":%s,"owner":"[credentials]"}}', $masked),
                'builder'  => StreamLogger::builder()->withRedactions(
                    $secrets,
                    $cards,
                    GenericRedaction::under(parent: 'login', redaction: new CredentialsRedaction())
                )
            ],
            'type replaced in the parent'  => [
                'context'  => ['customer' => (object)['customer' => $login, 'token' => 'abc']],
                'expected' => '{"customer":{"customer":"[credentials]","token":"********"}}',
                'builder'  => StreamLogger::builder()->withRedactions(
                    $secrets,
                    GenericRedaction::under(parent: 'customer', redaction: new CredentialsRedaction())
                )
            ],
            'parent inside another parent' => [
                'context'  => ['order' => ['items' => (object)['customer' => $customer, 'password' => 'hunter2']]],
                'expected' => sprintf('{"order":{"items":{"customer":%s,"password":"********"}}}', $masked),
                'builder'  => StreamLogger::builder()->withRedactions(
                    $secrets,
                    GenericRedaction::under(parent: 'order', redaction: $cards)
                )
            ],
            'another strategy between'     => [
                'context'  => ['order' => $order],
                'expected' => sprintf('{"order":{"customer":%s,"password":"********"},"plan":"saas"}', $masked),
                'builder'  => StreamLogger::builder()->withRedactions(
                    $secrets,
                    new FieldAddition(name: 'plan', value: 'saas'),
                    $cards
                )
            ]
        ];
    }
}
