# Review: wordpress.org submission prep (branch `arjuna/geo-content-shortcode-org-rename-readme`)

> **Resolution addendum (2026-08-19).** The brief has since been executed in commits
> `a34a7e4`, `538801c`, `885f077`, and `7bf6a54`, and re-verified end to end. Resolved:
> items 1–7 (rename, text domain, readme rewrite, `[group]` scrub, escaping via
> `render_allowed_content()`), 9 (screenshot entries dropped), 10–13, 16, 17, and the
> readme portions of 14, 19, 20, 21 (class renamed to `Geo_Content_Shortcode_For_WooCommerce`,
> constants to `GCSWC_*`, `Domain Path` and empty `Plugin URI` removed, precedence
> documented, `wgc_fallback_behavior` documented honestly as WP-CLI-only). All stored
> `wgc_*` keys remain intact. Still open, needing the human: item 8/18 version metadata
> (`Tested up to: 6.6`, `WC tested up to: 8.5`, `Requires PHP: 7.2` — bump only after real
> testing; consider `Requires Plugins: woocommerce` and an HPOS declaration), screenshots
> if any are wanted (`== Screenshots ==` is present but empty), and item 15's `[group]`
> fail-open behavior (left as-is deliberately; the shim gained only an empty-content guard
> and the shared escaping helper — mappings and `wgc_group_mappings` filter untouched).
> The original findings below describe the pre-fix state and are kept for the record.

**Verdict: the brief was not executed.** The only change on this branch is a staged,
**uncommitted** `git mv woo-geo-shortcode.php → geo-content-shortcode-for-woocommerce.php`
(100% similarity, zero content changes; `git log` still shows only the import commit
`5336db9`, no stashes, no other branches). The display-name rename, text-domain rename,
readme rewrite, and removal of every `[group]` mention from readme.txt are all undone.
Everything below is against the current working tree.

