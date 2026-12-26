# Logger

[![License](https://img.shields.io/badge/license-MIT-green)](https://github.com/tiny-blocks/logger/blob/main/LICENSE)

* [Overview](#overview)
* [Installation](#installation)
* [How to use](#how-to-use)
    + [Writing logs](#writing-logs)
    + [Correlating entries](#correlating-entries)
    + [Setting a minimum level](#setting-a-minimum-level)
    + [Logging exceptions and objects](#logging-exceptions-and-objects)
    + [Redacting sensitive data](#redacting-sensitive-data)
        - [Redactions by kind of data](#redactions-by-kind-of-data)
        - [How fields are matched](#how-fields-are-matched)
        - [URLs, query parameters, and filters](#urls-query-parameters-and-filters)
        - [Masking any field](#masking-any-field)
        - [Allowing, removing, and rewriting](#allowing-removing-and-rewriting)
        - [Limiting a redaction to one branch](#limiting-a-redaction-to-one-branch)
        - [Writing a redaction](#writing-a-redaction)
    + [Changing the template](#changing-the-template)
    + [Publishing metrics](#publishing-metrics)
        - [Fields, dimensions, and units](#fields-dimensions-and-units)
        - [Refused dimensions](#refused-dimensions)
        - [Other metric backends](#other-metric-backends)
    + [Testing](#testing)
* [FAQ](#faq)
* [License](#license)
* [Contributing](#contributing)

## Overview

A [PSR-3](https://www.php-fig.org/psr/psr-3/) logger that writes one structured line per entry, with the time, the
component, the correlation id, the level, a key, and the data as JSON. It can mask passwords, documents, emails, and
other sensitive data before the line is written, and publish metrics on the same stream.

It writes to a stream, `STDERR` by default, and leaves storage, rotation, and delivery to the platform that collects the
output.

## Installation

```bash
composer require tiny-blocks/logger
```

## How to use

### Writing logs

Use a short and fixed key as the message, and put what varies in the context. All the PSR-3 levels are available:
`debug`, `info`, `notice`, `warning`, `error`, `critical`, `alert`, and `emergency`.

```php
<?php

declare(strict_types=1);

use TinyBlocks\Logger\StreamLogger;

$logger = StreamLogger::builder()
    ->withComponent(component: 'order-service')
    ->build();

$logger->info(message: 'order.placed', context: ['orderId' => 42]);
# 2026-02-21T16:00:00+00:00 component=order-service correlation_id= level=INFO key=order.placed data={"orderId":42}
```

| Builder method                    | Default              | Sets                                                              |
|-----------------------------------|----------------------|-------------------------------------------------------------------|
| `withStream(stream:)`             | `STDERR`             | The open stream that receives the lines.                          |
| `withTemplate(template:)`         | The line shown above | The [format of the line](#changing-the-template).                 |
| `withComponent(component:)`       | Empty                | The name of the system that logs.                                 |
| `withRedactions(...)`             | None                 | The [redactions](#redacting-sensitive-data), added to the others. |
| `withCorrelation(correlation:)`   | None                 | The [correlation id](#correlating-entries).                       |
| `withMinimumLevel(minimumLevel:)` | `LogLevel::DEBUG`    | The [lowest level](#setting-a-minimum-level) that is written.     |

Placeholders such as `{id}` in the message are not replaced.

### Correlating entries

A correlation id connects the entries of one request. `withCorrelation` returns a new logger, and the original one stays
as it was. It is also available on the builder.

```php
<?php

declare(strict_types=1);

use TinyBlocks\Logger\Correlation;
use TinyBlocks\Logger\StreamLogger;

$logger = StreamLogger::builder()->withComponent(component: 'payment-service')->build();

$correlated = $logger->withCorrelation(correlation: Correlation::from(correlationId: 'req-1'));

$correlated->info(message: 'payment.started');
# 2026-02-21T16:00:00+00:00 component=payment-service correlation_id=req-1 level=INFO key=payment.started data=[]
```

Without a correlation, a text under the `correlation_id` key of the context fills the column.
[tiny-blocks/http-correlation-id](https://github.com/tiny-blocks/http-correlation-id) logs with that key.

### Setting a minimum level

Entries below the minimum level are discarded.

```php
<?php

declare(strict_types=1);

use TinyBlocks\Logger\LogLevel;
use TinyBlocks\Logger\StreamLogger;

$logger = StreamLogger::builder()->withMinimumLevel(minimumLevel: LogLevel::WARNING)->build();

$logger->info(message: 'order.placed'); # Discarded.
$logger->warning(message: 'stock.low'); # Written.

LogLevel::CRITICAL->isAtLeast(threshold: LogLevel::WARNING); # true
```

`LogLevel::fromPsrLevel` reads a level from text, in any letter case. A level outside PSR-3 raises `UnknownLogLevel`,
also when it is passed to `log`.

### Logging exceptions and objects

An exception in the context is written with its class, message, code, file, line, and up to ten exceptions in the chain.
The stack trace and the arguments of the calls are not written.

```php
<?php

declare(strict_types=1);

use TinyBlocks\Logger\StreamLogger;

$logger = StreamLogger::builder()->withComponent(component: 'order-service')->build();

$logger->error(message: 'order.failed', context: ['exception' => new RuntimeException('Disk full.', 5)]);
# data={"exception":{"class":"RuntimeException","message":"Disk full.","code":5,"file":"/app/order.php:11"}}
```

Any other object is written as `json_encode` writes it. A value that JSON cannot represent, such as `NAN` or a resource,
is replaced by a marker like `[NAN]`, and the rest of the entry is written.

### Redacting sensitive data

Nothing is redacted by default. Give the logger one redaction for each kind of data to hide. They are applied in the
order given.

```php
<?php

declare(strict_types=1);

use TinyBlocks\Logger\Redactions\DocumentRedaction;
use TinyBlocks\Logger\Redactions\EmailRedaction;
use TinyBlocks\Logger\Redactions\SecretRedaction;
use TinyBlocks\Logger\StreamLogger;

$logger = StreamLogger::builder()
    ->withComponent(component: 'user-service')
    ->withRedactions(
        SecretRedaction::default(),
        EmailRedaction::default(),
        DocumentRedaction::from(fields: ['cpf', 'cnpj'], visibleSuffixLength: 3)
    )
    ->build();

$logger->info(message: 'user.registered', context: [
    'cpf'         => '12345678900',
    'email'       => 'john@example.com',
    'accessToken' => 'eyJhbGciOi'
]);
# data={"cpf":"********900","email":"jo**@example.com","accessToken":"********"}
```

**Redactions apply to the context only.** The message is written as it is, so never put sensitive data in it.

#### Redactions by kind of data

`default()` covers the fields below. `from(fields: [...])` covers the fields you name, with an optional number of
visible characters.

| Redaction             | Default fields                | Value              | Written as         | Option of `from`      |
|-----------------------|-------------------------------|--------------------|--------------------|-----------------------|
| `NameRedaction`       | `name`                        | `Gustavo`          | `Gu*****`          | `visiblePrefixLength` |
| `EmailRedaction`      | `email`                       | `john@example.com` | `jo**@example.com` | `visiblePrefixLength` |
| `PhoneRedaction`      | `phone`                       | `+5511999887766`   | `**********7766`   | `visibleSuffixLength` |
| `DocumentRedaction`   | `document`                    | `12345678900`      | `*********00`      | `visibleSuffixLength` |
| `BirthDateRedaction`  | `birth*date`, `date_of_birth` | `1990-07-21`       | `1990-**-**`       | `visiblePrefixLength` |
| `PostalCodeRedaction` | `post*code`, `zip*code`       | `01310-100`        | `013**-***`        | `visiblePrefixLength` |
| `SecretRedaction`     | Names of credentials          | `s3cr3t`           | `********`         | `fixedMaskLength`     |

`SecretRedaction::default()` covers any field whose name contains `token`, `secret`, `cookie`, `passwd`, `password`,
`passphrase`, `api_key`, `private_key`, `credentials`, or `authorization`. `BirthDateRedaction` keeps the first four
characters, so pass `visiblePrefixLength: 0` for dates that do not start with the year.

#### How fields are matched

* A field is matched at any depth of the context, in arrays and in the public properties of objects.
* The spelling does not count: `postal_code` also covers `postalCode`, `POSTAL-CODE`, and `postal.code`.
* `*` stands for any text: `*_name` covers `client_name` and `holderName`, but not `name`.
* When a matched field holds a list, every value of the list is masked. An object with several properties is hidden
  whole.
* **When a matched field holds an array with text keys, its values are not masked.** Only the keys inside it that match
  are. To hide all of them, use
  `GenericRedaction::under(parent: 'credentials', redaction: GenericRedaction::keeping(fields: []))`.

#### URLs, query parameters, and filters

These redactions look for sensitive data that no field name reveals.

```php
<?php

declare(strict_types=1);

use TinyBlocks\Logger\Redactions\FilterExpressionRedaction;
use TinyBlocks\Logger\Redactions\QueryParametersRedaction;
use TinyBlocks\Logger\Redactions\QueryStringRedaction;
use TinyBlocks\Logger\StreamLogger;

$logger = StreamLogger::builder()
    ->withComponent(component: 'client-gateway')
    ->withRedactions(
        QueryStringRedaction::default(),
        FilterExpressionRedaction::default(),
        QueryParametersRedaction::keeping(fields: ['sort', 'page*'])
    )
    ->build();

$logger->info(message: 'request.received', context: ['uri' => 'https://user:pass@example.com/clients?document=123']);
# data={"uri":"https://example.com/clients?"}

$logger->info(message: 'request.received', context: ['query_parameters' => ['sort' => 'name', 'document' => '123']]);
# data={"query_parameters":{"sort":"name","document":"********"}}

$logger->info(message: 'request.received', context: ['filter' => 'status==active;document=in=(123,456)']);
# data={"filter":"status==********;document=in=********"}
```

| Redaction                   | Reaches                      | Hides                                                         |
|-----------------------------|------------------------------|---------------------------------------------------------------|
| `QueryStringRedaction`      | Every text                   | What follows a `?`, and the user and password of a URL.       |
| `QueryParametersRedaction`  | The `query_parameters` field | Every parameter except the named ones. `default()` hides all. |
| `FilterExpressionRedaction` | Every text                   | The value of each comparison in an RSQL or FIQL filter.       |

The operators `<`, `<=`, `>`, and `>=` are covered only when the text starts with a comparison.

#### Masking any field

`GenericRedaction::masking` hides the fields you name. `Mask` decides what the hidden part looks like, and `Visibility`
which part stays visible. Without a `Visibility`, the whole value is hidden.

```php
<?php

declare(strict_types=1);

use TinyBlocks\Logger\Redactions\GenericRedaction;
use TinyBlocks\Logger\Redactions\Mask;
use TinyBlocks\Logger\Redactions\Visibility;
use TinyBlocks\Logger\StreamLogger;

$logger = StreamLogger::builder()
    ->withComponent(component: 'payment-service')
    ->withRedactions(
        GenericRedaction::masking(mask: Mask::fixed(), fields: ['ip', 'session_id']),
        GenericRedaction::masking(
            mask: Mask::proportional(),
            fields: ['card_number'],
            visibility: Visibility::edges(prefixLength: 4, suffixLength: 2)
        )
    )
    ->build();

$logger->info(message: 'payer.registered', context: ['ip' => '10.0.0.1', 'card_number' => '4111111111111111']);
# data={"ip":"********","card_number":"4111**********11"}
```

| Factory                                               | Effect                                                               |
|-------------------------------------------------------|----------------------------------------------------------------------|
| `Mask::fixed(length: 8)`                              | Always the same number of characters. Hides the length of the value. |
| `Mask::proportional()`                                | One `*` for each hidden character. Reveals the length.               |
| `Mask::preservingSeparators()`                        | As `proportional`, with spaces and punctuation kept.                 |
| `Visibility::none()`                                  | Nothing visible.                                                     |
| `Visibility::edges(prefixLength: 2, suffixLength: 4)` | The start, the end, or both.                                         |
| `Visibility::words(prefixLength: 2)`                  | The same edges on each word, as in `Ada Lovelace` to `Ad* Lo******`. |
| `Visibility::localPart(prefixLength: 2)`              | The start of an email and its domain.                                |

A negative length raises `NegativeVisibleLength`.

#### Allowing, removing, and rewriting

`GenericRedaction` has three other factories for data that a list of masked fields cannot cover.

| Factory                             | Effect                                                                             |
|-------------------------------------|------------------------------------------------------------------------------------|
| `keeping(fields:, mask:)`           | Masks every field except the named ones. The mask is `Mask::fixed()` when omitted. |
| `removing(fields:)`                 | Takes the fields out of the entry.                                                 |
| `replacing(pattern:, replacement:)` | Replaces every match of a regular expression in any text, whatever the field.      |

```php
<?php

declare(strict_types=1);

use TinyBlocks\Logger\Redactions\GenericRedaction;
use TinyBlocks\Logger\StreamLogger;

$logger = StreamLogger::builder()
    ->withComponent(component: 'error-service')
    ->withRedactions(
        GenericRedaction::removing(fields: ['trace']),
        GenericRedaction::replacing(pattern: '/\d{11}/', replacement: '[REDACTED]')
    )
    ->build();

$logger->error(message: 'request.failed', context: [
    'trace'  => '#0 /app/src/Handler.php(42)',
    'reason' => 'Document 12345678901 is invalid.'
]);
# data={"reason":"Document [REDACTED] is invalid."}
```

`replacing` does not reach numbers, only text. An invalid pattern raises `MalformedRedactionPattern` when the redaction
is created.

#### Limiting a redaction to one branch

`GenericRedaction::under` applies a redaction only inside a parent field, at any depth. Use it when the same name is
sensitive in one place and useful in another.

```php
<?php

declare(strict_types=1);

use TinyBlocks\Logger\Redactions\DocumentRedaction;
use TinyBlocks\Logger\Redactions\GenericRedaction;
use TinyBlocks\Logger\StreamLogger;

$logger = StreamLogger::builder()
    ->withComponent(component: 'payment-service')
    ->withRedactions(
        GenericRedaction::under(parent: 'document', redaction: DocumentRedaction::from(fields: ['value'])),
        GenericRedaction::under(parent: 'address', redaction: GenericRedaction::keeping(fields: ['city']))
    )
    ->build();

$logger->info(message: 'payment.created', context: [
    'address'  => ['city' => 'London', 'street' => 'Baker Street'],
    'document' => ['type' => 'cpf', 'value' => '12345678901'],
    'metadata' => ['value' => 'retry']
]);
# data={"address":{"city":"London","street":"********"},"document":{"type":"cpf","value":"*********01"},
# "metadata":{"value":"retry"}}
```

#### Writing a redaction

Implement `Redaction` for a rule of your own. It receives the whole context, with the objects as they were logged, and
returns the array to write.

```php
<?php

declare(strict_types=1);

use TinyBlocks\Logger\Redactions\Redaction;
use TinyBlocks\Logger\StreamLogger;

final readonly class CoordinatesRedaction implements Redaction
{
    public function redact(array $payload): array
    {
        return isset($payload['latitude']) ? ['latitude' => round($payload['latitude'], 1)] + $payload : $payload;
    }
}

$logger = StreamLogger::builder()
    ->withComponent(component: 'delivery-service')
    ->withRedactions(new CoordinatesRedaction())
    ->build();

$logger->info(message: 'driver.moved', context: ['latitude' => 51.5237]);
# data={"latitude":51.5}
```

Pass your redaction to the logger next to the ones of the library, instead of calling them from inside it. Only the
logger applies them to the fields of objects.

### Changing the template

The template is a `sprintf` format with six texts, in this order: time, component, correlation id, level, key, and data.
End it with a line break.

```php
<?php

declare(strict_types=1);

use TinyBlocks\Logger\StreamLogger;

$logger = StreamLogger::builder()
    ->withComponent(component: 'custom-service')
    ->withTemplate(template: "[%s] %s | %s | %s | %s | %s\n")
    ->build();

$logger->info(message: 'custom.event', context: ['value' => 42]);
# [2026-02-21T16:00:00+00:00] custom-service |  | INFO | custom.event | {"value":42}
```

Spaces and control characters in the component, the correlation id, and the key are escaped, as in `\u0020`, so a value
cannot imitate another part of the line.

### Publishing metrics

`TelemetryLogger` is a logger with one more method, `metric`. It takes the format of the metric backend and has the same
builder methods as `StreamLogger`. `EmbeddedMetricFormat` writes the Amazon CloudWatch Embedded Metric Format, which
CloudWatch reads from the log stream, with no call to its API.

```php
<?php

declare(strict_types=1);

use TinyBlocks\Logger\Metrics\CloudWatch\EmbeddedMetricFormat;
use TinyBlocks\Logger\Metrics\Metric;
use TinyBlocks\Logger\TelemetryLogger;

$logger = TelemetryLogger::builder(format: EmbeddedMetricFormat::default())
    ->withComponent(component: 'schedule')
    ->build();

$logger->metric(metric: Metric::of(name: 'AppointmentCreated', namespace: 'Acme/Schedule'));
# {"component":"schedule","correlation_id":"","AppointmentCreated":1,"_aws":{"Timestamp":1771891200000,
# "CloudWatchMetrics":[{"Namespace":"Acme/Schedule","Dimensions":[[]],"Metrics":[{"Name":"AppointmentCreated",
# "Unit":"Count"}]}]}}
```

* Each metric is a line of its own, with the component and the correlation id of the logger. A `correlation_id` given
  only in the context of an entry does not reach the metrics.
* The minimum level does not affect metrics.

#### Fields, dimensions, and units

A metric counts one occurrence unless it has another value. Set the unit when it is not a count.

```php
<?php

declare(strict_types=1);

use TinyBlocks\Logger\Metrics\CloudWatch\EmbeddedMetricFormat;
use TinyBlocks\Logger\Metrics\Metric;
use TinyBlocks\Logger\Metrics\MetricUnit;
use TinyBlocks\Logger\TelemetryLogger;

$logger = TelemetryLogger::builder(format: EmbeddedMetricFormat::default())
    ->withComponent(component: 'schedule')
    ->build();

$metric = Metric::of(name: 'OfferResponseTime', namespace: 'Acme/Waitlist')
    ->withUnit(unit: MetricUnit::SECONDS)
    ->withValue(value: 12.5)
    ->withField(name: 'tenant_id', value: 'abc-123')
    ->withDimension(name: 'plan', value: 'saas');

$logger->metric(metric: $metric);
# {"tenant_id":"abc-123","component":"schedule","correlation_id":"","plan":"saas","OfferResponseTime":12.5,
# "_aws":{"Timestamp":1771891200000,"CloudWatchMetrics":[{"Namespace":"Acme/Waitlist","Dimensions":[["plan"]],
# "Metrics":[{"Name":"OfferResponseTime","Unit":"Seconds"}]}]}}
```

* **Every distinct set of dimension values is a series that the backend bills.** Use a dimension for a few known values,
  such as a plan, and a field for the rest, such as an identifier.
* `MetricUnit` has `COUNT`, `SECONDS`, `BYTES`, `BITS`, `PERCENT`, and `NONE`. Half a second is `0.5` in `SECONDS`.
* An empty name raises `BlankMetricIdentifier`. The same name for two of the metric, a field, and a dimension raises
  `DuplicateMetricIdentifier`.

#### Refused dimensions

Two kinds of dimension are refused when the metric is written. A name declared with `withUnboundedDimensions` raises
`UnboundedDimension`, and a name covered by a redaction raises `RedactedDimension`.

```php
<?php

declare(strict_types=1);

use TinyBlocks\Logger\Exceptions\RedactedDimension;
use TinyBlocks\Logger\Exceptions\UnboundedDimension;
use TinyBlocks\Logger\Metrics\CloudWatch\EmbeddedMetricFormat;
use TinyBlocks\Logger\Metrics\Metric;
use TinyBlocks\Logger\Redactions\DocumentRedaction;
use TinyBlocks\Logger\TelemetryLogger;

$logger = TelemetryLogger::builder(format: EmbeddedMetricFormat::default()->withUnboundedDimensions('tenant_id'))
    ->withComponent(component: 'identity')
    ->withRedactions(DocumentRedaction::default())
    ->build();

$metric = Metric::of(name: 'SignInFailed', namespace: 'Acme/Identity');

try {
    $logger->metric(metric: $metric->withDimension(name: 'tenant_id', value: 'abc-123'));
} catch (UnboundedDimension $exception) {
    $exception->getMessage();
    # The dimension <tenant_id> was declared unbounded. Emit it as a field of the same record instead.
}

try {
    $logger->metric(metric: $metric->withDimension(name: 'document', value: '12345678900'));
} catch (RedactedDimension) {
    $logger->metric(metric: $metric->withField(name: 'document', value: '12345678900')); # The field is masked.
}
```

#### Other metric backends

Implement `MetricFormat` to write for another backend. Its `format` method receives the `Metric`, with `name->value`,
`namespace->value`, `value`, `unit`, `fields`, and `dimensions`, and returns the array that is written as JSON.

### Testing

`InMemoryLogger` keeps the entries in memory instead of writing them. The context is kept as it was logged, without
redaction, so tests can check the original values.

```php
<?php

declare(strict_types=1);

use TinyBlocks\Logger\InMemoryLogger;

$logger = InMemoryLogger::create();
$logger->info(message: 'user.created', context: ['document' => '12345678900']);

$entry = $logger->entries()->first();

$entry->key;     # user.created
$entry->level;   # LogLevel::INFO
$entry->payload; # {"document":"12345678900"}
```

`entries` returns `LogEntries`, a [Collection](https://github.com/tiny-blocks/collection) of `LogEntry`. Each entry also
has its `correlation`, or `null`. Loggers created with `withCorrelation` share the same entries.

Application code should depend on the `Logger` interface of the library, or on the PSR-3 `LoggerInterface`, so that the
test can replace the logger.

## FAQ

### 01. Why did a sensitive value reach the log with a redaction configured?

The usual reasons are: the value was in the message, the name of the field is not covered, the covered field holds an
array with text keys, or the value was inside a longer text. See [How fields are matched](#how-fields-are-matched), and
use `GenericRedaction::replacing` for text.

### 02. When should a field be masked, and when removed?

Mask it when its presence or its visible part helps the reader, such as the last digits of a document. Remove it when
the masked value would tell nothing, such as a stack trace.

### 03. Does a masked value reveal its length?

Yes, except in `SecretRedaction` and in the redactions with `Mask::fixed()`. When the length is sensitive, use
`GenericRedaction::masking` with `Mask::fixed()`.

## License

**Logger** is licensed under [MIT](LICENSE).

## Contributing

Please follow the [contributing guidelines](https://github.com/tiny-blocks/.github/blob/main/CONTRIBUTING.md) to
contribute to the project.
