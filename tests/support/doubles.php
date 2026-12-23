<?php

namespace Daun\Dashboard\Tests;

use Daun\Dashboard\DashboardPanelCollection;
use ProcessWire\Page;
use ProcessWire\PageArray;

class FakeConfig
{
    public $ajax = true;
    public $urls;
    public $paths;

    public function __construct($ajax = true)
    {
        $this->ajax = $ajax;
        $this->urls = (object) ['admin' => '/admin/'];
        $this->paths = (object) ['admin' => '/admin/'];
    }
}

class FakeCsrf
{
    public $valid = true;
    public $checks = 0;

    public function __construct($valid = true)
    {
        $this->valid = $valid;
    }

    public function hasValidToken($name = '')
    {
        ++$this->checks;

        return $this->valid;
    }
}

class FakeSession
{
    public $CSRF;

    public function __construct(FakeCsrf $csrf)
    {
        $this->CSRF = $csrf;
    }
}

// Default WireInput filtering removes nested arrays.
class FakeInput
{
    public function post($key = null)
    {
        $value = $_POST[$key] ?? null;
        if (is_array($value)) {
            return array_filter($value, function ($item) {
                return !is_array($item);
            });
        }

        return $value;
    }

    public function setPageNum($num)
    {
    }
}

class FakePages
{
    public $pages = [];
    public $matchIds = [];
    public $countSelectors = [];
    public $trashed = [];
    public $restored = [];

    public function __construct(array $pages = [], array $matchIds = [])
    {
        foreach ($pages as $page) {
            $this->pages[$page->id] = $page;
        }
        $this->matchIds = $matchIds;
    }

    public function get($id)
    {
        return $this->pages[(int) $id] ?? new Page(0);
    }

    public function find($selectors, $options = [])
    {
        return new PageArray(array_values($this->pages), (string) $selectors);
    }

    // Membership is supplied by the test; this does not emulate database selector evaluation.
    public function count($selectors)
    {
        $string = (string) $selectors;
        $this->countSelectors[] = $string;

        if (!preg_match('/(?:^|[\s,])id=(\d+)(?:$|,)/', $string, $matches)) {
            return 0;
        }

        return in_array((int) $matches[1], $this->matchIds, true) ? 1 : 0;
    }

    public function trash(Page $page)
    {
        $this->trashed[] = $page->id;
        $page->addStatus(Page::statusTrash);

        return true;
    }

    public function restore(Page $page)
    {
        $this->restored[] = $page->id;
        $page->removeStatus(Page::statusTrash);

        return true;
    }
}

class FakeSanitizer
{
    public function option($value, array $allowed)
    {
        return in_array($value, $allowed, true) ? $value : null;
    }

    public function snakeCase($value)
    {
        return strtolower((string) $value);
    }
}

class TestPanel extends DashboardPanelCollection
{
    public $refetchCount = 0;

    public function __construct(array $api = [], array $options = [])
    {
        // Intentionally no parent::__construct()
        $this->config = $api['config'] ?? new FakeConfig();
        $this->pages = $api['pages'] ?? new FakePages();
        $this->session = $api['session'] ?? new FakeSession(new FakeCsrf());
        $this->input = $api['input'] ?? new FakeInput();
        $this->sanitizer = $api['sanitizer'] ?? new FakeSanitizer();

        $this->collection = $options['collection'] ?? new PageArray();
        $this->columns = $options['columns'] ?? ['title' => 'Title'];
        $this->actions = $options['actions'] ?? ['view', 'edit'];
        $this->confirmTrash = $options['confirmTrash'] ?? false;
        $this->confirmTrashMessage = $options['confirmTrashMessage'] ?? 'Are you sure?';
        $this->editMode = 'blank';
        $this->viewMode = 'blank';
    }

    protected function refetchCollection()
    {
        ++$this->refetchCount;
    }

    // Public proxies to the protected production methods

    public function runAjaxActions()
    {
        return $this->executeAjaxActions();
    }

    public function actionEnabled($action)
    {
        return $this->isActionEnabled($action);
    }

    public function containsPage(Page $page)
    {
        return $this->collectionContains($page);
    }

    public function statusToggle(Page $page, $status = 'published')
    {
        return $this->renderStatusToggle($page, $status);
    }

    public function pageActions(Page $page)
    {
        return $this->getPageActions($page);
    }
}
