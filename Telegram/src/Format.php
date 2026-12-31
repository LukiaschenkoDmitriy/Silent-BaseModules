<?php declare(strict_types=1);

namespace Modules\Telegram;

/**
 * How the text of a message is written.
 *
 * Markdown: a small, safe kind: everything is text, except **bold**, _italic_, __underlined__,
 * ~~struck~~, ||spoiler||, `code`, [a link](https://…) and "> " lines (a quote); a value put in by a
 * template (a title with < or *) cannot break it.
 * HTML: as Telegram takes it (<b>, <i>, <a href>, <code>, <pre>), the text has to be valid.
 */
enum Format: string
{
    case Plain = 'plain';
    case Markdown = 'markdown';
    case Html = 'html';

    public function label(): string
    {
        return match ($this) {
            self::Plain => 'Plain',
            self::Markdown => 'Markdown',
            self::Html => 'HTML',
        };
    }

    /** The text to send and its parse_mode */
    public function render(string $text): array
    {
        return match ($this) {
            self::Plain => [$text, null],
            self::Html => [$text, 'HTML'],
            self::Markdown => [self::markdown($text), 'HTML'],
        };
    }

    public static function markdown(string $text): string
    {
        // \x00 marks the parts kept aside below: one in the text (a scraped title) is not taken for one
        $html = htmlspecialchars(str_replace("\x00", '', $text), ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
        // `code` and the address of a link first: nothing inside them is markup
        $kept = [];
        $keep = static function (string $part) use (&$kept): string {
            $kept[] = $part;

            return "\x00" . (count($kept) - 1) . "\x00";
        };
        $html = (string) preg_replace_callback('/`([^`\n]+)`/u', static fn (array $m): string => $keep('<code>' . $m[1] . '</code>'), $html);
        $html = (string) preg_replace_callback('/\[([^\]\n]+)\]\(((?:https?|tg):\/\/[^\s)]+)\)/u', static fn (array $m): string => $keep('<a href="' . str_replace('"', '&quot;', $m[2]) . '">') . $m[1] . '</a>', $html);
        $html = (string) preg_replace('/\*\*(?=\S)(.+?)(?<=\S)\*\*/us', '<b>$1</b>', $html);
        $html = (string) preg_replace('/~~(?=\S)(.+?)(?<=\S)~~/us', '<s>$1</s>', $html);
        $html = (string) preg_replace('/\|\|(?=\S)(.+?)(?<=\S)\|\|/us', '<tg-spoiler>$1</tg-spoiler>', $html);
        $html = (string) preg_replace('/(?<![\w\/])__(?=\S)(.+?)(?<=\S)__(?!\w)/us', '<u>$1</u>', $html);
        $html = (string) preg_replace('/(?<![\w\/])_(?=\S)([^_\n]+?)(?<=\S)_(?!\w)/u', '<i>$1</i>', $html);
        // "> " lines, one after another: one quote
        $html = (string) preg_replace_callback('/(?:^&gt; ?.*(?:\n|$))+/mu', static fn (array $m): string => '<blockquote>' . rtrim((string) preg_replace('/^&gt; ?/mu', '', $m[0]), "\n") . "</blockquote>" . (str_ends_with($m[0], "\n") ? "\n" : ''), $html);
        $html = (string) preg_replace_callback('/\x00(\d+)\x00/', static fn (array $m): string => $kept[(int) $m[1]] ?? '', $html);

        return self::nested($html);
    }

    /**
     * Tags that cross (**a _b** c_: <b>a <i>b</b> c</i>) nested again, as Telegram takes them only so: the
     * one closed early is closed there and opened again after; a close with no open is left out
     */
    public static function nested(string $html): string
    {
        $out = '';
        $open = [];
        foreach (preg_split('/(<\/?[a-z][a-z-]*(?:\s[^>]*)?>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
            if (!preg_match('/^<(\/?)([a-z][a-z-]*)/', $part, $m)) {
                $out .= $part;
                continue;
            }
            if ($m[1] === '') {
                $open[] = [$m[2], $part];
                $out .= $part;
                continue;
            }
            $at = null;
            foreach ($open as $k => [$name]) {
                if ($name === $m[2]) {
                    $at = $k;
                }
            }
            if ($at === null) {
                continue;
            }
            $above = array_slice($open, $at + 1);
            foreach (array_reverse($above) as [$name]) {
                $out .= "</$name>";
            }
            $out .= "</{$m[2]}>";
            $open = array_slice($open, 0, $at);
            foreach ($above as $tag) {
                $out .= $tag[1];
                $open[] = $tag;
            }
        }
        foreach (array_reverse($open) as [$name]) {
            $out .= "</$name>";
        }
        // a tag opened again with nothing in it
        do {
            $out = (string) preg_replace('/<([a-z][a-z-]*)(?:\s[^>]*)?><\/\1>/', '', $out, -1, $count);
        } while ($count > 0);

        return $out;
    }
}
