<?php

function password_hash_value(string $password): string
{
    return password_hash($password, PASSWORD_DEFAULT);
}

function password_verify_value(string $password, string $hash): bool
{
    return password_verify($password, $hash);
}
