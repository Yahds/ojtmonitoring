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

    protected function tearDown(): void
    {
        unset($_SESSION['csrf_token']);
    }

    public function testAPopUpWithExtraDataAttributesMatchesTheSharedMarkup(): void
    {
        $attrs = ['data-keep-alive' => '/keep-alive?a=1&b=2', 'data-busy' => true, 'data-gone' => false];
        $html = dialogStart('idle', 'Are you still there?', close: false, attrs: $attrs) . '<p>Body</p>' . dialogEnd();
        $this->assertSame(self::contract('dialog-attrs'), self::tidy($html));
    }

    public static function notDataAttributes(): array
    {
        return [['class'], ['onclick'], ['href'], ['data-x" onclick="alert(1)'], ['data-open'], ["data-x\n"]];
    }

    #[DataProvider('notDataAttributes')]
    public function testAPopUpRefusesAttributesThatAreNotDataOnes(string $name): void
    {
        $this->expectExceptionMessage('only takes data- attributes');
        dialogStart('idle', 'Title', attrs: [$name => 'x']);
    }

    public function testTheToastWithUndoMatchesTheSharedMarkup(): void
    {
        $_SESSION['csrf_token'] = 'test-token';
        $html = toast('Approved Week 8 report.', ['action' => '/undo', 'id' => 12]);
        $this->assertSame(self::contract('toast-undo'), self::tidy($html));
    }

    public static function offSiteActions(): array
    {
        return [['https://evil.example/undo'], ['//evil.example/undo'], ['/\evil.example/undo'], ["/\t/evil.example/undo"], ["/\n/evil.example/undo"], ["/undo\n"], ['javascript:alert(1)'], ['']];
    }

    public static function onSiteActions(): array
    {
        return [['/adviser/reviews/12/undo'], ['/student/journals/undo?id=3']];
    }

    #[DataProvider('onSiteActions')]
    public function testTheToastAcceptsAnUndoActionOnThisSite(string $action): void
    {
        $_SESSION['csrf_token'] = 'test-token';
        $this->assertStringContainsString('action="' . e($action) . '"', toast('Approved.', ['action' => $action, 'id' => 12]));
    }

    #[DataProvider('offSiteActions')]
    public function testTheToastRefusesAnUndoActionOffThisSite(string $action): void
    {
        $_SESSION['csrf_token'] = 'test-token';
        $this->expectExceptionMessage('path on this site');
        toast('Approved.', ['action' => $action, 'id' => 12]);
    }

    public function testTheToastEscapesItsTextTheSameWayAsTheAdviserApp(): void
    {
        $this->assertSame(self::contract('escaping'), self::tidy(toast('Saved "Tom & Jerry <b>" report.')));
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
