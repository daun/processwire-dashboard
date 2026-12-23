<?php

namespace Daun\Dashboard\Tests;

use ProcessWire\Page;
use ProcessWire\PageArray;
use ProcessWire\WirePermissionException;

error_reporting(E_ALL);

require __DIR__.'/support/processwire-stubs.php';

$root = dirname(__DIR__);
// The module's relative require expects its directory to be named Dashboard.
$tmpBase = sys_get_temp_dir().'/dashboard-tests-'.bin2hex(random_bytes(8));
$tmpDir = $tmpBase.'/Dashboard';

$cleanup = function () use ($tmpBase, $tmpDir) {
    foreach (glob($tmpDir.'/*') ?: [] as $file) {
        @unlink($file);
    }
    @rmdir($tmpDir);
    @rmdir($tmpBase);
};
register_shutdown_function($cleanup);

if (!is_dir($tmpDir) && !mkdir($tmpDir, 0700, true)) {
    fwrite(STDERR, "Could not create temp dir {$tmpDir}\n");
    exit(1);
}
copy($root.'/DashboardPanel.class.php', $tmpDir.'/DashboardPanel.class.php');
copy($root.'/DashboardPanelCollection.module', $tmpDir.'/DashboardPanelCollection.module');

require $tmpDir.'/DashboardPanelCollection.module';

$cleanup(); // remove copies right after loading

require __DIR__.'/support/doubles.php';

$tests = ['pass' => 0, 'fail' => 0, 'failures' => []];

function test($name, callable $fn)
{
    global $tests;
    try {
        $fn();
        ++$tests['pass'];
        echo "  ok   {$name}\n";
    } catch (\Throwable $e) {
        ++$tests['fail'];
        $tests['failures'][] = $name.': '.$e->getMessage();
        echo "  FAIL {$name}\n       {$e->getMessage()}\n";
    }
}

function assertTrue($condition, $message = 'expected true')
{
    if (!$condition) {
        throw new \Exception($message);
    }
}

function assertSame($expected, $actual, $message = '')
{
    if ($expected !== $actual) {
        throw new \Exception(sprintf(
            '%sexpected %s, got %s',
            $message ? $message.': ' : '',
            var_export($expected, true),
            var_export($actual, true)
        ));
    }
}

const COLUMNS_STATUS = ['title' => 'Title', 'published__' => 'Published', 'visible__' => 'Visible'];

function panel(array $pages, array $options = [], array $api = [])
{
    $collection = new PageArray($pages, $options['selector'] ?? '');
    unset($options['selector']);

    $fakePages = $api['pages'] ?? new FakePages($pages, array_map(function ($p) {
        return $p->id;
    }, $pages));

    return new TestPanel(
        [
            'config'  => $api['config'] ?? new FakeConfig(true),
            'pages'   => $fakePages,
            'session' => $api['session'] ?? new FakeSession(new FakeCsrf(true)),
        ],
        ['collection' => $collection] + $options
    );
}

function post(?array $actions = null)
{
    $_POST = $actions === null ? [] : ['actions' => $actions];
}

function page($id, $status = 1, array $flags = [])
{
    $p = new Page($id, $status);
    foreach ($flags as $key => $value) {
        $p->{$key} = $value;
    }

    return $p;
}

echo "DashboardPanelCollection AJAX actions\n\n";

echo "publish\n";

test('publishes an unpublished page and refetches', function () {
    $p = page(101, 1 | Page::statusUnpublished);
    $panel = panel([$p], ['columns' => COLUMNS_STATUS]);
    post(['publish' => [101 => '1']]);
    $panel->runAjaxActions();

    assertSame(false, $p->isUnpublished(), 'page should be published');
    assertSame(['status'], $p->saves);
    assertSame(1, $panel->refetchCount);
});

