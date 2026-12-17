<?php

namespace BlazingSun\Gdpr\Blocking;

use BlazingSun\Gdpr\Consent\Catalog;
use BlazingSun\Gdpr\Settings;
use Dom\Element;
use Dom\HTMLDocument;

/**
 * Holds back third-party content in the final HTML until the visitor allows it (spec §3.7).
 * DOM-based (PHP's HTML5 parser), never regex. The browser script restores allowed elements:
 *   <script src>  → type="text/plain" data-gdpr-src data-gdpr-consent="key"   (original type kept in data-gdpr-type)
 *   <iframe|img|video|audio|embed|source src> → data-gdpr-src;  <img|source srcset> → data-gdpr-srcset;
 *   <object data> → data-gdpr-data;  <link href> → data-gdpr-href
 * Contents of <template> are not touched (the parser keeps them out of the tree), nor elements with data-gdpr-ignore.
 */
class HtmlBlocker
{
    private const LINK_RELS = ['stylesheet', 'preconnect', 'dns-prefetch', 'preload', 'prefetch', 'modulepreload'];

    /** Each document is parsed once; this caps the cheap image/link checks on pathological pages (never the loaders below). */
    private const MAX_ELEMENTS = 2000;

    /** Elements that load third-party code or players: always checked, whatever the page size. */
    private const LOADERS = 'script[src], iframe[src], video[src], audio[src], embed[src], object[data], source[src], source[srcset]';

    /** URL attributes held back per tag; others use src. */
    private const URL_ATTRIBUTES = ['link' => ['href'], 'object' => ['data'], 'img' => ['srcset', 'src'], 'source' => ['srcset', 'src']];

    /** Schemes for which browsers read `scheme:host` with any number of (back)slashes. */
    private const SPECIAL_SCHEME = '#^(?:https?|wss?|ftp):#i';

    public function __construct(private readonly Catalog $catalog, private readonly Settings $settings) {}

    /** @param  string  $host  the site's own host; also allowed: its subdomains and config('gdpr.allowed_hosts') */
    public function transform(string $html, string $host): string
    {
        if (preg_match('/<(script|iframe|img|link|video|audio|embed|object|source)\b/i', $html) !== 1) {
            return $html;
        }
        $isDocument = preg_match('/^\s*(<!--.*?-->\s*)*<(!doctype|html)\b/is', $html) === 1;
        $document = HTMLDocument::createFromString($isDocument ? $html : '<!DOCTYPE html><html><body>'.$html, LIBXML_NOERROR);

        $rules = $this->catalog->blockRules();
        $context = [
            'rules' => $rules,
            'hosts' => $this->ownHosts($host),
            'external' => $this->settings->banner()['block_external'],
            'fallback' => $this->catalog->fallbackCategory(),
            'pixel' => isset($this->catalog->categories()['marketing']) ? 'marketing' : $this->catalog->fallbackCategory(),
        ];
        $changed = false;
        foreach ($document->querySelectorAll(self::LOADERS) as $element) {
            $changed = $this->hold($element, $context) || $changed;
        }
        foreach ($document->querySelectorAll('img[src], img[srcset], link[href]') as $index => $element) {
            if ($index >= self::MAX_ELEMENTS) {
                break;
            }
            $changed = $this->hold($element, $context) || $changed;
        }
        if (! $changed) {
            return $html;
        }

        return $isDocument ? $document->saveHtml() : $document->body->innerHTML;
    }

    private function hold(Element $element, array $context): bool
    {
        if ($element->hasAttribute('data-gdpr-ignore') || $element->hasAttribute('data-gdpr-consent')) {
            return false;
        }
        $tag = strtolower($element->localName);
        $attributes = array_values(array_filter(self::URL_ATTRIBUTES[$tag] ?? ['src'], $element->hasAttribute(...)));
        $urls = [];
        foreach ($attributes as $attribute) {
            $value = trim((string) $element->getAttribute($attribute));
            array_push($urls, ...($attribute === 'srcset' ? $this->srcsetUrls($value) : [$value]));
        }
        $key = $this->matchService($urls, $context['rules']);
        if ($key === '') {
            return false; // a necessary service
        }
        if ($key === null) {
            $key = $this->unlistedKey($element, $tag, $urls, $context);
        }
        if ($key === null) {
            return false;
        }
        if ($tag === 'link' && array_intersect(preg_split('/\s+/', strtolower((string) $element->getAttribute('rel'))), self::LINK_RELS) === []) {
            return false;
        }

        foreach ($attributes as $attribute) {
            $element->setAttribute('data-gdpr-'.$attribute, trim((string) $element->getAttribute($attribute)));
            $element->removeAttribute($attribute);
        }
        $element->setAttribute('data-gdpr-consent', $key);
        if ($tag === 'script') {
            if ($element->hasAttribute('type')) {
                $element->setAttribute('data-gdpr-type', (string) $element->getAttribute('type'));
            }
            $element->setAttribute('type', 'text/plain');
        }

        return true;
    }

