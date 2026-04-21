<?php

use App\Exceptions\DomainException;
use App\Services\Training\HtmlSanitizer;

it('keeps allowed tags and attributes', function () {
    $s = new HtmlSanitizer();
    $html = '<p><strong>Hello</strong> <em>world</em></p><ul><li>one</li></ul>';
    $out = $s->sanitize($html);
    expect($out)->toContain('<p><strong>Hello</strong>')
        ->and($out)->toContain('<ul><li>one</li></ul>');
});

it('rejects disallowed tags', function () {
    $s = new HtmlSanitizer();
    try {
        $s->sanitize('<p>Hi</p><script>alert(1)</script>');
        test()->fail('Expected disallowed_tag');
    } catch (DomainException $e) {
        expect($e->code())->toBe('disallowed_tag');
    }
});

it('rejects non-local image src', function () {
    $s = new HtmlSanitizer();
    try {
        $s->sanitize('<p><img src="https://evil.example/x.png"></p>');
        test()->fail('Expected invalid_question_asset_src');
    } catch (DomainException $e) {
        expect($e->code())->toBe('invalid_question_asset_src');
    }
});

it('accepts local:// image src', function () {
    $s = new HtmlSanitizer();
    $out = $s->sanitize('<p><img src="local://question_asset/11111111-1111-1111-1111-111111111111" alt="x"></p>');
    expect($out)->toContain('local://question_asset/');
});

it('rejects unsafe TeX macros', function () {
    $s = new HtmlSanitizer();
    try {
        $s->sanitize('<p><span class="math">\input{/etc/passwd}</span></p>');
        test()->fail('Expected unsafe_tex_macro');
    } catch (DomainException $e) {
        expect($e->code())->toBe('unsafe_tex_macro');
    }
});