test('unpublishes a published page and refetches', function () {
    $p = page(101);
    $panel = panel([$p], ['columns' => COLUMNS_STATUS]);
    post(['publish' => [101 => '']]);
    $panel->runAjaxActions();

    assertSame(true, $p->isUnpublished(), 'page should be unpublished');
    assertSame(['status'], $p->saves);
    assertSame(1, $panel->refetchCount);
});

test('denies publishing when page is not publishable', function () {
    $p = page(101, 1 | Page::statusUnpublished, ['isPublishable' => false]);
    $panel = panel([$p], ['columns' => COLUMNS_STATUS]);
    post(['publish' => [101 => '1']]);
    $panel->runAjaxActions();

    assertSame(true, $p->isUnpublished(), 'page must stay unpublished');
    assertSame([], $p->saves);
    assertSame(0, $panel->refetchCount);
});

test('denies unpublishing when page is not publishable', function () {
    $p = page(101, 1, ['isPublishable' => false]);
    $panel = panel([$p], ['columns' => COLUMNS_STATUS]);
    post(['publish' => [101 => '']]);
    $panel->runAjaxActions();

    assertSame(false, $p->isUnpublished(), 'page must stay published');
    assertSame([], $p->saves);
});

test('publish is a no-op when state already matches', function () {
    $published = page(101);
    $unpublished = page(102, 1 | Page::statusUnpublished);
    $panel = panel([$published, $unpublished], ['columns' => COLUMNS_STATUS]);
    post(['publish' => [101 => '1', 102 => '0']]);
    $panel->runAjaxActions();

    assertSame([], $published->saves);
    assertSame([], $unpublished->saves);
    assertSame(0, $panel->refetchCount, 'no refetch without actual change');
});

echo "\nshow\n";

test('shows a hidden page and refetches', function () {
    $p = page(101, 1 | Page::statusHidden);
    $panel = panel([$p], ['columns' => COLUMNS_STATUS]);
    post(['show' => [101 => '1']]);
    $panel->runAjaxActions();

    assertSame(false, $p->isHidden());
    assertSame(['status'], $p->saves);
    assertSame(1, $panel->refetchCount);
});

test('hides a visible page and refetches', function () {
    $p = page(101);
    $panel = panel([$p], ['columns' => COLUMNS_STATUS]);
    post(['show' => [101 => '']]);
    $panel->runAjaxActions();

    assertSame(true, $p->isHidden());
    assertSame(['status'], $p->saves);
    assertSame(1, $panel->refetchCount);
});

test('denies show/hide when page is not editable', function () {
    $hidden = page(101, 1 | Page::statusHidden, ['isEditable' => false]);
    $visible = page(102, 1, ['isEditable' => false]);
    $panel = panel([$hidden, $visible], ['columns' => COLUMNS_STATUS]);
    post(['show' => [101 => '1', 102 => '0']]);
    $panel->runAjaxActions();

    assertSame(true, $hidden->isHidden(), 'must stay hidden');
    assertSame(false, $visible->isHidden(), 'must stay visible');
    assertSame(0, $panel->refetchCount);
});

test('show is a no-op when state already matches', function () {
    $visible = page(101);
    $hidden = page(102, 1 | Page::statusHidden);
    $panel = panel([$visible, $hidden], ['columns' => COLUMNS_STATUS]);
    post(['show' => [101 => '1', 102 => '0']]);
    $panel->runAjaxActions();

    assertSame([], $visible->saves);
    assertSame([], $hidden->saves);
    assertSame(0, $panel->refetchCount);
});

echo "\ntrash\n";

test('trashes a trashable page and refetches', function () {
    $p = page(101);
    $panel = panel([$p], ['actions' => ['view', 'edit', 'trash']]);
    post(['trash' => [101 => '1']]);
    $panel->runAjaxActions();

    assertSame([101], $panel->pages->trashed);
    assertSame(1, $panel->refetchCount);
});

