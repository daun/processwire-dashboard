# Regression tests

Run from the repository root:

```sh
php tests/collection-actions.php
node --test tests/dashboard-csrf.test.cjs
```

The PHP suite exercises the collection panel's production action handler with ProcessWire test doubles. The JavaScript suite executes both the source and shipped bundle with a small jQuery test double, including a `body.Dashboard` preceding the token-bearing wrapper.

These tests do not replace integration testing in a running ProcessWire site. Before release, check with both a dashboard-view-only user and an editor:

- Permitted publish/unpublish, show/hide, and trash actions work.
- Forged requests cannot change pages without permission, outside the collection, or through disabled actions.
- Missing/invalid CSRF tokens cannot mutate pages.
- Actions work after navigating to another collection pagination page; read-only reloads still work.
- Restore is allowed only for a restorable page matching the configured collection. The membership check must not be bypassed just because the page is trashed.
