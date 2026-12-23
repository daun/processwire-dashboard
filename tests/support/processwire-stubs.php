<?php

namespace ProcessWire;

if (!function_exists('ProcessWire\\__')) {
    function __($text, $context = null, $textdomain = null)
    {
        return $text;
    }
}

if (!function_exists('ProcessWire\\_n')) {
    function _n($textSingular, $textPlural, $count, $context = null)
    {
        return $count === 1 ? $textSingular : $textPlural;
    }
}

interface Module
{
}

class WireException extends \Exception
{
}

class WirePermissionException extends WireException
{
}

#[\AllowDynamicProperties]
class Wire
{
    public function __get($name)
    {
        return null;
    }

    public function wire($name = '', $value = null, $lock = false)
    {
        if (is_object($name)) {
            return $name;
        }
        if ($name === '') {
            return $this;
        }

        return $this->{$name} ?? null;
    }

    public function _($text)
    {
        return $text;
    }

    public function _n($singular, $plural, $count)
    {
        return $count === 1 ? $singular : $plural;
    }

    public function __toString()
    {
        return static::class;
    }
}

class Field extends Wire
{
}

class Page extends Wire
{
    const statusHidden = 1024;
    const statusUnpublished = 2048;
    const statusTrash = 8192;

    public $id = 0;
    public $status = 1;

    public $isPublishable = true;
    public $isEditable = true;
    public $isTrashable = true;
    public $isRestorable = false;

    public $saves = [];

    public function __construct($id = 0, $status = 1)
    {
        $this->id = (int) $id;
        $this->status = $status;
    }

    public function hasStatus($flag)
    {
        return (bool) ($this->status & $flag);
    }

    public function addStatus($flag)
    {
        $this->status |= $flag;

        return $this;
    }

    public function removeStatus($flag)
    {
        $this->status &= ~$flag;

        return $this;
    }

    public function isUnpublished()
    {
        return $this->hasStatus(self::statusUnpublished);
    }

    public function isHidden()
    {
        return $this->hasStatus(self::statusHidden);
    }

    public function isTrash()
    {
        return $this->hasStatus(self::statusTrash);
    }

    public function publishable()
    {
        return $this->isPublishable;
    }

    public function editable()
    {
        return $this->isEditable;
    }

    public function trashable()
    {
        return $this->isTrashable && !$this->isTrash();
    }

    public function restorable()
    {
        return $this->isRestorable && $this->isTrash();
    }

    public function save($field = null)
    {
        $this->saves[] = $field;

        return true;
    }

    public function __toString()
    {
        return (string) $this->id;
    }
}

class PageArray extends Wire implements \IteratorAggregate, \Countable
{
    protected $items = [];
    protected $selectorString = '';

    public function __construct(array $items = [], $selectorString = '')
    {
        $this->items = $items;
        $this->selectorString = $selectorString;
    }

    public function add(Page $page)
    {
        $this->items[] = $page;

        return $this;
    }

    public function has($page)
    {
        $id = $page instanceof Page ? $page->id : (int) $page;
        foreach ($this->items as $item) {
            if ($item->id === $id) {
                return true;
            }
        }

        return false;
    }

    public function getArray()
    {
        return $this->items;
    }

    public function getIterator(): \Traversable
    {
        return new \ArrayIterator($this->items);
    }

    public function count(): int
    {
        return count($this->items);
    }

    public function getTotal()
    {
        return count($this->items);
    }

    public function getSelectors($returnString = false)
    {
        if ($returnString) {
            return $this->selectorString;
        }

        return $this->selectorString ? new Selectors($this->selectorString) : null;
    }

    public function hasPagination()
    {
        return (bool) $this->selectorString;
    }
}

class Selector
{
    protected $field;
    protected $operator;
    protected $value;

    public function __construct($field, $operator, $value)
    {
        $this->field = $field;
        $this->operator = $operator;
        $this->value = $value;
    }

    public function field()
    {
        return $this->field;
    }

    public function operator()
    {
        return $this->operator;
    }

    public function value()
    {
        return $this->value;
    }

    public function __toString()
    {
        return "{$this->field}{$this->operator}{$this->value}";
    }
}

class SelectorEqual extends Selector
{
    public function __construct($field, $value)
    {
        parent::__construct($field, '=', $value);
    }
}

class Selectors extends Wire implements \IteratorAggregate, \Countable
{
    protected $selectors = [];

    public function __construct($selectorString = null)
    {
        if ($selectorString !== null) {
            $this->init($selectorString);
        }
    }

    public function init($selectorString)
    {
        foreach (explode(',', (string) $selectorString) as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            if (preg_match('/^([^<>!%*=]+)(!=|<=|>=|%=|\*=|=|<|>)(.*)$/', $part, $matches)) {
                $this->selectors[] = new Selector(trim($matches[1]), $matches[2], trim($matches[3]));
            }
        }
    }

    public function add(Selector $selector)
    {
        $this->selectors[] = $selector;

        return $this;
    }

    public function remove(Selector $selector)
    {
        foreach ($this->selectors as $key => $item) {
            if ($item === $selector) {
                unset($this->selectors[$key]);
            }
        }
        $this->selectors = array_values($this->selectors);

        return $this;
    }

    public function getIterator(): \Traversable
    {
        // Copy, so removal during iteration is safe (as in ProcessWire's WireArray)
        return new \ArrayIterator(array_values($this->selectors));
    }

    public function count(): int
    {
        return count($this->selectors);
    }

    public function __toString()
    {
        return implode(', ', array_map('strval', $this->selectors));
    }
}