test('restores a restorable page and refetches', function () {
    $p = page(101, 1 | Page::statusTrash, ['isRestorable' => true]);
    $panel = panel([$p], ['actions' => ['trash']]);
    post(['trash' => [101 => '']]);
    $panel->runAjaxActions();

    assertSame([101], $panel->pages->restored);
    assertSame(1, $panel->refetchCount);
});

test('denies trashing when page is not trashable', function () {
    $p = page(101, 1, ['isTrashable' => false]);
    $panel = panel([$p], ['actions' => ['trash']]);
    post(['trash' => [101 => '1']]);
    $panel->runAjaxActions();

    assertSame([], $panel->pages->trashed);
    assertSame(0, $panel->refetchCount);
});

test('denies restoring when page is not restorable', function () {
    $p = page(101, 1 | Page::statusTrash, ['isRestorable' => false]);
    $panel = panel([$p], ['actions' => ['trash']]);
    post(['trash' => [101 => '']]);
    $panel->runAjaxActions();

    assertSame([], $panel->pages->restored);
    assertSame(0, $panel->refetchCount);
});

test('trash and restore are no-ops when state already matches', function () {
    $trashed = page(101, 1 | Page::statusTrash);
    $active = page(102, 1, ['isRestorable' => true]);
    $panel = panel([$trashed, $active], ['actions' => ['trash']]);
    post(['trash' => [101 => '1', 102 => '']]);
    $panel->runAjaxActions();

    assertSame([], $panel->pages->trashed);
    assertSame([], $panel->pages->restored);
    assertSame(0, $panel->refetchCount);
});

echo "\nCSRF\n";

test('rejects request with invalid token', function () {
    $p = page(101, 1 | Page::statusUnpublished);
    $panel = panel([$p], ['columns' => COLUMNS_STATUS], ['session' => new FakeSession(new FakeCsrf(false))]);
    post(['publish' => [101 => '1']]);

    $thrown = false;
    try {
        $panel->runAjaxActions();
    } catch (WirePermissionException $e) {
        $thrown = true;
    }

    assertTrue($thrown, 'expected WirePermissionException');
    assertSame(true, $p->isUnpublished(), 'page must not change');
    assertSame([], $p->saves);
    assertSame(0, $panel->refetchCount);
});

test('rejects trash when CSRF validation fails', function () {
    $p = page(101);
    $csrf = new FakeCsrf(false);
    $panel = panel([$p], ['actions' => ['trash']], ['session' => new FakeSession($csrf)]);
    post(['trash' => [101 => '1']]);

    $thrown = false;
    try {
        $panel->runAjaxActions();
    } catch (WirePermissionException $e) {
        $thrown = true;
    }

    assertTrue($thrown, 'expected WirePermissionException');
    assertSame(1, $csrf->checks, 'token must be validated');
    assertSame([], $panel->pages->trashed);
});

test('validates CSRF once for an action request', function () {
    $p = page(101, 1 | Page::statusUnpublished);
    $csrf = new FakeCsrf(true);
    $panel = panel([$p], ['columns' => COLUMNS_STATUS], ['session' => new FakeSession($csrf)]);
    post(['publish' => [101 => '1']]);
    $panel->runAjaxActions();

    assertSame(1, $csrf->checks);
});

test('no token check when request contains no actions', function () {
    $csrf = new FakeCsrf(false);
    $panel = panel([page(101)], [], ['session' => new FakeSession($csrf)]);
    post(null);
    $panel->runAjaxActions();

    assertSame(0, $csrf->checks, 'early return before CSRF check');
});

echo "\ndisabled actions\n";

test('ignores trash action when not enabled in panel config', function () {
    $p = page(101);
    $panel = panel([$p], ['actions' => ['view', 'edit']]);
    post(['trash' => [101 => '1']]);
    $panel->runAjaxActions();

    assertSame([], $panel->pages->trashed);
    assertSame(false, $panel->actionEnabled('trash'));
});

