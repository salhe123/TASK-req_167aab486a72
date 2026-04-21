<?php

namespace App\Services\Training;

use App\Exceptions\DomainException;

/**
 * Hardcoded allowlist per plan §7.2:
 *   tags:  p, ul, ol, li, strong, em, code, pre, img, span.math
 *   img:   only src="local://question_asset/{uuid}"
 *   math:  safe TeX subset — no \input, \include, \href, \def, \let, etc.
 *
 * Anything else → reject the document. We prefer "reject & explain" over
 * silent stripping because the author needs a clear error message.
 */
class HtmlSanitizer
{
    private const ALLOWED_TAGS = ['p', 'ul', 'ol', 'li', 'strong', 'em', 'code', 'pre', 'img', 'span'];
    private const UNSAFE_TEX_MACROS = ['\input', '\include', '\href', '\def', '\let', '\url', '\write', '\csname', '\openin', '\openout'];

    public function sanitize(string $html): string
    {
        // Disallow script/style and other non-allowlisted tags up-front.
        $doc = new \DOMDocument('1.0', 'UTF-8');
        $prev = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"?><root>' . $html . '</root>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        $root = $doc->getElementsByTagName('root')->item(0);
        if (! $root) return '';

        $this->walk($root);

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }
        return $out;
    }

    private function walk(\DOMNode $node): void
    {
        $children = iterator_to_array($node->childNodes);
        foreach ($children as $child) {
            if ($child instanceof \DOMElement) {
                $tag = strtolower($child->tagName);
                if (! in_array($tag, self::ALLOWED_TAGS, true)) {
                    throw DomainException::of('disallowed_tag', "Tag <{$tag}> is not permitted.", 422, ['tag' => $tag]);
                }
                if ($tag === 'img') {
                    $this->validateImg($child);
                } elseif ($tag === 'span') {
                    $this->validateSpan($child);
                } else {
                    // Strip all attributes on these generic tags.
                    $this->stripAllAttributes($child);
                }
                $this->walk($child);
            }
        }
    }

    private function validateImg(\DOMElement $img): void
    {
        $src = $img->getAttribute('src');
        if (! preg_match('#^local://question_asset/[0-9a-fA-F-]{36}$#', $src)) {
            throw DomainException::of(
                'invalid_question_asset_src',
                'Image src must be local://question_asset/{uuid}.',
                422,
                ['got_src' => $src],
            );
        }
        // Keep only src and alt.
        $alt = $img->getAttribute('alt');
        $this->stripAllAttributes($img);
        $img->setAttribute('src', $src);
        if ($alt !== '') $img->setAttribute('alt', $alt);
    }

    private function validateSpan(\DOMElement $span): void
    {
        $class = $span->getAttribute('class');
        if ($class !== 'math') {
            throw DomainException::of('disallowed_span_class', '<span> must use class="math".', 422, ['class' => $class]);
        }
        $tex = trim($span->textContent);
        foreach (self::UNSAFE_TEX_MACROS as $bad) {
            if (stripos($tex, $bad) !== false) {
                throw DomainException::of('unsafe_tex_macro', "TeX macro {$bad} is not permitted.", 422, ['macro' => $bad]);
            }
        }
        $this->stripAllAttributes($span);
        $span->setAttribute('class', 'math');
    }

    private function stripAllAttributes(\DOMElement $el): void
    {
        for ($i = $el->attributes->length - 1; $i >= 0; $i--) {
            $attr = $el->attributes->item($i);
            $el->removeAttribute($attr->name);
        }
    }
}
