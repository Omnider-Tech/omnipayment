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
- Steps: Composer validate, install, audit, PHPUnit
- Separate PHPStan job on PHP 8.2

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