test('ignores trash action when all actions are disabled (false)', function () {
    $p = page(101);
    $panel = panel([$p], ['actions' => false]);
    post(['trash' => [101 => '1']]);
    $panel->runAjaxActions();

    assertSame([], $panel->pages->trashed);
    assertSame(false, $panel->actionEnabled('trash'));
});

test('ignores publish action without published__ column', function () {
    $p = page(101, 1 | Page::statusUnpublished);
    $panel = panel([$p], ['columns' => ['title' => 'Title']]);
    post(['publish' => [101 => '1']]);
    $panel->runAjaxActions();

    assertSame(true, $p->isUnpublished());
    assertSame(false, $panel->actionEnabled('publish'));
});

test('ignores show action without visible__ column', function () {
    $p = page(101, 1 | Page::statusHidden);
    $panel = panel([$p], ['columns' => ['title' => 'Title', 'published__' => 'Published']]);
    post(['show' => [101 => '1']]);
    $panel->runAjaxActions();

    assertSame(true, $p->isHidden());
    assertSame(false, $panel->actionEnabled('show'));
});

test('status columns are recognized as keys and as plain values', function () {
    $keyed = panel([], ['columns' => ['published__' => 'Published', 'visible__' => 'Visible']]);
    $listed = panel([], ['columns' => ['title', 'published__', 'visible__']]);

    assertSame(true, $keyed->actionEnabled('publish'));
    assertSame(true, $keyed->actionEnabled('show'));
    assertSame(true, $listed->actionEnabled('publish'));
    assertSame(true, $listed->actionEnabled('show'));
});

test('unknown actions are never enabled', function () {
    $panel = panel([], ['columns' => COLUMNS_STATUS, 'actions' => ['view', 'edit', 'trash']]);

    assertSame(false, $panel->actionEnabled('delete'));
    assertSame(false, $panel->actionEnabled(''));
    assertSame(false, $panel->actionEnabled('0'));
});

test('ignores unknown action in request', function () {
    $p = page(101);
    $panel = panel([$p], ['columns' => COLUMNS_STATUS, 'actions' => ['trash']]);
    post(['delete' => [101 => '1'], 'sort' => [101 => '1'], 0 => [101 => '1']]);
    $panel->runAjaxActions();

    assertSame([], $p->saves);
    assertSame([], $panel->pages->trashed);
    assertSame(0, $panel->refetchCount);
});

echo "\ncollection membership\n";

test('ignores page outside an explicit collection', function () {
    $own = page(101);
    $foreign = page(999, 1 | Page::statusUnpublished);
    $pages = new FakePages([$own, $foreign], [101]);
    $panel = panel([$own], ['columns' => COLUMNS_STATUS], ['pages' => $pages]);
    post(['publish' => [999 => '1']]);
    $panel->runAjaxActions();

    assertSame(true, $foreign->isUnpublished(), 'foreign page must not change');
    assertSame([], $foreign->saves);
    assertSame(0, $panel->refetchCount);
});

test('ignores nonexistent page id', function () {
    $panel = panel([page(101)], ['columns' => COLUMNS_STATUS]);
    post(['publish' => [424242 => '1']]);
    $panel->runAjaxActions();

    assertSame(0, $panel->refetchCount);
});

test('explicit PageArray membership is checked via has()', function () {
    $own = page(101);
    $panel = panel([$own], ['columns' => COLUMNS_STATUS]);

    assertSame(true, $panel->containsPage($own));
    assertSame(false, $panel->containsPage(page(999)));
    assertSame([], $panel->pages->countSelectors, 'no DB query without selectors');
});

test('non-PageArray collection contains nothing', function () {
    $panel = panel([page(101)], ['columns' => COLUMNS_STATUS]);
    $panel->collection = null;

    assertSame(false, $panel->containsPage(page(101)));
});

