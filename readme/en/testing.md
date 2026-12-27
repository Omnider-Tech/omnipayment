English | [Türkçe](../tr/testing.md)

# Testing and Code Quality

Default tests use mocked HTTP. They do not send requests to live bank, PSP, or meal-card APIs.

## Commands

Verified from the current `composer.json` and Composer built-ins:

```bash
composer install
composer validate
composer test
composer analyse
composer audit
```

`composer.json` defines the `test` and `analyse` scripts. `validate` and `audit` are Composer commands.

## PHPUnit

- Config: `phpunit.xml.dist`
- Bootstrap: `tests/bootstrap.php`
- Suite directory: `tests/`
- HTTP is mocked with Guzzle `MockHandler`

Do not treat a passing mock suite as sandbox or production verification.

## Code coverage and Codecov

PHPUnit coverage includes `src/` only. `tests/`, `vendor/`, and `example/` are outside the coverage source.

Local report, when PCOV or Xdebug is available:

```bash
vendor/bin/phpunit --coverage-text --coverage-clover coverage/clover.xml
```

GitHub Actions has a separate Coverage job on PHP 8.2 with PCOV. It writes `coverage/clover.xml` and uploads that file to Codecov with OIDC.

Codecov project and patch statuses are informational. CI does not fail on a coverage threshold.

PHPUnit line coverage counts executable statements. Codecov processes the same Clover report with its own line rules, so the Codecov percentage and line totals can differ from the PHPUnit summary. Use each tool’s own totals; do not treat the two percentages as the same metric.

Dashboard: [https://app.codecov.io/gh/Omnider-Tech/omnipayment](https://app.codecov.io/gh/Omnider-Tech/omnipayment)

## Mock HTTP

Gateway tests inject a Guzzle client backed by `MockHandler`. Assertions cover request fields, hashes, and mapped response DTOs.

## Regression, security, and gateway tests

The suite includes:

- Gateway tests for implemented providers
- Shared family tests such as `NestPayBanksTest`, `PayFlexBanksTest`, and `PayForBanksTest`
- Hash tests
- Currency tests
- Amount validation tests in `tests/Payment/AmountValidationTest.php`
- Security tests in `tests/Security/`
- HTTP transport tests in `tests/Http/`
- `PaymentClient` registry and capability tests

Test counts change as the suite evolves and are not listed here.

## PHPStan Level 8

`phpstan.neon` sets level 8 for `src/` and `phpVersion` 80200.

```bash
composer analyse
```

## Composer Audit

```bash
composer audit
```

GitHub Actions runs this after `composer install`.

## GitHub Actions

Workflow: `.github/workflows/ci.yml`

- Trigger: push and pull request
- PHP matrix: 8.2, 8.3, 8.4, 8.5
- Guzzle matrix: `^7.19.1` and `^8.8.1`
- Dependency-version matrix: lowest and highest
- 16 PHPUnit combinations
- Steps: Composer validate, install, installed Guzzle/PSR-7/Promises version check, audit, PHPUnit
- Separate PHPStan jobs on PHP 8.2 for Guzzle 7 and Guzzle 8
- Separate Coverage job on PHP 8.2 with PCOV that uploads Clover XML to Codecov

The SDK supports Guzzle 7 and Guzzle 8. The minimum versions are 7.19.1 and 8.8.1 because earlier releases are affected by [GHSA-jxpx-53gf-mvvw](https://github.com/guzzle/guzzle/security/advisories/GHSA-jxpx-53gf-mvvw).

## Gitleaks

Workflow: `.github/workflows/gitleaks.yml`

- **Gitleaks Current**: push, pull request, and workflow dispatch. Scans the working tree and new commits. Handles a first push and a new branch. Fails when a new secret is found.
- **Gitleaks History**: weekly schedule and workflow dispatch. Scans all reachable Git history, reports historical findings, and fails when a secret is found.
- Installs pinned Gitleaks CLI `8.30.1` and verifies the archive SHA-256
- Uses default rules and OmniPayment credential rules from `.gitleaks.toml`
- Uses fingerprint-only exceptions in `.gitleaksignore`
- Keeps verified dummy test credentials behind rule-specific AND allowlists for the listed test files and exact values
- Redacts secret values at 100% and fails when leaks are found
- Does not use Gitleaks Action, a license key, a GitHub Secret, `continue-on-error`, or `--exit-code 0`

Prefer clearly synthetic credential values in new tests. Do not put live merchant secrets in fixtures. Gitleaks is active, but historical findings are not fully resolved. Gitleaks does not guarantee that every real secret will be found.

GitHub Actions verification: **Gitleaks Current** succeeded. **Gitleaks History** still fails on the three open historical findings.

Local scan, after installing the same CLI version:

```bash
gitleaks dir --config .gitleaks.toml --redact=100 --no-banner .
gitleaks git --config .gitleaks.toml --redact=100 --no-banner --log-opts="<base>..<head>" .
gitleaks git --config .gitleaks.toml --redact=100 --no-banner --log-opts="--all" .
```

If `vendor/` is present, exclude that untracked tree from the directory scan only.

## OpenSSF Scorecard

Workflow: `.github/workflows/scorecard.yml`

- Official `ossf/scorecard-action` pinned to a full commit SHA
- Default-branch push, weekly schedule, and `branch_protection_rule`
- No `workflow_dispatch`; Scorecard Action treats that trigger as experimental
- Workflow permissions `{}`; job permissions `security-events: write` and `id-token: write`
- SARIF output, artifact upload, GitHub Code Scanning upload, and public result publishing
- No PAT, API key, or repository secret
- Timeout of 20 minutes

PHPStan remains static analysis for `src/`. It is not documented here as a Scorecard SAST tool. GitHub Actions verification of the Scorecard workflow succeeded, including SARIF upload and GitHub Code Scanning. The first successful publication is verified, and the README shows the Scorecard badge.

## Provider verification status

| Status | Meaning |
| --- | --- |
| Implemented | A gateway class is registered |
| Mock Tested | PHPUnit covers the gateway with mocked HTTP |
| Sandbox Verified | Evidence of a successful provider sandbox run |
| Production Verified | Evidence of a successful production run |

Current provider documents mark Implemented and Mock Tested as Yes. Sandbox Verified and Production Verified are **Not Verified** unless separate evidence is recorded. Mock success is not sandbox or production verification.

## Live examples

`example/` scripts send live HTTP only when credentials are present and the matching `*_RUN_EXAMPLES=1` flag is set. Default CI does not run those live calls.
