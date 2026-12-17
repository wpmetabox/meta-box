# E2E tests

End-to-end tests drive a real browser through WordPress admin with [Playwright](https://playwright.dev) to catch JavaScript bugs that PHPUnit can't see (blank Builder screen, clone buttons that do nothing...).

This folder holds the shared setup. Meta Box and each extension keep their own specs in their `tests/e2e/` folder:

```
meta-box/tests/e2e/
├── playwright.config.js   # Config used for every plugin
├── global-setup.js        # Logs in via wp-cli cookies, installs the mu-plugin, cleans old data
├── global-teardown.js     # Cleans data, removes the mu-plugin
├── fixtures.js            # `test`, `expect` and helpers to import in specs
├── mu-plugin.php          # Registers the `mb_e2e` post type, loads each active plugin's tests/e2e/fixtures.php
├── fixtures.php           # Meta Box's own test field groups
├── basic.spec.js          # Meta Box's own specs (classic editor)
├── block-editor.spec.js   # Meta Box's own specs (block editor)
├── validation.spec.js     # Meta Box's own specs (validation)
└── cleanup.spec.js        # Checks the cleanup keeps real posts
```

## Requirements

- A local WordPress with Meta Box and the plugins under test active. All plugins sit side by side in `wp-content/plugins`.
- `wp` (wp-cli) on the `PATH`.
- Once, in `meta-box`: `pnpm install` and `pnpm exec playwright install chromium`. pnpm 9 can't read this repo's `pnpm-workspace.yaml` ("packages field missing or empty"): use pnpm 11, e.g. `npx pnpm@11 install`.

## Run

From `meta-box`:

```bash
pnpm e2e
```

From an extension folder (e.g. `meta-box-group`):

```bash
../meta-box/node_modules/.bin/playwright test -c ../meta-box/tests/e2e/playwright.config.js
```

Add `--headed` to watch the browser, `--ui` to step through, or a file name to run one spec. The HTML report is in `meta-box/tests/e2e/.output/report` (`playwright show-report meta-box/tests/e2e/.output/report`).

Environment variables (all optional):

| Variable | Default |
|---|---|
| `WP_BASE_URL` | `wp option get siteurl` |
| `WP_PATH` | The WordPress root 5 levels above this folder |
| `E2E_USER` | The first administrator |
| `E2E_DIR` | `tests/e2e` in the current folder (where the specs are) |

## Writing specs

- Put `*.spec.js` in the plugin's `tests/e2e/` and import from Meta Box: `require( '../../../meta-box/tests/e2e/fixtures' )`.
- Register test field groups in the plugin's `tests/e2e/fixtures.php` with the `rwmb_meta_boxes` filter, for the `mb_e2e` post type. Use IDs starting with `e2e_` and unique across plugins. The file loads only during a test run. Fields that can block saving (e.g. required fields) go in a post type of their own, so they don't break other tests (see `mb_e2e_validation` in Meta Box's `fixtures.php`).
- Posts of the `mb_e2e` post type and every post created from the test browser (including auto-drafts and imports) are deleted before and after each run. The browser sends an `mb_e2e` cookie and the mu-plugin marks the posts it creates with the `_mb_e2e` meta. Posts created another way need that meta to be cleaned up: use `createPost()`.
- Every test fails on JavaScript errors in its pages.
- Don't run two test runs at the same time on the same site: each run's cleanup deletes the other's posts.
- A run killed before its teardown (kill -9) leaves the mu-plugin on until the next run. To turn it off by hand, delete `wp-content/mu-plugins/mb-e2e.php`.
- Block editor: the `editor` fixture is WordPress's `Editor` from `@wordpress/e2e-test-utils-playwright` (`editor.insertBlock()`, `editor.canvas`, `editor.publishPost()`...). `newBlockPost( page, editor, postType )` opens the block editor without the welcome guide and with the meta box pane open. `editor.canvas` is the editor iframe, which WordPress uses on screens with meta boxes only in recent versions: run block editor specs on the latest WordPress (the CI default).
- Helpers: `newPost( page, postType )`, `publish( page )`, `newBlockPost( page, editor, postType )`, `createPost( postType, title )`, `getMeta( postId, key )` (throws if the meta doesn't exist), `wp( ...args )`, `wpEval( php )`, `wpJson( phpExpression )`.

## CI

`.github/workflows/e2e.yml` is a reusable workflow. In an extension's `.github/workflows/ci.yml`:

```yaml
  e2e:
    uses: wpmetabox/meta-box/.github/workflows/e2e.yml@master
    with:
      requires: mb-relationships # WordPress.org plugins it needs, if any
      build: true                # if built JS/CSS isn't committed
      composer: true             # if vendor/ isn't committed
    secrets: inherit             # SSH_KEY / COMPOSER_TOKEN for private composer packages
```

`secrets: inherit` works only inside the wpmetabox org. Repos in other orgs (e.g. elightup) pass the secrets they need:

```yaml
    secrets:
      SSH_KEY: ${{ secrets.SSH_KEY }}
      SSH_KNOWN_HOSTS: ${{ secrets.SSH_KNOWN_HOSTS }}
```

It installs WordPress, Meta Box from `master`, the plugin, then runs the plugin's specs. On failure, the report, `debug.log` and the server log are uploaded as the `e2e-report` artifact.
