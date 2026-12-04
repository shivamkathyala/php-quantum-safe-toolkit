# php-quantum-safe-toolkit
![PHP](https://img.shields.io/badge/PHP-8.3%2B-777BB4?logo=php&logoColor=white)
![License](https://img.shields.io/badge/License-MIT-green)
![Status](https://img.shields.io/badge/Status-Early%20Development-orange)
![PHPUnit](https://img.shields.io/badge/Testing-PHPUnit-blue)

An open-source post-quantum cryptography readiness and migration toolkit for PHP applications.

**Initial objective:** Detect cryptographic usage in existing PHP applications and generate a PQC readiness report.

**Project Status: Early Developer Preview**

The current implementation focuses on cryptographic discovery through AST-based static analysis. Algorithm identification, post-quantum risk assessment and migration recommendations are planned for future releases.

## What problem are we solving?

Quantum computers are expected to break widely used public-key algorithms
(RSA, ECDSA, Diffie-Hellman) via Shor's algorithm. Data encrypted today can be
stored by attackers and decrypted later ("harvest now, decrypt later"), so
organizations need to start migrating to post-quantum cryptography (PQC) now.

Imagine an organization has a PHP application containing 10,000 PHP files and millions of lines of code. They want to migrate towards post-quantum cryptography, but they don't know where cryptography is being used.

This toolkit should discover these usages automatically, identify their purpose and eventually evaluate their quantum-related risks.

Before organizations can migrate their cryptographic infrastructure, they need visibility into their existing cryptographic implementations, algorithms and dependencies.

PHP Quantum-Safe Toolkit aims to help bridge this gap within the PHP ecosystem.

## Project goals

- Find where cryptography is used in existing PHP applications.
- Identify algorithms, parameters and dependencies when there is enough evidence.
- Keep false positives low by using structured static analysis.
- Help developers understand possible post-quantum risks.
- Produce clear, useful cryptographic inventory and readiness reports.
- Help organizations plan their move to post-quantum cryptography.
- Encourage cryptographic agility (the ability to swap algorithms easily) in the PHP ecosystem.

## Current features

The first version focuses on building a reliable base for finding cryptography in code.

| Feature | Status |
| --- | --- |
| AST-based PHP source code analysis | Implemented |
| Cryptographic function detection | Implemented |
| OpenSSL function detection | Implemented |
| Selected Sodium function detection | Implemented |
| Native PHP hashing function detection | Implemented |
| Single-file scanning | Implemented |
| Recursive project scanning | Implemented |
| Directory exclusions | Implemented |
| Namespace resolution | Implemented |
| Imported function alias resolution | Implemented |
| Case-insensitive function detection | Implemented |
| Function symbol table | Implemented |
| Same-file function shadowing detection | Implemented |
| First-class callable differentiation | Implemented |
| Literal indirect function call detection | Implemented |
| File-level error recovery | Implemented |
| Command-line interface | Implemented |
| PHPUnit automated testing | Implemented |
| Cryptographic argument extraction | Planned |
| Algorithm identification | Planned |
| Post-quantum risk classification | Planned |
| Cryptographic readiness reporting | Planned |

## How it works

### AST-based static analysis

The toolkit uses [nikic/php-parser](https://github.com/nikic/PHP-Parser) to turn PHP code into an Abstract Syntax Tree (AST), a structured view of the code.

Simple text or regex searches cannot tell a real function call apart from the same word in a comment or a string. Working with the AST lets the toolkit understand PHP syntax and report only real function calls.

The scanned application is never executed. The toolkit only reads its source code.

### Cryptographic function detection

The toolkit currently recognizes these cryptographic and hashing functions:

**OpenSSL**

- `openssl_public_encrypt()`
- `openssl_private_decrypt()`
- `openssl_private_encrypt()`
- `openssl_public_decrypt()`
- `openssl_sign()`
- `openssl_verify()`
- `openssl_encrypt()`
- `openssl_decrypt()`
- `openssl_pkey_new()`

**Sodium**

- `sodium_crypto_box()`
- `sodium_crypto_sign()`

**Native PHP**

- `hash()`
- `hash_hmac()`
- `password_hash()`

More functions will be added as the project grows.

### Recursive project scanning

You can scan a single PHP file or a whole project folder.

When scanning a folder, the toolkit:

- Skips the `vendor/`, `node_modules/` and `.git/` folders.
- Finds PHP files with both lowercase and uppercase extensions (`.php` and `.PHP`).
- Skips symbolic links.

### Namespace and function alias resolution

The scanner understands namespaces and `use function` aliases, so renamed imports are still detected:

```php
namespace App\Security;

use function openssl_sign as sign;

sign($data, $signature, $key); // Detected as openssl_sign()
```

### Function symbol table and shadowing detection

The toolkit maintains a per-file function symbol table to identify unconditional function declarations.

```php
namespace App\Security;

function hash($value)
{
    return strtoupper($value);
}

hash('example');                // Not reported: calls the local App\Security\hash()
\hash('sha256', $data);         // Reported: explicitly calls PHP's global hash()
```

Resolving functions across different files, or functions declared inside conditions, is planned for the future.

### First-class callables

The scanner can tell the difference between *calling* a function and *creating a reference* to it:

```php
openssl_sign($data, $signature, $key); // Direct call        → reported
openssl_sign(...$arguments);           // Call with unpacking → reported
$sign = openssl_sign(...);             // Callable reference  → not reported
```

Only actual calls are reported for now. Listing callable references as a separate category is planned.

### Indirect function calls

Calls made through `call_user_func()` and `call_user_func_array()` are detected when the function name is a plain string:

```php
call_user_func('openssl_sign', $data, $signature, $key);
call_user_func_array('hash', ['sha256', $data]);
```

Function names built at runtime (for example from variables) are not resolved yet.

### Error recovery

If one PHP file has a syntax error, the scanner records the error and keeps scanning the other files. The final summary shows how many files were found, scanned successfully and failed.

## Requirements

- PHP 8.3 or higher
- [Composer](https://getcomposer.org/)
- Git (to clone the repository)

The toolkit runs on PHP 8.3 or higher but is designed to analyse PHP source code without executing the target application.

## Installation

```bash
git clone https://github.com/shivamkathyala/php-quantum-safe-toolkit.git
cd php-quantum-safe-toolkit
composer install
```

## Usage

```bash
# Scan a single PHP file
php bin/pqc-check examples/sample.php

# Scan a whole project
php bin/pqc-check /path/to/php/project

# Scan the current directory
php bin/pqc-check .
```

> **Windows Git Bash:** If your `php` command is a terminal wrapper and you see TTY-related errors, call `php.exe` directly:
>
> ```bash
> php.exe bin/pqc-check examples/sample.php
> ```

### Example output

Here is an example of what a scan looks like:

```text
PHP Quantum-Safe Toolkit
------------------------------------------------------------
Scanning: examples/sample.php

[DETECTED] openssl_encrypt
  File: examples/sample.php
  Line: 5

[DETECTED] openssl_sign
  File: examples/sample.php
  Line: 10

------------------------------------------------------------
SCAN SUMMARY
------------------------------------------------------------
Files discovered: 1
Files scanned: 1
Files failed: 0
Cryptographic calls detected: 2
```

### Exit codes

| Code | Meaning |
| --- | --- |
| `0` | Scan finished with no file errors |
| `1` | Invalid input or a fatal scanning error |
| `2` | Scan finished, but one or more files had errors |

> **Note:** Exit code `0` only means the scan ran successfully. It does **not** mean the application is secure or quantum-safe.

## Architecture

The toolkit is split into small parts, each with one job: finding files, parsing code, resolving names, detecting cryptography and reporting results.

```mermaid
flowchart TD
    A[CLI Entry Point] --> B[ProjectScanner]
    B --> C[FileScanner]
    B --> D[CryptoScanner]
    D --> E[PHP Parser - AST]
    E --> F[NameResolver]
    F --> G[FunctionDeclarationVisitor]
    G --> H[FunctionSymbolTable]
    H --> I[CryptoFunctionVisitor]
    I --> J[Cryptographic Findings]
    J --> K[Scan Results]
```

### Project structure

```text
php-quantum-safe-toolkit/
├── bin/
│   └── pqc-check
├── src/
│   ├── Scanner/
│   │   ├── CryptoScanner.php
│   │   ├── FileScanner.php
│   │   ├── ProjectScanner.php
│   │   ├── Symbol/
│   │   │   └── FunctionSymbolTable.php
│   │   └── Visitor/
│   │       ├── CryptoFunctionVisitor.php
│   │       └── FunctionDeclarationVisitor.php
│   ├── Analyzer/
│   └── Report/
├── tests/
│   └── Scanner/
│       ├── CryptoScannerTest.php
│       ├── FileScannerTest.php
│       └── ProjectScannerTest.php
├── examples/
│   └── sample.php
├── composer.json
├── composer.lock
├── phpunit.xml
├── README.md
└── LICENSE
```

The `Analyzer` and `Report` folders are reserved for future development.

## Testing

The project uses PHPUnit to make sure features keep working as the code changes.

The tests cover:

- Cryptographic function detection
- False-positive prevention for strings and comments
- Case-insensitive function names
- Namespace and alias resolution
- Local function shadowing
- First-class callables
- Literal indirect function calls
- Recursive PHP file discovery
- Directory exclusions
- Invalid input handling
- Project scanning and error recovery
- Scanner state isolation

```bash
# Run the test suite
composer test

# Run tests with readable descriptions
composer test:dox

# Fail on any warnings
php vendor/bin/phpunit --display-warnings --fail-on-warning
```

## Current limitations

This is an early-stage tool for **finding** cryptography. It is not yet a full security audit or post-quantum risk assessment tool.

It does not yet support:

- Full coverage of all cryptographic APIs
- Identifying algorithms and key sizes
- Full resolution of dynamic function calls and callbacks
- Resolving functions across files
- Control flow and data flow analysis
- Object-oriented cryptographic APIs
- Analysis of third-party cryptographic dependencies
- Framework-specific detection
- Cryptographic Bill of Materials (CBOM)
- Post-quantum risk classification
- Automatic migration recommendations

Keep in mind:

- **A finding is not automatically a vulnerability.** For example, finding `openssl_sign()` does not tell us which algorithm or key type is used.
- **No findings does not mean quantum-safe.** The application may use cryptography in ways the scanner cannot see yet.
- Like any static analysis tool, it can report false positives and miss real usages, especially because PHP is a very dynamic language.

## Development roadmap

Future development will focus on:

- Extracting arguments passed to cryptographic functions
- Identifying algorithms based on evidence
- An extensible rule registry for cryptographic functions
- Post-quantum risk assessment
- Composer dependency analysis
- Cryptographic inventory and readiness reports
- Migration recommendations
- Cryptographic Bill of Materials (CBOM)
- JSON and SARIF report formats
- Framework integrations
- CI/CD integration
- More advanced static analysis

## Project philosophy

This project does **not** aim to build new cryptographic algorithms or replace existing crypto libraries.

Its goal is to show developers where and how cryptography is used today, so they can make informed decisions when planning a post-quantum migration.

We focus on:

- Evidence-based analysis
- Being open about what the tool can and cannot detect
- Code that is easy to extend and maintain
- Automated regression testing
- Open-source collaboration
- Responsible security advice

## Feedback and contributions

This project is built in the open to explore how static analysis can help the PHP ecosystem get ready for post-quantum cryptography.

Feedback is especially welcome from:

- PHP developers and maintainers
- PHP internals developers
- Static analysis tool developers
- Application security engineers
- Cryptography and post-quantum researchers
- Open-source contributors

## Disclaimer

This toolkit is under active development and is meant for research, development and cryptographic discovery.

It does not certify that an application is secure, compliant or quantum-safe. Findings should be reviewed by qualified developers and security professionals before making any migration decisions.

## Author

**Shivam Thakur** — GitHub: [@shivamkathyala](https://github.com/shivamkathyala)

## License

MIT License. See [LICENSE](LICENSE) for details.