test('selector collection matches pages on other pagination pages', function () {
    // Page 777 matches the selector but is not on the current pagination page
    $visible = page(101);
    $offPage = page(777, 1 | Page::statusUnpublished);
    $pages = new FakePages([$visible, $offPage], [101, 777]);
    $panel = panel(
        [$visible],
        ['columns' => COLUMNS_STATUS, 'selector' => 'template=post, limit=10, start=20, sort=-created'],
        ['pages' => $pages]
    );

    assertSame(true, $panel->containsPage($offPage));

    post(['publish' => [777 => '1']]);
    $panel->runAjaxActions();

    assertSame(false, $offPage->isUnpublished(), 'off-page item should be publishable');
    assertSame(1, $panel->refetchCount);
});

test('selector collection rejects pages outside the selector', function () {
    $visible = page(101);
    $foreign = page(500, 1 | Page::statusUnpublished);
    $pages = new FakePages([$visible, $foreign], [101, 777]);
    $panel = panel(
        [$visible],
        ['columns' => COLUMNS_STATUS, 'selector' => 'template=post, limit=10'],
        ['pages' => $pages]
    );

    assertSame(false, $panel->containsPage($foreign));

    post(['publish' => [500 => '1']]);
    $panel->runAjaxActions();

    assertSame(true, $foreign->isUnpublished(), 'foreign page must not change');
    assertSame(0, $panel->refetchCount);
});

test('membership query strips limit/start and appends the page id', function () {
    $p = page(101);
    $pages = new FakePages([$p], [101]);
    $panel = panel(
        [$p],
        ['columns' => COLUMNS_STATUS, 'selector' => 'template=post, parent=1024, limit=10, start=20'],
        ['pages' => $pages]
    );
    $panel->containsPage($p);

    assertSame(1, count($pages->countSelectors));
    $selector = $pages->countSelectors[0];
    assertTrue(strpos($selector, 'limit') === false, "limit not stripped: {$selector}");
    assertTrue(strpos($selector, 'start') === false, "start not stripped: {$selector}");
    assertTrue(strpos($selector, 'template=post') !== false, "selector lost constraints: {$selector}");
    assertTrue(strpos($selector, 'parent=1024') !== false, "selector lost constraints: {$selector}");
    assertTrue(strpos($selector, 'id=101') !== false, "id not appended: {$selector}");
});

echo "\nmalformed input\n";

test('ignores non-array actions payload', function () {
    $p = page(101, 1 | Page::statusUnpublished);
    $panel = panel([$p], ['columns' => COLUMNS_STATUS]);
    $_POST = ['actions' => 'publish'];
    $panel->runAjaxActions();

    assertSame(true, $p->isUnpublished());
    assertSame(0, $panel->refetchCount);
});

test('ignores non-array action value', function () {
    $p = page(101, 1 | Page::statusUnpublished);
    $panel = panel([$p], ['columns' => COLUMNS_STATUS]);
    post(['publish' => '101']);
    $panel->runAjaxActions();

    assertSame(true, $p->isUnpublished());
    assertSame([], $p->saves);
});

test('ignores nested array values', function () {
    $p = page(101, 1 | Page::statusUnpublished);
    $panel = panel([$p], ['columns' => COLUMNS_STATUS]);
    post(['publish' => [101 => ['1']]]);
    $panel->runAjaxActions();

    assertSame(true, $p->isUnpublished(), 'nested array value must be skipped');
    assertSame([], $p->saves);
    assertSame(0, $panel->refetchCount);
});

test('ignores non-digit and selector-like page ids', function () {
    $p = page(101, 1 | Page::statusUnpublished);
    $pages = new FakePages([$p], [101]);
    $panel = panel([$p], ['columns' => COLUMNS_STATUS], ['pages' => $pages]);
    post(['publish' => [
        '101, template=home' => '1',
        'id>0'               => '1',
        '101abc'             => '1',
        ' 101'               => '1',
        '-101'               => '1',
    ]]);
    $panel->runAjaxActions();

    assertSame(true, $p->isUnpublished(), 'malformed ids must not resolve to a page');
    assertSame([], $p->saves);
    assertSame(0, $panel->refetchCount);
});

