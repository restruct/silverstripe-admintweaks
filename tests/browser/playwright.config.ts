import { defineConfig, devices } from '@playwright/test';

// Browser tests for admintweaks' CMS-side tweaks (admin JS/CSS, ModelAdmin opt-ins, CopyTextField,
// permission badges). They replace the manual "rung 5" browser check in the module-update SOP. Run them through the shared runner, which builds the scratch hosts and
// starts php -S for each Silverstripe major:
//
//   ~/Sites/0_ss-mods-maintenance/tools/browser/run.sh silverstripe-admintweaks
//
// The runner passes the hosts as BROWSER_TARGET_URLS="ss5=http://127.0.0.1:8861,ss6=...".
// CI does the same with one target per job (.github/workflows/browser-tests.yml, once synced).
// Every target becomes one Playwright project, plus a "<target>-login" setup project that logs in
// through the real login form once and saves the session for that target's specs.

const raw = process.env.BROWSER_TARGET_URLS ?? '';
const targets = raw
    .split(',')
    .map((pair) => pair.trim())
    .filter(Boolean)
    .map((pair) => {
        const [name, url] = pair.split('=');
        return { name, url };
    });

if (targets.length === 0) {
    throw new Error(
        'BROWSER_TARGET_URLS is empty. Run through tools/browser/run.sh, or set it by hand, e.g. ' +
            'BROWSER_TARGET_URLS="ss6=http://127.0.0.1:8862" npx playwright test',
    );
}

/** testMatch/testIgnore for a target: a variant's own specs only, or everything but variant specs. */
function variantSpecs(target: string) {
    const variant = target.match(/^ss\d+-([a-z0-9]+)$/)?.[1];
    // "name.<variant>.spec.ts": a second dot-separated part before .spec.ts marks a variant spec
    const anyVariantSpec = /\.[a-z0-9]+\.spec\.ts$/;
    return variant
        ? { testMatch: new RegExp(`\\.${variant}\\.spec\\.ts$`) }
        : { testMatch: /.*\.spec\.ts/, testIgnore: anyVariantSpec };
}

export default defineConfig({
    testDir: './specs',
    outputDir: './test-results',
    // No retries: a check that only passes on the second try is a flake, and it must show up red.
    retries: 0,
    // ONE worker, on purpose. All specs of a target share one admin session (the saved login), and
    // Silverstripe 6.1+ stores sessions with a NON-locking handler (framework FileSessionHandler:
    // "doesn't lock the session file"), so two specs in parallel can overwrite each other's session
    // writes (measured on copybutton 2026-10-02). Serial costs a few seconds.
    workers: 1,
    timeout: 30_000,
    expect: { timeout: 7_500 },
    // On GitHub Actions (CI=true) the 'github' reporter also annotates a failing spec on the run
    // summary; locally the output is unchanged. (Same as quickaddnew's and copybutton's, for the shared workflow.)
    reporter: [
        ['list'],
        ...(process.env.CI ? [['github'] as ['github']] : []),
        ['html', { open: 'never', outputFolder: 'playwright-report' }],
    ],
    use: {
        ...devices['Desktop Chrome'],
        // Failure evidence: a screenshot and a trace (open with `npx playwright show-trace`).
        screenshot: 'only-on-failure',
        trace: 'retain-on-failure',
    },
    projects: targets.flatMap((t) => [
        {
            name: `${t.name}-login`,
            testMatch: /login\.setup\.ts/,
            use: { baseURL: t.url },
        },
        {
            name: t.name,
            // A variant target "ss<n>-<variant>" (targets.sh; e.g. ss6-xd, a host with another
            // grouped-cms-menu module) runs only the specs written for it, "*.<variant>.spec.ts";
            // a plain "ss<n>" target runs every spec except those.
            // testMatch: /.*\.spec\.ts/,
            ...variantSpecs(t.name),
            dependencies: [`${t.name}-login`],
            use: { baseURL: t.url, storageState: `.auth/${t.name}.json` },
        },
    ]),
});
