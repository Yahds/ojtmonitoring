<?php
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../src/helpers.php';
require_once __DIR__ . '/../src/csrf.php';
require_once __DIR__ . '/../src/components.php';

// the adviser app's shared-markup.test.js checks its Pug against the same files
class SharedMarkupTest extends TestCase
{
    // comments and the spaces between tags do not count
    private static function tidy(string $html): string
    {
        return trim(preg_replace(['/<!--.*?-->/s', '/>\s+</'], ['', '><'], $html));
    }

    private static function contract(string $name): string
    {
        return self::tidy(file_get_contents(__DIR__ . "/../../shared/markup/$name.html"));
    }

    public function testThePopUpMatchesTheSharedMarkup(): void
    {
        $html = dialogStart('remove-item', 'Remove Week 8 report?') . '<p>Ana sees it is removed.</p>' . dialogEnd();
        $this->assertSame(self::contract('dialog'), self::tidy($html));
    }

    public function testAPopUpWithoutCloseThatOpensOnPageLoadMatchesTheSharedMarkup(): void
    {
        $html = dialogStart('still-there', 'Are you still there?', close: false, open: true) . '<p>Body</p>' . dialogEnd();
        $this->assertSame(self::contract('dialog-open-no-close'), self::tidy($html));
    }

    public function testTheToastWithUndoMatchesTheSharedMarkup(): void
    {
        $_SESSION['csrf_token'] = 'test-token';
        $html = toast('Approved Week 8 report.', ['action' => '/undo', 'id' => 12]);
        $this->assertSame(self::contract('toast-undo'), self::tidy($html));
    }

    public function testTheToastWithoutUndoMatchesTheSharedMarkup(): void
    {
        $this->assertSame(self::contract('toast'), self::tidy(toast('Saved changes.')));
    }

    public static function flashCases(): array
    {
        return [['error', 'Pick a date.'], ['success', 'Saved changes.']];
    }

    #[DataProvider('flashCases')]
    public function testTheMessageMatchesTheSharedMarkup(string $type, string $text): void
    {
        $flash = ['type' => $type, 'text' => $text];
        ob_start();
        require __DIR__ . '/../src/views/flash.php';
        $this->assertSame(self::contract("flash-$type"), self::tidy(ob_get_clean()));
    }
}
