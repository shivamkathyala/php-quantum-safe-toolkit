<?php

$message = 'Hello World';

// Public-key encryption
openssl_public_encrypt($message, $encrypted, $publicKey);

// Digital signature
openssl_sign($message, $signature, $privateKey);

// Symmetric encryption
openssl_encrypt($message, 'aes-256-gcm', $secretKey);

// Hashing
hash('sha256', $message);