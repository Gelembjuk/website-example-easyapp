<?php

namespace App\Handlers;

use League\CommonMark\GithubFlavoredMarkdownConverter;

/**
 * Pages, posts and product descriptions are written in Markdown and turned into HTML once, when
 * they are saved (the *_html columns), not on every view.
 *
 * Safe for any text: raw HTML typed into the text is escaped, javascript: and data: links are
 * dropped. So even a stolen admin account cannot put a script on the site through a post.
 */
class Markdown extends Handler {
    private ?GithubFlavoredMarkdownConverter $converter = null;

    public function toHtml(string $markdown): string
    {
        if ($this->converter === null) {
            $this->converter = new GithubFlavoredMarkdownConverter([
                'html_input' => 'escape',
                'allow_unsafe_links' => false,
                'max_nesting_level' => 50,
            ]);
        }
        return trim((string) $this->converter->convert($markdown));
    }
}