    /** Content no service lists: other-origin loaders (when block_external), and tracking pixels. */
    private function unlistedKey(Element $element, string $tag, array $urls, array $context): ?string
    {
        if (array_filter($urls, fn (string $url) => $this->isExternal($url, $context['hosts'])) === []) {
            return null;
        }
        if ($tag === 'img') {
            $pixel = (int) $element->getAttribute('width') <= 2 && (int) $element->getAttribute('height') <= 2
                && $element->hasAttribute('width') && $element->hasAttribute('height');

            return $pixel ? $context['pixel'] : null;
        }
        // Pictures are images: only listed services hold their sources.
        if ($tag === 'link' || ($tag === 'source' && strtolower((string) $element->parentElement?->localName) === 'picture')) {
            return null;
        }

        return $context['external'] ? $context['fallback'] : null;
    }

    /** @return list<string> the candidate URLs of a srcset ("url 2x, url 640w") */
    private function srcsetUrls(string $srcset): array
    {
        return array_values(array_filter(array_map(fn (string $candidate) => preg_split('/\s+/', trim($candidate))[0], explode(',', $srcset))));
    }

    /** Service key whose block fragment is in one of the URLs; '' for necessary services; null when none matches. */
    private function matchService(array $urls, array $rules): ?string
    {
        foreach ($urls as $url) {
            foreach ($rules as $fragment => $key) {
                if ($fragment !== '' && stripos($url, (string) $fragment) !== false) {
                    return $key;
                }
            }
        }

        return null;
    }

    /** While `vite dev` runs, its server (public/hot) serves the site's own scripts. */
    private function viteDevHost(): array
    {
        $hot = public_path('hot');

        return is_file($hot) ? array_filter([(string) parse_url(trim((string) file_get_contents($hot)), PHP_URL_HOST)]) : [];
    }

    /**
     * String-level fallback when transform() fails (BlockScripts fails closed): every <script src> / <iframe src> whose
     * host is not the site's gets src renamed to data-gdpr-src (no consent key, so it stays off), scripts type="text/plain".
     * The first of duplicate attributes wins in HTML, so the inserted type beats an existing one.
     */
    public function neutralise(string $html, string $host): string
    {
        $hosts = $this->ownHosts($host);

        return (string) preg_replace_callback('/<(script|iframe)\b[^>]*>/i', function (array $tag) use ($hosts) {
            $src = '/(?<=[\s\/"\'])src(?=\s*=)/i';
            if (preg_match('/(?<=[\s\/"\'])src\s*=\s*(?|"([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $tag[0], $url) !== 1
                || ! $this->isExternal(html_entity_decode($url[1], ENT_QUOTES | ENT_HTML5), $hosts)) {
                return $tag[0];
            }
            $held = (string) preg_replace($src, 'data-gdpr-src', $tag[0]);

            return strtolower($tag[1]) === 'script' ? substr_replace($held, ' type="text/plain"', 7, 0) : $held;
        }, $html);
    }

    /** The site's host, config('gdpr.allowed_hosts') and the Vite dev server; subdomains of each count too. */
    private function ownHosts(string $host): array
    {
        return array_map('strtolower', array_merge([$host], config('gdpr.allowed_hosts', []), $this->viteDevHost()));
    }

    private function isExternal(string $url, array $hosts): bool
    {
        $host = $this->hostOf($url);
        if ($host === '') {
            return false; // relative, data:, blob:, javascript:… — nothing loads from another host
        }
        foreach ($hosts as $own) {
            if ($own !== '' && ($host === $own || str_ends_with($host, '.'.$own))) {
                return false;
            }
        }

        return true;
    }

    /**
     * The host a browser would load $url from, '' for same-origin/non-network URLs. Read as the WHATWG URL parser does,
     * not as parse_url: tab/CR/LF removed, "\" is "/", and http(s) takes any number of slashes ("https:\\evil.com").
     */
    private function hostOf(string $url): string
    {
        $url = str_replace(['\\', "\t", "\n", "\r"], ['/', '', '', ''], trim($url, "\x00..\x20"));
        if (preg_match(self::SPECIAL_SCHEME, $url, $scheme) === 1) {
            $rest = substr($url, strlen($scheme[0]));
        } elseif (str_starts_with($url, '//')) {
            $rest = $url;
        } else {
            return '';
        }
        $authority = preg_split('#[/?\#]#', ltrim($rest, '/'), 2)[0];
        $authority = substr($authority, (int) strrpos('@'.$authority, '@')); // userinfo: the host follows the last "@"
        $host = str_starts_with($authority, '[') ? strstr($authority, ']', true).']' : explode(':', $authority, 2)[0];

        return rtrim(strtolower($host), '.');
    }
}
