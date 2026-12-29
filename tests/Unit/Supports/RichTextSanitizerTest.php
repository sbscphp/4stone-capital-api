<?php

use App\Supports\RichTextSanitizer;
use App\Supports\SafeUrl;

it('keeps formatting and removes everything that can run code', function (string $html, ?string $expected) {
    expect(RichTextSanitizer::sanitize($html))->toBe($expected);
})->with([
    'formatting' => ['<h1>A</h1><p><b>B</b> <i>C</i></p>', '<h2>A</h2><p><strong>B</strong> <em>C</em></p>'],
    'unknown tag keeps its text' => ['<div class="x"><span style="color:red">Hi</span></div>', 'Hi'],
    'script' => ['<p>A</p><script>alert(1)</script>', '<p>A</p>'],
    'event handler' => ['<p onclick="alert(1)">A</p>', '<p>A</p>'],
    'image with handler' => ['<p>A</p><img src=x onerror=alert(1)>', '<p>A</p>'],
    'script link' => ['<a href="javascript:alert(1)">A</a>', '<a>A</a>'],
    'script link hidden by a tab' => ["<a href=\"java\tscript:alert(1)\">A</a>", '<a>A</a>'],
    'script link hidden by an entity' => ['<a href="&#106;avascript:alert(1)">A</a>', '<a>A</a>'],
    'svg' => ['<p>A</p><svg><style><img src=x onerror=alert(1)></style></svg>', '<p>A</p>'],
    'comment' => ['<p>A<!-- <script>x</script> --></p>', '<p>A</p>'],
    'closing the body early' => ['</body><script>alert(1)</script><p>A</p>', '<p>A</p>'],
    'escaped markup stays text' => ['<p>&lt;script&gt;</p>', '<p>&lt;script&gt;</p>'],
    'quotes in an attribute' => ['<a href="/a" title="&quot;><script>">A</a>', '<a href="/a" title="&quot;&gt;&lt;script&gt;">A</a>'],
    'new tab' => ['<a href="https://a.co" target="_blank">A</a>', '<a href="https://a.co" target="_blank" rel="noopener">A</a>'],
    'other languages' => ['<p>Ẹ káàbọ̀ ₦5</p>', '<p>Ẹ káàbọ̀ ₦5</p>'],
    'empty editor' => ['<p>&nbsp;<br></p>', null],
]);

it('tells safe addresses from unsafe ones', function (string $url, bool $isAllowed) {
    expect(SafeUrl::isAllowed($url))->toBe($isAllowed);
})->with([
    ['https://4stone.com/a?b=c#d', true], ['/about', true], ['#team', true], ['mailto:a@b.co', true], ['tel:+234800', true],
    ['javascript:alert(1)', false], ['JaVaScRiPt:alert(1)', false], ['data:text/html,x', false], ['//evil.com', false],
    ['/\\evil.com', false], ['4stone.com', false], ['https:', false], ['', false],
]);
