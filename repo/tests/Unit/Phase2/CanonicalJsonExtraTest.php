<?php

use App\Support\CanonicalJson;

enum Color: string {
    case RED = 'red';
    case BLUE = 'blue';
}

enum Plain {
    case ON;
    case OFF;
}

it('serializes DateTimeInterface as ATOM', function () {
    $dt = new DateTimeImmutable('2026-04-20T12:34:56+00:00');
    expect(CanonicalJson::encode(['t' => $dt]))->toBe('{"t":"2026-04-20T12:34:56+00:00"}');
});

it('serializes backed enums by value and unit enums by name', function () {
    expect(CanonicalJson::encode(['c' => Color::RED]))->toBe('{"c":"red"}');
    expect(CanonicalJson::encode(['s' => Plain::ON]))->toBe('{"s":"ON"}');
});

it('serializes plain stdClass by attribute order', function () {
    $o = new stdClass();
    $o->b = 1; $o->a = 2;
    expect(CanonicalJson::encode($o))->toBe('{"a":2,"b":1}');
});
