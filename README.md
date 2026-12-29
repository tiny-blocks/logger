# Logger

[![License](https://img.shields.io/badge/license-MIT-green)](https://github.com/tiny-blocks/logger/blob/main/LICENSE)

* [Overview](#overview)
* [Installation](#installation)
* [How to use](#how-to-use)
    + [Logging](#logging)
        - [Levels](#levels)
        - [Message and context](#message-and-context)
        - [Exceptions in the context](#exceptions-in-the-context)
        - [Objects and other values](#objects-and-other-values)
    + [Configuring](#configuring)
        - [withComponent](#withcomponent)
        - [withStream](#withstream)
        - [withMinimumLevel](#withminimumlevel)
        - [withTemplate](#withtemplate)
        - [withJsonLines](#withjsonlines)
        - [withRedactions](#withredactions)
    + [Correlating](#correlating)
        - [withCorrelation](#withcorrelation)
        - [Correlation id in the context](#correlation-id-in-the-context)
    + [Redacting](#redacting)
        - [Field names](#field-names)
        - [Personal data](#personal-data)
        - [SecretRedaction](#secretredaction)
        - [QueryStringRedaction](#querystringredaction)
        - [QueryParametersRedaction](#queryparametersredaction)
        - [FilterExpressionRedaction](#filterexpressionredaction)
    + [Generic redactions](#generic-redactions)
        - [masking](#masking)
        - [keeping](#keeping)
        - [removing](#removing)
        - [replacing](#replacing)
        - [under](#under)
        - [Custom redactions](#custom-redactions)
    + [Metrics](#metrics)
        - [metric](#metric)
        - [Name, value, and unit](#name-value-and-unit)
        - [withField and withDimension](#withfield-and-withdimension)
        - [Refused dimensions](#refused-dimensions)
        - [Other metric backends](#other-metric-backends)
    + [Testing](#testing)
        - [InMemoryLogger](#inmemorylogger)
* [FAQ](#faq)
* [License](#license)
* [Contributing](#contributing)

## Overview

A [PSR-3](https://www.php-fig.org/psr/psr-3/) logger that writes one structured line per entry, with the time, the
component, the correlation id, the level, a key, and the data as JSON. It masks passwords, documents, emails, and other
sensitive data before the line is written, and publishes metrics on the same stream.

It writes to a stream, `STDERR` by default, and leaves storage, rotation, and delivery to the platform that collects the
output.

Documentation: [tiny-blocks.github.io/logger](https://tiny-blocks.github.io/logger/)

## Installation

```bash
composer require tiny-blocks/logger
```

## How to use

`StreamLogger` implements the `Logger` interface, which is the PSR-3 `LoggerInterface` plus `withCorrelation`. Depend on
one of the two interfaces, so that a test can replace the logger.

```php
<?php

declare(strict_types=1);

use TinyBlocks\Logger\Correlation;
use TinyBlocks\Logger\LogLevel;
use TinyBlocks\Logger\Redactions\SecretRedaction;
use TinyBlocks\Logger\StreamLogger;

$logger = StreamLogger::builder()
    ->withComponent(component: 'order-service')
    ->withRedactions(SecretRedaction::default())
    ->withCorrelation(correlation: Correlation::from(correlationId: 'req-1'))
    ->withMinimumLevel(minimumLevel: LogLevel::INFO)
    ->build();

$logger->info(message: 'order.placed', context: ['orderId' => 42, 'accessToken' => 'eyJhbGciOi']);
# 2026-02-21T16:00:00+00:00 component=order-service correlation_id=req-1 level=INFO key=order.placed
# data={"orderId":42,"accessToken":"********"}
```

The entry is a single line. It is broken here, and in the examples below, only to fit the page. The short examples use
the same imports and the same `$logger`.

### Logging

#### Levels

There is one method for each PSR-3 level: `debug`, `info`, `notice`, `warning`, `error`, `critical`, `alert`, and
`emergency`. `log` takes the level as a `LogLevel`, or as text in any letter case.

```php
$logger->warning(message: 'stock.low');                  # level=WARNING key=stock.low data=[]
$logger->log(LogLevel::NOTICE, 'stock.counted');         # level=NOTICE key=stock.counted data=[]
$logger->log('critical', 'stock.empty', ['sku' => 'A']); # level=CRITICAL key=stock.empty data={"sku":"A"}
```

Raises `TinyBlocks\Logger\Exceptions\UnknownLogLevel`, a `Psr\Log\InvalidArgumentException`, when `log` receives any
other value.

#### Message and context

The message is the key of the event. Use a short and fixed one, such as `order.placed`, and put what varies in the
context, so the entries of one event can be found together. Placeholders such as `{id}` are not replaced.

An entry has no size limit, and some log drivers split a line above 16 KB, so log identifiers and counts instead of
whole lists.

**Redactions apply to the context only.** The message is written as it is, so never put sensitive data in it.

#### Exceptions in the context

An exception, under any key of the context, is written with its class, message, code, file, and line, followed by the
exceptions that caused it, up to ten in all. The stack trace and the arguments of the calls are not written.

```php
$cause = new LogicException('No space left.');
$logger->error(message: 'order.failed', context: ['exception' => new RuntimeException('Disk full.', 5, $cause)]);
# data={"exception":{"class":"RuntimeException","message":"Disk full.","code":5,"file":"/app/order.php:20",
# "previous":{"class":"LogicException","message":"No space left.","code":0,"file":"/app/order.php:19"}}}
```

#### Objects and other values

Any other object is written as `json_encode` writes it. A value that JSON cannot represent is replaced by a marker, and
the rest of the entry is written.

| Value                                     | Written as                           |
|-------------------------------------------|--------------------------------------|
| A byte that is not valid UTF-8            | The Unicode replacement character.   |
| `NAN`, `INF`, `-INF`                      | `[NAN]`, `[INF]`, `[-INF]`           |
| A resource                                | `[resource (stream)]`                |
| An enum case with no value                | `[Acme\Channel::EMAIL]`              |
| An object whose `jsonSerialize()` raises  | `[Acme\Order raised LogicException]` |
| A value that contains itself              | `[recursion]`                        |
| A level nested deeper than 64             | `[too deep]`                         |
| Objects repeated over 10,000 times in all | `[repeated too many times]`          |

### Configuring

The methods of the builder return a copy of it. `TelemetryLogger` has the same ones.

#### withComponent

Names the system that logs. It is empty when omitted.

```php
StreamLogger::builder()->withComponent(component: 'user-service')->build()->info(message: 'user.created');
# component=user-service correlation_id= level=INFO key=user.created data=[]
```

#### withStream

Sets the open stream that receives the lines. It is `STDERR` when omitted.

```php
$printer = StreamLogger::builder()->withStream(stream: fopen('php://stdout', 'wb'))->build();
```

`build` raises `UnwritableStream` when it is not an open stream, such as the `false` of an `fopen` that failed or the path
of a file, and when the stream was opened only for reading. **A line that cannot be written later, on a full disk for
example, is lost with a PHP notice and no exception.**

#### withMinimumLevel

Discards the entries below a level. It is `LogLevel::DEBUG` when omitted, which writes everything.

```php
$quiet = StreamLogger::builder()->withMinimumLevel(minimumLevel: LogLevel::WARNING)->build();
$quiet->info(message: 'order.placed'); # Discarded.
$quiet->warning(message: 'stock.low'); # Written.
```

`LogLevel` also reads a level from text and compares two of them:

```php
LogLevel::fromPsrLevel(level: 'warning');                    # LogLevel::WARNING
LogLevel::CRITICAL->isAtLeast(threshold: LogLevel::WARNING); # true
LogLevel::DEBUG->severity();                                 # 0, up to 7 for EMERGENCY
```

`fromPsrLevel` takes the same values as [log](#levels), and raises the same exception.

#### withTemplate

Sets the format of the line. It is a `sprintf` template with six texts, in this order: time, component, correlation id,
level, key, and data. End it with a line break, since none is added, and write a percent sign as `%%`.

```php
$custom = StreamLogger::builder()->withTemplate(template: "[%s] %s | %s | %s | %s | %s\n")->build();
$custom->info(message: 'custom.event', context: ['value' => 42]);
# [2026-02-21T16:00:00+00:00]  |  | INFO | custom.event | {"value":42}
```

An empty text is the default format. A template can use fewer texts, or name them by position, such as `%4$s`. `build`
raises `MalformedTemplate` when it asks for more than six, or has a directive that `sprintf` does not know.

The key keeps its spaces, so it can be a sentence. Control and invisible characters are escaped, and so is every space
in the component and in the correlation id. In the key, only the space before a word with an equals sign is escaped, as
in `\u0020data=`, so a key cannot imitate a column written as `name=`. Other separators, such as the `|` above, are not
escaped, so name the columns when a key can carry text from outside.

#### withJsonLines

Writes each entry as one JSON object, for the platforms that find the fields of a line by themselves. The last of
`withTemplate` and `withJsonLines` wins.

```php
$json = StreamLogger::builder()->withJsonLines()->build();
$json->info(message: 'order.placed', context: ['orderId' => 42]);
# {"time":"2026-02-21T16:00:00.123+00:00","component":"","correlation_id":"","level":"INFO","key":"order.placed",
# "data":{"orderId":42}}
```

#### withRedactions

Adds [redactions](#redacting) to the ones already set. They are applied in the order given. **Nothing is redacted when
it is omitted.**

### Correlating

A correlation id connects the entries of one request.

#### withCorrelation

Returns a new logger bound to the correlation id, and leaves the original one as it is. The builder has it too.

```php
$correlated = $logger->withCorrelation(correlation: Correlation::from(correlationId: 'req-2'));
$correlated->info(message: 'payment.started'); # correlation_id=req-2 level=INFO key=payment.started data=[]
```

#### Correlation id in the context

Without a bound correlation, a text under the `correlation_id` key of the context fills the column, and stays in the
data. A redaction of that field reaches both.
[tiny-blocks/http-correlation-id](https://github.com/tiny-blocks/http-correlation-id) logs with that key, so its entries
need no configuration.

```php
StreamLogger::builder()->build()->info(message: 'payment.started', context: ['correlation_id' => 'req-3']);
# correlation_id=req-3 level=INFO key=payment.started data={"correlation_id":"req-3"}
```

### Redacting

Give the logger one redaction for each kind of data to hide. The classes are in `TinyBlocks\Logger\Redactions`, and the
short examples call `redact` directly to show the result of each one.

```php
<?php

declare(strict_types=1);

use TinyBlocks\Logger\Redactions\DocumentRedaction;
use TinyBlocks\Logger\Redactions\EmailRedaction;
use TinyBlocks\Logger\Redactions\SecretRedaction;
use TinyBlocks\Logger\StreamLogger;

$logger = StreamLogger::builder()
    ->withRedactions(
        EmailRedaction::default(),
        SecretRedaction::default(),
        DocumentRedaction::from(fields: ['cpf', 'cnpj'], visibleSuffixLength: 3)
    )
    ->build();

$logger->info(message: 'user.registered', context: [
    'cpf'      => '12345678900',
    'email'    => 'john@example.com',
    'password' => 's3cr3t'
]);
# data={"cpf":"********900","email":"jo**@example.com","password":"********"}
```

#### Field names

Every redaction that takes `fields` finds them by these rules:

| Rule                                   | Example                                                                    |
|----------------------------------------|----------------------------------------------------------------------------|
| Any depth, in arrays and in objects.   | `email` is found in `['user' => ['email' => '...']]`.                      |
| The spelling does not count.           | `postal_code` covers `postalCode` and `POSTAL-CODE`, but not `postalcode`. |
| `*` stands for any text.               | `*_name` covers `client_name` and `holderName`, but not `name`.            |
| A number is masked as text.            | `document` hides `12345678900` as it hides `'12345678900'`.                |
| Every value of a list is masked.       | `phone` hides both values of `['phone' => ['1199887766', '1188776655']]`.  |
| An object with fields is hidden whole. | `credentials` hides `['credentials' => $signIn]`.                          |

A redaction reads the public properties of an object, or what its `jsonSerialize()` returns. A pattern covers fields
that are added later and nobody remembers to declare.

**When a covered field holds an array with text keys, only [SecretRedaction](#secretredaction) hides all its values.**
The other redactions mask only the keys inside it that match, and so does the default `SecretRedaction` under
`credentials`. To hide all of them, combine [under](#under) and [keeping](#keeping):

```php
$credentials = GenericRedaction::under(parent: 'credentials', redaction: GenericRedaction::keeping(fields: []));
$credentials->redact(payload: ['credentials' => ['user' => 'bob']]); # ['credentials' => ['user' => '********']]
```

#### Personal data

Six redactions know one kind of data each. `default()` covers the usual fields, and `from(fields:)` the ones you name.

| Redaction             | Default fields                | Value              | Written as         | Visible          |
|-----------------------|-------------------------------|--------------------|--------------------|------------------|
| `NameRedaction`       | `name`                        | `Gustavo`          | `Gu*****`          | First 2.         |
| `EmailRedaction`      | `email`                       | `john@example.com` | `jo**@example.com` | First 2, domain. |
| `PhoneRedaction`      | `phone`                       | `+5511999887766`   | `**********7766`   | Last 4.          |
| `DocumentRedaction`   | `document`                    | `12345678900`      | `*********00`      | Last 2.          |
| `BirthDateRedaction`  | `birth*date`, `date_of_birth` | `1990-07-21`       | `1990-**-**`       | First 4.         |
| `PostalCodeRedaction` | `post*code`, `zip*code`       | `01310-100`        | `013**-***`        | First 3.         |

```php
$names = NameRedaction::from(fields: ['name', '*_name'], visiblePrefixLength: 3);
$names->redact(payload: ['firstName' => 'Gustavo']); # ['firstName' => 'Gus****']
```

The option of `from` is `visiblePrefixLength` where the start is visible, and `visibleSuffixLength` where the end is.

`BirthDateRedaction` keeps the first four characters, which are the year in `1990-07-21`. For dates that do not start
with the year, pass `visiblePrefixLength: 0`. `PostalCodeRedaction` does not cover a field named only `zip`.

**A value that is not longer than its visible part is written whole.** For short values, show fewer characters.

Raises `NegativeVisibleLength` when the visible length is negative.

#### SecretRedaction

Hides credentials whole, with a mask of eight characters that does not reveal the length. `default()` covers:

- Any field whose name contains `token`, `secret`, `cookie`, `passwd`, `password`, `passphrase`, `api_key`, `apikey`,
  `private_key`, `privatekey`, `access_key`, `signing_key`, `encryption_key`, `credentials`, or `authorization`.
- Any field whose name ends with `_pwd` or `credential`.
- The fields `pwd`, `passcode`, `jwt`, `bearer`, `otp`, `cvv`, `cvc`, and `phpsessid`.

```php
SecretRedaction::default()->redact(payload: ['X-Api-Key' => 'ak-1']); # ['X-Api-Key' => '********']
SecretRedaction::from(fields: ['pin'], fixedMaskLength: 4)->redact(payload: ['pin' => '123456']); # ['pin' => '****']
```

#### QueryStringRedaction

Removes what follows a `?`, and the user and password of a URL, from every text. The host and the path stay.

```php
$urls = QueryStringRedaction::default();
$urls->redact(payload: ['uri' => '/clients?document=123']);    # ['uri' => '/clients?']
$urls->redact(payload: ['queue' => 'amqp://bob:pw@mq/jobs']); # ['queue' => 'amqp://mq/jobs']
```

#### QueryParametersRedaction

Masks the values inside the `query_parameters` field, where
[tiny-blocks/http-logging](https://github.com/tiny-blocks/http-logging) puts the query of a request. `default()` masks
all of them, and `keeping` leaves the named ones readable.

```php
$parameters = QueryParametersRedaction::keeping(fields: ['sort', 'page*']);
$parameters->redact(payload: ['query_parameters' => ['sort' => 'name', 'document' => '123']]);
# ['query_parameters' => ['sort' => 'name', 'document' => '********']]
```

For parameters under another field, combine [under](#under) and [keeping](#keeping).

#### FilterExpressionRedaction

Masks the value of each comparison of an RSQL or FIQL filter, in every text, with its lists and quoted values. The field
and the operator stay.

```php
$filters = FilterExpressionRedaction::default();
$filters->redact(payload: ['filter' => 'status==active;document=in=(123,456)']);
# ['filter' => 'status==********;document=in=********']
```

The operators `<`, `<=`, `>`, and `>=` are covered only when the text starts with a comparison, because they also appear
in markup and in stack traces.

### Generic redactions

`GenericRedaction` protects data that no other redaction knows.

#### masking

Hides the fields you name. `mask` decides what the hidden part looks like, and `visibility` which part stays visible.
Without a `visibility`, the whole value is hidden.

```php
$visibility = Visibility::edges(prefixLength: 4, suffixLength: 2);
$cards = GenericRedaction::masking(mask: Mask::proportional(), fields: ['card'], visibility: $visibility);
$cards->redact(payload: ['card' => '4111111111111111']); # ['card' => '4111**********11']
```

| Mask                           | The hidden part becomes                                              |
|--------------------------------|----------------------------------------------------------------------|
| `Mask::fixed(length: 8)`       | The same number of `*` for any value, so the length is not revealed. |
| `Mask::proportional()`         | One `*` for each character.                                          |
| `Mask::preservingSeparators()` | One `*` for each letter and digit. Spaces and punctuation stay.      |

| Visibility                                            | Stays visible                          | Example           |
|-------------------------------------------------------|----------------------------------------|-------------------|
| `Visibility::none()`                                  | Nothing.                               | `************`    |
| `Visibility::edges(prefixLength: 2, suffixLength: 4)` | The start, the end, or both.           | `Ad******lace`    |
| `Visibility::words(prefixLength: 2, suffixLength: 0)` | The same, on each word.                | `Ad* Lo******`    |
| `Visibility::localPart(prefixLength: 2)`              | The start of an email, and its domain. | `ad*@example.com` |

The examples are `Ada Lovelace` and `ada@example.com` with `Mask::proportional()`. Raises `NegativeVisibleLength` when a
visible length is negative, and `NegativeMaskLength` when the length of a mask is.

#### keeping

Masks every field except the ones you name, so a field added later is hidden until it is allowed. A list under an
allowed field stays readable too. The mask is `Mask::fixed()` when omitted.

```php
$address = GenericRedaction::keeping(fields: ['city'], mask: Mask::fixed(length: 3));
$address->redact(payload: ['city' => 'London', 'street' => 'Baker Street']); # ['city' => 'London', 'street' => '***']
```

#### removing

Takes the fields out of the entry. Use it when the masked value would tell nothing, such as a stack trace.

```php
GenericRedaction::removing(fields: ['trace'])->redact(payload: ['id' => 7, 'trace' => '#0 /a.php(4)']); # ['id' => 7]
```

#### replacing

Replaces every match of a regular expression in any text, whatever the field. Use it for sensitive data in the middle
of a text, such as the message of an exception. Numbers are not reached.

```php
$documents = GenericRedaction::replacing(pattern: '/\d{11}/', replacement: '[REDACTED]');
$documents->redact(payload: ['reason' => 'Document 12345678901 is invalid.']);
# ['reason' => 'Document [REDACTED] is invalid.']
```

Raises `MalformedRedactionPattern` when the pattern is not a valid regular expression.

#### under

Applies another redaction only inside a parent field, at any depth. Use it when the same name is sensitive in one place
and useful in another.

```php
$values = GenericRedaction::under(parent: 'document', redaction: DocumentRedaction::from(fields: ['value']));
$values->redact(payload: ['document' => ['value' => '12345678901'], 'metadata' => ['value' => 'retry']]);
# ['document' => ['value' => '*********01'], 'metadata' => ['value' => 'retry']]
```

#### Custom redactions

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

$logger = StreamLogger::builder()->withRedactions(new CoordinatesRedaction())->build();

$logger->info(message: 'driver.moved', context: ['latitude' => 51.5237]); # data={"latitude":51.5}
```

Pass it to the logger next to the redactions of the library, instead of calling them from inside it. Only the logger
applies them to the fields of objects.

### Metrics

`TelemetryLogger` writes entries as `StreamLogger` does, and publishes metrics as well. The classes of a metric are in
`TinyBlocks\Logger\Metrics`.

#### metric

Writes a metric in the format of a metric backend, on the same stream as the entries. `EmbeddedMetricFormat` is the
Amazon CloudWatch Embedded Metric Format. CloudWatch reads it from the log stream, with no call to its API.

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

$logger->info(message: 'offer.answered');
$logger->metric(metric: $metric);
# {"tenant_id":"abc-123","component":"schedule","correlation_id":"","plan":"saas","OfferResponseTime":12.5,
# "_aws":{"Timestamp":1771891200000,"CloudWatchMetrics":[{"Namespace":"Acme/Waitlist","Dimensions":[["plan"]],
# "Metrics":[{"Name":"OfferResponseTime","Unit":"Seconds"}]}]}}
```

Each metric is a line of its own, with the component and the correlation id of the logger. Bind the id with
[withCorrelation](#withcorrelation), because one given only in the context of an entry does not reach the metrics. The
minimum level does not affect them either.

#### Name, value, and unit

`Metric::of` takes the name and the namespace, and counts one occurrence. `withValue` and `withUnit` change that. The
units are `COUNT`, `SECONDS`, `BYTES`, `BITS`, `PERCENT`, and `NONE`, with no multiples, so half a second is `0.5` in
`SECONDS`.

```php
$metric = Metric::of(name: 'UploadSize', namespace: 'Acme/Files');            # 1 COUNT
$metric = $metric->withUnit(unit: MetricUnit::BYTES)->withValue(value: 2048); # 2048 BYTES
```

Raises `BlankMetricIdentifier` when the name or the namespace is empty.

#### withField and withDimension

Both add a named value to the metric. They differ in cost:

|          | Field                               | Dimension                                                       |
|----------|-------------------------------------|-----------------------------------------------------------------|
| Used for | Querying the record.                | Splitting the metric into series.                               |
| Cost     | None beyond the line.               | Each distinct set of values is a series that the backend bills. |
| Suits    | Any value, such as an identifier.   | A few known values, such as a plan.                             |
| Value    | Text or number. Redactions mask it. | Text. Redactions refuse it.                                     |

```php
$metric = Metric::of(name: 'OfferAccepted', namespace: 'Acme/Waitlist');
$metric = $metric->withField(name: 'tenant_id', value: 'abc-123')->withDimension(name: 'plan', value: 'saas');
```

Both raise `BlankMetricIdentifier` when the name is empty, and `DuplicateMetricIdentifier` when two of the metric, a
field, and a dimension have the same name. `withoutFields` returns the metric without its fields.

The logger fills the fields `component` and `correlation_id`, and keeps the ones of the metric only when it has none.
`EmbeddedMetricFormat` fills `_aws`. Give no metric or dimension one of these three names.

#### Refused dimensions

`metric` refuses two kinds of dimension:

| Exception            | Raised when                                                                                                   |
|----------------------|---------------------------------------------------------------------------------------------------------------|
| `UnboundedDimension` | The name is declared in `withUnboundedDimensions`, because its values never stop growing.                     |
| `RedactedDimension`  | A redaction of the logger hides the value or a part of it. Otherwise it would reach the index of the backend. |

```php
$format = EmbeddedMetricFormat::default()->withUnboundedDimensions('tenant_id', 'user_id');
$metric = Metric::of(name: 'SignIn', namespace: 'Acme')->withDimension(name: 'tenant_id', value: 'abc-123');
TelemetryLogger::builder(format: $format)->build()->metric(metric: $metric); # Raises UnboundedDimension.
```

Write the value with `withField` instead.

**CloudWatch does not publish a metric that breaks one of its limits, and nothing is raised.** Watch the metric
`EMFValidationErrors` in the namespace `AWS/Logs`, which counts these errors.

| Part of the metric   | Limit in CloudWatch                                             |
|----------------------|-----------------------------------------------------------------|
| Name and namespace   | 1 to 255 printable ASCII characters.                            |
| Value                | From -2^360 to 2^360, without `NAN` and `INF`.                  |
| Dimensions           | Up to 30.                                                       |
| Name of a dimension  | 1 to 250 printable ASCII characters, the first one not a colon. |
| Value of a dimension | 1 to 1,024 printable ASCII characters, not only spaces.         |

#### Other metric backends

Implement `MetricFormat` to write for another backend. `format` returns the array that is written as JSON.

```php
<?php

declare(strict_types=1);

use TinyBlocks\Logger\Metrics\Metric;
use TinyBlocks\Logger\Metrics\MetricFormat;
use TinyBlocks\Logger\TelemetryLogger;

final readonly class PlainMetricFormat implements MetricFormat
{
    public function format(Metric $metric): array
    {
        return [
            'name'      => $metric->name->value,
            'unit'      => $metric->unit->value,
            'value'     => $metric->value,
            'namespace' => $metric->namespace->value,
            'component' => $metric->fields['component']->value
        ];
    }
}

$logger = TelemetryLogger::builder(format: new PlainMetricFormat())->withComponent(component: 'schedule')->build();

$logger->metric(metric: Metric::of(name: 'AppointmentCreated', namespace: 'Acme/Schedule'));
# {"name":"AppointmentCreated","unit":"{count}","value":1,"namespace":"Acme/Schedule","component":"schedule"}
```

`fields` and `dimensions` are keyed by name, and each item has a `name` and a `value`. The component and the correlation
id arrive as the fields `component` and `correlation_id`.

### Testing

#### InMemoryLogger

Keeps the entries in memory instead of writing them. The context stays as it was logged, without redaction, so a test
checks the original values.

```php
<?php

declare(strict_types=1);

use TinyBlocks\Logger\InMemoryLogger;

$logger = InMemoryLogger::create();
$logger->info(message: 'user.created', context: ['document' => '12345678900']);

$entry = $logger->entries()->first();

$entry->key;         # user.created
$entry->level;       # LogLevel::INFO
$entry->payload;     # ['document' => '12345678900']
$entry->correlation; # null
```

`entries` returns a [collection](https://github.com/tiny-blocks/collection) of `LogEntry`. Loggers created with
`withCorrelation` share the same entries.

## FAQ

### 01. Why did a sensitive value reach the log with a redaction configured?

The usual reasons are: the value was in the message, the name of the field is not covered, the covered field holds an
array with text keys, the value was inside a longer text, the value was not longer than its visible part, or it was a
key and not a value. See [Field names](#field-names), and use [replacing](#replacing) for text. No redaction reaches a
key, so log a list of entries and not an array by document or by email.

### 02. Should a field be masked, removed, or allowed?

| Choose                | When                                                                                       |
|-----------------------|--------------------------------------------------------------------------------------------|
| A mask                | Its presence or its visible part helps the reader, such as the last digits of a document.  |
| [removing](#removing) | The masked value would only take space, such as a stack trace.                             |
| [keeping](#keeping)   | You do not control which fields arrive, such as the body of a request. Name the safe ones. |

### 03. Does a masked value reveal its length?

Yes, except in `SecretRedaction` and in the redactions with `Mask::fixed()`. When the length is sensitive, use
[masking](#masking) with `Mask::fixed()`.

### 04. Why is a metric not written inside an entry?

CloudWatch reads a metric only from a JSON line in the shape of its format, and an entry has a shape of its own.
The component and the correlation id on both lines tell which entries surround a metric.

## License

**Logger** is licensed under [MIT](LICENSE).

## Contributing

Please follow the [contributing guidelines](https://github.com/tiny-blocks/.github/blob/main/CONTRIBUTING.md) to
contribute to the project.