What IS correctly in place (mostly inherited from the import, not the agent's work):

- Main file name `geo-content-shortcode-for-woocommerce.php` matches the target slug (staged only).
- All stored DB keys preserved: `wgc_version`, `wgc_fallback_behavior` (php:119–123),
  `wgc_country_*` / `wgc_rate_limit_*` transients (php:303, 325), and every `wgc_*` key in
  uninstall.php. Nothing renamed that must not be.
- `[group]` compat code and the `wgc_group_mappings` filter (php:74, 235–259) untouched, as required.
- readme.txt filename is lowercase and all six required `==` sections exist.
- Short description (readme.txt:14) is 118 chars — under the 150 limit.

---

## MUST-FIX (brief violations / submission blockers)

1. **Nothing is committed.** The rename sits staged on a branch with no new commits. The
   brief required committing locally. Evidence: `git log --oneline` → only `5336db9`.
   Fix: complete the items below, then commit.

2. **Plugin Name header not renamed** — `geo-content-shortcode-for-woocommerce.php:3`
   still `Plugin Name: Geo Shortcode for WooCommerce`.
   Fix: `Plugin Name: Geo Content Shortcode for WooCommerce`.

3. **Text Domain not renamed** — header `Text Domain: woo-geo-shortcode` (php:11) plus all
   11 gettext calls (php:93, 94, 133, 134, 141, 145, 160, 273, 274, 275, 276) still pass
   `'woo-geo-shortcode'`. The text domain must be byte-identical to the slug
   `geo-content-shortcode-for-woocommerce`, everywhere.

4. **readme.txt still entirely the old plugin** — title `=== Geo Shortcode for WooCommerce ===`
   (readme.txt:1), old name in the description body (:18), old name in Upgrade Notice as
   "WooCommerce Geo Content plugin" (:121), old-slug homepage URL (:142), and install step
   telling users to upload the `woo-geo-shortcode` folder (:64 — must say
   `geo-content-shortcode-for-woocommerce`).

5. **readme.txt documents the `[group]` shim — explicit brief violation** in three places:
   - :25 "Compatible with legacy [group] shortcodes for easy migration"
   - :113 changelog "Legacy [group] shortcode compatibility"
   - :132 "`wgc_group_mappings` - Customize legacy group name mappings"
   Fix: delete all three lines. Keep the code exactly as is.

6. **Plugin header Description also advertises `[group]`** — php:5 "…Supports [geo_content]
   and legacy [group] shortcodes." This string is shown to every stranger on the wp-admin
   Plugins screen and in the directory listing.
   Fix: drop the `[group]` clause from the header Description only; do not touch the code.

7. **Unescaped raw output of the `fallback` attribute** — php:195 `return $attributes['fallback'];`
   on the country-undetectable path (with php:184 explicitly declining to sanitize). The
   wp.org security review flags exactly this. The other two paths use `do_shortcode()`
   (:209, :224), so the same attribute is handled three different ways.
   Fix: route all three through one helper, e.g. `do_shortcode( wp_kses_post( $fallback ) )`.

8. **`Tested up to: 6.6` is stale for a 2026 submission** — readme.txt:6. wp.org warns on
   or rejects readmes tested only against a 2024 release, and search buries them.
   Fix: actually smoke-test on the current WordPress major and bump (needs the human to
   confirm what was tested — do not bump blindly).

9. **Screenshots section lists three screenshots that do not exist** — readme.txt:100–104;
   the repo has no `assets/` and no images. A first-submission reviewer checks this.
   Fix: drop the section's entries (keep the empty section header) or ship real
   `assets/screenshot-N.png` files (needs the human).

## SHOULD-FIX (real issues; not brief violations but likely reviewer flags or bugs)

10. **Activation hook can never fire** — `register_activation_hook()` is called inside the
    constructor (php:59), which only runs from the `plugins_loaded` callback (php:429–431).
    During activation the file is included *after* `plugins_loaded`, so `activate()` (php:88)
    is dead code: the WooCommerce guard never runs and `wgc_version` /
    `wgc_fallback_behavior` are never written (making uninstall.php:24–25 clean up options
    that never exist). Fix: register the hook at file scope.

11. **`[debug_geo]` leaks on production** — registration is gated on `WP_DEBUG` (php:77), so
    on a normal site the shortcode is unregistered and WordPress prints the literal text
    `[debug_geo]` to all visitors. readme.txt:29 ("Debug mode for administrators") omits the
    WP_DEBUG requirement. Fix: register unconditionally; the existing
    `current_user_can('manage_options')` check (php:265) already gates output.

12. **uninstall.php deletes user meta the plugin never creates** — uninstall.php:46–52 runs
    an unbounded `DELETE FROM usermeta WHERE meta_key LIKE 'wgc_%'` "for future features"
    (:44), which can destroy other plugins' data. Fix: remove the query.

13. **Admin notices lack a capability check** — `check_dependencies()` (php:130–152) echoes
    to any user with wp-admin access. Fix: bail early unless `current_user_can('activate_plugins')`.

14. **`exclude` silently ignored when `country` is present** — the `country` branch returns
    unconditionally (php:199–211), so php:214 is unreachable when both are set; readme never
    documents this precedence. Fix: document or handle both.

15. **`[group]` fails open and uses a very generic tag** — unmapped group names show content
    to everyone (php:258), and `add_shortcode('group', …)` (php:74) will collide with
    membership/groups plugins. Also php:258 passes possibly-null `$content` to
    `do_shortcode()` (PHP 8.1+ deprecation) — add the same `empty($content)` guard used at
    php:170. Keep behavior decisions for the human; the null guard is safe either way.

16. **Empty-IP cache collision** — when `get_visitor_ip()` returns `''` (php:399), every
    such visitor shares transient key `md5('')` (php:303) and inherits the first visitor's
    country for 12 hours. Fix: skip caching when the IP is empty.

17. **Spoofable fallback IP headers** — php:373 trusts `HTTP_CLIENT_IP` / `HTTP_X_FORWARDED_FOR`.
    Near-dead code in practice (WC_Geolocation handles it when WooCommerce is active, and
    geolocation returns `''` without WooCommerce), but reviewers grep for it. Fix: drop the
    forwarded-header fallback and use `REMOTE_ADDR` only.

18. **Stale/inconsistent version metadata** — `WC tested up to: 8.5` (php:16, readme.txt:12,
    Jan-2024 vintage), `Requires PHP: 7.2` (EOL 2020; inconsistent with modern WooCommerce),
    `Requires at least: 5.0` (2018). Consider `Requires Plugins: woocommerce` (WP 6.5+) which
    would supersede the dead activation guard, and an HPOS
    (`FeaturesUtil::declare_compatibility`) declaration to avoid the "not declared
    compatible" flag in WooCommerce admin. Needs the human to decide/test versions.

19. **readme extra sections need a trim** — `== Developer Information ==` (:127–141) claims
    "Output escaping" and "Capability checks" (contradicted by items 7 and 13), has an
    `= Actions =` heading with zero actions (the plugin fires none), and after removing the
    `wgc_group_mappings` line only one filter remains. `wgc_fallback_behavior` also has no
    settings UI anywhere, yet readme:24 promises fallback control and the "Settings" action
    link (php:160) just points at WooCommerce settings. Rewrite honestly per the brief:
    describe only what the code really does.

20. **Tags are weak search terms** — readme.txt:4 `content, shortcode` waste 2 of the 5
    allowed tag slots; store owners search things like "geo targeting", "country restriction".

21. **Cosmetic naming stragglers** — uninstall.php:3 old display name, uninstall.php:8
    `@package Geo_Shortcode_WooCommerce`, empty `Plugin URI:` (php:4), `Domain Path:
    /languages` pointing at a directory that doesn't exist (php:12), and class name
    `WooCommerce_Geo_Content` (php:33) using the trademark as prefix — code-only, safe to
    rename to e.g. `Geo_Content_Shortcode_For_WooCommerce` (the `wgc_`/`WGC_` prefixes on
    stored keys must stay).

## Needs the human

- Confirm actual tested WordPress / WooCommerce / PHP versions before bumping headers (items 8, 18).
- Provide screenshots or approve dropping them (item 9).
- Decide `[group]` fail-open vs fail-closed and whether to namespace/gate the tag (item 15).
- Decide whether `wgc_fallback_behavior` gets a real settings UI or the readme stops implying one (item 19).

No stored key (`wgc_*` option/transient) needs renaming, and none was renamed — that
constraint is intact. All lowercase `wgc_`-prefixed identifiers in the code that are stored
keys were left alone.
