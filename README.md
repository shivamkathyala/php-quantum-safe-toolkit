# php-quantum-safe-toolkit
An open-source post-quantum cryptography readiness and migration toolkit for PHP applications.

**Initial objective:** Detect cryptographic usage in existing PHP applications and generate a PQC readiness report.

## What problem are we solving?

Quantum computers are expected to break widely used public-key algorithms
(RSA, ECDSA, Diffie-Hellman) via Shor's algorithm. Data encrypted today can be
stored by attackers and decrypted later ("harvest now, decrypt later"), so
organizations need to start migrating to post-quantum cryptography (PQC) now.

Imagine an organization has a PHP application containing 10,000 PHP files and millions of lines of code. They want to migrate towards post-quantum cryptography, but they don't know where cryptography is being used.
This toolkit should discover these usages automatically, identify their purpose and eventually evaluate their quantum-related risks.
