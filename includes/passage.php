<?php
/**
 * Quill offsets count UTF-16 code units. The client translates to Unicode
 * code points, omitting Quill's final newline. Verify both position and text
 * against the saved revision, including when two sentences are identical.
 */
function passageDocument(string $html): array {
    if (!class_exists(DOMDocument::class) || !function_exists('mb_strlen')) {
        throw new DomainException('Enable PHP DOM and mbstring to review revisions.', 503);
    }
    $doc = new DOMDocument('1.0', 'UTF-8');
    $doc->loadHTML('<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>' . $html . '</body></html>',
        LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    $body = $doc->getElementsByTagName('body')->item(0);
    $blocks = [];
    foreach ($body->childNodes as $node) {
        if ($node instanceof DOMText && trim($node->data) === '') continue;
        if (in_array($node->nodeName, ['ul', 'ol'], true)) {
            foreach ($node->childNodes as $li) {
                if ($li->nodeName !== 'li') throw new DomainException('Select prose in a simple text scene.');
                $blocks[] = $li;
            }
        } elseif (in_array($node->nodeName, ['p','h1','h2','h3','h4','h5','h6','blockquote','pre'], true)) {
            $blocks[] = $node;
        } else {
            throw new DomainException('Use plain paragraphs for a revision. You can still discuss this scene.');
        }
    }
    $lines = array_map(fn($block) => $block->textContent, $blocks);
    return [$doc, $body, $blocks, implode("\n", $lines)];
}

/** Copy only the inline nodes occupying [start, end), keeping their formatting. */
function passageSlice(DOMNode $node, int $start, int $end): DOMNode {
    if ($node instanceof DOMText) {
        return $node->ownerDocument->createTextNode(mb_substr($node->data, $start, $end - $start, 'UTF-8'));
    }
    $out = $node->cloneNode(false);
    $position = 0;
    foreach ($node->childNodes as $child) {
        $size = mb_strlen($child->textContent, 'UTF-8');
        $a = max(0, $start - $position);
        $b = min($size, $end - $position);
        if ($b > $a) $out->appendChild(passageSlice($child, $a, $b));
        $position += $size;
    }
    return $out;
}

/** The model returns plain text. It never supplies markup, a target or an offset.
 * A null replacement validates the range before contacting the provider. */
function replacePassage(string $html, int $start, string $original, ?string $replacement = null): ?string {
    [$doc, $body, $blocks, $text] = passageDocument($html);
    $length = mb_strlen($original, 'UTF-8');
    if ($start < 0 || trim($original) === '' || mb_substr($text, $start, $length, 'UTF-8') !== $original) {
        throw new DomainException('This selection no longer matches the draft. Select the passage again.', 409);
    }
    $end = $start + $length;
    $pos = 0;
    $first = $last = null;
    foreach ($blocks as $i => $block) {
        $right = $pos + mb_strlen($block->textContent, 'UTF-8');
        if ($start >= $pos && $start <= $right) [$first, $leftCut] = [$i, $start - $pos];
        if ($end >= $pos && $end <= $right) [$last, $rightCut] = [$i, $end - $pos];
        $pos = $right + 1;
    }
    if ($first === null || $last === null) throw new DomainException('Select the passage again.', 409);
    for ($i = $first; $i <= $last; $i++) {
        $block = $blocks[$i];
        if ($first !== $last && $block->nodeName !== 'p') {
            throw new DomainException('Select one block at a time for headings, lists or quotes.');
        }
        foreach ($block->getElementsByTagName('*') as $inline) {
            if (!in_array($inline->nodeName, ['strong','b','em','i','u','s','a','span','code','sub','sup'], true)
                && !($inline->nodeName === 'br' && $block->childNodes->length === 1)) {
                throw new DomainException('Select text without embedded content.');
            }
        }
    }
    if ($replacement === null) return null;
    $lines = explode("\n", $replacement);
    $anchor = $blocks[$first];
    if (count($lines) > 1 && $anchor->nodeName !== 'p') {
        throw new DomainException('This block needs a single-line suggestion. Ask for one line.');
    }
    $prefix = passageSlice($anchor, 0, $leftCut);
    $tail = $blocks[$last];
    $suffix = passageSlice($tail, $rightCut, mb_strlen($tail->textContent, 'UTF-8'));
    foreach ($lines as $n => $line) {
        $new = $n === 0 ? $prefix : ($n === count($lines) - 1 ? $tail : $anchor)->cloneNode(false);
        if ($line !== '') $new->appendChild($doc->createTextNode($line));
        if ($n === count($lines) - 1) {
            while ($suffix->firstChild) $new->appendChild($suffix->firstChild);
        }
        if (!$new->hasChildNodes()) $new->appendChild($doc->createElement('br'));
        $anchor->parentNode->insertBefore($new, $anchor);
    }
    for ($i = $first; $i <= $last; $i++) $blocks[$i]->parentNode->removeChild($blocks[$i]);
    $out = '';
    foreach ($body->childNodes as $child) $out .= $doc->saveHTML($child);
    $expected = mb_substr($text, 0, $start, 'UTF-8') . $replacement . mb_substr($text, $end, null, 'UTF-8');
    if (passageDocument($out)[3] !== $expected) {
        throw new DomainException('Could not preserve the surrounding text. Choose a smaller passage.', 409);
    }
    return $out;
}
