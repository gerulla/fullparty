<?php

use App\Support\Input\TextInputSanitizer;

it('normalizes invisible characters and respects the line break policy', function () {
    $sanitizer = new TextInputSanitizer;
    $raw = "E\u{0301}quipe\u{00A0}\u{200B}Raid\x07";

    $expected = class_exists(Normalizer::class)
        ? 'Équipe Raid'
        : "E\u{0301}quipe Raid";

    expect($sanitizer->sanitizeSingleLine($raw))->toBe($expected);

    $raw = "Line\u{00A0}one\u{200B}\r\nSecond\u{202E} line\t";

    expect($sanitizer->sanitizeMultiline($raw))->toBe("Line one\nSecond line");
});

it('neutralizes unsafe markdown links without stripping formatting', function () {
    $sanitizer = new TextInputSanitizer;
    $raw = "## Usage\r\n\n<script>alert('x')</script>\n[bad](javascript:alert(1))\n![bad](data:text/html,<svg onload=alert(1)>)\n    keep indentation";

    expect($sanitizer->sanitizeMarkdown($raw))->toBe("## Usage\n\n&lt;script&gt;alert('x')&lt;/script&gt;\n[bad](#blocked-alert(1))\n![bad](#blocked-text/html,&lt;svg onload=alert(1)&gt;)\n    keep indentation");

    $raw = "[encoded](java&#x200B;script:alert(1))\n[spaced](j a v a s c r i p t:alert(1))\n[vb](vbscript:msgbox(1))";

    expect($sanitizer->sanitizeMarkdown($raw))->toBe("[encoded](#blocked-alert(1))\n[spaced](#blocked-alert(1))\n[vb](#blocked-msgbox(1))");
});

it('preserves resource blockquotes without restoring escaped HTML or dangerous links', function () {
    $sanitizer = new TextInputSanitizer;
    $raw = "> Ready check\n>\n> > Nested quote\n\n> <script>alert(1)</script> [bad](javascript:alert(1))\n\nText > comparison";

    expect($sanitizer->sanitizeMarkdown($raw, preserveBlockquotes: true))->toBe(
        "> Ready check\n>\n> > Nested quote\n\n> &lt;script&gt;alert(1)&lt;/script&gt; [bad](#blocked-alert(1))\n\nText &gt; comparison"
    );
    expect($sanitizer->sanitizeMarkdown('> Existing behavior'))->toBe('&gt; Existing behavior');
});
