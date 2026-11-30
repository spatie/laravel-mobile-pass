<?php

use Illuminate\Support\Facades\Event;
use Spatie\LaravelMobilePass\Events\AppleMobilePassLogsReceived;

it('will fire an event when logs are received', function (array $logEntries) {
    Event::fake();

    $this
        ->postJson(route('mobile-pass.logs'), ['logs' => $logEntries])
        ->assertOk()
        ->assertContent('');

    Event::assertDispatched(fn (AppleMobilePassLogsReceived $event) => $event->logEntries === $logEntries);
})->with([
    'messages' => [['entry1', 'entry2']],
    'empty logs' => [[]],
    'associative entries remain unchanged' => [['error' => 'entry1', 0 => 'entry2']],
]);

it('returns 200 and dispatches an empty event for invalid logs', function (string $body) {
    Event::fake();

    $this
        ->call('POST', route('mobile-pass.logs'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
        ], $body)
        ->assertOk()
        ->assertContent('');

    Event::assertDispatched(fn (AppleMobilePassLogsReceived $event) => $event->logEntries === []);
})->with([
    'missing logs' => '{}',
    'empty body' => '',
    'string logs' => '{"logs":"entry1"}',
    'null logs' => '{"logs":null}',
    'boolean logs' => '{"logs":false}',
    'numeric logs' => '{"logs":42}',
    'malformed JSON' => 'not-json',
]);

it('dispatches an event for every request', function () {
    Event::fake();

    $this
        ->postJson(route('mobile-pass.logs'), ['logs' => ['entry1']])
        ->assertOk();

    $this
        ->postJson(route('mobile-pass.logs'), [])
        ->assertOk();

    Event::assertDispatchedTimes(AppleMobilePassLogsReceived::class, 2);
});
