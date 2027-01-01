<?php

namespace App\Support;

final class LetterBody
{
    public static function html(?string $body): string
    {
        $body = $body ?? '';
        // Preserve line breaks in letters written before the rich-text editor.
        if (!preg_match('/<\/?[a-z][^>]*>/i', $body)) {
            return nl2br(htmlspecialchars($body, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
        }

        $document = new \DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        try {
            $document->loadHTML('<?xml encoding="UTF-8"><div>'.$body.'</div>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            $root = $document->getElementsByTagName('body')->item(0);
            return $root ? self::children($root) : '';
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private static function children(\DOMNode $parent): string
    {
        $html = '';
        foreach ($parent->childNodes as $node) {
            if ($node instanceof \DOMText) {
                $html .= htmlspecialchars(str_replace("\xc2\xa0", ' ', $node->textContent), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                continue;
            }
            if (!$node instanceof \DOMElement) continue;
            $tag = strtolower($node->tagName);
            if (in_array($tag, ['script','style','iframe','object','embed','svg','math','template','form','input','button','img','video','audio'], true)) continue;
            $content = self::children($node);
            if (!in_array($tag, ['p','br','strong','b','em','i','u','s','ol','ul','li','h2','h3','blockquote','a','span'], true)) {
                $html .= $content;
                continue;
            }
            $attributes = '';
            $styles = [];
            foreach (explode(';', $node->getAttribute('style')) as $declaration) {
                $pair = explode(':', $declaration, 2);
                if (count($pair) !== 2) continue;
                [$property, $value] = array_map('trim', $pair);
                $property = strtolower($property);
                $value = strtolower($value);
                if ($property === 'text-align' && in_array($value, ['left','center','right','justify'], true)) $styles[] = "$property:$value";
                if ($property === 'margin-left' && preg_match('/^(?:0|[1-9][0-9]{0,2})(?:px|em)$/', $value)) $styles[] = "$property:$value";
            }
            // Quill encodes alignment and indentation as classes; store portable HTML for PDF too.
            foreach (preg_split('/\s+/', $node->getAttribute('class')) as $class) {
                if (preg_match('/^ql-align-(center|right|justify)$/', $class, $matches)) $styles[] = 'text-align:'.$matches[1];
                if (preg_match('/^ql-indent-([1-8])$/', $class, $matches)) $styles[] = 'margin-left:'.((int)$matches[1] * 3).'em';
            }
            if ($styles) $attributes .= ' style="'.implode(';', $styles).'"';
            if ($tag === 'a') {
                $href = trim($node->getAttribute('href'));
                if (preg_match('~^(?:https?://|mailto:)[^\s<>]+$~i', $href)) {
                    $attributes .= ' href="'.htmlspecialchars($href, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'" rel="noopener noreferrer"';
                }
            }
            $html .= '<'.$tag.$attributes.'>'.($tag === 'br' ? '' : $content.'</'.$tag.'>');
        }
        return $html;
    }
}