test('ignores empty actions payload', function () {
    $panel = panel([page(101)], ['columns' => COLUMNS_STATUS]);
    post([]);
    $panel->runAjaxActions();

    assertSame(0, $panel->refetchCount);
});

test('ignores request without actions key', function () {
    $panel = panel([page(101)], ['columns' => COLUMNS_STATUS]);
    post(null);
    $panel->runAjaxActions();

    assertSame(0, $panel->refetchCount);
});

echo "\nrequest context\n";

test('does nothing on non-AJAX requests', function () {
    $p = page(101, 1 | Page::statusUnpublished);
    $csrf = new FakeCsrf(true);
    $panel = panel(
        [$p],
        ['columns' => COLUMNS_STATUS],
        ['config' => new FakeConfig(false), 'session' => new FakeSession($csrf)]
    );
    post(['publish' => [101 => '1']]);
    $panel->runAjaxActions();

    assertSame(true, $p->isUnpublished());
    assertSame(0, $csrf->checks);
    assertSame(0, $panel->refetchCount);
});

test('reads actions from $_POST, not from stripped WireInput', function () {
    // ProcessWire's WireInput strips nested arrays by default (wireInputArrayDepth=1),
    // so `$this->input->post('actions')` would be an empty array here.
    $p = page(101, 1 | Page::statusUnpublished);
    $panel = panel([$p], ['columns' => COLUMNS_STATUS]);
    post(['publish' => [101 => '1']]);

    assertSame([], $panel->input->post('actions'), 'input stub must strip nested arrays');

    $panel->runAjaxActions();

    assertSame(false, $p->isUnpublished(), 'actions must be read from raw $_POST');
    assertSame(1, $panel->refetchCount);
});

test('refetches only once for a batch of changes', function () {
    $a = page(101, 1 | Page::statusUnpublished);
    $b = page(102, 1 | Page::statusHidden);
    $panel = panel([$a, $b], ['columns' => COLUMNS_STATUS]);
    post(['publish' => [101 => '1'], 'show' => [102 => '1']]);
    $panel->runAjaxActions();

    assertSame(false, $a->isUnpublished());
    assertSame(false, $b->isHidden());
    assertSame(1, $panel->refetchCount);
});

echo "\nrendered state\n";

test('status toggles are disabled without permission', function () {
    $panel = panel([], ['columns' => COLUMNS_STATUS]);
    $noPublish = page(101, 1, ['isPublishable' => false]);
    $noEdit = page(102, 1, ['isEditable' => false]);

    assertTrue(strpos($panel->statusToggle($noPublish, 'published'), 'disabled') !== false);
    assertTrue(strpos($panel->statusToggle($noEdit, 'visible'), 'disabled') !== false);
    assertTrue(strpos($panel->statusToggle(page(103), 'published'), 'disabled') === false);
    assertTrue(strpos($panel->statusToggle(page(103), 'visible'), 'disabled') === false);
});

test('trash link is disabled for non-trashable pages', function () {
    $panel = panel([], ['actions' => ['trash']]);
    $trashable = $panel->pageActions(page(101));
    $locked = $panel->pageActions(page(102, 1, ['isTrashable' => false]));

    assertSame(false, $trashable['trash']['disabled']);
    assertSame(true, $locked['trash']['disabled']);
});

$total = $tests['pass'] + $tests['fail'];
echo "\n";
echo str_repeat('-', 50)."\n";
if ($tests['fail']) {
    echo "FAILED: {$tests['fail']} of {$total} tests failed\n";
    foreach ($tests['failures'] as $failure) {
        echo "  - {$failure}\n";
    }
    exit(1);
}
echo "PASSED: all {$total} tests passed\n";
exit(0);
